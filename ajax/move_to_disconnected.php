<?php
/**
 * ajax/move_to_disconnected.php
 * Moves an Inactive customer from customer_tbl to disconnected_customer_tbl.
 * RESTRICTED: Only Owner / SysAdmin portal users may execute this manually.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

if (!function_exists('is_owner_portal_user') || !is_owner_portal_user()) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'Access Denied: Only Portal Owner is permitted to move customers to the Disconnected table.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$customer_id        = intval($_POST['customer_id'] ?? $_POST['id'] ?? 0);
$disconnect_note    = trim($_POST['disconnect_note'] ?? '');
$remove_mikrotik    = ($_POST['remove_mikrotik'] ?? '0') === '1';
$onu_returned_req   = ($_POST['onu_returned'] ?? '0') === '1';
$onu_return_reason  = trim($_POST['onu_return_reason'] ?? '');
$onu_replace_new_id = trim($_POST['onu_replace_new_id'] ?? '');
$fiber_returned     = ($_POST['fiber_returned'] ?? '0') === '1' ? 1 : 0;

if ($customer_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid customer ID provided.']);
    exit;
}

try {
    $conn->begin_transaction();

    // 1. Lock and fetch customer + joined labels
    $stmt = $conn->prepare("
        SELECT c.*,
               a.area_name,
               s.subarea_name,
               h.device_name AS router_name, h.ip_address, h.api_port, h.api_username, h.api_password,
               p.given_name AS package_name
        FROM customer_tbl c
        LEFT JOIN area_tbl a    ON c.area_id = a.id
        LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
        LEFT JOIN host_tbl h    ON c.router_id = h.id
        LEFT JOIN package_tbl p ON c.package_id = p.id
        WHERE c.id = ?
        LIMIT 1
        FOR UPDATE
    ");
    if (!$stmt) {
        throw new Exception("Database prepare error: " . $conn->error);
    }
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $res = $stmt->get_result();

    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Customer not found in active table.']);
        exit;
    }

    $cust = $res->fetch_assoc();
    $stmt->close();

    if (strcasecmp($cust['status'] ?? 'Active', 'Inactive') !== 0) {
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => 'Only Inactive customers can be moved to the Disconnected Customer table.'
        ]);
        exit;
    }

    // 2. Check if customer ONU is a Company Store ONU (not Customer Own ONU) and process Store Return
    $disconnected_by = function_exists('get_current_user_name') ? get_current_user_name($conn) : ($_SESSION['username'] ?? 'Owner');
    $cust_onu_sn = trim($cust['onu_sn'] ?? '');
    $store_onu_id = 0;
    if ($cust_onu_sn !== '' && stripos($cust_onu_sn, 'Customer-') !== 0) {
        $chk_st = $conn->prepare("SELECT id FROM store_tbl WHERE barcode_id = ? LIMIT 1 FOR UPDATE");
        if ($chk_st) {
            $chk_st->bind_param("s", $cust_onu_sn);
            $chk_st->execute();
            $st_res = $chk_st->get_result();
            if ($st_res && ($st_row = $st_res->fetch_assoc())) {
                $store_onu_id = intval($st_row['id']);
            }
            $chk_st->close();
        }
    }

    $onu_returned_val = 0;
    $onu_reason_val   = null;
    if ($store_onu_id > 0) {
        $allowed_reasons = ['Disconnected Customer', 'Damage', 'Warranty', 'Replace'];
        if (!$onu_returned_req || !in_array($onu_return_reason, $allowed_reasons, true)) {
            $conn->rollback();
            echo json_encode([
                'status' => 'error',
                'message' => "Customer uses Store ONU ({$cust_onu_sn}). Please confirm ONU Return and select Return Reason before moving."
            ]);
            exit;
        }

        if ($onu_return_reason === 'Disconnected Customer') {
            // Return directly into Store Inventory as In Stock (available for reuse)
            $up_st = $conn->prepare("UPDATE store_tbl SET delivery_status = 'pending', delivered_to = NULL, return_reason = NULL, replace_new_id = NULL, delivered_at = NULL, approved_at = NOW(), used_at = NULL, returned_at = NULL WHERE id = ?");
            if (!$up_st) {
                throw new Exception("Failed to prepare store ONU restock: " . $conn->error);
            }
            $up_st->bind_param("i", $store_onu_id);
            if (!$up_st->execute()) {
                $err = $up_st->error;
                $up_st->close();
                throw new Exception("Failed to restore ONU to In Stock: " . $err);
            }
            $up_st->close();

            $hist_action = 'Returned';
            $hist_desc = 'Returned - Reason: Disconnected Customer (Added back to Store Stock / In Stock) — Customer: ' . ($cust['name'] ?? '') . (!empty($cust['username']) ? ' (' . $cust['username'] . ')' : '');
        } else {
            $rep_val = ($onu_return_reason === 'Replace' && $onu_replace_new_id !== '') ? $onu_replace_new_id : null;
            $up_st = $conn->prepare("UPDATE store_tbl SET delivered_to = NULL, delivery_status = 'pending', return_reason = ?, replace_new_id = ?, returned_at = NOW(), approved_at = NULL WHERE id = ?");
            if (!$up_st) {
                throw new Exception("Failed to prepare store ONU return: " . $conn->error);
            }
            $up_st->bind_param("ssi", $onu_return_reason, $rep_val, $store_onu_id);
            if (!$up_st->execute()) {
                $err = $up_st->error;
                $up_st->close();
                throw new Exception("Failed to update store ONU return status: " . $err);
            }
            $up_st->close();

            $hist_action = 'Returned';
            $hist_desc = 'Returned - Reason: ' . $onu_return_reason;
            if ($onu_return_reason === 'Replace' && !empty($rep_val)) {
                $hist_desc .= ' (Replacement ID: ' . $rep_val . ')';
            }
            $hist_desc .= ' — Customer Disconnected: ' . ($cust['name'] ?? '') . (!empty($cust['username']) ? ' (' . $cust['username'] . ')' : '');
        }

        $hist_stmt = $conn->prepare("INSERT INTO store_item_history_tbl (store_id, action, description, action_by) VALUES (?, ?, ?, ?)");
        if ($hist_stmt) {
            $hist_stmt->bind_param("isss", $store_onu_id, $hist_action, $hist_desc, $disconnected_by);
            $hist_stmt->execute();
            $hist_stmt->close();
        }

        // Clear matching onu_sn on connection_request_tbl so Store stock approval can cleanly mark In Stock
        $clr_cr = $conn->prepare("UPDATE connection_request_tbl SET onu_sn = NULL WHERE onu_sn = ?");
        if ($clr_cr) {
            $clr_cr->bind_param("s", $cust_onu_sn);
            $clr_cr->execute();
            $clr_cr->close();
        }

        $onu_returned_val = 1;
        $onu_reason_val   = $onu_return_reason;
    }

    // 2.5 Snapshot total_paid from payment_tbl before CASCADE deletes child rows
    $total_paid = 0.00;
    $paid_stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_paid FROM payment_tbl WHERE customer_id = ? AND COALESCE(payment_method, '') != 'Adjust'");
    if ($paid_stmt) {
        $paid_stmt->bind_param("i", $customer_id);
        $paid_stmt->execute();
        $paid_res = $paid_stmt->get_result()->fetch_assoc();
        $total_paid = floatval($paid_res['total_paid'] ?? 0);
        $paid_stmt->close();
    }

    // 3. Insert into disconnected_customer_tbl
    $ins = $conn->prepare("INSERT INTO disconnected_customer_tbl (
            original_customer_id, name, nid_no, phone, email, onu_sn, is_existing_customer,
            previous_due, area_id, subarea_id, area_name, subarea_name, address,
            router_id, package_id, router_name, package_name, username, password,
            package_price, discount, is_special, connection_date, promise_date,
            billing_date, payment_cycle_date, connection_fee, deposit, advance_payment,
            total_paid, pppoe_status, note, status, inactive_date, inactive_effective_date, inactive_assigned_by, is_special_user,
            original_created_at, onu_submitted_by, disconnected_by, disconnect_note,
            onu_returned, onu_return_reason, fiber_returned
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            ?, ?, ?, 'Inactive', ?, ?, ?, ?,
            ?, ?, ?, ?,
            ?, ?, ?
        )");

    if (!$ins) {
        throw new Exception("Failed to prepare disconnect archive insert: " . $conn->error);
    }

    $orig_id           = intval($cust['id']);
    $name              = (string)($cust['name'] ?? '');
    $nid_no            = $cust['nid_no'] ?? null;
    $phone             = $cust['phone'] ?? null;
    $email             = $cust['email'] ?? null;
    $onu_sn            = $cust['onu_sn'] ?? null;
    $is_existing       = intval($cust['is_existing_customer'] ?? 0);
    $prev_due          = floatval($cust['previous_due'] ?? 0);
    $area_id           = isset($cust['area_id']) ? intval($cust['area_id']) : null;
    $subarea_id        = isset($cust['subarea_id']) ? intval($cust['subarea_id']) : null;
    $area_name         = $cust['area_name'] ?? null;
    $subarea_name      = $cust['subarea_name'] ?? null;
    $address           = $cust['address'] ?? null;
    $router_id         = isset($cust['router_id']) ? intval($cust['router_id']) : null;
    $package_id        = isset($cust['package_id']) ? intval($cust['package_id']) : null;
    $router_name       = $cust['router_name'] ?? null;
    $package_name      = $cust['package_name'] ?? null;
    $username          = $cust['username'] ?? null;
    $password          = $cust['password'] ?? null;
    $package_price     = floatval($cust['package_price'] ?? 0);
    $discount          = floatval($cust['discount'] ?? 0);
    $is_special        = intval($cust['is_special'] ?? 0);
    $conn_date         = !empty($cust['connection_date']) ? $cust['connection_date'] : null;
    $promise_date      = !empty($cust['promise_date']) ? $cust['promise_date'] : null;
    $billing_date      = !empty($cust['billing_date']) ? $cust['billing_date'] : null;
    $cycle_date        = !empty($cust['payment_cycle_date']) ? $cust['payment_cycle_date'] : null;
    $conn_fee          = floatval($cust['connection_fee'] ?? 0);
    $deposit           = floatval($cust['deposit'] ?? 0);
    $adv_pay           = floatval($cust['advance_payment'] ?? 0);
    $pppoe_status      = ($cust['pppoe_status'] === 'enable' || $cust['pppoe_status'] === 'disable') ? $cust['pppoe_status'] : 'disable';
    $note              = $cust['note'] ?? null;
    $inactive_date        = !empty($cust['inactive_date']) ? $cust['inactive_date'] : date('Y-m-d');
    $inactive_eff_date    = !empty($cust['inactive_effective_date']) ? $cust['inactive_effective_date'] : null;
    $inactive_assigned_by = !empty($cust['inactive_assigned_by']) ? $cust['inactive_assigned_by'] : null;
    $is_special_user      = intval($cust['is_special_user'] ?? 0);
    $orig_created_at      = !empty($cust['created_at']) ? $cust['created_at'] : null;
    $onu_sub_by           = $cust['onu_submitted_by'] ?? null;
    $disc_note_val        = $disconnect_note !== '' ? $disconnect_note : null;

    $ins->bind_param(
        "isssssidiisssiissssddissssddddsssssissssisi",
        $orig_id, $name, $nid_no, $phone, $email, $onu_sn, $is_existing,
        $prev_due, $area_id, $subarea_id, $area_name, $subarea_name, $address,
        $router_id, $package_id, $router_name, $package_name, $username, $password,
        $package_price, $discount, $is_special, $conn_date, $promise_date,
        $billing_date, $cycle_date, $conn_fee, $deposit, $adv_pay,
        $total_paid, $pppoe_status, $note, $inactive_date, $inactive_eff_date, $inactive_assigned_by, $is_special_user,
        $orig_created_at, $onu_sub_by, $disconnected_by, $disc_note_val,
        $onu_returned_val, $onu_reason_val, $fiber_returned
    );

    if (!$ins->execute()) {
        $err = $ins->error;
        $ins->close();
        throw new Exception("Failed to archive customer into disconnected table: " . $err);
    }
    $disc_row_id = $ins->insert_id;
    $ins->close();

    // 4. Unlink non-cascade child references & remove active customer row
    $upd_tkt = $conn->prepare("UPDATE support_ticket_tbl SET customer_id = NULL WHERE customer_id = ?");
    if ($upd_tkt) {
        $upd_tkt->bind_param("i", $customer_id);
        $upd_tkt->execute();
        $upd_tkt->close();
    }

    $upd_req = $conn->prepare("UPDATE connection_request_tbl SET customer_id = NULL WHERE customer_id = ?");
    if ($upd_req) {
        $upd_req->bind_param("i", $customer_id);
        $upd_req->execute();
        $upd_req->close();
    }

    $del_inv = $conn->prepare("DELETE FROM invoice_tbl WHERE customer_id = ?");
    if ($del_inv) {
        $del_inv->bind_param("i", $customer_id);
        $del_inv->execute();
        $del_inv->close();
    }

    $del_pay = $conn->prepare("DELETE FROM payment_tbl WHERE customer_id = ?");
    if ($del_pay) {
        $del_pay->bind_param("i", $customer_id);
        $del_pay->execute();
        $del_pay->close();
    }

    $del_cust = $conn->prepare("DELETE FROM customer_tbl WHERE id = ?");
    if (!$del_cust) {
        throw new Exception("Failed to prepare customer removal: " . $conn->error);
    }
    $del_cust->bind_param("i", $customer_id);
    $del_cust->execute();
    $affected = $del_cust->affected_rows;
    $del_cust->close();

    if ($affected <= 0) {
        throw new Exception("Customer record could not be removed from active table.");
    }

    $conn->commit();

    // 5. Best-effort MikroTik router cleanup AFTER database commit
    $mikrotik_note = '';
    if (!empty($username) && !empty($cust['ip_address']) && !empty($cust['api_username'])) {
        try {
            $routeros_file = __DIR__ . '/../includes/routeros_api.class.php';
            if (file_exists($routeros_file)) {
                require_once $routeros_file;
                $API = new RouterosAPI();
                $API->debug = false;
                $API->port = !empty($cust['api_port']) ? (int)$cust['api_port'] : 8728;
                $API->timeout = 2;
                $API->attempts = 1;

                if ($API->connect($cust['ip_address'], $cust['api_username'], $cust['api_password'])) {
                    $API->write('/ppp/secret/print', false);
                    $API->write('?name=' . $username, true);
                    $secrets = $API->parseResponse($API->read(false));
                    if (!empty($secrets)) {
                        foreach ($secrets as $sec) {
                            if (!empty($sec['.id'])) {
                                if ($remove_mikrotik) {
                                    $API->write('/ppp/secret/remove', false);
                                    $API->write('=.id=' . $sec['.id'], true);
                                    $API->read(false);
                                    $mikrotik_note = ' PPPoE secret removed from router.';
                                } else {
                                    $API->write('/ppp/secret/set', false);
                                    $API->write('=.id=' . $sec['.id'], false);
                                    $API->write('=disabled=yes', true);
                                    $API->read(false);
                                }
                            }
                        }
                    }

                    $API->write('/ppp/active/print', false);
                    $API->write('?name=' . $username, true);
                    $actives = $API->parseResponse($API->read(false));
                    if (!empty($actives)) {
                        foreach ($actives as $act) {
                            if (!empty($act['.id'])) {
                                $API->write('/ppp/active/remove', false);
                                $API->write('=.id=' . $act['.id'], true);
                                $API->read(false);
                            }
                        }
                    }
                    $API->disconnect();
                }
            }
        } catch (Throwable $e) {
            error_log("MikroTik notice on disconnect move for {$username}: " . $e->getMessage());
        }
    }

    echo json_encode([
        'status' => 'success',
        'disconnected_id' => $disc_row_id,
        'original_customer_id' => $orig_id,
        'message' => "Customer '{$name}' (" . ($username ?: "ID: $orig_id") . ") moved to Disconnected Customer table successfully." . $mikrotik_note
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        @$conn->rollback();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Error moving customer to Disconnected table: ' . $e->getMessage()
    ]);
}
