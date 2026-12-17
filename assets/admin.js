/* Eventora admin. */
(function () {
    'use strict';

    function settingsTabs() {
        var wrap = document.querySelector('.eventora-settings');
        if (!wrap) {
            return;
        }
        var tabs = wrap.querySelectorAll('.eventora-tabs .nav-tab');
        var panels = wrap.querySelectorAll('.eventora-tab');
        function show(id) {
            tabs.forEach(function (t) { t.classList.toggle('nav-tab-active', t.getAttribute('data-tab') === id); });
            panels.forEach(function (p) { p.classList.toggle('is-active', p.id === 'eventora-tab-' + id); });
        }
        tabs.forEach(function (t) {
            t.addEventListener('click', function (e) {
                e.preventDefault();
                show(t.getAttribute('data-tab'));
                if (window.history && window.history.replaceState) {
                    window.history.replaceState({}, '', '#' + t.getAttribute('data-tab'));
                }
            });
        });
        var initial = (window.location.hash || '').replace('#', '');
        show(wrap.querySelector('.eventora-tabs .nav-tab[data-tab="' + initial + '"]') ? initial : 'general');
    }

    function ticketEditors(root) {
        root.querySelectorAll('.eventora-tickets-editor').forEach(function (ed) {
            var rows = ed.querySelector('.eventora-ticket-rows');
            var tpl = ed.querySelector('.eventora-ticket-template');
            var add = ed.querySelector('.eventora-add-ticket');
            var n = 1000;
            if (add && tpl) {
                add.addEventListener('click', function () {
                    n++;
                    var html = tpl.innerHTML.split('__i__').join(String(n));
                    var holder = document.createElement('div');
                    holder.innerHTML = html;
                    var row = holder.firstElementChild;
                    rows.appendChild(row);
                    var first = row.querySelector('input[type="text"]');
                    if (first) { first.focus(); }
                });
            }
            ed.addEventListener('click', function (e) {
                var btn = e.target.closest('.eventora-remove-ticket');
                if (!btn) { return; }
                var row = btn.closest('.eventora-ticket-row');
                if (rows.querySelectorAll('.eventora-ticket-row').length > 1) {
                    row.parentNode.removeChild(row);
                } else {
                    row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                }
            });
        });
    }

    function extraToggles(root, toggle) {
        var repeat = root.querySelector('[name="event_repeat"]');
        var reg = root.querySelector('[name="event_registration"]');
        var ticket = root.querySelector('[name="event_ticket_type"]');
        function sync() {
            if (repeat) {
                var on = repeat.value !== 'none';
                toggle('event_repeat_interval', on);
                toggle('event_repeat_until', on);
                toggle('event_repeat_days', repeat.value === 'weekly');
            }
            if (reg) {
                var r = reg.checked;
                toggle('event_tickets', r);
                toggle('event_capacity', r);
                toggle('event_ticket_type', !r);
                toggle('event_ticket_url', !r);
                toggle('event_register_email', !r);
                toggle('event_price', !r && ticket && ticket.value === 'paid');
            }
        }
        [repeat, reg, ticket].forEach(function (el) { if (el) { el.addEventListener('change', sync); } });
        sync();
        ticketEditors(root);
    }

    function eventBox() {
        var box = document.querySelector('.eventora-admin-box');
        if (!box) {
            return;
        }
        function toggle(name, show) {
            var f = box.querySelector('[data-field="' + name + '"]');
            if (f) { f.classList.toggle('is-hidden', !show); }
        }
        var attendance = box.querySelector('[name="event_attendance"]');
        var ticket = box.querySelector('[name="event_ticket_type"]');
        var allDay = box.querySelector('[name="event_all_day"]');
        function sync() {
            if (attendance) {
                toggle('event_online_url', attendance.value !== 'offline');
                ['event_venue', 'event_location', 'event_city', 'event_postcode', 'event_country'].forEach(function (n) { toggle(n, attendance.value !== 'online'); });
            }
            if (ticket) { toggle('event_price', ticket.value === 'paid'); }
            if (allDay) {
                toggle('event_start_time', !allDay.checked);
                toggle('event_end_time', !allDay.checked);
            }
        }
        [attendance, ticket, allDay].forEach(function (el) { if (el) { el.addEventListener('change', sync); } });
        sync();    extraToggles(box, toggle);
    }

    function fieldEditor() {
        document.querySelectorAll('.eventora-delete-field').forEach(function (box) {
            box.addEventListener('change', function () {
                if (box.checked && window.eventoraAdmin && !window.confirm(window.eventoraAdmin.confirmDelete)) {
                    box.checked = false;
                }
            });
        });
    }

    function attendees() {
        var all = document.querySelector('.eventora-check-all');
        if (all) {
            all.addEventListener('change', function () {
                document.querySelectorAll('.eventora-attendees input[name="ids[]"]').forEach(function (b) { b.checked = all.checked; });
            });
        }
        var cfg = window.eventoraAdmin || {};
        document.querySelectorAll('.eventora-confirm-send').forEach(function (b) {
            b.addEventListener('click', function (e) {
                if (!window.confirm(cfg.confirmSend)) { e.preventDefault(); }
            });
        });
        var bulk = document.getElementById('eventora-bulk');
        if (bulk && bulk.form) {
            bulk.form.addEventListener('submit', function (e) {
                if (bulk.value === 'delete' && !window.confirm(cfg.confirmBulk)) { e.preventDefault(); }
            });
        }
    }


    function appearance() {
        var tab = document.getElementById('eventora-tab-appearance');
        var demo = document.getElementById('eventora-look-demo');
        if (!tab || !demo) { return; }
        var stage = document.getElementById('eventora-look-stage');
        var card = document.getElementById('eventora-look-card');
        var custom = tab.querySelector('.eventora-look__custom');
        var accent = document.getElementById('eventora-accent');
        var accent2 = document.getElementById('eventora-accent2');
        var dark = { '--eventora-surface': '#161b2e', '--eventora-text': '#e7e9f2', '--eventora-soft': 'rgba(255,255,255,.05)', '--eventora-border': 'rgba(255,255,255,.12)', '--eventora-muted': 'rgba(231,233,242,.68)' };
        function lum(hex) {
            var v = [0, 2, 4].map(function (i) {
                var c = parseInt(hex.substr(1 + i, 2), 16) / 255;
                return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
            });
            return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
        }
        function hue(hex) {
            var r = parseInt(hex.substr(1, 2), 16) / 255, g = parseInt(hex.substr(3, 2), 16) / 255, b = parseInt(hex.substr(5, 2), 16) / 255;
            var max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min, h = 0;
            if (!d) { return 250; }
            if (max === r) { h = ((g - b) / d) % 6; } else if (max === g) { h = (b - r) / d + 2; } else { h = (r - g) / d + 4; }
            h = Math.round(h * 60);
            return h < 0 ? h + 360 : h;
        }
        function val(n) {
            var el = tab.querySelector('input[name$="[' + n + ']"]:checked');
            return el || null;
        }
        function update() {
            var p = val('style_preset');
            var key = p ? p.value : 'theme';
            var a = '', a2 = '';
            if (key === 'custom') { a = accent.value; a2 = accent2.value; } else if (key !== 'theme') { a = p.getAttribute('data-accent'); a2 = p.getAttribute('data-accent2'); }
            custom.style.display = key === 'custom' ? '' : 'none';
            ['--eventora-accent', '--eventora-accent-2', '--eventora-accent-text'].forEach(function (k) { demo.style.removeProperty(k); });
            if (a) {
                demo.style.setProperty('--eventora-accent', a);
                demo.style.setProperty('--eventora-accent-2', a2 || a);
                var L = lum(a);
                demo.style.setProperty('--eventora-accent-text', (1.05 / (L + 0.05)) >= ((L + 0.05) / 0.062) ? '#ffffff' : '#111827');
            }
            var r = val('style_radius');
            if (r) { demo.style.setProperty('--eventora-radius', r.getAttribute('data-r') + 'px'); demo.style.setProperty('--eventora-radius-sm', r.getAttribute('data-rs') + 'px'); }
            var sh = val('style_shadow');
            var shadow = sh ? sh.value : 'soft';
            demo.style.setProperty('--eventora-shadow', shadow === 'none' ? 'none' : (shadow === 'strong' ? '0 2px 4px rgba(15,23,42,.06), 0 14px 32px -8px rgba(15,23,42,.22)' : '0 1px 2px rgba(15,23,42,.04), 0 4px 16px -4px rgba(15,23,42,.08)'));
            var scheme = document.getElementById('eventora-scheme').value;
            var isDark = scheme === 'dark';
            Object.keys(dark).forEach(function (k) { if (isDark) { demo.style.setProperty(k, dark[k]); } else { demo.style.removeProperty(k); } });
            stage.classList.toggle('is-dark', isDark);
            demo.classList.toggle('is-dark', isDark);
            var cat = tab.querySelector('input[name$="[style_category_colors]"]');
            if (card) { card.style.setProperty('--eventora-hue', (cat && !cat.checked) ? (a ? hue(a) : 250) : 330); }
            var dot = tab.querySelector('input[value="custom"] + .eventora-swatch__dot');
            if (dot) { dot.style.background = 'linear-gradient(135deg, ' + accent.value + ', ' + accent2.value + ')'; }
        }
        tab.addEventListener('change', update);
        tab.addEventListener('input', update);
        update();
    }

    /* "Map location" box: find the address and drag the pin (needs a browser key). */
    function geoBox() {
        var box = document.querySelector('.eventora-geo');
        if (!box || !box.getAttribute('data-key')) {
            return;
        }
        var key = box.getAttribute('data-key');
        var mapId = box.getAttribute('data-map-id');
        var lat = box.querySelector('.eventora-geo__lat');
        var lng = box.querySelector('.eventora-geo__lng');
        var btn = box.querySelector('.eventora-geo__find');
        var canvas = box.querySelector('.eventora-geo__map');
        var msg = box.querySelector('.eventora-geo__msg');
        var map = null;
        var marker = null;
        var loading = null;

        function val(names) {
            for (var i = 0; i < names.length; i++) {
                var f = document.querySelector('[name="' + names[i] + '"]');
                if (f && f.value.trim()) {
                    return f.value.trim();
                }
            }
            return '';
        }
        function address() {
            var street = val(['venue_address', 'event_location']);
            var city = (val(['venue_postcode', 'event_postcode']) + ' ' + val(['venue_city', 'event_city'])).trim();
            return [street, city, val(['venue_country', 'event_country'])].filter(Boolean).join(', ');
        }
        function api() {
            if (window.google && window.google.maps && window.google.maps.Map) {
                return Promise.resolve(window.google.maps);
            }
            if (!loading) {
                loading = new Promise(function (resolve, reject) {
                    window.eventoraGeoReady = function () { resolve(window.google.maps); };
                    var s = document.createElement('script');
                    s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&loading=async&callback=eventoraGeoReady';
                    s.async = true;
                    s.onerror = reject;
                    document.head.appendChild(s);
                });
            }
            return loading;
        }
        function setFields(p) {
            lat.value = Math.round(p.lat() * 1e7) / 1e7;
            lng.value = Math.round(p.lng() * 1e7) / 1e7;
        }
        function show(maps, pos, zoom) {
            canvas.hidden = false;
            if (!map) {
                var o = { center: pos, zoom: zoom || 16, mapTypeControl: false, streetViewControl: false };
                if (mapId) { o.mapId = mapId; }
                map = new maps.Map(canvas, o);
                marker = new maps.Marker({ map: map, position: pos, draggable: true });
                marker.addListener('dragend', function () { setFields(marker.getPosition()); });
                map.addListener('click', function (e) { marker.setPosition(e.latLng); setFields(e.latLng); });
            } else {
                map.setCenter(pos);
                marker.setPosition(pos);
            }
        }
        function say(text) { if (msg) { msg.textContent = text; } }

        btn.addEventListener('click', function () {
            var a = address();
            if (!a) {
                say(box.getAttribute('data-empty') || 'Enter the address first.');
                return;
            }
            btn.disabled = true;
            api().then(function (maps) {
                new maps.Geocoder().geocode({ address: a }, function (res, status) {
                    btn.disabled = false;
                    if (status === 'OK' && res && res[0]) {
                        var p = res[0].geometry.location;
                        setFields(p);
                        show(maps, p, 16);
                        say(res[0].formatted_address);
                    } else {
                        say((box.getAttribute('data-notfound') || 'Not found:') + ' ' + status);
                    }
                });
            }).catch(function () {
                btn.disabled = false;
                say(box.getAttribute('data-error') || 'Google Maps could not be loaded.');
            });
        });

        // Existing pin: show it straight away.
        if (lat.value && lng.value && !isNaN(parseFloat(lat.value)) && !isNaN(parseFloat(lng.value))) {
            api().then(function (maps) {
                show(maps, { lat: parseFloat(lat.value), lng: parseFloat(lng.value) }, 16);
            }).catch(function () {});
        }
    }

    function ready() {
        appearance();
        attendees();
        settingsTabs();
        eventBox();
        fieldEditor();
        geoBox();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
}());
