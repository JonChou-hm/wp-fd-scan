<?php
/**
 * WP REST endpoints consumed by the frontend popup.
 * The browser NEVER talks to api.tryvue.io directly — everything is
 * proxied through here so the license secret stays server-side.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_REST {

	/** @var TryVue */
	private $plugin;

	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Bust the cached category tree whenever the shop's taxonomy changes, so
		// a new category shows up in the studio filter immediately instead of up
		// to 15 minutes later.
		foreach ( array( 'created_product_cat', 'edited_product_cat', 'delete_product_cat' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bust_category_cache' ) );
		}
	}

	/** Cache generation for the category tree (bumped on any taxonomy change). */
	public static function bust_category_cache(): void {
		update_option( 'tryvue_cat_cache_v', (int) get_option( 'tryvue_cat_cache_v', 0 ) + 1, false );
	}

	public function register_routes(): void {
		register_rest_route( 'tryvue/v1', '/products', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'search_products' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		register_rest_route( 'tryvue/v1', '/categories', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'categories' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		// Variation options for ONE product, fetched on demand when the shopper
		// selects it. Keeps the (expensive) variation matrix out of every search
		// result — see the note on product_payload().
		register_rest_route( 'tryvue/v1', '/product-options', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'product_options' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
			'args'                => array(
				'id' => array(
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		) );

		register_rest_route( 'tryvue/v1', '/generate', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'generate' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		register_rest_route( 'tryvue/v1', '/generations/(?P<id>[a-zA-Z0-9\-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'generation_status' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		// What the shopper did with a finished try-on (kept it / bought from it).
		// Gated on the same poll token as the status route: only the visitor who
		// ran this generation can report on it.
		register_rest_route( 'tryvue/v1', '/generations/(?P<id>[a-zA-Z0-9\-]+)/outcome', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'generation_outcome' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		register_rest_route( 'tryvue/v1', '/add-to-cart', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'add_to_cart' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		// Credit-pack products for the "Buy credits" popup (Complete/Premium only).
		register_rest_route( 'tryvue/v1', '/credit-packs', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'credit_packs' ),
			'permission_callback' => array( $this, 'frontend_permission' ),
		) );

		// ── NONCE REFRESH (page-cache survival) ─────────────────────────────
		// Every route above is gated on a valid `wp_rest` nonce, and that nonce
		// is printed into the page by wp_localize_script. On a store running
		// full-page caching — which is most WooCommerce stores — the cached
		// HTML keeps serving the SAME nonce long after it expires (~24h), and
		// from that moment every try-on request 403s for logged-out shoppers
		// while the admin, whose pages are never cached, sees nothing wrong.
		//
		// This endpoint hands out a fresh nonce so the widget can retry
		// transparently. It is public and it leaks nothing: a REST nonce is
		// not a secret (it is embedded in every page of the site), and the
		// nonce returned here is bound to the CALLER's own session, so it
		// cannot be used to act as anybody else.
		//
		// The AI assistant already worked this way (/chat/nonce); the try-on
		// surface did not, which is the actual bug being fixed here.
		register_rest_route( 'tryvue/v1', '/nonce', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'refresh_nonce' ),
			'permission_callback' => '__return_true',
		) );

		// ── MAGIC LINK: instant server → plugin sync push ───────────────────
		// The TryVue platform POSTs here the moment something balance-relevant
		// happens for this store's account (credits purchased, subscription
		// renewed, BYOK fal.ai wallet exhausted/recovered). The payload is
		// HMAC-signed with the license secret; on a valid signature we run an
		// immediate heartbeat so the storefront pauses/resumes within SECONDS
		// instead of waiting for the next cron heartbeat.
		register_rest_route( 'tryvue/v1', '/sync', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'sync_push' ),
			'permission_callback' => '__return_true', // auth = HMAC signature below
		) );
	}

	/**
	 * Issue a fresh `wp_rest` nonce for the CALLING session.
	 *
	 * Deliberately does NOT check the license: a store whose subscription
	 * lapsed should have its try-on routes refuse cleanly with the real reason,
	 * not fail at the nonce step and look like a broken page. The nonce alone
	 * unlocks nothing — frontend_permission() still enforces the license gate.
	 *
	 * The no-store headers matter as much as the payload: without them, the
	 * very caching layer that caused the stale nonce would happily cache the
	 * refresh response too, and the widget would be handed the same dead nonce
	 * forever.
	 */
	public function refresh_nonce( WP_REST_Request $request ) {
		$response = rest_ensure_response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Handle a signed sync push from the TryVue platform.
	 *
	 * Security (defense in depth — this endpoint can NEVER leak or change
	 * anything; at most it triggers a status re-check against our own API):
	 *   1. licenseKey must equal the locally stored key (constant-time).
	 *   2. Timestamp must be within ±5 minutes (anti-replay).
	 *   3. sig must equal HMAC-SHA256("tryvue-sync|{key}|{ts}", licenseSecret)
	 *      — only the platform and this plugin know the secret.
	 *   4. Rate-limited to one live heartbeat per 10 s (transient lock), so a
	 *      replayed capture cannot make this site hammer the platform API.
	 */
	public function sync_push( WP_REST_Request $request ) {
		$stored_key    = (string) get_option( 'tryvue_license_key', '' );
		$stored_secret = (string) get_option( 'tryvue_license_secret', '' );
		if ( '' === $stored_key || '' === $stored_secret ) {
			return new WP_Error( 'tryvue_not_activated', 'Not activated.', array( 'status' => 403 ) );
		}

		$key = sanitize_text_field( (string) $request->get_param( 'licenseKey' ) );
		$ts  = absint( $request->get_param( 'ts' ) );
		$sig = sanitize_text_field( (string) $request->get_param( 'sig' ) );

		if ( '' === $key || '' === $sig || 0 === $ts || ! hash_equals( $stored_key, $key ) ) {
			return new WP_Error( 'tryvue_sync_denied', 'Invalid sync request.', array( 'status' => 403 ) );
		}
		if ( abs( time() - $ts ) > 5 * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'tryvue_sync_stale', 'Stale sync request.', array( 'status' => 403 ) );
		}
		$expected = hash_hmac( 'sha256', 'tryvue-sync|' . $stored_key . '|' . $ts, $stored_secret );
		if ( ! hash_equals( $expected, $sig ) ) {
			return new WP_Error( 'tryvue_sync_denied', 'Invalid sync signature.', array( 'status' => 403 ) );
		}

		// Throttle: at most one live heartbeat per 10 s from pushes.
		if ( false === get_transient( 'tryvue_sync_lock' ) ) {
			set_transient( 'tryvue_sync_lock', 1, 10 );
			$this->plugin->license->heartbeat();
		}

		return rest_ensure_response( array(
			'ok'      => true,
			'paused'  => $this->plugin->license->service_paused(),
			'credits' => $this->plugin->license->credits_remaining(),
		) );
	}

	/**
	 * Return the store's credit-pack products (+ checkout URL) for the in-studio
	 * "Buy credits" popup. Empty when the end-user credits economy is off, so a
	 * plan without the feature never exposes packs.
	 */
	public function credit_packs( WP_REST_Request $request ) {
		$packs = $this->plugin->credits->credit_packs();
		return rest_ensure_response( array(
			'packs'       => $packs,
			'checkoutUrl' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'cartUrl'     => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
		) );
	}


	/**
	 * Add a product to the WooCommerce cart server-side.
	 * Works everywhere (product page popup AND the standalone landing page,
	 * where the native WC add-to-cart form isn't present) and never redirects.
	 */
	public function add_to_cart( WP_REST_Request $request ) {
		if ( ! function_exists( 'WC' ) ) {
			return new WP_Error( 'tryvue_no_cart', __( 'Cart is not available.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 500 ) );
		}

		// WooCommerce does NOT boot its session/customer/cart on REST requests.
		// Without this, WC()->cart is null (or add_to_cart() silently fails),
		// which is why every item comes back as "0 · added to cart".
		$this->ensure_wc_cart_loaded();

		if ( ! WC()->cart ) {
			return new WP_Error( 'tryvue_no_cart', __( 'Cart is not available.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 500 ) );
		}


		$product_id   = absint( $request->get_param( 'productId' ) );
		$variation_id = absint( $request->get_param( 'variationId' ) );
		$quantity     = max( 1, absint( $request->get_param( 'quantity' ) ?: 1 ) );
		// Chosen attributes: { "attribute_pa_size": "large", ... }
		$attributes   = (array) $request->get_param( 'attributes' );
		$attributes   = array_filter( array_map( 'wc_clean', $attributes ) );

		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'tryvue_bad_product', __( 'Product not found.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 404 ) );
		}

		// Variable products need a resolved variation.
		if ( $product->is_type( 'variable' ) ) {
			// Resolve variation id from the chosen attributes when not sent directly.
			if ( ! $variation_id && $attributes ) {
				$data_store   = WC_Data_Store::load( 'product' );
				$variation_id = (int) $data_store->find_matching_product_variation( $product, $this->normalize_attributes( $attributes ) );
			}
			if ( ! $variation_id ) {
				return new WP_Error(
					'tryvue_needs_variation',
					__( 'Please choose the available options first.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					array( 'status' => 409 )
				);
			}
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
				return new WP_Error( 'tryvue_variation_unavailable', __( 'The selected option is out of stock.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 409 ) );
			}
		} else {
			if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return new WP_Error( 'tryvue_not_purchasable', __( 'This product cannot be added to the cart.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 409 ) );
			}
		}

		// Build the variation attribute array WooCommerce expects.
		$variation_attrs = array();
		if ( $variation_id ) {
			$variation_attrs = $this->normalize_attributes( $attributes );
			// Fill any missing attributes from the resolved variation itself.
			$vp = wc_get_product( $variation_id );
			if ( $vp ) {
				foreach ( $vp->get_variation_attributes() as $key => $value ) {
					$key = 'attribute_' === substr( $key, 0, 10 ) ? $key : 'attribute_' . $key;
					if ( '' === (string) $value ) {
						continue; // "any" attribute — keep the shopper's choice
					}
					if ( empty( $variation_attrs[ $key ] ) ) {
						$variation_attrs[ $key ] = $value;
					}
				}
			}
		}

		wc_clear_notices();
		$added = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_attrs );
		if ( ! $added ) {
			$notice = wc_get_notices( 'error' );
			wc_clear_notices();
			$msg = ! empty( $notice[0]['notice'] ) ? wp_strip_all_tags( $notice[0]['notice'] ) : __( 'Could not add to cart.', 'mirrolo-virtual-try-on-for-woocommerce' );
			return new WP_Error( 'tryvue_add_failed', $msg, array( 'status' => 409 ) );
		}

		return rest_ensure_response( array(
			'ok'        => true,
			'count'     => (int) WC()->cart->get_cart_contents_count(),
			'cartUrl'   => wc_get_cart_url(),
			'productId' => $product_id,
			'title'     => $product->get_name(),
		) );
	}

	/**
	 * Boot the WooCommerce frontend session, customer and cart during a REST request.
	 *
	 * WooCommerce only initialises these on normal front-end page loads
	 * (`wp_loaded` / `template_redirect`). On a REST request `WC()->cart` and
	 * `WC()->session` are not set up, so `WC()->cart->add_to_cart()` fails
	 * silently and the shopper sees "0 added to cart". This mirrors what
	 * WooCommerce's own Store API does so the persistent cart works correctly.
	 */
	private function ensure_wc_cart_loaded(): void {
		// Define the constant WooCommerce uses to know it's serving the storefront/cart.
		if ( ! defined( 'WOOCOMMERCE_CART' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WooCommerce's own constant, defined here so WC treats this REST request as a cart context.
			define( 'WOOCOMMERCE_CART', true );
		}

		$wc = WC();

		// Session handler.
		if ( null === $wc->session ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter; we apply it so custom session handlers keep working.
			$session_class = apply_filters( 'woocommerce_session_handler', 'WC_Session_Handler' );
			if ( class_exists( $session_class ) ) {
				$wc->session = new $session_class();
				$wc->session->init();
			}
		}

		// Customer (needs the session to exist first).
		if ( null === $wc->customer ) {
			$customer_id = get_current_user_id();
			try {
				$wc->customer = new WC_Customer( $customer_id, true );
			} catch ( Exception $e ) {
				$wc->customer = new WC_Customer( $customer_id );
			}
		}

		// Cart (needs both session + customer).
		if ( null === $wc->cart ) {
			$wc->cart = new WC_Cart();
		}

		// Make sure the cart contents are loaded from the session.
		if ( $wc->cart && empty( $wc->cart->cart_contents ) ) {
			$wc->cart->get_cart_from_session();
		}
	}

	/** Ensure attribute keys are prefixed with `attribute_` and values are slugs. */
	private function normalize_attributes( array $attributes ): array {

		$out = array();
		foreach ( $attributes as $key => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$key         = 'attribute_' === substr( (string) $key, 0, 10 ) ? $key : 'attribute_' . sanitize_title( $key );
			$out[ $key ] = wc_clean( wp_unslash( $value ) );
		}
		return $out;
	}

	/**
	 * Build the JSON payload for one product.
	 *
	 * VARIATIONS ARE OPT-IN. `variation_matrix()` calls
	 * WC_Product_Variable::get_available_variations(), which fully hydrates
	 * EVERY variation of the product — prices, stock, attributes, images. On a
	 * catalog with 40 variations per product that is ~400 product objects built
	 * for a single page of ten search results, on an anonymous request, behind
	 * a 350 ms keystroke debounce. It was the most expensive thing the studio
	 * did and almost none of it was ever used: the shopper configures one or two
	 * products, not ten.
	 *
	 * So the list sends a cheap `hasOptions` flag and the studio hydrates a
	 * product's real options from `/product-options` the moment it is selected.
	 *
	 * @param WC_Product $product          The product.
	 * @param int        $image_id         Attachment id to use as the lead image.
	 * @param bool       $with_variations  Include the full attribute + variation matrix.
	 */
	public static function product_payload( WC_Product $product, int $image_id, bool $with_variations = false ): array {
		// A large URL always exists for a real attachment; the cropped
		// `woocommerce_thumbnail` size may not have been generated (regenerated
		// media, an import, a theme that removed the size). Falling back keeps
		// `thumb` a usable URL instead of `false`, which reached the DOM as
		// src="false" and rendered a broken image in the picker.
		$large = wp_get_attachment_image_url( $image_id, 'large' );
		$thumb = wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );

		$data = array(
			'id'    => $product->get_id(),
			'title' => $product->get_name(),
			'type'  => $product->get_type(),
			'price' => self::price_label( $product ),
			'thumb' => $thumb ?: $large,
			'image' => $large,
		);

		// Full gallery — the shopper can pick WHICH image gets sent to the AI
		// (e.g. the flat product shot, a detail, or a styled look) instead of
		// always defaulting to the featured image.
		$data['images'] = self::product_images( $product, $image_id );

		// Which niche module(s) this product belongs to (by category mapping).
		// The studio uses this to keep a single-niche selection: a product from
		// a different niche than the active one is blocked / switches niche.
		$data['modules'] = self::product_modules( $product );

		// How much of the shopper has to be visible in their photo for THIS
		// product to come out right. '' means "no opinion" and the niche's own
		// baseline applies. See product_frame().
		$data['frame'] = self::product_frame( $product );

		if ( $product instanceof WC_Product_Variable ) {
			if ( $with_variations ) {
				$data['attributes'] = self::variation_attributes( $product );
				$data['variations'] = self::variation_matrix( $product );
				$data['hasOptions'] = ! empty( $data['attributes'] );
			} else {
				// Cheap: reads the product's own attribute meta, no variation
				// hydration. Tells the studio "this tile needs a config popup"
				// without paying for the options nobody may ever open.
				$data['hasOptions'] = ! empty( $product->get_variation_attributes() );
			}
		}

		return $data;
	}

	/**
	 * Display price for a product card.
	 *
	 * A variable product has a price RANGE, and `get_price()` returns only one
	 * end of it — so a dress sold from 199 to 349 advertised a flat "199" in the
	 * studio while the product page showed the range. We use WooCommerce's own
	 * `get_price_html()` (which formats the range, sale prices and "Free!"
	 * exactly as the rest of the store does) and strip it to plain text, since
	 * the studio renders this as a text node.
	 *
	 * Public because the assistant's product cards had the SAME bug, from the
	 * same cause: they printed `wc_price( get_price() )`, so a chat card offered
	 * a dress "199 lei" and the shopper met 349 at the variant they wanted. One
	 * fix for one mistake, rather than two places that have to be remembered
	 * together.
	 */
	public static function price_label( WC_Product $product ): string {
		$html = (string) $product->get_price_html();
		if ( '' === $html ) {
			$html = wc_price( (float) $product->get_price() );
		}
		return self::price_to_text( $html );
	}

	/**
	 * Turn WooCommerce price markup into the one line a card can show.
	 *
	 * Two things make this more than "strip the tags":
	 *
	 * 1. On a discounted product WooCommerce emits the price TWICE — once as
	 *    markup for sighted shoppers and once as `<span class="screen-reader-text">`
	 *    prose for assistive technology. Stripping tags promotes that prose to
	 *    visible text, which is how a card ended up reading
	 *    "$139.99 Original price was: $139.99.$105.00Current price is: $105.00."
	 *
	 * 2. What is left is `<del>old</del><ins>new</ins>` — two prices whose only
	 *    distinction was the strikethrough we just removed. The studio renders a
	 *    text node, so the relationship has to survive as characters: an arrow.
	 */
	private static function price_to_text( string $html ): string {
		// Drop the accessibility duplicates before anything else.
		$html = (string) preg_replace(
			'#<span[^>]*class=(["\'])[^"\']*\bscreen-reader-text\b[^"\']*\1[^>]*>.*?</span>#is',
			'',
			$html
		);

		// A sale price: keep both numbers, but say which is which.
		if ( preg_match( '#<del[^>]*>(?P<old>.*?)</del>.*?<ins[^>]*>(?P<new>.*?)</ins>#is', $html, $m ) ) {
			$old = self::plain_text( $m['old'] );
			$new = self::plain_text( $m['new'] );
			if ( '' !== $old && '' !== $new ) {
				return $old . ' → ' . $new;
			}
		}

		return self::plain_text( $html );
	}

	/** Strip markup to a single clean line (entities decoded, spacing collapsed). */
	private static function plain_text( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		// Includes the non-breaking spaces WooCommerce puts around currency codes.
		$text = (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Build the list of selectable images for a product: the featured image
	 * first, then every gallery image. Each entry carries a small thumb (for
	 * the picker) and a large URL (what the AI actually receives).
	 */
	private static function product_images( WC_Product $product, int $featured_id ): array {
		$ids = array();
		if ( $featured_id ) {
			$ids[] = (int) $featured_id;
		}
		foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
			$gid = (int) $gid;
			if ( $gid && ! in_array( $gid, $ids, true ) ) {
				$ids[] = $gid;
			}
		}

		$out = array();
		foreach ( $ids as $aid ) {
			$large = wp_get_attachment_image_url( $aid, 'large' );
			if ( ! $large ) {
				continue;
			}
			$out[] = array(
				'id'    => $aid,
				'thumb' => wp_get_attachment_image_url( $aid, 'woocommerce_thumbnail' ) ?: $large,
				'image' => $large,
			);
		}
		return $out;
	}


	/**
	 * Resolve which enabled niche module(s) a product belongs to, using the
	 * admin category mapping. Returns an array of module ids (usually one, but a
	 * product mapped into two niches can belong to several). Products in no
	 * mapped category fall back to the configured default module, if any.
	 *
	 * The studio uses this to enforce a single-niche selection so a shopper can
	 * never mix e.g. a dress (fashion) with a sofa (home decor) in one generation.
	 */
	private static function product_modules( WC_Product $product ): array {
		$plugin  = TryVue::instance();
		$enabled = array_keys( $plugin->modules->enabled() );
		if ( empty( $enabled ) ) {
			return array();
		}

		$mapping  = (array) $plugin->get_setting( 'category_mapping', array() );
		$term_ids = array_map( 'intval', (array) $product->get_category_ids() );

		$out = array();
		foreach ( $enabled as $id ) {
			$mapped = isset( $mapping[ $id ] ) ? array_map( 'intval', (array) $mapping[ $id ] ) : array();
			if ( $mapped && array_intersect( $term_ids, $mapped ) ) {
				$out[] = $id;
			}
		}

		// No explicit mapping matched — fall back to the default module so the
		// product still belongs to a niche and can be selected.
		if ( empty( $out ) ) {
			$default = (string) $plugin->get_setting( 'default_module', '' );
			if ( $default && in_array( $default, $enabled, true ) ) {
				$out[] = $default;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Words that put a product on a part of the body a half-length photo does
	 * not show. Matched whole-word against the product's name AND its category
	 * names, so a shop that never writes "sneakers" in a title is still covered
	 * by its "Footwear" category (and vice versa).
	 *
	 * DELIBERATELY OVER-INCLUSIVE ON FOOTWEAR, CONSERVATIVE ELSEWHERE.
	 * A missed match is the expensive failure: the shopper sends a half-length
	 * photo, the AI has to invent the legs it cannot see, and the result comes
	 * back with stretched shins and no ankles. A false match only asks for a
	 * slightly wider photo than strictly necessary.
	 *
	 * NOT in this list, on purpose:
	 *   • 'adidas'  — the brand. Every Adidas t-shirt would demand a full-length
	 *     photo. The Romanian word for sneakers ('adidasi') is a distinct token
	 *     and IS listed.
	 *   • 'suit', 'outfit', 'basket' — each means something else at least as
	 *     often as it means a full-length item. Shops that need them have the
	 *     `tryvue_product_frame` filter.
	 */
	private const FRAME_FULL_WORDS = array(
		// Footwear — EN
		'shoe', 'shoes', 'sneaker', 'sneakers', 'trainer', 'trainers', 'boot', 'boots',
		'sandal', 'sandals', 'heel', 'heels', 'loafer', 'loafers', 'slipper', 'slippers',
		'footwear', 'flip flops',
		// Footwear — RO
		'pantof', 'pantofi', 'adidasi', 'tenisi', 'gheata', 'ghete', 'cizma', 'cizme',
		'sandale', 'papuci', 'incaltaminte', 'espadrile', 'mocasini', 'balerini', 'slapi',
		// Footwear — ES / FR / DE / IT
		'zapato', 'zapatos', 'calzado', 'botas', 'chaussure', 'chaussures', 'bottes',
		'schuh', 'schuhe', 'stiefel', 'scarpa', 'scarpe', 'stivali',
		// Full-length garments — EN
		'jeans', 'trousers', 'pants', 'leggings', 'jumpsuit', 'overall', 'overalls',
		'tracksuit', 'maxi', 'long dress',
		// Full-length garments — RO
		'blugi', 'pantaloni', 'colanti', 'salopeta', 'salopete', 'trening', 'treninguri',
		'rochie lunga', 'rochii lungi',
		// Full-length garments — ES / FR / DE / IT
		'pantalon', 'pantalones', 'hose', 'jogginghose', 'tuta',
	);

	/**
	 * Words for products worn below the head — a bag on the shoulder, a watch
	 * on the wrist, a belt at the waist. They only ever RAISE the accessories
	 * niche from head-and-shoulders to half-length; on fashion, whose baseline
	 * is already half-length, they change nothing.
	 */
	private const FRAME_BUST_WORDS = array(
		'bag', 'bags', 'handbag', 'backpack', 'rucksack', 'purse', 'tote', 'clutch',
		'watch', 'watches', 'bracelet', 'bangle', 'ring', 'rings', 'belt', 'glove', 'gloves',
		'wallet',
		'geanta', 'genti', 'rucsac', 'poseta', 'ceas', 'ceasuri', 'bratara', 'bratari',
		'inel', 'inele', 'curea', 'curele', 'manusi', 'portofel', 'posete', 'rucsacuri',
		'montre', 'bolso', 'reloj', 'uhr', 'tasche', 'borsa', 'orologio', 'cintura',
	);

	/**
	 * The photo framing this product needs: 'head', 'bust', 'full', or '' when
	 * the product gives no reason to ask for more than its niche's baseline.
	 *
	 * WHY THIS EXISTS AT ALL
	 *   The AI composites onto the photo it is handed. When the body part a
	 *   product belongs on is outside that photo, it has no choice but to
	 *   invent it — and an invented lower body squeezed into the original crop
	 *   comes back distorted, because the try-on prompt also forbids changing
	 *   the frame. Telling the shopper which framing to send is the fix that
	 *   costs nothing at generation time and cannot fail silently.
	 *
	 * WHY NOT SIMPLY ASK EVERYONE FOR A FULL-LENGTH PHOTO
	 *   Because it is the wrong advice for most of a catalog. On a head-to-toe
	 *   photo a pair of earrings is a dozen pixels and the try-on gets WORSE.
	 *   The framing has to follow the product, which is the whole point of
	 *   resolving it per product instead of printing one generic hint.
	 *
	 * Escalation is one-way and resolved in the studio (head < bust < full), so
	 * a necklace selected next to a pair of sneakers still asks for the
	 * full-length photo the sneakers need.
	 */
	private static function product_frame( WC_Product $product ): string {
		$term_ids = array_map( 'intval', (array) $product->get_category_ids() );

		// ── THE SHOP OWNER'S OWN ANSWER COMES FIRST ─────────────────────────
		//
		// The word lists below are retail-generic and cover six languages. That
		// is a good default and a poor guarantee: a Polish, Hungarian, Dutch or
		// Czech catalogue matches none of them, and neither does a boutique
		// whose products are named by SKU. Those shops got no framing guidance
		// at all — which is not a cosmetic gap, it is the case the whole
		// mechanism exists for. A shopper sends a half-length photo, the model
		// has to invent the legs it cannot see, and the try-on comes back with
		// stretched shins and no ankles.
		//
		// So the owner can now answer it directly, per category, in Modules &
		// categories. It is one decision per category, made once, by the person
		// who knows their catalogue — and it is checked before any guessing.
		// Highest framing wins when a product sits in several mapped categories,
		// because the framing has to satisfy every item in the photo.
		$configured = self::configured_frame( $term_ids );
		if ( '' !== $configured ) {
			return $configured;
		}

		$haystack = $product->get_name();

		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$haystack .= ' ' . $term->name;
			}
		}

		// Fold accents, case and every separator into single spaces, then pad
		// the ends. That turns "Sneakers/Trainers", "Pantofi-sport" and
		// "ADIDAȘI" into space-delimited tokens, which is what makes the plain
		// ' word ' test below both whole-word correct and phrase-capable
		// ("rochie lunga") without a regex per keyword.
		$haystack = strtolower( remove_accents( $haystack ) );
		$haystack = ' ' . trim( preg_replace( '/[^a-z0-9]+/', ' ', $haystack ) ) . ' ';

		$frame = '';
		if ( self::haystack_has( $haystack, self::FRAME_FULL_WORDS ) ) {
			$frame = 'full';
		} elseif ( self::haystack_has( $haystack, self::FRAME_BUST_WORDS ) ) {
			$frame = 'bust';
		}

		/**
		 * Filters the photo framing a product asks of the shopper.
		 *
		 * The built-in word lists are retail-generic and cannot know a shop's
		 * own vocabulary — a boutique whose whole catalog is called "Modele" by
		 * SKU matches nothing. Return 'head', 'bust' or 'full' to override, or
		 * '' to fall back to the niche baseline.
		 *
		 * @param string     $frame   'head' | 'bust' | 'full' | ''.
		 * @param WC_Product $product The product being described.
		 */
		$frame = (string) apply_filters( 'tryvue_product_frame', $frame, $product );

		return in_array( $frame, array( 'head', 'bust', 'full' ), true ) ? $frame : '';
	}

	/**
	 * Framing levels, weakest to strongest. A product asks for AT LEAST its
	 * level; a selection asks for the strongest level any of its items asks for.
	 */
	private static function frame_rank( string $frame ): int {
		$ranks = array( 'head' => 1, 'bust' => 2, 'full' => 3 );
		return $ranks[ $frame ] ?? 0;
	}

	/**
	 * The framing the shop owner assigned to any of these categories, or '' when
	 * none of them carries one.
	 *
	 * Stored as `category_frames` => [ 'head'|'bust'|'full' => [ term_id, … ] ],
	 * which is the same shape (and the same admin control) as the module
	 * category mapping next to it — one list of categories per choice, rather
	 * than a dropdown repeated once per category on a shop that has hundreds.
	 *
	 * Subcategories are NOT walked. A category tree is the shop's own
	 * vocabulary and inheritance would guess at it; "Footwear" being full-length
	 * says nothing certain about a "Shoe care" child of it.
	 *
	 * @param int[] $term_ids The product's category ids.
	 */
	private static function configured_frame( array $term_ids ): string {
		if ( empty( $term_ids ) ) {
			return '';
		}
		$frames = (array) TryVue::instance()->get_setting( 'category_frames', array() );
		if ( empty( $frames ) ) {
			return '';
		}

		$best = '';
		foreach ( array( 'head', 'bust', 'full' ) as $frame ) {
			$mapped = array_map( 'intval', (array) ( $frames[ $frame ] ?? array() ) );
			if ( $mapped && array_intersect( $term_ids, $mapped ) && self::frame_rank( $frame ) > self::frame_rank( $best ) ) {
				$best = $frame;
			}
		}
		return $best;
	}

	/** True when any of $words appears as a whole token in a space-padded $haystack. */
	private static function haystack_has( string $haystack, array $words ): bool {
		foreach ( $words as $word ) {
			if ( false !== strpos( $haystack, ' ' . $word . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Variation-defining attributes (label + selectable options).
	 *
	 * Public because the AI Shopping Assistant hydrates the same options onto
	 * its product cards. Going through product_payload() to reach them would
	 * also build the full image gallery and the niche-module mapping — work the
	 * chat card has no use for, paid once per recommended product per message.
	 */
	public static function variation_attributes( WC_Product_Variable $product ): array {

		$out        = array();
		$attributes = $product->get_variation_attributes(); // [ taxonomy => [values] ]
		foreach ( $attributes as $attribute_name => $options ) {
			$taxonomy = $attribute_name;
			$key      = 'attribute_' . sanitize_title( $attribute_name );
			$choices  = array();

			if ( taxonomy_exists( $taxonomy ) ) {
				// Global attribute (pa_size, pa_color…) — resolve slug => name.
				$label = wc_attribute_label( $taxonomy );
				foreach ( $options as $slug ) {
					$term = get_term_by( 'slug', $slug, $taxonomy );
					$choices[] = array(
						'value' => $slug,
						'label' => $term ? $term->name : $slug,
					);
				}
			} else {
				// Custom product attribute — values ARE the labels.
				$label = wc_attribute_label( $attribute_name, $product );
				foreach ( $options as $val ) {
					$choices[] = array(
						'value' => $val,
						'label' => $val,
					);
				}
			}

			$out[] = array(
				'key'     => $key,
				'label'   => html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ),
				'options' => $choices,
			);
		}
		return $out;
	}

	/**
	 * Map every purchasable variation → its attributes, id, price and stock.
	 * Public for the same reason as variation_attributes() above.
	 */
	public static function variation_matrix( WC_Product_Variable $product ): array {
		$rows = array();
		foreach ( $product->get_available_variations() as $v ) {
			$attrs = array();
			foreach ( (array) $v['attributes'] as $k => $val ) {
				$attrs[ $k ] = (string) $val; // "" means "any"
			}
			$rows[] = array(
				'id'      => (int) $v['variation_id'],
				'attrs'   => $attrs,
				'inStock' => ! empty( $v['is_in_stock'] ),
				// A variation carries the same sale markup a product does, so it
				// needs the same treatment — otherwise choosing a discounted size
				// prints the screen-reader prose into the config popup.
				'price'   => self::price_to_text( (string) ( $v['price_html'] ?? '' ) ),
			);
		}
		return $rows;
	}



	/** Frontend requests must carry a valid WP nonce (blocks external abuse). */
	/**
	 * @return true|WP_Error True when the caller may proceed, else the reason.
	 */
	public function frontend_permission( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! wp_verify_nonce( (string) $nonce, 'wp_rest' ) ) {
			// SAY WHICH FAILURE THIS IS. Returning a bare `false` made WordPress
			// answer both of this method's two rejections with the same generic
			// `rest_forbidden`, and the studio cannot tell them apart from the
			// outside: a stale nonce is worth transparently refreshing and
			// replaying (that is what keeps try-on working behind a page cache),
			// while a lapsed licence is worth nothing but a clean stop. Sharing
			// one code meant every request on an expired store fetched a new
			// nonce and replayed itself, doubling the load to reach the same
			// refusal. The nonce failure keeps WordPress's own code so the
			// existing refresh path still recognises it.
			return new WP_Error(
				'rest_cookie_invalid_nonce',
				__( 'Cookie check failed.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		// LICENSE GATE on EVERY route: without an activated license AND a live
		// subscription confirmed by the server, the plugin's entire REST
		// surface is dead — no product search, no categories, no generation,
		// no status polling, no credit packs, no cart helper. The plugin is
		// intentionally useless without an active TryVue subscription.
		if ( ! $this->plugin->license->can_generate() ) {
			return new WP_Error(
				'tryvue_inactive',
				__( 'Virtual try-on is not available right now.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Variation attributes + matrix for a single product.
	 *
	 * Called once, when the shopper adds a product to the selection. Deliberately
	 * NOT cached: the matrix carries per-variation stock, and serving a cached
	 * "in stock" for a variation that just sold out sends the shopper into an
	 * add-to-cart failure. The cost is one request per configured product, which
	 * is exactly the work the old eager payload was doing ten times over.
	 */
	public function product_options( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request->get_param( 'id' ) ) );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'tryvue_bad_product', __( 'Product not found.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( ! $product instanceof WC_Product_Variable ) {
			// A simple product has nothing to configure. Answering with empty
			// arrays (rather than an error) lets the studio treat "loaded with no
			// options" and "nothing to load" as the same, simpler state.
			return rest_ensure_response( array(
				'id'         => $product->get_id(),
				'attributes' => array(),
				'variations' => array(),
			) );
		}

		return rest_ensure_response( array(
			'id'         => $product->get_id(),
			'attributes' => self::variation_attributes( $product ),
			'variations' => self::variation_matrix( $product ),
		) );
	}

	/**
	 * Hierarchical product category tree for the popup filter.
	 *
	 * Cached for 15 minutes. The tree is identical for every visitor and changes
	 * only when the shop's taxonomy does, but it was rebuilt from scratch on
	 * every studio open — a full `get_terms()` plus a recursive walk, on a store
	 * that may have thousands of categories.
	 */
	public function categories() {
		$cache_key = 'tryvue_cats_' . (int) get_option( 'tryvue_cat_cache_v', 0 ) . '_' . get_locale();
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return rest_ensure_response( array( 'categories' => $cached ) );
		}

		$terms = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
		) );
		if ( is_wp_error( $terms ) ) {
			return rest_ensure_response( array( 'categories' => array() ) );
		}
		$by_parent = array();
		foreach ( $terms as $t ) {
			$by_parent[ (int) $t->parent ][] = $t;
		}
		$out  = array();
		$walk = function ( $parent, $depth ) use ( &$walk, &$by_parent, &$out ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $t ) {
				$out[] = array(
					'id'    => (int) $t->term_id,
					'name'  => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
					'depth' => (int) $depth,
					'count' => (int) $t->count,
				);
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		set_transient( $cache_key, $out, 15 * MINUTE_IN_SECONDS );
		return rest_ensure_response( array( 'categories' => $out ) );
	}

	/**
	 * Product search for the popup sidebar.
	 * Default view = module's mapped categories (curated). As soon as the
	 * shopper searches or picks a category, the WHOLE shop is queried.
	 */
	public function search_products( WP_REST_Request $request ) {
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$category = absint( $request->get_param( 'category' ) );
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );
		$module   = sanitize_key( (string) $request->get_param( 'module' ) );
		$orderby  = sanitize_key( (string) $request->get_param( 'orderby' ) );

		$q = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'paged'          => $page,
			'no_found_rows'  => false,
			// AI NEEDS AN IMAGE. This used to be a post-query `continue`, which
			// silently broke pagination: a page whose ten products all lacked a
			// featured image came back empty while `hasMore` was still true, and
			// the studio rendered "No products found" with no way forward. Moving
			// the condition into the query makes the count, the page and the
			// "load more" flag describe the same set of products.
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'EXISTS',
				),
			),
		);
		if ( $search ) {
			$q['s'] = $search;
		}

		// CATALOG VISIBILITY. Products the shop hid from catalog + search are
		// hidden for a reason — technical bundles, support items, and the store's
		// OWN credit packs, which the studio would otherwise offer as things to
		// try on. WooCommerce models this as the `exclude-from-catalog` /
		// `exclude-from-search` product_visibility terms.
		$hidden = array();
		foreach ( array( 'exclude-from-catalog', 'exclude-from-search' ) as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_visibility' );
			if ( $term ) {
				$hidden[] = (int) $term->term_taxonomy_id;
			}
		}
		if ( $hidden ) {
			$q['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => $hidden,
					'operator' => 'NOT IN',
				),
			);
		}

		switch ( $orderby ) {
			case 'price_asc':
				$q['orderby']  = 'meta_value_num';
				$q['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['order']    = 'ASC';
				break;
			case 'price_desc':
				$q['orderby']  = 'meta_value_num';
				$q['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['order']    = 'DESC';
				break;
			case 'title':
				$q['orderby'] = 'title';
				$q['order']   = 'ASC';
				break;
			default:
				$q['orderby'] = 'date';
				$q['order']   = 'DESC';
		}

		// Category filter (includes subcategories). Explicit filter or search
		// overrides the module mapping so shoppers can reach the whole shop.
		// APPENDED, never assigned: the visibility clause above must survive the
		// category filter. Overwriting `tax_query` here was how hidden products
		// used to reappear the moment a shopper picked a category.
		$mapping = (array) $this->plugin->get_setting( 'category_mapping', array() );
		if ( $category ) {
			$q['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => array( $category ),
				'include_children' => true,
			);
		} elseif ( ! $search && $module && ! empty( $mapping[ $module ] ) ) {
			$term_ids = array_map( 'absint', (array) $mapping[ $module ] );
			if ( $term_ids ) {
				$q['tax_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'taxonomy'         => 'product_cat',
					'field'            => 'term_id',
					'terms'            => $term_ids,
					'include_children' => true,
				);
			}
		}
		if ( ! empty( $q['tax_query'] ) && count( $q['tax_query'] ) > 1 ) {
			$q['tax_query']['relation'] = 'AND';
		}

		$query = new WP_Query( $q );
		$items = array();
		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post );
			if ( ! $product ) {
				continue;
			}
			$image_id = $product->get_image_id();
			if ( ! $image_id ) {
				continue; // belt and braces — the query already requires one
			}
			$items[] = self::product_payload( $product, $image_id );
		}

		return rest_ensure_response( array(
			'products' => $items,
			'page'     => $page,
			'hasMore'  => $page < (int) $query->max_num_pages,
		) );
	}

	/** Proxy a generation request to the TryVue API. */
	public function generate( WP_REST_Request $request ) {
		if ( ! $this->plugin->license->can_generate() ) {
			return new WP_Error( 'tryvue_inactive', __( 'Virtual try-on is not available right now.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 403 ) );
		}

		// GRACEFUL PAUSE: credits (almost) exhausted → reply with a calm,
		// customer-safe maintenance message BEFORE anything reaches the API, so
		// a shopper who still has the studio open never sees a raw failure.
		if ( $this->plugin->license->service_paused() ) {
			return new WP_Error(
				'tryvue_paused',
				__( 'The try-on studio is getting a quick tune-up — please check back in a little while. Thank you for your patience!', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 503 )
			);
		}

		// ── BURST THROTTLE (always on) ──────────────────────────────────────
		// Every route here is gated on a `wp_rest` nonce, but for logged-out
		// shoppers that nonce is not a secret: it is the same value for every
		// visitor and /tryvue/v1/nonce hands out a fresh one to anybody who
		// asks (it has to — that is what keeps the studio working behind a page
		// cache). So the nonce proves "a browser on this site", nothing more,
		// and the only thing standing between a `for` loop and the store's
		// credit balance is a rate limit.
		//
		// The daily limit below is the shop owner's dial and may legitimately be
		// off. This one is not configurable: a real shopper cannot start six
		// try-ons in a minute — each takes 15-60 seconds and they are looking at
		// the result — so the ceiling costs nothing and closes the loop.
		if ( ! $this->allow_burst() ) {
			return new WP_Error(
				'tryvue_rate_limited',
				__( 'Too many try-ons in a row — please wait a moment and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 429 )
			);
		}

		// Optional end-user daily limit (shop admin configurable), enforced on
		// two axes: per visitor, which is the unit a real shopper comes in, and
		// per IP, which is the unit a script cannot throw away by dropping its
		// cookie. See under_daily_limit().
		//
		// CHECKED here, COUNTED after the platform accepts the job — counting up
		// front meant a malformed request, an out-of-stock product or an upstream
		// failure silently ate a shopper's daily allowance for a try-on they
		// never received.
		$daily_limit = self::visitor_daily_limit( $this->plugin );
		if ( ! $this->under_daily_limit( $daily_limit ) ) {
			return new WP_Error( 'tryvue_visitor_limit', __( 'Daily try-on limit reached. Please come back tomorrow.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 429 ) );
		}

		$mode        = sanitize_key( (string) $request->get_param( 'mode' ) );
		$base_image  = (string) $request->get_param( 'baseImage' ); // data URI
		$product_ids = array_map( 'absint', (array) $request->get_param( 'productIds' ) );

		// A module has TWO names: the `id` every entitlement, setting and
		// category mapping is written in, and the `mode` that goes on the wire
		// to the AI gateway. For the three built-in niches they are the same
		// string, and this route used to hand the mode straight to functions
		// that wanted an id — correct by coincidence, and silently wrong for any
		// niche added through the documented `tryvue_modules` filter. Resolve it
		// once, here, and use the id for every gate below.
		$module_id = $this->plugin->modules->id_for_mode( $mode );

		// SHOPPER'S OWN ITEM PHOTOS — things this store does not sell, sent as
		// data URIs. Rejected outright (rather than dropped, the way an
		// unentitled `scene` is) because they can cost the shopper credits: a
		// request that quietly loses them would produce a try-on nobody asked
		// for, and the loss would only be visible in the result.
		$uploads = array();
		$raw_uploads = (array) $request->get_param( 'uploads' );
		if ( $raw_uploads ) {
			if ( ! $this->plugin->modules->uploads_enabled( $module_id ) ) {
				return new WP_Error(
					'tryvue_uploads_locked',
					__( 'Adding your own photos is not available here.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					array( 'status' => 403, 'code' => 'uploads_locked' )
				);
			}
			$upload_bytes = 0;
			foreach ( $raw_uploads as $raw ) {
				$img = self::normalize_upload( is_string( $raw ) ? $raw : '' );
				if ( '' === $img ) {
					return new WP_Error(
						'tryvue_bad_image',
						__( 'One of your photos could not be read. Please try another image.', 'mirrolo-virtual-try-on-for-woocommerce' ),
						array( 'status' => 400 )
					);
				}
				// Per-photo is not enough on its own: nine photos just under the
				// ceiling still add up to a body the platform will refuse. Same
				// total the platform enforces, counted in the same unit (decoded
				// bytes), so the two never disagree.
				$upload_bytes += self::data_uri_bytes( $img );
				if ( $upload_bytes > self::MAX_UPLOADS_TOTAL_BYTES ) {
					return new WP_Error(
						'tryvue_image_too_large',
						__( 'Those photos are too large together — please remove one or use smaller images.', 'mirrolo-virtual-try-on-for-woocommerce' ),
						array( 'status' => 400 )
					);
				}
				$uploads[] = $img;
			}
		}

		// BACKEND-DRIVEN: max items per generation is set by the package
		// entitlement (1–9). SeedDream accepts at most 10 input images
		// (1 person/room photo + up to 9 items).
		$max_products = max( 1, (int) $this->plugin->license->max_products() );
		list( $product_ids, $uploads ) = self::share_budget( $product_ids, $uploads, $max_products );

		// END-USER CREDITS GATE (shop's own credit economy — Complete/Premium).
		// When the store has switched the feature ON in metered mode, decide up
		// front whether THIS customer may run a try-on and how much it costs —
		// including whatever the owner charges per uploaded photo, which is why
		// this runs AFTER the uploads have been validated and capped. When the
		// feature is off / unlimited (or the package doesn't grant it),
		// authorize() returns ok/cost=0 and nothing below changes.
		$auth = $this->plugin->credits->authorize( null, count( $uploads ) );
		if ( empty( $auth['ok'] ) ) {
			if ( 'login_required' === $auth['code'] ) {
				return new WP_Error(
					'tryvue_login_required',
					__( 'Please sign in to your account to use virtual try-on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					array( 'status' => 401, 'code' => 'login_required' )
				);
			}
			// insufficient_credits (or any other block).
			return new WP_Error(
				'tryvue_insufficient_credits',
				__( 'You’re out of try-on credits. Purchase a credit pack to keep trying products on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 402, 'code' => 'insufficient_credits' )
			);
		}

		// BACKEND-DRIVEN: the optional "scene / destination" free-text prompt.
		// Delegated to the module registry rather than re-derived here, because
		// it is a THREE-way gate — fashion-only, package must grant
		// `sceneDescription`, and the shop owner must have ticked the niche —
		// and this route was only checking the first two. That gap let a forged
		// request inject prompt text into a store whose owner had deliberately
		// switched the field off. It is also exactly the value the studio was
		// localized with, so client and server now agree by construction.
		$scene = $this->plugin->modules->scene_enabled( $module_id )
			? sanitize_text_field( (string) $request->get_param( 'scene' ) )
			: '';


		// Optional per-product image override: { "<productId>": <attachmentId> }.
		// Lets the shopper send a specific gallery image to the AI (e.g. a clean
		// product shot) instead of the featured image. Each id is validated below
		// against the product's own gallery, so a forged id can't leak arbitrary media.
		$product_images = (array) $request->get_param( 'productImages' );

		// HOME-DECOR ONLY: how to place the products in the room —
		//   'replace' = swap the room's existing furniture for the selection,
		//   'furnish' = arrange the selection into an (empty) room.
		// Any other value/module is ignored server-side.
		//
		// Keyed on the module ID, not the wire `mode`, for the same reason every
		// other gate above is: the studio decides whether to send this field from
		// `state.module` — an ID (see decorModeEnabledForModule in tryvue.js) —
		// so reading it off the mode here meant client and server were answering
		// the same question from two different names. Identical for the three
		// built-in niches, and correct for one registered through the documented
		// `tryvue_modules` filter, which is exactly what id_for_mode() exists for.
		$decor_mode = '';

		if ( 'homedecor' === $module_id ) {
			$raw        = sanitize_key( (string) $request->get_param( 'decorMode' ) );
			$decor_mode = in_array( $raw, array( 'replace', 'furnish' ), true ) ? $raw : 'furnish';
		}



		if ( ! $mode || ! $base_image || ( empty( $product_ids ) && empty( $uploads ) ) ) {
			return new WP_Error( 'tryvue_bad_request', __( 'Missing photo or products.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// BACKEND-DRIVEN gate (defense-in-depth): the requested mode must be a
		// niche module the current package unlocks. The server is the
		// authoritative gate on every /generate call, but we reject a locked
		// mode locally too so a forged request never even leaves the site and
		// the shopper gets an immediate, clean response instead of a round-trip.
		if ( '' === $module_id || ! $this->plugin->license->module_allowed( $module_id ) ) {
			return new WP_Error( 'tryvue_mode_locked', __( 'This try-on mode is not available on this store.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 403 ) );
		}

		if ( ! preg_match( '#^data:image/(jpeg|png|webp);base64,#', $base_image ) ) {
			return new WP_Error( 'tryvue_bad_image', __( 'Invalid image format.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}
		// ~8 MB base64 ceiling.
		if ( strlen( $base_image ) > 8 * 1024 * 1024 ) {
			return new WP_Error( 'tryvue_image_too_large', __( 'Photo is too large (max 6MB).', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// Build product payload with public image URLs.
		$products = array();
		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product || 'publish' !== $product->get_status() ) {
				continue;
			}

			// Resolve which image to send to the AI. Default = the featured image,
			// but the shopper may have picked a specific gallery image. We ONLY
			// accept an attachment id that truly belongs to THIS product (featured
			// or gallery) so a forged request can never leak unrelated media.
			$image_id  = (int) $product->get_image_id();
			$chosen_id = isset( $product_images[ $pid ] ) ? absint( $product_images[ $pid ] ) : 0;
			if ( $chosen_id ) {
				$allowed = array_merge(
					array( $image_id ),
					array_map( 'intval', (array) $product->get_gallery_image_ids() )
				);
				if ( in_array( $chosen_id, $allowed, true ) ) {
					$image_id = $chosen_id;
				}
			}

			$image_url = wp_get_attachment_image_url( $image_id, 'large' );
			if ( ! $image_url ) {
				continue;
			}
			$products[] = array(
				'id'       => (string) $pid,
				'title'    => $product->get_name(),
				'imageUrl' => $image_url,
			);
		}

		// NO SILENT UNDER-DELIVERY. The loop above skips a product that was
		// unpublished, deleted or stripped of its image between the moment the
		// shopper picked it and the moment they pressed Generate. Skipping is
		// the right handling — we cannot send an image that no longer exists —
		// but it was happening on the way to a charge: the shopper paid for the
		// selection they made and received a try-on missing part of it, with
		// nothing anywhere saying so.
		//
		// The platform already refuses this exact shape on its own side, in as
		// many words ("silent truncation of paid work is the worst possible
		// failure mode" — FalService::buildGarmentTryonPayload). The same rule
		// has to hold here, where the shopper's own wallet is what gets debited
		// a few lines further down. Refusing costs them a refresh; the
		// alternative costs them money for something they did not get.
		if ( count( $products ) !== count( $product_ids ) ) {
			return new WP_Error(
				'tryvue_product_unavailable',
				__( 'One of the products you selected is no longer available. Please refresh the page and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		// The shopper's own photos travel in the SAME list, flagged as uploads —
		// that is what keeps one shared per-generation budget and lets the AI
		// gateway treat every item identically. The title is not decoration: it
		// is read out to the model as "Figure N: <title>", so it says what the
		// picture actually is for this niche.
		foreach ( $uploads as $i => $data_uri ) {
			$products[] = array(
				'id'       => 'upload-' . ( $i + 1 ),
				'title'    => self::upload_title( $mode ),
				'imageUrl' => $data_uri,
				'source'   => 'upload',
			);
		}

		if ( empty( $products ) ) {
			return new WP_Error( 'tryvue_no_products', __( 'Selected products have no images.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$body = array(
			'mode'       => $mode,
			'baseImage'  => $base_image,
			'products'   => $products,
			// A pseudonymous handle for the shopper, used by the platform to spot
			// abuse patterns. Derived from the resolved client IP rather than
			// REMOTE_ADDR: behind a CDN the latter is the proxy, so every shopper
			// on the store hashed to the SAME ref and the signal was worthless.
			// Salted so the value cannot be reversed back to an address.
			'endUserRef' => substr( hash_hmac( 'sha256', $this->client_ip(), wp_salt( 'nonce' ) ), 0, 12 ),
		);
		// Only send the scene when the package unlocks it and one was provided.
		if ( '' !== $scene ) {
			$body['scene'] = $scene;
		}
		// Home-decor placement mode (replace vs furnish) — only for that niche.
		if ( '' !== $decor_mode ) {
			$body['decorMode'] = $decor_mode;
		}


		// ── END-USER CREDITS: DEBIT FIRST, THEN SUBMIT ──────────────────────
		//
		// The charge used to happen AFTER the platform accepted the job, which
		// left a window where two tabs could both pass authorize(), both get
		// their job queued, and the second one then fail on spend() — with the
		// generation already running and burning the SHOP's platform credits for
		// a try-on nobody was billed for.
		//
		// Reserving first closes it: the wallet is the thing that can be raced,
		// so the wallet is what we settle first. If the submission then fails we
		// hand the credits straight back, which is the same guarantee the
		// platform gives the shop owner for its own credits.
		$hold_ref     = '';
		$hold_user    = 0;
		$hold_amount  = 0;
		if ( ! empty( $auth['cost'] ) && $auth['user_id'] > 0 ) {
			$hold_user   = (int) $auth['user_id'];
			$hold_amount = (int) $auth['cost'];
			// Unique, unguessable hold ref — re-keyed to spend:<generationId>
			// below, which is what refund_for_generation() looks for later.
			$hold_ref = 'hold:' . wp_generate_uuid4();
			$new_bal  = $this->plugin->credits->spend(
				$hold_user,
				$hold_amount,
				__( 'AI virtual try-on', 'mirrolo-virtual-try-on-for-woocommerce' ),
				$hold_ref
			);
			if ( -1 === $new_bal ) {
				return new WP_Error(
					'tryvue_insufficient_credits',
					__( 'You’re out of try-on credits. Purchase a credit pack to keep trying products on.', 'mirrolo-virtual-try-on-for-woocommerce' ),
					array( 'status' => 402, 'code' => 'insufficient_credits' )
				);
			}
		}

		$result = $this->plugin->api->post( '/generate', $body );

		if ( is_wp_error( $result ) ) {
			// The platform rejected the job — give the shopper's credits back
			// immediately. Without this, a platform outage would quietly drain
			// every shopper's wallet one failed attempt at a time.
			if ( $hold_ref ) {
				$this->plugin->credits->refund(
					$hold_user,
					$hold_amount,
					__( 'Refund — try-on could not be started', 'mirrolo-virtual-try-on-for-woocommerce' ),
					$hold_ref
				);
			}
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
			return new WP_Error( 'tryvue_generate_failed', $this->friendly_error( $result->get_error_message() ), array( 'status' => $status ) );
		}

		// The platform returns the job id as `generationId` (see the JS poll
		// contract); `id` is kept as a defensive fallback.
		$gen_id = isset( $result['generationId'] ) ? (string) $result['generationId'] : ( isset( $result['id'] ) ? (string) $result['id'] : '' );

		// Re-key the reservation to the generation so a later failure can be
		// refunded exactly once, by id.
		if ( $hold_ref && '' !== $gen_id ) {
			$this->plugin->credits->rekey_spend( $hold_ref, 'spend:' . $gen_id );
		}
		if ( $hold_ref ) {
			// Surface the shopper's remaining wallet balance to the frontend.
			$result['endUserCredits'] = (int) $this->plugin->credits->balance( $hold_user );
		}

		// COUNT THE TRY-ON NOW — the job exists, the shopper got what the quota
		// is for. Anything that failed before this point cost them nothing.
		$this->count_daily_try_on( $daily_limit );

		// POLL TOKEN: bind the status endpoint to the visitor who started this
		// generation. See generation_status() for why.
		if ( '' !== $gen_id ) {
			$result['pollToken'] = self::poll_token( $gen_id );
		}

		// Keep the cached credit balance in sync so the admin dashboard is accurate.
		if ( isset( $result['creditsBalance'] ) ) {
			// Signed write — keeps the tamper-resistant status snapshot valid.
			$this->plugin->license->update_cached_credits( (int) $result['creditsBalance'] );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Poll generation status.
	 *
	 * ACCESS CONTROL: this route proxies to the platform using the STORE's
	 * license, and the platform only checks that the generation belongs to that
	 * license — not to the shopper asking. Any visitor holding a generation id
	 * could therefore read another shopper's `resultUrl`, which on this product
	 * is a photograph of a real person's face. Ids are UUIDs so they cannot be
	 * guessed, but "unguessable" is not an access control: ids travel through
	 * logs, analytics, referrers and shared links.
	 *
	 * So every id is accompanied by a token this site issued at generate() time,
	 * HMAC'd with the site's own nonce salt. It costs one hash to verify, needs
	 * no session or cookie, and makes a leaked id useless on its own.
	 */
	public function generation_status( WP_REST_Request $request ) {
		$id    = sanitize_text_field( (string) $request['id'] );
		$token = sanitize_text_field( (string) $request->get_param( 'token' ) );
		if ( '' === $id || ! hash_equals( self::poll_token( $id ), $token ) ) {
			return new WP_Error(
				'tryvue_status_denied',
				__( 'We’re still working on it — please hold on a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}
		$result = $this->plugin->api->get( '/generations/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			// CUSTOMER-SAFE: never proxy a raw upstream error ("API error
			// (HTTP 500)", timeouts, JSON noise) to the shopper's browser.
			return new WP_Error(
				'tryvue_status_failed',
				__( 'We’re still working on it — please hold on a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				array( 'status' => 500 )
			);
		}

		// CUSTOMER-SAFE: a FAILED/REFUNDED generation carries the raw provider
		// error in `errorMessage` (useful in server logs, never for shoppers).
		// Replace it with a calm, friendly message before it reaches the storefront.
		if ( is_array( $result ) && isset( $result['status'] ) && in_array( $result['status'], array( 'FAILED', 'REFUNDED' ), true ) ) {

			// END-USER CREDITS: the shopper was charged the moment the job was
			// accepted (see generate()), but the generation ultimately failed —
			// so give their credits back. The platform already refunds the SHOP
			// OWNER server-side; without this the shopper alone eats the cost of
			// a failure they didn't cause.
			//
			// Safe on a polling endpoint: refund_for_generation() requires an
			// existing spend row and add() dedupes on the "refund:spend:<id>"
			// ref, so repeated polls refund exactly once.
			$refunded = 0;
			if ( isset( $this->plugin->credits ) ) {
				$refunded = (int) $this->plugin->credits->refund_for_generation( $id );
			}

			$result['errorMessage'] = $this->friendly_error(
				(string) ( $result['errorMessage'] ?? '' ),
				$refunded > 0
			);

			// Surface the restored wallet balance so the widget can update the
			// shopper's credit counter without a page reload.
			//
			// Read against the wallet that was actually CHARGED, which is the
			// one the refund just landed in — not get_current_user_id(), which
			// is only the same user for as long as the polling browser is still
			// signed in as the one that paid.
			if ( $refunded > 0 ) {
				$charged                   = $this->plugin->credits->spend_user_for_generation( $id );
				$result['endUserCredits']  = (int) $this->plugin->credits->balance( $charged );
				$result['creditsRefunded'] = $refunded;
			}
		}

		return rest_ensure_response( $result );
	}

	/* ===================================================================== */
	/*  SHOPPER-SUPPLIED ITEM PHOTOS                                          */
	/* ===================================================================== */

	/**
	 * Ceiling for ONE uploaded item photo, in DECODED bytes.
	 *
	 * THE UNIT IS THE WHOLE POINT. This used to be a ceiling on the base64
	 * STRING (2,200,000 characters) while the platform measures the bytes those
	 * characters decode to — and base64 is 4/3 the size of what it carries. So
	 * the two numbers never described the same thing: the plugin was refusing
	 * anything over ~1.65 MB while the platform accepts 4 MB, which made it
	 * roughly two and a half times stricter than the service it fronts.
	 *
	 * That gap had teeth. The studio re-encodes every photo the same way
	 * (JPEG, 1600px longest edge, q0.9 — see MAX_IMAGE_EDGE in tryvue.js), so a
	 * dense-texture item photo that landed over the old ceiling was refused with
	 * "please try another image" — and every other image the shopper picked came
	 * back through the identical pipeline and was refused too. A dead end with
	 * an instruction that could not resolve it.
	 *
	 * Measured exactly as the platform measures it (see data_uri_bytes), with
	 * the platform's own two numbers, so a photo this store accepts is a photo
	 * the platform accepts.
	 */
	const MAX_UPLOAD_BYTES = 4194304; // 4 MB decoded

	/** Ceiling for ALL uploaded photos in one try-on, in DECODED bytes. */
	const MAX_UPLOADS_TOTAL_BYTES = 12582912; // 12 MB decoded

	/**
	 * Decoded size of a base64 data URI, without materializing the payload.
	 *
	 * base64 carries three bytes in every four characters, so the length of the
	 * part after the comma is all we need. Deliberately identical to the
	 * platform's own calculation (GenerationsService::assertUploadsAllowed) —
	 * two ceilings that agree on the number but not on how to measure it are
	 * two different ceilings.
	 */
	private static function data_uri_bytes( string $uri ): int {
		$comma = strpos( $uri, ',' );
		if ( false === $comma ) {
			return 0;
		}
		return (int) floor( ( strlen( $uri ) - $comma - 1 ) * 0.75 );
	}

	/**
	 * Fit a request's items into the package's per-generation budget.
	 *
	 * ONE SHARED BUDGET is the whole rule: catalog products and the shopper's
	 * own photos draw from the same allowance, so on a plan of 9, three
	 * uploaded photos leave room for six products — never nine plus three.
	 *
	 * When a request somehow overflows anyway, the store's own products are the
	 * ones kept: they are what leads to a sale. The studio stops the shopper at
	 * the limit long before this, so in practice nothing is ever dropped here —
	 * this is the floor under a forged or stale request.
	 *
	 * @param array $product_ids Catalog product ids.
	 * @param array $uploads     Validated upload data URIs.
	 * @param int   $max         Items allowed in one generation (1–9).
	 * @return array{0:array,1:array} The trimmed products and uploads.
	 */
	public static function share_budget( array $product_ids, array $uploads, int $max ): array {
		$max         = max( 1, $max );
		$product_ids = array_slice( array_values( array_filter( $product_ids ) ), 0, $max );
		$uploads     = array_slice( array_values( $uploads ), 0, max( 0, $max - count( $product_ids ) ) );
		return array( $product_ids, $uploads );
	}

	/**
	 * Validate one shopper-supplied item photo, returning '' for anything we
	 * will not forward.
	 *
	 * Only inline data URIs are accepted — never a URL. A URL would make the AI
	 * gateway fetch a host of the caller's choosing, which is a different and
	 * much larger thing than "try this jacket on". A cheap length gate runs
	 * BEFORE the pattern match because a regex over a multi-megabyte string from
	 * an anonymous visitor is itself part of what we are defending against; the
	 * exact ceiling is applied after, on a string we now know is a well-formed
	 * image data URI. The platform re-validates the identical contract on its
	 * side, in the same unit — see data_uri_bytes().
	 */
	private static function normalize_upload( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		// Cheapest possible bound on the work below: base64 is 4/3 of what it
		// carries, so nothing longer than this can decode within the ceiling.
		// The slack covers the `data:image/jpeg;base64,` prefix and padding.
		if ( strlen( $raw ) > intdiv( self::MAX_UPLOAD_BYTES * 4, 3 ) + 64 ) {
			return '';
		}
		if ( ! preg_match( '#^data:image/(png|jpe?g|webp);base64,[A-Za-z0-9+/=]+$#', $raw ) ) {
			return '';
		}
		return self::data_uri_bytes( $raw ) > self::MAX_UPLOAD_BYTES ? '' : $raw;
	}

	/**
	 * What an uploaded photo IS, per niche. This string is not cosmetic: the AI
	 * gateway reads the item list to the model as "Figure N: <title>", so a
	 * generic label ("upload-1") describes nothing and a wrong one describes the
	 * wrong thing.
	 */
	private static function upload_title( string $mode ): string {
		switch ( $mode ) {
			case 'homedecor':
				return __( 'Furniture or decor item from the customer’s own photo', 'mirrolo-virtual-try-on-for-woocommerce' );
			case 'accessories':
				return __( 'Accessory from the customer’s own photo', 'mirrolo-virtual-try-on-for-woocommerce' );
			default:
				return __( 'Garment from the customer’s own photo', 'mirrolo-virtual-try-on-for-woocommerce' );
		}
	}

	/* ===================================================================== */
	/*  VISITOR IDENTITY, THROTTLING AND POLL TOKENS                          */
	/* ===================================================================== */

	/** Cookie holding the anonymous visitor token used for per-visitor limits. */
	const VISITOR_COOKIE = 'tryvue_visitor';

	/** Try-ons a single visitor may start per minute, whatever the daily limit is. */
	const BURST_PER_MINUTE = 5;

	/** Default daily try-ons per visitor on a store that never touched the setting. */
	const DEFAULT_DAILY_LIMIT = 20;

	/**
	 * The store's per-visitor daily limit. 0 disables it.
	 *
	 * The default is deliberately NOT 0. A fresh install used to ship with the
	 * limit off, which meant the only thing rationing an anonymous, publicly
	 * reachable endpoint that spends real money was a per-store platform ceiling
	 * — one that a script hits long before a shop owner notices. Twenty try-ons
	 * a day is far above what any genuine shopper does and far below what an
	 * abusive loop needs to be worth running.
	 */
	public static function visitor_daily_limit( TryVue $plugin ): int {
		return max( 0, (int) $plugin->get_setting( 'visitor_daily_limit', self::DEFAULT_DAILY_LIMIT ) );
	}

	/**
	 * The visitor's real IP, honouring the proxy headers a WordPress host sets
	 * in front of the site.
	 *
	 * REMOTE_ADDR alone is wrong on the majority of production stores: behind
	 * Cloudflare, a load balancer or a reverse-proxy cache it is the PROXY's
	 * address, identical for every shopper. A per-IP limit built on it does not
	 * throttle an abuser — it throttles the entire customer base into a single
	 * shared bucket, and the store starts refusing genuine try-ons after N
	 * requests in total. That false positive is the failure mode worth fixing.
	 *
	 * Forwarded headers are spoofable, which is why they are not the security
	 * boundary here (the burst limit is keyed on the visitor token first, and
	 * the platform enforces its own per-license ceilings). Stores that terminate
	 * traffic directly can pin this to REMOTE_ADDR with the filter below.
	 */
	private function client_ip(): string {
		/**
		 * Proxy headers to trust, in priority order. Return an empty array to
		 * use REMOTE_ADDR only.
		 *
		 * @param string[] $headers $_SERVER keys.
		 */
		$headers = (array) apply_filters( 'tryvue_client_ip_headers', array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_TRUE_CLIENT_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
		) );

		foreach ( $headers as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			// X-Forwarded-For is a chain: the left-most entry is the client.
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) as $candidate ) {
				$candidate = trim( $candidate );
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return $candidate;
				}
			}
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * A stable identity for the current visitor.
	 *
	 * Logged-in shoppers are identified by user id. Everyone else gets a random
	 * token in a first-party, HTTP-only cookie — which survives a CDN in front
	 * of the store, unlike an IP, and identifies a browser rather than a
	 * household or an office. The cookie is strictly functional (abuse
	 * prevention), carries no personal data and expires in a week, which is all
	 * a daily counter needs.
	 */
	private function visitor_id(): string {
		$uid = get_current_user_id();
		if ( $uid > 0 ) {
			return 'u' . $uid;
		}

		$raw = isset( $_COOKIE[ self::VISITOR_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::VISITOR_COOKIE ] ) ) : '';
		if ( preg_match( '/^[a-f0-9]{32}$/', $raw ) ) {
			return 'c' . $raw;
		}

		$token = md5( wp_generate_uuid4() . microtime( true ) . wp_salt( 'nonce' ) );
		if ( ! headers_sent() ) {
			setcookie( self::VISITOR_COOKIE, $token, array(
				'expires'  => time() + WEEK_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			) );
		}
		// Reflect it immediately so the rest of THIS request sees one identity.
		$_COOKIE[ self::VISITOR_COOKIE ] = $token;
		return 'c' . $token;
	}

	/** Counter key for this visitor's daily try-on tally (UTC day). */
	private function daily_key(): string {
		return 'day_' . md5( $this->visitor_id() . '|' . gmdate( 'Y-m-d' ) );
	}

	/**
	 * Counter key for this IP's daily tally (UTC day).
	 *
	 * WHY THE DAILY LIMIT NEEDS A SECOND AXIS AT ALL
	 *   `daily_key()` counts a BROWSER, via the visitor cookie — which is the
	 *   right unit for a real shopper and the wrong one for a script. A client
	 *   that simply never returns the cookie is handed a brand-new identity on
	 *   every request (see visitor_id()), so its per-visitor tally is zero
	 *   forever and the shop owner's daily dial does nothing to it.
	 *
	 *   Before this, the only thing left standing between a `for` loop and the
	 *   store's credit balance was the per-minute burst ceiling: ~20 try-ons a
	 *   minute from one address, which is 28,800 a day. Counting the day per IP
	 *   as well brings that back to a number a shop owner would recognise.
	 *
	 * Returns '' when no address could be resolved, in which case the caller
	 * simply skips this axis — the per-visitor tally still applies.
	 */
	private function daily_ip_key(): string {
		$ip = $this->client_ip();
		return '' === $ip ? '' : 'dip_' . md5( $ip . '|' . gmdate( 'Y-m-d' ) );
	}

	/**
	 * How much looser the per-IP daily ceiling is than the per-visitor one.
	 *
	 * A household, an office or a mobile carrier's NAT can legitimately put
	 * several genuine shoppers behind one address, so this axis must never be
	 * the thing that stops them. Five times the owner's own per-visitor dial is
	 * far above any plausible group of real customers and far below what makes
	 * an abusive loop worth running.
	 */
	const DAILY_IP_MULTIPLIER = 5;

	/**
	 * Read a throttle counter.
	 *
	 * Counters live in the object cache when the site has a persistent one and
	 * in transients otherwise — which is exactly where `get_transient()` would
	 * have put them anyway. Going through the cache API directly is what buys
	 * the atomic increment in counter_bump(); the storage is the same.
	 */
	private function counter_read( string $key ): int {
		if ( wp_using_ext_object_cache() ) {
			return (int) wp_cache_get( $key, self::COUNTER_GROUP );
		}
		return (int) get_transient( 'tryvue_ct_' . $key );
	}

	/** Object-cache group for the throttle counters. */
	const COUNTER_GROUP = 'tryvue_ct';

	/**
	 * Increment a throttle counter and return its NEW value.
	 *
	 * ATOMIC WHERE IT CAN BE. The read-modify-write this used to do is a race:
	 * a handful of parallel requests all read the same value, all write value+1,
	 * and a limit of five lets through as many try-ons as the attacker can open
	 * sockets. On a store with a persistent object cache (Redis, Memcached) the
	 * cache's own INCR settles that in one round trip.
	 *
	 * Without one there is no atomic primitive available — a transient is a row
	 * in wp_options — so we keep the read-modify-write and accept that a burst
	 * can overshoot slightly. It is a throttle, not a ledger, and the platform
	 * enforces its own per-license ceilings behind it.
	 */
	private function counter_bump( string $key, int $ttl ): int {
		if ( wp_using_ext_object_cache() ) {
			$value = wp_cache_incr( $key, 1, self::COUNTER_GROUP );
			if ( false === $value ) {
				// No counter yet. add() is the atomic "create if absent", so a
				// second request arriving at the same moment loses the race and
				// increments the winner's value instead of clobbering it.
				if ( wp_cache_add( $key, 1, self::COUNTER_GROUP, $ttl ) ) {
					return 1;
				}
				$value = wp_cache_incr( $key, 1, self::COUNTER_GROUP );
			}
			return max( 1, (int) $value );
		}

		$value = $this->counter_read( $key ) + 1;
		set_transient( 'tryvue_ct_' . $key, $value, $ttl );
		return $value;
	}

	/**
	 * Short-window flood protection, applied per visitor AND per IP.
	 *
	 * Two axes because each covers the other's blind spot: clearing cookies
	 * defeats the visitor token but not the IP, and a shared office NAT defeats
	 * the IP but not the token. The IP bucket is deliberately looser so a family
	 * or an office behind one address is never the thing that trips it.
	 *
	 * COUNT FIRST, THEN COMPARE. Checking before incrementing left a window in
	 * which every request in a parallel burst read the same pre-limit value and
	 * was waved through. Incrementing first means the attempt itself is what
	 * counts, which is the correct semantics for a throttle: an attempt that
	 * gets refused still tells us somebody is hammering the endpoint.
	 */
	private function allow_burst(): bool {
		/**
		 * Try-ons one visitor may start per minute.
		 *
		 * @param int $limit Default 5.
		 */
		$limit = max( 1, (int) apply_filters( 'tryvue_burst_per_minute', self::BURST_PER_MINUTE ) );

		$ip = $this->client_ip();
		if ( '' !== $ip && $this->counter_bump( 'bi_' . md5( $ip ), MINUTE_IN_SECONDS ) > $limit * 4 ) {
			return false;
		}

		return $this->counter_bump( 'bv_' . md5( $this->visitor_id() ), MINUTE_IN_SECONDS ) <= $limit;
	}

	/**
	 * Whether this request is under BOTH daily ceilings — the shop owner's
	 * per-visitor dial and the per-IP backstop that makes it mean something
	 * against a client that discards its cookie.
	 *
	 * Read-only: the tally is bumped by count_daily_try_on(), after the platform
	 * has actually accepted the job. A request that fails before that point must
	 * never eat somebody's allowance for a try-on they did not receive.
	 */
	private function under_daily_limit( int $limit ): bool {
		if ( $limit <= 0 ) {
			return true; // the owner turned the daily dial off entirely
		}
		if ( $this->counter_read( $this->daily_key() ) >= $limit ) {
			return false;
		}

		$ip_key = $this->daily_ip_key();
		if ( '' === $ip_key ) {
			return true;
		}

		/**
		 * Multiplier applied to the per-visitor daily limit to get the per-IP one.
		 *
		 * @param int $multiplier Default 5.
		 * @param int $limit      The store's per-visitor daily limit.
		 */
		$multiplier = max( 1, (int) apply_filters( 'tryvue_daily_ip_multiplier', self::DAILY_IP_MULTIPLIER, $limit ) );

		return $this->counter_read( $ip_key ) < $limit * $multiplier;
	}

	/** Record one delivered try-on against both daily tallies. */
	private function count_daily_try_on( int $limit ): void {
		if ( $limit <= 0 ) {
			return;
		}
		$this->counter_bump( $this->daily_key(), DAY_IN_SECONDS );

		$ip_key = $this->daily_ip_key();
		if ( '' !== $ip_key ) {
			$this->counter_bump( $ip_key, DAY_IN_SECONDS );
		}
	}

	/**
	 * A site-specific token proving this installation issued the given
	 * generation id to the caller.
	 *
	 * Keyed on `wp_salt('nonce')`, which never leaves the server and rotates
	 * with the site's salts. Not tied to the visitor's session on purpose: the
	 * studio must keep polling across a page reload (see the resume path in the
	 * frontend), and a session-bound token would break exactly the case where a
	 * shopper has already been charged.
	 */
	private static function poll_token( string $generation_id ): string {
		return hash_hmac( 'sha256', 'tryvue-poll|' . $generation_id, wp_salt( 'nonce' ) );
	}

	/**
	 * Report what the shopper did with a finished try-on.
	 *
	 * Two signals, both meaning "this generation was actually good": the shopper
	 * kept the image, or they added the product to their cart while looking at
	 * it. The platform records them against the prompt build that produced the
	 * image, which is what makes a prompt change measurable rather than a matter
	 * of opinion.
	 *
	 * Deliberately soft: this is telemetry about an image the shopper already
	 * has. If the platform is unreachable, or the signal was already recorded,
	 * the answer is still 200 — a failed measurement must never surface as a
	 * failed download.
	 */
	public function generation_outcome( WP_REST_Request $request ) {
		$id     = sanitize_text_field( (string) $request['id'] );
		$token  = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$signal = sanitize_key( (string) $request->get_param( 'signal' ) );

		if ( '' === $id || ! hash_equals( self::poll_token( $id ), $token ) ) {
			return new WP_Error( 'tryvue_status_denied', __( 'Not available.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( $signal, array( 'download', 'add_to_cart' ), true ) ) {
			return new WP_Error( 'tryvue_bad_signal', __( 'Unknown signal.', 'mirrolo-virtual-try-on-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$result = $this->plugin->api->post(
			'/generations/' . rawurlencode( $id ) . '/outcome',
			array( 'signal' => $signal ),
			10 // short: nothing waits on this, and the shopper must never feel it
		);

		return rest_ensure_response( array(
			'ok'       => ! is_wp_error( $result ),
			'recorded' => ! is_wp_error( $result ) && ! empty( $result['recorded'] ),
		) );
	}

	/**
	 * Translate API error codes into shopper-friendly messages.
	 *
	 * FAIL-FRIENDLY: anything NOT in the known-code map (raw provider errors,
	 * "API error (HTTP 5xx)", validation noise, truncated stack fragments)
	 * collapses to one calm, generic message — a shopper must never see a raw
	 * technical error, no matter what went wrong upstream.
	 */
	private function friendly_error( string $message, bool $refunded = false ): string {
		$map = array(
			'subscription_required' => __( 'Virtual try-on is temporarily unavailable. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'insufficient_credits'  => __( 'Virtual try-on is temporarily unavailable. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'rate_limited'          => __( 'Too many requests — please wait a moment and try again.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'daily_cap_reached'     => __( 'The daily try-on limit was reached. Please come back tomorrow.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'anomaly_blocked'       => __( 'Service temporarily paused. Please try again later.', 'mirrolo-virtual-try-on-for-woocommerce' ),
			'queue_error'           => __( 'That didn’t quite work — please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' ),
		);

		if ( isset( $map[ $message ] ) ) {
			return $map[ $message ];
		}

		// TRUTHFUL BILLING COPY: only promise the credits are back when we
		// actually put them back. The previous unconditional "nothing was
		// charged" was false in metered mode — the shopper HAD been charged at
		// submit time and (before the refund wiring above) never got it back.
		return $refunded
			? __( 'That didn’t quite work — please try again in a moment. Your credits have been refunded.', 'mirrolo-virtual-try-on-for-woocommerce' )
			: __( 'That didn’t quite work — please try again in a moment.', 'mirrolo-virtual-try-on-for-woocommerce' );
	}
}