<?php
/**
 * Main plugin class.
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin controller.
 */
class ODOI_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var ODOI_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Admin handler.
	 *
	 * @var ODOI_Admin
	 */
	private $admin;

	/**
	 * Get singleton instance.
	 *
	 * @return ODOI_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->admin = new ODOI_Admin();

		register_activation_hook( ODOI_PLUGIN_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( ODOI_PLUGIN_FILE, array( __CLASS__, 'deactivate' ) );

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( ODOI_Daily_Image_Data::CACHE_BUSTER_OPTION, false ) ) {
			add_option( ODOI_Daily_Image_Data::CACHE_BUSTER_OPTION, 1, '', false );
		}
	}

	/**
	 * Deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Intentionally non-destructive.
	}

	/**
	 * Load text domain.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'mevabi-daily-image-block', false, dirname( plugin_basename( ODOI_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Register custom post type.
	 *
	 * @return void
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Daily Images', 'mevabi-daily-image-block' ),
			'singular_name'      => __( 'Daily Image', 'mevabi-daily-image-block' ),
			'add_new'            => __( 'Add New', 'mevabi-daily-image-block' ),
			'add_new_item'       => __( 'Add New Daily Image', 'mevabi-daily-image-block' ),
			'edit_item'          => __( 'Edit Daily Image', 'mevabi-daily-image-block' ),
			'new_item'           => __( 'New Daily Image', 'mevabi-daily-image-block' ),
			'view_item'          => __( 'View Daily Image', 'mevabi-daily-image-block' ),
			'search_items'       => __( 'Search Daily Images', 'mevabi-daily-image-block' ),
			'not_found'          => __( 'No daily images found.', 'mevabi-daily-image-block' ),
			'not_found_in_trash' => __( 'No daily images found in Trash.', 'mevabi-daily-image-block' ),
			'menu_name'          => __( 'Daily Images', 'mevabi-daily-image-block' ),
		);

		register_post_type(
			'odoi_daily_image',
			array(
				'labels'             => $labels,
				'public'             => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'supports'           => array( 'title' ),
				'capability_type'    => 'post',
				'has_archive'        => false,
				'menu_position'      => 25,
				'menu_icon'          => 'dashicons-format-image',
			)
		);
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register_shortcode() {
		add_shortcode( 'odoi_daily_image', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Register dynamic block.
	 *
	 * @return void
	 */
	public function register_block() {
		wp_register_script(
			'mevabi-daily-image-block-editor',
			ODOI_PLUGIN_URL . 'blocks/daily-image/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor' ),
			ODOI_PLUGIN_VERSION,
			true
		);

		register_block_type(
			ODOI_PLUGIN_DIR . 'blocks/daily-image',
			array(
				'editor_script'   => 'mevabi-daily-image-block-editor',
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Register classic widget.
	 *
	 * @return void
	 */
	public function register_widget() {
		register_widget( 'ODOI_Widget' );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			'odoi/v1',
			'/today-image',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'get_today_image_rest' ),
			)
		);
	}

	/**
	 * REST callback.
	 *
	 * @return WP_REST_Response
	 */
	public function get_today_image_rest( WP_REST_Request $request ) {
		$force_id = absint( $request->get_param( 'force_id' ) );
		$data     = ODOI_Daily_Image_Data::get_image_data( $force_id );
		$styles   = ODOI_Daily_Image_Data::get_style_settings();
		$payload  = $this->prepare_js_payload( $data, $styles );
		$response = rest_ensure_response( $payload );

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * Render shortcode.
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'class' => '',
			),
			$atts,
			'odoi_daily_image'
		);

		return $this->render_daily_image_markup( (int) $atts['id'], (string) $atts['class'] );
	}

	/**
	 * Render block.
	 *
	 * @param array<string,mixed> $attributes Block attrs.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$force_id = isset( $attributes['forcedPostId'] ) ? absint( $attributes['forcedPostId'] ) : 0;
		$classes  = isset( $attributes['extraClasses'] ) ? (string) $attributes['extraClasses'] : '';

		return $this->render_daily_image_markup( $force_id, $classes );
	}

	/**
	 * Render daily image markup.
	 *
	 * @param int    $forced_post_id Forced post id.
	 * @param string $extra_classes Extra classes.
	 * @return string
	 */
	private function render_daily_image_markup( $forced_post_id = 0, $extra_classes = '' ) {
		$this->enqueue_frontend_assets();

		$data   = ODOI_Daily_Image_Data::get_image_data( $forced_post_id );
		$styles = ODOI_Daily_Image_Data::get_style_settings();

		return $this->build_container_markup( $data, $styles, $forced_post_id, $extra_classes );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	private function enqueue_frontend_assets() {
		wp_enqueue_style(
			'odoi-frontend-style',
			ODOI_PLUGIN_URL . 'assets/css/odoi-frontend.css',
			array(),
			ODOI_PLUGIN_VERSION
		);

		wp_enqueue_script(
			'odoi-frontend-script',
			ODOI_PLUGIN_URL . 'assets/js/odoi-frontend.js',
			array(),
			ODOI_PLUGIN_VERSION,
			true
		);

		wp_localize_script(
			'odoi-frontend-script',
			'odoiDailyImage',
			array(
				'restUrl'      => esc_url_raw( rest_url( 'odoi/v1/today-image' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'emptyMessage' => esc_html__( 'No image available for this date yet.', 'mevabi-daily-image-block' ),
			)
		);
	}

	/**
	 * Build display container.
	 *
	 * @param array<string,mixed> $data Image data.
	 * @param array<string,mixed> $styles Style values.
	 * @param int                 $forced_post_id Forced post id.
	 * @param string              $extra_classes Extra class names.
	 * @return string
	 */
	private function build_container_markup( $data, $styles, $forced_post_id, $extra_classes ) {
		$classes = array( 'odoi-daily-image-container' );

		if ( ! empty( $extra_classes ) ) {
			$class_parts = preg_split( '/\s+/', $extra_classes );
			if ( is_array( $class_parts ) ) {
				foreach ( $class_parts as $class_name ) {
					$class_name = sanitize_html_class( $class_name );
					if ( ! empty( $class_name ) ) {
						$classes[] = $class_name;
					}
				}
			}
		}

		$style_attr = sprintf(
			'--odoi-font-size:%dpx;--odoi-text-color:%s;--odoi-background-color:%s;',
			max( 10, (int) $styles['font_size'] ),
			esc_attr( $styles['text_color'] ),
			esc_attr( $styles['background_color'] )
		);

		$container_id = 'odoi-daily-image-' . wp_generate_password( 8, false, false );

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $container_id ); ?>"
			class="<?php echo esc_attr( implode( ' ', array_unique( $classes ) ) ); ?>"
			style="<?php echo esc_attr( $style_attr ); ?>"
			data-odoi-date="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>"
			data-odoi-force-id="<?php echo esc_attr( $forced_post_id ); ?>"
		>
			<div class="odoi-daily-image-content">
				<?php echo wp_kses_post( $this->build_inner_markup( $data ) ); ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build inner HTML.
	 *
	 * @param array<string,mixed> $data Image data.
	 * @return string
	 */
	private function build_inner_markup( $data ) {
		if ( empty( $data['has_content'] ) ) {
			return '<p class="odoi-empty">' . esc_html__( 'No image available for this date yet.', 'mevabi-daily-image-block' ) . '</p>';
		}

		$output = '';

		if ( ! empty( $data['title'] ) ) {
			$output .= '<h3 class="odoi-title">' . esc_html( $data['title'] ) . '</h3>';
		}

		$output .= '<div class="odoi-image-wrap">';
		$output .= '<img class="odoi-image" src="' . esc_url( $data['image_url'] ) . '" alt="' . esc_attr( $data['image_alt'] ) . '" loading="lazy" />';
		$output .= '</div>';

		if ( ! empty( $data['description'] ) ) {
			$output .= '<div class="odoi-description">' . wp_kses_post( $data['description'] ) . '</div>';
		}

		return $output;
	}

	/**
	 * Prepare REST payload.
	 *
	 * @param array<string,mixed> $data Image data.
	 * @param array<string,mixed> $styles Style settings.
	 * @return array<string,mixed>
	 */
	private function prepare_js_payload( $data, $styles ) {
		return array(
			'has_content' => ! empty( $data['has_content'] ),
			'image_url'   => isset( $data['image_url'] ) ? esc_url_raw( $data['image_url'] ) : '',
			'image_alt'   => isset( $data['image_alt'] ) ? sanitize_text_field( $data['image_alt'] ) : '',
			'title'       => isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '',
			'description' => isset( $data['description'] ) ? wp_kses_post( $data['description'] ) : '',
			'date'        => current_time( 'Y-m-d' ),
			'styles'      => array(
				'font_size'        => max( 10, (int) $styles['font_size'] ),
				'text_color'       => sanitize_hex_color( $styles['text_color'] ) ?: '#222222',
				'background_color' => sanitize_hex_color( $styles['background_color'] ) ?: '#ffffff',
			),
		);
	}
}
