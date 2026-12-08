<?php
/**
 * Framework kernel. A concrete plugin extends this and declares its identity,
 * requirements, settings, migrations and service providers.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

use Flowvia\AutoPrintPackingSlips\Framework\Admin\Brand;
use Flowvia\AutoPrintPackingSlips\Framework\Admin\Notices;
use Flowvia\AutoPrintPackingSlips\Framework\Database\Migrator;
use Flowvia\AutoPrintPackingSlips\Framework\Jobs\Queue;
use Flowvia\AutoPrintPackingSlips\Framework\Support\Crypto;

defined( 'ABSPATH' ) || exit;

abstract class Plugin {

	public const FRAMEWORK_VERSION = '1.1.0';

	/** @var array<class-string, static> */
	private static array $instances = array();

	protected Container $container;

	/** @var ServiceProvider[]|null */
	private ?array $providers = null;

	private bool $booted = false;

	// ----- Identity - implemented by the concrete plugin.

	/** Absolute path to the main plugin file. */
	abstract public function file(): string;

	abstract public function version(): string;

	/** Human readable name (used in notices). */
	abstract public function name(): string;

	/** Slug, text domain, REST namespace base, upload folder name. e.g. "flowvia-auto-print-packing-slips". */
	abstract public function slug(): string;

	/** Prefix for options, hooks, cron, tables. e.g. "flowvia_example". */
	abstract public function prefix(): string;

	/**
	 * Service provider class names, booted in order.
	 *
	 * @return array<class-string<ServiceProvider>>
	 */
	abstract protected function providers(): array;

	// ----- Optional configuration - override as needed.

	/**
	 * @return array{php?: string, wp?: string, extensions?: string[], plugins?: array<string, string>}
	 */
	protected function requirements(): array {
		return array(
			'php' => '8.1',
			'wp'  => '6.5',
		);
	}

	/** @return array<string, mixed> Default settings values. */
	protected function settings_defaults(): array {
		return array();
	}

	/** @return string[] Setting keys stored encrypted (API keys, secrets). */
	protected function settings_secrets(): array {
		return array();
	}

	/** @return array<class-string<Database\Migration>> */
	protected function migrations(): array {
		return array();
	}

	/** Flowvia website (logo link, footer). */
	public function home_url(): string {
		return 'https://flowvia.dk';
	}

	/** Documentation for this plugin (header, footer, Plugins screen). */
	public function docs_url(): string {
		return 'https://flowvia.dk/docs/' . $this->slug() . '/';
	}

	/** Where users get help. */
	public function support_url(): string {
		return 'https://flowvia.dk/support/';
	}

	/** Capability required for the plugin's admin screens and REST routes. */
	public function capability(): string {
		return 'manage_options';
	}

	// ----- Lifecycle.

	final public static function instance(): static {
		return self::$instances[ static::class ] ??= new static();
	}

	final protected function __construct() {
		$this->container = new Container();
		$this->container->instance( self::class, $this );
		$this->container->instance( static::class, $this );
		$this->register_core_services();
	}

	/** Callback for plugins_loaded. */
	public static function boot(): void {
		static::instance()->run();
	}

	public function run(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$requirements = $this->requirements_checker();
		if ( ! $requirements->met() ) {
			$requirements->show_admin_notice();
			return;
		}


		$this->before_migrate();
		$this->migrator()->maybe_migrate();
		$this->notices()->listen();
		if ( is_admin() ) {
			$this->brand()->register();
		}
		$this->queue()->listen();

		foreach ( $this->provider_instances() as $provider ) {
			$provider->boot();
		}

		/**
		 * Fires when the plugin is fully booted.
		 */
		do_action( 'flowvia_auto_print_packing_slips_booted', $this );
	}

	public static function activate( bool $network_wide = false ): void {
		$plugin       = static::instance();
		$requirements = $plugin->requirements_checker();

		if ( ! $requirements->met() ) {
			deactivate_plugins( plugin_basename( $plugin->file() ) );
			wp_die(
				wp_kses_post( implode( '<br>', $requirements->errors() ) ),
				esc_html( $plugin->name() ),
				array( 'back_link' => true )
			);
		}

		$plugin->before_migrate();
		$plugin->migrator()->migrate();

		foreach ( $plugin->provider_instances() as $provider ) {
			$provider->activate();
		}

		update_option( $plugin->prefix() . '_activated_at', time(), false );
		do_action( 'flowvia_auto_print_packing_slips_activated', $plugin, $network_wide );
	}

	public static function deactivate( bool $network_wide = false ): void {
		$plugin = static::instance();

		foreach ( $plugin->provider_instances() as $provider ) {
			$provider->deactivate();
		}

		$plugin->queue()->clear_all();
		do_action( 'flowvia_auto_print_packing_slips_deactivated', $plugin, $network_wide );
	}

	/**
	 * Called from uninstall.php. Options and scheduled jobs are always removed;
	 * tables and log files only when the "remove_data_on_uninstall" setting is on.
	 */
	/** Runs before the migrations on every load and on activation, e.g. to move data from an older layout. */
	protected function before_migrate(): void {}

	public static function uninstall(): void {
		$plugin = static::instance();

		$plugin->queue()->clear_all();

		if ( $plugin->settings()->get( 'remove_data_on_uninstall' ) ) {
			$plugin->logger()->delete_all();
			$plugin->migrator()->rollback_all();
		}

		$plugin->settings()->delete_all();
		delete_option( $plugin->prefix() . '_activated_at' );
		delete_option( $plugin->migrator()->version_option() );
	}


	// ----- Services.

	protected function register_core_services(): void {
		$c = $this->container;

		$c->singleton( Logger::class, fn() => new Logger( $this->slug(), $this->prefix() ) );
		$c->singleton( Crypto::class, fn() => new Crypto( $this->slug() ) );
		$c->singleton(
			Settings::class,
			fn( Container $c ) => new Settings(
				$this->prefix() . '_settings',
				$this->settings_defaults(),
				$this->settings_secrets(),
				$c->get( Crypto::class )
			)
		);
		$c->singleton( Assets::class, fn() => new Assets( $this->file(), $this->slug(), $this->version() ) );
		$c->singleton( View::class, fn() => new View( $this->path( 'views' ) ) );
		$c->singleton( Notices::class, fn() => new Notices( $this->prefix() ) );
		$c->singleton( Brand::class, fn() => new Brand( $this ) );
		$c->singleton(
			Migrator::class,
			fn( Container $c ) => new Migrator( $this, $this->migrations(), $c->get( Logger::class ) )
		);
		$c->singleton( Queue::class, fn( Container $c ) => new Queue( $this->prefix(), $c->get( Logger::class ) ) );
	}

	/** Resolve a service from the container (class name or custom id). */
	public function get( string $id ): mixed {
		return $this->container->get( $id );
	}

	public function container(): Container {
		return $this->container;
	}

	public function logger(): Logger {
		return $this->get( Logger::class );
	}

	public function settings(): Settings {
		return $this->get( Settings::class );
	}

	public function assets(): Assets {
		return $this->get( Assets::class );
	}

	public function view(): View {
		return $this->get( View::class );
	}

	public function notices(): Notices {
		return $this->get( Notices::class );
	}

	public function brand(): Brand {
		return $this->get( Brand::class );
	}

	public function migrator(): Migrator {
		return $this->get( Migrator::class );
	}

	public function queue(): Queue {
		return $this->get( Queue::class );
	}

	// ----- Helpers.

	public function path( string $relative = '' ): string {
		return plugin_dir_path( $this->file() ) . ltrim( $relative, '/' );
	}

	public function url( string $relative = '' ): string {
		return plugin_dir_url( $this->file() ) . ltrim( $relative, '/' );
	}

	public function basename(): string {
		return plugin_basename( $this->file() );
	}

	/** Prefixes a hook/option/key: hook( 'import_done' ) => "{prefix}_import_done". */
	public function hook( string $name ): string {
		return $this->prefix() . '_' . $name;
	}

	public function rest_namespace(): string {
		return $this->slug() . '/v1';
	}

	public function is_debug(): bool {
		return ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || 'local' === wp_get_environment_type();
	}

	protected function requirements_checker(): Requirements {
		return new Requirements( $this->name(), $this->requirements() );
	}

	/** @return ServiceProvider[] */
	private function provider_instances(): array {
		if ( null === $this->providers ) {
			$this->providers = array();
			foreach ( $this->providers() as $class ) {
				$provider = new $class( $this );
				$provider->register();
				$this->providers[] = $provider;
			}
		}
		return $this->providers;
	}
}
