<?php
/**
 * DS Mobile Menu — Front-End Asset Manager
 *
 * Registers all CSS and JS assets, then conditionally enqueues them only
 * on pages where the navigation bar will render. This keeps the plugin
 * Core Web Vitals friendly — no unnecessary assets on pages that opt out.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Asset registration and conditional enqueueing.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */
class Assets {

	/**
	 * Style generator instance — used to retrieve generated CSS URL.
	 *
	 * @since 1.0.0
	 * @var   StyleGenerator
	 */
	private StyleGenerator $style_gen;

	/**
	 * Visibility evaluator.
	 *
	 * @since 1.0.0
	 * @var   Visibility
	 */
	private Visibility $visibility;

	/**
	 * Active layout slug.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $active_layout;

	/**
	 * General plugin settings.
	 *
	 * @since 1.0.0
	 * @var   array<string, mixed>
	 */
	private array $general_settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param StyleGenerator $style_gen  Style generator instance.
	 * @param Visibility     $visibility Visibility instance.
	 */
	public function __construct( StyleGenerator $style_gen, Visibility $visibility ) {
		$this->style_gen        = $style_gen;
		$this->visibility       = $visibility;
		$this->active_layout    = sanitize_key( (string) get_option( 'dsmm_active_layout', 'modern' ) );
		$this->general_settings = (array) get_option( 'dsmm_general_settings', array() );
	}

	/**
	 * Register and conditionally enqueue all front-end assets.
	 *
	 * Hooked to wp_enqueue_scripts (priority 10).
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		$this->register_styles();
		$this->register_scripts();

		if ( $this->should_enqueue() ) {
			$this->enqueue_styles();
			$this->enqueue_scripts();
			$this->localize_script();
		}
	}

	// ---------------------------------------------------------------------------
	// Registration
	// ---------------------------------------------------------------------------

	/**
	 * Register all front-end stylesheets (without enqueueing).
	 *
	 * @since 1.0.0
	 */
	private function register_styles(): void {
		// Core structural styles shared by all layouts.
		wp_register_style(
			'dsmm-core',
			DSMM_ASSETS_URL . 'css/dsmm-core.css',
			array(),
			DSMM_VERSION
		);

		// Active layout stylesheet — loaded on top of core.
		$layout_slug = $this->active_layout;
		wp_register_style(
			'dsmm-layout-' . $layout_slug,
			DSMM_ASSETS_URL . 'css/layouts/' . $layout_slug . '.css',
			array( 'dsmm-core' ),
			DSMM_VERSION
		);

		// Generated dynamic CSS (user colours/typography — written to a static file).
		$generated_url = $this->style_gen->get_generated_css_url();
		if ( $generated_url ) {
			wp_register_style(
				'dsmm-dynamic',
				$generated_url,
				array( 'dsmm-core' ),
				$this->style_gen->get_generated_css_version()
			);
		} else {
			add_action( 'wp_head', array( $this->style_gen, 'output_inline_fallback' ), 5 );
		}

		// Optional self-hosted Font Awesome subset.
		if ( ! empty( $this->general_settings['enable_font_awesome'] ) ) {
			wp_register_style(
				'dsmm-fontawesome',
				DSMM_ASSETS_URL . 'fonts/fontawesome/css/all.min.css',
				array(),
				'6.5.2'
			);
		}
	}

	/**
	 * Register all front-end scripts (without enqueueing).
	 *
	 * @since 1.0.0
	 */
	private function register_scripts(): void {
		wp_register_script(
			'dsmm-frontend',
			DSMM_ASSETS_URL . 'js/dsmm-frontend.js',
			array(), // No jQuery dependency.
			DSMM_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	// ---------------------------------------------------------------------------
	// Enqueueing
	// ---------------------------------------------------------------------------

	/**
	 * Enqueue registered stylesheets.
	 *
	 * @since 1.0.0
	 */
	private function enqueue_styles(): void {
		$layout_slug = $this->active_layout;

		wp_enqueue_style( 'dsmm-core' );
		wp_enqueue_style( 'dsmm-layout-' . $layout_slug );

		// Enqueue dashicons (WordPress core) for front-end rendering.
		wp_enqueue_style( 'dashicons' );

		if ( wp_style_is( 'dsmm-dynamic', 'registered' ) ) {
			wp_enqueue_style( 'dsmm-dynamic' );
		}

		if ( ! empty( $this->general_settings['enable_font_awesome'] ) ) {
			wp_enqueue_style( 'dsmm-fontawesome' );
		}
	}

	/**
	 * Enqueue registered scripts.
	 *
	 * @since 1.0.0
	 */
	private function enqueue_scripts(): void {
		wp_enqueue_script( 'dsmm-frontend' );
	}

	/**
	 * Localize front-end script data (wp_localize_script).
	 *
	 * @since 1.0.0
	 */
	private function localize_script(): void {
		$wc_settings      = (array) get_option( 'dsmm_wc_settings', array() );
		$visibility_rules = (array) get_option( 'dsmm_visibility_rules', array() );
		$cart_count       = 0;

		if ( class_exists( 'WooCommerce' )
			&& ! empty( $wc_settings['show_cart_count'] )
			&& function_exists( 'WC' )
			&& WC()->cart
		) {
			$cart_count = (int) WC()->cart->get_cart_contents_count();
		}

		$data = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'dsmm_frontend_nonce' ),
			'cartCount'    => $cart_count,
			'layout'       => sanitize_key( $this->active_layout ),
			'homeUrl'      => esc_url( home_url( '/' ) ),
			'currentUrl'   => esc_url( (string) ( get_permalink() ?: home_url( '/' ) ) ),
			'hideOnScroll' => (bool) ( $visibility_rules['hide_on_scroll'] ?? true ),
			'i18n'         => array(
				'menu' => esc_html__( 'Mobile Navigation', 'devstack-mobile-menu' ),
			),
		);

		wp_localize_script( 'dsmm-frontend', 'dsmmData', $data );
	}

	// ---------------------------------------------------------------------------
	// Guard
	// ---------------------------------------------------------------------------

	/**
	 * Determine whether assets should be enqueued on the current request.
	 *
	 * @since  1.0.0
	 * @return bool True to enqueue; false to skip.
	 */
	private function should_enqueue(): bool {
		// Never enqueue in the admin.
		if ( is_admin() ) {
			return false;
		}

		// Enqueue only if the menu is going to be rendered.
		return $this->visibility->should_render();
	}
}

