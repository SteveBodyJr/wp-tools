<?php
/** A page made in the editor: the site's header and footer; its sections are put in by Beaver_Pages_Page::render(). */

if (! defined('ABSPATH')) {
    exit;
}

$bp_in = (post_password_required() && ! Beaver_Pages_Editor::previewed() ? '<div style="max-width:640px;margin:0 auto;padding:120px 24px">' . get_the_password_form() . '</div>' : '');
$bp_main = '<main id="main" class="bp-page">' . $bp_in . '</main>';

// phpcs:disable WordPress.Security.EscapeOutput -- WordPress's own form, header and footer
if (! wp_is_block_theme()) {
    ob_start();
    get_header();
    $bp_top = (string) ob_get_clean();
    echo $bp_top;
    // Many themes open their <main> in header.php: one page has only one.
    echo strripos($bp_top, '<main') > strripos($bp_top, '</main') ? '<div class="bp-page">' . $bp_in . '</div>' : $bp_main;
    get_footer();
    return;
}

// A block theme has no header.php: its header and footer are blocks, made first so that their styles are in the head.
$bp_part = static fn(string $s): string => do_blocks('<!-- wp:template-part {"slug":"' . $s . '","tagName":"' . $s . '"} /-->');
$bp_page = '<div class="wp-site-blocks">' . $bp_part('header') . $bp_main . $bp_part('footer') . '</div>';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php echo $bp_page; ?>
<?php wp_footer(); ?>
</body>
</html>
