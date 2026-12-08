<?php
/**
 * Settings screen under WooCommerce → Side Cart.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * The admin settings page and notices.
 */
final class Super5_Side_Cart_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'super5-side-cart';

	/**
	 * Settings group (the Settings API "option page").
	 */
	const GROUP = 'super5_side_cart';

	/**
	 * Capability needed for everything on this screen.
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hook suffix of the settings screen.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Adds the admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'theme_notice' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SUPER5_SIDE_CART_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Registers the option with its sanitize callback.
	 */
	public static function register_setting(): void {
		register_setting(
			self::GROUP,
			Super5_Side_Cart_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Super5_Side_Cart_Settings', 'sanitize' ),
				'default'           => Super5_Side_Cart_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Shop managers may save these settings, not only administrators.
	 *
	 * @return string
	 */
	public static function capability(): string {
		return self::CAPABILITY;
	}

	/**
	 * Adds the page under the WooCommerce menu.
	 */
	public static function add_page(): void {
		$hook       = add_submenu_page(
			'woocommerce',
			__( 'Super5 Side Cart', 'super5-side-cart' ),
			__( 'Side Cart', 'super5-side-cart' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * URL of the settings screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Loads WooCommerce's product search field on the settings screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue( $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	/**
	 * Adds a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'super5-side-cart' ) . '</a>' );

		return $links;
	}

	/**
	 * Explains, on the Plugins screen and the settings screen, that the theme's own side
	 * cart is in charge.
	 */
	public static function theme_notice(): void {
		if ( ! Super5_Side_Cart_Plugin::theme_has_side_cart() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', self::$hook ), true ) ) {
			return;
		}
		?>
		<div class="notice notice-warning is-dismissible">
			<p><?php esc_html_e( 'Super5 Side Cart is not showing on your site, because your theme already has its own Super5 side cart. Remove the side cart from the theme to use the plugin instead.', 'super5-side-cart' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Renders the settings screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$settings = Super5_Side_Cart_Settings::get();
		$name     = Super5_Side_Cart_Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Super5 Side Cart', 'super5-side-cart' ); ?></h1>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'The cart opens as a drawer from the side of the screen: from your theme\'s cart button, from the floating cart button and after every add to cart. It is not used on the cart and checkout pages.', 'super5-side-cart' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Behaviour', 'super5-side-cart' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Add to cart', 'super5-side-cart' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[open_on_add]" value="1" <?php checked( $settings['open_on_add'] ); ?>>
								<?php esc_html_e( 'Open the drawer after a product is added to the cart', 'super5-side-cart' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Side', 'super5-side-cart' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Side', 'super5-side-cart' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[side]" value="right" <?php checked( $settings['side'], 'right' ); ?>> <?php esc_html_e( 'Right', 'super5-side-cart' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[side]" value="left" <?php checked( $settings['side'], 'left' ); ?>> <?php esc_html_e( 'Left', 'super5-side-cart' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="super5-side-cart-width"><?php esc_html_e( 'Drawer width', 'super5-side-cart' ); ?></label></th>
						<td>
							<input type="number" class="small-text" id="super5-side-cart-width" name="<?php echo esc_attr( $name ); ?>[width]" value="<?php echo esc_attr( (string) $settings['width'] ); ?>" min="<?php echo esc_attr( (string) Super5_Side_Cart_Settings::WIDTH_MIN ); ?>" max="<?php echo esc_attr( (string) Super5_Side_Cart_Settings::WIDTH_MAX ); ?>" step="1" aria-describedby="super5-side-cart-width-help"> px
							<p class="description" id="super5-side-cart-width-help"><?php esc_html_e( 'From 320 to 720. On phones the drawer always takes the full width.', 'super5-side-cart' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="super5-side-cart-fab"><?php esc_html_e( 'Floating cart button', 'super5-side-cart' ); ?></label></th>
						<td>
							<select id="super5-side-cart-fab" name="<?php echo esc_attr( $name ); ?>[fab]" aria-describedby="super5-side-cart-fab-help">
								<option value="auto" <?php selected( $settings['fab'], 'auto' ); ?>><?php esc_html_e( 'Automatic', 'super5-side-cart' ); ?></option>
								<option value="always" <?php selected( $settings['fab'], 'always' ); ?>><?php esc_html_e( 'Always', 'super5-side-cart' ); ?></option>
								<option value="never" <?php selected( $settings['fab'], 'never' ); ?>><?php esc_html_e( 'Never', 'super5-side-cart' ); ?></option>
							</select>
							<p class="description" id="super5-side-cart-fab-help"><?php esc_html_e( 'Automatic shows a cart button in the bottom corner only on pages where no cart button is visible in your header.', 'super5-side-cart' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Free shipping', 'super5-side-cart' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Progress bar', 'super5-side-cart' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[free_shipping]" value="1" <?php checked( $settings['free_shipping'] ); ?>>
								<?php esc_html_e( 'Show how much is left until shipping is free', 'super5-side-cart' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="super5-side-cart-free-min"><?php esc_html_e( 'Free from', 'super5-side-cart' ); ?></label></th>
						<td>
							<input type="text" inputmode="decimal" class="small-text" id="super5-side-cart-free-min" name="<?php echo esc_attr( $name ); ?>[free_shipping_min]" value="<?php echo esc_attr( $settings['free_shipping_min'] > 0 ? wc_format_localized_decimal( (string) $settings['free_shipping_min'] ) : '' ); ?>" aria-describedby="super5-side-cart-free-min-help"> <?php echo esc_html( get_woocommerce_currency_symbol() ); ?>
							<p class="description" id="super5-side-cart-free-min-help">
								<?php
								$super5_side_cart_zone_min = Super5_Side_Cart_Cart::zones_free_shipping_min();
								if ( $super5_side_cart_zone_min > 0 ) {
									printf(
										/* translators: %s: amount, e.g. 100.00 € */
										esc_html__( 'Leave empty to use your shipping zones: free shipping from %s.', 'super5-side-cart' ),
										esc_html( wp_strip_all_tags( wc_price( $super5_side_cart_zone_min ) ) )
									);
								} else {
									esc_html_e( 'Leave empty to use your shipping zones. No "Free shipping" method with a minimum order amount was found, so the bar stays hidden unless you enter an amount here.', 'super5-side-cart' );
								}
								?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Suggestions', 'super5-side-cart' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Show suggestions', 'super5-side-cart' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[suggest]" value="1" <?php checked( $settings['suggest'] ); ?>>
								<?php esc_html_e( 'Suggest more products under the cart lines', 'super5-side-cart' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Products already in the cart and products that cannot be bought are never suggested.', 'super5-side-cart' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Products to suggest', 'super5-side-cart' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Products to suggest', 'super5-side-cart' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[suggest_source]" value="auto" <?php checked( $settings['suggest_source'], 'auto' ); ?>> <?php esc_html_e( 'Cross-sells of the products in the cart, else products on sale', 'super5-side-cart' ); ?></label><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[suggest_source]" value="products" <?php checked( $settings['suggest_source'], 'products' ); ?>> <?php esc_html_e( 'These products:', 'super5-side-cart' ); ?></label><br>
								<select class="wc-product-search" multiple="multiple" style="width: 25em; max-width: 100%;" id="super5-side-cart-products" name="<?php echo esc_attr( $name ); ?>[suggest_products][]" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'super5-side-cart' ); ?>" data-action="woocommerce_json_search_products" aria-label="<?php esc_attr_e( 'Products to suggest', 'super5-side-cart' ); ?>">
									<?php foreach ( $settings['suggest_products'] as $super5_side_cart_id ) : ?>
										<?php $super5_side_cart_product = wc_get_product( $super5_side_cart_id ); ?>
										<?php if ( $super5_side_cart_product ) : ?>
											<option value="<?php echo esc_attr( (string) $super5_side_cart_id ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $super5_side_cart_product->get_formatted_name() ) ); ?></option>
										<?php endif; ?>
									<?php endforeach; ?>
								</select><br>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[suggest_source]" value="category" <?php checked( $settings['suggest_source'], 'category' ); ?>> <?php esc_html_e( 'Products from this category:', 'super5-side-cart' ); ?></label><br>
								<?php
								wp_dropdown_categories(
									array(
										'taxonomy'         => 'product_cat',
										'name'             => $name . '[suggest_category]',
										'id'               => 'super5-side-cart-category',
										'selected'         => $settings['suggest_category'],
										'show_option_none' => __( '— Choose a category —', 'super5-side-cart' ),
										'option_none_value' => '0',
										'hide_empty'       => false,
										'hierarchical'     => true,
									)
								);
								?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="super5-side-cart-count"><?php esc_html_e( 'How many', 'super5-side-cart' ); ?></label></th>
						<td>
							<input type="number" class="small-text" id="super5-side-cart-count" name="<?php echo esc_attr( $name ); ?>[suggest_count]" value="<?php echo esc_attr( (string) $settings['suggest_count'] ); ?>" min="1" max="<?php echo esc_attr( (string) Super5_Side_Cart_Settings::SUGGEST_MAX ); ?>" step="1">
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Look', 'super5-side-cart' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( Super5_Side_Cart_Settings::color_labels() as $super5_side_cart_key => $super5_side_cart_label ) : ?>
						<tr>
							<th scope="row"><label for="super5-side-cart-color-<?php echo esc_attr( $super5_side_cart_key ); ?>"><?php echo esc_html( $super5_side_cart_label ); ?></label></th>
							<td><input type="color" id="super5-side-cart-color-<?php echo esc_attr( $super5_side_cart_key ); ?>" name="<?php echo esc_attr( $name ); ?>[colors][<?php echo esc_attr( $super5_side_cart_key ); ?>]" value="<?php echo esc_attr( $settings['colors'][ $super5_side_cart_key ] ); ?>"></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="super5-side-cart-radius"><?php esc_html_e( 'Corner radius', 'super5-side-cart' ); ?></label></th>
						<td>
							<input type="number" class="small-text" id="super5-side-cart-radius" name="<?php echo esc_attr( $name ); ?>[radius]" value="<?php echo esc_attr( (string) $settings['radius'] ); ?>" min="0" max="<?php echo esc_attr( (string) Super5_Side_Cart_Settings::RADIUS_MAX ); ?>" step="1"> px
							<p class="description"><?php esc_html_e( 'Buttons and fields use this radius; boxes and cards are a little rounder. Fonts come from your theme.', 'super5-side-cart' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Payment methods', 'super5-side-cart' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[payments]" value="1" <?php checked( $settings['payments'] ); ?>>
								<?php esc_html_e( 'Show "Card" and "Cash on delivery" badges under the checkout button, for the payment methods your shop has turned on', 'super5-side-cart' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Texts', 'super5-side-cart' ); ?></h2>
				<p><?php esc_html_e( 'Leave a field empty to use the default text in your site\'s language.', 'super5-side-cart' ); ?></p>
				<p>
					<?php
					printf(
						/* translators: 1: the %s placeholder, 2: the %d placeholder, both shown as code */
						esc_html__( 'In texts with an amount, a product name or a number, %1$s marks where it goes (%2$s in the stock limit).', 'super5-side-cart' ),
						'<code>%s</code>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
						'<code>%d</code>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
					);
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php $super5_side_cart_defaults = Super5_Side_Cart_Settings::default_texts(); ?>
					<?php foreach ( Super5_Side_Cart_Settings::text_labels() as $super5_side_cart_key => $super5_side_cart_label ) : ?>
						<?php
						$super5_side_cart_placeholder = $super5_side_cart_defaults[ $super5_side_cart_key ];
						if ( 'count_one' === $super5_side_cart_key || 'count_many' === $super5_side_cart_key ) {
							/* translators: %s: number of items in the cart */
							$super5_side_cart_placeholder = _n( '%s item', '%s items', 'count_one' === $super5_side_cart_key ? 1 : 2, 'super5-side-cart' );
						}
						?>
						<tr>
							<th scope="row"><label for="super5-side-cart-text-<?php echo esc_attr( $super5_side_cart_key ); ?>"><?php echo esc_html( $super5_side_cart_label ); ?></label></th>
							<td><input type="text" class="regular-text" id="super5-side-cart-text-<?php echo esc_attr( $super5_side_cart_key ); ?>" name="<?php echo esc_attr( $name ); ?>[texts][<?php echo esc_attr( $super5_side_cart_key ); ?>]" value="<?php echo esc_attr( isset( $settings['texts'][ $super5_side_cart_key ] ) ? $settings['texts'][ $super5_side_cart_key ] : '' ); ?>" placeholder="<?php echo esc_attr( $super5_side_cart_placeholder ); ?>" maxlength="<?php echo esc_attr( (string) Super5_Side_Cart_Settings::TEXT_MAX_LENGTH ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Credit link', 'super5-side-cart' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Credit link', 'super5-side-cart' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_credit]" value="1" <?php checked( $settings['show_credit'] ); ?>>
								<?php esc_html_e( 'Show a small "Side cart by Super5" link at the bottom of the drawer', 'super5-side-cart' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Optional and off by default. It links to super5.bg and is marked nofollow. The side cart works the same either way.', 'super5-side-cart' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<p class="description">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link to the Super5 website */
						esc_html__( 'Super5 Side Cart is made by %s.', 'super5-side-cart' ),
						'<a href="' . esc_url( Super5_Side_Cart_Renderer::CREDIT_URL ) . '">Super5</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
				?>
			</p>
		</div>
		<?php
	}
}
