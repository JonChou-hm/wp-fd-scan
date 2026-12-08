<?php
/**
 * Figures for the dashboard: what needs attention, recent orders by status and
 * courier, documents issued this month and how far the setup is.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Company\EikValidator;
use BulCommerce\Compliance\LawChecks;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentService;
use BulCommerce\FluentCart\Attention;
use BulCommerce\Install\Schema;
use BulCommerce\Nra\AuditSettings;
use BulCommerce\Settings;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Support\Alerts;

final class DashboardData {

	/** Orders looked at for the recent figures (newest first). */
	private const RECENT_LIMIT = 500;

	public const GENERATION = 'bulcom_dash_generation';

	private DocumentRepository $repository;

	public function __construct( ?DocumentRepository $repository = null ) {
		$this->repository = $repository ?? new DocumentRepository();
	}

	/**
	 * @return array<int,array{key:string,count:int,label:string,url:string,items?:string[]}> only items with a count
	 */
	/**
	 * What needs the merchant's attention, kept for a few minutes: working it out looks through
	 * the recent orders, and the dashboard is opened far more often than orders change.
	 * "Refresh" on the dashboard and any change of settings start it afresh.
	 */
	public function attention(): array {
		return self::cached( 'attention', fn() => $this->compute_attention() );
	}

	/** Forget the kept figures ("Refresh", saved settings, new courier lists): in every language. */
	public static function forget(): void {
		update_option( self::GENERATION, (int) get_option( self::GENERATION, 0 ) + 1, false );
	}

	/** Saving the plugin's settings or a courier's changes what needs attention. */
	public static function forget_on_settings(): void {
		$changed = static function ( $name ): void {
			$name = (string) $name;
			if ( in_array( $name, array( 'bulcom_settings', 'bulcom_nra', 'bulcom_fiscal', 'bulcom_accountant' ), true ) || str_starts_with( $name, 'bulcom_courier_' ) ) {
				self::forget();
			}
		};
		add_action( 'added_option', $changed );
		add_action( 'updated_option', $changed );
	}

	private static function key( string $what ): string {
		// The labels are translated when worked out: one copy per language.
		return 'bulcom_dash_' . $what . '_' . md5( get_current_blog_id() . '|' . Settings::cache_version() . '|' . (int) get_option( self::GENERATION, 0 ) . '|' . determine_locale() );
	}

	private static function cached( string $what, callable $compute ): array {
		$cached = get_transient( self::key( $what ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$value = (array) $compute();
		set_transient( self::key( $what ), $value, 5 * MINUTE_IN_SECONDS );
		return $value;
	}

	private function compute_attention(): array {
		$items = array();
		$add   = static function ( string $key, int $count, string $label, string $url, array $examples = array() ) use ( &$items ): void {
			if ( $count > 0 ) {
				$items[] = array(
					'key'   => $key,
					'count' => $count,
					'label' => $label,
					'url'   => $url,
					'items' => $examples,
				);
			}
		};

		$add( 'alerts', count( Alerts::visible() ), __( 'Unresolved alerts (shown at the top of the admin screens)', 'bulcommerce' ), '' );

		// The setup checklist itself lives on the Help screen; what is still missing belongs on this
		// one, because a shop set up halfway is a thing that needs attention like any other.
		$setup = $this->setup();
		$add(
			'setup',
			count( $setup ) - count( array_filter( $setup ) ),
			__( 'Steps of the setup that are still missing - the list is on the Help screen', 'bulcommerce' ),
			AdminApp::url( HelpPage::SLUG )
		);

		// Both shops, where the shop sells through both: the plugin records these three on a FluentCart
		// order through the same service it records them on a WooCommerce one, so a list that read only
		// WooCommerce orders was quietly saying "nothing to see" about half the parcels and half the
		// undocumented sales. The order numbers of the two shops are one numbering, so one line each.
		$uncertain = array_merge( $this->orders_with_meta( WaybillService::UNCERTAIN_META ), Attention::orders_with_meta( WaybillService::UNCERTAIN_META ) );
		$add( 'uncertain', count( $uncertain ), __( 'Waybill creations that ended without a clear answer - check the courier before creating another', 'bulcommerce' ), $this->orders_url(), $uncertain );

		$blocked = array_merge( $this->orders_with_meta( DocumentService::BLOCKED_REFUNDS_META ), Attention::orders_with_meta( DocumentService::BLOCKED_REFUNDS_META ) );
		$add( 'blocked_refunds', count( $blocked ), __( 'Refunds waiting for a VAT rate choice before their credit note can be issued', 'bulcommerce' ), $this->orders_url(), $blocked );

		$missing = array_merge( $this->recent_without_document(), $this->fluent_without_document() );
		$add( 'no_document', count( $missing ), __( 'Paid or completed orders of the last 30 days without an invoice or sales document', 'bulcommerce' ), $this->orders_url(), $missing );

		foreach ( CourierProfiles::enabled() as $profile ) {
			if ( ! $profile->ready() || ( ! $profile->uses_wc_address() && $profile->nomenclature()->last_fatal() ) ) {
				$add( 'courier_' . $profile->id(), 1, sprintf( /* translators: %s: courier */ __( '%s is enabled but not ready (credentials or localities missing)', 'bulcommerce' ), $profile->name() ), admin_url( 'admin.php?page=' . \BulCommerce\Shipping\Admin\CourierSettingsPage::SLUG . '&tab=' . $profile->id() ) );
			}
		}
		// Duties of the two acts a shop is inspected against that are seen to be unmet. Only the ones
		// the plugin can actually see: what it cannot see is never counted against the shop here.
		$unmet = LawChecks::missing_count();
		$add( 'law', $unmet, __( 'Requirements of the Electronic Commerce Act and the Consumer Protection Act that are not met', 'bulcommerce' ), AdminApp::url( HelpPage::SLUG ) . '#law' );

		$engine = Schema::engine_problem();
		if ( $engine ) {
			$add( 'engine', 1, $engine, '' );
		}
		return $items;
	}

	/** @return array<string,array{count:int,gross_minor:int}> issued this month, by document type */
	public function documents_this_month(): array {
		global $wpdb;
		$from = current_datetime()->format( 'Y-m-01 00:00:00' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT doc_type, COUNT(*) AS n, COALESCE(SUM(gross_minor), 0) AS gross FROM ' . Schema::documents_table() . ' WHERE issued_at >= %s GROUP BY doc_type', $from ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['doc_type'] ] = array(
				'count'       => (int) $row['n'],
				'gross_minor' => (int) $row['gross'],
			);
		}
		return $out;
	}

	/** @return array<string,bool> setup checklist */
	public function setup(): array {
		$seller = '' !== Settings::get( 'seller_name' ) && EikValidator::is_valid( Settings::get( 'seller_eik' ) ) && '' !== Settings::get( 'seller_address' );
		return array(
			'seller'    => $seller,
			'vat'       => ! Settings::vat_registered() || '' !== Settings::get( 'seller_vat_number' ),
			'documents' => 'manual' !== Settings::get( 'issue_on_status' ) || 'manual' !== \BulCommerce\Documents\Automation::trigger_for( \BulCommerce\Documents\DocumentType::RECEIPT ),
			'couriers'  => (bool) CourierProfiles::enabled(),
			'nra'       => '' !== AuditSettings::all()['e_shop_n'],
		);
	}

	/** @return string[] order numbers */
	private function orders_with_meta( string $key ): array {
		// Every figure below is read off WooCommerce orders. A shop without WooCommerce has none of
		// them, and an empty answer is the truthful one: its own orders live in its own shop's screens.
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 50,
				'type'       => 'shop_order',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => $key,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$out = array();
		foreach ( $orders as $order ) {
			$value = $order->get_meta( $key );
			if ( '' !== $value && array() !== $value && null !== $value ) {
				$out[] = (string) $order->get_order_number();
			}
		}
		return $out;
	}

	/** @return string[] order numbers */
	private function recent_without_document(): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		if ( Settings::INDIVIDUALS_NONE === Settings::get( 'individuals_document' ) ) {
			return array(); // individuals get no document by design; companies are checked on their orders
		}
		$ids     = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'processing', 'completed' ),
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
				'limit'        => self::RECENT_LIMIT,
				'return'       => 'ids',
			)
		);
		// One query for which of them already have a document, instead of one per order.
		$documented = $this->repository->orders_with_sale_records( array_map( 'intval', $ids ) );
		$missing    = array();
		foreach ( $ids as $id ) {
			if ( isset( $documented[ (int) $id ] ) ) {
				continue;
			}
			$order = wc_get_order( $id );
			if ( $order && ( $order->is_paid() || $order->has_status( 'completed' ) ) && (float) $order->get_total() > 0 ) {
				$missing[] = (string) $order->get_order_number();
			}
		}
		return $missing;
	}

	/**
	 * The FluentCart orders of the last 30 days with no document, when individuals are documented at all.
	 *
	 * @return string[] order numbers
	 */
	private function fluent_without_document(): array {
		if ( Settings::INDIVIDUALS_NONE === Settings::get( 'individuals_document' ) ) {
			return array(); // individuals get no document by design; companies are checked on their orders
		}
		return Attention::recent_without_document( $this->repository );
	}

	private function orders_url(): string {
		// A shop without WooCommerce has no WooCommerce orders screen to send anyone to, and a line that
		// leads to "page not found" is worse than one that leads nowhere: its orders are FluentCart's.
		if ( ! \BulCommerce\Store::has_woo() ) {
			return \BulCommerce\Store::has_fluent() ? admin_url( 'admin.php?page=fluent-cart#/orders' ) : '';
		}
		$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		return admin_url( $hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' );
	}
}
