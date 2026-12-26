$(document).ready(function() {
    // Set global DataTables defaults for the portal
    $.extend(true, $.fn.dataTable.defaults, {
        "dom": '<"table-responsive"t><"d-flex justify-content-between align-items-center p-3"i<"d-flex align-items-center"<"d-none"p><"custom-paging-container d-flex align-items-center gap-3">>>',
        "paging": true,
        "ordering": false,
        "info": true,
        "pageLength": 10,
        "drawCallback": function(settings) {
            var api = new $.fn.dataTable.Api(settings);
            var info = api.page.info();
            var pages = info.pages || 1;
            var curr = info.page;
            
            var $wrapper = $(settings.nTableWrapper);
            var $container = $wrapper.find('.custom-paging-container');
            
            $container.empty();
            
            if (pages <= 0) return;
            
            // 1. Prev Button
            var $prev = $('<button class="btn-circular ' + (curr === 0 ? 'disabled' : '') + '"><i class="bi bi-chevron-left"></i></button>');
            $prev.on('click', function(e) { e.preventDefault(); if(curr > 0) api.page('previous').draw('page'); });
            $container.append($prev);
            
            // 2. Numbers Pill
            var $pill = $('<div class="numbers-pill d-flex align-items-center"></div>');
            var addPageBtn = function(i) {
                var $btn = $('<button class="page-num ' + (i === curr ? 'active' : '') + '">' + (i + 1) + '</button>');
                $btn.on('click', function(e) { e.preventDefault(); api.page(i).draw('page'); });
                $pill.append($btn);
            };
            
            for (var i = 0; i < pages; i++) {
                if (i === 0 || i === pages - 1 || Math.abs(i - curr) <= 1) {
                    addPageBtn(i);
                } else if (i === 1 && curr > 2) {
                    $pill.append('<span class="page-dots">...</span>');
                } else if (i === pages - 2 && curr < pages - 3) {
                    $pill.append('<span class="page-dots">...</span>');
                }
            }
            $container.append($pill);
            
            // 3. Next Button
            var $next = $('<button class="btn-circular ' + (curr === pages - 1 ? 'disabled' : '') + '"><i class="bi bi-chevron-right"></i></button>');
            $next.on('click', function(e) { e.preventDefault(); if(curr < pages - 1) api.page('next').draw('page'); });
            $container.append($next);
        }
    });

    // Initialize generic dataTables if they exist
    if ($('#dataTable').length) {
        var defaultTable = $('#dataTable').DataTable();
        
        // Bind external search if exists
        $('.toolbar-input').on('keyup', function() {
            defaultTable.search(this.value).draw();
        });
    }

    // Live Header Clock Update
    function updateClock() {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        $('#header-time').text(`${hours}:${minutes}:${seconds}`);
    }
    setInterval(updateClock, 1000);
    updateClock();

    // Sidebar Toggle (Mobile)
    $('#sidebarToggle').on('click', function() {
        $('#sidebar').css('transform', 'translateX(0)');
    });

    $('#sidebarClose').on('click', function() {
        $('#sidebar').css('transform', 'translateX(-100%)');
    });

    // Close sidebar when clicking outside (Mobile)
    $(document).on('click', function(e) {
        if ($(window).width() < 768) {
            if (!$(e.target).closest('#sidebar').length && !$(e.target).closest('#sidebarToggle').length) {
                $('#sidebar').css('transform', 'translateX(-100%)');
            }
        }
    });

    // Handle responsive sidebar on window resize
    $(window).resize(function() {
        if ($(window).width() >= 768) {
            $('#sidebar').css('transform', 'translateX(0)');
        } else {
            $('#sidebar').css('transform', 'translateX(-100%)');
        }
    });

    // Initial check for mobile
    if ($(window).width() < 768) {
        $('#sidebar').css('transform', 'translateX(-100%)');
    }

    // Enhance Support Ticket Category <select> dropdowns with spaced modern UI
    if (window.BillsoftTicketCategory) {
        window.BillsoftTicketCategory.initAll();
    }
});

// Spaced Modern Support Ticket Category Dropdown
window.BillsoftTicketCategory = (function() {
    function getCategoryMeta(label) {
        var s = String(label || '').toLowerCase();
        if (s.indexOf('bill') !== -1 || s.indexOf('pay') !== -1 || s.indexOf('due') !== -1) {
            return { icon: 'bi-cash-coin', color: '#059669', bg: '#d1fae5' };
        }
        if (s.indexOf('tech') !== -1 || s.indexOf('net') !== -1 || s.indexOf('slow') !== -1 || s.indexOf('speed') !== -1 || s.indexOf('onu') !== -1 || s.indexOf('fiber') !== -1 || s.indexOf('link') !== -1) {
            return { icon: 'bi-tools', color: '#2563eb', bg: '#dbeafe' };
        }
        if (s.indexOf('feature') !== -1 || s.indexOf('request') !== -1 || s.indexOf('new') !== -1) {
            return { icon: 'bi-stars', color: '#7c3aed', bg: '#ede9fe' };
        }
        if (s.indexOf('general') !== -1 || s.indexOf('inquir') !== -1 || s.indexOf('info') !== -1) {
            return { icon: 'bi-chat-square-text', color: '#0284c7', bg: '#e0f2fe' };
        }
        return { icon: 'bi-tag-fill', color: '#4f46e5', bg: '#e0e7ff' };
    }

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function enhanceSelect($sel) {
        if (!$sel.length || $sel.data('ticketCatEnhanced')) return;
        $sel.data('ticketCatEnhanced', true);

        var $inputGroup = $sel.closest('.input-group');
        if ($inputGroup.length) {
            $inputGroup.removeClass('overflow-hidden').addClass('ticket-cat-group').css('overflow', 'visible');
        }

        var $wrap = $('<div class="ticket-cat-dropdown dropdown"></div>');
        var triggerId = ($sel.attr('id') || ('ticketCat_' + Math.floor(Math.random() * 100000))) + '_btn';
        var $trigger = $(
            '<button type="button" id="' + esc(triggerId) + '" class="ticket-cat-trigger" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false">' +
                '<span class="d-flex align-items-center gap-2 overflow-hidden flex-grow-1 ticket-cat-trigger-content"></span>' +
                '<i class="bi bi-chevron-down ticket-cat-chevron"></i>' +
            '</button>'
        );
        var $menu = $(
            '<div class="dropdown-menu ticket-cat-menu" aria-labelledby="' + esc(triggerId) + '">' +
                '<input type="text" class="ticket-cat-search d-none" placeholder="Search category...">' +
                '<div class="ticket-cat-list custom-scrollbar"></div>' +
            '</div>'
        );

        $sel.addClass('ticket-cat-select-native');
        $wrap.insertAfter($sel);
        $wrap.append($trigger).append($menu);

        function renderOptions() {
            var $list = $menu.find('.ticket-cat-list').empty();
            var $search = $menu.find('.ticket-cat-search');
            var opts = $sel.find('option').filter(function() { return $(this).val() !== ''; });
            $search.toggleClass('d-none', opts.length < 6).val('');

            if (!opts.length) {
                $list.append('<div class="text-center text-slate-400 py-2" style="font-size:12px;">No categories available</div>');
            } else {
                var curVal = String($sel.val() || '');
                opts.each(function() {
                    var val = String($(this).val());
                    var text = $(this).text();
                    var meta = getCategoryMeta(text);
                    var isSel = (val === curVal);
                    var $item = $(
                        '<button type="button" class="ticket-cat-item' + (isSel ? ' active' : '') + '" data-value="' + esc(val) + '">' +
                            '<span class="d-flex align-items-center gap-2 overflow-hidden">' +
                                '<span class="ticket-cat-icon" style="background:' + meta.bg + ';color:' + meta.color + ';"><i class="bi ' + meta.icon + '"></i></span>' +
                                '<span class="text-truncate">' + esc(text) + '</span>' +
                            '</span>' +
                            '<i class="bi bi-check-circle-fill text-primary flex-shrink-0 ' + (isSel ? '' : 'd-none') + '" style="font-size:14px;"></i>' +
                        '</button>'
                    );
                    $list.append($item);
                });
            }
            syncSelected();
        }

        function syncSelected() {
            var curVal = String($sel.val() || '');
            var $selOpt = $sel.find('option:selected');
            var label = ($selOpt.length && curVal !== '') ? $selOpt.text() : 'Select Category...';
            var $content = $trigger.find('.ticket-cat-trigger-content');

            if (curVal !== '') {
                var meta = getCategoryMeta(label);
                $content.html(
                    '<span class="ticket-cat-trigger-badge" style="background:' + meta.bg + ';color:' + meta.color + ';"><i class="bi ' + meta.icon + '"></i></span>' +
                    '<span class="text-truncate fw-semibold">' + esc(label) + '</span>'
                );
            } else {
                $content.html('<span class="text-slate-400 text-truncate">' + esc(label) + '</span>');
            }

            $menu.find('.ticket-cat-item').each(function() {
                var match = String($(this).data('value')) === curVal;
                $(this).toggleClass('active', match);
                $(this).find('.bi-check-circle-fill').toggleClass('d-none', !match);
            });
        }

        $menu.on('click', '.ticket-cat-item', function() {
            var val = String($(this).data('value'));
            $sel.val(val).trigger('change');
            syncSelected();
        });

        $menu.on('click', '.ticket-cat-search', function(e) {
            e.stopPropagation();
        });
        $menu.on('input', '.ticket-cat-search', function() {
            var q = $.trim($(this).val()).toLowerCase();
            $menu.find('.ticket-cat-item').each(function() {
                var txt = $(this).text().toLowerCase();
                $(this).toggleClass('d-none', q !== '' && txt.indexOf(q) === -1);
            });
        });

        $trigger.on('show.bs.dropdown', function() {
            syncSelected();
        });
        $trigger.on('shown.bs.dropdown', function() {
            var $s = $menu.find('.ticket-cat-search');
            if (!$s.hasClass('d-none')) $s.focus();
        });

        $sel.on('change.ticketCat', syncSelected);
        $sel.closest('form').on('reset.ticketCat', function() {
            setTimeout(syncSelected, 0);
        });

        if (typeof MutationObserver !== 'undefined') {
            var obs = new MutationObserver(function() {
                renderOptions();
            });
            obs.observe($sel[0], { childList: true });
        }

        $sel.data('syncTicketCatUI', syncSelected);
        renderOptions();
    }

    function initAll() {
        $('#categorySelect, #ctmTicketCategory').each(function() {
            enhanceSelect($(this));
        });

        $(document).off('click.ticketCatSync', '.ctm-edit-ticket-btn, #ctmNewTicketToggleBtn, #ctmEmptyNewBtn, #ctmCancelFormBtn, #ctmFormCancelBtn, .view-tickets')
            .on('click.ticketCatSync', '.ctm-edit-ticket-btn, #ctmNewTicketToggleBtn, #ctmEmptyNewBtn, #ctmCancelFormBtn, #ctmFormCancelBtn, .view-tickets', function() {
                setTimeout(function() {
                    $('#categorySelect, #ctmTicketCategory').each(function() {
                        var fn = $(this).data('syncTicketCatUI');
                        if (typeof fn === 'function') fn();
                    });
                }, 20);
            });
    }

    return {
        initAll: initAll
    };
})();

// Shared Inactive Date & Disconnected Move helpers across Customer portals
window.BillsoftInactive = (function() {
    function localTodayYmd(offsetDays) {
        var d = new Date();
        if (offsetDays) d.setDate(d.getDate() + offsetDays);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function openInactiveDateModal(opts) {
        var title = opts.title || 'Set Customer Inactive';
        var subtitle = opts.subtitle || 'Pause billing & set move alert date';
        var confirmText = opts.confirmText || '<i class="bi bi-check2-circle me-1"></i>Confirm Inactive';
        var initialDate = opts.initialDate || localTodayYmd(0);
        var initialEffDate = opts.initialEffectiveDate || initialDate;
        var custName = $('#ledgerCustName').text() || $('#ledgerClientName').text() || '';
        var custUser = $('#ledgerCustUsername').text() || '';
        var todayYmd = localTodayYmd(0);
        var d7Ymd = localTodayYmd(7);
        var d15Ymd = localTodayYmd(15);
        var d30Ymd = localTodayYmd(30);

        return Swal.fire({
            html:
                '<div class="inactive-modal-hdr">' +
                    '<div class="inactive-modal-icon"><i class="bi bi-calendar-x-fill"></i></div>' +
                    '<div class="text-start overflow-hidden">' +
                        '<div class="fw-bold text-slate-900" style="font-size:14px;line-height:1.2;">' + escHtml(title) + '</div>' +
                        '<div class="text-slate-500 text-truncate" style="font-size:11px;">' +
                            (custName ? (escHtml(custName) + (custUser && custUser !== '-' ? ' &bull; <code>' + escHtml(custUser) + '</code>' : '')) : escHtml(subtitle)) +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="inactive-modal-body">' +
                    (opts.showEffects !== false ? (
                        '<div class="inactive-effect-strip">' +
                            '<span class="inactive-effect-chip"><i class="bi bi-router text-danger"></i>PPPoE Disabled</span>' +
                            '<span class="inactive-effect-chip"><i class="bi bi-pause-circle text-warning"></i>Billing Paused</span>' +
                            '<span class="inactive-effect-chip"><i class="bi bi-bell text-primary"></i>Effective Move Alert</span>' +
                        '</div>'
                    ) : '') +
                    '<div class="row g-2 mb-2">' +
                        '<div class="col-6">' +
                            '<label for="swalInactiveDateInput" class="form-label fw-semibold mb-1 text-slate-700" style="font-size:11.5px;">Inactive Date <span class="text-danger">*</span></label>' +
                            '<input type="date" id="swalInactiveDateInput" class="form-control form-control-sm shadow-none" style="border-radius:10px;font-size:12.5px;padding:6px 8px;" value="' + escHtml(initialDate) + '" required>' +
                        '</div>' +
                        '<div class="col-6">' +
                            '<label for="swalInactiveEffDateInput" class="form-label fw-semibold mb-1 text-slate-700" style="font-size:11.5px;">Effective Move Date <span class="text-danger">*</span></label>' +
                            '<input type="date" id="swalInactiveEffDateInput" class="form-control form-control-sm shadow-none" style="border-radius:10px;font-size:12.5px;padding:6px 8px;" value="' + escHtml(initialEffDate) + '" required>' +
                        '</div>' +
                    '</div>' +
                    '<div class="d-flex justify-content-between align-items-center pt-1">' +
                        '<span class="text-slate-400" style="font-size:10.5px;">Move alert preset:</span>' +
                        '<div class="d-flex gap-1">' +
                            '<button type="button" class="inactive-quick-btn" data-date="' + todayYmd + '">Today</button>' +
                            '<button type="button" class="inactive-quick-btn" data-date="' + d7Ymd + '">+7d</button>' +
                            '<button type="button" class="inactive-quick-btn" data-date="' + d15Ymd + '">+15d</button>' +
                            '<button type="button" class="inactive-quick-btn" data-date="' + d30Ymd + '">+30d</button>' +
                        '</div>' +
                    '</div>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            customClass: {
                popup: 'inactive-swal-popup',
                confirmButton: 'btn btn-sm btn-danger px-3 fw-semibold rounded-pill shadow-sm',
                cancelButton: 'btn btn-sm btn-light border px-3 fw-medium rounded-pill'
            },
            buttonsStyling: false,
            didOpen: function(popupEl) {
                var $p = $(popupEl);
                var $effInp = $p.find('#swalInactiveEffDateInput');
                function syncQuickBtns() {
                    var v = $effInp.val();
                    $p.find('.inactive-quick-btn').each(function() {
                        $(this).toggleClass('active', $(this).data('date') === v);
                    });
                }
                syncQuickBtns();
                $p.on('click', '.inactive-quick-btn', function() {
                    $effInp.val($(this).data('date')).trigger('change');
                });
                $effInp.on('change input', syncQuickBtns);
            },
            preConfirm: function() {
                var dt = $('#swalInactiveDateInput').val();
                var effDt = $('#swalInactiveEffDateInput').val();
                if (!dt) {
                    Swal.showValidationMessage('Please select Inactive Date.');
                    return false;
                }
                if (!effDt) {
                    Swal.showValidationMessage('Please select Effective Move Date.');
                    return false;
                }
                return { inactive_date: dt, inactive_effective_date: effDt };
            }
        });
    }

    function escHtml(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtShortDate(ymd) {
        if (!ymd) return '';
        var parts = String(ymd).split('-');
        if (parts.length !== 3) return ymd;
        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        var m = parseInt(parts[1], 10) - 1;
        return parts[2] + ' ' + (months[m] || parts[1]);
    }

    function syncLedgerUI(statusVal, inactiveDate, effectiveDate, onuSn, isStoreOnu) {
        var isAct = String(statusVal || 'Active').toLowerCase() === 'active';
        var $pill = $('#inactiveDatePill');
        var $moveBtn = $('#btnLedgerMoveDisconnected');
        if (isAct) {
            if ($pill.length) $pill.addClass('d-none').data('inactive-date', '').data('effective-date', '');
            if ($moveBtn.length) $moveBtn.addClass('d-none');
        } else {
            if ($pill.length) {
                $pill.removeClass('d-none')
                    .data('inactive-date', inactiveDate || '')
                    .data('effective-date', effectiveDate || '');
                var setFmt = fmtShortDate(inactiveDate) || 'Not Set';
                var effFmt = fmtShortDate(effectiveDate);
                var labelText = effFmt ? (setFmt + ' → ' + effFmt) : setFmt;
                $('#inactiveDateValueDisplay').text(labelText);
                $pill.attr('title', 'Inactive: ' + (inactiveDate || '-') + (effectiveDate ? ' | Move Alert: ' + effectiveDate : '') + ' (Click to edit)');
            }
            if ($moveBtn.length) {
                $moveBtn.removeClass('d-none')
                    .data('inactive-date', inactiveDate || '')
                    .data('effective-date', effectiveDate || '');
                if (onuSn !== undefined) $moveBtn.data('onu-sn', onuSn || '');
                if (isStoreOnu !== undefined) $moveBtn.data('is-store-onu', isStoreOnu ? '1' : '0');
            }
        }
    }

    function submitStatusToggle(customerId, newStatus, inactiveDate, effectiveDate, ajaxBase, getTable, onFail) {
        var $switch = $('#ledgerCustomerStatusSwitch');
        var $badge = $('#ledgerCustomerStatusBadge');
        $switch.prop('disabled', true);

        $.ajax({
            url: (ajaxBase || '') + 'ajax/toggle_customer_status.php',
            type: 'POST',
            data: {
                id: customerId,
                status: newStatus,
                inactive_date: inactiveDate || '',
                inactive_effective_date: effectiveDate || ''
            },
            dataType: 'json',
            success: function(response) {
                $switch.prop('disabled', false);
                if (response && response.status === 'success') {
                    if (typeof showToast === 'function') showToast('success', response.message);
                    if (newStatus === 'Active') {
                        $switch.prop('checked', true);
                        $badge.text('Active').removeClass('bg-secondary bg-danger').addClass('bg-success');
                        $('#btnOpenCustomBillModal').prop('disabled', false).removeClass('opacity-50').attr('title', 'Generate Custom Bill');
                    } else {
                        $switch.prop('checked', false);
                        $badge.text('Inactive').removeClass('bg-success').addClass('bg-secondary');
                        $('#btnOpenCustomBillModal').prop('disabled', true).addClass('opacity-50').attr('title', 'Cannot generate bills for Inactive customer (Restricted)');
                        $('#ledgerMikrotikSwitch').prop('checked', false);
                    }
                    syncLedgerUI(newStatus, response.inactive_date || inactiveDate || '', response.inactive_effective_date || effectiveDate || '');

                    var tbl = typeof getTable === 'function' ? getTable() : null;
                    if (tbl && tbl.ajax && tbl.ajax.url()) {
                        tbl.ajax.reload(null, false);
                    }
                    if (typeof window.refreshHeaderInactiveAlerts === 'function') {
                        window.refreshHeaderInactiveAlerts();
                    }
                } else {
                    if (typeof showToast === 'function') showToast('error', (response && response.message) || 'Failed to update status.');
                    if (typeof onFail === 'function') onFail();
                }
            },
            error: function() {
                $switch.prop('disabled', false);
                if (typeof showToast === 'function') showToast('error', 'Network error while updating customer status.');
                if (typeof onFail === 'function') onFail();
            }
        });
    }

    function bindStatusAndDateControls(opts) {
        var ajaxBase = (opts && opts.ajaxBase) || '';
        var getTable = (opts && opts.getTable) || function() { return null; };

        $('#ledgerCustomerStatusSwitch').off('change.billsoftInactive').on('change.billsoftInactive', function() {
            var customerId = $('#ledgerCustomerId').val();
            var isChecked = $(this).is(':checked');
            var newStatus = isChecked ? 'Active' : 'Inactive';
            var $switch = $(this);

            if (newStatus === 'Active') {
                submitStatusToggle(customerId, 'Active', '', '', ajaxBase, getTable, function() {
                    $switch.prop('checked', false);
                });
                return;
            }

            openInactiveDateModal({
                title: 'Set Customer Inactive',
                confirmText: '<i class="bi bi-check2-circle me-1"></i>Confirm Inactive',
                initialDate: localTodayYmd(0),
                initialEffectiveDate: localTodayYmd(0),
                showEffects: true
            }).then(function(result) {
                if (!result.isConfirmed || !result.value) {
                    $switch.prop('checked', true);
                    return;
                }
                submitStatusToggle(customerId, 'Inactive', result.value.inactive_date, result.value.inactive_effective_date, ajaxBase, getTable, function() {
                    $switch.prop('checked', true);
                });
            });
        });

        $('#inactiveDatePill').off('click.billsoftInactive').on('click.billsoftInactive', function() {
            var customerId = $('#ledgerCustomerId').val();
            var curDt = $(this).data('inactive-date') || localTodayYmd(0);
            var curEffDt = $(this).data('effective-date') || curDt;
            openInactiveDateModal({
                title: 'Update Inactive Schedule',
                confirmText: '<i class="bi bi-save me-1"></i>Save Dates',
                initialDate: curDt,
                initialEffectiveDate: curEffDt,
                showEffects: false
            }).then(function(result) {
                if (!result.isConfirmed || !result.value) return;
                submitStatusToggle(customerId, 'Inactive', result.value.inactive_date, result.value.inactive_effective_date, ajaxBase, getTable);
            });
        });
    }

    function bindMoveToDisconnected(opts) {
        var ajaxBase = (opts && opts.ajaxBase) || '';
        var getTable = (opts && opts.getTable) || function() { return null; };

        $(document).off('click.billsoftMoveDisc', '.move-disconnected-customer, #btnLedgerMoveDisconnected')
            .on('click.billsoftMoveDisc', '.move-disconnected-customer, #btnLedgerMoveDisconnected', function() {
                var $btn = $(this);
                var customerId, custName, custUser, inactiveDt, effDt, onuSn, isStoreOnu;

                if ($btn.attr('id') === 'btnLedgerMoveDisconnected') {
                    customerId = $('#ledgerCustomerId').val();
                    custName = $('#ledgerCustName').text() || $('#ledgerClientName').text() || '';
                    custUser = $('#ledgerCustUsername').text() || '';
                    inactiveDt = $('#inactiveDatePill').data('inactive-date') || '';
                    effDt = $('#inactiveDatePill').data('effective-date') || '';
                    onuSn = $btn.data('onu-sn') || '';
                    isStoreOnu = String($btn.data('is-store-onu') || '0') === '1';
                } else {
                    customerId = $btn.data('id');
                    custName = $btn.data('name') || '';
                    custUser = $btn.data('username') || '';
                    inactiveDt = $btn.data('inactive-date') || '';
                    effDt = $btn.data('effective-date') || '';
                    onuSn = $btn.data('onu-sn') || '';
                    isStoreOnu = String($btn.data('is-store-onu') || '0') === '1';
                }

                if (!customerId) return;

                var onuChipText = 'No Store ONU';
                if (isStoreOnu && onuSn) {
                    onuChipText = 'Store ONU: ' + onuSn + ' (Return after move)';
                } else if (onuSn) {
                    onuChipText = 'Customer Own ONU (' + onuSn + ')';
                }

                Swal.fire({
                    html:
                        '<div class="inactive-modal-hdr">' +
                            '<div class="inactive-modal-icon" style="background:linear-gradient(135deg,#dc2626 0%,#ea580c 100%);"><i class="bi bi-person-dash-fill"></i></div>' +
                            '<div class="text-start overflow-hidden flex-grow-1">' +
                                '<div class="d-flex align-items-center justify-content-between gap-2">' +
                                    '<span class="fw-bold text-slate-900" style="font-size:14px;line-height:1.2;">Move to Disconnected</span>' +
                                    '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill" style="font-size:9.5px;">Owner Action</span>' +
                                '</div>' +
                                '<div class="text-slate-500 text-truncate" style="font-size:11px;">' +
                                    escHtml(custName) + (custUser && custUser !== '-' ? ' &bull; <code>' + escHtml(custUser) + '</code>' : '') +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="inactive-modal-body">' +
                            '<div class="inactive-effect-strip">' +
                                (inactiveDt ? '<span class="inactive-effect-chip"><i class="bi bi-calendar-check text-secondary"></i>Set: ' + escHtml(inactiveDt) + '</span>' : '') +
                                (effDt ? '<span class="inactive-effect-chip"><i class="bi bi-bell-fill text-danger"></i>Move: ' + escHtml(effDt) + '</span>' : '') +
                                '<span class="inactive-effect-chip"><i class="bi bi-hdd-network text-info"></i>' + escHtml(onuChipText) + '</span>' +
                            '</div>' +
                            '<div class="alert alert-light border border-slate-200 py-2 px-2 mb-2 text-slate-600" style="font-size:11px;border-radius:10px;">' +
                                '<i class="bi bi-info-circle text-primary me-1"></i>ONU Return &amp; Fiber Return can be completed after moving in <strong>Disconnected Customers</strong>.' +
                            '</div>' +
                            '<label for="swalDisconnectNote" class="form-label fw-semibold mb-1 text-slate-700" style="font-size:11.5px;">Disconnect Note <span class="text-slate-400 fw-normal">(Optional)</span></label>' +
                            '<input type="text" id="swalDisconnectNote" class="form-control form-control-sm shadow-none mb-2" style="border-radius:10px;font-size:12.5px;padding:7px 10px;" placeholder="e.g. Shifted home, permanent disconnect...">' +
                            '<div class="disconnect-switch-box d-flex align-items-center justify-content-between gap-2">' +
                                '<label for="swalRemoveMikrotik" class="mb-0 text-slate-700 cursor-pointer" style="font-size:11.5px;line-height:1.25;">' +
                                    '<span class="fw-semibold d-block">Remove MikroTik PPPoE Secret</span>' +
                                    '<span class="text-slate-400" style="font-size:10px;">Leave off to keep secret disabled on router</span>' +
                                '</label>' +
                                '<div class="form-check form-switch m-0 flex-shrink-0">' +
                                    '<input class="form-check-input shadow-none" type="checkbox" role="switch" id="swalRemoveMikrotik" style="cursor:pointer;">' +
                                '</div>' +
                            '</div>' +
                        '</div>',
                    showCancelButton: true,
                    confirmButtonText: '<i class="bi bi-box-arrow-right me-1"></i>Move Customer',
                    cancelButtonText: 'Cancel',
                    reverseButtons: true,
                    customClass: {
                        popup: 'inactive-swal-popup',
                        confirmButton: 'btn btn-sm btn-danger px-3 fw-semibold rounded-pill shadow-sm',
                        cancelButton: 'btn btn-sm btn-light border px-3 fw-medium rounded-pill'
                    },
                    buttonsStyling: false,
                    preConfirm: function() {
                        return {
                            noteVal: $('#swalDisconnectNote').val() || '',
                            removeMk: $('#swalRemoveMikrotik').is(':checked') ? '1' : '0'
                        };
                    }
                }).then(function(res) {
                    if (!res.isConfirmed || !res.value) return;

                    Swal.fire({
                        title: 'Moving Customer...',
                        text: 'Archiving customer to Disconnected table.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: function() { Swal.showLoading(); }
                    });

                    $.ajax({
                        url: ajaxBase + 'ajax/move_to_disconnected.php',
                        type: 'POST',
                        data: {
                            customer_id: customerId,
                            disconnect_note: res.value.noteVal,
                            remove_mikrotik: res.value.removeMk
                        },
                        dataType: 'json',
                        success: function(r) {
                            Swal.close();
                            if (r && r.status === 'success') {
                                if (typeof showToast === 'function') showToast('success', r.message);
                                if ($('#ledgerModal').is(':visible')) $('#ledgerModal').modal('hide');
                                if (typeof window.refreshHeaderInactiveAlerts === 'function') {
                                    window.refreshHeaderInactiveAlerts();
                                }
                                setTimeout(function() { location.reload(); }, 700);
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Action Failed',
                                    text: (r && r.message) || 'Could not move customer.',
                                    customClass: { confirmButton: 'btn btn-sm btn-primary px-3' },
                                    buttonsStyling: false
                                });
                            }
                        },
                        error: function(xhr) {
                            Swal.close();
                            var errMsg = (xhr.responseJSON && xhr.responseJSON.message) || 'Network or permission error.';
                            Swal.fire({ icon: 'error', title: 'Error', text: errMsg });
                        }
                    });
                });
            });
    }

    return {
        syncLedgerUI: syncLedgerUI,
        bindStatusAndDateControls: bindStatusAndDateControls,
        bindMoveToDisconnected: bindMoveToDisconnected
    };
})();

window.BillsoftPromisePicker = (function() {
    function parsePromiseDate(str) {
        if (!str) return null;
        var s = String(str).trim();
        if (!s || s === '0000-00-00' || s === '0000-00-00 00:00:00') return null;
        if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
            s += ' 23:59:59';
        }
        var m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](\d{2}):(\d{2})(?::(\d{2}))?)?$/);
        if (!m) {
            var dFallback = new Date(s.replace(' ', 'T'));
            return isNaN(dFallback.getTime()) ? null : dFallback;
        }
        return new Date(
            parseInt(m[1], 10),
            parseInt(m[2], 10) - 1,
            parseInt(m[3], 10),
            parseInt(m[4] || '23', 10),
            parseInt(m[5] || '59', 10),
            parseInt(m[6] || '59', 10)
        );
    }

    function formatDisplay(str) {
        var d = parsePromiseDate(str);
        if (!d) return '';
        var datePart = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        var timePart = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
        return datePart + ', ' + timePart;
    }

    function toServerFormat(d) {
        if (!(d instanceof Date) || isNaN(d.getTime())) return '';
        var pad = function(n) { return n < 10 ? '0' + n : '' + n; };
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':00';
    }

    function isExpired(str) {
        var d = parsePromiseDate(str);
        return !!(d && d.getTime() <= Date.now());
    }

    function init(opts) {
        opts = opts || {};
        var ajaxUrl = opts.ajaxUrl || 'ajax/set_promise_date.php';
        var readOnly = !!opts.readOnly;
        var emptyText = opts.emptyText || (readOnly ? 'Not Set' : 'Click to set');
        var currentSaved = '';
        var confirmedAction = false;
        var userInteracted = false;

        function updatePill(dateStr) {
            currentSaved = dateStr ? String(dateStr).trim() : '';
            var $pill = $('#promiseDatePill');
            var $val = $('#pdValueDisplay');
            var $clear = $('#ledgerPromiseDateClearBtn');
            $pill.removeClass('has-date is-expired');

            var d = parsePromiseDate(currentSaved);
            if (d) {
                var expired = (d.getTime() <= Date.now());
                var labelText = formatDisplay(currentSaved);
                $val.text(expired ? ('Expired: ' + labelText) : labelText);
                $pill.addClass(expired ? 'is-expired' : 'has-date');
                $pill.find('.pd-icon i')
                    .removeClass('bi-calendar-event bi-calendar-check bi-clock-history')
                    .addClass(expired ? 'bi-clock-history' : 'bi-calendar-check');
                if (!readOnly && $clear.length) $clear.show();
            } else {
                $val.text(emptyText);
                $pill.find('.pd-icon i')
                    .removeClass('bi-calendar-check bi-clock-history')
                    .addClass('bi-calendar-event');
                if ($clear.length) $clear.hide();
            }
        }

        function setFromServer(dateStr) {
            updatePill(dateStr);
            if (window._promisePicker) {
                var d = parsePromiseDate(dateStr);
                window._promisePicker.setDate(d || null, false);
            }
        }

        function saveDeadline(selectedDate) {
            if (!selectedDate || !(selectedDate instanceof Date) || isNaN(selectedDate.getTime())) return;
            if (selectedDate.getTime() <= Date.now()) {
                if (typeof showToast === 'function') showToast('error', 'Please select a future date and time.');
                setFromServer(currentSaved);
                return;
            }
            var serverStr = toServerFormat(selectedDate);
            if (serverStr === currentSaved) return;
            var customerId = $('#ledgerCustomerId').val();
            if (!customerId) return;

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: { id: customerId, action: 'set', date: serverStr },
                dataType: 'json',
                success: function(res) {
                    if (res && res.status === 'success') {
                        if (typeof showToast === 'function') showToast('success', res.message);
                        setFromServer(res.promise_date || serverStr);
                    } else {
                        if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to set promise deadline.');
                        setFromServer(currentSaved);
                    }
                },
                error: function() {
                    if (typeof showToast === 'function') showToast('error', 'Network error.');
                    setFromServer(currentSaved);
                }
            });
        }

        if (!readOnly && typeof flatpickr === 'function' && $('#ledgerPromiseDateInput').length) {
            var startToday = new Date();
            startToday.setHours(0, 0, 0, 0);
            var modalContainer = document.getElementById('ledgerModal');
            var pillEl = document.getElementById('promiseDatePill');

            function updateLivePreview(instance, dateObj) {
                if (!instance || !instance.calendarContainer) return;
                var $preview = $(instance.calendarContainer).find('.fp-promise-preview');
                if (!$preview.length) return;
                var d = dateObj || (instance.selectedDates && instance.selectedDates[0]) || null;
                if (d && !isNaN(d.getTime())) {
                    var dp = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
                    var tp = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
                    $preview.html('<i class="bi bi-alarm me-1"></i>' + dp + ' &bull; ' + tp);
                } else {
                    $preview.html('<i class="bi bi-alarm me-1"></i>Select date &amp; time');
                }
            }

            function positionCalendarUnderPill(instance) {
                if (!instance || !instance.calendarContainer) return;
                var pill = document.getElementById('promiseDatePill');
                if (!pill) return;
                var cal = instance.calendarContainer;
                var rect = pill.getBoundingClientRect();
                var vw = window.innerWidth || document.documentElement.clientWidth || 1200;
                var vh = window.innerHeight || document.documentElement.clientHeight || 800;

                cal.style.position = 'fixed';
                cal.style.right = 'auto';
                cal.style.bottom = 'auto';
                cal.style.margin = '0';

                var calW = cal.offsetWidth || 318;
                var calH = cal.offsetHeight || 430;

                var left = rect.left + (rect.width / 2) - (calW * 0.72);
                if (left + calW > vw - 12) left = vw - calW - 12;
                if (left < 12) left = 12;

                var top = rect.bottom + 10;
                if (top + calH > vh - 10) {
                    top = Math.max(10, vh - calH - 10);
                }

                cal.style.left = Math.round(left) + 'px';
                cal.style.top = Math.round(top) + 'px';

                var pillCenterX = rect.left + (rect.width / 2);
                var arrowLeft = Math.max(22, Math.min(calW - 22, Math.round(pillCenterX - left)));
                cal.style.setProperty('--fp-arrow-left', arrowLeft + 'px');
            }

            window._promisePicker = flatpickr('#ledgerPromiseDateInput', {
                enableTime: true,
                time_24hr: false,
                minuteIncrement: 5,
                defaultHour: 23,
                defaultMinute: 55,
                minDate: startToday,
                disableMobile: true,
                dateFormat: 'Y-m-d H:i',
                appendTo: modalContainer || document.body,
                positionElement: pillEl || undefined,
                position: 'below right',
                onReady: function(selectedDates, dateStr, instance) {
                    var cal = instance.calendarContainer;
                    if (!cal) return;
                    cal.classList.add('promise-fp-calendar');

                    if (!$(cal).find('.fp-promise-hdr').length) {
                        var $hdr = $(
                            '<div class="fp-promise-hdr">' +
                                '<div class="d-flex align-items-center justify-content-between gap-2">' +
                                    '<div class="d-flex align-items-center gap-2">' +
                                        '<span class="fp-hdr-ico"><i class="bi bi-calendar2-check-fill"></i></span>' +
                                        '<div>' +
                                            '<div class="fp-hdr-title">Promise Deadline</div>' +
                                            '<div class="fp-hdr-sub">Auto-expires router if unpaid at time</div>' +
                                        '</div>' +
                                    '</div>' +
                                '</div>' +
                                '<div class="fp-promise-preview mt-2"><i class="bi bi-alarm me-1"></i>Select date &amp; time</div>' +
                            '</div>'
                        );
                        $(cal).prepend($hdr);
                    }

                    if (!$(cal).find('.fp-promise-presets').length) {
                        var $presets = $(
                            '<div class="fp-promise-presets">' +
                                '<button type="button" class="fp-preset-chip" data-preset="plus2h">+2 Hrs</button>' +
                                '<button type="button" class="fp-preset-chip" data-preset="today8pm">Today 8 PM</button>' +
                                '<button type="button" class="fp-preset-chip" data-preset="todayEnd">Tonight 11:55 PM</button>' +
                                '<button type="button" class="fp-preset-chip" data-preset="tom6pm">Tomorrow 6 PM</button>' +
                            '</div>'
                        );
                        $presets.on('click', '.fp-preset-chip', function(e) {
                            e.preventDefault();
                            e.stopPropagation();
                            var kind = $(this).data('preset');
                            var now = new Date();
                            var target = new Date();
                            if (kind === 'plus2h') {
                                target = new Date(now.getTime() + 2 * 3600000);
                            } else if (kind === 'today8pm') {
                                target.setHours(20, 0, 0, 0);
                                if (target.getTime() <= now.getTime()) target.setDate(target.getDate() + 1);
                            } else if (kind === 'todayEnd') {
                                target.setHours(23, 55, 0, 0);
                                if (target.getTime() <= now.getTime()) target.setDate(target.getDate() + 1);
                            } else if (kind === 'tom6pm') {
                                target.setDate(target.getDate() + 1);
                                target.setHours(18, 0, 0, 0);
                            }
                            userInteracted = true;
                            $presets.find('.fp-preset-chip').removeClass('active');
                            $(this).addClass('active');
                            instance.setDate(target, true);
                            updateLivePreview(instance, target);
                        });
                        var $timeWrap = $(cal).find('.flatpickr-time');
                        if ($timeWrap.length) {
                            $timeWrap.before($presets);
                        } else {
                            $(cal).append($presets);
                        }
                    }

                    if (!$(cal).find('.flatpickr-promise-footer').length) {
                        var $footer = $('<div class="flatpickr-promise-footer"></div>');
                        var $cancelBtn = $('<button type="button" class="btn fp-promise-cancel">Cancel</button>');
                        var $applyBtn = $('<button type="button" class="btn fp-promise-apply"><i class="bi bi-check2-circle me-1"></i>Apply Deadline</button>');
                        $cancelBtn.on('click', function(e) {
                            e.stopPropagation();
                            confirmedAction = 'cancel';
                            instance.close();
                        });
                        $applyBtn.on('click', function(e) {
                            e.stopPropagation();
                            confirmedAction = 'apply';
                            instance.close();
                        });
                        $footer.append($cancelBtn, $applyBtn);
                        cal.appendChild($footer[0]);
                    }
                },
                onOpen: function(selectedDates, dateStr, instance) {
                    confirmedAction = false;
                    userInteracted = false;
                    $(instance.calendarContainer).find('.fp-preset-chip').removeClass('active');
                    var cur = parsePromiseDate(currentSaved);
                    if (!cur) {
                        var def = new Date();
                        def.setHours(23, 55, 0, 0);
                        if (def.getTime() <= Date.now()) {
                            def = new Date(Date.now() + 3600000);
                        }
                        instance.setDate(def, false);
                        updateLivePreview(instance, def);
                    } else {
                        updateLivePreview(instance, cur);
                    }
                    positionCalendarUnderPill(instance);
                    if (typeof requestAnimationFrame === 'function') {
                        requestAnimationFrame(function() { positionCalendarUnderPill(instance); });
                    }
                    $(window).off('resize.billsoftPromisePos').on('resize.billsoftPromisePos', function() {
                        positionCalendarUnderPill(instance);
                    });
                    if (modalContainer) {
                        $(modalContainer).off('scroll.billsoftPromisePos').on('scroll.billsoftPromisePos', function() {
                            positionCalendarUnderPill(instance);
                        });
                    }
                },
                onChange: function(selectedDates, dateStr, instance) {
                    userInteracted = true;
                    updateLivePreview(instance, selectedDates && selectedDates[0]);
                },
                onClose: function(selectedDates) {
                    $(window).off('resize.billsoftPromisePos');
                    if (modalContainer) $(modalContainer).off('scroll.billsoftPromisePos');

                    if (confirmedAction === 'cancel') {
                        setFromServer(currentSaved);
                        confirmedAction = false;
                        userInteracted = false;
                        return;
                    }
                    var shouldSave = (confirmedAction === 'apply') || userInteracted;
                    confirmedAction = false;
                    userInteracted = false;
                    if (shouldSave && selectedDates && selectedDates.length > 0) {
                        saveDeadline(selectedDates[0]);
                    }
                }
            });

            $(document).off('click.billsoftPromise', '#promiseDatePill').on('click.billsoftPromise', '#promiseDatePill', function(e) {
                if ($(e.target).closest('#ledgerPromiseDateClearBtn').length) return;
                if (window._promisePicker) window._promisePicker.open();
            });

            $(document).off('click.billsoftPromise', '#ledgerPromiseDateClearBtn').on('click.billsoftPromise', '#ledgerPromiseDateClearBtn', function(e) {
                e.stopPropagation();
                var customerId = $('#ledgerCustomerId').val();
                if (!customerId) return;
                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: { id: customerId, action: 'clear' },
                    dataType: 'json',
                    success: function(res) {
                        if (res && res.status === 'success') {
                            if (typeof showToast === 'function') showToast('success', res.message);
                            setFromServer('');
                        } else {
                            if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to clear promise deadline.');
                        }
                    },
                    error: function() {
                        if (typeof showToast === 'function') showToast('error', 'Network error.');
                    }
                });
            });
        }

        return {
            updatePill: updatePill,
            setFromServer: setFromServer,
            formatDisplay: formatDisplay,
            isExpired: isExpired
        };
    }

    return {
        init: init,
        parsePromiseDate: parsePromiseDate,
        formatDisplay: formatDisplay,
        isExpired: isExpired
    };
})();

// Shared Preview + Execute + Result Modal for "Portal to Router" across all customer.php pages
(function() {
    function escStr(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ensureSyncModal() {
        if ($('#portalToRouterModal').length) return;
        var modalHtml = ''
            + '<div class="modal fade" id="portalToRouterModal" tabindex="-1" aria-hidden="true">'
            + '  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">'
            + '    <div class="modal-content border-0 shadow-lg rounded-4">'
            + '      <div class="modal-header border-bottom border-slate-100 py-3 px-4">'
            + '        <div class="d-flex align-items-center gap-2">'
            + '          <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center" style="width:34px;height:34px;"><i class="bi bi-cloud-upload-fill"></i></div>'
            + '          <div>'
            + '            <h6 class="modal-title fw-bold text-slate-800 mb-0" id="ptrModalTitle">Portal to Router Sync</h6>'
            + '            <small class="text-slate-500" id="ptrModalSubtitle" style="font-size:11px;">Preview missing PPPoE users before creating on MikroTik</small>'
            + '          </div>'
            + '        </div>'
            + '        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>'
            + '      </div>'
            + '      <div class="modal-body p-3 px-4" id="ptrModalBody"></div>'
            + '      <div class="modal-footer border-top border-slate-100 py-2.5 px-4" id="ptrModalFooter"></div>'
            + '    </div>'
            + '  </div>'
            + '</div>';
        $('body').append(modalHtml);
    }

    var ptrState = {
        ajaxUrl: 'ajax/sync_portal_to_router.php',
        missingUsers: [],
        selectedIds: new Set(),
        resultItems: []
    };

    function renderPreviewView(res) {
        ptrState.missingUsers = res.missing_users || [];
        ptrState.selectedIds = new Set(ptrState.missingUsers.map(function(u) { return u.id; }));

        var routerNames = [];
        ptrState.missingUsers.forEach(function(u) {
            if (u.router_name && routerNames.indexOf(u.router_name) === -1) routerNames.push(u.router_name);
        });

        $('#ptrModalTitle').text('Preview: Missing PPPoE Users on Router');
        $('#ptrModalSubtitle').text('Review customers that will be created on MikroTik');

        var warnBanner = '';
        if (res.failed_routers && res.failed_routers.length > 0) {
            warnBanner = '<div class="alert alert-warning py-2 px-3 mb-2" style="font-size:11.5px;"><i class="bi bi-exclamation-triangle me-1"></i>Unreachable router(s) skipped: <strong>' + escStr(res.failed_routers.join(', ')) + '</strong></div>';
        }

        if (ptrState.missingUsers.length === 0) {
            $('#ptrModalBody').html(
                warnBanner +
                '<div class="text-center py-4">'
                + '<i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>'
                + '<h6 class="fw-bold text-slate-800 mb-1">All Portal Users Exist on Router</h6>'
                + '<p class="text-slate-500 mb-0" style="font-size:12.5px;">Checked <strong>' + (res.already_on_router || 0) + '</strong> customer(s) across <strong>' + (res.connected_routers || 0) + '</strong> connected router(s).</p>'
                + '</div>'
            );
            $('#ptrModalFooter').html('<button type="button" class="btn btn-sm btn-secondary px-4 rounded-3" data-bs-dismiss="modal">Close</button>');
            return;
        }

        var routerOpts = '<option value="">All Routers</option>' + routerNames.map(function(rn) {
            return '<option value="' + escStr(rn) + '">' + escStr(rn) + '</option>';
        }).join('');

        var bodyHtml = warnBanner
            + '<div class="row g-2 mb-2">'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-warning bg-opacity-10 border-warning border-opacity-25"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Will Be Added</div><div class="fw-bold text-warning-emphasis fs-5" id="ptrMissingTotal">' + ptrState.missingUsers.length + '</div></div></div>'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-info bg-opacity-10 border-info border-opacity-25"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Already on Router</div><div class="fw-bold text-info-emphasis fs-5">' + (res.already_on_router || 0) + '</div></div></div>'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-light border-slate-200"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Selected to Create</div><div class="fw-bold text-success fs-5" id="ptrSelectedCount">' + ptrState.selectedIds.size + '</div></div></div>'
            + '</div>'
            + '<div class="d-flex flex-wrap gap-2 mb-2 align-items-center">'
            + '  <input type="text" id="ptrPreviewSearch" class="form-control form-control-sm shadow-none border-slate-200 flex-grow-1" style="max-width:280px;" placeholder="Search username, name, phone...">'
            + '  <select id="ptrPreviewRouterFilter" class="form-select form-select-sm shadow-none border-slate-200" style="width:auto;">' + routerOpts + '</select>'
            + '</div>'
            + '<div class="table-responsive border rounded-3" style="max-height:320px;overflow-y:auto;">'
            + '  <table class="table table-sm table-hover align-middle mb-0" style="font-size:12px;">'
            + '    <thead class="table-light sticky-top"><tr>'
            + '      <th style="width:34px;padding-left:10px;"><input type="checkbox" class="form-check-input shadow-none" id="ptrSelectAllChk" checked></th>'
            + '      <th>#</th><th>Username</th><th>Customer Name</th><th>Router</th><th>Profile</th><th>Router State</th>'
            + '    </tr></thead>'
            + '    <tbody id="ptrPreviewTbody"></tbody>'
            + '  </table>'
            + '</div>';

        $('#ptrModalBody').html(bodyHtml);
        $('#ptrModalFooter').html(
            '<button type="button" class="btn btn-sm btn-light border px-3 rounded-3" data-bs-dismiss="modal">Cancel</button>'
            + '<button type="button" id="ptrExecuteCreateBtn" class="btn btn-sm btn-success fw-semibold px-4 rounded-3"><i class="bi bi-plus-circle me-1"></i>Create <span id="ptrExecBtnCount">' + ptrState.selectedIds.size + '</span> User(s) on MikroTik</button>'
        );

        renderPreviewRows();
    }

    function getFilteredPreviewRows() {
        var q = $.trim($('#ptrPreviewSearch').val() || '').toLowerCase();
        var rf = $('#ptrPreviewRouterFilter').val() || '';
        return ptrState.missingUsers.filter(function(u) {
            if (rf && u.router_name !== rf) return false;
            if (!q) return true;
            return (u.username || '').toLowerCase().indexOf(q) !== -1
                || (u.name || '').toLowerCase().indexOf(q) !== -1
                || (u.phone || '').toLowerCase().indexOf(q) !== -1
                || (u.router_name || '').toLowerCase().indexOf(q) !== -1;
        });
    }

    function renderPreviewRows() {
        var rows = getFilteredPreviewRows();
        var html = rows.map(function(u, idx) {
            var checked = ptrState.selectedIds.has(u.id) ? 'checked' : '';
            var stBadge = u.disabled
                ? '<span class="badge bg-danger bg-opacity-10 text-danger" style="font-size:10px;">Disabled</span>'
                : '<span class="badge bg-success bg-opacity-10 text-success" style="font-size:10px;">Enabled</span>';
            return '<tr>'
                + '<td style="padding-left:10px;"><input type="checkbox" class="form-check-input shadow-none ptr-row-chk" value="' + u.id + '" ' + checked + '></td>'
                + '<td class="text-slate-400">' + (idx + 1) + '</td>'
                + '<td class="fw-bold text-slate-800 font-monospace">' + escStr(u.username) + '</td>'
                + '<td>' + escStr(u.name) + '</td>'
                + '<td><span class="badge bg-light text-dark border">' + escStr(u.router_name) + '</span></td>'
                + '<td>' + escStr(u.profile) + '</td>'
                + '<td>' + stBadge + '</td>'
                + '</tr>';
        }).join('');
        $('#ptrPreviewTbody').html(html || '<tr><td colspan="7" class="text-center text-muted py-3">No matching rows</td></tr>');
        var allMatch = rows.length > 0 && rows.every(function(u) { return ptrState.selectedIds.has(u.id); });
        $('#ptrSelectAllChk').prop('checked', allMatch);
        syncPtrCount();
    }

    function syncPtrCount() {
        var cnt = ptrState.selectedIds.size;
        $('#ptrSelectedCount, #ptrExecBtnCount').text(cnt);
        $('#ptrExecuteCreateBtn').prop('disabled', cnt === 0);
    }

    function renderResultView(execRes) {
        var created = execRes.created_users || [];
        var failed = execRes.failed_users || [];
        var combined = [];
        created.forEach(function(u) {
            combined.push({ username: u.username, name: u.name, router_name: u.router_name, profile: u.profile, disabled: u.disabled, ok: true, detail: 'Created on MikroTik' });
        });
        failed.forEach(function(u) {
            combined.push({ username: u.username, name: u.name, router_name: u.router_name, profile: '-', disabled: false, ok: false, detail: u.reason || 'Failed' });
        });
        ptrState.resultItems = combined;

        $('#ptrModalTitle').text('Portal to Router Sync Result');
        $('#ptrModalSubtitle').text(execRes.message || 'MikroTik creation report');

        var bodyHtml = ''
            + '<div class="row g-2 mb-3">'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-success bg-opacity-10 border-success border-opacity-25"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Created</div><div class="fw-bold text-success fs-5">' + (execRes.created_count || created.length) + '</div></div></div>'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-info bg-opacity-10 border-info border-opacity-25"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Already Existed</div><div class="fw-bold text-info-emphasis fs-5">' + (execRes.already_on_router || 0) + '</div></div></div>'
            + '  <div class="col-4"><div class="p-2 px-3 rounded-3 border bg-danger bg-opacity-10 border-danger border-opacity-25"><div class="text-slate-500 fw-bold" style="font-size:10px;text-transform:uppercase;">Failed</div><div class="fw-bold text-danger fs-5">' + (execRes.failed_count || failed.length) + '</div></div></div>'
            + '</div>'
            + '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">'
            + '  <div class="btn-group btn-group-sm" role="group">'
            + '    <button type="button" class="btn btn-outline-secondary active ptr-res-filter" data-rf="all">All (' + combined.length + ')</button>'
            + '    <button type="button" class="btn btn-outline-success ptr-res-filter" data-rf="created">Created (' + created.length + ')</button>'
            + '    <button type="button" class="btn btn-outline-danger ptr-res-filter" data-rf="failed">Failed (' + failed.length + ')</button>'
            + '  </div>'
            + '  <input type="text" id="ptrResultSearch" class="form-control form-control-sm shadow-none border-slate-200" style="max-width:220px;" placeholder="Search results...">'
            + '</div>'
            + '<div class="table-responsive border rounded-3" style="max-height:320px;overflow-y:auto;">'
            + '  <table class="table table-sm align-middle mb-0" style="font-size:12px;">'
            + '    <thead class="table-light sticky-top"><tr><th>#</th><th>Username</th><th>Customer Name</th><th>Router</th><th>Result</th></tr></thead>'
            + '    <tbody id="ptrResultTbody"></tbody>'
            + '  </table>'
            + '</div>';

        $('#ptrModalBody').html(bodyHtml);
        $('#ptrModalFooter').html('<button type="button" class="btn btn-sm btn-primary px-4 rounded-3" data-bs-dismiss="modal">Done</button>');
        renderResultRows('all');
    }

    function renderResultRows(filterType) {
        var q = $.trim($('#ptrResultSearch').val() || '').toLowerCase();
        var items = ptrState.resultItems.filter(function(r) {
            if (filterType === 'created' && !r.ok) return false;
            if (filterType === 'failed' && r.ok) return false;
            if (!q) return true;
            return (r.username || '').toLowerCase().indexOf(q) !== -1
                || (r.name || '').toLowerCase().indexOf(q) !== -1
                || (r.router_name || '').toLowerCase().indexOf(q) !== -1
                || (r.detail || '').toLowerCase().indexOf(q) !== -1;
        });

        var html = items.map(function(r, idx) {
            var badge = r.ok
                ? '<span class="badge bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle me-1"></i>Created (' + (r.disabled ? 'Disabled' : 'Enabled') + ')</span>'
                : '<span class="badge bg-danger bg-opacity-10 text-danger"><i class="bi bi-x-circle me-1"></i>' + escStr(r.detail) + '</span>';
            return '<tr>'
                + '<td class="text-slate-400">' + (idx + 1) + '</td>'
                + '<td class="fw-bold text-slate-800 font-monospace">' + escStr(r.username) + '</td>'
                + '<td>' + escStr(r.name) + '</td>'
                + '<td><span class="badge bg-light text-dark border">' + escStr(r.router_name) + '</span></td>'
                + '<td>' + badge + '</td>'
                + '</tr>';
        }).join('');
        $('#ptrResultTbody').html(html || '<tr><td colspan="5" class="text-center text-muted py-3">No matching result records</td></tr>');
    }

    $(document).on('input', '#ptrPreviewSearch', renderPreviewRows);
    $(document).on('change', '#ptrPreviewRouterFilter', renderPreviewRows);
    $(document).on('change', '#ptrSelectAllChk', function() {
        var chk = $(this).is(':checked');
        getFilteredPreviewRows().forEach(function(u) {
            if (chk) ptrState.selectedIds.add(u.id);
            else ptrState.selectedIds.delete(u.id);
        });
        renderPreviewRows();
    });
    $(document).on('change', '.ptr-row-chk', function() {
        var id = parseInt($(this).val(), 10);
        if ($(this).is(':checked')) ptrState.selectedIds.add(id);
        else ptrState.selectedIds.delete(id);
        syncPtrCount();
    });
    $(document).on('click', '.ptr-res-filter', function() {
        $('.ptr-res-filter').removeClass('active');
        $(this).addClass('active');
        renderResultRows($(this).data('rf'));
    });
    $(document).on('input', '#ptrResultSearch', function() {
        var activeRf = $('.ptr-res-filter.active').data('rf') || 'all';
        renderResultRows(activeRf);
    });

    $(document).on('click', '#ptrExecuteCreateBtn', function() {
        var idsArr = Array.from(ptrState.selectedIds);
        if (idsArr.length === 0) return;

        $('#ptrExecuteCreateBtn').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Creating on MikroTik...');
        $('#ptrModalBody').html(
            '<div class="text-center py-5">'
            + '<div class="spinner-border text-success mb-3" role="status"></div>'
            + '<h6 class="fw-bold text-slate-800">Creating ' + idsArr.length + ' PPPoE User(s) on MikroTik...</h6>'
            + '<p class="text-slate-500 mb-0" style="font-size:12px;">Please wait until the router API finishes.</p>'
            + '</div>'
        );

        $.ajax({
            url: ptrState.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            timeout: 180000,
            data: { mode: 'execute', customer_ids: idsArr.join(',') },
            success: function(execRes) {
                if (execRes) {
                    renderResultView(execRes);
                    if ($.fn.DataTable && $.fn.DataTable.isDataTable('#customerTable')) {
                        $('#customerTable').DataTable().ajax.reload(null, false);
                    }
                } else {
                    $('#ptrModalBody').html('<div class="alert alert-danger mb-0">Unexpected server response.</div>');
                    $('#ptrModalFooter').html('<button type="button" class="btn btn-sm btn-secondary px-4" data-bs-dismiss="modal">Close</button>');
                }
            },
            error: function() {
                $('#ptrModalBody').html('<div class="alert alert-danger mb-0">Network error while creating users on MikroTik.</div>');
                $('#ptrModalFooter').html('<button type="button" class="btn btn-sm btn-secondary px-4" data-bs-dismiss="modal">Close</button>');
            }
        });
    });

    $(document).on('click', '#syncPortalToRouterBtn', function() {
        var $btn = $(this);
        var $icon = $btn.find('#syncPortalRouterIcon');
        var $text = $btn.find('#syncPortalRouterText');
        ptrState.ajaxUrl = $btn.data('ajax-url') || 'ajax/sync_portal_to_router.php';

        function resetBtn() {
            $btn.prop('disabled', false);
            $icon.removeClass('spinner-border spinner-border-sm').addClass('bi-cloud-upload');
            $text.text('Portal to Router');
        }

        $btn.prop('disabled', true);
        $icon.removeClass('bi-cloud-upload').addClass('spinner-border spinner-border-sm');
        $text.text('Checking...');

        $.ajax({
            url: ptrState.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: { mode: 'preview' },
            success: function(res) {
                resetBtn();
                if (!res || res.status !== 'success') {
                    if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to check router users.');
                    else alert((res && res.message) || 'Failed to check router users.');
                    return;
                }
                ensureSyncModal();
                renderPreviewView(res);
                $('#portalToRouterModal').modal('show');
            },
            error: function() {
                resetBtn();
                if (typeof showToast === 'function') showToast('error', 'Network error while checking router.');
                else alert('Network error while checking router.');
            }
        });
    });
})();

/**
 * Shared Edit Customer Modal AJAX Sync Helper
 * Updates #editCustomerModal fields & #customerTable in-place without page reload.
 */
window.billsoftPopulateEditModal = function(data) {
    if (!data) return;
    $('#edit_customer_id').val(data.id);
    $('#edit_name').val(data.name || '');
    $('#edit_phone').val(data.phone || '');
    $('#edit_email').val(data.email || '');
    $('#edit_onu').val(data.onu_sn || '');

    if ($('#activeAssignmentAlert').length) {
        if (data.pending_onu_change) {
            $('#activeAssignmentText').text('Assigned to ' + data.pending_onu_change.technician_name + ' (Pending)');
            $('#activeAssignmentAlert').removeClass('d-none');
            $('#btnToggleAssignOnu').html('<i class="bi bi-clock-history"></i> Reassign')
                .removeClass('btn-outline-primary btn-outline-danger btn-outline-success')
                .addClass('btn-outline-warning');
        } else {
            $('#activeAssignmentAlert').addClass('d-none');
            $('#btnToggleAssignOnu').html('<i class="bi bi-person-gear"></i> Change ONU')
                .removeClass('btn-outline-warning btn-outline-danger btn-outline-success')
                .addClass('btn-outline-primary');
        }
    }

    $('#edit_area').val(data.area_id || '');
    if (data.area_id) {
        window.pendingEditSubarea = data.subarea_id || '';
        $('#edit_area').trigger('change');
    } else {
        $('#edit_subarea').html('<option value="">Select Sub Area...</option>');
    }

    $('#edit_address').val(data.address || '');
    $('#edit_nid').val(data.nid_no || '');
    $('#edit_router').val(data.router_id || '');
    if (data.router_id) {
        window.pendingEditPackage = data.package_id || '';
        window.pendingEditPackagePrice = data.package_price || '';
        $('#edit_router').trigger('change');
    } else {
        $('#edit_package').html('<option value="">Select Package...</option>');
    }

    $('#edit_username').val(data.username || '');
    $('#edit_password').val(data.password || '');
    $('#edit_discount').val(data.discount != null ? data.discount : 0);
    $('#edit_package_price').val(data.package_price != null ? data.package_price : 0);
    $('#edit_connection_date').val(data.connection_date || '');
    $('#edit_billing_date').val(data.billing_date || '');
    $('#edit_payment_cycle_date').val(data.payment_cycle_date || '');
    $('#edit_client_note').val(data.note || '');
    $('#edit_is_special').prop('checked', parseInt(data.is_special, 10) === 1);
};

window.billsoftAfterCustomerUpdate = function(res, ajaxBase) {
    if (typeof showToast === 'function') {
        showToast('success', (res && res.message) ? res.message : 'Customer updated successfully!');
    }

    // Refresh customer table row immediately without full page reload
    if ($.fn.DataTable && $.fn.DataTable.isDataTable('#customerTable')) {
        $('#customerTable').DataTable().ajax.reload(null, false);
    }

    // Populate modal with latest server data immediately
    var applyData = function(d) {
        if (!d) return;
        window.billsoftPopulateEditModal(d);
        var $hdrTitle = $('#editCustomerModal .modal-title');
        if ($hdrTitle.length) {
            $('#editModalSyncBadge').remove();
            $hdrTitle.append('<span id="editModalSyncBadge" class="badge bg-success-subtle text-success border border-success-subtle ms-2" style="font-size:10.5px;font-weight:600;"><i class="bi bi-check-circle-fill me-1"></i>Updated</span>');
            setTimeout(function() { $('#editModalSyncBadge').fadeOut(400, function() { $(this).remove(); }); }, 3000);
        }
    };

    if (res && res.data) {
        applyData(res.data);
    } else {
        var cid = $('#edit_customer_id').val();
        if (cid) {
            var getUrl = (ajaxBase || '') + 'ajax/get_customer.php';
            $.getJSON(getUrl, { id: cid, _: Date.now() }, function(gRes) {
                if (gRes && gRes.status === 'success' && gRes.data) {
                    applyData(gRes.data);
                }
            });
        }
    }
};

/**
 * Individual Customer SMS Modal (Customer Table Action -> Send SMS)
 */
(function initCustomerIndividualSmsModal() {
    var currentCust = null;

    function getAjaxBase() {
        return /\/(owner|manager|nocportal|billingportal|defaultportal|transmission|txbill)\//i.test(window.location.pathname)
            ? '../' : '';
    }

    function toBnDigits(val) {
        var en = '0123456789', bn = '০১২৩৪৫৬৭৮৯';
        return String(val == null ? '' : val).replace(/[0-9]/g, function(d) { return bn[en.indexOf(d)] || d; });
    }

    function computeDaysPhrase(expireStr) {
        if (!expireStr) return { daysPhrase: '', expireDisp: 'N/A' };
        var d = new Date(expireStr + 'T00:00:00');
        if (isNaN(d.getTime())) return { daysPhrase: '', expireDisp: expireStr };
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var diffDays = Math.round((d.getTime() - today.getTime()) / 86400000);
        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        var disp = String(d.getDate()).padStart(2, '0') + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
        if (diffDays < 0) return { daysPhrase: 'মেয়াদ উত্তীর্ণ হয়েছে', expireDisp: disp };
        if (diffDays === 0) return { daysPhrase: 'আজ শেষ দিন', expireDisp: disp };
        return { daysPhrase: 'আর মাত্র ' + toBnDigits(diffDays) + ' দিন বাকি', expireDisp: disp };
    }

    function renderTpl(tpl) {
        if (!tpl || !currentCust) return tpl || '';
        var dueVal = parseFloat(currentCust.due || 0);
        var dueFmt = isNaN(dueVal) ? '0' : (Math.abs(dueVal - Math.round(dueVal)) < 0.005 ? String(Math.round(dueVal)) : dueVal.toFixed(2));
        var dInfo = computeDaysPhrase(currentCust.expire);
        return tpl
            .replace(/\{username\}/g, currentCust.username || '')
            .replace(/\{name\}/g, currentCust.name || '')
            .replace(/\{payable_amount\}/g, dueFmt)
            .replace(/\{expire_date\}/g, dInfo.expireDisp)
            .replace(/\{days_phrase\}/g, dInfo.daysPhrase);
    }

    function updateCounter() {
        var msg = $('#custIndSmsMsg').val() || '';
        var isUnicode = /[^\x00-\x7F]/.test(msg);
        var perSms = isUnicode ? 70 : 160;
        var multiPerSms = isUnicode ? 67 : 153;
        var len = msg.length;
        var parts = len === 0 ? 0 : (len <= perSms ? 1 : Math.ceil(len / multiPerSms));
        $('#custIndSmsCount').text(len + ' chars (' + parts + ' SMS' + (isUnicode ? ' - Bangla/Unicode' : '') + ')');
    }

    function ensureModal() {
        if ($('#customerIndividualSmsModal').length) return;
        var html = ''
            + '<div class="modal fade" id="customerIndividualSmsModal" tabindex="-1" aria-hidden="true">'
            + '  <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">'
            + '    <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">'
            + '      <div class="modal-header border-bottom py-2.5 px-3">'
            + '        <h6 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0">'
            + '          <span class="bg-info bg-opacity-15 text-info rounded-circle d-inline-flex align-items-center justify-content-center" style="width:28px;height:28px;"><i class="bi bi-chat-dots-fill"></i></span>'
            + '          <span>Send Individual SMS</span>'
            + '        </h6>'
            + '        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close" style="font-size:10px;"></button>'
            + '      </div>'
            + '      <form id="customerIndividualSmsForm">'
            + '        <div class="modal-body p-3">'
            + '          <input type="hidden" id="custIndSmsId" value="">'
            + '          <div class="p-2.5 rounded-3 border bg-light mb-2.5 d-flex justify-content-between align-items-center flex-wrap gap-2" id="custIndSmsInfoBox">'
            + '            <div>'
            + '              <div class="fw-bold text-slate-900" id="custIndSmsTitle" style="font-size:13px;">--</div>'
            + '              <div class="text-slate-500" id="custIndSmsSub" style="font-size:11px;">--</div>'
            + '            </div>'
            + '            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="custIndSmsDueBadge" style="font-size:11px;">Due: ৳0</span>'
            + '          </div>'
            + '          <div class="mb-2">'
            + '            <label class="form-label fw-semibold mb-1" style="font-size:12px;">Phone Number</label>'
            + '            <input type="text" id="custIndSmsPhone" class="form-control form-control-sm font-monospace shadow-none" placeholder="017XXXXXXXX" required>'
            + '          </div>'
            + '          <div class="mb-2">'
            + '            <label class="form-label fw-semibold mb-1" style="font-size:12px;">Quick Template (Bangla &amp; Standard)</label>'
            + '            <select id="custIndSmsTemplate" class="form-select form-select-sm shadow-none" style="font-size:12px;">'
            + '              <option value="">-- Custom Message --</option>'
            + '              <option value="সম্মানিত গ্রাহক ({username}), আপনার {payable_amount} টাকা ইন্টারনেট বিল বকেয়া রয়েছে (শেষ তারিখ: {expire_date}, {days_phrase})। সংযোগ বিচ্ছিন্ন এড়াতে দ্রুত বিল পরিশোধ করুন। ধন্যবাদ। - {company}">বিল রিমাইন্ডার - মেয়াদ ও বকেয়া টাকাসহ (Bangla)</option>'
            + '              <option value="প্রিয় {name} (User: {username}), আপনার মাসিক ইন্টারনেট বিল {payable_amount} টাকা। {days_phrase} (মেয়াদ: {expire_date})। অনুগ্রহ করে সময়মতো বিল পরিশোধ করুন। ধন্যবাদ। - {company}">সহজ বিল রিমাইন্ডার - নামসহ (Bangla)</option>'
            + '              <option value="প্রিয় গ্রাহক ({username}), আপনার ইন্টারনেট বিল সফলভাবে গ্রহণ করা হয়েছে। নিয়মিত বিল পরিশোধের জন্য ধন্যবাদ। - {company}">পেমেন্ট কনফার্মেশন (Bangla)</option>'
            + '              <option value="সম্মানিত গ্রাহক, অনাকাঙ্ক্ষিত ফাইবার/টেকনিক্যাল ত্রুটির কারণে কিছু এলাকায় ইন্টারনেট সংযোগে সমস্যা হচ্ছে। আমাদের টিম দ্রুত সমাধানে কাজ করছে। ধন্যবাদ। - {company}">সাময়িক ফাইবার ত্রুটি নোটিশ (Bangla)</option>'
            + '              <option value="প্রিয় গ্রাহক ({username}), {company}-এ আপনাকে স্বাগতম! আপনার ইন্টারনেট সংযোগ সফলভাবে চালু করা হয়েছে। ধন্যবাদ।">স্বাগতম মেসেজ / Welcome (Bangla)</option>'
            + '            </select>'
            + '          </div>'
            + '          <div>'
            + '            <div class="d-flex justify-content-between align-items-center mb-1">'
            + '              <label class="form-label fw-semibold mb-0" style="font-size:12px;">Message</label>'
            + '              <small class="text-slate-500" id="custIndSmsCount" style="font-size:10.5px;">0 chars</small>'
            + '            </div>'
            + '            <textarea id="custIndSmsMsg" class="form-control shadow-none" rows="4" placeholder="Write SMS message here..." required style="font-size:12.5px;"></textarea>'
            + '          </div>'
            + '        </div>'
            + '        <div class="modal-footer border-top py-2 px-3">'
            + '          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>'
            + '          <button type="submit" id="custIndSmsSendBtn" class="btn btn-sm btn-primary px-3 fw-semibold"><i class="bi bi-send-fill me-1"></i>Send SMS</button>'
            + '        </div>'
            + '      </form>'
            + '    </div>'
            + '  </div>'
            + '</div>';
        $('body').append(html);

        $(document).on('change', '#custIndSmsTemplate', function() {
            var tpl = $(this).val();
            if (tpl) {
                $('#custIndSmsMsg').val(renderTpl(tpl));
                updateCounter();
            }
        });
        $(document).on('input', '#custIndSmsMsg', updateCounter);

        $(document).on('submit', '#customerIndividualSmsForm', function(e) {
            e.preventDefault();
            var phone = $.trim($('#custIndSmsPhone').val());
            var msg = $.trim($('#custIndSmsMsg').val());
            var cid = parseInt($('#custIndSmsId').val() || '0', 10);
            if (!phone || !msg) return;

            var $btn = $('#custIndSmsSendBtn');
            var origHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Sending...');

            $.ajax({
                url: getAjaxBase() + 'ajax/send_test_sms.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    sms_type: 'single',
                    customer_id: cid,
                    phone_number: phone,
                    message: msg
                },
                success: function(res) {
                    $btn.prop('disabled', false).html(origHtml);
                    if (res && res.status === 'success') {
                        $('#customerIndividualSmsModal').modal('hide');
                        if (typeof showToast === 'function') showToast('success', res.message || 'SMS sent successfully.');
                    } else {
                        if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to send SMS.');
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).html(origHtml);
                    if (typeof showToast === 'function') showToast('error', 'Network error while sending SMS.');
                }
            });
        });
    }

    $(document).on('click', '.send-customer-sms', function() {
        ensureModal();
        var $el = $(this);
        currentCust = {
            id: parseInt($el.attr('data-id') || '0', 10),
            name: $el.attr('data-name') || '',
            username: $el.attr('data-username') || '',
            phone: $el.attr('data-phone') || '',
            due: parseFloat($el.attr('data-due') || '0') || 0,
            expire: $el.attr('data-expire') || ''
        };
        var dInfo = computeDaysPhrase(currentCust.expire);
        $('#custIndSmsId').val(currentCust.id);
        $('#custIndSmsTitle').text((currentCust.username || 'Customer') + (currentCust.name ? ' (' + currentCust.name + ')' : ''));
        $('#custIndSmsSub').text('Expire: ' + dInfo.expireDisp + (dInfo.daysPhrase ? ' • ' + dInfo.daysPhrase : ''));
        $('#custIndSmsDueBadge').text(currentCust.due > 0 ? ('Due: ৳' + currentCust.due.toFixed(0)) : 'Paid / ৳0')
            .removeClass('bg-primary-subtle text-primary bg-danger-subtle text-danger bg-success-subtle text-success')
            .addClass(currentCust.due > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success');
        $('#custIndSmsPhone').val(currentCust.phone);
        $('#custIndSmsTemplate').val('');
        $('#custIndSmsMsg').val('');
        updateCounter();
        $('#customerIndividualSmsModal').modal('show');
    });
})();

// Shared Customer Filter Result Summary Bar (Live Count & Amount across all customer.php portals)
(function() {
    function fmtMoney(n) {
        return '৳' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function collectActiveLabels(params) {
        var labels = [];
        var statMap = {
            'status-paid': 'Paid Client',
            'status-unpaid': 'Unpaid Client',
            'pppoe-disabled': 'Disabled (PPPoE)',
            'status-inactive': 'Inactive',
            'today-inactive': 'Today Inactive',
            'special-user': 'Special Client',
            'free-connection': 'Free Client',
            'expired-disabled': 'Expired (Disabled)',
            'this-month-unpaid': 'This Month Bill Unpaid'
        };
        if (params.stat_filter) {
            labels.push(statMap[params.stat_filter] || params.stat_filter);
        }
        if (params.expiry_filter) {
            var expMap = { today: 'Today Expired', tomorrow: 'Tomorrow Expired', next7days: 'Next 7 Days Expired' };
            labels.push(expMap[params.expiry_filter] || params.expiry_filter);
        }
        if (params.filter_billing) labels.push('Billing: ' + params.filter_billing);
        if (params.filter_router) labels.push('Router: ' + params.filter_router);
        if (params.filter_nid) labels.push('NID Missing: ' + params.filter_nid);
        if (params.filter_special) labels.push('Special: ' + params.filter_special);
        if (params.filter_status) labels.push('Status: ' + params.filter_status);
        if (params.filter_free_conn) labels.push('Free: ' + params.filter_free_conn);
        if (params.filter_overdue) labels.push('Overdue: ' + params.filter_overdue);
        if (params.filter_expired) labels.push('Expired: ' + params.filter_expired);
        if (params.filter_this_month_unpaid) labels.push('This Month Unpaid: ' + params.filter_this_month_unpaid);
        if (params.filter_expire_day !== undefined && params.filter_expire_day !== '') {
            labels.push('Expire Day: ' + (params.filter_expire_day === '0-7' ? '0-7 Days' : ('Day ' + params.filter_expire_day)));
        }
        if (params.filter_date_from || params.filter_date_to) {
            labels.push('Date: ' + (params.filter_date_from || '...') + ' to ' + (params.filter_date_to || '...'));
        }
        var searchVal = params.search && params.search.value ? $.trim(params.search.value) : '';
        if (searchVal) labels.push('Search: "' + searchVal + '"');
        return labels;
    }

    function ensureSummaryBar() {
        var $bar = $('#customerFilterSummaryBar');
        if ($bar.length) return $bar;
        var $scroll = $('#customerTable').closest('.customer-table-scroll');
        if (!$scroll.length) return $();
        $bar = $('<div id="customerFilterSummaryBar" class="customer-filter-summary-bar"></div>');
        $scroll.before($bar);
        return $bar;
    }

    var lastAjaxParams = {};

    $(document).on('preXhr.dt', '#customerTable', function(e, settings, data) {
        if ($('#thisMonthUnpaidNeuSwitch').length && $('#thisMonthUnpaidNeuSwitch').attr('data-filtered') === 'true') {
            data.filter_this_month_unpaid = $('#thisMonthUnpaidNeuSwitch').is(':checked') ? 'Yes' : 'No';
        }
        lastAjaxParams = $.extend({}, data);
    });

    $(document).on('xhr.dt', '#customerTable', function(e, settings, json) {
        if (!json || !json.summary) return;
        var s = json.summary;
        var $bar = ensureSummaryBar();
        if (!$bar.length) return;

        var labels = collectActiveLabels(lastAjaxParams);
        var isFiltered = labels.length > 0;
        var isThisMonthMode = (lastAjaxParams.stat_filter === 'this-month-unpaid' || lastAjaxParams.filter_this_month_unpaid === 'Yes');

        var badgeHtml = '';
        if (isFiltered) {
            badgeHtml += '<span class="cfs-status-pill is-active"><i class="bi bi-funnel-fill me-1"></i>Filtered:</span>';
            labels.slice(0, 4).forEach(function(lbl) {
                badgeHtml += '<span class="cfs-tag">' + escHtml(lbl) + '</span>';
            });
            if (labels.length > 4) {
                badgeHtml += '<span class="cfs-tag">+' + (labels.length - 4) + ' more</span>';
            }
            badgeHtml += '<button type="button" id="cfsClearAllBtn" class="cfs-clear-btn" title="Clear all filters"><i class="bi bi-x-circle me-1"></i>Clear</button>';
        } else {
            badgeHtml += '<span class="cfs-status-pill"><i class="bi bi-people-fill me-1"></i>All Customers Summary</span>';
        }

        var metricsHtml =
            '<div class="cfs-metrics">' +
                '<div class="cfs-metric">' +
                    '<span class="cfs-m-lbl">Customers</span>' +
                    '<span class="cfs-m-val text-primary">' + Number(s.count || 0).toLocaleString() +
                        (s.total_records ? ' <small class="cfs-m-sub">/ ' + Number(s.total_records).toLocaleString() + '</small>' : '') +
                    '</span>' +
                '</div>' +
                '<div class="cfs-metric ' + (isThisMonthMode ? 'is-highlight-pink' : '') + '">' +
                    '<span class="cfs-m-lbl">This Month Bill Unpaid</span>' +
                    '<span class="cfs-m-val" style="color:#be185d;">' + fmtMoney(s.this_month_unpaid_total) + '</span>' +
                '</div>' +
                '<div class="cfs-metric">' +
                    '<span class="cfs-m-lbl">Total Unpaid Due</span>' +
                    '<span class="cfs-m-val text-danger">' + fmtMoney(s.net_due_total) + '</span>' +
                '</div>' +
                '<div class="cfs-metric">' +
                    '<span class="cfs-m-lbl">Monthly Package Bill</span>' +
                    '<span class="cfs-m-val text-success">' + fmtMoney(s.package_total) + '</span>' +
                '</div>' +
            '</div>';

        $bar.html('<div class="cfs-left">' + badgeHtml + '</div>' + metricsHtml);
    });

    $(document).on('click', '#cfsClearAllBtn', function() {
        $('#searchCustomer').val('');
        if ($('#customerFilterForm').length) $('#customerFilterForm')[0].reset();
        $('.filter-switch-checkbox').attr('data-filtered', 'false');
        $('#filterExpireDay').val('');
        var $dt = $('#customerTable').DataTable();
        if ($dt) $dt.search('');
        if ($('.customer-stat-card.active-filter').length) {
            $('.customer-stat-card[data-filter=""]').trigger('click');
        } else if ($dt) {
            $dt.draw();
        }
    });
})();
