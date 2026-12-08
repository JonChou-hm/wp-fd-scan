<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Log_Messages {

	const DEBUG_PREFIX = '[DEBUG] ';

	public static function inventory() {
		return array_keys( self::table() );
	}

	public static function translate( $stored ) {
		$message = (string) $stored;
		$prefix  = '';

		if ( 0 === strpos( $message, self::DEBUG_PREFIX ) ) {
			$prefix  = self::DEBUG_PREFIX;
			$message = substr( $message, strlen( self::DEBUG_PREFIX ) );
		}

		$table = self::table();

		return $prefix . ( isset( $table[ $message ] ) ? $table[ $message ] : $message );
	}

	private static function table() {
		return array(
			'Order not countable yet, deferring'                       => __( 'Order not countable yet, deferring', 'neuroon-search' ),
			'track_conversion entry'                                   => __( 'track_conversion entry', 'neuroon-search' ),
			'No cookie'                                                => __( 'No cookie', 'neuroon-search' ),
			'No matching items'                                        => __( 'No matching items', 'neuroon-search' ),
			'Tracked'                                                  => __( 'Tracked', 'neuroon-search' ),
			'Checkout field payload invalid'                           => __( 'Checkout field payload invalid', 'neuroon-search' ),
			'Checkout field received'                                  => __( 'Checkout field received', 'neuroon-search' ),
			'Signal channels disagree'                                 => __( 'Signal channels disagree', 'neuroon-search' ),
			'Persisting clicks'                                        => __( 'Persisting clicks', 'neuroon-search' ),
			'Clicks persisted to order meta'                           => __( 'Clicks persisted to order meta', 'neuroon-search' ),
			'Store API extension payload invalid'                      => __( 'Store API extension payload invalid', 'neuroon-search' ),
			'Store API extension received'                             => __( 'Store API extension received', 'neuroon-search' ),
			'Retry attempt'                                            => __( 'Retry attempt', 'neuroon-search' ),
			'Retry succeeded'                                          => __( 'Retry succeeded', 'neuroon-search' ),
			'Order not found on retry'                                 => __( 'Order not found on retry', 'neuroon-search' ),
			'Order no longer countable on retry, dropping'             => __( 'Order no longer countable on retry, dropping', 'neuroon-search' ),
			'Giving up (too many retries)'                             => __( 'Giving up (too many retries)', 'neuroon-search' ),
			'Giving up'                                                => __( 'Giving up', 'neuroon-search' ),
			'Replayed failed conversion'                               => __( 'Replayed failed conversion', 'neuroon-search' ),
			'Retry scheduled'                                          => __( 'Retry scheduled', 'neuroon-search' ),
			'Session snapshot skipped'                                 => __( 'Session snapshot skipped', 'neuroon-search' ),
			'Session snapshot written'                                 => __( 'Session snapshot written', 'neuroon-search' ),
			'Missing credentials'                                      => __( 'Missing credentials', 'neuroon-search' ),
			'API request'                                              => __( 'API request', 'neuroon-search' ),
			'API error'                                                => __( 'API error', 'neuroon-search' ),
			'API HTTP error'                                           => __( 'API HTTP error', 'neuroon-search' ),
			'API response unreadable'                                  => __( 'API response unreadable', 'neuroon-search' ),
			'Partially attributed'                                     => __( 'Partially attributed', 'neuroon-search' ),
			'Cookie clear deferred, attribution not secured yet'       => __( 'Cookie clear deferred, attribution not secured yet', 'neuroon-search' ),
			'Cookie cleared'                                           => __( 'Cookie cleared', 'neuroon-search' ),
			'Cookie rewritten, attributed entries removed'             => __( 'Cookie rewritten, attributed entries removed', 'neuroon-search' ),
			'Cookie too large, not persisting'                         => __( 'Cookie too large, not persisting', 'neuroon-search' ),
			'Cookie has invalid/empty payload after sanitization, not persisting' => __( 'Cookie has invalid/empty payload after sanitization, not persisting', 'neuroon-search' ),
			'Using order meta fallback (cookie lost in redirect)'      => __( 'Using order meta fallback (cookie lost in redirect)', 'neuroon-search' ),
			'Cookie too large'                                         => __( 'Cookie too large', 'neuroon-search' ),
			'Cookie decode failed'                                     => __( 'Cookie decode failed', 'neuroon-search' ),
			'Cookie decoded'                                           => __( 'Cookie decoded', 'neuroon-search' ),
			'Item matched'                                             => __( 'Item matched', 'neuroon-search' ),
			'Item matched via sibling variation'                       => __( 'Item matched via sibling variation', 'neuroon-search' ),
		);
	}
}
