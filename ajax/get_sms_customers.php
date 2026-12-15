<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/sms_template_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$mode           = trim($_REQUEST['mode'] ?? 'billing_reminder');
$expireDay      = trim($_REQUEST['expire_day'] ?? '0');
$expireDateFrom = trim($_REQUEST['expire_date_from'] ?? '');
$expireDateTo   = trim($_REQUEST['expire_date_to'] ?? '');
$unpaidOnly     = ($_REQUEST['unpaid_only'] ?? '1') === '1';
$statusFilter   = trim($_REQUEST['status_filter'] ?? 'active');
$areaId         = intval($_REQUEST['area_id'] ?? 0);
$subareaId      = intval($_REQUEST['subarea_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expireDateFrom)) {
    $expireDateFrom = '';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expireDateTo)) {
    $expireDateTo = '';
}

$companyName = sms_get_company_name($conn);

// Fetch areas & subareas for General Notice dropdowns
$areas = [];
$areaRes = @$conn->query("SELECT id, area_name FROM area_tbl ORDER BY area_name ASC");
if ($areaRes) {
    while ($ar = $areaRes->fetch_assoc()) {
        $areas[] = [
            'id'        => intval($ar['id']),
            'area_name' => (string)$ar['area_name']
        ];
    }
}

$subareas = [];
$subRes = @$conn->query("SELECT s.id, s.area_id, s.subarea_name FROM subarea_tbl s ORDER BY s.subarea_name ASC");
if ($subRes) {
    while ($sr = $subRes->fetch_assoc()) {
        $subareas[] = [
            'id'           => intval($sr['id']),
            'area_id'      => intval($sr['area_id']),
            'subarea_name' => (string)$sr['subarea_name']
        ];
    }
}

$basePhoneWhere = "c.phone IS NOT NULL AND TRIM(c.phone) != ''";
$dayCounts = [
    '0-7' => 0,
    '0'   => 0,
    '1'   => 0,
    '2'   => 0,
    '3'   => 0,
    '4'   => 0,
    '5'   => 0,
    '6'   => 0,
    '7'   => 0
];

if ($mode === 'billing_reminder') {
    $reminderWhere = [
        $basePhoneWhere,
        "LOWER(COALESCE(c.status, 'Active')) != 'inactive'",
        "c.billing_date IS NOT NULL"
    ];
    if ($unpaidOnly) {
        $reminderWhere[] = "(COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0)) > 0";
    }
    $reminderBaseStr = implode(' AND ', $reminderWhere);

    // Aggregate day counts for Today (0) through Next 7 Days (7)
    $cntSql = "SELECT DATEDIFF(c.billing_date, CURDATE()) AS d_rem, COUNT(*) AS cnt
               FROM customer_tbl c
               WHERE $reminderBaseStr
                 AND c.billing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
               GROUP BY DATEDIFF(c.billing_date, CURDATE())";
    $cntRes = $conn->query($cntSql);
    if ($cntRes) {
        while ($cr = $cntRes->fetch_assoc()) {
            $d = intval($cr['d_rem']);
            $c = intval($cr['cnt']);
            if ($d >= 0 && $d <= 7) {
                $dayCounts[(string)$d] = $c;
                $dayCounts['0-7'] += $c;
            }
        }
    }

    // Apply selected custom expiry date(s) or quick day filter
    $params = [];
    $types  = '';
    if ($expireDateFrom !== '' && $expireDateTo !== '') {
        if ($expireDateFrom > $expireDateTo) {
            $tmp = $expireDateFrom;
            $expireDateFrom = $expireDateTo;
            $expireDateTo = $tmp;
        }
        $reminderWhere[] = "c.billing_date BETWEEN ? AND ?";
        $params[] = $expireDateFrom;
        $params[] = $expireDateTo;
        $types .= 'ss';
    } elseif ($expireDateFrom !== '') {
        $reminderWhere[] = "c.billing_date = ?";
        $params[] = $expireDateFrom;
        $types .= 's';
    } elseif ($expireDateTo !== '') {
        $reminderWhere[] = "c.billing_date <= ?";
        $params[] = $expireDateTo;
        $types .= 's';
    } elseif ($expireDay === '0-7') {
        $reminderWhere[] = "c.billing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    } else {
        $dayInt = preg_match('/^[0-7]$/', $expireDay) ? intval($expireDay) : 0;
        $reminderWhere[] = "c.billing_date = DATE_ADD(CURDATE(), INTERVAL ? DAY)";
        $params[] = $dayInt;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $reminderWhere);
    $sql = "SELECT c.id, c.username, c.name, c.phone, c.billing_date, c.previous_due, c.advance_payment,
                   c.status, c.pppoe_status,
                   COALESCE(a.area_name, '') AS area_name,
                   COALESCE(s.subarea_name, '') AS subarea_name,
                   DATEDIFF(c.billing_date, CURDATE()) AS days_remaining
            FROM customer_tbl c
            LEFT JOIN area_tbl a ON c.area_id = a.id
            LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
            WHERE $whereSql
            ORDER BY c.billing_date ASC, c.username ASC";

    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    // General Notice mode
    $noticeWhere = [$basePhoneWhere];
    $params = [];
    $types  = '';

    if ($statusFilter === 'active') {
        $noticeWhere[] = "LOWER(COALESCE(c.status, 'Active')) != 'inactive'";
    } elseif ($statusFilter === 'unpaid') {
        $noticeWhere[] = "LOWER(COALESCE(c.status, 'Active')) != 'inactive'";
        $noticeWhere[] = "(COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0)) > 0";
    } elseif ($statusFilter === 'paid') {
        $noticeWhere[] = "LOWER(COALESCE(c.status, 'Active')) != 'inactive'";
        $noticeWhere[] = "(COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0)) <= 0";
    }

    if ($areaId > 0) {
        $noticeWhere[] = "c.area_id = ?";
        $params[] = $areaId;
        $types .= 'i';
    }
    if ($subareaId > 0) {
        $noticeWhere[] = "c.subarea_id = ?";
        $params[] = $subareaId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $noticeWhere);
    $sql = "SELECT c.id, c.username, c.name, c.phone, c.billing_date, c.previous_due, c.advance_payment,
                   c.status, c.pppoe_status,
                   COALESCE(a.area_name, '') AS area_name,
                   COALESCE(s.subarea_name, '') AS subarea_name,
                   DATEDIFF(c.billing_date, CURDATE()) AS days_remaining
            FROM customer_tbl c
            LEFT JOIN area_tbl a ON c.area_id = a.id
            LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
            WHERE $whereSql
            ORDER BY c.username ASC";

    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
}

$customers = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $vars = sms_build_customer_vars($row, $companyName);
        if ($vars['phone'] === '') {
            continue;
        }
        $customers[] = $vars;
    }
}
if (isset($stmt) && $stmt) {
    $stmt->close();
}

echo json_encode([
    'status'       => 'success',
    'mode'         => $mode,
    'company_name' => $companyName,
    'day_counts'   => $dayCounts,
    'areas'        => $areas,
    'subareas'     => $subareas,
    'total'        => count($customers),
    'customers'    => $customers
]);
?>
