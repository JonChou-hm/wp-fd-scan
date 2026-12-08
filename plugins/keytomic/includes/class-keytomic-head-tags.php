<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keytomic's SEO title, meta description and social image on the page of a post that Keytomic published.
 *
 * When an SEO plugin is active, Keytomic gives its values to that plugin's own tags, so the plugin keeps all its other
 * tags. When no SEO plugin is active, Keytomic prints the tags itself. A tag changes only when Keytomic saved a value
 * for it, so a plugin update alone changes no page. The canonical URL stays with the SEO plugin or WordPress.
 */
final class Keytomic_Publisher_Head_Tags {
	/** Set on each post that Keytomic publishes, so its tags follow Keytomic's values. */
	public const OWNER_META_KEY = 'keytomic_head_tags';
	public const SEO_TITLE_META_KEY = 'keytomic_seo_title';
	public const DESCRIPTION_META_KEY = 'keytomic_meta_description';

	/** The constant of each supported SEO plugin. */
	private const SEO_PLUGIN_CONSTANTS = array(
		'WPSEO_VERSION',
		'RANK_MATH_VERSION',
		'AIOSEO_VERSION',
		'SEOPRESS_VERSION',
		'THE_SEO_FRAMEWORK_VERSION',
	);

	/** The post meta field of each SEO plugin for the SEO title and the meta description. All in One SEO uses a table. */
	private const SEO_PLUGIN_FIELDS = array(
		'WPSEO_VERSION'             => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc' ),
		'RANK_MATH_VERSION'         => array( 'rank_math_title', 'rank_math_description' ),
		'SEOPRESS_VERSION'          => array( '_seopress_titles_title', '_seopress_titles_desc' ),
		'THE_SEO_FRAMEWORK_VERSION' => array( '_genesis_title', '_genesis_description' ),
	);

	/** The post meta fields of each SEO plugin that hold a custom social image. All in One SEO uses a table. */
	private const SEO_PLUGIN_SOCIAL_IMAGE_FIELDS = array(
		'WPSEO_VERSION'             => array( '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image' ),
		'RANK_MATH_VERSION'         => array( 'rank_math_facebook_image', 'rank_math_twitter_image' ),
		'SEOPRESS_VERSION'          => array( '_seopress_social_fb_img', '_seopress_social_twitter_img' ),
		'THE_SEO_FRAMEWORK_VERSION' => array( '_social_image_url' ),
	);

	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_tags' ), 5 );

		// Title.
		add_filter( 'pre_get_document_title', array( self::class, 'filter_document_title' ), PHP_INT_MAX );
		add_filter( 'wpseo_title', array( self::class, 'filter_title' ), PHP_INT_MAX );
		add_filter( 'the_seo_framework_pre_get_document_title', array( self::class, 'filter_title' ), PHP_INT_MAX );

		// Meta description.
		add_filter( 'wpseo_metadesc', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'rank_math/frontend/description', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'aioseo_description', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'seopress_titles_desc', array( self::class, 'filter_description' ), PHP_INT_MAX );

		// Open Graph and X (Twitter).
		add_filter( 'wpseo_opengraph_title', array( self::class, 'filter_title' ), PHP_INT_MAX );
		add_filter( 'wpseo_opengraph_desc', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'wpseo_opengraph_image', array( self::class, 'filter_image_url' ), PHP_INT_MAX );
		add_filter( 'wpseo_opengraph_image_width', array( self::class, 'filter_image_width' ), PHP_INT_MAX );
		add_filter( 'wpseo_opengraph_image_height', array( self::class, 'filter_image_height' ), PHP_INT_MAX );
		add_filter( 'wpseo_twitter_title', array( self::class, 'filter_title' ), PHP_INT_MAX );
		add_filter( 'wpseo_twitter_description', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'wpseo_twitter_image', array( self::class, 'filter_image_url' ), PHP_INT_MAX );

		add_filter( 'rank_math/opengraph/facebook/og_title', array( self::class, 'filter_title' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/facebook/og_description', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/facebook/og_image', array( self::class, 'filter_image_url' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/facebook/og_image_secure_url', array( self::class, 'filter_image_url' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/facebook/og_image_width', array( self::class, 'filter_image_width' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/facebook/og_image_height', array( self::class, 'filter_image_height' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/twitter/twitter_title', array( self::class, 'filter_title' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/twitter/twitter_description', array( self::class, 'filter_description' ), PHP_INT_MAX );
		add_filter( 'rank_math/opengraph/twitter/twitter_image', array( self::class, 'filter_image_url' ), PHP_INT_MAX );

		add_filter( 'aioseo_facebook_tags', array( self::class, 'filter_aioseo_facebook_tags' ), PHP_INT_MAX );
		add_filter( 'aioseo_twitter_tags', array( self::class, 'filter_aioseo_twitter_tags' ), PHP_INT_MAX );

		add_filter( 'seopress_social_og_title', array( self::class, 'filter_seopress_og_title' ), PHP_INT_MAX );
		add_filter( 'seopress_social_og_desc', array( self::class, 'filter_seopress_og_desc' ), PHP_INT_MAX );
		add_filter( 'seopress_social_og_thumb', array( self::class, 'filter_seopress_og_thumb' ), PHP_INT_MAX );
		add_filter( 'seopress_social_twitter_card_title', array( self::class, 'filter_seopress_twitter_title' ), PHP_INT_MAX );
		add_filter( 'seopress_social_twitter_card_desc', array( self::class, 'filter_seopress_twitter_desc' ), PHP_INT_MAX );
		add_filter( 'seopress_social_twitter_card_thumb', array( self::class, 'filter_seopress_twitter_thumb' ), PHP_INT_MAX );

		add_filter( 'the_seo_framework_meta_render_data', array( self::class, 'filter_tsf_render_data' ), PHP_INT_MAX );

		// Jetpack prints its own Open Graph tags when no SEO plugin is active, so the page would get two sets.
		add_filter( 'jetpack_enable_open_graph', array( self::class, 'filter_jetpack_open_graph' ), PHP_INT_MAX );
	}

	/** True when one of the supported SEO plugins is active. */
	public static function has_seo_plugin(): bool {
		foreach ( self::SEO_PLUGIN_CONSTANTS as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keytomic's values for the current page, or null when the page is not a single post that Keytomic published with
	 * this version, or when it saved no title, no description and no image. An empty title or description, or a null
	 * image, leaves that tag as it is.
	 *
	 * @return array{post_id: int, title: string, description: string, image: ?array{url: string, width: int, height: int, alt: string}}|null
	 */
	public static function current(): ?array {
		static $resolved = false;
		static $values   = null;
		// Before the main query is parsed, no page is known yet, so nothing is kept for later calls.
		if ( ! did_action( 'wp' ) ) {
			return null;
		}
		if ( $resolved ) {
			return $values;
		}
		$resolved = true;

		if ( ! is_singular( 'post' ) ) {
			return null;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || '1' !== get_post_meta( $post_id, self::OWNER_META_KEY, true ) ) {
			return null;
		}

		$image        = null;
		// A social image that the owner set in the SEO plugin stays, as a custom canonical does.
		$thumbnail_id = self::has_custom_social_image( $post_id ) ? 0 : get_post_thumbnail_id( $post_id );
		$source       = $thumbnail_id ? wp_get_attachment_image_src( $thumbnail_id, 'full' ) : false;
		if ( is_array( $source ) && is_string( $source[0] ) && '' !== $source[0] ) {
			$image = array(
				'url'    => $source[0],
				'width'  => (int) $source[1],
				'height' => (int) $source[2],
				'alt'    => trim( (string) get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ) ),
			);
		}

		$title       = trim( (string) get_post_meta( $post_id, self::SEO_TITLE_META_KEY, true ) );
		$description = trim( (string) get_post_meta( $post_id, self::DESCRIPTION_META_KEY, true ) );
		// With no value to set, the page stays as it is: Keytomic prints no tags and Jetpack keeps its own.
		if ( '' === $title && '' === $description && null === $image ) {
			return null;
		}

		$values = array(
			'post_id'     => $post_id,
			'title'       => $title,
			'description' => $description,
			'image'       => $image,
		);
		return $values;
	}

	/** True when the owner set a custom social image for the post in an active SEO plugin. */
	private static function has_custom_social_image( int $post_id ): bool {
		foreach ( self::SEO_PLUGIN_SOCIAL_IMAGE_FIELDS as $constant => $fields ) {
			if ( ! defined( $constant ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				if ( '' !== trim( (string) get_post_meta( $post_id, $field, true ) ) ) {
					return true;
				}
			}
		}

		if ( defined( 'AIOSEO_VERSION' ) ) {
			global $wpdb;
			$table = $wpdb->prefix . 'aioseo_posts';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- All in One SEO keeps the social image settings of a post in its own table.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT og_image_type, og_image_custom_url, twitter_image_type, twitter_image_custom_url FROM {$table} WHERE post_id = %d", $post_id ) );
			if ( $row && (
				( 'custom_image' === $row->og_image_type && '' !== trim( (string) $row->og_image_custom_url ) )
				|| ( 'custom_image' === $row->twitter_image_type && '' !== trim( (string) $row->twitter_image_custom_url ) )
			) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Saves Keytomic's SEO title and meta description in the fields of each active SEO plugin, so the plugin's editor
	 * shows them. An empty value leaves that field as it is.
	 */
	public static function write_seo_plugin_fields( int $post_id, string $title, string $description ): void {
		foreach ( self::SEO_PLUGIN_FIELDS as $constant => $fields ) {
			if ( ! defined( $constant ) ) {
				continue;
			}
			if ( '' !== $title ) {
				update_post_meta( $post_id, $fields[0], wp_slash( $title ) );
			}
			if ( '' !== $description ) {
				update_post_meta( $post_id, $fields[1], wp_slash( $description ) );
			}
		}

		if ( defined( 'AIOSEO_VERSION' ) ) {
			self::write_aioseo_fields( $post_id, $title, $description );
		}
	}

	/** All in One SEO 4 and later keeps post SEO fields in its own table, one row for each post. A new post has no row. */
	private static function write_aioseo_fields( int $post_id, string $title, string $description ): void {
		global $wpdb;
		$table  = $wpdb->prefix . 'aioseo_posts';
		$fields = array_filter(
			array(
				'title'       => $title,
				'description' => $description,
			),
			static fn ( string $value ): bool => '' !== $value
		);
		if ( ! $fields ) {
			return;
		}

		$now = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Keytomic writes only these two columns, so the owner's other
		// All in One SEO settings of the post stay as they are.
		$row_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE post_id = %d", $post_id ) );
		if ( $row_id ) {
			$wpdb->update( $table, $fields + array( 'updated' => $now ), array( 'id' => (int) $row_id ) );
			return;
		}
		$wpdb->insert(
			$table,
			$fields + array(
				'post_id' => $post_id,
				'created' => $now,
				'updated' => $now,
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/** Prints the meta description, Open Graph and X tags when no SEO plugin prints them. */
	public static function print_tags(): void {
		$values = self::current();
		if ( null === $values || self::has_seo_plugin() ) {
			return;
		}

		$tags = array();
		if ( '' !== $values['description'] ) {
			$tags[] = array( 'name', 'description', $values['description'] );
		}
		$tags[] = array( 'property', 'og:type', 'article' );
		$tags[] = array( 'property', 'og:url', wp_get_canonical_url( $values['post_id'] ) );
		if ( '' !== $values['title'] ) {
			$tags[] = array( 'property', 'og:title', $values['title'] );
		}
		if ( '' !== $values['description'] ) {
			$tags[] = array( 'property', 'og:description', $values['description'] );
		}
		if ( null !== $values['image'] ) {
			$tags[] = array( 'property', 'og:image', $values['image']['url'] );
			if ( $values['image']['width'] && $values['image']['height'] ) {
				$tags[] = array( 'property', 'og:image:width', (string) $values['image']['width'] );
				$tags[] = array( 'property', 'og:image:height', (string) $values['image']['height'] );
			}
			if ( '' !== $values['image']['alt'] ) {
				$tags[] = array( 'property', 'og:image:alt', $values['image']['alt'] );
			}
		}
		$tags[] = array( 'name', 'twitter:card', null !== $values['image'] ? 'summary_large_image' : 'summary' );

		foreach ( $tags as list( $attribute, $name, $content ) ) {
			if ( ! is_string( $content ) || '' === $content ) {
				continue;
			}
			printf( '<meta %s="%s" content="%s" />' . "\n", esc_attr( $attribute ), esc_attr( $name ), esc_attr( $content ) );
		}
	}

	/** Turns off Jetpack's Open Graph tags on a page where Keytomic prints its own. */
	public static function filter_jetpack_open_graph( $enabled ) {
		return null !== self::current() && ! self::has_seo_plugin() ? false : $enabled;
	}

	/**
	 * The `<title>` that WordPress prints. WordPress prints this value without escaping. Yoast SEO escapes it, and The SEO
	 * Framework does not read this filter, so each of them uses its own filter.
	 */
	public static function filter_document_title( $title ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return $title;
		}
		$values = self::current();
		return null !== $values && '' !== $values['title'] ? esc_html( $values['title'] ) : $title;
	}

	public static function filter_title( $title ) {
		$values = self::current();
		return null !== $values && '' !== $values['title'] ? $values['title'] : $title;
	}

	public static function filter_description( $description ) {
		$values = self::current();
		return null !== $values && '' !== $values['description'] ? $values['description'] : $description;
	}

	public static function filter_image_url( $url ) {
		$values = self::current();
		return null !== $values && null !== $values['image'] ? $values['image']['url'] : $url;
	}

	public static function filter_image_width( $width ) {
		$values = self::current();
		return null !== $values && null !== $values['image'] && $values['image']['width'] ? $values['image']['width'] : $width;
	}

	public static function filter_image_height( $height ) {
		$values = self::current();
		return null !== $values && null !== $values['image'] && $values['image']['height'] ? $values['image']['height'] : $height;
	}

	public static function filter_aioseo_facebook_tags( $tags ) {
		$values = self::current();
		if ( null === $values || ! is_array( $tags ) ) {
			return $tags;
		}
		if ( '' !== $values['title'] ) {
			$tags['og:title'] = $values['title'];
		}
		if ( '' !== $values['description'] ) {
			$tags['og:description'] = $values['description'];
		}
		if ( null !== $values['image'] ) {
			$tags['og:image']            = $values['image']['url'];
			$tags['og:image:secure_url'] = is_ssl() ? $values['image']['url'] : '';
			$tags['og:image:width']      = $values['image']['width'] ? $values['image']['width'] : '';
			$tags['og:image:height']     = $values['image']['height'] ? $values['image']['height'] : '';
		}
		return $tags;
	}

	public static function filter_aioseo_twitter_tags( $tags ) {
		$values = self::current();
		if ( null === $values || ! is_array( $tags ) ) {
			return $tags;
		}
		if ( '' !== $values['title'] ) {
			$tags['twitter:title'] = $values['title'];
		}
		if ( '' !== $values['description'] ) {
			$tags['twitter:description'] = $values['description'];
		}
		if ( null !== $values['image'] ) {
			$tags['twitter:image'] = $values['image']['url'];
		}
		return $tags;
	}

	/** SEOPress filters the whole tag, so each filter builds the tag again. */
	private static function seopress_tag( string $attribute, string $name, string $content ): string {
		return sprintf( '<meta %s="%s" content="%s">', esc_attr( $attribute ), esc_attr( $name ), esc_attr( $content ) ) . "\n";
	}

	public static function filter_seopress_og_title( $html ) {
		$values = self::current();
		return null !== $values && '' !== $values['title'] ? self::seopress_tag( 'property', 'og:title', $values['title'] ) : $html;
	}

	public static function filter_seopress_og_desc( $html ) {
		$values = self::current();
		return null !== $values && '' !== $values['description'] ? self::seopress_tag( 'property', 'og:description', $values['description'] ) : $html;
	}

	public static function filter_seopress_og_thumb( $html ) {
		$values = self::current();
		if ( null === $values || null === $values['image'] ) {
			return $html;
		}
		$image = $values['image'];
		$tags  = self::seopress_tag( 'property', 'og:image', $image['url'] );
		if ( is_ssl() ) {
			$tags .= self::seopress_tag( 'property', 'og:image:secure_url', $image['url'] );
		}
		if ( $image['width'] && $image['height'] ) {
			$tags .= self::seopress_tag( 'property', 'og:image:width', (string) $image['width'] );
			$tags .= self::seopress_tag( 'property', 'og:image:height', (string) $image['height'] );
		}
		if ( '' !== $image['alt'] ) {
			$tags .= self::seopress_tag( 'property', 'og:image:alt', $image['alt'] );
		}
		return $tags;
	}

	public static function filter_seopress_twitter_title( $html ) {
		$values = self::current();
		return null !== $values && '' !== $values['title'] ? self::seopress_tag( 'name', 'twitter:title', $values['title'] ) : $html;
	}

	public static function filter_seopress_twitter_desc( $html ) {
		$values = self::current();
		return null !== $values && '' !== $values['description'] ? self::seopress_tag( 'name', 'twitter:description', $values['description'] ) : $html;
	}

	public static function filter_seopress_twitter_thumb( $html ) {
		$values = self::current();
		return null !== $values && null !== $values['image'] ? self::seopress_tag( 'name', 'twitter:image', $values['image']['url'] ) : $html;
	}

	/**
	 * The SEO Framework 5.0 and later collects its tags in one list before it prints them. Keytomic changes only the
	 * tags that the framework already prints.
	 */
	public static function filter_tsf_render_data( $data ) {
		$values = self::current();
		if ( null === $values || ! is_array( $data ) ) {
			return $data;
		}

		$contents = array();
		if ( '' !== $values['title'] ) {
			$contents['og:title']      = $values['title'];
			$contents['twitter:title'] = $values['title'];
		}
		if ( '' !== $values['description'] ) {
			$contents['description']         = $values['description'];
			$contents['og:description']      = $values['description'];
			$contents['twitter:description'] = $values['description'];
		}
		if ( null !== $values['image'] ) {
			$contents['og:image:0']    = $values['image']['url'];
			$contents['twitter:image'] = $values['image']['url'];
			if ( $values['image']['width'] && $values['image']['height'] ) {
				$contents['og:image:width:0']  = (string) $values['image']['width'];
				$contents['og:image:height:0'] = (string) $values['image']['height'];
			}
			if ( '' !== $values['image']['alt'] ) {
				$contents['og:image:alt:0']    = $values['image']['alt'];
				$contents['twitter:image:alt'] = $values['image']['alt'];
			}
			// The page shows one social image: Keytomic's.
			foreach ( array_keys( $data ) as $key ) {
				if ( is_string( $key ) && preg_match( '/^og:image:(?:width:|height:|alt:)?[1-9]\d*$/', $key ) ) {
					unset( $data[ $key ] );
				}
			}
		}

		foreach ( $contents as $key => $content ) {
			if ( isset( $data[ $key ]['attributes'] ) && is_array( $data[ $key ]['attributes'] ) ) {
				$data[ $key ]['attributes']['content'] = $content;
			}
		}
		return $data;
	}
}
