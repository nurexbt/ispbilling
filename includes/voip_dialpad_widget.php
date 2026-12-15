<?php
/**
 * Shared VoIP Softphone Dialpad & Active Call Card
 * Used by both includes/voip_portal_view.php and voip_popout.php.
 */
?>
<div class="dashboard-card p-0 border-0 shadow-sm overflow-hidden" style="border-radius: 16px;">
    <!-- Top Status Bar -->
    <div class="px-3 py-2.5 d-flex justify-content-between align-items-center text-white" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);">
        <div class="d-flex align-items-center gap-2 overflow-hidden">
            <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 30px; height: 30px;">
                <i class="bi bi-telephone-fill" style="font-size: 13px;"></i>
            </div>
            <div class="overflow-hidden">
                <div class="fw-bold text-truncate" style="font-size: 13px;">VoIP Softphone</div>
                <div id="voipMyExtLabel" class="text-white-50 text-truncate" style="font-size: 10.5px;">Checking extension...</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-1 flex-shrink-0">
            <span id="voipRegStatusBadge" class="badge bg-secondary text-white px-2 py-1" style="font-size: 10px;">Offline</span>
            <button type="button" id="voipSoundToggleBtn" class="btn btn-sm btn-outline-light border-0 px-1 py-0" title="Ringtone &amp; Caller Tune On/Off">
                <i class="bi bi-volume-up-fill"></i>
            </button>
            <button type="button" id="voipMyAccountBtn" class="btn btn-sm btn-outline-light border-0 px-1 py-0" title="SIP Account Setup (Extension)">
                <i class="bi bi-gear-fill"></i>
            </button>
            <button type="button" id="voipBtnReconnect" class="btn btn-sm btn-outline-light border-0 px-1 py-0" title="Reconnect / Reload Config">
                <i class="bi bi-arrow-repeat"></i>
            </button>
        </div>
    </div>

    <div class="p-3 bg-white">
        <audio id="voipRemoteAudio" autoplay></audio>

        <!-- Configuration / HTTPS warning -->
        <div id="voipConfigWarning" class="alert alert-warning py-2 px-3 mb-2 d-none" style="font-size: 11.5px; border-radius: 10px;"></div>

        <!-- Incoming Call Banner -->
        <div id="voipIncomingBanner" class="p-3 rounded-3 mb-2 text-white d-none" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); box-shadow: 0 8px 20px rgba(16,185,129,0.25);">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div>
                    <div class="text-uppercase fw-bold opacity-75" style="font-size: 10px; letter-spacing: 0.5px;">
                        <i class="bi bi-telephone-inbound-fill me-1"></i>Incoming Call
                    </div>
                    <div id="voipIncomingCaller" class="fw-bold" style="font-size: 16px;">--</div>
                    <div id="voipIncomingSub" class="opacity-90" style="font-size: 11.5px;">--</div>
                </div>
                <div class="bg-white bg-opacity-25 rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                    <i class="bi bi-telephone-fill fs-5"></i>
                </div>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="voipBtnAnswer" class="btn btn-light text-success fw-bold flex-fill btn-sm py-2 rounded-3">
                    <i class="bi bi-telephone-fill me-1"></i> Answer
                </button>
                <button type="button" id="voipBtnReject" class="btn btn-danger fw-bold flex-fill btn-sm py-2 rounded-3">
                    <i class="bi bi-telephone-x-fill me-1"></i> Decline
                </button>
            </div>
        </div>

        <!-- Active Call Panel -->
        <div id="voipActiveCallPanel" class="p-3 rounded-3 mb-2 border border-primary border-opacity-25 bg-primary bg-opacity-10 d-none">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <span id="voipCallStateLabel" class="badge bg-primary" style="font-size: 10px;">Connected</span>
                    <div id="voipCallRemoteLabel" class="fw-bold text-slate-900 mt-1" style="font-size: 16px;">--</div>
                </div>
                <div id="voipCallTimerLabel" class="fw-bold font-monospace text-primary" style="font-size: 18px;">00:00</div>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="voipBtnMute" class="btn btn-sm btn-outline-secondary flex-fill rounded-3 fw-semibold" style="font-size: 11.5px;">
                    <i class="bi bi-mic-fill me-1"></i>Mute
                </button>
                <button type="button" id="voipBtnHold" class="btn btn-sm btn-outline-secondary flex-fill rounded-3 fw-semibold" style="font-size: 11.5px;">
                    <i class="bi bi-pause-fill me-1"></i>Hold
                </button>
                <button type="button" id="voipBtnTransfer" class="btn btn-sm btn-outline-primary flex-fill rounded-3 fw-semibold" style="font-size: 11.5px;">
                    <i class="bi bi-arrow-left-right me-1"></i>Transfer
                </button>
            </div>
            <!-- Call Transfer Box -->
            <div id="voipTransferBox" class="mt-2 pt-2 border-top border-primary border-opacity-25 d-none">
                <label class="form-label fw-semibold text-slate-700 mb-1" style="font-size: 11px;">
                    <i class="bi bi-arrow-left-right text-primary me-1"></i>Transfer Call to Extension
                </label>
                <select id="voipTransferSelect" class="form-select form-select-sm shadow-none border-slate-200 mb-1.5" style="font-size: 11.5px;">
                    <option value="">-- Choose staff extension or type below --</option>
                </select>
                <div class="input-group input-group-sm">
                    <input type="text" id="voipTransferInput" class="form-control shadow-none border-slate-200 font-monospace" placeholder="Ext e.g. 102">
                    <button type="button" id="voipTransferGoBtn" class="btn btn-primary fw-semibold" style="font-size: 11px;">
                        <i class="bi bi-send-fill me-1"></i>Transfer
                    </button>
                    <button type="button" id="voipTransferCancelBtn" class="btn btn-outline-secondary" style="font-size: 11px;" title="Cancel">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Matched Customer Card -->
        <div id="voipMatchedCustomerCard" class="p-2.5 px-3 rounded-3 mb-2 border border-info border-opacity-25 bg-info bg-opacity-10 d-none"></div>

        <!-- Dial Number Box -->
        <div class="input-group mb-2">
            <span class="input-group-text bg-slate-50 border-slate-200 text-slate-500"><i class="bi bi-grid-3x3-gap-fill"></i></span>
            <input type="text" id="voipDialInput" class="form-control fw-bold text-slate-800 shadow-none border-slate-200 font-monospace" placeholder="Enter phone or extension..." style="font-size: 15px;">
            <button type="button" id="voipBtnBackspace" class="btn btn-light border-slate-200 text-slate-600" title="Backspace">
                <i class="bi bi-backspace"></i>
            </button>
            <button type="button" id="voipBtnClear" class="btn btn-light border-slate-200 text-danger" title="Clear Number">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <!-- 4x3 Keypad -->
        <div class="row g-2 mb-3">
            <?php
            $keys = [
                ['1', ''], ['2', 'ABC'], ['3', 'DEF'],
                ['4', 'GHI'], ['5', 'JKL'], ['6', 'MNO'],
                ['7', 'PQRS'], ['8', 'TUV'], ['9', 'WXYZ'],
                ['*', ''], ['0', '+'], ['#', '']
            ];
            foreach ($keys as $k): ?>
            <div class="col-4">
                <button type="button" class="btn btn-light border border-slate-200 w-100 py-2 voip-key shadow-xs" data-key="<?= $k[0] ?>" style="border-radius: 10px;">
                    <div class="fw-bold text-slate-800" style="font-size: 15px; line-height: 1.1;"><?= $k[0] ?></div>
                    <div class="text-slate-400" style="font-size: 9px; min-height: 11px;"><?= $k[1] ?></div>
                </button>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Call / Hangup Primary Actions -->
        <div class="d-grid gap-2">
            <button type="button" id="voipBtnCall" class="btn btn-success py-2.5 fw-bold rounded-3 shadow-sm" style="font-size: 14px;">
                <i class="bi bi-telephone-outbound-fill me-2"></i> Call Now
            </button>
            <button type="button" id="voipBtnHangup" class="btn btn-danger py-2.5 fw-bold rounded-3 shadow-sm d-none" style="font-size: 14px;">
                <i class="bi bi-telephone-x-fill me-2"></i> End Call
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
