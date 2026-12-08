<?php
/**
 * WordPress privacy tools: policy text, personal data exporter and eraser.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy integration.
 */
class Magna_WSC_Privacy {

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you use the chat on our website, we store your messages and, if you give them, your name, email address and phone number, plus the address of the page you started the chat on. We use them only to answer you. If you leave an email address, we may send our replies to it.', 'magna-website-chat' ) . '</p>'
			. '<p>' . esc_html__( 'Your browser keeps a random conversation code in local storage so you can see our replies when you come back. It is not a cookie and is not used for tracking. To stop spam, your IP address is turned into a one-way code and kept for 10 minutes. It is not stored with your messages.', 'magna-website-chat' ) . '</p>';
		wp_add_privacy_policy_content( 'Magna Website Chat', wp_kses_post( $text ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['magna-website-chat'] = array(
			'exporter_friendly_name' => __( 'Website Chat conversations', 'magna-website-chat' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['magna-website-chat'] = array(
			'eraser_friendly_name' => __( 'Website Chat conversations', 'magna-website-chat' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports conversations for one email address.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function export( $email ) {
		$items = array();
		foreach ( Magna_WSC_DB::by_email( $email ) as $thread ) {
			$lines = array();
			foreach ( Magna_WSC_DB::messages( (int) $thread['id'] ) as $msg ) {
				$lines[] = $msg['created_at'] . ' UTC [' . $msg['sender'] . '] ' . $msg['body'];
			}
			$items[] = array(
				'group_id'    => 'magna-website-chat',
				'group_label' => __( 'Chat conversations', 'magna-website-chat' ),
				'item_id'     => 'magna-wsc-' . $thread['id'],
				'data'        => array(
					array(
						'name'  => __( 'Started', 'magna-website-chat' ),
						'value' => $thread['created_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Name', 'magna-website-chat' ),
						'value' => $thread['name'],
					),
					array(
						'name'  => __( 'Phone', 'magna-website-chat' ),
						'value' => $thread['phone'],
					),
					array(
						'name'  => __( 'Page', 'magna-website-chat' ),
						'value' => $thread['page_url'],
					),
					array(
						'name'  => __( 'Messages', 'magna-website-chat' ),
						'value' => implode( "\n", $lines ),
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erases conversations for one email address.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function erase( $email ) {
		$removed = false;
		foreach ( Magna_WSC_DB::by_email( $email ) as $thread ) {
			$removed = Magna_WSC_DB::erase_thread( (int) $thread['id'] ) || $removed;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
