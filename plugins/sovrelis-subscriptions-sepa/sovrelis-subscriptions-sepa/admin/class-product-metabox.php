<?php
/**
 * Product data tab and HPOS metadata management for SEPA Subscriptions.
 *
 * @package Sovrelis_Subscriptions_Sepa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Product_Metabox {

	/**
	 * Initializes product editor hooks and admin assets.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'render_product_data_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_meta' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueues admin script on product edit screens.
	 */
	public static function enqueue_admin_assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( 'product' !== get_post_type() ) {
			return;
		}

		wp_enqueue_script(
			'sovrelis-sepa-admin-product',
			SOVRELIS_SEPA_URL . 'assets/js/admin-product.js',
			array( 'jquery' ),
			SOVRELIS_SEPA_VERSION,
			true
		);
	}

	/**
	 * Adds the "SEPA Subscription" tab in WooCommerce Product Data.
	 *
	 * @param array<string, array<string, mixed>> $tabs Existing tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_product_data_tab( array $tabs ): array {
		$tabs['sovrelis_sepa'] = array(
			'label'    => __( 'SEPA Subscription', 'sovrelis-subscriptions-sepa' ),
			'target'   => 'sovrelis_sepa_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 25,
		);
		return $tabs;
	}

	/**
	 * Renders the SEPA Subscription product panel.
	 */
	public static function render_product_data_panel(): void {
		global $post;

		$product = $post ? wc_get_product( $post->ID ) : null;
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$enabled  = $product->get_meta( '_sovrelis_sepa_enabled' );
		$interval = (int) ( $product->get_meta( '_sovrelis_sepa_interval' ) ?: 1 );
		$period   = $product->get_meta( '_sovrelis_sepa_period' ) ?: 'month';
		?>
		<div id="sovrelis_sepa_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => '_sovrelis_sepa_enabled',
						'value'       => 'yes' === $enabled ? 'yes' : 'no',
						'label'       => __( 'Enable SEPA Subscription', 'sovrelis-subscriptions-sepa' ),
						'description' => __( 'Turn this product into a recurring SEPA Direct Debit subscription.', 'sovrelis-subscriptions-sepa' ),
					)
				);
				?>
			</div>

			<div class="options_group sovrelis_sepa_options_fields" style="<?php echo 'yes' === $enabled ? '' : 'display:none;'; ?>">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'                => '_sovrelis_sepa_interval',
						'value'             => max( 1, $interval ),
						'label'             => __( 'Billing interval', 'sovrelis-subscriptions-sepa' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '1',
							'max'  => '365',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'Number of billing periods between each recurring SEPA debit (e.g. 1 for every month, 3 for quarterly).', 'sovrelis-subscriptions-sepa' ),
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => '_sovrelis_sepa_period',
						'value'       => $period,
						'label'       => __( 'Billing period', 'sovrelis-subscriptions-sepa' ),
						'options'     => array(
							'day'   => __( 'Day(s)', 'sovrelis-subscriptions-sepa' ),
							'week'  => __( 'Week(s)', 'sovrelis-subscriptions-sepa' ),
							'month' => __( 'Month(s)', 'sovrelis-subscriptions-sepa' ),
							'year'  => __( 'Year(s)', 'sovrelis-subscriptions-sepa' ),
						),
						'desc_tip'    => true,
						'description' => __( 'Recurring billing frequency for this SEPA subscription.', 'sovrelis-subscriptions-sepa' ),
					)
				);

				/**
				 * Hook allowing companion add-ons to render additional product fields.
				 */
				do_action( 'sovrelis_sepa_product_options_fields', $product );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves product SEPA subscription metadata via WooCommerce HPOS CRUD API.
	 */
	public static function save_product_meta( int $post_id ): void {
		if (
			! isset( $_POST['woocommerce_meta_nonce'] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' )
		) {
			return;
		}

		$product = wc_get_product( $post_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$enabled = isset( $_POST['_sovrelis_sepa_enabled'] ) ? 'yes' : 'no';
		$product->update_meta_data( '_sovrelis_sepa_enabled', $enabled );

		$interval = isset( $_POST['_sovrelis_sepa_interval'] ) ? max( 1, min( 365, absint( wp_unslash( $_POST['_sovrelis_sepa_interval'] ) ) ) ) : 1;
		$product->update_meta_data( '_sovrelis_sepa_interval', $interval );

		$allowed_periods = array( 'day', 'week', 'month', 'year' );
		$period          = isset( $_POST['_sovrelis_sepa_period'] ) ? sanitize_key( wp_unslash( $_POST['_sovrelis_sepa_period'] ) ) : 'month';
		if ( ! in_array( $period, $allowed_periods, true ) ) {
			$period = 'month';
		}
		$product->update_meta_data( '_sovrelis_sepa_period', $period );

		/**
		 * Hook allowing companion add-ons to save additional product fields.
		 */
		do_action( 'sovrelis_sepa_save_product_options', $product );

		$product->save();
	}
}

Sovrelis_Sepa_Product_Metabox::init();