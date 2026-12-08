<?php
/**
 * WooCommerce settings page implementation.
 *
 * @package DevlinGeoPulse\Admin
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Admin;

defined( 'ABSPATH' ) || exit;

final class SettingsPage extends \WC_Settings_Page {

	public function __construct() {
		$this->id    = 'devlin_geo_pulse';
		$this->label = __( 'Devlin Geo Pulse', 'devlin-geo-pulse' );

		parent::__construct();
	}

	/**
	 * Get settings fields for this tab.
	 *
	 * @return array<array<string, mixed>>
	 */
	public function get_settings(): array {
		$settings = array(
			array(
				'title' => __( 'Devlin Geo Pulse', 'devlin-geo-pulse' ),
				'type'  => 'title',
				'desc'  => __( 'Track anonymous live storefront presence by country without storing visitor history.', 'devlin-geo-pulse' ),
				'id'    => 'devlin_geo_pulse_general',
			),
			array(
				'title'   => __( 'Enable Tracking', 'devlin-geo-pulse' ),
				'id'      => 'devlin_geo_pulse_enable',
				'type'    => 'checkbox',
				'default' => 'yes',
				'desc'    => __( 'Enable anonymous live visitor presence tracking on the storefront.', 'devlin-geo-pulse' ),
			),
			array(
				'title'             => __( 'Heartbeat Interval', 'devlin-geo-pulse' ),
				'id'                => 'devlin_geo_pulse_heartbeat_interval',
				'type'              => 'number',
				'default'           => 15,
				'css'               => 'width: 100px;',
				'custom_attributes' => array(
					'min'  => '10',
					'max'  => '60',
					'step' => '5',
				),
				'desc_tip'          => true,
				'desc'              => __( 'How often the storefront sends an anonymous heartbeat, in seconds.', 'devlin-geo-pulse' ),
			),
			array(
				'title'    => __( 'Privacy Notice Copy', 'devlin-geo-pulse' ),
				'id'       => 'devlin_geo_pulse_privacy_notice',
				'type'     => 'textarea',
				'default'  => __( 'This store uses a real-time visitor presence tool that shows how many visitors are currently active and the country they are visiting from at a coarse level. No personally identifiable information, IP addresses, or persistent visit history are stored.', 'devlin-geo-pulse' ),
				'desc_tip' => true,
				'desc'     => __( 'Optional disclosure text you can reuse in your privacy policy or consent messaging.', 'devlin-geo-pulse' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'devlin_geo_pulse_general',
			),
		);

		return apply_filters( 'devlin_geo_pulse_settings', $settings );
	}
}
