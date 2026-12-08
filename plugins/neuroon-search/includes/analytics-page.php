<?php
/**
 * Analytics Dashboard Subtab
 *
 * Displays search analytics, sync health, and conversion data
 * as a subtab under the Status tab.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

// --- Screen reader heading for heading hierarchy ---
?>
<h2 class="screen-reader-text"><?php esc_html_e('Analytics', 'neuroon-search'); ?></h2>
<?php
// --- Period selection ---
$neuroon_allowed_periods = array(7, 30, 90);
// The period selector and refresh control are rendered below as nonce-signed
// URLs (wp_nonce_url), so verify that nonce before trusting any request input.
$neuroon_nav_nonce_ok = isset($_GET['neuroon_analytics_nonce'])
	&& wp_verify_nonce(
		sanitize_text_field(wp_unslash($_GET['neuroon_analytics_nonce'])),
		'neuroon_analytics'
	);

$neuroon_period = 30;
if ($neuroon_nav_nonce_ok && isset($_GET['period'])) {
	$neuroon_requested_period = absint(wp_unslash($_GET['period']));
	if (in_array($neuroon_requested_period, $neuroon_allowed_periods, true)) {
		$neuroon_period = $neuroon_requested_period;
	}
}

// --- Load collector ---
if (!class_exists('Neuroon_Analytics_Collector')) {
	require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-analytics-collector.php';
}

$neuroon_force_refresh = $neuroon_nav_nonce_ok
	&& isset($_GET['refresh'])
	&& current_user_can('manage_options');

if ($neuroon_force_refresh) {
	$neuroon_api_key_for_cache = function_exists('neuroon_get_api_key') ? neuroon_get_api_key() : '';
	if (!empty($neuroon_api_key_for_cache)) {
		delete_transient('neuroon_shop_info_' . md5($neuroon_api_key_for_cache));
		foreach (array(7, 30, 90) as $neuroon_dd) {
			delete_transient('neuroon_analytics_' . md5($neuroon_api_key_for_cache . '_' . $neuroon_dd));
		}
	}
}

$neuroon_backend_analytics = class_exists('Neuroon_Product_Sync_Manager')
	? Neuroon_Product_Sync_Manager::get_analytics($neuroon_period, $neuroon_force_refresh)
	: null;
$neuroon_has_backend_analytics = is_array($neuroon_backend_analytics) && isset($neuroon_backend_analytics['dailyTrends']);

$neuroon_history_now  = get_option('neuroon_analytics_history', array());
$neuroon_snapshot_key = wp_date('Y-m-d', strtotime('-1 day'));
if ($neuroon_force_refresh || !is_array($neuroon_history_now) || !isset($neuroon_history_now[$neuroon_snapshot_key])) {
	Neuroon_Analytics_Collector::collect_snapshot();
}

$neuroon_stats     = Neuroon_Analytics_Collector::get_period_stats($neuroon_period);
$neuroon_history   = $neuroon_stats['history'];
$neuroon_has_data  = $neuroon_has_backend_analytics || !empty($neuroon_history);

// --- Current shop info for live data ---
$neuroon_shop_info       = null;
$neuroon_products_synced = 0;
$neuroon_products_quota  = 0;
$neuroon_product_percent = 0;
$neuroon_sync_stats      = null;

if (class_exists('Neuroon_Product_Sync_Manager')) {
	$neuroon_shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
	if (!is_wp_error($neuroon_shop_info) && is_array($neuroon_shop_info)) {
		$neuroon_products_synced = isset($neuroon_shop_info['productsCount']) ? (int) $neuroon_shop_info['productsCount'] : 0;
		$neuroon_products_quota  = isset($neuroon_shop_info['maxProducts']) ? (int) $neuroon_shop_info['maxProducts'] : 0;
		$neuroon_product_percent = $neuroon_products_quota > 0 ? round(($neuroon_products_synced / $neuroon_products_quota) * 100) : 0;
	}
}

if (class_exists('Neuroon_Product_Sync_DB')) {
	$neuroon_sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
}

// --- Prepare chart data ---
$neuroon_chart_labels      = array();
$neuroon_chart_searches    = array();
$neuroon_chart_conversions = array();
$neuroon_chart_revenue     = array();

if ($neuroon_has_backend_analytics) {
	foreach ((array) $neuroon_backend_analytics['dailyTrends'] as $neuroon_point) {
		$neuroon_chart_labels[]      = isset($neuroon_point['day']) ? (string) $neuroon_point['day'] : '';
		$neuroon_chart_searches[]    = isset($neuroon_point['searches']) ? (int) $neuroon_point['searches'] : 0;
		$neuroon_chart_conversions[] = isset($neuroon_point['conversions']) ? (int) $neuroon_point['conversions'] : 0;
		$neuroon_chart_revenue[]     = isset($neuroon_point['revenue']) ? (float) $neuroon_point['revenue'] : 0.0;
	}
} else {
	foreach ($neuroon_history as $neuroon_date => $neuroon_entry) {
		$neuroon_chart_labels[]      = (string) $neuroon_date;
		$neuroon_chart_searches[]    = isset($neuroon_entry['searches']) ? (int) $neuroon_entry['searches'] : 0;
		$neuroon_chart_conversions[] = isset($neuroon_entry['conversions']) ? (int) $neuroon_entry['conversions'] : 0;
		$neuroon_chart_revenue[]     = isset($neuroon_entry['revenue']) ? (float) $neuroon_entry['revenue'] : 0.0;
	}
}

// Sync health for doughnut
$neuroon_sync_synced  = $neuroon_sync_stats ? (int) ($neuroon_sync_stats['synced'] ?? 0) : 0;
$neuroon_sync_errors  = $neuroon_sync_stats ? (int) (($neuroon_sync_stats['error'] ?? 0) + ($neuroon_sync_stats['failed'] ?? 0)) : 0;
$neuroon_sync_pending = $neuroon_sync_stats ? (int) (($neuroon_sync_stats['pending'] ?? 0) + ($neuroon_sync_stats['processing'] ?? 0)) : 0;

// --- Conversion totals for period ---
$neuroon_conversion_start = wp_date('Y-m-d', strtotime('-' . $neuroon_period . ' days'));
$neuroon_conversion_end   = wp_date('Y-m-d');
$neuroon_conversion_data  = Neuroon_Analytics_Collector::get_conversion_stats($neuroon_conversion_start, $neuroon_conversion_end);

if ($neuroon_has_backend_analytics && isset($neuroon_backend_analytics['totals'])) {
	$neuroon_total_conversions = isset($neuroon_backend_analytics['totals']['conversions']) ? (int) $neuroon_backend_analytics['totals']['conversions'] : 0;
	$neuroon_total_revenue     = isset($neuroon_backend_analytics['totals']['revenue']) ? (float) $neuroon_backend_analytics['totals']['revenue'] : 0.0;
	$neuroon_has_attributed_revenue = isset($neuroon_backend_analytics['totals']['attributedRevenue']) && is_numeric($neuroon_backend_analytics['totals']['attributedRevenue']);
	$neuroon_attributed_revenue     = $neuroon_has_attributed_revenue ? (float) $neuroon_backend_analytics['totals']['attributedRevenue'] : 0.0;
} else {
	$neuroon_total_conversions = $neuroon_conversion_data['count'];
	$neuroon_total_revenue     = $neuroon_conversion_data['revenue'];
	$neuroon_has_attributed_revenue = false;
	$neuroon_attributed_revenue     = 0.0;
}

// --- Current searches from live API ---
$neuroon_current_searches = 0;
$neuroon_max_searches     = 0;
$neuroon_remaining_searches = null;
$neuroon_searches_reset_at  = null;
$neuroon_monthly_price      = null;
$neuroon_subscription_starts_at = null;
$neuroon_subscription_active    = true;
$neuroon_can_index_products     = true;
$neuroon_verified_at            = null;
if (!is_wp_error($neuroon_shop_info) && is_array($neuroon_shop_info)) {
	$neuroon_current_searches = isset($neuroon_shop_info['searchesUsedThisMonth']) ? (int) $neuroon_shop_info['searchesUsedThisMonth'] : (isset($neuroon_shop_info['searchesThisMonth']) ? (int) $neuroon_shop_info['searchesThisMonth'] : 0);
	$neuroon_max_searches     = isset($neuroon_shop_info['maxSearchesPerMonth']) ? (int) $neuroon_shop_info['maxSearchesPerMonth'] : 0;
	$neuroon_remaining_searches = isset($neuroon_shop_info['remainingSearches']) ? (int) $neuroon_shop_info['remainingSearches'] : null;
	$neuroon_searches_reset_at  = isset($neuroon_shop_info['searchesResetAt']) ? $neuroon_shop_info['searchesResetAt'] : null;
	$neuroon_monthly_price      = isset($neuroon_shop_info['monthlyPrice']) ? (float) $neuroon_shop_info['monthlyPrice'] : null;
	$neuroon_subscription_starts_at = isset($neuroon_shop_info['subscriptionStartsAt']) ? $neuroon_shop_info['subscriptionStartsAt'] : null;
	$neuroon_subscription_active    = isset($neuroon_shop_info['subscriptionActive']) ? (bool) $neuroon_shop_info['subscriptionActive'] : true;
	$neuroon_can_index_products     = isset($neuroon_shop_info['canIndexProducts']) ? (bool) $neuroon_shop_info['canIndexProducts'] : true;
	$neuroon_verified_at            = isset($neuroon_shop_info['verifiedAt']) ? $neuroon_shop_info['verifiedAt'] : null;
}

$neuroon_search_percent     = $neuroon_max_searches > 0 ? (int) round(($neuroon_current_searches / $neuroon_max_searches) * 100) : 0;
$neuroon_search_bar_percent = min(100, $neuroon_search_percent);
$neuroon_search_tier        = '';
if ($neuroon_search_percent >= 90) {
	$neuroon_search_tier = 'is-danger';
} elseif ($neuroon_search_percent >= 75) {
	$neuroon_search_tier = 'is-warning';
}
$neuroon_search_quota_state = '';
if ($neuroon_max_searches > 0 && $neuroon_current_searches >= $neuroon_max_searches) {
	$neuroon_search_quota_state = 'exceeded';
} elseif ($neuroon_search_percent >= 90) {
	$neuroon_search_quota_state = 'near';
}
$neuroon_search_reset_timestamp = !empty($neuroon_searches_reset_at) ? strtotime($neuroon_searches_reset_at) : false;

// --- Trends ---
$neuroon_search_trend     = array_key_exists('searches', $neuroon_stats['trends'] ?? array()) ? $neuroon_stats['trends']['searches'] : null;
$neuroon_conversion_trend = array_key_exists('conversions', $neuroon_stats['trends'] ?? array()) ? $neuroon_stats['trends']['conversions'] : null;

// --- Embed chart data via wp_localize_script ---
wp_localize_script('neuroon-analytics', 'neuroonAnalytics', array(
	'chart_labels'      => $neuroon_chart_labels,
	'locale'            => str_replace('_', '-', determine_locale()),
	'chart_searches'    => $neuroon_chart_searches,
	'chart_conversions' => $neuroon_chart_conversions,
	'sync_health'       => array(
		'synced'  => $neuroon_sync_synced,
		'errors'  => $neuroon_sync_errors,
		'pending' => $neuroon_sync_pending,
	),
	'i18n' => array(
		'searches'    => __('Searches', 'neuroon-search'),
		'conversions' => __('Conversions', 'neuroon-search'),
		'synced'      => __('Synced', 'neuroon-search'),
		'errors'      => __('Errors', 'neuroon-search'),
		'pending'     => __('Pending', 'neuroon-search'),
	),
));

// --- Period selector URL builder ---
$neuroon_period_base_url = add_query_arg(array(
	'page'       => 'neuroon-search',
	'tab'        => 'status',
	'status_tab' => 'analytics',
), admin_url('admin.php'));
?>

<!-- Period Selector -->
<div class="neuroon-analytics-period">
	<?php foreach ($neuroon_allowed_periods as $neuroon_p) :
		$neuroon_is_active = ($neuroon_p === $neuroon_period);
		$neuroon_url = wp_nonce_url(
			add_query_arg('period', $neuroon_p, $neuroon_period_base_url),
			'neuroon_analytics',
			'neuroon_analytics_nonce'
		);
	?>
		<a href="<?php echo esc_url($neuroon_url); ?>"
			class="neuroon-btn-v2 <?php echo $neuroon_is_active ? 'neuroon-btn-v2--primary' : 'neuroon-btn-v2--secondary'; ?> neuroon-btn-v2--sm neuroon-js-loading-on-click"
			<?php if ($neuroon_is_active) : ?>aria-current="page"<?php endif; ?>>
			<?php /* translators: placeholder */ printf(esc_html__('Last %d days', 'neuroon-search'), intval($neuroon_p)); ?>
		</a>
	<?php endforeach; ?>
	<a href="<?php echo esc_url(wp_nonce_url(add_query_arg(array('period' => $neuroon_period, 'refresh' => 1), $neuroon_period_base_url), 'neuroon_analytics', 'neuroon_analytics_nonce')); ?>"
		class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-btn-v2--sm neuroon-analytics-refresh"
		title="<?php esc_attr_e('Refresh data from Neuroon', 'neuroon-search'); ?>">
		<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
		<?php esc_html_e('Refresh', 'neuroon-search'); ?>
	</a>
</div>

<?php if (!$neuroon_subscription_active) : ?>
<div class="neuroon-notice-v2 neuroon-notice-v2--warning neuroon-mb-lg" role="alert" style="display:flex;gap:12px;padding:12px 16px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;margin-bottom:16px;">
	<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
	<div>
		<strong><?php esc_html_e('Inactive subscription', 'neuroon-search'); ?></strong>
		<p class="neuroon-text-muted neuroon-text-sm" style="margin:4px 0 0;">
			<?php esc_html_e('Your plan is not active. Searches and indexing may be limited. Renew from the Neuroon dashboard.', 'neuroon-search'); ?>
		</p>
	</div>
</div>
<?php endif; ?>

<?php if (!$neuroon_can_index_products) : ?>
<div class="neuroon-notice-v2 neuroon-notice-v2--info neuroon-mb-lg" role="status" style="display:flex;gap:12px;padding:12px 16px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;margin-bottom:16px;">
	<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?>
	<div>
		<strong><?php esc_html_e('Product limit reached', 'neuroon-search'); ?></strong>
		<p class="neuroon-text-muted neuroon-text-sm" style="margin:4px 0 0;">
			<?php esc_html_e('You have reached the product limit of your plan. To index more products, upgrade your plan from the Neuroon dashboard.', 'neuroon-search'); ?>
		</p>
	</div>
</div>
<?php endif; ?>

<?php if ('' !== $neuroon_search_quota_state) : ?>
<div class="neuroon-notice-v2 <?php echo 'exceeded' === $neuroon_search_quota_state ? 'neuroon-notice-v2--error' : 'neuroon-notice-v2--warning'; ?> neuroon-mb-lg" role="<?php echo 'exceeded' === $neuroon_search_quota_state ? 'alert' : 'status'; ?>">
	<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
	<div>
		<?php if ('exceeded' === $neuroon_search_quota_state) : ?>
			<strong><?php echo esc_html__('You have used all the searches in your plan this month', 'neuroon-search'); ?></strong>
			<p class="neuroon-text-muted neuroon-text-sm">
				<?php if ($neuroon_search_reset_timestamp) : ?>
					<?php printf(
						/* translators: %s: date when the search counter resets */
						esc_html__('They reset on %s. To keep going without waiting, upgrade your plan.', 'neuroon-search'),
						esc_html(wp_date(neuroon_date_only_format(), $neuroon_search_reset_timestamp))
					); ?>
				<?php else : ?>
					<?php esc_html_e('To keep going without waiting, upgrade your plan.', 'neuroon-search'); ?>
				<?php endif; ?>
			</p>
		<?php else : ?>
			<strong>
				<?php printf(
					/* translators: 1: searches used this month, 2: searches allowed by the plan */
					esc_html__('You are close to the search limit of your plan (%1$s of %2$s).', 'neuroon-search'),
					esc_html(number_format_i18n($neuroon_current_searches)),
					esc_html(number_format_i18n($neuroon_max_searches))
				); ?>
			</strong>
		<?php endif; ?>
		<a href="<?php echo esc_url( neuroon_panel_url( '/dashboard/billing', neuroon_get_api_url() ) ); ?>"
			class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html__('Upgrade Plan', 'neuroon-search'); ?>
			<span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
		</a>
	</div>
</div>
<?php endif; ?>

<?php if (!$neuroon_has_data) : ?>
	<!-- Empty State -->
	<div class="neuroon-empty-v2">
		<div class="neuroon-empty-v2-icon">
			<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('bar-chart-2') ); ?>
		</div>
		<h3 class="neuroon-empty-v2-title"><?php esc_html_e('Analytics will appear after 24 hours', 'neuroon-search'); ?></h3>
		<p class="neuroon-empty-v2-description">
			<?php esc_html_e('Neuroon collects a daily snapshot of your search and sync data. Check back tomorrow to see your first data points.', 'neuroon-search'); ?>
		</p>
	</div>
<?php else : ?>

	<!-- Stat Cards -->
	<div class="neuroon-analytics-stats">
		<!-- Searches -->
		<div class="neuroon-stat-v2">
			<div class="neuroon-stat-v2-value"><?php echo esc_html(number_format_i18n($neuroon_current_searches)); ?></div>
			<div class="neuroon-stat-v2-label"><?php esc_html_e('Searches this month', 'neuroon-search'); ?></div>
			<?php if ($neuroon_max_searches > 0) : ?>
				<div class="neuroon-stat-v2-context neuroon-text-muted neuroon-mt-xs">
					<?php printf(
						/* translators: %s placeholder */
						esc_html__('of %s limit', 'neuroon-search'),
						esc_html(number_format_i18n($neuroon_max_searches))
					); ?>
				</div>
				<div class="neuroon-mt-sm">
					<div class="neuroon-progress-v2 neuroon-progress-v2--sm" aria-hidden="true">
						<div class="neuroon-progress-v2-bar neuroon-quota-bar <?php echo esc_attr($neuroon_search_tier); ?>" style="width:<?php echo esc_attr($neuroon_search_bar_percent); ?>%"></div>
					</div>
				</div>
					<?php if ($neuroon_remaining_searches !== null) : ?>
					<div class="neuroon-text-muted neuroon-text-xs neuroon-mt-xs">
						<?php printf(
							/* translators: %s: count of remaining searches */
							esc_html__('%s searches remaining', 'neuroon-search'),
							esc_html(number_format_i18n($neuroon_remaining_searches))
						); ?>
					</div>
				<?php endif; ?>
				<?php if (!empty($neuroon_searches_reset_at)) : ?>
					<div class="neuroon-text-muted neuroon-text-xs">
						<?php printf(
							/* translators: %s: date when search counter resets */
							esc_html__('Resets on %s', 'neuroon-search'),
							esc_html(wp_date(neuroon_date_only_format(), strtotime($neuroon_searches_reset_at)))
						); ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ($neuroon_search_trend === null) : ?>
				<div class="neuroon-stat-v2-trend is-muted"><?php esc_html_e('No previous period to compare', 'neuroon-search'); ?></div>
			<?php elseif ($neuroon_search_trend != 0) : ?>
				<div class="neuroon-stat-v2-trend <?php echo $neuroon_search_trend > 0 ? 'is-up' : 'is-down'; ?>">
					<span class="screen-reader-text"><?php echo $neuroon_search_trend > 0 ? esc_html__('Increase', 'neuroon-search') : esc_html__('Decrease', 'neuroon-search'); ?></span>
					<?php echo $neuroon_search_trend > 0 ? '+' : ''; ?><?php echo esc_html($neuroon_search_trend); ?>%
					<?php esc_html_e('vs last period', 'neuroon-search'); ?>
				</div>
			<?php endif; ?>
		</div>

		<!-- Products -->
		<div class="neuroon-stat-v2">
			<div class="neuroon-stat-v2-value">
				<?php echo esc_html(number_format_i18n($neuroon_products_synced)); ?><span class="neuroon-text-muted" style="font-size: var(--n-font-md);">/<?php echo esc_html(number_format_i18n($neuroon_products_quota)); ?></span>
			</div>
			<div class="neuroon-stat-v2-label"><?php esc_html_e('Products synced', 'neuroon-search'); ?></div>
			<?php if ($neuroon_products_quota > 0) : ?>
				<div class="neuroon-mt-sm">
					<?php
					$neuroon_quota_tier = $neuroon_product_percent >= 90 ? 'is-danger' : ($neuroon_product_percent >= 75 ? 'is-warning' : '');
					?>
					<div class="neuroon-progress-v2 neuroon-progress-v2--sm" role="progressbar"
					 aria-valuenow="<?php echo esc_attr($neuroon_product_percent); ?>"
					 aria-valuemin="0" aria-valuemax="100"
					 aria-label="<?php esc_attr_e('Products quota usage', 'neuroon-search'); ?>">
						<div class="neuroon-progress-v2-bar neuroon-quota-bar <?php echo esc_attr($neuroon_quota_tier); ?>" style="width:<?php echo esc_attr($neuroon_product_percent); ?>%"></div>
					</div>
					<div class="neuroon-text-muted neuroon-text-xs">
						<?php echo esc_html($neuroon_product_percent); ?>% <?php esc_html_e('used', 'neuroon-search'); ?>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<!-- Conversions -->
		<div class="neuroon-stat-v2">
			<div class="neuroon-stat-v2-value"><?php if (get_option('neuroon_tracking_consent', false)) : ?><?php echo esc_html(number_format_i18n($neuroon_total_conversions)); ?><?php else : ?>&mdash;<?php endif; ?></div>
			<div class="neuroon-stat-v2-label"><?php esc_html_e('Conversions', 'neuroon-search'); ?></div>
				<?php if (!get_option('neuroon_tracking_consent', false)) : ?>
					<div class="notice notice-warning inline">
						<p><?php esc_html_e('Sales tracking is off, so no sale is attributed to search. Turn it on in Settings → Privacy & Tracking.', 'neuroon-search'); ?></p>
						<p>
							<a class="neuroon-link-alone" href="<?php echo esc_url(neuroon_tracking_settings_url()); ?>">
								<?php esc_html_e('Open Privacy & Tracking settings', 'neuroon-search'); ?>
							</a>
						</p>
					</div>
				<?php endif; ?>
			<?php if (get_option('neuroon_tracking_consent', false) && $neuroon_has_attributed_revenue) : ?>
				<div class="neuroon-stat-v2-context neuroon-mt-xs neuroon-text-success" style="font-weight: 600;">
					<?php
					/* translators: %s: attributed revenue of the period with its currency symbol, for example €2,099.14 */
					printf(esc_html__('Attributed revenue: %s', 'neuroon-search'), esc_html(neuroon_format_store_amount($neuroon_attributed_revenue)));
					?>
				</div>
			<?php elseif (get_option('neuroon_tracking_consent', false) && $neuroon_total_revenue > 0) : ?>
				<div class="neuroon-stat-v2-context neuroon-mt-xs neuroon-text-success" style="font-weight: 600;">
					<?php
					/* translators: %s: total value of the attributed orders, with tax and shipping included, with its currency symbol */
					printf(esc_html__('Order value, tax and shipping included: %s', 'neuroon-search'), esc_html(neuroon_format_store_amount($neuroon_total_revenue)));
					?>
				</div>
			<?php endif; ?>
			<?php if (get_option('neuroon_tracking_consent', false)) : ?>
				<div class="neuroon-stat-v2-note neuroon-text-muted neuroon-text-sm"><?php esc_html_e('This figure does not yet deduct refunds or cancellations.', 'neuroon-search'); ?></div>
			<?php endif; ?>
			<?php if ($neuroon_conversion_trend === null) : ?>
				<div class="neuroon-stat-v2-trend is-muted"><?php esc_html_e('No previous period to compare', 'neuroon-search'); ?></div>
			<?php elseif ($neuroon_conversion_trend != 0) : ?>
				<div class="neuroon-stat-v2-trend <?php echo $neuroon_conversion_trend > 0 ? 'is-up' : 'is-down'; ?>">
					<span class="screen-reader-text"><?php echo $neuroon_conversion_trend > 0 ? esc_html__('Increase', 'neuroon-search') : esc_html__('Decrease', 'neuroon-search'); ?></span>
					<?php echo $neuroon_conversion_trend > 0 ? '+' : ''; ?><?php echo esc_html($neuroon_conversion_trend); ?>%
					<?php esc_html_e('vs last period', 'neuroon-search'); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<!-- Main Chart: Searches over time -->
	<div class="neuroon-card-v2">
		<div class="neuroon-card-v2-header">
			<h3 class="neuroon-card-v2-title">
				<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('trending-up') ); ?>
				<?php esc_html_e('Searches over time', 'neuroon-search'); ?>
			</h3>
		</div>
		<div class="neuroon-card-v2-body neuroon-card-v2-body--chart">
			<?php $neuroon_sin_busquedas = 0 === array_sum($neuroon_chart_searches); ?>
			<?php if (!$neuroon_sin_busquedas) : ?>
			<div class="neuroon-chart-container neuroon-chart-container--line">
				<canvas id="neuroon-chart-searches" role="img" aria-label="<?php /* translators: placeholder */ printf(esc_attr__('Line chart showing daily search volume over the last %d days', 'neuroon-search'), intval($neuroon_period)); ?>"></canvas>
			</div>
			<?php else : ?>
				<div class="neuroon-empty-v2">
					<div class="neuroon-empty-v2-icon"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('trending-up') ); ?></div>
					<h4 class="neuroon-empty-v2-title"><?php esc_html_e('No searches yet', 'neuroon-search'); ?></h4>
					<p class="neuroon-empty-v2-description">
						<?php
						printf(
							/* translators: %d: number of days in the reporting period */
							esc_html__('Nobody has searched on your store in the last %d days. The chart will fill in as visitors use the widget.', 'neuroon-search'),
							intval($neuroon_period)
						);
						?>
					</p>
				</div>
			<?php endif; ?>
			<div class="screen-reader-text">
				<?php
				$neuroon_total_searches_sum = array_sum($neuroon_chart_searches);
				$neuroon_avg_searches_day = count($neuroon_chart_searches) > 0 ? round($neuroon_total_searches_sum / count($neuroon_chart_searches)) : 0;
				printf(
					/* translators: 1: value, 2: value */
					esc_html__('Total searches: %1$s. Average per day: %2$s.', 'neuroon-search'),
					esc_html(number_format_i18n($neuroon_total_searches_sum)),
					esc_html(number_format_i18n($neuroon_avg_searches_day))
				);
				?>
			</div>
		</div>
	</div>

	<!-- Side-by-side Charts -->
	<div class="neuroon-analytics-charts-row">
		<!-- Sync Health Doughnut -->
		<div class="neuroon-card-v2">
			<div class="neuroon-card-v2-header">
				<h3 class="neuroon-card-v2-title">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('pie-chart') ); ?>
					<?php esc_html_e('Sync Health', 'neuroon-search'); ?>
				</h3>
			</div>
			<div class="neuroon-card-v2-body neuroon-card-v2-body--center">
				<div class="neuroon-sync-health-wrap">
					<div class="neuroon-chart-container neuroon-chart-container--doughnut" id="neuroon-sync-health-container">
						<canvas id="neuroon-chart-sync-health" role="img" aria-label="<?php esc_attr_e('Doughnut chart showing sync health: synced, errors, and pending products', 'neuroon-search'); ?>"></canvas>
						<div id="neuroon-sync-health-empty" class="neuroon-empty-v2" style="display: none;">
							<div class="neuroon-empty-v2-icon"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('pie-chart') ); ?></div>
							<p class="neuroon-empty-v2-description"><?php esc_html_e('No sync data yet', 'neuroon-search'); ?></p>
							<p class="neuroon-empty-v2-description">
								<?php esc_html_e('Send your products to Neuroon and check that tracking is enabled.', 'neuroon-search'); ?>
							</p>
							<a class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm"
								href="<?php echo esc_url( admin_url( 'admin.php?page=neuroon-search&tab=sync' ) ); ?>">
								<?php esc_html_e( 'Send products', 'neuroon-search' ); ?>
							</a>
							<a class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm"
								href="<?php echo esc_url( admin_url( 'admin.php?page=neuroon-search&tab=config' ) ); ?>">
								<?php esc_html_e( 'Privacy & Tracking settings', 'neuroon-search' ); ?>
							</a>
						</div>
					</div>
					<ul class="neuroon-chart-legend" aria-hidden="true">
						<li><span class="neuroon-chart-legend-dot" style="background:var(--n-success);"></span><?php esc_html_e('Synced', 'neuroon-search'); ?></li>
						<li><span class="neuroon-chart-legend-dot" style="background:var(--n-error);"></span><?php esc_html_e('Errors', 'neuroon-search'); ?></li>
						<li><span class="neuroon-chart-legend-dot" style="background:var(--n-warning);"></span><?php esc_html_e('Pending', 'neuroon-search'); ?></li>
					</ul>
				</div>
				<div class="screen-reader-text">
					<?php printf(
						/* translators: 1: value, 2: value, 3: value */
						esc_html__('Synced: %1$s. Errors: %2$s. Pending: %3$s.', 'neuroon-search'),
						esc_html(number_format_i18n($neuroon_sync_synced)),
						esc_html(number_format_i18n($neuroon_sync_errors)),
						esc_html(number_format_i18n($neuroon_sync_pending))
					); ?>
				</div>
			</div>
		</div>

		<!-- Conversions Bar Chart -->
		<div class="neuroon-card-v2">
			<div class="neuroon-card-v2-header">
				<h3 class="neuroon-card-v2-title">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('shopping-cart') ); ?>
					<?php esc_html_e('Daily Conversions', 'neuroon-search'); ?>
				</h3>
			</div>
			<div class="neuroon-card-v2-body neuroon-card-v2-body--chart">
				<div class="neuroon-chart-container neuroon-chart-container--bar">
					<canvas id="neuroon-chart-conversions" role="img" aria-label="<?php /* translators: placeholder */ printf(esc_attr__('Bar chart showing daily conversions over the last %d days', 'neuroon-search'), intval($neuroon_period)); ?>"></canvas>
				</div>
				<?php if (get_option('neuroon_tracking_consent', false)) : ?>
				<div class="screen-reader-text">
					<?php if ($neuroon_has_attributed_revenue) : ?>
						<?php printf(
							/* translators: 1: total conversions count, 2: attributed revenue with its currency symbol */
							esc_html__('Total conversions: %1$s. Attributed revenue: %2$s.', 'neuroon-search'),
							esc_html(number_format_i18n($neuroon_total_conversions)),
							esc_html(neuroon_format_store_amount($neuroon_attributed_revenue))
						); ?>
					<?php else : ?>
						<?php printf(
							/* translators: 1: total conversions count, 2: order value with tax and shipping included, with its currency symbol */
							esc_html__('Total conversions: %1$s. Order value, tax and shipping included: %2$s.', 'neuroon-search'),
							esc_html(number_format_i18n($neuroon_total_conversions)),
							esc_html(neuroon_format_store_amount($neuroon_total_revenue))
						); ?>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</div>

<?php endif; ?>

<!-- CTA: View detailed analytics -->
<div class="neuroon-analytics-cta neuroon-text-center neuroon-mt-lg" style="padding: var(--n-space-xl) 0;">
	<a href="<?php echo esc_url( neuroon_panel_url( '/dashboard/analytics', neuroon_get_api_url() ) ); ?>" target="_blank" rel="noopener noreferrer"
		class="neuroon-btn-v2 neuroon-btn-v2--secondary">
		<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('external-link') ); ?>
		<?php esc_html_e('View detailed analytics in Neuroon Dashboard', 'neuroon-search'); ?>
		<span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
	</a>
</div>
