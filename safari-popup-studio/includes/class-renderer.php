<?php
/**
 * Popup markup.
 *
 * @package SafariPopupStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the popup HTML.
 *
 * All layouts share one structure; the template class on the dialog lays
 * it out. That keeps the editor's live preview identical to the front end and
 * lets translation plugins that work on the page HTML translate every word.
 *
 * @since 1.0.0
 */
class Safari_Popup_Renderer {

	/**
	 * Renders a popup.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup   Popup settings.
	 * @param bool  $preview Editor preview: a plain element, every optional part present.
	 * @return string
	 */
	public static function render( array $popup, $preview = false ) {
		$id       = (int) $popup['id'];
		$template = $popup['template'];
		$image    = Safari_Popup_Manager::image( $popup );
		$uid      = 'safari-popup-' . ( $id ? $id : 'preview' );
		$corner   = Safari_Popup_Manager::is_corner( $popup );

		$classes = array(
			'sps',
			'sps--' . $template,
			'sps--anim-' . $popup['animation'],
			'sps--close-' . $popup['close_style'],
			'sps--font-' . $popup['font'],
			'sps--pos-' . $popup['image_position'],
			'sps--btn-' . self::button_style( $popup ),
			'sps--shadow-' . $popup['shadow'],
		);

		if ( 'none' !== $popup['frame'] ) {
			$classes[] = 'sps--frame-' . $popup['frame'];
		}

		if ( 'natural' !== $popup['tone'] ) {
			$classes[] = 'sps--tone-' . $popup['tone'];
		}

		if ( 'center' === $popup['align'] ) {
			$classes[] = 'sps--align-center';
		}

		if ( $popup['blur'] ) {
			$classes[] = 'sps--blur';
		}

		if ( $popup['form'] ) {
			$classes[] = 'sps--has-form';
		}

		if ( $corner ) {
			$classes[] = 'sps--corner';

			if ( 'corner-left' === $popup['placement'] ) {
				$classes[] = 'sps--corner-left';
			}
		}

		if ( $popup['height'] ) {
			$classes[] = 'sps--fixed-height';
		}

		if ( $preview ) {
			$classes[] = 'sps--preview';
		}

		$style = self::style_vars( $popup );
		$tag   = $preview ? 'div' : 'dialog';

		$attrs = array(
			'class'            => implode( ' ', $classes ),
			'id'               => $uid,
			'style'            => $style,
			'aria-labelledby'  => $uid . '-title',
			'aria-describedby' => $uid . '-text',
		);

		if ( ! $preview && '' === $popup['description'] ) {
			unset( $attrs['aria-describedby'] );
		}

		if ( ! $preview ) {
			$attrs['data-sps'] = wp_json_encode( self::client_config( $popup ) );
		} else {
			// A picture of the popup: its fields and links cannot be used or submit the editor.
			$attrs['inert'] = 'inert';
		}

		$html = '<' . $tag;

		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}

		$html .= '>';
		$html .= '<div class="sps__panel" tabindex="-1">';
		$html .= self::close_button( $popup );
		$html .= self::media( $popup, $image, $preview );
		$html .= '<div class="sps__body">';

		if ( $preview || '' !== $popup['eyebrow'] ) {
			$html .= '<p class="sps__eyebrow">' . esc_html( $popup['eyebrow'] ) . '</p>';
		}

		$html .= '<h2 class="sps__title" id="' . esc_attr( $uid ) . '-title">' . esc_html( $popup['headline'] ) . '</h2>';

		if ( $preview || '' !== $popup['description'] ) {
			$html .= '<div class="sps__text" id="' . esc_attr( $uid ) . '-text">' . wpautop( wp_kses( $popup['description'], self::inline_tags() ) ) . '</div>';
		}

		if ( $preview || 'destination' === $template ) {
			$html .= self::facts( $popup['facts'], $preview );
		}

		if ( $preview || ( 'offer' === $template && '' !== $popup['expiry_text'] ) ) {
			$html .= '<p class="sps__expiry">' . self::icon( 'clock' ) . '<span>' . esc_html( $popup['expiry_text'] ) . '</span></p>';
		}

		if ( $preview || $popup['form'] ) {
			$html .= self::form( $popup, $uid, $preview );
		}

		$html .= self::actions( $popup, $preview );
		$html .= '</div></div></' . $tag . '>';

		if ( ! $preview && $popup['teaser'] ) {
			$html .= self::teaser( $popup, $uid, $style );
		}

		return $html;
	}

	/**
	 * The button style, with "auto" resolved to the layout's own: outlined on
	 * the Photo Card, solid elsewhere.
	 *
	 * @since 1.1.0
	 *
	 * @param array $popup Popup settings.
	 * @return string solid|outline|text
	 */
	public static function button_style( array $popup ) {
		if ( 'auto' !== $popup['button_style'] ) {
			return $popup['button_style'];
		}

		return 'photo' === $popup['template'] ? 'outline' : 'solid';
	}

	/**
	 * The sign-up form's words, with defaults for any left empty.
	 *
	 * @since 1.1.0
	 *
	 * @param array $popup Popup settings.
	 * @return array<string, string>
	 */
	public static function form_texts( array $popup ) {
		$defaults = array(
			'form_email_label' => __( 'Email address', 'safari-popup-studio' ),
			'form_placeholder' => __( 'Your email address', 'safari-popup-studio' ),
			'form_button'      => __( 'Sign up', 'safari-popup-studio' ),
			'form_consent'     => __( 'Yes, send me news and offers by email. I can unsubscribe at any time.', 'safari-popup-studio' ),
			'form_success'     => __( 'Thank you. You are on the list.', 'safari-popup-studio' ),
		);
		$out      = array();

		foreach ( $defaults as $key => $default ) {
			$out[ substr( $key, 5 ) ] = '' !== $popup[ $key ] ? $popup[ $key ] : $default;
		}

		$out['name_label']   = __( 'First name', 'safari-popup-studio' );
		$out['invalid']      = __( 'Please enter a valid email address.', 'safari-popup-studio' );
		$out['need_consent'] = __( 'Please tick the box to agree.', 'safari-popup-studio' );

		return $out;
	}

	/**
	 * The email sign-up form.
	 *
	 * The editor's preview sits inside the editor's own form, and forms cannot
	 * nest, so there the sign-up form is a plain element whose fields have no
	 * names (nothing of it is sent when the popup is saved).
	 *
	 * @since 1.1.0
	 *
	 * @param array  $popup   Popup settings.
	 * @param string $uid     Popup element ID.
	 * @param bool   $preview Editor preview.
	 * @return string
	 */
	private static function form( array $popup, $uid, $preview = false ) {
		$t       = self::form_texts( $popup );
		$privacy = get_privacy_policy_url();
		$tag     = $preview ? 'div' : 'form';
		$name    = static function ( $field ) use ( $preview ) {
			return $preview ? '' : ' name="' . $field . '"';
		};
		$html    = '<' . $tag . ' class="sps__form" data-sps-form data-success="' . esc_attr( $t['success'] ) . '"' . ( $preview ? '' : ' novalidate' ) . '>';

		// Hidden from people; bots that fill every field give themselves away.
		if ( ! $preview ) {
			$html .= '<p class="sps__hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'safari-popup-studio' ) . '<input type="text"' . $name( 'website' ) . ' tabindex="-1" autocomplete="off"></label></p>';
		}

		$html .= '<p class="sps__field sps__field--name"' . ( $popup['form_name'] ? '' : ' hidden' ) . '><label class="sps__label" for="' . esc_attr( $uid ) . '-name">' . esc_html( $t['name_label'] ) . '</label>'
			. '<input class="sps__input" type="text" id="' . esc_attr( $uid ) . '-name"' . $name( 'name' ) . ' autocomplete="given-name" maxlength="100"></p>';

		$html .= '<div class="sps__field sps__field--email"><label class="sps__label" for="' . esc_attr( $uid ) . '-email">' . esc_html( $t['email_label'] ) . '</label>'
			. '<div class="sps__group"><input class="sps__input" type="email" id="' . esc_attr( $uid ) . '-email"' . $name( 'email' ) . ' autocomplete="email" maxlength="190" required aria-describedby="' . esc_attr( $uid ) . '-status" placeholder="' . esc_attr( $t['placeholder'] ) . '">'
			. '<button type="' . ( $preview ? 'button' : 'submit' ) . '" class="sps__cta sps__submit"><span>' . esc_html( $t['button'] ) . '</span>' . self::icon( 'arrow' ) . '</button></div></div>';

		$html .= '<p class="sps__consent"><label><input type="checkbox"' . $name( 'consent' ) . ' value="1" required aria-describedby="' . esc_attr( $uid ) . '-status"> <span><span class="sps__consent-text">' . esc_html( $t['consent'] ) . '</span>'
			. ( $privacy ? ' <a class="sps__privacy" href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'safari-popup-studio' ) . '</a>' : '' )
			. '</span></label></p>';

		$html .= '<p class="sps__status" id="' . esc_attr( $uid ) . '-status" role="status" aria-live="polite"></p>';

		return $html . '</' . $tag . '>';
	}

	/**
	 * The small tab that reopens a closed popup.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $popup Popup settings.
	 * @param string $uid   Popup element ID.
	 * @param string $style CSS custom properties.
	 * @return string
	 */
	private static function teaser( array $popup, $uid, $style ) {
		$text = '' !== $popup['teaser_text'] ? $popup['teaser_text'] : ( '' !== $popup['eyebrow'] ? $popup['eyebrow'] : $popup['headline'] );
		$side = 'corner-left' === $popup['placement'] && Safari_Popup_Manager::is_corner( $popup ) ? 'left' : 'right';

		return '<div class="sps-teaser sps-teaser--' . $side . ' sps--font-' . esc_attr( $popup['font'] ) . '" data-sps-teaser="' . (int) $popup['id'] . '" style="' . esc_attr( $style ) . '" hidden>'
			. '<button type="button" class="sps-teaser__open" aria-controls="' . esc_attr( $uid ) . '">' . esc_html( wp_html_excerpt( $text, 40, '…' ) ) . '</button>'
			. '<button type="button" class="sps-teaser__hide" aria-label="' . esc_attr__( 'Hide this tab', 'safari-popup-studio' ) . '">' . self::icon( 'close' ) . '</button>'
			. '</div>';
	}

	/**
	 * CSS custom properties for a popup's colours and sizes.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return string
	 */
	public static function style_vars( array $popup ) {
		$vars = array(
			'--sps-bg'       => $popup['bg_color'],
			'--sps-text'     => $popup['text_color'],
			'--sps-accent'   => $popup['accent_color'],
			'--sps-on-accent' => $popup['button_text_color'],
			'--sps-label'    => $popup['label_color'],
			'--sps-overlay'  => self::rgba( $popup['overlay_color'], $popup['overlay_opacity'] / 100 ),
			'--sps-width'    => (int) $popup['width'] . 'px',
			'--sps-height'   => $popup['height'] ? (int) $popup['height'] . 'px' : 'auto',
			'--sps-duration' => (int) $popup['duration'] . 'ms',
		);

		$style = '';

		foreach ( $vars as $name => $value ) {
			$style .= $name . ':' . $value . ';';
		}

		return $style;
	}

	/**
	 * The settings the browser script needs.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return array
	 */
	public static function client_config( array $popup ) {
		return array(
			'id'        => (int) $popup['id'],
			'trigger'   => $popup['trigger'],
			'delay'     => (int) $popup['delay'],
			'scroll'    => (int) $popup['scroll'],
			'selector'  => $popup['selector'],
			'frequency' => $popup['frequency'],
			'devices'   => array_values( $popup['devices'] ),
			'priority'  => (int) $popup['priority'],
			'start'     => $popup['start_ts'] ? (int) $popup['start_ts'] * 1000 : 0,
			'end'       => $popup['end_ts'] ? (int) $popup['end_ts'] * 1000 : 0,
			'modal'     => ! Safari_Popup_Manager::is_corner( $popup ),
			'idle'      => (int) $popup['idle'],
			'pages'     => (int) $popup['pages'],
			'siteTime'  => (int) $popup['site_seconds'],
			'exitTouch' => (bool) $popup['exit_mobile'],
			'outside'   => (bool) $popup['close_outside'],
			'autoClose' => (int) $popup['auto_close'],
			'after'     => $popup['after_action'],
			'teaser'    => (bool) $popup['teaser'],
		);
	}

	/**
	 * The close button.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup Popup settings.
	 * @return string
	 */
	private static function close_button( array $popup ) {
		$label = __( 'Close', 'safari-popup-studio' );

		return '<button type="button" class="sps__close" data-sps-close aria-label="' . esc_attr( $label ) . '">'
			. self::icon( 'close' )
			. '<span class="sps__close-text" aria-hidden="true">' . esc_html( $label ) . '</span>'
			. '</button>';
	}

	/**
	 * The photo, its optional link, credit and offer stamp.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup   Popup settings.
	 * @param array $image   Resolved image.
	 * @param bool  $preview Editor preview.
	 * @return string
	 */
	private static function media( array $popup, array $image, $preview ) {
		if ( '' === $image['src'] && ! $preview ) {
			return '';
		}

		$sizes = array(
			'cinematic'   => '(max-width: 680px) 100vw, 520px',
			'fullbleed'   => '(max-width: 680px) 100vw, 900px',
			'split'       => '(max-width: 680px) 100vw, 480px',
			'offer'       => '(max-width: 680px) 100vw, 560px',
			'destination' => '(max-width: 680px) 100vw, 720px',
			'minimal'     => '(max-width: 680px) 100vw, 180px',
			'photo'       => '(max-width: 680px) 100vw, 560px',
		);

		$img = '<img class="sps__img" src="' . esc_url( $image['src'] ) . '"'
			. ( $image['srcset'] ? ' srcset="' . esc_attr( $image['srcset'] ) . '" sizes="' . esc_attr( $sizes[ $popup['template'] ] ) . '"' : '' )
			. ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
			. ' alt="' . esc_attr( $image['alt'] ) . '"'
			. ( $preview ? '' : ' loading="lazy" decoding="async"' )
			. '>';

		$html = '<figure class="sps__media">';

		if ( $popup['image_link'] && ! $preview ) {
			$html .= '<a class="sps__media-link" href="' . esc_url( $popup['image_link'] ) . '" data-sps-click tabindex="-1">' . $img . '</a>';
		} else {
			$html .= $img;
		}

		if ( $preview || ( 'offer' === $popup['template'] && '' !== $popup['offer_label'] ) ) {
			$html .= '<p class="sps__badge"><strong>' . esc_html( $popup['offer_label'] ) . '</strong>'
				. '<span>' . esc_html( $popup['offer_note'] ) . '</span></p>';
		}

		if ( $preview || ( $popup['show_credit'] && '' !== $image['credit'] ) ) {
			$hidden = $preview && ( ! $popup['show_credit'] || '' === $image['credit'] ) ? ' hidden' : '';
			$html  .= '<figcaption class="sps__credit"' . $hidden . '>' . esc_html( $image['credit'] ) . '</figcaption>';
		}

		return $html . '</figure>';
	}

	/**
	 * Up to three "Label: value" facts for the destination layout.
	 *
	 * @since 1.0.0
	 *
	 * @param string $facts   One fact per line.
	 * @param bool   $preview Editor preview.
	 * @return string
	 */
	public static function facts( $facts, $preview = false ) {
		$items = array();

		foreach ( array_slice( array_filter( array_map( 'trim', explode( "\n", (string) $facts ) ) ), 0, 3 ) as $line ) {
			$parts   = array_map( 'trim', explode( ':', $line, 2 ) );
			$items[] = '<li>' . ( 2 === count( $parts ) ? '<span>' . esc_html( $parts[0] ) . '</span><strong>' . esc_html( $parts[1] ) . '</strong>' : '<strong>' . esc_html( $parts[0] ) . '</strong>' ) . '</li>';
		}

		if ( ! $items && ! $preview ) {
			return '';
		}

		return '<ul class="sps__facts">' . implode( '', $items ) . '</ul>';
	}

	/**
	 * The button and the secondary link.
	 *
	 * @since 1.0.0
	 *
	 * @param array $popup   Popup settings.
	 * @param bool  $preview Editor preview.
	 * @return string
	 */
	private static function actions( array $popup, $preview ) {
		$html = '';

		if ( $preview || ( ! $popup['form'] && '' !== $popup['cta_label'] && '' !== $popup['cta_url'] ) ) {
			$target = $popup['cta_new_tab'] ? ' target="_blank" rel="noopener"' : '';
			$html  .= '<a class="sps__cta" href="' . esc_url( $popup['cta_url'] ? $popup['cta_url'] : '#' ) . '" data-sps-click' . $target . '>'
				. '<span>' . esc_html( $popup['cta_label'] ) . '</span>' . self::icon( 'arrow' ) . '</a>';
		}

		if ( $preview || ( '' !== $popup['secondary_label'] && '' !== $popup['secondary_url'] ) ) {
			$html .= '<a class="sps__link" href="' . esc_url( $popup['secondary_url'] ? $popup['secondary_url'] : '#' ) . '" data-sps-click>' . esc_html( $popup['secondary_label'] ) . '</a>';
		}

		return '' === $html ? '' : '<div class="sps__actions">' . $html . '</div>';
	}

	/**
	 * Inline SVG icons (no icon font, no request).
	 *
	 * @since 1.0.0
	 *
	 * @param string $name close|arrow|clock.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
			'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		);

		return '<svg class="sps__icon sps__icon--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Tags allowed in the description.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function inline_tags() {
		return array(
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);
	}

	/**
	 * Hex colour plus opacity to rgba().
	 *
	 * @since 1.0.0
	 *
	 * @param string $hex   #rgb or #rrggbb.
	 * @param float  $alpha 0 to 1.
	 * @return string
	 */
	public static function rgba( $hex, $alpha ) {
		$hex = ltrim( (string) $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			$hex = '000000';
		}

		return sprintf( 'rgba(%d,%d,%d,%s)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), round( (float) $alpha, 2 ) );
	}
}
