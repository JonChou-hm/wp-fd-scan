<?php
/*
Template Type: packing_slip
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== Body ==========
add_action( 'librax_packing_slip_pdf_body', 'librax_packing_slip_pdf_body', 10, 2 );
function librax_packing_slip_pdf_body($pdf, $d) {

    // Title
    $pdf->SetFont($d['font_bold'],'',16);
    $pdf->SetTextColor(250, 250, 250);
    $pdf->SetFillColor( $d['primary_r'], $d['primary_g'], $d['primary_b'] );
    $pdf->Cell(0, 12, strtoupper($d['document_title']), 0, 1, 'C', true);

    $pdf->Ln(5);
    $pdf->SetTextColor(26, 26, 26);

    $pdf->SetFont($d['font_bold'],'',12);    
    if ($d['has_qty_change']){
        $pdf->Cell( 0,5, __('!!!This order contains refunded items. Quantities have been adjusted.', 'librax-invoice') , 0, 1, 'L' );
    }
    
    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->Cell( 0,5, __('Printed', 'librax-invoice') . ': ' . $d['print_time'], 0, 1, 'R' );

    // Shipping to
    $pdf->SetFont($d['font_bold'],'',10);
    $pdf->Cell(0,5, __('Shipping to', 'librax-invoice'), 0, 1, 'L');

    // Shipping + Invoice Info (3 columns)
    $pageWidth = $pdf->GetPageWidth();
    $leftMargin = 10;
    $rightMargin = 10;
    $usableWidth = $pageWidth - $leftMargin - $rightMargin;

    // Column widths
    $firstColumn_1 = $usableWidth * 0.4; 
    $secondColumn_1 = $usableWidth * 0.3;
    $thirdColumn_1 = $usableWidth * 0.3; 

    $startY = $pdf->GetY() + 1;
    $pdf->SetFont($d['font_normal'],'',9);

    // ----------------------
    // Column 1: Shipping Address
    // ----------------------
    $pdf->SetXY($leftMargin, $startY);
    $firstColumn_1_text = str_replace("<br/>", "\n", $d['shipping_address']);
    $pdf->MultiCell($firstColumn_1, 5, $firstColumn_1_text, 0, 'L');
    $firstColumn_1_endY = $pdf->GetY();
    // ----------------------
    // Column 2: Tax ID / Phone / Status
    // ----------------------
    $pdf->SetXY($leftMargin + $firstColumn_1, $startY);
    $secondColumn_1_text = "";
    $secondColumn_1_text .= __('Contact', 'librax-invoice'). ': ' .$d['shipping_name'] . "\n" . __('Phone', 'librax-invoice'). ': ' .$d['shipping_phone'];
    if ($d['order_status_display']) {  
        $secondColumn_1_text .= "\n" . __('Status', 'librax-invoice') . ': ' . $d['order_status_display'];
    }  
    $pdf->MultiCell($secondColumn_1, 5, $secondColumn_1_text, 0, 'L');
    $secondColumn_1_endY = $pdf->GetY();    
    // ----------------------
    // Column 3: 
    // ----------------------
    $pdf->SetXY($leftMargin + $firstColumn_1 + $secondColumn_1, $startY);
    $thirdColumn_1_text = "";
    $thirdColumn_1_text .=
        $d['number_label'] . ": " . $d['document_number'] . "\n" .
        $d['date_label'] . ": " . $d['date'];
    if ($d['order_status_display']) {  
        $thirdColumn_1_text .= "\n" . __('Status', 'librax-invoice') . ': ' . $d['order_status_display'];
    }  
    $pdf->MultiCell($thirdColumn_1, 5, $thirdColumn_1_text, 0, 'L');
    $thirdColumn_1_endY = $pdf->GetY();

    // Move cursor to the bottom of the tallest column
    $maxY = max($firstColumn_1_endY, $secondColumn_1_endY, $thirdColumn_1_endY);
    $pdf->SetY($maxY + 6);

    // Items Table
    $pageWidth   = $pdf->GetPageWidth();
    $leftMargin  = 10;
    $rightMargin = 10;

    $maxTableWidth = $pageWidth - $leftMargin - $rightMargin;

    $firstColumn_2  = $maxTableWidth * 0.88;
    $secondColumn_2 = $maxTableWidth * 0.12;

    // Header
    $pdf->SetFont($d['font_bold'],'',9);
    $pdf->SetTextColor(125, 125, 125);
    $factor = 0.9; 
    $light_r = $d['primary_r'] + (255 - $d['primary_r']) * $factor;
    $light_g = $d['primary_g'] + (255 - $d['primary_g']) * $factor;
    $light_b = $d['primary_b'] + (255 - $d['primary_b']) * $factor;
    $pdf->SetFillColor($light_r, $light_g, $light_b);

    $pdf->Cell($firstColumn_2, 8, strtoupper(__('Item', 'librax-invoice')), 'L_ROUND:0.6', 0, 'L', true, '', 4);
    $pdf->Cell($secondColumn_2, 8, strtoupper(__('Qty', 'librax-invoice')), 'R_ROUND:0.6', 1, 'C', true);

    // Body
    $pdf->SetFont($d['font_normal'],'',9);
    $pdf->SetTextColor(26, 26, 26);
    $pdf->SetDrawColor(217, 217, 217);
    $pdf->SetLineWidth(0.2);

    foreach ($d['items'] as $index => $item) {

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

        $lineHeight = (strpos($itemText, "\n") === false && $pdf->GetStringWidth($itemText) < $firstColumn_2) ? 8 : 6;

        $pdf->MultiCell($firstColumn_2, $lineHeight, $itemText, 'B', 'L', '', 2);        

        $endY = $pdf->GetY(); 
        $totalRowHeight = $endY - $y;

        $pdf->SetXY($x + $firstColumn_2, $y);

        $pdf->Cell($secondColumn_2, $totalRowHeight, $item['qty'], 'B', 1, 'C');
        
        $pdf->SetY($endY);
    }

    $pdf->Ln(10);

    // Summary
    $firstColumn_3  = $maxTableWidth * 0.6;
    $secondColumn_3 = $maxTableWidth * 0.2;
    $thirdColumn_3  = $maxTableWidth * 0.2;
    $height_3 = 8;

    if ( floatval($d['total_qty']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, __('Total Qty', 'librax-invoice'), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['total_qty'], 'B', 1, 'R');
    }

    $pdf->SetFont($d['font_bold'],'',9);
    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, __('Shipping Method', 'librax-invoice'), '', 0, 'L');
    $pdf->MultiCell($thirdColumn_3, $height_3, $d['shipping_method'], 'B', 'R');

    $pdf->Ln(2);

    if ($d['customer_note']) {
        $pdf->Cell('', 8, __('Customer Order Note', 'librax-invoice'), '', 1, 'L');
        $pdf->SetFont($d['font_normal'],'',9);
        $pdf->MultiCell(0, 5, $d['customer_note'], 'ROUND:1', 'L', true, 4);
    }
}
