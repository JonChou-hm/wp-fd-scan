<?php
/**
 * Plugin orchestrator.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's components into WordPress.
 */
final class Plugin {

	/**
	 * Capability required to change Receiver settings in wp-admin.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Text domain used for all translatable strings.
	 */
	public const TEXT_DOMAIN = 'kloos-newsroom-sync-receiver';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Use Plugin::instance().
	 */
	private function __construct() {}

	/**
	 * Returns the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( Installer::class, 'maybe_upgrade' ) );
		add_action( Logger::PURGE_HOOK, array( Logger::class, 'purge' ) );

		( new Rest() )->register();
		Admin::register();
	}
}
