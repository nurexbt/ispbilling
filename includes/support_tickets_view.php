<?php
require_once $base_path . 'includes/ticket_helpers.php';

$is_technician_scope = is_ticket_technician_user();
$can_assign_ticket = can_assign_support_ticket();
$can_update_ticket = can_update_support_ticket();
$can_add_ticket = has_permission('support_ticket_add') || has_permission('txbill_full_access') || has_permission('transmission_full_access');
$can_manage_categories = can_manage_ticket_categories();
$visibility_where = get_ticket_visibility_where($conn, 't');

$view = $_GET['view'] ?? 'active';
$status_condition = ($view == 'completed') ? "t.status = 'Completed'" : "t.status != 'Completed'";

// Fetch summary metrics (scoped to visible tickets)
$total_tickets = 0;
$pending_tickets = 0;
$in_progress_tickets = 0;
$review_tickets = 0;
$completed_tickets = 0;
$cancelled_tickets = 0;

$res_summary = $conn->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN t.status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
    SUM(CASE WHEN t.status = 'In Progress' THEN 1 ELSE 0 END) as in_progress_count,
    SUM(CASE WHEN t.status = 'Review' THEN 1 ELSE 0 END) as review_count,
    SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) as completed_count,
    SUM(CASE WHEN t.status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled_count
FROM support_ticket_tbl t
WHERE {$visibility_where}");
if ($res_summary) {
    $summary = $res_summary->fetch_assoc();
    $total_tickets = $summary['total'] ?? 0;
    $pending_tickets = $summary['pending_count'] ?? 0;
    $in_progress_tickets = $summary['in_progress_count'] ?? 0;
    $review_tickets = $summary['review_count'] ?? 0;
    $completed_tickets = $summary['completed_count'] ?? 0;
    $cancelled_tickets = $summary['cancelled_count'] ?? 0;
}

// Fetch Priority metrics for current tab (matches table rows cleanly)
$low_tickets = 0;
$medium_tickets = 0;
$high_tickets = 0;
$urgent_tickets = 0;
$res_priority_sum = $conn->query("SELECT 
    SUM(CASE WHEN t.priority = 'Low' THEN 1 ELSE 0 END) as low_count,
    SUM(CASE WHEN t.priority = 'Medium' THEN 1 ELSE 0 END) as medium_count,
    SUM(CASE WHEN t.priority = 'High' THEN 1 ELSE 0 END) as high_count,
    SUM(CASE WHEN t.priority = 'Urgent' THEN 1 ELSE 0 END) as urgent_count
FROM support_ticket_tbl t
WHERE {$status_condition} AND {$visibility_where}");
if ($res_priority_sum) {
    $psum = $res_priority_sum->fetch_assoc();
    $low_tickets = $psum['low_count'] ?? 0;
    $medium_tickets = $psum['medium_count'] ?? 0;
    $high_tickets = $psum['high_count'] ?? 0;
    $urgent_tickets = $psum['urgent_count'] ?? 0;
}

// Fetch Categories for dropdown
$categories = [];
$res_cat = $conn->query("SELECT * FROM ticket_category_tbl ORDER BY name ASC");
if ($res_cat) {
    while ($row = $res_cat->fetch_assoc()) {
        $categories[] = $row;
    }
}

// Fetch Customers for dropdown
$customers = [];
$res_cust = $conn->query("SELECT id, username, name FROM customer_tbl ORDER BY username ASC, name ASC");
if ($res_cust) {
    while ($row = $res_cust->fetch_assoc()) {
        $customers[] = $row;
    }
}

// Fetch Assignable Technicians (for non-technician portal users)
$technicians = $can_assign_ticket ? get_assignable_ticket_technicians($conn) : [];

// Fetch Tickets
$tickets = [];
$query = "SELECT t.*, c.name as category_name,
                 cust.name as customer_name, cust.username as customer_username,
                 tech.full_name as assigned_tech_name,
                 creator_emp.full_name as created_by_name
          FROM support_ticket_tbl t
          LEFT JOIN ticket_category_tbl c ON t.category_id = c.id
          LEFT JOIN customer_tbl cust ON t.customer_id = cust.id
          LEFT JOIN employee_tbl tech ON t.assigned_to = tech.id
          LEFT JOIN portal_user_tbl creator_pu ON t.created_by = creator_pu.username
          LEFT JOIN employee_tbl creator_emp ON creator_pu.employee_id = creator_emp.id
          WHERE {$status_condition} AND {$visibility_where}
          ORDER BY t.created_at DESC";
$res_tickets = $conn->query($query);
if ($res_tickets) {
    while ($row = $res_tickets->fetch_assoc()) {
        $tickets[] = $row;
    }
}

// Fetch Attachments
$attachments = [];
$res_att = $conn->query("SELECT * FROM ticket_attachment_tbl");
if ($res_att) {
    while ($row = $res_att->fetch_assoc()) {
        $attachments[$row['ticket_id']][] = $row;
    }
}
?>

<!-- Summernote CSS -->
<link href="<?= htmlspecialchars($base_path) ?>assets/vendor/summernote/summernote-lite.min.css" rel="stylesheet">
<!-- Select2 CSS -->
<link href="<?= htmlspecialchars($base_path) ?>assets/vendor/select2/select2.min.css" rel="stylesheet" />
<link href="<?= htmlspecialchars($base_path) ?>assets/vendor/select2/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

<style>
/* Select2 Custom Styles */
.select2-container--bootstrap-5 .select2-selection {
    border: 1px solid #e2e8f0;
    border-radius: 10px !important;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    min-height: 40px !important;
    height: 40px !important;
    display: flex !important;
    align-items: center !important;
    padding: 0.375rem 0.75rem;
}
.select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
    font-size: 13.5px;
    color: #334155;
    padding: 0;
    line-height: 1.4;
}

/* Compact Wonderful Ticket UI */
.ticket-stat-card {
    border-radius: 10px;
    padding: 8px 11px;
    border: 1px solid rgba(15, 23, 42, 0.06);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.ticket-stat-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(15, 23, 42, 0.06) !important;
}
.ticket-stat-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13.5px;
    flex-shrink: 0;
}
.ticket-toolbar-btn {
    font-size: 11.5px;
    font-weight: 600;
    padding: 5px 12px;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
}
#dataTable.ticket-compact-table thead th {
    font-size: 10.5px;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    padding: 9px 11px !important;
    white-space: nowrap;
}
#dataTable.ticket-compact-table tbody td {
    padding: 7px 11px !important;
    vertical-align: middle !important;
    border-bottom: 1px solid #f1f5f9;
}
#dataTable.ticket-compact-table tbody tr:hover {
    background-color: #f8fafc !important;
}
.ticket-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 7px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.35;
    white-space: nowrap;
}
.ticket-action-btn {
    height: 26px;
    padding: 0 9px;
    border-radius: 999px;
    font-size: 10.5px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    white-space: nowrap;
    transition: all 0.15s ease;
}
.ticket-action-btn:hover {
    transform: translateY(-1px);
}
.ticket-filter-card {
    cursor: pointer;
    user-select: none;
}
.ticket-filter-card.ticket-card-active {
    box-shadow: 0 0 0 2px #2563eb, 0 4px 12px rgba(37, 99, 235, 0.18) !important;
    transform: translateY(-1px);
}
.ticket-filter-select {
    width: auto !important;
    min-width: 102px;
    max-width: 145px;
    height: 28px;
    font-size: 11.5px;
    font-weight: 600;
    padding: 0 24px 0 6px !important;
    border-radius: 999px;
    color: #334155;
    border: none !important;
    background-color: transparent !important;
    cursor: pointer;
    box-shadow: none !important;
}
.ticket-filter-group {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    height: 30px;
    padding: 0 6px 0 10px;
    border-radius: 999px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    flex-shrink: 0;
}
.ticket-filter-group:hover,
.ticket-filter-group:focus-within {
    border-color: #93c5fd;
    background: #ffffff;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.08);
}
.ticket-search-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}
.ticket-search-input {
    width: 185px !important;
    height: 30px !important;
    font-size: 11.5px !important;
    padding-left: 28px !important;
    padding-right: 12px !important;
    border-radius: 999px !important;
    background: #f8fafc !important;
    border: 1px solid #e2e8f0 !important;
    transition: all 0.15s ease;
}
.ticket-search-input:focus {
    background: #ffffff !important;
    border-color: #60a5fa !important;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12) !important;
}
.ticket-btn-completed {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}
.ticket-btn-completed:hover {
    background: #d1fae5;
    color: #065f46;
}
</style>

<div class="container-fluid pt-2">

    <!-- Status Summary Cards (Click to filter) -->
    <div class="row g-2 mt-1 mb-2">
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card shadow-sm d-flex align-items-center gap-2" data-filter-reset="1" title="Show All Tickets" style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); border-left: 3px solid #6366f1;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #4f46e5;"><i class="bi bi-ticket-detailed"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Total</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #4f46e5;"><?= $total_tickets ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-status-card shadow-sm d-flex align-items-center gap-2" data-filter-status="Pending" title="Filter Pending" style="background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border-left: 3px solid #64748b;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #475569;"><i class="bi bi-clock-history"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Pending</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #475569;"><?= $pending_tickets ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-status-card shadow-sm d-flex align-items-center gap-2" data-filter-status="In Progress" title="Filter In Progress" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-left: 3px solid #0284c7;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #0284c7;"><i class="bi bi-gear-fill"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">In Progress</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #0369a1;"><?= $in_progress_tickets ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-status-card shadow-sm d-flex align-items-center gap-2" data-filter-status="Review" title="Filter Review" style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border-left: 3px solid #d97706;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #d97706;"><i class="bi bi-eye-fill"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Review</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #b45309;"><?= $review_tickets ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-status-card shadow-sm d-flex align-items-center gap-2" data-filter-status="Completed" title="View Completed Tickets" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border-left: 3px solid #16a34a;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #16a34a;"><i class="bi bi-check-circle-fill"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Completed</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #15803d;"><?= $completed_tickets ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-status-card shadow-sm d-flex align-items-center gap-2" data-filter-status="Cancelled" title="Filter Cancelled" style="background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%); border-left: 3px solid #dc2626;">
                <div class="ticket-stat-icon bg-white shadow-sm" style="color: #dc2626;"><i class="bi bi-x-circle-fill"></i></div>
                <div class="lh-1">
                    <div class="text-slate-500" style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Cancelled</div>
                    <div class="fw-bold mt-1" style="font-size: 17px; color: #b91c1c;"><?= $cancelled_tickets ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Priority Summary Cards (Click to filter) -->
    <div class="row g-2 mb-2">
        <div class="col-6 col-sm-3">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-priority-card shadow-sm d-flex align-items-center justify-content-between" data-filter-priority="Low" title="Filter Low Priority" style="background: #ffffff; border-left: 3px solid #16a34a;">
                <div class="d-flex align-items-center gap-2">
                    <span class="ticket-stat-icon" style="width: 26px; height: 26px; font-size: 12px; background: #dcfce7; color: #16a34a;"><i class="bi bi-flag-fill"></i></span>
                    <span class="fw-semibold text-slate-700" style="font-size: 11.5px;">Low Priority</span>
                </div>
                <span class="badge bg-success bg-opacity-10 text-success fw-bold rounded-pill px-2.5" style="font-size: 12px;"><?= $low_tickets ?></span>
            </div>
        </div>
        <div class="col-6 col-sm-3">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-priority-card shadow-sm d-flex align-items-center justify-content-between" data-filter-priority="Medium" title="Filter Medium Priority" style="background: #ffffff; border-left: 3px solid #d97706;">
                <div class="d-flex align-items-center gap-2">
                    <span class="ticket-stat-icon" style="width: 26px; height: 26px; font-size: 12px; background: #fef3c7; color: #d97706;"><i class="bi bi-flag-fill"></i></span>
                    <span class="fw-semibold text-slate-700" style="font-size: 11.5px;">Medium Priority</span>
                </div>
                <span class="badge bg-warning bg-opacity-15 text-warning-emphasis fw-bold rounded-pill px-2.5" style="font-size: 12px;"><?= $medium_tickets ?></span>
            </div>
        </div>
        <div class="col-6 col-sm-3">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-priority-card shadow-sm d-flex align-items-center justify-content-between" data-filter-priority="High" title="Filter High Priority" style="background: #ffffff; border-left: 3px solid #ea580c;">
                <div class="d-flex align-items-center gap-2">
                    <span class="ticket-stat-icon" style="width: 26px; height: 26px; font-size: 12px; background: #ffedd5; color: #ea580c;"><i class="bi bi-flag-fill"></i></span>
                    <span class="fw-semibold text-slate-700" style="font-size: 11.5px;">High Priority</span>
                </div>
                <span class="badge fw-bold rounded-pill px-2.5" style="font-size: 12px; background: #ffedd5; color: #c2410c;"><?= $high_tickets ?></span>
            </div>
        </div>
        <div class="col-6 col-sm-3">
            <div class="ticket-stat-card ticket-filter-card ticket-filter-priority-card shadow-sm d-flex align-items-center justify-content-between" data-filter-priority="Urgent" title="Filter Urgent Priority" style="background: #ffffff; border-left: 3px solid #dc2626;">
                <div class="d-flex align-items-center gap-2">
                    <span class="ticket-stat-icon" style="width: 26px; height: 26px; font-size: 12px; background: #fee2e2; color: #dc2626;"><i class="bi bi-exclamation-octagon-fill"></i></span>
                    <span class="fw-semibold text-slate-700" style="font-size: 11.5px;">Urgent Priority</span>
                </div>
                <span class="badge bg-danger bg-opacity-10 text-danger fw-bold rounded-pill px-2.5" style="font-size: 12px;"><?= $urgent_tickets ?></span>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="dashboard-card p-0 border-0" style="box-shadow: 0 4px 12px -2px rgba(15,23,42,0.06); border-radius: 12px; overflow: hidden;">

        <!-- Compact Toolbar / Filters -->
        <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2 border-bottom border-slate-100 gap-2 bg-white">
            <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
                <?php if ($can_add_ticket): ?>
                <button class="btn btn-sm btn-primary shadow-sm ticket-toolbar-btn" data-bs-toggle="modal" data-bs-target="#addTicketModal" style="background: linear-gradient(135deg, #4f46e5 0%, #2563eb 100%); border: none; height: 30px;">
                    <i class="bi bi-plus-circle-fill"></i> New Ticket
                </button>
                <?php endif; ?>
                <?php if ($can_manage_categories): ?>
                <button class="btn btn-sm btn-light border border-slate-200 text-slate-700 shadow-sm ticket-toolbar-btn" data-bs-toggle="modal" data-bs-target="#manageCategoriesModal" style="height: 30px;">
                    <i class="bi bi-tags text-primary"></i> Categories
                </button>
                <?php endif; ?>
                <?php if ($view == 'completed'): ?>
                <a href="support_tickets.php" class="btn btn-sm btn-light border border-slate-200 text-slate-700 shadow-sm ticket-toolbar-btn" style="height: 30px;">
                    <i class="bi bi-arrow-left"></i> Active Tickets
                </a>
                <?php else: ?>
                <a href="support_tickets.php?view=completed" class="btn btn-sm shadow-sm ticket-toolbar-btn ticket-btn-completed" style="height: 30px;">
                    <i class="bi bi-check2-all"></i> Completed
                </a>
                <?php endif; ?>
                <?php if ($is_technician_scope): ?>
                <span class="ticket-pill bg-info bg-opacity-10 text-info border border-info-subtle" style="height: 26px;">
                    <i class="bi bi-person-check"></i> My Created &amp; Assigned
                </span>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-end" style="gap: 6px;">
                <div class="ticket-filter-group" title="Filter by Status">
                    <i class="bi bi-funnel text-primary" style="font-size: 11px;"></i>
                    <select id="filterTicketStatus" class="form-select form-select-sm ticket-filter-select">
                        <option value="">All Status</option>
                        <?php if ($view == 'completed'): ?>
                        <option value="Completed">Completed</option>
                        <?php else: ?>
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Review">Review</option>
                        <option value="Cancelled">Cancelled</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="ticket-filter-group" title="Filter by Priority">
                    <i class="bi bi-flag-fill text-warning" style="font-size: 10.5px;"></i>
                    <select id="filterTicketPriority" class="form-select form-select-sm ticket-filter-select">
                        <option value="">All Priority</option>
                        <option value="Low">Low</option>
                        <option value="Medium">Medium</option>
                        <option value="High">High</option>
                        <option value="Urgent">Urgent</option>
                    </select>
                </div>
                <button type="button" id="btnResetTicketFilters" class="btn btn-sm btn-outline-danger ticket-toolbar-btn" style="height: 30px; padding: 0 10px; display: none;" title="Reset Filters">
                    <i class="bi bi-x-circle"></i> Clear
                </button>
                <div class="ticket-search-wrap">
                    <i class="bi bi-search position-absolute text-slate-400" style="left: 11px; font-size: 11px; pointer-events: none;"></i>
                    <input type="text" id="searchTicket" class="toolbar-input form-control form-control-sm ticket-search-input shadow-none" placeholder="Search tickets...">
                </div>
            </div>
        </div>

        <!-- Compact Table -->
        <div class="table-responsive">
            <table id="dataTable" class="table table-hover align-middle mb-0 ticket-compact-table" style="border-collapse: collapse; min-width: 860px;">
                <thead style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; position: sticky; top: 0; z-index: 1;">
                    <tr>
                        <th class="border-0 text-slate-500 fw-bold">Ticket / Issue</th>
                        <th class="border-0 text-slate-500 fw-bold">Client</th>
                        <th class="border-0 text-slate-500 fw-bold">Assigned &amp; Tech SLA (1h)</th>
                        <th class="border-0 text-slate-500 fw-bold">Status</th>
                        <th class="border-0 text-slate-500 fw-bold text-center">Files</th>
                        <th class="border-0 text-slate-500 fw-bold">Created &amp; Assign SLA (15m)</th>
                        <?php if ($can_update_ticket || $can_assign_ticket): ?>
                        <th class="border-0 text-slate-500 fw-bold text-end" style="width: 1%;">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($tickets) > 0): ?>
                        <?php foreach ($tickets as $ticket):
                            $status_bg = 'bg-secondary';
                            if ($ticket['status'] == 'Pending') $status_bg = 'bg-secondary';
                            if ($ticket['status'] == 'In Progress') $status_bg = 'bg-primary';
                            if ($ticket['status'] == 'Review') $status_bg = 'bg-warning text-dark';
                            if ($ticket['status'] == 'Completed') $status_bg = 'bg-success';
                            if ($ticket['status'] == 'Cancelled') $status_bg = 'bg-danger';

                            $priority_color = 'text-success';
                            if ($ticket['priority'] == 'Medium') $priority_color = 'text-warning';
                            if ($ticket['priority'] == 'High') $priority_color = 'text-danger';
                            if ($ticket['priority'] == 'Urgent') $priority_color = 'text-danger fw-bold';
                            $ticket_display_title = !empty($ticket['category_name']) ? $ticket['category_name'] : $ticket['title'];
                            $creator_display = !empty($ticket['created_by_name']) ? $ticket['created_by_name'] : ($ticket['created_by'] ?? 'System');
                            $assigned_tech_id = intval($ticket['assigned_to'] ?? 0);
                            $assigned_tech_name = trim($ticket['assigned_tech_name'] ?? '');
                            $sla = get_ticket_sla_info($ticket, $current_timestamp);
                            $assign_sla = $sla['assign'];
                            $tech_sla = $sla['tech'];
                        ?>
                        <tr data-status="<?= htmlspecialchars($ticket['status']) ?>" data-priority="<?= htmlspecialchars($ticket['priority']) ?>">
                            <!-- Ticket / Issue -->
                            <td>
                                <div class="d-flex align-items-center gap-1.5 flex-wrap" style="gap: 5px;">
                                    <span class="badge bg-slate-100 text-slate-700 border border-slate-200 font-monospace px-1.5 py-0.5" style="font-size: 10px;">#<?= str_pad($ticket['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                    <span class="text-slate-800 fw-semibold" style="font-size: 12px;"><?= htmlspecialchars($ticket_display_title) ?></span>
                                </div>
                                <div class="text-slate-500 text-truncate mt-0.5" style="font-size: 10.5px; max-width: 220px;" title="<?= htmlspecialchars(strip_tags($ticket['description'])) ?>">
                                    <?= strip_tags($ticket['description']) ?>
                                </div>
                            </td>

                            <!-- Client -->
                            <td>
                                <?php if (!empty($ticket['customer_id']) && !empty($ticket['customer_name'])): ?>
                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                    <span class="text-primary fw-semibold text-truncate" style="font-size: 11.5px; max-width: 145px;" title="<?= htmlspecialchars($ticket['customer_username'] . ' - ' . $ticket['customer_name']) ?>">
                                        <?= htmlspecialchars($ticket['customer_username']) ?>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-outline-info ticket-pill py-0 px-1.5 view-customer-info-btn" data-customer-id="<?= intval($ticket['customer_id']) ?>" title="Customer Info" style="font-size: 9.5px;">
                                        <i class="bi bi-person-vcard"></i>
                                    </button>
                                </div>
                                <div class="text-slate-400 text-truncate" style="font-size: 10px; max-width: 165px;"><?= htmlspecialchars($ticket['customer_name']) ?></div>
                                <?php else: ?>
                                <span class="text-slate-400" style="font-size: 11px;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <!-- Assigned & Tech SLA (1h) -->
                            <td>
                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                    <?php if ($assigned_tech_id > 0 && $assigned_tech_name !== ''): ?>
                                        <span class="ticket-pill bg-primary bg-opacity-10 text-primary border border-primary-subtle">
                                            <i class="bi bi-person-gear"></i> <?= htmlspecialchars($assigned_tech_name) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="ticket-pill bg-light text-slate-500 border border-slate-200">
                                            <i class="bi bi-person-dash"></i> Unassigned
                                        </span>
                                    <?php endif; ?>
                                    <span class="text-slate-400" style="font-size: 10px;">by <?= htmlspecialchars($creator_display) ?></span>
                                </div>
                                <?php if ($tech_sla !== null): ?>
                                    <?php
                                        if ($tech_sla['stage'] === 'closed') {
                                            $tech_cls = $tech_sla['is_overtime']
                                                ? 'bg-danger bg-opacity-10 text-danger border border-danger-subtle'
                                                : 'bg-success bg-opacity-10 text-success border border-success-subtle';
                                            $tech_txt = $tech_sla['is_overtime']
                                                ? 'Done (OT +' . format_ticket_duration_compact($tech_sla['overtime']) . ')'
                                                : 'Done ' . format_ticket_duration_compact($tech_sla['elapsed']);
                                            $tech_icon = $tech_sla['is_overtime'] ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill';
                                        } elseif ($tech_sla['is_overtime']) {
                                            $tech_cls = 'bg-danger text-white shadow-sm';
                                            $tech_txt = 'OVERTIME +' . format_ticket_duration_compact($tech_sla['overtime']);
                                            $tech_icon = 'bi-exclamation-triangle-fill';
                                        } else {
                                            $tech_cls = 'bg-info bg-opacity-10 text-primary border border-info-subtle';
                                            $tech_txt = format_ticket_duration_compact($tech_sla['elapsed']) . ' / 1h';
                                            $tech_icon = 'bi-stopwatch';
                                        }
                                    ?>
                                    <div class="d-flex align-items-center gap-1 flex-wrap mt-1">
                                        <span class="badge <?= $tech_cls ?> sla-live-badge ticket-pill"
                                              data-sla-role="tech"
                                              data-sla-live="<?= $tech_sla['is_live'] ? '1' : '0' ?>"
                                              data-elapsed-load="<?= intval($tech_sla['elapsed']) ?>"
                                              data-threshold="<?= intval($tech_sla['threshold']) ?>">
                                            <i class="bi <?= $tech_icon ?> me-1"></i><span class="sla-text"><?= htmlspecialchars($tech_txt) ?></span>
                                        </span>
                                        <?php if (!empty($tech_sla['assigned_at'])): ?>
                                        <span class="text-slate-400" style="font-size: 9.5px;"><?= htmlspecialchars($tech_sla['assigned_at']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Status / Priority -->
                            <td>
                                <span class="badge <?= $status_bg ?> ticket-pill"><?= htmlspecialchars($ticket['status']) ?></span>
                                <div class="<?= $priority_color ?> mt-0.5" style="font-size: 10px;">
                                    <i class="bi bi-flag-fill"></i> <?= htmlspecialchars($ticket['priority']) ?>
                                </div>
                            </td>

                            <!-- Files -->
                            <td class="text-center">
                                <?php
                                $att_count = isset($attachments[$ticket['id']]) ? count($attachments[$ticket['id']]) : 0;
                                if ($att_count > 0):
                                ?>
                                <button class="btn btn-sm btn-light border border-slate-200 text-primary ticket-pill view-attachments-btn"
                                    data-attachments='<?= htmlspecialchars(json_encode($attachments[$ticket['id']]), ENT_QUOTES, 'UTF-8') ?>'
                                    title="View Attachments">
                                    <i class="bi bi-paperclip"></i> <?= $att_count ?>
                                </button>
                                <?php else: ?>
                                <span class="text-slate-300" style="font-size: 11px;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <!-- Created & Assign SLA (15m) -->
                            <td class="text-slate-500" style="font-size: 10.5px;">
                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                    <span class="fw-semibold text-slate-700"><?= date('d M, h:i A', strtotime($ticket['created_at'])) ?></span>
                                    <span class="text-primary" style="font-weight: 600; font-size: 9.5px; background: #e0e7ff; padding: 1px 5px; border-radius: 999px;">
                                        <?= get_time_duration($ticket['created_at'], $current_timestamp) ?>
                                    </span>
                                </div>
                                <?php
                                    if ($assign_sla['stage'] === 'assigned') {
                                        $ass_cls = $assign_sla['is_overtime']
                                            ? 'bg-danger bg-opacity-10 text-danger border border-danger-subtle'
                                            : 'bg-success bg-opacity-10 text-success border border-success-subtle';
                                        $ass_txt = $assign_sla['is_overtime']
                                            ? 'Assign OT +' . format_ticket_duration_compact($assign_sla['overtime'])
                                            : 'Assigned ' . format_ticket_duration_compact($assign_sla['elapsed']);
                                        $ass_icon = $assign_sla['is_overtime'] ? 'bi-exclamation-circle-fill' : 'bi-check2-circle';
                                    } elseif ($assign_sla['stage'] === 'closed_unassigned') {
                                        $ass_cls = $assign_sla['is_overtime']
                                            ? 'bg-danger bg-opacity-10 text-danger border border-danger-subtle'
                                            : 'bg-light text-slate-500 border border-slate-200';
                                        $ass_txt = 'Unassigned (' . format_ticket_duration_compact($assign_sla['elapsed']) . ')';
                                        $ass_icon = 'bi-dash-circle';
                                    } elseif ($assign_sla['is_overtime']) {
                                        $ass_cls = 'bg-danger text-white shadow-sm';
                                        $ass_txt = 'Assign OT +' . format_ticket_duration_compact($assign_sla['overtime']);
                                        $ass_icon = 'bi-exclamation-triangle-fill';
                                    } else {
                                        $ass_cls = 'bg-warning bg-opacity-10 text-warning border border-warning-subtle';
                                        $ass_txt = 'Assign: ' . format_ticket_duration_compact($assign_sla['elapsed']) . ' / 15m';
                                        $ass_icon = 'bi-hourglass-split';
                                    }
                                ?>
                                <div class="mt-1">
                                    <span class="badge <?= $ass_cls ?> sla-live-badge ticket-pill"
                                          data-sla-role="assign"
                                          data-sla-live="<?= $assign_sla['is_live'] ? '1' : '0' ?>"
                                          data-elapsed-load="<?= intval($assign_sla['elapsed']) ?>"
                                          data-threshold="<?= intval($assign_sla['threshold']) ?>">
                                        <i class="bi <?= $ass_icon ?> me-1"></i><span class="sla-text"><?= htmlspecialchars($ass_txt) ?></span>
                                    </span>
                                </div>
                            </td>

                            <!-- Compact Actions -->
                            <?php if ($can_update_ticket || $can_assign_ticket): ?>
                            <td class="text-end" style="white-space: nowrap;">
                                <div class="d-inline-flex align-items-center gap-1">
                                    <?php if ($can_update_ticket): ?>
                                    <button class="btn btn-sm <?= ($ticket['status'] == 'Completed') ? 'btn-light border border-slate-200 text-slate-700' : 'btn-primary bg-opacity-10 text-primary border border-primary-subtle' ?> ticket-action-btn update-ticket-btn"
                                        style="<?= ($ticket['status'] != 'Completed') ? 'background-color: #eff6ff;' : '' ?>"
                                        data-id="<?= $ticket['id'] ?>"
                                        data-title="<?= htmlspecialchars($ticket_display_title) ?>"
                                        data-customer-id="<?= intval($ticket['customer_id'] ?? 0) ?>"
                                        data-customer-username="<?= htmlspecialchars($ticket['customer_username'] ?? '') ?>"
                                        data-category="<?= htmlspecialchars($ticket['category_name'] ?? 'Uncategorized') ?>"
                                        data-status="<?= htmlspecialchars($ticket['status']) ?>"
                                        data-priority="<?= htmlspecialchars($ticket['priority']) ?>"
                                        data-assigned-to="<?= $assigned_tech_id ?>"
                                        data-assigned-name="<?= htmlspecialchars($assigned_tech_name) ?>"
                                        data-is-completed="<?= ($ticket['status'] == 'Completed') ? 'true' : 'false' ?>"
                                        title="<?= ($ticket['status'] == 'Completed') ? 'View Updates' : 'Update Ticket' ?>">
                                        <?php if ($ticket['status'] == 'Completed'): ?>
                                        <i class="bi bi-eye"></i> View
                                        <?php else: ?>
                                        <i class="bi bi-pencil-square"></i> Update
                                        <?php endif; ?>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($can_assign_ticket && $ticket['status'] != 'Completed'): ?>
                                    <button type="button" class="btn btn-sm <?= $assigned_tech_id > 0 ? 'btn-outline-secondary' : 'btn-outline-primary' ?> ticket-action-btn assign-ticket-btn"
                                        data-id="<?= $ticket['id'] ?>"
                                        data-title="<?= htmlspecialchars($ticket_display_title) ?>"
                                        data-assigned-to="<?= $assigned_tech_id ?>"
                                        data-assigned-name="<?= htmlspecialchars($assigned_tech_name) ?>"
                                        title="<?= $assigned_tech_id > 0 ? 'Reassign or Revert Technician' : 'Assign to Technician' ?>">
                                        <i class="bi <?= $assigned_tech_id > 0 ? 'bi-arrow-left-right' : 'bi-person-plus' ?>"></i>
                                        <?= $assigned_tech_id > 0 ? 'Reassign' : 'Assign' ?>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Container -->
        <div class="p-3 border-top border-slate-100 d-flex justify-content-between align-items-center bg-white custom-paging-container" id="custom-paging-container">
        </div>
    </div>
</div>

<!-- Add Ticket Modal -->
<div class="modal fade" id="addTicketModal" tabindex="-1" aria-labelledby="addTicketModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-4 px-4" style="background: linear-gradient(135deg, #6366f1 0%, #a855f7 50%, #ec4899 100%);">
                <div class="d-flex align-items-center w-100">
                    <div class="bg-white bg-opacity-25 rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 52px; height: 52px; backdrop-filter: blur(4px);">
                        <i class="bi bi-ticket-detailed-fill text-white fs-3"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0" id="addTicketModalLabel" style="font-size: 20px;">New Support Ticket</h5>
                        <p class="text-white text-opacity-75 mb-0" style="font-size: 13px;">Create a new issue or request</p>
                    </div>
                    <button type="button" class="btn-close shadow-none ms-auto mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.8); border-radius: 50%; padding: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);"></button>
                </div>
            </div>
            <div class="modal-body p-4 bg-white">
                <form id="addTicketForm">
                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center bg-light px-3 py-2 rounded-3 border border-slate-100" style="min-height: 42px;">
                                <div class="form-check form-switch mb-0 d-flex align-items-center gap-2">
                                    <input class="form-check-input mt-0" type="checkbox" id="isClientComplain" style="cursor: pointer; flex-shrink: 0;">
                                    <label class="form-check-label text-slate-700 fw-semibold text-nowrap mb-0" for="isClientComplain" style="font-size: 12px; cursor: pointer;">Client Complaint?</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4" id="clientSelectWrapper" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label text-slate-700 fw-semibold mb-0" style="font-size: 13px;">Select Client <span class="text-danger">*</span></label>
                                <button type="button" class="btn btn-sm btn-outline-info px-2 py-0 view-customer-info-btn" id="addTicketViewCustomerBtn" data-customer-id="0" style="font-size: 11px; border-radius: 6px; display: none;">
                                    <i class="bi bi-person-vcard me-1"></i>Customer Info
                                </button>
                            </div>
                            <select name="customer_id" id="clientSelect" class="form-select" data-placeholder="Search PPPoE username...">
                                <option value=""></option>
                                <?php foreach ($customers as $cust): ?>
                                <option value="<?= $cust['id'] ?>"><?= htmlspecialchars(!empty($cust['username']) ? $cust['username'] : $cust['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8" id="categoryWrapper">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Category <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm rounded-3 shadow-sm border border-slate-200 overflow-hidden">
                                <span class="input-group-text bg-light border-0 text-slate-500 px-3"><i class="bi bi-tags"></i></span>
                                <select name="category_id" id="categorySelect" class="form-select border-0 shadow-none py-2" required style="font-size: 14px;">
                                    <option value="">Select Category...</option>
                                    <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label text-slate-700 fw-semibold mb-1.5" style="font-size: 13px;"><i class="bi bi-arrow-repeat text-primary me-1"></i>Status</label>
                            <select name="status" id="statusSelect" class="form-select shadow-sm" style="font-size: 13.5px;">
                                <option value="Pending" data-color="#64748b" data-bg="#f1f5f9">Pending</option>
                                <option value="In Progress" data-color="#0284c7" data-bg="#e0f2fe">In Progress</option>
                                <option value="Review" data-color="#d97706" data-bg="#fef3c7">Review</option>
                                <option value="Completed" data-color="#16a34a" data-bg="#dcfce7">Completed</option>
                                <option value="Cancelled" data-color="#dc2626" data-bg="#fee2e2">Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-slate-700 fw-semibold mb-1.5" style="font-size: 13px;"><i class="bi bi-flag-fill text-warning me-1"></i>Priority</label>
                            <select name="priority" id="prioritySelect" class="form-select shadow-sm" style="font-size: 13.5px;">
                                <option value="Low" data-color="#16a34a" data-bg="#dcfce7">Low</option>
                                <option value="Medium" selected data-color="#d97706" data-bg="#fef3c7">Medium</option>
                                <option value="High" data-color="#ea580c" data-bg="#ffedd5">High</option>
                                <option value="Urgent" data-color="#dc2626" data-bg="#fee2e2">Urgent</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-slate-700 fw-semibold d-flex justify-content-between align-items-center mb-1.5" style="font-size: 13px;">
                                <span><i class="bi bi-paperclip text-primary me-1"></i>Attachments</span>
                                <span class="text-slate-400 fw-normal" style="font-size: 10.5px;">Max 10 MB</span>
                            </label>
                            <input type="file" name="attachments[]" id="ticketAttachments" class="d-none" multiple>
                            <label for="ticketAttachments" class="d-flex align-items-center gap-2 border border-slate-200 bg-white shadow-sm px-2.5 w-100 mb-0" style="height: 40px; border-radius: 10px; cursor: pointer; transition: border-color 0.2s;" onmouseover="this.style.borderColor='#6366f1'" onmouseout="this.style.borderColor='#e2e8f0'">
                                <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-1 rounded-2 flex-shrink-0 fw-semibold" style="font-size: 11px;">
                                    <i class="bi bi-cloud-arrow-up me-1"></i>Choose
                                </span>
                                <span id="attachmentFileLabel" class="text-slate-500 text-truncate" style="font-size: 12.5px;">No file chosen</span>
                            </label>
                        </div>
                    </div>
                    <?php if ($can_assign_ticket): ?>
                    <div class="mb-3">
                        <label class="form-label text-slate-700 fw-semibold mb-1.5" style="font-size: 13px;">
                            <i class="bi bi-person-gear text-primary me-1"></i>Assign to Technician <span class="text-slate-400 fw-normal" style="font-size: 11px;">(Optional)</span>
                        </label>
                        <select name="assigned_to" id="addAssignTechnician" class="form-select shadow-sm" style="font-size: 13.5px;">
                            <option value="">-- Unassigned --</option>
                            <?php foreach ($technicians as $tech): ?>
                            <option value="<?= intval($tech['id']) ?>">
                                <?= htmlspecialchars($tech['full_name']) ?><?= !empty($tech['role_name']) ? ' (' . htmlspecialchars($tech['role_name']) . ')' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="mb-4">
                        <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Description <span class="text-danger">*</span></label>
                        <div class="shadow-sm rounded-3 overflow-hidden border border-slate-200">
                            <textarea name="description" id="ticketDescription" class="form-control border-0" rows="4" required placeholder="Describe the issue..."></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 fw-bold shadow py-3" style="border-radius: 10px; font-size: 15px; background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); border: none;" id="addTicketSubmitBtn">
                        <i class="bi bi-send-plus-fill me-2"></i> Submit Ticket
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Update Ticket Modal -->
<div class="modal fade" id="updateTicketModal" tabindex="-1" aria-labelledby="updateTicketModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-4 px-4" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);">
                <div class="d-flex align-items-center w-100 position-relative">
                    <div class="d-flex align-items-center" style="z-index: 2;">
                        <div class="bg-white bg-opacity-25 rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 52px; height: 52px; backdrop-filter: blur(4px);">
                            <i class="bi bi-journal-text text-white fs-3"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-white mb-0" id="updateTicketDisplayTitle" style="font-size: 18px;">Update Ticket</h5>
                            <p class="text-white text-opacity-75 mb-0" id="updateTicketDisplayCategory" style="font-size: 12px;">Category</p>
                        </div>
                    </div>
                    <div class="d-flex align-items-center justify-content-center gap-2 ms-auto me-3 flex-wrap" style="z-index: 2;">
                        <span id="updateTicketAssignedBadge" class="badge bg-white bg-opacity-25 text-white fw-semibold px-2.5 py-2" style="font-size: 11.5px; display: none;"></span>
                        <span id="updateTicketCustomerUsername" class="badge bg-white text-primary fw-bold px-3 py-2 shadow-sm" style="font-size: 13px; display: none;"></span>
                        <button type="button" class="btn btn-sm btn-warning fw-bold px-3 py-1 shadow-sm view-customer-info-btn" id="updateTicketCustomerInfoBtn" data-customer-id="0" style="font-size: 12px; border-radius: 8px; display: none;">
                            <i class="bi bi-person-vcard me-1"></i>Customer Info
                        </button>
                    </div>
                    <button type="button" class="btn-close shadow-none mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.8); border-radius: 50%; padding: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); z-index: 2;"></button>
                </div>
            </div>
            <div class="modal-body p-0 bg-light">
                <div class="p-4 custom-scrollbar" style="max-height: 350px; overflow-y: auto;" id="ticketRepliesContainer">
                    <div class="text-center text-slate-400 py-3"><div class="spinner-border spinner-border-sm"></div> Loading history...</div>
                </div>
                <div class="p-4 bg-white border-top border-slate-200" id="updateTicketFormArea">
                    <form id="updateTicketForm">
                        <input type="hidden" name="ticket_id" id="updateTicketId">
                        <div class="row g-3 mb-3">
                            <div class="<?= $can_assign_ticket ? 'col-md-4' : 'col-md-6' ?>">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Change Status</label>
                                <select name="status" id="updateTicketStatus" class="form-select border-slate-300 shadow-sm" style="font-size: 14px;">
                                    <option value="Pending" data-color="#64748b" data-bg="#f1f5f9">Pending</option>
                                    <option value="In Progress" data-color="#0284c7" data-bg="#e0f2fe">In Progress</option>
                                    <option value="Review" data-color="#d97706" data-bg="#fef3c7">Review</option>
                                    <option value="Completed" data-color="#16a34a" data-bg="#dcfce7">Completed</option>
                                    <option value="Cancelled" data-color="#dc2626" data-bg="#fee2e2">Cancelled</option>
                                </select>
                            </div>
                            <div class="<?= $can_assign_ticket ? 'col-md-4' : 'col-md-6' ?>">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Change Priority</label>
                                <select name="priority" id="updateTicketPriority" class="form-select border-slate-300 shadow-sm" style="font-size: 14px;">
                                    <option value="Low" data-color="#16a34a" data-bg="#dcfce7">Low</option>
                                    <option value="Medium" data-color="#d97706" data-bg="#fef3c7">Medium</option>
                                    <option value="High" data-color="#ea580c" data-bg="#ffedd5">High</option>
                                    <option value="Urgent" data-color="#dc2626" data-bg="#fee2e2">Urgent</option>
                                </select>
                            </div>
                            <?php if ($can_assign_ticket): ?>
                            <div class="col-md-4">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Assign / Revert Technician</label>
                                <select name="assigned_to" id="updateTicketAssignedTo" class="form-select border-slate-300 shadow-sm" style="font-size: 13.5px;">
                                    <option value="">-- Unassigned (Revert) --</option>
                                    <?php foreach ($technicians as $tech): ?>
                                    <option value="<?= intval($tech['id']) ?>">
                                        <?= htmlspecialchars($tech['full_name']) ?><?= !empty($tech['role_name']) ? ' (' . htmlspecialchars($tech['role_name']) . ')' : '' ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-4">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Add New Progress Note</label>
                            <div class="shadow-sm rounded-3 overflow-hidden border border-slate-200">
                                <textarea name="progress_note" id="updateTicketNote" class="form-control border-0" rows="3" placeholder="Describe the work done..."></textarea>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-bold shadow py-3" style="border-radius: 10px; font-size: 15px; background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%); border: none;" id="updateTicketSubmitBtn">
                            <i class="bi bi-check2-circle me-2"></i> Save Update
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($can_assign_ticket): ?>
<!-- Quick Assign / Reassign / Revert Technician Modal -->
<div class="modal fade" id="assignTicketModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-4 px-4" style="background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);">
                <div class="d-flex align-items-center w-100">
                    <div class="bg-white bg-opacity-25 rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 44px; height: 44px;">
                        <i class="bi bi-person-gear text-white fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0" style="font-size: 16px;" id="assignModalTitle">Assign Technician</h5>
                        <p class="text-white text-opacity-75 mb-0" style="font-size: 12px;" id="assignModalSubtitle"></p>
                    </div>
                    <button type="button" class="btn-close shadow-none ms-auto mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.85); border-radius: 50%; padding: 10px;"></button>
                </div>
            </div>
            <div class="modal-body p-4 bg-white">
                <form id="assignTicketForm">
                    <input type="hidden" name="ticket_id" id="assignTicketId">
                    <div class="mb-3">
                        <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Select Technician</label>
                        <select name="assigned_to" id="assignTicketTechSelect" class="form-select border-slate-300 shadow-sm" style="font-size: 13.5px;">
                            <option value="">-- Unassigned (Revert) --</option>
                            <?php foreach ($technicians as $tech): ?>
                            <option value="<?= intval($tech['id']) ?>">
                                <?= htmlspecialchars($tech['full_name']) ?><?= !empty($tech['role_name']) ? ' (' . htmlspecialchars($tech['role_name']) . ')' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-slate-700 fw-semibold" style="font-size: 13px;">Assignment / Revert Note <span class="text-slate-400 fw-normal">(Optional)</span></label>
                        <textarea name="note" id="assignTicketNote" class="form-control border-slate-200 shadow-sm" rows="2" placeholder="Optional instruction or reason..." style="font-size: 13px;"></textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger fw-semibold flex-shrink-0" id="btnRevertTicketAssignment" style="border-radius: 8px; font-size: 13px; display: none;">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Revert
                        </button>
                        <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm" id="btnConfirmAssignTicket" style="border-radius: 8px; font-size: 13.5px;">
                            <i class="bi bi-check2-circle me-1"></i> Save Assignment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($can_manage_categories): ?>
<!-- Manage Categories Modal -->
<div class="modal fade" id="manageCategoriesModal" tabindex="-1" aria-labelledby="manageCategoriesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-4 px-4" style="background: linear-gradient(135deg, #a855f7 0%, #7e22ce 100%);">
                <div class="d-flex align-items-center w-100">
                    <div class="bg-white bg-opacity-25 rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 52px; height: 52px; backdrop-filter: blur(4px);">
                        <i class="bi bi-tags text-white fs-3"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0" id="manageCategoriesModalLabel" style="font-size: 18px;">Ticket Categories</h5>
                        <p class="text-white text-opacity-75 mb-0" style="font-size: 12px;">Add or manage categories</p>
                    </div>
                    <button type="button" class="btn-close shadow-none ms-auto mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.8); border-radius: 50%; padding: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);"></button>
                </div>
            </div>
            <div class="modal-body p-4 bg-light">
                <form id="addCategoryForm" class="mb-4">
                    <div class="shadow-sm rounded-3 overflow-hidden d-flex bg-white border border-slate-200 p-1">
                        <span class="d-flex align-items-center px-3 text-slate-400">
                            <i class="bi bi-tag-fill"></i>
                        </span>
                        <input type="text" name="category_name" class="form-control border-0 shadow-none px-0" placeholder="New Category Name" required style="font-size: 14px;">
                        <button class="btn btn-primary fw-bold px-4" type="submit" id="addCategoryBtn" style="border-radius: 8px; font-size: 13px; background: linear-gradient(135deg, #a855f7 0%, #7e22ce 100%); border: none;">
                            <i class="bi bi-plus-circle me-1"></i> Add
                        </button>
                    </div>
                </form>

                <h6 class="text-slate-700 fw-bold mb-3" style="font-size: 13px;">Existing Categories</h6>
                <div class="custom-scrollbar pe-2" style="max-height: 250px; overflow-y: auto;">
                    <div class="d-flex flex-wrap gap-2">
                        <?php if (count($categories) > 0): ?>
                            <?php foreach ($categories as $cat): ?>
                            <div class="bg-white border border-slate-200 rounded-pill shadow-sm d-flex align-items-center py-2 px-3 transition-all hover-shadow" style="font-size: 13px; transition: all 0.2s;">
                                <div class="bg-primary bg-opacity-10 rounded-circle d-flex justify-content-center align-items-center me-2" style="width: 24px; height: 24px;">
                                    <i class="bi bi-hash text-primary" style="font-size: 12px;"></i>
                                </div>
                                <span class="text-slate-700 fw-medium"><?= htmlspecialchars($cat['name']) ?></span>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="w-100 text-slate-500 text-center py-4 bg-white rounded-3 border border-slate-200" style="font-size: 13px;">
                                <i class="bi bi-inbox fs-4 d-block mb-2 text-slate-300"></i> No categories found
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- View Attachments Modal -->
<div class="modal fade" id="viewAttachmentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-4 px-4" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);">
                <div class="d-flex align-items-center w-100">
                    <div class="bg-white bg-opacity-25 rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 44px; height: 44px; backdrop-filter: blur(4px);">
                        <i class="bi bi-paperclip text-white fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0" style="font-size: 16px;">Attachments</h5>
                    </div>
                    <button type="button" class="btn-close shadow-none ms-auto mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.8); border-radius: 50%; padding: 10px;"></button>
                </div>
            </div>
            <div class="modal-body p-4 bg-light">
                <div id="attachmentsModalList" class="d-flex flex-column gap-2">
                    <!-- Populated by JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Preview File Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 bg-transparent shadow-none">
            <div class="modal-header border-0 pb-2 justify-content-end">
                <button type="button" class="btn-close btn-close-white shadow-none bg-white opacity-100 rounded-circle p-2" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-0 position-relative">
                <img id="previewImage" src="" style="max-width: 100%; max-height: 85vh; border-radius: 8px; display: none; margin: 0 auto; box-shadow: 0 10px 25px rgba(0,0,0,0.5);">
                <iframe id="previewIframe" src="" style="width: 100%; height: 85vh; border: none; background: white; border-radius: 8px; display: none; box-shadow: 0 10px 25px rgba(0,0,0,0.5);"></iframe>
            </div>
        </div>
    </div>
</div>

<?php include $base_path . 'includes/footer.php'; ?>

<!-- Summernote JS -->
<script src="<?= htmlspecialchars($base_path) ?>assets/vendor/summernote/summernote-lite.min.js"></script>
<!-- Select2 JS -->
<script src="<?= htmlspecialchars($base_path) ?>assets/vendor/select2/select2.min.js"></script>

<script>
$(document).ready(function() {
    var ajaxPrefix = <?= json_encode($base_path) ?>;

    function resolveAssetPath(path) {
        if (!path) return '';
        if (/^(https?:|\/|\.\.\/)/i.test(path)) return path;
        return ajaxPrefix + path;
    }

    // Initialize Select2
    $('#clientSelect').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#addTicketModal'),
        width: '100%'
    });

    if ($('#addAssignTechnician').length) {
        $('#addAssignTechnician').select2({
            theme: 'bootstrap-5',
            dropdownParent: $('#addTicketModal'),
            width: '100%'
        });
    }

    if ($('#updateTicketAssignedTo').length) {
        $('#updateTicketAssignedTo').select2({
            theme: 'bootstrap-5',
            dropdownParent: $('#updateTicketModal'),
            width: '100%'
        });
    }

    if ($('#assignTicketTechSelect').length) {
        $('#assignTicketTechSelect').select2({
            theme: 'bootstrap-5',
            dropdownParent: $('#assignTicketModal'),
            width: '100%'
        });
    }

    // Custom template for colorful dropdown options
    function formatStateColor(state) {
        if (!state.id) { return state.text; }
        var color = $(state.element).data('color');
        var bg = $(state.element).data('bg');
        return $(
            '<span class="badge fw-semibold rounded-pill px-2" style="background-color: ' + bg + '; color: ' + color + '; font-size: 13px;">' + state.text + '</span>'
        );
    }

    $('#statusSelect, #prioritySelect').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#addTicketModal'),
        width: '100%',
        minimumResultsForSearch: Infinity,
        templateResult: formatStateColor,
        templateSelection: formatStateColor
    });

    $('#updateTicketStatus, #updateTicketPriority').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#updateTicketModal'),
        width: '100%',
        minimumResultsForSearch: Infinity,
        templateResult: formatStateColor,
        templateSelection: formatStateColor
    });

    // Initialize Summernote
    $('#ticketDescription').summernote({
        placeholder: 'Describe the issue...',
        tabsize: 2,
        height: 150,
        toolbar: [
          ['style', ['style']],
          ['font', ['bold', 'italic', 'underline', 'clear']],
          ['para', ['ul', 'ol', 'paragraph']],
          ['insert', ['link']],
          ['view', ['fullscreen', 'codeview']]
        ]
    });

    $('#updateTicketNote').summernote({
        placeholder: 'Add a note about the progress...',
        tabsize: 2,
        height: 100,
        toolbar: [
          ['style', ['style']],
          ['font', ['bold', 'italic', 'underline', 'clear']],
          ['para', ['ul', 'ol']],
        ]
    });

    // Toggle Client Select
    $('#isClientComplain').on('change', function() {
        if ($(this).is(':checked')) {
            $('#categoryWrapper').removeClass('col-md-8').addClass('col-md-4');
            $('#clientSelectWrapper').slideDown(200);
            $('select[name="customer_id"]').prop('required', true);
        } else {
            $('#clientSelectWrapper').slideUp(200, function() {
                $('#categoryWrapper').removeClass('col-md-4').addClass('col-md-8');
            });
            $('select[name="customer_id"]').prop('required', false).val('').trigger('change');
            $('#addTicketViewCustomerBtn').hide().attr('data-customer-id', '0');
        }
    });

    // Show/hide quick Customer Info button when client is picked in Add Ticket modal
    $('#clientSelect').on('change', function() {
        var cid = parseInt($(this).val() || 0, 10);
        if (cid > 0) {
            $('#addTicketViewCustomerBtn').attr('data-customer-id', cid).show();
        } else {
            $('#addTicketViewCustomerBtn').attr('data-customer-id', '0').hide();
        }
    });

    // Update smart attachment label when files selected
    $('#ticketAttachments').on('change', function() {
        var files = this.files;
        if (!files || files.length === 0) {
            $('#attachmentFileLabel').text('No file chosen').removeClass('text-slate-800 fw-semibold').addClass('text-slate-500');
        } else if (files.length === 1) {
            $('#attachmentFileLabel').text(files[0].name).removeClass('text-slate-500').addClass('text-slate-800 fw-semibold');
        } else {
            $('#attachmentFileLabel').text(files.length + ' files selected').removeClass('text-slate-500').addClass('text-slate-800 fw-semibold');
        }
    });

    // Add Ticket
    $('#addTicketForm').on('submit', function(e) {
        e.preventDefault();
        if (!$('#categorySelect').val()) {
            alert('Please select a category.');
            $('#categorySelect').focus();
            return;
        }
        var btn = $('#addTicketSubmitBtn');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Creating...');

        var formData = new FormData(this);

        $.ajax({
            url: ajaxPrefix + 'ajax/add_ticket.php',
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    location.reload();
                } else {
                    alert(res.message);
                    btn.prop('disabled', false).html('<i class="bi bi-send-plus-fill me-2"></i> Submit Ticket');
                }
            },
            error: function() {
                alert('An error occurred.');
                btn.prop('disabled', false).html('<i class="bi bi-send-plus-fill me-2"></i> Submit Ticket');
            }
        });
    });

    // Populate Update Modal
    $(document).on('click', '.update-ticket-btn', function() {
        var id = $(this).data('id');
        var title = $(this).data('title');
        var customerId = parseInt($(this).attr('data-customer-id') || 0, 10);
        var customerUsername = $(this).data('customer-username');
        var category = $(this).data('category');
        var status = $(this).data('status');
        var priority = $(this).data('priority');
        var assignedTo = parseInt($(this).attr('data-assigned-to') || 0, 10);
        var assignedName = $(this).attr('data-assigned-name') || '';
        var isCompleted = $(this).data('is-completed') === true || $(this).attr('data-is-completed') === 'true';

        if (assignedName) {
            $('#updateTicketAssignedBadge').html('<i class="bi bi-person-gear me-1"></i>' + assignedName).show();
        } else {
            $('#updateTicketAssignedBadge').hide();
        }

        if (customerUsername) {
            $('#updateTicketCustomerUsername').text('@' + customerUsername).show();
        } else {
            $('#updateTicketCustomerUsername').hide();
        }

        if (customerId > 0) {
            $('#updateTicketCustomerInfoBtn').attr('data-customer-id', customerId).show();
        } else {
            $('#updateTicketCustomerInfoBtn').attr('data-customer-id', '0').hide();
        }

        $('#updateTicketDisplayCategory').text(category);

        if (isCompleted) {
            $('#updateTicketDisplayTitle').text('#' + String(id).padStart(4, '0') + ' - ' + title + ' (Completed)');
            $('#updateTicketFormArea').hide();
        } else {
            $('#updateTicketDisplayTitle').text('#' + String(id).padStart(4, '0') + ' - ' + title);
            $('#updateTicketFormArea').show();
        }

        $('#updateTicketId').val(id);
        $('#updateTicketStatus').val(status).trigger('change');
        $('#updateTicketPriority').val(priority).trigger('change');
        if ($('#updateTicketAssignedTo').length) {
            $('#updateTicketAssignedTo').val(assignedTo > 0 ? String(assignedTo) : '').trigger('change');
        }

        $('#updateTicketNote').summernote('code', '');
        $('#ticketRepliesContainer').html('<div class="text-center text-slate-400 py-3"><div class="spinner-border spinner-border-sm"></div> Loading history...</div>');

        var modal = new bootstrap.Modal(document.getElementById('updateTicketModal'));
        modal.show();

        // Fetch history
        $.ajax({
            url: ajaxPrefix + 'ajax/get_ticket_replies.php',
            type: 'GET',
            data: { ticket_id: id },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    if (res.data.length === 0) {
                        $('#ticketRepliesContainer').html('<div class="text-center text-slate-400 py-4" style="font-size: 13px;"><i class="bi bi-chat-square-dots fs-3 d-block mb-2 text-slate-300"></i> No progress history yet.</div>');
                    } else {
                        var html = '<div class="timeline position-relative ms-4 ps-4 mt-2">';
                        res.data.forEach(function(reply, index) {
                            var isLast = index === res.data.length - 1;
                            html += `
                                <div class="position-relative mb-4">
                                    ${!isLast ? '<div class="position-absolute bg-primary" style="width: 2px; top: 28px; bottom: -24px; left: -25px; z-index: 0;"></div>' : ''}
                                    <div class="position-absolute bg-white border border-2 border-primary rounded-circle d-flex justify-content-center align-items-center" style="width: 28px; height: 28px; left: -40px; top: 0; z-index: 1; box-shadow: 0 0 0 4px #f8fafc;">
                                        <i class="bi bi-chat-text-fill text-primary" style="font-size: 12px;"></i>
                                    </div>
                                    <div class="card border-0 shadow-sm">
                                        <div class="card-body p-3">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <div class="fw-bold text-primary" style="font-size: 12px;"><i class="bi bi-person-circle me-1"></i> ${reply.created_by}</div>
                                                <div class="text-slate-400" style="font-size: 11px;">${reply.created_at}</div>
                                            </div>
                                            <div class="text-slate-700" style="font-size: 13px;">${reply.note}</div>
                                        </div>
                                    </div>
                                </div>
                            `;
                        });
                        html += '</div>';
                        $('#ticketRepliesContainer').html(html);
                        $('#ticketRepliesContainer').scrollTop($('#ticketRepliesContainer')[0].scrollHeight);
                    }
                } else {
                    $('#ticketRepliesContainer').html('<div class="text-center text-danger py-3">Failed to load history.</div>');
                }
            },
            error: function() {
                $('#ticketRepliesContainer').html('<div class="text-center text-danger py-3">Failed to load history.</div>');
            }
        });
    });

    // Update Ticket
    $('#updateTicketForm').on('submit', function(e) {
        e.preventDefault();
        var btn = $('#updateTicketSubmitBtn');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Saving...');

        $.ajax({
            url: ajaxPrefix + 'ajax/update_ticket.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    location.reload();
                } else {
                    alert(res.message);
                    btn.prop('disabled', false).html('<i class="bi bi-check2-circle me-2"></i> Save Update');
                }
            },
            error: function() {
                alert('An error occurred.');
                btn.prop('disabled', false).html('<i class="bi bi-check2-circle me-2"></i> Save Update');
            }
        });
    });

    // Quick Assign / Reassign / Revert Modal
    $(document).on('click', '.assign-ticket-btn', function() {
        var id = $(this).data('id');
        var title = $(this).data('title');
        var assignedTo = parseInt($(this).attr('data-assigned-to') || 0, 10);
        var assignedName = $(this).attr('data-assigned-name') || '';

        $('#assignTicketId').val(id);
        $('#assignModalTitle').text(assignedTo > 0 ? ('Reassign / Revert #' + String(id).padStart(4, '0')) : ('Assign Ticket #' + String(id).padStart(4, '0')));
        $('#assignModalSubtitle').text(assignedTo > 0 ? (title + ' • Currently: ' + assignedName) : title);
        $('#assignTicketTechSelect').val(assignedTo > 0 ? String(assignedTo) : '').trigger('change');
        $('#assignTicketNote').val('');

        if (assignedTo > 0) {
            $('#btnRevertTicketAssignment').show();
        } else {
            $('#btnRevertTicketAssignment').hide();
        }

        var modal = new bootstrap.Modal(document.getElementById('assignTicketModal'));
        modal.show();
    });

    function submitTicketAssignment(ticketId, techId, note) {
        var btn = $('#btnConfirmAssignTicket');
        var revBtn = $('#btnRevertTicketAssignment');
        btn.prop('disabled', true);
        revBtn.prop('disabled', true);

        $.ajax({
            url: ajaxPrefix + 'ajax/assign_ticket.php',
            type: 'POST',
            data: {
                ticket_id: ticketId,
                assigned_to: techId,
                note: note
            },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    location.reload();
                } else {
                    alert(res.message || 'Failed to assign ticket.');
                    btn.prop('disabled', false);
                    revBtn.prop('disabled', false);
                }
            },
            error: function() {
                alert('An error occurred.');
                btn.prop('disabled', false);
                revBtn.prop('disabled', false);
            }
        });
    }

    $('#assignTicketForm').on('submit', function(e) {
        e.preventDefault();
        submitTicketAssignment(
            $('#assignTicketId').val(),
            $('#assignTicketTechSelect').val(),
            $('#assignTicketNote').val()
        );
    });

    $('#btnRevertTicketAssignment').on('click', function() {
        submitTicketAssignment(
            $('#assignTicketId').val(),
            '',
            $('#assignTicketNote').val()
        );
    });

    // Add Category
    $('#addCategoryForm').on('submit', function(e) {
        e.preventDefault();
        var btn = $('#addCategoryBtn');
        btn.prop('disabled', true).text('...');

        $.ajax({
            url: ajaxPrefix + 'ajax/add_ticket_category.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    location.reload();
                } else {
                    alert(res.message);
                    btn.prop('disabled', false).text('Add');
                }
            },
            error: function() {
                alert('An error occurred.');
                btn.prop('disabled', false).text('Add');
            }
        });
    });

    // Handle Attachments Modal
    $(document).on('click', '.view-attachments-btn', function() {
        var attachments = $(this).data('attachments');
        var html = '';

        if (attachments && attachments.length > 0) {
            attachments.forEach(function(att) {
                var href = resolveAssetPath(att.file_path);
                html += `
                <a href="${href}" class="card border border-slate-200 shadow-sm text-decoration-none transition-all hover-shadow view-file-btn" style="border-radius: 8px;">
                    <div class="card-body p-3 d-flex align-items-center">
                        <div class="bg-primary bg-opacity-10 text-primary rounded d-flex justify-content-center align-items-center me-3" style="width: 32px; height: 32px;">
                            <i class="bi bi-file-earmark-text"></i>
                        </div>
                        <div class="text-slate-700 fw-medium text-truncate" style="font-size: 12px; max-width: 150px;">
                            ${att.file_name}
                        </div>
                        <i class="bi bi-eye ms-auto text-primary" style="font-size: 12px;"></i>
                    </div>
                </a>
                `;
            });
        }

        $('#attachmentsModalList').html(html);
        var modal = new bootstrap.Modal(document.getElementById('viewAttachmentsModal'));
        modal.show();
    });

    // Handle File Preview
    $(document).on('click', '.view-file-btn', function(e) {
        e.preventDefault();
        var url = $(this).attr('href');
        var isImage = url.match(/\.(jpeg|jpg|gif|png|webp)$/i) != null;

        if (isImage) {
            $('#previewIframe').hide().attr('src', '');
            $('#previewImage').attr('src', url).show();
        } else {
            $('#previewImage').hide().attr('src', '');
            $('#previewIframe').attr('src', url).show();
        }

        var attachmentsModal = bootstrap.Modal.getInstance(document.getElementById('viewAttachmentsModal'));
        if (attachmentsModal) {
            attachmentsModal.hide();
        }

        var previewModal = new bootstrap.Modal(document.getElementById('previewModal'));
        previewModal.show();
    });

    // Live Creator (15m) & Technician (1h) SLA Overtime Ticker
    var slaPageLoadMs = Date.now();
    function formatCompactDuration(seconds) {
        seconds = Math.max(0, Math.floor(seconds));
        if (seconds < 60) return seconds + 's';
        var days = Math.floor(seconds / 86400);
        var hours = Math.floor((seconds % 86400) / 3600);
        var mins = Math.floor((seconds % 3600) / 60);
        var secs = seconds % 60;
        var parts = [];
        if (days > 0) parts.push(days + 'd');
        if (hours > 0) parts.push(hours + 'h');
        if (mins > 0) parts.push(mins + 'm');
        if (days === 0 && hours === 0 && mins < 5 && secs > 0) parts.push(secs + 's');
        return parts.join(' ');
    }

    function refreshLiveSlaBadges() {
        var deltaSec = Math.max(0, Math.floor((Date.now() - slaPageLoadMs) / 1000));
        $('.sla-live-badge[data-sla-live="1"]').each(function() {
            var $el = $(this);
            var role = $el.data('sla-role');
            var elapsed = parseInt($el.attr('data-elapsed-load') || '0', 10) + deltaSec;
            var threshold = parseInt($el.attr('data-threshold') || '0', 10);
            var overtime = Math.max(0, elapsed - threshold);
            var $icon = $el.find('i.bi').first();
            var $txt = $el.find('.sla-text');

            if (overtime > 0) {
                $el.removeClass('bg-warning bg-info bg-opacity-10 text-warning text-primary border border-warning-subtle border-info-subtle')
                   .addClass('bg-danger text-white shadow-sm');
                $icon.attr('class', 'bi bi-exclamation-triangle-fill me-1');
                $txt.text((role === 'assign' ? 'Assign OT +' : 'OVERTIME +') + formatCompactDuration(overtime));
            } else if (role === 'assign') {
                $txt.text('Assign: ' + formatCompactDuration(elapsed) + ' / 15m');
            } else {
                $txt.text(formatCompactDuration(elapsed) + ' / 1h');
            }
        });
    }

    refreshLiveSlaBadges();
    setInterval(refreshLiveSlaBadges, 1000);
    $('#dataTable').on('draw.dt', refreshLiveSlaBadges);

    // Status & Priority Card + Dropdown Filtering
    var currentTicketView = <?= json_encode($view) ?>;
    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (!settings || !settings.nTable || settings.nTable.id !== 'dataTable') {
            return true;
        }
        var rowNode = settings.aoData[dataIndex] ? settings.aoData[dataIndex].nTr : null;
        if (!rowNode) return true;

        var wantedStatus = $('#filterTicketStatus').val() || '';
        var wantedPriority = $('#filterTicketPriority').val() || '';
        var rowStatus = rowNode.getAttribute('data-status') || '';
        var rowPriority = rowNode.getAttribute('data-priority') || '';

        if (wantedStatus && rowStatus !== wantedStatus) return false;
        if (wantedPriority && rowPriority !== wantedPriority) return false;
        return true;
    });

    function syncTicketFilterState() {
        var st = $('#filterTicketStatus').val() || '';
        var pr = $('#filterTicketPriority').val() || '';

        $('.ticket-filter-card').removeClass('ticket-card-active');
        if (st) {
            $('.ticket-filter-status-card[data-filter-status="' + st + '"]').addClass('ticket-card-active');
        }
        if (pr) {
            $('.ticket-filter-priority-card[data-filter-priority="' + pr + '"]').addClass('ticket-card-active');
        }
        if (st || pr) {
            $('#btnResetTicketFilters').show();
        } else {
            $('#btnResetTicketFilters').hide();
        }

        if ($.fn.DataTable.isDataTable('#dataTable')) {
            $('#dataTable').DataTable().draw();
        }
    }

    $('#filterTicketStatus, #filterTicketPriority').on('change', syncTicketFilterState);

    $('.ticket-filter-status-card').on('click', function() {
        var val = $(this).data('filter-status');
        if (val === 'Completed' && currentTicketView !== 'completed') {
            window.location.href = 'support_tickets.php?view=completed';
            return;
        }
        var $sel = $('#filterTicketStatus');
        $sel.val($sel.val() === val ? '' : val);
        syncTicketFilterState();
    });

    $('.ticket-filter-priority-card').on('click', function() {
        var val = $(this).data('filter-priority');
        var $sel = $('#filterTicketPriority');
        $sel.val($sel.val() === val ? '' : val);
        syncTicketFilterState();
    });

    $('[data-filter-reset="1"], #btnResetTicketFilters').on('click', function() {
        $('#filterTicketStatus').val('');
        $('#filterTicketPriority').val('');
        $('#searchTicket').val('').trigger('keyup');
        syncTicketFilterState();
    });

});
</script>
<?php include $base_path . 'includes/ticket_customer_info_modal.php'; ?>
</body>
</html>
