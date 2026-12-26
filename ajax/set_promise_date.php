<?php
require_once '../includes/db.php';
header('Content-Type: application/json');

$customer_id = intval($_POST['id'] ?? 0);
$action = $_POST['action'] ?? ''; // 'set' or 'clear'
$date = $_POST['date'] ?? '';

if (!$customer_id) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid customer ID']);
    exit;
}

if ($action === 'set') {
    $rawDate = trim((string)$date);
    if ($rawDate === '') {
        echo json_encode(['status' => 'error', 'message' => 'Please select a future date and time.']);
        exit;
    }

    // Ensure promise_date column stores full DATETIME
    $colRes = @$conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'promise_date'");
    if ($colRes && ($colRow = $colRes->fetch_assoc()) && stripos((string)($colRow['Type'] ?? ''), 'datetime') === false) {
        if (@$conn->query("ALTER TABLE customer_tbl MODIFY COLUMN promise_date DATETIME DEFAULT NULL")) {
            @$conn->query("UPDATE customer_tbl SET promise_date = CONCAT(DATE(promise_date), ' 23:59:59') WHERE promise_date IS NOT NULL AND TIME(promise_date) = '00:00:00'");
        }
    }

    // Normalize pure YYYY-MM-DD to end-of-day, or preserve YYYY-MM-DD HH:MM[:SS]
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
        $rawDate .= ' 23:59:59';
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}$/', $rawDate)) {
        $rawDate = str_replace('T', ' ', $rawDate) . ':00';
    } else {
        $rawDate = str_replace('T', ' ', $rawDate);
    }

    $promiseTs = strtotime($rawDate);
    if ($promiseTs === false || $promiseTs <= time()) {
        echo json_encode(['status' => 'error', 'message' => 'Please select a future date and time.']);
        exit;
    }

    $normalizedDate = date('Y-m-d H:i:s', $promiseTs);
    $stmt = $conn->prepare("UPDATE customer_tbl SET promise_date = ? WHERE id = ?");
    $stmt->bind_param("si", $normalizedDate, $customer_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode([
        'status'       => 'success',
        'promise_date' => $normalizedDate,
        'message'      => 'Promise deadline set to ' . date('d M Y, h:i A', $promiseTs)
    ]);
} elseif ($action === 'clear') {
    $stmt = $conn->prepare("UPDATE customer_tbl SET promise_date = NULL WHERE id = ?");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['status' => 'success', 'message' => 'Promise date cleared.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
}
?>
