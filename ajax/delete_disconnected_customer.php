<?php
/**
 * ajax/delete_disconnected_customer.php
 * Permanently deletes an archived record from disconnected_customer_tbl.
 * RESTRICTED: Only Owner / SysAdmin portal users.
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
        'message' => 'Access Denied: Only Portal Owner can delete disconnected records.'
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

$del = $conn->prepare("DELETE FROM disconnected_customer_tbl WHERE id = ?");
if (!$del) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit;
}
$del->bind_param("i", $disc_id);
$del->execute();
$affected = $del->affected_rows;
$del->close();

if ($affected > 0) {
    echo json_encode(['status' => 'success', 'message' => 'Disconnected customer record permanently deleted.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Record not found or already deleted.']);
}
