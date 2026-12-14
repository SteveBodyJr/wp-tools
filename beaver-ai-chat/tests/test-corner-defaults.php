<?php
/**
 * Tests for the 2.1.1 corner defaults: new installs start square with
 * bubbles that match the window, while a site that saved its settings before
 * the corner options existed keeps the rounded look it always had.
 *
 * Run from a shell against a local site with the plugin active:
 *
 *     php tests/test-corner-defaults.php /path/to/wordpress
 *
 * Nothing is written: each case feeds the saved option in through the
 * pre_option filter.
 *
 * @package BeaverAIChat
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';

if ( '' === $wp_root || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-corner-defaults.php /path/to/wordpress\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';

require $wp_root . '/wp-load.php';

if ( ! class_exists( 'BAC_Settings' ) ) {
	fwrite( STDERR, "Beaver AI Chat is not active on this site.\n" );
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
function bac_check( $ok, $label ) {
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
 * Reads the two corner settings as the plugin would with the given option.
 *
 * @param array $saved The stored option; an empty array for "never saved" (false would not override the real one).
 * @return string[] corner_style and bubble_style.
 */
function bac_corners_with( $saved ) {
	$raw = new ReflectionProperty( 'BAC_Settings', 'raw' );
	$raw->setAccessible( true );
	$raw->setValue( null, null );

	$feed = static function () use ( $saved ) {
		return $saved;
	};
	add_filter( 'pre_option_' . BAC_OPTION, $feed );
	$out = array( BAC_Settings::get( 'corner_style' ), BAC_Settings::get( 'bubble_style' ) );
	remove_filter( 'pre_option_' . BAC_OPTION, $feed );
	$raw->setValue( null, null );

	return $out;
}

bac_check( array( 'square', 'match' ) === bac_corners_with( array() ), 'never saved (new install): square window, bubbles match' );
bac_check( array( 'square', 'match' ) === array( BAC_Settings::defaults()['corner_style'], BAC_Settings::defaults()['bubble_style'] ), 'the defaults activation stores are square and match' );
bac_check( array( 'rounded', 'rounded' ) === bac_corners_with( array( 'assistant_name' => 'Ollie' ) ), 'saved before the corner options existed: stays rounded' );
bac_check( array( 'square', 'rounded' ) === bac_corners_with( array( 'assistant_name' => 'X', 'corner_style' => 'square' ) ), 'a saved square window keeps its choice; its missing bubble choice stays rounded' );
bac_check( array( 'rounded', 'match' ) === bac_corners_with( array( 'corner_style' => 'rounded', 'bubble_style' => 'match' ) ), 'saved choices are kept as they are' );

$clean = BAC_Settings::sanitize( array() );
bac_check( 'square' === $clean['corner_style'] && 'match' === $clean['bubble_style'], 'a settings form without the fields saves square and match' );
$clean = BAC_Settings::sanitize( array( 'corner_style' => 'bogus', 'bubble_style' => 'bogus' ) );
bac_check( 'square' === $clean['corner_style'] && 'match' === $clean['bubble_style'], 'unknown values fall back to square and match' );

echo "\n$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
