<?php
/**
 * Homepage market snapshot view (presentation only).
 *
 * @var array $snapshot Prepared by CBAH_Public_Widgets::get_snapshot_data().
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cbah_metric_count = count( $snapshot['metrics'] );
?>
<div class="cbah-marketdata-date <?php echo esc_attr( $snapshot['date_class'] ); ?>">
	<span class="dashicons dashicons-clock"></span>
	<?php esc_html_e( 'Data as of:', 'spindle-market-research' ); ?> <strong class="mkt-date"><?php echo esc_html( $snapshot['report_date'] ); ?></strong>
</div>

<div class="cbah-home-snapshot <?php echo esc_attr( $snapshot['context'] . ( $snapshot['has_market_cap'] ? ' cbah-snapshot-has-market-cap' : '' ) ); ?>">
	<div class="cbah-snap-item">
		<span class="cbah-snap-label"><?php esc_html_e( 'NGX All-Share Index', 'spindle-market-research' ); ?></span>
		<span class="cbah-snap-value"><?php echo esc_html( number_format( $snapshot['close'], 2 ) ); ?></span>
		<span class="cbah-snap-change <?php echo esc_attr( $snapshot['asi_color'] ); ?>">
			<span class="dashicons <?php echo esc_attr( $snapshot['asi_icon'] ); ?>"></span>
			<?php echo esc_html( number_format( $snapshot['change_pct'], 2 ) ); ?>%
		</span>
	</div>

	<div class="cbah-snap-item">
		<span class="cbah-snap-label"><?php esc_html_e( 'Top Gainer', 'spindle-market-research' ); ?></span>
		<span class="cbah-snap-value">
			<?php echo esc_html( $snapshot['gainer']['ticker'] ); ?>
			<span class="cbah-snap-price"><?php echo esc_html( $snapshot['gainer']['price'] ); ?></span>
		</span>
		<span class="cbah-snap-change cbah-txt-green">
			<span class="dashicons dashicons-arrow-up-alt2"></span>
			+<?php echo esc_html( $snapshot['gainer']['percentage'] ); ?>%
		</span>
	</div>

	<div class="cbah-snap-item">
		<span class="cbah-snap-label"><?php esc_html_e( 'Top Loser', 'spindle-market-research' ); ?></span>
		<span class="cbah-snap-value">
			<?php echo esc_html( $snapshot['loser']['ticker'] ); ?>
			<span class="cbah-snap-price"><?php echo esc_html( $snapshot['loser']['price'] ); ?></span>
		</span>
		<span class="cbah-snap-change cbah-txt-red">
			<span class="dashicons dashicons-arrow-down-alt2"></span>
			-<?php echo esc_html( $snapshot['loser']['percentage'] ); ?>%
		</span>
	</div>

	<?php if ( $cbah_metric_count > 0 ) : ?>
		<div class="cbah-snap-item cbah-snap-market-metrics cbah-snap-metrics-count-<?php echo esc_attr( $cbah_metric_count ); ?>">
			<span class="cbah-snap-market-title"><?php esc_html_e( 'MARKET TURNOVER & SIZE', 'spindle-market-research' ); ?></span>
			<div class="cbah-snap-metrics-grid">
				<?php foreach ( $snapshot['metrics'] as $cbah_metric ) : ?>
					<div class="cbah-snap-metric-cell">
						<span class="cbah-snap-metric-label"><?php echo esc_html( $cbah_metric['label'] ); ?></span>
						<span class="cbah-snap-metric-value"><?php echo esc_html( $cbah_metric['value'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
