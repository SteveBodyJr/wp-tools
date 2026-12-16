# Beaver Pages 0.4.1

A light visual page editor for hand-coded WordPress sites. It works on the finished page, so a theme needs no changes.

Open it: the menu **Beaver Pages** (all pages, new pages), or **Edit with Beaver Pages** in the black bar at the top of any page, in the page lists and on the Edit screen. Another name: `BEAVER_PAGES_NAME` in beaver-pages.php.

## What it does

- Click any words on the page and type. Click a photo to change it. Links, lists and settings are in the panel on the right.
- Move, hide, copy or delete sections. Add sections (drag a tile onto the page, or click it).
- New pages from five plans: trip, place, landing page, guide, empty.
- Everything is a draft until **Publish**. The last publish can be undone (five are kept).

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
| `_beaver_pages_history` | what the last five publishes replaced |

Filters: `beaver_pages_sections` (more section types: `label`, `group`, `sub`, `start`, `render`), `beaver_pages_starters`, `beaver_pages_look`. Action: `beaver_pages_published`.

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
- A widget that crashes takes only its own section away; its scripts and styles are printed at the end of the page.

## New in 0.4

- **Saved sections** (`class-saved.php`, option `beaver_pages_saved`): always used as a copy. "Copy to another site" makes one line of text (`BEAVER1:...`); the other site loads the photos from their addresses (WordPress's own safe loader, images only), finds tours and places by the name in their link, and turns links of the old site into its own. An enquiry form never keeps the other site's WhatsApp number or email.
- **Enquiry form** (`class-ask.php`, section `ask`): posts to `admin-post.php`, no key and no script, so it works on cached pages. With att-core it uses `att_core_save_inquiry()` and its emails; without it the private type `bp_enquiry`. Limits: hidden trap field, 3 links, 20 messages in ten minutes from one address. WhatsApp number: theme setting `company_whatsapp` or the filter `beaver_pages_whatsapp`.
- **Google** (`class-head.php`): change keys `head~title` and `head~desc` in the normal change list. Also written to `seo_meta_title` / `seo_meta_description` when the theme has them; a later change in wp-admin wins.
- **Icons**: field type `icon`. A value is a name (`tent`) or name and drawing (`tent|M3 20...`), checked by `Beaver_Pages_Engine::clean_value()`. The library `assets/icons.json` (Tabler Icons, MIT, see `icons-license.txt`) is read by the editor only.

## Speed (measured 16 Dec 2026, same small page on a safari site, Elementor 4.1.4)

| | Elementor | Beaver Pages |
|---|---|---|
| Extra files for a visitor | 15 | 0 |
| Extra CSS and JavaScript | 288 KB | about 5 KB, inside the page |
| Opening the editor | 19.2 MB, about 7 s | 1.4 MB, about 2 s |

Keep it so: no JavaScript for visitors, no new file in the page head, heavy things in the editor only when asked for (`library()` in `editor.js`).
