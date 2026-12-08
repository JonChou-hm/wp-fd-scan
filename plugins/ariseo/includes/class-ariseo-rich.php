<?php
/**
 * Rich result types chosen per post: Event, Job posting, Product (without WooCommerce) and Recipe.
 *
 * Each type has its own fields in the AriSEO box (Advanced → Schema type), stored together in the
 * `_ariseo_rich` post meta. The node is printed in AriSEO's graph as the page's main entity, with the
 * properties Google lists as required and recommended (developers.google.com/search, September 2026).
 * A node missing a required value is left out, and the editor says what is missing.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-post rich result types.
 */
class AriSEO_Rich {

	/**
	 * Post meta key.
	 */
	const META = '_ariseo_rich';

	/**
	 * Types this class builds.
	 *
	 * @return array<string,string> type => label.
	 */
	public static function types() {
		return array(
			'Event'      => __( 'Event', 'ariseo' ),
			'JobPosting' => __( 'Job posting', 'ariseo' ),
			'Product'    => __( 'Product', 'ariseo' ),
			'Recipe'     => __( 'Recipe', 'ariseo' ),
		);
	}

	/**
	 * Is this one of the rich types?
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function is_rich( $type ) {
		return array_key_exists( (string) $type, self::types() );
	}

	/**
	 * Field definitions per type: key => [ label, kind, extra ].
	 *
	 * Kinds: text, url, datetime, date, number, minutes, country, currency, select, checks, bool, lines.
	 *
	 * @param string $type Type.
	 * @return array
	 */
	public static function fields( $type ) {
		$address = array(
			'at_business' => array( __( 'At the business address (Settings → Business)', 'ariseo' ), 'bool' ),
			'place'       => array( __( 'Place name', 'ariseo' ), 'text' ),
			'street'      => array( __( 'Street address', 'ariseo' ), 'text' ),
			'postcode'    => array( __( 'Postcode', 'ariseo' ), 'text' ),
			'city'        => array( __( 'City', 'ariseo' ), 'text' ),
			'region'      => array( __( 'Region', 'ariseo' ), 'text' ),
			'country'     => array( __( 'Country (two letters, for example NO)', 'ariseo' ), 'country' ),
		);
		switch ( $type ) {
			case 'Event':
				return array_merge(
					array(
						'start'  => array( __( 'Starts', 'ariseo' ), 'datetime' ),
						'end'    => array( __( 'Ends', 'ariseo' ), 'datetime' ),
						'status' => array(
							__( 'Status', 'ariseo' ),
							'select',
							array(
								'EventScheduled'   => __( 'Scheduled', 'ariseo' ),
								'EventRescheduled' => __( 'Moved to a new date', 'ariseo' ),
								'EventPostponed'   => __( 'Postponed, new date not known yet', 'ariseo' ),
								'EventCancelled'   => __( 'Cancelled', 'ariseo' ),
							),
						),
					),
					$address,
					array(
						'price'        => array( __( 'Ticket price (0 for free)', 'ariseo' ), 'number' ),
						'currency'     => array( __( 'Currency (three letters, for example NOK)', 'ariseo' ), 'currency' ),
						'availability' => array(
							__( 'Tickets', 'ariseo' ),
							'select',
							array(
								'InStock'  => __( 'Available', 'ariseo' ),
								'SoldOut'  => __( 'Sold out', 'ariseo' ),
								'PreOrder' => __( 'Not on sale yet', 'ariseo' ),
							),
						),
						'ticket_url'   => array( __( 'Ticket page', 'ariseo' ), 'url' ),
						'performer'    => array( __( 'Performer or speaker', 'ariseo' ), 'text' ),
					)
				);
			case 'JobPosting':
				return array_merge(
					array(
						'valid_through' => array( __( 'Applications close (empty: no closing date)', 'ariseo' ), 'date' ),
						'employment'    => array(
							__( 'Type of work', 'ariseo' ),
							'checks',
							array(
								'FULL_TIME'  => __( 'Full time', 'ariseo' ),
								'PART_TIME'  => __( 'Part time', 'ariseo' ),
								'CONTRACTOR' => __( 'Contractor', 'ariseo' ),
								'TEMPORARY'  => __( 'Temporary', 'ariseo' ),
								'INTERN'     => __( 'Internship', 'ariseo' ),
								'VOLUNTEER'  => __( 'Volunteer', 'ariseo' ),
							),
						),
						'remote'         => array( __( 'Fully remote (the job text must say so too)', 'ariseo' ), 'bool' ),
						'remote_country' => array( __( 'Remote workers must live in (two-letter country)', 'ariseo' ), 'country' ),
					),
					$address,
					array(
						'salary_min'      => array( __( 'Salary from', 'ariseo' ), 'number' ),
						'salary_max'      => array( __( 'Salary to', 'ariseo' ), 'number' ),
						'salary_currency' => array( __( 'Salary currency (three letters)', 'ariseo' ), 'currency' ),
						'salary_unit'     => array(
							__( 'Salary per', 'ariseo' ),
							'select',
							array(
								'YEAR'  => __( 'Year', 'ariseo' ),
								'MONTH' => __( 'Month', 'ariseo' ),
								'WEEK'  => __( 'Week', 'ariseo' ),
								'DAY'   => __( 'Day', 'ariseo' ),
								'HOUR'  => __( 'Hour', 'ariseo' ),
							),
						),
						'direct_apply'    => array( __( 'People can apply on this page', 'ariseo' ), 'bool' ),
						'job_id'          => array( __( 'Your reference for this job (optional)', 'ariseo' ), 'text' ),
					)
				);
			case 'Product':
				return array(
					'brand'        => array( __( 'Brand', 'ariseo' ), 'text' ),
					'sku'          => array( __( 'SKU', 'ariseo' ), 'text' ),
					'gtin'         => array( __( 'Barcode (GTIN, EAN or UPC)', 'ariseo' ), 'text' ),
					'price'        => array( __( 'Price', 'ariseo' ), 'number' ),
					'currency'     => array( __( 'Currency (three letters, for example NOK)', 'ariseo' ), 'currency' ),
					'availability' => array(
						__( 'Availability', 'ariseo' ),
						'select',
						array(
							'InStock'      => __( 'In stock', 'ariseo' ),
							'OutOfStock'   => __( 'Out of stock', 'ariseo' ),
							'PreOrder'     => __( 'Pre-order', 'ariseo' ),
							'BackOrder'    => __( 'Back-order', 'ariseo' ),
							'InStoreOnly'  => __( 'In the shop only', 'ariseo' ),
							'OnlineOnly'   => __( 'Online only', 'ariseo' ),
							'Discontinued' => __( 'Discontinued', 'ariseo' ),
						),
					),
					'valid_until'  => array( __( 'Price valid until (optional)', 'ariseo' ), 'date' ),
				);
			case 'Recipe':
				return array(
					'prep'        => array( __( 'Preparation time (minutes)', 'ariseo' ), 'minutes' ),
					'cook'        => array( __( 'Cooking time (minutes)', 'ariseo' ), 'minutes' ),
					'yield'       => array( __( 'Makes (for example 4 servings)', 'ariseo' ), 'text' ),
					'category'    => array( __( 'Course (for example Dessert)', 'ariseo' ), 'text' ),
					'cuisine'     => array( __( 'Cuisine (for example Norwegian)', 'ariseo' ), 'text' ),
					'calories'    => array( __( 'Calories per serving', 'ariseo' ), 'number' ),
					'keywords'    => array( __( 'Keywords (comma separated)', 'ariseo' ), 'text' ),
					'ingredients' => array( __( 'Ingredients, one per line', 'ariseo' ), 'lines' ),
					'steps'       => array( __( 'Steps, one per line', 'ariseo' ), 'lines' ),
				);
		}
		return array();
	}

	/**
	 * Clean the posted fields of one type.
	 *
	 * @param string $type Type.
	 * @param array  $raw  Posted values.
	 * @return array
	 */
	public static function sanitize( $type, $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::fields( $type ) as $key => $def ) {
			$value = isset( $raw[ $key ] ) ? $raw[ $key ] : '';
			switch ( $def[1] ) {
				case 'bool':
					$value = empty( $value ) ? '' : '1';
					break;
				case 'url':
					$value = '' === trim( (string) $value ) ? '' : esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
					break;
				case 'datetime':
					$value = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $value ) ? (string) $value : '';
					break;
				case 'date':
					$value = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ? (string) $value : '';
					break;
				case 'number':
					$value = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $value ) );
					$value = is_numeric( $value ) && (float) $value >= 0 ? (string) ( 0 + $value ) : '';
					break;
				case 'minutes':
					$value = '' === trim( (string) $value ) ? '' : (string) min( 100000, absint( $value ) );
					break;
				case 'country':
					$value = strtoupper( trim( (string) $value ) );
					$value = preg_match( '/^[A-Z]{2}$/', $value ) ? $value : '';
					break;
				case 'currency':
					$value = strtoupper( trim( (string) $value ) );
					$value = preg_match( '/^[A-Z]{3}$/', $value ) ? $value : '';
					break;
				case 'select':
					$value = array_key_exists( (string) $value, $def[2] ) ? (string) $value : '';
					break;
				case 'checks':
					$value = array_values( array_intersect( array_keys( $def[2] ), array_map( 'strval', (array) $value ) ) );
					break;
				case 'lines':
					$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
					$value = implode( "\n", array_filter( array_map( 'sanitize_text_field', $lines ), 'strlen' ) );
					break;
				default:
					$value = sanitize_text_field( (string) $value );
			}
			if ( '' !== $value && array() !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Saved fields of a post for a type.
	 *
	 * @param int    $post_id Post.
	 * @param string $type    Type.
	 * @return array
	 */
	public static function data( $post_id, $type ) {
		$all = get_post_meta( $post_id, self::META, true );
		return is_array( $all ) && isset( $all[ $type ] ) && is_array( $all[ $type ] ) ? $all[ $type ] : array();
	}

	/**
	 * Save the fields of one type (the others a post had are kept, in case the type is switched back).
	 *
	 * @param int    $post_id Post.
	 * @param string $type    Type.
	 * @param array  $raw     Posted values.
	 */
	public static function save( $post_id, $type, $raw ) {
		if ( ! self::is_rich( $type ) ) {
			return;
		}
		$all          = get_post_meta( $post_id, self::META, true );
		$all          = is_array( $all ) ? $all : array();
		$all[ $type ] = self::sanitize( $type, $raw );
		$all          = array_filter( $all );
		if ( $all ) {
			update_post_meta( $post_id, self::META, $all );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * The type that applies to a post: its own choice, else its post type's default.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function type_for( WP_Post $post ) {
		$chosen = (string) AriSEO_Meta::post( $post->ID, 'schema' );
		$chosen = '' !== $chosen ? $chosen : (string) AriSEO_Options::get( 'pt_' . $post->post_type . '_schema' );
		if ( 'Product' === $chosen && 'product' === $post->post_type && AriSEO_WooCommerce::active() ) {
			return ''; // WooCommerce builds products itself.
		}
		return self::is_rich( $chosen ) ? $chosen : '';
	}

	/**
	 * Required values that are missing, as messages for the editor.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $type Type.
	 * @return string[]
	 */
	public static function problems( WP_Post $post, $type ) {
		$d   = self::data( $post->ID, $type );
		$out = array();
		switch ( $type ) {
			case 'Event':
				if ( empty( $d['start'] ) ) {
					$out[] = __( 'Add when the event starts.', 'ariseo' );
				}
				if ( ! self::address( $d ) ) {
					$out[] = __( 'Add where the event takes place (Google shows only events at a real place).', 'ariseo' );
				}
				break;
			case 'JobPosting':
				if ( empty( $d['remote'] ) && ! self::address( $d ) ) {
					$out[] = __( 'Add where the job is, or mark it as fully remote.', 'ariseo' );
				}
				if ( ! empty( $d['remote'] ) && empty( $d['remote_country'] ) ) {
					$out[] = __( 'A fully remote job needs the country its workers must live in.', 'ariseo' );
				}
				if ( '' === trim( wp_strip_all_tags( (string) $post->post_content ) ) ) {
					$out[] = __( 'Write the job description in the post: Google requires it.', 'ariseo' );
				}
				if ( ! empty( $d['valid_through'] ) && $d['valid_through'] < wp_date( 'Y-m-d' ) ) {
					$out[] = __( 'Applications have closed: Google treats this job as expired. Unpublish the post when the job is filled.', 'ariseo' );
				}
				break;
			case 'Product':
				if ( ! isset( $d['price'] ) ) {
					$out[] = __( 'Add a price: Google shows product details only with a price (or real reviews).', 'ariseo' );
				}
				if ( isset( $d['price'] ) && empty( $d['currency'] ) && '' === self::default_currency() ) {
					$out[] = __( 'Add the currency of the price.', 'ariseo' );
				}
				break;
			case 'Recipe':
				if ( ! self::image( $post ) ) {
					$out[] = __( 'Set a featured image: Google requires a photo of the dish.', 'ariseo' );
				}
				break;
		}
		return $out;
	}

	/**
	 * The shop currency when WooCommerce runs, else ''.
	 *
	 * @return string
	 */
	public static function default_currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	/**
	 * PostalAddress from the fields, or the business address when "at the business address" is ticked.
	 *
	 * @param array $d Fields.
	 * @return array|null
	 */
	private static function address( $d ) {
		$src = ! empty( $d['at_business'] ) ? array(
			'street'   => AriSEO_Options::get( 'local_street' ),
			'city'     => AriSEO_Options::get( 'local_city' ),
			'region'   => AriSEO_Options::get( 'local_region' ),
			'postcode' => AriSEO_Options::get( 'local_postcode' ),
			'country'  => AriSEO_Options::get( 'local_country' ),
		) : $d;
		$address = array_filter(
			array(
				'streetAddress'   => isset( $src['street'] ) ? trim( (string) $src['street'] ) : '',
				'addressLocality' => isset( $src['city'] ) ? trim( (string) $src['city'] ) : '',
				'addressRegion'   => isset( $src['region'] ) ? trim( (string) $src['region'] ) : '',
				'postalCode'      => isset( $src['postcode'] ) ? trim( (string) $src['postcode'] ) : '',
				'addressCountry'  => isset( $src['country'] ) ? strtoupper( trim( (string) $src['country'] ) ) : '',
			),
			'strlen'
		);
		if ( empty( $address['addressLocality'] ) && empty( $address['streetAddress'] ) ) {
			return null;
		}
		return array_merge( array( '@type' => 'PostalAddress' ), $address );
	}

	/**
	 * Place node.
	 *
	 * @param array $d Fields.
	 * @return array|null
	 */
	private static function place( $d ) {
		$address = self::address( $d );
		if ( ! $address ) {
			return null;
		}
		$place = array(
			'@type'   => 'Place',
			'address' => $address,
		);
		$name  = ! empty( $d['place'] ) ? $d['place'] : ( ! empty( $d['at_business'] ) ? AriSEO_Vars::site_name() : '' );
		if ( '' !== $name ) {
			$place['name'] = $name;
		}
		return $place;
	}

	/**
	 * A local date and time (site time zone) as ISO 8601 with offset.
	 *
	 * @param string $value Y-m-d\TH:i or Y-m-d.
	 * @return string
	 */
	private static function iso( $value ) {
		try {
			$date = new DateTimeImmutable( strlen( $value ) > 10 ? $value : $value . 'T23:59', wp_timezone() );
		} catch ( Exception $e ) {
			return '';
		}
		return $date->format( 'c' );
	}

	/**
	 * Image URL of the post: featured image, else the AriSEO sharing image.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function image( WP_Post $post ) {
		$id = (int) get_post_thumbnail_id( $post );
		$id = $id ? $id : (int) AriSEO_Meta::post( $post->ID, 'og_image_id' );
		$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
		return $url ? (string) $url : '';
	}

	/**
	 * Minutes as ISO 8601 duration.
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	private static function duration( $minutes ) {
		$minutes = (int) $minutes;
		$h       = intdiv( $minutes, 60 );
		$m       = $minutes % 60;
		return 'PT' . ( $h ? $h . 'H' : '' ) . ( $m || ! $h ? $m . 'M' : '' );
	}

	/**
	 * The node for a post, or null when a required value is missing.
	 *
	 * @param WP_Post    $post      Post.
	 * @param string     $type      Type.
	 * @param string     $url       Page URL.
	 * @param array      $ctx       AriSEO context.
	 * @param array|null $publisher Business node.
	 * @return array|null
	 */
	public static function node( WP_Post $post, $type, $url, $ctx, $publisher ) {
		if ( ! self::is_rich( $type ) || self::problems_block( $post, $type ) ) {
			return null;
		}
		$d    = self::data( $post->ID, $type );
		$name = wp_strip_all_tags( get_the_title( $post ) );
		$desc = isset( $ctx['desc'] ) ? (string) $ctx['desc'] : '';
		$img  = self::image( $post );
		$node = array(
			'@type'            => $type,
			'@id'              => $url . '#' . strtolower( $type ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'name'             => $name,
		);
		if ( '' !== $desc && 'JobPosting' !== $type ) {
			$node['description'] = $desc;
		}
		if ( '' !== $img ) {
			$node['image'] = array( $img );
		}
		$currency = function ( $key ) use ( $d ) {
			return ! empty( $d[ $key ] ) ? $d[ $key ] : self::default_currency();
		};

		switch ( $type ) {
			case 'Event':
				$node['startDate'] = self::iso( $d['start'] );
				if ( ! empty( $d['end'] ) ) {
					$node['endDate'] = self::iso( $d['end'] );
				}
				$node['eventStatus']         = 'https://schema.org/' . ( ! empty( $d['status'] ) ? $d['status'] : 'EventScheduled' );
				$node['eventAttendanceMode'] = 'https://schema.org/OfflineEventAttendanceMode';
				$node['location']            = self::place( $d );
				if ( isset( $d['price'] ) ) {
					$offer = array(
						'@type'        => 'Offer',
						'price'        => (string) $d['price'],
						'availability' => 'https://schema.org/' . ( ! empty( $d['availability'] ) ? $d['availability'] : 'InStock' ),
						'url'          => ! empty( $d['ticket_url'] ) ? $d['ticket_url'] : $url,
					);
					if ( '' !== $currency( 'currency' ) ) {
						$offer['priceCurrency'] = $currency( 'currency' );
					}
					$node['offers'] = array( $offer );
				}
				if ( ! empty( $d['performer'] ) ) {
					$node['performer'] = array(
						'@type' => 'PerformingGroup',
						'name'  => $d['performer'],
					);
				}
				if ( $publisher ) {
					$node['organizer'] = array( '@id' => $publisher['@id'] );
				}
				break;

			case 'JobPosting':
				$node['title']       = $name;
				$node['description'] = self::job_description( $post );
				$node['datePosted']  = get_post_time( 'c', true, $post );
				unset( $node['name'] );
				if ( ! empty( $d['valid_through'] ) ) {
					$node['validThrough'] = self::iso( $d['valid_through'] );
				}
				if ( ! empty( $d['employment'] ) ) {
					$node['employmentType'] = array_values( (array) $d['employment'] );
				}
				$node['hiringOrganization'] = $publisher && ! in_array( 'Person', (array) $publisher['@type'], true ) ? array( '@id' => $publisher['@id'] ) : array(
					'@type'  => 'Organization',
					'name'   => AriSEO_Vars::site_name(),
					'sameAs' => home_url( '/' ),
				);
				if ( ! empty( $d['remote'] ) ) {
					$node['jobLocationType']               = 'TELECOMMUTE';
					$node['applicantLocationRequirements'] = array(
						'@type' => 'Country',
						'name'  => $d['remote_country'],
					);
				}
				$place = self::place( $d );
				if ( $place ) {
					$node['jobLocation'] = $place;
				}
				if ( isset( $d['salary_min'] ) || isset( $d['salary_max'] ) ) {
					$value = array(
						'@type'    => 'QuantitativeValue',
						'unitText' => ! empty( $d['salary_unit'] ) ? $d['salary_unit'] : 'YEAR',
					);
					if ( isset( $d['salary_min'], $d['salary_max'] ) && (float) $d['salary_max'] > (float) $d['salary_min'] ) {
						$value['minValue'] = (float) $d['salary_min'];
						$value['maxValue'] = (float) $d['salary_max'];
					} else {
						$value['value'] = (float) ( isset( $d['salary_min'] ) ? $d['salary_min'] : $d['salary_max'] );
					}
					if ( '' !== $currency( 'salary_currency' ) ) {
						$node['baseSalary'] = array(
							'@type'    => 'MonetaryAmount',
							'currency' => $currency( 'salary_currency' ),
							'value'    => $value,
						);
					}
				}
				if ( ! empty( $d['direct_apply'] ) ) {
					$node['directApply'] = true;
				}
				if ( ! empty( $d['job_id'] ) ) {
					$node['identifier'] = array(
						'@type' => 'PropertyValue',
						'name'  => AriSEO_Vars::site_name(),
						'value' => $d['job_id'],
					);
				}
				unset( $node['image'] );
				break;

			case 'Product':
				foreach ( array( 'sku' => 'sku', 'gtin' => 'gtin' ) as $key => $prop ) {
					if ( ! empty( $d[ $key ] ) ) {
						$node[ $prop ] = $d[ $key ];
					}
				}
				if ( ! empty( $d['brand'] ) ) {
					$node['brand'] = array(
						'@type' => 'Brand',
						'name'  => $d['brand'],
					);
				}
				$offer = array(
					'@type'        => 'Offer',
					'price'        => (string) $d['price'],
					'availability' => 'https://schema.org/' . ( ! empty( $d['availability'] ) ? $d['availability'] : 'InStock' ),
					'url'          => $url,
				);
				if ( '' !== $currency( 'currency' ) ) {
					$offer['priceCurrency'] = $currency( 'currency' );
				}
				if ( ! empty( $d['valid_until'] ) ) {
					$offer['priceValidUntil'] = $d['valid_until'];
				}
				if ( $publisher ) {
					$offer['seller'] = array( '@id' => $publisher['@id'] );
				}
				$node['offers'] = array( $offer );
				break;

			case 'Recipe':
				$node['datePublished'] = get_post_time( 'c', true, $post );
				if ( get_userdata( (int) $post->post_author ) ) {
					$node['author'] = array( '@id' => AriSEO_Schema::person_node( (int) $post->post_author )['@id'] );
				}
				$prep = isset( $d['prep'] ) ? (int) $d['prep'] : 0;
				$cook = isset( $d['cook'] ) ? (int) $d['cook'] : 0;
				if ( $prep && $cook ) {
					$node['prepTime'] = self::duration( $prep );
					$node['cookTime'] = self::duration( $cook );
				}
				if ( $prep + $cook ) {
					$node['totalTime'] = self::duration( $prep + $cook );
				}
				foreach ( array( 'yield' => 'recipeYield', 'category' => 'recipeCategory', 'cuisine' => 'recipeCuisine', 'keywords' => 'keywords' ) as $key => $prop ) {
					if ( ! empty( $d[ $key ] ) ) {
						$node[ $prop ] = $d[ $key ];
					}
				}
				if ( isset( $d['calories'] ) ) {
					$node['nutrition'] = array(
						'@type'    => 'NutritionInformation',
						'calories' => $d['calories'] . ' calories', // Google reads the English unit.
					);
				}
				if ( ! empty( $d['ingredients'] ) ) {
					$node['recipeIngredient'] = explode( "\n", $d['ingredients'] );
				}
				if ( ! empty( $d['steps'] ) ) {
					$node['recipeInstructions'] = array();
					foreach ( explode( "\n", $d['steps'] ) as $i => $step ) {
						$node['recipeInstructions'][] = array(
							'@type'    => 'HowToStep',
							'position' => $i + 1,
							'text'     => $step,
						);
					}
				}
				break;
		}

		/**
		 * Filter a per-post rich result node before it is printed.
		 *
		 * @param array   $node Node.
		 * @param WP_Post $post Post.
		 * @param array   $data Fields saved for the type.
		 */
		return apply_filters( 'ariseo_rich_node', $node, $post, $d );
	}

	/**
	 * Problems that stop the node from being printed (expired jobs still print: that is how they expire).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $type Type.
	 * @return bool
	 */
	private static function problems_block( WP_Post $post, $type ) {
		$expired = __( 'Applications have closed: Google treats this job as expired. Unpublish the post when the job is filled.', 'ariseo' );
		return (bool) array_diff( self::problems( $post, $type ), array( $expired ) );
	}

	/**
	 * The job text as Google wants it: the post content as plain HTML (paragraphs and lists kept).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function job_description( WP_Post $post ) {
		$html = do_blocks( strip_shortcodes( (string) $post->post_content ) );
		$html = wpautop( $html );
		$html = wp_kses(
			$html,
			array(
				'p'      => array(),
				'br'     => array(),
				'ul'     => array(),
				'ol'     => array(),
				'li'     => array(),
				'strong' => array(),
				'em'     => array(),
				'b'      => array(),
				'i'      => array(),
				'h2'     => array(),
				'h3'     => array(),
				'h4'     => array(),
			)
		);
		return trim( preg_replace( '/\n{2,}/', "\n", $html ) );
	}
}
