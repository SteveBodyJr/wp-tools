<?php
/**
 * Email sign-ups screen.
 *
 * @package SafariPopupStudio
 *
 * @var int     $only     Popup filter (0 = all).
 * @var int     $paged    Page number.
 * @var int     $per_page Rows per page.
 * @var array   $result   rows + total.
 * @var array   $counts   Sign-ups per popup ID.
 * @var array[] $popups   All popups.
 */

defined( 'ABSPATH' ) || exit;

$sps_names = array();

foreach ( $popups as $sps_popup ) {
	$sps_names[ $sps_popup['id'] ] = $sps_popup['name'];
}

// Sign-ups outlive their popup; deleted campaigns stay selectable.
$sps_choices = $sps_names;

foreach ( array_keys( $counts ) as $sps_popup_id ) {
	if ( ! isset( $sps_choices[ $sps_popup_id ] ) ) {
		/* translators: %d: popup ID. */
		$sps_choices[ $sps_popup_id ] = sprintf( __( 'Deleted campaign #%d', 'safari-popup-studio' ), $sps_popup_id );
	}
}

$sps_pages  = (int) ceil( $result['total'] / $per_page );
$sps_export = wp_nonce_url( add_query_arg( array( 'action' => 'safari_popup_export', 'popup' => $only ), admin_url( 'admin-post.php' ) ), 'safari_popup_export' );
?>
<div class="wrap spsa">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Sign-ups', 'safari-popup-studio' ); ?></h1>
	<?php if ( $result['total'] ) : ?>
		<a class="page-title-action" id="spsa-export" href="<?php echo esc_url( $sps_export ); ?>"><?php esc_html_e( 'Download CSV', 'safari-popup-studio' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php Safari_Popup_Admin::notice(); ?>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( Safari_Popup_Admin::SLUG_SIGNUPS ); ?>">
		<div class="tablenav top">
			<div class="alignleft actions">
				<label class="screen-reader-text" for="spsa-signup-popup"><?php esc_html_e( 'Filter by campaign', 'safari-popup-studio' ); ?></label>
				<select name="popup" id="spsa-signup-popup">
					<option value="0"><?php esc_html_e( 'All campaigns', 'safari-popup-studio' ); ?></option>
					<?php foreach ( $sps_choices as $sps_popup_id => $sps_popup_name ) : ?>
						<option value="<?php echo esc_attr( $sps_popup_id ); ?>" <?php selected( $only, $sps_popup_id ); ?>>
							<?php
							/* translators: 1: campaign name, 2: number of sign-ups. */
							echo esc_html( sprintf( __( '%1$s (%2$s)', 'safari-popup-studio' ), $sps_popup_name, number_format_i18n( isset( $counts[ $sps_popup_id ] ) ? $counts[ $sps_popup_id ] : 0 ) ) );
							?>
						</option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Filter', 'safari-popup-studio' ), '', '', false ); ?>
			</div>
			<div class="tablenav-pages<?php echo $sps_pages > 1 ? '' : ' one-page'; ?>">
				<span class="displaying-num">
					<?php
					/* translators: %s: number of sign-ups. */
					echo esc_html( sprintf( _n( '%s item', '%s items', $result['total'], 'safari-popup-studio' ), number_format_i18n( $result['total'] ) ) );
					?>
				</span>
				<?php if ( $sps_pages > 1 ) : ?>
					<span class="pagination-links">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $sps_pages,
									'prev_text' => '&lsaquo;',
									'next_text' => '&rsaquo;',
								)
							)
						);
						?>
					</span>
				<?php endif; ?>
			</div>
			<br class="clear">
		</div>
	</form>

	<table class="wp-list-table widefat fixed striped spsa-signups">
		<thead>
			<tr>
				<th scope="col" class="column-primary"><?php esc_html_e( 'Email', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'First name', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Campaign', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Language', 'safari-popup-studio' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'safari-popup-studio' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $result['total'] ) : ?>
				<tr class="no-items"><td colspan="5"><?php esc_html_e( 'No sign-ups yet. Turn on the email sign-up form under Words & links in a popup to start collecting them.', 'safari-popup-studio' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $result['rows'] as $sps_row ) : ?>
				<tr>
					<td class="column-primary" data-colname="<?php esc_attr_e( 'Email', 'safari-popup-studio' ); ?>">
						<strong><?php echo esc_html( $sps_row['email'] ); ?></strong>
						<div class="row-actions">
							<span class="trash"><a class="submitdelete" data-spsa-confirm="signup" href="<?php echo esc_url( Safari_Popup_Admin::action_url( 'delete_signup', (int) $sps_row['id'] ) ); ?>"><?php esc_html_e( 'Delete', 'safari-popup-studio' ); ?></a></span>
						</div>
						<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Show more details', 'safari-popup-studio' ); ?></span></button>
					</td>
					<td data-colname="<?php esc_attr_e( 'First name', 'safari-popup-studio' ); ?>"><?php echo esc_html( $sps_row['name'] ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Campaign', 'safari-popup-studio' ); ?>"><?php echo esc_html( $sps_choices[ (int) $sps_row['popup_id'] ] ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Language', 'safari-popup-studio' ); ?>"><?php echo esc_html( $sps_row['lang'] ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Date', 'safari-popup-studio' ); ?>" title="<?php echo esc_attr( $sps_row['consent'] ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $sps_row['created'] . ' UTC' ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<p class="description spsa-foot"><?php esc_html_e( 'Each sign-up keeps the wording the visitor agreed to (hover the date). To remove one person everywhere, use Tools → Erase Personal Data.', 'safari-popup-studio' ); ?></p>

	<?php if ( $result['total'] ) : ?>
		<h2><?php esc_html_e( 'Delete sign-ups', 'safari-popup-studio' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-spsa-confirm="signups">
			<input type="hidden" name="action" value="safari_popup_clear_signups">
			<?php wp_nonce_field( 'safari_popup_clear_signups', '_sps_nonce' ); ?>
			<label class="screen-reader-text" for="spsa-clear-signups"><?php esc_html_e( 'Which sign-ups', 'safari-popup-studio' ); ?></label>
			<select name="popup" id="spsa-clear-signups">
				<option value="0"><?php esc_html_e( 'Every campaign', 'safari-popup-studio' ); ?></option>
				<?php foreach ( $sps_choices as $sps_popup_id => $sps_popup_name ) : ?>
					<option value="<?php echo esc_attr( $sps_popup_id ); ?>"><?php echo esc_html( $sps_popup_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Delete sign-ups', 'safari-popup-studio' ), 'delete', '', false ); ?>
		</form>
	<?php endif; ?>
</div>
