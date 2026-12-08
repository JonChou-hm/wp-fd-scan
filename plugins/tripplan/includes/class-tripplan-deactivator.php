<?php
/**
 * Fired during plugin deactivation.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan_Deactivator {

    /**
     * Clean up when the plugin is deactivated.
     *
     * @since    1.0.0
     */
    public static function deactivate() {
        // If needed, we could add cleanup actions here
        // We're not deleting options on deactivation to preserve user settings
    }
}
