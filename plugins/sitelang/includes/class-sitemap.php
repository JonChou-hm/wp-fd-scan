<?php
/**
 * XML sitemap endpoints for translated content.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes SiteLang-specific XML sitemaps for Google Search Console.
 */
final class Sitemap {
	/**
	 * Languages service.
	 *
	 * @var Languages
	 */
	private $languages;

	/**
	 * Mapping repository.
	 *
	 * @var Mapping_Repository
	 */
	private $mapping;

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Languages service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping ) {
		$this->languages = $languages;
		$this->mapping   = $mapping;
	}

	/**
	 * Register sitemap hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_rewrites' ), 8 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'mod_rewrite_rules', array( $this, 'mod_rewrite_rules' ), 998 );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ), 0 );
	}

	/**
	 * Register sitemap rewrite endpoints.
	 *
	 * @return void
	 */
	public function register_rewrites() {
		add_rewrite_tag( '%sitelang_sitemap%', '([^&]+)' );
		add_rewrite_tag( '%sitelang_sitemap_lang%', '([^&]+)' );
		add_rewrite_rule( '^sitelang-sitemap\.xml$', 'index.php?sitelang_sitemap=index', 'top' );
		add_rewrite_rule( '^sitelang-sitemap/([a-z0-9_-]+)\.xml$', 'index.php?sitelang_sitemap=urlset&sitelang_sitemap_lang=$matches[1]', 'top' );
	}

	/**
	 * Add sitemap query vars.
	 *
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public function query_vars( $vars ) {
		$vars[] = 'sitelang_sitemap';
		$vars[] = 'sitelang_sitemap_lang';
		return $vars;
	}

	/**
	 * Add Apache pass-through rules before static XML short-circuit rules.
	 *
	 * @param string $rules Existing mod_rewrite rules.
	 * @return string
	 */
	public function mod_rewrite_rules( $rules ) {
		$sitemap_rules  = "# SiteLang XML sitemaps\n";
		$sitemap_rules .= "<IfModule mod_rewrite.c>\n";
		$sitemap_rules .= "RewriteEngine On\n";
		$sitemap_rules .= "RewriteRule ^sitelang-sitemap\\.xml$ index.php?sitelang_sitemap=index [L,QSA]\n";
		$sitemap_rules .= "RewriteRule ^sitelang-sitemap/([a-z0-9_-]+)\\.xml$ index.php?sitelang_sitemap=urlset&sitelang_sitemap_lang=$1 [L,QSA]\n";
		$sitemap_rules .= "</IfModule>\n\n";

		return $sitemap_rules . $rules;
	}

	/**
	 * Render matching sitemap requests.
	 *
	 * @return void
	 */
	public function maybe_render_sitemap() {
		if ( $this->is_system_request() ) {
			return;
		}

		$type = sanitize_key( get_query_var( 'sitelang_sitemap' ) );
		if ( '' === $type ) {
			return;
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/xml; charset=' . get_option( 'blog_charset' ) );

		if ( 'index' === $type ) {
			echo $this->build_sitemap_index(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		$language = $this->languages->sanitize_code( get_query_var( 'sitelang_sitemap_lang' ) );
		if ( ! $this->is_supported_language( $language ) ) {
			status_header( 404 );
			echo esc_html__( 'Unknown SiteLang sitemap language.', 'sitelang' );
			exit;
		}

		$this->languages->set_current( $language );
		echo $this->build_urlset( $language ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build sitemap index XML.
	 *
	 * @return string
	 */
	private function build_sitemap_index() {
		$xml  = '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . "\"?>\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $this->get_language_codes() as $language ) {
			$xml .= "<sitemap>\n";
			$xml .= '<loc>' . $this->xml( $this->language_sitemap_url( $language ) ) . "</loc>\n";
			$lastmod = $this->lastmod_for_language( $language );
			if ( $lastmod ) {
				$xml .= '<lastmod>' . $this->xml( $lastmod ) . "</lastmod>\n";
			}
			$xml .= "</sitemap>\n";
		}

		$xml .= "</sitemapindex>\n";

		return $xml;
	}

	/**
	 * Build URL set XML for one language.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private function build_urlset( $language ) {
		$xml  = '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . "\"?>\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

		foreach ( $this->get_entries_for_language( $language ) as $entry ) {
			$xml .= "<url>\n";
			$xml .= '<loc>' . $this->xml( $entry['loc'] ) . "</loc>\n";
			if ( ! empty( $entry['lastmod'] ) ) {
				$xml .= '<lastmod>' . $this->xml( $entry['lastmod'] ) . "</lastmod>\n";
			}
			foreach ( $entry['alternates'] as $alternate_language => $alternate_url ) {
				$xml .= '<xhtml:link rel="alternate" hreflang="' . esc_attr( $alternate_language ) . '" href="' . esc_url( $alternate_url ) . "\" />\n";
			}
			$xml .= "</url>\n";
		}

		$xml .= "</urlset>\n";

		return $xml;
	}

	/**
	 * Get sitemap entries for one language.
	 *
	 * @param string $language Language code.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_entries_for_language( $language ) {
		$entries = array();
		$ids     = $this->get_post_ids_for_language( $language );

		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || $this->is_noindex( $post_id ) ) {
				continue;
			}

			$root_id = $this->mapping->get_root_id( $post_id );
			if ( ! $root_id ) {
				$root_id = $post_id;
			}

			$url = get_permalink( $post_id );
			if ( ! $url ) {
				continue;
			}

			$entries[] = array(
				'loc'        => $url,
				'lastmod'    => get_post_modified_time( 'c', true, $post_id ),
				'alternates' => $this->alternate_urls( $root_id ),
			);
		}

		return $entries;
	}

	/** Count the entries that the public language sitemap would currently emit. */
	public function entry_count( $language ) {
		return count( $this->get_entries_for_language( $language ) );
	}

	/**
	 * Get post IDs for a language sitemap.
	 *
	 * @param string $language Language code.
	 * @return array<int,int>
	 */
	private function get_post_ids_for_language( $language ) {
		if ( $language === $this->languages->get_default_code() ) {
			return get_posts(
				array(
					'post_type'      => $this->public_post_types(),
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'meta_query'     => array(
						array(
							'key'     => '_sitelang_is_translation',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
		}

		$ids = array();
		foreach ( $this->mapping->get_for_language( $language ) as $row ) {
			if ( ! in_array( $row->content_type, $this->public_post_types(), true ) ) {
				continue;
			}

			$translation_id = (int) $row->translation_id;
			if ( 'complete' === $row->status && 'publish' === get_post_status( $translation_id ) && (bool) apply_filters( 'sitelang_translation_is_frontend_ready', true, $translation_id, $row ) ) {
				$ids[] = $translation_id;
			}
		}

		return $ids;
	}

	/**
	 * Build alternate URLs for linked translations.
	 *
	 * @param int $root_id Original post ID.
	 * @return array<string,string>
	 */
	private function alternate_urls( $root_id ) {
		$alternates   = array();
		$default_code = $this->languages->get_default_code();
		$default_url  = get_permalink( $root_id );

		if ( $default_url ) {
			$alternates[ $default_code ] = $default_url;
			$alternates['x-default']     = $default_url;
		}

		foreach ( $this->languages->get_enabled() as $code => $language ) {
			$translation_id = $this->mapping->get_ready_translation_id( $root_id, $code );
			if ( $translation_id ) {
				$alternates[ $code ] = get_permalink( $translation_id );
			}
		}

		return array_filter( $alternates );
	}

	/**
	 * Last modified date for sitemap index entry.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private function lastmod_for_language( $language ) {
		$ids = $this->get_post_ids_for_language( $language );
		if ( empty( $ids ) ) {
			return '';
		}

		$latest = '';
		foreach ( $ids as $post_id ) {
			$modified = get_post_modified_time( 'c', true, $post_id );
			if ( $modified && $modified > $latest ) {
				$latest = $modified;
			}
		}

		return $latest;
	}

	/**
	 * Public post types included in SiteLang sitemaps.
	 *
	 * @return array<int,string>
	 */
	private function public_post_types() {
		return array( 'page', 'post', 'product' );
	}

	/**
	 * Language codes with sitemaps.
	 *
	 * @return array<int,string>
	 */
	private function get_language_codes() {
		$languages = (array) apply_filters( 'sitelang_frontend_languages', $this->languages->get_enabled() );
		return array_values( array_unique( array_merge( array( $this->languages->get_default_code() ), array_keys( $languages ) ) ) );
	}

	/**
	 * Whether a sitemap language is supported.
	 *
	 * @param string $language Language code.
	 * @return bool
	 */
	private function is_supported_language( $language ) {
		return in_array( $language, $this->get_language_codes(), true );
	}

	/**
	 * Language sitemap URL.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private function language_sitemap_url( $language ) {
		return home_url( 'sitelang-sitemap/' . $language . '.xml' );
	}

	/**
	 * Check common SEO noindex fields.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_noindex( $post_id ) {
		$yoast = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === (string) $yoast ) {
			return true;
		}

		$rank_math = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}

		$aioseo = get_post_meta( $post_id, '_aioseo_robots_noindex', true );
		return '1' === (string) $aioseo;
	}

	/**
	 * Escape XML text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function xml( $value ) {
		return esc_xml( (string) $value );
	}

	/**
	 * Whether this is an admin/auth/API/system request.
	 *
	 * @return bool
	 */
	private function is_system_request() {
		if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return true;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $script, 'wp-login.php' )
			|| false !== strpos( $uri, '/wp-login.php' )
			|| false !== strpos( $uri, '/wp-admin/' )
			|| false !== strpos( $uri, '/wp-json/' );
	}
}
