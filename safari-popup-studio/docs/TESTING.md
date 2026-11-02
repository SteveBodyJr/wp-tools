# Safari Popup Studio: test report

Tested 1 November 2026 on the local XAMPP server: WordPress 7.0, PHP 8.2.12
(syntax also checked with PHP 8.3.6), headless Chromium (Playwright 1.62).

| Site | Role | Notes |
|---|---|---|
| ACE Destinations (`localhost/ace-destinations-wp`) | Target site | African Travel Tour theme + ACE child, Beaver Press active, no Elementor. Plugin installed and the ACE campaign is live. |
| bp-test-wp (`localhost/bp-test-wp`) | Elementor and cache test site | Elementor 4.1.4, Beaver Press page cache, TranslatePress engine with `/es/`. Installed from the release zip with WordPress's own `Plugin_Upgrader`, then uninstalled again. |

Database backups taken before installing:
`~/backups/ace_destinations_wp-pre-popup-studio-2026-11-01.sql.gz`,
`~/backups/bp_test_wp-pre-popup-studio-2026-11-01.sql.gz`.

## Results

### ACE Destinations, as an anonymous visitor (24 checks)

| Check | Result |
|---|---|
| CSS and JS load on pages where the popup can appear | Pass |
| Stays closed before the 6-second delay, then opens (desktop) | Pass |
| Native modal dialog, labelled, focus moves inside, page scroll locked, close button labelled | Pass |
| Tab stays inside the dialog | Pass |
| Escape closes; scroll unlocks | Pass |
| Click outside closes | Pass |
| X button closes; focus returns to the page | Pass |
| Does not reopen after reload (once every 7 days) | Pass |
| Site navigation works after closing | Pass |
| "Explore our services" goes to /services/; popup does not reappear there | Pass |
| "Partner With ACE" goes to /contact/ | Pass |
| Excluded pages (Contact, Photo credits) get no popup and no CSS/JS | Pass |
| Included page (Packages) gets the popup | Pass |
| Phone 390×844: bottom sheet, full width, 44 px close button visible; tap X closes | Pass |
| Tablet 820×1180: opens | Pass |
| Analytics recorded exactly what the test did: 7 views, 4 closes, 2 clicks | Pass |
| Layout shift | 0 from the popup. The page scores 0.0197 from the ACE hero settling at 0.9 s, before the popup exists. |
| JavaScript errors | None |

### Elementor site (33 checks)

Priority (only the higher of two homepage popups opens, and the lower one does
not follow after closing); future-scheduled, ended, switched-off and
Spanish-only popups absent on the English page; Spanish-only popup present on
`/es/`; scroll trigger at 30 %; once per session; exit intent on desktop;
"never again after closing"; phone-only popup absent on desktop and present on
a phone; Minimal corner card non-modal (page scrolls, not locked, sits 20 px from
the corner, Escape closes); Elementor Shortcode widget button with `auto="no"`;
Elementor button linked to `#safari-popup-ID`; CSS selector trigger; direct
link with the hash; one popup at a time; no popups inside Elementor's editor
preview; Elementor's frontend script initialised on an Elementor Canvas page;
a link inside one popup to another swaps them (scroll lock kept); an ended
popup left on a stale cached page cannot be opened by a link; the corner card
does not take keyboard focus. All pass. No JavaScript errors.

### Admin, REST and lifecycle (18 checks + ACE editor)

| Check | Result |
|---|---|
| Activate from the Plugins screen; inactive demo campaign created once | Pass |
| ACE campaign created entirely in the editor (all tabs, Media Library modal opens) and saved exactly | Pass |
| Live preview for all seven layouts at desktop and phone sizes | Pass (screenshots) |
| Preview link opens even a switched-off popup at once, records no statistics, and does nothing for logged-out visitors | Pass |
| Switch on / off, duplicate (inactive copy), delete | Pass |
| Delete with a bad nonce refused (403); logged-out visitor cannot run actions | Pass |
| REST: inactive popup 404, unknown event 400, stats route 401 for visitors, valid event 204 | Pass |
| Analytics chart tooltip; clear statistics for one popup | Pass |
| Cookie storage mode writes `sps_<id>` cookies and no local storage | Pass |
| Master switch off removes every popup and its assets; back on restores them | Pass |
| Deactivate prints nothing; reactivate keeps every popup and adds no second demo | Pass |
| Uninstall removes popups, meta, 3 options and the statistics table | Pass |
| Uninstall with "Keep data" ticked removes the files and keeps the data | Pass |
| Page cache (Beaver Press) is flushed after popup changes | Pass |
| PHP notices with `E_ALL`: 107 renders (every layout, preview and live, 5 front-end requests, all 6 admin screens) | 0 notices |

## Independent code review

A separate review pass found no security problems (capability + nonce on every
action, prepared SQL, escaped output, validated REST input) and ten
correctness issues, all fixed and re-tested:

1. Cached pages now gain or lose a popup on time: a page-cache purge is
   scheduled for each popup's start and end, and click openers check the schedule.
2. The blog posts page can be included or excluded.
3. A link from one popup to another swaps them instead of closing both.
4. The corner card no longer takes focus or pulls it back on close.
5. A popup finishing its close animation can no longer undo the next popup's scroll lock.
6. Scroll trigger at 100 % allows a 2 px tolerance (zoom, high-DPI screens).
7. Analytics day labels use the site timezone (sites at UTC+12 and beyond).
8. The event route only counts live popups (not scheduled or ended ones).
9. Impossible dates (31 February) are refused instead of rolling over.
10. `auto="no"` on the shortcode no longer disables a selector trigger.

The schema version option is now autoloaded.

## Update, 1 November 2026: square corners and the Photo Card

Two changes after the first report, both tested on ACE:

- **Square corners.** The corner-rounding setting is gone and every part of
  the popup and the admin screens has square corners. On the live ACE popup,
  0 elements have a rounded corner (desktop and phone).
- **Photo Card, a seventh layout.** The photo fills the card under a flat tint,
  with light words, a full-width outlined button and a plain close cross. It can
  sit in the centre or in the bottom left or right corner. The ACE campaign now
  uses it in the bottom-left corner with serif headings.

| Check | Result |
|---|---|
| ACE desktop 1440x900: card 560 px wide, 20 px from the bottom-left corner, not modal, page not locked, focus not taken | Pass |
| Page scrolls while the card is open; Escape closes | Pass |
| Click outside closes the corner card | Pass |
| ACE phone 390x844: card 12 px from the edges, X closes | Pass |
| Editor: Photo Card thumbnail, placement field shown only for Minimal and Photo Card, preview right for centre, bottom left and bottom right | Pass |
| PHP notices with `E_ALL`: 179 renders (all seven layouts x 3 placements x preview/live, front end, admin) | 0 notices |
| JavaScript errors | None |

ACE statistics were cleared again after these tests.

Screenshots were retaken after the change, except `admin-analytics.png`,
`elementor-canvas-page.png` and `minimal-corner-card.png`, which still show
the earlier rounded corners.

Still to note: on ACE the corner card sits over the left part of the cookie
banner until the visitor closes one of them.

## Update, 1 November 2026: Montserrat typography

A fifth typography choice, Montserrat (bold headline, spaced capitals, the
same treatment as the Savanna Safaris site), with the font bundled in
`public/fonts/` under the SIL Open Font License (`OFL.txt`). The ACE campaign
now uses it.

| Check | Result |
|---|---|
| ACE desktop and phone: headline 700, text 400, label and button 600, all in the bundled Montserrat | Pass |
| Font downloaded only when a popup uses it (editor: no request until Montserrat is chosen) | Pass |
| A theme that registers only some Montserrat weights cannot change the popup: ACE's child theme registers weight 800 only in the admin; the popup still uses the bundled 300-700 font | Pass |
| PHP notices with `E_ALL`: 179 renders | 0 notices |

Cost: one 38 KB font file (latin; a 71 KB latin-ext file loads only for
characters outside latin). On a site whose theme already loads Montserrat,
this is a second copy.

## 1.1.0 (2 November 2026)

Tested on WordPress 7.0, PHP 8.2.12, headless Chromium. Database backups
before the upgrade: `~/backups/ace_destinations_wp-pre-popup-1.1.0-2026-11-02.sql.gz`
and `~/backups/bp_test_wp-pre-popup-1.1.0-2026-11-02.sql.gz`.

**Where.** The suite first ran on ACE. The 1.0 to 1.1 database upgrade ran
there by itself (sign-ups table created, statistics gained a sign-ups
column). Part-way through that run the plugin was deactivated on ACE from a
browser on the local network (the test popups were set to open on every
page). The tests were then moved to bp-test-wp, and the full suite was run
again there on the final build. Afterwards the plugin was deleted from
bp-test-wp through WordPress, and the uninstall left no popups, tables,
options or scheduled events. On ACE the 1.1.0 files are installed and the
plugin stays deactivated as it was left; the ACE campaign and its settings
are unchanged.

**Results on the final build: 53 checks, all pass** (51 in one run, plus the
two page-to-page triggers rerun on an existing page after the first attempt
used a page that does not exist on bp-test-wp).

| Area | Checks |
|---|---|
| Design options | Button outline and text styles, fine-line frame, photo-mount frame, mono and warm photo tone, centred text, strong shadow, page blur, slide and drop entrances, Montserrat |
| Events | Element comes into view, inactivity (stays closed while active), coming back to the tab, page 2 of a visit, time on site across pages, phone exit swipe (not while reading down) |
| Behaviour | Click outside switched off (Escape still closes); auto close after 4 s even with the mouse over the dimmed page, not recorded as a dismissal, cancelled when the visitor points at the popup; never again after a click; reopen tab (appears, follows to the next page, reopens, hides with its ×, stays hidden) |
| Cookie banner | Waits while the banner is up, opens once it is answered |
| Sign-up form | Real form on the site, no main button; empty, malformed and no-consent refused before anything is sent; thank-you shown; stored once, lower-cased, with the consent wording and page; counted in statistics; repeat sign-up gives the same answer and no duplicate; bot trap stores nothing; server refuses missing consent and popups without a form; 429 after 5 attempts in 10 minutes |
| Admin | Sign-ups list, CSV (UTF-8 marker, list name, formula cells neutralised), personal-data export and erase, analytics column, colour sets, live preview of frame/tone/button, per-trigger fields, Behaviour tab |
| Statistics endpoint | 120 events per address in 10 minutes, then 429 |
| PHP notices (`E_ALL`) | 180 renders, every layout and placement, preview and live, front end and all admin screens including Sign-ups: 0 |

**Independent review.** A separate review of the 1.1.0 code found no
high-severity security problems and twelve issues, all fixed and covered by
the run above:

1. Auto close was cancelled by any mouse movement over the dimmed page (now only the popup itself counts).
2. Auto close was recorded as the visitor closing the popup, and could run in a background tab (now neither; popups also wait for the tab to be visible).
3. IPv6 visitors could change address within their /64 to avoid limits (now counted per /64); sites behind a proxy get a warning in Settings.
4. Sign-ups were accepted while "Show popups" was off.
5. Rate-limit counters use the object cache when there is one, instead of the options table.
6. The cookie-banner wait now gives up after ten minutes.
7. Long names in non-Latin scripts could be cut mid-character and fail to save.
8. Sign-ups of a deleted campaign can still be filtered and deleted; the personal-data export includes page and language; suggested privacy-policy text is added under Settings → Privacy.
9. Consent errors are announced and tied to their fields; the tick box border has a fallback for older browsers.
10. Pressing Enter in the editor's preview form saved the popup (the preview is now inert).
11. The reopen tab flashed for a moment before its own popup opened.
12. Help text for the page-count and time-on-site triggers described the counting wrongly.

**Not covered in 1.1.0:** a confirmation email (double opt-in), so anyone can
enter someone else's address; the stored consent records what was ticked, not
that the address owner did it. Real Safari, Firefox and phones; WPML and
Polylang; multisite; a production server.

**Screenshots** in `docs/screenshots/`: `admin-*.png` (new WordPress-style
screens), `layout-*-desktop.png` (after the design pass), `form-*.png`,
`design-*.png`. The `layout-*-phone.png`, `ace-*.png`, `editor-layout-picker.png`,
`elementor-canvas-page.png` and `minimal-corner-card.png` images predate 1.1.0.

## Sizes

Front end, only on pages with a popup (1.1.0): `popup.min.css` 27.5 KB
(6.1 KB gzipped), `popup.min.js` 12.2 KB (4.5 KB gzipped). No jQuery, no
external requests; the bundled Montserrat (38 KB) loads only when a popup uses
it. Photos load lazily and are fetched in idle time before the popup
opens. Included photos: 30–75 KB at 800 px, 85–275 KB at 1600 px (WebP).

## Not verified

- Real Safari, Firefox and physical phones: only Chromium was automated.
- WPML and Polylang: the language code paths exist but neither plugin is
  installed locally. TranslatePress (inside Beaver Press) was tested.
- Elementor Pro's own popups next to ours: Elementor Pro is only on the
  Landsman site, which is not to be touched. The plugin checks for an open
  Elementor popup before opening, but that check was not exercised.
- Multisite uninstall.
- Uploading the zip through the browser on this machine: Apache cannot write to
  `wp-content/plugins`, so the zip was installed with the same WordPress
  installer from the command line.
- A production server: ACE is local only.
- Abuse of the public statistics route: anyone can post a view or click for a
  live popup, so the figures can be inflated deliberately. Counts are
  indicative, not audited.

## Side effects on the test site

Installing on bp-test-wp through WordPress's installer also refreshed the
German and French translation files of the (inactive) SEOPress plugin. The test
popups and the test page were removed afterwards.
