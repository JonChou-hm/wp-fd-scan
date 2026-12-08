<?php
/**
 * The "recommended setup": a curated list of low-risk settings.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Support;

/**
 * Builds the list of settings the recommended setup proposes, applies a
 * selection of them and undoes that again. Pure logic on plain arrays (the
 * settings array and a few facts about the site), so it can be unit-tested
 * without WordPress.
 *
 * Only settings that cannot break a site's layout, functions or reachability
 * are on the list. Everything that can — combining, minifying or deferring
 * files, critical CSS, HSTS, Content-Security-Policy, rules written to
 * .htaccess, indexing pings, blocking crawlers, restricting the REST API,
 * switching comments off — is deliberately left to the site owner.
 */
final class RecommendedSetup {

	/**
	 * Option holding the previous values of the keys the last run changed.
	 */
	public const BACKUP_OPTION = 'seo_wp_setup_backup';

	/**
	 * Marker for "this key did not exist before" in a backup.
	 */
	private const ABSENT = '__seo_wp_absent__';

	/**
	 * The default each setting has while it was never saved — the value the
	 * plugin uses at runtime for an absent key. Keys not listed default to
	 * false.
	 *
	 * @var array<string,bool|string>
	 */
	private const RUNTIME_DEFAULTS = array(
		'disable_core_sitemap'       => true,
		'enable_llms_txt'            => true,
		'auto_redirect_slug_change'  => true,
		'auto_update_internal_links' => true,
		'attachment_handling'        => 'redirect',
	);

	/**
	 * Security header switches that fall back to the old single
	 * "enable_security_headers" switch while they were never saved.
	 *
	 * @var string[]
	 */
	private const LEGACY_SECURITY_KEYS = array(
		'sec_x_content_type_options',
		'sec_referrer_policy',
		'sec_x_frame_options',
		'sec_permissions_policy',
	);

	/**
	 * Every setting the recommended setup can change.
	 *
	 * Each item: key, recommended value, group, label, reason, and whether it
	 * is ticked in advance. "preselect" may depend on the site (see $site).
	 *
	 * @param array<string,mixed> $site Facts about the site: jetpack (bool, Jetpack active), single_author (bool, only one user has published posts).
	 * @return array<int,array{key:string,value:bool|string,group:string,label:string,reason:string,preselect:bool}>
	 */
	public static function catalogue( array $site ): array {
		$jetpack       = ! empty( $site['jetpack'] );
		$single_author = ! empty( $site['single_author'] );

		$seo      = __( 'Search engines', 'cyrus-seo-toolkit' );
		$cleanup  = __( 'WordPress cleanup', 'cyrus-seo-toolkit' );
		$security = __( 'Security headers', 'cyrus-seo-toolkit' );

		return array(
			self::item( 'disable_core_sitemap', true, $seo, __( 'Use this plugin\'s sitemaps instead of WordPress\' own /wp-sitemap.xml', 'cyrus-seo-toolkit' ), __( 'Avoids two sitemaps listing the same pages.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'enable_llms_txt', true, $seo, __( 'Publish /llms.txt', 'cyrus-seo-toolkit' ), __( 'A short overview of your pages for AI assistants; costs nothing when nobody requests it.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'auto_redirect_slug_change', true, $seo, __( 'Redirect the old address when a published page\'s address changes (301)', 'cyrus-seo-toolkit' ), __( 'Keeps links and rankings when you rename a page.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'auto_update_internal_links', true, $seo, __( 'Change internal links to the new address as well', 'cyrus-seo-toolkit' ), __( 'Saves a redirect for every internal link.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'attachment_handling', 'redirect', $seo, __( 'Redirect attachment pages to the post they belong to', 'cyrus-seo-toolkit' ), __( 'Attachment pages hold only an image and count as thin content.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'disable_author_archives', true, $seo, __( 'Switch off author archives', 'cyrus-seo-toolkit' ), $single_author ? __( 'Only one person publishes here, so the author archive repeats the blog.', 'cyrus-seo-toolkit' ) : __( 'Several people publish here; keep author archives if readers use them.', 'cyrus-seo-toolkit' ), $single_author ),
			self::item( 'disable_date_archives', true, $seo, __( 'Switch off date archives', 'cyrus-seo-toolkit' ), __( 'They repeat the blog by month and year; keep them if your theme links to them.', 'cyrus-seo-toolkit' ), false ),

			self::item( 'remove_wp_version', true, $cleanup, __( 'Remove the WordPress version from the page source', 'cyrus-seo-toolkit' ), __( 'Nothing on the site needs it.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_rsd_link', true, $cleanup, __( 'Remove the RSD link', 'cyrus-seo-toolkit' ), __( 'Only old desktop publishing tools used it.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_wlwmanifest_link', true, $cleanup, __( 'Remove the Windows Live Writer link', 'cyrus-seo-toolkit' ), __( 'The program no longer exists.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_shortlink', true, $cleanup, __( 'Remove the shortlink', 'cyrus-seo-toolkit' ), __( 'The ?p= address duplicates the real one.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_adjacent_posts_links', true, $cleanup, __( 'Remove rel="prev"/"next" links between posts', 'cyrus-seo-toolkit' ), __( 'Search engines no longer use them.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_x_pingback_header', true, $cleanup, __( 'Remove the X-Pingback header', 'cyrus-seo-toolkit' ), __( 'Mostly used by spam pingbacks.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'remove_recent_comments_style', true, $cleanup, __( 'Remove the inline style of the "Recent Comments" widget', 'cyrus-seo-toolkit' ), __( 'Themes style the widget themselves.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'disable_emojis', true, $cleanup, __( 'Switch off the emoji script', 'cyrus-seo-toolkit' ), __( 'Browsers show emoji themselves; saves a script on every page.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'disable_self_pingbacks', true, $cleanup, __( 'Switch off self-pingbacks', 'cyrus-seo-toolkit' ), __( 'Linking to your own post no longer creates a comment on it.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'strip_attachment_links', true, $cleanup, __( 'Don\'t link inserted images to their attachment page', 'cyrus-seo-toolkit' ), __( 'Fits the attachment redirect above.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'block_user_enumeration', true, $cleanup, __( 'Block username lookups (?author=1 and the public user list)', 'cyrus-seo-toolkit' ), __( 'Hides login names from bots.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'generic_login_errors', true, $cleanup, __( 'Show one neutral login error message', 'cyrus-seo-toolkit' ), __( 'The login no longer reveals whether a username exists.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'disable_xmlrpc', true, $cleanup, __( 'Switch off XML-RPC', 'cyrus-seo-toolkit' ), $jetpack ? __( 'Jetpack is active and needs XML-RPC — leave this off.', 'cyrus-seo-toolkit' ) : __( 'Only Jetpack and some old apps use it; a frequent target of login attacks.', 'cyrus-seo-toolkit' ), ! $jetpack ),

			self::item( 'sec_x_content_type_options', true, $security, __( 'Send X-Content-Type-Options: nosniff', 'cyrus-seo-toolkit' ), __( 'Safe on practically every site.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'sec_referrer_policy', true, $security, __( 'Send Referrer-Policy (strict-origin-when-cross-origin)', 'cyrus-seo-toolkit' ), __( 'The browsers\' own default, now stated explicitly.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'sec_x_frame_options', true, $security, __( 'Send X-Frame-Options: SAMEORIGIN', 'cyrus-seo-toolkit' ), __( 'Other sites can no longer frame your pages; your own previews keep working.', 'cyrus-seo-toolkit' ), true ),
			self::item( 'sec_permissions_policy', true, $security, __( 'Send Permissions-Policy (turns off geolocation, camera, microphone)', 'cyrus-seo-toolkit' ), __( 'Leave this off if the site uses one of them, e.g. a store locator.', 'cyrus-seo-toolkit' ), false ),
		);
	}

	/**
	 * Builds one catalogue item.
	 *
	 * @param string      $key       Settings key.
	 * @param bool|string $value     Recommended value.
	 * @param string      $group     Group heading.
	 * @param string      $label     What the setting does.
	 * @param string      $reason    Why it is recommended (or why not here).
	 * @param bool        $preselect Ticked in advance.
	 * @return array{key:string,value:bool|string,group:string,label:string,reason:string,preselect:bool}
	 */
	private static function item( string $key, $value, string $group, string $label, string $reason, bool $preselect ): array {
		return array(
			'key'       => $key,
			'value'     => $value,
			'group'     => $group,
			'label'     => $label,
			'reason'    => $reason,
			'preselect' => $preselect,
		);
	}

	/**
	 * The value a setting has in effect right now, including the runtime
	 * default of a key that was never saved.
	 *
	 * @param array<string,mixed> $settings Current settings.
	 * @param string              $key      Settings key.
	 * @return bool|string
	 */
	public static function effective( array $settings, string $key ) {
		$default = self::RUNTIME_DEFAULTS[ $key ] ?? false;

		if ( ! array_key_exists( $key, $settings ) ) {
			if ( in_array( $key, self::LEGACY_SECURITY_KEYS, true ) ) {
				return ! empty( $settings['enable_security_headers'] );
			}
			return $default;
		}

		return is_string( $default ) ? (string) $settings[ $key ] : ! empty( $settings[ $key ] );
	}

	/**
	 * Splits the catalogue into settings that would change and settings
	 * that already have the recommended value.
	 *
	 * @param array<string,mixed> $settings Current settings.
	 * @param array<string,mixed> $site     Facts about the site (see catalogue()).
	 * @return array{changes:array<int,array<string,mixed>>,done:array<int,array<string,mixed>>}
	 */
	public static function plan( array $settings, array $site ): array {
		$changes = array();
		$done    = array();

		foreach ( self::catalogue( $site ) as $item ) {
			if ( self::effective( $settings, $item['key'] ) === $item['value'] ) {
				$done[] = $item;
			} else {
				$changes[] = $item;
			}
		}

		return array(
			'changes' => $changes,
			'done'    => $done,
		);
	}

	/**
	 * Applies the chosen items. Only keys from the catalogue are accepted,
	 * and their values always come from the catalogue, never from the
	 * request.
	 *
	 * @param array<string,mixed> $settings Current settings.
	 * @param array<string,mixed> $site     Facts about the site (see catalogue()).
	 * @param string[]            $selected Keys the user ticked.
	 * @return array{settings:array<string,mixed>,backup:array<string,mixed>}
	 */
	public static function apply( array $settings, array $site, array $selected ): array {
		$backup = array();

		foreach ( self::plan( $settings, $site )['changes'] as $item ) {
			$key = $item['key'];
			if ( ! in_array( $key, $selected, true ) ) {
				continue;
			}

			$backup[ $key ]   = array_key_exists( $key, $settings ) ? $settings[ $key ] : self::ABSENT;
			$settings[ $key ] = $item['value'];
		}

		return array(
			'settings' => $settings,
			'backup'   => $backup,
		);
	}

	/**
	 * Puts the keys of a backup back to their previous values. Keys the
	 * backup doesn't name are left exactly as they are now.
	 *
	 * @param array<string,mixed> $settings Current settings.
	 * @param array<string,mixed> $backup   Previous values, as returned by apply().
	 * @return array<string,mixed>
	 */
	public static function undo( array $settings, array $backup ): array {
		foreach ( $backup as $key => $previous ) {
			if ( self::ABSENT === $previous ) {
				unset( $settings[ $key ] );
			} else {
				$settings[ $key ] = $previous;
			}
		}

		return $settings;
	}
}
