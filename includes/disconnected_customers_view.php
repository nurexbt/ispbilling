<?php
if (!function_exists('is_owner_portal_user') || !is_owner_portal_user()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied: Only Portal Owner is permitted to view Disconnected Customers.</div></div>';
    return;
}

$disc_ajax_base = isset($base_path) ? $base_path : '';
$disc_rows = [];
$total_disc = 0;
$month_disc = 0;
$total_disc_due = 0.0;

$stat_res = @$conn->query("SELECT
        COUNT(*) AS total_disc,
        SUM(CASE WHEN MONTH(disconnected_at) = MONTH(CURDATE()) AND YEAR(disconnected_at) = YEAR(CURDATE()) THEN 1 ELSE 0 END) AS month_disc,
        SUM(GREATEST(0, COALESCE(previous_due, 0) - COALESCE(advance_payment, 0))) AS total_due
    FROM disconnected_customer_tbl");
if ($stat_res && ($sr = $stat_res->fetch_assoc())) {
    $total_disc = intval($sr['total_disc'] ?? 0);
    $month_disc = intval($sr['month_disc'] ?? 0);
    $total_disc_due = floatval($sr['total_due'] ?? 0);
}

$list_res = @$conn->query("SELECT * FROM disconnected_customer_tbl ORDER BY disconnected_at DESC, id DESC");
if ($list_res) {
    while ($r = $list_res->fetch_assoc()) {
        $disc_rows[] = $r;
    }
}
?>

<div class="container-fluid pt-2">
    <!-- Top Summary Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #dc2626 !important; border-radius: 12px; background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-person-dash-fill fs-5 text-danger"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Total Disconnected</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #b91c1c; line-height: 1;"><?= number_format($total_disc) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #f59e0b !important; border-radius: 12px; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-calendar2-minus fs-5 text-warning"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">This Month</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #b45309; line-height: 1;"><?= number_format($month_disc) ?></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #64748b !important; border-radius: 12px; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-cash-stack fs-5 text-slate-600"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Due Balance Snapshot</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #334155; line-height: 1;">৳<?= number_format($total_disc_due, 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Disconnected Table Card -->
    <div class="dashboard-card p-0 border-0 shadow-sm">
        <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-bottom border-slate-100 gap-2">
            <div class="d-flex align-items-center gap-2">
                <input type="text" id="searchDisconnected" class="toolbar-input" placeholder="Search disconnected customers...">
            </div>
            <div class="d-flex gap-2">
                <a href="customer.php?stat_filter=today-inactive" class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" style="font-size: 12px; font-weight: 500; color: #be123c;">
                    <i class="bi bi-calendar-x"></i> Today Inactive
                </a>
                <a href="customer.php" class="btn btn-sm btn-primary shadow-sm d-flex align-items-center gap-1" style="font-size: 12px; font-weight: 500;">
                    <i class="bi bi-people"></i> Active Customers
                </a>
            </div>
        </div>

        <div class="p-0 table-responsive">
            <table id="disconnectedTable" class="table align-middle mb-0" style="width:100%; border-collapse: collapse;">
                <thead style="background-color: #F8FAFC;">
                    <tr>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 65px;">Orig ID</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Client Details</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Contact</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Location</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Service</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Schedule &amp; Moved</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px;">Snapshot</th>
                        <th class="border-0 text-slate-500 text-center" style="font-size: 11px; width: 130px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disc_rows as $r):
                        $netBal = floatval($r['advance_payment'] ?? 0) - floatval($r['previous_due'] ?? 0);
                        $balCls = $netBal < 0 ? 'text-danger fw-bold' : ($netBal > 0 ? 'text-success fw-bold' : 'text-slate-500');
                    ?>
                    <tr>
                        <td>
                            <span class="badge bg-light text-slate-700 border border-slate-200 font-monospace" style="font-size: 11px;">#<?= intval($r['original_customer_id']) ?></span>
                        </td>
                        <td>
                            <div class="fw-semibold text-slate-900" style="font-size: 13px;"><?= htmlspecialchars($r['name']) ?></div>
                            <div class="text-slate-500" style="font-size: 11px;">
                                <span class="fw-semibold">User:</span> <?= htmlspecialchars($r['username'] ?? '-') ?>
                                <?php if (!empty($r['onu_sn'])): ?>
                                    <span class="ms-1">&bull; ONU: <?= htmlspecialchars($r['onu_sn']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($r['onu_returned'])): ?>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 mt-1 me-1" style="font-size: 9.5px;">
                                <i class="bi bi-arrow-return-left me-1"></i>ONU Returned (<?= htmlspecialchars($r['onu_return_reason'] ?: 'Store') ?>)
                            </span>
                            <?php elseif (!empty($r['onu_sn'])): ?>
                            <span class="badge bg-light text-slate-600 border border-slate-200 mt-1 me-1" style="font-size: 9.5px;">Own ONU</span>
                            <?php endif; ?>
                            <?php if (!empty($r['fiber_returned'])): ?>
                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 mt-1" style="font-size: 9.5px;">
                                <i class="bi bi-bezier2 me-1"></i>Fiber Returned
                            </span>
                            <?php endif; ?>
                            <?php if (!empty($r['disconnect_note'])): ?>
                            <div class="text-danger mt-1" style="font-size: 10.5px;"><i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars($r['disconnect_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="text-slate-700" style="font-size: 12px;"><i class="bi bi-telephone text-slate-400 me-1"></i><?= htmlspecialchars($r['phone'] ?? '-') ?></div>
                            <?php if (!empty($r['nid_no'])): ?>
                            <div class="text-slate-500" style="font-size: 10.5px;">NID: <?= htmlspecialchars($r['nid_no']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="text-slate-700 fw-medium" style="font-size: 12px;">
                                <?= htmlspecialchars($r['area_name'] ?? '-') ?>
                                <?= !empty($r['subarea_name']) ? (' &rsaquo; ' . htmlspecialchars($r['subarea_name'])) : '' ?>
                            </div>
                            <div class="text-slate-500 text-truncate" style="font-size: 11px; max-width: 180px;" title="<?= htmlspecialchars($r['address'] ?? '') ?>"><?= htmlspecialchars($r['address'] ?? '') ?></div>
                        </td>
                        <td>
                            <div class="text-slate-700" style="font-size: 12px;"><span class="fw-semibold">Router:</span> <?= htmlspecialchars($r['router_name'] ?? 'N/A') ?></div>
                            <div class="text-slate-500" style="font-size: 11px;"><?= htmlspecialchars($r['package_name'] ?? 'N/A') ?> - ৳<?= number_format(floatval($r['package_price'] ?? 0), 2) ?></div>
                        </td>
                        <td>
                            <div class="text-slate-700" style="font-size: 11px;"><span class="fw-semibold">Set Inactive:</span> <?= !empty($r['inactive_date']) ? date('d M Y', strtotime($r['inactive_date'])) : '-' ?></div>
                            <?php if (!empty($r['inactive_effective_date'])): ?>
                            <div class="text-danger" style="font-size: 11px;"><span class="fw-semibold">Eff. Move:</span> <?= date('d M Y', strtotime($r['inactive_effective_date'])) ?></div>
                            <?php endif; ?>
                            <div class="text-slate-500 mt-0.5" style="font-size: 11px;"><span class="fw-semibold">Moved:</span> <?= !empty($r['disconnected_at']) ? date('d M Y, h:i A', strtotime($r['disconnected_at'])) : '-' ?></div>
                            <div class="text-slate-400 mt-0.5" style="font-size: 10px;">By: <?= htmlspecialchars($r['disconnected_by'] ?? 'Owner') ?></div>
                        </td>
                        <td>
                            <div class="<?= $balCls ?>" style="font-size: 12px;">Bal: <?= ($netBal >= 0 ? '+' : '') ?>৳<?= number_format($netBal, 2) ?></div>
                            <div class="text-slate-500" style="font-size: 10.5px;">Paid Total: ৳<?= number_format(floatval($r['total_paid'] ?? 0), 2) ?></div>
                        </td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center gap-1">
                                <button type="button" class="btn btn-sm btn-outline-success restore-disconnected-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>" title="Restore customer back to active table" style="font-size: 11px;">
                                    <i class="bi bi-arrow-counterclockwise"></i> Restore
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger delete-disconnected-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>" title="Delete record permanently" style="font-size: 11px;">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxBase = <?= json_encode($disc_ajax_base) ?>;
    var discTable = $('#disconnectedTable').DataTable({
        ordering: false,
        pageLength: 15
    });

    $('#searchDisconnected').on('input', function() {
        discTable.search(this.value).draw();
    });

    $(document).on('click', '.restore-disconnected-btn', function() {
        var id = $(this).data('id');
        var name = $(this).data('name') || '';
        Swal.fire({
            title: 'Restore Customer?',
            text: 'Restore "' + name + '" back to the active customer table? (PPPoE stays Disabled until manually enabled)',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, Restore',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then(function(res) {
            if (!res.isConfirmed) return;
            $.ajax({
                url: ajaxBase + 'ajax/restore_disconnected_customer.php',
                type: 'POST',
                data: { id: id },
                dataType: 'json',
                success: function(r) {
                    if (r && r.status === 'success') {
                        showToast('success', r.message);
                        setTimeout(function() { location.reload(); }, 600);
                    } else {
                        Swal.fire('Error', (r && r.message) || 'Restore failed.', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Network error while restoring customer.', 'error');
                }
            });
        });
    });

    $(document).on('click', '.delete-disconnected-btn', function() {
        var id = $(this).data('id');
        var name = $(this).data('name') || '';
        Swal.fire({
            title: 'Permanently Delete Record?',
            text: 'Remove archived record for "' + name + '" permanently from disconnected customer table?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete Forever',
            confirmButtonColor: '#dc2626',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then(function(res) {
            if (!res.isConfirmed) return;
            $.ajax({
                url: ajaxBase + 'ajax/delete_disconnected_customer.php',
                type: 'POST',
                data: { id: id },
                dataType: 'json',
                success: function(r) {
                    if (r && r.status === 'success') {
                        showToast('success', r.message);
                        setTimeout(function() { location.reload(); }, 600);
                    } else {
                        Swal.fire('Error', (r && r.message) || 'Delete failed.', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Network error while deleting record.', 'error');
                }
            });
        });
    });
});
</script>
