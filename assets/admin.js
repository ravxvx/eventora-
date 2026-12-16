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

    function ready() {
        attendees();
        settingsTabs();
        eventBox();
        fieldEditor();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
}());
