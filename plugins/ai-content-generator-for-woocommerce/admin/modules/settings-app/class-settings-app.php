<?php
/**
 * Settings App – Admin Module
 *
 * WooCommerce > AI Content Generator as a React app (source in app/src,
 * compiled into build/ by `npm run build` in app/).
 *
 * Responsibilities:
 *   - Renders the app container and enqueues the bundle with its boot data:
 *     URLs, nonces, translations, and one "section" per page. Modules add
 *     their own page through the `wtofe_ai_settings_app_sections` filter
 *     (see WTOFE_Settings_App_Sections for the core pages).
 *   - Saves an option group over AJAX. Options keep the sanitize callbacks
 *     they were registered with, since update_option() runs them.
 *   - Keeps the screen to this plugin's own admin notices.
 *   - Asks for a wordpress.org review in the admin footer.
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @subpackage Admin/Modules/SettingsApp
 * @since 1.1.8
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-settings-app-sections.php';

class WTOFE_Settings_App {

    const PAGE_SLUG   = 'wc-ai-content-generator';
    const NONCE       = 'wtofe_settings_app';
    const SUPPORT_URL = 'https://wordpress.org/support/plugin/ai-content-generator-for-woocommerce/#new-topic-0';
    const REVIEW_URL  = 'https://wordpress.org/support/plugin/ai-content-generator-for-woocommerce/reviews/#new-post';

    /** Option groups the app saves, by the key the app uses for them. */
    const GROUPS = array(
        'general' => 'wc_product_image_generator',
        'chatbot' => 'wtofe_chatbot_settings',
    );

    /** @var array|null Per-request cache of get_connector_models(). */
    private static $models = null;

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    /**
     * Registers all admin hooks for this module.
     * Called once from the main plugin class.
     */
    public static function register_hooks() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
        add_filter( 'admin_body_class',      array( __CLASS__, 'add_body_class' ) );
        add_filter( 'admin_footer_text',     array( __CLASS__, 'footer_review_text' ) );

        // Last on in_admin_header, right before the notice hooks fire.
        add_action( 'in_admin_header', array( __CLASS__, 'remove_foreign_notices' ), PHP_INT_MAX );

        add_action( 'wp_ajax_wtofe_save_settings',      array( __CLASS__, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_wtofe_get_settings_state', array( __CLASS__, 'ajax_get_state' ) );

        WTOFE_Settings_App_Sections::register_hooks();
    }

    /** Prints the container the app mounts into. */
    public static function render_page() {
        echo '<div id="wtofe-settings-app" class="wtofe-app"></div>';
    }

    /** @return bool */
    private static function is_settings_screen() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        return $screen && false !== strpos( (string) $screen->id, self::PAGE_SLUG );
    }

    // -------------------------------------------------------------------------
    // Assets
    // -------------------------------------------------------------------------

    /**
     * @param string $hook Current admin page hook suffix.
     */
    public static function enqueue_scripts( $hook ) {
        if ( false === strpos( (string) $hook, self::PAGE_SLUG ) ) {
            return;
        }

        $build_url = WTOFE_AI_PLUGIN_URL . 'admin/modules/settings-app/build/';
        // The readable build with SCRIPT_DEBUG, as core does (see app/vite.config.ts).
        $suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

        // After WordPress's component styles, which the app restyles (app/src/styles/components.css).
        wp_enqueue_style( 'wtofe-settings-app', $build_url . 'settings-app' . $suffix . '.css', array( 'wp-components' ), WTOFE_AI_VERSION );
        // React, the components, translations and requests come from WordPress, not the bundle
        // (app/src/wordpress/react.ts, and WORDPRESS_SCRIPTS in app/vite.config.ts).
        wp_enqueue_script(
            'wtofe-settings-app',
            $build_url . 'settings-app' . $suffix . '.js',
            array( 'react', 'react-dom', 'wp-element', 'wp-components', 'wp-i18n', 'wp-api-fetch' ),
            WTOFE_AI_VERSION,
            true
        );
        // Language-pack translations of the app's strings, loaded into wp.i18n before the app.
        wp_set_script_translations( 'wtofe-settings-app', 'ai-content-generator-for-woocommerce' );

        // JSON rather than wp_localize_script(), which would turn booleans and numbers into strings.
        wp_add_inline_script(
            'wtofe-settings-app',
            'window.wtofeSettingsApp = ' . wp_json_encode( self::get_app_data() ) . ';',
            'before'
        );
    }

    /**
     * @param string $classes
     * @return string
     */
    public static function add_body_class( $classes ) {
        return self::is_settings_screen() ? $classes . ' wtofe-settings-app-page' : $classes;
    }

    /**
     * Replaces the admin footer's "Thank you for creating with WordPress"
     * with a request to rate the plugin on wordpress.org.
     *
     * @param string $text Footer text.
     * @return string
     */
    public static function footer_review_text( $text ) {
        if ( ! self::is_settings_screen() ) {
            return $text;
        }

        $url  = esc_url( self::REVIEW_URL );
        $rate = esc_attr__( 'Give us a 5-star rating!', 'ai-content-generator-for-woocommerce' );

        return sprintf(
            /* translators: 1: plugin name, 2: five stars, 3: "WordPress.org"; both 2 and 3 link to the review form. */
            esc_html__( 'Please rate %1$s %2$s on %3$s to help us spread the word. Thank you from the WebToffee team!', 'ai-content-generator-for-woocommerce' ),
            '<strong>' . esc_html__( 'AI Content Generator', 'ai-content-generator-for-woocommerce' ) . '</strong>',
            sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer" title="%2$s" aria-label="%2$s">&#9733;&#9733;&#9733;&#9733;&#9733;</a>', $url, $rate ),
            sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer" title="%2$s">WordPress.org</a>', $url, $rate )
        );
    }

    // -------------------------------------------------------------------------
    // Data
    // -------------------------------------------------------------------------

    /**
     * Everything the app boots with.
     *
     * @return array
     */
    private static function get_app_data() {
        $data = array_merge(
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( self::NONCE ),
                'urls'    => array(
                    'guide'      => AI_Content_Generator_For_WooCommerce_Helper::get_user_guide_url(),
                    'support'    => self::SUPPORT_URL,
                    'wizard'     => WTOFE_Setup_Wizard::get_url(),
                    'connectors' => admin_url( 'options-connectors.php' ),
                ),
                'locale'  => self::get_locale_data(),
            ),
            self::get_state()
        );

        /**
         * Filters the settings app's boot data, for features outside the
         * pages themselves (e.g. the "Request a feature" dialog).
         *
         * @param array $data
         */
        return apply_filters( 'wtofe_ai_settings_app_data', $data );
    }

    /**
     * The parts that change when settings are saved: available models and
     * the sections (pages) with their current values.
     *
     * @return array{models: array, sections: array}
     */
    public static function get_state() {
        self::$models = null;

        /**
         * Filters the settings app's pages. Each section, keyed by page ID:
         *
         *   'order'  => Nav position.
         *   'group'  => App group key the values save into ('general' | 'chatbot').
         *   'values' => option_name => current value.
         *   'data'   => Read-only data the page needs.
         *
         * The page itself, its title and its strings live in the app
         * (app/src/pages/registry.ts).
         *
         * @param array $sections
         */
        $sections = apply_filters( 'wtofe_ai_settings_app_sections', array() );

        return array(
            'models'   => self::get_models(),
            'sections' => $sections,
        );
    }

    /**
     * get_connector_models(), fetched once per request since several
     * sections need it.
     *
     * @return array{text_generation?: array, image_generation?: array}
     */
    public static function get_models() {
        if ( null === self::$models ) {
            self::$models = AI_Content_Generator_For_WooCommerce_Helper::get_connector_models();
        }
        return self::$models;
    }

    /**
     * The saved model for a model select, or '' when that model isn't on
     * offer any more. Mirrors what the old <select> did: an unlisted value
     * showed (and saved) as "Provider Default".
     *
     * @param string $model       Saved model ID.
     * @param string $capability  'text_generation' or 'image_generation'.
     * @param array  $extra       Extra provider groups listed in the same select.
     * @return string
     */
    public static function selectable_model( $model, $capability = 'text_generation', array $extra = array() ) {
        $model     = (string) $model;
        $providers = self::get_models()[ $capability ] ?? array();

        foreach ( array_merge( array_values( $providers ), $extra ) as $provider ) {
            foreach ( $provider['models'] ?? array() as $entry ) {
                if ( $model === (string) $entry['id'] ) {
                    return $model;
                }
            }
        }

        return '';
    }

    /**
     * Translations the app adds to wp.i18n (app/src/lib/i18n.ts), on top of
     * the language pack's JSON file that wp_set_script_translations() loads
     * (found by the unminified build/settings-app.js, where the strings are
     * extracted from):
     *
     *   - 'plugin': this plugin's .mo catalogue, as the CookieYes admin app
     *     does: strings that lived in PHP before 1.1.8 keep their
     *     translations, and a site's own overrides (Loco Translate and the
     *     like) win. No header, so the JSON file's plural rule stays.
     *   - 'core': strings the app borrows from WordPress itself.
     *
     * @return array{plugin: array, core: array}
     */
    private static function get_locale_data() {
        $plugin = array();

        foreach ( get_translations_for_domain( 'ai-content-generator-for-woocommerce' )->entries as $entry ) {
            // The app looks strings up by plain msgid: no context, no plural forms.
            if ( '' === $entry->singular || $entry->context || $entry->is_plural || empty( $entry->translations[0] ) ) {
                continue;
            }
            $plugin[ $entry->singular ] = array( $entry->translations[0] );
        }

        return array(
            'plugin' => $plugin,
            'core'   => array(
                'Save Changes' => array( __( 'Save Changes' ) ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core string, as on the old settings form.
            ),
        );
    }

    // -------------------------------------------------------------------------
    // AJAX
    // -------------------------------------------------------------------------

    /** AJAX: current state, after a change made outside the form (API key). */
    public static function ajax_get_state() {
        check_ajax_referer( self::NONCE, 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'ai-content-generator-for-woocommerce' ) ) );
        }

        wp_send_json_success( self::get_state() );
    }

    /**
     * AJAX: saves one option group, the way options.php would: same
     * capability check, only options registered to that group, each through
     * update_option() and so through its registered sanitize callback.
     * Replies with the notices those callbacks raised and the fresh state.
     */
    public static function ajax_save_settings() {
        check_ajax_referer( self::NONCE, 'nonce' );

        $group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
        if ( ! isset( self::GROUPS[ $group ] ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown settings group.', 'ai-content-generator-for-woocommerce' ) ) );
        }

        $option_group = self::GROUPS[ $group ];

        /** This filter is documented in wp-admin/options.php */
        $capability = apply_filters( "option_page_capability_{$option_group}", 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied as options.php does.
        if ( ! current_user_can( $capability ) ) {
            wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to manage options for this site.' ) ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core string, as shown by options.php.
        }

        // Each value is sanitized below by its option's registered sanitize_callback.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $values = isset( $_POST['values'] ) ? json_decode( wp_unslash( $_POST['values'] ), true ) : null;
        if ( ! is_array( $values ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not save the settings. Please try again.', 'ai-content-generator-for-woocommerce' ) ) );
        }

        $allowed = array_keys( wp_list_filter( get_registered_settings(), array( 'group' => $option_group ) ) );

        foreach ( array_intersect_key( $values, array_flip( $allowed ) ) as $option => $value ) {
            update_option( $option, $value );
        }

        wp_send_json_success( array(
            'messages' => self::get_save_messages(),
            'state'    => self::get_state(),
        ) );
    }

    /**
     * Turns settings errors raised while saving into toast messages. As on
     * options.php, "Settings saved." only shows when nothing else was raised.
     *
     * @return array[] { type: success|error|warning|info, message: string }
     */
    private static function get_save_messages() {
        $messages = array();

        foreach ( get_settings_errors() as $error ) {
            $type = in_array( $error['type'], array( 'updated', 'success' ), true ) ? 'success' : $error['type'];

            // Sanitize callbacks can run twice for a new option (add_option() after update_option()).
            $messages[ $error['setting'] . '|' . $error['code'] ] = array(
                'type'    => $type,
                'message' => wp_strip_all_tags( $error['message'] ),
            );
        }

        if ( ! $messages ) {
            $messages[] = array(
                'type'    => 'success',
                'message' => __( 'Settings saved.' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core string, as shown by options.php.
            );
        }

        return array_values( $messages );
    }

    // -------------------------------------------------------------------------
    // Notices
    // -------------------------------------------------------------------------

    /**
     * Drops every admin notice callback that isn't defined in this plugin, so
     * the screen shows our notices only. Callbacks are matched by the file
     * they're declared in, which also covers our closures.
     */
    public static function remove_foreign_notices() {
        if ( ! self::is_settings_screen() ) {
            return;
        }

        global $wp_filter;

        foreach ( array( 'user_admin_notices', 'network_admin_notices', 'admin_notices', 'all_admin_notices' ) as $hook ) {
            if ( empty( $wp_filter[ $hook ] ) ) {
                continue;
            }

            foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
                foreach ( $callbacks as $callback ) {
                    if ( ! self::is_own_callback( $callback['function'] ) ) {
                        remove_action( $hook, $callback['function'], $priority );
                    }
                }
            }
        }
    }

    /**
     * Whether a hook callback is declared in this plugin's files.
     *
     * @param callable $callback
     * @return bool
     */
    private static function is_own_callback( $callback ) {
        try {
            if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
                $callback = explode( '::', $callback, 2 );
            }

            if ( is_array( $callback ) ) {
                $reflection = new ReflectionMethod( $callback[0], $callback[1] );
            } elseif ( is_object( $callback ) && ! $callback instanceof Closure ) {
                $reflection = new ReflectionMethod( $callback, '__invoke' );
            } else {
                $reflection = new ReflectionFunction( $callback );
            }
        } catch ( ReflectionException $e ) {
            return false;
        }

        $file = $reflection->getFileName();

        return $file && 0 === strpos( wp_normalize_path( $file ), wp_normalize_path( WTOFE_AI_PLUGIN_DIR ) );
    }
}
