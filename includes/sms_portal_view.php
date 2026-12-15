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
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 960px;">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom border-slate-100 py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                        <i class="bi bi-send-fill"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-slate-800 mb-0" style="font-size: 16px;">Send SMS</h5>
                        <small class="text-slate-500" style="font-size: 11px;">Single SMS, Billing Expiry Reminders &amp; General Notices</small>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form id="testSmsForm" class="d-flex flex-column">
                    <ul class="nav nav-pills mb-3 nav-justified bg-slate-50 p-1 rounded-3 border border-slate-200" id="smsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-3 py-2 fw-semibold" style="font-size: 13px;" id="single-tab" data-bs-toggle="tab" data-bs-target="#single-sms" type="button" role="tab">
                                <i class="bi bi-person me-1"></i> Single SMS
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-3 py-2 fw-semibold" style="font-size: 13px;" id="bulk-tab" data-bs-toggle="tab" data-bs-target="#bulk-sms" type="button" role="tab">
                                <i class="bi bi-people-fill me-1"></i> Bulk SMS (Filter &amp; Notice)
                            </button>
                        </li>
                    </ul>

                    <input type="hidden" name="sms_type" id="smsTypeInput" value="single">
                    <input type="hidden" name="bulk_mode" id="bulkModeInput" value="billing_reminder">
                    <input type="hidden" name="recipient_ids" id="recipientIdsInput" value="">

                    <div class="tab-content" id="smsTabsContent">
                        <!-- Single SMS Tab -->
                        <div class="tab-pane fade show active" id="single-sms" role="tabpanel">
                            <div class="mb-3">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">Recipient Number</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-slate-50 border-slate-200 text-slate-500"><i class="bi bi-phone"></i></span>
                                    <input type="text" name="phone_number" class="form-control shadow-none border-slate-200" placeholder="e.g. 01XXXXXXXXX" id="singlePhoneInput" required>
                                </div>
                            </div>
                        </div>

                        <!-- Bulk SMS Tab -->
                        <div class="tab-pane fade" id="bulk-sms" role="tabpanel">
                            <!-- Bulk Mode Sub-tabs -->
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <button type="button" class="btn btn-sm bulk-mode-btn active btn-primary rounded-pill px-3 fw-semibold" data-mode="billing_reminder" style="font-size: 12px;">
                                    <i class="bi bi-calendar2-week me-1"></i> Billing Reminder (Expiry Filter)
                                </button>
                                <button type="button" class="btn btn-sm bulk-mode-btn btn-outline-secondary rounded-pill px-3 fw-semibold" data-mode="general_notice" style="font-size: 12px;">
                                    <i class="bi bi-megaphone me-1"></i> General Notice (All Customers)
                                </button>
                                <button type="button" class="btn btn-sm bulk-mode-btn btn-outline-secondary rounded-pill px-3 fw-semibold" data-mode="manual" style="font-size: 12px;">
                                    <i class="bi bi-keyboard me-1"></i> Manual Numbers
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Two-column layout: Left = Recipient Filter/List (shown in bulk filtered modes), Right = Template & Message -->
                    <div class="row g-3 align-items-stretch">
                        <!-- Left Column: Bulk Recipients / Filters -->
                        <div class="col-12 col-lg-6 d-none" id="bulkRecipientsCol">
                            <!-- Billing Reminder Expiry Filter Card -->
                            <div id="billingReminderFilters" class="p-3 rounded-3 border border-slate-200 bg-slate-50 mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-slate-700" style="font-size: 12px;">
                                        <i class="bi bi-hourglass-split text-warning me-1"></i> Select Expiry Day (Today to +7 Days)
                                    </span>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input shadow-none" type="checkbox" id="smsUnpaidOnlyChk" checked>
                                        <label class="form-check-label text-slate-600 fw-semibold" for="smsUnpaidOnlyChk" style="font-size: 11px;">Unpaid Only</label>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1" id="expiryDayPills">
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-primary" data-day="0">Today <span class="badge bg-white text-primary ms-1 day-cnt" data-cnt-day="0">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="1">1 Day <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="1">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="2">2 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="2">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="3">3 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="3">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="4">4 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="4">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="5">5 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="5">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="6">6 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="6">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-secondary" data-day="7">7 Days <span class="badge bg-secondary bg-opacity-10 text-dark ms-1 day-cnt" data-cnt-day="7">0</span></button>
                                    <button type="button" class="btn btn-xs expiry-day-btn btn-outline-primary" data-day="0-7">All (0-7d) <span class="badge bg-primary bg-opacity-10 text-primary ms-1 day-cnt" data-cnt-day="0-7">0</span></button>
                                </div>
                                <div class="row g-2 mt-2 pt-2 border-top border-slate-200 align-items-end">
                                    <div class="col-5">
                                        <label class="form-label text-slate-600 fw-semibold mb-1" style="font-size: 11px;">
                                            <i class="bi bi-calendar-event text-primary me-1"></i>Select Expiry Date
                                        </label>
                                        <input type="date" id="smsExpireDateFrom" class="form-control form-control-sm shadow-none border-slate-200" style="font-size: 11.5px;">
                                    </div>
                                    <div class="col-5">
                                        <label class="form-label text-slate-600 fw-semibold mb-1" style="font-size: 11px;">To Date <span class="text-slate-400 fw-normal">(Optional)</span></label>
                                        <input type="date" id="smsExpireDateTo" class="form-control form-control-sm shadow-none border-slate-200" style="font-size: 11.5px;">
                                    </div>
                                    <div class="col-2 d-grid">
                                        <button type="button" id="smsClearExpireDateBtn" class="btn btn-sm btn-outline-secondary d-none" title="Clear custom expiry date" style="font-size: 11px;">Clear</button>
                                    </div>
                                </div>
                            </div>

                            <!-- General Notice Filter Card -->
                            <div id="generalNoticeFilters" class="p-3 rounded-3 border border-slate-200 bg-slate-50 mb-2 d-none">
                                <div class="row g-2">
                                    <div class="col-4">
                                        <label class="form-label text-slate-600 fw-semibold mb-1" style="font-size: 11px;">Customer Group</label>
                                        <select id="noticeStatusFilter" class="form-select form-select-sm shadow-none border-slate-200" style="font-size: 12px;">
                                            <option value="active">All Active</option>
                                            <option value="all">All (Incl. Inactive)</option>
                                            <option value="unpaid">Unpaid Only</option>
                                            <option value="paid">Paid Only</option>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-slate-600 fw-semibold mb-1" style="font-size: 11px;">Filter Area</label>
                                        <select id="noticeAreaFilter" class="form-select form-select-sm shadow-none border-slate-200" style="font-size: 12px;">
                                            <option value="0">All Areas</option>
                                        </select>
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-slate-600 fw-semibold mb-1" style="font-size: 11px;">Filter Subarea</label>
                                        <select id="noticeSubareaFilter" class="form-select form-select-sm shadow-none border-slate-200" style="font-size: 12px;">
                                            <option value="0">All Subareas</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Manual Numbers Card -->
                            <div id="manualBulkBox" class="d-none">
                                <label class="form-label text-slate-700 fw-semibold" style="font-size: 12.5px;">Recipient Numbers</label>
                                <textarea name="bulk_numbers" id="bulkNumbersInput" class="form-control shadow-none border-slate-200" rows="9" placeholder="017XXXXXXXX, 018XXXXXXXX, 019XXXXXXXX..."></textarea>
                                <small class="text-muted" style="font-size: 11px;">Enter multiple numbers separated by commas or new lines (automatically batched).</small>
                            </div>

                            <!-- Filtered Customers Checklist -->
                            <div id="filteredCustomerListCard" class="border border-slate-200 rounded-3 overflow-hidden bg-white d-flex flex-column" style="height: 330px;">
                                <div class="p-2 border-bottom border-slate-100 bg-slate-50 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="form-check mb-0 ms-1">
                                        <input class="form-check-input shadow-none" type="checkbox" id="selectAllSmsCustomers" checked>
                                        <label class="form-check-label fw-semibold text-slate-700" for="selectAllSmsCustomers" style="font-size: 12px;">
                                            Select All
                                        </label>
                                    </div>
                                    <span id="smsSelectedBadge" class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 11px;">0 / 0 selected</span>
                                </div>
                                <div class="p-2 border-bottom border-slate-100">
                                    <input type="text" id="smsRecipientSearch" class="form-control form-control-sm shadow-none border-slate-200" placeholder="Search filtered customers by username, name, phone..." style="font-size: 12px;">
                                </div>
                                <div id="smsCustomerListBody" class="flex-grow-1 overflow-auto p-2 custom-scrollbar" style="font-size: 12px;">
                                    <div class="text-center text-slate-400 py-5">Loading customers...</div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Template, Message & Live Preview -->
                        <div class="col-12" id="smsComposeCol">
                            <div class="mb-2">
                                <label class="form-label text-slate-700 fw-semibold mb-1" style="font-size: 12.5px;">Message Template (Bangla &amp; Standard)</label>
                                <select class="form-select form-select-sm shadow-none border-slate-200" id="smsTemplateSelect" style="font-size: 12.5px;">
                                    <option value="">-- Custom Message --</option>
                                    <optgroup label="Billing Reminder (Bangla - Auto Day &amp; Payable)">
                                        <option value="__BILLING_AUTO__">বিল রিমাইন্ডার - মেয়াদ ও বকেয়া টাকাসহ (Auto Bangla)</option>
                                        <option value="সম্মানিত গ্রাহক ({username}), আপনার {payable_amount} টাকা ইন্টারনেট বিল বকেয়া রয়েছে (শেষ তারিখ: {expire_date}, {days_phrase})। সংযোগ বিচ্ছিন্ন এড়াতে দ্রুত বিল পরিশোধ করুন। ধন্যবাদ। - {company}">জরুরি বিল পরিশোধ সতর্কতা (Bangla)</option>
                                        <option value="প্রিয় {name} (User: {username}), আপনার মাসিক ইন্টারনেট বিল {payable_amount} টাকা। {days_phrase} (মেয়াদ: {expire_date})। অনুগ্রহ করে সময়মতো বিল পরিশোধ করুন। ধন্যবাদ। - {company}">সহজ বিল রিমাইন্ডার - নাম ও ইউজারনেমসহ (Bangla)</option>
                                    </optgroup>
                                    <optgroup label="General Notice (Bangla - All Customers)">
                                        <option value="সম্মানিত গ্রাহক, নেটওয়ার্ক আপগ্রেড ও রক্ষণাবেক্ষণ কাজের জন্য সাময়িক সময়ের জন্য ইন্টারনেট সেবা বিঘ্নিত হতে পারে। সাময়িক অসুবিধার জন্য আমরা আন্তরিকভাবে দুঃখিত। ধন্যবাদ। - {company}">নেটওয়ার্ক মেইনটেন্যান্স নোটিশ (Bangla)</option>
                                        <option value="সম্মানিত গ্রাহক, আমাদের নেটওয়ার্কের রক্ষণাবেক্ষণ কাজ সম্পন্ন হয়েছে এবং ইন্টারনেট সেবা পুনরায় স্বাভাবিক হয়েছে। আমাদের সাথে থাকার জন্য ধন্যবাদ। - {company}">সার্ভিস স্বাভাবিক নোটিশ (Bangla)</option>
                                        <option value="সম্মানিত গ্রাহক, অনাকাঙ্ক্ষিত ফাইবার/টেকনিক্যাল ত্রুটির কারণে কিছু এলাকায় ইন্টারনেট সংযোগে সমস্যা হচ্ছে। আমাদের টিম দ্রুত সমাধানে কাজ করছে। ধৈর্য ধরার জন্য ধন্যবাদ। - {company}">সাময়িক ফাইবার/লাইন ত্রুটি নোটিশ (Bangla)</option>
                                        <option value="সম্মানিত গ্রাহক, ঘরে বসেই সহজে বিকাশ/নগদ বা অফিসে এসে আপনার মাসিক ইন্টারনেট বিল পরিশোধ করুন এবং নিরবচ্ছিন্ন সেবা উপভোগ করুন। ধন্যবাদ। - {company}">পেমেন্ট ও সাপোর্ট নোটিশ (Bangla)</option>
                                        <option value="সম্মানিত গ্রাহক, আপনাকে ও আপনার পরিবারকে জানাই আন্তরিক শুভেচ্ছা। নিরবচ্ছিন্ন ইন্টারনেট সেবা নিশ্চিত করতে আমাদের সাপোর্ট টিম সর্বদা আপনার পাশে আছে। - {company}">উৎসব / শুভেচ্ছা নোটিশ (Bangla)</option>
                                        <option value="প্রিয় গ্রাহক ({username}), চলতি মাসের ইন্টারনেট বিল তৈরি হয়েছে। বকেয়া {payable_amount} টাকা সময়মতো পরিশোধ করে সংযোগ সচল রাখুন। ধন্যবাদ। - {company}">মাসিক বিল নোটিশ - ইউজারনেমসহ (Bangla)</option>
                                    </optgroup>
                                    <optgroup label="Single / System Templates">
                                        <option value="প্রিয় গ্রাহক, {company}-এ আপনাকে স্বাগতম! আপনার ইন্টারনেট সংযোগ সফলভাবে চালু করা হয়েছে। আমাদের সাথে থাকার জন্য ধন্যবাদ।">স্বাগতম মেসেজ / Welcome (Bangla)</option>
                                        <option value="প্রিয় গ্রাহক, আপনার ইন্টারনেট বিল সফলভাবে গ্রহণ করা হয়েছে। নিয়মিত বিল পরিশোধের জন্য ধন্যবাদ। - {company}">পেমেন্ট কনফার্মেশন (Bangla)</option>
                                        <option value="This is a test message from your BillSoft ERP System to verify SMS Gateway connectivity.">System Test (English)</option>
                                    </optgroup>
                                </select>
                            </div>

                            <!-- Dynamic Placeholders (visible in Bulk mode) -->
                            <div id="smsPlaceholderBar" class="mb-2 d-none">
                                <small class="text-slate-500 d-block mb-1" style="font-size: 11px;">Click to insert dynamic tag (auto-filled per customer):</small>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{username}" style="font-size: 10.5px;">{username}</button>
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{payable_amount}" style="font-size: 10.5px;">{payable_amount}</button>
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{days_phrase}" style="font-size: 10.5px;">{days_phrase}</button>
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{expire_date}" style="font-size: 10.5px;">{expire_date}</button>
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{name}" style="font-size: 10.5px;">{name}</button>
                                    <button type="button" class="btn btn-xs btn-light border border-slate-200 insert-tag-btn font-monospace" data-tag="{company}" style="font-size: 10.5px;">{company}</button>
                                </div>
                            </div>

                            <div class="mb-2 d-flex flex-column">
                                <label class="form-label text-slate-700 fw-semibold d-flex justify-content-between mb-1" style="font-size: 12.5px;">
                                    <span>Message</span>
                                    <small id="smsCharCount" class="text-slate-400 fw-normal">0 chars</small>
                                </label>
                                <textarea name="message" id="testMessageContent" class="form-control shadow-none border-slate-200" rows="5" placeholder="Type your Bangla or English message here..." required style="font-size: 13px;"></textarea>
                            </div>

                            <!-- Live Personalized Preview Box -->
                            <div id="smsLivePreviewBox" class="p-2.5 px-3 rounded-3 border border-success border-opacity-25 bg-success bg-opacity-10 mb-3 d-none">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold text-success" style="font-size: 11px;"><i class="bi bi-eye me-1"></i>Live Customer Preview</span>
                                    <span id="smsPreviewMeta" class="badge bg-white text-success border border-success border-opacity-25" style="font-size: 10px;"></span>
                                </div>
                                <div id="smsPreviewText" class="text-slate-800" style="font-size: 12px; line-height: 1.45; white-space: pre-wrap;"></div>
                            </div>

                            <button type="submit" id="smsSubmitBtn" class="btn btn-success w-100 rounded-3 py-2 fw-semibold shadow-sm d-flex justify-content-center align-items-center mt-auto">
                                <i class="bi bi-send me-2"></i> <span id="smsSubmitBtnLabel">Send Message</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<style>
.btn-xs { padding: 3px 8px; font-size: 11px; border-radius: 6px; font-weight: 600; }
.sms-cust-row { padding: 6px 8px; border-radius: 8px; border: 1px solid #f1f5f9; transition: background-color 0.12s; cursor: pointer; }
.sms-cust-row:hover { background-color: #f8fafc; }
.sms-cust-row + .sms-cust-row { margin-top: 4px; }
</style>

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

    var smsCustomers = [];
    var smsSelectedIds = new Set();
    var smsCompanyName = 'Linko ISP';
    var currentSmsType = 'single';
    var currentBulkMode = 'billing_reminder';
    var currentExpireDay = '0';
    var areasLoaded = false;
    var allSubareas = [];

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toBnDigits(num) {
        var bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return String(num).replace(/[0-9]/g, function(d) { return bn[parseInt(d, 10)]; });
    }

    function getBillingAutoTemplate(dayVal) {
        if (dayVal === '0') {
            return 'প্রিয় গ্রাহক ({username}), আজ ({expire_date}) আপনার ইন্টারনেট বিল পরিশোধের শেষ দিন। সংযোগ সচল রাখতে অনুগ্রহ করে বকেয়া {payable_amount} টাকা আজই পরিশোধ করুন। ধন্যবাদ। - {company}';
        }
        if (dayVal === '0-7' || dayVal === '' || dayVal === 'custom') {
            return 'প্রিয় গ্রাহক ({username}), আপনার ইন্টারনেট বিল পরিশোধের {days_phrase} (শেষ তারিখ: {expire_date})। সংযোগ সচল রাখতে অনুগ্রহ করে বকেয়া {payable_amount} টাকা পরিশোধ করুন। ধন্যবাদ। - {company}';
        }
        return 'প্রিয় গ্রাহক ({username}), আপনার ইন্টারনেট বিল পরিশোধের আর মাত্র ' + toBnDigits(dayVal) + ' দিন বাকি আছে (শেষ তারিখ: {expire_date})। সংযোগ সচল রাখতে অনুগ্রহ করে বকেয়া {payable_amount} টাকা পরিশোধ করুন। ধন্যবাদ। - {company}';
    }

    function applyAutoBillingTemplate(force) {
        var cur = $.trim($('#testMessageContent').val());
        var tmplVal = $('#smsTemplateSelect').val();
        if (force || cur === '' || tmplVal === '__BILLING_AUTO__') {
            $('#smsTemplateSelect').val('__BILLING_AUTO__');
            $('#testMessageContent').val(getBillingAutoTemplate(currentExpireDay)).trigger('input');
        }
    }

    function renderSmsCustomerList() {
        var q = $.trim($('#smsRecipientSearch').val()).toLowerCase();
        var filtered = smsCustomers.filter(function(c) {
            if (!q) return true;
            return (c.username || '').toLowerCase().indexOf(q) !== -1 ||
                   (c.name || '').toLowerCase().indexOf(q) !== -1 ||
                   (c.phone || '').toLowerCase().indexOf(q) !== -1 ||
                   (c.area_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (c.subarea_name || '').toLowerCase().indexOf(q) !== -1;
        });

        var $body = $('#smsCustomerListBody');
        if (filtered.length === 0) {
            $body.html('<div class="text-center text-slate-400 py-5"><i class="bi bi-inbox fs-4 d-block mb-1"></i>No matching customers with phone number found.</div>');
        } else {
            var chunks = [];
            // Render up to 400 visible rows for fast DOM updates while keeping all IDs selectable
            var renderCap = Math.min(filtered.length, 400);
            for (var i = 0; i < renderCap; i++) {
                var c = filtered[i];
                var isChecked = smsSelectedIds.has(c.id);
                var rightMeta = '';
                if (currentBulkMode === 'billing_reminder') {
                    var dayCls = (c.days_remaining <= 0) ? 'bg-danger bg-opacity-10 text-danger' : 'bg-warning bg-opacity-15 text-warning-emphasis';
                    rightMeta = '<div class="text-end flex-shrink-0">'
                              + '<div class="fw-bold text-danger" style="font-size:11.5px;">৳' + escHtml(c.payable_amount) + '</div>'
                              + '<span class="badge ' + dayCls + '" style="font-size:9.5px;">' + escHtml(c.days_text || c.expire_date) + '</span>'
                              + '</div>';
                } else {
                    var locLabel = c.area_name || '';
                    if (c.subarea_name) {
                        locLabel = locLabel ? (locLabel + ' > ' + c.subarea_name) : c.subarea_name;
                    }
                    rightMeta = '<div class="text-end flex-shrink-0">'
                              + (locLabel ? '<span class="badge bg-light text-slate-600 border" style="font-size:9.5px;">' + escHtml(locLabel) + '</span>' : '')
                              + '</div>';
                }

                chunks.push(
                    '<label class="sms-cust-row d-flex align-items-center justify-content-between gap-2 mb-1">'
                    + '<div class="d-flex align-items-center gap-2 overflow-hidden">'
                    + '<input type="checkbox" class="form-check-input shadow-none sms-cust-chk mt-0 flex-shrink-0" value="' + c.id + '" ' + (isChecked ? 'checked' : '') + '>'
                    + '<div class="overflow-hidden">'
                    + '<div class="fw-bold text-slate-800 text-truncate" style="font-size:12px;">' + escHtml(c.username) + ' <span class="fw-normal text-slate-500">(' + escHtml(c.phone) + ')</span></div>'
                    + '<div class="text-slate-500 text-truncate" style="font-size:10.5px;">' + escHtml(c.name) + (currentBulkMode === 'billing_reminder' ? ' • Exp: ' + escHtml(c.expire_date) : '') + '</div>'
                    + '</div>'
                    + '</div>'
                    + rightMeta
                    + '</label>'
                );
            }
            if (filtered.length > renderCap) {
                chunks.push('<div class="text-center text-slate-500 py-2" style="font-size:11px;">Showing first ' + renderCap + ' of ' + filtered.length + ' matching customers (all ' + filtered.length + ' included when selected). Use search to find specific users.</div>');
            }
            $body.html(chunks.join(''));
        }

        // Sync Select All checkbox state against currently filtered rows
        var allFilteredSelected = filtered.length > 0 && filtered.every(function(c) { return smsSelectedIds.has(c.id); });
        $('#selectAllSmsCustomers').prop('checked', allFilteredSelected);
        syncSelectedState();
    }

    function syncSelectedState() {
        var idsArr = Array.from(smsSelectedIds);
        $('#recipientIdsInput').val(idsArr.join(','));
        $('#smsSelectedBadge').text(idsArr.length + ' / ' + smsCustomers.length + ' selected');
        if (currentSmsType === 'bulk' && currentBulkMode !== 'manual') {
            $('#smsSubmitBtnLabel').text('Send SMS to ' + idsArr.length + ' Customer(s)');
        } else {
            $('#smsSubmitBtnLabel').text('Send Message');
        }
        updateLivePreview();
    }

    function updateLivePreview() {
        var msg = $('#testMessageContent').val();
        if (currentSmsType !== 'bulk' || currentBulkMode === 'manual' || !msg || smsSelectedIds.size === 0) {
            $('#smsLivePreviewBox').addClass('d-none');
            return;
        }
        var sample = null;
        for (var i = 0; i < smsCustomers.length; i++) {
            if (smsSelectedIds.has(smsCustomers[i].id)) {
                sample = smsCustomers[i];
                break;
            }
        }
        if (!sample) {
            $('#smsLivePreviewBox').addClass('d-none');
            return;
        }
        var preview = msg
            .replace(/\{username\}/g, sample.username || '')
            .replace(/\{name\}/g, sample.name || '')
            .replace(/\{payable_amount\}/g, sample.payable_amount || '0')
            .replace(/\{days_text\}/g, sample.days_text || '')
            .replace(/\{days_phrase\}/g, sample.days_phrase || '')
            .replace(/\{days_remaining\}/g, sample.days_num_bn || '')
            .replace(/\{expire_date\}/g, sample.expire_date || '')
            .replace(/\{company\}/g, sample.company || smsCompanyName);
        $('#smsPreviewMeta').text(sample.username + ' • ' + sample.phone);
        $('#smsPreviewText').text(preview);
        $('#smsLivePreviewBox').removeClass('d-none');
    }

    function loadSmsCustomers() {
        if (currentBulkMode === 'manual') return;
        $('#smsCustomerListBody').html('<div class="text-center text-slate-400 py-5"><span class="spinner-border spinner-border-sm me-2"></span>Loading customers...</div>');

        $.ajax({
            url: ajaxBase + 'ajax/get_sms_customers.php',
            type: 'GET',
            dataType: 'json',
            data: {
                mode: currentBulkMode,
                expire_day: currentExpireDay,
                expire_date_from: $('#smsExpireDateFrom').val() || '',
                expire_date_to: $('#smsExpireDateTo').val() || '',
                unpaid_only: $('#smsUnpaidOnlyChk').is(':checked') ? '1' : '0',
                status_filter: $('#noticeStatusFilter').val() || 'active',
                area_id: $('#noticeAreaFilter').val() || '0',
                subarea_id: $('#noticeSubareaFilter').val() || '0'
            },
            success: function(res) {
                if (res && res.status === 'success') {
                    smsCompanyName = res.company_name || smsCompanyName;
                    smsCustomers = res.customers || [];
                    smsSelectedIds = new Set(smsCustomers.map(function(c) { return c.id; }));

                    if (res.day_counts) {
                        Object.keys(res.day_counts).forEach(function(k) {
                            $('.day-cnt[data-cnt-day="' + k + '"]').text(res.day_counts[k]);
                        });
                    }
                    if (!areasLoaded && Array.isArray(res.areas)) {
                        var $areaSel = $('#noticeAreaFilter');
                        res.areas.forEach(function(a) {
                            $areaSel.append('<option value="' + a.id + '">' + escHtml(a.area_name) + '</option>');
                        });
                        allSubareas = Array.isArray(res.subareas) ? res.subareas : [];
                        populateNoticeSubareas();
                        areasLoaded = true;
                    }
                    renderSmsCustomerList();
                } else {
                    $('#smsCustomerListBody').html('<div class="text-center text-danger py-4">Failed to load customers.</div>');
                }
            },
            error: function() {
                $('#smsCustomerListBody').html('<div class="text-center text-danger py-4">Network error loading customers.</div>');
            }
        });
    }

    function applyBulkModeUI(mode) {
        currentBulkMode = mode;
        $('#bulkModeInput').val(mode);
        $('.bulk-mode-btn').removeClass('active btn-primary').addClass('btn-outline-secondary');
        $('.bulk-mode-btn[data-mode="' + mode + '"]').addClass('active btn-primary').removeClass('btn-outline-secondary');

        if (mode === 'manual') {
            $('#billingReminderFilters, #generalNoticeFilters, #filteredCustomerListCard').addClass('d-none');
            $('#manualBulkBox').removeClass('d-none');
            $('#bulkNumbersInput').prop('required', true);
            $('#smsSubmitBtnLabel').text('Send Message');
            updateLivePreview();
        } else {
            $('#manualBulkBox').addClass('d-none');
            $('#bulkNumbersInput').prop('required', false);
            $('#filteredCustomerListCard').removeClass('d-none');
            if (mode === 'billing_reminder') {
                $('#billingReminderFilters').removeClass('d-none');
                $('#generalNoticeFilters').addClass('d-none');
                applyAutoBillingTemplate(false);
            } else {
                $('#billingReminderFilters').addClass('d-none');
                $('#generalNoticeFilters').removeClass('d-none');
                // Switch away from billing template automatically to general notice Bangla template if empty or auto-billing
                var cur = $.trim($('#testMessageContent').val());
                if (cur === '' || $('#smsTemplateSelect').val() === '__BILLING_AUTO__') {
                    var defaultNotice = $('#smsTemplateSelect optgroup[label*="General Notice"] option:first').val();
                    $('#smsTemplateSelect').val(defaultNotice);
                    $('#testMessageContent').val(defaultNotice).trigger('input');
                }
            }
            loadSmsCustomers();
        }
    }

    $('#smsTemplateSelect').on('change', function() {
        var val = $(this).val();
        if (val === '__BILLING_AUTO__') {
            $('#testMessageContent').val(getBillingAutoTemplate(currentExpireDay)).trigger('input');
        } else {
            $('#testMessageContent').val(val).trigger('input');
        }
    });

    $('#testMessageContent').on('input', function() {
        var val = $(this).val();
        var hasUnicode = /[^\u0000-\u007f]/.test(val);
        $('#smsCharCount').text(val.length + ' chars' + (hasUnicode ? ' (Bangla/Unicode)' : ''));
        updateLivePreview();
    });

    $(document).on('click', '.insert-tag-btn', function() {
        var tag = $(this).data('tag');
        var ta = document.getElementById('testMessageContent');
        var start = ta.selectionStart || ta.value.length;
        var end = ta.selectionEnd || ta.value.length;
        ta.value = ta.value.substring(0, start) + tag + ta.value.substring(end);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = start + tag.length;
        $(ta).trigger('input');
    });

    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(e) {
        var target = $(e.target).attr('data-bs-target');
        if (target === '#single-sms') {
            currentSmsType = 'single';
            $('#smsTypeInput').val('single');
            $('#singlePhoneInput').prop('required', true);
            $('#bulkNumbersInput').prop('required', false);
            $('#bulkRecipientsCol, #smsPlaceholderBar, #smsLivePreviewBox').addClass('d-none');
            $('#smsComposeCol').removeClass('col-lg-6').addClass('col-12');
            $('#smsSubmitBtnLabel').text('Send Message');
        } else {
            currentSmsType = 'bulk';
            $('#smsTypeInput').val('bulk');
            $('#singlePhoneInput').prop('required', false);
            $('#bulkRecipientsCol').removeClass('d-none');
            $('#smsPlaceholderBar').removeClass('d-none');
            $('#smsComposeCol').removeClass('col-12').addClass('col-lg-6');
            applyBulkModeUI(currentBulkMode);
        }
    });

    $(document).on('click', '.bulk-mode-btn', function() {
        applyBulkModeUI($(this).data('mode'));
    });

    function updateExpiryPillHighlight(activeDay) {
        $('.expiry-day-btn').each(function() {
            var d = String($(this).data('day'));
            var $b = $(this);
            var $cnt = $b.find('.day-cnt');
            if (activeDay !== '' && d === activeDay) {
                $b.removeClass('btn-outline-secondary btn-outline-primary').addClass('btn-primary');
                $cnt.removeClass('bg-secondary bg-opacity-10 text-dark bg-primary').addClass('bg-white text-primary');
            } else if (d === '0-7') {
                $b.removeClass('btn-primary btn-outline-secondary').addClass('btn-outline-primary');
                $cnt.removeClass('bg-white').addClass('bg-primary bg-opacity-10 text-primary');
            } else {
                $b.removeClass('btn-primary btn-outline-primary').addClass('btn-outline-secondary');
                $cnt.removeClass('bg-white text-primary').addClass('bg-secondary bg-opacity-10 text-dark');
            }
        });
    }

    $(document).on('click', '.expiry-day-btn', function() {
        var day = String($(this).data('day'));
        currentExpireDay = day;
        $('#smsExpireDateFrom').val('');
        $('#smsExpireDateTo').val('');
        $('#smsClearExpireDateBtn').addClass('d-none');
        updateExpiryPillHighlight(day);
        applyAutoBillingTemplate(true);
        loadSmsCustomers();
    });

    $('#smsExpireDateFrom, #smsExpireDateTo').on('change', function() {
        var dFrom = $('#smsExpireDateFrom').val() || '';
        var dTo = $('#smsExpireDateTo').val() || '';
        if (dFrom || dTo) {
            currentExpireDay = '';
            $('#smsClearExpireDateBtn').removeClass('d-none');
            updateExpiryPillHighlight('');
            applyAutoBillingTemplate(true);
        } else {
            currentExpireDay = '0';
            $('#smsClearExpireDateBtn').addClass('d-none');
            updateExpiryPillHighlight('0');
            applyAutoBillingTemplate(true);
        }
        loadSmsCustomers();
    });

    $('#smsClearExpireDateBtn').on('click', function() {
        $('#smsExpireDateFrom').val('');
        $('#smsExpireDateTo').val('');
        $(this).addClass('d-none');
        currentExpireDay = '0';
        updateExpiryPillHighlight('0');
        applyAutoBillingTemplate(true);
        loadSmsCustomers();
    });

    function populateNoticeSubareas() {
        var selectedAreaId = parseInt($('#noticeAreaFilter').val() || '0', 10);
        var $subSel = $('#noticeSubareaFilter');
        var prevSubId = parseInt($subSel.val() || '0', 10);
        $subSel.html('<option value="0">All Subareas</option>');
        var validPrev = false;
        allSubareas.forEach(function(s) {
            if (selectedAreaId === 0 || s.area_id === selectedAreaId) {
                $subSel.append('<option value="' + s.id + '">' + escHtml(s.subarea_name) + '</option>');
                if (s.id === prevSubId) validPrev = true;
            }
        });
        $subSel.val(validPrev ? String(prevSubId) : '0');
    }

    $('#noticeAreaFilter').on('change', function() {
        populateNoticeSubareas();
        loadSmsCustomers();
    });

    $('#smsUnpaidOnlyChk, #noticeStatusFilter, #noticeSubareaFilter').on('change', function() {
        loadSmsCustomers();
    });

    $('#smsRecipientSearch').on('input', function() {
        renderSmsCustomerList();
    });

    $('#selectAllSmsCustomers').on('change', function() {
        var checked = $(this).is(':checked');
        var q = $.trim($('#smsRecipientSearch').val()).toLowerCase();
        smsCustomers.forEach(function(c) {
            var match = !q ||
                (c.username || '').toLowerCase().indexOf(q) !== -1 ||
                (c.name || '').toLowerCase().indexOf(q) !== -1 ||
                (c.phone || '').toLowerCase().indexOf(q) !== -1 ||
                (c.area_name || '').toLowerCase().indexOf(q) !== -1 ||
                (c.subarea_name || '').toLowerCase().indexOf(q) !== -1;
            if (match) {
                if (checked) smsSelectedIds.add(c.id);
                else smsSelectedIds.delete(c.id);
            }
        });
        renderSmsCustomerList();
    });

    $(document).on('change', '.sms-cust-chk', function() {
        var cid = parseInt($(this).val(), 10);
        if ($(this).is(':checked')) smsSelectedIds.add(cid);
        else smsSelectedIds.delete(cid);
        syncSelectedState();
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

    function executeSmsSubmit($form) {
        var $btn = $form.find('button[type="submit"]');
        var originalBtnHtml = $btn.html();
        $btn.html('<span class="spinner-border spinner-border-sm me-2"></span> Sending...').prop('disabled', true);

        $.ajax({
            url: ajaxBase + 'ajax/send_test_sms.php',
            type: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            timeout: 180000,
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
    }

    $('#testSmsForm').on('submit', function(e) {
        e.preventDefault();
        var $form = $(this);

        if (currentSmsType === 'bulk' && currentBulkMode !== 'manual') {
            if (smsSelectedIds.size === 0) {
                if (typeof showToast === 'function') showToast('error', 'Please select at least one customer.');
                else alert('Please select at least one customer.');
                return;
            }
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Confirm Bulk SMS',
                    text: 'Send SMS to ' + smsSelectedIds.size + ' selected customer(s)?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Send SMS',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'btn btn-success px-4 me-2',
                        cancelButton: 'btn btn-light px-4'
                    },
                    buttonsStyling: false
                }).then(function(res) {
                    if (res.isConfirmed) {
                        executeSmsSubmit($form);
                    }
                });
                return;
            }
        }
        executeSmsSubmit($form);
    });
});
</script>
