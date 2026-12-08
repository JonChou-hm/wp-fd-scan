<?php
/**
 * Frontend titles and descriptions.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Outputs supported page metadata. */
class EMIANO_SEO_Frontend {
	/** Register hooks. */
	public function __construct() {
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'pre_get_document_title', array( $this, 'title' ) );
		add_action( 'wp_head', array( $this, 'description' ) );
		add_action( 'wp_head', array( $this, 'social' ) );
		add_action( 'wp', array( $this, 'register_canonical' ) );
	}

	/** Determine whether this plugin sets the current page to noindex. */
	public static function noindex() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		$type = EMIANO_SEO_Settings::current_type();
		if ( '' === $type ) {
			return false;
		}
		$settings = EMIANO_SEO_Settings::get();
		return in_array( (string) $type, array_map( 'strval', $settings['robots_noindex'] ), true )
			|| ( ( is_singular() || ( is_home() && ! is_front_page() ) ) && '1' === get_post_meta( get_queried_object_id(), '_emiano_seo_noindex', true ) )
			|| ( $settings['robots_paged_noindex'] && ! is_singular() && (int) get_query_var( 'paged' ) > 1 );
	}

	/** Add search engine directives without removing core directives.
	 * @param array $robots Existing directives.
	 * @return array
	 */
	public function robots( $robots ) {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || '' === EMIANO_SEO_Settings::current_type() ) {
			return $robots;
		}
		if ( self::noindex() ) {
			$robots['noindex'] = true;
		}
		if ( ( is_singular() || ( is_home() && ! is_front_page() ) ) && '1' === get_post_meta( get_queried_object_id(), '_emiano_seo_nofollow', true ) ) {
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/** Resolve a field for the current page.
	 * @param string $field Field name.
	 */
	public static function resolve( $field ) {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		$type = EMIANO_SEO_Settings::current_type();
		if ( '' === $type ) {
			return '';
		}
		$template = '';
		if ( is_singular() || ( is_home() && ! is_front_page() ) || ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) ) {
			$template = get_post_meta( get_queried_object_id(), '_emiano_seo_' . $field, true );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$template = get_term_meta( get_queried_object_id(), '_emiano_seo_' . $field, true );
		}
		return EMIANO_SEO_Variables::replace( '' !== trim( $template ) ? $template : EMIANO_SEO_Settings::template( $type, $field ) );
	}

	/** Filter the document title.
	 * @param string $title Existing title.
	 */
	public function title( $title ) {
		$value = self::resolve( 'title' );
		return '' !== $value ? $value : $title;
	}

	/** Print one nonempty description. */
	public function description() {
		$settings = EMIANO_SEO_Settings::get();
		if ( ! $settings['output_description'] ) {
			return;
		}
		$value = self::resolve( 'description' );
		if ( '' !== $value ) {
			echo '<meta name="description" content="' . esc_attr( $value ) . '">' . "\n";
		}
	}
	/** Print social metadata for supported pages. */
	public function social() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || '' === EMIANO_SEO_Settings::current_type() ) {
			return;
		}
		$settings = EMIANO_SEO_Settings::get();
		if ( ! $settings['output_social'] ) {
			return;
		}
		$post = is_singular() || ( is_home() && ! is_front_page() ) ? get_queried_object() : null;
		$tags = array();
		foreach ( array( 'title', 'description' ) as $field ) {
			$value = $post ? get_post_meta( $post->ID, '_emiano_seo_og_' . $field, true ) : '';
			$tags[ 'og:' . $field ] = '' !== trim( $value ) ? EMIANO_SEO_Variables::replace( $value ) : ( 'title' === $field ? wp_get_document_title() : self::resolve( $field ) );
		}
		$url = self::page_url();
		if ( $url ) {
			$tags['og:url'] = $url;
		}
		$tags['og:type'] = $post && ! is_front_page() && ! is_home() ? 'article' : 'website';
		$tags['og:site_name'] = get_bloginfo( 'name' );
		$locale = get_locale();
		$locale_map = array( 'ja' => 'ja_JP' );
		if ( false === strpos( $locale, '_' ) ) {
			$locale = isset( $locale_map[ $locale ] ) ? $locale_map[ $locale ] : '';
		}
		$tags['og:locale'] = $locale;
		$image = self::social_image( $post, $settings );
		if ( $image ) {
			$tags['og:image'] = esc_url_raw( $image[0] );
			if ( ! empty( $image[1] ) && ! empty( $image[2] ) ) {
				$tags['og:image:width'] = $image[1];
				$tags['og:image:height'] = $image[2];
			}
		}
		if ( $post && ! is_front_page() && ! is_home() ) {
			$tags['article:published_time'] = get_the_date( 'c', $post );
			$tags['article:modified_time'] = get_the_modified_date( 'c', $post );
		}
		foreach ( $tags as $property => $value ) {
			if ( '' !== (string) $value ) {
				echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $value ) . '">' . "\n";
			}
		}
		$twitter = array( 'twitter:card' => $settings['x_card'] );
		$site = EMIANO_SEO_Settings::x_account( $settings['x_site'] );
		if ( null !== $site && '' !== $site ) {
			$twitter['twitter:site'] = '@' . $site;
		}
		$creator = $post && ! is_home() ? EMIANO_SEO_Settings::x_account( get_user_meta( EMIANO_SEO_Settings::effective_author_id( $post ), 'emiano_seo_x_account', true ) ) : '';
		if ( null !== $creator && '' !== $creator ) {
			$twitter['twitter:creator'] = '@' . $creator;
		}
		foreach ( $twitter as $name => $value ) {
			if ( '' !== (string) $value ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . '">' . "\n";
			}
		}
	}

	/** Replace the core canonical output on frontend requests. */
	public function register_canonical() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$settings = EMIANO_SEO_Settings::get();
		if ( ! $settings['output_canonical'] ) {
			return;
		}
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'canonical' ) );
	}

	/** Print one nonempty canonical URL. */
	public function canonical() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || self::noindex() ) {
			return;
		}
		$url = self::page_url();
		if ( $url ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
		}
	}

	/** Resolve the current page URL for canonical, social and structured data. */
	public static function page_url() {
		$post = is_singular() || ( is_home() && ! is_front_page() ) ? get_queried_object() : null;
		if ( $post instanceof WP_Post ) {
			$canonical = get_post_meta( $post->ID, '_emiano_seo_canonical', true );
			if ( $canonical ) {
				return esc_url_raw( $canonical, array( 'http', 'https' ) );
			}
		}
		$url = '';
		if ( is_front_page() ) {
			$url = home_url( '/' );
		} elseif ( $post ) {
			$url = get_permalink( $post );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$url = get_term_link( get_queried_object() );
		} elseif ( is_post_type_archive() ) {
			$url = get_post_type_archive_link( get_queried_object()->name );
		} elseif ( is_author() ) {
			$url = get_author_posts_url( get_queried_object_id() );
		}
		if ( ! is_wp_error( $url ) && $url ) {
			$page = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
			if ( is_singular() ) {
				if ( $page > 1 || (int) get_query_var( 'cpage' ) > 0 ) {
					$url = wp_get_canonical_url( $post );
				}
			} elseif ( $page > 1 ) {
				$url = get_option( 'permalink_structure' ) ? trailingslashit( $url ) . user_trailingslashit( 'page/' . $page, 'paged' ) : add_query_arg( 'paged', $page, $url );
			}
			return esc_url_raw( $url );
		}
		return '';
	}

	/** Resolve the social image in priority order.
	 * @param WP_Post|null $post Current post.
	 * @param array        $settings Saved settings.
	 */
	public static function social_image( $post, $settings ) {
		if ( $post ) {
			foreach ( array( get_post_meta( $post->ID, '_emiano_seo_og_image', true ), get_post_thumbnail_id( $post ) ) as $id ) {
				$image = wp_get_attachment_image_src( EMIANO_SEO_Settings::image_id( $id ), 'full' );
				if ( $image ) {
					return $image;
				}
			}
			if ( 'first_image' === $settings['image_fallback'] ) {
				$processor = new WP_HTML_Tag_Processor( $post->post_content );
				if ( $processor->next_tag( 'IMG' ) ) {
					$src = $processor->get_attribute( 'src' );
					if ( is_string( $src ) && '' !== trim( $src ) ) {
						$url = esc_url_raw( WP_Http::make_absolute_url( html_entity_decode( $src, ENT_QUOTES, 'UTF-8' ), get_permalink( $post ) ) );
						if ( $url ) {
							return array( $url );
						}
					}
				}
			}
		}
		return wp_get_attachment_image_src( EMIANO_SEO_Settings::image_id( $settings['default_image'] ), 'full' );
	}

}
