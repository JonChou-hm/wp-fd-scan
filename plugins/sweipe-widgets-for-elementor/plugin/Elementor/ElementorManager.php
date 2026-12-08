<?php
/**
 * Elementor manager for the free build.
 *
 * Same class name and namespace as the companion plugin's manager, because the widget
 * classes reference `ElementorManager::CATEGORY_ID`. The difference is the widget list
 * (no WooCommerce, no restaurant vertical) and the absence of the theme-builder wiring.
 * The asset maps are a subset of the companion plugin's; keep them in step when a widget
 * gains a stylesheet or a script there.
 *
 * @package MobiusStudio\SweipeWidgets\Elementor
 */

namespace MobiusStudio\SweipeWidgets\Elementor;

use MobiusStudio\SweipeWidgets\Services\AssetService;

/**
 * Registers the widget category, the widgets and their assets.
 */
class ElementorManager {

	private const WIDGET_NAMESPACE = 'MobiusStudio\\SweipeWidgets\\Elementor\\Widgets\\';

	public const CATEGORY_ID = 'sweipe';

	/**
	 * Kept for source compatibility with the shared widgets; no WooCommerce widget ships
	 * in this build, so nothing is ever filed under it.
	 */
	public const WC_CATEGORY_ID = 'sweipe-woocommerce';

	/**
	 * The general widgets. Same order as the companion plugin's list.
	 *
	 * @var string[]
	 */
	private array $widgets = array(
		'PostsWidget',
		'TestimonialsWidget',
		'PortfolioWidget',
		'PricingTableWidget',
		'ProgressTrackerWidget',
		'FormWidget',
		'ReviewsWidget',
		'StatsWidget',
		'TimelineWidget',
		'CountdownWidget',
		'CallToActionWidget',
		'FlipBoxWidget',
		'AnimatedHeadlineWidget',
		'BlockquoteWidget',
		'TableWidget',
		'AccordionWidget',
		'MarqueeWidget',
		'ChipsWidget',
		'SwitchesWidget',
		'MetaRowWidget',
		'CodeHighlightWidget',
		'ShareButtonsWidget',
		'SocialIconsWidget',
		'GalleryWidget',
		'SlidesWidget',
		'MediaCarouselWidget',
		'ImageComparisonWidget',
		'HotspotWidget',
		'TableOfContentsWidget',
		'NavMenuWidget',
		'BreadcrumbsWidget',
		'PostNavigationWidget',
		'VideoPlaylistWidget',
		'LoginWidget',
		'SearchWidget',
		'FacebookButtonWidget',
		'FacebookCommentsWidget',
		'FacebookEmbedWidget',
		'FacebookPageWidget',
		'LottieWidget',
		'OffCanvasWidget',
		'LoopGridWidget',
		'LoopCarouselWidget',
	);

	public function __construct() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_widget_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/frontend/after_enqueue_styles', array( $this, 'enqueue_frontend_styles' ) );
		add_action( 'elementor/frontend/after_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_document_widget_styles' ), 20 );
	}

	/**
	 * The names of the widgets this build registers, without the `sweipe-` prefix.
	 *
	 * @return string[]
	 */
	public static function widget_names(): array {
		return array(
			'posts',
			'testimonials',
			'portfolio',
			'pricing-table',
			'progress-tracker',
			'form',
			'reviews',
			'stats',
			'timeline',
			'countdown',
			'call-to-action',
			'flip-box',
			'animated-headline',
			'blockquote',
			'table',
			'accordion',
			'marquee',
			'chips',
			'switches',
			'meta-row',
			'code-highlight',
			'share-buttons',
			'social-icons',
			'gallery',
			'slides',
			'media-carousel',
			'image-comparison',
			'hotspot',
			'table-of-contents',
			'nav-menu',
			'breadcrumbs',
			'post-navigation',
			'video-playlist',
			'login',
			'search',
			'facebook-button',
			'facebook-comments',
			'facebook-embed',
			'facebook-page',
			'lottie',
			'off-canvas',
			'loop-grid',
			'loop-carousel',
		);
	}

	/**
	 * The restaurant category id. Present because a few shared widgets reference it; no
	 * widget in this build is filed there.
	 */
	public static function restaurant_category(): string {
		return self::CATEGORY_ID . '-restaurant';
	}

	public function register_widget_category( \Elementor\Elements_Manager $elements_manager ): void {
		$elements_manager->add_category(
			self::CATEGORY_ID,
			array(
				'title' => esc_html__( 'Sweipe', 'sweipe-widgets-for-elementor' ),
				'icon'  => 'fa fa-plug',
			)
		);
	}

	public function register_widgets( \Elementor\Widgets_Manager $widgets_manager ): void {
		foreach ( $this->widgets as $widget_class ) {
			$class_name = self::WIDGET_NAMESPACE . $widget_class;
			if ( class_exists( $class_name ) ) {
				$widgets_manager->register( new $class_name() );
			}
		}
	}

	/**
	 * Styles for a page Elementor rendered. Elementor does not fire its own
	 * `after_enqueue_styles` on a page it did not build, so the base layout sheet and the
	 * styles of the widgets used in the current document are enqueued here as well.
	 */
	public function enqueue_document_widget_styles(): void {
		if ( is_admin() ) {
			return;
		}

		self::enqueue_plugin_style( 'sweipe-elementor-layout-base', 'layout-base.css' );

		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id || 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return;
		}

		$vocabulary = array(
			'layout-utilities' => 'layout-utilities.css',
			'table'            => 'table.css',
			'marquee'          => 'marquee.css',
			'meta-row'         => 'meta-row.css',
		);
		foreach ( $vocabulary as $name => $file ) {
			self::enqueue_plugin_style( 'sweipe-elementor-' . $name, $file );
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $data ) || '' === $data ) {
			return;
		}
		if ( ! preg_match_all( '/"widgetType":"sweipe-([a-z0-9-]+)"/', $data, $m ) ) {
			return;
		}
		foreach ( array_unique( $m[1] ) as $name ) {
			$handle = 'sweipe-elementor-' . $name;
			if ( wp_style_is( $handle, 'registered' ) ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	private static function enqueue_plugin_style( string $handle, string $file ): void {
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, SWEIPE_WIDGETS_URL . 'assets/css/elementor/' . $file, array(), SWEIPE_WIDGETS_VERSION );
		}
		wp_enqueue_style( $handle );
	}

	public function enqueue_frontend_styles(): void {
		$css_files = array(
			'sweipe-elementor-layout-base'      => 'layout-base.css',
			'sweipe-elementor-layout-utilities' => 'layout-utilities.css',
			'sweipe-embla-carousel'             => 'embla-carousel.css',
		);
		foreach ( self::widget_names() as $name ) {
			$file = 0 === strpos( $name, 'facebook-' ) ? 'facebook.css' : $name . '.css';
			$css_files[ 'sweipe-elementor-' . $name ] = $file;
		}
		foreach ( $css_files as $handle => $file ) {
			wp_register_style( $handle, SWEIPE_WIDGETS_URL . 'assets/css/elementor/' . $file, array(), SWEIPE_WIDGETS_VERSION );
		}
	}

	public function enqueue_frontend_scripts(): void {
		$jquery = array( 'jquery' );
		$js_files = array(
			'portfolio'         => $jquery,
			'progress-tracker'  => $jquery,
			'form'              => $jquery,
			'countdown'         => $jquery,
			'animated-headline' => $jquery,
			'code-highlight'    => $jquery,
			'gallery'           => $jquery,
			'image-comparison'  => $jquery,
			'hotspot'           => $jquery,
			'table-of-contents' => $jquery,
			'chips'             => array(),
			'switches'          => array(),
			'timeline'          => array(),
			'nav-menu'          => $jquery,
			'video-playlist'    => $jquery,
			'login'             => $jquery,
			'search'            => $jquery,
			'lottie'            => array( 'jquery', 'sweipe-lottie-web' ),
			'off-canvas'        => $jquery,
			'loop-grid'         => $jquery,
		);
		foreach ( $js_files as $name => $deps ) {
			$relative = AssetService::script_path( 'assets/js/elementor/' . $name . '.js' );
			wp_register_script( 'sweipe-elementor-' . $name, SWEIPE_WIDGETS_URL . $relative, $deps, AssetService::version( $relative ), true );
		}

		wp_register_script( AbstractWidget::CAROUSEL_HANDLE, SWEIPE_WIDGETS_URL . 'dist/frontend/carousels.js', array(), SWEIPE_WIDGETS_VERSION, true );

		// lottie-web 5.12.2 (MIT), bundled: WordPress.org accepts no scripts loaded from a CDN.
		// The light build: SVG renderer only and no expression engine, so an animation file
		// from a URL an editor typed cannot run code through `eval`.
		wp_register_script( 'sweipe-lottie-web', SWEIPE_WIDGETS_URL . 'assets/js/vendor/lottie-web/lottie_light.min.js', array(), '5.12.2', true );

		wp_localize_script(
			'sweipe-elementor-form',
			'sweipeFormSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sweipe_form_nonce' ),
			)
		);
		wp_localize_script(
			'sweipe-elementor-login',
			'sweipeLoginSettings',
			array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) )
		);
	}

	public static function is_elementor_active(): bool {
		return (bool) did_action( 'elementor/loaded' );
	}

	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
