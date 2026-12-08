<?php
/**
 * Plugin Name: EDD - Courses
 * Description: Create Courses with Easy Digital Downloads.
 * Author: ibenic
 * Author URI: https://ibenic.com
 * Version: 0.1.1
 * Text domain: edd-courses
 * Domain Path: languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

// Create a helper function for easy SDK access.
function ec_fs() {
    global $ec_fs;

    if ( ! isset( $ec_fs ) ) {
        // Include Freemius SDK.
        require_once dirname(__FILE__) . '/freemius/start.php';

        $ec_fs = fs_dynamic_init( array(
            'id'                  => '2784',
            'slug'                => 'edd-courses',
            'type'                => 'plugin',
            'public_key'          => 'pk_e63d765dabd1525090e5f8586b1eb',
            'is_premium'          => false,
            'has_addons'          => false,
            'has_paid_plans'      => false,
            'menu'                => array(
                'slug'           => 'edit.php?post_type=courses',
                'contact'        => false,
                'support'        => false,
            ),
        ) );
    }

    return $ec_fs;
}

// Init Freemius.
ec_fs();
// Signal that SDK was initiated.
do_action( 'ec_fs_loaded' );

/**
 * Final class
 */
final class EDD_Courses {

    /**
     * Constructor
     */
    public function __construct() {
        $this->setup_constants();
        $this->includes();
        $this->hooks(); 
    }

    public function run() {
        new EDDC_Rewrite_Rules();
        new EDDC_Cart();

        if ( ! class_exists( 'Easy_Digital_Downloads' ) ) { return; }

        new EDDC_Templating();
    }

    /**
     * Hooking
     * @return void
     */
    private function hooks() {
        add_action( 'plugins_loaded', array( $this, 'include_dependencies' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public_scripts' ) );
        add_action( 'plugins_loaded', array( $this, 'run' ), 99  );
    }

    /**
     * Enqueue Public scripts
     *
     * @return void
     */
    public function enqueue_public_scripts() {
        wp_enqueue_script( 'edd-course-js', trailingslashit( EDDC_PLUGIN_URL ) . 'assets/public.js' );
        wp_enqueue_style( 'edd-course-css', trailingslashit( EDDC_PLUGIN_URL ) . 'assets/public.css' );
    }

    /**
     * Including files that are depending on EDD or other.
     *
     * @return void
     */
    public function include_dependencies() {
        if ( ! class_exists( 'Easy_Digital_Downloads' ) ) { return; }

        include 'includes/class-eddc-student.php';

        include 'includes/functions-student.php';

        include 'includes/functions-template.php';

        include 'includes/class-eddc-templating.php';
    }

    /**
     * Including the dependencies and all files.
     *
     * @access private
     * @since  0.1.0
     * @return void
     */
    private function includes() {
        include 'includes/abstracts/class-eddc-post-type.php';
        include 'includes/class-eddc-installer.php';
        include 'includes/class-eddc-post-types.php';
        include 'includes/class-eddc-course.php';
        include 'includes/class-eddc-course-item.php';
        include 'includes/class-eddc-lesson.php';
        include 'includes/class-eddc-rewrite-rules.php';
        include 'includes/class-eddc-course-item-factory.php';
        include 'includes/class-eddc-cart.php';

        include 'includes/functions-download.php';
        include 'includes/functions-courses.php';
        include 'includes/functions-lessons.php';

        if ( is_admin() ) {
            include 'includes/abstracts/class-eddc-metabox.php';
            include 'includes/abstracts/class-eddc-columns.php';
            include 'includes/admin/class-eddc-admin.php';
        }
    }
    
    /**
     * Setup plugin constants.
     *
     * @access private
     * @since 0.1.0
     * @return void
     */
    private function setup_constants() {

        // Plugin version.
        if ( ! defined( 'EDDC_VERSION' ) ) {
            define( 'EDDC_VERSION', '0.1.1' );
        }

        // Plugin Folder Path.
        if ( ! defined( 'EDDC_PLUGIN_DIR' ) ) {
            define( 'EDDC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
        }

        // Plugin Folder URL.
        if ( ! defined( 'EDDC_PLUGIN_URL' ) ) {
            define( 'EDDC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
        }

        // Plugin Root File.
        if ( ! defined( 'EDDC_PLUGIN_FILE' ) ) {
            define( 'EDDC_PLUGIN_FILE', __FILE__ );
        }
    }
}

new EDD_Courses();