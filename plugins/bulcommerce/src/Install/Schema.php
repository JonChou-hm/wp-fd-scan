<?php
/**
 * Database tables. Issued documents are legal records: they are never
 * deleted by the plugin, including on uninstall.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Install;

final class Schema {

	/** The one source of truth is SchemaVersion, which the boot sequence reads without reading this file. */
	public const DB_VERSION = SchemaVersion::DB_VERSION;

	/** The names the plugin gives its own rows. */
	public const PREFIX = 'bulcom';

	/**
	 * The prefix of the first versions, kept only so their data can be renamed.
	 * Never search and replace it: this is the one place it must stay as it is.
	 */
	public const FIRST_PREFIX = 'b' . 'gc'; // phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found -- split on purpose: see above.

	/** Beginnings of the option names the first version used after its prefix (and the same today after the new one). */
	private const OLD_OPTION_STEMS = array( 'settings', 'alerts', 'alert_once_', 'admin_', 'nra', 'setup_', 'risk', 'microinvest', 'fiscal', 'accountant', 'cache_version', 'pro_', 'db_version', 'dash_', 'courier_', 'couriers_', 'econt_', 'speedy_', 'pigeon_', 'boxnow_', 'sameday_', 'eushipments_', 'ecb_', 'places', 'upgrade_lock' );

	/** The couriers whose delivery methods were named with the first prefix. */
	private const OLD_COURIERS = array( 'econt', 'speedy', 'pigeon', 'boxnow', 'sameday', 'eushipments' );

	/** Beginnings of the user data the first version kept. */
	private const OLD_USER_STEMS = array( 'attention_hidden', 'company_', 'eik', 'vat_number', 'mol' );

	/** How far the one-time rename from the first prefix got: absent, "running" or "done". */
	private const MIGRATION_OPTION = SchemaVersion::MIGRATION_OPTION;
	private const UPGRADE_LOCK     = 'bulcom_upgrade_lock';

	public static function documents_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bulcom_documents';
	}

	public static function sequences_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bulcom_sequences';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Asked before anything is written: a shop with no tables version is being installed now, and
		// that is the one moment at which it is given today's default settings. Every other call of
		// this (an upgrade, a later activation) finds a version and leaves the shop's own defaults be.
		$fresh = false === get_option( 'bulcom_db_version' );

		$collate   = $wpdb->get_charset_collate();
		$documents = self::documents_table();
		$sequences = self::sequences_table();

		// Row locks (SELECT … FOR UPDATE) used for numbering require InnoDB.
		dbDelta(
			"CREATE TABLE {$documents} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_type varchar(20) NOT NULL,
  series varchar(32) NOT NULL,
  number bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  shop varchar(12) NOT NULL DEFAULT 'woocommerce',
  refund_id bigint(20) unsigned DEFAULT NULL,
  related_id bigint(20) unsigned DEFAULT NULL,
  source_key varchar(100) NOT NULL,
  issued_at datetime NOT NULL,
  tax_event_date date DEFAULT NULL,
  currency char(3) NOT NULL,
  net_minor bigint(20) NOT NULL,
  vat_minor bigint(20) NOT NULL,
  gross_minor bigint(20) NOT NULL,
  payload longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY series_number (series,number),
  UNIQUE KEY source_key (source_key),
  KEY order_id (order_id),
  KEY shop_order (shop,order_id),
  KEY issued_at (issued_at),
  KEY related_type (related_id,doc_type)
) ENGINE=InnoDB {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$sequences} (
  series varchar(32) NOT NULL,
  next_number bigint(20) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (series)
) ENGINE=InnoDB {$collate};"
		);

		// The couriers' localities and offices, one row each: looked up by code, locality or
		// text without loading a whole courier's list into every request.
		$places = self::places_table();
		dbDelta(
			"CREATE TABLE {$places} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  courier varchar(32) NOT NULL,
  environment varchar(40) NOT NULL,
  kind tinyint(1) unsigned NOT NULL,
  ref varchar(64) NOT NULL,
  city_id bigint(20) NOT NULL DEFAULT 0,
  is_locker tinyint(1) unsigned NOT NULL DEFAULT 0,
  search text NOT NULL,
  post_code varchar(16) NOT NULL DEFAULT '',
  data text NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY place (courier,environment,kind,ref),
  KEY city (courier,environment,kind,city_id)
) ENGINE=InnoDB {$collate};"
		);

		if ( $fresh ) {
			Defaults::mark();
		}
		// Read on every request: loaded with the other options instead of a query of its own.
		update_option( 'bulcom_db_version', self::DB_VERSION, true );
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( self::MIGRATION_OPTION, true );
		}
	}

	/**
	 * Art. 78 of the Regulations for the VAT Act: invoices and their notes are numbered in one
	 * series. A shop set to two series moves to one while no credit note has a number of its own;
	 * one that already has them keeps them (numbers are never changed) and is warned on the settings.
	 */
	public static function one_invoice_series(): void {
		global $wpdb;
		$settings = get_option( \BulCommerce\Settings::OPTION );
		if ( ! is_array( $settings ) || 'no' !== ( $settings['shared_invoice_series'] ?? '' ) ) {
			return;
		}
		$own = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::documents_table() . ' WHERE series = %s', 'credit_note' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( 0 === $own ) {
			$settings['shared_invoice_series'] = 'yes';
			update_option( \BulCommerce\Settings::OPTION, $settings );
		}
	}

	/**
	 * The delivery method's title is a copy: WooCommerce writes the plugin's default into the method's
	 * own settings the first time the method is saved in a zone, and reads that copy from then on. The
	 * defaults carried a long dash until October 2026, so a shop set up before that keeps "Еконт — до
	 * офис" however often the plugin is updated - and that title is not just a label: it becomes the
	 * order's delivery line, and travels from there into the e-mail, the invoice, the audit file and
	 * the fiscal receipt.
	 *
	 * Rewrite the saved copies once. Only a dash standing on its own between spaces is touched, which
	 * is exactly the shape those defaults had; a dash inside a word, or a title with none, is left as
	 * the merchant wrote it. Past orders and issued documents keep the text they were issued with.
	 */
	public static function hyphenate_method_titles(): void {
		global $wpdb;
		$like = $wpdb->esc_like( 'woocommerce_' . self::PREFIX . '_' ) . '%' . $wpdb->esc_like( '_settings' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $rows as $row ) {
			$value = maybe_unserialize( $row->option_value );
			if ( ! is_array( $value ) || ! isset( $value['title'] ) || ! is_string( $value['title'] ) ) {
				continue;
			}
			$title = preg_replace( '/(?<=\s)[\x{2013}\x{2014}](?=\s)/u', '-', $value['title'] );
			if ( null === $title || $title === $value['title'] ) {
				continue;
			}
			$value['title'] = $title;
			update_option( $row->option_name, $value );
			$changed = true;
		}
		// The rates a cart has already been quoted are cached under a version string; without bumping it
		// the old title would keep showing until that cache expired on its own.
		if ( isset( $changed ) && class_exists( '\WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public static function places_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bulcom_places';
	}

	/**
	 * Activation: migrate a site that still holds the first prefix, then make sure the
	 * tables exist. install() alone would mark the site as migrated without migrating it.
	 */
	/**
	 * @param bool $network_wide true when the plugin is being network-activated across a multisite.
	 */
	public static function activate( $network_wide = false ): void {
		// Network activation installs no tables on the secondary sites unless each is set up in turn, the
		// way deactivation already loops them; without this only the main site gets its tables and every
		// other site's first request hits a missing table. The setup wizard is left to single-site
		// activation, so a bulk network activation does not try to redirect.
		if ( $network_wide && is_multisite() && function_exists( 'get_sites' ) ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::maybe_upgrade();
				self::install();
				restore_current_blog();
			}
			return;
		}
		// The very first activation on this site: no tables version stored yet.
		$first = false === get_option( 'bulcom_db_version' );
		self::maybe_upgrade();
		self::install();
		if ( $first ) {
			// Open the setup wizard once, on the next admin page load (a few minutes' grace
			// so a bulk activation, which does not redirect, still reaches it afterwards).
			set_transient( \BulCommerce\Admin\SetupWizard::REDIRECT, 1, 5 * MINUTE_IN_SECONDS );
		}
	}

	public static function maybe_upgrade(): void {
		// The move to the current prefix is checked too: a site can have the current tables
		// version without having been moved.
		if ( SchemaVersion::current() ) {
			return;
		}
		// One request upgrades; others arriving meanwhile carry on with what is there. A lock
		// left by a request that died is taken over after a few minutes.
		if ( ! add_option( self::UPGRADE_LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::UPGRADE_LOCK ) < 5 * MINUTE_IN_SECONDS ) {
				return;
			}
			update_option( self::UPGRADE_LOCK, time(), false );
		}
		try {
			// No tables version yet: the first run of this plugin on the site (possibly over an earlier one).
			if ( false === get_option( 'bulcom_db_version' ) ) {
				NumberingCheck::first_run();
			}
			self::rename_prefix();
			self::install();
			// Lists kept as options by earlier versions move into the table.
			\BulCommerce\Shipping\Nomenclature::import_options();
			self::one_invoice_series();
			self::hyphenate_method_titles();
		} finally {
			delete_option( self::UPGRADE_LOCK );
		}
	}

	/**
	 * Everything the plugin stored under its first prefix moves to the current one:
	 * its tables, settings, order and item data, the couriers' delivery methods in the
	 * shipping zones and the methods cash on delivery is limited to. Runs once, and does
	 * nothing on a site that never held the old names.
	 */
	private static function rename_prefix(): void {
		global $wpdb;
		$old   = self::FIRST_PREFIX;
		$new   = self::PREFIX;
		$state = get_option( self::MIGRATION_OPTION );
		if ( 'done' === $state ) {
			return;
		}
		// A site that never ran the old version has nothing to rename. Once the work has
		// started the old names are already gone, so only this marker can say it finished:
		// a run cut short by a timeout is resumed instead of being taken for a clean site.
		if ( 'running' !== $state && false === get_option( $old . '_db_version' ) && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $old . '_documents' ) ) ) {
			update_option( self::MIGRATION_OPTION, 'done', true );
			return;
		}
		update_option( self::MIGRATION_OPTION, 'running', false );

		self::yield_empty_tables( $old, $new );
		foreach ( array( 'documents', 'sequences' ) as $table ) {
			$from = $wpdb->prefix . $old . '_' . $table;
			$to   = $wpdb->prefix . $new . '_' . $table;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $from ) ) && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $to ) ) ) {
				$wpdb->query( "RENAME TABLE `{$from}` TO `{$to}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables; a table name cannot be a placeholder.
			}
		}

		// Only the names this plugin used: another plugin may use the same short prefix, and its
		// rows are not ours to touch.
		$options  = self::OLD_OPTION_STEMS;
		$couriers = self::OLD_COURIERS;
		$users    = self::OLD_USER_STEMS;

		// Caches under the old names are simply dropped. Through delete_transient(), not a DELETE of our
		// own: a direct query would leave the name in the options cache, and the rest of this request
		// would go on reading the cache this very step is dropping.
		foreach ( $options as $stem ) {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_' . $wpdb->esc_like( $old . '_' . $stem ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time rename of the plugin's own rows.
			foreach ( (array) $names as $name ) {
				delete_transient( substr( (string) $name, strlen( '_transient_' ) ) );
			}
			// A timeout row whose value row is already gone is left behind by nothing else, so it goes too.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_timeout_' . $wpdb->esc_like( $old . '_' . $stem ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time rename of the plugin's own rows.
		}

		/**
		 * Rows whose name starts with one prefix are renamed to the other.
		 *
		 * @param string $table  full table name
		 * @param string $column column holding the name
		 * @param string $from   old beginning
		 * @param string $to     new beginning
		 */
		$rename = static function ( string $table, string $column, string $from, string $to ) use ( $wpdb ): void {
			$wpdb->query( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time rename of the plugin's own rows.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table and column are the plugin's own names, not input.
					"UPDATE IGNORE `{$table}` SET `{$column}` = CONCAT(%s, SUBSTRING(`{$column}`, %d)) WHERE `{$column}` LIKE %s",
					$to,
					strlen( $from ) + 1,
					$wpdb->esc_like( $from ) . '%'
				)
			);
		};

		// Settings under both names (the new one written by a version that ran before being
		// migrated) are merged first: what the old row holds fills what the new one lacks.
		foreach ( $options as $stem ) {
			self::merge_options( $old . '_' . $stem, $new . '_' . $stem );
			$rename( $wpdb->options, 'option_name', $old . '_' . $stem, $new . '_' . $stem );
		}
		foreach ( $couriers as $courier ) {
			self::merge_options( 'woocommerce_' . $old . '_' . $courier . '_', 'woocommerce_' . $new . '_' . $courier . '_' );
			$rename( $wpdb->options, 'option_name', 'woocommerce_' . $old . '_' . $courier . '_', 'woocommerce_' . $new . '_' . $courier . '_' ); // a courier method's settings in a zone
		}
		foreach ( $users as $stem ) {
			$rename( $wpdb->usermeta, 'meta_key', $old . '_' . $stem, $new . '_' . $stem );
		}
		$rename( $wpdb->usermeta, 'meta_key', '_wc_other/' . $old . '/', '_wc_other/' . $new . '/' ); // company details saved on a customer's account (WooCommerce names these by the plugin)
		// Order and product data kept in posts: only on WooCommerce's own kinds of posts.
		foreach ( array( '_' . $old . '_' => '_' . $new . '_', '_wc_other/' . $old . '/' => '_wc_other/' . $new . '/' ) as $from => $to ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time rename of the plugin's own rows.
				$wpdb->prepare(
					"UPDATE IGNORE {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id SET pm.meta_key = CONCAT(%s, SUBSTRING(pm.meta_key, %d)) WHERE pm.meta_key LIKE %s AND p.post_type IN ('shop_order', 'shop_order_refund', 'shop_order_placehold', 'product', 'product_variation')",
					$to,
					strlen( $from ) + 1,
					$wpdb->esc_like( $from ) . '%'
				)
			);
		}
		// WooCommerce's own order tables hold only order data.
		foreach ( array( $wpdb->prefix . 'wc_orders_meta' => 'meta_key', $wpdb->prefix . 'woocommerce_order_itemmeta' => 'meta_key' ) as $table => $column ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
				continue;
			}
			$rename( $table, $column, '_' . $old . '_', '_' . $new . '_' );
			$rename( $table, $column, '_wc_other/' . $old . '/', '_wc_other/' . $new . '/' );
		}

		// The delivery methods themselves: in the zones, and on the shipping line of past orders.
		$zones = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $zones ) ) ) {
			foreach ( $couriers as $courier ) {
				$rename( $zones, 'method_id', $old . '_' . $courier . '_', $new . '_' . $courier . '_' );
			}
		}
		$items = $wpdb->prefix . 'woocommerce_order_itemmeta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $items ) ) ) {
			// Only the plugin's own couriers: another plugin's methods with the same prefix stay as they are.
			foreach ( $couriers as $courier ) {
				$wpdb->query( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time rename of the plugin's own rows.
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WooCommerce's own table name, not input.
						"UPDATE `{$items}` SET meta_value = CONCAT(%s, SUBSTRING(meta_value, %d)) WHERE meta_key = 'method_id' AND meta_value LIKE %s",
						$new . '_',
						strlen( $old ) + 2,
						$wpdb->esc_like( $old . '_' . $courier . '_' ) . '%'
					)
				);
			}
		}

		// Cash on delivery may be limited to some of those methods.
		$cod = get_option( 'woocommerce_cod_settings', array() );
		if ( is_array( $cod ) && ! empty( $cod['enable_for_methods'] ) && is_array( $cod['enable_for_methods'] ) ) {
			$cod['enable_for_methods'] = array_map(
				static fn( $value ) => is_string( $value ) && str_starts_with( $value, $old . '_' ) ? $new . '_' . substr( $value, strlen( $old ) + 1 ) : $value,
				$cod['enable_for_methods']
			);
			update_option( 'woocommerce_cod_settings', $cod );
		}

		// Said once on the dashboard, so the shop knows its data moved.
		// Deferred to init when the migration runs earlier than that (it runs from Plugin::boot at
		// plugins_loaded), because translating the message now - before the text domain is loaded on init -
		// trips WordPress 6.7's "_load_textdomain_just_in_time called incorrectly" notice and can store the
		// alert in English on a Bulgarian shop.
		$bulcommerce_moved = static function (): void {
			\BulCommerce\Support\Alerts::raise( __( 'BulCommerce moved the settings and order data of its first version to the names it uses now.', 'bulcommerce' ) );
		};
		if ( did_action( 'init' ) ) {
			$bulcommerce_moved();
		} else {
			add_action( 'init', $bulcommerce_moved, 20 );
		}

		// Nothing under the old names is deleted here: every row either moved or was merged,
		// and a row that did neither (a name the merge does not know) is better left in place.

		foreach ( array( '_courier_status_sync', '_create_waybill', '_courier_nomenclature_sync', '_courier_nomenclature_sync_weekly', '_courier_nomenclature_sync_daily', '_accountant_digest', '_accountant_document_copy', '_pro_license_check', '_fiscal_auto_print' ) as $hook ) {
			wp_clear_scheduled_hook( $old . $hook );
		}
		delete_option( $old . '_db_version' );
		update_option( self::MIGRATION_OPTION, 'done', true );
		// The options were renamed directly, so the autoloaded-options cache ("alloptions") can still hold
		// the old names. Drop just that entry, not the whole object cache: a blanket wp_cache_flush() here
		// would empty every other plugin's and page's cache too, right after an update, for a thundering
		// cold-cache rebuild. update_option()/delete_option() above already refreshed the individual keys.
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Options stored under both names are merged into the new one: a value the new row lacks
	 * (missing or empty — a password field left blank, a setting never saved) is taken from the
	 * old row, anything the merchant set under the new name is kept. The old row is then removed.
	 * A version that ran before migrating wrote empty settings under the new names; renaming would
	 * skip those names and deleting the old rows would lose passwords and settings.
	 */
	private static function merge_options( string $from, string $to ): void {
		global $wpdb;
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $from ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration of the plugin's own rows.
		foreach ( $names as $name ) {
			$target = $to . substr( (string) $name, strlen( $from ) );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $target ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration of the plugin's own rows.
			if ( ! (int) $exists ) {
				continue; // renamed as it is, by the caller
			}
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( $target, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$previous = get_option( $name );
			$current  = get_option( $target );
			update_option( $target, self::merged( $current, $previous ) );
			delete_option( $name );
		}
	}

	/** The newer value, completed from the older one wherever it is missing or empty. */
	private static function merged( mixed $current, mixed $previous ): mixed {
		if ( is_array( $current ) && is_array( $previous ) ) {
			foreach ( $previous as $key => $value ) {
				if ( ! array_key_exists( $key, $current ) || '' === $current[ $key ] || null === $current[ $key ] || array() === $current[ $key ] ) {
					$current[ $key ] = $value;
				} elseif ( is_array( $current[ $key ] ) && is_array( $value ) ) {
					$current[ $key ] = self::merged( $current[ $key ], $value );
				}
			}
			return $current;
		}
		return ( '' === $current || null === $current || false === $current || array() === $current ) ? $previous : $current;
	}

	/**
	 * A documents table under the new name with nothing in it, beside an old one, was made by an
	 * activation that skipped the migration. It gives way (with its numbering table) so the old
	 * tables are renamed and the numbering continues where it was, a chosen start included.
	 * If both hold documents nothing is touched and the merchant is told.
	 */
	private static function yield_empty_tables( string $old, string $new ): void {
		global $wpdb;
		$old_docs = $wpdb->prefix . $old . '_documents';
		$new_docs = $wpdb->prefix . $new . '_documents';
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_docs ) ) || ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_docs ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time check of the plugin's own tables.
			return;
		}
		$old_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$old_docs}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables.
		$new_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new_docs}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables.
		if ( $new_count > 0 && 0 === $old_count ) {
			return; // the new tables are the ones in use; an empty old one is left alone
		}
		if ( $new_count > 0 ) {
			\BulCommerce\Support\Alerts::raise_once(
				'prefix-tables-' . $old,
				sprintf(
					/* translators: 1: old table, 2: new table */
					__( 'Issued documents are in two tables, %1$s and %2$s: the second was started before the move to the new names finished. Nothing was changed. Numbering may repeat numbers from the first table; contact support before issuing more documents.', 'bulcommerce' ),
					$old_docs,
					$new_docs
				),
				YEAR_IN_SECONDS
			);
			return;
		}
		foreach ( array( 'documents', 'sequences' ) as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . $new . '_' . $table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- an empty table of the plugin's own, replaced by the one that holds its documents.
		}
	}

	/** @return string|null Table engine problem description, or null when fine. */
	public static function engine_problem(): ?string {
		global $wpdb;
		foreach ( array( self::documents_table(), self::sequences_table() ) as $table ) {
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
			if ( null === $engine ) {
				return sprintf( 'Table %s is missing.', $table );
			}
			if ( 'innodb' !== strtolower( (string) $engine ) ) {
				return sprintf( 'Table %1$s uses the %2$s engine; transactional numbering requires InnoDB.', $table, $engine );
			}
		}
		return null;
	}
}
