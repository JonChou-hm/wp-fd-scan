<?php
/**
 * Main plugin orchestrator singleton.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Plugin', false ) ) {

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Initialize plugin components.
	 */
	private function init() {
		Activator::maybe_upgrade();
		Ajax_Handler::init();
		Admin::init();
	}
}
}
