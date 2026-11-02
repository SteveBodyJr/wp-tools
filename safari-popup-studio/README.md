# Safari Popup Studio

Editorial campaign popups for safari and tourism sites. One popup at a time,
seven layouts, licensed Tanzania photography, rules, triggers, schedule,
frequency caps and analytics that store counts only.

## How it is put together

| File | Job |
|---|---|
| `safari-popup-studio.php` | Constants, requires, `Safari_Popup_Studio_Plugin` singleton, activation (table, settings, inactive demo). |
| `includes/class-popup-manager.php` | `safari_popup` post type, settings schema (`defaults()`), `sanitize()`, save/duplicate/delete, schedule `status()`, image resolution, page-cache purge. |
| `includes/class-display-rules.php` | Server-side eligibility: request type, page rules, schedule, language (WPML → Polylang → TranslatePress → locale). |
| `includes/class-renderer.php` | The one markup all layouts share. The editor preview calls it with `$preview = true`. |
| `includes/class-frontend.php` | Decides the popups on `wp`, enqueues assets only when there is one, prints them in `wp_footer`, editor preview links. |
| `includes/class-shortcode.php` | `[safari_popup id button auto class]`. |
| `includes/class-analytics.php` | `{prefix}safari_popup_stats`: one row per popup per day (views, closes, clicks, sign-ups), incremented in place. |
| `includes/class-signups.php` | `{prefix}safari_popup_signups`: one row per address per popup with the consent wording; personal-data exporter and eraser. |
| `includes/class-rest-api.php` | `POST safari-popup/v1/event` and `POST safari-popup/v1/signup` (public, validated, rate-limited per hashed address), `GET safari-popup/v1/stats` (capability). |
| `includes/class-admin.php` + `admin/views/*` | Popups, editor, analytics, sign-ups (CSV export), settings; WordPress list tables, nav tabs and form table; every change through `admin-post.php` with a nonce. |
| `public/js/popup.js` | Device/schedule/frequency checks, ten triggers, cookie-banner wait, priority, open/close, focus, reopen tab, sign-up form, tracking. |
| `public/css/popup.css` | Layouts as `.sps--{template}`; phone layout via a container query on the popup itself. |

### Decisions worth knowing

- **One markup, seven layouts.** Layouts differ in CSS grid composition, not in
  HTML. That is what makes the live preview exact, and it lets translation
  plugins that rewrite page HTML (TranslatePress, Beaver Press) translate popups.
- **Square corners throughout.** There is no corner-rounding setting; every
  part sets `border-radius: 0` explicitly so a theme's button or input
  rounding cannot leak into the popup.
- **Container query, not media query, for the phone layout.** The popup is its
  own container (`container: sps / inline-size`), so the editor can render a
  390 px "phone" inside a desktop admin screen. A corner card is always that
  narrow, so the Photo Card restates its desktop spacing inside the container
  query and keeps its phone sizes in the media query. Only the bottom-sheet placement
  of the dialog itself uses a media query.
- **Native `<dialog>`.** `showModal()` gives the top layer, an inert page and
  Escape for free. The corner placements (Minimal and Photo Card, see
  `Safari_Popup_Manager::is_corner()`) open without `showModal()` so the page
  stays usable.
- **Client-side device, frequency and schedule checks.** Pages may be cached,
  so anything that depends on the visitor or the clock is re-checked in the
  browser. The server checks the schedule too, so expired popups are not sent.
- **Config via `wp_add_inline_script` + JSON**, not `wp_localize_script`, which
  turns every value into a string (`"0"` is truthy in JavaScript).
- **Priority arms one trigger.** Of the popups that suit this visitor, only the
  highest priority one gets its automatic trigger. Click openers always work.
- **Page caches are purged** after any popup or settings change
  (`Safari_Popup_Manager::purge_page_caches()`, hook `safari_popup_purge_caches`).

### Hooks

- `safari_popup_capability` (filter, default `manage_options`).
- `safari_popup_eligible` (filter): the popups chosen for the current request.
- `safari_popup_purge_caches` (action): purge a cache the plugin does not know.
- `safari_popup_signup` (action, `$entry, $popup`): a new sign-up was stored; pass it to a mailing list here. `$popup['form_list']` names the list.
- `safari_popup_event_limit` / `safari_popup_signup_limit` (filters, defaults 120 and 5 per ten minutes per visitor address).
- `safari_popup_client_ip` (filter): the address used for rate limits, for sites behind a proxy.

### Openers

`#safari-popup-ID` links, `.sps-open-ID` classes, `[data-safari-popup="ID"]`,
and the popup's own CSS selector trigger.

## Build

```
tools/build.sh /path/to/esbuild
```

Minifies `popup.js`/`popup.css` to `.min` files (loaded unless `SCRIPT_DEBUG`),
regenerates `languages/safari-popup-studio.pot` with xgettext, and writes
`../safari-popup-studio-<version>.zip` without `tools/`.

## Photos

`assets/images/<key>-1600.webp` and `-800.webp`, listed with author, licence
and source in `Safari_Popup_Images::library()`. All were checked on Commons for
place (Tanzania), and for no identifiable people and no other operators'
vehicles. CC BY and BY-SA need the credit, which is on by default.

## Data and uninstall

Popups: posts of type `safari_popup`, settings in meta `_safari_popup`.
Options: `safari_popup_settings`, `safari_popup_db_version`,
`safari_popup_demo_created`. Tables: `{prefix}safari_popup_stats`,
`{prefix}safari_popup_signups` (personal data: email, optional first name,
consent wording, language, page path, date). Rate limits use transients
`sps_rl_*` that expire after ten minutes.
`uninstall.php` removes all of it (every site on multisite) unless the Keep
data setting is on or `SAFARI_POPUP_KEEP_DATA_ON_UNINSTALL` is true.
