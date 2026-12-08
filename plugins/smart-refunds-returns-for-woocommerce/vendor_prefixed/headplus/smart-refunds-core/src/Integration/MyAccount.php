<?php

namespace SrwVendor\Core\Integration;

use SrwVendor\Core\Emails\EmailRefundRequested;
use SrwVendor\Core\Emails\EmailRefundRequestedAdmin;
use SrwVendor\Core\Settings\Tabs\RefundOrderTab;
use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\View\Renderer\Renderer;
use WC_Order;
use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\Helpers;
use SrwVendor\Core\Helpers\OrderAccessToken;
use SrwVendor\Core\Requests\RequestsFactory;
use SrwVendor\Core\Helpers\RefundRequestAvailability;
class MyAccount implements Hookable {
    const QUERY_VAR_KEY = 'refund';

    const CANCEL_NONCE_ACTION = 'cancel_refund';

    /**
     * @var Renderer
     */
    private $renderer;

    /**
     * @var PersistentContainer
     */
    private $settings;

    /**
     * @var Ajax
     */
    private $ajax;

    /**
     * @var WordpressOptionsContainer
     */
    private $form_settings;

    /**
     * @var RefundRequestAvailability
     */
    private $refund_request_availability;

    public function __construct(
        Renderer $renderer,
        PersistentContainer $settings,
        Ajax $ajax,
        RefundRequestAvailability $refund_request_availability
    ) {
        $this->form_settings = new WordpressOptionsContainer(RefundOrderTab::SETTING_PREFIX);
        $this->renderer = $renderer;
        $this->settings = $settings;
        $this->ajax = $ajax;
        $this->refund_request_availability = $refund_request_availability;
    }

    public function hooks() {
        add_filter(
            'woocommerce_my_account_my_orders_actions',
            [$this, 'account_my_orders_actions'],
            100,
            2
        );
        add_filter( 'woocommerce_endpoint_' . self::QUERY_VAR_KEY . '_title', [$this, 'refund_endpoint_title'], 100 );
        add_filter(
            'woocommerce_account_' . self::QUERY_VAR_KEY . '_endpoint',
            [$this, 'refund_account_endpoint'],
            100,
            1
        );
        add_filter( 'woocommerce_get_query_vars', [$this, 'add_query_vars'], 10 );
        add_filter( 'wp', [$this, 'save_refund_request'], 999 );
        add_filter( 'wp', [$this, 'cancel_refund_request_by_user'], 999 );
    }

    /**
     * @param array    $actions
     * @param WC_Order $order
     *
     * @return array
     */
    public function account_my_orders_actions( array $actions, WC_Order $order ) : array {
        if ( $this->refund_request_availability->can_initiate_refund_request( $order ) ) {
            // Wording follows Directive (EU) 2023/2673 Art. 11a(2), which requires an
            // unambiguous withdrawal label. Avoid "refund"/"request" here: withdrawal is
            // a unilateral consumer right, not something the trader approves.
            $actions['refund'] = [
                'url'  => $this->get_refund_action_url( $order ),
                'name' => esc_html__( 'Cancel order here', 'smart-refunds-returns-for-woocommerce' ),
            ];
        }
        return $actions;
    }

    /**
     * URL for the "Refund" order action.
     *
     * The My Account refund endpoint requires login, so it only works for the
     * order owner. For anyone else - e.g. a guest viewing the WooCommerce
     * order-tracking result (some themes render the order actions there) - link
     * to the public token flow instead, which renders the refund form inline on
     * the current page without requiring an account.
     */
    private function get_refund_action_url( WC_Order $order ) : string {
        if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
            return Helpers\MyAccount::get_refund_url( $order );
        }
        $args = [
            PublicRefundTracking::ORDER_QUERY_KEY => $order->get_id(),
            PublicRefundTracking::TOKEN_QUERY_KEY => OrderAccessToken::create( $order ),
        ];
        // Prefer the dedicated refund page (holding the [smart_refund_form]
        // shortcode) for a clean, standalone form. Fall back to the current page.
        $page_id = (int) $this->settings->get_fallback( 'refund_page_id', 0 );
        $page_url = ( $page_id ? get_permalink( $page_id ) : '' );
        return ( $page_url ? add_query_arg( $args, $page_url ) : add_query_arg( $args ) );
    }

    /**
     * @param $title
     *
     * @return string
     */
    public function refund_endpoint_title( $title ) : string {
        global $wp;
        if ( isset( $wp->query_vars[self::QUERY_VAR_KEY] ) ) {
            $order = wc_get_order( $wp->query_vars[self::QUERY_VAR_KEY] );
            // translators: %s: order number.
            return ( $order ? sprintf( esc_html__( 'Order Refund #%s', 'smart-refunds-returns-for-woocommerce' ), $order->get_order_number() ) : '' );
        }
        return $title;
    }

    /**
     * @param array $query_vars
     *
     * @return array
     */
    public function add_query_vars( array $query_vars ) : array {
        $query_vars[self::QUERY_VAR_KEY] = self::QUERY_VAR_KEY;
        return $query_vars;
    }

    /**
     * @param string $template
     *
     * @return string
     */
    private function get_template_name( string $template ) : string {
        // The -pro templates let the customer pick individual items and
        // quantities. They do not exist in the Free build, so this block is
        // stripped there and the -free templates - which return the whole
        // order - are the only ones the resolver can reach.
        $suffix = '-free';
        return $template . $suffix;
    }

    /**
     * @param \WC_Order $order .
     *
     * @return void
     */
    private function handle_refund_request( \WC_Order $order ) : void {
        $is_total_refunded = $this->is_order_fully_refunded( $order );
        $request_status = $order->get_meta( 'wpsp_srw_request_status' );
        // An open request (anything that is not completed/refused) keeps showing
        // the "in progress" view. The old code compared against 'rejected', which
        // is not a status this plugin ever sets - the key is 'refused'.
        if ( $is_total_refunded || !empty( $request_status ) && !in_array( $request_status, Helpers\Statuses::get_final_statuses(), \true ) ) {
            $this->renderer->output_render( 'myaccount/' . $this->get_template_name( 'refund-in-progress' ), [
                'order'          => $order,
                'fields'         => new FieldRenderer(),
                'show_shipping'  => $this->settings->get_fallback( 'refund_enable_shipment', 'no' ),
                'show_fees'      => $this->settings->get_fallback( 'refund_enable_fees', 'no' ),
                'request_status' => $request_status,
            ] );
        } elseif ( !$this->refund_request_availability->can_initiate_refund_request( $order ) ) {
            $this->renderer->output_render( 'myaccount/refund-unavailable', [
                'title'   => $this->get_refund_unavailable_title( $order ),
                'message' => $this->get_refund_unavailable_message( $order ),
            ] );
        } else {
            $this->renderer->output_render( 'myaccount/' . $this->get_template_name( 'refund' ), [
                'show_shipping'  => $this->settings->get_fallback( 'refund_enable_shipment', 'no' ),
                'show_fees'      => $this->settings->get_fallback( 'refund_enable_fees', 'no' ),
                'order'          => $order,
                'fields'         => new FieldRenderer(),
                'request_status' => $request_status,
            ] );
        }
    }

    private function is_order_fully_refunded( \WC_Order $order ) : bool {
        foreach ( $order->get_items() as $item_id => $item ) {
            if ( absint( $item->get_quantity() ) > absint( $order->get_qty_refunded_for_item( $item_id ) ) ) {
                return \false;
            }
        }
        foreach ( $order->get_items( 'shipping' ) as $shipping_item ) {
            if ( absint( $shipping_item->get_quantity() ) > absint( $order->get_qty_refunded_for_item( $shipping_item->get_id(), 'shipping' ) ) ) {
                return \false;
            }
        }
        return \true;
    }

    /**
     * @param mixed $order_id Order ID is passed as string.
     *
     * @return string|null
     */
    public function refund_account_endpoint( $order_id ) : ?string {
        $order = wc_get_order( $order_id );
        if ( $order ) {
            if ( !$this->is_user_owner_of_the_order( $order ) ) {
                $this->renderer->output_render( 'myaccount/invalid-order-or-user-id' );
                return null;
            }
            $this->handle_refund_request( $order );
        }
        return $order_id;
    }

    /**
     * @param mixed $order_id Order ID is passed as string.
     *
     * @return void
     */
    public function refund_public_request( $order_id ) : ?string {
        $order = wc_get_order( $order_id );
        if ( !$order ) {
            return '';
        }
        ob_start();
        $this->handle_refund_request( $order );
        return ob_get_clean();
    }

    private function is_user_owner_of_the_order( \WC_Order $order ) : bool {
        $order_owner = $order->get_user_id();
        $current_user = get_current_user_id();
        return $order_owner === $current_user;
    }

    /**
     * @param array $refund_items
     *
     * @return int
     */
    private function count_refund_items( array $refund_items ) : int {
        $total = 0;
        foreach ( $refund_items as $refund_item ) {
            $total += (int) $refund_item['qty'];
        }
        return $total;
    }

    /**
     * @param string $name
     *
     * @return array
     */
    private function upload_files( string $name ) : array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ( !isset( $_FILES[$name] ) ) {
            return [];
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $files = $_FILES[$name];
        if ( !function_exists( 'wp_handle_upload' ) ) {
            require_once \ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( !is_array( $files['name'] ) ) {
            return wp_handle_upload( $files, [
                'test_form' => \false,
            ] );
        }
        $files_data = [];
        $files_limit = $this->get_upload_files_limit( $name );
        foreach ( $files['name'] as $index => $filename ) {
            if ( empty( $filename ) || $index >= $files_limit ) {
                continue;
            }
            $single_file = [
                'name'     => $files['name'][$index],
                'type'     => $files['type'][$index],
                'tmp_name' => $files['tmp_name'][$index],
                'error'    => $files['error'][$index],
                'size'     => $files['size'][$index],
            ];
            $file_data = wp_handle_upload( $single_file, [
                'test_form' => \false,
            ] );
            if ( !empty( $file_data['error'] ) ) {
                continue;
            }
            $files_data[] = $file_data;
        }
        return $files_data;
    }

    /**
     * @return void
     */
    public function save_refund_request() : void {
        global $wp;
        //phpcs:disable
        $order_id = $wp->query_vars[self::QUERY_VAR_KEY] ?? 0;
        $post_data = $_POST[FieldRenderer::FIELD_PREFIX] ?? [];
        //phpcs:enable
        if ( !$order_id || empty( $post_data['items'] ) ) {
            return;
        }
        $order = wc_get_order( $order_id );
        $nonce = wp_verify_nonce( $post_data['wpsp_srw_request'], 'wpsp_srw_request_send' );
        $total_items = $this->count_refund_items( $post_data['items'] );
        unset($post_data['request_refund'], $post_data['wpsp_srw_request']);
        if ( !$order || $total_items <= 0 ) {
            return;
        }
        if ( !$nonce ) {
            return;
        }
        if ( (int) $order->get_customer_id() !== get_current_user_id() ) {
            return;
        }
        if ( !$this->refund_request_availability->can_initiate_refund_request( $order ) ) {
            return;
        }
        $result = $this->persist_refund_request( $order, $post_data );
        wp_safe_redirect( add_query_arg( 'request', $result ), 302 );
        exit;
    }

    /**
     * Persist a refund request for an order and send the notification emails.
     * Shared by the My Account endpoint and the public order-tracking flow.
     *
     * @param array<string,mixed> $post_data
     *
     * @return string 'auto-create' when auto-accepted, otherwise 'send'.
     */
    public function persist_refund_request( \WC_Order $order, array $post_data ) : string {
        $post_data['attachments'] = [];
        if ( isset( $post_data['upload_names'] ) ) {
            foreach ( $post_data['upload_names'] as $upload_name ) {
                $file_data = $this->upload_files( $upload_name );
                if ( $file_data ) {
                    $post_data['attachments'][$upload_name] = $file_data;
                }
            }
        }
        $post_data = $this->sanitize_text_fields( $post_data );
        $order->update_meta_data( 'wpsp_srw_request_data', $post_data );
        $order->update_meta_data( 'wpsp_srw_request_date', time() );
        $order->update_meta_data( 'wpsp_srw_request_status', Helpers\Statuses::REQUESTED_STATUS );
        $order->update_meta_data( 'wpsp_srw_previous_order_status', $order->get_status() );
        $order->set_status( RegisterOrderStatus::REQUEST_REFUND_STATUS );
        $order->save();
        $this->send_email( $order );
        return 'send';
    }

    /**
     * Delete refund request by User.
     *
     * @return void
     */
    public function cancel_refund_request_by_user() : void {
        global $current_user;
        //phpcs:disable
        $nonce_value = $_REQUEST['_wpnonce'] ?? '';
        $order_ID = $_REQUEST['delete_refund_request'] ?? 0;
        //phpcs:enable
        $nonce = wp_verify_nonce( $nonce_value, self::CANCEL_NONCE_ACTION );
        if ( $order_ID && $nonce ) {
            $order = wc_get_order( $order_ID );
            if ( $order && (int) $order->get_customer_id() === (int) $current_user->ID ) {
                if ( !$this->clear_refund_request( $order ) ) {
                    // The link lives in an e-mail, so it can be followed long
                    // after the declaration moved past the point of no return.
                    wc_add_notice( esc_html__( 'This declaration can no longer be cancelled. Please contact us if you need to change it.', 'smart-refunds-returns-for-woocommerce' ), 'error' );
                }
                wp_safe_redirect( remove_query_arg( ['delete_refund_request', '_wpnonce'] ), 302 );
                exit;
            }
        }
    }

    /**
     * Record that the customer called their declaration off, and restore the
     * order to the status it had before. Shared by the My Account and public
     * order-tracking cancel flows.
     *
     * This used to DELETE the declaration outright - answers, note and, worst of
     * all, `wpsp_srw_request_date`. That date is the submission timestamp
     * required by Directive (EU) 2023/2673 Art. 11a(4), so erasing it left the
     * shop unable to show that a withdrawal had ever been declared, or when.
     * Everything is kept now; only the status changes.
     *
     * @return bool False when the declaration is too far along to be cancelled.
     */
    public function clear_refund_request( \WC_Order $order ) : bool {
        $request_status = (string) $order->get_meta( 'wpsp_srw_request_status' );
        if ( !in_array( $request_status, Helpers\Statuses::get_cancellable_statuses(), \true ) ) {
            return \false;
        }
        $previous_order_status = $order->get_meta( 'wpsp_srw_previous_order_status' );
        if ( !empty( $previous_order_status ) ) {
            $order->set_status( $previous_order_status );
        }
        $order->save();
        try {
            $request = ( new RequestsFactory($this->settings) )->get_request( Helpers\Statuses::CANCELLED_STATUS );
            $request->do_action( $order, [
                'note'   => esc_html__( 'The customer cancelled this return declaration.', 'smart-refunds-returns-for-woocommerce' ),
                'status' => Helpers\Statuses::CANCELLED_STATUS,
            ] );
        } catch ( \Exception $e ) {
            return \false;
        }
        return \true;
    }

    public function send_email( \WC_Order $order ) {
        $mailer = \WC()->mailer();
        $emails = $mailer->get_emails();
        if ( isset( $emails[EmailRefundRequested::ID] ) ) {
            $emails[EmailRefundRequested::ID]->trigger( $order );
        }
        if ( isset( $emails[EmailRefundRequestedAdmin::ID] ) ) {
            $emails[EmailRefundRequestedAdmin::ID]->trigger( $order );
        }
    }

    private function sanitize_text_fields( array $post_data ) : array {
        $fields = $this->get_supported_form_fields();
        foreach ( $fields as $name => $field ) {
            $post_data = $this->sanitize_text_field_value( $post_data, $name, $field['type'] ?? '' );
        }
        return $post_data;
    }

    private function sanitize_text_field_value( array $post_data, string $name, string $type ) : array {
        if ( !isset( $post_data[$name] ) || is_array( $post_data[$name] ) ) {
            return $post_data;
        }
        if ( $type === 'text' ) {
            $post_data[$name] = sanitize_text_field( wp_unslash( $post_data[$name] ) );
        }
        if ( $type === 'textarea' ) {
            $post_data[$name] = sanitize_textarea_field( wp_unslash( $post_data[$name] ) );
        }
        return $post_data;
    }

    private function get_upload_files_limit( string $field_name ) : string {
        $fields = $this->get_supported_form_fields();
        return ( isset( $fields[$field_name]['files_limit'] ) ? (int) $fields[$field_name]['files_limit'] : 1 );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function get_supported_form_fields() : array {
        $fields = $this->form_settings->get_fallback( 'form_builder', [] );
        return ( is_array( $fields ) ? Helpers\FormBuilder::get_supported_fields( $fields ) : [] );
    }

    private function get_refund_unavailable_title( WC_Order $order ) : string {
        if ( $this->refund_request_availability->is_auto_hidden( $order ) ) {
            return esc_html__( 'Refund time has expired', 'smart-refunds-returns-for-woocommerce' );
        }
        return esc_html__( 'Refund unavailable', 'smart-refunds-returns-for-woocommerce' );
    }

    private function get_refund_unavailable_message( WC_Order $order ) : string {
        if ( $this->refund_request_availability->is_auto_hidden( $order ) ) {
            return sprintf( 
                /* translators: %s: refund availability duration. */
                esc_html__( 'Refund requests are available for %s after placing the order.', 'smart-refunds-returns-for-woocommerce' ),
                $this->get_auto_hide_duration_label()
             );
        }
        return esc_html__( 'Refund request is unavailable for this order based on the current refund conditions.', 'smart-refunds-returns-for-woocommerce' );
    }

    private function get_auto_hide_duration_label() : string {
        $conditions = $this->refund_request_availability->get_auto_hide_settings();
        $time_value = max( 1, (int) ($conditions['time_value'] ?? 1) );
        $time_period = (string) ($conditions['time_period'] ?? 'days');
        $period_label = $this->get_auto_hide_period_label( $time_period, $time_value );
        return sprintf( '%d %s', $time_value, $period_label );
    }

    private function get_auto_hide_period_label( string $time_period, int $time_value ) : string {
        switch ( $time_period ) {
            case 'hours':
                return ( 1 === $time_value ? esc_html__( 'hour', 'smart-refunds-returns-for-woocommerce' ) : esc_html__( 'hours', 'smart-refunds-returns-for-woocommerce' ) );
            case 'weeks':
                return ( 1 === $time_value ? esc_html__( 'week', 'smart-refunds-returns-for-woocommerce' ) : esc_html__( 'weeks', 'smart-refunds-returns-for-woocommerce' ) );
            case 'months':
                return ( 1 === $time_value ? esc_html__( 'month', 'smart-refunds-returns-for-woocommerce' ) : esc_html__( 'months', 'smart-refunds-returns-for-woocommerce' ) );
            case 'years':
                return ( 1 === $time_value ? esc_html__( 'year', 'smart-refunds-returns-for-woocommerce' ) : esc_html__( 'years', 'smart-refunds-returns-for-woocommerce' ) );
            case 'days':
            default:
                return ( 1 === $time_value ? esc_html__( 'day', 'smart-refunds-returns-for-woocommerce' ) : esc_html__( 'days', 'smart-refunds-returns-for-woocommerce' ) );
        }
    }

}
