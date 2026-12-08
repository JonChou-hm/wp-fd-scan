<?php
/**
 * Settings: general (verification, roles, integrations, uninstall) and breadcrumbs.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings: general (verification, roles, integrations, uninstall) and breadcrumbs.
 */
trait AriSEO_Admin_Settings {

	/**
	 * Settings → General tab: verification, editor, integrations, uninstall.
	 */
	private static function tab_settings() {
		self::card( __( 'Site verification', 'ariseo' ), __( 'Paste the code, or the whole &lt;meta&gt; tag, from each search engine’s webmaster tools. Codes are added to the home page only.', 'ariseo' ) );
		self::text( 'verify_google', __( 'Google Search Console', 'ariseo' ), '<a href="https://search.google.com/search-console" target="_blank" rel="noopener">search.google.com/search-console</a>' );
		self::text( 'verify_bing', __( 'Bing Webmaster Tools', 'ariseo' ), '<a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">bing.com/webmasters</a>' );
		self::text( 'verify_yandex', __( 'Yandex Webmaster', 'ariseo' ) );
		self::text( 'verify_baidu', __( 'Baidu Webmaster Tools', 'ariseo' ) );
		self::text( 'verify_pinterest', __( 'Pinterest', 'ariseo' ) );
		self::end_card();

		self::card( __( 'Editor', 'ariseo' ) );
		self::toggle( 'analysis_enabled', __( 'Show content analysis in the editor', 'ariseo' ), __( 'Checks the focus keyphrase, length, links, images and readability while you write. Nothing is sent outside your site.', 'ariseo' ) );
		self::toggle( 'primary_term', __( 'Let editors choose a primary category', 'ariseo' ), sprintf( /* translators: %s: the %category% variable */ __( 'Used in breadcrumbs, the %1$s variable and permalinks that contain %1$s.', 'ariseo' ), '%category%' ) );
		self::end_card();

		self::roles_card();

		self::card( __( 'AI assistants', 'ariseo' ), __( 'Lets AI assistants and other tools connected to your site read and edit SEO titles, descriptions and settings through the WordPress Abilities API, for example to write the descriptions your pages are missing. They can only do what the signed-in user can do, and cannot change indexing, the sitemap or robots.txt.', 'ariseo' ) );
		if ( AriSEO_Abilities::supported() ) {
			self::toggle( 'abilities_enabled', __( 'Allow AI assistants to use AriSEO', 'ariseo' ) );
		} else {
			echo '<p class="description">' . esc_html__( 'Needs WordPress 6.9 or later.', 'ariseo' ) . '</p>';
		}
		self::end_card();

		self::card( __( 'Headless sites', 'ariseo' ), __( 'For sites whose pages are shown by a separate front end, such as Next.js, Astro or Faust. Adds the SEO head to the REST API (an ariseo_head field and /wp-json/ariseo/v1/head?url=) and to WPGraphQL (an ariseo field and ariseoHead). The data is the same any visitor sees on the page; focus keyphrase and score are shown only to people who can edit the post.', 'ariseo' ) );
		self::toggle( 'headless_enabled', __( 'Send the SEO head to headless front ends', 'ariseo' ) );
		self::end_card();

		self::card( __( 'Uninstall', 'ariseo' ) );
		self::toggle( 'delete_on_uninstall', __( 'Delete all AriSEO data when the plugin is deleted', 'ariseo' ), __( 'Off by default, so titles and descriptions survive a reinstall.', 'ariseo' ) );
		self::end_card();
	}

	/**
	 * "Who can use AriSEO": roles for the SEO fields and the bulk editor.
	 */
	private static function roles_card() {
		self::card( __( 'Who can use AriSEO', 'ariseo' ), __( 'Administrators can always do everything. Everyone else also needs the WordPress right to edit the post itself.', 'ariseo' ) );
		$roles = AriSEO_Roles::writer_roles();
		$rows  = array(
			'roles_seo'  => array( __( 'Edit SEO titles, descriptions and keyphrases', 'ariseo' ), __( 'The AriSEO box and sidebar in the editor, and the SEO fields in Quick Edit.', 'ariseo' ) ),
			'roles_bulk' => array( __( 'Use the bulk editor', 'ariseo' ), __( 'Edit titles and descriptions of many pages at once. They also need the right to edit other people’s posts.', 'ariseo' ) ),
		);
		foreach ( $rows as $key => $row ) {
			$allowed = AriSEO_Roles::allowed_roles( $key );
			echo '<fieldset class="ariseo-field ariseo-roles" aria-describedby="ariseo-' . esc_attr( $key ) . '-help"><legend>' . esc_html( $row[0] ) . '</legend>';
			// An empty value is posted when nothing but Administrator is ticked.
			echo '<input type="hidden" name="' . esc_attr( self::name( $key ) ) . '[]" value="" />';
			foreach ( $roles as $slug => $name ) {
				$id      = 'ariseo-' . $key . '-' . $slug;
				$admin   = 'administrator' === $slug;
				$checked = $admin || null === $allowed || in_array( $slug, $allowed, true );
				echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '[]" value="' . esc_attr( $slug ) . '"' . checked( $checked, true, false ) . disabled( $admin, true, false ) . ' /> ' . esc_html( $name ) . '</label>';
			}
			echo '<p class="description" id="ariseo-' . esc_attr( $key ) . '-help">' . esc_html( $row[1] ) . '</p></fieldset>';
		}
		self::end_card();
	}

	/**
	 * Breadcrumbs tab.
	 */
	private static function tab_breadcrumbs() {
		self::card( __( 'Breadcrumbs', 'ariseo' ), __( 'A trail such as Home › Services › Teeth whitening. It helps visitors find their way, and Google shows it instead of the URL in results.', 'ariseo' ) );
		self::toggle( 'bc_enabled', __( 'Add BreadcrumbList schema to every page', 'ariseo' ), __( 'Works even if you do not show breadcrumbs on the page.', 'ariseo' ) );
		echo '<div class="ariseo-cols">';
		self::text( 'bc_home', __( 'Home label', 'ariseo' ), '', array( 'placeholder' => __( 'Home', 'ariseo' ) ) );
		self::text( 'bc_sep', __( 'Separator', 'ariseo' ), '', array( 'class' => 'small-text' ) );
		self::text( 'bc_prefix', __( 'Text before the trail', 'ariseo' ), '', array( 'placeholder' => __( 'You are here:', 'ariseo' ) ) );
		echo '</div>';
		self::toggle( 'bc_show_home', __( 'Start with the home page', 'ariseo' ) );
		self::toggle( 'bc_show_blog', __( 'Show the blog page before posts and categories', 'ariseo' ) );
		self::toggle( 'bc_show_current', __( 'End with the current page', 'ariseo' ) );
		self::end_card();

		self::card( __( 'Show breadcrumbs on your site', 'ariseo' ) );
		echo '<ul class="ariseo-howto">';
		echo '<li><strong>' . esc_html__( 'Block themes and the block editor', 'ariseo' ) . '</strong><p>' . esc_html__( 'Add the “Breadcrumbs (AriSEO)” block to a template in Appearance → Editor, or to any page.', 'ariseo' ) . '</p></li>';
		echo '<li><strong>' . esc_html__( 'Shortcode', 'ariseo' ) . '</strong><p><code>[ariseo_breadcrumbs]</code> ' . esc_html__( 'Breadcrumb shortcodes left by Rank Math, Yoast SEO, All in One SEO and SEOPress keep working after you switch.', 'ariseo' ) . '</p></li>';
		echo '<li><strong>' . esc_html__( 'Theme file', 'ariseo' ) . '</strong><p><code>&lt;?php if ( function_exists( \'ariseo_breadcrumbs\' ) ) { ariseo_breadcrumbs(); } ?&gt;</code></p></li>';
		echo '</ul>';
		self::end_card();
	}
}
