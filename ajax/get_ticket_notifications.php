<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../includes/db.php';

header('Content-Type: application/json');

// Support persistent Linko Android background monitor token when WebView session cookie expired / app was closed
if (!isset($_SESSION['user_id'])) {
    $token = trim($_SERVER['HTTP_X_LINKO_TOKEN'] ?? ($_GET['token'] ?? ''));
    if ($token !== '' && preg_match('/^[a-f0-9]{32,128}$/i', $token)) {
        $chk_col = @$conn->query("SHOW COLUMNS FROM portal_user_tbl LIKE 'app_notif_token'");
        if ($chk_col && $chk_col->num_rows > 0) {
            $t_stmt = $conn->prepare("SELECT pu.id, pu.employee_id, pu.username, pu.role_id, r.role_name, r.permissions
                                      FROM portal_user_tbl pu
                                      LEFT JOIN role_tbl r ON pu.role_id = r.id
                                      WHERE pu.app_notif_token = ? AND pu.is_active = 1
                                      LIMIT 1");
            if ($t_stmt) {
                $t_stmt->bind_param("s", $token);
                $t_stmt->execute();
                $t_res = $t_stmt->get_result();
                if ($t_row = $t_res->fetch_assoc()) {
                    $_SESSION['user_id'] = $t_row['id'];
                    $_SESSION['employee_id'] = $t_row['employee_id'];
                    $_SESSION['username'] = $t_row['username'];
                    $_SESSION['role_id'] = $t_row['role_id'];
                    $_SESSION['role_name'] = $t_row['role_name'];
                    $_SESSION['permissions'] = $t_row['permissions'];
                }
                $t_stmt->close();
            }
        }
    }
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'status' => 'unauthenticated',
        'message' => 'Not logged in',
        'events' => [],
        'upcoming_alarms' => []
    ]);
    exit();
}

require_once '../includes/auth.php';
require_once '../includes/ticket_helpers.php';

// Ensure persistent background monitor token exists for this user so Android receives alerts when closed
$app_token = '';
$uid = intval($_SESSION['user_id']);
if ($uid > 0) {
    $tok_stmt = $conn->prepare("SELECT app_notif_token FROM portal_user_tbl WHERE id = ? LIMIT 1");
    if ($tok_stmt) {
        $tok_stmt->bind_param("i", $uid);
        $tok_stmt->execute();
        $tok_res = $tok_stmt->get_result();
        if ($tok_row = $tok_res->fetch_assoc()) {
            $app_token = trim($tok_row['app_notif_token'] ?? '');
        }
        $tok_stmt->close();
    }
    if ($app_token === '') {
        try {
            $app_token = bin2hex(random_bytes(32));
            $up_tok = $conn->prepare("UPDATE portal_user_tbl SET app_notif_token = ? WHERE id = ?");
            if ($up_tok) {
                $up_tok->bind_param("si", $app_token, $uid);
                $up_tok->execute();
                $up_tok->close();
            }
        } catch (Throwable $e) {
            $app_token = '';
        }
    }
}

$db_time_res = $conn->query("SELECT NOW() AS current_db_time");
$current_db_time = ($db_time_res && $r = $db_time_res->fetch_assoc()) ? $r['current_db_time'] : date('Y-m-d H:i:s');
$now_ts = strtotime($current_db_time);

$perms = get_decoded_user_permissions();
$role_lower = strtolower(trim($_SESSION['role_name'] ?? ''));

$tickets_path = 'support_tickets.php';
$equipments_path = 'transmission/equipments.php';
$store_path = 'store.php';

if ($role_lower === 'sysadmin' || !empty($perms['global_full_access'])) {
    $tickets_path = 'support_tickets.php';
    $store_path = 'store.php';
} elseif (!empty($perms['owner_full_access']) || $role_lower === 'owner') {
    $tickets_path = 'owner/support_tickets.php';
    $store_path = 'owner/store.php';
} elseif (!empty($perms['noc_full_access'])) {
    $tickets_path = 'nocportal/support_tickets.php';
    $store_path = 'nocportal/store.php';
} elseif (!empty($perms['transmission_full_access'])) {
    $tickets_path = 'transmission/support_tickets.php';
    $equipments_path = 'transmission/equipments.php';
} elseif (!empty($perms['manager_full_access'])) {
    $tickets_path = 'manager/support_tickets.php';
    $store_path = 'manager/store.php';
} elseif (!empty($perms['billing_full_access'])) {
    $tickets_path = 'billingportal/support_tickets.php';
    $store_path = 'store.php';
} elseif (!empty($perms['txbill_full_access'])) {
    $tickets_path = 'txbill/support_tickets.php';
    $equipments_path = 'txbill/equipments.php';
}

$is_tech = is_ticket_technician_user();
$my_emp_id = get_current_ticket_employee_id($conn);

$events = [];
$upcoming_alarms = [];
$warn_lead_sec = 600; // 10 minutes before threshold

// ---------------------------------------------------------------------------
// 1. SUPPORT TICKET ALERTS (Assign, 10m Before Threshold, Threshold Reached)
// ---------------------------------------------------------------------------
$can_see_tickets = has_permission('support_ticket_view')
    || has_permission('txbill_full_access')
    || has_permission('transmission_full_access');

if ($can_see_tickets) {
    $vis_where = get_ticket_visibility_where($conn, 't');
    $sql = "SELECT t.id, t.title, t.priority, t.status, t.created_by, t.created_at,
                   t.assigned_to, t.assigned_by, t.assigned_at, t.updated_at,
                   c.name AS category_name,
                   cust.username AS customer_username, cust.name AS customer_name,
                   tech.full_name AS assigned_tech_name
            FROM support_ticket_tbl t
            LEFT JOIN ticket_category_tbl c ON t.category_id = c.id
            LEFT JOIN customer_tbl cust ON t.customer_id = cust.id
            LEFT JOIN employee_tbl tech ON t.assigned_to = tech.id
            WHERE t.status NOT IN ('Completed', 'Cancelled') AND {$vis_where}
            ORDER BY t.id DESC";

    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ticket_id = intval($row['id']);
            $ticket_num = '#' . str_pad($ticket_id, 4, '0', STR_PAD_LEFT);
            $issue_title = trim(!empty($row['category_name']) ? $row['category_name'] : $row['title']);
            $client_username = trim($row['customer_username'] ?? '');
            $client_part = $client_username !== '' ? (' • ' . $client_username) : '';

            $assigned_id = intval($row['assigned_to'] ?? 0);
            $assigned_at_ts = !empty($row['assigned_at']) ? strtotime($row['assigned_at']) : 0;
            $created_ts = !empty($row['created_at']) ? strtotime($row['created_at']) : $now_ts;
            $tech_name = trim($row['assigned_tech_name'] ?? '');
            $sla = get_ticket_sla_info($row, $now_ts);

            // Assigned alert
            if ($assigned_id > 0) {
                $assign_stamp = $assigned_at_ts > 0 ? $assigned_at_ts : $created_ts;
                $assign_age = max(0, $now_ts - $assign_stamp);
                $by_str = !empty($row['assigned_by']) ? (' by ' . $row['assigned_by']) : '';

                if ($is_tech && $assigned_id === $my_emp_id) {
                    $title = "Ticket {$ticket_num} Assigned to You";
                    $body = "{$issue_title}{$client_part} • 1h threshold started{$by_str}";
                } else {
                    $assignee = $tech_name !== '' ? $tech_name : 'Technician';
                    $title = "Ticket {$ticket_num} Assigned";
                    $body = "Assigned to {$assignee}{$by_str} • {$issue_title}{$client_part}";
                }

                $events[] = [
                    'key' => "assigned_{$ticket_id}_{$assigned_id}_{$assign_stamp}",
                    'type' => 'assigned',
                    'ticket_id' => $ticket_id,
                    'title' => $title,
                    'body' => $body,
                    'open_path' => $tickets_path,
                    'age_sec' => $assign_age,
                    'is_urgent' => in_array($row['priority'], ['High', 'Urgent'], true)
                ];
            }

            // 10m warning and threshold reached alerts
            if ($assigned_id <= 0) {
                $elapsed = $sla['assign']['elapsed'];
                $remaining = $sla['assign']['remaining'];
                $warn_at = TICKET_ASSIGN_THRESHOLD_SEC - $warn_lead_sec; // 300s (5m)

                if ($sla['assign']['is_overtime']) {
                    $ot_txt = format_ticket_duration_compact($sla['assign']['overtime']);
                    $events[] = [
                        'key' => "ot_assign_{$ticket_id}_{$created_ts}",
                        'type' => 'threshold_reached',
                        'ticket_id' => $ticket_id,
                        'title' => "Assign Threshold Reached: {$ticket_num}",
                        'body' => "Unassigned overtime +{$ot_txt} (15m limit) • {$issue_title}{$client_part}",
                        'open_path' => $tickets_path,
                        'age_sec' => intval($sla['assign']['overtime']),
                        'is_urgent' => true
                    ];
                } else {
                    if ($elapsed >= $warn_at) {
                        $rem_txt = format_ticket_duration_compact($remaining);
                        $events[] = [
                            'key' => "warn_assign_{$ticket_id}_{$created_ts}",
                            'type' => 'warning_10m',
                            'ticket_id' => $ticket_id,
                            'title' => "10m SLA Warning: {$ticket_num}",
                            'body' => "{$rem_txt} left before 15m assign threshold • {$issue_title}{$client_part}",
                            'open_path' => $tickets_path,
                            'age_sec' => max(0, $elapsed - $warn_at),
                            'is_urgent' => false
                        ];
                    } elseif ($remaining > $warn_lead_sec) {
                        $upcoming_alarms[] = [
                            'delay_sec' => intval($remaining - $warn_lead_sec),
                            'ticket_id' => $ticket_id,
                            'kind' => 'warn_assign'
                        ];
                    }
                    if ($remaining > 0) {
                        $upcoming_alarms[] = [
                            'delay_sec' => intval($remaining),
                            'ticket_id' => $ticket_id,
                            'kind' => 'ot_assign'
                        ];
                    }
                }
            } elseif ($sla['tech'] !== null) {
                $elapsed = $sla['tech']['elapsed'];
                $remaining = $sla['tech']['remaining'];
                $warn_at = TICKET_TECH_THRESHOLD_SEC - $warn_lead_sec; // 3000s (50m)
                $tech_stamp = $assigned_at_ts > 0 ? $assigned_at_ts : $created_ts;
                $who = ($is_tech && $assigned_id === $my_emp_id) ? '' : ($tech_name !== '' ? " ({$tech_name})" : '');

                if ($sla['tech']['is_overtime']) {
                    $ot_txt = format_ticket_duration_compact($sla['tech']['overtime']);
                    $events[] = [
                        'key' => "ot_tech_{$ticket_id}_{$assigned_id}_{$tech_stamp}",
                        'type' => 'threshold_reached',
                        'ticket_id' => $ticket_id,
                        'title' => "Overtime Reached: {$ticket_num}",
                        'body' => "1h threshold exceeded (+{$ot_txt} OT){$who} • {$issue_title}{$client_part}",
                        'open_path' => $tickets_path,
                        'age_sec' => intval($sla['tech']['overtime']),
                        'is_urgent' => true
                    ];
                } else {
                    if ($elapsed >= $warn_at) {
                        $rem_txt = format_ticket_duration_compact($remaining);
                        $events[] = [
                            'key' => "warn_tech_{$ticket_id}_{$assigned_id}_{$tech_stamp}",
                            'type' => 'warning_10m',
                            'ticket_id' => $ticket_id,
                            'title' => "10m SLA Warning: {$ticket_num}",
                            'body' => "{$rem_txt} left before 1h overtime{$who} • {$issue_title}{$client_part}",
                            'open_path' => $tickets_path,
                            'age_sec' => max(0, $elapsed - $warn_at),
                            'is_urgent' => false
                        ];
                    } elseif ($remaining > $warn_lead_sec) {
                        $upcoming_alarms[] = [
                            'delay_sec' => intval($remaining - $warn_lead_sec),
                            'ticket_id' => $ticket_id,
                            'kind' => 'warn_tech'
                        ];
                    }
                    if ($remaining > 0) {
                        $upcoming_alarms[] = [
                            'delay_sec' => intval($remaining),
                            'ticket_id' => $ticket_id,
                            'kind' => 'ot_tech'
                        ];
                    }
                }
            }
        }
    }
}

// ---------------------------------------------------------------------------
// 2. ONU / EQUIPMENT DELIVERED FOR APPROVAL ALERTS
// ---------------------------------------------------------------------------
// 2a. Pending equipment/ONU delivered to this employee awaiting Accept/Approve
if ($my_emp_id > 0) {
    $st_stmt = $conn->prepare("SELECT s.id, s.barcode_id, s.delivered_at, s.created_at, i.item_name
                               FROM store_tbl s
                               JOIN item_tbl i ON s.item_id = i.id
                               WHERE s.delivered_to = ?
                                 AND s.delivery_status = 'pending'
                                 AND (s.return_reason IS NULL OR s.return_reason = '')
                               ORDER BY s.id DESC");
    if ($st_stmt) {
        $st_stmt->bind_param("i", $my_emp_id);
        $st_stmt->execute();
        $st_res = $st_stmt->get_result();
        while ($srow = $st_res->fetch_assoc()) {
            $sid = intval($srow['id']);
            $deliv_ts = !empty($srow['delivered_at'])
                ? strtotime($srow['delivered_at'])
                : (!empty($srow['created_at']) ? strtotime($srow['created_at']) : $now_ts);
            $item_name = trim($srow['item_name'] ?? 'Equipment / ONU');
            $barcode = trim($srow['barcode_id'] ?? ('#' . $sid));

            $events[] = [
                'key' => "onu_deliver_{$sid}_{$my_emp_id}_{$deliv_ts}",
                'type' => 'onu_delivery',
                'ticket_id' => $sid,
                'title' => "{$item_name} Delivered for Approval",
                'body' => "SN/ID: {$barcode} • Open My Equipment to Accept/Approve",
                'open_path' => $equipments_path,
                'age_sec' => max(0, $now_ts - $deliv_ts),
                'is_urgent' => true
            ];
        }
        $st_stmt->close();
    }
}

// 2b. Returned ONUs pending Manager/Owner approval in Store Inventory
$can_approve_returns = !$is_tech && (
    has_permission('manager_full_access')
    || has_permission('owner_full_access')
    || has_permission('store_inventory_edit')
    || in_array($role_lower, ['manager', 'owner', 'sysadmin'], true)
);
if ($can_approve_returns) {
    $ret_sql = "SELECT s.id, s.barcode_id, s.return_reason, s.returned_at, s.created_at, i.item_name
                FROM store_tbl s
                JOIN item_tbl i ON s.item_id = i.id
                WHERE s.delivered_to IS NULL
                  AND s.delivery_status = 'pending'
                  AND s.return_reason IS NOT NULL
                  AND s.return_reason != ''
                  AND s.approved_at IS NULL
                ORDER BY s.id DESC";
    $ret_res = $conn->query($ret_sql);
    if ($ret_res) {
        while ($rrow = $ret_res->fetch_assoc()) {
            $rid = intval($rrow['id']);
            $ret_ts = !empty($rrow['returned_at'])
                ? strtotime($rrow['returned_at'])
                : (!empty($rrow['created_at']) ? strtotime($rrow['created_at']) : $now_ts);
            $item_name = trim($rrow['item_name'] ?? 'ONU');
            $barcode = trim($rrow['barcode_id'] ?? ('#' . $rid));
            $reason = trim($rrow['return_reason'] ?? 'Returned');

            $events[] = [
                'key' => "onu_return_approve_{$rid}_{$ret_ts}",
                'type' => 'onu_delivery',
                'ticket_id' => $rid,
                'title' => "Returned {$item_name} Pending Approval",
                'body' => "SN/ID: {$barcode} ({$reason}) • Tap to approve in Store",
                'open_path' => $store_path,
                'age_sec' => max(0, $now_ts - $ret_ts),
                'is_urgent' => true
            ];
        }
    }
}

echo json_encode([
    'status' => 'success',
    'server_time' => $now_ts,
    'app_token' => $app_token,
    'tickets_path' => $tickets_path,
    'equipments_path' => $equipments_path,
    'is_technician' => $is_tech,
    'events' => $events,
    'upcoming_alarms' => $upcoming_alarms
]);
?>
