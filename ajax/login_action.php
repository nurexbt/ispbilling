<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Helper to resolve client IP
function get_client_ip_addr() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($parts[0]);
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Username and password are required.']);
        exit;
    }

    $client_ip = get_client_ip_addr();

    // Self-healing login rate limiting table
    @$conn->query("CREATE TABLE IF NOT EXISTS login_attempts_tbl (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        username VARCHAR(100) NOT NULL,
        attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ip_time (ip_address, attempt_time),
        KEY idx_user_time (username, attempt_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Clean up attempts older than 1 hour
    @$conn->query("DELETE FROM login_attempts_tbl WHERE attempt_time < (NOW() - INTERVAL 1 HOUR)");

    // Check rate limit: max 5 failed attempts in last 15 minutes
    $rate_stmt = $conn->prepare("SELECT COUNT(*) as failed_count FROM login_attempts_tbl WHERE (ip_address = ? OR username = ?) AND attempt_time > (NOW() - INTERVAL 15 MINUTE)");
    if ($rate_stmt) {
        $rate_stmt->bind_param("ss", $client_ip, $username);
        $rate_stmt->execute();
        $rate_res = $rate_stmt->get_result()->fetch_assoc();
        $rate_stmt->close();

        if (($rate_res['failed_count'] ?? 0) >= 5) {
            echo json_encode(['status' => 'error', 'message' => 'Too many failed login attempts. Please wait 15 minutes before trying again.']);
            exit;
        }
    }

    // Prepared statement lookup to eliminate SQL injection
    $stmt = $conn->prepare("SELECT pu.*, r.role_name, r.permissions 
                            FROM portal_user_tbl pu 
                            LEFT JOIN role_tbl r ON pu.role_id = r.id 
                            WHERE pu.username = ? LIMIT 1");
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Database query preparation failed.']);
        exit;
    }
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user['is_active'] == 0) {
            echo json_encode(['status' => 'error', 'message' => 'Account is disabled. Contact administrator.']);
            exit;
        }

        if (password_verify($password, $user['password'])) {
            // Login success: Clear failed attempts
            $clr_stmt = $conn->prepare("DELETE FROM login_attempts_tbl WHERE ip_address = ? OR username = ?");
            if ($clr_stmt) {
                $clr_stmt->bind_param("ss", $client_ip, $username);
                $clr_stmt->execute();
                $clr_stmt->close();
            }

            // Prevent session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['employee_id'] = $user['employee_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role_id'] = $user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['permissions'] = $user['permissions'];
            $_SESSION['show_new_year_2027_modal'] = true;
            $permissions_arr = json_decode($user['permissions'], true) ?? [];
            
            $redirect_url = 'index.php';
            if (strtolower($user['role_name']) === 'sysadmin' || isset($permissions_arr['global_full_access'])) {
                $redirect_url = 'index.php';
            } elseif (isset($permissions_arr['owner_full_access']) || strtolower($user['role_name']) === 'owner') {
                $redirect_url = 'owner/index.php';
            } elseif (isset($permissions_arr['noc_full_access'])) {
                $redirect_url = 'nocportal/index.php';
            } elseif (isset($permissions_arr['transmission_full_access'])) {
                $redirect_url = 'transmission/index.php';
            } elseif (isset($permissions_arr['manager_full_access'])) {
                $redirect_url = 'manager/index.php';
            } elseif (isset($permissions_arr['billing_full_access'])) {
                $redirect_url = 'billingportal/index.php';
            } elseif (isset($permissions_arr['txbill_full_access'])) {
                $redirect_url = 'txbill/index.php';
            }
            
            echo json_encode(['status' => 'success', 'redirect' => $redirect_url]);
            exit;
        }
    } else {
        if ($stmt) {
            $stmt->close();
        }
    }

    // Login failed: Record failed attempt
    $log_stmt = $conn->prepare("INSERT INTO login_attempts_tbl (ip_address, username) VALUES (?, ?)");
    if ($log_stmt) {
        $log_stmt->bind_param("ss", $client_ip, $username);
        $log_stmt->execute();
        $log_stmt->close();
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid username or password.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
}
?>
