<?php
/*
 * Template Name: Default
 * Author: LibraX
*/

if ( ! defined( 'ABSPATH' ) ) exit;

/*/ ========== font ==========
add_action( 'librax_invoice_pdf_fonts', 'librax_invoice_pdf_fonts', 10, 2 );
function librax_invoice_pdf_fonts( $pdf, $d ) {
    $pdf->AddFont('MiSans-Normal','','MiSans-Normal.ttf',true);
    $pdf->AddFont('MiSans-Demibold','','MiSans-Demibold.ttf',true);
}*/

// ========== Header ==========
add_action( 'librax_invoice_pdf_header', 'librax_invoice_pdf_header', 10, 2 );
function librax_invoice_pdf_header( $pdf, $d ) {

    if ( ! empty( $d['logo_url'] ) ) {
        $pdf->Image( $d['logo_url'], 10, 12, $d['logo_width'], $d['logo_height'] );
    }

    $pdf->SetTextColor(26, 26, 26);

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

    $pdf->Cell(0, 10, $pageno_text, 0, 0, 'R');

}

