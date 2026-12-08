<?php
/**
 * Applies the saved settings to the WordPress front-end and admin area.
 *
 * @since      2.0.0
 * @package    ArikASC
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The features class.
 */
class ArikASC_Features {

	/**
	 * The plugin options array.
	 *
	 * @since    2.0.0
	 * @access   private
	 * @var      array    $options    The plugin options.
	 */
	private $options;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    2.0.0
	 * @param    array $options    The plugin options.
	 */
	public function __construct( $options ) {
		$this->options = is_array( $options ) ? $options : [];
		$this->arikasc_init_hooks();
	}

	/**
	 * A helper function to safely get an option value.
	 *
	 * Unlike a plain `empty()` check this keeps a legitimate `0` (for example
	 * a border width of zero) instead of silently falling back to the default.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @param     string $key      The option key.
	 * @param     mixed  $default  The default value if not found. Null uses the registered default.
	 * @return    mixed            The option value.
	 */
	private function get_option( $key, $default = null ) {
		if ( null === $default ) {
			$default = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::default_for( $key ) : '';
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
	 * Returns a validated value for a "choice" option, safe to print into CSS.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @param     string $key The option key.
	 * @return    string      A whitelisted value, or the registered default.
	 */
	private function get_choice( $key ) {
		$value   = (string) $this->get_option( $key );
		$choices = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::choices_for( $key ) : [];

		if ( ! empty( $choices ) && ! in_array( $value, $choices, true ) ) {
			return (string) ArikASC_Fields::default_for( $key );
		}

		return $value;
	}

	/**
	 * Returns a clamped integer option, safe to print into CSS.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @param     string $key The option key.
	 * @return    int
	 */
	private function get_int( $key ) {
		$field = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::get( $key ) : false;
		$value = (int) $this->get_option( $key );

		if ( false !== $field ) {
			if ( isset( $field['min'] ) ) {
				$value = max( (int) $field['min'], $value );
			}
			if ( isset( $field['max'] ) ) {
				$value = min( (int) $field['max'], $value );
			}
		}

		return $value;
	}

	/**
	 * Returns true when the current request is for the login screen.
	 *
	 * @since     2.0.2
	 * @access    private
	 * @return    bool
	 */
	private function is_login_screen() {
		if ( ! isset( $GLOBALS['pagenow'] ) ) {
			return false;
		}
		return in_array( $GLOBALS['pagenow'], [ 'wp-login.php', 'wp-register.php' ], true );
	}

	/**
	 * Registers all the hooks for the plugin.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_init_hooks() {
		// Login Screen Hooks.
		add_action( 'login_enqueue_scripts', [ $this, 'arikasc_login_screen_styles' ] );
		add_filter( 'login_headerurl', [ $this, 'arikasc_custom_login_logo_url' ] );
		add_filter( 'login_headertext', [ $this, 'arikasc_custom_login_logo_title' ] );
		add_action( 'login_footer', [ $this, 'arikasc_login_footer_text' ] );

		if ( $this->get_option( 'login_error_message' ) ) {
			add_filter( 'login_errors', [ $this, 'arikasc_custom_login_error' ], 99 );
		}
		if ( $this->get_option( 'login_back_to_text' ) ) {
			add_filter( 'login_site_html_link', [ $this, 'arikasc_custom_back_to_link' ] );
		}
		if ( $this->get_option( 'login_lost_password_text' ) && $this->is_login_screen() ) {
			add_filter( 'gettext', [ $this, 'arikasc_custom_lost_password_text' ], 20, 3 );
		}

		// Admin Area Hooks.
		add_action( 'admin_bar_menu', [ $this, 'arikasc_clean_admin_bar' ], 999 );
		add_action( 'admin_bar_menu', [ $this, 'arikasc_remove_howdy_text' ], 9999 );
		add_action( 'wp_dashboard_setup', [ $this, 'arikasc_disable_dashboard_widgets' ], 999 );
		add_filter( 'admin_footer_text', [ $this, 'arikasc_custom_admin_footer_left' ] );
		add_filter( 'update_footer', [ $this, 'arikasc_custom_admin_footer_right' ], 9999 );

		// Global & Frontend Hooks.
		add_action( 'after_setup_theme', [ $this, 'arikasc_hide_admin_bar_for_roles' ] );

		if ( $this->get_option( 'disable_author_archives' ) ) {
			add_action( 'template_redirect', [ $this, 'arikasc_disable_author_archives_redirect' ], 1 );
		}

		// Maintenance mode.
		add_action( 'template_redirect', [ $this, 'arikasc_maintenance_mode_page' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'arikasc_maintenance_mode_scripts' ] );

		// Conditionally loaded hooks based on settings.
		if ( $this->get_option( 'disable_gutenberg' ) ) {
			add_filter( 'use_block_editor_for_post', '__return_false', 100 );
			add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
		}
		if ( $this->get_option( 'disable_comments' ) ) {
			$this->arikasc_init_disable_comments();
		}
		if ( $this->get_option( 'disable_rest_api' ) ) {
			add_filter( 'rest_authentication_errors', [ $this, 'arikasc_disable_rest_api_for_non_users' ], 99 );
		}
		if ( $this->get_option( 'disable_feeds' ) ) {
			$this->arikasc_init_disable_feeds();
		}
		if ( $this->get_option( 'disable_all_updates' ) ) {
			$this->arikasc_init_disable_updates();
		}
	}

	/**
	 * ===================================================================
	 * LOGIN SCREEN FEATURES
	 * ===================================================================
	 */

	/**
	 * Applies custom styles to the login screen.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_login_screen_styles() {
		$css  = '';
		$font = $this->get_choice( 'login_form_font' );

		if ( $font ) {
			wp_enqueue_style(
				ARIKASC_PREFIX . '-google-font',
				esc_url_raw( 'https://fonts.googleapis.com/css2?family=' . rawurlencode( $font ) . ':wght@400;700&display=swap' ),
				[],
				ARIKASC_VERSION
			);
			$css .= 'body.login, body.login input, body.login label, body.login .button { font-family: "' . $font . '", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }';
		}

		// Page background styles.
		$bg_color    = $this->get_option( 'login_bg_color' );
		$bg_image_id = absint( $this->get_option( 'login_bg_image_id' ) );
		$bg_image_url = $bg_image_id ? wp_get_attachment_url( $bg_image_id ) : '';

		if ( $bg_color || $bg_image_url ) {
			$css .= 'body.login {';
			if ( $bg_color ) {
				$css .= 'background-color: ' . esc_attr( $bg_color ) . ';';
			}
			if ( $bg_image_url ) {
				$css .= 'background-image: url("' . esc_url( $bg_image_url ) . '");';
				$css .= 'background-position: ' . $this->get_choice( 'login_bg_position' ) . ';';
				$css .= 'background-size: ' . $this->get_choice( 'login_bg_size' ) . ';';
				$css .= 'background-repeat: ' . $this->get_choice( 'login_bg_repeat' ) . ';';
				$css .= 'background-attachment: ' . $this->get_choice( 'login_bg_attachment' ) . ';';
			}
			$css .= '}';
		}

		// Logo styles.
		$logo_id  = absint( $this->get_option( 'login_logo_image_id' ) );
		$logo_url = $logo_id ? wp_get_attachment_url( $logo_id ) : '';
		$logo_pos = $this->get_choice( 'login_logo_position' );

		$css .= '#login h1 { text-align: ' . $logo_pos . '; }';
		$css .= '#login h1 a {';
		if ( 'left' === $logo_pos ) {
			$css .= 'margin-left: 0; margin-right: auto;';
		} elseif ( 'right' === $logo_pos ) {
			$css .= 'margin-left: auto; margin-right: 0;';
		} else {
			$css .= 'margin-left: auto; margin-right: auto;';
		}
		$css .= '}';

		if ( $logo_url ) {
			$width         = $this->get_int( 'login_logo_width' );
			$height        = $this->get_int( 'login_logo_height' );
			$border_radius = $this->get_int( 'login_logo_border_radius' );

			$css .= 'body.login div#login h1 a {';
			$css .= 'background-image: url("' . esc_url( $logo_url ) . '");';
			$css .= 'width: ' . $width . 'px;';
			$css .= 'height: ' . $height . 'px;';
			$css .= 'border-radius: ' . $border_radius . 'px;';
			$css .= 'background-size: contain;';
			$css .= 'background-repeat: no-repeat;';
			$css .= 'background-position: center;';
			$css .= '}';
		}

		// Form styles.
		$form_bg_color       = $this->get_option( 'login_form_bg_color' );
		$border_width        = $this->get_int( 'login_form_border_width' );
		$border_style        = $this->get_choice( 'login_form_border_style' );
		$border_color        = $this->get_option( 'login_form_border_color' );
		$form_border_radius  = $this->get_int( 'login_form_border_radius' );
		$form_bg_image_id    = absint( $this->get_option( 'login_form_bg_image_id' ) );
		$form_bg_url         = $form_bg_image_id ? wp_get_attachment_url( $form_bg_image_id ) : '';

		$css .= '#loginform, #lostpasswordform, #registerform {';
		if ( $form_bg_color ) {
			$css .= 'background-color: ' . esc_attr( $form_bg_color ) . ';';
		}
		$css .= 'border: ' . $border_width . 'px ' . $border_style . ' ' . esc_attr( $border_color ? $border_color : '#c3c4c7' ) . ';';
		$css .= 'border-radius: ' . $form_border_radius . 'px;';
		if ( $form_bg_url ) {
			$css .= 'background-image: url("' . esc_url( $form_bg_url ) . '");';
			$css .= 'background-position: ' . $this->get_choice( 'login_form_bg_position' ) . ';';
			$css .= 'background-size: ' . $this->get_choice( 'login_form_bg_size' ) . ';';
			$css .= 'background-repeat: ' . $this->get_choice( 'login_form_bg_repeat' ) . ';';
		}
		$css .= '}';

		// Login footer text.
		if ( $this->get_option( 'login_footer_text' ) ) {
			$css .= '.arikasc-login-footer { text-align: center; margin: 16px auto 0; max-width: 320px; font-size: 13px; }';
			$css .= '.arikasc-login-footer p { margin: 0 0 6px; }';
		}

		// Animation styles.
		$animation = $this->get_choice( 'login_form_animation' );
		if ( $animation ) {
			$css .= '@keyframes arikasc-fade-in { from { opacity: 0; } to { opacity: 1; } }';
			$css .= '@keyframes arikasc-slide-up { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }';
			$css .= '@keyframes arikasc-slide-down { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }';
			$css .= '@keyframes arikasc-zoom-in { from { opacity: 0; transform: scale(0.92); } to { opacity: 1; transform: scale(1); } }';
			$css .= '#login { animation: ' . $animation . ' 0.7s ease-out both; }';
			$css .= '@media (prefers-reduced-motion: reduce) { #login { animation: none; } }';
		}

		if ( '' !== $css ) {
			// The "login" stylesheet is always registered on the login screen.
			if ( ! wp_style_is( 'login', 'registered' ) ) {
				wp_register_style( 'login', false, [], ARIKASC_VERSION );
				wp_enqueue_style( 'login' );
			}
			wp_add_inline_style( 'login', $css );
		}
	}

	/**
	 * Customizes the login logo URL.
	 *
	 * @since     2.0.0
	 * @return    string    The custom logo URL.
	 */
	public function arikasc_custom_login_logo_url() {
		$url = $this->get_option( 'login_logo_url' );
		return esc_url( $url ? $url : home_url( '/' ) );
	}

	/**
	 * Customizes the login logo title attribute.
	 *
	 * @since     2.0.0
	 * @return    string    The custom logo title.
	 */
	public function arikasc_custom_login_logo_title() {
		$title = $this->get_option( 'login_logo_title' );
		return esc_html( $title ? $title : get_bloginfo( 'name', 'display' ) );
	}

	/**
	 * Prints the custom text below the login form.
	 *
	 * @since 2.0.2
	 */
	public function arikasc_login_footer_text() {
		$text = $this->get_option( 'login_footer_text' );
		if ( ! $text ) {
			return;
		}
		echo '<div class="arikasc-login-footer">' . wp_kses_post( wpautop( $text ) ) . '</div>';
	}

	/**
	 * Replaces the login error output with a single generic message.
	 *
	 * Besides being customisable this also prevents user enumeration through
	 * the default "unknown username" error.
	 *
	 * @since     2.0.2
	 * @param     string $error The default error markup.
	 * @return    string
	 */
	public function arikasc_custom_login_error( $error ) {
		$custom = $this->get_option( 'login_error_message' );
		return $custom ? esc_html( $custom ) : $error;
	}

	/**
	 * Replaces the "Go to <site>" link text under the login form.
	 *
	 * @since     2.0.2
	 * @param     string $link The default link markup.
	 * @return    string
	 */
	public function arikasc_custom_back_to_link( $link ) {
		$text = $this->get_option( 'login_back_to_text' );
		if ( ! $text ) {
			return $link;
		}
		return '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * Replaces the "Lost your password?" string on the login screen.
	 *
	 * @since     2.0.2
	 * @param     string $translated The translated text.
	 * @param     string $text       The original text.
	 * @param     string $domain     The text domain.
	 * @return    string
	 */
	public function arikasc_custom_lost_password_text( $translated, $text, $domain ) {
		if ( 'default' !== $domain ) {
			return $translated;
		}
		if ( 'Lost your password?' === $text || 'Lost your password' === $text ) {
			$custom = $this->get_option( 'login_lost_password_text' );
			if ( $custom ) {
				return $custom;
			}
		}
		return $translated;
	}


	/**
	 * ===================================================================
	 * ADMIN AREA FEATURES
	 * ===================================================================
	 */

	/**
	 * Cleans up the admin bar by removing specified nodes.
	 *
	 * @since     2.0.0
	 * @param     WP_Admin_Bar $wp_admin_bar The admin bar object.
	 */
	public function arikasc_clean_admin_bar( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) ) {
			return;
		}
		if ( $this->get_option( 'remove_wp_logo' ) ) {
			$wp_admin_bar->remove_node( 'wp-logo' );
		}
		if ( $this->get_option( 'remove_site_name' ) ) {
			$wp_admin_bar->remove_node( 'site-name' );
		}
		if ( $this->get_option( 'remove_customize_menu' ) ) {
			$wp_admin_bar->remove_node( 'customize' );
			$wp_admin_bar->remove_node( 'customize-background' );
			$wp_admin_bar->remove_node( 'customize-header' );
		}
		if ( $this->get_option( 'remove_updates' ) ) {
			$wp_admin_bar->remove_node( 'updates' );
		}
		if ( $this->get_option( 'remove_comments' ) ) {
			$wp_admin_bar->remove_node( 'comments' );
		}
	}

	/**
	 * Removes the "Howdy" text from the admin bar.
	 *
	 * Works on translated sites too, because the prefix is rebuilt from the
	 * same string WordPress itself uses.
	 *
	 * @since     2.0.0
	 * @param     WP_Admin_Bar $wp_admin_bar The admin bar object.
	 * @return    WP_Admin_Bar               The modified admin bar object.
	 */
	public function arikasc_remove_howdy_text( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! $this->get_option( 'remove_howdy' ) ) {
			return $wp_admin_bar;
		}

		$account = $wp_admin_bar->get_node( 'my-account' );
		if ( ! $account || empty( $account->title ) ) {
			return $wp_admin_bar;
		}

		/* translators: %s: User display name. Matches the core string so the prefix can be stripped. */
		$howdy_prefix = sprintf( __( 'Howdy, %s' ), '' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Intentionally reusing the core string.

		$new_title = str_replace( [ $howdy_prefix, 'Howdy, ' ], '', $account->title );

		$wp_admin_bar->add_node(
			[
				'id'    => 'my-account',
				'title' => $new_title,
			]
		);

		return $wp_admin_bar;
	}

	/**
	 * Hides the admin bar on the front-end for specified user roles.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_hide_admin_bar_for_roles() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( ! $user || empty( $user->roles ) ) {
			return;
		}

		$user_roles    = (array) $user->roles;
		$roles_to_hide = [];
		$all_roles     = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::roles() : [ 'administrator', 'editor', 'author', 'contributor', 'subscriber', 'customer' ];

		foreach ( $all_roles as $role ) {
			if ( $this->get_option( 'hide_admin_bar_' . $role ) ) {
				$roles_to_hide[] = $role;
			}
		}

		if ( ! empty( $roles_to_hide ) && ! empty( array_intersect( $user_roles, $roles_to_hide ) ) ) {
			show_admin_bar( false );
		}
	}

	/**
	 * Disables specified dashboard widgets.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_disable_dashboard_widgets() {
		if ( $this->get_option( 'disable_widget_welcome' ) ) {
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
			add_filter( 'show_welcome_panel', '__return_false' );
		}
		if ( $this->get_option( 'disable_widget_activity' ) ) {
			remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
		}
		if ( $this->get_option( 'disable_widget_glance' ) ) {
			remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
		}
		if ( $this->get_option( 'disable_widget_draft' ) ) {
			remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
		}
		if ( $this->get_option( 'disable_widget_health' ) ) {
			remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
		}
		if ( $this->get_option( 'disable_widget_wc_setup' ) && class_exists( 'WooCommerce' ) ) {
			remove_meta_box( 'wc_admin_dashboard_setup', 'dashboard', 'normal' );
		}
		if ( $this->get_option( 'disable_widget_news' ) ) {
			remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
		}
	}

	/**
	 * Customizes the left side of the admin footer.
	 *
	 * @since     2.0.0
	 * @param     string $text The default footer text.
	 * @return    string       The modified footer text.
	 */
	public function arikasc_custom_admin_footer_left( $text ) {
		$custom_text = $this->get_option( 'footer_text_left' );
		return $custom_text ? wp_kses_post( $custom_text ) : $text;
	}

	/**
	 * Customizes the right side of the admin footer (version info).
	 *
	 * @since     2.0.0
	 * @param     string $text The default footer text.
	 * @return    string       The modified footer text.
	 */
	public function arikasc_custom_admin_footer_right( $text ) {
		$custom_text = $this->get_option( 'footer_text_right' );
		return $custom_text ? wp_kses_post( $custom_text ) : $text;
	}


	/**
	 * ===================================================================
	 * GLOBAL & FRONTEND FEATURES
	 * ===================================================================
	 */

	/**
	 * Initializes all hooks to disable comments globally.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_init_disable_comments() {
		// Remove comment support from all post types.
		add_action(
			'admin_init',
			function () {
				foreach ( get_post_types() as $post_type ) {
					if ( post_type_supports( $post_type, 'comments' ) ) {
						remove_post_type_support( $post_type, 'comments' );
						remove_post_type_support( $post_type, 'trackbacks' );
					}
				}

				// Redirect anyone who lands on the comments screen directly.
				if ( isset( $GLOBALS['pagenow'] ) && 'edit-comments.php' === $GLOBALS['pagenow'] ) {
					wp_safe_redirect( admin_url() );
					exit;
				}
			}
		);

		// Close comments on the front-end.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );

		// Hide existing comments.
		add_filter( 'comments_array', '__return_empty_array', 10 );

		// Remove the comments page from the menu.
		add_action(
			'admin_menu',
			function () {
				remove_menu_page( 'edit-comments.php' );
			},
			999
		);

		// Remove the comments node from the admin bar.
		add_action(
			'admin_bar_menu',
			function ( $wp_admin_bar ) {
				if ( is_object( $wp_admin_bar ) ) {
					$wp_admin_bar->remove_node( 'comments' );
				}
			},
			999
		);

		// Remove the recent comments dashboard widget.
		add_action(
			'wp_dashboard_setup',
			function () {
				remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
			},
			999
		);

		// Remove the comment feed link from the head.
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}

	/**
	 * Disables the REST API for non-logged-in users.
	 *
	 * @since     2.0.0
	 * @param     mixed $result The current result.
	 * @return    mixed         WP_Error if not logged in, otherwise the original result.
	 */
	public function arikasc_disable_rest_api_for_non_users( $result ) {
		// Respect an authentication decision another plugin already made.
		if ( ! empty( $result ) || is_wp_error( $result ) ) {
			return $result;
		}

		if ( is_user_logged_in() ) {
			return $result;
		}

		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';

		/**
		 * Filters the REST API namespaces that stay public while the
		 * "Disable REST API" option is active.
		 *
		 * @since 2.0.2
		 * @param array $namespaces Route prefixes that remain reachable.
		 */
		$allowed = apply_filters( 'arikasc_public_rest_namespaces', [ '/oembed/1.0' ] );

		foreach ( (array) $allowed as $prefix ) {
			if ( $prefix && 0 === strpos( $route, $prefix ) ) {
				return $result;
			}
		}

		return new WP_Error(
			'rest_not_logged_in',
			esc_html__( 'You are not currently logged in.', 'arik-admin-screen-customizer' ),
			[ 'status' => 401 ]
		);
	}

	/**
	 * Initializes hooks to disable all RSS feeds.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function arikasc_init_disable_feeds() {
		$feeds = [ 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ];
		foreach ( $feeds as $feed ) {
			add_action( $feed, [ $this, 'arikasc_disable_feed_message' ], 1 );
		}

		// Remove the feed links from the document head.
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	/**
	 * Outputs the "no feed" message and stops the request.
	 *
	 * @since 2.0.2
	 */
	public function arikasc_disable_feed_message() {
		$message = sprintf(
			wp_kses(
				/* translators: %s: The home URL. */
				__( 'No feed available, please visit the <a href="%s">homepage</a>!', 'arik-admin-screen-customizer' ),
				[ 'a' => [ 'href' => [] ] ]
			),
			esc_url( home_url( '/' ) )
		);

		wp_die( $message, '', [ 'response' => 410 ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}

	/**
	 * Initializes the hooks that hide every update notification.
	 *
	 * @since    2.0.2
	 * @access   private
	 */
	private function arikasc_init_disable_updates() {
		// Stop the update checks themselves.
		add_filter( 'pre_site_transient_update_core', [ $this, 'arikasc_empty_update_data' ] );
		add_filter( 'pre_site_transient_update_plugins', [ $this, 'arikasc_empty_update_data' ] );
		add_filter( 'pre_site_transient_update_themes', [ $this, 'arikasc_empty_update_data' ] );

		// Turn off automatic background updates.
		add_filter( 'automatic_updater_disabled', '__return_true' );
		add_filter( 'auto_update_core', '__return_false' );
		add_filter( 'auto_update_plugin', '__return_false' );
		add_filter( 'auto_update_theme', '__return_false' );
		add_filter( 'allow_dev_auto_core_updates', '__return_false' );
		add_filter( 'allow_minor_auto_core_updates', '__return_false' );
		add_filter( 'allow_major_auto_core_updates', '__return_false' );

		// Remove the nags and the "Please update" rows.
		remove_action( 'admin_notices', 'update_nag', 3 );
		remove_action( 'network_admin_notices', 'update_nag', 3 );
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		// Hide the update counter bubbles.
		add_filter( 'wp_get_update_data', [ $this, 'arikasc_empty_update_counts' ] );
	}

	/**
	 * Returns an empty update payload so WordPress reports no updates.
	 *
	 * @since     2.0.2
	 * @return    object
	 */
	public function arikasc_empty_update_data() {
		global $wp_version;

		return (object) [
			'last_checked'    => time(),
			'version_checked' => isset( $wp_version ) ? $wp_version : '',
			'updates'         => [],
			'response'        => [],
			'translations'    => [],
			'no_update'       => [],
		];
	}

	/**
	 * Zeroes out the update counter shown in the admin menu.
	 *
	 * @since     2.0.2
	 * @param     array $update_data The update counts.
	 * @return    array
	 */
	public function arikasc_empty_update_counts( $update_data ) {
		if ( ! is_array( $update_data ) ) {
			return $update_data;
		}
		$update_data['counts'] = [
			'plugins'      => 0,
			'themes'       => 0,
			'wordpress'    => 0,
			'translations' => 0,
			'total'        => 0,
		];
		$update_data['title']  = '';
		return $update_data;
	}

	/**
	 * Redirects author archive pages to the homepage.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_disable_author_archives_redirect() {
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Checks if maintenance mode should be active for the current user.
	 *
	 * @since     2.0.0
	 * @access    private
	 * @return    bool    True if maintenance mode is active, false otherwise.
	 */
	private function is_maintenance_mode_active() {
		if ( ! $this->get_option( 'maintenance_mode_enabled' ) ) {
			return false;
		}

		// Never interfere with system requests.
		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}

		if ( is_admin() || $this->is_login_screen() || is_feed() ) {
			return false;
		}

		// Administrators always see the real site.
		if ( current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Optionally let every logged-in user through.
		if ( $this->get_option( 'maintenance_allow_logged_in' ) && is_user_logged_in() ) {
			return false;
		}

		/**
		 * Filters whether the maintenance page should be shown for this request.
		 *
		 * @since 2.0.2
		 * @param bool $active Whether maintenance mode applies.
		 */
		return (bool) apply_filters( 'arikasc_is_maintenance_mode_active', true );
	}

	/**
	 * Enqueues the stylesheet for the maintenance page.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_maintenance_mode_scripts() {
		if ( $this->is_maintenance_mode_active() ) {
			wp_enqueue_style( ARIKASC_PREFIX . '-maintenance-style', ARIKASC_PLUGIN_URL . 'public/css/arikasc-maintenance.css', [], ARIKASC_VERSION );
			wp_enqueue_style( 'dashicons' );
		}
	}

	/**
	 * Displays the maintenance mode page and stops further execution.
	 *
	 * @since    2.0.0
	 */
	public function arikasc_maintenance_mode_page() {
		if ( ! $this->is_maintenance_mode_active() ) {
			return;
		}

		// Prepare all variables to pass to the template.
		$heading      = $this->get_option( 'maintenance_heading' );
		$heading      = $heading ? $heading : esc_html__( 'Site Under Maintenance', 'arik-admin-screen-customizer' );
		$message      = $this->get_option( 'maintenance_message' );
		$message      = $message ? $message : esc_html__( 'We are performing scheduled maintenance and should be back online shortly. Thank you for your patience.', 'arik-admin-screen-customizer' );
		$footer_text  = $this->get_option( 'maintenance_footer_text' );
		$footer_text  = $footer_text ? $footer_text : '&copy; ' . gmdate( 'Y' ) . ' ' . get_bloginfo( 'name', 'display' );
		$logo_id      = absint( $this->get_option( 'maintenance_logo_id' ) );
		$logo_url     = $logo_id ? wp_get_attachment_url( $logo_id ) : '';
		$logo_alt     = $logo_id ? (string) get_post_meta( $logo_id, '_wp_attachment_image_alt', true ) : '';
		$logo_position = $this->get_choice( 'maintenance_logo_position' );
		$bg_color     = $this->get_option( 'maintenance_bg_color' );
		$bg_image_id  = absint( $this->get_option( 'maintenance_bg_image_id' ) );
		$bg_image_url = $bg_image_id ? wp_get_attachment_url( $bg_image_id ) : '';
		$bg_position  = $this->get_choice( 'maintenance_bg_position' );
		$bg_size      = $this->get_choice( 'maintenance_bg_size' );
		$bg_repeat    = $this->get_choice( 'maintenance_bg_repeat' );
		$body_class   = 'arikasc-maintenance';
		$footer_class = 'arikasc-maintenance-footer';

		if ( ! $bg_image_url && ! $bg_color ) {
			$body_class   .= ' has-gradient';
			$footer_class .= ' light-text';
		}

		// Generate social media HTML.
		$socials     = class_exists( 'ArikASC_Fields' ) ? ArikASC_Fields::socials() : [ 'facebook', 'twitter', 'linkedin', 'instagram' ];
		$social_html = '';
		foreach ( $socials as $key ) {
			$url = $this->get_option( 'maintenance_social_' . $key );
			if ( $url ) {
				$social_html .= '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';
				$social_html .= '<span class="dashicons dashicons-' . esc_attr( $key ) . '" aria-hidden="true"></span>';
				$social_html .= '<span class="screen-reader-text">' . esc_html( ucfirst( $key ) ) . '</span>';
				$social_html .= '</a></li>';
			}
		}

		// Keep the maintenance page out of search results and caches.
		add_filter( 'wp_robots', 'wp_robots_no_robots' );

		// Set response headers.
		nocache_headers();
		status_header( 503 );
		header( 'Retry-After: 3600' );

		// Load the template.
		require ARIKASC_PLUGIN_PATH . 'public/templates/maintenance-template.php';
		exit;
	}
}
