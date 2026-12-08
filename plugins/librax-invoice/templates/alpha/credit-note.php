<?php
/*
Template Type: credit_note
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== Body ==========
add_action( 'librax_credit_note_pdf_body', 'librax_credit_note_pdf_body', 10, 2 );
function librax_credit_note_pdf_body($pdf, $d) {

    // (2 columns)
    $pageWidth = $pdf->GetPageWidth();
    $leftMargin = 10;
    $rightMargin = 10;
    $usableWidth = $pageWidth - $leftMargin - $rightMargin;

    // Column widths
    $firstColumn_0 = $usableWidth * 0.4; 
    $secondColumn_0 = $usableWidth * 0.6; 

    $startY = $pdf->GetY();
    $pdf->SetFont($d['font_bold'],'',10);

    $pdf->SetXY($leftMargin, $startY);
    $pdf->Cell($firstColumn_0,5, $d['company_name'], 0, 1, 'L');
    $firstColumn_0_endY = $pdf->GetY();

    $pdf->SetXY($leftMargin + $firstColumn_0, $startY);
    $pdf->Cell($firstColumn_0,5, __('Bill to', 'librax-invoice'), 0, 1, 'L');    
    $secondColumn_0_endY = $pdf->GetY();

    $maxY = max($firstColumn_0_endY, $secondColumn_0_endY,);
    $pdf->SetY($maxY);

    // Billing + Invoice Info (3 columns)
    $pageWidth = $pdf->GetPageWidth();
    $leftMargin = 10;
    $rightMargin = 10;
    $usableWidth = $pageWidth - $leftMargin - $rightMargin;

    // Column widths
    $firstColumn_1 = $usableWidth * 0.4; 
    $secondColumn_1 = $usableWidth * 0.35;
    $thirdColumn_1 = $usableWidth * 0.25; 
    $startY = $pdf->GetY() + 1;
    $pdf->SetFont($d['font_normal'],'',9);

    // ----------------------
    // Column 1: Company Details
    // ----------------------
    $pdf->SetXY($leftMargin, $startY);
    $pdf->MultiCell($firstColumn_1, 5, $d['company_details'], 0, 'L');
    $firstColumn_1_endY = $pdf->GetY();
    // ----------------------
    // Column 2: Billing Address
    // ----------------------
    $pdf->SetXY($leftMargin + $firstColumn_1, $startY);
    $secondColumn_1_text = str_replace("<br/>", "\n", $d['billing_address']);
    $pdf->MultiCell($secondColumn_1, 5, $secondColumn_1_text, 0, 'L');
    $secondColumn_1_endY = $pdf->GetY();    
    // ----------------------
    // Column 3: Tax ID / Phone / Email
    // ----------------------
    $pdf->SetXY($leftMargin + $firstColumn_1 + $secondColumn_1, $startY);
    $thirdColumn_1_text = "";
    if ($d['tax_id']) {
        $thirdColumn_1_text .= $d['tax_id_label'] . ": " . $d['tax_id'] . "\n";
    }
    $thirdColumn_1_text .= __('Phone', 'librax-invoice'). ': ' .$d['billing_phone'] . "\n" . $d['billing_email'];
    $pdf->MultiCell($thirdColumn_1, 5, $thirdColumn_1_text, 0, 'L');
    $thirdColumn_1_endY = $pdf->GetY();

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
    $pdf->SetDrawColor(26, 26, 26);
    $pdf->SetLineWidth(0.3);

    $pdf->Cell($firstColumn_2, 8, __('Item', 'librax-invoice'), 'B', 0, 'L');
    $pdf->Cell($secondColumn_2, 8, __('Qty', 'librax-invoice'), 'B', 0, 'C');
    $pdf->Cell($thirdColumn_2, 8, __('Price', 'librax-invoice'), 'B', 0, 'C');
    $pdf->Cell($fourthColumn_2, 8, __('Amount', 'librax-invoice'), 'B', 1, 'C');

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

        if (!empty($d['items_meta'][$index])) {
            foreach ($d['items_meta'][$index] as $group) {
                foreach ($group as $line) {
                    $itemText .= "\n" . $line;
                }
            }
        }
        
        if (!empty($item['sku'])) {
            $itemText .= "\nSKU: " . $item['sku'];
        }

        $pdf->MultiCell($firstColumn_2, 6, $itemText, 'B', 'L');

        $endY = $pdf->GetY();
        $rowHeight = $endY - $y;
        $pdf->SetXY($x + $firstColumn_2, $y);

        $pdf->Cell($secondColumn_2, $rowHeight, $item['qty'], 'B', 0, 'C');
        $pdf->Cell($thirdColumn_2, $rowHeight, $item['price'], 'B', 0, 'C');
        $pdf->Cell($fourthColumn_2, $rowHeight, $item['amount'], 'B', 1, 'C');
    }

    $pdf->Ln(10);

    // Summary
    $firstColumn_3  = $maxTableWidth * 0.6;
    $secondColumn_3 = $maxTableWidth * 0.2;
    $thirdColumn_3  = $maxTableWidth * 0.2;
    $height_3 = 7;
    $pdf->SetFont($d['font_normal'],'',9);

    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, __('Subtotal', 'librax-invoice'), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['subtotal'], 'B', 1, 'R');

    if ( floatval($d['shipping_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, __('Shipping', 'librax-invoice'), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_refund'], 'B', 1, 'R');
    }

    if ( floatval($d['shipping_tax_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, __('Shipping Tax', 'librax-invoice'), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_tax_refund'], 'B', 1, 'R');
    }

    if ( floatval($d['fee_refund_total_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, __('Fee Refund', 'librax-invoice'), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['fee_refund_total'], 'B', 1, 'R');
    }
    
    if ( floatval($d['tax_refund_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, __('Tax Refund', 'librax-invoice'), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['tax_refund'], 'B', 1, 'R');
    }

    $pdf->SetFont($d['font_bold'],'',9);
    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, __('Refund Total', 'librax-invoice'), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['refund_total'], 'B', 1, 'R');

    $pdf->SetFont($d['font_normal'],'',9);

}
