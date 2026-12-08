<?php
/**
 * The "Profit" admin page under the WooCommerce menu.
 */

defined( 'ABSPATH' ) || exit;

class TFML_Admin_Page {

	const SCREEN_SLUG = 'tfml-margin-reports';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Profit Reports', 'tendforge-margin-lens-for-woocommerce' ),
			__( 'Profit', 'tendforge-margin-lens-for-woocommerce' ),
			'view_woocommerce_reports',
			self::SCREEN_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, self::SCREEN_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'tfml-admin',
			TFML_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			TFML_VERSION
		);

		wp_enqueue_script(
			'tfml-chartjs',
			TFML_PLUGIN_URL . 'assets/js/chart.umd.min.js',
			array(),
			'4.5.1',
			true
		);

		wp_enqueue_script(
			'tfml-admin',
			TFML_PLUGIN_URL . 'assets/js/admin.js',
			array( 'tfml-chartjs' ),
			TFML_VERSION,
			true
		);

		/**
		 * Fires after the dashboard assets are enqueued, so extensions can add
		 * their own scripts/styles depending on tfml-admin.
		 */
		do_action( 'tfml_enqueue_dashboard_assets' );

		wp_localize_script(
			'tfml-admin',
			'tfmlAdmin',
			/**
			 * Filters the data exposed to the dashboard script.
			 *
			 * @param array $data Localized settings and strings.
			 */
			apply_filters(
				'tfml_admin_localize',
				array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'tfml_admin' ),
				'cogsEnabled'    => TFML_Cogs_Status::is_enabled(),
				'canManage'      => current_user_can( 'manage_woocommerce' ),
				'currencySymbol' => get_woocommerce_currency_symbol(),
				'currencyPos'    => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'       => wc_get_price_decimals(),
				'decimalSep'     => wc_get_price_decimal_separator(),
				'thousandSep'    => wc_get_price_thousand_separator(),
				'i18n'           => array(
					'revenue'         => __( 'Revenue', 'tendforge-margin-lens-for-woocommerce' ),
					'cost'            => __( 'Cost', 'tendforge-margin-lens-for-woocommerce' ),
					'profit'          => __( 'Gross profit', 'tendforge-margin-lens-for-woocommerce' ),
					'loading'         => __( 'Loading…', 'tendforge-margin-lens-for-woocommerce' ),
					'loadError'       => __( 'Could not load the report. Please try again.', 'tendforge-margin-lens-for-woocommerce' ),
					'noData'          => __( 'No orders found in this date range.', 'tendforge-margin-lens-for-woocommerce' ),
					'deletedProduct'  => __( '(deleted)', 'tendforge-margin-lens-for-woocommerce' ),
					'missingCostNote' => __( 'some items had no cost data', 'tendforge-margin-lens-for-woocommerce' ),
					/* translators: 1: percentage of items with cost data, 2: number of incomplete orders */
					'coverageText'    => __( 'Only %1$s%% of order items in this range have cost data (%2$s orders incomplete), so profit is overstated.', 'tendforge-margin-lens-for-woocommerce' ),
						/* translators: %s: previous period label */
						'vsPrevious'      => __( 'vs. previous period', 'tendforge-margin-lens-for-woocommerce' ),
					),
				)
			)
		);
	}

	public static function render_page(): void {
		$cogs_enabled = TFML_Cogs_Status::is_enabled();

		/**
		 * Registered dashboard tabs. The report is always present; add-ons (Pro)
		 * register extra tabs (e.g. Settings) so the whole feature stays under one
		 * menu item without crowding the report into a single long scroll.
		 *
		 * @param array<string,string> $tabs Map of tab slug => label.
		 */
		$tabs     = apply_filters( 'tfml_dashboard_tabs', array( 'report' => __( 'Report', 'tendforge-margin-lens-for-woocommerce' ) ) );
		$show_nav = $cogs_enabled && count( $tabs ) > 1;
		?>
		<div class="wrap tfml-wrap">
			<h1><?php esc_html_e( 'Profit Reports', 'tendforge-margin-lens-for-woocommerce' ); ?></h1>

			<?php if ( ! $cogs_enabled ) : ?>
				<?php self::render_onboarding(); ?>
			<?php else : ?>
				<?php if ( $show_nav ) : ?>
					<h2 class="nav-tab-wrapper tfml-tabs">
						<?php $first = true; ?>
						<?php foreach ( $tabs as $slug => $label ) : ?>
							<a href="#" class="nav-tab <?php echo $first ? 'nav-tab-active' : ''; ?>" data-tfml-tab="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></a>
							<?php $first = false; ?>
						<?php endforeach; ?>
					</h2>
				<?php endif; ?>

				<div class="tfml-tab-panel" data-tfml-panel="report">
					<?php self::render_dashboard(); ?>
				</div>

				<?php
				foreach ( $tabs as $slug => $label ) :
					if ( 'report' === $slug ) {
						continue;
					}
					?>
					<div class="tfml-tab-panel" data-tfml-panel="<?php echo esc_attr( $slug ); ?>" hidden>
						<?php
						/**
						 * Fires to render the body of an add-on dashboard tab.
						 *
						 * @param string $slug The tab slug being rendered.
						 */
						do_action( 'tfml_render_tab_' . $slug, $slug );
						?>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_onboarding(): void {
		$can_manage = current_user_can( 'manage_woocommerce' );
		?>
		<div class="tfml-card tfml-onboarding">
			<h2><?php esc_html_e( 'One step before you see profit numbers', 'tendforge-margin-lens-for-woocommerce' ); ?></h2>
			<p>
				<?php esc_html_e( 'Margin Lens uses WooCommerce\'s built-in Cost of Goods Sold (COGS) feature to track what each sale costs you. The feature ships with WooCommerce but is switched off by default.', 'tendforge-margin-lens-for-woocommerce' ); ?>
			</p>
			<?php if ( $can_manage ) : ?>
				<p>
					<button type="button" class="button button-primary button-hero" id="tfml-enable-cogs">
						<?php esc_html_e( 'Enable Cost of Goods Sold', 'tendforge-margin-lens-for-woocommerce' ); ?>
					</button>
				</p>
				<p class="description">
					<?php esc_html_e( 'This turns on the official WooCommerce feature (Settings → Advanced → Features). It adds a "Cost of goods" field to your products and records costs on new orders. It does not modify existing data.', 'tendforge-margin-lens-for-woocommerce' ); ?>
				</p>
			<?php else : ?>
				<p>
					<?php esc_html_e( 'Ask a store administrator to enable the Cost of Goods Sold feature under WooCommerce → Settings → Advanced → Features.', 'tendforge-margin-lens-for-woocommerce' ); ?>
				</p>
			<?php endif; ?>
			<div class="tfml-onboarding-steps">
				<h3><?php esc_html_e( 'How it works', 'tendforge-margin-lens-for-woocommerce' ); ?></h3>
				<ol>
					<li><?php esc_html_e( 'Enable the COGS feature (button above).', 'tendforge-margin-lens-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Add a cost to each product (Product → General → Cost of goods). CSV import is supported by WooCommerce.', 'tendforge-margin-lens-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'New orders record their cost automatically from here on. (Margin Lens Pro can backfill costs onto your existing orders.)', 'tendforge-margin-lens-for-woocommerce' ); ?></li>
				</ol>
			</div>
		</div>
		<?php
	}

	private static function render_dashboard(): void {
		$missing_products = TFML_Cogs_Status::count_products_missing_cost();
		$total_products   = TFML_Cogs_Status::count_products();
		$can_manage       = current_user_can( 'manage_woocommerce' );
		$today            = current_time( 'Y-m-d' );
		$default_from     = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );
		?>

		<?php if ( $missing_products > 0 ) : ?>
			<div class="tfml-card tfml-notice-card">
				<p>
					<strong>
						<?php
						printf(
							/* translators: 1: number of products without a cost, 2: total number of products */
							esc_html__( '%1$d of %2$d products have no cost set.', 'tendforge-margin-lens-for-woocommerce' ),
							(int) $missing_products,
							(int) $total_products
						);
						?>
					</strong>
					<?php esc_html_e( 'Products without a cost are treated as 100% margin, which inflates your profit numbers.', 'tendforge-margin-lens-for-woocommerce' ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&tfml_cost=missing' ) ); ?>">
						<?php esc_html_e( 'Review products', 'tendforge-margin-lens-for-woocommerce' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>

		<div class="tfml-toolbar">
			<div class="tfml-range-presets" role="group">
				<button type="button" class="button tfml-preset" data-days="7"><?php esc_html_e( 'Last 7 days', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
				<button type="button" class="button tfml-preset is-active" data-days="30"><?php esc_html_e( 'Last 30 days', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
				<button type="button" class="button tfml-preset" data-days="90"><?php esc_html_e( 'Last 90 days', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
				<button type="button" class="button tfml-preset" data-range="month"><?php esc_html_e( 'This month', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
				<button type="button" class="button tfml-preset" data-range="year"><?php esc_html_e( 'This year', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
			</div>
			<div class="tfml-range-custom">
				<input type="date" id="tfml-date-from" value="<?php echo esc_attr( $default_from ); ?>" max="<?php echo esc_attr( $today ); ?>">
				<span>–</span>
				<input type="date" id="tfml-date-to" value="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $today ); ?>">
				<button type="button" class="button" id="tfml-apply-range"><?php esc_html_e( 'Apply', 'tendforge-margin-lens-for-woocommerce' ); ?></button>
			</div>
			<?php
			/**
			 * Fires inside the dashboard toolbar, after the range controls.
			 */
			do_action( 'tfml_dashboard_toolbar' );
			?>
		</div>

		<div id="tfml-coverage-banner" class="tfml-card tfml-notice-card" hidden>
			<p>
				<span id="tfml-coverage-text"></span>
			</p>
		</div>

		<div class="tfml-kpis" id="tfml-kpis">
			<?php
			$kpis = array(
				'revenue'          => __( 'Revenue', 'tendforge-margin-lens-for-woocommerce' ),
				'cost'             => __( 'Cost of goods', 'tendforge-margin-lens-for-woocommerce' ),
				'profit'           => __( 'Gross profit', 'tendforge-margin-lens-for-woocommerce' ),
				'margin'           => __( 'Margin', 'tendforge-margin-lens-for-woocommerce' ),
				'orders_count'     => __( 'Orders', 'tendforge-margin-lens-for-woocommerce' ),
				'profit_per_order' => __( 'Profit / order', 'tendforge-margin-lens-for-woocommerce' ),
			);
			foreach ( $kpis as $key => $label ) :
				?>
				<div class="tfml-card tfml-kpi" data-kpi="<?php echo esc_attr( $key ); ?>">
					<span class="tfml-kpi-label"><?php echo esc_html( $label ); ?></span>
					<span class="tfml-kpi-value">…</span>
					<span class="tfml-kpi-delta" hidden></span>
				</div>
			<?php endforeach; ?>
		</div>

		<?php
		/**
		 * Fires after the KPI cards. Extensions can print additional cards or sections.
		 */
		do_action( 'tfml_dashboard_after_kpis' );
		?>

		<div class="tfml-card">
			<h2><?php esc_html_e( 'Revenue vs. profit', 'tendforge-margin-lens-for-woocommerce' ); ?></h2>
			<div class="tfml-chart-wrap">
				<canvas id="tfml-chart" height="320"></canvas>
			</div>
		</div>

		<div class="tfml-card">
			<h2><?php esc_html_e( 'Top products by profit', 'tendforge-margin-lens-for-woocommerce' ); ?></h2>
			<table class="widefat striped" id="tfml-top-products">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
						<th class="tfml-num"><?php esc_html_e( 'Sold', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
						<th class="tfml-num"><?php esc_html_e( 'Revenue', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
						<th class="tfml-num"><?php esc_html_e( 'Cost', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
						<th class="tfml-num"><?php esc_html_e( 'Profit', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
						<th class="tfml-num"><?php esc_html_e( 'Margin', 'tendforge-margin-lens-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr><td colspan="6"><?php esc_html_e( 'Loading…', 'tendforge-margin-lens-for-woocommerce' ); ?></td></tr>
				</tbody>
			</table>
		</div>

		<?php
		/**
		 * Fires after the top products table, before the backfill card.
		 */
		do_action( 'tfml_dashboard_after_top_products' );
		?>

		<?php
		/**
		 * Fires at the end of the dashboard.
		 */
		do_action( 'tfml_dashboard_end' );
	}

}
