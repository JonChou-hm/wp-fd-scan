<?php
namespace Academy\Ajax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Classes\AbstractAjaxHandler;
use Academy\StoreLicense;

class UsageSharing extends AbstractAjaxHandler {
	public function __construct() {
		$this->actions = array(
			'save_usage_sharing' => array(
				'callback'   => array( $this, 'save_usage_sharing' ),
				'capability' => 'manage_options',
				'payload'    => array(
					'allow' => 'boolean',
				),
			),
		);
	}

	public function save_usage_sharing( $payload_data ) {
		if ( ! isset( $payload_data['allow'] ) || ! StoreLicense::set_usage_sharing( (bool) $payload_data['allow'] ) ) {
			wp_send_json_error( esc_html__( 'Your choice could not be saved.', 'academy' ), 400 );
		}

		wp_send_json_success();
	}
}
