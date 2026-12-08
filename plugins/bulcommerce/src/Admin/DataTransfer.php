<?php
/**
 * BulCommerce → Export and import: the shop's own tables as CSV.
 *
 * Two things, both of which a shop otherwise does by hand:
 *
 * - the product fields BulCommerce needs (weight, the three dimensions, the VAT rate on documents).
 *   The bulk product screen edits fifty at a time, which is the wrong tool for a shop with five
 *   thousand products - and that is exactly the shop with the most weights missing. The file goes out,
 *   is filled in a spreadsheet, and comes back.
 * - the orders of a period, with what a Bulgarian shop is actually asked for: the courier, the office,
 *   the cash on delivery, the waybill. For the accountant, and for checking a courier's invoice.
 *
 * The import writes only the columns it is given, matches a row to a product by id or SKU, and shows
 * what it would change before it changes anything: a file edited in a spreadsheet is the easiest place
 * in a shop to make a silent mistake in three thousand rows.
 *
 * The plugin's settings travel separately, as JSON, from the settings screen.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Documents\DocumentService;
use BulCommerce\Products\ProductFields;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\WeightCheck;
use BulCommerce\Vat\Money;

final class DataTransfer {

	public const SLUG = 'bulcom-transfer';

	/** How long a parsed file waits for the merchant to say yes. */
	private const PREVIEW_TTL = 1800;

	/** Rows read from one upload. Past this the file is refused rather than half-read. */
	private const MAX_ROWS = 20000;

	/** Orders fetched at a time while a file is written. Read, written, and let go of. */
	private const BATCH = 200;

	/** Which upload is part-written, if the request that was writing it did not get to the end. */
	private const RESUME = 'bulcom_import_resume';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 62 );
		add_action( 'admin_post_bulcom_export_products', array( $this, 'export_products' ) );
		add_action( 'admin_post_bulcom_export_orders', array( $this, 'export_orders' ) );
		add_action( 'admin_post_bulcom_import_products', array( $this, 'import_products' ) );
		add_action( 'admin_post_bulcom_apply_products', array( $this, 'apply_products' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Export and import', 'bulcommerce' ), __( 'Export and import', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public static function url( array $args = array() ): string {
		return AdminApp::url( self::SLUG, $args );
	}

	/* ------------------------------------------------------------------ writing a file */

	/**
	 * Send a CSV and stop. A byte-order mark goes first because the file is opened in Excel nine times
	 * out of ten, and without it Excel reads Cyrillic as mojibake; a semicolon separates the columns for
	 * the same reason, which is what Excel expects in a Bulgarian locale.
	 *
	 * @param list<string>         $head
	 * @param iterable<list<string>> $rows
	 */
	private static function send_csv( string $name, array $head, iterable $rows ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the UTF-8 byte-order mark.
		fputcsv( $out, $head, ';' );
		foreach ( $rows as $row ) {
			fputcsv( $out, $row, ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a stream, not a file.
		exit;
	}

	/** The product columns, in file order. */
	private static function product_head(): array {
		return array( 'id', 'sku', 'name', 'weight', 'length', 'width', 'height', 'vat_rate' );
	}

	public function export_products(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_transfer' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the referer is checked above.
		$only = isset( $_POST['only'] ) && 'weight' === $_POST['only'] ? 'weight' : '';

		$ids = self::shippable_ids( 'weight' === $only );
		if ( ! $ids && 'weight' === $only ) {
			// A file with nothing but its header, downloaded and opened, says nothing about why. This is
			// the good news, so it is said in words.
			AdminApp::notice( 'success', __( 'Every product that a courier has to carry already has a weight. There is nothing to fill in.', 'bulcommerce' ) );
			self::back();
		}

		self::send_csv(
			'bulcommerce-products-' . self::today( 'Y-m-d' ) . '.csv',
			self::product_head(),
			self::product_rows( $ids )
		);
	}

	/**
	 * One row per product, a chunk of products at a time.
	 *
	 * The same reason the orders are read in batches, measured on this side too: a product read through
	 * WooCommerce holds about 23 KB once its object and its meta are cached, so the five thousand
	 * products this file exists for is already 115 MB and a shop with twenty thousand variations is 460
	 * MB. The rows themselves are a few hundred bytes; it is what is left behind to read them that does
	 * not fit. So a chunk is read, written out and let go of.
	 *
	 * @param list<int> $ids
	 * @return \Generator<int,list<string>>
	 */
	private static function product_rows( array $ids ): \Generator {
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			foreach ( $chunk as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product instanceof \WC_Product ) {
					continue;
				}
				$fields = ProductFields::read( $product );
				yield array(
					(string) $id,
					(string) $product->get_sku(),
					self::product_name( $product ),
					$fields['weight'],
					$fields['length'],
					$fields['width'],
					$fields['height'],
					$fields['vat'],
				);
				unset( $product );
			}
			self::forget_products();
		}
	}

	/**
	 * Let go of the products read for a chunk. The same reasoning as forget_orders(): only the groups a
	 * product fills, and a shared cache is left to the requests that are reading it.
	 */
	private static function forget_products(): void {
		if ( ! function_exists( 'wp_cache_supports' ) || ! wp_cache_supports( 'flush_group' ) || wp_using_ext_object_cache() ) {
			return;
		}
		foreach ( array( 'products', 'posts', 'post_meta', 'product_variation_meta_lookup' ) as $group ) {
			wp_cache_flush_group( $group );
		}
	}

	/** The name a merchant recognises: for a variation, the product it belongs to and what tells it apart. */
	private static function product_name( \WC_Product $product ): string {
		if ( $product instanceof \WC_Product_Variation ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$summary = trim( $product->get_attribute_summary() );
			return trim( ( $parent ? $parent->get_name() : $product->get_name() ) . ( '' !== $summary ? ' (' . $summary . ')' : '' ) );
		}
		return $product->get_name();
	}

	/**
	 * Everything a buyer can order and a courier has to carry, by the one rule WeightCheck counts by.
	 *
	 * "Without a weight" is that rule too, not "this row's weight box is empty". A variation with no
	 * weight of its own ships at the product's, and the alert and the paid edition's product screen both
	 * know it; this file used to list those variations as missing, so a shop asked for the weights it
	 * still owed and got rows it had already dealt with.
	 *
	 * @return list<int>
	 */
	private static function shippable_ids( bool $no_weight = false ): array {
		global $wpdb;
		$sql = 'SELECT p.ID ' . WeightCheck::shippable_from() . ' WHERE ' . WeightCheck::shippable_where()
			. ( $no_weight ? ' AND ' . WeightCheck::no_weight_where() : '' )
			. ' ORDER BY p.post_parent ASC, p.ID ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WordPress's own tables, no values interpolated.
		$ids = $wpdb->get_col( $sql );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The order columns, in file order. Public so the paid edition's scheduled export writes exactly the
	 * same file as the button does - a file that arrives by e-mail and a file downloaded by hand must not
	 * have different columns.
	 *
	 * @return list<string>
	 */
	public static function order_head(): array {
		return array(
			'order', 'date', 'status', 'customer', 'phone', 'email', 'courier', 'delivery_type',
			'city', 'office_or_address', 'waybill', 'cod', 'payment_method', 'shipping_total',
			'total', 'vat', 'currency', 'document', 'shop',
		);
	}

	/**
	 * One row per order of the period, a batch of orders at a time.
	 *
	 * A generator, and read in batches, because the whole period used to be loaded at once: measured on
	 * a shop with 9 969 orders that held 327 MB and peaked at 466 MB, and the cap was twice as many
	 * again. Past a host's memory limit the download died halfway with no file and no error, and the
	 * paid edition's scheduled file died the same way every night, for ever, because a period is marked
	 * as sent only once it really went. Now a batch is read, written out and let go of.
	 *
	 * @return \Generator<int,list<string>>
	 */
	public static function order_rows( string $from, string $to ): \Generator {
		// The orders read here are WooCommerce's. A shop without it has none, and asking for them by
		// name is not an empty answer but a fatal error - which is what a FluentCart-only shop got.
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$args = array(
			// -1, WooCommerce's own word for "all of them": the batch size is this method's business and
			// is not announced here. A filter that puts a number in its place is asking for that many
			// orders in all, and gets exactly that many.
			'limit'        => -1,
			'date_created' => $from . '...' . $to,
			'orderby'      => 'date',
			'order'        => 'ASC',
			'type'         => 'shop_order',
		);

		/**
		 * What goes into wc_get_orders() for the export. The paid edition narrows it by status and
		 * payment method here, so its filters cost nothing when they are not set.
		 *
		 * @param array<string,mixed> $args
		 */
		$args = (array) apply_filters( 'bulcommerce_transfer_order_args', $args );

		$service = class_exists( DocumentService::class ) && \BulCommerce\Settings::documents_enabled() ? new DocumentService() : null;
		// A limit the filter asked for is a total, not a batch size: read in batches up to it and stop
		// there. Reading it as the batch size would both batch by it and then carry on past it.
		$cap     = (int) ( $args['limit'] ?? -1 );
		$cap     = $cap > 0 ? $cap : 0;
		$batch   = $cap > 0 ? min( $cap, self::BATCH ) : self::BATCH;
		$offset  = 0;
		$read    = 0;
		$done    = 0;
		$seen    = 0;
		do {
			$want = $cap > 0 ? min( $batch, $cap - $done ) : $batch;
			if ( $want < 1 ) {
				break;
			}
			$orders = wc_get_orders( array( 'limit' => $want, 'offset' => $offset ) + $args );
			$orders = is_array( $orders ) ? $orders : array();
			// Counted now, while the batch is still here: it is what says whether another batch follows,
			// and the batch itself is let go of before the loop asks.
			$read    = count( $orders );
			$done   += $read;
			$offset += $want;
			// The same batch twice means the offset did not take (a filter asking for a page of its own,
			// say). Reading on would write the same orders into the file for ever.
			$first = $orders ? ( $orders[0] instanceof \WC_Order ? $orders[0]->get_id() : 0 ) : 0;
			if ( 0 !== $first && $first === $seen ) {
				return;
			}
			$seen = $first;
			foreach ( $orders as $order ) {
				if ( ! $order instanceof \WC_Order ) {
					continue;
				}

				/**
				 * Whether this order belongs in the file. What cannot be asked of the database - "only the
				 * ones that were collected on delivery", "only the ones with a waybill" - is decided here.
				 *
				 * @param bool      $keep
				 * @param \WC_Order $order
				 */
				if ( ! apply_filters( 'bulcommerce_transfer_keep_order', true, $order ) ) {
					continue;
				}

				$delivery = Delivery::from_order( $order );
				$courier  = $delivery ? $delivery->courier : '';
				$profile  = '' !== $courier ? ( CourierProfiles::all()[ $courier ] ?? null ) : null;
				$document = $service ? $service->sale_record( $order->get_id() ) : null;
				$cod      = $order->get_meta( \BulCommerce\Shipping\WaybillService::COD_META );

				yield array(
					$order->get_order_number(),
					$order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i' ) : '',
					$order->get_status(),
					trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					$order->get_billing_phone(),
					$order->get_billing_email(),
					$profile ? $profile->name() : $courier,
					$delivery ? $delivery->type : '',
					$delivery ? $delivery->city_name : $order->get_shipping_city(),
					$delivery ? ( '' !== $delivery->office_name ? $delivery->office_name : $delivery->address_line ) : $order->get_shipping_address_1(),
					(string) $order->get_meta( \BulCommerce\Shipping\WaybillService::NUMBER_META ),
					'' !== (string) $cod ? Money::to_decimal( (int) $cod ) : '',
					$order->get_payment_method_title(),
					wc_format_decimal( $order->get_shipping_total(), 2 ),
					wc_format_decimal( $order->get_total(), 2 ),
					wc_format_decimal( $order->get_total_tax(), 2 ),
					$order->get_currency(),
					$document ? $document->formatted_number() : '',
					\BulCommerce\Store::WOO,
				);
			}
			unset( $orders, $order );
			self::forget_orders();
		} while ( $read >= $want );

		// The same period from the other shop. A merchant checking a courier's invoice needs every
		// parcel that left, and which shop sold it is the last column rather than a second file.
		yield from \BulCommerce\FluentCart\Export::rows( $from, $to, $service );
	}

	/**
	 * Let go of what was cached while a batch was read.
	 *
	 * Without it the saving is only half made: the orders are released, but WooCommerce's own caches
	 * keep a copy of every one of them for the rest of the request, so the memory still grows with the
	 * length of the period. Only the groups an order fills are dropped, and only when the cache can drop
	 * a group at all.
	 */
	private static function forget_orders(): void {
		if ( ! function_exists( 'wp_cache_supports' ) || ! wp_cache_supports( 'flush_group' ) ) {
			return;
		}
		// The spellings are WooCommerce's own and they do not match each other: the items of an order are
		// cached under "order-items" and their meta under "order_item_meta". Measured on 9 969 orders,
		// missing the second one alone left 54 MB growing across the period while the rest stayed flat.
		$groups = array( 'orders', 'orders-meta', 'order-items', 'order_item_meta' );
		if ( ! wp_using_ext_object_cache() ) {
			// On a shop whose orders are still posts, this is where their copies are. They are dropped
			// only from the plain in-request cache, which is the one filling the memory: a shared cache
			// (Redis, Memcached) is being read by every other request on the site at the same time, and
			// emptying everyone's posts to save memory in this one is not ours to do.
			$groups[] = 'posts';
			$groups[] = 'post_meta';
		}
		foreach ( $groups as $group ) {
			wp_cache_flush_group( $group );
		}
	}

	/**
	 * The two dates a period form posted, each falling back to this month when it is not a date.
	 *
	 * The shop's own date, not UTC: in Bulgaria the two are two or three hours apart, so between
	 * midnight and two in the morning on the first of the month UTC still says last month, and both the
	 * period offered and the file's name named a month the shop was no longer in. The orders themselves
	 * are matched in the shop's time zone, so the dates have to be read in it too.
	 */
	public static function period( string $from, string $to ): array {
		return array(
			preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : self::today( 'Y-m-01' ),
			preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : self::today( 'Y-m-d' ),
		);
	}

	/** Today as the shop's own clock has it. */
	public static function today( string $format ): string {
		return function_exists( 'current_datetime' ) ? current_datetime()->format( $format ) : gmdate( $format );
	}

	public function export_orders(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_transfer' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the referer is checked above.
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		list( $from, $to ) = self::period( $from, $to );

		self::send_csv( 'bulcommerce-orders-' . $from . '_' . $to . '.csv', self::order_head(), self::order_rows( $from, $to ) );
	}

	/* ------------------------------------------------------------------ reading a file */

	/**
	 * Read the upload and work out what it would change, without changing anything.
	 */
	public function import_products(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_transfer' );

		$file = $_FILES['csv'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an upload is an array of its own, checked below with is_uploaded_file() and read row by row; there is no text here to sanitise.
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			AdminApp::notice( 'error', __( 'No file was uploaded.', 'bulcommerce' ) );
			self::back();
		}

		$handle = fopen( (string) $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- an upload being read row by row, not a file in the site.
		if ( false === $handle ) {
			AdminApp::notice( 'error', __( 'The file could not be read.', 'bulcommerce' ) );
			self::back();
		}

		$head = fgetcsv( $handle, 0, self::separator( $handle ) );
		if ( ! is_array( $head ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- an upload.
			AdminApp::notice( 'error', __( 'The file is empty.', 'bulcommerce' ) );
			self::back();
		}
		$map = self::columns( $head );
		if ( ! isset( $map['id'] ) && ! isset( $map['sku'] ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- an upload.
			AdminApp::notice( 'error', __( 'The file needs an "id" or an "sku" column, so each row can be matched to a product.', 'bulcommerce' ) );
			self::back();
		}

		$plan      = array();
		$unmatched = array();
		$rows      = 0;
		$too_many  = false;
		$separator = self::separator( $handle );
		while ( ( $line = fgetcsv( $handle, 0, $separator ) ) !== false ) {
			if ( ++$rows > self::MAX_ROWS ) {
				// Refused, not cut short. It used to stop here and write the first twenty thousand rows
				// as though that were the file: a shop sending twenty-five thousand was told how well it
				// went and five thousand products were never touched.
				$too_many = true;
				break;
			}
			if ( '' === trim( implode( '', array_map( 'strval', $line ) ) ) ) {
				continue;
			}
			$id      = isset( $map['id'] ) ? (int) trim( (string) ( $line[ $map['id'] ] ?? '' ) ) : 0;
			$sku     = isset( $map['sku'] ) ? trim( (string) ( $line[ $map['sku'] ] ?? '' ) ) : '';
			$product = $id > 0 ? wc_get_product( $id ) : null;

			// The id and the SKU have to agree, and the SKU wins. An id is a number in this one database:
			// a file exported from a test copy of the shop, or from last year's install, names products
			// that exist here too and are not the same products, and the weight of a shirt would be
			// written onto a saucepan without a word. When both columns are filled in and the product the
			// id found carries a different SKU, the id is not believed and the SKU decides.
			if ( $product instanceof \WC_Product && '' !== $sku ) {
				$has = trim( (string) $product->get_sku() );
				if ( '' !== $has && $has !== $sku ) {
					$product = null;
				}
			}
			if ( ! $product instanceof \WC_Product && '' !== $sku ) {
				$by_sku  = wc_get_product_id_by_sku( $sku );
				$product = $by_sku ? wc_get_product( $by_sku ) : null;
			}
			if ( ! $product instanceof \WC_Product ) {
				if ( count( $unmatched ) < 10 ) {
					$unmatched[] = '' !== $sku ? $sku : '#' . $id;
				}
				continue;
			}

			$fields = array();
			foreach ( array( 'weight', 'length', 'width', 'height', 'vat_rate' ) as $column ) {
				if ( isset( $map[ $column ] ) && array_key_exists( $map[ $column ], $line ) ) {
					$fields[ 'vat_rate' === $column ? 'vat' : $column ] = trim( (string) $line[ $map[ $column ] ] );
				}
			}
			if ( ! $fields ) {
				continue;
			}
			$plan[ $product->get_id() ] = $fields;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- an upload.

		if ( $too_many ) {
			AdminApp::notice(
				'error',
				sprintf(
					/* translators: %s: how many rows one file may hold */
					__( 'The file has more than %s rows. Nothing was read. Split it and send it in parts, so that no part of it is written while the rest is not.', 'bulcommerce' ),
					number_format_i18n( self::MAX_ROWS )
				)
			);
			self::back();
		}

		// What it would do, worked out against the products as they are now - the same rule that will
		// write them, so the preview cannot promise something the apply does differently.
		$changes = 0;
		$bad     = 0;
		foreach ( $plan as $id => $fields ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$result   = ProductFields::apply( $product, $fields );
			$changes += $result['changed'] ? 1 : 0;
			$bad     += $result['bad'];
		}

		$token = wp_generate_password( 20, false );
		// Checked, because this is the one that can fail: the summary below is a handful of numbers, the
		// plan is every row of the file. A plan that was not stored showed a preview that promised the
		// changes and then said "that preview has expired" when the shop pressed the button.
		if ( ! set_transient( 'bulcom_import_' . $token, $plan, self::PREVIEW_TTL ) ) {
			AdminApp::notice( 'error', __( 'The file could not be held for review. It may be too large; split it and send it in parts.', 'bulcommerce' ) );
			self::back();
		}
		set_transient(
			'bulcom_import_sum_' . $token,
			array(
				'rows'      => $rows,
				'matched'   => count( $plan ),
				'changes'   => $changes,
				'bad'       => $bad,
				'unmatched' => $unmatched,
				'columns'   => array_values( array_intersect( array( 'weight', 'length', 'width', 'height', 'vat_rate' ), array_keys( $map ) ) ),
			),
			self::PREVIEW_TTL
		);
		self::back( array( 'preview' => $token ) );
	}

	public function apply_products(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_transfer' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the referer is checked above.
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$plan  = '' !== $token ? get_transient( 'bulcom_import_' . $token ) : false;
		if ( ! is_array( $plan ) ) {
			AdminApp::notice( 'error', __( 'That preview has expired. Upload the file again.', 'bulcommerce' ) );
			self::back();
		}

		// Writing is the slow half, and it is the half that cannot be left half-done in silence. Measured
		// at 3.4 ms a product on a machine with nothing else hooked to a product save, so twenty
		// thousand rows is over a minute here and several minutes on a shop with other plugins listening
		// - past what a host allows a request, and the request dies with no word about where it stopped.
		//
		// So: as much time as the host will give, the write finishes even if the browser gives up, and
		// what is left of the plan is written back as it goes. Whatever happens, nothing is written
		// twice and nothing is lost: press the button again and it carries on from where it stopped.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- not allowed on every host; writing thousands of products takes time.
		}
		ignore_user_abort( true );
		// Which import is unfinished, so the screen can offer to carry on with it. The browser that
		// started it may have been shown a gateway timeout and its address lost with the tab.
		update_option( self::RESUME, $token, false );

		$sum   = get_transient( 'bulcom_import_sum_' . $token );
		$sum   = is_array( $sum ) ? $sum : array();
		$saved = (int) ( $sum['saved'] ?? 0 );
		$bad   = (int) ( $sum['written_bad'] ?? 0 );
		$left  = $plan;
		$since = 0;
		foreach ( $plan as $id => $fields ) {
			unset( $left[ $id ] );
			++$since;
			$product = wc_get_product( (int) $id );
			if ( $product instanceof \WC_Product && is_array( $fields ) ) {
				$result = ProductFields::apply( $product, $fields );
				$bad   += $result['bad'];
				if ( $result['changed'] ) {
					$product->save();
					++$saved;
				}
			}
			unset( $product );
			if ( $since >= self::BATCH ) {
				$since = 0;
				$sum['saved']       = $saved;
				$sum['written_bad'] = $bad;
				set_transient( 'bulcom_import_' . $token, $left, self::PREVIEW_TTL );
				set_transient( 'bulcom_import_sum_' . $token, $sum, self::PREVIEW_TTL );
				self::forget_products();
			}
		}
		delete_transient( 'bulcom_import_' . $token );
		delete_transient( 'bulcom_import_sum_' . $token );
		delete_option( self::RESUME );
		WeightCheck::forget();

		if ( $bad > 0 ) {
			AdminApp::notice(
				'warning',
				sprintf(
					/* translators: %d: how many cells were not numbers or not one of the shop's VAT rates */
					_n( '%d cell was not a number and was left as it was.', '%d cells were not numbers and were left as they were.', $bad, 'bulcommerce' ),
					$bad
				)
			);
		}
		AdminApp::notice(
			'success',
			$saved > 0
				? sprintf(
					/* translators: %d: how many products were changed */
					_n( '%d product updated from the file.', '%d products updated from the file.', $saved, 'bulcommerce' ),
					$saved
				)
				: __( 'Nothing was changed.', 'bulcommerce' )
		);
		self::back();
	}

	/**
	 * Which column holds what. The header is matched by name, lower-cased, so a file whose columns were
	 * reordered in a spreadsheet still lands correctly - the order is not what identifies a column.
	 *
	 * @param list<string> $head
	 * @return array<string,int>
	 */
	private static function columns( array $head ): array {
		$map = array();
		foreach ( $head as $i => $name ) {
			$key = strtolower( trim( (string) $name, " \t\n\r\0\x0B\xEF\xBB\xBF\"" ) );
			if ( '' !== $key && ! isset( $map[ $key ] ) ) {
				$map[ $key ] = (int) $i;
			}
		}
		return $map;
	}

	/** A semicolon as written here, a comma as most other tools write it. */
	private static function separator( $handle ): string {
		$where = ftell( $handle );
		rewind( $handle );
		$first = (string) fgets( $handle );
		fseek( $handle, false === $where ? 0 : $where );
		return substr_count( $first, ';' ) >= substr_count( $first, ',' ) ? ';' : ',';
	}

	private static function back( array $args = array() ): void {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/* ------------------------------------------------------------------ the screen */

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads a preview it stored itself.
		$token = isset( $_GET['preview'] ) ? sanitize_text_field( wp_unslash( $_GET['preview'] ) ) : '';
		if ( '' === $token ) {
			// An import whose writing did not finish is offered again by itself: without this the rest of
			// it waited behind a link nobody had any more.
			$token = (string) get_option( self::RESUME, '' );
		}
		$summary = '' !== $token ? get_transient( 'bulcom_import_sum_' . $token ) : false;
		$summary = is_array( $summary ) ? $summary : null;
		if ( null === $summary && '' !== (string) get_option( self::RESUME, '' ) ) {
			delete_option( self::RESUME ); // its preview has expired; there is nothing to carry on with
		}

		AdminApp::open( self::SLUG );
		?>
		<style>
		.bulcom-transfer .bulcom-card+.bulcom-card{margin-top:14px}
		.bulcom-transfer form{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:12px}
		.bulcom-transfer label{display:flex;flex-direction:column;gap:4px;font-size:12.5px}
		.bulcom-transfer .bulcom-preview{margin-top:12px;padding:12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc}
		.bulcom-transfer .bulcom-preview ul{margin:6px 0 0 18px}
		</style>
		<div class="bulcom-transfer">

			<?php // The product half reads WooCommerce products; on a shop without them it would offer a file with nothing in it. ?>
			<?php if ( \BulCommerce\Store::has_woo() ) : ?>
			<div class="bulcom-card">
				<h2><?php esc_html_e( 'Products: weight, dimensions and VAT rate', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'The file holds everything a buyer can order and a courier has to carry, a simple product and a variation of a variable one, with the fields BulCommerce needs. Fill it in a spreadsheet and send it back; only the columns it contains are written, and a row is matched to a product by its id or its SKU.', 'bulcommerce' ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bulcom_export_products">
					<?php wp_nonce_field( 'bulcom_transfer' ); ?>
					<label>
						<?php esc_html_e( 'Which products', 'bulcommerce' ); ?>
						<select name="only">
							<option value=""><?php esc_html_e( 'All', 'bulcommerce' ); ?></option>
							<option value="weight"><?php esc_html_e( 'Only without a weight', 'bulcommerce' ); ?></option>
						</select>
					</label>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Download CSV', 'bulcommerce' ); ?></button>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="bulcom_import_products">
					<?php wp_nonce_field( 'bulcom_transfer' ); ?>
					<label>
						<?php esc_html_e( 'A filled-in file', 'bulcommerce' ); ?>
						<input type="file" name="csv" accept=".csv,text/csv" required>
					</label>
					<button type="submit" class="button"><?php esc_html_e( 'Check the file', 'bulcommerce' ); ?></button>
					<span class="bulcom-muted" style="flex-basis:100%;font-size:12px"><?php esc_html_e( 'Nothing is written yet: you see what it would change first.', 'bulcommerce' ); ?></span>
				</form>

				<?php if ( $summary ) : ?>
					<div class="bulcom-preview">
						<strong><?php esc_html_e( 'What this file would do', 'bulcommerce' ); ?></strong>
						<?php if ( (int) ( $summary['saved'] ?? 0 ) > 0 ) : ?>
							<p class="bulcom-muted" style="margin:6px 0 0">
								<?php
								/* translators: %d: how many products of this file were already written */
								echo esc_html( sprintf( _n( 'Writing this file was interrupted after %d product. Press the button again and it carries on with the rest; what is written is not written twice.', 'Writing this file was interrupted after %d products. Press the button again and it carries on with the rest; what is written is not written twice.', (int) $summary['saved'], 'bulcommerce' ), (int) $summary['saved'] ) );
								?>
							</p>
						<?php endif; ?>
						<ul>
							<li>
								<?php
								/* translators: 1: rows read, 2: rows matched to a product */
								echo esc_html( sprintf( __( '%1$d rows read, %2$d matched to a product.', 'bulcommerce' ), (int) $summary['rows'], (int) $summary['matched'] ) );
								?>
							</li>
							<li>
								<?php
								/* translators: %d: how many products would change */
								echo esc_html( sprintf( _n( '%d product would change.', '%d products would change.', (int) $summary['changes'], 'bulcommerce' ), (int) $summary['changes'] ) );
								?>
							</li>
							<?php if ( ! empty( $summary['columns'] ) ) : ?>
								<li>
									<?php
									/* translators: %s: the columns found in the file */
									echo esc_html( sprintf( __( 'Columns written: %s.', 'bulcommerce' ), implode( ', ', (array) $summary['columns'] ) ) );
									?>
								</li>
							<?php endif; ?>
							<?php if ( (int) $summary['bad'] > 0 ) : ?>
								<li>
									<?php
									/* translators: %d: how many cells are not numbers */
									echo esc_html( sprintf( _n( '%d cell is not a number and will be left as it is.', '%d cells are not numbers and will be left as they are.', (int) $summary['bad'], 'bulcommerce' ), (int) $summary['bad'] ) );
									?>
								</li>
							<?php endif; ?>
							<?php if ( ! empty( $summary['unmatched'] ) ) : ?>
								<li>
									<?php
									/* translators: %s: the first rows that match no product */
									echo esc_html( sprintf( __( 'No product for: %s', 'bulcommerce' ), implode( ', ', (array) $summary['unmatched'] ) ) );
									?>
								</li>
							<?php endif; ?>
						</ul>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="bulcom_apply_products">
							<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
							<?php wp_nonce_field( 'bulcom_transfer' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Write these changes', 'bulcommerce' ); ?></button>
							<a class="button-link" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'bulcommerce' ); ?></a>
						</form>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<div class="bulcom-card">
				<h2><?php esc_html_e( 'Orders of a period', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'One row per order with what a Bulgarian shop is asked for: the courier, the office or the address, the waybill, the cash on delivery, the payment method, the totals and the document number. For the accountant, and for checking a courier\'s invoice against what was really collected.', 'bulcommerce' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bulcom_export_orders">
					<?php wp_nonce_field( 'bulcom_transfer' ); ?>
					<label>
						<?php esc_html_e( 'From', 'bulcommerce' ); ?>
						<input type="date" name="from" value="<?php echo esc_attr( self::today( 'Y-m-01' ) ); ?>">
					</label>
					<label>
						<?php esc_html_e( 'To', 'bulcommerce' ); ?>
						<input type="date" name="to" value="<?php echo esc_attr( self::today( 'Y-m-d' ) ); ?>">
					</label>
					<?php
					/**
					 * Extra fields inside the orders form: the paid edition's filters for which orders go in.
					 */
					do_action( 'bulcommerce_transfer_order_fields' );
					?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Download CSV', 'bulcommerce' ); ?></button>
				</form>
			</div>

			<?php
			/**
			 * Cards of its own, after the two above: the paid edition's scheduled export.
			 */
			do_action( 'bulcommerce_transfer_cards' );
			?>

		</div>
		<?php
		AdminApp::close();
	}
}
