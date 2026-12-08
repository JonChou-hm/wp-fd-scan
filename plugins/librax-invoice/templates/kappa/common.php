<?php
/*
 * Template Name: Kappa
 * Author: LibraX
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== font ==========

// ========== Header ==========
add_action( 'librax_invoice_pdf_header', 'librax_invoice_pdf_header', 10, 2 );
function librax_invoice_pdf_header( $pdf, $d ) {

    $pdf->SetTextColor(26, 26, 26);

    $startY    = $pdf->GetY();
    $pageWidth = $pdf->GetPageWidth();

    // --- Logo ---
    if (!empty($d['logo_url'])) {
        list($w, $h) = getimagesize($d['logo_url']);
        $ratio = $w / $h;

        $final_w = 40;
        $final_h = 40 / $ratio;

        if ($final_h > 20) {
            $final_h = 20;
            $final_w = 20 * $ratio;
        }

        $pdf->Image(
            $d['logo_url'],
            ($pageWidth - $final_w) / 2, 
            $startY + 2,
            $final_w,
            $final_h
        );
    }

    // --- Left Header ---
    $header_text  = $d['number_label'] . ": " . $d['document_number'] . "\n";
    $header_text .= $d['date_label'] . ": " . $d['date'];

    if (!empty($d['order_status_display'])) {
        $header_text .= "\n" . __('Status', 'librax-invoice') . ': ' . $d['order_status_display'];
    }

    if ($d['document_type'] === 'credit_note') {
        $header_text .= "\n" . __('Order Date', 'librax-invoice') . ': ' . $d['order_date'];
        $header_text .= "\n" . __('Invoice number', 'librax-invoice') . ': ' . $d['invoice_number'];
    }

    if ($d['document_type'] === 'packing_slip') {
        $header_text .= "\n" . __('Printed', 'librax-invoice') . ': ' . $d['print_time'];
    }

    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->SetXY(10, $startY);
    $pdf->MultiCell(90, 5, $header_text, 0, 'L');
    $leftBottom = $pdf->GetY();

    // --- Right Header ---
    $rightX = $pageWidth - 10 - 70;

    $pdf->SetXY($rightX, $startY);
    $pdf->SetFont($d['font_bold'],'',12);
    $pdf->Cell(70, 6, $d['company_name'], 0, 1, 'R');

    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->SetX($rightX);
    $pdf->MultiCell(70, 5, $d['company_details'], 0, 'R');
    $rightBottom = $pdf->GetY();

    $pdf->SetY(max($leftBottom, $rightBottom, $startY + $d['logo_height']) + 4);
}

// ========== Footer ==========
add_action( 'librax_invoice_pdf_footer', 'librax_invoice_pdf_footer', 10, 2 );
function librax_invoice_pdf_footer($pdf, $d) {
    
    $pdf->SetY(-15);

    $pdf->SetFont($d['font_normal'],'',8);

    $pdf->Cell(0,10, home_url(), 0, 0, 'L');
    // translators: %d is the current page number, while {nb} is a special placeholder for the total page count (often used in FPDF/TFPDF).
    $pageno_template = __('Page %d of {nb}', 'librax-invoice');

    $pageno_text = str_replace(
        '%d',
        $pdf->PageNo(),
        $pageno_template
    );

    $pdf->Cell(0, 10, $pageno_text, 0, 0, 'R');

}

