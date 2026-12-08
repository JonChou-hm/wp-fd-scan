<?php
/*
Template Type: credit_note
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== Body ==========
add_action( 'librax_credit_note_pdf_body', 'librax_credit_note_pdf_body', 10, 2 );
function librax_credit_note_pdf_body($pdf, $d) {

    // Title
    $pdf->SetFont($d['font_bold'],'',18);
    $pdf->Cell(0, 12, strtoupper($d['document_title']), 0, 1, 'C');
    $pdf->Ln(2);

    // Bill to
    $pdf->SetFont($d['font_bold'],'',10);
    $pdf->Cell(0,5, strtoupper(__('Bill to', 'librax-invoice')), 0, 1, 'L');

    // Billing + Invoice Info (3 columns)
    $pageWidth = $pdf->GetPageWidth();
    $leftMargin = 10;
    $rightMargin = 10;
    $usableWidth = $pageWidth - $leftMargin - $rightMargin;

    // Column widths
    $firstColumn_1 = $usableWidth * 0.5; 
    $secondColumn_1 = $usableWidth * 0.5;

    $startY = $pdf->GetY() + 1;
    $pdf->SetFont($d['font_normal'],'',9);

    // ----------------------
    // Column 1: Billing Address
    // ----------------------
    $pdf->SetXY($leftMargin, $startY);
    $firstColumn_1_text = str_replace("<br/>", "\n", $d['billing_address']);
    $pdf->MultiCell($firstColumn_1, 5, $firstColumn_1_text, 0, 'L');
    $firstColumn_1_endY = $pdf->GetY();
    // ----------------------
    // Column 2: Tax ID / Phone / Email
    // ----------------------
    $pdf->SetXY($leftMargin + $firstColumn_1, $startY);
    $secondColumn_1_text = "";
    if ($d['tax_id']) {
        $secondColumn_1_text .= $d['tax_id_label'] . ": " . $d['tax_id'] . "\n";
    }
    $secondColumn_1_text .= __('Phone', 'librax-invoice'). ': ' .$d['billing_phone'] . "\n" . $d['billing_email'];
    $pdf->MultiCell($secondColumn_1, 5, $secondColumn_1_text, 0, 'R');
    $secondColumn_1_endY = $pdf->GetY();

    // ----------------------
    // Move cursor to the bottom of the tallest column
    // ----------------------
    $maxY = max($firstColumn_1_endY, $secondColumn_1_endY, $thirdColumn_1_endY);
    $pdf->SetY($maxY + 6);

    // Items Table
    $pageWidth   = $pdf->GetPageWidth();
    $leftMargin  = 10;
    $rightMargin = 10;

    $maxTableWidth = $pageWidth - $leftMargin - $rightMargin;

    $firstColumn_2  = $maxTableWidth * 0.70;
    $secondColumn_2 = $maxTableWidth * 0.08;
    $thirdColumn_2  = $maxTableWidth * 0.10;
    $fourthColumn_2 = $maxTableWidth * 0.12;

    // Header
    $pdf->SetFont($d['font_bold'],'',9);
    $pdf->SetTextColor($d['primary_r'], $d['primary_g'], $d['primary_b']);
    $factor = 0.9; 
    $light_r = $d['primary_r'] + (255 - $d['primary_r']) * $factor;
    $light_g = $d['primary_g'] + (255 - $d['primary_g']) * $factor;
    $light_b = $d['primary_b'] + (255 - $d['primary_b']) * $factor;
    $pdf->SetFillColor($light_r, $light_g, $light_b);

    $pdf->Cell($firstColumn_2, 12, strtoupper(__('Item', 'librax-invoice')), 'L_ROUND:1', 0, 'L', true, '', 3);
    $pdf->Cell($secondColumn_2, 12, strtoupper(__('Qty', 'librax-invoice')), '', 0, 'C', true);
    $pdf->Cell($thirdColumn_2, 12, strtoupper(__('Price', 'librax-invoice')), '', 0, 'C', true);
    $pdf->Cell($fourthColumn_2, 12, strtoupper(__('Amount', 'librax-invoice')), 'R_ROUND:1', 1, 'C', true);

    // Body
    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->SetTextColor(26, 26, 26);
    $pdf->SetDrawColor(217, 217, 217);
    $pdf->SetLineWidth(0.2);

    foreach ($d['items'] as $item) {

        $x = $pdf->GetX();
        $y = $pdf->GetY();

        // ITEM CELL (MultiCell)
        $itemText = $item['name'];
            $hasSku = !empty($item['sku']);
            if ($hasSku) {
                $itemText .= "\nSKU: " . $item['sku'];
            }
        $lineCount = $hasSku ? 2 : 1;
        $cellHeight = ($lineCount > 1) ? 6 : 8; 
        $totalRowHeight = $lineCount * $cellHeight;

        $pdf->MultiCell($firstColumn_2, $cellHeight, $itemText, 'B', 'L');

        $pdf->SetXY($x + $firstColumn_2, $y);

        $pdf->Cell($secondColumn_2, $totalRowHeight, $item['qty'], 'B', 0, 'C');
        $pdf->Cell($thirdColumn_2, $totalRowHeight, $item['price'], 'B', 0, 'C');
        $pdf->Cell($fourthColumn_2, $totalRowHeight, $item['amount'], 'B', 1, 'C');

        $pdf->SetY($y + $totalRowHeight);
    }
    $pdf->Ln(10);

    // Summary
    $firstColumn_3  = $maxTableWidth * 0.6;
    $secondColumn_3 = $maxTableWidth * 0.2;
    $thirdColumn_3  = $maxTableWidth * 0.2;
    $height_3 = 8;
    $pdf->SetFont($d['font_normal'],'',9);

    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Subtotal', 'librax-invoice')), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['subtotal'], 'B', 1, 'R');

    if ( floatval($d['shipping_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Shipping', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_refund'], 'B', 1, 'R');
    }

    if ( floatval($d['shipping_tax_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Shipping Tax', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_tax_refund'], 'B', 1, 'R');
    }

    if ( floatval($d['fee_refund_total_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Fee Refund', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['fee_refund_total'], 'B', 1, 'R');
    }
    
    if ( floatval($d['tax_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Tax Refund', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['tax_refund'], 'B', 1, 'R');
    }

    $pdf->SetFont($d['font_bold'],'',9);
    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Refund Total', 'librax-invoice')), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['refund_total'], 'B', 1, 'R');

    $pdf->SetFont($d['font_normal'],'',9);
 
}
