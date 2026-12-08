<?php

/*
Plugin Name: WP Command and Control
Description: Manage your WordPress site with <a href="https://wpcommandcontrol.com/">WP Command and Control</a>. <strong>Deactivate to clear your API Key.</strong>
Version: 2.3.8
Author: SoJu Studios
Author URI: http://supersoju.com/
 */

/*  Copyright 2014 Soju LLC  (email : support@supersoju.com)

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 */

define( 'WPCAC_PLUGIN_SLUG', 'wpcommand' );
define( 'WPCAC_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );

if ( ! defined( 'WPCAC_API_URL' ) )
    define( 'WPCAC_API_URL', 'https://wpcommandcontrol.com/api/json/' );

// Don't activate on anything less than PHP 7.4
if ( version_compare( phpversion(), '7.4', '<' ) ) {

    require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
    deactivate_plugins( WPCAC_PLUGIN_SLUG . '/plugin.php' );

    if ( isset( $_GET['action'] ) && ( $_GET['action'] == 'activate' || $_GET['action'] == 'error_scrape' ) )
        die( __( 'WP Command and Control requires PHP version 7.4 or greater.', 'wpcommand' ) );

}

require_once( WPCAC_PLUGIN_PATH . '/wpcac.admin.php' );
require_once( WPCAC_PLUGIN_PATH . '/wpcac.compatability.php' );
require_once( WPCAC_PLUGIN_PATH . '/wpcac.hm.backup.php' );
require_once( WPCAC_PLUGIN_PATH . '/wpcac.backups.php' );

// Don't include when doing a core update
if ( empty( $_POST['action'] ) || $_POST['action'] != 'do-core-upgrade' ) :

    require_once ( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php' );

require_once WPCAC_PLUGIN_PATH . 'inc/class-wpcac-plugin-upgrader-skin.php';

class WPCAC_Theme_Upgrader_Skin extends Theme_Installer_Skin {

    var $feedback;
    var $error;

    function error( $error ) {
        $this->error = $error;
    }

    function before() { }

    function after() { }

    function header() { }

    function footer() { }

}

class WPCAC_Core_Upgrader_Skin extends WP_Upgrader_Skin {

    var $feedback;
    var $error;

    function error( $error ) {
        $this->error = $error;
    }

    function before() { }

    function after() { }

    function header() { }

    function footer() { }

}

endif;

/**
 * Admin Panel
 */

if ( ! class_exists( 'WPCAC_AdminPageFramework' ) ) {
    include_once( dirname( __FILE__ ) . '/library/admin-page-framework.php' );
};

class WPCAC_CreatePageGroup extends WPCAC_AdminPageFramework {
    // Define the setUp() method to set how many pages, page titles and icons etc.
    public function setUp() {
        // Creates the root menu
        $this->setRootMenuPage(
            'WPCmdCtrl',    // specify the name of the page group
            get_bloginfo('url') . '/wp-content/plugins/wpcommand/images/16x16.png'    // use 16 by 16 image for the menu icon.
        );
        // Adds the sub menus and the pages
        $this->addSubMenuItems(
            array(
                'title' => 'Site Status',        // page title
                'page_slug' => 'wpcac_status',    // page slug
            ),
            array(
                'title' => 'API Keys',        // page title
                'page_slug' => 'wpcac_api_keys',    // page slug
            )
        );
    }
    // Notice that the name of the method is 'do_' + the page slug.
    // So the slug should not contain characters which cannot be used in function names such as dots and hyphens.
    public function do_wpcac_status() {
        $api_url = "https://wpcommandcontrol.com";
        ?>
        <div class="row">
            <div class="col-md-12">
                <h2>Site Status</h2>
                <div id="wpcac-service-messages"></div>
            </div>
            <div class="col-md-7 wpcac-results">
                <h3>Malware Check <a href="#" id="btn-scannow" class="btn btn-primary">Scan Now</a></h3>
                <div id="wpcac-malware-messages"></div>
                <div id="wpcac-malware">
                    <img src="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/images/spinner.gif" />
                </div>
                <h3>Backups</h3>
                <div id="wpcac-backups">
                    <img src="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/images/spinner.gif" />
                </div>
                <h3>Site Response</h3>
                <div id="wpcac-pingtime">
                <p class="avg"><i class="glyphicon"></i> Average Pingtime over last 24 hours: <span><img src="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/images/spinner.gif" /></span> seconds</p>
                <p class="shortest"><i class="glyphicon"></i> Best: <span><img src="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/images/spinner.gif" /></span> seconds</p>
                <p class="longest"><i class="glyphicon"></i> Worst: <span><img src="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/images/spinner.gif" /></span> seconds</p>
                </div>
            </div>
            <div id="wpcac-sucuri" class="col-md-4">
                <div class="well">
                    <h3><a href="http://wpcommandcontrol.com/client/sucuri" target="_blank">Preventive Website Security in the cloud from Sucuri!</a></h3>
                    <ul>
                        <li>Web Application Firewall (WAF) Protection</li>
                        <li>Virtual Website Patching</li>
                        <li>Cloud Intrusion Prevention System (IPS)</li>
                        <li>High Security Website Monitoring</li>
                    <li>Malicious Traffic Filtering</li>
                    </ul>
                    <p><a href="http://wpcommandcontrol.com/client/sucuri" class="btn btn-primary" target="_blank">Sign up now</a> <a href="http://wpcommandcontrol.com/client/sucuri" class="btn btn-primary" target="_blank">Read more</a></p>
                    <iframe width="100%" height="315" src="//www.youtube-nocookie.com/embed/QV3OfHmEq5c" frameborder="0" allowfullscreen></iframe>

                </div>
            </div>
        </div>
<link rel="stylesheet" href="<?php echo get_bloginfo('url'); ?>/wp-content/plugins/wpcommand/css/bootstrap.css">
        <script type="text/javascript">
        jQuery(function() {
            jQuery("#btn-scannow").click( function() {
                jQuery(this).fadeOut();
                jQuery.post( "<?php echo $api_url; ?>/client/api/json?callback=", { method: "scan", site_url: "<?php echo get_bloginfo('url'); ?>", api_key: "<?php echo get_option( 'wpcac_api_key' ); ?>" });
                jQuery("<p class='bg-info' style='padding: 0.5em'>Security scan scheduled, please check back in a few minutes.</p>").appendTo("#wpcac-malware-messages");
            });
            <?php
        $blog_url = get_bloginfo('url');
        $api_key = get_option('wpcac_api_key');
            ?>
            jQuery.post( "<?php echo $api_url; ?>/client/api/json?callback=", { method: "site_info", site_url: "<?php echo $blog_url; ?>", api_key: "<?php echo $api_key; ?>" }, function(data) {
                if(data.status == "success"){
                    jQuery('#wpcac-pingtime .avg span').text(data.pingtime.avg);
                    jQuery('#wpcac-pingtime .shortest span').text(data.pingtime.shortest);
                    jQuery('#wpcac-pingtime .longest span').text(data.pingtime.longest);
                    if(data.last_backup){
                        jQuery('#wpcac-backups').html("<i class='glyphicon glyphicon-ok text-success'></i> Last Backup on: " + data.last_backup + " (GMT)");
                    } else {
                        jQuery('#wpcac-backups').html("<i class='glyphicon glyphicon-flash text-warning'></i> No backups yet.");
                    };

                    if(data.pingtime.avg < 2){
                        jQuery('#wpcac-pingtime .avg span').addClass('text-success');
                        jQuery('#wpcac-pingtime .avg i').addClass('glyphicon-ok text-success');
                    } else {
                        if(data.pingtime.avg > 2 && data.pingtime.avg < 5){
                            jQuery('#wpcac-pingtime .avg span').addClass('text-warning');
                            jQuery('#wpcac-pingtime .avg i').addClass('glyphicon-flash text-warning');
                        } else {
                            jQuery('#wpcac-pingtime .avg span').addClass('text-danger');
                            jQuery('#wpcac-pingtime .avg i').addClass('glyphicon-remove text-danger');
                        };
                    };
                    if(data.pingtime.shortest < 2){
                        jQuery('#wpcac-pingtime .shortest span').addClass('text-success');
                        jQuery('#wpcac-pingtime .shortest i').addClass('glyphicon-ok text-success');
                    } else {
                        if(data.pingtime.shortest > 2 && data.pingtime.shortest < 5){
                            jQuery('#wpcac-pingtime .shortest span').addClass('text-warning');
                            jQuery('#wpcac-pingtime .shortest i').addClass('glyphicon-flash text-warning');
                        } else {
                            jQuery('#wpcac-pingtime .shortest span').addClass('text-danger');
                            jQuery('#wpcac-pingtime .shortest i').addClass('glyphicon-remove text-danger');
                        };
                    };
                    if(data.pingtime.longest < 2){
                        jQuery('#wpcac-pingtime .longest span').addClass('text-success');
                        jQuery('#wpcac-pingtime .longest i').addClass('glyphicon-ok text-success');
                    } else {
                        if(data.pingtime.longest > 2 && data.pingtime.longest < 4){
                            jQuery('#wpcac-pingtime .longest span').addClass('text-warning');
                            jQuery('#wpcac-pingtime .longest i').addClass('glyphicon-flash text-warning');
                        } else {
                            jQuery('#wpcac-pingtime .longest span').addClass('text-danger');
                            jQuery('#wpcac-pingtime .longest i').addClass('glyphicon-remove text-danger');
                        };
                    };

                    var malwaretext = "";
                    malwaretext = malwaretext + "<p>Last scan: " + data.scandate + "</p>";
                    if(data.rawscan.MALWARE && data.rawscan.MALWARE.WARN){
                        malwaretext = malwaretext + "<p><i class='glyphicon glyphicon-remove text-danger'></i> <strong>Possible Malware: </strong></p>";
                        jQuery.each(data.rawscan.MALWARE.WARN, function(i, warning){
                            malwaretext = malwaretext + "<li><i class='glyphicon glyphicon-remove text-danger'></i> <strong>" + warning + "</strong></li>";
                        });
                    } else {
                        malwaretext = malwaretext + "<p><i class='glyphicon glyphicon-ok text-success'></i> <strong>No Malware Detected</strong></p>";
                    };
                    if(data.rawscan.BLACKLIST && data.rawscan.BLACKLIST.WARN){
                        malwaretext = malwaretext + "<p><i class='glyphicon glyphicon-remove text-danger'></i> <strong>Site is on the following blacklists:</strong></p>";
                    } else {
                        malwaretext = malwaretext + "<p><i class='glyphicon glyphicon-ok text-success'></i> <strong>Site is not blacklisted</strong></p>";
                        jQuery.each(data.rawscan.BLACKLIST.INFO, function(i, warning){
                            malwaretext = malwaretext + "<li><i class='glyphicon glyphicon-ok text-success'></i> <strong>" + warning + "</strong></li>";
                        });
                    };
                    jQuery('#wpcac-malware').html(malwaretext);
                } else {
                    jQuery('#wpcac-service-messages').html("<p class='bg-warning' style='padding: 0.5em'>Error contacting WPCmdCtrl Service.</p>");
                    jQuery('.wpcac-results').hide();
                };
                }, "json");
            });
        </script>
        <?php
    }

    public function do_wpcac_api_keys() {
        $api_key = get_option( 'wpcac_api_key' );
        $remoteapikey = get_option( 'wpcac_serviceapi_key' );
?>
        <h3>API Keys</h3>
<?php
        if($api_key){
        ?>
        <p>Site API Key active!</p>

<?php
            if($remoteapikey){
?>
            <p>Account API Key active!</p>
    <?php
            };
        } else {
?>
                        <form method="post" action="options.php">
                            <p>
                                <strong>WP Command and Control is almost ready</strong>, <label style="vertical-align: baseline;" for="wpcac_api_key">enter your API Key to continue</label></p>
                                <p><input type="text" class="code regular-text" id="wpcac_api_key" name="wpcac_api_key" />
                                <input type="submit" value="Save API Key" class="button-primary" />
                            </p>
                            <style>#message { display : none; }</style>
                        </form>
        <?php
        };
    }

}

// Instantiate the class object.
if ( is_admin() ) {
    new WPCAC_CreatePageGroup;
};

/**
 * Catch the API calls and load the API
 *
 * @return null
 */
function WPCAC_catch_api_call() {

    if ( empty( $_POST['wpcac_api_key'] ) || ! urldecode( $_POST['wpcac_api_key'] ) || ! isset( $_POST['actions'] ) )
        return;

    require_once( WPCAC_PLUGIN_PATH . '/wpcac.plugins.php' );
    require_once( WPCAC_PLUGIN_PATH . '/wpcac.themes.php' );

    require_once( WPCAC_PLUGIN_PATH . '/wpcac.api.php' );

    exit;

}
add_action( 'init', 'WPCAC_catch_api_call', 1 );

// Initialize auto-update filters
add_action( 'init', '_WPCAC_init_autoupdate_filters', 5 );

// HTTP callback functionality removed - plugin follows request-response pattern
// Clean up any lingering scheduled events from previous versions
add_action( 'init', '_WPCAC_cleanup_legacy_hooks', 1 );

/**
 * Clean up legacy hooks and scheduled events
 * 
 * Removes any scheduled events or hooks from previous versions that used HTTP callbacks
 */
function _WPCAC_cleanup_legacy_hooks() {
    
    static $cleanup_done = false;
    
    // Only run cleanup once per page load
    if ($cleanup_done) {
        return;
    }
    
    // Clear any scheduled cron events from previous versions
    if (wp_next_scheduled('wpcac_autoupdate_status_report')) {
        wp_clear_scheduled_hook('wpcac_autoupdate_status_report');
        
        // Log cleanup if debugging enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('WPCAC: Cleared legacy scheduled event wpcac_autoupdate_status_report');
        }
    }
    
    $cleanup_done = true;
}

function WPCAC_plugin_update_check() {

    $plugin_data = get_plugin_data( __FILE__ );

    // define the plugin version
    define( 'WPCAC_VERSION', $plugin_data['Version'] );

    // Fire the update action
    if ( WPCAC_VERSION !== get_option( 'WPCAC_plugin_version' ) )
        WPCAC_update();

}
add_action( 'admin_init', 'WPCAC_plugin_update_check' );

/**
 * Flush rewrite rules
 *
 * @access public
 * @return void
 */
function _wpcac_flush_rewrite_rules() {

    global $wp_rewrite;
    return $wp_rewrite->flush_rules(true);
    return "success";
}

// _wpcac_set_option() and its denylist moved to wpcac.api.php (alongside
// this file's other _WPCAC_* API helper functions) so they're unit
// testable without loading plugin.php's WP-core-upgrader-coupled code.


/**
 * Run any update code and update the current version in the db
 *
 * @access public
 * @return void
 */
function WPCAC_update() {

    /**
     * Remove the old _wpcommand_backups directory
     */
    $uploads_dir = wp_upload_dir();

    $old_wpcommand_dir = trailingslashit( $uploads_dir['basedir'] ) . '_wpcommand_backups';

    if ( file_exists( $old_wpcommand_dir ) )
        WPCAC_Backups::rmdir_recursive( $old_wpcommand_dir );

    // If BackUpWordPress isn't installed then lets just delete the whole backups directory
    if ( ! defined( 'HMBKP_PLUGIN_PATH' ) && $path = get_option( 'hmbkp_path' ) ) {

        WPCAC_Backups::rmdir_recursive( $path );

        delete_option( 'hmbkp_path' );
        delete_option( 'hmbkp_default_path' );
        delete_option( 'hmbkp_plugin_version' );

    }

    // Update the version stored in the db
    if ( get_option( 'WPCAC_plugin_version' ) !== WPCAC_VERSION )
        update_option( 'WPCAC_plugin_version', WPCAC_VERSION );

}

function _WPCAC_upgrade_core()  {

    include_once ( ABSPATH . 'wp-admin/includes/admin.php' );
    include_once ( ABSPATH . 'wp-admin/includes/upgrade.php' );
    include_once ( ABSPATH . 'wp-includes/update.php' );

    // check for filesystem access
    if ( ! _WPCAC_check_filesystem_access() )
        return array( 'status' => 'error', 'error' => 'The filesystem is not writable with the supplied credentials' );

    // force refresh
    wp_version_check();

    $updates = get_core_updates();

    if ( is_wp_error( $updates ) || ! $updates )
        return new WP_Error( 'no-update-available' );

    $update = reset( $updates );

    if ( ! $update )
        return new WP_Error( 'no-update-available' );

    $skin = new WPCAC_Core_Upgrader_Skin();

    $upgrader = new Core_Upgrader( $skin );
    $result = $upgrader->upgrade($update);

    if ( is_wp_error( $result ) )
        return $result;

    global $wp_current_db_version, $wp_db_version;

    // we have to include version.php so $wp_db_version
    // will take the version of the updated version of wordpress
    require( ABSPATH . WPINC . '/version.php' );

    wp_upgrade();

    return true;
}

function _WPCAC_generate_hashes($vars) {
    $api_key = get_option( 'wpcac_api_key' );
    if ( ! $api_key ){
        return array();
    };

    $hashes = array();
    $hashes[] = hash_hmac( 'sha256', serialize( $vars ), $api_key );
    return $hashes;
}

function _WPCAC_check_filesystem_access() {

    ob_start();
    $success = request_filesystem_credentials( '' );
    ob_end_clean();

    return (bool) $success;
}

function _WPCAC_set_filesystem_credentials( $credentials ) {

    if ( empty( $_POST['filesystem_details'] ) )
        return $credentials;

    $allowed_methods = array( 'direct', 'ftp', 'ftpext', 'ftps', 'ssh2' );
    $method = isset( $_POST['filesystem_details']['method'] ) ? sanitize_text_field( wp_unslash( $_POST['filesystem_details']['method'] ) ) : '';

    if ( ! in_array( $method, $allowed_methods, true ) )
        return $credentials;

    // Password is intentionally not passed through sanitize_text_field() —
    // it strips/normalizes characters a real password may legitimately
    // contain. wp_unslash() only undoes the magic-quote escaping WP applies
    // to $_POST.
    $_credentials = array(
        'username' => isset( $_POST['filesystem_details']['credentials']['username'] ) ? sanitize_text_field( wp_unslash( $_POST['filesystem_details']['credentials']['username'] ) ) : '',
        'password' => isset( $_POST['filesystem_details']['credentials']['password'] ) ? wp_unslash( $_POST['filesystem_details']['credentials']['password'] ) : '',
        'hostname' => isset( $_POST['filesystem_details']['credentials']['hostname'] ) ? sanitize_text_field( wp_unslash( $_POST['filesystem_details']['credentials']['hostname'] ) ) : '',
        'connection_type' => $method
    );

    // check whether the credentials can be used
    if ( ! WP_Filesystem( $_credentials ) ) {
        return $credentials;
    }

    return $_credentials;
}
add_filter( 'request_filesystem_credentials', '_WPCAC_set_filesystem_credentials' );

/**
 * Get WordPress Core Auto-Update Status
 * 
 * Reads WordPress's current core auto-update configuration
 * Compatible with WordPress 5.5+ native auto-update system
 * 
 * @return array Auto-update status information
 */
function _WPCAC_get_core_autoupdate_status() {
    
    $status = array(
        'core_autoupdate_disabled' => false,
        'core_minor_enabled' => false,
        'core_major_enabled' => false,
        'wp_auto_update_core_value' => null,
        'wp_version' => get_bloginfo('version'),
        'supports_autoupdate' => version_compare(get_bloginfo('version'), '5.5', '>=')
    );
    
    // Check if automatic updater is completely disabled
    if (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED) {
        $status['core_autoupdate_disabled'] = true;
        return $status;
    }
    
    // Get WP_AUTO_UPDATE_CORE constant value if defined
    if (defined('WP_AUTO_UPDATE_CORE')) {
        $wp_auto_update_core = WP_AUTO_UPDATE_CORE;
        $status['wp_auto_update_core_value'] = $wp_auto_update_core;
        
        if ($wp_auto_update_core === true) {
            $status['core_minor_enabled'] = true;
            $status['core_major_enabled'] = true;
        } elseif ($wp_auto_update_core === 'minor') {
            $status['core_minor_enabled'] = true;
        } elseif ($wp_auto_update_core === false) {
            // Both disabled
        }
    } else {
        // WordPress default behavior - minor updates enabled by default in 5.6+
        if (version_compare(get_bloginfo('version'), '5.6', '>=')) {
            $status['core_minor_enabled'] = true;
        }
    }
    
    // Check our plugin's stored settings (override WordPress defaults)
    $minor_setting = get_option('wpcommand_core_minor_enabled');
    $major_setting = get_option('wpcommand_core_major_enabled');
    
    if ($minor_setting !== false) {
        $status['core_minor_enabled'] = (bool) $minor_setting;
    }
    
    if ($major_setting !== false) {
        $status['core_major_enabled'] = (bool) $major_setting;
    }
    
    return $status;
}

/**
 * Set WordPress Core Minor Auto-Update Setting
 * 
 * Configures WordPress minor/security auto-updates
 * 
 * @param bool $enabled Whether to enable minor auto-updates
 * @return array Response with status and message
 */
function _WPCAC_set_core_autoupdate_minor($enabled) {
    
    $enabled = (bool) $enabled;
    
    try {
        // Store the setting
        update_option('wpcommand_core_minor_enabled', $enabled);
        
        // Verify the setting was saved
        $saved_value = get_option('wpcommand_core_minor_enabled');
        if ($saved_value !== $enabled) {
            return array(
                'status' => 'error',
                'message' => 'Failed to save minor auto-update setting'
            );
        }
        
        return array(
            'status' => 'success',
            'message' => $enabled ? 'Minor auto-updates enabled' : 'Minor auto-updates disabled',
            'setting_value' => $enabled
        );
        
    } catch (Exception $e) {
        return array(
            'status' => 'error',
            'message' => 'Error setting minor auto-update: ' . $e->getMessage()
        );
    }
}

/**
 * Set WordPress Core Major Auto-Update Setting
 * 
 * Configures WordPress major version auto-updates
 * 
 * @param bool $enabled Whether to enable major auto-updates
 * @return array Response with status and message
 */
function _WPCAC_set_core_autoupdate_major($enabled) {
    
    $enabled = (bool) $enabled;
    
    try {
        // Store the setting
        update_option('wpcommand_core_major_enabled', $enabled);
        
        // Verify the setting was saved
        $saved_value = get_option('wpcommand_core_major_enabled');
        if ($saved_value !== $enabled) {
            return array(
                'status' => 'error',
                'message' => 'Failed to save major auto-update setting'
            );
        }
        
        return array(
            'status' => 'success',
            'message' => $enabled ? 'Major auto-updates enabled' : 'Major auto-updates disabled',
            'setting_value' => $enabled
        );
        
    } catch (Exception $e) {
        return array(
            'status' => 'error',
            'message' => 'Error setting major auto-update: ' . $e->getMessage()
        );
    }
}

/**
 * Set WordPress Theme Auto-Update Setting
 * 
 * Configures WordPress theme auto-updates for all themes
 * 
 * @param bool $enabled Whether to enable theme auto-updates
 * @return array Response with status and message
 */
function _WPCAC_set_theme_autoupdate($enabled) {
    
    $enabled = (bool) $enabled;
    
    try {
        // Store the setting
        update_option('wpcommand_theme_autoupdate_enabled', $enabled);
        
        // Verify the setting was saved
        $saved_value = get_option('wpcommand_theme_autoupdate_enabled');
        if ($saved_value !== $enabled) {
            return array(
                'status' => 'error',
                'message' => 'Failed to save theme auto-update setting'
            );
        }
        
        return array(
            'status' => 'success',
            'message' => $enabled ? 'Theme auto-updates enabled' : 'Theme auto-updates disabled',
            'setting_value' => $enabled
        );
        
    } catch (Exception $e) {
        return array(
            'status' => 'error',
            'message' => 'Error setting theme auto-update: ' . $e->getMessage()
        );
    }
}

/**
 * Set WordPress Plugin Auto-Update Setting
 * 
 * Configures WordPress auto-updates for a specific plugin
 * 
 * @param string $plugin_slug The plugin slug/path
 * @param bool $enabled Whether to enable plugin auto-updates
 * @return array Response with status and message
 */
function _WPCAC_set_plugin_autoupdate($plugin_slug, $enabled) {
    
    if (empty($plugin_slug)) {
        return array(
            'status' => 'error',
            'message' => 'Plugin slug is required'
        );
    }
    
    $plugin_slug = sanitize_text_field($plugin_slug);
    $enabled = (bool) $enabled;
    
    try {
        // Get current plugin auto-update settings
        $plugin_settings = get_option('wpcommand_plugin_autoupdate_settings', array());
        
        // Update the setting for this specific plugin
        $plugin_settings[$plugin_slug] = $enabled;
        
        // Store the updated settings
        update_option('wpcommand_plugin_autoupdate_settings', $plugin_settings);
        
        // Verify the setting was saved
        $saved_settings = get_option('wpcommand_plugin_autoupdate_settings', array());
        if (!isset($saved_settings[$plugin_slug]) || $saved_settings[$plugin_slug] !== $enabled) {
            return array(
                'status' => 'error',
                'message' => 'Failed to save plugin auto-update setting'
            );
        }
        
        return array(
            'status' => 'success',
            'message' => $enabled ? "Auto-updates enabled for plugin: $plugin_slug" : "Auto-updates disabled for plugin: $plugin_slug",
            'plugin_slug' => $plugin_slug,
            'setting_value' => $enabled
        );
        
    } catch (Exception $e) {
        return array(
            'status' => 'error',
            'message' => 'Error setting plugin auto-update: ' . $e->getMessage()
        );
    }
}

/**
 * Initialize WordPress Auto-Update Filter Integration
 * 
 * Sets up filters to control WordPress native auto-update behavior
 * Compatible with WordPress 5.5+
 */
function _WPCAC_init_autoupdate_filters() {
    
    // Only add filters if WordPress supports auto-updates (5.5+)
    if (version_compare(get_bloginfo('version'), '5.5', '>=')) {
        
        // Core auto-update filter
        add_filter('auto_update_core', '_WPCAC_filter_core_autoupdate', 10, 2);
        
        // Plugin auto-update filter
        add_filter('auto_update_plugin', '_WPCAC_filter_plugin_autoupdate', 10, 2);
        
        // Theme auto-update filter
        add_filter('auto_update_theme', '_WPCAC_filter_theme_autoupdate', 10, 2);
    }
}

/**
 * Filter WordPress Core Auto-Updates
 * 
 * Controls core auto-updates based on management application settings
 * 
 * @param bool $update Whether to update (WordPress default)
 * @param object $item Update offer object
 * @return bool Whether to allow the update
 */
function _WPCAC_filter_core_autoupdate($update, $item) {
    
    // Check if automatic updater is completely disabled
    if (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED) {
        return false;
    }
    
    // Get our plugin settings
    $minor_enabled = get_option('wpcommand_core_minor_enabled');
    $major_enabled = get_option('wpcommand_core_major_enabled');
    
    // If no settings are configured, use WordPress defaults
    if ($minor_enabled === false && $major_enabled === false) {
        return $update;
    }
    
    // Determine if this is a major or minor update
    if (isset($item->current) && isset($item->new_version)) {
        $current_parts = explode('.', $item->current);
        $new_parts = explode('.', $item->new_version);
        
        // Major update if first or second version number changes
        $is_major = ($current_parts[0] !== $new_parts[0]) || 
                   (isset($current_parts[1]) && isset($new_parts[1]) && $current_parts[1] !== $new_parts[1]);
        
        if ($is_major) {
            return $major_enabled !== false ? (bool) $major_enabled : false;
        } else {
            return $minor_enabled !== false ? (bool) $minor_enabled : $update;
        }
    }
    
    return $update;
}

/**
 * Filter WordPress Plugin Auto-Updates
 * 
 * Controls plugin auto-updates based on management application settings
 * 
 * @param bool $update Whether to update (WordPress default)
 * @param object $item Update offer object
 * @return bool Whether to allow the update
 */
function _WPCAC_filter_plugin_autoupdate($update, $item) {
    
    // Get plugin settings
    $plugin_settings = get_option('wpcommand_plugin_autoupdate_settings', array());
    
    // Get plugin slug from item
    $plugin_slug = isset($item->slug) ? $item->slug : '';
    if (empty($plugin_slug) && isset($item->plugin)) {
        $plugin_slug = dirname($item->plugin);
    }
    
    // If we have a setting for this specific plugin, use it
    if (!empty($plugin_slug) && isset($plugin_settings[$plugin_slug])) {
        return (bool) $plugin_settings[$plugin_slug];
    }
    
    // Otherwise, use WordPress default
    return $update;
}

/**
 * Filter WordPress Theme Auto-Updates
 * 
 * Controls theme auto-updates based on management application settings
 * 
 * @param bool $update Whether to update (WordPress default)
 * @param object $item Update offer object
 * @return bool Whether to allow the update
 */
function _WPCAC_filter_theme_autoupdate($update, $item) {
    
    // Get theme setting
    $theme_enabled = get_option('wpcommand_theme_autoupdate_enabled');
    
    // If no setting is configured, use WordPress default
    if ($theme_enabled === false) {
        return $update;
    }
    
    return (bool) $theme_enabled;
}

/**
 * Get All Auto-Update Settings
 * 
 * Retrieves all auto-update configuration from WordPress options
 * These settings persist across WordPress updates
 * 
 * @return array Complete auto-update configuration
 */
function _WPCAC_get_all_autoupdate_settings() {
    
    return array(
        'core_minor_enabled' => get_option('wpcommand_core_minor_enabled', false),
        'core_major_enabled' => get_option('wpcommand_core_major_enabled', false),
        'theme_autoupdate_enabled' => get_option('wpcommand_theme_autoupdate_enabled', false),
        'plugin_autoupdate_settings' => get_option('wpcommand_plugin_autoupdate_settings', array()),
        'wp_version' => get_bloginfo('version'),
        'supports_autoupdate' => version_compare(get_bloginfo('version'), '5.5', '>='),
        'autoupdate_disabled' => (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED),
        'wp_auto_update_core_constant' => defined('WP_AUTO_UPDATE_CORE') ? WP_AUTO_UPDATE_CORE : null
    );
}

/**
 * Clear All Auto-Update Settings
 * 
 * Removes all plugin-controlled auto-update settings
 * Used for cleanup or reset functionality
 * 
 * @return bool Success status
 */
function _WPCAC_clear_autoupdate_settings() {
    
    $options_to_clear = array(
        'wpcommand_core_minor_enabled',
        'wpcommand_core_major_enabled', 
        'wpcommand_theme_autoupdate_enabled',
        'wpcommand_plugin_autoupdate_settings'
    );
    
    $success = true;
    foreach ($options_to_clear as $option) {
        if (!delete_option($option)) {
            $success = false;
        }
    }
    
    return $success;
}

/**
 * Generate Auto-Update Status Report Data
 * 
 * Gathers all auto-update related data for return in API response
 * Replaces HTTP callback with direct data return
 * 
 * @param array $additional_data Optional additional data to include in report
 * @return array Complete status report data
 */
function _WPCAC_generate_autoupdate_status_report($additional_data = array()) {
    
    // Gather status data
    $status_data = array(
        'site_url' => get_site_url(),
        'wordpress_version' => get_bloginfo('version'),
        'plugin_version' => defined('WPCAC_VERSION') ? WPCAC_VERSION : '2.3.8',
        'autoupdate_status' => _WPCAC_get_core_autoupdate_status(),
        'all_settings' => _WPCAC_get_all_autoupdate_settings(),
        'timestamp' => current_time('timestamp'),
        'report_type' => 'autoupdate_status'
    );
    
    // Merge any additional data
    if (!empty($additional_data)) {
        $status_data = array_merge($status_data, $additional_data);
    }
    
    return array(
        'status' => 'success',
        'message' => 'Status report generated successfully',
        'report_data' => $status_data
    );
}

// HTTP callback functionality removed - plugin follows request-response pattern
// Status reporting is now handled directly through API responses

/**
 * Generate Setting Change Confirmation Data
 * 
 * Prepares detailed confirmation data for setting changes
 * Returns comprehensive data in API response instead of HTTP callback
 * 
 * @param string $command The command that was executed
 * @param array $result The result of the command execution
 * @param array $original_request Original request data
 * @return array Confirmation data for management application
 */
function _WPCAC_generate_setting_confirmation($command, $result, $original_request = array()) {
    
    // Prepare confirmation data
    $confirmation_data = array(
        'site_url' => get_site_url(),
        'command' => $command,
        'result' => $result,
        'timestamp' => current_time('timestamp'),
        'confirmation_type' => 'setting_change',
        'current_settings' => _WPCAC_get_all_autoupdate_settings(),
        'original_request' => $original_request
    );
    
    return array(
        'status' => 'success',
        'message' => 'Setting change confirmation data generated',
        'confirmation_data' => $confirmation_data
    );
}

/**
 * Enhanced Setting Functions with Comprehensive Status Data
 * 
 * Wrapper functions that include complete status and confirmation data in response
 */
function _WPCAC_set_core_autoupdate_minor_with_confirmation($enabled, $original_request = array()) {
    
    $result = _WPCAC_set_core_autoupdate_minor($enabled);
    
    // Add comprehensive status data if setting was successful
    if ($result['status'] === 'success') {
        $confirmation = _WPCAC_generate_setting_confirmation('set_core_autoupdate_minor', $result, $original_request);
        $result['confirmation_data'] = $confirmation['confirmation_data'];
        $result['current_settings'] = _WPCAC_get_all_autoupdate_settings();
        $result['enhanced_status'] = _WPCAC_get_enhanced_autoupdate_status();
    }
    
    return $result;
}

function _WPCAC_set_core_autoupdate_major_with_confirmation($enabled, $original_request = array()) {
    
    $result = _WPCAC_set_core_autoupdate_major($enabled);
    
    // Add comprehensive status data if setting was successful
    if ($result['status'] === 'success') {
        $confirmation = _WPCAC_generate_setting_confirmation('set_core_autoupdate_major', $result, $original_request);
        $result['confirmation_data'] = $confirmation['confirmation_data'];
        $result['current_settings'] = _WPCAC_get_all_autoupdate_settings();
        $result['enhanced_status'] = _WPCAC_get_enhanced_autoupdate_status();
    }
    
    return $result;
}

function _WPCAC_set_theme_autoupdate_with_confirmation($enabled, $original_request = array()) {
    
    $result = _WPCAC_set_theme_autoupdate($enabled);
    
    // Add comprehensive status data if setting was successful
    if ($result['status'] === 'success') {
        $confirmation = _WPCAC_generate_setting_confirmation('set_theme_autoupdate', $result, $original_request);
        $result['confirmation_data'] = $confirmation['confirmation_data'];
        $result['current_settings'] = _WPCAC_get_all_autoupdate_settings();
        $result['enhanced_status'] = _WPCAC_get_enhanced_autoupdate_status();
    }
    
    return $result;
}

function _WPCAC_set_plugin_autoupdate_with_confirmation($plugin_slug, $enabled, $original_request = array()) {
    
    $result = _WPCAC_set_plugin_autoupdate($plugin_slug, $enabled);
    
    // Add comprehensive status data if setting was successful
    if ($result['status'] === 'success') {
        $confirmation = _WPCAC_generate_setting_confirmation('set_plugin_autoupdate', $result, $original_request);
        $result['confirmation_data'] = $confirmation['confirmation_data'];
        $result['current_settings'] = _WPCAC_get_all_autoupdate_settings();
        $result['enhanced_status'] = _WPCAC_get_enhanced_autoupdate_status();
    }
    
    return $result;
}

/**
 * WordPress Version Compatibility Checks
 * 
 * Ensures plugin functionality works across different WordPress versions
 * Handles graceful degradation for older versions
 * 
 * @return array Compatibility status and available features
 */
function _WPCAC_check_wordpress_compatibility() {
    
    $wp_version = get_bloginfo('version');
    $compatibility = array(
        'wp_version' => $wp_version,
        'supports_native_autoupdate' => false,
        'supports_plugin_autoupdate' => false,
        'supports_theme_autoupdate' => false,
        'supports_core_major_minor_split' => false,
        'fallback_mode' => false,
        'compatibility_notes' => array()
    );
    
    // Check for WordPress 5.5+ (native auto-update support)
    if (version_compare($wp_version, '5.5', '>=')) {
        $compatibility['supports_native_autoupdate'] = true;
        $compatibility['supports_plugin_autoupdate'] = true;
        $compatibility['supports_theme_autoupdate'] = true;
        $compatibility['compatibility_notes'][] = 'Full native auto-update support available';
    }
    
    // Check for WordPress 5.6+ (enhanced core auto-update controls)
    if (version_compare($wp_version, '5.6', '>=')) {
        $compatibility['supports_core_major_minor_split'] = true;
        $compatibility['compatibility_notes'][] = 'Enhanced core auto-update controls available';
    }
    
    // Check for older versions (fallback mode)
    if (version_compare($wp_version, '5.5', '<')) {
        $compatibility['fallback_mode'] = true;
        $compatibility['compatibility_notes'][] = 'Running in fallback mode - native auto-updates not available';
        $compatibility['compatibility_notes'][] = 'Settings will be stored but not applied until WordPress 5.5+';
    }
    
    // Check for very old versions
    if (version_compare($wp_version, '5.0', '<')) {
        $compatibility['compatibility_notes'][] = 'WARNING: WordPress version may not be fully supported';
    }
    
    // Check for required functions
    $required_functions = array(
        'wp_remote_post' => 'HTTP API support',
        'get_option' => 'Options API support', 
        'update_option' => 'Options API support',
        'wp_schedule_event' => 'Cron API support'
    );
    
    $compatibility['missing_functions'] = array();
    foreach ($required_functions as $function => $description) {
        if (!function_exists($function)) {
            $compatibility['missing_functions'][$function] = $description;
            $compatibility['compatibility_notes'][] = "Missing function: {$function} ({$description})";
        }
    }
    
    // Check if constants are problematic
    $compatibility['constant_conflicts'] = array();
    if (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED) {
        $compatibility['constant_conflicts']['AUTOMATIC_UPDATER_DISABLED'] = 'All automatic updates disabled by constant';
        $compatibility['compatibility_notes'][] = 'AUTOMATIC_UPDATER_DISABLED constant is blocking auto-updates';
    }
    
    if (defined('WP_AUTO_UPDATE_CORE')) {
        $compatibility['constant_conflicts']['WP_AUTO_UPDATE_CORE'] = 'Core updates controlled by constant: ' . var_export(WP_AUTO_UPDATE_CORE, true);
        $compatibility['compatibility_notes'][] = 'WP_AUTO_UPDATE_CORE constant may override plugin settings';
    }
    
    return $compatibility;
}

/**
 * Get Compatibility-Aware Auto-Update Status
 * 
 * Enhanced version of status reporting that includes compatibility information
 * 
 * @return array Enhanced status with compatibility data
 */
function _WPCAC_get_enhanced_autoupdate_status() {
    
    $base_status = _WPCAC_get_core_autoupdate_status();
    $compatibility = _WPCAC_check_wordpress_compatibility();
    $all_settings = _WPCAC_get_all_autoupdate_settings();
    
    return array(
        'core_status' => $base_status,
        'compatibility' => $compatibility,
        'all_settings' => $all_settings,
        'plugin_version' => defined('WPCAC_VERSION') ? WPCAC_VERSION : '2.3.8',
        'effective_settings' => _WPCAC_get_effective_settings($compatibility)
    );
}

/**
 * Get Effective Settings Based on WordPress Version
 * 
 * Returns what settings will actually be applied given the current WordPress version
 * 
 * @param array $compatibility Compatibility information
 * @return array Effective settings that will be applied
 */
function _WPCAC_get_effective_settings($compatibility) {
    
    $stored_settings = _WPCAC_get_all_autoupdate_settings();
    $effective = array(
        'core_minor_will_apply' => false,
        'core_major_will_apply' => false,
        'theme_autoupdate_will_apply' => false,
        'plugin_autoupdate_will_apply' => false,
        'reason' => ''
    );
    
    // If in fallback mode, none of the settings will apply
    if ($compatibility['fallback_mode']) {
        $effective['reason'] = 'WordPress version ' . $compatibility['wp_version'] . ' does not support native auto-updates';
        return $effective;
    }
    
    // If automatic updater is disabled, nothing will work
    if (isset($compatibility['constant_conflicts']['AUTOMATIC_UPDATER_DISABLED'])) {
        $effective['reason'] = 'AUTOMATIC_UPDATER_DISABLED constant blocks all auto-updates';
        return $effective;
    }
    
    // Check what will actually work
    if ($compatibility['supports_native_autoupdate']) {
        $effective['core_minor_will_apply'] = ($stored_settings['core_minor_enabled'] !== false);
        $effective['core_major_will_apply'] = ($stored_settings['core_major_enabled'] !== false);
        $effective['theme_autoupdate_will_apply'] = ($stored_settings['theme_autoupdate_enabled'] !== false);
        $effective['plugin_autoupdate_will_apply'] = !empty($stored_settings['plugin_autoupdate_settings']);
        $effective['reason'] = 'Native auto-update support available';
    }
    
    return $effective;
}

/**
 * Enhanced Input Validation and Sanitization
 * 
 * Comprehensive validation for all auto-update related inputs
 * 
 * @param string $input_type Type of input to validate
 * @param mixed $value Value to validate
 * @return array Validation result with sanitized value or error
 */
function _WPCAC_validate_input($input_type, $value) {
    
    $result = array(
        'valid' => false,
        'sanitized_value' => null,
        'error' => ''
    );
    
    switch ($input_type) {
        
        case 'boolean_enabled':
            // Validate boolean values for enabled/disabled settings
            if (is_bool($value)) {
                $result['valid'] = true;
                $result['sanitized_value'] = $value;
            } elseif (is_string($value)) {
                $lower_value = strtolower(trim($value));
                if (in_array($lower_value, array('1', 'true', 'yes', 'on'), true)) {
                    $result['valid'] = true;
                    $result['sanitized_value'] = true;
                } elseif (in_array($lower_value, array('0', 'false', 'no', 'off', ''), true)) {
                    $result['valid'] = true;
                    $result['sanitized_value'] = false;
                } else {
                    $result['error'] = 'Invalid boolean value: must be true, false, 1, 0, yes, no, on, or off';
                }
            } elseif (is_numeric($value)) {
                $result['valid'] = true;
                $result['sanitized_value'] = (bool) intval($value);
            } else {
                $result['error'] = 'Invalid boolean value: must be true, false, 1, or 0';
            }
            break;
            
        case 'plugin_slug':
            // Validate plugin slug format
            if (empty($value)) {
                $result['error'] = 'Plugin slug cannot be empty';
                break;
            }
            
            $sanitized = sanitize_text_field(trim($value));
            
            // Plugin slugs should be reasonable length and format
            if (strlen($sanitized) > 100) {
                $result['error'] = 'Plugin slug too long (max 100 characters)';
            } elseif (!preg_match('/^[a-zA-Z0-9\-_\/\.]+$/', $sanitized)) {
                $result['error'] = 'Invalid plugin slug format: only letters, numbers, hyphens, underscores, forward slashes, and periods allowed';
            } else {
                $result['valid'] = true;
                $result['sanitized_value'] = $sanitized;
            }
            break;
            
        case 'api_key':
            // Validate API key format
            if (empty($value)) {
                $result['error'] = 'API key cannot be empty';
                break;
            }
            
            $sanitized = sanitize_text_field(trim($value));
            
            if (strlen($sanitized) < 10) {
                $result['error'] = 'API key too short (minimum 10 characters)';
            } elseif (strlen($sanitized) > 200) {
                $result['error'] = 'API key too long (maximum 200 characters)';
            } else {
                $result['valid'] = true;
                $result['sanitized_value'] = $sanitized;
            }
            break;
            
        case 'site_url':
            // Validate site URL
            if (empty($value)) {
                $result['error'] = 'Site URL cannot be empty';
                break;
            }
            
            $sanitized = esc_url_raw(trim($value));
            
            if (!filter_var($sanitized, FILTER_VALIDATE_URL)) {
                $result['error'] = 'Invalid URL format';
            } elseif (!preg_match('/^https?:\/\//', $sanitized)) {
                $result['error'] = 'URL must use HTTP or HTTPS protocol';
            } else {
                $result['valid'] = true;
                $result['sanitized_value'] = $sanitized;
            }
            break;
            
        default:
            $result['error'] = 'Unknown validation type: ' . $input_type;
            break;
    }
    
    return $result;
}

/**
 * Network Request Error Handling
 * 
 * Comprehensive error handling for wp_remote_post requests
 * 
 * @param array|WP_Error $response Response from wp_remote_post
 * @param string $context Context for error logging
 * @return array Standardized error response
 */
function _WPCAC_handle_network_error($response, $context = '') {
    
    $error_response = array(
        'status' => 'error',
        'error_type' => 'network_error',
        'context' => $context,
        'timestamp' => current_time('timestamp')
    );
    
    if (is_wp_error($response)) {
        $error_response['message'] = 'Network request failed: ' . $response->get_error_message();
        $error_response['error_code'] = $response->get_error_code();
        $error_response['wp_error'] = true;
        
        // Log error if debugging is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'WPCAC Network Error [%s]: %s (Code: %s)', 
                $context, 
                $response->get_error_message(), 
                $response->get_error_code()
            ));
        }
        
    } else {
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        $error_response['message'] = sprintf('HTTP request failed with status code: %d', $response_code);
        $error_response['http_code'] = $response_code;
        $error_response['response_body'] = $response_body;
        $error_response['wp_error'] = false;
        
        // Add specific error messages for common HTTP codes
        switch ($response_code) {
            case 401:
                $error_response['message'] = 'Authentication failed: Invalid API key or unauthorized access';
                break;
            case 403:
                $error_response['message'] = 'Access forbidden: Permission denied';
                break;
            case 404:
                $error_response['message'] = 'Endpoint not found: The requested API endpoint does not exist';
                break;
            case 429:
                $error_response['message'] = 'Rate limit exceeded: Too many requests';
                break;
            case 500:
                $error_response['message'] = 'Server error: Internal server error occurred';
                break;
            case 502:
            case 503:
            case 504:
                $error_response['message'] = 'Service unavailable: Management application is temporarily unavailable';
                break;
        }
        
        // Log HTTP errors if debugging is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'WPCAC HTTP Error [%s]: HTTP %d - %s', 
                $context, 
                $response_code,
                $error_response['message']
            ));
        }
    }
    
    return $error_response;
}

/**
 * Exception Handler for Auto-Update Functions
 * 
 * Centralized exception handling with logging and user-friendly messages
 * 
 * @param Exception $exception The caught exception
 * @param string $context Context where exception occurred
 * @return array Standardized error response
 */
function _WPCAC_handle_exception($exception, $context = '') {
    
    $error_response = array(
        'status' => 'error',
        'error_type' => 'exception',
        'message' => 'An unexpected error occurred: ' . $exception->getMessage(),
        'context' => $context,
        'timestamp' => current_time('timestamp')
    );
    
    // Log the full exception if debugging is enabled
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log(sprintf(
            'WPCAC Exception [%s]: %s in %s:%d\nStack trace:\n%s',
            $context,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        ));
    }
    
    return $error_response;
}

/**
 * Plugin Deactivation Cleanup
 * 
 * Cleans up any scheduled events or lingering hooks when plugin is deactivated
 */
function _WPCAC_plugin_deactivation_cleanup() {
    
    // Clear any scheduled cron events that may have been created by previous versions
    wp_clear_scheduled_hook('wpcac_autoupdate_status_report');
    
    // Clean up any admin status report tracking
    delete_option('wpcac_last_admin_status_report');
    
    // Log cleanup if debugging enabled
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('WPCAC: Plugin deactivation cleanup completed');
    }
}

/**
 * Plugin Activation Cleanup
 * 
 * Cleans up any lingering scheduled events from previous versions when plugin is activated
 */
function _WPCAC_plugin_activation_cleanup() {
    
    // Clear any scheduled cron events that may have been created by previous versions
    wp_clear_scheduled_hook('wpcac_autoupdate_status_report');
    
    // Clean up any admin status report tracking from previous versions
    delete_option('wpcac_last_admin_status_report');
    
    // Log cleanup if debugging enabled
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('WPCAC: Plugin activation cleanup completed - removed HTTP callback remnants');
    }
}

// Register activation and deactivation hooks
register_activation_hook(__FILE__, '_WPCAC_plugin_activation_cleanup');
register_deactivation_hook(__FILE__, '_WPCAC_plugin_deactivation_cleanup');
