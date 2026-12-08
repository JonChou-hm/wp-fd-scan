<?php
/** Cached adapter for the current tracking API. */

namespace CepCerto\Infrastructure\Legacy;

use CepCerto\Application\Contracts\TrackingGatewayInterface;

final class LegacyTrackingGateway implements TrackingGatewayInterface {
	public function find( $tracking_code ) {
		$code = (string) $tracking_code;
		$key  = 'cepcerto_track_' . md5( $code );
		$cached = get_transient( $key );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}
		if ( ! class_exists( 'CEPCERTO_Api' ) ) {
			return null;
		}
		$result = ( new \CEPCERTO_Api() )->rastreio( $code );
		if ( is_wp_error( $result ) || ! is_array( $result ) ) {
			return null;
		}
		set_transient( $key, $result, 15 * MINUTE_IN_SECONDS );
		return $result;
	}

	public function public_url( $tracking_code ) {
		return \CEPCERTO_Api::URL_RASTREIO_ENCOMENDA . rawurlencode( (string) $tracking_code );
	}
}
