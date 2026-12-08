<?php
/*
 * Template Name: Gamma
 * Author: LibraX
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== font ==========

// ========== Header ==========
add_action( 'librax_invoice_pdf_header', 'librax_invoice_pdf_header', 10, 2 );
function librax_invoice_pdf_header( $pdf, $d ) {

    $pdf->SetFillColor($d['primary_r'], $d['primary_g'], $d['primary_b']);
    $pdf->Rect(0, 0, $pdf->GetPageWidth(), 1.8, 'F');
    
    $pdf->SetTextColor(51, 51, 51);

    if ( ! empty( $d['logo_url'] ) ) {
        $pdf->Image( $d['logo_url'], 10, 12, $d['logo_width'], $d['logo_height'] );
    }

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
    $pdf->Cell(0,10, home_url(), 0, 0, 'C');

    $pdf->Cell(0,10, 'page '.$pdf->PageNo().' of {nb}', 0, 0, 'R');
}

