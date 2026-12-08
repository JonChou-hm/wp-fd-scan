<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * Class-admin.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * Enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/admin
 * @author     wpextender
 */
class WPEXT_DEALPULSE_Admin {

	/**
	 * Menu info.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      array    $menu_info    Admin menu information.
	 */
	private $menu_info;

	/**
	 * Gets an instance of this object.
	 * Prevents duplicate instances which avoid artefacts and improves performance.
	 *
	 * @static
	 * @access public
	 * @return object
	 * @since 1.0.0
	 */
	public static function get_instance() {
		// Store the instance locally to avoid private static replication.
		/**
		 * @var mixed Summary.
		 */
		static $instance = null;

		// Only run these methods if they haven't been ran previously.
		if ( null === $instance ) {
			$instance = new self();
		}

		// Always return the instance.
		return $instance;
	}

	/**
	 * Add Admin Page Menu page.
	 *
	 * @access public
	 *
	 * @since    1.0.0
	 */
	public function add_admin_menu() {

		$white_label     = wpext_dealpulse_include()->get_white_label();
		$this->menu_info = $white_label['admin_menu_page'];
		$slug            = $this->menu_info['menu_slug'];
        $this->menu_info['position'] = 56.1;
		$cap             = apply_filters( 'wpext_dealpulse_admin_capability', 'manage_options' );

		add_menu_page(
			$this->menu_info['page_title'],
			$this->menu_info['menu_title'],
			$cap,
			$slug,
			array( $this, 'add_setting_root_div' ),
			$this->menu_info['icon_url'],
			$this->menu_info['position'],
		);

		add_submenu_page(
			$slug,
			$this->menu_info['page_title'],
			__( 'Getting started', 'dealpulse' ),
			$cap,
			$slug,
			array( $this, 'add_setting_root_div' )
		);

		add_submenu_page(
			$slug,
			__( 'Deals', 'dealpulse' ),
			__( 'Deals', 'dealpulse' ),
			$cap,
			$slug . '#/deals',
			array( $this, 'add_setting_root_div' )
		);

		/**
		 * Register extra admin submenus from add-ons.
		 *
		 * @param WPEXT_Dealpulse_Admin $admin     Admin instance.
		 * @param array<string, mixed>      $menu_info White-label menu config.
		 */
		do_action( 'wpext_dealpulse_admin_register_submenus', $this, $this->menu_info );

		add_submenu_page(
			$slug,
			__( 'Settings', 'dealpulse' ),
			__( 'Settings', 'dealpulse' ),
			$cap,
			$slug . '#/settings',
			array( $this, 'add_setting_root_div' )
		);

		add_submenu_page(
			$slug,
			__( 'Tools', 'dealpulse' ),
			__( 'Tools', 'dealpulse' ),
			$cap,
			$slug . '#/tools',
			array( $this, 'add_setting_root_div' )
		);
	}

	/**
	 * Check if current menu page.
	 *
	 * @access public
	 *
	 * @since    1.0.0
	 * @return boolean ture if current menu page else false.
	 */
	public function is_menu_page() {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		$page = sanitize_text_field( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = WPEXT_DEALPULSE_PLUGIN_NAME;

		return 0 === strpos( $page, $slug );
	}

	/**
	 * Add class "at-has-hdr-stky".
	 *
	 * @access public
	 * @since    1.0.0
	 * @param string $classes  a space-separated string of class names.
	 * @return string $classes with added class if confition meet.
	 */
	public function add_has_sticky_header( $classes ) {

		if ( ! $this->is_menu_page() ) {
			return $classes;
		}

		return $classes . ' at-has-hdr-stky wpext-dealpulse-admin-page ';
	}

	/**
	 * Add Root Div For React.
	 *
	 * @access public
	 *
	 * @since    1.0.0
	 */
	public function add_setting_root_div() {
		echo '<div id="' . esc_attr( WPEXT_DEALPULSE_PLUGIN_NAME ) . '"></div>';
	}

	/**
	 * Keep custom menu icon crisp in the WP admin sidebar.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_menu_icon_styles() {
		$slug = sanitize_html_class( WPEXT_DEALPULSE_PLUGIN_NAME );
		$css  = '#adminmenu .toplevel_page_' . $slug . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0;opacity:1;}';

		wp_register_style( 'wpext-dealpulse-menu-icon', false, array(), WPEXT_DEALPULSE_VERSION );
		wp_enqueue_style( 'wpext-dealpulse-menu-icon' );
		wp_add_inline_style( 'wpext-dealpulse-menu-icon', $css );
	}

	/**
	 * Register the CSS/JavaScript Resources for the admin area.
	 *
	 * @access public
	 * Use Condition to Load it Only When it is Necessary
	 *
	 * @since    1.0.0
	 */
	public function enqueue_resources() {

		if ( ! $this->is_menu_page() ) {
			return;
		}

		/*Scripts dependency files*/
		$deps_file = WPEXT_DEALPULSE_PATH . 'dist/main.asset.php';

		/*Fallback dependency array*/
		$dependency = array();
		$version    = WPEXT_DEALPULSE_VERSION;

		/*Set dependency and version*/
		if ( file_exists( $deps_file ) ) {
			$deps_file  = require $deps_file;
			$dependency = $deps_file['dependencies'];
			$version    = $deps_file['version'];
		}

		wp_enqueue_script( WPEXT_DEALPULSE_PLUGIN_NAME, WPEXT_DEALPULSE_URL . 'dist/main-' . WPEXT_DEALPULSE_VERSION . '.js', $dependency, $version, true );

		wp_enqueue_style( 'wpext-dealpulse-open-sans', WPEXT_DEALPULSE_URL . 'assets/library/fonts/open-sans.css', '', $version );
		wp_enqueue_style( WPEXT_DEALPULSE_PLUGIN_NAME, WPEXT_DEALPULSE_URL . 'dist/main.css', array( 'wp-components' ), $version );
		wp_style_add_data( WPEXT_DEALPULSE_PLUGIN_NAME, 'rtl', 'replace' );

		/* Localize */
		// Merged with array_merge(): spreading string keys inside an array literal needs PHP 8.1+, the plugin supports 7.4.
		$store_clock = class_exists( 'WPEXT_Dealpulse_Schedule_Resolver' )
			? WPEXT_Dealpulse_Schedule_Resolver::export_store_clock_for_js()
			: array(
				'store_now_ts'     => time(),
				'store_now_mysql'  => current_time( 'mysql' ),
				'store_timezone'   => wp_timezone_string(),
				'store_utc_offset' => '',
			);

		$localize = apply_filters(
			'wpext_dealpulse_admin_localize',
			array_merge(
				$store_clock,
				array(
				'version'         => $version,
				'root_id'         => WPEXT_DEALPULSE_PLUGIN_NAME,
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'store'           => WPEXT_DEALPULSE_PLUGIN_NAME,
				'rest_url'        => get_rest_url(),
				'deal_editing'    => self::get_deal_editing_state(),
				'admin_notices'   => WPEXT_Dealpulse_Admin_Notices_Registry::export_for_admin(),
				'tools_admin_url' => function_exists( 'wpext_dealpulse_tools_admin_url' )
					? wpext_dealpulse_tools_admin_url()
					: '',
				'languages'       => WPEXT_Dealpulse_Locale_Registry::export_for_admin(),
				'white_label'     => WPEXT_Dealpulse_Security::sanitize_white_label_for_js(
					wpext_dealpulse_include()->get_white_label()
				),
				'currency_symbol' => class_exists( 'WPEXT_Dealpulse_Deal_Fields_Helper' )
					? WPEXT_Dealpulse_Deal_Fields_Helper::get_currency_symbol()
					: '$',
				'dynamic_tags'    => class_exists( 'WPEXT_Dealpulse_Dynamic_Tag_Registry' )
					? WPEXT_Dealpulse_Dynamic_Tag_Registry::export_for_admin()
					: array(
						'groups'   => array(),
						'contexts' => array(),
					),
				)
			)
		);

		wp_set_script_translations( WPEXT_DEALPULSE_PLUGIN_NAME, 'dealpulse', WPEXT_DEALPULSE_PATH . 'languages' );
		wp_localize_script( WPEXT_DEALPULSE_PLUGIN_NAME, 'wpextDealpulseLocalize', $localize );
	}

	/**
	 * Deal editor state for the admin app.
	 *
	 * DealPulse never locks the editor itself. Extensions can return
	 * `allowed => false` plus a message from `wpext_dealpulse_deal_editing_state`
	 * to show a read-only notice (pair it with `wpext_dealpulse_can_save_deal`).
	 *
	 * @return array{allowed: bool, title: string, message: string, action_label: string, action_url: string}
	 */
	public static function get_deal_editing_state() {
		$state = apply_filters(
			'wpext_dealpulse_deal_editing_state',
			array(
				'allowed'      => true,
				'title'        => '',
				'message'      => '',
				'action_label' => '',
				'action_url'   => '',
			)
		);
		$state = is_array( $state ) ? $state : array();

		return array(
			'allowed'      => ! array_key_exists( 'allowed', $state ) || (bool) $state['allowed'],
			'title'        => sanitize_text_field( (string) ( $state['title'] ?? '' ) ),
			'message'      => sanitize_text_field( (string) ( $state['message'] ?? '' ) ),
			'action_label' => sanitize_text_field( (string) ( $state['action_label'] ?? '' ) ),
			'action_url'   => esc_url_raw( (string) ( $state['action_url'] ?? '' ) ),
		);
	}

	/**
	 * Get settings schema
	 * Schema: http://json-schema.org/draft-04/schema#
	 *
	 * Add your own settings fields here
	 *
	 * @access public
	 *
	 * @since 1.0.0
	 *
	 * @return array settings schema for this plugin.
	 */
	public function get_settings_schema() {
		$setting_properties = apply_filters(
			'wpext_dealpulse_options_properties',
			array(
				/*Settings -> Advanced*/
				'deleteAll' => array(
					'type' => 'boolean',
				),
			),
		);

		return array(
			'type'       => 'object',
			'properties' => $setting_properties,
		);
	}

	/**
	 * Register settings.
	 * Common callback function of rest_api_init and admin_init
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_settings() {
		$defaults = wpext_dealpulse_default_options();

		register_setting(
			'wpext_dealpulse_settings_group',
			WPEXT_DEALPULSE_OPTION_NAME,
			array(
				'type'              => 'object',
				'default'           => $defaults,
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'show_in_rest'      => array(
					'schema' => $this->get_settings_schema(),
				),
			)
		);
	}

	/**
	 * Sanitize the plugin settings option.
	 *
	 * Keeps only the keys declared in the settings schema and casts each
	 * value to the type the schema declares. Unknown keys are dropped.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw option value.
	 * @return array<string, mixed> Sanitized option value.
	 */
	public function sanitize_settings( $value ) {
		$defaults = wpext_dealpulse_default_options();
		$value    = is_array( $value ) ? $value : array();
		$schema   = $this->get_settings_schema();
		$clean    = array();

		foreach ( $schema['properties'] as $key => $property ) {
			if ( ! array_key_exists( $key, $value ) ) {
				if ( array_key_exists( $key, $defaults ) ) {
					$clean[ $key ] = $defaults[ $key ];
				}
				continue;
			}

			$type = isset( $property['type'] ) ? $property['type'] : 'string';

			switch ( $type ) {
				case 'boolean':
					$clean[ $key ] = rest_sanitize_boolean( $value[ $key ] );
					break;
				case 'integer':
					$clean[ $key ] = (int) $value[ $key ];
					break;
				case 'number':
					$clean[ $key ] = (float) $value[ $key ];
					break;
				case 'array':
				case 'object':
					$sanitized     = rest_sanitize_value_from_schema( $value[ $key ], $property, $key );
					$clean[ $key ] = is_wp_error( $sanitized ) ? ( $defaults[ $key ] ?? array() ) : $sanitized;
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value[ $key ] );
					break;
			}
		}

		return $clean;
	}

	/**
	 * Add plugin menu items.
	 *
	 * @access public
	 *
	 * @since 1.0.0
	 * @param string[] $actions     An array of plugin action links. By default this can include
	 *                              'activate', 'deactivate', and 'delete'. With Multisite active
	 *                              This can also include 'network_active' and 'network_only' items.
	 * @param string   $plugin_file Path to the plugin file relative to the plugins directory.
	 * @param array    $plugin_data An array of plugin data. See get_plugin_data()
	 *                              And the {@see 'plugin_row_meta'} filter for the list
	 *                              Of possible values.
	 * @param string   $context     The plugin context. By default this can include 'all',
	 *                              'active', 'inactive', 'recently_activated', 'upgrade',
	 *                              'mustuse', 'dropins', and 'search'.
	 * @return array settings schema for this plugin.
	 */
	public function add_plugin_links( $actions, $plugin_file, $plugin_data, $context ) {
		$actions[] = '<a href="' . esc_url( menu_page_url( $this->menu_info['menu_slug'], false ) ) . '">' . esc_html__( 'Settings', 'dealpulse' ) . '</a>';
		return $actions;
	}
}

if ( ! function_exists( 'wpext_dealpulse_admin' ) ) {
	/**
	 * Return instance of  WPEXT_DEALPULSE_Admin class
	 *
	 * @since 1.0.0
	 *
	 * @return WPEXT_DEALPULSE_Admin
	 */
	function wpext_dealpulse_admin() {//phpcs:ignore
		return WPEXT_DEALPULSE_Admin::get_instance();
	}
}
