<?php
/**
 * Plugin deleted in wp-admin: drafts, undo copies and the measured look go. What was published stays in the database
 * (meta _beaver_pages), so installing the plugin again brings the pages back exactly as they were.
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_post_meta_by_key('_beaver_pages_draft');
delete_post_meta_by_key('_beaver_pages_history');
delete_option('beaver_pages_look');
