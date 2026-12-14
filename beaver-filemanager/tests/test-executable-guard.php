<?php
/**
 * Tests for the executable guard added in 1.2.0.
 *
 * Run from a shell, never through the web:
 *
 *     php tests/test-executable-guard.php /path/to/wordpress [http://site/base]
 *
 * The plugin must be installed (not necessarily active) in that WordPress.
 * With a base URL, the upload part runs too: it activates the plugin for the
 * run, sends real multipart uploads to admin-ajax.php as an administrator,
 * then puts the plugin's state back. The test works inside a throwaway folder
 * under uploads and restores the plugin's settings option afterwards.
 *
 * @package BeaverFileManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';

if ( '' === $wp_root || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-executable-guard.php /path/to/wordpress [http://site/base]\n" );
	exit( 1 );
}

define( 'WP_ADMIN', true );
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugin_file = 'beaver-filemanager/beaver-filemanager.php';

if ( ! class_exists( 'Beaver_FM_Filesystem' ) ) {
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
 * Stores settings and clears the plugin's in-memory copy.
 */
function set_settings( $settings ) {
	update_option( Beaver_FM_Settings::OPTION, $settings );

	$cache = new ReflectionProperty( 'Beaver_FM_Settings', 'cache' );
	$cache->setAccessible( true );
	$cache->setValue( null, null );
}

$saved_option = get_option( Beaver_FM_Settings::OPTION, null );
$was_active   = is_plugin_active( $plugin_file );
$sandbox      = wp_upload_dir()['basedir'] . '/bfm-guard-test-' . wp_generate_password( 8, false, false );

wp_mkdir_p( $sandbox );
chmod( $sandbox, 0777 ); // The web server runs as another user.
$sandbox = wp_normalize_path( realpath( $sandbox ) );

// What a 1.1.0 install has stored: no allow_executable key at all.
$old_install = Beaver_FM_Settings::defaults();
unset( $old_install['allow_executable'] );
$old_install['root']        = 'custom';
$old_install['custom_root'] = $sandbox;
$old_install['log_enabled'] = 0;
$old_install['backups']     = 0;
$old_install['use_trash']   = 0;

$session_token = '';

try {
	echo "Names\n";

	$runnable = array( 'shell.php', 'SHELL.PHP', 'x.phtml', 'x.phar', 'x.php7', 'x.pht', 'x.shtml', 'x.php.jpg', 'x.php.', 'x.php ', 'x.php::$DATA', '.htaccess', '.HTACCESS', '.user.ini', 'php.ini', 'web.config' );
	$harmless = array( 'photo.jpg', 'style.css', 'notes.txt', 'archive.zip', 'phpinfo.txt', 'my-php-notes.md', 'htaccess.txt', '.htaccess.bak', 'readme', '.env' );

	foreach ( $runnable as $name ) {
		ok( "runnable: {$name}", Beaver_FM_Filesystem::is_executable_name( $name ) );
	}

	foreach ( $harmless as $name ) {
		ok( "harmless: {$name}", ! Beaver_FM_Filesystem::is_executable_name( $name ) );
	}

	echo "Upgrade from 1.1.0 (no key stored) gets the guard\n";

	set_settings( $old_install );
	ok( 'guard on for an old install', ! Beaver_FM_Settings::allows_executable() );
	ok( 'sandbox is the root', Beaver_FM_Filesystem::root_path() === $sandbox, Beaver_FM_Filesystem::root_path() );

	echo "Create\n";

	$r = Beaver_FM_Filesystem::create_file( '', 'shell.php' );
	ok( 'create shell.php refused', is_wp_error( $r ) && 'beaver_fm_executable_blocked' === $r->get_error_code() );
	ok( 'shell.php not on disk', ! file_exists( $sandbox . '/shell.php' ) );

	$r = Beaver_FM_Filesystem::create_file( '', '.htaccess' );
	ok( 'create .htaccess refused', is_wp_error( $r ) );

	$r = Beaver_FM_Filesystem::create_file( '', 'notes.txt' );
	ok( 'create notes.txt allowed', ! is_wp_error( $r ) && is_file( $sandbox . '/notes.txt' ) );

	echo "Rename\n";

	$r = Beaver_FM_Filesystem::rename( 'notes.txt', 'notes.php' );
	ok( 'notes.txt -> notes.php refused', is_wp_error( $r ) && is_file( $sandbox . '/notes.txt' ) && ! file_exists( $sandbox . '/notes.php' ) );

	$r = Beaver_FM_Filesystem::rename( 'notes.txt', 'notes.php.jpg' );
	ok( 'notes.txt -> notes.php.jpg refused', is_wp_error( $r ) );

	$r = Beaver_FM_Filesystem::rename( 'notes.txt', 'notes.md' );
	ok( 'notes.txt -> notes.md allowed', ! is_wp_error( $r ) && is_file( $sandbox . '/notes.md' ) );

	// A PHP file that is already there (as if put there by FTP).
	file_put_contents( $sandbox . '/functions.php', "<?php\n" );
	$r = Beaver_FM_Filesystem::rename( 'functions.php', 'functions.php.bak' );
	ok( 'functions.php -> functions.php.bak allowed', ! is_wp_error( $r ) && is_file( $sandbox . '/functions.php.bak' ) );
	$r = Beaver_FM_Filesystem::rename( 'functions.php.bak', 'functions.php' );
	ok( 'functions.php.bak -> functions.php allowed (already code)', ! is_wp_error( $r ) && is_file( $sandbox . '/functions.php' ) );

	echo "Editing an existing PHP file still works\n";

	$r = Beaver_FM_Editor::save( 'functions.php', "<?php\n// edited\n" );
	ok( 'save functions.php allowed', ! is_wp_error( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );

	echo "Copy keeps existing names\n";

	wp_mkdir_p( $sandbox . '/copy-to' );
	$r = Beaver_FM_Filesystem::transfer( array( 'functions.php' ), 'copy-to', 'copy' );
	ok( 'copy functions.php allowed', 1 === $r['done'] && is_file( $sandbox . '/copy-to/functions.php' ) );

	echo "Unzip\n";

	if ( class_exists( 'ZipArchive' ) ) {
		$zip = new ZipArchive();
		$zip->open( $sandbox . '/mixed.zip', ZipArchive::CREATE );
		$zip->addFromString( 'theme/style.css', 'body{}' );
		$zip->addFromString( 'theme/shell.php', '<?php echo 1;' );
		$zip->addFromString( 'theme/img.php.jpg', '<?php echo 1;' );
		$zip->addFromString( 'theme/.htaccess', 'AddType application/x-httpd-php .jpg' );
		$zip->addFromString( 'theme/readme.txt', 'hi' );
		$zip->close();

		$r = Beaver_FM_Filesystem::unzip( 'mixed.zip' );
		ok( 'unzip ran', is_array( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );
		ok( 'unzip wrote 2 safe files', is_array( $r ) && 2 === $r['files'], is_array( $r ) ? (string) $r['files'] : '' );
		ok( 'unzip skipped 3', is_array( $r ) && 3 === $r['skipped'] );
		ok( 'unzip reports what it left out', is_array( $r ) && 1 === count( $r['errors'] ) && false !== strpos( $r['errors'][0], 'theme/shell.php' ) );
		ok( 'style.css extracted', is_file( $sandbox . '/theme/style.css' ) );
		ok( 'shell.php not extracted', ! file_exists( $sandbox . '/theme/shell.php' ) );
		ok( 'img.php.jpg not extracted', ! file_exists( $sandbox . '/theme/img.php.jpg' ) );
		ok( '.htaccess not extracted', ! file_exists( $sandbox . '/theme/.htaccess' ) );
	} else {
		echo "  skip ZipArchive missing in this PHP\n";
	}

	echo "Guard off: old behaviour\n";

	$open                     = $old_install;
	$open['allow_executable'] = 1;
	set_settings( $open );

	ok( 'setting on allows executables', Beaver_FM_Settings::allows_executable() );
	$r = Beaver_FM_Filesystem::create_file( '', 'page-about.php' );
	ok( 'create page-about.php allowed', ! is_wp_error( $r ) && is_file( $sandbox . '/page-about.php' ) );
	$r = Beaver_FM_Filesystem::rename( 'notes.md', 'notes.php' );
	ok( 'rename to .php allowed', ! is_wp_error( $r ) );

	if ( class_exists( 'ZipArchive' ) ) {
		$r = Beaver_FM_Filesystem::unzip( 'mixed.zip', 'copy-to' );
		ok( 'unzip extracts all 5', is_array( $r ) && 5 === $r['files'] && 0 === $r['skipped'] );
	}

	add_filter( 'beaver_fm_allow_executable', '__return_false' );
	ok( 'filter can force the guard back on', ! Beaver_FM_Settings::allows_executable() );
	remove_filter( 'beaver_fm_allow_executable', '__return_false' );

	echo "Settings form\n";

	$clean = Beaver_FM_Settings::sanitize( array( 'root' => 'abspath' ) );
	ok( 'unticked box saves 0', 0 === $clean['allow_executable'] );
	$clean = Beaver_FM_Settings::sanitize( array( 'root' => 'abspath', 'allow_executable' => '1' ) );
	ok( 'ticked box saves 1', 1 === $clean['allow_executable'] );
	ok( 'new installs default to 0', 0 === Beaver_FM_Settings::defaults()['allow_executable'] );

	if ( '' !== $base_url ) {
		echo "Upload over HTTP (admin-ajax.php)\n";

		// Test sites often define DISALLOW_FILE_EDIT; the guard sits behind it.
		$http_settings                      = $old_install;
		$http_settings['override_disallow'] = 1;
		set_settings( $http_settings );

		if ( ! $was_active ) {
			$activated = activate_plugin( $plugin_file );
			ok( 'plugin activated for the run', ! is_wp_error( $activated ) );
		}

		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$uid    = (int) $admins[0];
		$expire = time() + 600;

		$session_token = WP_Session_Tokens::get_instance( $uid )->create( $expire );
		$auth          = wp_generate_auth_cookie( $uid, $expire, 'auth', $session_token );
		$logged_in     = wp_generate_auth_cookie( $uid, $expire, 'logged_in', $session_token );

		wp_set_current_user( $uid );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in;
		$nonce                       = wp_create_nonce( Beaver_FM_Admin::NONCE_ACTION );
		$cookie                      = AUTH_COOKIE . '=' . rawurlencode( $auth ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( $logged_in );

		$upload = static function ( $name, $body ) use ( $base_url, $nonce, $cookie ) {
			$tmp = tempnam( sys_get_temp_dir(), 'bfm' );
			file_put_contents( $tmp, $body );

			$ch = curl_init( $base_url . '/wp-admin/admin-ajax.php' );
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_POST           => true,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_HTTPHEADER     => array( 'Cookie: ' . $cookie ),
					CURLOPT_POSTFIELDS     => array(
						'action'   => 'beaver_fm_upload',
						'nonce'    => $nonce,
						'path'     => '',
						'files[0]' => new CURLFile( $tmp, 'application/octet-stream', $name ),
					),
				)
			);
			$raw = curl_exec( $ch );
			curl_close( $ch );
			unlink( $tmp );

			return json_decode( (string) $raw, true );
		};

		$r = $upload( 'hello.txt', 'hello' );
		ok( 'upload hello.txt accepted', ! empty( $r['success'] ) && 1 === count( $r['data']['entries'] ?? array() ) && is_file( $sandbox . '/hello.txt' ), wp_json_encode( $r ) );

		foreach ( array( 'shell.php', 'shell.phtml', 'shell.phar', '.htaccess', '.user.ini' ) as $name ) {
			$r = $upload( $name, '<?php echo 1;' );
			ok(
				"upload {$name} refused",
				! empty( $r['success'] ) && 0 === count( $r['data']['entries'] ?? array( 1 ) ) && 1 === count( $r['data']['errors'] ?? array() ) && ! file_exists( $sandbox . '/' . $name ),
				wp_json_encode( $r )
			);
		}

		$r = $upload( 'img.php.jpg', '<?php echo 1;' );
		$on_disk = glob( $sandbox . '/img*' );
		ok( 'upload img.php.jpg never lands with .php inside', ! array_filter( (array) $on_disk, array( 'Beaver_FM_Filesystem', 'is_executable_name' ) ), wp_json_encode( $on_disk ) );
	}
} finally {
	if ( '' !== $session_token && isset( $uid ) ) {
		WP_Session_Tokens::get_instance( $uid )->destroy( $session_token );
	}

	if ( ! $was_active && is_plugin_active( $plugin_file ) ) {
		deactivate_plugins( $plugin_file, true );
	}

	if ( null === $saved_option ) {
		delete_option( Beaver_FM_Settings::OPTION );
	} else {
		update_option( Beaver_FM_Settings::OPTION, $saved_option );
	}

	// Remove the sandbox.
	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $items as $item ) {
		$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}

	rmdir( $sandbox );
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
