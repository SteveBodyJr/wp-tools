<?php
/**
 * Tests for 1.5.1: default-language lists leave translations out, and
 * translating keeps backslashes in content and custom fields.
 *
 * Run from a shell against a local site that has at least one published
 * translation, never through the web:
 *
 *     php tests/test-lists-and-slashes.php /path/to/wordpress http://site/base [lang]
 *
 * No AI provider is called: every request to the provider is answered here
 * with the text it was sent, so a "translation" is a copy and any lost
 * backslash shows. The test makes one draft post and its draft translation,
 * and deletes both at the end.
 *
 * @package BeaverTranslate
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$wp_root  = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$base_url = isset( $argv[2] ) ? rtrim( $argv[2], '/' ) : '';
$lang     = isset( $argv[3] ) ? $argv[3] : 'fr';

if ( '' === $wp_root || '' === $base_url || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "Usage: php test-lists-and-slashes.php /path/to/wordpress http://site/base [lang]\n" );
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

function fetch( $url ) {
	$ch = curl_init( $url );
	curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HEADER => true ) );
	$raw  = (string) curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	preg_match( '/^Location:\s*(\S+)/mi', $raw, $m );

	return array( 'code' => $code, 'body' => $raw, 'location' => $m[1] ?? '' );
}

global $wpdb;

echo "Lists\n";

// Prefer a translation whose post type has an archive page to list it on.
$translation = null;
$candidates  = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT p.* FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s WHERE p.post_status = 'publish' AND p.post_type <> 'page' ORDER BY p.ID",
		Beaver_Translate_Translator::META_LANGUAGE,
		$lang
	)
);

foreach ( $candidates as $candidate ) {
	if ( null === $translation || ( ! get_post_type_archive_link( $translation->post_type ) && get_post_type_archive_link( $candidate->post_type ) ) ) {
		$translation = $candidate;
	}
}

if ( ! $translation ) {
	echo "  skip no published {$lang} translation on this site\n";
} else {
	$title   = esc_html( $translation->post_title );
	$needle  = mb_substr( wptexturize( $translation->post_title ), 0, 25 );
	$archive = get_post_type_archive_link( $translation->post_type );
	$source  = (int) get_post_meta( $translation->ID, Beaver_Translate_Translator::META_SOURCE_ID, true );

	echo "  (using {$translation->post_type} #{$translation->ID} “{$translation->post_title}”, source #{$source})\n";

	if ( $archive ) {
		$en = fetch( $archive );
		ok( 'English archive leaves the translation out', 200 === $en['code'] && false === strpos( $en['body'], $needle ), $archive );

		$fr_archive = str_replace( home_url( '/' ), home_url( '/' . $lang . '/' ), $archive );
		$fr         = fetch( $fr_archive );
		ok( "{$lang} archive still lists it", 200 === $fr['code'] && false !== strpos( $fr['body'], $needle ), $fr_archive );
	}

	$word = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $translation->post_title );
	$word = array_reduce( explode( ' ', $word ), static function ( $c, $w ) { return mb_strlen( $w ) > mb_strlen( $c ) ? $w : $c; }, '' );
	$en   = fetch( home_url( '/?s=' . rawurlencode( $word ) ) );
	ok( "English search for “{$word}” leaves the translation out", 200 === $en['code'] && false === strpos( $en['body'], $needle ) );

	$home = fetch( home_url( '/' ) );
	ok( 'English home page leaves the translation out', 200 === $home['code'] && false === strpos( $home['body'], $needle ) );

	$single = fetch( get_permalink( $translation ) );
	ok( 'the translation’s own page opens', 200 === $single['code'], get_permalink( $translation ) . ' ' . $single['code'] );

	$bare = fetch( home_url( user_trailingslashit( $translation->post_type === 'post' ? $translation->post_name : get_post_type_object( $translation->post_type )->rewrite['slug'] . '/' . $translation->post_name ) ) );
	ok( 'its address without the prefix still redirects to it', 301 === $bare['code'] && false !== strpos( $bare['location'], '/' . $lang . '/' ), $bare['code'] . ' ' . $bare['location'] );

	if ( $source ) {
		ok( 'the original opens in English', 200 === fetch( get_permalink( $source ) )['code'] );
	}
}

echo "Backslashes survive translating\n";

// Answer every provider request with the text it was sent.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$body = json_decode( (string) ( $args['body'] ?? '' ), true );
		$msgs = $body['messages'] ?? array();
		$last = end( $msgs );
		$text = is_array( $last ) ? (string) ( $last['content'] ?? '' ) : '';

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => $text ) ) ), 'usage' => array( 'prompt_tokens' => 1, 'completion_tokens' => 1 ) ) ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
		);
	},
	10,
	3
);

$types     = (array) Beaver_Translate_Settings::get( 'translatable_post_types', array( 'post' ) );
$post_type = in_array( 'post', $types, true ) ? 'post' : reset( $types );

$content = "<!-- wp:paragraph {\"className\":\"say-\\u0022hi\\u0022\"} -->\n<p>Files live in C:\\temp\\safari and the regex is \\d+ days.</p>\n<!-- /wp:paragraph -->";
$json    = '[{"id":"a1","settings":{"title":"Say \"jambo\" on day one","link":"https:\/\/example.com\/x"}}]';
$prose   = 'Pack a jacket for the crater rim at C:\\dawn, it gets cold.';
$array   = array( 'note' => 'Backslash \\ inside an array', 'n' => 3 );

$source_id = wp_insert_post(
	wp_slash(
		array(
			'post_type'    => $post_type,
			'post_status'  => 'draft',
			'post_title'   => 'Beaver Translate slash test',
			'post_content' => $content,
		)
	),
	true
);

$draft_id = 0;

try {
	ok( 'source draft created', ! is_wp_error( $source_id ) && $source_id > 0 );

	update_post_meta( $source_id, 'bt_test_json', wp_slash( $json ) );
	update_post_meta( $source_id, 'bt_test_prose', wp_slash( $prose ) );
	update_post_meta( $source_id, 'bt_test_array', wp_slash( $array ) );

	ok( 'source content stored with its backslashes', get_post_field( 'post_content', $source_id ) === $content );
	ok( 'source JSON field stored with its backslashes', get_post_meta( $source_id, 'bt_test_json', true ) === $json );

	$draft_id = Beaver_Translate_Translator::translate( $source_id, $lang, true );
	ok( 'translate() made a draft', ! is_wp_error( $draft_id ) && $draft_id > 0, is_wp_error( $draft_id ) ? $draft_id->get_error_message() : '' );

	if ( ! is_wp_error( $draft_id ) && $draft_id > 0 ) {
		$got = get_post_field( 'post_content', $draft_id );
		ok( 'content keeps \\u0022 and C:\\temp', $got === $content, $got );
		ok( 'JSON field (Elementor-style) copied intact', get_post_meta( $draft_id, 'bt_test_json', true ) === $json, (string) get_post_meta( $draft_id, 'bt_test_json', true ) );
		ok( 'array field copied intact', get_post_meta( $draft_id, 'bt_test_array', true ) === $array, wp_json_encode( get_post_meta( $draft_id, 'bt_test_array', true ) ) );

		if ( Beaver_Translate_Settings::get( 'translate_custom_fields' ) ) {
			ok( 'translated prose field keeps its backslash', get_post_meta( $draft_id, 'bt_test_prose', true ) === $prose, (string) get_post_meta( $draft_id, 'bt_test_prose', true ) );
		}

		ok( 'draft is marked as the translation', $lang === get_post_meta( $draft_id, Beaver_Translate_Translator::META_LANGUAGE, true ) );
	}
} finally {
	if ( $draft_id && ! is_wp_error( $draft_id ) ) {
		wp_delete_post( $draft_id, true );
	}

	if ( $source_id && ! is_wp_error( $source_id ) ) {
		wp_delete_post( $source_id, true );
	}

	ok( 'test posts removed', ! get_post( $source_id ) && ( ! $draft_id || is_wp_error( $draft_id ) || ! get_post( $draft_id ) ) );
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
