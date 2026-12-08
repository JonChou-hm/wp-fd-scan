<?php
/**
 * The main DB updater file.
 *
 * @since        1.0.1
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/admin
 * @author     ShapedPlugin<support@shapedplugin.com>
 */

namespace ShapedPlugin\SmartSwatches\Admin;

// Don't call the file directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DBUpdates
 */
class DBUpdates {

	/**
	 * DB updates that need to be run
	 *
	 * @var array
	 */
	private static $updates = array(
		'1.0.1' => 'updates/update-1.0.1.php',
	);

	/**
	 * Binding all events
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function __construct() {
		// SmartSwatches::run() calls do_updates() itself, before anything reads the settings.
	}

	/**
	 * Check if need any update
	 *
	 * @since 1.2.0
	 *
	 * @return boolean
	 */
	public function is_needs_update() {
		$installed_version = get_option( 'smart_swatches_version' );
		$first_version     = get_option( 'smart_swatches_first_version' );
		$activation_date   = get_option( 'smart_swatches_activation_date' );

		if ( false === $installed_version ) {
			$ssp_settings = get_option( 'smart_swatches_ssp_settings' );
			if ( ! empty( $ssp_settings['swatch_font_size'] ) ) {
				update_option( 'smart_swatches_version', '1.0.0' );
				update_option( 'smart_swatches_db_version', '1.0.0' );
			} else {
				update_option( 'smart_swatches_version', SMART_SWATCHES_VERSION );
				update_option( 'smart_swatches_db_version', SMART_SWATCHES_VERSION );
			}
		}
		if ( false === $first_version ) {
			update_option( 'smart_swatches_first_version', SMART_SWATCHES_VERSION );
		}
		if ( false === $activation_date ) {
			update_option( 'smart_swatches_activation_date', time() );
		}

		if ( version_compare( $installed_version, SMART_SWATCHES_VERSION, '<' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Do updates.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function do_updates() {
		$this->perform_updates();
	}

	/**
	 * Perform all updates.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function perform_updates() {
		if ( ! $this->is_needs_update() ) {
			return;
		}

		$installed_version = get_option( 'smart_swatches_version' );

		foreach ( self::$updates as $version => $path ) {
			if ( version_compare( $installed_version, $version, '<' ) ) {
				include __DIR__ . '/' . $path;
				update_option( 'smart_swatches_version', $version );
			}
		}
		update_option( 'smart_swatches_version', SMART_SWATCHES_VERSION );
	}
}
