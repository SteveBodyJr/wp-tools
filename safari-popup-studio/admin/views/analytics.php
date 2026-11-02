<?php
/**
 * Analytics screen.
 *
 * @package SafariPopupStudio
 *
 * @var int     $days   Period in days (0 = all time).
 * @var int     $only   Popup filter (0 = all).
 * @var array[] $popups All popups.
 * @var array   $totals Totals keyed by popup ID for the period.
 * @var array   $series Daily totals keyed by date.
 */

defined( 'ABSPATH' ) || exit;

$sps_sum = Safari_Popup_Analytics::empty_row();

foreach ( $totals as $sps_popup_id => $sps_row ) {
	if ( $only && $only !== $sps_popup_id ) {
		continue;
	}

	foreach ( $sps_sum as $sps_key => $sps_value ) {
		$sps_sum[ $sps_key ] += $sps_row[ $sps_key ];
	}
}

$sps_periods = array(
	7   => __( 'Last 7 days', 'safari-popup-studio' ),
	30  => __( 'Last 30 days', 'safari-popup-studio' ),
	90  => __( 'Last 90 days', 'safari-popup-studio' ),
	365 => __( 'Last 12 months', 'safari-popup-studio' ),
	0   => __( 'All time', 'safari-popup-studio' ),
);

// Chart geometry: one bar per day, views only (clicks and CTR are in the tooltip and the table).
$sps_max    = max( 1, max( wp_list_pluck( $series, 'impressions' ) ) );
$sps_count  = count( $series );
$sps_w      = 960;
$sps_h      = 220;
$sps_pad_l  = 44;
$sps_pad_b  = 26;
$sps_plot_w = $sps_w - $sps_pad_l - 8;
$sps_plot_h = $sps_h - $sps_pad_b - 10;
$sps_slot   = $sps_plot_w / max( 1, $sps_count );
$sps_bar_w  = max( 1, $sps_slot - 2 );
$sps_step   = (int) max( 1, ceil( $sps_max / 4 ) );
$sps_top    = $sps_step * 4;
$sps_label  = $only && Safari_Popup_Manager::get( $only ) ? Safari_Popup_Manager::get( $only )['name'] : __( 'All popups', 'safari-popup-studio' );
?>
<div class="wrap spsa">
	<h1><?php esc_html_e( 'Popup Analytics', 'safari-popup-studio' ); ?></h1>
	<?php Safari_Popup_Admin::notice(); ?>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( Safari_Popup_Admin::SLUG_STATS ); ?>">
		<div class="tablenav top">
			<div class="alignleft actions">
				<label class="screen-reader-text" for="spsa-popup"><?php esc_html_e( 'Popup', 'safari-popup-studio' ); ?></label>
				<select name="popup" id="spsa-popup">
					<option value="0"><?php esc_html_e( 'All popups', 'safari-popup-studio' ); ?></option>
					<?php foreach ( $popups as $sps_popup ) : ?>
						<option value="<?php echo esc_attr( $sps_popup['id'] ); ?>" <?php selected( $only, $sps_popup['id'] ); ?>><?php echo esc_html( $sps_popup['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="spsa-days"><?php esc_html_e( 'Period', 'safari-popup-studio' ); ?></label>
				<select name="days" id="spsa-days">
					<?php foreach ( $sps_periods as $sps_value => $sps_text ) : ?>
						<option value="<?php echo esc_attr( $sps_value ); ?>" <?php selected( $days, $sps_value ); ?>><?php echo esc_html( $sps_text ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Filter', 'safari-popup-studio' ), '', '', false ); ?>
			</div>
			<br class="clear">
		</div>
	</form>

	<div class="spsa-tiles">
		<div class="spsa-tile"><span><?php esc_html_e( 'Views', 'safari-popup-studio' ); ?></span><strong><?php echo esc_html( number_format_i18n( $sps_sum['impressions'] ) ); ?></strong></div>
		<div class="spsa-tile"><span><?php esc_html_e( 'Clicks', 'safari-popup-studio' ); ?></span><strong><?php echo esc_html( number_format_i18n( $sps_sum['clicks'] ) ); ?></strong></div>
		<div class="spsa-tile"><span><?php esc_html_e( 'Click-through rate', 'safari-popup-studio' ); ?></span><strong><?php echo esc_html( Safari_Popup_Analytics::ctr( $sps_sum['clicks'], $sps_sum['impressions'] ) ); ?></strong></div>
		<div class="spsa-tile"><span><?php esc_html_e( 'Sign-ups', 'safari-popup-studio' ); ?></span><strong><?php echo esc_html( number_format_i18n( $sps_sum['signups'] ) ); ?></strong></div>
		<div class="spsa-tile"><span><?php esc_html_e( 'Closed', 'safari-popup-studio' ); ?></span><strong><?php echo esc_html( number_format_i18n( $sps_sum['closes'] ) ); ?></strong></div>
	</div>
	<p class="description spsa-foot"><?php esc_html_e( 'Counts only; no IP addresses or personal details are stored with them. A view is a popup opening, a click is its button, link or photo, a sign-up is a new address in its form.', 'safari-popup-studio' ); ?></p>

	<section class="spsa-box">
		<h2 class="spsa-box__title">
			<?php
			/* translators: 1: popup name or "All popups", 2: number of days. */
			printf( esc_html__( 'Views per day: %1$s, last %2$d days', 'safari-popup-studio' ), esc_html( $sps_label ), (int) $sps_count );
			?>
		</h2>
		<div class="spsa-chart" id="spsa-chart">
			<svg viewBox="0 0 <?php echo (int) $sps_w; ?> <?php echo (int) $sps_h; ?>" role="img" aria-label="<?php esc_attr_e( 'Bar chart of popup views per day. The same figures are in the table below.', 'safari-popup-studio' ); ?>">
				<?php
				for ( $sps_i = 0; $sps_i <= 4; $sps_i++ ) :
					$sps_y = 10 + $sps_plot_h - ( $sps_plot_h * $sps_i / 4 );
					?>
					<line class="spsa-chart__grid" x1="<?php echo (int) $sps_pad_l; ?>" x2="<?php echo (int) $sps_w; ?>" y1="<?php echo esc_attr( round( $sps_y, 1 ) ); ?>" y2="<?php echo esc_attr( round( $sps_y, 1 ) ); ?>"></line>
					<text class="spsa-chart__axis" x="<?php echo (int) $sps_pad_l - 8; ?>" y="<?php echo esc_attr( round( $sps_y + 4, 1 ) ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( $sps_step * $sps_i ) ); ?></text>
				<?php endfor; ?>
				<?php
				$sps_i = 0;
				foreach ( $series as $sps_day => $sps_row ) :
					$sps_bh  = $sps_row['impressions'] ? max( 2, $sps_plot_h * $sps_row['impressions'] / $sps_top ) : 0;
					$sps_x   = $sps_pad_l + $sps_i * $sps_slot + 1;
					$sps_y   = 10 + $sps_plot_h - $sps_bh;
					$sps_tip = wp_date( get_option( 'date_format' ), ( new DateTimeImmutable( $sps_day . ' 12:00:00', wp_timezone() ) )->getTimestamp() ) . '|' . number_format_i18n( $sps_row['impressions'] ) . '|' . number_format_i18n( $sps_row['clicks'] ) . '|' . Safari_Popup_Analytics::ctr( $sps_row['clicks'], $sps_row['impressions'] );
					$sps_r   = min( 4, $sps_bar_w / 2, $sps_bh );
					?>
					<g class="spsa-chart__day" data-tip="<?php echo esc_attr( $sps_tip ); ?>">
						<rect class="spsa-chart__hit" x="<?php echo esc_attr( round( $sps_x - 1, 2 ) ); ?>" y="10" width="<?php echo esc_attr( round( $sps_slot, 2 ) ); ?>" height="<?php echo (int) $sps_plot_h; ?>"></rect>
						<?php if ( $sps_bh ) : ?>
							<path class="spsa-chart__bar" d="<?php echo esc_attr( sprintf( 'M%1$.2f %2$.2f V%3$.2f Q%1$.2f %4$.2f %5$.2f %4$.2f H%6$.2f Q%7$.2f %4$.2f %7$.2f %3$.2f V%2$.2f Z', $sps_x, 10 + $sps_plot_h, $sps_y + $sps_r, $sps_y, $sps_x + $sps_r, $sps_x + $sps_bar_w - $sps_r, $sps_x + $sps_bar_w ) ); ?>"></path>
						<?php endif; ?>
					</g>
					<?php
					if ( 0 === $sps_i || $sps_count - 1 === $sps_i || ( $sps_count > 14 && 0 === $sps_i % (int) ceil( $sps_count / 6 ) && $sps_i < $sps_count - 3 ) ) :
						?>
						<text class="spsa-chart__axis" x="<?php echo esc_attr( round( $sps_x + $sps_bar_w / 2, 1 ) ); ?>" y="<?php echo (int) $sps_h - 6; ?>" text-anchor="middle"><?php echo esc_html( wp_date( 'j M', ( new DateTimeImmutable( $sps_day . ' 12:00:00', wp_timezone() ) )->getTimestamp() ) ); ?></text>
						<?php
					endif;
					++$sps_i;
				endforeach;
				?>
				<line class="spsa-chart__base" x1="<?php echo (int) $sps_pad_l; ?>" x2="<?php echo (int) $sps_w; ?>" y1="<?php echo (int) ( 10 + $sps_plot_h ); ?>" y2="<?php echo (int) ( 10 + $sps_plot_h ); ?>"></line>
			</svg>
			<div class="spsa-tip" id="spsa-tip" role="status" hidden
				data-views="<?php esc_attr_e( 'Views', 'safari-popup-studio' ); ?>"
				data-clicks="<?php esc_attr_e( 'Clicks', 'safari-popup-studio' ); ?>"
				data-ctr="<?php esc_attr_e( 'CTR', 'safari-popup-studio' ); ?>"></div>
		</div>
		<details class="spsa-details">
			<summary><?php esc_html_e( 'Show the figures as a table', 'safari-popup-studio' ); ?></summary>
			<table class="wp-list-table widefat striped">
				<thead><tr><th><?php esc_html_e( 'Day', 'safari-popup-studio' ); ?></th><th><?php esc_html_e( 'Views', 'safari-popup-studio' ); ?></th><th><?php esc_html_e( 'Clicks', 'safari-popup-studio' ); ?></th><th><?php esc_html_e( 'Sign-ups', 'safari-popup-studio' ); ?></th><th><?php esc_html_e( 'Closed', 'safari-popup-studio' ); ?></th><th><?php esc_html_e( 'CTR', 'safari-popup-studio' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( array_reverse( $series, true ) as $sps_day => $sps_row ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( get_option( 'date_format' ), ( new DateTimeImmutable( $sps_day . ' 12:00:00', wp_timezone() ) )->getTimestamp() ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $sps_row['impressions'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $sps_row['clicks'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $sps_row['signups'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $sps_row['closes'] ) ); ?></td>
							<td><?php echo esc_html( Safari_Popup_Analytics::ctr( $sps_row['clicks'], $sps_row['impressions'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</details>
	</section>

	<section class="spsa-box">
		<h2 class="spsa-box__title"><?php esc_html_e( 'By campaign', 'safari-popup-studio' ); ?></h2>
		<table class="wp-list-table widefat striped spsa-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Campaign', 'safari-popup-studio' ); ?></th>
					<th><?php esc_html_e( 'Popup ID', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'Views', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'Clicks', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'CTR', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'Sign-ups', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'Closed', 'safari-popup-studio' ); ?></th>
					<th class="num"><?php esc_html_e( 'Closed without clicking', 'safari-popup-studio' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $popups ) : ?>
					<tr><td colspan="8"><?php esc_html_e( 'No popups yet.', 'safari-popup-studio' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $popups as $sps_popup ) :
					$sps_row = isset( $totals[ $sps_popup['id'] ] ) ? $totals[ $sps_popup['id'] ] : Safari_Popup_Analytics::empty_row();
					?>
					<tr>
						<td><a href="<?php echo esc_url( Safari_Popup_Admin::url( Safari_Popup_Admin::SLUG_EDIT, array( 'id' => $sps_popup['id'] ) ) ); ?>"><?php echo esc_html( $sps_popup['name'] ); ?></a></td>
						<td><?php echo (int) $sps_popup['id']; ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $sps_row['impressions'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $sps_row['clicks'] ) ); ?></td>
						<td class="num"><?php echo esc_html( Safari_Popup_Analytics::ctr( $sps_row['clicks'], $sps_row['impressions'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $sps_row['signups'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $sps_row['closes'] ) ); ?></td>
						<td class="num"><?php echo esc_html( $sps_row['impressions'] ? number_format_i18n( 100 * $sps_row['closes'] / $sps_row['impressions'], 1 ) . '%' : '–' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>

	<section class="spsa-box">
		<h2 class="spsa-box__title"><?php esc_html_e( 'Clear statistics', 'safari-popup-studio' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-spsa-confirm="clear">
			<input type="hidden" name="action" value="safari_popup_clear_stats">
			<?php wp_nonce_field( 'safari_popup_clear_stats', '_sps_nonce' ); ?>
			<label class="screen-reader-text" for="spsa-clear-popup"><?php esc_html_e( 'Which statistics', 'safari-popup-studio' ); ?></label>
			<select name="popup" id="spsa-clear-popup">
				<option value="0"><?php esc_html_e( 'Every popup', 'safari-popup-studio' ); ?></option>
				<?php foreach ( $popups as $sps_popup ) : ?>
					<option value="<?php echo esc_attr( $sps_popup['id'] ); ?>"><?php echo esc_html( $sps_popup['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Delete statistics', 'safari-popup-studio' ), 'delete', '', false ); ?>
		</form>
	</section>
</div>
