<?php
/**
 * Tests for the 1.1.0 fixes: the hidden login address no longer leaks through
 * redirects, and server rules that take a site down are taken back out.
 *
 * Run from a shell against a local Apache site, never through the web:
 *
 *     php tests/test-login-and-server-check.php /path/to/wordpress http://site/base
 *
 * The plugin must be installed in that WordPress. It is activated for the run
 * if it was not active. Both .htaccess files and the plugin's options are put
 * back exactly as they were at the end, even when a check fails.
 *
 * A host that refuses a line in .htaccess is simulated with a directive Apache
 * does not know, which fails the same way: every request answers 500.
 *
 * @package BeaverShield
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';

if ( '' === $wp_root || '' === $base_url || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-login-and-server-check.php /path/to/wordpress http://site/base\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']       = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI']     = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['SERVER_SOFTWARE'] = 'Apache'; // What the web server would report.

require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugin_file = 'beaver-shield/beaver-shield.php';

if ( ! class_exists( 'Beaver_Shield_Htaccess' ) ) {
	require_once WP_PLUGIN_DIR . '/' . $plugin_file;
}

$pass = 0;
$fail = 0;

function ok( $label, $condition, $detail = '' ) {
	global $pass, $fail;

	if ( $condition ) {
		++$pass;
		echo "  ok   {$label}\n";
	} else {
		++$fail;
		echo "  FAIL {$label}" . ( '' !== $detail ? "  ({$detail})" : '' ) . "\n";
	}
}

/**
 * Fetches a URL without following redirects.
 *
 * @return array{code:int,location:string,body:string}
 */
function fetch( $url, $cookie = '' ) {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER     => $cookie ? array( 'Cookie: ' . $cookie ) : array(),
		)
	);
	$raw    = (string) curl_exec( $ch );
	$code   = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	$header = substr( $raw, 0, (int) curl_getinfo( $ch, CURLINFO_HEADER_SIZE ) );
	curl_close( $ch );

	preg_match( '/^Location:\s*(\S+)/mi', $header, $m );

	return array(
		'code'     => $code,
		'location' => $m[1] ?? '',
		'raw'      => $raw,
	);
}

$root_file    = Beaver_Shield_Htaccess::root_file();
$uploads_file = Beaver_Shield_Htaccess::uploads_file();
$read         = static function ( $file ) {
	return is_file( $file ) ? (string) file_get_contents( $file ) : null;
};

$saved = array(
	'root'     => $read( $root_file ),
	'uploads'  => $read( $uploads_file ),
	'settings' => get_option( Beaver_Shield_Settings::OPTION, null ),
	'check'    => get_option( Beaver_Shield_Htaccess::CHECK_OPTION, null ),
);
$was_active    = is_plugin_active( $plugin_file );
$session_token = '';
$slug          = 'bs-test-door-' . strtolower( wp_generate_password( 6, false, false ) );

try {
	if ( ! $was_active ) {
		$activated = activate_plugin( $plugin_file );
		ok( 'plugin activated for the run', ! is_wp_error( $activated ) );
	}

	echo "Hidden login address does not leak\n";

	Beaver_Shield_Settings::update( array( 'login_slug' => $slug ) );

	foreach ( array( 'wp-admin/', 'wp-admin/options-general.php', 'login', 'dashboard', 'admin', 'wp-signup.php', 'wp-login.php', 'wp-login.php?action=lostpassword' ) as $path ) {
		$r = fetch( $base_url . '/' . $path );
		ok(
			"logged out: /{$path} does not reveal the address",
			false === strpos( $r['raw'], $slug ) && 500 !== $r['code'],
			$r['code'] . ' ' . $r['location']
		);
	}

	$r = fetch( $base_url . '/wp-admin/' );
	ok( 'logged out: /wp-admin/ answers 404', 404 === $r['code'], (string) $r['code'] );
	$r = fetch( $base_url . '/login' );
	ok( 'logged out: /login answers 404 with the theme page', 404 === $r['code'] && false !== stripos( $r['raw'], '<body' ), (string) $r['code'] );

	$r = fetch( $base_url . '/' . $slug . '/' );
	ok( 'the secret address shows the login form', 200 === $r['code'] && false !== strpos( $r['raw'], 'user_login' ), (string) $r['code'] );

	// A logged-in administrator is not affected.
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$uid    = (int) $admins[0];
	$expire = time() + 600;

	$session_token = WP_Session_Tokens::get_instance( $uid )->create( $expire );
	$auth          = wp_generate_auth_cookie( $uid, $expire, 'auth', $session_token );
	$logged_in     = wp_generate_auth_cookie( $uid, $expire, 'logged_in', $session_token );
	$cookie        = AUTH_COOKIE . '=' . rawurlencode( $auth ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( $logged_in );

	$r = fetch( $base_url . '/wp-admin/', $cookie );
	ok( 'logged in: /wp-admin/ opens', 200 === $r['code'], (string) $r['code'] );

	// The login page's own redirects still go to the secret address.
	wp_set_current_user( $uid );
	$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in;
	$logout_nonce                = wp_create_nonce( 'log-out' );

	$r = fetch( $base_url . '/' . $slug . '/?action=logout&_wpnonce=' . $logout_nonce, $cookie );
	ok( 'log out from the secret address returns to it', 302 === $r['code'] && false !== strpos( $r['location'], '/' . $slug . '/' ) && false !== strpos( $r['location'], 'loggedout=true' ), $r['code'] . ' ' . $r['location'] );
	$session_token = ''; // Logging out destroyed it.

	Beaver_Shield_Settings::update( array( 'login_slug' => '' ) );

	echo "Server rules: normal host\n";

	$w = Beaver_Shield_Htaccess::sync( true );
	ok( 'status ok', 'ok' === $w['check']['status'], wp_json_encode( $w['check'] ) );
	ok( 'root has Options -Indexes', false !== strpos( (string) $read( $root_file ), 'Options -Indexes' ) );
	ok( 'uploads has the PHP block', false !== strpos( (string) $read( $uploads_file ), '# BEGIN Beaver Shield' ) );
	ok( 'site loads', 200 === fetch( $base_url . '/' )['code'] );

	echo "Server rules: host refuses Options -Indexes\n";

	$refuse_options = static function ( $lines ) {
		return in_array( 'Options -Indexes', $lines, true ) ? array_merge( $lines, array( 'BeaverShieldTestRefused on' ) ) : $lines;
	};
	add_filter( 'beaver_shield_root_rules', $refuse_options );

	$w    = Beaver_Shield_Htaccess::sync( true );
	$root = (string) $read( $root_file );
	ok( 'status options_refused', 'options_refused' === $w['check']['status'], wp_json_encode( $w['check'] ) );
	ok( 'root written without Options -Indexes', false === strpos( $root, 'Options -Indexes' ) && false !== strpos( $root, '# BEGIN Beaver Shield' ) );
	ok( 'the other rules are kept', false !== strpos( $root, 'readme|changelog' ) );
	ok( 'site loads', 200 === fetch( $base_url . '/' )['code'] );

	$w = Beaver_Shield_Htaccess::sync();
	ok( 'a later save remembers the refusal', 'ok' === $w['check']['status'] && ! empty( $w['check']['options_refused'] ) && false === strpos( (string) $read( $root_file ), 'Options -Indexes' ), wp_json_encode( $w['check'] ) );

	remove_filter( 'beaver_shield_root_rules', $refuse_options );

	$w = Beaver_Shield_Htaccess::sync( true );
	ok( '"Rewrite the rules now" tries Options again', 'ok' === $w['check']['status'] && empty( $w['check']['options_refused'] ) && false !== strpos( (string) $read( $root_file ), 'Options -Indexes' ), wp_json_encode( $w['check'] ) );

	echo "Server rules: host refuses every rule\n";

	Beaver_Shield_Htaccess::remove_all();
	$clean_root    = $read( $root_file );
	$clean_uploads = $read( $uploads_file );

	$refuse_all = static function ( $lines ) {
		return array_merge( $lines, array( 'BeaverShieldTestRefused on' ) );
	};
	add_filter( 'beaver_shield_root_rules', $refuse_all );

	$w = Beaver_Shield_Htaccess::sync( true );
	ok( 'status restored', 'restored' === $w['check']['status'] && array( 'root' ) === $w['check']['restored'], wp_json_encode( $w['check'] ) );
	ok( 'root .htaccess put back byte for byte', $read( $root_file ) === $clean_root );
	ok( 'uploads rules were kept', false !== strpos( (string) $read( $uploads_file ), '# BEGIN Beaver Shield' ) );
	ok( 'site loads', 200 === fetch( $base_url . '/' )['code'] );

	remove_filter( 'beaver_shield_root_rules', $refuse_all );

	echo "Server rules: uploads rule refused\n";

	Beaver_Shield_Htaccess::remove_all();
	$clean_uploads = $read( $uploads_file );
	add_filter( 'beaver_shield_uploads_rules', $refuse_all );

	$w = Beaver_Shield_Htaccess::sync( true );
	ok( 'only uploads restored', 'restored' === $w['check']['status'] && array( 'uploads' ) === $w['check']['restored'], wp_json_encode( $w['check'] ) );
	ok( 'uploads .htaccess put back byte for byte', $read( $uploads_file ) === $clean_uploads );
	ok( 'root rules were kept', false !== strpos( (string) $read( $root_file ), '# BEGIN Beaver Shield' ) );
	ok( 'an uploads address answers normally', 500 !== fetch( $base_url . '/wp-content/uploads/beaver-shield-test.txt' )['code'] );

	remove_filter( 'beaver_shield_uploads_rules', $refuse_all );

	echo "Server rules: check cannot run\n";

	$no_answer = static function () {
		return array( 'root' => 0, 'uploads' => 0 );
	};
	add_filter( 'beaver_shield_probe', $no_answer );

	$w = Beaver_Shield_Htaccess::sync( true );
	ok( 'status unverified', 'unverified' === $w['check']['status'], wp_json_encode( $w['check'] ) );
	ok( 'Options -Indexes left out', false === strpos( (string) $read( $root_file ), 'Options -Indexes' ) && false !== strpos( (string) $read( $root_file ), '# BEGIN Beaver Shield' ) );

	remove_filter( 'beaver_shield_probe', $no_answer );
} finally {
	if ( '' !== $session_token && isset( $uid ) ) {
		WP_Session_Tokens::get_instance( $uid )->destroy( $session_token );
	}

	if ( ! $was_active && is_plugin_active( $plugin_file ) ) {
		deactivate_plugins( $plugin_file, true );
	}

	foreach ( array( 'root' => $root_file, 'uploads' => $uploads_file ) as $key => $file ) {
		if ( null === $saved[ $key ] ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		} else {
			file_put_contents( $file, $saved[ $key ] );
		}
	}

	foreach ( array( 'settings' => Beaver_Shield_Settings::OPTION, 'check' => Beaver_Shield_Htaccess::CHECK_OPTION ) as $key => $option ) {
		null === $saved[ $key ] ? delete_option( $option ) : update_option( $option, $saved[ $key ] );
	}

	$restored = $read( $root_file ) === $saved['root'] && $read( $uploads_file ) === $saved['uploads'];
	echo $restored ? "  (.htaccess files restored)\n" : "  WARNING: .htaccess files differ from before the run\n";
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
