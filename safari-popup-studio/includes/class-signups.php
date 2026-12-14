<?php
/**
 * Email sign-ups collected by popup forms.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores sign-ups in `{prefix}safari_popup_signups`.
 *
 * Each row keeps the consent wording the visitor agreed to, so the site can
 * show what was accepted and when. Rows are personal data: they are reachable
 * through WordPress's own export and erase tools (Tools → Export/Erase
 * Personal Data), and other plugins can pass them on through the
 * `safari_popup_signup` action.
 *
 * @since 1.1.0
 */
class Safari_Popup_Signups {

	/**
	 * Registers hooks.
	 *
	 * @since 1.1.0
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
	}

	/**
	 * Suggests wording for the site's privacy policy (Settings → Privacy).
	 *
	 * @since 1.1.0
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Use this if any popup on the site has an email sign-up form.', 'safari-popup-studio' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When you sign up in one of our popups we keep your email address, your first name if you give it, the wording you agreed to, the page and language you signed up from, and the date. We use them only to send you what you signed up for. You can ask us to see or delete them at any time.', 'safari-popup-studio' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Our popups remember in your browser when you last saw or closed them, so they do not keep reappearing. This stays on your device. Our popup statistics are counts only and contain nothing about you.', 'safari-popup-studio' ) . '</p>';

		wp_add_privacy_policy_content( __( 'Safari Popup Studio', 'safari-popup-studio' ), wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Table name.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'safari_popup_signups';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @since 1.1.0
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				popup_id bigint(20) unsigned NOT NULL,
				email varchar(190) NOT NULL,
				name varchar(100) NOT NULL DEFAULT '',
				consent text NOT NULL,
				lang varchar(20) NOT NULL DEFAULT '',
				page varchar(255) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY popup_email (popup_id,email),
				KEY email (email),
				KEY created (created)
			) {$charset};"
		);
	}

	/**
	 * Stores a sign-up. A second sign-up with the same address for the same
	 * popup is ignored.
	 *
	 * @since 1.1.0
	 *
	 * @param array $entry popup_id, email, name, consent, lang, page.
	 * @return string added|exists|error
	 */
	public static function add( array $entry ) {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
		$done = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (popup_id, email, name, consent, lang, page, created) VALUES (%d, %s, %s, %s, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$entry['popup_id'],
				$entry['email'],
				$entry['name'],
				$entry['consent'],
				$entry['lang'],
				$entry['page'],
				current_time( 'mysql', true )
			)
		);

		if ( false === $done ) {
			return 'error';
		}

		return $done ? 'added' : 'exists';
	}

	/**
	 * A page of sign-ups, newest first.
	 *
	 * @since 1.1.0
	 *
	 * @param int $popup_id Popup ID or 0 for all.
	 * @param int $page     Page number from 1.
	 * @param int $per_page Rows per page; 0 = all.
	 * @return array{rows:array[], total:int}
	 */
	public static function query( $popup_id = 0, $page = 1, $per_page = 50 ) {
		global $wpdb;

		$table = self::table();
		$where = $popup_id ? $wpdb->prepare( 'WHERE popup_id = %d', $popup_id ) : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- fixed table name, prepared WHERE.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
		$limit = $per_page ? $wpdb->prepare( 'LIMIT %d OFFSET %d', $per_page, max( 0, ( $page - 1 ) * $per_page ) ) : '';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY created DESC, id DESC {$limit}", ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Number of sign-ups per popup.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, int>
	 */
	public static function counts() {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
		$rows = $wpdb->get_results( "SELECT popup_id, COUNT(*) AS n FROM {$table} GROUP BY popup_id", ARRAY_A );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['popup_id'] ] = (int) $row['n'];
		}

		return $out;
	}

	/**
	 * Deletes one sign-up.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes every sign-up of one popup, or all of them.
	 *
	 * @since 1.1.0
	 *
	 * @param int $popup_id Popup ID or 0 for all.
	 */
	public static function delete_all( $popup_id = 0 ) {
		global $wpdb;

		if ( $popup_id ) {
			$wpdb->delete( self::table(), array( 'popup_id' => (int) $popup_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * A value made safe for a spreadsheet cell: text that starts with a
	 * formula character is prefixed so it is shown, not run.
	 *
	 * @since 1.1.0
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;

		return '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ? "'" . $value : $value;
	}

	/**
	 * Adds the exporter to Tools → Export Personal Data.
	 *
	 * @since 1.1.0
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['safari-popup-studio'] = array(
			'exporter_friendly_name' => __( 'Safari Popup Studio sign-ups', 'safari-popup-studio' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser to Tools → Erase Personal Data.
	 *
	 * @since 1.1.0
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['safari-popup-studio'] = array(
			'eraser_friendly_name' => __( 'Safari Popup Studio sign-ups', 'safari-popup-studio' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);

		return $erasers;
	}

	/**
	 * Personal data exporter.
	 *
	 * @since 1.1.0
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function export_personal_data( $email ) {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s", $email ), ARRAY_A );
		$items = array();

		foreach ( (array) $rows as $row ) {
			$popup   = Safari_Popup_Manager::get( (int) $row['popup_id'] );
			$items[] = array(
				'group_id'    => 'safari-popup-studio',
				'group_label' => __( 'Popup sign-ups', 'safari-popup-studio' ),
				'item_id'     => 'safari-popup-signup-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Email', 'safari-popup-studio' ),
						'value' => $row['email'],
					),
					array(
						'name'  => __( 'Name', 'safari-popup-studio' ),
						'value' => $row['name'],
					),
					array(
						'name'  => __( 'Campaign', 'safari-popup-studio' ),
						'value' => $popup ? $popup['name'] : '#' . (int) $row['popup_id'],
					),
					array(
						'name'  => __( 'Agreed to', 'safari-popup-studio' ),
						'value' => $row['consent'],
					),
					array(
						'name'  => __( 'Language', 'safari-popup-studio' ),
						'value' => $row['lang'],
					),
					array(
						'name'  => __( 'Page', 'safari-popup-studio' ),
						'value' => $row['page'],
					),
					array(
						'name'  => __( 'Signed up (UTC)', 'safari-popup-studio' ),
						'value' => $row['created'],
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Personal data eraser.
	 *
	 * @since 1.1.0
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function erase_personal_data( $email ) {
		global $wpdb;

		$removed = (int) $wpdb->delete( self::table(), array( 'email' => $email ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
