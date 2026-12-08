<?php
/**
 * Plugin Name: Polisis Action
 * Description: Securely synchronizes catalog and consented behavioral signals with Polisis Action.
 * Version: 1.6.25
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Polisis
 * Author URI: https://polisis.gr/
 * Plugin URI: https://polisis.gr/polisis-action/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: polisis-action
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

final class Polisis_Action_Plugin {
	private const OPTION_KEY = 'polisis_action_settings';
	private const LEGACY_OPTION_KEY = 'polisis_webact_settings';
	private const VERSION = '1.6.25';
	private const CATALOG_BATCH_SIZE = 100;
	private const API_PATH = '/api/plugin/v1/catalog/sync';
	private const CATALOG_PUSH_API_PATH = '/api/plugin/v1/catalog/push';
	private const CATALOG_POLICY_API_PATH = '/api/plugin/v1/catalog/policy';
	private const CONNECTION_VERIFY_API_PATH = '/api/plugin/v1/connection/verify';
	private const ORDER_LINK_API_PATH = '/api/plugin/v1/order-link';
	private const PLATFORM_LINK_API_PATH = '/api/plugin/v1/platform-link';
	private const CONNECTION_STATUS_OPTION = 'polisis_action_connection_status';
	// Keep the existing option name so upgrades preserve connected preview stores.
	private const PREVIEW_MODE_OPTION = 'polisis_action_demo_preview_mode';
	private const EVENTS_API_PATH = '/api/plugin/v1/events/batch';
	private const KNOWLEDGE_TARGETS_API_PATH = '/api/plugin/v1/knowledge/targets';
	private const ACTIONS_API_PATH = '/api/plugin/v1/actions/next';
	private const ACTION_PREVIEW_API_PATH = '/api/plugin/v1/actions/preview';
	private array $pending_product_pushes = array();

	public static function init(): void {
		$plugin = new self();
		$plugin->migrate_legacy_settings();
		add_action( 'admin_menu', array( $plugin, 'add_settings_page' ) );
		add_action( 'admin_init', array( $plugin, 'register_settings' ) );
		add_action( 'admin_print_styles', array( $plugin, 'remove_unrelated_admin_notices' ), PHP_INT_MAX );
		add_action( 'in_admin_header', array( $plugin, 'remove_unrelated_admin_notices' ), PHP_INT_MAX );
		add_action( 'admin_head', array( $plugin, 'suppress_unrelated_admin_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $plugin, 'enqueue_admin_purchase_activation' ) );
		add_action( 'wp_ajax_polisis_action_purchase_activation_status', array( $plugin, 'purchase_activation_status' ) );
		add_action( 'admin_post_polisis_action_start_connection', array( $plugin, 'start_connection' ) );
		add_action( 'admin_post_polisis_action_start_purchase', array( $plugin, 'start_purchase' ) );
		add_action( 'admin_post_polisis_action_start_platform_login', array( $plugin, 'start_platform_login' ) );
		add_action( 'admin_post_polisis_action_start_registration', array( $plugin, 'start_registration' ) );
		add_action( 'admin_post_polisis_action_connection_callback', array( $plugin, 'complete_connection' ) );
		add_action( 'admin_post_polisis_action_disconnect', array( $plugin, 'disconnect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $plugin, 'add_plugin_settings_link' ) );
		// Consent is resolved through one source, also shown in the settings UI.
		add_action( 'wp_loaded', array( $plugin, 'refresh_order_consent' ), 30 );
		add_action( 'woocommerce_checkout_create_order', array( $plugin, 'capture_order_consent' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $plugin, 'capture_order_consent' ), 20 );
		add_filter( 'woocommerce_coupon_is_valid', array( $plugin, 'validate_preview_coupon' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid_for_product', array( $plugin, 'validate_preview_coupon_product' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( $plugin, 'prevent_preview_checkout' ), 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $plugin, 'prevent_preview_checkout' ), 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $plugin, 'prevent_preview_checkout' ), 1 );
		add_action( 'template_redirect', array( $plugin, 'disable_search_preview_canonical_redirect' ), 0 );
		add_filter( 'redirect_canonical', array( $plugin, 'prevent_search_preview_canonical' ), PHP_INT_MAX, 2 );
		add_action( 'rest_api_init', array( $plugin, 'register_rest_routes' ) );
		add_action( 'template_redirect', array( $plugin, 'route_action_preview' ), 1 );
		// The redirected preview request needs a real Woo cart before its template
		// is rendered. This context is deliberately short-lived and is removed on
		// the shopper's next normal storefront request.
		add_action( 'template_redirect', array( $plugin, 'prepare_action_preview_context' ), 2 );
		add_action( 'wp_enqueue_scripts', array( $plugin, 'enqueue_tracker' ) );
		add_action( 'woocommerce_add_to_cart', array( $plugin, 'track_add_to_cart' ), 20, 6 );
		add_action( 'woocommerce_cart_item_removed', array( $plugin, 'track_remove_from_cart' ), 20, 2 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $plugin, 'track_cart_quantity_change' ), 20, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( $plugin, 'track_order_created' ), 20, 3 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $plugin, 'track_add_to_cart_failure' ), 100, 6 );
		add_action( 'woocommerce_applied_coupon', array( $plugin, 'track_coupon_applied' ), 20 );
		add_action( 'woocommerce_coupon_error', array( $plugin, 'track_coupon_rejected' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $plugin, 'remove_expired_personal_offers' ), 5 );
		add_action( 'woocommerce_payment_complete', array( $plugin, 'track_purchase' ), 20 );
		// A completed order consumes the offer. Never leave its coupon/countdown
		// attached to the shopper's next cart or browser session.
		add_action( 'woocommerce_thankyou', array( $plugin, 'clear_personal_offer_after_purchase' ), 5 );
		add_action( 'woocommerce_payment_complete', array( $plugin, 'clear_personal_offer_after_purchase' ), 30 );
		add_action( 'woocommerce_order_status_changed', array( $plugin, 'track_order_status_change' ), 20, 4 );
		add_action( 'woocommerce_product_object_updated_props', array( $plugin, 'push_product_update' ), 20, 2 );
		add_filter( 'woocommerce_checkout_redirect_empty_cart', array( $plugin, 'allow_empty_checkout_preview' ) );
		add_action( 'shutdown', array( $plugin, 'flush_product_pushes' ), 1 );
	}

	/**
	 * Resolve the administrator-facing language only. This must never be used
	 * for storefront actions or action previews, which use catalog language.
	 */
	private function plugin_ui_locale(): string {
		// Follow the language in which the current administrator actually sees
		// WordPress and this plugin. This may intentionally differ from WPLANG.
		$locale = function_exists( 'get_user_locale' )
			? (string) get_user_locale()
			: ( function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale() );
		return 1 === preg_match( '/^el(?:[_-]|$)/i', $locale ) ? 'el' : 'en';
	}

	/**
	 * The administration UI intentionally supports Greek and English directly.
	 * Other WordPress locales receive the English copy rather than a partial
	 * translation. Storefront copy remains controlled by the catalog language.
	 */
	private function ui_text( string $english, string $greek ): string {
		return 'el' === $this->plugin_ui_locale() ? $greek : $english;
	}

	/**
	 * Copy, never move, the settings from the WebAct plugin on first Action
	 * activation. Keeping the legacy option makes a WebAct rollback possible;
	 * an existing Action configuration is always treated as authoritative.
	 */
	private function migrate_legacy_settings(): void {
		if ( false !== get_option( self::OPTION_KEY, false ) ) return;
		$legacy = get_option( self::LEGACY_OPTION_KEY, false );
		if ( ! is_array( $legacy ) ) return;
		// Copy legacy credentials without contacting the remote service. A first
		// activation must be silent; verification happens only after the admin
		// explicitly saves or connects the plugin.
		$settings = $this->sanitize_settings( $legacy, false );
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) return;
		update_option( self::OPTION_KEY, $settings, false );
	}

	/**
	 * Return one scalar query value. Callers must still validate the value for
	 * their specific route or action; this helper only normalizes PHP input.
	 */
	private function untrusted_query_value( string $key ): string {
		$value = $_GET[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed below; callers validate route authorization or use only display logic.
		return is_scalar( $value ) ? (string) wp_unslash( $value ) : '';
	}

	/**
	 * Return one scalar cookie value. Cookie values are untrusted and are always
	 * validated by the consuming method before they influence any behaviour.
	 */
	private function untrusted_cookie_value( string $key ): string {
		$value = $_COOKIE[ $key ] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed below; consumers sanitize or strictly validate their expected cookie format.
		return is_scalar( $value ) ? (string) wp_unslash( $value ) : '';
	}

	/**
	 * Return only a supported action-preview identifier from the request.
	 *
	 * Reading a preview identifier never grants preview access. Every caller
	 * that changes routing, storefront context or rendered output must also use
	 * has_valid_action_preview_request() before acting on this value.
	 */
	private function requested_action_preview_id(): string {
		$id = strtoupper( sanitize_key( $this->untrusted_query_value( 'action_preview' ) ) );
		return preg_match( '/^A(?:[1-9]|1[0-9]|20)$/', $id ) ? $id : '';
	}

	public function allow_empty_checkout_preview( bool $redirect ): bool {
		$preview_id = $this->requested_action_preview_id();
		return $preview_id && $this->has_valid_action_preview_request( $preview_id ) ? false : $redirect;
	}

	/**
	 * WordPress canonically redirects a search with one exact product match to
	 * that product's permalink. A17 deliberately previews the search-results
	 * renderer, so that redirect would otherwise bypass its only valid host.
	 * Remove that template redirect before WordPress runs it; filtering its
	 * result is too late for some themes and redirect extensions.
	 */
	public function disable_search_preview_canonical_redirect(): void {
		$preview_id = $this->requested_action_preview_id();
		if ( 'A17' === $preview_id && $this->has_valid_action_preview_request( $preview_id ) && '' !== $this->untrusted_query_value( 's' ) ) {
			remove_action( 'template_redirect', 'wc_product_canonical_redirect', 5 );
			remove_action( 'template_redirect', 'redirect_canonical' );
			remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		}
	}

	/**
	 * Keep the actual A17 request on its results page. This filter runs before
	 * WordPress sends (and terminates after) a canonical redirect.
	 */
	public function prevent_search_preview_canonical( $redirect_url, $requested_url ) {
		$preview_id = $this->requested_action_preview_id();
		if ( 'A17' === $preview_id && $this->has_valid_action_preview_request( $preview_id ) ) return false;
		return $redirect_url;
	}

	/**
	 * Action previews are an administrator-only diagnostic facility. The URL
	 * contains a per-action nonce because it can create temporary cart context
	 * and a short-lived preview token on the storefront.
	 */
	private function has_valid_action_preview_request( string $preview_id ): bool {
		if ( $this->has_valid_preview_access( $preview_id ) || $this->has_valid_preview_ticket( $preview_id ) ) return true;
		if ( ! current_user_can( 'manage_woocommerce' ) ) return false;
		$nonce = sanitize_text_field( $this->untrusted_query_value( 'action_preview_refresh' ) );
		return '' !== $nonce && (bool) wp_verify_nonce( $nonce, 'polisis-action-preview-' . $preview_id );
	}

	/**
	 * Application previews use a short-lived ticket issued after the Polisis
	 * platform signs a server-to-server request. Exchanging it creates an
	 * HttpOnly, same-origin access cookie before the browser reaches the actual
	 * preview target; neither the ticket nor a WordPress nonce survives there.
	 */
	private function preview_ticket_transient_key( string $ticket ): string {
		return 'polisis_action_preview_ticket_' . hash_hmac( 'sha256', $ticket, wp_salt( 'auth' ) );
	}

	private function preview_access_transient_key( string $token ): string {
		return 'polisis_action_preview_access_' . hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * A platform request identifier is single-use. Hash it before using it as a
	 * transient key so neither credentials nor a captured identifier appear in
	 * the options table.
	 */
	private function platform_request_replay_transient_key( string $client_id, string $purpose, string $request_id ): string {
		return 'polisis_action_platform_request_' . hash_hmac( 'sha256', $client_id . '.' . $purpose . '.' . $request_id, wp_salt( 'auth' ) );
	}

	private function preview_ticket_from_request(): string {
		return preg_replace( '/[^A-Za-z0-9]/', '', $this->untrusted_query_value( 'action_preview_ticket' ) );
	}

	private function has_valid_preview_ticket( string $preview_id ): bool {
		$ticket = $this->preview_ticket_from_request();
		if ( strlen( $ticket ) < 32 ) return false;
		$ticket_preview_id = get_transient( $this->preview_ticket_transient_key( $ticket ) );
		return is_string( $ticket_preview_id ) && hash_equals( $preview_id, $ticket_preview_id );
	}

	private function has_valid_preview_access( string $preview_id ): bool {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', $this->untrusted_cookie_value( 'polisis_action_preview_access' ) );
		if ( strlen( $token ) < 32 ) return false;
		$access_preview_id = get_transient( $this->preview_access_transient_key( $token ) );
		return is_string( $access_preview_id ) && hash_equals( $preview_id, $access_preview_id );
	}

	private function exchange_preview_ticket( string $preview_id ): void {
		$ticket = $this->preview_ticket_from_request();
		if ( ! $ticket || ! $this->has_valid_preview_ticket( $preview_id ) ) return;
		delete_transient( $this->preview_ticket_transient_key( $ticket ) );
		$token = wp_generate_password( 48, false, false );
		set_transient( $this->preview_access_transient_key( $token ), $preview_id, HOUR_IN_SECONDS );
		setcookie( 'polisis_action_preview_access', $token, array( 'expires' => time() + HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		$_COOKIE['polisis_action_preview_access'] = $token;
	}

	private function clear_preview_access(): void {
		$raw_token = $this->untrusted_cookie_value( 'polisis_action_preview_access' );
		$token = preg_replace( '/[^A-Za-z0-9]/', '', $raw_token );
		if ( $token ) delete_transient( $this->preview_access_transient_key( $token ) );
		if ( '' !== $raw_token ) {
			setcookie( 'polisis_action_preview_access', '', array( 'expires' => time() - HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			unset( $_COOKIE['polisis_action_preview_access'] );
		}
	}

	/**
	 * Resolve preview destinations inside the connected WooCommerce store.
	 * Cart and checkout slugs are configurable and some IIS installations use
	 * plain `?page_id=` permalinks, so the application must not guess paths.
	 */
	public function route_action_preview(): void {
		if ( '' === $this->untrusted_query_value( 'polisis_action_preview' ) || '' === $this->untrusted_query_value( 'action_preview' ) ) return;
		$preview_id = $this->requested_action_preview_id();
		if ( ! $preview_id ) return;
		if ( ! $this->has_valid_action_preview_request( $preview_id ) ) {
			status_header( 403 );
			nocache_headers();
			wp_die( esc_html__( 'You do not have permission to view this action preview.', 'polisis-action' ), '', array( 'response' => 403 ) );
		}
		$this->exchange_preview_ticket( $preview_id );

		$cart_actions = array( 'A3', 'A4', 'A7', 'A8', 'A11', 'A12', 'A18' );
		if ( in_array( $preview_id, $cart_actions, true ) && function_exists( 'wc_get_cart_url' ) ) {
			$target = wc_get_cart_url();
		} elseif ( 'A9' === $preview_id && function_exists( 'wc_get_checkout_url' ) ) {
			$target = wc_get_checkout_url();
		} elseif ( in_array( $preview_id, array( 'A1', 'A2', 'A5', 'A6', 'A10', 'A14', 'A19', 'A20' ), true ) ) {
			$target = $this->preview_product_url();
		} elseif ( 'A13' === $preview_id ) {
			$target = $this->preview_category_url();
		} elseif ( 'A15' === $preview_id ) {
			// Let WordPress render its own 404 template. A homepage substitute hides
			// the exact context in which this recovery action is normally shown.
			$target = home_url( '/polisis-action-preview-not-found/' );
		} else {
			$target = home_url( '/' );
			if ( 'A16' === $preview_id ) {
				$target = add_query_arg( 'post_type', 'product', $target );
			} elseif ( 'A17' === $preview_id ) {
				// Some stores canonicalize an exact product search directly to its
				// product page. Use their real Woo catalog grid in a search-preview
				// context so the ranking is always visible and testable.
				$target = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : $target;
				$target = add_query_arg( 'polisis_action_search_preview', '1', $target );
			}
		}

		$refresh = sanitize_text_field( $this->untrusted_query_value( 'action_preview_refresh' ) );
		if ( '' === $refresh ) $refresh = (string) time();
		$target = add_query_arg(
			array(
				'action_preview'         => $preview_id,
				'action_preview_refresh' => $refresh,
			),
			$target
		);
		nocache_headers();
		wp_safe_redirect( $target, 302, 'Polisis Action Preview' );
		exit;
	}

	/** Creates the temporary, real storefront context required by previews. */
	public function prepare_action_preview_context(): void {
		$preview_id = $this->requested_action_preview_id();
		$is_preview = '' !== $preview_id;
		if ( ! $is_preview ) {
			$this->clear_preview_access();
			$this->remove_preview_cart_items();
			return;
		}
		if ( ! $this->has_valid_action_preview_request( $preview_id ) ) {
			$this->remove_preview_cart_items();
			return;
		}

		$this->issue_preview_token();
		if ( ! in_array( $preview_id, array( 'A3', 'A4', 'A7', 'A9', 'A11', 'A12', 'A18' ), true ) ) return;
		if ( ! function_exists( 'WC' ) ) return;
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) wc_load_cart();
		if ( ! WC()->cart ) return;
		$this->remove_preview_cart_items();
		$product = $this->preview_cart_product();
		if ( ! $product ) return;
		// A preview line is clearly marked in Woo session data. It is never an
		// order item and is automatically removed when the preview is left.
		WC()->cart->add_to_cart( $product->get_id(), 1, 0, array(), array( 'polisis_action_preview_item' => true ) );
		WC()->cart->calculate_totals();
	}

	private function remove_preview_cart_items(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) return;
		$changed = false;
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( empty( $item['polisis_action_preview_item'] ) ) continue;
			WC()->cart->remove_cart_item( $key );
			$changed = true;
		}
		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_meta( '_polisis_action_preview', true ) ) continue;
			WC()->cart->remove_coupon( $code );
			$changed = true;
		}
		if ( $changed ) WC()->cart->calculate_totals();
	}

	private function preview_cart_product(): ?WC_Product {
		if ( ! function_exists( 'wc_get_products' ) ) return null;
		$products = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' ) );
		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product && $product->is_visible() && $product->is_purchasable() && ! $product->is_type( 'variable' ) ) return $product;
		}
		return null;
	}

	private function preview_category_url(): string {
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 20 ) );
		if ( is_wp_error( $categories ) || ! $categories ) return home_url( '/' );
		foreach ( $categories as $category ) {
			$url = get_term_link( $category );
			if ( ! is_wp_error( $url ) ) return $url;
		}
		return home_url( '/' );
	}

	/** Resolves a real single-product page for product-context previews. */
	private function preview_product_url(): string {
		$product = $this->preview_cart_product();
		return $product ? get_permalink( $product->get_id() ) : home_url( '/' );
	}

	private function issue_preview_token(): void {
		$token = preg_replace( '/[^A-Za-z0-9_-]/', '', $this->untrusted_cookie_value( 'polisis_action_preview_token' ) );
		if ( strlen( $token ) < 24 ) {
			$token = wp_generate_password( 32, false, false );
			setcookie( 'polisis_action_preview_token', $token, array( 'expires' => time() + HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			$_COOKIE['polisis_action_preview_token'] = $token;
		}
		set_transient( 'polisis_action_preview_token_' . hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ), array( 'action_id' => $this->requested_action_preview_id() ), HOUR_IN_SECONDS );
	}

	/**
	 * Find a real query which leaves enough results on the current shop for A17
	 * to reorder. A full product name usually returns one result, which made the
	 * preview appear broken despite the ranking code working correctly.
	 */
	private function preview_search_term(): string {
		if ( ! function_exists( 'wc_get_products' ) ) return '';
		$products = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'instock',
				'limit'        => 20,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'return'       => 'objects',
			)
		);
		$terms = array();
		foreach ( $products as $product ) {
			if ( ! $product instanceof WC_Product || ! $product->is_visible() ) continue;
			foreach ( preg_split( '/[^\p{L}\p{N}]+/u', wp_strip_all_tags( $product->get_name() ) ) as $term ) {
				$term = sanitize_text_field( $term );
				if ( mb_strlen( $term ) >= 3 ) $terms[ mb_strtolower( $term ) ] = $term;
			}
		}
		foreach ( $terms as $term ) {
			$matches = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'search' => $term, 'limit' => 3, 'return' => 'ids' ) );
			if ( count( $matches ) >= 3 ) return $term;
		}
		// There may genuinely be fewer than three searchable products. Retain a
		// useful native search page rather than inventing a cross-store term.
		foreach ( $terms as $term ) return $term;
		return '';
	}

	public function register_rest_routes(): void {
		register_rest_route(
			'polisis-action/v1',
			'/connection-test',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_connection_test' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
		register_rest_route( 'polisis-action/v1', '/knowledge-facts', array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'handle_knowledge_facts' ), 'permission_callback' => array( $this, 'permission_callback_platform_request' ) ) );
		register_rest_route(
			'polisis-action/v1',
			'/events',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_browser_events' ),
				'permission_callback' => array( $this, 'permission_callback_rest_nonce' ),
			)
		);
		register_rest_route( 'polisis-action/v1', '/actions', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'handle_customer_actions' ), 'permission_callback' => array( $this, 'permission_callback_rest_nonce' ) ) );
		register_rest_route( 'polisis-action/v1', '/personalized-related-products', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'handle_personalized_related_products' ), 'permission_callback' => array( $this, 'permission_callback_rest_nonce' ) ) );
		register_rest_route( 'polisis-action/v1', '/apply-personal-offer', array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'handle_apply_personal_offer' ), 'permission_callback' => array( $this, 'permission_callback_rest_nonce' ) ) );
		register_rest_route(
			'polisis-action/v1',
			'/catalog-sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_remote_catalog_sync' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
		register_rest_route(
			'polisis-action/v1',
			'/catalog-preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_remote_catalog_preview' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
		register_rest_route(
			'polisis-action/v1',
			'/catalog-categories',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_remote_catalog_categories' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
		register_rest_route(
			'polisis-action/v1',
			'/action-preview-url',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_platform_action_preview_url' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
		register_rest_route(
			'polisis-action/v1',
			'/catalog-product/(?P<product_id>\\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_remote_product_sync' ),
				'permission_callback' => array( $this, 'permission_callback_platform_request' ),
			)
		);
	}

	/**
	 * Authenticates requests made by the Polisis platform before a REST handler
	 * runs. Handlers rely on this check and must not validate the legacy
	 * timestamp-only signature or consume the request identifier again.
	 * A WordPress user nonce is not suitable here: these are signed,
	 * server-to-server calls and have no logged-in WordPress user.
	 */
	public function permission_callback_platform_request( WP_REST_Request $request ) {
		$route = (string) $request->get_route();
		$purpose_by_route = array(
			'/polisis-action/v1/connection-test'     => 'connection-test',
			'/polisis-action/v1/knowledge-facts'     => 'knowledge-facts',
			'/polisis-action/v1/catalog-sync'        => 'catalog-sync',
			'/polisis-action/v1/catalog-preview'     => 'catalog-preview',
			'/polisis-action/v1/catalog-categories'  => 'catalog-categories',
			'/polisis-action/v1/action-preview-url'  => 'action-preview-url',
		);
		$purpose = $purpose_by_route[ $route ] ?? '';
		if ( ! $purpose && preg_match( '#^/polisis-action/v1/catalog-product/(\\d+)$#', $route, $matches ) ) {
			$purpose = 'catalog-product.' . absint( $matches[1] );
		}
		if ( ! $purpose || ! $this->has_valid_platform_signature( $request, $purpose ) ) {
			return new WP_Error( 'polisis_action_rest_forbidden', 'Invalid Polisis platform request.', array( 'status' => 401 ) );
		}
		return true;
	}

	/** Issues one short-lived preview URL after platform-signature validation. */
	public function handle_platform_action_preview_url( WP_REST_Request $request ): WP_REST_Response {
		$input = $request->get_json_params();
		$preview_id = strtoupper( sanitize_key( (string) ( is_array( $input ) ? ( $input['action_id'] ?? '' ) : '' ) ) );
		if ( ! preg_match( '/^A(?:[1-9]|1[0-9]|20)$/', $preview_id ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Η ενέργεια προεπισκόπησης δεν είναι έγκυρη.' ), 400 );
		}
		$ticket = wp_generate_password( 48, false, false );
		set_transient( $this->preview_ticket_transient_key( $ticket ), $preview_id, 5 * MINUTE_IN_SECONDS );
		$preview_url = add_query_arg(
			array(
				'polisis_action_preview' => '1',
				'action_preview'         => $preview_id,
				'action_preview_ticket'  => $ticket,
			),
			home_url( '/' )
		);
		return new WP_REST_Response( array( 'ok' => true, 'preview_url' => $preview_url, 'expires_in' => 5 * MINUTE_IN_SECONDS ), 200 );
	}

	private function has_valid_platform_signature( WP_REST_Request $request, string $purpose ): bool {
		$settings = $this->settings();
		$client_id = (string) $request->get_header( 'x-polisis-client-id' );
		$timestamp = (string) $request->get_header( 'x-polisis-timestamp' );
		$signature = (string) $request->get_header( 'x-polisis-signature' );
		$request_id = (string) $request->get_header( 'x-polisis-request-id' );
		if ( empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) || $client_id !== $settings['client_id'] || ! ctype_digit( $timestamp ) || abs( time() - (int) $timestamp ) > 5 * MINUTE_IN_SECONDS || ! preg_match( '/^[A-Za-z0-9_-]{16,80}$/', $request_id ) ) return false;

		$body_hash = hash( 'sha256', (string) $request->get_body() );
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $purpose . '.' . $request_id . '.' . $body_hash, $settings['client_secret'] );
		if ( ! hash_equals( $expected, $signature ) ) return false;

		// add_option() is atomic in the database. Unlike a get/set transient
		// sequence, two concurrent copies of the same signed request cannot both
		// pass this check. WordPress removes the pair through its normal expired
		// transient cleanup after the signature window closes.
		$transient_key = $this->platform_request_replay_transient_key( $client_id, $purpose, $request_id );
		if ( ! add_option( '_transient_' . $transient_key, '1', '', false ) ) return false;
		add_option( '_transient_timeout_' . $transient_key, (string) ( time() + 5 * MINUTE_IN_SECONDS ), '', false );
		return true;
	}

	/**
	 * Frontend REST requests are public by design, but must carry a WordPress
	 * REST nonce. This protects the endpoints from cross-site request forgery
	 * while still supporting logged-out storefront visitors.
	 */
	public function permission_callback_rest_nonce( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'x-wp-nonce' );
		if ( ! $nonce ) {
			$input = $request->get_json_params();
			if ( is_array( $input ) ) $nonce = (string) ( $input['nonce'] ?? '' );
		}
		if ( $nonce && wp_verify_nonce( $nonce, 'wp_rest' ) ) return true;
		return new WP_Error( 'rest_forbidden', 'Invalid REST nonce.', array( 'status' => rest_authorization_required_code() ) );
	}

	public function handle_connection_test( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'                => true,
				'site_url'          => home_url(),
				'site_name'         => get_bloginfo( 'name' ),
				'plugin_version'    => self::VERSION,
				'woocommerce_active' => class_exists( 'WooCommerce' ),
			),
			200
		);
	}

	public function handle_knowledge_facts( WP_REST_Request $request ): WP_REST_Response {
		$zones = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zones() : array();
		if ( class_exists( 'WC_Shipping_Zones' ) ) $zones[] = array( 'zone_name' => __( 'Τοποθεσίες που δεν καλύπτονται από άλλες ζώνες', 'polisis-action' ), 'shipping_methods' => WC_Shipping_Zones::get_zone( 0 )->get_shipping_methods( true ) );
		$shipping_zones = array();
		foreach ( $zones as $zone ) { $methods = array(); foreach ( $zone['shipping_methods'] ?? array() as $method ) { if ( 'yes' !== $method->enabled ) continue; $item = array( 'id' => $method->id, 'title' => $method->get_title(), 'instance_id' => (int) $method->instance_id ); if ( 'free_shipping' === $method->id ) $item['free_shipping'] = array( 'requires' => $method->get_instance_option( 'requires' ), 'minimum_amount' => $method->get_instance_option( 'min_amount' ), 'ignore_discounts' => 'yes' === $method->get_instance_option( 'ignore_discounts' ) ); $methods[] = $item; } $shipping_zones[] = array( 'name' => $zone['zone_name'] ?? '', 'methods' => $methods ); }
		$gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) if ( 'yes' === $gateway->enabled ) $gateways[] = array( 'id' => $gateway->id, 'title' => $gateway->get_title() );
		$price_format = array(
			'currency'            => get_woocommerce_currency(),
			'currency_symbol'     => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			'currency_position'   => get_option( 'woocommerce_currency_pos', 'left' ),
			'thousand_separator'  => wc_get_price_thousand_separator(),
			'decimal_separator'   => wc_get_price_decimal_separator(),
			'number_of_decimals'  => absint( wc_get_price_decimals() ),
		);
		$configured_timezone = trim( (string) get_option( 'timezone_string', '' ) );
		$offset_minutes = (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 );
		$offset_sign = $offset_minutes < 0 ? '-' : '+';
		$absolute_offset_minutes = abs( $offset_minutes );
		$offset_timezone = sprintf( '%s%02d:%02d', $offset_sign, (int) floor( $absolute_offset_minutes / 60 ), $absolute_offset_minutes % 60 );
		$site_timezone = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : ( $configured_timezone ?: $offset_timezone );
		try {
			$site_datetime = new DateTimeImmutable( 'now', new DateTimeZone( $site_timezone ) );
		} catch ( Exception $error ) {
			$site_timezone = 'UTC';
			$site_datetime = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		}
		$site_time = array(
			'timezone'        => $site_timezone,
			'utc_offset'      => $site_datetime->format( 'P' ),
			'local_time'      => $site_datetime->format( DATE_ATOM ),
			'timezone_source' => '' !== $configured_timezone ? 'named' : 'offset',
		);
		$primary_font = get_theme_mod( 'primary_font', array() );
		$font_family = is_array( $primary_font ) ? (string) ( $primary_font['family'] ?? $primary_font['font-family'] ?? $primary_font['font_family'] ?? '' ) : '';
		if ( '' === $font_family ) {
			$theme_stylesheet = get_stylesheet_directory() . '/style.css';
			$theme_css = is_readable( $theme_stylesheet ) ? (string) file_get_contents( $theme_stylesheet ) : '';
			if ( preg_match( '/--[a-z0-9-]*primary-font\s*:\s*([^;}]+)/i', $theme_css, $match ) ) $font_family = trim( $match[1] );
		}
		$design = array(
			'theme_name'  => wp_get_theme()->get( 'Name' ),
			'font_family' => $font_family,
			'product_images' => $this->product_image_preferences(),
			'colors'       => array_filter( array(
				'primary'    => (string) get_theme_mod( 'primary_color', '' ),
				'background' => (string) get_theme_mod( 'site_bg_color', '' ),
				'text'       => (string) get_theme_mod( 'body_font_color', '' ),
				'heading'    => (string) get_theme_mod( 'heading_color', '' ),
				'button'     => (string) get_theme_mod( 'btn_bg_color_initial', '' ),
			) ),
		);
		return new WP_REST_Response( array( 'ok' => true, 'facts' => array( 'source' => 'WOOCOMMERCE', 'generated_at' => gmdate( DATE_ATOM ), 'shipping_zones' => $shipping_zones, 'payment_gateways' => $gateways, 'price_format' => $price_format, 'site_time' => $site_time, 'design' => $design ) ), 200 );
	}

	/**
	 * The WooCommerce catalog crop is also the visual contract for Action's
	 * product showcases. Reading the setting locally keeps the live renderer in
	 * sync even before the next knowledge-facts refresh reaches the platform.
	 */
	private function product_image_preferences(): array {
		$cropping = (string) get_option( 'woocommerce_thumbnail_cropping', '1:1' );
		$ratio_width = 1;
		$ratio_height = 1;
		if ( 'custom' === $cropping ) {
			$ratio_width = max( 1, absint( get_option( 'woocommerce_thumbnail_cropping_custom_width', 4 ) ) );
			$ratio_height = max( 1, absint( get_option( 'woocommerce_thumbnail_cropping_custom_height', 3 ) ) );
		} elseif ( preg_match( '/^(\d+):(\d+)$/', $cropping, $match ) ) {
			$ratio_width = max( 1, absint( $match[1] ) );
			$ratio_height = max( 1, absint( $match[2] ) );
		}

		return array(
			'thumbnail_width' => max( 1, absint( get_option( 'woocommerce_thumbnail_image_width', 300 ) ) ),
			'cropping'        => in_array( $cropping, array( '1:1', 'custom', 'uncropped' ), true ) ? $cropping : '1:1',
			'ratio_width'     => $ratio_width,
			'ratio_height'    => $ratio_height,
			'fit'             => 'uncropped' === $cropping ? 'contain' : 'cover',
		);
	}

	private function product_image_showcase_style(): string {
		$images = $this->product_image_preferences();
		$ratio = 'uncropped' === $images['cropping'] ? 'auto' : $images['ratio_width'] . ' / ' . $images['ratio_height'];
		$fit = $images['fit'];
		return '.polisis-action-recommendations,.polisis-action-preview-showcase,.polisis-action-not-found-recovery{--polisis-action-product-image-ratio:' . esc_attr( $ratio ) . ';--polisis-action-product-image-fit:' . esc_attr( $fit ) . ';}.polisis-action-recommendations__item img,.polisis-action-not-found-recovery__products img,.polisis-action-preview-showcase__item img{aspect-ratio:var(--polisis-action-product-image-ratio)!important;object-fit:var(--polisis-action-product-image-fit)!important;}.polisis-action-cart-complementary .polisis-action-recommendations__item img,.polisis-action-cart-bundle .polisis-action-recommendations__item img,.polisis-action-premium-alternative .polisis-action-recommendations__item img,.polisis-action-budget-alternative .polisis-action-recommendations__item img{height:auto!important;aspect-ratio:var(--polisis-action-product-image-ratio)!important;object-fit:var(--polisis-action-product-image-fit)!important;}';
	}

	public function handle_remote_catalog_sync( WP_REST_Request $request ): WP_REST_Response {
		$input = $request->get_json_params();
		$selection = is_array( $input['catalog_selection'] ?? null ) ? $input['catalog_selection'] : array();
		$result = $this->sync_catalog( $selection );
		return new WP_REST_Response(
			array(
				'ok'     => (bool) $result['success'],
				'result' => $result,
				'error'  => $result['success'] ? null : $result['message'],
			),
			$result['success'] ? 200 : 400
		);
	}

	/** Returns the exact WooCommerce and subscription counts for a proposed scope. */
	public function handle_remote_catalog_preview( WP_REST_Request $request ): WP_REST_Response {
		$settings = $this->settings();
		if ( ! class_exists( 'WooCommerce' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Το WooCommerce δεν είναι ενεργό.' ), 400 );
		$selection = $request->get_json_params();
		$scope = array(
			'catalog_sync_mode' => ( $selection['catalog_selection']['mode'] ?? '' ) === 'partial' ? 'partial' : 'full',
			'catalog_sync_category_ids' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $selection['catalog_selection']['category_ids'] ?? array() ) ) ) ) ),
			// Default to the safe catalogue: only published and in-stock products.
			'catalog_sync_in_stock_only' => false !== ( $selection['catalog_selection']['in_stock_only'] ?? true ),
			'catalog_sync_distribute_slots' => true === ( $selection['catalog_selection']['distribute_slots'] ?? false ),
		);
		if ( 'partial' === $scope['catalog_sync_mode'] && empty( $scope['catalog_sync_category_ids'] ) ) return new WP_REST_Response( array( 'ok' => true, 'preview' => array( 'available' => 0, 'selected' => 0, 'maxProducts' => null, 'catalogProductsUsed' => null, 'availableNewSlots' => null, 'message' => 'Επιλέξτε τουλάχιστον μία κατηγορία.' ) ), 200 );
		$candidate_ids = $this->catalog_product_ids( $scope, null );
		$policy = $this->catalog_policy( $settings, $candidate_ids );
		if ( false === $policy ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Δεν ήταν δυνατή η ανάκτηση του ορίου καταλόγου από το Polisis.' ), 502 );
		return new WP_REST_Response( array( 'ok' => true, 'preview' => array( 'available' => count( $candidate_ids ), 'selected' => count( $policy['allowed_product_ids'] ), 'maxProducts' => $policy['max_products'], 'catalogProductsUsed' => $policy['catalog_products_used'], 'availableNewSlots' => $policy['available_new_slots'], 'message' => null ) ), 200 );
	}

	/** Reads WooCommerce category metadata without importing any products. */
	public function handle_remote_catalog_categories( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'WooCommerce' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Το WooCommerce δεν είναι ενεργό.' ), 400 );
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
		if ( is_wp_error( $terms ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Δεν ήταν δυνατή η ανάκτηση των κατηγοριών.' ), 502 );
		$categories = array_map( static fn( $term ) => array( 'id' => (int) $term->term_id, 'name' => (string) $term->name, 'parentId' => (int) $term->parent, 'productCount' => (int) $term->count ), $terms );
		return new WP_REST_Response( array( 'ok' => true, 'categories' => $categories ), 200 );
	}

	public function handle_remote_product_sync( WP_REST_Request $request ): WP_REST_Response {
		$product_id = absint( $request['product_id'] );
		if ( $product_id < 1 ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Η αίτηση συγχρονισμού προϊόντος δεν είναι έγκυρη.' ), 400 );

		$result = $this->sync_single_product( $product_id );
		return new WP_REST_Response(
			array( 'ok' => (bool) $result['success'], 'result' => $result, 'error' => $result['success'] ? null : $result['message'] ),
			$result['success'] ? 200 : 400
		);
	}

	public function add_settings_page(): void {
		add_submenu_page(
			'woocommerce',
			'Polisis Action',
			'Polisis Action',
			'manage_woocommerce',
			'polisis-action',
			array( $this, 'render_settings_page' )
		);
	}

	/** Adds a direct shortcut from the WordPress Plugins list. */
	public function add_plugin_settings_link( array $links ): array {
		$url = admin_url( 'admin.php?page=polisis-action' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html( $this->ui_text( 'Settings', 'Ρυθμίσεις' ) ) . '</a>' );
		return $links;
	}

	/** Watches a Preview Mode checkout from the originating plugin screen only. */
	public function enqueue_admin_purchase_activation( string $hook_suffix ): void {
		if ( 'woocommerce_page_polisis-action' !== $hook_suffix ) return;
		wp_enqueue_style(
			'polisis-action-admin',
			plugins_url( 'assets/admin.css', __FILE__ ),
			array(),
			self::VERSION
		);
		if ( ! get_option( self::PREVIEW_MODE_OPTION, false ) ) return;
		wp_enqueue_script(
			'polisis-action-admin-purchase-activation',
			plugins_url( 'assets/admin-purchase-activation.js', __FILE__ ),
			array(),
			self::VERSION,
			true
		);
		wp_localize_script( 'polisis-action-admin-purchase-activation', 'polisisActionPurchaseActivation', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'polisis_action_purchase_activation_status' ),
			'redirectUrl' => admin_url( 'admin.php?page=polisis-action' ),
			'pollIntervalMs' => 5000,
			'pollWindowMs' => 10 * MINUTE_IN_SECONDS * 1000,
			'focusWindowMs' => 30 * MINUTE_IN_SECONDS * 1000,
			'i18n' => array(
				'activated' => $this->ui_text( 'Your subscription was activated successfully. Opening connection settings…', 'Η συνδρομή ενεργοποιήθηκε επιτυχώς. Μετάβαση στις ρυθμίσεις σύνδεσης…' ),
				'waiting'   => $this->ui_text( 'Waiting for payment confirmation from Polisis Action…', 'Αναμονή επιβεβαίωσης πληρωμής από το Polisis Action…' ),
			),
		) );
	}

	/**
	 * Print screen-specific CSS through WordPress' style API. The admin
	 * templates use this for small dynamic screens while the shared rules live
	 * in assets/admin.css and are loaded only on the plugin screen.
	 */
	private function print_admin_inline_style( string $css ): void {
		$handle = 'polisis-action-admin-inline-' . substr( md5( $css ), 0, 12 );
		wp_register_style( $handle, false, array(), self::VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, trim( $css ) );
		wp_print_styles( $handle );
	}

	/**
	 * Re-checks the signed platform connection after an external checkout.
	 * Browser state is never trusted: only the Polisis API can promote Preview Mode to Live.
	 */
	public function purchase_activation_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ), 403 );
		}
		check_ajax_referer( 'polisis_action_purchase_activation_status', 'nonce' );
		$this->verify_platform_connection( $this->settings() );
		$connection = get_option( self::CONNECTION_STATUS_OPTION, array() );
		$connected = is_array( $connection ) && ( $connection['connected'] ?? false ) === true;
		$live = $connected && 'LIVE' === ( $connection['account_type'] ?? '' );
		if ( $live ) {
			delete_option( self::PREVIEW_MODE_OPTION );
			set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'message' => $this->ui_text( 'Your subscription was activated successfully. Your store is now live.', 'Η συνδρομή ενεργοποιήθηκε επιτυχώς. Το e-shop λειτουργεί πλέον σε Live κατάσταση.' ) ), MINUTE_IN_SECONDS );
		}
		wp_send_json_success( array(
			'live' => $live,
			'connected' => $connected,
			'redirectUrl' => $live ? admin_url( 'admin.php?page=polisis-action' ) : '',
		) );
	}

	private function is_local_installation(): bool {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return ( defined( 'WP_ENVIRONMENT_TYPE' ) && in_array( WP_ENVIRONMENT_TYPE, array( 'local', 'development' ), true ) ) || in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	private function connection_portal_url(): string {
		$default = $this->is_local_installation() ? 'http://localhost:8787/plugin/connect' : 'https://action.polisis.gr/plugin/connect';
		return esc_url_raw( apply_filters( 'polisis_action_connection_portal_url', $default ) );
	}

	private function registration_portal_url(): string {
		$default = $this->is_local_installation() ? 'http://localhost:8787/plugin/register' : 'https://action.polisis.gr/plugin/register';
		return esc_url_raw( apply_filters( 'polisis_action_registration_portal_url', $default ) );
	}

	/** Opens the package configurator directly for stores without credentials yet. */
	private function purchase_portal_url(): string {
		$default = $this->is_local_installation() ? 'http://localhost:5173/order?buy=1' : 'https://action.polisis.gr/order?buy=1';
		return esc_url_raw( apply_filters( 'polisis_action_purchase_portal_url', $default ) );
	}

	/** Creates a short-lived, one-use checkout link bound to this Preview Mode store. */
	private function purchase_checkout_url(): string {
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) return '';
		$payload = wp_json_encode( array( 'plugin_version' => self::VERSION, 'source' => 'woocommerce_admin', 'ui_locale' => $this->plugin_ui_locale() ), JSON_UNESCAPED_SLASHES );
		$response = wp_remote_post( $settings['api_base_url'] . self::ORDER_LINK_API_PATH, array(
			'timeout' => 12,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) return '';
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$url = is_array( $body ) ? esc_url_raw( (string) ( $body['checkoutUrl'] ?? '' ) ) : '';
		$parts = $url ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) return '';
		if ( 'https' === strtolower( (string) $parts['scheme'] ) ) return $url;
		return $this->is_local_installation() && 'http' === strtolower( (string) $parts['scheme'] ) && in_array( strtolower( (string) $parts['host'] ), array( 'localhost', '127.0.0.1' ), true ) ? $url : '';
	}

	/** Opens the connected account with a short-lived, one-use platform session. */
	public function start_platform_login(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( 'polisis_action_start_platform_login' );
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) {
			wp_die( esc_html( $this->ui_text( 'The connected account is not available. Please reconnect the store and try again.', 'Ο συνδεδεμένος λογαριασμός δεν είναι διαθέσιμος. Επανασυνδέστε το e-shop και δοκιμάστε ξανά.' ) ), esc_html( $this->ui_text( 'Automatic sign-in', 'Αυτόματη είσοδος' ) ), array( 'response' => 400, 'back_link' => true ) );
		}
		$payload = wp_json_encode( array( 'plugin_version' => self::VERSION, 'source' => 'woocommerce_admin', 'ui_locale' => $this->plugin_ui_locale() ), JSON_UNESCAPED_SLASHES );
		$response = wp_remote_post( $settings['api_base_url'] . self::PLATFORM_LINK_API_PATH, array(
			'timeout' => 12,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		$url = is_array( $body ) ? esc_url_raw( (string) ( $body['platformUrl'] ?? '' ) ) : '';
		$parts = $url ? wp_parse_url( $url ) : false;
		$valid_url = is_array( $parts ) && ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) && (
			'https' === strtolower( (string) $parts['scheme'] )
			|| ( $this->is_local_installation() && 'http' === strtolower( (string) $parts['scheme'] ) && in_array( strtolower( (string) $parts['host'] ), array( 'localhost', '127.0.0.1' ), true ) )
		);
		if ( $valid_url ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The URL is received from the authenticated Polisis API and its scheme/host are validated above.
			wp_redirect( $url ); exit;
		}
		$message = $this->ui_text( 'Automatic sign-in is temporarily unavailable. Please try again.', 'Η αυτόματη είσοδος δεν είναι προσωρινά διαθέσιμη. Δοκιμάστε ξανά.' );
		wp_die( esc_html( $message ), esc_html( $this->ui_text( 'Automatic sign-in', 'Αυτόματη είσοδος' ) ), array( 'response' => 502, 'back_link' => true ) );
	}

	/**
	 * The browser opens the local portal via localhost, while WordPress itself
	 * runs in Docker and must use the host gateway for the server-to-server
	 * one-time-code exchange. Production uses the same public host for both.
	 */
	private function connection_exchange_url(): string {
		$is_local = $this->is_local_installation();
		$portal = $this->connection_portal_url();
		$default = $is_local
			? 'http://host.docker.internal:8787/api/plugin/v1/connection/exchange'
			: preg_replace( '#/plugin/connect/?$#', '/api/plugin/v1/connection/exchange', $portal );
		return esc_url_raw( apply_filters( 'polisis_action_connection_exchange_url', $default, $portal ) );
	}

	public function start_registration(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( 'polisis_action_start_registration' );
		// Preview Mode is a fresh-registration flow. A previously disconnected
		// store must not leave stale local credentials behind.
		$this->clear_local_connection_state();
		$this->start_portal_flow( $this->registration_portal_url(), 'polisis_action_start_registration' );
	}

	/** Connect an existing Polisis account without exposing account credentials to WordPress. */
	public function start_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( 'polisis_action_start_connection' );
		$this->start_portal_flow( $this->connection_portal_url(), 'polisis_action_start_connection' );
	}

	/** Start a direct purchase while retaining a secure return path to this store. */
	public function start_purchase(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( 'polisis_action_start_purchase' );
		$this->start_portal_flow( $this->purchase_portal_url(), 'polisis_action_start_purchase', 8 * HOUR_IN_SECONDS );
	}

	/** Remove credentials which no longer exist on the Polisis side. */
	private function clear_local_connection_state(): void {
		$settings = $this->settings();
		$settings['api_base_url'] = ''; $settings['client_id'] = ''; $settings['client_secret'] = '';
		update_option( self::OPTION_KEY, $settings, false );
		delete_option( self::CONNECTION_STATUS_OPTION );
		delete_option( self::PREVIEW_MODE_OPTION );
	}

	private function reset_revoked_preview_connection(): void {
		$this->clear_local_connection_state();
	}

	/**
	 * Keep the first Preview Mode experience deterministic: Greek WordPress defaults to
	 * Greek catalogue copy; every other WordPress locale defaults to English.
	 * The portal still exposes the selector for an explicit merchant override.
	 */
	private function preview_catalog_language_hint(): array {
		$country = (string) get_option( 'woocommerce_default_country', '' );
		if ( str_contains( $country, ':' ) ) $country = (string) strtok( $country, ':' );
		return array(
			'language' => $this->plugin_ui_locale(),
			'source'   => 'wordpress',
			'country'  => strtoupper( preg_replace( '/[^A-Za-z]/', '', $country ) ),
		);
	}

	private function start_portal_flow( string $portal, string $nonce_action, int $state_ttl = 10 * MINUTE_IN_SECONDS ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( $nonce_action );
		$state = wp_generate_password( 40, false, false );
		$callback = admin_url( 'admin-post.php?action=polisis_action_connection_callback' );
		$flow = 'polisis_action_start_registration' === $nonce_action ? 'preview' : ( 'polisis_action_start_purchase' === $nonce_action ? 'purchase' : 'connection' );
		set_transient( 'polisis_action_connection_state_' . hash_hmac( 'sha256', $state, wp_salt( 'auth' ) ), array( 'user_id' => get_current_user_id(), 'callback' => $callback, 'flow' => $flow ), $state_ttl );
		if ( ! $portal ) wp_die( esc_html( $this->ui_text( 'The Polisis connection portal is not configured.', 'Δεν έχει οριστεί το portal σύνδεσης Polisis.' ) ) );
		// This is a deliberately configured Polisis URL, not user input. wp_safe_redirect()
		// would reject the external production portal before the authorization starts.
		$ui_locale = $this->plugin_ui_locale();
		$query = array( 'redirect_uri' => $callback, 'state' => $state, 'site_url' => home_url( '/' ), 'plugin_version' => self::VERSION, 'ui_locale' => $ui_locale );
		if ( 'purchase' === $flow ) $query['lang'] = $ui_locale;
		if ( 'preview' === $flow ) {
			$catalog_language = $this->preview_catalog_language_hint();
			$query['catalog_language_hint'] = $catalog_language['language'];
			$query['catalog_language_source'] = $catalog_language['source'];
			$query['catalog_country_hint'] = $catalog_language['country'];
		}
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The portal is a configured Polisis endpoint; wp_safe_redirect() cannot initiate this cross-origin authorization flow.
		wp_redirect( esc_url_raw( add_query_arg( $query, $portal ) ) );
		exit;
	}

	public function complete_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		// The external portal callback cannot carry a WordPress nonce. The single-use
		// state below is bound to the current administrator and is consumed on read.
		$state = sanitize_text_field( $this->untrusted_query_value( 'state' ) );
		$code = sanitize_text_field( $this->untrusted_query_value( 'code' ) );
		$error = sanitize_key( $this->untrusted_query_value( 'error' ) );
		$key = 'polisis_action_connection_state_' . hash_hmac( 'sha256', $state, wp_salt( 'auth' ) );
		$pending = get_transient( $key ); delete_transient( $key );
		$redirect = admin_url( 'admin.php?page=polisis-action' );
		if ( ! is_array( $pending ) || (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id() || ( ! $code && ! $error ) ) {
			set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'error' => true, 'message' => $this->ui_text( 'The connection was not completed. Please try again.', 'Η σύνδεση δεν ολοκληρώθηκε. Δοκιμάστε ξανά.' ) ), MINUTE_IN_SECONDS ); wp_safe_redirect( $redirect ); exit;
		}
		if ( $error ) {
			if ( 'store_not_found' === $error ) {
				// The account/source was removed or the saved domain no longer matches.
				// Clear stale local credentials and show a one-time actionable message.
				$this->clear_local_connection_state();
				set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'error' => true, 'message' => $this->ui_text( 'No store with this address was found in your account. Check the store address in Polisis or contact support.', 'Δεν βρέθηκε στον λογαριασμό σας e-shop με αυτή τη διεύθυνση. Ελέγξτε τη διεύθυνση του e-shop στην εφαρμογή Polisis ή επικοινωνήστε με την υποστήριξη.' ) ), MINUTE_IN_SECONDS );
			} else {
				set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'error' => true, 'message' => $this->ui_text( 'The connection was not completed. Please try again.', 'Η σύνδεση δεν ολοκληρώθηκε. Δοκιμάστε ξανά.' ) ), MINUTE_IN_SECONDS );
			}
			wp_safe_redirect( $redirect ); exit;
		}
		$exchange_url = $this->connection_exchange_url();
		$response = wp_remote_post( $exchange_url, array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/json' ), 'body' => array( 'code' => $code, 'state' => $state, 'site_url' => home_url( '/' ) ) ) );
		$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_wp_error( $response ) || ! is_array( $body ) || empty( $body['apiBaseUrl'] ) || empty( $body['clientId'] ) || empty( $body['clientSecret'] ) ) {
			set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'error' => true, 'message' => $this->ui_text( 'Polisis could not confirm the connection. Please try again.', 'Η Polisis δεν επιβεβαίωσε τη σύνδεση. Δοκιμάστε ξανά.' ) ), MINUTE_IN_SECONDS ); wp_safe_redirect( $redirect ); exit;
		}
		$settings = $this->settings(); $settings['api_base_url'] = esc_url_raw( $body['apiBaseUrl'] ); $settings['client_id'] = sanitize_text_field( $body['clientId'] ); $settings['client_secret'] = sanitize_text_field( $body['clientSecret'] ); update_option( self::OPTION_KEY, $settings, false );
		$this->verify_platform_connection( $settings );
		$status = get_option( self::CONNECTION_STATUS_OPTION, array() );
		if ( ! is_array( $status ) || empty( $status['connected'] ) ) {
			set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'error' => true, 'message' => $this->ui_text( 'The credentials were created, but the platform connection could not be confirmed. Please try again.', 'Τα στοιχεία δημιουργήθηκαν, αλλά η σύνδεση με την πλατφόρμα δεν επιβεβαιώθηκε. Δοκιμάστε ξανά.' ) ), MINUTE_IN_SECONDS ); wp_safe_redirect( $redirect ); exit;
		}
		$is_preview_account = 'DEMO' === strtoupper( sanitize_key( (string) ( $status['account_type'] ?? '' ) ) );
		if ( $is_preview_account ) {
			update_option( self::PREVIEW_MODE_OPTION, true, false );
			if ( 'preview' === ( $pending['flow'] ?? '' ) ) set_transient( 'polisis_action_preview_ready_' . get_current_user_id(), $this->preview_ready_summary(), 10 * MINUTE_IN_SECONDS );
			else set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'message' => $this->ui_text( 'Your store is connected in Preview Mode.', 'Το e-shop συνδέθηκε σε Preview Mode.' ) ), MINUTE_IN_SECONDS );
		} else {
			delete_option( self::PREVIEW_MODE_OPTION );
			set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'message' => $this->ui_text( 'Your store was connected to Polisis Action.', 'Το e-shop συνδέθηκε με το Polisis Action.' ) ), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( $redirect ); exit;
	}

	/** Disconnect this WordPress site without deleting anything in Polisis. */
	public function disconnect(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( esc_html( $this->ui_text( 'You do not have permission to perform this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' ) ) );
		check_admin_referer( 'polisis_action_disconnect' );
		$settings = $this->settings();
		$settings['api_base_url'] = '';
		$settings['client_id'] = '';
		$settings['client_secret'] = '';
		update_option( self::OPTION_KEY, $settings, false );
		delete_option( self::CONNECTION_STATUS_OPTION );
		delete_option( self::PREVIEW_MODE_OPTION );
		set_transient( 'polisis_action_onboarding_notice_' . get_current_user_id(), array( 'message' => $this->ui_text( 'This store connection was removed. You can reconnect it whenever you want.', 'Η σύνδεση αυτού του e-shop αφαιρέθηκε. Μπορείτε να το συνδέσετε ξανά όποτε θέλετε.' ) ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=polisis-action' ) );
		exit;
	}

	private function render_admin_tabs( string $active_tab, bool $previews_available ): void {
		$base = admin_url( 'admin.php?page=polisis-action' );
		$ui = fn( string $english, string $greek ): string => $this->ui_text( $english, $greek );
		?>
		<nav class="nav-tab-wrapper" aria-label="Polisis Action">
			<a href="<?php echo esc_url( $base ); ?>" class="nav-tab <?php echo 'connection' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $ui( 'Connection & settings', 'Σύνδεση & ρυθμίσεις' ) ); ?></a>
			<?php if ( $previews_available ) : ?><a href="<?php echo esc_url( add_query_arg( 'tab', 'previews', $base ) ); ?>" class="nav-tab <?php echo 'previews' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $ui( 'Action previews', 'Προεπισκόπηση ενεργειών' ) ); ?></a><?php endif; ?>
		</nav>
		<?php
	}

	/** Summary shown once immediately after a Preview Mode account connects successfully. */
	private function preview_ready_summary(): array {
		// Preview Mode imports only published, in-stock products. Reflect that
		// exact candidate set here instead of WordPress's broader post total.
		$settings = $this->settings();
		$settings['catalog_sync_mode'] = 'full';
		$settings['catalog_sync_category_ids'] = array();
		$settings['catalog_sync_in_stock_only'] = true;
		$settings['catalog_sync_distribute_slots'] = false;
		$product_count = count( $this->catalog_product_ids( $settings, null ) );
		$category_count = (int) wp_count_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
		return array( 'products' => max( 0, $product_count ), 'categories' => max( 0, $category_count ), 'sample' => min( 100, max( 0, $product_count ) ) );
	}

	public function register_settings(): void {
		register_setting(
			'polisis_action',
			self::OPTION_KEY,
			array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) )
		);
	}

	/** Keep the onboarding focused: third-party WooCommerce/admin notices stay
	 * available on their own screens, but do not cover this plugin's workflow. */
	public function suppress_unrelated_admin_notices(): void {
		if ( 'polisis-action' !== sanitize_key( $this->untrusted_query_value( 'page' ) ) ) return;
		$this->print_admin_inline_style( <<<'POLISIS_ADMIN_CSS'
#wpbody-content .notice:not(.polisis-action-onboarding__notice):not(.polisis-action-consent-test-notice):not(.polisis-action-consent-setup-notice),#wpbody-content .updated,#wpbody-content .update-nag,#wpbody-content .error,#wpbody-content .woocommerce-message{display:none!important}
POLISIS_ADMIN_CSS
		);
	}

	/** Hide third-party WordPress/WooCommerce notices only within Polisis Action. */
	public function remove_unrelated_admin_notices(): void {
		if ( 'polisis-action' !== sanitize_key( $this->untrusted_query_value( 'page' ) ) ) return;
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
	}

	public function sanitize_settings( array $settings, bool $verify = true ): array {
		$sanitized = array(
			'api_base_url' => isset( $settings['api_base_url'] ) ? esc_url_raw( untrailingslashit( $settings['api_base_url'] ) ) : '',
			'client_id'    => isset( $settings['client_id'] ) ? sanitize_text_field( $settings['client_id'] ) : '',
			'client_secret'=> isset( $settings['client_secret'] ) ? sanitize_text_field( $settings['client_secret'] ) : '',
			'tracking_enabled' => ! empty( $settings['tracking_enabled'] ),
			// Consent is always required for visitor-signal collection. Keep the
			// legacy key accepted for upgrades, but never allow it to disable the
			// opt-in guard.
			'require_tracking_consent' => true,
		);
		if ( $verify ) $this->verify_platform_connection( $sanitized );
		return $sanitized;
	}

	/** Return whether one of a provider's known plugin entry files is active. */
	private function consent_plugin_is_active( array $plugin_files ): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network_active = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network_active ) ) {
				$active = array_merge( $active, array_keys( $network_active ) );
			}
		}
		return (bool) array_intersect( $plugin_files, $active );
	}

	/**
	 * Detect the consent source without reading a visitor choice. Detection is
	 * intentionally separate from can_track_behavior(): an installed CMP is not
	 * itself permission to collect a visitor signal.
	 *
	 * @return array{key:string,label:string,category:string,settings_url:string,requires_service:bool}
	 */
	private function detected_consent_provider(): array {
		$providers = array(
			array(
				'key' => 'cookieyes',
				'label' => 'CookieYes',
				'category' => 'Advertisement',
				'settings_url' => admin_url( 'admin.php?page=cookie-law-info' ),
				'requires_service' => false,
				'detected' => defined( 'CLI_VERSION' ) || $this->consent_plugin_is_active( array( 'cookie-law-info/cookie-law-info.php' ) ),
			),
			array(
				'key' => 'complianz',
				'label' => 'Complianz',
				'category' => 'Marketing',
				// Current Complianz releases expose their settings through the
				// main "complianz" screen; the wizard is a client-side route.
				// The legacy cmplz-wizard page is no longer registered and causes
				// WordPress to return an "insufficient permissions" screen.
				'settings_url' => admin_url( 'admin.php?page=complianz#wizard' ),
				'requires_service' => false,
				'detected' => function_exists( 'cmplz_has_consent' ) || $this->consent_plugin_is_active( array( 'complianz-gdpr/complianz-gpdr.php' ) ),
			),
			array(
				'key' => 'cookiebot',
				'label' => 'Cookiebot',
				'category' => 'Marketing',
				'settings_url' => admin_url( 'admin.php?page=cookiebot' ),
				'requires_service' => false,
				'detected' => defined( 'COOKIEBOT_PLUGIN_VERSION' ) || $this->consent_plugin_is_active( array( 'cookiebot/cookiebot.php', 'cookiebot/cookiebot-wordpress-plugin.php' ) ),
			),
			array(
				'key' => 'moove',
				'label' => 'Moove GDPR Cookie Compliance',
				'category' => 'Advanced',
				'settings_url' => admin_url( 'admin.php?page=moove-gdpr' ),
				'requires_service' => false,
				'detected' => defined( 'MOOVE_GDPR_PLUGIN_DIR' ) || $this->consent_plugin_is_active( array( 'gdpr-cookie-compliance/moove-gdpr.php' ) ),
			),
			array(
				'key' => 'real-cookie-banner',
				'label' => 'Real Cookie Banner',
				// When a WordPress Consent API bridge is present, its Marketing
				// category is the authoritative generic consent signal. Otherwise
				// Real Cookie Banner exposes consent only per technical service.
				'category' => ( function_exists( 'wp_get_consent_type' ) && function_exists( 'wp_has_consent' ) ) ? 'Marketing' : 'an opt-in service group',
				'settings_url' => admin_url( 'admin.php?page=real-cookie-banner' ),
				'requires_service' => ! ( function_exists( 'wp_get_consent_type' ) && function_exists( 'wp_has_consent' ) ),
				'detected' => function_exists( 'wp_rcb_consent_given' ) || $this->consent_plugin_is_active( array( 'real-cookie-banner/real-cookie-banner.php' ) ),
			),
			array(
				'key' => 'wp-consent-api',
				'label' => 'WordPress Consent API',
				'category' => 'Marketing',
				'settings_url' => admin_url( 'plugins.php' ),
				'requires_service' => false,
				'detected' => function_exists( 'wp_get_consent_type' ) && function_exists( 'wp_has_consent' ),
			),
		);

		foreach ( $providers as $provider ) {
			if ( ! empty( $provider['detected'] ) ) {
				unset( $provider['detected'] );
				return $provider;
			}
		}

		if ( has_filter( 'polisis_action_has_tracking_consent' ) ) {
			return array( 'key' => 'custom', 'label' => 'Custom consent integration', 'category' => 'the configured opt-in', 'settings_url' => '', 'requires_service' => false );
		}

		return array(
			'key' => '',
			'label' => '',
			'category' => '',
			'settings_url' => '',
			'requires_service' => false,
		);
	}

	/** Present the CMP setup without changing a third party provider's settings. */
	private function render_consent_setup( array $settings ): void {
		$ui = fn( string $english, string $greek ): string => $this->ui_text( $english, $greek );
		$provider = $this->detected_consent_provider();
		$detected = '' !== $provider['key'];
		// A category-capable provider is enough to establish the consent bridge.
		// The visitor's own choice is still checked later, at event time. Cookie
		// declarations are transparency information, not a technical prerequisite.
		$ready_for_collection = $detected && empty( $provider['requires_service'] ) && ! empty( $settings['tracking_enabled'] );
		$category_labels = array(
			'cookieyes' => $ui( 'Advertisement', 'Διαφήμιση' ),
			'complianz' => $ui( 'Marketing', 'Marketing' ),
			'cookiebot' => $ui( 'Marketing', 'Marketing' ),
			'moove' => $ui( 'Advanced', 'Προηγμένες' ),
			'real-cookie-banner' => ! empty( $provider['requires_service'] ) ? $ui( 'an opt-in service group', 'μια opt-in ομάδα υπηρεσιών' ) : 'Marketing',
			'wp-consent-api' => $ui( 'Marketing', 'Marketing' ),
			'custom' => $ui( 'the configured opt-in', 'τη διαμορφωμένη συγκατάθεση' ),
		);
		$category_label = $category_labels[ $provider['key'] ] ?? $provider['category'];
		$cookies = array(
			array( 'polisis_action_visitor_id', $ui( 'Up to 1 year', 'Έως 1 έτος' ) ),
			array( 'polisis_action_session_id', $ui( 'Session / configured timeout', 'Συνεδρία / ρυθμισμένο timeout' ) ),
			array( 'polisis_action_attribution', $ui( 'Up to 1 day', 'Έως 1 ημέρα' ) ),
		);
		$pending_message = ! empty( $provider['requires_service'] )
			? $ui( 'Real Cookie Banner requires a Polisis Action opt-in service or a WordPress Consent API connection. A general banner acceptance alone is not enough for its service-based API.', 'Το Real Cookie Banner χρειάζεται opt-in υπηρεσία Polisis Action ή σύνδεση μέσω WordPress Consent API. Η γενική αποδοχή του banner από μόνη της δεν αρκεί για το service-based API του.' )
			: sprintf( $ui( '%s was detected. Enable and save signal collection to begin.', 'Εντοπίστηκε %s. Ενεργοποιήστε και αποθηκεύστε τη συλλογή σημάτων για να ξεκινήσει.' ), $provider['label'] );
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $ui( 'Consent & signal collection', 'Συγκατάθεση & συλλογή σημάτων' ) ); ?></th>
			<td>
				<?php if ( ! $detected ) : ?>
					<div class="notice notice-warning inline polisis-action-consent-setup-notice"><p><strong><?php echo esc_html( $ui( 'No active compatible consent system was detected.', 'Δεν εντοπίστηκε ενεργό, συμβατό σύστημα consent.' ) ); ?></strong><br><?php echo esc_html( $ui( 'Behaviour-signal collection is disabled. Install and activate a supported CMP, or contact support for an integration with your provider.', 'Η συλλογή σημάτων είναι απενεργοποιημένη. Εγκαταστήστε και ενεργοποιήστε έναν υποστηριζόμενο CMP ή επικοινωνήστε με την υποστήριξη για ενσωμάτωση με τον πάροχό σας.' ) ); ?></p></div>
				<?php else : ?>
					<div class="notice <?php echo $ready_for_collection ? 'notice-success' : 'notice-warning'; ?> inline polisis-action-consent-setup-notice"><p><strong><?php echo esc_html( $ready_for_collection ? $ui( 'Ready for signal collection', 'Έτοιμο για συλλογή σημάτων' ) : $ui( 'Signal collection is off', 'Η συλλογή σημάτων είναι απενεργοποιημένη' ) ); ?></strong><br><?php echo esc_html( $ready_for_collection ? sprintf( $ui( '%1$s is connected. Signals are sent only when a visitor accepts %2$s.', 'Το %1$s είναι συνδεδεμένο. Σήματα αποστέλλονται μόνο όταν ο επισκέπτης αποδέχεται %2$s.' ), $provider['label'], $category_label ) : $pending_message ); ?></p></div>
					<?php if ( $provider['settings_url'] ) : ?><p><a class="button button-secondary" href="<?php echo esc_url( $provider['settings_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( sprintf( $ui( 'Open %s settings', 'Άνοιγμα ρυθμίσεων %s' ), $provider['label'] ) ); ?> <span aria-hidden="true">↗</span></a></p><?php endif; ?>
					<details>
						<summary><?php echo esc_html( $ui( 'Optional cookie-policy information', 'Προαιρετική ενημέρωση πολιτικής cookies' ) ); ?></summary>
						<p><?php echo esc_html( $ui( 'For transparency, you may add Polisis Action and the following cookies to your cookie policy. For CMPs with category consent, this is not required to activate signal collection.', 'Για διαφάνεια, μπορείτε να προσθέσετε το Polisis Action και τα παρακάτω cookies στην πολιτική cookies σας. Στους CMP με συγκατάθεση ανά κατηγορία, αυτό δεν είναι προϋπόθεση για την ενεργοποίηση της συλλογής σημάτων.' ) ); ?></p>
						<ul>
							<?php foreach ( $cookies as $cookie ) : ?><li><code><?php echo esc_html( $cookie[0] ); ?></code> — <?php echo esc_html( $cookie[1] ); ?></li><?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
				<details class="polisis-action-consent-providers">
					<summary><?php echo esc_html( $ui( 'Supported consent systems', 'Υποστηριζόμενοι μηχανισμοί consent' ) ); ?></summary>
					<p><?php echo esc_html( $ui( 'Polisis Action detects the following active integrations automatically. Signals are sent only after the visitor has opted in to the stated category.', 'Το Polisis Action εντοπίζει αυτόματα τις παρακάτω ενεργές ενσωματώσεις. Σήματα αποστέλλονται μόνο αφού ο επισκέπτης αποδεχθεί την αναφερόμενη κατηγορία.' ) ); ?></p>
					<ul>
						<li><strong>WordPress Consent API</strong> — <?php echo esc_html( $ui( 'Marketing', 'Marketing' ) ); ?></li>
						<li><strong>CookieYes</strong> — <?php echo esc_html( $ui( 'Advertisement', 'Διαφήμιση' ) ); ?></li>
						<li><strong>Complianz</strong> — <?php echo esc_html( $ui( 'Marketing', 'Marketing' ) ); ?></li>
						<li><strong>Cookiebot</strong> — <?php echo esc_html( $ui( 'Marketing', 'Marketing' ) ); ?></li>
						<li><strong>Moove GDPR Cookie Compliance</strong> — <?php echo esc_html( $ui( 'Advanced', 'Προηγμένες' ) ); ?></li>
						<li><strong>Real Cookie Banner</strong> — <?php echo esc_html( $ui( 'Marketing through the WordPress Consent API; otherwise, an opt-in Polisis Action service is required.', 'Marketing μέσω WordPress Consent API· διαφορετικά απαιτείται opt-in υπηρεσία Polisis Action.' ) ); ?></li>
					</ul>
					<p class="description"><?php echo esc_html( $ui( 'If your provider is not listed or no compatible integration is active, signal collection remains disabled. Contact support to discuss an integration.', 'Αν ο πάροχός σας δεν αναφέρεται ή δεν υπάρχει ενεργή συμβατή ενσωμάτωση, η συλλογή σημάτων παραμένει απενεργοποιημένη. Επικοινωνήστε με την υποστήριξη για πιθανή ενσωμάτωση.' ) ); ?></p>
				</details>
			</td>
		</tr>
		<?php
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$ui = fn( string $english, string $greek ): string => $this->ui_text( $english, $greek );
		$settings = $this->settings();
		$preview_account = (bool) get_option( self::PREVIEW_MODE_OPTION, false );
		if ( $preview_account ) $this->verify_platform_connection( $settings );
		$connection = get_option( self::CONNECTION_STATUS_OPTION, array() );
		if ( $preview_account && is_array( $connection ) && 'LIVE' === ( $connection['account_type'] ?? '' ) ) {
			delete_option( self::PREVIEW_MODE_OPTION );
			$preview_account = false;
		}
		$connected = is_array( $connection ) && ( $connection['connected'] ?? false ) === true;
		if ( $preview_account && is_array( $connection ) && 'connection_revoked' === ( $connection['reason'] ?? '' ) ) {
			$this->reset_revoked_preview_connection();
			wp_safe_redirect( admin_url( 'admin.php?page=polisis-action' ) );
			exit;
		}
		$preview_ready = get_transient( 'polisis_action_preview_ready_' . get_current_user_id() );
		if ( $preview_ready ) delete_transient( 'polisis_action_preview_ready_' . get_current_user_id() );
		$preview_mode = $connected && $preview_account;
		$preview_requested = '1' === sanitize_key( $this->untrusted_query_value( 'preview_mode' ) ) || '1' === sanitize_key( $this->untrusted_query_value( 'demo_preview' ) );
		if ( $preview_mode && $preview_requested ) {
			$this->render_previews_page( true );
			return;
		}
		$active_tab = $connected && 'previews' === sanitize_key( $this->untrusted_query_value( 'tab' ) ) ? 'previews' : 'connection';
		if ( 'previews' === $active_tab ) {
			$this->render_previews_page();
			return;
		}
		if ( $connected && is_array( $preview_ready ) ) :
			$preview_url = add_query_arg( 'preview_mode', '1', admin_url( 'admin.php?page=polisis-action' ) );
			?>
			<div class="wrap polisis-action-preview-ready">
				<section class="polisis-action-preview-ready__card">
					<header class="polisis-action-preview-ready__intro"><p class="polisis-action-preview-ready__eyebrow">POLISIS ACTION · PREVIEW MODE</p><h1><?php echo esc_html( $ui( 'Your store is ready!', 'Το e-shop σας είναι έτοιμο!' ) ); ?></h1><p><?php echo esc_html( $ui( 'Your catalog was recognized and Preview Mode can already show how available actions work in your own store.', 'Ο κατάλογος αναγνωρίστηκε και το Preview Mode μπορεί ήδη να σας δείξει πώς λειτουργούν τα διαθέσιμα actions στο δικό σας e-shop.' ) ); ?></p></header>
					<div class="polisis-action-preview-ready__body">
						<div class="polisis-action-preview-ready__metrics"><p><strong><?php echo esc_html( number_format_i18n( (int) ( $preview_ready['products'] ?? 0 ) ) ); ?></strong><span><?php echo esc_html( $ui( 'catalog products', 'προϊόντα στον κατάλογο' ) ); ?></span></p><p><strong><?php echo esc_html( number_format_i18n( (int) ( $preview_ready['categories'] ?? 0 ) ) ); ?></strong><span><?php echo esc_html( $ui( 'product categories', 'κατηγορίες προϊόντων' ) ); ?></span></p><p><strong><?php echo esc_html( number_format_i18n( (int) ( $preview_ready['sample'] ?? 0 ) ) ); ?></strong><span><?php echo esc_html( $ui( 'products in the sample', 'προϊόντα στο δείγμα' ) ); ?></span></p></div>
						<div class="polisis-action-preview-ready__result"><div><p class="polisis-action-preview-ready__label"><?php echo esc_html( $ui( 'ANALYSIS COMPLETE', 'Η ΑΝΑΛΥΣΗ ΟΛΟΚΛΗΡΩΘΗΚΕ' ) ); ?></p><h2><?php echo esc_html( $ui( '20 actions are ready to preview.', '20 actions είναι έτοιμα για preview.' ) ); ?></h2><p><?php echo esc_html( $ui( 'Relationships for alternative and complementary products, cart growth, and free shipping have been confirmed.', 'Επιβεβαιώθηκαν σχέσεις για εναλλακτικά και συμπληρωματικά προϊόντα, προσαύξηση καλαθιού και δωρεάν μεταφορικά.' ) ); ?></p></div><a class="button button-primary button-hero" href="<?php echo esc_url( $preview_url ); ?>"><?php echo esc_html( $ui( 'View previews', 'Δείτε τα previews' ) ); ?> <span aria-hidden="true">→</span></a></div>
					</div>
				</section>
			</div>
			<?php $this->print_admin_inline_style( <<<'POLISIS_ADMIN_CSS'
.polisis-action-preview-ready{max-width:1000px;padding-top:36px}.polisis-action-preview-ready__card{overflow:hidden;max-width:840px;border:1px solid #cfdeec;border-radius:20px;background:#fff;box-shadow:0 18px 54px rgba(17,47,83,.11);color:#526b84}.polisis-action-preview-ready__intro{position:relative;padding:40px 44px;background:linear-gradient(125deg,#102f59 0%,#1f5795 100%);color:#fff}.polisis-action-preview-ready__intro:after{position:absolute;right:-90px;top:-145px;width:320px;height:320px;border:1px solid rgba(255,255,255,.12);border-radius:50%;content:""}.polisis-action-preview-ready__eyebrow{margin:0 0 12px!important;color:#b9d8ff!important;font-size:12px!important;font-weight:800;letter-spacing:.14em}.polisis-action-preview-ready h1{margin:0 0 10px;color:#fff;font-size:36px;line-height:1.15}.polisis-action-preview-ready__intro>p:last-child{max-width:680px;margin:0;color:#d8e7f8;font-size:16px;line-height:1.6}.polisis-action-preview-ready__body{padding:30px 36px 36px}.polisis-action-preview-ready__metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:13px;margin:0 0 24px}.polisis-action-preview-ready__metrics p{margin:0;padding:18px;border:1px solid #dce7f2;border-radius:12px;background:#f8fbfe}.polisis-action-preview-ready__metrics strong,.polisis-action-preview-ready__metrics span{display:block}.polisis-action-preview-ready__metrics strong{color:#18314d;font-size:27px}.polisis-action-preview-ready__metrics span{margin-top:3px;color:#6d8297;font-size:13px}.polisis-action-preview-ready__result{display:flex;align-items:center;justify-content:space-between;gap:26px;padding:22px 24px;border-radius:14px;background:#edf5fd}.polisis-action-preview-ready__result h2{margin:3px 0 6px;color:#18314d;font-size:20px}.polisis-action-preview-ready__result p{max-width:570px;margin:0;line-height:1.55}.polisis-action-preview-ready__label{color:#2375be!important;font-size:11px!important;font-weight:800;letter-spacing:.11em}.polisis-action-preview-ready .button-hero{flex:0 0 auto;height:auto;padding:12px 18px;border:0;border-radius:8px;background:#3983f7;font-size:14px}@media(max-width:700px){.polisis-action-preview-ready__intro,.polisis-action-preview-ready__body{padding:27px 23px}.polisis-action-preview-ready__metrics{grid-template-columns:1fr}.polisis-action-preview-ready__result{align-items:stretch;flex-direction:column}.polisis-action-preview-ready h1{font-size:28px}}

POLISIS_ADMIN_CSS
			); ?>
			<?php return; endif;
		if ( $preview_mode ) {
			$this->render_previews_page( true );
			return;
		}
		$notice = get_transient( 'polisis_action_onboarding_notice_' . get_current_user_id() );
		if ( $notice ) delete_transient( 'polisis_action_onboarding_notice_' . get_current_user_id() );
		if ( ! $connected && '' === $this->untrusted_query_value( 'manual' ) ) :
			?>
			<div class="wrap polisis-action-onboarding">
				<div class="polisis-action-onboarding__hero">
						<div class="polisis-action-onboarding__intro"><p class="polisis-action-onboarding__eyebrow">POLISIS ACTION <?php echo esc_html( $ui( 'FOR WOOCOMMERCE', 'ΓΙΑ WOOCOMMERCE' ) ); ?></p><h1><?php echo esc_html( $ui( 'The right action,', 'Η σωστή δράση,' ) ); ?><br><em><?php echo esc_html( $ui( 'at the right time.', 'τη σωστή στιγμή.' ) ); ?></em></h1><p><?php echo esc_html( $ui( 'Choose how you would like to begin. You can connect your account, purchase a subscription, or explore how Polisis Action works with your store.', 'Επιλέξτε πώς θέλετε να ξεκινήσετε. Μπορείτε να συνδεθείτε με τον λογαριασμό σας, να αγοράσετε συνδρομή ή να εξερευνήσετε πώς το Polisis Action συνεργάζεται με το e-shop σας.' ) ); ?></p></div>
					<?php if ( is_array( $notice ) ) : ?><div class="notice polisis-action-onboarding__notice <?php echo ! empty( $notice['error'] ) ? 'notice-error' : 'notice-success'; ?> inline"><p><?php echo esc_html( $notice['message'] ?? '' ); ?></p></div><?php endif; ?>
					<div class="polisis-action-onboarding__actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'polisis_action_start_connection' ); ?>
							<input type="hidden" name="action" value="polisis_action_start_connection">
							<button type="submit" class="polisis-action-onboarding__choice"><small><?php echo esc_html( $ui( 'I HAVE AN ACCOUNT', 'ΕΧΩ ΛΟΓΑΡΙΑΣΜΟ' ) ); ?></small><strong><?php echo esc_html( $ui( 'Connect account', 'Σύνδεση λογαριασμού' ) ); ?></strong><span><?php echo esc_html( $ui( 'Automatic, secure store connection', 'Αυτόματη και ασφαλής σύνδεση του e-shop' ) ); ?> <b aria-hidden="true">→</b></span></button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'polisis_action_start_purchase' ); ?>
							<input type="hidden" name="action" value="polisis_action_start_purchase">
							<button type="submit" class="polisis-action-onboarding__choice is-primary"><small><?php echo esc_html( $ui( 'GO LIVE', 'ΞΕΚΙΝΩ LIVE' ) ); ?></small><strong><?php echo esc_html( $ui( 'Purchase subscription', 'Αγορά Συνδρομής' ) ); ?></strong><span><?php echo esc_html( $ui( 'Choose a plan and pay securely', 'Επιλογή πακέτου και ασφαλής πληρωμή' ) ); ?> <b aria-hidden="true">→</b></span></button>
						</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'polisis_action_start_registration' ); ?>
							<input type="hidden" name="action" value="polisis_action_start_registration">
							<button type="submit" class="polisis-action-onboarding__choice"><small><?php echo esc_html( $ui( 'COMPATIBILITY CHECK', 'ΕΛΕΓΧΟΣ ΣΥΜΒΑΤΟΤΗΤΑΣ' ) ); ?></small><strong><?php echo esc_html( $ui( 'Activate Preview Mode', 'Ενεργοποίηση Preview Mode' ) ); ?></strong><span><?php echo esc_html( $ui( 'Free compatibility check for your store', 'Δωρεάν έλεγχος συμβατότητας στο e-shop σας' ) ); ?> <b aria-hidden="true">→</b></span></button>
							</form>
					</div>
						<p class="polisis-action-onboarding__note"><?php echo esc_html( $ui( 'Preview Mode lets you check compatibility with your store and see previews of available actions inside your active theme. It does not activate visitor-facing actions and does not expire.', 'Το Preview Mode σάς επιτρέπει να ελέγξετε τη συμβατότητα με το e-shop σας και να δείτε previews των διαθέσιμων actions μέσα στο ενεργό theme. Δεν ενεργοποιεί actions για τους επισκέπτες και δεν λήγει.' ) ); ?> <a href="<?php echo esc_url( add_query_arg( 'manual', '1', admin_url( 'admin.php?page=polisis-action' ) ) ); ?>"><?php echo esc_html( $ui( 'Manual API connection', 'Χειροκίνητη σύνδεση API' ) ); ?></a></p>
				</div>
					<ol class="polisis-action-onboarding__steps"><li class="is-active"><b>1</b><span><strong><?php echo esc_html( $ui( 'Choose how to start', 'Επιλογή διαδρομής' ) ); ?></strong><small><?php echo esc_html( $ui( 'Connect, purchase, or check your store compatibility.', 'Σύνδεση, αγορά ή έλεγχος συμβατότητας.' ) ); ?></small></span></li><li><b>2</b><span><strong><?php echo esc_html( $ui( 'Synchronization & analysis', 'Συγχρονισμός & ανάλυση' ) ); ?></strong><small><?php echo esc_html( $ui( 'Synchronize your catalog and recognize product relationships.', 'Συγχρονίστε τον κατάλογό σας και αναγνωρίστε τις σχέσεις προϊόντων.' ) ); ?></small></span></li><li><b>3</b><span><strong><?php echo esc_html( $ui( 'Previews or Live mode', 'Previews ή Live λειτουργία' ) ); ?></strong><small><?php echo esc_html( $ui( 'View previews or enable Live actions.', 'Δείτε previews ή ενεργοποιήστε Live actions.' ) ); ?></small></span></li></ol>
			</div>
			<?php $this->print_admin_inline_style( <<<'POLISIS_ADMIN_CSS'
.polisis-action-onboarding{max-width:1120px;padding-top:36px}.polisis-action-onboarding__hero{position:relative;overflow:hidden;max-width:960px;padding:42px;border:1px solid #28588b;border-radius:20px;background:linear-gradient(125deg,#102f59 0%,#1f5795 100%);box-shadow:0 18px 52px rgba(17,47,83,.18);color:#fff}.polisis-action-onboarding__hero:after{position:absolute;right:-120px;top:-180px;width:420px;height:420px;border:1px solid rgba(255,255,255,.11);border-radius:50%;content:"";pointer-events:none}.polisis-action-onboarding__intro{position:relative;z-index:1}.polisis-action-onboarding__eyebrow{margin:0 0 13px;color:#b9d8ff;font-size:11px;font-weight:800;letter-spacing:.15em}.polisis-action-onboarding h1{max-width:650px;margin:0;color:#fff;font-size:39px;line-height:1.12}.polisis-action-onboarding h1 em{color:#b9d8ff;font-style:normal}.polisis-action-onboarding__intro>p:last-child{max-width:720px;margin:16px 0 0;color:#d8e7f8;font-size:16px;line-height:1.6}.polisis-action-onboarding__notice{position:relative;z-index:2;margin:22px 0 0!important;border:0!important;border-left:4px solid #54c68a!important;border-radius:8px;background:#fff!important;color:#23405f}.polisis-action-onboarding__actions{position:relative;z-index:1;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin:26px 0 0}.polisis-action-onboarding__actions form{margin:0}.polisis-action-onboarding__choice{box-sizing:border-box;display:flex;width:100%;min-height:130px;flex-direction:column;align-items:flex-start;padding:19px;border:1px solid rgba(255,255,255,.28);border-radius:13px;background:rgba(255,255,255,.08);color:#fff!important;text-align:left;text-decoration:none!important;cursor:pointer}.polisis-action-onboarding__choice:hover,.polisis-action-onboarding__choice:focus{border-color:rgba(255,255,255,.6);background:rgba(255,255,255,.14);color:#fff!important}.polisis-action-onboarding__choice.is-primary{border-color:#fff;background:#fff;color:#183b63!important}.polisis-action-onboarding__choice.is-primary:hover,.polisis-action-onboarding__choice.is-primary:focus{background:#f2f7fd;color:#183b63!important}.polisis-action-onboarding__choice small{color:#a9c9ec!important;font-size:10px;font-weight:800;letter-spacing:.12em}.polisis-action-onboarding__choice.is-primary small{color:#3678bb!important}.polisis-action-onboarding__choice strong{display:block;margin:8px 0 5px;color:inherit!important;font-size:18px}.polisis-action-onboarding__choice span{display:flex;width:100%;justify-content:space-between;gap:8px;margin-top:auto;color:#d2e2f4!important;font-size:12px;line-height:1.4}.polisis-action-onboarding__choice.is-primary span{color:#5d7690!important}.polisis-action-onboarding__choice b{color:inherit!important;font-size:17px}.polisis-action-onboarding__note{position:relative;z-index:1;margin:16px 0 0;color:#bcd2e9;font-size:12px}.polisis-action-onboarding__note a{color:#fff;font-weight:700}.polisis-action-onboarding__note a:hover,.polisis-action-onboarding__note a:focus{color:#fff}.polisis-action-onboarding__steps{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;max-width:960px;margin:22px 0;padding:0;list-style:none}.polisis-action-onboarding__steps li{display:flex;gap:11px;padding:17px;border:1px solid #d6e1ec;border-radius:12px;background:#fff;color:#526b84}.polisis-action-onboarding__steps li.is-active{border-color:#8ab9e8;background:#f1f7fd}.polisis-action-onboarding__steps b{display:grid;flex:0 0 28px;place-items:center;width:28px;height:28px;border-radius:50%;background:#e8edf2;color:#526b84}.polisis-action-onboarding__steps .is-active b{background:#2375be;color:#fff}.polisis-action-onboarding__steps strong,.polisis-action-onboarding__steps small{display:block}.polisis-action-onboarding__steps strong{color:#29445f}.polisis-action-onboarding__steps small{margin-top:4px;font-size:12px;line-height:1.4}@media(max-width:820px){.polisis-action-onboarding__actions{grid-template-columns:1fr}.polisis-action-onboarding__choice{min-height:112px}}@media(max-width:700px){.polisis-action-onboarding__hero{padding:28px}.polisis-action-onboarding h1{font-size:30px}.polisis-action-onboarding__steps{grid-template-columns:1fr}}

POLISIS_ADMIN_CSS
			); ?>
			<?php return; endif; ?>
		<div class="wrap">
			<h1>Polisis Action</h1>
			<?php $this->render_admin_tabs( 'connection', $connected ); ?>
			<?php if ( is_array( $notice ) ) : ?><div class="notice <?php echo ! empty( $notice['error'] ) ? 'notice-error' : 'notice-success'; ?> inline"><p><?php echo esc_html( $notice['message'] ?? '' ); ?></p></div><?php endif; ?>
			<?php if ( ! $connected ) : ?><p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=polisis-action' ) ); ?>">← <?php echo esc_html( $ui( 'Back to connection options', 'Επιστροφή στις επιλογές σύνδεσης' ) ); ?></a></p><?php endif; ?>
			<p><?php echo esc_html( $connected ? $ui( 'Store connection and signal-collection settings. Synchronization and catalog selection are managed exclusively in the Polisis application.', 'Η σύνδεση του καταστήματος και οι ρυθμίσεις συλλογής σημάτων. Ο συγχρονισμός και η επιλογή καταλόγου ρυθμίζονται αποκλειστικά από την εφαρμογή Polisis.' ) : $ui( 'Alternative manual connection for technical support. Enter your store API credentials. Synchronization and catalog selection are managed exclusively in the Polisis application.', 'Εναλλακτική χειροκίνητη σύνδεση για τεχνική υποστήριξη. Εισαγάγετε τα API credentials του καταστήματός σας. Ο συγχρονισμός και η επιλογή καταλόγου ρυθμίζονται αποκλειστικά από την εφαρμογή Polisis.' ) ); ?></p>
			<div class="notice <?php echo $connected ? 'notice-success' : 'notice-warning'; ?> inline">
				<p><span aria-hidden="true" style="display:inline-block;width:10px;height:10px;margin-right:7px;border-radius:50%;background:<?php echo $connected ? '#16a34a' : '#d97706'; ?>;"></span><strong><?php echo esc_html( $connected ? $ui( 'Connected', 'Συνδεδεμένο' ) : $ui( 'The platform connection has not been confirmed', 'Η σύνδεση με την πλατφόρμα δεν έχει επιβεβαιωθεί' ) ); ?></strong><?php if ( ! $connected && ! empty( $connection['message'] ) ) : ?><br><span><?php echo esc_html( $connection['message'] ); ?></span><?php endif; ?></p>
			</div>
			<form method="post" action="options.php">
				<?php settings_fields( 'polisis_action' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="polisis_api_base_url">Polisis API URL</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[api_base_url]" id="polisis_api_base_url" type="url" class="regular-text code" placeholder="https://api.example.com" value="<?php echo esc_attr( $settings['api_base_url'] ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( $ui( 'Signal collection', 'Συλλογή σημάτων' ) ); ?></th>
						<td>
							<label><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[tracking_enabled]" type="checkbox" value="1" <?php checked( $settings['tracking_enabled'] ); ?>> <?php echo esc_html( $ui( 'Enable behaviour-signal collection', 'Ενεργοποίηση συλλογής σημάτων συμπεριφοράς' ) ); ?></label>
							<p class="description"><?php echo esc_html( $ui( 'An active consent-management connection is required.', 'Απαιτείται σύνδεση με ενεργό μηχανισμό consent.' ) ); ?></p>
						</td>
					</tr>
					<?php $this->render_consent_setup( $settings ); ?>
					<tr>
						<th scope="row"><label for="polisis_client_id">Store client ID</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[client_id]" id="polisis_client_id" type="text" class="regular-text code" value="<?php echo esc_attr( $settings['client_id'] ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="polisis_client_secret">Store secret</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[client_secret]" id="polisis_client_secret" type="password" class="regular-text code" value="<?php echo esc_attr( $settings['client_secret'] ); ?>" autocomplete="new-password" required><p class="description"><?php echo esc_html( $ui( 'The secret is used only to sign requests to Polisis.', 'Το secret χρησιμοποιείται μόνο για υπογραφή των requests προς το Polisis.' ) ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( $ui( 'Save connection', 'Αποθήκευση σύνδεσης' ) ); ?>
			</form>
			<?php if ( $connected ) : ?>
				<hr>
				<h2><?php echo esc_html( $ui( 'Disconnect store', 'Αποσύνδεση e-shop' ) ); ?></h2>
				<p class="description"><?php echo esc_html( $ui( 'This removes connection credentials only from this WordPress site. It does not delete your store, catalog, or Polisis account.', 'Αφαιρεί τα στοιχεία σύνδεσης μόνο από αυτό το WordPress. Δεν διαγράφει το e-shop, τον κατάλογο ή τον λογαριασμό σας στο Polisis.' ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( $ui( 'Remove this store connection?', 'Να αφαιρεθεί η σύνδεση αυτού του e-shop;' ) ); ?>');">
					<?php wp_nonce_field( 'polisis_action_disconnect' ); ?>
					<input type="hidden" name="action" value="polisis_action_disconnect">
					<button type="submit" class="button button-secondary"><?php echo esc_html( $ui( 'Disconnect', 'Αποσύνδεση' ) ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Admin gallery: every preview opens on the store's own theme and catalog. */
	public function render_previews_page( bool $preview_mode = false ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) return;
		$ui = fn( string $english, string $greek ): string => $this->ui_text( $english, $greek );
		$connection = get_option( self::CONNECTION_STATUS_OPTION, array() );
		if ( ! is_array( $connection ) || empty( $connection['connected'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=polisis-action' ) );
			exit;
		}
		$purchase_url = $preview_mode ? $this->purchase_checkout_url() : '';
		$platform_url = $preview_mode ? wp_nonce_url( admin_url( 'admin-post.php?action=polisis_action_start_platform_login' ), 'polisis_action_start_platform_login' ) : '';
		$actions = array(
			'A1' => array( $ui( 'Hand-picked for you', 'Ξεχωρίσαμε για εσένα' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Recommendations within the product context.', 'Προτάσεις στο πλαίσιο του προϊόντος.' ) ),
			'A2' => array( $ui( 'Alternative options', 'Εναλλακτικές επιλογές' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Relevant alternatives for the same product.', 'Σχετικές εναλλακτικές στο ίδιο προϊόν.' ) ),
			'A3' => array( $ui( 'Complementary recommendations', 'Συμπληρωματικές προτάσεις' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Adds a temporary preview product to the cart.', 'Προσθέτει προσωρινά ένα προϊόν preview στο καλάθι.' ) ),
			'A4' => array( $ui( 'Frequently bought together', 'Συχνά επιλέγονται μαζί' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Adds a temporary preview product to the cart.', 'Προσθέτει προσωρινά ένα προϊόν preview στο καλάθι.' ) ),
			'A5' => array( $ui( 'Premium alternative', 'Premium εναλλακτική' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Featured higher-value recommendation.', 'Featured πρόταση υψηλότερης αξίας.' ) ),
			'A6' => array( $ui( 'More affordable alternative', 'Οικονομική εναλλακτική' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Featured recommendation at a better price.', 'Featured πρόταση με καλύτερη τιμή.' ) ),
			'A7' => array( $ui( 'Free shipping', 'Δωρεάν μεταφορικά' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Calculated with a temporary preview product.', 'Υπολογίζεται με προσωρινό προϊόν preview.' ) ),
			'A8' => array( $ui( 'Discount update', 'Ενημέρωση έκπτωσης' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'A top bar adapted to the active theme.', 'Top bar προσαρμοσμένη στο theme.' ) ),
			'A9' => array( $ui( 'Useful information', 'Χρήσιμες πληροφορίες' ), 'Checkout', $ui( 'Opens checkout with a temporary product.', 'Ανοίγει checkout με προσωρινό προϊόν.' ) ),
			'A10' => array( $ui( 'Limited availability', 'Περιορισμένη διαθεσιμότητα' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Availability message beside the purchase controls.', 'Μήνυμα διαθεσιμότητας δίπλα στην αγορά.' ) ),
			'A11' => array( $ui( 'Cart reminder', 'Υπενθύμιση καλαθιού' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Popup with a safe preview context.', 'Popup με ασφαλές preview context.' ) ),
			'A12' => array( $ui( 'Continue to order', 'Συνέχεια στην παραγγελία' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Inline reminder before checkout.', 'Inline υπενθύμιση πριν το checkout.' ) ),
			'A13' => array( $ui( 'Popular options', 'Δημοφιλείς επιλογές' ), $ui( 'Category page', 'Σελίδα κατηγορίας' ), $ui( 'Appears in the native catalog layout.', 'Εμφανίζεται στη φυσική διάταξη καταλόγου.' ) ),
			'A14' => array( $ui( 'Recently viewed', 'Πρόσφατα προβληθέντα' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Slide-in product reminder.', 'Slide-in υπενθύμιση προϊόντων.' ) ),
			'A15' => array( $ui( '404 page recovery', 'Ανάκτηση σελίδας 404' ), $ui( '404 page', 'Σελίδα 404' ), $ui( 'Opens the actual WordPress 404 page.', 'Ανοίγει την πραγματική 404 του WordPress.' ) ),
			'A16' => array( $ui( 'Personalized sorting', 'Εξατομικευμένη ταξινόμηση' ), $ui( 'Shop', 'Κατάστημα' ), $ui( 'Sorting in the native product catalog.', 'Ταξινόμηση στον φυσικό κατάλογο προϊόντων.' ) ),
			'A17' => array( $ui( 'Personalized search', 'Εξατομικευμένη αναζήτηση' ), $ui( 'Search results', 'Αποτελέσματα αναζήτησης' ), $ui( 'Simulated search context with the real product grid.', 'Προσομοιωμένο search context με πραγματικό grid.' ) ),
			'A18' => array( $ui( 'Personal offer', 'Προσωπική προσφορά' ), $ui( 'Cart', 'Καλάθι' ), $ui( 'Test of a real, temporary coupon.', 'Δοκιμή πραγματικού, προσωρινού κουπονιού.' ) ),
			'A19' => array( $ui( 'Personalized related products', 'Εξατομικευμένα σχετικά' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Related options below the product.', 'Σχετικές επιλογές κάτω από το προϊόν.' ) ),
			'A20' => array( $ui( 'Assisted discovery', 'Υποβοηθούμενη ανακάλυψη' ), $ui( 'Product page', 'Σελίδα προϊόντος' ), $ui( 'Slide-in that uses the installed theme’s styling.', 'Slide-in με το χρώμα του εγκατεστημένου theme.' ) ),
		);
		?>
		<div class="wrap polisis-action-preview-admin <?php echo $preview_mode ? 'is-preview-mode' : ''; ?>">
			<?php if ( $preview_mode ) : ?>
				<section class="polisis-action-preview-admin__demo-card">
					<form class="polisis-action-preview-admin__disconnect" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( $ui( 'Remove this preview store connection?', 'Να αφαιρεθεί η σύνδεση αυτού του e-shop;' ) ); ?>');">
						<?php wp_nonce_field( 'polisis_action_disconnect' ); ?><input type="hidden" name="action" value="polisis_action_disconnect"><button type="submit" class="button button-secondary"><?php echo esc_html( $ui( 'Disconnect', 'Αποσύνδεση' ) ); ?></button>
					</form>
					<p class="polisis-action-preview-admin__eyebrow">POLISIS ACTION · PREVIEW MODE</p>
					<h1><?php echo esc_html( $ui( 'Explore your store’s action previews', 'Εξερευνήστε τα previews των actions του e-shop σας' ) ); ?></h1>
					<p><?php echo esc_html( $ui( 'Actions are shown in your own store, using its active theme and catalog products. No visitor-facing action is activated in Preview Mode.', 'Οι ενέργειες προβάλλονται στο δικό σας e-shop, με το ενεργό theme και τα προϊόντα του καταλόγου σας. Το Preview Mode δεν ενεργοποιεί actions για τους επισκέπτες.' ) ); ?></p>
			<?php else : ?>
			<h1><?php echo esc_html( $ui( 'Action previews', 'Προεπισκόπηση ενεργειών' ) ); ?></h1>
			<?php $this->render_admin_tabs( 'previews', true ); ?>
			<p><?php echo esc_html( $ui( 'See every action inside your own store. Previews use the active theme and real products; temporary cart items are removed automatically when you leave the preview.', 'Δείτε κάθε ενέργεια μέσα στο δικό σας e-shop. Τα previews χρησιμοποιούν το ενεργό theme και πραγματικά προϊόντα· τα προσωρινά στοιχεία καλαθιού αφαιρούνται αυτόματα μόλις φύγετε από το preview.' ) ); ?></p><?php endif; ?>
				<?php if ( $preview_mode ) : ?>
					<aside class="polisis-action-preview-admin__sales"><div><p class="polisis-action-preview-admin__eyebrow"><?php echo esc_html( $ui( 'READY TO ACTIVATE', 'ΕΤΟΙΜΟ ΓΙΑ ΕΝΕΡΓΟΠΟΙΗΣΗ' ) ); ?></p><h2><?php echo esc_html( $ui( 'Your store is Action-ready.', 'Το e-shop σας είναι Action-ready.' ) ); ?></h2><p><?php echo esc_html( $ui( 'Activate Polisis Action and start improving every visitor’s shopping journey automatically.', 'Ενεργοποιήστε το Polisis Action και ξεκινήστε να βελτιστοποιείτε αυτόματα την αγοραστική διαδρομή κάθε επισκέπτη.' ) ); ?></p><ul><li><?php echo esc_html( $ui( '✓ 20 smart actions', '✓ 20 έξυπνες ενέργειες' ) ); ?></li><li><?php echo esc_html( $ui( '✓ 9 touchpoints', '✓ 9 σημεία επαφής' ) ); ?></li><li><?php echo esc_html( $ui( '✓ Automatic product analysis', '✓ Αυτόματη ανάλυση προϊόντων' ) ); ?></li><li><?php echo esc_html( $ui( '✓ Real-time decisions', '✓ Αποφάσεις σε πραγματικό χρόνο' ) ); ?></li><li><?php echo esc_html( $ui( '✓ Continuous optimization', '✓ Συνεχής βελτιστοποίηση' ) ); ?></li></ul></div><div class="polisis-action-preview-admin__sales-actions"><?php if ( $purchase_url ) : ?><a class="button button-primary polisis-action-purchase-link" href="<?php echo esc_url( $purchase_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $ui( 'View plans and pricing', 'Δείτε τα πλάνα χρήσης και τιμές' ) ); ?> <span aria-hidden="true">↗</span></a><?php else : ?><span class="button button-primary disabled" aria-disabled="true"><?php echo esc_html( $ui( 'Purchases are temporarily unavailable', 'Η αγορά είναι προσωρινά μη διαθέσιμη' ) ); ?></span><?php endif; ?><a class="button button-secondary" href="<?php echo esc_url( $platform_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $ui( 'Explore the platform', 'Εξερευνήστε την πλατφόρμα' ) ); ?> <span aria-hidden="true">↗</span></a></div></aside><div class="polisis-action-preview-admin__section-heading"><span><?php echo esc_html( $ui( '20 AVAILABLE ACTIONS', '20 ΔΙΑΘΕΣΙΜΕΣ ΕΝΕΡΓΕΙΕΣ' ) ); ?></span><h2><?php echo esc_html( $ui( 'Try them in your store', 'Δοκιμάστε τες στο κατάστημά σας' ) ); ?></h2></div>
				<?php endif; ?>
			<div class="polisis-action-preview-admin__grid">
				<?php foreach ( $actions as $id => $action ) :
					$url = add_query_arg( array( 'polisis_action_preview' => '1', 'action_preview' => $id, 'action_preview_refresh' => wp_create_nonce( 'polisis-action-preview-' . $id ) ), home_url( '/' ) );
					?>
					<article class="polisis-action-preview-admin__card">
						<div class="polisis-action-preview-admin__id"><?php echo esc_html( $id ); ?></div>
						<h2><?php echo esc_html( $action[0] ); ?></h2>
						<p><strong><?php echo esc_html( $action[1] ); ?></strong><br><?php echo esc_html( $action[2] ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $ui( 'Open preview', 'Άνοιγμα preview' ) ); ?> <span aria-hidden="true">↗</span></a>
					</article>
				<?php endforeach; ?>
			</div>
				<?php if ( $preview_mode ) : ?></section><?php endif; ?>
		</div>
		<?php $this->print_admin_inline_style( <<<'POLISIS_ADMIN_CSS'
				.polisis-action-preview-admin{max-width:1180px}.polisis-action-preview-admin>p,.polisis-action-preview-admin__demo-card>p{max-width:820px;color:#526b84;font-size:14px;line-height:1.6}.polisis-action-preview-admin__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:16px;margin-top:18px}.polisis-action-preview-admin__card{position:relative;display:flex;min-height:176px;flex-direction:column;padding:20px;border:1px solid #d7e3ee;border-radius:12px;background:#fff;box-shadow:0 4px 16px rgba(29,57,87,.05)}.polisis-action-preview-admin__id{font-weight:800;color:#2375be;font-size:12px}.polisis-action-preview-admin__card h2{margin:8px 0 7px;color:#1d3045;font-size:17px;line-height:1.3}.polisis-action-preview-admin__card p{margin:0 0 18px;color:#646970;line-height:1.45}.polisis-action-preview-admin__card p strong{color:#1d3045}.polisis-action-preview-admin__card .button{align-self:flex-start;margin-top:auto}.polisis-action-preview-admin__card .button-primary,.polisis-action-preview-admin__card .button-primary:hover,.polisis-action-preview-admin__card .button-primary:focus{border-color:#3657ed!important;background:#3657ed!important;color:#fff!important}.polisis-action-preview-admin.is-demo{max-width:1260px;padding-top:34px}.polisis-action-preview-admin__demo-card{position:relative;padding:40px;border:1px solid #cfdeec;border-radius:20px;background:#f7fafc;box-shadow:0 16px 50px rgba(29,57,87,.09)}.polisis-action-preview-admin__disconnect{position:absolute;top:26px;right:26px;margin:0}.polisis-action-preview-admin__disconnect .button{margin:0;border-color:#c8d7e5!important;background:#fff!important;color:#536b84!important}.polisis-action-preview-admin__disconnect .button:hover,.polisis-action-preview-admin__disconnect .button:focus{border-color:#7da5cc!important;background:#edf5fd!important;color:#183b63!important}.polisis-action-preview-admin__demo-card h1{max-width:760px;margin:0;color:#18314d;font-size:34px;line-height:1.2}.polisis-action-preview-admin__eyebrow{margin:0 0 12px!important;color:#2375be!important;font-size:11px!important;font-weight:800;letter-spacing:.13em}.polisis-action-preview-admin__sales{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:30px;margin:28px 0 34px;padding:28px 30px;border:0;border-radius:16px;background:linear-gradient(125deg,#102f59 0%,#1f5795 100%);color:#d8e7f8;box-shadow:0 14px 38px rgba(17,47,83,.18)}.polisis-action-preview-admin__sales .polisis-action-preview-admin__eyebrow{color:#9fc8f5!important}.polisis-action-preview-admin__sales h2{margin:0 0 8px;color:#fff;font-size:27px}.polisis-action-preview-admin__sales p{max-width:760px;margin:0;font-size:15px;line-height:1.6}.polisis-action-preview-admin__sales ul{display:flex;flex-wrap:wrap;gap:8px 22px;margin:17px 0 0;padding:0;list-style:none;color:#cce2f7;font-size:12px;font-weight:600}.polisis-action-preview-admin__sales-actions{display:flex;width:250px;min-width:250px;max-width:250px;flex-direction:column;gap:9px}.polisis-action-preview-admin__sales-actions .button{display:flex!important;box-sizing:border-box!important;width:250px!important;min-width:250px!important;max-width:250px!important;height:62px!important;min-height:62px!important;max-height:62px!important;flex:0 0 62px!important;align-items:center;justify-content:center;margin:0!important;padding:0 15px!important;line-height:1.25!important;text-align:center}.polisis-action-preview-admin__sales-actions .button-primary,.polisis-action-preview-admin__sales-actions .button-primary:hover,.polisis-action-preview-admin__sales-actions .button-primary:focus{border-color:#3983f7!important;background:#3983f7!important;color:#fff!important}.polisis-action-preview-admin__sales-actions .button-secondary,.polisis-action-preview-admin__sales-actions .button-secondary:hover,.polisis-action-preview-admin__sales-actions .button-secondary:focus{border-color:rgba(255,255,255,.4)!important;background:rgba(255,255,255,.08)!important;color:#fff!important}.polisis-action-preview-admin__section-heading span{color:#2375be;font-size:10px;font-weight:800;letter-spacing:.12em}.polisis-action-preview-admin__section-heading h2{margin:5px 0 0;color:#18314d;font-size:22px}@media(max-width:780px){.polisis-action-preview-admin__demo-card{padding:26px}.polisis-action-preview-admin__disconnect{position:static;margin:0 0 20px}.polisis-action-preview-admin__demo-card h1{font-size:27px}.polisis-action-preview-admin__sales{grid-template-columns:1fr}.polisis-action-preview-admin__sales-actions{width:100%;min-width:0;max-width:none}.polisis-action-preview-admin__sales-actions .button{width:100%!important;min-width:0!important;max-width:none!important}}
			.polisis-action-preview-admin__card .button-primary,
			.polisis-action-preview-admin__sales-actions .button {
				transition: background-color .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
			}
			.polisis-action-preview-admin__card .button-primary:hover,
			.polisis-action-preview-admin__card .button-primary:focus {
				border-color: #2948cc !important;
				background: #2948cc !important;
				color: #fff !important;
				box-shadow: 0 6px 14px rgba(41,72,204,.25);
				transform: translateY(-1px);
			}
			.polisis-action-preview-admin__sales-actions .button-primary:hover,
			.polisis-action-preview-admin__sales-actions .button-primary:focus {
				border-color: #246edc !important;
				background: #246edc !important;
				color: #fff !important;
				box-shadow: 0 7px 16px rgba(5,24,54,.24);
				transform: translateY(-1px);
			}
			.polisis-action-preview-admin__sales-actions .button-secondary:hover,
			.polisis-action-preview-admin__sales-actions .button-secondary:focus {
				border-color: #fff !important;
				background: #fff !important;
				color: #173d69 !important;
				box-shadow: 0 7px 16px rgba(5,24,54,.2);
				transform: translateY(-1px);
			}

POLISIS_ADMIN_CSS
		); ?>
		<?php
	}

	private function settings(): array {
		$settings = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $settings ) ? $settings : array(), array(
			'api_base_url'  => '',
			'client_id'     => '',
			'client_secret' => '',
			'tracking_enabled' => false,
			'require_tracking_consent' => true,
		) );
	}

	/** Verifies the saved credentials against the Polisis API, never the site URL. */
	private function verify_platform_connection( array $settings ): void {
		$status = array( 'connected' => false, 'message' => $this->ui_text( 'Enter the API URL, Store client ID, and Store secret.', 'Συμπληρώστε το API URL, το Store client ID και το Store secret.' ) );
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) {
			update_option( self::CONNECTION_STATUS_OPTION, $status, false );
			return;
		}
		$payload = wp_json_encode( array( 'plugin_version' => self::VERSION ), JSON_UNESCAPED_SLASHES );
		$response = wp_remote_post( $settings['api_base_url'] . self::CONNECTION_VERIFY_API_PATH, array(
			'timeout' => 12,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		if ( is_wp_error( $response ) ) {
			$status['message'] = $response->get_error_message();
		} else {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( wp_remote_retrieve_response_code( $response ) >= 200 && wp_remote_retrieve_response_code( $response ) < 300 && is_array( $body ) && ( $body['ok'] ?? false ) === true ) {
				$status = array( 'connected' => true, 'message' => $this->ui_text( 'The platform confirmed the connection.', 'Η πλατφόρμα επιβεβαίωσε τη σύνδεση.' ), 'account_type' => strtoupper( sanitize_key( (string) ( $body['accountType'] ?? 'LIVE' ) ) ) );
			} else {
				$status['message'] = is_array( $body ) && ! empty( $body['error'] ) ? sanitize_text_field( (string) $body['error'] ) : $this->ui_text( 'The platform could not confirm the connection.', 'Η πλατφόρμα δεν επιβεβαίωσε τη σύνδεση.' );
				if ( 401 === wp_remote_retrieve_response_code( $response ) ) $status['reason'] = 'connection_revoked';
			}
		}
		update_option( self::CONNECTION_STATUS_OPTION, $status, false );
	}

	/**
	 * Every outgoing request has a new signed ID. The API accepts it exactly
	 * once, preventing a captured valid request from being replayed.
	 */
	private function api_request_headers( array $settings, string $payload ): array {
		$timestamp = (string) time();
		$request_id = wp_generate_uuid4();
		return array(
			'Content-Type' => 'application/json',
			'X-Polisis-Client-Id' => $settings['client_id'],
			'X-Polisis-Timestamp' => $timestamp,
			'X-Polisis-Request-Id' => $request_id,
			'X-Polisis-Signature' => hash_hmac( 'sha256', $timestamp . '.' . $request_id . '.' . $payload, $settings['client_secret'] ),
		);
	}

	/**
	 * Fetches translated copy for a preview from the saved catalogue language.
	 *
	 * This deliberately does not inspect the current WPML/Polylang page. A
	 * Company Admin is previewing the catalogue default, while live actions
	 * continue to prefer a concrete page-language signal when one exists.
	 */
	private function preview_action_copy( array $action ): array {
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) || empty( $action['id'] ) ) return array();
		$offer = is_array( $action['offer'] ?? null ) ? $action['offer'] : array();
		$cta = is_array( $action['cta'] ?? null ) ? $action['cta'] : array();
		$payload = wp_json_encode( array(
			'action_id' => (string) $action['id'],
			'gap' => isset( $action['gap'] ) ? (float) $action['gap'] : null,
			'threshold' => isset( $action['threshold'] ) ? (float) $action['threshold'] : null,
			'currency' => sanitize_text_field( html_entity_decode( (string) ( $action['currency'] ?? get_woocommerce_currency_symbol() ), ENT_QUOTES, get_bloginfo( 'charset' ) ) ),
			'product_name' => sanitize_text_field( (string) ( $action['productName'] ?? '' ) ),
			'saving' => isset( $action['saving'] ) ? (float) $action['saving'] : null,
			'regular_price' => isset( $action['regularPrice'] ) ? (float) $action['regularPrice'] : null,
			'current_price' => isset( $action['currentPrice'] ) ? (float) $action['currentPrice'] : null,
			'offer' => array(
				'amount' => isset( $offer['amount'] ) ? (float) $offer['amount'] : null,
				'duration_minutes' => isset( $offer['durationMinutes'] ) ? (int) $offer['durationMinutes'] : null,
			),
			'cta' => array( 'action' => sanitize_key( (string) ( $cta['action'] ?? '' ) ) ),
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $payload ) return array();
		$response = wp_remote_post( $settings['api_base_url'] . self::ACTION_PREVIEW_API_PATH, array(
			'timeout' => 5,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) return array();
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$copy = is_array( $body['copy'] ?? null ) ? $body['copy'] : array();
		$allowed_text_fields = array( 'title', 'body', 'summaryHint', 'dismissCta', 'applyingCta', 'retryCta', 'unavailableBody', 'appliedTitle', 'appliedBody', 'countdownLabel', 'personalizationLabel', 'resetCta', 'shippingLinkLabel', 'paymentLinkLabel', 'returnsLinkLabel' );
		$sanitized = array();
		foreach ( $allowed_text_fields as $field ) {
			if ( ! isset( $copy[ $field ] ) || ! is_string( $copy[ $field ] ) ) continue;
			$sanitized[ $field ] = sanitize_text_field( $copy[ $field ] );
		}
		if ( isset( $copy['cta'] ) && is_array( $copy['cta'] ) && isset( $copy['cta']['label'] ) && is_string( $copy['cta']['label'] ) ) {
			$sanitized['cta'] = array( 'label' => sanitize_text_field( $copy['cta']['label'] ) );
		}
		return $sanitized;
	}

	private function apply_preview_action_copy( array $action ): array {
		$copy = $this->preview_action_copy( $action );
		if ( ! $copy ) return $action;
		foreach ( array( 'title', 'body', 'summaryHint', 'dismissCta', 'applyingCta', 'retryCta', 'unavailableBody', 'countdownLabel', 'personalizationLabel', 'resetCta' ) as $field ) {
			if ( array_key_exists( $field, $copy ) ) $action[ $field ] = $copy[ $field ];
		}
		if ( isset( $copy['cta']['label'] ) && is_array( $action['cta'] ?? null ) ) $action['cta']['label'] = $copy['cta']['label'];
		if ( 'A9' === ( $action['id'] ?? '' ) && is_array( $action['links'] ?? null ) ) {
			$link_fields = array( 'shippingLinkLabel', 'paymentLinkLabel', 'returnsLinkLabel' );
			foreach ( $action['links'] as $index => $link ) {
				if ( isset( $copy[ $link_fields[ $index ] ?? '' ] ) && is_array( $link ) ) $action['links'][ $index ]['label'] = $copy[ $link_fields[ $index ] ];
			}
		}
		if ( 'A18' === ( $action['id'] ?? '' ) && ! empty( $action['offerApplied'] ) ) {
			if ( isset( $copy['appliedTitle'] ) ) $action['title'] = $copy['appliedTitle'];
			if ( isset( $copy['appliedBody'] ) ) $action['body'] = $copy['appliedBody'];
		}
		return $action;
	}

	private function preview_action(): ?array {
		$id = $this->requested_action_preview_id();
		if ( ! $id || ! $this->has_valid_action_preview_request( $id ) ) return null;
		$actions = array(
			'A1' => array( 'type' => 'showcase', 'title' => 'Ξεχωρίσαμε για εσένα', 'body' => 'Προτάσεις από την κατηγορία που εξερευνάτε.', 'cta' => 'Δείτε τις επιλογές' ),
			'A2' => array( 'type' => 'showcase', 'title' => 'Δείτε εναλλακτικές επιλογές', 'body' => 'Προτάσεις σχετικές με το προϊόν που εξετάζετε.', 'cta' => 'Δείτε τις επιλογές' ),
			'A3' => array( 'type' => 'showcase', 'title' => 'Ταιριάζουν στο καλάθι σας', 'body' => 'Συνδυάζονται με όσα έχετε επιλέξει.', 'cta' => 'Δείτε τις επιλογές' ),
			'A4' => array( 'type' => 'showcase', 'title' => 'Συχνά επιλέγονται μαζί', 'body' => 'Ιδέες που συμπληρώνουν την επιλογή σας.', 'cta' => 'Δείτε τις επιλογές' ),
			'A5' => array( 'type' => 'inline', 'title' => 'Μία πιο premium εναλλακτική', 'body' => 'Δείτε ένα πιο αναβαθμισμένο παρόμοιο προϊόν.', 'cta' => 'Δείτε την επιλογή' ),
			'A6' => array( 'type' => 'inline', 'title' => 'Μία πιο οικονομική εναλλακτική', 'body' => 'Δείτε ένα παρόμοιο προϊόν σε καλύτερη τιμή', 'cta' => 'Δείτε την επιλογή' ),
			'A7' => array( 'type' => 'banner', 'title' => 'Είστε κοντά στα δωρεάν μεταφορικά', 'body' => '', 'cta' => 'Δείτε το καλάθι' ),
			'A8' => array( 'type' => 'banner', 'title' => 'Έχετε ήδη έκπτωση στο καλάθι σας', 'body' => '', 'cta' => 'Δείτε την προσφορά' ),
			'A9' => array( 'type' => 'inline', 'title' => 'Χρήσιμες πληροφορίες για την παραγγελία σας', 'body' => 'Δείτε πώς θα παραλάβετε και τι ισχύει αν αλλάξετε γνώμη ή χρειαστείτε εκ των υστέρων βοήθεια.', 'cta' => '' ),
			'A10' => array( 'type' => 'inline', 'title' => 'Περιορισμένη διαθεσιμότητα', 'body' => 'Το προϊόν είναι διαθέσιμο, αλλά τα διαθέσιμα τεμάχια είναι περιορισμένα. Προσθέστε το στο καλάθι για να συνεχίσετε την παραγγελία σας.', 'cta' => 'Προσθήκη στο καλάθι' ),
			'A11' => array( 'type' => 'modal', 'title' => 'Οι επιλογές σας παραμένουν στο καλάθι', 'body' => 'Μπορείτε να επιστρέψετε όταν είστε έτοιμοι και να συνεχίσετε την παραγγελία σας.', 'cta' => 'Συνέχεια στο checkout' ),
			'A12' => array( 'type' => 'inline', 'title' => 'Συνέχεια στην παραγγελία', 'body' => 'Στο επόμενο βήμα θα ελέγξετε τα στοιχεία της παραγγελίας σας πριν την ολοκλήρωση.', 'cta' => '' ),
			'A13' => array( 'type' => 'showcase', 'title' => 'Δημοφιλείς επιλογές στην κατηγορία', 'body' => 'Προϊόντα που επιλέγουν συχνά οι πελάτες του καταστήματος.', 'cta' => 'Δείτε τις επιλογές' ),
			'A14' => array( 'type' => 'corner', 'title' => 'Συνεχίστε από εκεί που μείνατε', 'body' => 'Οι πρόσφατες επιλογές σας είναι εδώ για να τις ξαναδείτε.', 'cta' => 'Δείτε ξανά το προϊόν' ),
			'A15' => array( 'type' => 'not-found-recovery', 'title' => 'Η σελίδα δεν είναι διαθέσιμη', 'body' => 'Ίσως το προϊόν μετακινήθηκε ή δεν είναι πλέον διαθέσιμο. Δείτε επιλογές που μπορεί να σας ενδιαφέρουν.', 'cta' => 'Δείτε το κατάστημα' ),
			'A16' => array( 'type' => 'ranking', 'title' => 'Εξατομικευμένη ταξινόμηση', 'body' => 'Η σειρά προσαρμόζεται διακριτικά στα ενδιαφέροντά σας.', 'cta' => 'Επαναφορά' ),
			'A17' => array( 'type' => 'ranking', 'title' => 'Εξατομικευμένη σειρά αναζήτησης', 'body' => 'Τα αποτελέσματα οργανώνονται με βάση την αναζήτησή σας.', 'cta' => 'Επαναφορά' ),
			'A18' => array( 'type' => 'modal', 'title' => 'Έχετε προσωπική έκπτωση 10%', 'body' => 'Ενεργοποιήστε την έκπτωση απευθείας στο καλάθι σας. Ισχύει για 15 λεπτά και για ορισμένα προϊόντα.', 'cta' => 'Ενεργοποίηση 10% έκπτωσης' ),
			'A19' => array( 'type' => 'related-products', 'title' => '', 'body' => '', 'cta' => '' ),
			'A20' => array( 'type' => 'assisted-discovery', 'title' => 'Επιλογές που ίσως σας ταιριάζουν', 'body' => 'Ξεχωρίσαμε μερικά προϊόντα με βάση όσα εξερευνάτε.', 'cta' => 'Δείτε τις προτάσεις' ),
		);
		if ( ! isset( $actions[ $id ] ) ) return null;
		$action = array_merge( array( 'id' => $id ), $actions[ $id ] );
		$channels = array( 'A1' => 'inline', 'A2' => 'inline', 'A3' => 'cart', 'A4' => 'cart', 'A5' => 'inline', 'A6' => 'inline', 'A7' => 'cart', 'A8' => 'banner', 'A9' => 'inline', 'A10' => 'inline', 'A11' => 'popup', 'A12' => 'cart', 'A13' => 'inline', 'A14' => 'slide-in', 'A15' => 'inline', 'A16' => 'catalog-ranking', 'A17' => 'search-ranking', 'A18' => 'popup', 'A19' => 'related-products', 'A20' => 'slide-in' );
		$action['channel'] = $channels[ $id ] ?? 'inline';
		$action['placement'] = $this->current_page_type();
		$action['cta'] = array( 'label' => (string) $action['cta'], 'action' => 'open' );
		if ( $id === 'A11' ) {
			$action['cta'] = array( 'label' => 'Συνέχεια στο checkout', 'action' => 'checkout' );
		}
		if ( $id === 'A18' ) {
			$action['offer'] = array( 'type' => 'percent', 'amount' => 10, 'durationMinutes' => 15 );
			$expires_at = $this->active_preview_offer_expiry();
			if ( $expires_at ) {
				$action['offerApplied'] = true;
				$action['expiresAt'] = $expires_at;
				$action['channel'] = 'slide-in';
				$action['title'] = 'Η έκπτωσή σου εφαρμόστηκε';
				$action['body'] = 'Η επιπλέον έκπτωση 10% εφαρμόστηκε στο προϊόν του preview καλαθιού.';
			} else {
				$action['previewOffer'] = true;
			}
		}
		if ( $id === 'A7' ) {
			$current_total = function_exists( 'WC' ) && WC()->cart ? (float) WC()->cart->get_displayed_subtotal() : 0;
			$threshold = $this->preview_free_shipping_threshold( $current_total );
			$gap = max( 0.01, $threshold - $current_total );
			$action['body'] = sprintf( 'Απομένουν %s € για να φτάσετε το όριο δωρεάν μεταφορικών.', number_format_i18n( $gap, 2 ) );
			$action['summaryHint'] = sprintf( 'Το καλάθι σας: %1$s € · Όριο: %2$s €', number_format_i18n( $current_total, 2 ), number_format_i18n( $threshold, 2 ) );
			$action['gap'] = $gap;
			$action['threshold'] = $threshold;
			$action['currency'] = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, get_bloginfo( 'charset' ) );
		}
		if ( $id === 'A8' ) {
			$sale_products = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'on_sale' => true, 'limit' => 1, 'orderby' => 'rand', 'return' => 'objects' ) ) : array();
			$product = $sale_products[0] ?? null;
			if ( $product instanceof WC_Product && $product->get_regular_price() !== '' && (float) $product->get_regular_price() > (float) $product->get_price() ) {
				$product_name = $product->get_name();
				$current_price = (float) $product->get_price();
				$regular_price = (float) $product->get_regular_price();
			} else {
				$product_names = array( 'Γυναικεία μπλούζα', 'Αθλητικό παπούτσι', 'Καλοκαιρινό φόρεμα' );
				$product_name = $product_names[ array_rand( $product_names ) ];
				$current_price = wp_rand( 3500, 7900 ) / 100;
				$regular_price = $current_price + ( wp_rand( 800, 2400 ) / 100 );
			}
			$saving = $regular_price - $current_price;
			$action['body'] = sprintf( 'Το «%1$s» είναι ήδη σε προσφορά — κερδίζετε %2$s €.', $product_name, number_format_i18n( $saving, 2 ) );
			$action['summaryHint'] = sprintf( 'Από %1$s € τώρα %2$s €.', number_format_i18n( $regular_price, 2 ), number_format_i18n( $current_price, 2 ) );
			$action['saving'] = $saving;
			$action['currency'] = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, get_bloginfo( 'charset' ) );
			$action['productName'] = $product_name;
			$action['regularPrice'] = $regular_price;
			$action['currentPrice'] = $current_price;
		}
		if ( $id === 'A9' ) {
			$action['links'] = array(
				array( 'label' => 'Τρόποι αποστολής', 'url' => '#' ),
				array( 'label' => 'Τρόποι πληρωμής', 'url' => '#' ),
				array( 'label' => 'Πολιτική επιστροφών', 'url' => '#' ),
			);
		}
		if ( $id === 'A14' || $id === 'A15' ) $action['products'] = $this->preview_products();
		if ( $id === 'A19' ) $action['rankedProductIds'] = array_map( 'strval', $this->preview_related_product_ids() );
		return $this->apply_preview_action_copy( $action );
	}

	private function preview_related_product_ids(): array {
		if ( ! function_exists( 'wc_get_products' ) ) return array();
		$products = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 4, 'orderby' => 'rand', 'return' => 'objects' ) );
		return array_values( array_filter( array_map( static fn( $product ) => $product instanceof WC_Product && $product->is_visible() ? $product->get_id() : 0, $products ) ) );
	}

	private function preview_products(): array {
		if ( ! function_exists( 'wc_get_products' ) ) return array();
		$products = wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 4, 'orderby' => 'rand', 'return' => 'objects' ) );
		return array_values( array_filter( array_map( static function ( $product ) {
			if ( ! $product instanceof WC_Product || ! $product->is_visible() || $product->get_price() === '' ) return null;
			return array(
				'id' => (string) $product->get_id(),
				'name' => $product->get_name(),
				'url' => get_permalink( $product->get_id() ),
				'imageUrl' => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ),
				'price' => (string) $product->get_price(),
				'currency' => get_woocommerce_currency(),
			);
		}, $products ) ) );
	}

	/** Returns the shop's configured free-shipping threshold when available. */
	private function preview_free_shipping_threshold( float $current_total ): float {
		$thresholds = array();
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
				foreach ( $zone['shipping_methods'] ?? array() as $method ) {
					if ( 'free_shipping' !== ( $method->id ?? '' ) ) continue;
					$minimum = isset( $method->min_amount ) ? (float) $method->min_amount : 0;
					if ( $minimum > $current_total ) $thresholds[] = $minimum;
				}
			}
		}
		return $thresholds ? min( $thresholds ) : max( $current_total + 10, 10 );
	}

	private function active_preview_offer_expiry(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) return '';
		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_meta( '_polisis_action_preview', true ) ) continue;
			$expires = $coupon->get_date_expires();
			if ( $expires && $expires->getTimestamp() > time() ) return gmdate( DATE_ATOM, $expires->getTimestamp() );
		}
		return '';
	}

	public function enqueue_tracker(): void {
		$this->remove_expired_personal_offers();
		$preview_action = $this->preview_action();
		if ( is_admin() ) {
			return;
		}
		$tracking_enabled    = ! empty( $this->settings()['tracking_enabled'] );
		$has_tracking_consent = $tracking_enabled && $this->can_track_behavior();
		if ( ! $preview_action && ! $tracking_enabled ) {
			return;
		}
		if ( ! $preview_action ) {
			$this->enqueue_consent_bridge( $has_tracking_consent );
		}
		if ( ! $has_tracking_consent && ! $preview_action ) {
			return;
		}

		// Version the tracker from its file modification time so a text-only
		// action update is never masked by a browser's cached script.
		$tracker_asset   = plugin_dir_path( __FILE__ ) . 'assets/action-tracker.js';
		$tracker_version = self::VERSION;
		if ( file_exists( $tracker_asset ) ) {
			$tracker_version .= '.' . (string) filemtime( $tracker_asset );
		}

		wp_enqueue_script(
			'polisis-action-placement-adapters',
			plugins_url( 'assets/related-placement-adapters.js', __FILE__ ),
			array(),
			self::VERSION,
			true
		);
		wp_enqueue_script(
			'polisis-action-tracker',
			plugins_url( 'assets/action-tracker.js', __FILE__ ),
			$preview_action
				? array( 'jquery', 'polisis-action-placement-adapters' )
				: array( 'jquery', 'polisis-action-placement-adapters', 'polisis-action-consent-bridge' ),
			$tracker_version,
			true
		);
		wp_register_style( 'polisis-action-actions', false, array(), self::VERSION );
		wp_enqueue_style( 'polisis-action-actions' );
		wp_add_inline_style( 'polisis-action-actions', $this->product_image_showcase_style() );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-reassurance{display:flex;align-items:flex-start;gap:12px;margin:16px 0;padding:14px 16px;border:1px solid #d9e5f2;border-radius:10px;background:#f8fbff;color:#35506f;font:inherit}.polisis-action-reassurance__main{flex:1;min-width:0}.polisis-action-reassurance strong{display:block;margin:0 26px 4px 0;color:#294766;font-size:14px}.polisis-action-reassurance p{margin:0;color:#607790;font-size:13px;line-height:1.45}.polisis-action-reassurance__details{margin-top:8px;padding-left:10px;border-left:2px solid #d5e5f5}.polisis-action-reassurance__details p+p{margin-top:5px}.polisis-action-reassurance__details b{color:#486987}.polisis-action-reassurance__links{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}.polisis-action-reassurance__links a{color:#216ac4;font-size:12px;font-weight:700;text-decoration:none}.polisis-action-reassurance__links a:hover{text-decoration:underline}.polisis-action-reassurance__dismiss{padding:0;border:0;color:#6f8297;background:transparent;font-size:20px;line-height:1;cursor:pointer}.polisis-action-continuation{position:fixed;z-index:99999;right:20px;bottom:20px;width:min(340px,calc(100vw - 32px));padding:15px 16px;border:1px solid #cfe4d7;border-radius:12px;background:#fff;box-shadow:0 14px 34px rgba(28,68,46,.16);color:#315244;font:inherit}.polisis-action-continuation.is-embedded{position:relative;right:auto;bottom:auto;width:auto;margin:16px 0}.polisis-action-continuation strong{display:block;margin:0 22px 5px 0;color:#28704c;font-size:14px}.polisis-action-continuation p{margin:0;color:#5f786c;font-size:13px;line-height:1.45}.polisis-action-continuation__cta{display:inline-block;margin-top:11px;padding:8px 10px;border-radius:7px;color:#fff!important;background:#28704c;font-size:12px;font-weight:700;text-decoration:none}.polisis-action-continuation__dismiss{position:absolute;top:10px;right:10px;padding:0;border:0;color:#6f8297;background:transparent;font-size:19px;line-height:1;cursor:pointer}.polisis-action-recommendations{margin:24px 0;padding:18px;border:1px solid #dce7f2;border-radius:12px;background:#fbfdff;color:#35506f;font:inherit}.polisis-action-recommendations h2{margin:0;color:#294766;font-size:17px}.polisis-action-recommendations>p{margin:5px 0 14px;color:#687e96;font-size:13px}.polisis-action-recommendations__grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.polisis-action-recommendations__item{display:block;overflow:hidden;border:1px solid #e0e8f0;border-radius:9px;color:#35506f;background:#fff;text-decoration:none}.polisis-action-recommendations__item img{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;background:#f2f5f8}.polisis-action-recommendations__item span{display:block;padding:9px 9px 2px;font-size:12px;font-weight:700;line-height:1.35}.polisis-action-recommendations__item small{display:block;padding:0 9px 10px;color:#5f8a70;font-size:12px;font-weight:700}@media(max-width:720px){.polisis-action-recommendations__grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.polisis-action-reassurance{gap:8px;padding:12px}.polisis-action-reassurance strong{font-size:13px}.polisis-action-continuation{right:16px;bottom:16px}.polisis-action-continuation.is-embedded{right:auto;bottom:auto}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-shipping-progress{position:fixed;z-index:99999;right:20px;bottom:20px;width:min(360px,calc(100vw - 32px));padding:14px 16px;border:1px solid #dce7f2;border-radius:8px;background:#fbfdff;box-shadow:none;color:#1f2937;font:inherit}.polisis-action-shipping-progress.is-embedded{position:relative;right:auto;bottom:auto;width:auto;margin:16px 0}.polisis-action-shipping-progress strong{display:block;margin-bottom:5px;color:#111827;font:inherit;font-weight:700}.polisis-action-shipping-progress p{margin:0;color:#1f2937;font:inherit;font-weight:500;line-height:1.45;opacity:1}.polisis-action-shipping-progress small{display:block;margin-top:7px;color:#475569;font:inherit;font-size:.86em;line-height:1.45;opacity:1}.polisis-action-emphasized-amount{color:#111827!important;font-weight:800!important;font-variant-numeric:tabular-nums}@media(max-width:480px){.polisis-action-shipping-progress{right:16px;bottom:16px}.polisis-action-shipping-progress.is-embedded{right:auto;bottom:auto}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-promotion-message{position:fixed;z-index:99999;top:0;right:0;left:0;padding:12px 48px 12px 20px;border-bottom:1px solid #edd8a3;background:#fff8e6;box-shadow:0 4px 16px rgba(86,61,10,.12);color:#5f4914;font:inherit;text-align:center}.polisis-action-promotion-message.is-slide-in{top:auto;right:20px;bottom:20px;left:auto;width:min(360px,calc(100vw - 32px));padding:15px 38px 15px 16px;border:1px solid #edd8a3;border-radius:12px;text-align:left;box-shadow:0 14px 34px rgba(86,61,10,.16)}.polisis-action-promotion-message--cart-sale{border-color:#d6e2ef;background:#f6faff;color:#1f2937}.polisis-action-promotion-message--cart-sale strong{color:#111827!important;font-weight:700!important}.polisis-action-promotion-message--cart-sale p{color:#1f2937!important;font-weight:500!important}.polisis-action-promotion-message--cart-sale small{color:#475569!important;font-weight:500!important}.polisis-action-promotion-message--cart-sale .polisis-action-promotion-message__dismiss{color:#475569!important}.polisis-action-promotion-message--personal-offer{border-color:#d7e4ee;background:#f4f8fb;box-shadow:0 14px 34px rgba(39,71,99,.13);color:#38536d}.polisis-action-promotion-message--personal-offer strong{color:#294766}.polisis-action-promotion-message--personal-offer p{color:#607790}.polisis-action-promotion-message--personal-offer .polisis-action-promotion-message__dismiss{color:#6f8297}.polisis-action-promotion-message strong{display:block;margin-bottom:3px;color:#765b12;font-size:14px}.polisis-action-promotion-message p{margin:0;color:#715e2a;font-size:13px;line-height:1.45}.polisis-action-promotion-message small{display:block;margin-top:5px;color:#8a7438;font-size:12px}.polisis-action-promotion-message__dismiss{position:absolute;top:8px;right:14px;padding:0;border:0;background:transparent;color:#7c6b42;font-size:21px;line-height:1;cursor:pointer}@media(max-width:480px){.polisis-action-promotion-message{padding-left:14px;text-align:left}.polisis-action-promotion-message.is-slide-in{right:16px;bottom:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-personal-offer{position:fixed;z-index:100000;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(28,42,58,.28);backdrop-filter:blur(1.5px);font:inherit}.polisis-action-personal-offer__card{position:relative;width:min(390px,100%);padding:21px 42px 19px 22px;border:1px solid #d7e3ef;border-radius:12px;background:#fff;box-shadow:0 18px 44px rgba(20,42,65,.18);color:#35506f}.polisis-action-personal-offer__card strong{display:block;margin-bottom:5px;color:#294766;font-size:16px}.polisis-action-personal-offer__card p{margin:0;color:#607790;font-size:13px;line-height:1.48}.polisis-action-personal-offer__apply{display:inline-block;margin-top:15px;padding:9px 12px;border:1px solid #28704c;border-radius:7px;background:#28704c;color:#fff;font:inherit;font-size:12px;font-weight:700;line-height:1.2;cursor:pointer}.polisis-action-personal-offer__apply:disabled{cursor:wait;opacity:.68}.polisis-action-personal-offer__dismiss{position:absolute;top:10px;right:13px;padding:0;border:0;background:transparent;color:#6f8297;font-size:20px;line-height:1;cursor:pointer}@media(max-width:480px){.polisis-action-personal-offer{padding:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-personal-offer__countdown{display:flex;align-items:center;gap:8px;margin:13px 0 0!important;padding:9px 10px;border:1px solid #dce7f2;border-radius:8px;background:#f8fbff;color:#607790;font-size:12px!important;font-weight:700;line-height:1.2!important}.polisis-action-personal-offer__countdown strong{margin:0!important;color:#28704c!important;font-size:16px!important;font-variant-numeric:tabular-nums}.polisis-action-promotion-message .polisis-action-personal-offer__countdown{margin-top:10px!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-promotion-message.is-embedded{position:relative;top:auto;right:auto;bottom:auto;left:auto;width:auto;margin:10px 0;padding:0;border:0;background:transparent;box-shadow:none;text-align:left}.polisis-action-promotion-message.is-embedded .polisis-action-personal-offer__countdown{display:flex;margin:0!important;padding:0;border:0;border-radius:0;background:transparent;color:#7c6b42;font-size:12px!important;font-weight:400;gap:5px}.polisis-action-promotion-message.is-embedded .polisis-action-personal-offer__countdown strong{color:#7c6b42!important;font-size:12px!important;font-weight:600}.polisis-action-promotion-message.is-checkout-embedded{margin-left:24px;margin-right:24px}@media(max-width:480px){.polisis-action-promotion-message.is-checkout-embedded{margin-left:16px;margin-right:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-low-stock{margin:12px 0;padding:10px 12px;border:1px solid #ecdcc7;border-radius:8px;background:#fffdf9;color:#5d5143;font:inherit}.polisis-action-low-stock strong{display:block;margin-bottom:3px;color:#765b32;font-size:14px}.polisis-action-low-stock p{margin:0;color:#695d4e;font-size:13px;line-height:1.4}.polisis-action-low-stock small{display:block;margin-top:5px;color:#807361;font-size:12px}.polisis-action-low-stock.is-banner{position:fixed;z-index:99999;right:20px;bottom:20px;width:min(360px,calc(100vw - 32px));margin:0;box-shadow:0 10px 24px rgba(86,61,10,.10)}@media(max-width:480px){.polisis-action-low-stock.is-banner{right:16px;bottom:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-rescue{position:fixed;z-index:99999;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(28,42,58,.28);backdrop-filter:blur(1.5px);font:inherit}.polisis-action-rescue__card{position:relative;width:min(390px,100%);padding:21px 42px 19px 22px;border:1px solid #d7e3ef;border-radius:12px;background:#fff;box-shadow:0 18px 44px rgba(20,42,65,.18);color:#35506f}.polisis-action-rescue__card strong{display:block;margin-bottom:5px;color:#294766;font-size:16px}.polisis-action-rescue__card p{margin:0;color:#607790;font-size:13px;line-height:1.48}.polisis-action-rescue__card small{display:block;margin-top:9px;color:#7890a6;font-size:12px;line-height:1.4}.polisis-action-rescue__actions{display:flex;align-items:center;gap:12px;margin-top:15px}.polisis-action-rescue__cta{display:inline-block;padding:9px 12px;border:1px solid #294766;border-radius:7px;background:#294766;color:#fff!important;font-size:12px;font-weight:700;line-height:1.2;text-decoration:none;cursor:pointer}.polisis-action-rescue__secondary{padding:0;border:0;background:transparent;color:#607790;font:inherit;font-size:12px;text-decoration:underline;cursor:pointer}.polisis-action-rescue__dismiss{position:absolute;top:10px;right:13px;padding:0;border:0;background:transparent;color:#6f8297;font-size:20px;line-height:1;cursor:pointer}.polisis-action-rescue.is-slide-in{inset:auto;right:20px;bottom:20px;display:block;width:min(370px,calc(100vw - 32px));padding:0;background:transparent;backdrop-filter:none}.polisis-action-rescue.is-slide-in .polisis-action-rescue__card{padding:18px 40px 17px 18px;box-shadow:0 14px 34px rgba(20,42,65,.15)}.polisis-action-rescue.is-slide-in .polisis-action-rescue__card strong{font-size:15px}@media(max-width:480px){.polisis-action-rescue{padding:16px}.polisis-action-rescue.is-slide-in{right:16px;bottom:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-revisit-reminder{position:fixed;z-index:99999;right:20px;bottom:20px;width:min(350px,calc(100vw - 32px));padding:16px 40px 16px 16px;border:1px solid #d7e3ef;border-radius:12px;background:#fff;box-shadow:0 14px 34px rgba(20,42,65,.16);color:#35506f;font:inherit}.polisis-action-revisit-reminder strong{display:block;margin-bottom:4px;color:#294766;font-size:14px}.polisis-action-revisit-reminder p{margin:0;color:#607790;font-size:13px;line-height:1.45}.polisis-action-revisit-reminder a{display:inline-block;margin-top:10px;color:#216ac4;font-size:13px;font-weight:700;text-decoration:none}.polisis-action-revisit-reminder a:hover{text-decoration:underline}.polisis-action-revisit-reminder__dismiss{position:absolute;top:9px;right:12px;padding:0;border:0;background:transparent;color:#6f8297;font-size:20px;line-height:1;cursor:pointer}@media(max-width:480px){.polisis-action-revisit-reminder{right:16px;bottom:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-assisted-discovery{position:fixed;z-index:99999;right:20px;bottom:20px;width:min(320px,calc(100vw - 32px));padding:13px 36px 13px 15px;border:1px solid #dce7f2;border-left:3px solid #9bb8d2;border-radius:10px;background:#fff;box-shadow:0 10px 25px rgba(20,42,65,.12);color:#35506f;font:inherit}.polisis-action-assisted-discovery strong{display:block;margin:0 0 3px;color:#294766;font-size:14px}.polisis-action-assisted-discovery p{margin:0;color:#607790;font-size:12px;line-height:1.45}.polisis-action-assisted-discovery__cta{margin-top:10px;padding:8px 10px;border:1px solid #28704c;border-radius:7px;background:#28704c;color:#fff;font:700 12px/1.2 inherit;cursor:pointer}.polisis-action-assisted-discovery__dismiss{position:absolute;top:9px;right:12px;padding:0;border:0;background:transparent;color:#6f8297;font-size:19px;line-height:1;cursor:pointer}@media(max-width:480px){.polisis-action-assisted-discovery{right:16px;bottom:16px}}' );
		// Themes often apply high-specificity button dimensions and positioning.
		// Keep all floating close controls isolated from those global rules.
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-continuation__dismiss,.polisis-action-promotion-message__dismiss,.polisis-action-personal-offer__dismiss,.polisis-action-rescue__dismiss,.polisis-action-revisit-reminder__dismiss,.polisis-action-assisted-discovery__dismiss{position:absolute!important;top:8px!important;right:10px!important;bottom:auto!important;left:auto!important;display:grid!important;place-items:center!important;width:28px!important;min-width:28px!important;max-width:28px!important;height:28px!important;min-height:28px!important;max-height:28px!important;margin:0!important;padding:0!important;border:0!important;border-radius:50%!important;background:transparent!important;background-color:transparent!important;box-shadow:none!important;color:#6f8297!important;font:400 20px/1 system-ui,sans-serif!important;letter-spacing:0!important;text-align:center!important;text-indent:0!important;text-transform:none!important;transform:none!important;appearance:none!important;-webkit-appearance:none!important;cursor:pointer!important}.polisis-action-continuation__dismiss::before,.polisis-action-continuation__dismiss::after,.polisis-action-promotion-message__dismiss::before,.polisis-action-promotion-message__dismiss::after,.polisis-action-personal-offer__dismiss::before,.polisis-action-personal-offer__dismiss::after,.polisis-action-rescue__dismiss::before,.polisis-action-rescue__dismiss::after,.polisis-action-revisit-reminder__dismiss::before,.polisis-action-revisit-reminder__dismiss::after,.polisis-action-assisted-discovery__dismiss::before,.polisis-action-assisted-discovery__dismiss::after{display:none!important;content:none!important}.polisis-action-reassurance__dismiss{position:static!important;display:grid!important;flex:0 0 28px!important;place-items:center!important;width:28px!important;min-width:28px!important;max-width:28px!important;height:28px!important;min-height:28px!important;max-height:28px!important;margin:0!important;padding:0!important;border:0!important;border-radius:50%!important;background:transparent!important;box-shadow:none!important;color:#6f8297!important;font:400 20px/1 system-ui,sans-serif!important;transform:none!important;appearance:none!important;-webkit-appearance:none!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-catalog-ranking{display:inline-flex;float:right;align-items:center;gap:6px;min-height:38px;margin:0 12px 12px 0;color:#718094;font:inherit;font-size:12px;white-space:nowrap}.polisis-action-catalog-ranking.is-page-anchored{position:absolute;z-index:100;display:inline-flex;float:none;margin:0}.polisis-action-catalog-ranking span{font-weight:600}.polisis-action-catalog-ranking span:after{content:"·";margin-left:6px;color:#a8b3bf}.polisis-action-catalog-ranking button{padding:0;border:0;background:transparent;color:#718094;font:inherit;font-size:12px;text-decoration:underline;cursor:pointer}.polisis-action-catalog-ranking button:hover{color:#355f8a}@media(max-width:720px){.polisis-action-catalog-ranking{float:none;justify-content:flex-end;margin:0 0 8px}.polisis-action-catalog-ranking.is-page-anchored{position:absolute;margin:0}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-related-personalization{display:flex;align-items:center;gap:6px;margin:0 0 10px;color:#718094;font:inherit;font-size:12px}.polisis-action-related-personalization span{font-weight:600}.polisis-action-related-personalization span:after{content:"·";margin-left:6px;color:#a8b3bf}.polisis-action-related-personalization button{padding:0;border:0;background:transparent;color:#718094;font:inherit;font-size:12px;text-decoration:underline;cursor:pointer}.polisis-action-related-personalization button:hover{color:#355f8a}' );
		wp_add_inline_style( 'polisis-action-actions', '[data-polisis-action-adapter="woodmart-carousel"]>.polisis-action-related-personalization{width:100%;margin:0 0 12px}[data-polisis-action-adapter="woodmart-carousel"] .wd-carousel-wrap>.wd-carousel-item>.wd-product{height:100%}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-recommendations h2{font-weight:700}.polisis-action-recommendations__grid,.polisis-action-preview-showcase__grid{grid-template-columns:repeat(3,minmax(0,1fr))}.polisis-action-recommendations .polisis-action-recommendations__item span{font-size:16px;font-weight:400}.polisis-action-recommendations .polisis-action-recommendations__item small{color:#000}.polisis-action-alternative-products .polisis-action-recommendations__item span{font-size:14px}.polisis-action-alternative-products .polisis-action-recommendations__item small{font-weight:400}.polisis-action-cart-complementary .polisis-action-recommendations__grid,.polisis-action-cart-bundle .polisis-action-recommendations__grid{grid-template-columns:1fr;gap:10px}.polisis-action-cart-complementary .polisis-action-recommendations__item,.polisis-action-cart-complementary .polisis-action-recommendations__item:hover,.polisis-action-cart-bundle .polisis-action-recommendations__item,.polisis-action-cart-bundle .polisis-action-recommendations__item:hover{display:grid;grid-template-columns:92px minmax(0,1fr);grid-template-rows:auto auto;align-items:center;text-decoration:none!important}.polisis-action-cart-complementary .polisis-action-recommendations__item img,.polisis-action-cart-bundle .polisis-action-recommendations__item img{grid-row:1 / span 2;width:92px;height:92px;aspect-ratio:auto}.polisis-action-cart-complementary .polisis-action-recommendations__item span,.polisis-action-cart-bundle .polisis-action-recommendations__item span{align-self:end;padding:0 12px;font-size:15px;text-decoration:none!important}.polisis-action-cart-complementary .polisis-action-recommendations__item small,.polisis-action-cart-bundle .polisis-action-recommendations__item small{align-self:start;padding:3px 12px 0;text-decoration:none!important}.polisis-action-preview-showcase__item b{font-size:16px;font-weight:400}.polisis-action-preview-showcase__item span{color:#000}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-cart-complementary .polisis-action-recommendations__item,.polisis-action-cart-complementary .polisis-action-recommendations__item:hover,.polisis-action-cart-bundle .polisis-action-recommendations__item,.polisis-action-cart-bundle .polisis-action-recommendations__item:hover{grid-template-rows:auto auto}.polisis-action-cart-complementary .polisis-action-recommendations__item img,.polisis-action-cart-bundle .polisis-action-recommendations__item img{grid-row:1 / span 2}.polisis-action-cart-complementary .polisis-action-recommendations__item span,.polisis-action-cart-complementary .polisis-action-recommendations__item small,.polisis-action-cart-bundle .polisis-action-recommendations__item span,.polisis-action-cart-bundle .polisis-action-recommendations__item small{padding-right:12px}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-premium-alternative .polisis-action-recommendations__grid,.polisis-action-budget-alternative .polisis-action-recommendations__grid{grid-template-columns:1fr;gap:10px}.polisis-action-premium-alternative .polisis-action-recommendations__item,.polisis-action-premium-alternative .polisis-action-recommendations__item:hover,.polisis-action-budget-alternative .polisis-action-recommendations__item,.polisis-action-budget-alternative .polisis-action-recommendations__item:hover{display:grid;grid-template-columns:112px minmax(0,1fr);grid-template-rows:auto auto;align-items:center;text-decoration:none!important}.polisis-action-premium-alternative .polisis-action-recommendations__item img,.polisis-action-budget-alternative .polisis-action-recommendations__item img{grid-row:1 / span 2;width:112px;height:112px;aspect-ratio:auto}.polisis-action-premium-alternative .polisis-action-recommendations__item span,.polisis-action-budget-alternative .polisis-action-recommendations__item span{align-self:end;padding:0 12px;font-size:15px;text-decoration:none!important}.polisis-action-premium-alternative .polisis-action-recommendations__item small,.polisis-action-budget-alternative .polisis-action-recommendations__item small{align-self:start;padding:3px 12px 0;text-decoration:none!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-full-showcase .polisis-action-recommendations__grid{grid-template-columns:repeat(4,minmax(0,1fr))}@media(max-width:720px){.polisis-action-full-showcase .polisis-action-recommendations__grid{grid-template-columns:repeat(2,minmax(0,1fr))}}' );
		// The fallback is used when a theme has no native related-products grid.
		// Themes may turn .products into a block list, so scope a resilient grid to
		// our own section only. Native related grids retain their theme markup.
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-related-fallback{clear:both;display:flow-root;width:100%;box-sizing:border-box}.polisis-action-related-fallback>.products{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:18px!important;width:100%!important;margin:0!important;padding:0!important;list-style:none!important}.polisis-action-related-fallback>.products>.product{display:block!important;float:none!important;width:auto!important;min-width:0!important;height:auto!important;margin:0!important;padding:0!important;position:relative!important;left:auto!important;top:auto!important;transform:none!important}@media(max-width:960px){.polisis-action-related-fallback>.products{grid-template-columns:repeat(3,minmax(0,1fr))!important}}@media(max-width:720px){.polisis-action-related-fallback>.products{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important}}@media(max-width:440px){.polisis-action-related-fallback>.products{grid-template-columns:1fr!important}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-catalog-showcase{clear:both;display:flow-root;position:relative;z-index:1;width:100%;box-sizing:border-box}.thim-product-grid.polisis-action-catalog-controls-context{position:relative}.polisis-action-managed-product-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));gap:30px;position:relative!important;width:100%!important;height:auto!important;margin:0!important;overflow:visible!important;opacity:1!important}.polisis-action-managed-product-grid>.product{display:block!important;position:relative!important;float:none!important;left:auto!important;top:auto!important;width:auto!important;min-width:0!important;height:auto!important;margin:0!important;padding:0!important;transform:none!important}@media(max-width:760px){.polisis-action-managed-product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}}@media(max-width:480px){.polisis-action-managed-product-grid{grid-template-columns:1fr}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-recently-viewed .polisis-action-recommendations__item,.polisis-action-recently-viewed .polisis-action-recommendations__item:hover,.polisis-action-recently-viewed .polisis-action-recommendations__item:focus{ text-decoration:none!important }.polisis-action-recently-viewed .polisis-action-recommendations__item span,.polisis-action-recently-viewed .polisis-action-recommendations__item small{ text-decoration:none!important }.polisis-action-recently-viewed .polisis-action-recommendations__item small{ font-weight:400 }' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-cart-complementary .polisis-action-recommendations__item>a,.polisis-action-cart-bundle .polisis-action-recommendations__item>a,.polisis-action-premium-alternative .polisis-action-recommendations__item>a,.polisis-action-budget-alternative .polisis-action-recommendations__item>a{display:contents;color:inherit;text-decoration:none!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-not-found-recovery{margin:28px 0;padding:20px;border:1px solid #dce7f2;border-radius:12px;background:#fbfdff;color:#35506f;font:inherit}.polisis-action-not-found-recovery h2{margin:0;color:#294766;font-size:20px}.polisis-action-not-found-recovery>p{margin:6px 0 16px;color:#607790;line-height:1.5}.polisis-action-not-found-recovery__products{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.polisis-action-not-found-recovery__products a{display:block;overflow:hidden;border:1px solid #e0e8f0;border-radius:9px;background:#fff;color:inherit;text-decoration:none}.polisis-action-not-found-recovery__products img{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;background:#f2f5f8}.polisis-action-not-found-recovery__products span{display:block;padding:9px 9px 2px;font-size:14px;line-height:1.35}.polisis-action-not-found-recovery__products small{display:block;padding:0 9px 10px;color:#111;font-size:13px}.polisis-action-not-found-recovery .polisis-action-not-found-recovery__shop{display:inline-block;margin-top:15px;padding:8px 11px;border:1px solid #294766!important;border-radius:7px!important;background:#294766!important;background-color:#294766!important;color:#fff!important;font-size:13px;font-weight:700;line-height:1.3;text-decoration:none!important}.polisis-action-not-found-recovery .polisis-action-not-found-recovery__shop:hover,.polisis-action-not-found-recovery .polisis-action-not-found-recovery__shop:focus{background:#1f3a56!important;background-color:#1f3a56!important;color:#fff!important}@media(max-width:720px){.polisis-action-not-found-recovery__products{grid-template-columns:repeat(2,minmax(0,1fr))}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-assisted-discovery-showcase{clear:both}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-assisted-discovery-showcase .polisis-action-recommendations__item,.polisis-action-assisted-discovery-showcase .polisis-action-recommendations__item:hover,.polisis-action-assisted-discovery-showcase .polisis-action-recommendations__item:focus,.polisis-action-assisted-discovery-showcase .polisis-action-recommendations__item span,.polisis-action-assisted-discovery-showcase .polisis-action-recommendations__item small{text-decoration:none!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-promotion-message--cart-sale{display:flex;align-items:center;justify-content:center;gap:9px;padding:9px 48px 9px 20px;border-color:#dce7f2;background:#f4f8fc;box-shadow:none;color:#294766;text-align:center}.polisis-action-promotion-message--cart-sale strong,.polisis-action-promotion-message--cart-sale p,.polisis-action-promotion-message--cart-sale small{display:inline;margin:0;color:inherit;font:inherit}.polisis-action-promotion-message--cart-sale strong{font-weight:600}.polisis-action-promotion-message--cart-sale p{opacity:.8}.polisis-action-promotion-message--cart-sale small{font-size:.9em;opacity:.62}@media(max-width:720px){.polisis-action-promotion-message--cart-sale{display:block;padding:10px 42px 10px 14px;text-align:left}.polisis-action-promotion-message--cart-sale strong,.polisis-action-promotion-message--cart-sale p,.polisis-action-promotion-message--cart-sale small{display:block}.polisis-action-promotion-message--cart-sale p{margin-top:3px}.polisis-action-promotion-message--cart-sale small{margin-top:2px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-preview-label{display:inline-flex;align-items:center;margin:0 0 8px;padding:4px 7px;border-radius:999px;background:#edf5ff;color:#2f70b8;font:600 11px/1.2 system-ui,sans-serif}.polisis-action-preview-card{position:relative;z-index:99998;padding:18px;border:1px solid #d8e5f1;border-radius:12px;background:#fff;box-shadow:0 12px 28px rgba(23,55,88,.12);color:#35506f;font:inherit}.polisis-action-preview-card strong{display:block;margin-bottom:5px;color:#294766;font-size:16px}.polisis-action-preview-card p{margin:0;color:#607790;font-size:13px;line-height:1.45}.polisis-action-preview-card>button{margin-top:12px;padding:8px 11px;border:0;border-radius:7px;background:#28704c;color:#fff;font:700 12px/1.2 inherit;cursor:pointer}.polisis-action-preview-showcase{margin:0 0 28px}.polisis-action-preview-showcase__grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:16px}.polisis-action-preview-showcase__item{overflow:hidden;border:1px solid #e2eaf2;border-radius:9px;background:#fff;color:#526b84}.polisis-action-preview-showcase__item img{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;background:#f4f6f8}.polisis-action-preview-showcase__body{padding:11px}.polisis-action-preview-showcase__item b{display:block;margin-bottom:5px;color:#365977;font-size:13px;line-height:1.35}.polisis-action-preview-showcase__item span{display:block;color:#59718b;font-size:12px;font-weight:700}.polisis-action-preview-showcase__item button{width:100%;margin-top:10px;padding:8px;border:1px solid #294766;border-radius:6px;background:#fff;color:#294766;font:700 12px/1.2 inherit}.polisis-action-preview-banner{position:fixed;z-index:99998;right:20px;bottom:20px;width:min(360px,calc(100vw - 32px))}.polisis-action-preview-inline{margin:16px 0}.polisis-action-preview-corner{position:fixed;z-index:99998;right:20px;bottom:20px;width:min(340px,calc(100vw - 32px))}.polisis-action-preview-overlay{position:fixed;z-index:100000;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(28,42,58,.42)}.polisis-action-preview-overlay .polisis-action-preview-card{width:min(410px,100%)}.polisis-action-preview-ranking{display:flex;align-items:center;gap:7px;margin:0 0 12px;color:#718094;font:12px/1.3 inherit}.polisis-action-preview-ranking button{margin:0;padding:0;border:0;background:transparent;color:#718094;font:12px/1.3 inherit;text-decoration:underline;cursor:pointer}.polisis-action-preview-quiet{margin:12px 0;padding:11px 13px;border-left:3px solid #d9e5ef;background:#f8fbfd;color:#687e96;font:13px/1.45 inherit}@media(max-width:600px){.polisis-action-preview-showcase__grid{grid-template-columns:1fr}.polisis-action-preview-banner,.polisis-action-preview-corner{right:16px;bottom:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-preview-showcase{margin:0 0 28px}.polisis-action-preview-showcase__grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.polisis-action-preview-showcase__item{display:flex;flex-direction:column;min-width:0;overflow:hidden}.polisis-action-preview-showcase__item img{display:block;width:100%;aspect-ratio:1/1;object-fit:cover;background:#f4f6f8}.polisis-action-preview-showcase__body{display:flex;flex:1;flex-direction:column;padding:11px}.polisis-action-preview-showcase__item b{min-height:2.7em;overflow:hidden;font-size:13px;line-height:1.35}.polisis-action-preview-showcase__item span{min-height:1.35em;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}.polisis-action-preview-showcase__item button{width:100%;margin-top:auto;padding:8px;border:1px solid #294766;border-radius:6px;background:#fff;color:#294766;font:700 12px/1.2 inherit}@media(max-width:760px){.polisis-action-preview-showcase__grid{grid-template-columns:repeat(2,minmax(0,1fr))}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-continuation{position:relative;z-index:auto;right:auto;bottom:auto;width:auto;margin:0 0 12px;padding:10px 13px;border:1px solid #dce7f2;border-left:3px solid #9bb8d2;border-radius:8px;background:#fbfdff;box-shadow:none;color:#526b84;font:inherit}.polisis-action-continuation strong{display:block;margin:0 0 3px;color:#365977;font-size:13px;font-weight:700}.polisis-action-continuation p{margin:0;color:#687e96;font-size:12px;line-height:1.45}.polisis-action-continuation__cta,.polisis-action-continuation__dismiss{display:none!important}' );
		wp_add_inline_style( 'polisis-action-actions', '@media(max-width:640px){.polisis-action-recommendations{margin:18px 0;padding:14px}.polisis-action-recommendations h2{font-size:16px}.polisis-action-recommendations>p{margin-bottom:12px}.polisis-action-recommendations__grid,.polisis-action-preview-showcase__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.polisis-action-recommendations .polisis-action-recommendations__item span{padding:8px 8px 2px;font-size:14px;line-height:1.3}.polisis-action-recommendations .polisis-action-recommendations__item small{padding:0 8px 9px;font-size:13px;line-height:1.3;white-space:normal}.polisis-action-alternative-products .polisis-action-recommendations__item span{font-size:14px}.polisis-action-cart-complementary .polisis-action-recommendations__grid,.polisis-action-cart-bundle .polisis-action-recommendations__grid,.polisis-action-premium-alternative .polisis-action-recommendations__grid,.polisis-action-budget-alternative .polisis-action-recommendations__grid{grid-template-columns:1fr}.polisis-action-cart-complementary .polisis-action-recommendations__item,.polisis-action-cart-bundle .polisis-action-recommendations__item{grid-template-columns:78px minmax(0,1fr)}.polisis-action-cart-complementary .polisis-action-recommendations__item img,.polisis-action-cart-bundle .polisis-action-recommendations__item img{width:78px;height:78px}.polisis-action-premium-alternative .polisis-action-recommendations__item,.polisis-action-budget-alternative .polisis-action-recommendations__item{grid-template-columns:92px minmax(0,1fr)}.polisis-action-premium-alternative .polisis-action-recommendations__item img,.polisis-action-budget-alternative .polisis-action-recommendations__item img{width:92px;height:92px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-recommendations__item>span{display:block!important}.polisis-action-recommendations__item>small{display:block!important;margin-top:.28rem;line-height:1.35!important}.polisis-action-alternative-products .polisis-action-recommendations__item,.polisis-action-budget-alternative .polisis-action-recommendations__item{display:block!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-assisted-discovery{border-left-color:var(--polisis-site-accent,#9bb8d2)!important}.polisis-action-continuation{border-left-color:var(--polisis-site-accent,#9bb8d2)!important}.polisis-action-promotion-message--cart-sale{border-color:var(--polisis-site-accent,#111827)!important;background:var(--polisis-site-accent,#111827)!important;color:var(--polisis-site-on-accent,#fff)!important}.polisis-action-promotion-message--cart-sale strong,.polisis-action-promotion-message--cart-sale p,.polisis-action-promotion-message--cart-sale small,.polisis-action-promotion-message--cart-sale .polisis-action-promotion-message__dismiss{color:inherit!important}.polisis-action-promotion-message--cart-sale .polisis-action-emphasized-amount{color:inherit!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-premium-alternative .polisis-action-recommendations__grid,.polisis-action-budget-alternative .polisis-action-recommendations__grid{display:block!important}.polisis-action-premium-alternative .polisis-action-featured-alternative,.polisis-action-budget-alternative .polisis-action-featured-alternative{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;min-height:230px;overflow:hidden;text-decoration:none!important}.polisis-action-premium-alternative .polisis-action-featured-alternative>img,.polisis-action-budget-alternative .polisis-action-featured-alternative>img{grid-row:1;width:100%!important;height:100%!important;min-height:230px;aspect-ratio:auto!important;object-fit:cover!important}.polisis-action-featured-alternative__content{display:flex;flex-direction:column;justify-content:center;min-width:0;padding:22px}.polisis-action-premium-alternative .polisis-action-featured-alternative span,.polisis-action-budget-alternative .polisis-action-featured-alternative span{padding:0!important;color:#1f2937;font-size:18px;font-weight:700;line-height:1.3}.polisis-action-premium-alternative .polisis-action-featured-alternative small,.polisis-action-budget-alternative .polisis-action-featured-alternative small{padding:7px 0 0!important;color:#111!important;font-size:16px;font-weight:700}.polisis-action-featured-alternative__description{display:-webkit-box;overflow:hidden;margin:11px 0 0;color:#5b6776;font-size:13px;line-height:1.5;-webkit-box-orient:vertical;-webkit-line-clamp:3}.polisis-action-featured-alternative__cta{display:inline-flex;align-self:flex-start;margin-top:16px;padding:8px 11px;border:1px solid currentColor;border-radius:6px;color:#294766;font-size:12px;line-height:1.2}@media(max-width:520px){.polisis-action-premium-alternative .polisis-action-featured-alternative,.polisis-action-budget-alternative .polisis-action-featured-alternative{grid-template-columns:1fr!important}.polisis-action-premium-alternative .polisis-action-featured-alternative>img,.polisis-action-budget-alternative .polisis-action-featured-alternative>img{min-height:190px;height:190px!important}.polisis-action-featured-alternative__content{padding:16px}}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-featured-alternative__content,.polisis-action-featured-alternative__content>*{text-align:left!important}' );
		wp_add_inline_style( 'polisis-action-actions', '.polisis-action-premium-alternative .polisis-action-featured-alternative__content,.polisis-action-budget-alternative .polisis-action-featured-alternative__content{align-items:flex-start!important;text-align:left!important}.polisis-action-premium-alternative .polisis-action-featured-alternative__content>span,.polisis-action-premium-alternative .polisis-action-featured-alternative__content>small,.polisis-action-premium-alternative .polisis-action-featured-alternative__content>p,.polisis-action-premium-alternative .polisis-action-featured-alternative__content>b,.polisis-action-budget-alternative .polisis-action-featured-alternative__content>span,.polisis-action-budget-alternative .polisis-action-featured-alternative__content>small,.polisis-action-budget-alternative .polisis-action-featured-alternative__content>p,.polisis-action-budget-alternative .polisis-action-featured-alternative__content>b{align-self:flex-start!important;margin-left:0!important;margin-right:auto!important;text-align:left!important}' );
		wp_localize_script( 'polisis-action-tracker', 'PolisisActionTracker', array(
			'endpoint' => esc_url_raw( rest_url( 'polisis-action/v1/events' ) ),
			'actionsEndpoint' => esc_url_raw( rest_url( 'polisis-action/v1/actions' ) ),
			'personalizedRelatedEndpoint' => esc_url_raw( rest_url( 'polisis-action/v1/personalized-related-products' ) ),
			'personalOfferEndpoint' => esc_url_raw( rest_url( 'polisis-action/v1/apply-personal-offer' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'pageType' => $this->current_page_type(),
			'productId' => is_product() ? (int) get_the_ID() : null,
			'categoryId' => is_product_category() ? (int) get_queried_object_id() : null,
			'isSearchResults' => is_search() || $this->is_search_preview(),
			'knowledgeTargets' => $this->knowledge_signal_targets(),
			'currency' => get_woocommerce_currency(),
			'cart' => $this->cart_snapshot(),
			'activePersonalOfferExpiresAt' => $this->active_personal_offer_expiry(),
			'checkoutUrl' => esc_url_raw( wc_get_checkout_url() ),
			'storefrontUrl' => esc_url_raw( function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' ) ),
			'previewAction' => $preview_action,
			'previewProducts' => $preview_action ? $this->preview_products() : array(),
			'sessionTimeoutMs' => 30 * MINUTE_IN_SECONDS * 1000,
		) );
	}

	/**
	 * Return a storefront language only when a multilingual system gives a
	 * concrete current-language signal. A site's generic WordPress locale is
	 * intentionally not used here: the API then applies the company's country
	 * fallback, which is the deterministic choice for a single-language shop.
	 */
	private function customer_action_language_context(): array {
		$language = '';
		$source = '';
		if ( function_exists( 'pll_current_language' ) ) {
			$language = (string) pll_current_language( 'slug' );
			$source = 'polylang';
		} elseif ( has_filter( 'wpml_current_language' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented integration hook.
			$language = (string) apply_filters( 'wpml_current_language', null );
			$source = 'wpml';
		} elseif ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			$language = (string) ICL_LANGUAGE_CODE;
			$source = 'wpml';
		}
		$language = strtolower( preg_replace( '/[^a-zA-Z_-]/', '', $language ) ?? '' );
		return array(
			'language_code' => $language,
			'language_detected' => '' !== $language,
			'language_source' => '' !== $language ? $source : null,
		);
	}

	public function handle_customer_actions( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->can_track_behavior() ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Behavior tracking is not enabled.' ), 403 );
		$input = $request->get_json_params();
		$nonce = (string) $request->get_header( 'x-wp-nonce' );
		if ( ! $nonce && is_array( $input ) ) $nonce = (string) ( $input['nonce'] ?? '' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Invalid action request.' ), 403 );
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) return new WP_REST_Response( array( 'ok' => true, 'action' => null ), 200 );
		$grid_product_ids = is_array( $input['grid_product_ids'] ?? null ) ? array_values( array_slice( array_unique( array_filter( array_map( 'absint', $input['grid_product_ids'] ) ) ), 0, 48 ) ) : array();
		$language_context = $this->customer_action_language_context();
		$payload = wp_json_encode( array(
			'session_id' => $this->sanitize_identity( $input['session_id'] ?? '' ),
			'visitor_id' => $this->sanitize_identity( $input['visitor_id'] ?? '' ),
			'page_type' => sanitize_key( $input['page_type'] ?? '' ),
			'product_id' => absint( $input['product_id'] ?? 0 ),
			'category_id' => absint( $input['category_id'] ?? 0 ),
			'grid_product_ids' => $grid_product_ids,
			'has_rendered_action' => ! empty( $input['has_rendered_action'] ),
			'catalog_ordering_default' => ! empty( $input['catalog_ordering_default'] ),
			'search_query' => sanitize_text_field( substr( (string) ( $input['search_query'] ?? '' ), 0, 120 ) ),
			'stock' => $this->product_stock_snapshot( absint( $input['product_id'] ?? 0 ) ),
		) + $language_context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $payload ) return new WP_REST_Response( array( 'ok' => true, 'action' => null ), 200 );
		$timestamp = (string) time();
		$response = wp_remote_post( $settings['api_base_url'] . self::ACTIONS_API_PATH, array(
			// The decision plan may combine the current session with catalog relations.
			// Two seconds can silently suppress a valid customer-facing action on a
			// busy local or remote database; keep the request bounded but realistic.
			'timeout' => 8,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) return new WP_REST_Response( array( 'ok' => true, 'action' => null ), 200 );
		$plan = json_decode( wp_remote_retrieve_body( $response ), true );
		$action = is_array( $plan['action'] ?? null ) ? $plan['action'] : null;
		if ( is_array( $action ) && 'A18' === ( $action['id'] ?? '' ) ) {
			$token = $this->prepare_time_limited_personal_offer( $action, $this->sanitize_identity( $input['session_id'] ?? '' ), $this->sanitize_identity( $input['visitor_id'] ?? '' ) );
			if ( ! $token ) $action = null;
			else {
				$action['offerToken'] = $token;
				// Keep the server-provided CTA: it may describe multiple category rules.
			}
		}
		return new WP_REST_Response( array( 'ok' => true, 'action' => $action ), 200 );
	}

	/** Renders real WooCommerce product cards so A19 inherits every theme override. */
	public function handle_personalized_related_products( WP_REST_Request $request ): WP_REST_Response {
		$input = $request->get_json_params();
		$nonce = (string) $request->get_header( 'x-wp-nonce' );
		if ( ! $nonce && is_array( $input ) ) $nonce = (string) ( $input['nonce'] ?? '' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Invalid related products request.' ), 403 );
		$ids = is_array( $input['product_ids'] ?? null ) ? array_values( array_slice( array_unique( array_filter( array_map( 'absint', $input['product_ids'] ) ) ), 0, 8 ) ) : array();
		if ( count( $ids ) < 2 || ! function_exists( 'wc_get_product' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Not enough products.' ), 400 );

		$previous_product = $GLOBALS['product'] ?? null;
		$previous_post = $GLOBALS['post'] ?? null;
		$rendered = 0;
		ob_start();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			$post = get_post( $id );
			if ( ! $product instanceof WC_Product || ! $post instanceof WP_Post || ! $product->is_visible() || ! $product->is_in_stock() ) continue;
			$GLOBALS['post'] = $post;
			setup_postdata( $post );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce templates require the documented global product context.
			$GLOBALS['product'] = $product;
			wc_get_template_part( 'content', 'product' );
			$rendered++;
		}
		$html = (string) ob_get_clean();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore the WooCommerce template context exactly as it was.
		$GLOBALS['product'] = $previous_product;
		$GLOBALS['post'] = $previous_post;
		if ( $previous_post instanceof WP_Post ) setup_postdata( $previous_post );
		else wp_reset_postdata();
		if ( $previous_product instanceof WC_Product ) wc_setup_product_data( $previous_product->get_id() );
		if ( $rendered < 2 || $html === '' ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'No eligible products.' ), 400 );
		return new WP_REST_Response( array( 'ok' => true, 'html' => $html, 'count' => $rendered ), 200 );
	}

	public function handle_apply_personal_offer( WP_REST_Request $request ): WP_REST_Response {
		$input = $request->get_json_params();
		$nonce = (string) $request->get_header( 'x-wp-nonce' );
		if ( ! $nonce && is_array( $input ) ) $nonce = (string) ( $input['nonce'] ?? '' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Invalid offer request.' ), 403 );
		if ( ! empty( $input['preview'] ) ) {
			$offer = $this->apply_preview_personal_offer();
			if ( empty( $offer['applied'] ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'The preview offer could not be applied.' ), 400 );
			return new WP_REST_Response( array( 'ok' => true, 'applied' => true, 'expiresAt' => $offer['expires_at'] ), 200 );
		}
		$session_id = $this->sanitize_identity( $input['session_id'] ?? '' );
		$visitor_id = $this->sanitize_identity( $input['visitor_id'] ?? '' );
		$token = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $input['offer_token'] ?? '' ) );
		if ( ! $session_id || ! $token ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Offer is no longer available.' ), 400 );
		$key = $this->personal_offer_pending_key( $session_id, $visitor_id );
		$pending = get_transient( $key );
		if ( ! is_array( $pending ) || empty( $pending['token'] ) || ! hash_equals( (string) $pending['token'], $token ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Offer is no longer available.' ), 400 );
		$offer = $this->apply_time_limited_personal_offer( array( 'offer' => $pending['offer'] ?? array() ), $session_id, $visitor_id );
		if ( empty( $offer['applied'] ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'The offer could not be applied.' ), 400 );
		$this->track_personal_offer_application( $session_id, $visitor_id, $offer['decision_source_event_id'] ?? '' );
		delete_transient( $key );
		return new WP_REST_Response( array( 'ok' => true, 'applied' => true, 'expiresAt' => $offer['expires_at'] ), 200 );
	}

	/** Applies a genuine but isolated Woo coupon for an explicitly opened A18 preview. */
	private function apply_preview_personal_offer(): array {
		$token = preg_replace( '/[^A-Za-z0-9_-]/', '', $this->untrusted_cookie_value( 'polisis_action_preview_token' ) );
		$access = get_transient( 'polisis_action_preview_token_' . hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) );
		if ( strlen( $token ) < 24 || ! is_array( $access ) || 'A18' !== ( $access['action_id'] ?? '' ) ) return array( 'applied' => false );
		if ( ! function_exists( 'WC' ) ) return array( 'applied' => false );
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) wc_load_cart();
		if ( ! WC()->cart || WC()->cart->is_empty() ) return array( 'applied' => false );
		$product_ids = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( empty( $item['polisis_action_preview_item'] ) ) continue;
			$product_ids[] = absint( $item['product_id'] ?? 0 );
		}
		if ( ! $product_ids ) return array( 'applied' => false );
		return $this->apply_time_limited_personal_offer( array( 'offer' => array( 'type' => 'percent', 'amount' => 10, 'durationMinutes' => 15, 'productIds' => $product_ids, 'preview' => true ) ), 'preview-' . substr( hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ), 0, 32 ), 'preview' );
	}

	/** A preview coupon belongs to both its authorized A18 token and Woo session. */
	private function preview_coupon_binding(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) return '';
		$token = $this->untrusted_cookie_value( 'polisis_action_preview_token' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{24,80}$/', $token ) ) return '';
		$access = get_transient( 'polisis_action_preview_token_' . hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ) );
		$session = (string) WC()->session->get_customer_id();
		if ( '' === $session || ! is_array( $access ) || 'A18' !== ( $access['action_id'] ?? '' ) ) return '';
		return hash_hmac( 'sha256', $session . '|' . $token, wp_salt( 'auth' ) );
	}

	public function validate_preview_coupon( $valid, $coupon ): bool {
		if ( ! $coupon->get_meta( '_polisis_action_preview', true ) ) return (bool) $valid;
		$binding = $this->preview_coupon_binding();
		$expected = (string) $coupon->get_meta( '_polisis_action_preview_binding', true );
		return $valid && '' !== $binding && '' !== $expected && hash_equals( $expected, $binding );
	}

	public function validate_preview_coupon_product( $valid, $product, $coupon, $values ): bool {
		if ( ! $coupon->get_meta( '_polisis_action_preview', true ) ) return (bool) $valid;
		return ! empty( $values['polisis_action_preview_item'] ) && $this->validate_preview_coupon( $valid, $coupon );
	}

	/** Runs before checkout is saved/paid, including the Store API checkout. */
	public function prevent_preview_checkout( $order ): void {
		$preview = false;
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( ! empty( $item['polisis_action_preview_item'] ) ) $preview = true;
			}
			foreach ( WC()->cart->get_applied_coupons() as $code ) {
				if ( ( new WC_Coupon( $code ) )->get_meta( '_polisis_action_preview', true ) ) $preview = true;
			}
		}
		foreach ( $order->get_coupon_codes() as $code ) {
			if ( ( new WC_Coupon( $code ) )->get_meta( '_polisis_action_preview', true ) ) $preview = true;
		}
		if ( $preview ) {
			throw new Exception( esc_html__( 'Preview items and discounts cannot be purchased. Leave the Polisis Action preview and return to your normal cart.', 'polisis-action' ) );
		}
	}

	private function personal_offer_pending_key( string $session_id, string $visitor_id ): string {
		return 'polisis_action_a18_pending_' . substr( hash_hmac( 'sha256', $session_id . '|' . $visitor_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	private function prepare_time_limited_personal_offer( array $action, string $session_id, string $visitor_id ): string {
		$offer = is_array( $action['offer'] ?? null ) ? $action['offer'] : array();
		$amount = isset( $offer['amount'] ) ? (float) $offer['amount'] : 0;
		$duration = isset( $offer['durationMinutes'] ) ? (int) $offer['durationMinutes'] : 0;
		$rules = $this->normalize_personal_offer_rules( $offer['rules'] ?? array() );
		if ( 'percent' !== ( $offer['type'] ?? '' ) || $amount < 1 || $amount > 30 || $duration < 5 || $duration > 240 || ! $session_id ) return '';
		$token = wp_generate_password( 32, false, false );
		$excluded_product_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $offer['excludedProductIds'] ?? null ) ? $offer['excludedProductIds'] : array() ) ) ) );
		$excluded_category_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $offer['excludedCategoryIds'] ?? null ) ? $offer['excludedCategoryIds'] : array() ) ) ) );
		set_transient( $this->personal_offer_pending_key( $session_id, $visitor_id ), array( 'token' => $token, 'offer' => array(
			'decisionSourceEventId' => $this->sanitize_identity( $action['trackingId'] ?? '' ),
			'type' => 'percent',
			'amount' => $amount,
			'rules' => $rules,
			'durationMinutes' => $duration,
			'excludedProductIds' => $excluded_product_ids,
			'excludedCategoryIds' => $excluded_category_ids,
			'excludeSaleItems' => ! empty( $offer['excludeSaleItems'] ),
			'individualUse' => ! empty( $offer['individualUse'] ),
		) ), min( $duration, 15 ) * MINUTE_IN_SECONDS );
		return $token;
	}

	/** Keeps only bounded category discount rules received from the signed Action plan. */
	private function normalize_personal_offer_rules( $value ): array {
		if ( ! is_array( $value ) ) return array();
		$rules = array();
		foreach ( array_slice( $value, 0, 20 ) as $rule ) {
			if ( ! is_array( $rule ) ) continue;
			$amount = isset( $rule['percentage'] ) ? (float) $rule['percentage'] : 0;
			$categories = array_values( array_unique( array_filter( array_map( 'absint', is_array( $rule['categoryIds'] ?? null ) ? $rule['categoryIds'] : array() ) ) ) );
			if ( $amount >= 1 && $amount <= 30 && $categories ) $rules[] = array( 'amount' => $amount, 'categoryIds' => array_slice( $categories, 0, 100 ) );
		}
		return $rules;
	}

	/** Creates a unique WooCommerce coupon; only WooCommerce calculates the discount. */
	private function apply_time_limited_personal_offer( array $action, string $session_id, string $visitor_id ): array {
		if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Coupon' ) ) return array( 'applied' => false );
		// REST requests do not always initialize the front-end cart before this
		// endpoint runs. Load the existing Woo session; never create a parallel cart.
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) wc_load_cart();
		if ( ! WC()->cart || WC()->cart->is_empty() ) return array( 'applied' => false );
		$offer = is_array( $action['offer'] ?? null ) ? $action['offer'] : array();
		$amount = isset( $offer['amount'] ) ? (float) $offer['amount'] : 0;
		$duration = isset( $offer['durationMinutes'] ) ? (int) $offer['durationMinutes'] : 0;
		$rules = $this->normalize_personal_offer_rules( $offer['rules'] ?? array() );
		$included_product_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $offer['productIds'] ?? null ) ? $offer['productIds'] : array() ) ) ) );
		if ( 'percent' !== ( $offer['type'] ?? '' ) || $amount < 1 || $amount > 30 || $duration < 5 || $duration > 240 || ! $session_id ) return array( 'applied' => false );
		// Category rules require several internal coupons. They may coexist with
		// each other, but never with a shopper coupon when stacking is disabled.
		if ( ! empty( $offer['individualUse'] ) ) {
			foreach ( WC()->cart->get_applied_coupons() as $coupon_code ) {
				if ( 0 !== strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) return array( 'applied' => false );
			}
		}
		$state_key = 'polisis_action_a18_' . substr( hash_hmac( 'sha256', $session_id . '|' . $visitor_id, wp_salt( 'auth' ) ), 0, 32 );
		$state = get_transient( $state_key );
		$now = time();
		if ( ! is_array( $state ) || empty( $state['coupon_codes'] ) || empty( $state['expires_at'] ) || (int) $state['expires_at'] <= $now ) {
			$coupon_codes = array();
			$base_excluded_categories = array_values( array_unique( array_filter( array_map( 'absint', is_array( $offer['excludedCategoryIds'] ?? null ) ? $offer['excludedCategoryIds'] : array() ) ) ) );
			$excluded_product_ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $offer['excludedProductIds'] ?? null ) ? $offer['excludedProductIds'] : array() ) ) ) );
			// The base coupon covers every eligible product. Category coupons are
			// caps: the base excludes their categories, then the smallest matching
			// category amount wins when a product belongs to more than one rule.
			$rule_categories = array();
			foreach ( $rules as $rule ) $rule_categories = array_merge( $rule_categories, $rule['categoryIds'] );
			$rule_categories = array_values( array_unique( $rule_categories ) );
			usort( $rules, static function ( $left, $right ) { return $left['amount'] <=> $right['amount']; } );
			$effective_rules = array_merge( array( array( 'amount' => $amount, 'categoryIds' => array(), 'base' => true ) ), $rules );
			$claimed_categories = array();
			$expires_at = $now + ( $duration * MINUTE_IN_SECONDS );
			foreach ( $effective_rules as $rule ) {
				$is_base = ! empty( $rule['base'] );
				$categories = $is_base ? array() : array_values( array_diff( $rule['categoryIds'], $claimed_categories ) );
				if ( ! $is_base && ! $categories ) continue;
				$coupon = new WC_Coupon();
				$coupon->set_code( 'WEB-A18-' . strtoupper( wp_generate_password( 12, false, false ) ) );
				$coupon->set_discount_type( 'percent' ); $coupon->set_amount( (string) $rule['amount'] );
				$coupon->set_individual_use( false ); $coupon->set_product_categories( $categories );
				if ( $included_product_ids ) $coupon->set_product_ids( $included_product_ids );
				$coupon->set_excluded_product_ids( $excluded_product_ids );
				$coupon->set_excluded_product_categories( array_values( array_unique( array_merge( $base_excluded_categories, $is_base ? $rule_categories : $claimed_categories ) ) ) );
				$coupon->set_exclude_sale_items( ! empty( $offer['excludeSaleItems'] ) ); $coupon->set_usage_limit( 1 ); $coupon->set_usage_limit_per_user( 1 );
				$coupon->set_description( 'Polisis Action προσωπική προσφορά περιορισμένου χρόνου.' );
				if ( ! empty( $offer['preview'] ) ) {
					$coupon->update_meta_data( '_polisis_action_preview', 'yes' );
					$coupon->update_meta_data( '_polisis_action_preview_binding', $this->preview_coupon_binding() );
				}
				$expires = new WC_DateTime(); $expires->setTimestamp( $expires_at ); $coupon->set_date_expires( $expires );
				if ( ! $coupon->save() ) continue;
				$coupon_codes[] = $coupon->get_code(); if ( ! $is_base ) $claimed_categories = array_values( array_unique( array_merge( $claimed_categories, $categories ) ) );
			}
			if ( ! $coupon_codes ) return array( 'applied' => false );
			$state = array( 'coupon_codes' => $coupon_codes, 'expires_at' => $expires_at );
			set_transient( $state_key, $state, $duration * MINUTE_IN_SECONDS );
		}
		foreach ( $state['coupon_codes'] as $coupon_code ) if ( ! WC()->cart->has_discount( $coupon_code ) ) WC()->cart->apply_coupon( $coupon_code );
		WC()->cart->calculate_totals();
		if ( ! array_filter( $state['coupon_codes'], array( WC()->cart, 'has_discount' ) ) ) return array( 'applied' => false );
		wc_add_notice( sprintf( 'Η προσωπική έκπτωση %1$s%% εφαρμόστηκε στο καλάθι και ισχύει για %2$s λεπτά.', wc_format_decimal( $amount ), $duration ), 'success' );
		return array( 'applied' => true, 'expires_at' => gmdate( DATE_ATOM, (int) $state['expires_at'] ), 'decision_source_event_id' => $this->sanitize_identity( $offer['decisionSourceEventId'] ?? '' ) );
	}

	/** Confirms A18 server-side after WooCommerce has actually applied its coupon. */
	private function track_personal_offer_application( string $session_id, string $visitor_id, string $source_event_id ): void {
		if ( ! $this->can_track_behavior() || ! $session_id || ! $source_event_id ) return;
		$this->forward_events( array( array(
			'event_id' => wp_generate_uuid4(),
			'event_name' => 'intervention_click',
			'event_version' => 1,
			'timestamp' => gmdate( DATE_ATOM ),
			'source' => 'server',
			'visitor_id' => $visitor_id ?: null,
			'session_id' => $session_id,
			'page_type' => $this->current_page_type(),
			'page_url' => esc_url_raw( $this->current_url() ),
			'data' => array(
				'action_id' => 'A18',
				'decision_source_event_id' => $source_event_id,
				'interaction' => 'apply_personal_offer',
				'coupon_applied' => true,
			),
		) ) );
	}

	public function remove_expired_personal_offers(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) return;
		$coupons = WC()->cart->get_applied_coupons();
		$expired_personal_offer = false;
		$has_personal_offer = false;
		$has_other_coupon = false;
		foreach ( $coupons as $coupon_code ) {
			if ( 0 === strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) $has_personal_offer = true;
			else $has_other_coupon = true;
		}
		foreach ( $coupons as $coupon_code ) {
			if ( 0 !== strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) continue;
			$coupon = new WC_Coupon( $coupon_code );
			$expires = $coupon->get_date_expires();
			if ( ( $expires && $expires->getTimestamp() <= time() ) || ( $has_personal_offer && $has_other_coupon ) ) {
				if ( $expires && $expires->getTimestamp() <= time() ) $expired_personal_offer = true;
				WC()->cart->remove_coupon( $coupon_code );
			}
		}
		if ( $expired_personal_offer || ! $has_personal_offer ) $this->clear_expired_personal_offer_notices();
	}

	/** Clears an A18 offer from the active Woo session once its order is confirmed. */
	public function clear_personal_offer_after_purchase( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) return;
		$used_personal_offer = false;
		foreach ( $order->get_coupon_codes() as $coupon_code ) {
			if ( 0 === strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) {
				$used_personal_offer = true;
				break;
			}
		}
		if ( ! $used_personal_offer ) return;

		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_applied_coupons() as $coupon_code ) {
				if ( 0 === strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) WC()->cart->remove_coupon( $coupon_code );
			}
			WC()->cart->calculate_totals();
		}
		$this->clear_expired_personal_offer_notices();

		$session_id = $this->sanitize_identity( $this->untrusted_cookie_value( 'polisis_action_session_id' ) );
		$visitor_id = $this->sanitize_identity( $this->untrusted_cookie_value( 'polisis_action_visitor_id' ) );
		if ( $session_id ) {
			$state_key = 'polisis_action_a18_' . substr( hash_hmac( 'sha256', $session_id . '|' . $visitor_id, wp_salt( 'auth' ) ), 0, 32 );
			delete_transient( $state_key );
			delete_transient( $this->personal_offer_pending_key( $session_id, $visitor_id ) );
		}
	}

	/** Removes only the two success messages created by an expired Action offer. */
	private function clear_expired_personal_offer_notices(): void {
		if ( ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_set_notices' ) ) return;
		$notices = wc_get_notices();
		$has_personal_notice = false;
		foreach ( $notices as $items ) foreach ( $items as $item ) if ( false !== strpos( wp_strip_all_tags( (string) ( $item['notice'] ?? '' ) ), 'προσωπική έκπτωση' ) ) $has_personal_notice = true;
		if ( ! $has_personal_notice ) return;
		foreach ( $notices as $type => $items ) {
			$notices[ $type ] = array_values( array_filter( $items, static function ( $item ) {
				$text = wp_strip_all_tags( (string) ( $item['notice'] ?? '' ) );
				return false === strpos( $text, 'προσωπική έκπτωση' ) && false === strpos( $text, 'κωδικός του κουπονιού' );
			} ) );
		}
		wc_set_notices( $notices );
	}

	/** Exposes only the expiry of an already-applied Action coupon to its own tracker. */
	private function active_personal_offer_expiry(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) return '';
		foreach ( WC()->cart->get_applied_coupons() as $coupon_code ) {
			if ( 0 !== strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) continue;
			$expires = ( new WC_Coupon( $coupon_code ) )->get_date_expires();
			if ( $expires && $expires->getTimestamp() > time() ) return gmdate( DATE_ATOM, $expires->getTimestamp() );
		}
		return '';
	}

	private function product_stock_snapshot( int $product_id ): array {
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) return array();
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product || ! $product->managing_stock() ) return array();
		$quantity = $product->get_stock_quantity();
		$low_stock_amount = function_exists( 'wc_get_low_stock_amount' ) ? wc_get_low_stock_amount( $product ) : $product->get_low_stock_amount();
		if ( ! is_numeric( $quantity ) || ! is_numeric( $low_stock_amount ) ) return array();
		return array(
			'product_id' => $product->get_id(),
			'manage_stock' => true,
			'stock_status' => $product->get_stock_status(),
			'stock_quantity' => (int) $quantity,
			'low_stock_amount' => (int) $low_stock_amount,
		);
	}

	private function knowledge_signal_targets(): array {
		$cache_key = 'polisis_action_knowledge_targets';
		$cached = get_transient( $cache_key );
		if ( false !== $cached && is_array( $cached ) ) return $cached;
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) return array();
		$payload = '{}';
		$timestamp = (string) time();
		$response = wp_remote_post( $settings['api_base_url'] . self::KNOWLEDGE_TARGETS_API_PATH, array(
			'timeout' => 2,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
		$targets = array();
		if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) >= 200 && wp_remote_retrieve_response_code( $response ) < 300 ) {
			$input = json_decode( wp_remote_retrieve_body( $response ), true );
			foreach ( array( 'shipping_info_view', 'payment_info_view', 'returns_info_view', 'size_guide_open', 'faq_interaction' ) as $event_name ) if ( ! empty( $input['targets'][ $event_name ] ) && is_string( $input['targets'][ $event_name ] ) ) $targets[ $event_name ] = esc_url_raw( $input['targets'][ $event_name ] );
		}
		set_transient( $cache_key, $targets, 10 * MINUTE_IN_SECONDS );
		return $targets;
	}

	public function handle_browser_events( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->can_track_behavior() ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Behavior tracking is not enabled.' ), 403 );
		}
		$input = $request->get_json_params();
		$nonce = (string) $request->get_header( 'x-wp-nonce' );
		if ( ! $nonce && is_array( $input ) ) {
			$nonce = (string) ( $input['nonce'] ?? '' );
		}
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Invalid tracking request.' ), 403 );
		}
		$events = is_array( $input ) && isset( $input['events'] ) && is_array( $input['events'] ) ? array_slice( $input['events'], 0, 100 ) : array();
		$events = array_values( array_filter( array_map( array( $this, 'normalize_browser_event' ), $events ) ) );
		if ( empty( $events ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'No valid events supplied.' ), 400 );
		}
		$this->forward_events( $events );
		return new WP_REST_Response( array( 'ok' => true, 'received' => count( $events ) ), 202 );
	}

	public function track_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ): void {
		$this->track_server_event( 'add_to_cart', array( 'product_id' => (int) $product_id, 'variation_id' => (int) $variation_id, 'quantity' => (int) $quantity, 'source_context' => 'woocommerce' ) );
	}

	public function track_remove_from_cart( $cart_item_key, $cart ): void {
		$removed = $cart->removed_cart_contents[ $cart_item_key ] ?? array();
		$this->track_server_event( 'remove_from_cart', array( 'product_id' => (int) ( $removed['product_id'] ?? 0 ), 'variation_id' => (int) ( $removed['variation_id'] ?? 0 ), 'quantity_removed' => (int) ( $removed['quantity'] ?? 0 ) ) );
	}

	public function track_cart_quantity_change( $cart_item_key, $quantity, $old_quantity, $cart ): void {
		$item = $cart->get_cart_item( $cart_item_key );
		$this->track_server_event( 'cart_quantity_change', array( 'product_id' => (int) ( $item['product_id'] ?? 0 ), 'variation_id' => (int) ( $item['variation_id'] ?? 0 ), 'old_qty' => (int) $old_quantity, 'new_qty' => (int) $quantity ) );
	}

	public function track_order_created( $order_id, $posted_data, $order ): void {
		// This hook runs only after an order has been created; it must not be treated as checkout entry.
		$this->track_order_event( $order, 'checkout_step', array( 'checkout_step' => 'order_created', 'order_id' => (int) $order_id, 'cart_value' => (float) $order->get_total(), 'checkout_type' => $order->get_user_id() ? 'logged_in' : 'guest' ) );
	}

	private function order_consent_key( array $identity ): string {
		return 'polisis_action_order_consent_' . hash_hmac( 'sha256', $identity['visitor_id'], wp_salt( 'auth' ) );
	}

	/** Observe this visitor's choice, never an administrator's choice for an order. */
	public function refresh_order_consent(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) return;
		$identity = $this->server_tracking_identity();
		if ( ! $identity ) return;
		$key = $this->order_consent_key( $identity );
		$record = get_transient( $key );
		if ( ! is_array( $record ) ) return;
		$provider = $this->detected_consent_provider();
		if ( $record['source'] !== $provider['key'] || ! $this->can_track_behavior() ) {
			// Delete the grant rather than re-enabling it if the visitor later opts
			// in again. Existing orders remain bound to the original grant ID.
			delete_transient( $key );
		}
	}

	/** Only checkout creation can attach consent evidence to an order (HPOS-safe). */
	public function capture_order_consent( $order ): void {
		if ( is_admin() || wp_doing_cron() || ( $order->get_id() && ! $order->has_status( array( 'checkout-draft', 'pending', 'failed' ) ) ) ) return;
		$order->delete_meta_data( '_polisis_action_order_consent' );
		$identity = $this->server_tracking_identity();
		if ( ! $identity || ! $this->can_track_behavior() || $this->requested_action_preview_id() ) return;
		if ( (int) $order->get_customer_id() !== get_current_user_id() ) return;
		$provider = $this->detected_consent_provider();
		$key = $this->order_consent_key( $identity );
		$record = get_transient( $key );
		if ( ! is_array( $record ) || $record['source'] !== $provider['key'] ) {
			$record = array( 'source' => $provider['key'], 'grant' => wp_generate_password( 32, false, false ), 'expires' => time() + 30 * DAY_IN_SECONDS );
			set_transient( $key, $record, 30 * DAY_IN_SECONDS );
		}
		$order->update_meta_data( '_polisis_action_order_consent', array(
			'identity' => $identity, 'source' => $record['source'], 'grant' => $record['grant'],
			'expires' => $record['expires'], 'captured_at' => time(), 'attribution' => $this->recommendation_attribution(),
		) );
	}

	/** Background/admin events use checkout evidence, never current-request cookies. */
	private function track_order_event( $order, string $event_name, array $data, ?string $event_id = null ): void {
		if ( ! $order || empty( $this->settings()['tracking_enabled'] ) ) return;
		$evidence = $order->get_meta( '_polisis_action_order_consent', true );
		if ( ! is_array( $evidence ) || empty( $evidence['identity']['visitor_id'] ) || empty( $evidence['identity']['session_id'] ) || empty( $evidence['grant'] ) || (int) ( $evidence['expires'] ?? 0 ) <= time() ) return;
		$provider = $this->detected_consent_provider();
		if ( $evidence['source'] !== $provider['key'] ) return;
		$this->refresh_order_consent();
		$record = get_transient( $this->order_consent_key( $evidence['identity'] ) );
		if ( ! is_array( $record ) || ! hash_equals( (string) $record['grant'], (string) $evidence['grant'] ) ) return;
		if ( 'purchase' === $event_name && ! empty( $evidence['attribution'] ) ) $data['recommendation_attribution'] = $evidence['attribution'];
		$this->forward_events( array( array_merge( array(
			'event_id' => $event_id ?: wp_generate_uuid4(), 'event_name' => $event_name, 'event_version' => 1,
			'timestamp' => gmdate( DATE_ATOM ), 'source' => 'server', 'page_type' => 'order-received',
			'page_url' => '', 'data' => $data,
		), $evidence['identity'] ) ) );
	}

	public function track_add_to_cart_failure( $passed, $product_id, $quantity, $variation_id = 0, $variation = array(), $cart_item_data = array() ) {
		if ( ! $passed ) {
			$this->track_server_event( 'add_to_cart_failed', array(
				'product_id' => (int) $product_id,
				'variation_id' => (int) $variation_id,
				'quantity' => (int) $quantity,
				'failure_stage' => 'validation',
			) );
		}
		return $passed;
	}

	public function track_coupon_applied( $coupon_code ): void {
		$this->track_server_event( 'coupon_apply', array( 'outcome' => 'accepted' ) );
	}

	public function track_coupon_rejected( $error_code, $coupon = null ): void {
		$this->track_server_event( 'coupon_apply', array( 'outcome' => 'rejected', 'error_code' => is_scalar( $error_code ) ? (string) $error_code : 'unknown' ) );
	}

	public function track_purchase( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$personal_offer_applied = false;
		foreach ( $order->get_coupon_codes() as $coupon_code ) {
			if ( 0 === strpos( strtoupper( (string) $coupon_code ), 'WEB-A18-' ) ) {
				$personal_offer_applied = true;
				break;
			}
		}
		$this->track_order_event( $order, 'purchase', array( 'order_id' => (int) $order_id, 'order_value' => (float) $order->get_total(), 'currency' => $order->get_currency(), 'items_count' => $order->get_item_count(), 'personal_offer_applied' => $personal_offer_applied ), 'order-' . (int) $order_id . '-purchase' );
	}

	public function track_order_status_change( $order_id, $from, $to, $order ): void {
		$this->track_order_event( $order, 'order_status_change', array( 'order_id' => (int) $order_id, 'from_status' => (string) $from, 'to_status' => (string) $to, 'order_value' => $order ? (float) $order->get_total() : null ), 'order-' . (int) $order_id . '-status-' . sanitize_key( (string) $to ) );
		// Cash on delivery and bank-transfer orders may never emit
		// woocommerce_payment_complete. Their accepted order status is still a
		// completed purchase for Action reporting. The stable event ID in
		// track_purchase makes this safe alongside online-payment callbacks.
		if ( in_array( (string) $to, array( 'processing', 'completed', 'on-hold' ), true ) ) $this->track_purchase( $order_id );
	}

	private function track_server_event( string $event_name, array $data, ?string $event_id = null ): void {
		if ( ! $this->can_track_behavior() ) {
			return;
		}
		$identity = $this->server_tracking_identity();
		$attribution = $this->recommendation_attribution();
		if ( $attribution && in_array( $event_name, array( 'add_to_cart', 'purchase' ), true ) ) $data['recommendation_attribution'] = $attribution;
		$this->forward_events( array( array_merge( array(
			'event_id' => $event_id ?: wp_generate_uuid4(),
			'event_name' => $event_name,
			'event_version' => 1,
			'timestamp' => gmdate( DATE_ATOM ),
			'source' => 'server',
			'page_type' => $this->current_page_type(),
			'page_url' => esc_url_raw( $this->current_url() ),
			'data' => $data + array( 'cart' => $this->cart_snapshot() ),
		), $identity ) ) );
	}

	private function recommendation_attribution(): array {
		$raw = rawurldecode( $this->untrusted_cookie_value( 'polisis_action_attribution' ) );
		$parts = explode( '|', $raw );
		if ( count( $parts ) !== 3 ) return array();
		list( $action_id, $source_event_id, $product_id ) = $parts;
		if ( ! preg_match( '/^A(?:[1-9]|1[0-9]|20)$/', $action_id ) || ! preg_match( '/^[A-Za-z0-9_-]{8,30}$/', $source_event_id ) || ! ctype_digit( $product_id ) ) return array();
		return array( 'action_id' => $action_id, 'decision_source_event_id' => $source_event_id, 'product_id' => (int) $product_id );
	}

	private function server_tracking_identity(): array {
		$visitor_id = $this->tracking_cookie_value( 'polisis_action_visitor_id' );
		$session_id = $this->tracking_cookie_value( 'polisis_action_session_id' );
		if ( ! $visitor_id || ! $session_id ) {
			return array();
		}
		return array(
			'visitor_id' => $visitor_id,
			'session_id' => $session_id,
		);
	}

	private function sanitize_identity( $value ): string {
		return sanitize_text_field( substr( (string) $value, 0, 80 ) );
	}

	private function tracking_cookie_value( string $name ): string {
		$value = sanitize_text_field( $this->untrusted_cookie_value( $name ) );
		return preg_match( '/^[A-Za-z0-9_-]{8,80}$/', $value ) ? $value : '';
	}

	private function forward_events( array $events ): void {
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) {
			return;
		}
		$payload = wp_json_encode( array( 'events' => array_values( $events ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $payload ) {
			return;
		}
		$timestamp = (string) time();
		wp_remote_post( $settings['api_base_url'] . self::EVENTS_API_PATH, array(
			'timeout' => 2,
			'blocking' => false,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
	}

	private function normalize_browser_event( $event ): ?array {
		$allowed = array( 'session_start', 'page_view', 'page_exit', 'scroll_depth', 'exit_intent', 'idle', 'product_view', 'category_view', 'product_list_click', 'variant_select', 'gallery_interaction', 'product_section_view', 'reviews_view', 'shipping_info_view', 'returns_info_view', 'payment_info_view', 'size_guide_open', 'faq_interaction', 'stock_info_view', 'wishlist_change', 'back_in_stock_intent', 'search', 'filter_apply', 'filter_remove', 'sort_change', 'search_result_click', 'add_to_cart', 'add_to_cart_failed', 'remove_from_cart', 'cart_quantity_change', 'cart_view', 'checkout_start', 'checkout_step', 'coupon_apply', 'intervention_impression', 'intervention_click', 'intervention_dismiss', 'intervention_add_to_cart', 'banner_impression', 'banner_interaction', 'popup_impression', 'popup_interaction' );
		if ( ! is_array( $event ) || empty( $event['event_id'] ) || empty( $event['timestamp'] ) || empty( $event['event_name'] ) || ! in_array( $event['event_name'], $allowed, true ) ) {
			return null;
		}
		$timestamp = sanitize_text_field( (string) $event['timestamp'] );
		$occurred_at = strtotime( $timestamp );
		$now = time();
		if ( false === $occurred_at || $occurred_at < $now - 10 * MINUTE_IN_SECONDS || $occurred_at > $now + 5 * MINUTE_IN_SECONDS ) {
			return null;
		}
		return array(
			'event_id' => sanitize_text_field( substr( (string) $event['event_id'], 0, 80 ) ),
			'event_name' => $event['event_name'],
			'event_version' => 1,
			'timestamp' => $timestamp,
			'source' => 'browser',
			'visitor_id' => sanitize_text_field( substr( (string) ( $event['visitor_id'] ?? '' ), 0, 80 ) ),
			'session_id' => sanitize_text_field( substr( (string) ( $event['session_id'] ?? '' ), 0, 80 ) ),
			'page_type' => sanitize_key( substr( (string) ( $event['page_type'] ?? '' ), 0, 30 ) ),
			'page_url' => esc_url_raw( substr( (string) ( $event['page_url'] ?? '' ), 0, 2048 ) ),
			'data' => is_array( $event['data'] ?? null ) ? $this->sanitize_event_data( $event['data'] ) : array(),
		);
	}

	private function sanitize_event_data( array $data ): array {
		foreach ( array( 'email', 'phone', 'first_name', 'last_name', 'address', 'payment_method' ) as $sensitive_key ) {
			unset( $data[ $sensitive_key ] );
		}
		return json_decode( wp_json_encode( $data ), true ) ?: array();
	}

	private function can_track_behavior(): bool {
		$settings = $this->settings();
		if ( empty( $settings['tracking_enabled'] ) ) {
			return false;
		}
		$provider = $this->detected_consent_provider();
		$readers = array(
			'cookieyes' => 'cookieyes_tracking_consent',
			'complianz' => 'complianz_tracking_consent',
			'cookiebot' => 'cookiebot_tracking_consent',
			'moove' => 'moove_tracking_consent',
			'real-cookie-banner' => 'real_cookie_banner_tracking_consent',
			'wp-consent-api' => 'wp_consent_api_tracking_consent',
		);
		if ( 'custom' === $provider['key'] ) return (bool) apply_filters( 'polisis_action_has_tracking_consent', false );
		$method = $readers[ $provider['key'] ] ?? '';
		if ( 'real-cookie-banner' === $provider['key'] && ! $provider['requires_service'] ) $method = 'wp_consent_api_tracking_consent';
		// A custom filter may veto native consent, but cannot override a refusal
		// from the same provider that is displayed in the administration screen.
		return $method && $this->$method( false ) && (bool) apply_filters( 'polisis_action_has_tracking_consent', true );
	}

	/**
	 * Accept CookieYes Advertisement consent as a valid Polisis tracking opt-in.
	 *
	 * CookieYes writes values such as "advertisement:yes" into its
	 * `cookieyes-consent` cookie. No signal is sent when the plugin is absent,
	 * the visitor has not made a choice, or the Advertisement category is not
	 * explicitly accepted.
	 *
	 * @param mixed $has_consent Consent returned by an earlier provider.
	 * @return bool
	 */
	public function cookieyes_tracking_consent( $has_consent ): bool {
		if ( $has_consent || ! defined( 'CLI_VERSION' ) ) {
			return (bool) $has_consent;
		}

		$raw_consent = sanitize_text_field( $this->untrusted_cookie_value( 'cookieyes-consent' ) );
		if ( '' === $raw_consent ) {
			return false;
		}

		$categories = array();
		foreach ( explode( ',', $raw_consent ) as $entry ) {
			$pair = explode( ':', $entry, 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			$categories[ sanitize_key( trim( $pair[0] ) ) ] = strtolower( trim( $pair[1] ) );
		}

		return isset( $categories['advertisement'] )
			&& hash_equals( 'yes', $categories['advertisement'] );
	}

	/** Accept the WordPress Consent API only when the site uses opt-in consent. */
	public function wp_consent_api_tracking_consent( $has_consent ): bool {
		if ( $has_consent || ! function_exists( 'wp_get_consent_type' ) || ! function_exists( 'wp_has_consent' ) ) {
			return (bool) $has_consent;
		}
		$consent_type = (string) wp_get_consent_type();
		if ( 0 !== strpos( $consent_type, 'optin' ) ) {
			return false;
		}
		return (bool) wp_has_consent( 'marketing' );
	}

	/** Accept Complianz's explicit marketing category. */
	public function complianz_tracking_consent( $has_consent ): bool {
		if ( $has_consent || ! function_exists( 'cmplz_has_consent' ) ) {
			return (bool) $has_consent;
		}
		return (bool) cmplz_has_consent( 'marketing' );
	}

	/** Accept Cookiebot's explicitly granted marketing consent. */
	public function cookiebot_tracking_consent( $has_consent ): bool {
		$raw_consent = $this->untrusted_cookie_value( 'CookieConsent' );
		if ( $has_consent || ( ! defined( 'COOKIEBOT_PLUGIN_VERSION' ) && ! $this->consent_plugin_is_active( array( 'cookiebot/cookiebot.php', 'cookiebot/cookiebot-wordpress-plugin.php' ) ) ) || '' === $raw_consent ) {
			return (bool) $has_consent;
		}
		$consent = json_decode( rawurldecode( $raw_consent ), true );
		return is_array( $consent )
			&& isset( $consent['marketing'], $consent['method'] )
			&& true === $consent['marketing']
			&& 'explicit' === $consent['method'];
	}

	/** Accept Moove GDPR Cookie Compliance's explicit Advanced category. */
	public function moove_tracking_consent( $has_consent ): bool {
		$raw_consent = $this->untrusted_cookie_value( 'moove_gdpr_popup' );
		if ( $has_consent || ( ! defined( 'MOOVE_GDPR_PLUGIN_DIR' ) && ! $this->consent_plugin_is_active( array( 'gdpr-cookie-compliance/moove-gdpr.php' ) ) ) || '' === $raw_consent ) {
			return (bool) $has_consent;
		}
		$consent = json_decode( rawurldecode( $raw_consent ), true );
		if ( ! is_array( $consent ) || ! array_key_exists( 'advanced', $consent ) ) {
			return false;
		}
		return in_array( $consent['advanced'], array( 1, '1', true, 'true' ), true );
	}

	/**
	 * Accept Real Cookie Banner only for a declared Polisis Action cookie service
	 * whose opt-in has been granted. Unknown cookies deliberately do not pass.
	 */
	public function real_cookie_banner_tracking_consent( $has_consent ): bool {
		if ( $has_consent || ! function_exists( 'wp_rcb_consent_given' ) ) {
			return (bool) $has_consent;
		}
		$consent = wp_rcb_consent_given( 'http', 'polisis_action_visitor_id', '*' );
		return is_array( $consent )
			&& ! empty( $consent['cookie'] )
			&& ! empty( $consent['consentGiven'] )
			&& ! empty( $consent['cookieOptIn'] );
	}

	/** Load a local, non-tracking bridge so a new CMP choice takes effect immediately. */
	private function enqueue_consent_bridge( bool $server_consent ): void {
		$provider = $this->detected_consent_provider();
		$source = 'real-cookie-banner' === $provider['key'] && ! $provider['requires_service'] ? 'wp-consent-api' : $provider['key'];
		$asset   = plugin_dir_path( __FILE__ ) . 'assets/consent-bridge.js';
		$version = self::VERSION . ( file_exists( $asset ) ? '.' . (string) filemtime( $asset ) : '' );
		wp_enqueue_script(
			'polisis-action-consent-bridge',
			plugins_url( 'assets/consent-bridge.js', __FILE__ ),
			array(),
			$version,
			true
		);
		wp_localize_script(
			'polisis-action-consent-bridge',
			'PolisisActionConsentBridge',
			array( 'serverConsent' => $server_consent, 'source' => $source )
		);
	}

	private function current_page_type(): string {
		if ( is_404() ) return 'not-found';
		if ( $this->is_search_preview() ) return 'search';
		if ( is_cart() ) return 'cart';
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) return 'order-received';
		if ( is_checkout() ) return 'checkout';
		if ( is_search() ) return 'search';
		if ( is_product() ) return 'product';
		if ( is_product_category() ) return 'category';
		return is_front_page() ? 'homepage' : 'page';
	}

	private function is_search_preview(): bool {
		return 'A17' === $this->requested_action_preview_id()
			&& $this->has_valid_action_preview_request( 'A17' )
			&& '' !== $this->untrusted_query_value( 'polisis_action_search_preview' );
	}

	private function current_url(): string {
		// Build the host from WordPress configuration, never from an incoming Host
		// header. The request URI is retained only as a sanitized local path/query.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The value is unslashed, constrained to a local path, then escaped as a URL.
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		if ( ! is_string( $request_uri ) || '' === $request_uri || '/' !== $request_uri[0] ) $request_uri = '/';
		return esc_url_raw( home_url( $request_uri ) );
	}

	private function cart_snapshot(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}
		$snapshot = array(
			'items_count' => (int) WC()->cart->get_cart_contents_count(),
			'value' => (float) WC()->cart->get_cart_contents_total(),
			'product_ids' => array_map( 'intval', array_column( WC()->cart->get_cart(), 'product_id' ) ),
			'items' => array_values( array_map( static function( $item ) {
				return array(
					'product_id' => (int) ( $item['product_id'] ?? 0 ),
					'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
					'quantity' => (int) ( $item['quantity'] ?? 0 ),
					'line_subtotal' => isset( $item['line_subtotal'] ) ? (float) $item['line_subtotal'] : null,
				);
			}, WC()->cart->get_cart() ) ),
			'applied_coupons' => array_values( array_map( 'sanitize_text_field', WC()->cart->get_applied_coupons() ) ),
			'currency' => get_woocommerce_currency(),
		);
		if ( ! class_exists( 'WC_Shipping_Zones' ) || ! WC()->shipping() ) return $snapshot;
		// Use the current cart package, not only shipping packages calculated earlier
		// in the request. On cart pages the latter may still be empty, even though
		// WooCommerce can already resolve the destination zone.
		$packages = WC()->cart->get_shipping_packages();
		if ( count( $packages ) !== 1 ) return $snapshot;
		$zone = WC_Shipping_Zones::get_zone_matching_package( $packages[0] );
		$methods = $zone ? $zone->get_shipping_methods( true ) : array();
		foreach ( $methods as $method ) {
			if ( 'free_shipping' !== $method->id || 'yes' !== $method->enabled || 'min_amount' !== $method->get_instance_option( 'requires' ) ) continue;
			$threshold = (float) $method->get_instance_option( 'min_amount' );
			if ( $threshold <= 0 ) continue;
			$qualifying_value = WC()->cart->get_displayed_subtotal();
			if ( 'no' === $method->get_instance_option( 'ignore_discounts' ) ) {
				$qualifying_value -= WC()->cart->get_discount_total();
				if ( WC()->cart->display_prices_including_tax() ) $qualifying_value -= WC()->cart->get_discount_tax();
			}
			$snapshot['free_shipping_threshold'] = (float) wc_format_decimal( $threshold, wc_get_price_decimals() );
			$snapshot['free_shipping_qualifying_value'] = (float) wc_format_decimal( $qualifying_value, wc_get_price_decimals() );
			break;
		}
		return $snapshot;
	}

	public function push_product_update( WC_Product $product, array $updated_props ): void {
		$fields = $this->push_fields_for_props( $updated_props );
		if ( empty( $fields ) ) {
			return;
		}

		$parent_product = $product instanceof WC_Product_Variation ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $parent_product instanceof WC_Product ) {
			return;
		}
		if ( $product instanceof WC_Product_Variation ) {
			$fields[] = 'variations';
		}
		$product_id = $parent_product->get_id();
		$current_fields = $this->pending_product_pushes[ $product_id ] ?? array();
		$this->pending_product_pushes[ $product_id ] = array_values( array_unique( array_merge( $current_fields, $fields ) ) );
	}

	public function flush_product_pushes(): void {
		foreach ( $this->pending_product_pushes as $product_id => $fields ) {
			$product = wc_get_product( $product_id );
			if ( $product instanceof WC_Product ) {
				$this->push_product( $product, $fields );
			}
		}
		$this->pending_product_pushes = array();
	}

	private function push_fields_for_props( array $updated_props ): array {
		$fields = array();
		$groups = array(
			'price'        => array( 'regular_price', 'sale_price', 'price' ),
			'availability' => array( 'stock_status', 'stock_quantity', 'manage_stock', 'backorders' ),
			'status'       => array( 'status', 'catalog_visibility' ),
			'content'      => array( 'name', 'description', 'short_description', 'category_ids', 'attributes', 'slug' ),
			'image'        => array( 'image_id', 'gallery_image_ids' ),
		);
		foreach ( $groups as $field => $props ) {
			if ( array_intersect( $props, $updated_props ) ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}

	private function push_product( WC_Product $product, array $fields ): void {
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) {
			return;
		}
		$dedupe_key = 'polisis_action_push_' . $product->get_id() . '_' . md5( implode( ',', $fields ) );
		if ( get_transient( $dedupe_key ) ) {
			return;
		}
		set_transient( $dedupe_key, 1, 15 );
		$payload = wp_json_encode( array(
			'store' => array( 'domain' => home_url(), 'name' => get_bloginfo( 'name' ), 'currency' => get_woocommerce_currency() ),
			'fields' => $fields,
			'product' => $this->normalize_product( $product ),
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$timestamp = (string) time();
		wp_remote_post( $settings['api_base_url'] . self::CATALOG_PUSH_API_PATH, array(
			'timeout' => 20,
			'blocking' => false,
			'headers' => $this->api_request_headers( $settings, $payload ),
			'body' => $payload,
		) );
	}

	private function sync_catalog( array $selection = array() ): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array( 'success' => false, 'message' => 'Το WooCommerce δεν είναι ενεργό.' );
		}

		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) {
			return array( 'success' => false, 'message' => 'Συμπληρώστε πρώτα τα στοιχεία σύνδεσης με το Polisis.' );
		}

		$settings['catalog_sync_mode'] = ( $selection['mode'] ?? '' ) === 'partial' ? 'partial' : 'full';
		$settings['catalog_sync_category_ids'] = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $selection['category_ids'] ?? array() ) ) ) ) );
		$settings['catalog_sync_in_stock_only'] = false !== ( $selection['in_stock_only'] ?? true );
		$settings['catalog_sync_distribute_slots'] = true === ( $selection['distribute_slots'] ?? false );
		// Only the controlled Demo WooCommerce onboarding can ask for a bounded
		// representative sample. Regular syncs always retain their configured scope.
		$settings['demo_sample_limit'] = min( 100, max( 0, absint( $selection['demo_sample_limit'] ?? 0 ) ) );
		if ( 'partial' === $settings['catalog_sync_mode'] && empty( $settings['catalog_sync_category_ids'] ) ) return array( 'success' => false, 'message' => 'Επιλέξτε τουλάχιστον μία κατηγορία στην εφαρμογή για τον τμηματικό συγχρονισμό.' );
		$candidate_ids = $this->catalog_product_ids( $settings, null );
		$unavailable_candidate_ids = array();
		$products_by_id = array();
		$policy = false;
		$product_ids = array();
		// The policy selects IDs, while WooCommerce turns those IDs into the
		// complete catalog payload. A product can disappear between the two
		// queries (or be unavailable through an extension). Never claim that 100
		// products were sent when only part of that payload could be built: remove
		// the missing IDs and let the policy fill the available positions from the
		// remaining eligible catalogue instead.
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$available_candidate_ids = array_values( array_filter( $candidate_ids, static fn( $product_id ) => ! isset( $unavailable_candidate_ids[ (int) $product_id ] ) ) );
			$policy = $this->catalog_policy( $settings, $available_candidate_ids );
			if ( false === $policy ) return array( 'success' => false, 'message' => 'Δεν ήταν δυνατή η ανάκτηση του ορίου καταλόγου από το Polisis.' );
			$product_ids = $policy['allowed_product_ids'];
			$missing_product = false;
			foreach ( $product_ids as $product_id ) {
				$product_id = (int) $product_id;
				if ( isset( $products_by_id[ $product_id ] ) ) continue;
				$product = wc_get_product( $product_id );
				if ( ! $product instanceof WC_Product ) {
					$unavailable_candidate_ids[ $product_id ] = true;
					$missing_product = true;
					continue;
				}
				$products_by_id[ $product_id ] = $this->normalize_product( $product );
			}
			if ( ! $missing_product ) break;
		}
		$product_ids = array_values( array_filter( $product_ids, static fn( $product_id ) => isset( $products_by_id[ (int) $product_id ] ) ) );
		$count = count( $product_ids );
		if ( ! $count ) return array( 'success' => true, 'message' => 'Δεν υπάρχουν προϊόντα στο επιλεγμένο εύρος συγχρονισμού.', 'products_received' => 0, 'products_upserted' => 0, 'variants_upserted' => 0, 'categories_upserted' => 0 );
		$batch_count = (int) ceil( $count / self::CATALOG_BATCH_SIZE );
		$sync_run_id = wp_generate_uuid4();
		for ( $batch_number = 1; $batch_number <= $batch_count; $batch_number++ ) {
			$batch_ids = array_slice( $product_ids, ( $batch_number - 1 ) * self::CATALOG_BATCH_SIZE, self::CATALOG_BATCH_SIZE );
			$batch_products = array_values( array_filter( array_map( static fn( $product_id ) => $products_by_id[ (int) $product_id ] ?? null, $batch_ids ) ) );
			$payload = wp_json_encode( array(
				'sync_mode' => 'manual',
				'catalog_selection' => array( 'mode' => $settings['catalog_sync_mode'], 'category_ids' => $settings['catalog_sync_category_ids'], 'in_stock_only' => $settings['catalog_sync_in_stock_only'], 'distribute_slots' => $settings['catalog_sync_distribute_slots'] ),
				'catalog_run' => array( 'id' => $sync_run_id, 'batch_number' => $batch_number, 'batch_count' => $batch_count, 'snapshot' => true ),
				'store' => array( 'domain' => home_url(), 'name' => get_bloginfo( 'name' ), 'currency' => get_woocommerce_currency(), 'api_base_url' => $settings['api_base_url'] ),
				'products' => $batch_products,
			), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$timestamp = (string) time();
			$response = wp_remote_post( $settings['api_base_url'] . self::API_PATH, array(
				'timeout' => 20,
				'headers' => $this->api_request_headers( $settings, $payload ),
				'body' => $payload,
			) );
			if ( is_wp_error( $response ) ) return array( 'success' => false, 'message' => sprintf( 'Το batch %d/%d δεν έφτασε στο Polisis: %s', $batch_number, $batch_count, $response->get_error_message() ) );
			$code = wp_remote_retrieve_response_code( $response );
			$raw_body = wp_remote_retrieve_body( $response );
			$body = json_decode( $raw_body, true );
			if ( $code < 200 || $code >= 300 ) {
				$error = is_array( $body ) && ! empty( $body['error'] ) ? (string) $body['error'] : '';
				return array( 'success' => false, 'message' => $error ? $error : sprintf( 'Το Polisis απέρριψε το batch %d/%d (HTTP %d).', $batch_number, $batch_count, $code ) );
			}
		}

		$received = $count;
		return array(
			'success'             => true,
			'message'             => sprintf( 'Ο συγχρονισμός ξεκίνησε. Στάλθηκαν %d προϊόντα σε %d batches και η Action τα επεξεργάζεται στο παρασκήνιο.', $count, $batch_count ),
			'catalog_run_id'      => $sync_run_id,
			'processing_async'    => true,
			'products_received'   => $received,
			// Τα batches έχουν μόνο παραληφθεί εδώ. Τα τελικά σύνολα θα είναι
			// διαθέσιμα στο Polisis όταν ολοκληρωθεί η ουρά εργασιών.
			'products_upserted'   => 0,
			'variants_upserted'   => 0,
			'categories_upserted' => 0,
		);
	}

	private function sync_single_product( int $product_id ): array {
		if ( ! class_exists( 'WooCommerce' ) ) return array( 'success' => false, 'message' => 'Το WooCommerce δεν είναι ενεργό.' );
		$settings = $this->settings();
		if ( empty( $settings['api_base_url'] ) || empty( $settings['client_id'] ) || empty( $settings['client_secret'] ) ) return array( 'success' => false, 'message' => 'Συμπληρώστε πρώτα τα στοιχεία σύνδεσης με το Polisis.' );
		$product = wc_get_product( $product_id );
		if ( ! $product ) return array( 'success' => false, 'message' => 'Το προϊόν δεν βρέθηκε στο WooCommerce.' );

		$payload = wp_json_encode( array(
			'sync_mode' => 'manual',
			'store' => array( 'domain' => home_url(), 'name' => get_bloginfo( 'name' ), 'currency' => get_woocommerce_currency(), 'api_base_url' => $settings['api_base_url'] ),
			'products' => array( $this->normalize_product( $product ) ),
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$response = wp_remote_post( $settings['api_base_url'] . self::API_PATH, array( 'timeout' => 30, 'headers' => $this->api_request_headers( $settings, $payload ), 'body' => $payload ) );
		if ( is_wp_error( $response ) ) return array( 'success' => false, 'message' => 'Το προϊόν δεν έφτασε στο Polisis: ' . $response->get_error_message() );
		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) return array( 'success' => false, 'message' => isset( $body['error'] ) ? $body['error'] : 'Το Polisis απέρριψε τον συγχρονισμό του προϊόντος.' );
		return array( 'success' => true, 'message' => 'Το προϊόν συγχρονίστηκε επιτυχώς.', 'product_id' => $product_id );
	}

	private function catalog_payload( array $product_ids ): array {
		$products = array();
		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$products[] = $this->normalize_product( $product );
		}

		return $products;
	}

	private function catalog_product_ids( array $settings, ?int $max_products, bool $skip_distribution = false, bool $prefer_popularity = false ): array {
		$category_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $settings['catalog_sync_category_ids'] ?? array() ) ) ) ) );
		$distribute_slots = ! $skip_distribution
			&& 'partial' === ( $settings['catalog_sync_mode'] ?? 'full' )
			&& true === ( $settings['catalog_sync_distribute_slots'] ?? false )
			&& count( $category_ids ) > 1;
		if ( $distribute_slots ) {
			$product_ids = $this->distributed_catalog_product_ids( $settings, $category_ids );
			$demo_sample_limit = absint( $settings['demo_sample_limit'] ?? 0 );
			return $demo_sample_limit > 0 ? array_slice( $product_ids, 0, $demo_sample_limit ) : ( null === $max_products ? $product_ids : array_slice( $product_ids, 0, $max_products ) );
		}

		$in_stock_only = false !== ( $settings['catalog_sync_in_stock_only'] ?? true );
		$args = array( 'return' => 'ids', 'status' => $in_stock_only ? array( 'publish' ) : array( 'publish', 'draft', 'private', 'pending' ) );
		if ( $prefer_popularity ) {
			$args['orderby'] = 'popularity';
			$args['order'] = 'DESC';
		}
		if ( $in_stock_only ) {
			$args['stock_status'] = 'instock';
		}
		if ( 'partial' === $settings['catalog_sync_mode'] ) {
			$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'include' => $settings['catalog_sync_category_ids'] ) );
			$args['category'] = is_wp_error( $terms ) ? array() : array_values( array_filter( array_map( static fn( $term ) => $term->slug, $terms ) ) );
		}
		// Μόνο τα IDs παραμένουν στη μνήμη, αλλά ακόμη και αυτά συλλέγονται
		// σε σελίδες ώστε ένας μεγάλος κατάλογος να μην εκτελεί ένα limit=-1
		// WooCommerce query πριν ξεκινήσει ο τμηματικός συγχρονισμός.
		$product_ids = array();
		$page = 1;
		do {
			$result = wc_get_products( array_merge( $args, array( 'limit' => self::CATALOG_BATCH_SIZE, 'page' => $page, 'paginate' => true ) ) );
			$page_ids = is_object( $result ) && isset( $result->products ) && is_array( $result->products ) ? $result->products : array();
			$product_ids = array_merge( $product_ids, array_map( 'absint', $page_ids ) );
			$max_pages = is_object( $result ) ? max( 0, (int) ( $result->max_num_pages ?? 0 ) ) : 0;
			$page++;
		} while ( $page <= $max_pages );
		if ( ! $prefer_popularity ) sort( $product_ids, SORT_NUMERIC );
		// The sample is deliberately shuffled after the normal deterministic
		// catalogue lookup. It gives a new Demo WooCommerce tenant a useful mix
		// of products instead of merely importing the lowest WooCommerce IDs.
		$demo_sample_limit = absint( $settings['demo_sample_limit'] ?? 0 );
		if ( $demo_sample_limit > 0 ) {
			shuffle( $product_ids );
			return array_slice( $product_ids, 0, $demo_sample_limit );
		}
		return null === $max_products ? $product_ids : array_slice( $product_ids, 0, $max_products );
	}

	/**
	 * Produces a unique, round-robin sequence across the categories selected in
	 * the app. Each bucket is ordered by WooCommerce popularity (total sales),
	 * so the subscription policy can consume the next available slots fairly
	 * without a large category taking every slot first.
	 */
	private function distributed_catalog_product_ids( array $settings, array $category_ids ): array {
		$buckets = array();
		foreach ( $category_ids as $category_id ) {
			$category_settings = $settings;
			$category_settings['catalog_sync_category_ids'] = array( $category_id );
			$buckets[] = $this->catalog_product_ids( $category_settings, null, true, true );
		}

		$product_ids = array();
		$included = array();
		$positions = array_fill( 0, count( $buckets ), 0 );
		do {
			$added = false;
			foreach ( $buckets as $bucket_index => $bucket ) {
				while ( $positions[ $bucket_index ] < count( $bucket ) ) {
					$product_id = $bucket[ $positions[ $bucket_index ]++ ];
					if ( isset( $included[ $product_id ] ) ) continue;
					$included[ $product_id ] = true;
					$product_ids[] = $product_id;
					$added = true;
					break;
				}
			}
		} while ( $added );

		return $product_ids;
	}

	private function catalog_policy( array $settings, array $candidate_ids = array() ) {
		$payload = wp_json_encode( array( 'productIds' => array_values( array_unique( array_map( 'absint', $candidate_ids ) ) ) ), JSON_UNESCAPED_SLASHES );
		$timestamp = (string) time();
		$response = wp_remote_post( $settings['api_base_url'] . self::CATALOG_POLICY_API_PATH, array( 'timeout' => 20, 'headers' => $this->api_request_headers( $settings, $payload ), 'body' => $payload ) );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) return false;
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! array_key_exists( 'maxProducts', $body ) ) return false;
		return array(
			'max_products' => null === $body['maxProducts'] ? null : absint( $body['maxProducts'] ),
			'allowed_product_ids' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $body['allowedProductIds'] ?? array() ) ) ) ) ),
			'catalog_products_used' => isset( $body['catalogProductsUsed'] ) && null !== $body['catalogProductsUsed'] ? absint( $body['catalogProductsUsed'] ) : null,
			'available_new_slots' => isset( $body['availableNewSlots'] ) && null !== $body['availableNewSlots'] ? absint( $body['availableNewSlots'] ) : null,
		);
	}

	private function normalize_product( WC_Product $product ): array {
		// Keep only the categories directly assigned to this product. A product may
		// belong to more than one active category; hierarchy parents are not included.
		$categories = array();
		foreach ( $product->get_category_ids() as $category_id ) {
			$category = get_term( $category_id, 'product_cat' );
			if ( ! $category || is_wp_error( $category ) ) {
				continue;
			}

			$categories[ (int) $category->term_id ] = array(
				'id'        => (int) $category->term_id,
				'name'      => html_entity_decode( $category->name, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ),
				'slug'      => $category->slug,
				'parent_id' => (int) $category->parent,
			);
		}

		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation instanceof WC_Product_Variation ) {
					$variations[] = array(
						'id'              => $variation->get_id(),
						'sku'             => $variation->get_sku() ?: null,
						'regular_price'   => $variation->get_regular_price() !== '' ? $variation->get_regular_price() : null,
						'sale_price'      => $variation->get_sale_price() !== '' ? $variation->get_sale_price() : null,
						'current_price'   => $variation->get_price() !== '' ? $variation->get_price() : null,
						'stock_status'    => $variation->get_stock_status(),
						'stock_quantity'  => $variation->get_stock_quantity(),
						'manage_stock'    => $variation->get_manage_stock(),
						'enabled'         => 'publish' === $variation->get_status(),
						'attributes'      => $variation->get_variation_attributes(),
						'updated_at'      => $variation->get_date_modified() ? $variation->get_date_modified()->date( DATE_ATOM ) : null,
					);
				}
			}
		}

		return array(
			'id'                => $product->get_id(),
			'sku'               => $product->get_sku() ?: null,
			'name'              => $product->get_name(),
			'slug'              => $product->get_slug(),
			'url'               => $product->get_permalink(),
			'description'       => $product->get_description() ?: null,
			'short_description' => $product->get_short_description() ?: null,
			'type'              => $product->get_type(),
			'status'            => $product->get_status(),
			'regular_price'     => $product->get_regular_price() !== '' ? $product->get_regular_price() : null,
			'sale_price'        => $product->get_sale_price() !== '' ? $product->get_sale_price() : null,
			'current_price'     => $product->get_price() !== '' ? $product->get_price() : null,
			'total_sales'       => (int) $product->get_total_sales(),
			'stock_status'      => $product->get_stock_status(),
			'stock_quantity'    => $product->get_stock_quantity(),
			'manage_stock'      => $product->get_manage_stock(),
			'image_url'         => wp_get_attachment_image_url( $product->get_image_id(), 'full' ) ?: null,
			'attributes'        => $this->normalize_attributes( $product->get_id(), $product->get_attributes() ),
			'categories'        => array_values( $categories ),
			'variations'        => $variations,
			'updated_at'        => $product->get_date_modified() ? $product->get_date_modified()->date( DATE_ATOM ) : null,
		);
	}

	private function normalize_attributes( int $product_id, array $attributes ): array {
		$normalized = array();
		foreach ( $attributes as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute ) {
				continue;
			}

			$values = $attribute->is_taxonomy()
				? wc_get_product_terms( $product_id, $attribute->get_name(), array( 'fields' => 'names' ) )
				: $attribute->get_options();
			$normalized[] = array(
				'name'        => $attribute->get_name(),
				'values'      => array_values( $values ),
				'visible'     => $attribute->get_visible(),
				'variation'   => $attribute->get_variation(),
			);
		}

		return $normalized;
	}
}

add_action( 'plugins_loaded', array( 'Polisis_Action_Plugin', 'init' ) );
