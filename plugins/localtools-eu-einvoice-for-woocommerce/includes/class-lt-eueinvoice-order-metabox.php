<?php
/**
 * WooCommerce Order Metabox & Secure XML Download Endpoint (HPOS Compatible).
 *
 * @package LocalTools\EuEinvoice
 */

namespace LocalTools\EuEinvoice;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds E-Invoice download metabox to WooCommerce Orders (HPOS & legacy CPT).
 */
class Order_Metabox {

	/**
	 * Singleton instance.
	 *
	 * @var Order_Metabox|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Order_Metabox
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'admin_post_lt_eu_einvoice_download_xml', array( $this, 'handle_download_xml' ) );
	}

	/**
	 * Register metabox on both HPOS and legacy shop_order screens.
	 */
	public function register_metabox() {
		$screen = 'shop_order';
		if (
			class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
		) {
			$screen = wc_get_page_screen_id( 'shop-order' );
		}

		add_meta_box(
			'lt_eu_einvoice_metabox',
			__( 'EU E-Invoice (EN 16931)', 'localtools-eu-einvoice-for-woocommerce' ),
			array( $this, 'render_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * Render metabox inside order edit screen.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order_object Post or Order object.
	 */
	public function render_metabox( $post_or_order_object ) {
		$order = ( $post_or_order_object instanceof \WP_Post )
			? wc_get_order( $post_or_order_object->ID )
			: $post_or_order_object;

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$missing     = Settings::get_missing_seller_fields();
		$invoice_no  = $order->get_meta( '_lt_eu_einvoice_number', true );
		$download_id = $order->get_id();
		$xml_url     = wp_nonce_url(
			admin_url( 'admin-post.php?action=lt_eu_einvoice_download_xml&order_id=' . absint( $download_id ) ),
			'lt_eu_einvoice_dl_' . absint( $download_id )
		);
		?>
		<p>
			<strong><?php echo esc_html__( 'Invoice No.:', 'localtools-eu-einvoice-for-woocommerce' ); ?></strong>
			<?php echo $invoice_no ? esc_html( (string) $invoice_no ) : esc_html__( 'Assigned on first export', 'localtools-eu-einvoice-for-woocommerce' ); ?>
		</p>

		<?php if ( ! empty( $missing ) ) : ?>
			<p style="color:#b32d2e;">
				<?php echo esc_html__( 'Seller profile incomplete. Please configure WooCommerce → EU E-Invoice before filing.', 'localtools-eu-einvoice-for-woocommerce' ); ?>
			</p>
		<?php else : ?>
			<p style="color:#007017;">
				<?php echo esc_html__( 'Seller profile ready for EN 16931 export.', 'localtools-eu-einvoice-for-woocommerce' ); ?>
			</p>
		<?php endif; ?>

		<p>
			<a class="button button-primary" href="<?php echo esc_url( $xml_url ); ?>">
				<?php echo esc_html__( 'Download EN 16931 XML', 'localtools-eu-einvoice-for-woocommerce' ); ?>
			</a>
		</p>
		<?php
		/**
		 * Hook for companion add-ons to add PDF/A-3 or email actions in order metabox.
		 *
		 * @param \WC_Order $order Current WooCommerce order.
		 */
		do_action( 'lt_eu_einvoice_order_actions', $order );
	}

	/**
	 * Stream EN 16931 CII XML file download with strict nonce and capability checks.
	 */
	public function handle_download_xml() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'localtools-eu-einvoice-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( 'lt_eu_einvoice_dl_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Invalid WooCommerce order.', 'localtools-eu-einvoice-for-woocommerce' ), '', array( 'response' => 404 ) );
		}

		$xml      = XML_Generator::generate( $order );
		$inv_no   = $order->get_meta( '_lt_eu_einvoice_number', true );
		$filename = sanitize_file_name( 'einvoice-' . ( $inv_no ? $inv_no : $order_id ) . '.xml' );

		nocache_headers();
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $xml ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw valid UTF-8 XML download payload.
		echo $xml;
		exit;
	}
}
