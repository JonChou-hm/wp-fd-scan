<?php
/**
 * The viewer widget: one HTML shape for every placement (below, gallery, button window, shortcode, block).
 *
 * The markup carries only data attributes. The plugin script (assets/js/df-views-woo.js) creates the
 * `<df-view>` element at the right moment (lazy / eager / on opening the window), loads the DF Views
 * loader script from the trusted viewer origin, and handles failure. Without JavaScript nothing is
 * requested from DF Views and the regular WooCommerce gallery stays as it is.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widget renderer.
 */
final class Dfvi3dpr_Widget {

	/** Counts widgets rendered in this request; the script and styles are enqueued once the first one exists. */
	private static int $rendered = 0;

	/**
	 * Build the widget HTML.
	 *
	 * Two opening modes share one shape (`docs/WOOCOMMERCE_PLUGIN.md` §2.3):
	 *  · `click` — a preview (the WooCommerce product image, or a "View in 3D" card when there is none) is ONE button: the
	 *    whole highlighted area opens the large window, and the viewer is created only then. The `button` style is the same
	 *    thing drawn as a prominent full-width button (placement "button").
	 *  · `lazy` / `eager` — the viewer is interactive in the page. Its `<dialog>` is rendered OPEN (non-modal) as part of the
	 *    page; "Enlarge" turns that same dialog modal, so the viewer frame is never moved or reloaded (a re-parented iframe
	 *    reloads, a re-displayed one does not). Nothing covers the canvas except the small Enlarge pill in its corner.
	 *
	 * @param array{product:string,ratio?:string,loading?:string,config?:string,title?:string,class?:string,context?:string,image_id?:int,style?:string} $args Widget arguments.
	 * @return string Empty string when the product id or the viewer origin is not acceptable.
	 */
	public static function render( array $args ): string {
		$product = isset( $args['product'] ) ? (string) $args['product'] : '';
		if ( ! Dfvi3dpr_Viewer::is_product_id( $product ) || ! Dfvi3dpr_Viewer::origin_is_trusted() ) {
			return '';
		}
		$site    = Dfvi3dpr_Settings::get();
		$ratio   = Dfvi3dpr_Viewer::sanitize_ratio( (string) ( $args['ratio'] ?? '' ) );
		$ratio   = '' === $ratio ? (string) $site['ratio'] : $ratio;
		$loading = (string) ( $args['loading'] ?? '' );
		$loading = array_key_exists( $loading, Dfvi3dpr_Settings::loadings() ) ? $loading : (string) $site['loading'];
		$style   = in_array( $args['style'] ?? '', array( 'poster', 'button' ), true ) ? (string) $args['style'] : 'poster';
		if ( 'button' === $style ) {
			$loading = 'click';
		}
		$inline  = Dfvi3dpr_Settings::is_inline( $loading );
		$config  = Dfvi3dpr_Viewer::sanitize_config( (string) ( $args['config'] ?? '' ) );
		$title   = isset( $args['title'] ) && '' !== $args['title'] ? (string) $args['title'] : __( 'Interactive 3D view', 'df-views-3d-product-viewer' );
		$context = sanitize_key( (string) ( $args['context'] ?? 'manual' ) );
		$extra   = isset( $args['class'] ) ? sanitize_html_class( (string) $args['class'] ) : '';
		$image   = isset( $args['image_id'] ) ? (int) $args['image_id'] : 0;

		list( $wide, $narrow ) = Dfvi3dpr_Viewer::ratio_pair( $ratio );

		self::enqueue_assets();
		self::$rendered++;
		$uid = 'df-views-' . self::$rendered . '-' . substr( md5( $product . '|' . $context ), 0, 6 );

		$classes = 'df-views-widget df-views-widget--' . $context . ' df-views-widget--' . ( $inline ? 'inline' : $style ) . ( $inline && $image > 0 ? ' df-views-widget--cover' : '' ) . ( '' !== $extra ? ' ' . $extra : '' );
		$css     = sprintf( '--df-views-ratio:%s;--df-views-ratio-narrow:%s', esc_attr( $wide ), esc_attr( $narrow ) );

		$html  = '<div class="' . esc_attr( $classes ) . '"';
		$html .= ' data-df-views-product="' . esc_attr( $product ) . '"';
		$html .= ' data-df-views-loading="' . esc_attr( $loading ) . '"';
		$html .= ' data-df-views-title="' . esc_attr( $title ) . '"';
		if ( '' !== $config ) {
			$html .= ' data-df-views-config="' . esc_attr( $config ) . '"';
		}
		if ( ! empty( $args['sync'] ) && is_array( $args['sync'] ) ) {
			// W2: the 3D view follows the variation form of this product (WooCommerce → DF Views). Cache-safe: product data only.
			$html .= ' data-df-views-sync="' . esc_attr( (string) wp_json_encode( $args['sync'] ) ) . '"';
			if ( $inline ) {
				// Live configuration in the page: the variation form and the 3D view are on screen together (§2.3а).
				$html .= ' data-df-views-live=""';
			}
		}
		$html .= ' style="' . $css . '">';

		if ( ! $inline ) {
			$html .= self::launcher( $style, $image, $title, $uid );
		}

		$html .= '<dialog class="df-views-frame" id="' . esc_attr( $uid ) . '" tabindex="-1" aria-labelledby="' . esc_attr( $uid ) . '-title"' . ( $inline ? ' open' : '' ) . '>';
		$html .= '<div class="df-views-frame__head">';
		$html .= '<span class="df-views-frame__title" id="' . esc_attr( $uid ) . '-title">' . esc_html( $title ) . '</span>';
		$html .= '<button type="button" class="df-views-frame__close" data-df-views-close aria-label="' . esc_attr__( 'Close', 'df-views-3d-product-viewer' ) . '"><span aria-hidden="true">&times;</span></button>';
		$html .= '</div>';
		$html .= '<div class="df-views-frame__body">';
		$html .= '<div class="df-views-widget__stage">';
		if ( $inline && $image > 0 ) {
			// Cover of the in-page mode: the product image over the stage until the viewer reports ready (no empty grey box while
			// the model loads; the box keeps its size from the aspect ratio, so nothing below it moves). Decorative: alt="".
			$html .= wp_get_attachment_image(
				$image,
				'woocommerce_single',
				false,
				array(
					'class'    => 'df-views-widget__cover',
					'alt'      => '',
					'decoding' => 'async',
				)
			);
		}
		$html .= '</div>';
		$html .= '<div class="df-views-widget__status" hidden></div>';
		if ( $inline ) {
			$html .= '<button type="button" class="df-views-expand" data-df-views-expand aria-haspopup="dialog" aria-controls="' . esc_attr( $uid ) . '">';
			$html .= '<span class="df-views-expand__icon" aria-hidden="true"></span>' . esc_html__( 'Enlarge', 'df-views-3d-product-viewer' ) . '</button>';
		}
		$html .= '</div></dialog></div>';
		return $html;
	}

	/**
	 * The clickable entry of the `click` mode: the preview image (or a card), or a prominent button.
	 *
	 * @param string $style    `poster` or `button`.
	 * @param int    $image_id Attachment id of the WooCommerce product image (0 = none).
	 * @param string $title    Product title.
	 * @param string $uid      Dialog id.
	 * @return string
	 */
	private static function launcher( string $style, int $image_id, string $title, string $uid ): string {
		$label = __( 'View in 3D', 'df-views-3d-product-viewer' );
		/* translators: %s: product name. */
		$aria  = sprintf( __( 'View %s in 3D', 'df-views-3d-product-viewer' ), $title );
		$icon  = '<span class="df-views-cube" aria-hidden="true"></span>';
		$attrs = ' type="button" data-df-views-open aria-haspopup="dialog" aria-controls="' . esc_attr( $uid ) . '" aria-label="' . esc_attr( $aria ) . '"';

		if ( 'button' === $style ) {
			return '<button class="df-views-launch"' . $attrs . '>' . $icon
				. '<span class="df-views-launch__text"><span class="df-views-launch__label">' . esc_html( $label ) . '</span>'
				. '<span class="df-views-launch__hint">' . esc_html__( 'Rotate and zoom in a large window', 'df-views-3d-product-viewer' ) . '</span></span></button>';
		}

		$img = $image_id > 0 ? wp_get_attachment_image(
			$image_id,
			'woocommerce_single',
			false,
			array(
				'class'    => 'df-views-poster__img',
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		) : '';
		$has = '' !== $img;
		return '<button class="df-views-poster' . ( $has ? '' : ' df-views-poster--empty' ) . '"' . $attrs . '>'
			. ( $has ? $img : '<span class="df-views-poster__empty">' . $icon . '</span>' )
			. '<span class="df-views-poster__badge">' . ( $has ? $icon : '' ) . esc_html( $label ) . '</span></button>';
	}

	/**
	 * How many widgets this request rendered (used by the frontend class to decide whether anything was placed).
	 *
	 * @return int
	 */
	public static function rendered_count(): int {
		return self::$rendered;
	}

	/**
	 * Register the plugin's front-end script and style (idempotent).
	 */
	public static function register_assets(): void {
		wp_register_style(
			'dfvi3dpr-frontend',
			DFVI3DPR_URL . 'assets/css/df-views-woo.css',
			array(),
			DFVI3DPR_VERSION
		);
		wp_register_script(
			'dfvi3dpr-frontend',
			DFVI3DPR_URL . 'assets/js/df-views-woo.js',
			array(),
			DFVI3DPR_VERSION,
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
	}

	/**
	 * Enqueue the front-end assets (only pages that actually render a widget get them).
	 */
	public static function enqueue_assets(): void {
		if ( wp_script_is( 'dfvi3dpr-frontend', 'enqueued' ) ) {
			return;
		}
		if ( ! wp_script_is( 'dfvi3dpr-frontend', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'dfvi3dpr-frontend' );
		wp_enqueue_script( 'dfvi3dpr-frontend' );
		wp_add_inline_script( 'dfvi3dpr-frontend', 'window.dfvi3dprConfig = ' . wp_json_encode( self::script_config() ) . ';', 'before' );
	}

	/**
	 * Data the front-end script needs. No nonces, no user data: the markup is safe to cache.
	 *
	 * @return array<string,mixed>
	 */
	public static function script_config(): array {
		$admin = Dfvi3dpr_Settings::show_admin_notes();
		return array(
			'origin'      => Dfvi3dpr_Viewer::origin(),
			'loader'      => Dfvi3dpr_Viewer::loader_url(),
			'readyMs'     => 120000,
			'adminNotes'  => $admin,
			'siteHost'    => wp_parse_url( home_url(), PHP_URL_HOST ),
			'helpUrl'     => Dfvi3dpr_Viewer::HELP_URL,
			'i18n'        => array(
				'photos'       => __( 'Photos', 'df-views-3d-product-viewer' ),
				'view3d'       => __( '3D view', 'df-views-3d-product-viewer' ),
				'viewIn3d'     => __( 'View in 3D', 'df-views-3d-product-viewer' ),
				'close'        => __( 'Close', 'df-views-3d-product-viewer' ),
				'retry'        => __( 'Try again', 'df-views-3d-product-viewer' ),
				'unavailable'  => __( 'The 3D view is not available right now.', 'df-views-3d-product-viewer' ),
				'slow'         => __( 'The 3D view is taking longer than usual to start.', 'df-views-3d-product-viewer' ),
				'loading'      => __( 'Loading the 3D view…', 'df-views-3d-product-viewer' ),
				/* translators: %s: host name of this website. */
				'notLicensed'  => __( 'This website is not allowed to show the 3D view yet. In DF Views open Settings → Embed domains and allow %s.', 'df-views-3d-product-viewer' ),
				'notFound'     => __( 'DF Views did not find this product. Check the DF Views Product field of the product.', 'df-views-3d-product-viewer' ),
				'removed'      => __( 'This product was unpublished in DF Views.', 'df-views-3d-product-viewer' ),
				'session'      => __( 'DF Views did not start a viewer session: check the product id and that the product is published, or try again later.', 'df-views-3d-product-viewer' ),
				'manifest'     => __( 'The viewer could not read the published product: DF Views did not answer, or a network filter, proxy or VPN in this browser blocked it.', 'df-views-3d-product-viewer' ),
				// What the shopper gets instead of the 3D view (0.6.1-8: the note promised photos even on a product without any).
				'adminPhotos'  => __( 'Shown to shop managers only. Visitors see the product photos; the options and Add to cart keep working.', 'df-views-3d-product-viewer' ),
				'adminNoPhoto' => __( 'Shown to shop managers only. There is no photo to fall back to, so visitors see the notice above instead of the 3D view; the options and Add to cart keep working.', 'df-views-3d-product-viewer' ),
				'followForm'   => __( 'Choose the options on the product page — the 3D view follows them.', 'df-views-3d-product-viewer' ),
				'tapToRotate'  => __( 'Tap to rotate', 'df-views-3d-product-viewer' ),
				'seeIn3d'      => __( 'See it in 3D', 'df-views-3d-product-viewer' ),
			),
		);
	}
}
