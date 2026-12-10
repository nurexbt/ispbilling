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
                        <th class="border-0 text-slate-500 text-center" style="font-size: 11px; width: 195px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disc_rows as $r):
                        $netBal = floatval($r['advance_payment'] ?? 0) - floatval($r['previous_due'] ?? 0);
                        $balCls = $netBal < 0 ? 'text-danger fw-bold' : ($netBal > 0 ? 'text-success fw-bold' : 'text-slate-500');
                        $histData = [
                            'orig_id'                 => intval($r['original_customer_id']),
                            'name'                    => (string)($r['name'] ?? '-'),
                            'username'                => (string)($r['username'] ?? '-'),
                            'connection_date'         => !empty($r['connection_date']) ? date('d M Y', strtotime($r['connection_date'])) : (!empty($r['original_created_at']) ? date('d M Y', strtotime($r['original_created_at'])) : 'N/A'),
                            'inactive_date'           => !empty($r['inactive_date']) ? date('d M Y', strtotime($r['inactive_date'])) : 'N/A',
                            'inactive_assigned_by'    => !empty($r['inactive_assigned_by']) ? (string)$r['inactive_assigned_by'] : 'Not Recorded',
                            'inactive_effective_date' => !empty($r['inactive_effective_date']) ? date('d M Y', strtotime($r['inactive_effective_date'])) : 'Not Set',
                            'move_date'               => !empty($r['disconnected_at']) ? date('d M Y, h:i A', strtotime($r['disconnected_at'])) : 'N/A',
                            'moved_by'                => !empty($r['disconnected_by']) ? (string)$r['disconnected_by'] : 'Owner',
                            'onu_sn'                  => (string)($r['onu_sn'] ?? ''),
                            'onu_returned'            => !empty($r['onu_returned']) ? 1 : 0,
                            'onu_return_reason'       => (string)($r['onu_return_reason'] ?? ''),
                            'fiber_returned'          => !empty($r['fiber_returned']) ? 1 : 0,
                            'disconnect_note'         => (string)($r['disconnect_note'] ?? '')
                        ];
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
                                <button type="button" class="btn btn-sm btn-outline-primary view-disconnected-history-btn" data-history="<?= htmlspecialchars(json_encode($histData, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>" title="View disconnection timeline &amp; return history" style="font-size: 11px;">
                                    <i class="bi bi-clock-history"></i> History
                                </button>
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

<!-- Disconnected History Modal -->
<div class="modal fade" id="disconnectedHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-0 pb-2 pt-3 px-4" style="background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center rounded-3 text-primary bg-white shadow-sm" style="width: 36px; height: 36px;">
                        <i class="bi bi-clock-history fs-5"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-slate-900 mb-0" style="font-size: 14.5px;">Disconnection History</h6>
                        <div class="text-slate-500" style="font-size: 11.5px;">
                            <span id="dhClientName" class="fw-semibold text-slate-700">-</span>
                            <span class="mx-1">&bull;</span>
                            <span id="dhClientUsername" class="font-monospace text-primary">-</span>
                            <span class="mx-1">&bull;</span>
                            <span id="dhOrigId" class="font-monospace">#0</span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size: 11px;"></button>
            </div>
            <div class="modal-body px-4 py-3" style="background: #ffffff;">
                <!-- Lifecycle Timeline -->
                <div class="d-flex flex-column gap-2 mb-3">
                    <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-circle p-2 bg-primary bg-opacity-10 text-primary"><i class="bi bi-plug"></i></span>
                            <div>
                                <div class="text-slate-500 fw-semibold" style="font-size: 10.5px; text-transform: uppercase;">Connection Date</div>
                                <div id="dhConnDate" class="fw-bold text-slate-800" style="font-size: 12.5px;">-</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="background: #fffbeb; border-color: #fde68a !important;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-circle p-2 bg-warning bg-opacity-25 text-warning-emphasis"><i class="bi bi-pause-circle"></i></span>
                            <div>
                                <div class="text-slate-500 fw-semibold" style="font-size: 10.5px; text-transform: uppercase;">Inactive Assigned Date</div>
                                <div id="dhInactiveDate" class="fw-bold text-slate-800" style="font-size: 12.5px;">-</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="text-slate-400" style="font-size: 10px;">Assigned By</div>
                            <span id="dhInactiveBy" class="badge bg-white text-slate-700 border border-warning-subtle" style="font-size: 11px;">-</span>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="background: #fff1f2; border-color: #fecdd3 !important;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-circle p-2 bg-danger bg-opacity-10 text-danger"><i class="bi bi-calendar-event"></i></span>
                            <div>
                                <div class="text-slate-500 fw-semibold" style="font-size: 10.5px; text-transform: uppercase;">Effective Move Date</div>
                                <div id="dhEffectiveDate" class="fw-bold text-danger" style="font-size: 12.5px;">-</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border" style="background: #fef2f2; border-color: #fecaca !important;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-circle p-2 bg-danger text-white"><i class="bi bi-box-arrow-right"></i></span>
                            <div>
                                <div class="text-slate-500 fw-semibold" style="font-size: 10.5px; text-transform: uppercase;">Move Date</div>
                                <div id="dhMoveDate" class="fw-bold text-slate-900" style="font-size: 12.5px;">-</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="text-slate-400" style="font-size: 10px;">Moved By</div>
                            <span id="dhMovedBy" class="badge bg-white text-danger border border-danger-subtle" style="font-size: 11px;">-</span>
                        </div>
                    </div>
                </div>

                <!-- Return Status Cards -->
                <div class="row g-2">
                    <div class="col-6">
                        <div class="p-2 rounded-3 border h-100" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                            <div class="text-slate-500 fw-semibold mb-1" style="font-size: 10.5px; text-transform: uppercase;">
                                <i class="bi bi-router me-1"></i>ONU Return Status
                            </div>
                            <div id="dhOnuBadgeWrap" class="mb-1"></div>
                            <div id="dhOnuMeta" class="text-slate-600" style="font-size: 11px;">-</div>
                            <div class="text-slate-400 mt-1" style="font-size: 10.5px;">
                                By: <span id="dhOnuBy" class="fw-semibold text-slate-700">-</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded-3 border h-100" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                            <div class="text-slate-500 fw-semibold mb-1" style="font-size: 10.5px; text-transform: uppercase;">
                                <i class="bi bi-bezier2 me-1"></i>Fiber Return Status
                            </div>
                            <div id="dhFiberBadgeWrap" class="mb-1"></div>
                            <div id="dhFiberMeta" class="text-slate-600" style="font-size: 11px;">-</div>
                            <div class="text-slate-400 mt-1" style="font-size: 10.5px;">
                                By: <span id="dhFiberBy" class="fw-semibold text-slate-700">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="dhNoteWrap" class="mt-2 p-2 rounded-3 border d-none" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                    <div class="text-slate-500 fw-semibold" style="font-size: 10px; text-transform: uppercase;">Disconnect Note</div>
                    <div id="dhNoteText" class="text-slate-700" style="font-size: 11.5px;"></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 pb-3 px-4">
                <button type="button" class="btn btn-sm btn-light border px-3" data-bs-dismiss="modal" style="font-size: 12px;">Close</button>
            </div>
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

    $(document).on('click', '.view-disconnected-history-btn', function() {
        var h = $(this).data('history') || {};
        $('#dhClientName').text(h.name || '-');
        $('#dhClientUsername').text(h.username || '-');
        $('#dhOrigId').text('#' + (h.orig_id || 0));
        $('#dhConnDate').text(h.connection_date || 'N/A');
        $('#dhInactiveDate').text(h.inactive_date || 'N/A');
        $('#dhInactiveBy').text(h.inactive_assigned_by || 'Not Recorded');
        $('#dhEffectiveDate').text(h.inactive_effective_date || 'Not Set');
        $('#dhMoveDate').text(h.move_date || 'N/A');
        var movedBy = h.moved_by || 'Owner';
        $('#dhMovedBy').text(movedBy);
        $('#dhOnuBy').text(movedBy);
        $('#dhFiberBy').text(movedBy);

        var onuBadge = '';
        var onuMeta = '';
        if (Number(h.onu_returned) === 1) {
            onuBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-check-circle-fill me-1"></i>Returned</span>';
            onuMeta = 'Reason: ' + (h.onu_return_reason ? $('<div>').text(h.onu_return_reason).html() : 'Store') + (h.onu_sn ? (' &bull; SN: ' + $('<div>').text(h.onu_sn).html()) : '');
        } else if (h.onu_sn) {
            onuBadge = '<span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-x-circle me-1"></i>Not Returned</span>';
            onuMeta = 'Customer Own / Retained &bull; SN: ' + $('<div>').text(h.onu_sn).html();
        } else {
            onuBadge = '<span class="badge bg-light text-slate-600 border border-slate-200" style="font-size: 10.5px;">Not Applicable</span>';
            onuMeta = 'No store ONU assigned';
        }
        $('#dhOnuBadgeWrap').html(onuBadge);
        $('#dhOnuMeta').html(onuMeta);

        if (Number(h.fiber_returned) === 1) {
            $('#dhFiberBadgeWrap').html('<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-check-circle-fill me-1"></i>Returned</span>');
            $('#dhFiberMeta').text('Drop fiber collected & logged');
        } else {
            $('#dhFiberBadgeWrap').html('<span class="badge bg-light text-slate-600 border border-slate-200" style="font-size: 10.5px;"><i class="bi bi-dash-circle me-1"></i>Not Returned</span>');
            $('#dhFiberMeta').text('Fiber not marked as returned');
        }

        if (h.disconnect_note) {
            $('#dhNoteText').text(h.disconnect_note);
            $('#dhNoteWrap').removeClass('d-none');
        } else {
            $('#dhNoteWrap').addClass('d-none');
        }

        var modalEl = document.getElementById('disconnectedHistoryModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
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
