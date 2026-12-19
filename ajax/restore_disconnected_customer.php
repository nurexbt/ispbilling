<?php
/**
 * ajax/restore_disconnected_customer.php
 * Restores a customer from disconnected_customer_tbl back into customer_tbl.
 * RESTRICTED: Only Owner / SysAdmin portal users.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$canManageDisc = function_exists('can_access_disconnected_customers')
    ? can_access_disconnected_customers()
    : (function_exists('is_owner_portal_user') && is_owner_portal_user());
if (!$canManageDisc) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'Access Denied: You are not permitted to restore disconnected customers.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$disc_id = intval($_POST['id'] ?? 0);
if ($disc_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid record ID.']);
    exit;
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT * FROM disconnected_customer_tbl WHERE id = ? LIMIT 1 FOR UPDATE");
    $stmt->bind_param("i", $disc_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Disconnected record not found.']);
        exit;
    }
    $dc = $res->fetch_assoc();
    $stmt->close();

    // Ensure any nullable foreign keys still exist before insert (or set NULL if deleted)
    $area_id    = !empty($dc['area_id']) ? intval($dc['area_id']) : null;
    $subarea_id = !empty($dc['subarea_id']) ? intval($dc['subarea_id']) : null;
    $router_id  = !empty($dc['router_id']) ? intval($dc['router_id']) : null;
    $package_id = !empty($dc['package_id']) ? intval($dc['package_id']) : null;

    if ($area_id) {
        $chk = $conn->query("SELECT id FROM area_tbl WHERE id = $area_id LIMIT 1");
        if (!$chk || $chk->num_rows === 0) $area_id = null;
    }
    if ($subarea_id) {
        $chk = $conn->query("SELECT id FROM subarea_tbl WHERE id = $subarea_id LIMIT 1");
        if (!$chk || $chk->num_rows === 0) $subarea_id = null;
    }
    if ($router_id) {
        $chk = $conn->query("SELECT id FROM host_tbl WHERE id = $router_id LIMIT 1");
        if (!$chk || $chk->num_rows === 0) $router_id = null;
    }
    if ($package_id) {
        $chk = $conn->query("SELECT id FROM package_tbl WHERE id = $package_id LIMIT 1");
        if (!$chk || $chk->num_rows === 0) $package_id = null;
    }

    // Restore as Active with cleared inactive_date, inactive_effective_date, and inactive_assigned_by (pppoe_status stays 'disable' until re-enabled)
    $ins = $conn->prepare("INSERT INTO customer_tbl (
            name, nid_no, phone, email, onu_sn, is_existing_customer, previous_due,
            area_id, subarea_id, address, router_id, package_id, username, password,
            package_price, discount, is_special, connection_date, promise_date,
            billing_date, payment_cycle_date, connection_fee, deposit, advance_payment,
            pppoe_status, note, status, inactive_date, inactive_effective_date, inactive_assigned_by, is_special_user, onu_submitted_by
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            'disable', ?, 'Active', NULL, NULL, NULL, ?, ?
        )");
    if (!$ins) {
        throw new Exception("Database prepare error: " . $conn->error);
    }

    $name            = (string)$dc['name'];
    $nid_no          = $dc['nid_no'];
    $phone           = $dc['phone'];
    $email           = $dc['email'];
    $onu_sn          = $dc['onu_sn'];
    $is_existing     = intval($dc['is_existing_customer'] ?? 0);
    $prev_due        = floatval($dc['previous_due'] ?? 0);
    $address         = $dc['address'];
    $username        = $dc['username'];
    $password        = $dc['password'];
    $package_price   = floatval($dc['package_price'] ?? 0);
    $discount        = floatval($dc['discount'] ?? 0);
    $is_special      = intval($dc['is_special'] ?? 0);
    $conn_date       = $dc['connection_date'];
    $promise_date    = $dc['promise_date'];
    $billing_date    = $dc['billing_date'];
    $cycle_date      = $dc['payment_cycle_date'];
    $conn_fee        = floatval($dc['connection_fee'] ?? 0);
    $deposit         = floatval($dc['deposit'] ?? 0);
    $adv_pay         = floatval($dc['advance_payment'] ?? 0);
    $note            = $dc['note'];
    $is_special_user = intval($dc['is_special_user'] ?? 0);
    $onu_sub_by      = $dc['onu_submitted_by'];

    $ins->bind_param(
        "sssssidiisiissddissssdddsis",
        $name, $nid_no, $phone, $email, $onu_sn, $is_existing, $prev_due,
        $area_id, $subarea_id, $address, $router_id, $package_id, $username, $password,
        $package_price, $discount, $is_special, $conn_date, $promise_date,
        $billing_date, $cycle_date, $conn_fee, $deposit, $adv_pay,
        $note, $is_special_user, $onu_sub_by
    );

    if (!$ins->execute()) {
        $err = $ins->error;
        $ins->close();
        throw new Exception("Failed to restore customer: " . $err);
    }
    $new_cust_id = $ins->insert_id;
    $ins->close();

    $del = $conn->prepare("DELETE FROM disconnected_customer_tbl WHERE id = ?");
    $del->bind_param("i", $disc_id);
    $del->execute();
    $del->close();

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'new_customer_id' => $new_cust_id,
        'message' => "Customer '{$name}' restored to active Customers list (PPPoE stays Disabled until enabled)."
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        @$conn->rollback();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Error restoring customer: ' . $e->getMessage()
    ]);
}
