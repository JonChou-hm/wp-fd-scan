<?php
/**
 * XML and HTML sitemaps.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sitemap renderer.
 */
final class Sitemap {
	/**
	 * Render XML endpoint.
	 *
	 * @return void
	 */
	public static function maybe_render(): void {
		if ( get_query_var( 'rank_pro_seo_sitemap_xsl' ) || self::is_xsl_request() ) {
			self::render_xsl();
			exit;
		}

		$type = get_query_var( 'rank_pro_seo_sitemap' );
		$page = max( 1, absint( get_query_var( 'rank_pro_seo_sitemap_page' ) ) );

		if ( ! $type ) {
			$matched = self::match_request();
			if ( $matched ) {
				$type = $matched['type'];
				$page = $matched['page'];
			}
		}

		if ( ! $type || ! rank_pro_seo_is_module_enabled( 'sitemap' ) ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/xml; charset=' . get_bloginfo( 'charset' ) );

		if ( 'index' === $type ) {
			self::render_index();
		} else {
			self::render_urlset( sanitize_key( $type ), $page );
		}
		exit;
	}

	/**
	 * Match sitemap requests without relying only on rewrite rules.
	 *
	 * @return array{type:string,page:int}|null
	 */
	private static function match_request(): ?array {
		$path = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		if ( in_array( $path, array( 'rank-pro-seo-sitemap.xml', 'sitemap.xml', 'sitemap_index.xml' ), true ) ) {
			return array( 'type' => 'index', 'page' => 1 );
		}

		if ( preg_match( '/^(?:rank-pro-seo-)?sitemap-([a-z0-9_-]+)-([0-9]+)\.xml$/', $path, $matches ) ) {
			return array(
				'type' => sanitize_key( $matches[1] ),
				'page' => max( 1, absint( $matches[2] ) ),
			);
		}

		return null;
	}

	/**
	 * Whether the current request is for the sitemap stylesheet.
	 *
	 * @return bool
	 */
	private static function is_xsl_request(): bool {
		$path      = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		return 'rank-pro-seo-sitemap.xsl' === $path;
	}

	/**
	 * Render index.
	 *
	 * @return void
	 */
	private static function render_index(): void {
		$options = get_option( 'rank_pro_seo_options', array() );
		$max     = max( 100, (int) ( $options['sitemap_max_urls'] ?? 1000 ) );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		self::render_stylesheet_instruction();
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( (array) ( $options['sitemap_post_types'] ?? array( 'post', 'page' ) ) as $post_type ) {
			$post_type = sanitize_key( $post_type );
			$count     = wp_count_posts( $post_type );
			$total     = isset( $count->publish ) ? (int) $count->publish : 0;
			$pages     = max( 1, (int) ceil( $total / $max ) );
			for ( $page = 1; $page <= $pages; $page++ ) {
				self::render_sitemap_index_item( self::sitemap_url( $post_type, $page ) );
			}
		}
		foreach ( (array) ( $options['sitemap_taxonomies'] ?? array() ) as $taxonomy ) {
			$taxonomy = sanitize_key( $taxonomy );
			$count    = wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
			if ( is_wp_error( $count ) ) {
				continue;
			}
			$total = (int) $count;
			if ( 0 >= $total ) {
				continue;
			}
			$pages = max( 1, (int) ceil( $total / $max ) );
			for ( $page = 1; $page <= $pages; $page++ ) {
				self::render_sitemap_index_item( self::sitemap_url( 'tax-' . $taxonomy, $page ) );
			}
		}
		echo '</sitemapindex>';
	}

	/**
	 * Render sitemap index item.
	 *
	 * @param string $url Sitemap URL.
	 * @return void
	 */
	private static function render_sitemap_index_item( string $url ): void {
		echo '<sitemap><loc>' . esc_url( $url ) . '</loc><lastmod>' . esc_html( gmdate( DATE_W3C ) ) . '</lastmod></sitemap>' . "\n";
	}

	/**
	 * Get sitemap index URL.
	 *
	 * @return string
	 */
	public static function index_url(): string {
		return get_option( 'permalink_structure' ) ? home_url( '/sitemap.xml' ) : add_query_arg( 'rank_pro_seo_sitemap', 'index', home_url( '/' ) );
	}

	/**
	 * Get child sitemap URL.
	 *
	 * @param string $type Sitemap type.
	 * @param int    $page Page.
	 * @return string
	 */
	public static function sitemap_url( string $type, int $page = 1 ): string {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/sitemap-' . sanitize_key( $type ) . '-' . max( 1, $page ) . '.xml' );
		}

		return add_query_arg(
			array(
				'rank_pro_seo_sitemap'      => sanitize_key( $type ),
				'rank_pro_seo_sitemap_page' => max( 1, $page ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Render URL set.
	 *
	 * @param string $post_type Post type.
	 * @param int    $page      Page.
	 * @return void
	 */
	private static function render_urlset( string $post_type, int $page ): void {
		if ( 0 === strpos( $post_type, 'tax-' ) ) {
			self::render_taxonomy_urlset( substr( $post_type, 4 ), $page );
			return;
		}

		$max      = (int) rank_pro_seo_get_option( 'sitemap_max_urls', 1000 );
		$excluded = array_map( 'absint', (array) rank_pro_seo_get_option( 'sitemap_excluded_posts', array() ) );
		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $max,
				'paged'                  => $page,
				'post__not_in'           => $excluded,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		self::render_stylesheet_instruction();
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		foreach ( $query->posts as $post ) {
			self::render_post_url_item( $post );
		}
		echo '</urlset>';
	}

	/**
	 * Render taxonomy URL set.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param int    $page     Page.
	 * @return void
	 */
	private static function render_taxonomy_urlset( string $taxonomy, int $page ): void {
		$max   = (int) rank_pro_seo_get_option( 'sitemap_max_urls', 1000 );
		$terms = get_terms(
			array(
				'taxonomy'   => sanitize_key( $taxonomy ),
				'hide_empty' => true,
				'number'     => $max,
				'offset'     => ( max( 1, $page ) - 1 ) * $max,
			)
		);

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		self::render_stylesheet_instruction();
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				echo '<url><loc>' . esc_url( $link ) . '</loc><lastmod>' . esc_html( gmdate( DATE_W3C ) ) . '</lastmod></url>' . "\n";
			}
		}
		echo '</urlset>';
	}

	/**
	 * Render a post URL item with optional images.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	private static function render_post_url_item( \WP_Post $post ): void {
		$images = self::post_images( $post );
		echo '<url><loc>' . esc_url( get_permalink( $post ) ) . '</loc><lastmod>' . esc_html( get_post_modified_time( DATE_W3C, true, $post ) ) . '</lastmod>';
		foreach ( $images as $image ) {
			echo '<image:image><image:loc>' . esc_url( $image ) . '</image:loc></image:image>';
		}
		echo '</url>' . "\n";
	}

	/**
	 * Get sitemap images for a post.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<int,string>
	 */
	private static function post_images( \WP_Post $post ): array {
		if ( ! rank_pro_seo_get_option( 'sitemap_include_images', 1 ) ) {
			return array();
		}

		$images = array();
		$thumb  = get_the_post_thumbnail_url( $post, 'full' );
		if ( $thumb ) {
			$images[] = $thumb;
		}

		$attachments = get_attached_media( 'image', $post );
		foreach ( $attachments as $attachment ) {
			$url = wp_get_attachment_url( $attachment->ID );
			if ( $url ) {
				$images[] = $url;
			}
		}

		return array_values( array_unique( $images ) );
	}

	/**
	 * Get sitemap stylesheet URL.
	 *
	 * @return string
	 */
	private static function xsl_url(): string {
		return get_option( 'permalink_structure' ) ? home_url( '/rank-pro-seo-sitemap.xsl' ) : add_query_arg( 'rank_pro_seo_sitemap_xsl', '1', home_url( '/' ) );
	}

	/**
	 * Render optional XML stylesheet instruction.
	 *
	 * @return void
	 */
	private static function render_stylesheet_instruction(): void {
		if ( rank_pro_seo_get_option( 'sitemap_browser_style', 1 ) ) {
			echo '<?xml-stylesheet type="text/xsl" href="' . esc_url( self::xsl_url() ) . '"?>' . "\n";
		}
	}

	/**
	 * Render browser stylesheet for XML sitemaps.
	 *
	 * @return void
	 */
	private static function render_xsl(): void {
		nocache_headers();
		header( 'Content-Type: application/xml; charset=' . get_bloginfo( 'charset' ) );
		$site_name = esc_html( get_bloginfo( 'name' ) );
		$home_url  = esc_url( home_url( '/' ) );
		echo '<?xml version="1.0" encoding="UTF-8"?>';
		?>
<xsl:stylesheet version="1.0"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
	xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
	<xsl:output method="html" encoding="UTF-8" indent="yes" />
	<xsl:template match="/">
		<html lang="en">
			<head>
				<title>Rank Pro SEO Sitemap</title>
				<meta name="viewport" content="width=device-width, initial-scale=1" />
				<link rel="stylesheet" type="text/css" href="<?php echo esc_url( RANK_PRO_SEO_URL . 'assets/css/sitemap.css' ); ?>" />
			</head>
			<body>
				<div class="wrap">
					<header class="top">
						<div class="brand"><span class="mark">R</span><span>Rank Pro SEO</span></div>
						<a href="<?php echo esc_url( $home_url ); ?>">Homepage</a>
					</header>
					<section class="hero">
						<div>
							<span class="pill">Rank Pro SEO</span>
							<h1>XML Sitemap</h1>
							<p>This sitemap is generated by Rank Pro SEO for <strong><?php echo esc_html( $site_name ); ?></strong>. Search engines can use it to discover important public URLs.</p>
						</div>
						<div class="score">
							<small>Website</small>
							<strong><?php echo esc_html( $site_name ); ?></strong>
							<a href="<?php echo esc_url( $home_url ); ?>">Visit homepage</a>
						</div>
					</section>
					<section class="cards">
						<div class="card"><small>Sitemap Files</small><strong><xsl:value-of select="count(sitemap:sitemapindex/sitemap:sitemap)" /></strong></div>
						<div class="card"><small>Page URLs</small><strong><xsl:value-of select="count(sitemap:urlset/sitemap:url)" /></strong></div>
						<div class="card"><small>Document Type</small><strong><xsl:choose><xsl:when test="sitemap:sitemapindex">Index</xsl:when><xsl:otherwise>URL Set</xsl:otherwise></xsl:choose></strong></div>
					</section>
					<div class="panel">
						<div class="panel-head">
							<h2>Sitemap Entries</h2>
							<span class="badge">Valid XML</span>
						</div>
						<xsl:choose>
							<xsl:when test="sitemap:sitemapindex">
								<table>
									<thead><tr><th>Sitemap URL</th><th>Last Modified</th></tr></thead>
									<tbody>
										<xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
											<tr><td class="url"><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc" /></a></td><td class="date"><xsl:value-of select="sitemap:lastmod" /></td></tr>
										</xsl:for-each>
									</tbody>
								</table>
							</xsl:when>
							<xsl:otherwise>
								<table>
									<thead><tr><th>URL</th><th>Last Modified</th><th>Images</th></tr></thead>
									<tbody>
										<xsl:for-each select="sitemap:urlset/sitemap:url">
											<tr><td class="url"><a href="{sitemap:loc}"><xsl:value-of select="sitemap:loc" /></a></td><td class="date"><xsl:value-of select="sitemap:lastmod" /></td><td><xsl:value-of select="count(image:image)" /></td></tr>
										</xsl:for-each>
									</tbody>
								</table>
							</xsl:otherwise>
						</xsl:choose>
					</div>
					<div class="foot">Generated by Rank Pro SEO - Unlimited Keywords. Complete WordPress SEO. Free.</div>
				</div>
			</body>
		</html>
	</xsl:template>
</xsl:stylesheet>
		<?php
	}

	/**
	 * HTML sitemap shortcode.
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function html_shortcode( array $atts = array() ): string {
		$atts = shortcode_atts( array( 'post_type' => 'page', 'limit' => 100 ), $atts, 'rank_pro_seo_sitemap' );
		$posts = get_posts( array( 'post_type' => sanitize_key( $atts['post_type'] ), 'post_status' => 'publish', 'numberposts' => absint( $atts['limit'] ) ) );
		$html  = '<ul class="rank-pro-seo-html-sitemap">';
		foreach ( $posts as $post ) {
			$html .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
		}
		$html .= '</ul>';
		return $html;
	}
}
