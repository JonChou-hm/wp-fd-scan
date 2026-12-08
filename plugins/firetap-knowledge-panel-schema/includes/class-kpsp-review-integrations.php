<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KPSP_Review_Integrations' ) ) {
	class KPSP_Review_Integrations {
		const CACHE_TTL = 12 * HOUR_IN_SECONDS;

		public static function fetch_source_reviews( $provider, $args = array() ) {
			$provider = sanitize_key( (string) $provider );

			switch ( $provider ) {
				case 'google':
					return self::fetch_google( $args );
				case 'trustpilot':
					return self::fetch_trustpilot( $args );
				case 'review_solicitors':
					return self::fetch_review_solicitors( $args );
				default:
					return new WP_Error( 'kpsp_reviews_provider', 'Unsupported review provider.' );
			}
		}

		public static function get_google_schema_payload( $args = array() ) {
			$payload = self::fetch_google(
				array_merge(
					array(
						'api_key'  => (string) get_option( 'kpsp_google_api_key', '' ),
						'place_id' => (string) get_option( 'kpsp_google_place_id', '' ),
						'limit'    => 5,
					),
					$args
				)
			);

			if ( is_wp_error( $payload ) ) {
				return array(
					'reviews'   => array(),
					'aggregate' => array(),
				);
			}

			$schema_reviews = array();
			foreach ( $payload['reviews'] as $review ) {
				$schema_reviews[] = array(
					'@type'         => 'Review',
					'author'        => $review['author'],
					'datePublished' => $review['date'],
					'reviewBody'    => $review['text'],
					'reviewRating'  => array(
						'@type'       => 'Rating',
						'ratingValue' => (float) $review['rating'],
						'bestRating'  => 5,
					),
				);
			}

			return array(
				'reviews'   => $schema_reviews,
				'aggregate' => isset( $payload['aggregate'] ) && is_array( $payload['aggregate'] ) ? $payload['aggregate'] : array(),
			);
		}

		private static function fetch_google( $args ) {
			$api_key  = self::arg_text( $args, 'api_key' );
			$place_id = self::normalise_google_place_id( self::arg_text( $args, 'place_id' ) );

			if ( '' === $api_key ) {
				$api_key = (string) get_option( 'kpsp_google_api_key', '' );
			}
			if ( '' === $place_id ) {
				$place_id = self::normalise_google_place_id( (string) get_option( 'kpsp_google_place_id', '' ) );
			}

			if ( '' === $api_key || '' === $place_id ) {
				return new WP_Error( 'kpsp_google_missing_settings', 'Add a Google API key and Place ID first.' );
			}

			$limit     = self::arg_limit( $args, 5, 50 );
			$cache_key = 'kpsp_reviews_google_' . md5( $place_id . '|' . $limit );
			$cached    = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$new_payload = self::fetch_google_new_places( $api_key, $place_id, $limit );
			if ( ! is_wp_error( $new_payload ) ) {
				set_transient( $cache_key, $new_payload, self::CACHE_TTL );
				return $new_payload;
			}

			$legacy_payload = self::fetch_google_legacy_places( $api_key, $place_id, $limit );
			if ( ! is_wp_error( $legacy_payload ) ) {
				set_transient( $cache_key, $legacy_payload, self::CACHE_TTL );
				return $legacy_payload;
			}

			return $new_payload;
		}

		private static function fetch_google_new_places( $api_key, $place_id, $limit ) {
			$url      = 'https://places.googleapis.com/v1/places/' . rawurlencode( $place_id );
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 15,
					'headers' => array(
						'Accept'            => 'application/json',
						'X-Goog-Api-Key'    => $api_key,
						'X-Goog-FieldMask'  => 'id,displayName,rating,userRatingCount,reviews,googleMapsUri',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( $code < 200 || $code >= 300 || ! is_array( $data ) || ! empty( $data['error'] ) ) {
				return new WP_Error( 'kpsp_google_new_failed', 'Google Places API (New) did not return usable reviews.' );
			}

			$reviews = array();
			if ( ! empty( $data['reviews'] ) && is_array( $data['reviews'] ) ) {
				foreach ( $data['reviews'] as $review ) {
					$text = self::first_text(
						array(
							$review['text']['text'] ?? '',
							$review['originalText']['text'] ?? '',
						)
					);

					$row = self::normalise_review(
						array(
							'author' => $review['authorAttribution']['displayName'] ?? '',
							'rating' => $review['rating'] ?? 0,
							'date'   => self::date_from_value( $review['publishTime'] ?? '' ),
							'text'   => $text,
							'url'    => $review['googleMapsUri'] ?? ( $review['authorAttribution']['uri'] ?? ( $data['googleMapsUri'] ?? '' ) ),
							'avatar' => $review['authorAttribution']['photoUri'] ?? '',
							'source' => 'Google Reviews',
						)
					);
					if ( ! empty( $row ) ) {
						$reviews[] = $row;
					}
				}
			}

			$reviews = array_slice( self::dedupe_reviews( $reviews ), 0, $limit );
			if ( empty( $reviews ) ) {
				return new WP_Error( 'kpsp_google_no_reviews', 'No Google reviews were returned for this Place ID.' );
			}

			$rating_count = isset( $data['userRatingCount'] ) ? (int) $data['userRatingCount'] : count( $reviews );
			$payload      = array(
				'provider'   => 'google',
				'item_name'  => $data['displayName']['text'] ?? '',
				'button_url' => $data['googleMapsUri'] ?? '',
				'aggregate'  => array(),
				'reviews'    => $reviews,
			);

			if ( isset( $data['rating'] ) ) {
				$payload['aggregate'] = array(
					'@type'       => 'AggregateRating',
					'ratingValue' => (float) $data['rating'],
					'reviewCount' => max( $rating_count, count( $reviews ) ),
				);
			}

			return $payload;
		}

		private static function fetch_google_legacy_places( $api_key, $place_id, $limit ) {
			$url      = add_query_arg(
				array(
					'place_id' => $place_id,
					'fields'   => 'name,rating,user_ratings_total,reviews,url',
					'key'      => $api_key,
				),
				'https://maps.googleapis.com/maps/api/place/details/json'
			);
			$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$data   = json_decode( wp_remote_retrieve_body( $response ), true );
			$status = isset( $data['status'] ) ? (string) $data['status'] : '';
			if ( ! is_array( $data ) || ( '' !== $status && 'OK' !== $status ) ) {
				return new WP_Error( 'kpsp_google_legacy_failed', 'Google Place Details did not return usable reviews.' );
			}

			$result  = isset( $data['result'] ) && is_array( $data['result'] ) ? $data['result'] : array();
			$reviews = array();
			if ( ! empty( $result['reviews'] ) && is_array( $result['reviews'] ) ) {
				foreach ( $result['reviews'] as $review ) {
					$row = self::normalise_review(
						array(
							'author' => $review['author_name'] ?? '',
							'rating' => $review['rating'] ?? 0,
							'date'   => isset( $review['time'] ) ? gmdate( 'Y-m-d', (int) $review['time'] ) : '',
							'text'   => $review['text'] ?? '',
							'url'    => $review['author_url'] ?? ( $result['url'] ?? '' ),
							'avatar' => $review['profile_photo_url'] ?? '',
							'source' => 'Google Reviews',
						)
					);
					if ( ! empty( $row ) ) {
						$reviews[] = $row;
					}
				}
			}

			$reviews = array_slice( self::dedupe_reviews( $reviews ), 0, $limit );
			if ( empty( $reviews ) ) {
				return new WP_Error( 'kpsp_google_no_reviews', 'No Google reviews were returned for this Place ID.' );
			}

			$rating_count = isset( $result['user_ratings_total'] ) ? (int) $result['user_ratings_total'] : count( $reviews );
			$payload      = array(
				'provider'   => 'google',
				'item_name'  => $result['name'] ?? '',
				'button_url' => $result['url'] ?? '',
				'aggregate'  => array(),
				'reviews'    => $reviews,
			);

			if ( isset( $result['rating'] ) ) {
				$payload['aggregate'] = array(
					'@type'       => 'AggregateRating',
					'ratingValue' => (float) $result['rating'],
					'reviewCount' => max( $rating_count, count( $reviews ) ),
				);
			}

			return $payload;
		}

		private static function fetch_trustpilot( $args ) {
			$api_key          = self::arg_text( $args, 'trustpilot_api_key' );
			$business_unit_id = self::arg_text( $args, 'trustpilot_business_unit_id' );
			$domain           = self::arg_text( $args, 'trustpilot_domain' );
			$mode             = self::arg_key( $args, 'trustpilot_mode', 'latest' );
			$limit            = self::arg_limit( $args, 10, 50 );

			if ( '' === $api_key ) {
				$api_key = (string) get_option( 'kpsp_trustpilot_api_key', '' );
			}
			if ( '' === $business_unit_id ) {
				$business_unit_id = (string) get_option( 'kpsp_trustpilot_business_unit_id', '' );
			}
			if ( '' === $domain ) {
				$domain = (string) get_option( 'kpsp_trustpilot_domain', '' );
			}

			if ( '' === $api_key ) {
				return new WP_Error( 'kpsp_trustpilot_missing_key', 'Add a Trustpilot API key first.' );
			}

			if ( '' === $business_unit_id && '' !== $domain ) {
				$business_unit_id = self::lookup_trustpilot_business_unit( $api_key, $domain );
				if ( is_wp_error( $business_unit_id ) ) {
					return $business_unit_id;
				}
			}

			if ( '' === $business_unit_id ) {
				return new WP_Error( 'kpsp_trustpilot_missing_business_unit', 'Add a Trustpilot Business Unit ID or base domain first.' );
			}

			$cache_key = 'kpsp_reviews_trustpilot_' . md5( $business_unit_id . '|' . $mode . '|' . $limit );
			$cached    = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$details = self::request_trustpilot(
				'https://datasolutions.trustpilot.com/v1/business-units/' . rawurlencode( $business_unit_id ),
				$api_key
			);
			if ( is_wp_error( $details ) ) {
				$details = array();
			}

			if ( 'all' === $mode ) {
				$reviews_payload = self::fetch_trustpilot_all_reviews( $api_key, $business_unit_id, $limit );
			} else {
				$latest_url      = add_query_arg(
					'limit',
					min( 5, $limit ),
					'https://datasolutions.trustpilot.com/v1/business-units/' . rawurlencode( $business_unit_id ) . '/reviews/latest'
				);
				$reviews_payload = self::request_trustpilot(
					$latest_url,
					$api_key
				);
			}

			if ( is_wp_error( $reviews_payload ) ) {
				return $reviews_payload;
			}

			$raw_reviews = self::extract_reviews_array( $reviews_payload );
			$reviews     = array();
			foreach ( $raw_reviews as $review ) {
				$row = self::normalise_review(
					array(
						'author' => $review['consumer']['displayName'] ?? ( $review['consumerName'] ?? '' ),
						'rating' => $review['stars'] ?? ( $review['rating'] ?? 0 ),
						'date'   => self::date_from_value( $review['createdAt'] ?? ( $review['publishedAt'] ?? '' ) ),
						'text'   => self::join_review_title_and_text( $review['title'] ?? '', $review['text'] ?? '' ),
						'url'    => $review['reviewUrl'] ?? self::first_link_href( $review['links'] ?? array() ),
						'avatar' => self::trustpilot_avatar( $review ),
						'reply'  => $review['companyReply']['text'] ?? '',
						'source' => 'Trustpilot',
					)
				);
				if ( ! empty( $row ) ) {
					$reviews[] = $row;
				}
			}

			$reviews = array_slice( self::dedupe_reviews( $reviews ), 0, $limit );
			if ( empty( $reviews ) ) {
				return new WP_Error( 'kpsp_trustpilot_no_reviews', 'No Trustpilot reviews were returned for this Business Unit.' );
			}

			$payload = array(
				'provider'   => 'trustpilot',
				'item_name'  => $details['name']['display'] ?? ( $details['displayName'] ?? '' ),
				'button_url' => self::trustpilot_profile_url( $details, $domain ),
				'aggregate'  => array(),
				'reviews'    => $reviews,
			);

			if ( isset( $details['score']['trustScore'] ) ) {
				$payload['aggregate'] = array(
					'@type'       => 'AggregateRating',
					'ratingValue' => (float) $details['score']['trustScore'],
					'reviewCount' => isset( $details['numberOfReviews']['total'] ) ? (int) $details['numberOfReviews']['total'] : count( $reviews ),
				);
			}

			set_transient( $cache_key, $payload, self::CACHE_TTL );
			return $payload;
		}

		private static function fetch_trustpilot_all_reviews( $api_key, $business_unit_id, $limit ) {
			$reviews    = array();
			$next_token = '';
			$guard      = 0;

			do {
				$url = 'https://datasolutions.trustpilot.com/v1/business-units/' . rawurlencode( $business_unit_id ) . '/reviews';
				if ( '' !== $next_token ) {
					$url = add_query_arg( 'nextToken', $next_token, $url );
				}

				$response = self::request_trustpilot( $url, $api_key );
				if ( is_wp_error( $response ) ) {
					return $response;
				}

				$reviews = array_merge( $reviews, self::extract_reviews_array( $response ) );
				$next_token = isset( $response['nextToken'] ) ? (string) $response['nextToken'] : '';
				$guard++;
			} while ( '' !== $next_token && count( $reviews ) < $limit && $guard < 10 );

			return array( 'reviews' => array_slice( $reviews, 0, $limit ) );
		}

		private static function lookup_trustpilot_business_unit( $api_key, $domain ) {
			$domain = preg_replace( '#^https?://#', '', trim( (string) $domain ) );
			$domain = preg_replace( '#/.*$#', '', $domain );
			$url    = add_query_arg( 'domain', $domain, 'https://datasolutions.trustpilot.com/v1/business-units' );
			$data   = self::request_trustpilot( $url, $api_key );

			if ( is_wp_error( $data ) ) {
				return $data;
			}

			if ( ! empty( $data['businessUnits'][0]['id'] ) ) {
				return sanitize_text_field( $data['businessUnits'][0]['id'] );
			}

			return new WP_Error( 'kpsp_trustpilot_lookup_failed', 'Trustpilot could not find a Business Unit for that domain.' );
		}

		private static function request_trustpilot( $url, $api_key ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 20,
					'headers' => array(
						'Accept' => 'application/json',
						'apikey' => $api_key,
					),
				)
			);

			return self::decode_json_response( $response, 'Trustpilot' );
		}

		private static function fetch_review_solicitors( $args ) {
			$api_url     = self::arg_text( $args, 'reviewsolicitors_api_url' );
			$api_key     = self::arg_text( $args, 'reviewsolicitors_api_key' );
			$profile_url = self::arg_text( $args, 'reviewsolicitors_profile_url' );
			$limit       = self::arg_limit( $args, 10, 50 );

			if ( '' === $api_url ) {
				$api_url = (string) get_option( 'kpsp_reviewsolicitors_api_url', '' );
			}
			if ( '' === $api_key ) {
				$api_key = (string) get_option( 'kpsp_reviewsolicitors_api_key', '' );
			}
			if ( '' === $profile_url ) {
				$profile_url = (string) get_option( 'kpsp_reviewsolicitors_profile_url', '' );
			}

			if ( '' === $api_url ) {
				return new WP_Error( 'kpsp_reviewsolicitors_missing_url', 'Add the ReviewSolicitors custom review API feed URL first.' );
			}

			if ( ! preg_match( '#^https?://#i', $api_url ) ) {
				return new WP_Error( 'kpsp_reviewsolicitors_bad_url', 'The ReviewSolicitors API URL must start with http:// or https://.' );
			}

			$cache_key = 'kpsp_reviews_reviewsolicitors_' . md5( $api_url . '|' . $limit );
			$cached    = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$headers = array( 'Accept' => 'application/json' );
			if ( '' !== $api_key ) {
				$headers['Authorization'] = 'Bearer ' . $api_key;
				$headers['X-API-Key']     = $api_key;
				$headers['apikey']        = $api_key;
			}

			$response = wp_remote_get(
				$api_url,
				array(
					'timeout' => 20,
					'headers' => $headers,
				)
			);
			$data     = self::decode_json_response( $response, 'ReviewSolicitors' );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$raw_reviews = self::extract_reviews_array( $data );
			$reviews     = array();
			foreach ( $raw_reviews as $review ) {
				$row = self::normalise_review(
					array(
						'author' => $review['author'] ?? ( $review['reviewer'] ?? ( $review['clientName'] ?? ( $review['consumer']['displayName'] ?? ( $review['name'] ?? '' ) ) ) ),
						'rating' => $review['rating'] ?? ( $review['stars'] ?? ( $review['score'] ?? 0 ) ),
						'date'   => self::date_from_value( $review['date'] ?? ( $review['createdAt'] ?? ( $review['publishedAt'] ?? ( $review['reviewDate'] ?? '' ) ) ) ),
						'text'   => $review['text'] ?? ( $review['review'] ?? ( $review['reviewText'] ?? ( $review['body'] ?? ( $review['content'] ?? '' ) ) ) ),
						'url'    => $review['url'] ?? ( $review['reviewUrl'] ?? ( $review['sourceUrl'] ?? $profile_url ) ),
						'avatar' => $review['avatar'] ?? ( $review['avatarUrl'] ?? '' ),
						'reply'  => $review['reply'] ?? ( $review['response'] ?? ( $review['companyReply']['text'] ?? '' ) ),
						'source' => 'ReviewSolicitors',
					)
				);
				if ( ! empty( $row ) ) {
					$reviews[] = $row;
				}
			}

			$reviews = array_slice( self::dedupe_reviews( $reviews ), 0, $limit );
			if ( empty( $reviews ) ) {
				return new WP_Error( 'kpsp_reviewsolicitors_no_reviews', 'No ReviewSolicitors reviews were returned by the configured feed.' );
			}

			$payload = array(
				'provider'   => 'review_solicitors',
				'item_name'  => $data['businessName'] ?? ( $data['name'] ?? '' ),
				'button_url' => $profile_url,
				'aggregate'  => array(),
				'reviews'    => $reviews,
			);

			$rating = $data['rating'] ?? ( $data['averageRating'] ?? ( $data['score'] ?? null ) );
			$count  = $data['reviewCount'] ?? ( $data['totalReviews'] ?? ( $data['total'] ?? null ) );
			if ( null !== $rating ) {
				$payload['aggregate'] = array(
					'@type'       => 'AggregateRating',
					'ratingValue' => (float) $rating,
					'reviewCount' => null !== $count ? (int) $count : count( $reviews ),
				);
			}

			set_transient( $cache_key, $payload, self::CACHE_TTL );
			return $payload;
		}

		private static function decode_json_response( $response, $label ) {
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );

			if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
				return new WP_Error( 'kpsp_reviews_bad_response', $label . ' did not return a valid JSON review response.' );
			}

			return $data;
		}

		private static function extract_reviews_array( $data ) {
			if ( isset( $data['reviews'] ) && is_array( $data['reviews'] ) ) {
				return $data['reviews'];
			}
			if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
				return $data['items'];
			}
			if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
				return $data['data'];
			}

			$is_list = array_keys( (array) $data ) === range( 0, count( (array) $data ) - 1 );
			return $is_list ? $data : array();
		}

		private static function normalise_review( $review ) {
			$author = sanitize_text_field( self::string_value( $review['author'] ?? '' ) );
			$text   = sanitize_textarea_field( self::string_value( $review['text'] ?? '' ) );
			$rating = isset( $review['rating'] ) ? max( 1, min( 5, (float) $review['rating'] ) ) : 0;

			if ( '' === $author || '' === $text || 0 === $rating ) {
				return array();
			}

			return array(
				'author'    => $author,
				'rating'    => $rating,
				'date'      => sanitize_text_field( self::string_value( $review['date'] ?? '' ) ),
				'source'    => sanitize_text_field( self::string_value( $review['source'] ?? '' ) ),
				'url'       => esc_url_raw( self::string_value( $review['url'] ?? '' ) ),
				'avatar'    => esc_url_raw( self::string_value( $review['avatar'] ?? '' ) ),
				'text'      => $text,
				'reply'     => sanitize_textarea_field( self::string_value( $review['reply'] ?? '' ) ),
				'highlight' => '0',
				'hidden'    => '0',
			);
		}

		public static function dedupe_reviews( $reviews ) {
			$seen = array();
			$out  = array();

			foreach ( (array) $reviews as $review ) {
				if ( empty( $review['author'] ) || empty( $review['text'] ) ) {
					continue;
				}
				$key = md5( strtolower( trim( $review['source'] . '|' . $review['author'] . '|' . $review['date'] . '|' . $review['text'] ) ) );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$out[]        = $review;
			}

			return $out;
		}

		private static function normalise_google_place_id( $place_id ) {
			$place_id = trim( (string) $place_id );
			if ( 0 === strpos( $place_id, 'places/' ) ) {
				$place_id = substr( $place_id, 7 );
			}
			return $place_id;
		}

		private static function arg_text( $args, $key ) {
			return isset( $args[ $key ] ) ? trim( sanitize_text_field( (string) $args[ $key ] ) ) : '';
		}

		private static function arg_key( $args, $key, $default ) {
			$value = isset( $args[ $key ] ) ? sanitize_key( (string) $args[ $key ] ) : '';
			return '' !== $value ? $value : $default;
		}

		private static function arg_limit( $args, $default, $max ) {
			$limit = isset( $args['limit'] ) ? (int) $args['limit'] : (int) $default;
			return max( 1, min( (int) $max, $limit ) );
		}

		private static function string_value( $value ) {
			if ( is_scalar( $value ) ) {
				return (string) $value;
			}
			return '';
		}

		private static function first_text( $values ) {
			foreach ( $values as $value ) {
				$value = trim( self::string_value( $value ) );
				if ( '' !== $value ) {
					return $value;
				}
			}
			return '';
		}

		private static function date_from_value( $value ) {
			$value = trim( self::string_value( $value ) );
			if ( '' === $value ) {
				return '';
			}

			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
				return $value;
			}

			$timestamp = strtotime( $value );
			return $timestamp ? gmdate( 'Y-m-d', $timestamp ) : '';
		}

		private static function join_review_title_and_text( $title, $text ) {
			$title = trim( self::string_value( $title ) );
			$text  = trim( self::string_value( $text ) );
			if ( '' === $title ) {
				return $text;
			}
			if ( '' === $text || false !== stripos( $text, $title ) ) {
				return $title ?: $text;
			}
			return $title . "\n\n" . $text;
		}

		private static function first_link_href( $links ) {
			if ( ! is_array( $links ) ) {
				return '';
			}

			foreach ( $links as $link ) {
				if ( ! empty( $link['href'] ) ) {
					return esc_url_raw( $link['href'] );
				}
			}

			return '';
		}

		private static function trustpilot_avatar( $review ) {
			$images = $review['consumer']['profileImage'] ?? array();
			if ( is_array( $images ) ) {
				foreach ( array( 'image73x73', 'image64x64', 'image35x35', 'image24x24' ) as $key ) {
					if ( ! empty( $images[ $key ]['url'] ) ) {
						return $images[ $key ]['url'];
					}
				}
			}
			return '';
		}

		private static function trustpilot_profile_url( $details, $domain ) {
			if ( ! empty( $details['profileUrl'] ) ) {
				return esc_url_raw( $details['profileUrl'] );
			}

			$domain = trim( (string) $domain );
			if ( '' === $domain && ! empty( $details['name']['identifying'] ) ) {
				$domain = $details['name']['identifying'];
			}
			$domain = preg_replace( '#^https?://#', '', $domain );
			$domain = preg_replace( '#/.*$#', '', $domain );

			return '' !== $domain ? esc_url_raw( 'https://www.trustpilot.com/review/' . $domain ) : '';
		}
	}
}
