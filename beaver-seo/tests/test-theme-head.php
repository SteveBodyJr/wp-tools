<?php
/**
 * Tests for 1.1.1: on an African Travel Tour site every head tag appears once,
 * in both "theme writes them" and "Beaver SEO writes them" modes, and values
 * typed into Beaver SEO reach the theme's tags.
 *
 * Run from a shell against a local ATT site, never through the web:
 *
 *     php tests/test-theme-head.php /path/to/wordpress http://site/base [path ...]
 *
 * Paths default to the home page plus the first post, page and safari package
 * found. The plugin's settings and the one post's fields it changes are put
 * back at the end.
 *
 * @package BeaverSEO
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';

if ( '' === $wp_root || '' === $base_url || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-theme-head.php /path/to/wordpress http://site/base [path ...]\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require $wp_root . '/wp-load.php';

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

function head_of( $url ) {
	$html = (string) wp_remote_retrieve_body( wp_remote_get( add_query_arg( 'bseo-test', wp_rand(), $url ), array( 'timeout' => 20, 'sslverify' => false ) ) );
	$end  = stripos( $html, '</head>' );

	return false === $end ? $html : substr( $html, 0, $end );
}

function tag_counts( $head ) {
	$patterns = array(
		'title'          => '/<title[\s>]/i',
		'description'    => '/<meta\s+name="description"/i',
		'og:title'       => '/property="og:title"/i',
		'og:description' => '/property="og:description"/i',
		'og:image'       => '/property="og:image"/i',
		'canonical'      => '/rel="canonical"/i',
		'twitter:card'   => '/name="twitter:card"/i',
		'ld+json'        => '/application\/ld\+json/i',
	);
	$counts   = array();

	foreach ( $patterns as $name => $pattern ) {
		$counts[ $name ] = preg_match_all( $pattern, $head );
	}

	return $counts;
}

function check_once( $label, $url, $require_all = true ) {
	$counts = tag_counts( head_of( $url ) );
	$twice  = array_keys( array_filter( $counts, static function ( $n ) { return $n > 1; } ) );
	$none   = array_keys( array_filter( array( 'title' => $counts['title'], 'description' => $counts['description'], 'canonical' => $counts['canonical'], 'og:title' => $counts['og:title'] ), static function ( $n ) { return 0 === $n; } ) );

	if ( $require_all ) {
		ok( "{$label}: every tag once", ! $twice && ! $none, ( $twice ? 'twice: ' . implode( ', ', $twice ) : '' ) . ( $none ? ' missing: ' . implode( ', ', $none ) : '' ) );
	} else {
		// Beaver SEO on its own writes less than the theme (no description
		// unless one is typed, no canonical on archives): only duplicates fail.
		ok( "{$label}: no tag twice", ! $twice, 'twice: ' . implode( ', ', $twice ) );

		if ( $none ) {
			echo '       note: not written here: ' . implode( ', ', $none ) . "\n";
		}
	}

	return $counts;
}

$paths = array_slice( $argv, 3 );

if ( ! $paths ) {
	$paths = array( '/' );

	foreach ( array( 'post', 'page', 'safari_package' ) as $type ) {
		$id = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );

		if ( $id ) {
			$paths[] = wp_make_link_relative( get_permalink( $id[0] ) );
		}
	}

	if ( get_post_type_archive_link( 'safari_package' ) ) {
		$paths[] = wp_make_link_relative( get_post_type_archive_link( 'safari_package' ) );
	}
}

$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
$urls      = array();

foreach ( $paths as $path ) {
	$relative        = 0 === strpos( $path, $home_path ) ? substr( $path, strlen( $home_path ) ) : ltrim( $path, '/' );
	$urls[ '/' . $relative ] = home_url( '/' . $relative );
}

$saved_settings = get_option( Beaver_SEO_Settings::OPTION, null );
$tour           = get_posts( array( 'post_type' => array( 'safari_package', 'post' ), 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) );
$tour           = $tour ? $tour[0] : null;
$saved_meta     = array();
$meta_keys      = array( Beaver_SEO_Meta::META_DESCRIPTION, Beaver_SEO_Meta::META_CANONICAL, Beaver_SEO_Meta::META_IMAGE );

if ( $tour ) {
	foreach ( $meta_keys as $key ) {
		$saved_meta[ $key ] = metadata_exists( 'post', $tour->ID, $key ) ? get_post_meta( $tour->ID, $key, true ) : null;
	}
}

$set_mode = static function ( $mode ) {
	$settings               = Beaver_SEO_Settings::all();
	$settings['theme_head'] = $mode;
	update_option( Beaver_SEO_Settings::OPTION, $settings );
	Beaver_SEO_Settings::flush();
};

try {
	echo "Theme writes the tags (default)\n";

	$set_mode( 'auto' );

	foreach ( $urls as $label => $url ) {
		check_once( $label, $url );
	}

	if ( $tour ) {
		$url   = get_permalink( $tour );
		$image = (int) get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC' ) )[0];

		update_post_meta( $tour->ID, Beaver_SEO_Meta::META_DESCRIPTION, 'Beaver SEO test description for this page.' );
		update_post_meta( $tour->ID, Beaver_SEO_Meta::META_CANONICAL, home_url( '/beaver-seo-test-canonical/' ) );
		update_post_meta( $tour->ID, Beaver_SEO_Meta::META_IMAGE, $image );

		$head = head_of( $url );
		ok( 'typed description reaches the theme’s tag', 1 === preg_match_all( '/name="description" content="Beaver SEO test description for this page\./', $head ) && 1 === tag_counts( $head )['description'] );
		ok( 'typed canonical reaches the theme’s tag', false !== strpos( $head, 'rel="canonical" href="' . home_url( '/beaver-seo-test-canonical/' ) . '"' ) && 1 === tag_counts( $head )['canonical'] );
		ok( 'typed image reaches the theme’s og:image', false !== strpos( $head, 'property="og:image" content="' . wp_get_attachment_image_url( $image, 'full' ) . '"' ) && 1 === tag_counts( $head )['og:image'] );
	}

	echo "Beaver SEO writes the tags\n";

	$set_mode( 'beaver' );

	foreach ( $urls as $label => $url ) {
		check_once( $label, $url, false );
	}

	$head = head_of( home_url( '/' ) );
	ok( 'theme’s block is switched off', false === strpos( $head, '"TravelAgency"' ) || 1 === tag_counts( $head )['ld+json'] );

	if ( $tour ) {
		$head = head_of( get_permalink( $tour ) );
		ok( 'typed description is used by Beaver SEO', false !== strpos( $head, 'Beaver SEO test description for this page.' ) );
	}
} finally {
	null === $saved_settings ? delete_option( Beaver_SEO_Settings::OPTION ) : update_option( Beaver_SEO_Settings::OPTION, $saved_settings );

	if ( $tour ) {
		foreach ( $saved_meta as $key => $value ) {
			null === $value ? delete_post_meta( $tour->ID, $key ) : update_post_meta( $tour->ID, $key, $value );
		}
	}

	echo "  (settings and page fields restored)\n";
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
