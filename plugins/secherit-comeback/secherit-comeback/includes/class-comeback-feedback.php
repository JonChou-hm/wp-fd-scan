<?php
/**
 * Optional deactivation feedback.
 *
 * Nothing is sent unless the administrator chooses a reason and selects
 * "Send & deactivate". "Skip & deactivate" sends nothing.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Comeback_Feedback {
    const ENDPOINT = 'https://secherit.dk/wp-json/secherit-feedback/v1/deactivation';
    const ACTION = 'comeback_deactivation_feedback';

    public static function init() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        // admin_footer runs before footer scripts are printed, so the dialog exists when feedback.js runs.
        add_action( 'admin_footer', array( __CLASS__, 'render' ) );
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'submit' ) );
    }

    /** Reason key => array( label, follow-up placeholder ). Keys must match the receiver. */
    public static function reasons() {
        return array(
            'temporary'       => array( __( 'I only needed it for a short time', 'secherit-comeback' ), __( 'Anything we could have done better? (optional)', 'secherit-comeback' ) ),
            'not_working'     => array( __( 'It did not work as expected', 'secherit-comeback' ), __( 'What happened? Error messages are especially helpful.', 'secherit-comeback' ) ),
            'hard_to_use'     => array( __( 'It was difficult to set up or understand', 'secherit-comeback' ), __( 'Which part was unclear?', 'secherit-comeback' ) ),
            'missing_feature' => array( __( 'It is missing a feature I need', 'secherit-comeback' ), __( 'Which feature would you like to see?', 'secherit-comeback' ) ),
            'better_plugin'   => array( __( 'I found a better alternative', 'secherit-comeback' ), __( 'Which plugin or service are you switching to?', 'secherit-comeback' ) ),
            'other'           => array( __( 'Other', 'secherit-comeback' ), __( 'Please tell us a little more.', 'secherit-comeback' ) ),
        );
    }

    private static function allowed() {
        return current_user_can( 'activate_plugins' );
    }

    public static function assets( $hook ) {
        if ( 'plugins.php' !== $hook || ! self::allowed() ) { return; }
        wp_enqueue_style( 'comeback-feedback', COMEBACK_URL . 'assets/feedback.css', array(), COMEBACK_VERSION );
        wp_enqueue_script( 'comeback-feedback', COMEBACK_URL . 'assets/feedback.js', array(), COMEBACK_VERSION, true );
        wp_localize_script( 'comeback-feedback', 'ComebackFeedback', array(
            'plugin'  => plugin_basename( COMEBACK_FILE ),
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'action'  => self::ACTION,
            'nonce'   => wp_create_nonce( self::ACTION ),
            'sending' => __( 'Sending…', 'secherit-comeback' ),
        ) );
    }

    public static function render() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! self::allowed() ) { return; }
        ?>
        <dialog id="comeback-feedback" class="sp-fb" aria-labelledby="cb-fb-title">
            <form method="dialog" class="sp-fb__form">
                <header class="sp-fb__head">
                    <h2 id="cb-fb-title"><?php esc_html_e( 'Quick feedback before you go', 'secherit-comeback' ); ?></h2>
                    <p><?php esc_html_e( 'Why are you deactivating Comeback? Your answer helps us improve the plugin.', 'secherit-comeback' ); ?></p>
                </header>
                <fieldset class="sp-fb__reasons">
                    <legend class="screen-reader-text"><?php esc_html_e( 'Reason for deactivating', 'secherit-comeback' ); ?></legend>
                    <?php foreach ( self::reasons() as $key => $reason ) : ?>
                        <label class="sp-fb__reason">
                            <input type="radio" name="reason" value="<?php echo esc_attr( $key ); ?>" data-placeholder="<?php echo esc_attr( $reason[1] ); ?>">
                            <span><?php echo esc_html( $reason[0] ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="sp-fb__details" hidden>
                    <label for="cb-fb-details" class="screen-reader-text"><?php esc_html_e( 'Details', 'secherit-comeback' ); ?></label>
                    <textarea id="cb-fb-details" name="details" rows="3" maxlength="1000"></textarea>
                </div>
                <p class="sp-fb__privacy"><?php esc_html_e( 'If you send feedback, we receive your answer, the plugin, WordPress and PHP versions, your language and whether your orders were read. Your site address and email address are not sent.', 'secherit-comeback' ); ?></p>
                <footer class="sp-fb__actions">
                    <button type="button" class="button-link sp-fb__cancel" value="cancel"><?php esc_html_e( 'Cancel', 'secherit-comeback' ); ?></button>
                    <span class="sp-fb__spacer"></span>
                    <button type="button" class="button sp-fb__skip"><?php esc_html_e( 'Skip & deactivate', 'secherit-comeback' ); ?></button>
                    <button type="button" class="button button-primary sp-fb__send" disabled><?php esc_html_e( 'Send & deactivate', 'secherit-comeback' ); ?></button>
                </footer>
            </form>
        </dialog>
        <?php
    }

    public static function submit() {
        check_ajax_referer( self::ACTION );
        if ( ! self::allowed() ) { wp_send_json_error( null, 403 ); }
        $reasons = self::reasons();
        $reason = sanitize_key( wp_unslash( $_POST['reason'] ?? '' ) );
        if ( ! isset( $reasons[ $reason ] ) ) { wp_send_json_error( null, 400 ); }
        $details = sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) );
        $details = function_exists( 'mb_substr' ) ? mb_substr( $details, 0, 1000 ) : substr( $details, 0, 1000 );

        $payload = array(
            'plugin'         => 'secherit-comeback',
            'plugin_version' => COMEBACK_VERSION,
            'reason'         => $reason,
            'details'        => $details,
            'wp_version'     => get_bloginfo( 'version' ),
            'php_version'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'locale'         => get_user_locale(),
            'premium'        => class_exists( 'CBPro_License', false ),
            'had_scan'       => 'done' === ( ( (array) get_option( 'comeback_index_state', array() ) )['status'] ?? '' ),
        );
        $response = wp_safe_remote_post( apply_filters( 'comeback_feedback_endpoint', self::ENDPOINT ), array(
            'timeout'     => 4,
            'redirection' => 0,
            'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body'        => wp_json_encode( $payload ),
        ) );
        // Deactivation continues either way; the result only matters for debugging.
        $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
        wp_send_json_success( array( 'delivered' => $code >= 200 && $code < 300 ) );
    }
}
