<?php
/**
 * Plugin settings.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores explicit exposure choices.
 */
final class Settings {
	/**
	 * Option name.
	 */
	const OPTION = 'modelgain_event_abilities_settings';

	/**
	 * Return all settings with safe defaults.
	 *
	 * @return array<string,bool>
	 */
	public function all() {
		$value = get_option( self::OPTION, array() );
		$value = is_array( $value ) ? $value : array();

		return array(
			'external_exposure' => ! empty( $value['external_exposure'] ),
		);
	}

	/**
	 * Whether REST/MCP/public clients may discover the abilities.
	 *
	 * @return bool
	 */
	public function external_exposure_enabled() {
		$settings = $this->all();
		return $settings['external_exposure'];
	}

	/**
	 * Sanitize Settings API input.
	 *
	 * @param mixed $value Raw option value.
	 * @return array<string,bool>
	 */
	public function sanitize( $value ) {
		$value = is_array( $value ) ? $value : array();

		return array(
			'external_exposure' => ! empty( $value['external_exposure'] ),
		);
	}
}
