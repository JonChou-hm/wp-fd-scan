<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes feature map for extension plugins.
 */
class Exatio_Catalog_Audit_Feature_Flags {

	/**
	 * Returns normalized feature map.
	 *
	 * Extensions may add their own keys via the filter.
	 *
	 * @return array<string,bool>
	 */
	public function get_feature_map() {
		$features = array(
			'history'      => true,
			'guided_fixes' => true,
		);

		$features = apply_filters( 'exatio_catalog_audit_feature_map', $features );

		if ( ! is_array( $features ) ) {
			return array();
		}

		foreach ( $features as $key => $enabled ) {
			$features[ $key ] = (bool) $enabled;
		}

		return $features;
	}
}
