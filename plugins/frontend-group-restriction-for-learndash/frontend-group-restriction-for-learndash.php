<?php
/**
 * Plugin Name: Frontend group restriction for LearnDash
 * Plugin URI: ldninjas.com
 * Description: The add-on is designed to allow Group leaders to restrict Courses and lessons for their assigned groups.
 * Version: 1.1
 * Author: LDninjas
 * Plugin URI: https://ldninjas.com/ld-plugins/
 * Author URI: https://ldninjas.com
 * Text Domain: frontend-group-restriction-for-LearnDash
 */

if( ! defined( 'ABSPATH' ) ) exit;

include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

if( function_exists( 'is_plugin_active' ) ) {

    if( is_plugin_active( 'sfwd-lms/sfwd_lms.php' ) ) {

       if ( ! function_exists( 'fgrfl_fs' ) ) {
        // Create a helper function for easy SDK access.
            function fgrfl_fs() {
              global $fgrfl_fs;  
                
              if ( ! isset( $fgrfl_fs ) ) {
                    // Include Freemius SDK.
                    require_once dirname(__FILE__) . '/freemius/start.php';

                    $fgrfl_fs = fs_dynamic_init( array(
                        'id'                  => '9079',
                        'slug'                => 'group-restriction',
                        'type'                => 'plugin',
                        'public_key'          => 'pk_d0d3250e59db341f5d7ebc426adfd',
                        'is_premium'          => false,
                        'has_addons'          => false,
                        'has_paid_plans'      => false,
                        'menu'                => array(
                            'slug'           => 'group-restriction',
                            'account'        => false,
                            'parent'         => array(
                                'slug' => 'learndash-lms',
                            ),
                        ),
                    ) );
                }

                return $fgrfl_fs;
            }

            // Init Freemius.
            fgrfl_fs();
            // Signal that SDK was initiated.
            do_action( 'fgrfl_fs_loaded' );
        }
    }  
}

/**
 * Class Front_End_Group_Restriction
 */
class Front_End_Group_Restriction {

    const VERSION = '1.1';
    
    /**
     * @var self
     */
    private static $instance = null;

    /**
     * @since 1.0
     * @return $this
     */
    public static function instance() {

        if ( is_null( self::$instance ) && ! ( self::$instance instanceof Front_End_Group_Restriction ) ) {
            self::$instance = new self;

            self::$instance->setup_constants();
            self::$instance->includes();
        }
        
        return self::$instance;
    }

    /**
     * Plugin Constants
    */
    private function setup_constants() {

        /**
         * Directory
        */
        define( 'FGR_DIR', plugin_dir_path ( __FILE__ ) );
        define( 'FGR_DIR_FILE', FGR_DIR . basename ( __FILE__ ) );
        define( 'FGR_INCLUDES_DIR', trailingslashit ( FGR_DIR . 'includes' ) );
        define( 'FGR_TEMPLATES_DIR', trailingslashit ( FGR_DIR . 'templates' ) );
        define( 'FGR_BASE_DIR', plugin_basename(__FILE__));

        /**
         * URLs
        */
        define( 'FGR_URL', trailingslashit ( plugins_url ( '', __FILE__ ) ) );
        define( 'FGR_ASSETS_URL', trailingslashit ( FGR_URL . 'assets' ) );

        /**
         * plugin version
         */
        define( 'FGR_VERSION', self::VERSION );
    }

    /**
     * Plugin includes
     */
    private function includes() {

        if( file_exists( FGR_INCLUDES_DIR . 'admin/class-fgr-admin.php' ) ) {

            require FGR_INCLUDES_DIR . 'admin/class-fgr-admin.php';
        }

        if( FGR_INCLUDES_DIR . 'class-fgr-helper.php' ) {

            require FGR_INCLUDES_DIR . 'class-fgr-helper.php';
        }

        if( file_exists( FGR_INCLUDES_DIR . 'class-fgr-shortcode.php' ) ) {

            require FGR_INCLUDES_DIR . 'class-fgr-shortcode.php';
        }
    }
}

/**
 * Display admin notifications if dependency not found.
 */
function fgr_ready() {

    if( ! is_admin() ) {
        return;
    }

    if( ! class_exists( 'SFWD_LMS' ) ) {
        deactivate_plugins ( plugin_basename ( __FILE__ ), true );
        $class = 'notice is-dismissible error';
        $message = __( 'Frontend group restriction for LearnDash add-on requires LearnDash to be activated.', 'frontend-group-restriction-for-LearnDash' );
        printf ( '<div id="message" class="%s"> <p>%s</p></div>', $class, $message );
    }
}

/**
 * @return bool
 */
function FGR() {

    if ( ! class_exists( 'SFWD_LMS' ) ) {
        add_action( 'admin_notices', 'fgr_ready' );
        return false;
    }

    return Front_End_Group_Restriction::instance();
}
add_action( 'plugins_loaded', 'FGR' );