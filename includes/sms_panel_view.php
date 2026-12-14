<?php
if (!function_exists('can_manage_sms_gateway') || !can_manage_sms_gateway()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-danger shadow-sm border-0"><i class="bi bi-exclamation-triangle-fill me-2"></i> Access Denied: Only Global Admin or Portal Owner is permitted to configure the SMS Gateway API.</div></div>';
    return;
}

$sms_ajax_base = isset($base_path) ? $base_path : '';
$settings = [
    'is_active'   => 1,
    'gateway_url' => '',
    'api_key'     => '',
    'sender_id'   => '',
    'updated_at'  => ''
];

$res = @$conn->query("SELECT * FROM sms_settings_tbl LIMIT 1");
if ($res && $res->num_rows > 0) {
    $settings = array_merge($settings, $res->fetch_assoc());
}

$gw_active = intval($settings['is_active'] ?? 0) === 1;
$gw_url = trim((string)($settings['gateway_url'] ?? ''));
$gw_key = trim((string)($settings['api_key'] ?? ''));
$gw_sid = trim((string)($settings['sender_id'] ?? ''));
$gw_configured = ($gw_url !== '' && $gw_key !== '' && $gw_sid !== '');
?>

<div class="container-fluid pt-2">
    <!-- Top Status Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid <?= $gw_active ? '#16a34a' : '#dc2626' ?> !important; border-radius: 12px; background: linear-gradient(135deg, <?= $gw_active ? '#f0fdf4 0%, #dcfce7 100%' : '#fef2f2 0%, #fee2e2 100%' ?>);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-power fs-5 <?= $gw_active ? 'text-success' : 'text-danger' ?>"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase;">Gateway Status</div>
                    <div id="spStatusText" class="fw-bold text-truncate" style="font-size: 17px; color: <?= $gw_active ? '#15803d' : '#b91c1c' ?>; line-height: 1;">
                        <?= $gw_active ? 'Active' : 'Disabled' ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #2563eb !important; border-radius: 12px; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-globe2 fs-5 text-primary"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase;">API Domain</div>
                    <div class="fw-bold text-truncate text-primary" style="font-size: 13px; line-height: 1.2;" title="<?= htmlspecialchars($gw_url ?: 'Not Configured') ?>">
                        <?= htmlspecialchars($gw_url ?: 'Not Configured') ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center border-0 shadow-sm h-100" style="border-left: 4px solid #7c3aed !important; border-radius: 12px; background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%);">
                <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                    <i class="bi bi-person-badge fs-5" style="color: #7c3aed;"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase;">Sender ID</div>
                    <div class="fw-bold text-truncate" style="font-size: 14px; color: #5b21b6; line-height: 1.2;">
                        <?= htmlspecialchars($gw_sid ?: 'Not Set') ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="dashboard-card p-3 d-flex align-items-center justify-content-between border-0 shadow-sm h-100" style="border-left: 4px solid #0284c7 !important; border-radius: 12px; background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);">
                <div class="d-flex align-items-center overflow-hidden">
                    <div class="bg-white rounded-circle d-flex justify-content-center align-items-center shadow-sm me-3 flex-shrink-0" style="width: 42px; height: 42px;">
                        <i class="bi bi-wallet2 fs-5" style="color: #0284c7;"></i>
                    </div>
                    <div class="overflow-hidden">
                        <div class="text-slate-500 mb-1 text-truncate" style="font-size: 10.5px; font-weight: 700; text-transform: uppercase;">SMS Balance</div>
                        <div id="spBalanceText" class="fw-bold text-truncate" style="font-size: 15px; color: #0369a1; line-height: 1.1;">Click Check</div>
                    </div>
                </div>
                <button type="button" id="btnPanelCheckBalance" class="btn btn-sm btn-white border shadow-sm ms-2 flex-shrink-0" style="font-size: 11px; border-radius: 8px;" title="Fetch live balance from SMS gateway">
                    <i class="bi bi-arrow-repeat"></i>
                </button>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <!-- Left: Gateway API Setup Card -->
        <div class="col-12 col-lg-7">
            <div class="dashboard-card p-0 border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                <div class="d-flex justify-content-between align-items-center px-4 py-3 border-bottom border-slate-100 bg-white">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary text-white rounded d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-sliders"></i>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold text-slate-900" style="font-size: 14.5px;">SMS Gateway API Configuration</h6>
                            <small class="text-slate-500" style="font-size: 11px;">Global &amp; Owner setup for Gennet API v3 SMS Gateway</small>
                        </div>
                    </div>
                    <a href="sms_portal.php" class="btn btn-sm btn-outline-primary rounded-pill px-3" style="font-size: 11.5px;">
                        <i class="bi bi-chat-dots me-1"></i>Open SMS Portal
                    </a>
                </div>

                <div class="p-4 bg-white">
                    <form id="smsPanelConfigForm">
                        <div class="mb-4 d-flex align-items-center justify-content-between p-3 rounded-3 border" style="background-color: #f8fafc; border-color: #e2e8f0 !important;">
                            <div>
                                <h6 class="mb-0 text-slate-800 fw-bold" style="font-size: 13px;">Enable SMS Gateway</h6>
                                <small class="text-slate-500" style="font-size: 11.5px;">Activate or pause SMS sending across all portals</small>
                            </div>
                            <div class="form-check form-switch fs-4 mb-0">
                                <input class="form-check-input shadow-none cursor-pointer" type="checkbox" name="is_active" id="panelIsActive" <?= $gw_active ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">API Base Domain <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-slate-200 text-slate-500"><i class="bi bi-link-45deg"></i></span>
                                <input type="text" class="form-control shadow-none border-slate-200" name="gateway_url" placeholder="https://isms.gennet.com.bd" value="<?= htmlspecialchars($gw_url) ?>" required>
                            </div>
                            <small class="text-muted" style="font-size: 11px;">Example: <code>https://isms.gennet.com.bd</code> (or full <code>/api/v3</code> base URL)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">API Token <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-slate-200 text-slate-500"><i class="bi bi-key"></i></span>
                                <input type="password" id="panelApiToken" class="form-control shadow-none border-slate-200 font-monospace" name="api_key" placeholder="Enter your API token" value="<?= htmlspecialchars($gw_key) ?>" required>
                                <button type="button" id="toggleApiTokenBtn" class="btn btn-outline-secondary border-slate-200" title="Show / Hide Token">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">Sender ID <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-slate-200 text-slate-500"><i class="bi bi-tag"></i></span>
                                <input type="text" class="form-control shadow-none border-slate-200" name="sender_id" placeholder="e.g. TeamzeroNONMASKING" value="<?= htmlspecialchars($gw_sid) ?>" required>
                            </div>
                        </div>

                        <div class="p-3 rounded-3 border mb-4" style="background: #f8fafc; border-color: #e2e8f0 !important; font-size: 11.5px;">
                            <div class="fw-semibold text-slate-700 mb-1"><i class="bi bi-info-circle text-primary me-1"></i>Endpoints Used Automatically</div>
                            <div class="text-slate-600 font-monospace" style="font-size: 11px;">
                                &bull; Single SMS: <code>{domain}/api/v3/send-sms</code><br>
                                &bull; Bulk SMS: <code>{domain}/api/v3/send-sms/bulk</code><br>
                                &bull; Balance: <code>{domain}/api/v3/balance</code>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm d-flex align-items-center gap-2" style="font-size: 13px; border-radius: 10px;">
                                <i class="bi bi-check2-circle"></i> Save Gateway Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Quick Connectivity Test Card -->
        <div class="col-12 col-lg-5">
            <div class="dashboard-card p-0 border-0 shadow-sm h-100" style="border-radius: 12px; overflow: hidden;">
                <div class="px-4 py-3 border-bottom border-slate-100 bg-white d-flex align-items-center gap-2">
                    <div class="bg-success text-white rounded d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                        <i class="bi bi-send-check"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold text-slate-900" style="font-size: 14.5px;">Test SMS Gateway API</h6>
                        <small class="text-slate-500" style="font-size: 11px;">Verify credentials by sending a single test SMS</small>
                    </div>
                </div>
                <div class="p-4 bg-white">
                    <form id="smsPanelQuickTestForm">
                        <input type="hidden" name="sms_type" value="single">
                        <div class="mb-3">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">Test Phone Number <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-slate-200 text-slate-500"><i class="bi bi-phone"></i></span>
                                <input type="text" name="phone_number" class="form-control shadow-none border-slate-200" placeholder="e.g. 017XXXXXXXX" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">Test Message <span class="text-danger">*</span></label>
                            <textarea name="message" class="form-control form-control-sm shadow-none border-slate-200" rows="3" required>This is a test message from BillSoft ERP to verify SMS Gateway API connectivity.</textarea>
                        </div>
                        <button type="submit" class="btn btn-success w-100 fw-semibold py-2 shadow-sm d-flex align-items-center justify-content-center gap-2" style="font-size: 13px; border-radius: 10px;" <?= $gw_configured ? '' : '' ?>>
                            <i class="bi bi-send-fill"></i> Send Test SMS
                        </button>
                    </form>

                    <div id="panelTestResponseWrap" class="mt-3 d-none">
                        <div class="text-slate-600 fw-semibold mb-1" style="font-size: 11px;">Gateway API Response</div>
                        <pre id="panelTestResponsePre" class="bg-dark text-light p-2 rounded-3 mb-0" style="font-size: 11px; max-height: 160px; overflow: auto; white-space: pre-wrap;"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxBase = <?= json_encode($sms_ajax_base) ?>;

    $('#toggleApiTokenBtn').on('click', function() {
        var $inp = $('#panelApiToken');
        var isPwd = $inp.attr('type') === 'password';
        $inp.attr('type', isPwd ? 'text' : 'password');
        $(this).find('i').toggleClass('bi-eye bi-eye-slash');
    });

    $('#smsPanelConfigForm').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type="submit"]');
        var origHtml = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled', true);

        $.ajax({
            url: ajaxBase + 'ajax/save_sms_settings.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                $btn.html(origHtml).prop('disabled', false);
                if (res && res.status === 'success') {
                    if (typeof showToast === 'function') showToast('success', res.message);
                    setTimeout(function() { window.location.reload(); }, 700);
                } else {
                    if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to save.');
                    else alert((res && res.message) || 'Failed to save.');
                }
            },
            error: function(xhr) {
                $btn.html(origHtml).prop('disabled', false);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Network or permission error while saving settings.';
                if (typeof showToast === 'function') showToast('error', msg);
                else alert(msg);
            }
        });
    });

    $('#btnPanelCheckBalance').on('click', function() {
        var $btn = $(this);
        var orig = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm"></span>').prop('disabled', true);
        $.ajax({
            url: ajaxBase + 'ajax/check_sms_balance.php',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                $btn.html(orig).prop('disabled', false);
                if (res && res.status === 'success') {
                    $('#spBalanceText').text(res.balance);
                    if (typeof showToast === 'function') showToast('success', res.message);
                } else {
                    if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Could not fetch balance.');
                }
            },
            error: function() {
                $btn.html(orig).prop('disabled', false);
                if (typeof showToast === 'function') showToast('error', 'Network error while checking balance.');
            }
        });
    });

    $('#smsPanelQuickTestForm').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type="submit"]');
        var orig = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-2"></span>Sending...').prop('disabled', true);

        $.ajax({
            url: ajaxBase + 'ajax/send_test_sms.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(res) {
                $btn.html(orig).prop('disabled', false);
                $('#panelTestResponseWrap').removeClass('d-none');
                $('#panelTestResponsePre').text(JSON.stringify(res, null, 2));
                if (res && res.status === 'success') {
                    if (typeof showToast === 'function') showToast('success', res.message);
                } else {
                    if (typeof showToast === 'function') showToast('error', (res && res.message) || 'SMS failed.');
                }
            },
            error: function() {
                $btn.html(orig).prop('disabled', false);
                if (typeof showToast === 'function') showToast('error', 'Network error while sending test SMS.');
            }
        });
    });
});
</script>
