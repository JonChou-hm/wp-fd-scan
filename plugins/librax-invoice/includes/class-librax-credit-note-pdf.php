<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Credit_Note_PDF {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;
    }

    public function output_credit_note_pdf( $order_id, $refund_id, $dest = 'I', $file_path = '' ) {

        if ( ! extension_loaded('mbstring') ) {
            wp_die( esc_html__('PDF Engine Error: The mbstring extension is not installed. This extension is required to handle character encoding for PDF generation. Please contact your site administrator.', 'librax-invoice') );
        }
        
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_die( esc_html__('Order not found.', 'librax-invoice') );
        }

        $target_refund = null;
        foreach ( $order->get_refunds() as $refund ) {
            if ( $refund->get_id() === (int) $refund_id ) {
                $target_refund = $refund;
                break;
            }
        }

        if ( ! $target_refund ) {
            wp_die( esc_html__('Credit Note not found in this order.', 'librax-invoice') );
        }

        $this->render_pdf( $order, $target_refund, $dest, $file_path );
    }

    private function render_pdf( $order, $refund, $dest = 'I', $file_path = '' ) {

        $options = $this->plugin->get_all_options();

        $company_name  = $options['librax_invoice_company_name'] ?? '';
        $company_details  = $options['librax_invoice_company_details'] ?? '';
        $primary_color = $options['librax_invoice_primary_color'] ?? '';
        $primary_r = $primary_g = $primary_b = 0;

        if ( $primary_color && preg_match('/^#?[0-9a-fA-F]{6}$/', $primary_color) ) {
            $hex = ltrim($primary_color, '#');
            list($primary_r, $primary_g, $primary_b) = sscanf('#'.$hex, "#%02x%02x%02x");
        }

        $refund_date   = date_i18n(get_option('date_format'), $refund->get_date_created()->getTimestamp());
        $date_label    = __('Refund Date', 'librax-invoice');
        $order_id      = $order->get_id();
        $refund_id     = $refund->get_id();

        // Tax ID
        $country               = $order->get_billing_country();
        $tax_id_label          = Librax_Invoice_TaxID::get_label_static( $country );
        $tax_id                = $order->get_meta( '_billing_tax_id', true );
        $completed_date       = $order->get_date_completed();
        $invoice_date         = $completed_date ? $completed_date : $order->get_date_created();
        $order_date           = date_i18n( get_option( 'date_format' ), $invoice_date->getTimestamp() );
        $order_status          = $order->get_status();
        $order_status_display  = ($order_status === 'completed') ? '' : ucfirst($order_status);
        $number_label          = __('Refund Number', 'librax-invoice');
        $invoice_number        = $this->plugin->numbering->get_existing_invoice_number($order);

        // Logo
        $logo_data = Librax_Invoice_Document_Helper::get_logo_data($options);

        $logo_url    = $logo_data['url'];
        $logo_width  = $logo_data['width'];
        $logo_height = $logo_data['height'];

        $get_pdf_amount = function( $amount ) use ( $refund ) {
            return wp_strip_all_tags( wc_price( $amount, [ 'currency' => $refund->get_currency() ] ) );
        };

        $refund_total            = $get_pdf_amount($refund->get_total());
        $subtotal_raw            = array_sum(array_map(fn($i) => $i->get_total(), $refund->get_items()));
        $subtotal                = $get_pdf_amount($subtotal_raw);
        $shipping_refund_raw     = $refund->get_shipping_total();
        $shipping_refund         = $get_pdf_amount($shipping_refund_raw);
        $shipping_tax_refund_raw = $refund->get_shipping_tax();
        $shipping_tax_refund     = $get_pdf_amount($shipping_tax_refund_raw);
        $fee_refund_total_raw    = array_sum(array_map(fn($f) => $f->get_total(), $refund->get_fees()));
        $fee_refund_total        = $get_pdf_amount($fee_refund_total_raw);
        $tax_refund_raw          = $refund->get_total_tax();
        $tax_refund              = $get_pdf_amount($tax_refund_raw);
        $currency = $order->get_currency();
        // Billing
        $billing_address = $order->get_formatted_billing_address();
        $billing_phone   = $order->get_billing_phone();
        $billing_email   = $order->get_billing_email();

        // Refund items
        $items = [];
        foreach ( $refund->get_items() as $item ) {
            $product = $item->get_product();
            $sku     = $product ? $product->get_sku() : '';
            $qty     = $item->get_quantity();
            $total   = $item->get_total();
            $price   = $qty ? $total / $qty : 0;
            $image   = $product ? wp_get_attachment_url( $product->get_image_id() ) : '';

            $items[] = [
                'name'   => $item->get_name(),
                'sku'    => $sku,
                'qty'    => $qty,
                'price'  => $price,
                'amount' => $total,
                'image'  => $image,
            ];
        }

        $document_title = Librax_Invoice_Document_Helper::get_title( 'credit_note', $order );
        // Data to the template
        $data = [
            'document_type'           => 'credit_note',
            'document_title'          => $document_title,
            'document_number'         => $refund_id,
            'date'                    => $refund_date,
            'date_label'             => $date_label,
            'order_status_display'    => $order_status_display,
            'number_label'            => $number_label,
            'order'                   => $order,
            'refund'                  => $refund,
            'order_id'                => $order_id,
            'refund_id'               => $refund_id,
            'order_date'              => $order_date,
            'refund_total'            => $refund_total,
            'subtotal'                => $subtotal,
            'tax_refund'              => $tax_refund,
            'tax_refund_raw'          => $tax_refund_raw,
            'shipping_refund'         => $shipping_refund,
            'shipping_refund_raw'     => $shipping_refund_raw,
            'shipping_tax_refund'     => $shipping_tax_refund,
            'shipping_tax_refund_raw' => $shipping_tax_refund_raw,
            'fee_refund_total'        => $fee_refund_total,
            'fee_refund_total_raw'    => $fee_refund_total_raw,
            'currency'                => $currency,
            'company_name'            => $company_name,
            'company_details'         => $company_details,
            'logo_url'                => $logo_url,
            'logo_width'              => $logo_width,
            'logo_height'             => $logo_height,
            'primary_color'           => $primary_color,
            'primary_r'               => $primary_r,
            'primary_g'               => $primary_g,
            'primary_b'               => $primary_b,
            'billing_address'         => $billing_address,
            'billing_phone'           => $billing_phone,
            'billing_email'           => $billing_email,
            'tax_id_label'            => $tax_id_label,
            'tax_id'                  => $tax_id,
            'invoice_number'          => $invoice_number,
            'items'                   => $items,

        ];

        // Pass to template (folder mode)
        $template_folder = $this->plugin->get_option( 'template', 'default' );

        if ( strpos( $template_folder, 'theme/' ) === 0 ) {
            $folder_real_name = str_replace( 'theme/', '', $template_folder );
            $base_template_dir = get_stylesheet_directory() . '/librax-invoice/';
        } else {
            $folder_real_name = $template_folder;
            $base_template_dir = LIBRAX_INVOICE_PATH . 'templates/';
        }

        $common = $base_template_dir . "{$folder_real_name}/common.php";
        if ( ! file_exists($common) ) $common = LIBRAX_INVOICE_PATH . "templates/default/common.php";
        include_once $common;

        $body_file = $base_template_dir . "{$folder_real_name}/credit-note.php";
        if ( ! file_exists($body_file) ) $body_file = LIBRAX_INVOICE_PATH . "templates/default/credit-note.php";
        include_once $body_file;

        // Creating PDF objects
        $pdf = new libraxPDF();

        if ( ! has_action( 'librax_invoice_pdf_fonts' ) ) {
            Librax_Invoice_Fonts::attach_fonts( $pdf, $data );
        } else {
            do_action( 'librax_invoice_pdf_fonts', $pdf, $data );
        }

        $pdf->data = $data;
        $pdf->AliasNbPages();
        $pdf->SetCreator('LibraX Invoices Plugin');
        $pdf->SetAuthor($company_name);
        $pdf->SetTitle( "{$company_name} - ". $document_title ." #{$refund->get_id()}" );

        $pdf->AddPage();

        do_action( 'librax_credit_note_pdf_body', $pdf, $data );

        // Output PDF
        $filename = str_replace(' ', '-', $document_title) . '-' . $refund->get_id() . '.pdf';

        if ( $dest === 'F' && ! empty( $file_path ) ) {
            $pdf->Output( $file_path, 'F' );
            return;
        }

        if ( ! headers_sent() ) {
            header( 'Content-Type: application/pdf' );
            if ( ob_get_length() ) {
                ob_clean();
            }
            header( 'Content-Disposition: inline; filename="' . $filename . '"' );
        }
        
        $pdf->Output( 'I', $filename );
        exit;
    }


}
