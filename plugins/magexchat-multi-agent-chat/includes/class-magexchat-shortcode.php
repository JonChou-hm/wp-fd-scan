<?php
/**
 * Whatsapp chat button shortcode class.
 *
 * Handles all functionality related to shortcode.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whatsapp chat button shortcode class.
 *
 * Manages shortcode rendering for WhatsApp chat buttons.
 *
 * @since 1.0.0
 */
class Magexchat_Shortcode {
	/**
	 * Initialize the class and set up shortcode.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_shortcode( 'magexchat_button', array( $this, 'magexchat_button_shortcode' ) );
	}
	/**
	 * Render the WhatsApp chat button shortcode.
	 *
	 * Usage: [magexchat_button id="AGENT_ID"]
	 * Where AGENT_ID is the ID of the WhatsApp Agent post.
	 *
	 * @since 1.0.0
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output for the chat button.
	 */
	public function magexchat_button_shortcode( $atts ) {
		$atts     = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'magexchat_button'
		);
		$output   = '';
		$agent_id = absint( $atts['id'] );
		if ( $agent_id <= 0 ) {
			return '';
		}

		// Verify post exists and is correct post type.
		$agent = get_post( $agent_id );
		if ( ! $agent || 'magex-wa-account' !== $agent->post_type || 'publish' !== $agent->post_status ) {
			return '';
		}

		$is_agent_available       = Magexchat_Agent_Timing::magexchat_is_agent_online_now( $agent_id );
		$is_agent_available_text  = $is_agent_available ? esc_html__( 'Online', 'magexchat-multi-agent-chat' ) : esc_html__( 'Offline', 'magexchat-multi-agent-chat' );
		$is_agent_available_class = $is_agent_available ? 'magexchat-online' : 'magexchat-offline';
		$agent_button_shape       = get_post_meta( $agent_id, 'magexchat_shape', true ) ?? 'square';
		$data                     = array(
			'agent_name'               => get_the_title( $agent_id ),
			'agent_button_label'       => get_post_meta( $agent_id, 'magexchat_label', true ) ?? esc_html__( 'Chat with me', 'magexchat-multi-agent-chat' ),
			'agent_phone'              => get_post_meta( $agent_id, 'magexchat_number', true ),
			'agent_predefined_text'    => get_post_meta( $agent_id, 'magexchat_predefined_text', true ),
			'agent_button_shape'       => get_post_meta( $agent_id, 'magexchat_shape', true ) ?? 'square',
			'agent_avatar'             => get_post_meta( $agent_id, 'magexchat_avatar', true ),
			'agent_offline_text'       => get_post_meta( $agent_id, 'magexchat_offline', true ),
			'is_agent_available'       => $is_agent_available,
			'is_agent_available_text'  => $is_agent_available_text,
			'is_agent_available_class' => $is_agent_available_class,
		);
		ob_start();
		Magexchat_Woocommerce::magexchat_button_style( $data );
		$output = ob_get_clean();
		return $output;
	}
}
