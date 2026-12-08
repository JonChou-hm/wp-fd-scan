<?php
/**
 * JSON-LD structured data with per-page override and site-wide force mode.
 *
 * Modes:
 * - Default: baseline schema, deferred automatically when an SEO plugin outputs schema.
 * - Force (site-wide setting): plugin schema wins; SEO-plugin schema is suppressed.
 * - Per-page schema type (post meta): the page is described as that type instead of the
 *   automatic one; the plugin's schema then wins over the SEO plugin's on that page.
 * - Per-page override (post meta): custom JSON-LD replaces everything on that page.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Schema {

	const META_MODE = '_focuaivi_schema_mode'; // 'auto' | 'custom'.
	const META_JSON = '_focuaivi_schema_json';
	const META_TYPE = '_focuaivi_schema_type'; // '' (automatic) or one of types().
	const OPTION    = 'focuaivi_settings';

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'maybe_suppress_seo_schema' ) );
		add_action( 'wp_head', array( __CLASS__, 'output' ), 20 );
	}

	public static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' );
	}

	public static function force_enabled() {
		$settings = get_option( self::OPTION, array() );
		return ! empty( $settings['force_schema'] );
	}

	/**
	 * Page types an editor can pick. Product and Service add a second node
	 * (the thing the page is about) next to a WebPage node; the rest decide
	 * what the page itself is described as.
	 *
	 * @return string[] schema.org type names.
	 */
	public static function types() {
		return array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Article', 'BlogPosting', 'NewsArticle', 'Product', 'Service' );
	}

	/**
	 * The type an editor chose for a post, or '' for automatic.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function manual_type_for( $post_id ) {
		$type = (string) get_post_meta( $post_id, self::META_TYPE, true );
		return in_array( $type, self::types(), true ) ? $type : '';
	}

	/**
	 * The type used when nobody chose one: what the active SEO plugin says the page
	 * is, otherwise posts are Articles and pages are WebPages. Filterable per site, e.g. to treat a custom post type as a Product.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function default_type_for( $post ) {
		$type = ( 'page' === $post->post_type ) ? 'WebPage' : 'Article';

		// An active SEO plugin has usually already decided what the page is; follow it rather than guess.
		$synced = FOCUAIVI_Seo_Sync::type_for( $post );
		if ( null !== $synced && in_array( $synced['type'], self::types(), true ) ) {
			$type = $synced['type'];
		}

		$type = apply_filters( 'focuaivi_schema_default_type', $type, $post );
		return in_array( $type, self::types(), true ) ? $type : 'WebPage';
	}

	/**
	 * Post types the plugin describes (and the editor appears on).
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = (array) apply_filters( 'focuaivi_schema_editor_post_types', array( 'post', 'page' ) );
		return array() === $types ? array( 'post', 'page' ) : $types;
	}

	/**
	 * Short plain-text description of a post for the Product / Service node:
	 * the excerpt, else the SEO plugin's meta description, else the start of the content.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function description_for( $post ) {
		$text = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( '' === $text ) {
			foreach ( array( '_yoast_wpseo_metadesc', 'rank_math_description', '_aioseo_description' ) as $key ) {
				$text = trim( wp_strip_all_tags( (string) get_post_meta( $post->ID, $key, true ) ) );
				if ( '' !== $text ) {
					break;
				}
			}
		}
		if ( '' === $text ) {
			$text = trim( wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ), 40, '' ) );
		}
		return $text;
	}

	/**
	 * Validated custom JSON-LD for a post, or '' when absent/invalid.
	 *
	 * @param int $post_id Post ID.
	 * @return string Re-encoded JSON, or empty string.
	 */
	public static function custom_json_for( $post_id ) {
		if ( 'custom' !== get_post_meta( $post_id, self::META_MODE, true ) ) {
			return '';
		}
		$raw = (string) get_post_meta( $post_id, self::META_JSON, true );
		if ( '' === trim( $raw ) ) {
			return '';
		}
		$decoded = json_decode( $raw, true );
		if ( null === $decoded ) {
			return '';
		}
		return wp_json_encode( $decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * When the plugin's schema should win, silence Yoast / Rank Math / AIOSEO
	 * schema output (their filters run later in wp_head).
	 */
	public static function maybe_suppress_seo_schema() {
		if ( FOCUAIVI_Mode::is_monitor() || ! self::seo_plugin_active() ) {
			return;
		}

		$suppress = self::force_enabled();

		if ( ! $suppress && is_singular() ) {
			$id       = get_queried_object_id();
			$suppress = '' !== self::custom_json_for( $id ) || ( is_singular( self::post_types() ) && '' !== self::manual_type_for( $id ) );
		}

		if ( ! $suppress ) {
			return;
		}

		add_filter( 'wpseo_json_ld_output', '__return_false', 99 );   // Yoast.
		add_filter( 'rank_math/json_ld', '__return_empty_array', 99 ); // Rank Math.
		add_filter( 'aioseo_schema_output', '__return_empty_array', 99 ); // AIOSEO.
	}

	public static function output() {
		// Monitor only: publish no schema of our own.
		if ( FOCUAIVI_Mode::is_monitor() ) {
			return;
		}

		// A FAQPage switched on for this page is an add-on: it goes out next to the page's
		// other schema, whoever prints that (custom JSON-LD, an SEO plugin), unless the
		// generated graph below already contains it.
		$faq = is_singular( self::post_types() ) ? FOCUAIVI_Schema_Faq::node_for( get_queried_object_id() ) : null;

		// 1. Per-page custom override wins over everything.
		if ( is_singular() ) {
			$custom = self::custom_json_for( get_queried_object_id() );
			if ( '' !== $custom ) {
				self::print_script( $custom );
				self::print_faq( $faq );
				return;
			}
		}

		// 2. Defer to an active SEO plugin unless force mode is on or this page has a type chosen by hand.
		$chosen_here = is_singular( self::post_types() ) && '' !== self::manual_type_for( get_queried_object_id() );
		if ( self::seo_plugin_active() && ! self::force_enabled() && ! $chosen_here ) {
			self::print_faq( $faq );
			return;
		}

		// 3. Generated schema: the page's chosen type, else the automatic one.
		$post = is_singular( self::post_types() ) ? get_queried_object() : null;
		$data = self::build( $post instanceof WP_Post ? $post : null );

		self::print_script( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Build the schema array. Also used by the per-page editor preview.
	 *
	 * @param WP_Post|null $post Optional post context.
	 * @return array
	 */
	public static function build( $post = null ) {
		$graph = array();

		/**
		 * The site brand used as author/publisher in schema.
		 * NEVER expose WordPress usernames or display names — brand only.
		 *
		 * @param array $brand Organization node.
		 */
		$brand = array(
			'@type' => 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);

		// Google's Organization/Knowledge Graph guidance recommends a logo;
		// use the site icon if the admin has set one, since that's the only
		// image WordPress core always makes available without extra setup.
		$site_icon_id = get_option( 'site_icon' );
		if ( $site_icon_id ) {
			$logo_url = wp_get_attachment_image_url( $site_icon_id, 'full' );
			if ( $logo_url ) {
				$brand['logo'] = $logo_url;
			}
		}

		/**
		 * The site brand used as author/publisher in schema.
		 * NEVER expose WordPress usernames or display names — brand only.
		 *
		 * @param array $brand Organization node.
		 */
		$brand = apply_filters( 'focuaivi_schema_brand', $brand );

		$graph[] = $brand;

		$graph[] = array(
			'@type'      => 'WebSite',
			'@id'        => home_url( '/#website' ),
			'url'        => home_url( '/' ),
			'name'       => get_bloginfo( 'name' ),
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => $brand['@id'] ),
		);

		if ( $post instanceof WP_Post ) {
			$chosen    = self::manual_type_for( $post->ID );
			$type      = '' !== $chosen ? $chosen : self::default_type_for( $post );
			$about     = in_array( $type, array( 'Product', 'Service' ), true ) ? $type : '';
			$page_type = '' !== $about ? 'WebPage' : $type;
			$is_post   = in_array( $page_type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true );
			$title     = wp_strip_all_tags( get_the_title( $post ) );
			$permalink = get_permalink( $post );

			$page_node = array(
				'@type'         => $page_type,
				'@id'           => $permalink . ( $is_post ? '#article' : '#webpage' ),
				'url'           => $permalink,
				'datePublished' => get_the_date( 'c', $post ),
				'dateModified'  => get_the_modified_date( 'c', $post ),
				'isPartOf'      => array( '@id' => home_url( '/#website' ) ),
				'author'        => array( '@id' => $brand['@id'] ),
				'publisher'     => array( '@id' => $brand['@id'] ),
			);

			// Pages use "name" per schema.org convention; "headline" is
			// specifically an Article/CreativeWork property that Google's
			// Article rich-result check looks for — using it on WebPage
			// nodes instead of "name" produced technically non-standard
			// schema on every plain page (not post) on the site.
			if ( $is_post ) {
				$page_node['headline'] = $title;
			} else {
				$page_node['name'] = $title;
			}

			// Google's Article rich-result eligibility requires an image;
			// use the featured image when the post has one set.
			$image_url = get_the_post_thumbnail_url( $post, 'full' );
			if ( $image_url ) {
				$page_node['image'] = $image_url;
			}

			// Product / Service: the page is about one thing; describe it as its own node.
			if ( '' !== $about ) {
				$entity_id = $permalink . '#' . strtolower( $about );
				$entity    = array(
					'@type' => $about,
					'@id'   => $entity_id,
					'name'  => $title,
					'url'   => $permalink,
				);
				$summary   = self::description_for( $post );
				if ( '' !== $summary ) {
					$entity['description'] = $summary;
				}
				if ( $image_url ) {
					$entity['image'] = $image_url;
				}
				$entity[ 'Product' === $about ? 'brand' : 'provider' ] = array( '@id' => $brand['@id'] );

				$page_node['mainEntity'] = array( '@id' => $entity_id );
				$graph[]                 = $page_node;
				$graph[]                 = $entity;
			} else {
				$graph[] = $page_node;
			}

			$faq = FOCUAIVI_Schema_Faq::node_for( $post->ID, $page_node['@id'] );
			if ( null !== $faq ) {
				$graph[] = $faq;
			}
		} elseif ( ! is_admin() && did_action( 'wp' ) && is_front_page() ) {
			// A home page that lists the latest posts is still the site's home page.
			$graph[] = array(
				'@type'    => 'WebPage',
				'@id'      => home_url( '/#webpage' ),
				'url'      => home_url( '/' ),
				'name'     => get_bloginfo( 'name' ),
				'isPartOf' => array( '@id' => home_url( '/#website' ) ),
			);
		} elseif ( ! is_admin() && did_action( 'wp' ) && ( is_home() || is_archive() ) ) {
			// Blog page and archives: a list page.
			$graph[] = array(
				'@type'    => 'CollectionPage',
				'@id'      => get_pagenum_link( 1, false ) . '#webpage',
				'url'      => get_pagenum_link( 1, false ),
				'name'     => wp_strip_all_tags( is_home() ? get_bloginfo( 'name' ) : get_the_archive_title() ),
				'isPartOf' => array( '@id' => home_url( '/#website' ) ),
			);
		}

		/**
		 * Filter the schema graph. Pro adds: Organization with sameAs profiles,
		 * Product schema for WooCommerce, FAQ extraction, Hebrew entity mapping.
		 *
		 * @param array        $graph
		 * @param WP_Post|null $post
		 */
		$graph = apply_filters( 'focuaivi_schema_graph', $graph, $post );

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Recommended fields per @type for Google rich-result eligibility. Only
	 * covers types this plugin actually generates or commonly appears in
	 * custom overrides; unrecognized types are never flagged as incomplete.
	 *
	 * @return array<string,string[]>
	 */
	private static function recommended_fields() {
		return array(
			'Article'      => array( 'headline', 'image', 'datePublished', 'author' ),
			'NewsArticle'  => array( 'headline', 'image', 'datePublished', 'author' ),
			'BlogPosting'  => array( 'headline', 'image', 'datePublished', 'author' ),
			'Organization' => array( 'name', 'url', 'logo' ),
			'WebSite'      => array( 'name', 'url' ),
			'WebPage'      => array( 'name', 'url' ),
			'Product'      => array( 'name', 'description', 'image' ),
			'Service'      => array( 'name', 'description' ),
		);
	}

	/**
	 * Distinct, meaningful @type values in a schema graph, excluding the
	 * Organization/WebSite boilerplate present on every page. Falls back to
	 * those boilerplate types only if nothing more specific is present.
	 *
	 * @param array $data Decoded schema (with '@graph').
	 * @return string[]
	 */
	public static function extract_types( $data ) {
		$graph = ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) ? $data['@graph'] : array();
		$types = array();

		foreach ( $graph as $node ) {
			if ( empty( $node['@type'] ) ) {
				continue;
			}
			foreach ( (array) $node['@type'] as $type ) {
				if ( ! in_array( $type, array( 'Organization', 'WebSite' ), true ) ) {
					$types[ $type ] = true;
				}
			}
		}

		if ( empty( $types ) ) {
			foreach ( $graph as $node ) {
				if ( ! empty( $node['@type'] ) ) {
					foreach ( (array) $node['@type'] as $type ) {
						$types[ $type ] = true;
					}
				}
			}
		}

		return array_keys( $types );
	}

	/**
	 * Missing recommended fields across all recognized-type nodes in a
	 * schema graph. Unrecognized/custom types are skipped, not flagged.
	 *
	 * @param array $data Decoded schema (with '@graph').
	 * @return string[] Missing field names, deduplicated.
	 */
	public static function missing_recommended_fields( $data ) {
		$graph   = ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) ? $data['@graph'] : array();
		$rules   = self::recommended_fields();
		$missing = array();

		foreach ( $graph as $node ) {
			if ( empty( $node['@type'] ) ) {
				continue;
			}
			foreach ( (array) $node['@type'] as $type ) {
				if ( ! isset( $rules[ $type ] ) ) {
					continue;
				}
				foreach ( $rules[ $type ] as $field ) {
					if ( empty( $node[ $field ] ) ) {
						$missing[ $field ] = true;
					}
				}
			}
		}

		return array_keys( $missing );
	}

	/**
	 * Print a FAQPage node as its own JSON-LD block.
	 *
	 * @param array|null $faq Node from FOCUAIVI_Schema_Faq::node_for().
	 */
	private static function print_faq( $faq ) {
		if ( null === $faq ) {
			return;
		}
		self::print_script( wp_json_encode( array( '@context' => 'https://schema.org' ) + $faq, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	private static function print_script( $json ) {
		// The JSON is encoded with JSON_UNESCAPED_SLASHES, so a string value
		// containing a literal "</script>" would otherwise close the tag early
		// and allow arbitrary markup/script injection. Escaping the slash here
		// keeps the JSON valid while making that breakout impossible.
		$json = str_replace( '</', '<\/', $json );
		echo '<script type="application/ld+json" class="focuaivi-schema">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped against script-tag breakout above; remainder is machine-generated JSON.
	}
}
