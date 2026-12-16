<?php
/**
 * Always-on-top built-in floating VoIP Softphone popup (rendered via includes/footer.php).
 * Auto-skipped on voip_portal.php ($skip_voip_floating_widget = true) and customerportal.
 */
if (!empty($skip_voip_floating_widget) || !isset($_SESSION['user_id']) || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/customerportal/') !== false) {
    return;
}

$voip_float_base = isset($base_path) ? $base_path : '';
$voip_portal_link = $voip_float_base . 'voip_portal.php';
$script_flt = $_SERVER['SCRIPT_NAME'] ?? '';
if (strpos($script_flt, '/owner/') !== false) $voip_portal_link = $voip_float_base . 'owner/voip_portal.php';
elseif (strpos($script_flt, '/manager/') !== false) $voip_portal_link = $voip_float_base . 'manager/voip_portal.php';
elseif (strpos($script_flt, '/nocportal/') !== false) $voip_portal_link = $voip_float_base . 'nocportal/voip_portal.php';
elseif (strpos($script_flt, '/billingportal/') !== false) $voip_portal_link = $voip_float_base . 'billingportal/voip_portal.php';
elseif (strpos($script_flt, '/transmission/') !== false) $voip_portal_link = $voip_float_base . 'transmission/voip_portal.php';
elseif (strpos($script_flt, '/txbill/') !== false) $voip_portal_link = $voip_float_base . 'txbill/voip_portal.php';
elseif (strpos($script_flt, '/defaultportal/') !== false) $voip_portal_link = $voip_float_base . 'defaultportal/voip_portal.php';

$voip_user_has_ext = false;
if (isset($conn) && $conn instanceof mysqli) {
    $uid_flt = intval($_SESSION['user_id']);
    $chkExt = @$conn->prepare("SELECT id FROM voip_extensions_tbl WHERE portal_user_id = ? AND is_active = 1 LIMIT 1");
    if ($chkExt) {
        $chkExt->bind_param('i', $uid_flt);
        $chkExt->execute();
        $chkRes = $chkExt->get_result();
        $voip_user_has_ext = ($chkRes && $chkRes->num_rows > 0);
        $chkExt->close();
    }
}
?>
<style>
#voipFloatingRoot {
    position: fixed;
    bottom: 14px;
    right: 14px;
    z-index: 1045;
}
#voipDockPill {
    border-radius: 999px;
    padding: 7px 14px;
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 65%, #0f3a60 100%);
    color: #fff;
    border: 1px solid rgba(255,255,255,0.18);
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.30);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 600;
    transition: transform 0.18s ease, box-shadow 0.18s ease;
}
#voipDockPill:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 28px rgba(15, 23, 42, 0.38);
}
#voipDockDot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #94a3b8;
    display: inline-block;
}
#voipDockDot.online { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,0.3); }
#voipDockDot.connecting { background: #f59e0b; }
#voipDockDot.error { background: #ef4444; }
#voipFloatingPanel {
    width: 282px;
    max-width: calc(100vw - 20px);
    max-height: calc(100vh - 64px);
    border-radius: 16px;
    box-shadow: 0 20px 44px rgba(15, 23, 42, 0.32), 0 0 0 1px rgba(148, 163, 184, 0.24);
    background: #fff;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
#voipFloatingDragBar {
    background: linear-gradient(90deg, #0b1220 0%, #162033 100%);
    color: #cbd5e1;
    padding: 5px 10px;
    font-size: 10.5px;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: space-between;
    cursor: move;
    user-select: none;
    border-bottom: 1px solid rgba(255,255,255,0.08);
}
#voipFloatingBody {
    overflow-y: auto;
    max-height: calc(100vh - 96px);
}
#voipFloatingBody .dashboard-card {
    border-radius: 0 !important;
    box-shadow: none !important;
}
#voipFloatingBody .voip-key {
    padding-top: 5px !important;
    padding-bottom: 5px !important;
}
[data-bs-theme="dark"] #voipDockPill {
    background: linear-gradient(135deg, #111927 0%, #192438 100%);
    color: #cbd5e1;
    border-color: #29364a;
    box-shadow: 0 10px 24px rgba(0, 0, 0, 0.48);
}
[data-bs-theme="dark"] #voipFloatingPanel {
    background: #0e1624;
    box-shadow: 0 20px 44px rgba(0, 0, 0, 0.6), 0 0 0 1px #243247;
}
[data-bs-theme="dark"] #voipFloatingDragBar {
    background: linear-gradient(90deg, #090f1a 0%, #111b2c 100%);
    color: #94a3b8;
    border-bottom-color: #1f2b3e;
}
</style>

<div id="voipFloatingRoot">
    <!-- Minimized Floating Pill -->
    <button type="button" id="voipDockPill" title="Open Always-On-Top Softphone">
        <span id="voipDockDot"></span>
        <i class="bi bi-telephone-fill text-success"></i>
        <span id="voipDockText">Softphone</span>
    </button>

    <!-- Expanded Always-On-Top Built-In Softphone Popup -->
    <div id="voipFloatingPanel" class="d-none">
        <div id="voipFloatingDragBar">
            <span class="d-inline-flex align-items-center gap-1.5 text-white-50"><i class="bi bi-grip-horizontal"></i><span>Softphone</span></span>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= htmlspecialchars($voip_portal_link) ?>" id="voipFloatHistoryLink" class="badge bg-white bg-opacity-10 text-info text-decoration-none px-2 py-1 rounded-pill" title="Full Softphone &amp; Call History" style="font-size: 10px; font-weight: 600;">
                    <i class="bi bi-clock-history me-1"></i>History
                </a>
                <button type="button" id="voipFloatMinBtn" class="btn btn-sm p-0 text-white-50 border-0 d-inline-flex align-items-center justify-content-center rounded-circle" title="Minimize to corner" style="width:20px;height:20px;background:rgba(255,255,255,0.08);line-height: 1;">
                    <i class="bi bi-dash-lg" style="font-size:11px;"></i>
                </button>
            </div>
        </div>
        <div id="voipFloatingBody" class="custom-scrollbar">
            <?php include __DIR__ . '/voip_dialpad_widget.php'; ?>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars($voip_float_base) ?>assets/js/jssip.min.js?v=<?= @filemtime(__DIR__ . '/../assets/js/jssip.min.js') ?: '3.10.0' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (window.self !== window.top) {
        $('#voipFloatingRoot').remove();
        $('#voipMyAccountModal').remove();
        return;
    }
    $('#voipMyAccountModal').appendTo('body');
    var ajaxBase = <?= json_encode($voip_float_base) ?>;
    var autoStart = <?= $voip_user_has_ext ? 'true' : 'false' ?>;
    var initialized = false;
    var pendingPhone = '';

    function setFloatingOpen(open) {
        if (open) {
            $('#voipDockPill').addClass('d-none');
            $('#voipFloatingPanel').removeClass('d-none');
            try { localStorage.setItem('billsoft_voip_dock_open', '1'); } catch (e) {}
            ensureVoipEngine();
        } else {
            $('#voipFloatingPanel').addClass('d-none');
            $('#voipDockPill').removeClass('d-none');
            try { localStorage.setItem('billsoft_voip_dock_open', '0'); } catch (e) {}
        }
    }

    function ensureVoipEngine(cb) {
        if (initialized && window._voipSoftphoneInstance) {
            if (typeof cb === 'function') cb(window._voipSoftphoneInstance);
            return;
        }
        initialized = true;
        $.getScript(ajaxBase + 'assets/js/voip_softphone.js', function() {
            window._voipSoftphoneInstance = window.BillsoftVoip({
                ajaxBase: ajaxBase,
                initialDial: pendingPhone,
                onIncomingCall: function() {
                    setFloatingOpen(true);
                },
                onRegChange: function(state, text) {
                    var $dot = $('#voipDockDot');
                    $dot.removeClass('online connecting error');
                    if (state === 'registered') {
                        $dot.addClass('online');
                        $('#voipDockText').text(text || 'Registered');
                    } else if (state === 'connecting') {
                        $dot.addClass('connecting');
                        $('#voipDockText').text('Connecting...');
                    } else if (state === 'error') {
                        $dot.addClass('error');
                        $('#voipDockText').text('SIP Error');
                    } else {
                        $('#voipDockText').text('Softphone');
                    }
                }
            });
            pendingPhone = '';
            if (typeof cb === 'function') cb(window._voipSoftphoneInstance);
        });
    }

    window.openBillsoftFloatingSoftphone = function(phoneToDial) {
        if (phoneToDial) pendingPhone = phoneToDial;
        setFloatingOpen(true);
        if (phoneToDial && window._voipSoftphoneInstance) {
            window._voipSoftphoneInstance.dial(phoneToDial);
        }
    };

    $('#voipDockPill').on('click', function() { setFloatingOpen(true); });
    $('#voipFloatMinBtn').on('click', function() { setFloatingOpen(false); });

    // Make floating card draggable within viewport
    (function makeDraggable() {
        var root = document.getElementById('voipFloatingRoot');
        var handle = document.getElementById('voipFloatingDragBar');
        if (!root || !handle) return;
        var dragging = false, startX = 0, startY = 0, origRight = 18, origBottom = 18;
        handle.addEventListener('mousedown', function(e) {
            if (e.target.closest('a,button')) return;
            dragging = true;
            startX = e.clientX;
            startY = e.clientY;
            origRight = parseInt(window.getComputedStyle(root).right, 10) || 18;
            origBottom = parseInt(window.getComputedStyle(root).bottom, 10) || 18;
            e.preventDefault();
        });
        document.addEventListener('mousemove', function(e) {
            if (!dragging) return;
            var dx = startX - e.clientX;
            var dy = startY - e.clientY;
            var maxRight = Math.max(8, window.innerWidth - root.offsetWidth - 8);
            var maxBottom = Math.max(8, window.innerHeight - root.offsetHeight - 8);
            root.style.right = Math.min(maxRight, Math.max(8, origRight + dx)) + 'px';
            root.style.bottom = Math.min(maxBottom, Math.max(8, origBottom + dy)) + 'px';
        });
        document.addEventListener('mouseup', function() { dragging = false; });
    })();

    var savedOpen = false;
    try { savedOpen = localStorage.getItem('billsoft_voip_dock_open') === '1'; } catch (e) {}
    if (savedOpen) {
        setFloatingOpen(true);
    } else if (autoStart) {
        ensureVoipEngine();
    }
});
</script>
