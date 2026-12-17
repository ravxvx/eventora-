/* Eventora front end. Works without jQuery; everything also works without JavaScript. */
(function () {
    'use strict';

    var data = window.eventoraData || {};

    function qs(form) {
        var params = new URLSearchParams();
        new FormData(form).forEach(function (value, key) {
            if (key.indexOf('ev_') === 0 && value !== '') {
                params.append(key, value);
            }
        });
        return params;
    }

    function setBusy(el, busy) {
        el.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function updateUrl(params) {
        if (!window.history || !window.history.replaceState) {
            return;
        }
        var url = new URL(window.location.href);
        Array.from(url.searchParams.keys()).forEach(function (key) {
            if (key.indexOf('ev_') === 0) {
                url.searchParams.delete(key);
            }
        });
        params.forEach(function (value, key) {
            if (key !== 'ev_page') {
                url.searchParams.append(key, value);
            }
        });
        window.history.replaceState({}, '', url.toString());
    }

    function initListing(root) {
        var form = root.querySelector('.eventora-filters');
        var results = root.querySelector('.eventora-results');
        var config = root.getAttribute('data-config') || '{}';
        var layout = root.getAttribute('data-layout') || 'grid';
        var timer = null;
        var controller = null;

        function request(page, append) {
            var params = form ? qs(form) : new URLSearchParams();
            params.set('ev_layout', layout);
            if (page > 1) {
                params.set('ev_page', String(page));
            }
            var url = new URL(data.ajax, window.location.href);
            url.searchParams.set('action', 'eventora_listings');
            url.searchParams.set('config', config);
            if (append) {
                url.searchParams.set('append', '1');
            }
            params.forEach(function (value, key) {
                url.searchParams.append(key, value);
            });
            if (controller) {
                controller.abort();
            }
            controller = window.AbortController ? new AbortController() : null;
            setBusy(results, true);
            return fetch(url.toString(), { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    setBusy(results, false);
                    if (!json || !json.success) {
                        throw new Error('bad response');
                    }
                    if (!append) {
                        updateUrl(params);
                    }
                    return json.data;
                })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') {
                        return null;
                    }
                    setBusy(results, false);
                    return null;
                });
        }

        function refresh() {
            request(1, false).then(function (res) {
                if (res) {
                    results.innerHTML = res.html;
                }
            });
        }

        if (form) {
            var dateSelect = form.querySelector('select[name="ev_date"]');
            var range = form.querySelector('.eventora-filter--range');
            if (dateSelect && range) {
                dateSelect.addEventListener('change', function () {
                    range.hidden = dateSelect.value !== 'custom';
                });
            }
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                refresh();
            });
            form.addEventListener('change', function (e) {
                if (e.target.matches('select, input[type="checkbox"], input[type="radio"], input[type="date"]')) {
                    if (e.target.name === 'ev_date' && e.target.value === 'custom') {
                        return;
                    }
                    refresh();
                }
            });
            form.addEventListener('input', function (e) {
                if (e.target.type === 'search') {
                    clearTimeout(timer);
                    timer = setTimeout(refresh, 450);
                }
            });
            var reset = form.querySelector('.eventora-reset');
            if (reset) {
                reset.addEventListener('click', function (e) {
                    e.preventDefault();
                    form.querySelectorAll('input[type="search"], input[type="date"]').forEach(function (i) { i.value = ''; });
                    form.querySelectorAll('input[type="checkbox"]').forEach(function (i) { i.checked = false; });
                    form.querySelectorAll('input[type="radio"][value=""]').forEach(function (i) { i.checked = true; });
                    if (dateSelect) { dateSelect.value = ''; }
                    if (range) { range.hidden = true; }
                    refresh();
                });
            }
        }

        root.addEventListener('click', function (e) {
            var view = e.target.closest('.eventora-view');
            if (view && root.contains(view)) {
                e.preventDefault();
                layout = view.getAttribute('data-layout');
                root.setAttribute('data-layout', layout);
                root.querySelectorAll('.eventora-view').forEach(function (v) {
                    var on = v === view;
                    v.classList.toggle('is-active', on);
                    v.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                var items = root.querySelector('.eventora-items');
                if (items) {
                    items.classList.remove('eventora-items--grid', 'eventora-items--list');
                    items.classList.add('eventora-items--' + layout);
                }
                return;
            }
            var more = e.target.closest('.eventora-load-more');
            if (more && root.contains(more)) {
                e.preventDefault();
                var page = parseInt(more.getAttribute('data-page'), 10) || 2;
                more.textContent = data.loading || '…';
                request(page, true).then(function (res) {
                    var wrap = more.parentNode;
                    if (!res) {
                        window.location.href = more.href;
                        return;
                    }
                    var items = root.querySelector('.eventora-items');
                    var tmp = document.createElement('div');
                    tmp.innerHTML = res.html;
                    var first = tmp.firstElementChild;
                    while (tmp.firstChild) {
                        items.appendChild(tmp.firstChild);
                    }
                    if (first) {
                        var link = first.querySelector('a[href]:not([tabindex="-1"])');
                        if (link) { link.focus(); }
                    }
                    if (res.page < res.pages) {
                        more.setAttribute('data-page', String(res.page + 1));
                        more.href = res.more || more.href;
                        more.textContent = more.getAttribute('data-label') || more.textContent;
                    } else {
                        wrap.parentNode.removeChild(wrap);
                    }
                });
                return;
            }
            var pageLink = e.target.closest('.eventora-pagination a');
            if (pageLink && root.contains(pageLink)) {
                var target = new URL(pageLink.href, window.location.href).searchParams.get('ev_page');
                if (target) {
                    e.preventDefault();
                    request(parseInt(target, 10), false).then(function (res) {
                        if (res) {
                            results.innerHTML = res.html;
                            root.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    });
                }
            }
        });

        var moreBtn = root.querySelector('.eventora-load-more');
        if (moreBtn) {
            moreBtn.setAttribute('data-label', moreBtn.textContent);
        }
        root.addEventListener('focusin', function (e) {
            var btn = e.target.closest('.eventora-load-more');
            if (btn && !btn.getAttribute('data-label')) {
                btn.setAttribute('data-label', btn.textContent);
            }
        });
    }

    function initCalendar(root) {
        root.addEventListener('click', function (e) {
            var nav = e.target.closest('.eventora-cal-nav');
            if (!nav) {
                return;
            }
            e.preventDefault();
            var url = new URL(data.ajax, window.location.href);
            url.searchParams.set('action', 'eventora_calendar');
            url.searchParams.set('month', nav.getAttribute('data-month'));
            url.searchParams.set('config', root.getAttribute('data-config') || '{}');
            root.setAttribute('aria-busy', 'true');
            fetch(url.toString(), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json || !json.success) {
                        window.location.href = nav.href;
                        return;
                    }
                    var tmp = document.createElement('div');
                    tmp.innerHTML = json.data.html;
                    var fresh = tmp.querySelector('.eventora-calendar');
                    if (fresh) {
                        root.innerHTML = fresh.innerHTML;
                        var title = root.querySelector('.eventora-calendar__title');
                        if (title) { title.setAttribute('tabindex', '-1'); title.focus(); }
                        if (window.history && window.history.replaceState) {
                            var u = new URL(window.location.href);
                            u.searchParams.set('ev_month', nav.getAttribute('data-month'));
                            window.history.replaceState({}, '', u.toString());
                        }
                    }
                    root.setAttribute('aria-busy', 'false');
                })
                .catch(function () { window.location.href = nav.href; });
        });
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

    function initForm(form) {
        function field(name) {
            return form.querySelector('[data-field="' + name + '"]');
        }
        function toggle(name, show) {
            var f = field(name);
            if (f) {
                f.classList.toggle('is-hidden', !show);
            }
        }
        var attendance = form.querySelector('[name="event_attendance"]');
        var ticket = form.querySelector('[name="event_ticket_type"]');
        var allDay = form.querySelector('[name="event_all_day"]');

        function sync() {
            if (attendance) {
                var mode = attendance.value;
                toggle('event_online_url', mode !== 'offline');
                ['event_venue', 'event_location', 'event_city', 'event_postcode', 'event_country'].forEach(function (n) {
                    toggle(n, mode !== 'online');
                });
            }
            if (ticket) {
                toggle('event_price', ticket.value === 'paid');
            }
            if (allDay) {
                toggle('event_start_time', !allDay.checked);
                toggle('event_end_time', !allDay.checked);
            }
        }
        [attendance, ticket, allDay].forEach(function (el) {
            if (el) {
                el.addEventListener('change', sync);
            }
        });
        sync();
        extraToggles(form, toggle);

        var start = form.querySelector('[name="event_start_date"]');
        var end = form.querySelector('[name="event_end_date"]');
        if (start && end) {
            start.addEventListener('change', function () {
                end.min = start.value;
            });
            if (start.value) {
                end.min = start.value;
            }
        }
    }

    function initRegister(form) {
        var out = form.querySelector('.eventora-total-value');
        var zero = form.getAttribute('data-currency') || '';
        function money(v) {
            var num = (Math.round(v * 100) / 100).toFixed(v % 1 ? 2 : 0);
            return zero.replace(/0(?:[.,]00)?/, num);
        }
        var coupon = null;
        var couponBox = form.querySelector('.eventora-coupon');
        var seatsBox = form.querySelector('[data-eventora-seats]');
        function count() {
            var n = 0;
            form.querySelectorAll('.eventora-qty').forEach(function (s) { n += parseInt(s.value, 10) || 0; });
            return n;
        }
        function sum() {
            var total = 0;
            form.querySelectorAll('.eventora-qty').forEach(function (s) {
                total += (parseInt(s.value, 10) || 0) * (parseFloat(s.getAttribute('data-price')) || 0);
            });
            if (coupon && total > 0) {
                var off = coupon.type === 'percent' ? total * Math.min(100, coupon.amount) / 100 : Math.min(total, coupon.amount);
                total = Math.max(0, total - off);
            }
            if (out) { out.textContent = money(total); }
            seats();
        }
        /* Seat picker: as many seats as tickets. */
        function seats() {
            if (!seatsBox) { return; }
            var need = count();
            var chosen = seatsBox.querySelectorAll('.eventora-seat.is-chosen:not(.eventora-seat--key)');
            for (var i = chosen.length - 1; i >= need; i--) {
                chosen[i].classList.remove('is-chosen');
                chosen[i].setAttribute('aria-pressed', 'false');
            }
            var list = [];
            seatsBox.querySelectorAll('.eventora-seat.is-chosen:not(.eventora-seat--key)').forEach(function (b) { list.push(b.getAttribute('data-seat')); });
            seatsBox.querySelector('input[name="eventora_seats"]').value = list.join(',');
            var c = seatsBox.querySelector('.eventora-seats__count');
            if (c) { c.textContent = (c.getAttribute('data-template') || '%1$s / %2$s').replace('%1$s', list.length).replace('%2$s', need); }
            seatsBox.classList.toggle('is-full', list.length >= need);
        }
        if (seatsBox) {
            seatsBox.addEventListener('click', function (e) {
                var b = e.target.closest('.eventora-seat');
                if (!b || b.disabled || b.classList.contains('eventora-seat--key')) { return; }
                e.preventDefault();
                var on = b.classList.contains('is-chosen');
                if (!on && seatsBox.querySelectorAll('.eventora-seat.is-chosen:not(.eventora-seat--key)').length >= count()) {
                    // Full: move the oldest choice to this seat.
                    var first = seatsBox.querySelector('.eventora-seat.is-chosen:not(.eventora-seat--key)');
                    if (!first) { return; }
                    first.classList.remove('is-chosen');
                    first.setAttribute('aria-pressed', 'false');
                }
                b.classList.toggle('is-chosen', !on);
                b.setAttribute('aria-pressed', on ? 'false' : 'true');
                seats();
            });
        }
        /* Discount code: check it, then show the new total. */
        if (couponBox && window.eventoraData) {
            var input = couponBox.querySelector('input');
            var msg = couponBox.querySelector('.eventora-coupon__msg');
            var check = function () {
                var code = input.value.trim();
                coupon = null;
                msg.textContent = '';
                msg.className = 'eventora-coupon__msg';
                if (!code) { sum(); return; }
                var body = new FormData();
                body.append('action', 'eventora_coupon');
                body.append('nonce', couponBox.getAttribute('data-nonce'));
                body.append('event', couponBox.getAttribute('data-event'));
                body.append('tickets', Math.max(1, count()));
                body.append('code', code);
                fetch(window.eventoraData.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
                    if (r && r.success) {
                        coupon = r.data;
                        msg.classList.add('is-ok');
                    } else {
                        msg.classList.add('is-error');
                    }
                    msg.textContent = (r && r.data && r.data.message) || '';
                    sum();
                }).catch(function () { sum(); });
            };
            couponBox.querySelector('.eventora-coupon__apply').addEventListener('click', check);
            input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); check(); } });
            if (input.value.trim()) { check(); }
        }
        form.addEventListener('change', sum);
        sum();
        var error = form.parentNode.querySelector('.eventora-message--error');
        if (error) { error.focus(); }
    }

    /* "Starts in …" on the event header. */
    function initCountdown(el) {
        var t = window.eventoraCountdown || {};
        var start = parseInt(el.getAttribute('data-eventora-countdown'), 10) * 1000;
        var out = el.querySelector('.eventora-hero__countdown-text');
        function tick() {
            var s = Math.floor((start - Date.now()) / 1000);
            if (s <= 0) { out.textContent = t.live || ''; return; }
            var d = Math.floor(s / 86400);
            if (d >= 1) {
                out.textContent = (d === 1 ? t.day : t.days || '').replace('%d', d);
            } else {
                var h = Math.floor(s / 3600);
                var m = Math.floor((s % 3600) / 60);
                var sec = s % 60;
                out.textContent = (t.soon || '%s').replace('%s', h + ' h ' + (m < 10 ? '0' : '') + m + ' min ' + (sec < 10 ? '0' : '') + sec + ' s');
            }
            window.setTimeout(tick, d >= 1 ? 60000 : 1000);
        }
        if (out && t.days) { tick(); }
    }

    function ready() {
        document.querySelectorAll('[data-eventora-countdown]').forEach(initCountdown);
        document.querySelectorAll('.eventora-listings').forEach(initListing);
        document.querySelectorAll('.eventora-calendar').forEach(initCalendar);
        document.querySelectorAll('.eventora-form').forEach(initForm);
        document.querySelectorAll('.eventora-register-form').forEach(initRegister);
        document.querySelectorAll('.eventora-print').forEach(function (b) {
            b.addEventListener('click', function () { window.print(); });
        });
        var error = document.querySelector('.eventora-submit .eventora-message--error');
        if (error) {
            error.focus();
        }
        document.addEventListener('click', function (e) {
            var link = e.target.closest('.eventora-confirm');
            if (link && !window.confirm(data.confirm || 'Are you sure?')) {
                e.preventDefault();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
}());
