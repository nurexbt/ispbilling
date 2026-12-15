<?php
if (!function_exists('can_manage_voip_settings') || !can_manage_voip_settings()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied: Only Global Admin or Portal Owner is permitted to manage VoIP PBX &amp; Extension settings.</div></div>';
    return;
}

$voip_ajax_base = isset($base_path) ? $base_path : '';
$voipSettings = [
    'wss_url'         => '',
    'sip_domain'      => '',
    'stun_server'     => 'stun:stun.l.google.com:19302',
    'turn_server'     => '',
    'turn_username'   => '',
    'turn_password'   => '',
    'outbound_prefix' => '',
    'auto_answer'     => 0,
    'is_active'       => 1
];
$vsRes = @$conn->query("SELECT * FROM voip_settings_tbl LIMIT 1");
if ($vsRes && ($vsRow = $vsRes->fetch_assoc())) {
    $voipSettings = array_merge($voipSettings, $vsRow);
}
?>
<div class="container-fluid pt-2">
    <div class="row g-3">
        <!-- Left: PBX / WebSocket Server Setup -->
        <div class="col-12 col-lg-5">
            <div class="dashboard-card p-0 border-0 shadow-sm overflow-hidden" style="border-radius: 14px;">
                <div class="d-flex justify-content-between align-items-center px-4 py-3 border-bottom border-slate-100 bg-white">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary text-white rounded d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-diagram-3"></i>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold text-slate-900" style="font-size: 14px;">PBX / WebRTC Server Setup</h6>
                            <small class="text-slate-500" style="font-size: 11px;">FreePBX / Asterisk / FusionPBX WSS Connection</small>
                        </div>
                    </div>
                    <a href="<?= htmlspecialchars($voip_portal_url ?? 'voip_portal.php') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3" style="font-size: 11px;">
                        <i class="bi bi-telephone me-1"></i>Softphone
                    </a>
                </div>

                <div class="p-4 bg-white">
                    <form id="voipSettingsForm">
                        <div class="mb-3 d-flex align-items-center justify-content-between p-2.5 px-3 rounded-3 border bg-slate-50 border-slate-200">
                            <div>
                                <div class="fw-bold text-slate-800" style="font-size: 12.5px;">Enable VoIP Softphone</div>
                                <small class="text-slate-500" style="font-size: 11px;">Allow staff to register &amp; make/receive calls</small>
                            </div>
                            <div class="form-check form-switch fs-5 mb-0">
                                <input class="form-check-input shadow-none" type="checkbox" name="is_active" <?= intval($voipSettings['is_active']) === 1 ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">WebSocket Server URL (<code>wss://</code>) <span class="text-danger">*</span></label>
                            <input type="text" name="wss_url" id="voipWssUrlInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="wss://pbx.yourdomain.com:8089/ws" value="<?= htmlspecialchars($voipSettings['wss_url']) ?>" required>
                            <small class="text-muted" style="font-size: 10.5px;">FreePBX/Asterisk/Issabel default: <code>wss://your-pbx:8089/ws</code> &bull; FusionPBX: <code>wss://your-pbx:7443</code></small>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">SIP Domain / Realm <span class="text-danger">*</span></label>
                            <input type="text" name="sip_domain" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="pbx.yourdomain.com" value="<?= htmlspecialchars($voipSettings['sip_domain']) ?>" required>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-8">
                                <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">STUN Server</label>
                                <input type="text" name="stun_server" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" value="<?= htmlspecialchars($voipSettings['stun_server']) ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">Outbound Prefix</label>
                                <input type="text" name="outbound_prefix" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="e.g. 9" value="<?= htmlspecialchars($voipSettings['outbound_prefix']) ?>">
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">TURN Server <span class="text-slate-400 fw-normal">(Optional, for strict NAT)</span></label>
                            <input type="text" name="turn_server" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="turn:turn.yourdomain.com:3478" value="<?= htmlspecialchars($voipSettings['turn_server']) ?>">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">TURN Username</label>
                                <input type="text" name="turn_username" class="form-control form-control-sm shadow-none border-slate-200" value="<?= htmlspecialchars($voipSettings['turn_username']) ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12px;">TURN Password</label>
                                <input type="password" name="turn_password" class="form-control form-control-sm shadow-none border-slate-200" value="<?= htmlspecialchars($voipSettings['turn_password']) ?>">
                            </div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input shadow-none" type="checkbox" name="auto_answer" id="voipAutoAnswerChk" <?= intval($voipSettings['auto_answer']) === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label text-slate-700 fw-semibold" for="voipAutoAnswerChk" style="font-size: 12px;">Auto-Answer Incoming Calls</label>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-fill fw-semibold py-2 rounded-3 shadow-sm" style="font-size: 13px;">
                                <i class="bi bi-check2-circle me-1"></i> Save PBX Settings
                            </button>
                            <button type="button" id="voipTestConnBtn" class="btn btn-outline-success fw-semibold py-2 px-3 rounded-3 shadow-sm" style="font-size: 13px;">
                                <i class="bi bi-plug-fill me-1"></i> Test Connection
                            </button>
                        </div>
                        <div id="voipTestResultBox" class="mt-2 p-2.5 px-3 rounded-3 border d-none" style="font-size: 11.5px;"></div>
                    </form>

                    <div class="p-3 rounded-3 border bg-slate-50 border-slate-200 mt-3" style="font-size: 11px;">
                        <div class="fw-bold text-slate-800 mb-1"><i class="bi bi-shield-check text-success me-1"></i>FreePBX / Asterisk Checklist</div>
                        <ul class="mb-0 ps-3 text-slate-600">
                            <li>Enable PJSIP WSS transport with a valid SSL certificate (<code>wss://...:8089/ws</code>).</li>
                            <li>On each WebRTC Extension: enable <strong>AVPF</strong>, <strong>ICE Support</strong>, <strong>DTLS</strong> (DTLS-SRTP), and codec <strong>ulaw/alaw/opus</strong>.</li>
                            <li>Access BillSoft over <strong>HTTPS</strong> so the browser permits Microphone audio.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Staff SIP Extensions Mapping -->
        <div class="col-12 col-lg-7">
            <div class="dashboard-card p-0 border-0 shadow-sm overflow-hidden" style="border-radius: 14px;">
                <div class="px-4 py-3 border-bottom border-slate-100 bg-white d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0 fw-bold text-slate-900" style="font-size: 14px;"><i class="bi bi-person-badge me-2 text-primary"></i>Staff SIP Extension Assignment</h6>
                        <small class="text-slate-500" style="font-size: 11px;">Assign a PBX SIP Extension &amp; Secret to each portal staff user</small>
                    </div>
                </div>

                <div class="p-3 border-bottom border-slate-100 bg-slate-50">
                    <form id="voipExtensionForm" class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11px;">Portal Staff User *</label>
                            <select name="portal_user_id" id="voipUserSelect" class="form-select form-select-sm shadow-none border-slate-200" required>
                                <option value="">Select staff user...</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11px;">SIP Ext *</label>
                            <input type="text" name="sip_extension" id="voipExtInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="101" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11px;">SIP Password *</label>
                            <input type="text" name="sip_password" id="voipPassInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="Secret" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11px;">Caller Display Name</label>
                            <input type="text" name="display_name" id="voipDispInput" class="form-control form-control-sm shadow-none border-slate-200" placeholder="Support Desk">
                        </div>
                        <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input shadow-none" type="checkbox" name="ext_is_active" id="voipExtActiveChk" checked>
                                <label class="form-check-label text-slate-700 fw-semibold" for="voipExtActiveChk" style="font-size: 11.5px;">Active Extension</label>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success px-3 fw-semibold rounded-3">
                                <i class="bi bi-plus-circle me-1"></i> Save Extension
                            </button>
                        </div>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle mb-0" style="font-size: 12px;">
                        <thead style="background-color: #F8FAFC;">
                            <tr>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 10px 14px;">Staff User</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 10px 14px;">Extension</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 10px 14px;">Display Name</th>
                                <th class="border-0 text-slate-500" style="font-size: 11px; padding: 10px 14px;">Status</th>
                                <th class="border-0 text-slate-500 text-end" style="font-size: 11px; padding: 10px 14px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="voipExtTbody">
                            <tr><td colspan="5" class="text-center text-slate-400 py-4">Loading extensions...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxBase = <?= json_encode($voip_ajax_base) ?>;

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function loadExtensions() {
        $.getJSON(ajaxBase + 'ajax/voip_api.php', { action: 'list_extensions' }, function(res) {
            if (!res || res.status !== 'success') {
                $('#voipExtTbody').html('<tr><td colspan="5" class="text-center text-danger py-4">' + esc((res && res.message) || 'Failed to load extensions.') + '</td></tr>');
                return;
            }

            var $sel = $('#voipUserSelect');
            var prevVal = $sel.val();
            $sel.html('<option value="">Select staff user...</option>');
            (res.users || []).forEach(function(u) {
                $sel.append('<option value="' + u.id + '">' + esc(u.staff_name) + ' (@' + esc(u.username) + (u.role_name ? ' - ' + esc(u.role_name) : '') + ')</option>');
            });
            if (prevVal) $sel.val(prevVal);

            var exts = res.extensions || [];
            if (exts.length === 0) {
                $('#voipExtTbody').html('<tr><td colspan="5" class="text-center text-slate-400 py-4">No SIP extensions assigned yet.</td></tr>');
                return;
            }
            var html = exts.map(function(ex) {
                var activeBadge = parseInt(ex.is_active, 10) === 1
                    ? '<span class="badge bg-success bg-opacity-10 text-success">Active</span>'
                    : '<span class="badge bg-secondary bg-opacity-15 text-secondary">Disabled</span>';
                return '<tr>'
                    + '<td style="padding:10px 14px;"><div class="fw-semibold text-slate-800">' + esc(ex.staff_name) + '</div><small class="text-slate-500">@' + esc(ex.portal_username) + '</small></td>'
                    + '<td style="padding:10px 14px;"><span class="badge bg-primary bg-opacity-10 text-primary font-monospace" style="font-size:12px;">' + esc(ex.sip_extension) + '</span></td>'
                    + '<td style="padding:10px 14px;">' + esc(ex.display_name || '-') + '</td>'
                    + '<td style="padding:10px 14px;">' + activeBadge + '</td>'
                    + '<td style="padding:10px 14px;" class="text-end">'
                    + '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 me-1 edit-voip-ext-btn" data-uid="' + ex.portal_user_id + '" data-ext="' + esc(ex.sip_extension) + '" data-pass="' + esc(ex.sip_password) + '" data-disp="' + esc(ex.display_name) + '" data-act="' + ex.is_active + '" title="Edit"><i class="bi bi-pencil"></i></button>'
                    + '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 del-voip-ext-btn" data-id="' + ex.id + '" title="Delete"><i class="bi bi-trash"></i></button>'
                    + '</td>'
                    + '</tr>';
            }).join('');
            $('#voipExtTbody').html(html);
        }).fail(function(xhr) {
            $('#voipExtTbody').html('<tr><td colspan="5" class="text-center text-danger py-4">Error loading extensions (HTTP ' + (xhr && xhr.status ? xhr.status : 'error') + ').</td></tr>');
        });
    }

    $('#voipTestConnBtn').on('click', function() {
        var wssUrl = $.trim($('#voipWssUrlInput').val());
        var $box = $('#voipTestResultBox');
        var $btn = $(this);
        if (!wssUrl) {
            $box.removeClass('d-none alert-success alert-danger').addClass('alert-warning').html('Please enter a WebSocket Server URL first.');
            return;
        }
        var origHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Testing...');
        $box.removeClass('d-none bg-success bg-danger bg-warning bg-opacity-10 border-success border-danger border-warning text-success text-danger text-warning-emphasis')
            .addClass('bg-light border-slate-200 text-slate-700')
            .html('Checking server TCP reachability &amp; browser WebSocket handshake...');

        $.getJSON(ajaxBase + 'ajax/voip_api.php', { action: 'test_connection', wss_url: wssUrl }, function(tcpRes) {
            var tcpMsg = (tcpRes && tcpRes.message) ? esc(tcpRes.message) : 'TCP check finished.';
            var tcpIcon = (tcpRes && tcpRes.tcp_ok) ? '<i class="bi bi-check-circle-fill text-success me-1"></i>' : '<i class="bi bi-x-circle-fill text-danger me-1"></i>';

            // Browser WebSocket handshake test (with 'sip' subprotocol)
            var settled = false;
            var ws;
            var finishTest = function(wsOk, wsMsg) {
                if (settled) return;
                settled = true;
                $btn.prop('disabled', false).html(origHtml);
                try { if (ws && ws.readyState <= 1) ws.close(); } catch (e) {}

                var cls = (wsOk && tcpRes && tcpRes.tcp_ok)
                    ? 'bg-success bg-opacity-10 border-success text-success'
                    : (wsOk || (tcpRes && tcpRes.tcp_ok) ? 'bg-warning bg-opacity-10 border-warning text-dark' : 'bg-danger bg-opacity-10 border-danger text-danger');

                var wsIcon = wsOk ? '<i class="bi bi-check-circle-fill text-success me-1"></i>' : '<i class="bi bi-x-circle-fill text-danger me-1"></i>';
                var trustHint = '';
                if (!wsOk && wssUrl.indexOf('wss://') === 0) {
                    var httpsTrust = wssUrl.replace(/^wss:/i, 'https:');
                    trustHint = '<div class="mt-1 pt-1 border-top" style="font-size:11px;">If Issabel uses a self-signed SSL cert, open <a href="' + esc(httpsTrust) + '" target="_blank" class="fw-bold text-decoration-underline">' + esc(httpsTrust) + '</a> in a tab, accept the security warning, then re-test.</div>';
                }
                $box.removeClass('bg-light border-slate-200 text-slate-700').addClass(cls)
                    .html('<div>' + tcpIcon + tcpMsg + '</div><div class="mt-1">' + wsIcon + wsMsg + '</div>' + trustHint);
            };

            var timer = setTimeout(function() {
                finishTest(false, 'Browser WSS handshake timed out (4s). Check firewall port, SSL cert, or Issabel <code>http.conf</code>.');
            }, 4000);

            try {
                ws = new WebSocket(wssUrl, 'sip');
                ws.onopen = function() {
                    clearTimeout(timer);
                    finishTest(true, 'Browser WSS SIP handshake connected successfully!');
                };
                ws.onerror = function() {
                    clearTimeout(timer);
                    finishTest(false, 'Browser WSS connection blocked/failed (likely untrusted self-signed SSL certificate or port closed).');
                };
            } catch (err) {
                clearTimeout(timer);
                finishTest(false, 'Browser WebSocket error: ' + esc(err.message));
            }
        }).fail(function() {
            $btn.prop('disabled', false).html(origHtml);
            $box.addClass('bg-danger bg-opacity-10 border-danger text-danger').html('Network error while checking connection.');
        });
    });

    $('#voipSettingsForm').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type="submit"]');
        var orig = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...');
        $.ajax({
            url: ajaxBase + 'ajax/voip_api.php?action=save_settings',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                $btn.prop('disabled', false).html(orig);
                if (typeof showToast === 'function') showToast(res.status === 'success' ? 'success' : 'error', res.message);
                else alert(res.message);
            },
            error: function() {
                $btn.prop('disabled', false).html(orig);
                if (typeof showToast === 'function') showToast('error', 'Failed to save settings.');
            }
        });
    });

    $('#voipExtensionForm').on('submit', function(e) {
        e.preventDefault();
        $.ajax({
            url: ajaxBase + 'ajax/voip_api.php?action=save_extension',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                if (typeof showToast === 'function') showToast(res.status === 'success' ? 'success' : 'error', res.message);
                if (res.status === 'success') {
                    $('#voipExtensionForm')[0].reset();
                    $('#voipExtActiveChk').prop('checked', true);
                    loadExtensions();
                }
            }
        });
    });

    $(document).on('click', '.edit-voip-ext-btn', function() {
        var $b = $(this);
        $('#voipUserSelect').val($b.data('uid'));
        $('#voipExtInput').val($b.data('ext'));
        $('#voipPassInput').val($b.data('pass'));
        $('#voipDispInput').val($b.data('disp'));
        $('#voipExtActiveChk').prop('checked', parseInt($b.data('act'), 10) === 1);
    });

    $(document).on('click', '.del-voip-ext-btn', function() {
        var id = $(this).data('id');
        if (!confirm('Remove this SIP extension assignment?')) return;
        $.post(ajaxBase + 'ajax/voip_api.php?action=delete_extension', { id: id }, function(res) {
            if (typeof showToast === 'function') showToast(res.status === 'success' ? 'success' : 'error', res.message);
            loadExtensions();
        }, 'json');
    });

    loadExtensions();
});
</script>
