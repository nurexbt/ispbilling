<?php
/**
 * ajax/disconnected_return.php
 * Handles post-disconnect ONU Return and Fiber Return on disconnected_customer_tbl.
 * RESTRICTED: Only Owner / SysAdmin portal users may execute this action.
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
        'message' => 'Access Denied: You are not permitted to process disconnected returns.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$disc_id            = intval($_POST['id'] ?? $_POST['disconnected_id'] ?? 0);
$return_type        = trim($_POST['return_type'] ?? ''); // 'onu' or 'fiber'
$onu_return_mode    = trim($_POST['onu_return_mode'] ?? 'return_to_store'); // 'return_to_store' or 'customer_own'
$submitted_onu_sn   = trim($_POST['onu_sn'] ?? '');
$onu_return_reason  = trim($_POST['onu_return_reason'] ?? '');
$onu_replace_new_id = trim($_POST['onu_replace_new_id'] ?? '');
$return_note        = trim($_POST['note'] ?? '');

if ($disc_id <= 0 || !in_array($return_type, ['onu', 'fiber'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid record ID or return type.']);
    exit;
}

$action_by = function_exists('get_current_user_name') ? get_current_user_name($conn) : ($_SESSION['username'] ?? 'Owner');

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT * FROM disconnected_customer_tbl WHERE id = ? LIMIT 1 FOR UPDATE");
    if (!$stmt) {
        throw new Exception("Database prepare error: " . $conn->error);
    }
    $stmt->bind_param("i", $disc_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Disconnected customer record not found.']);
        exit;
    }
    $disc = $res->fetch_assoc();
    $stmt->close();

    $cust_label = trim((string)($disc['name'] ?? '')) . (!empty($disc['username']) ? ' (' . $disc['username'] . ')' : '');

    if ($return_type === 'onu') {
        if (!empty($disc['onu_returned'])) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'ONU has already been marked as returned.']);
            exit;
        }

        if ($onu_return_mode === 'customer_own') {
            $reason_val = 'Customer Own';
            $up_dc = $conn->prepare("UPDATE disconnected_customer_tbl SET onu_returned = 1, onu_return_reason = ?, onu_returned_by = ?, onu_returned_at = NOW() WHERE id = ?");
            if (!$up_dc) {
                throw new Exception("Failed to update disconnected customer record: " . $conn->error);
            }
            $up_dc->bind_param("ssi", $reason_val, $action_by, $disc_id);
            if (!$up_dc->execute()) {
                $err = $up_dc->error;
                $up_dc->close();
                throw new Exception("Failed to mark customer own ONU: " . $err);
            }
            $up_dc->close();
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'ONU marked as Customer Own / Not Returned to Store.']);
            exit;
        }

        // Option 1: Return ONU to Store (sends for Manager Approval before adding to In Stock)
        $existing_onu_sn = trim((string)($disc['onu_sn'] ?? ''));
        $onu_sn = $submitted_onu_sn !== '' ? $submitted_onu_sn : $existing_onu_sn;
        if ($onu_sn === '' || stripos($onu_sn, 'Customer-') === 0) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid ONU SN / Barcode to return to Store.']);
            exit;
        }

        $reason_to_save = 'Disconnected Customer';
        $st_stmt = $conn->prepare("SELECT id FROM store_tbl WHERE barcode_id = ? LIMIT 1 FOR UPDATE");
        if (!$st_stmt) {
            throw new Exception("Database prepare error: " . $conn->error);
        }
        $st_stmt->bind_param("s", $onu_sn);
        $st_stmt->execute();
        $st_res = $st_stmt->get_result();
        $store_row = $st_res ? $st_res->fetch_assoc() : null;
        $st_stmt->close();

        if ($store_row) {
            // Case 1: Already exists in store_tbl -> move to pending Manager Approval
            $store_onu_id = intval($store_row['id']);
            $up_st = $conn->prepare("UPDATE store_tbl SET delivered_to = NULL, delivery_status = 'pending', return_reason = ?, replace_new_id = NULL, returned_at = NOW(), approved_at = NULL WHERE id = ?");
            if (!$up_st) {
                throw new Exception("Failed to prepare store ONU return: " . $conn->error);
            }
            $up_st->bind_param("si", $reason_to_save, $store_onu_id);
            if (!$up_st->execute()) {
                $err = $up_st->error;
                $up_st->close();
                throw new Exception("Failed to update store ONU return status: " . $err);
            }
            $up_st->close();
        } else {
            // Case 2 & 3: Not in store_tbl yet -> insert into store_tbl awaiting Manager Approval
            $item_q = $conn->query("SELECT id FROM item_tbl WHERE item_name LIKE '%ONU%' LIMIT 1");
            $item_id = ($item_q && ($ir = $item_q->fetch_assoc())) ? intval($ir['id']) : 0;
            if ($item_id <= 0) {
                $fallback_q = $conn->query("SELECT id FROM item_tbl ORDER BY id ASC LIMIT 1");
                $item_id = ($fallback_q && ($fr = $fallback_q->fetch_assoc())) ? intval($fr['id']) : 1;
            }
            $ins_st = $conn->prepare("INSERT INTO store_tbl (item_id, barcode_id, delivered_to, delivery_status, return_reason, replace_new_id, returned_at, approved_at)
                                      VALUES (?, ?, NULL, 'pending', ?, NULL, NOW(), NULL)
                                      ON DUPLICATE KEY UPDATE return_reason = VALUES(return_reason), replace_new_id = NULL, returned_at = NOW(), approved_at = NULL, delivered_to = NULL, delivery_status = 'pending'");
            if (!$ins_st) {
                throw new Exception("Failed to prepare store ONU insert: " . $conn->error);
            }
            $ins_st->bind_param("iss", $item_id, $onu_sn, $reason_to_save);
            if (!$ins_st->execute()) {
                $err = $ins_st->error;
                $ins_st->close();
                throw new Exception("Failed to add ONU to store return queue: " . $err);
            }
            $store_onu_id = intval($ins_st->insert_id ?: $conn->insert_id);
            $ins_st->close();
        }

        $hist_desc = 'Returned after disconnect - Reason: Disconnected Customer — Customer: ' . $cust_label . ' - Awaiting Manager Approval before adding to Store';
        $hist_action = 'Returned';
        if ($store_onu_id > 0) {
            $hist_stmt = $conn->prepare("INSERT INTO store_item_history_tbl (store_id, action, description, action_by) VALUES (?, ?, ?, ?)");
            if ($hist_stmt) {
                $hist_stmt->bind_param("isss", $store_onu_id, $hist_action, $hist_desc, $action_by);
                $hist_stmt->execute();
                $hist_stmt->close();
            }
        }

        $clr_cr = $conn->prepare("UPDATE connection_request_tbl SET onu_sn = NULL WHERE onu_sn = ?");
        if ($clr_cr) {
            $clr_cr->bind_param("s", $onu_sn);
            $clr_cr->execute();
            $clr_cr->close();
        }

        $up_dc = $conn->prepare("UPDATE disconnected_customer_tbl SET onu_returned = 1, onu_return_reason = ?, onu_sn = ?, onu_returned_by = ?, onu_returned_at = NOW() WHERE id = ?");
        if (!$up_dc) {
            throw new Exception("Failed to update disconnected customer record: " . $conn->error);
        }
        $up_dc->bind_param("sssi", $reason_to_save, $onu_sn, $action_by, $disc_id);
        if (!$up_dc->execute()) {
            $err = $up_dc->error;
            $up_dc->close();
            throw new Exception("Failed to mark ONU returned: " . $err);
        }
        $up_dc->close();

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => "ONU {$onu_sn} returned & sent to Store for Manager Approval."
        ]);
    } else {
        if (!empty($disc['fiber_returned'])) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Fiber has already been marked as returned.']);
            exit;
        }

        $existing_note = trim((string)($disc['disconnect_note'] ?? ''));
        $updated_note = $existing_note;
        if ($return_note !== '') {
            $updated_note = $existing_note !== '' ? ($existing_note . ' | Fiber: ' . $return_note) : ('Fiber: ' . $return_note);
        }
        $note_val = $updated_note !== '' ? $updated_note : null;

        $up_fib = $conn->prepare("UPDATE disconnected_customer_tbl SET fiber_returned = 1, fiber_returned_by = ?, fiber_returned_at = NOW(), disconnect_note = ? WHERE id = ?");
        if (!$up_fib) {
            throw new Exception("Failed to prepare fiber return update: " . $conn->error);
        }
        $up_fib->bind_param("ssi", $action_by, $note_val, $disc_id);
        if (!$up_fib->execute()) {
            $err = $up_fib->error;
            $up_fib->close();
            throw new Exception("Failed to mark Fiber returned: " . $err);
        }
        $up_fib->close();

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => "Fiber return recorded for {$cust_label}."]);
    }
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        @$conn->rollback();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Error processing return: ' . $e->getMessage()
    ]);
}
