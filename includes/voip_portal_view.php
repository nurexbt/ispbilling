<?php
$voip_ajax_base = isset($base_path) ? $base_path : '';
$initial_dial   = trim($_GET['dial'] ?? '');
$skip_voip_floating_widget = true;
?>
<div class="container-fluid pt-2">
    <!-- Top Summary Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #2563eb !important; border-radius: 12px; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 40px; height: 40px;">
                    <i class="bi bi-telephone fs-5 text-primary"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Total Calls</div>
                    <div id="voipStatTotal" class="fw-bold text-primary" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #16a34a !important; border-radius: 12px; background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 40px; height: 40px;">
                    <i class="bi bi-telephone-inbound fs-5 text-success"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Incoming</div>
                    <div id="voipStatIncoming" class="fw-bold text-success" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #0284c7 !important; border-radius: 12px; background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 40px; height: 40px;">
                    <i class="bi bi-telephone-outbound fs-5" style="color: #0284c7;"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Outgoing</div>
                    <div id="voipStatOutgoing" class="fw-bold" style="font-size: 20px; line-height: 1.1; color: #0369a1;">0</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #dc2626 !important; border-radius: 12px; background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 40px; height: 40px;">
                    <i class="bi bi-telephone-x fs-5 text-danger"></i>
                </div>
                <div>
                    <div class="text-slate-500 text-uppercase fw-bold" style="font-size: 10px;">Missed</div>
                    <div id="voipStatMissed" class="fw-bold text-danger" style="font-size: 20px; line-height: 1.1;">0</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content: Softphone (Left) + Call History (Right) -->
    <div class="row g-3">
        <div class="col-12 col-lg-4 col-xl-3" id="voipPortalDialCol">
            <?php include __DIR__ . '/voip_dialpad_widget.php'; ?>
        </div>

        <div class="col-12 col-lg-8 col-xl-9" id="voipPortalHistoryCol">
            <div class="dashboard-card p-0 border-0 shadow-sm overflow-hidden" style="border-radius: 14px;">
                <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-bottom border-slate-100 gap-2 bg-white">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <input type="text" id="voipHistorySearch" class="toolbar-input" placeholder="Search calls, customer, extension..." style="width: 220px;">
                        <select id="voipDirFilter" class="form-select form-select-sm shadow-none border-slate-200" style="width: auto; font-size: 12px;">
                            <option value="">All Directions</option>
                            <option value="incoming">Incoming</option>
                            <option value="outgoing">Outgoing</option>
                        </select>
                        <select id="voipStatusFilter" class="form-select form-select-sm shadow-none border-slate-200" style="width: auto; font-size: 12px;">
                            <option value="">All Statuses</option>
                            <option value="answered">Answered</option>
                            <option value="missed">Missed</option>
                            <option value="rejected">Rejected</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="voipRefreshHistoryBtn" class="btn btn-sm btn-light border-slate-200 text-slate-700 fw-semibold px-3">
                            <i class="bi bi-arrow-clockwise me-1"></i> Refresh
                        </button>
                        <?php if (!empty($show_voip_settings_link) && function_exists('can_manage_voip_settings') && can_manage_voip_settings()): ?>
                        <a href="<?= htmlspecialchars($voip_settings_url ?? 'voip_settings.php') ?>" class="btn btn-sm btn-primary text-white fw-semibold px-3 text-decoration-none">
                            <i class="bi bi-sliders me-1"></i> VoIP Setup (PBX &amp; Ext)
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="voipCallHistoryTable" style="width: 100%;">
                        <thead style="background-color: #F8FAFC;">
                            <tr>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Date &amp; Time</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Direction</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Number / Customer</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Extension / Agent</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Duration</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 14px;">Status</th>
                                <th class="border-0 text-slate-500 text-end" style="font-size: 11px; padding: 12px 14px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="voipHistoryTbody" style="border-top: 1px solid var(--border-slate-200); font-size: 12px;">
                            <tr><td colspan="7" class="text-center text-slate-400 py-4">Loading call history...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars($voip_ajax_base) ?>assets/js/jssip.min.js?v=<?= @filemtime(__DIR__ . '/../assets/js/jssip.min.js') ?: '3.10.0' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxBase = <?= json_encode($voip_ajax_base) ?>;
    var initialDial = <?= json_encode($initial_dial) ?>;

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function fmtDur(sec) {
        sec = parseInt(sec || 0, 10);
        if (sec <= 0) return '0s';
        var m = Math.floor(sec / 60), s = sec % 60;
        return m > 0 ? (m + 'm ' + s + 's') : (s + 's');
    }

    var allLogs = [];

    function renderLogsTable() {
        var q = $.trim($('#voipHistorySearch').val()).toLowerCase();
        var rows = allLogs.filter(function(r) {
            if (!q) return true;
            return (r.remote_number || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.customer_username || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.customer_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.agent_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.extension || '').toLowerCase().indexOf(q) !== -1;
        });

        var $tb = $('#voipHistoryTbody');
        if (rows.length === 0) {
            $tb.html('<tr><td colspan="7" class="text-center text-slate-400 py-5"><i class="bi bi-telephone-x fs-4 d-block mb-1"></i>No call records found.</td></tr>');
            return;
        }

        var html = rows.map(function(r) {
            var isIn = r.direction === 'incoming';
            var dirBadge = isIn
                ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size:10.5px;"><i class="bi bi-telephone-inbound me-1"></i>Incoming</span>'
                : '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" style="font-size:10.5px;"><i class="bi bi-telephone-outbound me-1"></i>Outgoing</span>';

            var stMap = {
                answered: 'bg-success bg-opacity-10 text-success',
                missed:   'bg-danger bg-opacity-10 text-danger',
                rejected: 'bg-warning bg-opacity-15 text-warning-emphasis',
                failed:   'bg-danger bg-opacity-10 text-danger',
                busy:     'bg-secondary bg-opacity-15 text-secondary'
            };
            var stCls = stMap[r.status] || 'bg-light text-dark';

            var custLine = r.customer_username
                ? '<div class="fw-bold text-slate-800">' + esc(r.customer_username) + ' <span class="fw-normal text-slate-500">(' + esc(r.customer_name) + ')</span></div>'
                : '';

            var noteHtml = r.note ? '<div class="text-primary mt-0.5" style="font-size:10px;"><i class="bi bi-arrow-left-right me-1"></i>' + esc(r.note) + '</div>' : '';

            return '<tr>'
                + '<td style="padding:10px 14px;white-space:nowrap;" class="text-slate-600">' + esc(r.started_at) + '</td>'
                + '<td style="padding:10px 14px;">' + dirBadge + '</td>'
                + '<td style="padding:10px 14px;">' + custLine + '<div class="font-monospace text-slate-700" style="font-size:11.5px;">' + esc(r.remote_number) + '</div></td>'
                + '<td style="padding:10px 14px;"><span class="badge bg-light text-dark border me-1">' + esc(r.extension || '-') + '</span><span class="text-slate-600">' + esc(r.agent_name || '') + '</span></td>'
                + '<td style="padding:10px 14px;" class="font-monospace fw-semibold text-slate-700">' + fmtDur(r.duration_seconds) + '</td>'
                + '<td style="padding:10px 14px;"><span class="badge ' + stCls + '" style="font-size:10.5px;text-transform:capitalize;">' + esc(r.status) + '</span>' + noteHtml + '</td>'
                + '<td style="padding:10px 14px;" class="text-end">'
                + '<button type="button" class="btn btn-sm btn-outline-success py-0 px-2 voip-redial-btn" data-phone="' + esc(r.remote_number) + '" title="Call Again" style="font-size:11px;"><i class="bi bi-telephone-fill"></i> Call</button>'
                + '</td>'
                + '</tr>';
        }).join('');
        $tb.html(html);
    }

    function loadHistory() {
        $.getJSON(ajaxBase + 'ajax/voip_api.php', {
            action: 'get_history',
            direction: $('#voipDirFilter').val(),
            call_status: $('#voipStatusFilter').val()
        }, function(res) {
            if (res && res.status === 'success') {
                if (res.stats) {
                    $('#voipStatTotal').text(res.stats.total || 0);
                    $('#voipStatIncoming').text(res.stats.incoming || 0);
                    $('#voipStatOutgoing').text(res.stats.outgoing || 0);
                    $('#voipStatMissed').text(res.stats.missed || 0);
                }
                allLogs = res.logs || [];
                renderLogsTable();
            }
        });
    }

    // Reuse persistent parent shell softphone when inside app_shell so registration & active call never disconnect
    var parentSoftphone = null;
    try {
        if (window.self !== window.top && window.top && window.top._voipSoftphoneInstance) {
            parentSoftphone = window.top._voipSoftphoneInstance;
        }
    } catch (e) {}

    if (parentSoftphone) {
        $('#voipPortalDialCol').html(
            '<div class="dashboard-card p-3 border-0 shadow-sm" style="border-radius: 16px;">'
            + '<div class="d-flex align-items-center gap-2 mb-2">'
            + '<span class="bg-success bg-opacity-15 text-success rounded-circle d-inline-flex align-items-center justify-content-center" style="width:32px;height:32px;"><i class="bi bi-broadcast"></i></span>'
            + '<div><div class="fw-bold text-slate-800" style="font-size:13px;">Persistent Softphone Active</div>'
            + '<div class="text-slate-500" style="font-size:11px;">Stays connected across page refreshes &amp; navigation.</div></div>'
            + '</div>'
            + '<button type="button" class="btn btn-sm btn-primary w-100 rounded-3 fw-semibold" onclick="if(window.top && window.top.openBillsoftFloatingSoftphone) window.top.openBillsoftFloatingSoftphone();">'
            + '<i class="bi bi-telephone-fill me-1"></i> Open Floating Softphone'
            + '</button>'
            + '</div>'
        );
        if (initialDial && window.top.BillsoftVoipDial) {
            window.top.BillsoftVoipDial(initialDial);
        }
        $(document).on('click', '.voip-redial-btn', function() {
            var p = $(this).data('phone');
            if (window.top && window.top.BillsoftVoipDial) {
                window.top.BillsoftVoipDial(p);
            }
        });
        if (typeof BroadcastChannel !== 'undefined') {
            try {
                var voipHistCh = new BroadcastChannel('billsoft_voip');
                voipHistCh.onmessage = function(ev) {
                    if (ev && ev.data && ev.data.type === 'call_logged') {
                        loadHistory();
                    }
                };
            } catch (e) {}
        }
    } else {
        // Standalone fallback (e.g. ?no_shell=1)
        $.getScript(ajaxBase + 'assets/js/voip_softphone.js', function() {
            var phoneInstance = window.BillsoftVoip({
                ajaxBase: ajaxBase,
                initialDial: initialDial,
                onHistoryUpdated: loadHistory
            });
            window._voipSoftphoneInstance = phoneInstance;

            $(document).on('click', '.voip-redial-btn', function() {
                var p = $(this).data('phone');
                $('#voipDialInput').val(p);
                phoneInstance.dial(p);
            });
        });
    }

    $('#voipHistorySearch').on('input', renderLogsTable);
    $('#voipDirFilter, #voipStatusFilter').on('change', loadHistory);
    $('#voipRefreshHistoryBtn').on('click', loadHistory);

    loadHistory();
});
</script>
