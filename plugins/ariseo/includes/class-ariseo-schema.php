<?php
/**
 * Schema.org JSON-LD as one connected graph.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schema graph builder.
 */
class AriSEO_Schema {

	/**
	 * Print the JSON-LD script.
	 */
	public static function output() {
		if ( ! AriSEO_Options::get( 'schema_enabled' ) ) {
			return;
		}
		$graph = self::graph();
		if ( empty( $graph ) ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
		);
		if ( $json ) {
			echo '<script type="application/ld+json" class="ariseo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and > hex encoded.
		}
	}

	/**
	 * Base URL for @id values.
	 *
	 * @return string
	 */
	private static function home() {
		return trailingslashit( AriSEO_Multilingual::home_url() );
	}

	/**
	 * Language tag, for example nb-NO.
	 *
	 * @return string
	 */
	private static function language() {
		return get_bloginfo( 'language' );
	}

	/**
	 * Build the graph for the current page.
	 *
	 * @return array
	 */
	public static function graph() {
		$ctx   = AriSEO_Context::current();
		$graph = array();
		if ( '404' === $ctx['kind'] ) {
			return array();
		}

		$publisher = self::publisher_node();
		if ( $publisher ) {
			$graph[] = $publisher;
		}

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => self::home() . '#website',
			'url'        => self::home(),
			'name'       => AriSEO_Vars::site_name(),
			'inLanguage' => self::language(),
		);
		$tagline = AriSEO_Vars::tagline();
		if ( '' !== $tagline ) {
			$website['description'] = $tagline;
		}
		if ( $publisher ) {
			$website['publisher'] = array( '@id' => $publisher['@id'] );
		}
		$graph[] = $website;

		$url = '' !== $ctx['url'] ? $ctx['url'] : self::home();
		if ( 'search' === $ctx['kind'] ) {
			$url = get_search_link( $ctx['search'] );
		}

		// Primary image.
		$image_ref = null;
		if ( $ctx['image'] && in_array( $ctx['kind'], array( 'singular', 'front', 'blog' ), true ) ) {
			$image     = self::image_node( $ctx['image'], $url . '#primaryimage' );
			$graph[]   = $image;
			$image_ref = array( '@id' => $image['@id'] );
		}

		// Breadcrumbs.
		$crumb_ref = null;
		if ( AriSEO_Options::get( 'bc_enabled' ) && ! in_array( $ctx['kind'], array( 'front' ), true ) ) {
			$trail = AriSEO_Breadcrumbs::trail();
			if ( count( $trail ) > 1 ) {
				$items = array();
				foreach ( $trail as $i => $crumb ) {
					$item = array(
						'@type'    => 'ListItem',
						'position' => $i + 1,
						'name'     => $crumb['label'],
					);
					if ( ! empty( $crumb['url'] ) && $i < count( $trail ) - 1 ) {
						$item['item'] = $crumb['url'];
					}
					$items[] = $item;
				}
				$crumb_ref = array( '@id' => $url . '#breadcrumb' );
				$graph[]   = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $url . '#breadcrumb',
					'itemListElement' => $items,
				);
			}
		}

		// The page itself.
		$page_type = 'WebPage';
		$post      = $ctx['post'] instanceof WP_Post ? $ctx['post'] : null;
		$article   = '';
		$rich      = '';
		switch ( $ctx['kind'] ) {
			case 'term':
			case 'pt_archive':
			case 'date':
			case 'blog':
				$page_type = 'CollectionPage';
				break;
			case 'author':
				$page_type = 'ProfilePage';
				break;
			case 'search':
				$page_type = 'SearchResultsPage';
				break;
			case 'singular':
				$chosen = $post ? AriSEO_Meta::post( $post->ID, 'schema' ) : '';
				$chosen = '' !== $chosen ? $chosen : (string) AriSEO_Options::get( 'pt_' . $post->post_type . '_schema' );
				if ( in_array( $chosen, array( 'AboutPage', 'ContactPage' ), true ) ) {
					$page_type = $chosen;
				} elseif ( in_array( $chosen, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) && ! ( 'product' === $post->post_type && AriSEO_WooCommerce::active() ) ) {
					$article = $chosen;
				} elseif ( $post ) {
					$rich = AriSEO_Rich::type_for( $post );
				}
				break;
		}

		$webpage = array(
			'@type'      => $page_type,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => '' !== $ctx['title'] ? $ctx['title'] : wp_get_document_title(),
			'isPartOf'   => array( '@id' => self::home() . '#website' ),
			'inLanguage' => self::language(),
		);
		if ( '' !== $ctx['desc'] ) {
			$webpage['description'] = $ctx['desc'];
		}
		if ( $image_ref ) {
			$webpage['primaryImageOfPage'] = $image_ref;
			$webpage['image']              = $image_ref;
		}
		if ( $crumb_ref ) {
			$webpage['breadcrumb'] = $crumb_ref;
		}
		if ( $post && in_array( $ctx['kind'], array( 'singular', 'front' ), true ) ) {
			$webpage['datePublished'] = get_post_time( 'c', true, $post );
			$webpage['dateModified']  = get_post_modified_time( 'c', true, $post );
		}
		if ( 'front' === $ctx['kind'] && $publisher ) {
			$webpage['about'] = array( '@id' => $publisher['@id'] );
		}
		if ( 'author' === $ctx['kind'] && $ctx['user'] instanceof WP_User ) {
			$person              = self::person_node( $ctx['user']->ID );
			$graph[]             = $person;
			$webpage['mainEntity'] = array( '@id' => $person['@id'] );
		}
		$rich_node = $rich && $post && ! post_password_required( $post ) ? AriSEO_Rich::node( $post, $rich, $url, $ctx, $publisher ) : null;
		if ( $rich_node ) {
			$webpage['mainEntity'] = array( '@id' => $rich_node['@id'] );
		}
		$graph[] = $webpage;
		if ( $rich_node ) {
			if ( isset( $rich_node['author']['@id'] ) && ( ! $publisher || $rich_node['author']['@id'] !== $publisher['@id'] ) ) {
				$graph[] = self::person_node( (int) $post->post_author );
			}
			$graph[] = $rich_node;
		}

		if ( $article && $post && ! post_password_required( $post ) ) {
			if ( get_userdata( (int) $post->post_author ) ) {
				$author_node = self::person_node( (int) $post->post_author );
				if ( ! $publisher || $author_node['@id'] !== $publisher['@id'] ) {
					$graph[] = $author_node;
				}
				$author_ref = array( '@id' => $author_node['@id'] );
			} elseif ( $publisher ) {
				// Posts without a valid author are credited to the site owner.
				$author_ref = array( '@id' => $publisher['@id'] );
			} else {
				$author_ref = null;
			}
			$node = array(
				'@type'            => $article,
				'@id'              => $url . '#article',
				'isPartOf'         => array( '@id' => $url . '#webpage' ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'headline'         => self::headline( $post ),
				'datePublished'    => get_post_time( 'c', true, $post ),
				'dateModified'     => get_post_modified_time( 'c', true, $post ),
				'inLanguage'       => self::language(),
			);
			if ( $author_ref ) {
				$node['author'] = array( $author_ref );
			}
			if ( $publisher ) {
				$node['publisher'] = array( '@id' => $publisher['@id'] );
			}
			if ( '' !== $ctx['desc'] ) {
				$node['description'] = $ctx['desc'];
			}
			if ( $image_ref ) {
				$node['image']        = $image_ref;
				$node['thumbnailUrl'] = $ctx['image']['url'];
			}
			$words = self::word_count( $post );
			if ( $words ) {
				$node['wordCount'] = $words;
			}
			$tax  = AriSEO_Vars::main_taxonomy( $post->post_type );
			$main = $tax ? AriSEO_Meta::primary_term( $post->ID, $tax ) : null;
			if ( $main ) {
				$node['articleSection'] = array( AriSEO_Vars::term_name( $main ) );
			}
			$tags = get_the_terms( $post, 'post_tag' );
			if ( $tags && ! is_wp_error( $tags ) ) {
				$node['keywords'] = array_map( array( 'AriSEO_Vars', 'term_name' ), array_values( $tags ) );
			}
			if ( comments_open( $post ) || (int) $post->comment_count > 0 ) {
				$node['commentCount'] = (int) $post->comment_count;
			}
			$graph[] = $node;
		}

		/**
		 * Filter the schema graph before it is printed.
		 *
		 * @param array $graph Nodes.
		 * @param array $ctx   Context.
		 */
		return apply_filters( 'ariseo_schema_graph', $graph, $ctx );
	}

	/**
	 * Headline limited to 110 characters, as Google recommends.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function headline( WP_Post $post ) {
		$title = AriSEO_Vars::post_title( $post );
		return mb_strlen( $title ) > 110 ? AriSEO_Vars::trim_text( $title, 109 ) : $title;
	}

	/**
	 * Word count of a post.
	 *
	 * @param WP_Post $post Post.
	 * @return int
	 */
	private static function word_count( WP_Post $post ) {
		return AriSEO_Fields::word_count( $post->post_content );
	}

	/**
	 * ImageObject node.
	 *
	 * @param array  $img Image data.
	 * @param string $id  @id.
	 * @return array
	 */
	private static function image_node( array $img, $id ) {
		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => $id,
			'url'        => $img['url'],
			'contentUrl' => $img['url'],
			'inLanguage' => self::language(),
		);
		if ( ! empty( $img['width'] ) ) {
			$node['width'] = (int) $img['width'];
		}
		if ( ! empty( $img['height'] ) ) {
			$node['height'] = (int) $img['height'];
		}
		if ( ! empty( $img['alt'] ) ) {
			$node['caption'] = $img['alt'];
		}
		return $node;
	}

	/**
	 * Organization, LocalBusiness or Person behind the site.
	 *
	 * @return array|null
	 */
	public static function publisher_node() {
		if ( 'person' === AriSEO_Options::get( 'kg_type' ) ) {
			$uid = (int) AriSEO_Options::get( 'person_user_id' );
			if ( $uid && get_userdata( $uid ) ) {
				$node = self::person_node( $uid );
				$node['@type'] = array( 'Person', 'Organization' );
				$logo          = self::logo_node( $node['@id'] . '#logo' );
				if ( $logo ) {
					$node['logo'] = $logo;
				}
				$policy = AriSEO_WooCommerce::return_policy();
				if ( $policy ) {
					$node['hasMerchantReturnPolicy'] = $policy;
				}
				return $node;
			}
		}

		$name = trim( (string) AriSEO_Options::get( 'org_name' ) );
		$name = '' !== $name ? $name : AriSEO_Vars::site_name();
		$id   = self::home() . '#organization';
		$node = array(
			'@type' => 'Organization',
			'@id'   => $id,
			'name'  => $name,
			'url'   => self::home(),
		);
		$logo = self::logo_node( self::home() . '#logo' );
		if ( $logo ) {
			$node['logo']  = $logo;
			$node['image'] = array( '@id' => $logo['@id'] );
		}
		$same = self::same_as( (string) AriSEO_Options::get( 'social_profiles' ) );
		if ( $same ) {
			$node['sameAs'] = $same;
		}

		if ( AriSEO_Options::get( 'local_enabled' ) ) {
			$node = array_merge( $node, self::local_business() );
		}
		$policy = AriSEO_WooCommerce::return_policy();
		if ( $policy ) {
			$node['hasMerchantReturnPolicy'] = $policy;
		}
		return $node;
	}

	/**
	 * LocalBusiness properties.
	 *
	 * @return array
	 */
	private static function local_business() {
		$type = (string) AriSEO_Options::get( 'local_type' );
		$type = array_key_exists( $type, AriSEO_Options::local_types() ) ? $type : 'LocalBusiness';
		$out  = array( '@type' => $type );

		$address = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => AriSEO_Options::get( 'local_street' ),
				'addressLocality' => AriSEO_Options::get( 'local_city' ),
				'addressRegion'   => AriSEO_Options::get( 'local_region' ),
				'postalCode'      => AriSEO_Options::get( 'local_postcode' ),
				'addressCountry'  => AriSEO_Options::get( 'local_country' ),
			)
		);
		if ( count( $address ) > 1 ) {
			$out['address'] = $address;
		}
		foreach ( array(
			'telephone'  => 'local_phone',
			'email'      => 'local_email',
			'priceRange' => 'local_price',
		) as $prop => $key ) {
			$val = trim( (string) AriSEO_Options::get( $key ) );
			if ( '' !== $val ) {
				$out[ $prop ] = $val;
			}
		}
		$lat = trim( (string) AriSEO_Options::get( 'local_lat' ) );
		$lng = trim( (string) AriSEO_Options::get( 'local_lng' ) );
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			$out['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $lat,
				'longitude' => (float) $lng,
			);
		}
		$hours = self::opening_hours( (string) AriSEO_Options::get( 'local_hours' ) );
		if ( $hours ) {
			$out['openingHoursSpecification'] = $hours;
		}
		return $out;
	}

	/**
	 * Parse opening hours lines such as "Mo-Fr 08:00-16:00" or "Sa 10:00-14:00".
	 *
	 * @param string $text One rule per line.
	 * @return array
	 */
	public static function opening_hours( $text ) {
		$days  = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
		$short = array( 'mo', 'tu', 'we', 'th', 'fr', 'sa', 'su' );
		$out   = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( $line );
			if ( ! preg_match( '/^([A-Za-z,\-\s]+?)\s+(\d{1,2})[:.](\d{2})\s*-\s*(\d{1,2})[:.](\d{2})$/', $line, $m ) ) {
				continue;
			}
			$list = array();
			foreach ( explode( ',', $m[1] ) as $part ) {
				$range = array_map( 'trim', explode( '-', strtolower( trim( $part ) ) ) );
				$idx   = array();
				foreach ( $range as $r ) {
					$k = array_search( substr( $r, 0, 2 ), $short, true );
					if ( false === $k ) {
						$idx = array();
						break;
					}
					$idx[] = $k;
				}
				if ( 1 === count( $idx ) ) {
					$list[] = $days[ $idx[0] ];
				} elseif ( 2 === count( $idx ) && $idx[0] <= $idx[1] ) {
					for ( $d = $idx[0]; $d <= $idx[1]; $d++ ) {
						$list[] = $days[ $d ];
					}
				}
			}
			if ( ! $list ) {
				continue;
			}
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( array_unique( $list ) ),
				'opens'     => sprintf( '%02d:%s', $m[2], $m[3] ),
				'closes'    => sprintf( '%02d:%s', $m[4], $m[5] ),
			);
		}
		return $out;
	}

	/**
	 * Logo ImageObject: AriSEO logo, theme custom logo, then site icon.
	 *
	 * @param string $id @id.
	 * @return array|null
	 */
	private static function logo_node( $id ) {
		$logo_id = (int) AriSEO_Options::get( 'org_logo_id' );
		if ( ! $logo_id ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
		}
		if ( ! $logo_id ) {
			$logo_id = (int) get_option( 'site_icon' );
		}
		$img = $logo_id ? AriSEO_Context::image_data( $logo_id ) : null;
		if ( ! $img ) {
			return null;
		}
		$node = self::image_node( $img, $id );
		if ( empty( $node['caption'] ) ) {
			$name = trim( (string) AriSEO_Options::get( 'org_name' ) );
			$node['caption'] = '' !== $name ? $name : AriSEO_Vars::site_name();
		}
		return $node;
	}

	/**
	 * Person node for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public static function person_node( $user_id ) {
		$user = get_userdata( $user_id );
		$node = array(
			'@type' => 'Person',
			'@id'   => self::home() . '#/schema/person/' . md5( (string) $user_id . wp_salt( 'nonce' ) ),
			'name'  => $user ? $user->display_name : __( 'Anonymous', 'ariseo' ),
		);
		if ( ! $user ) {
			return $node;
		}
		if ( ! AriSEO_Options::get( 'author_disable' ) ) {
			$node['url'] = get_author_posts_url( $user_id );
		} elseif ( $user->user_url ) {
			$node['url'] = $user->user_url;
		}
		$bio = trim( wp_strip_all_tags( (string) $user->description, true ) );
		if ( '' !== $bio ) {
			$node['description'] = $bio;
		}
		$avatar = get_avatar_url( $user_id, array( 'size' => 256 ) );
		if ( $avatar ) {
			$node['image'] = array(
				'@type'      => 'ImageObject',
				'@id'        => self::home() . '#/schema/person/image/' . md5( (string) $user_id . wp_salt( 'nonce' ) ),
				'url'        => $avatar,
				'contentUrl' => $avatar,
				'caption'    => $user->display_name,
			);
		}
		$links = array( $user->user_url );
		foreach ( array_keys( AriSEO_Plugin::contact_methods() ) as $key ) {
			$value = (string) get_user_meta( $user_id, $key, true );
			if ( 'twitter' === $key && '' !== $value && ! preg_match( '#^https?://#i', $value ) ) {
				$handle = AriSEO_Head::handle( $value );
				$value  = '' !== $handle ? 'https://x.com/' . substr( $handle, 1 ) : '';
			}
			$links[] = $value;
		}
		$same = self::same_as( implode( "\n", array_filter( array_map( 'strval', $links ) ) ) );
		if ( $same ) {
			$node['sameAs'] = $same;
		}
		return $node;
	}

	/**
	 * Clean list of profile URLs.
	 *
	 * @param string $text URLs, one per line.
	 * @return string[]
	 */
	public static function same_as( $text ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,]+/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '#^https?://[^\s/]+\.[^\s]+$#i', $line ) ) {
				continue;
			}
			$url = esc_url_raw( $line, array( 'http', 'https' ) );
			if ( $url ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
