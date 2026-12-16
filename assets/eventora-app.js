/* Eventora check-in app. */
(function () {
    'use strict';
    var cfg = window.eventoraApp;
    if (!cfg) {
        return;
    }
    var t = cfg.i18n;
    var $ = function (id) { return document.getElementById(id); };
    var select = $('eventora-app-event');
    var result = $('eventora-app-result');
    var list = $('eventora-app-attendees');
    var search = $('eventora-app-search');
    var video = $('eventora-app-video');
    var scanBtn = $('eventora-app-scan');
    var hint = $('eventora-app-hint');
    var auto = $('eventora-app-auto');
    var stream = null;
    var scanning = false;
    var searchTimer = null;

    function post(action, data) {
        var body = new URLSearchParams();
        body.append('action', action);
        body.append('nonce', cfg.nonce);
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
        return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (!json || !json.success) {
                    throw new Error(json && json.data && json.data.message ? json.data.message : t.error);
                }
                return json.data;
            });
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined && text !== null) { n.textContent = text; }
        return n;
    }

    function eventId() {
        return select ? parseInt(select.value, 10) || 0 : 0;
    }

    function setStats(s) {
        if (!s) { return; }
        Object.keys(s).forEach(function (k) {
            var n = document.querySelector('[data-stat="' + k + '"]');
            if (n) { n.textContent = s[k]; }
        });
    }

    function presenceText(a) {
        if (a.status !== 'confirmed') { return t[a.status] || a.status; }
        if (a.presence === 'in') { return t['in'] + ' ' + a['in']; }
        if (a.presence === 'out') { return t.out + ' ' + a.out; }
        return t.none;
    }

    function actionButtons(a, onDone) {
        var wrap = el('div', 'eventora-app__actions');
        function add(label, op, primary) {
            var b = el('button', 'eventora-app__button' + (primary ? ' eventora-app__button--primary' : ''), label);
            b.type = 'button';
            b.addEventListener('click', function () {
                b.disabled = true;
                post('eventora_app_check', { id: a.id, op: op }).then(function (d) {
                    setStats(d.stats);
                    onDone(d.attendee, op);
                }).catch(function (e) {
                    b.disabled = false;
                    showError(e.message);
                });
            });
            wrap.appendChild(b);
        }
        if (a.status === 'confirmed') {
            if (a.presence !== 'in') { add(t.checkIn, 'in', true); }
            if (a.presence === 'in') { add(t.checkOut, 'out', true); }
        }
        if (a.presence !== 'none') { add(t.undo, 'reset', false); }
        return wrap;
    }

    function showError(msg) {
        result.hidden = false;
        result.className = 'eventora-app__result is-error';
        result.textContent = '';
        result.appendChild(el('p', 'eventora-app__big', msg));
        buzz([80, 60, 80]);
    }

    function buzz(p) {
        if (navigator.vibrate) { navigator.vibrate(p); }
    }

    function showAttendee(a, ev, note) {
        result.hidden = false;
        result.textContent = '';
        var state = a.status !== 'confirmed' ? 'is-error' : (a.presence === 'in' ? 'is-ok' : 'is-info');
        result.className = 'eventora-app__result ' + state;
        if (note) { result.appendChild(el('p', 'eventora-app__big', note)); }
        result.appendChild(el('p', 'eventora-app__name', a.name));
        result.appendChild(el('p', '', a.ticket + ' · ' + a.code));
        result.appendChild(el('p', 'eventora-app__presence', presenceText(a)));
        if (a.status === 'pending') { result.appendChild(el('p', 'eventora-app__warn', t.notPaid)); }
        if (a.status === 'cancelled') { result.appendChild(el('p', 'eventora-app__warn', t.isCancelled)); }
        if (ev && ev.id !== eventId()) {
            result.appendChild(el('p', 'eventora-app__warn', t.otherEvent + ' ' + ev.title + ' (' + ev.date + ')'));
        }
        result.appendChild(actionButtons(a, function (updated, op) {
            showAttendee(updated, ev, op === 'in' ? t.welcome : '');
            if (op === 'in') { buzz(120); }
            loadList();
        }));
        result.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function lookup(code) {
        code = (code || '').trim();
        if (!code) { return; }
        post('eventora_app_lookup', { code: code }).then(function (d) {
            var a = d.attendee;
            var sameEvent = d.event.id === eventId();
            if (auto && auto.checked && sameEvent && a.status === 'confirmed' && a.presence === 'none') {
                return post('eventora_app_check', { id: a.id, op: 'in' }).then(function (c) {
                    setStats(c.stats);
                    buzz(120);
                    showAttendee(c.attendee, d.event, t.welcome);
                    loadList();
                });
            }
            var note = '';
            if (a.status === 'confirmed' && a.presence === 'in') {
                note = t.already + ' ' + a['in'];
                buzz([80, 60, 80]);
            }
            showAttendee(a, d.event, note);
        }).catch(function (e) { showError(e.message); });
    }

    function loadList() {
        if (!eventId()) { return; }
        post('eventora_app_attendees', { event: eventId(), q: search ? search.value : '' }).then(function (d) {
            setStats(d.stats);
            list.textContent = '';
            if (!d.attendees.length) {
                list.appendChild(el('li', 'eventora-app__none', t.noResults));
                return;
            }
            d.attendees.forEach(function (a) {
                var li = el('li', 'eventora-app__row is-' + (a.status === 'confirmed' ? a.presence : a.status));
                var info = el('div', 'eventora-app__row-info');
                info.appendChild(el('strong', '', a.name));
                info.appendChild(el('span', '', a.ticket + ' · ' + a.code));
                info.appendChild(el('span', 'eventora-app__presence', presenceText(a)));
                li.appendChild(info);
                li.appendChild(actionButtons(a, function (updated) {
                    showAttendee(updated, null, '');
                    loadList();
                }));
                list.appendChild(li);
            });
        }).catch(function (e) { showError(e.message); });
    }

    function codeFromText(text) {
        var m = /eventora_checkin=([A-Za-z0-9-]+)/.exec(text || '');
        return m ? m[1] : text;
    }

    function stopScan() {
        scanning = false;
        if (stream) {
            stream.getTracks().forEach(function (tr) { tr.stop(); });
            stream = null;
        }
        video.hidden = true;
        scanBtn.textContent = t.scan;
    }

    function startScan() {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            hint.hidden = false;
            hint.textContent = t.noCamera;
            return;
        }
        var detector;
        try {
            detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        } catch (e) {
            hint.hidden = false;
            hint.textContent = t.noCamera;
            return;
        }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
            stream = s;
            video.srcObject = s;
            video.hidden = false;
            hint.hidden = true;
            scanning = true;
            scanBtn.textContent = t.stopScan;
            video.play();
            var last = '';
            var tick = function () {
                if (!scanning) { return; }
                detector.detect(video).then(function (codes) {
                    if (codes.length && codes[0].rawValue && codes[0].rawValue !== last) {
                        last = codes[0].rawValue;
                        lookup(codeFromText(last));
                        // Keep scanning for the next guest; ignore the same code for a moment.
                        setTimeout(function () { last = ''; }, 3000);
                    }
                }).catch(function () {}).then(function () {
                    if (scanning) { setTimeout(tick, 300); }
                });
            };
            tick();
        }).catch(function () {
            hint.hidden = false;
            hint.textContent = t.cameraDenied;
        });
    }

    if (scanBtn) {
        scanBtn.addEventListener('click', function () {
            if (scanning) { stopScan(); } else { startScan(); }
        });
    }
    if ($('eventora-app-code-form')) {
        $('eventora-app-code-form').addEventListener('submit', function (e) {
            e.preventDefault();
            lookup(codeFromText($('eventora-app-code').value));
            $('eventora-app-code').value = '';
        });
    }
    if (auto) {
        auto.checked = window.localStorage && localStorage.getItem('eventoraAppAuto') === '1';
        auto.addEventListener('change', function () {
            try { localStorage.setItem('eventoraAppAuto', auto.checked ? '1' : '0'); } catch (e) {}
        });
    }
    if (search) {
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(loadList, 250);
        });
    }
    if (select) {
        var saved = '';
        try { saved = localStorage.getItem('eventoraAppEvent') || ''; } catch (e) {}
        var wanted = cfg.event ? String(cfg.event) : saved;
        var today = cfg.events.filter(function (ev) { return ev.today; })[0];
        if (wanted && select.querySelector('option[value="' + wanted + '"]')) {
            select.value = wanted;
        } else if (today) {
            select.value = String(today.id);
        }
        select.addEventListener('change', function () {
            try { localStorage.setItem('eventoraAppEvent', select.value); } catch (e) {}
            result.hidden = true;
            loadList();
        });
        loadList();
    }
    if (cfg.code) {
        lookup(cfg.code);
    }
}());
