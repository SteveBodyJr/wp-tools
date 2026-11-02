<?php
/**
 * Popup editor screen.
 *
 * @package SafariPopupStudio
 *
 * @var array $popup         Popup settings (id 0 = new).
 * @var array $preview_popup Settings used for the preview.
 * @var array $templates     Layouts.
 * @var array $languages     Site languages.
 */

defined( 'ABSPATH' ) || exit;

$sps_id    = (int) $popup['id'];
$sps_items = Safari_Popup_Admin::rule_items();
$sps_image = Safari_Popup_Manager::image( $popup );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
$sps_tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'layout';
$sps_tabs = array(
	'layout'   => __( 'Layout', 'safari-popup-studio' ),
	'content'  => __( 'Words & links', 'safari-popup-studio' ),
	'photo'    => __( 'Photo', 'safari-popup-studio' ),
	'design'   => __( 'Design', 'safari-popup-studio' ),
	'where'    => __( 'Where', 'safari-popup-studio' ),
	'when'     => __( 'When', 'safari-popup-studio' ),
	'behave'   => __( 'Behaviour', 'safari-popup-studio' ),
	'audience' => __( 'Who', 'safari-popup-studio' ),
);
$sps_tab = isset( $sps_tabs[ $sps_tab ] ) ? $sps_tab : 'layout';

/**
 * Prints a labelled text input.
 *
 * @param string $key   Setting.
 * @param string $label Label.
 * @param array  $popup Settings.
 * @param string $help  Help text.
 * @param string $type  Input type.
 */
$sps_text = static function ( $key, $label, $popup, $help = '', $type = 'text' ) {
	printf(
		'<p class="spsa-field"><label for="sps-%1$s">%2$s</label><input type="%5$s" id="sps-%1$s" name="sps[%1$s]" value="%3$s" class="widefat"%6$s>%4$s</p>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( $popup[ $key ] ),
		$help ? '<span class="spsa-help">' . esc_html( $help ) . '</span>' : '',
		esc_attr( $type ),
		'url' === $type ? ' placeholder="https://"' : ''
	);
};

/**
 * Prints a select.
 *
 * @param string $key     Setting.
 * @param string $label   Label.
 * @param array  $options Value => label.
 * @param array  $popup   Settings.
 * @param string $help    Help text.
 */
$sps_select = static function ( $key, $label, $options, $popup, $help = '' ) {
	echo '<p class="spsa-field"><label for="sps-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select id="sps-' . esc_attr( $key ) . '" name="sps[' . esc_attr( $key ) . ']">';

	foreach ( $options as $value => $text ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $popup[ $key ], (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
	}

	echo '</select>' . ( $help ? '<span class="spsa-help">' . esc_html( $help ) . '</span>' : '' ) . '</p>';
};

/**
 * Prints a range slider with its value.
 *
 * @param string $key   Setting.
 * @param string $label Label.
 * @param int    $min   Minimum.
 * @param int    $max   Maximum.
 * @param int    $step  Step.
 * @param string $unit  Unit shown after the value.
 * @param array  $popup Settings.
 * @param string $help  Help text.
 */
$sps_range = static function ( $key, $label, $min, $max, $step, $unit, $popup, $help = '' ) {
	printf(
		'<p class="spsa-field spsa-field--range"><label for="sps-%1$s">%2$s <output for="sps-%1$s" data-unit="%6$s">%3$s</output></label><input type="range" id="sps-%1$s" name="sps[%1$s]" min="%4$d" max="%5$d" step="%7$d" value="%3$s">%8$s</p>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( $popup[ $key ] ),
		(int) $min,
		(int) $max,
		esc_attr( $unit ),
		(int) $step,
		$help ? '<span class="spsa-help">' . esc_html( $help ) . '</span>' : ''
	);
};

/**
 * Prints a checkbox.
 *
 * @param string $key   Setting.
 * @param string $label Label.
 * @param array  $popup Settings.
 * @param string $help  Help text.
 */
$sps_check = static function ( $key, $label, $popup, $help = '' ) {
	printf(
		'<p class="spsa-field spsa-field--inline"><label><input type="checkbox" name="sps[%1$s]" value="1"%2$s> %3$s</label>%4$s</p>',
		esc_attr( $key ),
		checked( ! empty( $popup[ $key ] ), true, false ),
		esc_html( $label ),
		$help ? '<span class="spsa-help">' . esc_html( $help ) . '</span>' : ''
	);
};

/**
 * Prints a colour picker with its hex field.
 *
 * @param string $key   Setting.
 * @param string $label Label.
 * @param array  $popup Settings.
 */
$sps_color = static function ( $key, $label, $popup ) {
	printf(
		'<div class="spsa-color"><label for="sps-%1$s">%2$s</label><span class="spsa-color__row"><input type="color" id="sps-%1$s" name="sps[%1$s]" value="%3$s"><input type="text" class="spsa-color__hex" value="%3$s" maxlength="7" pattern="#[0-9a-fA-F]{6}" aria-label="%4$s"></span></div>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( $popup[ $key ] ),
		/* translators: %s: colour name. */
		esc_attr( sprintf( __( '%s, hex code', 'safari-popup-studio' ), $label ) )
	);
};
?>
<div class="wrap spsa spsa-editor">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="spsa-form" novalidate>
		<input type="hidden" name="action" value="safari_popup_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( $sps_id ); ?>">
		<input type="hidden" name="sps_tab" value="<?php echo esc_attr( $sps_tab ); ?>" id="spsa-tab-field">
		<?php wp_nonce_field( 'safari_popup_save_' . $sps_id, '_sps_nonce' ); ?>

		<h1 class="wp-heading-inline"><?php echo $sps_id ? esc_html__( 'Edit Popup', 'safari-popup-studio' ) : esc_html__( 'Add New Popup', 'safari-popup-studio' ); ?></h1>
		<?php if ( $sps_id ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( Safari_Popup_Admin::preview_url( $sps_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview on site', 'safari-popup-studio' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php Safari_Popup_Admin::notice(); ?>

		<div class="spsa-titlebar">
			<label class="screen-reader-text" for="sps-name"><?php esc_html_e( 'Campaign name', 'safari-popup-studio' ); ?></label>
			<input type="text" id="sps-name" name="sps_name" value="<?php echo esc_attr( $popup['name'] ); ?>" placeholder="<?php esc_attr_e( 'Campaign name', 'safari-popup-studio' ); ?>" class="spsa-name" required autocomplete="off">
			<label class="spsa-active"><input type="checkbox" name="sps_active" value="1" <?php checked( $popup['active'] ); ?>> <?php esc_html_e( 'Live on the website', 'safari-popup-studio' ); ?></label>
			<?php submit_button( $sps_id ? __( 'Update', 'safari-popup-studio' ) : __( 'Save Popup', 'safari-popup-studio' ), 'primary large', 'submit', false ); ?>
		</div>

		<div class="spsa-editor__grid">
			<div class="spsa-editor__settings">
				<nav class="spsa-tabs nav-tab-wrapper" role="tablist" aria-label="<?php esc_attr_e( 'Popup settings', 'safari-popup-studio' ); ?>">
					<?php foreach ( $sps_tabs as $sps_key => $sps_label ) : ?>
						<button type="button" role="tab" class="spsa-tab nav-tab<?php echo $sps_key === $sps_tab ? ' nav-tab-active' : ''; ?>" id="spsa-tab-<?php echo esc_attr( $sps_key ); ?>" aria-controls="spsa-panel-<?php echo esc_attr( $sps_key ); ?>" aria-selected="<?php echo $sps_key === $sps_tab ? 'true' : 'false'; ?>" data-tab="<?php echo esc_attr( $sps_key ); ?>"><?php echo esc_html( $sps_label ); ?></button>
					<?php endforeach; ?>
				</nav>

				<!-- Layout -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-layout" aria-labelledby="spsa-tab-layout" <?php echo 'layout' === $sps_tab ? '' : 'hidden'; ?>>
					<fieldset class="spsa-templates">
						<legend class="spsa-legend"><?php esc_html_e( 'Choose a layout', 'safari-popup-studio' ); ?></legend>
						<?php foreach ( $templates as $sps_key => $sps_template ) : ?>
							<label class="spsa-template">
								<input type="radio" name="sps[template]" value="<?php echo esc_attr( $sps_key ); ?>" <?php checked( $popup['template'], $sps_key ); ?>>
								<span class="spsa-wire spsa-wire--<?php echo esc_attr( $sps_key ); ?>" aria-hidden="true"><i></i><b></b><b></b><em></em></span>
								<strong><?php echo esc_html( $sps_template['name'] ); ?></strong>
								<span class="spsa-muted"><?php echo esc_html( $sps_template['desc'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="spsa-help"><?php esc_html_e( 'Switching layout sets a suitable width; you can change it under Design.', 'safari-popup-studio' ); ?></p>
				</section>

				<!-- Words & links -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-content" aria-labelledby="spsa-tab-content" <?php echo 'content' === $sps_tab ? '' : 'hidden'; ?>>
					<?php
					$sps_text( 'eyebrow', __( 'Small label above the headline', 'safari-popup-studio' ), $popup, __( 'Short, e.g. DISCOVER TANZANIA. Shown in capitals.', 'safari-popup-studio' ) );
					$sps_text( 'headline', __( 'Headline', 'safari-popup-studio' ), $popup, __( 'For the Safari Destination layout, this is the destination name.', 'safari-popup-studio' ) );
					?>
					<p class="spsa-field">
						<label for="sps-description"><?php esc_html_e( 'Description', 'safari-popup-studio' ); ?></label>
						<textarea id="sps-description" name="sps[description]" rows="4" class="widefat"><?php echo esc_textarea( $popup['description'] ); ?></textarea>
						<span class="spsa-help"><?php esc_html_e( 'One or two sentences. <strong> and <em> are allowed.', 'safari-popup-studio' ); ?></span>
					</p>

					<div class="spsa-only" data-only="offer">
						<h3 class="spsa-sub"><?php esc_html_e( 'Offer', 'safari-popup-studio' ); ?></h3>
						<div class="spsa-cols">
							<?php
							$sps_text( 'offer_label', __( 'Offer stamp', 'safari-popup-studio' ), $popup, __( 'Very short, e.g. 10% off. Leave empty for no stamp.', 'safari-popup-studio' ) );
							$sps_text( 'offer_note', __( 'Under the stamp', 'safari-popup-studio' ), $popup, __( 'e.g. Green season', 'safari-popup-studio' ) );
							?>
						</div>
						<?php $sps_text( 'expiry_text', __( 'Expiry line', 'safari-popup-studio' ), $popup, __( 'e.g. Book by 31 January. To hide the popup itself after a date, use the schedule under When.', 'safari-popup-studio' ) ); ?>
					</div>

					<div class="spsa-only" data-only="destination">
						<h3 class="spsa-sub"><?php esc_html_e( 'Quick facts', 'safari-popup-studio' ); ?></h3>
						<p class="spsa-field">
							<label for="sps-facts"><?php esc_html_e( 'Up to three facts, one per line, as Label: value', 'safari-popup-studio' ); ?></label>
							<textarea id="sps-facts" name="sps[facts]" rows="3" class="widefat" placeholder="<?php esc_attr_e( "Best time: June to October\nKnown for: The Great Migration\nRegion: Northern circuit", 'safari-popup-studio' ); ?>"><?php echo esc_textarea( $popup['facts'] ); ?></textarea>
						</p>
					</div>

					<h3 class="spsa-sub"><?php esc_html_e( 'Main button', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<?php
						$sps_text( 'cta_label', __( 'Button text', 'safari-popup-studio' ), $popup );
						$sps_text( 'cta_url', __( 'Button link', 'safari-popup-studio' ), $popup, '', 'url' );
						?>
					</div>
					<p class="spsa-field spsa-field--inline">
						<label><input type="checkbox" name="sps[cta_new_tab]" value="1" <?php checked( $popup['cta_new_tab'] ); ?>> <?php esc_html_e( 'Open the button link in a new tab', 'safari-popup-studio' ); ?></label>
					</p>

					<h3 class="spsa-sub"><?php esc_html_e( 'Secondary link', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<?php
						$sps_text( 'secondary_label', __( 'Link text', 'safari-popup-studio' ), $popup, __( 'Optional.', 'safari-popup-studio' ) );
						$sps_text( 'secondary_url', __( 'Link address', 'safari-popup-studio' ), $popup, '', 'url' );
						?>
					</div>

					<h3 class="spsa-sub"><?php esc_html_e( 'Email sign-up form', 'safari-popup-studio' ); ?></h3>
					<?php $sps_check( 'form', __( 'Show an email sign-up form instead of the main button', 'safari-popup-studio' ), $popup, __( 'Addresses are kept in WordPress under Safari Popup Studio → Sign-ups, where you can download them as a spreadsheet (CSV).', 'safari-popup-studio' ) ); ?>
					<div class="spsa-form-fields">
						<?php $sps_check( 'form_name', __( 'Also ask for a first name', 'safari-popup-studio' ), $popup ); ?>
						<div class="spsa-cols">
							<?php
							$sps_text( 'form_email_label', __( 'Email field label', 'safari-popup-studio' ), $popup, __( 'Empty = Email address', 'safari-popup-studio' ) );
							$sps_text( 'form_placeholder', __( 'Text inside the field', 'safari-popup-studio' ), $popup, __( 'Empty = Your email address', 'safari-popup-studio' ) );
							$sps_text( 'form_button', __( 'Button text', 'safari-popup-studio' ), $popup, __( 'Empty = Sign up', 'safari-popup-studio' ) );
							$sps_text( 'form_list', __( 'List name (for your own sorting)', 'safari-popup-studio' ), $popup, __( 'Optional, e.g. Newsletter. Shown in the download.', 'safari-popup-studio' ) );
							?>
						</div>
						<?php
						$sps_text( 'form_consent', __( 'Consent tick box wording', 'safari-popup-studio' ), $popup, __( 'Visitors must tick it. Empty = Yes, send me news and offers by email. I can unsubscribe at any time. A link to your privacy policy is added when one is set under Settings → Privacy.', 'safari-popup-studio' ) );
						$sps_text( 'form_success', __( 'Thank-you message', 'safari-popup-studio' ), $popup, __( 'Empty = Thank you. You are on the list.', 'safari-popup-studio' ) );
						?>
					</div>
				</section>

				<!-- Photo -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-photo" aria-labelledby="spsa-tab-photo" <?php echo 'photo' === $sps_tab ? '' : 'hidden'; ?>>
					<input type="hidden" name="sps[image_id]" id="sps-image_id" value="<?php echo esc_attr( $popup['image_id'] ); ?>">
					<div class="spsa-media">
						<div class="spsa-media__current">
							<img id="spsa-media-thumb" src="<?php echo esc_url( $sps_image['src'] ); ?>" alt="" <?php echo $sps_image['src'] ? '' : 'hidden'; ?>>
						</div>
						<div>
							<button type="button" class="button" id="spsa-media-pick"><?php esc_html_e( 'Choose from Media Library', 'safari-popup-studio' ); ?></button>
							<button type="button" class="button-link button-link-delete" id="spsa-media-clear" <?php echo $popup['image_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove library photo', 'safari-popup-studio' ); ?></button>
							<p class="spsa-help"><?php esc_html_e( 'Use a landscape photo at least 1600 pixels wide. A Media Library photo replaces the included photo below.', 'safari-popup-studio' ); ?></p>
						</div>
					</div>

					<fieldset class="spsa-bundled">
						<legend class="spsa-legend"><?php esc_html_e( 'Or use an included photo', 'safari-popup-studio' ); ?></legend>
						<p class="spsa-help"><?php esc_html_e( 'Licensed Tanzania photographs from Wikimedia Commons. Most of their licences ask for the photographer to be credited: switch on "Show photo credit" below, or list the photo on a photo-credits page of your site (Settings here shows each photo\'s credit and licence).', 'safari-popup-studio' ); ?></p>
						<div class="spsa-bundled__grid">
							<?php foreach ( Safari_Popup_Images::library() as $sps_key => $sps_photo ) : ?>
								<?php $sps_full = Safari_Popup_Images::get( $sps_key ); ?>
								<label class="spsa-photo">
									<input type="radio" name="sps[image_bundled]" value="<?php echo esc_attr( $sps_key ); ?>" <?php checked( $popup['image_bundled'], $sps_key ); ?>>
									<img src="<?php echo esc_url( $sps_full['thumb'] ); ?>" alt="" loading="lazy">
									<span><?php echo esc_html( $sps_photo['title'] ); ?><small><?php echo esc_html( $sps_photo['license'] ); ?></small></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<?php
					$sps_select(
						'image_position',
						__( 'Keep in view when cropped', 'safari-popup-studio' ),
						array(
							'center' => __( 'Centre', 'safari-popup-studio' ),
							'top'    => __( 'Top', 'safari-popup-studio' ),
							'bottom' => __( 'Bottom', 'safari-popup-studio' ),
							'left'   => __( 'Left', 'safari-popup-studio' ),
							'right'  => __( 'Right', 'safari-popup-studio' ),
						),
						$popup
					);
					$sps_text( 'image_alt', __( 'Alt text (describes the photo)', 'safari-popup-studio' ), $popup, __( 'Leave empty to use the photo\'s own alt text.', 'safari-popup-studio' ) );
					$sps_text( 'image_link', __( 'Photo click link', 'safari-popup-studio' ), $popup, __( 'Optional. Clicking the photo goes here.', 'safari-popup-studio' ), 'url' );
					$sps_text( 'image_credit', __( 'Photo credit', 'safari-popup-studio' ), $popup, __( 'Leave empty to use the included photo\'s licence line or the Media Library caption.', 'safari-popup-studio' ) );
					?>
					<p class="spsa-field spsa-field--inline">
						<label><input type="checkbox" name="sps[show_credit]" value="1" <?php checked( $popup['show_credit'] ); ?>> <?php esc_html_e( 'Show photo credit on the photo', 'safari-popup-studio' ); ?></label>
					</p>
				</section>

				<!-- Design -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-design" aria-labelledby="spsa-tab-design" <?php echo 'design' === $sps_tab ? '' : 'hidden'; ?>>
					<h3 class="spsa-sub spsa-sub--first"><?php esc_html_e( 'Colours', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-presets" role="group" aria-label="<?php esc_attr_e( 'Colour sets', 'safari-popup-studio' ); ?>">
						<?php foreach ( Safari_Popup_Admin::color_presets() as $sps_key => $sps_preset ) : ?>
							<button type="button" class="spsa-preset" data-preset="<?php echo esc_attr( $sps_key ); ?>" title="<?php echo esc_attr( $sps_preset['name'] ); ?>">
								<span class="spsa-preset__swatch" aria-hidden="true"><i style="background:<?php echo esc_attr( $sps_preset['colors']['bg_color'] ); ?>"></i><i style="background:<?php echo esc_attr( $sps_preset['colors']['text_color'] ); ?>"></i><i style="background:<?php echo esc_attr( $sps_preset['colors']['accent_color'] ); ?>"></i><i style="background:<?php echo esc_attr( $sps_preset['colors']['label_color'] ); ?>"></i></span>
								<span><?php echo esc_html( $sps_preset['name'] ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
					<p class="spsa-help"><?php esc_html_e( 'A colour set fills in all six colours below; adjust any of them afterwards.', 'safari-popup-studio' ); ?></p>
					<div class="spsa-colors">
						<?php
						$sps_color( 'bg_color', __( 'Background', 'safari-popup-studio' ), $popup );
						$sps_color( 'text_color', __( 'Text', 'safari-popup-studio' ), $popup );
						$sps_color( 'accent_color', __( 'Button', 'safari-popup-studio' ), $popup );
						$sps_color( 'button_text_color', __( 'Button text', 'safari-popup-studio' ), $popup );
						$sps_color( 'label_color', __( 'Small label & details', 'safari-popup-studio' ), $popup );
						$sps_color( 'overlay_color', __( 'Page dimming', 'safari-popup-studio' ), $popup );
						?>
					</div>
					<p class="spsa-contrast" id="spsa-contrast" hidden></p>
					<?php $sps_range( 'overlay_opacity', __( 'Page dimming strength', 'safari-popup-studio' ), 0, 90, 5, '%', $popup ); ?>

					<h3 class="spsa-sub"><?php esc_html_e( 'Type', 'safari-popup-studio' ); ?></h3>
					<?php
					$sps_select(
						'font',
						__( 'Typography', 'safari-popup-studio' ),
						array(
							'editorial'  => __( 'Editorial: serif headline, clean text', 'safari-popup-studio' ),
							'classic'    => __( 'Classic: serif throughout', 'safari-popup-studio' ),
							'modern'     => __( 'Modern: sans-serif throughout', 'safari-popup-studio' ),
							'montserrat' => __( 'Montserrat: bold headline, spaced capitals', 'safari-popup-studio' ),
							'inherit'    => __( 'Use my theme\'s fonts', 'safari-popup-studio' ),
						),
						$popup,
						__( 'Editorial, Classic and Modern use fonts already on the visitor\'s device. Montserrat comes with the plugin and is downloaded only when chosen (about 38 KB).', 'safari-popup-studio' )
					);
					?>

					<h3 class="spsa-sub"><?php esc_html_e( 'Style', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<?php
						$sps_select(
							'button_style',
							__( 'Button', 'safari-popup-studio' ),
							array(
								'auto'    => __( 'Layout default', 'safari-popup-studio' ),
								'solid'   => __( 'Solid', 'safari-popup-studio' ),
								'outline' => __( 'Outline', 'safari-popup-studio' ),
								'text'    => __( 'Underlined text', 'safari-popup-studio' ),
							),
							$popup
						);
						$sps_select(
							'frame',
							__( 'Frame', 'safari-popup-studio' ),
							array(
								'none'  => __( 'None', 'safari-popup-studio' ),
								'line'  => __( 'Fine line inside the edge', 'safari-popup-studio' ),
								'mount' => __( 'Wide border, like a photo mount', 'safari-popup-studio' ),
							),
							$popup
						);
						$sps_select(
							'tone',
							__( 'Photo tone', 'safari-popup-studio' ),
							array(
								'natural' => __( 'Natural', 'safari-popup-studio' ),
								'warm'    => __( 'Warm, like evening light', 'safari-popup-studio' ),
								'soft'    => __( 'Soft and muted', 'safari-popup-studio' ),
								'mono'    => __( 'Black and white', 'safari-popup-studio' ),
							),
							$popup
						);
						$sps_select(
							'align',
							__( 'Text alignment', 'safari-popup-studio' ),
							array(
								'start'  => __( 'Left', 'safari-popup-studio' ),
								'center' => __( 'Centred', 'safari-popup-studio' ),
							),
							$popup
						);
						$sps_select(
							'shadow',
							__( 'Shadow', 'safari-popup-studio' ),
							array(
								'soft'   => __( 'Soft', 'safari-popup-studio' ),
								'strong' => __( 'Strong', 'safari-popup-studio' ),
								'none'   => __( 'None', 'safari-popup-studio' ),
							),
							$popup
						);
						?>
					</div>
					<?php $sps_check( 'blur', __( 'Blur the page behind a centred popup', 'safari-popup-studio' ), $popup ); ?>

					<h3 class="spsa-sub"><?php esc_html_e( 'Size', 'safari-popup-studio' ); ?></h3>
					<?php
					$sps_range( 'width', __( 'Width', 'safari-popup-studio' ), 320, 1200, 10, 'px', $popup );
					$sps_range( 'height', __( 'Height', 'safari-popup-studio' ), 0, 900, 10, 'px', $popup, __( 'Leave at 0 to fit the content. On phones the height always fits the content.', 'safari-popup-studio' ) );
					?>
					<div class="spsa-only" data-only="minimal photo">
						<?php
						$sps_select(
							'placement',
							__( 'Placement', 'safari-popup-studio' ),
							array(
								'center'      => __( 'Centre of the screen, page dimmed', 'safari-popup-studio' ),
								'corner'      => __( 'Bottom right corner, page stays usable', 'safari-popup-studio' ),
								'corner-left' => __( 'Bottom left corner, page stays usable', 'safari-popup-studio' ),
							),
							$popup
						);
						?>
					</div>

					<h3 class="spsa-sub"><?php esc_html_e( 'Motion & close button', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<?php
						$sps_select(
							'animation',
							__( 'Entrance', 'safari-popup-studio' ),
							array(
								'rise'  => __( 'Rise gently', 'safari-popup-studio' ),
								'fade'  => __( 'Fade', 'safari-popup-studio' ),
								'zoom'  => __( 'Settle in (soft zoom)', 'safari-popup-studio' ),
								'slide' => __( 'Slide in from the side', 'safari-popup-studio' ),
								'drop'  => __( 'Drop in from above', 'safari-popup-studio' ),
								'none'  => __( 'None', 'safari-popup-studio' ),
							),
							$popup
						);
						$sps_select(
							'close_style',
							__( 'Close button', 'safari-popup-studio' ),
							array(
								'light'   => __( 'Light square', 'safari-popup-studio' ),
								'dark'    => __( 'Dark square', 'safari-popup-studio' ),
								'text'    => __( 'Light pill with the word Close', 'safari-popup-studio' ),
								'minimal' => __( 'Plain X', 'safari-popup-studio' ),
							),
							$popup
						);
						?>
					</div>
					<?php $sps_range( 'duration', __( 'Animation length', 'safari-popup-studio' ), 0, 1500, 50, 'ms', $popup, __( 'Visitors who ask their device for reduced motion get a plain fade.', 'safari-popup-studio' ) ); ?>
				</section>

				<!-- Where -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-where" aria-labelledby="spsa-tab-where" <?php echo 'where' === $sps_tab ? '' : 'hidden'; ?>>
					<fieldset class="spsa-field">
						<legend class="spsa-legend"><?php esc_html_e( 'Show on', 'safari-popup-studio' ); ?></legend>
						<label class="spsa-radio"><input type="radio" name="sps[scope]" value="all" <?php checked( $popup['scope'], 'all' ); ?>> <?php esc_html_e( 'The whole website', 'safari-popup-studio' ); ?></label>
						<label class="spsa-radio"><input type="radio" name="sps[scope]" value="home" <?php checked( $popup['scope'], 'home' ); ?>> <?php esc_html_e( 'The homepage only', 'safari-popup-studio' ); ?></label>
						<label class="spsa-radio"><input type="radio" name="sps[scope]" value="specific" <?php checked( $popup['scope'], 'specific' ); ?>> <?php esc_html_e( 'Only the pages, posts and categories I choose', 'safari-popup-studio' ); ?></label>
					</fieldset>

					<div class="spsa-scope-specific">
						<div class="spsa-cols spsa-cols--3">
							<div><h3 class="spsa-sub"><?php esc_html_e( 'Pages', 'safari-popup-studio' ); ?></h3><?php Safari_Popup_Admin::checklist( 'include_pages', $sps_items['pages'], $popup['include_pages'] ); ?></div>
							<div><h3 class="spsa-sub"><?php esc_html_e( 'Posts', 'safari-popup-studio' ); ?></h3><?php Safari_Popup_Admin::checklist( 'include_posts', $sps_items['posts'], $popup['include_posts'] ); ?></div>
							<div><h3 class="spsa-sub"><?php esc_html_e( 'Categories', 'safari-popup-studio' ); ?></h3><?php Safari_Popup_Admin::checklist( 'include_cats', $sps_items['cats'], $popup['include_cats'] ); ?><p class="spsa-help"><?php esc_html_e( 'The category archive and every post in it.', 'safari-popup-studio' ); ?></p></div>
						</div>
					</div>

					<h3 class="spsa-sub"><?php esc_html_e( 'Never show on', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<div><p class="spsa-legend"><?php esc_html_e( 'Excluded pages', 'safari-popup-studio' ); ?></p><?php Safari_Popup_Admin::checklist( 'exclude_pages', $sps_items['pages'], $popup['exclude_pages'] ); ?></div>
						<div><p class="spsa-legend"><?php esc_html_e( 'Excluded posts', 'safari-popup-studio' ); ?></p><?php Safari_Popup_Admin::checklist( 'exclude_posts', $sps_items['posts'], $popup['exclude_posts'] ); ?></div>
					</div>

					<div class="spsa-note">
						<h3 class="spsa-sub spsa-sub--first"><?php esc_html_e( 'Place it by hand (any theme, block editor or Elementor)', 'safari-popup-studio' ); ?></h3>
						<?php if ( $sps_id ) : ?>
							<p><?php esc_html_e( 'Shortcode: shows this popup on the page where you put it, whatever the rules above say.', 'safari-popup-studio' ); ?></p>
							<p class="spsa-copy"><code>[safari_popup id="<?php echo esc_html( $sps_id ); ?>"]</code> <button type="button" class="button button-small" data-copy='[safari_popup id="<?php echo esc_attr( $sps_id ); ?>"]'><?php esc_html_e( 'Copy', 'safari-popup-studio' ); ?></button></p>
							<p><?php esc_html_e( 'With a button that opens it, and no automatic opening:', 'safari-popup-studio' ); ?></p>
							<p class="spsa-copy"><code>[safari_popup id="<?php echo esc_html( $sps_id ); ?>" button="See the offer" auto="no"]</code></p>
							<p><?php esc_html_e( 'In Elementor, use the Shortcode widget, or set any button\'s link to the address below. Menu links work the same way.', 'safari-popup-studio' ); ?></p>
							<p class="spsa-copy"><code>#safari-popup-<?php echo esc_html( $sps_id ); ?></code> <button type="button" class="button button-small" data-copy="#safari-popup-<?php echo esc_attr( $sps_id ); ?>"><?php esc_html_e( 'Copy', 'safari-popup-studio' ); ?></button></p>
						<?php else : ?>
							<p><?php esc_html_e( 'Save the popup first to get its shortcode.', 'safari-popup-studio' ); ?></p>
						<?php endif; ?>
					</div>
				</section>

				<!-- When -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-when" aria-labelledby="spsa-tab-when" <?php echo 'when' === $sps_tab ? '' : 'hidden'; ?>>
					<?php
					$sps_select(
						'trigger',
						__( 'Open the popup', 'safari-popup-studio' ),
						array(
							'immediate' => __( 'As soon as the page loads', 'safari-popup-studio' ),
							'delay'     => __( 'After a delay', 'safari-popup-studio' ),
							'scroll'    => __( 'After the visitor scrolls part of the page', 'safari-popup-studio' ),
							'element'   => __( 'When a chosen part of the page comes into view', 'safari-popup-studio' ),
							'exit'      => __( 'When the visitor is about to leave', 'safari-popup-studio' ),
							'idle'      => __( 'When the visitor stops doing anything for a while', 'safari-popup-studio' ),
							'return'    => __( 'When the visitor comes back to this browser tab', 'safari-popup-studio' ),
							'pages'     => __( 'After the visitor has looked at several pages', 'safari-popup-studio' ),
							'site_time' => __( 'After some time on the website (across pages)', 'safari-popup-studio' ),
							'selector'  => __( 'Only when something is clicked (CSS selector)', 'safari-popup-studio' ),
						),
						$popup
					);
					?>
					<div class="spsa-only-trigger" data-trigger="delay"><?php $sps_text( 'delay', __( 'Delay in seconds', 'safari-popup-studio' ), $popup, '', 'number' ); ?></div>
					<div class="spsa-only-trigger" data-trigger="scroll"><?php $sps_range( 'scroll', __( 'Scrolled', 'safari-popup-studio' ), 5, 100, 5, '%', $popup ); ?></div>
					<div class="spsa-only-trigger" data-trigger="selector element">
						<?php $sps_text( 'selector', __( 'CSS selector of the element(s)', 'safari-popup-studio' ), $popup, __( 'e.g. .open-offer, #enquire-button or .site-footer. For "comes into view" the popup opens when a quarter of it is on screen. Links to #safari-popup-ID always open it too.', 'safari-popup-studio' ) ); ?>
					</div>
					<div class="spsa-only-trigger" data-trigger="exit">
						<p class="spsa-help"><?php esc_html_e( 'On a computer: when the mouse heads for the tabs or the address bar.', 'safari-popup-studio' ); ?></p>
						<?php $sps_check( 'exit_mobile', __( 'On phones and tablets: when the visitor swipes quickly back up after reading down the page', 'safari-popup-studio' ), $popup ); ?>
					</div>
					<div class="spsa-only-trigger" data-trigger="idle"><?php $sps_text( 'idle', __( 'Seconds without scrolling, typing or moving the mouse', 'safari-popup-studio' ), $popup, __( '5 to 600.', 'safari-popup-studio' ), 'number' ); ?></div>
					<div class="spsa-only-trigger" data-trigger="return"><p class="spsa-help"><?php esc_html_e( 'Opens when the visitor switches back to the website after at least a few seconds in another tab or app. A good moment for a reminder.', 'safari-popup-studio' ); ?></p></div>
					<div class="spsa-only-trigger" data-trigger="pages"><?php $sps_text( 'pages', __( 'Open on this page of the visit', 'safari-popup-studio' ), $popup, __( '2 to 20. Counts the pages of the visit that have a popup on them.', 'safari-popup-studio' ), 'number' ); ?></div>
					<div class="spsa-only-trigger" data-trigger="site_time"><?php $sps_text( 'site_seconds', __( 'Seconds on the website', 'safari-popup-studio' ), $popup, __( '10 to 3600. Counted from the first page of the visit that has a popup on it.', 'safari-popup-studio' ), 'number' ); ?></div>

					<h3 class="spsa-sub"><?php esc_html_e( 'How often', 'safari-popup-studio' ); ?></h3>
					<?php
					$sps_select( 'frequency', __( 'Show it to the same visitor', 'safari-popup-studio' ), Safari_Popup_Admin::frequency_labels(), $popup, __( 'Remembered in the visitor\'s browser only. Opening it by click always works.', 'safari-popup-studio' ) );
					?>

					<h3 class="spsa-sub"><?php esc_html_e( 'Schedule', 'safari-popup-studio' ); ?></h3>
					<div class="spsa-cols">
						<?php
						$sps_text( 'start', __( 'Starts', 'safari-popup-studio' ), $popup, __( 'Empty = straight away.', 'safari-popup-studio' ), 'datetime-local' );
						$sps_text( 'end', __( 'Ends', 'safari-popup-studio' ), $popup, __( 'Empty = no end. Ended popups stop by themselves.', 'safari-popup-studio' ), 'datetime-local' );
						?>
					</div>
					<p class="spsa-help">
						<?php
						/* translators: %s: timezone name. */
						printf( esc_html__( 'Times are in the site\'s timezone: %s (Settings → General).', 'safari-popup-studio' ), '<strong>' . esc_html( wp_timezone_string() ) . '</strong>' );
						?>
					</p>

					<h3 class="spsa-sub"><?php esc_html_e( 'Priority', 'safari-popup-studio' ); ?></h3>
					<?php $sps_text( 'priority', __( 'Priority (1 to 100)', 'safari-popup-studio' ), $popup, __( 'When more than one popup could open on a page, the highest number wins. Only one popup ever shows at a time.', 'safari-popup-studio' ), 'number' ); ?>
				</section>

				<!-- Behaviour -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-behave" aria-labelledby="spsa-tab-behave" <?php echo 'behave' === $sps_tab ? '' : 'hidden'; ?>>
					<h3 class="spsa-sub spsa-sub--first"><?php esc_html_e( 'Closing', 'safari-popup-studio' ); ?></h3>
					<?php $sps_check( 'close_outside', __( 'Close when the visitor clicks outside the popup', 'safari-popup-studio' ), $popup, __( 'The close button and the Escape key always work.', 'safari-popup-studio' ) ); ?>
					<?php $sps_text( 'auto_close', __( 'Close by itself after (seconds)', 'safari-popup-studio' ), $popup, __( '0 = never. It stays open as soon as the visitor points at it, taps it or types in it.', 'safari-popup-studio' ), 'number' ); ?>

					<h3 class="spsa-sub"><?php esc_html_e( 'After the visitor acts', 'safari-popup-studio' ); ?></h3>
					<?php
					$sps_select(
						'after_action',
						__( 'When the visitor clicks the button or signs up', 'safari-popup-studio' ),
						array(
							'frequency' => __( 'Keep following "How often" (under When)', 'safari-popup-studio' ),
							'never'     => __( 'Never open it by itself for that visitor again', 'safari-popup-studio' ),
						),
						$popup
					);
					?>

					<h3 class="spsa-sub"><?php esc_html_e( 'Reopen tab', 'safari-popup-studio' ); ?></h3>
					<?php $sps_check( 'teaser', __( 'After the popup is closed, leave a small tab at the bottom of the screen that reopens it', 'safari-popup-studio' ), $popup, __( 'The tab stays on the following pages until the visitor uses it, hides it with its own ×, or clicks the button.', 'safari-popup-studio' ) ); ?>
					<?php $sps_text( 'teaser_text', __( 'Tab text', 'safari-popup-studio' ), $popup, __( 'Short. Empty = the small label, or the headline.', 'safari-popup-studio' ) ); ?>

					<div class="spsa-note">
						<p><?php esc_html_e( 'Site-wide behaviour, such as waiting for the cookie banner and the quiet time between popups, is under Safari Popup Studio → Settings.', 'safari-popup-studio' ); ?></p>
					</div>
				</section>

				<!-- Who -->
				<section class="spsa-panel" role="tabpanel" id="spsa-panel-audience" aria-labelledby="spsa-tab-audience" <?php echo 'audience' === $sps_tab ? '' : 'hidden'; ?>>
					<fieldset class="spsa-field">
						<legend class="spsa-legend"><?php esc_html_e( 'Devices', 'safari-popup-studio' ); ?></legend>
						<?php
						foreach (
							array(
								'desktop' => __( 'Desktop (wider than 1024 px)', 'safari-popup-studio' ),
								'tablet'  => __( 'Tablet (768 to 1024 px, and touch screens up to 1366 px)', 'safari-popup-studio' ),
								'mobile'  => __( 'Phone (narrower than 768 px)', 'safari-popup-studio' ),
							) as $sps_key => $sps_label
						) :
							?>
							<label class="spsa-radio"><input type="checkbox" name="sps[devices][]" value="<?php echo esc_attr( $sps_key ); ?>" <?php checked( in_array( $sps_key, $popup['devices'], true ) ); ?>> <?php echo esc_html( $sps_label ); ?></label>
						<?php endforeach; ?>
						<span class="spsa-help"><?php esc_html_e( 'With no device ticked the popup never opens by itself.', 'safari-popup-studio' ); ?></span>
					</fieldset>

					<?php
					$sps_select(
						'language',
						__( 'Language', 'safari-popup-studio' ),
						array( '' => __( 'Every language', 'safari-popup-studio' ) ) + $languages,
						$popup,
						__( 'For a site in several languages: duplicate the popup, translate the copy and set each one\'s language. Works with WPML, Polylang and TranslatePress; translators that work on the page (TranslatePress, Beaver Press) also translate a popup set to Every language.', 'safari-popup-studio' )
					);
					?>
				</section>
			</div>

			<aside class="spsa-editor__preview" aria-label="<?php esc_attr_e( 'Live preview', 'safari-popup-studio' ); ?>">
				<div class="spsa-preview">
					<div class="spsa-preview__bar">
						<div class="spsa-seg" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'safari-popup-studio' ); ?>">
							<button type="button" class="button button-small spsa-seg__btn" data-device="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'safari-popup-studio' ); ?></button>
							<button type="button" class="button button-small spsa-seg__btn" data-device="tablet" aria-pressed="false"><?php esc_html_e( 'Tablet', 'safari-popup-studio' ); ?></button>
							<button type="button" class="button button-small spsa-seg__btn" data-device="mobile" aria-pressed="false"><?php esc_html_e( 'Phone', 'safari-popup-studio' ); ?></button>
						</div>
						<button type="button" class="button button-small" id="spsa-replay"><?php esc_html_e( 'Replay', 'safari-popup-studio' ); ?></button>
					</div>
					<div class="spsa-preview__viewport" id="spsa-viewport">
						<div class="spsa-preview__stage" id="spsa-stage" data-device="desktop">
							<div class="spsa-fake" aria-hidden="true"><i></i><b></b><b></b><b></b><span></span><span></span><span></span></div>
							<?php echo Safari_Popup_Renderer::render( $preview_popup, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer. ?>
						</div>
					</div>
					<p class="spsa-help spsa-preview__note"><?php esc_html_e( 'Updates as you type. The page behind is a placeholder; use Preview on site to see it on a real page.', 'safari-popup-studio' ); ?></p>
				</div>
			</aside>
		</div>
	</form>
</div>
