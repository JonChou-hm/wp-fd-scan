<?php
/**
 * Admin: Analytics dashboard.
 *
 * @var string $period      Current period
 * @var array  $stats       Analytics statistics
 * @var array  $daily_data  Daily sales data for chart
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;
?>

<!-- Period Selector -->
<div class="wpcgc-analytics-controls">
	<div class="wpcgc-analytics-range">
		<button type="button" class="wpcgc-range-btn active" data-range="7">7 Days</button>
		<button type="button" class="wpcgc-range-btn" data-range="30">30 Days</button>
		<button type="button" class="wpcgc-range-btn" data-range="90">90 Days</button>
		<button type="button" class="wpcgc-range-btn" data-range="365">1 Year</button>
		
		<div class="wpcgc-custom-range">
			<input type="date" id="wpcgc-date-start" value="<?php echo esc_attr( gmdate( 'Y-m-d', strtotime( '-7 days' ) ) ); ?>" />
			<span>-</span>
			<input type="date" id="wpcgc-date-end" value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" />
			<button type="button" id="wpcgc-apply-range" class="wpcgc-btn-admin primary"><?php esc_html_e( 'Apply', 'wpc-egift-cards' ); ?></button>
		</div>
	</div>
</div>

<!-- KPI Cards -->
<div class="wpcgc-stat-grid">
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--sold">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="12" x="2" y="6" rx="2"/><path d="M12 12h.01"/><path d="M17 12h.01"/><path d="M7 12h.01"/></svg>
		</div>
		<div>
			<span class="wpcgc-stat-label"><?php esc_html_e( 'Cards Sold', 'wpc-egift-cards' ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-sold"><?php echo esc_html( number_format_i18n( $stats['sold_count'] ) ); ?></span>
		</div>
	</div>
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--total">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
		</div>
		<div>
			<span class="wpcgc-stat-label"><?php esc_html_e( 'Total Sold Value', 'wpc-egift-cards' ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-value"><?php echo wp_kses_post( wc_price( $stats['sold_value'] ) ); ?></span>
		</div>
	</div>
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--rate">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg>
		</div>
		<div>
			<span class="wpcgc-stat-label"><?php esc_html_e( 'Redeemed Value', 'wpc-egift-cards' ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-redeemed"><?php echo wp_kses_post( wc_price( $stats['redeemed_value'] ) ); ?></span>
		</div>
	</div>
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--active">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
		</div>
		<div>
			<span class="wpcgc-stat-label"><?php esc_html_e( 'Outstanding Liability', 'wpc-egift-cards' ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-liability"><?php echo wp_kses_post( wc_price( $stats['liability'] ) ); ?></span>
		</div>
	</div>
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--rate">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
		</div>
		<div>
			<span class="wpcgc-stat-label"><?php esc_html_e( 'Redemption Rate', 'wpc-egift-cards' ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-rate"><?php echo esc_html( $stats['redemption_rate'] ); ?>%</span>
		</div>
	</div>
	<div class="wpcgc-stat-card">
		<div class="wpcgc-stat-icon wpcgc-stat-icon--total">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
		</div>
		<div>
			<?php /* translators: %d: number of expired/unused gift cards */ ?>
			<span class="wpcgc-stat-label" id="wpcgc-kpi-breakage-label"><?php printf( esc_html__( 'Breakage (%d cards)', 'wpc-egift-cards' ), intval( $stats['breakage_count'] ) ); ?></span>
			<span class="wpcgc-stat-value" id="wpcgc-kpi-breakage"><?php echo wp_kses_post( wc_price( $stats['breakage_value'] ) ); ?></span>
		</div>
	</div>
</div>

<!-- Chart -->
<div class="wpcgc-card wpcgc-card--chart">
	<div class="wpcgc-card-header">
		<h3><?php esc_html_e( 'Daily Sales', 'wpc-egift-cards' ); ?></h3>
	</div>
	<div class="wpcgc-card-body">
		<div class="wpcgc-chart-container">
			<canvas id="wpcgc-sales-chart" height="300"></canvas>
		</div>
	</div>
</div>
<?php
wp_add_inline_script( 'wpcgc-backend', 'var wpcgcDailyData = ' . wp_json_encode( $daily_data ) . ';', 'before' );
?>
