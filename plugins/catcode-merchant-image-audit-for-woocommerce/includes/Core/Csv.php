<?php
/**
 * CSV export of the audit: one line per image a product or variation sends to Google.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Csv {

	/** @return array<int,string> */
	public static function header(): array {
		return array(
			__( 'Product ID', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Variation ID', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'SKU', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Product', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Verdict', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Image', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Attachment ID', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Image URL', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Width, px', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Height, px', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'File size, KB', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Format', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Image status', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Larger original', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Larger original size, px', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Larger original location', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Edit product', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/** @return array<string,string> */
	public static function verdict_labels(): array {
		return array(
			'ok'      => __( 'OK', 'catcode-merchant-image-audit-for-woocommerce' ),
			'fixable' => __( 'Main image too small, a large one is in the gallery', 'catcode-merchant-image-audit-for-woocommerce' ),
			'small'   => __( 'No image large enough', 'catcode-merchant-image-audit-for-woocommerce' ),
			'bad'     => __( 'Main image unusable', 'catcode-merchant-image-audit-for-woocommerce' ),
			'none'    => __( 'No image', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/** @return array<string,string> */
	public static function status_labels(): array {
		return array(
			'ok'     => __( 'OK', 'catcode-merchant-image-audit-for-woocommerce' ),
			'small'  => __( 'Too small', 'catcode-merchant-image-audit-for-woocommerce' ),
			'broken' => __( 'File missing or unreadable', 'catcode-merchant-image-audit-for-woocommerce' ),
			'format' => __( 'Format Google does not accept', 'catcode-merchant-image-audit-for-woocommerce' ),
			'huge'   => __( 'Over 64 megapixels or 16 MB', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/** @return array<string,string> */
	public static function role_labels(): array {
		return array(
			'main'      => __( 'Main image', 'catcode-merchant-image-audit-for-woocommerce' ),
			'gallery'   => __( 'Gallery', 'catcode-merchant-image-audit-for-woocommerce' ),
			'variation' => __( 'Variation image', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/** @return array<string,string> */
	public static function better_labels(): array {
		return array(
			'library' => __( 'In the media library', 'catcode-merchant-image-audit-for-woocommerce' ),
			'file'    => __( 'File next to it, not in the media library', 'catcode-merchant-image-audit-for-woocommerce' ),
			'edited'  => __( 'Original kept by the WordPress image editor', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
	}

	/**
	 * Stream the CSV to the browser (or to a file handle for WP-CLI).
	 *
	 * @param resource $out Output handle.
	 */
	public static function write( $out, bool $problems_only, string $delimiter = ',' ): int {
		$delimiter = ';' === $delimiter ? ';' : ',';
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM, so Excel reads UTF-8.
		fputcsv( $out, self::header(), $delimiter, '"', '\\' );

		$verdicts = self::verdict_labels();
		$statuses = self::status_labels();
		$roles    = self::role_labels();
		$betters  = self::better_labels();
		$lines    = 0;
		$after    = 0;

		do {
			$items = Store::csv_page( $problems_only, $after, 200 );
			if ( ! $items ) {
				break;
			}
			$images = Store::images_for( $items );
			foreach ( $items as $item ) {
				$after   = (int) $item['product_id'];
				$is_var  = (int) $item['parent_id'] > 0;
				$product = wc_get_product( $after );
				$main    = $is_var ? (int) $item['parent_id'] : $after;
				$name    = $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $after;
				$sku     = $product ? (string) $product->get_sku() : '';
				$edit    = admin_url( 'post.php?post=' . $main . '&action=edit' );
				$verdict = isset( $verdicts[ $item['verdict'] ] ) ? $verdicts[ $item['verdict'] ] : $item['verdict'];
				$rows    = self::rows_for_item( $item, isset( $images[ $after ] ) ? $images[ $after ] : array() );

				if ( ! $rows ) {
					fputcsv( $out, self::safe( array( $main, $is_var ? $after : '', $sku, $name, $verdict, '', '', '', '', '', '', '', '', '', '', '', $edit ) ), $delimiter, '"', '\\' );
					++$lines;
					continue;
				}
				foreach ( $rows as $img ) {
					// A product with a problem lists all its images (a large gallery image is the fix);
					// a product whose main image is fine lists only its gallery images that are not.
					if ( $problems_only && 'ok' === $item['verdict'] && 'ok' === $img['status'] ) {
						continue;
					}
					$better_where = '';
					if ( 'library' === $img['better_kind'] ) {
						$better_where = (string) wp_get_attachment_url( (int) $img['better_id'] );
					} elseif ( 'file' === $img['better_kind'] ) {
						$better_where = self::relative( (string) $img['better_file'] );
					} elseif ( 'edited' === $img['better_kind'] ) {
						$better_where = admin_url( 'post.php?post=' . (int) $img['attachment_id'] . '&action=edit' );
					}
					fputcsv(
						$out,
						self::safe(
							array(
								$main,
								$is_var ? $after : '',
								$sku,
								$name,
								$verdict,
								isset( $roles[ $img['_slot'] ] ) ? $roles[ $img['_slot'] ] : $img['_slot'],
								(int) $img['attachment_id'],
								(string) wp_get_attachment_url( (int) $img['attachment_id'] ),
								(int) $img['width'],
								(int) $img['height'],
								(int) round( (int) $img['bytes'] / 1024 ),
								(string) $img['mime'],
								isset( $statuses[ $img['status'] ] ) ? $statuses[ $img['status'] ] : $img['status'],
								isset( $betters[ $img['better_kind'] ] ) ? $betters[ $img['better_kind'] ] : '',
								'' !== $img['better_kind'] ? (int) $img['better_w'] . '×' . (int) $img['better_h'] : '',
								$better_where,
								$edit,
							)
						),
						$delimiter,
						'"',
						'\\'
					);
					++$lines;
				}
			}
			Inspector::flush();
		} while ( count( $items ) >= 200 );

		return $lines;
	}

	/**
	 * The images Google gets for one item, in feed order, each with the slot it fills.
	 *
	 * @param array<string,mixed>            $item   Product / variation row.
	 * @param array<int,array<string,mixed>> $images Image rows of the item and of its parent.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows_for_item( array $item, array $images ): array {
		$by_att = array();
		foreach ( $images as $img ) {
			if ( ! isset( $by_att[ (int) $img['attachment_id'] ] ) ) {
				$by_att[ (int) $img['attachment_id'] ] = $img;
			}
		}
		$out  = array();
		$main = (int) $item['main_id'];
		if ( $main > 0 && isset( $by_att[ $main ] ) ) {
			$row          = $by_att[ $main ];
			$row['_slot'] = 'variation' === $row['role'] ? 'variation' : 'main';
			$out[]        = $row;
		}
		foreach ( $images as $img ) {
			if ( 'gallery' !== $img['role'] || (int) $img['attachment_id'] === $main ) {
				continue;
			}
			$img['_slot'] = 'gallery';
			$out[]        = $img;
		}
		return $out;
	}

	/**
	 * Spreadsheet formula injection: a cell that starts with = + - @ is opened by Excel as a formula.
	 *
	 * @param array<int,mixed> $cells Cells.
	 * @return array<int,mixed>
	 */
	private static function safe( array $cells ): array {
		foreach ( $cells as $i => $cell ) {
			if ( is_string( $cell ) && '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$cells[ $i ] = "'" . $cell;
			}
		}
		return $cells;
	}

	private static function relative( string $path ): string {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( (string) $uploads['basedir'] );
		if ( '' !== $path && 0 === strpos( $path, $base ) ) {
			return trailingslashit( (string) $uploads['baseurl'] ) . substr( $path, strlen( $base ) );
		}
		return wp_basename( $path );
	}
}
