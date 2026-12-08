<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings, including scoped typography controls.
 */
class CBAH_Settings {

	const OPTION_KEY = 'cbah_settings';

	/**
	 * Google Fonts available in the administrator font selectors.
	 *
	 * The selected family is requested directly from Google Fonts and then
	 * applied through the plugin's scoped typography variables on both the
	 * frontend and the plugin administration screens.
	 *
	 * @return array<string> Font family names.
	 */
	public static function get_font_choices() {
		return array(
			'Josefin Sans',
			'Poppins',
			'Inter',
			'Roboto',
			'Open Sans',
			'Lato',
			'Montserrat',
			'Nunito',
			'Nunito Sans',
			'DM Sans',
			'Manrope',
			'Source Sans 3',
			'Source Serif 4',
			'Work Sans',
			'Plus Jakarta Sans',
			'Outfit',
			'Figtree',
			'Sora',
			'Space Grotesk',
			'Space Mono',
			'Raleway',
			'Noto Sans',
			'Noto Serif',
			'Oswald',
			'Merriweather',
			'Merriweather Sans',
			'Playfair Display',
			'Libre Caslon Text',
			'Libre Baskerville',
			'Libre Franklin',
			'Cormorant Garamond',
			'Crimson Text',
			'Lora',
			'Bitter',
			'Roboto Slab',
			'IBM Plex Sans',
			'IBM Plex Serif',
			'Archivo',
			'Barlow',
			'Barlow Condensed',
			'Cabin',
			'Catamaran',
			'Quicksand',
			'Mulish',
			'Karla',
			'Titillium Web',
			'Jost',
			'Josefin Slab',
			'League Spartan',
			'Bebas Neue',
			'Anton',
			'Ubuntu',
			'Rubik',
			'PT Sans',
			'PT Serif',
			'DM Serif Display',
			'Source Code Pro',
			'Inconsolata',
		);
	}

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'add_admin_body_class' ) );
	}

	public static function get_settings() {
		$defaults = array(
			'body_font'    => 'Josefin Sans',
			'heading_font' => 'Poppins',
			'ticker_speed' => 60,
			'admin_tradingview_ticker' => true,
			'public_tradingview'       => true,
            'primary_color' => '#1e293b',
            'accent_color' => '#3b82f6',
            'button_radius' => 0,
			'body_font_admin'    => false,
			'heading_font_admin' => false,
			'list_page_sizes' => array( 'reports' => 15, 'sector' => 15, 'macro' => 15, 'fixed' => 20, 'corporate' => 20, 'dividend' => 20, 'pricelists' => 30, 'summaries' => 30 ),
					);

		$saved = get_option( self::OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		// Correct the temporary 1.8.1 typography migration from the immediately
		// preceding build. Only an option carrying that build's marker is eligible;
		// an administrator's other explicitly selected heading font is preserved.
		if ( isset( $saved['typography_defaults_v181'] ) && ! isset( $saved['typography_defaults_v181_corrected'] ) ) {
			if ( isset( $saved['heading_font'] ) && 'Josefin Sans' === $saved['heading_font'] ) {
				$saved['heading_font'] = 'Poppins';
			}
			unset( $saved['typography_defaults_v181'] );
			$saved['typography_defaults_v181_corrected'] = 1;
			update_option( self::OPTION_KEY, $saved );
		}

		return wp_parse_args( $saved, $defaults );
	}

	public static function sanitize_font( $font ) {
		$font = sanitize_text_field( (string) $font );
		$font = preg_replace( '/[^A-Za-z0-9 ._-]/', '', $font );
		$font = trim( preg_replace( '/\s+/', ' ', $font ) );

		return $font ? $font : 'Josefin Sans';
	}

    /** Restrict palette values to valid CSS hex colours; never permit arbitrary CSS. */
    public static function sanitize_palette_color( $value, $fallback ) {
        $color = sanitize_hex_color( (string) $value );
        return $color ? $color : $fallback;
    }

    /** Clamp Research Hub button corners to a supported pixel radius. */
    public static function sanitize_button_radius( $value ) {
        return min( 24, max( 0, absint( $value ) ) );
    }

    /** Register identical color tokens on frontend and plugin-scoped admin screens. */
    private static function add_palette_variables( $handle, $selector ) {
        $settings = self::get_settings();
        $primary = self::sanitize_palette_color( isset( $settings['primary_color'] ) ? $settings['primary_color'] : '#1e293b', '#1e293b' );
        $accent = self::sanitize_palette_color( isset( $settings['accent_color'] ) ? $settings['accent_color'] : '#3b82f6', '#3b82f6' );
        $radius = self::sanitize_button_radius( isset( $settings['button_radius'] ) ? $settings['button_radius'] : 0 );
        wp_add_inline_style( $handle, $selector . '{--cbah-primary:' . $primary . ';--cbah-accent:' . $accent . ';--cbah-button-radius:' . $radius . 'px;}' );
    }

	private function get_settings_page_title() {
		$site_title = trim( (string) get_bloginfo( 'name' ) );
		return '' !== $site_title
			/* translators: %s: site name. */
			? sprintf( __( '%s Research Hub Settings', 'spindle-market-research' ), $site_title )
			: __( 'Market Research Hub Settings', 'spindle-market-research' );
	}

	public function register_settings_page() {
		add_submenu_page(
			'cbah-research-hub',
			$this->get_settings_page_title(),
			__( 'Settings', 'spindle-market-research' ),
			'manage_options',
			'cbah-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'cbah_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'body_font'    => 'Josefin Sans',
					'heading_font' => 'Poppins',
					'ticker_speed' => 60,
					'admin_tradingview_ticker' => true,
					'public_tradingview'       => true,
					'body_font_admin'    => false,
					'heading_font_admin' => false,
									),
			)
		);
	}

	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$defaults = self::get_settings()['list_page_sizes'];
		$sizes = array();
		foreach ( $defaults as $tab => $default_size ) {
			$sizes[ $tab ] = min( 100, max( 5, absint( isset( $input['list_page_sizes'][ $tab ] ) ? $input['list_page_sizes'][ $tab ] : $default_size ) ) );
		}
		// Preserve unrelated settings written by earlier versions or extensions.
		// Updating display preferences must never silently discard unknown options.
		$previous = get_option( self::OPTION_KEY, array() );
		$previous = is_array( $previous ) ? $previous : array();
		return array_merge( $previous, array(
			'list_page_sizes' => $sizes,
			'body_font'    => self::sanitize_font( isset( $input['body_font'] ) ? $input['body_font'] : 'Josefin Sans' ),
			'heading_font' => self::sanitize_font( isset( $input['heading_font'] ) ? $input['heading_font'] : 'Poppins' ),
			'ticker_speed' => min( 200, max( 10, absint( isset( $input['ticker_speed'] ) ? $input['ticker_speed'] : 60 ) ) ),
			// Submitted as a hidden 0 plus a checkbox 1, so an absent key (for example a
			// programmatic update of other settings) keeps the stored choice instead of
			// silently switching the ticker off.
			'admin_tradingview_ticker' => isset( $input['admin_tradingview_ticker'] ) ? '1' === (string) $input['admin_tradingview_ticker'] : ( isset( $previous['admin_tradingview_ticker'] ) ? (bool) $previous['admin_tradingview_ticker'] : true ),
			// Same hidden-0-plus-checkbox pattern as the admin ticker above.
			'public_tradingview' => isset( $input['public_tradingview'] ) ? '1' === (string) $input['public_tradingview'] : ( isset( $previous['public_tradingview'] ) ? (bool) $previous['public_tradingview'] : true ),
            'primary_color' => self::sanitize_palette_color( isset( $input['primary_color'] ) ? $input['primary_color'] : '#1e293b', '#1e293b' ),
            'accent_color' => self::sanitize_palette_color( isset( $input['accent_color'] ) ? $input['accent_color'] : '#3b82f6', '#3b82f6' ),
            'button_radius' => self::sanitize_button_radius( isset( $input['button_radius'] ) ? $input['button_radius'] : 0 ),
			'body_font_admin'    => ! empty( $input['body_font_admin'] ),
			'heading_font_admin' => ! empty( $input['heading_font_admin'] ),
		) );
	}

	public function enqueue_admin_assets( $hook_suffix ) {
		if ( ! $this->is_plugin_admin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'cbah-admin-typography',
			CBAH_PLUGIN_URL . 'admin/css/cbah-typography.css',
			array(),
			cbah_asset_version( 'admin/css/cbah-typography.css' )
		);

		$settings = self::get_settings();
		$admin_body_font    = ! empty( $settings['body_font_admin'] ) ? $settings['body_font'] : '';
		$admin_heading_font = ! empty( $settings['heading_font_admin'] ) ? $settings['heading_font'] : '';
		$this->enqueue_google_fonts( $admin_body_font, $admin_heading_font, 'cbah-admin-google-fonts' );
		$this->add_typography_variables( 'cbah-admin-typography', $admin_body_font, $admin_heading_font );
        self::add_palette_variables( 'cbah-admin-typography', 'body.cbah-plugin-admin-screen' );
	}

	public function add_admin_body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return $classes;
		}

		if ( false !== strpos( (string) $screen->id, 'cbah-settings' ) || false !== strpos( (string) $screen->id, 'cbah-research-hub' ) || false !== strpos( (string) $screen->id, 'cbah-shortcodes' ) || false !== strpos( (string) $screen->id, 'cbah-fi-migration' ) || in_array( $screen->post_type, array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' ), true ) ) {
			$classes .= ' cbah-plugin-admin-screen';

			$settings = self::get_settings();
			if ( ! empty( $settings['body_font_admin'] ) ) {
				$classes .= ' cbah-admin-use-body-font';
			}
			if ( ! empty( $settings['heading_font_admin'] ) ) {
				$classes .= ' cbah-admin-use-heading-font';
			}
		}

		return $classes;
	}

	private function is_plugin_admin_screen( $hook_suffix ) {
		if ( false !== strpos( (string) $hook_suffix, 'cbah-settings' ) || false !== strpos( (string) $hook_suffix, 'cbah-research-hub' ) || false !== strpos( (string) $hook_suffix, 'cbah-shortcodes' ) || false !== strpos( (string) $hook_suffix, 'cbah-fi-migration' ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		return in_array(
			$screen->post_type,
			array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' ),
			true
		);
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get_settings();
		$choices  = self::get_font_choices();

		// Preserve an existing saved family if it came from an older custom entry
		// and is not part of the curated dropdown list.
		foreach ( array( $settings['body_font'], $settings['heading_font'] ) as $saved_font ) {
			if ( $saved_font && ! in_array( $saved_font, $choices, true ) ) {
				$choices[] = $saved_font;
			}
		}
		require CBAH_PLUGIN_PATH . 'views/admin-settings.php';
	}

	public static function enqueue_frontend_fonts() {
		$settings = self::get_settings();
		self::enqueue_google_fonts_static( $settings['body_font'], $settings['heading_font'], 'cbah-google-fonts' );
	}

	public static function add_frontend_typography_variables( $style_handle ) {
		$settings = self::get_settings();
		self::add_typography_variables_static( $style_handle, $settings['body_font'], $settings['heading_font'] );
        self::add_palette_variables( $style_handle, '.cbah-app-wrapper' );
	}

	private function enqueue_google_fonts( $body_font, $heading_font, $handle ) {
		self::enqueue_google_fonts_static( $body_font, $heading_font, $handle );
	}

	/**
	 * Families that ship with the plugin and are served from the site itself.
	 *
	 * @return string[]
	 */
	public static function get_bundled_fonts() {
		return array( 'Josefin Sans', 'Poppins' );
	}

	/**
	 * Loads the selected fonts. Bundled families come from the plugin's own files;
	 * Google Fonts is contacted only when an administrator selects a family that
	 * is not bundled (disclosed in readme.txt under "External services").
	 */
	private static function enqueue_google_fonts_static( $body_font, $heading_font, $handle ) {
		$families = array();
		foreach ( array( $body_font, $heading_font ) as $font ) {
			if ( '' !== trim( (string) $font ) ) {
				$families[] = self::sanitize_font( $font );
			}
		}
		$families = array_unique( array_filter( $families ) );

		$bundled_lookup = array_map( 'strtolower', self::get_bundled_fonts() );
		$needs_local    = false;
		$query          = array();

		foreach ( $families as $family ) {
			if ( in_array( strtolower( $family ), $bundled_lookup, true ) ) {
				$needs_local = true;
				continue;
			}
			$query[] = 'family=' . rawurlencode( $family ) . ':wght@400;500;600;700';
		}

		if ( $needs_local ) {
			wp_enqueue_style(
				'cbah-bundled-fonts',
				CBAH_PLUGIN_URL . 'public/css/cbah-bundled-fonts.css',
				array(),
				cbah_asset_version( 'public/css/cbah-bundled-fonts.css' )
			);
		}

		if ( empty( $query ) ) {
			return;
		}

		wp_enqueue_style(
			$handle,
			'https://fonts.googleapis.com/css2?' . implode( '&', $query ) . '&display=swap',
			array(),
			CBAH_VERSION
		);
	}

	private function add_typography_variables( $style_handle, $body_font, $heading_font ) {
		$rules = array();
		if ( '' !== trim( (string) $body_font ) ) {
			$rules[] = '--cbah-admin-body-font:' . wp_json_encode( self::sanitize_font( $body_font ) ) . ',sans-serif';
		}
		if ( '' !== trim( (string) $heading_font ) ) {
			$rules[] = '--cbah-admin-heading-font:' . wp_json_encode( self::sanitize_font( $heading_font ) ) . ',sans-serif';
		}
		if ( empty( $rules ) ) {
			return;
		}

		wp_add_inline_style(
			$style_handle,
			':root{' . implode( ';', $rules ) . ';}'
		);
	}

	private static function add_typography_variables_static( $style_handle, $body_font, $heading_font ) {
		$body_font    = '' !== (string) $body_font ? self::sanitize_font( $body_font ) : '';
		$heading_font = '' !== (string) $heading_font ? self::sanitize_font( $heading_font ) : '';

		$rules = array();
		if ( '' !== $body_font ) {
			$rules[] = '--cbah-body-font:' . wp_json_encode( $body_font ) . ',sans-serif';
		}
		if ( '' !== $heading_font ) {
			$rules[] = '--cbah-heading-font:' . wp_json_encode( $heading_font ) . ',sans-serif';
		}
		if ( empty( $rules ) ) {
			return;
		}

		wp_add_inline_style(
			$style_handle,
			':root{' . implode( ';', $rules ) . ';}'
		);
	}
}
