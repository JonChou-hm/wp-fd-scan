<?php
/**
 * Abilities (WordPress 6.9+ Abilities API) — lets AI assistants run Optimazz.
 *
 * Each ability is one thing an admin can already do in the Optimazz screens
 * (see status, clear cache, preload, optimize in one click, undo…), described
 * with a JSON schema so an AI agent knows how to call it. Through the official
 * WordPress MCP Adapter plugin, tools such as Claude, Cursor or VS Code can
 * then call them.
 *
 * Safety:
 * - Every ability requires `manage_options` (an administrator); the AI acts
 *   as the WordPress user it signed in as (application password).
 * - Nothing is offered to the REST API or MCP until the admin turns on
 *   Tools → "Let AI assistants manage Optimazz" (tools.ai_access, off by
 *   default). Off, the abilities exist only for PHP code on the site.
 * - Settings changes go through the normal save, so "Undo last change" and
 *   the update safety check work exactly as for changes made by hand.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;
use Optimazz\Modules\Database\Autoload;
use Optimazz\Modules\Database\Cleaner;
use Optimazz\Modules\Js\JsModule;

defined( 'ABSPATH' ) || exit;

class Abilities {

	/**
	 * Ability category slug.
	 */
	const CATEGORY = 'optimazz';

	/**
	 * Modules an ability may switch on or off (same keys as the settings).
	 */
	const MODULES = array( 'cache', 'js', 'css', 'html', 'media', 'fonts', 'database', 'heartbeat', 'tweaks', 'cdn' );

	/**
	 * Exclusion lists an AI can add to or remove from: target => module.key.
	 */
	const EXCLUSIONS = array(
		'js_defer'         => 'js.no_defer',
		'js_delay'         => 'js.no_delay',
		'js_all'           => 'js.exclusions',
		'css'              => 'css.exclusions',
		'images'           => 'media.exclusions',
		'cdn'              => 'cdn.exclusions',
		'cache_url'        => 'cache.excluded_uris',
		'cache_cookie'     => 'cache.excluded_cookies',
		'cache_user_agent' => 'cache.excluded_user_agents',
	);

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @param Settings $settings Settings store.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hook into the Abilities API (does nothing before WordPress 6.9).
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * @return void
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Optimazz', 'optimazz' ),
				'description' => __( 'Page cache and website speed optimization.', 'optimazz' ),
			)
		);
	}

	/**
	 * Whether the admin allowed AI assistants (REST API / MCP) to use these.
	 *
	 * @return bool
	 */
	public function exposed() {
		return (bool) $this->settings->get( 'tools.ai_access', false );
	}

	/**
	 * Only administrators.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return void
	 */
	public function register_abilities() {
		$none = array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
			'default'              => array(),
		);

		$this->add(
			'get-status',
			__( 'Get Optimazz status', 'optimazz' ),
			__( 'Shows the Optimazz version, which optimizations are on, whether Safe Mode is on, and the page cache state (cached pages, size, next automatic preload). Use this first to understand the site before changing anything.', 'optimazz' ),
			$none,
			array( $this, 'status' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'get-recommendations',
			__( 'Get speed recommendations', 'optimazz' ),
			__( 'Lists what to fix next to speed up the site, most important first, worked out locally from the settings and the server. Items with a "fix" can be applied with optimize-site.', 'optimazz' ),
			$none,
			array( $this, 'recommendations' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'optimize-site',
			__( 'Optimize in one click', 'optimazz' ),
			__( 'Turns on every recommended optimization at once (page cache, JavaScript, CSS, images, fonts, database…). A minute later Optimazz checks the site still loads its styles and turns Safe Mode on by itself if not. Can be reverted with undo-last-change.', 'optimazz' ),
			$none,
			array( $this, 'optimize' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'clear-cache',
			__( 'Clear page cache', 'optimazz' ),
			__( 'Deletes cached pages so visitors get freshly built pages. Pass "urls" to clear only those pages of this site; leave it out to clear the whole page cache. Use after changing content or design when a page still shows the old version.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'urls' => array(
						'type'        => 'array',
						'description' => __( 'Full addresses of pages on this site to clear. Leave out to clear every cached page.', 'optimazz' ),
						'items'       => array(
							'type'   => 'string',
							'format' => 'uri',
						),
						'maxItems'    => 100,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array( $this, 'clear_cache' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'preload-cache',
			__( 'Preload page cache', 'optimazz' ),
			__( 'Starts building the page cache in the background (home page, pages, posts, categories and tags), so visitors get fast cached pages. Returns at once; progress shows in get-status.', 'optimazz' ),
			$none,
			array( $this, 'preload' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'set-module',
			__( 'Turn an optimization on or off', 'optimazz' ),
			__( 'Switches one Optimazz module on or off: cache (page cache), js (JavaScript), css (CSS), html (HTML minify), media (images), fonts, database (cleanup), heartbeat, tweaks, cdn. Reversible with undo-last-change.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'module'  => array(
						'type' => 'string',
						'enum' => self::MODULES,
					),
					'enabled' => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'module', 'enabled' ),
				'additionalProperties' => false,
			),
			array( $this, 'set_module' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'set-safe-mode',
			__( 'Turn Safe Mode on or off', 'optimazz' ),
			__( 'Safe Mode pauses the optimizations most likely to break a theme or page builder (combine CSS, load CSS later, remove block CSS, delay JavaScript) without changing the saved settings. Turn it on if the site looks broken after optimizing.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'enabled' => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'enabled' ),
				'additionalProperties' => false,
			),
			array( $this, 'set_safe_mode' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'undo-last-change',
			__( 'Undo last settings change', 'optimazz' ),
			__( 'Restores the Optimazz settings from before the last change (optimize-site, set-module, set-safe-mode, update-settings, exclude-from-optimization, reset-settings or a save in the admin screen). Running it again redoes the change.', 'optimazz' ),
			$none,
			array( $this, 'undo' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			)
		);

		$this->add(
			'get-autoload-report',
			__( 'Get autoloaded options report', 'optimazz' ),
			__( 'Shows how much data WordPress loads on every page (autoloaded options) and the largest options. Over 800 KB slows every request; an admin can stop autoloading unneeded ones on the Optimazz Database screen.', 'optimazz' ),
			$none,
			array( $this, 'autoload_report' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'get-settings',
			__( 'Get Optimazz settings', 'optimazz' ),
			__( 'Returns the saved Optimazz settings, for one module or all of them, with every option and its current value. Read this before update-settings so you know the exact option names and types.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'module' => array(
						'type'        => 'string',
						'enum'        => self::setting_modules(),
						'description' => __( 'Only this module. Leave out to get every module.', 'optimazz' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array( $this, 'get_settings' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'update-settings',
			__( 'Change Optimazz settings', 'optimazz' ),
			__( 'Changes any options of one module, e.g. module "js" with values {"delay": false}, or module "cache" with {"lifespan_hours": 24}. Only the options you pass change; unknown options are ignored and listed. List options are replaced as a whole (to add or remove single entries use exclude-from-optimization). Values are checked and corrected like a save in the admin screen; stale cached pages are cleared. Reversible with undo-last-change.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'module' => array(
						'type' => 'string',
						'enum' => self::setting_modules(),
					),
					'values' => array(
						'type'        => 'object',
						'description' => __( 'Option names and their new values, as returned by get-settings.', 'optimazz' ),
					),
				),
				'required'             => array( 'module', 'values' ),
				'additionalProperties' => false,
			),
			array( $this, 'update_settings' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'exclude-from-optimization',
			__( 'Exclude something from an optimization', 'optimazz' ),
			__( 'The usual fix when one part of the site breaks after optimizing: adds (or removes) entries in an exclusion list. Targets: js_defer (scripts not to defer), js_delay (scripts not to delay), js_all (scripts skipped by defer and delay), css (stylesheets not to minify/combine), images (images not to lazy-load or rewrite), cdn (paths not served from the CDN), cache_url (pages never cached), cache_cookie (cookies that stop caching), cache_user_agent (browsers that are never served from cache). Entries are keywords matched against the file name, handle, URL or path, e.g. "jquery.min.js", "slider", "/members/". Use check-site to find the scripts and styles a page loads. Reversible with undo-last-change.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'target' => array(
						'type' => 'string',
						'enum' => array_keys( self::EXCLUSIONS ),
					),
					'items'  => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'minItems' => 1,
						'maxItems' => 50,
					),
					'action' => array(
						'type'    => 'string',
						'enum'    => array( 'add', 'remove' ),
						'default' => 'add',
					),
				),
				'required'             => array( 'target', 'items' ),
				'additionalProperties' => false,
			),
			array( $this, 'exclude' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'check-site',
			__( 'Check a page for problems', 'optimazz' ),
			__( 'Loads a page of this site the way a visitor sees it and reports: HTTP status, load time, whether it came from the page cache, PHP fatal errors, whether the CSS files Optimazz generated actually load, the scripts and stylesheets on the page (and which are deferred or delayed), plus Safe Mode, the automatic safety check and the page cache setup. Use it first when someone says the site is broken or slow, and again after each fix.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'url' => array(
						'type'        => 'string',
						'format'      => 'uri',
						'description' => __( 'Full address of a page on this site. Leave out to check the home page.', 'optimazz' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array( $this, 'check_site' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'get-system-report',
			__( 'Get server report', 'optimazz' ),
			__( 'Checks the server: PHP and WordPress versions, image libraries (GD, Imagick), WebP and AVIF support, memory limit, execution time and WP-Cron, with a note on how to fix each problem.', 'optimazz' ),
			$none,
			array( $this, 'system_report' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'get-database-report',
			__( 'Get database cleanup report', 'optimazz' ),
			__( 'Counts what clean-database can remove: post revisions, auto drafts, trashed posts, spam and trashed comments, and expired transients.', 'optimazz' ),
			$none,
			array( $this, 'database_report' ),
			array(
				'readonly'   => true,
				'idempotent' => true,
			)
		);

		$this->add(
			'clean-database',
			__( 'Clean up the database', 'optimazz' ),
			__( 'Permanently deletes the chosen kinds of leftover data and can optimize the tables. Leave out "items" to use the choices saved on the Database screen. This cannot be undone: tell the user what will be deleted (see get-database-report) and get their OK first.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'items'           => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => Cleaner::keys(),
						),
					),
					'optimize_tables' => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array( $this, 'clean_database' ),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => false,
			)
		);

		$this->add(
			'reset-settings',
			__( 'Reset all Optimazz settings', 'optimazz' ),
			__( 'Puts every Optimazz setting back to its default (all optimizations off) and clears the page cache. The last resort when the site is broken and you cannot find which option causes it. Reversible with undo-last-change. Ask the user first.', 'optimazz' ),
			$none,
			array( $this, 'reset' ),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);

		$this->add(
			'disable-autoload',
			__( 'Stop autoloading options', 'optimazz' ),
			__( 'Stops WordPress loading the named options on every request (they still load when a plugin asks for them). Use names from get-autoload-report; WordPress core options and small options are skipped. Undo with restore-autoload.', 'optimazz' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'options' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'minItems' => 1,
						'maxItems' => 50,
					),
				),
				'required'             => array( 'options' ),
				'additionalProperties' => false,
			),
			array( $this, 'disable_autoload' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$this->add(
			'restore-autoload',
			__( 'Restore autoloaded options', 'optimazz' ),
			__( 'Autoloads again every option that Optimazz stopped autoloading. Use it if a plugin misbehaves after disable-autoload.', 'optimazz' ),
			$none,
			array( $this, 'restore_autoload' ),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
	}

	/**
	 * Register one ability.
	 *
	 * @param string   $slug        Name without the "optimazz/" prefix.
	 * @param string   $label       Label.
	 * @param string   $description What it does and when to use it (read by AI agents).
	 * @param array    $input       Input JSON schema.
	 * @param callable $execute     Callback.
	 * @param array    $annotations readonly / destructive / idempotent hints.
	 * @return void
	 */
	private function add( $slug, $label, $description, array $input, callable $execute, array $annotations ) {
		$public = $this->exposed();
		wp_register_ability(
			self::CATEGORY . '/' . $slug,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'execute_callback'    => $execute,
				'permission_callback' => array( $this, 'can_manage' ),
				'meta'                => array(
					'annotations'  => $annotations,
					'public'       => $public,
					'show_in_rest' => $public,
					// MCP Adapter: offer it as a tool on the default server.
					'mcp'          => array(
						'public' => $public,
						'type'   => 'tool',
					),
				),
			)
		);
	}

	/**
	 * Whether this site's page cache is on (on multisite: set by the network).
	 *
	 * @return bool
	 */
	private function cache_on() {
		if ( is_multisite() ) {
			return Network::cache_enabled() && Network::is_cached_site( get_current_blog_id() );
		}
		return (bool) $this->settings->get( 'cache.enabled', false );
	}

	/**
	 * Modules that are on.
	 *
	 * @param array $all Settings.
	 * @return string[]
	 */
	private static function active_modules( array $all ) {
		$on = array();
		foreach ( self::MODULES as $module ) {
			if ( ! empty( $all[ $module ]['enabled'] ) ) {
				$on[] = $module;
			}
		}
		return $on;
	}

	/**
	 * @return array
	 */
	public function status() {
		$all   = $this->settings->all();
		$on    = $this->cache_on();
		$stats = $on ? Manager::storage()->stats() : array();
		$next  = $on ? Preloader::next_due() : 0;
		$last  = get_option( 'optimazz_last_preload', array() );

		return array(
			'version'      => OPTIMAZZ_VERSION,
			'site'         => home_url( '/' ),
			'modules_on'   => self::active_modules( $all ),
			'modules_off'  => array_values( array_diff( self::MODULES, self::active_modules( $all ) ) ),
			'safe_mode'    => $this->settings->safe_mode(),
			'page_cache'   => array(
				'enabled'      => $on,
				'cached_pages' => (int) ( isset( $stats['pages'] ) ? $stats['pages'] : ( isset( $stats['files'] ) ? $stats['files'] : 0 ) ),
				'size_bytes'   => (int) ( isset( $stats['bytes'] ) ? $stats['bytes'] : 0 ),
				'auto_preload' => $on && ! empty( $all['cache']['preload'] ) ? (string) $all['cache']['preload_interval'] : 'off',
				'next_preload' => $next ? gmdate( 'c', (int) $next ) : null,
				'last_preload' => ( is_array( $last ) && ! empty( $last['time'] ) ) ? gmdate( 'c', (int) $last['time'] ) : null,
			),
			'can_undo'     => $this->settings->has_backup(),
		);
	}

	/**
	 * @return array
	 */
	public function recommendations() {
		return array( 'items' => Recommendations::generate( $this->settings->all() ) );
	}

	/**
	 * @return array
	 */
	public function optimize() {
		$plan = Recommendations::optimize_all( $this->settings->all() );
		if ( ! $plan['applied'] ) {
			return array(
				'applied' => array(),
				'message' => __( 'Everything we recommend is already on.', 'optimazz' ),
			);
		}
		$result = SettingsActions::save( $this->settings, $plan['settings'] );
		Guard::schedule( 60 );
		return array(
			'applied'      => $plan['applied'],
			'cache_purged' => (bool) $result['purged'],
			'message'      => __( 'Optimizations turned on. Check the site; if anything looks wrong, run undo-last-change.', 'optimazz' ),
		);
	}

	/**
	 * @param array $input { urls?: string[] }.
	 * @return array|\WP_Error
	 */
	public function clear_cache( $input = array() ) {
		if ( ! $this->cache_on() ) {
			return new \WP_Error( 'optimazz_cache_off', __( 'The page cache is off on this site, so there is nothing to clear.', 'optimazz' ) );
		}
		$urls = isset( $input['urls'] ) && is_array( $input['urls'] ) ? array_values( array_filter( array_map( 'strval', $input['urls'] ) ) ) : array();
		if ( ! $urls ) {
			Manager::storage()->purge_all();
			return array(
				'cleared' => 'all',
				'message' => __( 'Page cache cleared.', 'optimazz' ),
			);
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $urls as $url ) {
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
				/* translators: 1: an address, 2: this site's address. */
				return new \WP_Error( 'optimazz_foreign_url', sprintf( __( '%1$s is not a page of this site (%2$s).', 'optimazz' ), $url, home_url( '/' ) ) );
			}
		}
		foreach ( $urls as $url ) {
			Manager::storage()->purge_url( $url );
		}
		return array(
			'cleared' => $urls,
			'message' => __( 'Pages cleared.', 'optimazz' ),
		);
	}

	/**
	 * @return array|\WP_Error
	 */
	public function preload() {
		if ( ! $this->cache_on() ) {
			return new \WP_Error( 'optimazz_cache_off', __( 'The page cache is off on this site. Turn it on first (set-module cache).', 'optimazz' ) );
		}
		Preloader::queue_soon();
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return array(
			'started' => true,
			'message' => __( 'Preload started in the background. It can take a few minutes on large sites.', 'optimazz' ),
		);
	}

	/**
	 * @param array $input { module: string, enabled: bool }.
	 * @return array|\WP_Error
	 */
	public function set_module( $input = array() ) {
		$module  = isset( $input['module'] ) ? (string) $input['module'] : '';
		$enabled = ! empty( $input['enabled'] );
		if ( ! in_array( $module, self::MODULES, true ) ) {
			return new \WP_Error( 'optimazz_unknown_module', __( 'Unknown module.', 'optimazz' ) );
		}
		if ( 'cache' === $module && is_multisite() ) {
			return new \WP_Error( 'optimazz_network_cache', __( 'On a multisite network the page cache is managed in Network Admin → Optimazz.', 'optimazz' ) );
		}
		$result = SettingsActions::save( $this->settings, array( $module => array( 'enabled' => $enabled ) ) );
		return array(
			'module'       => $module,
			'enabled'      => ! empty( $result['settings'][ $module ]['enabled'] ),
			'cache_purged' => (bool) $result['purged'],
		);
	}

	/**
	 * @param array $input { enabled: bool }.
	 * @return array
	 */
	public function set_safe_mode( $input = array() ) {
		$result = SettingsActions::save( $this->settings, array( 'tools' => array( 'safe_mode' => ! empty( $input['enabled'] ) ) ) );
		return array(
			'safe_mode'    => ! empty( $result['settings']['tools']['safe_mode'] ),
			'cache_purged' => (bool) $result['purged'],
		);
	}

	/**
	 * @return array
	 */
	public function undo() {
		// Never let an undo switch off the AI's own access.
		$restored = SettingsActions::revert( $this->settings, array( 'tools.ai_access' ) );
		if ( null === $restored ) {
			return array(
				'undone'  => false,
				'message' => __( 'There is no change to undo.', 'optimazz' ),
			);
		}
		return array(
			'undone'     => true,
			'modules_on' => self::active_modules( $restored ),
			'safe_mode'  => ! empty( $restored['tools']['safe_mode'] ),
		);
	}

	/**
	 * @return array
	 */
	public function autoload_report() {
		return Autoload::report( 15 );
	}

	/**
	 * Settings modules (every top-level settings key).
	 *
	 * @return string[]
	 */
	private static function setting_modules() {
		return array_keys( Settings::defaults() );
	}

	/**
	 * Settings as shown to an AI: the switch for AI access itself is left out.
	 *
	 * @param array $all Settings.
	 * @return array
	 */
	private static function visible( array $all ) {
		unset( $all['tools']['ai_access'] );
		return $all;
	}

	/**
	 * Whether a URL is a page of this site.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function is_own_url( $url ) {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return in_array( $scheme, array( 'http', 'https' ), true ) && wp_parse_url( $url, PHP_URL_HOST ) === $host;
	}

	/**
	 * @param array $input { module?: string }.
	 * @return array
	 */
	public function get_settings( $input = array() ) {
		$all = self::visible( $this->settings->all() );
		if ( ! empty( $input['module'] ) && isset( $all[ $input['module'] ] ) ) {
			return array( $input['module'] => $all[ $input['module'] ] );
		}
		return $all;
	}

	/**
	 * @param array $input { module: string, values: object }.
	 * @return array|\WP_Error
	 */
	public function update_settings( $input = array() ) {
		$module   = isset( $input['module'] ) ? (string) $input['module'] : '';
		$values   = isset( $input['values'] ) && is_array( $input['values'] ) ? $input['values'] : array();
		$defaults = Settings::defaults();
		if ( ! isset( $defaults[ $module ] ) ) {
			return new \WP_Error( 'optimazz_unknown_module', __( 'Unknown module.', 'optimazz' ) );
		}
		// The AI may not change its own access.
		$ignored = array();
		if ( 'tools' === $module && array_key_exists( 'ai_access', $values ) ) {
			unset( $values['ai_access'] );
			$ignored[] = 'ai_access';
		}
		if ( 'cache' === $module && is_multisite() && array_key_exists( 'enabled', $values ) ) {
			unset( $values['enabled'] );
			$ignored[] = 'enabled';
		}
		foreach ( array_keys( $values ) as $key ) {
			if ( ! array_key_exists( $key, $defaults[ $module ] ) ) {
				unset( $values[ $key ] );
				$ignored[] = (string) $key;
			}
		}
		if ( ! $values ) {
			return new \WP_Error( 'optimazz_nothing_to_change', __( 'None of the given options exist in this module. Use get-settings to see the option names.', 'optimazz' ) );
		}
		$before  = $this->settings->for_module( $module );
		$result  = SettingsActions::save( $this->settings, array( $module => $values ) );
		$after   = $result['settings'][ $module ];
		$changed = array();
		foreach ( array_keys( $values ) as $key ) {
			if ( wp_json_encode( isset( $before[ $key ] ) ? $before[ $key ] : null ) !== wp_json_encode( $after[ $key ] ) ) {
				$changed[] = $key;
			}
		}
		return array(
			'module'       => $module,
			'changed'      => $changed,
			'ignored'      => $ignored,
			'settings'     => self::visible( array( $module => $after ) )[ $module ],
			'cache_purged' => (bool) $result['purged'],
		);
	}

	/**
	 * @param array $input { target: string, items: string[], action?: add|remove }.
	 * @return array|\WP_Error
	 */
	public function exclude( $input = array() ) {
		$target = isset( $input['target'] ) ? (string) $input['target'] : '';
		if ( ! isset( self::EXCLUSIONS[ $target ] ) ) {
			return new \WP_Error( 'optimazz_unknown_target', __( 'Unknown exclusion list.', 'optimazz' ) );
		}
		list( $module, $key ) = explode( '.', self::EXCLUSIONS[ $target ] );
		$items  = isset( $input['items'] ) && is_array( $input['items'] ) ? array_values( array_filter( array_map( 'trim', array_map( 'strval', $input['items'] ) ) ) ) : array();
		$remove = isset( $input['action'] ) && 'remove' === $input['action'];
		if ( ! $items ) {
			return new \WP_Error( 'optimazz_no_items', __( 'Give at least one entry.', 'optimazz' ) );
		}
		$current = (array) $this->settings->get( $module . '.' . $key, array() );
		$list    = $remove
			? array_values( array_diff( $current, $items ) )
			: array_values( array_unique( array_merge( $current, $items ) ) );
		$result  = SettingsActions::save( $this->settings, array( $module => array( $key => $list ) ) );
		return array(
			'target'       => $target,
			'list'         => array_values( (array) $result['settings'][ $module ][ $key ] ),
			'module_on'    => ! empty( $result['settings'][ $module ]['enabled'] ),
			'cache_purged' => (bool) $result['purged'],
		);
	}

	/**
	 * @param array $input { url?: string }.
	 * @return array|\WP_Error
	 */
	public function check_site( $input = array() ) {
		$url = ! empty( $input['url'] ) ? (string) $input['url'] : home_url( '/' );
		if ( ! self::is_own_url( $url ) ) {
			/* translators: 1: an address, 2: this site's address. */
			return new \WP_Error( 'optimazz_foreign_url', sprintf( __( '%1$s is not a page of this site (%2$s).', 'optimazz' ), $url, home_url( '/' ) ) );
		}

		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'sslverify'   => false,
				'redirection' => 3,
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		$report = array(
			'url'         => $url,
			'reachable'   => ! is_wp_error( $res ),
			'safe_mode'   => $this->settings->safe_mode(),
			'modules_on'  => self::active_modules( $this->settings->all() ),
			'safety_check' => Guard::state(),
			'can_undo'    => $this->settings->has_backup(),
		);
		if ( is_wp_error( $res ) ) {
			$report['error']    = $res->get_error_message();
			$report['problems'] = array( __( 'The page could not be loaded from the server itself. The site may be down, or the server blocks requests to itself (then this check cannot help).', 'optimazz' ) );
			return $report;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$html = (string) wp_remote_retrieve_body( $res );

		$scripts = array();
		if ( preg_match_all( '#<script\b([^>]*)>#i', $html, $m ) ) {
			foreach ( $m[1] as $attrs ) {
				// Delayed scripts carry their address in data-src.
				if ( ! preg_match( '#\s(?:data-)?src=["\']([^"\']+)#i', $attrs, $src ) ) {
					continue;
				}
				$state = 'normal';
				if ( false !== strpos( $attrs, JsModule::DELAY_TYPE ) ) {
					$state = 'delayed';
				} elseif ( preg_match( '#(?:^|\s)(defer|async)(?=[\s=/]|$)#i', $attrs, $how ) ) { // The attribute, not "async" inside a file name.
					$state = strtolower( $how[1] );
				}
				$scripts[] = array(
					'src'   => html_entity_decode( $src[1] ),
					'state' => $state,
				);
			}
		}
		$styles = array();
		if ( preg_match_all( '#<link\b[^>]*rel=["\'](?:stylesheet|preload)["\'][^>]*>#i', $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				if ( preg_match( '#\bhref=["\']([^"\']+\.css[^"\']*)#i', $tag, $href ) ) {
					$styles[] = html_entity_decode( $href[1] );
				}
			}
		}

		$fatal = (bool) preg_match( '#There has been a critical error|class="wp-die-message"#i', $html );
		$css   = Guard::inspect_front_page( $url );
		$cache = strtoupper( (string) wp_remote_retrieve_header( $res, 'x-optimazz-cache' ) );

		$problems = array();
		// CDN on: make sure it really serves this site's files.
		$cdn = $this->settings->for_module( 'cdn' );
		if ( ! empty( $cdn['enabled'] ) && ! empty( $cdn['url'] ) ) {
			$cdn_host = wp_parse_url( (string) $cdn['url'], PHP_URL_HOST );
			foreach ( array_merge( wp_list_pluck( $scripts, 'src' ), $styles ) as $asset ) {
				if ( $cdn_host && wp_parse_url( $asset, PHP_URL_HOST ) === $cdn_host ) {
					$head = wp_remote_head( $asset, array( 'timeout' => 8, 'sslverify' => false ) );
					$hc   = is_wp_error( $head ) ? 0 : (int) wp_remote_retrieve_response_code( $head );
					if ( 200 !== $hc ) {
						/* translators: 1: CDN address, 2: a file address. */
						$problems[] = sprintf( __( 'The CDN (%1$s) does not deliver this site\'s files (%2$s failed), so styles, scripts or images break. Fix the CDN address, or turn the cdn module off.', 'optimazz' ), $cdn['url'], $asset );
					}
					break;
				}
			}
		}
		if ( $code >= 500 || $fatal ) {
			$problems[] = __( 'The page shows a PHP error. That comes from a plugin or theme, not from page optimization; the PHP error log names the cause. Optimazz options will not fix it.', 'optimazz' );
		} elseif ( $code >= 400 ) {
			/* translators: %d: HTTP status code. */
			$problems[] = sprintf( __( 'The page answered with HTTP %d.', 'optimazz' ), $code );
		}
		$gone = Guard::missing_upload_styles( $html );
		if ( $gone ) {
			/* translators: %s: stylesheet addresses. */
			$problems[] = sprintf( __( 'The page links stylesheets that no longer exist (%s). A page builder probably cleared its CSS files while this page stayed cached. Run clear-cache: the pages render again and the builder writes its files back.', 'optimazz' ), implode( ', ', $gone ) );
		}
		if ( 'broken' === $css['status'] ) {
			$problems[] = __( 'CSS files generated by Optimazz do not load, so the page looks unstyled. Run clear-cache; if it stays broken, set-safe-mode on, or turn off css combine (update-settings).', 'optimazz' );
		}

		$report += array(
			'http_status'     => $code,
			'load_ms'         => $ms,
			'page_cache'      => in_array( $cache, array( 'HIT', 'STALE' ), true ) ? strtolower( $cache ) : 'not from cache',
			'php_error'       => $fatal,
			'optimazz_css'    => $css,
			'html_kb'         => round( strlen( $html ) / 1024, 1 ),
			'scripts'         => array_slice( $scripts, 0, 60 ),
			'stylesheets'     => array_slice( $styles, 0, 60 ),
			'cache_setup'     => is_multisite() ? null : \Optimazz\Modules\Cache\Dropin::health(),
			'problems'        => $problems,
			'how_to_fix'      => __( 'If something looks or works wrong: 1) set-safe-mode on and check again — if that fixes it, turn Safe Mode off and find the cause by excluding the script or stylesheet (exclude-from-optimization: js_delay, js_defer, css) or turning off single options (update-settings). 2) If not, undo-last-change. 3) As a last resort, reset-settings. Clear the cache after fixes only if a page still shows the old version (most changes clear it automatically).', 'optimazz' ),
		);
		return $report;
	}

	/**
	 * @return array
	 */
	public function system_report() {
		$res = rest_do_request( new \WP_REST_Request( 'GET', '/optimazz/v1/system' ) );
		return $res->is_error() ? $res->as_error() : $res->get_data();
	}

	/**
	 * @return array
	 */
	public function database_report() {
		return array(
			'counts'   => Cleaner::counts(),
			'autoloaded_bytes' => Autoload::total_bytes(),
		);
	}

	/**
	 * @param array $input { items?: string[], optimize_tables?: bool }.
	 * @return array
	 */
	public function clean_database( $input = array() ) {
		$saved = $this->settings->for_module( 'database' );
		$pick  = isset( $input['items'] ) && is_array( $input['items'] ) ? array_map( 'strval', $input['items'] ) : null;
		$opts  = array();
		foreach ( Cleaner::keys() as $key ) {
			$opts[ $key ] = null === $pick ? ! empty( $saved[ $key ] ) : in_array( $key, $pick, true );
		}
		$optimize = isset( $input['optimize_tables'] ) ? (bool) $input['optimize_tables'] : ! empty( $saved['optimize_tables'] );
		return array(
			'removed'          => Cleaner::clean( $opts ),
			'tables_optimized' => $optimize ? Cleaner::optimize_tables() : 0,
			'left'             => Cleaner::counts(),
		);
	}

	/**
	 * @return array
	 */
	public function reset() {
		// Keep AI access on, or the assistant could not undo its own reset.
		$defaults = SettingsActions::reset( $this->settings, array( 'tools.ai_access' ) );
		return array(
			'reset'      => true,
			'modules_on' => self::active_modules( $defaults ),
			'message'    => __( 'All settings are back to their defaults. Run undo-last-change to get the previous settings back.', 'optimazz' ),
		);
	}

	/**
	 * @param array $input { options: string[] }.
	 * @return array
	 */
	public function disable_autoload( $input = array() ) {
		$names = isset( $input['options'] ) && is_array( $input['options'] ) ? $input['options'] : array();
		$done  = Autoload::disable( $names );
		return array(
			'disabled' => $done,
			'skipped'  => array_values( array_diff( array_map( 'strval', $names ), $done ) ),
			'note'     => __( 'Skipped options are WordPress core options, too small to matter, missing, or already not autoloaded.', 'optimazz' ),
		);
	}

	/**
	 * @return array
	 */
	public function restore_autoload() {
		return array( 'restored' => Autoload::restore() );
	}
}
