<?php
/** Admin integration settings controller. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Integration\IntegrationSettingsService;

final class IntegrationController {
	/** @var IntegrationSettingsService */
	private $settings;

	public function __construct( IntegrationSettingsService $settings ) {
		$this->settings = $settings;
	}

	public function register() {
		register_setting(
			'cepcerto_settings',
			'cepcerto_display_locations',
			array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize_locations' ), 'default' => IntegrationSettingsService::DEFAULT_LOCATIONS )
		);
		register_setting(
			'cepcerto_settings',
			'cepcerto_enabled_carriers',
			array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize_carriers' ), 'default' => IntegrationSettingsService::DEFAULT_CARRIERS )
		);
	}

	public function sanitize_locations( $value ) {
		return $this->settings->locations( $value );
	}

	public function sanitize_carriers( $value ) {
		$sanitized = $this->settings->carriers( $value );
		if ( ! is_array( $value ) || empty( array_intersect( $value, IntegrationSettingsService::DEFAULT_CARRIERS ) ) ) {
			add_settings_error( 'cepcerto_settings', 'cepcerto_carrier_required', __( 'Selecione pelo menos uma transportadora.', 'cepcerto' ) );
		}
		return $sanitized;
	}

	public function render() {
		$model = $this->settings->current();
		$view  = CEPCERTO_PLUGIN_DIR . 'views/admin/integration.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}
}
