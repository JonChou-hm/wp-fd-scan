<?php
/**
 * Admin screens: WooCommerce → Sales Lens (interactive app + settings) and the dashboard widget.
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
class Admin_Page {

	const SLUG       = 'sales-lens';
	const CAPABILITY = 'view_woocommerce_reports';

	/**
	 * Hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SALES_LENS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public function menu() {
		$this->hook = (string) add_submenu_page( 'woocommerce', __( 'Sales Lens', 'sales-lens' ), __( 'Sales Lens', 'sales-lens' ), self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Reports', 'sales-lens' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'sales-lens' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Allowed query args for the report (read from the URL).
	 *
	 * @return array
	 */
	public static function args_from_query() {
		$keys = array( 'type', 'date', 'start', 'end', 'compare', 'compare_date', 'compare_start', 'compare_end', 'granularity' );
		$args = array();
		foreach ( $keys as $k ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state.
			$args[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : null;
		}
		$args['type']    = in_array( $args['type'], Range::TYPES, true ) ? $args['type'] : 'month';
		$args['compare'] = in_array( $args['compare'], Range::COMPARE_MODES, true ) ? $args['compare'] : 'previous';
		if ( ! in_array( $args['granularity'], Range::GRANULARITIES, true ) ) {
			$args['granularity'] = null;
		}
		foreach ( array( 'date', 'start', 'end', 'compare_date', 'compare_start', 'compare_end' ) as $d ) {
			if ( null !== $args[ $d ] && ! Range::parse_date( $args[ $d ] ) ) {
				$args[ $d ] = null;
			}
		}
		return $args;
	}

	/**
	 * Enqueue assets.
	 *
	 * @param string $hook Hook.
	 */
	public function assets( $hook ) {
		if ( $hook !== $this->hook && 'index.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sales-lens-admin', SALES_LENS_URL . 'assets/admin.css', array(), SALES_LENS_VERSION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $hook !== $this->hook || ( isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ) ) {
			return;
		}

		wp_enqueue_script( 'sales-lens-export', SALES_LENS_URL . 'assets/export.js', array( 'wp-i18n' ), SALES_LENS_VERSION, true );
		wp_enqueue_script( 'sales-lens-app', SALES_LENS_URL . 'assets/app.js', array( 'wp-api-fetch', 'wp-i18n', 'sales-lens-export' ), SALES_LENS_VERSION, true );
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'sales-lens-app', 'sales-lens' );
			wp_set_script_translations( 'sales-lens-export', 'sales-lens' );
		}

		$args   = self::args_from_query();
		$report = Report::get( $args );
		if ( ! is_wp_error( $report ) ) {
			$report = Insights::attach_ai( $report );
		}

		wp_add_inline_script(
			'sales-lens-app',
			'window.SalesLensBoot = ' . wp_json_encode(
				array(
					'args'     => $args,
					'report'   => is_wp_error( $report ) ? null : $report,
					'error'    => is_wp_error( $report ) ? $report->get_error_message() : null,
					'today'    => Range::now()->format( 'Y-m-d' ),
					'currency' => array(
						'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
						'decimals' => wc_get_price_decimals(),
						'dec'      => wc_get_price_decimal_separator(),
						'thou'     => wc_get_price_thousand_separator(),
						'pos'      => get_option( 'woocommerce_currency_pos', 'left' ),
					),
					'urls'     => array(
						'page'     => admin_url( 'admin.php?page=' . self::SLUG ),
						'settings' => admin_url( 'admin.php?page=' . self::SLUG . '&tab=settings' ),
						'edit'     => admin_url( 'post.php?action=edit&post=' ),
						'user'     => admin_url( 'user-edit.php?user_id=' ),
						'orders'   => admin_url( 'edit.php?post_type=shop_order' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Render.
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'sales-lens' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'reports';

		echo '<div class="wrap sales-lens">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Sales Lens', 'sales-lens' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper sl-page-tabs">';
		printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ), 'reports' === $tab ? 'nav-tab-active' : '', esc_html__( 'Reports', 'sales-lens' ) );
		if ( current_user_can( 'manage_woocommerce' ) ) {
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=settings' ) ), 'settings' === $tab ? 'nav-tab-active' : '', esc_html__( 'Settings', 'sales-lens' ) );
		}
		echo '</nav>';

		if ( 'settings' === $tab ) {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have permission to change settings.', 'sales-lens' ) );
			}
			echo '<form method="post" action="options.php" class="sl-settings">';
			settings_fields( Settings::GROUP );
			do_settings_sections( Settings::GROUP );
			submit_button();
			echo '</form></div>';
			return;
		}

		echo '<div id="sales-lens-app" class="sl-app" aria-live="polite"><p class="sl-loading">' . esc_html__( 'Loading report…', 'sales-lens' ) . '</p></div>';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'Sales Lens needs JavaScript to show reports.', 'sales-lens' ) . '</p></div></noscript>';
		echo '</div>';
	}

	/**
	 * Dashboard widget.
	 */
	public function dashboard_widget() {
		if ( current_user_can( self::CAPABILITY ) ) {
			wp_add_dashboard_widget( 'sales_lens_today', __( 'Sales Lens', 'sales-lens' ), array( $this, 'render_dashboard_widget' ) );
		}
	}

	/**
	 * Widget body: today (vs same hours yesterday) and this month (with projection).
	 */
	public function render_dashboard_widget() {
		$today = Report::get( array( 'type' => 'day' ) );
		$month = Report::get( array( 'type' => 'month' ) );
		if ( is_wp_error( $today ) || is_wp_error( $month ) ) {
			echo esc_html( is_wp_error( $today ) ? $today->get_error_message() : $month->get_error_message() );
			return;
		}
		$cards = array(
			array( __( 'Today', 'sales-lens' ), $today['kpis']['total_sales'] ),
			array( __( 'Orders today', 'sales-lens' ), $today['kpis']['orders'], true ),
			array( __( 'This month', 'sales-lens' ), $month['kpis']['total_sales'] ),
			array( __( 'Avg. order value', 'sales-lens' ), $month['kpis']['aov'] ),
		);
		echo '<div class="sales-lens sl-widget"><div class="sl-wkpis">';
		foreach ( $cards as $c ) {
			$val = ! empty( $c[2] ) ? esc_html( number_format_i18n( $c[1]['value'] ) ) : wp_kses_post( wc_price( $c[1]['value'] ) );
			echo '<div class="sl-wkpi"><span class="sl-wlabel">' . esc_html( $c[0] ) . '</span><span class="sl-wval">' . $val . '</span>' . wp_kses_post( self::change_html( $c[1]['change'] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo '</div>';

		// Mini daily bars for this month.
		$max = 0.0;
		foreach ( $month['series'] as $b ) {
			$max = max( $max, (float) $b['total_sales'] );
		}
		$max = $max > 0 ? $max : 1;
		echo '<div class="sl-wbars" aria-hidden="true">';
		foreach ( $month['series'] as $b ) {
			$future = $b['start'] > Range::now()->getTimestamp();
			$height = $future ? 2.0 : max( 2.0, (float) $b['total_sales'] / $max * 100 );
			printf( '<span class="%s" style="height:%.1f%%" title="%s"></span>', esc_attr( $future ? 'sl-wbar sl-wfuture' : 'sl-wbar' ), (float) $height, esc_attr( $b['label'] . ': ' . Insights::money( $b['total_sales'] ) ) );
		}
		echo '</div>';

		if ( $month['projection'] ) {
			/* translators: %s: projected monthly sales */
			echo '<p class="sl-wproj">' . esc_html( sprintf( __( 'Projected this month: %s', 'sales-lens' ), Insights::money( $month['projection']['total_sales'] ) ) ) . '</p>';
		}
		echo '<p class="sl-wnote">' . esc_html__( 'Changes compare with the same time in the previous day / month.', 'sales-lens' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open Sales Lens', 'sales-lens' ) . '</a></p></div>';
	}

	/**
	 * Change badge.
	 *
	 * @param float|null $pct Percent.
	 * @return string
	 */
	public static function change_html( $pct ) {
		if ( null === $pct ) {
			return '<span class="sl-chg sl-flat">' . esc_html__( 'new', 'sales-lens' ) . '</span>';
		}
		$cls   = $pct > 0 ? 'sl-up' : ( $pct < 0 ? 'sl-down' : 'sl-flat' );
		$arrow = $pct > 0 ? '▲' : ( $pct < 0 ? '▼' : '•' );
		return '<span class="sl-chg ' . esc_attr( $cls ) . '">' . esc_html( $arrow . ' ' . number_format_i18n( abs( $pct ), 1 ) . '%' ) . '</span>';
	}
}
