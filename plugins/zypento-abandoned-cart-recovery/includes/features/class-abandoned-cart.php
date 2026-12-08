<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://zypento.com
 * @since      1.0.0
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * @since      1.0.0
 * @package    zypento
 * @subpackage zypento/includes
 * @author     Zypento <dev@zypento.com>
 */
class Abandoned_Cart {

	/**
	 * Plugin-specific settings option key. Held as an associative
	 * array so multiple toggles can ship in one option row + one
	 * atomic update, rather than spreading across separate options.
	 * Autoload is OFF (see process_settings_save) so this isn't
	 * loaded on every page-view — admin reads it; gates on the
	 * checkout/REST path read it via get_option's per-request cache.
	 */
	const OPTION_KEY = 'zypento_ac_settings';

	/**
	 * Define the core functionality of the plugin.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {

		global $zypento_ac_objects;

		add_action( 'woocommerce_add_to_cart', array( $this, 'track_abandoned_cart' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'order_placed' ), 10, 1 );

		// Guest-email capture: re-fire the cart tracker every time WC's
		// checkout AJAX updates the order review. By that point WC has
		// already populated the customer object with whatever the guest
		// typed into the billing form (including #billing_email), so
		// get_cart_data() can read it and the platform's cart/update
		// gets the email-included payload.
		//
		// Note: WC's update_order_review only fires for fields that
		// affect totals (country, postcode, shipping). The email field
		// alone doesn't trigger it — that's what /checkout-email-captured
		// (registered below) covers.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'track_checkout_progress' ) );

		// REST route for the JS shim on the checkout page. Listens to
		// the #billing_email field's change/blur and POSTs the value
		// here. See assets/js/src/frontend/checkoutEmailCapture.js.
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Plugin-specific settings — this plugin contributes the
		// "Cart recovery" group + "Privacy & capture" panel to the
		// shared admin page. Shell chrome (left rail, middle shell,
		// right rail) is rendered by Core\Admin in whichever plugin
		// wins the menu-page registration.
		add_filter( 'zypento_admin_nav', array( $this, 'add_settings_menu_item' ) );
		add_filter( 'zypento_admin_variables', array( $this, 'add_admin_variables' ) );
		add_action( 'zypento_admin_page_content', array( $this, 'abandoned_cart_settings' ) );
		add_action( 'zypento_admin_page_rail', array( $this, 'add_rail_cards' ) );

	}

	/**
	 * Is the "Collect shopper email at checkout" toggle currently on?
	 *
	 * Single source of truth — the three gates (Core\Frontend's JS
	 * enqueue, process_checkout_email's REST handler, and
	 * track_checkout_progress's AJAX hook) all call this. The admin
	 * partial reads it to set the initial checkbox state.
	 *
	 * Filter exposed so multisite policies / tests can force a value
	 * without touching the DB. Absence of the key means OFF — the
	 * absence of an explicit yes is interpreted as no.
	 *
	 * @return bool
	 */
	public static function is_email_capture_enabled() {
		$settings = get_option( self::OPTION_KEY, array() );
		$val      = ( is_array( $settings ) && isset( $settings['collect_checkout_email'] ) )
			? (string) $settings['collect_checkout_email']
			: '0';
		return (bool) apply_filters( 'zypento_ac_collect_email_enabled', '1' === $val );
	}

	/**
	 * Register the "Cart recovery" group + its items on the shared
	 * left sidebar. Core\Admin owns the Dashboard group; we append
	 * ours via the zypento_admin_nav filter. Grouped structure means
	 * the rendered sidebar always shows a "Cart recovery" heading
	 * even when there's only one child item — by design.
	 *
	 * @param array $nav Grouped nav structure.
	 * @return array
	 */
	public function add_settings_menu_item( $nav ) {

		if ( ! is_array( $nav ) ) {
			$nav = array();
		}

		$nav['cart_recovery'] = array(
			'title' => esc_html__( 'Cart recovery', 'zypento-abandoned-cart-recovery' ),
			'items' => array(
				'privacy_capture' => array(
					'title'  => esc_html__( 'Privacy & capture', 'zypento-abandoned-cart-recovery' ),
					'target' => '.zypento-privacy-capture',
					'icon'   => 'cart',
				),
			),
		);

		return $nav;

	}

	/**
	 * Inject the Privacy & capture panel into the shared admin page
	 * via the zypento_admin_page_content action. The panel sits
	 * inside the shared shell and uses the standard section-row
	 * markup so it visually matches the shell-owned panels.
	 */
	public function abandoned_cart_settings() {

		$zypento_ac_collect_email = self::is_email_capture_enabled();
		include ZYPENTO_AC_PLUGIN_PATH . 'partials/admin/main.php';

	}

	/**
	 * Emit right-rail cards owned by this plugin. The Learn card is
	 * scoped to every panel in the Cart recovery group — today
	 * that's just Privacy & capture, but we list them out so adding
	 * a new child to the group is a one-line update here. Scoping
	 * is enforced client-side by settings.js, which supports
	 * comma-separated panel targets on data-rail-scope.
	 */
	public function add_rail_cards() {

		// Comma-separated list of every panel target in the Cart
		// recovery group. Keep in sync with add_settings_menu_item().
		$cart_recovery_scope = '.zypento-privacy-capture';
		?>
		<div class="zypento-rail-card" data-rail-scope="<?php echo esc_attr( $cart_recovery_scope ); ?>">
			<h3><?php esc_html_e( 'Learn cart recovery', 'zypento-abandoned-cart-recovery' ); ?></h3>
			<p><?php esc_html_e( 'Free guides to writing nudges that convert and staying onside with GDPR.', 'zypento-abandoned-cart-recovery' ); ?></p>
			<a href="https://zypento.com/help/writing-nudges" target="_blank" rel="noopener"><?php esc_html_e( 'Writing nudges that convert', 'zypento-abandoned-cart-recovery' ); ?></a>
			<a href="https://zypento.com/help/compliance"     target="_blank" rel="noopener"><?php esc_html_e( 'Setting up legally compliant capture', 'zypento-abandoned-cart-recovery' ); ?></a>
			<a href="https://zypento.com/help/ai-engine"      target="_blank" rel="noopener"><?php esc_html_e( 'Picking the right AI model', 'zypento-abandoned-cart-recovery' ); ?></a>
			<a href="https://zypento.com/help/activity"       target="_blank" rel="noopener"><?php esc_html_e( 'Reading the activity feed', 'zypento-abandoned-cart-recovery' ); ?></a>
		</div>
		<?php

	}


	/**
	 * Expose the cart-recovery-settings REST URL to the admin JS
	 * context. zypentoAdminVariables.api.admin.cartRecoverySettings
	 * is read by assets/js/src/admin/cart-settings.js on save.
	 *
	 * @param array $variables Variables for admin.
	 * @return array
	 */
	public function add_admin_variables( $variables ) {

		if ( ! is_array( $variables ) ) {
			$variables = array();
		}
		if ( ! isset( $variables['api'] ) || ! is_array( $variables['api'] ) ) {
			$variables['api'] = array();
		}
		if ( ! isset( $variables['api']['admin'] ) || ! is_array( $variables['api']['admin'] ) ) {
			$variables['api']['admin'] = array();
		}

		$variables['api']['admin']['cartRecoverySettings'] = get_rest_url( null, ZYPENTO_AC_NAMESPACE . '/cart-recovery-settings' );

		return $variables;

	}

	/**
	 * Register the /checkout-email-captured route.
	 *
	 * Nonce-protected via a body field (matches the plugin's existing
	 * admin-route pattern). permission_callback is '__return_true'
	 * because checkout is guest-accessible; the nonce + WP session
	 * cookie pairing is the actual auth.
	 */
	public function register_routes() {

		register_rest_route(
			ZYPENTO_AC_NAMESPACE,
			'/checkout-email-captured',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'process_checkout_email' ),
					'args'                => array(
						'email'      => array(
							'description'       => esc_html__( 'Captured billing email.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => function( $value ) {
								return false !== is_email( $value );
							},
						),
						'first_name' => array(
							'description'       => esc_html__( 'Captured billing first name.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'last_name'  => array(
							'description'       => esc_html__( 'Captured billing last name.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'nonce'      => array(
							'description'       => esc_html__( 'WP nonce for the request.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => function( $value ) {
								return false !== wp_verify_nonce( $value, 'zypento-abandoned-cart-recovery' );
							},
						),
					),
					'permission_callback' => '__return_true',
				),
			)
		);

		// Cart-recovery-specific settings save. Parallel to
		// Core\Admin's /admin-settings (which owns the shared API-
		// connection panel); this one writes only to OPTION_KEY.
		// Payload shape:
		// value: JSON string, e.g. { "collect_checkout_email": "1" }
		// nonce: zypento-admin.
		register_rest_route(
			ZYPENTO_AC_NAMESPACE,
			'/cart-recovery-settings',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'process_settings_save' ),
					'args'                => array(
						'value' => array(
							'description'       => esc_html__( 'Settings JSON payload.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'nonce' => array(
							'description'       => esc_html__( 'Plugin-specific nonce (zypento-abandoned-cart action).', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => function ( $value ) {
								// Plugin-specific action — NOT the shared
								// `zypento-admin` nonce that the
								// /admin-settings (credentials) endpoint
								// verifies. cart-settings.js sends
								// zypentoAdminVariables.abandonedCartNonce
								// for this route.
								return (bool) wp_verify_nonce( $value, 'zypento-abandoned-cart' );
							},
						),
					),
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
				),
			)
		);

	}

	/**
	 * POST /cart-recovery-settings handler.
	 *
	 * Merges the incoming values into the existing OPTION_KEY array
	 * (rather than overwriting wholesale) so a partial payload from
	 * a future second tab can't accidentally clear the toggle. Today
	 * the only recognised field is collect_checkout_email; anything
	 * else in the payload is ignored.
	 *
	 * Autoload is set to 'no' — the option is only read on the
	 * admin page render and on the three gates, none of which run
	 * on uncached frontend pages, so autoloading would be wasted.
	 *
	 * @param \WP_REST_Request $request The REST request.
	 * @return \WP_REST_Response
	 */
	public function process_settings_save( $request ) {

		$raw     = isset( $request['value'] ) ? (string) $request['value'] : '';
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return rest_ensure_response(
				array(
					'result' => false,
					'reason' => 'invalid_payload',
				)
			);
		}

		$current = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		if ( array_key_exists( 'collect_checkout_email', $decoded ) ) {
			$current['collect_checkout_email'] = ( '1' === (string) $decoded['collect_checkout_email'] ) ? '1' : '0';
		}

		update_option( self::OPTION_KEY, $current, false );

		return rest_ensure_response(
			array(
				'result' => true,
				'data'   => array(
					'collect_checkout_email' => isset( $current['collect_checkout_email'] ) ? $current['collect_checkout_email'] : '0',
				),
			)
		);

	}

	/**
	 * Handler for /checkout-email-captured.
	 *
	 * Sets the email on WC's session customer (so subsequent reads
	 * pick it up) and re-fires the cart tracker so the platform's
	 * abandoned_carts row gets the email-included payload.
	 *
	 * Idempotent on the platform side — repeated calls with the same
	 * email just UPDATE the existing row.
	 *
	 * @param \WP_REST_Request $request The REST request.
	 * @return \WP_REST_Response
	 */
	public function process_checkout_email( $request ) {

		global $zypento_ac_objects;

		// Privacy gate. The toggle is the upstream decision; this
		// 403 is the defensive belt-and-braces in case a stale JS
		// shim or a malicious client tries to push email through
		// after the merchant has flipped it back to OFF.
		if ( ! self::is_email_capture_enabled() ) {
			return new \WP_REST_Response(
				array(
					'result' => false,
					'reason' => 'capture_disabled',
				),
				403
			);
		}

		$email = sanitize_email( $request['email'] );
		if ( ! $email ) {
			return rest_ensure_response(
				array(
					'result' => false,
					'reason' => 'invalid_email',
				)
			);
		}

		$first_name = isset( $request['first_name'] ) ? sanitize_text_field( $request['first_name'] ) : '';
		$last_name  = isset( $request['last_name'] ) ? sanitize_text_field( $request['last_name'] ) : '';

		// Read the plugin's own session cookie — this is the cart
		// identifier the platform uses to find the existing row.
		// Doesn't depend on WC's session being loaded in REST context.
		$session_id = isset( $_COOKIE['zypento_ac_session_id'] )
			? sanitize_text_field( wp_unslash( $_COOKIE['zypento_ac_session_id'] ) )
			: '';
		if ( '' === $session_id ) {
			return rest_ensure_response(
				array(
					'result' => false,
					'reason' => 'no_session',
				)
			);
		}

		// Surgical merge into the platform's existing cart row. Does
		// NOT go through add_cart() — that path requires
		// WC()->cart->get_cart_contents() which is unreliable in REST
		// context, and would overwrite the cart row's cart_items with
		// an empty array. cart/update-email instead merges only the
		// fields we pass into the stored cart JSON.
		$zypento_ac_objects['zypento']->update_email( $session_id, $email, $first_name, $last_name );

		// Best-effort: also tell WC's customer object about the
		// captured values so any subsequent in-session lookups see
		// them. Failure here doesn't affect the cart row.
		if ( function_exists( 'WC' ) ) {
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}
			if ( WC()->customer ) {
				WC()->customer->set_billing_email( $email );
				if ( '' !== $first_name ) {
					WC()->customer->set_billing_first_name( $first_name );
				}
				if ( '' !== $last_name ) {
					WC()->customer->set_billing_last_name( $last_name );
				}
				WC()->customer->save();
			}
		}

		return rest_ensure_response( array( 'result' => true ) );

	}

	/**
	 * Tracks the abandoned cart and sends the cart data to zypento.
	 *
	 * @since 1.0.0
	 */
	public function track_abandoned_cart() {

		global $zypento_ac_objects;

		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$payload = $this->get_cart_data();

		$zypento_ac_objects['zypento']->add_cart( $payload );

	}

	/**
	 * Hook target for `woocommerce_checkout_update_order_review`.
	 *
	 * Fires on every checkout-form AJAX update — typically several
	 * times during one guest checkout (email entry, address change,
	 * shipping selection, coupon apply, etc.). On each fire, WC has
	 * already updated its in-session customer object with the latest
	 * form values, so reading `WC()->customer->get_billing_email()`
	 * returns whatever the guest most recently typed.
	 *
	 * Re-fires the standard tracker only when an email is present —
	 * sending another empty-email update would just churn next_check
	 * on the platform row without unlocking recovery.
	 *
	 * @since 1.0.0
	 */
	public function track_checkout_progress() {

		global $zypento_ac_objects;

		// Privacy gate. WC()->customer->get_billing_email() returns
		// whatever the guest most recently typed into the billing
		// form — exactly the data this hook would otherwise forward
		// to the platform. Bail before we read it.
		if ( ! self::is_email_capture_enabled() ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->customer ) {
			return;
		}
		$email = (string) WC()->customer->get_billing_email();
		if ( '' === $email ) {
			// No email yet — nothing new to forward.
			return;
		}

		// get_cart_data() now reads WC()->customer for guests, so the
		// payload arrives with the email field populated. The platform's
		// cart/update is idempotent on session_id — it UPDATEs the row
		// the original add_to_cart fired created.
		//
		// Note: this re-fire path runs inside the checkout AJAX, where
		// wp_doing_ajax() returns true on WP-core admin-ajax but is
		// false on WC's wc-ajax endpoint. Either way we want to send,
		// so we call add_cart directly rather than via
		// track_abandoned_cart() (which bails on wp_doing_ajax()).
		$payload = $this->get_cart_data();
		$zypento_ac_objects['zypento']->add_cart( $payload );

	}

	/**
	 * Generate or retrieve a custom session ID via cookie.
	 *
	 * @since 1.0.0
	 * @return string The custom session ID.
	 */
	public function get_custom_cart_session_id() {

		global $zypento_ac_objects;

		$cookie_name = 'zypento_ac_session_id';
		if ( ! isset( $_COOKIE[ $cookie_name ] ) ) {
			$site_path = wp_parse_url( site_url(), PHP_URL_PATH );
			if ( ! $site_path ) {
				$site_path = '/';
			}
			$new_id = $zypento_ac_objects['utilities']->random_key( 64 );
			setcookie( $cookie_name, $new_id, time() + ( 30 * DAY_IN_SECONDS ), $site_path );
			$_COOKIE[ $cookie_name ] = $new_id; // for immediate access.
		}
		return sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );

	}

	/**
	 * Collects cart and user information.
	 *
	 * @since 1.0.0
	 * @return array The cart and user data.
	 */
	public function get_cart_data() {

		global $zypento_ac_objects;

		$cart  = WC()->cart ? WC()->cart->get_cart_contents() : array();
		$items = array();

		foreach ( $cart as $item ) {
			$product = $item['data'];
			// Raw values — they're going through JSON serialisation,
			// not HTML output. Receiving side escapes at render time
			// (htmlspecialchars in the email composer, etc.). Using
			// esc_html() here was double-escaping and corrupting names
			// containing quotes/ampersands.
			$items[] = array(
				'product_id' => $item['product_id'],
				'name'       => $product->get_name(),
				'quantity'   => $item['quantity'],
				'price'      => $product->get_price(),
			);
		}

		$user      = wp_get_current_user();
		$full_name = '';
		$email     = '';
		if ( is_user_logged_in() ) {
			$first_name = get_user_meta( $user->ID, 'first_name', true );
			$last_name  = get_user_meta( $user->ID, 'last_name', true );
			$full_name  = trim( $first_name . ' ' . $last_name );
			$email      = $user->user_email;
		} elseif ( function_exists( 'WC' ) && WC()->customer ) {
			// Guest path. WC's checkout AJAX populates the customer
			// object as the guest types into the billing form, so
			// these are empty until they reach checkout and start
			// filling it out. After that they reflect whatever's in
			// the WC session.
			$full_name = trim(
				WC()->customer->get_billing_first_name() . ' ' .
				WC()->customer->get_billing_last_name()
			);
			$email     = WC()->customer->get_billing_email();
		}

		$page_url = '';
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$page_url = home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		}

		$user_agent = '';
		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$user_agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}

		$ip_address = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		// Raw values to the JSON encoder. See note above. `page_url`
		// stays as esc_url because URL-syntax validation is data-shape
		// hygiene (still useful) and doesn't double-escape; `is_checkout`
		// is a bool, no escaping concerns.
		return array(
			'session_id'  => $this->get_custom_cart_session_id(),
			'user_id'     => get_current_user_id(),
			'name'        => $full_name,
			'email'       => $email,
			'cart_items'  => $items,
			'timestamp'   => current_time( 'mysql' ),
			'page_url'    => esc_url( $page_url ),
			'is_checkout' => (bool) is_checkout(),
			'user_agent'  => $user_agent,
			'ip_address'  => $ip_address,
		);
	}


	/**
	 * Handles actions after an order is placed to mark the cart as recovered.
	 *
	 * @since 1.0.0
	 * @param int $order_id The ID of the placed order.
	 */
	public function order_placed( $order_id ) {

		global $zypento_ac_objects;

		$site_path = wp_parse_url( site_url(), PHP_URL_PATH );
		if ( ! $site_path ) {
			$site_path = '/';
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$session_id = $this->get_custom_cart_session_id();

		// Raw values — sent through JSON encoding, escaped at render
		// time by the receiver. esc_html() here was double-escaping.
		$payload = array(
			'session_id' => $session_id,
			'order_id'   => $order->get_id(),
			'recovered'  => true,
			'timestamp'  => current_time( 'mysql' ),
			'cart_total' => $order->get_total(),
		);

		$cookie_name            = 'zypento_ac_coupon';
		$came_via_recovery_link = isset( $_COOKIE[ $cookie_name ] );

		if ( $came_via_recovery_link ) {

			// Recovery flow — customer arrived via a recovery email's
			// cart_link (the zypento_ac_code URL param sets the cookie).
			// Build the items list + call recover_cart so the platform
			// writes a recovered_carts row.
			$items = array();
			foreach ( $order->get_items() as $item_id => $item ) {

				$product = $item->get_product();
				if ( ! $product ) {
					continue;
				}

				// Raw values — see note in get_cart_data() above.
				$items[] = array(
					'product_id' => $product->get_id(),
					'name'       => $product->get_name(),
					'quantity'   => $item->get_quantity(),
					'price'      => $product->get_price(),
				);

			}

			$payload['cart'] = $items;

			$zypento_ac_objects['zypento']->recover_cart( $payload );

		} else {

			// Regular checkout — no recovery cookie, treat as a
			// non-attributed purchase. close_cart cleans the abandoned
			// cart rows so the cron stops sending nudges to a customer
			// who already bought.
			$zypento_ac_objects['zypento']->close_cart( $payload );

		}

		// Cookie clean-up — runs on BOTH paths now.
		//
		// The session_id cookie identifies the customer's current
		// abandoned-cart cycle. Once an order completes (recovery or
		// not), that cycle is over and the cookie should clear, so
		// the next add-to-cart starts a fresh cycle with a fresh
		// identifier. Previously this only fired on the recovery
		// branch — asymmetric and surprising. The recovery-coupon
		// cookie clearing is also moved here so both die together.
		setcookie( 'zypento_ac_session_id', '', time() - 3600, $site_path );
		if ( $came_via_recovery_link ) {
			setcookie( $cookie_name, '', time() - 3600, $site_path );
		}

	}

}
