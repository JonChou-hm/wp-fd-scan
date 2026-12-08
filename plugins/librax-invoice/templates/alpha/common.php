<?php
/*
 * Template Name: Alpha
 * Author: LibraX
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== font ==========

// ========== Header ==========
add_action( 'librax_invoice_pdf_header', 'librax_invoice_pdf_header', 10, 2 );
function librax_invoice_pdf_header( $pdf, $d ) {

    $pdf->SetFillColor($d['primary_r'], $d['primary_g'], $d['primary_b']);
    $pdf->Rect(0, 0, $pdf->GetPageWidth(), 1.2, 'F');

    $pdf->SetTextColor(26, 26, 26);
    // Title
    $pdf->SetFont($d['font_bold'],'',16);
    $pdf->Cell(0, 12, ucwords($d['document_title']), 0, 1, 'L');

    $pdf->Ln(2);
    $pdf->SetFont($d['font_bold'],'',9);


    $header_text = "";
    $header_text .=
        $d['number_label'] . ": " . $d['document_number'] . "\n" .
        $d['date_label'] . ": " . $d['date'];

    if ($d['order_status_display']) {  
        $header_text .= "\n" . __('Status', 'librax-invoice') . ': ' . $d['order_status_display'];
    }  
    
    if ($d['document_type'] === 'credit_note') {
        $header_text .= "\n" . __('Order Date', 'librax-invoice') . ': ' . $d['order_date'] . "\n" . __('Invoice number', 'librax-invoice') . ': ' . $d['invoice_number'];
    }
    if ($d['document_type'] === 'packing_slip') {
        $header_text .= "\n" . __('Printed', 'librax-invoice') . ': ' . $d['print_time'];
    }

    $pdf->MultiCell(0, 5, $header_text, 0, 'L');


    $pageWidth = $pdf->GetPageWidth(); 
    $rightMargin = 10;
    $x = $pageWidth - $d['logo_width'] - $rightMargin;
    $y = 12;

    if ( ! empty( $d['logo_url'] ) ) {
        $pdf->Image( $d['logo_url'], $x, $y, $d['logo_width'], $d['logo_height'] );
    }

    $pdf->Ln(8);

}

// ========== Footer ==========
add_action( 'librax_invoice_pdf_footer', 'librax_invoice_pdf_footer', 10, 2 );
function librax_invoice_pdf_footer($pdf, $d) {
    
    $pdf->SetY(-15);

    $pdf->SetFont($d['font_normal'],'',8);

    $pdf->Cell(0,10, home_url(), 0, 0, 'C');
    // translators: %d is the current page number, while {nb} is a special placeholder for the total page count (often used in FPDF/TFPDF).
    $pageno_template = __('Page %d of {nb}', 'librax-invoice');

    $pageno_text = str_replace(
        '%d',
        $pdf->PageNo(),
        $pageno_template
    );

    $pdf->Cell(0,10, $pageno_text, 0, 0, 'R');
}

