<?php
require_once '../includes/db.php';
$base_path = '../';
$active_menu = 'customer';
$page_title = 'Customers';
$page_subtitle = 'Manage registered clients';
include '../includes/header.php';

if (!has_permission('customer_view')) {
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied. You do not have permission to view customers.</div></div>';
    echo '</main></div></div></body></html>';
    exit;
}

include 'sidebar.php';

// Define filter
$expiry_filter = $_GET['filter'] ?? '';

// Get counts for cards
$today_query = "SELECT COUNT(id) as count FROM customer_tbl WHERE billing_date = CURDATE()";
$today_count = $conn->query($today_query)->fetch_assoc()['count'] ?? 0;

$tomorrow_query = "SELECT COUNT(id) as count FROM customer_tbl WHERE billing_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
$tomorrow_count = $conn->query($tomorrow_query)->fetch_assoc()['count'] ?? 0;

$next7_query = "SELECT COUNT(id) as count FROM customer_tbl WHERE billing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
$next7_count = $conn->query($next7_query)->fetch_assoc()['count'] ?? 0;

// Bottom Summary Card Counts (Inactive, Today Inactive, Special & Free)
$b_stats_res = $conn->query("SELECT SUM(CASE WHEN LOWER(COALESCE(status, 'Active')) = 'inactive' THEN 1 ELSE 0 END) as inactive_customers, SUM(CASE WHEN LOWER(COALESCE(status, 'Active')) = 'inactive' AND (inactive_date = CURDATE() OR inactive_effective_date = CURDATE()) THEN 1 ELSE 0 END) as today_inactive_customers, SUM(CASE WHEN is_special = 1 THEN 1 ELSE 0 END) as special_customers, SUM(CASE WHEN (COALESCE(package_price, 0) - COALESCE(discount, 0)) <= 0 THEN 1 ELSE 0 END) as free_customers, SUM(CASE WHEN pppoe_status = 'disable' AND (COALESCE(advance_payment, 0) - COALESCE(previous_due, 0)) < 0 AND billing_date IS NOT NULL AND billing_date < CURDATE() AND (promise_date IS NULL OR promise_date <= NOW()) AND COALESCE(is_special_user, 0) = 0 THEN 1 ELSE 0 END) as expired_customers FROM customer_tbl");
$b_stats = $b_stats_res ? $b_stats_res->fetch_assoc() : [];
$inactive_clients = intval($b_stats['inactive_customers'] ?? 0);
$today_inactive_clients = intval($b_stats['today_inactive_customers'] ?? 0);
$special_clients = intval($b_stats['special_customers'] ?? 0);
$free_clients = intval($b_stats['free_customers'] ?? 0);
$expired_clients = intval($b_stats['expired_customers'] ?? 0);
$tm_unpaid_summary = function_exists('get_this_month_unpaid_bill_summary') ? get_this_month_unpaid_bill_summary($conn) : ['count' => 0, 'amount' => 0.0];
$this_month_unpaid_clients = $tm_unpaid_summary['count'];
$this_month_unpaid_amount  = $tm_unpaid_summary['amount'];

// Fetch Areas for Edit form
$areas_list = [];
$ar_res = $conn->query("SELECT id, area_name FROM area_tbl");
if ($ar_res) { while($r = $ar_res->fetch_assoc()){ $areas_list[] = $r; } }

// Fetch Hosts for Edit form
$hosts_list = [];
$host_res = $conn->query("SELECT id, device_name, ip_address FROM host_tbl WHERE is_disabled = 0");
if ($host_res) { while($r = $host_res->fetch_assoc()){ $hosts_list[] = $r; } }
?>

<div class="container-fluid pt-2">
    <!-- Expiry Cards -->
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <a href="customer.php?filter=today" class="text-decoration-none">
                <div class="card border-0 shadow-sm rounded-3 <?= $expiry_filter === 'today' ? 'bg-primary text-white' : 'bg-white' ?>" style="transition: all 0.2s;">
                    <div class="card-body p-3 text-center">
                        <h6 class="mb-1 <?= $expiry_filter === 'today' ? 'text-white-50' : 'text-slate-500' ?>" style="font-size: 12px; text-transform: uppercase;">Today Expired</h6>
                        <h3 class="mb-0 fw-bold <?= $expiry_filter === 'today' ? 'text-white' : 'text-danger' ?>"><?= number_format($today_count) ?></h3>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="customer.php?filter=tomorrow" class="text-decoration-none">
                <div class="card border-0 shadow-sm rounded-3 <?= $expiry_filter === 'tomorrow' ? 'bg-primary text-white' : 'bg-white' ?>" style="transition: all 0.2s;">
                    <div class="card-body p-3 text-center">
                        <h6 class="mb-1 <?= $expiry_filter === 'tomorrow' ? 'text-white-50' : 'text-slate-500' ?>" style="font-size: 12px; text-transform: uppercase;">Tomorrow Expired</h6>
                        <h3 class="mb-0 fw-bold <?= $expiry_filter === 'tomorrow' ? 'text-white' : 'text-warning' ?>"><?= number_format($tomorrow_count) ?></h3>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="customer.php?filter=next7days" class="text-decoration-none">
                <div class="card border-0 shadow-sm rounded-3 <?= $expiry_filter === 'next7days' ? 'bg-primary text-white' : 'bg-white' ?>" style="transition: all 0.2s;">
                    <div class="card-body p-3 text-center">
                        <h6 class="mb-1 <?= $expiry_filter === 'next7days' ? 'text-white-50' : 'text-slate-500' ?>" style="font-size: 12px; text-transform: uppercase;">Next 7 Days Expired</h6>
                        <h3 class="mb-0 fw-bold <?= $expiry_filter === 'next7days' ? 'text-white' : 'text-info' ?>"><?= number_format($next7_count) ?></h3>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Top Summary Cards: Inactive & Special Customers -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="status-inactive" title="Click to filter Inactive customers" style="border-left: 4px solid #64748b !important; border-radius: 12px; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-person-slash fs-5" style="color: #475569;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Inactive Customer</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #334155; line-height: 1;"><?= number_format($inactive_clients) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="special-user" title="Click to filter Special customers" style="border-left: 4px solid #9333ea !important; border-radius: 12px; background: linear-gradient(135deg, #faf5ff 0%, #f3e8ff 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-star-fill fs-5" style="color: #9333ea;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Special Customer</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #7e22ce; line-height: 1;"><?= number_format($special_clients) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="free-connection" title="Click to filter Free (৳0 Bill) customers" style="border-left: 4px solid #0d9488 !important; border-radius: 12px; background: linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-gift-fill fs-5" style="color: #0d9488;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Free Customer</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #0f766e; line-height: 1;"><?= number_format($free_clients) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="today-inactive" title="Click to filter customers scheduled inactive today" style="border-left: 4px solid #e11d48 !important; border-radius: 12px; background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-calendar-x-fill fs-5" style="color: #e11d48;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Today Inactive</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #be123c; line-height: 1;"><?= number_format($today_inactive_clients) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="expired-disabled" title="Click to filter customers disabled for unpaid billing after expiry date" style="border-left: 4px solid #ea580c !important; border-radius: 12px; background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-hourglass-bottom fs-5" style="color: #ea580c;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Expired (Disabled)</div>
                    <div class="fw-bold text-truncate" style="font-size: 22px; color: #c2410c; line-height: 1;"><?= number_format($expired_clients) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm customer-stat-card h-100" data-filter="this-month-unpaid" title="Click to filter customers with unpaid generated bill for <?= htmlspecialchars(date('M Y')) ?>" style="border-left: 4px solid #be185d !important; border-radius: 12px; background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%); cursor: pointer;">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 44px; height: 44px;">
                    <i class="bi bi-receipt-cutoff fs-5" style="color: #be185d;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">This Month Unpaid</div>
                    <div class="d-flex align-items-baseline gap-1 flex-wrap">
                        <span class="fw-bold text-truncate" style="font-size: 22px; color: #9d174d; line-height: 1;"><?= number_format($this_month_unpaid_clients) ?></span>
                        <span class="badge bg-white border border-danger-subtle fw-bold" style="font-size: 10px; padding: 2px 6px; color: #be185d;">৳<?= number_format($this_month_unpaid_amount, 0) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if ($expiry_filter !== ''): ?>
    <div class="mb-3">
        <a href="customer.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-circle me-1"></i>Clear Filter</a>
    </div>
    <?php endif; ?>

    <!-- Customers Card -->
    <div class="dashboard-card p-0 mt-3 border-0" style="box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);">
        
        <!-- Toolbar -->
        <div class="d-flex justify-content-between align-items-center p-3 border-bottom border-slate-100 flex-wrap gap-3">
            <div class="d-flex align-items-center gap-2">
                <input type="text" id="searchCustomer" class="toolbar-input" placeholder="Search customers...">
            </div>

            <div class="d-flex gap-2">
                <!-- <a href="../ajax/export_customers.php" class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" style="font-size: 12px; font-weight: 500; color: #475569;"><i class="bi bi-download"></i> Export CSV</a>
                <?php if (has_permission('customer_add')): ?>
                <button type="button" class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#importClientModal" style="font-size: 12px; font-weight: 500; color: #475569;"><i class="bi bi-upload"></i> Import CSV</button> -->
                <?php endif; ?>
                <button type="button" id="syncRouterBtn" class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" style="font-size: 12px; font-weight: 500; color: #475569;" title="Sync customer statuses with Mikrotik router">
                    <i class="bi bi-arrow-repeat text-primary" id="syncRouterIcon"></i> <span id="syncRouterText">Sync Router</span>
                </button>
                <?php if (has_permission('customer_edit') || has_permission('customer_add')): ?>
                <button type="button" id="syncPortalToRouterBtn" data-ajax-url="../ajax/sync_portal_to_router.php" class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" style="font-size: 12px; font-weight: 500; color: #047857;" title="Create missing portal PPPoE customers on Mikrotik router">
                    <i class="bi bi-cloud-upload text-success" id="syncPortalRouterIcon"></i> <span id="syncPortalRouterText">Portal to Router</span>
                </button>
                <?php endif; ?>
                <button class="btn btn-sm btn-white border-slate-200 shadow-sm d-flex align-items-center gap-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterOffcanvas" style="font-size: 12px; font-weight: 500; color: #475569;">
                    <i class="bi bi-funnel"></i> Filter
                </button>
            </div>
        </div>

        <div class="p-0 customer-table-scroll">
            <table id="customerTable" class="table align-middle mb-0" style="width:100%; border-collapse: collapse;">
                <thead style="background-color: #F8FAFC;">
                    <tr>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 45px;">#</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 22%;">Client Details</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 14%;">Contact</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 15%;">Location</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 16%;">Service details</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 12%;">Dates</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 8%;">Balance</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 9%;">Status</th>
                        <?php if (has_permission('customer_edit') || has_permission('customer_delete') || has_permission('customer_ledger')): ?>
                        <th class="border-0 text-slate-500" style="font-size: 11px; width: 90px;">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody style="border-top: 1px solid var(--border-slate-200);"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Import Client Modal -->
<div class="modal fade" id="importClientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">
      <div class="modal-header border-bottom border-slate-100 bg-light py-3 px-4" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
        <h5 class="modal-title text-slate-800" style="font-size: 15px; font-weight: 600;"><i class="bi bi-upload text-primary me-2"></i>Import Customers from CSV</h5>
        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size: 12px;"></button>
      </div>
        <form id="importClientForm" enctype="multipart/form-data">
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Select CSV File <span class="text-danger">*</span></label>
                    <input type="file" name="csv_file" id="csv_file" class="form-control form-control-sm border-slate-200 shadow-none" accept=".csv" required>
                    <div class="form-text mt-2 d-flex justify-content-between align-items-center" style="font-size: 11px;">
                        <span>Make sure the CSV matches the export format exactly.</span>
                        <a href="../ajax/download_sample_csv.php" class="text-decoration-none text-primary fw-medium"><i class="bi bi-download me-1"></i>Download Sample CSV</a>
                    </div>
                </div>
                <div class="mb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="add_to_mikrotik" id="add_to_mikrotik" value="1">
                        <label class="form-check-label text-slate-700" for="add_to_mikrotik" style="font-size: 13px; font-weight: 500;">
                            Add these users on Mikrotik router also?
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top border-slate-100 py-3 px-4 bg-light" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
                <button type="button" class="btn btn-sm btn-white border-slate-200 shadow-sm px-3" data-bs-dismiss="modal" style="font-size: 12px; font-weight: 500; color: #475569;">Cancel</button>
                <button type="submit" class="btn btn-sm bg-primary text-white shadow-sm px-3 gap-1 d-flex align-items-center" style="font-size: 12px; font-weight: 500;"><i class="bi bi-search"></i> Preview Import</button>
            </div>
        </form>
    </div>
  </div>
</div>

<!-- Import Preview Modal -->
<div class="modal fade" id="previewImportModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">
      <div class="modal-header border-bottom border-slate-100 bg-light py-3 px-4" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
        <h5 class="modal-title text-slate-800" style="font-size: 15px; font-weight: 600;"><i class="bi bi-eye text-primary me-2"></i>Import Preview</h5>
        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size: 12px;"></button>
      </div>
      <div class="modal-body p-0">
          <div class="p-3 border-bottom border-slate-100">
              <h6 class="text-success mb-2" style="font-size: 13px; font-weight: 600;">Ready to Import (<span id="readyCount">0</span>)</h6>
              <div style="max-height: 150px; overflow-y: auto;" id="readyList" class="small text-slate-600"></div>
          </div>
          <div class="p-3">
              <h6 class="text-danger mb-2" style="font-size: 13px; font-weight: 600;">Skipped / Duplicates (<span id="skippedCount">0</span>)</h6>
              <div style="max-height: 150px; overflow-y: auto;" id="skippedList" class="small text-slate-600"></div>
          </div>
      </div>
      <div class="modal-footer border-top border-slate-100 py-3 px-4 bg-light" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
          <button type="button" class="btn btn-sm btn-white border-slate-200 shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#importClientModal" style="font-size: 12px; font-weight: 500; color: #475569;">Back</button>
          <button type="button" id="confirmImportBtn" class="btn btn-sm bg-success text-white shadow-sm px-3 gap-1 d-flex align-items-center" style="font-size: 12px; font-weight: 500;"><i class="bi bi-check2-circle"></i> Confirm Import</button>
      </div>
    </div>
  </div>
</div>

<style>
#ledgerModal .dataTables_filter {
    display: none !important;
}
/* Promise Date Pill */
.promise-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
    border: 1.5px solid #fbbf24;
    border-radius: 50px;
    padding: 5px 14px 5px 10px;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 1px 4px rgba(251,191,36,0.18);
    min-width: 170px;
    position: relative;
}
.promise-date-pill:hover {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    box-shadow: 0 3px 10px rgba(251,191,36,0.32);
    transform: translateY(-1px);
}
.promise-date-pill .pd-icon {
    background: #f59e0b;
    color: #fff;
    border-radius: 50%;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    flex-shrink: 0;
}
.promise-date-pill .pd-label {
    font-size: 10px;
    color: #92400e;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    line-height: 1.1;
}
.promise-date-pill .pd-value {
    font-size: 12px;
    color: #78350f;
    font-weight: 600;
    line-height: 1.2;
}
.promise-date-pill .pd-clear {
    margin-left: 4px;
    color: #d97706;
    background: none;
    border: none;
    padding: 0;
    line-height: 1;
    font-size: 14px;
    cursor: pointer;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.15s;
}
.promise-date-pill .pd-clear:hover {
    background: rgba(251,191,36,0.35);
    color: #b45309;
}
/* Active promise state */
.promise-date-pill.has-date {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border-color: #34d399;
    box-shadow: 0 2px 8px rgba(52,211,153,0.22);
}
.promise-date-pill.has-date:hover {
    background: linear-gradient(135deg, #a7f3d0 0%, #6ee7b7 100%);
    box-shadow: 0 4px 12px rgba(52,211,153,0.35);
}
.promise-date-pill.has-date .pd-icon {
    background: #10b981;
}
.promise-date-pill.has-date .pd-label { color: #065f46; }
.promise-date-pill.has-date .pd-value { color: #064e3b; }
.promise-date-pill.has-date .pd-clear { color: #059669; }
/* Flatpickr theme override */
.flatpickr-calendar {
    border-radius: 16px !important;
    box-shadow: 0 20px 40px rgba(0,0,0,0.18) !important;
    border: none !important;
    font-family: 'Inter', sans-serif !important;
    overflow: hidden;
}
.flatpickr-months {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
    border-radius: 16px 16px 0 0;
    padding: 6px 0;
}
.flatpickr-month, .flatpickr-current-month, .flatpickr-next-month, .flatpickr-prev-month {
    color: #fff !important;
    fill: #fff !important;
}
.flatpickr-current-month input.cur-year {
    color: #fff !important;
    font-weight: 700 !important;
}
.flatpickr-current-month .flatpickr-monthDropdown-months {
    color: #fff !important;
    font-weight: 700 !important;
    background: transparent !important;
}
.flatpickr-weekdays { background: #fef3c7 !important; }
.flatpickr-weekday { color: #92400e !important; font-weight: 700 !important; font-size: 11px; }
.flatpickr-day.today { border-color: #f59e0b !important; }
.flatpickr-day.selected, .flatpickr-day.selected:hover {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
    border-color: #d97706 !important;
    font-weight: 700 !important;
    border-radius: 10px !important;
}
.flatpickr-day:hover {
    background: #fef3c7 !important;
    border-color: #fbbf24 !important;
    border-radius: 10px !important;
}
.flatpickr-day.flatpickr-disabled, .flatpickr-day.flatpickr-disabled:hover {
    color: #d1d5db !important;
    background: transparent !important;
}
.flatpickr-day {
    border-radius: 10px !important;
    font-size: 13px !important;
    font-weight: 500;
}
</style>

<!-- Edit Customer Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 750px;">
    <div class="modal-content" style="border: none; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);">
      <div class="modal-header border-bottom border-slate-100 py-3 px-4">
        <h5 class="modal-title text-slate-800 d-flex align-items-center gap-2" style="font-size: 15px; font-weight: 600;">
            <div class="bg-success text-white rounded d-flex align-items-center justify-content-center" style="width: 28px; height: 28px;"><i class="bi bi-pencil-square"></i></div> Edit Customer
        </h5>
        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size: 10px;"></button>
      </div>
      <div class="modal-body px-4 py-4">
        <form id="editCustomerForm">
            <input type="hidden" name="customer_id" id="edit_customer_id">
            
            <h6 class="mb-3 text-slate-700" style="font-size: 14px; font-weight: 600; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">Applicant Details</h6>
            
            <div class="row mb-3">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Full Name</label>
                    <input type="text" name="name" id="edit_name" class="form-control form-control-sm border-slate-200 shadow-none" required>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Phone Number</label>
                    <input type="text" name="phone" id="edit_phone" class="form-control form-control-sm border-slate-200 shadow-none" required>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Email Address</label>
                    <input type="email" name="email" id="edit_email" class="form-control form-control-sm border-slate-200 shadow-none">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">ONU MAC/SN</label>
                    <input type="text" name="onu_sn" id="edit_onu" class="form-control form-control-sm border-slate-200 shadow-none">
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Area</label>
                    <select name="area_id" id="edit_area" class="form-select form-select-sm border-slate-200 shadow-none" style="font-size: 13px;" required>
                        <option value="">Select an Area...</option>
                        <?php foreach($areas_list as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['area_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Sub Area</label>
                    <select name="subarea_id" id="edit_subarea" class="form-select form-select-sm border-slate-200 shadow-none" style="font-size: 13px;">
                        <option value="">Select Sub Area...</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Address</label>
                    <input type="text" name="address" id="edit_address" class="form-control form-control-sm border-slate-200 shadow-none">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">NID No <span class="text-danger">*</span></label>
                    <input type="text" name="nid_no" id="edit_nid" class="form-control form-control-sm border-slate-200 shadow-none" required>
                </div>
            </div>

            <h6 class="mb-3 mt-4 text-slate-700" style="font-size: 14px; font-weight: 600; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">Service Details</h6>

            <div class="row mb-3">
                <div class="col-md-6 mb-3 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 13px; font-weight: 500;">Select Router</label>
                    <div class="input-group input-group-sm input-group-rounded">
                        <span class="input-group-text bg-light border-slate-200 text-primary px-3"><i class="bi bi-router"></i></span>
                        <select name="router_id" id="edit_router" class="form-select border-slate-200 shadow-none py-2" style="font-size: 13px;" required>
                            <option value="">Select Router...</option>
                            <?php foreach($hosts_list as $host): ?>
                                <option value="<?= $host['id'] ?>"><?= htmlspecialchars($host['device_name']) ?> (<?= htmlspecialchars($host['ip_address']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 13px; font-weight: 500;">Select Package</label>
                    <div class="input-group input-group-sm input-group-rounded">
                        <span class="input-group-text bg-light border-slate-200 text-info px-3"><i class="bi bi-box"></i></span>
                        <select name="package_id" id="edit_package" class="form-select border-slate-200 shadow-none py-2" style="font-size: 13px;" required>
                            <option value="">Select Package...</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Username (PPPoE)</label>
                    <input type="text" name="username" id="edit_username" class="form-control form-control-sm border-slate-200 shadow-none" required>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Password</label>
                    <input type="text" name="password" id="edit_password" class="form-control form-control-sm border-slate-200 shadow-none" required>
                </div>
                <div class="col-md-3 mb-2 mb-md-0">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Discount (৳)</label>
                    <input type="number" step="0.01" name="discount" id="edit_discount" class="form-control form-control-sm border-slate-200 shadow-none" value="0.00">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Final Price</label>
                    <input type="number" step="0.01" name="package_price" id="edit_package_price" class="form-control form-control-sm border-slate-200 shadow-none bg-light" readonly>
                    <input type="hidden" id="edit_original_price">
                </div>
            </div>

            <div class="row mb-3">
                  <div class="col-md-4 mb-2 mb-md-0">
                      <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Connection Date</label>
                      <input type="date" name="connection_date" id="edit_connection_date" class="form-control form-control-sm border-slate-200 shadow-none" required>
                  </div>
                  <div class="col-md-4 mb-2 mb-md-0">
                      <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Billing Date</label>
                      <input type="date" name="billing_date" id="edit_billing_date" class="form-control form-control-sm border-slate-200 shadow-none" required>
                  </div>
                  <div class="col-md-4">
                      <label class="form-label text-slate-600 mb-1" style="font-size: 12px; font-weight: 500;">Payment Cycle Date</label>
                      <input type="date" name="payment_cycle_date" id="edit_payment_cycle_date" class="form-control form-control-sm border-slate-200 shadow-none" required>
                  </div>
              </div>

            <div class="mb-2">
                <label class="form-label text-slate-600 mb-1" style="font-size: 13px; font-weight: 500;">Note / Remark</label>
                <textarea name="client_note" id="edit_client_note" class="form-control border-slate-200 shadow-none" rows="2" placeholder="Any additional information..." style="border-radius: 10px; font-size: 13px; padding: 10px;"></textarea>
            </div>

            <div class="form-check form-switch mt-3 mb-2">
                <input class="form-check-input shadow-none" type="checkbox" role="switch" name="is_special" id="edit_is_special" value="1">
                <label class="form-check-label text-slate-600 fw-semibold" for="edit_is_special" style="font-size: 13px;">Special User ?</label>
            </div>

      </div>
      <div class="modal-footer border-top border-slate-100 py-3 px-4 bg-light" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
        <button type="button" class="btn btn-sm btn-white border-slate-200 shadow-sm px-3" data-bs-dismiss="modal" style="font-size: 12px; font-weight: 500; color: #475569;">Cancel</button>
        <button type="submit" id="saveEditCustomerBtn" class="btn btn-sm bg-success text-white shadow-sm px-3 gap-1 d-flex align-items-center" style="font-size: 12px; font-weight: 500;"><i class="bi bi-save"></i> Save Changes</button>
      </div>
        </form>
    </div>
  </div>
</div>

<!-- Ledger Modal -->
<div class="modal fade" id="ledgerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">
      <div class="modal-header border-bottom border-slate-100 bg-light py-3 px-4 d-flex justify-content-between align-items-center" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
        <h5 class="modal-title text-slate-800 m-0" style="font-size: 15px; font-weight: 600;"><i class="bi bi-wallet2 text-info me-2"></i>Payment Ledger: <span id="ledgerClientName" class="text-primary"></span></h5>
        <div class="d-flex align-items-center gap-3">
            <!-- Promise Date Pill -->
            <div id="promiseDatePill" class="promise-date-pill" title="Promise date" style="cursor: default; pointer-events: none;">
                <span class="pd-icon"><i class="bi bi-calendar-event"></i></span>
                <span class="d-flex flex-column">
                    <span class="pd-label">Promise Date</span>
                    <span class="pd-value" id="pdValueDisplay">Not Set</span>
                </span>
            </div>
            <!-- Hidden Flatpickr input -->
            <input type="text" id="ledgerPromiseDateInput" style="display:none;" placeholder="Pick date">
            <div class="form-check form-switch m-0" style="font-size: 13px;">
                <input class="form-check-input" type="checkbox" role="switch" id="ledgerMikrotikSwitch">
                <label class="form-check-label text-slate-600 fw-semibold" for="ledgerMikrotikSwitch">Mikrotik Status</label>
            </div>
            <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size: 12px;"></button>
        </div>
      </div>
      <div class="modal-body p-3 bg-slate-50">
          
          <!-- Customer Information Section -->
          <div class="card border-0 shadow-sm rounded-3 mb-3" style="background: linear-gradient(145deg, #ffffff, #f8fafc);">
              <div class="card-body p-3">
                  <h6 class="text-slate-700 mb-3" style="font-size: 13px; font-weight: 600; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;"><i class="bi bi-person-badge text-primary me-2"></i>Customer Information</h6>
                  <div class="row text-slate-600" style="font-size: 12px; line-height: 1.8;">
                      <!-- Column 1 -->
                      <div class="col-md-4 mb-2 mb-md-0">
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-person-fill text-info me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">Name:</span> <span id="ledgerCustName" class="fw-semibold text-slate-800"></span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-telephone-fill text-success me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">Phone:</span> <span id="ledgerCustPhone" class="fw-semibold"></span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-person-vcard-fill text-warning me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">NID:</span> <span id="ledgerCustNid" class="fw-semibold"></span>
                          </div>
                          <div class="d-flex align-items-start">
                              <i class="bi bi-geo-alt-fill text-danger me-2 mt-1" style="font-size: 14px; width: 16px;"></i>
                              <div>
                                  <span class="text-slate-500 me-1">Address:</span> 
                                  <span id="ledgerCustAddress" class="fw-semibold" style="line-height: 1.3;" title="Address"></span>
                              </div>
                          </div>
                      </div>
                      
                      <!-- Column 2 -->
                      <div class="col-md-4 mb-2 mb-md-0">
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-globe2 text-primary me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">PPPoE User:</span> <span id="ledgerCustUsername" class="fw-semibold text-primary font-monospace"></span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-key-fill text-secondary me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">PPPoE Pass:</span> <span id="ledgerCustPassword" class="fw-semibold font-monospace text-slate-700"></span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-router-fill text-dark me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">ONU SN:</span> <span id="ledgerCustOnu" class="fw-semibold"></span>
                          </div>
                          <div class="d-flex align-items-center">
                              <i class="bi bi-box-seam-fill text-purple me-2" style="font-size: 14px; width: 16px; color: #8b5cf6;"></i>
                              <span class="text-slate-500 me-1">Package:</span> <span id="ledgerCustPackage" class="fw-semibold" style="color: #8b5cf6;"></span>
                          </div>
                      </div>
                      
                      <!-- Column 3 -->
                      <div class="col-md-4">
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-currency-dollar text-success me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">Price:</span> <span class="fw-bold text-success">৳<span id="ledgerCustPrice"></span></span> 
                              <span class="text-danger ms-1" style="font-size: 11px; font-weight: 500;">(Disc: ৳<span id="ledgerCustDiscount"></span>)</span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-plug-fill text-info me-2" style="font-size: 14px; width: 16px;"></i>
                              <span class="text-slate-500 me-1">Conn Date:</span> <span id="ledgerCustConnDate" class="fw-semibold"></span>
                          </div>
                          <div class="d-flex align-items-center mb-1">
                              <i class="bi bi-calendar-event-fill text-orange me-2" style="font-size: 14px; width: 16px; color: #f97316;"></i>
                              <span class="text-slate-500 me-1">Bill Date:</span> <span id="ledgerCustBillDate" class="fw-semibold"></span>
                          </div>
                          <div class="d-flex align-items-center">
                              <i class="bi bi-arrow-repeat text-teal me-2" style="font-size: 14px; width: 16px; color: #14b8a6;"></i>
                              <span class="text-slate-500 me-1">Cycle Date:</span> <span id="ledgerCustCycleDate" class="fw-semibold"></span>
                          </div>
                      </div>
                  </div>
              </div>
          </div>

          <div class="row mb-3">
              <div class="col-md-4">
                  <div class="card border-0 shadow-sm rounded-3">
                      <div class="card-body p-3 text-center">
                          <h6 class="text-slate-500 mb-1" style="font-size: 11px; text-transform: uppercase;">Total Due</h6>
                          <h4 class="mb-0 text-danger fw-bold" id="ledgerTotalBilled" style="font-size: 20px;">৳0.00</h4>
                      </div>
                  </div>
              </div>
              <div class="col-md-4">
                  <div class="card border-0 shadow-sm rounded-3">
                      <div class="card-body p-3 text-center">
                          <h6 class="text-slate-500 mb-1" style="font-size: 11px; text-transform: uppercase;">Total Paid</h6>
                          <h4 class="mb-0 text-success fw-bold" id="ledgerTotalPaid" style="font-size: 20px;">৳0.00</h4>
                      </div>
                  </div>
              </div>
              <div class="col-md-4">
                  <div class="card border-0 shadow-sm rounded-3">
                      <div class="card-body p-3 text-center">
                          <h6 class="text-slate-500 mb-1" style="font-size: 11px; text-transform: uppercase;">Current Balance</h6>
                          <h4 class="mb-0 fw-bold" id="ledgerBalance" style="font-size: 20px;">৳0.00</h4>
                      </div>
                  </div>
              </div>
          </div>

          <div class="card border-0 shadow-sm rounded-3 mb-3">
              <div class="card-header bg-white border-bottom border-slate-100 py-3">
                  <h6 class="mb-0 text-slate-700" style="font-size: 13px; font-weight: 600;">Add New Payment</h6>
              </div>
              <div class="card-body p-3">
                  <form id="addPaymentForm">
                      <input type="hidden" name="customer_id" id="ledgerCustomerId">
                      <div class="row align-items-center g-3 mb-3">
                          <div class="col-md-3">
                              <label class="form-label text-slate-600 mb-1" style="font-size: 11px;">Payment For</label>
                              <select name="invoice_id" id="addPaymentMonth" class="form-select form-select-sm shadow-none">
                                  <option value="">Advance Payment</option>
                              </select>
                              <input type="hidden" name="for_month" id="paymentForMonthStr">
                          </div>
                          <div class="col-md-3">
                              <label class="form-label text-slate-600 mb-1" style="font-size: 11px;">Discount (৳)</label>
                              <input type="number" step="0.01" class="form-control form-control-sm border-slate-200 shadow-none" name="discount" id="addPaymentDiscount">
                          </div>
                          <div class="col-md-3">
                              <label class="form-label text-slate-600 mb-1" style="font-size: 11px;">Amount (৳)</label>
                              <input type="number" step="0.01" class="form-control form-control-sm border-slate-200 shadow-none" name="amount" id="addPaymentAmount" required>
                          </div>
                          <div class="col-md-3">
                              <div class="form-check mt-3 pt-2">
                                  <input class="form-check-input shadow-none" type="checkbox" name="pay_from_balance" id="payFromBalance" value="1" disabled>
                                  <label class="form-check-label text-slate-600" for="payFromBalance" style="font-size: 11px; font-weight: 500;">
                                      Pay from balance
                                  </label>
                              </div>
                          </div>
                      </div>
                      <div class="row align-items-end g-3">
                          <div class="col-md-4">
                              <label class="form-label text-slate-600 mb-1" style="font-size: 11px;">Payment Date</label>
                              <input type="date" name="payment_date" class="form-control form-control-sm shadow-none" value="<?= date('Y-m-d') ?>" required>
                          </div>
                          <div class="col-md-4">
                              <label class="form-label text-slate-600 mb-1" style="font-size: 11px;">Method</label>
                              <select name="payment_method" class="form-select form-select-sm shadow-none">
                                  <option value="Cash">Cash</option>
                                  <option value="Bkash">Bkash</option>
                                  <option value="Bank Transfer">Bank Transfer</option>
                                  <option value="Other">Other</option>
                              </select>
                          </div>
                          <div class="col-md-4">
                              <button type="submit" class="btn btn-sm btn-primary w-100 shadow-sm" style="font-size: 12px; height: 31px;"><i class="bi bi-plus-circle me-1"></i>Add Payment</button>
                          </div>
                      </div>
                  </form>
              </div>
          </div>

          <div class="row">
              <!-- Invoices Table (Left) -->
              <div class="col-md-6">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                      <h6 class="text-slate-700 mb-0" style="font-size: 13px; font-weight: 600;">Generated Bills</h6>
                      <input type="text" id="searchInvoices" class="form-control form-control-sm w-50 shadow-none" placeholder="Search bills..." style="font-size: 11px;">
                  </div>
                  <div class="table-responsive bg-white rounded-3 shadow-sm border border-slate-200">
                      <table id="ledgerInvoicesTable" class="table table-hover align-middle mb-0" style="font-size: 12px; width:100%;">
                          <thead class="bg-slate-50">
                              <tr>
                                  <th class="border-bottom-0 text-slate-500 py-2">Date</th>
                                  <th class="border-bottom-0 text-slate-500 py-2">Month</th>
                                  <th class="border-bottom-0 text-slate-500 py-2">Amount</th>
                                  <th class="border-bottom-0 text-slate-500 py-2 text-end">Action</th>
                              </tr>
                          </thead>
                          <tbody id="ledgerInvoicesBody">
                              <!-- Rendered via JS -->
                          </tbody>
                      </table>
                  </div>
              </div>
              
              <!-- Payments Table (Right) -->
              <div class="col-md-6">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                      <h6 class="text-slate-700 mb-0" style="font-size: 13px; font-weight: 600;">Payments Record</h6>
                      <input type="text" id="searchPayments" class="form-control form-control-sm w-50 shadow-none" placeholder="Search payments..." style="font-size: 11px;">
                  </div>
                  <div class="table-responsive bg-white rounded-3 shadow-sm border border-slate-200">
                      <table id="ledgerPaymentsTable" class="table table-hover align-middle mb-0" style="font-size: 12px; width:100%;">
                          <thead class="bg-slate-50">
                              <tr>
                                  <th class="border-bottom-0 text-slate-500 py-2">Date</th>
                                  <th class="border-bottom-0 text-slate-500 py-2">Method</th>
                                  <th class="border-bottom-0 text-slate-500 py-2">Amount</th>
                                  <th class="border-bottom-0 text-slate-500 py-2 text-end">Action</th>
                              </tr>
                          </thead>
                          <tbody id="ledgerPaymentsBody">
                              <!-- Rendered via JS -->
                          </tbody>
                      </table>
                  </div>
              </div>
          </div>
      </div>
    </div>
  </div>
</div>

<!-- Hidden Iframe for Printing -->
<iframe name="../print_frame" id="../print_frame" style="display:none;"></iframe>

<!-- Filter Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="filterOffcanvas" aria-labelledby="filterOffcanvasLabel">
  <div class="offcanvas-header border-bottom border-slate-100 py-3 px-4">
    <h5 class="offcanvas-title text-slate-800" id="filterOffcanvasLabel" style="font-size: 15px; font-weight: 600;"><i class="bi bi-funnel text-primary me-2"></i> Filter Customers</h5>
    <button type="button" class="btn-close shadow-none" data-bs-dismiss="offcanvas" aria-label="Close" style="font-size: 12px;"></button>
  </div>
  <div class="offcanvas-body px-4 py-3">
    <form id="customerFilterForm">
<style>
.filter-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 12px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.02);
    transition: all 0.3s ease;
    height: 100%;
}
.filter-card:hover {
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    transform: translateY(-1px);
}
.filter-icon-box {
    width: 24px;
    height: 24px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
}
.icon-billing { background: #e0f2fe; color: #0284c7; }
.icon-router { background: #f3e8ff; color: #9333ea; }
.icon-nid { background: #ffedd5; color: #ea580c; }
.icon-date { background: #dcfce7; color: #16a34a; }

.simple-switch-checkbox { display: none; }
.simple-switch-label {
    display: inline-block;
    width: 32px;
    height: 18px;
    background: #e2e8f0;
    border-radius: 18px;
    position: relative;
    cursor: pointer;
    transition: all 0.3s ease;
    margin: 0 4px;
    flex-shrink: 0;
}
.simple-switch-knob {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 14px;
    height: 14px;
    background: #ffffff;
    border-radius: 50%;
    transition: all 0.3s cubic-bezier(0.4, 0.0, 0.2, 1);
    box-shadow: 0 1px 2px rgba(0,0,0,0.2);
}
.simple-switch-checkbox:checked ~ .simple-switch-label {
    background: #3b82f6;
}
.simple-switch-checkbox:checked ~ .simple-switch-label .simple-switch-knob {
    left: calc(100% - 16px);
}
.simple-switch-container {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
}
.simple-switch-text {
    font-size: 10px;
    font-weight: 700;
    color: #94a3b8;
    transition: 0.3s;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    flex: 1;
}
.text-left { text-align: right; }
.text-right { text-align: left; }

.simple-switch-checkbox:not(:checked) ~ .text-left {
    color: #0f172a;
}
.simple-switch-checkbox:checked ~ .text-right {
    color: #0f172a;
}
</style>
        <div class="row g-2 mb-3">
            <!-- Billing filter -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box icon-billing"><i class="bi bi-wallet2"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Billing</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="billingNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left">Unpaid</span>
                        <label for="billingNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right">Paid</span>
                    </div>
                </div>
            </div>
            
            <!-- Router status -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box icon-router"><i class="bi bi-router"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Router</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="routerNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left" style="letter-spacing: 0px;">Disable</span>
                        <label for="routerNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Enable</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3">
            <!-- NID Missing -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box icon-nid"><i class="bi bi-person-vcard"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">NID Missing?</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="nidNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                        <label for="nidNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                    </div>
                </div>
            </div>
            
            <!-- Special User -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box" style="background: #fef3c7; color: #d97706;"><i class="bi bi-star-fill"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Special User</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="specialNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                        <label for="specialNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3">
            <!-- Customer Status (Active / Inactive) -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box" style="background: #f1f5f9; color: #475569;"><i class="bi bi-person-slash"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Inactive Customer</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="statusNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left" style="letter-spacing: 0px;">Active</span>
                        <label for="statusNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Inactive</span>
                    </div>
                </div>
            </div>

            <!-- Free Connection (Bill = 0) -->
            <div class="col-6">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box" style="background: #ccfbf1; color: #0d9488;"><i class="bi bi-gift-fill"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Free (৳0 Bill)</h6>
                    </div>
                    <div class="simple-switch-container">
                        <input type="checkbox" id="freeConnNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                        <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                        <label for="freeConnNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                        <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3">
            <!-- Overdue Customer -->
            <div class="col-12">
                <div class="filter-card">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="filter-icon-box" style="background: #fee2e2; color: #dc2626;"><i class="bi bi-exclamation-octagon-fill"></i></div>
                            <div>
                                <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Overdue Customer</h6>
                                <small class="text-slate-400" style="font-size: 10px;">Unpaid &gt; current month bill / previous due</small>
                            </div>
                        </div>
                        <div class="simple-switch-container" style="width: 110px;">
                            <input type="checkbox" id="overdueNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                            <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                            <label for="overdueNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                            <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3">
            <!-- Expired (Disabled Unpaid) -->
            <div class="col-12">
                <div class="filter-card">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="filter-icon-box" style="background: #ffedd5; color: #ea580c;"><i class="bi bi-hourglass-bottom"></i></div>
                            <div>
                                <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Expired (Disabled Unpaid)</h6>
                                <small class="text-slate-400" style="font-size: 10px;">Disabled for unpaid billing after expiry date</small>
                            </div>
                        </div>
                        <div class="simple-switch-container" style="width: 110px;">
                            <input type="checkbox" id="expiredNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                            <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                            <label for="expiredNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                            <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-3">
            <!-- This Month Bill Unpaid -->
            <div class="col-12">
                <div class="filter-card">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="filter-icon-box" style="background: #fce7f3; color: #be185d;"><i class="bi bi-receipt-cutoff"></i></div>
                            <div>
                                <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">This Month Bill Unpaid</h6>
                                <small class="text-slate-400" style="font-size: 10px;">Unpaid generated bill in <?= htmlspecialchars(date('M Y')) ?></small>
                            </div>
                        </div>
                        <div class="simple-switch-container" style="width: 110px;">
                            <input type="checkbox" id="thisMonthUnpaidNeuSwitch" class="simple-switch-checkbox filter-switch-checkbox" data-filtered="false">
                            <span class="simple-switch-text text-left" style="letter-spacing: 0px;">No</span>
                            <label for="thisMonthUnpaidNeuSwitch" class="simple-switch-label"><div class="simple-switch-knob"></div></label>
                            <span class="simple-switch-text text-right" style="letter-spacing: 0px;">Yes</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Expired Date Search -->
        <div class="row g-2 mb-4">
            <div class="col-12">
                <div class="filter-card">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="filter-icon-box icon-date"><i class="bi bi-calendar-event"></i></div>
                        <h6 class="m-0 text-slate-700" style="font-size: 11px; font-weight: 700;">Billing Expired Date</h6>
                    </div>
                    <div class="mb-3">
                        <select id="filterExpireDay" class="form-select form-select-sm border-slate-200 shadow-none" style="font-size: 12px; border-radius: 8px;">
                            <option value="">Today to Next 7 Days (Select Day...)</option>
                            <option value="0">Today (Day 0) &mdash; <?= date('d M Y') ?></option>
                            <option value="1">Day 1 (Tomorrow) &mdash; <?= date('d M Y', strtotime('+1 day')) ?></option>
                            <option value="2">Day 2 &mdash; <?= date('d M Y', strtotime('+2 days')) ?></option>
                            <option value="3">Day 3 &mdash; <?= date('d M Y', strtotime('+3 days')) ?></option>
                            <option value="4">Day 4 &mdash; <?= date('d M Y', strtotime('+4 days')) ?></option>
                            <option value="5">Day 5 &mdash; <?= date('d M Y', strtotime('+5 days')) ?></option>
                            <option value="6">Day 6 &mdash; <?= date('d M Y', strtotime('+6 days')) ?></option>
                            <option value="7">Day 7 &mdash; <?= date('d M Y', strtotime('+7 days')) ?></option>
                            <option value="0-7">All Next 7 Days (Today &ndash; Day 7)</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="position-relative flex-grow-1">
                            <label class="position-absolute top-0 start-0 ms-2 bg-white px-1 text-slate-400" style="font-size: 10px; transform: translateY(-50%); z-index: 1;">From</label>
                            <input type="date" class="form-control form-control-sm border-slate-200 shadow-none py-2 px-2" id="filterDateFrom" style="font-size: 12px; border-radius: 8px;">
                        </div>
                        <div class="text-slate-300"><i class="bi bi-arrow-right"></i></div>
                        <div class="position-relative flex-grow-1">
                            <label class="position-absolute top-0 start-0 ms-2 bg-white px-1 text-slate-400" style="font-size: 10px; transform: translateY(-50%); z-index: 1;">To</label>
                            <input type="date" class="form-control form-control-sm border-slate-200 shadow-none py-2 px-2" id="filterDateTo" style="font-size: 12px; border-radius: 8px;">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
  </div>
  <div class="offcanvas-footer border-top border-slate-100 py-3 px-4 bg-light d-flex gap-2">
      <button type="button" class="btn btn-sm btn-white border-slate-200 shadow-sm w-50" id="resetFilterBtn" style="font-size: 12px; font-weight: 500; color: #475569;">Reset</button>
      <button type="button" class="btn btn-sm bg-primary text-white shadow-sm w-50" id="applyFilterBtn" style="font-size: 12px; font-weight: 500;">Apply Filters</button>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script>
$(document).ready(function() {
    // Run automated billing engine in the background silently
    $.get('../ajax/auto_generate_bills.php', function(res) {
        if (res.status === 'success' && res.generated > 0) {
            console.log('Automated Billing Engine: Generated ' + res.generated + ' new bills.');
            // Optionally reload to update balances if bills were generated
            // location.reload();
        }
    });

    var statFilterVal = (new URLSearchParams(window.location.search)).get('stat_filter') || '';
    if (statFilterVal) {
        $('.customer-stat-card[data-filter="' + statFilterVal + '"]').addClass('active-filter');
    }
    var hasActionCol = $('#customerTable thead th').length > 8;
    var table = $('#customerTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        deferRender: true,
        searchDelay: 250,
        pageLength: 10,
        order: [],
        columnDefs: [
            { orderable: false, targets: hasActionCol ? [0, 8] : [0] }
        ],
        ajax: {
            url: '../ajax/get_customers_dt.php',
            type: 'POST',
            data: function(d) {
                d.stat_filter = statFilterVal;
                d.expiry_filter = <?= json_encode($expiry_filter) ?>;
                d.action_mode = 'ledger_only';
                d.filter_billing = ($('#billingNeuSwitch').attr('data-filtered') === 'true') ? ($('#billingNeuSwitch').is(':checked') ? 'Paid' : 'Unpaid') : '';
                d.filter_router  = ($('#routerNeuSwitch').attr('data-filtered') === 'true') ? ($('#routerNeuSwitch').is(':checked') ? 'Enabled' : 'Disabled') : '';
                d.filter_nid     = ($('#nidNeuSwitch').attr('data-filtered') === 'true') ? ($('#nidNeuSwitch').is(':checked') ? 'Yes' : 'No') : '';
                d.filter_special = ($('#specialNeuSwitch').attr('data-filtered') === 'true') ? ($('#specialNeuSwitch').is(':checked') ? 'Yes' : 'No') : '';
                d.filter_status     = ($('#statusNeuSwitch').attr('data-filtered') === 'true') ? ($('#statusNeuSwitch').is(':checked') ? 'Inactive' : 'Active') : '';
                d.filter_free_conn  = ($('#freeConnNeuSwitch').attr('data-filtered') === 'true') ? ($('#freeConnNeuSwitch').is(':checked') ? 'Yes' : 'No') : '';
                d.filter_overdue    = ($('#overdueNeuSwitch').attr('data-filtered') === 'true') ? ($('#overdueNeuSwitch').is(':checked') ? 'Yes' : 'No') : '';
                d.filter_expired    = ($('#expiredNeuSwitch').attr('data-filtered') === 'true') ? ($('#expiredNeuSwitch').is(':checked') ? 'Yes' : 'No') : '';
                d.filter_expire_day = $('#filterExpireDay').val() || '';
                d.filter_date_from = $('#filterDateFrom').val() || '';
                d.filter_date_to   = $('#filterDateTo').val() || '';
            }
        }
    });

    // Bottom Stat Cards Click Filter
    $(document).on('click', '.customer-stat-card', function() {
        var filterVal = $(this).data('filter') || '';
        if ($(this).hasClass('active-filter') || !filterVal) {
            $('.customer-stat-card').removeClass('active-filter');
            statFilterVal = '';
        } else {
            $('.customer-stat-card').removeClass('active-filter');
            $(this).addClass('active-filter');
            statFilterVal = filterVal;
        }
        table.draw();
    });

    // Debounced Toolbar Search
    var searchTimer = null;
    $('#searchCustomer').on('input', function() {
        var val = this.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function() {
            table.search(val).draw();
        }, 220);
    });

    // Track switch interaction for filtering
    $('.filter-switch-checkbox').on('change', function() {
        $(this).attr('data-filtered', 'true');
    });

    $('#applyFilterBtn').on('click', function() {
        table.draw();
        var offcanvasElement = document.getElementById('filterOffcanvas');
        var offcanvas = bootstrap.Offcanvas.getInstance(offcanvasElement);
        if (offcanvas) offcanvas.hide();
    });

    $('#filterExpireDay').on('change', function() {
        if ($(this).val() !== '') {
            $('#filterDateFrom, #filterDateTo').val('');
        }
    });
    $('#filterDateFrom, #filterDateTo').on('change', function() {
        if ($(this).val() !== '') {
            $('#filterExpireDay').val('');
        }
    });

    $('#resetFilterBtn').on('click', function() {
        $('#customerFilterForm')[0].reset();
        $('.filter-switch-checkbox').attr('data-filtered', 'false');
        $('#filterExpireDay').val('');
        table.draw();
    });

    // Router Status Async Check
    var routerStatuses = {};
    
    function updateRouterBadges() {
        $('.router-status-badge').each(function() {
            var uname = $(this).data('username');
            if (routerStatuses[uname] !== undefined) {
                var rstatus = routerStatuses[uname];
                if (rstatus === 'Enabled') {
                    $(this).html('<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 10px;"><i class="bi bi-router"></i> Enabled</span>');
                } else {
                    $(this).html('<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size: 10px;"><i class="bi bi-router"></i> Disabled</span>');
                }
            } else {
                $(this).html('<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size: 10px;" title="Not found on router"><i class="bi bi-router"></i> Not Found</span>');
            }
        });
    }

    // On-Demand Router Sync Button Handler
    $('#syncRouterBtn').on('click', function() {
        var $btn = $(this);
        var $icon = $('#syncRouterIcon');
        var $text = $('#syncRouterText');
        
        $btn.prop('disabled', true);
        $icon.removeClass('bi-arrow-repeat').addClass('spinner-border spinner-border-sm');
        $text.text('Syncing...');
        
        $.ajax({
            url: '../ajax/sync_mikrotik_status.php',
            type: 'POST',
            dataType: 'json',
            success: function(res) {
                $btn.prop('disabled', false);
                $icon.removeClass('spinner-border spinner-border-sm').addClass('bi-arrow-repeat');
                $text.text('Sync Router');
                
                if (res.status === 'success') {
                    showToast('success', res.message);
                    if (res.router_statuses) {
                        routerStatuses = res.router_statuses;
                        updateRouterBadges();
                    }
                } else {
                    showToast('error', res.message || 'Failed to sync with router.');
                }
            },
            error: function() {
                $btn.prop('disabled', false);
                $icon.removeClass('spinner-border spinner-border-sm').addClass('bi-arrow-repeat');
                $text.text('Sync Router');
                showToast('error', 'Network error while connecting to router sync service.');
            }
        });
    });
table.on('draw', function() {
        if (Object.keys(routerStatuses).length > 0) {
            updateRouterBadges();
        }
    });

    // Handle CSV Preview
    $('#importClientForm').on('submit', function(e) {
        e.preventDefault();
        
        let formData = new FormData(this);
        formData.append('action', 'preview');
        
        $.ajax({
            url: '../ajax/import_customers.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                let res = typeof response === 'object' ? response : JSON.parse(response);
                if(res.success) {
                    $('#importClientModal').modal('hide');
                    $('#previewImportModal').modal('show');
                    
                    $('#readyCount').text(res.ready.length);
                    $('#skippedCount').text(res.skipped.length);
                    
                    let readyHtml = res.ready.map(r => `<div><i class="bi bi-check text-success"></i> ${r.name} (${r.username})</div>`).join('');
                    if(!readyHtml) readyHtml = '<div class="text-muted">None</div>';
                    $('#readyList').html(readyHtml);
                    
                    let skippedHtml = res.skipped.map(s => `<div><i class="bi bi-x text-danger"></i> ${s.name} (${s.username}) - ${s.reason}</div>`).join('');
                    if(!skippedHtml) skippedHtml = '<div class="text-muted">None</div>';
                    $('#skippedList').html(skippedHtml);
                    
                    if(res.ready.length === 0) {
                        $('#confirmImportBtn').prop('disabled', true);
                    } else {
                        $('#confirmImportBtn').prop('disabled', false);
                    }
                } else {
                    alert('Error: ' + res.message);
                }
            },
            error: function() {
                alert('An error occurred during preview.');
            }
        });
    });

    // Handle Confirm Import
    $('#confirmImportBtn').on('click', function() {
        let formData = new FormData($('#importClientForm')[0]);
        formData.append('action', 'import');
        
        $(this).html('<i class="bi bi-hourglass-split"></i> Importing...').prop('disabled', true);
        
        $.ajax({
            url: '../ajax/import_customers.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                let res = typeof response === 'object' ? response : JSON.parse(response);
                if(res.success) {
                    alert(res.message);
                    location.reload();
                } else {
                    alert('Error: ' + res.message);
                    $('#confirmImportBtn').html('<i class="bi bi-check2-circle"></i> Confirm Import').prop('disabled', false);
                }
            },
            error: function() {
                alert('An error occurred during import.');
                $('#confirmImportBtn').html('<i class="bi bi-check2-circle"></i> Confirm Import').prop('disabled', false);
            }
        });
    });
    // View Ledger Modal — use delegation so it works on all DataTable pages
    $(document).on('click', '.view-ledger', function() {
        var customerId = $(this).data('id');
        $('#ledgerCustomerId').val(customerId);
        loadLedger(customerId);
        $('#ledgerModal').modal('show');
    });

    function loadLedger(customerId) {
        $.ajax({
            url: '../ajax/get_ledger.php',
            type: 'GET',
            data: { id: customerId },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    $('#ledgerClientName').text(response.data.name);
                    $('#ledgerTotalBilled').text('৳' + response.data.total_billed);
                    $('#ledgerTotalPaid').text('৳' + response.data.total_paid);
                    
                    var bal = parseFloat(response.data.balance);
                    var $balEl = $('#ledgerBalance');
                    $balEl.text((bal >= 0 ? '+' : '') + '৳' + bal.toFixed(2));
                    $balEl.removeClass('text-success text-danger').addClass(bal > 0 ? 'text-success' : (bal < 0 ? 'text-danger' : 'text-slate-700'));
                    
                    // Destroy existing DataTables if any
                    if ($.fn.DataTable.isDataTable('#ledgerInvoicesTable')) {
                        $('#ledgerInvoicesTable').DataTable().destroy();
                    }
                    if ($.fn.DataTable.isDataTable('#ledgerPaymentsTable')) {
                        $('#ledgerPaymentsTable').DataTable().destroy();
                    }
                    
                    // Set Mikrotik Switch
                    $('#ledgerMikrotikSwitch').prop('checked', response.data.pppoe_status === 'enable');

                    // Populate Customer Info
                    $('#ledgerCustName').text(response.data.name || '-');
                    $('#ledgerCustPhone').text(response.data.phone || '-');
                    $('#ledgerCustNid').text(response.data.nid_no || '-');
                    var fullAddress = response.data.address || '';
                    if (response.data.subarea_name) {
                        fullAddress += (fullAddress ? ', ' : '') + response.data.subarea_name;
                    }
                    if (response.data.area_name) {
                        fullAddress += (fullAddress ? ', ' : '') + response.data.area_name;
                    }
                    $('#ledgerCustAddress').text(fullAddress || '-');
                    $('#ledgerCustUsername').text(response.data.username || '-');
                    $('#ledgerCustPassword').text(response.data.password || '-');
                    var onuDisplay = response.data.onu_sn || '-';
                    if (response.data.onu_sn && response.data.onu_submitted_by) {
                        onuDisplay += ' <span class="badge bg-light text-slate-500 border border-slate-200 ms-1 fw-normal" style="font-size: 9px;" title="Submitted by: ' + response.data.onu_submitted_by + '"><i class="bi bi-person me-1"></i>' + response.data.onu_submitted_by + '</span>';
                    }
                    $('#ledgerCustOnu').html(onuDisplay);
                    $('#ledgerCustPackage').text(response.data.package_name || '-');
                    $('#ledgerCustPrice').text(response.data.package_price || '0.00');
                    $('#ledgerCustDiscount').text(response.data.discount || '0.00');
                    $('#ledgerCustConnDate').text(response.data.connection_date || '-');
                    $('#ledgerCustBillDate').text(response.data.billing_date || '-');
                    $('#ledgerCustCycleDate').text(response.data.payment_cycle_date || '-');

                    // Set Promise Date & Time Pill
                    if (typeof promiseCtrl !== 'undefined' && promiseCtrl) {
                        promiseCtrl.setFromServer(response.data.promise_date || '');
                    }

                    // Populate Invoices Table and Dropdown
                    var invoicesHtml = '';
                    var dropdownHtml = '<option value="">Advance Payment</option>';
                    if (response.data.invoices && response.data.invoices.length > 0) {
                        $.each(response.data.invoices, function(i, item) {
                            var statusBadge = '';
                            if (item.status === 'Paid') {
                                statusBadge = ' <span class="badge bg-success ms-1" style="font-size: 10px;">Paid</span>';
                            } else if (item.status === 'Partial') {
                                statusBadge = ' <span class="badge ms-1" style="background-color: #fd7e14; font-size: 10px;">Partial</span>';
                            }
                            
                            var amountDisplay = '-৳' + parseFloat(item.amount).toFixed(2);
                            if (item.status === 'Partial') {
                                amountDisplay += ' <span class="text-danger d-block mt-1" style="font-size: 10px; font-weight: 600;">(Due: ৳' + parseFloat(item.due_amount).toFixed(2) + ')</span>';
                            }

                            invoicesHtml += '<tr>';
                            invoicesHtml += '<td class="text-slate-700 py-1">' + item.date_val + '</td>';
                            invoicesHtml += '<td class="text-slate-600 py-1"><span class="badge bg-danger text-white" style="font-weight: 500;">' + item.description + '</span>' + statusBadge + '</td>';
                            invoicesHtml += '<td class="text-danger fw-bold py-1" style="line-height: 1.2;">' + amountDisplay + '</td>';
                            invoicesHtml += '<td class="text-end py-1">';
                            invoicesHtml += '<div class="btn-group">';
                            invoicesHtml += '<a href="../print_invoice.php?id=' + item.id + '&format=pos" target="_blank" class="btn btn-sm btn-light border-slate-200 text-slate-600" title="Print POS Receipt" style="font-size: 11px; padding: 2px 6px;"><i class="bi bi-receipt"></i></a>';
                            invoicesHtml += '<a href="../print_invoice.php?id=' + item.id + '&format=general" target="_blank" class="btn btn-sm btn-light border-slate-200 text-slate-600" title="Print A4 Invoice" style="font-size: 11px; padding: 2px 6px;"><i class="bi bi-printer"></i></a>';
                            invoicesHtml += '</div>';
                            invoicesHtml += '</td>';
                            invoicesHtml += '</tr>';
                            
                            if (item.status === 'Unpaid' || item.status === 'Partial') {
                                var amountToPay = item.status === 'Partial' ? item.due_amount : item.amount;
                                dropdownHtml += '<option value="' + item.id + '" data-amount="' + amountToPay + '" data-desc="' + item.description + '">' + item.description + '</option>';
                            }
                        });
                    }
                    $('#ledgerInvoicesBody').html(invoicesHtml);
                    $('#addPaymentMonth').html(dropdownHtml);

                    // Populate Payments Table
                    var paymentsHtml = '';
                    if (response.data.payments && response.data.payments.length > 0) {
                        $.each(response.data.payments, function(i, item) {
                            var monthBadge = item.for_month ? ' <small class="text-muted">(' + item.for_month + ')</small>' : '';
                            paymentsHtml += '<tr>';
                            paymentsHtml += '<td class="text-slate-700 py-1">' + item.date_val + '</td>';
                            paymentsHtml += '<td class="text-slate-600 py-1"><span class="badge bg-secondary text-white" style="font-weight: 500;">' + item.description + '</span>' + monthBadge + '</td>';
                            
                            var amtDisplay = '+৳' + parseFloat(item.amount).toFixed(2);
                            if (parseFloat(item.discount) > 0) {
                                amtDisplay += '<br><small class="text-danger">Disc: ৳' + parseFloat(item.discount).toFixed(2) + '</small>';
                            }
                            paymentsHtml += '<td class="text-success fw-bold py-1">' + amtDisplay + '</td>';
                            
                            paymentsHtml += '<td class="text-end py-1">';
                            paymentsHtml += '<div class="btn-group">';
                            paymentsHtml += '<a href="../print_receipt.php?id=' + item.id + '&format=pos" target="_blank" class="btn btn-sm btn-light border-slate-200 text-slate-600" title="Print POS Receipt" style="font-size: 11px; padding: 2px 6px;"><i class="bi bi-receipt"></i></a>';
                            paymentsHtml += '<a href="../print_receipt.php?id=' + item.id + '&format=general" target="_blank" class="btn btn-sm btn-light border-slate-200 text-slate-600" title="Print A4 Receipt" style="font-size: 11px; padding: 2px 6px;"><i class="bi bi-printer"></i></a>';
                            paymentsHtml += '</div>';
                            paymentsHtml += '</td>';
                            paymentsHtml += '</tr>';
                        });
                    }
                    $('#ledgerPaymentsBody').html(paymentsHtml);

                    // Initialize DataTables
                    var dtOptions = {
                        "pageLength": 5,
                        "lengthChange": false,
                        "order": []
                    };
                    var dtInvoices = $('#ledgerInvoicesTable').DataTable(dtOptions);
                    var dtPayments = $('#ledgerPaymentsTable').DataTable(dtOptions);
                    
                    // Custom Search
                    $('#searchInvoices').off('keyup').on('keyup', function() {
                        dtInvoices.search(this.value).draw();
                    });
                    $('#searchPayments').off('keyup').on('keyup', function() {
                        dtPayments.search(this.value).draw();
                    });
                } else {
                    showToast('error', response.message);
                }
            }
        });
    }

    // Auto-fill amount based on selected billing month
    $('#addPaymentMonth').on('change', function() {
        var amt = $(this).find('option:selected').data('amount');
        var desc = $(this).find('option:selected').data('desc');
        var $payFromBalance = $('#payFromBalance');
        
        $('#addPaymentDiscount').val(''); // Reset discount
        $('#addPaymentMonth').data('original-amount', amt);

        if (amt) {
            $('#addPaymentAmount').val(amt);
            $('#paymentForMonthStr').val(desc);
            $payFromBalance.prop('disabled', false);
        } else {
            $('#addPaymentAmount').val('');
            $('#paymentForMonthStr').val('');
            $payFromBalance.prop('checked', false).prop('disabled', true);
        }
    });

    $('#addPaymentDiscount').on('input', function() {
        var disc = parseFloat($(this).val()) || 0;
        var originalAmt = parseFloat($('#addPaymentMonth').data('original-amount'));
        if (!isNaN(originalAmt)) {
            var newAmt = originalAmt - disc;
            $('#addPaymentAmount').val(newAmt > 0 ? newAmt : 0);
        }
    });

    // Add Payment Form
    $('#addPaymentForm').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type="submit"]');
        $btn.html('<span class="spinner-border spinner-border-sm"></span>').prop('disabled', true);
        
        $.ajax({
            url: '../ajax/add_payment.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                $btn.html('<i class="bi bi-plus-circle me-1"></i>Add Payment').prop('disabled', false);
                if (response.status === 'success') {
                    showToast('success', response.message);
                    $('#addPaymentForm')[0].reset();
                    $('#addPaymentForm input[name="payment_date"]').val(new Date().toISOString().split('T')[0]);
                    loadLedger($('#ledgerCustomerId').val());
                    // We also need to reload page to update the main datatable balance if it's shown there, but ledger is fine for now
                } else {
                    showToast('error', response.message);
                }
            }
        });
    });

    // Mikrotik Switch Toggle
    $('#ledgerMikrotikSwitch').on('change', function() {
        var customerId = $('#ledgerCustomerId').val();
        var isEnabled = $(this).is(':checked');
        var action = isEnabled ? 'enable' : 'disable';
        var $switch = $(this);
        
        $switch.prop('disabled', true);
        
        $.ajax({
            url: '../ajax/toggle_mikrotik_status.php',
            type: 'POST',
            data: { id: customerId, action: action },
            dataType: 'json',
            success: function(response) {
                $switch.prop('disabled', false);
                if (response.status === 'success') {
                    showToast('success', response.message);
                } else {
                    showToast('error', response.message);
                    $switch.prop('checked', !isEnabled); // Revert UI
                }
            },
            error: function() {
                $switch.prop('disabled', false);
                $switch.prop('checked', !isEnabled); // Revert UI
                showToast('error', 'Network error while updating Mikrotik status.');
            }
        });
    });

    // ---- Promise Date & Time Flatpickr (Readonly) ----
    var promiseCtrl = window.BillsoftPromisePicker.init({
        ajaxUrl: '../ajax/set_promise_date.php',
        readOnly: true,
        emptyText: 'Not Set'
    });
    function updatePromiseDatePill(dateStr) {
        promiseCtrl.updatePill(dateStr);
    }

    // Edit Customer Modal Logic
    function calculateEditFinalPrice() {
        let original = parseFloat($('#edit_original_price').val()) || 0;
        let discount = parseFloat($('#edit_discount').val()) || 0;
        let final = original - discount;
        $('#edit_package_price').val(final > 0 ? final.toFixed(2) : '0.00');
    }
    $('#edit_discount').on('input', calculateEditFinalPrice);

    $('#edit_package').on('change', function() {
        var price = $(this).find(':selected').data('price');
        if(price) {
            $('#edit_original_price').val(price);
            calculateEditFinalPrice();
        }
    });

    $('#edit_area').on('change', function() {
        var area_id = $(this).val();
        if(area_id) {
            $.post('../ajax/get_subareas.php', { area_id: area_id }, function(res) {
                var html = '<option value="">Select Sub Area...</option>';
                if(res.status === 'success') {
                    $.each(res.data, function(i, v) {
                        html += '<option value="' + v.id + '">' + v.subarea_name + '</option>';
                    });
                }
                $('#edit_subarea').html(html);
                if (window.pendingEditSubarea) {
                    $('#edit_subarea').val(window.pendingEditSubarea);
                    window.pendingEditSubarea = null;
                }
            }, 'json');
        } else {
            $('#edit_subarea').html('<option value="">Select Sub Area...</option>');
        }
    });

    $('#edit_router').on('change', function() {
        var router_id = $(this).val();
        if(router_id) {
            $.post('../ajax/get_packages.php', { host_id: router_id }, function(res) {
                var html = '<option value="">Select Package...</option>';
                if(res.status === 'success') {
                    $.each(res.data, function(i, v) {
                        html += '<option value="' + v.id + '" data-price="' + v.price + '">' + v.given_name + ' (৳' + v.price + ')</option>';
                    });
                }
                $('#edit_package').html(html);
                if (window.pendingEditPackage) {
                    $('#edit_package').val(window.pendingEditPackage);
                    var price = $('#edit_package').find(':selected').data('price');
                    $('#edit_original_price').val(price || window.pendingEditPackagePrice);
                    window.pendingEditPackage = null;
                    window.pendingEditPackagePrice = null;
                } else {
                    $('#edit_package_price').val('');
                    $('#edit_original_price').val('');
                }
                calculateEditFinalPrice();
            }, 'json');
        } else {
            $('#edit_package').html('<option value="">Select Package...</option>');
            $('#edit_package_price').val('');
            $('#edit_original_price').val('');
        }
    });

    $(document).on('click', '.edit-customer', function() {
        var customerId = $(this).data('id');
        $.get('../ajax/get_customer.php?id=' + customerId, function(res) {
            if (res.status === 'success') {
                var data = res.data;
                $('#edit_customer_id').val(data.id);
                $('#edit_name').val(data.name);
                $('#edit_phone').val(data.phone);
                $('#edit_email').val(data.email);
                $('#edit_onu').val(data.onu_sn);
                $('#edit_area').val(data.area_id);
                
                // Load subareas
                if(data.area_id) {
                    window.pendingEditSubarea = data.subarea_id;
                    $('#edit_area').trigger('change');
                } else {
                    $('#edit_subarea').html('<option value="">Select Sub Area...</option>');
                }
                
                $('#edit_address').val(data.address);
                $('#edit_nid').val(data.nid_no);
                $('#edit_router').val(data.router_id);
                
                // Load packages
                if(data.router_id) {
                    window.pendingEditPackage = data.package_id;
                    window.pendingEditPackagePrice = data.package_price;
                    $('#edit_router').trigger('change');
                } else {
                    $('#edit_package').html('<option value="">Select Package...</option>');
                }
                
                $('#edit_username').val(data.username);
                $('#edit_password').val(data.password);
                $('#edit_discount').val(data.discount);
                $('#edit_package_price').val(data.package_price);
                $('#edit_connection_date').val(data.connection_date);
                $('#edit_billing_date').val(data.billing_date);
                $('#edit_payment_cycle_date').val(data.payment_cycle_date);
                $('#edit_client_note').val(data.note);
                $('#edit_is_special').prop('checked', data.is_special == 1);
                
                $('#editCustomerModal').modal('show');
            } else {
                showToast('error', res.message);
            }
        });
    });

    $('#editCustomerForm').on('submit', function(e) {
        e.preventDefault();
        var btn = $('#saveEditCustomerBtn');
        btn.prop('disabled', true).html('<i class="bi bi-hourglass-split"></i> Saving...');
        $.ajax({
            url: '../ajax/edit_customer.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                btn.prop('disabled', false).html('<i class="bi bi-save"></i> Save Changes');
                if(res.status === 'success') {
                    if (typeof window.billsoftAfterCustomerUpdate === 'function') {
                        window.billsoftAfterCustomerUpdate(res, '../');
                    } else {
                        showToast('success', res.message);
                        if (typeof table !== 'undefined' && table && table.ajax) table.ajax.reload(null, false);
                    }
                } else {
                    showToast('error', res.message);
                }
            },
            error: function() {
                btn.prop('disabled', false).html('<i class="bi bi-save"></i> Save Changes');
                showToast('error', 'Network error.');
            }
        });
    });

});
</script>
