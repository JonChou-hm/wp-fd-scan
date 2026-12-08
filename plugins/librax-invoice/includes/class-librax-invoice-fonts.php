<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Fonts {

    public static function get_font_families() {
        return array(

            'courier' => array(
                'normal_name' => 'Courier', 
                'normal_file' => '', 
                'bold_name'   => 'Helvetica', 
                'bold_file'   => ''
            ),

            // --- fonts ---
            'inter_18pt_light' => array(
                'normal_name' => 'Inter_18pt-Light', 
                'normal_file' => 'Inter_18pt-Light.ttf', 
                'bold_name'   => 'Inter_18pt-Medium', 
                'bold_file'   => 'Inter_18pt-Medium.ttf'
            ),
            'inter_18pt' => array(
                'normal_name' => 'Inter_18pt-Regular', 
                'normal_file' => 'Inter_18pt-Regular.ttf', 
                'bold_name'   => 'Inter_18pt-SemiBold', 
                'bold_file'   => 'Inter_18pt-SemiBold.ttf'
            ),
            'ibmplexmono'     => array(
                'normal_name' => 'IBMPlexMono-ExtraLight', 
                'normal_file' => 'IBMPlexMono-ExtraLight.ttf', 
                'bold_name'   => 'Inter_18pt-Regular', 
                'bold_file'   => 'Inter_18pt-Regular.ttf'
            ),
            'notosans'        => array(
                'normal_name' => 'NotoSans-Regular', 
                'normal_file' => 'NotoSans-Regular.ttf', 
                'bold_name'   => 'NotoSans-SemiBold', 
                'bold_file'   => 'NotoSans-SemiBold.ttf'
            ),
            'notosanslight'   => array(
                'normal_name' => 'NotoSans-Light', 
                'normal_file' => 'NotoSans-Light.ttf', 
                'bold_name'   => 'NotoSans-Medium', 
                'bold_file'   => 'NotoSans-Medium.ttf'
            ),
            'notoserif'       => array(
                'normal_name' => 'NotoSerif-Light', 
                'normal_file' => 'NotoSerif-Light.ttf', 
                'bold_name'   => 'NotoSerif-SemiBold', 
                'bold_file'   => 'NotoSerif-SemiBold.ttf'
            ),
            'misans'          => array(
                'normal_name' => 'MiSans-Normal', 
                'normal_file' => 'MiSans-Normal.ttf', 
                'bold_name'   => 'MiSans-Demibold', 
                'bold_file'   => 'MiSans-Demibold.ttf'
            )
        );
    }

    public static function get_family( $key ) {
        $families = self::get_font_families();

        $key = strtolower( str_replace( ' ', '', $key ) ); 

        return isset( $families[$key] ) ? $families[$key] : $families['inter_18pt'];
    }

    public static function attach_fonts( $pdf, &$data ) {
        $options = get_option('librax_invoice_settings');
        $selected_key = isset( $options['librax_invoice_fonts'] ) ? $options['librax_invoice_fonts'] : 'inter_18pt';
        
        $config = self::get_family( $selected_key );

        if ( ! empty( $config['normal_file'] ) ) {

            $default_dir = LIBRAX_INVOICE_PATH . "vendor/pdf/font/unifont/";

            $wp_upload_dir = wp_upload_dir();
            $custom_dir = $wp_upload_dir['basedir'] . '/librax-invoice/unifont/';

            $normal_paths = [
                $default_dir . $config['normal_file'],
                $custom_dir  . $config['normal_file']
            ];

            $bold_paths = [
                $default_dir . $config['bold_file'],
                $custom_dir  . $config['bold_file']
            ];

            $min_size = 30 * 1024;

            $normal_ok = false;
            foreach ($normal_paths as $path) {
                if ( file_exists($path) && filesize($path) > $min_size ) {
                    $normal_ok = true;
                    break;
                }
            }

            $bold_ok = false;
            foreach ($bold_paths as $path) {
                if ( file_exists($path) && filesize($path) > $min_size ) {
                    $bold_ok = true;
                    break;
                }
            }

            if ( ! $normal_ok || ! $bold_ok ) {
                $config = self::get_family( 'inter_18pt' );
            }
        }

        $data['font_normal'] = $config['normal_name'];
        $data['font_bold']   = $config['bold_name'];

        if ( ! empty( $config['normal_file'] ) ) {
        $pdf->add_custom_unicode_font($config['normal_name'], '', $config['normal_file']);
        $pdf->add_custom_unicode_font($config['bold_name'], '', $config['bold_file']);
        }
    }

    public static function ensure_font_values( &$data ) {
        if ( empty( $data['font_normal'] ) ) {
            $data['font_normal'] = 'Inter_18pt-Regular';
        }
        if ( empty( $data['font_bold'] ) ) {
            $data['font_bold'] = 'Inter_18pt-SemiBold';
        }
    }
}