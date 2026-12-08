<?php
/**
 * Main plugin service.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-settings.php';
require_once __DIR__ . '/class-tecprovider.php';
require_once __DIR__ . '/class-eventservice.php';
require_once __DIR__ . '/class-abilities.php';
require_once __DIR__ . '/class-admin.php';

/**
 * Main plugin coordinator.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Provider adapter.
	 *
	 * @var TecProvider
	 */
	private $provider;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Canonical event service.
	 *
	 * @var EventService
	 */
	private $service;

	/**
	 * Ability registry.
	 *
	 * @var Abilities
	 */
	private $abilities;

	/**
	 * Admin UI.
	 *
	 * @var Admin
	 */
	private $admin;

	/**
	 * Get the plugin instance.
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
	 * Register plugin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->provider  = new TecProvider();
		$this->settings  = new Settings();
		$this->service   = new EventService( $this->provider );
		$this->abilities = new Abilities( $this->service, $this->settings );
		$this->admin     = new Admin( $this->settings, $this->provider );

		$this->abilities->register_hooks();
		$this->admin->register_hooks();
	}

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {}
}
