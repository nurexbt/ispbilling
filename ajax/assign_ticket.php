<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/ticket_helpers.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

if (!can_assign_support_ticket()) {
    echo json_encode(['status' => 'error', 'message' => 'Access Denied: Technicians cannot assign or revert tickets.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit();
}

$ticket_id = intval($_POST['ticket_id'] ?? 0);
$raw_assigned = trim((string)($_POST['assigned_to'] ?? ''));
$new_assigned_to = ($raw_assigned !== '' && intval($raw_assigned) > 0) ? intval($raw_assigned) : null;
$note = strip_tags($_POST['note'] ?? '', '<p><br><b><strong><i><em><u><ul><ol><li><a>');
$actor = $_SESSION['username'] ?? 'System';

if ($ticket_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid ticket ID.']);
    exit();
}

$conn->begin_transaction();

try {
    $stmt_curr = $conn->prepare("SELECT id, assigned_to FROM support_ticket_tbl WHERE id = ?");
    $stmt_curr->bind_param("i", $ticket_id);
    $stmt_curr->execute();
    $res = $stmt_curr->get_result();
    $curr = $res->fetch_assoc();
    $stmt_curr->close();

    if (!$curr) {
        throw new Exception("Ticket not found.");
    }

    $old_assigned_to = !empty($curr['assigned_to']) ? intval($curr['assigned_to']) : null;

    if ($new_assigned_to !== null && lookup_employee_full_name($conn, $new_assigned_to) === '') {
        throw new Exception("Selected technician not found.");
    }

    if (intval($old_assigned_to ?? 0) === intval($new_assigned_to ?? 0) && trim(strip_tags($note)) === '') {
        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'No assignment change needed.']);
        exit();
    }

    if ($new_assigned_to !== null) {
        $stmt_up = $conn->prepare("UPDATE support_ticket_tbl SET assigned_to = ?, assigned_by = ?, assigned_at = NOW() WHERE id = ?");
        $stmt_up->bind_param("isi", $new_assigned_to, $actor, $ticket_id);
    } else {
        $stmt_up = $conn->prepare("UPDATE support_ticket_tbl SET assigned_to = NULL, assigned_by = NULL, assigned_at = NULL WHERE id = ?");
        $stmt_up->bind_param("i", $ticket_id);
    }

    if (!$stmt_up->execute()) {
        throw new Exception("Failed to update ticket assignment: " . $stmt_up->error);
    }
    $stmt_up->close();

    $assign_msg = build_assignment_timeline_html($conn, $old_assigned_to, $new_assigned_to);
    $clean_note = trim(strip_tags($note));

    if ($assign_msg !== '' || $clean_note !== '') {
        $final_note = '';
        if ($assign_msg !== '') {
            $final_note .= "<p class='mb-1 text-slate-500' style='font-size: 11px;'>{$assign_msg}</p>";
        }
        if ($clean_note !== '') {
            if ($final_note !== '') $final_note .= "<hr class='my-2 border-slate-200'>";
            $final_note .= $note;
        }
        $stmt_rep = $conn->prepare("INSERT INTO ticket_reply_tbl (ticket_id, note, created_by) VALUES (?, ?, ?)");
        $stmt_rep->bind_param("iss", $ticket_id, $final_note, $actor);
        if (!$stmt_rep->execute()) {
            throw new Exception("Failed to log assignment history: " . $stmt_rep->error);
        }
        $stmt_rep->close();
    }

    $conn->commit();
    $action_label = $new_assigned_to !== null ? 'Ticket assigned successfully.' : 'Ticket reverted to Unassigned.';
    echo json_encode(['status' => 'success', 'message' => $action_label]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
