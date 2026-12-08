<?php
/**
 * AI referral detection.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a Referer header or utm_source value to an AI source id. Pure PHP apart from wp_parse_url().
 *
 * Counts are a lower bound: many clicks from AI assistants carry no referrer at all.
 */
final class Referral_Detector {

	/**
	 * Longest Referer value inspected.
	 */
	const MAX_REFERER_LENGTH = 2048;

	/**
	 * Allowed host => source id.
	 *
	 * @var array
	 */
	private $hosts = array();

	/**
	 * Allowed utm_source (lower case) => source id.
	 *
	 * @var array
	 */
	private $utm_sources = array();

	/**
	 * Builds the detector from registry entries.
	 *
	 * @param array $referrers Registry entries (see data/ai-referrers.php).
	 */
	public function __construct( array $referrers ) {
		foreach ( $referrers as $entry ) {
			if ( ! isset( $entry['id'] ) ) {
				continue;
			}
			foreach ( (array) ( $entry['hosts'] ?? array() ) as $host ) {
				$this->hosts[ strtolower( (string) $host ) ] = $entry['id'];
			}
			foreach ( (array) ( $entry['utm_sources'] ?? array() ) as $utm ) {
				$this->utm_sources[ strtolower( (string) $utm ) ] = $entry['id'];
			}
		}
	}

	/**
	 * The allowlists, for the front-end beacon script.
	 *
	 * @return array { hosts: array<string,string>, utm: array<string,string> }
	 */
	public function allowlist() {
		return array(
			'hosts' => $this->hosts,
			'utm'   => $this->utm_sources,
		);
	}

	/**
	 * Matches the referrer host first, then utm_source.
	 *
	 * @param mixed $referer    Raw Referer header.
	 * @param mixed $utm_source Raw utm_source query value.
	 * @return array|null { source_id: string, match_type: 'referrer'|'utm' } or null.
	 */
	public function match( $referer, $utm_source ) {
		$id = $this->match_host( $referer );
		if ( null !== $id ) {
			return array(
				'source_id'  => $id,
				'match_type' => 'referrer',
			);
		}

		$id = $this->match_utm( $utm_source );
		if ( null !== $id ) {
			return array(
				'source_id'  => $id,
				'match_type' => 'utm',
			);
		}

		return null;
	}

	/**
	 * Host match: exact host or a real subdomain, never a substring.
	 *
	 * @param mixed $referer Raw Referer header.
	 * @return string|null
	 */
	private function match_host( $referer ) {
		if ( ! is_string( $referer ) || '' === $referer || strlen( $referer ) > self::MAX_REFERER_LENGTH ) {
			return null;
		}

		$scheme = wp_parse_url( $referer, PHP_URL_SCHEME );
		$host   = wp_parse_url( $referer, PHP_URL_HOST );
		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) || ! is_string( $host ) ) {
			return null;
		}

		$host = rtrim( strtolower( $host ), '.' );
		foreach ( $this->hosts as $allowed => $id ) {
			$suffix = '.' . $allowed;
			if ( $host === $allowed || substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return $id;
			}
		}

		return null;
	}

	/**
	 * Exact utm_source match, case-insensitive.
	 *
	 * @param mixed $utm_source Raw utm_source value.
	 * @return string|null
	 */
	private function match_utm( $utm_source ) {
		if ( ! is_string( $utm_source ) || '' === $utm_source || strlen( $utm_source ) > 100 ) {
			return null;
		}

		$key = strtolower( $utm_source );
		return $this->utm_sources[ $key ] ?? null;
	}
}
