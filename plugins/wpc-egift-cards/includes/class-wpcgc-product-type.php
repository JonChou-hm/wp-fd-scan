<?php
defined('ABSPATH') || exit;

/**
 * Custom WooCommerce product type for Gift Cards.
 */
class Wpcgc_Product_Type
{

	/**
	 * Initialize hooks.
	 */
	public static function init()
	{
		// Register product type
		add_filter('product_type_selector', [__CLASS__, 'add_product_type']);
		add_filter('woocommerce_product_class', [__CLASS__, 'product_class'], 10, 2);

		// Product data tabs
		add_filter('woocommerce_product_data_tabs', [__CLASS__, 'product_data_tabs']);
		add_action('woocommerce_product_data_panels', [__CLASS__, 'product_data_panels']);
		add_action('woocommerce_process_product_meta', [__CLASS__, 'save_product_meta']);

		// Show price for gift cards
		add_filter('woocommerce_product_get_price', [__CLASS__, 'get_price'], 10, 2);
		add_filter('woocommerce_product_get_regular_price', [__CLASS__, 'get_price'], 10, 2);
		add_filter('woocommerce_get_price_html', [__CLASS__, 'get_price_html'], 10, 2);

		// Gift card is virtual and sold individually
		add_filter('woocommerce_is_virtual', [__CLASS__, 'is_virtual'], 10, 2);
		add_filter('woocommerce_is_sold_individually', [__CLASS__, 'sold_individually'], 10, 2);

		// Add to cart handling
		add_filter('woocommerce_add_to_cart_validation', [__CLASS__, 'validate_add_to_cart'], 10, 3);
		add_filter('woocommerce_add_cart_item_data', [__CLASS__, 'add_cart_item_data'], 10, 3);
		add_filter('woocommerce_get_cart_item_from_session', [__CLASS__, 'get_cart_item_from_session'], 10, 2);
		add_filter('woocommerce_get_item_data', [__CLASS__, 'get_item_data'], 10, 2);
		add_action('wp_footer', [__CLASS__, 'output_preview_data']);

		// Add to cart template for our custom product type
		add_action('woocommerce_wpcgc_gift_card_add_to_cart', [__CLASS__, 'render_add_to_cart']);

		// Archive add to cart text
		add_filter('woocommerce_product_add_to_cart_text', [__CLASS__, 'add_to_cart_text'], 10, 2);

		// Enqueue frontend scripts on product page
		add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
	}

	/**
	 * Add gift card to product type selector.
	 */
	public static function add_product_type($types)
	{
		$types['wpcgc_gift_card'] = __('Gift Card', 'wpc-egift-cards');

		return $types;
	}

	/**
	 * Map product type to class.
	 */
	public static function product_class($classname, $product_type)
	{
		if ('wpcgc_gift_card' === $product_type) {
			return 'WC_Product_Wpcgc_Gift_Card';
		}

		return $classname;
	}

	/**
	 * Add Gift Card data tab.
	 */
	public static function product_data_tabs($tabs)
	{
		$tabs['wpcgc_gift_card'] = [
			'label' => __('Gift Card', 'wpc-egift-cards'),
			'target' => 'wpcgc_gift_card_data',
			'class' => ['show_if_wpcgc_gift_card'],
			'priority' => 11,
		];

		// Hide irrelevant tabs
		$tabs['shipping']['class'][] = 'hide_if_wpcgc_gift_card';

		return $tabs;
	}

	/**
	 * Render Gift Card data panel in product edit screen.
	 */
	public static function product_data_panels()
	{
		global $post;

		$product = wc_get_product($post->ID);
		$raw_amounts = get_post_meta($post->ID, '_wpcgc_amounts', true) ?: [];
		$amounts = [];
		if (isset($raw_amounts[0])) { // Old indexed array format
			foreach ($raw_amounts as $val) {
				$amounts[(string)$val] = $val;
			}
		} else {
			foreach ($raw_amounts as $face => $price) {
				$amounts[(string)$face] = $price;
			}
		}

		$allow_custom = get_post_meta($post->ID, '_wpcgc_allow_custom', true);
		$custom_min = get_post_meta($post->ID, '_wpcgc_custom_min', true);
		$custom_max = get_post_meta($post->ID, '_wpcgc_custom_max', true);
		$expires_days = get_post_meta($post->ID, '_wpcgc_expires_days', true);

		?>
		<div id="wpcgc_gift_card_data" class="panel woocommerce_options_panel wpcgc-product-settings">
			<div class="wpcgc-settings-card">
				
				<div class="wpcgc-setting-row">
					<div class="wpcgc-setting-label">
						<span class="wpcgc-label"><?php esc_html_e('Denominations', 'wpc-egift-cards'); ?></span>
					</div>
					<div class="wpcgc-setting-field">
						<div class="wpcgc-amounts-wrap" id="wpcgc-amounts-wrap">
							<?php if ( empty( $amounts ) ) : ?>
								<div class="wpcgc-amount-row">
									<input type="number" name="_wpcgc_amount_face[]" class="short wpcgc-amount-face" placeholder="<?php esc_attr_e('Face Value', 'wpc-egift-cards'); ?>" step="0.01" min="0" />
									<input type="number" name="_wpcgc_amount_sale[]" class="short wpcgc-amount-sale" placeholder="<?php esc_attr_e('Sale Price', 'wpc-egift-cards'); ?>" step="0.01" min="0" />
								</div>
							<?php else : ?>
								<?php $is_first = true; foreach ( $amounts as $face => $sale ) : ?>
									<div class="wpcgc-amount-row">
										<input type="number" name="_wpcgc_amount_face[]" class="short wpcgc-amount-face" placeholder="<?php esc_attr_e('Face Value', 'wpc-egift-cards'); ?>" value="<?php echo esc_attr( $face ); ?>" step="0.01" min="0" />
										<input type="number" name="_wpcgc_amount_sale[]" class="short wpcgc-amount-sale" placeholder="<?php esc_attr_e('Sale Price', 'wpc-egift-cards'); ?>" value="<?php echo esc_attr( $sale != $face ? $sale : '' ); ?>" step="0.01" min="0" />
										<?php if ( ! $is_first ) : ?>
											<button type="button" class="button wpcgc-remove-amount">&times;</button>
										<?php endif; ?>
									</div>
								<?php $is_first = false; endforeach; ?>
							<?php endif; ?>
						</div>
						<div class="wpcgc-setting-actions">
							<button type="button" class="button" id="wpcgc-add-amount"><?php esc_html_e('+ Add Amount', 'wpc-egift-cards'); ?></button>
						</div>
						<p class="description"><?php esc_html_e('Set Face Value and an optional Sale Price. Sale Price must be less than Face Value.', 'wpc-egift-cards'); ?></p>
					</div>
				</div>

				<div class="wpcgc-setting-row">
					<div class="wpcgc-setting-label">
						<span class="wpcgc-label"><?php esc_html_e('Allow custom amount', 'wpc-egift-cards'); ?></span>
					</div>
					<div class="wpcgc-setting-field">
						<span class="wpcgc-checkbox-label">
							<input type="checkbox" id="_wpcgc_allow_custom" name="_wpcgc_allow_custom" value="yes" <?php checked($allow_custom, 'yes'); ?> />
							<?php esc_html_e('Let customers enter their own gift card amount.', 'wpc-egift-cards'); ?>
						</span>
						
						<?php $custom_discount = get_post_meta($post->ID, '_wpcgc_custom_discount', true); ?>
						<div class="wpcgc-custom-amount-fields" <?php echo 'yes' !== $allow_custom ? 'style="display:none;"' : ''; ?>>
							<div class="wpcgc-inline-fields">
								<span class="wpcgc-inline-label"><?php esc_html_e('Min:', 'wpc-egift-cards'); ?> <input type="number" name="_wpcgc_custom_min" value="<?php echo esc_attr($custom_min); ?>" step="0.01" min="0" class="short" /></span>
								<span class="wpcgc-inline-label"><?php esc_html_e('Max:', 'wpc-egift-cards'); ?> <input type="number" name="_wpcgc_custom_max" value="<?php echo esc_attr($custom_max); ?>" step="0.01" min="0" class="short" /></span>
								<span class="wpcgc-inline-label"><?php esc_html_e('Discount (%):', 'wpc-egift-cards'); ?> <input type="number" name="_wpcgc_custom_discount" value="<?php echo esc_attr($custom_discount); ?>" step="0.1" min="0" max="100" class="short" /></span>
							</div>
						</div>
					</div>
				</div>

				<div class="wpcgc-setting-row">
					<div class="wpcgc-setting-label">
						<span class="wpcgc-label"><?php esc_html_e('Individual use only', 'wpc-egift-cards'); ?></span>
					</div>
					<div class="wpcgc-setting-field">
						<span class="wpcgc-checkbox-label">
							<input type="checkbox" id="_wpcgc_individual_use" name="_wpcgc_individual_use" value="yes" <?php checked(get_post_meta($post->ID, '_wpcgc_individual_use', true), 'yes'); ?> />
							<?php esc_html_e('Check this box if this gift card cannot be used in conjunction with other gift cards.', 'wpc-egift-cards'); ?>
						</span>
					</div>
				</div>

				<div class="wpcgc-setting-row">
					<div class="wpcgc-setting-label">
						<span class="wpcgc-label"><?php esc_html_e('Expires after (days)', 'wpc-egift-cards'); ?></span>
					</div>
					<div class="wpcgc-setting-field">
						<input type="number" id="_wpcgc_expires_days" name="_wpcgc_expires_days" value="<?php echo esc_attr($expires_days); ?>" min="0" class="short" />
						<p class="description"><?php esc_html_e('Leave empty for no expiration.', 'wpc-egift-cards'); ?></p>
					</div>
				</div>

				<div class="wpcgc-setting-row">
					<div class="wpcgc-setting-label">
						<span class="wpcgc-label"><?php esc_html_e('Card Header Images', 'wpc-egift-cards'); ?></span>
					</div>
					<div class="wpcgc-setting-field">
						<?php $header_images = get_post_meta($post->ID, '_wpcgc_header_images', true) ?: []; ?>
						<div class="wpcgc-header-images-wrap" id="wpcgc-header-images-wrap">
							<div class="wpcgc-header-images-list" id="wpcgc-header-images-list">
								<?php foreach ((array) $header_images as $img_id):
									$img_url = wp_get_attachment_image_url($img_id, 'medium');
									if (!$img_url)
										continue;
									?>
									<div class="wpcgc-header-img-item" data-id="<?php echo esc_attr($img_id); ?>">
										<img src="<?php echo esc_url($img_url); ?>" alt="" />
										<button type="button" class="wpcgc-header-img-remove">&times;</button>
										<input type="hidden" name="_wpcgc_header_images[]" value="<?php echo esc_attr($img_id); ?>" />
									</div>
								<?php endforeach; ?>
							</div>
							<div class="wpcgc-setting-actions">
								<button type="button" class="button wpcgc-header-images-add" id="wpcgc-header-images-add">
									<?php esc_html_e('+ Add Images', 'wpc-egift-cards'); ?>
								</button>
							</div>
						</div>
						<p class="description"><?php esc_html_e('Upload images that customers can choose as the gift card header.', 'wpc-egift-cards'); ?></p>
						
						<div class="wpcgc-checkbox-field">
							<span class="wpcgc-checkbox-label">
								<input type="checkbox" id="_wpcgc_allow_upload" name="_wpcgc_allow_upload" value="yes" <?php checked(get_post_meta($post->ID, '_wpcgc_allow_upload', true), 'yes'); ?> />
								<?php esc_html_e('Allow customer upload (Let customers upload their own header image).', 'wpc-egift-cards'); ?>
							</span>
						</div>
					</div>
				</div>

			</div>
		</div>
		<?php
	}

	/**
	 * Save product meta.
	 */
	public static function save_product_meta($post_id)
	{
		$product = wc_get_product($post_id);

		if (!$product || 'wpcgc_gift_card' !== $product->get_type()) {
			return;
		}

		// Amounts
		if ( isset( $_POST['_wpcgc_amount_face'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			$faces   = map_deep( wp_unslash( $_POST['_wpcgc_amount_face'] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			$sales   = isset( $_POST['_wpcgc_amount_sale'] ) ? map_deep( wp_unslash( $_POST['_wpcgc_amount_sale'] ), 'sanitize_text_field' ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			$faces   = is_array( $faces ) ? $faces : [];
			$sales   = is_array( $sales ) ? $sales : [];
			$amounts = [];

			foreach ($faces as $index => $face) {
				$face = floatval($face);
				if ($face <= 0) continue;

				$sale = isset($sales[$index]) && $sales[$index] !== '' ? floatval($sales[$index]) : $face;
				
				if ($sale < 0 || $sale > $face) {
					$sale = $face;
				}

				$amounts[(string)$face] = $sale;
			}
			ksort($amounts, SORT_NUMERIC);
			update_post_meta($post_id, '_wpcgc_amounts', $amounts);
		} else {
			update_post_meta($post_id, '_wpcgc_amounts', []);
		}

		// Header images
		if (isset($_POST['_wpcgc_header_images'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			$ids = array_map('absint', wp_unslash( (array) $_POST['_wpcgc_header_images'] ?? [] )); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			$ids = array_filter($ids);
			update_post_meta($post_id, '_wpcgc_header_images', $ids);
		} else {
			update_post_meta($post_id, '_wpcgc_header_images', []);
		}

		// Checkboxes and fields
		$fields = ['_wpcgc_allow_custom', '_wpcgc_individual_use', '_wpcgc_allow_upload', '_wpcgc_custom_min', '_wpcgc_custom_max', '_wpcgc_expires_days', '_wpcgc_custom_discount'];

		foreach ($fields as $field) {
			if (in_array($field, ['_wpcgc_allow_custom', '_wpcgc_individual_use', '_wpcgc_allow_upload'], true)) {
				$value = isset($_POST[$field]) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			} else {
				$value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce in product save.
			}

			update_post_meta($post_id, $field, $value);
		}
	}

	/**
	 * Get price for cart/checkout display. Uses the selected denomination.
	 */
	public static function get_price($price, $product)
	{
		if ('wpcgc_gift_card' !== $product->get_type()) {
			return $price;
		}

		// If price is already set by cart data, return it
		if ($price > 0) {
			return $price;
		}

		// Return the first denomination as default display price
		$amounts = get_post_meta($product->get_id(), '_wpcgc_amounts', true);

		if (!empty($amounts) && is_array($amounts)) {
			return min($amounts);
		}

		return $price;
	}

	/**
	 * Display price as a range on the product page (e.g. "50€ – 200€").
	 */
	public static function get_price_html($price_html, $product)
	{
		if ('wpcgc_gift_card' !== $product->get_type()) {
			return $price_html;
		}

		$amounts = get_post_meta($product->get_id(), '_wpcgc_amounts', true);

		if (!empty($amounts) && is_array($amounts) && count($amounts) > 1) {
			$min = min($amounts);
			$max = max($amounts);

			return wc_price($min) . ' &ndash; ' . wc_price($max);
		}

		$allow_custom = get_post_meta($product->get_id(), '_wpcgc_allow_custom', true) === 'yes';

		if ($allow_custom) {
			$custom_min = floatval(get_post_meta($product->get_id(), '_wpcgc_custom_min', true));
			$custom_max = floatval(get_post_meta($product->get_id(), '_wpcgc_custom_max', true));
			$discount = floatval(get_post_meta($product->get_id(), '_wpcgc_custom_discount', true));

			if ($custom_min && $custom_max) {
				$min_sale = $custom_min;
				$max_sale = $custom_max;

				if ($discount > 0 && $discount <= 100) {
					$min_sale = $custom_min - ($custom_min * $discount / 100);
					$max_sale = $custom_max - ($custom_max * $discount / 100);
				}

				return wc_price($min_sale) . ' &ndash; ' . wc_price($max_sale);
			}
		}

		return $price_html;
	}

	/**
	 * Gift cards are always virtual.
	 */
	public static function is_virtual($virtual, $product)
	{
		if ($product && 'wpcgc_gift_card' === $product->get_type()) {
			return true;
		}

		return $virtual;
	}

	/**
	 * Gift cards are sold individually (each has unique recipient).
	 */
	public static function sold_individually($sold, $product)
	{
		if ($product && 'wpcgc_gift_card' === $product->get_type()) {
			return true;
		}

		return $sold;
	}

	/**
	 * Validate add to cart — ensure amount is selected.
	 */
	public static function validate_add_to_cart($valid, $product_id, $quantity)
	{
		$product = wc_get_product($product_id);

		if (!$product || 'wpcgc_gift_card' !== $product->get_type()) {
			return $valid;
		}

		// Check that amount is provided
		if (empty($_POST['wpcgc_amount'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			wc_add_notice(__('Please select a gift card amount.', 'wpc-egift-cards'), 'error');

			return false;
		}

		// Check recipient email
		if (empty($_POST['wpcgc_recipient_email'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			wc_add_notice(__('Please enter the recipient email address.', 'wpc-egift-cards'), 'error');

			return false;
		}

		if (!is_email(wp_unslash($_POST['wpcgc_recipient_email'] ?? ''))) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			wc_add_notice(__('Please enter a valid recipient email address.', 'wpc-egift-cards'), 'error');

			return false;
		}

		// Validate custom amount range
		$raw_amount = sanitize_text_field(wp_unslash( $_POST['wpcgc_amount'] ?? '' )); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
		$amount = floatval($raw_amount);
		
		if ($raw_amount === 'custom' || $amount <= 0) {
			$amount = floatval(wp_unslash( $_POST['wpcgc_custom_amount'] ?? 0 )); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			$is_custom = true;
		} else {
			$amounts = get_post_meta($product_id, '_wpcgc_amounts', true) ?: [];
			$face_values = array_keys($amounts);
			$is_custom = !in_array($amount, array_map('floatval', $face_values), true);
		}

		if ($amount <= 0) {
			wc_add_notice(__('Invalid gift card amount. Please enter a valid amount greater than zero.', 'wpc-egift-cards'), 'error');
			return false;
		}

		if ($is_custom) {
			$allow_custom = get_post_meta($product_id, '_wpcgc_allow_custom', true);

			if ('yes' !== $allow_custom) {
				wc_add_notice(__('Custom amounts are not allowed for this gift card.', 'wpc-egift-cards'), 'error');

				return false;
			}

			$min = floatval(get_post_meta($product_id, '_wpcgc_custom_min', true));
			$max = floatval(get_post_meta($product_id, '_wpcgc_custom_max', true));

			if ($min > 0 && $amount < $min) {
				wc_add_notice(sprintf(
					/* translators: %s: minimum amount */
					__('Minimum gift card amount is %s.', 'wpc-egift-cards'),
					wc_price($min)
				), 'error');

				return false;
			}

			if ($max > 0 && $amount > $max) {
				wc_add_notice(sprintf(
					/* translators: %s: maximum amount */
					__('Maximum gift card amount is %s.', 'wpc-egift-cards'),
					wc_price($max)
				), 'error');

				return false;
			}
		}

		return $valid;
	}

	/**
	 * Store gift card data in cart item.
	 */
	public static function add_cart_item_data($cart_item_data, $product_id, $variation_id)
	{
		$product = wc_get_product($product_id);

		if (!$product || 'wpcgc_gift_card' !== $product->get_type()) {
			return $cart_item_data;
		}

		// Resolve amount — handle custom amount selection
		$raw_amount = sanitize_text_field(wp_unslash( $_POST['wpcgc_amount'] ?? '' )); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
		$amount = floatval($raw_amount);
		$price = $amount;

		if ($raw_amount === 'custom' || $amount <= 0) {
			$amount = floatval(wp_unslash( $_POST['wpcgc_custom_amount'] ?? 0 )); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			$price = $amount;
			
			$discount = floatval(get_post_meta($product_id, '_wpcgc_custom_discount', true));
			if ($discount > 0 && $discount <= 100) {
				$price = $price - ($price * $discount / 100);
			}
		} else {
			// Find sale price if exists
			$raw_amounts = get_post_meta($product_id, '_wpcgc_amounts', true) ?: [];
			if (!isset($raw_amounts[0])) {
				foreach ($raw_amounts as $face => $sale) {
					if (floatval($face) === $amount) {
						$price = $sale;
						break;
					}
				}
			}
		}

		$cart_item_data['wpcgc_data'] = [
			'amount' => $amount,
			'price'  => $price,
			'sender_name' => sanitize_text_field(wp_unslash($_POST['wpcgc_sender_name'] ?? '')), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			'recipient_name' => sanitize_text_field(wp_unslash($_POST['wpcgc_recipient_name'] ?? '')), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			'recipient_email' => sanitize_email(wp_unslash($_POST['wpcgc_recipient_email'] ?? '')), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			'message' => sanitize_textarea_field(wp_unslash($_POST['wpcgc_message'] ?? '')), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			'delivery_date' => sanitize_text_field(wp_unslash( $_POST['wpcgc_delivery_date'] ?? '' )), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
			'image_id' => absint(wp_unslash( $_POST['wpcgc_image_id'] ?? 0 )), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is handled by WooCommerce add to cart.
		];

		// Force unique cart item
		$cart_item_data['wpcgc_unique'] = md5(wp_json_encode($cart_item_data['wpcgc_data']) . time());

		return $cart_item_data;
	}

	/**
	 * Restore gift card data from session.
	 */
	public static function get_cart_item_from_session($cart_item, $values)
	{
		if (!empty($values['wpcgc_data'])) {
			$cart_item['wpcgc_data'] = $values['wpcgc_data'];
		}

		if (!empty($values['wpcgc_unique'])) {
			$cart_item['wpcgc_unique'] = $values['wpcgc_unique'];
		}

		return $cart_item;
	}

	/**
	 * Output gift card data for cart items (Traditional & Blocks cart).
	 */
	public static function get_item_data($item_data, $cart_item)
	{
		if (empty($cart_item['wpcgc_data'])) {
			return $item_data;
		}

		$gc = $cart_item['wpcgc_data'];

		$item_data[] = [
			'key'     => esc_html__('Amount', 'wpc-egift-cards'),
			'value'   => wc_price($gc['amount']),
			'display' => wc_price($gc['amount']), // Preserves HTML in Blocks
		];

		if (!empty($gc['recipient_name'])) {
			$item_data[] = [
				'key'   => esc_html__('To', 'wpc-egift-cards'),
				'value' => esc_html($gc['recipient_name']),
			];
		}

		$item_data[] = [
			'key'   => esc_html__('Recipient Email', 'wpc-egift-cards'),
			'value' => esc_html($gc['recipient_email']),
		];

		if (!empty($gc['message'])) {
			$message = $gc['message'];
			if (mb_strlen($message) > 150) {
				$message = mb_substr($message, 0, 150) . '...';
			}
			$item_data[] = [
				'key'   => esc_html__('Message', 'wpc-egift-cards'),
				'value' => esc_html($message),
			];
		}

		if (!empty($gc['delivery_date'])) {
			$item_data[] = [
				'key'   => esc_html__('Delivery Date', 'wpc-egift-cards'),
				'value' => esc_html($gc['delivery_date']),
			];
		}

		$cart_item_key = $cart_item['key'];

		// Add preview link
		$item_data[] = [
			'key'     => esc_html__('Gift Card', 'wpc-egift-cards'),
			'value'   => esc_html( Wpcgc::t( 'loc_preview_gift_card', __( 'Preview Gift Card', 'wpc-egift-cards' ) ) ),
			'display' => sprintf(
				'<a href="#wpcgc-preview-%1$s" class="wpcgc-cart-preview-link wpcgc-cart-item-preview-link" data-wpcgc-key="%1$s"><strong>%2$s</strong></a>',
				esc_attr( $cart_item_key ),
				esc_html( Wpcgc::t( 'loc_preview_gift_card', __( 'Preview Gift Card', 'wpc-egift-cards' ) ) )
			),
		];

		return $item_data;
	}

	/**
	 * Output preview data for JS since WooCommerce Blocks strip data attributes.
	 */
	public static function output_preview_data()
	{
		if (!function_exists('WC') || !WC()->cart) {
			return;
		}

		$preview_data = [];

		foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
			if (empty($cart_item['wpcgc_data'])) {
				continue;
			}
			$gc = $cart_item['wpcgc_data'];
			$data = $gc;
			if (!empty($gc['image_id'])) {
				$data['image_url'] = wp_get_attachment_image_url($gc['image_id'], 'large');
			} else {
				$header_images = get_post_meta($cart_item['product_id'], '_wpcgc_header_images', true);
				if (!empty($header_images) && is_array($header_images)) {
					$data['image_url'] = wp_get_attachment_image_url($header_images[0], 'large');
				}
			}
			$data['amount_html'] = wc_price($gc['amount']);
			$preview_data[$cart_item_key] = $data;
		}

		if (!empty($preview_data)) {
			wp_add_inline_script('wpcgc-frontend', 'window.wpcgc_cart_preview_data = ' . wp_json_encode($preview_data) . ';', 'before');
		}
	}

	/**
	 * Render the complete add-to-cart section for gift card products.
	 * This is called by woocommerce_wpcgc_gift_card_add_to_cart action.
	 */
	public static function render_add_to_cart()
	{
		global $product;

		if (!$product || 'wpcgc_gift_card' !== $product->get_type()) {
			return;
		}

		$raw_amounts = get_post_meta($product->get_id(), '_wpcgc_amounts', true) ?: [];
		$amounts = [];
		if (isset($raw_amounts[0])) { // Old indexed array format
			foreach ($raw_amounts as $val) {
				$amounts[(string)$val] = $val;
			}
		} else {
			foreach ($raw_amounts as $face => $price) {
				$amounts[(string)$face] = $price;
			}
		}
		$allow_custom = get_post_meta($product->get_id(), '_wpcgc_allow_custom', true) === 'yes';
		$custom_min = get_post_meta($product->get_id(), '_wpcgc_custom_min', true);
		$custom_max = get_post_meta($product->get_id(), '_wpcgc_custom_max', true);

		include WPCGC_DIR . 'templates/single-product/add-to-cart/wpcgc-gift-card.php';
	}

	/**
	 * Custom add to cart text on archive pages.
	 */
	public static function add_to_cart_text($text, $product)
	{
		if ($product && 'wpcgc_gift_card' === $product->get_type()) {
			$loc = get_option('wpcgc_localization', []);
			$custom_text = trim($loc['archive_btn_text'] ?? '');
			
			return !empty($custom_text) ? $custom_text : __('Read more', 'wpc-egift-cards');
		}

		return $text;
	}

	/**
	 * Enqueue frontend scripts for gift card product pages.
	 */
	public static function enqueue_scripts() {
		// Moved to Wpcgc::maybe_enqueue_global()
	}


}

/**
 * Custom WooCommerce Product Class for Gift Cards.
 */
class WC_Product_Wpcgc_Gift_Card extends WC_Product
{

	/**
	 * Product type.
	 *
	 * @return string
	 */
	public function get_type()
	{
		return 'wpcgc_gift_card';
	}

	/**
	 * Gift cards are virtual.
	 *
	 * @return bool
	 */
	public function is_virtual()
	{
		return true;
	}

	/**
	 * Gift cards are purchasable.
	 *
	 * @return bool
	 */
	public function is_purchasable()
	{
		return true;
	}

	/**
	 * Gift cards are generally not taxable (to avoid double taxation).
	 *
	 * @param  string $context
	 * @return string
	 */
	public function get_tax_status( $context = 'view' )
	{
		return 'none';
	}

	/**
	 * Ensure gift cards are explicitly marked as non-taxable.
	 *
	 * @return bool
	 */
	public function is_taxable()
	{
		return false;
	}

}
