<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$customer_id = intval($_GET['id'] ?? 0);

if (!$customer_id) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid customer ID']);
    exit;
}

// 1. Fetch customer details safely with joined readable labels
try {
    $stmt = $conn->prepare("SELECT c.*, a.area_name, s.subarea_name, h.device_name AS router_name, h.ip_address AS router_ip, p.given_name AS package_name, p.original_profile AS package_profile
                            FROM customer_tbl c
                            LEFT JOIN area_tbl a ON c.area_id = a.id
                            LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
                            LEFT JOIN host_tbl h ON c.router_id = h.id
                            LEFT JOIN package_tbl p ON c.package_id = p.id
                            WHERE c.id = ? LIMIT 1");
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Customer not found']);
        exit;
    }

    $customer = $res->fetch_assoc();
    $customer['balance'] = floatval($customer['advance_payment'] ?? 0) - floatval($customer['previous_due'] ?? 0);
    $stmt->close();
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch customer: ' . $e->getMessage()]);
    exit;
}

// 2. Auto-migrate connection_request_tbl columns if missing (e.g. fresh aaPanel deploy)
try {
    $chk_cr = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'customer_id'");
    if ($chk_cr && $chk_cr->num_rows === 0) {
        @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN customer_id INT(11) DEFAULT NULL AFTER pppoe_username");
    }
    $chk_rt = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'request_type'");
    if ($chk_rt && $chk_rt->num_rows === 0) {
        @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN request_type VARCHAR(50) DEFAULT 'new_connection' AFTER customer_id");
    }
} catch (Throwable $e) {
    // Suppress to ensure customer data is always returned
}

// 3. Check for active pending ONU change task safely
$customer['pending_onu_change'] = null;
try {
    $pending_req_stmt = $conn->prepare("SELECT cr.id, cr.assigned_to, e.full_name as technician_name, cr.status, cr.created_at 
                                         FROM connection_request_tbl cr 
                                         LEFT JOIN employee_tbl e ON cr.assigned_to = e.id 
                                         WHERE cr.customer_id = ? AND cr.request_type = 'onu_change' AND cr.status = 'Assigned' LIMIT 1");
    if ($pending_req_stmt) {
        $pending_req_stmt->bind_param("i", $customer_id);
        $pending_req_stmt->execute();
        $pending_res = $pending_req_stmt->get_result();
        if ($pending_res && $pending_res->num_rows > 0) {
            $customer['pending_onu_change'] = $pending_res->fetch_assoc();
        }
        $pending_req_stmt->close();
    }
} catch (Throwable $e) {
    $customer['pending_onu_change'] = null;
}

// 4. Fetch customer support tickets & notes history (newest first)
$customer['tickets'] = [];
try {
    $tkt_stmt = $conn->prepare("
        SELECT t.id, t.title, t.description, t.category_id, t.priority, t.status, t.created_by, t.created_at,
               tc.name AS category_name,
               (SELECT COUNT(*) FROM ticket_reply_tbl r WHERE r.ticket_id = t.id) AS reply_count
        FROM support_ticket_tbl t
        LEFT JOIN ticket_category_tbl tc ON t.category_id = tc.id
        WHERE t.customer_id = ?
        ORDER BY t.created_at DESC, t.id DESC
    ");
    if ($tkt_stmt) {
        $tkt_stmt->bind_param("i", $customer_id);
        $tkt_stmt->execute();
        $tkt_res = $tkt_stmt->get_result();
        while ($t = $tkt_res->fetch_assoc()) {
            $t['created_at_formatted'] = date('d M Y, h:i A', strtotime($t['created_at']));
            $customer['tickets'][] = $t;
        }
        $tkt_stmt->close();
    }
} catch (Throwable $e) {
    $customer['tickets'] = [];
}

echo json_encode([
    'status' => 'success',
    'data' => $customer
]);
exit;
