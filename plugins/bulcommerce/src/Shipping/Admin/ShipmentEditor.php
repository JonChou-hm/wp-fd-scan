<?php
/**
 * The shipment of a courier order, filled in automatically and editable before
 * the waybill is created: where parcels start and go, the parcel (type, count,
 * weight, size, description) and payment and services (cash on delivery,
 * declared value, who pays, inspection, partial delivery, invoice number).
 *
 * Shown as sections in the "Courier shipment" box; a short summary also sits
 * under the courier shipping line. The choices are stored on the order (the
 * delivery and `_bulcom_shipment_options`) and read when the waybill is created.
 * Once a waybill exists they are shown but locked.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Vat\Money;

final class ShipmentEditor {

	public const OPTIONS_META = '_bulcom_shipment_options';

	public const ACTION = 'bulcom_shipment_save';

	/** Item meta keys shown by the summary instead of WooCommerce's meta table. */
	public const LABEL_KEYS = array( 'Офис', 'Автомат', 'Адрес' );

	private const KEYS = array( 'origin_type', 'origin_office', 'weight', 'packs', 'shipment_type', 'packaging', 'length', 'width', 'height', 'compartment', 'description', 'cod', 'cod_base', 'declared', 'payer', 'inspection', 'partial', 'two_way', 'return_docs', 'invoice' );

	public function register(): void {
		add_action( 'woocommerce_before_order_itemmeta', array( $this, 'tidy_before_table' ), 10, 2 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'summary_block' ), 10, 2 );
		add_action( 'woocommerce_saved_order_items', array( $this, 'items_saved' ), 10, 1 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		// The pop-up is its own form, outside WooCommerce's order form.
		add_action( 'admin_footer', array( $this, 'footer_modal' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/** @return array<string,string> */
	public static function options( \WC_Order $order ): array {
		$stored = $order->get_meta( self::OPTIONS_META );
		$stored = is_array( $stored ) ? array_map( static fn( $v ) => is_scalar( $v ) ? (string) $v : '', $stored ) : array();
		return array_merge( array_fill_keys( self::KEYS, '' ), array_intersect_key( $stored, array_flip( self::KEYS ) ) );
	}

	public static function courier_item( \WC_Order $order ): ?\WC_Order_Item_Shipping {
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( str_starts_with( (string) $item->get_method_id(), 'bulcom_' ) ) {
				return $item;
			}
		}
		return null;
	}

	private static function profile_for( \WC_Order $order ): ?CourierProfile {
		$delivery = Delivery::from_order( $order );
		$item     = self::courier_item( $order );
		$courier  = $delivery ? $delivery->courier : ( $item ? ( (string) $item->get_meta( '_bulcom_courier' ) ?: ( preg_match( '/^bulcom_([a-z0-9]+)_/', (string) $item->get_method_id(), $m ) ? $m[1] : '' ) ) : '' );
		return CourierProfiles::all()[ $courier ] ?? null;
	}

	private static function order_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		return $screen && in_array( $screen->id, $ids, true );
	}

	public function assets(): void {
		if ( ! self::order_screen() ) {
			return;
		}
		// The searchable lists (offices, localities) come from the plugin's admin script.
		wp_enqueue_script( 'bulcom-admin', BULCOMMERCE_URL . 'assets/js/admin.js', array(), BULCOMMERCE_VERSION, true );
		// Labels for the name and method fields of a courier shipping line in WooCommerce's edit mode (also after the items reload).
		wp_add_inline_script(
			'bulcom-admin',
			'(function(){var t=' . wp_json_encode(
				array(
					'name'   => __( 'Name shown to the buyer', 'bulcommerce' ),
					'method' => __( 'Delivery method', 'bulcommerce' ),
				)
			) . ';function label(){document.querySelectorAll("#order_shipping_line_items tr.shipping").forEach(function(row){if(!row.querySelector(".bulcom-ship")){return;}[["input.shipping_method_name",t.name],["select.shipping_method",t.method]].forEach(function(p){var f=row.querySelector(".edit "+p[0]);if(f&&!(f.previousElementSibling&&f.previousElementSibling.classList.contains("bulcom-line-label"))){var l=document.createElement("span");l.className="bulcom-line-label";l.textContent=p[1];f.parentNode.insertBefore(l,f);}});});}label();var q=false;new MutationObserver(function(){if(q){return;}q=true;requestAnimationFrame(function(){q=false;label();});}).observe(document.body,{childList:true,subtree:true});})();'
		);
		wp_register_style( 'bulcom-shipment-editor', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-shipment-editor' );
		wp_add_inline_style(
			'bulcom-shipment-editor',
			'.bulcom-ship{margin:8px 0 4px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;max-width:640px}'
			. '.bulcom-ship__head{display:flex;align-items:center;gap:8px;margin-bottom:6px;font-weight:600}.bulcom-ship__head img{height:16px;width:auto}.bulcom-ship__note{margin-left:auto;font-weight:400;color:#64748b;font-size:12px}.bulcom-ship__head .button.bulcom-ship__note{margin-left:auto!important;color:#2271b1}'
			. '.bulcom-ship dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 14px;margin:0;font-size:12px}.bulcom-ship dt{color:#64748b}.bulcom-ship dd{margin:0;color:#1e293b}'
			// A courier shipping line: WooCommerce's raw meta table and "Add meta" give way to the plugin's block.
			. '#order_shipping_line_items tr.shipping:has(.bulcom-ship) table.display_meta,#order_shipping_line_items tr.shipping:has(.bulcom-ship) div.edit table.meta{display:none!important}'
			. '#order_shipping_line_items tr.shipping:has(.bulcom-ship) td.name>.view:first-child{font-weight:600;font-size:14px}'
			. '#order_shipping_line_items tr.shipping:has(.bulcom-ship) td.name .edit{max-width:640px}'
			. '#order_shipping_line_items tr.shipping:has(.bulcom-ship) td.name .edit input.shipping_method_name,#order_shipping_line_items tr.shipping:has(.bulcom-ship) td.name .edit select.shipping_method{display:block;width:100%;max-width:640px;min-height:36px;margin:2px 0 10px;padding:4px 10px;border:1px solid #cbd5e1;border-radius:8px;background-color:#fff}'
			. '.bulcom-line-label{display:block;margin:0;font-size:12px;font-weight:600;color:#475569}'
			. '.bulcom-shipm{position:fixed;inset:0;z-index:100050;display:flex;align-items:flex-start;justify-content:center;padding:48px 20px;background:rgba(15,23,42,.45);overflow:auto}'
			. '.bulcom-shipm[hidden]{display:none}'
			. '.bulcom-shipm__box{width:min(980px,100%);background:#fff;border-radius:12px;box-shadow:0 24px 60px rgba(15,23,42,.3)}'
			// A dropdown says so with an arrow. WordPress draws one on its own selects, but a theme's admin
			// styling can reach them through a background shorthand that takes it apart, and then nothing on
			// the order screen says these are dropdowns at all (a merchant saw it with Woodmart, not with
			// Astra). So on this screen too the arrow is the plugin's own, on the plugin's own boxes: the
			// same mark as on its admin screens. A list that is open anyway keeps the browser's own look.
			. '[id^="bulcom-"] select:not([multiple]):not([size]),.bulcom-shipm select:not([multiple]):not([size]),#order_shipping_line_items tr.shipping:has(.bulcom-ship) td.name .edit select.shipping_method{padding-right:28px;appearance:none!important;-webkit-appearance:none;background-image:url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2716%27 height=%2716%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27%2364748b%27 stroke-width=%272%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3E%3Cpath d=%27m6 9 6 6 6-6%27/%3E%3C/svg%3E")!important;background-repeat:no-repeat;background-position:right 8px center;background-size:15px 15px}'
			. '.bulcom-shipm__head{display:flex;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid #e2e8f0}.bulcom-shipm__head h2{margin:0;font-size:16px}.bulcom-shipm__head img{height:18px;width:auto}'
			. '.bulcom-shipm__close{margin-left:auto;border:0;background:none;font-size:22px;line-height:1;cursor:pointer;color:#64748b;padding:4px 8px}'
			. '.bulcom-shipm__locked{margin:12px 18px 0;padding:10px 12px;border-radius:8px;background:#fcf9e8;color:#614a19;font-size:12.5px}'
			. '.bulcom-shipm__cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;padding:16px 18px}'
			. '.bulcom-shipm__col{border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;min-width:0}.bulcom-shipm__col h3{margin:0 0 10px;font-size:11.5px;letter-spacing:.08em;text-transform:uppercase;color:#64748b}'
			. '.bulcom-sp__body{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px 8px;align-items:end}'
			. '.bulcom-sp__f{grid-column:span 6;display:flex;flex-direction:column;gap:4px;min-width:0;margin:0}'
			. '.bulcom-sp__f--half{grid-column:span 3;align-self:start}.bulcom-sp__f--third{grid-column:span 2}.bulcom-sp__f--third>span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
			. '.bulcom-sp__f>span{font-size:12px;font-weight:600;color:#1d2327}.bulcom-sp__f small{color:#646970;font-size:11px;line-height:1.35}'
			. '.bulcom-sp__f input[type=text],.bulcom-sp__f input[type=number],.bulcom-sp__f select{width:100%;max-width:none;min-height:32px;margin:0}'
			. '.bulcom-sp__check{grid-column:span 6;display:flex;gap:8px;align-items:flex-start;margin:0;font-size:12.5px}'
			. '.bulcom-sp__group{display:contents}.bulcom-sp__group[hidden]{display:none}'
			. '.bulcom-shipm__foot{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;padding:12px 18px;border-top:1px solid #e2e8f0;background:#f8fafc;border-radius:0 0 12px 12px}'
			. '#bulcom-shipment .bulcom-sp-sum{margin:8px 0;font-size:12px}#bulcom-shipment .bulcom-sp-sum dl{display:grid;grid-template-columns:1fr auto;gap:4px 10px;margin:0;padding:8px 0;border-top:1px solid #f0f0f1}#bulcom-shipment .bulcom-sp-sum dt{color:#646970}#bulcom-shipment .bulcom-sp-sum dd{margin:0;text-align:right;font-weight:600}'
			. '#bulcom-shipment .bulcom-sp-open{width:100%;justify-content:center;text-align:center}'
			. '.bulcom-combo{position:relative}.bulcom-combo__input{width:100%;min-height:32px}.bulcom-combo__list{position:absolute;left:0;right:0;top:calc(100% + 2px);z-index:50;max-height:240px;overflow:auto;margin:0;padding:4px;list-style:none;background:#fff;border:1px solid #cbd5e1;border-radius:6px;box-shadow:0 10px 24px rgba(15,23,42,.15)}'
			. '.bulcom-combo__option{margin:0;padding:6px 8px;border-radius:4px;cursor:pointer;font-size:12.5px}.bulcom-combo__option:hover,.bulcom-combo__option.is-active{background:#eff6ff;color:#1d4ed8}.bulcom-combo__option.is-selected{font-weight:600}.bulcom-combo__empty{margin:0;padding:6px 8px;color:#64748b}'
		);
	}

	/* ------------------------------------------------------------------ summary under the shipping line */

	/**
	 * @param int            $item_id
	 * @param \WC_Order_Item $item
	 */
	public function summary_block( $item_id, $item ): void {
		if ( ! $item instanceof \WC_Order_Item_Shipping || ! str_starts_with( (string) $item->get_method_id(), 'bulcom_' ) ) {
			return;
		}
		$order   = $item->get_order();
		$profile = $order instanceof \WC_Order ? self::profile_for( $order ) : null;
		if ( ! $profile ) {
			return;
		}
		$logo = CourierBrand::logo( $profile->id() );
		echo '<div class="bulcom-ship"><div class="bulcom-ship__head">';
		echo '' !== $logo['url'] ? CourierBrand::logo_html( $profile->id(), $profile->name() ) : '<span>' . esc_html( $profile->name() ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logo_html() escapes.
		if ( Delivery::from_order( $order ) ) {
			echo '<button type="button" class="button button-small bulcom-ship__note" data-bulcom-ship-open>' . esc_html__( 'Edit shipment details', 'bulcommerce' ) . '</button>';
		}
		echo '</div><dl>';
		foreach ( self::summary( $order, $item, $profile ) as [ $label, $value ] ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl></div>';
	}

	/** @return array<int,array{0:string,1:string}> */
	public static function summary( \WC_Order $order, ?\WC_Order_Item_Shipping $item, CourierProfile $profile ): array {
		$rows     = array();
		$delivery = Delivery::from_order( $order );
		if ( $delivery ) {
			$office = ShipmentRequest::TO_OFFICE === $delivery->type ? $profile->nomenclature()->office( $delivery->office_code ) : null;
			$rows[] = array( ShipmentRequest::TO_OFFICE === $delivery->type ? ( ! empty( $office['is_locker'] ) ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Office', 'bulcommerce' ) ) : __( 'Address', 'bulcommerce' ), $delivery->summary() );
		}
		if ( $item ) {
			foreach ( $item->get_meta_data() as $meta ) {
				// WooCommerce records the rate's contents under its translated "Items" name.
				if ( in_array( $meta->key, array( 'Items', __( 'Items', 'woocommerce' ) ), true ) && is_string( $meta->value ) && '' !== $meta->value ) { // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own meta name.
					$rows[] = array( __( 'Items', 'bulcommerce' ), html_entity_decode( str_replace( '&times;', '×', $meta->value ), ENT_QUOTES, 'UTF-8' ) );
					break;
				}
			}
		}
		$computed = self::computed( $order, $delivery );
		if ( $computed ) {
			$rows[] = array( __( 'Parcel', 'bulcommerce' ), sprintf( /* translators: 1: weight in kg, 2: parcels */ _n( '%1$s kg · %2$d parcel', '%1$s kg · %2$d parcels', $computed->pack_count, 'bulcommerce' ), self::kg( $computed->weight_kg ), $computed->pack_count ) );
			$cod_value = null !== $computed->cod_minor ? self::money( $computed->cod_minor, $order ) : __( 'none', 'bulcommerce' );
			if ( null !== $computed->cod_minor && $computed->cod_minor > 0 ) {
				$ship_minor = Money::to_minor( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() );
				if ( $ship_minor > 0 && $ship_minor < $computed->cod_minor ) {
					/* translators: 1: goods total, 2: delivery total */
					$cod_value .= ' (' . sprintf( __( 'goods %1$s + delivery %2$s', 'bulcommerce' ), self::money( $computed->cod_minor - $ship_minor, $order ), self::money( $ship_minor, $order ) ) . ')';
				}
			}
			// What the waybill will say the parcel holds. Left out only when it is the order's products and
			// nobody typed over it, because the "Items" row above already says the same; a text the merchant
			// typed in the pop-up always shows here, so the change is visible where the shipment is read.
			$typed = '' !== self::options( $order )['description'];
			if ( '' !== trim( $computed->description ) && ( $typed || 'products' !== $profile->get( 'description_content' ) ) ) {
				$rows[] = array( __( 'Parcel description', 'bulcommerce' ), $computed->description );
			}
			$rows[] = array( __( 'Cash on delivery', 'bulcommerce' ), $cod_value );
			$rows[] = array( __( 'Courier fee paid by', 'bulcommerce' ), ShipmentRequest::PAYER_RECEIVER === $computed->payer ? __( 'the receiver, on delivery', 'bulcommerce' ) : __( 'us (the sender)', 'bulcommerce' ) );
			// What the courier actually gets: some couriers leave services out at parcel lockers.
			$skip_to = $computed->destination_is_locker && ! $profile->services_at_lockers();
			$skip    = $skip_to || ( $computed->origin_is_locker && ! $profile->services_at_lockers() );
			$extras  = array_filter(
				array(
					null !== $computed->declared_value_minor && ! $skip ? __( 'declared value', 'bulcommerce' ) : '',
					$skip_to ? '' : ( $computed->allow_test ? __( 'test before paying', 'bulcommerce' ) : ( $computed->allow_inspection ? __( 'inspection before paying', 'bulcommerce' ) : '' ) ),
					$computed->partial_delivery && ! $skip_to ? __( 'partial delivery', 'bulcommerce' ) : '',
					$computed->sms_notification && ! $skip ? __( 'SMS', 'bulcommerce' ) : '',
				)
			);
			if ( $extras ) {
				$rows[] = array( __( 'Services', 'bulcommerce' ), implode( ', ', $extras ) );
			}
		}
		$fee = $item ? (string) $item->get_meta( '_bulcom_courier_fee' ) : '';
		if ( '' !== $fee ) {
			$rows[] = array( __( 'Courier fee at checkout', 'bulcommerce' ), self::money( Money::to_minor( (float) $fee ), $order ) . ' · ' . ( Quote::SOURCE_LIVE === (string) $item->get_meta( '_bulcom_price_source' ) ? __( 'from the courier at checkout', 'bulcommerce' ) : __( 'from the price table', 'bulcommerce' ) ) );
		}
		return $rows;
	}

	/** The request the waybill would be created with, or null when it cannot be built yet. */
	private static function computed( \WC_Order $order, ?Delivery $delivery ): ?ShipmentRequest {
		static $cache = array();
		if ( ! $delivery ) {
			return null;
		}
		$key = $order->get_id() . ':' . md5( (string) wp_json_encode( array( $delivery->to_array(), self::options( $order ) ) ) );
		if ( ! array_key_exists( $key, $cache ) ) {
			try {
				$cache[ $key ] = ( new WaybillService() )->request_for( $order, $delivery, true );
			} catch ( \Throwable ) {
				$cache[ $key ] = null;
			}
		}
		return $cache[ $key ];
	}

	/* ------------------------------------------------------------------ sections in the "Courier shipment" box */

	public static function panel( \WC_Order $order ): void {
		$profile  = self::profile_for( $order );
		$delivery = Delivery::from_order( $order );
		if ( ! $profile || ! $delivery ) {
			return;
		}

		// Short summary in the box, the details in a pop-up.
		echo '<div class="bulcom-sp-sum"><dl>';
		$short = array( __( 'Parcel', 'bulcommerce' ), __( 'Cash on delivery', 'bulcommerce' ), __( 'Courier fee paid by', 'bulcommerce' ) );
		foreach ( array_filter( self::summary( $order, self::courier_item( $order ), $profile ), static fn( $row ) => in_array( $row[0], $short, true ) ) as [ $label, $value ] ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl></div>';
		echo '<p><button type="button" class="button bulcom-sp-open" data-bulcom-ship-open>' . esc_html__( 'Shipment details', 'bulcommerce' ) . '</button></p>';
	}

	/** The order being edited on the order screen, if any. */
	private static function edited_order(): ?\WC_Order {
		if ( ! self::order_screen() || ! current_user_can( 'edit_shop_orders' ) ) {
			return null;
		}
		$id    = absint( wp_unslash( $_GET['id'] ?? ( $_GET['post'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which order is shown, nothing is changed.
		$order = $id ? wc_get_order( $id ) : null;
		return $order instanceof \WC_Order ? $order : null;
	}

	public function footer_modal(): void {
		$order = self::edited_order();
		if ( $order ) {
			self::modal( $order );
		}
	}

	public static function modal( \WC_Order $order ): void {
		$profile  = self::profile_for( $order );
		$delivery = Delivery::from_order( $order );
		if ( ! $profile || ! $delivery ) {
			return;
		}
		$waybill  = WaybillService::active( $order );
		$locked   = $waybill && ! WaybillService::can_update( $order );
		$options  = self::options( $order );
		$computed = self::computed( $order, $delivery );
		$places   = $profile->nomenclature();
		$name     = static fn( string $key ): string => 'bulcom_shipment[' . $key . ']';
		// Couriers that read the address from the order itself (e.g. euShipments) take it from there.
		$own_address = $profile->uses_wc_address() || $profile->refresh_delivery( $order, $delivery ) != $delivery; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- compares the delivery's values.

		$logo = CourierBrand::logo( $profile->id() );
		echo '<div class="bulcom-shipm" id="bulcom-shipment-modal" hidden role="dialog" aria-modal="true" aria-labelledby="bulcom-shipment-modal-title"><form class="bulcom-shipm__box" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="order_id" value="' . esc_attr( (string) $order->get_id() ) . '"><div class="bulcom-shipm__head">';
		echo '' !== $logo['url'] ? CourierBrand::logo_html( $profile->id(), $profile->name() ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logo_html() escapes.
		echo '<h2 id="bulcom-shipment-modal-title">' . esc_html( sprintf( /* translators: %s: order number */ __( 'Shipment details - order #%s', 'bulcommerce' ), $order->get_order_number() ) ) . '</h2>';
		echo '<button type="button" class="bulcom-shipm__close" data-bulcom-ship-close aria-label="' . esc_attr__( 'Close', 'bulcommerce' ) . '">&times;</button></div>';
		if ( $locked ) {
			echo '<p class="bulcom-shipm__locked">' . esc_html__( 'The waybill is created with these details. Cancel it to change them. If the courier will no longer cancel it - the parcel is already on its way or delivered - take it off the order with "Remove without cancelling" under "More actions"; the courier keeps it, the order is free again. Invoice details are edited in the documents box, not here.', 'bulcommerce' ) . '</p>';
		} elseif ( $waybill ) {
			echo '<p class="bulcom-shipm__locked">' . esc_html( sprintf( /* translators: %s: waybill number */ __( 'Waybill %s exists: "Save and update the waybill" sends the changes to the courier.', 'bulcommerce' ), $waybill->number ) ) . '</p>';
		}
		echo '<fieldset ' . ( $locked ? 'disabled' : '' ) . ' style="margin:0;padding:0;border:0;min-width:0"><div class="bulcom-shipm__cols">';
		wp_nonce_field( self::ACTION . '_' . $order->get_id(), 'bulcom_shipment_nonce' );
		// What the pre-filled fields showed, so only values the merchant changed are kept.
		foreach ( array(
			'weight'      => '' !== $options['weight'] ? $options['weight'] : ( $computed ? self::kg( $computed->weight_kg ) : '' ),
			'packs'       => '' !== $options['packs'] ? $options['packs'] : (string) ( $computed?->pack_count ?? 1 ),
			'cod'         => $computed ? ( null !== $computed->cod_minor ? Money::to_decimal( $computed->cod_minor ) : '' ) : $options['cod'],
			'description' => '' !== $options['description'] ? $options['description'] : ( $computed?->description ?? '' ),
		) as $key => $shown ) {
			printf( '<input type="hidden" name="bulcom_shipment_shown[%1$s]" value="%2$s">', esc_attr( $key ), esc_attr( $shown ) );
		}

		// Sender and delivery.
		echo '<section class="bulcom-shipm__col"><h3>' . esc_html__( 'Sender and delivery', 'bulcommerce' ) . '</h3><div class="bulcom-sp__body">';
		$origin_type = '' !== $options['origin_type'] ? $options['origin_type'] : ( 'address' === $profile->get( 'origin_type' ) ? 'address' : 'office' );
		if ( $profile->supports( 'origin_office' ) && $profile->supports( 'origin_address' ) ) {
			self::field( __( 'Send from', 'bulcommerce' ), self::select( $name( 'origin_type' ), $origin_type, array( 'office' => __( 'Courier office', 'bulcommerce' ), 'address' => __( 'Our address (collection)', 'bulcommerce' ) ), 'data-bulcom-switch="origin"' ) );
		}
		if ( $profile->supports( 'origin_office' ) || $profile->supports( 'origin_list' ) ) {
			// A courier with places of its own (BOX NOW: the warehouse, or any locker) offers those;
			// the rest offer their offices, which is where their parcels start.
			$choices = $profile->origin_choices();
			$code    = '' !== $options['origin_office'] ? $options['origin_office'] : ( $choices ? '' : $profile->get( 'sender_office_code' ) );
			echo '<div class="bulcom-sp__group" data-bulcom-when="origin:office">';
			self::field(
				$choices ? __( 'Hand over from', 'bulcommerce' ) : __( 'Sender office', 'bulcommerce' ),
				$choices
					? self::select( $name( 'origin_office' ), $code, array( '' => __( 'As the courier settings say', 'bulcommerce' ) ) + $choices )
					: self::office_select( $profile, $name( 'origin_office' ), $code, false )
			);
			echo '</div>';
		}
		$to = ShipmentRequest::TO_OFFICE === $delivery->type ? 'office' : 'address';
		self::field( __( 'Deliver to', 'bulcommerce' ), self::select( $name( 'delivery_type' ), $to, array( 'office' => $profile->lockers_only() ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Courier office', 'bulcommerce' ), 'address' => __( 'Address', 'bulcommerce' ) ), 'data-bulcom-switch="to"' ) );
		echo '<div class="bulcom-sp__group" data-bulcom-when="to:office">';
		// When the order arrived without a chosen office (a manual or phone order, or one from before the
		// checkout required it), say so here so it is clear why only this field is empty and what to do.
		$office_hint = ShipmentRequest::TO_OFFICE === $delivery->type && '' === trim( $delivery->office_code )
			? __( 'The buyer did not choose an office - pick it here to create the waybill.', 'bulcommerce' )
			: '';
		self::field( $profile->lockers_only() ? __( 'Receiver parcel locker', 'bulcommerce' ) : __( 'Receiver office', 'bulcommerce' ), self::office_select( $profile, $name( 'office_code' ), $delivery->office_code, true ), $office_hint );
		echo '</div><div class="bulcom-sp__group" data-bulcom-when="to:address">';
		if ( $own_address ) {
			echo '<p class="bulcom-sp__f" style="margin:0;font-size:12px;color:#646970">' . esc_html__( 'This courier uses the shipping address of the order. Change it in the order\'s shipping details.', 'bulcommerce' ) . '</p>';
		} else {
			self::field( __( 'Locality', 'bulcommerce' ), PlaceSelect::locality( $profile, $name( 'city_id' ), $delivery->city_id ) );
			self::field( __( 'Street and number', 'bulcommerce' ), '<input type="text" name="' . esc_attr( $name( 'address_line' ) ) . '" value="' . esc_attr( $delivery->address_line ) . '">' );
		}
		echo '</div></div></section>';

		// Parcel.
		echo '<section class="bulcom-shipm__col"><h3>' . esc_html__( 'Parcel', 'bulcommerce' ) . '</h3><div class="bulcom-sp__body">';
		if ( $profile->supports( 'shipment_type' ) ) {
			self::field( __( 'Shipment type', 'bulcommerce' ), self::select( $name( 'shipment_type' ), $options['shipment_type'], array( '' => __( 'Package', 'bulcommerce' ), 'document' => __( 'Documents', 'bulcommerce' ) ) ), '', 'half' );
		}
		// More parcels only where every parcel is labelled, tracked and cancelled with the waybill.
		if ( $profile->supports( 'multi_parcel' ) ) {
			self::field( __( 'Parcels', 'bulcommerce' ), '<input type="number" min="1" max="20" step="1" name="' . esc_attr( $name( 'packs' ) ) . '" value="' . esc_attr( '' !== $options['packs'] ? $options['packs'] : (string) ( $computed?->pack_count ?? 1 ) ) . '">', '', 'half' );
		}
		self::field( __( 'Weight (kg)', 'bulcommerce' ), '<input type="text" inputmode="decimal" name="' . esc_attr( $name( 'weight' ) ) . '" value="' . esc_attr( '' !== $options['weight'] ? $options['weight'] : ( $computed ? self::kg( $computed->weight_kg ) : '' ) ) . '">', __( 'Filled in from the products', 'bulcommerce' ) );
		if ( $profile->packagings() ) {
			// Choosing one fills in its size below (and it goes on the waybill with its weight).
			$choices = array( '' => __( '- none, the size below -', 'bulcommerce' ) );
			$data    = array();
			foreach ( $profile->packagings() as $item ) {
				$choices[ $item['name'] ] = $item['name'] . ' (' . self::kg( $item['l'] ) . '×' . self::kg( $item['w'] ) . '×' . self::kg( $item['h'] ) . ( $item['tare'] > 0 ? ', +' . self::kg( $item['tare'] ) . ' кг' : '' ) . ')';
				$data[ $item['name'] ]    = array( self::kg( $item['l'] ), self::kg( $item['w'] ), self::kg( $item['h'] ) );
			}
			self::field( __( 'Packaging', 'bulcommerce' ), self::select( $name( 'packaging' ), $options['packaging'], $choices, 'data-bulcom-packaging="' . esc_attr( (string) wp_json_encode( $data ) ) . '"' ) );
		}
		if ( $profile->supports( 'dimensions' ) ) {
			// A calculated box size shows as a hint; typing a size replaces it for this order.
			$box = $computed?->dimensions_cm;
			foreach ( array( 'l' => array( 'length', __( 'Length (cm)', 'bulcommerce' ) ), 'w' => array( 'width', __( 'Width (cm)', 'bulcommerce' ) ), 'h' => array( 'height', __( 'Height (cm)', 'bulcommerce' ) ) ) as $axis => [ $key, $label ] ) {
				self::field( $label, '<input type="text" inputmode="decimal" name="' . esc_attr( $name( $key ) ) . '" value="' . esc_attr( $options[ $key ] ) . '" placeholder="' . esc_attr( '' === $options[ $key ] && $box ? (string) $box[ $axis ] : '' ) . '">', '', 'third' );
			}
		}
		if ( $profile->supports( 'locker_compartment' ) ) {
			// Empty follows the courier's settings, which may themselves follow the size above.
			self::field(
				__( 'Locker compartment', 'bulcommerce' ),
				self::select(
					$name( 'compartment' ),
					$options['compartment'],
					array(
						''  => __( 'As the courier settings say', 'bulcommerce' ),
						'1' => __( 'Small compartment', 'bulcommerce' ),
						'2' => __( 'Medium compartment', 'bulcommerce' ),
						'3' => __( 'Large compartment', 'bulcommerce' ),
					)
				),
				'',
				'half'
			);
		}
		self::field( __( 'Description', 'bulcommerce' ), '<input type="text" name="' . esc_attr( $name( 'description' ) ) . '" value="' . esc_attr( '' !== $options['description'] ? $options['description'] : ( $computed?->description ?? '' ) ) . '">' );
		echo '</div></section>';

		// Payment and services.
		echo '<section class="bulcom-shipm__col"><h3>' . esc_html__( 'Payment and services', 'bulcommerce' ) . '</h3><div class="bulcom-sp__body">';
		$cod      = $computed ? ( null !== $computed->cod_minor ? Money::to_decimal( $computed->cod_minor ) : '' ) : $options['cod'];
		$cod_help = __( 'From the payment method; empty or 0 = none', 'bulcommerce' );
		// Where the amount comes from, so the shop sees it is the whole order (goods + delivery) the buyer
		// pays on collection, and does not "correct" it down to the goods on its own.
		if ( $computed && null !== $computed->cod_minor && $computed->cod_minor > 0 ) {
			$ship_minor = Money::to_minor( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() );
			if ( $ship_minor > 0 && $ship_minor < $computed->cod_minor ) {
				$cod_help = sprintf(
					/* translators: 1: goods total, 2: delivery total, 3: total cash on delivery */
					__( '%3$s = goods %1$s + delivery %2$s', 'bulcommerce' ),
					self::money( $computed->cod_minor - $ship_minor, $order ),
					self::money( $ship_minor, $order ),
					self::money( $computed->cod_minor, $order )
				);
			}
		}
		self::field( __( 'Cash on delivery', 'bulcommerce' ), '<input type="text" inputmode="decimal" name="' . esc_attr( $name( 'cod' ) ) . '" value="' . esc_attr( (string) $cod ) . '" placeholder="0">', $cod_help, 'half' );
		if ( $profile->supports( 'declared_value' ) ) {
			$declared = '' !== $options['declared'] ? $options['declared'] : ( $profile->declares_value( null !== $computed?->cod_minor ) ? 'yes' : 'no' );
			self::field( __( 'Declared value', 'bulcommerce' ), self::select( $name( 'declared' ), $declared, array( 'no' => __( 'no', 'bulcommerce' ), 'yes' => __( 'yes, the order value', 'bulcommerce' ) ) ), '', 'half' );
		}
		if ( $profile->supports( 'receiver_pays' ) ) {
			self::field( __( 'Delivery paid by', 'bulcommerce' ), self::select( $name( 'payer' ), '' !== $options['payer'] ? $options['payer'] : self::default_payer( $order, $profile ), array( 'receiver' => __( 'Buyer', 'bulcommerce' ), 'sender' => __( 'Shop (sender)', 'bulcommerce' ) ) ) );
		}
		if ( $profile->supports( 'inspection' ) ) {
			$choices = array(
				'none'  => __( 'No inspection', 'bulcommerce' ),
				'check' => __( 'Inspect before paying', 'bulcommerce' ),
			);
			if ( $profile->supports( 'inspection_test' ) ) {
				$choices['test'] = __( 'Inspect and test before paying', 'bulcommerce' );
			}
			$current = '' !== $options['inspection'] ? ( 'yes' === $options['inspection'] ? 'check' : ( 'no' === $options['inspection'] ? 'none' : $options['inspection'] ) ) : ( $profile->yes( 'allow_inspection' ) ? 'check' : 'none' );
			self::field( __( 'Inspection', 'bulcommerce' ), self::select( $name( 'inspection' ), $current, $choices ) );
		}
		if ( $profile->supports( 'partial_delivery' ) ) {
			printf( '<label class="bulcom-sp__check"><input type="hidden" name="%1$s" value="no"><input type="checkbox" name="%1$s" value="yes" %2$s> %3$s</label>', esc_attr( $name( 'partial' ) ), checked( 'yes', $options['partial'], false ), esc_html__( 'Buyer may keep only part of the shipment (partial delivery)', 'bulcommerce' ) );
		}
		if ( $profile->supports( 'two_way_shipment' ) ) {
			printf( '<label class="bulcom-sp__check"><input type="hidden" name="%1$s" value="no"><input type="checkbox" name="%1$s" value="yes" %2$s> %3$s</label>', esc_attr( $name( 'two_way' ) ), checked( 'yes', $options['two_way'], false ), esc_html__( 'Two-way shipment (a second parcel comes back)', 'bulcommerce' ) );
		}
		if ( $profile->supports( 'return_documents' ) ) {
			printf( '<label class="bulcom-sp__check"><input type="hidden" name="%1$s" value="no"><input type="checkbox" name="%1$s" value="yes" %2$s> %3$s</label>', esc_attr( $name( 'return_docs' ) ), checked( 'yes', $options['return_docs'], false ), esc_html__( 'Return the signed documents to the sender', 'bulcommerce' ) );
		}
		if ( $profile->supports( 'invoice_number' ) ) {
			self::field( __( 'Invoice number', 'bulcommerce' ), '<input type="text" name="' . esc_attr( $name( 'invoice' ) ) . '" value="' . esc_attr( $options['invoice'] ) . '">', __( 'Optional, passed to the courier', 'bulcommerce' ) );
		}
		if ( $computed && ( $computed->destination_is_locker || $computed->origin_is_locker ) && ! $profile->services_at_lockers() ) {
			echo '<p class="bulcom-sp__f" style="margin:0;font-size:12px;color:#646970">' . esc_html__( 'Parcel locker: declared value, SMS, inspection and partial delivery are not sent to the courier.', 'bulcommerce' ) . '</p>';
		}
		echo '</div></section></div></fieldset>';

		echo '<div class="bulcom-shipm__foot">';
		echo '<button type="button" class="button" data-bulcom-ship-close>' . esc_html__( 'Close', 'bulcommerce' ) . '</button>';
		if ( ! $locked ) {
			// With a waybill, changes are only kept together with the courier's confirmation.
			if ( ! $waybill ) {
				printf( '<button type="submit" class="button" name="then" value="save">%s</button>', esc_html__( 'Save', 'bulcommerce' ) );
			}
			printf( '<button type="submit" class="button button-primary" name="then" value="%1$s">%2$s</button>', $waybill ? 'update' : 'create', esc_html( $waybill ? __( 'Save and update the waybill', 'bulcommerce' ) : __( 'Save and create waybill', 'bulcommerce' ) ) );
		}
		echo '</div></form></div>';
		wp_print_inline_script_tag( "(function(){var modal=document.getElementById('bulcom-shipment-modal');if(!modal){return;}function sync(){modal.querySelectorAll('[data-bulcom-switch]').forEach(function(s){var k=s.getAttribute('data-bulcom-switch');modal.querySelectorAll('[data-bulcom-when^=\"'+k+':\"]').forEach(function(el){el.hidden=el.getAttribute('data-bulcom-when')!==k+':'+s.value;});});}modal.addEventListener('change',function(e){if(e.target.matches('[data-bulcom-switch]')){sync();}if(e.target.matches('[data-bulcom-packaging]')){var d=JSON.parse(e.target.getAttribute('data-bulcom-packaging')||'{}')[e.target.value];['length','width','height'].forEach(function(k,i){var f=modal.querySelector('input[name$=\"['+k+']\"]');if(f){f.value=d?d[i]:'';}});}});sync();if(/[?&]bulcom_ship_open=1/.test(location.search)){modal.hidden=false;}document.addEventListener('click',function(e){if(e.target.closest('[data-bulcom-ship-open]')){e.preventDefault();modal.hidden=false;var f=modal.querySelector('input:not([type=hidden]):not([disabled]),select:not([disabled])');if(f){f.focus();}}else if(e.target.closest('[data-bulcom-ship-close]')||e.target===modal){modal.hidden=true;}});document.addEventListener('keydown',function(e){if('Escape'===e.key&&!modal.hidden&&!e.defaultPrevented){modal.hidden=true;}});})();" );
	}

	/** "receiver" or "sender": what the checkout charged for, or the courier setting for older orders. */
	private static function default_payer( \WC_Order $order, CourierProfile $profile ): string {
		return WaybillService::checkout_payer( $order, $profile ) ?? ( $profile->receiver_pays() ? 'receiver' : 'sender' );
	}

	private static function office_select( CourierProfile $profile, string $name, string $code, bool $lockers ): string {
		return PlaceSelect::office( $profile, $name, $code, $lockers );
	}

	private static function field( string $label, string $control, string $help = '', string $size = '' ): void {
		printf( '<label class="bulcom-sp__f%1$s"><span>%2$s</span>%3$s%4$s</label>', '' !== $size ? ' bulcom-sp__f--' . esc_attr( $size ) : '', esc_html( $label ), $control, '' !== $help ? '<small>' . esc_html( $help ) . '</small>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls are built escaped.
	}

	/** @param array<array-key,string> $choices a numeric key is an int, whatever it was written as */
	private static function select( string $name, string $value, array $choices, string $extra = '' ): string {
		$html = '<select name="' . esc_attr( $name ) . '" ' . $extra . '>';
		foreach ( $choices as $key => $label ) {
			$html .= '<option value="' . esc_attr( (string) $key ) . '" ' . selected( (string) $key, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function kg( float $kg ): string {
		return rtrim( rtrim( number_format( $kg, 3, '.', '' ), '0' ), '.' );
	}

	private static function money( int $minor, \WC_Order $order ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( Money::to_decimal( $minor ), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	private static function decimal( string $value ): ?float {
		$value = str_replace( array( ' ', ',' ), array( '', '.' ), trim( $value ) );
		return is_numeric( $value ) ? (float) $value : null;
	}

	/* ------------------------------------------------------------------ saving */

	/** "Save" / "Save and create waybill" in the box. */
	public function handle(): void {
		$order_id = absint( $_POST['order_id'] ?? 0 );
		check_admin_referer( self::ACTION . '_' . $order_id, 'bulcom_shipment_nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'bulcommerce' ), 404 );
		}
		$posted = isset( $_POST['bulcom_shipment'] ) && is_array( $_POST['bulcom_shipment'] ) ? map_deep( wp_unslash( $_POST['bulcom_shipment'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep().
		$shown  = isset( $_POST['bulcom_shipment_shown'] ) && is_array( $_POST['bulcom_shipment_shown'] ) ? map_deep( wp_unslash( $_POST['bulcom_shipment_shown'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep().
		$flash  = self::process( $order, self::only_changed( $posted, $shown ), sanitize_key( wp_unslash( $_POST['then'] ?? '' ) ) );
		set_transient(
			'bulcom_waybill_flash_' . get_current_user_id(),
			array(
				'type'    => $flash[0],
				'message' => $flash[1],
			),
			60
		);
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Keep the posted shipment details, then create or update the waybill ("save", "create", "update").
	 *
	 * @param array<string,mixed> $posted the details the merchant changed
	 * @return array{0:string,1:string} notice type and message
	 */
	public static function process( \WC_Order $order, array $posted, string $then ): array {
		$flash  = array( 'success', __( 'Shipment details saved.', 'bulcommerce' ) );
		$before = self::snapshot( $order );
		try {
			if ( WaybillService::active( $order ) && 'update' !== $then ) {
				throw new \InvalidArgumentException( __( 'The order has a waybill: use "Save and update the waybill" so the courier gets the changes.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
			}
			self::save_posted( $order, $posted );
			if ( in_array( $then, array( 'create', 'update' ), true ) ) {
				// A complete destination before we ever build a ShipmentRequest, so an empty office (or address)
				// is reported here in the shop's language instead of the courier's raw low-level error later.
				$saved = Delivery::from_order( wc_get_order( $order->get_id() ) );
				if ( ! $saved || ! $saved->is_complete() ) {
					throw new \InvalidArgumentException(
						ShipmentRequest::TO_ADDRESS === ( $saved->type ?? '' ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
						? __( 'Add a delivery address for this shipment before creating the waybill.', 'bulcommerce' )
						: __( 'Choose an office for this shipment before creating the waybill.', 'bulcommerce' )
					);
				}
			}
			if ( 'create' === $then ) {
				$waybill = ( new WaybillService() )->create( wc_get_order( $order->get_id() ) );
				$flash   = array( 'success', sprintf( /* translators: %s: waybill number */ __( 'Waybill %s created.', 'bulcommerce' ), $waybill->number ) );
			} elseif ( 'update' === $then ) {
				try {
					$waybill = ( new WaybillService() )->update( wc_get_order( $order->get_id() ) );
				} catch ( \Throwable $e ) {
					if ( $e instanceof CourierError && in_array( $e->kind, array( CourierError::TRANSPORT, CourierError::UNEXPECTED ), true ) && CourierError::NOT_SENT !== $e->detail ) {
						// Sent without a clear answer: the courier may have taken the changes, so they stay
						// on the order and sending them again is safe.
						$unclear = wc_get_order( $order->get_id() );
						$unclear->add_order_note( sprintf( /* translators: %s: error */ __( '[BulCommerce] The courier did not answer clearly whether it took the shipment changes (%s). They are kept on the order; check the waybill at the courier or send them again.', 'bulcommerce' ), $e->getMessage() ), false, true );
						$unclear->save();
						throw new CourierError( $e->kind, $e->getMessage() . ' ' . __( 'The changes are kept on the order: check the waybill at the courier or use "Save and update the waybill" again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
					}
					self::restore( wc_get_order( $order->get_id() ), $before ); // the courier did not take them: the order keeps what the waybill has
					throw $e;
				}
				$flash = array( 'success', sprintf( /* translators: %s: waybill number */ __( 'Waybill %s changed at the courier.', 'bulcommerce' ), $waybill->number ) );
			}
		} catch ( \Throwable $e ) {
			$flash = array( 'error', $e->getMessage() );
		}
		return $flash;
	}

	/**
	 * Pre-filled fields left as they were shown are not the merchant's choice.
	 *
	 * @param array<string,mixed> $posted
	 * @param array<string,mixed> $shown
	 * @return array<string,mixed>
	 */
	public static function only_changed( array $posted, array $shown ): array {
		foreach ( $shown as $key => $value ) {
			if ( array_key_exists( $key, $posted ) && trim( (string) $posted[ $key ] ) === trim( (string) $value ) ) {
				unset( $posted[ $key ] );
			}
		}
		return $posted;
	}

	/** @return array{options:mixed,delivery:mixed,labels:array<string,string>} */
	private static function snapshot( \WC_Order $order ): array {
		$item   = self::courier_item( $order );
		$labels = array();
		foreach ( self::LABEL_KEYS as $key ) {
			$labels[ $key ] = $item ? (string) $item->get_meta( $key ) : '';
		}
		return array(
			'options'  => $order->get_meta( self::OPTIONS_META ),
			'delivery' => $order->get_meta( Delivery::ORDER_META ),
			'labels'   => $labels,
		);
	}

	private static function restore( \WC_Order $order, array $snapshot ): void {
		$order->update_meta_data( self::OPTIONS_META, $snapshot['options'] );
		$order->update_meta_data( Delivery::ORDER_META, $snapshot['delivery'] );
		$item = self::courier_item( $order );
		if ( $item ) {
			foreach ( $snapshot['labels'] as $key => $value ) {
				'' === $value ? $item->delete_meta_data( $key ) : $item->update_meta_data( $key, $value );
			}
			$item->save();
		}
		$order->add_order_note( __( '[BulCommerce] The courier did not accept the shipment changes, so they were not kept.', 'bulcommerce' ), false, true );
		$order->save();
	}

	/** @param array<string,mixed> $posted */
	public static function save_posted( \WC_Order $order, array $posted ): void {
		$profile = self::profile_for( $order );
		$item    = self::courier_item( $order );
		if ( ! $profile || ! $item || ( WaybillService::active( $order ) && ! WaybillService::can_update( $order ) ) ) {
			return;
		}
		$changes = self::apply( $order, $item, $profile, array_map( static fn( $v ) => is_scalar( $v ) ? trim( (string) $v ) : '', $posted ) );
		if ( $changes ) {
			/* translators: %s: what changed */
			$order->add_order_note( sprintf( __( '[BulCommerce] Shipment details changed: %s', 'bulcommerce' ), implode( '; ', $changes ) ), false, true );
		}
		$order->save();
	}

	/**
	 * Apply posted shipment fields. Values equal to what would be used anyway are
	 * not stored, so later changes to the products or settings still count.
	 *
	 * @param array<string,string> $data
	 * @return string[] what changed
	 */
	public static function apply( \WC_Order $order, \WC_Order_Item_Shipping $item, CourierProfile $profile, array $data ): array {
		$changes  = array();
		$delivery = Delivery::from_order( $order );
		$places   = $profile->nomenclature();
		$type     = $delivery ? $delivery->type : '';
		if ( in_array( $data['delivery_type'] ?? '', array( ShipmentRequest::TO_OFFICE, ShipmentRequest::TO_ADDRESS ), true ) ) {
			$type = $data['delivery_type'];
		}

		if ( $delivery && ShipmentRequest::TO_OFFICE === $type && '' !== ( $data['office_code'] ?? '' ) && ( $data['office_code'] !== $delivery->office_code || $type !== $delivery->type ) ) {
			$office = $places->office( $data['office_code'] );
			if ( $office ) {
				$city     = $places->city( (int) $office['city_id'] );
				$delivery = new Delivery( $delivery->courier, $type, (int) $office['city_id'], (string) ( $city['name'] ?? $office['city'] ), (string) ( ( $city['post_code'] ?? '' ) ?: $office['post_code'] ), (string) $office['code'], (string) $office['name'], '', $delivery->country, $delivery->region, array(), ! empty( $office['is_locker'] ) );
				self::store_delivery( $order, $item, $delivery, ! empty( $office['is_locker'] ) );
				$changes[] = sprintf( /* translators: %s: office */ __( 'office %s', 'bulcommerce' ), $delivery->summary() );
			} else {
				// The typed code is not in the locally loaded nomenclature — the offices may not be synced
				// yet, or it is a brand-new office. Honour the merchant's code anyway (the courier validates
				// it when the waybill is created), keeping the town already known from the order, so a valid
				// code entered by hand is never silently dropped and the waybill is not left without an office.
				// Keep the locker flag already on the order: for a lockers-only courier the code is a locker,
				// and dropping the flag here would skip the locker-only service gating on the waybill.
				$was_locker = $delivery->is_locker;
				$delivery   = new Delivery( $delivery->courier, $type, $delivery->city_id, $delivery->city_name, $delivery->post_code, (string) $data['office_code'], $delivery->office_name, '', $delivery->country, $delivery->region, array(), $was_locker );
				self::store_delivery( $order, $item, $delivery, $was_locker );
				$changes[] = sprintf( /* translators: %s: office */ __( 'office %s', 'bulcommerce' ), $delivery->summary() );
			}
		} elseif ( $delivery && ShipmentRequest::TO_ADDRESS === $type ) {
			$city_id = '' !== ( $data['city_id'] ?? '' ) ? (int) $data['city_id'] : $delivery->city_id;
			$line    = array_key_exists( 'address_line', $data ) ? $data['address_line'] : $delivery->address_line;
			$city    = $places->city( $city_id );
			// Honour a typed locality id even when it is not in the local list (offices/localities not synced,
			// or a brand-new one), keeping the town name/post already known — the twin of the office branch, so
			// a hand-entered address is never silently dropped and the waybill is not built from the old town.
			if ( $city_id > 0 && '' !== $line && ( $city_id !== $delivery->city_id || $line !== $delivery->address_line || $type !== $delivery->type ) ) {
				$delivery = new Delivery( $delivery->courier, $type, $city_id, (string) ( $city['name'] ?? $delivery->city_name ), (string) ( $city['post_code'] ?? $delivery->post_code ), '', '', $line, $delivery->country, $delivery->region );
				self::store_delivery( $order, $item, $delivery, false );
				$changes[] = sprintf( /* translators: %s: address */ __( 'address %s', 'bulcommerce' ), $delivery->summary() );
			}
		}

		// What the waybill would use without choices, to keep only real changes.
		$old = self::options( $order );
		$order->update_meta_data( self::OPTIONS_META, array() );
		try {
			$auto = $delivery ? ( new WaybillService() )->request_for( $order, $delivery, true ) : null;
		} catch ( \Throwable ) {
			$auto = null;
		}
		$new = $old;

		if ( array_key_exists( 'weight', $data ) ) {
			$kg            = self::decimal( $data['weight'] );
			$new['weight'] = null !== $kg && $kg > 0 && ! ( $auto && abs( $auto->weight_kg - $kg ) < 0.0005 ) ? (string) round( $kg, 3 ) : '';
		}
		if ( array_key_exists( 'packs', $data ) && $profile->supports( 'multi_parcel' ) ) {
			$packs        = (int) $data['packs'];
			$new['packs'] = $packs >= 1 && ! ( $auto && $auto->pack_count === $packs ) ? (string) min( 20, $packs ) : '';
		}
		if ( array_key_exists( 'cod', $data ) ) {
			$amount = self::decimal( $data['cod'] );
			$minor  = null === $amount ? 0 : Money::to_minor( max( 0, $amount ) );
			if ( null === $amount ) {
				// Nothing typed: whatever the shipment works out to applies, as it always did.
				$new['cod']      = '';
				$new['cod_base'] = '';
			} else {
				// The computed amount it replaces: when that changes, the typed amount no longer applies.
				// With no preview to compare against - an order whose office is not chosen yet cannot be
				// quoted - there is no base, and recording one of zero made the typed amount differ from
				// every later computation, so it was dropped and the whole order total went on the waybill.
				$new['cod']      = null !== $auto && $auto->cod_minor === $minor ? '' : Money::to_decimal( $minor );
				$new['cod_base'] = '' === $new['cod'] || null === $auto ? '' : (string) $auto->cod_minor;
			}
		}
		if ( array_key_exists( 'description', $data ) ) {
			$new['description'] = $auto && $data['description'] === $auto->description ? '' : mb_substr( $data['description'], 0, 150 );
		}
		foreach ( array( 'length', 'width', 'height' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$cm          = self::decimal( $data[ $key ] );
				$new[ $key ] = null !== $cm && $cm > 0 ? (string) round( $cm, 1 ) : '';
			}
		}
		if ( array_key_exists( 'packaging', $data ) ) {
			$chosen            = \BulCommerce\Shipping\Packaging::find( $profile->packagings(), (string) $data['packaging'] );
			$new['packaging'] = $chosen ? $chosen['name'] : '';
			// The packaging's own size is not typed over it: the size fields stay empty and it applies.
			if ( $chosen && array( (string) $chosen['l'], (string) $chosen['w'], (string) $chosen['h'] ) === array( (string) ( $new['length'] ?? '' ), (string) ( $new['width'] ?? '' ), (string) ( $new['height'] ?? '' ) ) ) {
				$new['length'] = '';
				$new['width']  = '';
				$new['height'] = '';
			}
		}
		if ( array_key_exists( 'invoice', $data ) ) {
			$new['invoice'] = mb_substr( $data['invoice'], 0, 30 );
		}
		if ( array_key_exists( 'shipment_type', $data ) ) {
			$new['shipment_type'] = 'document' === $data['shipment_type'] ? 'document' : '';
		}
		if ( array_key_exists( 'compartment', $data ) ) {
			$new['compartment'] = in_array( (string) $data['compartment'], array( '1', '2', '3' ), true ) ? (string) $data['compartment'] : '';
		}
		if ( array_key_exists( 'partial', $data ) ) {
			$new['partial'] = 'yes' === $data['partial'] ? 'yes' : '';
		}
		if ( array_key_exists( 'two_way', $data ) && $profile->supports( 'two_way_shipment' ) ) {
			$new['two_way'] = 'yes' === $data['two_way'] ? 'yes' : '';
		}
		if ( array_key_exists( 'return_docs', $data ) && $profile->supports( 'return_documents' ) ) {
			$new['return_docs'] = 'yes' === $data['return_docs'] ? 'yes' : '';
		}
		if ( array_key_exists( 'declared', $data ) ) {
			$default         = $profile->declares_value( null !== $auto?->cod_minor ) ? 'yes' : 'no';
			$new['declared'] = in_array( $data['declared'], array( 'yes', 'no' ), true ) && $data['declared'] !== $default ? $data['declared'] : '';
		}
		if ( array_key_exists( 'payer', $data ) ) {
			$default      = self::default_payer( $order, $profile );
			$new['payer'] = in_array( $data['payer'], array( 'receiver', 'sender' ), true ) && $data['payer'] !== $default ? $data['payer'] : '';
		}
		if ( array_key_exists( 'inspection', $data ) ) {
			$default           = $profile->yes( 'allow_inspection' ) ? 'check' : 'none';
			$new['inspection'] = in_array( $data['inspection'], array( 'none', 'check', 'test' ), true ) && $data['inspection'] !== $default ? $data['inspection'] : '';
		}
		if ( array_key_exists( 'origin_type', $data ) || array_key_exists( 'origin_office', $data ) ) {
			$saved_type           = 'address' === $profile->get( 'origin_type' ) ? 'address' : 'office';
			$type_in              = in_array( $data['origin_type'] ?? '', array( 'office', 'address' ), true ) ? $data['origin_type'] : $saved_type;
			$office_in            = 'office' === $type_in ? ( $data['origin_office'] ?? '' ) : '';
			// A courier with places of its own accepts only one of them: a code it does not know makes
			// the waybill fail at the courier, which is a worse place to find out than here.
			$choices              = $profile->origin_choices();
			if ( $choices && '' !== $office_in && ! isset( $choices[ $office_in ] ) ) {
				$office_in = '';
			}
			if ( 'office' === $type_in && '' === $office_in && '' === $profile->get( 'sender_office_code' ) ) {
				$type_in = $saved_type; // an office without a chosen office cannot be sent from
			}
			$new['origin_type']   = $type_in !== $saved_type || ( 'office' === $type_in && '' !== $office_in && $office_in !== $profile->get( 'sender_office_code' ) ) ? $type_in : '';
			$new['origin_office'] = 'office' === $new['origin_type'] ? $office_in : '';
		}

		$order->update_meta_data( self::OPTIONS_META, array_filter( $new, static fn( $v ) => '' !== $v ) );
		if ( $new !== $old ) {
			$labels = array(
				'origin_type'   => __( 'send from', 'bulcommerce' ),
				'origin_office' => __( 'sender office', 'bulcommerce' ),
				'weight'        => __( 'weight', 'bulcommerce' ),
				'packs'         => __( 'parcels', 'bulcommerce' ),
				'shipment_type' => __( 'shipment type', 'bulcommerce' ),
				'compartment'   => __( 'locker compartment', 'bulcommerce' ),
				'packaging'     => __( 'packaging', 'bulcommerce' ),
				'length'        => __( 'length', 'bulcommerce' ),
				'width'         => __( 'width', 'bulcommerce' ),
				'height'        => __( 'height', 'bulcommerce' ),
				'description'   => __( 'description', 'bulcommerce' ),
				'cod'           => __( 'cash on delivery', 'bulcommerce' ),
				'declared'      => __( 'declared value', 'bulcommerce' ),
				'payer'         => __( 'courier fee paid by', 'bulcommerce' ),
				'inspection'    => __( 'inspection', 'bulcommerce' ),
				'partial'       => __( 'partial delivery', 'bulcommerce' ),
				'two_way'       => __( 'two-way shipment', 'bulcommerce' ),
				'return_docs'   => __( 'return of documents', 'bulcommerce' ),
				'invoice'       => __( 'invoice number', 'bulcommerce' ),
			);
			foreach ( $new as $key => $value ) {
				if ( isset( $labels[ $key ] ) && $value !== $old[ $key ] ) {
					$changes[] = $labels[ $key ] . ': ' . ( '' === $value ? __( 'default', 'bulcommerce' ) : $value );
				}
			}
		}
		return $changes;
	}

	private static function store_delivery( \WC_Order $order, \WC_Order_Item_Shipping $item, Delivery $delivery, bool $locker ): void {
		$order->update_meta_data( Delivery::ORDER_META, $delivery->to_array() );
		// A manually built order has no WooCommerce shipping address; mirror the delivery into it so the
		// order's "Shipping" panel, the order page and the emails are not blank. Only when it is empty, so a
		// checkout order (the buyer's own address) is never overwritten.
		if ( '' === $order->get_shipping_address_1() && '' === $order->get_shipping_city() ) {
			if ( '' === $order->get_shipping_first_name() && '' === $order->get_shipping_last_name() ) {
				$order->set_shipping_first_name( $order->get_billing_first_name() );
				$order->set_shipping_last_name( $order->get_billing_last_name() );
			}
			$order->set_shipping_address_1( ShipmentRequest::TO_OFFICE === $delivery->type ? trim( $delivery->office_name ) : trim( $delivery->address_line ) );
			$order->set_shipping_city( trim( (string) preg_replace( '/\s*\([^)]*\)\s*$/', '', $delivery->city_name ) ) );
			$order->set_shipping_postcode( $delivery->post_code );
			if ( '' !== $delivery->country ) {
				$order->set_shipping_country( $delivery->country );
			}
		}
		foreach ( self::LABEL_KEYS as $key ) {
			$item->delete_meta_data( $key );
		}
		$item->update_meta_data( ShipmentRequest::TO_OFFICE === $delivery->type ? ( $locker ? 'Автомат' : 'Офис' ) : 'Адрес', $delivery->summary() );
		$item->save();
	}

	/* ------------------------------------------------------------------ WooCommerce's item list text */

	/**
	 * @param int            $item_id
	 * @param \WC_Order_Item $item
	 */
	public function tidy_before_table( $item_id, $item ): void {
		if ( $item instanceof \WC_Order_Item_Shipping && current_user_can( 'edit_shop_orders' ) ) {
			self::tidy_items_meta( $item );
		}
	}

	public function items_saved( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( $order instanceof \WC_Order ) {
			foreach ( $order->get_items( 'shipping' ) as $item ) {
				self::tidy_items_meta( $item );
			}
		}
	}

	/** At the checkout, before the new item is saved with the order. */
	public static function tidy_items_meta_unsaved( \WC_Order_Item_Shipping $item ): void {
		foreach ( $item->get_meta_data() as $meta ) {
			if ( is_string( $meta->value ) && str_contains( $meta->value, '&times;' ) ) {
				$item->update_meta_data( $meta->key, str_replace( '&times;', '×', $meta->value ) );
			}
		}
	}

	/** WooCommerce stores the rate's item list with "&times;", which its edit box shows literally. */
	public static function tidy_items_meta( \WC_Order_Item_Shipping $item ): void {
		$changed = false;
		foreach ( $item->get_meta_data() as $meta ) {
			if ( is_string( $meta->value ) && str_contains( $meta->value, '&times;' ) ) {
				$item->update_meta_data( $meta->key, str_replace( '&times;', '×', $meta->value ), $meta->id );
				$changed = true;
			}
		}
		// Keep the shown "Courier fee" in step with the shipping the shop actually charged, so a
		// hand-edited shipping total does not leave a stale figure beside it. It is the buyer's full
		// price, so tax is included. With "the receiver pays" the fee is a separate amount the shop
		// does not collect (the item total is 0 by design) and free shipping keeps the courier's own
		// figure, so only a charged, shop-billed line is synced.
		$fee = (string) $item->get_meta( '_bulcom_courier_fee' );
		if ( '' !== $fee && 'yes' !== (string) $item->get_meta( '_bulcom_receiver_pays' ) ) {
			$charged = Money::to_minor( (float) $item->get_total() + (float) $item->get_total_tax() );
			if ( $charged > 0 && Money::to_minor( (float) $fee ) !== $charged ) {
				$item->update_meta_data( '_bulcom_courier_fee', Money::to_decimal( $charged ) );
				$changed = true;
			}
		}
		if ( $changed ) {
			$item->save();
		}
	}
}
