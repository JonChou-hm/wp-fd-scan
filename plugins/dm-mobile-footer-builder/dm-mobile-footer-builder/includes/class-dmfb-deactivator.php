<?php
/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Deactivator {

    /**
     * Run plugin deactivation tasks.
     *
     * Clears temporary transients while safely preserving all user settings.
     *
     * @return void
     */
    public static function deactivate(): void {
        delete_transient('designmatra_mobile_footer_builder_cached_svgs');
        delete_transient('dmfb_cached_svgs');
        delete_transient('mfb_cached_svgs');
        delete_transient('designmatra_mobile_footer_builder_active_conditions');
        delete_transient('dmfb_active_conditions');
        delete_transient('mfb_active_conditions');
    }
}
