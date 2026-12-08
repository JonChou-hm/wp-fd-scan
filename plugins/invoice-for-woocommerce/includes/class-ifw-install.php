<?php
/**
 * Installation, upgrades and data migration.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles activation and upgrades from older versions without losing data.
 */
class IFW_Install {

	const DB_VERSION_OPTION = 'ifw_db_version';

	/**
	 * Hook upgrade routine.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::protect_invoices_dir();
		self::add_default_options();
		// Old versions flushed rewrite rules on every request; make sure stale rules are refreshed once.
		update_option( 'ifw_flush_rewrite', 'yes' );
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Run the upgrade routine when the stored version differs from the code version.
	 */
	public static function maybe_upgrade() {
		if ( 'yes' === get_option( 'ifw_flush_rewrite' ) ) {
			delete_option( 'ifw_flush_rewrite' );
			flush_rewrite_rules();
		}

		if ( version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), IFW_DB_VERSION, '>=' ) ) {
			return;
		}

		// Avoid running the migration concurrently on busy sites.
		if ( get_transient( 'ifw_upgrading' ) ) {
			return;
		}
		set_transient( 'ifw_upgrading', 1, 5 * MINUTE_IN_SECONDS );

		self::protect_invoices_dir();
		self::add_default_options();
		self::migrate_invoice_files();
		self::init_number_counter();

		update_option( self::DB_VERSION_OPTION, IFW_DB_VERSION );
		do_action( 'ifw_upgraded' );
		update_option( 'ifw_flush_rewrite', 'yes' );
		delete_transient( 'ifw_upgrading' );
	}

	/**
	 * Create wp-content/uploads/invoices and block direct web access to it.
	 */
	public static function protect_invoices_dir() {
		$dir = ifw_invoices_dir();
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return;
		}

		$files = array(
			'.htaccess'  => "# Invoice for WooCommerce - deny direct access\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
		);

		foreach ( $files as $name => $content ) {
			$path = $dir . $name;
			// The old .htaccess only contained "Deny from all", which does not work on Apache 2.4 without mod_access_compat.
			if ( ! file_exists( $path ) || ( '.htaccess' === $name && false === strpos( (string) file_get_contents( $path ), 'Invoice for WooCommerce' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Older versions stored invoices as {order_id}.pdf which can be guessed and downloaded
	 * on servers that ignore .htaccess. Rename them to unguessable names.
	 */
	public static function migrate_invoice_files() {
		$dir = ifw_invoices_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$files = glob( $dir . '*.pdf' );
		if ( empty( $files ) ) {
			return;
		}
		foreach ( $files as $path ) {
			$name = basename( $path );
			if ( ! preg_match( '/^(\d+)(_lang)?\.pdf$/', $name, $m ) ) {
				continue;
			}
			$order_id = (int) $m[1];
			$is_lang  = ! empty( $m[2] );
			$order    = wc_get_order( $order_id );

			if ( $order ) {
				$meta_key = $is_lang ? '_ifw_invoice_file_lang' : '_ifw_invoice_file';
				$new_name = $order_id . ( $is_lang ? '_lang' : '' ) . '-' . wp_generate_password( 20, false, false ) . '.pdf';
				if ( @rename( $path, $dir . $new_name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
					$order->update_meta_data( $meta_key, $new_name );
					$order->save_meta_data();
				}
			} else {
				// Orphan file (order deleted) - still make it unguessable.
				@rename( $path, $dir . 'orphan-' . $order_id . ( $is_lang ? '_lang' : '' ) . '-' . wp_generate_password( 20, false, false ) . '.pdf' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			}
		}
	}

	/**
	 * Set the "next invoice number" from the highest number already used (upgrades from 2.x).
	 */
	public static function init_number_counter() {
		if ( '' !== (string) get_option( 'ifw_next_number', '' ) ) {
			return;
		}
		global $wpdb;
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", 'invoice_number' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$hpos   = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) === $hpos ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$values = array_merge( $values, $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$hpos} WHERE meta_key = %s", 'invoice_number' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$best = '';
		$max  = -1;
		foreach ( $values as $value ) {
			$value = trim( (string) $value );
			if ( preg_match( '/(\d+)$/', $value, $m ) && (int) $m[1] >= $max ) {
				$max  = (int) $m[1];
				$best = $value;
			}
		}
		if ( '' !== $best && class_exists( 'IFW_Order' ) ) {
			update_option( 'ifw_next_number', IFW_Order::increment_number( $best ), false );
		}
	}

	/**
	 * Default invoice labels. Only added when the option does not exist yet, so existing
	 * settings are never changed.
	 *
	 * @return array<string,string>
	 */
	public static function default_options() {
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		return apply_filters( 'ifw_default_options', array(
			'field_1'          => 'Invoice',
			'field_2'          => 'Original',
			'field_4'          => 'Invoice Number',
			'field_6'          => 'Date',
			'field_7'          => 'Maturity date',
			'field_8'          => 'Customer',
			'field_9'          => 'VAT Number',
			'field_10'         => 'ID Number',
			'field_11'         => 'City',
			'field_12'         => 'Address',
			'field_13'         => 'Accountable',
			'field_14'         => 'Supplier',
			'field_15'         => 'VAT Number',
			'field_17'         => 'ID Number',
			'field_19'         => 'City',
			'field_21'         => 'Address',
			'field_23'         => 'Accountable',
			'field_26'         => 'Order Number',
			'field_28'         => 'Name of the good/service',
			'field_30'         => 'Qty',
			'field_31'         => 'Unit price',
			'field_32'         => 'Total amount',
			'field_33'         => 'Currency',
			'field_52'         => $symbol,
			'field_34'         => 'Tax base',
			'field_35'         => 'VAT',
			'field_36'         => 'Payment amount',
			'field_38'         => 'Payment method',
			'field_40'         => 'Date of tax event',
			'field_41'         => 'Grounds for zero rate',
			'field_43'         => 'Description of the operation',
			'field_44'         => 'Sale of e-service',
			'field_45'         => 'Place of sale',
			'field_46'         => 'Receiver',
			'field_47'         => 'Compiler',
			'VAT_fields_title' => 'VAT Number',
			'ifw_label_discount' => 'Discount',
			'ifw_invoice_statuses' => array( 'completed' ),
		) );
	}

	/**
	 * Add defaults without overwriting existing values.
	 */
	public static function add_default_options() {
		foreach ( self::default_options() as $name => $value ) {
			add_option( $name, $value );
		}
	}
}
