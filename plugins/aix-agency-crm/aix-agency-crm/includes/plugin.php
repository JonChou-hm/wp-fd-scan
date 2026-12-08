<?php
/**
 * AIX Agency CRM bootstrap: hooks, activation, and class loading.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

clientcrafter_fs()->add_filter( 'plugin_icon', 'clientcrafter_plugin_icon' );

/**
 * Local plugin icon for Freemius connect, pricing, and update screens.
 *
 * @return string Absolute filesystem path to the icon PNG.
 */
function clientcrafter_plugin_icon() {
    return CLIENTCRAFTER_PLUGIN_DIR . 'assets/icon.png';
}

/**
 * Accurate opt-in text: the CRM works without Freemius; AI Copilot connect does not.
 *
 * @return string
 */
function clientcrafter_fs_connect_message() {
    return esc_html__( 'AIX Agency CRM stores your CRM in this WordPress site and works without the Freemius opt-in. The optional opt-in shares your name, email address, and basic site info (site URL, WordPress and PHP versions) with Freemius for your account and AI Copilot credits. The hosted AI Copilot currently verifies sites through this opt-in, so you need it before you can connect in Settings; you can skip now and opt in later from AIX Agency CRM. Nothing is sent to Freemius until you choose Allow & Continue.', 'aix-agency-crm' );
}

/**
 * Whether the current admin screen belongs to AIX Agency CRM.
 *
 * Covers the workspace and the Freemius account, pricing, and contact pages that
 * hang off it (page=clientcrafter, clientcrafter-account, clientcrafter-pricing, ...).
 *
 * @return bool
 */
function clientcrafter_is_own_screen() {
    // Read-only screen check; no state changes, so no nonce is involved.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    return 'clientcrafter' === $page || 0 === strpos( $page, 'clientcrafter-' );
}

/**
 * Show Freemius notices (opt-in reminders, license and account messages) only on
 * AIX Agency CRM's own screens, never on the dashboard or other plugins' pages.
 *
 * @param bool  $show Whether Freemius would show the notice.
 * @param array $msg  Notice data.
 * @return bool
 */
function clientcrafter_fs_show_admin_notice( $show, $msg = array() ) {
    unset( $msg );
    return $show && clientcrafter_is_own_screen();
}

/**
 * Admin notice when PHP is too old.
 */
function clientcrafter_php_version_notice() {
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
        return;
    }
    echo '<div class="notice notice-error"><p>';
    echo esc_html__( 'AIX Agency CRM requires PHP 8.1 or newer.', 'aix-agency-crm' );
    echo '</p></div>';
}

/**
 * Whether another build of this CRM is still installed (shared data must survive uninstall).
 *
 * @return bool
 */
function clientcrafter_other_build_installed() {
    $self = plugin_basename( CLIENTCRAFTER_PLUGIN_FILE );
    foreach ( array( 'aix-agency-crm/aix-agency-crm.php', 'clientcrafter/clientcrafter.php', 'clientcrafter-premium/clientcrafter.php' ) as $basename ) {
        if ( $basename !== $self && file_exists( WP_PLUGIN_DIR . '/' . $basename ) ) {
            return true;
        }
    }
    return false;
}

/**
 * Remove plugin options and tables on uninstall (per site).
 *
 * Honors Settings → "Delete data on uninstall". Always clears scheduled events
 * and revokes the site token when connected.
 */
function clientcrafter_delete_site_data() {
    $token_option = class_exists( 'ClientCrafter_Settings' )
        ? ClientCrafter_Settings::SITE_TOKEN
        : 'clientcrafter_site_token';

    $delete_data = ! class_exists( 'ClientCrafter_Settings' )
        || ClientCrafter_Settings::should_delete_on_uninstall();

    if (
        '' !== (string) get_option( $token_option, '' )
        && class_exists( 'ClientCrafter_Cloud' )
    ) {
        ClientCrafter_Cloud::disconnect();
    }

    clientcrafter_clear_scheduled_events();

    if ( ! $delete_data ) {
        // Keep CRM tables and options so a reinstall can resume; token already revoked above.
        return;
    }

    if ( class_exists( 'ClientCrafter_Settings' ) ) {
        foreach ( ClientCrafter_Settings::deletable_option_names() as $option ) {
            delete_option( $option );
        }
    } else {
        delete_option( $token_option );
    }

    if ( class_exists( 'ClientCrafter_Capabilities' ) ) {
        ClientCrafter_Capabilities::revoke_all_caps();
    }

    if ( class_exists( 'ClientCrafter_Db' ) ) {
        ClientCrafter_Db::drop_tables();
    }
}

/**
 * Uninstall handler (direct hook + Freemius after_uninstall).
 */
function clientcrafter_uninstall() {
    /*
     * WordPress deletes plugin files after this callback; preload Freemius API
     * client while the folder still exists (same pattern as AltTexter).
     */
    if ( defined( 'WP_FS__DIR_SDK' ) && ! class_exists( 'Freemius_Api_WordPress' ) && file_exists( WP_FS__DIR_SDK . '/FreemiusWordPress.php' ) ) {
        require_once WP_FS__DIR_SDK . '/FreemiusWordPress.php';
    }

    if ( clientcrafter_other_build_installed() ) {
        // Switching between builds must not wipe shared CRM data.
        return;
    }

    if ( is_multisite() ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );
        foreach ( $site_ids as $site_id ) {
            switch_to_blog( (int) $site_id );
            clientcrafter_delete_site_data();
            restore_current_blog();
        }
        if ( class_exists( 'ClientCrafter_Settings' ) ) {
            foreach ( ClientCrafter_Settings::deletable_network_option_names() as $option ) {
                delete_site_option( $option );
            }
        }
        return;
    }

    clientcrafter_delete_site_data();
}

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
    add_action( 'admin_notices', 'clientcrafter_php_version_notice' );
    return;
}

register_activation_hook( CLIENTCRAFTER_PLUGIN_FILE, 'clientcrafter_activate' );
register_deactivation_hook( CLIENTCRAFTER_PLUGIN_FILE, 'clientcrafter_deactivate' );
register_uninstall_hook( CLIENTCRAFTER_PLUGIN_FILE, 'clientcrafter_uninstall' );
clientcrafter_fs()->add_action( 'after_uninstall', 'clientcrafter_uninstall' );

/**
 * Activation: schema, defaults, seed pipeline (current site, or every site when network-wide).
 *
 * @param bool $network_wide Whether this is a network activation.
 */
function clientcrafter_activate( $network_wide = false ) {
    require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-db.php';
    require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-settings.php';
    require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-capabilities.php';

    if ( is_multisite() && $network_wide ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );
        foreach ( $site_ids as $site_id ) {
            switch_to_blog( (int) $site_id );
            clientcrafter_activate_site();
            restore_current_blog();
        }
        return;
    }

    clientcrafter_activate_site();
}

/**
 * Install tables and default options for the current blog.
 */
function clientcrafter_activate_site() {
    ClientCrafter_Db::install_tables();
    ClientCrafter_Db::seed_default_pipeline();
    if ( class_exists( 'ClientCrafter_Capabilities' ) ) {
        ClientCrafter_Capabilities::grant_admin_caps();
    }

    $seeds = array(
        ClientCrafter_Settings::SITE_TOKEN            => '',
        ClientCrafter_Settings::API_BASE_URL          => ClientCrafter_Settings::DEFAULT_API_BASE_URL,
        ClientCrafter_Settings::FOCUS_MODE            => '0',
        ClientCrafter_Settings::MONTHLY_USAGE         => array( 'month' => '', 'count' => 0 ),
        ClientCrafter_Settings::DELETE_ON_UNINSTALL   => '1',
        ClientCrafter_Settings::WOO_CAPTURE           => '0',
        ClientCrafter_Settings::SUBMISSION_RETENTION  => 90,
        ClientCrafter_Settings::ONBOARDING_DONE       => '0',
        ClientCrafter_Settings::ROLE_CAPS             => array(),
    );
    foreach ( $seeds as $option => $default ) {
        if ( false === get_option( $option ) ) {
            add_option( $option, $default, '', false );
        }
    }

    clientcrafter_schedule_events();
}

/**
 * Schedule recurring AIX Agency CRM cron events for the current site.
 */
function clientcrafter_schedule_events() {
    $prune = ClientCrafter_Settings::PRUNE_SUBMISSIONS_HOOK;
    if ( ! wp_next_scheduled( $prune ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $prune );
    }
}

/**
 * Clear scheduled events for the current site.
 */
function clientcrafter_clear_scheduled_events() {
    $hook = class_exists( 'ClientCrafter_Settings' )
        ? ClientCrafter_Settings::WEEKLY_DIGEST
        : 'clientcrafter_weekly_digest';
    wp_clear_scheduled_hook( $hook );
    wp_clear_scheduled_hook( ClientCrafter_Settings::PRUNE_SUBMISSIONS_HOOK );
}

/**
 * Stop scheduled work when the plugin is deactivated.
 *
 * @param bool $network_wide Whether this is a network deactivation.
 */
function clientcrafter_deactivate( $network_wide = false ) {
    if ( is_multisite() && $network_wide ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );
        foreach ( $site_ids as $site_id ) {
            switch_to_blog( (int) $site_id );
            clientcrafter_clear_scheduled_events();
            restore_current_blog();
        }
        return;
    }

    clientcrafter_clear_scheduled_events();
}

/**
 * Create or upgrade CRM tables when the stored schema version is behind.
 */
function clientcrafter_maybe_upgrade() {
    $installed = get_option( 'clientcrafter_db_version', '' );
    if ( (string) ClientCrafter_Db::DB_VERSION === (string) $installed ) {
        ClientCrafter_Capabilities::grant_admin_caps();
        clientcrafter_schedule_events();
        return;
    }

    ClientCrafter_Db::install_tables();
    ClientCrafter_Db::seed_default_pipeline();
    ClientCrafter_Capabilities::grant_admin_caps();
    clientcrafter_schedule_events();
}

require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-db.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-settings.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-secrets.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-capabilities.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-access.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-features.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-cloud.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-usage-log.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-system-info.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-custom-fields.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-form-leads.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-csv-import.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/forms/class-clientcrafter-form-registry.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-privacy.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-admin.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-rest.php';
require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-rest-phase1.php';

add_action( ClientCrafter_Settings::PRUNE_SUBMISSIONS_HOOK, array( 'ClientCrafter_Form_Leads', 'prune_old_submissions' ) );

/**
 * Disclose off-site processing in the WordPress privacy guide.
 */
function clientcrafter_register_privacy_policy() {
    if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
        return;
    }

    $content  = '<p>' . esc_html__( 'AIX Agency CRM stores companies, people, deals, tasks, and notes in custom tables in this site\'s WordPress database. That CRM data stays on your site unless you run an AI Copilot action or connect the site.', 'aix-agency-crm' ) . '</p>';
    $content .= '<p>' . esc_html__( 'When you click Connect, the site sends Freemius install and license identifiers and the site address to api.aixplugins.com to obtain a site token stored in WordPress options. AI Copilot actions send only the text needed for that action (for example company name and domain, notes, or follow-up context) to the same API, which forwards it to OpenAI and does not retain the text beyond credit accounting.', 'aix-agency-crm' ) . '</p>';
    $content .= '<p>' . esc_html__( 'If you connect Freemius, Freemius receives the administrator name and email and basic site metadata for your account and AI Copilot credits. Deactivating the plugin keeps CRM data. Uninstall can remove plugin options and tables when “Delete data on uninstall” is enabled in Settings.', 'aix-agency-crm' ) . '</p>';

    wp_add_privacy_policy_content( 'AIX Agency CRM', wp_kses_post( $content ) );
}
add_action( 'admin_init', 'clientcrafter_register_privacy_policy' );

add_filter( 'wp_privacy_personal_data_exporters', array( 'ClientCrafter_Privacy', 'register_exporters' ) );
add_filter( 'wp_privacy_personal_data_erasers', array( 'ClientCrafter_Privacy', 'register_erasers' ) );

/**
 * Boot plugin classes.
 */
function clientcrafter_init_plugin() {
    clientcrafter_maybe_upgrade();
    ClientCrafter_Secrets::migrate_site_token();
    $rest = new ClientCrafter_REST();
    new ClientCrafter_REST_Phase1( $rest );
    ClientCrafter_Form_Registry::boot();

    if ( is_admin() ) {
        new ClientCrafter_Admin();
    }
}
add_action( 'plugins_loaded', 'clientcrafter_init_plugin' );

// Translations: WordPress loads clientcrafter language packs automatically (WP 4.6+), so no load_plugin_textdomain() call.
