<?php
/**
 * Webchat script injection.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Webchat
 */
class Batimo_Webchat {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_footer', array( $this, 'inject_script' ) );
	}

	/**
	 * Inject the webchat script into the footer if enabled.
	 */
	public function inject_script() {
		// Only on the frontend, not admin.
		if ( is_admin() ) {
			return;
		}

		// Must be connected.
		if ( ! Batimo_Connection::is_connected() ) {
			return;
		}

		// Must be enabled.
		if ( '1' !== get_option( 'batimo_webchat_enabled', '0' ) ) {
			return;
		}

		$channel_id = get_option( 'batimo_selected_channel', '' );
		if ( empty( $channel_id ) ) {
			return;
		}

		$script = Batimo_Api::get_webchat_script( $channel_id );

		// Fail silently — never break the site.
		if ( is_wp_error( $script ) || empty( $script ) ) {
			return;
		}

		// Output the <script> tag from the Batimo API using a strict allowlist.
		echo wp_kses(
			$script,
			array(
				'script' => array(
					'src'   => true,
					'id'    => true,
					'type'  => true,
					'async' => true,
					'defer' => true,
					'nonce' => true,
				),
			)
		);
	}
}
