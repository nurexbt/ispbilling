<?php
/**
 * ajax/get_customers_dt.php
 * DataTables server-side processing for the customer table.
 * Supports: search, sort, pagination, billing/router/nid/special/date filters.
 */
require_once '../includes/db.php';
require_once '../includes/auth.php';
header('Content-Type: application/json');

// ── Auth check ────────────────────────────────────────────────────────────────
if (!has_permission('customer_view')) {
    echo json_encode(['error' => 'Access denied']);
    exit;
}

// ── DataTables params ─────────────────────────────────────────────────────────
$draw   = intval($_POST['draw']   ?? 1);
$start  = max(0, intval($_POST['start']  ?? 0));
$rawLen = intval($_POST['length'] ?? 10);
$length = $rawLen === -1 ? 500 : max(1, min(200, $rawLen));
$search = trim($_POST['search']['value'] ?? '');

// Sort column (default to newest c.id DESC when no sort column is active)
$hasOrder    = !empty($_POST['order'][0]) && isset($_POST['order'][0]['column']);
$orderColIdx = $hasOrder ? intval($_POST['order'][0]['column']) : 0;
$orderDir    = $hasOrder ? (strtolower($_POST['order'][0]['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC') : 'DESC';
$orderableColumns = [
    0 => 'c.id',
    1 => 'c.username',
    2 => 'c.phone',
    3 => 'a.area_name',
    4 => 'p.given_name',
    5 => 'c.billing_date',
    6 => '(c.advance_payment - c.previous_due)',
    7 => '(c.advance_payment - c.previous_due)',
];
$orderBy = $orderableColumns[$orderColIdx] ?? 'c.id';

// ── Custom filter params ──────────────────────────────────────────────────────
$filterBilling   = trim($_POST['filter_billing']    ?? '');   // 'Paid' | 'Unpaid' | ''
$filterRouter    = trim($_POST['filter_router']     ?? '');   // 'Enabled' | 'Disabled' | ''
$filterNid       = trim($_POST['filter_nid']        ?? '');   // 'Yes'(missing) | 'No' | ''
$filterSpecial   = trim($_POST['filter_special']    ?? '');   // 'Yes' | 'No' | ''
$filterStatus    = trim($_POST['filter_status']     ?? '');   // 'Inactive' | 'Active' | ''
$filterFreeConn        = trim($_POST['filter_free_conn']        ?? '');   // 'Yes' | 'No' | ''
$filterOverdue         = trim($_POST['filter_overdue']          ?? '');   // 'Yes' | 'No' | ''
$filterExpired         = trim($_POST['filter_expired']          ?? '');   // 'Yes' | 'No' | ''
$filterThisMonthUnpaid = trim($_POST['filter_this_month_unpaid'] ?? '');  // 'Yes' | 'No' | ''
$filterExpireDay       = trim($_POST['filter_expire_day']       ?? '');   // '0'..'7' | '0-7' | ''
$filterDateFrom        = trim($_POST['filter_date_from']        ?? '');
$filterDateTo          = trim($_POST['filter_date_to']          ?? '');
$statFilter            = trim($_POST['stat_filter']             ?? '');   // 'status-paid' | 'status-unpaid' | 'pppoe-disabled' | 'status-inactive' | 'expired-disabled' | 'special-user' | 'this-month-unpaid' | ''

$expiredDisabledSql = "(c.pppoe_status = 'disable' AND (COALESCE(c.advance_payment, 0) - COALESCE(c.previous_due, 0)) < 0 AND c.billing_date IS NOT NULL AND c.billing_date < CURDATE() AND (c.promise_date IS NULL OR c.promise_date <= NOW()) AND COALESCE(c.is_special_user, 0) = 0)";
$thisMonthUnpaidSql = function_exists('customer_this_month_unpaid_sql')
    ? customer_this_month_unpaid_sql('c')
    : "EXISTS (SELECT 1 FROM invoice_tbl inv WHERE inv.customer_id = c.id AND inv.billing_month IN ('" . date('Y-m') . "', '" . date('F-Y') . "') AND LOWER(COALESCE(inv.status, 'Unpaid')) != 'paid' AND (COALESCE(inv.amount, 0) - COALESCE(inv.paid_amount, 0) - COALESCE(inv.discount, 0)) > 0.009)";
$expiryFilter    = trim($_POST['expiry_filter']     ?? '');   // 'today' | 'tomorrow' | 'next7days' | ''
$actionMode      = trim($_POST['action_mode']       ?? 'dropdown'); // 'dropdown' | 'ledger_only' | 'buttons'

// ── Build WHERE ───────────────────────────────────────────────────────────────
$where = ['1=1'];
$params = [];
$types  = '';

if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(c.name LIKE ? OR c.username LIKE ? OR c.phone LIKE ? OR c.onu_sn LIKE ? OR c.nid_no LIKE ? OR a.area_name LIKE ? OR s.subarea_name LIKE ? OR p.given_name LIKE ?)';
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like]);
    $types .= 'ssssssss';
}

if ($statFilter === 'status-paid') {
    $where[] = '(c.advance_payment - c.previous_due) >= 0';
} elseif ($statFilter === 'status-unpaid') {
    $where[] = '(c.advance_payment - c.previous_due) < 0';
} elseif ($statFilter === 'pppoe-disabled') {
    $where[] = "c.pppoe_status = 'disable'";
} elseif ($statFilter === 'status-inactive') {
    $where[] = "LOWER(COALESCE(c.status, 'Active')) = 'inactive'";
} elseif ($statFilter === 'today-inactive') {
    $where[] = "LOWER(COALESCE(c.status, 'Active')) = 'inactive' AND (c.inactive_date = CURDATE() OR c.inactive_effective_date = CURDATE())";
} elseif ($statFilter === 'special-user') {
    $where[] = 'c.is_special = 1';
} elseif ($statFilter === 'free-connection') {
    $where[] = '(COALESCE(c.package_price, 0) - COALESCE(c.discount, 0)) <= 0';
} elseif ($statFilter === 'expired-disabled') {
    $where[] = $expiredDisabledSql;
} elseif ($statFilter === 'this-month-unpaid') {
    $where[] = $thisMonthUnpaidSql;
}

if ($expiryFilter === 'today') {
    $where[] = 'c.billing_date = CURDATE()';
} elseif ($expiryFilter === 'tomorrow') {
    $where[] = 'c.billing_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)';
} elseif ($expiryFilter === 'next7days') {
    $where[] = 'c.billing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
}

if ($filterBilling === 'Paid') {
    $where[] = '(c.advance_payment - c.previous_due) >= 0';
} elseif ($filterBilling === 'Unpaid') {
    $where[] = '(c.advance_payment - c.previous_due) < 0';
}

if ($filterRouter === 'Enabled') {
    $where[] = "c.pppoe_status != 'disable'";
} elseif ($filterRouter === 'Disabled') {
    $where[] = "c.pppoe_status = 'disable'";
}

if ($filterNid === 'Yes') {    // NID Missing = Yes → nid_no is empty
    $where[] = "(c.nid_no IS NULL OR c.nid_no = '')";
} elseif ($filterNid === 'No') {
    $where[] = "(c.nid_no IS NOT NULL AND c.nid_no != '')";
}

if ($filterSpecial === 'Yes') {
    $where[] = 'c.is_special = 1';
} elseif ($filterSpecial === 'No') {
    $where[] = '(c.is_special IS NULL OR c.is_special = 0)';
}

if ($filterStatus === 'Inactive') {
    $where[] = "LOWER(COALESCE(c.status, 'Active')) = 'inactive'";
} elseif ($filterStatus === 'Active') {
    $where[] = "LOWER(COALESCE(c.status, 'Active')) != 'inactive'";
}

if ($filterFreeConn === 'Yes') {
    $where[] = '(COALESCE(c.package_price, 0) - COALESCE(c.discount, 0)) <= 0';
} elseif ($filterFreeConn === 'No') {
    $where[] = '(COALESCE(c.package_price, 0) - COALESCE(c.discount, 0)) > 0';
}

if ($filterOverdue === 'Yes') {
    $where[] = '(COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0)) > GREATEST(0, COALESCE(c.package_price, 0) - COALESCE(c.discount, 0))';
} elseif ($filterOverdue === 'No') {
    $where[] = '(COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0)) <= GREATEST(0, COALESCE(c.package_price, 0) - COALESCE(c.discount, 0))';
}

if ($filterExpired === 'Yes') {
    $where[] = $expiredDisabledSql;
} elseif ($filterExpired === 'No') {
    $where[] = "NOT {$expiredDisabledSql}";
}

if ($filterThisMonthUnpaid === 'Yes') {
    $where[] = $thisMonthUnpaidSql;
} elseif ($filterThisMonthUnpaid === 'No') {
    $where[] = "NOT {$thisMonthUnpaidSql}";
}

if ($filterExpireDay === '0-7') {
    $where[] = 'c.billing_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
} elseif ($filterExpireDay !== '' && preg_match('/^[0-7]$/', $filterExpireDay)) {
    $dayOffset = intval($filterExpireDay);
    $where[] = 'c.billing_date = DATE_ADD(CURDATE(), INTERVAL ? DAY)';
    $params[] = $dayOffset;
    $types .= 'i';
}

if ($filterDateFrom !== '') {
    $where[] = 'c.billing_date >= ?';
    $params[] = $filterDateFrom;
    $types .= 's';
}
if ($filterDateTo !== '') {
    $where[] = 'c.billing_date <= ?';
    $params[] = $filterDateTo;
    $types .= 's';
}

$whereStr = implode(' AND ', $where);

// ── Base query ────────────────────────────────────────────────────────────────
$baseJoin = "FROM customer_tbl c
    LEFT JOIN area_tbl a    ON c.area_id    = a.id
    LEFT JOIN subarea_tbl s ON c.subarea_id = s.id
    LEFT JOIN host_tbl h    ON c.router_id  = h.id
    LEFT JOIN package_tbl p ON c.package_id = p.id";

// Total records (no filter - fast direct count without joins)
$totalRes = $conn->query("SELECT COUNT(*) AS cnt FROM customer_tbl");
$totalRecords = $totalRes ? intval($totalRes->fetch_assoc()['cnt']) : 0;

// Filtered count & aggregate amounts across ALL matching customers
$curYm    = date('Y-m');
$curAltYm = date('F-Y');
$aggSql = "SELECT
        COUNT(*) AS cnt,
        COALESCE(SUM(GREATEST(0, COALESCE(c.previous_due, 0) - COALESCE(c.advance_payment, 0))), 0) AS net_due_total,
        COALESCE(SUM(GREATEST(0, COALESCE(c.package_price, 0) - COALESCE(c.discount, 0))), 0) AS package_total,
        COALESCE(SUM(COALESCE(tm.unpaid_amt, 0)), 0) AS this_month_unpaid_total
    $baseJoin
    LEFT JOIN (
        SELECT customer_id,
               SUM(GREATEST(0, COALESCE(amount, 0) - COALESCE(paid_amount, 0) - COALESCE(discount, 0))) AS unpaid_amt
        FROM invoice_tbl
        WHERE billing_month IN (?, ?)
          AND LOWER(COALESCE(status, 'Unpaid')) != 'paid'
          AND (COALESCE(amount, 0) - COALESCE(paid_amount, 0) - COALESCE(discount, 0)) > 0.009
        GROUP BY customer_id
    ) tm ON tm.customer_id = c.id
    WHERE $whereStr";

$aggParams = array_merge([$curYm, $curAltYm], $params);
$aggTypes  = 'ss' . $types;
$aggStmt = $conn->prepare($aggSql);
$aggRow = null;
if ($aggStmt) {
    $aggStmt->bind_param($aggTypes, ...$aggParams);
    $aggStmt->execute();
    $aggRow = $aggStmt->get_result()->fetch_assoc();
    $aggStmt->close();
}
$filteredRecords             = intval($aggRow['cnt'] ?? 0);
$filteredDueTotal            = round(floatval($aggRow['net_due_total'] ?? 0), 2);
$filteredPackageTotal        = round(floatval($aggRow['package_total'] ?? 0), 2);
$filteredThisMonthUnpaidTotal = round(floatval($aggRow['this_month_unpaid_total'] ?? 0), 2);

// Data query
$dataSql = "SELECT c.*, a.area_name, s.subarea_name, h.device_name AS router_name, p.given_name AS package_name,
    CASE WHEN c.onu_sn IS NOT NULL AND c.onu_sn != '' AND LOWER(c.onu_sn) NOT LIKE 'customer-%'
         AND EXISTS(SELECT 1 FROM store_tbl st WHERE st.barcode_id = c.onu_sn) THEN 1 ELSE 0 END AS is_store_onu
    $baseJoin
    WHERE $whereStr
    ORDER BY $orderBy $orderDir
    LIMIT ?, ?";
$dataParams = array_merge($params, [$start, $length]);
$dataTypes  = $types . 'ii';

$stmt = $conn->prepare($dataSql);
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$result = $stmt->get_result();

// ── Build rows ────────────────────────────────────────────────────────────────
$data = [];
$i = $start + 1;

while ($row = $result->fetch_assoc()) {
    $balance      = $row['advance_payment'] - $row['previous_due'];
    $isPaid       = $balance >= 0;
    $statusText   = $isPaid ? 'Paid' : 'Unpaid';
    $statusClass  = $isPaid ? 'bg-success' : 'bg-danger';
    $balanceClass = $balance > 0 ? 'text-success fw-bold' : ($balance < 0 ? 'text-danger fw-bold' : 'text-slate-500');
    $balanceFmt   = ($balance >= 0 ? '+' : '') . '৳' . number_format($balance, 2);
    $pppoeDisabled = ($row['pppoe_status'] ?? '') === 'disable';

    // Col 0: #
    $col0 = '<span class="text-slate-500" style="font-size:11px;">' . $i++ . '</span>';

    // Col 1: Client Details
    $specialStar = !empty($row['is_special'])
        ? ' <i class="bi bi-star-fill text-warning ms-1" title="Special User" style="font-size:11px;"></i>' : '';
    $onuInline = !empty($row['onu_sn'])
        ? ' <span class="text-slate-300 mx-1">|</span> <span class="fw-semibold">ONU:</span> ' . htmlspecialchars($row['onu_sn']) : '';
    $col1 = '<div class="text-slate-900" style="font-size:12.5px;font-weight:600;"><span class="fw-semibold text-slate-600">User:</span> ' . htmlspecialchars($row['username']) . $specialStar . '</div>'
          . '<div class="text-slate-600 mt-1" style="font-size:11px;"><span class="fw-semibold">Pass:</span> ' . htmlspecialchars($row['password']) . $onuInline . '</div>'
          . '<div class="text-slate-700 mt-1" style="font-size:11px;"><span class="fw-semibold">Name:</span> ' . htmlspecialchars($row['name']) . '</div>';

    // Col 2: Contact
    $rawPhone = trim((string)($row['phone'] ?? ''));
    $callBtnHtml = $rawPhone !== ''
        ? ' <button type="button" class="btn btn-link p-0 ms-1 text-success align-baseline" onclick="if(window.BillsoftVoipDial) window.BillsoftVoipDial(\'' . htmlspecialchars($rawPhone, ENT_QUOTES) . '\');" title="Call via VoIP Softphone" style="font-size:11.5px;text-decoration:none;"><i class="bi bi-telephone-outbound-fill"></i></button>'
        : '';
    $emailHtml = !empty($row['email'])
        ? '<div class="text-slate-500" style="font-size:11px;"><i class="bi bi-envelope text-slate-400 me-1"></i>' . htmlspecialchars($row['email']) . '</div>' : '';
    $nidHtml = !empty($row['nid_no'])
        ? '<div class="text-slate-500 mt-1" style="font-size:11px;"><i class="bi bi-person-badge text-slate-400 me-1"></i>NID: ' . htmlspecialchars($row['nid_no']) . '</div>' : '';
    $col2 = '<div class="text-slate-700" style="font-size:12px;"><i class="bi bi-telephone text-slate-400 me-1"></i>' . htmlspecialchars($rawPhone) . $callBtnHtml . '</div>'
          . $emailHtml . $nidHtml;

    // Col 3: Location
    $subareaHtml = !empty($row['subarea_name'])
        ? ' <i class="bi bi-chevron-right text-slate-300" style="font-size:10px;"></i> ' . htmlspecialchars($row['subarea_name']) : '';
    $col3 = '<div class="text-slate-700" style="font-size:12px;font-weight:500;">' . htmlspecialchars($row['area_name'] ?? '') . $subareaHtml . '</div>'
          . '<div class="text-slate-500 mt-1" style="font-size:11px;max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="' . htmlspecialchars($row['address'] ?? '') . '">' . htmlspecialchars($row['address'] ?? '') . '</div>';

    // Col 4: Service Details
    $discountHtml = ($row['discount'] > 0)
        ? '<div class="text-success mt-1" style="font-size:10px;font-weight:500;"><i class="bi bi-tag-fill me-1"></i>Discount: ৳' . htmlspecialchars($row['discount']) . '</div>' : '';
    $col4 = '<div class="text-slate-700" style="font-size:12px;"><span class="fw-semibold">Router:</span> ' . htmlspecialchars($row['router_name'] ?? 'N/A') . '</div>'
          . '<div class="text-slate-500" style="font-size:11px;"><span class="fw-semibold">Package:</span> ' . htmlspecialchars($row['package_name'] ?? 'N/A') . ' - ৳' . htmlspecialchars($row['package_price']) . '</div>'
          . $discountHtml;

    // Col 5: Dates
    $col5 = '<div class="text-slate-700" style="font-size:11px;"><span class="fw-semibold">Conn:</span> ' . htmlspecialchars($row['connection_date']) . '</div>'
          . '<div class="text-slate-700 mt-1" style="font-size:11px;"><span class="fw-semibold">Bill:</span> ' . htmlspecialchars($row['billing_date']) . '</div>'
          . '<div class="text-slate-700 mt-1" style="font-size:11px;"><span class="fw-semibold">Cycle:</span> ' . htmlspecialchars($row['payment_cycle_date']) . '</div>';

    // Col 6: Balance
    $col6 = '<div class="' . $balanceClass . '" style="font-size:12px;">' . $balanceFmt . '</div>';

    $routerStatusText = $pppoeDisabled ? 'Disabled' : 'Enabled';
    $routerBadgeClass = $pppoeDisabled ? 'bg-danger bg-opacity-10 text-danger border-danger border-opacity-25' : 'bg-success bg-opacity-10 text-success border-success border-opacity-25';

    // Col 7: Status
    $isInactive = (isset($row['status']) && strcasecmp($row['status'], 'Inactive') === 0);
    $inactiveDateHtml = '';
    if ($isInactive) {
        if (!empty($row['inactive_date'])) {
            $inactiveDateHtml .= '<div class="text-slate-500 mt-1" style="font-size:9.5px;"><i class="bi bi-calendar-check me-1"></i>Set: ' . date('d M Y', strtotime($row['inactive_date'])) . '</div>';
        }
        if (!empty($row['inactive_effective_date'])) {
            $effDue = ($row['inactive_effective_date'] <= date('Y-m-d'));
            $effLabel = ($row['inactive_effective_date'] === date('Y-m-d')) ? 'Move Today' : ('Move: ' . date('d M Y', strtotime($row['inactive_effective_date'])));
            $inactiveDateHtml .= $effDue
                ? '<div class="mt-1"><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size:9.5px;"><i class="bi bi-bell-fill me-1"></i>' . $effLabel . '</span></div>'
                : '<div class="text-slate-500 mt-0.5" style="font-size:9.5px;"><i class="bi bi-calendar-x me-1"></i>' . $effLabel . '</div>';
        }
    }
    $inactiveBadge = $isInactive 
        ? '<div class="mb-1 customer-inactive-badge"><span class="badge bg-secondary text-white px-2 py-1" style="font-size:10.5px;border-radius:4px;font-weight:600;"><i class="bi bi-person-x-fill me-1"></i>Inactive</span>' . $inactiveDateHtml . '</div>' 
        : '';

    $col7 = '<span class="d-none">status-' . strtolower($statusText) . ' ' . ($pppoeDisabled ? 'pppoe-disabled' : 'pppoe-enabled') . ' ' . ($isInactive ? 'status-inactive' : 'status-active') . '</span>'
          . $inactiveBadge
          . '<div class="badge ' . $statusClass . ' text-white px-2 py-1" style="font-size:11px;border-radius:4px;font-weight:500;">' . $statusText . '</div>'
          . '<div class="router-status-badge mt-1" data-username="' . htmlspecialchars($row['username']) . '">'
          . '<span class="badge ' . $routerBadgeClass . ' border" style="font-size:10px;"><i class="bi bi-router"></i> ' . $routerStatusText . '</span>'
          . '</div>';

    // Col 8: Action
    $canEdit      = has_permission('customer_edit');
    $canLedger    = has_permission('customer_ledger');
    $canSupport   = has_permission('support_ticket_view');
    $canSms       = has_permission('customer_view') || has_permission('sms_view') || $canEdit || $canLedger;
    $isOwnerUser  = function_exists('can_access_disconnected_customers') ? can_access_disconnected_customers() : (function_exists('is_owner_portal_user') ? is_owner_portal_user() : false);
    $payableAmt   = max(0, round((float)($row['previous_due'] ?? 0) - (float)($row['advance_payment'] ?? 0), 2));
    $smsBtnAttrs  = 'data-id="' . $row['id'] . '"'
                  . ' data-name="' . htmlspecialchars($row['name'] ?? '', ENT_QUOTES) . '"'
                  . ' data-username="' . htmlspecialchars($row['username'] ?? '', ENT_QUOTES) . '"'
                  . ' data-phone="' . htmlspecialchars($rawPhone, ENT_QUOTES) . '"'
                  . ' data-due="' . htmlspecialchars((string)$payableAmt, ENT_QUOTES) . '"'
                  . ' data-expire="' . htmlspecialchars((string)($row['billing_date'] ?? ''), ENT_QUOTES) . '"';
    $col8 = '';
    if ($actionMode === 'ledger_only') {
        if ($canLedger || $canSms) {
            $col8 = '<div class="d-flex gap-1 justify-content-center">';
            if ($canLedger) {
                $col8 .= '<button type="button" class="btn btn-sm cust-quick-btn cust-quick-ledger view-ledger" data-id="' . $row['id'] . '"><i class="bi bi-wallet2"></i><span>Ledger</span></button>';
            }
            if ($canSms) {
                $col8 .= '<button type="button" class="btn btn-sm cust-quick-btn cust-quick-sms send-customer-sms" ' . $smsBtnAttrs . ' title="Send SMS"><i class="bi bi-chat-dots-fill"></i><span>SMS</span></button>';
            }
            $col8 .= '</div>';
        }
    } elseif ($actionMode === 'buttons') {
        if ($canLedger || $canEdit || $canSms) {
            $col8 = '<div class="d-flex gap-1 justify-content-center">';
            if ($canLedger) {
                $col8 .= '<button type="button" class="btn btn-sm cust-quick-btn cust-quick-ledger view-ledger" data-id="' . $row['id'] . '"><i class="bi bi-wallet2"></i><span>Ledger</span></button>';
            }
            if ($canEdit) {
                $col8 .= '<button type="button" class="btn btn-sm cust-quick-btn cust-quick-update edit-customer" data-id="' . $row['id'] . '" title="Update"><i class="bi bi-pencil-square"></i><span>Update</span></button>';
            }
            if ($canSms) {
                $col8 .= '<button type="button" class="btn btn-sm cust-quick-btn cust-quick-sms send-customer-sms" ' . $smsBtnAttrs . ' title="SMS"><i class="bi bi-chat-dots-fill"></i><span>SMS</span></button>';
            }
            $col8 .= '</div>';
        }
    } elseif ($canEdit || $canLedger || $canSupport || $canSms || ($isOwnerUser && $isInactive)) {
        $ledgerItem  = $canLedger  ? '<li><a href="javascript:void(0)" class="dropdown-item cust-act-item act-ledger view-ledger" data-id="' . $row['id'] . '"><span class="cust-act-ico"><i class="bi bi-wallet2"></i></span><span>Ledger</span></a></li>' : '';
        $editItem    = $canEdit    ? '<li><a href="javascript:void(0)" class="dropdown-item cust-act-item act-update edit-customer" data-id="' . $row['id'] . '"><span class="cust-act-ico"><i class="bi bi-pencil-square"></i></span><span>Update</span></a></li>' : '';
        $smsItem     = $canSms     ? '<li><a href="javascript:void(0)" class="dropdown-item cust-act-item act-sms send-customer-sms" ' . $smsBtnAttrs . '><span class="cust-act-ico"><i class="bi bi-chat-dots-fill"></i></span><span>SMS</span></a></li>' : '';
        $ticketItem  = '<li><a href="javascript:void(0)" class="dropdown-item cust-act-item act-ticket view-tickets" data-id="' . $row['id'] . '" data-name="' . htmlspecialchars($row['name'], ENT_QUOTES) . '" data-username="' . htmlspecialchars($row['username'], ENT_QUOTES) . '"><span class="cust-act-ico"><i class="bi bi-ticket-detailed-fill"></i></span><span>Ticket</span></a></li>';
        $disconnectItem = ($isOwnerUser && $isInactive)
            ? '<li><hr class="dropdown-divider my-1"></li><li><a href="javascript:void(0)" class="dropdown-item cust-act-item act-disconnect move-disconnected-customer" data-id="' . $row['id'] . '" data-name="' . htmlspecialchars($row['name'], ENT_QUOTES) . '" data-username="' . htmlspecialchars($row['username'] ?? '', ENT_QUOTES) . '" data-inactive-date="' . htmlspecialchars($row['inactive_date'] ?? '', ENT_QUOTES) . '" data-effective-date="' . htmlspecialchars($row['inactive_effective_date'] ?? '', ENT_QUOTES) . '" data-onu-sn="' . htmlspecialchars($row['onu_sn'] ?? '', ENT_QUOTES) . '" data-is-store-onu="' . intval($row['is_store_onu'] ?? 0) . '"><span class="cust-act-ico"><i class="bi bi-box-arrow-right"></i></span><span>Move to Disconnected</span></a></li>'
            : '';
        $col8 = '<div class="dropdown d-inline-block">'
              . '<button type="button" class="btn btn-sm customer-action-btn shadow-sm" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" title="Customer Actions"><i class="bi bi-three-dots-vertical"></i></button>'
              . '<ul class="dropdown-menu dropdown-menu-end customer-action-dropdown shadow-lg border-0">'
              . $ledgerItem . $editItem . $smsItem . $ticketItem . $disconnectItem
              . '</ul></div>';
    }

    $data[] = [
        'DT_RowId' => 'row_' . $row['id'],
        0 => $col0,
        1 => $col1,
        2 => $col2,
        3 => $col3,
        4 => $col4,
        5 => $col5,
        6 => $col6,
        7 => $col7,
        8 => $col8,
    ];
}
$stmt->close();

echo json_encode([
    'draw'            => $draw,
    'recordsTotal'    => $totalRecords,
    'recordsFiltered' => $filteredRecords,
    'summary'         => [
        'count'                   => $filteredRecords,
        'total_records'           => $totalRecords,
        'net_due_total'           => $filteredDueTotal,
        'this_month_unpaid_total' => $filteredThisMonthUnpaidTotal,
        'package_total'           => $filteredPackageTotal,
    ],
    'data'            => $data,
]);
