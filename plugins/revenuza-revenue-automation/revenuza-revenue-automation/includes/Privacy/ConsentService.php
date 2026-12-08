<?php
/**
 * Authoritative Customer Consent Enforcement Service.
 *
 * Enforces explicit, unassumed, revocable customer consent across all outbound
 * WhatsApp messaging paths in compliance with WordPress.org guidelines and Meta policy.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Privacy;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Cart\CartRepository;
use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class ConsentService
 */
final class ConsentService {

	/**
	 * Order and user meta key for explicit WhatsApp consent.
	 */
	public const CONSENT_META_KEY = '_revenuza_whatsapp_consent';

	/**
	 * Order and user meta key for consent timestamp.
	 */
	public const CONSENT_TIMESTAMP_KEY = '_revenuza_whatsapp_consent_timestamp';

	/**
	 * Order and user meta key for consent capture source.
	 */
	public const CONSENT_SOURCE_KEY = '_revenuza_whatsapp_consent_source';

	/**
	 * User meta key for marketing opt-out / revocation.
	 */
	public const OPT_OUT_META_KEY = '_revenuza_marketing_opt_out';

	/**
	 * Form field name for checkout consent checkbox.
	 */
	public const CHECKOUT_FIELD_NAME = 'revenuza_whatsapp_consent';

	/**
	 * Namespaced field ID for WooCommerce Blocks Additional Checkout Fields API.
	 */
	public const BLOCKS_FIELD_ID = 'revenuza/whatsapp_consent';

	/**
	 * In-memory execution registry tracking verified consent values evaluated during the current request lifecycle.
	 *
	 * @var array<int, bool>
	 */
	private static array $current_execution_consent = array();

	/**
	 * Reset in-memory execution consent registry.
	 *
	 * Used between test runs and request boundaries.
	 *
	 * @return void
	 */
	public static function reset_execution_consent(): void {
		self::$current_execution_consent = array();
	}

	/**
	 * Initialize checkout consent hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Modern WooCommerce Blocks additional checkout fields (WooCommerce 8.9+).
		add_action( 'woocommerce_init', array( self::class, 'register_blocks_checkout_fields' ) );

		// WooCommerce Blocks Store API updates and schemas.
		add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_store_api_extensions' ) );

		// Hook when Blocks saves additional checkout fields to order/customer.
		add_action( 'woocommerce_set_additional_field_value', array( self::class, 'handle_set_additional_field_value' ), 10, 4 );

		// Classic WooCommerce Checkout hook: render opt-in checkbox before submit button.
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'render_checkout_consent_checkbox' ), 20 );

		// Capture consent when order is created/processed.
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'handle_checkout_order_processed' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'handle_store_api_checkout_consent' ), 10, 2 );
	}

	/**
	 * Register WooCommerce Blocks additional checkout field for WhatsApp consent.
	 *
	 * Uses supported WooCommerce 8.9+ Blocks Additional Checkout Fields API to inject
	 * a customer-facing, unchecked-by-default WhatsApp opt-in checkbox into the Checkout Block.
	 *
	 * @return void
	 */
	public static function register_blocks_checkout_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		$label = (string) apply_filters(
			'revenuza_checkout_consent_label',
			__( 'I agree to receive order updates, status notifications, and recovery reminders via WhatsApp.', 'revenuza-revenue-automation' )
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::BLOCKS_FIELD_ID,
				'label'             => $label,
				'location'          => 'order',
				'type'              => 'checkbox',
				'required'          => false,
				'sanitize_callback' => array( self::class, 'sanitize_blocks_consent_value' ),
				'validate_callback' => array( self::class, 'validate_blocks_consent_value' ),
			)
		);
	}

	/**
	 * Sanitize WooCommerce Blocks consent checkbox value.
	 * Explicitly maps truthy values ('yes', '1', true, 1) to 'yes', and all others to 'no'.
	 *
	 * @param mixed $value Raw input value.
	 * @return string 'yes' or 'no'
	 */
	public static function sanitize_blocks_consent_value( $value ): string {
		if ( 'yes' === $value || '1' === $value || true === $value || 1 === $value ) {
			return 'yes';
		}
		return 'no';
	}

	/**
	 * Validate WooCommerce Blocks consent checkbox value.
	 *
	 * @param mixed $value Sanitized input value.
	 * @return bool Always returns true as opt-in is voluntary (never required).
	 */
	public static function validate_blocks_consent_value( $value ): bool {
		unset( $value );
		return true;
	}

	/**
	 * Register Store API schema extensions and update callbacks for WooCommerce Blocks.
	 *
	 * @return void
	 */
	public static function register_store_api_extensions(): void {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => 'revenuza',
					'callback'  => array( self::class, 'handle_store_api_cart_update' ),
				)
			);
		}

		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => 'cart',
					'namespace'       => 'revenuza',
					'data_callback'   => array( self::class, 'get_store_api_cart_data' ),
					'schema_callback' => array( self::class, 'get_store_api_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
	}

	/**
	 * Provide Store API cart extension data.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_store_api_cart_data(): array {
		$consent = 'no';
		if ( function_exists( 'WC' ) && null !== WC()->session ) {
			$consent = (string) ( WC()->session->get( 'revenuza_whatsapp_consent' ) ?? 'no' );
		}
		return array(
			'whatsapp_consent' => $consent,
		);
	}

	/**
	 * Provide Store API schema for cart extension data.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_store_api_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'whatsapp_consent' => array(
					'description' => __( 'Customer WhatsApp consent choice (yes/no).', 'revenuza-revenue-automation' ),
					'type'        => 'string',
					'enum'        => array( 'yes', 'no' ),
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Handle Store API cart update callback from Blocks frontend.
	 *
	 * @param array<string, mixed> $data Extension payload.
	 * @return void
	 */
	public static function handle_store_api_cart_update( array $data ): void {
		if ( ! isset( $data['whatsapp_consent'] ) && ! isset( $data['consent'] ) ) {
			return;
		}

		$raw_consent  = $data['whatsapp_consent'] ?? $data['consent'];
		$is_consented = ( 'yes' === $raw_consent || '1' === $raw_consent || true === $raw_consent || 1 === $raw_consent );
		$consent_val  = $is_consented ? 'yes' : 'no';

		if ( function_exists( 'WC' ) && null !== WC()->session ) {
			WC()->session->set( 'revenuza_whatsapp_consent', $consent_val );
		}
	}

	/**
	 * Handle additional checkout field value saved by WooCommerce Blocks.
	 *
	 * @param string $key       Registered field ID.
	 * @param mixed  $value     Submitted field value.
	 * @param string $group     Field group ('order', 'contact', etc.).
	 * @param mixed  $wc_object WC_Order or WC_Customer instance.
	 * @return void
	 */
	public static function handle_set_additional_field_value( string $key, $value, string $group = 'order', $wc_object = null ): void {
		unset( $group );

		if ( self::BLOCKS_FIELD_ID !== $key && self::CHECKOUT_FIELD_NAME !== $key ) {
			return;
		}

		$is_consented = ( 'yes' === $value || '1' === $value || true === $value || 1 === $value );

		$order_id = 0;
		if ( $wc_object instanceof WC_Order ) {
			$order_id = (int) $wc_object->get_id();
			self::record_order_consent( $order_id, $is_consented, 'checkout_blocks' );
		} elseif ( is_numeric( $wc_object ) && (int) $wc_object > 0 ) {
			$order_id = (int) $wc_object;
			self::record_order_consent( $order_id, $is_consented, 'checkout_blocks' );
		}

		if ( $order_id > 0 ) {
			self::$current_execution_consent[ $order_id ] = $is_consented;
		}
	}

	/**
	 * Render customer-facing WhatsApp opt-in checkbox on checkout.
	 * Explicit, clear, and unchecked by default.
	 *
	 * @return void
	 */
	public static function render_checkout_consent_checkbox(): void {
		$label = (string) apply_filters(
			'revenuza_checkout_consent_label',
			__( 'I agree to receive order updates, status notifications, and recovery reminders via WhatsApp.', 'revenuza-revenue-automation' )
		);

		?>
		<p class="form-row revenuza-whatsapp-consent-wrapper" style="margin: 12px 0 16px 0;">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox" style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; line-height: 1.4; cursor: pointer;">
				<input type="checkbox"
					class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox"
					name="<?php echo esc_attr( self::CHECKOUT_FIELD_NAME ); ?>"
					id="<?php echo esc_attr( self::CHECKOUT_FIELD_NAME ); ?>"
					value="yes"
					style="margin-top: 3px;" />
				<span class="woocommerce-terms-and-conditions-checkbox-text">
					<?php echo esc_html( $label ); ?>
				</span>
			</label>
		</p>
		<?php
	}

	/**
	 * Handle checkout order processed: record explicit consent on order and user.
	 *
	 * @param int                  $order_id    Order ID.
	 * @param array<string, mixed> $posted_data Posted checkout form data.
	 * @param WC_Order|null        $order       Order instance.
	 * @return void
	 */
	public static function handle_checkout_order_processed( int $order_id, $posted_data = array(), ?WC_Order $order = null ): void {
		unset( $order );

		if ( $order_id <= 0 ) {
			return;
		}

		$is_consented = false;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- standard WooCommerce checkout submission.
		if ( isset( $_POST[ self::CHECKOUT_FIELD_NAME ] ) && ( 'yes' === $_POST[ self::CHECKOUT_FIELD_NAME ] || '1' === $_POST[ self::CHECKOUT_FIELD_NAME ] ) ) {
			$is_consented = true;
		} elseif ( is_array( $posted_data ) && isset( $posted_data[ self::CHECKOUT_FIELD_NAME ] ) && ( 'yes' === $posted_data[ self::CHECKOUT_FIELD_NAME ] || '1' === $posted_data[ self::CHECKOUT_FIELD_NAME ] ) ) {
			$is_consented = true;
		}

		self::record_order_consent( $order_id, $is_consented, 'checkout' );
		self::clear_session_consent();
	}

	/**
	 * Handle WooCommerce Store API (Blocks) checkout consent from request.
	 *
	 * Strict Consent Precedence Hierarchy:
	 * 1. Current Store API Request parameters:
	 *    - Parses additional_fields (Blocks Additional Checkout Fields API),
	 *      registered field ID ('revenuza/whatsapp_consent'), top-level parameter
	 *      ('revenuza_whatsapp_consent'), and namespaced extensions payload.
	 *    - Only explicitly recognized positive values ('yes', '1', true, 1) grant consent.
	 *    - Explicit refusal, unchecked, null, empty string, or malformed inputs strictly fail closed to 'no'.
	 * 2. Invalid Request Object / Absent Request Field Fallback:
	 *    - If the request is not an object or does not implement get_param(), or if the
	 *      consent parameter is absent from the current request:
	 *      * Only consent verified during the current request execution (e.g. via
	 *        woocommerce_set_additional_field_value) is accepted.
	 *      * If no verified current-execution value exists, strictly fail closed to 'no'.
	 *      * Never grant consent merely because existing or draft order metadata says 'yes'.
	 * 3. Registered Customer Revocation Precedence:
	 *    - Customer-level marketing opt-out (_revenuza_marketing_opt_out = 'yes' or _revenuza_whatsapp_consent = 'no')
	 *      strictly overrides order-level opt-in.
	 * 4. Final Outbound Consent Checks:
	 *    - Authoritative verification at the exact outbound transmission point (check_consent_for_message)
	 *      guarantees that queued messages and retries cannot send without active, un-revoked consent.
	 * 5. Zero Session Reliance & Session Isolation:
	 *    - Stale WooCommerce session data is NEVER consulted to grant consent to an order.
	 *    - Stale session value cannot override an explicit refusal or missing consent.
	 *    - Clears temporary session consent upon order completion to prevent leakage to subsequent orders/carts.
	 *
	 * @param WC_Order         $order   Order instance.
	 * @param \WP_REST_Request $request Store API REST request.
	 * @return void
	 */
	public static function handle_store_api_checkout_consent( WC_Order $order, $request ): void {
		$order_id = $order->get_id();
		if ( $order_id <= 0 ) {
			return;
		}

		if ( ! is_object( $request ) || ! method_exists( $request, 'get_param' ) ) {
			$is_consented = isset( self::$current_execution_consent[ $order_id ] )
				? (bool) self::$current_execution_consent[ $order_id ]
				: false;

			self::$current_execution_consent[ $order_id ] = $is_consented;
			self::record_order_consent( $order_id, $is_consented, 'checkout_blocks' );
			self::clear_session_consent();
			return;
		}

		$param_found = false;
		$raw_value   = null;

		// 1. Supported WooCommerce Blocks Additional Checkout Fields API payload
		$additional = $request->get_param( 'additional_fields' );
		if ( is_array( $additional ) ) {
			if ( array_key_exists( self::BLOCKS_FIELD_ID, $additional ) ) {
				$param_found = true;
				$raw_value   = $additional[ self::BLOCKS_FIELD_ID ];
			} elseif ( array_key_exists( self::CHECKOUT_FIELD_NAME, $additional ) ) {
				$param_found = true;
				$raw_value   = $additional[ self::CHECKOUT_FIELD_NAME ];
			}
		}

		// 2. Namespaced 'extensions' payload
		if ( ! $param_found ) {
			$extensions = $request->get_param( 'extensions' );
			if ( is_array( $extensions ) ) {
				if ( isset( $extensions['revenuza'] ) && is_array( $extensions['revenuza'] ) && array_key_exists( 'whatsapp_consent', $extensions['revenuza'] ) ) {
					$param_found = true;
					$raw_value   = $extensions['revenuza']['whatsapp_consent'];
				} elseif ( array_key_exists( self::BLOCKS_FIELD_ID, $extensions ) ) {
					$param_found = true;
					$raw_value   = $extensions[ self::BLOCKS_FIELD_ID ];
				}
			}
		}

		// 3. Registered Blocks field ID ('revenuza/whatsapp_consent')
		if ( ! $param_found ) {
			$val = $request->get_param( self::BLOCKS_FIELD_ID );
			if ( null !== $val && '' !== $val ) {
				$param_found = true;
				$raw_value   = $val;
			}
		}

		// 4. Top-level parameter matching CHECKOUT_FIELD_NAME ('revenuza_whatsapp_consent')
		if ( ! $param_found ) {
			$val = $request->get_param( self::CHECKOUT_FIELD_NAME );
			if ( null !== $val && '' !== $val ) {
				$param_found = true;
				$raw_value   = $val;
			}
		}

		// 5. If not found by non-empty checks, check if explicitly passed as null/empty/false
		if ( ! $param_found ) {
			if ( method_exists( $request, 'has_param' ) ) {
				if ( $request->has_param( self::BLOCKS_FIELD_ID ) ) {
					$param_found = true;
					$raw_value   = $request->get_param( self::BLOCKS_FIELD_ID );
				} elseif ( $request->has_param( self::CHECKOUT_FIELD_NAME ) ) {
					$param_found = true;
					$raw_value   = $request->get_param( self::CHECKOUT_FIELD_NAME );
				}
			}
		}

		// Resolve consent strictly based on current request or verified current execution
		if ( $param_found ) {
			// Explicit input provided in the current request.
			// Only explicitly recognized positive values ('yes', '1', true, 1) qualify.
			// Explicit 'no', unchecked (false), null, empty string, or malformed strings fail closed to false.
			$is_consented = ( 'yes' === $raw_value || '1' === $raw_value || true === $raw_value || 1 === $raw_value );
		} elseif ( isset( self::$current_execution_consent[ $order_id ] ) ) {
			// Field was handled during this exact request execution via woocommerce_set_additional_field_value
			$is_consented = self::$current_execution_consent[ $order_id ];
		} else {
			// Field was completely omitted from the current checkout request and not provided in this execution.
			// Missing or unchecked final consent cannot grant permission.
			// Stale draft order metadata ('yes') must NOT override an omitted/missing choice.
			$is_consented = false;
		}

		// Record authoritative consent choice for this order
		self::$current_execution_consent[ $order_id ] = $is_consented;
		self::record_order_consent( $order_id, $is_consented, 'checkout_blocks' );

		// Clear temporary session consent upon order completion so it cannot leak to subsequent orders or carts.
		self::clear_session_consent();
	}

	/**
	 * Clear temporary session consent data upon order completion or reset.
	 *
	 * Ensures stale session consent choices cannot leak to subsequent orders or carts.
	 *
	 * @return void
	 */
	public static function clear_session_consent(): void {
		if ( function_exists( 'WC' ) && null !== WC()->session ) {
			if ( method_exists( WC()->session, '__unset' ) ) {
				WC()->session->__unset( 'revenuza_whatsapp_consent' );
			}
			if ( method_exists( WC()->session, 'set' ) ) {
				WC()->session->set( 'revenuza_whatsapp_consent', null );
			}
		}
	}

	/**
	 * Record explicit consent on an order.
	 *
	 * @param int    $order_id  WooCommerce Order ID.
	 * @param bool   $consented Whether explicit consent was granted.
	 * @param string $source    Source of consent ('checkout', 'admin', etc.).
	 * @return void
	 */
	public static function record_order_consent( int $order_id, bool $consented, string $source = 'checkout' ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$consent_val = $consented ? 'yes' : 'no';
		$now         = current_time( 'mysql' );

		$order->update_meta_data( self::CONSENT_META_KEY, $consent_val );
		$order->update_meta_data( self::CONSENT_TIMESTAMP_KEY, $now );
		$order->update_meta_data( self::CONSENT_SOURCE_KEY, sanitize_key( $source ) );
		$order->save();

		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			self::record_customer_consent( $customer_id, $consented, $source );
		}

		Logger::log(
			'info',
			'Customer consent recorded for order.',
			array(
				'order_id'    => $order_id,
				'consented'   => $consent_val,
				'source'      => $source,
				'customer_id' => $customer_id,
			)
		);
	}

	/**
	 * Record explicit consent on a registered customer/user account.
	 *
	 * @param int    $customer_id WordPress User / Customer ID.
	 * @param bool   $consented   Whether explicit consent was granted.
	 * @param string $source      Consent capture source.
	 * @return void
	 */
	public static function record_customer_consent( int $customer_id, bool $consented, string $source = 'checkout' ): void {
		if ( $customer_id <= 0 ) {
			return;
		}

		$consent_val = $consented ? 'yes' : 'no';
		$now         = current_time( 'mysql' );

		update_user_meta( $customer_id, self::CONSENT_META_KEY, $consent_val );
		update_user_meta( $customer_id, self::CONSENT_TIMESTAMP_KEY, $now );
		update_user_meta( $customer_id, self::CONSENT_SOURCE_KEY, sanitize_key( $source ) );

		if ( ! $consented ) {
			update_user_meta( $customer_id, self::OPT_OUT_META_KEY, 'yes' );
		} else {
			delete_user_meta( $customer_id, self::OPT_OUT_META_KEY );
		}
	}

	/**
	 * Record explicit consent on an abandoned cart record.
	 *
	 * @param int    $cart_id   Cart record ID.
	 * @param bool   $consented Whether explicit consent was granted.
	 * @param string $source    Consent capture source.
	 * @return void
	 */
	public static function record_cart_consent( int $cart_id, bool $consented, string $source = 'checkout' ): void {
		if ( $cart_id <= 0 ) {
			return;
		}

		$repo = new CartRepository();
		$cart = $repo->find( $cart_id );

		if ( ! $cart ) {
			return;
		}

		$consent_val = $consented ? 'yes' : 'no';
		$now         = current_time( 'mysql' );

		$repo->upsert(
			array(
				'id'           => $cart_id,
				'consent'      => $consent_val,
				'consented_at' => $now,
			)
		);

		$cust_id = absint( $cart['customer_id'] ?? 0 );
		if ( $cust_id > 0 ) {
			self::record_customer_consent( $cust_id, $consented, $source );
		}
	}

	/**
	 * Revoke consent for a customer user account.
	 *
	 * @param int $customer_id Customer user ID.
	 * @return void
	 */
	public static function revoke_customer_consent( int $customer_id ): void {
		if ( $customer_id <= 0 ) {
			return;
		}

		self::record_customer_consent( $customer_id, false, 'user_revocation' );

		Logger::log(
			'info',
			'Customer WhatsApp consent revoked.',
			array( 'customer_id' => $customer_id )
		);
	}

	/**
	 * Revoke consent for a specific order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function revoke_order_consent( int $order_id ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		self::record_order_consent( $order_id, false, 'order_revocation' );
	}

	/**
	 * Verify whether an order has valid, explicit, un-revoked WhatsApp consent.
	 *
	 * Consent is NOT assumed from an existing order or phone number.
	 * Legacy records without valid consent evidence are treated as unconsented.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return bool
	 */
	public static function has_order_consent( int $order_id ): bool {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		$consent = (string) $order->get_meta( self::CONSENT_META_KEY );

		// Strict check: must explicitly be 'yes'. Missing, null, empty, or 'no' means no consent.
		if ( 'yes' !== $consent ) {
			return false;
		}

		// Recheck customer user meta if linked to a registered account:
		// If user subsequently opted out or revoked consent, that revocation takes precedence.
		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 ) {
			$user_consent = get_user_meta( $customer_id, self::CONSENT_META_KEY, true );
			$user_opt_out = get_user_meta( $customer_id, self::OPT_OUT_META_KEY, true );

			if ( 'no' === $user_consent || 'yes' === $user_opt_out ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Verify whether an abandoned cart has valid, explicit, un-revoked consent.
	 *
	 * @param int|array<string, mixed> $cart_or_id Abandoned Cart ID or cart array.
	 * @return bool
	 */
	public static function has_cart_consent( $cart_or_id ): bool {
		if ( is_array( $cart_or_id ) ) {
			$cart = $cart_or_id;
		} else {
			$cart_id = (int) $cart_or_id;
			if ( $cart_id <= 0 ) {
				return false;
			}

			$repo = new CartRepository();
			$cart = $repo->find( $cart_id );
		}

		if ( ! $cart ) {
			return false;
		}

		$cust_id = absint( $cart['customer_id'] ?? 0 );
		if ( $cust_id > 0 ) {
			$user_consent = get_user_meta( $cust_id, self::CONSENT_META_KEY, true );
			$user_opt_out = get_user_meta( $cust_id, self::OPT_OUT_META_KEY, true );

			// Explicit customer marketing opt-out or consent revocation strictly takes precedence over cart status.
			if ( 'no' === $user_consent || 'yes' === $user_opt_out ) {
				return false;
			}
		}

		$consent = (string) ( $cart['consent'] ?? 'no' );

		// 1. Explicit consent recorded on the cart itself.
		if ( 'yes' === $consent ) {
			return true;
		}

		// 2. Explicit consent already recorded on registered customer account.
		// Note: Never infer consent from login status alone; must verify explicit recorded 'yes'.
		if ( $cust_id > 0 && self::has_customer_consent( $cust_id ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Verify whether a customer user account has valid, explicit, un-revoked consent.
	 *
	 * @param int $customer_id Customer user ID.
	 * @return bool
	 */
	public static function has_customer_consent( int $customer_id ): bool {
		if ( $customer_id <= 0 ) {
			return false;
		}

		$consent = get_user_meta( $customer_id, self::CONSENT_META_KEY, true );
		$opt_out = get_user_meta( $customer_id, self::OPT_OUT_META_KEY, true );

		return ( 'yes' === $consent && 'yes' !== $opt_out );
	}

	/**
	 * Authoritative consent check evaluated at the final outbound-message execution point.
	 *
	 * Inspects message record context, rechecks current consent state, and ensures
	 * scheduled jobs, retries, and workers cannot send without valid consent.
	 *
	 * @param array<string, mixed> $message Queued message row from revenuza_messages table.
	 * @return array{consented: bool, reason: string}
	 */
	public static function check_consent_for_message( array $message ): array {
		$order_id    = absint( $message['order_id'] ?? 0 );
		$cart_id     = absint( $message['cart_id'] ?? 0 );
		$customer_id = absint( $message['customer_id'] ?? 0 );

		if ( $order_id > 0 ) {
			if ( ! self::has_order_consent( $order_id ) ) {
				return array(
					'consented' => false,
					'reason'    => sprintf(
						/* translators: %d: WooCommerce Order ID */
						__( 'Customer has not given explicit WhatsApp consent for order #%d or consent was revoked.', 'revenuza-revenue-automation' ),
						$order_id
					),
				);
			}

			return array(
				'consented' => true,
				'reason'    => 'Valid explicit consent verified for order.',
			);
		}

		if ( $cart_id > 0 ) {
			if ( ! self::has_cart_consent( $cart_id ) ) {
				return array(
					'consented' => false,
					'reason'    => sprintf(
						/* translators: %d: Abandoned Cart ID */
						__( 'Customer has not given explicit WhatsApp consent for abandoned cart #%d or consent was revoked.', 'revenuza-revenue-automation' ),
						$cart_id
					),
				);
			}

			return array(
				'consented' => true,
				'reason'    => 'Valid explicit consent verified for abandoned cart.',
			);
		}

		if ( $customer_id > 0 ) {
			if ( ! self::has_customer_consent( $customer_id ) ) {
				return array(
					'consented' => false,
					'reason'    => sprintf(
						/* translators: %d: Customer ID */
						__( 'Customer #%d has not given explicit WhatsApp consent or has opted out.', 'revenuza-revenue-automation' ),
						$customer_id
					),
				);
			}

			return array(
				'consented' => true,
				'reason'    => 'Valid explicit consent verified for customer.',
			);
		}

		// Recipient has no order, cart, or customer record associated with consent.
		return array(
			'consented' => false,
			'reason'    => __( 'No verifiable customer consent record found for recipient.', 'revenuza-revenue-automation' ),
		);
	}
}
