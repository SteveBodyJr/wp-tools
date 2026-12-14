# Beaver Chameleon

A daily-mutating honeypot and a human-interaction trap for the comment and
login forms. Both are invisible to a visitor, both are logged rather than
just discarded, and the dashboard is under **Chameleon Shield** in the admin
menu.

---

## Install

1. Copy the `beaver-chameleon` folder into `wp-content/plugins/` (or upload
   the zip under **Plugins → Add New → Upload**).
2. Activate it. Both traps are live immediately — nothing to configure.
3. Go to **Chameleon Shield** in the admin menu to watch what it catches.

## How the two traps work

**The honeypot.** Every comment and login form gains one extra text field
with a name derived from the current date and the site's own `wp_salt()` — it
changes at midnight and cannot be predicted without the site's secret keys.
It is hidden with CSS on `wp_head`, never with an inline `type="hidden"` or
inline `display:none`, so a scraper that reads only the markup — never the
stylesheet — sees an ordinary-looking field rather than an obviously-hidden
one. A script that fills in every input it finds fills this one in too, and
any value at all trips it.

**The behavior trap.** Both forms also carry a hidden token field that starts
empty. A small script waits for the first `mousemove`, `touchstart`,
`keydown` or `pointerdown` and only then copies a valid one-time token into
it. A plain HTTP client never runs the script, so the field stays empty. A
headless browser that runs JavaScript but submits programmatically — how most
scripted form-fillers work — never dispatches a trusted input event either, so
it stays empty too. The handler also checks `event.isTrusted`, so a script
that fakes the trap by dispatching its own synthetic event is ignored rather
than accepted. Only an actual person moving a mouse, tapping a screen or
pressing a key ever fills it in.

A second, independent signal rides alongside the token: a signed render
timestamp, present from the moment the page loads rather than only after
interaction. A submission that arrives less than a second after the page
rendered — fast enough for a script, too fast for anyone to have read the
form, typed into it and clicked submit — is rejected even if the token itself
is valid. So is one that arrives more than an hour later, which also bounds
how long a captured token+timestamp pair stays replayable.
`beaver_chameleon_min_seconds` (default `1`) and
`beaver_chameleon_max_seconds` (default one hour) filter that window.

**Cached pages.** The token and timestamp are printed into the page, so a
page cache would keep serving them after they expire. Since 1.2.0 the script
asks admin-ajax (`action=beaver_chameleon_token`, never cached) for a fresh
pair the first time an unlocked visitor focuses or presses anything inside a
guarded form, and holds a submit back to refresh first if it has no fresh
pair yet or its pair is half as old as `beaver_chameleon_max_seconds`. The
held submit is sent again with `requestSubmit()`, so att-core's validator
and any reCAPTCHA handler still run on it. The refresh carries the page's
original timestamp along: if the page was rendered at least
`beaver_chameleon_min_seconds` ago, the new stamp is dated that far back;
if not, the original time is kept. Pages without a guarded form never call
the server, and nothing is fetched before a trusted interaction.

A visitor turned away by the behavior check is told to reload the page and
send the form again (`beaver_chameleon_behavior_message` filters the text).
A filled honeypot stays a flat 403.

Either trap tripping is enough on its own: a filled honeypot, a missing or
too-fast token, both end the request immediately with a 403, before WordPress
inserts the comment or attempts the login.

## What it doesn't touch

REST API and XML-RPC requests are skipped entirely — those clients never
rendered this plugin's form fields or ran its script, and they authenticate
through their own mechanisms already. Only a standard `wp-login.php` POST and
a standard comment-form POST are ever checked.

## Dashboard

**Chameleon Shield** in the admin menu shows total bots blocked, blocks today,
a breakdown of which trap caught them, and the last ten blocks with a
timestamp and a masked IP (`203.0.113.xxx` / `2001:db8:****`) — enough to spot
a repeat network without keeping full addresses. "Reset statistics" clears all
of it and asks first.

## Guarded Forms

The dashboard also lists every form this install can actually guard, detected
rather than hand-picked: the comment form and login page are always there,
and a form from a third-party integration — currently att-core's
tour-inquiry and contact forms — only appears once that plugin is active. Comment and login
start switched on, matching the plugin's behaviour before this screen
existed; anything detected afterward starts off, so activating a new
integration never begins blocking its form without someone turning it on.

Turning a form off stops checking it without deactivating the plugin — the
same escape hatch `BEAVER_CHAMELEON_OFF` gives you for everything at once,
scoped to one form.

## Extending it to another form

A plugin that wants both traps on its own form needs two hooks, both
optional and both no-ops until something calls them:

* An action to print the fields into the form, e.g.
  `do_action( 'your_plugin_form_fields_after', $form_key )`.
* A filter around the spam verdict, e.g.
  `apply_filters( 'your_plugin_validate_submission', true, $form_key )` —
  return `true` for "no objection" or a `WP_Error` to reject.

`includes/class-forms.php` is the att-core integration built on exactly that
shape; a second integration is another class the same size, registered only
when the other plugin's own function exists.

## Storage

Three rows, none of which grow without bound:

* `beaver_chameleon_stats` — one option, three integers, not autoloaded.
* `beaver_chameleon_today_{date}` — a transient with a one-day expiry, so
  "blocks today" needs no cron to reset it.
* `beaver_chameleon_log` — one option, capped at the last ten blocks; the
  eleventh push evicts the oldest.

## Off means off

A `BEAVER_CHAMELEON_OFF` constant in `wp-config.php` suspends both traps at
once — the escape hatch for whatever is guarding the front door needs a way
to be switched off from outside it.

```php
define( 'BEAVER_CHAMELEON_OFF', true );
```

## Requirements

WordPress 5.8+, PHP 7.4+.

---

Digital Beaver · GPL-2.0-or-later
