<?php
if ((isset($_POST['is_manager']) && $_POST['is_manager'] == 1) || (isset($_POST['is_owner']) && $_POST['is_owner'] == 1)) {
    $is_manager = true;
    $is_owner = true;
}
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/collection_period_helper.php';


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method.";
    exit;
}

$processed_by = $_POST['processed_by'] ?? '';

if (empty($processed_by)) {
    echo "Processor name is required.";
    exit;
}

$is_manager_ledger = (isset($_POST['is_manager_ledger']) && $_POST['is_manager_ledger'] == 1);
if (!$is_manager_ledger) {
    // Check if processed_by has manager role
    $chk_stmt = $conn->prepare("SELECT pu.id FROM portal_user_tbl pu LEFT JOIN role_tbl r ON pu.role_id = r.id WHERE pu.username = ? AND (LOWER(r.role_name) LIKE '%manager%' OR r.permissions LIKE '%\"manager_full_access\":1%' OR r.permissions LIKE '%\"manager_full_access\":\"1\"%')");
    $chk_stmt->bind_param("s", $processed_by);
    $chk_stmt->execute();
    if ($chk_stmt->get_result()->num_rows > 0) {
        $is_manager_ledger = true;
    }
    $chk_stmt->close();
}

$period = resolve_collection_period($_POST, $conn);
$real_pay_sql = collection_real_payment_sql();
$ho_eff_expr  = collection_handover_effective_date_expr();

$date_records = [];
$total_collected = 0;
$total_from_collectors = 0;
$total_direct = 0;

if ($is_manager_ledger) {
    // 1. Collections received by manager from collectors (attributed strictly to collection month via for_date fallback)
    $ho_in_params = [$processed_by];
    $ho_in_types = "s";
    $ho_in_conds = array_merge(["received_by = ?"], build_period_date_sql($ho_eff_expr, $period, $ho_in_params, $ho_in_types, false, true));
    $stmt1 = $conn->prepare("SELECT {$ho_eff_expr} as c_date, SUM(amount) as total_amount FROM collector_handover_tbl WHERE " . implode(" AND ", $ho_in_conds) . " GROUP BY c_date");
    $stmt1->bind_param($ho_in_types, ...$ho_in_params);
    $stmt1->execute();
    $res1 = $stmt1->get_result();
    while ($r1 = $res1->fetch_assoc()) {
        $d = $r1['c_date'];
        if (!isset($date_records[$d])) {
            $date_records[$d] = [
                'date' => $d,
                'collected' => 0,
                'handover' => 0,
                'due' => 0,
                'from_collectors' => 0,
                'direct' => 0
            ];
        }
        $date_records[$d]['from_collectors'] += $r1['total_amount'];
        $date_records[$d]['collected'] += $r1['total_amount'];
        $date_records[$d]['due'] += $r1['total_amount'];
        $total_collected += $r1['total_amount'];
        $total_from_collectors += $r1['total_amount'];
    }
    $stmt1->close();

    // 2. Direct customer collections by manager (exclude 'Adjust' advance balance auto-adjustments)
    $dir_params = [$processed_by];
    $dir_types = "s";
    $dir_conds = array_merge(["processed_by = ?", $real_pay_sql], build_period_date_sql("payment_date", $period, $dir_params, $dir_types, false));
    $stmt2 = $conn->prepare("SELECT DATE(payment_date) as c_date, SUM(amount) as total_amount FROM payment_tbl WHERE " . implode(" AND ", $dir_conds) . " GROUP BY DATE(payment_date)");
    $stmt2->bind_param($dir_types, ...$dir_params);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    while ($r2 = $res2->fetch_assoc()) {
        $d = $r2['c_date'];
        if (!isset($date_records[$d])) {
            $date_records[$d] = [
                'date' => $d,
                'collected' => 0,
                'handover' => 0,
                'due' => 0,
                'from_collectors' => 0,
                'direct' => 0
            ];
        }
        $date_records[$d]['direct'] += $r2['total_amount'];
        $date_records[$d]['collected'] += $r2['total_amount'];
        $date_records[$d]['due'] += $r2['total_amount'];
        $total_collected += $r2['total_amount'];
        $total_direct += $r2['total_amount'];
    }
    $stmt2->close();
} else {
    // Standard collector query (exclude 'Adjust' advance balance auto-adjustments)
    $col_params = [$processed_by];
    $col_types = "s";
    $col_conds = array_merge(["processed_by = ?", $real_pay_sql], build_period_date_sql("payment_date", $period, $col_params, $col_types, false));
    $col_query = "SELECT 
        DATE(payment_date) as c_date,
        SUM(amount) as total_amount
      FROM payment_tbl
      WHERE " . implode(" AND ", $col_conds) . "
      GROUP BY DATE(payment_date)
      ORDER BY c_date DESC";

    $col_stmt = $conn->prepare($col_query);
    $col_stmt->bind_param($col_types, ...$col_params);
    $col_stmt->execute();
    $col_res = $col_stmt->get_result();

    while($row = $col_res->fetch_assoc()){
        $d = $row['c_date'];
        $date_records[$d] = [
            'date' => $d,
            'collected' => $row['total_amount'],
            'handover' => 0,
            'due' => $row['total_amount'],
            'from_collectors' => 0,
            'direct' => $row['total_amount']
        ];
        $total_collected += $row['total_amount'];
    }
    $col_stmt->close();
}

// Fetch Handovers (strictly attributed to effective period date: COALESCE(for_date, DATE(handover_date)))
$ho_out_params = [$processed_by];
$ho_out_types = "s";
$ho_out_conds = array_merge(["processor_name = ?"], build_period_date_sql($ho_eff_expr, $period, $ho_out_params, $ho_out_types, false, true));
$ho_query = "SELECT 
    id,
    for_date,
    handover_date,
    {$ho_eff_expr} AS effective_date,
    amount,
    received_by
  FROM collector_handover_tbl
  WHERE " . implode(" AND ", $ho_out_conds) . "
  ORDER BY handover_date DESC";

$ho_stmt = $conn->prepare($ho_query);
$ho_stmt->bind_param($ho_out_types, ...$ho_out_params);
$ho_stmt->execute();
$ho_res = $ho_stmt->get_result();

$handovers = [];
$total_handover = 0;
while($row = $ho_res->fetch_assoc()){
    $handovers[] = $row;
    $total_handover += $row['amount'];
    
    // Deduct from date_records using effective date so handover stays matched to its day/month
    $match_date = !empty($row['for_date']) ? $row['for_date'] : (!empty($row['effective_date']) ? $row['effective_date'] : '');
    if ($match_date !== '' && isset($date_records[$match_date])) {
        $date_records[$match_date]['handover'] += $row['amount'];
        $date_records[$match_date]['due'] = max(0, $date_records[$match_date]['due'] - $row['amount']);
    }
}
$ho_stmt->close();

// Sort date records descending
krsort($date_records);

// Strictly separate month-by-month breakdown (previous month collections/dues never carry into next month)
$monthly_breakdown = get_processor_monthly_breakdown($conn, $processed_by, $is_manager_ledger, ($period['mode'] === 'month_year' ? [] : $period));
$due = 0.0;
if (in_array($period['mode'], ['year_only', 'month_all_years', 'all_time'], true) && count($monthly_breakdown) > 0) {
    foreach ($monthly_breakdown as $mb) {
        $due += $mb['due'];
    }
} else {
    $due = max(0, $total_collected - $total_handover);
}

$cur_month_info = $period['is_current_month']
    ? [
        'collected'       => floatval($total_collected),
        'handed_over'     => floatval($total_handover),
        'due'             => floatval($due),
        'from_collectors' => floatval($total_from_collectors),
        'direct'          => floatval($total_direct),
        'label'           => $period['cur_month_label'],
      ]
    : get_current_month_collection_totals($conn, $processed_by, $is_manager_ledger);

$ajax_self_url = ((isset($is_manager) && $is_manager) || (isset($_POST['is_owner']) && $_POST['is_owner'] == 1))
    ? '../ajax/get_processor_ledger.php'
    : 'ajax/get_processor_ledger.php';
$post_is_manager = (isset($_POST['is_manager']) && $_POST['is_manager'] == 1) ? 1 : 0;
$post_is_owner   = (isset($_POST['is_owner']) && $_POST['is_owner'] == 1) ? 1 : 0;
$post_is_mgr_ldg = $is_manager_ledger ? 1 : 0;
?>

<!-- Filter Bar & Current Month Info -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 px-3 mb-3 rounded-3 border" style="background: #f8fafc; border-color: #e2e8f0 !important;">
    <form id="ledgerFilterForm" class="d-flex flex-wrap align-items-center gap-2 mb-0">
        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2 py-1" style="font-size: 11px;">
            <i class="bi bi-calendar3 me-1"></i><?= htmlspecialchars($period['label']) ?><?= $period['is_current_month'] ? ' (Current Month)' : '' ?>
        </span>
        <select id="ledgerFilterMonth" name="month" class="form-select form-select-sm border-slate-200 shadow-none" style="width: auto; min-width: 125px; font-size: 12px;">
            <option value="all" <?= $period['month'] === 'all' ? 'selected' : '' ?>>All Months</option>
            <?php foreach ($period['months'] as $mVal => $mName): ?>
            <option value="<?= $mVal ?>" <?= $period['month'] === $mVal ? 'selected' : '' ?>><?= $mName ?></option>
            <?php endforeach; ?>
        </select>
        <select id="ledgerFilterYear" name="year" class="form-select form-select-sm border-slate-200 shadow-none" style="width: auto; min-width: 95px; font-size: 12px;">
            <option value="all" <?= $period['year'] === 'all' ? 'selected' : '' ?>>All Years</option>
            <?php foreach ($period['years'] as $yVal): ?>
            <option value="<?= $yVal ?>" <?= $period['year'] === $yVal ? 'selected' : '' ?>><?= $yVal ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-primary px-3 shadow-none" style="font-size: 11.5px;">
            <i class="bi bi-funnel me-1"></i>Filter
        </button>
        <?php if (!$period['is_current_month']): ?>
        <button type="button" class="btn btn-sm btn-outline-primary px-2 ledger-quick-period-btn" data-month="<?= $period['cur_month'] ?>" data-year="<?= $period['cur_year'] ?>" style="font-size: 11.5px;">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Current Month
        </button>
        <?php endif; ?>
        <?php if ($period['mode'] !== 'all_time'): ?>
        <button type="button" class="btn btn-sm btn-light border px-2 ledger-quick-period-btn" data-month="all" data-year="all" style="font-size: 11.5px;">
            All Time
        </button>
        <?php endif; ?>
    </form>

    <div class="d-flex flex-wrap align-items-center gap-2 px-2 py-1 rounded-2 border" style="background: #eef2ff; border-color: #c7d2fe !important; font-size: 11px;">
        <span class="fw-bold" style="color: #4338ca;"><i class="bi bi-calendar-check me-1"></i>Current Month (<?= htmlspecialchars($cur_month_info['label']) ?>):</span>
        <span class="text-slate-700">Collected <strong style="color:#0284c7;">৳<?= number_format($cur_month_info['collected'], 2) ?></strong></span>
        <span class="text-slate-400">&bull;</span>
        <span class="text-slate-700">Handover <strong style="color:#16a34a;">৳<?= number_format($cur_month_info['handed_over'], 2) ?></strong></span>
        <span class="text-slate-400">&bull;</span>
        <span class="text-slate-700">Due <strong style="color:#e11d48;">৳<?= number_format($cur_month_info['due'], 2) ?></strong></span>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
        <div class="p-3 rounded shadow-sm d-flex align-items-center" style="background-color: #f0f9ff; border: 1px solid #bae6fd; border-left: 4px solid #38bdf8;">
            <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 44px; height: 44px;">
                <i class="bi bi-cash-coin fs-5" style="color: #0ea5e9;"></i>
            </div>
            <div>
                <div class="text-slate-500 mb-1" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Collected Amount <span class="text-slate-400 fw-normal">(<?= htmlspecialchars($period['label']) ?>)</span></div>
                <div class="fw-bold" style="font-size: 18px; color: #0284c7; line-height: 1;">৳<?= number_format($total_collected, 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="p-3 rounded shadow-sm d-flex align-items-center" style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #4ade80;">
            <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 44px; height: 44px;">
                <i class="bi bi-box-arrow-in-down fs-5" style="color: #22c55e;"></i>
            </div>
            <div>
                <div class="text-slate-500 mb-1" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Handover Amount <span class="text-slate-400 fw-normal">(<?= htmlspecialchars($period['label']) ?>)</span></div>
                <div class="fw-bold" style="font-size: 18px; color: #16a34a; line-height: 1;">৳<?= number_format($total_handover, 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="p-3 rounded shadow-sm d-flex align-items-center" style="background-color: #fff1f2; border: 1px solid #fecdd3; border-left: 4px solid #fb7185;">
            <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3" style="width: 44px; height: 44px;">
                <i class="bi bi-exclamation-circle fs-5" style="color: #f43f5e;"></i>
            </div>
            <div>
                <div class="text-slate-500 mb-1" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Total Due <span class="text-slate-400 fw-normal">(<?= htmlspecialchars($period['label']) ?>)</span></div>
                <div class="fw-bold" style="font-size: 18px; color: #e11d48; line-height: 1;">৳<?= number_format($due, 2) ?></div>
            </div>
        </div>
    </div>
</div>

<?php if (count($monthly_breakdown) > 0): ?>
<!-- Separate Month-Wise Ledger Summary -->
<div class="mb-3 border rounded-3 overflow-hidden" style="border-color: #e2e8f0 !important;">
    <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2 bg-light border-bottom" style="border-color: #e2e8f0 !important;">
        <span class="fw-bold text-slate-700" style="font-size: 12px;">
            <i class="bi bi-calendar-range text-primary me-1"></i> Month-Wise Separate Summary (No Previous Month Carryover)
        </span>
        <span class="text-slate-500" style="font-size: 10.5px;">Click any month to view its isolated ledger</span>
    </div>
    <div class="table-responsive" style="max-height: 175px; overflow-y: auto;">
        <table class="table table-sm align-middle table-hover mb-0" style="font-size: 11.5px;">
            <thead class="bg-white" style="position: sticky; top: 0; z-index: 1; border-bottom: 1px solid #e2e8f0;">
                <tr>
                    <th class="border-0 text-slate-500 ps-3">Month</th>
                    <?php if ($is_manager_ledger): ?>
                    <th class="border-0 text-slate-500 text-end">From Collectors</th>
                    <th class="border-0 text-slate-500 text-end">Direct</th>
                    <?php endif; ?>
                    <th class="border-0 text-slate-500 text-end">Collected</th>
                    <th class="border-0 text-slate-500 text-end">Handed Over</th>
                    <th class="border-0 text-slate-500 text-end">Month Due</th>
                    <th class="border-0 text-slate-500 text-center pe-3" style="width: 90px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    $active_ym = ($period['mode'] === 'month_year') ? ($period['year'] . '-' . $period['month']) : '';
                    foreach ($monthly_breakdown as $mb):
                        $is_active_row = ($active_ym !== '' && $active_ym === $mb['ym']);
                ?>
                <tr class="<?= $is_active_row ? 'table-primary' : '' ?>">
                    <td class="ps-3 fw-semibold text-slate-800">
                        <?= htmlspecialchars($mb['label']) ?>
                        <?php if ($is_active_row): ?>
                            <span class="badge bg-primary ms-1" style="font-size: 9px;">Viewing</span>
                        <?php endif; ?>
                    </td>
                    <?php if ($is_manager_ledger): ?>
                    <td class="text-end text-slate-600">৳<?= number_format($mb['from_collectors'], 2) ?></td>
                    <td class="text-end text-slate-600">৳<?= number_format($mb['direct'], 2) ?></td>
                    <?php endif; ?>
                    <td class="text-end fw-bold" style="color: #0284c7;">৳<?= number_format($mb['collected'], 2) ?></td>
                    <td class="text-end fw-bold" style="color: #16a34a;">৳<?= number_format($mb['handed_over'], 2) ?></td>
                    <td class="text-end fw-bold" style="color: #e11d48;">৳<?= number_format($mb['due'], 2) ?></td>
                    <td class="text-center pe-3">
                        <button type="button" class="btn btn-xs <?= $is_active_row ? 'btn-primary' : 'btn-outline-primary' ?> py-0 px-2 ledger-quick-period-btn" data-month="<?= htmlspecialchars($mb['month']) ?>" data-year="<?= htmlspecialchars($mb['year']) ?>" style="font-size: 10.5px;">
                            <?= $is_active_row ? 'Selected' : 'View' ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>


<div class="row g-3">
    <!-- Collections Table -->
    <div class="col-md-6">
        <h6 class="fw-bold text-slate-700 mb-2" style="font-size: 13px;"><i class="bi bi-arrow-down-circle text-primary me-1"></i> Collection Records</h6>
        <div class="table-responsive">
            <table id="ledgerCollectionTable" class="table table-sm align-middle table-hover mb-0" style="border-collapse: collapse; border: 1px solid #e2e8f0; width:100%;">
                <thead style="background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%); position: sticky; top: 0; z-index: 1; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                    <tr>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Date</th>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Collected</th>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Handover</th>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Due</th>
                        <th class="border-0 text-slate-600 fw-bold text-center" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($date_records) > 0): ?>
                        <?php foreach($date_records as $rec): ?>
                        <tr>
                            <td style="font-size: 11px; padding: 8px;"><?= date('d M, y', strtotime($rec['date'])) ?></td>
                            <td class="text-success fw-bold" style="font-size: 11px; padding: 8px;">৳<?= number_format($rec['collected'], 2) ?></td>
                            <td class="text-danger fw-bold" style="font-size: 11px; padding: 8px;">৳<?= number_format($rec['handover'], 2) ?></td>
                            <td class="text-info fw-bold" style="font-size: 11px; padding: 8px;">৳<?= number_format($rec['due'], 2) ?></td>
                            <td class="text-center" style="padding: 8px;">
                                <button type="button" class="btn btn-sm btn-outline-info py-0 px-1 me-1 trigger-view-payments-btn" style="font-size: 10px;" data-processor="<?= htmlspecialchars($processed_by) ?>" data-date="<?= $rec['date'] ?>" data-is-manager="<?= $is_manager_ledger ? '1' : '0' ?>" title="View Payments">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <?php if($rec['due'] > 0 && has_permission('amount_collect_handover')): ?>
                                <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 trigger-handover-date-btn" style="font-size: 10px;" data-processor="<?= htmlspecialchars($processed_by) ?>" data-date="<?= $rec['date'] ?>" data-due="<?= $rec['due'] ?>" title="Handover">
                                    <i class="bi bi-box-arrow-in-down"></i>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Handovers Table -->
    <div class="col-md-6">
        <h6 class="fw-bold text-slate-700 mb-2" style="font-size: 13px;"><i class="bi bi-arrow-up-circle text-danger me-1"></i> Handover Records</h6>
        <div class="table-responsive">
            <table id="ledgerHandoverTable" class="table table-sm align-middle table-hover mb-0" style="border-collapse: collapse; border: 1px solid #e2e8f0; width:100%;">
                <thead style="background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%); position: sticky; top: 0; z-index: 1; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                    <tr>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Date</th>
                        <th class="border-0 text-slate-600 fw-bold" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Received By</th>
                        <th class="border-0 text-slate-600 fw-bold text-end" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Amount</th>
                        <th class="border-0 text-slate-600 fw-bold text-center" style="font-size: 11px; padding: 12px 10px; letter-spacing: 0.3px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($handovers) > 0): ?>
                        <?php foreach($handovers as $ho): ?>
                        <tr>
                            <td style="font-size: 11px; padding: 8px;"><?= date('d M, y h:i A', strtotime($ho['handover_date'])) ?></td>
                            <td style="font-size: 11px; padding: 8px;"><?= htmlspecialchars($ho['received_by']) ?></td>
                            <td class="text-end text-danger fw-bold" style="font-size: 11px; padding: 8px;">৳<?= number_format($ho['amount'], 2) ?></td>
                            <td class="text-center" style="padding: 8px; white-space: nowrap;">
                                <?php $print_base = isset($is_manager) && $is_manager ? '../' : ''; ?>
                                <a href="<?= $print_base ?>print_handover_receipt.php?id=<?= $ho['id'] ?>&type=pos" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-1 me-1" style="font-size: 10px;" title="POS Print (Bluetooth)">
                                    <i class="bi bi-receipt"></i>
                                </a>
                                <a href="<?= $print_base ?>print_handover_receipt.php?id=<?= $ho['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-1" style="font-size: 10px;" title="Normal Print">
                                    <i class="bi bi-printer"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    if ($.fn.DataTable) {
        $('#ledgerCollectionTable, #ledgerHandoverTable').DataTable({
            "paging": true,
            "lengthChange": false,
            "searching": true,
            "ordering": true,
            "info": true,
            "autoWidth": false,
            "pageLength": 10,
            "language": {
                "search": "_INPUT_",
                "searchPlaceholder": "Search records..."
            },
            "dom": '<"d-flex justify-content-end mb-2"f>rt<"d-flex justify-content-between align-items-center mt-2"i<"d-flex align-items-center"<"d-none"p><"custom-paging-container d-flex align-items-center gap-2">>>',
            "destroy": true
        });
        
        // Add custom styling to datatables search inputs inside the modal
        $('.dataTables_filter input').addClass('form-control form-control-sm shadow-none').css({'font-size':'11px', 'border-color':'#e2e8f0', 'border-radius':'4px'});
        $('.dataTables_info').css('font-size', '10px');
    }

    (function() {
        var ledgerProc = <?= json_encode($processed_by) ?>;
        var ledgerUrl  = <?= json_encode($ajax_self_url) ?>;
        var ledgerMgr  = <?= intval($post_is_manager) ?>;
        var ledgerOwn  = <?= intval($post_is_owner) ?>;
        var ledgerMgrL = <?= intval($post_is_mgr_ldg) ?>;

        function reloadLedgerPeriod(monthVal, yearVal) {
            $('#ledgerContent').children().not('#ledgerLoader').remove();
            $('#ledgerLoader').attr('style', 'display: flex !important;');
            $.ajax({
                url: ledgerUrl,
                type: 'POST',
                data: {
                    processed_by: ledgerProc,
                    is_manager: ledgerMgr,
                    is_owner: ledgerOwn,
                    is_manager_ledger: ledgerMgrL,
                    month: monthVal,
                    year: yearVal
                },
                success: function(response) {
                    $('#ledgerLoader').attr('style', 'display: none !important;');
                    $('#ledgerContent').append(response);
                },
                error: function() {
                    $('#ledgerLoader').attr('style', 'display: none !important;');
                    $('#ledgerContent').append('<div class="alert alert-danger">An error occurred while loading the ledger.</div>');
                }
            });
        }

        $(document).off('submit.ledgerFilter').on('submit.ledgerFilter', '#ledgerFilterForm', function(e) {
            e.preventDefault();
            reloadLedgerPeriod($('#ledgerFilterMonth').val(), $('#ledgerFilterYear').val());
        });

        $(document).off('click.ledgerQuickPeriod').on('click.ledgerQuickPeriod', '.ledger-quick-period-btn', function() {
            reloadLedgerPeriod($(this).data('month'), $(this).data('year'));
        });
    })();
</script>
