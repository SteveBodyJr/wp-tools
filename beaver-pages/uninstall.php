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
delete_post_meta_by_key('_beaver_pages_text');
delete_option('beaver_pages_look');
delete_option('beaver_pages_ai');
delete_option('beaver_pages_ai_used');
delete_option('beaver_pages_unsent');
wp_unschedule_hook('beaver_pages_mail_again');
global $wpdb;
foreach ((array) $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'beaver\\_pages\\_history\\_%'") as $name) {
    delete_option($name);
}
