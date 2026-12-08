<?php
/**
 * Shared Support Ticket role-scoping, technician assignment, and audit-logging helpers.
 */

if (!function_exists('get_decoded_user_permissions')) {
    function get_decoded_user_permissions() {
        $perms = $_SESSION['permissions'] ?? [];
        if (is_string($perms)) {
            $perms = json_decode($perms, true);
        }
        return is_array($perms) ? $perms : [];
    }
}

if (!function_exists('is_ticket_technician_user')) {
    /**
     * Technicians (TX / Transmission portal, TxBill portal, or Technician role)
     * can only view/update their own created or assigned tickets and cannot assign/revert tickets.
     * Owner, SysAdmin, Manager, NOC, Billing, and other portal users have full access.
     */
    function is_ticket_technician_user() {
        $role_name = strtolower(trim($_SESSION['role_name'] ?? ''));
        $perms = get_decoded_user_permissions();

        if (in_array($role_name, ['sysadmin', 'owner'], true)) {
            return false;
        }

        $privileged_keys = [
            'owner_full_access',
            'global_full_access',
            'manager_full_access',
            'noc_full_access',
            'billing_full_access',
            'role_manager_full_access',
        ];
        foreach ($privileged_keys as $k) {
            if (!empty($perms[$k])) {
                return false;
            }
        }

        if (strpos($role_name, 'technician') !== false) {
            return true;
        }

        if (!empty($perms['transmission_full_access']) || !empty($perms['txbill_full_access'])) {
            return true;
        }

        return false;
    }
}

if (!function_exists('can_assign_support_ticket')) {
    /**
     * Non-technician portal users who can create or update tickets can also assign/revert tickets.
     */
    function can_assign_support_ticket() {
        if (is_ticket_technician_user()) {
            return false;
        }
        return has_permission('support_ticket_update')
            || has_permission('support_ticket_edit')
            || has_permission('support_ticket_add')
            || has_permission('billing_full_access')
            || has_permission('noc_full_access')
            || has_permission('manager_full_access')
            || has_permission('owner_full_access');
    }
}

if (!function_exists('can_update_support_ticket')) {
    function can_update_support_ticket() {
        return has_permission('support_ticket_update')
            || has_permission('support_ticket_edit')
            || has_permission('txbill_full_access')
            || has_permission('transmission_full_access');
    }
}

if (!function_exists('can_manage_ticket_categories')) {
    /**
     * TX (transmission) and TxBill portals cannot add or manage ticket categories.
     */
    function can_manage_ticket_categories() {
        $script = strtolower($_SERVER['SCRIPT_NAME'] ?? '');
        if (strpos($script, '/transmission/') !== false || strpos($script, '/txbill/') !== false) {
            return false;
        }
        if (is_ticket_technician_user()) {
            return false;
        }
        return has_permission('support_ticket_add')
            || has_permission('support_ticket_edit')
            || has_permission('support_ticket_update')
            || has_permission('manager_full_access')
            || has_permission('billing_full_access')
            || has_permission('noc_full_access');
    }
}

if (!function_exists('get_current_ticket_employee_id')) {
    function get_current_ticket_employee_id($conn = null) {
        if (!empty($_SESSION['employee_id'])) {
            return intval($_SESSION['employee_id']);
        }
        if ($conn instanceof mysqli && !empty($_SESSION['username'])) {
            $stmt = $conn->prepare("SELECT employee_id FROM portal_user_tbl WHERE username = ? LIMIT 1");
            if ($stmt) {
                $uname = $_SESSION['username'];
                $stmt->bind_param("s", $uname);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $eid = intval($row['employee_id'] ?? 0);
                    $stmt->close();
                    if ($eid > 0) {
                        $_SESSION['employee_id'] = $eid;
                        return $eid;
                    }
                } else {
                    $stmt->close();
                }
            }
        }
        return 0;
    }
}

if (!function_exists('get_ticket_visibility_where')) {
    function get_ticket_visibility_where($conn, $alias = 't') {
        if (!is_ticket_technician_user()) {
            return '1=1';
        }
        $prefix = $alias !== '' ? ($alias . '.') : '';
        $username = $conn->real_escape_string($_SESSION['username'] ?? '');
        $emp_id = get_current_ticket_employee_id($conn);

        if ($emp_id > 0) {
            return "({$prefix}created_by = '{$username}' OR {$prefix}assigned_to = {$emp_id})";
        }
        return "({$prefix}created_by = '{$username}')";
    }
}

if (!function_exists('can_user_access_ticket_row')) {
    function can_user_access_ticket_row($conn, $ticket_row) {
        if (!$ticket_row) {
            return false;
        }
        if (!is_ticket_technician_user()) {
            return true;
        }
        $current_user = trim($_SESSION['username'] ?? '');
        $emp_id = get_current_ticket_employee_id($conn);

        if ($current_user !== '' && strcasecmp(trim($ticket_row['created_by'] ?? ''), $current_user) === 0) {
            return true;
        }
        if ($emp_id > 0 && intval($ticket_row['assigned_to'] ?? 0) === $emp_id) {
            return true;
        }
        return false;
    }
}

if (!function_exists('get_assignable_ticket_technicians')) {
    function get_assignable_ticket_technicians($conn) {
        $techs = [];
        $sql_tech = "SELECT e.id, e.full_name, MIN(pu.username) AS username, MIN(r.role_name) AS role_name, e.designation
                     FROM employee_tbl e
                     INNER JOIN portal_user_tbl pu ON pu.employee_id = e.id AND pu.is_active = 1
                     LEFT JOIN role_tbl r ON pu.role_id = r.id
                     WHERE (
                         r.role_name LIKE '%Technician%'
                         OR r.role_name LIKE '%Tx%'
                         OR e.designation LIKE '%Technician%'
                         OR r.permissions LIKE '%transmission_full_access%'
                         OR r.permissions LIKE '%txbill_full_access%'
                     )
                     AND LOWER(COALESCE(r.role_name, '')) != 'view'
                     GROUP BY e.id, e.full_name, e.designation
                     ORDER BY e.full_name ASC";
        $res = $conn->query($sql_tech);
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $techs[] = $row;
            }
            return $techs;
        }

        // Fallback: active portal employees if no explicit Technician/TX role exists
        $sql_all = "SELECT e.id, e.full_name, MIN(pu.username) AS username, MIN(r.role_name) AS role_name, e.designation
                    FROM employee_tbl e
                    INNER JOIN portal_user_tbl pu ON pu.employee_id = e.id AND pu.is_active = 1
                    LEFT JOIN role_tbl r ON pu.role_id = r.id
                    GROUP BY e.id, e.full_name, e.designation
                    ORDER BY e.full_name ASC";
        $res_all = $conn->query($sql_all);
        if ($res_all && $res_all->num_rows > 0) {
            while ($row = $res_all->fetch_assoc()) {
                $techs[] = $row;
            }
        }
        return $techs;
    }
}

if (!function_exists('lookup_employee_full_name')) {
    function lookup_employee_full_name($conn, $emp_id) {
        $emp_id = intval($emp_id);
        if ($emp_id <= 0) {
            return '';
        }
        $stmt = $conn->prepare("SELECT full_name FROM employee_tbl WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return '';
        }
        $stmt->bind_param("i", $emp_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return $row ? trim($row['full_name']) : '';
    }
}

if (!function_exists('build_assignment_timeline_html')) {
    function build_assignment_timeline_html($conn, $old_assigned_to, $new_assigned_to) {
        $old_id = intval($old_assigned_to ?? 0);
        $new_id = intval($new_assigned_to ?? 0);
        if ($old_id === $new_id) {
            return '';
        }
        $old_name = $old_id > 0 ? (lookup_employee_full_name($conn, $old_id) ?: ('Technician #' . $old_id)) : '';
        $new_name = $new_id > 0 ? (lookup_employee_full_name($conn, $new_id) ?: ('Technician #' . $new_id)) : '';

        if ($old_id <= 0 && $new_id > 0) {
            return "<i class='bi bi-person-check text-primary'></i> Assigned ticket to <b>" . htmlspecialchars($new_name) . "</b><br>";
        }
        if ($old_id > 0 && $new_id <= 0) {
            return "<i class='bi bi-arrow-counterclockwise text-danger'></i> Reverted assignment from <b>" . htmlspecialchars($old_name) . "</b> to <b>Unassigned</b><br>";
        }
        return "<i class='bi bi-people text-primary'></i> Reassigned ticket from <b>" . htmlspecialchars($old_name) . "</b> to <b>" . htmlspecialchars($new_name) . "</b><br>";
    }
}

if (!defined('TICKET_ASSIGN_THRESHOLD_SEC')) {
    define('TICKET_ASSIGN_THRESHOLD_SEC', 15 * 60); // 15 minutes creator -> assign threshold
}
if (!defined('TICKET_TECH_THRESHOLD_SEC')) {
    define('TICKET_TECH_THRESHOLD_SEC', 60 * 60); // 1 hour assigned_to -> completion threshold
}

if (!function_exists('format_ticket_duration_compact')) {
    function format_ticket_duration_compact($seconds) {
        $seconds = max(0, intval($seconds));
        if ($seconds < 60) {
            return $seconds . 's';
        }
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $mins = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($days > 0) $parts[] = $days . 'd';
        if ($hours > 0) $parts[] = $hours . 'h';
        if ($mins > 0) $parts[] = $mins . 'm';
        if ($days === 0 && $hours === 0 && $mins < 5 && $secs > 0) $parts[] = $secs . 's';

        return implode(' ', $parts);
    }
}

if (!function_exists('get_ticket_sla_info')) {
    /**
     * Computes SLA metrics for:
     * 1) Creator-to-Assignment stage (15 min threshold)
     * 2) Assigned-to-Technician stage (1 hr threshold, shows overtime after 1 hr)
     */
    function get_ticket_sla_info($ticket, $current_timestamp) {
        $created_ts = !empty($ticket['created_at']) ? strtotime($ticket['created_at']) : $current_timestamp;
        $assigned_id = intval($ticket['assigned_to'] ?? 0);
        $assigned_ts = (!empty($ticket['assigned_at'])) ? strtotime($ticket['assigned_at']) : 0;
        $updated_ts = (!empty($ticket['updated_at'])) ? strtotime($ticket['updated_at']) : $current_timestamp;
        $status = $ticket['status'] ?? 'Pending';
        $is_closed = in_array($status, ['Completed', 'Cancelled'], true);

        // 1. Creator -> Assign SLA (15 min)
        if ($assigned_id > 0 && $assigned_ts > 0) {
            $assign_elapsed = max(0, $assigned_ts - $created_ts);
            $assign_ot = max(0, $assign_elapsed - TICKET_ASSIGN_THRESHOLD_SEC);
            $assign_info = [
                'stage' => 'assigned',
                'is_live' => false,
                'is_overtime' => $assign_ot > 0,
                'elapsed' => $assign_elapsed,
                'overtime' => $assign_ot,
                'remaining' => max(0, TICKET_ASSIGN_THRESHOLD_SEC - $assign_elapsed),
                'threshold' => TICKET_ASSIGN_THRESHOLD_SEC,
            ];
        } else {
            $end_ts = $is_closed ? max($created_ts, $updated_ts) : max($created_ts, $current_timestamp);
            $assign_elapsed = max(0, $end_ts - $created_ts);
            $assign_ot = max(0, $assign_elapsed - TICKET_ASSIGN_THRESHOLD_SEC);
            $assign_info = [
                'stage' => $is_closed ? 'closed_unassigned' : 'waiting_assign',
                'is_live' => !$is_closed,
                'is_overtime' => $assign_ot > 0,
                'elapsed' => $assign_elapsed,
                'overtime' => $assign_ot,
                'remaining' => max(0, TICKET_ASSIGN_THRESHOLD_SEC - $assign_elapsed),
                'threshold' => TICKET_ASSIGN_THRESHOLD_SEC,
            ];
        }

        // 2. Assigned Technician SLA (1 hour = 3600s)
        $tech_info = null;
        if ($assigned_id > 0) {
            $tech_start = $assigned_ts > 0 ? $assigned_ts : $created_ts;
            $tech_end = $is_closed ? max($tech_start, $updated_ts) : max($tech_start, $current_timestamp);
            $tech_elapsed = max(0, $tech_end - $tech_start);
            $tech_ot = max(0, $tech_elapsed - TICKET_TECH_THRESHOLD_SEC);
            $tech_info = [
                'stage' => $is_closed ? 'closed' : 'active',
                'is_live' => !$is_closed,
                'is_overtime' => $tech_ot > 0,
                'elapsed' => $tech_elapsed,
                'overtime' => $tech_ot,
                'remaining' => max(0, TICKET_TECH_THRESHOLD_SEC - $tech_elapsed),
                'threshold' => TICKET_TECH_THRESHOLD_SEC,
                'assigned_at' => $assigned_ts > 0 ? date('d M, h:i A', $assigned_ts) : '',
            ];
        }

        return [
            'is_closed' => $is_closed,
            'assign' => $assign_info,
            'tech' => $tech_info,
        ];
    }
}
?>
