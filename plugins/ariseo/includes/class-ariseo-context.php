<?php
/**
 * Works out the SEO data for the current request (or for a given post or term).
 *
 * Every output (title, meta tags, schema, breadcrumbs) reads from here so they
 * always agree with each other.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Request context resolver.
 */
class AriSEO_Context {

	/**
	 * Resolved context for the main query.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Forget the cached context (tests, or a second main query).
	 */
	public static function reset() {
		self::$current = null;
	}

	/**
	 * Context of the current front-end request.
	 *
	 * @return array
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}
		$ctx = self::resolve();
		/**
		 * Filter the resolved SEO context for the current page.
		 *
		 * Keys: kind, post, term, user, pt, title, desc, canonical, noindex,
		 * nofollow, og_title, og_desc, og_type, image, url, paged, max_pages.
		 *
		 * @param array $ctx Context.
		 */
		self::$current = apply_filters( 'ariseo_context', $ctx );
		return self::$current;
	}

	/**
	 * Build the context from the main query.
	 *
	 * @return array
	 */
	private static function resolve() {
		global $wp_query;

		$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$ctx   = array(
			'kind'      => 'other',
			'post'      => null,
			'term'      => null,
			'user'      => null,
			'pt'        => null,
			'search'    => '',
			'date_label' => '',
			'paged'      => $paged,
			'max_pages' => isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0,
			'title'     => '',
			'desc'      => '',
			'canonical' => '',
			'noindex'   => false,
			'nofollow'  => false,
			'og_title'  => '',
			'og_desc'   => '',
			'og_type'   => 'website',
			'image'     => null,
			'url'       => '',
		);

		if ( is_front_page() && is_home() ) {
			// Latest posts on the front page.
			$ctx['kind']      = 'front';
			$ctx['title']     = AriSEO_Vars::replace( AriSEO_Options::get( 'home_title' ), $ctx );
			$ctx['desc']      = AriSEO_Vars::replace( AriSEO_Options::get( 'home_desc' ), $ctx );
			$ctx['url']       = self::paginate( AriSEO_Multilingual::home_url(), $paged );
			$ctx['canonical'] = $ctx['url'];
			$ctx['image']     = self::default_image();
		} elseif ( is_singular() || ( is_home() && get_option( 'page_for_posts' ) ) ) {
			$post = is_home() ? get_post( (int) get_option( 'page_for_posts' ) ) : get_queried_object();
			if ( $post instanceof WP_Post ) {
				$ctx['kind'] = is_home() ? 'blog' : 'singular';
				$ctx         = array_merge( $ctx, self::for_post( $post, $ctx ) );
				$ctx['kind'] = is_front_page() ? 'front' : ( is_home() ? 'blog' : 'singular' );
				if ( is_home() ) {
					$ctx['url']       = self::paginate( get_permalink( $post ), $paged );
					$ctx['canonical'] = $ctx['noindex'] ? '' : ( AriSEO_Meta::post( $post->ID, 'canonical' ) ? $ctx['canonical'] : $ctx['url'] );
					$ctx['og_type']   = 'website';
				}
				if ( is_front_page() ) {
					$ctx['og_type'] = 'website';
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$ctx         = array_merge( $ctx, self::for_term( $term, $ctx ) );
				$ctx['kind'] = 'term';
			}
		} elseif ( is_post_type_archive() ) {
			$pt = get_queried_object();
			if ( ! $pt instanceof WP_Post_Type ) {
				$name = get_query_var( 'post_type' );
				$pt   = get_post_type_object( is_array( $name ) ? reset( $name ) : $name );
			}
			if ( $pt ) {
				$ctx['kind']    = 'pt_archive';
				$ctx['pt']      = $pt;
				$ctx['title']   = AriSEO_Vars::replace( AriSEO_Options::get( 'ptarchive_' . $pt->name . '_title' ), $ctx );
				$ctx['desc']    = AriSEO_Vars::replace( AriSEO_Options::get( 'ptarchive_' . $pt->name . '_desc' ), $ctx );
				$ctx['noindex'] = (bool) AriSEO_Options::get( 'ptarchive_' . $pt->name . '_noindex' );
				$link           = get_post_type_archive_link( $pt->name );
				$ctx['url']     = $link ? self::paginate( $link, $paged ) : '';
				$ctx['image']   = self::default_image();
			}
		} elseif ( is_author() ) {
			$user = get_queried_object();
			if ( $user instanceof WP_User ) {
				$ctx['kind']    = 'author';
				$ctx['user']    = $user;
				$ctx['title']   = AriSEO_Vars::replace( AriSEO_Options::get( 'author_title' ), $ctx );
				$ctx['desc']    = AriSEO_Vars::replace( AriSEO_Options::get( 'author_desc' ), $ctx );
				$ctx['noindex'] = (bool) AriSEO_Options::get( 'author_noindex' ) || 0 === (int) count_user_posts( $user->ID, self::indexable_post_types(), true );
				$ctx['url']     = self::paginate( get_author_posts_url( $user->ID ), $paged );
				$ctx['og_type'] = 'profile';
				$avatar         = get_avatar_url( $user->ID, array( 'size' => 512 ) );
				$ctx['image']   = $avatar ? array(
					'url'    => $avatar,
					'width'  => 512,
					'height' => 512,
					'alt'    => $user->display_name,
					'id'     => 0,
				) : self::default_image();
			}
		} elseif ( is_date() ) {
			$ctx['kind'] = 'date';
			if ( is_day() ) {
				$ctx['date_label'] = get_the_date();
				$link              = get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) );
			} elseif ( is_month() ) {
				$ctx['date_label'] = get_the_date( 'F Y' );
				$link              = get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) );
			} else {
				$ctx['date_label'] = get_the_date( 'Y' );
				$link              = get_year_link( get_query_var( 'year' ) );
			}
			$ctx['title']   = AriSEO_Vars::replace( AriSEO_Options::get( 'date_title' ), $ctx );
			$ctx['noindex'] = (bool) AriSEO_Options::get( 'date_noindex' );
			$ctx['url']     = self::paginate( $link, $paged );
			$ctx['image']   = self::default_image();
		} elseif ( is_search() ) {
			$ctx['kind']    = 'search';
			$ctx['search']  = get_search_query( false );
			$ctx['title']   = AriSEO_Vars::replace( AriSEO_Options::get( 'search_title' ), $ctx );
			$ctx['noindex'] = true;
			$ctx['image']   = self::default_image();
		} elseif ( is_404() ) {
			$ctx['kind']    = '404';
			$ctx['title']   = AriSEO_Vars::replace( AriSEO_Options::get( 'notfound_title' ), $ctx );
			$ctx['noindex'] = true;
		}

		// A singular page asked for a page number it does not have (/page/9/ on a static front page).
		if ( in_array( $ctx['kind'], array( 'singular', 'front' ), true ) && $ctx['post'] instanceof WP_Post && $ctx['paged'] > max( 1, (int) $ctx['max_pages'] ) ) {
			$ctx['paged'] = 1;
			$permalink    = 'front' === $ctx['kind'] ? AriSEO_Multilingual::home_url() : get_permalink( $ctx['post'] );
			if ( ! $ctx['noindex'] && '' === AriSEO_Meta::post( $ctx['post']->ID, 'canonical' ) ) {
				$ctx['canonical'] = $permalink;
			}
			$ctx['url'] = $permalink;
		}

		// Paginated pages need unique titles even when a custom title has no %page%.
		if ( $ctx['paged'] > 1 && '' !== $ctx['title'] && '404' !== $ctx['kind'] ) {
			$page_label = AriSEO_Vars::value( 'page', $ctx );
			if ( '' !== $page_label && false === strpos( $ctx['title'], $page_label ) ) {
				$ctx['title'] .= ' ' . AriSEO_Options::separator() . ' ' . $page_label;
			}
		}

		if ( '' === $ctx['canonical'] && ! $ctx['noindex'] && '' !== $ctx['url'] ) {
			$ctx['canonical'] = $ctx['url'];
		}
		if ( $ctx['noindex'] ) {
			$ctx['canonical'] = '';
		}
		if ( '' === $ctx['og_title'] ) {
			$ctx['og_title'] = $ctx['title'];
		}
		if ( '' === $ctx['og_desc'] ) {
			$ctx['og_desc'] = $ctx['desc'];
		}
		if ( '' === $ctx['url'] ) {
			$ctx['url'] = $ctx['canonical'];
		}
		return $ctx;
	}

	/**
	 * SEO data for one post. Also used by schema, the editor and llms.txt.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $base Base context (paged etc.).
	 * @return array
	 */
	public static function for_post( WP_Post $post, array $base = array() ) {
		$ctx         = array_merge(
			array(
				'paged'     => 1,
				'max_pages' => 0,
			),
			$base
		);
		$ctx['post'] = $post;
		$ctx['pt']   = get_post_type_object( $post->post_type );
		$id          = $post->ID;
		$is_front    = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $id;

		// Paginated posts (<!--nextpage-->) report their own page count.
		if ( ! isset( $base['kind'] ) || 'blog' !== $base['kind'] ) {
			$pages            = substr_count( $post->post_content, '<!--nextpage-->' ) + 1;
			$ctx['max_pages'] = $pages > 1 ? $pages : 0;
		}

		$custom_title = AriSEO_Meta::post( $id, 'title' );
		if ( '' !== $custom_title ) {
			$title = AriSEO_Vars::replace( $custom_title, $ctx );
		} elseif ( $is_front ) {
			$title = AriSEO_Vars::replace( AriSEO_Options::get( 'home_title' ), $ctx );
		} else {
			$title = AriSEO_Vars::replace( AriSEO_Options::get( 'pt_' . $post->post_type . '_title' ), $ctx );
		}

		$custom_desc = AriSEO_Meta::post( $id, 'desc' );
		if ( '' !== $custom_desc ) {
			$desc = AriSEO_Vars::replace( $custom_desc, $ctx );
		} elseif ( $is_front && '' !== trim( (string) AriSEO_Options::get( 'home_desc' ) ) ) {
			$desc = AriSEO_Vars::replace( AriSEO_Options::get( 'home_desc' ), $ctx );
		} else {
			$desc = AriSEO_Vars::replace( AriSEO_Options::get( 'pt_' . $post->post_type . '_desc' ), $ctx );
		}

		$robots = AriSEO_Meta::post( $id, 'noindex' );
		if ( '1' === $robots ) {
			$noindex = true;
		} elseif ( '2' === $robots ) {
			$noindex = false;
		} else {
			$noindex = (bool) AriSEO_Options::get( 'pt_' . $post->post_type . '_noindex' );
		}
		if ( ( 'publish' !== $post->post_status && 'inherit' !== $post->post_status ) || '' !== $post->post_password ) {
			// Drafts, private and password-protected content never belong in search results.
			$noindex = true;
		}

		$url       = wp_get_canonical_url( $post );
		$url       = $url ? $url : get_permalink( $post );
		$canonical = AriSEO_Meta::post( $id, 'canonical' );
		$canonical = '' !== $canonical ? $canonical : $url;

		$og_title = AriSEO_Meta::post( $id, 'og_title' );
		$og_desc  = AriSEO_Meta::post( $id, 'og_desc' );

		return array(
			'post'      => $post,
			'pt'        => $ctx['pt'],
			'max_pages' => $ctx['max_pages'],
			'title'     => $title,
			'desc'      => $desc,
			'noindex'   => $noindex,
			'nofollow'  => '1' === AriSEO_Meta::post( $id, 'nofollow' ),
			'canonical' => $noindex ? '' : $canonical,
			'url'       => $url,
			'og_title'  => '' !== $og_title ? AriSEO_Vars::replace( $og_title, $ctx ) : $title,
			'og_desc'   => '' !== $og_desc ? AriSEO_Vars::replace( $og_desc, $ctx ) : $desc,
			'og_type'   => $is_front ? 'website' : 'article',
			'image'     => self::post_image( $post ),
		);
	}

	/**
	 * SEO data for one term.
	 *
	 * @param WP_Term $term Term.
	 * @param array   $base Base context.
	 * @return array
	 */
	public static function for_term( WP_Term $term, array $base = array() ) {
		$ctx         = array_merge(
			array(
				'paged'     => 1,
				'max_pages' => 0,
			),
			$base
		);
		$ctx['term'] = $term;
		$id          = $term->term_id;
		$tax         = $term->taxonomy;

		$custom_title = AriSEO_Meta::term( $id, 'title' );
		$title        = AriSEO_Vars::replace( '' !== $custom_title ? $custom_title : AriSEO_Options::get( 'tax_' . $tax . '_title' ), $ctx );
		$custom_desc  = AriSEO_Meta::term( $id, 'desc' );
		$desc         = AriSEO_Vars::replace( '' !== $custom_desc ? $custom_desc : AriSEO_Options::get( 'tax_' . $tax . '_desc' ), $ctx );

		$robots = AriSEO_Meta::term( $id, 'noindex' );
		if ( '1' === $robots ) {
			$noindex = true;
		} elseif ( '2' === $robots ) {
			$noindex = false;
		} else {
			$noindex = (bool) AriSEO_Options::get( 'tax_' . $tax . '_noindex' );
		}

		$link      = get_term_link( $term );
		$url       = is_wp_error( $link ) ? '' : self::paginate( $link, (int) $ctx['paged'] );
		$canonical = AriSEO_Meta::term( $id, 'canonical' );
		$canonical = '' !== $canonical && (int) $ctx['paged'] < 2 ? $canonical : $url;

		$og_title = AriSEO_Meta::term( $id, 'og_title' );
		$og_desc  = AriSEO_Meta::term( $id, 'og_desc' );
		$image_id = (int) AriSEO_Meta::term( $id, 'og_image_id' );

		return array(
			'term'      => $term,
			'title'     => $title,
			'desc'      => $desc,
			'noindex'   => $noindex,
			'nofollow'  => '1' === AriSEO_Meta::term( $id, 'nofollow' ),
			'canonical' => $noindex ? '' : $canonical,
			'url'       => $url,
			'og_title'  => '' !== $og_title ? AriSEO_Vars::replace( $og_title, $ctx ) : $title,
			'og_desc'   => '' !== $og_desc ? AriSEO_Vars::replace( $og_desc, $ctx ) : $desc,
			'image'     => $image_id ? self::image_data( $image_id ) : self::default_image(),
		);
	}

	/**
	 * Add pagination to an archive URL.
	 *
	 * @param string $url   Base URL.
	 * @param int    $paged Page number.
	 * @return string
	 */
	public static function paginate( $url, $paged ) {
		if ( $paged < 2 || '' === $url ) {
			return $url;
		}
		global $wp_rewrite;
		if ( $wp_rewrite && $wp_rewrite->using_permalinks() && false === strpos( $url, '?' ) ) {
			return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
		}
		return add_query_arg( 'paged', $paged, $url );
	}

	/**
	 * Post types whose posts can be indexed.
	 *
	 * @return string[]
	 */
	public static function indexable_post_types() {
		$types = array();
		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			if ( 'attachment' !== $name && ! AriSEO_Options::get( 'pt_' . $name . '_noindex' ) ) {
				$types[] = $name;
			}
		}
		return $types;
	}

	/**
	 * Best image for a post: chosen social image, featured image, first image in content, site default.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	public static function post_image( WP_Post $post ) {
		$id = (int) AriSEO_Meta::post( $post->ID, 'og_image_id' );
		if ( $id && ( $data = self::image_data( $id ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			return $data;
		}
		if ( 'attachment' === $post->post_type && wp_attachment_is_image( $post ) ) {
			$data = self::image_data( $post->ID );
			if ( $data ) {
				return $data;
			}
		}
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb && ( $data = self::image_data( $thumb ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			return $data;
		}
		if ( ! post_password_required( $post ) ) {
			$images = self::content_images( $post->post_content, 1 );
			if ( $images ) {
				return $images[0];
			}
		}
		return self::default_image();
	}

	/**
	 * Images found in post content (used for og:image fallback and image sitemaps).
	 *
	 * @param string $content Post content.
	 * @param int    $limit   Max images.
	 * @return array[]
	 */
	public static function content_images( $content, $limit = 10 ) {
		$found = array();
		if ( false === stripos( (string) $content, '<img' ) ) {
			return $found;
		}
		if ( ! preg_match_all( '/<img\s[^>]*>/i', $content, $tags ) ) {
			return $found;
		}
		$seen = array();
		foreach ( $tags[0] as $tag ) {
			if ( count( $found ) >= $limit ) {
				break;
			}
			if ( preg_match( '/wp-image-(\d+)/', $tag, $idm ) ) {
				$data = self::image_data( (int) $idm[1] );
				if ( $data && ! isset( $seen[ $data['url'] ] ) ) {
					$seen[ $data['url'] ] = true;
					$found[]              = $data;
					continue;
				}
			}
			if ( preg_match( '/\ssrc=(["\'])(.*?)\1/i', $tag, $src ) ) {
				$url = html_entity_decode( $src[2], ENT_QUOTES );
				if ( 0 === strpos( $url, 'data:' ) || isset( $seen[ $url ] ) ) {
					continue;
				}
				if ( 0 === strpos( $url, '//' ) ) {
					$url = set_url_scheme( $url );
				} elseif ( 0 === strpos( $url, '/' ) ) {
					$url = home_url( $url );
				}
				if ( ! preg_match( '#^https?://#i', $url ) ) {
					continue;
				}
				$alt = preg_match( '/\salt=(["\'])(.*?)\1/i', $tag, $altm ) ? html_entity_decode( $altm[2], ENT_QUOTES ) : '';
				$w   = preg_match( '/\swidth=["\']?(\d+)/i', $tag, $wm ) ? (int) $wm[1] : 0;
				$h   = preg_match( '/\sheight=["\']?(\d+)/i', $tag, $hm ) ? (int) $hm[1] : 0;

				$seen[ $url ] = true;
				$found[]      = array(
					'url'    => esc_url_raw( $url ),
					'width'  => $w,
					'height' => $h,
					'alt'    => $alt,
					'id'     => 0,
				);
			}
		}
		return $found;
	}

	/**
	 * Image data for an attachment, using a large size suited for social cards.
	 *
	 * @param int $id Attachment ID.
	 * @return array|null
	 */
	public static function image_data( $id ) {
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		/**
		 * Image size used for og:image and schema.
		 *
		 * @param string $size Size name.
		 */
		$size = apply_filters( 'ariseo_image_size', 'full' );
		$src  = wp_get_attachment_image_src( $id, $size );
		if ( ! $src ) {
			return null;
		}
		return array(
			'url'    => $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ),
			'id'     => (int) $id,
			'type'   => get_post_mime_type( $id ),
		);
	}

	/**
	 * Site-wide default social image (falls back to the site icon).
	 *
	 * @return array|null
	 */
	public static function default_image() {
		$id = (int) AriSEO_Options::get( 'default_og_image_id' );
		if ( $id && ( $data = self::image_data( $id ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			return $data;
		}
		$icon = (int) get_option( 'site_icon' );
		return $icon ? self::image_data( $icon ) : null;
	}
}
