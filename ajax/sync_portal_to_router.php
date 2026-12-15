<?php
/**
 * ajax/sync_portal_to_router.php
 * Checks portal customers (customer_tbl) against MikroTik routers (/ppp/secret/print)
 * and creates missing PPPoE users on their assigned MikroTik router.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/routeros_api.class.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if (!has_permission('customer_edit') && !has_permission('customer_add')) {
    echo json_encode(['status' => 'error', 'message' => 'Access Denied. Permission required to push users to router.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

@set_time_limit(180);

$mode            = trim($_POST['mode'] ?? 'preview'); // 'preview' | 'execute'
$filterRouterId  = intval($_POST['router_id'] ?? 0);
$rawSelectedIds  = trim($_POST['customer_ids'] ?? '');
$selectedIdMap   = null;
if ($mode === 'execute' && $rawSelectedIds !== '') {
    $selectedIdMap = [];
    foreach (preg_split('/[\s,]+/', $rawSelectedIds, -1, PREG_SPLIT_NO_EMPTY) as $sid) {
        $iv = intval($sid);
        if ($iv > 0) $selectedIdMap[$iv] = true;
    }
}

// 1. Fetch active MikroTik routers
$routerSql = "SELECT id, device_name, ip_address, api_username, api_password, api_port FROM host_tbl WHERE is_disabled = 0";
if ($filterRouterId > 0) {
    $routerSql .= " AND id = " . $filterRouterId;
}
$routerRes = $conn->query($routerSql);

if (!$routerRes || $routerRes->num_rows === 0) {
    echo json_encode(['status' => 'error', 'message' => 'No active MikroTik routers found.']);
    exit;
}

$routers = [];
while ($r = $routerRes->fetch_assoc()) {
    $routers[intval($r['id'])] = $r;
}

// 2. Fetch portal customers with package original_profile
$custSql = "SELECT c.id, c.name, c.phone, c.address, c.username, c.password, c.router_id, c.pppoe_status, c.status,
                   COALESCE(p.original_profile, '') AS profile_name
            FROM customer_tbl c
            LEFT JOIN package_tbl p ON c.package_id = p.id";
if ($filterRouterId > 0) {
    $custSql .= " WHERE c.router_id = " . $filterRouterId;
}
$custRes = $conn->query($custSql);

$customersByRouter = [];
$skippedIncomplete = 0;

if ($custRes) {
    while ($c = $custRes->fetch_assoc()) {
        $rid   = intval($c['router_id'] ?? 0);
        $uname = trim((string)($c['username'] ?? ''));
        $upass = trim((string)($c['password'] ?? ''));

        if ($rid <= 0 || !isset($routers[$rid]) || $uname === '' || $upass === '') {
            if ($rid > 0 && isset($routers[$rid])) {
                $skippedIncomplete++;
            }
            continue;
        }
        $customersByRouter[$rid][] = $c;
    }
}

$connectedRouters = 0;
$failedRouters    = [];
$missingList      = [];
$createdCount     = 0;
$createdUsers     = [];
$failedUsers      = [];
$alreadyOnRouter  = 0;
$errors           = [];

foreach ($routers as $rid => $router) {
    $portalCusts = $customersByRouter[$rid] ?? [];
    if (empty($portalCusts)) {
        continue;
    }

    $deviceLabel = !empty($router['device_name']) ? $router['device_name'] : $router['ip_address'];

    $API = new RouterosAPI();
    $API->debug   = false;
    $API->port    = intval($router['api_port']);
    $API->timeout = 5;

    if (!$API->connect($router['ip_address'], $router['api_username'], $router['api_password'])) {
        $failedRouters[] = $deviceLabel;
        continue;
    }

    $connectedRouters++;

    // Fetch existing PPPoE secrets & available profiles on router
    $secrets = $API->comm('/ppp/secret/print');
    $existingSecrets = [];
    if (is_array($secrets)) {
        foreach ($secrets as $sec) {
            if (!empty($sec['name'])) {
                $existingSecrets[trim((string)$sec['name'])] = true;
            }
        }
    }

    $availableProfiles = [];
    if ($mode === 'execute') {
        $profRes = $API->comm('/ppp/profile/print');
        if (is_array($profRes)) {
            foreach ($profRes as $pr) {
                if (!empty($pr['name'])) {
                    $availableProfiles[trim((string)$pr['name'])] = true;
                }
            }
        }
    }

    foreach ($portalCusts as $cust) {
        $uname = trim((string)$cust['username']);
        if (isset($existingSecrets[$uname])) {
            $alreadyOnRouter++;
            continue;
        }

        $isDisabled = (($cust['pppoe_status'] ?? '') === 'disable') || (strcasecmp((string)($cust['status'] ?? 'Active'), 'Inactive') === 0);
        $profile    = trim((string)($cust['profile_name'] ?? ''));

        if ($mode === 'preview') {
            $missingList[] = [
                'id'           => intval($cust['id']),
                'username'     => $uname,
                'name'         => (string)($cust['name'] ?? ''),
                'phone'        => (string)($cust['phone'] ?? ''),
                'router_id'    => $rid,
                'router_name'  => $deviceLabel,
                'profile'      => $profile !== '' ? $profile : 'default',
                'disabled'     => $isDisabled,
                'status'       => (string)($cust['status'] ?? 'Active')
            ];
            continue;
        }

        if ($selectedIdMap !== null && !isset($selectedIdMap[intval($cust['id'])])) {
            continue;
        }

        // Mode === 'execute': Create missing PPPoE secret on MikroTik
        $commentRaw = trim((string)$cust['name']) . '-' . trim((string)$cust['phone']) . '-' . trim((string)$cust['address']);
        $comment    = substr(preg_replace("/[\r\n]+/", ' ', $commentRaw), 0, 200);

        $API->write('/ppp/secret/add', false);
        $API->write('=name=' . $uname, false);
        $API->write('=password=' . trim((string)$cust['password']), false);
        $API->write('=service=pppoe', false);

        if ($profile !== '' && (empty($availableProfiles) || isset($availableProfiles[$profile]))) {
            $API->write('=profile=' . $profile, false);
        }
        if ($isDisabled) {
            $API->write('=disabled=yes', false);
        }
        $API->write('=comment=' . $comment, true);

        $read = $API->read(false);
        $resp = $API->parseResponse($read);

        if (isset($resp['!trap'])) {
            $errMsg = $resp['!trap'][0]['message'] ?? 'Unknown MikroTik API error';
            $errors[] = "{$uname} ({$deviceLabel}): {$errMsg}";
            $failedUsers[] = [
                'id'          => intval($cust['id']),
                'username'    => $uname,
                'name'        => (string)($cust['name'] ?? ''),
                'router_name' => $deviceLabel,
                'reason'      => $errMsg
            ];
        } else {
            $existingSecrets[$uname] = true;
            $createdCount++;
            $createdUsers[] = [
                'id'          => intval($cust['id']),
                'username'    => $uname,
                'name'        => (string)($cust['name'] ?? ''),
                'router_name' => $deviceLabel,
                'profile'     => $profile !== '' ? $profile : 'default',
                'disabled'    => $isDisabled
            ];
        }
    }

    $API->disconnect();
}

if ($connectedRouters === 0 && !empty($failedRouters)) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to connect to MikroTik router(s): ' . implode(', ', $failedRouters)
    ]);
    exit;
}

if ($mode === 'preview') {
    echo json_encode([
        'status'             => 'success',
        'mode'               => 'preview',
        'missing_count'      => count($missingList),
        'already_on_router'  => $alreadyOnRouter,
        'skipped_incomplete' => $skippedIncomplete,
        'connected_routers'  => $connectedRouters,
        'failed_routers'     => $failedRouters,
        'missing_users'      => $missingList
    ]);
    exit;
}

$msg = "Created {$createdCount} missing PPPoE user(s) on MikroTik.";
if ($alreadyOnRouter > 0) {
    $msg .= " ({$alreadyOnRouter} already existed)";
}
if (!empty($failedRouters)) {
    $msg .= ' Failed router(s): ' . implode(', ', $failedRouters) . '.';
}
if (!empty($errors)) {
    $msg .= ' Failed user(s): ' . count($errors) . '.';
}

echo json_encode([
    'status'             => ($createdCount > 0 || empty($errors)) ? 'success' : 'error',
    'mode'               => 'execute',
    'created_count'      => $createdCount,
    'failed_count'       => count($failedUsers),
    'already_on_router'  => $alreadyOnRouter,
    'connected_routers'  => $connectedRouters,
    'failed_routers'     => $failedRouters,
    'created_users'      => $createdUsers,
    'failed_users'       => $failedUsers,
    'errors'             => array_slice($errors, 0, 50),
    'message'            => $msg
]);
?>
