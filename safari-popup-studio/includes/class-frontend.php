<?php
/**
 * Front-end loading and output.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the popup assets only on pages where a popup can appear, and prints
 * the popups in the footer.
 *
 * @since 1.0.0
 */
class Safari_Popup_Frontend {

	/**
	 * Popups chosen for this request.
	 *
	 * @var array[]
	 */
	private static $popups = array();

	/**
	 * IDs already printed (by a shortcode or the footer).
	 *
	 * @var int[]
	 */
	private static $printed = array();

	/**
	 * Popup ID being previewed by an editor, or 0.
	 *
	 * @var int
	 */
	private static $preview = 0;

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'prepare' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'print_popups' ), 20 );
	}

	/**
	 * Decides which popups this request gets.
	 *
	 * @since 1.0.0
	 */
	public static function prepare() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is verified right below.
		if ( isset( $_GET['sps_preview'], $_GET['_wpnonce'] ) ) {
			$id    = absint( $_GET['sps_preview'] );
			$nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
			// phpcs:enable

			if ( $id && current_user_can( Safari_Popup_Manager::capability() ) && wp_verify_nonce( $nonce, 'safari_popup_preview_' . $id ) ) {
				$popup = Safari_Popup_Manager::get( $id );

				if ( $popup ) {
					self::$preview = $id;
					self::$popups  = array( $popup );

					return;
				}
			}
		}

		self::$popups = Safari_Popup_Rules::eligible_popups();
	}

	/**
	 * Registers the stylesheet and script.
	 *
	 * @since 1.0.0
	 */
	public static function register_assets() {
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		$css    = file_exists( SAFARI_POPUP_PATH . 'public/css/popup' . $suffix . '.css' ) ? $suffix : '';
		$js     = file_exists( SAFARI_POPUP_PATH . 'public/js/popup' . $suffix . '.js' ) ? $suffix : '';

		wp_register_style( 'safari-popup-studio', SAFARI_POPUP_URL . 'public/css/popup' . $css . '.css', array(), SAFARI_POPUP_VERSION );
		wp_register_script(
			'safari-popup-studio',
			SAFARI_POPUP_URL . 'public/js/popup' . $js . '.js',
			array(),
			SAFARI_POPUP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueues assets when at least one popup was chosen.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_enqueue() {
		if ( self::$popups ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueues the assets and the script settings. Safe to call late (from a
	 * shortcode): WordPress prints late styles and footer scripts.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue() {
		if ( wp_script_is( 'safari-popup-studio', 'enqueued' ) ) {
			return;
		}

		if ( ! wp_script_is( 'safari-popup-studio', 'registered' ) ) {
			self::register_assets();
		}

		$settings = Safari_Popup_Manager::global_settings();

		wp_enqueue_style( 'safari-popup-studio' );
		wp_enqueue_script( 'safari-popup-studio' );
		// JSON keeps the types (wp_localize_script would turn 0 into the truthy string "0").
		$config = array(
			'endpoint' => esc_url_raw( rest_url( 'safari-popup/v1/event' ) ),
			'signup'   => esc_url_raw( rest_url( 'safari-popup/v1/signup' ) ),
			'storage'  => $settings['storage'],
			'guard'    => (int) $settings['guard'],
			'preview'  => (int) self::$preview,
			'consent'  => $settings['consent_wait'] ? $settings['consent_selector'] : '',
			'i18n'     => array(
				'invalid' => __( 'Please enter a valid email address.', 'safari-popup-studio' ),
				'consent' => __( 'Please tick the box to agree.', 'safari-popup-studio' ),
				'sending' => __( 'Sending…', 'safari-popup-studio' ),
				'failed'  => __( 'Sorry, that did not work. Please try again.', 'safari-popup-studio' ),
			),
		);

		wp_add_inline_script( 'safari-popup-studio', 'window.SafariPopupStudio = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Prints the chosen popups that a shortcode has not printed already.
	 *
	 * @since 1.0.0
	 */
	public static function print_popups() {
		foreach ( self::$popups as $popup ) {
			echo self::markup( $popup ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
		}
	}

	/**
	 * Returns a popup's markup once per page.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return string Empty when already printed.
	 */
	public static function markup( array $popup ) {
		if ( in_array( (int) $popup['id'], self::$printed, true ) ) {
			return '';
		}

		self::$printed[] = (int) $popup['id'];

		return Safari_Popup_Renderer::render( $popup );
	}

	/**
	 * Whether the current request is an editor preview.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_preview() {
		return (bool) self::$preview;
	}
}
