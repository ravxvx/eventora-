=== Eventora ===
Contributors: ravxvx
Tags: events, event calendar, event listings, event management, events manager
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Event listings for any site: organizers, venues, front-end submission with moderation, a user dashboard, filters, a month calendar and schema.org.

== Description ==

Eventora turns WordPress into an events website. Add events yourself, or let organizers submit them from the front end, approve them, and show them in searchable listings, a month calendar and a "what's next" list. It works with any theme, the block editor and page builders. Made by SmartSite.ie.

Everything listed below is in the free plugin. There are no paid add-ons and no account to create.

= Events, organizers and venues =

* Event date and time, multi-day and all-day events, optional time zone per event
* In person, online or hybrid events, with a link for the online part
* Saved venues (address, photo, capacity, website) and organizers (logo, email, website, social profiles) that you reuse across events
* Categories and event types
* Ticket price (free or paid), ticket or registration link, registration email and registration deadline
* Event status: scheduled, cancelled, postponed, rescheduled or moved online
* Video (YouTube, Vimeo) on the event page
* One-click "Duplicate" for repeating events

= Listings that visitors can search =

* Grid or list view, with a switch for visitors
* Search by keyword and location (city, venue or "online")
* Date filter: today, tomorrow, this week, this weekend, next week, this month, next month, or any range
* Category, type, free / paid and online filters
* Results update without reloading the page, and the filtered address can be shared; everything still works without JavaScript
* "Load more" button or page numbers
* Upcoming events first; past events hidden automatically (or shown on their own page)

= Month calendar =

A clean month calendar of your events with previous / next navigation. On phones it turns into an agenda list of the days that have events.

= Front-end submission with moderation =

* Organizers submit events from a page on your site, with a preview step before sending
* Visitors can create an account while submitting, or you can require login or certain roles
* New events wait for your approval (or publish straight away, your choice)
* Organizers and venues can be added right from the event form
* Image upload with a size limit, and a spam trap
* Emails to you for new submissions, and to the organizer when their event is received and when it is published

= User dashboard =

Logged-in users see their events, organizers and venues in one place, and can edit, duplicate, mark as cancelled or delete them.

= Form field editor =

Rename, reorder, hide or require any field of the event, organizer and venue forms, and add your own fields (text, number, date, drop-down, multiple choice, checkbox and more). Custom fields can be shown on the event page.

= Event pages that work for people and search engines =

* A details box with date and time, place with a "Get directions" link, tickets and categories
* "Add to Google Calendar" and .ics download (Apple Calendar, Outlook)
* Organizer cards, share links and related events
* schema.org Event markup (status, attendance mode, place, offers, organizer) for Google event results; you can switch it off if your SEO plugin adds its own
* A calendar feed (.ics) of upcoming events that visitors can subscribe to

= Blocks, shortcodes and widget =

Blocks: Event listings, Upcoming events, Event calendar, Submit event form, Event dashboard, Organizer directory and Venue directory.

Elementor widgets: when Elementor is active, an "Eventora" group appears in the Elementor panel with Event listings, Upcoming events, Event calendar, Submit event form and Event dashboard widgets (with an accent color setting).

Shortcodes for any page builder: `[eventora_events]`, `[eventora_past_events]`, `[eventora_upcoming_events]`, `[eventora_event]`, `[eventora_calendar]`, `[eventora_submit_event]`, `[eventora_submit_organizer]`, `[eventora_submit_venue]`, `[eventora_dashboard]`, `[eventora_organizers]`, `[eventora_venues]`, `[eventora_organizer]` and `[eventora_venue]`. All options are listed under Eventora > Shortcodes.

A classic "Upcoming events" widget is included for older themes.

= For developers =

* Every front-end template can be overridden by copying it to `yourtheme/eventora/`
* Filters: `eventora_fields`, `eventora_query_args`, `eventora_schema`, `eventora_email`, `eventora_price_text`, `eventora_template_file`, `eventora_add_content`
* Actions: `eventora_frontend_saved`, `eventora_user_registered`
* Event dates are stored as UTC timestamps in `_eventora_start_ts` and `_eventora_end_ts`, and exposed in the REST API

= Privacy =

Eventora does not send any data to SmartSite.ie or any other service. Visitors' browsers contact other services only for links they click (Google Maps, Google Calendar, share links) and, if you switch it on, for the embedded Google map on event pages.

== Installation ==

1. Install and activate the plugin.
2. Click "Create the pages" in the welcome message. This adds an Events page, a Submit an event page and an Event dashboard page.
3. Add events under Eventora > Add event, or open the Submit an event page.
4. Adjust who can submit events and other options under Eventora > Settings.

== Frequently Asked Questions ==

= Does it work with my theme? =

Yes. Eventora uses your theme's fonts and colors and works with block themes and classic themes. To change the accent color, set the `--eventora-accent` CSS custom property, for example `.eventora { --eventora-accent: #e11d48; }`.

= Does it work with Elementor and other page builders? =

Yes. With Elementor, use the widgets in the "Eventora" group of the Elementor panel. With other builders, put any Eventora shortcode in the builder's Shortcode widget.

= Can people submit events without an account? =

They can create one while submitting: they enter their email and get a link to set a password. You can also require login, or allow only certain user roles, under Eventora > Settings > Submission.

= How do I approve submitted events? =

New events wait under Eventora > All events with the status "Pending". Publish them to approve. The organizer gets an email when their event is published.

= Can I sell tickets? =

Eventora shows the price and links to your ticket page (for example your shop, Eventbrite or Tito). It does not take payments itself.

= What happens to events that have ended? =

They are hidden from listings by default, and still reachable by their address. Under Settings > Housekeeping you can move them to drafts or to the trash a number of days after they end.

= How do I show past events? =

Use the `[eventora_past_events]` shortcode, or the Event listings block with "Which events" set to Past.

= Is it translation ready? =

Yes. All text can be translated, and a translation template (eventora.pot) is included.

== Screenshots ==

1. Event listings with search, date and category filters.
2. Event page with the details box, add-to-calendar links and organizer.
3. Month calendar.
4. Front-end event submission form.
5. Event details in the admin.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
