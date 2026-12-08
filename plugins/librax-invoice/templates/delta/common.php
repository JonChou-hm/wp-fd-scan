<?php
/*
 * Template Name: Delta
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
    $pdf->SetFont($d['font_bold'],'',20);
    $pdf->Cell(0,10, $d['document_title'], 0, 0, 'L');

    $pdf->SetFont($d['font_bold'],'',12);
    $pdf->Cell(0,10, $d['company_name'], 0, 1, 'R');

    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->MultiCell(0,5, $d['company_details'], 0, 'R');

    $pdf->Ln(8);

}

// ========== Footer ==========
add_action( 'librax_invoice_pdf_footer', 'librax_invoice_pdf_footer', 10, 2 );
function librax_invoice_pdf_footer($pdf, $d) {
    
    $pdf->SetY(-15);

    $pdf->SetFont($d['font_normal'],'',8);

    if ($d['document_type'] === 'invoice') {
        $pdf->Cell(0,10, __('Thank you for your shopping.', 'librax-invoice'), 0, 0, 'L');
    }else{
        $pdf->Cell(0,10, home_url(), 0, 0, 'C');
    }
    // translators: %d is the current page number, while {nb} is a special placeholder for the total page count (often used in FPDF/TFPDF).
    $pageno_template = __('Page %d of {nb}', 'librax-invoice');

    $pageno_text = str_replace(
        '%d',
        $pdf->PageNo(),
        $pageno_template
    );

    $pdf->Cell(0,10, $pageno_text, 0, 0, 'R');
}

