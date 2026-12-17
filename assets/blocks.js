/* Eventora blocks: server-rendered previews with simple settings. No build step. */
(function (wp) {
    'use strict';
    if (!wp || !wp.blocks) {
        return;
    }
    var el = wp.element.createElement;
    var __ = wp.i18n.__;
    var be = wp.blockEditor;
    var c = wp.components;
    var SSR = wp.serverSideRender;
    var cats = [{ value: '', label: __('All categories', 'eventora') }].concat((window.eventoraBlocks && window.eventoraBlocks.categories) || []);

    function preview(name, props) {
        return el('div', be.useBlockProps(),
            el(c.Disabled, null, el(SSR, { block: name, attributes: props.attributes }))
        );
    }

    function panel(title, children) {
        return el(be.InspectorControls, null, el(c.PanelBody, { title: title, initialOpen: true }, children));
    }

    var defs = {
        'eventora/events': {
            title: __('Event listings', 'eventora'),
            description: __('Events with search, filters, grid or list view and pagination.', 'eventora'),
            icon: 'calendar-alt',
            controls: function (props) {
                var a = props.attributes;
                var set = props.setAttributes;
                return panel(__('Listing settings', 'eventora'), [
                    el(c.RangeControl, { key: 'pp', label: __('Events per page', 'eventora'), min: 1, max: 50, value: a.perPage, onChange: function (v) { set({ perPage: v }); } }),
                    el(c.SelectControl, { key: 'ly', label: __('Layout', 'eventora'), value: a.layout, options: [{ value: 'grid', label: __('Grid', 'eventora') }, { value: 'list', label: __('List', 'eventora') }], onChange: function (v) { set({ layout: v }); } }),
                    el(c.SelectControl, { key: 'sh', label: __('Which events', 'eventora'), value: a.show, options: [{ value: 'upcoming', label: __('Upcoming', 'eventora') }, { value: 'past', label: __('Past', 'eventora') }, { value: 'all', label: __('All', 'eventora') }], onChange: function (v) { set({ show: v }); } }),
                    el(c.SelectControl, { key: 'ct', label: __('Category', 'eventora'), value: a.category, options: cats, onChange: function (v) { set({ category: v }); } }),
                    el(c.SelectControl, { key: 'pg', label: __('Pagination', 'eventora'), value: a.pagination, options: [{ value: 'load_more', label: __('“Load more” button', 'eventora') }, { value: 'numbers', label: __('Page numbers', 'eventora') }, { value: 'none', label: __('None', 'eventora') }], onChange: function (v) { set({ pagination: v }); } }),
                    el(c.ToggleControl, { key: 'sf', label: __('Show search and filters', 'eventora'), checked: a.showFilters, onChange: function (v) { set({ showFilters: v }); } })
                ]);
            }
        },
        'eventora/upcoming': {
            title: __('Upcoming events', 'eventora'),
            description: __('A short list of the next events.', 'eventora'),
            icon: 'list-view',
            controls: function (props) {
                var a = props.attributes;
                var set = props.setAttributes;
                return panel(__('Settings', 'eventora'), [
                    el(c.TextControl, { key: 't', label: __('Heading', 'eventora'), value: a.title, onChange: function (v) { set({ title: v }); } }),
                    el(c.RangeControl, { key: 'l', label: __('Number of events', 'eventora'), min: 1, max: 20, value: a.limit, onChange: function (v) { set({ limit: v }); } }),
                    el(c.SelectControl, { key: 'c', label: __('Category', 'eventora'), value: a.category, options: cats, onChange: function (v) { set({ category: v }); } }),
                    el(c.ToggleControl, { key: 'i', label: __('Show images', 'eventora'), checked: a.showImage, onChange: function (v) { set({ showImage: v }); } })
                ]);
            }
        },
        'eventora/calendar': {
            title: __('Event calendar', 'eventora'),
            description: __('A month calendar of events.', 'eventora'),
            icon: 'calendar',
            controls: function (props) {
                return panel(__('Settings', 'eventora'), [
                    el(c.SelectControl, { key: 'c', label: __('Category', 'eventora'), value: props.attributes.category, options: cats, onChange: function (v) { props.setAttributes({ category: v }); } })
                ]);
            }
        },
        'eventora/submit-event': { title: __('Submit event form', 'eventora'), description: __('Visitors submit events from the front end.', 'eventora'), icon: 'edit' },
        'eventora/registration': {
            title: __('Event registration form', 'eventora'),
            description: __('Ticket and registration form of one event. Leave the ID at 0 on event pages.', 'eventora'),
            icon: 'tickets-alt',
            controls: function (props) {
                return panel(__('Settings', 'eventora'), [
                    el(c.TextControl, { key: 'i', type: 'number', label: __('Event ID', 'eventora'), value: props.attributes.id, onChange: function (v) { props.setAttributes({ id: parseInt(v, 10) || 0 }); } })
                ]);
            }
        },
        'eventora/my-tickets': { title: __('My tickets', 'eventora'), description: __('Bookings of the logged-in visitor.', 'eventora'), icon: 'tickets-alt' },
        'eventora/dashboard': { title: __('Event dashboard', 'eventora'), description: __('Users see their tickets and manage their events, organizers and venues.', 'eventora'), icon: 'dashboard' },
        'eventora/map': {
            title: __('Map of events', 'eventora'),
            description: __('Google map with a pin for every upcoming in-person event. Needs a Google Maps API key (Events → Settings → Maps and calendars).', 'eventora'),
            icon: 'location-alt',
            controls: function (props) {
                var a = props.attributes;
                var set = props.setAttributes;
                return panel(__('Map settings', 'eventora'), [
                    el(c.SelectControl, { key: 'c', label: __('Category', 'eventora'), value: a.category, options: cats, onChange: function (v) { set({ category: v }); } }),
                    el(c.RangeControl, { key: 'l', label: __('Most events', 'eventora'), min: 1, max: 100, value: a.limit, onChange: function (v) { set({ limit: v }); } }),
                    el(c.RangeControl, { key: 'h', label: __('Height (px)', 'eventora'), min: 240, max: 1000, step: 10, value: a.height, onChange: function (v) { set({ height: v }); } })
                ]);
            }
        },
        'eventora/subscribe': {
            title: __('Calendar subscription', 'eventora'),
            description: __('Visitors subscribe to your events in Google Calendar, Apple Calendar or Outlook.', 'eventora'),
            icon: 'calendar',
            controls: function (props) {
                var a = props.attributes;
                var set = props.setAttributes;
                return panel(__('Settings', 'eventora'), [
                    el(c.SelectControl, { key: 'c', label: __('Category', 'eventora'), value: a.category, options: cats, onChange: function (v) { set({ category: v }); } }),
                    el(c.TextControl, { key: 't', label: __('Heading', 'eventora'), value: a.title, onChange: function (v) { set({ title: v }); } }),
                    el(c.ToggleControl, { key: 'k', label: __('Buttons only', 'eventora'), checked: a.compact, onChange: function (v) { set({ compact: v }); } })
                ]);
            }
        },
        'eventora/google-calendar': {
            title: __('Google Calendar', 'eventora'),
            description: __('Show a public Google Calendar. Leave the ID empty to use the one from Events → Settings → Maps and calendars.', 'eventora'),
            icon: 'calendar-alt',
            controls: function (props) {
                var a = props.attributes;
                var set = props.setAttributes;
                return panel(__('Calendar', 'eventora'), [
                    el(c.TextControl, { key: 'i', label: __('Calendar ID', 'eventora'), help: 'name@group.calendar.google.com', value: a.calendarId, onChange: function (v) { set({ calendarId: v }); } }),
                    el(c.SelectControl, { key: 'm', label: __('View', 'eventora'), value: a.mode, options: [{ value: 'month', label: __('Month', 'eventora') }, { value: 'week', label: __('Week', 'eventora') }, { value: 'agenda', label: __('Agenda', 'eventora') }], onChange: function (v) { set({ mode: v }); } }),
                    el(c.RangeControl, { key: 'h', label: __('Height (px)', 'eventora'), min: 300, max: 1200, step: 10, value: a.height, onChange: function (v) { set({ height: v }); } })
                ]);
            }
        },
        'eventora/organizers': { title: __('Organizer directory', 'eventora'), description: __('All organizers, A to Z.', 'eventora'), icon: 'groups' },
        'eventora/venues': { title: __('Venue directory', 'eventora'), description: __('All venues, A to Z.', 'eventora'), icon: 'location' }
    };

    Object.keys(defs).forEach(function (name) {
        var d = defs[name];
        wp.blocks.registerBlockType(name, {
            apiVersion: 3,
            title: d.title,
            description: d.description,
            icon: d.icon,
            category: 'widgets',
            keywords: ['eventora', __('events', 'eventora')],
            edit: function (props) {
                return el(wp.element.Fragment, null, d.controls ? d.controls(props) : null, preview(name, props));
            },
            save: function () {
                return null;
            }
        });
    });
}(window.wp));
