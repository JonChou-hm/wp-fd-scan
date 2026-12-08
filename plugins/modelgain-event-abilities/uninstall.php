<?php
/**
 * Uninstall handler for ModelGain Event Abilities.
 *
 * Add explicit cleanup only when the product contract defines which data is owned by this plugin.
 *
 * @package ModelGainEventAbilities
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'modelgain_event_abilities_settings' );
