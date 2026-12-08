<?php
/**
 * AjaxPress Default Options.
 *
 * @package AjaxPress
 * @since 2.0.0
 */
// Namespace.
namespace AjaxPress;

// Exit if access directly.
defined( 'ABSPATH' ) || die( 'Uhu, we don\'t do this here' );

if ( ! class_exists( __NAMESPACE__ . '\Options' ) ) {
	/**
	 * AjaxPress Default Options.
	 */
	class Options extends \AjaxPress\Base {

        /**
         * Register actions.
         */
        public function actions() {
            add_action( 'added_option', array( $this, 'flush_cache' ) );
            add_action( 'updated_option', array( $this, 'flush_cache' ) );
            add_action( 'deleted_option', array( $this, 'flush_cache' ) );
        }

        /**
         * Forget the cached settings read when one of this plugin's options changes.
         *
         * @param string $option Option name.
         * @return void
         */
        public function flush_cache( $option ) {
            if ( 0 === strpos( (string) $option, AJAXPRESS_PREFIX ) ) {
                wp_cache_delete( 'all', 'ajaxpress_settings' );
            }
        }

        /**
         * Default settings.
         *
         * @return array
         */
        public function get_default_settings() {
            // Pro settings are added by AjaxPress Pro (or, until 2.4.4, the
            // bundled copy in includes/legacy-pro) through the filter below.
            $options = array(
                // Basic Controls.
                'enable_navigation' => true,
                'disable_for_admins' => false,
                'bypass_auth_forms' => false,

                // Advanced.
                'ignore_links' => '',

                // Loader type (progressbar, spinner, none)
                'loader_type' => 'progressbar',

                // Pre-2.3 loader switches, kept for migrate_legacy_settings().
                'progressbar' => true,
                'loader' => false,

                // Scroll behavior.
                'scroll_to_top' => true,

                // Custom CSS.
                'custom_css' => '',

                // Cloudflare Cache settings.
                //
                // Only the exclusion settings are user-facing. Edge TTL,
                // bypass patterns and bypass cookies are tuning knobs that
                // the defaults get right for almost everyone, so they are
                // controlled through the ajaxpress_cf_* filters instead of
                // cluttering the screen. The second cache layer and
                // keeping pages fresh are simply always on.
                'cf_exclude_urls' => '',
                // Post IDs, and "taxonomy:term_id" refs, chosen in the UI.
                'cf_exclude_posts' => array(),
                'cf_exclude_terms' => array(),
                // Built-in screens (home, search, archives) - "special:key".
                'cf_exclude_special' => array(),
            );

            return apply_filters( 'ajaxpress_default_options', $options );
        }

        /**
         * Get settings.
         *
         * @param bool $public Whether the settings are about to be used on the
         *                     site (not edited). Runs ajaxpress_public_settings,
         *                     where Pro settings fall back to their defaults
         *                     without a license.
         * @return array
         */
        public function get_settings( $public = false ) {
            global $wpdb;

            $defaults = $this->get_default_settings();

            if ( empty( $defaults ) ) {
                return array();
            }

            // Fetch all ajaxpress options in a single query, once per request.
            // Reading ~60 options one by one would cost a query each on sites
            // where they are not autoloaded; the cache group is flushed on save.
            // Per request only: never persisted to an external object cache,
            // and dropped whenever an ajaxpress_ option changes (see actions()).
            wp_cache_add_non_persistent_groups( 'ajaxpress_settings' );
            $results = wp_cache_get( 'all', 'ajaxpress_settings' );
            if ( false === $results ) {
                $prefix = $wpdb->esc_like( AJAXPRESS_PREFIX ) . '%';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One prepared read of this plugin's own options; cached right below.
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
                        $prefix
                    ),
                    ARRAY_A
                );
                wp_cache_set( 'all', $results, 'ajaxpress_settings' );
            }

            // Build options array from query results.
            $options_from_db = array();
            if ( ! empty( $results ) ) {
                foreach ( $results as $row ) {
                    $option_name = str_replace( AJAXPRESS_PREFIX, '', $row['option_name'] );
                    $options_from_db[ $option_name ] = maybe_unserialize( $row['option_value'] );
                }
            }

            // Run v2.3.0 migration if needed.
            $migrated_version = get_option( 'ajaxpress_migrated_version', '0' );
            if ( version_compare( $migrated_version, '2.3.0', '<' ) ) {
                $migrated_values = $this->run_migration_230( $options_from_db );
                $options_from_db = array_merge( $options_from_db, $migrated_values );
                update_option( 'ajaxpress_migrated_version', '2.3.0' );
            }

            // Merge with defaults (use DB values if exist, otherwise use defaults).
            $settings = array();
            foreach ( $defaults as $name => $default_value ) {
                $settings[ $name ] = isset( $options_from_db[ $name ] ) ? $options_from_db[ $name ] : $default_value;
            }

            // Migrate legacy settings.
            $settings = $this->migrate_legacy_settings( $settings, $options_from_db );

            /**
             * Filters the stored settings, merged over their defaults.
             *
             * @param array $settings        Settings.
             * @param array $options_from_db Raw ajaxpress_* options from the database.
             */
            $settings = apply_filters( 'ajaxpress_settings', $settings, $options_from_db );

            if ( $public ) {
                /**
                 * Filters the settings about to be used on the site.
                 *
                 * @param array $settings Settings.
                 */
                $settings = apply_filters( 'ajaxpress_public_settings', $settings );
            }

            return $settings;
        }

        /**
         * Migrate legacy settings for backward compatibility.
         *
         * @param array $settings Current settings.
         * @param array $options_from_db Raw options from database.
         * @return array Migrated settings.
         */
        protected function migrate_legacy_settings( $settings, $options_from_db ) {
            // Migrate loader_type from legacy progressbar/loader booleans.
            // Only migrate if loader_type was never explicitly set by user.
            if ( ! isset( $options_from_db['loader_type'] ) ) {
                $progressbar_enabled = wp_validate_boolean( isset( $settings['progressbar'] ) ? $settings['progressbar'] : true );
                $loader_enabled      = wp_validate_boolean( isset( $settings['loader'] ) ? $settings['loader'] : false );

                if ( $progressbar_enabled ) {
                    $settings['loader_type'] = 'progressbar';
                } elseif ( $loader_enabled ) {
                    $settings['loader_type'] = 'spinner';
                } else {
                    $settings['loader_type'] = 'none';
                }
            }

            // Migrate disable_logged_in_users → disable_for_admins.
            if ( isset( $options_from_db['disable_logged_in_users'] ) && ! isset( $options_from_db['disable_for_admins'] ) ) {
                $settings['disable_for_admins'] = wp_validate_boolean( $options_from_db['disable_logged_in_users'] );
            }

            return $settings;
        }

        /**
         * Run migration for v2.3.0 (iframe-based SPA).
         *
         * @param array $options_from_db Raw options from database.
         * @return array Migrated values to merge back.
         */
        protected function run_migration_230( $options_from_db ) {
            $migrated = array();

            // 1. Migrate disable_logged_in_users → disable_for_admins.
            if ( isset( $options_from_db['disable_logged_in_users'] ) ) {
                $old_value = wp_validate_boolean( $options_from_db['disable_logged_in_users'] );
                if ( $old_value && ! isset( $options_from_db['disable_for_admins'] ) ) {
                    update_option( AJAXPRESS_PREFIX . 'disable_for_admins', true );
                    $migrated['disable_for_admins'] = true;
                }
            }

            // 2. Migrate loader_image_position → loader_layout.
            if ( isset( $options_from_db['loader_image_position'] ) && ! isset( $options_from_db['loader_layout'] ) ) {
                $position_map = array(
                    'left'   => 'icon_left',
                    'right'  => 'icon_right',
                    'top'    => 'icon_top',
                    'bottom' => 'icon_bottom',
                );
                $old_position = $options_from_db['loader_image_position'];
                $new_layout   = isset( $position_map[ $old_position ] ) ? $position_map[ $old_position ] : 'icon_left';
                update_option( AJAXPRESS_PREFIX . 'loader_layout', $new_layout );
                $migrated['loader_layout'] = $new_layout;
            }

            // 3. Cleanup removed options.
            $removed_keys = array(
                'enable_comments',
                'enable_search',
                'enable_live_search',
                'enable_forms',
                'forms_mode',
                'ignore_forms',
                'include_forms',
                'prevent_reloads',
                'prevent_reloads_title',
                'prevent_reloads_message',
                'prevent_reloads_cancel',
                'prevent_reloads_confirm',
                'disable_for_mobile',
                'disable_logged_in_users',
                'target',
                'loader_image_position',
                'content_animation_delay',
                'content_animation_duration_custom',
                'reduce_motion',
                'enhanced_focus',
                'execute_script_before_loading',
                'execute_script_when_loading_started',
                'execute_script_after_loaded',
                'reinit_scripts',
                'reinit_scripts_exclude',
            );

            foreach ( $removed_keys as $key ) {
                delete_option( AJAXPRESS_PREFIX . $key );
            }

            return $migrated;
        }

        /**
         * Update settings.
         *
         * @param $new_settings New settings Array.
         * @return bool
         */
        public function update_settings( $new_settings = array() ) {
            $defaults     = $this->get_default_settings();
            $default_keys = array_keys( $defaults );

            if ( empty( $default_keys ) ) {
                return false;
            }

            // Every value is cleaned by its type; invalid ones fall back to the default.
            $new_settings = Settings_Sanitizer::sanitize( $new_settings, $defaults );

            foreach ( $default_keys as $name ) {
                // Only what was sent. A key left out keeps its stored value
                // instead of being overwritten with null.
                if ( ! is_array( $new_settings ) || ! array_key_exists( $name, $new_settings ) ) {
                    continue;
                }
                update_option( AJAXPRESS_PREFIX . $name, $new_settings[ $name ] );
            }

            wp_cache_delete( 'all', 'ajaxpress_settings' );

            return true;
        }
	}

	Options::start();
}
