<?php
/**
 * Admin screens and actions.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Safari Popup Studio menu: Popups, Add New, Analytics, Sign-ups, Settings.
 *
 * Every change goes through admin-post.php with a nonce and a capability
 * check, then redirects back with a notice.
 *
 * @since 1.0.0
 */
class Safari_Popup_Admin {

	/**
	 * Menu slugs.
	 */
	const SLUG          = 'safari-popup-studio';
	const SLUG_EDIT     = 'safari-popup-studio-edit';
	const SLUG_STATS    = 'safari-popup-studio-analytics';
	const SLUG_SIGNUPS  = 'safari-popup-studio-signups';
	const SLUG_SETTINGS = 'safari-popup-studio-settings';

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . SAFARI_POPUP_BASENAME, array( __CLASS__, 'action_links' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );

		foreach ( array( 'save', 'toggle', 'duplicate', 'delete', 'clear_stats', 'settings', 'export', 'delete_signup', 'clear_signups' ) as $action ) {
			add_action( 'admin_post_safari_popup_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Adds the menu.
	 *
	 * @since 1.0.0
	 */
	public static function menu() {
		$cap  = Safari_Popup_Manager::capability();
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M3 3h14a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm1 2v7.6l3.6-3.4 3 2.8 2-1.8L16 12V5H4zm9.5 1.2a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI.

		add_menu_page( __( 'Safari Popup Studio', 'safari-popup-studio' ), __( 'Safari Popup Studio', 'safari-popup-studio' ), $cap, self::SLUG, array( __CLASS__, 'page_manager' ), $icon, 58 );
		add_submenu_page( self::SLUG, __( 'Popups', 'safari-popup-studio' ), __( 'Popups', 'safari-popup-studio' ), $cap, self::SLUG, array( __CLASS__, 'page_manager' ) );
		add_submenu_page( self::SLUG, __( 'Add new popup', 'safari-popup-studio' ), __( 'Add New', 'safari-popup-studio' ), $cap, self::SLUG_EDIT, array( __CLASS__, 'page_editor' ) );
		add_submenu_page( self::SLUG, __( 'Popup analytics', 'safari-popup-studio' ), __( 'Analytics', 'safari-popup-studio' ), $cap, self::SLUG_STATS, array( __CLASS__, 'page_analytics' ) );
		add_submenu_page( self::SLUG, __( 'Email sign-ups', 'safari-popup-studio' ), __( 'Sign-ups', 'safari-popup-studio' ), $cap, self::SLUG_SIGNUPS, array( __CLASS__, 'page_signups' ) );
		add_submenu_page( self::SLUG, __( 'Popup settings', 'safari-popup-studio' ), __( 'Settings', 'safari-popup-studio' ), $cap, self::SLUG_SETTINGS, array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Highlights Popups, not Add New, while an existing popup is being edited.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- menu highlight only.
		if ( isset( $_GET['page'], $_GET['id'] ) && self::SLUG_EDIT === $_GET['page'] && absint( $_GET['id'] ) ) {
			return self::SLUG;
		}

		return $submenu_file;
	}

	/**
	 * Adds a Popups link on the Plugins screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Popups', 'safari-popup-studio' ) . '</a>' );

		return $links;
	}

	/**
	 * Loads assets on this plugin's screens only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook Screen hook suffix.
	 */
	public static function assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';

		if ( 0 !== strpos( $page, self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'safari-popup-admin', SAFARI_POPUP_URL . 'admin/css/admin.css', array(), SAFARI_POPUP_VERSION );
		wp_enqueue_script( 'safari-popup-admin', SAFARI_POPUP_URL . 'admin/js/admin.js', array(), SAFARI_POPUP_VERSION, true );

		$library = array();

		foreach ( array_keys( Safari_Popup_Images::library() ) as $key ) {
			$library[ $key ] = Safari_Popup_Images::get( $key );
		}

		$widths = array(
			'cinematic'   => 880,
			'fullbleed'   => 900,
			'split'       => 920,
			'offer'       => 560,
			'destination' => 720,
			'minimal'     => 440,
			'photo'       => 540,
		);

		$presets = array();

		foreach ( self::color_presets() as $key => $preset ) {
			$presets[ $key ] = $preset['colors'];
		}

		wp_localize_script(
			'safari-popup-admin',
			'SafariPopupAdmin',
			array(
				'library' => $library,
				'widths'  => $widths,
				'presets' => $presets,
				'formDefaults' => array(
					'form_email_label' => __( 'Email address', 'safari-popup-studio' ),
					'form_placeholder' => __( 'Your email address', 'safari-popup-studio' ),
					'form_button'      => __( 'Sign up', 'safari-popup-studio' ),
					'form_consent'     => __( 'Yes, send me news and offers by email. I can unsubscribe at any time.', 'safari-popup-studio' ),
				),
				'i18n'    => array(
					'chooseImage'   => __( 'Choose a photo', 'safari-popup-studio' ),
					'useImage'      => __( 'Use this photo', 'safari-popup-studio' ),
					'confirmDelete' => __( 'Delete this popup and its statistics? This cannot be undone.', 'safari-popup-studio' ),
					'confirmClear'  => __( 'Delete these statistics? This cannot be undone.', 'safari-popup-studio' ),
					'confirmSignups' => __( 'Delete these sign-ups? This cannot be undone. Download them first if you need them.', 'safari-popup-studio' ),
					'confirmSignup' => __( 'Delete this sign-up?', 'safari-popup-studio' ),
					'copied'        => __( 'Copied', 'safari-popup-studio' ),
					'unsaved'       => __( 'You have unsaved changes.', 'safari-popup-studio' ),
					'lowText'       => __( 'Text on background', 'safari-popup-studio' ),
					'lowButton'     => __( 'Button text on button', 'safari-popup-studio' ),
					'lowLabel'      => __( 'Small label on background', 'safari-popup-studio' ),
					'and'           => __( ' and ', 'safari-popup-studio' ),
					'lowContrast'   => __( 'contrast is below 4.5:1, which some visitors will find hard to read.', 'safari-popup-studio' ),
				),
			)
		);

		if ( self::SLUG_EDIT === $page ) {
			Safari_Popup_Frontend::register_assets();
			wp_enqueue_style( 'safari-popup-studio' );
			wp_enqueue_media();
		}
	}

	/**
	 * Admin URL of one of the screens.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $slug = self::SLUG, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Nonce-protected admin-post URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action Action without prefix.
	 * @param int    $id     Popup ID.
	 * @return string
	 */
	public static function action_url( $action, $id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'safari_popup_' . $action, 'id' => (int) $id ), admin_url( 'admin-post.php' ) ), 'safari_popup_' . $action . '_' . (int) $id );
	}

	/**
	 * Front-end preview URL for a saved popup.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Popup ID.
	 * @return string
	 */
	public static function preview_url( $id ) {
		return add_query_arg(
			array(
				'sps_preview' => (int) $id,
				'_wpnonce'    => wp_create_nonce( 'safari_popup_preview_' . (int) $id ),
			),
			home_url( '/' )
		);
	}

	/* ---------- Screens ---------- */

	/**
	 * Popup manager.
	 *
	 * @since 1.0.0
	 */
	public static function page_manager() {
		self::guard();
		$popups = Safari_Popup_Manager::all();
		$totals = Safari_Popup_Analytics::totals( 30 );
		include SAFARI_POPUP_PATH . 'admin/views/manager.php';
	}

	/**
	 * Popup editor.
	 *
	 * @since 1.0.0
	 */
	public static function page_editor() {
		self::guard();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only ID.
		$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$popup = $id ? Safari_Popup_Manager::get( $id ) : null;

		if ( $id && ! $popup ) {
			wp_die( esc_html__( 'That popup no longer exists.', 'safari-popup-studio' ) );
		}

		if ( ! $popup ) {
			$popup = array_merge(
				Safari_Popup_Manager::defaults(),
				array(
					'id'          => 0,
					'name'        => '',
					'active'      => false,
					'eyebrow'     => __( 'Discover Tanzania', 'safari-popup-studio' ),
					'headline'    => __( 'Your next safari starts here.', 'safari-popup-studio' ),
					'description' => __( 'Tell visitors in a sentence or two why this is worth a look.', 'safari-popup-studio' ),
					'cta_label'   => __( 'Explore', 'safari-popup-studio' ),
				)
			);
		}

		$preview_popup = $popup;
		$templates     = Safari_Popup_Manager::templates();
		$languages     = Safari_Popup_Rules::available_languages();
		include SAFARI_POPUP_PATH . 'admin/views/editor.php';
	}

	/**
	 * Analytics.
	 *
	 * @since 1.0.0
	 */
	public static function page_analytics() {
		self::guard();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$days   = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$days   = in_array( $days, array( 7, 30, 90, 365, 0 ), true ) ? $days : 30;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$only   = isset( $_GET['popup'] ) ? absint( $_GET['popup'] ) : 0;
		$popups = Safari_Popup_Manager::all();
		$totals = Safari_Popup_Analytics::totals( $days );
		$series = Safari_Popup_Analytics::daily( $days ? $days : 90, $only );
		include SAFARI_POPUP_PATH . 'admin/views/analytics.php';
	}

	/**
	 * Email sign-ups.
	 *
	 * @since 1.1.0
	 */
	public static function page_signups() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$only  = isset( $_GET['popup'] ) ? absint( $_GET['popup'] ) : 0;
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per_page = 50;
		$result   = Safari_Popup_Signups::query( $only, $paged, $per_page );
		$counts   = Safari_Popup_Signups::counts();
		$popups   = Safari_Popup_Manager::all();
		include SAFARI_POPUP_PATH . 'admin/views/signups.php';
	}

	/**
	 * Settings.
	 *
	 * @since 1.0.0
	 */
	public static function page_settings() {
		self::guard();
		$settings = Safari_Popup_Manager::global_settings();
		include SAFARI_POPUP_PATH . 'admin/views/settings.php';
	}

	/**
	 * Prints the notice named in the URL.
	 *
	 * @since 1.0.0
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$key      = isset( $_GET['sps_notice'] ) ? sanitize_key( $_GET['sps_notice'] ) : '';
		$messages = array(
			'saved'       => __( 'Popup saved.', 'safari-popup-studio' ),
			'activated'   => __( 'Popup switched on.', 'safari-popup-studio' ),
			'deactivated' => __( 'Popup switched off.', 'safari-popup-studio' ),
			'duplicated'  => __( 'Copy created. It is switched off until you turn it on.', 'safari-popup-studio' ),
			'deleted'     => __( 'Popup deleted.', 'safari-popup-studio' ),
			'cleared'     => __( 'Statistics deleted.', 'safari-popup-studio' ),
			'settings'    => __( 'Settings saved.', 'safari-popup-studio' ),
			'signup_gone' => __( 'Sign-up deleted.', 'safari-popup-studio' ),
			'signups_gone' => __( 'Sign-ups deleted.', 'safari-popup-studio' ),
			'error'       => __( 'Something went wrong. Nothing was changed.', 'safari-popup-studio' ),
		);

		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $key ? 'error' : 'success', esc_html( $messages[ $key ] ) );
		}
	}

	/* ---------- Actions ---------- */

	/**
	 * Saves the editor form.
	 *
	 * @since 1.0.0
	 */
	public static function handle_save() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		self::verify( 'safari_popup_save_' . $id, '_sps_nonce' );

		if ( $id && ! Safari_Popup_Manager::get( $id ) ) {
			self::back( self::url(), 'error' );
		}

		$input    = isset( $_POST['sps'] ) && is_array( $_POST['sps'] ) ? wp_unslash( $_POST['sps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in Safari_Popup_Manager::sanitize().
		$name     = isset( $_POST['sps_name'] ) ? sanitize_text_field( wp_unslash( $_POST['sps_name'] ) ) : '';
		$active   = ! empty( $_POST['sps_active'] );
		$settings = Safari_Popup_Manager::sanitize( $input );
		$saved    = Safari_Popup_Manager::save( $id, $name, $active, $settings );

		if ( is_wp_error( $saved ) ) {
			self::back( self::url(), 'error' );
		}

		$tab = isset( $_POST['sps_tab'] ) ? sanitize_key( wp_unslash( $_POST['sps_tab'] ) ) : '';

		self::back( self::url( self::SLUG_EDIT, array( 'id' => $saved, 'tab' => $tab ) ), 'saved' );
	}

	/**
	 * Switches a popup on or off.
	 *
	 * @since 1.0.0
	 */
	public static function handle_toggle() {
		$id = self::request_id();
		self::verify( 'safari_popup_toggle_' . $id );
		$popup = Safari_Popup_Manager::get( $id );

		if ( ! $popup ) {
			self::back( self::url(), 'error' );
		}

		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $popup['active'] ? 'draft' : 'publish',
			)
		);

		self::back( self::url(), $popup['active'] ? 'deactivated' : 'activated' );
	}

	/**
	 * Duplicates a popup.
	 *
	 * @since 1.0.0
	 */
	public static function handle_duplicate() {
		$id = self::request_id();
		self::verify( 'safari_popup_duplicate_' . $id );
		$copy = Safari_Popup_Manager::duplicate( $id );
		self::back( self::url(), is_wp_error( $copy ) ? 'error' : 'duplicated' );
	}

	/**
	 * Deletes a popup.
	 *
	 * @since 1.0.0
	 */
	public static function handle_delete() {
		$id = self::request_id();
		self::verify( 'safari_popup_delete_' . $id );
		self::back( self::url(), Safari_Popup_Manager::delete( $id ) ? 'deleted' : 'error' );
	}

	/**
	 * Clears statistics.
	 *
	 * @since 1.0.0
	 */
	public static function handle_clear_stats() {
		self::verify( 'safari_popup_clear_stats', '_sps_nonce' );
		$id = isset( $_POST['popup'] ) ? absint( $_POST['popup'] ) : 0;
		Safari_Popup_Analytics::clear( $id );
		self::back( self::url( self::SLUG_STATS ), 'cleared' );
	}

	/**
	 * Saves the site-wide settings.
	 *
	 * @since 1.0.0
	 */
	public static function handle_settings() {
		self::verify( 'safari_popup_settings', '_sps_nonce' );

		$storage  = isset( $_POST['storage'] ) ? sanitize_key( wp_unslash( $_POST['storage'] ) ) : 'local';
		$guard    = isset( $_POST['guard'] ) ? absint( $_POST['guard'] ) : 10;
		$selector = isset( $_POST['consent_selector'] ) ? Safari_Popup_Manager::clean_selector( sanitize_textarea_field( wp_unslash( $_POST['consent_selector'] ) ), 1000 ) : '';

		update_option(
			'safari_popup_settings',
			array(
				'enabled'          => empty( $_POST['enabled'] ) ? 0 : 1,
				'storage'          => in_array( $storage, array( 'local', 'cookie' ), true ) ? $storage : 'local',
				'guard'            => min( 1440, $guard ),
				'keep_data'        => empty( $_POST['keep_data'] ) ? 0 : 1,
				'consent_wait'     => empty( $_POST['consent_wait'] ) ? 0 : 1,
				'consent_selector' => '' !== $selector ? $selector : Safari_Popup_Manager::DEFAULT_CONSENT_SELECTOR,
			),
			false
		);

		self::back( self::url( self::SLUG_SETTINGS ), 'settings' );
	}

	/**
	 * Downloads sign-ups as a CSV file.
	 *
	 * @since 1.1.0
	 */
	public static function handle_export() {
		self::verify( 'safari_popup_export' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
		$only   = isset( $_GET['popup'] ) ? absint( $_GET['popup'] ) : 0;
		$rows   = Safari_Popup_Signups::query( $only, 1, 0 )['rows'];
		$names  = array();
		$lists  = array();

		foreach ( Safari_Popup_Manager::all() as $popup ) {
			$names[ $popup['id'] ] = $popup['name'];
			$lists[ $popup['id'] ] = $popup['form_list'];
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="popup-signups-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 marker so spreadsheets read accents.
		fputcsv( $out, array( 'email', 'first_name', 'campaign', 'list', 'language', 'page', 'agreed_to', 'signed_up_utc' ), ',', '"', '' );

		foreach ( $rows as $row ) {
			$id = (int) $row['popup_id'];
			fputcsv(
				$out,
				array_map(
					array( 'Safari_Popup_Signups', 'csv_cell' ),
					array(
						$row['email'],
						$row['name'],
						isset( $names[ $id ] ) ? $names[ $id ] : '#' . $id,
						isset( $lists[ $id ] ) ? $lists[ $id ] : '',
						$row['lang'],
						$row['page'],
						$row['consent'],
						$row['created'],
					)
				),
				',',
				'"',
				''
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Deletes one sign-up.
	 *
	 * @since 1.1.0
	 */
	public static function handle_delete_signup() {
		$id = self::request_id();
		self::verify( 'safari_popup_delete_signup_' . $id );
		self::back( self::url( self::SLUG_SIGNUPS ), Safari_Popup_Signups::delete( $id ) ? 'signup_gone' : 'error' );
	}

	/**
	 * Deletes the sign-ups of one popup, or all.
	 *
	 * @since 1.1.0
	 */
	public static function handle_clear_signups() {
		self::verify( 'safari_popup_clear_signups', '_sps_nonce' );
		$id = isset( $_POST['popup'] ) ? absint( $_POST['popup'] ) : 0;
		Safari_Popup_Signups::delete_all( $id );
		self::back( self::url( self::SLUG_SIGNUPS ), 'signups_gone' );
	}

	/* ---------- Helpers ---------- */

	/**
	 * Stops a screen for users without the capability.
	 *
	 * @since 1.0.0
	 */
	private static function guard() {
		if ( ! current_user_can( Safari_Popup_Manager::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage popups.', 'safari-popup-studio' ), 403 );
		}
	}

	/**
	 * Checks capability and nonce for an action.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Request field holding the nonce.
	 */
	private static function verify( $action, $field = '_wpnonce' ) {
		self::guard();
		check_admin_referer( $action, $field );
	}

	/**
	 * The popup ID from the query string.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private static function request_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified by the caller.
		return isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	}

	/**
	 * Redirects with a notice and stops.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url    Destination.
	 * @param string $notice Notice key.
	 */
	private static function back( $url, $notice ) {
		if ( ! in_array( $notice, array( 'error', 'cleared', 'signup_gone', 'signups_gone' ), true ) ) {
			Safari_Popup_Manager::purge_page_caches();
		}

		wp_safe_redirect( add_query_arg( 'sps_notice', $notice, $url ) );
		exit;
	}

	/**
	 * One-line summary of where a popup shows.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return string
	 */
	public static function where_summary( array $popup ) {
		if ( 'all' === $popup['scope'] ) {
			$text = __( 'Whole site', 'safari-popup-studio' );
		} elseif ( 'home' === $popup['scope'] ) {
			$text = __( 'Homepage', 'safari-popup-studio' );
		} else {
			$count = count( $popup['include_pages'] ) + count( $popup['include_posts'] ) + count( $popup['include_cats'] );
			/* translators: %d: number of pages, posts and categories. */
			$text = sprintf( _n( '%d chosen item', '%d chosen items', $count, 'safari-popup-studio' ), $count );
		}

		$excluded = count( $popup['exclude_pages'] ) + count( $popup['exclude_posts'] );

		if ( $excluded ) {
			/* translators: %d: number of excluded pages and posts. */
			$text .= ', ' . sprintf( _n( '%d excluded', '%d excluded', $excluded, 'safari-popup-studio' ), $excluded );
		}

		return $text;
	}

	/**
	 * One-line summary of a popup's trigger.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return string
	 */
	public static function trigger_summary( array $popup ) {
		switch ( $popup['trigger'] ) {
			case 'immediate':
				return __( 'On page load', 'safari-popup-studio' );
			case 'delay':
				/* translators: %d: seconds. */
				return sprintf( _n( 'After %d second', 'After %d seconds', $popup['delay'], 'safari-popup-studio' ), $popup['delay'] );
			case 'scroll':
				/* translators: %d: percentage of the page. */
				return sprintf( __( 'After %d%% scrolled', 'safari-popup-studio' ), $popup['scroll'] );
			case 'element':
				return __( 'When an element comes into view', 'safari-popup-studio' );
			case 'exit':
				return $popup['exit_mobile'] ? __( 'Exit intent (all devices)', 'safari-popup-studio' ) : __( 'Exit intent (computers)', 'safari-popup-studio' );
			case 'idle':
				/* translators: %d: seconds. */
				return sprintf( _n( 'After %d second idle', 'After %d seconds idle', $popup['idle'], 'safari-popup-studio' ), $popup['idle'] );
			case 'return':
				return __( 'When the visitor returns to the tab', 'safari-popup-studio' );
			case 'pages':
				/* translators: %d: page number. */
				return sprintf( __( 'On page %d of a visit', 'safari-popup-studio' ), $popup['pages'] );
			case 'site_time':
				/* translators: %d: seconds. */
				return sprintf( _n( 'After %d second on the site', 'After %d seconds on the site', $popup['site_seconds'], 'safari-popup-studio' ), $popup['site_seconds'] );
			default:
				return __( 'On click', 'safari-popup-studio' );
		}
	}

	/**
	 * One-click colour sets for the editor. Every set keeps text, button and
	 * label contrast at 4.5:1 or better.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, array{name:string, colors:array<string,string>}>
	 */
	public static function color_presets() {
		$set = static function ( $name, $bg, $text, $accent, $on_accent, $label, $overlay ) {
			return array(
				'name'   => $name,
				'colors' => array(
					'bg_color'          => $bg,
					'text_color'        => $text,
					'accent_color'      => $accent,
					'button_text_color' => $on_accent,
					'label_color'       => $label,
					'overlay_color'     => $overlay,
				),
			);
		};

		return array(
			'ivory'  => $set( __( 'Ivory & forest', 'safari-popup-studio' ), '#fbf8f1', '#2b2a26', '#2f4a34', '#ffffff', '#82652e', '#1d1f1a' ),
			'sand'   => $set( __( 'Sand & terracotta', 'safari-popup-studio' ), '#f4ece0', '#33261d', '#9a4a2c', '#ffffff', '#7d5a33', '#2a1f17' ),
			'bush'   => $set( __( 'Bush & cream', 'safari-popup-studio' ), '#f1ede2', '#2e3227', '#4f5e32', '#ffffff', '#6c6436', '#1f2417' ),
			'maroon' => $set( __( 'Maroon & beige', 'safari-popup-studio' ), '#f3ece2', '#2d2222', '#6e1f2a', '#ffffff', '#7a5434', '#24191a' ),
			'night'  => $set( __( 'Night & gold', 'safari-popup-studio' ), '#1d201c', '#f3eee3', '#c9a45c', '#1d201c', '#d8bd85', '#0d0f0c' ),
			'ink'    => $set( __( 'Paper & ink', 'safari-popup-studio' ), '#ffffff', '#1b1b1b', '#1b1b1b', '#ffffff', '#5c5c5c', '#111111' ),
		);
	}

	/**
	 * Human labels for frequencies.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function frequency_labels() {
		return array(
			'session' => __( 'Once per visit (browser session)', 'safari-popup-studio' ),
			'day'     => __( 'Once a day', 'safari-popup-studio' ),
			'week'    => __( 'Once every 7 days', 'safari-popup-studio' ),
			'month'   => __( 'Once every 30 days', 'safari-popup-studio' ),
			'always'  => __( 'Every page view', 'safari-popup-studio' ),
			'dismiss' => __( 'Until closed once, then never again', 'safari-popup-studio' ),
		);
	}

	/**
	 * Human labels for statuses.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function status_labels() {
		return array(
			'live'      => __( 'Live', 'safari-popup-studio' ),
			'off'       => __( 'Off', 'safari-popup-studio' ),
			'scheduled' => __( 'Scheduled', 'safari-popup-studio' ),
			'expired'   => __( 'Ended', 'safari-popup-studio' ),
		);
	}

	/**
	 * A searchable checklist of posts, pages or categories.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field    Settings key.
	 * @param array  $items    ID => label.
	 * @param int[]  $selected Selected IDs.
	 */
	public static function checklist( $field, array $items, array $selected ) {
		$ordered = array();

		// Selected items come first, including any older than the list's limit.
		foreach ( $selected as $id ) {
			if ( isset( $items[ $id ] ) ) {
				$ordered[ $id ] = $items[ $id ];
			} elseif ( 'include_cats' === $field ) {
				$term = get_term( $id, 'category' );

				if ( $term && ! is_wp_error( $term ) ) {
					$ordered[ $id ] = $term->name;
				}
			} elseif ( get_post( $id ) ) {
				$ordered[ $id ] = get_the_title( $id );
			}
		}

		$ordered += $items;

		echo '<div class="spsa-check">';
		echo '<input type="search" class="spsa-check__filter" placeholder="' . esc_attr__( 'Filter…', 'safari-popup-studio' ) . '" aria-label="' . esc_attr__( 'Filter the list', 'safari-popup-studio' ) . '">';
		echo '<div class="spsa-check__list">';

		if ( ! $ordered ) {
			echo '<p class="spsa-muted">' . esc_html__( 'Nothing to choose yet.', 'safari-popup-studio' ) . '</p>';
		}

		foreach ( $ordered as $id => $label ) {
			printf(
				'<label><input type="checkbox" name="sps[%1$s][]" value="%2$d"%3$s> %4$s</label>',
				esc_attr( $field ),
				(int) $id,
				checked( in_array( (int) $id, $selected, true ), true, false ),
				esc_html( '' !== $label ? $label : '#' . $id )
			);
		}

		echo '</div></div>';
	}

	/**
	 * Pages, posts and categories for the display rules.
	 *
	 * @since 1.0.0
	 *
	 * @return array{pages:array, posts:array, cats:array}
	 */
	public static function rule_items() {
		$pages = array();

		foreach ( get_pages( array( 'post_status' => 'publish,private' ) ) as $page ) {
			$pages[ $page->ID ] = $page->post_title;
		}

		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'page', 'attachment' ) );
		$posts = array();

		foreach ( get_posts( array( 'post_type' => array_values( $types ), 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'date', 'order' => 'DESC' ) ) as $post ) {
			$type                = get_post_type_object( $post->post_type );
			$posts[ $post->ID ] = $post->post_title . ( 'post' !== $post->post_type && $type ? ' (' . $type->labels->singular_name . ')' : '' );
		}

		$cats = array();

		foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) {
			$cats[ $cat->term_id ] = $cat->name;
		}

		return array(
			'pages' => $pages,
			'posts' => $posts,
			'cats'  => $cats,
		);
	}
}
