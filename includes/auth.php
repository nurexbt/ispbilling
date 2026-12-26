<?php
if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.use_only_cookies', '1');
    if ($is_https) {
        @ini_set('session.cookie_secure', '1');
    }
    @session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Global Security Response Headers
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 1; mode=block');
}

// Initialize CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function get_csrf_token() {
    return $_SESSION['csrf_token'] ?? '';
}

function validate_csrf_token($token = null) {
    if ($token === null) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

$base_path = isset($base_path) ? $base_path : '';

// Function to get the current user's full name
function get_current_user_name($conn) {
    if (isset($_SESSION['name'])) {
        return $_SESSION['name'];
    }
    
    if (isset($_SESSION['employee_id']) && $_SESSION['employee_id'] > 0) {
        $emp_id = (int)$_SESSION['employee_id'];
        $res = $conn->query("SELECT full_name FROM employee_tbl WHERE id = $emp_id");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $_SESSION['name'] = $row['full_name'];
            return $row['full_name'];
        }
    }
    
    if (isset($_SESSION['username'])) {
        return $_SESSION['username'];
    }
    
    return 'System';
}

function is_owner_portal_user() {
    if (isset($_SESSION['role_name']) && in_array(strtolower(trim($_SESSION['role_name'])), ['owner', 'sysadmin'], true)) {
        return true;
    }
    if (isset($_SESSION['permissions'])) {
        $perms = $_SESSION['permissions'];
        if (is_string($perms)) {
            $perms = json_decode($perms, true);
        }
        if (!empty($perms['owner_full_access'])) {
            return true;
        }
    }
    return false;
}

function can_access_disconnected_customers() {
    if (is_owner_portal_user()) {
        return true;
    }
    $role = strtolower(trim($_SESSION['role_name'] ?? ''));
    if ($role === 'manager') {
        return true;
    }
    if (isset($_SESSION['permissions'])) {
        $perms = $_SESSION['permissions'];
        if (is_string($perms)) {
            $perms = json_decode($perms, true);
        }
        if (is_array($perms) && (
            !empty($perms['manager_full_access'])
            || !empty($perms['global_full_access'])
            || !empty($perms['disconnected_customers_view'])
        )) {
            return true;
        }
    }
    return false;
}

function can_access_check_expiry() {
    if (is_owner_portal_user()) {
        return true;
    }
    $role = strtolower(trim($_SESSION['role_name'] ?? ''));
    if ($role === 'manager') {
        return true;
    }
    return has_permission('owner_full_access')
        || has_permission('manager_full_access')
        || has_permission('global_full_access')
        || has_permission('customer_edit');
}

function customer_this_month_unpaid_sql($cust_alias = 'c') {
    $ym = date('Y-m');
    $altYm = date('F-Y');
    $idCol = ($cust_alias !== '' ? $cust_alias . '.' : '') . 'id';
    return "EXISTS (
        SELECT 1 FROM invoice_tbl inv
        WHERE inv.customer_id = {$idCol}
          AND inv.billing_month IN ('{$ym}', '{$altYm}')
          AND LOWER(COALESCE(inv.status, 'Unpaid')) != 'paid'
          AND (COALESCE(inv.amount, 0) - COALESCE(inv.paid_amount, 0) - COALESCE(inv.discount, 0)) > 0.009
    )";
}

function get_this_month_unpaid_bill_summary($conn) {
    $count = 0;
    $amount = 0.0;
    if (!($conn instanceof mysqli)) {
        return ['count' => $count, 'amount' => $amount];
    }
    $ym = date('Y-m');
    $altYm = date('F-Y');
    $stmt = @$conn->prepare("SELECT
            COUNT(DISTINCT inv.customer_id) AS unpaid_customers,
            COALESCE(SUM(GREATEST(0, COALESCE(inv.amount, 0) - COALESCE(inv.paid_amount, 0) - COALESCE(inv.discount, 0))), 0) AS unpaid_amount
        FROM invoice_tbl inv
        INNER JOIN customer_tbl c ON inv.customer_id = c.id
        WHERE inv.billing_month IN (?, ?)
          AND LOWER(COALESCE(inv.status, 'Unpaid')) != 'paid'
          AND (COALESCE(inv.amount, 0) - COALESCE(inv.paid_amount, 0) - COALESCE(inv.discount, 0)) > 0.009");
    if ($stmt) {
        $stmt->bind_param("ss", $ym, $altYm);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $count = intval($row['unpaid_customers'] ?? 0);
            $amount = round(floatval($row['unpaid_amount'] ?? 0), 2);
        }
        $stmt->close();
    }
    return ['count' => $count, 'amount' => $amount];
}

function can_manage_sms_gateway() {
    if (is_owner_portal_user()) {
        return true;
    }
    if (!isset($_SESSION['permissions'])) {
        return false;
    }
    $perms = $_SESSION['permissions'];
    if (is_string($perms)) {
        $perms = json_decode($perms, true);
    }
    if (!is_array($perms)) {
        return false;
    }
    return !empty($perms['owner_full_access'])
        || !empty($perms['company_view'])
        || !empty($perms['company_edit'])
        || !empty($perms['role_manager_full_access'])
        || !empty($perms['sms_panel_manage']);
}

function can_manage_voip_settings() {
    if (is_owner_portal_user()) {
        return true;
    }
    if (!isset($_SESSION['permissions'])) {
        return false;
    }
    $perms = $_SESSION['permissions'];
    if (is_string($perms)) {
        $perms = json_decode($perms, true);
    }
    if (!is_array($perms)) {
        return false;
    }
    return !empty($perms['owner_full_access'])
        || !empty($perms['company_view'])
        || !empty($perms['company_edit'])
        || !empty($perms['role_manager_full_access'])
        || !empty($perms['voip_manage']);
}

// Function to check if user has a specific permission
function has_permission($permission_key) {
    if (isset($_SESSION['role_name']) && (strtolower($_SESSION['role_name']) === 'sysadmin' || strtolower($_SESSION['role_name']) === 'owner')) {
        return true;
    }
    
    // Strict restriction: Only Owner / SysAdmin can delete customers
    if ($permission_key === 'customer_delete') {
        if (isset($_SESSION['permissions'])) {
            $perms = $_SESSION['permissions'];
            if (is_string($perms)) {
                $perms = json_decode($perms, true);
            }
            if (!empty($perms['owner_full_access'])) {
                return true;
            }
        }
        return false;
    }

    global $is_manager, $is_owner;
    if (!empty($is_manager) && isset($_SESSION['role_name']) && strtolower($_SESSION['role_name']) === 'manager') {
        return true;
    }
    if (!empty($is_owner) && isset($_SESSION['role_name']) && strtolower($_SESSION['role_name']) === 'owner') {
        return true;
    }
    
    if (!isset($_SESSION['permissions'])) {
        return false;
    }
    
    $permissions = $_SESSION['permissions'];
    if (is_string($permissions)) {
        $permissions = json_decode($permissions, true);
    }
    
    if (isset($permissions['owner_full_access']) && ($permissions['owner_full_access'] == 1 || $permissions['owner_full_access'] === true)) {
        return true;
    }

    // Manager role / manager_full_access works consistently across both portal pages and ajax/*.php endpoints
    if (
        (isset($_SESSION['role_name']) && strtolower(trim($_SESSION['role_name'])) === 'manager')
        || (isset($permissions['manager_full_access']) && ($permissions['manager_full_access'] == 1 || $permissions['manager_full_access'] === true))
    ) {
        return true;
    }
    
    if (isset($permissions['billing_full_access']) && ($permissions['billing_full_access'] == 1 || $permissions['billing_full_access'] === true)) {
        $billing_perms = [
            'billing_full_access',
            'dashboard_view',
            'customer_view', 'customer_add', 'customer_edit', 'customer_ledger',
            'amount_collect_view',
            'expense_view', 'expense_add', 'expense_edit', 'expense_delete',
            'support_ticket_view', 'support_ticket_add', 'support_ticket_update'
        ];
        if (in_array($permission_key, $billing_perms)) {
            return true;
        }
    }

    if (isset($permissions['transmission_full_access']) && ($permissions['transmission_full_access'] == 1 || $permissions['transmission_full_access'] === true)) {
        $transmission_perms = [
            'transmission_full_access',
            'dashboard_view',
            'customer_view', 'customer_add', 'customer_edit', 'customer_ledger',
            'amount_collect_view',
            'expense_view', 'expense_add', 'expense_edit', 'expense_delete',
            'support_ticket_view', 'support_ticket_add', 'support_ticket_update'
        ];
        if (in_array($permission_key, $transmission_perms)) {
            return true;
        }
    }

    if (isset($permissions['txbill_full_access']) && ($permissions['txbill_full_access'] == 1 || $permissions['txbill_full_access'] === true)) {
        $txbill_perms = [
            'txbill_full_access',
            'dashboard_view',
            'customer_view', 'customer_add', 'customer_edit', 'customer_ledger',
            'amount_collect_view',
            'expense_view', 'expense_add', 'expense_edit', 'expense_delete',
            'support_ticket_view', 'support_ticket_add', 'support_ticket_update'
        ];
        if (in_array($permission_key, $txbill_perms)) {
            return true;
        }
    }


    if (isset($permissions['noc_full_access']) && ($permissions['noc_full_access'] == 1 || $permissions['noc_full_access'] === true)) {
        $noc_perms = [
            'noc_full_access',
            'dashboard_view',
            'customer_view', 'customer_add', 'customer_edit', 'customer_ledger',
            'amount_collect_view',
            'expense_view', 'expense_add', 'expense_edit', 'expense_delete',
            'support_ticket_view', 'support_ticket_add', 'support_ticket_update',
            'host_view', 'host_add', 'host_edit', 'host_delete',
            'package_view', 'package_add', 'package_edit', 'package_delete',
            'area_view', 'area_add', 'area_edit', 'area_delete',
            'payment_view', 'payment_record_view', 'store_view',
            'store_record_add_item_category', 'store_inventory_add', 'store_inventory_delete', 'store_inventory_deliver', 'store_inventory_return',
            'connection_request_view', 'connection_request_add', 'connection_request_edit', 'connection_request_delete', 'connection_request_assign', 'connection_request_add_client'
        ];
        if (in_array($permission_key, $noc_perms)) {
            return true;
        }
    }
    
    return isset($permissions[$permission_key]) && ($permissions[$permission_key] == 1 || $permissions[$permission_key] === true);
}

// Redirect to login if not logged in
$current_script = basename($_SERVER['SCRIPT_NAME']);
$allowed_pages = ['login.php', 'login_action.php'];

if ($current_script == 'login.php' && isset($_SESSION['user_id'])) {
    if (has_permission('owner_full_access') || (isset($_SESSION['role_name']) && strtolower($_SESSION['role_name']) === 'owner')) {
        header("Location: " . $base_path . "owner/index.php");
    } elseif (has_permission('noc_full_access')) {
        header("Location: " . $base_path . "nocportal/index.php");
    } elseif (has_permission('transmission_full_access')) {
        header("Location: " . $base_path . "transmission/index.php");
    } elseif (has_permission('manager_full_access')) {
        header("Location: " . $base_path . "manager/index.php");
    } elseif (has_permission('billing_full_access')) {
        header("Location: " . $base_path . "billingportal/index.php");
    } else {
        header("Location: " . $base_path . "index.php");
    }
    exit;
}

if (!in_array($current_script, $allowed_pages)) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . $base_path . "login.php");
        exit;
    }
}

if (strpos($_SERVER['SCRIPT_NAME'], '/owner/') !== false) {
    if (!has_permission('owner_full_access') && !(isset($_SESSION['role_name']) && in_array(strtolower($_SESSION['role_name']), ['owner', 'sysadmin']))) {
        header("Location: " . $base_path . "index.php");
        exit;
    }
}

if ($current_script == 'index.php') {
    if (strpos($_SERVER['SCRIPT_NAME'], '/owner/') === false && strpos($_SERVER['SCRIPT_NAME'], '/manager/') === false && strpos($_SERVER['SCRIPT_NAME'], '/transmission/') === false && strpos($_SERVER['SCRIPT_NAME'], '/billingportal/') === false && strpos($_SERVER['SCRIPT_NAME'], '/defaultportal/') === false && strpos($_SERVER['SCRIPT_NAME'], '/nocportal/') === false) {
        if ((has_permission('owner_full_access') || (isset($_SESSION['role_name']) && strtolower($_SESSION['role_name']) === 'owner')) && !has_permission('dashboard_view')) {
            header("Location: " . $base_path . "owner/index.php");
            exit;
        } elseif (has_permission('noc_full_access') && !has_permission('dashboard_view')) {
            header("Location: " . $base_path . "nocportal/index.php");
            exit;
        } elseif (has_permission('transmission_full_access') && !has_permission('dashboard_view')) {
            header("Location: " . $base_path . "transmission/index.php");
            exit;
        } elseif (has_permission('manager_full_access') && !has_permission('dashboard_view')) {
            header("Location: " . $base_path . "manager/index.php");
            exit;
        } elseif (has_permission('billing_full_access') && !has_permission('dashboard_view')) {
            header("Location: " . $base_path . "billingportal/index.php");
            exit;
        }
    }
}

// Auto-check and ensure all required schema columns exist across tables (zero downtime on server deploy)
if (isset($conn) && $conn instanceof mysqli && empty($_SESSION['__schema_verified_v15'])) {
    try {
        // connection_request_tbl
        $chk_cr = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'customer_id'");
        if ($chk_cr && $chk_cr->num_rows === 0) {
            @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN customer_id INT(11) DEFAULT NULL AFTER pppoe_username");
        }
        $chk_rt = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'request_type'");
        if ($chk_rt && $chk_rt->num_rows === 0) {
            @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN request_type VARCHAR(50) DEFAULT 'new_connection' AFTER customer_id");
        }
        $chk_os = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'onu_submitted_by'");
        if ($chk_os && $chk_os->num_rows === 0) {
            @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN onu_submitted_by VARCHAR(100) DEFAULT NULL AFTER onu_sn");
        }
        $chk_pu = $conn->query("SHOW COLUMNS FROM connection_request_tbl LIKE 'pppoe_username'");
        if ($chk_pu && $chk_pu->num_rows === 0) {
            @$conn->query("ALTER TABLE connection_request_tbl ADD COLUMN pppoe_username VARCHAR(100) DEFAULT NULL AFTER onu_sn");
        }

        // customer_tbl
        $chk_cos = $conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'onu_submitted_by'");
        if ($chk_cos && $chk_cos->num_rows === 0) {
            @$conn->query("ALTER TABLE customer_tbl ADD COLUMN onu_submitted_by VARCHAR(100) DEFAULT NULL AFTER onu_sn");
        }
        $chk_cind = $conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'inactive_date'");
        if ($chk_cind && $chk_cind->num_rows === 0) {
            @$conn->query("ALTER TABLE customer_tbl ADD COLUMN inactive_date DATE DEFAULT NULL AFTER status");
        }
        $chk_ceff = $conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'inactive_effective_date'");
        if ($chk_ceff && $chk_ceff->num_rows === 0) {
            @$conn->query("ALTER TABLE customer_tbl ADD COLUMN inactive_effective_date DATE DEFAULT NULL AFTER inactive_date");
        }
        $chk_caby = $conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'inactive_assigned_by'");
        if ($chk_caby && $chk_caby->num_rows === 0) {
            @$conn->query("ALTER TABLE customer_tbl ADD COLUMN inactive_assigned_by VARCHAR(100) DEFAULT NULL AFTER inactive_effective_date");
        }

        // disconnected_customer_tbl (archived customers moved manually by Owner)
        @$conn->query("CREATE TABLE IF NOT EXISTS disconnected_customer_tbl (
            id INT AUTO_INCREMENT PRIMARY KEY,
            original_customer_id INT(11) NOT NULL,
            name VARCHAR(150) NOT NULL,
            nid_no VARCHAR(100) DEFAULT NULL,
            phone VARCHAR(20) DEFAULT NULL,
            email VARCHAR(100) DEFAULT NULL,
            onu_sn VARCHAR(100) DEFAULT NULL,
            is_existing_customer TINYINT(1) DEFAULT 0,
            previous_due DECIMAL(10,2) DEFAULT 0.00,
            area_id INT(11) DEFAULT NULL,
            subarea_id INT(11) DEFAULT NULL,
            area_name VARCHAR(100) DEFAULT NULL,
            subarea_name VARCHAR(100) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            router_id INT(11) DEFAULT NULL,
            package_id INT(11) DEFAULT NULL,
            router_name VARCHAR(100) DEFAULT NULL,
            package_name VARCHAR(150) DEFAULT NULL,
            username VARCHAR(100) DEFAULT NULL,
            password VARCHAR(100) DEFAULT NULL,
            package_price DECIMAL(10,2) DEFAULT 0.00,
            discount DECIMAL(10,2) DEFAULT 0.00,
            is_special TINYINT(1) DEFAULT 0,
            connection_date DATE DEFAULT NULL,
            promise_date DATETIME DEFAULT NULL,
            billing_date DATE DEFAULT NULL,
            payment_cycle_date DATE DEFAULT NULL,
            connection_fee DECIMAL(10,2) DEFAULT 0.00,
            deposit DECIMAL(10,2) DEFAULT 0.00,
            advance_payment DECIMAL(10,2) DEFAULT 0.00,
            total_paid DECIMAL(10,2) DEFAULT 0.00,
            pppoe_status ENUM('enable','disable') DEFAULT 'disable',
            note TEXT DEFAULT NULL,
            status ENUM('Active','Inactive','Disconnected') DEFAULT 'Inactive',
            inactive_date DATE DEFAULT NULL,
            inactive_effective_date DATE DEFAULT NULL,
            inactive_assigned_by VARCHAR(100) DEFAULT NULL,
            is_special_user TINYINT(1) DEFAULT 0,
            original_created_at TIMESTAMP NULL DEFAULT NULL,
            onu_submitted_by VARCHAR(100) DEFAULT NULL,
            disconnected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            disconnected_by VARCHAR(100) DEFAULT NULL,
            disconnect_note TEXT DEFAULT NULL,
            onu_returned TINYINT(1) DEFAULT 0,
            onu_return_reason VARCHAR(50) DEFAULT NULL,
            onu_returned_by VARCHAR(100) DEFAULT NULL,
            onu_returned_at TIMESTAMP NULL DEFAULT NULL,
            fiber_returned TINYINT(1) DEFAULT 0,
            fiber_returned_by VARCHAR(100) DEFAULT NULL,
            fiber_returned_at TIMESTAMP NULL DEFAULT NULL,
            KEY idx_disc_orig_id (original_customer_id),
            KEY idx_disc_username (username),
            KEY idx_disc_inactive_date (inactive_date),
            KEY idx_disc_at (disconnected_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $chk_deff = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'inactive_effective_date'");
        if ($chk_deff && $chk_deff->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN inactive_effective_date DATE DEFAULT NULL AFTER inactive_date");
        }
        $chk_d_onuret = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'onu_returned'");
        if ($chk_d_onuret && $chk_d_onuret->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN onu_returned TINYINT(1) DEFAULT 0 AFTER disconnect_note");
        }
        $chk_d_onursn = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'onu_return_reason'");
        if ($chk_d_onursn && $chk_d_onursn->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN onu_return_reason VARCHAR(50) DEFAULT NULL AFTER onu_returned");
        }
        $chk_d_fib = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'fiber_returned'");
        if ($chk_d_fib && $chk_d_fib->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN fiber_returned TINYINT(1) DEFAULT 0 AFTER onu_return_reason");
        }
        $chk_d_onub = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'onu_returned_by'");
        if ($chk_d_onub && $chk_d_onub->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN onu_returned_by VARCHAR(100) DEFAULT NULL AFTER onu_return_reason");
        }
        $chk_d_onua = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'onu_returned_at'");
        if ($chk_d_onua && $chk_d_onua->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN onu_returned_at TIMESTAMP NULL DEFAULT NULL AFTER onu_returned_by");
        }
        $chk_d_fibb = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'fiber_returned_by'");
        if ($chk_d_fibb && $chk_d_fibb->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN fiber_returned_by VARCHAR(100) DEFAULT NULL AFTER fiber_returned");
        }
        $chk_d_fiba = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'fiber_returned_at'");
        if ($chk_d_fiba && $chk_d_fiba->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN fiber_returned_at TIMESTAMP NULL DEFAULT NULL AFTER fiber_returned_by");
        }

        // Upgrade promise_date from DATE to DATETIME so customer promise deadlines support exact time
        $chk_pcol = $conn->query("SHOW COLUMNS FROM customer_tbl LIKE 'promise_date'");
        if ($chk_pcol && ($prow = $chk_pcol->fetch_assoc())) {
            if (stripos((string)($prow['Type'] ?? ''), 'datetime') === false) {
                if (@$conn->query("ALTER TABLE customer_tbl MODIFY COLUMN promise_date DATETIME DEFAULT NULL")) {
                    @$conn->query("UPDATE customer_tbl SET promise_date = CONCAT(DATE(promise_date), ' 23:59:59') WHERE promise_date IS NOT NULL AND TIME(promise_date) = '00:00:00'");
                }
            }
        }
        $chk_dpcol = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'promise_date'");
        if ($chk_dpcol && ($dprow = $chk_dpcol->fetch_assoc())) {
            if (stripos((string)($dprow['Type'] ?? ''), 'datetime') === false) {
                @$conn->query("ALTER TABLE disconnected_customer_tbl MODIFY COLUMN promise_date DATETIME DEFAULT NULL");
            }
        }
        $chk_d_aby = $conn->query("SHOW COLUMNS FROM disconnected_customer_tbl LIKE 'inactive_assigned_by'");
        if ($chk_d_aby && $chk_d_aby->num_rows === 0) {
            @$conn->query("ALTER TABLE disconnected_customer_tbl ADD COLUMN inactive_assigned_by VARCHAR(100) DEFAULT NULL AFTER inactive_effective_date");
        }

        // store_tbl
        $chk_rr = $conn->query("SHOW COLUMNS FROM store_tbl LIKE 'return_reason'");
        if ($chk_rr && $chk_rr->num_rows === 0) {
            @$conn->query("ALTER TABLE store_tbl ADD COLUMN return_reason VARCHAR(255) DEFAULT NULL");
        }
        $chk_rn = $conn->query("SHOW COLUMNS FROM store_tbl LIKE 'replace_new_id'");
        if ($chk_rn && $chk_rn->num_rows === 0) {
            @$conn->query("ALTER TABLE store_tbl ADD COLUMN replace_new_id VARCHAR(100) DEFAULT NULL");
        }
        $storeTsCols = ['delivered_at', 'approved_at', 'used_at', 'returned_at'];
        foreach ($storeTsCols as $tsCol) {
            $chk_ts = $conn->query("SHOW COLUMNS FROM store_tbl LIKE '{$tsCol}'");
            if ($chk_ts && $chk_ts->num_rows === 0) {
                @$conn->query("ALTER TABLE store_tbl ADD COLUMN `{$tsCol}` TIMESTAMP NULL DEFAULT NULL");
            } elseif ($chk_ts && ($colDef = $chk_ts->fetch_assoc())) {
                if (strtoupper($colDef['Null'] ?? '') !== 'YES' || $colDef['Default'] !== null) {
                    @$conn->query("ALTER TABLE store_tbl MODIFY COLUMN `{$tsCol}` TIMESTAMP NULL DEFAULT NULL");
                }
            }
        }
        // Clear any MySQL zero-dates or bogus pre-delivery used_at defaults on un-delivered store rows
        @$conn->query("UPDATE store_tbl SET delivered_at = NULL WHERE CAST(delivered_at AS CHAR) LIKE '0000-00-00%'");
        @$conn->query("UPDATE store_tbl SET approved_at = NULL WHERE CAST(approved_at AS CHAR) LIKE '0000-00-00%'");
        @$conn->query("UPDATE store_tbl SET returned_at = NULL WHERE CAST(returned_at AS CHAR) LIKE '0000-00-00%'");
        @$conn->query("UPDATE store_tbl SET used_at = NULL WHERE CAST(used_at AS CHAR) LIKE '0000-00-00%' OR (delivered_to IS NULL AND delivered_at IS NULL AND delivery_status = 'pending' AND approved_at IS NULL AND returned_at IS NULL AND (return_reason IS NULL OR return_reason = '') AND used_at IS NOT NULL)");
        @$conn->query("ALTER TABLE store_tbl MODIFY COLUMN delivery_status ENUM('pending','accepted','rejected','used') DEFAULT 'pending'");

        @$conn->query("CREATE TABLE IF NOT EXISTS login_attempts_tbl (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            username VARCHAR(100) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ip_time (ip_address, attempt_time),
            KEY idx_user_time (username, attempt_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Performance indexes for customer_tbl server-side DataTables search/filter/sort
        $customerIndexes = [
            'idx_cust_name'          => 'name',
            'idx_cust_username'      => 'username',
            'idx_cust_phone'         => 'phone',
            'idx_cust_billing_date'  => 'billing_date',
            'idx_cust_pppoe'         => 'pppoe_status',
            'idx_cust_inactive_date'     => 'inactive_date',
            'idx_cust_inactive_eff_date' => 'inactive_effective_date',
        ];
        foreach ($customerIndexes as $idxName => $colExpr) {
            $chk_idx = $conn->query("SHOW INDEX FROM customer_tbl WHERE Key_name = '$idxName'");
            if ($chk_idx && $chk_idx->num_rows === 0) {
                @$conn->query("ALTER TABLE customer_tbl ADD INDEX `$idxName` (`$colExpr`)");
            }
        }

        // support_ticket_tbl technician assignment columns
        $chk_ta_to = $conn->query("SHOW COLUMNS FROM support_ticket_tbl LIKE 'assigned_to'");
        if ($chk_ta_to && $chk_ta_to->num_rows === 0) {
            @$conn->query("ALTER TABLE support_ticket_tbl ADD COLUMN assigned_to INT(11) DEFAULT NULL AFTER created_by");
        }
        $chk_ta_by = $conn->query("SHOW COLUMNS FROM support_ticket_tbl LIKE 'assigned_by'");
        if ($chk_ta_by && $chk_ta_by->num_rows === 0) {
            @$conn->query("ALTER TABLE support_ticket_tbl ADD COLUMN assigned_by VARCHAR(100) DEFAULT NULL AFTER assigned_to");
        }
        $chk_ta_at = $conn->query("SHOW COLUMNS FROM support_ticket_tbl LIKE 'assigned_at'");
        if ($chk_ta_at && $chk_ta_at->num_rows === 0) {
            @$conn->query("ALTER TABLE support_ticket_tbl ADD COLUMN assigned_at TIMESTAMP NULL DEFAULT NULL AFTER assigned_by");
        }
        $chk_ta_idx = $conn->query("SHOW INDEX FROM support_ticket_tbl WHERE Key_name = 'idx_ticket_assigned_to'");
        if ($chk_ta_idx && $chk_ta_idx->num_rows === 0) {
            @$conn->query("ALTER TABLE support_ticket_tbl ADD INDEX `idx_ticket_assigned_to` (`assigned_to`)");
        }

        // portal_user_tbl background notification token for Linko Android app
        $chk_pu_tok = $conn->query("SHOW COLUMNS FROM portal_user_tbl LIKE 'app_notif_token'");
        if ($chk_pu_tok && $chk_pu_tok->num_rows === 0) {
            @$conn->query("ALTER TABLE portal_user_tbl ADD COLUMN app_notif_token VARCHAR(128) DEFAULT NULL");
        }
        $chk_pu_idx = $conn->query("SHOW INDEX FROM portal_user_tbl WHERE Key_name = 'idx_pu_app_token'");
        if ($chk_pu_idx && $chk_pu_idx->num_rows === 0) {
            @$conn->query("ALTER TABLE portal_user_tbl ADD INDEX `idx_pu_app_token` (`app_notif_token`)");
        }

        // sms_settings_tbl & sms_history_tbl
        @$conn->query("CREATE TABLE IF NOT EXISTS sms_settings_tbl (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            gateway_url VARCHAR(255) DEFAULT '',
            api_key VARCHAR(255) DEFAULT '',
            sender_id VARCHAR(100) DEFAULT '',
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $chk_sms_cnt = $conn->query("SELECT COUNT(*) AS cnt FROM sms_settings_tbl");
        if ($chk_sms_cnt && ($cntRow = $chk_sms_cnt->fetch_assoc()) && intval($cntRow['cnt']) === 0) {
            @$conn->query("INSERT INTO sms_settings_tbl (gateway_url, api_key, sender_id, is_active) VALUES ('', '', '', 1)");
        }
        @$conn->query("CREATE TABLE IF NOT EXISTS sms_history_tbl (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipient_number VARCHAR(50) NOT NULL,
            message TEXT NOT NULL,
            status VARCHAR(50) NOT NULL,
            api_response TEXT,
            sent_by INT,
            bulk_numbers TEXT DEFAULT NULL,
            sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $chk_sms_bn = $conn->query("SHOW COLUMNS FROM sms_history_tbl LIKE 'bulk_numbers'");
        if ($chk_sms_bn && $chk_sms_bn->num_rows === 0) {
            @$conn->query("ALTER TABLE sms_history_tbl ADD COLUMN bulk_numbers TEXT DEFAULT NULL AFTER sent_by");
        }

        // VoIP Softphone tables
        @$conn->query("CREATE TABLE IF NOT EXISTS voip_settings_tbl (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            wss_url VARCHAR(255) DEFAULT '',
            sip_domain VARCHAR(255) DEFAULT '',
            stun_server VARCHAR(255) DEFAULT 'stun:stun.l.google.com:19302',
            turn_server VARCHAR(255) DEFAULT '',
            turn_username VARCHAR(120) DEFAULT '',
            turn_password VARCHAR(120) DEFAULT '',
            outbound_prefix VARCHAR(20) DEFAULT '',
            auto_answer TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $chk_voip_cnt = $conn->query("SELECT COUNT(*) AS cnt FROM voip_settings_tbl");
        if ($chk_voip_cnt && ($vRow = $chk_voip_cnt->fetch_assoc()) && intval($vRow['cnt']) === 0) {
            @$conn->query("INSERT INTO voip_settings_tbl (wss_url, sip_domain, stun_server, is_active) VALUES ('', '', 'stun:stun.l.google.com:19302', 1)");
        }

        @$conn->query("CREATE TABLE IF NOT EXISTS voip_extensions_tbl (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            portal_user_id INT(11) NOT NULL UNIQUE,
            account_name VARCHAR(120) DEFAULT '',
            sip_server VARCHAR(255) DEFAULT '',
            sip_domain VARCHAR(255) DEFAULT '',
            sip_extension VARCHAR(64) NOT NULL,
            auth_username VARCHAR(64) DEFAULT '',
            sip_password VARCHAR(255) NOT NULL,
            display_name VARCHAR(120) DEFAULT '',
            wss_port INT(11) DEFAULT 8089,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $voipExtExtraCols = [
            'account_name'  => "VARCHAR(120) DEFAULT '' AFTER portal_user_id",
            'sip_server'    => "VARCHAR(255) DEFAULT '' AFTER account_name",
            'sip_domain'    => "VARCHAR(255) DEFAULT '' AFTER sip_server",
            'auth_username' => "VARCHAR(64) DEFAULT '' AFTER sip_extension",
            'wss_port'      => "INT(11) DEFAULT 8089 AFTER display_name"
        ];
        foreach ($voipExtExtraCols as $colName => $colDef) {
            $chkCol = $conn->query("SHOW COLUMNS FROM voip_extensions_tbl LIKE '{$colName}'");
            if ($chkCol && $chkCol->num_rows === 0) {
                @$conn->query("ALTER TABLE voip_extensions_tbl ADD COLUMN {$colName} {$colDef}");
            }
        }

        @$conn->query("CREATE TABLE IF NOT EXISTS voip_call_logs_tbl (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            portal_user_id INT(11) DEFAULT NULL,
            extension VARCHAR(64) DEFAULT '',
            direction ENUM('outgoing', 'incoming') NOT NULL DEFAULT 'outgoing',
            remote_number VARCHAR(64) NOT NULL,
            customer_id INT(11) DEFAULT NULL,
            status ENUM('answered', 'missed', 'rejected', 'failed', 'busy') NOT NULL DEFAULT 'answered',
            duration_seconds INT(11) NOT NULL DEFAULT 0,
            note VARCHAR(255) DEFAULT '',
            started_at DATETIME NOT NULL,
            ended_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_voip_started (started_at),
            INDEX idx_voip_customer (customer_id),
            INDEX idx_voip_user (portal_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['__schema_verified_v15'] = true;
        }
    } catch (Throwable $e) {
        // Suppress to ensure requests continue smoothly
    }
}
?>
