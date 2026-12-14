<?php
/**
 * REST routes.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * `POST /safari-popup/v1/event`  records an impression, close or click.
 * `POST /safari-popup/v1/signup` stores an email sign-up from a popup form.
 * `GET  /safari-popup/v1/stats`  returns totals for the admin screens.
 *
 * The event and sign-up routes are public by design (visitors are not logged
 * in and pages may be cached, so a nonce cannot be relied on). They only
 * accept input for an existing, live popup, and each visitor address is held
 * to a few requests per ten minutes. The address is kept only as a salted
 * hash in a short-lived transient.
 *
 * @since 1.0.0
 */
class Safari_Popup_REST {

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public static function register_routes() {
		register_rest_route(
			'safari-popup/v1',
			'/event',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'event' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'    => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'event' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array_keys( Safari_Popup_Analytics::EVENTS ),
					),
				),
			)
		);

		register_rest_route(
			'safari-popup/v1',
			'/signup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'signup' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'      => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'email'   => array(
						'required' => true,
						'type'     => 'string',
					),
					'name'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'consent' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'website' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			'safari-popup/v1',
			'/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => static function () {
					return current_user_can( Safari_Popup_Manager::capability() );
				},
				'args'                => array(
					'days' => array(
						'type'              => 'integer',
						'default'           => 30,
						'minimum'           => 0,
						'maximum'           => 366,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Records an event.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function event( WP_REST_Request $request ) {
		$popup = Safari_Popup_Manager::get( (int) $request['id'] );

		if ( ! $popup || 'live' !== Safari_Popup_Manager::status( $popup ) ) {
			return new WP_Error( 'safari_popup_unknown', __( 'Unknown popup.', 'safari-popup-studio' ), array( 'status' => 404 ) );
		}

		/**
		 * Filters how many statistics events one visitor address may send in
		 * ten minutes. Raise it when many visitors share an address (a
		 * company network, or a proxy that hides visitor addresses).
		 *
		 * @since 1.1.0
		 *
		 * @param int $limit Events per ten minutes.
		 */
		if ( ! self::within_limit( 'event', (int) apply_filters( 'safari_popup_event_limit', 120 ) ) ) {
			return new WP_Error( 'safari_popup_busy', __( 'Too many requests.', 'safari-popup-studio' ), array( 'status' => 429 ) );
		}

		Safari_Popup_Analytics::record( $popup['id'], $request['event'] );

		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Stores a sign-up.
	 *
	 * @since 1.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function signup( WP_REST_Request $request ) {
		$popup = Safari_Popup_Manager::get( (int) $request['id'] );

		$settings = Safari_Popup_Manager::global_settings();

		if ( ! $popup || ! $popup['form'] || ! $settings['enabled'] || 'live' !== Safari_Popup_Manager::status( $popup ) ) {
			return new WP_Error( 'safari_popup_unknown', __( 'Unknown popup.', 'safari-popup-studio' ), array( 'status' => 404 ) );
		}

		$texts   = Safari_Popup_Renderer::form_texts( $popup );
		$success = new WP_REST_Response( array( 'message' => $texts['success'] ), 200 );
		$success->header( 'Cache-Control', 'no-store' );

		// A filled-in hidden field means a bot: answer as if it worked, store nothing.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return $success;
		}

		/**
		 * Filters how many sign-up attempts one visitor address may make in
		 * ten minutes.
		 *
		 * @since 1.1.0
		 *
		 * @param int $limit Attempts per ten minutes.
		 */
		if ( ! self::within_limit( 'signup', (int) apply_filters( 'safari_popup_signup_limit', 5 ) ) ) {
			return new WP_Error( 'safari_popup_busy', __( 'Too many attempts. Please try again in a few minutes.', 'safari-popup-studio' ), array( 'status' => 429 ) );
		}

		$email = sanitize_email( (string) $request['email'] );

		if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new WP_Error( 'safari_popup_email', $texts['invalid'], array( 'status' => 400 ) );
		}

		if ( ! $request['consent'] ) {
			return new WP_Error( 'safari_popup_consent', $texts['need_consent'], array( 'status' => 400 ) );
		}

		$entry = array(
			'popup_id' => (int) $popup['id'],
			'email'    => strtolower( $email ),
			'name'     => $popup['form_name'] ? mb_substr( sanitize_text_field( (string) $request['name'] ), 0, 100 ) : '',
			'consent'  => $texts['consent'],
			'lang'     => mb_substr( Safari_Popup_Rules::current_language(), 0, 20 ),
			'page'     => mb_substr( sanitize_text_field( (string) wp_parse_url( (string) $request['page'], PHP_URL_PATH ) ), 0, 255 ),
		);

		$result = Safari_Popup_Signups::add( $entry );

		if ( 'error' === $result ) {
			return new WP_Error( 'safari_popup_store', __( 'Sorry, that did not work. Please try again.', 'safari-popup-studio' ), array( 'status' => 500 ) );
		}

		// A repeat sign-up gets the same answer, so the form does not reveal who is on the list.
		if ( 'added' === $result ) {
			Safari_Popup_Analytics::record( $popup['id'], 'signup' );

			/**
			 * Fires after a new sign-up is stored. Use it to pass the address
			 * on to a mailing list service.
			 *
			 * @since 1.1.0
			 *
			 * @param array $entry popup_id, email, name, consent, lang, page.
			 * @param array $popup The popup's settings (form_list names the list).
			 */
			do_action( 'safari_popup_signup', $entry, $popup );
		}

		return $success;
	}

	/**
	 * Counts a request against the visitor address's allowance for ten
	 * minutes. Only a salted hash of the address is used, in a transient
	 * that expires with the window.
	 *
	 * @since 1.1.0
	 *
	 * @param string $bucket event|signup.
	 * @param int    $limit  Requests allowed per window.
	 * @return bool False when over the limit.
	 */
	private static function within_limit( $bucket, $limit ) {
		if ( $limit <= 0 ) {
			return true;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the visitor address used for rate limits, for sites behind
		 * a proxy that passes the real address in a header.
		 *
		 * @since 1.1.0
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'safari_popup_client_ip', $ip );

		if ( '' === $ip ) {
			return true;
		}

		// One IPv6 connection usually owns a whole /64, so count the /64.
		if ( false !== strpos( $ip, ':' ) && function_exists( 'inet_pton' ) ) {
			$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.

			if ( false !== $packed && 16 === strlen( $packed ) ) {
				$ip = bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
			}
		}

		$window = (int) floor( time() / 600 );
		$key    = 'sps_rl_' . $bucket . '_' . substr( wp_hash( $ip . '|' . $window, 'nonce' ), 0, 20 );

		// A persistent object cache keeps the counter out of the options table.
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'safari_popup', 600 );
			$count = (int) wp_cache_incr( $key, 1, 'safari_popup' );

			return $count <= $limit;
		}

		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, 600 );

		return true;
	}

	/**
	 * Totals per popup.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function stats( WP_REST_Request $request ) {
		$totals = Safari_Popup_Analytics::totals( (int) $request['days'] );
		$out    = array();

		foreach ( Safari_Popup_Manager::all() as $popup ) {
			$row   = isset( $totals[ $popup['id'] ] ) ? $totals[ $popup['id'] ] : Safari_Popup_Analytics::empty_row();
			$out[] = array_merge(
				array(
					'id'   => $popup['id'],
					'name' => $popup['name'],
					'ctr'  => Safari_Popup_Analytics::ctr( $row['clicks'], $row['impressions'] ),
				),
				$row
			);
		}

		return new WP_REST_Response( $out );
	}
}
