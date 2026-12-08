<?php
/**
 * Opt-in, destination-specific campaign URLs; never changes a WordPress permalink.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Content;

use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ShareUrl {
	/**
	 * Create a campaign URL only for networks with an actual clickable destination.
	 * Existing query parameters and fragment remain in the returned URL.
	 *
	 * @param PostContext $context Published article.
	 * @param string      $network Authorized network key.
	 * @return string
	 */
	public static function for_network( PostContext $context, $network ) {
		$url      = (string) $context->url;
		$settings = Settings::all();
		if ( empty( $settings['share_utm_enabled'] ) || ! in_array( $network, array( 'facebook', 'linkedin', 'x', 'threads', 'bluesky', 'tumblr', 'pinterest' ), true ) ) {
			return $url;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '', array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			return $url;
		}
		$campaign = isset( $settings['share_utm_campaign'] ) ? sanitize_title( (string) $settings['share_utm_campaign'] ) : '';
		$campaign = substr( $campaign, 0, 80 );
		if ( '' === $campaign ) {
			$campaign = 'wordpress';
		}
		$existing = array();
		if ( isset( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $existing );
		}
		$existing = array_change_key_case( $existing, CASE_LOWER );
		$desired = array( 'utm_source' => $network, 'utm_medium' => 'social', 'utm_campaign' => $campaign );
		$add     = array();
		if ( ! empty( $settings['share_utm_overwrite'] ) && isset( $parts['query'] ) ) {
			$original_query = array();
			wp_parse_str( $parts['query'], $original_query );
			foreach ( array_keys( $original_query ) as $original_key ) {
				if ( isset( $desired[ strtolower( $original_key ) ] ) && ! isset( $desired[ $original_key ] ) ) {
					$add[ $original_key ] = false;
				}
			}
		}
		foreach ( $desired as $key => $value ) {
			if ( ! empty( $settings['share_utm_overwrite'] ) || ! array_key_exists( $key, $existing ) ) {
				$add[ $key ] = $value;
			}
		}
		if ( empty( $add ) ) {
			return $url;
		}
		// WordPress preserves the fragment, escaping existing query arguments safely.
		$candidate = esc_url_raw( add_query_arg( $add, $url ), array( 'http', 'https' ) );
		// Never truncate a valid destination, even if a network may reject its length.
		return '' !== $candidate && strlen( $candidate ) <= 2048 ? $candidate : $url;
	}
}
