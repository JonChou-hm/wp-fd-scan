<?php
/**
 * Deactivation feedback dialog on the plugins screen. Answering is optional. The reason,
 * comment and version numbers are stored locally and sent only when an endpoint is set;
 * the store address, orders and keys are never included.
 *
 * @package CryptowayPayments
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Feedback {

    /**
     * Where answers are sent; empty sends nothing. There is no receiving endpoint yet;
     * the cryptoway_feedback_endpoint filter can supply one.
     */
    private const ENDPOINT = '';

    /** The last answer, kept locally. */
    private const OPTION_LAST = 'cryptoway_last_feedback';

    public function register(): void {
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'admin_footer-plugins.php', [ $this, 'render_dialog' ] );
        add_action( 'wp_ajax_cryptoway_feedback', [ $this, 'handle' ] );
    }

    public function enqueue( string $hook ): void {

        if ( 'plugins.php' !== $hook || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        wp_enqueue_style(
            'cryptoway-admin',
            CRYPTOWAY_PLUGIN_URL . 'assets/css/admin.css',
            [],
            CRYPTOWAY_VERSION
        );

        wp_enqueue_script(
            'cryptoway-feedback',
            CRYPTOWAY_PLUGIN_URL . 'assets/js/feedback.js',
            [],
            CRYPTOWAY_VERSION,
            true
        );

        wp_localize_script( 'cryptoway-feedback', 'cryptowayFeedback', [
            'slug'  => dirname( CRYPTOWAY_PLUGIN_BASENAME ),
            'file'  => CRYPTOWAY_PLUGIN_BASENAME,
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'cryptoway_feedback' ),
        ] );
    }

    /**
     * The reasons one can choose from.
     *
     * @return array<string,string>
     */
    private function reasons(): array {
        return [
            'not_working'   => __( 'It does not work', 'cryptoway-payments' ),
            'hard_to_setup' => __( 'I could not set it up', 'cryptoway-payments' ),
            'missing'       => __( 'Something I need is missing', 'cryptoway-payments' ),
            'other_plugin'  => __( 'I found a plugin that suits me better', 'cryptoway-payments' ),
            'temporary'     => __( 'Temporarily, while troubleshooting', 'cryptoway-payments' ),
            'not_needed'    => __( 'I no longer accept cryptocurrency', 'cryptoway-payments' ),
            'other'         => __( 'Another reason', 'cryptoway-payments' ),
        ];
    }

    public function render_dialog(): void {

        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        ?>
        <div class="cryptoway-modal" id="cryptoway-feedback" hidden>
            <div class="cryptoway-modal__back" data-cw-close></div>

            <div class="cryptoway-modal__box" role="dialog" aria-modal="true"
                 aria-labelledby="cryptoway-feedback-title">

                <div class="cryptoway-modal__head">
                    <img src="<?php echo esc_attr( Brand::data_uri() ); ?>" width="28" height="28" alt="">
                    <h2 id="cryptoway-feedback-title"><?php esc_html_e( 'Before you go', 'cryptoway-payments' ); ?></h2>
                </div>

                <p class="cryptoway-modal__lead">
                    <?php esc_html_e( 'Tell us why you are deactivating the plugin.', 'cryptoway-payments' ); ?>
                </p>

                <div class="cryptoway-modal__reasons">
                    <?php foreach ( $this->reasons() as $value => $label ) : ?>
                        <label class="cryptoway-modal__reason">
                            <input type="radio" name="cryptoway_reason" value="<?php echo esc_attr( $value ); ?>">
                            <span><?php echo esc_html( $label ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label class="cryptoway-modal__field">
                    <span><?php esc_html_e( 'Comment', 'cryptoway-payments' ); ?></span>
                    <textarea rows="3" id="cryptoway-feedback-text"
                              placeholder="<?php esc_attr_e( 'Optional.', 'cryptoway-payments' ); ?>"></textarea>
                </label>

                <p class="cryptoway-modal__note">
                    <?php esc_html_e( 'The answer contains only the reason, your comment and the versions of the plugin, WooCommerce, WordPress and PHP. No site address, orders or keys.', 'cryptoway-payments' ); ?>
                </p>

                <div class="cryptoway-modal__actions">
                    <button type="button" class="button button-primary" data-cw-send>
                        <?php esc_html_e( 'Send and deactivate', 'cryptoway-payments' ); ?>
                    </button>
                    <button type="button" class="button" data-cw-skip>
                        <?php esc_html_e( 'Just deactivate', 'cryptoway-payments' ); ?>
                    </button>
                    <button type="button" class="cryptoway-modal__cancel" data-cw-close>
                        <?php esc_html_e( 'Cancel', 'cryptoway-payments' ); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Store the answer and send it when an endpoint is set. The response never blocks
     * deactivation.
     */
    public function handle(): void {

        check_ajax_referer( 'cryptoway_feedback', 'nonce' );

        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
        }

        $reason  = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( (string) $_POST['reason'] ) ) : '';
        $comment = isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['comment'] ) ) : '';

        if ( ! isset( $this->reasons()[ $reason ] ) ) {
            $reason = 'other';
        }

        $payload = [
            'reason'     => $reason,
            'comment'    => mb_substr( $comment, 0, 1000 ),
            'plugin'     => CRYPTOWAY_VERSION,
            'woocommerce'=> defined( 'WC_VERSION' ) ? WC_VERSION : '',
            'wordpress'  => get_bloginfo( 'version' ),
            'php'        => PHP_VERSION,
            'locale'     => get_locale(),
        ];

        update_option( self::OPTION_LAST, $payload + [ 'sent_at' => time() ], false );

        /**
         * Where to send the answer. An empty string disables sending entirely.
         *
         * @param string $endpoint
         */
        $endpoint = (string) apply_filters( 'cryptoway_feedback_endpoint', self::ENDPOINT );

        if ( '' === $endpoint ) {
            wp_send_json_success( [ 'sent' => false ] );
        }

        // An explicit user agent: WordPress's default one contains the site address.
        $response = wp_remote_post( $endpoint, [
            'timeout'    => 5,
            'blocking'   => true,
            'user-agent' => 'CryptowayPayments/' . CRYPTOWAY_VERSION,
            'headers'    => [ 'Content-Type' => 'application/json' ],
            'body'       => wp_json_encode( $payload ),
        ] );

        $sent = ! is_wp_error( $response )
            && (int) wp_remote_retrieve_response_code( $response ) < 400;

        wp_send_json_success( [ 'sent' => $sent ] );
    }
}
