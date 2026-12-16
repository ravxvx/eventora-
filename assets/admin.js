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
        sync();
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

    function ready() {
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
