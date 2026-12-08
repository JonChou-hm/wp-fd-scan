<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles gift card application and removal at cart/checkout.
 * Gift cards are NOT coupons — they use a separate system.
 */
class Wpcgc_Cart_Handler {

	const SESSION_KEY = 'wpcgc_applied_cards';

	/**
	 * Gift card fees of the current cart calculation: [ fee name => gross debit amount ].
	 *
	 * @var array
	 */
	private static $gift_card_fees = [];

	/**
	 * Card ID of each gift card fee of the current cart calculation: [ fee name => card ID ].
	 *
	 * @var array
	 */
	private static $gift_card_fee_cards = [];

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Apply gift card as a negative fee
		add_action( 'woocommerce_cart_calculate_fees', [ __CLASS__, 'apply_gift_card_discount' ] );
		add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', [ __CLASS__, 'fix_gift_card_fee_taxes' ], 10, 2 );

		// Render gift card input field at checkout
		add_action( 'woocommerce_review_order_before_payment', [ __CLASS__, 'render_gift_card_field' ], 5 );
		add_action( 'woocommerce_before_cart_totals', [ __CLASS__, 'render_gift_card_field' ] );

		// AJAX handlers
		add_action( 'wp_ajax_wpcgc_apply_card', [ __CLASS__, 'ajax_apply' ] );
		add_action( 'wp_ajax_nopriv_wpcgc_apply_card', [ __CLASS__, 'ajax_apply' ] );
		add_action( 'wp_ajax_wpcgc_remove_card', [ __CLASS__, 'ajax_remove' ] );
		add_action( 'wp_ajax_nopriv_wpcgc_remove_card', [ __CLASS__, 'ajax_remove' ] );
		add_action( 'wp_ajax_wpcgc_frontend_upload_image', [ __CLASS__, 'ajax_upload_image' ] );
		add_action( 'wp_ajax_nopriv_wpcgc_frontend_upload_image', [ __CLASS__, 'ajax_upload_image' ] );

		// Set the correct cart item price from gift card data
		add_action( 'woocommerce_before_calculate_totals', [ __CLASS__, 'set_gift_card_cart_price' ] );
		add_filter( 'woocommerce_get_cart_item_from_session', [ __CLASS__, 'get_cart_item_from_session' ], 10, 3 );

		// Render modal in footer
		add_action( 'wp_footer', [ __CLASS__, 'render_cart_preview_modal' ] );

		// Enqueue frontend scripts on cart/checkout
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );

		// WooCommerce Cart/Checkout Blocks integration (Slot/Fill + Store API)
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_block_scripts' ] );

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', [ __CLASS__, 'register_store_api' ] );
		}

		// Restrict coupons on gift cards if enabled
		add_filter( 'woocommerce_coupon_is_valid_for_product', [ __CLASS__, 'validate_coupon_for_gift_card' ], 10, 4 );
	}

	/**
	 * Set gift card product price in cart based on selected amount.
	 */
	public static function set_gift_card_cart_price( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( isset( $cart_item['wpcgc_data']['price'] ) ) {
				$cart_item['data']->set_price( floatval( $cart_item['wpcgc_data']['price'] ) );
			} elseif ( isset( $cart_item['wpcgc_data']['amount'] ) ) {
				$cart_item['data']->set_price( floatval( $cart_item['wpcgc_data']['amount'] ) );
			}
		}
	}

	/**
	 * Restore gift card price when loading cart item from session.
	 */
	public static function get_cart_item_from_session( $cart_item, $values, $key ) {
		if ( isset( $cart_item['wpcgc_data']['price'] ) ) {
			$cart_item['data']->set_price( floatval( $cart_item['wpcgc_data']['price'] ) );
		} elseif ( isset( $cart_item['wpcgc_data']['amount'] ) ) {
			$cart_item['data']->set_price( floatval( $cart_item['wpcgc_data']['amount'] ) );
		}
		return $cart_item;
	}

	/**
	 * Prevent discount coupons from being applied to gift card products if restricted in settings.
	 */
	public static function validate_coupon_for_gift_card( $valid, $product, $coupon, $values ) {
		if ( ! $valid || ! $product ) {
			return $valid;
		}

		if ( 'wpcgc_gift_card' === $product->get_type() ) {
			$settings = get_option( 'wpcgc_settings', [] );
			if ( isset( $settings['disable_coupons'] ) && 'yes' === $settings['disable_coupons'] ) {
				return false;
			}
		}

		return $valid;
	}

	/**
	 * Apply gift card(s) as negative fees.
	 */
	public static function apply_gift_card_discount( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		self::$gift_card_fees      = [];
		self::$gift_card_fee_cards = [];

		$applied = self::get_applied_cards();

		if ( empty( $applied ) ) {
			return;
		}

		// Block gift card usage when cart contains gift card products
		$settings         = get_option( 'wpcgc_settings', [] );
		$allow_gc_purchase = ( $settings['allow_gc_purchase'] ?? 'no' ) === 'yes';

		if ( ! $allow_gc_purchase ) {
			foreach ( $cart->get_cart() as $cart_item ) {
				$item_product = $cart_item['data'];

				if ( $item_product instanceof WC_Product && 'wpcgc_gift_card' === $item_product->get_type() ) {
					// Auto-remove all applied gift cards
					self::save_applied_cards( [] );

					wc_add_notice(
						__( 'Gift cards have been removed because your cart contains a gift card product.', 'wpc-egift-cards' ),
						'notice'
					);

					return;
				}
			}
		}

		// Payable amount INCLUDING taxes. cart_contents_total / shipping_total are
		// tax-exclusive (even when prices are entered tax-inclusive), so the tax
		// portions must be added back. get_total() is 0 at this stage because WC
		// hasn't finalized calculate_totals() yet.
		$cart_total = floatval( $cart->get_cart_contents_total() )
		             + floatval( $cart->get_cart_contents_tax() )
		             + floatval( $cart->get_shipping_total() )
		             + floatval( $cart->get_shipping_tax() );

		// Fees added by other plugins before this callback.
		foreach ( $cart->get_fees() as $existing_fee ) {
			$cart_total += floatval( $existing_fee->amount );
		}

		$cart_total = round( $cart_total, wc_get_price_decimals() );

		if ( $cart_total <= 0 ) {
			return;
		}

		$remaining = $cart_total;

		foreach ( $applied as $code => $card_id ) {
			if ( $remaining <= 0 ) {
				break;
			}

			$card = Wpcgc_Card_Manager::get( $card_id );

			if ( ! $card || 'active' !== $card->status || $card->current_balance <= 0 ) {
				continue;
			}

			$debit_amount = min( $card->current_balance, $remaining );

			$fee_name = sprintf(
				/* translators: %s: gift card code */
				__( 'Gift Card (%s)', 'wpc-egift-cards' ),
				Wpcgc_Card_Manager::format_code( $code )
			);

			$cart->add_fee(
				$fee_name,
				- $debit_amount,
				false, // Not taxable
				''
			);

			// Remember the exact gross amount so it can be enforced in fix_gift_card_fee_taxes().
			self::$gift_card_fees[ $fee_name ]      = $debit_amount;
			self::$gift_card_fee_cards[ $fee_name ] = (int) $card_id;

			$remaining -= $debit_amount;
		}
	}

	/**
	 * Get the gift card ID a cart fee belongs to (empty if it is not a gift card fee).
	 *
	 * @param string $fee_name Fee name.
	 * @return int
	 */
	public static function get_fee_card_id( $fee_name ) {
		return isset( self::$gift_card_fee_cards[ $fee_name ] ) ? self::$gift_card_fee_cards[ $fee_name ] : 0;
	}

	/**
	 * Make a gift card fee reduce the payable total by exactly the debited amount.
	 *
	 * WooCommerce splits the taxes of ANY negative fee across the cart items (the
	 * "taxable" flag is ignored), treating the fee as a tax-exclusive discount.
	 * A 20.00 gift card with 22% VAT would therefore reduce the total by 24.40.
	 * A gift card is a payment method, not a discount, so no tax is applied to
	 * the fee and its total is forced to the exact debited amount (this also
	 * bypasses WC's tax-exclusive clamp on negative fees).
	 *
	 * @param array  $taxes Calculated fee taxes (in cents).
	 * @param object $fee   Internal fee data (passed by object handle, in cents).
	 * @return array
	 */
	public static function fix_gift_card_fee_taxes( $taxes, $fee ) {
		if ( ! is_object( $fee ) || empty( $fee->object ) || ! isset( $fee->object->name ) ) {
			return $taxes;
		}

		$name = $fee->object->name;

		if ( ! isset( self::$gift_card_fees[ $name ] ) ) {
			return $taxes;
		}

		$fee->total = wc_add_number_precision( - self::$gift_card_fees[ $name ] );

		return [];
	}

	/**
	 * AJAX: Handle frontend image upload for gift cards.
	 */
	public static function ajax_upload_image() {
		check_ajax_referer( 'wpcgc-nonce', 'nonce' );

		// Rate limiting for uploads (15 per hour)
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		$limit_key = 'wpcgc_upload_limit_' . md5( $ip );
		$attempts  = (int) get_transient( $limit_key );

		if ( $attempts > 15 ) {
			wp_send_json_error( [ 'message' => __( 'Too many uploads. Please try again later.', 'wpc-egift-cards' ) ] );
		}
		set_transient( $limit_key, $attempts + 1, HOUR_IN_SECONDS );

		if ( empty( $_FILES['wpcgc_image'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file uploaded.', 'wpc-egift-cards' ) ] );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File is handled by wp_handle_upload() below.
		$file = $_FILES['wpcgc_image'];

		// Validate type
		$allowed_mimes = [
			'jpg|jpeg|jpe' => 'image/jpeg',
			'gif'          => 'image/gif',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
		];

		$file_type = wp_check_filetype( $file['name'], $allowed_mimes );
		if ( ! $file_type['ext'] ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Only JPG, PNG, GIF, and WEBP are allowed.', 'wpc-egift-cards' ) ] );
		}

		// Validate size (max 2MB)
		if ( $file['size'] > 2 * 1024 * 1024 ) {
			wp_send_json_error( [ 'message' => __( 'File size exceeds 2MB.', 'wpc-egift-cards' ) ] );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$upload_overrides = [ 'test_form' => false, 'mimes' => $allowed_mimes ];
		$movefile         = wp_handle_upload( $file, $upload_overrides );

		if ( $movefile && empty( $movefile['error'] ) ) {
			// Create attachment
			$attachment = [
				'post_mime_type' => $movefile['type'],
				'post_title'     => sanitize_file_name( $file['name'] ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			];

			$attach_id = wp_insert_attachment( $attachment, $movefile['file'] );

			if ( ! is_wp_error( $attach_id ) ) {
				$attach_data = wp_generate_attachment_metadata( $attach_id, $movefile['file'] );
				wp_update_attachment_metadata( $attach_id, $attach_data );

				// Tag as temporary upload for garbage collection
				update_post_meta( $attach_id, '_wpcgc_temp_upload', time() );

				wp_send_json_success( [
					'attachment_id' => $attach_id,
					'url'           => $movefile['url'],
				] );
			}
		}

		wp_send_json_error( [ 'message' => $movefile['error'] ?? __( 'Failed to upload image.', 'wpc-egift-cards' ) ] );
	}

	/**
	 * AJAX: Apply a gift card.
	 */
	public static function ajax_apply() {
		check_ajax_referer( 'wpcgc-nonce', 'nonce' );

		$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) : '';
		$result = self::apply_card( $code );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Validate a gift card code and add it to the session.
	 * Shared by the classic AJAX handler and the Cart/Checkout blocks (Store API).
	 *
	 * @param string $code Gift card code entered by the customer.
	 * @return array|WP_Error [ 'message' => string, 'balance' => float, 'code' => string ] or WP_Error.
	 */
	public static function apply_card( $code ) {
		// Rate limiting for apply attempts (20 per hour)
		$ip        = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		$limit_key = 'wpcgc_apply_limit_' . md5( $ip );
		$attempts  = (int) get_transient( $limit_key );

		if ( $attempts > 20 ) {
			return new WP_Error( 'wpcgc_rate_limited', __( 'Too many attempts. Please try again later.', 'wpc-egift-cards' ) );
		}
		set_transient( $limit_key, $attempts + 1, HOUR_IN_SECONDS );

		$code = sanitize_text_field( $code );

		if ( empty( $code ) ) {
			return new WP_Error( 'wpcgc_empty_code', __( 'Please enter a gift card code.', 'wpc-egift-cards' ) );
		}

		// Check if card can be redeemed
		$can_redeem = Wpcgc_Balance_Engine::can_redeem( $code );

		if ( is_wp_error( $can_redeem ) ) {
			return $can_redeem;
		}

		$card = Wpcgc_Card_Manager::get_by_code( $code );

		// Prevent applying a card the customer just purchased in cart
		if ( $card->order_id ) {
			$order = wc_get_order( $card->order_id );

			if ( $order && ! in_array( $order->get_status(), [ 'completed', 'processing' ], true ) ) {
				return new WP_Error( 'wpcgc_not_available', __( 'This gift card is not yet available for use.', 'wpc-egift-cards' ) );
			}
		}

		// Check if cart contains gift card products and setting disallows it
		if ( self::cart_blocks_gift_card_use() ) {
			return new WP_Error( 'wpcgc_gc_in_cart', __( 'Gift cards cannot be used to purchase gift card products.', 'wpc-egift-cards' ) );
		}

		// Check if already applied
		$applied = self::get_applied_cards();

		$clean_code = preg_replace( '/[^A-Z0-9]/i', '', strtoupper( $code ) );

		if ( isset( $applied[ $clean_code ] ) ) {
			return new WP_Error( 'wpcgc_already_applied', __( 'This gift card is already applied.', 'wpc-egift-cards' ) );
		}

		// Individual use validation
		if ( ! empty( $applied ) ) {
			// Check if the new card is individual use only
			if ( ! empty( $card->individual_use ) ) {
				return new WP_Error( 'wpcgc_individual_use', __( 'This gift card cannot be used in conjunction with other gift cards.', 'wpc-egift-cards' ) );
			}

			// Check if any already-applied card is individual use only
			foreach ( $applied as $existing_code => $existing_id ) {
				$existing_card = Wpcgc_Card_Manager::get( $existing_id );

				if ( $existing_card && ! empty( $existing_card->individual_use ) ) {
					return new WP_Error(
						'wpcgc_individual_use',
						sprintf(
							/* translators: %s: existing gift card code */
							__( 'Gift card %s is set to individual use only. Remove it first to apply another card.', 'wpc-egift-cards' ),
							Wpcgc_Card_Manager::format_code( $existing_code )
						)
					);
				}
			}
		}

		// Add to session
		$applied[ $clean_code ] = $card->id;
		self::save_applied_cards( $applied );

		return [
			'message' => sprintf(
				/* translators: %s: gift card balance */
				__( 'Gift card applied! Balance: %s', 'wpc-egift-cards' ),
				wc_price( $card->current_balance, [ 'currency' => $card->currency ] )
			),
			'balance' => $card->current_balance,
			'code'    => Wpcgc_Card_Manager::format_code( $clean_code ),
		];
	}

	/**
	 * Whether the cart contains a gift card product while paying with gift cards is disallowed.
	 *
	 * @return bool
	 */
	public static function cart_blocks_gift_card_use() {
		$settings          = get_option( 'wpcgc_settings', [] );
		$allow_gc_purchase = ( $settings['allow_gc_purchase'] ?? 'no' ) === 'yes';

		if ( $allow_gc_purchase || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$item_product = $cart_item['data'];

			if ( $item_product instanceof WC_Product && 'wpcgc_gift_card' === $item_product->get_type() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * AJAX: Remove an applied gift card.
	 */
	public static function ajax_remove() {
		check_ajax_referer( 'wpcgc-nonce', 'nonce' );

		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) : '';

		self::remove_card( $code );

		wp_send_json_success( [ 'message' => __( 'Gift card removed.', 'wpc-egift-cards' ) ] );
	}

	/**
	 * Remove a gift card from the session.
	 *
	 * @param string $code Gift card code.
	 */
	public static function remove_card( $code ) {
		$code    = preg_replace( '/[^A-Z0-9]/i', '', strtoupper( $code ) );
		$applied = self::get_applied_cards();

		if ( isset( $applied[ $code ] ) ) {
			unset( $applied[ $code ] );
			self::save_applied_cards( $applied );
		}
	}

	/**
	 * Enqueue the script that renders the gift card box inside the Cart/Checkout blocks.
	 */
	public static function enqueue_block_scripts() {
		if ( ! is_cart() && ! is_checkout() ) {
			return;
		}

		wp_enqueue_script(
			'wpcgc-block-redeem',
			WPCGC_URI . 'assets/js/block-redeem.js',
			[ 'wc-blocks-checkout', 'wp-data', 'wp-element', 'wp-plugins' ],
			WPCGC_VERSION,
			true
		);
	}

	/**
	 * Expose gift card data and an update callback to the Store API used by the Cart/Checkout blocks.
	 */
	public static function register_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data( [
			'endpoint'        => 'cart',
			'namespace'       => 'wpcgc',
			'data_callback'   => [ __CLASS__, 'get_block_data' ],
			'schema_callback' => [ __CLASS__, 'get_block_schema' ],
			'schema_type'     => ARRAY_A,
		] );

		woocommerce_store_api_register_update_callback( [
			'namespace' => 'wpcgc',
			'callback'  => [ __CLASS__, 'block_update_cards' ],
		] );
	}

	/**
	 * Schema of the data exposed to the Cart/Checkout blocks.
	 *
	 * @return array
	 */
	public static function get_block_schema() {
		$string = [ 'type' => 'string', 'context' => [ 'view', 'edit' ], 'readonly' => true ];

		return [
			'hidden'       => [ 'type' => 'boolean', 'context' => [ 'view', 'edit' ], 'readonly' => true ],
			'title'        => $string,
			'placeholder'  => $string,
			'button_label' => $string,
			'remove_label' => $string,
			'cards'        => [
				'type'     => 'array',
				'context'  => [ 'view', 'edit' ],
				'readonly' => true,
				'items'    => [
					'type'       => 'object',
					'properties' => [
						'code'         => $string,
						'label'        => $string,
						'balance_html' => $string,
					],
				],
			],
		];
	}

	/**
	 * Build the gift card box state for the Cart/Checkout blocks.
	 *
	 * @return array
	 */
	public static function get_block_data() {
		$data = [
			'hidden'       => true,
			'title'        => '',
			'placeholder'  => '',
			'button_label' => '',
			'remove_label' => '',
			'cards'        => [],
		];

		if ( ! WC()->cart || self::cart_blocks_gift_card_use() ) {
			return $data;
		}

		$cards = [];

		foreach ( self::get_applied_cards() as $code => $card_id ) {
			$card = Wpcgc_Card_Manager::get( $card_id );

			if ( ! $card ) {
				continue;
			}

			$cards[] = [
				'code'         => (string) $code,
				'label'        => Wpcgc_Card_Manager::format_code( $code ),
				'balance_html' => wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ),
			];
		}

		$data['hidden']       = false;
		$data['title']        = __( 'Have a gift card?', 'wpc-egift-cards' );
		$data['placeholder']  = __( 'Enter gift card code', 'wpc-egift-cards' );
		$data['button_label'] = __( 'Apply', 'wpc-egift-cards' );
		$data['remove_label'] = __( 'Remove', 'wpc-egift-cards' );
		$data['cards']        = $cards;

		return $data;
	}

	/**
	 * Store API update callback: apply or remove a gift card from the Cart/Checkout blocks.
	 *
	 * @param array $data Data sent by extensionCartUpdate(): [ 'action' => 'apply'|'remove', 'code' => string ].
	 *
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the card cannot be applied.
	 */
	public static function block_update_cards( $data ) {
		$action = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
		$code   = isset( $data['code'] ) ? sanitize_text_field( $data['code'] ) : '';

		if ( 'remove' === $action ) {
			self::remove_card( $code );
			return;
		}

		if ( 'apply' !== $action ) {
			return;
		}

		$result = self::apply_card( $code );

		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wpcgc_apply_error', esc_html( $result->get_error_message() ), 400 );
		}
	}

	/**
	 * Render the "Apply Gift Card" input field (separate from coupon box).
	 */
	public static function render_gift_card_field() {
		// Check if cart contains gift card products and setting disallows it
		$settings = get_option( 'wpcgc_settings', [] );
		$allow_gc_purchase = ( $settings['allow_gc_purchase'] ?? 'no' ) === 'yes';

		if ( ! $allow_gc_purchase && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$item_product = $cart_item['data'];
				if ( $item_product instanceof WC_Product && 'wpcgc_gift_card' === $item_product->get_type() ) {
					return;
				}
			}
		}

		$applied = self::get_applied_cards();

		include WPCGC_DIR . 'templates/cart/gift-card-field.php';
	}

	/**
	 * Display applied cards summary in cart/checkout totals.
	 */
	public static function display_applied_cards() {
		$applied = self::get_applied_cards();

		if ( empty( $applied ) ) {
			return;
		}

		foreach ( $applied as $code => $card_id ) {
			$card = Wpcgc_Card_Manager::get( $card_id );

			if ( ! $card ) {
				continue;
			}

			$formatted_code = Wpcgc_Card_Manager::format_code( $code );
			?>
			<tr class="wpcgc-applied-card">
				<?php /* translators: %s: gift card code */ ?>
				<th><?php echo esc_html( sprintf( __( 'Gift Card %s', 'wpc-egift-cards' ), $formatted_code ) ); ?></th>
				<td>
					<?php
					echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) );
					?>
					<a href="#" class="wpcgc-remove-card" data-code="<?php echo esc_attr( $code ); ?>"
					   title="<?php esc_attr_e( 'Remove', 'wpc-egift-cards' ); ?>">[×]</a>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Get applied cards from session.
	 *
	 * @return array [ 'CODE' => card_id ]
	 */
	public static function get_applied_cards() {
		if ( ! WC()->session ) {
			return [];
		}

		return (array) WC()->session->get( self::SESSION_KEY, [] );
	}

	/**
	 * Save applied cards to session.
	 *
	 * @param array $cards [ 'CODE' => card_id ]
	 */
	public static function save_applied_cards( $cards ) {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, $cards );
		}
	}

	/**
	 * Clear all applied cards from session.
	 */
	public static function clear_applied_cards() {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, [] );
		}
	}

	/**
	 * Enqueue frontend scripts on cart/checkout pages.
	 */
	public static function enqueue_scripts() {
		// Moved to Wpcgc::maybe_enqueue_global()
	}

	/**
	 * Render the preview modal in footer on cart/checkout pages.
	 */
	public static function render_cart_preview_modal() {
		if ( ! is_cart() && ! is_checkout() && ! is_account_page() ) {
			return;
		}
		?>
		<div id="wpcgc-cart-preview-modal" class="wpcgc-modal" style="display:none;">
			<div class="wpcgc-modal-overlay"></div>
			<div class="wpcgc-modal-content wpcgc-cart-preview-modal-content">
				<span class="wpcgc-cart-preview-close" id="wpcgc-cart-preview-close">&times;</span>
				<div class="wpcgc-preview-card">
					<div class="wpcgc-preview-banner">
						<img src="" alt="" class="wpcgc-preview-banner-img" id="wpcgc-modal-preview-img" style="display:none;" />
						<div class="wpcgc-preview-banner-placeholder" id="wpcgc-modal-preview-placeholder" style="display:none;">🎁</div>
					</div>
					<div class="wpcgc-preview-body">
						<div class="wpcgc-preview-header-row">
							<span class="wpcgc-preview-label"><?php esc_html_e( 'Gift Card', 'wpc-egift-cards' ); ?></span>
							<span class="wpcgc-preview-amount" id="wpcgc-modal-preview-amount"></span>
						</div>
						<div class="wpcgc-preview-details">
							<div class="wpcgc-preview-from-to">
								<span class="wpcgc-preview-row" id="wpcgc-modal-preview-from"></span>
								<span class="wpcgc-preview-row" id="wpcgc-modal-preview-to"></span>
							</div>
							<div class="wpcgc-preview-row wpcgc-preview-row--msg" id="wpcgc-modal-preview-message"></div>
						</div>
						<div class="wpcgc-preview-code-wrap">
							<div class="wpcgc-preview-code">
								<span class="wpcgc-preview-code-label"><?php esc_html_e( 'GIFT CODE', 'wpc-egift-cards' ); ?></span>
								<span class="wpcgc-preview-code-value" id="wpcgc-modal-preview-code">XXXX-XXXX-XXXX</span>
							</div>
							<?php
							if ( Wpcgc::is_qr_enabled() ) :
							?>
							<div id="wpcgc-modal-preview-qr" class="wpcgc-preview-qr">
								<!-- Default QR SVG -->
								<svg viewBox="0 0 56 56" fill="none" xmlns="http://www.w3.org/2000/svg">
									<rect x="2" y="2" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2" fill="none"/>
									<rect x="6" y="6" width="10" height="10" rx="1" fill="currentColor"/>
									<rect x="36" y="2" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2" fill="none"/>
									<rect x="40" y="6" width="10" height="10" rx="1" fill="currentColor"/>
									<rect x="2" y="36" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2" fill="none"/>
									<rect x="6" y="40" width="10" height="10" rx="1" fill="currentColor"/>
									<rect x="24" y="4" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="24" y="12" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="30" y="8" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="24" y="24" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="30" y="24" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="36" y="24" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="24" y="30" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="44" y="24" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="24" y="36" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="30" y="36" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="36" y="36" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="44" y="36" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="36" y="44" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="44" y="44" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="48" y="48" width="4" height="4" rx="0.5" fill="currentColor"/>
									<rect x="30" y="48" width="4" height="4" rx="0.5" fill="currentColor"/>
								</svg>
							</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
