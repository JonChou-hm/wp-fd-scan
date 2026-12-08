<?php
/**
 * The features a site can switch on or off, in one list.
 *
 * Each module is one setting that its code already honours; this registry gives them a
 * single place in the admin (Dashboard → Features) and lets add-ons register their own.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Module registry.
 */
class AriSEO_Modules {

	/**
	 * All modules, grouped.
	 *
	 * @return array<string,array{label:string,desc:string,key:string,group:string,tab:string,available?:bool,note?:string}>
	 */
	public static function all() {
		$modules = array(
			'schema'           => array(
				'group' => 'appearance',
				'key'   => 'schema_enabled',
				'tab'   => 'business',
				'label' => __( 'Schema.org structured data', 'ariseo' ),
				'desc'  => __( 'Describes your business, pages, articles and breadcrumbs to search engines in JSON-LD.', 'ariseo' ),
			),
			'local'            => array(
				'group' => 'appearance',
				'key'   => 'local_enabled',
				'tab'   => 'business',
				'label' => __( 'Local business', 'ariseo' ),
				'desc'  => __( 'Address, phone, opening hours and map position for businesses customers visit or call.', 'ariseo' ),
			),
			'open_graph'       => array(
				'group' => 'appearance',
				'key'   => 'og_enabled',
				'tab'   => 'business',
				'label' => __( 'Social previews (Open Graph)', 'ariseo' ),
				'desc'  => __( 'Title, description and image when a page is shared on Facebook, LinkedIn, WhatsApp, Slack and others.', 'ariseo' ),
			),
			'twitter'          => array(
				'group' => 'appearance',
				'key'   => 'twitter_enabled',
				'tab'   => 'business',
				'label' => __( 'X (Twitter) cards', 'ariseo' ),
				'desc'  => __( 'Large image previews when a page is shared on X.', 'ariseo' ),
			),
			'breadcrumbs'      => array(
				'group' => 'appearance',
				'key'   => 'bc_enabled',
				'tab'   => 'breadcrumbs',
				'label' => __( 'Breadcrumb schema', 'ariseo' ),
				'desc'  => __( 'Adds the trail search engines show in place of the URL. The breadcrumb block and shortcode work either way.', 'ariseo' ),
			),
			'image_alt'        => array(
				'group' => 'appearance',
				'key'   => 'img_alt_library',
				'tab'   => 'content',
				'label' => __( 'Alt text from the Media Library', 'ariseo' ),
				'desc'  => __( 'Images with empty alt text get the Alt Text you wrote in the Media Library when the page is shown.', 'ariseo' ),
			),
			'analysis'         => array(
				'group' => 'editor',
				'key'   => 'analysis_enabled',
				'tab'   => 'settings',
				'label' => __( 'Content analysis', 'ariseo' ),
				'desc'  => __( 'Focus keyphrase and readability checks while you write. Runs in your browser.', 'ariseo' ),
			),
			'primary_term'     => array(
				'group' => 'editor',
				'key'   => 'primary_term',
				'tab'   => 'settings',
				'label' => __( 'Primary category', 'ariseo' ),
				'desc'  => sprintf( /* translators: %s: the %category% variable */ __( 'Choose which category leads breadcrumbs and %s permalinks when a post has several.', 'ariseo' ), '%category%' ),
			),
			'sitemap'          => array(
				'group' => 'crawling',
				'key'   => 'sitemap_enabled',
				'tab'   => 'crawl',
				'label' => __( 'XML sitemap', 'ariseo' ),
				'desc'  => __( 'Lists every indexable page so search engines find new and changed content.', 'ariseo' ),
			),
			'query_protection' => array(
				'group' => 'crawling',
				'key'   => 'query_protection',
				'tab'   => 'crawl',
				'label' => __( 'Junk address protection', 'ariseo' ),
				'desc'  => __( 'Made-up addresses such as /?p=abc are kept out of search results.', 'ariseo' ),
			),
			'search_spam'      => array(
				'group' => 'crawling',
				'key'   => 'search_spam',
				'tab'   => 'crawl',
				'label' => __( 'Search spam protection', 'ariseo' ),
				'desc'  => __( 'Site searches containing a web address answer 404, so spam never appears in a title.', 'ariseo' ),
			),
			'llms'             => array(
				'group' => 'crawling',
				'key'   => 'llms_enabled',
				'tab'   => 'crawl',
				'label' => __( 'llms.txt', 'ariseo' ),
				'desc'  => __( 'A short map of your site for AI agents. Google Search does not use it.', 'ariseo' ),
			),
			'indexnow'         => array(
				'group' => 'crawling',
				'key'   => 'indexnow_enabled',
				'tab'   => 'crawl',
				'label' => __( 'IndexNow', 'ariseo' ),
				'desc'  => __( 'Tells Bing, Yandex and other IndexNow engines when you publish or update a page.', 'ariseo' ),
			),
			'redirects'        => array(
				'group' => 'redirects',
				'key'   => 'redirects_enabled',
				'tab'   => 'redirects',
				'label' => __( 'Redirects', 'ariseo' ),
				'desc'  => __( 'Send visitors from old addresses to new ones (301, 302, 307, 308, 410, 451).', 'ariseo' ),
			),
			'auto_redirect'    => array(
				'group' => 'redirects',
				'key'   => 'auto_redirect',
				'tab'   => 'redirects',
				'label' => __( 'Automatic redirects', 'ariseo' ),
				'desc'  => __( 'When a published page, category or tag changes its address, the old one is redirected.', 'ariseo' ),
			),
			'log_404'          => array(
				'group' => 'redirects',
				'key'   => 'log_404',
				'tab'   => 'redirects',
				'label' => __( '404 log', 'ariseo' ),
				'desc'  => __( 'Counts missing addresses visitors ask for. Keeps no IP addresses or browser details.', 'ariseo' ),
			),
			'abilities'        => array(
				'group'     => 'integrations',
				'key'       => 'abilities_enabled',
				'tab'       => 'settings',
				'label'     => __( 'AI assistants', 'ariseo' ),
				'desc'      => __( 'Lets AI tools connected through the WordPress Abilities API read and edit SEO fields, within the signed-in user’s rights.', 'ariseo' ),
				'available' => AriSEO_Abilities::supported(),
				'note'      => __( 'Needs WordPress 6.9 or later.', 'ariseo' ),
			),
			'headless'         => array(
				'group' => 'integrations',
				'key'   => 'headless_enabled',
				'tab'   => 'settings',
				'label' => __( 'Headless front ends', 'ariseo' ),
				'desc'  => __( 'Sends the SEO head over the REST API and WPGraphQL to front ends such as Next.js or Astro.', 'ariseo' ),
			),
		);
		/**
		 * Filter the modules shown under Dashboard → Features (add-ons add their own).
		 *
		 * @param array $modules id => module.
		 */
		return (array) apply_filters( 'ariseo_modules', $modules );
	}

	/**
	 * Module groups, in display order.
	 *
	 * @return array<string,string>
	 */
	public static function groups() {
		return array(
			'appearance'   => __( 'Search appearance', 'ariseo' ),
			'editor'       => __( 'Editor', 'ariseo' ),
			'crawling'     => __( 'Crawling', 'ariseo' ),
			'redirects'    => __( 'Redirects', 'ariseo' ),
			'integrations' => __( 'Integrations', 'ariseo' ),
		);
	}

	/**
	 * Whether a module is on.
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	public static function enabled( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		if ( isset( $all[ $id ]['available'] ) && ! $all[ $id ]['available'] ) {
			return false;
		}
		return (bool) AriSEO_Options::get( $all[ $id ]['key'] );
	}
}
