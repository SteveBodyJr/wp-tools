<?php
/**
 * Popup storage, settings schema and sanitising.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Popups are posts of the private `safari_popup` type. The post title is the
 * campaign name, `publish` means active and `draft` means off, and every other
 * setting lives in the `_safari_popup` meta array described by defaults().
 *
 * @since 1.0.0
 */
class Safari_Popup_Manager {

	/**
	 * Post type name.
	 */
	const POST_TYPE = 'safari_popup';

	/**
	 * Settings meta key.
	 */
	const META = '_safari_popup';

	/**
	 * Cookie banners popups wait for: common consent plugins plus the
	 * African Travel Tour theme's own banner.
	 */
	const DEFAULT_CONSENT_SELECTOR = '.att-cookie, #cookie-notice, #cookie-law-info-bar, .cky-consent-container, #cmplz-cookiebanner-container .cmplz-cookiebanner, #CybotCookiebotDialog, #moove_gdpr_cookie_info_bar, #onetrust-banner-sdk, .cc-window, #catapult-cookie-bar, .cookie-notice-container, [data-cookie-banner]';

	/**
	 * The capability that manages popups, shared by the admin screens, the
	 * preview link and the REST routes.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to manage popups.
		 *
		 * @since 1.0.0
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'safari_popup_capability', 'manage_options' );
	}

	/**
	 * Registers the post type. It has no UI of its own: the plugin's screens
	 * replace the generic list and editor.
	 *
	 * @since 1.0.0
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Safari popups', 'safari-popup-studio' ),
					'singular_name' => __( 'Safari popup', 'safari-popup-studio' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => true,
				'supports'            => array( 'title' ),
			)
		);
	}

	/**
	 * The layouts.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{name:string, desc:string}>
	 */
	public static function templates() {
		return array(
			'cinematic'   => array(
				'name' => __( 'Cinematic Safari', 'safari-popup-studio' ),
				'desc' => __( 'Wide photo on the left, story on the right.', 'safari-popup-studio' ),
			),
			'fullbleed'   => array(
				'name' => __( 'Full-Bleed Luxury', 'safari-popup-studio' ),
				'desc' => __( 'Photo fills the window, words on an ivory card.', 'safari-popup-studio' ),
			),
			'split'       => array(
				'name' => __( 'Split Editorial', 'safari-popup-studio' ),
				'desc' => __( 'Magazine spread: words left, framed photo right.', 'safari-popup-studio' ),
			),
			'offer'       => array(
				'name' => __( 'Special Offer', 'safari-popup-studio' ),
				'desc' => __( 'Photo band, offer stamp and expiry line.', 'safari-popup-studio' ),
			),
			'destination' => array(
				'name' => __( 'Safari Destination', 'safari-popup-studio' ),
				'desc' => __( 'Big destination name and three quick facts.', 'safari-popup-studio' ),
			),
			'minimal'     => array(
				'name' => __( 'Minimal Premium', 'safari-popup-studio' ),
				'desc' => __( 'Small card. Can sit in a corner and leave the page usable.', 'safari-popup-studio' ),
			),
			'photo'       => array(
				'name' => __( 'Photo Card', 'safari-popup-studio' ),
				'desc' => __( 'Light words on the photo, outlined button. Can sit in a corner.', 'safari-popup-studio' ),
			),
		);
	}

	/**
	 * Whether a popup is a non-modal corner card (Minimal and Photo Card only).
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return bool
	 */
	public static function is_corner( array $popup ) {
		return in_array( $popup['template'], array( 'minimal', 'photo' ), true ) && 0 === strpos( $popup['placement'], 'corner' );
	}

	/**
	 * Default settings for a new popup.
	 *
	 * The palette is light on purpose: warm ivory card, charcoal text, deep
	 * forest green button and muted gold label.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'template'          => 'cinematic',
			'eyebrow'           => '',
			'headline'          => '',
			'description'       => '',
			'offer_label'       => '',
			'offer_note'        => '',
			'expiry_text'       => '',
			'facts'             => '',
			'cta_label'         => '',
			'cta_url'           => '',
			'cta_new_tab'       => 0,
			'secondary_label'   => '',
			'secondary_url'     => '',
			'image_id'          => 0,
			'image_bundled'     => 'serengeti-migration',
			'image_alt'         => '',
			'image_position'    => 'center',
			'image_link'        => '',
			'image_credit'      => '',
			'show_credit'       => 0,
			'bg_color'          => '#fbf8f1',
			'text_color'        => '#2b2a26',
			'accent_color'      => '#2f4a34',
			'button_text_color' => '#ffffff',
			'label_color'       => '#82652e',
			'overlay_color'     => '#1d1f1a',
			'overlay_opacity'   => 45,
			'font'              => 'editorial',
			'width'             => 880,
			'height'            => 0,
			'animation'         => 'rise',
			'duration'          => 400,
			'close_style'       => 'light',
			'placement'         => 'center',
			'button_style'      => 'auto',
			'frame'             => 'none',
			'tone'              => 'natural',
			'align'             => 'start',
			'shadow'            => 'soft',
			'blur'              => 0,
			'form'              => 0,
			'form_name'         => 0,
			'form_email_label'  => '',
			'form_placeholder'  => '',
			'form_button'       => '',
			'form_consent'      => '',
			'form_success'      => '',
			'form_list'         => '',
			'close_outside'     => 1,
			'auto_close'        => 0,
			'after_action'      => 'frequency',
			'teaser'            => 0,
			'teaser_text'       => '',
			'scope'             => 'all',
			'include_pages'     => array(),
			'include_posts'     => array(),
			'include_cats'      => array(),
			'exclude_pages'     => array(),
			'exclude_posts'     => array(),
			'trigger'           => 'delay',
			'delay'             => 5,
			'scroll'            => 40,
			'idle'              => 20,
			'pages'             => 2,
			'site_seconds'      => 60,
			'exit_mobile'       => 1,
			'selector'          => '',
			'frequency'         => 'day',
			'devices'           => array( 'desktop', 'tablet', 'mobile' ),
			'start'             => '',
			'end'               => '',
			'start_ts'          => 0,
			'end_ts'            => 0,
			'priority'          => 10,
			'language'          => '',
		);
	}

	/**
	 * Allowed values for every choice field.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string[]>
	 */
	public static function choices() {
		return array(
			'template'       => array_keys( self::templates() ),
			'image_position' => array( 'center', 'top', 'bottom', 'left', 'right' ),
			'font'           => array( 'editorial', 'classic', 'modern', 'montserrat', 'inherit' ),
			'animation'      => array( 'rise', 'fade', 'zoom', 'slide', 'drop', 'none' ),
			'close_style'    => array( 'light', 'dark', 'text', 'minimal' ),
			'placement'      => array( 'center', 'corner', 'corner-left' ),
			'button_style'   => array( 'auto', 'solid', 'outline', 'text' ),
			'frame'          => array( 'none', 'line', 'mount' ),
			'tone'           => array( 'natural', 'mono', 'warm', 'soft' ),
			'align'          => array( 'start', 'center' ),
			'shadow'         => array( 'soft', 'strong', 'none' ),
			'after_action'   => array( 'frequency', 'never' ),
			'scope'          => array( 'all', 'home', 'specific' ),
			'trigger'        => array( 'immediate', 'delay', 'scroll', 'element', 'exit', 'idle', 'return', 'pages', 'site_time', 'selector' ),
			'frequency'      => array( 'session', 'day', 'week', 'month', 'always', 'dismiss' ),
			'devices'        => array( 'desktop', 'tablet', 'mobile' ),
		);
	}

	/**
	 * Default site-wide settings.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function default_global_settings() {
		return array(
			'enabled'          => 1,
			'storage'          => 'local',
			'guard'            => 10,
			'keep_data'        => 0,
			'consent_wait'     => 1,
			'consent_selector' => self::DEFAULT_CONSENT_SELECTOR,
		);
	}

	/**
	 * Cleans a CSS selector that will be handed to querySelectorAll.
	 *
	 * @since 1.1.0
	 *
	 * @param string $selector Raw selector.
	 * @param int    $max      Maximum length.
	 * @return string
	 */
	public static function clean_selector( $selector, $max = 200 ) {
		return trim( substr( preg_replace( '/[^A-Za-z0-9_\-\.#\[\]="\'\s,:>~+*()^$|]/', '', (string) $selector ), 0, $max ) );
	}

	/**
	 * Returns the site-wide settings merged over the defaults.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function global_settings() {
		$saved = get_option( 'safari_popup_settings', array() );

		return array_merge( self::default_global_settings(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Returns one popup's settings merged over the defaults, with `id`, `name`
	 * and `active` added.
	 *
	 * @since 1.0.0
	 *
	 * @param int|WP_Post $post Popup post or ID.
	 * @return array|null
	 */
	public static function get( $post ) {
		$post = get_post( $post );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$saved    = get_post_meta( $post->ID, self::META, true );
		$settings = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );

		$settings['id']     = (int) $post->ID;
		$settings['name']   = $post->post_title;
		$settings['active'] = 'publish' === $post->post_status;

		return $settings;
	}

	/**
	 * Returns every popup, highest priority first.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $active_only Only active popups.
	 * @return array[]
	 */
	public static function all( $active_only = false ) {
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => $active_only ? 'publish' : array( 'publish', 'draft' ),
				'numberposts'      => 200,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);

		$popups = array_filter( array_map( array( __CLASS__, 'get' ), $posts ) );

		usort(
			$popups,
			static function ( $a, $b ) {
				return (int) $b['priority'] - (int) $a['priority'];
			}
		);

		return $popups;
	}

	/**
	 * Returns the schedule state of a popup: off, scheduled, expired or live.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $popup Popup settings.
	 * @param int|null $now   Unix time.
	 * @return string
	 */
	public static function status( array $popup, $now = null ) {
		$now = null === $now ? time() : $now;

		if ( empty( $popup['active'] ) ) {
			return 'off';
		}

		if ( $popup['start_ts'] && $now < $popup['start_ts'] ) {
			return 'scheduled';
		}

		if ( $popup['end_ts'] && $now >= $popup['end_ts'] ) {
			return 'expired';
		}

		return 'live';
	}

	/**
	 * Cleans submitted settings. Unknown keys are dropped and every value is
	 * coerced to its type and allowed range.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Raw input (already unslashed).
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$choices  = self::choices();
		$out      = array();
		$inline   = array(
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);

		foreach ( array( 'eyebrow', 'headline', 'cta_label', 'secondary_label', 'offer_label', 'offer_note', 'expiry_text', 'image_alt', 'image_credit', 'form_email_label', 'form_placeholder', 'form_button', 'form_consent', 'form_success', 'form_list', 'teaser_text' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		}

		$out['description'] = isset( $input['description'] ) ? trim( wp_kses( $input['description'], $inline ) ) : '';
		$out['facts']       = isset( $input['facts'] ) ? sanitize_textarea_field( $input['facts'] ) : '';

		foreach ( array( 'cta_url', 'secondary_url', 'image_link' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? esc_url_raw( trim( $input[ $key ] ) ) : '';
		}

		foreach ( array( 'bg_color', 'text_color', 'accent_color', 'button_text_color', 'label_color', 'overlay_color' ) as $key ) {
			$color       = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
			$out[ $key ] = $color ? $color : $defaults[ $key ];
		}

		foreach ( array( 'template', 'image_position', 'font', 'animation', 'close_style', 'placement', 'button_style', 'frame', 'tone', 'align', 'shadow', 'after_action', 'scope', 'trigger', 'frequency' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			$out[ $key ] = in_array( $value, $choices[ $key ], true ) ? $value : $defaults[ $key ];
		}

		foreach ( array( 'cta_new_tab', 'show_credit', 'blur', 'form', 'form_name', 'close_outside', 'teaser', 'exit_mobile' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$out['image_id']      = isset( $input['image_id'] ) ? absint( $input['image_id'] ) : 0;
		$bundled              = isset( $input['image_bundled'] ) ? sanitize_key( $input['image_bundled'] ) : '';
		$out['image_bundled'] = isset( Safari_Popup_Images::library()[ $bundled ] ) ? $bundled : '';

		$ranges = array(
			'overlay_opacity' => array( 0, 90 ),
			'width'           => array( 320, 1200 ),
			'height'          => array( 0, 900 ),
			'duration'        => array( 0, 1500 ),
			'delay'           => array( 0, 600 ),
			'scroll'          => array( 1, 100 ),
			'idle'            => array( 5, 600 ),
			'pages'           => array( 2, 20 ),
			'site_seconds'    => array( 10, 3600 ),
			'auto_close'      => array( 0, 120 ),
			'priority'        => array( 1, 100 ),
		);

		foreach ( $ranges as $key => $range ) {
			$value       = isset( $input[ $key ] ) && '' !== $input[ $key ] ? (int) $input[ $key ] : $defaults[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		// A height below the smallest usable size means "fit the content".
		if ( $out['height'] && $out['height'] < 280 ) {
			$out['height'] = 0;
		}

		foreach ( array( 'include_pages', 'include_posts', 'include_cats', 'exclude_pages', 'exclude_posts' ) as $key ) {
			$ids         = isset( $input[ $key ] ) ? (array) $input[ $key ] : array();
			$out[ $key ] = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		}

		$devices        = isset( $input['devices'] ) ? (array) $input['devices'] : array();
		$out['devices'] = array_values( array_intersect( $choices['devices'], array_map( 'strval', $devices ) ) );

		// A selector is handed to querySelectorAll, so keep it to selector characters.
		$out['selector'] = self::clean_selector( isset( $input['selector'] ) ? $input['selector'] : '' );

		if ( in_array( $out['trigger'], array( 'selector', 'element' ), true ) && '' === $out['selector'] ) {
			$out['trigger'] = 'delay';
		}

		$out['language'] = isset( $input['language'] ) ? sanitize_text_field( $input['language'] ) : '';

		// Schedule: entered in the site's timezone, stored as both text and UTC.
		foreach ( array( 'start', 'end' ) as $key ) {
			$text              = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$stamp             = self::local_to_timestamp( $text );
			$out[ $key ]       = $stamp ? $text : '';
			$out[ $key . '_ts' ] = $stamp;
		}

		if ( $out['start_ts'] && $out['end_ts'] && $out['end_ts'] <= $out['start_ts'] ) {
			$out['end']    = '';
			$out['end_ts'] = 0;
		}

		return $out;
	}

	/**
	 * Converts "Y-m-d\TH:i" in the site's timezone to a Unix timestamp.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Local date and time.
	 * @return int 0 when empty or invalid.
	 */
	public static function local_to_timestamp( $text ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $text ) ) {
			return 0;
		}

		$date = date_create_immutable_from_format( 'Y-m-d\TH:i', $text, wp_timezone() );

		// PHP rolls 31 February over into March; refuse instead.
		if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $text ) {
			return 0;
		}

		return $date->getTimestamp();
	}

	/**
	 * Creates or updates a popup.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $id       Popup ID, 0 to create.
	 * @param string $name     Campaign name.
	 * @param bool   $active   Active state.
	 * @param array  $settings Clean settings from sanitize().
	 * @return int|WP_Error Popup ID.
	 */
	public static function save( $id, $name, $active, array $settings ) {
		$post = array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => '' !== $name ? $name : __( 'Untitled campaign', 'safari-popup-studio' ),
			'post_status' => $active ? 'publish' : 'draft',
		);

		if ( $id ) {
			$post['ID'] = $id;
			$result     = wp_update_post( wp_slash( $post ), true );
		} else {
			$result = wp_insert_post( wp_slash( $post ), true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta( $result, self::META, wp_slash( $settings ) );
		self::schedule_purges( (int) $result, $settings );

		return (int) $result;
	}

	/**
	 * Schedules a page-cache purge for the moment a popup starts and ends, so
	 * cached pages gain or lose it on time.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $id       Popup ID.
	 * @param array $settings Clean settings.
	 */
	public static function schedule_purges( $id, array $settings ) {
		wp_clear_scheduled_hook( 'safari_popup_schedule_purge', array( $id ) );

		foreach ( array( $settings['start_ts'], $settings['end_ts'] ) as $stamp ) {
			if ( $stamp > time() ) {
				wp_schedule_single_event( (int) $stamp, 'safari_popup_schedule_purge', array( $id ) );
			}
		}
	}

	/**
	 * Empties full-page caches after a popup change, because popups are
	 * printed into every cached page. Covers Beaver Press and the common cache
	 * plugins; others can hook `safari_popup_purge_caches`.
	 *
	 * @since 1.0.0
	 */
	public static function purge_page_caches() {
		if ( class_exists( 'BP_Cache' ) && is_callable( array( 'BP_Cache', 'flush' ) ) ) {
			BP_Cache::flush();
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		do_action( 'litespeed_purge_all' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'breeze_clear_all_cache' );

		/**
		 * Fires after popups change, for page caches this plugin does not know.
		 *
		 * @since 1.0.0
		 */
		do_action( 'safari_popup_purge_caches' );
	}

	/**
	 * Copies a popup as a new, inactive campaign.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Popup ID.
	 * @return int|WP_Error New popup ID.
	 */
	public static function duplicate( $id ) {
		$popup = self::get( $id );

		if ( ! $popup ) {
			return new WP_Error( 'safari_popup_missing', __( 'That popup no longer exists.', 'safari-popup-studio' ) );
		}

		$settings = array_intersect_key( $popup, self::defaults() );
		/* translators: %s: campaign name. */
		$name = sprintf( __( '%s (copy)', 'safari-popup-studio' ), $popup['name'] );

		return self::save( 0, $name, false, $settings );
	}

	/**
	 * Deletes a popup and its statistics.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Popup ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		if ( ! self::get( $id ) ) {
			return false;
		}

		Safari_Popup_Analytics::clear( $id );
		wp_clear_scheduled_hook( 'safari_popup_schedule_purge', array( (int) $id ) );

		return (bool) wp_delete_post( $id, true );
	}

	/**
	 * Creates the inactive demonstration campaign.
	 *
	 * @since 1.0.0
	 *
	 * @return int|WP_Error
	 */
	public static function create_demo() {
		$settings = array_merge(
			self::defaults(),
			array(
				'eyebrow'         => __( 'Discover Tanzania', 'safari-popup-studio' ),
				'headline'        => __( 'Your African Safari Begins Here.', 'safari-popup-studio' ),
				'description'     => __( 'From the endless plains of the Serengeti to the breathtaking landscapes of Ngorongoro, discover unforgettable safari experiences across Tanzania.', 'safari-popup-studio' ),
				'cta_label'       => __( 'Explore our safaris', 'safari-popup-studio' ),
				'cta_url'         => home_url( '/' ),
				'secondary_label' => __( 'Discover Tanzania', 'safari-popup-studio' ),
				'secondary_url'   => home_url( '/' ),
				'image_bundled'   => 'serengeti-migration',
			)
		);

		return self::save( 0, __( 'Demo: Your African Safari Begins Here', 'safari-popup-studio' ), false, $settings );
	}

	/**
	 * Resolves a popup's photo to src, srcset, alt and credit.
	 *
	 * A Media Library image wins over a bundled one. The credit comes from the
	 * popup's own credit field, then the attachment caption, then the bundled
	 * photo's licence line.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return array{src:string, srcset:string, alt:string, credit:string, width:int, height:int}
	 */
	public static function image( array $popup ) {
		$image = array(
			'src'    => '',
			'srcset' => '',
			'alt'    => '',
			'credit' => '',
			'width'  => 1600,
			'height' => 1067,
		);

		if ( $popup['image_id'] && wp_attachment_is_image( $popup['image_id'] ) ) {
			$full = wp_get_attachment_image_src( $popup['image_id'], 'full' );

			if ( $full ) {
				$large           = wp_get_attachment_image_src( $popup['image_id'], 'large' );
				$image['src']    = $large && $large[1] >= 1000 ? $large[0] : $full[0];
				$image['width']  = (int) $full[1];
				$image['height'] = (int) $full[2];
				$image['srcset'] = (string) wp_get_attachment_image_srcset( $popup['image_id'], 'full' );
				$image['alt']    = (string) get_post_meta( $popup['image_id'], '_wp_attachment_image_alt', true );
				$image['credit'] = trim( wp_strip_all_tags( wp_get_attachment_caption( $popup['image_id'] ) ) );
			}
		} elseif ( $popup['image_bundled'] ) {
			$bundled = Safari_Popup_Images::get( $popup['image_bundled'] );

			if ( $bundled ) {
				$image['src']    = $bundled['src'];
				$image['srcset'] = $bundled['srcset'];
				$image['alt']    = $bundled['alt'];
				$image['credit'] = $bundled['credit_line'];
			}
		}

		if ( '' !== $popup['image_alt'] ) {
			$image['alt'] = $popup['image_alt'];
		}

		if ( '' !== $popup['image_credit'] ) {
			$image['credit'] = $popup['image_credit'];
		}

		return $image;
	}
}
