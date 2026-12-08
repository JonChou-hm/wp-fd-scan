<?php
/**
 * Plugin Name:          EZOZ – Australia Post eParcel, Sendle, Aramex & Couriers Please Shipping Labels
 * Plugin URI:           https://ezoz-shipping.com.au
 * Description:          Your Australian shipping on your own carrier accounts: labels for every carrier, each order priced with all of them and your real postage at checkout.
 * Version:              0.4.3
 * Author:               Synckony
 * Author URI:           https://synckony.com
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ezoz-shipping-for-australia
 *
 * GitHub ezoz#74. Run on the Railway test site (WordPress 7.1.5, WooCommerce 11.3.1) on 4 Dec 2026; Plugin Check clean.
 * The text domain is the wordpress.org slug that "EZOZ Shipping for Australia" gets, so the installed folder must be
 * `ezoz-shipping-for-australia` too (docs/ezoz-build/channel-setup/woocommerce.md).
 *
 * - Connect: posts this site's address and a secret the plugin made to EZOZ (app.ezoz-shipping.com.au), so EZOZ can
 *   ask WooCommerce for a REST key (WooCommerce's own screen) and later trust this plugin's checkout requests. The
 *   secret goes in the form's body, never in an address (0.3.0, ezoz#108).
 * - Checkout: the "EZOZ" shipping method sends the cart to EZOZ, signed with that secret, and shows the rates it
 *   gives. Answers are kept 10 minutes per cart. If EZOZ doesn't answer within 6 seconds, the method adds nothing
 *   for a minute (so a slow EZOZ doesn't slow every cart update) and the zone's other methods still show.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EZOZ_SHIPPING_APP', 'https://app.ezoz-shipping.com.au' );
define( 'EZOZ_SHIPPING_FILE', __FILE__ );
define( 'EZOZ_SHIPPING_VERSION', '0.4.3' );
define( 'EZOZ_SHIPPING_SECRET_OPTION', 'ezoz_secret' );
/**
 * Where this copy comes from. The WooCommerce.com Marketplace zip (scripts/woocom-zip.sh) says 'woocommerce.com': Connect
 * then tells EZOZ, and the store's plan is paid through WooCommerce.com, as the Marketplace requires.
 */
define( 'EZOZ_SHIPPING_DISTRIBUTION', 'wordpress.org' );

/** The plugin's own secret, made once. EZOZ keeps a copy sealed; it never leaves this site except in Connect's form. */
function ezoz_shipping_secret() {
	$secret = get_option( EZOZ_SHIPPING_SECRET_OPTION );
	if ( ! $secret ) {
		$secret = wp_generate_password( 48, false, false );
		update_option( EZOZ_SHIPPING_SECRET_OPTION, $secret, false );
	}
	return $secret;
}

register_activation_hook( __FILE__, 'ezoz_shipping_secret' );

require_once __DIR__ . '/includes/collect.php';

/** This site's address as EZOZ names the store: the host only. */
function ezoz_shipping_site_host() {
	return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/** WooCommerce's order tables and block checkout: the plugin reads neither orders nor the checkout's markup. */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'admin_menu',
	function () {
		// Under WooCommerce, as WooCommerce.com's extension UX guidelines ask (8 Dec 2026). Same slug: admin.php?page=ezoz.
		add_submenu_page( 'woocommerce', 'EZOZ', 'EZOZ', 'manage_woocommerce', 'ezoz', 'ezoz_shipping_admin_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ezoz' ) ) . '">' . esc_html__( 'Connect', 'ezoz-shipping-for-australia' ) . '</a>' );
		return $links;
	}
);

function ezoz_shipping_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( isset( $_POST['ezoz_collect_save'] ) && check_admin_referer( 'ezoz-collect' ) ) {
		update_option( EZOZ_SHIPPING_COLLECT_OPTION, isset( $_POST['ezoz_collect'] ) ? 'yes' : 'no' );
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'ezoz-shipping-for-australia' ) . '</p></div>';
	}
	// Connect opens a page of its own (below) that posts the secret to EZOZ: it's never in an address, so it stays out
	// of browser history and server logs, and it's only written into a page when someone with access clicks Connect.
	$connect  = wp_nonce_url( admin_url( 'admin-post.php?action=ezoz_connect' ), 'ezoz-connect' );
	$zones    = admin_url( 'admin.php?page=wc-settings&tab=shipping' );
	$is_https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	?>
	<div class="wrap">
		<h1>EZOZ</h1>
		<p><?php esc_html_e( 'Print labels for all your carriers on your own accounts. EZOZ prices each order with every carrier and shows your real postage at checkout.', 'ezoz-shipping-for-australia' ); ?></p>
		<?php if ( ! $is_https ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Your store address starts with http://. EZOZ can only connect to a store on https://. Ask your host to turn on SSL, then come back here.', 'ezoz-shipping-for-australia' ); ?></p></div>
		<?php endif; ?>
		<h2><?php esc_html_e( '1. Connect your store', 'ezoz-shipping-for-australia' ); ?></h2>
		<p><?php esc_html_e( 'Sign in to EZOZ, then approve EZOZ on the WooCommerce screen that opens. EZOZ reads your paid orders and adds the tracking number to each order you ship.', 'ezoz-shipping-for-australia' ); ?></p>
		<p>
			<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $connect ); ?>"><?php esc_html_e( 'Connect this store to EZOZ', 'ezoz-shipping-for-australia' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ezoz-shipping-for-australia' ); ?></span></a>
			<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( EZOZ_SHIPPING_APP . '/standalone/' ); ?>"><?php esc_html_e( 'Open EZOZ', 'ezoz-shipping-for-australia' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ezoz-shipping-for-australia' ); ?></span></a>
		</p>
		<h2><?php esc_html_e( '2. Show your postage at checkout', 'ezoz-shipping-for-australia' ); ?></h2>
		<p><?php esc_html_e( 'Add the EZOZ shipping method to the shipping zones you send to.', 'ezoz-shipping-for-australia' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( $zones ); ?>"><?php esc_html_e( 'Open shipping zones', 'ezoz-shipping-for-australia' ); ?></a></p>
		<h2><?php esc_html_e( '3. Parcel Lockers and Post Offices', 'ezoz-shipping-for-australia' ); ?></h2>
		<p><?php esc_html_e( 'Let customers in Australia send their order to a Parcel Locker or Post Office near them. They choose it at checkout, and EZOZ addresses the Australia Post label to it. Part of EZOZ\'s Pro plan.', 'ezoz-shipping-for-australia' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'ezoz-collect' ); ?>
			<p><label><input type="checkbox" name="ezoz_collect" value="1" <?php checked( ezoz_shipping_collect_on() ); ?> /> <?php esc_html_e( 'Offer collection at checkout', 'ezoz-shipping-for-australia' ); ?></label></p>
			<p><button type="submit" name="ezoz_collect_save" value="1" class="button"><?php esc_html_e( 'Save', 'ezoz-shipping-for-australia' ); ?></button></p>
		</form>
	</div>
	<?php
}

/**
 * Connect's page: a form that posts this site's address and the secret to EZOZ, sent at once by a script, with its
 * button for a browser that doesn't run it. EZOZ keeps them for the tab while the merchant signs in.
 */
function ezoz_shipping_connect_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You need to be able to manage WooCommerce to connect this store.', 'ezoz-shipping-for-australia' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ezoz-connect' );
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	ezoz_shipping_connect_form();
	exit;
}

/** The page Connect opens: the form, its button, and the script that sends it. */
function ezoz_shipping_connect_form() {
	?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="robots" content="noindex">
	<title><?php esc_html_e( 'Connecting to EZOZ', 'ezoz-shipping-for-australia' ); ?></title>
</head>
<body>
	<form id="ezoz-connect" method="post" action="<?php echo esc_url( EZOZ_SHIPPING_APP . '/standalone/connect/woo' ); ?>">
		<input type="hidden" name="site" value="<?php echo esc_attr( home_url() ); ?>">
		<input type="hidden" name="secret" value="<?php echo esc_attr( ezoz_shipping_secret() ); ?>">
		<?php if ( 'woocommerce.com' === EZOZ_SHIPPING_DISTRIBUTION ) : ?>
		<input type="hidden" name="from" value="woocommerce.com">
		<?php endif; ?>
		<p><?php esc_html_e( 'Opening EZOZ…', 'ezoz-shipping-for-australia' ); ?></p>
		<p><button type="submit"><?php esc_html_e( 'Continue to EZOZ', 'ezoz-shipping-for-australia' ); ?></button></p>
	</form>
	<?php wp_print_inline_script_tag( 'document.getElementById("ezoz-connect").submit();' ); ?>
</body>
</html>
	<?php
}

add_action( 'admin_post_ezoz_connect', 'ezoz_shipping_connect_page' );

add_action(
	'woocommerce_shipping_init',
	function () {
		if ( class_exists( 'EZOZ_Shipping_Method' ) ) {
			return;
		}

		/** Checkout prices from EZOZ: the store's carriers, rules and markup, as set in EZOZ. */
		class EZOZ_Shipping_Method extends WC_Shipping_Method {
			public function __construct( $instance_id = 0 ) {
				$this->id                   = 'ezoz';
				$this->instance_id          = absint( $instance_id );
				$this->method_title         = __( 'EZOZ', 'ezoz-shipping-for-australia' );
				$this->method_description   = __( 'Your carriers\' prices at checkout, with the markup and rules you set in EZOZ.', 'ezoz-shipping-for-australia' );
				$this->supports             = array( 'shipping-zones', 'instance-settings' );
				$this->instance_form_fields = array(
					'title' => array(
						'title'       => __( 'Name in this zone', 'ezoz-shipping-for-australia' ),
						'type'        => 'text',
						'description' => __( 'Only you see this name. Customers see each service EZOZ prices, like Parcel Post.', 'ezoz-shipping-for-australia' ),
						'default'     => __( 'EZOZ', 'ezoz-shipping-for-australia' ),
					),
				);
				$this->init_settings();
				$this->title = $this->get_option( 'title', __( 'EZOZ', 'ezoz-shipping-for-australia' ) );
				add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
			}

			/** The cart as EZOZ reads it: destination, each item with its weight in grams and price in dollars. */
			private function body( $package ) {
				$contents = array();
				$items    = isset( $package['contents'] ) && is_array( $package['contents'] ) ? $package['contents'] : array();
				foreach ( $items as $item ) {
					$product = isset( $item['data'] ) ? $item['data'] : null;
					if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) {
						continue;
					}
					$weight     = (float) $product->get_weight();
					$contents[] = array(
						'sku'        => $product->get_sku(),
						'product_id' => $product->get_id(),
						'quantity'   => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
						'grams'      => $weight > 0 ? (int) round( wc_get_weight( $weight, 'g' ) ) : 0,
						'price'      => (float) $product->get_price(),
						'name'       => $product->get_name(),
					);
				}
				$d    = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
				$part = function ( $key ) use ( $d ) {
					return isset( $d[ $key ] ) ? (string) $d[ $key ] : '';
				};
				return wp_json_encode(
					array(
						'destination' => array(
							'country'   => $part( 'country' ),
							'state'     => $part( 'state' ),
							'postcode'  => $part( 'postcode' ),
							'city'      => $part( 'city' ),
							'address'   => $part( 'address' ),
							'address_2' => $part( 'address_2' ),
						),
						'contents'    => $contents,
						'currency'    => get_woocommerce_currency(),
					)
				);
			}

			/** EZOZ's answer, or null when it didn't give one. Rates missing an id, a name or a price are left out. */
			private function fetch_rates( $body ) {
				$response = wp_remote_post(
					EZOZ_SHIPPING_APP . '/channels/woo/rates',
					array(
						'timeout' => 6,
						'headers' => array(
							'Content-Type'     => 'application/json',
							'X-EZOZ-Site'      => ezoz_shipping_site_host(),
							'X-EZOZ-Signature' => hash_hmac( 'sha256', $body, ezoz_shipping_secret() ),
						),
						'body'    => $body,
					)
				);
				if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
					return null;
				}
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( ! is_array( $data ) || ! isset( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
					return null;
				}
				$rates = array();
				foreach ( $data['rates'] as $rate ) {
					if ( ! is_array( $rate ) || ! isset( $rate['id'], $rate['label'], $rate['cost'] ) || ! is_numeric( $rate['cost'] ) ) {
						continue;
					}
					$id    = sanitize_key( (string) $rate['id'] );
					$label = sanitize_text_field( (string) $rate['label'] );
					$cost  = (float) $rate['cost'];
					if ( '' === $id || '' === $label || $cost < 0 ) {
						continue;
					}
					$rates[] = array(
						'id'    => $id,
						'label' => $label,
						'cost'  => $cost,
					);
				}
				return $rates;
			}

			public function calculate_shipping( $package = array() ) {
				$body  = $this->body( $package );
				$cache = 'ezoz_rates_' . md5( $body );
				$rates = get_transient( $cache );
				if ( false === $rates ) {
					$rates = $this->fetch_rates( $body );
					if ( null === $rates ) {
						set_transient( $cache, array(), MINUTE_IN_SECONDS );
						return;
					}
					set_transient( $cache, $rates, 10 * MINUTE_IN_SECONDS );
				}
				foreach ( (array) $rates as $rate ) {
					$this->add_rate(
						array(
							'id'    => $this->get_rate_id( $rate['id'] ),
							'label' => $rate['label'],
							'cost'  => $rate['cost'],
						)
					);
				}
			}
		}
	}
);

add_filter(
	'woocommerce_shipping_methods',
	function ( $methods ) {
		$methods['ezoz'] = 'EZOZ_Shipping_Method';
		return $methods;
	}
);
