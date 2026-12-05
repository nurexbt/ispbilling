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

                var onuBoxHtml = '';
                if (isStoreOnu) {
                    onuBoxHtml =
                        '<div class="disconnect-switch-box mb-2" style="border-color:#fbbf24;background:rgba(245,158,11,0.08);">' +
                            '<div class="d-flex align-items-center justify-content-between gap-2">' +
                                '<label for="swalOnuReturned" class="mb-0 text-slate-800 cursor-pointer" style="font-size:11.5px;line-height:1.25;">' +
                                    '<span class="fw-bold d-block"><i class="bi bi-arrow-return-left text-warning me-1"></i>Return Store ONU <span class="text-danger">*</span></span>' +
                                    '<span class="text-slate-500" style="font-size:10px;">SN: <code>' + escHtml(onuSn) + '</code></span>' +
                                '</label>' +
                                '<div class="form-check form-switch m-0 flex-shrink-0">' +
                                    '<input class="form-check-input shadow-none" type="checkbox" role="switch" id="swalOnuReturned" style="cursor:pointer;">' +
                                '</div>' +
                            '</div>' +
                            '<div class="mt-2" id="swalOnuReasonWrap">' +
                                '<select id="swalOnuReturnReason" class="form-select form-select-sm shadow-none" style="border-radius:8px;font-size:12px;">' +
                                    '<option value="" disabled>Select Return Reason...</option>' +
                                    '<option value="Disconnected Customer" selected>Disconnected Customer (Add to In Stock)</option>' +
                                    '<option value="Replace">Replace (Manager Stock Approval)</option>' +
                                    '<option value="Warranty">Warranty</option>' +
                                    '<option value="Damage">Damage</option>' +
                                '</select>' +
                                '<input type="text" id="swalOnuReplaceNewId" class="form-control form-control-sm shadow-none mt-1 d-none" style="border-radius:8px;font-size:12px;" placeholder="Replacement Item ID/Barcode (optional)...">' +
                            '</div>' +
                        '</div>';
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
                                (!isStoreOnu ? '<span class="inactive-effect-chip"><i class="bi bi-hdd-network text-info"></i>' + (onuSn ? 'Customer Own ONU (' + escHtml(onuSn) + ')' : 'No Store ONU') + '</span>' : '') +
                            '</div>' +
                            onuBoxHtml +
                            '<div class="disconnect-switch-box d-flex align-items-center justify-content-between gap-2 mb-2">' +
                                '<label for="swalFiberReturned" class="mb-0 text-slate-700 cursor-pointer" style="font-size:11.5px;line-height:1.25;">' +
                                    '<span class="fw-semibold d-block"><i class="bi bi-bezier2 text-primary me-1"></i>Fiber Return</span>' +
                                    '<span class="text-slate-400" style="font-size:10px;">Mark drop fiber cable collected</span>' +
                                '</label>' +
                                '<div class="form-check form-switch m-0 flex-shrink-0">' +
                                    '<input class="form-check-input shadow-none" type="checkbox" role="switch" id="swalFiberReturned" style="cursor:pointer;">' +
                                '</div>' +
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
                    didOpen: function(popupEl) {
                        var $p = $(popupEl);
                        $p.on('change', '#swalOnuReturnReason', function() {
                            if ($(this).val() === 'Replace') {
                                $p.find('#swalOnuReplaceNewId').removeClass('d-none');
                            } else {
                                $p.find('#swalOnuReplaceNewId').addClass('d-none').val('');
                            }
                        });
                    },
                    preConfirm: function() {
                        var onuReturned = '0';
                        var onuReturnReason = '';
                        var onuReplaceNewId = '';
                        if (isStoreOnu) {
                            if (!$('#swalOnuReturned').is(':checked')) {
                                Swal.showValidationMessage('Please check Return Store ONU before moving.');
                                return false;
                            }
                            onuReturnReason = $('#swalOnuReturnReason').val() || '';
                            if (!onuReturnReason) {
                                Swal.showValidationMessage('Please select ONU Return Reason (Warranty, Replace, or Damage).');
                                return false;
                            }
                            onuReturned = '1';
                            onuReplaceNewId = $('#swalOnuReplaceNewId').val() || '';
                        }
                        return {
                            onuReturned: onuReturned,
                            onuReturnReason: onuReturnReason,
                            onuReplaceNewId: onuReplaceNewId,
                            fiberReturned: $('#swalFiberReturned').is(':checked') ? '1' : '0',
                            noteVal: $('#swalDisconnectNote').val() || '',
                            removeMk: $('#swalRemoveMikrotik').is(':checked') ? '1' : '0'
                        };
                    }
                }).then(function(res) {
                    if (!res.isConfirmed || !res.value) return;

                    Swal.fire({
                        title: 'Moving Customer...',
                        text: 'Processing returns & archiving to Disconnected table.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: function() { Swal.showLoading(); }
                    });

                    $.ajax({
                        url: ajaxBase + 'ajax/move_to_disconnected.php',
                        type: 'POST',
                        data: {
                            customer_id: customerId,
                            onu_returned: res.value.onuReturned,
                            onu_return_reason: res.value.onuReturnReason,
                            onu_replace_new_id: res.value.onuReplaceNewId,
                            fiber_returned: res.value.fiberReturned,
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
