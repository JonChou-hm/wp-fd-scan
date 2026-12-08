<?php 
/**
 * Plugin Name: Taskbuilder
 * Plugin URI: https://taskbuilder.net/
 * Description: Modern project and task management for WordPress with List and Kanban views, task tracking, and team collaboration.
 * Version: 7.1.0
 * Author: Taskbuilder Team
 * Author URI: https://taskbuilder.net/
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * Text Domain: taskbuilder
 * Domain Path: /lang
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'WP_Taskbuilder' ) ) :
  
  final class WP_Taskbuilder {
    public $version    = '7.1.0';
    public function __construct() {
      // define global constants
      $this->define_constants();
      // Include required files and classes
      $this->includes();
      add_action( 'init', array($this,'load_textdomain') );
      add_action( 'init', array( $this, 'wppm_check_download_file') );
      register_activation_hook( __FILE__, array($this,'activate') );
      register_deactivation_hook( __FILE__, array($this,'deactivate') );
    }

    /**
     * No setup wizard: tables, migrations and defaults are handled by WPPM_Install
     * (runs on every load until wppm_version matches). Activation only flags a one-time
     * redirect to the Taskbuilder dashboard (WPPM_Admin::wppm_activation_redirect).
     */
    public function activate( $network_wide = false ) {
      if ( ! $network_wide ) {
        set_transient( 'wppm_activation_redirect', get_current_user_id(), 60 );
      }
    }
    
    function define_constants() {
      $this->define('WPPM_STORE_URL', 'https://taskbuilder.net/');
      $this->define('WPPM_PLUGIN_FILE', __FILE__);
      $this->define('WPPM_ABSPATH', dirname(__FILE__) . '/');
      $this->define('WPPM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
      $this->define('WPPM_PLUGIN_BASENAME', plugin_basename(__FILE__));
      $this->define('WPPM_VERSION', $this->version);
      // Cache-busting version for CSS/JS: changes whenever an asset file changes, so
      // browsers never keep an outdated stylesheet after an update (WPPM_VERSION alone
      // stays the same between releases).
      $this->define('WPPM_ASSET_VERSION', $this->version . '.' . $this->asset_mtime());
    }

    // Newest modification time of the plugin's own CSS/JS files.
    private function asset_mtime() {
      $mtime = 0;
      foreach ( array( 'asset/css/*.css', 'asset/js/*.js' ) as $pattern ) {
        foreach ( (array) glob( dirname( __FILE__ ) . '/' . $pattern ) as $file ) {
          $mtime = max( $mtime, (int) @filemtime( $file ) );
        }
      }
      return $mtime;
    }
    
    function load_textdomain(){
      $locale = apply_filters( 'plugin_locale', get_locale(), 'taskbuilder' );
      load_textdomain( 'taskbuilder', WP_LANG_DIR . '/taskbuilder/taskbuilder-' . $locale . '.mo' );
      load_plugin_textdomain( 'taskbuilder', false, plugin_basename( dirname( __FILE__ ) ) . '/lang' );
    }

    public function includes() {
      include_once( WPPM_ABSPATH . 'includes/wppm-install.php' );
      include_once( WPPM_ABSPATH . 'includes/class-wppm-functions.php' );
      include( WPPM_ABSPATH.'includes/wppm_cron.php' );
      include_once( WPPM_ABSPATH . 'includes/wppm_actions.php' );
      include_once( WPPM_ABSPATH . 'includes/wppm-pro-addons.php' );
      include_once( WPPM_ABSPATH . 'includes/class-wppm-ai.php' ); // AI Assistant (AJAX runs for admin and front-end pages).
      if ($this->is_request('admin')) {
        include_once( WPPM_ABSPATH . 'includes/class-wppm-admin.php' );
        include_once( WPPM_ABSPATH . 'includes/class-wppm-profile-update.php' );
        include_once( WPPM_ABSPATH . 'includes/admin/wppm-deactivation-feedback.php' );
      }
      if ($this->is_request('frontend')) {
        include_once( WPPM_ABSPATH . 'includes/class-wppm-frontend.php' );
      }
      
    }

    public function define($name, $value) {
      if (!defined($name)) {
          define($name, $value);
      }
    }
    
    public function is_request($type) {
      switch ($type) {
        case 'admin' :
            return is_admin();
        case 'frontend' :
            return (!is_admin() || defined('DOING_AJAX') ) && !defined('DOING_CRON');
      }
    }

    public function wppm_check_download_file(){
      global $wpdb,$wppmfunction;
      if( isset($_REQUEST['wppm_attachment']) && isset($_REQUEST['tid']) && isset($_REQUEST['tac'])){
        $attach_id = intval(sanitize_text_field(wp_unslash($_REQUEST['wppm_attachment'])));
        $auth_code = (sanitize_text_field(wp_unslash($_REQUEST['tac'])));
        $task_id = intval(sanitize_text_field(wp_unslash($_REQUEST['tid'])));
        $task_auth_code = $wppmfunction->get_task_fields($task_id,'task_auth_code');
        $task_auth_code = sanitize_text_field($task_auth_code);
        if($task_auth_code == $auth_code){
          $this->wppm_file_download($attach_id);
    		} 
      }elseif( isset($_REQUEST['wppm_attachment']) && isset($_REQUEST['pid']) && isset($_REQUEST['pac'])){
        $attach_id = intval(sanitize_text_field(wp_unslash($_REQUEST['wppm_attachment'])));
        $auth_code = (sanitize_text_field(wp_unslash($_REQUEST['pac'])));
        $proj_id = intval(sanitize_text_field(wp_unslash($_REQUEST['pid'])));
        $proj_auth_code = $wppmfunction->get_project_fields($proj_id,'project_auth_code');
        $proj_auth_code = sanitize_text_field($proj_auth_code);
        // Emails sent before the fix carry the old project meta code; keep those links working.
        $proj_meta_auth_code = sanitize_text_field( (string) $wppmfunction->get_project_meta($proj_id,'project_auth_code',true) );
        if( $auth_code !== '' && ( $proj_auth_code === $auth_code || $proj_meta_auth_code === $auth_code ) ){
          $this->wppm_file_download($attach_id);
    		} 
      }
    }

    public function wppm_file_download($attach_id){
      include WPPM_ABSPATH.'includes/admin/attachment/wppm_download_attachment.php';
    }

    public function deactivate() {
      // Remove cron jobs
      WPPMCron::wppm_unschedule_events();
    }

  }
  
endif;

new WP_Taskbuilder();
