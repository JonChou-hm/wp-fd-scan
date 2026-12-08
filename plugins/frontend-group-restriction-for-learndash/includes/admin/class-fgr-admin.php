<?php

/**
 * Admin template for group restirction
 */
if( ! defined( 'ABSPATH' ) ) exit;

/**
 * Class FGR_Admin
 */
class FGR_Admin {
    
    /**
     * @var self
     */
    private static $instance = null;

    /**
     * @since 1.0
     * @return $this
     */
    public static function instance() {

        if ( is_null( self::$instance ) && ! ( self::$instance instanceof FGR_Admin ) ) {
            self::$instance = new self;

            self::$instance->hooks();
        }
        
        return self::$instance;
    }

    /**
     * Plugin hooks
     */
    private function hooks() {
        
        add_action( 'admin_menu', [ $this, 'fgr_group_restriction_admin_page' ] );
        add_action( 'admin_post_restriction_setting_page', [ $this, 'fgr_save_restriction_msg' ] );
        add_action( 'admin_notices', [ $this, 'fgr_setting_saved_notice' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'fgr_back_end_scripts' ] );
    }

    /**
     * Enqueue backend scripts
     *
     * @return bool
     */    
    public function fgr_back_end_scripts() {

        $screen = get_current_screen();
        if( $screen && $screen->id == 'learndash-lms_page_group-restriction' ) {

            /**
             * enqueue admin css
             */
            wp_enqueue_style( 'frg-backend-css', FGR_ASSETS_URL . 'css/backend.css', [], FGR_VERSION, null );
        }  
    }

    /**
     * Add restriction page in admin panel
     */
    public function fgr_group_restriction_admin_page() {

        /**
         * Register a menu page.
         *
         * @see add_sub_menu_page()
         */
        add_submenu_page(
            'learndash-lms',
            __( 'Group Restriction', 'frontend-group-restriction-for-LearnDash' ),
            __( 'Group Restriction', 'frontend-group-restriction-for-LearnDash' ),
            'manage_options',
            'group-restriction',
            [ $this,'fgr_restriction_page_content'],
        );
    }

    /**
     * Restriction page content
     */
    public function fgr_restriction_page_content() {

        $msg_value = !empty( get_option( 'fgr_restriction_message' ) ) ? get_option( 'fgr_restriction_message' ) : __( 'It is Restricted', 'frontend-group-restriction-for-LearnDash' );

        ?>
        <div class="wrap">
            <form class="restriction-page-form" method="post" action="<?php echo admin_url( 'admin-post.php' ) ?>">
                <table class="form-table">
                    <tbody>
                        <h3><?php _e( 'Front End Group Leader Restriction :', 'frontend-group-restriction-for-LearnDash' ); ?></h3>
                        <!-- restriction page option -->
                        <tr>
                            <th><?php _e( 'Restriction Shortcode :', 'frontend-group-restriction-for-LearnDash' ); ?></th>
                            <td><code>[frontend_group_restriction]</code></td>
                        </tr>
                        <tr>
                            <th><?php _e( 'Restriction Message :', 'frontend-group-restriction-for-LearnDash' ); ?></th>
                            <td>
                                <textarea name="group-leader-restriction" rows="4" cols="50"><?php echo esc_html( $msg_value ); ?></textarea>
                            </td>
                        </tr>
                        <!-- end restriction page option -->

                    </tbody>
                </table>
                <input type="submit" name="restriction_submit" value="<?php echo __( 'Save Setting', 'frontend-group-restriction-for-LearnDash' ); ?>" class="restriction-btn button-primary">
                <input type="hidden" name="action" value="restriction_setting_page">

                <?php
                /**
                 * Retrieve or display nonce hidden field for forms.
                 */
                wp_nonce_field( 'fgr_restriction_nonce', 'fgr_restriction_nonce_field' );
                ?>
            </form>
        </div>
        <!-- message area html -->
        <?php
    }

    /**
     * Save Restriction page content
     */
    public function fgr_save_restriction_msg() {

        if( isset( $_POST['restriction_submit'] ) &&
            current_user_can( 'manage_options' ) &&
            ! empty( $_POST ) &&
            check_admin_referer( 'fgr_restriction_nonce', 'fgr_restriction_nonce_field' ) ) {

            $restriction_msg = isset( $_POST['group-leader-restriction'] ) ? sanitize_textarea_field( $_POST['group-leader-restriction'] ) : '';
            if( ! empty( $restriction_msg ) ) {

                update_option( 'fgr_restriction_message' , $restriction_msg );
            }
        }

        /**
         * Redirects to another page.
         */
        wp_redirect( add_query_arg( 'message', 'fgr_updated', $_POST['_wp_http_referer'] ) );
        exit();
    }

    /**
     * Restriction page notice
     */
    public function fgr_setting_saved_notice() {

        if( isset( $_GET['message'] ) && sanitize_text_field( $_GET['message'] )  == 'fgr_updated' ) {

            $class = 'notice is-dismissible notice-success';
            $message = __( 'Setting Updated', 'frontend-group-restriction-for-LearnDash' );
            printf ( '<div id="message" class="%s"> <p>%s</p></div>', $class, $message );
        }
    }
}

FGR_Admin::instance();