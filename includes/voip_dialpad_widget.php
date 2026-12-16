<?php
/**
 * Shared VoIP Softphone Dialpad & Active Call Card
 * Used by both includes/voip_portal_view.php and voip_popout.php.
 */
?>
<style>
.voip-shell-card {
    border-radius: 16px;
    overflow: hidden;
    background: #f4f7fb;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.08);
}
.voip-shell-header {
    background: linear-gradient(135deg, #111a2c 0%, #1e293b 60%, #153654 100%);
    padding: 9px 11px;
    color: #e2e8f0;
}
.voip-hdr-icon-btn {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    background: rgba(255, 255, 255, 0.09);
    color: #cbd5e1;
    border: 1px solid rgba(255, 255, 255, 0.12);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    transition: all 0.15s ease;
}
.voip-hdr-icon-btn:hover {
    background: rgba(255, 255, 255, 0.18);
    color: #f1f5f9;
    transform: translateY(-1px);
}
.voip-body-compact {
    padding: 10px 11px;
    background: #f4f7fb;
}
.voip-dial-pill {
    display: flex;
    align-items: center;
    background: #ebeff5;
    border: 1.5px solid #d5dfec;
    border-radius: 11px;
    padding: 2px 4px 2px 8px;
    margin-bottom: 8px;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}
.voip-dial-pill:focus-within {
    background: #f8fafc;
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
}
.voip-dial-pill input {
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: 0.3px;
    color: #1e293b;
    padding: 4px 5px;
    height: auto;
}
.voip-dial-pill input::placeholder {
    font-weight: 500;
    font-size: 11.5px;
    color: #7c8da4;
}
.voip-dial-action-ico {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    border: 0;
    background: transparent;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.12s ease;
}
.voip-dial-action-ico:hover {
    background: #dce4ef;
}
.voip-keypad-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 5px;
    margin-bottom: 8px;
}
.voip-key {
    background: linear-gradient(180deg, #fafbfd 0%, #eef2f7 100%) !important;
    border: 1px solid #d6e0ec !important;
    border-radius: 10px !important;
    padding: 5px 2px !important;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    transition: transform 0.1s ease, border-color 0.12s ease, box-shadow 0.12s ease, background 0.12s ease;
}
.voip-key:hover {
    background: linear-gradient(180deg, #f1f5f9 0%, #e4ecf6 100%) !important;
    border-color: #93c5fd !important;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.09);
}
.voip-key:active {
    transform: scale(0.95);
    box-shadow: inset 0 2px 3px rgba(15, 23, 42, 0.08);
}
.voip-key-num {
    font-size: 14.5px;
    font-weight: 700;
    color: #1e293b;
    line-height: 1.05;
}
.voip-key-sub {
    font-size: 7.5px;
    font-weight: 600;
    letter-spacing: 0.7px;
    color: #64748b;
    min-height: 9px;
    margin-top: 1px;
}
.voip-call-btn {
    background: linear-gradient(135deg, #0d9468 0%, #057a55 100%);
    border: none;
    color: #f1f5f9;
    border-radius: 11px;
    padding: 8px 12px;
    font-size: 12.5px;
    font-weight: 700;
    letter-spacing: 0.2px;
    box-shadow: 0 5px 12px rgba(5, 122, 85, 0.24);
    transition: transform 0.14s ease, box-shadow 0.14s ease;
}
.voip-call-btn:hover {
    color: #ffffff;
    transform: translateY(-1px);
    box-shadow: 0 7px 16px rgba(5, 122, 85, 0.32);
}
.voip-hangup-btn {
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    border: none;
    color: #f8fafc;
    border-radius: 11px;
    padding: 8px 12px;
    font-size: 12.5px;
    font-weight: 700;
    box-shadow: 0 5px 12px rgba(185, 28, 28, 0.24);
}
.voip-hangup-btn:hover { color: #fff; }
.voip-incoming-card {
    background: linear-gradient(135deg, #047857 0%, #0d9468 100%);
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(4, 120, 87, 0.28);
    animation: voipRingPulse 1.5s infinite;
}
@keyframes voipRingPulse {
    0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
    70% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
    100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}
/* Dark Mode Softphone Eye-Comfort Overrides */
[data-bs-theme="dark"] .voip-shell-card,
[data-bs-theme="dark"] .voip-body-compact {
    background: #0e1624 !important;
    color: #cbd5e1;
}
[data-bs-theme="dark"] .voip-shell-header {
    background: linear-gradient(135deg, #0b111e 0%, #131d30 60%, #122842 100%);
    border-bottom: 1px solid #1e293b;
}
[data-bs-theme="dark"] .voip-dial-pill {
    background: #162133 !important;
    border-color: #273549 !important;
}
[data-bs-theme="dark"] .voip-dial-pill:focus-within {
    background: #19263a !important;
    border-color: #38bdf8 !important;
    box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.16) !important;
}
[data-bs-theme="dark"] .voip-dial-pill input {
    color: #d8e1ed !important;
}
[data-bs-theme="dark"] .voip-dial-pill input::placeholder {
    color: #64748b !important;
}
[data-bs-theme="dark"] .voip-dial-action-ico:hover {
    background: #243247 !important;
}
[data-bs-theme="dark"] .voip-key {
    background: linear-gradient(180deg, #1a2538 0%, #141d2c 100%) !important;
    border-color: #263449 !important;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35), inset 0 1px 0 rgba(255, 255, 255, 0.03) !important;
}
[data-bs-theme="dark"] .voip-key:hover {
    background: linear-gradient(180deg, #213047 0%, #1a2639 100%) !important;
    border-color: #3b5578 !important;
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.4) !important;
}
[data-bs-theme="dark"] .voip-key-num {
    color: #cbd5e1 !important;
}
[data-bs-theme="dark"] .voip-key-sub {
    color: #7c8fa8 !important;
}
[data-bs-theme="dark"] .voip-call-btn {
    background: linear-gradient(135deg, #067a56 0%, #056044 100%);
    color: #d1fae5;
    box-shadow: 0 4px 12px rgba(4, 96, 68, 0.35);
}
[data-bs-theme="dark"] .voip-call-btn:hover {
    background: linear-gradient(135deg, #058a61 0%, #067351 100%);
    color: #ecfdf5;
}
[data-bs-theme="dark"] .voip-hangup-btn {
    background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%);
    color: #fee2e2;
}
[data-bs-theme="dark"] .voip-incoming-card {
    background: linear-gradient(135deg, #065f46 0%, #047857 100%);
    color: #ecfdf5 !important;
}
[data-bs-theme="dark"] #voipBtnAnswer {
    background: #0f2920 !important;
    color: #6ee7b7 !important;
    border: 1px solid rgba(110, 231, 183, 0.3);
}
[data-bs-theme="dark"] #voipBtnReject {
    background: #991b1b !important;
    color: #fee2e2 !important;
    border: 1px solid rgba(254, 202, 202, 0.2);
}
[data-bs-theme="dark"] #voipActiveCallPanel {
    background: linear-gradient(135deg, #132033 0%, #17273e 100%) !important;
    border-color: #273c59 !important;
}
[data-bs-theme="dark"] #voipCallTimerLabel {
    background: #0e1624 !important;
    color: #7dd3fc !important;
    border-color: #2a4365 !important;
}
[data-bs-theme="dark"] #voipBtnMute,
[data-bs-theme="dark"] #voipBtnHold,
[data-bs-theme="dark"] #voipBtnTransfer,
[data-bs-theme="dark"] #voipTransferCancelBtn {
    background: #1a2538 !important;
    border-color: #2c3d55 !important;
    color: #cbd5e1 !important;
}
[data-bs-theme="dark"] #voipBtnMute:hover,
[data-bs-theme="dark"] #voipBtnHold:hover,
[data-bs-theme="dark"] #voipBtnTransfer:hover {
    background: #23324a !important;
    color: #e2e8f0 !important;
}
[data-bs-theme="dark"] #voipMatchedCustomerCard {
    background: linear-gradient(135deg, #122134 0%, #16283f 100%) !important;
    border-color: #253d5c !important;
    color: #cbd5e1 !important;
}
</style>

<div class="dashboard-card p-0 border-0 voip-shell-card">
    <!-- Compact Two-Row Gradient Header -->
    <div class="voip-shell-header">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <div class="d-flex align-items-center gap-2">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 24px; height: 24px; background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);">
                    <i class="bi bi-telephone-fill text-white" style="font-size: 10.5px;"></i>
                </div>
                <div class="fw-bold text-white" style="font-size: 12.5px; letter-spacing: 0.2px;">Softphone</div>
            </div>
            <div class="d-flex align-items-center gap-1">
                <button type="button" id="voipSoundToggleBtn" class="voip-hdr-icon-btn" title="Ringtone &amp; Caller Tune On/Off">
                    <i class="bi bi-volume-up-fill"></i>
                </button>
                <button type="button" id="voipMyAccountBtn" class="voip-hdr-icon-btn" title="SIP Account Setup (Extension)">
                    <i class="bi bi-gear-fill"></i>
                </button>
                <button type="button" id="voipBtnReconnect" class="voip-hdr-icon-btn" title="Reconnect / Reload Config">
                    <i class="bi bi-arrow-repeat"></i>
                </button>
            </div>
        </div>
        <div class="d-flex justify-content-between align-items-center gap-1 pt-1 border-top" style="border-color: rgba(255,255,255,0.12) !important;">
            <div id="voipMyExtLabel" class="text-white-50 text-truncate" style="font-size: 10.5px; font-weight: 500;">Checking extension...</div>
            <span id="voipRegStatusBadge" class="badge bg-secondary text-white px-2 py-0.5 rounded-pill flex-shrink-0" style="font-size: 9.5px; font-weight: 600;">Offline</span>
        </div>
    </div>

    <div class="voip-body-compact">
        <audio id="voipRemoteAudio" autoplay></audio>

        <!-- Configuration / HTTPS warning -->
        <div id="voipConfigWarning" class="alert alert-warning py-1.5 px-2.5 mb-2 d-none" style="font-size: 10.5px; border-radius: 10px;"></div>

        <!-- Incoming Call Banner -->
        <div id="voipIncomingBanner" class="p-2.5 mb-2 text-white voip-incoming-card d-none">
            <div class="d-flex align-items-center justify-content-between mb-1.5">
                <div class="overflow-hidden">
                    <div class="text-uppercase fw-bold opacity-75" style="font-size: 9px; letter-spacing: 0.5px;">
                        <i class="bi bi-telephone-inbound-fill me-1"></i>Incoming Call
                    </div>
                    <div id="voipIncomingCaller" class="fw-bold text-truncate" style="font-size: 14.5px;">--</div>
                    <div id="voipIncomingSub" class="opacity-90 text-truncate" style="font-size: 10.5px;">--</div>
                </div>
                <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 34px; height: 34px;">
                    <i class="bi bi-telephone-fill" style="font-size: 14px;"></i>
                </div>
            </div>
            <div class="d-flex gap-1.5">
                <button type="button" id="voipBtnAnswer" class="btn btn-light text-success fw-bold flex-fill btn-sm py-1 rounded-3 shadow-sm" style="font-size: 11.5px;">
                    <i class="bi bi-telephone-fill me-1"></i> Answer
                </button>
                <button type="button" id="voipBtnReject" class="btn btn-danger fw-bold flex-fill btn-sm py-1 rounded-3 shadow-sm" style="font-size: 11.5px;">
                    <i class="bi bi-telephone-x-fill me-1"></i> Decline
                </button>
            </div>
        </div>

        <!-- Active Call Panel -->
        <div id="voipActiveCallPanel" class="p-2 mb-2 border d-none" style="border-radius: 11px; background: linear-gradient(135deg, #eff6ff 0%, #f0f9ff 100%); border-color: #bfdbfe !important;">
            <div class="d-flex justify-content-between align-items-center mb-1.5">
                <div class="overflow-hidden">
                    <span id="voipCallStateLabel" class="badge bg-primary rounded-pill px-2" style="font-size: 9px;">Connected</span>
                    <div id="voipCallRemoteLabel" class="fw-bold text-slate-900 mt-0.5 text-truncate" style="font-size: 13.5px;">--</div>
                </div>
                <div id="voipCallTimerLabel" class="fw-bold font-monospace text-primary bg-white px-2 py-0.5 rounded-2 border border-primary border-opacity-25" style="font-size: 13px;">00:00</div>
            </div>
            <div class="d-flex gap-1">
                <button type="button" id="voipBtnMute" class="btn btn-sm btn-outline-secondary bg-white flex-fill rounded-2 fw-semibold py-1 px-1" style="font-size: 10.5px;">
                    <i class="bi bi-mic-fill me-1"></i>Mute
                </button>
                <button type="button" id="voipBtnHold" class="btn btn-sm btn-outline-secondary bg-white flex-fill rounded-2 fw-semibold py-1 px-1" style="font-size: 10.5px;">
                    <i class="bi bi-pause-fill me-1"></i>Hold
                </button>
                <button type="button" id="voipBtnTransfer" class="btn btn-sm btn-outline-primary bg-white flex-fill rounded-2 fw-semibold py-1 px-1" style="font-size: 10.5px;">
                    <i class="bi bi-arrow-left-right me-1"></i>Transfer
                </button>
            </div>
            <!-- Call Transfer Box -->
            <div id="voipTransferBox" class="mt-2 pt-1.5 border-top border-primary border-opacity-25 d-none">
                <label class="form-label fw-semibold text-slate-700 mb-1" style="font-size: 10px;">
                    <i class="bi bi-arrow-left-right text-primary me-1"></i>Transfer to Extension
                </label>
                <select id="voipTransferSelect" class="form-select form-select-sm shadow-none border-slate-200 mb-1" style="font-size: 10.5px;">
                    <option value="">-- Choose staff ext or type --</option>
                </select>
                <div class="input-group input-group-sm">
                    <input type="text" id="voipTransferInput" class="form-control shadow-none border-slate-200 font-monospace" placeholder="Ext e.g. 102" style="font-size: 11px;">
                    <button type="button" id="voipTransferGoBtn" class="btn btn-primary fw-semibold" style="font-size: 10.5px;">
                        <i class="bi bi-send-fill me-1"></i>Send
                    </button>
                    <button type="button" id="voipTransferCancelBtn" class="btn btn-outline-secondary bg-white" style="font-size: 10.5px;" title="Cancel">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Matched Customer Card -->
        <div id="voipMatchedCustomerCard" class="p-2 mb-2 border d-none" style="border-radius: 10px; background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-color: #bae6fd !important;"></div>

        <!-- Sleek Pill Dial Number Box -->
        <div class="voip-dial-pill">
            <i class="bi bi-grid-3x3-gap-fill text-primary opacity-75 me-1" style="font-size: 12px;"></i>
            <input type="text" id="voipDialInput" class="form-control font-monospace" placeholder="Dial number or ext...">
            <button type="button" id="voipBtnBackspace" class="voip-dial-action-ico text-slate-500" title="Backspace">
                <i class="bi bi-backspace" style="font-size: 12.5px;"></i>
            </button>
            <button type="button" id="voipBtnClear" class="voip-dial-action-ico text-danger" title="Clear Number">
                <i class="bi bi-x-lg" style="font-size: 11.5px;"></i>
            </button>
        </div>

        <!-- Compact Tactile 4x3 Keypad -->
        <div class="voip-keypad-grid">
            <?php
            $keys = [
                ['1', ''], ['2', 'ABC'], ['3', 'DEF'],
                ['4', 'GHI'], ['5', 'JKL'], ['6', 'MNO'],
                ['7', 'PQRS'], ['8', 'TUV'], ['9', 'WXYZ'],
                ['*', ''], ['0', '+'], ['#', '']
            ];
            foreach ($keys as $k): ?>
            <button type="button" class="btn w-100 voip-key" data-key="<?= $k[0] ?>">
                <div class="voip-key-num"><?= $k[0] ?></div>
                <div class="voip-key-sub"><?= $k[1] ?></div>
            </button>
            <?php endforeach; ?>
        </div>

        <!-- Compact Call / Hangup Primary Actions -->
        <div class="d-grid gap-1">
            <button type="button" id="voipBtnCall" class="btn voip-call-btn">
                <i class="bi bi-telephone-outbound-fill me-1.5"></i> Call Now
            </button>
            <button type="button" id="voipBtnHangup" class="btn voip-hangup-btn d-none">
                <i class="bi bi-telephone-x-fill me-1.5"></i> End Call
            </button>
        </div>
    </div>
</div>

<!-- Individual SIP Account Setup Modal (MicroSIP Style) -->
<div class="modal fade" id="voipMyAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom border-slate-100 py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-person-badge-fill text-primary fs-5"></i>
                    <h6 class="modal-title fw-bold text-slate-800 mb-0">SIP Account Setup</h6>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="voipMyAccountForm">
                    <div class="mb-2">
                        <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Account Name</label>
                        <input type="text" name="account_name" id="acctNameInput" class="form-control form-control-sm shadow-none border-slate-200" placeholder="e.g. Linko">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-8">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">SIP Server <span class="text-danger">*</span></label>
                            <input type="text" name="sip_server" id="acctServerInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="103.93.141.252" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">WSS Port</label>
                            <input type="number" name="wss_port" id="acctPortInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" value="8089">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Username <span class="text-danger">*</span></label>
                            <input type="text" name="sip_extension" id="acctUserInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="106" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Login <span class="text-slate-400 fw-normal">(Auth ID)</span></label>
                            <input type="text" name="auth_username" id="acctLoginInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="103">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Domain <span class="text-danger">*</span></label>
                        <input type="text" name="sip_domain" id="acctDomainInput" class="form-control form-control-sm shadow-none border-slate-200 font-monospace" placeholder="103.93.141.252" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Password <span class="text-danger">*</span></label>
                            <input type="password" name="sip_password" id="acctPassInput" class="form-control form-control-sm shadow-none border-slate-200" placeholder="Password" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 11.5px;">Display Name</label>
                            <input type="text" name="display_name" id="acctDisplayInput" class="form-control form-control-sm shadow-none border-slate-200" placeholder="Linko">
                        </div>
                    </div>

                    <div class="p-2.5 px-3 rounded-3 border bg-slate-50 border-slate-200 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1.5">
                            <span class="fw-semibold text-slate-700" style="font-size: 11px;"><i class="bi bi-music-note-beamed text-primary me-1"></i>Ringtone &amp; Outgoing Caller Tune</span>
                        </div>
                        <select id="acctCallerTuneSelect" class="form-select form-select-sm shadow-none border-slate-200 mb-2" style="font-size: 11.5px;">
                            <option value="melodic">Melodic Caller Tune (Warm Chime)</option>
                            <option value="classic">Classic Phone Ringback (440 + 480 Hz)</option>
                        </select>
                        <div class="d-flex gap-2">
                            <button type="button" id="voipTestRingBtn" class="btn btn-xs btn-outline-primary flex-fill py-1">
                                <i class="bi bi-bell-fill me-1"></i>Test Ringtone
                            </button>
                            <button type="button" id="voipTestTuneBtn" class="btn btn-xs btn-outline-success flex-fill py-1">
                                <i class="bi bi-music-note me-1"></i>Test Caller Tune
                            </button>
                        </div>
                    </div>

                    <div id="voipAcctTestResult" class="mb-2 p-2 rounded-3 border d-none" style="font-size: 11px;"></div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-fill fw-semibold py-2 rounded-3">
                            <i class="bi bi-check2-circle me-1"></i> Save &amp; Connect
                        </button>
                        <button type="button" id="voipAcctTestBtn" class="btn btn-outline-success btn-sm fw-semibold py-2 px-3 rounded-3">
                            <i class="bi bi-plug-fill me-1"></i> Test
                        </button>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 10.5px;">
                        Only configures your own extension. Uses Asterisk/Issabel WebRTC (<code>wss://server:port/ws</code>).
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
