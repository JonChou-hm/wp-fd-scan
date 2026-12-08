<?php
/**
 * General plugin functionality class.
 *
 * Handles admin assets enqueuing and menu registration.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General plugin functionality class.
 *
 * Manages admin assets and menu registration.
 *
 * @since 1.0.0
 */
class Magexchat_General {
	/**
	 * Floating widget settings page instance.
	 *
	 * @since 1.0.0
	 * @var Magexchat_Floating_Widget_Settings
	 */
	private $floating_widget_page;
	/**
	 * General settings page instance.
	 *
	 * @since 1.0.0
	 * @var Magexchat_Settings
	 */
	private $general_settings_page;

	/**
	 * Admin page hook suffixes for this plugin.
	 *
	 * Populated after add_menu_page / add_submenu_page calls.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $plugin_page_hooks = array();

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		Magexchat_Floating_Widget_Settings $floating_widget_page,
		Magexchat_Settings $general_settings_page
	) {

		$this->floating_widget_page  = $floating_widget_page;
		$this->general_settings_page = $general_settings_page;

		add_action( 'admin_enqueue_scripts', array( $this, 'magexchat_enqueue_admin_assets' ) );
		add_action( 'admin_menu', array( $this, 'magexchat_register_settings_page_menu' ) );
		add_filter( 'enter_title_here', array( $this, 'magexchat_change_cpt_title_placeholder' ), 10, 2 );
	}

	/**
	 * Enqueue admin assets (scripts and styles).
	 *
	 * Loads all necessary JavaScript and CSS files for the admin area,
	 * including jQuery UI, Select2, and custom admin scripts.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_enqueue_admin_assets( $hook ) {

		if ( ! $this->magexchat_is_plugin_page( $hook ) ) {
			return;
		}

		// jQuery.
		wp_enqueue_media();

		// jQuery UI and Sortable.
		wp_enqueue_script( 'jquery-ui-sortable' );

		// Select2 for agent search.
		wp_enqueue_script( 'magexchat-select2-js', MAGEXCHAT_PLUGIN_URL . 'assets/js/vendor/select2/select2.min.js', array( 'jquery' ), '4.1.0', true );
		wp_enqueue_style( 'magexchat-select2-css', MAGEXCHAT_PLUGIN_URL . 'assets/css/vendor/select2/select2.min.css', array(), '4.1.0' );

		// Custom admin JS and CSS.
		wp_enqueue_script( 'magexchat-admin', MAGEXCHAT_PLUGIN_URL . 'assets/js/admin/magexchat-admin.js', array( 'jquery', 'jquery-ui-sortable' ), MAGEXCHAT_VERSION, true );
		wp_localize_script(
			'magexchat-admin',
			'magexchat_admin_ajax',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'magexchat_agent_search' ),
				'strings'  => array(
					'no_agents_found'    => esc_html__( 'No agents found.', 'magexchat-multi-agent-chat' ),
					'error_searching'    => esc_html__( 'Error searching agents.', 'magexchat-multi-agent-chat' ),
					'remove'             => esc_html__( 'Remove', 'magexchat-multi-agent-chat' ),
					'select_icon'        => esc_html__( 'Select Icon', 'magexchat-multi-agent-chat' ),
					'use_icon'           => esc_html__( 'Use this icon', 'magexchat-multi-agent-chat' ),
					'start_time'         => esc_html__( 'Start Time', 'magexchat-multi-agent-chat' ),
					'end_time'           => esc_html__( 'End Time', 'magexchat-multi-agent-chat' ),
					'select_avatar'      => esc_html__( 'Select Agent Icon', 'magexchat-multi-agent-chat' ),
					'use_image'          => esc_html__( 'Use this image', 'magexchat-multi-agent-chat' ),
					'no_agents_selected' => esc_html__( 'No agents selected', 'magexchat-multi-agent-chat' ),
				),
			)
		);

		wp_enqueue_style( 'magexchat-admin-css', MAGEXCHAT_PLUGIN_URL . 'assets/css/admin/magexchat-admin.css', array(), MAGEXCHAT_VERSION );
	}

	/**
	 * Register admin menu pages.
	 *
	 * Creates the main menu and submenu pages for the plugin,
	 * including agent management and settings pages.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_register_settings_page_menu() {

		$this->plugin_page_hooks[] = add_menu_page(
			esc_html__( 'Magexchat', 'magexchat-multi-agent-chat' ),
			esc_html__( 'Magexchat', 'magexchat-multi-agent-chat' ),
			'manage_options',
			'magexchat-all-wa-agents',
			'',
			'dashicons-whatsapp',
			26
		);
		add_submenu_page(
			'magexchat-all-wa-agents',
			esc_html__( 'Add New Agent', 'magexchat-multi-agent-chat' ),
			esc_html__( 'Add New Agent', 'magexchat-multi-agent-chat' ),
			'manage_options',
			'post-new.php?post_type=magex-wa-account'
		);

		$this->plugin_page_hooks[] = add_submenu_page(
			'magexchat-all-wa-agents',
			esc_html__( 'Floating Widget Settings', 'magexchat-multi-agent-chat' ),
			esc_html__( 'Floating Widget', 'magexchat-multi-agent-chat' ),
			'manage_options',
			'magexchat-floating-widget',
			array( $this->floating_widget_page, 'magexchat_render_floating_widget' )
		);
		$this->plugin_page_hooks[] = add_submenu_page(
			'magexchat-all-wa-agents',
			esc_html__( 'Settings', 'magexchat-multi-agent-chat' ),
			esc_html__( 'Settings', 'magexchat-multi-agent-chat' ),
			'manage_options',
			'magexchat-settings',
			array( $this->general_settings_page, 'magexchat_render_settings_page' )
		);
	}

	/**
	 * Sanitize array.
	 *
	 * @since 1.0.0
	 * @param array $input Input array.
	 * @return array Sanitized array.
	 */
	public static function magexchat_sanitize_array( $input ) {
		foreach ( $input as $key => $value ) {
			if ( is_array( $value ) ) {
				$input[ $key ] = self::magexchat_sanitize_array( $value );
			} else {
				$input[ $key ] = sanitize_text_field( $value );
			}
		}
		return $input;
	}


	/**
	 * Change the default title placeholder.
	 *
	 * @since 1.0.0
	 * @param string $title The default title placeholder.
	 * @return string The modified title placeholder.
	 */
	public function magexchat_change_cpt_title_placeholder( $title, $post ) {
		if ( isset( $post->post_type ) && 'magex-wa-account' === $post->post_type ) {
			$title = __( 'Enter Agent Name', 'magexchat-multi-agent-chat' );
		}
		return $title;
	}

	/**
	 * Check if the current admin page belongs to this plugin.
	 *
	 * Used to conditionally load assets only on relevant pages.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook suffix.
	 * @return bool True if it's a plugin page, false otherwise.
	 */
	private function magexchat_is_plugin_page( $hook ) {
		// Case 1: plugin settings pages registered via add_menu/submenu_page.
		if ( in_array( $hook, $this->plugin_page_hooks, true ) ) {
			return true;
		}
		// Cases 2 & 3: CPT list table and add/edit screens.
		$screen = get_current_screen();
		if ( $screen && 'magex-wa-account' === $screen->post_type ) {
			return true;
		}
		return false;
	}
}
