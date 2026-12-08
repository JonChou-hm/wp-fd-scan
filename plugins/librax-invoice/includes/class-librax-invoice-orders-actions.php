<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Orders_Actions {

    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        // Add PDF column
        add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_order_column' ] );

        // Render icons
        add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_order_column' ], 10, 2 );

        // Register bulk actions
        add_filter( 'bulk_actions-edit-shop_order', [ $this, 'register_bulk_actions' ] );

        // Handle bulk actions
        add_filter( 'handle_bulk_actions-edit-shop_order', [ $this, 'handle_bulk_actions' ], 10, 3 );
    }

    /**
     * Add PDF column
     */
    public function add_order_column( $columns ) {
        $columns['librax_pdf_actions'] = __('Documents', 'librax-invoice');
        return $columns;
    }

    /**
     * Render icons for each order
     */
    public function render_order_column( $column, $order_id ) {

        if ( $column !== 'librax_pdf_actions' ) return;

        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        // ============================
        // Render icons
        //============================
        $invoice_title        = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );
        $packing_slip_title   = Librax_Invoice_Document_Helper::get_title( 'packing_slip', $order );

        if ( $order->has_status( 'completed' ) && $order->get_total() > 0 ) {
            $invoice_url = home_url( "/my-account/invoice/{$order_id}/" );
            echo '<a class="button tips" href="' . esc_url($invoice_url) . '" data-tip="' . esc_attr( $invoice_title ) . '" target="_blank" style=" background: #c8d7e1; padding: 10px; margin-right: 10px; border-radius: 4px; display: inline-flex; border: none; ">';
            echo '<img src="' . esc_url( LIBRAX_INVOICE_URL . 'assets/images/invoice-icon.svg?v=' . LIBRAX_INVOICE_VERSION ) . '" width="18" height="18">';
            echo '</a> ';
        }

        if ( Librax_Invoice_Filter::should_show_packing_slip( $order ) )  {
            $packing_url = home_url( "/my-account/packing-slip/{$order_id}/" );
            echo '<a class="button tips" href="' . esc_url($packing_url) . '" data-tip="' . esc_attr( $packing_slip_title ) . '" target="_blank" style=" background: #CDC9D6; padding: 10px; border-radius: 4px; display: inline-flex; border: none;">';
            echo '<img src="' . esc_url( LIBRAX_INVOICE_URL . 'assets/images/packing-slip-icon.svg?v=' . LIBRAX_INVOICE_VERSION ) . '" width="18" height="18">';
            echo '</a>';
        }
    }

    /**
     * Register bulk actions
     */
    public function register_bulk_actions( $actions ) {

        $actions['librax_bulk_invoice']      = __('Download Invoices (ZIP)', 'librax-invoice');
        $actions['librax_bulk_packing_slip'] = __('Download Packing Slips (ZIP)', 'librax-invoice');

        return $actions;
    }

    /**
     * Handle bulk actions
     */
    public function handle_bulk_actions( $redirect, $action, $order_ids ) {

        if ( ! in_array( $action, ['librax_bulk_invoice', 'librax_bulk_packing_slip'], true ) ) {
            return $redirect;
        }

        if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-posts' ) ) {
            wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'librax-invoice' ) );
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__('You do not have permission to download these documents.', 'librax-invoice') );
        }

        $filtered_ids = [];

        foreach ( $order_ids as $order_id ) {

            $order = wc_get_order( $order_id );
            if ( ! $order ) continue;

            if ( $action === 'librax_bulk_invoice' ) {

                // Invoice only for completed orders
                if ( $order->has_status( 'completed' ) ) {
                    $filtered_ids[] = $order_id;
                }

            } elseif ( $action === 'librax_bulk_packing_slip' ) {

                // Packing Slip filtering
                $options = get_option( 'librax_invoice_settings', [] );
                if ( empty( $options['librax_invoice_enable_packing_slip'] ) ) continue;

                if ( $order->has_status( 'refunded' ) ) continue;

                $has_shippable_item = false;

                foreach ( $order->get_items() as $item ) {

                    $product = $item->get_product();
                    if ( ! $product || $product->is_virtual() ) continue;

                    $item_id = $item->get_id();
                    $qty          = $item->get_quantity();
                    $refunded_qty = $order->get_qty_refunded_for_item( $item_id );
                    $shippable_qty = $qty + $refunded_qty;

                    if ( $shippable_qty > 0 ) {
                        $has_shippable_item = true;
                        break;
                    }
                }

                if ( $has_shippable_item ) {
                    $filtered_ids[] = $order_id;
                }
            }
        }

        // Limit 20
        if ( count( $filtered_ids ) > 20 ) {
            wp_die( esc_html__('You can download up to 20 documents at a time.', 'librax-invoice') );
        }

        // If nothing to export
        if ( empty( $filtered_ids ) ) {
            wp_die( esc_html__('No valid orders found for this action.', 'librax-invoice') );
        }

        // Generate ZIP and exit
        $this->generate_zip( $filtered_ids, $action );

        return $redirect;
    }

    /*
     * Generate ZIP and output for download
     */
    private function generate_zip( $order_ids, $action ) {

        if ( ! class_exists( 'ZipArchive' ) ) {
            wp_die( esc_html__('ZIP extension is not available on this server.', 'librax-invoice') );
        }

        $upload_dir = wp_upload_dir();
        $base_dir   = trailingslashit( $upload_dir['basedir'] ) . 'librax-invoice/';
        $pdf_dir    = $base_dir . 'pdf/';
        $zip_dir    = $base_dir . 'zip/';

        wp_mkdir_p( $pdf_dir );
        wp_mkdir_p( $zip_dir );

        // Cleanup orphaned files older than 24 hours before generating new ones
        $this->simple_cleanup($pdf_dir, $zip_dir);

        $prefix       = ($action === 'librax_bulk_invoice') ? 'invoices' : 'packing-slips';
        $zip_filename = sprintf( '%s-%s-%s.zip', $prefix, current_time('Ymd-His'), wp_generate_password(6, false) );
        $zip_path     = $zip_dir . $zip_filename;

        $zip = new ZipArchive();
        if ( $zip->open( $zip_path, ZipArchive::CREATE ) !== true ) {
            wp_die( esc_html__('Unable to create ZIP file.', 'librax-invoice') );
        }

        $generated_pdfs = [];

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) continue;

            // Use random suffix for temp PDF to prevent concurrency conflicts
            $temp_pdf_name = "{$order_id}-" . wp_generate_password(4, false) . ".pdf";
            $pdf_path      = $pdf_dir . $temp_pdf_name;
            $document_number = $this->plugin->numbering->get_invoice_number($order);
            if ( $action === 'librax_bulk_invoice' ) {
                $pdf = new Librax_Invoice_PDF( $this->plugin );
                $pdf->output_invoice( $order, 'F', $pdf_path );
                $zip_entry_name = sanitize_title(Librax_Invoice_Document_Helper::get_title( 'invoice', $order ))."-{$order_id}.pdf"; 
            } else {
                $pdf = new Librax_Packing_Slip_PDF( $this->plugin );
                $pdf->output_packing_slip( $order, 'F', $pdf_path );
                $zip_entry_name = sanitize_title(Librax_Invoice_Document_Helper::get_title( 'packing_slip', $order ))."-{$order_id}.pdf";
            }

            if ( file_exists( $pdf_path ) ) {
                $zip->addFile( $pdf_path, $zip_entry_name );
                $generated_pdfs[] = $pdf_path;
            }
        }

        $zip->close();

        // Output ZIP for download
        if ( file_exists( $zip_path ) ) {
            // Clean output buffer to prevent ZIP corruption
            while ( ob_get_level() ) {
                ob_end_clean();
            }

            header( 'Content-Type: application/zip' );
            header( 'Content-Disposition: attachment; filename="' . esc_attr( $zip_filename ) . '"' );
            header( 'Content-Length: ' . filesize( $zip_path ) );
            header( 'Cache-Control: no-cache, no-store, must-revalidate' );
            header( 'Pragma: no-cache' );
            header( 'Expires: 0' );
            header( 'Connection: close' );

            // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct file streaming is required here to prevent server memory exhaustion.
            $handle = fopen( $zip_path, 'rb' );
            if ( $handle ){
                fpassthru( $handle );
                fclose( $handle );
                // phpcs:enable
                
                if ( ! empty( $generated_pdfs ) && is_array( $generated_pdfs ) ) {
                    foreach ( $generated_pdfs as $file ) {
                        wp_delete_file( $file );
                    }
                }
                wp_delete_file( $zip_path );
            }
            exit;
        }

        wp_die( esc_html__('ZIP file could not be generated.', 'librax-invoice') );
    }

    /*
     * Helper: Cleanup "zombie" files older than 24 hours
     */
    private function simple_cleanup( $pdf_dir, $zip_dir ) {
        $targets = [ $pdf_dir . '*.pdf', $zip_dir . '*.zip' ];
        foreach ( $targets as $pattern ) {
            $files = glob( $pattern );
            if ( ! $files ) continue;
            foreach ( $files as $file ) {
                if ( is_file( $file ) && ( time() - filemtime( $file ) > DAY_IN_SECONDS ) ) {
                    wp_delete_file( $file );
                }
            }
        }
    }

}
