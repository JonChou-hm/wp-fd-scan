<?php

if ( ! defined( 'ABSPATH' ) ) exit;

if ( file_exists( LIBRAX_INVOICE_PATH . 'vendor/pdf/librax-tfpdf.php' ) ) {
    require_once LIBRAX_INVOICE_PATH . 'vendor/pdf/librax-tfpdf.php'; 

    class LibraxPDF extends LibraX_tFPDF {

        public $data;

        public function Header() {
            do_action( 'librax_invoice_pdf_header', $this, $this->data );
        }

        public function Footer() {
            do_action( 'librax_invoice_pdf_footer', $this, $this->data );
        }

        public function add_custom_unicode_font( $name, $style, $file ) {
            $this->AddFont( $name, $style, $file, true );
        }

    }
}