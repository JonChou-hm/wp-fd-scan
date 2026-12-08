<?php

/*
Plugin Name: Cloud Maestro - WAF Security Suite for Cloudflare
Plugin URI:  https://5starplugins.com/cloud-maestro-cloudflare-waf-rules/
Description: A plugin to bulk create and manage WAF rules within Cloudflare across multiple accounts.
Version:     1.4.3
Author:      5 Star Plugins
Author URI:  https://5starplugins.com/
License:     GPL v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Requires at least: 6.0
Requires PHP:      7.4
Text Domain: waf-security-suite-for-cloudflare
Domain Path: /languages
Copyright 2026 5 Star Plugins
*/
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Prevent direct access
if ( defined( 'WP_INSTALLING' ) && WP_INSTALLING ) {
    return;
}
global $wafcf_fs;
if ( function_exists( 'wafcf_fs' ) ) {
    wafcf_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'wafcf_fs' ) ) {
        // Create a helper function for easy SDK access.
        function wafcf_fs() {
            global $wafcf_fs;
            if ( !isset( $wafcf_fs ) ) {
                // Include Freemius SDK.
                require_once dirname( __FILE__ ) . '/includes/freemius/start.php';
                $wafcf_fs = fs_dynamic_init( array(
                    'id'               => '18572',
                    'slug'             => 'waf-security-suite-for-cloudflare',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_3529da7a8c6882a9a55d2c5a7f868',
                    'is_premium'       => false,
                    'is_org_compliant' => true,
                    'premium_suffix'   => 'Premium',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'trial'            => array(
                        'days'               => 14,
                        'is_require_payment' => false,
                    ),
                    'has_affiliation'  => 'all',
                    'menu'             => array(
                        'slug' => 'waf-security-suite-for-cf',
                    ),
                    'is_live'          => true,
                ) );
            }
            return $wafcf_fs;
        }

        // Init Freemius.
        wafcf_fs();
        // Load translations after Freemius has initialized.
        add_action( 'init', function () {
            load_plugin_textdomain( 'waf-security-suite-for-cloudflare', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
        } );
        // Signal that SDK was initiated.
        do_action( 'wafcf_fs_loaded' );
    }
}
// Load plugin text domain for translations is handled via the Freemius init hook above.
// Add Settings link on plugins page
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'fivestar_cfwaf_add_settings_link' );
if ( !function_exists( 'fivestar_cfwaf_add_settings_link' ) ) {
    function fivestar_cfwaf_add_settings_link(  $links  ) {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=waf-security-suite-for-cf' ) ) . '">' . __( 'Settings', 'waf-security-suite-for-cloudflare' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

}
// Enqueue admin styles
add_action( 'admin_enqueue_scripts', 'fivestar_cfwaf_enqueue_admin_styles' );
if ( wafcf_fs()->is_not_paying() ) {
    add_action( 'admin_enqueue_scripts', 'fivestar_cfwaf_beacon_header_free' );
    // Add support beacon for free
}
if ( !function_exists( 'fivestar_cfwaf_enqueue_admin_styles' ) ) {
    function fivestar_cfwaf_enqueue_admin_styles(  $hook  ) {
        // Load on both main and submenu pages
        if ( $hook !== 'toplevel_page_waf-security-suite-for-cf' && $hook !== 'cloud-maestro_page_waf-security-suite-for-cf-ip' && $hook !== 'cloud-maestro_page_waf-security-suite-for-cf-dns' && $hook !== 'cloud-maestro_page_waf-security-suite-for-cf-bots' ) {
            return;
        }
        // Get plugin version from header
        $plugin_data = get_file_data( __FILE__, array(
            'Version' => 'Version',
        ) );
        $plugin_version = $plugin_data['Version'];
        // Get CSS file modification timestamp for cache busting
        $css_file = plugin_dir_path( __FILE__ ) . 'assets/css/waf-admin.css';
        $css_timestamp = ( file_exists( $css_file ) ? filemtime( $css_file ) : time() );
        wp_enqueue_style(
            'wafcf-admin-styles',
            plugin_dir_url( __FILE__ ) . 'assets/css/waf-admin.css',
            array(),
            $plugin_version . '-' . $css_timestamp
        );
        $nav_script_file = plugin_dir_path( __FILE__ ) . 'assets/js/waf-admin-nav.js';
        $nav_script_timestamp = ( file_exists( $nav_script_file ) ? filemtime( $nav_script_file ) : time() );
        wp_enqueue_script(
            'wafcf-admin-nav',
            plugin_dir_url( __FILE__ ) . 'assets/js/waf-admin-nav.js',
            array(),
            $plugin_version . '-' . $nav_script_timestamp,
            true
        );
    }

}
// Uninstall cleanup function - hooked to Freemius after_uninstall action
if ( !function_exists( 'wafcf_fs_uninstall_cleanup' ) ) {
    function wafcf_fs_uninstall_cleanup() {
        // Delete all plugin options
        $options_to_delete = array(
            'fivestar_cfwaf_api_key',
            'fivestar_cfwaf_account_id',
            'fivestar_cfwaf_user_agents',
            'fivestar_cfwaf_custom_user_agents',
            'fivestar_cfwaf_custom_allowed_ips',
            'fivestar_cfwaf_cfg_seed'
        );
        foreach ( $options_to_delete as $option ) {
            delete_option( $option );
            // For multisite installations, also delete from each site
            if ( is_multisite() ) {
                delete_site_option( $option );
            }
        }
        // Clear any cached data
        wp_cache_flush();
    }

}
// Hook the uninstall cleanup to Freemius after_uninstall action
wafcf_fs()->add_action( 'after_uninstall', 'wafcf_fs_uninstall_cleanup' );
// Encryption/Decryption functions for secure credential storage
if ( !function_exists( 'fivestar_cfwaf_get_cfg_seed' ) ) {
    function fivestar_cfwaf_get_cfg_seed() {
        $key = get_option( 'fivestar_cfwaf_cfg_seed' );
        if ( !$key ) {
            // Generate a new encryption key
            $key = base64_encode( wp_generate_password( 32, true, true ) );
            update_option( 'fivestar_cfwaf_cfg_seed', $key );
        }
        return base64_decode( $key );
    }

}
if ( !function_exists( 'fivestar_cfwaf_cfg_pack' ) ) {
    function fivestar_cfwaf_cfg_pack(  $data  ) {
        if ( empty( $data ) ) {
            return '';
        }
        $key = fivestar_cfwaf_get_cfg_seed();
        $iv = openssl_random_pseudo_bytes( 16 );
        $encrypted = openssl_encrypt(
            $data,
            'AES-256-CBC',
            $key,
            0,
            $iv
        );
        if ( $encrypted === false ) {
            error_log( 'Failed to encrypt credential data' );
            return $data;
            // Fallback to unencrypted if encryption fails
        }
        return base64_encode( $iv . $encrypted );
    }

}
if ( !function_exists( 'fivestar_cfwaf_cfg_unpack' ) ) {
    function fivestar_cfwaf_cfg_unpack(  $encrypted_data  ) {
        if ( empty( $encrypted_data ) ) {
            return '';
        }
        // Check if data appears to be encrypted (base64 encoded)
        if ( base64_encode( base64_decode( $encrypted_data, true ) ) !== $encrypted_data ) {
            // Data is not base64 encoded, assume it's unencrypted (legacy data)
            return $encrypted_data;
        }
        $key = fivestar_cfwaf_get_cfg_seed();
        $data = base64_decode( $encrypted_data );
        if ( strlen( $data ) < 16 ) {
            // Data too short to contain IV, assume unencrypted
            return $encrypted_data;
        }
        $iv = substr( $data, 0, 16 );
        $encrypted = substr( $data, 16 );
        $decrypted = openssl_decrypt(
            $encrypted,
            'AES-256-CBC',
            $key,
            0,
            $iv
        );
        if ( $decrypted === false ) {
            error_log( 'Failed to decrypt credential data' );
            // Return original data as fallback (might be unencrypted legacy data)
            return $encrypted_data;
        }
        return $decrypted;
    }

}
if ( !function_exists( 'fivestar_cfwaf_cfg_get' ) ) {
    function fivestar_cfwaf_cfg_get(  $option_name  ) {
        $encrypted_value = get_option( $option_name );
        return fivestar_cfwaf_cfg_unpack( $encrypted_value );
    }

}
if ( !function_exists( 'fivestar_cfwaf_cfg_set' ) ) {
    function fivestar_cfwaf_cfg_set(  $option_name, $value  ) {
        $encrypted_value = fivestar_cfwaf_cfg_pack( $value );
        return update_option( $option_name, $encrypted_value );
    }

}
if ( !function_exists( 'fivestar_cfwaf_cfg_del' ) ) {
    function fivestar_cfwaf_cfg_del(  $option_name  ) {
        return delete_option( $option_name );
    }

}
// Queue notices to display inside the plugin page
$fivestar_cfwaf_notices = [];
if ( !function_exists( 'fivestar_cfwaf_add_notice' ) ) {
    function fivestar_cfwaf_add_notice(  $type, $message  ) {
        global $fivestar_cfwaf_notices;
        $fivestar_cfwaf_notices[] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

}
// Add a menu item for the plugin settings page
add_action( 'admin_menu', 'fivestar_cfwaf_ruleset_manager_menu' );
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_menu' ) ) {
    function fivestar_cfwaf_ruleset_manager_menu() {
        global $wafcf_fs;
        if ( current_user_can( 'manage_options' ) ) {
            add_menu_page(
                __( 'Cloud Maestro', 'waf-security-suite-for-cloudflare' ),
                __( 'Cloud Maestro', 'waf-security-suite-for-cloudflare' ),
                'manage_options',
                'waf-security-suite-for-cf',
                'fivestar_cfwaf_ruleset_manager_options_page',
                'dashicons-shield',
                30
            );
            // Add submenu pages
            add_submenu_page(
                'waf-security-suite-for-cf',
                __( 'WAF Rules', 'waf-security-suite-for-cloudflare' ),
                __( 'WAF Rules', 'waf-security-suite-for-cloudflare' ),
                'manage_options',
                'waf-security-suite-for-cf',
                'fivestar_cfwaf_ruleset_manager_options_page'
            );
            // Add "Add Allowed Bots" page for free users only
            if ( $wafcf_fs->is_not_paying() ) {
                add_submenu_page(
                    'waf-security-suite-for-cf',
                    __( 'Add Allowed Bots', 'waf-security-suite-for-cloudflare' ),
                    __( 'Add Allowed Bots', 'waf-security-suite-for-cloudflare' ),
                    'manage_options',
                    'waf-security-suite-for-cf-bots',
                    'fivestar_cfwaf_add_allowed_bots_page'
                );
            }
            add_submenu_page(
                'waf-security-suite-for-cf',
                __( 'DNS Manager', 'waf-security-suite-for-cloudflare' ),
                __( 'DNS Manager', 'waf-security-suite-for-cloudflare' ),
                'manage_options',
                'waf-security-suite-for-cf-dns',
                'fivestar_cfwaf_dns_page'
            );
            add_submenu_page(
                'waf-security-suite-for-cf',
                __( 'IP Rules', 'waf-security-suite-for-cloudflare' ),
                __( 'IP Rules', 'waf-security-suite-for-cloudflare' ),
                'manage_options',
                'waf-security-suite-for-cf-ip',
                'fivestar_cfwaf_ip_page'
            );
        }
    }

}
if ( !function_exists( 'fivestar_cfwaf_render_additional_features_list' ) ) {
    function fivestar_cfwaf_render_additional_features_list() {
        ?>
    <h3><?php 
        esc_html_e( 'Additional Features', 'waf-security-suite-for-cloudflare' );
        ?></h3>
    <ul>
        <li><?php 
        esc_html_e( 'Append to existing Good Bot rules instead of overwriting', 'waf-security-suite-for-cloudflare' );
        ?></li>
        <li><?php 
        esc_html_e( 'Deploy across multiple Cloudflare accounts', 'waf-security-suite-for-cloudflare' );
        ?></li>
        <li><?php 
        esc_html_e( 'Premium tech support', 'waf-security-suite-for-cloudflare' );
        ?></li>
        <li><?php 
        esc_html_e( 'Updates and improvements', 'waf-security-suite-for-cloudflare' );
        ?></li>
    </ul>
    <?php 
    }

}
// Fallback page for free users
if ( !function_exists( 'fivestar_cfwaf_ip_page' ) ) {
    function fivestar_cfwaf_ip_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'waf-security-suite-for-cloudflare' ) );
        }
        global $wafcf_fs;
        // Load admin header template
        include plugin_dir_path( __FILE__ ) . 'includes/admin-header.php';
        ?>
            <div class="wafcf-settings-container">
                <div class="wafcf-settings-column">
                    <div class="wafcf-box">
                        <h2><?php 
        esc_html_e( 'IP Rules (Premium Feature)', 'waf-security-suite-for-cloudflare' );
        ?></h2>
                        <p><?php 
        esc_html_e( 'Manage Cloudflare IP access rules at the account level from your WordPress dashboard.', 'waf-security-suite-for-cloudflare' );
        ?></p>
                        <ul>
                            <li><?php 
        esc_html_e( 'Add or remove IP allow/block rules in bulk', 'waf-security-suite-for-cloudflare' );
        ?></li>
                            <li><?php 
        esc_html_e( 'Resolve and cache hostnames for faster reviews', 'waf-security-suite-for-cloudflare' );
        ?></li>
                            <li><?php 
        esc_html_e( 'Use the same secure API credentials from WAF Rules', 'waf-security-suite-for-cloudflare' );
        ?></li>
                        </ul>
                        <?php 
        fivestar_cfwaf_render_additional_features_list();
        ?>
                        <a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_upgrade_url() );
        ?>" class="wafcf-upgrade-button"><?php 
        esc_html_e( 'Upgrade Now', 'waf-security-suite-for-cloudflare' );
        ?></a>
                        <p class="wafcf-trial-link"><a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_trial_url() );
        ?>"><?php 
        esc_html_e( '14 Day Free Trial - No Credit Card Required', 'waf-security-suite-for-cloudflare' );
        ?></a></p>
                    </div>
                </div>
            </div>
        </div>
        <?php 
    }

}
// Fallback page for free users
if ( !function_exists( 'fivestar_cfwaf_dns_page' ) ) {
    function fivestar_cfwaf_dns_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'waf-security-suite-for-cloudflare' ) );
        }
        global $wafcf_fs;
        // Load admin header template
        include plugin_dir_path( __FILE__ ) . 'includes/admin-header.php';
        ?>
            <div class="wafcf-settings-container">
                <div class="wafcf-settings-column">
                    <div class="wafcf-box">
                        <h2><?php 
        esc_html_e( 'DNS Manager (Premium Feature)', 'waf-security-suite-for-cloudflare' );
        ?></h2>
                        <p><?php 
        esc_html_e( 'Manage DNS A/AAAA/CNAME records across Cloudflare accounts and zones from your WordPress dashboard.', 'waf-security-suite-for-cloudflare' );
        ?></p>
                        <ul>
                            <li><?php 
        esc_html_e( 'Search DNS records by domain, hostname, or value', 'waf-security-suite-for-cloudflare' );
        ?></li>
                            <li><?php 
        esc_html_e( 'Edit individual A, AAAA, and CNAME records', 'waf-security-suite-for-cloudflare' );
        ?></li>
                            <li><?php 
        esc_html_e( 'Bulk update selected records to a new IP or CNAME target', 'waf-security-suite-for-cloudflare' );
        ?></li>
                        </ul>
                        <?php 
        fivestar_cfwaf_render_additional_features_list();
        ?>
                        <a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_upgrade_url() );
        ?>" class="wafcf-upgrade-button"><?php 
        esc_html_e( 'Upgrade Now', 'waf-security-suite-for-cloudflare' );
        ?></a>
                        <p class="wafcf-trial-link"><a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_trial_url() );
        ?>"><?php 
        esc_html_e( '14 Day Free Trial - No Credit Card Required', 'waf-security-suite-for-cloudflare' );
        ?></a></p>
                    </div>
                </div>
            </div>
        </div>
        <?php 
    }

}
// Add Allowed Bots page for free users
if ( !function_exists( 'fivestar_cfwaf_add_allowed_bots_page' ) ) {
    function fivestar_cfwaf_add_allowed_bots_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'waf-security-suite-for-cloudflare' ) );
        }
        global $wafcf_fs;
        // Load admin header template
        include plugin_dir_path( __FILE__ ) . 'includes/admin-header.php';
        ?>
        <div class="wafcf-settings-container">
            <div class="wafcf-settings-column">
                <div class="wafcf-box">
                    <h2><?php 
        esc_html_e( 'Add Allowed Bots (Premium Feature)', 'waf-security-suite-for-cloudflare' );
        ?></h2>
                    <p><?php 
        esc_html_e( 'Customize which user agents and IP addresses bypass your WAF rules. The premium version includes:', 'waf-security-suite-for-cloudflare' );
        ?></p>
                    
                    <p style="margin-top:20px;">
                        <a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_upgrade_url() );
        ?>" class="wafcf-upgrade-button"><?php 
        esc_html_e( 'Upgrade Now', 'waf-security-suite-for-cloudflare' );
        ?></a>
                    </p>
                    <p class="wafcf-trial-link"><a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_trial_url() );
        ?>"><?php 
        esc_html_e( '14 Day Free Trial - No Credit Card Required', 'waf-security-suite-for-cloudflare' );
        ?></a></p>

                    <h3><?php 
        esc_html_e( 'Built-in Services', 'waf-security-suite-for-cloudflare' );
        ?></h3>
                    <ul>
                        <?php 
        // Built-in user agents from premium functions
        $availableAgents = [
            [
                'category' => __( 'Security & Malware Scanners', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'PatchStack',
                        'value' => 'patchstack-ips',
                    ],
                    [
                        'name'  => 'Wordfence/Central',
                        'value' => 'Wordfence',
                    ],
                    [
                        'name'  => 'Sucuri',
                        'value' => 'SucuriScan',
                    ],
                    [
                        'name'  => 'SiteLock',
                        'value' => 'SiteLockSpider',
                    ],
                    [
                        'name'  => 'VirusTotal',
                        'value' => 'virustotal',
                    ]
                ],
            ],
            [
                'category' => __( 'Performance & Image Optimization Services', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'Easy IO EWWW CDN',
                        'value' => 'ExactDN',
                    ],
                    [
                        'name'  => 'EWWW Image Optimizer',
                        'value' => 'ewww',
                    ],
                    [
                        'name'  => 'Cloudflare Image Resizing',
                        'value' => 'Cloudflare-Image-Resizing',
                    ],
                    [
                        'name'  => 'ShortPixel',
                        'value' => 'ShortPixel',
                    ],
                    [
                        'name'  => 'Imagify',
                        'value' => 'Imagify',
                    ],
                    [
                        'name'  => 'TinyPNG',
                        'value' => 'TinyPNG',
                    ]
                ],
            ],
            [
                'category' => __( 'SEO Auditing & Crawlers', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'Screaming Frog',
                        'value' => 'Screaming Frog SEO Spider',
                    ],
                    [
                        'name'  => 'Ahrefs',
                        'value' => 'AhrefsBot',
                    ],
                    [
                        'name'  => 'Semrush',
                        'value' => 'SemrushBot',
                    ],
                    [
                        'name'  => 'SEO PowerSuite',
                        'value' => 'LinkAssistant',
                    ],
                    [
                        'name'  => 'Majestic',
                        'value' => 'MJ12bot',
                    ],
                    [
                        'name'  => 'Moz',
                        'value' => 'rogerbot',
                    ],
                    [
                        'name'  => 'Serpstat',
                        'value' => 'SerpstatBot',
                    ]
                ],
            ],
            [
                'category' => __( 'AI Services', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'GPTBot (OpenAI)',
                        'value' => 'GPTBot',
                    ],
                    [
                        'name'  => 'ChatGPT-User',
                        'value' => 'ChatGPT-User',
                    ],
                    [
                        'name'  => 'ClaudeBot (Anthropic)',
                        'value' => 'ClaudeBot',
                    ],
                    [
                        'name'  => 'Google-Extended (Gemini)',
                        'value' => 'Google-Extended',
                    ],
                    [
                        'name'  => 'CCBot (Common Crawl)',
                        'value' => 'CCBot',
                    ],
                    [
                        'name'  => 'PerplexityBot',
                        'value' => 'PerplexityBot',
                    ],
                    [
                        'name'  => 'YouBot (You.com AI)',
                        'value' => 'YouBot',
                    ]
                ],
            ],
            [
                'category' => __( 'WordPress Management & Monitoring', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'ManageWP',
                        'value' => 'ManageWP',
                    ],
                    [
                        'name'  => 'MainWP',
                        'value' => 'MainWP',
                    ],
                    [
                        'name'  => 'WP Umbrella',
                        'value' => 'WPUmbrella',
                    ],
                    [
                        'name'  => 'WP Remote',
                        'value' => 'WP Remote',
                    ],
                    [
                        'name'  => 'iThemes Security',
                        'value' => 'iThemesSecurity',
                    ],
                    [
                        'name'  => 'InfiniteWP',
                        'value' => 'InfiniteWP',
                    ],
                    [
                        'name'  => 'Jetpack',
                        'value' => 'Jetpack',
                    ],
                    [
                        'name'  => 'PressPanel',
                        'value' => 'PressPanel',
                    ]
                ],
            ],
            [
                'category' => __( 'Website Monitoring & Uptime Services', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'Site24x7 Uptime',
                        'value' => 'Site24x7',
                    ],
                    [
                        'name'  => 'ManageWP Uptime',
                        'value' => 'ManageWP-UptimeMonitoring',
                    ],
                    [
                        'name'  => 'UptimeRobot',
                        'value' => 'UptimeRobot',
                    ],
                    [
                        'name'  => 'Better Uptime',
                        'value' => 'Better Uptime',
                    ],
                    [
                        'name'  => 'Pingdom',
                        'value' => 'Pingdom',
                    ],
                    [
                        'name'  => 'GTmetrix',
                        'value' => 'GTmetrix',
                    ],
                    [
                        'name'  => 'StatusCake',
                        'value' => 'StatusCake',
                    ],
                    [
                        'name'  => 'Uptrends',
                        'value' => 'Uptrends',
                    ],
                    [
                        'name'  => 'Hyperspin',
                        'value' => 'Hyperspin',
                    ],
                    [
                        'name'  => 'NewRelic',
                        'value' => 'NewRelic',
                    ],
                    [
                        'name'  => 'Datadog',
                        'value' => 'Datadog',
                    ],
                    [
                        'name'  => 'Monitis',
                        'value' => 'Monitis',
                    ]
                ],
            ],
            [
                'category' => __( 'Backup & Website Management Services', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'UpdraftPlus',
                        'value' => 'UpdraftPlus',
                    ],
                    [
                        'name'  => 'BackupBuddy',
                        'value' => 'BackupBuddy',
                    ],
                    [
                        'name'  => 'VaultPress',
                        'value' => 'VaultPress',
                    ],
                    [
                        'name'  => 'BlogVault',
                        'value' => 'BlogVault',
                    ],
                    [
                        'name'  => 'WP Time Capsule',
                        'value' => 'WPTC',
                    ],
                    [
                        'name'  => 'WP Vivid Backup',
                        'value' => 'WPVivid',
                    ],
                    [
                        'name'  => 'Duplicator',
                        'value' => 'Duplicator',
                    ],
                    [
                        'name'  => 'All-in-One WP Migration',
                        'value' => 'AllInOneWPMigration',
                    ],
                    [
                        'name'  => 'WP-CLI',
                        'value' => 'wp-cli',
                    ]
                ],
            ],
            [
                'category' => __( 'Link Preview & Archiving Services', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'Facebook Link Preview',
                        'value' => 'facebookexternalhit',
                    ],
                    [
                        'name'  => 'Facebook',
                        'value' => 'meta-externalagent',
                    ],
                    [
                        'name'  => 'Twitter Link Preview',
                        'value' => 'Twitterbot',
                    ],
                    [
                        'name'  => 'LinkedIn Link Preview',
                        'value' => 'LinkedInBot',
                    ],
                    [
                        'name'  => 'Wayback Machine',
                        'value' => 'ia_archiver',
                    ]
                ],
            ],
            [
                'category' => __( 'Site Utilities & Crawlers', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'Google Lighthouse',
                        'value' => 'Lighthouse',
                    ],
                    [
                        'name'  => 'Cloudflare Page Speed Test',
                        'value' => 'CloudflareObservatory',
                    ],
                    [
                        'name'  => 'Wappalyzer',
                        'value' => 'Wappalyzer',
                    ],
                    [
                        'name'  => 'BuiltWith',
                        'value' => 'BuiltWith',
                    ],
                    [
                        'name'  => 'Netcraft',
                        'value' => 'NetcraftSurveyAgent',
                    ],
                    [
                        'name'  => 'W3C Validator',
                        'value' => 'W3C_Validator',
                    ],
                    [
                        'name'  => 'HTML5 Validator',
                        'value' => 'Nu Html Checker',
                    ]
                ],
            ],
            [
                'category' => __( 'Accessibility & Compliance', 'waf-security-suite-for-cloudflare' ),
                'agents'   => [
                    [
                        'name'  => 'UserWay',
                        'value' => 'UserWay/Scanner',
                    ],
                    [
                        'name'  => 'accessiBe',
                        'value' => 'accessiBe',
                    ],
                    [
                        'name'  => 'Accessible Web',
                        'value' => 'AccessibleWebBot',
                    ],
                    [
                        'name'  => 'Siteimprove',
                        'value' => 'SiteimproveBot',
                    ],
                    [
                        'name'  => 'WAVE',
                        'value' => 'WAVE/1.0',
                    ],
                    [
                        'name'  => 'Tenon',
                        'value' => 'Tenon.io',
                    ],
                    [
                        'name'  => 'Silktide',
                        'value' => 'SilktideBot',
                    ],
                    [
                        'name'  => 'AudioEye',
                        'value' => 'AudioEyeBot',
                    ]
                ],
            ]
        ];
        // Display agents by category
        foreach ( $availableAgents as $category_group ) {
            echo '<li style="margin-top:15px;"><strong>' . esc_html( $category_group['category'] ) . ':</strong><ul style="margin-top:8px;">';
            foreach ( $category_group['agents'] as $agent ) {
                echo '<li>' . esc_html( $agent['name'] ) . '</li>';
            }
            echo '</ul></li>';
        }
        ?>
                    </ul>

                    <h3><?php 
        esc_html_e( 'Custom Entries', 'waf-security-suite-for-cloudflare' );
        ?></h3>
                    <ul>
                        <li><?php 
        esc_html_e( 'Add your own custom user agents', 'waf-security-suite-for-cloudflare' );
        ?></li>
                        <li><?php 
        esc_html_e( 'Add your own custom IP addresses', 'waf-security-suite-for-cloudflare' );
        ?></li>
                    </ul>

                    <?php 
        fivestar_cfwaf_render_additional_features_list();
        ?>

                    <p style="margin-top:20px;">
                        <a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_upgrade_url() );
        ?>" class="wafcf-upgrade-button"><?php 
        esc_html_e( 'Upgrade Now', 'waf-security-suite-for-cloudflare' );
        ?></a>
                    </p>
                    <p class="wafcf-trial-link"><a target="_blank" href="<?php 
        echo esc_url( $wafcf_fs->get_trial_url() );
        ?>"><?php 
        esc_html_e( '14 Day Free Trial - No Credit Card Required', 'waf-security-suite-for-cloudflare' );
        ?></a></p>
                </div>
            </div>
        </div>
    </div>
    <?php 
    }

}
add_action( 'admin_notices', 'fivestar_cfwaf_maybe_hide_settings_errors', 0 );
if ( !function_exists( 'fivestar_cfwaf_maybe_hide_settings_errors' ) ) {
    function fivestar_cfwaf_maybe_hide_settings_errors() {
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'waf-security-suite-for-cf' ) {
            remove_action( 'admin_notices', 'settings_errors' );
        }
    }

}
// Display the plugin settings page
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_options_page' ) ) {
    function fivestar_cfwaf_ruleset_manager_options_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have sufficient permissions to access this page.', 'waf-security-suite-for-cloudflare' ) );
        }
        // Load admin header template
        include plugin_dir_path( __FILE__ ) . 'includes/admin-header.php';
        ?>

        <?php 
        global $fivestar_cfwaf_notices;
        if ( !empty( $fivestar_cfwaf_notices ) ) {
            foreach ( $fivestar_cfwaf_notices as $notice ) {
                $type = ( !empty( $notice['type'] ) ? $notice['type'] : 'success' );
                $message = $notice['message'] ?? '';
                echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . wp_kses_post( $message ) . '</p></div>';
            }
        }
        settings_errors();
        ?>

        <div class="wafcf-settings-container">
            <div class="wafcf-settings-column">
                <?php 
        global $wp_settings_sections, $wp_settings_fields, $wafcf_fs;
        $page = 'waf-security-suite-for-cf';
        ?>

                <?php 
        // Check credentials (API Token + Account ID).
        // Should not reveal the domain selection UI until an account has been selected.
        $has_api_key = (bool) fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        $account_id_val = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' );
        $has_account_id = ( $wafcf_fs->can_use_premium_code() && $account_id_val === 'all' ? true : !empty( $account_id_val ) );
        $show_sections = $has_api_key && $has_account_id;
        ?>

                <form method="post" action="">
                    <?php 
        settings_fields( 'fivestar_cfwaf_ruleset_manager_options' );
        ?>
                    
                    <?php 
        ?>

                        <?php 
        if ( $show_sections ) {
            ?>
                        <div class="wafcf-box">
                            <?php 
            // Get account ID for API call. For premium users read selection from URL first (no encrypted save).
            if ( $wafcf_fs->can_use_premium_code() ) {
                $selected_account_id = ( !empty( $_GET['account_id'] ) ? sanitize_text_field( wp_unslash( $_GET['account_id'] ) ) : fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' ) );
            } else {
                $selected_account_id = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' );
            }
            $account_id = ( $wafcf_fs->can_use_premium_code() && ($selected_account_id === 'all' || $selected_account_id === '') ? null : $selected_account_id );
            $zones = fivestar_cfwaf_get_cloudflare_zones( $account_id, fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' ) );
            ?>
                            <?php 
            // Get previously selected domains
            $selected_zones = get_option( 'fivestar_cfwaf_selected_zone_ids', [] );
            ?>
                            <h2><?php 
            _e( 'Now, select Domains to Reset WAF Custom Rules on:', 'waf-security-suite-for-cloudflare' );
            ?></h2>
                            <label>
                            <input type="checkbox" id="select-all-domains">
                            <strong><?php 
            _e( 'Select All', 'waf-security-suite-for-cloudflare' );
            ?></strong>
                            </label><br>
                            <?php 
            foreach ( $zones as $zone ) {
                ?>
                                <label>
                                    <input type="checkbox" name="fivestar_cfwaf_zone_ids[]" value="<?php 
                echo esc_attr( $zone['id'] );
                ?>" class="domain-checkbox" <?php 
                echo ( in_array( $zone['id'], $selected_zones ) ? 'checked' : '' );
                ?>>
                                    <?php 
                echo esc_html( $zone['name'] );
                ?>
                                </label><br>
                            <?php 
            }
            ?>
                            <br/>
                            <?php 
            // Add nonce field for security
            wp_nonce_field( 'fivestar_cfwaf_create_ruleset_action', 'fivestar_cfwaf_create_ruleset_nonce' );
            ?>
                            <input type="submit" class="button button-primary" name="fivestar_cfwaf_create_ruleset" value="<?php 
            _e( 'Create/Overwrite All WAF Rules', 'waf-security-suite-for-cloudflare' );
            ?>">
                            <?php 
            if ( function_exists( 'fivestar_cfwaf_render_append_good_bot_button_premium' ) ) {
                fivestar_cfwaf_render_append_good_bot_button_premium();
            } else {
                echo '<a class="button button-secondary" style="margin-left:8px;" href="' . esc_url( admin_url( 'admin.php?billing_cycle=annual&page=waf-security-suite-for-cf-pricing' ) ) . '">' . esc_html__( 'Upgrade for Append To Existing Good Bot Rule', 'waf-security-suite-for-cloudflare' ) . '</a>';
            }
            ?>
                            <div id="wafcf-waf-progress-log" style="margin-top:12px; margin-bottom:12px; display:none; padding:10px; background:#f8fafc; border:1px solid #d1d5db; border-radius:6px;"></div>
                            <?php 
            // Display zone limit message if present
            $zone_limit_msg = get_transient( 'fivestar_cfwaf_zone_limit_message' );
            if ( $zone_limit_msg ) {
                echo '<p style="color: #d97706; margin: 15px 0; padding: 10px; background: #fef3c7; border-left: 4px solid #d97706;">' . esc_html( $zone_limit_msg ) . '</p>';
            }
            ?>
                        </div>

                        <?php 
            $base_rules = fivestar_cfwaf_get_ruleset_definitions();
            $good_bot_base = '';
            $block_base = ( function_exists( 'fivestar_cfwaf_get_block_expression_base' ) ? fivestar_cfwaf_get_block_expression_base() : '' );
            foreach ( $base_rules as $base_rule ) {
                if ( !empty( $base_rule['key'] ) && $base_rule['key'] === 'good-bots' ) {
                    $good_bot_base = $base_rule['expression'];
                    break;
                }
            }
            $managed_challenge_template = fivestar_cfwaf_get_managed_challenge_expression_template();
            ?>
                        <div class="wafcf-box" id="wafcf-preview-rules" data-good-bot-base="<?php 
            echo esc_attr( $good_bot_base );
            ?>" data-managed-challenge-template="<?php 
            echo esc_attr( $managed_challenge_template );
            ?>" data-block-base="<?php 
            echo esc_attr( $block_base );
            ?>">
                            <h2><?php 
            _e( 'Preview Rules', 'waf-security-suite-for-cloudflare' );
            ?></h2>
                            <p class="description"><?php 
            _e( 'Review the rule expressions that will be applied. Click a rule name to expand.', 'waf-security-suite-for-cloudflare' );
            ?> <a href="https://support.5starplugins.com/hc/670402815/191/waf-rules-filters-to-customize-or-add-to-the-default-rule-expressions?category_id=48" target="_blank"><?php 
            _e( 'Customize rules using expression filters', 'waf-security-suite-for-cloudflare' );
            ?></a></p>
                            <?php 
            // Initialize with empty defaults for free version
            $userAgents = [];
            $customUserAgentsArray = [];
            $customAllowedIpsArray = [];
            $specialIpExpressions = [];
            // Filter out special service identifiers from custom user agents
            $customUserAgentsArray = array_filter( $customUserAgentsArray, function ( $agent ) {
                return $agent !== 'patchstack-ips';
            } );
            $allUserAgents = array_merge( $userAgents, $customUserAgentsArray );
            $userAgentExpressions = array_map( function ( $agent ) {
                $safe_agent = fivestar_cfwaf_escape_expression_value( $agent );
                return "(http.user_agent contains \"{$safe_agent}\")";
            }, $allUserAgents );
            $ipExpressions = [];
            $customIpExpression = fivestar_cfwaf_build_custom_ip_expression( $customAllowedIpsArray );
            if ( $customIpExpression !== '' ) {
                $ipExpressions[] = $customIpExpression;
            }
            $ipExpressions = array_merge( $ipExpressions, $specialIpExpressions );
            $rules_preview = fivestar_cfwaf_get_ruleset_definitions( $userAgentExpressions, $ipExpressions );
            foreach ( $rules_preview as $rule ) {
                $rule_title = $rule['description'];
                $rule_expression = $rule['expression'];
                $rule_key = ( !empty( $rule['key'] ) ? $rule['key'] : '' );
                echo '<details style="margin-bottom:10px;">';
                echo '<summary style="cursor:pointer; font-weight:600;">' . esc_html( $rule_title ) . '</summary>';
                echo '<textarea readonly rows="4" data-rule-key="' . esc_attr( $rule_key ) . '" style="width:100%; margin-top:8px; font-family:monospace;">' . esc_textarea( $rule_expression ) . '</textarea>';
                echo '</details>';
            }
            ?>
                        </div>
                        <script>
                        document.getElementById('select-all-domains').addEventListener('change', function(e) {
                            const checkboxes = document.querySelectorAll('.domain-checkbox');
                            checkboxes.forEach(checkbox => checkbox.checked = e.target.checked);
                        });

                        (function(){
                            const applyBtn  = document.querySelector('input[name="fivestar_cfwaf_create_ruleset"]');
                            const appendBtn = document.querySelector('input[name="fivestar_cfwaf_update_ruleset"]');
                            if(!applyBtn && !appendBtn) return;

                            const ajaxUrl = <?php 
            echo wp_json_encode( admin_url( 'admin-ajax.php' ) );
            ?>;
                            const nonceCreate = <?php 
            echo wp_json_encode( wp_create_nonce( 'fivestar_cfwaf_apply_ruleset' ) );
            ?>;
                            const nonceAppend = <?php 
            echo wp_json_encode( wp_create_nonce( 'fivestar_cfwaf_append_ruleset' ) );
            ?>;
                            const progressBox = document.getElementById('wafcf-waf-progress-log');
                            const zoneNames = <?php 
            echo wp_json_encode( wp_list_pluck( $zones, 'name', 'id' ) );
            ?>;
                            const concurrency = 8;

                            const modal = (function(){
                                const container = document.createElement('div');
                                container.id = 'wafcf-waf-loading-modal';
                                container.setAttribute('aria-live','polite');
                                container.setAttribute('aria-busy','true');
                                container.style.cssText = 'position:fixed;inset:0;display:none;align-items:center;justify-content:center;background:rgba(17,24,39,0.55);z-index:99999;';
                                container.innerHTML = '<div style="min-width:260px;max-width:420px;padding:18px;border-radius:10px;background:#fff;box-shadow:0 8px 20px rgba(0,0,0,.18);text-align:center;"><div style="width:32px;height:32px;margin:0 auto 10px;border:4px solid #dbe4ef;border-top-color:#295a85;border-radius:50%;animation:wafcfWafSpin .9s linear infinite"></div><p id="wafcf-waf-loading-text" style="margin:0;font-weight:600;color:#111827;"></p><p id="wafcf-waf-loading-detail" style="margin:6px 0 0 0;color:#6b7280;font-size:13px;line-height:1.4;"></p></div>';
                                document.body.appendChild(container);
                                const style = document.createElement('style');
                                style.textContent='@keyframes wafcfWafSpin{to{transform:rotate(360deg);}}';
                                document.head.appendChild(style);
                                return container;
                            })();

                            function showModal(message, detail){
                                const text = document.getElementById('wafcf-waf-loading-text');
                                const detailEl = document.getElementById('wafcf-waf-loading-detail');
                                if(text) text.textContent = message || '';
                                if(detailEl) detailEl.textContent = detail || '';
                                modal.style.display = 'flex';
                            }

                            function hideModal(){
                                modal.style.display = 'none';
                            }

                            function logLine(text, type){
                                if(!progressBox) return;
                                progressBox.style.display = 'block';
                                if(!progressBox.dataset.hasHeader){
                                    const header = document.createElement('div');
                                    header.style.display = 'flex';
                                    header.style.alignItems = 'center';
                                    header.style.justifyContent = 'space-between';
                                    header.style.margin = '0 0 8px 0';
                                    header.style.fontWeight = '600';
                                    header.style.color = '#111827';
                                    const title = document.createElement('span');
                                    title.textContent = '<?php 
            echo esc_js( __( 'Results', 'waf-security-suite-for-cloudflare' ) );
            ?>';
                                    const legend = document.createElement('span');
                                    legend.style.fontWeight = '400';
                                    legend.style.color = '#6b7280';
                                    legend.style.fontSize = '12px';
                                    legend.textContent = '<?php 
            echo esc_js( __( '✓ Success  •  ✕ Failed', 'waf-security-suite-for-cloudflare' ) );
            ?>';
                                    header.appendChild(title);
                                    header.appendChild(legend);
                                    progressBox.appendChild(header);
                                    progressBox.dataset.hasHeader = '1';
                                }
                                const p = document.createElement('p');
                                p.textContent = text;
                                p.style.margin = '0 0 6px 0';
                                if(type === 'error') {
                                    p.style.color = '#b91c1c';
                                    p.style.fontWeight = '600';
                                } else if (type === 'success') {
                                    p.style.color = '#0f766e';
                                }
                                progressBox.appendChild(p);
                            }

                            function postZone(zoneId, allZoneIds, mode){
                                const body = new URLSearchParams();
                                body.append('action', mode === 'append' ? 'fivestar_cfwaf_append_ruleset' : 'fivestar_cfwaf_apply_ruleset');
                                body.append('nonce', mode === 'append' ? nonceAppend : nonceCreate);
                                body.append('zone_id', zoneId);
                                allZoneIds.forEach(function(id){ body.append('all_zone_ids[]', id); });

                                const form = applyBtn ? applyBtn.closest('form') : (appendBtn ? appendBtn.closest('form') : null);
                                if (form) {
                                    const formData = new FormData(form);
                                    formData.forEach(function(value, key){
                                        if (key === 'action' || key === 'nonce' || key === 'zone_id') {
                                            return;
                                        }
                                        body.append(key, value);
                                    });
                                }

                                return fetch(ajaxUrl, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                                    body: body.toString()
                                }).then(function(res){ return res.json(); }).catch(function(){
                                    return {success:false, data:{message:'Network error'}};
                                });
                            }

                            function runQueue(zoneIds, mode){
                                if(!zoneIds.length){
                                    alert('<?php 
            echo esc_js( __( 'Please select at least one domain.', 'waf-security-suite-for-cloudflare' ) );
            ?>');
                                    return;
                                }

                                progressBox.innerHTML = '';
                                delete progressBox.dataset.hasHeader;
                            const mainText = mode === 'append'
                                    ? '<?php 
            echo esc_js( __( 'Appending rules...', 'waf-security-suite-for-cloudflare' ) );
            ?>'
                                    : '<?php 
            echo esc_js( __( 'Applying WAF rules...', 'waf-security-suite-for-cloudflare' ) );
            ?>';
                                showModal(mainText,'0/'+zoneIds.length+' <?php 
            echo esc_js( __( 'completed', 'waf-security-suite-for-cloudflare' ) );
            ?>');

                                let active = 0, completed = 0, failed = 0, next = 0;

                                function updateDetail(){
                                    const detail = completed+'/'+zoneIds.length+' <?php 
            echo esc_js( __( 'completed', 'waf-security-suite-for-cloudflare' ) );
            ?>' + (failed ? ' • '+failed+' <?php 
            echo esc_js( __( 'failed', 'waf-security-suite-for-cloudflare' ) );
            ?>' : '');
                                    const main = mode === 'append'
                                        ? '<?php 
            echo esc_js( __( 'Appending rules...', 'waf-security-suite-for-cloudflare' ) );
            ?>'
                                        : '<?php 
            echo esc_js( __( 'Applying WAF rules...', 'waf-security-suite-for-cloudflare' ) );
            ?>';
                                    showModal(main, detail);
                                }

                                function launch(){
                                    while(active < concurrency && next < zoneIds.length){
                                        const zoneId = zoneIds[next++];
                                        active++;
                                        const label = zoneNames[zoneId] || zoneId;
                                        postZone(zoneId, zoneIds, mode).then(function(resp){
                                            if(resp && resp.success){
                                                logLine('✓ '+label, 'success');
                                            } else {
                                                failed++;
                                                const msg = (resp && resp.data && resp.data.message) ? resp.data.message : 'Unknown error';
                                                logLine('✕ '+label+': '+msg, 'error');
                                            }
                                        }).finally(function(){
                                            completed++;
                                            active--;
                                            updateDetail();
                                            if(completed >= zoneIds.length){
                                                hideModal();
                                            } else {
                                                launch();
                                            }
                                        });
                                    }
                                }

                                updateDetail();
                                launch();
                            }

                            if(applyBtn){
                                applyBtn.addEventListener('click', function(e){
                                    e.preventDefault();
                                    const selected = Array.from(document.querySelectorAll('.domain-checkbox:checked')).map(function(cb){ return cb.value; });
                                    runQueue(selected, 'create');
                                });
                            }

                            if(appendBtn){
                                appendBtn.addEventListener('click', function(e){
                                    e.preventDefault();
                                    const selected = Array.from(document.querySelectorAll('.domain-checkbox:checked')).map(function(cb){ return cb.value; });
                                    runQueue(selected, 'append');
                                });
                            }
                        })();
                        </script>
                        <?php 
        }
        ?>
                    
                    <?php 
        // Display API Settings section in its own box
        if ( isset( $wp_settings_sections[$page]['fivestar_cfwaf_ruleset_manager_main'] ) ) {
            echo '<div class="wafcf-box">';
            $section = $wp_settings_sections[$page]['fivestar_cfwaf_ruleset_manager_main'];
            if ( $section['title'] ) {
                echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
            }
            if ( $section['callback'] ) {
                call_user_func( $section['callback'], $section );
            }
            if ( isset( $wp_settings_fields[$page]['fivestar_cfwaf_ruleset_manager_main'] ) ) {
                echo '<table class="form-table" role="presentation">';
                do_settings_fields( $page, 'fivestar_cfwaf_ruleset_manager_main' );
                echo '</table>';
            }
            echo '</div>';
        }
        ?>
                    
                    <?php 
        $expire_duration_value = (int) get_option( 'fivestar_cfwaf_api_settings_expire_duration', 3600 );
        ?>
                    <input type="hidden" name="fivestar_cfwaf_api_settings_expire_duration" value="<?php 
        echo esc_attr( $expire_duration_value );
        ?>" />
                    <input type="submit" class="button button-primary" name="submit" value="<?php 
        _e( 'Save Settings', 'waf-security-suite-for-cloudflare' );
        ?>" formaction="options.php">
                </form>

                <div class="wafcf-box">
                    <h2><?php 
        _e( 'Delete All Settings', 'waf-security-suite-for-cloudflare' );
        ?></h2>
                    <form method="post" action="">
                        <?php 
        wp_nonce_field( 'fivestar_cfwaf_delete_settings_action', 'fivestar_cfwaf_delete_settings_nonce' );
        ?>
                        <?php 
        $expires_at = (int) get_option( 'fivestar_cfwaf_api_settings_expire_at', 0 );
        $expire_durations = fivestar_cfwaf_get_expire_api_settings_durations();
        $expire_duration_value = (int) get_option( 'fivestar_cfwaf_api_settings_expire_duration', 3600 );
        ?>
                        <p>
                            <label for="fivestar_cfwaf_expire_settings_duration"><strong><?php 
        _e( 'Expire API Settings In', 'waf-security-suite-for-cloudflare' );
        ?></strong></label><br />
                            <select name="fivestar_cfwaf_expire_settings_duration" id="fivestar_cfwaf_expire_settings_duration">
                                <option value="0"><?php 
        _e( 'Select a duration', 'waf-security-suite-for-cloudflare' );
        ?></option>
                                <?php 
        foreach ( $expire_durations as $seconds => $label ) {
            ?>
                                    <option value="<?php 
            echo esc_attr( $seconds );
            ?>" <?php 
            selected( (int) $seconds, $expire_duration_value );
            ?>><?php 
            echo esc_html( $label );
            ?></option>
                                <?php 
        }
        ?>
                            </select>
                            <input type="submit" class="button" name="fivestar_cfwaf_set_expire_settings" value="<?php 
        _e( 'Set Expiration', 'waf-security-suite-for-cloudflare' );
        ?>" />
                        </p>
                        <?php 
        $now_utc = current_time( 'timestamp', true );
        ?>
                        <?php 
        if ( $expires_at > $now_utc ) {
            ?>
                            <p class="description">
                                <?php 
            printf( esc_html__( 'Current expiration: %1$s (about %2$s from now).', 'waf-security-suite-for-cloudflare' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires_at ) ), esc_html( human_time_diff( $now_utc, $expires_at ) ) );
            ?>
                            </p>
                        <?php 
        } else {
            ?>
                            <p class="description"><?php 
            _e( 'No active expiration is set.', 'waf-security-suite-for-cloudflare' );
            ?></p>
                        <?php 
        }
        ?>
                        <input type="submit" class="button button-secondary" name="fivestar_cfwaf_delete_settings_submit" value="<?php 
        _e( 'Delete Settings', 'waf-security-suite-for-cloudflare' );
        ?>" onclick="return confirm('<?php 
        echo esc_js( __( 'Are you sure you want to delete all settings? This action cannot be undone.', 'waf-security-suite-for-cloudflare' ) );
        ?>');" />
                    </form>
                </div>

            </div>

            <div class="wafcf-sidebar-column">
                <?php 
        if ( wafcf_fs()->is_not_paying() ) {
            ?>
                <div class="wafcf-upgrade-banner">
                    <div class="wafcf-upgrade-content">
                        <h3><?php 
            esc_html_e( 'Upgrade To Premium Features', 'waf-security-suite-for-cloudflare' );
            ?></h3>
                        <p><?php 
            esc_html_e( 'Unlock enhanced customization and multi-account access:', 'waf-security-suite-for-cloudflare' );
            ?></p>
                        <ul>
                            <li><?php 
            esc_html_e( 'Manage all domains across all accounts', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Manage IP allow/block Rules', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Bulk DNS management', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Easy Good Bot Rule customization', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Built-in list of common user agents', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Add custom user agents', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Add custom IP addresses', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Premium tech support', 'waf-security-suite-for-cloudflare' );
            ?></li>
                            <li><?php 
            esc_html_e( 'Updates and improvements', 'waf-security-suite-for-cloudflare' );
            ?></li>
                        </ul>
                        <a target="_blank" href="<?php 
            echo esc_url( wafcf_fs()->get_upgrade_url() );
            ?>" class="wafcf-upgrade-button"><?php 
            esc_html_e( 'Upgrade Now', 'waf-security-suite-for-cloudflare' );
            ?></a>
                        <p class="wafcf-trial-link"><a target="_blank" href="<?php 
            echo esc_url( wafcf_fs()->get_trial_url() );
            ?>"><?php 
            esc_html_e( '14 Day Free Trial - No Credit Card Required', 'waf-security-suite-for-cloudflare' );
            ?></a></p>
                    </div>
                </div>
                <?php 
        }
        ?>
                
                <div class="wafcf-plugins-banner">
                    <div class="wafcf-plugins-content">
                        <h3><?php 
        esc_html_e( 'Discover more from 5 Star Plugins', 'waf-security-suite-for-cloudflare' );
        ?></h3>
                        <ul>
                            <li><a href="https://5starplugins.com/wordwave-audio-for-wordpress/" target="_blank"><?php 
        esc_html_e( 'New! WordWave - Audio For WordPress', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/pretty-simple-popup-builder/" target="_blank"><?php 
        esc_html_e( 'Pretty Simple Popup', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/products/featured-images-in-rss/" target="_blank"><?php 
        esc_html_e( 'Featured Images In RSS', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/easy-age-verify-v-1-6/" target="_blank"><?php 
        esc_html_e( 'Easy Age Verify', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/marijuana-website-age-verification/" target="_blank"><?php 
        esc_html_e( 'Marijuana Age Verify', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/dynamic-copyright-year/" target="_blank"><?php 
        esc_html_e( 'Dynamic Copyright Year', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/products/freescout-gpt-pro/" target="_blank"><?php 
        esc_html_e( 'FreeScout GPT Pro', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                            <li><a href="https://5starplugins.com/freescout-plus-app/" target="_blank"><?php 
        esc_html_e( 'FreeScout Plus iOS App', 'waf-security-suite-for-cloudflare' );
        ?></a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php 
    }

}
/**
 * Support widget for free users
 */
if ( !function_exists( 'fivestar_cfwaf_beacon_header_free' ) ) {
    function fivestar_cfwaf_beacon_header_free(  $page  ) {
        // Only display on admin pages
        if ( 'toplevel_page_waf-security-suite-for-cf' !== $page ) {
            return;
        }
        $beacon_html = '<script>(function(){function wafcfLoadBeacon(){window.FreeScoutW={s:{"color":"#295a85","position":"br","locale":"en","show_categories":"1","id":3539379351,"category_id":48,"fstr_free":"1"}};(function(d,e,s){if(d.getElementById("freescout-w"))return;a=d.createElement(e);m=d.getElementsByTagName(e)[0];a.async=1;a.id="freescout-w";a.src=s;m.parentNode.insertBefore(a, m)})(document,"script","https://support.presswizards.com/modules/knowledgebase/js/widget.js?v=3666");}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded", wafcfLoadBeacon);}else{wafcfLoadBeacon();}})();</script>';
        echo $beacon_html;
        // phpcs:ignore WordPress.Security.EscapedOutput -- Safe script tag
    }

}
// Custom sanitization callbacks that encrypt credentials
if ( !function_exists( 'fivestar_cfwaf_sanitize_cfg_api_key' ) ) {
    function fivestar_cfwaf_sanitize_cfg_api_key(  $value  ) {
        // Only encrypt non-empty values
        if ( empty( $value ) ) {
            return '';
        }
        // Check if already encrypted (it will be base64-like if encrypted from hidden field)
        if ( base64_encode( base64_decode( $value, true ) ) === $value && strlen( base64_decode( $value, true ) ) > 16 ) {
            // Value appears to be already encrypted, return as-is
            return $value;
        }
        $sanitized = sanitize_text_field( $value );
        return fivestar_cfwaf_cfg_pack( $sanitized );
    }

}
if ( !function_exists( 'fivestar_cfwaf_sanitize_cfg_account_id' ) ) {
    function fivestar_cfwaf_sanitize_cfg_account_id(  $value  ) {
        // Only encrypt non-empty values
        if ( empty( $value ) ) {
            return '';
        }
        // Check if already encrypted (it will be base64-like if encrypted from hidden field)
        if ( base64_encode( base64_decode( $value, true ) ) === $value && strlen( base64_decode( $value, true ) ) > 16 ) {
            // Value appears to be already encrypted, return as-is
            return $value;
        }
        $sanitized = sanitize_text_field( $value );
        return fivestar_cfwaf_cfg_pack( $sanitized );
    }

}
// Helper function to get authentication headers
if ( !function_exists( 'fivestar_cfwaf_get_auth_headers' ) ) {
    function fivestar_cfwaf_get_auth_headers() {
        $headers = array('Content-Type: application/json');
        $api_token = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        if ( $api_token ) {
            $headers[] = 'Authorization: Bearer ' . $api_token;
        }
        return $headers;
    }

}
// Register and define the plugin settings
add_action( 'admin_init', 'fivestar_cfwaf_ruleset_manager_settings' );
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_settings' ) ) {
    function fivestar_cfwaf_ruleset_manager_settings() {
        global $wafcf_fs;
        register_setting( 'fivestar_cfwaf_ruleset_manager_options', 'fivestar_cfwaf_api_key', 'fivestar_cfwaf_sanitize_cfg_api_key' );
        register_setting( 'fivestar_cfwaf_ruleset_manager_options', 'fivestar_cfwaf_account_id', 'fivestar_cfwaf_sanitize_cfg_account_id' );
        register_setting( 'fivestar_cfwaf_ruleset_manager_options', 'fivestar_cfwaf_api_settings_expire_duration', 'fivestar_cfwaf_sanitize_expire_settings_duration' );
        add_settings_section(
            'fivestar_cfwaf_ruleset_manager_main',
            __( 'Cloudflare WAF Rules and API Settings', 'waf-security-suite-for-cloudflare' ),
            'fivestar_cfwaf_ruleset_manager_section_text',
            'waf-security-suite-for-cf'
        );
        add_settings_field(
            'fivestar_cfwaf_api_key',
            __( 'API Token', 'waf-security-suite-for-cloudflare' ),
            'fivestar_cfwaf_ruleset_manager_field_api_key',
            'waf-security-suite-for-cf',
            'fivestar_cfwaf_ruleset_manager_main'
        );
        // Account ID is required for API Token method
        add_settings_field(
            'fivestar_cfwaf_account_id',
            __( 'Account ID', 'waf-security-suite-for-cloudflare' ),
            'fivestar_cfwaf_ruleset_manager_field_account_id',
            'waf-security-suite-for-cf',
            'fivestar_cfwaf_ruleset_manager_main'
        );
    }

}
add_action( 'admin_init', 'fivestar_cfwaf_handle_delete_settings' );
if ( !function_exists( 'fivestar_cfwaf_handle_delete_settings' ) ) {
    function fivestar_cfwaf_handle_delete_settings() {
        if ( isset( $_POST['fivestar_cfwaf_delete_settings_submit'] ) && check_admin_referer( 'fivestar_cfwaf_delete_settings_action', 'fivestar_cfwaf_delete_settings_nonce' ) ) {
            delete_option( 'fivestar_cfwaf_api_key' );
            delete_option( 'fivestar_cfwaf_account_id' );
            delete_option( 'fivestar_cfwaf_api_settings_expire_at' );
            delete_transient( 'fivestar_cfwaf_api_settings_expire' );
            fivestar_cfwaf_add_notice( 'success', __( 'Cloudflare API settings have been permanently deleted.', 'waf-security-suite-for-cloudflare' ) );
        }
        if ( isset( $_POST['fivestar_cfwaf_set_expire_settings'] ) && check_admin_referer( 'fivestar_cfwaf_delete_settings_action', 'fivestar_cfwaf_delete_settings_nonce' ) ) {
            $duration = ( isset( $_POST['fivestar_cfwaf_expire_settings_duration'] ) ? absint( $_POST['fivestar_cfwaf_expire_settings_duration'] ) : 0 );
            $durations = fivestar_cfwaf_get_expire_api_settings_durations();
            if ( $duration > 0 && array_key_exists( (string) $duration, $durations ) ) {
                update_option( 'fivestar_cfwaf_api_settings_expire_duration', $duration );
                fivestar_cfwaf_refresh_api_settings_expiration( $duration );
                fivestar_cfwaf_add_notice( 'success', sprintf( __( 'API settings will expire in %s.', 'waf-security-suite-for-cloudflare' ), $durations[(string) $duration] ) );
            } else {
                fivestar_cfwaf_add_notice( 'error', __( 'Please select a valid expiration time.', 'waf-security-suite-for-cloudflare' ) );
            }
        }
    }

}
add_action( 'admin_init', 'fivestar_cfwaf_refresh_api_settings_expiration_on_save' );
if ( !function_exists( 'fivestar_cfwaf_refresh_api_settings_expiration_on_save' ) ) {
    function fivestar_cfwaf_refresh_api_settings_expiration_on_save() {
        if ( empty( $_POST['option_page'] ) || $_POST['option_page'] !== 'fivestar_cfwaf_ruleset_manager_options' ) {
            return;
        }
        if ( !check_admin_referer( 'fivestar_cfwaf_ruleset_manager_options-options' ) ) {
            return;
        }
        if ( empty( $_POST['fivestar_cfwaf_api_key'] ) ) {
            return;
        }
        fivestar_cfwaf_refresh_api_settings_expiration();
    }

}
add_action( 'init', 'fivestar_cfwaf_maybe_expire_api_settings' );
if ( !function_exists( 'fivestar_cfwaf_maybe_expire_api_settings' ) ) {
    function fivestar_cfwaf_maybe_expire_api_settings() {
        $expires_at = (int) get_option( 'fivestar_cfwaf_api_settings_expire_at', 0 );
        if ( $expires_at <= 0 ) {
            return;
        }
        $transient_alive = get_transient( 'fivestar_cfwaf_api_settings_expire' );
        if ( !$transient_alive || current_time( 'timestamp', true ) >= $expires_at ) {
            delete_option( 'fivestar_cfwaf_api_key' );
            delete_option( 'fivestar_cfwaf_account_id' );
            delete_option( 'fivestar_cfwaf_api_settings_expire_at' );
            delete_transient( 'fivestar_cfwaf_api_settings_expire' );
        }
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_expire_api_settings_durations' ) ) {
    function fivestar_cfwaf_get_expire_api_settings_durations() {
        return array(
            '600'   => __( '10 minutes', 'waf-security-suite-for-cloudflare' ),
            '1200'  => __( '20 minutes', 'waf-security-suite-for-cloudflare' ),
            '2400'  => __( '40 minutes', 'waf-security-suite-for-cloudflare' ),
            '3600'  => __( '1 hour', 'waf-security-suite-for-cloudflare' ),
            '7200'  => __( '2 hours', 'waf-security-suite-for-cloudflare' ),
            '10800' => __( '3 hours', 'waf-security-suite-for-cloudflare' ),
            '14400' => __( '4 hours', 'waf-security-suite-for-cloudflare' ),
        );
    }

}
if ( !function_exists( 'fivestar_cfwaf_sanitize_expire_settings_duration' ) ) {
    function fivestar_cfwaf_sanitize_expire_settings_duration(  $value  ) {
        $duration = absint( $value );
        $durations = fivestar_cfwaf_get_expire_api_settings_durations();
        if ( $duration > 0 && array_key_exists( (string) $duration, $durations ) ) {
            return $duration;
        }
        return 3600;
    }

}
if ( !function_exists( 'fivestar_cfwaf_refresh_api_settings_expiration' ) ) {
    function fivestar_cfwaf_refresh_api_settings_expiration(  $duration = null  ) {
        $duration = ( is_null( $duration ) ? (int) get_option( 'fivestar_cfwaf_api_settings_expire_duration', 3600 ) : (int) $duration );
        $durations = fivestar_cfwaf_get_expire_api_settings_durations();
        if ( $duration <= 0 || !array_key_exists( (string) $duration, $durations ) ) {
            return;
        }
        $expires_at = current_time( 'timestamp', true ) + $duration;
        update_option( 'fivestar_cfwaf_api_settings_expire_at', $expires_at );
        set_transient( 'fivestar_cfwaf_api_settings_expire', 1, $duration );
    }

}
if ( !function_exists( 'fivestar_cfwaf_escape_expression_value' ) ) {
    function fivestar_cfwaf_escape_expression_value(  $value  ) {
        $value = (string) $value;
        return str_replace( ['\\', '"'], ['\\\\', '\\"'], $value );
    }

}
if ( !function_exists( 'fivestar_cfwaf_build_custom_ip_expression' ) ) {
    function fivestar_cfwaf_build_custom_ip_expression(  $ips  ) {
        $ips = array_values( array_filter( array_map( 'trim', (array) $ips ) ) );
        if ( empty( $ips ) ) {
            return '';
        }
        return '(ip.src in {' . implode( ' ', $ips ) . '})';
    }

}
// Fallback for free version - premium version is in includes/premium/functions-premium.php
if ( !function_exists( 'fivestar_cfwaf_get_special_good_bot_ip_expressions' ) ) {
    function fivestar_cfwaf_get_special_good_bot_ip_expressions(  $selected_services  ) {
        return [];
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_section_text' ) ) {
    function fivestar_cfwaf_ruleset_manager_section_text() {
        echo '<p>' . __( 'This plugin creates custom WAF rules that protect your sites from malicious requests, common bot networks, and aggresive bots. It creates a "Good Bot Rule", a "Challenge" rule, and a "Block" rule. ', 'waf-security-suite-for-cloudflare' ) . '<a href="' . esc_url( 'https://support.5starplugins.com/hc/670402815/190/waf-rules-specifications-and-ip-rules-info?category_id=48' ) . '" target="_blank">' . __( 'Read details on each of these rules', 'waf-security-suite-for-cloudflare' ) . '</a>.</p>';
        echo '<p><strong>' . __( 'With the Premium version, it automatically retrieves all domains across all accounts you have access to, and includes easily adding common User Agent strings via checkboxes, custom User Agents, and custom IP addresses to the Good Bot rule.', 'waf-security-suite-for-cloudflare' ) . '</strong></p>';
        echo '<p>' . __( 'To get started, generate an API Token in Cloudflare and enter it below. The Account ID will then load for you to select.', 'waf-security-suite-for-cloudflare' ) . '</p>';
        echo '<p>' . __( 'Security Info: Your API credentials are encrypted using AES-256-CBC encryption and stored securely. For added security, click the Delete Settings button when you are done using this plugin to remove all stored credentials.', 'waf-security-suite-for-cloudflare' ) . '</p>';
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_field_api_key' ) ) {
    function fivestar_cfwaf_ruleset_manager_field_api_key() {
        $apiKey = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        if ( !empty( $apiKey ) ) {
            echo '<p><strong>' . __( '✓ Credentials are saved and encrypted', 'waf-security-suite-for-cloudflare' ) . '</strong></p>';
            echo '<p class="description">' . __( 'To change this, use the Delete Settings button below.', 'waf-security-suite-for-cloudflare' ) . '</p>';
            // Submit the encrypted value as hidden field so it persists through form submission
            echo '<input type="hidden" name="fivestar_cfwaf_api_key" value="' . esc_attr( get_option( 'fivestar_cfwaf_api_key' ) ) . '" />';
        } else {
            echo '<div style="margin-bottom: 10px;">';
            echo '<a id="wafcf-generate-token-wrap" class="button button-secondary" href="https://dash.cloudflare.com/profile/api-tokens?permissionGroupKeys=%5B%7B%22key%22%3A%22access_acct%22%2C%22type%22%3A%22read%22%7D%2C%7B%22key%22%3A%22zone%22%2C%22type%22%3A%22read%22%7D%2C%7B%22key%22%3A%22zone_waf%22%2C%22type%22%3A%22edit%22%7D%2C%7B%22key%22%3A%22account_firewall_access_rules%22%2C%22type%22%3A%22edit%22%7D%2C%7B%22key%22%3A%22account_dns_settings%22%2C%22type%22%3A%22edit%22%7D%2C%7B%22key%22%3A%22zone_dns%22%2C%22type%22%3A%22edit%22%7D%2C%7B%22key%22%3A%22zone_dns_settings%22%2C%22type%22%3A%22edit%22%7D%5D&accountId=%2A&zoneId=all&name=Cloud+Maestro" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Generate New Token', 'waf-security-suite-for-cloudflare' ) . '</a>';
            echo '</div>';
            echo '<input type="password" name="fivestar_cfwaf_api_key" value="" placeholder="' . esc_attr__( 'Enter your Cloudflare API Token', 'waf-security-suite-for-cloudflare' ) . '" style="width: 300px; margin-right: 10px;" />';
        }
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_field_account_id' ) ) {
    function fivestar_cfwaf_ruleset_manager_field_account_id() {
        $apiKey = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        global $wafcf_fs;
        // Determine current selection: premium reads from URL first, then fallback to stored option
        if ( isset( $wafcf_fs ) && $wafcf_fs->can_use_premium_code() ) {
            $selected_account = ( !empty( $_GET['account_id'] ) ? sanitize_text_field( wp_unslash( $_GET['account_id'] ) ) : fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' ) );
        } else {
            $selected_account = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' );
        }
        echo '<div id="wafcf-account-id-wrap">';
        // Non-premium: if account is saved, show saved state and keep hidden encrypted field
        if ( !(isset( $wafcf_fs ) && $wafcf_fs->can_use_premium_code()) && !empty( $selected_account ) ) {
            echo '<p><strong>' . __( '✓ Account ID is saved and encrypted', 'waf-security-suite-for-cloudflare' ) . '</strong></p>';
            echo '<p class="description">' . __( 'To change this, use the Delete Settings button below.', 'waf-security-suite-for-cloudflare' ) . '</p>';
            // Submit the encrypted value as hidden field so it persists through form submission
            echo '<input type="hidden" name="fivestar_cfwaf_account_id" value="' . esc_attr( get_option( 'fivestar_cfwaf_account_id' ) ) . '" />';
            echo '</div>';
            return;
        }
        if ( empty( $apiKey ) ) {
            echo '<p class="description">' . __( 'Save your API Token first, then this field will load your available accounts.', 'waf-security-suite-for-cloudflare' ) . '</p>';
            echo '</div>';
            return;
        }
        $accounts_result = fivestar_cfwaf_get_cloudflare_accounts();
        if ( !empty( $accounts_result['error'] ) ) {
            echo '<p class="description">' . esc_html( $accounts_result['error'] ) . '</p>';
            echo '</div>';
            return;
        }
        $accounts = $accounts_result['accounts'];
        // If only one account and not premium, keep previous save-behavior. For premium, show a dropdown so it can be switched.
        if ( count( $accounts ) === 1 && !(isset( $wafcf_fs ) && $wafcf_fs->can_use_premium_code()) ) {
            $single_id = $accounts[0]['id'];
            fivestar_cfwaf_cfg_set( 'fivestar_cfwaf_account_id', $single_id );
            echo '<p><strong>' . __( '✓ Account ID is saved and encrypted', 'waf-security-suite-for-cloudflare' ) . '</strong></p>';
            echo '<p class="description">' . __( 'To change this, use the Delete Settings button below.', 'waf-security-suite-for-cloudflare' ) . '</p>';
            // Submit the encrypted value as hidden field so it persists through form submission
            echo '<input type="hidden" name="fivestar_cfwaf_account_id" value="' . esc_attr( get_option( 'fivestar_cfwaf_account_id' ) ) . '" />';
            echo '</div>';
            return;
        }
        if ( count( $accounts ) >= 1 ) {
            echo '<label for="wafcf-account-selector" style="display:inline-block; margin-right:10px; font-weight:500;">' . esc_html__( 'Select Account:', 'waf-security-suite-for-cloudflare' ) . '</label>';
            echo '<select id="wafcf-account-selector" name="fivestar_cfwaf_account_id">';
            if ( isset( $wafcf_fs ) && $wafcf_fs->can_use_premium_code() ) {
                echo '<option value=""' . (( $selected_account === '' ? ' selected' : '' )) . '>' . esc_html__( 'Select an account', 'waf-security-suite-for-cloudflare' ) . '</option>';
                echo '<option value="all"' . (( $selected_account === 'all' ? ' selected' : '' )) . '>' . esc_html__( 'All Accounts', 'waf-security-suite-for-cloudflare' ) . '</option>';
            } else {
                echo '<option value=""' . (( $selected_account === '' ? ' selected' : '' )) . '>' . esc_html__( 'Select an account and click Save Settings', 'waf-security-suite-for-cloudflare' ) . '</option>';
            }
            foreach ( $accounts as $account ) {
                $sel = ( $selected_account === $account['id'] ? ' selected' : '' );
                echo '<option value="' . esc_attr( $account['id'] ) . '"' . $sel . '>' . esc_html( $account['name'] ) . '</option>';
            }
            echo '</select>';
            if ( isset( $wafcf_fs ) && $wafcf_fs->can_use_premium_code() ) {
                $save_account_nonce = wp_create_nonce( 'fivestar_cfwaf_save_account_selection' );
                echo '<p class="description">' . esc_html__( 'Selecting an account will save it and refresh the domain list immediately.', 'waf-security-suite-for-cloudflare' ) . '</p>';
                ?>
            <script>
                (function(){
                    var sel = document.getElementById("wafcf-account-selector");
                    if (!sel) return;

                    var ajaxUrl = <?php 
                echo wp_json_encode( admin_url( 'admin-ajax.php' ) );
                ?>;
                    var modal = document.getElementById("wafcf-account-loading-modal");
                    if (!modal) {
                        modal = document.createElement("div");
                        modal.id = "wafcf-account-loading-modal";
                        modal.setAttribute("aria-live", "polite");
                        modal.setAttribute("aria-busy", "true");
                        modal.style.cssText = "position:fixed; inset:0; display:none; align-items:center; justify-content:center; background:rgba(17,24,39,0.55); z-index:99999;";
                        modal.innerHTML = '<div style="min-width:260px; max-width:420px; padding:18px; border-radius:10px; background:#fff; box-shadow:0 8px 20px rgba(0,0,0,.18); text-align:center;"><div style="width:32px; height:32px; margin:0 auto 10px; border:4px solid #dbe4ef; border-top-color:#295a85; border-radius:50%; animation:wafcfAccountSpin .9s linear infinite;"></div><p style="margin:0; font-weight:600; color:#111827;"><?php 
                echo esc_js( __( 'Loading Domains…', 'waf-security-suite-for-cloudflare' ) );
                ?></p><p style="margin:6px 0 0 0; color:#6b7280; font-size:13px; line-height:1.4;"><?php 
                echo esc_js( __( 'Please wait while the selected account is applied.', 'waf-security-suite-for-cloudflare' ) );
                ?></p></div>';
                        document.body.appendChild(modal);

                        var style = document.createElement("style");
                        style.textContent = "@keyframes wafcfAccountSpin{to{transform:rotate(360deg);}}";
                        document.head.appendChild(style);
                    }

                    sel.addEventListener("change", function(e){
                        var accountId = e.target.value || "";
                        var url = new URL(window.location.href);
                        if (accountId === "") {
                            url.searchParams.delete("account_id");
                        } else {
                            url.searchParams.set("account_id", accountId);
                        }

                        modal.style.display = "flex";

                        var xhr = new XMLHttpRequest();
                        xhr.open("POST", ajaxUrl, true);
                        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8");
                        xhr.onreadystatechange = function(){
                            if (xhr.readyState === 4) {
                                if (xhr.status >= 200 && xhr.status < 400) {
                                    window.location.assign(url.toString());
                                } else {
                                    modal.style.display = "none";
                                }
                            }
                        };
                        xhr.onerror = function(){
                            modal.style.display = "none";
                        };
                        xhr.send("action=fivestar_cfwaf_save_account_selection&nonce=<?php 
                echo esc_js( $save_account_nonce );
                ?>&account_id=" + encodeURIComponent(accountId));
                    });
                })();
            </script>
            <?php 
            }
            echo '</div>';
            return;
        }
        echo '<p class="description">' . __( 'No accounts were found for this token. Please verify token permissions.', 'waf-security-suite-for-cloudflare' ) . '</p>';
        echo '</div>';
    }

}
add_action( 'wp_ajax_fivestar_cfwaf_save_account_selection', 'fivestar_cfwaf_save_account_selection' );
if ( !function_exists( 'fivestar_cfwaf_save_account_selection' ) ) {
    function fivestar_cfwaf_save_account_selection() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'You do not have permission to perform this action.', 'waf-security-suite-for-cloudflare' ),
            ], 403 );
        }
        check_ajax_referer( 'fivestar_cfwaf_save_account_selection', 'nonce' );
        $account_id = ( isset( $_POST['account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['account_id'] ) ) : '' );
        fivestar_cfwaf_cfg_set( 'fivestar_cfwaf_account_id', $account_id );
        wp_send_json_success( [
            'account_id' => $account_id,
        ] );
    }

}
// Unified function to make curl requests
if ( !function_exists( 'fivestar_cfwaf_makeCurlRequest' ) ) {
    function fivestar_cfwaf_makeCurlRequest(
        $url,
        $method,
        $headers,
        $data = null
    ) {
        $ch = curl_init();
        if ( !$ch ) {
            return [
                'error' => __( 'Failed to initialize cURL', 'waf-security-suite-for-cloudflare' ),
            ];
        }
        curl_setopt( $ch, CURLOPT_URL, $url );
        curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $method );
        curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
        curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
        curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
        // Add timeout for security
        curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, false );
        // Prevent redirects for security
        curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
        // Verify SSL certificates
        if ( $data ) {
            curl_setopt( $ch, CURLOPT_POSTFIELDS, json_encode( $data ) );
        }
        $response = curl_exec( $ch );
        $error = ( curl_errno( $ch ) ? curl_error( $ch ) : null );
        $http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        curl_close( $ch );
        // Always close the resource
        if ( $error ) {
            return [
                'error' => $error,
            ];
        }
        $decoded_response = null;
        if ( $response !== null && $response !== '' ) {
            $decoded_response = json_decode( $response, true );
        }
        if ( $http_code >= 400 ) {
            if ( is_array( $decoded_response ) ) {
                $api_error = '';
                if ( !empty( $decoded_response['errors'][0]['message'] ) ) {
                    $api_error = $decoded_response['errors'][0]['message'];
                } elseif ( !empty( $decoded_response['messages'][0]['message'] ) ) {
                    $api_error = $decoded_response['messages'][0]['message'];
                }
                if ( $api_error === '' ) {
                    $api_error = sprintf( __( 'HTTP Error %d', 'waf-security-suite-for-cloudflare' ), $http_code );
                }
                $decoded_response['error'] = $api_error;
                $decoded_response['http_code'] = $http_code;
                $decoded_response['success'] = $decoded_response['success'] ?? false;
                return $decoded_response;
            }
            return [
                'error'        => sprintf( __( 'HTTP Error %d', 'waf-security-suite-for-cloudflare' ), $http_code ),
                'http_code'    => $http_code,
                'raw_response' => $response,
            ];
        }
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return [
                'error' => __( 'Invalid JSON response', 'waf-security-suite-for-cloudflare' ),
            ];
        }
        return $decoded_response;
    }

}
// Get all Cloudflare accounts accessible by current credentials
if ( !function_exists( 'fivestar_cfwaf_get_cloudflare_accounts' ) ) {
    function fivestar_cfwaf_get_cloudflare_accounts() {
        $all_accounts = [];
        $page = 1;
        $per_page = 50;
        do {
            $url = "https://api.cloudflare.com/client/v4/accounts?page={$page}&per_page={$per_page}";
            $headers = fivestar_cfwaf_get_auth_headers();
            $response = fivestar_cfwaf_makeCurlRequest( $url, 'GET', $headers );
            if ( isset( $response['error'] ) ) {
                return [
                    'accounts' => [],
                    'error'    => $response['error'],
                ];
            }
            if ( !isset( $response['result'] ) ) {
                return [
                    'accounts' => [],
                    'error'    => __( 'Invalid Cloudflare API response', 'waf-security-suite-for-cloudflare' ),
                ];
            }
            $all_accounts = array_merge( $all_accounts, $response['result'] );
            $total_pages = ( isset( $response['result_info']['total_pages'] ) ? (int) $response['result_info']['total_pages'] : 1 );
            $page++;
        } while ( $page <= $total_pages );
        return [
            'accounts' => $all_accounts,
            'error'    => null,
        ];
    }

}
// Get the list of all zones based on the account ID
if ( !function_exists( 'fivestar_cfwaf_get_cloudflare_zones' ) ) {
    function fivestar_cfwaf_get_cloudflare_zones(  $accountId, $apiKey  ) {
        global $wafcf_fs;
        // Use free version
        $allZones = [];
        // Array to hold all zones
        if ( !empty( $accountId ) ) {
            $url = "https://api.cloudflare.com/client/v4/zones?account.id={$accountId}&page=1&per_page=25";
        } else {
            $url = "https://api.cloudflare.com/client/v4/zones?page=1&per_page=25";
        }
        $headers = fivestar_cfwaf_get_auth_headers();
        $response = fivestar_cfwaf_makeCurlRequest( $url, 'GET', $headers );
        if ( isset( $response['error'] ) ) {
            error_log( 'Cloudflare API Error: ' . $response['error'] );
            return $allZones;
            // Return what we have so far
        }
        if ( isset( $response['result'] ) ) {
            // Merge the retrieved zones into the allZones array
            $allZones = array_merge( $allZones, $response['result'] );
            // Check if there are more zones beyond the first 25
            $totalCount = ( isset( $response['result_info']['total_count'] ) ? (int) $response['result_info']['total_count'] : count( $allZones ) );
            if ( $totalCount > 25 ) {
                $message = sprintf( __( 'Showing 25 domains due to API call limits, out of %d total. Upgrade to Premium for unlimited domains and accounts.', 'waf-security-suite-for-cloudflare' ), $totalCount );
                set_transient( 'fivestar_cfwaf_zone_limit_message', $message, HOUR_IN_SECONDS );
            } else {
                delete_transient( 'fivestar_cfwaf_zone_limit_message' );
            }
        }
        return $allZones;
    }

}
if ( isset( $_POST['fivestar_cfwaf_create_ruleset'] ) ) {
    // Process the form when "Create Rules" button is clicked
    add_action( 'admin_init', 'fivestar_cfwaf_process_create_ruleset' );
}
// AJAX entry point for per-zone WAF rule application (used by the new parallel runner)
add_action( 'wp_ajax_fivestar_cfwaf_apply_ruleset', 'fivestar_cfwaf_ajax_apply_ruleset' );
// Shared helpers for working with Cloudflare rulesets (global so AJAX + sync flows can reuse)
if ( !function_exists( 'fivestar_cfwaf_ruleset_get_id' ) ) {
    function fivestar_cfwaf_ruleset_get_id(  $zoneId, $headers  ) {
        $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets";
        $response = fivestar_cfwaf_makeCurlRequest( $url, 'GET', $headers );
        if ( isset( $response['error'] ) ) {
            error_log( 'Cloudflare API Error: ' . $response['error'] );
            return null;
        }
        if ( !empty( $response['result'] ) ) {
            foreach ( $response['result'] as $ruleset ) {
                if ( $ruleset['kind'] == 'zone' && $ruleset['phase'] == 'http_request_firewall_custom' ) {
                    return $ruleset['id'];
                }
            }
        }
        return null;
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_create' ) ) {
    function fivestar_cfwaf_ruleset_create(  $zoneId, $headers  ) {
        $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets";
        $data = [
            'name'  => 'Custom ruleset for http_request_firewall_custom phase',
            'kind'  => 'zone',
            'phase' => 'http_request_firewall_custom',
        ];
        $response = fivestar_cfwaf_makeCurlRequest(
            $url,
            'POST',
            $headers,
            $data
        );
        if ( isset( $response['error'] ) ) {
            error_log( 'Cloudflare API Error: ' . $response['error'] );
            return null;
        }
        return $response['result']['id'] ?? null;
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_replace' ) ) {
    function fivestar_cfwaf_ruleset_replace(
        $zoneId,
        $rulesetId,
        $headers,
        $rules
    ) {
        $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets/{$rulesetId}";
        $data = [
            'rules' => $rules,
        ];
        return fivestar_cfwaf_makeCurlRequest(
            $url,
            'PUT',
            $headers,
            $data
        );
    }

}
if ( !function_exists( 'fivestar_cfwaf_build_ruleset_payload' ) ) {
    function fivestar_cfwaf_build_ruleset_payload() {
        global $wafcf_fs;
        // Initialize with empty defaults for free version
        $userAgents = [];
        $customUserAgentsArray = [];
        $customAllowedIpsArray = [];
        $specialIpExpressions = [];
        // Premium-specific additions
        if ( $wafcf_fs->is__premium_only() && $wafcf_fs->can_use_premium_code() ) {
            $selectedServices = get_option( 'fivestar_cfwaf_user_agents', [] );
            $specialIpExpressions = fivestar_cfwaf_get_special_good_bot_ip_expressions( $selectedServices );
            $userAgents = array_values( array_diff( (array) $selectedServices, ['patchstack-ips'] ) );
            $customUserAgents = get_option( 'fivestar_cfwaf_custom_user_agents', '' );
            $customUserAgentsArray = array_filter( array_map( 'trim', explode( "\n", $customUserAgents ) ) );
            $customAllowedIps = get_option( 'fivestar_cfwaf_custom_allowed_ips', '' );
            $customAllowedIpsArray = array_filter( array_map( 'trim', explode( "\n", $customAllowedIps ) ) );
        }
        $customUserAgentsArray = array_filter( $customUserAgentsArray, function ( $agent ) {
            return $agent !== 'patchstack-ips';
        } );
        $allUserAgents = array_merge( $userAgents, $customUserAgentsArray );
        $userAgentExpressions = array_map( function ( $agent ) {
            $safe_agent = fivestar_cfwaf_escape_expression_value( $agent );
            return "(http.user_agent contains \"{$safe_agent}\")";
        }, $allUserAgents );
        $ipExpressions = [];
        $customIpExpression = fivestar_cfwaf_build_custom_ip_expression( $customAllowedIpsArray );
        if ( $customIpExpression !== '' ) {
            $ipExpressions[] = $customIpExpression;
        }
        $ipExpressions = array_merge( $ipExpressions, $specialIpExpressions );
        $rules = fivestar_cfwaf_get_ruleset_definitions( $userAgentExpressions, $ipExpressions );
        return array_map( function ( $rule ) {
            if ( isset( $rule['key'] ) ) {
                unset($rule['key']);
            }
            return $rule;
        }, $rules );
    }

}
if ( !function_exists( 'fivestar_cfwaf_ajax_apply_ruleset' ) ) {
    function fivestar_cfwaf_ajax_apply_ruleset() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'You do not have permission to perform this action.', 'waf-security-suite-for-cloudflare' ),
            ], 403 );
        }
        check_ajax_referer( 'fivestar_cfwaf_apply_ruleset', 'nonce' );
        if ( function_exists( 'fivestar_cfwaf_save_ruleset_form_settings' ) ) {
            fivestar_cfwaf_save_ruleset_form_settings();
        }
        $zoneId = ( isset( $_POST['zone_id'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_id'] ) ) : '' );
        $all_zone_ids = ( isset( $_POST['all_zone_ids'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['all_zone_ids'] ) ) : [] );
        if ( $zoneId === '' ) {
            wp_send_json_error( [
                'message' => __( 'Missing zone id', 'waf-security-suite-for-cloudflare' ),
            ], 400 );
        }
        if ( !empty( $all_zone_ids ) ) {
            update_option( 'fivestar_cfwaf_selected_zone_ids', $all_zone_ids );
        }
        $apiKey = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        if ( empty( $apiKey ) ) {
            wp_send_json_error( [
                'message' => __( 'Cloudflare credentials are missing.', 'waf-security-suite-for-cloudflare' ),
            ], 400 );
        }
        $headers = fivestar_cfwaf_get_auth_headers();
        $rules_payload = fivestar_cfwaf_build_ruleset_payload();
        $zones = fivestar_cfwaf_get_cloudflare_zones( ( function_exists( 'fivestar_cfwaf_cfg_get' ) ? fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' ) : null ), fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' ) );
        $zoneName = '';
        foreach ( (array) $zones as $zone ) {
            if ( !empty( $zone['id'] ) && (string) $zone['id'] === (string) $zoneId ) {
                $zoneName = ( isset( $zone['name'] ) ? (string) $zone['name'] : '' );
                break;
            }
        }
        $rulesetId = fivestar_cfwaf_ruleset_get_id( $zoneId, $headers );
        if ( !$rulesetId ) {
            $rulesetId = fivestar_cfwaf_ruleset_create( $zoneId, $headers );
        }
        if ( !$rulesetId ) {
            wp_send_json_error( [
                'zoneId'   => $zoneId,
                'zoneName' => $zoneName,
                'message'  => __( 'Failed to create ruleset for domain.', 'waf-security-suite-for-cloudflare' ),
            ], 500 );
        }
        $response = fivestar_cfwaf_ruleset_replace(
            $zoneId,
            $rulesetId,
            $headers,
            $rules_payload
        );
        if ( isset( $response['success'] ) && $response['success'] ) {
            wp_send_json_success( [
                'zoneId'   => $zoneId,
                'zoneName' => $zoneName,
                'message'  => __( 'Rules applied successfully.', 'waf-security-suite-for-cloudflare' ),
            ] );
        }
        $errorMsg = '';
        if ( !empty( $response['error'] ) ) {
            $errorMsg = $response['error'];
        } elseif ( !empty( $response['errors'][0]['message'] ) ) {
            $errorMsg = $response['errors'][0]['message'];
        } elseif ( !empty( $response['messages'][0]['message'] ) ) {
            $errorMsg = $response['messages'][0]['message'];
        }
        if ( $errorMsg === '' ) {
            $errorMsg = __( 'API request failed without a detailed error message.', 'waf-security-suite-for-cloudflare' );
        }
        wp_send_json_error( [
            'zoneId'   => $zoneId,
            'zoneName' => $zoneName,
            'message'  => $errorMsg,
        ], 500 );
    }

}
if ( !function_exists( 'fivestar_cfwaf_save_ruleset_form_settings' ) ) {
    function fivestar_cfwaf_save_ruleset_form_settings() {
        global $wafcf_fs;
        // Save checked domain names
        if ( isset( $_POST['fivestar_cfwaf_zone_ids'] ) ) {
            $zone_ids = array_map( 'sanitize_text_field', (array) $_POST['fivestar_cfwaf_zone_ids'] );
            update_option( 'fivestar_cfwaf_selected_zone_ids', $zone_ids );
        } else {
            update_option( 'fivestar_cfwaf_selected_zone_ids', [] );
        }
    }

}
if ( !function_exists( 'fivestar_cfwaf_process_create_ruleset' ) ) {
    function fivestar_cfwaf_process_create_ruleset() {
        check_admin_referer( 'fivestar_cfwaf_create_ruleset_action', 'fivestar_cfwaf_create_ruleset_nonce' );
        fivestar_cfwaf_save_ruleset_form_settings();
        fivestar_cfwaf_ruleset_manager_process_zones();
    }

}
if ( !function_exists( 'fivestar_cfwaf_ruleset_manager_process_zones' ) ) {
    function fivestar_cfwaf_ruleset_manager_process_zones() {
        $apiKey = fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_api_key' );
        $zoneIds = ( isset( $_POST['fivestar_cfwaf_zone_ids'] ) ? array_map( 'sanitize_text_field', $_POST['fivestar_cfwaf_zone_ids'] ) : [] );
        if ( empty( $apiKey ) || empty( $zoneIds ) ) {
            fivestar_cfwaf_add_notice( 'error', __( 'Please enter all the required fields.', 'waf-security-suite-for-cloudflare' ) );
            return;
        }
        $headers = fivestar_cfwaf_get_auth_headers();
        // Initialize with empty defaults for free version
        $userAgents = [];
        $customUserAgentsArray = [];
        $customAllowedIpsArray = [];
        $specialIpExpressions = [];
        // This IF block will be auto removed from the Free version.
        global $wafcf_fs;
        // Filter out special service identifiers from custom user agents
        $customUserAgentsArray = array_filter( $customUserAgentsArray, function ( $agent ) {
            return $agent !== 'patchstack-ips';
        } );
        $allUserAgents = array_merge( $userAgents, $customUserAgentsArray );
        $userAgentExpressions = array_map( function ( $agent ) {
            $safe_agent = fivestar_cfwaf_escape_expression_value( $agent );
            return "(http.user_agent contains \"{$safe_agent}\")";
        }, $allUserAgents );
        // Generate grouped IP expression without quotes.
        $ipExpressions = [];
        $customIpExpression = fivestar_cfwaf_build_custom_ip_expression( $customAllowedIpsArray );
        if ( $customIpExpression !== '' ) {
            $ipExpressions[] = $customIpExpression;
        }
        $ipExpressions = array_merge( $ipExpressions, $specialIpExpressions );
        $rules = fivestar_cfwaf_get_ruleset_definitions( $userAgentExpressions, $ipExpressions );
        $rules_api_payload = array_map( function ( $rule ) {
            if ( isset( $rule['key'] ) ) {
                unset($rule['key']);
            }
            return $rule;
        }, $rules );
        function fivestar_cfwaf_getRulesetId(  $zoneId, $headers  ) {
            $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets";
            $response = fivestar_cfwaf_makeCurlRequest( $url, 'GET', $headers );
            if ( isset( $response['error'] ) ) {
                error_log( 'Cloudflare API Error: ' . $response['error'] );
                return null;
            }
            if ( !empty( $response['result'] ) ) {
                foreach ( $response['result'] as $ruleset ) {
                    if ( $ruleset['kind'] == 'zone' && $ruleset['phase'] == 'http_request_firewall_custom' ) {
                        return $ruleset['id'];
                    }
                }
            }
            return null;
        }

        function fivestar_cfwaf_createRuleset(  $zoneId, $headers  ) {
            $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets";
            $data = [
                'name'  => 'Custom ruleset for http_request_firewall_custom phase',
                'kind'  => 'zone',
                'phase' => 'http_request_firewall_custom',
            ];
            $response = fivestar_cfwaf_makeCurlRequest(
                $url,
                'POST',
                $headers,
                $data
            );
            if ( isset( $response['error'] ) ) {
                error_log( 'Cloudflare API Error: ' . $response['error'] );
                return null;
            }
            return $response['result']['id'] ?? null;
        }

        function fivestar_cfwaf_replace_or_patch_ruleset(
            $zoneId,
            $rulesetId,
            $headers,
            $rules
        ) {
            $url = "https://api.cloudflare.com/client/v4/zones/{$zoneId}/rulesets/{$rulesetId}";
            // Always replace the entire ruleset using PUT
            $data = [
                'rules' => $rules,
            ];
            $response = fivestar_cfwaf_makeCurlRequest(
                $url,
                'PUT',
                $headers,
                $data
            );
            return $response;
        }

        $zones = fivestar_cfwaf_get_cloudflare_zones( ( $wafcf_fs->can_use_premium_code() && fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' ) === 'all' ? null : fivestar_cfwaf_cfg_get( 'fivestar_cfwaf_account_id' ) ), $apiKey );
        foreach ( $zoneIds as $zoneId ) {
            $zoneName = "";
            foreach ( $zones as $zone ) {
                if ( $zone['id'] == $zoneId ) {
                    $zoneName = $zone['name'];
                    break;
                }
            }
            $rulesetId = fivestar_cfwaf_getRulesetId( $zoneId, $headers );
            if ( !$rulesetId ) {
                $rulesetId = fivestar_cfwaf_createRuleset( $zoneId, $headers );
                if ( !$rulesetId ) {
                    fivestar_cfwaf_add_notice( 'error', __( 'Failed to create ruleset for domain:', 'waf-security-suite-for-cloudflare' ) . ' ' . esc_html( $zoneName ) );
                    continue;
                }
            }
            $response = fivestar_cfwaf_replace_or_patch_ruleset(
                $zoneId,
                $rulesetId,
                $headers,
                $rules_api_payload
            );
            if ( isset( $response['success'] ) && $response['success'] ) {
                fivestar_cfwaf_add_notice( 'success', __( 'Successfully updated ruleset for domain:', 'waf-security-suite-for-cloudflare' ) . ' ' . esc_html( $zoneName ) );
            } else {
                $errorMsg = '';
                if ( !empty( $response['error'] ) ) {
                    $errorMsg = $response['error'];
                } elseif ( !empty( $response['errors'][0]['message'] ) ) {
                    $errorMsg = $response['errors'][0]['message'];
                } elseif ( !empty( $response['messages'][0]['message'] ) ) {
                    $errorMsg = $response['messages'][0]['message'];
                }
                if ( empty( $errorMsg ) ) {
                    $errorMsg = __( 'API request failed without a detailed error message.', 'waf-security-suite-for-cloudflare' );
                    error_log( 'Cloudflare API response missing error details: ' . wp_json_encode( $response ) );
                }
                fivestar_cfwaf_add_notice( 'error', __( 'Failed to update ruleset for domain:', 'waf-security-suite-for-cloudflare' ) . ' ' . esc_html( $zoneName ) . '. ' . __( 'Error:', 'waf-security-suite-for-cloudflare' ) . ' ' . esc_html( $errorMsg ) );
            }
        }
    }

}
/**
 * Get Cloudflare WAF ruleset definitions
 * 
 * Builds rule expressions for Good Bots (skip), Managed Challenge, and Block rules.
 * Includes three filter hooks to allow developers to customize rule expressions:
 * 
 * - fivestar_cfwaf_good_bot_expression: Modify the Good Bots skip rule
 * - fivestar_cfwaf_managed_challenge_expression: Modify the Managed Challenge rule
 * - fivestar_cfwaf_block_expression: Modify the Block rule
 * 
 * Example usage in functions.php or custom plugin:
 * 
 * // Add custom condition to Good Bots rule
 * add_filter('fivestar_cfwaf_good_bot_expression', function($expression, $userAgents, $ips) {
 *     return $expression . ' or (http.user_agent contains "MyCustomBot")';
 * }, 10, 3);
 * 
 * // Completely replace Managed Challenge rule
 * add_filter('fivestar_cfwaf_managed_challenge_expression', function($expression) {
 *     return '(http.user_agent contains "BadBot") or (ip.src.country in {"CN" "RU"})';
 * });
 * 
 * // Add ASNs to Block rule
 * add_filter('fivestar_cfwaf_block_expression', function($expression) {
 *     return $expression . ' or (ip.src.asnum in {12345 67890})';
 * });
 * 
 * @param array $userAgentExpressions Optional array of user agent expressions for Good Bots rule
 * @param array $ipExpressions Optional array of IP expressions for Good Bots rule
 * @return array Array of rule definitions
 */
if ( !function_exists( 'fivestar_cfwaf_normalize_expression' ) ) {
    function fivestar_cfwaf_normalize_expression(  $expression, $fallback, $context  ) {
        if ( !is_string( $expression ) ) {
            error_log( 'Invalid WAF expression type for ' . $context );
            return $fallback;
        }
        $normalized = trim( $expression );
        if ( $normalized === '' ) {
            error_log( 'Empty WAF expression after filters for ' . $context );
            return $fallback;
        }
        return $normalized;
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_managed_challenge_country_clause' ) ) {
    function fivestar_cfwaf_get_managed_challenge_country_clause() {
        $countries = get_option( 'fivestar_cfwaf_managed_challenge_countries', ['US'] );
        if ( !is_array( $countries ) || empty( $countries ) ) {
            $countries = ['US'];
        }
        $countries = array_map( 'strtoupper', array_map( 'sanitize_text_field', $countries ) );
        $countries = array_values( array_unique( array_filter( $countries, function ( $code ) {
            return preg_match( '/^[A-Z0-9]{2}$/', $code );
        } ) ) );
        if ( empty( $countries ) ) {
            $countries = ['US'];
        }
        $quoted = array_map( function ( $code ) {
            return '"' . $code . '"';
        }, $countries );
        return 'not ip.src.country in {' . implode( ' ', $quoted ) . '}';
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_managed_challenge_expression_base' ) ) {
    function fivestar_cfwaf_get_managed_challenge_expression_base(  $country_clause  ) {
        return implode( ' or ', [
            '(http.user_agent contains "yandex")',
            '(http.user_agent contains "sogou")',
            '(http.user_agent contains "semrush")',
            '(http.user_agent contains "ahrefs")',
            '(http.user_agent contains "baidu")',
            '(http.user_agent contains "python-requests")',
            '(http.user_agent contains "neevabot")',
            '(http.user_agent contains "CF-UC")',
            '(http.user_agent contains "sitelock")',
            '(http.user_agent contains "crawl" and not cf.client.bot)',
            '(http.user_agent contains "bot" and not cf.client.bot)',
            '(http.user_agent contains "Bot" and not cf.client.bot)',
            '(http.user_agent contains "Crawl" and not cf.client.bot)',
            '(http.user_agent contains "spider" and not cf.client.bot)',
            '(http.user_agent contains "mj12bot")',
            '(http.user_agent contains "ZoominfoBot")',
            '(http.user_agent contains "mojeek")',
            '(ip.src.asnum in {135061 23724 4808} and http.user_agent contains "siteaudit")',
            '(ip.src.asnum in {7224 16509 14618 15169 8075 396982} and not cf.client.bot and not cf.verified_bot_category in {"Search Engine Crawler" "Search Engine Optimization" "Monitoring & Analytics" "Advertising & Marketing" "Page Preview" "Academic Research" "Security" "Accessibility" "Webhooks" "Feed Fetcher" "Aggregator"})',
            '(' . $country_clause . ' and not cf.client.bot and not cf.verified_bot_category in {"Search Engine Crawler" "Search Engine Optimization" "Monitoring & Analytics" "Advertising & Marketing" "Page Preview" "Academic Research" "Security" "Accessibility" "Webhooks" "Feed Fetcher" "Aggregator"} and not http.request.uri.path contains "acme-challenge" and not http.request.uri.query contains "?fbclid" and not ip.src.asnum in {32934})',
            '(ip.src.asnum in {60068 9009 16247 51332 212238 131199 22298 29761 62639 206150 210277 46562 8100 3214 206092 206074 206164 213074})',
            '(http.request.uri.path contains "wp-login")'
        ] );
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_managed_challenge_expression_template' ) ) {
    function fivestar_cfwaf_get_managed_challenge_expression_template() {
        return fivestar_cfwaf_get_managed_challenge_expression_base( '__COUNTRY_CLAUSE__' );
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_custom_block_uri_expressions' ) ) {
    function fivestar_cfwaf_get_custom_block_uri_expressions() {
        $custom_uris_raw = get_option( 'fivestar_cfwaf_custom_block_uri_strings', '' );
        $custom_uris = array_filter( array_map( 'trim', explode( "\n", (string) $custom_uris_raw ) ) );
        $custom_uris = array_unique( $custom_uris );
        $expressions = [];
        foreach ( $custom_uris as $uri ) {
            $safe_uri = fivestar_cfwaf_escape_expression_value( $uri );
            $expressions[] = '(http.request.uri.path contains "' . $safe_uri . '")';
        }
        return $expressions;
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_block_expression_base' ) ) {
    function fivestar_cfwaf_get_block_expression_base() {
        return '(ip.src.asnum in {200373 198571 26496 31815 18450 398101 50673 7393 14061 205544 199610 21501 16125 51540 264649 39020 30083 35540 55293 36943 32244 6724 63949 7203 201924 30633 208046 36352 25264 32475 23033 212047 31898 210920 211252 16276 23470 136907 12876 210558 132203 61317 212238 37963 13238 2639 20473 63018 395954 19437 207990 27411 53667 27176 396507 206575 20454 51167 60781 62240 398493 206092 63023 213230 26347 20738 45102 24940 57523 8100 8560 6939 14178 46606 197540 397630 9009 11878}) or (http.request.uri.path contains "xmlrpc") or (http.request.uri.path contains "wp-config") or (http.request.uri.path contains "wlwmanifest") or (cf.verified_bot_category in {"AI Crawler" "Other"}) or (ip.src.country in {"T1"})';
    }

}
if ( !function_exists( 'fivestar_cfwaf_get_ruleset_definitions' ) ) {
    function fivestar_cfwaf_get_ruleset_definitions(  $userAgentExpressions = [], $ipExpressions = []  ) {
        $good_bot_expression_base = '(cf.verified_bot_category in {"Search Engine Crawler" "Search Engine Optimization" "Monitoring & Analytics" "Advertising & Marketing" "Page Preview" "Academic Research" "Security" "Accessibility" "Webhooks" "Feed Fetcher"}) or (http.user_agent contains "letsencrypt" and http.request.uri.path contains "acme-challenge")';
        if ( !empty( $userAgentExpressions ) ) {
            $good_bot_expression_base .= ' or ' . implode( ' or ', $userAgentExpressions );
        }
        if ( !empty( $ipExpressions ) ) {
            $good_bot_expression_base .= ' or ' . implode( ' or ', $ipExpressions );
        }
        $good_bot_expression_filtered = apply_filters(
            'fivestar_cfwaf_good_bot_expression',
            $good_bot_expression_base,
            $userAgentExpressions,
            $ipExpressions
        );
        $good_bot_expression = fivestar_cfwaf_normalize_expression( $good_bot_expression_filtered, $good_bot_expression_base, 'good-bots' );
        $managed_challenge_country_clause = fivestar_cfwaf_get_managed_challenge_country_clause();
        $managed_challenge_expression_base = fivestar_cfwaf_get_managed_challenge_expression_base( $managed_challenge_country_clause );
        $managed_challenge_expression_filtered = apply_filters( 'fivestar_cfwaf_managed_challenge_expression', $managed_challenge_expression_base );
        $managed_challenge_expression = fivestar_cfwaf_normalize_expression( $managed_challenge_expression_filtered, $managed_challenge_expression_base, 'managed-challenge' );
        $block_expression_base = fivestar_cfwaf_get_block_expression_base();
        $custom_block_uri_expressions = fivestar_cfwaf_get_custom_block_uri_expressions();
        if ( !empty( $custom_block_uri_expressions ) ) {
            $block_expression_base .= ' or ' . implode( ' or ', $custom_block_uri_expressions );
        }
        $block_expression_filtered = apply_filters( 'fivestar_cfwaf_block_expression', $block_expression_base );
        $block_expression = fivestar_cfwaf_normalize_expression( $block_expression_filtered, $block_expression_base, 'block' );
        return [[
            'key'               => 'good-bots',
            'description'       => 'Good Bots Skip Rule',
            'expression'        => $good_bot_expression,
            'action'            => 'skip',
            'action_parameters' => [
                'ruleset'  => 'current',
                'phases'   => ['http_ratelimit', 'http_request_sbfm', 'http_request_firewall_managed'],
                'products' => [
                    'uaBlock',
                    'zoneLockdown',
                    'waf',
                    'rateLimit',
                    'bic',
                    'hot',
                    'securityLevel'
                ],
            ],
        ], [
            'key'         => 'managed-challenge',
            'description' => 'Managed Challenge Rule',
            'expression'  => $managed_challenge_expression,
            'action'      => 'managed_challenge',
        ], [
            'key'         => 'block',
            'description' => 'Block Rule',
            'expression'  => $block_expression,
            'action'      => 'block',
        ]];
    }

}