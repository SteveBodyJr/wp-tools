<?php
/**
 * Tests for the 1.4.0 "Large WebP uploads" pass.
 *
 * Run from a shell, with a PHP whose GD or Imagick can write WebP, against a
 * local test site that has the plugin active:
 *
 *     php tests/test-webp-shrink.php /path/to/wordpress [http://site/base]
 *
 * Test images are made here, stored as attachments the way a server without
 * a WebP writer stores them (no big-image scaling), and deleted again at the
 * end together with every file they produced. The plugin's settings are put
 * back as they were.
 *
 * The site's own images are never touched: the beaver_io_shrink_candidates
 * filter limits every pass in this process to the test images. With a base
 * URL, the Tools panel is checked over HTTP as a logged-in administrator;
 * the AJAX endpoint is only called where the web server cannot write WebP
 * (it must refuse), because a request in another process cannot be limited
 * the same way and would shrink the site's real images.
 *
 * @package BeaverImageOptimizer
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';

if ( '' === $wp_root || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-webp-shrink.php /path/to/wordpress [http://site/base]\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';

require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';

if ( ! class_exists( 'Beaver_Image_Shrink' ) ) {
	fwrite( STDERR, "Beaver Image Optimizer 1.4.0 is not active on this site.\n" );
	exit( 1 );
}

if ( ! function_exists( 'imagewebp' ) ) {
	fwrite( STDERR, "This PHP cannot write WebP; run the test with one that can.\n" );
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
function io_check( $ok, $label ) {
	global $passed, $failed;
	if ( $ok ) {
		++$passed;
		echo "  ok   $label\n";
	} else {
		++$failed;
		echo "  FAIL $label\n";
	}
}

$created      = array();
$settings_was = get_option( Beaver_Image_Optimizer::OPTION_SETTINGS, null );

// Only ever the images this test made.
add_filter(
	'beaver_io_shrink_candidates',
	function ( $ids ) use ( &$created ) {
		return array_values( array_intersect( $ids, $created ) );
	}
);

register_shutdown_function(
	function () use ( &$created, $settings_was, &$passed, &$failed ) {
		foreach ( $created as $id ) {
			wp_delete_attachment( $id, true );
		}
		if ( null === $settings_was ) {
			delete_option( Beaver_Image_Optimizer::OPTION_SETTINGS );
		} else {
			update_option( Beaver_Image_Optimizer::OPTION_SETTINGS, $settings_was );
		}
		delete_option( Beaver_Image_Optimizer::OPTION_LOCK );
		echo "\n$passed passed, $failed failed\n";
		exit( $failed ? 1 : 0 );
	}
);

/**
 * Sets plugin settings for the next checks.
 *
 * @param array $changes Settings to change.
 */
function io_settings( $changes ) {
	$current = Beaver_Image_Optimizer::get_settings();
	update_option( Beaver_Image_Optimizer::OPTION_SETTINGS, array_merge( $current, $changes ) );
	Beaver_Image_Optimizer::flush_settings_cache();
}

/**
 * Makes a WebP attachment of the given size, stored without big-image
 * scaling, the way a server with no WebP writer would have stored it.
 *
 * @param int    $width  Width.
 * @param int    $height Height.
 * @param string $label  File name part.
 * @param bool   $hard   Make sharp-edged blocks instead of a photo-like
 *                       picture: these grow when resized, so the "no
 *                       smaller" guard can be tested.
 * @return int Attachment ID.
 */
function io_make( $width, $height, $label, $hard = false ) {
	global $created;

	$upload = wp_upload_dir();
	$path   = wp_unique_filename( $upload['path'], 'io-shrink-test-' . $label . '.webp' );
	$path   = trailingslashit( $upload['path'] ) . $path;

	// Photo-like: soft colour patches, blurred, so it compresses and
	// shrinks the way a real photo does. Hard: small sharp random blocks.
	$step = $hard ? 8 : 48;
	$img  = imagecreatetruecolor( $width, $height );
	for ( $y = 0; $y < $height; $y += $step ) {
		for ( $x = 0; $x < $width; $x += $step ) {
			$c = imagecolorallocate( $img, ( $x * 255 / $width + wp_rand( 0, 40 ) ) % 256, ( $y * 255 / $height + wp_rand( 0, 40 ) ) % 256, wp_rand( 60, 200 ) );
			imagefilledrectangle( $img, $x, $y, $x + $step - 1, $y + $step - 1, $c );
		}
	}
	if ( ! $hard ) {
		for ( $i = 0; $i < 4; $i++ ) {
			imagefilter( $img, IMG_FILTER_GAUSSIAN_BLUR );
		}
	}
	imagewebp( $img, $path, 90 );
	imagedestroy( $img );

	$id        = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/webp',
			'post_title'     => 'IO shrink test ' . $label,
			'post_status'    => 'inherit',
		),
		$path
	);
	$created[] = $id;

	add_filter( 'big_image_size_threshold', '__return_false' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
	remove_filter( 'big_image_size_threshold', '__return_false' );

	// Upload-time auto-optimize marks a native WebP "skipped"; keep that
	// realistic, as most of these attachments carry it.
	update_post_meta( $id, Beaver_Image_Optimizer::META_STATUS, 'skipped' );

	return $id;
}

/**
 * Every file on disk that belongs to the attachment, with sizes.
 *
 * @param int $id Attachment ID.
 * @return array<string,int> Path => bytes.
 */
function io_files( $id ) {
	$meta  = wp_get_attachment_metadata( $id );
	$file  = get_attached_file( $id );
	$dir   = trailingslashit( dirname( $file ) );
	$files = array( $file => is_file( $file ) ? filesize( $file ) : -1 );
	if ( ! empty( $meta['original_image'] ) ) {
		$files[ $dir . $meta['original_image'] ] = is_file( $dir . $meta['original_image'] ) ? filesize( $dir . $meta['original_image'] ) : -1;
	}
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
		$files[ $dir . $size['file'] ] = is_file( $dir . $size['file'] ) ? filesize( $dir . $size['file'] ) : -1;
	}
	return $files;
}

io_settings(
	array(
		'keep_originals' => 1,
		'max_width'      => 2560,
		'max_height'     => 2560,
	)
);
clearstatcache();

echo "Finding\n";

$wide      = io_make( 4200, 2800, 'wide' );
$tall      = io_make( 1800, 3600, 'tall' );
$small     = io_make( 1600, 1000, 'small' );
$converted = io_make( 3000, 2000, 'converted' );
update_post_meta( $converted, Beaver_Image_Optimizer::META_STATUS, 'optimized' );

$found = Beaver_Image_Shrink::find();
sort( $found );
io_check( array( $wide, $tall ) === array_values( $found ), 'finds the wide and the tall upload, not the small one or one this plugin converted' );
io_check( ! empty( wp_get_attachment_metadata( $wide )['sizes'] ), 'the test upload has its thumbnail sizes, like a real one' );

echo "\nDry run\n";

$before = io_files( $wide );
$dry    = Beaver_Image_Shrink::shrink( $wide, true );
clearstatcache();
io_check( 'shrunk' === $dry['status'] && '4200x2800' === $dry['from'] && '2560x1707' === $dry['to'], 'reports 4200x2800 -> 2560x1707' );
io_check( io_files( $wide ) === $before && '' === get_post_meta( $wide, Beaver_Image_Shrink::META, true ), 'writes nothing' );

echo "\nKeep originals (core's -scaled shape)\n";

$original_path = get_attached_file( $wide );
$original_hash = md5_file( $original_path );
$sizes_before  = wp_get_attachment_metadata( $wide )['sizes'];
$result        = Beaver_Image_Shrink::shrink( $wide );
clearstatcache();
$meta = wp_get_attachment_metadata( $wide );
$now  = get_attached_file( $wide );
io_check( 'shrunk' === $result['status'], 'shrinks it' );
io_check( preg_match( '/-scaled\.webp$/', $now ) && is_file( $now ), 'the attachment now points at name-scaled.webp' );
io_check( 2560 === (int) $meta['width'] && 1707 === (int) $meta['height'], 'metadata says 2560x1707' );
$dims = wp_getimagesize( $now );
io_check( 2560 === (int) $dims[0] && 'image/webp' === $dims['mime'], 'the file really is a 2560px WebP' );
io_check( wp_basename( $original_path ) === $meta['original_image'] && md5_file( $original_path ) === $original_hash, 'the original is untouched and recorded as original_image' );
io_check( wp_get_original_image_path( $wide ) === $original_path, "core's wp_get_original_image_path() finds it" );
io_check( $meta['sizes'] === $sizes_before, 'thumbnail sizes are left as they were' );
io_check( (int) $meta['filesize'] === filesize( $now ) && $result['after_bytes'] < $result['before_bytes'], 'filesize is recorded and smaller' );
io_check( ! in_array( $wide, Beaver_Image_Shrink::find(), true ), 'it is not found again' );
$again = Beaver_Image_Shrink::shrink( $wide );
io_check( 'skipped' === $again['status'], 'shrinking it again does nothing' );

echo "\nDelete originals (in place)\n";

io_settings( array( 'keep_originals' => 0 ) );
$path    = get_attached_file( $tall );
$bytes   = filesize( $path );
$result  = Beaver_Image_Shrink::shrink( $tall );
clearstatcache();
$meta = wp_get_attachment_metadata( $tall );
io_check( 'shrunk' === $result['status'] && get_attached_file( $tall ) === $path, 'shrunk under the same file name' );
$dims = wp_getimagesize( $path );
io_check( 1280 === (int) $dims[0] && 2560 === (int) $dims[1], 'the file is now 1280x2560' );
io_check( filesize( $path ) < $bytes && (int) $meta['filesize'] === filesize( $path ), 'smaller on disk, filesize recorded' );
io_check( empty( $meta['original_image'] ) && ! is_file( $path . Beaver_Image_Shrink::TEMP_SUFFIX ), 'no original_image, no temp file left' );
io_check( 1280 === (int) $meta['width'] && 2560 === (int) $meta['height'], 'metadata says 1280x2560' );
$record = get_post_meta( $tall, Beaver_Image_Shrink::META, true );
io_check( is_array( $record ) && 'in-place' === $record['mode'] && 'shrunk' === $record['status'], 'the record says in-place' );

echo "\nFailures\n";

$third = io_make( 3000, 2000, 'nomem' );
$hash  = md5_file( get_attached_file( $third ) );
add_filter( 'beaver_io_has_memory_for', '__return_false' );
$result = Beaver_Image_Shrink::shrink( $third );
remove_filter( 'beaver_io_has_memory_for', '__return_false' );
clearstatcache();
io_check( 'failed' === $result['status'] && false !== strpos( $result['message'], 'memory' ), 'not enough memory: reported as failed' );
io_check( md5_file( get_attached_file( $third ) ) === $hash && empty( wp_get_attachment_metadata( $third )['original_image'] ), 'the file is untouched' );
io_check( ! in_array( $third, Beaver_Image_Shrink::find(), true ), 'a failed image is not picked up again by itself' );

$hard   = io_make( 3000, 2000, 'hard', true );
$path   = get_attached_file( $hard );
$hash   = md5_file( $path );
$result = Beaver_Image_Shrink::shrink( $hard );
clearstatcache();
io_check( 'failed' === $result['status'] && false !== strpos( $result['message'], 'no smaller' ), 'a result that is not smaller is refused' );
io_check( md5_file( $path ) === $hash && get_attached_file( $hard ) === $path && ! glob( dirname( $path ) . '/io-shrink-test-hard*-scaled*' ), 'the original stays and no scaled file is left behind' );

$crashed = io_make( 3000, 2000, 'crashed' );
update_post_meta( $crashed, Beaver_Image_Shrink::META, array( 'status' => 'running', 'message' => 'stopped', 'time' => time() ) );
io_check( ! in_array( $crashed, Beaver_Image_Shrink::find(), true ), 'an image a request died on is not picked up again by itself' );

$summary = Beaver_Image_Shrink::summary();
io_check( $summary['failed'] >= 2 && $summary['done'] >= 2 && $summary['saved_bytes'] > 0, 'the summary counts shrunk and failed images' );

Beaver_Image_Shrink::clear_failed();
$found = Beaver_Image_Shrink::find();
io_check( in_array( $third, $found, true ) && in_array( $crashed, $found, true ), 'clear_failed() puts both back once' );
io_check( '' !== get_post_meta( $wide, Beaver_Image_Shrink::META, true ), 'and leaves shrunk records alone' );

echo "\nBatches\n";

update_option( Beaver_Image_Optimizer::OPTION_LOCK, array( 'token' => 'other', 'time' => time() ), false );
$run = Beaver_Image_Shrink::run_batch( 3 );
io_check( ! empty( $run['locked'] ) && empty( $run['items'] ), 'waits while another batch holds the lock' );
delete_option( Beaver_Image_Optimizer::OPTION_LOCK );

$run = Beaver_Image_Shrink::run_batch( 3 );
$ids = wp_list_pluck( $run['items'], 'id' );
$shrunk = wp_list_pluck( wp_list_filter( $run['items'], array( 'status' => 'shrunk' ) ), 'id' );
io_check( in_array( $third, $shrunk, true ) && in_array( $crashed, $shrunk, true ), 'a batch shrinks what is waiting' );
io_check( false === get_option( Beaver_Image_Optimizer::OPTION_LOCK ), 'and releases the lock' );

io_settings( array( 'max_width' => 0, 'max_height' => 0 ) );
io_check( array() === Beaver_Image_Shrink::find(), 'a limit of 0 x 0 turns the pass off' );
io_settings( array( 'max_width' => 2560, 'max_height' => 2560 ) );

echo "\nDeleting\n";

$scaled   = get_attached_file( $wide );
$original = wp_get_original_image_path( $wide );
wp_delete_attachment( $wide, true );
$created = array_diff( $created, array( $wide ) );
clearstatcache();
io_check( ! is_file( $scaled ) && ! is_file( $original ), 'deleting the attachment removes both the scaled file and the original' );

if ( '' !== $base_url ) {
	echo "\nOver HTTP (as an administrator)\n";

	$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	$admin  = $admins[0];
	$expire = time() + HOUR_IN_SECONDS;
	$token  = WP_Session_Tokens::get_instance( $admin->ID )->create( $expire );
	$scheme = is_ssl() ? 'secure_auth' : 'auth';
	$cookies = array(
		new WP_Http_Cookie( array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $admin->ID, $expire, $scheme, $token ) ) ),
		new WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $admin->ID, $expire, 'logged_in', $token ) ) ),
	);

	$page = wp_remote_retrieve_body( wp_remote_get( $base_url . '/wp-admin/admin.php?page=beaver-io-tools', array( 'cookies' => $cookies, 'timeout' => 30 ) ) );
	io_check( false !== strpos( $page, 'id="beaver-io-shrink-panel"' ), 'the Bulk Optimize screen shows the Large WebP uploads panel' );

	$apache_webp = false !== strpos( $page, 'id="beaver-io-shrink-start"' );
	$warned      = false !== strpos( $page, 'cannot write WebP images, so they cannot be shrunk here' );
	io_check( $apache_webp xor $warned, 'it offers the button only where the web server can write WebP, otherwise explains why' );

	// The nonce belongs to the admin's session, so it is made as them.
	wp_set_current_user( $admin->ID );
	$_COOKIE[ LOGGED_IN_COOKIE ] = $cookies[1]->value;
	$nonce                       = wp_create_nonce( Beaver_Image_Admin::NONCE_ACTION );
	$waiting                     = io_make( 3200, 2000, 'http' );

	if ( $apache_webp ) {
		echo "  skip AJAX run: this web server can write WebP and would shrink the site's real images\n";
	} else {
	$response = wp_remote_post(
		$base_url . '/wp-admin/admin-ajax.php',
		array(
			'cookies' => $cookies,
			'timeout' => 60,
			'body'    => array(
				'action' => 'beaver_io_shrink',
				'nonce'  => $nonce,
			),
		)
	);
	$json = json_decode( wp_remote_retrieve_body( $response ), true );

	io_check( isset( $json['success'] ) && false === $json['success'] && false !== strpos( $json['data']['message'] ?? '', 'cannot resize WebP' ), 'the AJAX endpoint refuses with a clear message' );
	io_check( '' === get_post_meta( $waiting, Beaver_Image_Shrink::META, true ), 'and marks nothing as failed' );
	}

	$response = wp_remote_post( $base_url . '/wp-admin/admin-ajax.php', array( 'timeout' => 30, 'body' => array( 'action' => 'beaver_io_shrink', 'nonce' => $nonce ) ) );
	io_check( 200 !== wp_remote_retrieve_response_code( $response ) || '0' === trim( wp_remote_retrieve_body( $response ) ), 'a logged-out request gets nothing' );
}
