<?php
require_once __DIR__ . '/includes/db.php';
$base_path = '';
require_once __DIR__ . '/includes/auth.php';

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$appBase   = ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');

// Determine role default landing page
$defaultRel = 'index.php';
if (has_permission('owner_full_access') || (isset($_SESSION['role_name']) && strtolower($_SESSION['role_name']) === 'owner')) {
    $defaultRel = 'owner/index.php';
} elseif (has_permission('noc_full_access')) {
    $defaultRel = 'nocportal/index.php';
} elseif (has_permission('transmission_full_access')) {
    $defaultRel = 'transmission/index.php';
} elseif (has_permission('txbill_full_access')) {
    $defaultRel = 'txbill/index.php';
} elseif (has_permission('manager_full_access')) {
    $defaultRel = 'manager/index.php';
} elseif (has_permission('billing_full_access')) {
    $defaultRel = 'billingportal/index.php';
}

$rawTo = trim((string)($_GET['to'] ?? ''));
$targetUrl = ($appBase !== '' ? $appBase : '') . '/' . $defaultRel;

if ($rawTo !== '' && strpos($rawTo, '//') !== 0 && !preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $rawTo)) {
    $parsed = @parse_url($rawTo);
    $path   = $parsed['path'] ?? '';
    if ($path !== '' && !preg_match('/\/(app_shell|login|logout|voip_popout)\.php$/i', $path)) {
        if ($appBase === '' || strpos($path, $appBase . '/') === 0 || strpos($path, '/') !== 0) {
            $normPath = (strpos($path, '/') === 0) ? $path : (($appBase !== '' ? $appBase : '') . '/' . ltrim($path, '/'));
            $qs = isset($parsed['query']) && $parsed['query'] !== '' ? ('?' . $parsed['query']) : '';
            $frag = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? ('#' . $parsed['fragment']) : '';
            $targetUrl = $normPath . $qs . $frag;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(get_csrf_token()) ?>">
    <title>ISP Billing Software</title>
    <script>
    (function() {
        try {
            var t = localStorage.getItem('billsoft_theme') || 'light';
            if (t === 'dark' || t === 'light') {
                document.documentElement.setAttribute('data-bs-theme', t);
            }
        } catch (e) {}
    })();
    </script>
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: time() ?>">
    <style>
        html, body {
            margin: 0 !important;
            padding: 0 !important;
            width: 100%;
            height: 100%;
            overflow: hidden !important;
        }
        #billsoftAppFrame {
            border: 0;
            width: 100%;
            height: 100vh;
            display: block;
            background: transparent;
        }
    </style>
</head>
<body>
    <iframe id="billsoftAppFrame" name="billsoftAppFrame" src="<?= htmlspecialchars($targetUrl) ?>" allow="microphone; autoplay; clipboard-read; clipboard-write"></iframe>

    <script src="assets/vendor/jquery/jquery-3.7.1.min.js"></script>
    <script>
    $.ajaxSetup({
        beforeSend: function(xhr, settings) {
            if (!/^(GET|HEAD|OPTIONS|TRACE)$/i.test(settings.type) && !this.crossDomain) {
                var csrfToken = $('meta[name="csrf-token"]').attr('content');
                if (csrfToken) xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
            }
        }
    });
    </script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/sweetalert2/sweetalert2.all.min.js"></script>
    <script>
    const Toast = (typeof Swal !== 'undefined') ? Swal.mixin({
        toast: true,
        position: 'bottom-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        customClass: { popup: 'compact-toast', title: 'compact-toast-title', icon: 'compact-toast-icon' },
        didOpen: function(toast) {
            toast.onmouseenter = Swal.stopTimer;
            toast.onmouseleave = Swal.resumeTimer;
        }
    }) : null;
    function showToast(type, message) {
        if (Toast) Toast.fire({ icon: type, title: message });
    }

    (function() {
        var frame = document.getElementById('billsoftAppFrame');
        var appBase = <?= json_encode($appBase) ?>;

        window.billsoftReloadInnerPage = function() {
            try {
                if (frame && frame.contentWindow) {
                    frame.contentWindow.location.reload();
                    return true;
                }
            } catch (e) {}
            return false;
        };

        window.BillsoftVoipDial = function(phone) {
            var clean = String(phone || '').replace(/[^0-9+*#]/g, '');
            if (clean.length === 10 && clean.charAt(0) === '1') {
                clean = '0' + clean;
            }
            if (typeof window.openBillsoftFloatingSoftphone === 'function') {
                if (!clean) {
                    var panel = document.getElementById('voipFloatingPanel');
                    if (panel && !panel.classList.contains('d-none')) {
                        var minBtn = document.getElementById('voipFloatMinBtn');
                        if (minBtn) minBtn.click();
                        return;
                    }
                }
                window.openBillsoftFloatingSoftphone(clean);
            }
        };

        function resolvePortalHistoryUrl(innerPathname) {
            var portals = ['owner', 'manager', 'nocportal', 'billingportal', 'transmission', 'txbill', 'defaultportal'];
            var lower = String(innerPathname || '').toLowerCase();
            for (var i = 0; i < portals.length; i++) {
                if (lower.indexOf('/' + portals[i] + '/') !== -1) {
                    return (appBase || '') + '/' + portals[i] + '/voip_portal.php';
                }
            }
            return (appBase || '') + '/voip_portal.php';
        }

        function attachRefreshShortcut(win) {
            if (!win || win._billsoftF5Bound) return;
            win._billsoftF5Bound = true;
            win.addEventListener('keydown', function(e) {
                var isF5 = (e.key === 'F5' || e.keyCode === 116);
                var isCtrlR = ((e.ctrlKey || e.metaKey) && (e.key === 'r' || e.key === 'R' || e.keyCode === 82));
                if (isF5 || isCtrlR) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.billsoftReloadInnerPage();
                }
            }, true);
        }

        attachRefreshShortcut(window);

        function syncFrameState() {
            try {
                var iw = frame.contentWindow;
                var idoc = frame.contentDocument || (iw && iw.document);
                if (!iw || !idoc) return;

                var loc = iw.location;
                if (/\/(login|logout)\.php$/i.test(loc.pathname || '')) {
                    window.location.replace(loc.href);
                    return;
                }

                // Sync browser address bar & tab title seamlessly
                var fullRel = (loc.pathname || '') + (loc.search || '') + (loc.hash || '');
                if (fullRel && fullRel.indexOf('app_shell.php') === -1) {
                    history.replaceState(null, '', fullRel);
                }
                if (idoc.title) {
                    document.title = idoc.title;
                }

                // Sync dark/light theme with inner page
                var innerTheme = idoc.documentElement && idoc.documentElement.getAttribute('data-bs-theme');
                if (innerTheme === 'dark' || innerTheme === 'light') {
                    document.documentElement.setAttribute('data-bs-theme', innerTheme);
                }

                // Point softphone History link to current portal inside frame
                var histLink = document.getElementById('voipFloatHistoryLink');
                if (histLink) {
                    histLink.setAttribute('href', resolvePortalHistoryUrl(loc.pathname));
                    histLink.setAttribute('target', 'billsoftAppFrame');
                }

                // Intercept F5 / Ctrl+R inside inner iframe so softphone stays connected
                attachRefreshShortcut(iw);

                // Unlock parent Web Audio API when user clicks or types inside inner iframe
                if (!iw._billsoftAudioUnlockBound) {
                    iw._billsoftAudioUnlockBound = true;
                    var unlockParentAudio = function() {
                        try {
                            if (window._voipSoftphoneInstance && typeof window._voipSoftphoneInstance.unlockAudio === 'function') {
                                window._voipSoftphoneInstance.unlockAudio();
                            }
                        } catch (err) {}
                    };
                    iw.addEventListener('click', unlockParentAudio, { passive: true });
                    iw.addEventListener('keydown', unlockParentAudio, { passive: true });
                }
            } catch (e) {}
        }

        frame.addEventListener('load', syncFrameState);
        if (frame.contentDocument && frame.contentDocument.readyState === 'complete' && frame.contentWindow && frame.contentWindow.location.href !== 'about:blank') {
            syncFrameState();
        }

        // Warn user only if they try to close/reload the top browser tab while a live VoIP call is active
        window.addEventListener('beforeunload', function(e) {
            try {
                if (window._voipSoftphoneInstance && typeof window._voipSoftphoneInstance.hasActiveCall === 'function' && window._voipSoftphoneInstance.hasActiveCall()) {
                    e.preventDefault();
                    e.returnValue = 'A VoIP call is currently active. Reloading or closing this tab will disconnect the call.';
                    return e.returnValue;
                }
            } catch (err) {}
        });
    })();
    </script>
    <?php include __DIR__ . '/includes/voip_floating_widget.php'; ?>
</body>
</html>
