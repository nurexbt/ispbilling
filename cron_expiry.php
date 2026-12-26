<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/expiry_helper.php';

header('Content-Type: application/json');
@set_time_limit(300);

$today = date('Y-m-d');
$nowTs = time();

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

$processed     = 0;
$skipped_count = 0;
$to_disable    = [];

if ($result && $result->num_rows > 0) {
    while ($customer = $result->fetch_assoc()) {
        $processed++;
        $promiseTs = expiry_normalize_promise_ts($customer['promise_date'] ?? '');

        // Customers with an active/reached promise deadline are evaluated strictly against that promise timestamp;
        // others require billing_date to be strictly in the past.
        if ($promiseTs === null && (empty($customer['billing_date']) || $today <= $customer['billing_date'])) {
            $skipped_count++;
            continue;
        }
        $eval = expiry_evaluate_customer($customer, $today, true, true, $nowTs);
        if (!$eval['eligible']) {
            $skipped_count++;
            continue;
        }
        $to_disable[] = $customer;
    }
}

$exec = expiry_disable_customers_on_routers($conn, $to_disable);

echo json_encode([
    'status'           => 'success',
    'message'          => 'Expiry cron execution completed.',
    'processed'        => $processed,
    'disabled'         => $exec['disabled'],
    'dropped_sessions' => $exec['dropped_sessions'],
    'skipped'          => $skipped_count,
    'errors'           => $exec['errors']
]);
?>
