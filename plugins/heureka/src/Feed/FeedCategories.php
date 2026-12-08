<?php

namespace Heureka\Feed;

use WP_Error;

class FeedCategories {

	/**
	 * @param $args
	 * @param $lang
	 *
	 * @return array
	 */
	public function get_options( $args, $lang = 'cs' ): array {
		$search     = $args['search'] ?? '';
		$value      = is_array( $args['value'] ?? null ) ? ( $args['value'][0] ?? '' ) : ( $args['value'] ?? '' );
		$categories = $this->get_heureka_categories( $lang );

		$search_normalized = '' !== $search ? remove_accents( strtolower( (string) $search ) ) : '';
		$query_tokens      = $this->tokenize_for_search( $search_normalized );

		$cats = array();
		foreach ( $categories as $item ) {
			$name = $item['category_fullname'];
			if ( ! $name ) {
				continue;
			}

			if ( '' === $search_normalized ) {
				$cats[] = array( 'label' => $name, 'value' => $name );
				continue;
			}

			$name_normalized = remove_accents( strtolower( (string) $name ) );
			if ( $this->matches_search( $name_normalized, $search_normalized, $query_tokens ) ) {
				$cats[] = array( 'label' => $name, 'value' => $name );
			}
		}

		// Put selected first
		$selected = array_filter( $cats, function ( $item ) use ( $value ) {
			return strval( $item['value'] ) === strval( $value );
		} );
		if ( ! empty( $selected ) ) {
			$selected_key = array_key_first( $selected );
			unset( $cats[ $selected_key ] );
			$cats = array_merge( $selected, $cats );
		}

		return array_slice( $cats, 0, 50 );
	}

	/**
	 * Token-based fuzzy match for category search.
	 *
	 * - Splits both query and name into word tokens (using `|`, comma, whitespace, dash as separators).
	 * - For very short queries (1–3 chars after normalization) falls back to plain substring search
	 *   so the user can still scroll through partial matches early.
	 * - For 4+ char queries: every query token must share a common prefix of at least 4 chars
	 *   with at least one name token. This handles Czech inflection (e.g. "tričko" matches "trička"
	 *   via shared "tric" prefix) while filtering out junk matches caused by short substrings
	 *   appearing inside unrelated words like "elektrická" or "stříšky".
	 */
	private function matches_search( string $name_normalized, string $search_normalized, array $query_tokens ): bool {
		if ( strlen( $search_normalized ) < 4 ) {
			return false !== strpos( $name_normalized, $search_normalized );
		}

		$name_tokens = $this->tokenize_for_search( $name_normalized );
		if ( empty( $name_tokens ) || empty( $query_tokens ) ) {
			return false;
		}

		foreach ( $query_tokens as $qt ) {
			$qt_len = strlen( $qt );
			$min    = $qt_len < 4 ? $qt_len : 4;

			$matched = false;
			foreach ( $name_tokens as $nt ) {
				$common = $this->common_prefix_length( $qt, $nt );
				if ( $common >= $min && $common >= 1 ) {
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return array<int, string>
	 */
	private function tokenize_for_search( string $value ): array {
		if ( '' === $value ) {
			return array();
		}
		$parts = preg_split( '/[\s|,\-]+/u', $value, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : array();
	}

	private function common_prefix_length( string $a, string $b ): int {
		$max = min( strlen( $a ), strlen( $b ) );
		$i   = 0;
		while ( $i < $max && $a[ $i ] === $b[ $i ] ) {
			$i++;
		}
		return $i;
	}

	public function get_heureka_categories( $lang = 'cs', $force_refresh = false ) {
		$option_name = sprintf( 'wpify_woo_feeds_heureka_categories_%s', $lang );

		if ( $force_refresh ) {
			$this->update_heureka_categories( $lang );
		}

		return get_option( $option_name, array() );
	}

	/**
	 * Download and store Heureka categories XML.
	 *
	 * Uses wp_remote_get() — WordPress HTTP API handles cURL/stream transport internally.
	 * Does not terminate the request on failure; returns WP_Error instead so callers can
	 * surface the error gracefully.
	 *
	 * @param string|null $lang 'cs', 'sk' or null for both.
	 * @return true|WP_Error
	 */
	public function update_heureka_categories( ?string $lang = null ) {
		$xmls = array(
			'cs' => array(
				'url'         => 'https://www.heureka.cz/direct/xml-export/shops/heureka-sekce.xml',
				'option_name' => 'wpify_woo_feeds_heureka_categories_cs',
			),
			'sk' => array(
				'url'         => 'https://www.heureka.sk/direct/xml-export/shops/heureka-sekce.xml',
				'option_name' => 'wpify_woo_feeds_heureka_categories_sk',
			),
		);

		if ( null !== $lang ) {
			$xmls = isset( $xmls[ $lang ] ) ? array( $lang => $xmls[ $lang ] ) : array();
		}

		$errors = array();

		foreach ( $xmls as $current_lang => $xml ) {
			$this->temp_categories = array();

			$response = wp_remote_get( $xml['url'], array( 'timeout' => 30 ) );

			if ( is_wp_error( $response ) ) {
				$errors[ $current_lang ] = $response->get_error_message();
				continue;
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( 200 !== (int) $code ) {
				$errors[ $current_lang ] = sprintf( 'HTTP %d', (int) $code );
				continue;
			}

			$body = wp_remote_retrieve_body( $response );
			if ( '' === $body ) {
				$errors[ $current_lang ] = 'Empty response body';
				continue;
			}

			$feed = simplexml_load_string( $body );
			if ( false === $feed ) {
				$errors[ $current_lang ] = 'Invalid XML';
				continue;
			}

			foreach ( $feed->CATEGORY as $first_level ) {
				$id                                                = (string) $first_level->CATEGORY_ID;
				$name                                              = (string) $first_level->CATEGORY_NAME;
				$this->temp_categories[ $id ]['category_id']       = $id;
				$this->temp_categories[ $id ]['category_name']     = $name;
				$this->temp_categories[ $id ]['category_fullname'] = '';
				$this->build_categories( $first_level->CATEGORY, $id );
			}
			update_option( $xml['option_name'], $this->temp_categories, 'no' );
			update_option( 'heureka_categories_last_update_' . $current_lang, time(), 'no' );
		}

		if ( ! empty( $errors ) ) {
			return new WP_Error(
				'heureka_categories_update_failed',
				sprintf(
					/* translators: %s: comma-separated list of "lang: error" pairs */
					__( 'Heureka categories update failed: %s', 'heureka' ),
					implode( '; ', array_map(
						function ( $lang_code, $err ) {
							return sprintf( '%s: %s', $lang_code, $err );
						},
						array_keys( $errors ),
						$errors
					) )
				),
				$errors
			);
		}

		return true;
	}

	/**
	 * Unix timestamp of the last successful category update for the given language.
	 *
	 * @param string $lang 'cs' or 'sk'.
	 * @return int|null Null if never updated.
	 */
	public function get_last_update_time( string $lang ): ?int {
		$value = get_option( 'heureka_categories_last_update_' . $lang );

		return $value ? (int) $value : null;
	}

	public function build_categories( $data, $category_id ) {
		if ( ! empty( $data ) ) {
			foreach ( $data as $item ) {
				$item_id       = (string) $item->CATEGORY_ID;
				$item_name     = (string) $item->CATEGORY_NAME;
				$item_fullname = (string) $item->CATEGORY_FULLNAME;

				if ( ! empty( $item_fullname ) ) {
					$this->temp_categories[ $item_id ]['category_id']       = $item_id;
					$this->temp_categories[ $item_id ]['category_name']     = $item_name;
					$this->temp_categories[ $item_id ]['category_fullname'] = $item_fullname;
				}

				$this->build_categories( $item->CATEGORY, $category_id );
			}
		}
	}

	public function categories_loop( $data, $categories ) {
		foreach ( $data as $item ) {
			if ( ! empty( $item->children ) ) {
				$categories = $this->categories_loop( $item->children, $categories );
			} else {
				$categories[] = $item->categoryText;
			}
		}

		return $categories;
	}
}
