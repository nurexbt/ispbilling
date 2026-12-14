<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$initial_dial = trim($_GET['dial'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(get_csrf_token()) ?>">
    <title>BillSoft VoIP Softphone</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', system-ui, sans-serif; padding: 12px; }
        .pop-recent-item { cursor: pointer; padding: 6px 10px; border-radius: 8px; transition: background 0.12s; }
        .pop-recent-item:hover { background: #e2e8f0; }
    </style>
</head>
<body>
<div class="mx-auto" style="max-width: 390px;">
    <?php include __DIR__ . '/includes/voip_dialpad_widget.php'; ?>

    <div class="dashboard-card p-0 border-0 shadow-sm mt-2 bg-white overflow-hidden" style="border-radius: 14px;">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center bg-light">
            <span class="fw-bold text-slate-700" style="font-size: 12px;"><i class="bi bi-clock-history me-1 text-primary"></i>Recent Calls</span>
            <button type="button" id="popRefreshBtn" class="btn btn-sm btn-link p-0 text-decoration-none" style="font-size: 11px;">Refresh</button>
        </div>
        <div id="popRecentList" class="p-2" style="max-height: 170px; overflow-y: auto; font-size: 11.5px;">
            <div class="text-center text-muted py-3">Loading...</div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/jssip.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/jssip.min.js') ?: '3.10.0' ?>"></script>
<script>
$.ajaxSetup({
    beforeSend: function(xhr, settings) {
        if (!/^(GET|HEAD|OPTIONS|TRACE)$/i.test(settings.type) && !this.crossDomain) {
            var csrfToken = $('meta[name="csrf-token"]').attr('content');
            if (csrfToken) xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
        }
    }
});
function showToast(type, message) {
    Swal.fire({ toast: true, position: 'top-end', icon: type, title: message, showConfirmButton: false, timer: 2600 });
}
</script>
<script src="assets/js/voip_softphone.js?v=<?= @filemtime(__DIR__ . '/assets/js/voip_softphone.js') ?: time() ?>"></script>
<script>
$(function() {
    var initialDial = <?= json_encode($initial_dial) ?>;
    if (initialDial) {
        $('#voipDialInput').val(initialDial);
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function loadRecent() {
        $.getJSON('ajax/voip_api.php', { action: 'get_history', limit: 12 }, function(res) {
            if (!res || res.status !== 'success') return;
            var logs = res.logs || [];
            if (logs.length === 0) {
                $('#popRecentList').html('<div class="text-center text-muted py-3">No recent calls</div>');
                return;
            }
            var html = logs.map(function(l) {
                var ico = l.direction === 'incoming'
                    ? (l.status === 'missed' ? '<i class="bi bi-telephone-x text-danger"></i>' : '<i class="bi bi-telephone-inbound text-success"></i>')
                    : '<i class="bi bi-telephone-outbound text-primary"></i>';
                return '<div class="pop-recent-item d-flex justify-content-between align-items-center" data-phone="' + esc(l.remote_number) + '">'
                    + '<div class="d-flex align-items-center gap-2 overflow-hidden">' + ico
                    + '<div class="overflow-hidden"><div class="fw-semibold text-truncate">' + esc(l.customer_username ? l.customer_username + ' (' + l.remote_number + ')' : l.remote_number) + '</div>'
                    + '<div class="text-muted" style="font-size:10px;">' + esc(l.started_at) + '</div></div></div>'
                    + '<span class="badge bg-light text-dark border" style="font-size:10px;">' + parseInt(l.duration_seconds || 0, 10) + 's</span>'
                    + '</div>';
            }).join('');
            $('#popRecentList').html(html);
        });
    }

    var softphone = window.BillsoftVoip({
        ajaxBase: '',
        initialDial: initialDial,
        onHistoryUpdated: loadRecent
    });

    $(document).on('click', '.pop-recent-item', function() {
        var p = $(this).data('phone');
        $('#voipDialInput').val(p);
        softphone.dial(p);
    });

    $('#popRefreshBtn').on('click', loadRecent);
    loadRecent();
});
</script>
</body>
</html>
