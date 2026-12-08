<?php
/**
 * Plugin Name:       Storehuman for WooCommerce
 * Description:       A 3D avatar sales assistant that talks to your customers by voice or chat and uses your store for them: finds products, shows them, picks options, fills the cart and takes them to checkout.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Storehuman
 * Author URI:        https://storehuman.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       storehuman-for-woocommerce
 * Domain Path:       /languages
 *
 * How it works: the plugin adds three scripts to the store. The avatar widget is
 * served by the Storehuman service (it runs the conversation, by text or voice).
 * assets/storehuman-tienda.js and assets/storehuman-woocommerce.js let the avatar
 * use the store through the WooCommerce Store API, in the customer's browser and
 * with the customer's own cart. Payment is always made by the customer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STOREHUMAN_WOO_VERSION', '1.0.0' );
if ( ! defined( 'STOREHUMAN_WOO_APP' ) ) {
	define( 'STOREHUMAN_WOO_APP', 'https://storehuman.com' );
}

/** Reads a setting of the plugin. */
function storehuman_woo_option( $name, $default = '' ) {
	$value = get_option( 'storehuman_woo_' . $name, '' );
	return '' === $value ? $default : $value;
}

/** A valid assistant key: cmp_ followed by 20 to 40 letters and digits. */
function storehuman_woo_valid_key( $value ) {
	$value = trim( (string) $value );
	return preg_match( '/^cmp_[A-Za-z0-9]{20,40}$/', $value ) ? $value : '';
}

function storehuman_woo_settings_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=storehuman' ) );
}

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'storehuman-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

// ── Settings page (WooCommerce → Storehuman) ──
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Storehuman', 'Storehuman', 'manage_woocommerce', 'storehuman', 'storehuman_woo_settings_page' );
	},
	60
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( storehuman_woo_settings_url() ) . '">' . esc_html__( 'Settings', 'storehuman-for-woocommerce' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'storehuman_woo',
			'storehuman_woo_mode',
			array(
				'type'              => 'string',
				'sanitize_callback' => function ( $v ) {
					return in_array( $v, array( 'live', 'test', 'off' ), true ) ? $v : 'test';
				},
				'default'           => 'test',
			)
		);
		register_setting(
			'storehuman_woo',
			'storehuman_woo_format',
			array(
				'type'              => 'string',
				'sanitize_callback' => function ( $v ) {
					return 'chat' === $v ? 'chat' : 'voice';
				},
				'default'           => 'voice',
			)
		);

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Start the connection: go to Storehuman with a one-time code.
		if ( isset( $_GET['page'], $_GET['storehuman_connect'] ) && 'storehuman' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'storehuman_connect' );
			$state = wp_generate_password( 32, false, false );
			set_transient( 'storehuman_woo_state_' . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
			$url = add_query_arg(
				array(
					'plataforma' => 'woocommerce',
					'web'        => rawurlencode( home_url( '/' ) ),
					'volver'     => rawurlencode( storehuman_woo_settings_url() ),
					'estado'     => $state,
					'nombre'     => rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				),
				STOREHUMAN_WOO_APP . '/conectar/'
			);
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the Storehuman service is a fixed, known host.
			exit;
		}

		// Back from Storehuman: save the key if the one-time code matches.
		if ( isset( $_GET['page'], $_GET['storehuman_clave'], $_GET['storehuman_estado'] ) && 'storehuman' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified with the one-time code below.
			$expected = get_transient( 'storehuman_woo_state_' . get_current_user_id() );
			$state    = sanitize_text_field( wp_unslash( $_GET['storehuman_estado'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$key      = storehuman_woo_valid_key( sanitize_text_field( wp_unslash( $_GET['storehuman_clave'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_transient( 'storehuman_woo_state_' . get_current_user_id() );
			if ( $expected && $key && hash_equals( (string) $expected, $state ) ) {
				update_option( 'storehuman_woo_key', $key );
				wp_safe_redirect( storehuman_woo_settings_url( array( 'storehuman_msg' => 'connected' ) ) );
			} else {
				wp_safe_redirect( storehuman_woo_settings_url( array( 'storehuman_msg' => 'failed' ) ) );
			}
			exit;
		}

		// Disconnect.
		if ( isset( $_POST['storehuman_disconnect'] ) ) {
			check_admin_referer( 'storehuman_disconnect' );
			delete_option( 'storehuman_woo_key' );
			wp_safe_redirect( storehuman_woo_settings_url( array( 'storehuman_msg' => 'disconnected' ) ) );
			exit;
		}
	}
);

function storehuman_woo_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$key    = storehuman_woo_valid_key( storehuman_woo_option( 'key' ) );
	$mode   = storehuman_woo_option( 'mode', 'test' );
	$format = storehuman_woo_option( 'format', 'voice' );
	$msg    = isset( $_GET['storehuman_msg'] ) ? sanitize_key( wp_unslash( $_GET['storehuman_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap">
		<h1>Storehuman</h1>
		<?php if ( 'connected' === $msg ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Your store is connected to Storehuman.', 'storehuman-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'failed' === $msg ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'The connection could not be completed. Please try again.', 'storehuman-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'disconnected' === $msg ) : ?>
			<div class="notice notice-info"><p><?php esc_html_e( 'Your store is no longer connected.', 'storehuman-for-woocommerce' ); ?></p></div>
		<?php endif; ?>

		<p><?php esc_html_e( 'A 3D avatar that talks to your customers by voice or chat, finds products, shows them, fills the cart and takes them to checkout. Payment is always made by the customer.', 'storehuman-for-woocommerce' ); ?></p>

		<h2><?php esc_html_e( 'Connection', 'storehuman-for-woocommerce' ); ?></h2>
		<?php if ( $key ) : ?>
			<p>
				<span class="dashicons dashicons-yes-alt" style="color:#008a20" aria-hidden="true"></span>
				<?php esc_html_e( 'Connected to Storehuman.', 'storehuman-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( STOREHUMAN_WOO_APP . '/panel/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your Storehuman panel', 'storehuman-for-woocommerce' ); ?></a>
				<?php esc_html_e( '(avatar, voice, business information, credits and sales statistics).', 'storehuman-for-woocommerce' ); ?>
			</p>
			<form method="post">
				<?php wp_nonce_field( 'storehuman_disconnect' ); ?>
				<button type="submit" name="storehuman_disconnect" value="1" class="button"><?php esc_html_e( 'Disconnect', 'storehuman-for-woocommerce' ); ?></button>
			</form>
		<?php else : ?>
			<p><?php esc_html_e( 'Sign in or create your Storehuman account, choose an avatar and come back here. No keys to copy.', 'storehuman-for-woocommerce' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( storehuman_woo_settings_url( array( 'storehuman_connect' => 1 ) ), 'storehuman_connect' ) ); ?>"><?php esc_html_e( 'Connect to Storehuman', 'storehuman-for-woocommerce' ); ?></a></p>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'storehuman_woo' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Who sees it', 'storehuman-for-woocommerce' ); ?></th>
					<td>
						<label><input type="radio" name="storehuman_woo_mode" value="live" <?php checked( $mode, 'live' ); ?>> <?php esc_html_e( 'All visitors', 'storehuman-for-woocommerce' ); ?></label><br>
						<label><input type="radio" name="storehuman_woo_mode" value="test" <?php checked( $mode, 'test' ); ?>> <?php esc_html_e( 'Only store managers who are logged in (to try it first)', 'storehuman-for-woocommerce' ); ?></label><br>
						<label><input type="radio" name="storehuman_woo_mode" value="off" <?php checked( $mode, 'off' ); ?>> <?php esc_html_e( 'Off', 'storehuman-for-woocommerce' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'How it appears', 'storehuman-for-woocommerce' ); ?></th>
					<td>
						<label><input type="radio" name="storehuman_woo_format" value="voice" <?php checked( $format, 'voice' ); ?>> <?php esc_html_e( 'Voice only: the avatar in a corner, without a window; it starts talking when opened', 'storehuman-for-woocommerce' ); ?></label><br>
						<label><input type="radio" name="storehuman_woo_format" value="chat" <?php checked( $format, 'chat' ); ?>> <?php esc_html_e( 'Window with chat: customers can type or talk', 'storehuman-for-woocommerce' ); ?></label>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<p class="description">
			<?php
			printf(
				/* translators: 1: Storehuman address, 2: terms link, 3: privacy link */
				esc_html__( 'This plugin connects to the Storehuman service (%1$s), which runs the conversation with your customers. The avatar can only do in your store what this plugin allows: search and show products, prepare the cart and take the customer to checkout. %2$s · %3$s', 'storehuman-for-woocommerce' ),
				esc_html( STOREHUMAN_WOO_APP ),
				'<a href="' . esc_url( STOREHUMAN_WOO_APP . '/terminos/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'storehuman-for-woocommerce' ) . '</a>',
				'<a href="' . esc_url( STOREHUMAN_WOO_APP . '/privacidad/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy', 'storehuman-for-woocommerce' ) . '</a>'
			);
			?>
		</p>
	</div>
	<?php
}

/** What page the customer is on, so the avatar knows. */
function storehuman_woo_current_page() {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$product = wc_get_product( get_queried_object_id() );
		return array(
			'tipo'     => 'producto',
			'producto' => $product ? $product->get_slug() : '',
		);
	}
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		return array(
			'tipo'   => 'categoria',
			'nombre' => single_term_title( '', false ),
		);
	}
	if ( is_search() ) {
		return array(
			'tipo'  => 'busqueda',
			'texto' => get_search_query(),
		);
	}
	if ( function_exists( 'is_cart' ) && is_cart() ) {
		return array( 'tipo' => 'carrito' );
	}
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return array( 'tipo' => 'pago' );
	}
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return array( 'tipo' => 'tienda' );
	}
	if ( is_front_page() ) {
		return array( 'tipo' => 'inicio' );
	}
	return array( 'tipo' => 'otra' );
}

/** Should the avatar be shown on this request? */
function storehuman_woo_should_load() {
	if ( is_admin() || ! function_exists( 'WC' ) ) {
		return false;
	}
	if ( ! storehuman_woo_valid_key( storehuman_woo_option( 'key' ) ) ) {
		return false;
	}
	$mode = storehuman_woo_option( 'mode', 'test' );
	if ( 'off' === $mode ) {
		return false;
	}
	return 'live' === $mode || current_user_can( 'manage_woocommerce' );
}

// ── In the store ──
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! storehuman_woo_should_load() ) {
			return;
		}
		$shop   = wc_get_page_id( 'shop' );
		$config = array(
			'rest'   => esc_url_raw( rest_url() ),
			'nonce'  => wp_create_nonce( 'wc_store_api' ),
			'moneda' => get_woocommerce_currency(),
			'locale' => substr( get_locale(), 0, 2 ),
			'urls'   => array(
				'inicio'  => home_url( '/' ),
				'tienda'  => $shop > 0 ? get_permalink( $shop ) : home_url( '/' ),
				'carrito' => wc_get_cart_url(),
				'pago'    => wc_get_checkout_url(),
			),
			'pagina' => storehuman_woo_current_page(),
		);

		// "Order received" page: report the order for the sales statistics (it only
		// counts if this customer talked to the avatar in the last 7 days).
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			$order_id  = absint( get_query_var( 'order-received' ) );
			$order     = $order_id ? wc_get_order( $order_id ) : null;
			$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key is the check.
			if ( $order && $order_key && hash_equals( $order->get_order_key(), $order_key ) && ! $order->has_status( array( 'failed', 'cancelled' ) ) ) {
				$config['pedido'] = array(
					'pedido' => (string) $order->get_order_number(),
					'total'  => (float) $order->get_total(),
					'moneda' => $order->get_currency(),
				);
			}
		}

		$base = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_enqueue_script( 'storehuman-tienda', $base . 'storehuman-tienda.js', array(), STOREHUMAN_WOO_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'storehuman-woo', $base . 'storehuman-woocommerce.js', array( 'storehuman-tienda' ), STOREHUMAN_WOO_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'storehuman-tienda', 'window.StorehumanWoo = ' . wp_json_encode( $config ) . ';', 'before' );
		// The avatar widget is the Storehuman service itself (see readme: External services).
		wp_enqueue_script( 'storehuman-widget', STOREHUMAN_WOO_APP . '/widget.js', array(), STOREHUMAN_WOO_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		if ( isset( $config['pedido'] ) ) {
			wp_add_inline_script(
				'storehuman-widget',
				'(function(p){function a(){var w=window.StorehumanWidget||window.CompanionsWidget;if(w&&w.venta)w.venta(p);}if(window.StorehumanWidget||window.CompanionsWidget)a();else window.addEventListener("storehuman:listo",a,{once:true});})(' . wp_json_encode( $config['pedido'] ) . ');',
				'after'
			);
		}
	}
);

// Attributes of the widget script: assistant key and format.
add_filter(
	'script_loader_tag',
	function ( $tag, $handle ) {
		if ( 'storehuman-widget' !== $handle ) {
			return $tag;
		}
		$attrs = ' data-key="' . esc_attr( storehuman_woo_valid_key( storehuman_woo_option( 'key' ) ) ) . '"';
		if ( 'voice' === storehuman_woo_option( 'format', 'voice' ) ) {
			$attrs .= ' data-modo="voz"';
		}
		return str_replace( ' src=', $attrs . ' src=', $tag );
	},
	10,
	2
);
