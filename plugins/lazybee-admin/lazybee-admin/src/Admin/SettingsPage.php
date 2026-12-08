<?php
/**
 * Settings page of the plugin.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Admin;

use Lazybee\Admin\Settings;
use Lazybee\Admin\Edition;
use Lazybee\Admin\Modules;
use Lazybee\Core\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Registers, sanitizes and renders the plugin's settings page.
 *
 * Holds the sections of the plugin itself. A module extends the page with
 * its own sections, defaults, sanitizing and cards through its panel.
 *
 * @since 0.5.0
 */
final class SettingsPage {

	/**
	 * Menu slug of the settings page.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	const PAGE_SLUG = 'lazybee-admin';

	/**
	 * Settings API option group of the page.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	const GROUP = 'lazybee_admin_group';

	/**
	 * Returns every switch definition, keyed by the option group it is stored in.
	 *
	 * Covers the boolean switches only. Mode and list values are not included,
	 * because a template cannot choose a value for them. The definitions come
	 * from methods rather than constants because their labels are translated.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,array>> Switch definitions as group => key => definition.
	 */
	public static function switch_definitions() {

		return array(
			'frontend'       => self::frontend_switches(),
			'performance'    => self::performance_switches(),
			'content'        => self::content_switches(),
			'administration' => self::administration_switches(),
			'seo'            => self::seo_switches(),
			'comments'       => self::comments_switches(),
			'feeds'          => self::feeds_switches(),
			'security'       => self::security_switches(),
			'login'          => self::login_switches(),
		);
	}

	/**
	 * Returns the switches of the Frontend section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function frontend_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'remove_generator'              => array( 'label' => __( 'Remove WordPress generator', 'lazybee-admin' ), 'description' => __( 'Removes the generator meta tag and the matching output in feeds.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:code-bracket' ),
			'remove_rsd_link'               => array( 'label' => __( 'Remove RSD link', 'lazybee-admin' ), 'description' => __( 'Removes the Really Simple Discovery link tag.', 'lazybee-admin' ), 'icon' => 'link' ),
			'remove_rest_discovery_links'   => array( 'label' => __( 'Remove REST discovery links', 'lazybee-admin' ), 'description' => __( 'Removes the REST discovery links and header. The REST API itself stays active.', 'lazybee-admin' ), 'icon' => 'code' ),
			'remove_oembed_discovery_links' => array( 'label' => __( 'Remove oEmbed discovery links', 'lazybee-admin' ), 'description' => __( 'Removes oEmbed discovery link tags from the document head.', 'lazybee-admin' ), 'icon' => 'link' ),
			'disable_resource_hints'        => array( 'label' => __( 'Disable resource hints completely', 'lazybee-admin' ), 'description' => __( 'Removes the dns-prefetch and preconnect tags WordPress derives from enqueued assets, and the preload tags it prints alongside them. On a stock install there are none of either.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			'remove_shortlink'              => array( 'label' => __( 'Remove shortlink output', 'lazybee-admin' ), 'description' => __( 'Removes the rel="shortlink" link tag and the matching response header.', 'lazybee-admin' ), 'icon' => 'link' ),
			'disable_search'                => array( 'label' => __( 'Disable WordPress search', 'lazybee-admin' ), 'description' => __( 'Disables the public search on the front end. Visitors can no longer search the site, and existing search URLs return nothing. Admin search is unaffected.', 'lazybee-admin' ), 'icon' => 'search', 'risk' => 'high', 'manual' => true ),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Performance section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function performance_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'disable_wp_embed'                  => array( 'label' => __( 'Disable wp-embed', 'lazybee-admin' ), 'description' => __( 'Prevents the WordPress embed script from loading on the frontend.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:code-bracket-square' ),
			'remove_admin_bar_css'              => array( 'label' => __( 'Remove admin bar CSS', 'lazybee-admin' ), 'description' => __( 'Removes the inline CSS that pushes page content down for the admin bar. For themes that handle its height themselves.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:arrows-up-down' ),
			'disable_emojis'                    => array( 'label' => __( 'Disable emojis', 'lazybee-admin' ), 'description' => __( 'Removes emoji detection scripts, styles, filters and the related TinyMCE plugin.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:face-smile' ),
			'disable_dashicons_for_guests'      => array( 'label' => __( 'Disable Dashicons for guests', 'lazybee-admin' ), 'description' => __( 'Prevents Dashicons from loading on the public site for logged-out visitors.', 'lazybee-admin' ), 'icon' => 'eye-off' ),
			'disable_jquery_migrate'            => array( 'label' => __( 'Disable jQuery Migrate', 'lazybee-admin' ), 'description' => __( 'Removes jQuery Migrate from the front end. Breaks code that relies on pre-3.0 jQuery APIs.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			'disable_block_library_css'         => array( 'label' => __( 'Disable block library CSS', 'lazybee-admin' ), 'description' => __( 'Prevents the Core block library stylesheet from loading. May affect block styling on themes that rely on it.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high', 'disabled_by' => 'enable_separate_core_block_assets' ),
			'disable_block_theme_css'           => array( 'label' => __( 'Disable block theme CSS', 'lazybee-admin' ), 'description' => __( 'Prevents wp-block-library-theme (Core block-theme presentational defaults) from loading.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			'disable_global_styles'             => array( 'label' => __( 'Disable global styles', 'lazybee-admin' ), 'description' => __( 'Removes the Core global styles inline output. Block themes rely on this for their own presets.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			'disable_classic_theme_styles'      => array( 'label' => __( 'Disable classic theme styles', 'lazybee-admin' ), 'description' => __( 'Prevents classic-theme-styles (Core block-compatibility baseline styles) from loading.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			'disable_duotone_output'            => array( 'label' => __( 'Disable duotone output', 'lazybee-admin' ), 'description' => __( 'Removes per-block duotone SVG filter/style output.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:swatch' ),
			'enable_separate_core_block_assets' => array( 'label' => __( 'Enable separate Core block assets', 'lazybee-admin' ), 'description' => __( 'Loads each block\'s own CSS/JS separately instead of one combined Core stylesheet/script. While on, "Disable block library CSS" has no effect.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:squares-2x2' ),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Content section.
	 *
	 * Both concern what WordPress rewrites in the text between the editor and
	 * the page. Converting emoticons is not offered because WordPress has its
	 * own setting for it under Settings > Writing.
	 *
	 * @since 0.8.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function content_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'disable_wptexturize'      => array( 'label' => __( 'Disable wptexturize', 'lazybee-admin' ), 'description' => __( 'Stops the automatic conversion of quotes, dashes and ellipses in content and titles.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
			// The high risk level keeps this switch out of the Careful template,
			// which only holds switches that do not change how pages render.
			'disable_capital_p_dangit' => array( 'label' => __( 'Do not correct "Wordpress"', 'lazybee-admin' ), 'description' => __( 'WordPress silently rewrites "Wordpress" to "WordPress" in content, titles, comments and widgets - including inside code samples and quotations. This leaves the text as written.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Administration section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function administration_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'remove_welcome_panel' => array( 'label' => __( 'Remove welcome panel', 'lazybee-admin' ), 'description' => __( 'Removes the WordPress dashboard welcome panel.', 'lazybee-admin' ), 'icon' => 'home' ),
			'remove_help_tabs'     => array( 'label' => __( 'Remove help tabs', 'lazybee-admin' ), 'description' => __( 'Removes the contextual Help dropdown on every admin screen.', 'lazybee-admin' ), 'icon' => 'help' ),
			// The high risk level places this switch in the Strict template: it
			// removes a working feature rather than clutter.
			'disable_command_palette' => array( 'label' => __( 'Disable the Command Palette', 'lazybee-admin' ), 'description' => __( 'The Cmd/Ctrl+K search loads the whole block editor bundle on every admin screen - measured here, it is half of all JavaScript on a plain settings page. Turning it off saves that everywhere except the post and site editors, where those files load anyway. Cmd+K stops working.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high' ),
		);

		// Core loads the palette on every admin screen from WordPress 6.9.
		if ( ! function_exists( 'wp_enqueue_command_palette_assets' ) ) {
			$cache['disable_command_palette']['description'] .= ' ' . __( 'Takes effect from WordPress 6.9.', 'lazybee-admin' );
		}

		return $cache;
	}

	/**
	 * Returns the switches of the Indexing section.
	 *
	 * A module may add its own switches to the list.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	public static function seo_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$sitemap_note = __( 'Disables the Core XML sitemap completely.', 'lazybee-admin' );

		$cache = array(
			// The card shows the section icon; the risk level is carried by `risk`.
			'disable_xml_sitemap'         => array( 'label' => __( 'Disable WordPress XML sitemap', 'lazybee-admin' ), 'description' => $sitemap_note, 'icon' => 'heroicons:outline:map', 'risk' => 'high' ),
		);

		// A module may add switches to this section, which it renders itself,
		// and reword a switch whose effect it extends.
		foreach ( Modules::panels() as $panel ) {
			$cache = array_replace_recursive( $cache, $panel->switches( 'seo' ) );
		}

		return $cache;
	}

	/**
	 * Returns the switches of the Comments section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function comments_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'disable_comments_completely' => array(
				'label'       => __( 'Disable comments completely', 'lazybee-admin' ),
				'description' => __( 'Closes existing and future comments on every post type, hides the comment admin UI and switches off the comment feed. Existing comments stay in the database but are no longer shown.', 'lazybee-admin' ),
				'icon'        => 'heroicons:outline:chat-bubble-left-right',
				'risk'        => 'high',
				'manual'      => true,
			),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Feeds section.
	 *
	 * The switch removes the feeds together with their link tags in the document
	 * head. It is marked `manual`, which keeps it out of every template.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function feeds_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'disable_feeds' => array(
				'label'       => __( 'Disable all feeds', 'lazybee-admin' ),
				'description' => __( 'Every feed - site, archives, comments - answers HTTP 410 and its link tags leave the document head. Subscribers, newsletter services and aggregators stop receiving anything.', 'lazybee-admin' ),
				// The card shows the section icon; the risk level is carried by `risk`.
				'icon'        => 'heroicons:outline:rss',
				'risk'        => 'high',
				'manual'      => true,
			),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Security section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function security_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'disable_xmlrpc'                => array( 'label' => __( 'Disable XML-RPC logins', 'lazybee-admin' ), 'description' => __( 'Switches off the XML-RPC methods that need a login. The endpoint still answers; "Block xmlrpc.php" closes it.', 'lazybee-admin' ), 'icon' => 'lock', 'disabled_by' => 'block_xmlrpc_endpoint' ),
			'block_xmlrpc_endpoint'         => array( 'label' => __( 'Block xmlrpc.php', 'lazybee-admin' ), 'description' => __( 'Answers xmlrpc.php with 403, which covers "Disable XML-RPC logins" too.', 'lazybee-admin' ), 'warning' => __( 'The WordPress app, Jetpack and anything else that publishes over XML-RPC stop working.', 'lazybee-admin' ), 'icon' => 'warning', 'risk' => 'high', 'manual' => true ),
			'disable_pingbacks'             => array( 'label' => __( 'Disable pingbacks', 'lazybee-admin' ), 'description' => __( 'Disables incoming and outgoing pingbacks, independently of XML-RPC.', 'lazybee-admin' ), 'icon' => 'lock' ),
			'disable_application_passwords' => array( 'label' => __( 'Disable application passwords', 'lazybee-admin' ), 'description' => __( 'Disables WordPress application passwords.', 'lazybee-admin' ), 'icon' => 'lock' ),
			'disable_plugin_editor' => array( 'label' => __( 'Disable plugin file editor', 'lazybee-admin' ), 'description' => __( 'Disables the plugin editor, independently of the theme editor.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:code-bracket-square' ),
			'disable_theme_editor'  => array( 'label' => __( 'Disable theme file editor', 'lazybee-admin' ), 'description' => __( 'Disables the theme editor, independently of the plugin editor.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:code-bracket-square' ),
		);

		return $cache;
	}

	/**
	 * Returns the switches of the Login section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Switch definitions keyed by option key.
	 */
	private static function login_switches() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = array(
			'standardize_login_errors'        => array( 'label' => __( 'Standardize login errors', 'lazybee-admin' ), 'description' => __( 'Avoids disclosing whether a given username/email exists on a failed login.', 'lazybee-admin' ), 'icon' => 'lock' ),
			'disable_login_language_dropdown' => array( 'label' => __( 'Remove login language switch', 'lazybee-admin' ), 'description' => __( 'Removes the language dropdown from the WordPress login screen.', 'lazybee-admin' ), 'icon' => 'heroicons:outline:language' ),
			'admin_email_check_admins_only'   => array( 'label' => __( 'Admin email check for administrators only', 'lazybee-admin' ), /* translators: %s: the manage_options capability */ 'description' => sprintf( __( 'Every six months WordPress asks every user with the %s capability whether the admin email address is still correct. When on, only administrators are asked.', 'lazybee-admin' ), '<code>manage_options</code>' ), 'icon' => 'heroicons:outline:envelope' ),
		);

		return $cache;
	}

	/**
	 * Returns the sections of the settings page.
	 *
	 * A section key is also the top-level group key of the stored option.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array{label:string,icon:string,intro:string}> Sections keyed by section key.
	 */
	private static function tabs() {
		$tabs = array(
			'presets'        => array(
				'label' => __( 'Templates', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:squares-plus',
				'intro' => __( 'A starting point for a new site, so thirty-five switches do not have to be answered one at a time.', 'lazybee-admin' ),
			),
			'frontend'       => array(
				'label' => __( 'Frontend', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:sparkles',
				'intro' => __( 'What WordPress writes into the page head, and what it loads alongside it.', 'lazybee-admin' ),
			),
			'performance'    => array(
				'label' => __( 'Performance', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:bolt',
				'intro' => __( 'Front-end assets WordPress ships by default and many sites never use.', 'lazybee-admin' ),
			),
			'content'        => array(
				'label' => __( 'Content', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:pencil',
				'intro' => __( 'What WordPress changes about the text between the editor and the page.', 'lazybee-admin' ),
			),
			'administration' => array(
				'label' => __( 'Administration', 'lazybee-admin' ),
				'icon'  => 'settings',
				'intro' => __( 'Clearing out parts of the admin screens nobody on this site uses.', 'lazybee-admin' ),
			),
			/*
			 * The key stays `revisions` although the section also holds the trash:
			 * it is part of the URL hash and of the section remembered in
			 * localStorage.
			 */
			'revisions'      => array(
				'label' => __( 'Revisions & Trash', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:clock',
				'intro' => __( 'How long WordPress keeps what was replaced or deleted.', 'lazybee-admin' ),
			),
			'comments'       => array(
				'label' => __( 'Comments', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:chat-bubble-left-right',
				'intro' => __( 'The comment system, site-wide.', 'lazybee-admin' ),
			),
			'feeds'          => array(
				'label' => __( 'Feeds', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:rss',
				'intro' => __( 'Whether this site offers RSS feeds at all.', 'lazybee-admin' ),
			),
			'security'       => array(
				'label' => __( 'Security', 'lazybee-admin' ),
				'icon'  => 'lock',
				'intro' => __( 'Attack surface WordPress exposes by default.', 'lazybee-admin' ),
			),
			'login'          => array(
				'label' => __( 'Login', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:key',
				'intro' => __( 'Behaviour and appearance of the login screen.', 'lazybee-admin' ),
			),
			'seo'            => array(
				'label' => __( 'Indexing', 'lazybee-admin' ),
				'icon'  => 'heroicons:outline:map',
				'intro' => __( 'The XML sitemap and what belongs in it.', 'lazybee-admin' ),
			),
		);

		foreach ( self::module_sections() as $key => $section ) {
			$tabs[ $key ] = $section['definition'];
		}

		return $tabs;
	}

	/**
	 * Registers the menu entry, the settings and the page's hooks.
	 *
	 * @since 0.5.0
	 */
	public static function init() {
		Menu::add_page(
			// The brand name is not translated: this runs on plugins_loaded, before
			// translations may be loaded.
			Edition::name(),
			Edition::name(),
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			5, // Fixed priority: this page is the first of the plugin pages.
			LAZYBEE_ADMIN_CAPABILITY
		);
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );

		// WordPress' options.php requires manage_options unless this filter names another
		// capability. Without it a role holding only this plugin's capability
		// could open the page but not save it.
		add_filter( 'option_page_capability_' . self::GROUP, static function () {
			return LAZYBEE_ADMIN_CAPABILITY;
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		foreach ( Modules::panels() as $panel ) {
			$panel->boot();
		}

		add_filter( 'plugin_action_links_' . plugin_basename( LAZYBEE_ADMIN_FILE ), array( __CLASS__, 'add_action_link' ) );
	}

	/**
	 * Adds a "Settings" link to the plugin's row on the Plugins screen.
	 *
	 * @since 0.5.0
	 *
	 * @param string[] $links Action links of the plugin row.
	 * @return string[] Action links with the settings link first.
	 */
	public static function add_action_link( $links ) {

		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Settings', 'lazybee-admin' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Registers the plugin's option with the Settings API.
	 *
	 * @since 0.5.0
	 */
	public static function register_settings() {

		register_setting( self::GROUP, LAZYBEE_ADMIN_OPTION, array(
			'type'              => 'array',
			'sanitize_callback' => array( __CLASS__, 'sanitize' ),
		) );

		// The defaults are built on demand, because building them reads every
		// switch definition and most admin requests never ask for them.
		add_filter( 'default_option_' . LAZYBEE_ADMIN_OPTION, array( __CLASS__, 'filter_default_option' ), 10, 3 );
	}

	/**
	 * Supplies the defaults where the option is read without a default of its own.
	 *
	 * @since 1.1.3
	 *
	 * @param mixed  $default        Default the caller passed, or false.
	 * @param string $option         Option name.
	 * @param bool   $passed_default Whether the caller passed a default.
	 * @return mixed The caller's default, or the plugin's defaults.
	 */
	public static function filter_default_option( $default, $option, $passed_default ) {
		return $passed_default ? $default : self::default_options();
	}

	/**
	 * Returns the default value of every stored setting.
	 *
	 * Holds one group per section; sections that store nothing keep an empty
	 * group.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array<string,mixed>> Defaults as group => key => value.
	 */
	public static function default_options() {

		$groups = array_fill_keys(
			array_diff( array_keys( self::tabs() ), array( 'diagnostics', 'import-export' ) ),
			array()
		);

		foreach ( array_keys( self::frontend_switches() ) as $key ) {
			$groups['frontend'][ $key ] = false;
		}
		foreach ( array_keys( self::performance_switches() ) as $key ) {
			$groups['performance'][ $key ] = false;
		}
		foreach ( array_keys( self::content_switches() ) as $key ) {
			$groups['content'][ $key ] = false;
		}

		$groups['revisions']['limits'] = array();

		/*
		 * Trash retention is stored as a choice, not as a day count: an empty
		 * string keeps the WordPress default. `trash_disabled` is a legacy key
		 * that is always stored as false.
		 */
		$groups['revisions']['trash_days']     = '';
		$groups['revisions']['trash_disabled'] = false;

		foreach ( array_keys( self::administration_switches() ) as $key ) {
			$groups['administration'][ $key ] = false;
		}

		foreach ( array_keys( self::seo_switches() ) as $key ) {
			$groups['seo'][ $key ] = false;
		}
		foreach ( array_keys( self::comments_switches() ) as $key ) {
			$groups['comments'][ $key ] = false;
		}

		foreach ( array_keys( self::feeds_switches() ) as $key ) {
			$groups['feeds'][ $key ] = false;
		}

		foreach ( array_keys( self::security_switches() ) as $key ) {
			$groups['security'][ $key ] = false;
		}

		foreach ( array_keys( self::login_switches() ) as $key ) {
			$groups['login'][ $key ] = false;
		}

		foreach ( Modules::panels() as $panel ) {
			$groups = $panel->defaults( $groups );
		}

		return $groups;
	}

	/**
	 * Enqueues the page's stylesheet and script on its own screen.
	 *
	 * @since 0.5.0
	 *
	 * @param string $hook_suffix Hook suffix of the current admin screen.
	 */
	public static function enqueue_assets( $hook_suffix ) {

		if ( $hook_suffix !== \Lazybee\Core\Admin\Screens::plugin_hook( self::PAGE_SLUG ) ) {
			return;
		}

		// Simplebar handles the horizontal overflow of the navigation on narrow
		// viewports. It is enqueued through the core's handles, which every
		// Lazybee plugin shares.
		\Lazybee\Core\Admin\Screens::enqueue_simplebar();

		foreach ( Modules::panels() as $panel ) {
			$panel->enqueue();
		}

		wp_enqueue_style( 'lazybee-admin-settings', LAZYBEE_ADMIN_URL . 'assets/admin/settings.css', array( \Lazybee\Core\Admin\Screens::HANDLE_DS ), LAZYBEE_ADMIN_VERSION );
		wp_enqueue_script( 'lazybee-admin-settings', LAZYBEE_ADMIN_URL . 'assets/admin/settings.js', array( 'jquery' ), LAZYBEE_ADMIN_VERSION, true );

		// The script writes the template summary, so the translated wording is
		// passed along with it.
		wp_localize_script(
			'lazybee-admin-settings',
			'lazybeeAdminPresets',
			array(
				/* translators: 1: number of switches changed, 2: number of switches in the template */
				'applied'   => __( 'Template applied: %1$s of %2$s switches changed. Nothing is saved yet - check the sections and save.', 'lazybee-admin' ),
				'unchanged' => __( 'Template applied - your settings already matched it. Nothing changed.', 'lazybee-admin' ),
			)
		);

	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * Always returns the complete option. Values of sections this plugin does
	 * not render are taken from the stored option.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $input Submitted option value.
	 * @return array<string,array<string,mixed>> Sanitized option.
	 */
	public static function sanitize( $input ) {

		$clean = self::default_options();
		$input = is_array( $input ) ? $input : array();

		// During sanitizing, get_option() still returns the row as stored before the save.
		$stored = get_option( LAZYBEE_ADMIN_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		foreach ( array_keys( self::frontend_switches() ) as $key ) {
			$clean['frontend'][ $key ] = empty( $input['frontend'][ $key ] ) ? false : true;
		}

		foreach ( self::performance_switches() as $key => $meta ) {
			$clean['performance'][ $key ] = empty( $input['performance'][ $key ] ) ? false : true;
		}
		// A switch rendered disabled by another is not submitted; its stored value
		// is kept while the submitted master still disables it.
		foreach ( self::performance_switches() as $key => $meta ) {
			if ( ! empty( $meta['disabled_by'] ) && ! empty( $input['performance'][ $meta['disabled_by'] ] ) ) {
				$clean['performance'][ $key ] = ! empty( $stored['performance'][ $key ] );
			}
		}
		foreach ( array_keys( self::content_switches() ) as $key ) {
			$clean['content'][ $key ] = empty( $input['content'][ $key ] ) ? false : true;
		}

		/*
		 * Revision limits are kept only for post types that still exist and
		 * still support revisions. A stored limit for any other post type is
		 * dropped.
		 */
		$revisions = array();
		$allowed   = array_keys( self::revision_post_types() );
		foreach ( (array) ( $input['revisions']['limits'] ?? array() ) as $type => $limit ) {
			$type = sanitize_key( $type );
			if ( ! in_array( $type, $allowed, true ) || '' === $limit || ! is_numeric( $limit ) ) {
				continue;
			}
			$revisions[ $type ] = max( 0, (int) $limit );
		}
		$clean['revisions']['limits'] = $revisions;

		// Only the choices the select offers are accepted.
		$days = isset( $input['revisions']['trash_days'] ) ? (string) $input['revisions']['trash_days'] : '';
		$clean['revisions']['trash_days'] = in_array( $days, self::trash_day_choices(), true ) ? $days : '';

		/*
		 * The `trash_disabled` key stays in the option so that an export from
		 * an older version imports cleanly, but it is always stored as off. A
		 * row that had it on gets the shortest retention, one day, unless a
		 * retention was chosen.
		 */
		if ( ! empty( $input['revisions']['trash_disabled'] ) && '' === $clean['revisions']['trash_days'] ) {
			$clean['revisions']['trash_days'] = '1';
		}
		$clean['revisions']['trash_disabled'] = false;
		foreach ( array_keys( self::administration_switches() ) as $key ) {
			$clean['administration'][ $key ] = empty( $input['administration'][ $key ] ) ? false : true;
		}

		foreach ( array_keys( self::seo_switches() ) as $key ) {
			$clean['seo'][ $key ] = empty( $input['seo'][ $key ] ) ? false : true;
		}
		foreach ( array_keys( self::comments_switches() ) as $key ) {
			$clean['comments'][ $key ] = empty( $input['comments'][ $key ] ) ? false : true;
		}

		foreach ( array_keys( self::feeds_switches() ) as $key ) {
			$clean['feeds'][ $key ] = empty( $input['feeds'][ $key ] ) ? false : true;
		}

		foreach ( array_keys( self::security_switches() ) as $key ) {
			$clean['security'][ $key ] = empty( $input['security'][ $key ] ) ? false : true;
		}
		foreach ( self::security_switches() as $key => $meta ) {
			if ( ! empty( $meta['disabled_by'] ) && ! empty( $input['security'][ $meta['disabled_by'] ] ) ) {
				$clean['security'][ $key ] = ! empty( $stored['security'][ $key ] );
			}
		}

		foreach ( array_keys( self::login_switches() ) as $key ) {
			$clean['login'][ $key ] = empty( $input['login'][ $key ] ) ? false : true;
		}

		foreach ( Modules::panels() as $panel ) {
			$clean = $panel->sanitize( $clean, $input, $stored );
		}

		// Stored values of sections not on this page are kept untouched, so a
		// site that switches editions keeps its configuration.
		return self::carry_forward( $clean, $stored );
	}

	/**
	 * Carries stored values forward that a save did not cover.
	 *
	 * Every group and every key
	 * the sanitized result does not hold is taken from the stored option as it
	 * is. A value the save produced is never overridden.
	 *
	 * @since 0.42.0
	 *
	 * @param array $clean  Sanitized option.
	 * @param array $stored Option as stored before the save.
	 * @return array Sanitized option completed with the stored values.
	 */
	private static function carry_forward( array $clean, array $stored ) {

		foreach ( $stored as $group => $values ) {

			if ( ! is_array( $values ) ) {
				continue;
			}

			if ( ! isset( $clean[ $group ] ) || ! is_array( $clean[ $group ] ) ) {
				$clean[ $group ] = $values;
				continue;
			}

			$clean[ $group ] += $values;
		}

		return $clean;
	}

	/**
	 * Renders the Templates card.
	 *
	 * Every button carries the keys it sets as JSON, so the script can fill the
	 * form without a request. `data-lazybee-preset-all` holds the union of all
	 * keys: applying a template switches its own keys on and all others off.
	 *
	 * @since 0.5.0
	 */
	private static function render_presets_card() {

		$all = Presets::keys( Presets::STRICT );
		?>
		<div class="lbee-stack lazybee-admin-presets" data-lazybee-item data-lazybee-presets
			data-lazybee-preset-all="<?php echo esc_attr( wp_json_encode( $all ) ); ?>">
			<p class="lbee-text-secondary"><?php
				$skipped = Presets::size( Presets::STRICT )['skipped'];
				/* translators: 1: label of the save button, 2: number of switches no template touches */
				printf( esc_html__( 'A template only fills the form; nothing is saved until you click "%1$s". It leaves out the %2$d switches for search, comments and feeds.', 'lazybee-admin' ), esc_html( __( 'Save Changes' ) ), (int) $skipped ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			?></p>

			<div class="lbee-card-group">
				<?php foreach ( Presets::all() as $tier => $preset ) :
					$size = Presets::size( $tier );
					?>
					<section class="lbee-card lbee-col-6 lazybee-admin-preset">
						<div class="lbee-card__header">
							<?php self::render_icon( $preset['icon'], 'lbee-card__icon' ); ?>
							<h3 class="lbee-card__title"><?php echo esc_html( $preset['label'] ); ?></h3>
							<span class="lbee-badge"><?php
								/* translators: %d: number of switches a template sets */
								printf( esc_html__( '%d switches', 'lazybee-admin' ), (int) $size['sets'] );
							?></span>
						</div>
						<div class="lbee-card__body">
							<p><?php echo esc_html( $preset['description'] ); ?></p>
						</div>
						<div class="lbee-card__footer">
							<button type="button" class="lbee-button lbee-button--secondary"
								data-lazybee-preset="<?php echo esc_attr( $tier ); ?>"
								data-lazybee-preset-keys="<?php echo esc_attr( wp_json_encode( Presets::keys( $tier ) ) ); ?>"
								aria-label="<?php
									/* translators: %s: name of a template */
									echo esc_attr( sprintf( __( 'Apply the template %s', 'lazybee-admin' ), $preset['label'] ) );
								?>">
								<?php esc_html_e( 'Apply', 'lazybee-admin' ); ?>
							</button>
						</div>
					</section>
				<?php endforeach; ?>
			</div>

			<p class="lbee-field__hint" data-lazybee-preset-result hidden></p>
		</div>
		<?php
	}

	/**
	 * Prints a decorative icon from the lazybee icon system.
	 *
	 * @since 0.5.0
	 *
	 * @param string $ref   Icon reference.
	 * @param string $class Optional. CSS class of the icon. Default empty.
	 */
	public static function render_icon( $ref, $class = '' ) {

		if ( ! function_exists( 'lazybee_icon' ) ) {
			require_once LAZYBEE_ADMIN_PATH . 'assets/lazybee/php/lazybee-icons.php';
		}

		// The helper returns escaped SVG markup, or an empty string for an unknown reference.
		echo lazybee_icon( $ref, $class !== '' ? array( 'class' => $class ) : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Returns the option keys of a section that hold a list of choices.
	 *
	 * Each such key is rendered as a matrix with one row per choice. The core
	 * counts a list as a single key, so these keys are excluded from the switch
	 * counts and counted row by row in list_counts_in_section().
	 *
	 * @since 0.5.0
	 *
	 * @param string $key Section key.
	 * @return string[] Option keys inside that section.
	 */
	private static function list_keys_in_section( $key ) {

		$lists = array(
			'revisions'      => array( 'limits' ),
		);

		foreach ( Modules::panels() as $panel ) {
			foreach ( $panel->lists() as $group => $keys ) {
				$lists[ $group ] = array_merge( isset( $lists[ $group ] ) ? $lists[ $group ] : array(), $keys );
			}
		}

		return isset( $lists[ $key ] ) ? $lists[ $key ] : array();
	}

	/**
	 * Returns the rows a list key offers on this site.
	 *
	 * Reads the same sources the cards render from, so the count and the matrix
	 * always agree. A list whose card is not rendered returns no rows.
	 *
	 * @since 0.5.0
	 *
	 * @param string $list_key Option key of the list.
	 * @return string[] Row values, as stored.
	 */
	private static function list_rows( $list_key ) {

		switch ( $list_key ) {

			case 'limits':
				return array_keys( self::revision_post_types() );

		}

		foreach ( Modules::panels() as $panel ) {

			$rows = $panel->list_rows( $list_key );

			if ( null !== $rows ) {
				return $rows;
			}
		}

		return array();
	}

	/**
	 * Returns the rows a stored list has selected.
	 *
	 * Most lists are stored as a flat list of the selected row values. `limits`
	 * is a map of post type to number, so its rows are named by the array keys.
	 *
	 * @since 0.12.1
	 *
	 * @param string $list_key Option key of the list.
	 * @param array  $stored   Stored value of the list.
	 * @return array<int,string> Selected row values.
	 */
	private static function list_selected( $list_key, array $stored ) {

		if ( 'limits' === $list_key ) {
			return array_map( 'strval', array_keys( $stored ) );
		}

		return array_values( $stored );
	}

	/**
	 * Counts the list matrices of a section row by row.
	 *
	 * Stored values that no longer match a row on this site, such as a post type
	 * that is no longer registered, are not counted. The stored option is left
	 * as it is.
	 *
	 * @since 0.5.0
	 *
	 * @param string $key     Section key.
	 * @param array  $options The full stored settings array.
	 * @return array{0:int,1:int} Number of selected rows and number of available rows.
	 */
	private static function list_counts_in_section( $key, array $options ) {

		$selected_count = 0;
		$total          = 0;

		foreach ( self::list_keys_in_section( $key ) as $list_key ) {

			$rows  = self::list_rows( $list_key );
			$total += count( $rows );

			$stored = isset( $options[ $key ][ $list_key ] ) ? (array) $options[ $key ][ $list_key ] : array();

			// Only scalars can name a row, and array_intersect() raises a
			// warning for nested values.
			$selected = array_filter( self::list_selected( $list_key, $stored ), 'is_scalar' );

			$selected_count += count( array_intersect( $rows, array_map( 'strval', $selected ) ) );
		}

		return array( $selected_count, $total );
	}

	/**
	 * Returns the sections the modules add, with the panel each belongs to.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,array{definition:array,panel:Modules\Panel,nav:array}> Sections keyed by section key.
	 */
	private static function module_sections() {

		static $sections = null;

		if ( null !== $sections ) {
			return $sections;
		}

		$sections = array();

		foreach ( Modules::panels() as $panel ) {
			foreach ( $panel->sections() as $key => $definition ) {

				$nav = isset( $definition['nav'] ) ? (array) $definition['nav'] : array();
				unset( $definition['nav'] );

				$sections[ $key ] = array(
					'definition' => $definition,
					'panel'      => $panel,
					'nav'        => $nav,
				);
			}
		}

		return $sections;
	}

	/**
	 * Adds the modules' navigation groups and sections to the navigation layout.
	 *
	 * A group or section is placed after the one it names, or at the end.
	 *
	 * @since 1.1.4
	 *
	 * @param array<string,array{label:string,keys:string[]}> $layout Navigation groups of the plugin.
	 * @return array<string,array{label:string,keys:string[]}> Navigation groups with the modules' own.
	 */
	private static function place_module_sections( array $layout ) {

		foreach ( Modules::panels() as $panel ) {
			foreach ( $panel->nav_groups() as $id => $group ) {

				if ( isset( $layout[ $id ] ) ) {
					continue;
				}

				$layout = self::insert_after(
					$layout,
					isset( $group['after'] ) ? (string) $group['after'] : '',
					array(
						$id => array(
							'label' => $group['label'],
							'keys'  => array(),
						),
					)
				);
			}
		}

		$waiting = array();

		foreach ( self::module_sections() as $key => $section ) {

			$group = isset( $section['nav']['group'] ) ? (string) $section['nav']['group'] : '';

			// A section without a known group is appended by nav_groups().
			if ( ! isset( $layout[ $group ] ) ) {
				continue;
			}

			$after = isset( $section['nav']['after'] ) ? (string) $section['nav']['after'] : '';

			if ( '' === $after ) {
				$layout[ $group ]['keys'][] = $key;
				continue;
			}

			$waiting[ $key ] = array( $group, $after );
		}

		// Sections that follow another one are placed last, when every section
		// they may name is in the layout.
		foreach ( $waiting as $key => $place ) {

			list( $group, $after ) = $place;

			$position = array_search( $after, $layout[ $group ]['keys'], true );

			if ( false === $position ) {
				$layout[ $group ]['keys'][] = $key;
				continue;
			}

			array_splice( $layout[ $group ]['keys'], $position + 1, 0, array( $key ) );
		}

		return $layout;
	}

	/**
	 * Inserts entries into an associative array after a given key.
	 *
	 * @since 1.1.4
	 *
	 * @param array  $items   The array.
	 * @param string $after   Key the entries follow. Appended where it does not exist.
	 * @param array  $entries Entries to insert.
	 * @return array The array with the entries.
	 */
	private static function insert_after( array $items, $after, array $entries ) {

		if ( ! isset( $items[ $after ] ) ) {
			return $items + $entries;
		}

		$position = array_search( $after, array_keys( $items ), true ) + 1;

		return array_slice( $items, 0, $position, true ) + $entries + array_slice( $items, $position, null, true );
	}

	/**
	 * Renders the cards the modules add to a section of the page.
	 *
	 * @since 1.1.4
	 *
	 * @param string $slot    Slot name.
	 * @param array  $options All stored settings merged with the defaults, by group.
	 */
	private static function render_slot( $slot, array $options ) {

		foreach ( Modules::panels() as $panel ) {
			$panel->render_slot( $slot, $options );
		}
	}

	/**
	 * Returns the sections grouped for the Sidebar navigation.
	 *
	 * Sections are grouped by what the user wants to achieve. Section keys are
	 * independent of the grouping because they are part of the URL hash and of
	 * the section remembered in localStorage. A section that depends on another
	 * plugin is left out while that plugin is inactive.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array{label:string,sections:array}> Navigation groups keyed by group id.
	 */
	private static function nav_groups() {

		$tabs    = self::tabs();
		$options = Settings::get_all();

		$layout = array(
			// Templates come first in a group of their own and carry no counter,
			// because they store nothing.
			'start'     => array(
				'label' => __( 'Start', 'lazybee-admin' ),
				'keys'  => array( 'presets' ),
			),
			'output'    => array(
				'label' => __( 'Output', 'lazybee-admin' ),
				'keys'  => array( 'frontend', 'performance', 'content', 'seo', 'feeds' ),
			),
			'editorial' => array(
				'label' => __( 'Editorial', 'lazybee-admin' ),
				'keys'  => array( 'administration', 'revisions', 'comments' ),
			),
			'system'    => array(
				'label' => __( 'System', 'lazybee-admin' ),
				'keys'  => array( 'security', 'login' ),
			),
		);

		$layout  = self::place_module_sections( $layout );
		$modules = self::module_sections();

		$groups  = array();
		$claimed = array();

		foreach ( $layout as $id => $group ) {

			$sections = array();

			foreach ( $group['keys'] as $key ) {

				/*
				 * A module may hide its section, for example while the plugin it
				 * supports is inactive. The stored selection is kept.
				 */
				if ( isset( $modules[ $key ] ) && ! $modules[ $key ]['panel']->section_available( $key ) ) {
					// The section counts as placed although it is not rendered, so
					// that the orphan handling below does not append it.
					$claimed[] = $key;
					continue;
				}

				if ( isset( $tabs[ $key ] ) ) {

					// Templates set switches but own none, so they get no counter.
					if ( 'presets' === $key ) {
						$sections[ $key ] = $tabs[ $key ];
						$claimed[]        = $key;
						continue;
					}

					/*
					 * The counter adds two numbers. The core counts the plain
					 * switches against the defaults. A list matrix is a single key
					 * there, so its rows are counted separately.
					 */
					$lists = self::list_keys_in_section( $key );

					list( $list_count, $list_total ) = self::list_counts_in_section( $key, $options );

					$sections[ $key ]          = $tabs[ $key ];
					$sections[ $key ]['count'] = \Lazybee\Core\Registry::changed_in( 'lazybee-admin', array( $key ), $lists ) + $list_count;
					$sections[ $key ]['total'] = \Lazybee\Core\Registry::total_in( 'lazybee-admin', array( $key ), $lists ) + $list_total;
					$claimed[]                 = $key;
				}
			}

			if ( $sections ) {
				$groups[ $id ] = array(
					'label'    => $group['label'],
					'sections' => $sections,
				);
			}
		}

		// A section missing from $layout is appended to the System group, so
		// that its panel stays reachable.
		$orphans = array_diff( array_keys( $tabs ), $claimed );

		foreach ( $orphans as $key ) {
			$groups['system']['label']              = isset( $groups['system']['label'] ) ? $groups['system']['label'] : __( 'System', 'lazybee-admin' );
			$groups['system']['sections'][ $key ]   = $tabs[ $key ];
		}

		return $groups;
	}

	/**
	 * Renders the settings page.
	 *
	 * The page has its own form and option group and saves through the Settings
	 * API. Only the page chrome is shared with the other Lazybee plugins.
	 *
	 * @since 0.5.0
	 */
	public static function render_page() {

		if ( ! current_user_can( LAZYBEE_ADMIN_CAPABILITY ) ) {
			return;
		}

		$tabs = self::tabs();
		$nav  = self::nav_groups();

		// Panels follow the order of the navigation, not of tabs(): the first
		// panel is the visible one and the first navigation item the current one.
		$keys = array();
		foreach ( $nav as $group ) {
			$keys = array_merge( $keys, array_keys( $group['sections'] ) );
		}

		// The stored option may predate a group or key, and every card expects
		// its group to exist, so it is merged with the defaults.
		$options = array_replace_recursive( self::default_options(), Settings::get_all() );

		$page = self::page();
		$page->open( $nav );
		?>
		<form action="options.php" method="post" class="lbee-stack lazybee-admin-form">
			<?php settings_fields( self::GROUP ); ?>

			<?php foreach ( $keys as $index => $key ) : ?>
				<?php $page->open_panel( $key, 0 !== $index ); ?>
					<?php self::render_tab( $key, $tabs[ $key ]['label'], $options ); ?>
				<?php $page->close_panel(); ?>
			<?php endforeach; ?>

			<?php $page->submit(); ?>
		</form>
		<?php
		$page->close();
	}

	/**
	 * Returns the shared page renderer, created once per request.
	 *
	 * The chrome strings are translated here so that they belong to this
	 * plugin's text domain.
	 *
	 * @since 0.5.0
	 *
	 * @return \Lazybee\Core\Settings\PageRenderer Page renderer of this settings page.
	 */
	public static function page() {

		static $page = null;

		if ( null === $page ) {
			$page = new \Lazybee\Core\Settings\PageRenderer( array(
				'slug'    => self::PAGE_SLUG,
				'title'   => Edition::name(),
				'version' => LAZYBEE_ADMIN_VERSION,
				'option'  => LAZYBEE_ADMIN_OPTION,
				'strings' => array(
					/* translators: %s: the plugin's name */
					'heading'         => sprintf( __( '%s settings', 'lazybee-admin' ), Edition::name() ),
					'tabs_label'      => __( 'Settings sections', 'lazybee-admin' ),
					'theme_toggle'    => __( 'Toggle dark mode', 'lazybee-admin' ),
					'col_option'      => __( 'Option', 'lazybee-admin' ),
					'col_description' => __( 'Description', 'lazybee-admin' ),
					'open_nav'        => __( 'Open settings navigation', 'lazybee-admin' ),
					'collapse_nav'    => __( 'Collapse settings navigation', 'lazybee-admin' ),
					'search'          => __( 'Search settings', 'lazybee-admin' ),
					'search_empty'    => __( 'No setting matches your search.', 'lazybee-admin' ),
					'search_clear'    => __( 'Clear search', 'lazybee-admin' ),
					'search_label'    => __( 'settings', 'lazybee-admin' ),
				),
			) );
		}

		return $page;
	}

	/**
	 * Renders the content of one section.
	 *
	 * @since 0.5.0
	 *
	 * @param string $key     Section key.
	 * @param string $label   Section label.
	 * @param array  $options Stored settings merged with the defaults.
	 */
	private static function render_tab( $key, $label, $options ) {

		// Compatibility notices come before the switches. Nothing is rendered
		// when no rule applies to the section.
		Compatibility::render( $key );

		switch ( $key ) {
			case 'presets':
				self::render_presets_card();
				return;
			case 'frontend':
				// The search switch changes what the site does rather than what it
				// prints into the head, so it gets a card of its own.
				$own_card = array_flip( array( 'disable_search' ) );
				$head_output = array_diff_key( self::frontend_switches(), $own_card );

				self::page()->switch_matrix( 'frontend', $head_output, $options, array( 'icon' => 'heroicons:outline:sparkles', 'title' => __( 'Head Output', 'lazybee-admin' ), 'switch_all' => __( 'Enable every head output option', 'lazybee-admin' ) ) );
				self::page()->switch_group( 'frontend', array_intersect_key( self::frontend_switches(), $own_card ), $options );
				return;
			case 'performance':
				$assets      = array_flip( self::performance_asset_keys() );
				$performance = self::performance_switches();

				// A compatibility notice that belongs to one switch is shown with that switch.
				foreach ( array_keys( $performance ) as $switch_key ) {
					$notice = Compatibility::for_switch( 'performance', $switch_key );
					if ( $notice ) {
						$performance[ $switch_key ]['notice'] = $notice;
					}
				}

				self::page()->switch_matrix( 'performance', array_intersect_key( $performance, $assets ), $options, array( 'icon' => 'heroicons:outline:bolt', 'title' => __( 'Disable Frontend Assets', 'lazybee-admin' ), 'switch_all' => __( 'Enable every asset option', 'lazybee-admin' ) ) );
				self::page()->switch_group( 'performance', array_diff_key( $performance, $assets ), $options );
				self::render_slot( 'performance', $options );
				return;
			case 'content':
				self::page()->switch_matrix(
					'content',
					self::content_switches(),
					$options,
					array(
						'icon'       => 'heroicons:outline:pencil',
						'title'      => __( 'Text Filters', 'lazybee-admin' ),
						'intro'      => __( 'Both run on every rendered post, title and comment. Turning one off changes how existing content reads, not what is stored.', 'lazybee-admin' ),
						'switch_all' => __( 'Turn off every text filter', 'lazybee-admin' ),
					)
				);
				return;
			case 'administration':
				self::page()->switch_matrix( 'administration', self::administration_switches(), $options, array( 'icon' => 'heroicons:outline:eye-slash', 'title' => __( 'Admin Screen Cleanup', 'lazybee-admin' ), 'switch_all' => __( 'Enable every admin cleanup option', 'lazybee-admin' ) ) );
				self::render_slot( 'administration', $options );
				return;
			case 'seo':
				// The section holds the XML sitemap.
				self::render_sitemap_card( $options );
				self::render_slot( 'seo', $options );
				return;
			case 'revisions':
				self::render_revisions_card( $options['revisions'] );
				return;
			case 'comments':
				self::page()->switch_group( 'comments', self::comments_switches(), $options );
				return;
			case 'feeds':
				self::page()->switch_group( 'feeds', self::feeds_switches(), $options );
				return;
			case 'security':
				// The two file editors form one decision and share a matrix with a
				// master switch. The other switches keep a card each.
				$editors = array_flip( array( 'disable_plugin_editor', 'disable_theme_editor' ) );
				$xmlrpc  = array_flip( array( 'disable_xmlrpc', 'block_xmlrpc_endpoint' ) );

				self::page()->switch_matrix(
					'security',
					array_intersect_key( self::security_switches(), $xmlrpc ),
					$options,
					array(
						'icon'  => 'lock',
						'title' => __( 'XML-RPC', 'lazybee-admin' ),
					)
				);

				$security = array_diff_key( self::security_switches(), $editors, $xmlrpc );

				// A compatibility notice that belongs to one switch is attached to
				// that switch's card instead of being printed above the section.
				foreach ( array_keys( $security ) as $switch_key ) {

					$notice = Compatibility::for_switch( 'security', $switch_key );

					if ( $notice ) {
						$security[ $switch_key ]['notice'] = $notice;
					}
				}

				self::page()->switch_group( 'security', $security, $options );
				self::page()->switch_matrix(
					'security',
					array_intersect_key( self::security_switches(), $editors ),
					$options,
					array(
						'icon'       => 'heroicons:outline:code-bracket-square',
						'title'      => __( 'File editors', 'lazybee-admin' ),
						'intro'      => __( 'WordPress ships both editors enabled, so anyone who can reach them can edit live PHP from the browser. Each can be disabled independently of the other.', 'lazybee-admin' ),
						'switch_all' => __( 'Disable both file editors', 'lazybee-admin' ),
					)
				);
				return;
			case 'login':
				// The login form and what follows it are two cards, without a master switch.
				$after_login = array( 'admin_email_check_admins_only' => true );
				self::page()->switch_matrix(
					'login',
					array_diff_key( self::login_switches(), $after_login ),
					$options,
					array(
						'icon'  => 'heroicons:outline:key',
						'title' => __( 'Login screen', 'lazybee-admin' ),
					)
				);
				self::page()->switch_matrix(
					'login',
					array_intersect_key( self::login_switches(), $after_login ),
					$options,
					array(
						'icon'  => 'heroicons:outline:arrow-right-end-on-rectangle',
						'title' => __( 'After login', 'lazybee-admin' ),
					)
				);
				return;
			default:
				// The remaining sections belong to modules.
				foreach ( Modules::panels() as $panel ) {
					if ( $panel->render_section( $key, $options ) ) {
						return;
					}
				}

				self::render_placeholder_tab( __( 'No settings in this group yet.', 'lazybee-admin' ) );
		}
	}

	/**
	 * Returns the Performance switches shown in the "Disable Frontend Assets" matrix.
	 *
	 * The list is explicit and holds the switches that stop WordPress from
	 * loading a script or a stylesheet. Every row under the matrix's master
	 * switch has to point the same way, which is why
	 * `enable_separate_core_block_assets` is not part of it.
	 *
	 * @since 0.7.0
	 *
	 * @return string[] Option keys of the Performance group.
	 */
	private static function performance_asset_keys() {
		return array(
			'disable_wp_embed',
			'remove_admin_bar_css',
			'disable_emojis',
			'disable_dashicons_for_guests',
			'disable_jquery_migrate',
			'disable_block_library_css',
			'disable_block_theme_css',
			'disable_global_styles',
			'disable_classic_theme_styles',
			'disable_duotone_output',
		);
	}

	/**
	 * Returns the post types the revision matrix offers.
	 *
	 * Only public post types that support revisions are listed. WordPress
	 * ignores a limit for a post type without revision support, and the
	 * non-public types that support revisions are internal ones such as
	 * templates and global styles.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string,string> Labels keyed by post type.
	 */
	private static function revision_post_types() {

		$types = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {

			if ( ! post_type_supports( $type->name, 'revisions' ) ) {
				continue;
			}

			$types[ $type->name ] = $type->labels->name ? $type->labels->name : $type->name;
		}

		return $types;
	}

	/**
	 * Returns the trash retention values the select offers, as stored strings.
	 *
	 * Read by both the form and sanitize().
	 *
	 * @since 0.24.0
	 *
	 * @return string[] Retention choices.
	 */
	private static function trash_day_choices() {
		return array( '', '1', '7', '14', '30', '60', '90', 'never' );
	}

	/**
	 * Renders the revision limits per content type, followed by the Trash card.
	 *
	 * The limit is a select with fixed steps because the stored value has three
	 * meanings: empty leaves the WordPress default, 0 keeps no revisions and a
	 * positive number is the limit.
	 *
	 * @since 0.11.0
	 *
	 * @param array $revisions The `revisions` option group.
	 */
	private static function render_revisions_card( $revisions ) {

		$stored = isset( $revisions['limits'] ) ? (array) $revisions['limits'] : array();
		$types  = self::revision_post_types();

		$choices = array( '' => __( 'WordPress default', 'lazybee-admin' ), '0' => __( 'Keep none', 'lazybee-admin' ) );

		foreach ( array( 1, 2, 3, 5, 10, 20, 50 ) as $n ) {
			/* translators: %d: number of revisions to keep */
			$choices[ (string) $n ] = sprintf( _n( 'Keep %d', 'Keep %d', $n, 'lazybee-admin' ), $n );
		}
		?>
		<section class="lbee-card lazybee-admin-card" data-lazybee-item>
			<div class="lbee-card__header">
				<?php self::render_icon( 'heroicons:outline:clock', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Revisions per content type', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<div class="lbee-stack">
					<?php
					/*
					 * The description states that a limit applies to future saves
					 * only and leaves stored revisions alone.
					 */
					?>
					<p><?php echo esc_html( __( 'WordPress keeps every past version of a post forever unless told otherwise. Only content types that support revisions are listed.', 'lazybee-admin' ) . ' ' . __( 'Applies to future saves only. Revisions already in the database are left alone; WordPress prunes a post down to its limit the next time that post is saved.', 'lazybee-admin' ) ); ?></p>
					<?php if ( defined( 'WP_POST_REVISIONS' ) && true !== WP_POST_REVISIONS ) : ?>
						<?php
						/*
						 * The constant changes what the table below does, so the
						 * alert spans the card right above it.
						 */
						?>
						<div class="lbee-alert lbee-alert--warning lbee-alert--flush">
							<p>
								<?php
								/* translators: %s: the configured WP_POST_REVISIONS value */
								printf( esc_html__( 'wp-config.php sets WP_POST_REVISIONS to %s. Anything chosen here overrides that constant for the content type it is set on.', 'lazybee-admin' ), '<code>' . esc_html( is_bool( WP_POST_REVISIONS ) ? ( WP_POST_REVISIONS ? 'true' : 'false' ) : (string) (int) WP_POST_REVISIONS ) . '</code>' );
								?>
							</p>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<div class="lbee-table-wrapper">
				<table class="lbee-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Content type', 'lazybee-admin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Revisions', 'lazybee-admin' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $types as $type => $label ) :
							$value    = isset( $stored[ $type ] ) ? (string) $stored[ $type ] : '';
							$field_id = 'lazybee_admin_revisions_' . $type;
							?>
							<tr>
								<th scope="row">
									<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label>
									<p class="lbee-caption"><code><?php echo esc_html( $type ); ?></code></p>
								</th>
								<td>
									<select class="lbee-input lbee-select"
											id="<?php echo esc_attr( $field_id ); ?>"
											name="<?php echo esc_attr( LAZYBEE_ADMIN_OPTION ); ?>[revisions][limits][<?php echo esc_attr( $type ); ?>]">
										<?php foreach ( $choices as $choice => $choice_label ) : ?>
											<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $value, $choice ); ?>><?php echo esc_html( $choice_label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
		self::render_trash_card( $revisions );
	}

	/**
	 * Renders the Trash card of the Revisions section.
	 *
	 * @since 0.24.0
	 *
	 * @param array $revisions The `revisions` option group.
	 */
	private static function render_trash_card( $revisions ) {

		$days = isset( $revisions['trash_days'] ) ? (string) $revisions['trash_days'] : '';

		// A stored `trash_disabled` flag is shown as the retention it runs on, one day.
		if ( '' === $days && ! empty( $revisions['trash_disabled'] ) ) {
			$days = '1';
		}

		$core_default = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30;

		$labels = array(
			/* translators: %d: the number of days WordPress is configured to keep trashed content */
			''      => sprintf( __( 'WordPress default (%d days)', 'lazybee-admin' ), $core_default ),
			'1'     => __( 'One day', 'lazybee-admin' ),
			'7'     => __( '7 days', 'lazybee-admin' ),
			'14'    => __( '14 days', 'lazybee-admin' ),
			'30'    => __( '30 days', 'lazybee-admin' ),
			'60'    => __( '60 days', 'lazybee-admin' ),
			'90'    => __( '90 days', 'lazybee-admin' ),
			'never' => __( 'Never - empty it by hand', 'lazybee-admin' ),
		);
		?>
		<section class="lbee-card lazybee-admin-card" data-lazybee-item>
			<div class="lbee-card__header">
				<?php self::render_icon( 'heroicons:outline:trash', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Trash', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<div class="lbee-stack">
					<p><?php esc_html_e( 'Deleted posts, pages and comments stay in the trash until WordPress clears them out on a schedule. This decides how long that is.', 'lazybee-admin' ); ?></p>

					<?php if ( defined( 'EMPTY_TRASH_DAYS' ) && 30 !== (int) EMPTY_TRASH_DAYS ) : ?>
						<p class="lbee-inline-message lbee-inline-message--warning"><?php self::render_icon( 'heroicons:outline:exclamation-triangle', 'lbee-inline-message__icon' ); ?> <?php
								/* translators: %s: the configured EMPTY_TRASH_DAYS value */
								printf( esc_html__( 'wp-config.php sets EMPTY_TRASH_DAYS to %s. Anything chosen here replaces the scheduled cleanup that constant drives.', 'lazybee-admin' ), '<code>' . esc_html( (string) EMPTY_TRASH_DAYS ) . '</code>' );
								?></p>
					<?php endif; ?>

					<?php
					/*
					 * One day is the shortest retention offered, so nothing is
					 * deleted immediately.
					 */
					?>
					<div class="lbee-field">
						<label class="lbee-field__label" for="lazybee-trash-days"><?php esc_html_e( 'Keep trashed content for', 'lazybee-admin' ); ?></label>
						<select class="lbee-input lbee-select" id="lazybee-trash-days"
								name="<?php echo esc_attr( LAZYBEE_ADMIN_OPTION ); ?>[revisions][trash_days]"
								>
							<?php foreach ( $labels as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $days, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="lbee-field__hint"><?php esc_html_e( 'Applies from the next scheduled run, to comments as well. One day is the shortest: nothing is deleted on the spot.', 'lazybee-admin' ); ?></p>
					</div>

				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Renders the XML Sitemap card.
	 *
	 * Holds the switch that disables the sitemap entirely. A module may add
	 * sub-sections, which are disabled while that switch is on.
	 *
	 * @since 0.5.0
	 *
	 * @param array $options All stored settings merged with the defaults, by group.
	 */
	private static function render_sitemap_card( $options ) {

		$seo              = $options['seo'];
		$sitemap_disabled = ! empty( $seo['disable_xml_sitemap'] );
		$field_id = 'lazybee_admin_seo_disable_xml_sitemap';
		?>
		<section class="lbee-card lazybee-admin-card lazybee-admin-sitemap-card" data-lazybee-item>
			<div class="lbee-card__header">
				<?php self::render_icon( self::seo_switches()['disable_xml_sitemap']['icon'], 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'XML Sitemap', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<div class="lbee-stack">
					<p><?php echo esc_html( self::seo_switches()['disable_xml_sitemap']['description'] ); ?></p>
					<div class="lbee-field">
						<label class="lbee-choice" for="<?php echo esc_attr( $field_id ); ?>">
							<input type="checkbox"
								   role="switch"
								   class="lbee-switch"
								   name="<?php echo esc_attr( LAZYBEE_ADMIN_OPTION ); ?>[seo][disable_xml_sitemap]"
								   id="<?php echo esc_attr( $field_id ); ?>"
								   value="1"
								   <?php checked( $sitemap_disabled ); ?> />
							<span><?php echo esc_html( self::seo_switches()['disable_xml_sitemap']['label'] ); ?></span>
						</label>
					</div>
				</div>
			</div>

			<?php self::render_slot( 'sitemap', $options ); ?>
			<?php
			if ( ! $sitemap_disabled && function_exists( 'get_sitemap_url' ) ) {
				self::render_preview_footer( (string) get_sitemap_url( 'index' ), $field_id, false );
			}
			?>
		</section>
		<?php
	}

	/**
	 * Renders a card footer with a link that opens a public file in a new tab.
	 *
	 * Printed only while the saved settings serve the file. The link opens the
	 * saved state, so it is hidden as soon as its switch is changed on this
	 * screen and shown again when the switch is back (see settings.js).
	 *
	 * @since 0.3.0
	 *
	 * @param string $url        URL of the file.
	 * @param string $switch_id  ID of the switch that controls the file.
	 * @param bool   $shown_when Switch state in which the file is served.
	 */
	public static function render_preview_footer( $url, $switch_id, $shown_when ) {

		if ( '' === $url ) {
			return;
		}
		?>
		<div class="lbee-card__footer"
			 data-lazybee-preview-switch="<?php echo esc_attr( $switch_id ); ?>"
			 data-lazybee-preview-when="<?php echo $shown_when ? 'on' : 'off'; ?>">
			<span class="lazybee-look-status"><?php esc_html_e( 'Shows the last save.', 'lazybee-admin' ); ?></span>
			<a class="lbee-button lbee-button--secondary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Open preview', 'lazybee-admin' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Renders a card with a message for a section without settings.
	 *
	 * @since 0.5.0
	 *
	 * @param string $message Message shown in the card.
	 */
	private static function render_placeholder_tab( $message ) {
		?>
		<section class="lbee-card lazybee-admin-card" data-lazybee-item>
			<div class="lbee-card__header">
				<?php self::render_icon( 'heroicons:outline:information-circle', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php esc_html_e( 'Not implemented yet', 'lazybee-admin' ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<p><?php echo esc_html( $message ); ?></p>
			</div>
		</section>
		<?php
	}
}
