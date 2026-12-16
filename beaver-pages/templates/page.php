<?php
/** A page made in the editor: the site's header and footer; its sections are put in by Beaver_Pages_Page::render(). */

if (! defined('ABSPATH')) {
    exit;
}

$bp_main = '<main id="main" class="bp-page">' . (post_password_required() && ! Beaver_Pages_Editor::previewed() ? '<div style="max-width:640px;margin:0 auto;padding:120px 24px">' . get_the_password_form() . '</div>' : '') . '</main>';

// phpcs:disable WordPress.Security.EscapeOutput -- WordPress's own form, header and footer
if (! wp_is_block_theme()) {
    get_header();
    echo $bp_main;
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
