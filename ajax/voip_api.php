<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$userId    = intval($_SESSION['user_id']);
$canManage = function_exists('can_manage_voip_settings') && can_manage_voip_settings();
$action    = trim($_REQUEST['action'] ?? 'get_config');

// Release PHP session file lock immediately so concurrent AJAX requests (get_config, test_connection, list_extensions, save_my_account) never block each other
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

function voip_ensure_ext_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = [
            'account_name'  => "VARCHAR(120) DEFAULT '' AFTER portal_user_id",
            'sip_server'    => "VARCHAR(255) DEFAULT '' AFTER account_name",
            'sip_domain'    => "VARCHAR(255) DEFAULT '' AFTER sip_server",
            'auth_username' => "VARCHAR(64) DEFAULT '' AFTER sip_extension",
            'wss_port'      => "INT(11) DEFAULT 8089 AFTER display_name"
        ];
        foreach ($cols as $c => $def) {
            $chk = $conn->query("SHOW COLUMNS FROM voip_extensions_tbl LIKE '{$c}'");
            if ($chk && $chk->num_rows === 0) {
                $conn->query("ALTER TABLE voip_extensions_tbl ADD COLUMN {$c} {$def}");
            }
        }
    } catch (Throwable $e) {}
}

function voip_digits_only($num) {
    return preg_replace('/[^0-9]/', '', (string)$num);
}

function voip_extract_host($serverOrUrl) {
    $raw = trim((string)$serverOrUrl);
    if ($raw === '') return '';
    if (preg_match('/^wss?:\/\//i', $raw)) {
        $p = @parse_url($raw);
        return (string)($p['host'] ?? '');
    }
    // Plain host or host:port
    $clean = preg_replace('/\/.*$/', '', $raw);
    $clean = preg_replace('/:[0-9]+$/', '', $clean);
    return trim($clean);
}

function voip_build_wss_url($sipServer, $wssPort = 8089) {
    $raw = trim((string)$sipServer);
    if ($raw === '') return '';
    if (preg_match('/^wss?:\/\//i', $raw)) {
        return $raw;
    }
    $port = intval($wssPort) > 0 ? intval($wssPort) : 8089;
    $host = voip_extract_host($raw);
    if ($host === '') return '';
    return "wss://{$host}:{$port}/ws";
}

function voip_find_customer_by_phone($conn, $rawNumber) {
    $digits = voip_digits_only($rawNumber);
    if ($digits === '' || strlen($digits) < 6) {
        return null;
    }

    $tail10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
    $sql = "SELECT c.id, c.name, c.username, c.phone, c.status, c.pppoe_status,
                   c.previous_due, c.advance_payment, c.billing_date,
                   COALESCE(a.area_name, '') AS area_name,
                   COALESCE(p.given_name, '') AS package_name
            FROM customer_tbl c
            LEFT JOIN area_tbl a ON c.area_id = a.id
            LEFT JOIN package_tbl p ON c.package_id = p.id
            WHERE c.phone IS NOT NULL AND TRIM(c.phone) != ''
              AND (
                  REPLACE(REPLACE(REPLACE(TRIM(c.phone), '+', ''), '-', ''), ' ', '') = ?
                  OR RIGHT(REPLACE(REPLACE(REPLACE(TRIM(c.phone), '+', ''), '-', ''), ' ', ''), 10) = ?
              )
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ss', $digits, $tail10);
    $stmt->execute();
    $res = $stmt->get_result();
    $cust = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
    $stmt->close();

    if ($cust) {
        $due = round((float)($cust['previous_due'] ?? 0) - (float)($cust['advance_payment'] ?? 0), 2);
        $cust['id'] = intval($cust['id']);
        $cust['due_balance'] = $due;
    }
    return $cust;
}

// ── 1. Get Current User's VoIP Config ─────────────────────────────────────────
if ($action === 'get_config') {
    voip_ensure_ext_schema($conn);
    $settings = [
        'wss_url'         => '',
        'sip_domain'      => '',
        'stun_server'     => 'stun:stun.l.google.com:19302',
        'turn_server'     => '',
        'turn_username'   => '',
        'turn_password'   => '',
        'outbound_prefix' => '',
        'auto_answer'     => 0,
        'is_active'       => 1
    ];
    $sRes = @$conn->query("SELECT * FROM voip_settings_tbl LIMIT 1");
    if ($sRes && ($sRow = $sRes->fetch_assoc())) {
        $settings = array_merge($settings, $sRow);
    }

    $ext = null;
    $eStmt = $conn->prepare("SELECT account_name, sip_server, sip_domain, sip_extension, auth_username, sip_password, display_name, wss_port, is_active FROM voip_extensions_tbl WHERE portal_user_id = ? LIMIT 1");
    if ($eStmt) {
        $eStmt->bind_param('i', $userId);
        $eStmt->execute();
        $eRes = $eStmt->get_result();
        if ($eRes && ($eRow = $eRes->fetch_assoc())) {
            $ext = $eRow;
        }
        $eStmt->close();
    }

    $extWssPort = $ext ? (intval($ext['wss_port'] ?? 8089) ?: 8089) : 8089;
    $userWssUrl = ($ext && trim((string)($ext['sip_server'] ?? '')) !== '')
        ? voip_build_wss_url($ext['sip_server'], $extWssPort)
        : '';
    $userDomain = ($ext && trim((string)($ext['sip_domain'] ?? '')) !== '')
        ? trim((string)$ext['sip_domain'])
        : ($ext && trim((string)($ext['sip_server'] ?? '')) !== '' ? voip_extract_host($ext['sip_server']) : '');

    $effectiveWssUrl = $userWssUrl !== '' ? $userWssUrl : (string)($settings['wss_url'] ?? '');
    $effectiveDomain = $userDomain !== '' ? $userDomain : (string)($settings['sip_domain'] ?? '');

    echo json_encode([
        'status'     => 'success',
        'can_manage' => $canManage,
        'settings'   => [
            'wss_url'         => $effectiveWssUrl,
            'sip_domain'      => $effectiveDomain,
            'global_wss_url'  => (string)($settings['wss_url'] ?? ''),
            'global_domain'   => (string)($settings['sip_domain'] ?? ''),
            'stun_server'     => (string)($settings['stun_server'] ?? 'stun:stun.l.google.com:19302'),
            'turn_server'     => (string)($settings['turn_server'] ?? ''),
            'turn_username'   => (string)($settings['turn_username'] ?? ''),
            'turn_password'   => (string)($settings['turn_password'] ?? ''),
            'outbound_prefix' => (string)($settings['outbound_prefix'] ?? ''),
            'auto_answer'     => intval($settings['auto_answer'] ?? 0),
            'is_active'       => intval($settings['is_active'] ?? 0)
        ],
        'extension'  => $ext ? [
            'account_name'  => (string)($ext['account_name'] ?? ''),
            'sip_server'    => (string)($ext['sip_server'] ?? ''),
            'sip_domain'    => (string)($ext['sip_domain'] ?? ''),
            'sip_extension' => (string)$ext['sip_extension'],
            'auth_username' => (string)($ext['auth_username'] ?? ''),
            'sip_password'  => (string)$ext['sip_password'],
            'display_name'  => (string)($ext['display_name'] ?: ($_SESSION['username'] ?? '')),
            'wss_port'      => $extWssPort,
            'is_active'     => intval($ext['is_active'] ?? 1)
        ] : null
    ]);
    exit;
}

// ── 1B. Save Current Logged-in User's Own MicroSIP-Style Account ─────────────
if ($action === 'save_my_account' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $accountName = trim($_POST['account_name'] ?? '');
    $sipServer   = trim($_POST['sip_server'] ?? '');
    $sipDomain   = trim($_POST['sip_domain'] ?? '');
    $sipExt      = trim($_POST['sip_extension'] ?? '');
    $authUser    = trim($_POST['auth_username'] ?? '');
    $sipPass     = trim($_POST['sip_password'] ?? '');
    $displayName = trim($_POST['display_name'] ?? '');
    $wssPort     = intval($_POST['wss_port'] ?? 8089);
    if ($wssPort <= 0 || $wssPort > 65535) {
        $wssPort = 8089;
    }

    if ($sipDomain === '' && $sipServer !== '') {
        $sipDomain = voip_extract_host($sipServer);
    }
    if ($sipServer === '' && $sipDomain !== '') {
        $sipServer = $sipDomain;
    }

    if ($sipExt === '' || $sipPass === '' || ($sipServer === '' && $sipDomain === '')) {
        echo json_encode(['status' => 'error', 'message' => 'SIP Server/Domain, Username, and Password are required.']);
        exit;
    }

    voip_ensure_ext_schema($conn);
    $isActive = 1;
    try {
        $stmt = $conn->prepare("INSERT INTO voip_extensions_tbl
                                (portal_user_id, account_name, sip_server, sip_domain, sip_extension, auth_username, sip_password, display_name, wss_port, is_active)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE
                                account_name = VALUES(account_name),
                                sip_server = VALUES(sip_server),
                                sip_domain = VALUES(sip_domain),
                                sip_extension = VALUES(sip_extension),
                                auth_username = VALUES(auth_username),
                                sip_password = VALUES(sip_password),
                                display_name = VALUES(display_name),
                                wss_port = VALUES(wss_port),
                                is_active = VALUES(is_active)");
        if ($stmt) {
            $stmt->bind_param('isssssssii', $userId, $accountName, $sipServer, $sipDomain, $sipExt, $authUser, $sipPass, $displayName, $wssPort, $isActive);
            if ($stmt->execute()) {
                $stmt->close();
                echo json_encode([
                    'status'  => 'success',
                    'wss_url' => voip_build_wss_url($sipServer, $wssPort),
                    'message' => "Account saved for extension {$sipExt}."
                ]);
                exit;
            }
            $stmt->close();
        }
        echo json_encode(['status' => 'error', 'message' => 'Failed to save your SIP account settings.']);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'DB Error: ' . $e->getMessage()]);
    }
    exit;
}

// ── 2. Lookup Customer by Phone ───────────────────────────────────────────────
if ($action === 'lookup_customer') {
    $phone = trim($_REQUEST['phone'] ?? '');
    $cust = voip_find_customer_by_phone($conn, $phone);
    echo json_encode([
        'status'   => 'success',
        'customer' => $cust
    ]);
    exit;
}

// ── 2B. List Available Transfer Target Extensions (For All Staff) ─────────────
if ($action === 'get_transfer_targets') {
    voip_ensure_ext_schema($conn);
    $targets = [];
    try {
        $tSql = "SELECT ve.portal_user_id, ve.sip_extension, ve.display_name, ve.account_name,
                        COALESCE(e.full_name, pu.username) AS staff_name,
                        COALESCE(r.role_name, '') AS role_name
                 FROM voip_extensions_tbl ve
                 JOIN portal_user_tbl pu ON ve.portal_user_id = pu.id
                 LEFT JOIN employee_tbl e ON pu.employee_id = e.id
                 LEFT JOIN role_tbl r ON pu.role_id = r.id
                 WHERE ve.is_active = 1
                   AND ve.sip_extension != ''
                   AND ve.portal_user_id != ?
                 ORDER BY ve.sip_extension ASC";
        $tStmt = $conn->prepare($tSql);
        if ($tStmt) {
            $tStmt->bind_param('i', $userId);
            $tStmt->execute();
            $tRes = $tStmt->get_result();
            while ($tr = $tRes->fetch_assoc()) {
                $targets[] = [
                    'sip_extension' => (string)$tr['sip_extension'],
                    'label'         => (string)($tr['display_name'] ?: $tr['staff_name']),
                    'staff_name'    => (string)$tr['staff_name'],
                    'role_name'     => (string)$tr['role_name']
                ];
            }
            $tStmt->close();
        }
    } catch (Throwable $e) {}

    echo json_encode([
        'status'  => 'success',
        'targets' => $targets
    ]);
    exit;
}

// ── 3. Log Call Record ────────────────────────────────────────────────────────
if ($action === 'log_call' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $direction    = ($_POST['direction'] ?? 'outgoing') === 'incoming' ? 'incoming' : 'outgoing';
    $remoteNumber = trim($_POST['remote_number'] ?? '');
    $customerId   = intval($_POST['customer_id'] ?? 0);
    $statusRaw    = trim($_POST['call_status'] ?? 'answered');
    $allowedStat  = ['answered', 'missed', 'rejected', 'failed', 'busy'];
    $callStatus   = in_array($statusRaw, $allowedStat, true) ? $statusRaw : 'answered';
    $duration     = max(0, intval($_POST['duration_seconds'] ?? 0));
    $extension    = trim($_POST['extension'] ?? '');
    $note         = substr(trim($_POST['note'] ?? ''), 0, 250);
    $startedAt    = trim($_POST['started_at'] ?? '');
    $endedAt      = trim($_POST['ended_at'] ?? '');

    if ($remoteNumber === '') {
        echo json_encode(['status' => 'error', 'message' => 'Remote number is required.']);
        exit;
    }

    if ($startedAt === '' || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $startedAt)) {
        $startedAt = date('Y-m-d H:i:s');
    }
    if ($endedAt === '' || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $endedAt)) {
        $endedAt = date('Y-m-d H:i:s');
    }

    if ($customerId <= 0) {
        $matched = voip_find_customer_by_phone($conn, $remoteNumber);
        if ($matched) {
            $customerId = intval($matched['id']);
        }
    }
    $custIdParam = $customerId > 0 ? $customerId : null;

    if ($extension === '') {
        $eStmt = $conn->prepare("SELECT sip_extension FROM voip_extensions_tbl WHERE portal_user_id = ? LIMIT 1");
        if ($eStmt) {
            $eStmt->bind_param('i', $userId);
            $eStmt->execute();
            $eRes = $eStmt->get_result();
            if ($eRes && ($er = $eRes->fetch_assoc())) {
                $extension = $er['sip_extension'];
            }
            $eStmt->close();
        }
    }

    $stmt = $conn->prepare("INSERT INTO voip_call_logs_tbl (portal_user_id, extension, direction, remote_number, customer_id, status, duration_seconds, note, started_at, ended_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('isssisssss', $userId, $extension, $direction, $remoteNumber, $custIdParam, $callStatus, $duration, $note, $startedAt, $endedAt);
        $ok = $stmt->execute();
        $insertId = $stmt->insert_id;
        $stmt->close();
        if ($ok) {
            echo json_encode(['status' => 'success', 'log_id' => $insertId]);
            exit;
        }
    }
    echo json_encode(['status' => 'error', 'message' => 'Failed to save call log.']);
    exit;
}

// ── 4. Fetch Call History & Summary Stats ─────────────────────────────────────
if ($action === 'get_history') {
    $dirFilter  = trim($_REQUEST['direction'] ?? '');
    $statFilter = trim($_REQUEST['call_status'] ?? '');
    $limit      = max(10, min(500, intval($_REQUEST['limit'] ?? 200)));

    $stats = ['total' => 0, 'incoming' => 0, 'outgoing' => 0, 'missed' => 0, 'today' => 0];
    $stRes = @$conn->query("SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN direction = 'incoming' THEN 1 ELSE 0 END) AS incoming,
        SUM(CASE WHEN direction = 'outgoing' THEN 1 ELSE 0 END) AS outgoing,
        SUM(CASE WHEN status = 'missed' THEN 1 ELSE 0 END) AS missed,
        SUM(CASE WHEN DATE(started_at) = CURDATE() THEN 1 ELSE 0 END) AS today
        FROM voip_call_logs_tbl");
    if ($stRes && ($sr = $stRes->fetch_assoc())) {
        $stats = [
            'total'    => intval($sr['total'] ?? 0),
            'incoming' => intval($sr['incoming'] ?? 0),
            'outgoing' => intval($sr['outgoing'] ?? 0),
            'missed'   => intval($sr['missed'] ?? 0),
            'today'    => intval($sr['today'] ?? 0)
        ];
    }

    $where = ['1=1'];
    $params = [];
    $types = '';
    if (in_array($dirFilter, ['incoming', 'outgoing'], true)) {
        $where[] = 'l.direction = ?';
        $params[] = $dirFilter;
        $types .= 's';
    }
    if (in_array($statFilter, ['answered', 'missed', 'rejected', 'failed', 'busy'], true)) {
        $where[] = 'l.status = ?';
        $params[] = $statFilter;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT l.*,
                   c.name AS customer_name, c.username AS customer_username,
                   COALESCE(e.full_name, pu.username, 'Staff') AS agent_name
            FROM voip_call_logs_tbl l
            LEFT JOIN customer_tbl c ON l.customer_id = c.id
            LEFT JOIN portal_user_tbl pu ON l.portal_user_id = pu.id
            LEFT JOIN employee_tbl e ON pu.employee_id = e.id
            WHERE $whereSql
            ORDER BY l.started_at DESC, l.id DESC
            LIMIT ?";
    $params[] = $limit;
    $types .= 'i';

    $logs = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $logs[] = $row;
        }
        $stmt->close();
    }

    echo json_encode([
        'status' => 'success',
        'stats'  => $stats,
        'logs'   => $logs
    ]);
    exit;
}

// ── 4B. Test PBX TCP Reachability ─────────────────────────────────────────────
if ($action === 'test_connection') {
    $rawInput = trim($_REQUEST['wss_url'] ?? ($_REQUEST['sip_server'] ?? ''));
    $wssPort  = intval($_REQUEST['wss_port'] ?? 8089);
    $wssUrl   = voip_build_wss_url($rawInput, $wssPort);
    $parts    = @parse_url($wssUrl);
    $host     = $parts['host'] ?? '';
    $scheme   = strtolower($parts['scheme'] ?? 'wss');
    $port     = intval($parts['port'] ?? ($scheme === 'wss' ? 8089 : 8088));

    if ($host === '' || !in_array($scheme, ['wss', 'ws'], true) || $port <= 0 || $port > 65535) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid WebSocket URL. Expected format: wss://host:8089/ws']);
        exit;
    }

    $errno = 0;
    $errstr = '';
    $t0 = microtime(true);
    $fp = @fsockopen($host, $port, $errno, $errstr, 4);
    $ms = round((microtime(true) - $t0) * 1000);
    if ($fp) {
        fclose($fp);
        echo json_encode([
            'status'  => 'success',
            'tcp_ok'  => true,
            'host'    => $host,
            'port'    => $port,
            'latency' => $ms,
            'message' => "Server TCP reachable at {$host}:{$port} ({$ms} ms)."
        ]);
    } else {
        echo json_encode([
            'status'  => 'error',
            'tcp_ok'  => false,
            'host'    => $host,
            'port'    => $port,
            'message' => "Cannot reach {$host}:{$port} from portal server ({$errstr}). Open TCP {$port} on Issabel firewall / http.conf."
        ]);
    }
    exit;
}

// ── Admin / Owner Only Endpoints ──────────────────────────────────────────────
if (!$canManage) {
    echo json_encode(['status' => 'error', 'message' => 'Permission denied. Global Admin or Owner access required.']);
    exit;
}

// ── 5. Save PBX / WSS Settings ────────────────────────────────────────────────
if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $wssUrl         = trim($_POST['wss_url'] ?? '');
    $sipDomain      = trim($_POST['sip_domain'] ?? '');
    $stunServer     = trim($_POST['stun_server'] ?? 'stun:stun.l.google.com:19302');
    $turnServer     = trim($_POST['turn_server'] ?? '');
    $turnUser       = trim($_POST['turn_username'] ?? '');
    $turnPass       = trim($_POST['turn_password'] ?? '');
    $outboundPrefix = trim($_POST['outbound_prefix'] ?? '');
    $autoAnswer     = isset($_POST['auto_answer']) ? 1 : 0;
    $isActive       = isset($_POST['is_active']) ? 1 : 0;

    if ($wssUrl === '' || $sipDomain === '') {
        echo json_encode(['status' => 'error', 'message' => 'WSS Server URL and SIP Domain are required.']);
        exit;
    }

    $chk = $conn->query("SELECT id FROM voip_settings_tbl LIMIT 1");
    if ($chk && $chk->num_rows > 0) {
        $idRow = $chk->fetch_assoc();
        $sid = intval($idRow['id']);
        $stmt = $conn->prepare("UPDATE voip_settings_tbl SET wss_url = ?, sip_domain = ?, stun_server = ?, turn_server = ?, turn_username = ?, turn_password = ?, outbound_prefix = ?, auto_answer = ?, is_active = ? WHERE id = ?");
        $stmt->bind_param('sssssssiii', $wssUrl, $sipDomain, $stunServer, $turnServer, $turnUser, $turnPass, $outboundPrefix, $autoAnswer, $isActive, $sid);
    } else {
        $stmt = $conn->prepare("INSERT INTO voip_settings_tbl (wss_url, sip_domain, stun_server, turn_server, turn_username, turn_password, outbound_prefix, auto_answer, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sssssssii', $wssUrl, $sipDomain, $stunServer, $turnServer, $turnUser, $turnPass, $outboundPrefix, $autoAnswer, $isActive);
    }

    if ($stmt && $stmt->execute()) {
        $stmt->close();
        echo json_encode(['status' => 'success', 'message' => 'VoIP PBX settings saved successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to save VoIP settings.']);
    }
    exit;
}

// ── 6. List Staff SIP Extensions ──────────────────────────────────────────────
if ($action === 'list_extensions') {
    voip_ensure_ext_schema($conn);
    $extensions = [];
    try {
        $sql = "SELECT ve.*, pu.username AS portal_username,
                       COALESCE(e.full_name, pu.username) AS staff_name,
                       COALESCE(r.role_name, '') AS role_name
                FROM voip_extensions_tbl ve
                JOIN portal_user_tbl pu ON ve.portal_user_id = pu.id
                LEFT JOIN employee_tbl e ON pu.employee_id = e.id
                LEFT JOIN role_tbl r ON pu.role_id = r.id
                ORDER BY ve.sip_extension ASC";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $extensions[] = $row;
            }
        }
    } catch (Throwable $e) {}

    $users = [];
    try {
        $uSql = "SELECT pu.id, pu.username, COALESCE(e.full_name, pu.username) AS staff_name, COALESCE(r.role_name, '') AS role_name
                 FROM portal_user_tbl pu
                 LEFT JOIN employee_tbl e ON pu.employee_id = e.id
                 LEFT JOIN role_tbl r ON pu.role_id = r.id
                 WHERE COALESCE(pu.is_active, 1) = 1
                 ORDER BY staff_name ASC";
        $uRes = $conn->query($uSql);
        if ($uRes) {
            while ($ur = $uRes->fetch_assoc()) {
                $users[] = $ur;
            }
        }
    } catch (Throwable $e) {
        try {
            $uRes2 = $conn->query("SELECT pu.id, pu.username, COALESCE(e.full_name, pu.username) AS staff_name, COALESCE(r.role_name, '') AS role_name FROM portal_user_tbl pu LEFT JOIN employee_tbl e ON pu.employee_id = e.id LEFT JOIN role_tbl r ON pu.role_id = r.id ORDER BY staff_name ASC");
            if ($uRes2) {
                while ($ur = $uRes2->fetch_assoc()) {
                    $users[] = $ur;
                }
            }
        } catch (Throwable $e2) {}
    }

    echo json_encode([
        'status'     => 'success',
        'extensions' => $extensions,
        'users'      => $users
    ]);
    exit;
}

// ── 7. Save Staff SIP Extension ───────────────────────────────────────────────
if ($action === 'save_extension' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $portalUserId = intval($_POST['portal_user_id'] ?? 0);
    $sipExt       = trim($_POST['sip_extension'] ?? '');
    $sipPass      = trim($_POST['sip_password'] ?? '');
    $displayName  = trim($_POST['display_name'] ?? '');
    $isActive     = isset($_POST['ext_is_active']) ? 1 : 0;

    if ($portalUserId <= 0 || $sipExt === '' || $sipPass === '') {
        echo json_encode(['status' => 'error', 'message' => 'Staff user, SIP Extension, and SIP Password are required.']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO voip_extensions_tbl (portal_user_id, sip_extension, sip_password, display_name, is_active)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE
                            sip_extension = VALUES(sip_extension),
                            sip_password = VALUES(sip_password),
                            display_name = VALUES(display_name),
                            is_active = VALUES(is_active)");
    if ($stmt) {
        $stmt->bind_param('isssi', $portalUserId, $sipExt, $sipPass, $displayName, $isActive);
        if ($stmt->execute()) {
            $stmt->close();
            echo json_encode(['status' => 'success', 'message' => "SIP Extension {$sipExt} saved successfully."]);
            exit;
        }
        $stmt->close();
    }
    echo json_encode(['status' => 'error', 'message' => 'Failed to save SIP extension.']);
    exit;
}

// ── 8. Delete Staff SIP Extension ─────────────────────────────────────────────
if ($action === 'delete_extension' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $extId = intval($_POST['id'] ?? 0);
    if ($extId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid extension ID.']);
        exit;
    }
    $stmt = $conn->prepare("DELETE FROM voip_extensions_tbl WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param('i', $extId);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['status' => 'success', 'message' => 'Extension assignment removed.']);
        exit;
    }
    echo json_encode(['status' => 'error', 'message' => 'Failed to remove extension.']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>
