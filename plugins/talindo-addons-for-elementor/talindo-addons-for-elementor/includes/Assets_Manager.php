<?php
namespace Xtra\Addons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers all plugin scripts and styles via WordPress APIs.
 * Assets are registered (not enqueued globally) so Elementor can
 * enqueue them automatically only on pages that use each widget.
 */
final class Assets_Manager {

	private static ?Assets_Manager $instance = null;

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Attach hooks.
	 */
	public function init(): void {
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_frontend_assets' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Register all frontend scripts and styles.
	 * Called on elementor/frontend/after_register_scripts.
	 */
	public function register_frontend_assets(): void {
		$this->register_vendor_assets();
		$this->register_base_styles();
		$this->register_widget_assets();
		$this->register_extension_assets();
	}

	/**
	 * Editor panel styles (including the small badge on this plugin's widgets).
	 * Called on elementor/editor/after_enqueue_styles.
	 */
	public function enqueue_editor_assets(): void {
		wp_enqueue_style(
			'xtra-editor',
			XTRA_ASSETS . 'dist/css/xtra-editor.min.css',
			array(),
			XTRA_VERSION
		);
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Register the one bundled third-party library: the official "light" build of lottie-web (SVG renderer, no
	 * After Effects expressions, so animation files cannot execute code). Swiper comes from Elementor itself.
	 */
	private function register_vendor_assets(): void {
		wp_register_script(
			'xtra-lottie',
			XTRA_ASSETS . 'vendor/lottie/lottie_light.min.js',
			array(),
			'5.13.0',
			true
		);
	}

	/**
	 * Register the shared base stylesheet (CSS custom properties + utilities).
	 */
	private function register_base_styles(): void {
		wp_register_style(
			'xtra-base',
			XTRA_ASSETS . 'dist/css/xtra-base.min.css',
			array(),
			XTRA_VERSION
		);
	}

	/**
	 * Register assets of every extension (handle = `xtra-<id>`); enqueued on demand by the extension itself.
	 * Optional script dependencies live in assets/src/extensions/<id>/deps.json: {"scripts":["xtra-lottie"],"styles":[]}.
	 */
	private function register_extension_assets(): void {
		foreach ( \Xtra\Addons\Extensions\Extension_Base::discover() as $id => $class ) {
			$handle = $class::get_handle();
			$deps   = $this->read_deps( 'extensions/' . $id );

			wp_register_style(
				$handle,
				XTRA_ASSETS . 'dist/css/extensions/' . $handle . '.min.css',
				$deps['styles'],
				XTRA_VERSION
			);

			wp_register_script(
				$handle,
				XTRA_ASSETS . 'dist/js/extensions/' . $handle . '.min.js',
				array_merge( array( 'elementor-frontend' ), $deps['scripts'] ),
				XTRA_VERSION,
				true
			);
		}
	}

	/**
	 * Optional per-widget / per-extension dependency manifest.
	 *
	 * @param string $folder Path under assets/src/, e.g. `widgets/xtra-counter-up`.
	 * @return array{scripts:string[],styles:string[]}
	 */
	private function read_deps( string $folder ): array {
		$out  = array( 'scripts' => array(), 'styles' => array() );
		$file = XTRA_PATH . 'assets/src/' . $folder . '/deps.json';

		if ( ! file_exists( $file ) ) {
			return $out;
		}

		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file
		if ( is_array( $data ) ) {
			$out['scripts'] = isset( $data['scripts'] ) ? array_map( 'sanitize_key', (array) $data['scripts'] ) : array();
			$out['styles']  = isset( $data['styles'] ) ? array_map( 'sanitize_key', (array) $data['styles'] ) : array();
		}

		return $out;
	}

	/**
	 * Register per-widget scripts and styles.
	 * Each handle matches what the widget declares in get_script_depends()
	 * and get_style_depends().
	 *
	 * Webpack output pattern:
	 *   JS  → assets/dist/js/widgets/{handle}.min.js
	 *   CSS → assets/dist/css/widgets/{handle}.min.css
	 */
	private function register_widget_assets(): void {
		// Handles come from the widget folders; dependencies from assets/src/widgets/<slug>/deps.json.
		$widgets = array();
		foreach ( array_keys( Loader::instance()->get_widget_map() ) as $slug ) {
			$widgets[ $slug ] = $this->read_deps( 'widgets/' . $slug );
		}

		foreach ( $widgets as $handle => $deps ) {
			wp_register_script(
				$handle,
				XTRA_ASSETS . 'dist/js/widgets/' . $handle . '.min.js',
				array_merge( array( 'jquery', 'elementor-frontend' ), $deps['scripts'] ),
				XTRA_VERSION,
				true
			);

			wp_register_style(
				$handle,
				XTRA_ASSETS . 'dist/css/widgets/' . $handle . '.min.css',
				array_merge( array( 'xtra-base' ), $deps['styles'] ),
				XTRA_VERSION
			);
		}

		// Localize Post Grid with AJAX URL + nonce so the JS handler can reach admin-ajax.php.
		wp_localize_script(
			'xtra-post-grid',
			'XtraPostGrid',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'xtra_post_grid_nonce' ),
				'i18n'    => array(
					'loading' => __( 'Loading…', 'talindo-addons-for-elementor' ),
					'noMore'  => __( 'No More Posts', 'talindo-addons-for-elementor' ),
				),
			)
		);
	}
}
