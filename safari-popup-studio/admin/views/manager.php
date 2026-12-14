<?php
/**
 * Popup manager screen: a standard WordPress list table.
 *
 * @package SafariPopupStudio
 *
 * @var array[] $popups All popups.
 * @var array   $totals 30-day totals keyed by popup ID.
 */

defined( 'ABSPATH' ) || exit;

$sps_templates = Safari_Popup_Manager::templates();
$sps_statuses  = Safari_Popup_Admin::status_labels();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view filter only.
$sps_view   = isset( $_GET['view'] ) && in_array( $_GET['view'], array( 'live', 'off' ), true ) ? sanitize_key( $_GET['view'] ) : 'all';
$sps_counts = array(
	'all'  => count( $popups ),
	'live' => 0,
	'off'  => 0,
);

foreach ( $popups as $sps_popup ) {
	++$sps_counts[ 'live' === Safari_Popup_Manager::status( $sps_popup ) ? 'live' : 'off' ];
}

$sps_shown = array_filter(
	$popups,
	static function ( $popup ) use ( $sps_view ) {
		$live = 'live' === Safari_Popup_Manager::status( $popup );

		return 'all' === $sps_view || ( 'live' === $sps_view ) === $live;
	}
);
$sps_views = array(
	'all'  => __( 'All', 'safari-popup-studio' ),
	'live' => __( 'Live', 'safari-popup-studio' ),
	'off'  => __( 'Not live', 'safari-popup-studio' ),
);
?>
<div class="wrap spsa">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Popups', 'safari-popup-studio' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG_EDIT ) ); ?>"><?php esc_html_e( 'Add New Popup', 'safari-popup-studio' ); ?></a>
	<hr class="wp-header-end">
	<?php Safari_Popup_Admin::notice(); ?>

	<ul class="subsubsub">
		<?php
		$sps_links = array();

		foreach ( $sps_views as $sps_key => $sps_label ) {
			$sps_links[] = sprintf(
				'<li><a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG, 'all' === $sps_key ? array() : array( 'view' => $sps_key ) ) ),
				$sps_key === $sps_view ? ' class="current" aria-current="page"' : '',
				esc_html( $sps_label ),
				esc_html( number_format_i18n( $sps_counts[ $sps_key ] ) )
			);
		}

		echo implode( ' |</li>', $sps_links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		?>
	</ul>

	<table class="wp-list-table widefat fixed striped spsa-popups">
		<thead>
			<tr>
				<th scope="col" class="column-thumb"><span class="screen-reader-text"><?php esc_html_e( 'Photo', 'safari-popup-studio' ); ?></span></th>
				<th scope="col" class="column-primary"><?php esc_html_e( 'Campaign', 'safari-popup-studio' ); ?></th>
				<th scope="col" class="column-status"><?php esc_html_e( 'Status', 'safari-popup-studio' ); ?></th>
				<th scope="col" class="column-rules"><?php esc_html_e( 'Shows', 'safari-popup-studio' ); ?></th>
				<th scope="col" class="column-num"><?php esc_html_e( 'Views', 'safari-popup-studio' ); ?></th>
				<th scope="col" class="column-num"><?php esc_html_e( 'Clicks', 'safari-popup-studio' ); ?></th>
				<th scope="col" class="column-num"><?php esc_html_e( 'Result', 'safari-popup-studio' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $sps_shown ) : ?>
				<tr class="no-items">
					<td colspan="7">
						<?php if ( $popups ) : ?>
							<?php esc_html_e( 'No popups in this view.', 'safari-popup-studio' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'No popups yet.', 'safari-popup-studio' ); ?>
							<a href="<?php echo esc_url( Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG_EDIT ) ); ?>"><?php esc_html_e( 'Create the first one', 'safari-popup-studio' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php
			foreach ( $sps_shown as $sps_popup ) :
				$sps_status = Safari_Popup_Manager::status( $sps_popup );
				$sps_image  = Safari_Popup_Manager::image( $sps_popup );
				$sps_row    = isset( $totals[ $sps_popup['id'] ] ) ? $totals[ $sps_popup['id'] ] : Safari_Popup_Analytics::empty_row();
				$sps_edit   = Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG_EDIT, array( 'id' => $sps_popup['id'] ) );
				?>
				<tr>
					<td class="column-thumb">
						<?php if ( $sps_image['src'] ) : ?>
							<img src="<?php echo esc_url( $sps_image['src'] ); ?>" alt="" width="64" height="44" loading="lazy">
						<?php endif; ?>
					</td>
					<td class="column-primary" data-colname="<?php esc_attr_e( 'Campaign', 'safari-popup-studio' ); ?>">
						<strong><a class="row-title" href="<?php echo esc_url( $sps_edit ); ?>"><?php echo esc_html( $sps_popup['name'] ); ?></a></strong>
						<span class="spsa-sub-line">
							<?php
							/* translators: 1: layout name, 2: priority number. */
							echo esc_html( sprintf( __( '%1$s · priority %2$d', 'safari-popup-studio' ), $sps_templates[ $sps_popup['template'] ]['name'], (int) $sps_popup['priority'] ) );
							?>
						</span>
						<div class="row-actions">
							<span class="edit"><a href="<?php echo esc_url( $sps_edit ); ?>"><?php esc_html_e( 'Edit', 'safari-popup-studio' ); ?></a> | </span>
							<span class="view"><a href="<?php echo esc_url( Safari_Popup_Admin::preview_url( $sps_popup['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'safari-popup-studio' ); ?></a> | </span>
							<span class="toggle"><a href="<?php echo esc_url( Safari_Popup_Admin::action_url( 'toggle', $sps_popup['id'] ) ); ?>"><?php echo $sps_popup['active'] ? esc_html__( 'Switch off', 'safari-popup-studio' ) : esc_html__( 'Switch on', 'safari-popup-studio' ); ?></a> | </span>
							<span class="stats"><a href="<?php echo esc_url( Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG_STATS, array( 'popup' => $sps_popup['id'] ) ) ); ?>"><?php esc_html_e( 'Statistics', 'safari-popup-studio' ); ?></a> | </span>
							<span class="duplicate"><a href="<?php echo esc_url( Safari_Popup_Admin::action_url( 'duplicate', $sps_popup['id'] ) ); ?>"><?php esc_html_e( 'Duplicate', 'safari-popup-studio' ); ?></a> | </span>
							<span class="trash"><a class="submitdelete" data-spsa-confirm="delete" href="<?php echo esc_url( Safari_Popup_Admin::action_url( 'delete', $sps_popup['id'] ) ); ?>"><?php esc_html_e( 'Delete', 'safari-popup-studio' ); ?></a></span>
						</div>
						<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Show more details', 'safari-popup-studio' ); ?></span></button>
					</td>
					<td class="column-status" data-colname="<?php esc_attr_e( 'Status', 'safari-popup-studio' ); ?>">
						<span class="spsa-state spsa-state--<?php echo esc_attr( $sps_status ); ?>"><?php echo esc_html( $sps_statuses[ $sps_status ] ); ?></span>
						<?php if ( $sps_popup['end_ts'] && 'expired' !== $sps_status ) : ?>
							<span class="spsa-sub-line">
								<?php
								/* translators: %s: end date. */
								echo esc_html( sprintf( __( 'until %s', 'safari-popup-studio' ), wp_date( get_option( 'date_format' ), $sps_popup['end_ts'] ) ) );
								?>
							</span>
						<?php endif; ?>
					</td>
					<td class="column-rules" data-colname="<?php esc_attr_e( 'Shows', 'safari-popup-studio' ); ?>">
						<?php echo esc_html( Safari_Popup_Admin::where_summary( $sps_popup ) ); ?>
						<span class="spsa-sub-line"><?php echo esc_html( Safari_Popup_Admin::trigger_summary( $sps_popup ) . ' · ' . Safari_Popup_Admin::frequency_labels()[ $sps_popup['frequency'] ] ); ?></span>
					</td>
					<td class="column-num" data-colname="<?php esc_attr_e( 'Views', 'safari-popup-studio' ); ?>"><?php echo esc_html( number_format_i18n( $sps_row['impressions'] ) ); ?></td>
					<td class="column-num" data-colname="<?php esc_attr_e( 'Clicks', 'safari-popup-studio' ); ?>"><?php echo esc_html( number_format_i18n( $sps_row['clicks'] ) ); ?></td>
					<td class="column-num" data-colname="<?php esc_attr_e( 'Result', 'safari-popup-studio' ); ?>">
						<?php if ( $sps_popup['form'] ) : ?>
							<?php
							/* translators: %s: number of sign-ups. */
							echo esc_html( sprintf( _n( '%s sign-up', '%s sign-ups', $sps_row['signups'], 'safari-popup-studio' ), number_format_i18n( $sps_row['signups'] ) ) );
							?>
						<?php else : ?>
							<?php
							/* translators: %s: click-through rate. */
							echo esc_html( sprintf( __( '%s CTR', 'safari-popup-studio' ), Safari_Popup_Analytics::ctr( $sps_row['clicks'], $sps_row['impressions'] ) ) );
							?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description spsa-foot"><?php esc_html_e( 'Figures cover the last 30 days. When several popups could open on the same page, only the one with the highest priority does.', 'safari-popup-studio' ); ?></p>
</div>
