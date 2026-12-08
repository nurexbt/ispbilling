<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/ticket_helpers.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'unauthenticated', 'message' => 'Not logged in', 'events' => [], 'upcoming_alarms' => []]);
    exit();
}

if (!has_permission('support_ticket_view') && !has_permission('txbill_full_access') && !has_permission('transmission_full_access')) {
    echo json_encode(['status' => 'denied', 'message' => 'Access Denied', 'events' => [], 'upcoming_alarms' => []]);
    exit();
}

$db_time_res = $conn->query("SELECT NOW() AS current_db_time");
$current_db_time = ($db_time_res && $r = $db_time_res->fetch_assoc()) ? $r['current_db_time'] : date('Y-m-d H:i:s');
$now_ts = strtotime($current_db_time);

$perms = get_decoded_user_permissions();
$role_lower = strtolower(trim($_SESSION['role_name'] ?? ''));

$tickets_path = 'support_tickets.php';
if ($role_lower === 'sysadmin' || !empty($perms['global_full_access'])) {
    $tickets_path = 'support_tickets.php';
} elseif (!empty($perms['owner_full_access']) || $role_lower === 'owner') {
    $tickets_path = 'owner/support_tickets.php';
} elseif (!empty($perms['noc_full_access'])) {
    $tickets_path = 'nocportal/support_tickets.php';
} elseif (!empty($perms['transmission_full_access'])) {
    $tickets_path = 'transmission/support_tickets.php';
} elseif (!empty($perms['manager_full_access'])) {
    $tickets_path = 'manager/support_tickets.php';
} elseif (!empty($perms['billing_full_access'])) {
    $tickets_path = 'billingportal/support_tickets.php';
} elseif (!empty($perms['txbill_full_access'])) {
    $tickets_path = 'txbill/support_tickets.php';
}

$is_tech = is_ticket_technician_user();
$my_emp_id = get_current_ticket_employee_id($conn);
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
$events = [];
$upcoming_alarms = [];
$warn_lead_sec = 600; // 10 minutes before threshold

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

        // 1. Assigned notification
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
                'age_sec' => $assign_age,
                'is_urgent' => in_array($row['priority'], ['High', 'Urgent'], true)
            ];
        }

        // 2 & 3. 10-min-before warning and threshold reached
        if ($assigned_id <= 0) {
            // Creator -> Assign stage (15 min threshold)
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
            // Assigned Technician stage (1 hr threshold)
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

echo json_encode([
    'status' => 'success',
    'server_time' => $now_ts,
    'tickets_path' => $tickets_path,
    'is_technician' => $is_tech,
    'events' => $events,
    'upcoming_alarms' => $upcoming_alarms
]);
?>
