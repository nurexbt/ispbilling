<?php
$sms_ajax_base = isset($base_path) ? $base_path : '';
$sms_gw_active = false;
$sms_gw_configured = false;
$gw_res = @$conn->query("SELECT gateway_url, api_key, sender_id, is_active FROM sms_settings_tbl LIMIT 1");
if ($gw_res && ($gw_row = $gw_res->fetch_assoc())) {
    $sms_gw_active = (intval($gw_row['is_active'] ?? 0) === 1);
    $sms_gw_configured = (!empty(trim((string)($gw_row['gateway_url'] ?? ''))) && !empty(trim((string)($gw_row['api_key'] ?? ''))) && !empty(trim((string)($gw_row['sender_id'] ?? ''))));
}
?>
<div class="container-fluid pt-2">
    <!-- Main SMS Portal Card -->
    <div class="dashboard-card p-0 mt-3 border-0" style="box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);">

        <!-- Toolbar -->
        <div class="d-flex flex-wrap justify-content-between align-items-center p-3 border-bottom border-slate-100 gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" id="smsSearchInput" class="toolbar-input" placeholder="Search SMS history...">
                <?php if ($sms_gw_configured && $sms_gw_active): ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1" style="font-size: 11px;">
                        <i class="bi bi-broadcast me-1"></i>Gateway Active
                    </span>
                <?php elseif ($sms_gw_configured): ?>
                    <span class="badge bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-50 px-2 py-1" style="font-size: 11px;">
                        <i class="bi bi-pause-circle me-1"></i>Gateway Disabled
                    </span>
                <?php else: ?>
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1" style="font-size: 11px;">
                        <i class="bi bi-exclamation-triangle me-1"></i>Gateway Not Configured
                    </span>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-light border-slate-200 text-slate-700 d-flex align-items-center gap-2 px-3 py-2 shadow-sm btn-check-balance" style="font-weight: 600; font-size: 13px;">
                    <i class="bi bi-wallet2 text-info"></i> Check Balance
                </button>
                <?php if (!empty($show_sms_panel_link) && function_exists('can_manage_sms_gateway') && can_manage_sms_gateway()): ?>
                <a href="<?= htmlspecialchars($sms_panel_url ?? 'sms_panel.php') ?>" class="btn btn-light border-slate-200 text-slate-700 d-flex align-items-center gap-2 px-3 py-2 shadow-sm text-decoration-none" style="font-weight: 600; font-size: 13px;">
                    <i class="bi bi-sliders text-primary"></i> SMS Panel (API Setup)
                </a>
                <?php endif; ?>
                <button type="button" class="btn btn-success text-white d-flex align-items-center gap-2 px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#testSmsModal" style="font-weight: 600; font-size: 13px;">
                    <i class="bi bi-send-fill"></i> Send SMS
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0" id="smsHistoryTable" style="width: 100%; border-collapse: collapse;">
                <thead style="background-color: #F8FAFC;">
                    <tr>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 16px;">Date &amp; Time</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 16px;">Recipient</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 16px;">Message</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 16px;">Sent By</th>
                        <th class="border-0 text-slate-500" style="font-size: 11px; padding: 12px 16px;">Status</th>
                    </tr>
                </thead>
                <tbody style="border-top: 1px solid var(--border-slate-200);">
                    <?php
                    $hist_res = @$conn->query("SELECT h.*, COALESCE(e.full_name, pu.username, 'System') AS sender_name
                                              FROM sms_history_tbl h
                                              LEFT JOIN portal_user_tbl pu ON h.sent_by = pu.id
                                              LEFT JOIN employee_tbl e ON pu.employee_id = e.id
                                              ORDER BY h.sent_at DESC
                                              LIMIT 500");
                    if ($hist_res && $hist_res->num_rows > 0) {
                        while ($row = $hist_res->fetch_assoc()) {
                            $is_success = (($row['status'] ?? '') === 'success');
                            ?>
                            <tr>
                                <td class="text-slate-500" style="font-size: 11px; padding: 12px 16px; white-space: nowrap;">
                                    <?= !empty($row['sent_at']) ? date('d M Y, h:i A', strtotime($row['sent_at'])) : '-' ?>
                                </td>
                                <td style="padding: 12px 16px;">
                                    <div class="text-slate-900 d-flex align-items-center gap-2" style="font-size: 12px; font-weight: 500;">
                                        <?= htmlspecialchars($row['recipient_number'] ?? '-') ?>
                                        <?php if (!empty($row['bulk_numbers'])): ?>
                                            <button type="button" class="btn btn-sm btn-light border-slate-200 py-0 px-2 view-bulk-numbers-btn shadow-sm" data-numbers="<?= htmlspecialchars($row['bulk_numbers'], ENT_QUOTES, 'UTF-8') ?>" style="font-size: 10px; font-weight: 600;">
                                                <i class="bi bi-eye"></i> View
                                            </button>
                                        <?php elseif (strpos((string)($row['recipient_number'] ?? ''), 'Bulk') === 0): ?>
                                            <button type="button" class="btn btn-sm btn-light border-slate-200 py-0 px-2 shadow-sm" style="font-size: 10px; font-weight: 600; opacity: 0.6; cursor: not-allowed;" title="Numbers not saved for older records" disabled>
                                                <i class="bi bi-eye"></i> View
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-slate-600" style="font-size: 11.5px; padding: 12px 16px;">
                                    <div class="text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($row['message'] ?? '') ?>">
                                        <?= htmlspecialchars($row['message'] ?? '') ?>
                                    </div>
                                </td>
                                <td class="text-slate-600" style="font-size: 11px; padding: 12px 16px;">
                                    <?= htmlspecialchars($row['sender_name'] ?? 'System') ?>
                                </td>
                                <td style="padding: 12px 16px; white-space: nowrap;">
                                    <div class="d-flex align-items-center gap-1">
                                        <?php if ($is_success): ?>
                                            <span class="status-pill online device-status" style="background-color: #dcfce7; color: #166534; padding: 2px 8px; border-radius: 9999px; font-size: 10px; display: inline-block; font-weight: 600;">
                                                <i class="bi bi-check-circle-fill me-1"></i> Success
                                            </span>
                                        <?php else: ?>
                                            <span class="status-pill offline device-status" style="background-color: #fee2e2; color: #991b1b; padding: 2px 8px; border-radius: 9999px; font-size: 10px; display: inline-block; font-weight: 600;">
                                                <i class="bi bi-x-circle-fill me-1"></i> Failed
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($row['api_response'])): ?>
                                            <button type="button" class="btn btn-sm btn-light border-slate-200 py-0 px-1 view-response-btn" data-response="<?= htmlspecialchars($row['api_response'], ENT_QUOTES, 'UTF-8') ?>" title="View API Response" style="font-size: 10px;">
                                                <i class="bi bi-terminal"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php
                        }
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Send SMS Modal -->
<div class="modal fade" id="testSmsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-slate-800"><i class="bi bi-send-fill me-2 text-success"></i> Send SMS</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="testSmsForm" class="d-flex flex-column">
                    <ul class="nav nav-pills mb-3 nav-justified bg-slate-50 p-1 rounded-3" id="smsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-3 py-2 fw-semibold" style="font-size: 13px;" id="single-tab" data-bs-toggle="tab" data-bs-target="#single-sms" type="button" role="tab">Single SMS</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-3 py-2 fw-semibold" style="font-size: 13px;" id="bulk-tab" data-bs-toggle="tab" data-bs-target="#bulk-sms" type="button" role="tab">Bulk SMS</button>
                        </li>
                    </ul>

                    <div class="tab-content" id="smsTabsContent">
                        <!-- Single SMS Tab -->
                        <div class="tab-pane fade show active" id="single-sms" role="tabpanel">
                            <div class="mb-3">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 0.9rem;">Recipient Number</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-slate-50 border-slate-200 text-slate-500"><i class="bi bi-phone"></i></span>
                                    <input type="text" name="phone_number" class="form-control shadow-none border-slate-200" placeholder="e.g. 01XXXXXXXXX" id="singlePhoneInput" required>
                                </div>
                            </div>
                        </div>

                        <!-- Bulk SMS Tab -->
                        <div class="tab-pane fade" id="bulk-sms" role="tabpanel">
                            <div class="mb-3">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 0.9rem;">Recipient Numbers</label>
                                <textarea name="bulk_numbers" id="bulkNumbersInput" class="form-control shadow-none border-slate-200" rows="3" placeholder="017XXXXXXXX, 018XXXXXXXX, 019XXXXXXXX..."></textarea>
                                <small class="text-muted" style="font-size: 11px;">Enter multiple numbers separated by commas or new lines (Max 100).</small>
                            </div>
                        </div>
                    </div>

                    <input type="hidden" name="sms_type" id="smsTypeInput" value="single">

                    <div class="mb-3">
                        <label class="form-label text-slate-700 fw-semibold" style="font-size: 0.9rem;">Message Template</label>
                        <select class="form-select shadow-none border-slate-200" id="smsTemplateSelect">
                            <option value="">-- Custom Message --</option>
                            <option value="Dear customer, your connection has been successfully established. Thank you for choosing us!">Welcome Message</option>
                            <option value="Reminder: Your monthly internet bill is due soon. Please pay to avoid disconnection.">Bill Reminder</option>
                            <option value="Your payment has been received successfully. Thank you!">Payment Confirmation</option>
                            <option value="This is a test message from your BillSoft ERP System to verify SMS Gateway connectivity.">System Test</option>
                        </select>
                    </div>

                    <div class="mb-4 flex-grow-1 d-flex flex-column">
                        <label class="form-label text-slate-700 fw-semibold d-flex justify-content-between" style="font-size: 0.9rem;">
                            <span>Message</span>
                            <small id="smsCharCount" class="text-slate-400 fw-normal">0 chars</small>
                        </label>
                        <textarea name="message" id="testMessageContent" class="form-control shadow-none border-slate-200 flex-grow-1" rows="4" placeholder="Type your message here..." required></textarea>
                    </div>

                    <button type="submit" class="btn btn-success w-100 rounded-3 py-2 fw-semibold shadow-sm d-flex justify-content-center align-items-center">
                        <i class="bi bi-send me-2"></i> Send Message
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- API Response Modal -->
<div class="modal fade" id="apiResponseModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-slate-800"><i class="bi bi-terminal me-2 text-slate-500"></i>API Response Log</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="bg-dark rounded-3 p-3 overflow-auto custom-scrollbar" style="max-height: 300px;">
                    <pre class="text-light mb-0" id="apiResponseContent" style="font-size: 0.8rem; font-family: monospace; white-space: pre-wrap;"></pre>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Numbers Modal -->
<div class="modal fade" id="bulkNumbersModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-slate-800"><i class="bi bi-people-fill me-2 text-primary"></i>Bulk Recipients</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="bg-slate-50 border border-slate-200 rounded-3 p-3 overflow-auto custom-scrollbar" style="max-height: 250px;">
                    <div id="bulkNumbersContent" style="font-size: 13px; font-family: monospace; color: #475569; word-break: break-all;"></div>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light border-slate-200 rounded-3 px-4 shadow-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var ajaxBase = <?= json_encode($sms_ajax_base) ?>;

    if ($.fn.DataTable) {
        if ($.fn.DataTable.isDataTable('#smsHistoryTable')) {
            $('#smsHistoryTable').DataTable().destroy();
        }
        var table = $('#smsHistoryTable').DataTable({
            order: [],
            pageLength: 10
        });
        $('#smsSearchInput').on('input keyup', function() {
            table.search(this.value).draw();
        });
    }

    $(document).on('click', '.view-response-btn', function() {
        var response = $(this).data('response');
        $('#apiResponseContent').text(typeof response === 'object' ? JSON.stringify(response, null, 2) : (response || 'No response recorded.'));
        $('#apiResponseModal').modal('show');
    });

    $(document).on('click', '.view-bulk-numbers-btn', function() {
        var numbersJson = $(this).data('numbers');
        var numbersList = Array.isArray(numbersJson) ? numbersJson.join(', ') : (numbersJson || 'No numbers found.');
        $('#bulkNumbersContent').text(numbersList);
        $('#bulkNumbersModal').modal('show');
    });

    $('#smsTemplateSelect').on('change', function() {
        $('#testMessageContent').val($(this).val()).trigger('input');
    });

    $('#testMessageContent').on('input', function() {
        $('#smsCharCount').text($(this).val().length + ' chars');
    });

    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(e) {
        var target = $(e.target).attr('data-bs-target');
        if (target === '#single-sms') {
            $('#smsTypeInput').val('single');
            $('#singlePhoneInput').prop('required', true);
            $('#bulkNumbersInput').prop('required', false);
        } else {
            $('#smsTypeInput').val('bulk');
            $('#singlePhoneInput').prop('required', false);
            $('#bulkNumbersInput').prop('required', true);
        }
    });

    $('.btn-check-balance').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var originalBtnHtml = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-2"></span> Checking...').prop('disabled', true);

        $.ajax({
            url: ajaxBase + 'ajax/check_sms_balance.php',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                $btn.html(originalBtnHtml).prop('disabled', false);
                if (response.status === 'success') {
                    Swal.fire({
                        title: 'SMS Balance',
                        text: response.message,
                        icon: 'info',
                        customClass: { confirmButton: 'btn btn-primary px-4' },
                        buttonsStyling: false
                    });
                } else {
                    if (typeof showToast === 'function') showToast('error', response.message);
                    else alert(response.message);
                }
            },
            error: function() {
                $btn.html(originalBtnHtml).prop('disabled', false);
                if (typeof showToast === 'function') showToast('error', 'Network error while checking balance.');
            }
        });
    });

    $('#testSmsForm').on('submit', function(e) {
        e.preventDefault();
        var $btn = $(this).find('button[type="submit"]');
        var originalBtnHtml = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-2"></span> Sending...').prop('disabled', true);

        $.ajax({
            url: ajaxBase + 'ajax/send_test_sms.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                $btn.html(originalBtnHtml).prop('disabled', false);
                if (response.status === 'success') {
                    if (typeof showToast === 'function') showToast('success', response.message);
                    $('#testSmsModal').modal('hide');
                    setTimeout(function() { window.location.reload(); }, 900);
                } else {
                    if (typeof showToast === 'function') showToast('error', response.message);
                    else alert(response.message);
                }
            },
            error: function() {
                $btn.html(originalBtnHtml).prop('disabled', false);
                if (typeof showToast === 'function') showToast('error', 'Network error while sending SMS.');
            }
        });
    });
});
</script>
