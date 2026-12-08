<?php
/** Integration settings rules. */

namespace CepCerto\Application\Integration;

use CepCerto\Application\Contracts\IntegrationSettingsRepositoryInterface;

final class IntegrationSettingsService {
	const DEFAULT_LOCATIONS = array( 'product', 'checkout' );
	const DEFAULT_CARRIERS = array( 'correios', 'jadlog', 'loggi' );

	/** @var IntegrationSettingsRepositoryInterface */
	private $settings;

	public function __construct( IntegrationSettingsRepositoryInterface $settings ) {
		$this->settings = $settings;
	}

	/** @return array{display_locations:array,enabled_carriers:array} */
	public function current() {
		$locations = $this->settings->get( 'cepcerto_display_locations', self::DEFAULT_LOCATIONS );
		$carriers  = $this->settings->get( 'cepcerto_enabled_carriers', self::DEFAULT_CARRIERS );
		return array(
			'display_locations' => $this->locations( $locations ),
			'enabled_carriers' => $this->carriers( $carriers, self::DEFAULT_CARRIERS ),
		);
	}

	public function locations( $value ) {
		$value = is_array( $value ) ? array_values( array_unique( array_intersect( $value, array( 'product', 'checkout' ) ) ) ) : array();
		if ( ! in_array( 'checkout', $value, true ) ) {
			$value[] = 'checkout';
		}
		return $value;
	}

	public function carriers( $value, $fallback = array( 'correios' ) ) {
		$value = is_array( $value ) ? array_values( array_unique( array_intersect( $value, self::DEFAULT_CARRIERS ) ) ) : array();
		return empty( $value ) ? array_values( (array) $fallback ) : $value;
	}
}
