<?php
/**
 * Plugin Name:       Safari Popup Studio
 * Plugin URI:        https://digitalbeavertz.com/
 * Description:       Editorial campaign popups for safari and tourism sites. Seven layouts, licensed Tanzania photography included, design options, ten triggers, email sign-up forms, display rules, scheduling, frequency caps and private analytics. Works with any theme and alongside Elementor. Find it under Safari Popup Studio in the admin menu.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Tested up to:      7.0
 * Author:            Digital Beaver
 * Author URI:        https://digitalbeavertz.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       safari-popup-studio
 * Domain Path:       /languages
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

define( 'SAFARI_POPUP_VERSION', '1.1.0' );
define( 'SAFARI_POPUP_DB_VERSION', '2' );
define( 'SAFARI_POPUP_FILE', __FILE__ );
define( 'SAFARI_POPUP_PATH', plugin_dir_path( __FILE__ ) );
define( 'SAFARI_POPUP_URL', plugin_dir_url( __FILE__ ) );
define( 'SAFARI_POPUP_BASENAME', plugin_basename( __FILE__ ) );

require_once SAFARI_POPUP_PATH . 'includes/class-images.php';
require_once SAFARI_POPUP_PATH . 'includes/class-popup-manager.php';
require_once SAFARI_POPUP_PATH . 'includes/class-display-rules.php';
require_once SAFARI_POPUP_PATH . 'includes/class-renderer.php';
require_once SAFARI_POPUP_PATH . 'includes/class-frontend.php';
require_once SAFARI_POPUP_PATH . 'includes/class-shortcode.php';
require_once SAFARI_POPUP_PATH . 'includes/class-analytics.php';
require_once SAFARI_POPUP_PATH . 'includes/class-signups.php';
require_once SAFARI_POPUP_PATH . 'includes/class-rest-api.php';

if ( is_admin() ) {
	require_once SAFARI_POPUP_PATH . 'includes/class-admin.php';
}

/**
 * Plugin bootstrap.
 *
 * Popups are stored as a private post type (one post per campaign, all of its
 * settings in one meta array) so they travel with normal WordPress exports and
 * need no table of their own. The only custom table is the daily statistics
 * roll-up, which holds counts and nothing about the visitor.
 *
 * @since 1.0.0
 */
final class Safari_Popup_Studio_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Safari_Popup_Studio_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retrieves the singleton instance.
	 *
	 * @since 1.0.0
	 *
	 * @return Safari_Popup_Studio_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( 'Safari_Popup_Manager', 'register_post_type' ) );
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'safari_popup_schedule_purge', array( 'Safari_Popup_Manager', 'purge_page_caches' ) );

		Safari_Popup_Frontend::init();
		Safari_Popup_Shortcode::init();
		Safari_Popup_REST::init();
		Safari_Popup_Signups::init();

		if ( is_admin() ) {
			Safari_Popup_Admin::init();
		}
	}

	/**
	 * Loads translations.
	 *
	 * @since 1.0.0
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'safari-popup-studio', false, dirname( SAFARI_POPUP_BASENAME ) . '/languages' );
	}

	/**
	 * Creates or updates the statistics table when the plugin was updated
	 * without being reactivated.
	 *
	 * @since 1.0.0
	 */
	public function maybe_upgrade() {
		if ( SAFARI_POPUP_DB_VERSION !== get_option( 'safari_popup_db_version' ) ) {
			Safari_Popup_Analytics::install();
		}
	}

	/**
	 * Activation: table, default settings and an inactive demonstration
	 * campaign so a new install has something to open and edit.
	 *
	 * @since 1.0.0
	 */
	public static function activate() {
		Safari_Popup_Analytics::install();
		Safari_Popup_Manager::register_post_type();

		if ( false === get_option( 'safari_popup_settings' ) ) {
			add_option( 'safari_popup_settings', Safari_Popup_Manager::default_global_settings(), '', false );
		}

		// Re-arm schedule purges cleared on deactivation.
		foreach ( Safari_Popup_Manager::all( true ) as $popup ) {
			Safari_Popup_Manager::schedule_purges( $popup['id'], $popup );
		}

		if ( ! get_option( 'safari_popup_demo_created' ) ) {
			Safari_Popup_Manager::create_demo();
			update_option( 'safari_popup_demo_created', 1, false );
		}
	}

	/**
	 * Deactivation keeps every campaign and statistic; only uninstall removes data.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
		wp_unschedule_hook( 'safari_popup_schedule_purge' );
	}
}

register_activation_hook( __FILE__, array( 'Safari_Popup_Studio_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Safari_Popup_Studio_Plugin', 'deactivate' ) );

Safari_Popup_Studio_Plugin::instance();
