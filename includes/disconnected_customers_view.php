<?php
$canViewDisconnected = function_exists('can_access_disconnected_customers')
    ? can_access_disconnected_customers()
    : (function_exists('is_owner_portal_user') && is_owner_portal_user());
if (!$canViewDisconnected) {
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied: You are not permitted to view Disconnected Customers.</div></div>';
    return;
}

$disc_ajax_base = isset($base_path) ? $base_path : '';
$disc_rows = [];
$total_disc = 0;
$month_disc = 0;
$total_disc_due = 0.0;
$onu_pending_count = 0;
$fiber_pending_count = 0;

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

$list_res = @$conn->query("SELECT d.*,
        CASE WHEN d.onu_sn IS NOT NULL AND d.onu_sn != '' AND LOWER(d.onu_sn) NOT LIKE 'customer-%'
             AND EXISTS(SELECT 1 FROM store_tbl st WHERE st.barcode_id = d.onu_sn)
             THEN 1 ELSE 0 END AS is_store_onu
    FROM disconnected_customer_tbl d
    ORDER BY d.disconnected_at DESC, d.id DESC");
if ($list_res) {
    while ($r = $list_res->fetch_assoc()) {
        if (empty($r['onu_returned'])) {
            $onu_pending_count++;
        }
        if (empty($r['fiber_returned'])) {
            $fiber_pending_count++;
        }
        $disc_rows[] = $r;
    }
}
?>

<style>
.disc-filter-card {
    cursor: pointer;
    transition: transform 0.16s ease, box-shadow 0.16s ease, outline-color 0.16s ease;
}
.disc-filter-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 22px -8px rgba(15, 23, 42, 0.16) !important;
}
.disc-filter-card.active-filter {
    outline: 2px solid #2563eb;
    outline-offset: -2px;
    box-shadow: 0 8px 20px -6px rgba(37, 99, 235, 0.28) !important;
}
</style>

<div class="container-fluid pt-2">
    <!-- Top Summary Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card disc-filter-card p-3 d-flex align-items-center border-0 shadow-sm h-100 active-filter" data-filter-card="" title="Show all disconnected customers" style="border-left: 4px solid #dc2626 !important; border-radius: 12px; background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-person-dash-fill fs-5 text-danger"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Total Disconnected</div>
                    <div class="fw-bold text-truncate" style="font-size: 21px; color: #b91c1c; line-height: 1;"><?= number_format($total_disc) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #f59e0b !important; border-radius: 12px; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-calendar2-minus fs-5 text-warning"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">This Month</div>
                    <div class="fw-bold text-truncate" style="font-size: 21px; color: #b45309; line-height: 1;"><?= number_format($month_disc) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card disc-filter-card p-3 d-flex align-items-center border-0 shadow-sm h-100" data-filter-card="onu_pending" title="Click to filter ONU Return Pending records" style="border-left: 4px solid #ea580c !important; border-radius: 12px; background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-router fs-5" style="color: #ea580c;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">ONU Return Pending</div>
                    <div class="d-flex align-items-baseline gap-2">
                        <span class="fw-bold text-truncate" style="font-size: 21px; color: #c2410c; line-height: 1;"><?= number_format($onu_pending_count) ?></span>
                        <span class="text-slate-500" style="font-size: 10px;">Click to filter</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-xl">
            <div class="dashboard-card disc-filter-card p-3 d-flex align-items-center border-0 shadow-sm h-100" data-filter-card="fiber_pending" title="Click to filter Fiber Return Pending records" style="border-left: 4px solid #2563eb !important; border-radius: 12px; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-bezier2 fs-5 text-primary"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Fiber Return Pending</div>
                    <div class="d-flex align-items-baseline gap-2">
                        <span class="fw-bold text-truncate" style="font-size: 21px; color: #1d4ed8; line-height: 1;"><?= number_format($fiber_pending_count) ?></span>
                        <span class="text-slate-500" style="font-size: 10px;">Click to filter</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #64748b !important; border-radius: 12px; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-cash-stack fs-5 text-slate-600"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">Due Balance Snapshot</div>
                    <div class="fw-bold text-truncate" style="font-size: 21px; color: #334155; line-height: 1;">৳<?= number_format($total_disc_due, 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Disconnected Table Card -->
    <div class="dashboard-card p-0 border-0 shadow-sm mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-bottom border-slate-100 gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" id="searchDisconnected" class="toolbar-input" placeholder="Search disconnected customers...">
                <select id="filterReturnStatus" class="form-select form-select-sm border-slate-200 shadow-none" style="width: auto; min-width: 170px; font-size: 12px; border-radius: 8px;">
                    <option value="">All Return Status</option>
                    <option value="onu_pending">ONU Return Pending</option>
                    <option value="fiber_pending">Fiber Return Pending</option>
                    <option value="all_returned">ONU &amp; Fiber Returned</option>
                </select>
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

        <div class="p-0 customer-table-scroll">
            <table id="disconnectedTable" class="table align-middle mb-0" style="width:100%; border-collapse: collapse;">
                <thead style="background-color: #F8FAFC;">
                    <tr>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 72px;">Orig ID</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 16%;">Client Details</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 10%;">Contact</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 11%;">Location</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 13%;">Service</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 13%;">Schedule &amp; Moved</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 16%;">Return Status</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 10%;">Snapshot</th>
                        <th class="border-0 text-slate-500 text-center" style="font-size: 11px; width: 70px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disc_rows as $r):
                        $netBal = floatval($r['advance_payment'] ?? 0) - floatval($r['previous_due'] ?? 0);
                        $balCls = $netBal < 0 ? 'text-danger fw-bold' : ($netBal > 0 ? 'text-success fw-bold' : 'text-slate-500');
                        $onuReturned = !empty($r['onu_returned']);
                        $fiberReturned = !empty($r['fiber_returned']);
                        $isStoreOnu = !empty($r['is_store_onu']);
                        $onuReturnedBy = !empty($r['onu_returned_by']) ? (string)$r['onu_returned_by'] : (!empty($r['disconnected_by']) ? (string)$r['disconnected_by'] : 'Owner');
                        $fiberReturnedBy = !empty($r['fiber_returned_by']) ? (string)$r['fiber_returned_by'] : (!empty($r['disconnected_by']) ? (string)$r['disconnected_by'] : 'Owner');
                        $onuReturnedAt = !empty($r['onu_returned_at']) ? date('d M Y, h:i A', strtotime($r['onu_returned_at'])) : '';
                        $fiberReturnedAt = !empty($r['fiber_returned_at']) ? date('d M Y, h:i A', strtotime($r['fiber_returned_at'])) : '';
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
                            'is_store_onu'            => $isStoreOnu ? 1 : 0,
                            'onu_returned'            => $onuReturned ? 1 : 0,
                            'onu_return_reason'       => (string)($r['onu_return_reason'] ?? ''),
                            'onu_returned_by'         => $onuReturned ? $onuReturnedBy : '',
                            'onu_returned_at'         => $onuReturnedAt,
                            'fiber_returned'          => $fiberReturned ? 1 : 0,
                            'fiber_returned_by'       => $fiberReturned ? $fiberReturnedBy : '',
                            'fiber_returned_at'       => $fiberReturnedAt,
                            'disconnect_note'         => (string)($r['disconnect_note'] ?? '')
                        ];
                    ?>
                    <tr data-onu-pending="<?= !$onuReturned ? '1' : '0' ?>" data-fiber-pending="<?= !$fiberReturned ? '1' : '0' ?>" data-onu-returned="<?= $onuReturned ? '1' : '0' ?>" data-fiber-returned="<?= $fiberReturned ? '1' : '0' ?>">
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
                            <div class="d-flex flex-column gap-1">
                                <!-- ONU Return Status -->
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    <?php if ($onuReturned): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 10px;" title="<?= htmlspecialchars(($r['onu_return_reason'] ?: 'Store') . ($onuReturnedAt ? ' • ' . $onuReturnedAt : '')) ?>">
                                            <i class="bi bi-check-circle-fill me-1"></i>ONU Returned<?= !empty($r['onu_return_reason']) ? ' (' . htmlspecialchars($r['onu_return_reason']) . ')' : '' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-50" style="font-size: 10px;">
                                            <i class="bi bi-hourglass-split me-1"></i>ONU: Pending
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <!-- Fiber Return Status -->
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    <?php if ($fiberReturned): ?>
                                        <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size: 10px;" title="<?= htmlspecialchars($fiberReturnedAt ? ('Returned ' . $fiberReturnedAt) : 'Returned') ?>">
                                            <i class="bi bi-check-circle-fill me-1"></i>Fiber Returned
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size: 10px;">
                                            <i class="bi bi-hourglass-split me-1"></i>Fiber: Pending
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="<?= $balCls ?>" style="font-size: 12px;">Bal: <?= ($netBal >= 0 ? '+' : '') ?>৳<?= number_format($netBal, 2) ?></div>
                            <div class="text-slate-500" style="font-size: 10.5px;">Paid Total: ৳<?= number_format(floatval($r['total_paid'] ?? 0), 2) ?></div>
                        </td>
                        <td class="text-center">
                            <div class="dropdown d-inline-block">
                                <button type="button" class="btn btn-sm customer-action-btn shadow-sm" data-bs-toggle="dropdown" aria-expanded="false" title="Actions">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end customer-action-dropdown shadow-lg border-0 text-start">
                                    <li>
                                        <button type="button" class="dropdown-item cust-act-item act-ledger view-disconnected-history-btn" data-history="<?= htmlspecialchars(json_encode($histData, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
                                            <span class="cust-act-ico"><i class="bi bi-clock-history"></i></span>
                                            <span>History</span>
                                        </button>
                                    </li>
                                    <?php if (!$onuReturned): ?>
                                    <li>
                                        <button type="button" class="dropdown-item cust-act-item act-ticket return-disc-onu-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>" data-sn="<?= htmlspecialchars($r['onu_sn'] ?? '', ENT_QUOTES) ?>" data-is-store="<?= $isStoreOnu ? '1' : '0' ?>">
                                            <span class="cust-act-ico"><i class="bi bi-arrow-return-left"></i></span>
                                            <span>Return ONU</span>
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                    <?php if (!$fiberReturned): ?>
                                    <li>
                                        <button type="button" class="dropdown-item cust-act-item act-sms return-disc-fiber-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>">
                                            <span class="cust-act-ico"><i class="bi bi-bezier2"></i></span>
                                            <span>Return Fiber</span>
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                    <li>
                                        <button type="button" class="dropdown-item cust-act-item act-update restore-disconnected-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>">
                                            <span class="cust-act-ico"><i class="bi bi-arrow-counterclockwise"></i></span>
                                            <span>Restore</span>
                                        </button>
                                    </li>
                                    <?php if (function_exists('is_owner_portal_user') && is_owner_portal_user()): ?>
                                    <li>
                                        <button type="button" class="dropdown-item cust-act-item act-delete delete-disconnected-btn" data-id="<?= intval($r['id']) ?>" data-name="<?= htmlspecialchars($r['name'], ENT_QUOTES) ?>">
                                            <span class="cust-act-ico"><i class="bi bi-trash"></i></span>
                                            <span>Delete</span>
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                </ul>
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
    var discTable = null;

    $(function() {
        discTable = $('#disconnectedTable').DataTable({
            ordering: false,
            autoWidth: false,
            pageLength: 10,
            columnDefs: [
                { className: 'text-center', targets: [8] }
            ]
        });

        $('#searchDisconnected').on('keyup search input', function() {
            if (discTable) discTable.search(this.value).draw();
        });

        $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
            if (!settings.nTable || settings.nTable.id !== 'disconnectedTable') return true;
            var mode = $('#filterReturnStatus').val();
            if (!mode) return true;
            var rowNode = discTable ? discTable.row(dataIndex).node() : null;
            if (!rowNode) return true;
            var $tr = $(rowNode);
            if (mode === 'onu_pending') return String($tr.attr('data-onu-pending')) === '1';
            if (mode === 'fiber_pending') return String($tr.attr('data-fiber-pending')) === '1';
            if (mode === 'all_returned') return String($tr.attr('data-onu-returned')) === '1' && String($tr.attr('data-fiber-returned')) === '1';
            return true;
        });

        $('#filterReturnStatus').on('change', function() {
            syncReturnFilterCards($(this).val());
            if (discTable) discTable.draw();
        });
    });

    function syncReturnFilterCards(val) {
        $('.disc-filter-card').removeClass('active-filter');
        $('.disc-filter-card[data-filter-card="' + (val || '') + '"]').addClass('active-filter');
    }

    $(document).on('click', '.disc-filter-card', function() {
        var target = String($(this).attr('data-filter-card') || '');
        var cur = String($('#filterReturnStatus').val() || '');
        var next = (target !== '' && cur === target) ? '' : target;
        $('#filterReturnStatus').val(next).trigger('change');
        var tblEl = document.getElementById('disconnectedTable');
        if (tblEl && tblEl.scrollIntoView) {
            tblEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });

    $(document).on('click', '.return-disc-onu-btn', function() {
        var discId = $(this).data('id');
        var name = $(this).data('name') || '';
        var onuSn = String($(this).attr('data-sn') || '').trim();
        var isStoreOnu = String($(this).attr('data-is-store') || '0') === '1';

        var cleanCurrentSn = (onuSn && onuSn.toLowerCase().indexOf('customer-') !== 0) ? onuSn : '';
        var snSourceBadge = '';
        var snInputAttrs = '';
        var snValue = '';
        var snHelpText = '';

        if (isStoreOnu && onuSn) {
            snSourceBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size:10px;"><i class="bi bi-shop me-1"></i>Assigned from Store</span>';
            snInputAttrs = 'readonly';
            snValue = onuSn;
            snHelpText = 'Matched with Store Inventory. Submitting will send to Store for Manager Approval.';
        } else if (cleanCurrentSn !== '') {
            snSourceBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:10px;"><i class="bi bi-hdd-network me-1"></i>Current ONU SN (Not in Store)</span>';
            snValue = cleanCurrentSn;
            snHelpText = 'Not matched in Store yet. This current ONU SN will be queued in Store for Manager Approval.';
        } else {
            snSourceBadge = '<span class="badge bg-secondary-subtle text-secondary border" style="font-size:10px;"><i class="bi bi-pencil-square me-1"></i>No ONU SN Recorded</span>';
            snValue = '';
            snHelpText = 'Enter or scan the collected ONU SN below to queue it in Store for Manager Approval.';
        }

        var esc = function(s) { return $('<div>').text(s == null ? '' : String(s)).html(); };

        Swal.fire({
            title: '<span style="font-size:15px;">Return ONU</span>',
            html:
                '<div class="text-start" style="font-size:12.5px;">' +
                    '<div class="p-2 mb-2.5 rounded-3 border bg-light d-flex justify-content-between align-items-center flex-wrap gap-1">' +
                        '<div class="fw-semibold text-slate-800">' + esc(name) + '</div>' +
                        snSourceBadge +
                    '</div>' +
                    '<label class="form-label fw-semibold text-slate-700 mb-1.5" style="font-size:11.5px;">Select ONU Return Option <span class="text-danger">*</span></label>' +
                    '<div class="p-2 rounded-3 border bg-light mb-2.5">' +
                        '<div class="form-check mb-2">' +
                            '<input class="form-check-input" type="radio" name="swalDiscOnuMode" id="discOnuOptStore" value="return_to_store" checked style="cursor:pointer;">' +
                            '<label class="form-check-label fw-semibold text-success" for="discOnuOptStore" style="cursor:pointer;">' +
                                '<i class="bi bi-box-seam me-1"></i> Return ONU to Store (Manager Approval)' +
                            '</label>' +
                            '<div class="text-slate-500 ms-4" style="font-size:10.5px;">Sends ONU to Store as Needs Approval for Manager to add to Stock.</div>' +
                        '</div>' +
                        '<div class="form-check">' +
                            '<input class="form-check-input" type="radio" name="swalDiscOnuMode" id="discOnuOptOwn" value="customer_own" style="cursor:pointer;">' +
                            '<label class="form-check-label fw-semibold text-slate-700" for="discOnuOptOwn" style="cursor:pointer;">' +
                                '<i class="bi bi-person-check me-1"></i> Customer Own / Not Returned' +
                            '</label>' +
                            '<div class="text-slate-500 ms-4" style="font-size:10.5px;">ONU belongs to customer or was not collected back to Store.</div>' +
                        '</div>' +
                    '</div>' +
                    '<div id="swalDiscOnuSnWrap">' +
                        '<label class="form-label fw-semibold text-slate-700 mb-1" style="font-size:11.5px;">ONU Serial / Barcode <span class="text-danger">*</span></label>' +
                        '<input type="text" id="swalDiscOnuSnInput" class="form-control form-control-sm font-monospace shadow-none mb-1" value="' + esc(snValue) + '" placeholder="Enter / scan ONU SN..." ' + snInputAttrs + '>' +
                        '<div class="text-slate-500" style="font-size:10.5px;">' + esc(snHelpText) + '</div>' +
                    '</div>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-arrow-return-left me-1"></i>Confirm ONU Return',
            confirmButtonColor: '#d97706',
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            didOpen: function(popupEl) {
                $(popupEl).on('change', 'input[name="swalDiscOnuMode"]', function() {
                    if ($(this).val() === 'return_to_store') {
                        $(popupEl).find('#swalDiscOnuSnWrap').removeClass('d-none');
                    } else {
                        $(popupEl).find('#swalDiscOnuSnWrap').addClass('d-none');
                    }
                });
            },
            preConfirm: function() {
                var mode = $('input[name="swalDiscOnuMode"]:checked').val() || 'return_to_store';
                var sn = $.trim($('#swalDiscOnuSnInput').val() || '');
                if (mode === 'return_to_store' && !sn) {
                    Swal.showValidationMessage('Please enter an ONU SN / Barcode to return to Store.');
                    return false;
                }
                return {
                    mode: mode,
                    onu_sn: sn
                };
            }
        }).then(function(res) {
            if (!res.isConfirmed || !res.value) return;
            $.ajax({
                url: ajaxBase + 'ajax/disconnected_return.php',
                type: 'POST',
                data: {
                    id: discId,
                    return_type: 'onu',
                    onu_return_mode: res.value.mode,
                    onu_sn: res.value.onu_sn
                },
                dataType: 'json',
                success: function(r) {
                    if (r && r.status === 'success') {
                        showToast('success', r.message);
                        setTimeout(function() { location.reload(); }, 600);
                    } else {
                        Swal.fire('Error', (r && r.message) || 'ONU return failed.', 'error');
                    }
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Network error while returning ONU.';
                    Swal.fire('Error', msg, 'error');
                }
            });
        });
    });

    $(document).on('click', '.return-disc-fiber-btn', function() {
        var discId = $(this).data('id');
        var name = $(this).data('name') || '';

        Swal.fire({
            title: '<span style="font-size:15px;">Return Drop Fiber</span>',
            html:
                '<div class="text-start" style="font-size:12.5px;">' +
                    '<div class="p-2 mb-2 rounded-3 border bg-light">' +
                        '<div class="fw-semibold text-slate-800">' + $('<div>').text(name).html() + '</div>' +
                        '<div class="text-slate-500" style="font-size:11px;">Confirm that drop fiber cable was collected from customer premises.</div>' +
                    '</div>' +
                    '<label class="form-label fw-semibold text-slate-700 mb-1" style="font-size:11.5px;">Note <span class="text-slate-400 fw-normal">(Optional)</span></label>' +
                    '<input type="text" id="swalPostFiberNote" class="form-control form-control-sm shadow-none" placeholder="e.g. 120m drop cable collected...">' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-check2-circle me-1"></i>Confirm Fiber Return',
            confirmButtonColor: '#2563eb',
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            preConfirm: function() {
                return { note: $('#swalPostFiberNote').val() || '' };
            }
        }).then(function(res) {
            if (!res.isConfirmed || !res.value) return;
            $.ajax({
                url: ajaxBase + 'ajax/disconnected_return.php',
                type: 'POST',
                data: {
                    id: discId,
                    return_type: 'fiber',
                    note: res.value.note
                },
                dataType: 'json',
                success: function(r) {
                    if (r && r.status === 'success') {
                        showToast('success', r.message);
                        setTimeout(function() { location.reload(); }, 600);
                    } else {
                        Swal.fire('Error', (r && r.message) || 'Fiber return failed.', 'error');
                    }
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Network error while marking Fiber return.';
                    Swal.fire('Error', msg, 'error');
                }
            });
        });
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
        $('#dhOnuBy').text(Number(h.onu_returned) === 1 ? (h.onu_returned_by || movedBy) : 'Pending');
        $('#dhFiberBy').text(Number(h.fiber_returned) === 1 ? (h.fiber_returned_by || movedBy) : 'Pending');

        var onuBadge = '';
        var onuMeta = '';
        if (Number(h.onu_returned) === 1) {
            onuBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-check-circle-fill me-1"></i>Returned</span>';
            onuMeta = 'Reason: ' + (h.onu_return_reason ? $('<div>').text(h.onu_return_reason).html() : 'Store') + (h.onu_sn ? (' &bull; SN: ' + $('<div>').text(h.onu_sn).html()) : '') + (h.onu_returned_at ? ('<br><span class="text-slate-400">' + $('<div>').text(h.onu_returned_at).html() + '</span>') : '');
        } else if (Number(h.is_store_onu) === 1) {
            onuBadge = '<span class="badge bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-50" style="font-size: 10.5px;"><i class="bi bi-hourglass-split me-1"></i>Pending Return</span>';
            onuMeta = 'Store ONU awaiting return &bull; SN: ' + $('<div>').text(h.onu_sn).html();
        } else if (h.onu_sn) {
            onuBadge = '<span class="badge bg-light text-slate-600 border border-slate-200" style="font-size: 10.5px;"><i class="bi bi-hdd-network me-1"></i>Customer Own</span>';
            onuMeta = 'Customer Own / Retained &bull; SN: ' + $('<div>').text(h.onu_sn).html();
            $('#dhOnuBy').text('N/A');
        } else {
            onuBadge = '<span class="badge bg-light text-slate-600 border border-slate-200" style="font-size: 10.5px;">Not Applicable</span>';
            onuMeta = 'No store ONU assigned';
            $('#dhOnuBy').text('N/A');
        }
        $('#dhOnuBadgeWrap').html(onuBadge);
        $('#dhOnuMeta').html(onuMeta);

        if (Number(h.fiber_returned) === 1) {
            $('#dhFiberBadgeWrap').html('<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-check-circle-fill me-1"></i>Returned</span>');
            $('#dhFiberMeta').html('Drop fiber collected & logged' + (h.fiber_returned_at ? ('<br><span class="text-slate-400">' + $('<div>').text(h.fiber_returned_at).html() + '</span>') : ''));
        } else {
            $('#dhFiberBadgeWrap').html('<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size: 10.5px;"><i class="bi bi-hourglass-split me-1"></i>Pending Return</span>');
            $('#dhFiberMeta').text('Drop fiber not yet returned');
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
