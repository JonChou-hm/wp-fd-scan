<?php
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class WGBP_Settings {

        public static function init() {
                add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
                // Reschedule cron only after the option is stored. Doing it inside the sanitize
                // callback (with update_option) re-entered sanitize_settings() endlessly.
                add_action( 'update_option_wgbp_settings', array( __CLASS__, 'on_settings_updated' ), 10, 2 );
                add_action( 'add_option_wgbp_settings', array( __CLASS__, 'on_settings_added' ), 10, 2 );
                add_action( 'admin_post_wgbp_check_gemini_models', array( __CLASS__, 'handle_check_gemini_models' ) );
        }

        /**
         * "Check again" link under the Gemini model: ask Google which models the saved key can use.
         */
        public static function handle_check_gemini_models() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( 'Permission denied.', 'webgears-ai-blog-publisher' ) );
                }
                check_admin_referer( 'wgbp_check_gemini_models' );

                $client = new WGBP_Gemini_Client();
                $models = $client->get_available_models( true );

                if ( is_wp_error( $models ) ) {
                        add_settings_error( 'wgbp_settings', 'wgbp_gemini_models', $models->get_error_message(), 'error' );
                } else {
                        $catalog = WGBP_Gemini_Client::get_allowed_models();
                        $usable  = count( array_intersect( $catalog, $models ) );
                        add_settings_error(
                                'wgbp_settings',
                                'wgbp_gemini_models',
                                sprintf(
                                        /* translators: 1: number of usable models, 2: number of models in the list */
                                        __( 'Checked with Google: your key can use %1$d of the %2$d models in the list.', 'webgears-ai-blog-publisher' ),
                                        $usable,
                                        count( $catalog )
                                ),
                                $usable > 0 ? 'success' : 'warning'
                        );
                }
                WGBP_Admin::stash_notices();

                wp_safe_redirect( WGBP_Admin::settings_url( 'ai', 'wgbp-gemini-model' ) );
                exit;
        }

        public static function register_settings() {
                register_setting(
                        'wgbp_settings_group',
                        'wgbp_settings',
                        array( __CLASS__, 'sanitize_settings' )
                );
        }

        /**
         * Sanitize and validate all settings fields.
         *
         * Fields that are not part of the submitted form keep their stored value, so a
         * form that renders only some fields (e.g. when Pro replaces a section) never
         * wipes the others.
         *
         * @param array $input Raw input from the settings form.
         * @return array Sanitized settings.
         */
        public static function sanitize_settings( $input ) {
                $input   = is_array( $input ) ? $input : array();
                $current = get_option( 'wgbp_settings', array() );
                $current = is_array( $current ) ? $current : array();

                $sanitized = $current;

                if ( array_key_exists( 'ai_provider', $input ) || ! isset( $sanitized['ai_provider'] ) ) {
                        $sanitized['ai_provider'] = 'gemini' === sanitize_key( $input['ai_provider'] ?? '' ) ? 'gemini' : 'openai';
                }
                if ( array_key_exists( 'gemini_model', $input ) || ! isset( $sanitized['gemini_model'] ) ) {
                        $sanitized['gemini_model'] = WGBP_Gemini_Client::normalize_model( $input['gemini_model'] ?? '' );
                }

                $text_fields = array(
                        'openai_api_key'   => '',
                        'gemini_api_key'   => '',
                        'unsplash_api_key' => '',
                        'model'            => 'gpt-4o-mini',
                        'default_tags'     => '',
                        'image_source'     => 'unsplash',
                );
                foreach ( $text_fields as $key => $default ) {
                        if ( array_key_exists( $key, $input ) ) {
                                $sanitized[ $key ] = sanitize_text_field( $input[ $key ] );
                        } elseif ( ! isset( $sanitized[ $key ] ) ) {
                                $sanitized[ $key ] = $default;
                        }
                }

                if ( array_key_exists( 'max_tokens', $input ) || ! isset( $sanitized['max_tokens'] ) ) {
                        $sanitized['max_tokens'] = max( 100, min( 32000, intval( $input['max_tokens'] ?? 4000 ) ) );
                }
                if ( array_key_exists( 'temperature', $input ) || ! isset( $sanitized['temperature'] ) ) {
                        $sanitized['temperature'] = max( 0.0, min( 2.0, floatval( $input['temperature'] ?? 0.7 ) ) );
                }
                if ( array_key_exists( 'system_prompt', $input ) || ! isset( $sanitized['system_prompt'] ) ) {
                        $sanitized['system_prompt'] = wp_kses_post( $input['system_prompt'] ?? '' );
                }
                if ( array_key_exists( 'default_category', $input ) || ! isset( $sanitized['default_category'] ) ) {
                        $sanitized['default_category'] = intval( $input['default_category'] ?? 0 );
                }
                if ( array_key_exists( 'schedule_enabled', $input ) || ! isset( $sanitized['schedule_enabled'] ) ) {
                        $sanitized['schedule_enabled'] = isset( $input['schedule_enabled'] ) && 'yes' === $input['schedule_enabled'] ? 'yes' : 'no';
                }

                if ( array_key_exists( 'schedule_hour', $input ) || ! isset( $sanitized['schedule_hour'] ) ) {
                        $sanitized['schedule_hour'] = max( 0, min( 23, intval( $input['schedule_hour'] ?? 9 ) ) );
                }

                $allowed_keyword_modes = array( 'title', 'custom', 'ai' );
                if ( array_key_exists( 'image_keyword_mode', $input ) || ! isset( $sanitized['image_keyword_mode'] ) ) {
                        $raw_mode                        = sanitize_text_field( $input['image_keyword_mode'] ?? 'title' );
                        $sanitized['image_keyword_mode'] = in_array( $raw_mode, $allowed_keyword_modes, true ) ? $raw_mode : 'title';
                }

                $allowed_selection_modes = array( 'random', 'sequential' );
                if ( array_key_exists( 'image_selection_mode', $input ) || ! isset( $sanitized['image_selection_mode'] ) ) {
                        $raw_sel                           = sanitize_text_field( $input['image_selection_mode'] ?? 'random' );
                        $sanitized['image_selection_mode'] = in_array( $raw_sel, $allowed_selection_modes, true ) ? $raw_sel : 'random';
                }

                if ( array_key_exists( 'custom_image_keywords', $input ) || ! isset( $sanitized['custom_image_keywords'] ) ) {
                        $sanitized['custom_image_keywords'] = sanitize_textarea_field( $input['custom_image_keywords'] ?? '' );
                }

                return apply_filters( 'wgbp_sanitize_settings', $sanitized, $input );
        }

        /**
         * Set up or remove the Free daily cron when the "Auto-Scheduling" value changes.
         *
         * @param mixed $old_value Previous option value.
         * @param mixed $new_value New option value.
         */
        public static function on_settings_updated( $old_value, $new_value ) {
                $old      = is_array( $old_value ) ? ( $old_value['schedule_enabled'] ?? 'no' ) : 'no';
                $new      = is_array( $new_value ) ? ( $new_value['schedule_enabled'] ?? 'no' ) : 'no';
                $old_hour = is_array( $old_value ) ? intval( $old_value['schedule_hour'] ?? 9 ) : 9;
                $new_hour = is_array( $new_value ) ? intval( $new_value['schedule_hour'] ?? 9 ) : 9;

                // Only touch the cron when the schedule itself changed (on/off or the hour).
                if ( $old === $new && ( 'yes' !== $new || $old_hour === $new_hour ) ) {
                        return;
                }

                if ( 'yes' !== $new ) {
                        WGBP_Scheduler::teardown_schedule();
                        return;
                }

                // Allow Pro add-on to veto Free cron setup when it manages its own schedule.
                if ( apply_filters( 'wgbp_setup_free_schedule', true, $new_value ) ) {
                        WGBP_Scheduler::setup_schedule();
                }
        }

        /**
         * Same as on_settings_updated() for the very first save, when the option is created.
         *
         * @param string $option Option name.
         * @param mixed  $value  Option value.
         */
        public static function on_settings_added( $option, $value ) {
                self::on_settings_updated( array(), $value );
        }
}
