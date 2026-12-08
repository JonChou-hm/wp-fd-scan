<?php
/**
 * Niche modules registry — fashion, home decor, accessories.
 * Each module defines its mode, default button text, and how to detect
 * which products it applies to (category mapping, admin-configurable).
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Modules {

	/**
	 * Short product demos shown on the LOCKED screens of the two premium
	 * features, so a merchant who does not have them can see what they do
	 * instead of reading a paragraph about it.
	 *
	 * Kept here rather than inline in the two SPAs: the files are re-cut from
	 * time to time, and a URL buried in JavaScript is a plugin release for what
	 * should be a config change. Filterable so a reseller can host their own.
	 *
	 * The poster is what the merchant actually sees, because nothing is fetched
	 * from the video host until they press play — a demo behind a blank panel is
	 * a demo nobody watches.
	 *
	 * @param string $key 'assistant' | 'studio'.
	 * @return array{src:string,poster:string} Empty strings when not configured.
	 */
	public static function demo_video( string $key ): array {
		$videos = array(
			'assistant' => array(
				'src'    => 'https://tryvue.io/__l5e/assets-v1/527752fb-c7d0-4482-9bf7-0c7f27664da7/assistant.mp4',
				'poster' => 'https://tryvue.io/__l5e/assets-v1/4f496013-186d-4371-bbcb-51fe1f57b1ec/assistant-poster.jpg',
			),
			'studio'    => array(
				'src'    => 'https://tryvue.io/__l5e/assets-v1/18645c18-d7ad-4636-8b1f-b3c6dd4cc575/product-studio.mp4',
				'poster' => 'https://tryvue.io/__l5e/assets-v1/616b0658-2d0a-4096-bc74-973ebb8d9ca9/product-studio-poster.jpg',
			),
		);

		/**
		 * Filter the demo media shown on locked feature screens.
		 *
		 * @param array $videos Map of feature key => [ src, poster ], absolute https URLs.
		 */
		$videos = (array) apply_filters( 'tryvue_demo_videos', $videos );

		$entry = (array) ( $videos[ $key ] ?? array() );

		// Only ever hand https URLs to the admin screen: these are embedded in
		// wp-admin, and a mixed-content or javascript: URL from a bad filter
		// should fail closed (no player) rather than render.
		$https = static function ( $url ): string {
			$url = (string) $url;
			return 0 === strpos( $url, 'https://' ) ? esc_url_raw( $url ) : '';
		};

		return array(
			'src'    => $https( $entry['src'] ?? '' ),
			'poster' => $https( $entry['poster'] ?? '' ),
		);
	}

	/** Built-in module definitions (extensible via filter). */
	public function all(): array {
		$modules = array(
			'fashion'     => array(
				'mode'        => 'fashion',
				'name'        => __( 'Fashion & Clothing', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'description' => __( 'Customers upload a photo of themselves and see clothes on their body.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'button_text' => __( 'See it on you', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'base_label'  => __( 'Upload a photo of yourself', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// How much of the shopper has to be IN the photo for this niche to
				// work: clothes need the torso, so half-length is the baseline. A
				// single product can raise it (see TryVue_REST::product_frame) but
				// never lower it.
				'base_frame'  => 'bust',
				// Professional inline SVG (line icon) — no emojis. Rendered raw.
				'icon'        => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3l4 3 4-3 3 4-3 2v9H8v-9L5 7z"/></svg>',
			),

			'homedecor'   => array(
				'mode'        => 'homedecor',
				'name'        => __( 'Home Decor & Furniture', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'description' => __( 'Customers upload a photo of their room and see furniture or decor placed inside.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'button_text' => __( 'See it in your home', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'base_label'  => __( 'Upload a photo of your room', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// The base photo is a room, not a person — there is no body to frame,
				// so the framing guide stays out of this niche entirely.
				'base_frame'  => '',
				'icon'        => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11V8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v3"/><path d="M3 11a2 2 0 0 1 2 2v3h14v-3a2 2 0 0 1 2-2"/><path d="M5 19v1M19 19v1"/></svg>',
			),

			'accessories' => array(
				'mode'        => 'accessories',
				'name'        => __( 'Accessories & Jewelry', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'description' => __( 'Glasses, jewelry, watches, hats — tried on the customer\'s photo.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'button_text' => __( 'Try it on', 'mirrolo-virtual-try-on-for-woocommerce' ),
				'base_label'  => __( 'Upload a photo of yourself', 'mirrolo-virtual-try-on-for-woocommerce' ),
				// Glasses, earrings and necklaces live on the head — and on a
				// head-to-toe photo they are a handful of pixels. Head and shoulders
				// IS the right framing here; bags and watches raise it per product.
				'base_frame'  => 'head',
				'icon'        => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M8.5 8.5L7 4h10l-1.5 4.5M8.5 15.5L7 20h10l-1.5-4.5"/></svg>',
			),

		);

		/** Allow third-parties / future updates to register extra niches. */
		return apply_filters( 'tryvue_modules', $modules );
	}

	/**
	 * Modules that are actually live on this store.
	 *
	 * BACKEND-DRIVEN (single source of truth): the shop admin can only turn ON
	 * modules that the current package unlocks. We therefore intersect the
	 * admin's local "enabled_modules" choice with the package entitlements
	 * (license->allowed_modules()). A module the package does not grant can NEVER
	 * be rendered, localized or served — even if it was previously enabled or is
	 * forged in wp_options.
	 */
	public function enabled(): array {
		$enabled = TryVue::instance()->get_setting( 'enabled_modules', array( 'fashion' ) );
		$enabled = array_intersect_key( $this->all(), array_flip( (array) $enabled ) );

		// Fail-closed gate against the package entitlements from the backend.
		$allowed = TryVue::instance()->license->allowed_modules();
		return array_intersect_key( $enabled, array_flip( (array) $allowed ) );
	}


	/**
	 * Resolve an incoming `mode` string back to the module id that owns it.
	 *
	 * WHY THIS IS NEEDED AT ALL. A module has two names: the `id` it is keyed
	 * by (which is what entitlements, the category mapping and every admin
	 * setting are written in terms of) and the `mode` it sends to the AI
	 * gateway. For the three built-in niches they happen to be the same string,
	 * and the REST layer quietly relied on that — it took the `mode` off the
	 * wire and handed it straight to functions expecting an id.
	 *
	 * That works right up until the `tryvue_modules` filter, which this class
	 * documents and invites, registers a niche whose two names differ. Every
	 * id-keyed gate would then fail to find it and refuse the generation, with
	 * no error that points at the cause. Resolving the id explicitly makes the
	 * two names independent again, which is what the filter promises.
	 *
	 * @param string $mode The `mode` value a client sent.
	 * @return string The owning module id, or '' when no module claims it.
	 */
	public function id_for_mode( string $mode ): string {
		$mode = sanitize_key( $mode );
		if ( '' === $mode ) {
			return '';
		}
		foreach ( $this->all() as $id => $module ) {
			if ( sanitize_key( (string) ( $module['mode'] ?? '' ) ) === $mode ) {
				return (string) $id;
			}
		}
		return '';
	}

	/**
	 * Resolve which module applies to a product, using admin category mapping.
	 * Mapping format: [ module_id => [ term_id, term_id … ] ].
	 * Products in unmapped categories fall back to the "default module" setting.
	 */
	public function module_for_product( WC_Product $product ): ?array {
		$enabled = $this->enabled();
		if ( empty( $enabled ) ) {
			return null;
		}

		$mapping  = (array) TryVue::instance()->get_setting( 'category_mapping', array() );
		$term_ids = $product->get_category_ids();

		foreach ( $enabled as $id => $module ) {
			$mapped = isset( $mapping[ $id ] ) ? array_map( 'intval', (array) $mapping[ $id ] ) : array();
			if ( $mapped && array_intersect( $term_ids, $mapped ) ) {
				return array_merge( $module, array( 'id' => $id ) );
			}
		}

		// Fallback: default module (if set to apply to all products).
		$default = TryVue::instance()->get_setting( 'default_module', '' );
		if ( $default && isset( $enabled[ $default ] ) ) {
			return array_merge( $enabled[ $default ], array( 'id' => $default ) );
		}
		return null;
	}

	/** Button text for a module, with admin override support. */
	public function button_text( array $module ): string {
		$overrides = (array) TryVue::instance()->get_setting( 'button_texts', array() );
		if ( ! empty( $overrides[ $module['id'] ] ) ) {
			return $overrides[ $module['id'] ];
		}
		return $module['button_text'];
	}

	/**
	 * Whether the "scene / destination" free-text prompt is enabled for a module.
	 *
	 * BACKEND-DRIVEN (fail-closed): this feature is only available when the
	 * current package grants the `sceneDescription` entitlement. Even if the
	 * shop admin previously enabled it (or a forged wp_option claims it), we
	 * return false unless the package unlocks it. The admin's local choice
	 * (which modules get the field) is stored in the `module_scene` setting.
	 */
	public function scene_enabled( string $module_id ): bool {
		// Scene / destination prompt is a FASHION-ONLY feature.
		if ( 'fashion' !== sanitize_key( $module_id ) ) {
			return false;
		}
		if ( ! TryVue::instance()->license->scene_description_allowed() ) {
			return false;
		}
		$enabled = (array) TryVue::instance()->get_setting( 'module_scene', array() );
		return in_array( sanitize_key( $module_id ), array_map( 'sanitize_key', $enabled ), true );
	}

	/**
	 * Whether shoppers may add their OWN item photos in this module — a garment
	 * bought elsewhere, a chair from another shop, their own sunglasses — and
	 * try them on alongside this store's products.
	 *
	 * Three gates, all of which must pass (fail-closed on every one):
	 *   1. the niche itself is live on this store (`enabled()`),
	 *   2. the package grants `customerUploads` (backend-driven; the server
	 *      re-enforces it on every /generate call),
	 *   3. the shop owner ticked this niche in the `module_uploads` setting.
	 *
	 * Plus a fourth, money-shaped one: an owner who chose to CHARGE their
	 * customers for uploads needs a working customer-credit economy to charge
	 * against. Without it the choice cannot be honoured, and offering the
	 * feature anyway would quietly give away what they meant to sell — so it
	 * stays off until they finish setting Customer Credits up.
	 */
	public function uploads_enabled( string $module_id ): bool {
		$module_id = sanitize_key( $module_id );

		if ( ! isset( $this->enabled()[ $module_id ] ) ) {
			return false;
		}
		if ( ! TryVue::instance()->license->customer_uploads_allowed() ) {
			return false;
		}
		$enabled = (array) TryVue::instance()->get_setting( 'module_uploads', array() );
		if ( ! in_array( $module_id, array_map( 'sanitize_key', $enabled ), true ) ) {
			return false;
		}

		$credits = TryVue::instance()->credits ?? null;
		if ( $credits instanceof TryVue_Credits && 'credits' === $credits->uploads_mode() ) {
			return $credits->is_enabled() && 'credits' === $credits->mode();
		}
		return true;
	}
}
