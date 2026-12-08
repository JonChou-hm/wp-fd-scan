<?php
/**
 * SEPA Direct Debit mandate checkout box, mandatory validation, and HPOS audit trail.
 * Compatible with WooCommerce Block Checkout (Store API) and Classic Checkout.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Mandate_Display {

	/**
	 * Initializes Checkout (Blocks + Classic) and HPOS Admin hooks.
	 */
	public static function init(): void {
		// Store API (WooCommerce Block Checkout): handle cases where woocommerce_blocks_loaded already fired (priority 10).
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_store_api_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api_data' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_and_save_block_order_mandate' ), 20, 2 );

		// Front-end assets for Block Checkout.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_checkout_assets' ) );

		// Classic Checkout ([woocommerce_checkout] shortcode).
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_classic_mandate_box' ), 15 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_classic_checkout' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic_order_mandate_meta' ), 20, 2 );

		// Display mandate proof inside HPOS order admin screen.
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'render_admin_order_mandate_meta' ), 20 );
	}

	/**
	 * Registers the 'sovrelis-sepa' Store API namespace for Block Checkout.
	 */
	public static function register_store_api_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		if ( ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => 'sovrelis-sepa',
				'data_callback'   => static function (): array {
					return array(
						'mandate_accepted' => false,
					);
				},
				'schema_callback' => static function (): array {
					return array(
						'mandate_accepted' => array(
							'description' => __( 'Explicit consent to the recurring SEPA Direct Debit mandate.', 'sovrelis-subscriptions-sepa' ),
							'type'        => 'boolean',
							'context'     => array( 'view', 'edit' ),
							'readonly'    => false,
						),
					);
				},
			)
		);
	}

	/**
	 * Enqueues CSS and Block Checkout script only when the cart contains a subscription.
	 */
	public static function enqueue_checkout_assets(): void {
		if ( ! is_checkout() || ! Sovrelis_Sepa_Cart_Guard::cart_has_subscription() ) {
			return;
		}

		wp_enqueue_style(
			'sovrelis-sepa-checkout-mandate',
			SOVRELIS_SEPA_URL . 'assets/css/checkout-mandate.css',
			array(),
			SOVRELIS_SEPA_VERSION
		);

		if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' ) ) {
			wp_enqueue_script(
				'sovrelis-sepa-checkout-mandate-block',
				SOVRELIS_SEPA_URL . 'assets/js/checkout-mandate-block.js',
				array( 'wp-plugins', 'wp-element', 'wp-data', 'wc-blocks-checkout' ),
				SOVRELIS_SEPA_VERSION,
				true
			);

			wp_localize_script(
				'sovrelis-sepa-checkout-mandate-block',
				'sovrelisSepaMandateData',
				array(
					'title'         => __( 'Recurring SEPA Direct Debit Mandate', 'sovrelis-subscriptions-sepa' ),
					'summaryLines'  => self::get_cart_schedule_lines(),
					'legalNotice'   => self::get_legal_notice_text(),
					'checkboxLabel' => __( 'I authorize recurring SEPA Direct Debit payments according to the schedule above and accept the SEPA mandate.', 'sovrelis-subscriptions-sepa' ),
					'errorMessage'  => __( 'Please check the SEPA Direct Debit mandate authorization box to confirm your subscription.', 'sovrelis-subscriptions-sepa' ),
				)
			);
		}
	}

	/**
	 * Returns the legal text configured under WooCommerce > Settings > Sovrelis SEPA.
	 */
	public static function get_legal_notice_text(): string {
		$default = __( 'By placing this order, you authorize recurring SEPA Direct Debit payments according to your subscription billing schedule.', 'sovrelis-subscriptions-sepa' );
		$notice  = (string) get_option( 'sovrelis_sepa_mandate_notice', $default );
		return '' !== trim( $notice ) ? $notice : $default;
	}

	/**
	 * Builds recurring billing schedule summary lines from the active cart.
	 *
	 * @return array<int, string>
	 */
	public static function get_cart_schedule_lines(): array {
		if ( ! did_action( 'wp_loaded' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}

		$periods = array(
			'day'   => __( 'day(s)', 'sovrelis-subscriptions-sepa' ),
			'week'  => __( 'week(s)', 'sovrelis-subscriptions-sepa' ),
			'month' => __( 'month', 'sovrelis-subscriptions-sepa' ),
			'year'  => __( 'year(s)', 'sovrelis-subscriptions-sepa' ),
		);

		$lines = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof WC_Product || ! Sovrelis_Sepa_Cart_Guard::is_subscription_product( $product ) ) {
				continue;
			}

			$parent_product = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
			$period         = $product->get_meta( '_sovrelis_sepa_period' ) ?: ( $parent_product ? $parent_product->get_meta( '_sovrelis_sepa_period' ) : 'month' );
			$interval       = (int) ( $product->get_meta( '_sovrelis_sepa_interval' ) ?: ( $parent_product ? $parent_product->get_meta( '_sovrelis_sepa_interval' ) : 1 ) );
			$interval       = max( 1, $interval );
			$unit           = $periods[ $period ] ?? $periods['month'];

			if ( $interval > 1 ) {
				$cadence = sprintf(
					/* translators: 1: billing interval number, 2: billing period unit */
					__( 'every %1$d %2$s', 'sovrelis-subscriptions-sepa' ),
					$interval,
					$unit
				);
			} else {
				$cadence = sprintf(
					/* translators: %s: billing period unit */
					__( 'every %s', 'sovrelis-subscriptions-sepa' ),
					$unit
				);
			}

			$qty        = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );
			$line_total = (float) $product->get_price() * $qty;
			$price_text = html_entity_decode( wp_strip_all_tags( wc_price( $line_total ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			$lines[] = sprintf(
				/* translators: 1: product name, 2: recurring amount, 3: billing cadence */
				__( '%1$s: %2$s (%3$s) via SEPA Direct Debit', 'sovrelis-subscriptions-sepa' ),
				$product->get_name(),
				$price_text,
				$cadence
			);
		}

		return (array) apply_filters( 'sovrelis_sepa_mandate_summary_items', $lines );
	}

	/**
	 * Renders the legal mandate box on Classic Checkout ([woocommerce_checkout]).
	 */
	public static function render_classic_mandate_box(): void {
		if ( ! Sovrelis_Sepa_Cart_Guard::cart_has_subscription() ) {
			return;
		}

		$lines  = self::get_cart_schedule_lines();
		$notice = self::get_legal_notice_text();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$is_checked = isset( $_POST['sovrelis_sepa_mandate_consent'] );
		?>
		<div class="sovrelis-sepa-mandate-box" id="sovrelis-sepa-mandate-box">
			<h4 class="sovrelis-sepa-mandate-title">
				<?php esc_html_e( 'Recurring SEPA Direct Debit Mandate', 'sovrelis-subscriptions-sepa' ); ?>
			</h4>
			<?php if ( ! empty( $lines ) ) : ?>
				<ul class="sovrelis-sepa-mandate-schedule">
					<?php foreach ( $lines as $line ) : ?>
						<li><?php echo esc_html( $line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="sovrelis-sepa-mandate-legal"><?php echo esc_html( $notice ); ?></p>
			<label class="sovrelis-sepa-mandate-checkbox-label" for="sovrelis_sepa_mandate_consent">
				<input type="checkbox" name="sovrelis_sepa_mandate_consent" id="sovrelis_sepa_mandate_consent" value="1" <?php checked( $is_checked ); ?> required />
				<span><?php esc_html_e( 'I authorize recurring SEPA Direct Debit payments according to the schedule above and accept the SEPA mandate.', 'sovrelis-subscriptions-sepa' ); ?> <abbr class="required" title="required">*</abbr></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Validates the mandatory consent checkbox on Classic Checkout.
	 */
	public static function validate_classic_checkout(): void {
		if ( ! Sovrelis_Sepa_Cart_Guard::cart_has_subscription() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['sovrelis_sepa_mandate_consent'] ) ) {
			wc_add_notice(
				__( 'Please check the SEPA Direct Debit mandate authorization box to confirm your subscription.', 'sovrelis-subscriptions-sepa' ),
				'error'
			);
		}
	}

	/**
	 * Saves HPOS mandate metadata on Classic Checkout.
	 *
	 * @param WC_Order             $order WooCommerce HPOS order.
	 * @param array<string, mixed> $data  Checkout form data.
	 */
	public static function save_classic_order_mandate_meta( WC_Order $order, array $data ): void {
		if ( ! self::order_has_subscription( $order ) ) {
			return;
		}

		self::persist_mandate_metadata( $order );
	}

	/**
	 * Validates consent via Store API (Block Checkout) and saves HPOS metadata.
	 *
	 * @param WC_Order         $order   WooCommerce HPOS order.
	 * @param \WP_REST_Request $request Store API REST request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException If mandate is not accepted.
	 */
	public static function validate_and_save_block_order_mandate( WC_Order $order, \WP_REST_Request $request ): void {
		if ( ! self::order_has_subscription( $order ) ) {
			return;
		}

		$extensions = $request->get_param( 'extensions' );
		$accepted   = is_array( $extensions )
			&& isset( $extensions['sovrelis-sepa'] )
			&& is_array( $extensions['sovrelis-sepa'] )
			&& ! empty( $extensions['sovrelis-sepa']['mandate_accepted'] );

		if ( ! $accepted ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'sovrelis_sepa_mandate_required',
					esc_html__( 'Please check the SEPA Direct Debit mandate authorization box to confirm your subscription.', 'sovrelis-subscriptions-sepa' ),
					400
				);
			}
			return;
		}

		self::persist_mandate_metadata( $order );
		$order->save();
	}

	/**
	 * Checks whether an order contains at least one SEPA subscription product.
	 */
	public static function order_has_subscription( WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$target_id = $item->get_variation_id() > 0 ? $item->get_variation_id() : $item->get_product_id();
			if ( $target_id > 0 && Sovrelis_Sepa_Cart_Guard::is_subscription_product( $target_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Persists timestamped SEPA mandate consent proof via HPOS CRUD API.
	 */
	private static function persist_mandate_metadata( WC_Order $order ): void {
		$ip_address = class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : '';

		$order->update_meta_data( '_sovrelis_sepa_has_subscription', 'yes' );
		$order->update_meta_data( '_sovrelis_sepa_mandate_accepted', 'yes' );
		$order->update_meta_data( '_sovrelis_sepa_mandate_accepted_at', current_time( 'mysql', true ) );
		$order->update_meta_data( '_sovrelis_sepa_mandate_ip', sanitize_text_field( $ip_address ) );
		$order->update_meta_data( '_sovrelis_sepa_mandate_text', self::get_legal_notice_text() );
	}

	/**
	 * Renders SEPA mandate consent proof inside the HPOS order admin screen.
	 */
	public static function render_admin_order_mandate_meta( WC_Order $order ): void {
		if ( 'yes' !== $order->get_meta( '_sovrelis_sepa_has_subscription' ) ) {
			return;
		}

		$accepted_at = (string) $order->get_meta( '_sovrelis_sepa_mandate_accepted_at' );
		$ip_address  = (string) $order->get_meta( '_sovrelis_sepa_mandate_ip' );
		?>
		<div class="sovrelis-sepa-admin-mandate" style="margin-top:12px; padding:10px 12px; background:#f6f7f7; border-left:3px solid #2271b1;">
			<p style="margin:0 0 4px;"><strong><?php esc_html_e( 'SEPA Mandate Proof (Sovrelis):', 'sovrelis-subscriptions-sepa' ); ?></strong></p>
			<p style="margin:0; font-size:12px;">
				<?php
				printf(
					/* translators: 1: UTC timestamp, 2: IP address */
					esc_html__( 'Accepted on %1$s (UTC) — IP: %2$s', 'sovrelis-subscriptions-sepa' ),
					esc_html( $accepted_at ?: '—' ),
					esc_html( $ip_address ?: '—' )
				);
				?>
			</p>
		</div>
		<?php
	}
}

Sovrelis_Sepa_Mandate_Display::init();