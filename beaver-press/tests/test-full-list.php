<?php
// Beaver Press test: run from the command line only (see tests/README.md).
// 3.2.1 `wp beaver-press missing`: a signed list request writes down every missing text of a page
// in full (not 5 cut to 160 characters), and the signature grants nothing else.
if ( PHP_SAPI !== 'cli' ) { exit; }
require __DIR__ . '/bootstrap.php'; // WordPress + settings put back however the test ends.
$pass = 0; $fail = 0;
function ok( $n, $c, $x = '' ) { global $pass, $fail; $c ? $pass++ : $fail++; echo ( $c ? 'PASS ' : 'FAIL ' ), $n, $x ? "  [$x]" : '', "\n"; }
$set   = function ( $name, $value ) { $r = new ReflectionProperty( 'BP_Complete', $name ); $r->setAccessible( true ); $r->setValue( null, $value ); };
$get   = function ( $name ) { $r = new ReflectionProperty( 'BP_Complete', $name ); $r->setAccessible( true ); return $r->getValue(); };
$reset = function () use ( $set ) { foreach ( array( 'missing' => 0, 'missing_texts' => array(), 'missing_full' => array() ) as $k => $v ) { $set( $k, $v ); } };
// list_request_id() keeps its answer for the request: test it in a fresh PHP for each header.
$id_for = function ( $header ) {
	$php = escapeshellarg( PHP_BINARY );
	$code = 'require getenv("BP_WP_LOAD"); echo BP_Complete::list_request_id();';
	$env  = 'BP_WP_LOAD=' . escapeshellarg( getenv( 'BP_WP_LOAD' ) ?: dirname( __DIR__, 4 ) . '/wp-load.php' ) . ' HTTP_X_BEAVER_PRESS_LIST=' . escapeshellarg( $header );
	return trim( (string) shell_exec( "$env $php -r " . escapeshellarg( '$_SERVER["HTTP_X_BEAVER_PRESS_LIST"] = getenv("HTTP_X_BEAVER_PRESS_LIST"); ' . $code ) . ' 2>/dev/null' ) );
};

// Signature.
$id = 'abcdefghij0123456789';
ok( 'valid signature accepted', $id === $id_for( $id . '.' . BP_Complete::list_token( $id ) ) );
ok( 'previous window accepted', $id === $id_for( $id . '.' . BP_Complete::list_token( $id, (int) floor( time() / BP_Guard::WINDOW ) - 1 ) ) );
ok( 'old window refused', '' === $id_for( $id . '.' . BP_Complete::list_token( $id, (int) floor( time() / BP_Guard::WINDOW ) - 2 ) ) );
ok( 'token of another id refused', '' === $id_for( $id . '.' . BP_Complete::list_token( 'zzzzzzzzzzzzzzzzzzzz' ) ) );
ok( 'bad shape refused', '' === $id_for( 'x.' . BP_Complete::list_token( 'x' ) ) && '' === $id_for( $id . '.nothex' ) );
ok( 'list token is not a run token', BP_Complete::list_token( $id ) !== BP_Guard::run_token() );

// Not a list request (this CLI process): only the first 5, cut to 160, as before.
$long = str_repeat( 'Long safari sentence ', 12 ); // 252 characters.
$reset();
BP_Complete::note( array( 'translateable_strings' => array_merge( array( $long ), array_map( fn( $i ) => "Text number $i here", range( 1, 8 ) ) ) ), array() );
ok( 'normal request: 5 kept', 5 === count( $get( 'missing_texts' ) ) );
ok( 'normal request: cut to 160', 160 === mb_strlen( $get( 'missing_texts' )[0] ) );
ok( 'normal request: no full list', array() === $get( 'missing_full' ) );

// List request in a child PHP: every text, whole, with the engine's original.
$php  = escapeshellarg( PHP_BINARY );
$code = '$_SERVER["HTTP_X_BEAVER_PRESS_LIST"] = getenv("H"); require getenv("BP_WP_LOAD");'
	. '$r = new ReflectionProperty("BP_Complete", "missing_full"); $r->setAccessible(true);'
	. 'BP_Complete::note(array("translateable_strings" => array_merge(array(str_repeat("Long safari sentence ", 12), "<b>Last</b> quarter", "1,250"), array_map(fn($i) => "Text number $i here", range(1, 8))), "nodes" => array(array("type" => "text"))), array());'
	. 'echo wp_json_encode(array_values($r->getValue()));';
$env  = 'BP_WP_LOAD=' . escapeshellarg( getenv( 'BP_WP_LOAD' ) ?: dirname( __DIR__, 4 ) . '/wp-load.php' ) . ' H=' . escapeshellarg( $id . '.' . BP_Complete::list_token( $id ) );
$full = json_decode( (string) shell_exec( "$env $php -r " . escapeshellarg( $code ) . ' 2>/dev/null' ), true );
ok( 'list request: all 10 texts (no number)', is_array( $full ) && 10 === count( $full ), is_array( $full ) ? (string) count( $full ) : 'no output' );
ok( 'list request: long text whole', is_array( $full ) && str_repeat( 'Long safari sentence ', 12 ) === $full[0]['original'] && 'text' === $full[0]['type'] );
ok( 'list request: original keeps tags, text is plain', is_array( $full ) && '<b>Last</b> quarter' === $full[1]['original'] && 'Last quarter' === $full[1]['text'] );

// The list header never makes a request trusted (no paid translation).
$code = '$_SERVER["HTTP_X_BEAVER_PRESS_LIST"] = getenv("H"); require getenv("BP_WP_LOAD"); echo BP_Guard::is_run_request() ? "run" : "plain";';
ok( 'list header is not a run request', 'plain' === trim( (string) shell_exec( "$env $php -r " . escapeshellarg( $code ) . ' 2>/dev/null' ) ) );

// End to end over HTTP (needs a translated page on this site).
$settings = TRP_Translate_Press::get_trp_instance()->get_component( 'settings' )->get_settings();
$langs    = array_values( array_diff( (array) $settings['translation-languages'], array( $settings['default-language'] ) ) );
if ( $langs ) {
	$list = BP_Complete::full_list( home_url( '/' ), $langs[0] );
	ok( 'home page list over HTTP', is_array( $list ) && 200 === $list['status'] && $list['missing'] >= count( $list['texts'] ), is_wp_error( $list ) ? $list->get_error_message() : '' );
	if ( is_array( $list ) ) {
		$recorded = BP_Complete::map( true )[ $langs[0] ][ BP_Complete::key( home_url( '/' ) ) ] ?? null;
		ok( 'list count matches the page record', (int) $recorded === (int) $list['missing'], "record $recorded, list {$list['missing']}" );
		global $wpdb;
		ok( 'list answers removed after reading', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . BP_Complete::LIST_TRANSIENT ) . '%' ) ) );
	}
	$bad = BP_Complete::full_list( home_url( '/' ), 'xx_XX' );
	ok( 'unknown language refused', is_wp_error( $bad ) && 'bp_language' === $bad->get_error_code() );
} else {
	ok( 'site has a translation language (needed for the HTTP check)', false );
}

echo "\n$pass passed, $fail failed\n";
