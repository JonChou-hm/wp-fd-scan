<?php
/**
 * Admin refund hooks (ABank Pay)
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Render refund button in order item actions
 */
add_action( 'woocommerce_order_item_add_action_buttons', 'abankpay_render_refund_button', 20, 1 );

if ( ! function_exists( 'abankpay_render_refund_button' ) ) {
    function abankpay_render_refund_button( $order ) {
        // Ensure gateway class exists
        if ( ! class_exists( 'ABANK_Pay_Gateway' ) ) {
            return;
        }

        // instantiate gateway (lightweight)
        $gateway        = new ABANK_Pay_Gateway();
        $is_preauth     = (bool) $gateway->is_preauth;
        $success_status = str_replace( 'wc-', '', (string) $gateway->status_on_success );

        // Only show on ABank orders
        if ( $order->get_payment_method() !== 'abank_pay_gateway' ) {
            return;
        }

        // If preauth or not in allowed statuses — don't show refund button
        if ( $is_preauth || ! in_array( $order->get_status(), array( 'on-hold', 'completed', $success_status ), true ) ) {
            return;
        }

        $order_id = (int) $order->get_id();
        $total    = (string) wc_format_decimal( $order->get_total(), 2 );

        // Ensure admin assets are enqueued (if they were registered elsewhere this will just enqueue)
        $ver = defined('ABANK_PAY_VERSION') ? ABANK_PAY_VERSION : '2.0.0';
        $base = defined('ABANK_PAY_PATH') ? ABANK_PAY_PATH : plugin_dir_url( dirname( __FILE__, 2 ) ) . '/';

        if ( ! wp_script_is( 'abankpay-admin-js', 'registered' ) ) {
            wp_register_script(
                'abankpay-admin-js',
                $base . 'assets/js/admin.js',
                array('jquery'),
                $ver,
                true
            );
        }
        if ( ! wp_style_is( 'abankpay-admin-css', 'registered' ) ) {
            wp_register_style(
                'abankpay-admin-css',
                $base . 'assets/css/admin.css',
                array(),
                $ver
            );
        }

        // Enqueue assets for the current admin page (they will only be printed where admin_enqueue_scripts runs)
        wp_enqueue_script( 'abankpay-admin-js' );
        wp_enqueue_style( 'abankpay-admin-css' );

        // Localize per-order payload for refund modal / JS
        $refund_nonce = wp_create_nonce( 'abank_pay_refund' );
        $payload = array(
            'nonce' => $refund_nonce,
            'order_id' => $order_id,
            'total' => $total,
            'i18n' => array(
                'refund'        => esc_html__( 'Відшкодувати', 'abank-pay' ),
                'via'           => esc_html__( 'через ABank Pay', 'abank-pay' ),
                'checking'      => esc_html__( 'Виконується...', 'abank-pay' ),
                'confirm_title' => esc_html__( 'Підтвердити', 'abank-pay' ),
                'cancel_title'  => esc_html__( 'Скасувати', 'abank-pay' ),
                'error'         => esc_html__( 'Сталася помилка при запиті.', 'abank-pay' ),
                'currency'      => esc_html__( '₴', 'abank-pay' ),
            ),
        );

        // Use a unique object per order to avoid overwriting if multiple orders shown on the page (rare on order edit screen)
        wp_localize_script( 'abankpay-admin-js', 'AbankPayRefundData_' . $order_id, $payload );

        // Output the visible HTML (button + modal container). No inline <script> / <style>.
        ?>
        <div id="a-pay-refund-form-<?php echo esc_attr( $order_id ); ?>" class="abankpay-admin">
            <button
                    type="button"
                    class="button button-primary abankpay-refund-btn"
                    data-order-id="<?php echo esc_attr( $order_id ); ?>"
                    data-total-amount="<?php echo esc_attr( $total ); ?>"
                    data-localize-object="<?php echo esc_attr( 'AbankPayRefundData_' . $order_id ); ?>"
            >
                <?php echo esc_html__( 'Відшкодувати через ABank Pay', 'abank-pay' ); ?>
            </button>
        </div>

        <!-- Modal container (hidden by default; styles in admin.css) -->
        <div id="a-pay-confirm-modal-<?php echo esc_attr( $order_id ); ?>" class="a-pay-modal" aria-hidden="true" style="display:none;">
            <div class="a-pay-modal-wrapper">
                <div class="a-pay-modal-content">
                    <p>
                        <?php
                        // Confirmation text, value escaped
                        $confirm_html = sprintf(
                        /* translators: %s: amount */
                            esc_html__( 'Ви дійсно хочете повернути %s грн клієнту через ABank Pay?', 'abank-pay' ),
                            esc_html( $total )
                        );
                        // simple paragraph; we allow no tags
                        echo wp_kses( $confirm_html, array() );
                        ?>
                    </p>

                    <div class="a-pay-modal-buttons">
                        <button class="button button-primary abankpay-confirm-yes" data-order-id="<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'Підтвердити', 'abank-pay' ); ?>
                        </button>
                        <button class="button abankpay-confirm-no">
                            <?php esc_html_e( 'Скасувати', 'abank-pay' ); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}

/**
 * AJAX handler: process refund request
 */
add_action( 'wp_ajax_abank_pay_refund', 'abankpay_ajax_refund' );
if ( ! function_exists( 'abankpay_ajax_refund' ) ) {
    function abankpay_ajax_refund() {
        // Expecting nonce in _ajax_nonce (our JS sends _ajax_nonce)
        check_ajax_referer( 'abank_pay_refund', '_ajax_nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array(
                'message' => esc_html__( 'Недостатньо прав для виконання операції.', 'abank-pay' ),
                'notice_type' => 'error',
            ) );
        }

        $order_id = isset( $_REQUEST['order_id'] ) ? absint( wp_unslash( $_REQUEST['order_id'] ) ) : 0;
        $amount = null;
        if ( isset( $_REQUEST['amount'] ) && $_REQUEST['amount'] !== '' ) {
            $amount_str = sanitize_text_field( wp_unslash( $_REQUEST['amount'] ) );
            $amount = (float) wc_format_decimal( $amount_str, 2 );
        }
        $reason = isset( $_REQUEST['reason'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['reason'] ) ) : '';

        if ( ! $order_id ) {
            wp_send_json_error( array(
                'message' => esc_html__( 'Невірне ID замовлення', 'abank-pay' ),
                'notice_type' => 'error',
            ) );
        }

        if ( ! class_exists( 'ABANK_Pay_Gateway' ) ) {
            wp_send_json_error( array(
                'message' => esc_html__( 'Платіжний шлюз не знайдено', 'abank-pay' ),
                'notice_type' => 'error',
            ) );
        }

        $gateway = new ABANK_Pay_Gateway();

        // Delegate refund processing to gateway method (should return WP_Error on failure or array on success)
        $result = $gateway->process_refund( $order_id, $amount, $reason );

        if ( is_wp_error( $result ) ) {
            $msg = sanitize_text_field( $result->get_error_message() );
            $data = $result->get_error_data();
            $notice_type = isset( $data['notice_type'] ) ? sanitize_key( $data['notice_type'] ) : 'error';

            wp_send_json_error( array(
                'message' => $msg,
                'notice_type' => $notice_type,
            ) );
        }

        $success_msg = isset( $result['message'] ) ? sanitize_text_field( $result['message'] ) : esc_html__( 'Успішне повернення.', 'abank-pay' );
        $success_type = isset( $result['notice_type'] ) ? sanitize_key( $result['notice_type'] ) : 'success';

        wp_send_json_success( array(
            'message' => $success_msg,
            'notice_type' => $success_type,
        ) );
    }
}
