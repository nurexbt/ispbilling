<?php
/**
 * ajax/delete_customer.php
 * Handles permanent customer deletion.
 * RESTRICTED: Only Owner / SysAdmin users are permitted to delete customers.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

// 1. Strict Owner Permission Check
$is_owner = false;
if (isset($_SESSION['role_name']) && in_array(strtolower(trim($_SESSION['role_name'])), ['owner', 'sysadmin'])) {
    $is_owner = true;
} elseif (isset($_SESSION['permissions'])) {
    $perms = $_SESSION['permissions'];
    if (is_string($perms)) {
        $perms = json_decode($perms, true);
    }
    if (!empty($perms['owner_full_access'])) {
        $is_owner = true;
    }
}

if (!$is_owner) {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'message' => 'Access Denied: Only Owner is permitted to delete customers.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$customer_id = intval($_POST['customer_id'] ?? $_POST['id'] ?? 0);
if ($customer_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid customer ID provided.']);
    exit;
}

try {
    // 2. Fetch customer and associated router details
    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.username, c.router_id, c.onu_sn,
               h.ip_address, h.api_port, h.api_username, h.api_password
        FROM customer_tbl c
        LEFT JOIN host_tbl h ON c.router_id = h.id
        WHERE c.id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        throw new Exception("Database prepare error: " . $conn->error);
    }
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $res = $stmt->get_result();

    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        echo json_encode(['status' => 'error', 'message' => 'Customer not found.']);
        exit;
    }

    $customer = $res->fetch_assoc();
    $stmt->close();

    $cust_name = $customer['name'];
    $cust_username = $customer['username'];

    // 3. Graceful MikroTik Router Cleanup (Best Effort)
    if (!empty($cust_username) && !empty($customer['ip_address']) && !empty($customer['api_username'])) {
        try {
            $routeros_file = __DIR__ . '/../includes/routeros_api.class.php';
            if (file_exists($routeros_file)) {
                require_once $routeros_file;
                $API = new RouterosAPI();
                $API->debug = false;
                $API->port = !empty($customer['api_port']) ? (int)$customer['api_port'] : 8728;
                $API->timeout = 2; // short timeout to avoid delays
                $API->attempts = 1;

                if ($API->connect($customer['ip_address'], $customer['api_username'], $customer['api_password'])) {
                    // Check and remove PPPoE secret
                    $API->write('/ppp/secret/print', false);
                    $API->write('?name=' . $cust_username, true);
                    $secrets = $API->parseResponse($API->read(false));
                    if (!empty($secrets)) {
                        foreach ($secrets as $sec) {
                            if (!empty($sec['.id'])) {
                                $API->write('/ppp/secret/remove', false);
                                $API->write('=.id=' . $sec['.id'], true);
                                $API->read(false);
                            }
                        }
                    }

                    // Check and drop any active connection
                    $API->write('/ppp/active/print', false);
                    $API->write('?name=' . $cust_username, true);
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
            // Log MikroTik notice but never stop database customer deletion
            error_log("MikroTik cleanup notice for customer {$cust_username}: " . $e->getMessage());
        }
    }

    // 4. Atomic Database Deletion
    $conn->begin_transaction();

    // Delete customer invoices
    $del_inv = $conn->prepare("DELETE FROM invoice_tbl WHERE customer_id = ?");
    if ($del_inv) {
        $del_inv->bind_param("i", $customer_id);
        $del_inv->execute();
        $del_inv->close();
    }

    // Delete customer payments
    $del_pay = $conn->prepare("DELETE FROM payment_tbl WHERE customer_id = ?");
    if ($del_pay) {
        $del_pay->bind_param("i", $customer_id);
        $del_pay->execute();
        $del_pay->close();
    }

    // Unlink from support tickets (SET customer_id = NULL)
    $upd_tkt = $conn->prepare("UPDATE support_ticket_tbl SET customer_id = NULL WHERE customer_id = ?");
    if ($upd_tkt) {
        $upd_tkt->bind_param("i", $customer_id);
        $upd_tkt->execute();
        $upd_tkt->close();
    }

    // Unlink from connection requests (SET customer_id = NULL)
    $upd_req = $conn->prepare("UPDATE connection_request_tbl SET customer_id = NULL WHERE customer_id = ?");
    if ($upd_req) {
        $upd_req->bind_param("i", $customer_id);
        $upd_req->execute();
        $upd_req->close();
    }

    // Delete customer record
    $del_cust = $conn->prepare("DELETE FROM customer_tbl WHERE id = ?");
    if (!$del_cust) {
        throw new Exception("Failed to prepare customer delete: " . $conn->error);
    }
    $del_cust->bind_param("i", $customer_id);
    $del_cust->execute();
    $affected = $del_cust->affected_rows;
    $del_cust->close();

    if ($affected <= 0) {
        throw new Exception("Customer could not be deleted or was already removed.");
    }

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => "Customer '{$cust_name}' (" . ($cust_username ? $cust_username : "ID: $customer_id") . ") has been deleted successfully."
    ]);
} catch (Throwable $e) {
    if ($conn) {
        @$conn->rollback();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Error deleting customer: ' . $e->getMessage()
    ]);
}
