<?php
/**
 * Plugin Name: Beaver Pages
 * Plugin URI: https://github.com/SteveBodyJr/wp-tools/tree/main/beaver-pages
 * Description: A light visual page editor for hand-coded sites. Click the words or photos of any page to change them, move or hide its sections, add new ones in the site's own look, make new pages. Pages without changes cost visitors nothing.
 * Version: 0.4.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: Digital Beaver
 * Author URI: https://digitalbeavertz.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: beaver-pages
 *
 * How it works: README.md. In short, the plugin works on the finished page, not on the theme:
 *   includes/class-html.php    finds sections, texts, links and photos in the printed <main>
 *   includes/class-page.php    puts the owner's changes on it; tells the editor where every word lives
 *   includes/class-engine.php  the child themes' own page fields, when a site has them
 *   includes/class-blocks.php  the sections that can be added; class-look.php: the site's fonts and colours for them;
 *                              class-css.php: their styles, only what a page uses
 *   includes/class-ask.php     the enquiry form; class-saved.php: sections to use again and to carry to another site;
 *                              class-head.php: title and description for Google
 *   includes/class-store.php   drafts, publish, restore, new pages; class-rest.php, class-editor.php: the editor
 */

if (! defined('ABSPATH')) {
    exit;
}

/** The name people see: "Edit with ..." in the lists, the top bar and the Edit screen. */
define('BEAVER_PAGES_NAME', 'Beaver Pages');
define('BEAVER_PAGES_DIR', __DIR__);
define('BEAVER_PAGES_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Beaver_Pages_')) {
        $file = __DIR__ . '/includes/class-' . strtolower(substr($class, 13)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

/* ---- The site ---- */

/** Pages made in the editor use the plugin's own template: the site's header and footer, sections between. */
add_filter('theme_page_templates', static fn(array $t): array => $t + [Beaver_Pages_Page::TEMPLATE => BEAVER_PAGES_NAME . ' (sections)']);

add_filter('template_include', static function ($template) {
    $id = Beaver_Pages_Page::current();
    if (! $id) {
        return $template;
    }
    if (get_post_meta($id, '_wp_page_template', true) === Beaver_Pages_Page::TEMPLATE) {
        $template = BEAVER_PAGES_DIR . '/templates/page.php';
    }
    if (Beaver_Pages_Editor::previewed() !== $id && ! metadata_exists('post', $id, Beaver_Pages_Page::META)) {
        return $template; // nothing changed here: the page is printed as always
    }
    $GLOBALS['beaver_pages_template'] = $template;
    return BEAVER_PAGES_DIR . '/templates/wrap.php';
}, PHP_INT_MAX);

add_action('wp_head', static function (): void {
    $id = Beaver_Pages_Page::current();
    if (! $id || (Beaver_Pages_Editor::previewed() !== $id && ! Beaver_Pages_Page::saved($id)['blocks'])) {
        return;
    }
    if (empty($_GET['beaver_pages']) || ! empty($_GET['view'])) {
        echo Beaver_Pages_Css::SPOT . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed comment
        return;
    }
    $file = BEAVER_PAGES_DIR . '/assets/sections.css';
    echo '<link rel="stylesheet" href="' . esc_url(BEAVER_PAGES_URL . 'assets/sections.css?v=' . filemtime($file)) . '"><style id="bpx-look">' . Beaver_Pages_Look::css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- cleaned in class-look.php
}, 998);

/** Enquiry forms in added sections (class-ask.php). */
add_action('admin_post_beaver_pages_ask', static fn() => Beaver_Pages_Ask::receive());
add_action('admin_post_nopriv_beaver_pages_ask', static fn() => Beaver_Pages_Ask::receive());

/* ---- The people who edit ---- */
add_action('init', static function (): void {
    if (is_user_logged_in() && current_user_can('edit_pages')) {
        Beaver_Pages_Rest::init();
        Beaver_Pages_Editor::init();
    }
}, 1);
