<?php
/**
 * Handles the creation of the admin settings page.
 *
 * @since      2.0.0
 * @package    ArikASC
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings page class.
 */
class ArikASC_Settings_Page {

	/**
	 * The plugin options array.
	 *
	 * @since    2.0.0
	 * @access   private
	 * @var      array    $options    The plugin options.
	 */
	private $options;

	/**
	 * The capability required to manage the plugin settings.
	 *
	 * @since    2.0.2
	 * @access   private
	 * @var      string
	 */
	private $capability = 'manage_options';

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    2.0.0
	 * @param    array $options Optional. The plugin options.
	 */
	public function __construct( $options = null ) {
		if ( is_array( $options ) ) {
			$this->options = $options;
		} else {
			$stored        = get_option( ARIKASC_OPTION_NAME, [] );
			$this->options = is_array( $stored ) ? $stored : [];
		}

		/**
		 * Filters the capability required to manage the plugin settings.
		 *
		 * @since 2.0.2
		 * @param string $capability The required capability.
		 */
		$this->capability = apply_filters( 'arikasc_settings_capability', $this->capability );

		add_action( 'admin_menu', [ $this, 'arikasc_add_admin_menu' ] );
		add_action( 'admin_init', [ $this, 'arikasc_settings_init' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'arikasc_enqueue_admin_scripts' ] );
		add_filter( 'plugin_action_links_' . ARIKASC_PLUGIN_BASENAME, [ $this, 'arikasc_add_settings_link' ] );
	}

	/**
	 * ===================================================================
	 * HOOKS & INITIALIZATION
	 * ===================================================================
	 */

	/**
	 * Returns the registered settings tabs.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @return    array
	 */
	private function arikasc_get_tabs() {
		return [
			'login_screen' => [
				'label' => __( 'Login Screen', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-lock',
			],
			'admin_bar'    => [
				'label' => __( 'Admin Bar', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-admin-tools',
			],
			'dashboard'    => [
				'label' => __( 'Dashboard', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-dashboard',
			],
			'general'      => [
				'label' => __( 'General', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-admin-settings',
			],
			'maintenance'  => [
				'label' => __( 'Maintenance', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-hammer',
			],
			'about'        => [
				'label' => __( 'About Us', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-info',
			],
			'help_support' => [
				'label' => __( 'Help & Support', 'arik-admin-screen-customizer' ),
				'icon'  => 'dashicons-editor-help',
			],
		];
	}

	/**
	 * Adds the settings page to the Appearance menu.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_add_admin_menu() {
		add_theme_page(
			esc_html__( 'Arik Admin Screen Customizer Settings', 'arik-admin-screen-customizer' ),
			esc_html__( 'Arik Admin Customizer', 'arik-admin-screen-customizer' ),
			$this->capability,
			ARIKASC_PREFIX . '-settings',
			[ $this, 'arikasc_render_settings_page' ]
		);
	}

	/**
	 * Registers the plugin settings.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_settings_init() {
		register_setting(
			ARIKASC_PREFIX . '_options_group',
			ARIKASC_OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'arikasc_sanitize_options' ],
				'default'           => [],
			]
		);
	}

	/**
	 * Enqueues scripts and styles for the settings page.
	 *
	 * @since    2.0.0
	 * @param    string $hook The current admin page hook.
	 */
	public function arikasc_enqueue_admin_scripts( $hook ) {
		if ( 'appearance_page_' . ARIKASC_PREFIX . '-settings' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( ARIKASC_PREFIX . '-admin-style', ARIKASC_PLUGIN_URL . 'admin/css/arikasc-admin.css', [ 'wp-color-picker' ], ARIKASC_VERSION );

		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_script( ARIKASC_PREFIX . '-admin-script', ARIKASC_PLUGIN_URL . 'admin/js/arikasc-admin.js', [ 'jquery', 'wp-color-picker' ], ARIKASC_VERSION, true );

		wp_localize_script(
			ARIKASC_PREFIX . '-admin-script',
			'arikascAdmin',
			[
				'frameTitle'  => esc_html__( 'Select or Upload an Image', 'arik-admin-screen-customizer' ),
				'frameButton' => esc_html__( 'Use this image', 'arik-admin-screen-customizer' ),
			]
		);
	}

	/**
	 * Adds a "Settings" link to the plugin on the plugins page.
	 *
	 * @since     2.0.0
	 * @param     array $links An array of plugin action links.
	 * @return    array        The modified array of links.
	 */
	public function arikasc_add_settings_link( $links ) {
		if ( ! is_array( $links ) ) {
			$links = [];
		}

		$settings_link = '<a href="' . esc_url( admin_url( 'themes.php?page=' . ARIKASC_PREFIX . '-settings' ) ) . '">' . esc_html__( 'Settings', 'arik-admin-screen-customizer' ) . '</a>';
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Sanitizes the option values before saving.
	 *
	 * Each tab submits only its own fields, so the values that are not part
	 * of the current request are merged back in from the stored options.
	 * Every field is then validated against its registered type.
	 *
	 * @since     2.0.0
	 * @param     array $input The input options.
	 * @return    array        The sanitized options.
	 */
	public function arikasc_sanitize_options( $input ) {
		$sanitized_input = [];

		if ( ! is_array( $input ) ) {
			return is_array( get_option( ARIKASC_OPTION_NAME, [] ) ) ? get_option( ARIKASC_OPTION_NAME, [] ) : $sanitized_input;
		}

		$existing_options = get_option( ARIKASC_OPTION_NAME, [] );
		if ( ! is_array( $existing_options ) ) {
			$existing_options = [];
		}

		$input = array_merge( $existing_options, $input );

		foreach ( $input as $key => $value ) {
			$key = sanitize_key( $key );

			// No field of this plugin stores an array.
			if ( is_array( $value ) || is_object( $value ) ) {
				continue;
			}

			$field = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::get( $key ) : false;

			if ( false !== $field ) {
				$sanitized_input[ $key ] = $this->arikasc_sanitize_value( $value, $field );
				continue;
			}

			// Fallback for any legacy or third party key, so nothing is lost.
			$sanitized_input[ $key ] = $this->arikasc_sanitize_legacy_value( $key, $value );
		}

		return $sanitized_input;
	}

	/**
	 * Sanitizes a single value according to its field definition.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @param     mixed $value The raw value.
	 * @param     array $field The field definition.
	 * @return    mixed        The sanitized value.
	 */
	private function arikasc_sanitize_value( $value, $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		switch ( $type ) {
			case 'checkbox':
				return ( '1' === (string) $value || 1 === $value || true === $value ) ? 1 : 0;

			case 'attachment':
				return absint( $value );

			case 'int':
				$number = absint( $value );
				if ( isset( $field['min'] ) ) {
					$number = max( (int) $field['min'], $number );
				}
				if ( isset( $field['max'] ) ) {
					$number = min( (int) $field['max'], $number );
				}
				return $number;

			case 'color':
				$color = sanitize_hex_color( trim( (string) $value ) );
				return is_string( $color ) ? $color : '';

			case 'url':
				return esc_url_raw( trim( (string) $value ) );

			case 'html':
				return wp_kses_post( (string) $value );

			case 'choice':
				$choices = isset( $field['choices'] ) ? (array) $field['choices'] : [];
				$value   = (string) $value;
				if ( in_array( $value, $choices, true ) ) {
					return $value;
				}
				return isset( $field['default'] ) ? $field['default'] : '';

			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Sanitizes a value that has no registered field definition.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @param     string $key   The option key.
	 * @param     mixed  $value The raw value.
	 * @return    mixed         The sanitized value.
	 */
	private function arikasc_sanitize_legacy_value( $key, $value ) {
		if ( false !== strpos( $key, 'footer_text' ) || false !== strpos( $key, 'maintenance_message' ) ) {
			return wp_kses_post( (string) $value );
		}
		if ( false !== strpos( $key, '_id' ) ) {
			return absint( $value );
		}
		if ( false !== strpos( $key, '_color' ) ) {
			$color = sanitize_hex_color( trim( (string) $value ) );
			return is_string( $color ) ? $color : '';
		}
		if ( false !== strpos( $key, 'social_' ) || false !== strpos( $key, '_url' ) ) {
			return esc_url_raw( trim( (string) $value ) );
		}
		return sanitize_text_field( (string) $value );
	}


	/**
	 * ===================================================================
	 * SETTINGS PAGE RENDERING
	 * ===================================================================
	 */

	/**
	 * Renders the main settings page wrapper and tabs.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_render_settings_page() {
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'arik-admin-screen-customizer' ) );
		}

		$tabs           = $this->arikasc_get_tabs();
		$default_tab    = 'login_screen';
		$active_tab     = $default_tab;
		$static_tabs    = [ 'about', 'help_support' ];

		// Verify the nonce before using the tab GET parameter.
		if ( isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$requested = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'arikasc_tab_nonce' );

			if ( ! $nonce_ok ) {
				add_settings_error( 'arikasc-notices', 'arikasc-nonce-error', __( 'Security check failed. Please try again.', 'arik-admin-screen-customizer' ), 'error' );
			} elseif ( isset( $tabs[ $requested ] ) ) {
				$active_tab = $requested;
			}
		}

		$base_url = admin_url( 'themes.php?page=' . ARIKASC_PREFIX . '-settings' );
		?>
		<div class="wrap arikasc-wrap">
			<div class="arikasc-header">
				<h1><?php esc_html_e( 'Arik Admin Screen Customizer Settings', 'arik-admin-screen-customizer' ); ?></h1>
				<p class="arikasc-version">
					<?php esc_html_e( 'Version', 'arik-admin-screen-customizer' ); ?> <?php echo esc_html( ARIKASC_VERSION ); ?>
				</p>
			</div>

			<?php settings_errors(); ?>

			<div class="arikasc-content">
				<div class="arikasc-nav">
					<h2 class="nav-tab-wrapper">
						<?php
						foreach ( $tabs as $tab_slug => $tab_data ) {
							$url   = wp_nonce_url( add_query_arg( 'tab', $tab_slug, $base_url ), 'arikasc_tab_nonce' );
							$class = 'nav-tab ' . ( $active_tab === $tab_slug ? 'nav-tab-active' : '' );
							echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( trim( $class ) ) . '"><span class="dashicons ' . esc_attr( $tab_data['icon'] ) . '" aria-hidden="true"></span> ' . esc_html( $tab_data['label'] ) . '</a>';
						}
						?>
					</h2>
				</div>
				<div class="arikasc-tab-content">
					<form action="options.php" method="post">
						<?php
						settings_fields( ARIKASC_PREFIX . '_options_group' );

						switch ( $active_tab ) {
							case 'admin_bar':
								$this->arikasc_render_admin_bar_tab();
								break;
							case 'dashboard':
								$this->arikasc_render_dashboard_tab();
								break;
							case 'general':
								$this->arikasc_render_general_tab();
								break;
							case 'maintenance':
								$this->arikasc_render_maintenance_tab();
								break;
							case 'about':
								$this->arikasc_render_about_tab();
								break;
							case 'help_support':
								$this->arikasc_render_help_support_tab();
								break;
							case 'login_screen':
							default:
								$this->arikasc_render_login_screen_tab();
								break;
						}

						// Only show submit button if not on a static tab.
						if ( ! in_array( $active_tab, $static_tabs, true ) ) {
							submit_button();
						}
						?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}


	/**
	 * ===================================================================
	 * TAB CONTENT RENDERERS
	 * ===================================================================
	 */

	/**
	 * Renders the content for the Login Screen tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_login_screen_tab() {
		// Field options arrays.
		$positions      = ArikASC_Fields::position_labels();
		$bg_positions   = ArikASC_Fields::bg_position_labels();
		$bg_sizes       = ArikASC_Fields::bg_size_labels();
		$bg_repeats     = ArikASC_Fields::bg_repeat_labels();
		$bg_attachments = ArikASC_Fields::bg_attachment_labels();

		// Render cards.
		$this->arikasc_render_card(
			esc_html__( 'Login Page Logo', 'arik-admin-screen-customizer' ),
			esc_html__( 'Upload a custom logo and adjust its dimensions and position.', 'arik-admin-screen-customizer' ),
			function () use ( $positions ) {
				$this->arikasc_render_image_uploader( 'login_logo_image_id', esc_html__( 'Upload Logo', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_range_slider( 'login_logo_width', esc_html__( 'Logo Width', 'arik-admin-screen-customizer' ), 20, 320, 1, 'px' );
				$this->arikasc_render_range_slider( 'login_logo_height', esc_html__( 'Logo Height', 'arik-admin-screen-customizer' ), 20, 320, 1, 'px' );
				$this->arikasc_render_range_slider( 'login_logo_border_radius', esc_html__( 'Logo Border Radius', 'arik-admin-screen-customizer' ), 0, 100, 1, 'px' );
				$this->arikasc_render_select( 'login_logo_position', esc_html__( 'Logo Position', 'arik-admin-screen-customizer' ), $positions );
				$this->arikasc_render_text_input( 'login_logo_title', esc_html__( 'Logo Hover Title', 'arik-admin-screen-customizer' ), get_bloginfo( 'name', 'display' ) );
				$this->arikasc_render_text_input( 'login_logo_url', esc_html__( 'Logo Click URL', 'arik-admin-screen-customizer' ), home_url( '/' ), 'url' );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Login Page Background', 'arik-admin-screen-customizer' ),
			esc_html__( 'Customize the background for the entire login page.', 'arik-admin-screen-customizer' ),
			function () use ( $bg_positions, $bg_sizes, $bg_repeats, $bg_attachments ) {
				$this->arikasc_render_color_picker( 'login_bg_color', esc_html__( 'Background Color', 'arik-admin-screen-customizer' ), '#F0F0F1' );
				$this->arikasc_render_image_uploader( 'login_bg_image_id', esc_html__( 'Background Image', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_select( 'login_bg_position', esc_html__( 'Image Position', 'arik-admin-screen-customizer' ), $bg_positions );
				$this->arikasc_render_select( 'login_bg_size', esc_html__( 'Image Size', 'arik-admin-screen-customizer' ), $bg_sizes );
				$this->arikasc_render_select( 'login_bg_repeat', esc_html__( 'Image Repeat', 'arik-admin-screen-customizer' ), $bg_repeats );
				$this->arikasc_render_select( 'login_bg_attachment', esc_html__( 'Image Attachment', 'arik-admin-screen-customizer' ), $bg_attachments );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Login Form Style', 'arik-admin-screen-customizer' ),
			esc_html__( 'Customize the appearance of the login form itself.', 'arik-admin-screen-customizer' ),
			function () use ( $bg_positions, $bg_sizes, $bg_repeats ) {
				$google_fonts  = ArikASC_Fields::font_labels();
				$animations    = ArikASC_Fields::animation_labels();
				$border_styles = ArikASC_Fields::border_style_labels();

				$this->arikasc_render_select( 'login_form_font', esc_html__( 'Form Font', 'arik-admin-screen-customizer' ), $google_fonts, esc_html__( 'Google Fonts are loaded from fonts.googleapis.com. Leave on "Default" if your privacy policy does not allow external requests.', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_select( 'login_form_animation', esc_html__( 'Form Animation', 'arik-admin-screen-customizer' ), $animations );
				$this->arikasc_render_color_picker( 'login_form_bg_color', esc_html__( 'Form Background Color', 'arik-admin-screen-customizer' ), '#ffffff' );
				$this->arikasc_render_range_slider( 'login_form_border_width', esc_html__( 'Border Width', 'arik-admin-screen-customizer' ), 0, 10, 1, 'px' );
				$this->arikasc_render_select( 'login_form_border_style', esc_html__( 'Border Style', 'arik-admin-screen-customizer' ), $border_styles );
				$this->arikasc_render_color_picker( 'login_form_border_color', esc_html__( 'Border Color', 'arik-admin-screen-customizer' ), '#c3c4c7' );
				$this->arikasc_render_range_slider( 'login_form_border_radius', esc_html__( 'Border Radius', 'arik-admin-screen-customizer' ), 0, 50, 1, 'px' );

				echo '<tr><td colspan="2"><hr></td></tr>';
				$this->arikasc_render_image_uploader( 'login_form_bg_image_id', esc_html__( 'Form Background Image', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_select( 'login_form_bg_position', esc_html__( 'Image Position', 'arik-admin-screen-customizer' ), $bg_positions );
				$this->arikasc_render_select( 'login_form_bg_size', esc_html__( 'Image Size', 'arik-admin-screen-customizer' ), $bg_sizes );
				$this->arikasc_render_select( 'login_form_bg_repeat', esc_html__( 'Image Repeat', 'arik-admin-screen-customizer' ), $bg_repeats );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Login Page Text', 'arik-admin-screen-customizer' ),
			esc_html__( 'Replace the default login screen wording with your own.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_text_input( 'login_lost_password_text', esc_html__( '"Lost your password?" Text', 'arik-admin-screen-customizer' ), esc_html__( 'Lost your password?', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_text_input( 'login_back_to_text', esc_html__( '"Back to site" Link Text', 'arik-admin-screen-customizer' ), esc_html__( 'Back to home', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_text_input(
					'login_error_message',
					esc_html__( 'Custom Error Message', 'arik-admin-screen-customizer' ),
					esc_html__( 'The username or password you entered is incorrect.', 'arik-admin-screen-customizer' ),
					'text',
					esc_html__( 'Replaces every login error with this single message, which also hides whether a username exists.', 'arik-admin-screen-customizer' )
				);
				$this->arikasc_render_wp_editor( 'login_footer_text', esc_html__( 'Login Page Footer Text', 'arik-admin-screen-customizer' ) );
			}
		);
	}

	/**
	 * Renders the content for the Admin Bar tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_admin_bar_tab() {
		$this->arikasc_render_card(
			esc_html__( 'Clean Up Admin Bar', 'arik-admin-screen-customizer' ),
			esc_html__( 'Remove various elements from the admin bar.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_checkbox( 'remove_wp_logo', esc_html__( 'Remove WordPress logo/menu', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'remove_site_name', esc_html__( 'Remove home icon and site name', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'remove_customize_menu', esc_html__( 'Remove customize menu', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'remove_updates', esc_html__( 'Remove updates counter/link', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'remove_comments', esc_html__( 'Remove comments counter/link', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'remove_howdy', esc_html__( "Remove 'Howdy'", 'arik-admin-screen-customizer' ) );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Hide Admin Bar', 'arik-admin-screen-customizer' ),
			esc_html__( 'Hide admin bar on the frontend for specific user roles.', 'arik-admin-screen-customizer' ),
			function () {
				foreach ( ArikASC_Fields::roles() as $role ) {
					$role_object = get_role( $role );
					$label       = $role_object && isset( wp_roles()->role_names[ $role ] ) ? translate_user_role( wp_roles()->role_names[ $role ] ) : ucfirst( $role );
					$this->arikasc_render_checkbox( 'hide_admin_bar_' . $role, $label );
				}
			}
		);
	}

	/**
	 * Renders the content for the Dashboard tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_dashboard_tab() {
		$this->arikasc_render_card(
			esc_html__( 'Disable Dashboard Widgets', 'arik-admin-screen-customizer' ),
			esc_html__( "Disabled widgets won't load any assets nor show up under Screen Options.", 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_checkbox( 'disable_widget_welcome', esc_html__( 'Welcome to WordPress', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_activity', esc_html__( 'Activity (dashboard_activity)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_glance', esc_html__( 'At a Glance (dashboard_right_now)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_draft', esc_html__( 'Quick Draft (dashboard_quick_press)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_health', esc_html__( 'Site Health Status (dashboard_site_health)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_wc_setup', esc_html__( 'WooCommerce Setup (wc_admin_dashboard_setup)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_widget_news', esc_html__( 'WordPress Events and News (dashboard_primary)', 'arik-admin-screen-customizer' ) );
			}
		);
	}

	/**
	 * Renders the content for the General tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_general_tab() {
		$this->arikasc_render_card(
			esc_html__( 'Custom Admin Footer Text', 'arik-admin-screen-customizer' ),
			esc_html__( 'Customize the text on the footer of wp-admin pages.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_wp_editor( 'footer_text_left', esc_html__( 'Left Side Footer Text', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_wp_editor( 'footer_text_right', esc_html__( 'Right Side Footer Text (Version Info)', 'arik-admin-screen-customizer' ) );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Global Disable Features', 'arik-admin-screen-customizer' ),
			esc_html__( 'Globally turn off major WordPress features.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_checkbox( 'disable_gutenberg', esc_html__( 'Disable Gutenberg Editor', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_comments', esc_html__( 'Disable Comments Globally', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_rest_api', esc_html__( 'Disable REST API (for non-logged-in users)', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox( 'disable_feeds', esc_html__( 'Disable All Feeds', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_checkbox(
					'disable_all_updates',
					esc_html__( 'Disable All Updates (Core, Plugins, Themes)', 'arik-admin-screen-customizer' ),
					esc_html__( 'Hides every update notice and stops automatic updates. Remember to update the site manually, security releases are hidden too.', 'arik-admin-screen-customizer' )
				);
				$this->arikasc_render_checkbox( 'disable_author_archives', esc_html__( 'Disable Author Archives', 'arik-admin-screen-customizer' ) );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Data', 'arik-admin-screen-customizer' ),
			esc_html__( 'Control what happens to your settings when the plugin is removed.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_checkbox(
					'delete_data_on_uninstall',
					esc_html__( 'Delete all settings on uninstall', 'arik-admin-screen-customizer' ),
					esc_html__( 'When enabled, deleting the plugin also removes its saved settings. Deactivating never deletes anything.', 'arik-admin-screen-customizer' )
				);
			}
		);
	}

	/**
	 * Renders the content for the Maintenance tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_maintenance_tab() {
		$positions    = ArikASC_Fields::position_labels();
		$bg_positions = ArikASC_Fields::bg_position_labels();
		$bg_sizes     = ArikASC_Fields::bg_size_labels();
		$bg_repeats   = ArikASC_Fields::bg_repeat_labels();

		$this->arikasc_render_card(
			esc_html__( 'Maintenance Mode', 'arik-admin-screen-customizer' ),
			esc_html__( 'Enable maintenance mode and customize the page visitors will see.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_checkbox(
					'maintenance_mode_enabled',
					esc_html__( 'Enable Maintenance Mode', 'arik-admin-screen-customizer' ),
					esc_html__( 'Visitors see the maintenance page and the site returns a 503 status. Administrators keep full access.', 'arik-admin-screen-customizer' )
				);
				$this->arikasc_render_checkbox( 'maintenance_allow_logged_in', esc_html__( 'Let all logged-in users see the site', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_text_input( 'maintenance_heading', esc_html__( 'Heading Text', 'arik-admin-screen-customizer' ), esc_html__( 'Site Under Maintenance', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_wp_editor( 'maintenance_message', esc_html__( 'Main Content', 'arik-admin-screen-customizer' ) );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Maintenance Page Design', 'arik-admin-screen-customizer' ),
			esc_html__( 'Customize the appearance of the maintenance page.', 'arik-admin-screen-customizer' ),
			function () use ( $positions, $bg_positions, $bg_sizes, $bg_repeats ) {
				$this->arikasc_render_image_uploader( 'maintenance_logo_id', esc_html__( 'Upload Logo', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_select( 'maintenance_logo_position', esc_html__( 'Logo Position', 'arik-admin-screen-customizer' ), $positions );
				echo '<tr><td colspan="2"><hr></td></tr>';
				$this->arikasc_render_color_picker( 'maintenance_bg_color', esc_html__( 'Background Color', 'arik-admin-screen-customizer' ), '#F0F0F1' );
				$this->arikasc_render_image_uploader( 'maintenance_bg_image_id', esc_html__( 'Background Image', 'arik-admin-screen-customizer' ) );
				$this->arikasc_render_select( 'maintenance_bg_position', esc_html__( 'Image Position', 'arik-admin-screen-customizer' ), $bg_positions );
				$this->arikasc_render_select( 'maintenance_bg_size', esc_html__( 'Image Size', 'arik-admin-screen-customizer' ), $bg_sizes );
				$this->arikasc_render_select( 'maintenance_bg_repeat', esc_html__( 'Image Repeat', 'arik-admin-screen-customizer' ), $bg_repeats );
			}
		);

		$this->arikasc_render_card(
			esc_html__( 'Maintenance Page Footer & Socials', 'arik-admin-screen-customizer' ),
			esc_html__( 'Add social media links and footer text.', 'arik-admin-screen-customizer' ),
			function () {
				$this->arikasc_render_text_input( 'maintenance_social_facebook', esc_html__( 'Facebook URL', 'arik-admin-screen-customizer' ), 'https://facebook.com/yourpage', 'url' );
				$this->arikasc_render_text_input( 'maintenance_social_twitter', esc_html__( 'Twitter / X URL', 'arik-admin-screen-customizer' ), 'https://x.com/yourprofile', 'url' );
				$this->arikasc_render_text_input( 'maintenance_social_linkedin', esc_html__( 'LinkedIn URL', 'arik-admin-screen-customizer' ), 'https://linkedin.com/company/yourcompany', 'url' );
				$this->arikasc_render_text_input( 'maintenance_social_instagram', esc_html__( 'Instagram URL', 'arik-admin-screen-customizer' ), 'https://instagram.com/yourprofile', 'url' );
				echo '<tr><td colspan="2"><hr></td></tr>';
				$this->arikasc_render_text_input( 'maintenance_footer_text', esc_html__( 'Footer Text', 'arik-admin-screen-customizer' ), '© ' . gmdate( 'Y' ) . ' ' . get_bloginfo( 'name', 'display' ) );
			}
		);
	}

	/**
	 * Renders the content for the About Us tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_about_tab() {
		?>
		<div class="arikasc-about-wrapper">
			<div class="arikasc-about-main">
				<div class="arikasc-about-card">
					<h2 class="arikasc-about-title"><?php esc_html_e( 'Let’s Build Your Dream Website Together.', 'arik-admin-screen-customizer' ); ?></h2>
					<p class="arikasc-about-subtitle"><?php esc_html_e( 'We build websites that are modern, fast, and responsive.', 'arik-admin-screen-customizer' ); ?></p>
					<hr>
					<h3 class="arikasc-contact-title"><?php esc_html_e( 'Contact Us', 'arik-admin-screen-customizer' ); ?></h3>

					<p class="arikasc-about-buttons">
						<a href="https://www.fiverr.com/tanmoybiswas87/" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Fiverr', 'arik-admin-screen-customizer' ); ?></a>
						<a href="https://www.linkedin.com/company/arikit/" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'LinkedIn', 'arik-admin-screen-customizer' ); ?></a>
						<a href="mailto:helpwcblog@gmail.com" class="button button-primary"><?php esc_html_e( 'Email Us', 'arik-admin-screen-customizer' ); ?></a>
					</p>
				</div>
			</div>
			<div class="arikasc-about-sidebar">
				<div class="arikasc-about-card">
					<h3 class="arikasc-sidebar-title"><?php esc_html_e( 'Developer Information', 'arik-admin-screen-customizer' ); ?></h3>
					<ul class="arikasc-dev-info">
						<li>
							<p><strong><?php esc_html_e( 'Plugin Author:', 'arik-admin-screen-customizer' ); ?></strong> wcblogs87</p>
						</li>
						<li>
							<p><strong><?php esc_html_e( 'Website:', 'arik-admin-screen-customizer' ); ?></strong> <a href="https://wcblogs.com/" target="_blank" rel="noopener noreferrer">wcblogs.com</a></p>
						</li>
						<li>
							<p><strong><?php esc_html_e( 'Support Email:', 'arik-admin-screen-customizer' ); ?></strong> <a href="mailto:helpwcblog@gmail.com">helpwcblog@gmail.com</a></p>
						</li>
					</ul>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the content for the Help & Support tab.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_render_help_support_tab() {
		?>
		<div class="arikasc-about-wrapper">
			<div class="arikasc-about-main">
				<div class="arikasc-about-card">
					<h2 class="arikasc-about-title"><?php esc_html_e( 'Need Help?', 'arik-admin-screen-customizer' ); ?></h2>
					<p class="arikasc-about-subtitle"><?php esc_html_e( 'We are here to help. Check out the resources below for assistance.', 'arik-admin-screen-customizer' ); ?></p>
					<hr>
					<ul class="arikasc-support-links">
						<li>
							<a href="https://wordpress.org/support/plugin/arik-admin-screen-customizer/" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
								<strong><?php esc_html_e( 'Community Support Forums', 'arik-admin-screen-customizer' ); ?></strong>
								<p><?php esc_html_e( 'Ask questions and get help from the community on the official WordPress.org support forums.', 'arik-admin-screen-customizer' ); ?></p>
							</a>
						</li>
						<li>
							<a href="https://wcblogs.com/contact/" target="_blank" rel="noopener noreferrer">
								<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
								<strong><?php esc_html_e( 'Contact Us Directly', 'arik-admin-screen-customizer' ); ?></strong>
								<p><?php esc_html_e( 'For direct inquiries or feature requests, please visit our contact page.', 'arik-admin-screen-customizer' ); ?></p>
							</a>
						</li>
					</ul>
				</div>
			</div>
			<div class="arikasc-about-sidebar">
				<div class="arikasc-about-card">
					<h3 class="arikasc-sidebar-title"><?php esc_html_e( 'Enjoying the Plugin?', 'arik-admin-screen-customizer' ); ?></h3>
					<p><?php esc_html_e( 'If you find Admin Screen Customizer useful, please consider leaving a positive review on WordPress.org. Your feedback helps us grow and improve the plugin for everyone!', 'arik-admin-screen-customizer' ); ?></p>
					<p class="arikasc-about-buttons">
						<a href="https://wordpress.org/support/plugin/arik-admin-screen-customizer/reviews/#new-post" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'Leave a Review', 'arik-admin-screen-customizer' ); ?></a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}


	/**
	 * ===================================================================
	 * HELPER METHODS FOR FIELD RENDERING
	 * ===================================================================
	 */

	/**
	 * A helper function to safely get an option value.
	 *
	 * A stored `0` is preserved instead of falling back to the default.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $key      The option key.
	 * @param     mixed  $default  The default value if not found. Null uses the registered default.
	 * @return    mixed            The option value.
	 */
	private function get_option( $key, $default = null ) {
		if ( null === $default ) {
			$default = ArikASC_Fields::default_for( $key );
		}

		if ( ! isset( $this->options[ $key ] ) ) {
			return $default;
		}

		$value = $this->options[ $key ];

		if ( null === $value || '' === $value || [] === $value ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Builds the name attribute for a field.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @param     string $id The field ID.
	 * @return    string
	 */
	private function field_name( $id ) {
		return ARIKASC_OPTION_NAME . '[' . $id . ']';
	}

	/**
	 * Renders a standard settings card wrapper.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string   $title            The card title.
	 * @param     string   $description      The card description.
	 * @param     callable $fields_callback  The callback function to render the fields.
	 */
	private function arikasc_render_card( $title, $description, $fields_callback ) {
		if ( ! is_callable( $fields_callback ) ) {
			return;
		}
		?>
		<div class="arikasc-card">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $description ); ?></p>
			<table class="form-table" role="presentation">
				<tbody>
					<?php call_user_func( $fields_callback ); ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders a checkbox with a modern toggle switch style.
	 *
	 * The hidden companion input makes sure an unchecked box is submitted as
	 * `0`. Without it a setting could be switched on but never off again.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id     The field ID.
	 * @param     string $label  The field label.
	 * @param     string $desc   The field description.
	 */
	private function arikasc_render_checkbox( $id, $label, $desc = '' ) {
		$value = (int) $this->get_option( $id );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" value="0">
				<label class="arikasc-switch">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" value="1" <?php checked( 1, $value ); ?>>
					<span class="arikasc-slider"></span>
					<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
				</label>
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a standard text input field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id           The field ID.
	 * @param     string $label        The field label.
	 * @param     string $placeholder  The placeholder text.
	 * @param     string $type         The input type (text, url, email).
	 * @param     string $desc         The field description.
	 */
	private function arikasc_render_text_input( $id, $label, $placeholder = '', $type = 'text', $desc = '' ) {
		$value = $this->get_option( $id );
		$type  = in_array( $type, [ 'text', 'url', 'email', 'number', 'tel' ], true ) ? $type : 'text';
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" class="regular-text">
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a color picker field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id       The field ID.
	 * @param     string $label    The field label.
	 * @param     string $default  The default color hex code.
	 */
	private function arikasc_render_color_picker( $id, $label, $default = '' ) {
		$value = $this->get_option( $id, $default );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" value="<?php echo esc_attr( $value ); ?>" class="arikasc-color-picker" data-default-color="<?php echo esc_attr( $default ); ?>">
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a WordPress media uploader field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id     The field ID.
	 * @param     string $label  The field label.
	 */
	private function arikasc_render_image_uploader( $id, $label ) {
		$image_id  = absint( $this->get_option( $id ) );
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		// The attachment may have been deleted from the media library.
		if ( $image_id && ! $image_url ) {
			$image_id = 0;
		}
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-button"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<div class="arikasc-image-uploader">
					<div class="image-preview-wrapper"<?php echo ( $image_url ? '' : ' style="display:none;"' ); ?>>
						<img src="<?php echo esc_url( $image_url ); ?>" class="image-preview" alt="" style="max-width:200px;height:auto;">
					</div>
					<input type="hidden" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" value="<?php echo esc_attr( $image_id ); ?>" class="image-attachment-id">
					<button type="button" id="<?php echo esc_attr( $id ); ?>-button" class="button upload-image-button"><?php esc_html_e( 'Upload/Select Image', 'arik-admin-screen-customizer' ); ?></button>
					<button type="button" class="button remove-image-button"<?php echo ( $image_id ? '' : ' style="display:none;"' ); ?>><?php esc_html_e( 'Remove Image', 'arik-admin-screen-customizer' ); ?></button>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a range slider field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id     The field ID.
	 * @param     string $label  The field label.
	 * @param     int    $min    The minimum value.
	 * @param     int    $max    The maximum value.
	 * @param     int    $step   The step value.
	 * @param     string $unit   The unit to display (e.g., 'px').
	 */
	private function arikasc_render_range_slider( $id, $label, $min = 0, $max = 500, $step = 1, $unit = 'px' ) {
		$value = (int) $this->get_option( $id );
		$value = max( (int) $min, min( (int) $max, $value ) );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<div class="arikasc-range-slider-wrapper" data-unit="<?php echo esc_attr( $unit ); ?>">
					<input type="range" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $value ); ?>">
					<span class="range-value"><?php echo esc_html( $value . $unit ); ?></span>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a select dropdown field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id       The field ID.
	 * @param     string $label    The field label.
	 * @param     array  $options  The options for the select field.
	 * @param     string $desc     The field description.
	 */
	private function arikasc_render_select( $id, $label, $options, $desc = '' ) {
		$value = (string) $this->get_option( $id );

		if ( ! is_array( $options ) ) {
			$options = [];
		}
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $id ) ); ?>">
					<?php foreach ( $options as $key => $name ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, (string) $key ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a WordPress TinyMCE editor field.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $id     The field ID.
	 * @param     string $label  The field label.
	 */
	private function arikasc_render_wp_editor( $id, $label ) {
		$content = (string) $this->get_option( $id );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php
				wp_editor(
					$content,
					$id,
					[
						'textarea_name' => $this->field_name( $id ),
						'media_buttons' => false,
						'textarea_rows' => 5,
						'tinymce'       => [ 'toolbar1' => 'bold,italic,underline,link,unlink,bullist,numlist,undo,redo' ],
					]
				);
				?>
			</td>
		</tr>
		<?php
	}
}
