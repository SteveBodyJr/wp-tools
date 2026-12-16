=== Beaver Pages ===
Contributors: digitalbeaver
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 0.4.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A light visual page editor for hand-coded WordPress sites.

== Description ==

Click the words or photos of any page to change them, move or hide its sections, add new ones in the site's own look, and make new pages. Works on every theme that prints its page inside <main>, or between a header and a footer. Pages without changes cost visitors nothing.

== Installation ==

1. Plugins > Add New > Upload Plugin, choose beaver-pages.zip, then Activate.
2. Open the menu Beaver Pages, or press "Edit with Beaver Pages" in the bar at the top of any page.

Deactivating shows every page as the theme makes it. Pages made with the plugin keep their words and photos as a simple page until it is active again.

== Changelog ==

= 0.4.1 =
* Changing one text never changes another: words are only changed at their source when they stand once on the page and are a whole text there.
* Changing the main heading asks whether the page itself (menus, cards, Google) is renamed too.
* After a theme update, hidden sections and changed words are found again by what is in them, not by their place.
* More than 60 sections on a page (now up to 200). What does not fit is refused with a message, never cut off.
* Changes of words that are not on the page at the moment of publishing (a greeting of the evening) are kept.
* Questions and answers changed here are also changed in the data for Google (FAQ).
* Enquiry form: says which email gets the messages, and only forms that are on a page are answered. The limit also holds for many at the same moment.
* Words written in wp-admin on a page without sections become its first section.
* Photos from another site are never loaded from addresses inside the server's network, also not after a redirect.
* New pages have one <main>, also in themes that open it in header.php.
* Very long pages open in seconds in the editor instead of running out of time.

= 0.4.0 =
* Saved sections: keep a section and use it on any page, or copy it to another site with its photos.
* Enquiry form section with a WhatsApp button, without JavaScript. Enquiries go to the site's own list and emails, or to Beaver Pages > Enquiries.
* Title and description for Google, with a preview.
* Icon library with a search (733 icons). The page holds only the ones it uses.

= 0.3.1 =
* Visitors download no extra file: the few styles a page uses are in the page itself.
* Editor about twice as light: the photo library loads when the first photo is chosen.
* 17 rare problems fixed: cut-off saves, block themes, search and replace of the address, embeds in other sites.

= 0.3.0 =
* Own menu, logo and WordPress colours.
* Safer saving: two people on one page, private and password pages, undo.
* Widgets in sections get their scripts and styles.
