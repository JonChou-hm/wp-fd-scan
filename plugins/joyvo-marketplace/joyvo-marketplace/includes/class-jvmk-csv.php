<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with JVMK_Dashboard::guard(), which calls check_admin_referer() before any posted value is read.
/**
 * Spreadsheets for sellers: import products from a CSV, export products and orders.
 * Columns: name, price, sale_price, stock, description, image_url, virtual, options.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV import / export.
 */
class JVMK_CSV {

	const COLUMNS = array( 'name', 'price', 'sale_price', 'stock', 'description', 'image_url', 'virtual', 'options' );

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'csv_import', 'csv_export' ) as $a ) {
			add_action( 'admin_post_jvmk_' . $a, array( __CLASS__, 'handle_' . substr( $a, 4 ) ) );
		}
	}

	/**
	 * The import / export box under the product list.
	 */
	public static function box() {
		echo '<h3>' . esc_html__( 'Spreadsheets', 'joyvo-marketplace' ) . '</h3><form class="jvmk-inline" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'jvmk_csv_import' );
		echo '<input type="hidden" name="action" value="jvmk_csv_import" /><input type="file" name="csv" accept=".csv,text/csv" required /> <button class="jvmk-btn" type="submit">' . esc_html__( 'Import products', 'joyvo-marketplace' ) . '</button></form> ';
		foreach ( array( 'products' => __( 'Export products', 'joyvo-marketplace' ), 'orders' => __( 'Export orders', 'joyvo-marketplace' ) ) as $k => $l ) {
			echo '<form class="jvmk-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jvmk_csv_export' );
			echo '<input type="hidden" name="action" value="jvmk_csv_export" /><input type="hidden" name="what" value="' . esc_attr( $k ) . '" /><button class="jvmk-btn jvmk-btn-ghost" type="submit">' . esc_html( $l ) . '</button></form> ';
		}
		/* translators: %s: column list */
		echo '<p class="jvmk-muted">' . esc_html( sprintf( __( 'Columns: %s. Options are "Large | 25 | 10; Small | 20" (name | price | stock).', 'joyvo-marketplace' ), implode( ', ', self::COLUMNS ) ) ) . '</p>';
	}

	/**
	 * Import rows as the seller's products (they go through review like any new product).
	 */
	public static function handle_import() {
		$vid = JVMK_Dashboard::guard( 'csv_import' );
		$tmp = $_FILES['csv']['tmp_name'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$fh  = $tmp ? fopen( $tmp, 'r' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			JVMK_Dashboard::back( 'products', '', __( 'Choose a CSV file.', 'joyvo-marketplace' ) );
		}
		$head = array_map( static function ( $h ) { return sanitize_key( trim( (string) $h ) ); }, (array) fgetcsv( $fh ) );
		$made = 0;
		$bad  = array();
		$row  = 1;
		while ( ( $cells = fgetcsv( $fh ) ) !== false && $row < 501 ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			++$row;
			$r     = array_combine( array_slice( $head, 0, count( $cells ) ), array_slice( $cells, 0, count( $head ) ) );
			$name  = sanitize_text_field( $r['name'] ?? '' );
			$price = wc_format_decimal( $r['price'] ?? '' );
			if ( '' === $name || '' === $price ) {
				$bad[] = $row;
				continue;
			}
			$p = new WC_Product_Simple();
			$p->set_name( $name );
			$p->set_regular_price( $price );
			$sale = wc_format_decimal( $r['sale_price'] ?? '' );
			$p->set_sale_price( '' !== $sale && (float) $sale < (float) $price ? $sale : '' );
			$stock = trim( (string) ( $r['stock'] ?? '' ) );
			$p->set_manage_stock( '' !== $stock );
			if ( '' !== $stock ) {
				$p->set_stock_quantity( absint( $stock ) );
			}
			$p->set_description( wp_kses_post( $r['description'] ?? '' ) );
			$p->set_virtual( in_array( strtolower( trim( (string) ( $r['virtual'] ?? '' ) ) ), array( '1', 'yes', 'true' ), true ) );
			$p->set_status( JVMK_Settings::get( 'review_products' ) || ! JVMK_Vendor::is_active( $vid ) ? 'pending' : 'publish' );
			$id = $p->save();
			wp_update_post( array( 'ID' => $id, 'post_author' => $vid ) );
			if ( ! empty( $r['options'] ) ) {
				JVMK_More::apply_options( $id, str_replace( ';', "\n", (string) $r['options'] ) );
			}
			$img = esc_url_raw( trim( (string) ( $r['image_url'] ?? '' ) ) );
			if ( $img ) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$att = media_sideload_image( $img, $id, $name, 'id' );
				if ( ! is_wp_error( $att ) ) {
					set_post_thumbnail( $id, (int) $att );
				}
			}
			++$made;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		/* translators: 1: made, 2: rows with problems */
		$err = $bad ? sprintf( __( '%1$d products added. Rows %2$s need a name and a price.', 'joyvo-marketplace' ), $made, implode( ', ', $bad ) ) : '';
		JVMK_Dashboard::back( 'products', $bad ? '' : 'saved', $err );
	}

	/**
	 * Download the seller's products or orders.
	 */
	public static function handle_export() {
		$vid  = JVMK_Dashboard::guard( 'csv_export' );
		$what = 'orders' === sanitize_key( wp_unslash( $_POST['what'] ?? '' ) ) ? 'orders' : 'products';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $what . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( 'products' === $what ) {
			fputcsv( $out, self::COLUMNS );
			foreach ( get_posts( array( 'post_type' => 'product', 'author' => $vid, 'numberposts' => -1, 'post_status' => array( 'publish', 'pending', 'draft' ) ) ) as $post ) {
				$p = wc_get_product( $post->ID );
				fputcsv( $out, array( $p->get_name(), $p->get_regular_price(), $p->get_sale_price(), $p->get_manage_stock() ? $p->get_stock_quantity() : '', wp_strip_all_tags( $p->get_description() ), (string) wp_get_attachment_url( $p->get_image_id() ), $p->is_virtual() ? 'yes' : 'no', str_replace( "\n", '; ', (string) get_post_meta( $post->ID, '_jvmk_options', true ) ) ) );
			}
		} else {
			fputcsv( $out, array( 'order', 'date', 'status', 'items', 'total', 'buyer', 'email' ) );
			foreach ( JVMK_Orders::for_vendor( $vid, 5000 ) as $row ) {
				$o = $row['order'];
				fputcsv( $out, array( $o->get_order_number(), $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i' ) : '', $o->get_status(), implode( '; ', array_map( static function ( $i ) { return $i->get_name() . ' x ' . $i->get_quantity(); }, $row['items'] ) ), wc_format_decimal( $row['total'], 2 ), $o->get_formatted_billing_full_name(), $o->get_billing_email() ) );
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
