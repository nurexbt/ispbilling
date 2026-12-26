<?php
$__ci_ajax_prefix = file_exists('ajax/get_customer.php') ? '' : '../';
?>
<!-- Customer Full Info Modal -->
<div class="modal fade" id="customerInfoModal" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-bottom-0 pb-3 pt-3 px-4" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);">
                <div class="d-flex align-items-center w-100 gap-3">
                    <div class="bg-white text-primary rounded-circle d-flex justify-content-center align-items-center shadow-sm flex-shrink-0 fw-bold" id="ciAvatar" style="width: 46px; height: 46px; font-size: 18px;">
                        <i class="bi bi-person-fill"></i>
                    </div>
                    <div class="overflow-hidden flex-grow-1">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h5 class="modal-title fw-bold text-white mb-0 text-truncate" id="ciHeaderName" style="font-size: 17px;">Customer Info</h5>
                            <span id="ciSpecialStar" class="badge bg-warning text-dark" style="font-size: 10px; display: none;"><i class="bi bi-star-fill me-1"></i>Special</span>
                            <span id="ciStatusBadge" class="badge bg-success" style="font-size: 10px;">Active</span>
                            <span id="ciPppoeBadge" class="badge bg-info text-dark" style="font-size: 10px;">Enabled</span>
                        </div>
                        <div class="text-white text-opacity-75 small mt-0.5" style="font-size: 12px;">
                            <span id="ciHeaderUsername" class="font-monospace">@username</span>
                            <span id="ciHeaderId" class="ms-2 opacity-75"></span>
                        </div>
                    </div>
                    <button type="button" class="btn-close shadow-none ms-auto mb-auto" data-bs-dismiss="modal" aria-label="Close" style="background-color: rgba(255,255,255,0.85); border-radius: 50%; padding: 10px;"></button>
                </div>
            </div>

            <div class="modal-body p-3 p-md-4 bg-light">
                <div id="ciLoading" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="text-slate-500 mt-2 small">Loading customer information...</div>
                </div>

                <div id="ciError" class="alert alert-danger d-none mb-0"></div>

                <div id="ciContent" class="d-none">
                    <!-- Pending ONU Notice -->
                    <div id="ciPendingOnuAlert" class="alert alert-warning py-2 px-3 mb-3 d-none small d-flex align-items-center gap-2" style="border-radius: 10px;">
                        <i class="bi bi-arrow-left-right fs-5 text-warning"></i>
                        <span id="ciPendingOnuText"></span>
                    </div>

                    <div class="row g-3">
                        <!-- Contact & Location -->
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                                <div class="card-header bg-white border-bottom border-slate-100 py-2 px-3">
                                    <h6 class="m-0 fw-bold text-slate-700" style="font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                        <i class="bi bi-person-lines-fill text-primary me-1"></i> Contact & Location
                                    </h6>
                                </div>
                                <div class="card-body p-3">
                                    <table class="table table-sm table-borderless mb-0" style="font-size: 12px;">
                                        <tr><td class="text-slate-500 ps-0" style="width: 38%;">Full Name</td><td class="fw-semibold text-slate-800 pe-0" id="ciName">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Phone</td><td class="fw-semibold text-slate-800 pe-0" id="ciPhone">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Email</td><td class="text-slate-700 pe-0 text-break" id="ciEmail">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">NID No</td><td class="text-slate-700 pe-0" id="ciNid">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Area / Subarea</td><td class="fw-medium text-slate-800 pe-0" id="ciArea">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Address</td><td class="text-slate-700 pe-0" id="ciAddress">-</td></tr>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Connection & Network -->
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                                <div class="card-header bg-white border-bottom border-slate-100 py-2 px-3">
                                    <h6 class="m-0 fw-bold text-slate-700" style="font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                        <i class="bi bi-router-fill text-info me-1"></i> Connection & Network
                                    </h6>
                                </div>
                                <div class="card-body p-3">
                                    <table class="table table-sm table-borderless mb-0" style="font-size: 12px;">
                                        <tr><td class="text-slate-500 ps-0" style="width: 40%;">PPPoE User</td><td class="fw-bold text-primary font-monospace pe-0" id="ciUsername">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">PPPoE Pass</td><td class="text-slate-700 font-monospace pe-0" id="ciPassword">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Router / NAS</td><td class="text-slate-800 fw-medium pe-0" id="ciRouter">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Package</td><td class="fw-semibold text-slate-800 pe-0" id="ciPackage">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">ONU SN</td><td class="text-slate-800 font-monospace pe-0" id="ciOnuSn">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">ONU By</td><td class="text-slate-700 pe-0" id="ciOnuBy">-</td></tr>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Billing Summary -->
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                                <div class="card-header bg-white border-bottom border-slate-100 py-2 px-3">
                                    <h6 class="m-0 fw-bold text-slate-700" style="font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                        <i class="bi bi-wallet2 text-success me-1"></i> Billing Summary
                                    </h6>
                                </div>
                                <div class="card-body p-3">
                                    <table class="table table-sm table-borderless mb-0" style="font-size: 12px;">
                                        <tr><td class="text-slate-500 ps-0" style="width: 46%;">Current Balance</td><td class="pe-0" id="ciBalance">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Package Price</td><td class="fw-semibold text-slate-800 pe-0" id="ciPrice">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Discount</td><td class="text-success pe-0" id="ciDiscount">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Previous Due</td><td class="text-danger pe-0" id="ciPrevDue">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Advance Pay</td><td class="text-success pe-0" id="ciAdvance">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Conn. Fee / Deposit</td><td class="text-slate-700 pe-0" id="ciFees">-</td></tr>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Important Dates -->
                        <div class="col-md-6">
                            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                                <div class="card-header bg-white border-bottom border-slate-100 py-2 px-3">
                                    <h6 class="m-0 fw-bold text-slate-700" style="font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                        <i class="bi bi-calendar-event text-warning me-1"></i> Important Dates
                                    </h6>
                                </div>
                                <div class="card-body p-3">
                                    <table class="table table-sm table-borderless mb-0" style="font-size: 12px;">
                                        <tr><td class="text-slate-500 ps-0" style="width: 46%;">Connection Date</td><td class="text-slate-800 pe-0" id="ciConnDate">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Billing Date</td><td class="text-slate-800 pe-0" id="ciBillDate">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Payment Cycle</td><td class="text-slate-800 pe-0" id="ciCycleDate">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Promise Date</td><td class="text-slate-800 pe-0" id="ciPromiseDate">-</td></tr>
                                        <tr><td class="text-slate-500 ps-0">Total Tickets</td><td class="pe-0"><span class="badge bg-primary bg-opacity-10 text-primary fw-semibold" id="ciTotalTicketsCount" style="font-size: 11px;">0</span></td></tr>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Notes & Ticket History (Compact Stylish Serial Cards) -->
                        <div class="col-12">
                            <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-header bg-white border-bottom border-slate-100 py-2.5 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <h6 class="m-0 fw-bold text-slate-700" style="font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                        <i class="bi bi-journal-text text-primary me-1"></i> Notes & Ticket History
                                    </h6>
                                    <div class="d-flex align-items-center gap-1.5">
                                        <span class="badge bg-light text-slate-700 border border-slate-200 px-2 py-1" id="ciTicketsCountBadge" style="font-size: 10.5px;">0 Tickets</span>
                                        <span class="badge bg-light text-slate-700 border border-slate-200 px-2 py-1" id="ciRemarksCountBadge" style="font-size: 10.5px;">0 Remarks</span>
                                    </div>
                                </div>
                                <div class="card-body p-3 bg-slate-50">
                                    <!-- Serial Ticket History -->
                                    <div id="ciTicketsList" class="d-flex flex-column gap-2"></div>

                                    <!-- Serial Note / Remarks Activity Log -->
                                    <div id="ciRemarksSection" class="mt-3 pt-2.5 border-top border-slate-200 d-none">
                                        <div class="text-slate-500 fw-bold mb-2 d-flex align-items-center gap-1" style="font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.4px;">
                                            <i class="bi bi-chat-square-quote text-indigo"></i> Customer Remarks / Log
                                        </div>
                                        <div id="ciRemarksList" class="d-flex flex-column gap-1.5"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top border-slate-100 py-2 px-4 bg-white">
                <button type="button" class="btn btn-sm btn-secondary px-4 text-white" data-bs-dismiss="modal" style="font-size: 12px; border-radius: 8px;">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
$(function() {
    var CUSTOMER_INFO_URL = <?= json_encode($__ci_ajax_prefix . 'ajax/get_customer.php') ?>;
    var TICKET_REPLIES_URL = <?= json_encode($__ci_ajax_prefix . 'ajax/get_ticket_replies.php') ?>;

    function ciEsc(str) {
        if (str === null || str === undefined) return '';
        return $('<div>').text(String(str)).html();
    }

    function fmtMoney(val) {
        var n = parseFloat(val || 0);
        return '৳' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function getCiStatusColor(status) {
        if (status === 'Completed') return '#10b981';
        if (status === 'In Progress') return '#0284c7';
        if (status === 'Review') return '#f59e0b';
        if (status === 'Cancelled') return '#ef4444';
        return '#64748b';
    }

    function getCiStatusBadge(status) {
        var cls = 'bg-secondary text-white';
        if (status === 'In Progress') cls = 'bg-primary text-white';
        else if (status === 'Review') cls = 'bg-warning text-dark';
        else if (status === 'Completed') cls = 'bg-success text-white';
        else if (status === 'Cancelled') cls = 'bg-danger text-white';
        return '<span class="badge ' + cls + '" style="font-size: 10px; padding: 3px 7px;">' + ciEsc(status) + '</span>';
    }

    function getCiPriorityBadge(priority) {
        var cls = 'bg-success-subtle text-success border border-success-subtle';
        var icon = 'bi-flag';
        if (priority === 'Medium') {
            cls = 'bg-warning-subtle text-warning border border-warning-subtle';
            icon = 'bi-flag-fill';
        } else if (priority === 'High') {
            cls = 'bg-danger-subtle text-danger border border-danger-subtle';
            icon = 'bi-flag-fill';
        } else if (priority === 'Urgent') {
            cls = 'bg-danger text-white';
            icon = 'bi-exclamation-triangle-fill';
        }
        return '<span class="badge ' + cls + '" style="font-size: 10px; padding: 3px 7px;"><i class="bi ' + icon + ' me-1"></i>' + ciEsc(priority) + '</span>';
    }

    function renderRemarksSerial(noteStr) {
        var $list = $('#ciRemarksList').empty();
        var raw = (noteStr || '').trim();
        if (!raw) {
            $('#ciRemarksSection').addClass('d-none');
            $('#ciRemarksCountBadge').text('0 Remarks');
            return;
        }

        // Split lines and reverse so most recent remark entries appear serially on top
        var lines = raw.split(/\r?\n/).map(function(l) { return l.trim(); }).filter(Boolean);
        if (lines.length === 0) {
            $('#ciRemarksSection').addClass('d-none');
            $('#ciRemarksCountBadge').text('0 Remarks');
            return;
        }

        $('#ciRemarksSection').removeClass('d-none');
        $('#ciRemarksCountBadge').text(lines.length + (lines.length === 1 ? ' Remark' : ' Remarks'));

        var ordered = lines.slice().reverse();
        ordered.forEach(function(line, idx) {
            var serialNo = String(ordered.length - idx).padStart(2, '0');
            var match = line.match(/^\[([^\]]+)\]\s*(.*)$/);
            var timeBadge = '';
            var msgText = line;
            if (match) {
                timeBadge = '<span class="text-slate-400 d-inline-flex align-items-center gap-1 flex-shrink-0" style="font-size: 10.5px;"><i class="bi bi-clock"></i>' + ciEsc(match[1]) + '</span>';
                msgText = match[2];
            }

            var cardHtml =
                '<div class="bg-white border-0 shadow-sm px-2.5 py-2" style="border-radius: 8px; border-left: 3px solid #6366f1 !important;">' +
                    '<div class="d-flex align-items-center justify-content-between gap-2 mb-1 flex-wrap">' +
                        '<span class="badge font-monospace fw-semibold" style="font-size: 10px; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe;">Note #' + serialNo + '</span>' +
                        timeBadge +
                    '</div>' +
                    '<div class="text-slate-700" style="font-size: 11.5px; line-height: 1.4;">' + ciEsc(msgText) + '</div>' +
                '</div>';
            $list.append(cardHtml);
        });
    }

    function renderTicketsSerial(tickets) {
        var $list = $('#ciTicketsList').empty();
        tickets = Array.isArray(tickets) ? tickets : [];
        $('#ciTicketsCountBadge').text(tickets.length + (tickets.length === 1 ? ' Ticket' : ' Tickets'));
        $('#ciTotalTicketsCount').text(tickets.length);

        if (tickets.length === 0) {
            $list.html('<div class="bg-white rounded-3 border border-slate-200 text-center py-3 text-slate-400" style="font-size: 12px;"><i class="bi bi-ticket-detailed me-1"></i>No support tickets recorded for this customer.</div>');
            return;
        }

        tickets.forEach(function(t) {
            var borderCol = getCiStatusColor(t.status);
            var displayTitle = t.category_name || t.title || 'Ticket';
            var replyCount = parseInt(t.reply_count || 0, 10);
            var plainDesc = $('<div>').html(t.description || '').text().trim();

            var html =
                '<div class="bg-white border-0 shadow-sm p-2.5" style="border-radius: 10px; border-left: 4px solid ' + borderCol + ' !important;">' +
                    '<div class="d-flex justify-content-between align-items-start gap-2 mb-1">' +
                        '<div class="min-w-0">' +
                            '<div class="d-flex align-items-center gap-1.5 flex-wrap">' +
                                '<span class="badge font-monospace fw-bold" style="font-size: 10.5px; background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;">#' + String(t.id).padStart(4, '0') + '</span>' +
                                '<span class="fw-bold text-slate-800" style="font-size: 12.5px;"><i class="bi bi-tag-fill text-primary me-1" style="font-size: 10.5px;"></i>' + ciEsc(displayTitle) + '</span>' +
                            '</div>' +
                            '<div class="text-slate-400 mt-0.5" style="font-size: 10.5px;">' +
                                '<i class="bi bi-clock me-1"></i>' + ciEsc(t.created_at_formatted || t.created_at) +
                                (t.created_by ? ' <span class="ms-1">&bull; by <span class="text-slate-600 fw-medium">' + ciEsc(t.created_by) + '</span></span>' : '') +
                            '</div>' +
                        '</div>' +
                        '<div class="d-flex align-items-center gap-1 flex-shrink-0">' +
                            getCiStatusBadge(t.status) +
                            getCiPriorityBadge(t.priority) +
                        '</div>' +
                    '</div>' +
                    '<div class="text-slate-700 bg-slate-50 px-2.5 py-1.5 rounded-2 border border-slate-100 mb-1.5" style="font-size: 11.5px; line-height: 1.4; white-space: pre-line;">' +
                        ciEsc(plainDesc || '-') +
                    '</div>' +
                    '<div class="d-flex align-items-center justify-content-between">' +
                        '<button type="button" class="btn btn-sm btn-light border border-slate-200 text-slate-600 px-2 py-0.5 ci-toggle-replies-btn" data-ticket-id="' + t.id + '" style="font-size: 10.5px; border-radius: 6px;">' +
                            '<i class="bi bi-chat-left-dots text-primary me-1"></i>' +
                            '<span>' + replyCount + ' ' + (replyCount === 1 ? 'Note' : 'Notes') + '</span>' +
                            '<i class="bi bi-chevron-down ms-1" style="font-size: 9px;"></i>' +
                        '</button>' +
                    '</div>' +
                    '<div class="ci-replies-section mt-2 pt-2 border-top border-slate-100" id="ciRepliesSection-' + t.id + '" style="display: none;">' +
                        '<div class="ci-replies-content" id="ciRepliesContent-' + t.id + '"></div>' +
                    '</div>' +
                '</div>';

            $list.append(html);
        });
    }

    function openCustomerInfoModal(customerId) {
        if (!customerId || parseInt(customerId, 10) <= 0) return;

        $('#ciLoading').show();
        $('#ciError').addClass('d-none').text('');
        $('#ciContent').addClass('d-none');
        $('#ciPendingOnuAlert').addClass('d-none');
        $('#ciHeaderName').text('Loading...');
        $('#ciHeaderUsername').text('');
        $('#ciHeaderId').text('');

        var modalEl = document.getElementById('customerInfoModal');
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        $.ajax({
            url: CUSTOMER_INFO_URL,
            type: 'GET',
            data: { id: customerId },
            dataType: 'json',
            success: function(res) {
                $('#ciLoading').hide();
                if (res && res.status === 'success' && res.data) {
                    var c = res.data;
                    var name = c.name || 'Customer';
                    var username = c.username || '';

                    $('#ciAvatar').text(name.charAt(0).toUpperCase());
                    $('#ciHeaderName').text(name);
                    $('#ciHeaderUsername').text(username ? '@' + username : 'No Username');
                    $('#ciHeaderId').text('ID #' + c.id);

                    if (parseInt(c.is_special || 0, 10) === 1 || parseInt(c.is_special_user || 0, 10) === 1) {
                        $('#ciSpecialStar').show();
                    } else {
                        $('#ciSpecialStar').hide();
                    }

                    var isInactive = (c.status || '').toLowerCase() === 'inactive';
                    $('#ciStatusBadge')
                        .text(c.status || 'Active')
                        .removeClass('bg-success bg-secondary')
                        .addClass(isInactive ? 'bg-secondary' : 'bg-success');

                    var isPppoeDisabled = (c.pppoe_status || '').toLowerCase() === 'disable';
                    $('#ciPppoeBadge')
                        .text('PPPoE: ' + (isPppoeDisabled ? 'Disabled' : 'Enabled'))
                        .removeClass('bg-info bg-danger text-dark text-white')
                        .addClass(isPppoeDisabled ? 'bg-danger text-white' : 'bg-info text-dark');

                    // Contact & Location
                    $('#ciName').text(name);
                    $('#ciPhone').text(c.phone || '-');
                    $('#ciEmail').text(c.email || '-');
                    $('#ciNid').text(c.nid_no || '-');
                    var loc = (c.area_name || 'N/A') + (c.subarea_name ? (' › ' + c.subarea_name) : '');
                    $('#ciArea').text(loc);
                    $('#ciAddress').text(c.address || '-');

                    // Network & Service
                    $('#ciUsername').text(username || '-');
                    $('#ciPassword').text(c.password || '-');
                    var routerText = (c.router_name || 'N/A') + (c.router_ip ? (' (' + c.router_ip + ')') : '');
                    $('#ciRouter').text(routerText);
                    $('#ciPackage').text((c.package_name || c.package_profile || 'N/A'));
                    $('#ciOnuSn').text(c.onu_sn || '-');
                    $('#ciOnuBy').text(c.onu_submitted_by || '-');

                    // Billing
                    var bal = parseFloat(c.balance !== undefined ? c.balance : (parseFloat(c.advance_payment || 0) - parseFloat(c.previous_due || 0)));
                    var balClass = bal >= 0 ? 'bg-success' : 'bg-danger';
                    var balLabel = bal >= 0 ? 'Paid' : 'Due';
                    var balSign = bal > 0 ? '+' : '';
                    $('#ciBalance').html('<span class="fw-bold ' + (bal >= 0 ? 'text-success' : 'text-danger') + '">' + balSign + fmtMoney(bal) + '</span> <span class="badge ' + balClass + ' ms-1" style="font-size: 10px;">' + balLabel + '</span>');
                    $('#ciPrice').text(fmtMoney(c.package_price));
                    $('#ciDiscount').text(fmtMoney(c.discount));
                    $('#ciPrevDue').text(fmtMoney(c.previous_due));
                    $('#ciAdvance').text(fmtMoney(c.advance_payment));
                    $('#ciFees').text(fmtMoney(c.connection_fee) + ' / ' + fmtMoney(c.deposit));

                    // Dates
                    $('#ciConnDate').text(c.connection_date || '-');
                    $('#ciBillDate').text(c.billing_date || '-');
                    $('#ciCycleDate').text(c.payment_cycle_date || '-');
                    var pTxt = '-';
                    if (c.promise_date) {
                        pTxt = (window.BillsoftPromisePicker && window.BillsoftPromisePicker.formatDisplay(c.promise_date)) || c.promise_date;
                    }
                    $('#ciPromiseDate').text(pTxt);

                    // Serial Ticket History & Remarks Log
                    renderTicketsSerial(c.tickets || []);
                    renderRemarksSerial(c.note || '');

                    if (c.pending_onu_change && c.pending_onu_change.technician_name) {
                        $('#ciPendingOnuText').html('<strong>Pending ONU Change:</strong> Assigned to ' + ciEsc(c.pending_onu_change.technician_name));
                        $('#ciPendingOnuAlert').removeClass('d-none');
                    }

                    $('#ciContent').removeClass('d-none');
                } else {
                    $('#ciError').removeClass('d-none').text((res && res.message) ? res.message : 'Unable to load customer details.');
                }
            },
            error: function(xhr) {
                $('#ciLoading').hide();
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Server error while loading customer information.';
                $('#ciError').removeClass('d-none').text(msg);
            }
        });
    }

    // Toggle ticket replies inline inside Customer Info Modal
    $(document).on('click', '.ci-toggle-replies-btn', function(e) {
        e.preventDefault();
        var ticketId = $(this).data('ticket-id');
        var $sec = $('#ciRepliesSection-' + ticketId);
        var $content = $('#ciRepliesContent-' + ticketId);
        var $chev = $(this).find('.bi-chevron-down, .bi-chevron-up');

        if ($sec.is(':visible')) {
            $sec.slideUp(150);
            $chev.removeClass('bi-chevron-up').addClass('bi-chevron-down');
            return;
        }

        $sec.slideDown(150);
        $chev.removeClass('bi-chevron-down').addClass('bi-chevron-up');

        if ($sec.data('loaded')) return;

        $content.html('<div class="text-center py-2 text-slate-400" style="font-size: 11px;"><span class="spinner-border spinner-border-sm"></span> Loading notes...</div>');
        $.ajax({
            url: TICKET_REPLIES_URL,
            type: 'GET',
            data: { ticket_id: ticketId },
            dataType: 'json',
            success: function(res) {
                $sec.data('loaded', true);
                if (res && res.status === 'success' && Array.isArray(res.data) && res.data.length > 0) {
                    var out = '<div class="d-flex flex-column gap-1.5">';
                    res.data.forEach(function(r) {
                        out += '<div class="bg-slate-50 rounded p-2 border border-slate-100" style="font-size: 11px;">' +
                                   '<div class="d-flex justify-content-between text-slate-500 mb-0.5">' +
                                       '<span class="fw-semibold text-primary"><i class="bi bi-person-circle me-1"></i>' + ciEsc(r.created_by) + '</span>' +
                                       '<span style="font-size: 10px;">' + ciEsc(r.created_at) + '</span>' +
                                   '</div>' +
                                   '<div class="text-slate-700">' + (r.note || '') + '</div>' +
                               '</div>';
                    });
                    out += '</div>';
                    $content.html(out);
                } else {
                    $content.html('<div class="text-slate-400 text-center py-1" style="font-size: 11px;">No progress notes added yet.</div>');
                }
            },
            error: function() {
                $content.html('<div class="text-danger text-center py-1" style="font-size: 11px;">Failed to load notes.</div>');
            }
        });
    });

    // Open customer info modal from anywhere
    $(document).on('click', '.view-customer-info-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var cid = $(this).attr('data-customer-id') || $(this).data('customer-id');
        openCustomerInfoModal(cid);
    });

    // Preserve body scrolling when stacked on top of another modal
    $(document).on('hidden.bs.modal', '#customerInfoModal', function() {
        if ($('.modal.show').length > 0) {
            $('body').addClass('modal-open');
        }
    });
});
</script>
