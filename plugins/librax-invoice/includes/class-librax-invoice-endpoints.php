<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Endpoints {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;

        // My Orders page actions
        add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_invoice_button_to_orders' ), 10, 2 );

        // View Order page links
        add_action( 'woocommerce_order_details_before_order_table', array( $this, 'add_links_to_view_order' ) );

        // URL rewrite and request handling
        add_action( 'init', array( $this, 'add_rewrite' ) );
        add_filter( 'query_vars', array( $this, 'add_query_var' ) );
        add_filter( 'template_include', array( $this, 'handle_request' ) );

        // Add target="_blank" to invoice links via JS
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_custom_js' ) );
    }

    /**
     * Add Invoice button to the My Orders list
     */
    public function add_invoice_button_to_orders( $actions, $order ) {
        if ( ! $order instanceof WC_Order ) {
            return $actions;
        }

        $order_id    = $order->get_id();
        $order_key   = $order->get_order_key();
        $full_title  = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );
        // Use the first word of the title for the button name (e.g., "Invoice")
        $short_title = explode( ' ', $full_title )[0];

        if ( Librax_Invoice_Filter::should_show_invoice( $order ) )  {
            $invoice_url = site_url( "/my-account/invoice/{$order_id}/?key={$order_key}" );

            $actions['download_invoice'] = array(
                'url'  => esc_url( $invoice_url ),
                'name' => esc_html( $short_title ),
            );
        }

        return $actions;
    }

    /**
     * Standard way to add JS to the footer in WordPress
     */
    public function enqueue_custom_js() {
        if ( ! is_account_page() ) {
            return;
        }
        
        $js = "(function($) {
            $(document).on('click', 'a.download_invoice', function() {
                $(this).attr('target', '_blank');
            });
        })(jQuery);";

        wp_add_inline_script( 'jquery-migrate', $js ); // Use jquery-migrate or any core handle
    }

    /**
     * Add Invoice and Credit Note links to the View Order page
     */
    public function add_links_to_view_order( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }

        $order_id  = $order->get_id();
        $order_key = $order->get_order_key();

        echo '<p class="librax-pdf-links" style="margin-bottom: 20px;">';

        // 1. Invoice Link
        if ( Librax_Invoice_Filter::should_show_invoice( $order ) ) {
            $invoice_url = site_url( "/my-account/invoice/{$order_id}/?key={$order_key}" );
            $title       = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );

            echo '<a class="button" href="' . esc_url( $invoice_url ) . '" target="_blank">' . esc_html( $title ) . '</a> ';
        }

        // 2. Credit Note Links (for refunds)
        foreach ( $order->get_refunds() as $refund ) {
            $refund_id  = $refund->get_id();
            $credit_url = site_url( "/my-account/credit-note/{$refund_id}/?key={$order_key}" );
            $cn_title   = Librax_Invoice_Document_Helper::get_title( 'credit_note', $order );

            echo '<a class="button" href="' . esc_url( $credit_url ) . '" target="_blank">' . 
                 esc_html( $cn_title ) . ' #' . absint( $refund_id ) . 
                 '</a> ';
        }

        echo '</p>';
    }

    /**
     * Register Custom Rewrite Rules
     */
    public function add_rewrite() {

        add_rewrite_rule(
            '^my-account/invoice/([0-9]+)/?$',
            'index.php?invoice_id=$matches[1]',
            'top'
        );

        add_rewrite_rule(
            '^my-account/credit-note/([0-9]+)/?$',
            'index.php?credit_note_id=$matches[1]',
            'top'
        );

        add_rewrite_rule(
            '^my-account/packing-slip/([0-9]+)/?$',
            'index.php?packing_slip_id=$matches[1]',
            'top'
        );
    }

    public function add_query_var( $vars ) {
        $vars[] = 'invoice_id';
        $vars[] = 'credit_note_id';
        $vars[] = 'packing_slip_id';
        return $vars;
    }

    /**
     * Main request handler for PDF generation
     */
    public function handle_request( $template ) {
        $invoice_id      = get_query_var( 'invoice_id' );
        $credit_note_id  = get_query_var( 'credit_note_id' );
        $packing_slip_id = get_query_var( 'packing_slip_id' );

        if ( ! $invoice_id && ! $credit_note_id && ! $packing_slip_id ) {
            return $template;
        }

        // Handle Invoice Request
        if ( $invoice_id ) {
            $order = wc_get_order( absint( $invoice_id ) );
            if ( ! $order ) wp_die( esc_html__( 'Invalid order.', 'librax-invoice' ) );

            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                $this->validate_customer_access( $order );
            }

            $this->plugin->invpdf->output_invoice( $order );
            exit;
        }

        // Handle Credit Note Request
        if ( $credit_note_id ) {
            $refund = wc_get_order( absint( $credit_note_id ) );
            if ( ! $refund || ! ( $refund instanceof WC_Order_Refund ) ) {
                wp_die( esc_html__( 'Invalid credit note.', 'librax-invoice' ) );
            }

            $order = wc_get_order( $refund->get_parent_id() );
            if ( ! $order ) wp_die( esc_html__( 'Invalid parent order.', 'librax-invoice' ) );

            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                $this->validate_customer_access( $order );
            }

            $this->plugin->cnpdf->output_credit_note_pdf( $order->get_id(), $refund->get_id() );
            exit;
        }

        // Handle Packing Slip Request (Admin Only)
        if ( $packing_slip_id ) {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_die( esc_html__( 'Permission denied.', 'librax-invoice' ) );
            }

            $order = wc_get_order( absint( $packing_slip_id ) );
            if ( ! $order ) wp_die( esc_html__( 'Invalid order.', 'librax-invoice' ) );

            $this->plugin->pspdf->output_packing_slip( $order );
            exit;
        }

        return $template;
    }

    /**
     * Security: Validate that the current user owns the order or has the correct key
     */
    private function validate_customer_access( $order ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

        if ( empty( $key ) || $key !== $order->get_order_key() ) {
            wp_die( esc_html__( 'Invalid or missing order key.', 'librax-invoice' ) );
        }

        // Check if the order belongs to the logged-in user
        if ( get_current_user_id() !== $order->get_user_id() ) {
            //$current_url = esc_url_raw( home_url( $_SERVER['REQUEST_URI'] ) );

            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            $current_url = esc_url_raw( home_url( $request_uri ) );

            wp_die(
                esc_html__( 'Please log in to access this document.', 'librax-invoice' ), 
                esc_html__( 'Permission Denied', 'librax-invoice' ), 
                array(
                    'link_url'  => esc_url( wp_login_url( $current_url ) ),
                    'link_text' => esc_html__( 'Login to My Account', 'librax-invoice' ), 
                    'response'  => 403
                )
            );
        }
    }
}