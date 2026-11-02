=== Safari Popup Studio ===
Contributors: digitalbeaver
Tags: popup, modal, campaign, safari, tourism
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Editorial campaign popups for safari and tourism websites: seven layouts, licensed Tanzania photography, display rules, triggers, scheduling and private analytics.

== Description ==

Safari Popup Studio shows one well-made campaign at a time, styled like a travel magazine rather than an advertisement. It is light by default (warm ivory, charcoal, forest green and muted gold), and every colour can be changed.

**Seven layouts, each with its own composition**

* Cinematic Safari: wide photo on the left, story on the right.
* Full-Bleed Luxury: the photo fills the window; the words sit on an ivory card.
* Split Editorial: a magazine spread, words left and a framed photo right.
* Special Offer: photo band, a square offer stamp and an expiry line.
* Safari Destination: a big destination name and up to three quick facts.
* Minimal Premium: a small card, centred or in the bottom corner with the page left usable.
* Photo Card: the photo fills the card under a flat tint, light words, a full-width outlined button and a plain close cross. Centred, or in the bottom left or right corner with the page left usable.

Every corner is square.

On phones every layout becomes a bottom sheet with a full-width button and a large close button.

**Included photographs**

Seven licensed photographs of Tanzania (Serengeti, Ngorongoro, Tarangire, Mount Meru) from Wikimedia Commons ship with the plugin, at 1600 and 800 pixels wide. The credit line is off by default; most of the licences ask for credit, so either switch "Show photo credit" on or list the photos on a photo-credits page (Safari Popup Studio → Settings lists each credit and licence). You can use any Media Library image instead.

**Display rules and triggers**

* Whole site, homepage only, or chosen pages, posts and categories; exclude pages and posts.
* Ten ways to open: on load, after a delay, after scrolling a percentage, when a chosen part of the page comes into view, when the visitor is about to leave (mouse on computers, a quick swipe back up on phones), after a spell of inactivity, when the visitor comes back to the tab, on the Nth page of a visit, after some time on the site, or when something matching a CSS selector is clicked.
* Popups that open by themselves wait while a cookie banner is on screen (common consent plugins and the African Travel Tour theme are recognised; add your own selector in Settings).
* Any link to `#safari-popup-123` opens popup 123, so an Elementor button or a menu item can open it.
* Shortcode: `[safari_popup id="123"]`, or `[safari_popup id="123" button="See the offer" auto="no"]` for a button that opens it.

**Frequency, schedule, devices, languages**

* Once per visit, once a day, every 7 days, every 30 days, every page view, or never again after it is closed.
* A quiet time after any popup is closed stops a popup from reappearing straight away.
* Start and end date and time in the site's timezone; ended campaigns stop by themselves, also behind a page cache.
* Desktop, tablet and phone targeting.
* A language per popup, detected from WPML, Polylang or TranslatePress (and Beaver Press). Page translators also translate popups set to every language.
* Priority decides which popup shows when several could. Only one ever shows at a time, and none opens over an Elementor popup.

**Design options**

* Six one-click colour sets (each keeps text, button and label contrast at 4.5:1 or better), or your own six colours.
* Button: solid, outline or underlined text. Frame: none, a fine line inside the edge, or a wide photo-mount border. Photo tone: natural, warm, soft or black and white. Left or centred text. Soft, strong or no shadow. Optional blur of the page behind.
* Entrances: rise, fade, settle, slide in from the side, drop in from above, or none.
* Square corners throughout.

**Behaviour**

* Close on a click outside, or only with the close button and Escape.
* Close by itself after a number of seconds, unless the visitor points at it, taps it or types in it.
* After a click or a sign-up, never open by itself for that visitor again.
* A small reopen tab after the popup is closed, which follows the visitor from page to page until used or hidden.

**Email sign-up form**

* Replace the main button with an email form (optionally with a first name), a required consent tick box and a link to the privacy policy.
* Sign-ups are kept in WordPress with the wording the visitor agreed to, listed under Sign-ups and downloadable as a CSV that opens in any spreadsheet and imports into mailing list services.
* Included in Tools → Export Personal Data and Erase Personal Data.
* A hidden bot trap and a limit of a few attempts per visitor address every ten minutes. Developers can pass new sign-ups to any service with the `safari_popup_signup` action.

**Analytics without personal data**

Daily counts of views, closes, clicks and sign-ups per campaign, with the click-through rate, a chart and a table. No IP address, user agent or identifier is stored with them; the public counting endpoint accepts a limited number of events per visitor address in ten minutes, tracked only as a short-lived salted hash. Statistics can be cleared per campaign or all at once.

**Built to stay out of the way**

* Assets load only on pages where a popup can appear: about 6 KB of CSS and 5 KB of JavaScript, gzipped. No jQuery, no framework, no external requests. The only web font is Montserrat (SIL Open Font License, included), downloaded only when a popup uses it.
* Native `dialog` element: focus moves into the popup, Tab stays inside, Escape closes, focus returns afterwards, the page behind cannot scroll, and the scrollbar width is kept so nothing shifts.
* Reduced-motion preferences are respected.
* Popups never appear inside the Elementor editor or the Customizer, and the plugin does not touch Elementor's own popups.
* Page caches (Beaver Press, WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed, SiteGround, Cache Enabler, Breeze) are purged when a popup changes.

== Installation ==

1. Upload the zip under Plugins → Add New → Upload Plugin, or unzip it into `wp-content/plugins/`.
2. Activate it. An inactive demonstration campaign is created for you.
3. Open Safari Popup Studio → Popups, edit the demo or create your own, and switch it on.

== Frequently Asked Questions ==

= How do I make a popup appear only on one page? =

Under Where, choose "Only the pages, posts and categories I choose" and tick the page. Or leave the rules alone and put the shortcode on that page.

= How do I open a popup from an Elementor button? =

Set the button's link to `#safari-popup-123` (the editor shows the exact address under Where). The Elementor Shortcode widget works too.

= Two popups qualify on the same page. Which one shows? =

The one with the higher priority number. Only one popup shows per page view.

= Does it set cookies? =

By default it uses the browser's local storage to remember when a visitor last saw each popup. You can switch to cookies under Settings. Either way only dates are stored.

= What happens when I delete the plugin? =

Its popups, settings and statistics table are removed, unless "Keep popups and statistics" is ticked under Settings or `SAFARI_POPUP_KEEP_DATA_ON_UNINSTALL` is defined as true in wp-config.php. Deactivating removes nothing.

== Screenshots ==

1. Cinematic Safari layout on desktop.
2. The same campaign on a phone, as a bottom sheet.
3. The editor with its live preview.
4. Popups list.
5. Analytics.

== Changelog ==

= 1.1.0 =
* New: Photo Card layout (light words on the photo, outlined button, can sit in the bottom left or right corner).
* New: email sign-up form, Sign-ups screen with CSV download, personal-data export and erase.
* New: six more ways to open a popup, including phone exit intent, inactivity, coming back to the tab, page count and time on site.
* New: design options (colour sets, button style, frame, photo tone, alignment, shadow, page blur, two entrances) and Montserrat typography.
* New: behaviour options (click outside, close by itself, never again after acting, reopen tab) and waiting for the cookie banner.
* New: rate limits on the public statistics and sign-up endpoints.
* Changed: square corners everywhere; the corner-rounding setting is gone.
* Changed: photo credits are off by default.
* Changed: the admin screens use WordPress's own list tables, tabs, buttons and settings table.

= 1.0.0 =
* First release.

== Photo credits ==

* Great Migration, northern Serengeti: Reginald Victor Runyoro, CC BY-SA 4.0.
* Male lion, Serengeti: Ankit Gita, CC BY 2.0.
* Acacia at sunrise, Serengeti: Daniel Zaas, public domain.
* Serengeti plains: Bjørn Christian Tørrissen, CC BY-SA 3.0.
* Ngorongoro Crater: Thomas Fuhrmann, CC BY-SA 4.0.
* Baobab, Tarangire: Jorge Láscar, CC BY 2.0.
* Mount Meru, Arusha: Arnold Tibaijuka, CC BY-SA 4.0.

All via Wikimedia Commons; the source links are under Safari Popup Studio → Settings.
