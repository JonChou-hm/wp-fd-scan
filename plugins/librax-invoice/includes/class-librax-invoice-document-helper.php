<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Handle document titles and filenames
 */
class Librax_Invoice_Document_Helper {

    public static function get_title( $type, WC_Order $order ) {
        switch ( $type ) {
            case 'invoice':
                // Check for order status to differentiate Proforma vs Invoice
                return $order->has_status( 'completed' ) 
                    ? __('Invoice', 'librax-invoice') 
                    : __('Proforma Invoice', 'librax-invoice');

            case 'packing_slip':
                return __('Packing Slip', 'librax-invoice');

            case 'credit_note':
                return __('Credit Note', 'librax-invoice');
            
            default:
                return apply_filters( 'librax_invoice_default_title', __('Document', 'librax-invoice'), $type, $order );
        }
    }

    /**
     * Fix: Slug should be based on $type, not translated title
     */
    public static function get_slug( $type, WC_Order $order ) {
        // Use sanitize_title() which is the WP standard for slugs
        return sanitize_title( $type );
    }

    public static function get_logo_data(array $options = []): array
    {
        $logo_id = isset($options['librax_invoice_logo']) 
                ? (int) $options['librax_invoice_logo'] 
                : 0;

        $logo_url  = $logo_id ? wp_get_attachment_url($logo_id) : '';
        $logo_path = $logo_id ? get_attached_file($logo_id) : '';

        $logo_width  = 0.0;
        $logo_height = 0.0;

        if ($logo_url && $logo_path && file_exists($logo_path)) {
            $image_size = @getimagesize($logo_path);
            
            if ($image_size !== false) {
                [$w_px, $h_px] = $image_size;

                if ($w_px > 0 && $h_px > 0) {
                    $ratio = $w_px / $h_px;
                    $max_w = 44;
                    $is_square = ($ratio > 0.9 && $ratio < 1.1);
                    $max_h = $is_square ? 16 : 22;

                    $logo_width  = $max_w;
                    $logo_height = $logo_width / $ratio;

                    if ($logo_height > $max_h) {
                        $logo_height = $max_h;
                        $logo_width  = $logo_height * $ratio;
                    }
                }
            }
        }

        return [
            'url'    => $logo_url,
            //'path'   => $logo_path,
            'width'  => $logo_width,
            'height' => $logo_height,
        ];
    }

}