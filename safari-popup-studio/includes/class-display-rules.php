<?php
/**
 * Which popups may appear on the current request.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server-side eligibility: page rules, schedule and language.
 *
 * Device and frequency are decided in the browser, because they depend on the
 * visitor's screen and storage and must keep working behind a page cache. The
 * schedule is checked here and again in the browser for the same reason.
 *
 * @since 1.0.0
 */
class Safari_Popup_Rules {

	/**
	 * Whether popups may render on this request at all.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function request_allowed() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || is_embed() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		// Never inside Elementor's editor canvas or the Customizer preview.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only context flags.
		if ( isset( $_GET['elementor-preview'] ) || is_customize_preview() ) {
			return false;
		}

		$settings = Safari_Popup_Manager::global_settings();

		return ! empty( $settings['enabled'] );
	}

	/**
	 * Whether a popup's page rules match the current request.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return bool
	 */
	public static function matches_page( array $popup ) {
		$object_id = (int) get_queried_object_id();

		// The blog posts page is listed with the pages but is_page() is false there.
		$is_page = is_page() || ( is_home() && ! is_front_page() && (int) get_option( 'page_for_posts' ) === $object_id );

		if ( $is_page && in_array( $object_id, $popup['exclude_pages'], true ) ) {
			return false;
		}

		if ( is_singular() && ! is_page() && in_array( $object_id, $popup['exclude_posts'], true ) ) {
			return false;
		}

		if ( 'all' === $popup['scope'] ) {
			return ! is_404();
		}

		if ( 'home' === $popup['scope'] ) {
			return is_front_page();
		}

		if ( $popup['include_pages'] && $is_page && in_array( $object_id, $popup['include_pages'], true ) ) {
			return true;
		}

		if ( $popup['include_posts'] && is_singular() && ! is_page() && in_array( $object_id, $popup['include_posts'], true ) ) {
			return true;
		}

		if ( $popup['include_cats'] ) {
			if ( is_category( $popup['include_cats'] ) ) {
				return true;
			}

			if ( is_singular( 'post' ) && has_category( $popup['include_cats'], $object_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a popup is set for the visitor's language.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return bool
	 */
	public static function matches_language( array $popup ) {
		if ( '' === $popup['language'] ) {
			return true;
		}

		return self::language_root( $popup['language'] ) === self::language_root( self::current_language() );
	}

	/**
	 * The visitor's language, from WPML, Polylang, TranslatePress (and Beaver
	 * Press, which bundles it) or the site locale, in that order.
	 *
	 * @since 1.0.0
	 *
	 * @return string Language code or locale.
	 */
	public static function current_language() {
		$wpml = apply_filters( 'wpml_current_language', null );

		if ( is_string( $wpml ) && '' !== $wpml ) {
			return $wpml;
		}

		if ( function_exists( 'pll_current_language' ) ) {
			$pll = pll_current_language( 'locale' );

			if ( $pll ) {
				return $pll;
			}
		}

		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- TranslatePress global.

		if ( ! empty( $TRP_LANGUAGE ) && is_string( $TRP_LANGUAGE ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			return $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		}

		return determine_locale();
	}

	/**
	 * The languages the site offers, as code => label, for the editor.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function available_languages() {
		$languages = array();

		$wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );

		if ( is_array( $wpml ) && $wpml ) {
			foreach ( $wpml as $code => $language ) {
				$languages[ $code ] = isset( $language['translated_name'] ) ? $language['translated_name'] : $code;
			}

			return $languages;
		}

		if ( function_exists( 'pll_languages_list' ) ) {
			$locales = pll_languages_list( array( 'fields' => 'locale' ) );
			$names   = pll_languages_list( array( 'fields' => 'name' ) );

			foreach ( (array) $locales as $i => $locale ) {
				$languages[ $locale ] = isset( $names[ $i ] ) ? $names[ $i ] : $locale;
			}

			if ( $languages ) {
				return $languages;
			}
		}

		$trp = get_option( 'trp_settings' );

		if ( is_array( $trp ) && ! empty( $trp['translation-languages'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			$known = wp_get_available_translations();

			foreach ( (array) $trp['translation-languages'] as $locale ) {
				$languages[ $locale ] = isset( $known[ $locale ] ) ? $known[ $locale ]['english_name'] : ( 'en_US' === $locale ? 'English (United States)' : $locale );
			}

			return $languages;
		}

		$locale               = get_locale();
		$languages[ $locale ] = $locale;

		return $languages;
	}

	/**
	 * Reduces "es_ES", "es-mx" or "es" to "es".
	 *
	 * @since 1.0.0
	 *
	 * @param string $code Language code or locale.
	 * @return string
	 */
	public static function language_root( $code ) {
		$parts = preg_split( '/[_-]/', strtolower( (string) $code ) );

		return $parts[0];
	}

	/**
	 * The popups that may appear on this page, highest priority first.
	 *
	 * @since 1.0.0
	 *
	 * @return array[]
	 */
	public static function eligible_popups() {
		if ( ! self::request_allowed() ) {
			return array();
		}

		$eligible = array();

		foreach ( Safari_Popup_Manager::all( true ) as $popup ) {
			if ( 'live' !== Safari_Popup_Manager::status( $popup ) ) {
				continue;
			}

			if ( ! $popup['devices'] || ! self::matches_language( $popup ) ) {
				continue;
			}

			// A selector popup only opens on click, so it may load wherever its page rules allow.
			if ( self::matches_page( $popup ) ) {
				$eligible[] = $popup;
			}
		}

		/**
		 * Filters the popups allowed on the current request.
		 *
		 * @since 1.0.0
		 *
		 * @param array[] $eligible Popup settings, highest priority first.
		 */
		return (array) apply_filters( 'safari_popup_eligible', array_slice( $eligible, 0, 10 ) );
	}
}
