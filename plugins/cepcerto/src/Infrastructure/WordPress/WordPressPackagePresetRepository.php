<?php
/** WordPress options implementation of package preset persistence. */

namespace CepCerto\Infrastructure\WordPress;

use CepCerto\Application\Contracts\PackagePresetRepositoryInterface;

final class WordPressPackagePresetRepository implements PackagePresetRepositoryInterface {
	public function load() {
		$packages = cepcerto_get_option( 'cepcerto_packages', array() );
		return is_array( $packages ) ? array_values( $packages ) : array();
	}

	public function save( array $packages ) {
		cepcerto_update_option( 'cepcerto_packages', array_values( $packages ) );
	}

	public function legacy_default() {
		return array(
			'id'         => 'default',
			'name'       => 'Embalagem padrão',
			'width'      => (float) cepcerto_get_option( 'cepcerto_default_width', 15.2 ),
			'height'     => (float) cepcerto_get_option( 'cepcerto_default_height', 10.5 ),
			'length'     => (float) cepcerto_get_option( 'cepcerto_default_length', 20 ),
			'weight'     => (float) cepcerto_get_option( 'cepcerto_default_weight', 1 ),
			'is_default' => true,
		);
	}

	public function sync_legacy_default( array $package ) {
		cepcerto_update_option( 'cepcerto_default_width', (float) $package['width'] );
		cepcerto_update_option( 'cepcerto_default_height', (float) $package['height'] );
		cepcerto_update_option( 'cepcerto_default_length', (float) $package['length'] );
		cepcerto_update_option( 'cepcerto_default_weight', (float) $package['weight'] );
	}
}
