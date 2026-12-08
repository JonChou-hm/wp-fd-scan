<?php
/**
 * Crawling: sitemap, robots.txt, AI crawlers, llms.txt, IndexNow.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Crawling: sitemap, robots.txt, AI crawlers, llms.txt, IndexNow.
 */
trait AriSEO_Admin_Crawling {

	/**
	 * Sitemaps & crawling tab.
	 */
	private static function tab_crawl() {
		self::card( __( 'XML sitemap', 'ariseo' ), __( 'Lists every indexable page with its last change, so search engines find new and updated content quickly. It replaces the basic WordPress sitemap.', 'ariseo' ) );
		self::toggle( 'sitemap_enabled', __( 'Create an XML sitemap', 'ariseo' ) );
		if ( AriSEO_Sitemap::enabled() ) {
			echo '<p class="ariseo-url"><a href="' . esc_url( AriSEO_Sitemap::url( 'index' ) ) . '" target="_blank" rel="noopener">' . esc_html( AriSEO_Sitemap::url( 'index' ) ) . '</a></p>';
		}
		self::toggle( 'sitemap_images', __( 'Include images', 'ariseo' ), __( 'Helps your images appear in Google Images.', 'ariseo' ) );
		self::text( 'sitemap_per_page', __( 'Links per sitemap', 'ariseo' ), __( '1000 suits most hosts. At most 2000, so each page builds quickly on shared hosting.', 'ariseo' ), array( 'type' => 'number', 'class' => 'small-text', 'min' => 10, 'max' => 2000 ) );
		self::text( 'sitemap_exclude_ids', __( 'Leave out these post IDs', 'ariseo' ), __( 'Comma separated. To hide a page from search entirely, set it to noindex in the editor instead.', 'ariseo' ) );
		self::sitemap_contents();
		self::end_card();

		self::card( __( 'robots.txt', 'ariseo' ), __( 'WordPress serves a virtual robots.txt. Rules you add here are added to it, followed by a link to your sitemap.', 'ariseo' ) );
		if ( AriSEO_Robots::physical_robots_exists() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'A robots.txt file in your site folder is used instead of the generated one, so the rules below are not used. Edit that file instead, or remove it to use these rules.', 'ariseo' ) . '</p></div>';
		}
		// A real robots.txt file is served instead, so rules typed here would do nothing: show them, but locked.
		self::textarea( 'robots_extra', __( 'Extra rules', 'ariseo' ), __( 'For example <code>Disallow: /checkout/</code>. Be careful: a wrong rule can hide your whole site.', 'ariseo' ), array( 'rows' => 5, 'code' => true, 'placeholder' => "User-agent: *\nDisallow: /private/", 'disabled' => AriSEO_Robots::physical_robots_exists() ) );
		$preview = '';
		if ( '0' !== (string) get_option( 'blog_public' ) ) {
			$preview = apply_filters( 'robots_txt', "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n", true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		}
		if ( $preview ) {
			echo '<details class="ariseo-details"><summary>' . esc_html__( 'Preview the current robots.txt', 'ariseo' ) . '</summary><pre class="ariseo-pre">' . esc_html( $preview ) . '</pre></details>';
		}
		self::end_card();

		self::card( __( 'Junk addresses and search spam', 'ariseo' ), __( 'Spammers link to made-up addresses on your site so search engines index copies of your pages or their own text. These two settings stop that.', 'ariseo' ) );
		self::toggle( 'query_protection', __( 'Hide made-up addresses from search engines', 'ariseo' ), __( 'Addresses like /?p=abc or /?year=x show your home page or blog at a new address. AriSEO marks them noindex and nofollow, with no canonical or schema. Real pages, posts and archives are never affected.', 'ariseo' ) );
		self::toggle( 'search_spam', __( 'Answer spam searches with “not found”', 'ariseo' ), __( 'Searches on your site that contain a web address or a domain such as example.xyz, or are longer than 100 characters, get a 404 page, so spam text never appears in a page title. Other searches work as before and stay hidden from search engines.', 'ariseo' ) );
		self::end_card();

		self::card( __( 'AI crawlers', 'ariseo' ), __( 'Choose which AI companies may use your pages. These are rules in robots.txt: the named companies say they follow them, but nothing forces a crawler to.', 'ariseo' ) );
		self::toggle( 'ai_training', __( 'Allow AI companies to train their models on my pages', 'ariseo' ), __( 'Covers OpenAI (GPTBot), Anthropic (ClaudeBot), Google Gemini (Google-Extended), Apple Intelligence (Applebot-Extended), Common Crawl and Meta. Turning it off does not affect Google or Bing search results.', 'ariseo' ) );
		self::toggle( 'ai_answers', __( 'Allow AI assistants to show and link to my pages in their answers', 'ariseo' ), __( 'Covers ChatGPT search, Claude and Perplexity. Turning it off can remove your pages from their answers and links. OpenAI and Perplexity say visits a user asks for may not follow robots.txt.', 'ariseo' ) );
		self::toggle( 'ai_signals', __( 'Add a Content-Signal line', 'ariseo' ), __( 'States the same choices in the Content Signals format (contentsignals.org) for crawlers that read it. A "no" there is also a reservation of rights under EU copyright law (Directive 2019/790, Article 4).', 'ariseo' ) );
		self::end_card();

		self::card( __( 'llms.txt', 'ariseo' ), __( 'A short Markdown map of your site for AI agents and assistants, following the llmstxt.org proposal. It lists your pages and latest posts with their descriptions. Google has said its search does not use llms.txt, so it does not affect rankings.', 'ariseo' ) );
		if ( AriSEO_Robots::physical_llms_exists() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'An llms.txt file in your site folder is served instead of this one. Remove that file to use AriSEO’s.', 'ariseo' ) . '</p></div>';
		}
		self::toggle( 'llms_enabled', __( 'Publish /llms.txt', 'ariseo' ) );
		if ( AriSEO_Options::get( 'llms_enabled' ) ) {
			echo '<p class="ariseo-url"><a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/llms.txt' ) ) . '</a></p>';
		}
		self::textarea( 'llms_intro', __( 'Summary', 'ariseo' ), __( 'One or two sentences about the site. Leave empty to use the tagline.', 'ariseo' ), array( 'rows' => 2 ) );
		self::end_card();

		self::card( __( 'IndexNow', 'ariseo' ), __( 'Tells Bing, Yandex, Naver, Seznam and other IndexNow engines the moment you publish or update a page. Google does not take part. Only page addresses are sent.', 'ariseo' ) );
		self::toggle( 'indexnow_enabled', __( 'Send new and updated pages to IndexNow', 'ariseo' ) );
		$key = AriSEO_IndexNow::key();
		if ( $key ) {
			echo '<input type="hidden" name="' . esc_attr( self::name( 'indexnow_key' ) ) . '" value="' . esc_attr( $key ) . '" />';
			echo '<p>' . esc_html__( 'Key file:', 'ariseo' ) . ' <a href="' . esc_url( home_url( '/' . $key . '.txt' ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( $key ) . '.txt</code></a></p>';
		}
		if ( AriSEO_Options::get( 'indexnow_enabled' ) && 'production' !== wp_get_environment_type() ) {
			echo '<p class="description">' . esc_html(
				/* translators: %s: environment type */
				sprintf( __( 'This site’s environment is “%s”, so nothing is sent. Pings start on your live site.', 'ariseo' ), wp_get_environment_type() )
			) . '</p>';
		}
		$log = get_option( AriSEO_IndexNow::LOG, array() );
		if ( is_array( $log ) && $log ) {
			echo '<table class="widefat striped ariseo-log"><thead><tr><th>' . esc_html__( 'When', 'ariseo' ) . '</th><th>' . esc_html__( 'Pages', 'ariseo' ) . '</th><th>' . esc_html__( 'Result', 'ariseo' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 8 ) as $entry ) {
				echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ) . '</td><td>' . esc_html( (string) $entry['count'] ) . ( ! empty( $entry['urls'][0] ) ? ' <span class="description">' . esc_html( $entry['urls'][0] ) . '</span>' : '' ) . '</td><td>' . esc_html( AriSEO_IndexNow::describe_entry( $entry ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( AriSEO_IndexNow::active() ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ariseo_indexnow_test' ), 'ariseo_indexnow_test' ) ) . '">' . esc_html__( 'Send the home page now', 'ariseo' ) . '</a></p>';
		}
		self::end_card();
	}

	/**
	 * Which content types are in the sitemap, each linked to the card where it is changed.
	 */
	private static function sitemap_contents() {
		$items = array();
		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			$in      = (bool) AriSEO_Options::get( 'pt_' . $name . '_sitemap' ) && ! AriSEO_Options::get( 'pt_' . $name . '_noindex' );
			$items[] = array( $obj->labels->name, $in, admin_url( 'admin.php?page=' . self::SLUG . '&tab=content#ariseo-pt-' . $name ) );
		}
		foreach ( AriSEO_Options::taxonomies() as $name => $obj ) {
			$in      = (bool) AriSEO_Options::get( 'tax_' . $name . '_sitemap' ) && ! AriSEO_Options::get( 'tax_' . $name . '_noindex' );
			$items[] = array( $obj->labels->name, $in, admin_url( 'admin.php?page=' . self::SLUG . '&tab=archives#ariseo-tax-' . $name ) );
		}
		echo '<h3>' . esc_html__( 'What the sitemap lists', 'ariseo' ) . '</h3><ul class="ariseo-included">';
		foreach ( $items as $item ) {
			echo '<li class="' . ( $item[1] ? 'is-in' : 'is-out' ) . '"><span class="ariseo-dot" aria-hidden="true"></span><a href="' . esc_url( $item[2] ) . '">' . esc_html( $item[0] ) . '</a> <span class="description">' . esc_html( $item[1] ? __( 'listed', 'ariseo' ) : __( 'left out', 'ariseo' ) ) . '</span></li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Content hidden from search results is always left out. Change a type on its own card.', 'ariseo' ) . '</p>';
	}

	/**
	 * Send the home page to IndexNow right away, to check the setup.
	 */
	public static function indexnow_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ariseo' ) );
		}
		check_admin_referer( 'ariseo_indexnow_test' );
		$msg = 'indexnow_off';
		if ( AriSEO_IndexNow::active() ) {
			// A manual test starts the retry count over.
			delete_option( AriSEO_IndexNow::TRIES );
			AriSEO_IndexNow::queue_url( home_url( '/' ) );
			AriSEO_IndexNow::send();
			$msg = 'indexnow_ok';
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=crawl&ariseo_msg=' . $msg ) );
		exit;
	}
}
