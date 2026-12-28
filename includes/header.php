<?php 
$base_path = isset($base_path) ? $base_path : ''; 
require_once __DIR__ . '/auth.php';

$header_company_name = 'My Company';
$header_company_logo = '';
$header_inactive_alerts = [];
$header_inactive_today_count = 0;
$header_inactive_total_count = 0;

$script_path_hdr = $_SERVER['SCRIPT_NAME'] ?? '';
$portal_customer_url = 'customer.php';
if (strpos($script_path_hdr, '/owner/') !== false) {
    $portal_customer_url = $base_path . 'owner/customer.php';
} elseif (strpos($script_path_hdr, '/manager/') !== false) {
    $portal_customer_url = $base_path . 'manager/customer.php';
} elseif (strpos($script_path_hdr, '/nocportal/') !== false) {
    $portal_customer_url = $base_path . 'nocportal/customer.php';
} elseif (strpos($script_path_hdr, '/billingportal/') !== false) {
    $portal_customer_url = $base_path . 'billingportal/customer.php';
} elseif (strpos($script_path_hdr, '/transmission/') !== false) {
    $portal_customer_url = $base_path . 'transmission/customer.php';
} elseif (strpos($script_path_hdr, '/txbill/') !== false) {
    $portal_customer_url = $base_path . 'txbill/customer.php';
} elseif (strpos($script_path_hdr, '/defaultportal/') !== false) {
    $portal_customer_url = $base_path . 'defaultportal/customer.php';
} else {
    $portal_customer_url = $base_path . 'customer.php';
}
$portal_disc_url = (strpos($script_path_hdr, '/owner/') !== false)
    ? ($base_path . 'owner/disconnected_customers.php')
    : ((strpos($script_path_hdr, '/manager/') !== false)
        ? ($base_path . 'manager/disconnected_customers.php')
        : ($base_path . 'disconnected_customers.php'));

if (isset($conn) && $conn instanceof mysqli) {
    $c_res_hdr = $conn->query("SELECT company_name, logo_path FROM company_tbl LIMIT 1");
    if ($c_res_hdr && $c_res_hdr->num_rows > 0) {
        $c_row_hdr = $c_res_hdr->fetch_assoc();
        $header_company_name = htmlspecialchars($c_row_hdr['company_name']);
        if (!empty($c_row_hdr['logo_path'])) {
            $header_company_logo = $base_path . htmlspecialchars($c_row_hdr['logo_path']);
        }
    }

    if (isset($_SESSION['user_id'])) {
        $alert_cnt_res = @$conn->query("SELECT 
                COUNT(*) AS total_due,
                SUM(CASE WHEN inactive_effective_date = CURDATE() THEN 1 ELSE 0 END) AS today_due
            FROM customer_tbl 
            WHERE LOWER(COALESCE(status, 'Active')) = 'inactive' 
              AND inactive_effective_date IS NOT NULL 
              AND inactive_effective_date <= CURDATE()");
        if ($alert_cnt_res && ($ac = $alert_cnt_res->fetch_assoc())) {
            $header_inactive_total_count = intval($ac['total_due'] ?? 0);
            $header_inactive_today_count = intval($ac['today_due'] ?? 0);
        }

        if ($header_inactive_total_count > 0) {
            $alert_list_res = @$conn->query("SELECT c.id, c.name, c.username, c.phone, c.inactive_date, c.inactive_effective_date, a.area_name
                FROM customer_tbl c
                LEFT JOIN area_tbl a ON c.area_id = a.id
                WHERE LOWER(COALESCE(c.status, 'Active')) = 'inactive'
                  AND c.inactive_effective_date IS NOT NULL
                  AND c.inactive_effective_date <= CURDATE()
                ORDER BY (c.inactive_effective_date = CURDATE()) DESC, c.inactive_effective_date DESC, c.id DESC
                LIMIT 15");
            if ($alert_list_res) {
                while ($ar = $alert_list_res->fetch_assoc()) {
                    $header_inactive_alerts[] = $ar;
                }
            }
        }
    }
}
$header_company_initials = strtoupper(substr($header_company_name, 0, 2));
$today_ymd_hdr = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(get_csrf_token()); ?>">
    <title>ISP Billing Software</title>
    <?php if (isset($_SESSION['user_id']) && strpos($_SERVER['SCRIPT_NAME'] ?? '', '/customerportal/') === false): ?>
    <script>
    (function() {
        var p = window.location.pathname || '';
        if (window.self === window.top && !window.opener && !/[?&]no_shell=1/.test(window.location.search) && !/\/(app_shell|login|logout|voip_popout|print_[^\/]*|invoice[^\/]*)\.php$/i.test(p)) {
            window.location.replace(<?= json_encode($base_path . 'app_shell.php') ?> + '?to=' + encodeURIComponent(p + window.location.search + window.location.hash));
        }
    })();
    </script>
    <?php endif; ?>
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
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS -->
    <link href="<?php echo $base_path; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    
    <!-- DataTables Bootstrap 5 CSS -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/vendor/datatables/css/dataTables.bootstrap5.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/components.css">
</head>
<body class="bg-light">

<div class="wrapper d-flex flex-column vh-100">
    <!-- Main Header -->
    <header class="main-header bg-white d-flex align-items-center justify-content-between px-4 position-fixed" style="top: 0; right: 0; z-index: 1040; transition: all 0.3s;">
        
        <div class="header-left d-flex flex-column justify-content-center">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-light d-md-none border-0 shadow-sm rounded-circle d-flex align-items-center justify-content-center" id="sidebarToggle" style="width: 35px; height: 35px;">
                    <i class="bi bi-three-dots-vertical fs-5 text-primary"></i>
                </button>
                
                <!-- Mobile Logo and Company Name -->
                <div class="d-md-none d-flex align-items-center ms-2">
                    <?php if ($header_company_logo): ?>
                    <img src="<?php echo $header_company_logo; ?>" alt="Logo" style="height: 28px; width: auto; object-fit: contain;" class="me-2">
                    <?php else: ?>
                    <div class="bg-primary text-white rounded d-flex align-items-center justify-content-center me-2" style="width: 28px; height: 28px; font-size: 12px; font-weight: bold;">
                        <?php echo $header_company_initials; ?>
                    </div>
                    <?php endif; ?>
                    <h5 class="mb-0 fw-bold text-slate-800" style="font-size: 0.95rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 120px;">
                        <?php echo $header_company_name; ?>
                    </h5>
                </div>

                <!-- Desktop Page Title -->
                <h5 class="mb-0 fw-bold text-slate-700 text-uppercase d-none d-md-block" style="font-size: 0.95rem;"><?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></h5>
            </div>
            <small class="text-slate-500 ms-md-0 ms-5 d-none d-md-block" style="font-size: 0.75rem;"><?php echo isset($page_subtitle) ? $page_subtitle : 'Real-time system overview'; ?></small>
        </div>

        <div class="header-right d-flex align-items-center gap-3 gap-md-4">
            
            <!-- Light / Dark Switch & Timer -->
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="themeToggleBtn" class="theme-switch-btn" role="switch" aria-checked="false" aria-label="Toggle dark mode" title="Switch Light / Dark theme">
                    <span class="theme-switch-track">
                        <span class="theme-switch-icon sun"><i class="bi bi-sun-fill"></i></span>
                        <span class="theme-switch-icon moon"><i class="bi bi-moon-stars-fill"></i></span>
                        <span class="theme-switch-thumb"></span>
                    </span>
                    <span class="theme-switch-label d-none d-sm-inline">Light</span>
                </button>
                <span class="text-slate-500 fw-medium font-monospace d-none d-md-inline" style="font-size: 0.8rem;" id="header-time">02:05:45</span>
            </div>

            <!-- Soft Page Refresh (keeps active VoIP call connected) & VoIP Softphone Launcher -->
            <button type="button" onclick="window.location.reload();" class="btn btn-sm btn-light border-slate-200 rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 30px; height: 30px;" title="Refresh page without disconnecting VoIP call">
                <i class="bi bi-arrow-clockwise text-slate-600"></i>
            </button>
            <button type="button" onclick="window.BillsoftVoipDial && window.BillsoftVoipDial();" class="btn btn-sm btn-outline-success rounded-pill d-inline-flex align-items-center gap-1 px-2.5 py-1" style="font-size: 11.5px; font-weight: 600;" title="Open VoIP Softphone Window">
                <i class="bi bi-telephone-fill"></i>
                <span class="d-none d-lg-inline">Softphone</span>
            </button>

            <!-- Notifications -->
            <div class="dropdown">
                <a href="#" id="headerAlertBtn" class="text-slate-500 position-relative fs-5 hover-slate-900 transition-colors text-decoration-none d-inline-flex align-items-center" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Inactive Customer Alerts">
                    <i class="bi bi-bell"></i>
                    <span id="headerAlertBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger border border-white <?= $header_inactive_total_count > 0 ? '' : 'd-none' ?>" style="font-size: 9px; padding: 3px 5px; min-width: 17px;">
                        <?= $header_inactive_total_count > 99 ? '99+' : $header_inactive_total_count ?>
                    </span>
                </a>
                <div class="dropdown-menu dropdown-menu-end shadow-lg border-slate-200 rounded-4 p-0 mt-2 header-alert-dropdown" id="headerAlertDropdownMenu" style="width: 340px; max-width: 92vw;">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2.5 border-bottom border-slate-100 bg-slate-50 rounded-top-4">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-bell-fill text-danger" style="font-size: 13px;"></i>
                            <span class="fw-bold text-slate-800" style="font-size: 12.5px;">Inactive Schedule Alerts</span>
                        </div>
                        <span id="headerAlertCountPill" class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill" style="font-size: 10px;">
                            <?= $header_inactive_today_count ?> Today / <?= $header_inactive_total_count ?> Due
                        </span>
                    </div>
                    <div id="headerAlertList" class="custom-scrollbar" style="max-height: 300px; overflow-y: auto;">
                        <?php if (empty($header_inactive_alerts)): ?>
                        <div class="text-center py-4 px-3 text-slate-400">
                            <i class="bi bi-check2-circle fs-3 d-block mb-1 text-success opacity-75"></i>
                            <div style="font-size: 12px; font-weight: 500;">No move notifications due today.</div>
                        </div>
                        <?php else: ?>
                            <?php foreach ($header_inactive_alerts as $al): 
                                $isTodayAl = ($al['inactive_effective_date'] === $today_ymd_hdr);
                                $alUrl = $portal_customer_url . '?stat_filter=' . ($isTodayAl ? 'today-inactive' : 'status-inactive');
                            ?>
                            <a href="<?= htmlspecialchars($alUrl) ?>" class="dropdown-item px-3 py-2 border-bottom border-slate-100 d-flex justify-content-between align-items-start gap-2 text-wrap">
                                <div class="overflow-hidden">
                                    <div class="fw-semibold text-slate-800 text-truncate" style="font-size: 12.5px;"><?= htmlspecialchars($al['name']) ?></div>
                                    <div class="text-slate-500 text-truncate" style="font-size: 11px;">
                                        <span class="fw-medium"><?= htmlspecialchars($al['username'] ?? '-') ?></span>
                                        <?php if (!empty($al['inactive_date'])): ?> &bull; Set: <?= date('d M', strtotime($al['inactive_date'])) ?><?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-end flex-shrink-0">
                                    <?php if ($isTodayAl): ?>
                                    <span class="badge bg-danger" style="font-size: 9.5px;">Today Move</span>
                                    <?php else: ?>
                                    <span class="badge bg-warning text-dark" style="font-size: 9.5px;"><?= date('d M', strtotime($al['inactive_effective_date'])) ?></span>
                                    <?php endif; ?>
                                    <div class="text-slate-400 mt-0.5" style="font-size: 9.5px;">Effective Move</div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top border-slate-100 bg-slate-50 rounded-bottom-4" style="font-size: 11.5px;">
                        <a href="<?= htmlspecialchars($portal_customer_url) ?>?stat_filter=today-inactive" class="text-primary fw-semibold text-decoration-none">
                            <i class="bi bi-calendar-x me-1"></i>Today Inactive
                        </a>
                        <?php if (function_exists('can_access_disconnected_customers') ? can_access_disconnected_customers() : (function_exists('is_owner_portal_user') && is_owner_portal_user())): ?>
                        <a href="<?= htmlspecialchars($portal_disc_url) ?>" class="text-danger fw-semibold text-decoration-none">
                            <i class="bi bi-person-dash me-1"></i>Disconnected List
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- User Dropdown -->
            <div class="dropdown d-none d-md-block">
                <a href="#" class="header-user-btn d-flex align-items-center text-decoration-none bg-white" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="bg-primary text-white d-flex justify-content-center align-items-center fw-bold me-2 shadow-sm text-uppercase" style="width: 28px; height: 28px; border-radius: 0.5rem; font-size: 0.85rem;">
                        <?php echo substr($_SESSION['username'] ?? 'U', 0, 1); ?>
                    </div>
                    <div class="d-flex flex-column lh-1 pe-2">
                        <span class="fw-semibold text-slate-900" style="font-size: 0.85rem;"><?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
                        <small class="text-slate-500" style="font-size: 0.7rem;"><?php echo htmlspecialchars($_SESSION['role_name'] ?? 'Role'); ?></small>
                    </div>
                    <i class="bi bi-chevron-down text-slate-400 ms-1" style="font-size: 0.7rem;"></i>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow border-slate-200 rounded-xl mt-2">
                    <li><a class="dropdown-item py-2" href="#" data-bs-toggle="modal" data-bs-target="#userProfileModal" style="font-size: 13px;"><i class="bi bi-person me-2 text-slate-400" style="font-size: 14px;"></i> Profile</a></li>
                </ul>
            </div>
        </div>
    </header>
    <script>
    (function() {
        var btn = document.getElementById('themeToggleBtn');
        if (!btn) return;
        function syncThemeUI(theme) {
            var isDark = theme === 'dark';
            btn.setAttribute('aria-checked', isDark ? 'true' : 'false');
            var lbl = btn.querySelector('.theme-switch-label');
            if (lbl) lbl.textContent = isDark ? 'Dark' : 'Light';
        }
        syncThemeUI(document.documentElement.getAttribute('data-bs-theme') || 'light');
        btn.addEventListener('click', function() {
            var cur = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
            var next = cur === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            try { localStorage.setItem('billsoft_theme', next); } catch (e) {}
            try {
                if (window.self !== window.top && window.top.document && window.top.document.documentElement) {
                    window.top.document.documentElement.setAttribute('data-bs-theme', next);
                }
            } catch (e) {}
            syncThemeUI(next);
        });
    })();

    window.BillsoftVoipDial = function(phone) {
        if (window.self !== window.top) {
            try {
                if (typeof window.top.BillsoftVoipDial === 'function') {
                    return window.top.BillsoftVoipDial(phone);
                }
            } catch (e) {}
        }
        var clean = String(phone || '').replace(/[^0-9+*#]/g, '');
        if (clean.length === 10 && clean.charAt(0) === '1') {
            clean = '0' + clean;
        }
        if (typeof window.openBillsoftFloatingSoftphone === 'function') {
            if (!clean) {
                var panel = document.getElementById('voipFloatingPanel');
                if (panel && !panel.classList.contains('d-none')) {
                    document.getElementById('voipFloatMinBtn').click();
                    return;
                }
            }
            window.openBillsoftFloatingSoftphone(clean);
            return;
        }
        if (window._voipSoftphoneInstance) {
            if (clean) {
                window._voipSoftphoneInstance.dial(clean);
            }
            var dialEl = document.getElementById('voipDialInput');
            if (dialEl) {
                dialEl.focus();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            return;
        }
        window.location.href = <?= json_encode($base_path . 'voip_portal.php') ?> + (clean ? ('?dial=' + encodeURIComponent(clean)) : '');
    };

    window.refreshHeaderInactiveAlerts = function() {
        var endpoint = <?= json_encode($base_path . 'ajax/get_header_alerts.php') ?>;
        var portalCustomerUrl = <?= json_encode($portal_customer_url) ?>;
        function escHtml(s) {
            return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        fetch(endpoint, { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res || res.status !== 'success') return;
                var badge = document.getElementById('headerAlertBadge');
                var pill = document.getElementById('headerAlertCountPill');
                var list = document.getElementById('headerAlertList');
                var total = parseInt(res.total_due || 0, 10);
                var today = parseInt(res.today_due || 0, 10);
                if (badge) {
                    if (total > 0) {
                        badge.textContent = total > 99 ? '99+' : String(total);
                        badge.classList.remove('d-none');
                    } else {
                        badge.textContent = '0';
                        badge.classList.add('d-none');
                    }
                }
                if (pill) {
                    pill.textContent = today + ' Today / ' + total + ' Due';
                }
                if (list) {
                    var alerts = res.alerts || [];
                    if (!alerts.length) {
                        list.innerHTML = '<div class="text-center py-4 px-3 text-slate-400">' +
                            '<i class="bi bi-check2-circle fs-3 d-block mb-1 text-success opacity-75"></i>' +
                            '<div style="font-size: 12px; font-weight: 500;">No move notifications due today.</div>' +
                            '</div>';
                    } else {
                        list.innerHTML = alerts.map(function(al) {
                            var url = portalCustomerUrl + '?stat_filter=' + (al.is_today ? 'today-inactive' : 'status-inactive');
                            var badgeHtml = al.is_today
                                ? '<span class="badge bg-danger" style="font-size: 9.5px;">Today Move</span>'
                                : '<span class="badge bg-warning text-dark" style="font-size: 9.5px;">' + escHtml(al.effective_date_fmt) + '</span>';
                            var setHtml = al.inactive_date_fmt ? (' &bull; Set: ' + escHtml(al.inactive_date_fmt)) : '';
                            return '<a href="' + escHtml(url) + '" class="dropdown-item px-3 py-2 border-bottom border-slate-100 d-flex justify-content-between align-items-start gap-2 text-wrap">' +
                                '<div class="overflow-hidden">' +
                                    '<div class="fw-semibold text-slate-800 text-truncate" style="font-size: 12.5px;">' + escHtml(al.name) + '</div>' +
                                    '<div class="text-slate-500 text-truncate" style="font-size: 11px;"><span class="fw-medium">' + escHtml(al.username || '-') + '</span>' + setHtml + '</div>' +
                                '</div>' +
                                '<div class="text-end flex-shrink-0">' + badgeHtml + '<div class="text-slate-400 mt-0.5" style="font-size: 9.5px;">Effective Move</div></div>' +
                            '</a>';
                        }).join('');
                    }
                }
            })
            .catch(function() {});
    };
    </script>

    <div class="main-container d-flex flex-grow-1" style="margin-top: 60px;">
