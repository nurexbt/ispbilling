<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ny_is_customer_portal = !empty($ny_is_customer_portal);
$ny_should_render = $ny_is_customer_portal
    ? !empty($_SESSION['show_cp_new_year_2027_modal'])
    : !empty($_SESSION['show_new_year_2027_modal']);

if (!$ny_should_render) {
    return;
}

$ny_recipient_name = '';
if ($ny_is_customer_portal && !empty($_SESSION['customer_name'])) {
    $ny_recipient_name = trim((string) $_SESSION['customer_name']);
} elseif (!empty($_SESSION['username'])) {
    $ny_recipient_name = trim((string) $_SESSION['username']);
}

$ny_company_name = '';
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $ny_res = @$conn->query("SELECT company_name FROM company_tbl LIMIT 1");
        if ($ny_res && ($ny_row = $ny_res->fetch_assoc()) && !empty($ny_row['company_name'])) {
            $ny_company_name = trim((string) $ny_row['company_name']);
        }
    } catch (Throwable $e) {
        // Ignore optional company lookup errors
    }
}

$ny_ack_url = $ny_is_customer_portal
    ? '../ajax/ack_new_year_greeting.php'
    : ((isset($base_path) ? $base_path : '') . 'ajax/ack_new_year_greeting.php');
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Baloo+Da+2:wght@500;600;700&family=Galada&family=Hind+Siliguri:wght@500;600;700&display=swap" rel="stylesheet">
<style>
    #newYear2027Modal .modal-dialog {
        max-width: 520px;
    }

    #newYear2027Modal .ny27-card {
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(251, 191, 36, 0.35);
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.32), 0 0 0 1px rgba(255, 255, 255, 0.08);
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-card,
    body.dark-mode #newYear2027Modal .ny27-card {
        background: #0f172a;
        border-color: rgba(251, 191, 36, 0.3);
        color: #f8fafc;
    }

    #newYear2027Modal .ny27-hero {
        position: relative;
        padding: 32px 28px 26px;
        text-align: center;
        color: #ffffff;
        background: radial-gradient(circle at 20% 20%, rgba(251, 191, 36, 0.24), transparent 45%),
                    radial-gradient(circle at 82% 28%, rgba(56, 189, 248, 0.22), transparent 42%),
                    linear-gradient(135deg, #0f172a 0%, #1e1b4b 52%, #0f766e 100%);
        overflow: hidden;
    }

    #newYear2027Modal .ny27-close-btn {
        position: absolute;
        top: 14px;
        right: 14px;
        z-index: 5;
        width: 34px;
        height: 34px;
        border-radius: 50%;
        border: 1px solid rgba(255, 255, 255, 0.25);
        background: rgba(15, 23, 42, 0.45);
        color: #f8fafc;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: transform 0.2s ease, background 0.2s ease;
    }

    #newYear2027Modal .ny27-close-btn:hover {
        background: rgba(255, 255, 255, 0.2);
        transform: rotate(90deg);
    }

    #newYear2027Modal .ny27-pill {
        position: relative;
        z-index: 2;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 14px;
        border-radius: 999px;
        background: rgba(251, 191, 36, 0.16);
        border: 1px solid rgba(253, 224, 71, 0.45);
        color: #fde68a;
        font-size: 0.74rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        margin-bottom: 12px;
    }

    #newYear2027Modal .ny27-year-badge {
        position: relative;
        z-index: 2;
        font-size: 3.15rem;
        font-weight: 800;
        line-height: 1;
        letter-spacing: 0.04em;
        background: linear-gradient(135deg, #fef08a 0%, #f59e0b 48%, #fde047 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        filter: drop-shadow(0 6px 18px rgba(245, 158, 11, 0.35));
        margin-bottom: 6px;
    }

    #newYear2027Modal .ny27-subtitle {
        position: relative;
        z-index: 2;
        font-size: 1.25rem;
        font-weight: 700;
        letter-spacing: 0.01em;
        color: #f8fafc;
        margin: 0;
    }

    #newYear2027Modal .ny27-confetti-layer {
        position: absolute;
        inset: 0;
        pointer-events: none;
        overflow: hidden;
        z-index: 1;
    }

    #newYear2027Modal .ny27-sparkle {
        position: absolute;
        border-radius: 999px;
        opacity: 0.85;
        animation: ny27Float 4.2s ease-in-out infinite;
    }

    #newYear2027Modal .ny27-s1 { width: 8px; height: 8px; background: #fde047; top: 18%; left: 12%; animation-delay: 0s; }
    #newYear2027Modal .ny27-s2 { width: 10px; height: 4px; background: #38bdf8; top: 26%; left: 82%; transform: rotate(35deg); animation-delay: 0.6s; }
    #newYear2027Modal .ny27-s3 { width: 6px; height: 6px; background: #34d399; top: 68%; left: 16%; animation-delay: 1.1s; }
    #newYear2027Modal .ny27-s4 { width: 9px; height: 9px; background: #fbbf24; top: 72%; left: 84%; animation-delay: 1.5s; }
    #newYear2027Modal .ny27-s5 { width: 12px; height: 4px; background: #f472b6; top: 44%; left: 8%; transform: rotate(-28deg); animation-delay: 0.9s; }
    #newYear2027Modal .ny27-s6 { width: 7px; height: 7px; background: #a7f3d0; top: 16%; left: 72%; animation-delay: 2s; }
    #newYear2027Modal .ny27-s7 { width: 11px; height: 4px; background: #fde047; top: 58%; left: 90%; transform: rotate(45deg); animation-delay: 0.3s; }
    #newYear2027Modal .ny27-s8 { width: 6px; height: 6px; background: #93c5fd; top: 82%; left: 32%; animation-delay: 1.8s; }

    @keyframes ny27Float {
        0%, 100% { transform: translateY(0px) scale(1); opacity: 0.75; }
        50% { transform: translateY(-9px) scale(1.18); opacity: 1; }
    }

    #newYear2027Modal .ny27-body {
        padding: 26px 28px 24px;
        text-align: center;
    }

    #newYear2027Modal .ny27-greeting-user {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 999px;
        font-size: 0.84rem;
        font-weight: 600;
        color: #0f766e;
        background: rgba(15, 118, 110, 0.1);
        margin-bottom: 14px;
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-greeting-user,
    body.dark-mode #newYear2027Modal .ny27-greeting-user {
        color: #5eead4;
        background: rgba(45, 212, 191, 0.14);
    }

    #newYear2027Modal .ny27-message-box {
        padding: 18px 20px;
        border-radius: 16px;
        background: linear-gradient(135deg, rgba(251, 191, 36, 0.1) 0%, rgba(16, 185, 129, 0.08) 100%);
        border: 1px solid rgba(245, 158, 11, 0.28);
        margin-bottom: 14px;
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-message-box,
    body.dark-mode #newYear2027Modal .ny27-message-box {
        background: linear-gradient(135deg, rgba(251, 191, 36, 0.12) 0%, rgba(20, 184, 166, 0.1) 100%);
        border-color: rgba(251, 191, 36, 0.25);
    }

    #newYear2027Modal .ny27-bn-text {
        font-family: 'Hind Siliguri', 'Baloo Da 2', 'Kalpurush', 'SolaimanLipi', 'Noto Sans Bengali', 'Nirmala UI', sans-serif;
        font-size: 1.14rem;
        font-weight: 600;
        line-height: 1.9;
        letter-spacing: 0.01em;
        color: #1e293b;
        margin: 0 0 10px 0;
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-bn-text,
    body.dark-mode #newYear2027Modal .ny27-bn-text {
        color: #f8fafc;
    }

    #newYear2027Modal .ny27-bn-signoff {
        font-family: 'Galada', 'Baloo Da 2', 'Hind Siliguri', 'Kalpurush', 'SolaimanLipi', cursive, sans-serif;
        font-size: 1.68rem;
        font-weight: 400;
        line-height: 1.45;
        display: inline-block;
        margin-top: 2px;
        background: linear-gradient(135deg, #b45309 0%, #0f766e 55%, #1d4ed8 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-bn-signoff,
    body.dark-mode #newYear2027Modal .ny27-bn-signoff {
        background: linear-gradient(135deg, #fde047 0%, #f59e0b 48%, #34d399 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    #newYear2027Modal .ny27-subnote {
        font-size: 0.87rem;
        color: #64748b;
        margin-bottom: 20px;
    }

    [data-bs-theme="dark"] #newYear2027Modal .ny27-subnote,
    body.dark-mode #newYear2027Modal .ny27-subnote {
        color: #94a3b8;
    }

    #newYear2027Modal .ny27-cta-btn {
        border: none;
        border-radius: 12px;
        padding: 11px 28px;
        font-weight: 600;
        font-size: 0.95rem;
        color: #ffffff;
        background: linear-gradient(135deg, #0f766e 0%, #2563eb 100%);
        box-shadow: 0 10px 24px rgba(37, 99, 235, 0.26);
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }

    #newYear2027Modal .ny27-cta-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 14px 28px rgba(37, 99, 235, 0.34);
        color: #ffffff;
    }
</style>

<div class="modal fade" id="newYear2027Modal" tabindex="-1" aria-labelledby="newYear2027ModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ny27-card">
            <div class="ny27-hero">
                <button type="button" class="ny27-close-btn" data-bs-dismiss="modal" aria-label="Close">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/>
                    </svg>
                </button>
                <div class="ny27-confetti-layer" aria-hidden="true">
                    <span class="ny27-sparkle ny27-s1"></span>
                    <span class="ny27-sparkle ny27-s2"></span>
                    <span class="ny27-sparkle ny27-s3"></span>
                    <span class="ny27-sparkle ny27-s4"></span>
                    <span class="ny27-sparkle ny27-s5"></span>
                    <span class="ny27-sparkle ny27-s6"></span>
                    <span class="ny27-sparkle ny27-s7"></span>
                    <span class="ny27-sparkle ny27-s8"></span>
                </div>
                <div class="ny27-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2l2.39 6.61L21 11l-6.61 2.39L12 20l-2.39-6.61L3 11l6.61-2.39L12 2z"/>
                    </svg>
                    <span>Season&apos;s Greetings</span>
                </div>
                <div class="ny27-year-badge">2027</div>
                <h4 class="ny27-subtitle" id="newYear2027ModalLabel">Happy New Year 2027!</h4>
            </div>
            <div class="ny27-body">
                <?php if ($ny_recipient_name !== ''): ?>
                    <div class="ny27-greeting-user">
                        Dear <?php echo htmlspecialchars($ny_recipient_name, ENT_QUOTES, 'UTF-8'); ?>,
                    </div>
                <?php endif; ?>

                <div class="ny27-message-box">
                    <p class="ny27-bn-text" lang="bn">
                        নতুন বছর ২০২৭-এ আপনার এবং আপনার পরিবার ও বন্ধুদের জন্য রইল অফুরন্ত শুভকামনা। প্রতিটি দিন কাটুক সুস্বাস্থ্য, হাসি-খুশি আর সফলতায়।
                    </p>
                    <div class="ny27-bn-signoff" lang="bn">শুভ নববর্ষ!</div>
                </div>

                <div class="ny27-subnote">
                    Wishing you prosperity, peace, and success throughout 2027<?php echo $ny_company_name !== '' ? ' &mdash; ' . htmlspecialchars($ny_company_name, ENT_QUOTES, 'UTF-8') : ''; ?>.
                </div>

                <button type="button" class="btn ny27-cta-btn d-inline-flex align-items-center justify-content-center gap-2" data-bs-dismiss="modal">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2l2.39 6.61L21 11l-6.61 2.39L12 20l-2.39-6.61L3 11l6.61-2.39L12 2z"/>
                    </svg>
                    <span>Celebrate &amp; Continue</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var isCustomerPortal = <?php echo $ny_is_customer_portal ? 'true' : 'false'; ?>;
    var isInsideShell = window.self !== window.top;
    var hasNoShell = /[?&]no_shell=1(?:&|$)/.test(window.location.search);

    // Wait for the visible inner dashboard inside app_shell.php before showing & clearing the flag
    if (!isCustomerPortal && !isInsideShell && !hasNoShell) {
        return;
    }

    function showNewYearModalOnce() {
        var modalEl = document.getElementById('newYear2027Modal');
        if (!modalEl || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
            return;
        }

        setTimeout(function() {
            var modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalInstance.show();

            var ackUrl = <?php echo json_encode($ny_ack_url); ?>;
            if (typeof fetch === 'function') {
                fetch(ackUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    keepalive: true
                }).catch(function() {});
            } else if (window.jQuery) {
                window.jQuery.post(ackUrl);
            }
        }, 250);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', showNewYearModalOnce);
    } else {
        showNewYearModalOnce();
    }
})();
</script>
