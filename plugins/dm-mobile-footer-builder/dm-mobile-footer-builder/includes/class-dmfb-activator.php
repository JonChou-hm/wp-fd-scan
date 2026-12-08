<?php
/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Activator {

    /**
     * Run plugin activation tasks.
     *
     * Sets default settings in wp_options without overwriting existing settings.
     *
     * @return void
     */
    public static function activate(): void {
        // Enforce minimum PHP version during activation
        if (version_compare(PHP_VERSION, DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_PHP_VERSION, '<')) {
            deactivate_plugins(DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_BASENAME);
            wp_die(
                sprintf(
                    /* translators: %s: Required PHP version */
                    esc_html__('Design Matra Mobile Footer Builder requires PHP version %s or higher.', 'dm-mobile-footer-builder'),
                    esc_html(DESIGNMATRA_MOBILE_FOOTER_BUILDER_REQUIRED_PHP_VERSION)
                ),
                esc_html__('Plugin Activation Error', 'dm-mobile-footer-builder'),
                ['back_link' => true]
            );
        }

        // Run migration before adding defaults so existing legacy settings can be adopted.
        if (class_exists('DesignMatra_Mobile_Footer_Builder_Migration')) {
            DesignMatra_Mobile_Footer_Builder_Migration::run_migrations();
        }

        // Ensure canonical defaults exist without overwriting migrated or saved settings.
        add_option(DesignMatra_Mobile_Footer_Builder_Settings::OPTION_KEY, DesignMatra_Mobile_Footer_Builder_Settings::get_defaults(), '', 'yes');

        // Record activation timestamp for upgrade migrations if needed.
        add_option('designmatra_mobile_footer_builder_installed_version', DESIGNMATRA_MOBILE_FOOTER_BUILDER_VERSION, '', 'no');
    }
}
