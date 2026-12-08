<?php
/**
 * Reads Forminator's own per-entry HubSpot result metadata.
 *
 * Important limit: this is what Forminator REPORTED about its HubSpot request.
 * It is not an independent confirmation that HubSpot stored the enquiry, that a
 * notification email arrived, or that anybody followed up.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Failure_Alerts_Classifier {

	/** Meta-key prefix observed in Forminator 1.58.4 for each HubSpot connection. */
	const META_PREFIX = 'forminator_addon_hubspot_status-';

	const SENT       = 'sent';
	const FAILED     = 'failed';
	const UNREADABLE = 'unreadable';
	const NO_RECORD  = 'no_record';

	/**
	 * Classify one entry from its HubSpot status meta rows.
	 *
	 * @param array $rows Each row: array( 'meta_key' => string, 'meta_value' => string ).
	 * @return array { state: string, detail: string, connections: int }
	 */
	public static function classify( array $rows ) {
		$connections = 0;
		$failed      = array();
		$unreadable  = 0;

		foreach ( $rows as $row ) {
			$key = isset( $row['meta_key'] ) ? (string) $row['meta_key'] : '';
			if ( 0 !== strpos( $key, self::META_PREFIX ) ) {
				continue;
			}
			++$connections;
			$value   = self::decode( isset( $row['meta_value'] ) ? $row['meta_value'] : '' );
			$is_sent = self::find_key( $value, 'is_sent' );

			if ( null === $is_sent ) {
				++$unreadable;
				continue;
			}
			if ( self::truthy( $is_sent ) ) {
				continue;
			}
			$description = self::find_key( $value, 'description' );
			$failed[]    = is_scalar( $description ) ? self::safe_detail( (string) $description ) : '';
		}

		if ( 0 === $connections ) {
			return array(
				'state'       => self::NO_RECORD,
				'detail'      => '',
				'connections' => 0,
			);
		}
		if ( $failed ) {
			$detail = implode( ' | ', array_filter( $failed ) );
			return array(
				'state'       => self::FAILED,
				'detail'      => self::safe_detail( $detail ),
				'connections' => $connections,
			);
		}
		if ( $unreadable ) {
			return array(
				'state'       => self::UNREADABLE,
				'detail'      => '',
				'connections' => $connections,
			);
		}
		return array(
			'state'       => self::SENT,
			'detail'      => '',
			'connections' => $connections,
		);
	}

	/**
	 * Decode serialized meta without ever instantiating PHP objects.
	 *
	 * @param mixed $raw Raw meta value.
	 * @return mixed
	 */
	public static function decode( $raw ) {
		if ( ! is_string( $raw ) ) {
			return $raw;
		}
		$trimmed = trim( $raw );
		if ( '' === $trimmed ) {
			return null;
		}
		if ( is_serialized( $trimmed ) ) {
			// Malformed third-party meta must not emit notices; objects are never instantiated.
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
			$value = @unserialize( $trimmed, array( 'allowed_classes' => false ) );
			return ( false === $value && 'b:0;' !== $trimmed ) ? null : $value;
		}
		$json = json_decode( $trimmed, true );
		return ( JSON_ERROR_NONE === json_last_error() ) ? $json : null;
	}

	/**
	 * Depth-limited search for a key in nested arrays.
	 *
	 * @param mixed  $value Decoded value.
	 * @param string $key   Key to find.
	 * @param int    $depth Remaining depth.
	 * @return mixed|null
	 */
	private static function find_key( $value, $key, $depth = 4 ) {
		if ( ! is_array( $value ) || $depth < 0 ) {
			return null;
		}
		if ( array_key_exists( $key, $value ) ) {
			return $value[ $key ];
		}
		foreach ( $value as $child ) {
			$found = self::find_key( $child, $key, $depth - 1 );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function truthy( $value ) {
		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	/**
	 * Short, tag-free error text with email addresses and phone-like numbers redacted, safe for alert emails.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function safe_detail( $text ) {
		$text = wp_strip_all_tags( $text );
		$text = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email removed]', $text );
		$text = preg_replace( '/\+?\d[\d\s().\-]{6,}\d/', '[number removed]', $text );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_strlen( $text ) > 160 ? mb_substr( $text, 0, 157 ) . '...' : $text;
		}
		return strlen( $text ) > 160 ? substr( $text, 0, 157 ) . '...' : $text;
	}
}
