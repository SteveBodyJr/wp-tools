<?php
/**
 * The [safari_popup] shortcode.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Places a popup on a page by hand, whatever its display rules say.
 *
 *     [safari_popup id="123"]                         Popup with its own trigger.
 *     [safari_popup id="123" button="See the offer"]  Also prints a button that opens it.
 *     [safari_popup id="123" button="Open" auto="no"] Opens only from the button.
 *
 * Works in the block editor's Shortcode block and Elementor's Shortcode widget.
 * Any link to #safari-popup-123 (an Elementor button, a menu item) also opens
 * the popup once it is on the page.
 *
 * @since 1.0.0
 */
class Safari_Popup_Shortcode {

	/**
	 * Registers the shortcode.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_shortcode( 'safari_popup', array( __CLASS__, 'render' ) );
	}

	/**
	 * Renders the shortcode.
	 *
	 * @since 1.0.0
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'button' => '',
				'auto'   => 'yes',
				'class'  => '',
			),
			$atts,
			'safari_popup'
		);

		$popup = Safari_Popup_Manager::get( absint( $atts['id'] ) );

		if ( ! $popup || ! Safari_Popup_Rules::request_allowed() ) {
			return '';
		}

		if ( 'live' !== Safari_Popup_Manager::status( $popup ) || ! Safari_Popup_Rules::matches_language( $popup ) ) {
			return '';
		}

		if ( 'no' === strtolower( (string) $atts['auto'] ) && 'selector' !== $popup['trigger'] ) {
			$popup['trigger'] = 'manual';
		}

		Safari_Popup_Frontend::enqueue();

		$html = '';

		if ( '' !== $atts['button'] ) {
			$classes = trim( 'sps-button ' . sanitize_html_class( $atts['class'] ) );
			$html   .= '<a class="' . esc_attr( $classes ) . '" href="#safari-popup-' . (int) $popup['id'] . '" role="button">' . esc_html( $atts['button'] ) . '</a>';
		}

		return $html . Safari_Popup_Frontend::markup( $popup );
	}
}
