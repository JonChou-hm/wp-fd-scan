<?php
/**
 * Site-wide settings: one option, versioned, with defaults and sanitising in a single place.
 *
 * Product-level values use the same keys (placement, ratio, loading) plus `inherit`, resolved by
 * Dfvi3dpr_Settings::for_product().
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options storage and resolution.
 */
final class Dfvi3dpr_Settings {

	const OPTION         = 'dfvi3dpr_settings';
	const SCHEMA_VERSION = 2;

	/** Product meta keys (post meta of the WooCommerce product). */
	const META_ENABLED   = '_dfvi3dpr_enabled';
	const META_PRODUCT   = '_dfvi3dpr_product';
	const META_PLACEMENT = '_dfvi3dpr_placement';
	const META_RATIO     = '_dfvi3dpr_ratio';
	const META_LOADING   = '_dfvi3dpr_loading';
	const META_OPTIONS   = '_dfvi3dpr_options_cache';
	const META_MAP       = '_dfvi3dpr_map';
	/** Post meta of a VARIATION: its own `group => variant` override (W2). */
	const META_VARIATION = '_dfvi3dpr_config';

	/** All meta keys the plugin writes; uninstall.php removes exactly these. */
	const META_KEYS = array(
		self::META_ENABLED,
		self::META_PRODUCT,
		self::META_PLACEMENT,
		self::META_RATIO,
		self::META_LOADING,
		self::META_OPTIONS,
		self::META_MAP,
		self::META_VARIATION,
	);

	/**
	 * Placement modes.
	 *
	 * @return array<string,string> key => label.
	 */
	public static function placements(): array {
		return array(
			'below'   => __( 'Below the product gallery', 'df-views-3d-product-viewer' ),
			'gallery' => __( 'Instead of the product gallery (photos stay one click away)', 'df-views-3d-product-viewer' ),
			'button'  => __( '“View in 3D” button under the gallery (opens the large window)', 'df-views-3d-product-viewer' ),
			'manual'  => __( 'Manual: I place it with the shortcode or the block', 'df-views-3d-product-viewer' ),
		);
	}

	/**
	 * Aspect-ratio presets. Value = `desktop,narrow` pair.
	 *
	 * @return array<string,string>
	 */
	public static function ratios(): array {
		return array(
			'16/9,1/1' => __( '16:9 on desktop, square on phones', 'df-views-3d-product-viewer' ),
			'4/3,1/1'  => __( '4:3 on desktop, square on phones', 'df-views-3d-product-viewer' ),
			'1/1,1/1'  => __( 'Square everywhere', 'df-views-3d-product-viewer' ),
			'3/4,3/4'  => __( 'Portrait 3:4 everywhere', 'df-views-3d-product-viewer' ),
			'16/9,16/9' => __( '16:9 everywhere', 'df-views-3d-product-viewer' ),
		);
	}

	/**
	 * How the 3D view opens (stored under the historical key `loading`).
	 *
	 * `click` — the page shows a preview (the product image) and the viewer starts only when the shopper clicks it, in the
	 * large window. `lazy` / `eager` — the viewer is interactive right in the page (0.1.0 behaviour), with an "Enlarge"
	 * action. One setting answers "how does it open", the placement answers "where": no second switch was needed.
	 *
	 * @return array<string,string>
	 */
	public static function loadings(): array {
		return array(
			'click' => __( 'Preview image — the 3D view opens in a large window on click (recommended)', 'df-views-3d-product-viewer' ),
			'lazy'  => __( 'Interactive in the page — starts when it scrolls into view', 'df-views-3d-product-viewer' ),
			'eager' => __( 'Interactive in the page — starts as soon as the page loads', 'df-views-3d-product-viewer' ),
		);
	}

	/**
	 * Is this opening mode the interactive-in-page one?
	 *
	 * @param string $loading Resolved value.
	 * @return bool
	 */
	public static function is_inline( string $loading ): bool {
		return 'lazy' === $loading || 'eager' === $loading;
	}

	/**
	 * Defaults for a fresh site.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'version'      => self::SCHEMA_VERSION,
			'placement'    => 'below',
			'ratio'        => '16/9,1/1',
			'loading'      => 'click',
			'admin_notes'  => 1,
			'delete_data'  => 0,
		);
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Sanitise a settings array coming from the settings form (registered as the option's sanitize callback).
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$placement = isset( $input['placement'] ) ? sanitize_key( (string) $input['placement'] ) : '';
		if ( array_key_exists( $placement, self::placements() ) ) {
			$out['placement'] = $placement;
		}

		$ratio = isset( $input['ratio'] ) ? Dfvi3dpr_Viewer::sanitize_ratio( (string) $input['ratio'] ) : '';
		if ( '' !== $ratio ) {
			$out['ratio'] = $ratio;
		}

		$loading = isset( $input['loading'] ) ? sanitize_key( (string) $input['loading'] ) : '';
		if ( array_key_exists( $loading, self::loadings() ) ) {
			$out['loading'] = $loading;
		}

		$out['admin_notes'] = empty( $input['admin_notes'] ) ? 0 : 1;
		$out['delete_data'] = empty( $input['delete_data'] ) ? 0 : 1;
		return $out;
	}

	/**
	 * Settings migration, run on every load (an update by ZIP does not fire the activation hook).
	 *
	 * Schema 1 → 2 (plugin 0.1.0 → 0.2.0): the site default `lazy` becomes `click`. In 0.1.0 `lazy` was the stored default and
	 * cannot be told apart from an explicit choice; 0.1.0 was never distributed beyond the DF test stand, so the new default
	 * wins there. `eager` (only an explicit choice could produce it) is kept. Product-level values are never touched: a
	 * product on which the merchant explicitly chose "interactive in the page" keeps it.
	 */
	public static function maybe_migrate(): void {
		$stored = get_option( self::OPTION, false );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$version = isset( $stored['version'] ) ? (int) $stored['version'] : 1;
		if ( $version >= self::SCHEMA_VERSION ) {
			return;
		}
		if ( $version < 2 && ( $stored['loading'] ?? 'lazy' ) === 'lazy' ) {
			$stored['loading'] = 'click';
		}
		$stored['version'] = self::SCHEMA_VERSION;
		update_option( self::OPTION, $stored, false );
	}

	/** Option holding the installed plugin version (autoloaded: read on every load to skip the upgrade step). */
	const VERSION_OPTION = 'dfvi3dpr_version';

	/** Option recording the one-time copy of the earlier test build's data (also its lock: add_option() is atomic). */
	const MIGRATION_OPTION = 'dfvi3dpr_migration';

	/** Settings option of the earlier test build "DF Views for WooCommerce" (up to 0.6.1) and of 1.0.0. Read only. */
	const LEGACY_OPTION = 'df_views_woo_settings';

	/** Product meta prefix of the earlier build and of 1.0.0: `_df_views_enabled` … `_df_views_config`. Read only. */
	const LEGACY_META_PREFIX = '_df_views_';

	/**
	 * Once per plugin version (an update by ZIP does not fire an activation hook): copy the earlier build's data if that has
	 * never been done, then install the defaults without overwriting anything.
	 *
	 * Order matters: the copy runs BEFORE the defaults, otherwise fresh defaults would block the copy of the site settings.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) === DFVI3DPR_VERSION ) {
			return;
		}
		if ( add_option( self::MIGRATION_OPTION, array( 'state' => 'started' ), '', false ) ) {
			update_option( self::MIGRATION_OPTION, self::copy_legacy_data(), false );
		}
		self::ensure_defaults();
		update_option( self::VERSION_OPTION, DFVI3DPR_VERSION, true );
	}

	/**
	 * Copy the data of the earlier test build (0.1.0–0.6.1) and of 1.0.0 to this plugin's names (1.0.1 prefix change).
	 *
	 * COPY, never move: the old keys stay as they were, so deleting the earlier build later (its uninstall.php removes only
	 * the old keys) cannot touch what this plugin reads, and going back to the earlier build finds its data. A key this
	 * plugin already has is never overwritten. Product IDs, per-product placement / ratio / opening mode, the cached
	 * variant list, Variant mapping and per-variation overrides are all post meta, copied row by row in one statement each.
	 *
	 * @return array<string,mixed> What was copied (stored in MIGRATION_OPTION for support).
	 */
	private static function copy_legacy_data(): array {
		global $wpdb;
		$report = array(
			'state'    => 'done',
			'version'  => DFVI3DPR_VERSION,
			'settings' => 0,
			'meta'     => array(),
		);

		$legacy = get_option( self::LEGACY_OPTION, false );
		if ( is_array( $legacy ) && false === get_option( self::OPTION, false ) ) {
			$report['settings'] = add_option( self::OPTION, $legacy, '', false ) ? 1 : 0;
		}

		foreach ( self::META_KEYS as $key ) {
			$old = self::LEGACY_META_PREFIX . substr( $key, strlen( '_dfvi3dpr_' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time copy of whole meta keys across all products; no WordPress API copies a meta key in bulk, and the post-meta cache is flushed right after.
			$rows = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
					SELECT o.post_id, %s, o.meta_value FROM {$wpdb->postmeta} o
					WHERE o.meta_key = %s
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = o.post_id AND n.meta_key = %s )",
					$key,
					$old,
					$key
				)
			);
			$report['meta'][ $key ] = (int) $rows;
		}
		if ( array_sum( $report['meta'] ) > 0 ) {
			if ( wp_cache_supports( 'flush_group' ) ) {
				wp_cache_flush_group( 'post_meta' );
			} else {
				wp_cache_flush();
			}
		}
		return $report;
	}

	/**
	 * Install defaults without overwriting an existing option (re-activation and updates keep settings).
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/**
	 * Resolve the effective viewer settings of a product: product meta over site defaults.
	 *
	 * @param int $product_id WooCommerce product (post) id.
	 * @return array{enabled:bool,product:string,placement:string,ratio:string,loading:string,placement_source:string}
	 */
	public static function for_product( int $product_id ): array {
		$site    = self::get();
		$enabled = '1' === (string) get_post_meta( $product_id, self::META_ENABLED, true );
		$df_id   = (string) get_post_meta( $product_id, self::META_PRODUCT, true );
		if ( ! Dfvi3dpr_Viewer::is_product_id( $df_id ) ) {
			$df_id = '';
		}

		$placement = (string) get_post_meta( $product_id, self::META_PLACEMENT, true );
		$source    = 'product';
		if ( '' === $placement || 'inherit' === $placement || ! array_key_exists( $placement, self::placements() ) ) {
			$placement = (string) $site['placement'];
			$source    = 'site';
		}

		$ratio = Dfvi3dpr_Viewer::sanitize_ratio( (string) get_post_meta( $product_id, self::META_RATIO, true ) );
		if ( '' === $ratio ) {
			$ratio = (string) $site['ratio'];
		}

		$loading = (string) get_post_meta( $product_id, self::META_LOADING, true );
		if ( ! array_key_exists( $loading, self::loadings() ) ) {
			$loading = (string) $site['loading'];
		}

		return array(
			'enabled'          => $enabled && '' !== $df_id,
			'loading_source'   => array_key_exists( (string) get_post_meta( $product_id, self::META_LOADING, true ), self::loadings() ) ? 'product' : 'site',
			'product'          => $df_id,
			'placement'        => $placement,
			'ratio'            => $ratio,
			'loading'          => $loading,
			'placement_source' => $source,
		);
	}

	/**
	 * Defaults of a CONFIGURABLE product — a variable product with an active Variant mapping (`docs/WOOCOMMERCE_PLUGIN.md` §2.3а).
	 *
	 * The shopper picks metal and stone in the WooCommerce form and must SEE the result next to the form: a preview that opens
	 * a window covers the very selectors it follows (owner's finding on the stand, 28.11). So for such a product the values the
	 * merchant left on "Site default" resolve to the live viewer in the gallery area: placement `gallery` (in a block template
	 * the Product Image Gallery block is swapped; a template without it falls back to `below` — Dfvi3dpr_Frontend) and
	 * opening `lazy` (interactive in the page, starts when visible). A site
	 * default of `manual` is kept (the merchant places the viewer by shortcode/block), and so are values chosen ON the product:
	 * an explicit `button` or `click` keeps the window, and the product editor shows a one-click way to the live mode.
	 * No new switch: Placement and How it opens already answer "where" and "how".
	 *
	 * @param array<string,mixed> $settings Result of for_product().
	 * @return array<string,mixed> The same shape plus `configurable` => true.
	 */
	public static function for_configurable( array $settings ): array {
		if ( 'site' === ( $settings['placement_source'] ?? '' ) && 'manual' !== $settings['placement'] ) {
			$settings['placement'] = 'gallery';
		}
		if ( 'site' === ( $settings['loading_source'] ?? '' ) && ! self::is_inline( (string) $settings['loading'] ) ) {
			$settings['loading'] = 'lazy';
		}
		$settings['configurable'] = true;
		return $settings;
	}

	/**
	 * THE ONE DECISION of what a product page shows — used by the storefront (Dfvi3dpr_Frontend::prepare()) and by the
	 * Diagnostics tab, so the two can never disagree again (1.0.0: Diagnostics showed "Below the product gallery (site default)"
	 * for a product whose Variant mapping put the live viewer in the gallery's place).
	 *
	 * Sources: `product` (chosen on the product), `site` (site-wide default), `mapping` (the default for products whose
	 * options drive the 3D view — for_configurable() changed the site value).
	 *
	 * @param WC_Product $product Product.
	 * @return array{settings:array<string,mixed>,sync:array<string,mixed>|null}
	 */
	public static function resolve( WC_Product $product ): array {
		$settings = self::for_product( $product->get_id() );
		$sync     = Dfvi3dpr_Variants::sync_data( $product );
		if ( null !== $sync ) {
			$before   = $settings;
			$settings = self::for_configurable( $settings );
			if ( 'site' === $before['placement_source'] && $settings['placement'] !== $before['placement'] ) {
				$settings['placement_source'] = 'mapping';
			}
			if ( 'site' === $before['loading_source'] && $settings['loading'] !== $before['loading'] ) {
				$settings['loading_source'] = 'mapping';
			}
		}
		return array(
			'settings' => $settings,
			'sync'     => $sync,
		);
	}

	/**
	 * Why a configurable product would NOT show the live viewer next to the form: '' (it does), `button` or `click`.
	 *
	 * @param array<string,mixed> $settings Result of for_configurable().
	 * @return string
	 */
	public static function live_conflict( array $settings ): string {
		if ( 'button' === $settings['placement'] ) {
			return 'button';
		}
		if ( 'manual' !== $settings['placement'] && ! self::is_inline( (string) $settings['loading'] ) ) {
			return 'click';
		}
		return '';
	}

	/**
	 * Whether the current user should see diagnostic notes in the shop front.
	 *
	 * @return bool
	 */
	public static function show_admin_notes(): bool {
		$site = self::get();
		return ! empty( $site['admin_notes'] ) && is_user_logged_in() && current_user_can( 'edit_products' );
	}
}
