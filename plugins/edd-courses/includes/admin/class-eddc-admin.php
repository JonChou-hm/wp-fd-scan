<?php
/**
 * EDD Courses Admin
 */

if ( ! defined( 'ABSPATH' ) ) { return; }

class EDDC_Admin {

    /**
     * Constructor
     */
    public function __construct() {
        $this->includes();
        $this->hooks();
        $this->run();
    }

    /**
     * Admin includes
     *
     * @return void
     */
    public function includes() {
        include_once 'courses/class-eddc-courses-metabox.php';
        include_once 'courses/class-eddc-courses-ajax.php';

        include_once 'lessons/class-eddc-lessons-columns.php';
        include_once 'lessons/class-eddc-lessons-metabox.php';

        include_once 'modules/class-eddc-modules-columns.php';
    }

    /**
     * Run the admin dependencies.
     *
     * @return void
     */
    public function run() {
        new EDDC_Courses_Metabox();
        new EDDC_Lessons_Columns();
        new EDDC_Lessons_Metabox();
        new EDDC_Modules_Columns();
    }

    /**
     * Actions and filters
     *
     * @return void
     */
    public function hooks() {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
        add_action( 'admin_notices', array( $this, 'check_for_edd' ) );

        /** EDD Settings */
        add_filter( 'edd_settings_tabs', array( $this, 'add_settings_tab' ) );
        add_filter( 'edd_registered_settings', array( $this, 'register_settings' ) );
        add_filter( 'edd_settings_sections', array( $this, 'register_sections' ) );
    }

    /**
     * Register Settings
     *
     * @param array $settings
     * @return array
     */
    public function register_sections( $sections ) {
        $sections['courses'] = apply_filters( 'eddc_sections', array(
            'main' => __( 'General', 'edd-courses' )
        ));
        return $sections;
    }

    /**
     * Register Settings
     *
     * @param array $settings
     * @return array
     */
    public function register_settings( $settings ) {
        $settings['courses'] = apply_filters( 'eddc_registered_settings', array(
            'main' => array(
                'eddc_use_header_footer' => array(
                    'id'   => 'eddc_use_header_footer',
                    'name' => __( 'Site Layout', 'easy-digital-downloads' ),
                    'desc' => __( 'Use the Site Header & Footer when viewing Course Items', 'easy-digital-downloads' ),
                    'type' => 'checkbox',
                ),
            )
        ));
        return $settings;
    }

    /**
     * Add the Settings Tab
     *
     * @param array $tabs
     * @return void
     */
    public function add_settings_tab( $tabs ) {
        $tabs['courses'] = __( 'Courses', 'edd-courses' );
        return $tabs;
    }

    /**
     * Check for EDD
     *
     * @return void
     */
    public function check_for_edd() {
        if ( class_exists( 'Easy_Digital_Downloads' ) ) { return; }

        ?>
        <div class="notice notice-error">
            <p><?php _e( 'EDD Courses needs Easy Digital Downloads plugin to be installed.', 'edd-courses' ); ?></p>
        </div>
        <?php
    }

    /**
     * Enqueueing the scripts and styles.
     *
     * @param string $hook
     * @return void
     */
    public function enqueue( $hook ) {
        global $post;
        $screen     = get_current_screen();
        $screenType = $screen ? $screen->post_type : false;
        $enqueue    = false;
        $course_id  = 0;

        if ( $screenType && 'post' === $screen->base && ( 'courses' === $screenType || 'download' === $screenType ) ) {
            $enqueue = true;

            if ( 'courses' === $screenType ) {
                $course_id = $post->ID;
            } else {
                $course_id = eddc_get_course_id_by_download( $post->ID );
            }
        }

        if ( $screenType && 'post' === $screen->base && 'lesson' === $screenType ) {
            $enqueue = true;
        }
        
        if ( $enqueue ) {
            wp_enqueue_script( 'edd-courses-js', trailingslashit( EDDC_PLUGIN_URL ) . 'assets/admin.js', array( 'jquery' ), EDDC_VERSION, true );
            wp_enqueue_style( 'edd-courses-css', trailingslashit( EDDC_PLUGIN_URL ) . 'assets/admin.css', array(), EDDC_VERSION );

            wp_localize_script( 'edd-courses-js', 'eddc', array(
                'course_id' => absint( $course_id ),
                'ajaxurl'   => admin_url('admin-ajax.php'),
                'edit_post_link' => admin_url('post.php?post=%d&action=edit'),
                'edit_term_link' => admin_url('term.php?taxonomy=module&tag_ID=%d&post_type=courses'),
                'nonce'     => wp_create_nonce( 'eddc-admin' ),
            ));
        }
    }
}

new EDDC_Admin();