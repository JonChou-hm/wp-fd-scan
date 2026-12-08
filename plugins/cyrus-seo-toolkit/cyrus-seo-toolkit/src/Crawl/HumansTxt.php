<?php
/**
 * /humans.txt output.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Crawl;

use WP_Post;
use WP_Query;

/**
 * Renders a virtual /humans.txt (humanstxt.org): a plain-text note about the
 * people and the site behind it. Off by default. The site owner writes the
 * text; while the field is empty only a short block of facts about the site
 * is generated — names of people are never made up.
 */
final class HumansTxt {

	/**
	 * Option key holding the plugin's settings array.
	 */
	private const OPTION_KEY = 'seo_wp_settings';

	/**
	 * Registers the rewrite rule, query var and request dispatcher.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		// Priority 1 for the same reason as in LlmsTxt::register(): core's
		// redirect_canonical() would otherwise redirect this virtual route.
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 1 );
	}

	/**
	 * Adds the /humans.txt rewrite rule. A real humans.txt file in the web
	 * root is answered by the web server before WordPress sees the request.
	 */
	public function add_rewrite_rule(): void {
		add_rewrite_rule( '^humans\.txt$', 'index.php?seo_wp_humans=1', 'top' );
	}

	/**
	 * Registers the seo_wp_humans query var.
	 *
	 * @param string[] $vars Query vars known to WordPress core.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'seo_wp_humans';

		return $vars;
	}

	/**
	 * Renders the file, or 404s when it is switched off.
	 */
	public function maybe_render(): void {
		if ( '' === (string) get_query_var( 'seo_wp_humans' ) ) {
			return;
		}

		$settings = get_option( self::OPTION_KEY, array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( empty( $settings['enable_humans_txt'] ) ) {
			// A real 404 (see LlmsTxt::maybe_render() for why the main query is marked too).
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		$custom = isset( $settings['humans_txt_custom'] ) ? (string) $settings['humans_txt_custom'] : '';

		header( 'Content-Type: text/plain; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::body( $custom, $this->site_facts() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain response; the custom text is stored through sanitize_textarea_field() and facts are plain text.
		exit;
	}

	/**
	 * The text of the file: what the site owner wrote, or — while that is
	 * empty — a short block of facts about the site.
	 *
	 * @param string               $custom Text from the settings field.
	 * @param array<string,string> $site   Facts: name, url, language, updated.
	 */
	public static function body( string $custom, array $site ): string {
		$custom = trim( str_replace( array( "\r\n", "\r" ), "\n", $custom ) );

		if ( '' !== $custom ) {
			return $custom . "\n";
		}

		$lines = array( '/* SITE */' );

		foreach (
			array(
				'Name'        => 'name',
				'URL'         => 'url',
				'Language'    => 'language',
				'Last update' => 'updated',
			) as $label => $key
		) {
			$value = isset( $site[ $key ] ) ? trim( preg_replace( '/\s+/', ' ', $site[ $key ] ) ?? '' ) : '';
			if ( '' !== $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Facts about the site for the generated block.
	 *
	 * @return array<string,string>
	 */
	private function site_facts(): array {
		$updated = '';
		$latest  = new WP_Query(
			array(
				'post_type'              => 'any',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( isset( $latest->posts[0] ) && $latest->posts[0] instanceof WP_Post ) {
			$updated = get_post_modified_time( 'Y/m/d', true, $latest->posts[0] );
			$updated = is_string( $updated ) ? $updated : '';
		}

		return array(
			'name'     => (string) get_bloginfo( 'name' ),
			'url'      => home_url( '/' ),
			'language' => (string) get_bloginfo( 'language' ),
			'updated'  => $updated,
		);
	}
}
