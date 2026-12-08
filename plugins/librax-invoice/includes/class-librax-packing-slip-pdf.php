<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Packing_Slip_PDF {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;
    }

    public function output_packing_slip( $order, $dest = 'I', $file_path = '' ) {

        if ( ! extension_loaded('mbstring') ) {
            wp_die( esc_html__('PDF Engine Error: The mbstring extension is not installed. This extension is required to handle character encoding for PDF generation. Please contact your site administrator.', 'librax-invoice') );
        }

        if ( ! Librax_Invoice_Filter::should_show_packing_slip( $order ) ) {
            wp_die( esc_html__('Packing slip is not available for this order.', 'librax-invoice') );
        }
        
        if ( ! $order instanceof WC_Order ) {
            wp_die( esc_html__('Invalid order.', 'librax-invoice') );
        }

        $options = $this->plugin->get_all_options();

        // Company info
        $company_name  = $options['librax_invoice_company_name'] ?? '';
        $company_details  = $options['librax_invoice_company_details'] ?? '';
        $note          = $options['librax_invoice_note'] ?? '';

        $primary_color = $options['librax_invoice_primary_color'] ?? '#333333';
        $primary_r = $primary_g = $primary_b = 0;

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
        $order_id              = $order->get_id();
        $order_date            = date_i18n(get_option('date_format'), $order->get_date_created()->getTimestamp());
        $order_status          = $order->get_status();
        $order_status_display  = ($order_status === 'completed') ? '' : ucfirst($order_status);

        $full_format = get_option('date_format') . ' ' . get_option('time_format') ;
        $print_time = date_i18n( $full_format, current_time( 'timestamp' ) );

        // Shipping
        $shipping_address = $order->get_formatted_shipping_address();
        //$shipping_name    = $order->get_formatted_shipping_full_name();
        $shipping_phone   = $order->get_shipping_phone();
        $shipping_name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );

        if ( empty( $shipping_name ) ) {
            $shipping_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        }

        if ( empty( $shipping_phone ) ) {
            $shipping_phone = $order->get_billing_phone();
        }

        // Refund
        $has_qty_change = false;

        foreach ( $order->get_items() as $item ) {

            $product = $item->get_product();

            if ( $product && $product->is_virtual() ) {
                continue;
            }

            $item_id = $item->get_id();

            $qty          = $item->get_quantity();
            $refunded_qty = $order->get_qty_refunded_for_item( $item_id ); 

            $shippable_qty = $qty + $refunded_qty;

            if ( $shippable_qty !== $qty ) {
                $has_qty_change = true;
                break;
            }
        }

        // Item list
        $compat = new Librax_Invoice_Compat();

        $items = [];
        $items_meta = [];

        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            $sku     = $product ? $product->get_sku() : '';
            $qty     = $item->get_quantity();
            // Virtual Filtering
            if ( $product && $product->is_virtual() ) {
                continue;
            }

            $item_id = $item->get_id();
            $refunded_qty = $order->get_qty_refunded_for_item( $item_id );
            $shippable_qty = $qty + $refunded_qty;

            if ( $shippable_qty <= 0 ) {
                continue;
            }

            $total = $item->get_total(); 
            $price = $qty ? $total / $qty : 0;
            $image   = $product ? wp_get_attachment_url( $product->get_image_id() ) : '';
            $items[] = [
                'name'   => $item->get_name(),
                'sku'    => $product ? $product->get_sku() : '',
                'qty'    => $shippable_qty,
                'price'  => $price,
                'amount' => $price * $shippable_qty,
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

        // Total QTY
        $total_qty = 0;
        foreach ( $items as $it ) {
            $total_qty += $it['qty'];
        }

        //Shipping Method
        $shipping_method = $order->get_shipping_method();
        $shipping_methods = [];
        foreach ( $order->get_shipping_methods() as $shipping_item ) {
            $shipping_methods[] = $shipping_item->get_name();
        }
        $shipping_method = implode("\n", $shipping_methods);
        //Shipping Method
        $customer_note = $order->get_customer_note();

        // number_label
        $number_label  = __('Order Number', 'librax-invoice');
        $date_label    = __('Order Date', 'librax-invoice');
        $document_title = Librax_Invoice_Document_Helper::get_title( 'packing_slip', $order );
        // Data to the template.
        $data = [
            'document_type'          => 'packing_slip',   
            'document_title'         => $document_title,
            'order'                  => $order,
            'order_id'               => $order_id,
            'date'                   => $order_date,
            'date_label'             => $date_label,
            'order_status_display'   => $order_status_display,
            'has_qty_change'         => $has_qty_change,

            'company_name'           => $company_name,
            'company_details'        => $company_details,
            'logo_url'               => $logo_url,
            'logo_width'             => $logo_width,
            'logo_height'            => $logo_height,

            'number_label'           => $number_label,
            'document_number'        => $order_id,
            'print_time'             => $print_time,

            'primary_color'          => $primary_color,
            'primary_r'              => $primary_r,
            'primary_g'              => $primary_g,
            'primary_b'              => $primary_b,

            'shipping_address'       => $shipping_address,
            'shipping_phone'         => $shipping_phone,
            'shipping_name'          => $shipping_name,

            'items'                  => $items,
            'items_meta'             => $items_meta,
            'total_qty'              => $total_qty,
            'shipping_method'        => $shipping_method,
            'customer_note'          => $customer_note,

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

        $body_file = $base_template_dir . "{$folder_real_name}/packing-slip.php";
        if ( ! file_exists($body_file) ) $body_file = LIBRAX_INVOICE_PATH . "templates/default/packing-slip.php";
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
        $pdf->SetTitle( "{$company_name} - ". $document_title ." #{$order_id}" );

        $pdf->AddPage();

        do_action( 'librax_packing_slip_pdf_body', $pdf, $data );

        // Output PDF
        $filename = str_replace(' ', '-', $document_title) . '-' . $order_id . '.pdf';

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
