<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/routeros_api.class.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Please log in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!has_permission('customer_edit')) {
        echo json_encode(['status' => 'error', 'message' => 'Access Denied: You do not have permission to edit customers.']);
        exit;
    }

    $customer_id = intval($_POST['customer_id'] ?? 0);
    if ($customer_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Customer ID is required.']);
        exit;
    }

    $name = $_POST['name'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $email = $_POST['email'] ?? '';
    $onu_sn = $_POST['onu_sn'] ?? '';
    $area_id = (!empty($_POST['area_id']) && intval($_POST['area_id']) > 0) ? intval($_POST['area_id']) : null;
    $subarea_id = (!empty($_POST['subarea_id']) && intval($_POST['subarea_id']) > 0) ? intval($_POST['subarea_id']) : null;
    if ($subarea_id !== null) {
        $chkSub = $conn->prepare("SELECT id FROM subarea_tbl WHERE id = ? LIMIT 1");
        if ($chkSub) {
            $chkSub->bind_param("i", $subarea_id);
            $chkSub->execute();
            $subRes = $chkSub->get_result();
            if (!$subRes || $subRes->num_rows === 0) {
                $subarea_id = null;
            }
            $chkSub->close();
        }
    }
    if ($area_id !== null) {
        $chkArea = $conn->prepare("SELECT id FROM area_tbl WHERE id = ? LIMIT 1");
        if ($chkArea) {
            $chkArea->bind_param("i", $area_id);
            $chkArea->execute();
            $areaRes = $chkArea->get_result();
            if (!$areaRes || $areaRes->num_rows === 0) {
                $area_id = null;
            }
            $chkArea->close();
        }
    }
    $address = $_POST['address'] ?? '';
    $nid_no = $_POST['nid_no'] ?? '';
    $router_id = (!empty($_POST['router_id']) && intval($_POST['router_id']) > 0) ? intval($_POST['router_id']) : null;
    $package_id = (!empty($_POST['package_id']) && intval($_POST['package_id']) > 0) ? intval($_POST['package_id']) : null;
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $discount = $_POST['discount'] ?? 0;
    $package_price = $_POST['package_price'] ?? 0;
    $connection_date = $_POST['connection_date'] ?? date('Y-m-d');
    $billing_date = $_POST['billing_date'] ?? date('Y-m-d');
    $payment_cycle_date = $_POST['payment_cycle_date'] ?? date('Y-m-d');
    $client_note = $_POST['client_note'] ?? '';

    $is_special = isset($_POST['is_special']) ? 1 : 0;

    // ONU Replacement fields
    $is_onu_replaced = isset($_POST['is_onu_replaced']) && $_POST['is_onu_replaced'] == '1';
    $old_onu_sn = trim($_POST['old_onu_sn'] ?? '');
    $new_onu_sn = trim($_POST['new_onu_sn'] ?? '');

    if ($is_onu_replaced) {
        if (empty($new_onu_sn)) {
            echo json_encode(['status' => 'error', 'message' => 'Please select a new ONU from store to replace.']);
            exit;
        }
        $onu_sn = $new_onu_sn;
    }

    // Fetch existing customer to see if Mikrotik update is needed and get existing ONU/name
    $stmt = $conn->prepare("SELECT name, username, password, router_id, package_id, onu_sn FROM customer_tbl WHERE id = ?");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $old_cust_res = $stmt->get_result();
    $old_cust = $old_cust_res->fetch_assoc();
    $stmt->close();

    // Direct change of ONU is restricted: preserve existing customer's ONU unless explicit replacement
    if (!$is_onu_replaced && isset($old_cust['onu_sn'])) {
        $onu_sn = $old_cust['onu_sn'];
    }

    if ($is_onu_replaced && empty($old_onu_sn) && !empty($old_cust['onu_sn'])) {
        $old_onu_sn = trim($old_cust['onu_sn']);
    }

    // Optional Assign Technician for ONU Change passed via Edit Customer
    $assign_tech_id = intval($_POST['assign_technician_id'] ?? 0);
    $assign_onu_note = trim($_POST['assign_onu_note'] ?? '');

    $mikrotik_error = '';

    // If Mikrotik fields changed, update router
    if ($old_cust && ($old_cust['username'] !== $username || $old_cust['password'] !== $password || $old_cust['package_id'] != $package_id)) {
        // Fetch host info
        $stmt = $conn->prepare("SELECT ip_address, api_port, api_username, api_password FROM host_tbl WHERE id = ?");
        $stmt->bind_param("i", $router_id);
        $stmt->execute();
        $host_res = $stmt->get_result();
        $host = $host_res->fetch_assoc();
        $stmt->close();

        // Fetch package profile name
        $stmt = $conn->prepare("SELECT original_profile FROM package_tbl WHERE id = ?");
        $stmt->bind_param("i", $package_id);
        $stmt->execute();
        $pkg_res = $stmt->get_result();
        $pkg = $pkg_res->fetch_assoc();
        $stmt->close();

        if ($host && $pkg) {
            $API = new RouterosAPI();
            $API->debug = false;
            $API->port = (int)$host['api_port'];
            
            if ($API->connect($host['ip_address'], $host['api_username'], $host['api_password'])) {
                // Find existing secret by old username
                $API->write('/ppp/secret/print', false);
                $API->write('?name=' . $old_cust['username'], true);
                $READ = $API->read(false);
                $ARRAY = $API->parseResponse($READ);

                if (!empty($ARRAY)) {
                    $secret_id = $ARRAY[0]['.id'];
                    $API->write('/ppp/secret/set', false);
                    $API->write('=.id=' . $secret_id, false);
                    $API->write('=name=' . $username, false);
                    $API->write('=password=' . $password, false);
                    $API->write('=profile=' . $pkg['original_profile'], false);
                    $API->write('=comment=' . $name . '-' . $phone . '-' . $address);
                    
                    $res = $API->read(false);
                    $err = $API->parseResponse($res);
                    if (isset($err['!trap'])) {
                        $mikrotik_error = ' (Mikrotik Update Error: ' . ($err['!trap'][0]['message'] ?? 'Unknown error') . ')';
                    }
                } else {
                    $mikrotik_error = " (Mikrotik Note: Old PPPoE user '{$old_cust['username']}' not found, skipping update.)";
                }
                $API->disconnect();
            } else {
                $mikrotik_error = " (Mikrotik Warning: Failed to connect to Router. Router fields not updated there.)";
            }
        }
    }

    $action_by = get_current_user_name($conn);
    $emp_id = isset($_SESSION['employee_id']) && $_SESSION['employee_id'] > 0 ? (int)$_SESSION['employee_id'] : null;

    $conn->begin_transaction();

    try {
        // 1. Update customer_tbl
        if ($is_onu_replaced) {
            $stmt = $conn->prepare("UPDATE customer_tbl SET name=?, phone=?, email=?, onu_sn=?, area_id=?, subarea_id=?, address=?, nid_no=?, router_id=?, package_id=?, username=?, password=?, discount=?, package_price=?, is_special=?, connection_date=?, billing_date=?, payment_cycle_date=?, note=?, onu_submitted_by=? WHERE id=?");
            if (!$stmt) {
                throw new Exception("Database prepare error: " . $conn->error);
            }
            $stmt->bind_param("ssssiissiissssisssssi", $name, $phone, $email, $onu_sn, $area_id, $subarea_id, $address, $nid_no, $router_id, $package_id, $username, $password, $discount, $package_price, $is_special, $connection_date, $billing_date, $payment_cycle_date, $client_note, $action_by, $customer_id);
        } else {
            $stmt = $conn->prepare("UPDATE customer_tbl SET name=?, phone=?, email=?, onu_sn=?, area_id=?, subarea_id=?, address=?, nid_no=?, router_id=?, package_id=?, username=?, password=?, discount=?, package_price=?, is_special=?, connection_date=?, billing_date=?, payment_cycle_date=?, note=? WHERE id=?");
            if (!$stmt) {
                throw new Exception("Database prepare error: " . $conn->error);
            }
            $stmt->bind_param("ssssiissiissssissssi", $name, $phone, $email, $onu_sn, $area_id, $subarea_id, $address, $nid_no, $router_id, $package_id, $username, $password, $discount, $package_price, $is_special, $connection_date, $billing_date, $payment_cycle_date, $client_note, $customer_id);
        }

        if (!$stmt->execute()) {
            throw new Exception("Database error while updating customer: " . $stmt->error);
        }
        $stmt->close();

        // 2. Process ONU Replacement
        if ($is_onu_replaced) {
            $customer_name = !empty($name) ? $name : ($old_cust['name'] ?? 'Customer');
            $customer_username = !empty($username) ? $username : ($old_cust['username'] ?? '');
            $old_sn_display = !empty($old_onu_sn) ? $old_onu_sn : 'None';

            // A. Update Old ONU in store_tbl (if old_onu_sn was present and found in store_tbl)
            if (!empty($old_onu_sn)) {
                $stmt_old = $conn->prepare("SELECT id FROM store_tbl WHERE barcode_id = ? LIMIT 1");
                if ($stmt_old) {
                    $stmt_old->bind_param("s", $old_onu_sn);
                    $stmt_old->execute();
                    $res_old = $stmt_old->get_result();
                    if ($old_row = $res_old->fetch_assoc()) {
                        $old_store_id = (int)$old_row['id'];

                        $up_old = $conn->prepare("UPDATE store_tbl SET delivered_to = NULL, delivery_status = 'pending', return_reason = 'Replace', replace_new_id = ?, returned_at = NOW(), approved_at = NULL WHERE id = ?");
                        if ($up_old) {
                            $up_old->bind_param("si", $new_onu_sn, $old_store_id);
                            $up_old->execute();
                            $up_old->close();
                        }

                        $old_desc = "Returned - Reason: Replace (Replaced with new ONU " . $new_onu_sn . " for customer " . $customer_name . ")";
                        $hist_old = $conn->prepare("INSERT INTO store_item_history_tbl (store_id, action, description, action_by) VALUES (?, ?, ?, ?)");
                        if ($hist_old) {
                            $action_returned = 'Returned';
                            $hist_old->bind_param("isss", $old_store_id, $action_returned, $old_desc, $action_by);
                            $hist_old->execute();
                            $hist_old->close();
                        }
                    }
                    $stmt_old->close();
                }
            }

            // B. Update New ONU in store_tbl
            $stmt_new = $conn->prepare("SELECT id FROM store_tbl WHERE barcode_id = ? LIMIT 1");
            if ($stmt_new) {
                $stmt_new->bind_param("s", $new_onu_sn);
                $stmt_new->execute();
                $res_new = $stmt_new->get_result();
                if ($new_row = $res_new->fetch_assoc()) {
                    $new_store_id = (int)$new_row['id'];

                    if ($emp_id && $emp_id > 0) {
                        $up_new = $conn->prepare("UPDATE store_tbl SET delivered_to = ?, delivery_status = 'accepted', delivered_at = NOW(), used_at = NOW(), return_reason = NULL, replace_new_id = NULL WHERE id = ?");
                        if ($up_new) {
                            $up_new->bind_param("ii", $emp_id, $new_store_id);
                            $up_new->execute();
                            $up_new->close();
                        }
                    } else {
                        $up_new = $conn->prepare("UPDATE store_tbl SET delivery_status = 'accepted', delivered_at = NOW(), used_at = NOW(), return_reason = NULL, replace_new_id = NULL WHERE id = ?");
                        if ($up_new) {
                            $up_new->bind_param("i", $new_store_id);
                            $up_new->execute();
                            $up_new->close();
                        }
                    }

                    $new_desc = "Delivered to customer " . $customer_name . " (" . $customer_username . ") - Replaced old ONU " . $old_sn_display;
                    $hist_new = $conn->prepare("INSERT INTO store_item_history_tbl (store_id, action, description, action_by) VALUES (?, ?, ?, ?)");
                    if ($hist_new) {
                        $action_delivered = 'Delivered';
                        $hist_new->bind_param("isss", $new_store_id, $action_delivered, $new_desc, $action_by);
                        $hist_new->execute();
                        $hist_new->close();
                    }
                }
                $stmt_new->close();
            }

            // C. Create Ticket in support_ticket_tbl
            // User requirement:
            // and this record will set on this customer ticket- 
            // Onu replace- old onu sn $sn number, new onu $sn number
            $ticket_title = "ONU Replaced - Old: " . $old_sn_display . ", New: " . $new_onu_sn;
            $ticket_desc = "Onu replace- old onu sn " . $old_sn_display . ", new onu " . $new_onu_sn;
            $category_id = 2; // Technical Support
            $priority = 'Medium';
            $ticket_status = 'Completed';

            $stmt_ticket = $conn->prepare("INSERT INTO support_ticket_tbl (title, description, category_id, customer_id, priority, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt_ticket) {
                $stmt_ticket->bind_param("ssiisss", $ticket_title, $ticket_desc, $category_id, $customer_id, $priority, $ticket_status, $action_by);
                $stmt_ticket->execute();
                $stmt_ticket->close();
            }
        }

        // 3. Process Assign Technician for ONU Change if requested
        $assigned_tech_name = '';
        if ($assign_tech_id > 0) {
            $tech_q = $conn->prepare("SELECT full_name FROM employee_tbl WHERE id = ? LIMIT 1");
            if ($tech_q) {
                $tech_q->bind_param("i", $assign_tech_id);
                $tech_q->execute();
                $tech_r = $tech_q->get_result();
                if ($tech_row = $tech_r->fetch_assoc()) {
                    $assigned_tech_name = $tech_row['full_name'];
                    $current_onu_display = !empty($onu_sn) ? $onu_sn : ($old_cust['onu_sn'] ?: 'None');
                    $task_note = "ONU Change Request - Current ONU: " . $current_onu_display . ($assign_onu_note ? " (Reason: " . $assign_onu_note . ")" : "");
                    $c_area = !empty($area_id) ? (int)$area_id : null;
                    $c_subarea = !empty($subarea_id) ? (int)$subarea_id : null;

                    // Check if pending assignment already exists
                    $chk_t = $conn->prepare("SELECT id FROM connection_request_tbl WHERE customer_id = ? AND request_type = 'onu_change' AND status = 'Assigned' LIMIT 1");
                    $chk_t->bind_param("i", $customer_id);
                    $chk_t->execute();
                    $chk_r = $chk_t->get_result();
                    if ($chk_r && $chk_r->num_rows > 0) {
                        $ex_id = (int)$chk_r->fetch_assoc()['id'];
                        $chk_t->close();
                        $up_t = $conn->prepare("UPDATE connection_request_tbl SET assigned_to = ?, note = ? WHERE id = ?");
                        $up_t->bind_param("isi", $assign_tech_id, $task_note, $ex_id);
                        $up_t->execute();
                        $up_t->close();
                    } else {
                        $chk_t->close();
                        $ins_t = $conn->prepare("INSERT INTO connection_request_tbl (name, email, phone, area_id, subarea_id, address, note, pppoe_username, customer_id, request_type, assigned_to, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'onu_change', ?, 'Assigned')");
                        $ins_t->bind_param("sssiisssii", $name, $email, $phone, $c_area, $c_subarea, $address, $task_note, $username, $customer_id, $assign_tech_id);
                        $ins_t->execute();
                        $ins_t->close();
                    }

                    // Append assignment log to customer's note
                    $date_str = date('d M Y, h:ia');
                    $log_line = "[$date_str] Assigned to Technician $assigned_tech_name to change ONU (Current: $current_onu_display" . ($assign_onu_note ? ", Reason: $assign_onu_note" : "") . ") by $action_by";
                    $conn->query("UPDATE customer_tbl SET note = CONCAT(IFNULL(note, ''), IF(note IS NULL OR note = '', '', '\n'), '" . $conn->real_escape_string($log_line) . "') WHERE id = $customer_id");
                }
                $tech_q->close();
            }
        }

        $conn->commit();
        $msg = 'Customer updated successfully!';
        if ($is_onu_replaced) {
            $msg = 'Customer updated and ONU replaced successfully!';
        } elseif ($assign_tech_id > 0 && !empty($assigned_tech_name)) {
            $msg = 'Customer updated and ONU change assigned to technician ' . $assigned_tech_name . '!';
        }

        // Fetch fresh updated customer record so modal & UI update immediately without page refresh
        $updated_customer = null;
        $uStmt = $conn->prepare("SELECT c.*, a.area_name, s.subarea_name, h.device_name AS router_name, h.ip_address AS router_ip, p.given_name AS package_name, p.original_profile AS package_profile
                                 FROM customer_tbl c
                                 LEFT JOIN area_tbl a ON c.area_id = a.id
                                 LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
                                 LEFT JOIN host_tbl h ON c.router_id = h.id
                                 LEFT JOIN package_tbl p ON c.package_id = p.id
                                 WHERE c.id = ? LIMIT 1");
        if ($uStmt) {
            $uStmt->bind_param("i", $customer_id);
            $uStmt->execute();
            $uRes = $uStmt->get_result();
            if ($uRes && $uRes->num_rows > 0) {
                $updated_customer = $uRes->fetch_assoc();
                $updated_customer['balance'] = floatval($updated_customer['advance_payment'] ?? 0) - floatval($updated_customer['previous_due'] ?? 0);
                $updated_customer['pending_onu_change'] = null;
                $pStmt = $conn->prepare("SELECT cr.id, cr.assigned_to, e.full_name as technician_name, cr.status, cr.created_at
                                         FROM connection_request_tbl cr
                                         LEFT JOIN employee_tbl e ON cr.assigned_to = e.id
                                         WHERE cr.customer_id = ? AND cr.request_type = 'onu_change' AND cr.status = 'Assigned' LIMIT 1");
                if ($pStmt) {
                    $pStmt->bind_param("i", $customer_id);
                    $pStmt->execute();
                    $pRes = $pStmt->get_result();
                    if ($pRes && $pRes->num_rows > 0) {
                        $updated_customer['pending_onu_change'] = $pRes->fetch_assoc();
                    }
                    $pStmt->close();
                }
            }
            $uStmt->close();
        }

        echo json_encode([
            'status' => 'success',
            'message' => $msg . $mikrotik_error,
            'data' => $updated_customer
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>
