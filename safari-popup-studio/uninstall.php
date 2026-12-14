<?php
/**
 * Removes everything this plugin created: popups, settings, the statistics
 * table and the sign-ups table.
 *
 * Kept when "Keep popups and statistics if the plugin is deleted" is ticked
 * under Settings, or when SAFARI_POPUP_KEEP_DATA_ON_UNINSTALL is defined as
 * true in wp-config.php.
 *
 * @package SafariPopupStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( defined( 'SAFARI_POPUP_KEEP_DATA_ON_UNINSTALL' ) && SAFARI_POPUP_KEEP_DATA_ON_UNINSTALL ) {
	return;
}

/**
 * Clears this plugin's data from the current site.
 *
 * @since 1.0.0
 */
function safari_popup_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'safari_popup_settings' );

	if ( is_array( $settings ) && ! empty( $settings['keep_data'] ) ) {
		return;
	}

	$ids = get_posts(
		array(
			'post_type'        => 'safari_popup',
			'post_status'      => 'any',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);

	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}

	wp_unschedule_hook( 'safari_popup_schedule_purge' );
	delete_option( 'safari_popup_settings' );
	delete_option( 'safari_popup_db_version' );
	delete_option( 'safari_popup_demo_created' );

	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'safari_popup_stats' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'safari_popup_signups' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $safari_popup_site_id ) {
		switch_to_blog( (int) $safari_popup_site_id );
		safari_popup_uninstall_site();
		restore_current_blog();
	}
} else {
	safari_popup_uninstall_site();
}
