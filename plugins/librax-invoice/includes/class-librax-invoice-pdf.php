<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_PDF {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;
    }

    public function output_invoice( $order, $dest = 'I', $file_path = '' ) {

        if ( ! extension_loaded('mbstring') ) {
            wp_die( esc_html__('PDF Engine Error: The mbstring extension is not installed. This extension is required to handle character encoding for PDF generation. Please contact your site administrator.', 'librax-invoice') );
        }

        if ( ! Librax_Invoice_Filter::should_show_invoice( $order ) ) {
            wp_die( esc_html__('Invoice not available yet.', 'librax-invoice') );
        }

        if ( ! $order instanceof WC_Order ) {
            wp_die( esc_html__('Invalid order.', 'librax-invoice') );
        }

        $options = $this->plugin->get_all_options();

        // Company details
        $company_name     = $options['librax_invoice_company_name'] ?? '';
        $company_details  = $options['librax_invoice_company_details'] ?? '';

        $note             = $options['librax_invoice_note'] ?? '';

        $primary_color    = $options['librax_invoice_primary_color'] ?? '#333333';
        $primary_r        = $primary_g = $primary_b = 0;

        if ( $primary_color && preg_match( '/^#?[0-9a-fA-F]{6}$/', $primary_color ) ) {
            $hex = ltrim( $primary_color, '#' );
            list( $primary_r, $primary_g, $primary_b ) = sscanf( '#' . $hex, "#%02x%02x%02x" );
        }

        // Logo
        $logo_data = Librax_Invoice_Document_Helper::get_logo_data($options);

        $logo_url    = $logo_data['url'];
        $logo_width  = $logo_data['width'];
        $logo_height = $logo_data['height'];

        // Tax ID
        $country       = $order->get_billing_country();
        $tax_id_label  = Librax_Invoice_TaxID::get_label_static( $country );
        $tax_id        = $order->get_meta( '_billing_tax_id', true );

        // Basic order data
        $order_id     = $order->get_id();

        $completed_date       = $order->get_date_completed();
        $invoice_date         = $completed_date ? $completed_date : $order->get_date_created();
        $order_date           = date_i18n( get_option( 'date_format' ), $invoice_date->getTimestamp() );
        $order_status         = $order->get_status();
        $order_status_display = ($order_status === 'completed') ? '' : ucfirst($order_status);

        // QR code
        $order_pay_url  = '';
        $qr_code_matrix = '';

        if ( in_array( $order_status, array( 'pending', 'on-hold' ), true ) ) {
            $order_pay_url = $order->get_checkout_payment_url();
            
            if ( ! empty( $order_pay_url ) ) {
                $qr_code_matrix = $this->generate_pay_qrcode_matrix( $order, $order_pay_url );
            }
        }

        // Bank details
        $bank_details = '';

        $options = $this->plugin->get_all_options();
        $enable_proforma = ! empty( $options['librax_invoice_enable_proforma'] );

        $is_bacs = ( $order->get_payment_method() === 'bacs' );
        $is_proforma = ( $enable_proforma && $order_status !== 'completed' );

        if ( $is_bacs && $is_proforma ) {
            $bank_details = $options['librax_invoice_bank_details'] ?? '';
        }
        $bank_info     = $options['librax_invoice_bank_details'] ?? '';

        // number_label
        switch ($order_status) {

            case 'pending':
            case 'processing':
            case 'on-hold':
                $number_label  = __('Order Number', 'librax-invoice');
                $date_label    = __('Order Date', 'librax-invoice');
                break;

            case 'completed':
                $number_label  = __('Invoice Number', 'librax-invoice');
                $date_label    = __('Invoice Date', 'librax-invoice');
                break;

            default:
                $number_label  = '';
                break;
        }

        // invoice number
        $document_number = $this->plugin->numbering->get_existing_invoice_number($order);

        // Billing
        $billing_address = $order->get_formatted_billing_address();
        $billing_phone   = $order->get_billing_phone();
        $billing_email   = $order->get_billing_email();

        // Item list
        $compat = new Librax_Invoice_Compat();

        $items = [];
        $items_meta = [];
        foreach ( $order->get_items() as $item ) {

            $product = $item->get_product();
            $sku     = $product ? $product->get_sku() : '';
            $qty     = $item->get_quantity();
            $total   = $item->get_total(); 
            $image   = $product ? wp_get_attachment_url( $product->get_image_id() ) : '';
            $items[] = [
                'name'   => $item->get_name(),
                'sku'    => $sku,
                'qty'    => $qty,
                'amount' => $total,
                'price'  => $qty ? $total / $qty : 0,
                'image'  => $image,
            ];

            // --- compat ---
            $raw_meta = $compat->get_all_item_meta( $item );
            $clean_meta = array_map(
                function($group) {
                    return array_map('wp_strip_all_tags', $group);
                },
                $raw_meta
            );

            $items_meta[] = $clean_meta;
        }

        $gateway = wc_get_payment_gateway_by_order( $order );
        $payment_method_title = $gateway ? $gateway->get_title() : $order->get_payment_method_title();
        // Amount
        $get_pdf_amount = function( $amount, $order ) {
            return wp_strip_all_tags(
                wc_price( $amount, [ 'currency' => $order->get_currency() ] )
            );
        };
        

        $subtotal               = $get_pdf_amount( $order->get_subtotal(), $order );
        $discount_total_raw     = $order->get_discount_total();
        $discount_total         = $get_pdf_amount( $order->get_discount_total(), $order );
        $shipping_total_raw     = $order->get_shipping_total();
        $shipping_total         = $get_pdf_amount( $order->get_shipping_total(), $order );
        $shipping_tax_raw       = $order->get_shipping_tax();
        $shipping_tax           = $get_pdf_amount( $order->get_shipping_tax(), $order );
        $cart_tax_raw           = $order->get_cart_tax();
        $cart_tax               = $get_pdf_amount( $order->get_cart_tax(), $order );
        // Fees
        $fees = [];
        foreach ( $order->get_fees() as $fee ) {
            $fees[] = [
                'name'  => $fee->get_name(),
                'total' => $get_pdf_amount( $fee->get_total(), $order ),
                'tax'   => $get_pdf_amount( $fee->get_total_tax(), $order ),
            ];
        }
        $tax_total_raw  = $order->get_total_tax();
        $tax_total      = $get_pdf_amount( $order->get_total_tax(), $order );
        //Tax Breakdown
        $tax_items = [];
        foreach ( $order->get_tax_totals() as $code => $tax ) {
            $tax_items[] = [
                'label'  => $tax->label,
                'amount' => $tax->amount,
            ];
        }
        $currency = $order->get_currency();
        $order_total     = $get_pdf_amount($order->get_total(), $order );

        // Refund
        $credit_note = '';
        if ( ! empty( $order->get_refunds() ) ) {
            $credit_note = __('This invoice has associated credit notes.', 'librax-invoice');
        }
        $document_title  = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );

        // Data to the template.
        $data = [
            'document_type'           => 'invoice', 
            'document_title'          => $document_title,
            'order'                   => $order,
            'order_id'                => $order_id,
            'date'                    => $order_date,
            'date_label'              => $date_label,
            'order_status_display'    => $order_status_display,

            'company_name'            => $company_name,
            'company_details'         => $company_details,
            'logo_url'                => $logo_url,
            'logo_width'              => $logo_width,
            'logo_height'             => $logo_height,
            'order_pay_url'           => $order_pay_url,
            'qr_code_matrix'          => $qr_code_matrix,
            'bank_info'               => $bank_info,
            'bank_details'            => $bank_details,
            'number_label'            => $number_label,
            'document_number'         => $document_number,
            'note'                    => $note,

            'primary_color'           => $primary_color,
            'primary_r'               => $primary_r,
            'primary_g'               => $primary_g,
            'primary_b'               => $primary_b,

            'billing_address'         => $billing_address,
            'billing_phone'           => $billing_phone,
            'billing_email'           => $billing_email,

            'tax_id_label'            => $tax_id_label,
            'tax_id'                  => $tax_id,

            'items'                   => $items,
            'items_meta'              => $items_meta,
            'subtotal'                => $subtotal,
            'discount_total'          => $discount_total,
            'discount_total_raw'      => $discount_total_raw,
            'shipping_total'          => $shipping_total,
            'shipping_total_raw'      => $shipping_total_raw,

            'credit_note'             => $credit_note,
            'currency'                => $currency,
            'order_total'             => $order_total,

            'payment_method'          => $payment_method_title,

            'shipping_tax'            => $shipping_tax,
            'shipping_tax_raw'        => $shipping_tax_raw,
            'cart_tax'                => $cart_tax,
            'cart_tax_raw'            => $cart_tax_raw,
            'fees'                    => $fees,
            'tax_total'               => $tax_total,
            'tax_total_raw'           => $tax_total_raw,
            'tax_items'               => $tax_items,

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

        // 1. common.php (font + header + footer)
        $common = $base_template_dir . "{$folder_real_name}/common.php";
        if ( ! file_exists($common) ) $common = LIBRAX_INVOICE_PATH . "templates/default/common.php";
        include_once $common;

        // 2. invoice.php (body)
        $body_file = $base_template_dir . "{$folder_real_name}/invoice.php";
        if ( ! file_exists($body_file) ) $body_file = LIBRAX_INVOICE_PATH . "templates/default/invoice.php";
        include_once $body_file;
        
        // Creating PDF objects
        $pdf = new LibraxPDF();

        if ( ! has_action( 'librax_invoice_pdf_fonts' ) ) {
            Librax_Invoice_Fonts::attach_fonts( $pdf, $data );
        } else {
            do_action( 'librax_invoice_pdf_fonts', $pdf, $data );
        }

        $pdf->data = $data;

        $pdf->AliasNbPages();
        $pdf->SetCreator('LibraX Invoices Plugin');
        $pdf->SetAuthor($company_name);
        $pdf->SetTitle( "{$company_name} - ". $document_title ." #{$document_number}" );

        $pdf->AddPage();

        // PDF BODY
        do_action( 'librax_invoice_pdf_body', $pdf, $data );

        // Output PDF
        $filename = str_replace(' ', '-', $document_title) . '-' . $document_number . '.pdf';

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

    // QR code
    private function generate_pay_qrcode_matrix( $order, $order_pay_url ) {
        if ( ! class_exists( '\chillerlan\QRCode\QRCode' ) ) {
            $autoload_path = LIBRAX_INVOICE_PATH . 'vendor/qrcode/vendor/autoload.php';
            if ( file_exists( $autoload_path ) ) {
                require_once $autoload_path;
            } else {
                return ''; 
            }
        }
        try {
            $options = new \chillerlan\QRCode\QROptions([
                'version'  => -1, 
                'eccLevel' => \chillerlan\QRCode\QRCode::ECC_L,
            ]);
            $qrcode = new \chillerlan\QRCode\QRCode($options);
            return $qrcode->getMatrix($order_pay_url);
        } catch ( \Exception $e ) {
            if ( function_class_exists( 'WC_Logger' ) ) {
                $logger = wc_get_logger();
                $logger->error( 'LibraX QR Error: ' . $e->getMessage(), array( 'source' => 'librax-qrcode' ) );
            }
            return '';
        }
    }

    public static function draw_vector_qr( &$pdf, $matrix, $x, $y, $size = 20.0 ) {
        if ( empty( $matrix ) || ! is_object( $matrix ) || ! method_exists( $matrix, 'size' ) ) {
            return;
        }

        $moduleCount = $matrix->size(); 
        if ( $moduleCount <= 0 ) {
            return;
        }

        $pixel_size = $size / $moduleCount; 
        $original_color = isset( $pdf->GetFillColor ) ? $pdf->GetFillColor() : null;
        
        $pdf->SetFillColor( 0, 0, 0 );

        for ( $row = 0; $row < $moduleCount; $row++ ) {
            for ( $col = 0; $col < $moduleCount; $col++ ) {
                if ( $matrix->check( $col, $row ) ) {
                    $cur_x = $x + ( $col * $pixel_size );
                    $cur_y = $y + ( $row * $pixel_size );
                    $pdf->Rect( $cur_x, $cur_y, $pixel_size, $pixel_size, 'F' );
                }
            }
        }

        if ( empty( $original_color ) ) {
            $pdf->SetFillColor( 51, 51, 51 );
        }
    }
    
}
