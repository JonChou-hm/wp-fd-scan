<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Email_Attachment {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;
        add_filter( 'woocommerce_email_attachments', array( $this, 'add_invoice_attachments_to_emails' ), 10, 3 );
    }

    public function add_invoice_attachments_to_emails( $attachments, $email_id, $order ) {

        // Fix: WooCommerce sometimes passes null order
        if ( ! is_object( $order ) ) {
            $mailer = WC()->mailer();
            if ( isset( $mailer->emails[$email_id]->object ) ) {
                $order = $mailer->emails[$email_id]->object;
            }
        }

        if ( ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
            return $attachments;
        }
        if ( ! Librax_Invoice_Filter::should_show_invoice( $order ) ) {
            return $attachments;
        }
        
        try {
            $upload_dir = wp_upload_dir();
            $pdf_dir    = trailingslashit( $upload_dir['basedir'] ) . 'librax-invoice/pdf/';
            wp_mkdir_p( $pdf_dir );

            if ( $email_id === 'customer_completed_order' ) {
                return $this->generate_and_append_invoice( $order, $pdf_dir, $attachments );
            }

            if ( in_array( $email_id, array( 'customer_refunded_order', 'customer_partially_refunded_order' ) ) ) {

                $refunds = $order->get_refunds();

                if ( ! empty( $refunds ) ) {

                    // WooCommerce refunds - newest first
                    $refund = reset( $refunds );

                    return $this->generate_and_append_credit_note( $order, $refund, $pdf_dir, $attachments);
                }

                return $attachments;
            }

            if ( in_array( $email_id, array( 'customer_on_hold_order', 'customer_processing_order', 'customer_invoice' ) ) ) {

                if ( Librax_Invoice_Filter::should_show_invoice( $order ) ) {

                    if ( $order->get_payment_method() === 'bacs' || $email_id === 'customer_invoice' ) {
                        return $this->generate_and_append_invoice( $order, $pdf_dir, $attachments );
                    }

                }
            }
        } catch ( Exception $e ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error(
                    'Librax Invoice attachment failed: ' . $e->getMessage(),
                    array(
                        'source'   => 'librax-invoice',
                        'order_id' => $order->get_id(),
                        'email_id' => $email_id,
                    )
                );
            }
        }
        return $attachments;
    }

    private function generate_and_append_invoice( $order, $pdf_dir, $attachments ) {

        $title           = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );
        $document_slug   = str_replace(' ', '-', $title);
        $document_number = $this->plugin->numbering->ensure_invoice_number( $order );

        $filename = sprintf(
            '%s-%s-%s.pdf',
            $document_slug,
            $document_number,
            wp_generate_password(4, false)
        );

        $pdf_path = $pdf_dir . $filename;

        $pdf = new Librax_Invoice_PDF( $this->plugin );
        $pdf->output_invoice( $order, 'F', $pdf_path );

        if ( file_exists( $pdf_path ) ) {
            $attachments[] = $pdf_path;
        }

        return $attachments;
    }

    private function generate_and_append_credit_note( $order, $refund, $pdf_dir, $attachments ) {

        $title         = Librax_Invoice_Document_Helper::get_title( 'credit_note', $order );
        $document_slug = str_replace(' ', '-', $title);
        $refund_id     = $refund->get_id();

        $filename = sprintf(
            '%s-%s-%s.pdf',
            $document_slug,
            $refund_id,
            wp_generate_password(4, false)
        );

        $pdf_path = $pdf_dir . $filename;

        $pdf = new Librax_Credit_Note_PDF( $this->plugin );

        $pdf->output_credit_note_pdf(
            $order->get_id(),
            $refund->get_id(),
            'F',
            $pdf_path
        );

        if ( file_exists( $pdf_path ) ) {
            $attachments[] = $pdf_path;
        }

        return $attachments;
    }
}
