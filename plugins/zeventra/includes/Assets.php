<?php
/**
 * Centralized CSS/JS registration and enqueue management.
 *
 * Asset registration/loading lives here.
 *
 * @package Zeventra_Event_Builder
 */

namespace Zeventra;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin asset manager.
 */
class Assets {

	/**
	 * Singleton.
	 *
	 * @var Assets|null
	 */
	private static $instance = null;

	/**
	 * Asset definitions.
	 *
	 * @var array
	 */
	private $assets = array();

	/**
	 * Runtime flags set when shortcodes render after wp_enqueue_scripts.
	 *
	 * @var array<string,bool>
	 */
	private $requested = array(
		'calendar' => false,
		'booking'  => false,
		'frontend' => false,
	);

	/**
	 * FullCalendar themes requested on this page (theme slug => true).
	 *
	 * @var array<string,bool>
	 */
	private $requested_fc_themes = array();

	/**
	 * Request-level cache for content_has_shortcode().
	 *
	 * @var array<string,bool>
	 */
	private $shortcode_detect_cache = array();

	/**
	 * Get singleton.
	 *
	 * @return Assets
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
		$this->define_assets();
		$this->setup_hooks();
	}

	/**
	 * Hook registration / enqueue.
	 *
	 * @return void
	 */
	private function setup_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_global_signin_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_booking_assets' ), 25 );
		add_action( 'wp_enqueue_scripts', array( $this, 'general_enqueue_fontawesome' ), 30 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_brand_color_styles' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'zozo_eb_assets_enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'zozo_enqueue_filter_assets' ) );
		// Elementor preview/editor: register handles so widget get_*_depends resolve.
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'register_frontend_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'register_frontend_assets' ), 5 );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'register_frontend_assets' ), 5 );

		add_action( 'admin_enqueue_scripts', array( $this, 'register_admin_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_action( 'wp_footer', array( $this, 'zozo_eb_ensure_magnific_popup_styles' ), 5 );
		add_action( 'wp_footer', array( $this, 'flush_late_asset_requests' ), 1 );
	}

	/**
	 * Define handles (preserve existing handle names).
	 *
	 * @return void
	 */
	/**
	 * Allowed FullCalendar 7.1.3 stock themes and default palettes.
	 *
	 * @return array<string,array{palette:string,palette_file:string}>
	 */
	public static function get_fullcalendar_theme_map() {
		return array(
			'classic' => array(
				'palette'      => '',
				'palette_file' => 'palette.css',
			),
			'monarch' => array(
				'palette'      => 'purple',
				'palette_file' => 'palettes/purple.css',
			),
			'forma'   => array(
				'palette'      => 'blue',
				'palette_file' => 'palettes/blue.css',
			),
			'breezy'  => array(
				'palette'      => 'indigo',
				'palette_file' => 'palettes/indigo.css',
			),
			'pulse'   => array(
				'palette'      => 'red',
				'palette_file' => 'palettes/red.css',
			),
		);
	}

	/**
	 * Default FullCalendar theme (existing Zeventra / v6-standard appearance).
	 *
	 * @return string
	 */
	public static function get_fullcalendar_default_theme() {
		return 'classic';
	}

	/**
	 * Normalize a shortcode theme value to an allowlisted slug.
	 *
	 * @param string $theme Raw theme attribute.
	 * @return string
	 */
	public static function normalize_fullcalendar_theme( $theme ) {
		$theme = sanitize_key( (string) $theme );
		$map   = self::get_fullcalendar_theme_map();
		if ( '' === $theme || ! isset( $map[ $theme ] ) ) {
			return self::get_fullcalendar_default_theme();
		}
		return $theme;
	}

	/**
	 * Register per-theme FullCalendar style/script handles into $this->assets.
	 *
	 * @return void
	 */
	private function define_fullcalendar_theme_assets() {
		$base = ZEVENTRA_PLUGIN_URL . 'libraries/full-calendar/themes/';
		foreach ( self::get_fullcalendar_theme_map() as $slug => $meta ) {
			$style_handle   = 'fullcalendar-theme-' . $slug;
			$palette_handle = 'fullcalendar-palette-' . $slug;
			$script_handle  = 'fullcalendar-theme-' . $slug;

			$this->assets['frontend']['styles'][ $style_handle ] = array(
				'src'  => $base . $slug . '/theme.css',
				'deps' => array( 'fullcalendar-skeleton' ),
				'ver'  => '7.1.3',
			);
			$this->assets['frontend']['styles'][ $palette_handle ] = array(
				'src'  => $base . $slug . '/' . $meta['palette_file'],
				'deps' => array( $style_handle ),
				'ver'  => '7.1.3',
			);
			$this->assets['frontend']['scripts'][ $script_handle ] = array(
				'src'       => $base . $slug . '/global.js',
				'deps'      => array( 'fullcalendar' ),
				'ver'       => '7.1.3',
				'in_footer' => true,
			);
		}
	}

	/**
	 * Whether a frontend style/script handle belongs to the FullCalendar theme stack.
	 *
	 * @param string $handle Asset handle.
	 * @return bool
	 */
	private function is_fullcalendar_theme_handle( $handle ) {
		return ( 0 === strpos( $handle, 'fullcalendar-theme-' ) )
			|| ( 0 === strpos( $handle, 'fullcalendar-palette-' ) );
	}

	/**
	 * Themes that should load on the current request.
	 *
	 * @return string[]
	 */
	private function get_requested_fullcalendar_themes() {
		$themes = array_keys( array_filter( $this->requested_fc_themes ) );
		if ( empty( $themes ) ) {
			$themes = array( self::get_fullcalendar_default_theme() );
		}
		return array_values( array_unique( $themes ) );
	}

	/**
	 * Enqueue skeleton + selected FullCalendar theme CSS/JS.
	 *
	 * @return void
	 */
	private function enqueue_fullcalendar_theme_assets() {
		if ( ! wp_style_is( 'fullcalendar-skeleton', 'enqueued' ) ) {
			wp_enqueue_style( 'fullcalendar-skeleton' );
		}
		if ( ! wp_script_is( 'fullcalendar', 'enqueued' ) ) {
			wp_enqueue_script( 'fullcalendar' );
		}

		foreach ( $this->get_requested_fullcalendar_themes() as $slug ) {
			$style_handle   = 'fullcalendar-theme-' . $slug;
			$palette_handle = 'fullcalendar-palette-' . $slug;
			$script_handle  = 'fullcalendar-theme-' . $slug;

			if ( ! wp_style_is( $style_handle, 'enqueued' ) ) {
				wp_enqueue_style( $style_handle );
			}
			if ( ! wp_style_is( $palette_handle, 'enqueued' ) ) {
				wp_enqueue_style( $palette_handle );
			}
			if ( ! wp_script_is( $script_handle, 'enqueued' ) ) {
				wp_enqueue_script( $script_handle );
			}
		}

		// Custom overrides after skeleton + selected theme/palette styles.
		if ( ! wp_style_is( 'zeventra-fullcalendar-custom', 'enqueued' ) ) {
			$deps = array( 'fullcalendar-skeleton' );
			foreach ( $this->get_requested_fullcalendar_themes() as $slug ) {
				$deps[] = 'fullcalendar-palette-' . $slug;
			}
			// Re-register with theme palette deps so override order is correct.
			wp_register_style(
				'zeventra-fullcalendar-custom',
				ZEVENTRA_PLUGIN_URL . 'assets/css/zeventra-fullcalendar-custom.css',
				array_values( array_unique( $deps ) ),
				ZEVENTRA_VERSION
			);
			wp_enqueue_style( 'zeventra-fullcalendar-custom' );
		}
	}

	private function define_assets() {
		$this->assets = array(
			'frontend'       => array(
				'styles'  => array(
					'zozo-ec-frontend' => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'assets/css/frontend-style.css',
						'deps' => array(),
						'ver'  => ZEVENTRA_VERSION,
					),
					'zozo-ec-styles' => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'assets/css/styles.css',
						'deps' => array(),
						'ver'  => ZEVENTRA_VERSION,
					),
					'swiper-css'       => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.css',
						'deps' => array(),
						'ver'  => '14.2.0',
					),
					'flatpickr-css'    => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'libraries/flat-picker/flatpickr.min.css',
						'deps' => array(),
						'ver'  => '4.6.13',
					),
					// FullCalendar 7.1.3 skeleton (always required with any stock theme).
					'fullcalendar-skeleton' => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'libraries/full-calendar/skeleton.css',
						'deps' => array(),
						'ver'  => '7.1.3',
					),
					// Zeventra custom FullCalendar overrides (after library theme/palette).
					'zeventra-fullcalendar-custom' => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'assets/css/zeventra-fullcalendar-custom.css',
						'deps' => array( 'fullcalendar-skeleton' ),
						'ver'  => ZEVENTRA_VERSION,
					),
				),
				'scripts' => array(
					'fullcalendar'     => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'libraries/full-calendar/fullcalendar.global.js',
						'deps'      => array(),
						'ver'       => '7.1.3',
						'in_footer' => true,
					),
					'swiper-js'        => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.js',
						'deps'      => array(),
						'ver'       => '14.2.0',
						'in_footer' => true,
					),
					'zozo-ec-frontend' => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'assets/js/frontend-script.js',
						'deps'      => array( 'jquery' ),
						'ver'       => ZEVENTRA_VERSION,
						'in_footer' => true,
					),
					'flatpickr-js'     => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'libraries/flat-picker/flatpickr.min.js',
						'deps'      => array(),
						'ver'       => '4.6.13',
						'in_footer' => true,
					),
				),
			),
			'admin'          => array(
				'styles'  => array(
					'zozo-ec-all-events' => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'admin/assets/css/admin-all-events.css',
						'deps' => array(),
						'ver'  => ZEVENTRA_VERSION,
					),
					'zozo-ec-select2'    => array(
						'src'  => ZEVENTRA_PLUGIN_URL . 'libraries/select2/select2.min.css',
						'deps' => array(),
						'ver'  => '4.1.0',
					),
				),
				'scripts' => array(
					'zozo-ec-select2'        => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'libraries/select2/select2.min.js',
						'deps'      => array( 'jquery' ),
						'ver'       => '4.1.0',
						'in_footer' => true,
					),
					'zozo-ec-admin'          => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'admin/assets/js/admin-script.js',
						'deps'      => array( 'jquery', 'zozo-ec-select2' ),
						'ver'       => ZEVENTRA_VERSION,
						'in_footer' => true,
					),
					'zozo-ec-cat-uploader'   => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'admin/assets/js/category-img-uploader.js',
						'deps'      => array( 'jquery', 'media-upload', 'thickbox' ),
						'ver'       => ZEVENTRA_VERSION,
						'in_footer' => true,
					),
					'zozo-ec-plugin-options' => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'admin/assets/js/plugin-options.js',
						'deps'      => array( 'jquery' ),
						'ver'       => ZEVENTRA_VERSION,
						'in_footer' => true,
					),
					'zozo-ec-color-alpha'    => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'admin/assets/js/wp-color-picker-alpha.min.js',
						'deps'      => array( 'wp-color-picker' ),
						'ver'       => '3.0.4',
						'in_footer' => true,
					),
				),
			),
			'booking'        => array(
				'styles'  => array(
				),
				'scripts' => array(
					'zozo-coupon' => array(
						'src'       => ZEVENTRA_PLUGIN_URL . 'booking-system/assets/js/booking-frontend.js',
						'deps'      => array( 'jquery' ),
						'ver'       => ZEVENTRA_VERSION,
						'in_footer' => true,
					),
				),
			),
			'fontawesome'    => array(
				'handle'   => 'zozo-ec-fontawesome',
				'src'      => ZEVENTRA_PLUGIN_URL . 'libraries/fontawesome/css/all.min.css',
				'ver'      => '7.0.1',
				'external' => false,
			),
		);

		$this->define_fullcalendar_theme_assets();
	}

	/**
	 * Whether page content (classic or Elementor JSON) contains a shortcode tag.
	 *
	 * Uses shared zozo_page_contains_shortcode() when available. Request-cached.
	 *
	 * @param string $tag Shortcode tag.
	 * @return bool
	 */
	public function content_has_shortcode( $tag ) {
		$tag = sanitize_key( (string) $tag );
		if ( '' === $tag ) {
			return false;
		}

		if ( isset( $this->shortcode_detect_cache[ $tag ] ) ) {
			return $this->shortcode_detect_cache[ $tag ];
		}

		$found = false;

		global $post;
		if ( $post instanceof \WP_Post ) {
			if ( function_exists( 'zozo_page_contains_shortcode' ) ) {
				$found = (bool) zozo_page_contains_shortcode( $post, $tag );
			} elseif ( has_shortcode( $post->post_content, $tag ) ) {
				$found = true;
			} else {
				$elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
				if ( is_array( $elementor_data ) ) {
					$elementor_data = wp_json_encode( $elementor_data );
				}
				$found = is_string( $elementor_data )
					&& '' !== $elementor_data
					&& false !== strpos( $elementor_data, $tag );
			}
		}

		if ( ! $found ) {
			$found = (bool) apply_filters( 'zozo_eb_content_has_shortcode', false, $tag );
		}

		$this->shortcode_detect_cache[ $tag ] = $found;
		return $found;
	}

	/**
	 * Clear request-level shortcode detection cache (tests only).
	 *
	 * @return void
	 */
	public function reset_shortcode_detect_cache_for_tests() {
		$this->shortcode_detect_cache = array();
	}

	/**
	 * Shortcodes that require the core frontend bundle.
	 *
	 * @return string[]
	 */
	private function frontend_shortcodes() {
		return array(
			'event_builder_full_calendar',
			'event_builder_full_calendar2',
			'zeventra_grid_view',
			'zeventra_list_view',
			'zozo_login_form',
			'zozo_register_form',
			'zozo_user_button',
			'zozo_event_booking_form',
			'zozo_event_payment',
			'zozo_payment_success',
		);
	}

	/**
	 * Whether core frontend CSS/JS should load.
	 *
	 * @return bool
	 */
	public function should_load_frontend_assets() {
		if (
			is_singular( 'zozo_event' )
			|| is_post_type_archive( 'zozo_event' )
			|| is_singular( 'zozo_schedule' )
		) {
			return true;
		}

		$taxes = array( 'zozo_organizer', 'zozo_location', 'zozo_event_category', 'zozo_event_tag', 'zozo_event_label', 'zozo_speaker' );
		foreach ( $taxes as $tax ) {
			if ( is_tax( $tax ) ) {
				return true;
			}
		}

		foreach ( $this->frontend_shortcodes() as $shortcode ) {
			if ( $this->content_has_shortcode( $shortcode ) ) {
				return true;
			}
		}

		if ( ! empty( $this->requested['frontend'] ) || ! empty( $this->requested['calendar'] ) || ! empty( $this->requested['booking'] ) ) {
			return true;
		}

		return (bool) apply_filters( 'zozo_eb_force_load_frontend_assets', false );
	}

	/**
	 * Whether FullCalendar assets are needed.
	 *
	 * @return bool
	 */
	public function needs_calendar_assets() {
		if ( $this->content_has_shortcode( 'event_builder_full_calendar' ) || $this->content_has_shortcode( 'event_builder_full_calendar2' ) ) {
			return true;
		}

		if ( ! empty( $this->requested['calendar'] ) ) {
			return true;
		}

		return (bool) apply_filters( 'zozo_eb_force_load_calendar_assets', false );
	}

	/**
	 * Whether Swiper is required outside Elementor widget deps.
	 *
	 * @return bool
	 */
	public function needs_swiper_assets() {
		if ( is_singular( 'zozo_event' ) || is_singular( 'zozo_schedule' ) ) {
			return true;
		}

		if (
			is_tax( 'zozo_organizer' )
			|| is_tax( 'zozo_location' )
			|| is_tax( 'zozo_event_category' )
			|| is_tax( 'zozo_event_tag' )
			|| is_tax( 'zozo_event_label' )
			|| is_post_type_archive( 'zozo_event' )
		) {
			return true;
		}

		return (bool) apply_filters( 'zozo_eb_force_load_swiper_assets', false );
	}

	/**
	 * Whether booking frontend assets are needed.
	 *
	 * @return bool
	 */
	public function needs_booking_assets() {
		if ( is_singular( 'zozo_event' ) ) {
			return true;
		}

		$tags = array(
			'zozo_event_booking_form',
			'zozo_event_payment',
			'zozo_payment_success',
		);

		foreach ( $tags as $tag ) {
			if ( $this->content_has_shortcode( $tag ) ) {
				return true;
			}
		}

		if ( ! empty( $this->requested['booking'] ) ) {
			return true;
		}

		return (bool) apply_filters( 'zozo_eb_force_load_booking_assets', false );
	}

	/**
	 * Request calendar assets from a shortcode render path.
	 *
	 * @param string $theme Optional FullCalendar stock theme slug.
	 * @return void
	 */
	public function request_calendar_assets( $theme = '' ) {
		$this->requested['calendar'] = true;
		$this->requested['frontend'] = true;
		$theme                         = self::normalize_fullcalendar_theme( $theme );
		$this->requested_fc_themes[ $theme ] = true;
		$this->ensure_calendar_assets();
	}

	/**
	 * Request booking assets from a shortcode render path.
	 *
	 * @param array $localize Optional localize payload for zozo_coupon.
	 * @return void
	 */
	public function request_booking_assets( $localize = array() ) {
		$this->requested['booking']  = true;
		$this->requested['frontend'] = true;
		$this->ensure_booking_assets( $localize );
	}

	/**
	 * Request core frontend assets from a shortcode render path.
	 *
	 * @return void
	 */
	public function request_frontend_assets() {
		$this->requested['frontend'] = true;
		$this->ensure_frontend_assets();
	}

	/**
	 * Enqueue calendar stack immediately (safe during/after shortcode render).
	 *
	 * @return void
	 */
	public function ensure_calendar_assets() {
		$this->register_frontend_assets();

		if ( ! wp_style_is( 'zozo-ec-frontend', 'enqueued' ) ) {
			wp_enqueue_style( 'zozo-ec-frontend' );
		}

		$this->enqueue_fullcalendar_theme_assets();

		if ( ! wp_script_is( 'zozo-ec-frontend', 'enqueued' ) ) {
			wp_enqueue_script( 'zozo-ec-frontend' );
		}

		$this->localize_frontend_script();
		$this->general_enqueue_fontawesome();

		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-frontend' );
		}
	}

	/**
	 * Enqueue booking CSS/JS immediately.
	 *
	 * @param array $localize Optional zozo_coupon data.
	 * @return void
	 */
	public function ensure_booking_assets( $localize = array() ) {
		$this->register_booking_assets();

		// Booking UI styles live in assets/css/styles.css (zozo-ec-base-styles).
		// Do not enqueue the missing zozo-booking-frontend stylesheet handle.
		if ( ! wp_style_is( 'zozo-ec-base-styles', 'enqueued' ) ) {
			wp_enqueue_style(
				'zozo-ec-base-styles',
				ZEVENTRA_PLUGIN_URL . 'assets/css/styles.css',
				array(),
				ZEVENTRA_VERSION
			);
		}

		if ( ! wp_script_is( 'zozo-coupon', 'enqueued' ) ) {
			wp_enqueue_script( 'zozo-coupon' );
		}

		if ( ! empty( $localize ) && is_array( $localize ) ) {
			wp_localize_script( 'zozo-coupon', 'zozo_coupon', $localize );
		}

		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
		}
	}

	/**
	 * Enqueue core frontend immediately.
	 *
	 * @return void
	 */
	public function ensure_frontend_assets() {
		$this->register_frontend_assets();

		if ( ! wp_style_is( 'zozo-ec-frontend', 'enqueued' ) ) {
			wp_enqueue_style( 'zozo-ec-frontend' );
		}
		if ( ! wp_script_is( 'zozo-ec-frontend', 'enqueued' ) ) {
			wp_enqueue_script( 'zozo-ec-frontend' );
		}

		$this->localize_frontend_script();

		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-frontend' );
		}
	}

	/**
	 * Flush late requests in footer (prints late-enqueued footer scripts).
	 *
	 * @return void
	 */
	public function flush_late_asset_requests() {
		if ( ! empty( $this->requested['calendar'] ) ) {
			$this->ensure_calendar_assets();
		}
		if ( ! empty( $this->requested['booking'] ) ) {
			$this->ensure_booking_assets();
		}
		if ( ! empty( $this->requested['frontend'] ) ) {
			$this->ensure_frontend_assets();
		}
	}

	/**
	 * Register booking handles.
	 *
	 * @return void
	 */
	public function register_booking_assets() {
		foreach ( $this->assets['booking']['styles'] as $handle => $args ) {
			if ( ! wp_style_is( $handle, 'registered' ) ) {
				wp_register_style( $handle, $args['src'], $args['deps'], $args['ver'] );
			}
		}
		foreach ( $this->assets['booking']['scripts'] as $handle => $args ) {
			if ( ! wp_script_is( $handle, 'registered' ) ) {
				wp_register_script( $handle, $args['src'], $args['deps'], $args['ver'], ! empty( $args['in_footer'] ) );
			}
		}
	}

	/**
	 * Register frontend handles.
	 *
	 * @return void
	 */
	public function register_frontend_assets() {
		if ( ! empty( $this->assets['frontend']['styles'] ) ) {
			foreach ( $this->assets['frontend']['styles'] as $handle => $args ) {
				if ( ! empty( $args['external'] ) ) {
					wp_register_style( $handle, $args['src'], $args['deps'] ?? array(), $args['ver'] ?? null );
				} else {
					wp_register_style( $handle, $args['src'], $args['deps'] ?? array(), $args['ver'] ?? ZEVENTRA_VERSION );
				}
			}
		}

		if ( ! empty( $this->assets['frontend']['scripts'] ) ) {
			foreach ( $this->assets['frontend']['scripts'] as $handle => $args ) {
				$deps      = $args['deps'] ?? array();
				$ver       = $args['ver'] ?? ZEVENTRA_VERSION;
				$in_footer = $args['in_footer'] ?? false;
				wp_register_script( $handle, $args['src'], $deps, $ver, $in_footer );
			}
		}

		$this->register_booking_assets();
	}

	/**
	 * Register admin handles.
	 *
	 * @return void
	 */
	public function register_admin_assets() {
		if ( ! empty( $this->assets['admin']['styles'] ) ) {
			foreach ( $this->assets['admin']['styles'] as $handle => $args ) {
				wp_register_style( $handle, $args['src'], $args['deps'] ?? array(), $args['ver'] ?? ZEVENTRA_VERSION );
			}
		}

		if ( ! empty( $this->assets['admin']['scripts'] ) ) {
			foreach ( $this->assets['admin']['scripts'] as $handle => $args ) {
				wp_register_script( $handle, $args['src'], $args['deps'] ?? array(), $args['ver'] ?? ZEVENTRA_VERSION, $args['in_footer'] ?? true );
			}
		}
	}

	/**
	 * Enqueue core frontend assets when context requires.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets() {

		$needs_calendar = $this->needs_calendar_assets();
		$needs_swiper   = $this->needs_swiper_assets();

		foreach ( $this->assets['frontend']['styles'] as $handle => $args ) {
			if ( 'swiper-css' === $handle ) {
				if ( ! $needs_swiper ) {
					continue;
				}
				if ( wp_style_is( 'zozo-swiper-el-styles', 'enqueued' ) || wp_style_is( 'swiper-css', 'enqueued' ) ) {
					continue;
				}
				if ( wp_style_is( 'zozo-swiper-el-styles', 'registered' ) ) {
					wp_enqueue_style( 'zozo-swiper-el-styles' );
					continue;
				}
			}
			if ( 'flatpickr-css' === $handle ) {
				continue;
			}
			if (
				'fullcalendar-skeleton' === $handle
				|| 'zeventra-fullcalendar-custom' === $handle
				|| $this->is_fullcalendar_theme_handle( $handle )
			) {
				// Calendar CSS enqueued via enqueue_fullcalendar_theme_assets().
				continue;
			}
			if ( ! wp_style_is( $handle, 'enqueued' ) ) {
				wp_enqueue_style( $handle );
			}
		}

		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-frontend' );
		}

		if ( $needs_calendar ) {
			$this->enqueue_fullcalendar_theme_assets();
		}

		foreach ( $this->assets['frontend']['scripts'] as $handle => $args ) {
			if ( 'fullcalendar' === $handle || $this->is_fullcalendar_theme_handle( $handle ) ) {
				// Calendar JS enqueued via enqueue_fullcalendar_theme_assets().
				continue;
			}
			if ( 'swiper-js' === $handle ) {
				if ( ! $needs_swiper ) {
					continue;
				}
				if ( wp_script_is( 'zozo-swiper-el', 'enqueued' ) || wp_script_is( 'swiper-js', 'enqueued' ) ) {
					continue;
				}
				if ( wp_script_is( 'zozo-swiper-el', 'registered' ) ) {
					wp_enqueue_script( 'zozo-swiper-el' );
					continue;
				}
			}
			if ( 'flatpickr-js' === $handle ) {
				continue;
			}
			if ( ! wp_script_is( $handle, 'enqueued' ) ) {
				wp_enqueue_script( $handle );
			}
		}

		$this->localize_frontend_script();
	}

	/**
	 * Localize zozo-ec-frontend once enqueued.
	 *
	 * @return void
	 */
	private function localize_frontend_script() {
		if ( ! wp_script_is( 'zozo-ec-frontend', 'enqueued' ) && ! wp_script_is( 'zozo-ec-frontend', 'registered' ) ) {
			return;
		}

		static $localized = false;
		if ( $localized ) {
			return;
		}
		$localized = true;

		wp_localize_script(
			'zozo-ec-frontend',
			'zozoEC',
			array(
				'ajax_url'          => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( 'zozo_frontend_event' ),
				'is_logged_in'      => is_user_logged_in() ? 1 : 0,
				'can_create_event'  => ( function_exists( 'zozo_eb_current_user_can_create_events' ) && zozo_eb_current_user_can_create_events() ) ? 1 : 0,
				'login_nonce'       => wp_create_nonce( 'zozo_login_action' ),
				'login_action'      => 'zozo_calendar_frontend_login',
				'permission_denied' => __( 'You do not have permission to submit events.', 'zeventra' ),
				'login_required'    => __( 'Please log in to create an event.', 'zeventra' ),
				'login_required_booking' => __( 'Log in to continue booking this event.', 'zeventra' ),
				'time_format'       => function_exists( 'zozo_eb_get_fullcalendar_time_format' ) ? zozo_eb_get_fullcalendar_time_format() : array(
					'hour'   => '2-digit',
					'minute' => '2-digit',
					'hour12' => false,
				),
				'time_format_mode'  => function_exists( 'zozo_eb_get_time_format_setting' ) ? zozo_eb_get_time_format_setting() : '24',
				'wp_timezone'       => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'local',
			)
		);

		$zozo_opts = get_option( 'zozo_eventcalendar', array() );
		if ( ! is_array( $zozo_opts ) ) {
			$zozo_opts = array();
		}

		// Current settings from zozo_eventcalendar.
		// Default true when key absent — matches zozo-event-styles.php and load-more AJAX.
		$zozo_eb_lazy_load = array_key_exists( 'lazy_load', $zozo_opts )
			? ! empty( $zozo_opts['lazy_load'] )
			: true;

		wp_localize_script(
			'zozo-ec-frontend',
			'zozoMasonryData',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'zozo_event_load_more' ),
				'lazyLoad' => $zozo_eb_lazy_load,
				'loadMore' => ! empty( $zozo_opts['load_more'] ),
			)
		);
	}

	/**
	 * Enqueue booking CSS/JS on wp_enqueue_scripts when needed.
	 *
	 * @return void
	 */
	public function enqueue_booking_assets() {
		if ( ! $this->needs_booking_assets() ) {
			return;
		}

		$this->register_booking_assets();

		if ( ! wp_style_is( 'zozo-ec-base-styles', 'enqueued' ) ) {
			wp_enqueue_style(
				'zozo-ec-base-styles',
				ZEVENTRA_PLUGIN_URL . 'assets/css/styles.css',
				array(),
				ZEVENTRA_VERSION
			);
		}

		if ( ! wp_script_is( 'zozo-coupon', 'enqueued' ) ) {
			wp_enqueue_script( 'zozo-coupon' );
		}

		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
		}
	}

	/**
	 * Brand color CSS variables.
	 *
	 * @return void
	 */
	public function enqueue_brand_color_styles() {
		if ( ! class_exists( '\Zeventra\Helper' ) ) {
			return;
		}

		$handles = array(
			'zozo-ec-frontend',
			'zozo-ec-base-styles',
			'zozo-event-styles',
		);

		foreach ( $handles as $handle ) {
			Helper::enqueue_brand_styles( $handle );
		}
	}

	/**
	 * Global base styles/scripts (login button popup support).
	 *
	 * @return void
	 */
	public function enqueue_global_signin_assets() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style( 'zozo-ec-base-styles', ZEVENTRA_PLUGIN_URL . 'assets/css/styles.css', array(), ZEVENTRA_VERSION );
		if ( class_exists( '\Zeventra\Helper' ) ) {
			Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
		}
		wp_enqueue_script( 'zozo-ec-base-scripts', ZEVENTRA_PLUGIN_URL . 'assets/js/scripts.js', array( 'jquery' ), ZEVENTRA_VERSION, true );

		if ( ! $this->should_load_frontend_assets() ) {
			return;
		}

		if ( ! wp_style_is( 'zozo-ec-fontawesome', 'enqueued' ) && ! wp_style_is( 'zozo-font-awesome-el', 'enqueued' ) ) {
			wp_enqueue_style( 'zozo-ec-fontawesome', ZEVENTRA_PLUGIN_URL . 'libraries/fontawesome/css/all.min.css', array(), '7.0.1' );
		}
	}

	/**
	 * Bootstrap CSS when plugin frontend context is active.
	 *
	 * @return void
	 */
	public function zozo_eb_assets_enqueue() {
		if ( is_admin() ) {
			return;
		}

		$bootstrap_src = ZEVENTRA_PLUGIN_URL . 'assets/css/bootstrap.min.css';
		$bootstrap_ver = '5.3.6';

		if ( ! wp_style_is( 'bootstrap', 'registered' ) ) {
			wp_register_style( 'bootstrap', $bootstrap_src, array(), $bootstrap_ver, 'all' );
		}

		if ( ! wp_style_is( 'zozo-bootstrap', 'registered' ) ) {
			wp_register_style( 'zozo-bootstrap', $bootstrap_src, array(), $bootstrap_ver, 'all' );
		}

		wp_enqueue_style( 'bootstrap' );
		wp_enqueue_style( 'zozo-bootstrap' );
	}

	/**
	 * Admin enqueue by screen.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook = '' ) {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			if (
				isset( $screen->post_type ) &&
				in_array(
					$screen->post_type,
					array(
						'zozo_event',
						'zozo_schedule',
						'zozo_booking',
						'zozo_attendee',
						'zozo_coupon',
					),
					true
				)
			) {
				$this->enqueue_admin_base( false, $screen->post_type );
				return;
			}
		}

		if (
			isset( $screen->taxonomy ) &&
			in_array(
				$screen->taxonomy,
				array(
					'zozo_organizer',
					'zozo_location',
					'zozo_event_category',
					'zozo_event_tag',
					'zozo_event_label',
					'zozo_speaker',
				),
				true
			)
		) {
			$this->enqueue_admin_base( false, $screen->post_type );
			return;
		}

		$plugin_pages = array(
			'zeventra_page_zeventra-settings',
			'zeventra_page_zozo-event-available-shortcodes',
			'zozo_booking_page_zozo-booking-dashboard',
			'zozo_booking_page_zozo-booking-export',
		);

		if ( in_array( $hook, $plugin_pages, true ) ) {
			$this->enqueue_admin_base( true, $screen->post_type );
		}
	}

	/**
	 * Shared admin base assets.
	 *
	 * @param bool $include_all Unused; preserved for signature compatibility.
	 * @return void
	 */
	private function enqueue_admin_base( $include_all = false, $post_type = '' ) {
		unset( $include_all );

		foreach ( $this->assets['admin']['styles'] as $handle => $args ) {
			if ( ! wp_style_is( $handle, 'enqueued' ) ) {
				wp_enqueue_style( $handle );
			}
		}

		foreach ( $this->assets['admin']['scripts'] as $handle => $args ) {
			if ( ! wp_script_is( $handle, 'enqueued' ) ) {
				wp_enqueue_script( $handle );
			}
		}

		if ( 'zozo_schedule' === $post_type ) {

			$speakers = get_terms(
				array(
					'taxonomy'   => 'zozo_speaker',
					'hide_empty' => false,
				)
			);

			$speaker_options = '';

			if ( ! empty( $speakers ) && ! is_wp_error( $speakers ) ) {
				foreach ( $speakers as $speaker ) {
					$speaker_options .= sprintf(
						'<option value="%d">%s</option>',
						absint( $speaker->term_id ),
						esc_html( $speaker->name )
					);
				}
			}

			wp_localize_script(
				'zozo-ec-admin',
				'zozoSchedule',
				array(
					'speakerOptions' => $speaker_options,
				)
			);
		}

		wp_localize_script(
			'zozo-ec-admin',
			'zozo_booking_admin',
			array(
				'nonce' => wp_create_nonce( 'zozo_booking_admin' ),
			)
		);

		if ( ! wp_style_is( 'wp-color-picker', 'enqueued' ) ) {
			wp_enqueue_style( 'wp-color-picker' );
		}

		if ( ! wp_script_is( 'wp-color-picker', 'enqueued' ) ) {
			wp_enqueue_script( 'wp-color-picker' );
		}

		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Font Awesome when frontend context is active.
	 *
	 * @return void
	 */
	public function general_enqueue_fontawesome() {
		$fa = $this->assets['fontawesome'];

		if ( ! wp_style_is( $fa['handle'], 'enqueued' ) ) {
			wp_enqueue_style( $fa['handle'], $fa['src'], array(), $fa['ver'] );
		}
	}

	/**
	 * Force-enqueue filter libraries in the Elementor preview iframe only.
	 *
	 * @return bool
	 */
	private function should_force_enqueue_filter_assets() {
		if ( class_exists( '\Elementor\Plugin' ) ) {
			$elementor = \Elementor\Plugin::$instance;
			if ( isset( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode() ) {
				return true;
			}
		}

		return (bool) apply_filters( 'zozo_eb_force_load_filter_assets', false );
	}

	/**
	 * Register Elementor filter/masonry/swiper library handles.
	 *
	 * @return void
	 */
	public function zozo_enqueue_filter_assets() {
		wp_register_style(
			'magnific-popup',
			ZEVENTRA_PLUGIN_URL . 'libraries/magnify-popup/magnific-popup.css',
			array(),
			'1.1.0'
		);

		wp_register_style(
			'zozo-font-awesome-el',
			ZEVENTRA_PLUGIN_URL . 'libraries/fontawesome/css/all.min.css',
			array(),
			ZEVENTRA_VERSION
		);

		wp_register_style(
			'zozo-event-filter',
			ZEVENTRA_PLUGIN_URL . 'assets/css/zozo-event-filter.css',
			array( 'magnific-popup', 'zozo-font-awesome-el' ),
			ZEVENTRA_VERSION
		);

		wp_register_script(
			'zozo-imagesloaded',
			ZEVENTRA_PLUGIN_URL . 'libraries/masonry/imagesloaded.js',
			array( 'jquery' ),
			'5.0.0',
			true
		);

		wp_register_script(
			'zozo-isotope',
			ZEVENTRA_PLUGIN_URL . 'libraries/masonry/isotope.pkgd.min.js',
			array( 'jquery', 'zozo-imagesloaded' ),
			'3.0.6',
			true
		);

		wp_register_script(
			'zozo-mini-masonry',
			ZEVENTRA_PLUGIN_URL . 'libraries/masonry/macy.min.js',
			array(),
			'2.5.1',
			true
		);

		if ( ! wp_script_is( 'zozo-swiper-el', 'registered' ) ) {
			wp_register_script(
				'zozo-swiper-el',
				ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.js',
				array(),
				'14.2.0',
				true
			);
		}

		if ( ! wp_style_is( 'zozo-swiper-el-styles', 'registered' ) ) {
			wp_register_style(
				'zozo-swiper-el-styles',
				ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.css',
				array(),
				'14.2.0'
			);
		}

		wp_register_script(
			'magnific-popup',
			ZEVENTRA_PLUGIN_URL . 'libraries/magnify-popup/jquery.magnific.popup.min.js',
			array( 'jquery' ),
			'1.2.0',
			true
		);

		wp_register_script(
			'zozo-event-filter',
			ZEVENTRA_PLUGIN_URL . 'assets/js/zozo-event-filter.js',
			array( 'jquery', 'zozo-isotope', 'magnific-popup', 'zozo-swiper-el' ),
			ZEVENTRA_VERSION,
			true
		);

		wp_localize_script(
			'zozo-event-filter',
			'zozoEventFilter',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'zozo_elementor_filter_events' ),
			)
		);

		wp_register_script(
			'infinite-scroll',
			ZEVENTRA_PLUGIN_URL . 'libraries/infinite-scroll/infinite-scroll.pkgd.min.js',
			array( 'jquery' ),
			'4.0.0',
			true
		);

		wp_register_script(
			'zozo-event-loadmore',
			ZEVENTRA_PLUGIN_URL . 'assets/js/loadmore.js',
			array( 'jquery', 'zozo-isotope', 'zozo-mini-masonry', 'zozo-imagesloaded' ),
			ZEVENTRA_VERSION,
			true
		);

		wp_localize_script(
			'zozo-event-loadmore',
			'zozoEvent',
			array(
				'ajaxurl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'zozo_event_nonce' ),
				'settings' => array(
					'ec_post_per_page' => 6,
				),
			)
		);

		if ( ! $this->should_force_enqueue_filter_assets() ) {
			return;
		}

		if ( ! wp_style_is( 'zozo-ec-fontawesome', 'enqueued' ) && ! wp_style_is( 'zozo-font-awesome-el', 'enqueued' ) ) {
			wp_enqueue_style( 'zozo-font-awesome-el' );
		}

		wp_enqueue_style( 'zozo-event-filter' );
		wp_enqueue_style( 'zozo-swiper-el-styles' );
		wp_enqueue_script( 'zozo-isotope' );
		wp_enqueue_script( 'zozo-swiper-el' );
		wp_enqueue_script( 'zozo-event-filter' );
		wp_enqueue_style( 'magnific-popup' );
		wp_enqueue_script( 'infinite-scroll' );
		wp_enqueue_script( 'zozo-event-loadmore' );
	}

	/**
	 * Ensure Magnific Popup CSS prints when its JS is used.
	 *
	 * @return void
	 */
	public function zozo_eb_ensure_magnific_popup_styles() {
		if ( ! wp_script_is( 'magnific-popup', 'enqueued' ) && ! wp_script_is( 'magnific-popup', 'done' ) ) {
			return;
		}

		if ( ! wp_style_is( 'magnific-popup', 'registered' ) ) {
			wp_register_style(
				'magnific-popup',
				ZEVENTRA_PLUGIN_URL . 'libraries/magnify-popup/magnific-popup.css',
				array(),
				'1.1.0'
			);
		}

		if ( ! wp_style_is( 'magnific-popup', 'enqueued' ) && ! wp_style_is( 'magnific-popup', 'done' ) ) {
			wp_enqueue_style( 'magnific-popup' );
			wp_print_styles( 'magnific-popup' );
		}
	}

}

Assets::get_instance();
