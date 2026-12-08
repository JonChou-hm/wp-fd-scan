<?php
/**
 * Main plugin orchestrator (singleton).
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Admin\Admin;
use Optimazz\Admin\AdminBar;
use Optimazz\Admin\CacheConflictNotice;
use Optimazz\Admin\NetworkRestController;
use Optimazz\Admin\RestController;
use Optimazz\Modules\Cache\CacheModule;
use Optimazz\Modules\Cdn\CdnModule;
use Optimazz\Modules\Css\CssModule;
use Optimazz\Modules\Database\DatabaseModule;
use Optimazz\Modules\Fonts\FontsModule;
use Optimazz\Modules\Heartbeat\HeartbeatModule;
use Optimazz\Modules\Html\HtmlModule;
use Optimazz\Modules\Js\JsModule;
use Optimazz\Modules\Media\MediaModule;
use Optimazz\Modules\Tweaks\TweaksModule;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @var ModuleLoader
	 */
	private $loader;

	/**
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings = new Settings();
		$this->loader   = new ModuleLoader( new License() );
	}

	/**
	 * Expose the settings store (used by Admin / REST).
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Expose the module loader.
	 *
	 * @return ModuleLoader
	 */
	public function modules() {
		return $this->loader;
	}

	/**
	 * Register modules, boot enabled ones, and wire admin/REST.
	 *
	 * @return void
	 */
	public function boot() {
		$this->loader->add( new CacheModule( $this->settings ) );
		$this->loader->add( new JsModule( $this->settings ) );
		$this->loader->add( new CssModule( $this->settings ) );
		$this->loader->add( new HtmlModule( $this->settings ) );
		$this->loader->add( new MediaModule( $this->settings ) );
		$this->loader->add( new DatabaseModule( $this->settings ) );
		$this->loader->add( new HeartbeatModule( $this->settings ) );
		$this->loader->add( new FontsModule( $this->settings ) );
		$this->loader->add( new TweaksModule( $this->settings ) );
		$this->loader->add( new CdnModule( $this->settings ) );

		$this->loader->boot();

		// Update safety guard — the scheduled self-check that auto-enables Safe
		// Mode if a post-update front page renders unstyled.
		Guard::register();
		Network::register(); // Multisite: keep the site map in step with the network.

		// One-time reconciliation after a version change (update). Clears cached
		// HTML left by an older version so pages never load unstyled post-update.
		Lifecycle::maybe_upgrade( $this->settings );

		if ( is_admin() ) {
			( new Admin( $this->settings, $this->loader ) )->register();
			( new CacheConflictNotice( $this->settings ) )->register();
		}

		// Admin bar shows on the front-end too, so register it unconditionally.
		( new AdminBar() )->register();

		( new RestController( $this->settings, $this->loader ) )->register();
		( new NetworkRestController() )->register(); // Multisite: Network Admin → Optimazz.

		// AI assistants (WordPress 6.9+ Abilities API, used by the MCP Adapter).
		( new Abilities( $this->settings ) )->register();

		// WP-CLI: wp optimazz status|purge|preload|settings|safe-mode|network.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\Optimazz\Cli\Command::register();
		}

		// Translations are auto-loaded by WordPress for .org-hosted plugins
		// since WP 4.6, so no explicit load_plugin_textdomain() is needed.
	}
}
