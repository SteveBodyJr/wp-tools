<?php
/**
 * Campaign statistics.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Daily counts per popup: impressions, closes, clicks and sign-ups.
 *
 * One row per popup per day, incremented in place, so the table stays tiny
 * however busy the site is. Nothing about the visitor is stored: no IP
 * address, no user agent, no identifier.
 *
 * @since 1.0.0
 */
class Safari_Popup_Analytics {

	/**
	 * Events the public event route accepts: event name => column.
	 */
	const EVENTS = array(
		'impression' => 'impressions',
		'close'      => 'closes',
		'click'      => 'clicks',
	);

	/**
	 * Every countable event. Sign-ups are counted by the server when one is
	 * stored, never from the browser.
	 */
	const COLUMNS = array(
		'impression' => 'impressions',
		'close'      => 'closes',
		'click'      => 'clicks',
		'signup'     => 'signups',
	);

	/**
	 * Table name.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'safari_popup_stats';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @since 1.0.0
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				popup_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				impressions int(10) unsigned NOT NULL DEFAULT 0,
				closes int(10) unsigned NOT NULL DEFAULT 0,
				clicks int(10) unsigned NOT NULL DEFAULT 0,
				signups int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (popup_id,day),
				KEY day (day)
			) {$charset};"
		);

		Safari_Popup_Signups::install();

		update_option( 'safari_popup_db_version', SAFARI_POPUP_DB_VERSION, true );
	}

	/**
	 * Adds one event to today's row.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $popup_id Popup ID.
	 * @param string $event    impression|close|click|signup.
	 * @return bool
	 */
	public static function record( $popup_id, $event ) {
		global $wpdb;

		if ( ! isset( self::COLUMNS[ $event ] ) ) {
			return false;
		}

		$column = self::COLUMNS[ $event ];
		$table  = self::table();

		// $table and $column are fixed strings from this class, not input.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (popup_id, day, {$column}) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE {$column} = {$column} + 1", $popup_id, wp_date( 'Y-m-d' ) ) );

		return false !== $done;
	}

	/**
	 * Totals per popup over a period.
	 *
	 * @since 1.0.0
	 *
	 * @param int $days Days back including today; 0 = all time.
	 * @return array<int, array{impressions:int, closes:int, clicks:int, signups:int}>
	 */
	public static function totals( $days = 30 ) {
		global $wpdb;

		$table = self::table();
		$since = self::since( $days );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT popup_id, SUM(impressions) AS impressions, SUM(closes) AS closes, SUM(clicks) AS clicks, SUM(signups) AS signups FROM {$table} WHERE day >= %s GROUP BY popup_id", $since ), ARRAY_A );

		$totals = array();

		foreach ( (array) $rows as $row ) {
			$totals[ (int) $row['popup_id'] ] = array(
				'impressions' => (int) $row['impressions'],
				'closes'      => (int) $row['closes'],
				'clicks'      => (int) $row['clicks'],
				'signups'     => (int) $row['signups'],
			);
		}

		return $totals;
	}

	/**
	 * Daily totals across all popups, or one popup, with empty days filled in.
	 *
	 * @since 1.0.0
	 *
	 * @param int $days     Days back including today (1 to 366).
	 * @param int $popup_id Popup ID or 0 for all.
	 * @return array<string, array{impressions:int, closes:int, clicks:int, signups:int}> Keyed by Y-m-d, oldest first.
	 */
	public static function daily( $days = 30, $popup_id = 0 ) {
		global $wpdb;

		$days  = max( 1, min( 366, (int) $days ) );
		$table = self::table();
		$since = self::since( $days );

		if ( $popup_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(impressions) AS impressions, SUM(closes) AS closes, SUM(clicks) AS clicks, SUM(signups) AS signups FROM {$table} WHERE day >= %s AND popup_id = %d GROUP BY day", $since, $popup_id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(impressions) AS impressions, SUM(closes) AS closes, SUM(clicks) AS clicks, SUM(signups) AS signups FROM {$table} WHERE day >= %s GROUP BY day", $since ), ARRAY_A );
		}

		$by_day = array();

		foreach ( (array) $rows as $row ) {
			$by_day[ $row['day'] ] = $row;
		}

		$series = array();
		$today  = new DateTimeImmutable( 'today', wp_timezone() );

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$key            = $today->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			$series[ $key ] = array(
				'impressions' => isset( $by_day[ $key ] ) ? (int) $by_day[ $key ]['impressions'] : 0,
				'closes'      => isset( $by_day[ $key ] ) ? (int) $by_day[ $key ]['closes'] : 0,
				'clicks'      => isset( $by_day[ $key ] ) ? (int) $by_day[ $key ]['clicks'] : 0,
				'signups'     => isset( $by_day[ $key ] ) ? (int) $by_day[ $key ]['signups'] : 0,
			);
		}

		return $series;
	}

	/**
	 * Deletes statistics for one popup, or all.
	 *
	 * @since 1.0.0
	 *
	 * @param int $popup_id Popup ID or 0 for all.
	 */
	public static function clear( $popup_id = 0 ) {
		global $wpdb;

		if ( $popup_id ) {
			$wpdb->delete( self::table(), array( 'popup_id' => (int) $popup_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * An empty totals row.
	 *
	 * @since 1.1.0
	 *
	 * @return array{impressions:int, closes:int, clicks:int, signups:int}
	 */
	public static function empty_row() {
		return array(
			'impressions' => 0,
			'closes'      => 0,
			'clicks'      => 0,
			'signups'     => 0,
		);
	}

	/**
	 * Click-through rate as a percentage with one decimal.
	 *
	 * @since 1.0.0
	 *
	 * @param int $clicks      Clicks.
	 * @param int $impressions Impressions.
	 * @return string
	 */
	public static function ctr( $clicks, $impressions ) {
		return $impressions ? number_format_i18n( 100 * $clicks / $impressions, 1 ) . '%' : '–';
	}

	/**
	 * First day (Y-m-d, site timezone) of a period.
	 *
	 * @since 1.0.0
	 *
	 * @param int $days Days back including today; 0 = all time.
	 * @return string
	 */
	private static function since( $days ) {
		if ( ! $days ) {
			return '1970-01-01';
		}

		return ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . ( (int) $days - 1 ) . ' days' )->format( 'Y-m-d' );
	}
}
