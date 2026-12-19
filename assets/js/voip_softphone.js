/**
 * BillSoft VoIP Softphone Engine (JsSIP + WebRTC)
 * Shared by voip_portal_view.php and voip_popout.php
 */
(function (window, $) {
    'use strict';

    window.BillsoftVoip = function (opts) {
        opts = opts || {};
        var ajaxBase = opts.ajaxBase || '';
        var apiUrl = ajaxBase + 'ajax/voip_api.php';
        var onHistoryUpdated = typeof opts.onHistoryUpdated === 'function' ? opts.onHistoryUpdated : function () {};
        var onIncomingCall = typeof opts.onIncomingCall === 'function' ? opts.onIncomingCall : function () {};
        var onCallActive = typeof opts.onCallActive === 'function' ? opts.onCallActive : function () {};
        var onRegChange = typeof opts.onRegChange === 'function' ? opts.onRegChange : function () {};

        var ua = null;
        var currentSession = null;
        var voipConfig = null;
        var matchedCustomer = null;
        var callMeta = null;
        var timerInterval = null;
        var ringInterval = null;
        var ringbackInterval = null;
        var wsKeepaliveInterval = null;
        var origDocTitle = document.title;
        var titleBlinkInterval = null;
        var audioCtx = null;
        var isMuted = false;
        var isHeld = false;
        var regStatus = 'offline';
        var pendingAutoDial = opts.initialDial || '';

        var channel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('billsoft_voip') : null;

        // UI Elements
        var $statusBadge = $('#voipRegStatusBadge');
        var $extLabel = $('#voipMyExtLabel');
        var $dialInput = $('#voipDialInput');
        var $customerCard = $('#voipMatchedCustomerCard');
        var $callPanel = $('#voipActiveCallPanel');
        var $incomingBanner = $('#voipIncomingBanner');
        var $callStateLabel = $('#voipCallStateLabel');
        var $callRemoteLabel = $('#voipCallRemoteLabel');
        var $callTimerLabel = $('#voipCallTimerLabel');
        var $incCallerLabel = $('#voipIncomingCaller');
        var $incSubLabel = $('#voipIncomingSub');
        var $btnCall = $('#voipBtnCall');
        var $btnHangup = $('#voipBtnHangup');
        var $btnMute = $('#voipBtnMute');
        var $btnHold = $('#voipBtnHold');
        var $btnTransfer = $('#voipBtnTransfer');
        var $transferBox = $('#voipTransferBox');
        var $transferSelect = $('#voipTransferSelect');
        var $transferInput = $('#voipTransferInput');
        var $btnAnswer = $('#voipBtnAnswer');
        var $btnReject = $('#voipBtnReject');
        var $btnRegister = $('#voipBtnReconnect');
        var $configWarn = $('#voipConfigWarning');
        var remoteAudio = document.getElementById('voipRemoteAudio');

        function formatNowMySQL(d) {
            d = d || new Date();
            var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
            return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
                + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
        }

        function formatDuration(sec) {
            sec = Math.max(0, parseInt(sec || 0, 10));
            var m = Math.floor(sec / 60);
            var s = sec % 60;
            return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        }

        function esc(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function cleanDialTarget(num) {
            var n = String(num || '').trim();
            // Extract user from sip:user@domain if passed
            if (n.indexOf('sip:') === 0) {
                n = n.replace(/^sip:/i, '').split('@')[0];
            }
            return n.replace(/[^0-9+*#]/g, '');
        }

        function setRegBadge(state, text) {
            regStatus = state;
            $statusBadge.removeClass('bg-success bg-warning bg-danger bg-secondary text-white text-dark');
            if (state === 'registered') {
                $statusBadge.addClass('bg-success text-white').html('<i class="bi bi-circle-fill me-1" style="font-size:7px;"></i> ' + esc(text || 'Online (Registered)'));
            } else if (state === 'connecting') {
                $statusBadge.addClass('bg-warning text-dark').html('<span class="spinner-border spinner-border-sm me-1" style="width:10px;height:10px;"></span> ' + esc(text || 'Connecting...'));
            } else if (state === 'error') {
                $statusBadge.addClass('bg-danger text-white').html('<i class="bi bi-exclamation-circle me-1"></i> ' + esc(text || 'Registration Failed'));
            } else {
                $statusBadge.addClass('bg-secondary text-white').html('<i class="bi bi-power me-1"></i> ' + esc(text || 'Offline'));
            }
            onRegChange(state, text || '');
        }

        function getSoundEnabled() {
            try { return localStorage.getItem('billsoft_voip_sound') !== '0'; } catch (e) { return true; }
        }

        function setSoundEnabled(val) {
            try { localStorage.setItem('billsoft_voip_sound', val ? '1' : '0'); } catch (e) {}
            var $btn = $('#voipSoundToggleBtn i');
            if ($btn.length) {
                $btn.removeClass('bi-volume-up-fill bi-volume-mute-fill text-danger')
                    .addClass(val ? 'bi-volume-up-fill' : 'bi-volume-mute-fill text-danger');
            }
            if (!val) stopRingtone();
        }

        function getCallerTuneStyle() {
            try { return localStorage.getItem('billsoft_voip_tune') || 'melodic'; } catch (e) { return 'melodic'; }
        }

        function ensureAudioCtx() {
            try {
                if (!audioCtx) {
                    var Ctx = window.AudioContext || window.webkitAudioContext;
                    if (Ctx) audioCtx = new Ctx();
                }
                if (audioCtx && audioCtx.state === 'suspended') {
                    audioCtx.resume();
                }
            } catch (e) {}
        }

        function playSmoothNote(freq, delayMs, durationMs, volume, waveType) {
            try {
                ensureAudioCtx();
                if (!audioCtx) return;
                var startT = audioCtx.currentTime + (delayMs || 0) / 1000;
                var endT = startT + Math.max(0.05, (durationMs || 250) / 1000);
                var peak = (typeof volume === 'number') ? volume : 0.14;

                var osc = audioCtx.createOscillator();
                var gain = audioCtx.createGain();
                osc.type = waveType || 'sine';
                osc.frequency.setValueAtTime(freq, startT);

                gain.gain.setValueAtTime(0.0001, startT);
                gain.gain.linearRampToValueAtTime(peak, startT + 0.015);
                gain.gain.exponentialRampToValueAtTime(0.0001, endT);

                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(startT);
                osc.stop(endT + 0.02);
            } catch (e) {}
        }

        function playTone(freq, durationMs, volume) {
            playSmoothNote(freq, 0, durationMs, volume, 'sine');
        }

        function playRingBurst() {
            if (!getSoundEnabled()) return;
            // Crisp melodic IP-phone double ring (G5 - B5 - D6 - G6)
            playSmoothNote(784, 0, 140, 0.24, 'triangle');
            playSmoothNote(988, 120, 140, 0.24, 'triangle');
            playSmoothNote(1175, 240, 160, 0.26, 'triangle');
            playSmoothNote(1568, 380, 240, 0.24, 'sine');

            playSmoothNote(784, 720, 140, 0.24, 'triangle');
            playSmoothNote(988, 840, 140, 0.24, 'triangle');
            playSmoothNote(1175, 960, 260, 0.26, 'sine');
        }

        function startRingtone() {
            stopRingtone();
            if (getSoundEnabled()) {
                playRingBurst();
                ringInterval = setInterval(playRingBurst, 2100);
            }
            origDocTitle = document.title;
            var flip = false;
            titleBlinkInterval = setInterval(function () {
                flip = !flip;
                document.title = flip ? 'Incoming Call...' : origDocTitle;
            }, 900);
        }

        function stopRingtone() {
            if (ringInterval) {
                clearInterval(ringInterval);
                ringInterval = null;
            }
            if (ringbackInterval) {
                clearInterval(ringbackInterval);
                ringbackInterval = null;
            }
            if (titleBlinkInterval) {
                clearInterval(titleBlinkInterval);
                titleBlinkInterval = null;
                document.title = origDocTitle;
            }
        }

        function playRingbackBeep() {
            if (!getSoundEnabled()) return;
            var style = getCallerTuneStyle();
            if (style === 'classic') {
                // Classic standard telephone ringback (440 Hz + 480 Hz dual tone)
                playSmoothNote(440, 0, 1050, 0.14, 'sine');
                playSmoothNote(480, 0, 1050, 0.14, 'sine');
            } else {
                // Warm melodic outgoing caller tune (C5 -> E5 -> G5 -> E5 -> C6)
                playSmoothNote(523.25, 0, 260, 0.14, 'sine');
                playSmoothNote(659.25, 220, 260, 0.15, 'sine');
                playSmoothNote(783.99, 440, 320, 0.16, 'sine');
                playSmoothNote(659.25, 720, 260, 0.13, 'sine');
                playSmoothNote(1046.5, 960, 480, 0.12, 'sine');
            }
        }

        function startRingback() {
            stopRingtone();
            if (!getSoundEnabled()) return;
            playRingbackBeep();
            var intervalMs = getCallerTuneStyle() === 'classic' ? 3200 : 2600;
            ringbackInterval = setInterval(playRingbackBeep, intervalMs);
        }

        function startCallTimer() {
            stopCallTimer();
            var startedMs = Date.now();
            $callTimerLabel.text('00:00');
            timerInterval = setInterval(function () {
                var diff = Math.floor((Date.now() - startedMs) / 1000);
                $callTimerLabel.text(formatDuration(diff));
            }, 1000);
        }

        function stopCallTimer() {
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
        }

        function showMatchedCustomer(cust) {
            matchedCustomer = cust || null;
            if (!cust) {
                $customerCard.addClass('d-none').empty();
                return;
            }
            var due = parseFloat(cust.due_balance || 0);
            var dueCls = due > 0 ? 'text-danger' : 'text-success';
            var html = '<div class="d-flex justify-content-between align-items-start gap-2">'
                + '<div class="overflow-hidden">'
                + '<div class="fw-bold text-slate-900 text-truncate" style="font-size:12.5px;"><i class="bi bi-person-check-fill text-primary me-1"></i>' + esc(cust.username) + ' <span class="fw-normal text-slate-500">(' + esc(cust.name) + ')</span></div>'
                + '<div class="text-slate-600 text-truncate" style="font-size:11px;">' + esc(cust.package_name || 'Customer') + (cust.area_name ? ' &bull; ' + esc(cust.area_name) : '') + '</div>'
                + '</div>'
                + '<div class="text-end flex-shrink-0">'
                + '<div class="fw-bold ' + dueCls + '" style="font-size:12px;">' + (due > 0 ? 'Due: ৳' + due.toFixed(0) : 'Paid') + '</div>'
                + '<span class="badge ' + ((cust.pppoe_status || '') === 'disable' ? 'bg-danger' : 'bg-success') + '" style="font-size:9.5px;">' + esc((cust.pppoe_status || 'enable') === 'disable' ? 'Disabled' : 'Enabled') + '</span>'
                + '</div>'
                + '</div>';
            $customerCard.html(html).removeClass('d-none');
        }

        function lookupCustomer(phone) {
            var cleaned = cleanDialTarget(phone);
            if (!cleaned || cleaned.length < 6) {
                showMatchedCustomer(null);
                if ($incomingBanner.is(':visible')) {
                    $incSubLabel.text(cleaned ? ('Extension ' + cleaned) : 'Incoming Call');
                }
                return;
            }
            $.getJSON(apiUrl, { action: 'lookup_customer', phone: cleaned }, function (res) {
                if (res && res.status === 'success') {
                    showMatchedCustomer(res.customer || null);
                    if ($incomingBanner.is(':visible')) {
                        if (res.customer) {
                            $incSubLabel.text(res.customer.username + ' • ' + res.customer.name + (res.customer.due_balance > 0 ? ' (Due ৳' + res.customer.due_balance + ')' : ''));
                        } else {
                            $incSubLabel.text('External Caller • ' + cleaned);
                        }
                    }
                    if (res.customer && callMeta && !callMeta.customerId) {
                        callMeta.customerId = res.customer.id;
                    }
                } else if ($incomingBanner.is(':visible')) {
                    $incSubLabel.text('Incoming Call');
                }
            }).fail(function () {
                if ($incomingBanner.is(':visible')) {
                    $incSubLabel.text('Incoming Call');
                }
            });
        }

        function attachPeerAudio(pc) {
            if (!pc) return;
            pc.addEventListener('track', function (e) {
                if (remoteAudio && e.streams && e.streams[0]) {
                    remoteAudio.srcObject = e.streams[0];
                    remoteAudio.play().catch(function () {});
                }
            });
            // Fallback for existing remote streams
            try {
                var receivers = pc.getReceivers ? pc.getReceivers() : [];
                if (receivers.length > 0 && window.MediaStream) {
                    var stream = new MediaStream();
                    receivers.forEach(function (r) {
                        if (r.track && r.track.kind === 'audio') {
                            stream.addTrack(r.track);
                        }
                    });
                    if (stream.getTracks().length > 0 && remoteAudio) {
                        remoteAudio.srcObject = stream;
                        remoteAudio.play().catch(function () {});
                    }
                }
            } catch (e) {}
        }

        function persistCallLog(statusStr) {
            if (!callMeta || callMeta.logged) return;
            callMeta.logged = true;
            var endedAt = new Date();
            var dur = 0;
            if (callMeta.answeredAt) {
                dur = Math.max(1, Math.round((endedAt.getTime() - callMeta.answeredAt.getTime()) / 1000));
            }
            $.ajax({
                url: apiUrl + '?action=log_call',
                type: 'POST',
                dataType: 'json',
                data: {
                    direction: callMeta.direction,
                    remote_number: callMeta.remoteNumber,
                    customer_id: callMeta.customerId || (matchedCustomer ? matchedCustomer.id : 0),
                    call_status: statusStr,
                    duration_seconds: dur,
                    extension: (voipConfig && voipConfig.extension) ? voipConfig.extension.sip_extension : '',
                    note: callMeta.note || '',
                    started_at: formatNowMySQL(callMeta.startedAt),
                    ended_at: formatNowMySQL(endedAt)
                },
                success: function () {
                    onHistoryUpdated();
                    if (channel) {
                        channel.postMessage({ type: 'call_logged' });
                    }
                }
            });
        }

        function resetCallUI() {
            stopRingtone();
            stopCallTimer();
            currentSession = null;
            isMuted = false;
            isHeld = false;
            $btnMute.removeClass('btn-warning text-dark').addClass('btn-outline-secondary').html('<i class="bi bi-mic-fill me-1"></i>Mute');
            $btnHold.removeClass('btn-warning text-dark').addClass('btn-outline-secondary').html('<i class="bi bi-pause-fill me-1"></i>Hold');
            $transferBox.addClass('d-none');
            $transferInput.val('');
            $transferSelect.val('');
            $('#voipTransferGoBtn').prop('disabled', false).html('<i class="bi bi-send-fill me-1"></i>Transfer');
            $incomingBanner.addClass('d-none');
            $callPanel.addClass('d-none');
            $btnCall.removeClass('d-none');
            $btnHangup.addClass('d-none');
            $callTimerLabel.text('00:00');
            if (remoteAudio && remoteAudio.srcObject) {
                try { remoteAudio.srcObject = null; } catch (e) {}
            }
        }

        function wireSessionEvents(session, direction, remoteNum) {
            currentSession = session;
            callMeta = {
                direction: direction,
                remoteNumber: remoteNum,
                customerId: matchedCustomer ? matchedCustomer.id : 0,
                startedAt: new Date(),
                answeredAt: null,
                note: '',
                logged: false
            };

            $callRemoteLabel.text(remoteNum);
            $callStateLabel.text(direction === 'incoming' ? 'Incoming Call...' : 'Dialing...');
            if (direction === 'outgoing') {
                $callPanel.removeClass('d-none');
                $btnCall.addClass('d-none');
                $btnHangup.removeClass('d-none');
            } else {
                $btnCall.addClass('d-none');
            }

            // Sanitize WebRTC SDP for Asterisk / Issabel compatibility & inspect remote answer SDP
            var lastRemoteSdpIssue = '';
            session.on('sdp', function (e) {
                if (e && e.originator === 'local' && e.sdp) {
                    e.sdp = e.sdp.replace(/a=extmap-allow-mixed\r?\n/g, '');
                } else if (e && e.originator === 'remote' && e.sdp) {
                    var missing = [];
                    if (e.sdp.indexOf('a=rtcp-mux') === -1) missing.push('<strong>rtcp_mux = Yes</strong>');
                    if (e.sdp.indexOf('a=fingerprint') === -1) missing.push('<strong>DTLS Fingerprint / valid dtlscertfile</strong>');
                    if (e.sdp.indexOf('SAVPF') === -1) missing.push('<strong>AVPF + Encryption (SRTP) = Yes</strong>');
                    lastRemoteSdpIssue = missing.join(', ');
                }
            });

            // Fast ICE gathering cutoff so STUN latency doesn't stall call setup
            var iceReadyTimer = null;
            session.on('icecandidate', function (e) {
                if (!iceReadyTimer && e && typeof e.ready === 'function') {
                    iceReadyTimer = setTimeout(function () {
                        try { e.ready(); } catch (err) {}
                    }, 1200);
                }
            });

            session.on('peerconnection', function (e) {
                attachPeerAudio(e.peerconnection);
            });

            if (session.connection) {
                attachPeerAudio(session.connection);
            }

            if (direction === 'outgoing') {
                startRingback();
            }

            session.on('progress', function (e) {
                if (direction === 'outgoing') {
                    $callStateLabel.text('Ringing...');
                    if (!ringbackInterval) {
                        startRingback();
                    }
                }
            });

            session.on('accepted', function () {
                stopRingtone();
                $incomingBanner.addClass('d-none');
                $callPanel.removeClass('d-none');
                $btnCall.addClass('d-none');
                $btnHangup.removeClass('d-none');
                $callStateLabel.text('Connected');
                callMeta.answeredAt = new Date();
                startCallTimer();
                if (session.connection) attachPeerAudio(session.connection);
            });

            session.on('confirmed', function () {
                stopRingtone();
                $incomingBanner.addClass('d-none');
                $callPanel.removeClass('d-none');
                $btnCall.addClass('d-none');
                $btnHangup.removeClass('d-none');
                $callStateLabel.text('In Call');
                if (!callMeta.answeredAt) {
                    callMeta.answeredAt = new Date();
                    startCallTimer();
                }
                if (session.connection) attachPeerAudio(session.connection);
            });

            session.on('ended', function () {
                persistCallLog(callMeta.answeredAt ? 'answered' : 'missed');
                resetCallUI();
            });

            session.on('failed', function (e) {
                var cause = (e && e.cause) ? String(e.cause).toLowerCase() : '';
                var st = 'failed';
                if (cause.indexOf('busy') !== -1) st = 'busy';
                else if (cause.indexOf('reject') !== -1) st = 'rejected';
                else if (direction === 'incoming' && (cause.indexOf('cancel') !== -1 || cause.indexOf('no_answer') !== -1)) st = 'missed';
                persistCallLog(st);
                if (cause.indexOf('denied media') !== -1) {
                    diagnoseMediaFailure();
                } else if (cause.indexOf('bad media') !== -1) {
                    var respCode = (e && e.message && e.message.status_code) ? String(e.message.status_code) : '';
                    var respInfo = respCode ? (' (' + respCode + ')') : '';
                    var detailHtml = '';
                    if (respCode === '200') {
                        detailHtml = 'Call answered (200 OK), but Chrome rejected the router audio SDP'
                            + (lastRemoteSdpIssue ? (' because Issabel omitted: ' + lastRemoteSdpIssue + '.') : '. Set <strong>rtcp_mux = Yes</strong>, <strong>DTLS Verify = Fingerprint</strong>, and <strong>Encryption = Yes</strong> on Issabel Extension settings.');
                    } else {
                        detailHtml = 'Issabel rejected WebRTC audio negotiation' + respInfo + '. On Issabel Extension settings check: <strong>rtcp_mux = Yes</strong>, <strong>AVPF = Yes</strong>, <strong>ICE Support = Yes</strong>, <strong>Encryption (SRTP) = Yes</strong>, <strong>DTLS Enable = Yes</strong>, <strong>DTLS Verify = Fingerprint</strong>, and valid <strong>dtlscertfile / dtlsprivatekey</strong>.';
                    }
                    $configWarn.removeClass('d-none').html('Bad Media Description' + respInfo + ': ' + detailHtml);
                    if (typeof showToast === 'function') showToast('error', 'Call failed: Bad Media Description' + respInfo);
                } else if (typeof showToast === 'function' && e && e.cause) {
                    showToast('warning', 'Call ended: ' + e.cause);
                }
                resetCallUI();
            });
        }

        function diagnoseMediaFailure() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                $configWarn.removeClass('d-none').html('Microphone API is unavailable. Open the portal using <strong>https://</strong> or <strong>localhost</strong>.');
                return;
            }
            $configWarn.removeClass('d-none').html(
                'Microphone access failed. Ensure a mic/headset is connected and allowed in Chrome (click the <strong>ⓘ / site settings</strong> icon left of the URL &rarr; <strong>Microphone: Allow</strong>). ' +
                '<button type="button" id="voipEnableMicBtn" class="btn btn-xs btn-success ms-1 py-0 px-2">Allow Mic</button>'
            );
            $('#voipEnableMicBtn').off('click').on('click', function () {
                navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    $configWarn.addClass('d-none');
                    if (typeof showToast === 'function') showToast('success', 'Microphone enabled! You can call now.');
                }).catch(function (err) {
                    var msg = (err && err.name === 'NotFoundError')
                        ? 'No microphone hardware found on this PC. Please connect a microphone or headset.'
                        : 'Chrome blocked microphone (' + esc(err && err.name ? err.name : 'Denied') + '). Click the <strong>ⓘ</strong> icon in the address bar &rarr; Site settings &rarr; Microphone &rarr; Allow.';
                    $configWarn.removeClass('d-none').html(msg);
                });
            });
            if (typeof showToast === 'function') {
                showToast('warning', 'Call ended: Microphone permission/device needed');
            }
        }

        function getIceConfig() {
            var servers = [];
            if (voipConfig && voipConfig.settings) {
                var stun = (voipConfig.settings.stun_server || '').trim();
                if (stun) servers.push({ urls: stun });
                var turn = (voipConfig.settings.turn_server || '').trim();
                if (turn) {
                    var tObj = { urls: turn };
                    if (voipConfig.settings.turn_username) tObj.username = voipConfig.settings.turn_username;
                    if (voipConfig.settings.turn_password) tObj.credential = voipConfig.settings.turn_password;
                    servers.push(tObj);
                }
            }
            if (servers.length === 0) {
                servers.push({ urls: 'stun:stun.l.google.com:19302' });
            }
            return { iceServers: servers };
        }

        function populateAccountModal() {
            if (!voipConfig) return;
            var st = voipConfig.settings || {};
            var ext = voipConfig.extension || {};
            $('#acctNameInput').val(ext.account_name || '');
            $('#acctServerInput').val(ext.sip_server || st.global_domain || st.sip_domain || '');
            $('#acctPortInput').val(ext.wss_port || 8089);
            $('#acctUserInput').val(ext.sip_extension || '');
            $('#acctLoginInput').val(ext.auth_username || '');
            $('#acctDomainInput').val(ext.sip_domain || st.global_domain || st.sip_domain || '');
            $('#acctPassInput').val(ext.sip_password || '');
            $('#acctDisplayInput').val(ext.display_name || '');
        }

        function connectUA() {
            if (!voipConfig || !voipConfig.settings) return;
            var st = voipConfig.settings;
            var ext = voipConfig.extension;

            if (parseInt(st.is_active, 10) !== 1) {
                $configWarn.removeClass('d-none').text('VoIP Softphone is disabled globally in VoIP Setup settings.');
                setRegBadge('offline', 'PBX Disabled');
                return;
            }
            if (!ext || parseInt(ext.is_active, 10) !== 1 || !ext.sip_extension || !ext.sip_password) {
                $extLabel.text('No SIP Account Setup');
                $configWarn.removeClass('d-none').html('Set up your own SIP extension to make &amp; receive calls. <button type="button" class="btn btn-xs btn-primary ms-1 py-0 px-2" onclick="$(\'#voipMyAccountModal\').modal(\'show\')">Account Setup</button>');
                setRegBadge('offline', 'Not Setup');
                return;
            }
            if (!st.wss_url || !st.sip_domain) {
                $extLabel.text('Missing SIP Server / Domain');
                $configWarn.removeClass('d-none').html('Enter your SIP Server IP/Host in Account Setup. <button type="button" class="btn btn-xs btn-primary ms-1 py-0 px-2" onclick="$(\'#voipMyAccountModal\').modal(\'show\')">Account Setup</button>');
                setRegBadge('offline', 'Not Configured');
                return;
            }
            if (typeof window.JsSIP === 'undefined') {
                $configWarn.removeClass('d-none').text('JsSIP WebRTC library failed to load. Check internet/CDN access.');
                setRegBadge('error', 'JsSIP Missing');
                return;
            }

            $configWarn.addClass('d-none');
            var labelPrefix = ext.account_name ? (ext.account_name + ' • ') : 'Ext: ';
            $extLabel.text(labelPrefix + ext.sip_extension + (ext.display_name ? ' (' + ext.display_name + ')' : ''));

            try {
                if (wsKeepaliveInterval) {
                    clearInterval(wsKeepaliveInterval);
                    wsKeepaliveInterval = null;
                }
                if (ua) {
                    ua.stop();
                    ua = null;
                }
            } catch (e) {}

            setRegBadge('connecting', 'Connecting...');

            try {
                var socket = new JsSIP.WebSocketInterface(st.wss_url);
                ua = new JsSIP.UA({
                    sockets: [socket],
                    uri: 'sip:' + ext.sip_extension + '@' + st.sip_domain,
                    authorization_user: ext.auth_username || ext.sip_extension,
                    password: ext.sip_password,
                    display_name: ext.display_name || ext.sip_extension,
                    register: true,
                    register_expires: 120,
                    connection_recovery_min_interval: 2,
                    connection_recovery_max_interval: 15,
                    session_timers: false
                });

                // Request desktop notification permission lazily when sound/softphone interacted with
                if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
                    document.addEventListener('click', function reqNotif() {
                        try { if (Notification.permission === 'default') Notification.requestPermission().catch(function () {}); } catch (e) {}
                    }, { once: true, passive: true });
                }

                ua.on('registered', function () {
                    setRegBadge('registered', 'Registered (' + ext.sip_extension + ')');
                    // Send lightweight RFC 5626 double-CRLF keepalive every 25s so NAT/routers don't drop idle WSS sockets
                    if (wsKeepaliveInterval) clearInterval(wsKeepaliveInterval);
                    wsKeepaliveInterval = setInterval(function () {
                        try {
                            if (socket && typeof socket.isConnected === 'function' && socket.isConnected()) {
                                socket.send('\r\n\r\n');
                            }
                        } catch (err) {}
                    }, 25000);
                    if (pendingAutoDial) {
                        var toDial = pendingAutoDial;
                        pendingAutoDial = '';
                        $dialInput.val(toDial);
                        startOutgoingCall(toDial);
                    }
                });

                ua.on('unregistered', function () {
                    setRegBadge('offline', 'Unregistered');
                });

                ua.on('registrationFailed', function (e) {
                    var code = (e && e.response && e.response.status_code) ? e.response.status_code : '';
                    var reason = (e && e.response && e.response.reason_phrase) ? e.response.reason_phrase : '';
                    var sipInfo = code ? (' (' + code + (reason ? ' ' + reason : '') + ')') : '';
                    setRegBadge('error', ((e && e.cause) ? e.cause : 'Failed') + sipInfo);
                    var msg = 'SIP Registration rejected' + (sipInfo || ': ' + ((e && e.cause) || 'Unknown')) + '. ';
                    if (String(code) === '403' || String(code) === '404') {
                        msg += 'On Issabel/Asterisk, ensure this extension allows <strong>ws,wss</strong> transport (not UDP-only) and verify Username/Login/Password match.';
                    } else if (String(code) === '401') {
                        msg += 'Check your Password and Login (Auth ID).';
                    }
                    $configWarn.removeClass('d-none').html(msg + ' <button type="button" class="btn btn-xs btn-primary ms-1 py-0 px-2" onclick="$(\'#voipMyAccountModal\').modal(\'show\')">Account Setup</button>');
                });

                ua.on('disconnected', function () {
                    if (regStatus === 'registered') {
                        setRegBadge('offline', 'Disconnected');
                    }
                });

                ua.on('newRTCSession', function (e) {
                    if (e.originator !== 'remote') return;
                    var session = e.session;
                    console.info('[VoIP] Incoming SIP INVITE received:', session.remote_identity && session.remote_identity.uri ? session.remote_identity.uri.toString() : '');
                    if (currentSession) {
                        session.terminate({ status_code: 486, reason_phrase: 'Busy Here' });
                        return;
                    }
                    var remoteUri = (session.remote_identity && session.remote_identity.uri) ? session.remote_identity.uri.user : 'Unknown';
                    var dispName = (session.remote_identity && session.remote_identity.display_name) ? session.remote_identity.display_name : '';
                    $incCallerLabel.text(remoteUri + (dispName && dispName !== remoteUri ? ' (' + dispName + ')' : ''));
                    $incSubLabel.text('Searching customer directory...');
                    $incomingBanner.removeClass('d-none');
                    lookupCustomer(remoteUri);
                    wireSessionEvents(session, 'incoming', remoteUri);
                    startRingtone();
                    onIncomingCall(remoteUri);

                    try {
                        if (typeof Notification !== 'undefined' && Notification.permission === 'granted') {
                            var n = new Notification('Incoming VoIP Call: ' + remoteUri, {
                                body: dispName ? (dispName + ' is calling...') : 'Click to open softphone and answer',
                                tag: 'billsoft-voip-incoming'
                            });
                            n.onclick = function () { try { window.focus(); n.close(); } catch (err) {} };
                        }
                    } catch (err) {}

                    if (parseInt(st.auto_answer, 10) === 1) {
                        setTimeout(function () { answerIncoming(); }, 600);
                    }
                });

                ua.start();

                // Log raw incoming INVITE frames & surface any unexpected pre-session SIP error
                try {
                    if (socket && typeof socket.ondata === 'function') {
                        var origOnData = socket.ondata;
                        socket.ondata = function (rawData) {
                            try {
                                var txt = (typeof rawData === 'string') ? rawData : (rawData ? new TextDecoder().decode(rawData) : '');
                                if (txt && txt.indexOf('INVITE ') === 0) {
                                    console.info('[VoIP] Raw WebSocket INVITE received:\n' + txt.split('\r\n').slice(0, 8).join('\n'));
                                }
                            } catch (e) {}
                            return origOnData.call(this, rawData);
                        };
                    }
                } catch (err) {}
            } catch (err) {
                setRegBadge('error', 'WSS Connection Error');
                $configWarn.removeClass('d-none').text('WebSocket connection error: ' + err.message);
            }
        }

        function startOutgoingCall(target) {
            var num = cleanDialTarget(target || $dialInput.val());
            if (!num) {
                if (typeof showToast === 'function') showToast('warning', 'Please enter a phone number or extension to call.');
                return;
            }
            if (!ua || regStatus !== 'registered') {
                if (typeof showToast === 'function') showToast('error', 'Softphone is not registered with PBX yet.');
                return;
            }
            if (currentSession) {
                if (typeof showToast === 'function') showToast('warning', 'Another call is already active.');
                return;
            }

            if (window.location.protocol !== 'https:' && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
                $configWarn.removeClass('d-none').text('Browser microphone access requires HTTPS (https://) on live domains.');
            }

            ensureAudioCtx();
            var prefix = (voipConfig && voipConfig.settings && voipConfig.settings.outbound_prefix) ? voipConfig.settings.outbound_prefix : '';
            var dialUriNum = (num.length >= 7 && prefix) ? (prefix + num) : num;
            var targetUri = 'sip:' + dialUriNum + '@' + voipConfig.settings.sip_domain;

            lookupCustomer(num);

            try {
                var session = ua.call(targetUri, {
                    mediaConstraints: { audio: true, video: false },
                    pcConfig: getIceConfig()
                });
                wireSessionEvents(session, 'outgoing', num);
            } catch (err) {
                if (typeof showToast === 'function') showToast('error', 'Unable to place call: ' + err.message);
            }
        }

        function answerIncoming() {
            if (!currentSession) return;
            ensureAudioCtx();
            stopRingtone();
            try {
                currentSession.answer({
                    mediaConstraints: { audio: true, video: false },
                    pcConfig: getIceConfig()
                });
            } catch (err) {
                if (typeof showToast === 'function') showToast('error', 'Microphone error: ' + err.message);
            }
        }

        function hangupCall() {
            stopRingtone();
            if (!currentSession) {
                resetCallUI();
                return;
            }
            try {
                if (currentSession.direction === 'incoming' && !currentSession.isEstablished()) {
                    currentSession.terminate({ status_code: 486, reason_phrase: 'Declined' });
                    persistCallLog('rejected');
                } else {
                    currentSession.terminate();
                }
            } catch (e) {
                resetCallUI();
            }
        }

        function loadTransferTargets() {
            $.getJSON(apiUrl, { action: 'get_transfer_targets' }, function (res) {
                if (!res || res.status !== 'success') return;
                var list = res.targets || [];
                var html = '<option value="">-- Choose staff extension or type below --</option>';
                list.forEach(function (t) {
                    html += '<option value="' + esc(t.sip_extension) + '">' + esc(t.sip_extension) + ' - ' + esc(t.label) + (t.role_name ? ' (' + esc(t.role_name) + ')' : '') + '</option>';
                });
                $transferSelect.html(html);
            });
        }

        function transferCall(target) {
            var cleanTarget = cleanDialTarget(target || $transferInput.val() || $transferSelect.val());
            if (!cleanTarget) {
                if (typeof showToast === 'function') showToast('warning', 'Select or enter a target extension to transfer.');
                return;
            }
            if (!currentSession || !currentSession.isEstablished()) {
                if (typeof showToast === 'function') showToast('warning', 'Call must be connected before transferring.');
                return;
            }
            var domain = (voipConfig && voipConfig.settings && voipConfig.settings.sip_domain) ? voipConfig.settings.sip_domain : '';
            var targetUri = domain ? ('sip:' + cleanTarget + '@' + domain) : cleanTarget;

            var $goBtn = $('#voipTransferGoBtn');
            var origGoHtml = $goBtn.html();
            $goBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Sending...');
            $callStateLabel.text('Transferring to ' + cleanTarget + '...');

            try {
                var referSub = currentSession.refer(targetUri, {
                    eventHandlers: {
                        requestSucceeded: function () {
                            if (callMeta) {
                                callMeta.note = 'Transferred to ' + cleanTarget;
                            }
                            if (typeof showToast === 'function') {
                                showToast('info', 'Transfer initiated to Ext ' + cleanTarget + '...');
                            }
                        },
                        accepted: function () {
                            if (callMeta && !callMeta.note) {
                                callMeta.note = 'Transferred to ' + cleanTarget;
                            }
                            if (typeof showToast === 'function') {
                                showToast('success', 'Call transferred to Ext ' + cleanTarget + '.');
                            }
                            try {
                                if (currentSession) currentSession.terminate();
                            } catch (e) {}
                        },
                        requestFailed: function (e) {
                            $goBtn.prop('disabled', false).html(origGoHtml);
                            $callStateLabel.text('In Call');
                            var reason = (e && e.cause) ? e.cause : ((e && e.response && e.response.reason_phrase) ? e.response.reason_phrase : 'Rejected by PBX');
                            if (typeof showToast === 'function') {
                                showToast('error', 'Transfer failed: ' + reason);
                            }
                        },
                        failed: function (e) {
                            $goBtn.prop('disabled', false).html(origGoHtml);
                            $callStateLabel.text('In Call');
                            var status = (e && e.status_line && e.status_line.reason_phrase) ? e.status_line.reason_phrase : 'Target did not accept transfer';
                            if (typeof showToast === 'function') {
                                showToast('error', 'Transfer failed: ' + status);
                            }
                        }
                    }
                });
                if (!referSub) {
                    $goBtn.prop('disabled', false).html(origGoHtml);
                    if (typeof showToast === 'function') showToast('error', 'Unable to initiate call transfer.');
                }
            } catch (err) {
                $goBtn.prop('disabled', false).html(origGoHtml);
                $callStateLabel.text('In Call');
                if (typeof showToast === 'function') showToast('error', 'Transfer error: ' + err.message);
            }
        }

        function bindUI() {
            setSoundEnabled(getSoundEnabled());
            $('#acctCallerTuneSelect').val(getCallerTuneStyle());

            $('#voipSoundToggleBtn').on('click', function () {
                var next = !getSoundEnabled();
                setSoundEnabled(next);
                if (typeof showToast === 'function') {
                    showToast('info', next ? 'Ringtone & Caller Tune enabled' : 'Ringtone & Caller Tune muted');
                }
            });

            $('#acctCallerTuneSelect').on('change', function () {
                try { localStorage.setItem('billsoft_voip_tune', $(this).val()); } catch (e) {}
            });

            $('#voipTestRingBtn').on('click', function () {
                setSoundEnabled(true);
                playRingBurst();
            });

            $('#voipTestTuneBtn').on('click', function () {
                setSoundEnabled(true);
                playRingbackBeep();
            });

            $('#voipMyAccountBtn').on('click', function () {
                populateAccountModal();
                $('#acctCallerTuneSelect').val(getCallerTuneStyle());
                $('#voipAcctTestResult').addClass('d-none').empty();
                $('#voipMyAccountModal').modal('show');
            });

            // Auto-fill Domain from SIP Server if Domain is empty
            $('#acctServerInput').on('blur', function () {
                var s = $.trim($(this).val());
                if (s && !$.trim($('#acctDomainInput').val())) {
                    var host = s.replace(/^wss?:\/\//i, '').replace(/\/.*$/, '').replace(/:[0-9]+$/, '');
                    $('#acctDomainInput').val(host);
                }
            });

            $('#voipMyAccountForm').on('submit', function (e) {
                e.preventDefault();
                var $btn = $(this).find('button[type="submit"]');
                var orig = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
                $.ajax({
                    url: apiUrl + '?action=save_my_account',
                    type: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    success: function (res) {
                        $btn.prop('disabled', false).html(orig);
                        if (res && res.status === 'success') {
                            if (typeof showToast === 'function') showToast('success', res.message);
                            $('#voipMyAccountModal').modal('hide');
                            init();
                        } else {
                            if (typeof showToast === 'function') showToast('error', (res && res.message) || 'Failed to save.');
                            else alert((res && res.message) || 'Failed to save.');
                        }
                    },
                    error: function (xhr) {
                        $btn.prop('disabled', false).html(orig);
                        var errDetail = (xhr && xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : ('Server error' + (xhr && xhr.status ? ' (HTTP ' + xhr.status + ')' : '') + ' while saving SIP account.');
                        if (typeof showToast === 'function') showToast('error', errDetail);
                        else alert(errDetail);
                    }
                });
            });

            $('#voipAcctTestBtn').on('click', function () {
                var srv = $.trim($('#acctServerInput').val());
                var port = parseInt($('#acctPortInput').val() || '8089', 10) || 8089;
                var $box = $('#voipAcctTestResult');
                if (!srv) {
                    $box.removeClass('d-none').addClass('bg-warning bg-opacity-10 border-warning').text('Enter SIP Server first.');
                    return;
                }
                var wssUrl = /^wss?:\/\//i.test(srv) ? srv : ('wss://' + srv.replace(/\/.*$/, '').replace(/:[0-9]+$/, '') + ':' + port + '/ws');
                $box.removeClass('d-none bg-success bg-danger bg-warning bg-opacity-10 border-success border-danger border-warning text-success text-danger text-dark').addClass('bg-light border-slate-200').text('Testing ' + wssUrl + '...');

                var tcpResultMsg = 'Checking server TCP...';
                var tcpOk = false;
                var tcpDone = false;
                var wsDone = false;
                var wsOk = false;
                var wsResultMsg = 'Checking browser WSS...';

                function renderCombined() {
                    if (!tcpDone || !wsDone) return;
                    var cls = (tcpOk && wsOk) ? 'bg-success bg-opacity-10 border-success text-success' : ((tcpOk || wsOk) ? 'bg-warning bg-opacity-10 border-warning text-dark' : 'bg-danger bg-opacity-10 border-danger text-danger');
                    var trustUrl = wssUrl.replace(/^wss:/i, 'https:');
                    var hint = !wsOk ? ('<div class="mt-1">Trust SSL once: <a href="' + esc(trustUrl) + '" target="_blank" class="fw-bold">' + esc(trustUrl) + '</a></div>') : '';
                    $box.removeClass('bg-light border-slate-200').addClass(cls).html('<div>' + esc(tcpResultMsg) + '</div><div>' + esc(wsResultMsg) + '</div>' + hint);
                }

                $.ajax({
                    url: apiUrl,
                    type: 'GET',
                    dataType: 'json',
                    timeout: 5000,
                    data: { action: 'test_connection', sip_server: srv, wss_port: port },
                    success: function (tcpRes) {
                        tcpOk = !!(tcpRes && tcpRes.tcp_ok);
                        tcpResultMsg = (tcpRes && tcpRes.message) ? tcpRes.message : 'TCP check completed.';
                        tcpDone = true;
                        renderCombined();
                    },
                    error: function (xhr) {
                        tcpOk = false;
                        tcpResultMsg = 'Server TCP check failed (HTTP ' + (xhr && xhr.status ? xhr.status : 'timeout') + ').';
                        tcpDone = true;
                        renderCombined();
                    }
                });

                var ws;
                var t = setTimeout(function () {
                    if (wsDone) return;
                    wsDone = true;
                    wsOk = false;
                    wsResultMsg = 'WSS handshake timeout (check port ' + port + ' / SSL).';
                    try { if (ws && ws.readyState <= 1) ws.close(); } catch (e) {}
                    renderCombined();
                }, 4500);
                try {
                    ws = new WebSocket(wssUrl, 'sip');
                    ws.onopen = function () {
                        if (wsDone) return;
                        clearTimeout(t);
                        wsDone = true;
                        wsOk = true;
                        wsResultMsg = 'Browser WSS SIP handshake OK!';
                        try { ws.close(); } catch (e) {}
                        renderCombined();
                    };
                    ws.onerror = function () {
                        if (wsDone) return;
                        clearTimeout(t);
                        wsDone = true;
                        wsOk = false;
                        wsResultMsg = 'Browser WSS blocked (SSL cert or closed port).';
                        renderCombined();
                    };
                } catch (err) {
                    clearTimeout(t);
                    wsDone = true;
                    wsOk = false;
                    wsResultMsg = 'WebSocket error: ' + err.message;
                    renderCombined();
                }
            });

            $('.voip-key').on('click', function () {
                var k = String($(this).data('key'));
                playTone(700, 60);
                if (currentSession && currentSession.isEstablished()) {
                    try { currentSession.sendDTMF(k); } catch (e) {}
                } else {
                    $dialInput.val($dialInput.val() + k).trigger('input');
                }
            });

            $('#voipBtnBackspace').on('click', function () {
                var v = $dialInput.val();
                $dialInput.val(v.slice(0, -1)).trigger('input');
            });

            $('#voipBtnClear').on('click', function () {
                $dialInput.val('').trigger('input').focus();
                showMatchedCustomer(null);
            });

            var lookupTimer = null;
            $dialInput.on('input', function () {
                clearTimeout(lookupTimer);
                var val = $(this).val();
                lookupTimer = setTimeout(function () { lookupCustomer(val); }, 350);
            }).on('keypress', function (e) {
                if (e.which === 13) {
                    e.preventDefault();
                    startOutgoingCall();
                }
            });

            $btnCall.on('click', function () { startOutgoingCall(); });
            $btnHangup.on('click', function () { hangupCall(); });
            $btnAnswer.on('click', function () { answerIncoming(); });
            $btnReject.on('click', function () { hangupCall(); });
            $btnRegister.on('click', function () { init(); });

            $btnMute.on('click', function () {
                if (!currentSession) return;
                if (isMuted) {
                    currentSession.unmute({ audio: true });
                    isMuted = false;
                    $btnMute.removeClass('btn-warning text-dark').addClass('btn-outline-secondary').html('<i class="bi bi-mic-fill me-1"></i>Mute');
                } else {
                    currentSession.mute({ audio: true });
                    isMuted = true;
                    $btnMute.addClass('btn-warning text-dark').removeClass('btn-outline-secondary').html('<i class="bi bi-mic-mute-fill me-1"></i>Muted');
                }
            });

            $('#voipBtnTransfer').on('click', function () {
                if (!currentSession || !currentSession.isEstablished()) {
                    if (typeof showToast === 'function') showToast('warning', 'Answer/connect the call first before transferring.');
                    return;
                }
                if ($transferBox.hasClass('d-none')) {
                    loadTransferTargets();
                    $transferBox.removeClass('d-none');
                    $transferInput.focus();
                } else {
                    $transferBox.addClass('d-none');
                }
            });

            $transferSelect.on('change', function () {
                if ($(this).val()) {
                    $transferInput.val($(this).val());
                }
            });

            $('#voipTransferGoBtn').on('click', function () {
                transferCall();
            });

            $('#voipTransferCancelBtn').on('click', function () {
                $transferBox.addClass('d-none');
            });

            $transferInput.on('keypress', function (e) {
                if (e.which === 13) {
                    e.preventDefault();
                    transferCall();
                }
            });

            $btnHold.on('click', function () {
                if (!currentSession) return;
                if (isHeld) {
                    currentSession.unhold();
                    isHeld = false;
                    $btnHold.removeClass('btn-warning text-dark').addClass('btn-outline-secondary').html('<i class="bi bi-pause-fill me-1"></i>Hold');
                } else {
                    currentSession.hold();
                    isHeld = true;
                    $btnHold.addClass('btn-warning text-dark').removeClass('btn-outline-secondary').html('<i class="bi bi-play-fill me-1"></i>Resume');
                }
            });

            if (channel) {
                channel.onmessage = function (ev) {
                    if (ev.data && ev.data.type === 'dial' && ev.data.phone) {
                        $dialInput.val(ev.data.phone);
                        if (regStatus === 'registered') {
                            startOutgoingCall(ev.data.phone);
                        } else {
                            pendingAutoDial = ev.data.phone;
                        }
                        try { window.focus(); } catch (e) {}
                    } else if (ev.data && ev.data.type === 'call_logged') {
                        onHistoryUpdated();
                    }
                };
            }
        }

        function init() {
            $.getJSON(apiUrl, { action: 'get_config' }, function (res) {
                if (res && res.status === 'success') {
                    voipConfig = res;
                    populateAccountModal();
                    connectUA();
                } else {
                    setRegBadge('error', 'Config Load Error');
                }
            }).fail(function () {
                setRegBadge('error', 'Network Error');
            });
        }

        bindUI();
        // Keep AudioContext unlocked on user interaction so incoming calls can ring reliably
        document.addEventListener('click', ensureAudioCtx, { passive: true });
        document.addEventListener('keydown', ensureAudioCtx, { passive: true });
        init();

        function wireDialOrQueue(phone) {
            var clean = cleanDialTarget(phone);
            if (!clean) return;
            $dialInput.val(clean);
            lookupCustomer(clean);
            if (regStatus === 'registered') {
                startOutgoingCall(clean);
            } else {
                pendingAutoDial = clean;
            }
        }

        return {
            dial: wireDialOrQueue,
            reconnect: init,
            lookupCustomer: lookupCustomer,
            hasActiveCall: function () { return !!currentSession; },
            unlockAudio: ensureAudioCtx
        };
    };
})(window, jQuery);
