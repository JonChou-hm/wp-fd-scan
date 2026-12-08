<?php

namespace Heureka;

use Exception;
use Heureka\Enums\PaymentStatuses;
use Heureka\HeurekaApi\Out\PostOrderInvoice;
use Heureka\HeurekaApi\Out\PostOrderNote;
use Heureka\HeurekaApi\Out\PutOrderStatus;
use Heureka\HeurekaApi\Out\PutPaymentStatus;
use Heureka\Helpers\ProductItemId;
use Heureka\Integrations\CustomerVerifiedBlockSupport;
use Heureka\Repositories\OrderRepository;
use Heureka\Repositories\SettingsRepository;
use Heureka\Settings\CustomerVerifiedSettings;
use Heureka\Settings\GeneralSettings;
use HeurekaDeps\Heureka\ShopCertification;
use HeurekaDeps\Wpify\Log\RotatingFileLog;
use HeurekaDeps\Wpify\Model\OrderItemLine;
use WC_Order;

class Woocommerce {

	private PostOrderInvoice $post_order_invoice;
	private PostOrderNote $post_order_note;
	private PutOrderStatus $put_order_status;
	private PutPaymentStatus $put_payment_status;
	private OrderRepository $order_repository;
	private SettingsRepository $settings_repository;
	private RotatingFileLog $log;
	private ProductItemId $product_item_id;

	public function __construct(
			PostOrderInvoice $post_order_invoice,
			PostOrderNote $post_order_note,
			PutOrderStatus $put_order_status,
			PutPaymentStatus $put_payment_status,
			OrderRepository $order_repository,
			SettingsRepository $settings_repository,
			RotatingFileLog $log,
			ProductItemId $product_item_id
	) {
		$this->post_order_invoice  = $post_order_invoice;
		$this->post_order_note     = $post_order_note;
		$this->put_order_status    = $put_order_status;
		$this->put_payment_status  = $put_payment_status;
		$this->order_repository    = $order_repository;
		$this->settings_repository = $settings_repository;
		$this->log                 = $log;
		$this->product_item_id     = $product_item_id;

		if ( $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_MARKETPLACE ) && filter_var( $this->settings_repository->get_marketplace_setting( 'api_url' ), FILTER_VALIDATE_URL ) ) {
			// Heureka API changelog 2024-03-05 deprecated the following endpoints:
			//   PUT  payment/status   → unused — payment confirmation now flows via PUT order/status (status code 9 = "delivered/completed")
			//   POST order/note       → unused
			//   POST order/invoice    → unused
			//   GET  payment/status   → unused
			// Hooks for those endpoints are no longer registered. Methods stay in code (marked @deprecated)
			// for any third-party that calls them directly.
			// @see https://sluzby.heureka.cz/napoveda/api-changelog/
			add_action( 'woocommerce_order_status_changed', array( $this, 'put_order_status' ), 10, 3 );
		}

		if ( $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_FEEDS ) ) {
			add_action( 'init', array( $this, 'schedule_regenerate_availability_feed' ) );
		} else {
			add_action( 'init', array( $this, 'unschedule_regenerate_availability_feed' ) );
		}


		if ( $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_CUSTOMERS_VERIFIED ) ) {
			// Customer verified hooks — classic checkout.
			add_action( 'woocommerce_checkout_order_created', array( $this, 'send_order_to_heureka_now' ) );
			add_action( 'heureka_customer_verified', array( $this, 'send_order_to_heureka' ) );
			add_action( 'woocommerce_checkout_after_terms_and_conditions', array( $this, 'add_optout' ) );
			add_action( 'wp_head', array( $this, 'render_widget' ) );

			// Customer verified — block checkout support.
			( new CustomerVerifiedBlockSupport( $this, $this->settings_repository ) )->setup();
		}

		if ( $this->settings_repository->is_feature_enabled( GeneralSettings::FEATURE_CONVERSION_TRACKING ) ) {
			add_action( 'woocommerce_thankyou', array( $this, 'render_tracking_code' ) );
			add_action( 'wp_footer', array( $this, 'render_product_tracking_code' ) );
		}
	}

	/**
	 * Schedule regenerate Heureka availability feed every day.
	 *
	 * @return void
	 */
	public function schedule_regenerate_availability_feed() {
		if ( false === as_has_scheduled_action( 'heureka_availability_generate_feed' ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow' ), DAY_IN_SECONDS, 'heureka_availability_generate_feed', array(), 'heureka' );
		}
	}

	/**
	 * Unschedule regenerate Heureka availability feed.
	 *
	 * @return void
	 */
	public function unschedule_regenerate_availability_feed() {
		if ( false !== as_has_scheduled_action( 'heureka_availability_generate_feed' ) ) {
			as_unschedule_all_actions( 'heureka_availability_generate_feed', array(), 'heureka' );
		}
	}

	/**
	 * Post order note — DEPRECATED.
	 *
	 * `POST order/note` was deprecated by Heureka on 2024-03-05. The
	 * `woocommerce_new_customer_note` hook no longer triggers it.
	 *
	 * @deprecated 2024-03 Heureka API changelog
	 *
	 * @param array $data Items - 'order_id', 'customer_note'.
	 */
	public function post_order_note( array $data ) {
		$this->post_order_note->do_request( $data['order_id'], $data['customer_note'] );
	}

	/**
	 * Put order status — sends order status change to Heureka via `PUT order/status`.
	 *
	 * @param int    $order_id   Order id.
	 * @param string $status_old Status old.
	 * @param string $status_new Status new.
	 *
	 * @return void
	 */
	public function put_order_status( $order_id, $status_old, $status_new ) {
		$statuses = $this->settings_repository->get_option( Settings::SECTION_MARKETPLACE, 'statuses', array() );

		foreach ( $statuses as $status ) {
			if ( sprintf( 'wc-%s', $status_new ) === $status['status'] ) {
				$this->log->info(
					'Heureka API: PUT order/status',
					array(
						'order_id'       => $order_id,
						'wc_status_old'  => $status_old,
						'wc_status_new'  => $status_new,
						'heureka_status' => (int) $status['heureka_status'],
					)
				);
				$this->put_order_status->do_request( $order_id, $status['heureka_status'] );
				return;
			}
		}

		// Žádné mapování pro tento WC status — nic se neposílá. Zalogujeme proč.
		$this->log->info(
			'Heureka API: order status change skipped (no mapping)',
			array(
				'order_id'       => $order_id,
				'wc_status_old'  => $status_old,
				'wc_status_new'  => $status_new,
				'configured_map' => array_map(
					static fn ( $s ) => array( 'wc' => $s['status'] ?? '', 'heureka' => $s['heureka_status'] ?? '' ),
					(array) $statuses
				),
			)
		);
	}

	/**
	 * Put payment status — DEPRECATED.
	 *
	 * Heureka deprecated `PUT payment/status` on 2024-03-05; payment confirmation now flows
	 * through `PUT order/status` with status code 9 (delivered/completed). The merchant maps
	 * their WC paid status to Heureka status 9 in marketplace settings.
	 *
	 * Kept for any external callers that invoke it directly. The `woocommerce_order_status_changed`
	 * hook no longer triggers it.
	 *
	 * @deprecated 2024-03 Heureka API changelog
	 * @see https://sluzby.heureka.cz/napoveda/api-changelog/
	 */
	public function put_payment_status( $order_id, $status_old, $status_new ) {
		$paid_order_statuses = $this->settings_repository->get_marketplace_setting( 'paid_order_statuses' );
		if ( in_array( sprintf( 'wc-%s', $status_new ), $paid_order_statuses ) ) {
			$this->put_payment_status->do_request( $order_id, PaymentStatuses::PAID );

			$this->post_order_invoice( $order_id );
		} else {
			$this->put_payment_status->do_request( $order_id, PaymentStatuses::UNPAID );
		}
	}

	/**
	 * Post order invoice — DEPRECATED.
	 *
	 * `POST order/invoice` was deprecated by Heureka on 2024-03-05.
	 *
	 * @deprecated 2024-03 Heureka API changelog
	 */
	public function post_order_invoice( int $order_id ) {
		$invoice_path_custom_field = $this->settings_repository->get_marketplace_setting( 'invoice_path_custom_field' );
		if ( $invoice_path_custom_field ) {
			$invoice_path = get_post_meta( $order_id, $invoice_path_custom_field, true );
			if ( $invoice_path ) {
				$this->post_order_invoice->do_request( $order_id, $invoice_path );
			}
		}
	}

	/**
	 * Schedule the event
	 *
	 * @param int|string $order_id Order ID.
	 *
	 * @return false|int
	 */
	public function schedule_event( $order_id ) {
		return as_schedule_single_action( time(), 'heureka_customer_verified', array( 'order_id' => $order_id ) );
	}

	/**
	 * Classic checkout entry point — reads the opt-out checkbox from $_POST and hands off
	 * to the shared processor so both classic and block checkouts run through identical logic.
	 *
	 * @param int|WC_Order $order_id Order ID or instance (WC passes an instance on `woocommerce_checkout_order_created`).
	 */
	public function send_order_to_heureka_now( $order_id ) {
		$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$choice = ! empty( $_POST[ CustomerVerifiedSettings::INPUT_OPTOUT_NAME ] ) ? 'yes' : 'no';
		$this->process_customer_verified_order( $order, $choice );
	}

	/**
	 * Shared processor for both classic and block checkouts.
	 *
	 * - Skips when API key missing or order already processed (dedup via agreement meta)
	 * - Supports opt-in and opt-out modes (settings toggle)
	 * - Persists customer choice + final agreement decision as order meta + order note
	 * - Dispatches sync or async send depending on setting
	 *
	 * @param WC_Order $order
	 * @param string   $choice 'yes' when the checkbox was ticked, 'no' / '' otherwise.
	 */
	public function process_customer_verified_order( WC_Order $order, string $choice ): void {
		if ( ! $this->settings_repository->get_customer_verified_setting( 'api_key' ) ) {
			return;
		}

		// Dedup — already processed for this order.
		if ( $order->meta_exists( '_heureka_optout_agreement' ) ) {
			return;
		}

		$use_optin  = (bool) $this->settings_repository->get_customer_verified_setting( 'optin_mode' );
		$is_checked = 'yes' === $choice;

		// Persist raw customer choice for audit.
		$order->update_meta_data( '_heureka_optout_choice', $is_checked ? 'yes' : 'no' );

		// Opt-in: send only when checked. Opt-out: send unless checked.
		$should_send = $use_optin ? $is_checked : ! $is_checked;

		if ( ! $should_send ) {
			$order->add_order_note( __( 'Heureka Customer Verified: customer declined the satisfaction survey.', 'heureka' ) );
			$order->update_meta_data( '_heureka_optout_agreement', 'no' );
			$order->save();

			return;
		}

		if ( apply_filters( 'heureka_disable_send_customer_verified', false, $order ) === true ) {
			$order->add_order_note( __( 'Heureka Customer Verified: send disabled by custom filter.', 'heureka' ) );
			$order->save();

			return;
		}

		$order->save();

		if ( $this->settings_repository->get_customer_verified_setting( 'send_async' ) ) {
			$this->schedule_event( $order->get_id() );
		} else {
			$this->send_order_to_heureka( $order->get_id() );
		}
	}

	/**
	 * Send order to Heureka via ShopCertification API. Called sync from process_customer_verified_order()
	 * or async via the `heureka_customer_verified` Action Scheduler hook.
	 *
	 * On success: stores agreement = 'yes' meta + success order note + info log.
	 * On failure: stores agreement = 'error' meta + error order note + error log (does not rethrow).
	 *
	 * @param int|string $order_id
	 */
	public function send_order_to_heureka( $order_id ) {
		$order = $this->order_repository->get( $order_id );
		if ( ! $order ) {
			return;
		}

		$wc_order = $order->get_wc_order();

		try {
			$options = array();
			if ( 'CZ' === $this->settings_repository->get_customer_verified_setting( 'country' ) ) {
				$options['service'] = ShopCertification::HEUREKA_CZ;
			} elseif ( 'SK' === $this->settings_repository->get_customer_verified_setting( 'country' ) ) {
				$options['service'] = ShopCertification::HEUREKA_SK;
			}

			$shop_certification = new ShopCertification( $this->settings_repository->get_customer_verified_setting( 'api_key' ), $options, ( new WpRequester() ) );
			$shop_certification->setEmail( $wc_order->get_billing_email() );
			$shop_certification->setOrderId( $order->id );

			// Use the same ITEM_ID resolver as the feed / tracking so Heureka can
			// pair the review survey with the exact product (or `_Q_` combination).
			// Prior to this, `product_id` was passed directly — that was the parent
			// product for variable products, not the purchased variation.
			$item_ids = array();
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof OrderItemLine ) {
					continue;
				}
				$variation_or_product = wc_get_product( $item->variation_id ?: $item->product_id );
				if ( ! $variation_or_product ) {
					continue;
				}
				$resolved = $this->product_item_id->resolve( $variation_or_product, $item );
				$shop_certification->addProductItemId( $resolved );
				$item_ids[] = $resolved;
			}

			$shop_certification->logOrder();

			$wc_order->add_order_note( __( 'Heureka Customer Verified: order sent. Customer will receive the satisfaction survey.', 'heureka' ) );
			$wc_order->update_meta_data( '_heureka_optout_agreement', 'yes' );
			$wc_order->save();

			$this->log->info(
				'Customer Verified: order sent to Heureka',
				array(
					'order_id' => $order->id,
					'email'    => $wc_order->get_billing_email(),
					'items'    => $item_ids,
				)
			);
		} catch ( Exception $e ) {
			if ( $wc_order ) {
				$wc_order->add_order_note(
					sprintf(
						/* translators: %s: error message from Heureka API */
						__( 'Heureka Customer Verified: failed to send — %s', 'heureka' ),
						$e->getMessage()
					)
				);
				$wc_order->update_meta_data( '_heureka_optout_agreement', 'error' );
				$wc_order->save();
			}

			$this->log->error(
				'Customer Verified: failed to send order to Heureka',
				array(
					'order_id' => $order->id,
					'error'    => $e->getMessage(),
					'trace'    => $e->getTraceAsString(),
				)
			);
		}
	}

	/**
	 * Add optout to checkout
	 */
	public function add_optout() {
		if ( ! $this->settings_repository->get_customer_verified_setting( 'enable_optout' ) ) {
			return;
		}
		?>
		<p class="form-row wpify-woo-heureka-optout">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
				<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox"
					   name="<?php echo CustomerVerifiedSettings::INPUT_OPTOUT_NAME; ?>" style="width: auto;"
						<?php
						checked( isset( $_POST[ CustomerVerifiedSettings::INPUT_OPTOUT_NAME ] ), true ); // WPCS: input var ok, csrf ok.
						?>
				/>
				<span class="wpify-woo-heureka-optout-checkbox-text"><?php echo sanitize_text_field( $this->settings_repository->get_customer_verified_setting( 'enable_optout_text' ) ); ?></span>&nbsp;
			</label>
		</p>
		<?php
	}

	/**
	 * Render certification widget
	 */
	public function render_widget() {
		if ( empty( $this->settings_repository->get_customer_verified_setting( 'widget_enabled' ) ) || empty( $this->settings_repository->get_customer_verified_setting( 'widget_code' ) ) || apply_filters( 'heureka_render_widget', true ) === false ) {
			return;
		}

		echo $this->settings_repository->get_customer_verified_setting( 'widget_code' );
	}

	/**
	 * Conversion tracking on thankyou page — OCM SDK v2
	 */
	public function render_tracking_code( $order_id ) {
		if ( apply_filters( 'heureka_tracking_disable', false, $order_id ) === true ) {
			return;
		}

		$api_key = $this->settings_repository->get_conversion_tracking_setting( 'api_key' );
		if ( ! $api_key ) {
			return;
		}

		$order = $this->order_repository->get( $order_id );
		if ( ! $order ) {
			return;
		}

		$wc_order = $order->get_wc_order();
		if ( ! $wc_order ) {
			return;
		}

		// Idempotence — Heureka rejects duplicate ORDER_IDs (DUPLICATE_ORDER_ID error).
		// `woocommerce_thankyou` fires on every visit to the order-received page (refresh,
		// return from email link, back button), so without this flag a single conversion can
		// be reported multiple times. The flag is set further down right before emitting the
		// <script>, so any early-exit branch (filter, missing product, etc.) does not lock
		// the order out of future tracking attempts.
		if ( 'yes' === $wc_order->get_meta( '_heureka_conversion_tracked' ) ) {
			return;
		}

		$decimals = wc_get_price_decimals();

		$products = [];
		foreach ( $order->line_items as $item ) {
			$variation_or_product = wc_get_product( $item->variation_id ?: $item->product_id );
			if ( $variation_or_product ) {
				$tracked_id = $this->product_item_id->resolve( $variation_or_product, $item );
			} else {
				$tracked_id = (string) ( $item->variation_id ?: $item->product_id );
			}
			$tracked_id = (string) apply_filters( 'heureka_tracking_product_id', $tracked_id, $item, $wc_order );

			$products[] = [
				'add_product',
				$tracked_id,
				$item->name,
				wc_format_decimal( $item->unit_price_tax_included, $decimals ),
				(string) $item->quantity,
			];
		}

		$additional = [];
		foreach ( $order->shipping_items as $item ) {
			$additional[] = [
				'add_additional_item',
				$item->name,
				wc_format_decimal( $item->unit_price_tax_included, $decimals ),
				(string) $item->quantity,
			];
		}
		foreach ( $order->fee_items as $item ) {
			$additional[] = [
				'add_additional_item',
				$item->name,
				wc_format_decimal( $item->unit_price_tax_included, $decimals ),
				'1',
			];
		}

		// Coupons / discounts — Heureka spec lists "vouchery, slevy" under add_additional_item.
		foreach ( $wc_order->get_items( 'coupon' ) as $coupon_item ) {
			/** @var \WC_Order_Item_Coupon $coupon_item */
			$discount = (float) $coupon_item->get_discount() + (float) $coupon_item->get_discount_tax();
			if ( $discount <= 0 ) {
				continue;
			}

			$code = (string) $coupon_item->get_code();
			$additional[] = [
				'add_additional_item',
				sprintf(
					/* translators: %s: coupon code */
					__( 'Coupon: %s', 'heureka' ),
					$code
				),
				'-' . wc_format_decimal( $discount, $decimals ),
				'1',
			];
		}

		$additional = (array) apply_filters( 'heureka_tracking_additional_items', $additional, $wc_order );

		$country = $this->get_conversion_tracking_country();
		// SDK loader URL — emitted as a JS string literal below via wp_json_encode( esc_url_raw(...) ).
		// We can't use esc_url() (HTML-encodes `&` to `&#038;` for HTML-attribute context — inside
		// <script> CDATA the browser does not decode entities, so the literal `&#038;` survives and
		// the URL parser treats `#` as the fragment delimiter, truncating the URL at `?version=2`).
		// We also can't use esc_js() — it HTML-encodes `&` to `&amp;`, so the URL parser splits on
		// the literal `&` and treats `amp;page` as the query key (Heureka never sees `page=...`).
		// wp_json_encode keeps `&` intact while escaping quotes, backslashes and `/` (the `\/`
		// escape protects against `</script>` injection if a filter callback returns a hostile URL).
		$url     = '//www.heureka.cz/ocm/sdk.js?version=2&page=thank_you';
		if ( 'sk' === $country ) {
			$url = '//www.heureka.sk/ocm/sdk.js?version=2&page=thank_you';
		}
		$url = apply_filters( 'heureka_mereni_konverzi_url', $url );

		$tracked_order_id = (string) ( $wc_order->get_order_number() ?: $order->id );
		$tracked_order_id = (string) apply_filters( 'heureka_tracking_order_id', $tracked_order_id, $wc_order );

		// Mark as tracked before rendering — subsequent visits short-circuit at the early
		// check above. Pairs with the early-exit guard near the top of this method.
		$wc_order->update_meta_data( '_heureka_conversion_tracked', 'yes' );
		$wc_order->save();
		?>
		<!-- Heureka OCM v2 THANK YOU PAGE script -->
		<script>
			(function (t, r, a, c, k, i, n, g) {
				t['ROIDataObject'] = k;
				t[k] = t[k] || function () {
					(t[k].q = t[k].q || []).push(arguments)
				}, t[k].c = i;
				n = r.createElement(a),
					g = r.getElementsByTagName(a)[0];
				n.async = 1;
				n.src = c;
				g.parentNode.insertBefore(n, g)
			})(window, document, 'script', <?php echo wp_json_encode( esc_url_raw( $url ) ); ?>, 'heureka', '<?php echo esc_attr( $country ); ?>');

			heureka('authenticate', '<?php echo esc_attr( $api_key ); ?>');
			heureka('set_order_id', '<?php echo esc_attr( $tracked_order_id ); ?>');
			<?php foreach ( $products as $item ) { ?>
			heureka(<?php echo implode( ',', array_map( 'wp_json_encode', $item ) ); ?>);
			<?php } ?>
			<?php foreach ( $additional as $item ) { ?>
			heureka(<?php echo implode( ',', array_map( 'wp_json_encode', $item ) ); ?>);
			<?php } ?>
			heureka('set_total_vat', '<?php echo esc_attr( wc_format_decimal( $wc_order->get_total(), $decimals ) ); ?>');
			heureka('set_currency', '<?php echo esc_attr( $wc_order->get_currency() ); ?>');
			heureka('send', 'Order');
		</script>
		<!-- End Heureka OCM v2 THANK YOU PAGE script -->
		<?php
	}

	/**
	 * Product detail page tracking — OCM SDK v2 (required by Heureka spec alongside thank-you).
	 *
	 * SDK loader only — no events. Cookie tracks the user so conversion can be attributed
	 * when they later reach the thank-you page.
	 */
	public function render_product_tracking_code(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		if ( apply_filters( 'heureka_tracking_disable', false, null ) === true ) {
			return;
		}

		$api_key = $this->settings_repository->get_conversion_tracking_setting( 'api_key' );
		if ( ! $api_key ) {
			return;
		}

		$country = $this->get_conversion_tracking_country();
		// See full note in render_tracking_code() — both esc_url() and esc_js() HTML-encode `&`,
		// which inside <script> CDATA survives literally and breaks the URL. wp_json_encode()
		// preserves `&` and emits a safe JS string literal.
		$url     = 'sk' === $country
			? '//www.heureka.sk/ocm/sdk.js?version=2&page=product_detail'
			: '//www.heureka.cz/ocm/sdk.js?version=2&page=product_detail';
		$url     = apply_filters( 'heureka_mereni_konverzi_url', $url );
		?>
		<!-- Heureka OCM v2 PRODUCT DETAIL script -->
		<script>
			(function (t, r, a, c, k, i, n, g) {
				t['ROIDataObject'] = k;
				t[k] = t[k] || function () {
					(t[k].q = t[k].q || []).push(arguments)
				}, t[k].c = i;
				n = r.createElement(a),
					g = r.getElementsByTagName(a)[0];
				n.async = 1;
				n.src = c;
				g.parentNode.insertBefore(n, g)
			})(window, document, 'script', <?php echo wp_json_encode( esc_url_raw( $url ) ); ?>, 'heureka', '<?php echo esc_attr( $country ); ?>');
		</script>
		<!-- End Heureka OCM v2 PRODUCT DETAIL script -->
		<?php
	}

	/**
	 * Resolve conversion-tracking country code.
	 *
	 * Normalizes legacy value `cs` (incorrectly used in previous releases — that is the
	 * ISO 639-1 language code) to the correct ISO 3166-1 country code `cz` expected by
	 * the Heureka SDK.
	 */
	private function get_conversion_tracking_country(): string {
		$country = (string) $this->settings_repository->get_conversion_tracking_setting( 'country' );

		if ( '' === $country || 'cs' === $country ) {
			return 'cz';
		}

		return $country;
	}
}
