<?php
/**
 * Admin: order screen box, orders list column, help page, setup notice.
 *
 * @package Sablecraft_Add_To_Existing_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class Sablecraft_ATEO_Admin {

	const HELP_PAGE   = 'sablecraft-add-to-existing-order';
	const DISMISS_KEY = 'sablecraft_ateo_setup_notice_dismissed';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 10, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( SABLECRAFT_ATEO_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_dismiss_notice' ) );
	}

	/* ------------------------------------------------------------ assets */

	/**
	 * Admin styles on order screens and the help page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( false === strpos( $id, 'shop_order' ) && false === strpos( $id, 'wc-orders' ) && false === strpos( (string) $hook, self::HELP_PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'sablecraft-ateo-admin', SABLECRAFT_ATEO_URL . 'assets/admin.css', array(), SABLECRAFT_ATEO_VERSION );
	}

	/* ------------------------------------------------------------ orders */

	/**
	 * Link to an order's edit screen.
	 *
	 * @param WC_Order $order Order.
	 * @return string HTML.
	 */
	private static function edit_link( WC_Order $order ) {
		return '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>';
	}

	/**
	 * Order status badge.
	 *
	 * @param WC_Order $order Order.
	 * @return string HTML.
	 */
	private static function status_badge( WC_Order $order ) {
		return '<mark class="order-status status-' . esc_attr( $order->get_status() ) . '"><span>' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</span></mark>';
	}

	/**
	 * Add the "Ship together" box to linked orders.
	 *
	 * @param string           $screen_id     Screen or post type.
	 * @param WP_Post|WC_Order $post_or_order Object being edited.
	 */
	public static function add_meta_box( $screen_id, $post_or_order = null ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof WC_Order || ( ! Sablecraft_ATEO::parent_of( $order ) && ! Sablecraft_ATEO::children_of( $order ) ) ) {
			return;
		}
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'sablecraft-ateo-ship-together', __( 'Ship together', 'sablecraft-add-to-existing-order' ), array( __CLASS__, 'render_meta_box' ), $screen, 'side', 'high' );
	}

	/**
	 * Render the "Ship together" box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Object being edited.
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$parent = Sablecraft_ATEO::parent_of( $order );
		if ( $parent ) {
			echo '<p class="sablecraft-ateo-flag">';
			printf(
				/* translators: %s: link to the earlier order */
				esc_html__( 'Ships with order %s', 'sablecraft-add-to-existing-order' ),
				self::edit_link( $parent ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in edit_link().
			);
			echo ' ' . self::status_badge( $parent ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_badge().
			echo '<p class="description">' . esc_html__( 'The customer asked for this to go in the same parcel. Pack it with that order.', 'sablecraft-add-to-existing-order' ) . '</p>';
			return;
		}
		$children = Sablecraft_ATEO::children_of( $order );
		echo '<p class="sablecraft-ateo-flag">' . esc_html(
			sprintf(
				/* translators: %d: number of add-on orders */
				_n( 'Also pack %d more order in this parcel:', 'Also pack %d more orders in this parcel:', count( $children ), 'sablecraft-add-to-existing-order' ),
				count( $children )
			)
		) . '</p><ul class="sablecraft-ateo-list">';
		foreach ( $children as $child ) {
			echo '<li><strong>' . self::edit_link( $child ) . '</strong> ' . self::status_badge( $child ) . '<ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helpers.
			foreach ( $child->get_items() as $item ) {
				echo '<li>' . esc_html( $item->get_quantity() . ' × ' . $item->get_name() ) . '</li>';
			}
			echo '</ul></li>';
		}
		echo '</ul>';
	}

	/**
	 * Add the orders list column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['sablecraft_ateo'] = __( 'Ship together', 'sablecraft-add-to-existing-order' );
			}
		}
		if ( ! isset( $out['sablecraft_ateo'] ) ) {
			$out['sablecraft_ateo'] = __( 'Ship together', 'sablecraft-add-to-existing-order' );
		}
		return $out;
	}

	/**
	 * Render the orders list column.
	 *
	 * @param string       $column Column key.
	 * @param WC_Order|int $order  Order or post ID.
	 */
	public static function render_column( $column, $order ) {
		if ( 'sablecraft_ateo' !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$parent = Sablecraft_ATEO::parent_of( $order );
		if ( $parent ) {
			/* translators: %s: earlier order number */
			echo '<span class="sablecraft-ateo-pill">' . esc_html( sprintf( __( 'with #%s', 'sablecraft-add-to-existing-order' ), $parent->get_order_number() ) ) . '</span>';
			return;
		}
		$children = Sablecraft_ATEO::children_of( $order );
		if ( $children ) {
			$nums = array_map(
				static function ( $c ) {
					return '#' . $c->get_order_number();
				},
				$children
			);
			echo '<span class="sablecraft-ateo-pill sablecraft-ateo-pill--parent">+ ' . esc_html( implode( ', ', $nums ) ) . '</span>';
		}
	}

	/* ------------------------------------------------------------ setup */

	/**
	 * Shipping zones that include the method.
	 *
	 * @return array[] Each: name, enabled, url.
	 */
	public static function zones_using_method() {
		$out   = array();
		$zones = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zones() : array();
		$zones[0] = array(
			'id'               => 0,
			'zone_name'        => __( 'Locations not covered by your other zones', 'sablecraft-add-to-existing-order' ),
			'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods(),
		);
		foreach ( $zones as $zone ) {
			foreach ( (array) $zone['shipping_methods'] as $method ) {
				if ( Sablecraft_ATEO::METHOD_ID === $method->id ) {
					$out[] = array(
						'name'    => $zone['zone_name'],
						'enabled' => $method->is_enabled(),
						'url'     => admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . absint( $zone['id'] ) ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'Shipping zones', 'sablecraft-add-to-existing-order' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::HELP_PAGE ) ) . '">' . esc_html__( 'Help', 'sablecraft-add-to-existing-order' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Reminder to add the method to a shipping zone.
	 *
	 * Deliberately limited: only on the Plugins screen and WooCommerce's Shipping settings tab,
	 * only for shop managers, only until the method is in a zone, and it can be dismissed for good.
	 */
	public static function setup_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), self::DISMISS_KEY, true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reading which settings tab is open.
		$tab         = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$on_shipping = 'woocommerce_page_wc-settings' === $screen->id && 'shipping' === $tab;
		if ( ( 'plugins' !== $screen->id && ! $on_shipping ) || self::zones_using_method() ) {
			return;
		}
		$dismiss = wp_nonce_url( add_query_arg( 'sablecraft_ateo_dismiss', '1' ), 'sablecraft_ateo_dismiss' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Sablecraft Add to Existing Order is active.', 'sablecraft-add-to-existing-order' ) . '</strong> ';
		echo esc_html__( 'Add the “Add to existing order” method to a shipping zone so customers can use it.', 'sablecraft-add-to-existing-order' ) . '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'Go to shipping zones', 'sablecraft-add-to-existing-order' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::HELP_PAGE ) ) . '">' . esc_html__( 'How it works', 'sablecraft-add-to-existing-order' ) . '</a> ';
		echo '<a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'sablecraft-add-to-existing-order' ) . '</a></p></div>';
	}

	/**
	 * Handle the notice's Dismiss link.
	 */
	public static function maybe_dismiss_notice() {
		if ( ! isset( $_GET['sablecraft_ateo_dismiss'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'sablecraft_ateo_dismiss' );
		update_user_meta( get_current_user_id(), self::DISMISS_KEY, 1 );
		wp_safe_redirect( remove_query_arg( array( 'sablecraft_ateo_dismiss', '_wpnonce' ) ) );
		exit;
	}

	/* ------------------------------------------------------------ help page */

	/**
	 * Register the help page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Sablecraft Add to Existing Order – Help', 'sablecraft-add-to-existing-order' ),
			__( 'Add to Order help', 'sablecraft-add-to-existing-order' ),
			'manage_woocommerce',
			self::HELP_PAGE,
			array( __CLASS__, 'help_page' )
		);
	}

	/**
	 * Help & FAQ page.
	 */
	public static function help_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$zones = self::zones_using_method();
		$faq   = self::faq();
		?>
		<div class="wrap sablecraft-ateo-help">
			<h1><?php esc_html_e( 'Sablecraft Add to Existing Order', 'sablecraft-add-to-existing-order' ); ?></h1>
			<p class="sablecraft-ateo-lead"><?php esc_html_e( 'Customers who already have an order waiting to be sent can add a new order to it at checkout, so everything goes out in one parcel. No more order notes asking “can you ship this with my other order?”.', 'sablecraft-add-to-existing-order' ); ?></p>

			<div class="sablecraft-ateo-card">
				<h2><?php esc_html_e( 'Status', 'sablecraft-add-to-existing-order' ); ?></h2>
				<?php if ( $zones ) : ?>
					<p><?php esc_html_e( 'The “Add to existing order” option is set up in:', 'sablecraft-add-to-existing-order' ); ?></p>
					<ul class="sablecraft-ateo-zones">
						<?php foreach ( $zones as $zone ) : ?>
							<li>
								<a href="<?php echo esc_url( $zone['url'] ); ?>"><?php echo esc_html( $zone['name'] ); ?></a>
								<?php if ( $zone['enabled'] ) : ?>
									<span class="sablecraft-ateo-ok"><?php esc_html_e( 'On', 'sablecraft-add-to-existing-order' ); ?></span>
								<?php else : ?>
									<span class="sablecraft-ateo-off"><?php esc_html_e( 'Off', 'sablecraft-add-to-existing-order' ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="sablecraft-ateo-off-text"><?php esc_html_e( 'Not set up yet: it hasn’t been added to any shipping zone.', 'sablecraft-add-to-existing-order' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php esc_html_e( 'Go to shipping zones', 'sablecraft-add-to-existing-order' ); ?></a></p>
				<?php endif; ?>
			</div>

			<div class="sablecraft-ateo-card">
				<h2><?php esc_html_e( 'Getting started', 'sablecraft-add-to-existing-order' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Go to WooCommerce → Settings → Shipping and open the zone you post to (for example “UK”).', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><?php esc_html_e( 'Click “Add shipping method” and choose “Add to existing order”.', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><?php esc_html_e( 'Click “Edit” on it to check the settings. The defaults suit most shops: free, offered for Processing and On hold orders, never for collection orders.', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><?php esc_html_e( 'That’s it. Customers who are logged in and have an eligible order will see the option at checkout.', 'sablecraft-add-to-existing-order' ); ?></li>
				</ol>
			</div>

			<div class="sablecraft-ateo-grid">
				<div class="sablecraft-ateo-card">
					<h2><?php esc_html_e( 'What customers see', 'sablecraft-add-to-existing-order' ); ?></h2>
					<ul>
						<li><?php esc_html_e( 'An extra delivery option for each earlier order that hasn’t shipped, for example “Add to existing order #1234 (placed 3 Nov)”.', 'sablecraft-add-to-existing-order' ); ?></li>
						<li><?php esc_html_e( 'The new order uses the earlier order’s delivery address.', 'sablecraft-add-to-existing-order' ); ?></li>
						<li><?php esc_html_e( 'Their order page, thank-you page and emails say which order it will be sent with.', 'sablecraft-add-to-existing-order' ); ?></li>
					</ul>
				</div>
				<div class="sablecraft-ateo-card">
					<h2><?php esc_html_e( 'What you see', 'sablecraft-add-to-existing-order' ); ?></h2>
					<ul>
						<li><?php esc_html_e( 'A “Ship together” column in the orders list: “+ #1240” on the earlier order, “with #1234” on the new one.', 'sablecraft-add-to-existing-order' ); ?></li>
						<li><?php esc_html_e( 'A “Ship together” box on the earlier order listing the extra orders and their items to pack.', 'sablecraft-add-to-existing-order' ); ?></li>
						<li><?php esc_html_e( 'Order notes on both orders, and a line in the new-order email to the shop.', 'sablecraft-add-to-existing-order' ); ?></li>
						<li><?php esc_html_e( 'Mark each order Completed as normal when the parcel goes out.', 'sablecraft-add-to-existing-order' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="sablecraft-ateo-card">
				<h2><?php esc_html_e( 'Settings explained', 'sablecraft-add-to-existing-order' ); ?></h2>
				<dl class="sablecraft-ateo-settings">
					<dt><?php esc_html_e( 'Option name', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'The wording at checkout. Use {order_number}, {date} (date placed) and {items} (number of items).', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Cost', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Normally 0, as postage was paid on the first order. Set a small charge if adding items means a bigger parcel.', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Orders that can be added to', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Which order statuses count as “not shipped yet”. Default: Processing and On hold (pre-orders often sit in On hold). Custom statuses from other plugins appear here too.', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Not for orders using', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Shipping method IDs that mean “nothing to post”, so those orders are never offered. Default: local_pickup, pickup_location (WooCommerce’s collection options).', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Most orders to offer / Only orders from the last … days', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Limit how many earlier orders are listed (newest first) and how old they can be.', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Delivery address', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Copy the earlier order’s delivery address onto the new order, so the packing slip matches the parcel.', 'sablecraft-add-to-existing-order' ); ?></dd>
					<dt><?php esc_html_e( 'Subscriptions', 'sablecraft-add-to-existing-order' ); ?></dt>
					<dd><?php esc_html_e( 'Hide the option when the basket contains a subscription (WooCommerce Subscriptions). It’s never offered for renewal shipping.', 'sablecraft-add-to-existing-order' ); ?></dd>
				</dl>
			</div>

			<div class="sablecraft-ateo-card">
				<h2><?php esc_html_e( 'Frequently asked questions', 'sablecraft-add-to-existing-order' ); ?></h2>
				<?php foreach ( $faq as $qa ) : ?>
					<details class="sablecraft-ateo-faq">
						<summary><?php echo esc_html( $qa[0] ); ?></summary>
						<p><?php echo esc_html( $qa[1] ); ?></p>
					</details>
				<?php endforeach; ?>
			</div>

			<div class="sablecraft-ateo-card">
				<h2><?php esc_html_e( 'For developers', 'sablecraft-add-to-existing-order' ); ?></h2>
				<ul class="sablecraft-ateo-code">
					<li><code>sablecraft_ateo_is_eligible</code> – <?php esc_html_e( 'filter: return false to stop an earlier order being offered. Args: $eligible, $order, $user_id, $rules.', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><code>sablecraft_ateo_label</code> – <?php esc_html_e( 'filter: change the checkout label. Args: $label, $order, $template.', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><code>sablecraft_ateo_linked</code> – <?php esc_html_e( 'action: runs after a new order is linked. Args: $new_order, $earlier_order.', 'sablecraft-add-to-existing-order' ); ?></li>
					<li><code>_ateo_parent_order</code> / <code>_ateo_child_orders</code> – <?php esc_html_e( 'order meta holding the links.', 'sablecraft-add-to-existing-order' ); ?></li>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Questions and answers, shared with readme.txt.
	 *
	 * @return array[]
	 */
	public static function faq() {
		return array(
			array( __( 'Why can’t some customers see the option?', 'sablecraft-add-to-existing-order' ), __( 'It only appears when the customer is logged in and has at least one earlier order that is in an allowed status, is being posted (not collected), and isn’t already added to another order. Guests never see it, because there is no safe way to match a guest to their past orders.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'Does it work with the block checkout?', 'sablecraft-add-to-existing-order' ), __( 'Yes. It works with both the block checkout and the classic shortcode checkout, because it is a normal shipping method.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'What happens if the earlier order ships before the customer finishes checking out?', 'sablecraft-add-to-existing-order' ), __( 'The option disappears as soon as the earlier order leaves the allowed statuses, and WooCommerce asks the customer to pick another delivery option. If it changes in the split second between, the new order gets a note warning you.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'What if the earlier order is cancelled or refunded?', 'sablecraft-add-to-existing-order' ), __( 'Any orders that were added to it get a note telling you to ship them on their own.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'Can customers add to someone else’s order?', 'sablecraft-add-to-existing-order' ), __( 'No. Only the logged-in customer’s own orders are offered, and the link is checked again when the order is placed.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'The customer typed a different address at checkout. Which is used?', 'sablecraft-add-to-existing-order' ), __( 'With “Delivery address” ticked (the default), the new order takes the earlier order’s delivery address, because they’re going in the same parcel. The billing address is left as entered.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'Can I charge for it?', 'sablecraft-add-to-existing-order' ), __( 'Yes, set a Cost in the method settings. It’s free by default.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'Does it work with pre-order plugins or custom order statuses?', 'sablecraft-add-to-existing-order' ), __( 'Yes. Any registered order status can be chosen under “Orders that can be added to”.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'Does it change stock, payments or order totals?', 'sablecraft-add-to-existing-order' ), __( 'No. Each order is paid for and handled as normal; the plugin only links them and tells you to pack them together.', 'sablecraft-add-to-existing-order' ) ),
			array( __( 'What is removed when I delete the plugin?', 'sablecraft-add-to-existing-order' ), __( 'Its shipping method settings and the method entries in your shipping zones. The links stored on past orders are kept so your order history still makes sense.', 'sablecraft-add-to-existing-order' ) ),
		);
	}
}
