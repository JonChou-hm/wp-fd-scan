<?php
/**
 * Activation: verify requirements, then install the schema on the affected site(s).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

use Linkastra\BrokenLinkScanner\Database\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles register_activation_hook().
 */
final class Activator {

	/**
	 * Requirements checker.
	 *
	 * @var Requirements
	 */
	private $requirements;

	/**
	 * Constructor.
	 *
	 * @param Requirements|null $requirements Requirements checker.
	 */
	public function __construct( $requirements = null ) {
		$this->requirements = $requirements ? $requirements : new Requirements();
	}

	/**
	 * Activation callback.
	 *
	 * Refuses to activate (and explains why) when requirements are not met,
	 * so the site is never left with a half-working plugin.
	 *
	 * @param bool $network_wide True when network-activated on multisite.
	 * @return void
	 */
	public function activate( $network_wide = false ) {
		if ( ! $this->requirements->met() ) {
			deactivate_plugins( plugin_basename( LINKASTRA_BLS_PLUGIN_FILE ), true, (bool) $network_wide );

			wp_die(
				'<p>' . implode( '</p><p>', array_map( 'esc_html', $this->requirements->errors() ) ) . '</p>',
				esc_html__( 'Plugin could not be activated', 'linkastra-broken-link-scanner' ),
				array( 'back_link' => true )
			);
		}

		Sites::each( array( __CLASS__, 'install_current_site' ), (bool) $network_wide );
	}

	/**
	 * Install the schema and recurring events for the current site.
	 *
	 * @return void
	 */
	public static function install_current_site() {
		( new Installer() )->install();
		Schedules::ensure();
	}
}
