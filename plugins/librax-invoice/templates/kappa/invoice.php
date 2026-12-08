<?php
/*
Template Type: invoice
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ========== Body ==========
add_action( 'librax_invoice_pdf_body', 'librax_invoice_pdf_body', 10, 2 );
function librax_invoice_pdf_body($pdf, $d) {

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
    $height_3 = 8;
    $pdf->SetFont($d['font_normal'],'',9);

    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Subtotal', 'librax-invoice')), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['subtotal'], 'B', 1, 'R');

    if ( floatval($d['discount_total_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Discount', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['discount_total'], 'B', 1, 'R');
    }

    if ( floatval($d['shipping_total_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Shipping', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_total'], 'B', 1, 'R');
    }

    if ( floatval($d['shipping_tax_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Shipping Tax', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['shipping_tax'], 'B', 1, 'R');
    }
    if ( floatval($d['cart_tax_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Tax', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['cart_tax'], 'B', 1, 'R');
    }
    if ( !empty($d['fees']) ) {
        foreach ( $d['fees'] as $fee ) {
            $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
            $pdf->Cell($secondColumn_3, $height_3, strtoupper($fee['name']) . ':', 'B', 0, 'L');
            $pdf->Cell($thirdColumn_3, $height_3, $fee['total'], 'B', 1, 'R');
        }
    }
    if ( floatval($d['tax_total_raw']) > 0 ) {
        $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
        $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Total Tax', 'librax-invoice')), 'B', 0, 'L');
        $pdf->Cell($thirdColumn_3, $height_3, $d['tax_total'], 'B', 1, 'R');
    }
    if ( !empty($d['tax_items']) ) {
        foreach ( $d['tax_items'] as $tax ) {
            $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
            $pdf->Cell($secondColumn_3, $height_3, strtoupper($tax['label']), 'B', 0, 'L');
            $pdf->Cell($thirdColumn_3, $height_3, $tax['amount'], 'B', 1, 'R');
        }
    }

    $pdf->Cell($firstColumn_3, $height_3, '', 0, 0, 'C');
    $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Payment Method', 'librax-invoice')), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['payment_method'], 'B', 1, 'R');

    $pdf->SetFont($d['font_bold'],'',9);

    $pdf->Cell($firstColumn_3, $height_3,  strtoupper($d['credit_note']), 0, 0, 'L');
    $pdf->Cell($secondColumn_3, $height_3, strtoupper(__('Total', 'librax-invoice')), 'B', 0, 'L');
    $pdf->Cell($thirdColumn_3, $height_3, $d['order_total'], 'B', 1, 'R');

    if ( ! empty( $d['order_pay_url'] ) ) {
        $qrcode_y    = $pdf->GetY();
        $qrcode_size = 20.0;
        \Librax_Invoice_PDF::draw_vector_qr( $pdf, $d['qr_code_matrix'], 10, $qrcode_y, $qrcode_size );
        $pdf->Link( 10, $qrcode_y, $qrcode_size, $qrcode_size, $d['order_pay_url'] );
        $pdf->SetY( $qrcode_y + $qrcode_size + 2 );
        $pdf->SetFont( $d['font_normal'], '', 9 );
        $pdf->MultiCell( 0, 5, __( 'Scan or Click to Pay', 'librax-invoice' ), 0, 'L' );
    }

    if ( !empty($d['bank_details']) ) {
        $pdf->SetFont($d['font_bold'],'',10);
        $pdf->Cell('', 8, strtoupper(__('Bank Details', 'librax-invoice')), '', 1, 'L');
        $pdf->SetFont($d['font_normal'],'',9);
        $pdf->SetFillColor($light_r, $light_g, $light_b);
        $pdf->MultiCell(0, 5, $d['bank_details'], 'ROUND:1', 'L', true, 4);
    }

    if ( !empty($d['note']) ) {
        $pdf->Ln(2);
        $pdf->SetFont($d['font_bold'],'',10);
        $pdf->Cell('', 8, strtoupper(__('Note', 'librax-invoice')), '', 1, 'L');
        $pdf->SetFont($d['font_normal'],'',9);
        $pdf->SetFillColor($light_r, $light_g, $light_b);
        $pdf->MultiCell(0, 5, $d['note'], 'ROUND:1', 'L', true, 4);
    }
}
