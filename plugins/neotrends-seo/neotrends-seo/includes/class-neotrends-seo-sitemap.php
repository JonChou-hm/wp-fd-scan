<?php
/**
 * XML Sitemap & Google News Sitemap Generator.
 * 100% local, zero unsolicited external requests.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_Sitemap {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 20 );
		add_action( 'parse_request', array( $this, 'render_sitemap' ), 1 );
		add_action( 'template_redirect', array( $this, 'render_sitemap' ), 1 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
	}

	/**
	 * Register custom rewrite rules for XML sitemaps.
	 */
	public function register_rewrite_rules() {
		add_rewrite_rule( '^neotrends-sitemap\.xml$', 'index.php?neotrends_seo_sitemap=1', 'top' );
		add_rewrite_rule( '^neotrends-sitemap-posts\.xml$', 'index.php?neotrends_seo_sitemap=posts', 'top' );
		add_rewrite_rule( '^neotrends-sitemap-pages\.xml$', 'index.php?neotrends_seo_sitemap=pages', 'top' );
		add_rewrite_rule( '^neotrends-sitemap-news\.xml$', 'index.php?neotrends_seo_sitemap=news', 'top' );
	}

	/**
	 * Flush rewrite rules once on version upgrade.
	 */
	public function maybe_flush_rewrite_rules() {
		$stored_version = get_option( 'neotrends_seo_sitemap_version', '' );
		if ( NEOTRENDS_SEO_VERSION !== $stored_version ) {
			flush_rewrite_rules( false );
			update_option( 'neotrends_seo_sitemap_version', NEOTRENDS_SEO_VERSION );
		}
	}

	/**
	 * Register custom query var.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'neotrends_seo_sitemap';
		return $vars;
	}

	/**
	 * Render XML sitemap if requested.
	 */
	public function render_sitemap() {
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = strtok( $request_uri, '?' );
		$sitemap_type = get_query_var( 'neotrends_seo_sitemap' );

		if ( empty( $sitemap_type ) && ! empty( $request_path ) ) {
			if ( preg_match( '#/neotrends-sitemap\.xml$#', $request_path ) ) {
				$sitemap_type = '1';
			} elseif ( preg_match( '#/neotrends-sitemap-posts\.xml$#', $request_path ) ) {
				$sitemap_type = 'posts';
			} elseif ( preg_match( '#/neotrends-sitemap-pages\.xml$#', $request_path ) ) {
				$sitemap_type = 'pages';
			} elseif ( preg_match( '#/neotrends-sitemap-news\.xml$#', $request_path ) ) {
				$sitemap_type = 'news';
			}
		}

		if ( empty( $sitemap_type ) ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );

		if ( '1' === $sitemap_type ) {
			$this->render_sitemap_index();
		} elseif ( 'posts' === $sitemap_type ) {
			$this->render_sitemap_for_type( 'post', '0.8' );
		} elseif ( 'pages' === $sitemap_type ) {
			$this->render_sitemap_for_type( 'page', '0.6' );
		} elseif ( 'news' === $sitemap_type ) {
			$this->render_news_sitemap();
		}

		exit;
	}

	/**
	 * Render sitemap index XML.
	 */
	private function render_sitemap_index() {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$latest_post = get_posts(
			array(
				'numberposts'   => 1,
				'post_type'     => 'post',
				'post_status'   => 'publish',
				'no_found_rows' => true,
			)
		);

		if ( ! empty( $latest_post ) ) {
			echo "  <sitemap>\n";
			echo '    <loc>' . esc_url( home_url( '/neotrends-sitemap-posts.xml' ) ) . "</loc>\n";
			echo '    <lastmod>' . esc_html( get_the_modified_date( 'c', $latest_post[0] ) ) . "</lastmod>\n";
			echo "  </sitemap>\n";

			echo "  <sitemap>\n";
			echo '    <loc>' . esc_url( home_url( '/neotrends-sitemap-news.xml' ) ) . "</loc>\n";
			echo '    <lastmod>' . esc_html( get_the_date( 'c', $latest_post[0] ) ) . "</lastmod>\n";
			echo "  </sitemap>\n";
		}

		$latest_page = get_posts(
			array(
				'numberposts'   => 1,
				'post_type'     => 'page',
				'post_status'   => 'publish',
				'no_found_rows' => true,
			)
		);

		if ( ! empty( $latest_page ) ) {
			echo "  <sitemap>\n";
			echo '    <loc>' . esc_url( home_url( '/neotrends-sitemap-pages.xml' ) ) . "</loc>\n";
			echo '    <lastmod>' . esc_html( get_the_modified_date( 'c', $latest_page[0] ) ) . "</lastmod>\n";
			echo "  </sitemap>\n";
		}

		echo "</sitemapindex>\n";
	}

	/**
	 * Render Google News sitemap (last 48 hours with fallback to latest 5 posts).
	 */
	private function render_news_sitemap() {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		echo '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"' . "\n";
		echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'date_query'     => array(
					array(
						'after' => '48 hours ago',
					),
				),
			)
		);

		if ( empty( $posts ) ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 5,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);
		}

		$pub_name  = get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'Blog';
		$lang_raw  = get_bloginfo( 'language' ) ? get_bloginfo( 'language' ) : 'en-US';
		$lang_code = strtolower( substr( $lang_raw, 0, 2 ) );
		if ( empty( $lang_code ) ) {
			$lang_code = 'en';
		}

		foreach ( $posts as $post ) {
			$robots = get_post_meta( $post->ID, '_neotrends_seo_robots', true );
			if ( ! empty( $robots ) && false !== strpos( $robots, 'noindex' ) ) {
				continue;
			}

			$canonical = get_post_meta( $post->ID, '_neotrends_seo_canonical_url', true );
			$url       = ! empty( $canonical ) ? $canonical : get_permalink( $post );
			$seo_title = get_post_meta( $post->ID, '_neotrends_seo_title', true );
			$title     = ! empty( $seo_title ) ? $seo_title : get_the_title( $post );

			echo "  <url>\n";
			echo '    <loc>' . esc_url( $url ) . "</loc>\n";
			echo "    <news:news>\n";
			echo "      <news:publication>\n";
			echo '        <news:name>' . esc_html( $pub_name ) . "</news:name>\n";
			echo '        <news:language>' . esc_html( $lang_code ) . "</news:language>\n";
			echo "      </news:publication>\n";
			echo '      <news:publication_date>' . esc_html( get_the_date( 'c', $post ) ) . "</news:publication_date>\n";
			echo '      <news:title>' . esc_html( wp_strip_all_tags( $title ) ) . "</news:title>\n";
			echo "    </news:news>\n";

			$image_url = get_the_post_thumbnail_url( $post->ID, 'full' );
			if ( ! empty( $image_url ) ) {
				echo "    <image:image>\n";
				echo '      <image:loc>' . esc_url( $image_url ) . "</image:loc>\n";
				echo '      <image:title>' . esc_html( get_the_title( $post ) ) . "</image:title>\n";
				echo "    </image:image>\n";
			}

			echo "  </url>\n";
		}

		echo "</urlset>\n";
	}

	/**
	 * Generic XML sitemap renderer for a given post type.
	 *
	 * @param string $post_type        Post type slug.
	 * @param string $default_priority Default sitemap priority.
	 */
	private function render_sitemap_for_type( $post_type, $default_priority ) {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		if ( 'page' === $post_type ) {
			echo "  <url>\n";
			echo '    <loc>' . esc_url( home_url( '/' ) ) . "</loc>\n";
			echo "    <changefreq>daily</changefreq>\n";
			echo "    <priority>1.0</priority>\n";
			echo "  </url>\n";
		}

		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		foreach ( $posts as $post ) {
			$robots = get_post_meta( $post->ID, '_neotrends_seo_robots', true );
			if ( ! empty( $robots ) && false !== strpos( $robots, 'noindex' ) ) {
				continue;
			}

			$canonical = get_post_meta( $post->ID, '_neotrends_seo_canonical_url', true );
			$url       = ! empty( $canonical ) ? $canonical : get_permalink( $post );

			echo "  <url>\n";
			echo '    <loc>' . esc_url( $url ) . "</loc>\n";
			echo '    <lastmod>' . esc_html( get_the_modified_date( 'c', $post ) ) . "</lastmod>\n";
			echo "    <changefreq>weekly</changefreq>\n";
			echo '    <priority>' . esc_html( $default_priority ) . "</priority>\n";

			$image_url = get_the_post_thumbnail_url( $post->ID, 'full' );
			if ( ! empty( $image_url ) ) {
				echo "    <image:image>\n";
				echo '      <image:loc>' . esc_url( $image_url ) . "</image:loc>\n";
				echo '      <image:title>' . esc_html( get_the_title( $post ) ) . "</image:title>\n";
				echo "    </image:image>\n";
			}

			echo "  </url>\n";
		}

		echo "</urlset>\n";
	}

	/**
	 * Activation helper.
	 */
	public static function activate() {
		$instance = new self();
		$instance->register_rewrite_rules();
		flush_rewrite_rules();
	}
}

new NeoTrends_SEO_Sitemap();
