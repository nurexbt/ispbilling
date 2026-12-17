<?php
$ce_base = isset($base_path) ? $base_path : '';

$ce_routers = [];
$rRes = @$conn->query("SELECT id, device_name, ip_address FROM host_tbl WHERE is_disabled = 0 ORDER BY device_name ASC");
if ($rRes) {
    while ($r = $rRes->fetch_assoc()) {
        $ce_routers[] = $r;
    }
}

$ce_areas = [];
$aRes = @$conn->query("SELECT id, area_name FROM area_tbl ORDER BY area_name ASC");
if ($aRes) {
    while ($a = $aRes->fetch_assoc()) {
        $ce_areas[] = $a;
    }
}

$defaultFrom = date('Y-m-01');
$defaultTo   = date('Y-m-d');
?>

<div class="container-fluid pt-2">
    <!-- Filter & Date Range Card -->
    <div class="dashboard-card p-3 border-0 shadow-sm mb-3" style="border-radius: 14px;">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2.5 pb-2 border-bottom border-slate-100">
            <div class="d-flex align-items-center gap-2">
                <div class="bg-danger bg-opacity-10 text-danger rounded-circle d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                    <i class="bi bi-calendar-x-fill"></i>
                </div>
                <div>
                    <h6 class="fw-bold text-slate-800 mb-0" style="font-size: 14px;">Custom Billing Expiry Check &amp; Router Disable</h6>
                    <small class="text-slate-500" style="font-size: 11px;">Select any billing date or date range (e.g. 1st to 10th) to preview and expire customers who are still unpaid today.</small>
                </div>
            </div>
            <!-- Quick Date Presets -->
            <div class="d-flex flex-wrap gap-1" id="cePresetBar">
                <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5 ce-preset-btn" data-preset="1-10">1st – 10th</button>
                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 ce-preset-btn" data-preset="11-20">11th – 20th</button>
                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 ce-preset-btn" data-preset="21-end">21st – End</button>
                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 ce-preset-btn" data-preset="yesterday">Yesterday</button>
                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 ce-preset-btn" data-preset="today">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2.5 ce-preset-btn" data-preset="1-today">1st – Today</button>
            </div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size: 11.5px;">Billing From Date</label>
                <input type="date" id="ceDateFrom" class="form-control form-control-sm shadow-none border-slate-200" value="<?= htmlspecialchars($defaultFrom) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size: 11.5px;">Billing To Date</label>
                <input type="date" id="ceDateTo" class="form-control form-control-sm shadow-none border-slate-200" value="<?= htmlspecialchars($defaultTo) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size: 11.5px;">Router (Optional)</label>
                <select id="ceRouterFilter" class="form-select form-select-sm shadow-none border-slate-200">
                    <option value="0">All Active Routers</option>
                    <?php foreach ($ce_routers as $r): ?>
                    <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['device_name']) ?> (<?= htmlspecialchars($r['ip_address']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size: 11.5px;">Area (Optional)</label>
                <select id="ceAreaFilter" class="form-select form-select-sm shadow-none border-slate-200">
                    <option value="0">All Areas</option>
                    <?php foreach ($ce_areas as $a): ?>
                    <option value="<?= (int)$a['id'] ?>"><?= htmlspecialchars($a['area_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex flex-column justify-content-center gap-1">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input shadow-none" type="checkbox" id="ceRespectSpecial" checked>
                    <label class="form-check-label text-slate-600 fw-semibold" for="ceRespectSpecial" style="font-size: 11px;">Skip Special Users</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input shadow-none" type="checkbox" id="ceRespectPromise" checked>
                    <label class="form-check-label text-slate-600 fw-semibold" for="ceRespectPromise" style="font-size: 11px;" title="Skips customers whose promise date is still active today OR falls outside the selected date range">Skip Promise Outside Range</label>
                </div>
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="button" id="cePreviewBtn" class="btn btn-sm btn-primary fw-semibold shadow-sm py-2">
                    <i class="bi bi-search me-1"></i> Check Expiry
                </button>
            </div>
        </div>
    </div>

    <!-- Summary Stat Cards -->
    <div class="row g-2.5 mb-3">
        <div class="col-6 col-lg-3">
            <div class="dashboard-card p-3 border-0 shadow-sm h-100 d-flex align-items-center" style="border-left: 4px solid #dc2626 !important; border-radius: 12px; background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%);">
                <div class="bg-white rounded-circle d-flex align-items-center justify-content-center shadow-sm me-3 flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bi bi-router text-danger fs-5"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">To Expire (Unpaid)</div>
                    <div id="ceStatEligible" class="fw-bold text-danger" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dashboard-card p-3 border-0 shadow-sm h-100 d-flex align-items-center" style="border-left: 4px solid #f59e0b !important; border-radius: 12px; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
                <div class="bg-white rounded-circle d-flex align-items-center justify-content-center shadow-sm me-3 flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bi bi-cash-stack text-warning fs-5"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Unpaid Due Total</div>
                    <div id="ceStatDue" class="fw-bold text-warning-emphasis" style="font-size: 20px; line-height: 1.1;">৳0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dashboard-card p-3 border-0 shadow-sm h-100 d-flex align-items-center" style="border-left: 4px solid #16a34a !important; border-radius: 12px; background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);">
                <div class="bg-white rounded-circle d-flex align-items-center justify-content-center shadow-sm me-3 flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bi bi-check2-circle text-success fs-5"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Paid / Advance</div>
                    <div id="ceStatPaid" class="fw-bold text-success" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="dashboard-card p-3 border-0 shadow-sm h-100 d-flex align-items-center" style="border-left: 4px solid #64748b !important; border-radius: 12px; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);">
                <div class="bg-white rounded-circle d-flex align-items-center justify-content-center shadow-sm me-3 flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bi bi-shield-check text-secondary fs-5"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Already Disabled / Skipped</div>
                    <div id="ceStatSkipped" class="fw-bold text-slate-700" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Preview & Execute Table Card -->
    <div class="dashboard-card p-0 border-0 shadow-sm overflow-hidden" style="border-radius: 14px;">
        <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-bottom border-slate-100 gap-2 bg-white">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" id="ceSearchInput" class="toolbar-input" placeholder="Search username, name, router, area..." style="width: 240px;">
                <span id="ceSelectedBadge" class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2.5 py-1.5" style="font-size: 11.5px;">0 selected</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" id="ceExecuteBtn" class="btn btn-sm btn-danger fw-semibold px-3 shadow-sm" disabled>
                    <i class="bi bi-power me-1"></i> Expire Selected on Router
                </button>
            </div>
        </div>

        <div id="ceExecSummaryAlert" class="alert alert-info mx-3 mt-3 mb-0 d-none" style="font-size: 12.5px; border-radius: 10px;"></div>

        <div class="table-responsive">
            <table class="table align-middle mb-0" style="width: 100%;">
                <thead style="background-color: #F8FAFC;">
                    <tr>
                        <th class="border-0 text-slate-500" style="width: 40px; padding: 11px 14px;">
                            <input class="form-check-input shadow-none" type="checkbox" id="ceSelectAll" checked>
                        </th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 11px 14px;">Client Details</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 11px 14px;">Router &amp; Area</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 11px 14px;">Billing Date</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 11px 14px;">Unpaid Due</th>
                        <th class="border-0 text-slate-500 text-end" style="font-size: 11px; padding: 11px 14px;">Result / Status</th>
                    </tr>
                </thead>
                <tbody id="ceTableBody" style="font-size: 12.5px;">
                    <tr>
                        <td colspan="6" class="text-center py-5 text-slate-400">Loading preview...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxUrl = <?= json_encode($ce_base . 'ajax/custom_check_expiry.php') ?>;
    var allRows = [];
    var selectedSet = new Set();
    var lastResultMap = {};

    function esc(s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    }

    function fmtYmd(d) {
        var pad = function(n) { return n < 10 ? '0' + n : '' + n; };
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    function syncSelectedBadge() {
        var n = selectedSet.size;
        $('#ceSelectedBadge').text(n + ' of ' + allRows.length + ' selected');
        $('#ceExecuteBtn').prop('disabled', n === 0);
    }

    function renderTable() {
        var q = $.trim($('#ceSearchInput').val() || '').toLowerCase();
        var filtered = allRows.filter(function(r) {
            if (!q) return true;
            return (r.username || '').toLowerCase().indexOf(q) !== -1
                || (r.name || '').toLowerCase().indexOf(q) !== -1
                || (r.phone || '').toLowerCase().indexOf(q) !== -1
                || (r.router_name || '').toLowerCase().indexOf(q) !== -1
                || (r.area_name || '').toLowerCase().indexOf(q) !== -1;
        });

        if (!filtered.length) {
            $('#ceTableBody').html('<tr><td colspan="6" class="text-center py-5 text-slate-400"><i class="bi bi-check2-circle fs-3 d-block mb-1 text-success opacity-75"></i>No active enabled unpaid customers found in this billing date range.</td></tr>');
            syncSelectedBadge();
            return;
        }

        var html = filtered.map(function(r) {
            var checked = selectedSet.has(r.id) ? 'checked' : '';
            var res = lastResultMap[r.id];
            var statusHtml = '<span class="badge bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-25">Enabled (Pending Expire)</span>';
            if (res) {
                if (res.status === 'disabled') {
                    statusHtml = '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>' + esc(res.message) + '</span>';
                } else {
                    statusHtml = '<span class="badge bg-danger" title="' + esc(res.message) + '"><i class="bi bi-exclamation-triangle me-1"></i>' + esc(res.message) + '</span>';
                }
            }
            var promiseNote = r.promise_date ? '<div class="text-slate-400" style="font-size:10.5px;">Promise expired: ' + esc(r.promise_date) + '</div>' : '';

            return '<tr>'
                + '<td style="padding:10px 14px;"><input class="form-check-input shadow-none ce-row-chk" type="checkbox" value="' + r.id + '" ' + checked + '></td>'
                + '<td style="padding:10px 14px;">'
                + '<div class="fw-bold text-slate-800">' + esc(r.username) + '</div>'
                + '<div class="text-slate-500" style="font-size:11px;">' + esc(r.name) + (r.phone ? ' &bull; ' + esc(r.phone) : '') + '</div>'
                + '</td>'
                + '<td style="padding:10px 14px;">'
                + '<div class="fw-semibold text-slate-700">' + esc(r.router_name || 'N/A') + '</div>'
                + '<div class="text-slate-500" style="font-size:11px;">' + esc(r.area_name || '-') + (r.package_name ? ' &bull; ' + esc(r.package_name) : '') + '</div>'
                + '</td>'
                + '<td style="padding:10px 14px;"><span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace">' + esc(r.billing_date) + '</span>' + promiseNote + '</td>'
                + '<td style="padding:10px 14px;" class="fw-bold text-danger font-monospace">৳' + Number(r.net_due || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>'
                + '<td style="padding:10px 14px;" class="text-end">' + statusHtml + '</td>'
                + '</tr>';
        }).join('');

        $('#ceTableBody').html(html);
        syncSelectedBadge();
    }

    function runPreview(keepResults) {
        if (!keepResults) {
            lastResultMap = {};
            $('#ceExecSummaryAlert').addClass('d-none').empty();
        }
        var $btn = $('#cePreviewBtn');
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Checking...');
        $('#ceTableBody').html('<tr><td colspan="6" class="text-center py-5 text-slate-400"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Checking billing expiry range...</td></tr>');

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                mode: 'preview',
                date_from: $('#ceDateFrom').val(),
                date_to: $('#ceDateTo').val(),
                router_id: $('#ceRouterFilter').val(),
                area_id: $('#ceAreaFilter').val(),
                respect_special: $('#ceRespectSpecial').is(':checked') ? 1 : 0,
                respect_promise: $('#ceRespectPromise').is(':checked') ? 1 : 0
            },
            success: function(res) {
                $btn.prop('disabled', false).html(origHtml);
                if (!res || res.status !== 'success') {
                    if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to check expiry.');
                    $('#ceTableBody').html('<tr><td colspan="6" class="text-center py-4 text-danger">' + esc((res && res.message) || 'Error loading preview') + '</td></tr>');
                    return;
                }
                var st = res.stats || {};
                $('#ceStatEligible').text(st.eligible_count || 0);
                $('#ceStatDue').text('৳' + Number(st.total_due || 0).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 }));
                $('#ceStatPaid').text(st.paid_count || 0);
                $('#ceStatSkipped').text((st.already_disabled || 0) + (st.skipped_special || 0) + (st.skipped_promise || 0));

                allRows = res.customers || [];
                selectedSet = new Set();
                allRows.forEach(function(r) { selectedSet.add(r.id); });
                $('#ceSelectAll').prop('checked', allRows.length > 0);
                renderTable();
            },
            error: function() {
                $btn.prop('disabled', false).html(origHtml);
                if (typeof showToast === 'function') showToast('error', 'Network error while checking expiry.');
            }
        });
    }

    $('.ce-preset-btn').on('click', function() {
        $('.ce-preset-btn').removeClass('btn-primary').addClass('btn-outline-secondary');
        $(this).removeClass('btn-outline-secondary btn-outline-primary').addClass('btn-primary');

        var p = $(this).data('preset');
        var now = new Date();
        var y = now.getFullYear(), m = now.getMonth();
        var pad = function(n) { return n < 10 ? '0' + n : '' + n; };
        var ym = y + '-' + pad(m + 1);

        if (p === '1-10') {
            $('#ceDateFrom').val(ym + '-01');
            $('#ceDateTo').val(ym + '-10');
        } else if (p === '11-20') {
            $('#ceDateFrom').val(ym + '-11');
            $('#ceDateTo').val(ym + '-20');
        } else if (p === '21-end') {
            var lastDay = new Date(y, m + 1, 0).getDate();
            $('#ceDateFrom').val(ym + '-21');
            $('#ceDateTo').val(ym + '-' + pad(lastDay));
        } else if (p === 'yesterday') {
            var yd = new Date(now.getTime() - 86400000);
            var ys = fmtYmd(yd);
            $('#ceDateFrom').val(ys);
            $('#ceDateTo').val(ys);
        } else if (p === 'today') {
            var ts = fmtYmd(now);
            $('#ceDateFrom').val(ts);
            $('#ceDateTo').val(ts);
        } else if (p === '1-today') {
            $('#ceDateFrom').val(ym + '-01');
            $('#ceDateTo').val(fmtYmd(now));
        }
        runPreview(false);
    });

    $('#cePreviewBtn').on('click', function() { runPreview(false); });
    $('#ceSearchInput').on('input', renderTable);

    $('#ceSelectAll').on('change', function() {
        var check = $(this).is(':checked');
        $('#ceTableBody .ce-row-chk').each(function() {
            var id = parseInt($(this).val(), 10);
            $(this).prop('checked', check);
            if (check) selectedSet.add(id);
            else selectedSet.delete(id);
        });
        syncSelectedBadge();
    });

    $(document).on('change', '.ce-row-chk', function() {
        var id = parseInt($(this).val(), 10);
        if ($(this).is(':checked')) selectedSet.add(id);
        else selectedSet.delete(id);
        syncSelectedBadge();
    });

    $('#ceExecuteBtn').on('click', function() {
        var ids = Array.from(selectedSet);
        if (!ids.length) return;
        var df = $('#ceDateFrom').val();
        var dt = $('#ceDateTo').val();

        Swal.fire({
            title: 'Confirm Custom Expiry?',
            html: '<div class="text-start small">'
                + 'This will disable PPPoE on MikroTik &amp; drop active sessions for <strong>' + ids.length + '</strong> unpaid customer(s) with billing dates between <strong>' + esc(df) + '</strong> and <strong>' + esc(dt) + '</strong>.<br><br>'
                + '<span class="text-muted">Customer portal status remains Active (only router PPPoE is disabled).</span>'
                + '</div>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Disable on Router',
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            customClass: {
                popup: 'compact-swal-popup',
                confirmButton: 'btn btn-sm btn-danger px-3',
                cancelButton: 'btn btn-sm btn-secondary px-3'
            },
            buttonsStyling: false
        }).then(function(choice) {
            if (!choice.isConfirmed) return;

            var $btn = $('#ceExecuteBtn');
            var origHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Disabling on Router...');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                dataType: 'json',
                timeout: 180000,
                data: {
                    mode: 'execute',
                    date_from: df,
                    date_to: dt,
                    router_id: $('#ceRouterFilter').val(),
                    area_id: $('#ceAreaFilter').val(),
                    respect_special: $('#ceRespectSpecial').is(':checked') ? 1 : 0,
                    respect_promise: $('#ceRespectPromise').is(':checked') ? 1 : 0,
                    customer_ids: ids.join(',')
                },
                success: function(execRes) {
                    $btn.prop('disabled', false).html(origHtml);
                    if (!execRes || execRes.status !== 'success') {
                        if (typeof showToast === 'function') showToast('error', (execRes && execRes.message) || 'Execution failed.');
                        return;
                    }
                    lastResultMap = {};
                    (execRes.results || []).forEach(function(r) {
                        lastResultMap[r.id] = r;
                    });
                    renderTable();

                    var errList = (execRes.errors && execRes.errors.length)
                        ? '<div class="mt-1 text-danger small">' + execRes.errors.slice(0, 8).map(esc).join('<br>') + '</div>'
                        : '';
                    $('#ceExecSummaryAlert')
                        .removeClass('d-none alert-info alert-warning alert-danger')
                        .addClass((execRes.errors && execRes.errors.length) ? 'alert-warning' : 'alert-success')
                        .html('<strong>' + esc(execRes.message) + '</strong>' + errList);

                    if (typeof showToast === 'function') showToast('success', execRes.message);
                },
                error: function() {
                    $btn.prop('disabled', false).html(origHtml);
                    if (typeof showToast === 'function') showToast('error', 'Network error while executing router expiry.');
                }
            });
        });
    });

    // Load default preview on open
    runPreview(false);
});
</script>
