<?php
/**
 * "Delivery" column in the WooCommerce orders list: the courier, office or
 * address, the waybill with its status – or what stops one from being
 * created – and the document issued for the order, so the two things a
 * merchant looks for on a shipped order are in one place. Works with both
 * order storages (HPOS and posts).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Documents\Viewer;
use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\WaybillService;

final class OrdersColumn {

	public const COLUMN = 'bulcom_delivery';

	/** @var array<int,\BulCommerce\Documents\Document[]> Per-request cache of each order's documents, warmed in one query per list screen. */
	private static array $doc_cache = array();

	public function register(): void {
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'styles' ) );
	}

	/** @param array<string,string> $columns */
	public function columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out[ self::COLUMN ] = __( 'Delivery', 'bulcommerce' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Delivery', 'bulcommerce' );
		}
		return $out;
	}

	/**
	 * @param string              $column
	 * @param \WC_Order|int|mixed $order order (HPOS) or post ID
	 */
	public function render( $column, $order ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		self::prime_from_list();
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		echo wp_kses_post( self::cell( $order ) );
		echo \BulCommerce\Admin\CustomerInsight::list_pill( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_html/esc_attr only.
	}

	public static function cell( \WC_Order $order ): string {
		$delivery = Delivery::from_order( $order );
		$waybill  = WaybillService::active( $order );
		$document = self::document( $order );
		if ( ! $delivery && ! $waybill ) {
			$names = array_map( static fn( $item ) => $item->get_name(), array_values( $order->get_items( 'shipping' ) ) );
			$what  = $names ? '<span class="bulcom-oc__plain">' . esc_html( implode( ', ', $names ) ) . '</span>' : '<span class="bulcom-oc__muted">-</span>';
			return '' === $document ? $what : '<span class="bulcom-oc">' . $what . $document . '</span>';
		}
		$courier = $delivery ? $delivery->courier : $waybill->courier;
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		$name    = $profile ? $profile->name() : $courier;

		$html  = '<span class="bulcom-oc">';
		$html .= '<span class="bulcom-oc__courier">' . CourierBrand::logo_html( $courier, $name ) . '<span class="bulcom-oc__name">' . esc_html( $name ) . '</span></span>';
		if ( $delivery ) {
			$type  = ShipmentRequest::TO_OFFICE === $delivery->type ? __( 'office', 'bulcommerce' ) : __( 'address', 'bulcommerce' );
			$html .= '<span class="bulcom-oc__where">' . esc_html( $type . ' · ' . $delivery->summary() ) . '</span>';
		}
		if ( $waybill ) {
			$state  = $waybill->status ? $waybill->status->state : '';
			$tone   = match ( $state ) {
				TrackingStatus::DELIVERED => 'green',
				TrackingStatus::PROBLEM, TrackingStatus::RETURNING, TrackingStatus::RETURNED, TrackingStatus::CANCELLED => 'red',
				default => 'blue',
			};
			$status = $waybill->status && '' !== $waybill->status->courier_text ? ' · ' . $waybill->status->courier_text : '';
			$html  .= '<span class="bulcom-oc__waybill bulcom-oc__waybill--' . $tone . '">' . esc_html( sprintf( /* translators: %s: waybill number */ __( 'Waybill %s', 'bulcommerce' ), $waybill->number ) . $status ) . '</span>';
		} elseif ( WaybillService::uncertain( $order ) ) {
			$html .= '<span class="bulcom-oc__warn">' . esc_html__( 'Waybill attempt unclear - check', 'bulcommerce' ) . '</span>';
		} elseif ( '' === trim( $order->get_billing_phone() ?: $order->get_shipping_phone() ) ) {
			$html .= '<span class="bulcom-oc__warn">' . esc_html__( 'No phone - add one to create the waybill', 'bulcommerce' ) . '</span>';
		} else {
			$html .= '<span class="bulcom-oc__muted">' . esc_html__( 'No waybill yet', 'bulcommerce' ) . '</span>';
		}
		return $html . $document . '</span>';
	}

	/**
	 * The document issued for the order: the invoice or sales document if there is
	 * one, otherwise a proforma, with how many credit notes followed it.
	 */
	private static function document( \WC_Order $order ): string {
		$documents = self::documents( $order->get_id() );
		if ( ! $documents ) {
			return '';
		}
		$sales = array_values( array_filter( $documents, static fn( $d ) => DocumentType::is_sale_record( $d->type ) ) );
		$shown = $sales ? end( $sales ) : null;
		if ( ! $shown ) {
			$others = array_values( array_filter( $documents, static fn( $d ) => DocumentType::PROFORMA === $d->type ) );
			$shown  = $others ? end( $others ) : null;
		}
		if ( ! $shown ) {
			return '';
		}
		$credits = count( array_filter( $documents, static fn( $d ) => DocumentType::CREDIT_NOTE === $d->type ) );
		$text    = DocumentType::short_label( $shown->type ) . ' № ' . $shown->formatted_number();
		if ( $credits ) {
			/* translators: %d: credit notes */
			$text .= ' · ' . sprintf( _n( '%d credit note', '%d credit notes', $credits, 'bulcommerce' ), $credits );
		}
		return sprintf(
			'<a class="bulcom-oc__doc%1$s" href="%2$s" target="_blank" rel="noopener" title="%3$s">%4$s</a>',
			$credits ? ' bulcom-oc__doc--credited' : '',
			esc_url( Viewer::admin_url( $shown ) ),
			esc_attr__( 'Open the document', 'bulcommerce' ),
			esc_html( $text )
		);
	}

	/**
	 * Documents of an order, read once per order for the whole list.
	 *
	 * @return \BulCommerce\Documents\Document[]
	 */
	private static function documents( int $order_id ): array {
		if ( ! isset( self::$doc_cache[ $order_id ] ) ) {
			self::$doc_cache[ $order_id ] = ( new DocumentRepository() )->for_order( $order_id );
		}
		return self::$doc_cache[ $order_id ];
	}

	/**
	 * Warm the document cache for every order on the current list screen in a single query, so the column
	 * does not run one query per row. Best-effort: when the list table or its items cannot be read, each
	 * row simply falls back to its own (indexed) query. Runs once per request.
	 */
	private static function prime_from_list(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		// Legacy posts list sets the global; HPOS keeps its list table in the WooCommerce container.
		$table = $GLOBALS['wp_list_table'] ?? null;
		$hpos  = '\Automattic\WooCommerce\Internal\Admin\Orders\ListTable';
		if ( ( ! is_object( $table ) || ! isset( $table->items ) ) && function_exists( 'wc_get_container' ) && class_exists( $hpos ) ) {
			try {
				$table = wc_get_container()->get( $hpos );
			} catch ( \Throwable $e ) {
				return; // no list table to read; each row falls back to its own query
			}
		}
		$items = is_object( $table ) && isset( $table->items ) && is_array( $table->items ) ? $table->items : array();
		$ids   = array();
		foreach ( $items as $item ) {
			if ( $item instanceof \WC_Order ) {
				$ids[] = $item->get_id();
			} elseif ( $item instanceof \WP_Post ) {
				$ids[] = (int) $item->ID;
			} elseif ( is_numeric( $item ) ) {
				$ids[] = (int) $item;
			}
		}
		$ids = array_values( array_diff( array_unique( array_filter( $ids ) ), array_keys( self::$doc_cache ) ) );
		if ( ! $ids ) {
			return;
		}
		foreach ( ( new DocumentRepository() )->for_orders( $ids ) as $order_id => $docs ) {
			self::$doc_cache[ (int) $order_id ] = $docs;
		}
	}

	public function styles(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
			return;
		}
		wp_register_style( 'bulcom-orders-column', false, array(), BULCOMMERCE_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'bulcom-orders-column' );
		wp_add_inline_style(
			'bulcom-orders-column',
			'.column-' . esc_attr( self::COLUMN ) . '{width:22%}'
			. '.bulcom-oc{display:flex;flex-direction:column;gap:3px;line-height:1.35}'
			. '.bulcom-oc__courier{display:flex;align-items:center;gap:6px;font-weight:600}'
			. '.bulcom-oc .bulcom-logo--image{height:16px;width:auto;max-width:64px;object-fit:contain}'
			. '.bulcom-oc .bulcom-logo--text{font-weight:800;font-size:11px;letter-spacing:.02em}'
			. '.bulcom-oc .bulcom-logo--text+.bulcom-oc__name{display:none}'
			. '.bulcom-oc__where{color:#50575e;font-size:12px}'
			. '.bulcom-oc__waybill{align-self:flex-start;padding:1px 6px;border-radius:3px;font-size:12px;background:#e5f0fa;color:#135e96}'
			. '.bulcom-oc__waybill--green{background:#e6f4ea;color:#1e6b34}'
			. '.bulcom-oc__waybill--red{background:#fbeaea;color:#8a2424}'
			. '.bulcom-oc__doc{align-self:flex-start;padding:1px 6px;border-radius:3px;font-size:12px;background:#f0f0f1;color:#2c3338;text-decoration:none}'
			. '.bulcom-oc__doc:hover,.bulcom-oc__doc:focus{background:#e5f0fa;color:#135e96}'
			. '.bulcom-oc__doc--credited{background:#fcf3e3;color:#7a4a08}'
			. '.bulcom-oc__warn{color:#b32d2e;font-size:12px}'
			. '.bulcom-oc__muted,.bulcom-oc__plain{color:#646970;font-size:12px}'
			. \BulCommerce\Admin\CustomerInsight::list_css()
		);
		if ( \BulCommerce\Admin\CustomerInsight::in_list() ) {
			wp_register_script( 'bulcom-customer-insight', false, array(), BULCOMMERCE_VERSION, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_script( 'bulcom-customer-insight' );
			wp_add_inline_script( 'bulcom-customer-insight', \BulCommerce\Admin\CustomerInsight::list_js() );
		}
	}
}
