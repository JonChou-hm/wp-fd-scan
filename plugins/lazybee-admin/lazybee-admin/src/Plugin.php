<?php
/**
 * Plugin bootstrap.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin;

use Lazybee\Admin\Features\Frontend\RemoveGenerator;
use Lazybee\Admin\Features\Frontend\RemoveRsdLink;
use Lazybee\Admin\Features\Frontend\RemoveRestDiscoveryLinks;
use Lazybee\Admin\Features\Frontend\RemoveOembedDiscoveryLinks;
use Lazybee\Admin\Features\Frontend\DisableResourceHints;
use Lazybee\Admin\Features\Frontend\DisableWpEmbed;
use Lazybee\Admin\Features\Frontend\RemoveAdminBarCss;
use Lazybee\Admin\Features\Performance\DisableEmojis;
use Lazybee\Admin\Features\Performance\DisableDashiconsForGuests;
use Lazybee\Admin\Features\Performance\DisableJqueryMigrate;
use Lazybee\Admin\Features\Performance\DisableBlockLibraryCss;
use Lazybee\Admin\Features\Performance\DisableBlockThemeCss;
use Lazybee\Admin\Features\Performance\DisableGlobalStyles;
use Lazybee\Admin\Features\Performance\DisableClassicThemeStyles;
use Lazybee\Admin\Features\Performance\DisableDuotoneOutput;
use Lazybee\Admin\Features\Performance\EnableSeparateCoreBlockAssets;
use Lazybee\Admin\Features\Revisions\LimitRevisions;
use Lazybee\Admin\Features\Revisions\TrashRetention;
use Lazybee\Admin\Features\Performance\DisableWptexturize;
use Lazybee\Admin\Features\Content\DisableCapitalPDangit;
use Lazybee\Admin\Features\Administration\RemoveWelcomePanel;
use Lazybee\Admin\Features\Administration\RemoveHelpTabs;
use Lazybee\Admin\Features\Administration\DisableCommandPalette;
use Lazybee\Admin\Features\Seo\RemoveShortlink;
use Lazybee\Admin\Features\Seo\DisableXmlSitemap;
use Lazybee\Admin\Features\Seo\DisableSearch;
use Lazybee\Admin\Features\Comments\DisableCommentsCompletely;
use Lazybee\Admin\Features\Feeds\DisableContentFeeds;
use Lazybee\Admin\Features\Feeds\DisableCommentFeeds;
use Lazybee\Admin\Features\Security\BlockXmlrpcEndpoint;
use Lazybee\Admin\Features\Security\DisableXmlrpc;
use Lazybee\Admin\Features\Security\DisablePingbacks;
use Lazybee\Admin\Features\Security\DisableApplicationPasswords;
use Lazybee\Admin\Features\Login\StandardizeLoginErrors;
use Lazybee\Admin\Features\Login\AdminEmailCheckAdminsOnly;
use Lazybee\Admin\Features\Login\DisableLoginLanguageSwitch;
use Lazybee\Admin\Features\Updates\DisablePluginEditor;
use Lazybee\Admin\Features\Updates\DisableThemeEditor;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Loads the stored settings and registers the hooks of every enabled feature.
 *
 * Plain boolean switches are listed in FEATURE_MAP. Features that take a
 * value or a constructor argument are wired in load_conditional_features().
 * A module brings its own loader and is listed in modules.php. A disabled
 * feature is never instantiated and registers no hooks.
 *
 * @since 0.5.0
 */
final class Plugin {

	/**
	 * Feature classes of the plain boolean switches.
	 *
	 * Keys are 'group.key' as passed to Settings::is_enabled(), values are
	 * fully qualified class names with a constructor that takes no arguments.
	 * The key is the storage path of the setting; the namespace of the class
	 * is not stored and does not have to match the group.
	 *
	 * @since 0.5.0
	 * @var array<string,string>
	 */
	const FEATURE_MAP = array(
		'frontend.remove_generator'                  => RemoveGenerator::class,
		'frontend.remove_rsd_link'                   => RemoveRsdLink::class,
		'frontend.remove_rest_discovery_links'        => RemoveRestDiscoveryLinks::class,
		'frontend.remove_oembed_discovery_links'      => RemoveOembedDiscoveryLinks::class,
		'frontend.disable_resource_hints'             => DisableResourceHints::class,
		'frontend.remove_shortlink'                   => RemoveShortlink::class,
		'frontend.disable_search'                     => DisableSearch::class,

		'performance.disable_wp_embed'                => DisableWpEmbed::class,
		'performance.remove_admin_bar_css'            => RemoveAdminBarCss::class,

		'performance.disable_emojis'                  => DisableEmojis::class,
		'performance.disable_dashicons_for_guests'    => DisableDashiconsForGuests::class,
		'performance.disable_jquery_migrate'          => DisableJqueryMigrate::class,
		'performance.disable_block_library_css'       => DisableBlockLibraryCss::class,
		'performance.disable_block_theme_css'         => DisableBlockThemeCss::class,
		'performance.disable_global_styles'           => DisableGlobalStyles::class,
		'performance.disable_classic_theme_styles'    => DisableClassicThemeStyles::class,
		'performance.disable_duotone_output'          => DisableDuotoneOutput::class,
		'performance.enable_separate_core_block_assets' => EnableSeparateCoreBlockAssets::class,

		'content.disable_wptexturize'                 => DisableWptexturize::class,
		'content.disable_capital_p_dangit'            => DisableCapitalPDangit::class,

		'administration.remove_welcome_panel'         => RemoveWelcomePanel::class,
		'administration.remove_help_tabs'              => RemoveHelpTabs::class,
		'administration.disable_command_palette'      => DisableCommandPalette::class,

		'seo.disable_xml_sitemap'                     => DisableXmlSitemap::class,

		'comments.disable_comments_completely'        => DisableCommentsCompletely::class,

		// The feed switch drives two classes and is wired in load_conditional_features().

		'security.disable_xmlrpc'                     => DisableXmlrpc::class,
		'security.block_xmlrpc_endpoint'              => BlockXmlrpcEndpoint::class,
		'security.disable_pingbacks'                  => DisablePingbacks::class,
		'security.disable_application_passwords'      => DisableApplicationPasswords::class,
		'security.disable_plugin_editor'              => DisablePluginEditor::class,
		'security.disable_theme_editor'               => DisableThemeEditor::class,

		'login.disable_login_language_dropdown'       => DisableLoginLanguageSwitch::class,
		'login.admin_email_check_admins_only'         => AdminEmailCheckAdminsOnly::class,
	);

	/**
	 * Registers migrations, the settings page, the enabled features and the modules.
	 *
	 * @since 0.5.0
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'admin_init', array( 'Lazybee\\Admin\\Settings', 'migrate_legacy_keys' ) );
		add_action( 'admin_init', array( 'Lazybee\\Admin\\Settings', 'migrate_feeds_flags' ) );

		// Every hook of the settings page fires in wp-admin only.
		if ( is_admin() ) {
			Admin\SettingsPage::init();
		}

		self::load_features();
		self::load_conditional_features();

		Modules::call( 'load' );

		// Without the maintenance module, settings that still have maintenance
		// mode switched on are reported.
		if ( is_admin() && ! Modules::has( 'maintenance' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'render_basic_maintenance_notice' ) );
			add_action( 'admin_post_' . self::BASIC_MAINTENANCE_ACTION, array( __CLASS__, 'reset_basic_maintenance' ) );
		}
	}

	/**
	 * Name of the admin-post action and nonce that reset a stored maintenance mode.
	 *
	 * @since 0.42.0
	 * @var string
	 */
	const BASIC_MAINTENANCE_ACTION = 'lazybee_admin_basic_maintenance_reset';

	/**
	 * Tells whether the stored settings still have maintenance mode switched on.
	 *
	 * Without the maintenance module the plugin keeps the stored value but does
	 * not use it, so the site is open while the setting says closed.
	 *
	 * @since 0.42.0
	 *
	 * @return bool True if the stored maintenance switch is on.
	 */
	private static function basic_has_stale_maintenance() {
		return ! Modules::has( 'maintenance' ) && Settings::is_enabled( 'maintenance', 'enabled' );
	}

	/**
	 * Prints the notice about a stored maintenance mode, with a link to switch it off.
	 *
	 * @since 0.42.0
	 */
	public static function render_basic_maintenance_notice() {

		if ( ! current_user_can( LAZYBEE_ADMIN_CAPABILITY ) || ! self::basic_has_stale_maintenance() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Maintenance mode is still switched on in the settings, but it is not part of Lazybee Admin.', 'lazybee-admin' ),
			esc_html__( 'The site is open to visitors, and the maintenance page is not shown.', 'lazybee-admin' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::BASIC_MAINTENANCE_ACTION ), self::BASIC_MAINTENANCE_ACTION ) ),
			esc_html__( 'Switch it off in the settings', 'lazybee-admin' )
		);
	}

	/**
	 * Switches the stored maintenance mode off.
	 *
	 * Handles the admin-post request behind the notice, then redirects back.
	 *
	 * @since 0.42.0
	 */
	public static function reset_basic_maintenance() {

		if ( ! current_user_can( LAZYBEE_ADMIN_CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'lazybee-admin' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::BASIC_MAINTENANCE_ACTION );

		if ( self::basic_has_stale_maintenance() ) {

			$all = Settings::get_all();
			$all['maintenance']['enabled'] = false;

			// The sanitizer of the settings form would keep the stored value, so it is bypassed.
			remove_all_filters( 'sanitize_option_' . LAZYBEE_ADMIN_OPTION );
			update_option( LAZYBEE_ADMIN_OPTION, $all );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Loads the plugin's translations.
	 *
	 * @since 0.5.0
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'lazybee-admin', false, dirname( plugin_basename( LAZYBEE_ADMIN_FILE ) ) . '/languages' );
	}

	/**
	 * Instantiates and registers every enabled feature of the boolean switch map.
	 *
	 * @since 0.5.0
	 */
	private static function load_features() {
		// Maps 'new_group.key' to 'old_group.key' for the fallback below.
		$moved_from = array_flip( Settings::MOVED_KEYS );

		$map = self::FEATURE_MAP + Modules::switches();

		foreach ( $map as $flag => $class ) {
			list( $group, $key ) = explode( '.', $flag, 2 );

			$enabled = Settings::is_enabled( $group, $key );

			// A moved setting stays at its old path until Settings::migrate_legacy_keys()
			// has run on admin_init. Reading both paths keeps the feature working on
			// front-end requests without writing outside the admin.
			if ( ! $enabled && isset( $moved_from[ $flag ] ) ) {
				list( $old_group, $old_key ) = explode( '.', $moved_from[ $flag ], 2 );
				$enabled = Settings::is_enabled( $old_group, $old_key );
			}

			if ( ! $enabled ) {
				continue;
			}

			if ( ! class_exists( $class ) ) {
				continue;
			}

			$feature = new $class();

			if ( $feature instanceof Features\FeatureInterface ) {
				$feature->register();
			}
		}
	}

	/**
	 * Registers the features that depend on a stored value or need a constructor argument.
	 *
	 * A feature is instantiated only when its stored value differs from the
	 * default, so a feature left at its default registers no hooks.
	 *
	 * @since 0.5.0
	 */
	private static function load_conditional_features() {

		/*
		 * One switch drives both feed classes. The former pair of content and
		 * comment feed switches is read as a fallback until
		 * Settings::migrate_feeds_flags() has run; only both together mean
		 * "all feeds off".
		 */
		$all_feeds_off = Settings::is_enabled( 'feeds', 'disable_feeds' )
			|| ( Settings::is_enabled( 'feeds', 'disable_content_feeds' ) && Settings::is_enabled( 'feeds', 'disable_comment_feeds' ) );

		$comment_feeds_off = false;

		if ( $all_feeds_off ) {
			( new DisableContentFeeds() )->register();
			( new DisableCommentFeeds() )->register();
			$comment_feeds_off = true;
		}

		/*
		 * Disabling comments completely also disables the comment feeds, which
		 * would otherwise keep serving existing comments. The stored feed switch
		 * is not changed, so it applies again once comments are switched back on.
		 */
		if ( ! $comment_feeds_off && Settings::is_enabled( 'comments', 'disable_comments_completely' ) ) {
			( new DisableCommentFeeds() )->register();
		}

		$revision_limits = (array) Settings::get( 'revisions', 'limits', array() );

		// Only post types with a limit set reach the feature.
		$revision_limits = array_filter( $revision_limits, static function ( $limit ) {
			return '' !== $limit && null !== $limit && is_numeric( $limit );
		} );

		if ( $revision_limits ) {
			( new LimitRevisions( array_map( 'intval', $revision_limits ) ) )->register();
		}

		// Trash retention is registered only where a retention was chosen.
		$trash_days = (string) Settings::get( 'revisions', 'trash_days', '' );

		// A stored legacy "trash disabled" value is treated as the shortest retention of one day.
		if ( '' === $trash_days && (bool) Settings::get( 'revisions', 'trash_disabled', false ) ) {
			$trash_days = '1';
		}

		if ( '' !== $trash_days ) {
			( new TrashRetention( $trash_days ) )->register();
		}

		// The setting moved from the 'security' to the 'login' group. Both paths are
		// read until Settings::migrate_legacy_keys() has moved the stored value.
		$standardize_login_errors = Settings::is_enabled( 'login', 'standardize_login_errors' )
			|| Settings::is_enabled( 'security', 'standardize_login_errors' );
		if ( $standardize_login_errors ) {
			( new StandardizeLoginErrors() )->register();
		}
	}
}
