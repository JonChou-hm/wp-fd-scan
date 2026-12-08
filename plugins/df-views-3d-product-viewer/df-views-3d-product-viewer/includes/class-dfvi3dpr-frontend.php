<?php
/**
 * Product-page placement (needs WooCommerce): below the gallery, instead of the gallery, or a button with a window.
 *
 * Nothing is enqueued or requested on pages without an enabled product; the manual mode leaves the page alone
 * and relies on the shortcode or the block.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into the WooCommerce single-product template.
 */
final class Dfvi3dpr_Frontend {

	/** Resolved settings of the product being rendered, or null. */
	private static ?array $current = null;

	/** The placement is printed at most once per request: one viewer instance per chosen placement, whatever the template does. */
	private static bool $printed = false;

	/** What the widget needs to follow the variation form (Dfvi3dpr_Variants::sync_data()), or null for a plain product. */
	private static ?array $sync = null;

	/** The block template's Product Image Gallery block was replaced by the 3D + Photos switch (render_gallery_block()). */
	private static bool $gallery_block_done = false;

	/** A block theme is rendering WooCommerce's classic single-product template inside its "legacy template" block. */
	private static bool $legacy_template = false;

	/**
	 * Hook on the single product template once WooCommerce is known to be active.
	 */
	public static function init(): void {
		// `template_redirect`: the query is resolved, nothing is printed yet — early enough for `body_class` and for
		// removing WooCommerce's own gallery hook before the template runs.
		add_action( 'template_redirect', array( __CLASS__, 'prepare' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Decide the placement of the current product before the template starts printing.
	 */
	public static function prepare(): void {
		self::$current            = null;
		self::$sync               = null;
		self::$gallery_block_done = false;
		self::$legacy_template    = false;
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		// One decision for the page and for Diagnostics (Dfvi3dpr_Settings::resolve()).
		$resolved = Dfvi3dpr_Settings::resolve( $product );
		$settings = $resolved['settings'];
		if ( ! $settings['enabled'] ) {
			self::maybe_admin_note_for_disabled( $product->get_id() );
			return;
		}
		if ( ! Dfvi3dpr_Viewer::origin_is_trusted() ) {
			// Fixed trusted addresses: an unknown viewer origin means no viewer at all.
			return;
		}
		// A variable product with an active Variant mapping is CONFIGURABLE: its defaults put the live viewer next to the form.
		self::$sync = $resolved['sync'];
		if ( null !== self::$sync ) {
			self::maybe_admin_note_for_window( $product->get_id(), $settings );
		}
		self::$current = $settings;

		switch ( self::$current['placement'] ) {
			case 'gallery':
				// Classic templates: replace the gallery output with widget + the regular gallery (kept in the markup for the
				// toggle and the fallback).
				remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
				add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'render_gallery_swap' ), 20 );
				if ( self::is_block_theme() ) {
					// Block templates (0.6.0, W4 of the owner — docs/WOOCOMMERCE_PLUGIN.md §2.3б): the photos are printed by the
					// Product Image Gallery BLOCK, which calls woocommerce_show_product_images() itself. Its own render filter is
					// the one place to put the 3D there, only on this product's page; no CSS hides any gallery anywhere else.
					// A template without that block falls back to "below" in render_gallery_swap().
					add_filter( 'render_block_data', array( __CLASS__, 'note_legacy_template' ) );
					add_filter( 'render_block_woocommerce/product-image-gallery', array( __CLASS__, 'render_gallery_block' ), 10, 3 );
				}
				break;
			case 'below':
				add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'render_below' ), 25 );
				break;
			case 'button':
				add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'render_button' ), 25 );
				break;
			default: // manual
				break;
		}
	}

	/**
	 * Body class for themes and for the probe to tell which placement is active.
	 *
	 * @param array<int,string> $classes Body classes.
	 * @return array<int,string>
	 */
	public static function body_class( array $classes ): array {
		if ( null !== self::$current ) {
			$classes[] = 'df-views-placement-' . sanitize_html_class( self::$current['placement'] );
			if ( ! empty( self::$current['configurable'] ) && '' === Dfvi3dpr_Settings::live_conflict( self::$current ) ) {
				$classes[] = 'df-views-live';
			}
		}
		return $classes;
	}

	/**
	 * Mode A (`gallery`): the viewer takes the gallery's place; the photos stay in the page behind a toggle.
	 */
	public static function render_gallery_swap(): void {
		if ( self::$gallery_block_done ) {
			// The block template's gallery block already holds the 3D and the photos; WooCommerce's compatibility layer runs this
			// hook afterwards — printing the photos again would duplicate the gallery.
			return;
		}
		if ( self::is_block_theme() && ! self::$legacy_template ) {
			// A block template WITHOUT the Product Image Gallery block (a custom gallery block, a page builder): there is no
			// supported place to swap, and the template prints its own photos. Working fallback: the 3D below the gallery.
			self::$current['placement']      = 'below';
			self::$current['placement_note'] = 'no-gallery-block';
			self::render_below();
			return;
		}
		if ( self::$printed ) {
			woocommerce_show_product_images();
			return;
		}
		self::$printed = true;
		$widget = self::widget( 'gallery' );
		if ( '' === $widget ) {
			woocommerce_show_product_images();
			return;
		}
		ob_start();
		woocommerce_show_product_images();
		$photos = (string) ob_get_clean();
		echo self::swap_markup( $widget, $photos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- widget from escaped parts; photos are WooCommerce's own template output.
	}

	/**
	 * Mode A (`gallery`) in a block template: the Product Image Gallery block of THIS product becomes the 3D + Photos switch.
	 *
	 * The block's own wrapper (its classes and the sale badge) is kept; the switch goes inside it, the block's photos become the
	 * Photos pane. Any other block (related products, another product's gallery) is returned untouched.
	 *
	 * @param string        $content Rendered block HTML.
	 * @param array         $parsed  Parsed block.
	 * @param WP_Block|null $block   Block instance (context holds the product id).
	 * @return string
	 */
	public static function render_gallery_block( $content, $parsed = array(), $block = null ): string {
		$content = (string) $content;
		if ( self::$printed || null === self::$current || 'gallery' !== self::$current['placement'] ) {
			return $content;
		}
		$post_id = ( $block instanceof WP_Block && isset( $block->context['postId'] ) ) ? (int) $block->context['postId'] : 0;
		if ( $post_id !== (int) get_queried_object_id() ) {
			return $content;
		}
		$open  = strpos( $content, '>' );
		$close = strrpos( $content, '</div>' );
		if ( false === $open || false === $close || $close <= $open ) {
			return $content;
		}
		self::$printed = true;
		$widget = self::widget( 'gallery' );
		if ( '' === $widget ) {
			return $content;
		}
		self::$gallery_block_done = true;
		$inner = substr( $content, $open + 1, $close - $open - 1 );
		return substr( $content, 0, $open + 1 ) . self::swap_markup( $widget, $inner ) . substr( $content, $close );
	}

	/**
	 * Remember that a block theme renders WooCommerce's classic template (its hooks then print the classic gallery).
	 *
	 * @param array $parsed Parsed block.
	 * @return array
	 */
	public static function note_legacy_template( $parsed ) {
		if ( is_array( $parsed ) && 'woocommerce/legacy-template' === ( $parsed['blockName'] ?? '' ) ) {
			self::$legacy_template = true;
		}
		return $parsed;
	}

	/**
	 * The "3D view / Photos" switch around the widget and the product's photos.
	 *
	 * The Photos tab is offered only when there is a photo to show: the product image or gallery, or a variation's own photo
	 * once that variation is chosen (the script follows the form). A product without photos gets no grey placeholder tab.
	 *
	 * @param string $widget Widget HTML (Dfvi3dpr_Widget::render()).
	 * @param string $photos The regular gallery HTML.
	 * @return string
	 */
	private static function swap_markup( string $widget, string $photos ): string {
		$has    = self::product_has_photos() ? '1' : '0';
		$html   = '<div class="df-views-swap" data-df-views-swap data-df-views-has-photos="' . $has . '">';
		$html  .= '<div class="df-views-swap__bar" role="group" aria-label="' . esc_attr__( 'Product view', 'df-views-3d-product-viewer' ) . '"' . ( '1' === $has ? '' : ' hidden' ) . '>';
		$html  .= '<button type="button" class="df-views-swap__tab is-active" data-df-views-pane="viewer" aria-pressed="true">' . esc_html__( '3D view', 'df-views-3d-product-viewer' ) . '</button>';
		$html  .= '<button type="button" class="df-views-swap__tab" data-df-views-pane="photos" aria-pressed="false">' . esc_html__( 'Photos', 'df-views-3d-product-viewer' ) . '</button>';
		$html  .= '</div>';
		$html  .= '<div class="df-views-swap__pane df-views-swap__pane--viewer" data-df-views-pane-of="viewer">' . $widget . '</div>';
		$html  .= '<div class="df-views-swap__pane df-views-swap__pane--photos" data-df-views-pane-of="photos">' . $photos . '</div>';
		$html  .= '</div>';
		return $html;
	}

	/**
	 * Whether the product itself has a photo (main image or gallery). Variation photos are handled in the page by the script.
	 *
	 * @return bool
	 */
	private static function product_has_photos(): bool {
		$product = wc_get_product( get_queried_object_id() );
		return $product instanceof WC_Product && ( (int) $product->get_image_id() > 0 || array() !== $product->get_gallery_image_ids() );
	}

	/**
	 * Whether the active theme is a block theme.
	 *
	 * @return bool
	 */
	private static function is_block_theme(): bool {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	/**
	 * Where "instead of the gallery" actually puts the 3D with the active theme — for the product editor (0.6.0).
	 *
	 * `gallery` — classic theme, or a block Single Product template with the Product Image Gallery block (or WooCommerce's
	 * classic template block); `below` — a block template without that block; `unknown` — the template could not be read.
	 * A product-specific template (`single-product-{slug}`) wins over the general one, as in WordPress's template hierarchy.
	 *
	 * @param int $product_id Product id (0 = only the general template).
	 * @return string
	 */
	public static function gallery_support( int $product_id = 0 ): string {
		if ( ! self::is_block_theme() ) {
			return 'gallery';
		}
		if ( ! function_exists( 'get_block_template' ) ) {
			return 'unknown';
		}
		$slugs = array( 'single-product' );
		$slug  = $product_id ? (string) get_post_field( 'post_name', $product_id ) : '';
		if ( '' !== $slug ) {
			array_unshift( $slugs, 'single-product-' . $slug );
		}
		foreach ( $slugs as $template_slug ) {
			$template = get_block_template( get_stylesheet() . '//' . $template_slug );
			if ( $template && is_string( $template->content ) && '' !== $template->content ) {
				return ( has_block( 'woocommerce/product-image-gallery', $template->content ) || has_block( 'woocommerce/legacy-template', $template->content ) ) ? 'gallery' : 'below';
			}
		}
		return 'unknown';
	}

	/**
	 * Mode A (`below`): the gallery is untouched; the widget follows it in the same column.
	 */
	public static function render_below(): void {
		if ( self::$printed ) {
			return;
		}
		self::$printed = true;
		$widget = self::widget( 'below' );
		if ( '' === $widget ) {
			return;
		}
		echo '<div class="df-views-placement df-views-placement--below" data-df-views-below>' . $widget . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Mode B (`button`): a prominent "View in 3D" button under the gallery; the large window and its viewer are the widget's own.
	 */
	public static function render_button(): void {
		if ( self::$printed ) {
			return;
		}
		self::$printed = true;
		$widget = self::widget( 'button' );
		if ( '' === $widget ) {
			return;
		}
		echo '<div class="df-views-placement df-views-placement--button" data-df-views-button>' . $widget . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in Dfvi3dpr_Widget::render().
	}

	/**
	 * Which entry the placement shows in the "opens in a window" mode: a button under the gallery, the preview image in its place.
	 *
	 * The `button` style forces the window, so "below" uses it only when the merchant did not choose the in-page viewer.
	 *
	 * @param string $context Placement name.
	 * @param string $loading Resolved opening mode.
	 * @return string `button` or `poster`.
	 */
	private static function entry_style( string $context, string $loading ): string {
		if ( 'button' === $context ) {
			return 'button';
		}
		return 'below' === $context && ! Dfvi3dpr_Settings::is_inline( $loading ) ? 'button' : 'poster';
	}

	/**
	 * Build the widget for the current product.
	 *
	 * @param string $context Placement name.
	 * @return string
	 */
	private static function widget( string $context ): string {
		if ( null === self::$current ) {
			return '';
		}
		$product = wc_get_product( get_queried_object_id() );
		return Dfvi3dpr_Widget::render(
			array(
				'product'  => self::$current['product'],
				'ratio'    => self::$current['ratio'],
				'loading'  => self::$current['loading'],
				// Under the gallery the product photo is already on screen (with the theme's zoom): repeating it as a preview
				// would show the same picture twice. Below the gallery the entry is therefore the "View in 3D" button; the
				// preview image is kept where it REPLACES the photos (placement "gallery", which keeps its Photos tab).
				'style'    => self::entry_style( $context, (string) self::$current['loading'] ),
				'title'    => $product instanceof WC_Product ? $product->get_name() : '',
				'image_id' => $product instanceof WC_Product ? (int) $product->get_image_id() : 0,
				'context'  => $context,
				'sync'     => self::$sync,
			)
		);
	}

	/**
	 * What the editor tells the merchant about "Instead of the product gallery" with the active theme (gallery_support()).
	 *
	 * @param string $support `gallery`, `below` or `unknown`.
	 * @return string
	 */
	public static function placement_hint( string $support ): string {
		if ( 'below' === $support ) {
			return __( 'With your theme the 3D view appears BELOW the gallery: the Single Product template has no Product Image Gallery block to replace. To put it exactly where you want, add the “DF Views 3D Viewer” block to the template.', 'df-views-3d-product-viewer' );
		}
		if ( 'unknown' === $support ) {
			return __( 'In a block theme the 3D view takes the gallery’s place when the Single Product template has the Product Image Gallery block; otherwise it appears below the gallery.', 'df-views-3d-product-viewer' );
		}
		return __( 'The 3D view takes the gallery’s place and opens first. A Photos switch appears when the product, or the variation the shopper chose, has photos; a product without photos shows only the 3D view.', 'df-views-3d-product-viewer' );
	}

	/**
	 * A configurable product whose merchant explicitly chose the window (button / preview): the 3D view follows the form only
	 * inside the window, which covers the form. Tell the shop manager (only them) how to get the live viewer on the page.
	 *
	 * @param int                 $product_id Product id.
	 * @param array<string,mixed> $settings   Resolved settings (for_configurable()).
	 */
	private static function maybe_admin_note_for_window( int $product_id, array $settings ): void {
		if ( '' === Dfvi3dpr_Settings::live_conflict( $settings ) || ! Dfvi3dpr_Settings::show_admin_notes() ) {
			return;
		}
		add_action(
			'woocommerce_before_single_product_summary',
			static function () use ( $product_id ) {
				echo '<div class="df-views-admin-note df-views-admin-note--window" role="note" style="clear:both;margin:1em 0;padding:.6em .9em;border-left:4px solid #dba617;background:#fcf9e8;font-size:.9em">';
				echo esc_html__( 'DF Views: this product follows the variation form, but its 3D view opens in a window that covers the form. For the live 3D view next to the options, use “Show the live 3D view on the page” in the product’s DF Views tab.', 'df-views-3d-product-viewer' );
				echo ' <a href="' . esc_url( get_edit_post_link( $product_id ) ) . '">' . esc_html__( 'Edit product', 'df-views-3d-product-viewer' ) . '</a>';
				echo ' <small>' . esc_html__( 'Shown to shop managers only.', 'df-views-3d-product-viewer' ) . '</small></div>';
			},
			30
		);
	}

	/**
	 * A product with the viewer switched on but no valid id: tell the shop manager (only them) on the page.
	 *
	 * @param int $product_id Product id.
	 */
	private static function maybe_admin_note_for_disabled( int $product_id ): void {
		if ( ! Dfvi3dpr_Settings::show_admin_notes() ) {
			return;
		}
		$enabled = '1' === (string) get_post_meta( $product_id, Dfvi3dpr_Settings::META_ENABLED, true );
		$df_id   = (string) get_post_meta( $product_id, Dfvi3dpr_Settings::META_PRODUCT, true );
		if ( ! $enabled || Dfvi3dpr_Viewer::is_product_id( $df_id ) ) {
			return;
		}
		add_action(
			'woocommerce_before_single_product_summary',
			static function () use ( $product_id ) {
				// Inline style on purpose: this page has no viewer, so the plugin's assets are not loaded here.
				echo '<div class="df-views-admin-note" role="note" style="clear:both;margin:0 0 1em;padding:.6em .9em;border-left:4px solid #d63638;background:#fcf0f1;font-size:.9em">';
				echo esc_html__( 'DF Views: the 3D viewer is enabled for this product but the DF Views Product field is empty or invalid.', 'df-views-3d-product-viewer' );
				echo ' <a href="' . esc_url( get_edit_post_link( $product_id ) ) . '">' . esc_html__( 'Edit product', 'df-views-3d-product-viewer' ) . '</a>';
				echo ' <small>' . esc_html__( 'Shown to shop managers only.', 'df-views-3d-product-viewer' ) . '</small></div>';
			},
			25
		);
	}
}
