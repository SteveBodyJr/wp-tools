<?php
/**
 * The behavioral unlock trap.
 *
 * @package BeaverChameleon
 */

defined( 'ABSPATH' ) || exit;

/**
 * A token that only a browser a human is using ever fills in.
 *
 * Each form carries a hidden field that starts empty and a valid one-time
 * token that WordPress's own nonce store already generated for the page. The
 * two are never joined until a real interaction event fires — `mousemove`,
 * `touchstart`, `keydown` or `pointerdown` — at which point a tiny inline
 * script copies the token into the field.
 *
 * That ordering is the whole point. A plain HTTP client never runs the script
 * at all, so the field stays empty. A headless browser that does run
 * JavaScript but submits programmatically — the way most scripted form-fillers
 * work — never dispatches a *trusted* input event either, so the field still
 * stays empty: the unlock handler checks `event.isTrusted` and ignores an
 * event a script constructed and dispatched itself, which is otherwise the
 * single easiest way to fake this trap once someone reads the page source.
 * Only a browser a person is actually moving a mouse, finger or key on ever
 * populates it.
 *
 * A second, independent signal rides alongside the token: a signed render
 * timestamp, present the instant the page loads rather than only after
 * interaction. A submission that arrives less than a second or two after the
 * page was rendered is almost certainly a script — no human reads a form,
 * types into it and submits it in under a second — so this catches a bot
 * fast enough to fire a synthetic event but not slow enough to look human.
 * The timestamp is HMAC-signed with the site's own salt so a submitted value
 * can be trusted without WordPress having to remember anything about the
 * page it came from.
 *
 * Both values are printed into the page, so a page cache (LiteSpeed, a CDN)
 * would otherwise keep serving them long after they expired: the timestamp
 * after `beaver_chameleon_max_seconds`, the nonce after a day at most. Since
 * 1.2.0 the script therefore asks admin-ajax for a fresh pair the first time
 * a visitor reaches into a guarded form, and again just before a submit if
 * the pair it holds has grown old. It only ever does that after a trusted
 * interaction, so a bot that never produces one still never gets a token.
 *
 * @since 1.0.0
 */
class Beaver_Chameleon_Behavior {

	/**
	 * Nonce action the token is created and verified against.
	 */
	const NONCE_ACTION = 'beaver_chameleon_behavior';

	/**
	 * The hidden token field's `name` attribute.
	 */
	const FIELD_NAME = 'beaver_chameleon_token';

	/**
	 * The hidden, signed render-timestamp field's `name` attribute.
	 */
	const TS_FIELD_NAME = 'beaver_chameleon_ts';

	/**
	 * admin-ajax action that hands the script a fresh token and timestamp.
	 *
	 * @since 1.2.0
	 */
	const AJAX_ACTION = 'beaver_chameleon_token';

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_filter( 'comment_form_fields', array( __CLASS__, 'inject_comment_field' ) );
		add_action( 'login_form', array( __CLASS__, 'inject_login_field' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_script' ) );
		add_action( 'login_footer', array( __CLASS__, 'render_script' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_token' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_token' ) );
	}

	/**
	 * Adds the token and timestamp fields to the comment form.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string,string> $fields Existing comment form fields.
	 * @return array<string,string> Filtered fields.
	 */
	public static function inject_comment_field( $fields ) {
		$fields['beaver_chameleon_token'] = self::markup();

		return $fields;
	}

	/**
	 * Prints the token and timestamp fields inside the login form.
	 *
	 * @since 1.0.0
	 */
	public static function inject_login_field() {
		echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built entirely from esc_attr()/self::sign_timestamp() in markup().
	}

	/**
	 * Public entry point for a form this class doesn't already inject into
	 * on its own — e.g. Beaver_Chameleon_Forms adding this trap to a
	 * third-party integration's form.
	 *
	 * @since 1.1.0
	 */
	public static function render_fields() {
		echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built entirely from esc_attr()/self::sign_timestamp() in markup().
	}

	/**
	 * Prints the unlock script.
	 *
	 * Three jobs, in this order:
	 *
	 * 1. Unlock. The first trusted `mousemove`, `touchstart`, `keydown` or
	 *    `pointerdown` copies the token printed here into every token field.
	 *    The listeners are removed by hand once that happens, never with
	 *    `{ once: true }`: a `once` listener is spent by the first event of
	 *    its type, including an untrusted one a script dispatched, which
	 *    would leave a real visitor's later movements unheard.
	 * 2. Refresh. The first time an unlocked visitor focuses or presses
	 *    anything inside a guarded form, the script fetches a fresh token and
	 *    timestamp from admin-ajax, so a page served from a cache still sends
	 *    values that are valid now. Pages without a guarded form never call
	 *    the server.
	 * 3. Resend. A submit is held back, refreshed and sent again if the
	 *    script has no fresh pair yet or the one it has is older than half of
	 *    `beaver_chameleon_max_seconds`. The listener sits on `window` in the
	 *    capture phase, so it runs before att-core's validator and any
	 *    reCAPTCHA handler, which then see the resent submit as usual.
	 *
	 * A form submitted without any trusted interaction is never held: it goes
	 * to the server as it is, empty token and all, and is blocked there.
	 *
	 * @since 1.0.0
	 */
	public static function render_script() {
		$token    = wp_create_nonce( self::NONCE_ACTION );
		$stale_ms = max( 60, (int) floor( self::max_seconds() / 2 ) ) * 1000;
		?>
		<script>
		( function () {
			"use strict";
			var token = <?php echo wp_json_encode( $token ); ?>;
			var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php', 'relative' ) ); ?>;
			var action = <?php echo wp_json_encode( self::AJAX_ACTION ); ?>;
			var stale = <?php echo (int) $stale_ms; ?>;
			var events = [ 'mousemove', 'touchstart', 'keydown', 'pointerdown' ];
			var unlocked = false, freshAt = 0, waiting = null;

			function each( cls, fn ) {
				var list = document.getElementsByClassName( cls );
				for ( var i = 0; i < list.length; i++ ) {
					fn( list[ i ] );
				}
			}
			function fill( t, ts ) {
				each( 'beaver-chameleon-token', function ( f ) { f.value = t; } );
				if ( ts ) {
					each( 'beaver-chameleon-ts', function ( f ) { f.value = ts; } );
				}
			}
			function guarded( el ) {
				var form = el && el.closest ? el.closest( 'form' ) : null;
				return form && form.getElementsByClassName( 'beaver-chameleon-token' ).length ? form : null;
			}
			function refresh( done ) {
				if ( waiting ) {
					waiting.push( done );
					return;
				}
				waiting = [ done ];
				var prev = '';
				each( 'beaver-chameleon-ts', function ( f ) { prev = prev || f.value; } );
				function finish() {
					var list = waiting;
					waiting = null;
					list.forEach( function ( cb ) { if ( cb ) { cb(); } } );
				}
				try {
					var x = new XMLHttpRequest();
					x.open( 'GET', ajax + ( ajax.indexOf( '?' ) < 0 ? '?' : '&' ) + 'action=' + action + '&prev=' + encodeURIComponent( prev ) + '&_=' + Date.now(), true );
					x.timeout = 8000;
					x.onload = function () {
						try {
							var r = JSON.parse( x.responseText );
							if ( r && r.success && r.data && r.data.token ) {
								token = r.data.token;
								fill( token, r.data.ts );
								freshAt = Date.now();
							}
						} catch ( e ) {}
						finish();
					};
					x.onerror = x.ontimeout = x.onabort = finish;
					x.send();
				} catch ( e ) {
					finish();
				}
			}
			function unlock( event ) {
				// A script that dispatches its own event to fake this trap
				// produces an event object indistinguishable from a real one
				// except for this one flag, which only a genuine user action
				// sets. Ignore anything that isn't trusted and keep waiting.
				if ( unlocked || ( event && false === event.isTrusted ) ) {
					return;
				}
				unlocked = true;
				events.forEach( function ( evt ) { window.removeEventListener( evt, unlock, { passive: true } ); } );
				fill( token );
			}
			function prime( event ) {
				if ( event && false === event.isTrusted ) {
					return;
				}
				if ( 'pointerdown' === event.type ) {
					unlock( event );
				}
				if ( unlocked && ! freshAt && ! waiting && guarded( event.target ) ) {
					refresh();
				}
			}
			function resend( form, submitter ) {
				form.setAttribute( 'data-beaver-chameleon-resend', '1' );
				if ( 'function' === typeof form.requestSubmit ) {
					try {
						form.requestSubmit( submitter || undefined );
					} catch ( e ) {
						form.requestSubmit();
					}
				} else if ( submitter && submitter.click ) {
					submitter.click();
				} else {
					form.removeAttribute( 'data-beaver-chameleon-resend' );
					form.submit();
				}
			}
			events.forEach( function ( evt ) { window.addEventListener( evt, unlock, { passive: true } ); } );
			window.addEventListener( 'focusin', prime, true );
			window.addEventListener( 'pointerdown', prime, true );
			window.addEventListener( 'submit', function ( event ) {
				var form = event.target;
				if ( ! unlocked || ! form || 'FORM' !== form.tagName || ! guarded( form ) ) {
					return;
				}
				if ( form.getAttribute( 'data-beaver-chameleon-resend' ) ) {
					form.removeAttribute( 'data-beaver-chameleon-resend' );
					return;
				}
				if ( freshAt && Date.now() - freshAt < stale ) {
					return;
				}
				event.preventDefault();
				event.stopImmediatePropagation();
				var submitter = event.submitter || form.querySelector( '[type=submit]' );
				refresh( function () { resend( form, submitter ); } );
			}, true );
		} )();
		</script>
		<?php
	}

	/**
	 * admin-ajax handler: a fresh token and timestamp for a page whose
	 * printed ones may have come out of a cache.
	 *
	 * The response is never cached, by WordPress's own headers or by
	 * LiteSpeed's. It gives a bot nothing it couldn't already read out of the
	 * page source; what stops a bot is still the trusted interaction the
	 * script waits for before it asks.
	 *
	 * @since 1.2.0
	 */
	public static function ajax_token() {
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; the value is HMAC-checked in carry_timestamp().
		$prev = isset( $_GET['prev'] ) ? sanitize_text_field( wp_unslash( $_GET['prev'] ) ) : '';

		wp_send_json_success(
			array(
				'token' => wp_create_nonce( self::NONCE_ACTION ),
				'ts'    => self::carry_timestamp( $prev ),
			)
		);
	}

	/**
	 * A new signed timestamp that keeps what the old one proved.
	 *
	 * The old timestamp says when the page was first rendered. If that was at
	 * least `beaver_chameleon_min_seconds` ago, the visitor has already shown
	 * they are not script-fast, so the new stamp is dated exactly that far
	 * back and a submit right after the refresh still passes. If it was more
	 * recent, the original time is kept so the wait still counts from the
	 * real render. Anything missing or not signed by this site starts the
	 * clock now.
	 *
	 * @since 1.2.0
	 *
	 * @param string $prev Signed `timestamp.signature` the page carried.
	 * @return string New signed `timestamp.signature`.
	 */
	public static function carry_timestamp( $prev ) {
		$now         = time();
		$rendered_at = self::signed_time( $prev );
		$issued      = $now;

		if ( false !== $rendered_at && $rendered_at <= $now ) {
			$min    = self::min_seconds();
			$issued = ( $now - $rendered_at >= $min ) ? $now - $min : $rendered_at;
		}

		return self::stamp( $issued );
	}

	/**
	 * Whether a valid token, backed by a plausible render timestamp, arrived
	 * with the submission.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_verified() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this *is* the nonce check.
		$token = isset( $_POST[ self::FIELD_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_NAME ] ) ) : '';

		if ( '' === $token || false === wp_verify_nonce( $token, self::NONCE_ACTION ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- signature is verified explicitly in verify_timestamp().
		$signed_ts = isset( $_POST[ self::TS_FIELD_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::TS_FIELD_NAME ] ) ) : '';

		return self::verify_timestamp( $signed_ts );
	}

	/**
	 * Checks the signed render timestamp: well-formed, correctly signed, and
	 * old enough to rule out a submission that outran a human.
	 *
	 * @since 1.0.0
	 *
	 * @param string $signed_ts Raw `timestamp.signature` value from the form.
	 * @return bool
	 */
	private static function verify_timestamp( $signed_ts ) {
		$rendered_at = self::signed_time( $signed_ts );

		if ( false === $rendered_at ) {
			return false;
		}

		$elapsed = time() - $rendered_at;

		return $elapsed >= self::min_seconds() && $elapsed <= self::max_seconds();
	}

	/**
	 * The time inside a `timestamp.signature` value, if this site signed it.
	 *
	 * @since 1.2.0
	 *
	 * @param string $signed_ts Raw `timestamp.signature` value.
	 * @return int|false Unix time, or false when malformed or forged.
	 */
	private static function signed_time( $signed_ts ) {
		$parts = explode( '.', (string) $signed_ts, 2 );

		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}

		list( $rendered_at, $signature ) = $parts;

		if ( ! hash_equals( self::sign( $rendered_at ), $signature ) ) {
			return false;
		}

		return (int) $rendered_at;
	}

	/**
	 * Fastest a genuine submission is expected to arrive after the page
	 * rendered, in seconds.
	 *
	 * @since 1.2.0
	 *
	 * @return int
	 */
	private static function min_seconds() {
		/**
		 * Fastest a genuine submission is expected to arrive after the page
		 * rendered, in seconds. Anything faster is treated as a script.
		 *
		 * @since 1.0.0
		 *
		 * @param int $min_seconds Default 1.
		 */
		return max( 0, (int) apply_filters( 'beaver_chameleon_min_seconds', 1 ) );
	}

	/**
	 * Oldest a render timestamp is still accepted, in seconds.
	 *
	 * @since 1.2.0
	 *
	 * @return int
	 */
	private static function max_seconds() {
		/**
		 * Oldest a render timestamp is still accepted, in seconds — a stale
		 * or replayed value past this point is rejected even if correctly
		 * signed. An hour comfortably covers a slow human filling out a
		 * comment, while keeping a captured token+timestamp pair's window
		 * for replay far shorter than the underlying nonce's own ~day-long
		 * lifetime would otherwise allow. The script refreshes the pair
		 * once it is half this old, so a visitor who leaves a cached page
		 * open longer is not turned away.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max_seconds Default one hour.
		 */
		return max( 1, (int) apply_filters( 'beaver_chameleon_max_seconds', HOUR_IN_SECONDS ) );
	}

	/**
	 * A signed `timestamp.signature` value.
	 *
	 * @since 1.2.0
	 *
	 * @param int $time Unix time to sign.
	 * @return string
	 */
	private static function stamp( $time ) {
		return $time . '.' . self::sign( (string) $time );
	}

	/**
	 * HMAC-signs a value with the site's own salt.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Value to sign.
	 * @return string Hex-encoded signature.
	 */
	private static function sign( $value ) {
		return hash_hmac( 'sha256', self::TS_FIELD_NAME . '|' . $value, wp_salt() );
	}

	/**
	 * The token and timestamp field markup, shared by both injection points.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function markup() {
		return sprintf(
			'<input type="hidden" class="beaver-chameleon-token" name="%s" value="" />' .
			'<input type="hidden" class="beaver-chameleon-ts" name="%s" value="%s" />',
			esc_attr( self::FIELD_NAME ),
			esc_attr( self::TS_FIELD_NAME ),
			esc_attr( self::stamp( time() ) )
		);
	}
}
