<?php
require_once __DIR__ . '/routeros_api.class.php';

/**
 * Convert stored promise_date (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS) to Unix timestamp.
 * Date-only legacy values resolve to end of that day (23:59:59).
 */
function expiry_normalize_promise_ts($promiseRaw) {
    $raw = trim((string)$promiseRaw);
    if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        $raw .= ' 23:59:59';
    }
    $ts = strtotime($raw);
    return ($ts !== false) ? $ts : null;
}

/**
 * Determine whether an active, router-enabled customer should be expired/disabled now.
 */
function expiry_evaluate_customer(array $customer, $today = null, $respectSpecial = true, $respectPromise = true, $nowTs = null) {
    $today = $today ?: date('Y-m-d');
    $nowTs = ($nowTs !== null) ? (int)$nowTs : time();

    if ($respectSpecial && ((int)($customer['is_special'] ?? 0) === 1 || (int)($customer['is_special_user'] ?? 0) === 1)) {
        return ['eligible' => false, 'reason' => 'special', 'net_due' => 0.0];
    }

    $netDue = round((float)($customer['previous_due'] ?? 0) - (float)($customer['advance_payment'] ?? 0), 2);
    if ($netDue <= 0) {
        return ['eligible' => false, 'reason' => 'paid', 'net_due' => $netDue];
    }

    $promiseTs = $respectPromise ? expiry_normalize_promise_ts($customer['promise_date'] ?? '') : null;
    if ($respectPromise && $promiseTs !== null && $nowTs < $promiseTs) {
        return ['eligible' => false, 'reason' => 'promise', 'net_due' => $netDue];
    }

    return ['eligible' => true, 'reason' => 'unpaid_expired', 'net_due' => $netDue];
}

/**
 * Disable PPPoE secret on MikroTik, drop active session(s), and mark pppoe_status = 'disable' in DB.
 * Does NOT change customer status ('Active' vs 'Inactive').
 */
function expiry_disable_customers_on_routers($conn, array $customers) {
    $disabledCount   = 0;
    $droppedSessions = 0;
    $errors          = [];
    $results         = [];

    $routerClients = [];
    $failedRouters = [];
    $updateStmt    = $conn->prepare("UPDATE customer_tbl SET pppoe_status = 'disable' WHERE id = ?");

    foreach ($customers as $customer) {
        $cid      = (int)($customer['id'] ?? 0);
        $username = (string)($customer['username'] ?? '');
        $rid      = (int)($customer['router_id'] ?? 0);

        if ($cid <= 0 || $username === '' || $rid <= 0) {
            continue;
        }

        if (isset($failedRouters[$rid])) {
            $errMsg = "Router unreachable for {$username}.";
            $errors[] = $errMsg;
            $results[] = ['id' => $cid, 'username' => $username, 'status' => 'error', 'message' => $errMsg];
            continue;
        }

        if (!isset($routerClients[$rid])) {
            $API = new RouterosAPI();
            $API->debug    = false;
            $API->port     = !empty($customer['api_port']) ? (int)$customer['api_port'] : 8728;
            $API->timeout  = 4;
            $API->attempts = 1;

            if ($API->connect($customer['ip_address'], $customer['api_username'], $customer['api_password'])) {
                $routerClients[$rid] = $API;
            } else {
                $failedRouters[$rid] = true;
                $errMsg = "Failed to connect to router for {$username}.";
                $errors[] = $errMsg;
                $results[] = ['id' => $cid, 'username' => $username, 'status' => 'error', 'message' => $errMsg];
                continue;
            }
        }

        $API = $routerClients[$rid];

        // 1. Find PPPoE secret by username
        $API->write('/ppp/secret/print', false);
        $API->write('?name=' . $username, true);
        $READ  = $API->read(false);
        $ARRAY = $API->parseResponse($READ);

        if (!empty($ARRAY)) {
            $trapErr = null;
            foreach ($ARRAY as $sec) {
                if (empty($sec['.id'])) {
                    continue;
                }
                // 2. Disable PPPoE secret on router
                $API->write('/ppp/secret/set', false);
                $API->write('=.id=' . $sec['.id'], false);
                $API->write('=disabled=yes', true);

                $READ     = $API->read(false);
                $response = $API->parseResponse($READ);
                if (isset($response['!trap'])) {
                    $trapErr = $response['!trap'][0]['message'] ?? 'Unknown';
                }
            }

            if ($trapErr !== null) {
                $errMsg = "Router API Error for {$username}: {$trapErr}";
                $errors[] = $errMsg;
                $results[] = ['id' => $cid, 'username' => $username, 'status' => 'error', 'message' => $errMsg];
            } else {
                // 3. Drop active PPPoE session(s) immediately
                $droppedForUser = 0;
                $API->write('/ppp/active/print', false);
                $API->write('?name=' . $username, true);
                $READ_ACT  = $API->read(false);
                $ARRAY_ACT = $API->parseResponse($READ_ACT);
                if (!empty($ARRAY_ACT)) {
                    foreach ($ARRAY_ACT as $act) {
                        if (!empty($act['.id'])) {
                            $API->write('/ppp/active/remove', false);
                            $API->write('=.id=' . $act['.id'], true);
                            $API->read(false);
                            $droppedSessions++;
                            $droppedForUser++;
                        }
                    }
                }

                // 4. Update DB router status only (keep customer status 'Active')
                if ($updateStmt) {
                    $updateStmt->bind_param("i", $cid);
                    $updateStmt->execute();
                }

                $disabledCount++;
                $results[] = [
                    'id'       => $cid,
                    'username' => $username,
                    'status'   => 'disabled',
                    'dropped'  => $droppedForUser,
                    'message'  => $droppedForUser > 0
                        ? "Disabled & {$droppedForUser} active session(s) dropped"
                        : "Disabled on router"
                ];
            }
        } else {
            $errMsg = "Secret for {$username} not found on router.";
            $errors[] = $errMsg;
            $results[] = ['id' => $cid, 'username' => $username, 'status' => 'error', 'message' => $errMsg];
        }
    }

    if ($updateStmt) {
        $updateStmt->close();
    }
    foreach ($routerClients as $API) {
        $API->disconnect();
    }

    return [
        'disabled'         => $disabledCount,
        'dropped_sessions' => $droppedSessions,
        'errors'           => $errors,
        'results'          => $results
    ];
}
