<?php
/**
 * Signed server-side quiz selection shared with Pro attempt validation.
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issues and verifies an opaque proof of the exact scorable selection rendered.
 *
 * The token contains only question IDs and their canonical positions. Essay
 * questions are deliberately excluded because they are never submitted to the
 * scoring/persistence path.
 */
final class AttemptSelection {

	/** Token format version. */
	const TOKEN_VERSION = 1;

	/** Maximum scorable questions accepted in one attempt. */
	const MAX_QUESTIONS = 200;

	/** Maximum canonical position supported by group conditions. */
	const MAX_POSITION = 10000;

	/** Maximum encoded token length accepted during verification. */
	const MAX_TOKEN_LENGTH = 32768;

	/**
	 * Sign the exact choice-question selection produced by Free.
	 *
	 * @param int   $quiz_set_id Quiz set ID.
	 * @param array $questions   Normalized questions after sampling/shuffling.
	 * @return string Empty when there are no scorable questions or input is invalid.
	 */
	public static function issue( $quiz_set_id, $questions ) {
		$quiz_set_id = absint( $quiz_set_id );
		$selection   = self::normalize_questions( $questions );
		if ( $quiz_set_id <= 0 || empty( $selection ) ) {
			return '';
		}

		$payload = wp_json_encode(
			array(
				'v'         => self::TOKEN_VERSION,
				'set'       => $quiz_set_id,
				'questions' => $selection,
			),
			JSON_UNESCAPED_SLASHES
		);
		if ( ! is_string( $payload ) || '' === $payload ) {
			return '';
		}

		$encoded = self::base64url_encode( $payload );
		$mac     = hash_hmac( 'sha256', $encoded, wp_salt( 'nonce' ) );
		return $encoded . '.' . $mac;
	}

	/**
	 * Verify and decode a server-issued selection token.
	 *
	 * @param int    $quiz_set_id Expected quiz set ID.
	 * @param string $token       Opaque token from issue().
	 * @return array<int,array{id:int,position:int}>|null
	 */
	public static function verify( $quiz_set_id, $token ) {
		$quiz_set_id = absint( $quiz_set_id );
		$token       = trim( (string) $token );
		if ( $quiz_set_id <= 0 || '' === $token || strlen( $token ) > self::MAX_TOKEN_LENGTH ) {
			return null;
		}

		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]+\z/D', $parts[0] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $parts[1] ) ) {
			return null;
		}

		$expected_mac = hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) );
		if ( ! hash_equals( $expected_mac, $parts[1] ) ) {
			return null;
		}

		$decoded = self::base64url_decode( $parts[0] );
		if ( null === $decoded ) {
			return null;
		}
		$payload = json_decode( $decoded, true );
		if (
			! is_array( $payload )
			|| self::TOKEN_VERSION !== (int) ( $payload['v'] ?? 0 )
			|| $quiz_set_id !== (int) ( $payload['set'] ?? 0 )
		) {
			return null;
		}

		return self::normalize_signed_selection( $payload['questions'] ?? null );
	}

	/** Normalize rendered questions while excluding essays. */
	private static function normalize_questions( $questions ) {
		if ( ! is_array( $questions ) ) {
			return array();
		}

		$selection     = array();
		$used_ids      = array();
		$used_positions = array();
		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) || 'essay' === (string) ( $question['type'] ?? 'choice' ) ) {
				continue;
			}
			$id       = absint( $question['id'] ?? 0 );
			$position = absint( $question['position'] ?? 0 );
			if (
				$id <= 0
				|| $position <= 0
				|| $position > self::MAX_POSITION
				|| isset( $used_ids[ $id ] )
				|| isset( $used_positions[ $position ] )
			) {
				return array();
			}
			$used_ids[ $id ]            = true;
			$used_positions[ $position ] = true;
			$selection[] = array( 'id' => $id, 'position' => $position );
			if ( count( $selection ) > self::MAX_QUESTIONS ) {
				return array();
			}
		}
		return $selection;
	}

	/** Validate the decoded, signed list without silently dropping rows. */
	private static function normalize_signed_selection( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) || count( $raw ) > self::MAX_QUESTIONS ) {
			return null;
		}

		$selection      = array();
		$used_ids       = array();
		$used_positions = array();
		foreach ( $raw as $question ) {
			if ( ! is_array( $question ) ) {
				return null;
			}
			$id       = absint( $question['id'] ?? 0 );
			$position = absint( $question['position'] ?? 0 );
			if (
				$id <= 0
				|| $position <= 0
				|| $position > self::MAX_POSITION
				|| isset( $used_ids[ $id ] )
				|| isset( $used_positions[ $position ] )
			) {
				return null;
			}
			$used_ids[ $id ]             = true;
			$used_positions[ $position ] = true;
			$selection[] = array( 'id' => $id, 'position' => $position );
		}
		return $selection;
	}

	/** Base64url without padding. */
	private static function base64url_encode( $value ) {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/** Strict base64url decoding. */
	private static function base64url_decode( $value ) {
		$padding = strlen( $value ) % 4;
		if ( $padding ) {
			$value .= str_repeat( '=', 4 - $padding );
		}
		$decoded = base64_decode( strtr( $value, '-_', '+/' ), true );
		return false === $decoded ? null : $decoded;
	}
}
