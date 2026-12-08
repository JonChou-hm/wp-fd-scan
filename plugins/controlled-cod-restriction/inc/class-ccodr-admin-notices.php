<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CCODR_Admin_Notices {

    public static function init() {
        add_action( 'admin_notices', [ __CLASS__, 'ccodr_review_notice' ] );
        add_action( 'admin_notices', [ __CLASS__, 'show_pro_download_notice' ] ); 
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_js' ] );
    }

    public static function ccodr_review_notice() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $install_date = get_option( 'ccodr_install_date' );
        $dismissed    = get_option( 'ccodr_review_dismissed', false );
        $remind_later = get_option( 'ccodr_review_remind_later', 0 );
        

        if ( $dismissed || ( time() - $install_date ) < 4 * DAY_IN_SECONDS || time() < $remind_later ) return;
        ?>
        <div class="notice notice-info ccodr-review-notice">
            <h2>💬 You mean a lot!</h2>
            <p>
                Hey there you elegant human 👋 Just a reminder that you’re using <strong>Controlled COD Restriction</strong> —
                and your opinions and feedback help us improve a lot!  
                So we’re patiently waiting for your review, because truly... <strong>You mean a lot!</strong>
            </p>
            <p>
                <a href="https://wordpress.org/support/plugin/controlled-cod-restriction/reviews/" target="_blank" class="button-primary">Leave a Review</a>
                <a href="#" class="button ccodr-remind-later">Remind Me Later</a>
                <a href="#" class="button ccodr-already-reviewed">I Already Reviewed</a>
            </p>
        </div>
        <?php
    }

    public static function enqueue_admin_js() {
        wp_enqueue_script(
            'ccodr-admin-notices',
            CCODR_URL . 'admin/js/ccodr-admin-notices.js',
            [ 'jquery' ],
            CCODR_VERSION,
            true
        );

        wp_localize_script( 'ccodr-admin-notices', 'ccodrAdmin', [
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'ccodr_review_notice' )
        ]);
    }

    public static function show_pro_download_notice() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $is_pro = function_exists( 'ccodrr_fs' ) && ccodrr_fs()->can_use_premium_code();
    if ( !$is_pro ) return;

    ?>
    <div class="notice notice-success is-dismissible">
        <p>
            <?php esc_html_e( 'You have purchased the Pro plan! Download the Pro plugin to unlock all features.', 'controlled-cod-restriction' ); ?>
            <a href="<?php echo esc_url( ccodrr_fs()->get_download_url() ); ?>" class="button-primary" target="_blank">
                <?php esc_html_e( 'Download Pro Plugin', 'controlled-cod-restriction' ); ?>
            </a>
        </p>
    </div>
    <?php
    }

}
// Remind Me Later
add_action( 'wp_ajax_ccodr_remind_later', function() {
    check_ajax_referer( 'ccodr_review_notice', 'nonce' );
    update_option( 'ccodr_review_remind_later', time() + 3 * DAY_IN_SECONDS );
    wp_send_json_success();
});

// Dismiss Permanently
add_action( 'wp_ajax_ccodr_dismiss_review_notice', function() {
    check_ajax_referer( 'ccodr_review_notice', 'nonce' );
    update_option( 'ccodr_review_dismissed', true );
    wp_send_json_success();
});

CCODR_Admin_Notices::init();
