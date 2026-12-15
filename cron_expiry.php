<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/routeros_api.class.php';

header('Content-Type: application/json');
@set_time_limit(300);

$today = date('Y-m-d');

$query = "SELECT c.id, c.username, c.router_id, c.billing_date,
                 COALESCE(c.is_special, 0) AS is_special,
                 COALESCE(c.is_special_user, 0) AS is_special_user,
                 COALESCE(c.previous_due, 0) AS previous_due,
                 COALESCE(c.advance_payment, 0) AS advance_payment,
                 c.promise_date,
                 h.device_name, h.ip_address, h.api_port, h.api_username, h.api_password
          FROM customer_tbl c
          JOIN host_tbl h ON c.router_id = h.id
          WHERE c.status = 'Active'
            AND c.pppoe_status = 'enable'
            AND h.is_disabled = 0";

$result = $conn->query($query);

$processed        = 0;
$disabled_count   = 0;
$dropped_sessions = 0;
$skipped_count    = 0;
$errors           = [];

$routerClients = [];
$failedRouters = [];
$updateStmt = $conn->prepare("UPDATE customer_tbl SET pppoe_status = 'disable' WHERE id = ?");

if ($result && $result->num_rows > 0) {
    while ($customer = $result->fetch_assoc()) {
        $processed++;
        $should_disable = false;

        // 1. Check if billing date expired
        if (!empty($customer['billing_date']) && $today > $customer['billing_date']) {
            // 2. Skip special users (check both UI 'is_special' and legacy 'is_special_user')
            if ((int)$customer['is_special'] === 1 || (int)$customer['is_special_user'] === 1) {
                $skipped_count++;
                continue;
            }

            // 3. Check net unpaid due (previous_due minus advance_payment)
            $net_due = (float)$customer['previous_due'] - (float)$customer['advance_payment'];
            if ($net_due > 0) {
                // 4. Check promise date
                if (!empty($customer['promise_date'])) {
                    if ($today > $customer['promise_date']) {
                        $should_disable = true;
                    } else {
                        $skipped_count++;
                        continue;
                    }
                } else {
                    $should_disable = true;
                }
            } else {
                $skipped_count++;
                continue;
            }
        } else {
            $skipped_count++;
            continue;
        }

        if ($should_disable) {
            $rid = (int)$customer['router_id'];

            if (isset($failedRouters[$rid])) {
                $errors[] = "Router unreachable for {$customer['username']}.";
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
                    $errors[] = "Failed to connect to router for {$customer['username']}.";
                    continue;
                }
            }

            $API = $routerClients[$rid];

            // 1. Find the PPPoE secret by username
            $API->write('/ppp/secret/print', false);
            $API->write('?name=' . $customer['username'], true);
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
                    $errors[] = "Router API Error for {$customer['username']}: {$trapErr}";
                } else {
                    // 3. Drop active PPPoE connection(s) so customer is disconnected immediately
                    $API->write('/ppp/active/print', false);
                    $API->write('?name=' . $customer['username'], true);
                    $READ_ACT  = $API->read(false);
                    $ARRAY_ACT = $API->parseResponse($READ_ACT);
                    if (!empty($ARRAY_ACT)) {
                        foreach ($ARRAY_ACT as $act) {
                            if (!empty($act['.id'])) {
                                $API->write('/ppp/active/remove', false);
                                $API->write('=.id=' . $act['.id'], true);
                                $API->read(false);
                                $dropped_sessions++;
                            }
                        }
                    }

                    // 4. Update DB router status only (keep customer status 'Active'; Inactive is separate)
                    if ($updateStmt) {
                        $cid = (int)$customer['id'];
                        $updateStmt->bind_param("i", $cid);
                        $updateStmt->execute();
                    }

                    $disabled_count++;
                }
            } else {
                $errors[] = "Secret for {$customer['username']} not found on router.";
            }
        }
    }
}

if ($updateStmt) {
    $updateStmt->close();
}

foreach ($routerClients as $API) {
    $API->disconnect();
}

echo json_encode([
    'status'           => 'success',
    'message'          => 'Expiry cron execution completed.',
    'processed'        => $processed,
    'disabled'         => $disabled_count,
    'dropped_sessions' => $dropped_sessions,
    'skipped'          => $skipped_count,
    'errors'           => $errors
]);
?>
