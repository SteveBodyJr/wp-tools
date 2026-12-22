# Beaver Pages 0.5.2

A light visual page editor for hand-coded WordPress sites. It works on the finished page, so a theme needs no changes.

Open it: the menu **Beaver Pages** (all pages, new pages), or **Edit with Beaver Pages** in the black bar at the top of any page, in the page lists and on the Edit screen. Another name: `BEAVER_PAGES_NAME` in beaver-pages.php.

## What it does

- Click any words on the page and type. Click a photo to change it. Links, lists and settings are in the panel on the right.
- Move, hide, copy or delete sections. Add sections (drag a tile onto the page, or click it).
- New pages from five plans: trip, place, landing page, guide, empty.
- **Rewrite** on every text: an AI writes other versions in the voice you choose, you pick one.
- Everything is a draft until **Publish**. The page as it was before each of the last five publishes can be looked at and brought back.

## Put it on another site

1. With Beaver Updates on the site: Tools > Beaver Updates > Install, then Activate. Without it: upload the zip from [Releases](https://github.com/SteveBodyJr/wp-tools/releases), or copy this folder to `wp-content/plugins/` and activate it.
2. Open any page in the editor. The first time, it reads the site's fonts, colours, buttons and spacing from the homepage (kept in the option `beaver_pages_look`). After a redesign: Page > *Match the site's look again*.

Needed: PHP 8.0, and a theme that prints its page inside one `<main>`. The children of `<main>` are the sections.

## How it works

1. `template_include` runs the theme's own template through `templates/wrap.php`, only for pages that have changes (or are open in the editor). `class-html.php` finds the sections, texts, links and photos in the HTML; `class-page.php` puts the changes on it. Pages without changes are not touched.
2. A change is saved with a fingerprint of the coded words. When the theme's words change later, the old change stops applying. Sections of one kind and equal words in one section have a number in their key; `Page::rekey()` finds them again by what is in and around them (`secs`, `c`).
3. Where words really live: the child themes' page fields (`<prefix>_field_index()` engine, any prefix) are found by themselves and saved as ACF saves them. Other texts are looked for in the page's own text and fields, and changed there when they stand once on the page and are one whole piece of text in exactly one place. The page's own name changes only when the person says so. The rest is kept in the post meta `_beaver_pages`.
4. Cards that show another post (tours, places, lodges) are not edited here: a click says which page they come from.
5. Added sections are plain markup (class `bpx`), styled by `assets/sections.css` (visitors get only the rules the page uses, inside the page: `class-css.php`) with the measured look as `--bx-*` variables.

| Post meta | |
|---|---|
| `_beaver_pages` | `{x: changed words, layout: order and hidden, blocks: added sections, secs: what was in each section}` |
| `_beaver_pages_draft` | not published yet |
| `_beaver_pages_history` | before 0.5.1: what the last five publishes replaced. Now the option `beaver_pages_history_<page>`, which visitors never load; moved when the page is opened or published |
| `_beaver_pages_text` | mark of the text this plugin wrote into the WordPress text box, to notice words typed there another way |

Filters: `beaver_pages_sections` (more section types: `label`, `group`, `sub`, `start`, `render`), `beaver_pages_starters`, `beaver_pages_look`, `beaver_pages_languages`, `beaver_pages_untranslated`, `beaver_pages_voices`, `beaver_pages_ai_daily`, `beaver_pages_mails_an_hour`, `beaver_pages_visitor_ip`. Actions: `beaver_pages_published`, `beaver_pages_clear_cache` (number of a page whose saved copy is old).

## Limits

- Only single pages, posts and tours. Not the menu, the footer, archives or the blog list.
- The first section of a coded page stays first.
- Added sections and the words kept in `_beaver_pages` need the plugin to stay active. Words saved in fields stay without it.

## Safety rules in the code

Keep these when changing the plugin:

- Every save checks the login key and the right to edit that page; the look of the site needs the right to publish pages.
- Words are printed as plain words. New words that hold `<` or `>` are never written into a theme field. Only people with WordPress's `unfiltered_html` right keep embeds in a text.
- Sections on a page with a password stay behind the password. Cards and days of a tour with a password are not shown.
- Publishing keeps a private page private and a planned page planned.
- A draft has a mark (`rev`): a save from an older tab or another person is refused (409 `newer`) until somebody chooses. Saves of one page wait for each other (`Store::alone`).
- Undoing a publish asks first when the same content was changed later in wp-admin (409 `later`).
- A save without its content (cut-off request) is refused (400 `lost`); it never empties a draft.
- A page made here also stores its words as simple HTML in the page text: site search finds it, and the words stay when the plugin is off.
- Saved data keeps addresses and letters readable (`Store::JSON`), so search-and-replace of the domain works.
- Every class name, address and attribute that comes from saved data is cleaned when printed, also in fields with fixed choices.
- Nothing is cut off quietly: what does not fit sets `Store::$cut` and the save is refused (400 `many`).
- Words are changed at their source only when `own` (once on the page) and a whole piece of text there. A heading never renames the page without the answer `name`.
- A change whose words are not on the page now waits 180 days (`g`).
- An enquiry is taken only for a form that is on that page.
- An enquiry form without an email address is not published (400 `mail`).
- Pages of Elementor, Beaver Builder and Bricks: the WordPress text box is never written, or every publish would push one of their revisions out.
- AI keys are stored encrypted and never sent to the browser; only an administrator can save or test them. What an AI answers is cleaned like typed text and is never stored by itself.
- A text is changed at its source only where visitors read it as words (`Store::covered()`): never inside a tag, comment, script, style or shortcode. Somebody without `unfiltered_html` never changes a stored text that has a script or style in it.
- A section whose type is not there now (its plugin or theme is switched off) stays stored as it was. Never drop it: the next save of another section would delete it from the site.
- What comes from another site ("Paste from another site") is cleaned for everybody, also for administrators. Its photos: only from outside the server, at most 20 MB and 60 million pixels, from the address that was checked.
- Limits are counted before the work is done, inside `Store::alone()`, after `Store::fresh()`.
- The key of an own AI service is forgotten when the address points to another server.
- A widget that crashes takes only its own section away; its scripts and styles are printed at the end of the page.

## New in 0.5.2

- **Videos and maps** (`class-embed.php`): an address alone on its line, pasted embed code or `[embed]`, from YouTube, Vimeo, Google Maps and OpenStreetMap. Another service: filter `beaver_pages_embed`. The pasted code is never printed: a new iframe is written with the checked address. Short links (`maps.app.goo.gl`) stay text.
- **Confirmation emails**: at most 2 a day to one address (filter `beaver_pages_thanks_a_day`). The other forms of att-core have no such limit.

## New in 0.5.1

- **Enquiries**: at most 20 messages in ten minutes from one connection (a whole IPv6 line counts as one; visitors behind Cloudflare or the server's own front are told apart). Over 60 in an hour for the site: kept in the list but not emailed, with one email that says so. Over 600: refused. An email that does not go out is tried again after ten minutes, one hour and six hours, and wp-admin shows a notice. Tools > Export / Erase Personal Data finds enquiries by email address.
- **Cards and caches** (`class-cache.php`): when a tour, lodge or article changes, the cached pages that show its card are cleared too (LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, Cache Enabler).
- **Rescue copy** (`editor.js`, `rescue()`): what is not saved yet is kept in the browser and offered the next time the page is opened.
- **Big sites**: lists hold the newest 500 of each kind; the search asks the server for the rest.
- **Old words typed again in wp-admin** (`Store::typed_again()`): a change that was also made in the text itself is dropped when a later save in wp-admin brings the old words back.
- **Redirected pages** (`sentOn()` in `editor.js`): the editor says where visitors are sent, and offers that page.
- **Take off the site** asks first when the page is in a menu, is the privacy policy or is used by the shop.

## New in 0.5

- **Rewrite** (`class-ai.php`, `class-voices.php`, `assets/rewrite.js`; settings: `assets/ai.js`, option `beaver_pages_ai`). Services: Claude, ChatGPT, Gemini, DeepSeek, Mistral, Grok, Groq, OpenRouter and any other that works like ChatGPT. They are asked in the order of the settings; the next one takes over when one is down, slow (30 seconds), full, out of credit or gives a useless answer. One that failed rests for 1 to 10 minutes. Keys of Beaver Press and Beaver AI Chat are used too, unless that is switched off.
- A rewritten text is compared with the old one: numbers, prices, links and email addresses that are gone or new are shown with the version. Limits: 20 a minute for one person, 500 a day for the site.
- What goes to the service: the texts, the names of the site, the page and the section, the voice and the wish. Nothing about visitors or the person who writes.
- **Voices**: 14 ready ones; own ones from a description, an example, or the words of the site itself.
- **Translations** (`class-lang.php`): with Beaver Press or TranslatePress, Publish says which new words have no translation yet.
- **Share photo**: change key `head~image`, printed as `og:image` and `twitter:image`.
- **Screens**: one bar at the top, the page in (nearly) full width. The left panel lies over the page; the settings at the right can be closed (kept in the browser, `bp-side`).

## New in 0.4

- **Saved sections** (`class-saved.php`, option `beaver_pages_saved`): always used as a copy. "Copy to another site" makes one line of text (`BEAVER1:...`); the other site loads the photos from their addresses (WordPress's own safe loader, images only), finds tours and places by the name in their link, and turns links of the old site into its own. An enquiry form never keeps the other site's WhatsApp number or email.
- **Enquiry form** (`class-ask.php`, section `ask`): posts to `admin-post.php`, no key and no script, so it works on cached pages. With att-core it uses `att_core_save_inquiry()` and its emails; without it the private type `bp_enquiry`. Limits: hidden trap field, 3 links, and those under "New in 0.5.1". WhatsApp number: theme setting `company_whatsapp` or the filter `beaver_pages_whatsapp`.
- **Google** (`class-head.php`): change keys `head~title` and `head~desc` in the normal change list. Also written to `seo_meta_title` / `seo_meta_description` when the theme has them; a later change in wp-admin wins.
- **Icons**: field type `icon`. A value is a name (`tent`) or name and drawing (`tent|M3 20...`), checked by `Beaver_Pages_Engine::clean_value()`. The library `assets/icons.json` (Tabler Icons, MIT, see `icons-license.txt`) is read by the editor only.

## Speed (measured 16 Dec 2026, same small page on a safari site, Elementor 4.1.4)

| | Elementor | Beaver Pages |
|---|---|---|
| Extra files for a visitor | 15 | 0 |
| Extra CSS and JavaScript | 288 KB | about 5 KB, inside the page |
| Opening the editor | 19.2 MB, about 7 s | 1.4 MB, about 2 s |

Keep it so: no JavaScript for visitors, no new file in the page head, heavy things in the editor only when asked for (`library()` in `editor.js`).
