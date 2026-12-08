<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/ticket_helpers.php';


header('Content-Type: application/json');

if (!can_update_support_ticket() && !has_permission('customer_edit')) { echo json_encode(['success' => false, 'message' => 'Access Denied', 'status' => 'error']); exit; }


if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$ticket_id = intval($_POST['ticket_id'] ?? 0);
$status = trim($_POST['status'] ?? '');
$priority = trim($_POST['priority'] ?? '');
// Allow some HTML from Summernote for notes
$progress_note = strip_tags($_POST['progress_note'] ?? '', '<p><br><b><strong><i><em><u><ul><ol><li><a>');
$created_by = $_SESSION['username'] ?? 'System';

$allowed_statuses = ['Pending', 'In Progress', 'Review', 'Completed', 'Cancelled'];
$allowed_priorities = ['Low', 'Medium', 'High', 'Urgent'];

if ($ticket_id <= 0 || !in_array($status, $allowed_statuses) || !in_array($priority, $allowed_priorities)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid data provided.']);
    exit();
}

$conn->begin_transaction();

try {
    // Fetch current ticket details
    $stmt_curr = $conn->prepare("SELECT id, status, priority, created_by, assigned_to FROM support_ticket_tbl WHERE id = ?");
    $stmt_curr->bind_param("i", $ticket_id);
    $stmt_curr->execute();
    $curr_res = $stmt_curr->get_result();
    $curr_ticket = $curr_res->fetch_assoc();
    $stmt_curr->close();

    if (!$curr_ticket) {
        throw new Exception("Ticket not found.");
    }

    if (!can_user_access_ticket_row($conn, $curr_ticket)) {
        throw new Exception("Access Denied: You can only update tickets created by you or assigned to you.");
    }

    $has_assign_field = array_key_exists('assigned_to', $_POST);
    $old_assigned_to = !empty($curr_ticket['assigned_to']) ? intval($curr_ticket['assigned_to']) : null;
    $new_assigned_to = $old_assigned_to;
    $assignment_changed = false;

    if ($has_assign_field) {
        $req_assigned_raw = trim((string)$_POST['assigned_to']);
        $req_assigned_id = ($req_assigned_raw !== '' && intval($req_assigned_raw) > 0) ? intval($req_assigned_raw) : null;
        if (intval($req_assigned_id ?? 0) !== intval($old_assigned_to ?? 0)) {
            if (!can_assign_support_ticket()) {
                throw new Exception("Access Denied: Technicians cannot assign or revert ticket assignments.");
            }
            if ($req_assigned_id !== null && lookup_employee_full_name($conn, $req_assigned_id) === '') {
                throw new Exception("Selected technician not found.");
            }
            $new_assigned_to = $req_assigned_id;
            $assignment_changed = true;
        }
    }

    $status_changed = ($curr_ticket['status'] != $status);
    $priority_changed = ($curr_ticket['priority'] != $priority);
    $assign_msg = $assignment_changed ? build_assignment_timeline_html($conn, $old_assigned_to, $new_assigned_to) : '';

    // Build system message if changed
    $system_msg = "";
    if ($status_changed || $priority_changed || $assign_msg !== '') {
        $system_msg .= "<p class='mb-1 text-slate-500' style='font-size: 11px;'>";
        if ($status_changed) {
            $system_msg .= "<i class='bi bi-arrow-right-circle text-info'></i> Changed Status from <b>{$curr_ticket['status']}</b> to <b>{$status}</b><br>";
        }
        if ($priority_changed) {
            $system_msg .= "<i class='bi bi-arrow-right-circle text-warning'></i> Changed Priority from <b>{$curr_ticket['priority']}</b> to <b>{$priority}</b><br>";
        }
        if ($assign_msg !== '') {
            $system_msg .= $assign_msg;
        }
        $system_msg .= "</p>";
    }

    // Update main ticket status and priority (and details if provided)
    $title = isset($_POST['title']) ? trim($_POST['title']) : null;
    $description = isset($_POST['description']) ? strip_tags($_POST['description'], '<p><br><b><strong><i><em><u><ul><ol><li><a>') : null;
    $category_id = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? intval($_POST['category_id']) : null;

    if ($category_id !== null && $category_id > 0) {
        $cat_stmt = $conn->prepare("SELECT name FROM ticket_category_tbl WHERE id = ? LIMIT 1");
        if ($cat_stmt) {
            $cat_stmt->bind_param("i", $category_id);
            $cat_stmt->execute();
            $cat_res = $cat_stmt->get_result();
            if ($cat_row = $cat_res->fetch_assoc()) {
                $title = trim($cat_row['name']);
            }
            $cat_stmt->close();
        }
    }

    if ($title !== null && $title !== '') {
        $stmt = $conn->prepare("UPDATE support_ticket_tbl SET title = ?, category_id = ?, description = ?, status = ?, priority = ? WHERE id = ?");
        $stmt->bind_param("sisssi", $title, $category_id, $description, $status, $priority, $ticket_id);
    } else {
        $stmt = $conn->prepare("UPDATE support_ticket_tbl SET status = ?, priority = ? WHERE id = ?");
        $stmt->bind_param("ssi", $status, $priority, $ticket_id);
    }

    if (!$stmt->execute()) {
        throw new Exception("Error updating ticket: " . $stmt->error);
    }
    $stmt->close();

    if ($assignment_changed) {
        if ($new_assigned_to !== null) {
            $stmt_ass = $conn->prepare("UPDATE support_ticket_tbl SET assigned_to = ?, assigned_by = ?, assigned_at = NOW() WHERE id = ?");
            $stmt_ass->bind_param("isi", $new_assigned_to, $created_by, $ticket_id);
        } else {
            $stmt_ass = $conn->prepare("UPDATE support_ticket_tbl SET assigned_to = NULL, assigned_by = NULL, assigned_at = NULL WHERE id = ?");
            $stmt_ass->bind_param("i", $ticket_id);
        }
        if (!$stmt_ass->execute()) {
            throw new Exception("Error updating ticket assignment: " . $stmt_ass->error);
        }
        $stmt_ass->close();
    }

    // Insert new reply if provided or if system changes happened
    $clean_note = trim(strip_tags($progress_note));
    if (!empty($clean_note) || !empty($system_msg)) {
        $final_note = $system_msg;
        if (!empty($clean_note)) {
            if (!empty($system_msg)) $final_note .= "<hr class='my-2 border-slate-200'>";
            $final_note .= $progress_note;
        }

        $stmt_reply = $conn->prepare("INSERT INTO ticket_reply_tbl (ticket_id, note, created_by) VALUES (?, ?, ?)");
        $stmt_reply->bind_param("iss", $ticket_id, $final_note, $created_by);
        if (!$stmt_reply->execute()) {
            throw new Exception("Error adding progress note: " . $stmt_reply->error);
        }
        $stmt_reply->close();
    }

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Ticket updated successfully']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
