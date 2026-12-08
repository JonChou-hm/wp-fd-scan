<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Signal_Resolver {

	public static function resolve( $order_id ) {
		$clicks  = Neuroon_Conversion_Signal_Store::get_clicks( $order_id );
		$source  = Neuroon_Conversion_Signal_Store::last_source();
		$session = Neuroon_Conversion_Session_Channel::read();

		$disagreements = 0;
		foreach ( $session as $product_id => $search_log_id ) {
			if ( ! isset( $clicks[ $product_id ] ) ) {
				$clicks[ $product_id ] = $search_log_id;
				continue;
			}
			if ( $clicks[ $product_id ] !== $search_log_id ) {
				$disagreements++;
			}
		}

		if ( $disagreements > 0 ) {
			Neuroon_Conversion_Metrics::increment( 'signal_channels_disagree' );
			Neuroon_Conversion_Logger::log( 'Signal channels disagree', array( 'order_id' => $order_id, 'conflicts' => $disagreements ), 'warning' );
		}

		if ( null === $source && ! empty( $session ) ) {
			$source = 'session';
		}

		return array(
			'clicks' => $clicks,
			'source' => $source,
		);
	}

	public static function capture_for_order( $order_id, $request_channels = array() ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			Neuroon_Conversion_Consent::capture( $order );
		}

		if ( ! apply_filters( 'neuroon_conversion_tracking_allowed', true, $order_id ) ) {
			return;
		}

		if ( ! $order ) {
			return;
		}

		if ( empty( $request_channels ) ) {
			$request_channels = array( 'post_field' => Neuroon_Conversion_Checkout_Field_Channel::read_from_post() );
		}

		$channels = array(
			'session' => Neuroon_Conversion_Session_Channel::read(),
			'meta'    => Neuroon_Click_Attribution_Codec::decode( (string) $order->get_meta( '_neuroon_clicks_raw' ) ),
		);
		foreach ( $request_channels as $request_channel_name => $request_channel_clicks ) {
			$channels[ $request_channel_name ] = (array) $request_channel_clicks;
		}
		$channels['cookie'] = Neuroon_Conversion_Signal_Store::read_cookie_channel( $order_id );

		$merged        = self::merge_channel_clicks( $channels );
		$union         = $merged['union'];
		$disagreements = $merged['disagreements'];

		if ( $disagreements > 0 ) {
			Neuroon_Conversion_Metrics::increment( 'signal_channels_disagree' );
			Neuroon_Conversion_Logger::log( 'Signal channels disagree', array( 'order_id' => $order_id, 'conflicts' => $disagreements ), 'warning' );
		}

		if ( empty( $union ) ) {
			return;
		}

		$contributing = array();
		foreach ( array_reverse( array_keys( $channels ) ) as $channel_name ) {
			if ( ! empty( $channels[ $channel_name ] ) ) {
				$contributing[] = $channel_name;
			}
		}

		Neuroon_Conversion_Logger::debug( 'Persisting clicks', array( 'order_id' => $order_id, 'entries' => count( $union ), 'sources' => $contributing ) );

		$order->update_meta_data( '_neuroon_clicks_raw', Neuroon_Click_Attribution_Codec::encode( $union ) );
		$order->update_meta_data( '_neuroon_clicks_source', implode( ',', $contributing ) );
		$order->save();

		Neuroon_Conversion_Logger::log( 'Clicks persisted to order meta', array( 'order_id' => $order_id, 'entries' => count( $union ), 'sources' => $contributing ) );
		Neuroon_Conversion_Metrics::increment( 'clicks_persisted' );
	}

	private static function merge_channel_clicks( $channels ) {
		$union         = array();
		$disagreements = 0;
		foreach ( $channels as $channel_clicks ) {
			foreach ( $channel_clicks as $product_id => $search_log_id ) {
				if ( isset( $union[ $product_id ] ) && $union[ $product_id ] !== $search_log_id ) {
					$disagreements++;
				}
				$union[ $product_id ] = $search_log_id;
			}
		}
		return array(
			'union'         => $union,
			'disagreements' => $disagreements,
		);
	}

	public static function decode_transport( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		if ( strlen( $raw ) > Neuroon_Conversion_Tracking::MAX_COOKIE_SIZE * 2 ) {
			return array();
		}

		if ( 1 !== preg_match( '/^(?:[0-9a-f]{2})+$/', $raw ) ) {
			return array();
		}

		$decoded = hex2bin( $raw );
		if ( false === $decoded || strlen( $decoded ) > Neuroon_Conversion_Tracking::MAX_COOKIE_SIZE ) {
			return array();
		}

		return Neuroon_Click_Attribution_Codec::decode( $decoded );
	}
}
