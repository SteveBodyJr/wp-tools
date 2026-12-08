<?php
// Beaver Press test: run from the command line only (see tests/README.md).
// The home page of a site at the domain root stays translated in the language sitemaps (3.2.2).
// The engine's is_sitemap_path() reads the current request when the address path is "/" or empty,
// so inside /wp-sitemap-languages-xx-1.xml the address "https://example.com/" came back untranslated.
// A subfolder install shows the same fault for the bare host address, which is what this test uses.
if ( PHP_SAPI !== 'cli' ) { exit; }
require __DIR__ . '/bootstrap.php'; // WordPress + settings put back however the test ends.
$pass = 0; $fail = 0;
function ok( $n, $c, $x = '' ) { global $pass, $fail; $c ? $pass++ : $fail++; echo ( $c ? 'PASS ' : 'FAIL ' ), $n, $x ? "  [$x]" : '', "\n"; }
$langs = BP_Sitemap::languages();
if ( ! $langs ) {
	echo "SKIP no translated language with a URL slug\n\n0 passed, 0 failed\n";
	exit;
}
$slug = (string) array_key_first( $langs );
$code = $langs[ $slug ];
$home = home_url( '/' );
$root = set_url_scheme( 'http://' . wp_parse_url( $home, PHP_URL_HOST ) . '/', wp_parse_url( $home, PHP_URL_SCHEME ) );
$ru   = $_SERVER['REQUEST_URI'] ?? null;
$in   = static function ( string $request, string $url ) use ( $code ): string {
	$_SERVER['REQUEST_URI'] = $request;
	wp_cache_flush(); // the engine caches each conversion per request
	return BP_Run::url_in( $url, $code );
};
$page_root    = $in( '/', $root );
$sitemap_root = $in( '/wp-sitemap-languages-' . $slug . '-1.xml', $root );
$page_home    = $in( '/', $home );
$sitemap_home = $in( '/wp-sitemap-languages-' . $slug . '-1.xml', $home );
$sitemap_page = $in( '/wp-sitemap-languages-' . $slug . '-1.xml', $home . 'about/' );
$page_page    = $in( '/', $home . 'about/' );
ok( 'root address converted outside a sitemap', $page_root !== $root, $page_root );
ok( 'root address converted the same inside a sitemap request', $sitemap_root === $page_root, $sitemap_root );
ok( 'home address converted the same inside a sitemap request', $sitemap_home === $page_home, $sitemap_home );
ok( 'home address carries the language slug', false !== strpos( $sitemap_home, '/' . $slug . '/' ), $sitemap_home );
ok( 'inner page unchanged by the fix', $sitemap_page === $page_page, $sitemap_page );
ok( 'request address restored', '/' === ( $_SERVER['REQUEST_URI'] ?? '' ) );
$_SERVER['REQUEST_URI'] = '/wp-sitemap-languages-' . $slug . '-1.xml';
BP_Run::url_in( $root, $code );
ok( 'request address restored after a root conversion', '/wp-sitemap-languages-' . $slug . '-1.xml' === ( $_SERVER['REQUEST_URI'] ?? '' ) );
if ( null === $ru ) { unset( $_SERVER['REQUEST_URI'] ); } else { $_SERVER['REQUEST_URI'] = $ru; }
echo "\n$pass passed, $fail failed\n";
