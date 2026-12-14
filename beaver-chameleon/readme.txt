=== Beaver Chameleon ===
Contributors: digitalbeaver
Plugin URI: https://digitalbeavertz.com/
Author URI: https://digitalbeavertz.com/
Tags: anti-spam, honeypot, login security, comment spam, bot protection
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A daily-mutating honeypot and a human-interaction trap for the comment and login forms. Invisible to visitors, logged rather than discarded.

== Description ==

Two independent traps, both invisible, both checked on every comment and login submission:

**A honeypot that changes its name every day.** A conventional honeypot field keeps the same name forever, which is exactly what lets a bot script learn it once and skip it on every future submission, here or anywhere else. This one is derived from the current date and the site's own security keys, so it mutates at midnight and cannot be predicted without them. It is hidden with CSS, not with an inline `display:none` on the field itself, so a scraper reading only the markup sees an ordinary field.

**A trap for the absence of human behaviour.** Both forms carry a hidden token that starts empty and is only filled in by a small script the moment it sees a real `mousemove`, `touchstart`, `keydown` or `pointerdown` — checked with `event.isTrusted`, so a script faking the trap by dispatching its own synthetic event is ignored. A plain HTTP client never runs the script. A headless browser that submits programmatically — how most scripted form-fillers work — never fires a trusted input event either. A signed render timestamp travelling alongside the token also rejects anything submitted less than a second after the page loaded, script-fast rather than human-fast. Only an actual person interacting with the page for at least a moment ever gets through.

Either one tripping ends the request immediately with a 403, before WordPress inserts the comment or attempts the login. REST API and XML-RPC requests are never checked — those clients authenticate through their own mechanisms and never touched this plugin's forms in the first place.

**Chameleon Shield**, a dashboard under its own top-level admin menu item, shows total bots blocked, blocks today, a breakdown by trap, and the last ten blocks with a timestamp and a masked IP address.

= Guarded Forms =

The dashboard lists every form this install can actually guard, detected rather than hand-picked: the comment form and login page are always there, and a form from a third-party integration — currently att-core's tour-inquiry and contact forms — only appears once that plugin is active. Comment and login start switched on, matching the plugin's behaviour before this screen existed; anything detected afterward starts off. Turn a form off to stop checking it without deactivating the plugin.

= Storage =

One small option for the running totals, one self-expiring daily transient, and one option capped at the last ten blocked attempts. Nothing here grows without bound, and none of it is autoloaded.

= Off means off =

Define `BEAVER_CHAMELEON_OFF` as `true` in `wp-config.php` to suspend both traps without deactivating the plugin.

== Installation ==

1. Copy the `beaver-chameleon` folder into `wp-content/plugins/` (or upload the zip under **Plugins → Add New → Upload**).
2. Activate it. Both traps are live immediately.
3. Go to **Chameleon Shield** in the admin menu to watch what it catches.

== Frequently Asked Questions ==

= Will this ever block a real visitor? =

It can, in one specific case: someone with JavaScript disabled will never fill in the behavioral token, because the token is only ever set by that script. Everyone else — including a person using a screen reader or keyboard-only navigation, since `keydown` alone satisfies the trap — passes as soon as they interact with the page at all.

= Does it slow the site down? =

No externally-loaded script or stylesheet is added to the front end. The honeypot is a few bytes of inline CSS; the behavior trap is a short inline script whose four unlock listeners remove themselves after the first real interaction. The admin screen uses only its own stylesheet; nothing is loaded from another site. On a page with a guarded form, the script makes one small admin-ajax request when a visitor starts using the form, so a cached page still sends a valid token.

= Will it interfere with a mobile app, Jetpack, or another REST client posting comments? =

No. REST API and XML-RPC requests are excluded from both checks entirely, since those clients never rendered this plugin's fields and authenticate their own way already.

= Where is the masked IP address from? =

`REMOTE_ADDR` only — the one part of a request a client cannot spoof by sending a header. The last IPv4 octet, or everything past the first two IPv6 groups, is replaced before it is ever stored.

= What happens if I uninstall the plugin? =

Both statistics options and the current daily transient are removed. Define `BEAVER_CHAMELEON_KEEP_DATA_ON_UNINSTALL` as `true` in `wp-config.php` first if you want to keep them.

== Changelog ==

= 1.2.0 =
* Fix: forms on cached pages no longer fail after an hour. The token and timestamp printed into the page went stale in a page cache (LiteSpeed, a CDN), so real visitors were blocked. The script now fetches a fresh pair from admin-ajax when a visitor first reaches into a guarded form, and again before a submit once its pair is half as old as `beaver_chameleon_max_seconds`.
* Fix: a single script-made event could use up an unlock listener (`once: true`), so a real visitor's later movements were never heard on that page.
* Fix: the admin screen no longer loads Tailwind from cdn.tailwindcss.com, a development-only script that also restyled the rest of wp-admin. Its styles are now written out in admin.css.
* Change: a visitor turned away by the behavior check is told to reload the page and send again, instead of a bare "Forbidden" / "Security check failed". Filter: `beaver_chameleon_behavior_message`.

= 1.1.0 =
* New: Guarded Forms screen — every form this install can guard, detected rather than hand-picked, each with its own on/off switch.
* New: att-core integration (tour-inquiry and contact forms), off by default until switched on per form.
* New: `att_core_form_security_fields_after` action and `att_core_validate_submission` filter in att-core, for this and future integrations.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.2.0 =
Fixes real visitors being blocked on cached pages and removes the Tailwind CDN script from the admin screen. Recommended for every site that uses a page cache.

= 1.1.0 =
Adds a Guarded Forms screen and an off-by-default att-core integration. No behaviour changes for existing sites until a form is switched on.

= 1.0.0 =
Initial release.
