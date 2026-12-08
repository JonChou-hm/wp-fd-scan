<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Woo;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Admin\AdminPage;
use Tablewright\DatabaseManager\DbStats;
use Tablewright\DatabaseManager\Modules\Module;

/**
 * WooCommerce orders: how many there are, by status and age, and how much room the order tables take.
 * Read only. Everything goes through WooCommerce's own order functions, so it works with custom order tables
 * and with orders stored as posts. Order cleaning is added to this module later.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Sizes come from information_schema and are cached for ten minutes.

final class WooOrders implements Module {
	public const CACHE = 'tablewright_dm_woo_stats';

	public function id(): string {
		return 'woo-orders';
	}

	public function available(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) && function_exists( 'wc_get_order_statuses' );
	}

	public function boot(): void {
		add_action( 'admin_post_tablewright_dm_woo', array( self::class, 'handle' ) );
		add_action( 'admin_post_tablewright_dm_woo_csv', array( self::class, 'handleCsv' ) );
		add_filter( 'tablewright_dm_findings', array( self::class, 'findings' ) );
	}

	/**
	 * Adds this module's findings to the Overview list.
	 *
	 * @param mixed $items
	 * @return array<int,mixed>
	 */
	public static function findings( $items ): array {
		$items   = is_array( $items ) ? $items : array();
		$expired = 0;
		foreach ( SessionCleaner::stats() as $s ) {
			$expired += $s['expired'];
		}
		if ( $expired > 0 ) {
			$items[] = array(
				'id'     => 'woo-sessions',
				'level'  => 'recommended',
				'safety' => 'unsafe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Expired customer sessions and rate limits: %s', 'tablewright-database-manager' ), number_format_i18n( $expired ) ),
				'detail' => __( 'WooCommerce no longer uses them. They are deleted, not moved to a trash.', 'tablewright-database-manager' ),
				'page'   => 'woo',
			);
		}
		$stale = OrderCleaner::previewTrash();
		if ( $stale['total'] > 0 ) {
			$items[] = array(
				'id'     => 'woo-stale-orders',
				'level'  => 'optional',
				'safety' => 'safe',
				/* translators: %s: count */
				'title'  => sprintf( __( 'Stale WooCommerce orders: %s', 'tablewright-database-manager' ), number_format_i18n( $stale['total'] ) ),
				'detail' => __( 'Old drafts, failed, cancelled and pending orders. They go to the WooCommerce trash first, so you can restore them.', 'tablewright-database-manager' ),
				'page'   => 'woo',
			);
		}
		return $items;
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** Saves the choices, or does one cleaning step. POST with a nonce, administrators only. */
	public static function handle(): void {
		AdminPage::authorize( 'tablewright_dm_woo' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$typed    = isset( $_POST['typed'] ) ? sanitize_text_field( wp_unslash( $_POST['typed'] ) ) : '';
		$kinds    = array();
		foreach ( array_keys( Rules::KINDS ) as $name ) {
			$kinds[ $name ] = array(
				'on'   => isset( $_POST['kinds'][ $name ]['on'] ),
				'days' => isset( $_POST['kinds'][ $name ]['days'] ) ? absint( wp_unslash( $_POST['kinds'][ $name ]['days'] ) ) : 0,
			);
		}
		$trashDays = isset( $_POST['trash_days'] ) ? absint( wp_unslash( $_POST['trash_days'] ) ) : 0;
		$autoOn    = isset( $_POST['auto_on'] ); // An unchecked box is not sent, so a missing field means off.
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! ( new self() )->available() ) {
			AdminPage::redirect( 'woo_off' );
		}
		switch ( $do ) {
			case 'save':
				OrderCleaner::saveChoices(
					array(
						'kinds'      => $kinds,
						'trash_days' => $trashDays,
					)
				);
				AdminPage::redirect( 'woo_saved' );
				break;
			case 'auto':
				AutoOrders::save( $autoOn );
				AdminPage::redirect( 'woo_auto_saved' );
				break;
			case 'trash':
				AdminPage::redirect( OrderCleaner::trash( $expected )['ok'] ? 'woo_done' : 'woo_changed' );
				break;
			case 'purge':
				if ( Rules::confirmWord() !== $typed ) {
					AdminPage::redirect( 'woo_confirm' );
				}
				AdminPage::redirect( OrderCleaner::purge( $expected )['ok'] ? 'woo_done' : 'woo_changed' );
				break;
			case 'sessions':
				SessionCleaner::apply();
				AdminPage::redirect( 'woo_done' );
				break;
			case 'orphans':
				AdminPage::redirect( OrderCleaner::deleteOrphans( $expected )['ok'] ? 'woo_done' : 'woo_changed' );
				break;
		}
		AdminPage::redirect( 'not_allowed' );
	}

	/** The list of orders a purge would delete, as a CSV download. No customer data. */
	public static function handleCsv(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'That has to be sent as a form.', 'tablewright-database-manager' ), '', array( 'response' => 405 ) );
		}
		AdminPage::authorize( 'tablewright_dm_woo_csv' );
		if ( ! ( new self() )->available() ) {
			AdminPage::redirect( 'woo_off' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="tablewright-trashed-orders-' . gmdate( 'Ymd' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		OrderCleaner::csv(
			static function ( string $chunk ): void {
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A download, not a page.
			}
		);
		exit;
	}

	/** The admin section. Everything is escaped. */
	public static function draw(): void {
		$c = OrderCleaner::choices();
		echo '<h2>' . esc_html__( 'WooCommerce stale order cleaning', 'tablewright-database-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Stale orders are orders that never turned into a sale and have sat there for a while: abandoned checkout drafts, failed orders, cancelled orders and pending payment orders. This section only ever touches those. Completed, processing, on-hold and refunded orders are your sales record and are never offered. An order that was ever paid, has a refund or belongs to a subscription is skipped. Stale orders go to the WooCommerce trash first, so you can restore them from WooCommerce, Orders, Trash.', 'tablewright-database-manager' ) . '</p>';
		$labels = array(
			'draft'     => __( 'Checkout drafts older than', 'tablewright-database-manager' ),
			'failed'    => __( 'Failed orders older than', 'tablewright-database-manager' ),
			'cancelled' => __( 'Cancelled orders older than', 'tablewright-database-manager' ),
			'pending'   => __( 'Pending payment orders older than', 'tablewright-database-manager' ),
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_woo' );
		echo '<input type="hidden" name="action" value="tablewright_dm_woo"><input type="hidden" name="do" value="save"><table class="form-table" role="presentation"><tbody>';
		foreach ( Rules::KINDS as $name => $k ) {
			echo '<tr><th scope="row">' . esc_html( ucfirst( $name ) ) . '</th><td><label><input type="checkbox" name="kinds[' . esc_attr( $name ) . '][on]" value="1"' . checked( $c['kinds'][ $name ]['on'], true, false ) . '> ' . esc_html( $labels[ $name ] ) . '</label> <input type="number" name="kinds[' . esc_attr( $name ) . '][days]" min="' . (int) $k['min'] . '" max="' . (int) Rules::MAX_DAYS . '" value="' . (int) $c['kinds'][ $name ]['days'] . '" class="small-text" aria-label="' . esc_attr( sprintf( /* translators: %s: order kind */ __( 'Days for %s', 'tablewright-database-manager' ), $name ) ) . '"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . ' <span class="description">' . esc_html( sprintf( /* translators: %d: minimum days */ __( '(at least %d)', 'tablewright-database-manager' ), $k['min'] ) ) . '</span></td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Trash', 'tablewright-database-manager' ) . '</th><td><label for="tablewright-woo-trash-days">' . esc_html__( 'Delete the stale orders I moved to the trash, for good, after they have been there', 'tablewright-database-manager' ) . '</label> <input type="number" id="tablewright-woo-trash-days" name="trash_days" min="' . (int) Rules::TRASH_MIN_DAYS . '" max="' . (int) Rules::MAX_DAYS . '" value="' . (int) $c['trash_days'] . '" class="small-text"> ' . esc_html__( 'days', 'tablewright-database-manager' ) . '</td></tr>';
		echo '</tbody></table><p><button type="submit" class="button">' . esc_html__( 'Save and show preview', 'tablewright-database-manager' ) . '</button></p></form>';

		$p = OrderCleaner::previewTrash();
		echo '<h3>' . esc_html__( 'Step 1: move stale orders to the WooCommerce trash', 'tablewright-database-manager' ) . '</h3>';
		if ( 0 === $p['total'] ) {
			echo '<p>' . esc_html__( 'Nothing matches right now.', 'tablewright-database-manager' ) . '</p>';
		} else {
			echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Kind', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Orders', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'A few examples (order, date, total)', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
			foreach ( $p['kinds'] as $name => $row ) {
				$ex = array();
				foreach ( $row['sample'] as $o ) {
					$ex[] = '#' . $o['id'] . ' ' . $o['date'] . ' ' . $o['total'];
				}
				echo '<tr><td>' . esc_html( ucfirst( $name ) ) . ' (' . esc_html( sprintf( /* translators: %d: days */ __( 'over %d days', 'tablewright-database-manager' ), $row['days'] ) ) . ')</td><td>' . esc_html( number_format_i18n( $row['count'] ) ) . '</td><td>' . esc_html( implode( '; ', $ex ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p class="description">' . esc_html( sprintf( /* translators: %d: orders per click */ __( 'Up to %d orders are moved per click. Orders that were paid, have a refund or belong to a subscription are skipped and counted.', 'tablewright-database-manager' ), Rules::PER_CLICK ) ) . '</p>';
			self::form( 'trash', (int) $p['total'], sprintf( /* translators: %s: number of orders */ __( 'Move %s orders to the WooCommerce trash', 'tablewright-database-manager' ), number_format_i18n( $p['total'] ) ), 'button button-primary' );
		}

		self::autoBlock();

		$n = OrderCleaner::previewPurge();
		echo '<h3>' . esc_html__( 'Step 2: delete the stale orders you moved, for good', 'tablewright-database-manager' ) . '</h3>';
		if ( 0 === $n ) {
			echo '<p>' . esc_html( sprintf( /* translators: %d: days */ __( 'None of the stale orders moved to the WooCommerce trash by this plugin have been there for %d days or more.', 'tablewright-database-manager' ), $c['trash_days'] ) ) . '</p>';
		} else {
			echo '<p>' . esc_html( sprintf( /* translators: 1: orders 2: days */ __( '%1$s stale orders that this plugin moved to the WooCommerce trash have been there for %2$d days or more. Deleting them for good can not be undone. Orders you trashed yourself are not included. Download the list first if you want to keep a record. It has order numbers, dates and totals, and no customer details.', 'tablewright-database-manager' ), number_format_i18n( $n ), $c['trash_days'] ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
			wp_nonce_field( 'tablewright_dm_woo_csv' );
			echo '<input type="hidden" name="action" value="tablewright_dm_woo_csv"><button type="submit" class="button">' . esc_html__( 'Download the list (CSV)', 'tablewright-database-manager' ) . '</button></form>';
			self::form( 'purge', $n, sprintf( /* translators: %s: number of orders */ __( 'Delete %s orders for good', 'tablewright-database-manager' ), number_format_i18n( $n ) ), 'button', Rules::confirmWord() );
		}

		$o = OrderCleaner::previewOrphans();
		echo '<h3>' . esc_html__( 'Leftovers of orders that no longer exist', 'tablewright-database-manager' ) . '</h3>';
		if ( ! $o ) {
			echo '<p>' . esc_html__( 'None found.', 'tablewright-database-manager' ) . '</p>';
		} else {
			$parts = array();
			foreach ( $o as $label => $count ) {
				$parts[] = number_format_i18n( $count ) . ' ' . $label;
			}
			echo '<p>' . esc_html( implode( ', ', $parts ) ) . '. ' . esc_html__( 'These rows point at an order that is gone. Up to 2,000 of each kind are removed per click.', 'tablewright-database-manager' ) . '</p>';
			self::form( 'orphans', (int) array_sum( $o ), __( 'Delete these leftovers', 'tablewright-database-manager' ) );
		}

		$ses = SessionCleaner::stats();
		if ( $ses ) {
			echo '<h3>' . esc_html__( 'Expired customer sessions and rate limits', 'tablewright-database-manager' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Table', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Rows', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Expired', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
			$expired = 0;
			foreach ( $ses as $s ) {
				$expired += $s['expired'];
				echo '<tr><td>' . esc_html( $s['label'] ) . ' (<code>' . esc_html( $s['table'] ) . '</code>)</td><td>' . esc_html( number_format_i18n( $s['rows'] ) ) . '</td><td>' . esc_html( number_format_i18n( $s['expired'] ) ) . '</td><td>' . esc_html( (string) size_format( $s['bytes'], 1 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $expired > 0 ) {
				echo '<p class="description">' . esc_html( sprintf( /* translators: %d: rows per click */ __( 'WooCommerce clears these by itself. If it has fallen behind, this removes rows whose own expiry time has passed, up to %d per click. A cart that is still live is never touched.', 'tablewright-database-manager' ), SessionCleaner::PER_CLICK ) ) . '</p>';
				self::form( 'sessions', $expired, sprintf( /* translators: %s: number of rows */ __( 'Delete %s expired rows', 'tablewright-database-manager' ), number_format_i18n( $expired ) ) );
			}
		}

		$last = get_option( OrderCleaner::LAST );
		if ( is_array( $last ) && ! empty( $last['time'] ) ) {
			echo '<p><small>' . esc_html( sprintf( /* translators: 1: time 2: what 3: number done 4: number skipped */ __( 'Last run %1$s: %2$s %3$s orders, skipped %4$s.', 'tablewright-database-manager' ), wp_date( 'Y-m-d H:i', (int) $last['time'] ), 'purge' === $last['what'] ? __( 'deleted for good', 'tablewright-database-manager' ) : __( 'moved to the trash', 'tablewright-database-manager' ), number_format_i18n( (int) $last['moved'] ), number_format_i18n( (int) $last['skipped'] ) ) ) . '</small></p>';
		}
	}

	/** The off-by-default daily run of step 1, with what it did last. */
	private static function autoBlock(): void {
		$on = AutoOrders::on();
		echo '<h3>' . esc_html__( 'Run step 1 by itself each day', 'tablewright-database-manager' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tablewright_dm_woo' );
		echo '<input type="hidden" name="action" value="tablewright_dm_woo"><input type="hidden" name="do" value="auto">';
		echo '<p><label><input type="checkbox" name="auto_on" value="1"' . checked( $on, true, false ) . '> ' . esc_html__( 'Move stale orders to the WooCommerce trash once a day', 'tablewright-database-manager' ) . '</label> <button type="submit" class="button">' . esc_html__( 'Save', 'tablewright-database-manager' ) . '</button></p>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: 1: orders per run 2: limit */ __( 'Off by default. It uses the kinds and ages above and the same skips, so paid, refunded and subscription orders are left alone. It moves at most %1$d orders a day (or what fits in about 20 seconds) to the WooCommerce trash, where you can restore them. An order you restore is left alone from then on. It stops and tells you if more than %2$s are waiting or the number jumps. Deleting for good is never automatic.', 'tablewright-database-manager' ), AutoOrders::CAP, number_format_i18n( AutoOrders::BREAKER_MAX ) ) ) . '</p></form>';
		$s = AutoOrders::state();
		if ( $s['time'] > 0 ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: 1: date and time 2: moved 3: total moved */ __( 'Last automatic run %1$s: %2$s orders moved. %3$s moved automatically so far.', 'tablewright-database-manager' ), wp_date( 'Y-m-d H:i', $s['time'] ), number_format_i18n( $s['moved'] ), number_format_i18n( $s['total'] ) ) ) . '</p>';
		}
		if ( $on && $s['held'] > 0 ) {
			echo '<p class="notice notice-warning inline" style="padding:6px 10px">' . esc_html( sprintf( /* translators: %s: number of orders */ __( 'The automatic run is holding back: %s stale orders is more than the safety limit allows. Check the preview above and use step 1 by hand.', 'tablewright-database-manager' ), number_format_i18n( $s['held'] ) ) ) . '</p>';
		}
	}

	private static function form( string $step, int $expected, string $label, string $css = 'button', string $typedWord = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 0">';
		wp_nonce_field( 'tablewright_dm_woo' );
		echo '<input type="hidden" name="action" value="tablewright_dm_woo"><input type="hidden" name="do" value="' . esc_attr( $step ) . '"><input type="hidden" name="expected" value="' . (int) $expected . '">';
		if ( '' !== $typedWord ) {
			echo '<label><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'tablewright-database-manager' ), $typedWord ) ) . '</span><input type="text" name="typed" autocomplete="off" placeholder="' . esc_attr( $typedWord ) . '" style="width:8em"></label> ';
		}
		echo '<button type="submit" class="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		return self::format( self::collect() );
	}

	/**
	 * The numbers, cached for ten minutes. Counts use WooCommerce's order query, never raw SQL on order data.
	 *
	 * @return array{storage:string,sync:bool,statuses:array<string,int>,total:int,older90:int,older365:int,tables:array<string,int>}
	 */
	public static function collect( bool $fresh = false ): array {
		$cached = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$statuses = array();
		$names    = array_merge( array_keys( wc_get_order_statuses() ), array( 'trash', 'checkout-draft' ) );
		foreach ( array_unique( $names ) as $status ) {
			$n = self::count( array( 'status' => $status ) );
			if ( $n > 0 ) {
				$statuses[ preg_replace( '/^wc-/', '', $status ) ] = $n;
			}
		}
		$data = array(
			'storage'  => self::usesCustomTables() ? 'tables' : 'posts',
			'sync'     => 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' ),
			'statuses' => $statuses,
			'total'    => array_sum( $statuses ),
			'older90'  => self::count( array( 'date_created' => '<' . ( time() - 90 * DAY_IN_SECONDS ) ) ),
			'older365' => self::count( array( 'date_created' => '<' . ( time() - 365 * DAY_IN_SECONDS ) ) ),
			'tables'   => self::tableSizes(),
			'sessions' => SessionCleaner::stats(),
		);
		set_transient( self::CACHE, $data, 10 * MINUTE_IN_SECONDS );
		return $data;
	}

	public static function usesCustomTables(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/** @return list<string> Statuses of orders that are really in play: no trash, no checkout drafts. */
	public static function liveStatuses(): array {
		return array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft', 'wc-trash', 'trash', 'checkout-draft' ) ) );
	}

	/** @param array<string,mixed> $args */
	private static function count( array $args ): int {
		$res = wc_get_orders(
			$args + array(
				'type'     => 'shop_order',
				// Live orders only. 'any' means different things in different WooCommerce versions (older ones include checkout drafts).
				'status'   => self::liveStatuses(),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);
		return (int) ( $res->total ?? 0 );
	}

	/** @return array<string,int> Table name => bytes, for the order tables that exist. */
	private static function tableSizes(): array {
		global $wpdb;
		DbStats::fresh();
		$out = array();
		foreach ( array( 'wc_orders', 'wc_orders_meta', 'wc_order_addresses', 'wc_order_operational_data', 'woocommerce_order_items', 'woocommerce_order_itemmeta', 'wc_order_stats', 'wc_order_product_lookup', 'wc_order_tax_lookup', 'wc_order_coupon_lookup' ) as $short ) {
			$name = $wpdb->prefix . $short;
			$size = $wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $name ) );
			if ( null !== $size ) {
				$out[ $name ] = (int) $size;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $d
	 * @return list<array{label:string,value:string}>
	 */
	public static function format( array $d ): array {
		$rows = array();
		$how  = 'tables' === $d['storage'] ? __( 'in the custom order tables', 'tablewright-database-manager' ) : __( 'as posts', 'tablewright-database-manager' );
		if ( 'tables' === $d['storage'] ) {
			$how .= ' ' . ( $d['sync'] ? __( '(also kept in sync with posts)', 'tablewright-database-manager' ) : __( '(not synced with posts)', 'tablewright-database-manager' ) );
		}
		$rows[] = array(
			'label' => __( 'WooCommerce orders', 'tablewright-database-manager' ),
			'value' => number_format_i18n( (int) $d['total'] ) . ', ' . $how,
		);
		if ( $d['statuses'] ) {
			$parts = array();
			foreach ( $d['statuses'] as $status => $n ) {
				$parts[] = $status . ' ' . number_format_i18n( (int) $n );
			}
			$rows[] = array(
				'label' => __( 'Orders by status', 'tablewright-database-manager' ),
				'value' => implode( ', ', $parts ),
			);
		}
		$rows[] = array(
			'label' => __( 'Orders older than 90 days and than a year (not counting trash and drafts)', 'tablewright-database-manager' ),
			'value' => number_format_i18n( (int) $d['older90'] ) . ' / ' . number_format_i18n( (int) $d['older365'] ),
		);
		if ( $d['tables'] ) {
			arsort( $d['tables'] );
			$rows[] = array(
				'label' => __( 'WooCommerce order tables', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: total size 2: number of tables 3: biggest table 4: its size */ __( '%1$s in %2$d tables. The biggest is %3$s (%4$s).', 'tablewright-database-manager' ), (string) size_format( (int) array_sum( $d['tables'] ), 1 ), count( $d['tables'] ), (string) array_key_first( $d['tables'] ), (string) size_format( (int) reset( $d['tables'] ), 1 ) ),
			);
		}
		foreach ( (array) ( $d['sessions'] ?? array() ) as $s ) {
			$rows[] = array(
				'label' => $s['label'],
				'value' => sprintf( /* translators: 1: rows 2: size 3: expired rows */ __( '%1$s rows (%2$s), %3$s expired', 'tablewright-database-manager' ), number_format_i18n( (int) $s['rows'] ), (string) size_format( (int) $s['bytes'], 1 ), number_format_i18n( (int) $s['expired'] ) ),
			);
		}
		return $rows;
	}
}
