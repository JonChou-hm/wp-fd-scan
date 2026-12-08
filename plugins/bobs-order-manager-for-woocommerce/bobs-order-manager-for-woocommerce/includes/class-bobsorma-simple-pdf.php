<?php
/** Dependency-free A4 PDF renderer for Bobs Order Manager document templates. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class BOBSORMA_Simple_PDF {
    const W = 595.28;
    const H = 841.89;
    private $pages = array();
    private $stream = '';
    private $y = 0;
    private $images = array();
    private $doc_title = '';
    private $table_style = '';
    private $columns = array();
    private $table_header = false;
    private $page_in_document = 0;
    private $accent = '0 0 0';
    private $logo_scale = 'standard';
    private $product_image_pt = 43;

    private static function clean( $value ) {
        if ( ! is_scalar( $value ) ) { return ''; }
        $text = wp_strip_all_tags( (string) $value );
        $text = preg_replace( '/[\r\n\t]+/u', ' ', $text );
        return trim( preg_replace( '/\s+/u', ' ', $text ) );
    }
    private static function latin( $value ) {
        $value = self::clean( $value );
        if ( function_exists( 'iconv' ) ) {
            $encoded = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value );
            if ( false !== $encoded ) { $value = $encoded; }
        } else { $value = preg_replace( '/[^\x20-\x7E]/', '?', $value ); }
        return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $value );
    }
    private function new_page( $continuation = false ) {
        if ( '' !== $this->stream ) { $this->pages[] = $this->stream; }
        $this->stream = "";
        $this->y = 790;
        $this->page_in_document++;
        $this->stream .= "0.87 0.87 0.87 RG 43 40 m 552 40 l S\n";
        if ( $continuation ) {
            $this->draw_text( $this->doc_title . ' (continued)', 43, 786, 11, true );
            $this->y = 759;
            if ( $this->table_style ) { $this->table_header(); }
        }
    }
    private function draw_text( $value, $x, $y, $size = 9, $bold = false ) {
        if ( '' === self::clean( $value ) ) { return; }
        $this->stream .= sprintf( '0 0 0 rg BT %s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? '/F2' : '/F1', $size, $x, $y, self::latin( $value ) ) . "\n";
    }
    private static function width_estimate( $text, $size, $bold = false ) {
        $raw = html_entity_decode( self::clean( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( function_exists( 'iconv' ) ) { $x = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $raw ); if ( false !== $x ) { $raw = $x; } }
        return strlen( $raw ) * $size * ( $bold ? 0.55 : 0.49 );
    }
    private function wrapped( $value, $width, $size = 9, $bold = false, $max_lines = 0 ) {
        $words = preg_split( '/\s+/u', self::clean( $value ), -1, PREG_SPLIT_NO_EMPTY );
        $lines = array(); $line = '';
        foreach ( $words as $word ) {
            $attempt = '' === $line ? $word : $line . ' ' . $word;
            if ( self::width_estimate( $attempt, $size, $bold ) <= $width ) { $line = $attempt; continue; }
            if ( '' !== $line ) { $lines[] = $line; $line = ''; }
            while ( self::width_estimate( $word, $size, $bold ) > $width && strlen( $word ) > 1 ) {
                $chars = max( 1, (int) floor( $width / max( 1, $size * 0.56 ) ) );
                $lines[] = substr( $word, 0, $chars ); $word = substr( $word, $chars );
            }
            $line = $word;
        }
        if ( '' !== $line ) { $lines[] = $line; }
        if ( ! $lines ) { return array(); }
        if ( $max_lines > 0 && count( $lines ) > $max_lines ) {
            $lines = array_slice( $lines, 0, $max_lines );
            $lines[ $max_lines - 1 ] = rtrim( $lines[ $max_lines - 1 ], ' .,' ) . '...';
        }
        return $lines;
    }
    private function line_rule( $x1, $y, $x2, $colour = '0.87 0.87 0.87', $thickness = 0.6 ) {
        $this->stream .= sprintf( '%s RG %.2F w %.2F %.2F m %.2F %.2F l S', $colour, $thickness, $x1, $y, $x2, $y ) . "\n";
    }
    private function rect( $x, $y, $w, $h, $black = false ) {
        $this->stream .= sprintf( '%s rg %.2F %.2F %.2F %.2F re f', $black ? $this->accent : '1 1 1', $x, $y, $w, $h ) . "\n";
    }
    private function title_text( $value, $x, $y, $size ) {
        $this->stream .= sprintf( '%s rg BT /F2 %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $this->accent, $size, $x, $y, self::latin( $value ) ) . "\n";
    }
    private function image( $base64, $x, $top, $width_limit, $height_limit ) {
        if ( ! is_string( $base64 ) || '' === $base64 || strlen( $base64 ) > 350000 ) { return 0; }
        $binary = base64_decode( $base64, true );
        if ( ! $binary || strlen( $binary ) > 250000 || substr( $binary, 0, 3 ) !== "\xFF\xD8\xFF" ) { return 0; }
        $info = @getimagesizefromstring( $binary );
        if ( ! $info || ( $info['mime'] ?? '' ) !== 'image/jpeg' || ( $info['channels'] ?? 3 ) !== 3 ) { return 0; }
        $w = max( 1, (int) $info[0] ); $h = max( 1, (int) $info[1] );
        $hash = md5( $binary );
        if ( ! isset( $this->images[ $hash ] ) ) {
            $this->images[ $hash ] = array( 'data' => $binary, 'width' => $w, 'height' => $h, 'name' => 'Im' . ( count( $this->images ) + 1 ) );
        }
        $factor = min( $width_limit / $w, $height_limit / $h );
        $dw = round( $w * $factor, 2 ); $dh = round( $h * $factor, 2 );
        $this->stream .= sprintf( 'q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q', $dw, $dh, $x, $top - $dh, $this->images[ $hash ]['name'] ) . "\n";
        return $dh;
    }
    private function table_header() {
        $this->rect( 43, $this->y - 23, 509, 23, true );
        $this->stream .= "1 1 1 rg\n";
        $this->draw_text_white( 'Product', $this->columns['product'], $this->y - 15, 9, true );
        $this->draw_text_white( 'Quantity', $this->columns['qty'], $this->y - 15, 9, true );
        if ( 'money' === $this->table_style ) { $this->draw_text_white( 'Price', $this->columns['price'], $this->y - 15, 9, true ); }
        $this->y -= 23;
    }
    private function draw_text_white( $text, $x, $y, $size, $bold ) {
        $this->stream .= sprintf( '1 1 1 rg BT %s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET', $bold ? '/F2' : '/F1', $size, $x, $y, self::latin( $text ) ) . "\n";
    }
    private function header( $doc ) {
        $kind = $doc['type'] ?? 'invoice';
        $this->doc_title = 'credit' === $kind ? 'CREDIT NOTE' : ( 'packing' === $kind ? 'PACKING SLIP' : ( 'picking' === $kind ? 'PICKING LIST' : ( ! empty( $doc['original'] ) ? 'REVISED INVOICE' : 'INVOICE' ) ) );
        $this->new_page();
        $business = trim( (string) ( $doc['business'] ?? '' ) );
        $business_lines = array_merge( $business ? array( $business ) : array(), array_values( array_filter( (array) ( $doc['company_details'] ?? array() ), 'strlen' ) ) );
        $company_y = 788;
        foreach ( $business_lines as $i => $line ) {
            foreach ( $this->wrapped( $line, 214, 8, 0 === $i ) as $fragment ) {
                $this->draw_text( $fragment, 339, $company_y, 8, 0 === $i );
                $company_y -= 10.6;
            }
        }
        $logo_bounds = array( 'compact' => array( 168, 50 ), 'standard' => array( 263, 76 ), 'large' => array( 274, 91 ) );
        $bounds = $logo_bounds[ $this->logo_scale ] ?? $logo_bounds['standard'];
        $logo_height = $this->image( $doc['logo_jpeg'] ?? '', 43, 792, $bounds[0], $bounds[1] );
        $top_bottom = min( $company_y - 12, 790 - max( 50, $logo_height ) - 17 );
        $this->y = min( 686, $top_bottom - 9 );
        $this->title_text( $this->doc_title, 43, $this->y, 18 );
        $this->y -= 27;
        $customer = (array) ( $doc['customer'] ?? array() );
        $shipping = (array) ( $doc['shipping'] ?? array() );
        $is_goods_doc = in_array( $kind, array( 'packing', 'picking' ), true );
        $right_lines = array(
            array( $is_goods_doc ? 'Order Number:' : ( 'credit' === $kind ? 'Credit Note Number:' : 'Invoice Number:' ), $is_goods_doc ? ( $doc['order'] ?? '' ) : ( $doc['reference'] ?? '' ) ),
        );
        if ( ! $is_goods_doc ) { $right_lines[] = array( 'Invoice Date:', $doc['date'] ?? '' ); }
        if ( ! $is_goods_doc ) { $right_lines[] = array( 'Order Number:', $doc['order'] ?? '' ); }
        $right_lines[] = array( 'Order Date:', $doc['order_date'] ?? '' );
        if ( 'invoice' === $kind && ! empty( $doc['payment_date'] ) ) { $right_lines[] = array( 'Payment Date:', $doc['payment_date'] ); }
        if ( 'credit' === $kind && ! empty( $doc['invoice_ref'] ) ) { $right_lines[] = array( 'Original Invoice:', $doc['invoice_ref'] ); }
        if ( ! empty( $doc['original'] ) ) { $right_lines[] = array( 'Revises:', $doc['original'] ); }

        if ( $is_goods_doc ) {
            // Keep packing slips and picking lists in their established one-address layout.
            $address = $shipping ? $shipping : $customer;
            $customer_y = $this->y;
            $this->draw_text( 'Ship To', 43, $customer_y, 8.5, true );
            $customer_y -= 13;
            foreach ( $address as $line ) {
                foreach ( $this->wrapped( $line, 265, 8.5 ) as $part ) {
                    $this->draw_text( $part, 43, $customer_y, 8.5 );
                    $customer_y -= 11;
                }
            }
            $customer_y -= 9;
            $right_y = $this->y;
            foreach ( $right_lines as $line ) {
                $this->draw_text( $line[0], 338, $right_y, 8 );
                $value_lines = $this->wrapped( $line[1], 113, 8 );
                foreach ( $value_lines as $n => $fragment ) {
                    $this->draw_text( $fragment, 432, $right_y - $n * 10, 8 );
                }
                $right_y -= max( 11, count( $value_lines ) * 10 );
            }
            $this->y = min( $customer_y, $right_y ) - 20;
            return;
        }

        // Financial PDFs: references above aligned billing and delivery address columns.
        // Layout only: document snapshots, numbering, totals and order data are unchanged.
        $detail_x = array( 43, 307 );
        $detail_y = array( $this->y, $this->y );
        foreach ( $right_lines as $index => $line ) {
            $col = $index % 2;
            $x = $detail_x[ $col ];
            $y = $detail_y[ $col ];
            $this->draw_text( $line[0], $x, $y, 8 );
            $value_lines = $this->wrapped( $line[1], 139, 8 );
            foreach ( $value_lines as $n => $fragment ) {
                $this->draw_text( $fragment, $x + 100, $y - $n * 10, 8 );
            }
            $detail_y[ $col ] -= max( 14, count( $value_lines ) * 10 + 4 );
        }

        $address_top = min( $detail_y ) - 18;
        $has_shipping = false;
        foreach ( $shipping as $line ) {
            if ( '' !== self::clean( $line ) ) { $has_shipping = true; break; }
        }
        $address_columns = array( array( 'Billed To', $customer, 43, $has_shipping ? 233 : 509 ) );
        if ( $has_shipping ) {
            $address_columns[] = array( 'Deliver To', $shipping, 307, 245 );
        }
        $bottoms = array();
        foreach ( $address_columns as $column ) {
            $x = $column[2];
            $width = $column[3];
            $line_y = $address_top;
            $this->draw_text( $column[0], $x, $line_y, 9, true );
            $line_y -= 15;
            foreach ( $column[1] as $line ) {
                foreach ( $this->wrapped( $line, $width, 8.5 ) as $fragment ) {
                    $this->draw_text( $fragment, $x, $line_y, 8.5 );
                    $line_y -= 11;
                }
            }
            $bottoms[] = $line_y;
        }
        // The product table starts after the taller of the two address sections.
        $this->y = min( $bottoms ) - 21;
    }
    private function item( $item, $kind, $images_enabled ) {
        $has_image = $images_enabled && ! empty( $item['image_jpeg'] );
        $image_pt = $this->product_image_pt;
        $prod_x = $has_image ? 49 + $image_pt + 9 : 49;
        $title_width = $this->columns['qty'] - $prod_x - 11;
        $name_lines = $this->wrapped( $item['name'] ?? 'Product', $title_width, 8.5, false, 5 );
        $details = array();
        if ( in_array( $kind, array( 'packing', 'picking' ), true ) && ! empty( $item['estimate'] ) ) { $details[] = $item['estimate']; }
        if ( ! empty( $item['sku'] ) ) { $details[] = 'SKU: ' . $item['sku']; }
        foreach ( (array) ( $item['meta'] ?? array() ) as $detail ) { $details[] = $detail; }
        if ( ! empty( $item['weight'] ) ) { $details[] = 'Weight: ' . $item['weight']; }
        $detail_lines = array();
        foreach ( array_slice( $details, 0, 7 ) as $detail ) {
            $detail_lines = array_merge( $detail_lines, $this->wrapped( $detail, $title_width, 7, false, 2 ) );
        }
        $detail_lines = array_slice( $detail_lines, 0, 11 );
        $row_height = max( $has_image ? $image_pt + 9 : 0, 12 + 11 * count( $name_lines ) + 9 * count( $detail_lines ) + 6 );
        if ( $this->y - $row_height < 88 ) { $this->new_page( true ); }
        $top = $this->y;
        if ( $has_image ) { $this->image( $item['image_jpeg'], 49, $top - 7, $image_pt, $image_pt ); }
        $line_y = $top - 13;
        foreach ( $name_lines as $line ) { $this->draw_text( $line, $prod_x, $line_y, 8.5 ); $line_y -= 11; }
        $line_y -= 2;
        foreach ( $detail_lines as $line ) { $this->draw_text( $line, $prod_x, $line_y, 7 ); $line_y -= 9; }
        $this->draw_text( $item['qty'] ?? '', $this->columns['qty'], $top - 13, 8.5 );
        if ( 'money' === $this->table_style ) { $this->draw_text( $item['total'] ?? '', $this->columns['price'], $top - 13, 8.5 ); }
        $this->y -= $row_height;
        $this->line_rule( 43, $this->y, 552 );
    }
    private function totals( $rows ) {
        $this->y -= 12;
        foreach ( (array) $rows as $index => $row ) {
            $label = self::clean( $row['label'] ?? '' );
            $value = self::clean( $row['value'] ?? '' );
            $height = max( 18, 12 * count( $this->wrapped( $label, 144, 8 ) ) );
            if ( $this->y - $height < 75 ) { $this->table_style = ''; $this->new_page( true ); }
            if ( $index === count( $rows ) - 1 ) { $this->line_rule( 338, $this->y + 4, 552, '0 0 0', 1.3 ); }
            $lines = $this->wrapped( $label, 145, 8, $index === count( $rows ) - 1 );
            foreach ( $lines as $n => $fragment ) { $this->draw_text( $fragment, 338, $this->y - 10 - ( $n * 10 ), 8, $index === count( $rows ) - 1 ); }
            $this->draw_text( $value, 486, $this->y - 10, 8.5, $index === count( $rows ) - 1 );
            $this->y -= $height;
        }
        $this->line_rule( 338, $this->y, 552, '0 0 0', 1.3 );
    }
    private function render_one( $doc ) {
        // Optional renderer styling; never modifies the saved invoice or credit-note snapshot.
        $style = isset( $doc['style'] ) && is_array( $doc['style'] ) ? $doc['style'] : array();
        $hex = isset( $style['accent'] ) && is_string( $style['accent'] ) ? $style['accent'] : '';
        if ( preg_match( '/^#[0-9a-fA-F]{6}$/D', $hex ) ) {
            $this->accent = sprintf( '%.3F %.3F %.3F', hexdec( substr( $hex, 1, 2 ) ) / 255, hexdec( substr( $hex, 3, 2 ) ) / 255, hexdec( substr( $hex, 5, 2 ) ) / 255 );
        } else { $this->accent = '0 0 0'; }
        $this->logo_scale = in_array( $style['logo_scale'] ?? '', array( 'compact', 'standard', 'large' ), true ) ? $style['logo_scale'] : 'standard';
        $image_size = isset( $style['image_size'] ) ? (int) $style['image_size'] : 43;
        $this->product_image_pt = in_array( $image_size, array( 30, 43, 60 ), true ) ? $image_size : 43;
        $this->table_style = '';
        $this->header( $doc );
        $kind = $doc['type'] ?? 'invoice';
        $is_goods = in_array( $kind, array( 'packing', 'picking' ), true );
        $this->table_style = $is_goods ? 'goods' : 'money';
        $this->columns = $is_goods ? array( 'product' => 49, 'qty' => 469 ) : array( 'product' => 49, 'qty' => 348, 'price' => 461 );
        $this->table_header();
        $images_enabled = $is_goods && ! empty( $doc['show_images'] );
        $rows = (array) ( $doc['items'] ?? array() );
        if ( ! $rows ) { $this->draw_text( 'No products listed.', 49, $this->y - 16, 9 ); $this->y -= 35; }
        foreach ( $rows as $row ) { $this->item( (array) $row, $kind, $images_enabled ); }
        if ( ! $is_goods ) { $this->totals( $doc['totals'] ?? array() ); }
        if ( ! empty( $doc['note'] ) ) {
            $this->y -= 16;
            $lines = $this->wrapped( $doc['note'], 505, 8 );
            foreach ( $lines as $line ) {
                if ( $this->y < 80 ) { $this->table_style = ''; $this->new_page( true ); }
                $this->draw_text( $line, 43, $this->y, 8 ); $this->y -= 12;
            }
        }
        $this->table_style = '';
    }
    public static function render( $doc, $file ) { return self::render_many( array( $doc ), $file ); }
    public static function render_many( $docs, $file ) {
        if ( ! is_array( $docs ) || ! $docs || count( $docs ) > 40 ) { return false; }
        $pdf = new self();
        foreach ( $docs as $doc ) {
            if ( ! is_array( $doc ) ) { return false; }
            // Allows Pro to decorate a document only as it is rendered.
            $decorated = apply_filters( 'bobsorma_pdf_render_document', $doc );
            $pdf->render_one( is_array( $decorated ) ? $decorated : $doc );
        }
        return $pdf->write( $file );
    }
    private function write( $filepath ) {
        if ( '' !== $this->stream ) { $this->pages[] = $this->stream; }
        if ( ! $this->pages ) { return false; }
        $objs = array(); $kids = array();
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $image_refs = array(); $count = count( $this->pages );
        $next = 5 + $count * 2;
        foreach ( $this->images as $item ) {
            $image_refs[] = '/' . $item['name'] . ' ' . $next . ' 0 R';
            $raw = $item['data'];
            $objs[ $next ] = '<< /Type /XObject /Subtype /Image /Width ' . $item['width'] . ' /Height ' . $item['height'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $raw ) . ">>\nstream\n" . $raw . "\nendstream";
            $next++;
        }
        $resource = '/Font << /F1 3 0 R /F2 4 0 R >>';
        if ( $image_refs ) { $resource .= ' /XObject << ' . implode( ' ', $image_refs ) . ' >>'; }
        foreach ( $this->pages as $i => $content ) {
            $pid = 5 + 2 * $i; $sid = $pid + 1;
            $kids[] = $pid . ' 0 R';
            $objs[ $pid ] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << ' . $resource . ' >> /Contents ' . $sid . ' 0 R >>';
            $objs[ $sid ] = '<< /Length ' . strlen( $content ) . ">>\nstream\n" . $content . "endstream";
        }
        $objs[2] = '<< /Type /Pages /Count ' . $count . ' /Kids [' . implode( ' ', $kids ) . '] >>';
        ksort( $objs, SORT_NUMERIC );
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $positions = array(); $max = max( array_keys( $objs ) );
        foreach ( $objs as $id => $object ) { $positions[ $id ] = strlen( $pdf ); $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n"; }
        $xref = strlen( $pdf );
        $pdf .= "xref\n0 " . ( $max + 1 ) . "\n0000000000 65535 f \n";
        for ( $i = 1; $i <= $max; $i++ ) { $pdf .= isset( $positions[ $i ] ) ? sprintf( "%010d 00000 n \n", $positions[ $i ] ) : "0000000000 65535 f \n"; }
        $pdf .= "trailer\n<< /Size " . ( $max + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        // These short-lived PDFs are written to local, private temporary files.
        // The direct WordPress filesystem transport handles binary output without
        // prompting for credentials during downloads or WooCommerce email sending.
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $filesystem = new WP_Filesystem_Direct( false );
        return $filesystem->put_contents( $filepath, $pdf, 0600 );
    }
}
