=== Beaver Pages ===
Contributors: digitalbeaver
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 0.5.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A light visual page editor for hand-coded WordPress sites.

== Description ==

Click the words or photos of any page to change them, move or hide its sections, add new ones in the site's own look, and make new pages. Works on every theme that prints its page inside <main>, or between a header and a footer. Pages without changes cost visitors nothing.

== Installation ==

1. Plugins > Add New > Upload Plugin, choose beaver-pages.zip, then Activate.
2. Open the menu Beaver Pages, or press "Edit with Beaver Pages" in the bar at the top of any page.

Deactivating shows every page as the theme makes it. Pages made with the plugin keep their words and photos as a simple page until it is active again.

== External services ==

Only when an administrator connects an AI service and somebody presses "Rewrite" (or tests a key): the texts to rewrite, the names of the site, the page and the section, and the instructions are sent to the connected service (Anthropic, OpenAI, Google, DeepSeek, Mistral, xAI, Groq, OpenRouter, or the address typed in). Their own terms apply.

A video or map that somebody puts in a text is loaded by the visitor's browser from YouTube (youtube-nocookie.com), Vimeo, Google Maps or OpenStreetMap.

== Changelog ==

= 0.5.2 =
* Videos and maps work in texts: paste the address of a YouTube or Vimeo video or a Google map on a line of its own, or the embed code. Before, they were saved but not shown.
* The editor says so when an embed of another site is not shown to visitors.
* Security: the confirmation email of the enquiry form goes to one address at most twice a day, so the form cannot be used to fill a stranger's mailbox. Every enquiry is still kept and sent to the owner.

= 0.5.1 =
* Security: a person without the right to use code could change a line inside a script that an administrator had put in a page. Closed.
* Security: a section pasted from another site is cleaned for administrators too. Its photos have a size limit and are loaded from the checked address only.
* A section whose plugin was switched off for a while, or whose content type had only one post left, was deleted from the page at the next save. It stays now and comes back by itself.
* Enquiry form: better limits against floods, real visitors behind Cloudflare are no longer blocked together, emails that fail are tried again and wp-admin says so, and the WordPress tools for personal data find the enquiries.
* Pages with tour, lodge or article cards are cleared from the cache when one of those changes, so prices stay right.
* Changes that could not be saved (power cut, no connection) are kept in the browser and offered the next time.
* The undo copies are no longer loaded for visitors.
* When the browser was closed right after Publish and somebody then typed the old words again in wp-admin, the page kept showing the published words. Fixed.
* A page that the theme or a redirect plugin sends to another page says so in the editor, with a button to edit that other page.
* Big sites: every page can be found, not only the newest 500. Photos are looked up with one question to the database.
* The daily limit for AI also holds when many people click at the same moment.
* Taking a page off the site warns when it is in a menu, is the privacy policy or is used by the shop.

= 0.5.0 =
* New look: one bar at the top and the page in nearly full width. The settings can be closed for the full width.
* Rewrite: an AI writes other versions of a text or of a whole section. Choose who writes (safari expert, local host, mountain guide and others, or your own voice), what to change, and add your own wish.
* Several AI services can be connected. When one fails, the next one takes over.
* Publish says which new words have no translation yet (Beaver Press, TranslatePress).
* Earlier versions: look at the page as it was before each of the last five publishes, and bring one back.
* The enquiry form asks for an email address before the page is published.
* Photo for shared links (WhatsApp, Facebook). A photo without a description asks for one.
* The list of pages shows tours, articles and projects too, with filters.
* Prices and days on Elementor trip cards, and words of guests in review widgets, are no longer offered for editing.
* Pages made with Elementor no longer get extra revisions.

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
