<?php
/**
 * Settings screen: a standard WordPress form table.
 *
 * @package SafariPopupStudio
 *
 * @var array $settings Site-wide settings.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap spsa">
	<h1><?php esc_html_e( 'Popup Settings', 'safari-popup-studio' ); ?></h1>
	<?php Safari_Popup_Admin::notice(); ?>
	<?php if ( ! has_filter( 'safari_popup_client_ip' ) && ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) : ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'This site is behind a proxy or CDN. Sign-up and statistics limits count requests per visitor address, and here many visitors may share the proxy\'s address. Ask your developer to pass the real address through the safari_popup_client_ip filter.', 'safari-popup-studio' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="safari_popup_settings">
		<?php wp_nonce_field( 'safari_popup_settings', '_sps_nonce' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Popups on the website', 'safari-popup-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Show popups', 'safari-popup-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Turn off to hide every popup at once without changing any of them.', 'safari-popup-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cookie banner', 'safari-popup-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="consent_wait" value="1" <?php checked( $settings['consent_wait'] ); ?>> <?php esc_html_e( 'Wait until the visitor has answered the cookie banner', 'safari-popup-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Popups that open by themselves wait while a cookie banner is on screen. Links and buttons that open a popup are not affected.', 'safari-popup-studio' ); ?></p>
					<p>
						<label for="spsa-consent-selector"><?php esc_html_e( 'Banners to look for (CSS selectors, separated by commas)', 'safari-popup-studio' ); ?></label><br>
						<textarea id="spsa-consent-selector" name="consent_selector" rows="3" class="large-text code"><?php echo esc_textarea( $settings['consent_selector'] ); ?></textarea>
					</p>
					<p class="description"><?php esc_html_e( 'Covers the common cookie plugins and the African Travel Tour theme. Leave empty to restore the list.', 'safari-popup-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="spsa-guard"><?php esc_html_e( 'Quiet time', 'safari-popup-studio' ); ?></label></th>
				<td>
					<input type="number" id="spsa-guard" name="guard" min="0" max="1440" value="<?php echo esc_attr( $settings['guard'] ); ?>" class="small-text"> <?php esc_html_e( 'minutes', 'safari-popup-studio' ); ?>
					<p class="description"><?php esc_html_e( 'After a visitor closes a popup, no other popup opens by itself for this long.', 'safari-popup-studio' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Remember visitors with', 'safari-popup-studio' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Remember visitors with', 'safari-popup-studio' ); ?></legend>
						<label><input type="radio" name="storage" value="local" <?php checked( $settings['storage'], 'local' ); ?>> <?php esc_html_e( 'Browser storage (recommended)', 'safari-popup-studio' ); ?></label><br>
						<label><input type="radio" name="storage" value="cookie" <?php checked( $settings['storage'], 'cookie' ); ?>> <?php esc_html_e( 'Cookies named sps_ and the popup ID', 'safari-popup-studio' ); ?></label>
						<p class="description"><?php esc_html_e( 'Only dates are kept, to apply each popup\'s "how often" setting. Nothing is sent to the server.', 'safari-popup-studio' ); ?></p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'safari-popup-studio' ); ?></th>
				<td>
					<label><input type="checkbox" name="keep_data" value="1" <?php checked( $settings['keep_data'] ); ?>> <?php esc_html_e( 'Keep popups, statistics and sign-ups', 'safari-popup-studio' ); ?></label>
					<p class="description"><?php esc_html_e( 'Deactivating never removes anything.', 'safari-popup-studio' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Changes', 'safari-popup-studio' ) ); ?>
	</form>

	<h2><?php esc_html_e( 'Included photographs', 'safari-popup-studio' ); ?></h2>
	<p><?php esc_html_e( 'From Wikimedia Commons. Credit them on the photo or on a photo-credits page; the licences ask for it, except the public-domain photo.', 'safari-popup-studio' ); ?></p>
	<table class="wp-list-table widefat striped spsa-credits">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Photo', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Credit', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Licence', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Source', 'safari-popup-studio' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( Safari_Popup_Images::library() as $sps_photo ) : ?>
				<tr>
					<td><?php echo esc_html( $sps_photo['title'] ); ?></td>
					<td><?php echo esc_html( $sps_photo['credit'] ); ?></td>
					<td><?php echo esc_html( $sps_photo['license'] ); ?></td>
					<td><a href="<?php echo esc_url( $sps_photo['source'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Wikimedia Commons', 'safari-popup-studio' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
