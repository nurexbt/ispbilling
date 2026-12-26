<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/expiry_helper.php';

header('Content-Type: application/json');
@set_time_limit(300);

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$canCheckExpiry = function_exists('can_access_check_expiry')
    ? can_access_check_expiry()
    : ((function_exists('is_owner_portal_user') && is_owner_portal_user())
        || has_permission('owner_full_access')
        || has_permission('global_full_access')
        || has_permission('customer_edit'));

if (!$canCheckExpiry) {
    echo json_encode(['status' => 'error', 'message' => 'Access Denied']);
    exit;
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$mode            = trim($_REQUEST['mode'] ?? 'preview');
$dateFrom        = trim($_REQUEST['date_from'] ?? '');
$dateTo          = trim($_REQUEST['date_to'] ?? '');
$routerId        = intval($_REQUEST['router_id'] ?? 0);
$areaId          = intval($_REQUEST['area_id'] ?? 0);
$respectSpecial  = !isset($_REQUEST['respect_special']) || intval($_REQUEST['respect_special']) === 1;
$respectPromise  = !isset($_REQUEST['respect_promise']) || intval($_REQUEST['respect_promise']) === 1;

if ($dateFrom === '' && $dateTo === '') {
    echo json_encode(['status' => 'error', 'message' => 'Please select a billing date or date range.']);
    exit;
}
if ($dateFrom === '') {
    $dateFrom = $dateTo;
}
if ($dateTo === '') {
    $dateTo = $dateFrom;
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid date format. Use YYYY-MM-DD.']);
    exit;
}

if ($dateFrom > $dateTo) {
    $tmp      = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo   = $tmp;
}

$today = date('Y-m-d');

$where  = ["c.status = 'Active'", "c.billing_date BETWEEN ? AND ?"];
$params = [$dateFrom, $dateTo];
$types  = 'ss';

if ($routerId > 0) {
    $where[]  = 'c.router_id = ?';
    $params[] = $routerId;
    $types   .= 'i';
}
if ($areaId > 0) {
    $where[]  = 'c.area_id = ?';
    $params[] = $areaId;
    $types   .= 'i';
}

// Optional selected customer IDs in execute mode
$selectedIds = [];
if ($mode === 'execute') {
    $rawIds = trim($_POST['customer_ids'] ?? '');
    if ($rawIds !== '') {
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', $rawIds, -1, PREG_SPLIT_NO_EMPTY)), function ($id) {
            return $id > 0;
        })));
    }
    if (empty($selectedIds)) {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one customer to expire.']);
        exit;
    }
}

$sql = "SELECT c.id, c.name, c.username, c.phone, c.router_id, c.area_id, c.billing_date, c.pppoe_status,
               COALESCE(c.is_special, 0) AS is_special,
               COALESCE(c.is_special_user, 0) AS is_special_user,
               COALESCE(c.previous_due, 0) AS previous_due,
               COALESCE(c.advance_payment, 0) AS advance_payment,
               c.promise_date,
               COALESCE(a.area_name, '') AS area_name,
               COALESCE(p.given_name, '') AS package_name,
               COALESCE(h.device_name, '') AS router_name,
               COALESCE(h.is_disabled, 0) AS router_disabled,
               h.ip_address, h.api_port, h.api_username, h.api_password
        FROM customer_tbl c
        LEFT JOIN area_tbl a ON c.area_id = a.id
        LEFT JOIN package_tbl p ON c.package_id = p.id
        LEFT JOIN host_tbl h ON c.router_id = h.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY c.billing_date ASC, c.username ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit;
}
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$eligibleCustomers   = [];
$alreadyDisabledCnt  = 0;
$paidCnt             = 0;
$skippedSpecialCnt   = 0;
$skippedPromiseCnt   = 0;
$disabledRouterCnt   = 0;
$totalMatchedInRange = 0;
$totalDueSum         = 0.0;

$selectedMap = !empty($selectedIds) ? array_flip($selectedIds) : null;

while ($row = $res->fetch_assoc()) {
    $totalMatchedInRange++;

    if ($selectedMap !== null && !isset($selectedMap[(int)$row['id']])) {
        continue;
    }

    if (empty($row['router_id']) || (int)$row['router_disabled'] === 1 || empty($row['ip_address'])) {
        $disabledRouterCnt++;
        continue;
    }

    if (($row['pppoe_status'] ?? '') !== 'enable') {
        $alreadyDisabledCnt++;
        continue;
    }

    $promiseDate = trim((string)($row['promise_date'] ?? ''));
    $nowTs = time();
    if ($respectPromise && $promiseDate !== '') {
        $pDateOnly = substr($promiseDate, 0, 10);
        $pTs = expiry_normalize_promise_ts($promiseDate);
        // Do not expire if customer has a promise date outside the selected range or deadline has not yet passed
        if ($pDateOnly < $dateFrom || $pDateOnly > $dateTo || ($pTs !== null && $nowTs < $pTs)) {
            $skippedPromiseCnt++;
            continue;
        }
    }

    $eval = expiry_evaluate_customer($row, $today, $respectSpecial, $respectPromise, $nowTs);
    if (!$eval['eligible']) {
        if ($eval['reason'] === 'paid') {
            $paidCnt++;
        } elseif ($eval['reason'] === 'special') {
            $skippedSpecialCnt++;
        } elseif ($eval['reason'] === 'promise') {
            $skippedPromiseCnt++;
        }
        continue;
    }

    $totalDueSum += $eval['net_due'];
    $row['net_due'] = $eval['net_due'];
    $eligibleCustomers[] = $row;
}
$stmt->close();

if ($mode === 'execute') {
    if (empty($eligibleCustomers)) {
        echo json_encode([
            'status'           => 'success',
            'message'          => 'No eligible enabled unpaid customers needed disabling.',
            'disabled'         => 0,
            'dropped_sessions' => 0,
            'errors'           => [],
            'results'          => []
        ]);
        exit;
    }

    $exec = expiry_disable_customers_on_routers($conn, $eligibleCustomers);
    echo json_encode([
        'status'           => 'success',
        'message'          => "Custom expiry completed: {$exec['disabled']} disabled on router, {$exec['dropped_sessions']} active session(s) dropped.",
        'disabled'         => $exec['disabled'],
        'dropped_sessions' => $exec['dropped_sessions'],
        'errors'           => $exec['errors'],
        'results'          => $exec['results']
    ]);
    exit;
}

// Preview response
$previewRows = [];
foreach ($eligibleCustomers as $c) {
    $rawPromise = trim((string)($c['promise_date'] ?? ''));
    $promiseDisplay = '';
    if ($rawPromise !== '') {
        $pTs = expiry_normalize_promise_ts($rawPromise);
        $promiseDisplay = $pTs ? date('d M Y, h:i A', $pTs) : $rawPromise;
    }
    $previewRows[] = [
        'id'           => (int)$c['id'],
        'username'     => (string)$c['username'],
        'name'         => (string)$c['name'],
        'phone'        => (string)($c['phone'] ?? ''),
        'area_name'    => (string)($c['area_name'] ?? ''),
        'router_name'  => (string)($c['router_name'] ?? ''),
        'package_name' => (string)($c['package_name'] ?? ''),
        'billing_date' => (string)$c['billing_date'],
        'promise_date' => $promiseDisplay,
        'net_due'      => (float)$c['net_due'],
        'is_past_due'  => ($c['billing_date'] < $today)
    ];
}

echo json_encode([
    'status'    => 'success',
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'today'     => $today,
    'stats'     => [
        'total_in_range'   => $totalMatchedInRange,
        'eligible_count'   => count($previewRows),
        'total_due'        => round($totalDueSum, 2),
        'paid_count'       => $paidCnt,
        'already_disabled' => $alreadyDisabledCnt,
        'skipped_special'  => $skippedSpecialCnt,
        'skipped_promise'  => $skippedPromiseCnt,
        'disabled_router'  => $disabledRouterCnt
    ],
    'customers' => $previewRows
]);
