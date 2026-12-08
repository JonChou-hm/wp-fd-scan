<?php
/**
 * BulCommerce → Checkout template: how the delivery options are laid out
 * (tiles, cards, rows, two steps, WooCommerce standard) and the checkout page
 * itself (standard fields, compact courier address, side cart), with previews.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Settings;

final class CheckoutTemplatesPage {

	public const SLUG = 'bulcom-checkout-templates';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_bulcom_template_activate', array( $this, 'activate' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Checkout template', 'bulcommerce' ), __( 'Checkout template', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Whether this screen has a tab of its own. An add-on that replaces the checkout can answer no —
	 * the screen stays registered, so links to it (from the add-on cards) keep working.
	 */
	public static function tab_visible(): bool {
		return (bool) apply_filters( 'bulcommerce_checkout_template_tab', true );
	}

	/**
	 * Delivery option templates: settings they stand for.
	 *
	 * @return array<string,array{name:string,desc:string,style:string,tabs:bool,wire:string,about:string,features:string[]}>
	 */
	public static function delivery_templates(): array {
		$templates = array(
			'modern'   => array(
				'name'     => __( 'Modern', 'bulcommerce' ),
				'desc'     => __( 'Cards with delivery time, type and price; the chosen office or address inside the card.', 'bulcommerce' ),
				'style'    => 'cards',
				'tabs'     => false,
				'wire'     => 'list',
				'about'    => __( 'Each delivery option is a card with its price, delivery time and type; when it needs an office or an address, the buyer chooses it inside the same card. It replaces WooCommerce\'s plain radio list on the classic and the block checkout. The colours, corners and logos are set with "Customise".', 'bulcommerce' ),
				'features' => array( __( 'Delivery time', 'bulcommerce' ), __( 'Office chosen in the card', 'bulcommerce' ), __( 'Less visual noise', 'bulcommerce' ) ),
			),
			'classic'  => array(
				'name'     => __( 'Classic', 'bulcommerce' ),
				'desc'     => __( 'Buttons with the courier logos in a tidy grid.', 'bulcommerce' ),
				'style'    => 'tiles',
				'tabs'     => false,
				'wire'     => 'grid',
				'about'    => __( 'The couriers are shown as tiles in a grid, each with its logo - a compact, familiar look. The office or locality search appears below the options once a courier is chosen. Works on the classic and the block checkout; colours and logos are set with "Customise".', 'bulcommerce' ),
				'features' => array( __( 'Courier logos', 'bulcommerce' ), __( 'Compact', 'bulcommerce' ), __( 'Office search below the options', 'bulcommerce' ) ),
			),
			'rows'     => array(
				'name'     => __( 'Rows with logos', 'bulcommerce' ),
				'desc'     => __( 'Accordion - each courier opens with its price, delivery time and office search.', 'bulcommerce' ),
				'style'    => 'accordion',
				'tabs'     => false,
				'wire'     => 'rows',
				'about'    => __( 'The couriers are stacked as rows; the chosen one opens like an accordion to show its price, delivery time and the office search inside the row. Good when there are many couriers. Works on the classic and the block checkout; colours and logos are set with "Customise".', 'bulcommerce' ),
				'features' => array( __( 'Courier logos', 'bulcommerce' ), __( 'Price and delivery time', 'bulcommerce' ), __( 'Office search in the row', 'bulcommerce' ) ),
			),
			'courier'  => array(
				'name'     => __( 'By courier', 'bulcommerce' ),
				'desc'     => __( 'One row per courier; opens on click to show its delivery types.', 'bulcommerce' ),
				'style'    => 'grouped',
				'tabs'     => false,
				'pro'      => true,
				'wire'     => 'rows',
				'about'    => __( 'The couriers are stacked as rows, one each - Econt, Speedy, and so on. A courier offering more than one delivery type (to an office, to an address, a parcel locker…) opens on click to show them, instead of listing every courier/type combination as its own row from the start; a courier with only one type is shown as a plain row, nothing to open. Classic checkout only - the block checkout falls back to tiles.', 'bulcommerce' ),
				'features' => array( __( 'One row per courier', 'bulcommerce' ), __( 'Delivery types open on click', 'bulcommerce' ), __( 'A shorter list to start with', 'bulcommerce' ) ),
			),
			'locator'  => array(
				'name'     => __( 'Locator', 'bulcommerce' ),
				'desc'     => __( 'Two steps - first where (office, locker, address), then which courier.', 'bulcommerce' ),
				'style'    => 'cards',
				'tabs'     => true,
				'wire'     => 'steps',
				'about'    => __( 'The buyer chooses in two steps: first where to receive the parcel (an office, a locker or their address), then which courier for that choice. Fewer options at once, and the nearest offices first. Works on the classic and the block checkout; colours and logos are set with "Customise".', 'bulcommerce' ),
				'features' => array( __( 'Where first', 'bulcommerce' ), __( 'Nearest offices', 'bulcommerce' ), __( 'Fewer options at once', 'bulcommerce' ) ),
			),
			'standard' => array(
				'name'     => __( 'WooCommerce standard', 'bulcommerce' ),
				'desc'     => __( 'WooCommerce\'s own list of shipping options, unchanged.', 'bulcommerce' ),
				'style'    => 'standard',
				'tabs'     => false,
				'wire'     => 'plain',
				'about'    => __( 'WooCommerce\'s own list of shipping options, with nothing added - no cards, no logos. The courier office or locality picker still appears when a courier that needs one is chosen. The safest choice with an unusual theme.', 'bulcommerce' ),
				'features' => array( __( 'Matches every theme', 'bulcommerce' ), __( 'Nothing new for buyers', 'bulcommerce' ) ),
			),
		);
		// "By courier" is a paid-edition template; the free edition does not offer it.
		if ( ! \BulCommerce\Edition::is_pro() ) {
			unset( $templates['courier'] );
		}
		// A shop without WooCommerce is offered what its own checkout really has: the two templates
		// written for it and FluentCart's own list. Offering five that come out as two would be a menu
		// of two dishes under five names.
		if ( ! \BulCommerce\Store::has_woo() ) {
			$templates = array(
				'modern'   => array(
					'name'     => __( 'Modern', 'bulcommerce' ),
					'desc'     => __( 'Cards with the courier logo, what it is and its price.', 'bulcommerce' ),
					'style'    => 'cards',
					'tabs'     => false,
					'wire'     => 'list',
					'about'    => __( 'Each way of delivering is a card with the courier\'s logo, what it is and its price, and the chosen one is marked by its border. The town and the office are chosen below, as before. It is drawn in the colours your shop is set to in FluentCart, so it matches the rest of the checkout without setting anything twice.', 'bulcommerce' ),
					'features' => array( __( 'Courier logos', 'bulcommerce' ), __( 'Your shop\'s own colours', 'bulcommerce' ), __( 'The chosen one is plain to see', 'bulcommerce' ) ),
				),
				'rows'     => array(
					'name'     => __( 'Rows with logos', 'bulcommerce' ),
					'desc'     => __( 'One list, a row each; the chosen row opens.', 'bulcommerce' ),
					'style'    => 'accordion',
					'tabs'     => false,
					'wire'     => 'rows',
					'about'    => __( 'The couriers are stacked in one list, a row each with its logo and its price. A row says only who delivers and for how much; what it means, and the town and the point it needs, appear in the row itself once it is chosen - one open at a time, because one delivery is chosen at a time. Good when there are many couriers, and the shortest list to start with.', 'bulcommerce' ),
					'features' => array( __( 'Courier logos', 'bulcommerce' ), __( 'A short list to start with', 'bulcommerce' ), __( 'Office search in the row', 'bulcommerce' ) ),
				),
				'standard' => array(
					'name'     => __( 'Standard', 'bulcommerce' ),
					'desc'     => __( 'FluentCart\'s own list of shipping options, unchanged.', 'bulcommerce' ),
					'style'    => 'standard',
					'tabs'     => false,
					'wire'     => 'plain',
					'about'    => __( 'FluentCart\'s own list of shipping options, with nothing added - no cards, no logos. The courier office or locality picker still appears when a courier that needs one is chosen.', 'bulcommerce' ),
					'features' => array( __( 'Matches every theme', 'bulcommerce' ), __( 'Nothing new for buyers', 'bulcommerce' ) ),
				),
			);
		}
		return $templates;
	}

	public static function active_delivery_template(): string {
		$style = \BulCommerce\Shipping\Checkout\DeliveryDisplay::style();
		$tabs  = Settings::yes( 'delivery_tabs' );
		foreach ( self::delivery_templates() as $id => $template ) {
			if ( $template['style'] === $style && ( 'standard' === $style || $template['tabs'] === $tabs ) ) {
				return $id;
			}
		}
		return 'modern';
	}

	/** @return array<string,array{name:string,desc:string,wire:string,about?:string,hides?:string[],features:string[]}> */
	public static function checkout_templates(): array {
		return array(
			'classic' => array(
				'name'     => __( 'Classic', 'bulcommerce' ),
				'desc'     => __( 'The familiar WooCommerce checkout - address fields and summary, with the courier picker.', 'bulcommerce' ),
				'wire'     => 'columns',
				'about'    => __( 'Every field WooCommerce asks for is shown as usual. The only thing added is the courier picker, for choosing the office or the delivery address. Nothing is hidden.', 'bulcommerce' ),
				'features' => array( __( 'Works with every theme', 'bulcommerce' ), __( 'Nothing new for buyers', 'bulcommerce' ), __( 'Most stable', 'bulcommerce' ) ),
			),
			'compact' => array(
				'name'     => __( 'Compact', 'bulcommerce' ),
				'desc'     => __( 'With a courier delivery, the courier locality and office replace the address fields.', 'bulcommerce' ),
				'wire'     => 'list',
				'about'    => __( 'When the buyer chooses a courier with an office or locality picker (Econt, Speedy, BOX NOW…) or pickup from your shop, the address fields below are hidden and not required - the address is taken from the courier choice (or your shop, for pickup). With courier-to-address, or any other delivery, WooCommerce\'s usual fields come back. Name, phone and e-mail are always shown.', 'bulcommerce' ),
				'hides'    => array(
					__( 'Country', 'bulcommerce' ),
					__( 'Region', 'bulcommerce' ),
					__( 'Postcode', 'bulcommerce' ),
					__( 'Town / City', 'bulcommerce' ),
					__( 'Street address', 'bulcommerce' ),
					__( 'Apartment, second line', 'bulcommerce' ),
				),
				'features' => array( __( 'Fewer fields', 'bulcommerce' ), __( 'Address filled from the courier choice', 'bulcommerce' ) ),
			),
		);
	}

	public function activate(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_template_activate' );
		$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$id   = sanitize_key( wp_unslash( $_POST['template'] ?? '' ) );
		if ( 'delivery' === $kind && isset( self::delivery_templates()[ $id ] ) ) {
			$template = self::delivery_templates()[ $id ];
			self::save_settings(
				array(
					'delivery_style' => $template['style'],
					'delivery_tabs'  => $template['tabs'] ? 'yes' : '',
				)
			);
		} elseif ( 'checkout' === $kind && isset( self::checkout_templates()[ $id ] ) ) {
			self::save_settings( array( 'checkout_layout' => 'compact' === $id ? 'compact' : 'standard' ) );
		} elseif ( 'cart' === $kind ) {
			self::save_settings( array( 'cart_drawer' => empty( $_POST['on'] ) ? '' : 'yes' ) );
		} else {
			AdminApp::back( self::SLUG );
		}
		AdminApp::notice( 'success', __( 'The template is active on the checkout.', 'bulcommerce' ) );
		wp_safe_redirect( AdminApp::url( self::SLUG, array( 'kind' => 'delivery' === $kind ? '' : 'checkout', 'template' => 'cart' === $kind ? 'cart' : $id ) ) );
		exit;
	}

	/**
	 * Save some of the plugin settings through the settings validation.
	 *
	 * @param array<string,string> $values form-shaped (a ticked box is "yes", unticked empty)
	 */
	public static function save_settings( array $values ): void {
		$input = array( '__fields' => implode( ',', array_keys( $values ) ) ) + $values;
		update_option( Settings::OPTION, has_filter( 'sanitize_option_' . Settings::OPTION ) ? $input : ( new SettingsPage() )->sanitize( $input ) );
		AdminApp::keep_settings_errors( Settings::OPTION );
	}

	private static function wire( string $kind ): void {
		$parts = array(
			'list'    => array( 'row', array( 1, 1, 1 ) ),
			'grid'    => array( 'grid', array( 1, 1, 1, 1 ) ),
			'rows'    => array( 'row', array( 1, 1, 1, 1 ) ),
			'steps'   => array( 'grid', array( 1, 1, 1, 1 ) ),
			'plain'   => array( 'row', array( 1, 1 ) ),
			'columns' => array( 'grid', array( 1, 1 ) ),
			'drawer'  => array( 'grid', array( 1, 1 ) ),
		)[ $kind ] ?? array( 'row', array( 1, 1 ) );
		echo '<span class="bulcom-wire' . ( 'grid' === $parts[0] ? ' bulcom-wire--row' : '' ) . '" aria-hidden="true">';
		foreach ( $parts[1] as $i => $unused ) {
			echo '<span' . ( 0 === $i ? ' class="is-accent"' : '' ) . '></span>';
		}
		echo '</span>';
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$kind     = 'checkout' === sanitize_key( wp_unslash( $_GET['kind'] ?? '' ) ) ? 'checkout' : 'delivery'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		$selected = sanitize_key( wp_unslash( $_GET['template'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		AdminApp::open( self::SLUG );
		AdminApp::checkout_subnav( self::SLUG );

		if ( 'delivery' === $kind ) {
			$templates = self::delivery_templates();
			$active    = self::active_delivery_template();
		} else {
			$templates         = self::checkout_templates();
			$templates['cart'] = array(
				'name'     => __( 'Side cart', 'bulcommerce' ),
				'desc'     => __( 'A panel with the cart opens when a product is added, so buyers go to the checkout without leaving the page.', 'bulcommerce' ),
				'wire'     => 'drawer',
				'about'    => __( 'The buyer reviews the cart in a panel and its button leads on to your own checkout page. The checkout itself is not changed. Its side, colours, texts and the products offered under the cart are set in Add-ons → Side cart.', 'bulcommerce' ),
				'features' => array( __( 'Works with either checkout', 'bulcommerce' ), __( 'Change quantities on any page', 'bulcommerce' ) ),
			);
			$active = \BulCommerce\Shipping\Checkout\CompactLayout::enabled() ? 'compact' : 'classic';
		}
		$selected = isset( $templates[ $selected ] ) ? $selected : $active;
		$current  = $templates[ $selected ];
		$in_use   = 'cart' === $selected ? Settings::yes( 'cart_drawer' ) : $selected === $active;
		?>
		<div class="bulcom-grid bulcom-grid--side" style="margin-top:0">
			<div>
				<div class="bulcom-toolbar">
					<div class="bulcom-seg-group" style="width:100%">
						<a class="bulcom-seg<?php echo 'delivery' === $kind ? ' is-active' : ''; ?>" style="flex:1;justify-content:center" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>"><?php esc_html_e( 'Delivery', 'bulcommerce' ); ?></a>
						<a class="bulcom-seg<?php echo 'checkout' === $kind ? ' is-active' : ''; ?>" style="flex:1;justify-content:center" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'kind' => 'checkout' ) ) ); ?>"><?php esc_html_e( 'Checkout', 'bulcommerce' ); ?></a>
					</div>
				</div>
				<div class="bulcom-options" style="margin-top:12px">
					<?php foreach ( $templates as $id => $template ) : ?>
						<?php $on = 'cart' === $id ? Settings::yes( 'cart_drawer' ) : $id === $active; ?>
						<a class="bulcom-option<?php echo $id === $selected ? ' is-selected' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array_filter( array( 'kind' => 'checkout' === $kind ? 'checkout' : '', 'template' => $id ) ) ) ); ?>" style="text-decoration:none;color:inherit">
							<?php self::wire( $template['wire'] ); ?>
							<span style="flex:1 1 auto;min-width:0">
								<span class="bulcom-option__name"><?php echo esc_html( $template['name'] ); ?>
									<?php if ( ! empty( $template['pro'] ) ) : ?>
										<span class="bulcom-badge bulcom-badge--blue"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></span>
									<?php endif; ?>
									<?php if ( $on ) : ?>
										<span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'In use', 'bulcommerce' ); ?></span>
									<?php endif; ?>
								</span>
								<span class="bulcom-option__desc"><?php echo esc_html( $template['desc'] ); ?></span>
							</span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>

			<section class="bulcom-card bulcom-card--flush">
				<div class="bulcom-panel-head">
					<div style="min-width:0">
						<h2><?php echo esc_html( $current['name'] ); ?>
							<?php if ( ! empty( $current['pro'] ) ) : ?>
								<span class="bulcom-badge bulcom-badge--blue"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></span>
							<?php endif; ?>
							<?php if ( $in_use ) : ?>
								<span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'In use', 'bulcommerce' ); ?></span>
							<?php endif; ?>
						</h2>
						<p class="bulcom-muted" style="margin-top:4px"><?php echo esc_html( $current['desc'] ); ?></p>
					</div>
					<div class="bulcom-panel-head__actions">
						<?php if ( 'cart' === $selected ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_template_activate' ); ?>
								<input type="hidden" name="action" value="bulcom_template_activate">
								<input type="hidden" name="kind" value="cart">
								<input type="hidden" name="on" value="<?php echo $in_use ? '' : '1'; ?>">
								<button class="bulcom-btn<?php echo $in_use ? ' bulcom-btn--ghost' : ''; ?>"><?php echo esc_html( $in_use ? __( 'Turn off', 'bulcommerce' ) : __( 'Turn on', 'bulcommerce' ) ); ?></button>
							</form>
						<?php elseif ( $in_use ) : ?>
							<span class="bulcom-in-use"><?php echo Icon::svg( 'check', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'In use', 'bulcommerce' ); ?></span>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_template_activate' ); ?>
								<input type="hidden" name="action" value="bulcom_template_activate">
								<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
								<input type="hidden" name="template" value="<?php echo esc_attr( $selected ); ?>">
								<button class="bulcom-btn"><?php esc_html_e( 'Activate this template', 'bulcommerce' ); ?></button>
							</form>
						<?php endif; ?>
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( CheckoutDesignPage::SLUG ) ); ?>"><?php echo Icon::svg( 'settings', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Customise', 'bulcommerce' ); ?></a>
					</div>
				</div>
				<div class="bulcom-preview-stage">
					<?php
					if ( 'delivery' === $kind ) {
						DeliveryPreview::render( $current['style'], array( 'tabs' => $current['tabs'] ) + DeliveryPreview::current_flags(), 'bulcom-tpl-preview' );
					} elseif ( 'cart' === $selected ) {
						self::cart_preview();
					} else {
						self::checkout_preview( 'compact' === $selected );
					}
					?>
				</div>
				<?php if ( ! empty( $current['about'] ) ) : ?>
					<div class="bulcom-tpl-about">
						<p><?php echo esc_html( $current['about'] ); ?></p>
						<?php if ( ! empty( $current['hides'] ) ) : ?>
							<p class="bulcom-tpl-about__label"><?php esc_html_e( 'Hidden with a courier office or locality, and filled from the courier choice:', 'bulcommerce' ); ?></p>
							<div class="bulcom-tpl-chips">
								<?php foreach ( $current['hides'] as $hidden_field ) : ?>
									<span><?php echo esc_html( $hidden_field ); ?></span>
								<?php endforeach; ?>
							</div>
							<p class="bulcom-tpl-about__keep"><?php esc_html_e( 'Always shown: name, phone and e-mail.', 'bulcommerce' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="bulcom-features">
					<?php foreach ( $current['features'] as $feature ) : ?>
						<span><?php echo esc_html( $feature ); ?></span>
					<?php endforeach; ?>
				</div>
			</section>
		</div>
		<?php
		AdminApp::close();
	}

	private static function checkout_preview( bool $compact ): void {
		$flags = DeliveryPreview::current_flags();
		?>
		<div class="bulcom-preview bulcom-checkout-preview">
			<p class="bulcom-preview__title"><?php esc_html_e( 'Billing and delivery', 'bulcommerce' ); ?></p>
			<div class="bulcom-preview-fields">
				<div class="bulcom-preview-fields__form">
					<span class="bulcom-preview__field"><?php esc_html_e( 'First and last name', 'bulcommerce' ); ?></span>
					<span class="bulcom-preview__field"><?php esc_html_e( 'Phone', 'bulcommerce' ); ?></span>
					<span class="bulcom-preview__field"><?php esc_html_e( 'E-mail', 'bulcommerce' ); ?></span>
					<?php if ( ! $compact ) : ?>
						<span class="bulcom-preview__field"><?php esc_html_e( 'Town / postcode', 'bulcommerce' ); ?></span>
						<span class="bulcom-preview__field"><?php esc_html_e( 'Street address', 'bulcommerce' ); ?></span>
					<?php endif; ?>
					<span class="bulcom-preview__section"><?php esc_html_e( 'Delivery', 'bulcommerce' ); ?></span>
					<?php DeliveryPreview::options( 'cards', $flags, 'bulcom-copreview' ); ?>
					<?php if ( $compact ) : ?>
						<span class="bulcom-preview__hint"><?php esc_html_e( 'The address is taken from the chosen courier office - the separate address fields are hidden.', 'bulcommerce' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="bulcom-preview-fields__summary">
					<strong><?php esc_html_e( 'Order', 'bulcommerce' ); ?></strong>
					<div><span><?php esc_html_e( 'Products', 'bulcommerce' ); ?></span><span><?php echo esc_html( AdminApp::money( 28990 ) ); ?></span></div>
					<div><span><?php esc_html_e( 'Shipping', 'bulcommerce' ); ?></span><span><?php echo esc_html( AdminApp::money( 499 ) ); ?></span></div>
					<div><strong><?php esc_html_e( 'Total', 'bulcommerce' ); ?></strong><strong><?php echo esc_html( AdminApp::money( 29489 ) ); ?></strong></div>
				</div>
			</div>
			<div class="bulcom-preview__total">
				<span><?php esc_html_e( 'Total', 'bulcommerce' ); ?></span>
				<strong><?php echo esc_html( AdminApp::money( 29489 ) ); ?></strong>
				<button type="button" class="bulcom-preview__button" tabindex="-1"><?php esc_html_e( 'Place order', 'bulcommerce' ); ?></button>
			</div>
		</div>
		<?php
	}

	private static function cart_preview(): void {
		?>
		<div class="bulcom-preview">
			<div class="bulcom-preview-cart">
				<div class="bulcom-preview-cart__page"></div>
				<div class="bulcom-preview-cart__drawer">
					<strong><?php esc_html_e( 'Cart', 'bulcommerce' ); ?></strong>
					<span></span><span></span>
					<div style="display:flex;justify-content:space-between"><span style="background:none;height:auto"><?php esc_html_e( 'Total', 'bulcommerce' ); ?></span><strong><?php echo esc_html( AdminApp::money( 28990 ) ); ?></strong></div>
					<button type="button" class="bulcom-preview__button" style="border:0;border-radius:10px;background:var(--bulcom-accent,#2563eb);color:#fff;padding:10px;font:inherit;font-weight:600" tabindex="-1"><?php esc_html_e( 'Checkout', 'bulcommerce' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}
