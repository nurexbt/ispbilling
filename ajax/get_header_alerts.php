<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$today_due = 0;
$total_due = 0;
$alerts = [];

$cnt_res = @$conn->query("SELECT
        COUNT(*) AS total_due,
        SUM(CASE WHEN inactive_effective_date = CURDATE() THEN 1 ELSE 0 END) AS today_due
    FROM customer_tbl
    WHERE LOWER(COALESCE(status, 'Active')) = 'inactive'
      AND inactive_effective_date IS NOT NULL
      AND inactive_effective_date <= CURDATE()");
if ($cnt_res && ($row = $cnt_res->fetch_assoc())) {
    $total_due = intval($row['total_due'] ?? 0);
    $today_due = intval($row['today_due'] ?? 0);
}

$today_ymd = date('Y-m-d');
if ($total_due > 0) {
    $list_res = @$conn->query("SELECT c.id, c.name, c.username, c.phone, c.inactive_date, c.inactive_effective_date, a.area_name
        FROM customer_tbl c
        LEFT JOIN area_tbl a ON c.area_id = a.id
        WHERE LOWER(COALESCE(c.status, 'Active')) = 'inactive'
          AND c.inactive_effective_date IS NOT NULL
          AND c.inactive_effective_date <= CURDATE()
        ORDER BY (c.inactive_effective_date = CURDATE()) DESC, c.inactive_effective_date DESC, c.id DESC
        LIMIT 15");
    if ($list_res) {
        while ($ar = $list_res->fetch_assoc()) {
            $alerts[] = [
                'id' => intval($ar['id']),
                'name' => $ar['name'] ?? '',
                'username' => $ar['username'] ?? '',
                'phone' => $ar['phone'] ?? '',
                'area_name' => $ar['area_name'] ?? '',
                'inactive_date' => $ar['inactive_date'] ?? null,
                'inactive_date_fmt' => !empty($ar['inactive_date']) ? date('d M', strtotime($ar['inactive_date'])) : '',
                'inactive_effective_date' => $ar['inactive_effective_date'],
                'effective_date_fmt' => !empty($ar['inactive_effective_date']) ? date('d M', strtotime($ar['inactive_effective_date'])) : '',
                'is_today' => ($ar['inactive_effective_date'] === $today_ymd),
            ];
        }
    }
}

echo json_encode([
    'status' => 'success',
    'today_due' => $today_due,
    'total_due' => $total_due,
    'alerts' => $alerts,
]);
