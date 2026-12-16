<?php
/** Prints the theme's own template, then puts the page's changes on the finished HTML. */

if (! defined('ABSPATH')) {
    exit;
}

ob_start();
include $GLOBALS['beaver_pages_template']; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile -- WordPress chose it
echo Beaver_Pages_Editor::finish((string) ob_get_clean()); // phpcs:ignore WordPress.Security.EscapeOutput -- the finished page
