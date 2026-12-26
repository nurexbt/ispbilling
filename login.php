<?php
$base_path = '';
require_once 'includes/db.php';
require_once 'includes/auth.php';

$company_name = 'Linko Communication';
$company_logo = '';
if (isset($conn) && $conn instanceof mysqli) {
    $c_res = @$conn->query("SELECT company_name, logo_path FROM company_tbl LIMIT 1");
    if ($c_res && $c_res->num_rows > 0) {
        $c_row = $c_res->fetch_assoc();
        if (!empty(trim((string)($c_row['company_name'] ?? '')))) {
            $company_name = trim((string)$c_row['company_name']);
        }
        if (!empty(trim((string)($c_row['logo_path'] ?? '')))) {
            $company_logo = trim((string)$c_row['logo_path']);
        }
    }
}
$words = preg_split('/\s+/', trim($company_name));
$company_initials = count($words) >= 2
    ? strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1))
    : strtoupper(substr($company_name, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= htmlspecialchars($company_name) ?></title>
    <script>if (window.top !== window.self) { try { window.top.location.replace(window.location.href); } catch (e) {} }</script>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root {
            --brand-primary: #2563eb;
            --brand-cyan: #0ea5e9;
            --slate-900: #0f172a;
            --slate-800: #1e293b;
            --slate-600: #475569;
            --slate-500: #64748b;
            --slate-200: #e2e8f0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--slate-800);
            background-color: #eef4fb;
            background-image:
                radial-gradient(circle at 12% 18%, rgba(14, 165, 233, 0.16) 0%, transparent 42%),
                radial-gradient(circle at 88% 15%, rgba(37, 99, 235, 0.14) 0%, transparent 40%),
                radial-gradient(circle at 75% 88%, rgba(99, 102, 241, 0.12) 0%, transparent 44%);
            position: relative;
            overflow-x: hidden;
        }

        /* Subtle geometric dot backdrop */
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background-image: radial-gradient(rgba(15, 23, 42, 0.06) 1px, transparent 1px);
            background-size: 24px 24px;
            pointer-events: none;
            z-index: 0;
        }

        .login-shell {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 900px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-radius: 24px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            box-shadow:
                0 25px 60px -15px rgba(15, 23, 42, 0.18),
                0 8px 24px -6px rgba(37, 99, 235, 0.12);
            animation: cardReveal 0.45s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes cardReveal {
            from { opacity: 0; transform: translateY(14px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Left Brand Showcase Panel */
        .login-showcase {
            position: relative;
            padding: 2.5rem 2.25rem;
            color: #ffffff;
            background: linear-gradient(145deg, #0f172a 0%, #172554 52%, #0c4a6e 100%);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        .login-showcase::before {
            content: "";
            position: absolute;
            width: 320px;
            height: 320px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(56, 189, 248, 0.28) 0%, transparent 70%);
            top: -90px;
            right: -90px;
            pointer-events: none;
        }

        .login-showcase::after {
            content: "";
            position: absolute;
            width: 260px;
            height: 260px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.26) 0%, transparent 70%);
            bottom: -80px;
            left: -70px;
            pointer-events: none;
        }

        .showcase-top,
        .showcase-mid,
        .showcase-bottom {
            position: relative;
            z-index: 2;
        }

        .brand-row {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-badge {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: linear-gradient(135deg, #38bdf8 0%, #2563eb 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 800;
            color: #ffffff;
            box-shadow: 0 10px 24px -6px rgba(56, 189, 248, 0.5);
            overflow: hidden;
            flex-shrink: 0;
        }

        .brand-badge.has-logo {
            background: #ffffff;
            padding: 5px;
        }

        .brand-badge img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .brand-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11px;
            font-weight: 600;
            color: #7dd3fc;
            background: rgba(56, 189, 248, 0.14);
            border: 1px solid rgba(125, 211, 252, 0.25);
            padding: 3px 9px;
            border-radius: 999px;
            margin-top: 3px;
        }

        .showcase-headline {
            font-size: 1.45rem;
            font-weight: 800;
            line-height: 1.25;
            letter-spacing: -0.02em;
            margin: 1.75rem 0 0.75rem;
            color: #f8fafc;
        }

        .showcase-desc {
            font-size: 0.85rem;
            line-height: 1.55;
            color: rgba(226, 232, 240, 0.82);
            margin-bottom: 1.5rem;
        }

        .feature-list {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0.65rem 0.85rem;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(8px);
        }

        .feature-ico {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: rgba(56, 189, 248, 0.18);
            color: #7dd3fc;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
        }

        .feature-title {
            font-size: 0.82rem;
            font-weight: 600;
            color: #f1f5f9;
            line-height: 1.2;
        }

        .feature-sub {
            font-size: 0.73rem;
            color: rgba(203, 213, 225, 0.75);
            margin-top: 2px;
        }

        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 11.5px;
            color: rgba(226, 232, 240, 0.85);
            margin-top: 1.5rem;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #22c55e;
            box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.25);
        }

        /* Right Form Panel */
        .login-form-pane {
            padding: 2.6rem 2.35rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }

        .mobile-brand {
            display: none;
            align-items: center;
            gap: 10px;
            margin-bottom: 1.25rem;
        }

        .pane-title {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--slate-900);
            letter-spacing: -0.02em;
            margin-bottom: 0.35rem;
        }

        .pane-sub {
            font-size: 0.85rem;
            color: var(--slate-500);
            margin-bottom: 1.6rem;
        }

        .form-label {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--slate-600);
            text-transform: uppercase;
            letter-spacing: 0.45px;
            margin-bottom: 0.42rem;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap .form-control {
            height: 46px;
            background-color: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.65rem 2.75rem 0.65rem 2.7rem;
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--slate-800);
            transition: all 0.2s ease;
        }

        .input-wrap .form-control:focus {
            background-color: #ffffff;
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
        }

        .input-wrap .form-control::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .field-ico {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 1rem;
            pointer-events: none;
            transition: color 0.2s ease;
        }

        .input-wrap .form-control:focus ~ .field-ico {
            color: var(--brand-primary);
        }

        .pwd-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 32px;
            height: 32px;
            border: none;
            background: transparent;
            color: #94a3b8;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 0.15s, color 0.15s;
        }

        .pwd-toggle:hover {
            background: #eef2ff;
            color: var(--brand-primary);
        }

        .btn-auth {
            height: 46px;
            border: none;
            border-radius: 12px;
            font-size: 0.92rem;
            font-weight: 700;
            letter-spacing: 0.2px;
            color: #ffffff;
            background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);
            box-shadow: 0 10px 22px -6px rgba(37, 99, 235, 0.42);
            transition: all 0.2s ease;
        }

        .btn-auth:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 14px 26px -6px rgba(37, 99, 235, 0.5);
            background: linear-gradient(135deg, #0284c7 0%, #1d4ed8 100%);
            color: #ffffff;
        }

        .btn-auth:active:not(:disabled) {
            transform: translateY(0);
        }

        .btn-auth.is-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            box-shadow: 0 10px 22px -6px rgba(16, 185, 129, 0.42) !important;
        }

        .alert-danger-custom {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            border-radius: 12px;
            font-size: 0.81rem;
            font-weight: 500;
            padding: 0.65rem 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 1.1rem;
            animation: shakeAlert 0.32s ease;
        }

        @keyframes shakeAlert {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        .caps-hint {
            font-size: 11px;
            color: #d97706;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .login-footer {
            margin-top: 1.75rem;
            padding-top: 1rem;
            border-top: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 11.5px;
            color: #94a3b8;
        }

        @media (max-width: 767.98px) {
            .login-shell {
                grid-template-columns: 1fr;
                max-width: 420px;
                border-radius: 20px;
            }
            .login-showcase {
                display: none;
            }
            .mobile-brand {
                display: flex;
            }
            .login-form-pane {
                padding: 2rem 1.5rem;
            }
        }
    </style>
</head>
<body>

<div class="login-shell">
    <!-- Left Brand Showcase -->
    <div class="login-showcase">
        <div class="showcase-top">
            <div class="brand-row">
                <div class="brand-badge <?= $company_logo ? 'has-logo' : '' ?>">
                    <?php if ($company_logo): ?>
                        <img src="<?= htmlspecialchars($company_logo) ?>" alt="Logo">
                    <?php else: ?>
                        <?= htmlspecialchars($company_initials) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="fw-bold fs-6 text-white lh-sm"><?= htmlspecialchars($company_name) ?></div>
                    <span class="brand-tag"><i class="bi bi-broadcast-pin"></i> ISP Billing &amp; NOC ERP</span>
                </div>
            </div>
        </div>

        <div class="showcase-mid">
            <h2 class="showcase-headline">Complete ISP Operations in One Control Center</h2>
            <p class="showcase-desc">Manage subscribers, MikroTik routers, collections, store inventory, and customer voice calls seamlessly.</p>

            <div class="feature-list">
                <div class="feature-item">
                    <div class="feature-ico"><i class="bi bi-router"></i></div>
                    <div>
                        <div class="feature-title">MikroTik PPPoE &amp; Expiry Sync</div>
                        <div class="feature-sub">Real-time status sync &amp; scheduled cutoff control</div>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-ico"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <div class="feature-title">Month-Wise Collections &amp; Ledgers</div>
                        <div class="feature-sub">Accurate billing, handovers &amp; collector tracking</div>
                    </div>
                </div>
                <div class="feature-item">
                    <div class="feature-ico"><i class="bi bi-headset"></i></div>
                    <div>
                        <div class="feature-title">Softphone, SMS &amp; Support Desk</div>
                        <div class="feature-sub">Integrated WebRTC calls &amp; instant notifications</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="showcase-bottom">
            <div class="status-chip">
                <span class="status-dot"></span>
                <span>Secure Session &bull; Encrypted Portal Access</span>
            </div>
        </div>
    </div>

    <!-- Right Sign-In Form -->
    <div class="login-form-pane">
        <div class="mobile-brand">
            <div class="brand-badge <?= $company_logo ? 'has-logo' : '' ?>" style="width: 42px; height: 42px; font-size: 16px;">
                <?php if ($company_logo): ?>
                    <img src="<?= htmlspecialchars($company_logo) ?>" alt="Logo">
                <?php else: ?>
                    <?= htmlspecialchars($company_initials) ?>
                <?php endif; ?>
            </div>
            <div>
                <div class="fw-bold text-slate-900" style="font-size: 15px; line-height: 1.2;"><?= htmlspecialchars($company_name) ?></div>
                <div class="text-slate-500" style="font-size: 11px;">ERP Portal Login</div>
            </div>
        </div>

        <h1 class="pane-title">Welcome back</h1>
        <p class="pane-sub">Sign in with your portal username and password to continue.</p>

        <div id="loginAlert" class="alert-danger-custom d-none" role="alert">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
            <span id="loginAlertText"></span>
        </div>

        <form id="loginForm" novalidate>
            <div class="mb-3">
                <label class="form-label" for="loginUsername">Username</label>
                <div class="input-wrap">
                    <input type="text" id="loginUsername" name="username" class="form-control shadow-none" required placeholder="Enter your username" autocomplete="username" autofocus>
                    <i class="bi bi-person-fill field-ico"></i>
                </div>
            </div>

            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label mb-0" for="loginPassword">Password</label>
                    <span id="capsLockHint" class="caps-hint d-none"><i class="bi bi-capslock-fill"></i> Caps Lock On</span>
                </div>
                <div class="input-wrap">
                    <input type="password" id="loginPassword" name="password" class="form-control shadow-none" required placeholder="Enter your password" autocomplete="current-password">
                    <i class="bi bi-shield-lock-fill field-ico"></i>
                    <button type="button" id="togglePasswordBtn" class="pwd-toggle" tabindex="-1" aria-label="Show or hide password" title="Show/Hide password">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" id="loginSubmitBtn" class="btn btn-auth w-100">
                <i class="bi bi-box-arrow-in-right me-2"></i>Sign In to Portal
            </button>
        </form>

        <div class="login-footer">
            <span>&copy; <?= date('Y') ?> <?= htmlspecialchars($company_name) ?></span>
            <span><i class="bi bi-lock-fill me-1"></i>Protected ERP</span>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
$(document).ready(function() {
    $('#togglePasswordBtn').on('click', function() {
        var $pwd = $('#loginPassword');
        var $ico = $(this).find('i');
        var show = ($pwd.attr('type') === 'password');
        $pwd.attr('type', show ? 'text' : 'password');
        $ico.toggleClass('bi-eye', !show).toggleClass('bi-eye-slash', show);
    });

    $('#loginPassword').on('keydown keyup', function(e) {
        if (e.originalEvent && typeof e.originalEvent.getModifierState === 'function') {
            var capsOn = e.originalEvent.getModifierState('CapsLock');
            $('#capsLockHint').toggleClass('d-none', !capsOn);
        }
    });

    $('#loginForm').on('submit', function(e) {
        e.preventDefault();
        var u = $.trim($('#loginUsername').val());
        var p = $('#loginPassword').val();
        if (!u || !p) {
            $('#loginAlertText').text('Please enter both username and password.');
            $('#loginAlert').removeClass('d-none');
            return;
        }

        var $btn = $('#loginSubmitBtn');
        var originalText = $btn.html();

        $btn.html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Authenticating...');
        $btn.prop('disabled', true);
        $('#loginAlert').addClass('d-none');

        $.ajax({
            url: 'ajax/login_action.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                if (response && response.status === 'success') {
                    $btn.html('<i class="bi bi-check-circle-fill me-2"></i>Access Granted');
                    $btn.addClass('is-success');
                    setTimeout(function() {
                        window.location.href = response.redirect;
                    }, 450);
                } else {
                    $('#loginAlertText').text((response && response.message) || 'Invalid credentials.');
                    $('#loginAlert').removeClass('d-none');
                    $btn.html(originalText).prop('disabled', false);
                }
            },
            error: function() {
                $('#loginAlertText').text('Server communication error. Please try again.');
                $('#loginAlert').removeClass('d-none');
                $btn.html(originalText).prop('disabled', false);
            }
        });
    });
});
</script>

</body>
</html>
