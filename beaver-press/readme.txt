=== Beaver Press ===
Contributors: digitalbeaver
Tags: safari, tourism, multilingual, translation, multilingual seo
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 3.2.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Multilingual SEO and AI translation built for safari and tourism websites: real language addresses, server-rendered translations, a visual editor.

== Description ==

Beaver Press makes safari and tourism websites multilingual: safari operators, tour companies, travel agencies, lodges, camps, hotels and destination companies. Travellers find each language in search, read pages written for them, and book in their language. Built in Tanzania, with East African tourism in mind; it follows your own site wherever you operate.

* **Safari & Tourism translation profile**: the AI is told it translates a safari and tourism business, writes natural, persuasive tourism language for international travellers, uses the established words for game drives, tented camps, walking safaris and the like, keeps lodge, camp, package and park names, and never invents prices, durations or sightings. Your own instructions come last and win.
* **SEO-friendly language addresses**: your language at the root (example.com/safaris/), the others under their code (example.com/fr/safaris/, /de/, /it/, /es/, /nl/...); optional translated slugs (/fr/safaris-en-tanzanie/) and translated prefixes; old addresses answer 301.
* **Server-rendered translated pages**: search engines and travellers get the translated HTML directly, no JavaScript needed.
* **AI-assisted translation, stored once**: Claude, ChatGPT, DeepSeek, Gemini, DeepL or any OpenAI-compatible endpoint. Each text is translated once per language and stored (translation memory: "Book now" is translated once and used everywhere). Visitors never cause AI requests.
* **Found in each language, not just translated**: per-language terms (game drive = Pirschfahrt everywhere) and the search words travellers really use, preferred in titles, headings and descriptions where the text already says the same.
* **Facts checked before anything is stored**: every translation must keep the original's prices, dates, times, durations, phone numbers, e-mail and web addresses, links, HTML and shortcodes (each language may write a number its own way); one that does not is refused and asked for again, so a wrong price never reaches the page.
* **Visual editor and manual translations**: click any text, attribute or image alt on the page and correct it. Automatic translation never overwrites your corrections.
* **Changed texts**: when you edit a sentence that has a hand-made translation, the translation is kept on the new sentence and marked outdated (Keep, Retranslate with AI, Edit).
* **Multilingual SEO**: a self canonical per language; hreflang plus x-default; translated title, meta description, Open Graph, image alt text and structured-data text; language sitemaps with complete, indexable pages only; pages not fully translated yet are shown in your language with noindex and a canonical to the original.
* **Works with Yoast SEO, Rank Math and SEOPress** (tested): one canonical, one hreflang set, language sitemaps added to their sitemap index, their noindex choices respected.
* **Gutenberg and Elementor** (tested), language switcher (shortcode, block, menu, floating), provider/model provenance for new translations, backup, export (JSON, CSV), import with dry run, restore, and a debug view for administrators.

Languages are the ones you add in Beaver Press. For a safari site the Overview suggests German, French, Spanish and Italian (the largest safari markets after English), then Dutch, Polish and Chinese where you already sell. Swahili and other languages work too, but international travellers rarely book a safari in Swahili.

Designed & built by Digital Beaver - https://digitalbeavertz.com/

== Installation ==

1. Install and activate Beaver Press (Plugins -> Add New -> Upload). It includes its translation engine.
2. Settings -> Beaver Press -> Languages: add your languages.
3. In the engine settings (Languages -> Automatic Translation), pick a provider, paste its API key, press Test connection and save.
4. Settings -> Beaver Press -> Instructions: the Safari & Tourism profile is active; add a sentence about your own business if you like (your instructions win).
5. Settings -> Beaver Press: press Translate site.

A site that used the separate TranslatePress plugin: deactivate it after installing Beaver Press. Languages, translations and settings stay as they are (same tables and options).

== Frequently Asked Questions ==

= Is each text paid for more than once? =

No. A text is translated once per language and stored; later visits read the stored translation. A later run only sends texts that are new or changed.

= Can visitors cause costs? =

Not with the visitor guard on (the default): only the site owner's actions send text to the provider.

= Will automatic translation overwrite my corrections? =

No. It only fills texts without a translation. A changed source sentence keeps your translation, marked outdated, until you decide.

== Theme requirements ==

* Page and post content must be printed with the_content() (page.php, singular.php or index.php with the loop). A theme without that shows plain pages empty in every language.
* Text that changes by date or number should keep the value apart from the fixed words in the theme markup (e.g. This month: <span>October</span>), or every new value becomes a new text to translate.
* Text written by a theme's JavaScript is not translated unless the theme passes it through translated strings.

== Known limitations ==

* Changed-text detection covers texts linked to a post; other changed texts get a new translation (the old one stays stored).
* WooCommerce compatibility: not tested / not part of this release scope.
* Google Search Console inspection has not been done (needs a public site).
* LibreTranslate is not available.
* Translations made before 2.6.0 have no recorded provider and are shown as "legacy (provider unknown)".
* A page never visited in a language is not yet known to be complete or noindex; the daily top-up and the progress check visit pages.

== Credits and licence ==

Beaver Press is free software under the GNU General Public License v2 or later; the licence text is in LICENSE.

The translation engine in engine/ is TranslatePress - Multilingual 3.4.1 (free edition), Copyright 2017 Cozmoslabs, licensed under the GNU General Public License v2 or later, included without changes. Source: https://wordpress.org/plugins/translatepress-multilingual/ (code: https://plugins.svn.wordpress.org/translatepress-multilingual/tags/3.4.1/). Its own licence and copyright notices, and those of the libraries it bundles, remain in its files. Beaver Press is not affiliated with or endorsed by Cozmoslabs. No code from paid editions is included.

== Changelog ==

= 3.2.2 =
* Language sitemaps list the translated home page again on a site at the domain root. Each language sitemap had listed https://example.com/ (the original home) instead of https://example.com/fr/: the engine's sitemap check reads the current request when an address has no path, and inside a sitemap request that check said yes, so the home address came back untranslated. Sites in a subfolder were not affected. Nothing else changes.

= 3.2.1 =
* New command `wp beaver-press missing [<url>...] [--all] [--languages=...] [--format=table|csv|json|summary] [--file=...]`: every text a page still misses, whole and exactly as the engine stores it, ready for an import script. The Pages tab keeps showing the first 5 (cut to 160 characters); filling a page from that list took several rounds. The page is opened as a visitor (a language that is not public yet: as an administrator, with a cookie held in memory only), so nothing is sent to a paid provider. The request is signed and grants nothing else.
* Quiet mode now also hides the banners of the notifications it removes (TranslatePress's Black Friday banner showed even with quiet mode on). Database-upgrade and error notices are untouched.
* Ready-page cache on Windows: when another request is reading the same page, the new copy is dropped instead of leaving a .tmp file behind.
* Translation engine updated to TranslatePress free 3.4.1 (from 3.3.7).

= 3.2.0 =
* Link previews in the right language: each page prints og:locale (its own language) and og:locale:alternate (the other published languages). A page shown in the original language because its translation is incomplete gets the original og:locale and no alternates. Skipped when Yoast, Rank Math, SEOPress, All in One SEO or The SEO Framework is active; a theme that prints its own turns it off with the beaver_press_og_locale filter. Codes without a country get the one Facebook expects ("ar" becomes ar_AR, "sw" sw_KE).
* Soft hyphens stay in visible text only. Shared strings had carried them into page titles, meta descriptions, JSON-LD and alt, title and aria-label attributes, where search results, previews and screen readers got them literally.
* Translated meta, Open Graph and Twitter descriptions over 160 characters end at their last full sentence that fits, Arabic question marks included (filter beaver_press_meta_description_max; 0 turns it off).
* The page cache also starts afresh when theme files change without a new theme version (checked at most once a minute; filter beaver_press_cache_watch_theme). Before, an edited template or stylesheet kept serving the old ready pages until the cache was cleared by hand.

= 3.1.1 =
* Saving a page or post no longer takes 25-40 seconds. The cron hook that warms the cache had the same name as the filter that switches warming on, so every save rebuilt pages inside the save, and the background job was never scheduled. Warming now runs in the background, as intended.

= 3.1.0 =
* Hosting check on the Overview (Health, "Check hosting"; `wp beaver-press hosting`): whether the site can reach itself, whether WordPress's scheduled tasks run or are late, and whether PHP may run a long request. Translate site, the top-up, form preparation and the ready-page warm-up all depend on these; a run no longer starts when the site cannot reach itself, and says why.
* When the site's public address does not work from its own server (common on shared hosting, behind Cloudflare or in containers), the server's own address is found and used for every request the site makes to itself; `BEAVER_PRESS_LOOPBACK_IP` in wp-config.php sets it by hand.
* Health shows how to run without the browser: a ready real-cron line for cPanel or crontab, and the WP-CLI commands.
* Suggested languages for safari sites on the Overview: German, French, Spanish and Italian (the largest safari markets after English), then Dutch, Polish and Chinese where you already sell; only those the site does not offer yet. Swahili is no longer suggested (it still works when you add it).

= 3.0.1 =
* Pause and Cancel now stop a run at once: a step that was fetching a page no longer writes "running" back over them, and two steps can never hold the run lock together.
* No text is paid for twice: the engine keeps a batch's texts locked for as long as our request can take (it let them go after 50 seconds), and each request may take longer for bigger batches.
* A batch that comes back cut off, unreadable or declined is split in halves and sent again; only a text that fails on its own is counted against, so one difficult text no longer leaves its whole batch untranslated.
* An empty provider account (Anthropic "credit balance is too low", OpenAI "insufficient_quota") stops the run with an alert instead of reporting "Finished" with nothing translated.
* Arabic, Persian, Hindi and other scripts' digits pass the facts check: a correct translation that writes the price in its own digits is no longer refused.
* Redo keeps the owner's translations carried onto changed texts, and tries texts given up on again; "Retranslate with AI" also tries a text given up on.
* Translated addresses keep WordPress's endings: the second page of a translated archive or post, its feed and comment pages no longer answer 404.
* A page shown in the original language while its translation is incomplete is no longer kept by other page caches (WP Rocket, LiteSpeed, Cloudflare), and those caches are told to drop a page when it becomes complete, so its noindex never outlives it.
* Ready pages are no longer emptied by WordPress's own records (embed caches written while a page renders).
* Security: the signed run header is never sent to another site when a page redirects; the shared BEAVER_PRESS_API_KEY constant is never used for a custom endpoint, and a saved key goes only to the address it was saved for; a settings import cannot switch the visitor guard off, and a changed custom endpoint drops its saved key.
* Claude Haiku 5.5 in the model list, with its price and effort setting. JSON replies wrapped in a sentence are read.
* Tests: a crashed test counts as failed (it used to count as passed).

= 3.0.0 =
* A mature, professional admin in WordPress's own colours: calm cards with hairline borders, one type scale and aligned figures; a quiet header (title, version, provider status, Translate site) with plain tabs.
* Overview: one figures strip; Languages as a table (complete pages with a thin bar and a Complete or pending label, texts left, a Translate link per row); Translate site as facts with its buttons in the card footer; Health in plain words.
* Settings: each setting a row, name and help on the left, the control on the right; one Save per card. Instructions: language boxes as label and field rows.
* Tools: settings history in plain words ("Switches (8), spending limit") instead of internal setting names; shorter descriptions throughout; the credit is one line.

= 2.9.1 =
* Better term suggestions: each term is sent with a sentence from your site that uses it, and the AI is told to keep exactly the meaning (no added "luxury", "photo" or "mountain hut"), to keep terms short, and to build longer terms from the base ones you already chose (private safari from safari). On DeepSeek the answers are steady: asking again gives the same words.
* The Terms and search words card shows "Unsaved changes" after suggestions or edits, and the browser asks before leaving the page unsaved.

= 2.9.0 =
* A modern look in WordPress's own colours: a header with the provider's state and the Translate site button, tabs with icons, and an Overview tab with four figures (languages, pages complete, texts left with the cost to finish, spent this month), one row per language with its progress and its own Translate button, the run with language chips and a summary, and a Health card.
* Settings: switches as on/off toggles in cards, grouped (Translation, Visitors, Alerts and extras).
* Pages: states as coloured labels, the per-language counts as filter buttons, a header row that stays in view.
* Admin notices from WordPress and other plugins now appear under the header instead of inside it.

= 2.8.0 =
* Terms per language: how each tourism term is translated, the same way on every page (game drive = Pirschfahrt); rows start from the Safari & Tourism terms, the AI can suggest the empty ones, you check and save. A batch that contains a term (also in the plural) is told to use exactly that translation.
* Search words per language: the phrases travellers type into a search engine (Tansania Safari, safari Tanzanie). The translator prefers that wording where a text already says the same, above all in titles, headings and descriptions, and never adds it otherwise. AI suggestions are a starting point to check in Search Console or a keyword tool.
* Search results (with and without results) and the page-not-found page are visited once per language by a whole-site run, so their fixed words are translated too; they never enter a language sitemap.

= 2.7.0 =
* Clearer settings screens: Translate site (a status line with languages, pages complete, provider connection and spend, then the run and usage), Settings (switches, costs and limits, forms, address prefixes) and Tools (backups, export and import, copy settings, settings history). Old links to a card still land on it.
* Each switch has its own row with a one-line description; the longer explanation is behind More.
* The model price and the spending limits are saved together in one Costs and limits form.
* Pages tab: 50 pages at a time with paging, and per-language counts (complete, texts missing, not visited) that filter the list; Translate and Check progress still act on every matching page.
* Address prefixes lists only prefixes with content (or one already translated); wide tables scroll inside their card, and nothing scrolls sideways on a phone.
* The status line is no longer repeated ("Finished: Finished."); a single translation profile is shown as a line.

= 2.6.3 =
* Every translation is checked for the facts of the original before it is stored: numbers (prices, dates, times, durations, phone numbers), e-mail and web addresses, and the site's shortcodes. Numbers are compared by value, so each language may write them its own way (3,550 / 3.550 / 3 550, 11 pm / 23 h, 19th century / XIXe siècle, Chinese number words); a translation that loses or changes one is refused and asked for again. Measured on 31,730 stored translations: no correct translation refused; 8 real errors found.
* The AI is told to keep negations and what is included, excluded, optional, private or one-way exactly as written, and to keep buttons, menu items, headings and image descriptions short.

= 2.6.2 =
* Safari & Tourism translation profile: one central definition of the industry context, tourism style, terminology, places, what must never change, per-language suggestions and the names rule (shown on the Instructions tab; further profiles can be added by filter). Sites with their own saved instruction and names rule keep them.
* Language links refresh at once when a page gets or changes its translated address (ready pages included).
* Language sitemaps list only public page addresses: no query-string, preview, admin or login addresses (query strings stay allowed with plain permalinks).
* A language without complete pages gets no sitemap entry (no invalid entry in an SEO plugin's index).
* Licence text (LICENSE) included; readme rewritten (limitations, theme requirements, engine source).

= 2.6.1 =
* Language sitemaps leave out pages the theme, an SEO plugin or WordPress marks noindex (read from the page as built: robots/googlebot meta or X-Robots-Tag). Tested with no SEO plugin, Yoast SEO, Rank Math and SEOPress.
* hreflang: versions not complete yet are also left out when the address has a query string (e.g. ?utm_source=).
* Provenance records the real type (page text or theme/plugin text); translations made before 2.6.0 show as "legacy (provider unknown)", nothing is back-filled.
* Visual editor: the engine's "Extra Translation Features / Upgrade to PRO" box removed (nothing unlocked).
* Audit: flags texts that come back every day and short sentences with a month inside; upgrade/fresh-install check script.

= 2.6.0 =
* SEO and address audit script for disposable copies (tests/audit): canonical, two-way hreflang, x-default, html lang, translated title and description, links, slugs and 301s, 404s, sitemaps, mobile, permalink change, default theme, Elementor, Gutenberg.
* hreflang x-default on by default (original language). Pages not complete yet: canonical and og:url point to the original, no hreflang. Ready copies refreshed when a page becomes complete or not; records start afresh after a theme switch. Old translated addresses redirect after a permalink change.
* Image alt text translated (not counted for page completeness).
* Translations backup, export (JSON, CSV) and import with validation, dry run and duplicate count; manual translations never replaced unless chosen; automatic backups before import, restore and Redo; restore. WP-CLI: export, import, backup, backups, restore.
* Provenance per translation (provider, model, status, source hash, times). A changed original keeps its manual translation, marked outdated, listed under Changed texts with Keep, Retranslate with AI and Edit.
* Works next to Yoast SEO, Rank Math and SEOPress: language sitemaps served and added to their sitemap index when WordPress's sitemaps are off; no duplicate canonical, title, description or hreflang.
* Debug mode for administrators (?bp_debug=1, admin-bar link): every text with its translation and provenance, page checks, provider and cache state; never shows keys.

= 2.5.0 =
* Translated address prefixes: /fr/circuits/... instead of /fr/tours/..., per language and per post type or taxonomy (Address prefixes card, shown when translated addresses are on). Archives, their pages, terms, links, canonical, language links and sitemaps follow; old addresses get a 301. Nothing changes until the prefixes are saved; Draft fills the boxes from stored translations (or the engine). A prefix that is a page's address, another prefix or a language code is refused. Languages not written in Latin letters keep the original addresses.

= 2.4.0 =
* Alerts: when the provider refuses (key rejected or missing, no credit, DeepL quota used up) or the spending limit is reached, a notice shows on every wp-admin screen for administrators and one email goes to the site's admin address (switch on the Set-up card). Both clear after the next successful request.
* Prices built in for DeepSeek (deepseek-flash, deepseek-v4-pro and the old names), so usage and estimates show real cost; DeepSeek's default model is now deepseek-flash.
* Spending limit in money: stop at a set amount per day and per month (runs, the daily top-up and the AI buttons). Usage is kept for 62 days.
* Pages tab: open an incomplete page's cell to see which texts are missing; a text that comes back every day (a changing number or date) is flagged.
* Settings history: the last 10 copies of the settings, kept after each save, with Restore. API keys, translations and the language list are never in a copy.
* Tests: one shared start (tests/bootstrap.php) puts the settings back however a test ends.

= 2.3.0 =
* Names to keep: the AI sorts names with one written rule ("How to decide", built in and editable) instead of word lists. Suggest with AI tags every name keep or translate; nothing changes until the suggestions are applied and saved.
* New stays and destinations are sorted by the same rule in the daily run (only new names; switch on the card). Names the owner has saved are never changed.
* Find names I missed: proper names in the site's texts that are not on the card, offered for "Your own names".
* Search box on the card, with Tick shown / Untick shown.
* Fixed: group titles on the card could show the engine's hidden markers (#!trpst#...) after the name cache was rebuilt during a page view.

= 2.2.0 =
* Automatically translate slugs: turning it on gives every existing post, page, custom post type and category its address in each language in the background (languages in non-Latin scripts keep the original address).
* Daily top-up: pages that lost their complete state without an edit are finished at night (only the missing texts; switch on the Set-up card; wp beaver-press topup).
* The engine's usage-data opt-in is never offered and never sends anything.
* A provider with no credit (HTTP 402) stops a run, like a refused key.

= 2.1.0 =
* Languages tab inside Beaver Press (the engine's screens, with the Beaver Press header); the Review tab removed (edits in the visual editor).
* Beaver Press screens in the same design as the Languages screens.
* Faster: pages in the original language are kept ready too, ready pages are built again in the background after a change (also wp beaver-press cache-warm), and editors browsing the site no longer start paid translations.
* Fixed: language links on pages not yet complete carried an internal marker; a run could stop on another provider's error.

= 2.0.0 =
* One plugin: the translation engine is included (engine/, TranslatePress free 3.3.7, unchanged). The separate plugin is no longer needed.
* Its name, logo, website links and sales notices removed from wp-admin; its menu is Settings -> Languages.
* tools/update-engine.sh to bring in new engine releases, tested.

= 1.14.1 =
* The run no longer empties the ready pages; enter model prices for estimates; tests included.

= 1.14.0 =
* Instructions generated for every language; master instruction; names to keep chosen by group and one by one.

= 1.13.0 =
* Forms in the visitor's language: messages after sending and the visitor's confirmation email; emails to you stay in the original language.

= 1.12.0 =
* Export and import settings (never the API keys) to set up another site in a minute; also from WP-CLI.

= 1.11.0 =
* WP-CLI: wp beaver-press status, estimate, run, resume, pause, cancel, check, pages, draft-addresses, topup, cache-clear, cache-warm.

= 1.10.0 =
* Language sitemaps in WordPress's sitemap: every complete page in each language, at its translated address.

= 1.9.0 =
* Translated page addresses per language (/fr/a-propos/), drafted from translated titles, editable, old addresses 301; switch in Settings -> Beaver Press.

= 1.8.1 =
* Adding and removing languages: no limit in practice, new languages get suggested instructions and show as "not translated yet", removed languages are skipped and cleaned up.

= 1.8.0 =
* Instructions tab: your own translator instructions for the whole site and per language (suggestions included), Try it, the full prompt, Redo a language.

= 1.7.0 =
* Pages tab: every page's progress per language, translate chosen pages, free progress check; the run shows the page it is on.

= 1.6.0 =
* Visitors see a translated page only when it is complete; until then the original page with a short note, left out of hreflang and suggestions.

= 1.5.0 =
* Language suggestion bar in the visitor's own language, remembered; optional first-visit redirect (off by default, never for search engines).

= 1.4.0 =
* Fast language switching: the other language is fetched when a visitor reaches for the switcher, and fully translated pages are kept ready for visitors (emptied on any change).

= 1.3.0 =
* Translator role: the visual editor and a Review-only Translations page, nothing else; administrators keep full access.

= 1.2.0 =
* Structured data (JSON-LD) translated on translated pages: names, descriptions, headlines, FAQ questions and answers; prices, dates and links unchanged.

= 1.1.0 =
* Auto-update: published or updated content is translated in the background in every started language (only new text is sent); switch in Settings -> Beaver Press.

= 1.0.2 =
* Model dropdown filled by "Load models"; clearer names rule (spelling kept, generic words translated).

= 1.0.1 =
* Numbers on translated pages formatted as on the default-language pages (one text per sentence); estimate counts languages not visited yet.

= 1.0.0 =
* Quiet mode for TranslatePress's admin; branding; readme and icons.

= 0.9.0 =
* Page titles, meta description, Open Graph and Twitter tags translated.

= 0.8.0 =
* Review tab: filter, edit, approve, re-translate, kept-in-original list.

= 0.7.0 =
* Usage and token tracking, estimate before a run, run budget, daily limit respected.

= 0.6.0 =
* Settings -> Beaver Press with the Translate-site run.

= 0.5.0 =
* Glossary from the site's names plus an own list.

= 0.4.0 =
* Visitor guard.

= 0.3.0 =
* Batch translation with per-string checks.

= 0.2.0 =
* Engine with one switcher for Claude, ChatGPT, DeepSeek, Gemini, DeepL and custom models.

= 0.1.0 =
* Extra-languages setting, encrypted key store, provider layer.
