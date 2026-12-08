<?php
declare( strict_types=1 );

namespace WatchTheDot\VisitNotifications\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the stored version number up to date, ready for data migrations between versions.
 */
class DataMigrator {
	/**
	 * The main plugin object.
	 *
	 * @var \WatchTheDot\VisitNotifications\VisitNotifications
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param \WatchTheDot\VisitNotifications\VisitNotifications $plugin The main plugin object.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		register_activation_hook( $plugin->get_filename(), [ $this, 'check_versions' ] );
		add_action( 'init', [ $this, 'check_versions' ], 1 );
	}

	/**
	 * Store the running version.
	 */
	public function check_versions() {
		$name = $this->plugin::TOKEN . '_version';

		if ( get_option( $name, '' ) === $this->plugin::VERSION ) {
			return;
		}

		update_option( $name, $this->plugin::VERSION );
	}
}
