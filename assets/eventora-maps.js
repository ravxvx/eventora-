/**
 * Eventora maps: "click to load" Google maps, the map of all events and
 * the calendar "Copy link" button. No libraries.
 */
(function () {
    'use strict';

    var cfg = window.eventoraMaps || {};
    var STORE = 'eventoraMapsOk';
    var apiPromise = null;

    function remembered() {
        try {
            return window.sessionStorage && window.sessionStorage.getItem(STORE) === '1';
        } catch (e) {
            return false;
        }
    }

    function remember() {
        try {
            window.sessionStorage.setItem(STORE, '1');
        } catch (e) { /* private mode */ }
    }

    /* Load the Maps JavaScript API once. */
    function loadApi() {
        if (window.google && window.google.maps && window.google.maps.Map) {
            return Promise.resolve(window.google.maps);
        }
        if (apiPromise) {
            return apiPromise;
        }
        apiPromise = new Promise(function (resolve, reject) {
            var cb = 'eventoraMapsReady' + Date.now();
            window[cb] = function () {
                resolve(window.google.maps);
                try { delete window[cb]; } catch (e) { window[cb] = undefined; }
            };
            var s = document.createElement('script');
            s.src = cfg.api + '?key=' + encodeURIComponent(cfg.key) + '&loading=async&callback=' + cb + (cfg.mapId ? '&libraries=marker' : '');
            s.async = true;
            s.onerror = function () { reject(new Error('maps')); };
            document.head.appendChild(s);
        });
        return apiPromise;
    }

    /* One place: swap the consent screen for the iframe. */
    function showEmbed(box) {
        var iframe = document.createElement('iframe');
        iframe.title = box.getAttribute('data-title') || cfg.title || '';
        iframe.loading = 'lazy';
        iframe.referrerPolicy = 'no-referrer-when-downgrade';
        iframe.allowFullscreen = true;
        iframe.src = box.getAttribute('data-eventora-embed');
        box.parentNode.replaceChild(iframe, box);
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text) { n.textContent = text; }
        return n;
    }

    /* Info window content (built with textContent: no HTML injection). */
    function popup(pin) {
        var wrap = el('div', 'eventora-gmap-pop');
        pin.events.forEach(function (ev) {
            var item = el('div', 'eventora-gmap-pop__item');
            if (ev.img && pin.events.length === 1) {
                var img = el('img', 'eventora-gmap-pop__img');
                img.src = ev.img;
                img.alt = '';
                img.loading = 'lazy';
                item.appendChild(img);
            }
            var a = el('a', 'eventora-gmap-pop__title', ev.title);
            a.href = ev.url;
            item.appendChild(a);
            item.appendChild(el('span', 'eventora-gmap-pop__meta', ev.date));
            if (pin.events.length === 1 || wrap.childNodes.length === 0) {
                item.appendChild(el('span', 'eventora-gmap-pop__meta', ev.place));
            }
            wrap.appendChild(item);
        });
        return wrap;
    }

    function pinIcon(maps, hue) {
        var color = 'hsl(' + hue + ',70%,45%)';
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="34" height="44" viewBox="0 0 34 44">' +
            '<path d="M17 43C17 43 32 27.5 32 16.5A15 15 0 0 0 2 16.5C2 27.5 17 43 17 43Z" fill="' + color + '" stroke="#fff" stroke-width="2.5"/>' +
            '<circle cx="17" cy="16.5" r="5.5" fill="#fff"/></svg>';
        return {
            url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg),
            scaledSize: new maps.Size(34, 44),
            anchor: new maps.Point(17, 43)
        };
    }

    function addMarker(maps, map, pin, info, bounds) {
        var pos = { lat: pin.lat, lng: pin.lng };
        var hue = pin.events[0].hue || 250;
        var title = pin.events.map(function (e) { return e.title; }).join(', ');
        var marker;
        if (cfg.mapId && maps.marker && maps.marker.AdvancedMarkerElement) {
            var dot = el('span', 'eventora-gmap-pin');
            dot.style.setProperty('--eventora-hue', hue);
            if (pin.events.length > 1) {
                dot.textContent = String(pin.events.length);
            }
            marker = new maps.marker.AdvancedMarkerElement({ map: map, position: pos, title: title, content: dot, gmpClickable: true });
            marker.addListener('click', function () {
                info.setContent(popup(pin));
                info.open({ map: map, anchor: marker });
            });
        } else {
            marker = new maps.Marker({
                map: map,
                position: pos,
                title: title,
                icon: pinIcon(maps, hue),
                label: pin.events.length > 1 ? { text: String(pin.events.length), color: '#fff', fontSize: '11px', fontWeight: '700' } : null
            });
            marker.addListener('click', function () {
                info.setContent(popup(pin));
                info.open({ map: map, anchor: marker });
            });
        }
        bounds.extend(pos);
    }

    /* The map of all events. */
    function showMulti(wrap) {
        var consent = wrap.querySelector('.eventora-gmap__consent');
        var canvas = wrap.querySelector('.eventora-gmap__canvas');
        var pins = [];
        try {
            pins = JSON.parse(wrap.getAttribute('data-eventora-pins') || '[]');
        } catch (e) {
            pins = [];
        }
        if (consent) {
            consent.parentNode.removeChild(consent);
        }
        wrap.classList.add('is-loading');
        loadApi().then(function (maps) {
            wrap.classList.remove('is-loading');
            var opts = { center: { lat: 0, lng: 0 }, zoom: 2, mapTypeControl: false, streetViewControl: false, fullscreenControl: true };
            if (cfg.mapId) {
                opts.mapId = cfg.mapId;
            }
            var map = new maps.Map(canvas, opts);
            var info = new maps.InfoWindow({ maxWidth: 280 });
            var bounds = new maps.LatLngBounds();
            var placed = 0;
            var todo = [];

            pins.forEach(function (pin) {
                if (typeof pin.lat === 'number' && typeof pin.lng === 'number') {
                    addMarker(maps, map, pin, info, bounds);
                    placed++;
                } else if (pin.address) {
                    todo.push(pin);
                }
            });

            function fit() {
                if (placed === 1) {
                    map.setCenter(bounds.getCenter());
                    map.setZoom(14);
                } else if (placed > 1) {
                    map.fitBounds(bounds, 48);
                }
            }
            fit();

            // Places without stored coordinates: look them up by address.
            if (todo.length && maps.Geocoder) {
                var geocoder = new maps.Geocoder();
                var left = todo.slice(0, 25);
                var next = function () {
                    var pin = left.shift();
                    if (!pin) {
                        fit();
                        return;
                    }
                    geocoder.geocode({ address: pin.address }, function (res, status) {
                        if (status === 'OK' && res && res[0]) {
                            var loc = res[0].geometry.location;
                            pin.lat = loc.lat();
                            pin.lng = loc.lng();
                            addMarker(maps, map, pin, info, bounds);
                            placed++;
                        }
                        window.setTimeout(next, 120);
                    });
                };
                next();
            }
        }).catch(function () {
            wrap.classList.remove('is-loading');
            canvas.appendChild(el('p', 'eventora-notice', cfg.error || 'Map error'));
        });
    }

    function start(target) {
        if (target.hasAttribute('data-eventora-embed')) {
            showEmbed(target);
        } else if (target.hasAttribute('data-eventora-pins')) {
            showMulti(target);
        }
    }

    function init() {
        var auto = !document.querySelector('.eventora-gmap__consent') || (cfg.remember && remembered());

        document.querySelectorAll('.eventora-gmap--multi').forEach(function (wrap) {
            if (!wrap.querySelector('.eventora-gmap__consent') || auto) {
                showMulti(wrap);
            }
        });
        if (auto) {
            document.querySelectorAll('[data-eventora-embed]').forEach(showEmbed);
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest ? e.target.closest('.eventora-gmap__load') : null;
            if (btn) {
                e.preventDefault();
                var box = btn.closest('.eventora-gmap__consent');
                var multi = btn.closest('.eventora-gmap--multi');
                remember();
                start(multi || box);
                return;
            }
            var copy = e.target.closest ? e.target.closest('.eventora-subscribe__copy') : null;
            if (copy) {
                e.preventDefault();
                var text = copy.getAttribute('data-copy');
                var done = function () {
                    var old = copy.textContent;
                    copy.textContent = copy.getAttribute('data-done') || old;
                    window.setTimeout(function () { copy.textContent = old; }, 2000);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done, function () { window.prompt('', text); });
                } else {
                    window.prompt('', text);
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
