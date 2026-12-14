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

        function playTone(freq, durationMs, volume) {
            try {
                ensureAudioCtx();
                if (!audioCtx) return;
                var osc = audioCtx.createOscillator();
                var gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.value = freq;
                gain.gain.value = (typeof volume === 'number') ? volume : 0.06;
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start();
                setTimeout(function () {
                    try { osc.stop(); osc.disconnect(); } catch (e) {}
                }, durationMs);
            } catch (e) {}
        }

        function playRingBurst() {
            playTone(680, 260, 0.22);
            setTimeout(function () { playTone(860, 260, 0.22); }, 290);
            setTimeout(function () { playTone(680, 220, 0.20); }, 620);
        }

        function startRingtone() {
            stopRingtone();
            playRingBurst();
            ringInterval = setInterval(playRingBurst, 1900);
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
            // Classic pleasant dual-tone caller ringback tune (425 Hz + subtle 525 Hz chime)
            playTone(425, 850, 0.12);
            playTone(525, 850, 0.05);
        }

        function startRingback() {
            stopRingtone();
            playRingbackBeep();
            ringbackInterval = setInterval(playRingbackBeep, 3200);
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
                return;
            }
            $.getJSON(apiUrl, { action: 'lookup_customer', phone: cleaned }, function (res) {
                if (res && res.status === 'success') {
                    showMatchedCustomer(res.customer || null);
                    if (res.customer && $incomingBanner.is(':visible')) {
                        $incSubLabel.text(res.customer.username + ' • ' + res.customer.name + (res.customer.due_balance > 0 ? ' (Due ৳' + res.customer.due_balance + ')' : ''));
                    }
                    if (res.customer && callMeta && !callMeta.customerId) {
                        callMeta.customerId = res.customer.id;
                    }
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
                logged: false
            };

            $callRemoteLabel.text(remoteNum);
            $callStateLabel.text(direction === 'incoming' ? 'Incoming Call...' : 'Dialing...');
            $callPanel.removeClass('d-none');
            $btnCall.addClass('d-none');
            $btnHangup.removeClass('d-none');

            // Sanitize WebRTC SDP for Asterisk / Issabel compatibility (avoids 488 Bad Media Description)
            session.on('sdp', function (e) {
                if (e && e.originator === 'local' && e.sdp) {
                    e.sdp = e.sdp.replace(/a=extmap-allow-mixed\r?\n/g, '');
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

            session.on('progress', function (e) {
                if (direction === 'outgoing') {
                    $callStateLabel.text('Ringing...');
                    var hasEarlySdp = !!(e && e.response && e.response.status_code === 183 && e.response.body);
                    if (!hasEarlySdp) {
                        startRingback();
                    }
                }
            });

            session.on('accepted', function () {
                stopRingtone();
                $incomingBanner.addClass('d-none');
                $callStateLabel.text('Connected');
                callMeta.answeredAt = new Date();
                startCallTimer();
                if (session.connection) attachPeerAudio(session.connection);
            });

            session.on('confirmed', function () {
                stopRingtone();
                $incomingBanner.addClass('d-none');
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
                    var respInfo = (e && e.message && e.message.status_code) ? (' (' + e.message.status_code + ')') : '';
                    $configWarn.removeClass('d-none').html(
                        'Bad Media Description' + respInfo + ': Issabel rejected WebRTC audio negotiation. On Issabel Extension settings check: <strong>AVPF = Yes</strong>, <strong>ICE Support = Yes</strong>, <strong>Encryption (SRTP) = Yes</strong>, <strong>DTLS Enable = Yes</strong>, <strong>DTLS Verify = Fingerprint</strong>, and valid <strong>dtlscertfile / dtlsprivatekey</strong>.'
                    );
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
                    session_timers: false
                });

                ua.on('registered', function () {
                    setRegBadge('registered', 'Registered (' + ext.sip_extension + ')');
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

                    if (parseInt(st.auto_answer, 10) === 1) {
                        setTimeout(function () { answerIncoming(); }, 600);
                    }
                });

                ua.start();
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

        function bindUI() {
            $('#voipMyAccountBtn').on('click', function () {
                populateAccountModal();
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
                    error: function () {
                        $btn.prop('disabled', false).html(orig);
                        if (typeof showToast === 'function') showToast('error', 'Network error while saving SIP account.');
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
                $box.removeClass('d-none bg-success bg-danger bg-warning bg-opacity-10 border-success border-danger border-warning').addClass('bg-light border-slate-200').text('Testing ' + wssUrl + '...');

                $.getJSON(apiUrl, { action: 'test_connection', sip_server: srv, wss_port: port }, function (tcpRes) {
                    var tcpOk = !!(tcpRes && tcpRes.tcp_ok);
                    var settled = false;
                    var ws;
                    var finish = function (wsOk, wsMsg) {
                        if (settled) return;
                        settled = true;
                        try { if (ws && ws.readyState <= 1) ws.close(); } catch (e) {}
                        var cls = (tcpOk && wsOk) ? 'bg-success bg-opacity-10 border-success text-success' : ((tcpOk || wsOk) ? 'bg-warning bg-opacity-10 border-warning text-dark' : 'bg-danger bg-opacity-10 border-danger text-danger');
                        var trustUrl = wssUrl.replace(/^wss:/i, 'https:');
                        var hint = !wsOk ? ('<div class="mt-1">Trust SSL once: <a href="' + esc(trustUrl) + '" target="_blank" class="fw-bold">' + esc(trustUrl) + '</a></div>') : '';
                        $box.removeClass('bg-light border-slate-200').addClass(cls).html('<div>' + esc(tcpRes ? tcpRes.message : '') + '</div><div>' + esc(wsMsg) + '</div>' + hint);
                    };
                    var t = setTimeout(function () { finish(false, 'WSS handshake timeout (check port ' + port + ' / SSL).'); }, 4000);
                    try {
                        ws = new WebSocket(wssUrl, 'sip');
                        ws.onopen = function () { clearTimeout(t); finish(true, 'Browser WSS SIP handshake OK!'); };
                        ws.onerror = function () { clearTimeout(t); finish(false, 'Browser WSS blocked (SSL cert or closed port).'); };
                    } catch (err) {
                        clearTimeout(t);
                        finish(false, 'WebSocket error: ' + err.message);
                    }
                });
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
        // Unlock Web Audio API on first user gesture so incoming calls can ring reliably
        document.addEventListener('click', ensureAudioCtx, { once: true, passive: true });
        document.addEventListener('keydown', ensureAudioCtx, { once: true, passive: true });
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
            lookupCustomer: lookupCustomer
        };
    };
})(window, jQuery);
