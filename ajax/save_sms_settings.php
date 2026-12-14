<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require '../includes/db.php';
require '../includes/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if (!function_exists('can_manage_sms_gateway') || !can_manage_sms_gateway()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access Denied: Only Global Admin or Portal Owner can configure the SMS Gateway API.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $gateway_url = rtrim(trim((string)($_POST['gateway_url'] ?? '')), '/');
    $api_key = trim((string)($_POST['api_key'] ?? ''));
    $sender_id = trim((string)($_POST['sender_id'] ?? ''));

    if ($gateway_url === '' || $api_key === '' || $sender_id === '') {
        echo json_encode(['status' => 'error', 'message' => 'API Base Domain, API Token, and Sender ID are required.']);
        exit;
    }

    $res = $conn->query("SELECT id FROM sms_settings_tbl LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $id = intval($row['id']);
        $stmt = $conn->prepare("UPDATE sms_settings_tbl SET gateway_url = ?, api_key = ?, sender_id = ?, is_active = ? WHERE id = ?");
        $stmt->bind_param("sssii", $gateway_url, $api_key, $sender_id, $is_active, $id);
    } else {
        $stmt = $conn->prepare("INSERT INTO sms_settings_tbl (gateway_url, api_key, sender_id, is_active) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("sssi", $gateway_url, $api_key, $sender_id, $is_active);
    }

    if ($stmt && $stmt->execute()) {
        $stmt->close();
        echo json_encode(['status' => 'success', 'message' => 'SMS gateway settings saved successfully.']);
    } else {
        $err = $stmt ? $stmt->error : $conn->error;
        if ($stmt) {
            $stmt->close();
        }
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $err]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>
