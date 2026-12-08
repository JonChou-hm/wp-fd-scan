<?php
/**
 * WhatsApp Agent Custom Post Type Manager.
 *
 * Handles registration and configuration of the custom post type
 * used to manage WhatsApp support agents inside the WordPress admin.
 *
 * This class is responsible only for post type registration and
 * related lifecycle hooks. It does not handle rendering or data storage.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes/Post_Type
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Magexchat_Agent_Manager
 *
 * Registers and manages the WhatsApp Agent custom post type.
 *
 * The custom post type is used internally by the plugin to store
 * agent configuration such as availability, greeting messages,
 * and display settings.
 *
 * @since 1.0.0
 */
class Magexchat_Agent_Manager {

	/**
	 * Register the WhatsApp Agent custom post type.
	 *
	 * Registers the `magex-wa-account` post type with restricted visibility.
	 * This post type is intended for internal plugin use only and is
	 * accessible via the WordPress admin UI.
	 *
	 * Developers can modify the post type arguments using the
	 * `magexchat_agent_post_type_args` filter.
	 *
	 * Fires the `magexchat_agent_post_type_registered` action after
	 * successful registration.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function magexchat_register_agent_post_type() {

		// Labels used in the WordPress admin UI.
		$labels = array(
			'name'          => esc_html__( 'All WA Agents', 'magexchat-multi-agent-chat' ),
			'singular_name' => esc_html__( 'WA Agent', 'magexchat-multi-agent-chat' ),
			'add_new'       => esc_html__( 'Add New WA Agent', 'magexchat-multi-agent-chat' ),
			'add_new_item'  => esc_html__( 'Add New WA Agent', 'magexchat-multi-agent-chat' ),
			'edit_item'     => esc_html__( 'Edit WA Agent', 'magexchat-multi-agent-chat' ),
			'new_item'      => esc_html__( 'New WA Agent', 'magexchat-multi-agent-chat' ),
			'view_item'     => esc_html__( 'View WA Agent', 'magexchat-multi-agent-chat' ),
			'search_items'  => esc_html__( 'Search WA Agents', 'magexchat-multi-agent-chat' ),
			'menu_name'     => esc_html__( 'All WA Agents', 'magexchat-multi-agent-chat' ),
		);

		// Core post type arguments.
		$args = array(
			'labels'            => $labels,
			'public'            => false,
			'show_ui'           => true,
			'show_in_admin_bar' => false,
			'show_in_menu'      => 'magexchat-all-wa-agents',
			'menu_icon'         => 'dashicons-whatsapp',
			'supports'          => array( 'title' ),
			'capability_type'   => 'post',
		);

		/**
		 * Filter the WhatsApp Agent post type registration arguments.
		 *
		 * Allows developers to modify the post type configuration,
		 * such as adding REST API support, custom capabilities,
		 * or additional supported features.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args Post type arguments.
		 */
		$args = apply_filters( 'magexchat_agent_post_type_args', $args );

		// Register the custom post type.
		register_post_type( 'magex-wa-account', $args );

		/**
		 * Fires after the WhatsApp Agent post type has been registered.
		 *
		 * Useful for attaching taxonomies, custom capabilities,
		 * or performing post-registration setup.
		 *
		 * @since 1.0.0
		 */
		do_action( 'magexchat_agent_post_type_registered' );
	}
}
