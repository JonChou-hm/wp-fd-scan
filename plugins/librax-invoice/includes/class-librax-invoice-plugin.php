<?php

if ( ! defined( 'ABSPATH' ) ) exit;

require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-admin.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-endpoints.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-taxid.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-numbering.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-pdfengine.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-pdf.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-credit-note-pdf.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-packing-slip-pdf.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-email-attachment.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-orders-actions.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-edit-order.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-document-helper.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-filter.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-fonts.php';
require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-compat.php';

class Librax_Invoice_Plugin {

    private static $instance = null;

    private $settings;

    /** @var Librax_Invoice_Admin */
    public $admin;

    /** @var Librax_Invoice_PDF */
    public $invpdf;

    /** @var Librax_Packing_Slip_PDF */
    public $pspdf;

    /** @var Librax_Credit_Note_PDF */
    public $cnpdf;

    /** @var Librax_Invoice_Endpoints */
    public $endpoints;

    /** @var Librax_Invoice_TaxID */
    public $taxid;

    /** @var Librax_Invoice_Numbering */
    public $numbering;

    /** @var Librax_Invoice_Email_Attachment */
    public $email_attachment;

    /** @var Librax_Invoice_Orders_Actions */
    public $orders_actions;

    /** @var Librax_Invoice_Edit_Order */
    public $edit_order;

    /** @var Librax_Invoice_Fonts */
    public $fonts;

    /** @var Librax_Invoice_Compat */
    public $compat;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {

        $this->settings = get_option( 'librax_invoice_settings', array() );

        $this->admin               = new Librax_Invoice_Admin( $this );
        $this->invpdf              = new Librax_Invoice_PDF( $this );
        $this->pspdf               = new Librax_Packing_Slip_PDF( $this );
        $this->cnpdf               = new Librax_Credit_Note_PDF( $this );
        $this->endpoints           = new Librax_Invoice_Endpoints( $this );
        $this->taxid               = new Librax_Invoice_TaxID( $this );
        $this->numbering           = new Librax_Invoice_Numbering( $this );
        $this->email_attachment    = new Librax_Invoice_Email_Attachment( $this );
        $this->orders_actions      = new Librax_Invoice_Orders_Actions( $this );
        $this->edit_order          = new Librax_Invoice_Edit_Order( $this );
        $this->fonts               = new Librax_Invoice_Fonts( $this );
        $this->compat              = new Librax_Invoice_Compat( $this );
    }

    public function get_option( $key, $default = '' ) {
        return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : $default;
    }

    public function get_all_options() {
        return $this->settings;
    }

}
