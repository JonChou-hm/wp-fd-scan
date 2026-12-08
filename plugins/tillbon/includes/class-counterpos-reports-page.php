<?php
/**
 * The stock reports screen.
 *
 * Three questions a shopkeeper actually asks: what is gone, what is nearly
 * gone, and what is all this worth. Kept apart because they lead to three
 * different actions: ordering, watching, and a figure for the accountant.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the reports page and loads its assets.
 */
class CounterPOS_Reports_Page {

	const SLUG = 'counter-pos-reports';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Load the assets on this screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.css', array(), COUNTERPOS_VERSION );
		wp_enqueue_script( 'counter-pos-reports', COUNTERPOS_URL . 'assets/counterpos-reports.js', array(), COUNTERPOS_VERSION, true );

		wp_localize_script(
			'counter-pos-reports',
			'counterPOSReports',
			array(
				'root'        => esc_url_raw( rest_url( CounterPOS_REST::NS ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'currency'    => html_entity_decode( get_woocommerce_currency_symbol() ),
				'decimals'    => wc_get_price_decimals(),
				'decimalSep'  => wc_get_price_decimal_separator(),
				'thousandSep' => wc_get_price_thousand_separator(),
				'lowAmount'   => (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ),
				'i18n'        => array(
					'loading'      => __( 'One moment...', 'tillbon' ),
					'failed'       => __( 'Something went wrong.', 'tillbon' ),
					'article'      => __( 'Article', 'tillbon' ),
					'sku'          => __( 'SKU', 'tillbon' ),
					'stock'        => __( 'Stock', 'tillbon' ),
					'sold'         => __( 'Sold in 90 days', 'tillbon' ),
					'none'         => __( 'Nothing to show here. That is good news.', 'tillbon' ),
					'download'     => __( 'Download as CSV', 'tillbon' ),
					'outLead'      => __( 'Everything at zero or below, with what sold best at the top. That order is the point: the first lines are the ones costing you money today.', 'tillbon' ),
					'noManaged'    => __( 'None of your articles has stock management switched on, so WooCommerce keeps no stock figures and there is nothing to report. Switch on "Track stock quantity" on a product to bring it in here.', 'tillbon' ),
					/* translators: %d: the low stock threshold from the WooCommerce settings. */
					'lowLead'      => __( 'Running low but not gone yet, using the low stock level from your WooCommerce settings (%d).', 'tillbon' ),
					'tabOut'       => __( 'Sold out', 'tillbon' ),
					'tabLow'       => __( 'Running low', 'tillbon' ),
				),
			)
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tillbon' ) );
		}
		?>
		<div class="wrap cp-wrap">
			<?php // Notices from other plugins go above this line instead of inside our header. ?>
			<hr class="wp-header-end">
			<h1><?php esc_html_e( 'Stock reports', 'tillbon' ); ?></h1>

			<nav class="cp-tabs" id="cp-report-tabs">
				<button type="button" class="cp-tab is-on" data-kind="out-of-stock"><?php esc_html_e( 'Sold out', 'tillbon' ); ?></button>
				<button type="button" class="cp-tab" data-kind="low-stock"><?php esc_html_e( 'Running low', 'tillbon' ); ?></button>
			</nav>

			<div id="cp-report-body" class="cp-panel"><?php esc_html_e( 'One moment...', 'tillbon' ); ?></div>
		</div>
		<?php
	}
}
