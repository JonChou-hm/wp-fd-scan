<?php
/**
 * Read-only view of what the active SEO plugin (Yoast SEO, Rank Math, All in One SEO)
 * has decided a page is. The plugin never writes to their settings: it only reads the
 * type so its own "Automatic" choice matches theirs instead of guessing.
 *
 * Field names were checked against Yoast SEO 28.8, Rank Math 1.0.282 and
 * All in One SEO 5.0.5.1. Anything that cannot be read returns null, which means
 * "no opinion", never an error.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Seo_Sync {

	/**
	 * Which supported SEO plugin is active.
	 *
	 * @return string yoast | rankmath | aioseo | '' (none)
	 */
	public static function engine() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		return '';
	}

	/**
	 * Human name of an engine.
	 *
	 * @param string $engine Key from engine().
	 * @return string
	 */
	public static function label( $engine ) {
		switch ( $engine ) {
			case 'yoast':
				return 'Yoast SEO';
			case 'rankmath':
				return 'Rank Math';
			case 'aioseo':
				return 'All in One SEO';
		}
		return '';
	}

	/**
	 * The type the active SEO plugin gives a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null {engine: string, type: string, from: 'post'|'default'} or null when there is no SEO plugin or it has no opinion.
	 */
	public static function type_for( $post ) {
		$engine = self::engine();
		if ( '' === $engine || ! is_object( $post ) ) {
			return null;
		}

		switch ( $engine ) {
			case 'yoast':
				$found = self::yoast( $post );
				break;
			case 'rankmath':
				$found = self::rankmath( $post );
				break;
			default:
				$found = self::aioseo( $post );
		}

		if ( ! is_array( $found ) || empty( $found['type'] ) || ! is_string( $found['type'] ) ) {
			return null;
		}
		$type = preg_replace( '/[^A-Za-z]/', '', $found['type'] );
		if ( '' === $type || 'None' === $type ) {
			return null;
		}
		return array(
			'engine' => $engine,
			'type'   => $type,
			'from'   => ( 'post' === $found['from'] ) ? 'post' : 'default',
		);
	}

	/**
	 * Yoast: a page type and (for posts) an article type, each either set on the
	 * post (post meta, empty = use the default) or defaulted per post type in the
	 * "wpseo_titles" option. An article type, when there is one, is the more
	 * specific description of a post, so it wins over the page type.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	private static function yoast( $post ) {
		$titles  = get_option( 'wpseo_titles', array() );
		$titles  = is_array( $titles ) ? $titles : array();
		$pt      = $post->post_type;
		$article = trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_schema_article_type', true ) );
		$page    = trim( (string) get_post_meta( $post->ID, '_yoast_wpseo_schema_page_type', true ) );

		$article_from = ( '' !== $article ) ? 'post' : 'default';
		if ( '' === $article && isset( $titles[ 'schema-article-type-' . $pt ] ) ) {
			$article = (string) $titles[ 'schema-article-type-' . $pt ];
		}
		$page_from = ( '' !== $page ) ? 'post' : 'default';
		if ( '' === $page ) {
			if ( isset( $titles[ 'schema-page-type-' . $pt ] ) ) {
				$page = (string) $titles[ 'schema-page-type-' . $pt ];
			} elseif ( 'page' === $pt ) {
				$page = 'WebPage';
			}
		}
		if ( '' === $page && ( '' === $article || 'None' === $article ) ) {
			return null; // Nothing readable: no opinion, so the caller keeps its own default.
		}

		if ( '' !== $article && 'None' !== $article && 'page' !== $pt ) {
			return array( 'type' => $article, 'from' => $article_from );
		}
		if ( '' === $page ) {
			return null;
		}
		return array( 'type' => $page, 'from' => $page_from );
	}

	/**
	 * Rank Math: schemas added to a post are stored as "rank_math_schema_<Type>"
	 * post meta. The WebPage subtype is About/Contact when the page is the one
	 * chosen in its Local SEO settings, and Article comes from the per-post-type
	 * default.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	private static function rankmath( $post ) {
		if ( 'off' === (string) get_post_meta( $post->ID, 'rank_math_rich_snippet', true ) ) {
			return null; // Schema switched off for this post.
		}

		$all = get_post_meta( $post->ID );
		if ( is_array( $all ) ) {
			$own = array();
			foreach ( array_keys( $all ) as $key ) {
				if ( 0 === strpos( (string) $key, 'rank_math_schema_' ) ) {
					$own[] = substr( (string) $key, strlen( 'rank_math_schema_' ) );
				}
			}
			foreach ( array( 'NewsArticle', 'BlogPosting', 'Article', 'Product', 'Service' ) as $wanted ) {
				if ( in_array( $wanted, $own, true ) ) {
					return array( 'type' => $wanted, 'from' => 'post' );
				}
			}
		}

		$titles = get_option( 'rank-math-options-titles', array() );
		$titles = is_array( $titles ) ? $titles : array();
		$pt     = $post->post_type;

		if ( ! empty( $titles['local_seo_about_page'] ) && (int) $titles['local_seo_about_page'] === (int) $post->ID ) {
			return array( 'type' => 'AboutPage', 'from' => 'default' );
		}
		if ( ! empty( $titles['local_seo_contact_page'] ) && (int) $titles['local_seo_contact_page'] === (int) $post->ID ) {
			return array( 'type' => 'ContactPage', 'from' => 'default' );
		}

		if ( isset( $titles[ 'pt_' . $pt . '_default_rich_snippet' ] ) && 'article' === $titles[ 'pt_' . $pt . '_default_rich_snippet' ] ) {
			$type = isset( $titles[ 'pt_' . $pt . '_default_article_type' ] ) ? (string) $titles[ 'pt_' . $pt . '_default_article_type' ] : 'Article';
			return array( 'type' => in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ? $type : 'Article', 'from' => 'default' );
		}
		if ( 'page' === $pt ) {
			return array( 'type' => 'WebPage', 'from' => 'default' );
		}
		return null;
	}

	/**
	 * All in One SEO keeps its post data in its own table, so it is read through
	 * its own model, never with SQL. A post set to "default" follows the per-post-type
	 * default graph.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	private static function aioseo( $post ) {
		try {
			if ( class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
				$model = \AIOSEO\Plugin\Common\Models\Post::getPost( $post->ID );
				$kind  = ( is_object( $model ) && ! empty( $model->schema_type ) ) ? (string) $model->schema_type : '';
				if ( '' !== $kind && 'default' !== strtolower( $kind ) ) {
					$options = ( is_object( $model ) && ! empty( $model->schema_type_options ) ) ? $model->schema_type_options : null;
					if ( is_string( $options ) ) {
						$options = json_decode( $options );
					}
					if ( 'webpage' === strtolower( $kind ) ) {
						$type = ( is_object( $options ) && ! empty( $options->webPage->webPageType ) ) ? (string) $options->webPage->webPageType : 'WebPage';
						return array( 'type' => $type, 'from' => 'post' );
					}
					if ( 'article' === strtolower( $kind ) ) {
						$type = ( is_object( $options ) && ! empty( $options->article->articleType ) ) ? (string) $options->article->articleType : 'Article';
						return array( 'type' => $type, 'from' => 'post' );
					}
					return array( 'type' => $kind, 'from' => 'post' );
				}
			}
			if ( function_exists( 'aioseo' ) ) {
				$plugin = aioseo();
				if ( is_object( $plugin ) && isset( $plugin->schema ) && is_object( $plugin->schema ) && method_exists( $plugin->schema, 'getDefaultPostTypeGraph' ) ) {
					$graph = $plugin->schema->getDefaultPostTypeGraph( $post );
					if ( is_string( $graph ) && '' !== $graph ) {
						return array( 'type' => $graph, 'from' => 'default' );
					}
				}
			}
		} catch ( \Throwable $e ) {
			return null; // A change inside the other plugin must never break the editor.
		}
		return null;
	}
}
