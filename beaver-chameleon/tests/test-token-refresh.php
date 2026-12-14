<?php
/**
 * Tests for the 1.2.0 token refresh: a cached page's stale token and
 * timestamp are replaced through admin-ajax, the replacement keeps what the
 * old timestamp proved, and a visitor who is still turned away is told what
 * to do.
 *
 * Run from a shell against a local Apache site, never through the web:
 *
 *     php tests/test-token-refresh.php /path/to/wordpress http://site/base
 *
 * The plugin must be installed and active in that WordPress, with the login
 * form guarded. The blocks this test causes are taken back out of the
 * plugin's statistics at the end, even when a check fails.
 *
 * The browser half (trusted events, a submit held back and sent again) is
 * tests/test-cached-page.mjs.
 *
 * @package BeaverChameleon
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';

if ( '' === $wp_root || '' === $base_url || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-token-refresh.php /path/to/wordpress http://site/base\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';

require $wp_root . '/wp-load.php';

if ( ! class_exists( 'Beaver_Chameleon_Behavior' ) ) {
	fwrite( STDERR, "Beaver Chameleon is not active on this site.\n" );
	exit( 1 );
}

$passed = 0;
$failed = 0;

/**
 * Prints one result line.
 *
 * @param bool   $ok    Whether the check passed.
 * @param string $label What was checked.
 */
function bc_check( $ok, $label ) {
	global $passed, $failed;
	if ( $ok ) {
		++$passed;
		echo "  ok   $label\n";
	} else {
		++$failed;
		echo "  FAIL $label\n";
	}
}

/**
 * Calls a private static method of the behavior class.
 *
 * @param string $method Method name.
 * @param array  $args   Arguments.
 * @return mixed
 */
function bc_call( $method, array $args = array() ) {
	$ref = new ReflectionMethod( 'Beaver_Chameleon_Behavior', $method );
	$ref->setAccessible( true );
	return $ref->invokeArgs( null, $args );
}

/**
 * The time part of a signed value, or -1 when the signature is not this site's.
 *
 * @param string $signed `timestamp.signature`.
 * @return int
 */
function bc_time_of( $signed ) {
	$time = bc_call( 'signed_time', array( $signed ) );
	return false === $time ? -1 : $time;
}

// Statistics are put back at the end, so the blocks caused here never show
// up on the owner's dashboard.
$stats_keys = array( 'beaver_chameleon_stats', 'beaver_chameleon_log' );
$saved      = array();
foreach ( $stats_keys as $key ) {
	$saved[ $key ] = get_option( $key, null );
}
$today_key   = 'beaver_chameleon_today_' . gmdate( 'Y-m-d' );
$saved_today = get_transient( $today_key );

register_shutdown_function(
	function () use ( $stats_keys, $saved, $today_key, $saved_today, &$passed, &$failed ) {
		wp_cache_flush();
		foreach ( $stats_keys as $key ) {
			if ( null === $saved[ $key ] ) {
				delete_option( $key );
			} else {
				update_option( $key, $saved[ $key ], false );
			}
		}
		// The today counter may use a date in the site's own timezone.
		foreach ( array( $today_key, 'beaver_chameleon_today_' . wp_date( 'Y-m-d' ) ) as $key ) {
			if ( $key === $today_key && false !== $saved_today ) {
				set_transient( $key, $saved_today, DAY_IN_SECONDS );
			} elseif ( false === $saved_today ) {
				delete_transient( $key );
			}
		}
		echo "\n$passed passed, $failed failed\n";
		exit( $failed ? 1 : 0 );
	}
);

$now = time();
$min = (int) apply_filters( 'beaver_chameleon_min_seconds', 1 );

echo "Timestamp carry-over\n";

$fresh = Beaver_Chameleon_Behavior::carry_timestamp( '' );
bc_check( abs( bc_time_of( $fresh ) - $now ) <= 2, 'no old stamp: the clock starts now' );

$old     = bc_call( 'stamp', array( $now - 7200 ) );
$carried = Beaver_Chameleon_Behavior::carry_timestamp( $old );
bc_check( abs( bc_time_of( $carried ) - ( $now - $min ) ) <= 2, 'a stamp from two hours ago comes back dated min_seconds ago' );

$recent = bc_call( 'stamp', array( $now ) );
bc_check( bc_time_of( Beaver_Chameleon_Behavior::carry_timestamp( $recent ) ) === $now || $min < 1, 'a stamp younger than min_seconds keeps its own time' );

$forged = ( $now - 7200 ) . '.' . str_repeat( 'a', 64 );
bc_check( abs( bc_time_of( Beaver_Chameleon_Behavior::carry_timestamp( $forged ) ) - $now ) <= 2, 'a forged stamp is not carried: the clock starts now' );

$future = bc_call( 'stamp', array( $now + 3600 ) );
bc_check( abs( bc_time_of( Beaver_Chameleon_Behavior::carry_timestamp( $future ) ) - $now ) <= 2, 'a stamp from the future is not carried' );

echo "\nVerification\n";

$_POST = array(
	Beaver_Chameleon_Behavior::FIELD_NAME    => wp_create_nonce( Beaver_Chameleon_Behavior::NONCE_ACTION ),
	Beaver_Chameleon_Behavior::TS_FIELD_NAME => $old,
);
bc_check( ! Beaver_Chameleon_Behavior::is_verified(), 'a two-hour-old page stamp fails, as before' );

$_POST[ Beaver_Chameleon_Behavior::TS_FIELD_NAME ] = $carried;
bc_check( Beaver_Chameleon_Behavior::is_verified(), 'the refreshed stamp passes straight away' );

$_POST[ Beaver_Chameleon_Behavior::TS_FIELD_NAME ] = Beaver_Chameleon_Behavior::carry_timestamp( '' );
bc_check( $min < 1 || ! Beaver_Chameleon_Behavior::is_verified(), 'a stamp issued without an old one still has to wait min_seconds' );

$_POST[ Beaver_Chameleon_Behavior::TS_FIELD_NAME ] = $carried;
$_POST[ Beaver_Chameleon_Behavior::FIELD_NAME ]    = '';
bc_check( ! Beaver_Chameleon_Behavior::is_verified(), 'an empty token still fails with a good stamp' );
$_POST = array();

echo "\natt-core message\n";

// Switch the tour form on for this run only. A site that never saved the
// screen has no option at all, which only the default_option_ filter sees.
$bc_force_on = function ( $value ) {
	$value                          = is_array( $value ) ? $value : array();
	$value['att_core:tour_inquiry'] = 1;
	return $value;
};
add_filter( 'option_beaver_chameleon_forms', $bc_force_on );
add_filter( 'default_option_beaver_chameleon_forms', $bc_force_on );
$result = Beaver_Chameleon_Forms::validate_att_core_submission( true, 'tour_inquiry' );
bc_check(
	is_wp_error( $result ) && 'beaver_chameleon_behavior' === $result->get_error_code() && false !== strpos( $result->get_error_message(), 'reload the page' ),
	'att-core gets the reload-and-send-again message'
);

echo "\nOver HTTP\n";

$ajax     = $base_url . '/wp-admin/admin-ajax.php?action=' . Beaver_Chameleon_Behavior::AJAX_ACTION . '&prev=' . rawurlencode( $old );
$response = wp_remote_get( $ajax, array( 'timeout' => 20 ) );
$body     = json_decode( wp_remote_retrieve_body( $response ), true );
$data     = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
bc_check( ! empty( $body['success'] ) && ! empty( $data['token'] ) && ! empty( $data['ts'] ), 'admin-ajax answers with a token and a stamp for a logged-out visitor' );
bc_check( isset( $data['token'] ) && false !== wp_verify_nonce( $data['token'], Beaver_Chameleon_Behavior::NONCE_ACTION ), 'the token is a valid nonce for a logged-out visitor' );
bc_check( isset( $data['ts'] ) && abs( bc_time_of( $data['ts'] ) - ( time() - $min ) ) <= 3, 'the stamp was carried over from the old one' );
$cache = (string) wp_remote_retrieve_header( $response, 'cache-control' );
bc_check( false !== stripos( $cache, 'no-cache' ) || false !== stripos( $cache, 'no-store' ), 'the answer is marked not to be cached' );
bc_check( 'no-cache' === strtolower( (string) wp_remote_retrieve_header( $response, 'x-litespeed-cache-control' ) ), 'LiteSpeed is told not to cache it' );

$login_url = $base_url . '/wp-login.php';
$page      = wp_remote_retrieve_body( wp_remote_get( $login_url, array( 'timeout' => 20 ) ) );
$guarded   = Beaver_Chameleon_Settings::is_enabled( 'login' );

if ( $guarded ) {
	bc_check( false !== strpos( $page, 'class="beaver-chameleon-ts"' ), 'the login form marks its stamp field for the script' );
	bc_check( false !== strpos( $page, '"' . Beaver_Chameleon_Behavior::AJAX_ACTION . '"' ), 'the script knows the refresh action' );
	bc_check( false === strpos( $page, 'once: true' ), 'no unlock listener is spent by a single event' );

	$post = wp_remote_post(
		$login_url,
		array(
			'timeout' => 20,
			'body'    => array(
				'log'                                    => 'chameleon-test-nobody',
				'pwd'                                    => 'not-a-password',
				'wp-submit'                              => 'Log In',
				Beaver_Chameleon_Behavior::FIELD_NAME    => $data['token'] ?? '',
				Beaver_Chameleon_Behavior::TS_FIELD_NAME => $old,
			),
		)
	);
	$text = wp_remote_retrieve_body( $post );
	bc_check( 403 === wp_remote_retrieve_response_code( $post ) && false !== strpos( $text, 'reload the page' ), 'a stale login is a 403 that says to reload the page' );
	bc_check( false !== strpos( $text, 'javascript:history.back()' ), 'and it has a link back to the form' );

	$post = wp_remote_post(
		$login_url,
		array(
			'timeout' => 20,
			'body'    => array(
				'log'                                    => 'chameleon-test-nobody',
				'pwd'                                    => 'not-a-password',
				'wp-submit'                              => 'Log In',
				Beaver_Chameleon_Behavior::FIELD_NAME    => $data['token'] ?? '',
				Beaver_Chameleon_Behavior::TS_FIELD_NAME => $data['ts'] ?? '',
			),
		)
	);
	bc_check( 200 === wp_remote_retrieve_response_code( $post ), 'the refreshed pair gets through to WordPress\'s own login check' );
} else {
	echo "  skip login checks: the login form is not guarded on this site\n";
}
