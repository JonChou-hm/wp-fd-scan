<?php
/**
 * Sales to companies registered for VAT in another EU member state. Two different operations,
 * never one "EU without VAT" switch:
 *
 *  - services to a taxable person: the place of supply is where the buyer is established
 *    (art. 21, par. 2 of the VAT Act), no Bulgarian VAT; the buyer accounts for it (reverse charge);
 *  - goods dispatched from Bulgaria to another member state for such a buyer: intra-Community
 *    supply (art. 7, par. 1), zero rate under art. 53, par. 1 — only when the goods really leave
 *    Bulgaria, which a VAT number alone does not prove.
 *
 * VIES confirms that the buyer's VAT number is registered; it says nothing about the nature of the
 * supply. So the regime is worked out per line (a virtual product is a service, anything shipped is
 * goods, delivery and fees follow the goods), stored on the order when it is placed so later settings
 * never change it, and the merchant can override it on the order before the invoice is issued.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Company\VatNumber;
use BulCommerce\Company\ViesClient;
use BulCommerce\Company\ViesResult;
use BulCommerce\Documents\OrderLines;
use BulCommerce\Settings;

final class EuVatRegime {

	public const DOMESTIC   = 'domestic';
	public const SERVICE_RC = 'eu_service_reverse_charge';
	public const ICS        = 'eu_intra_community_supply';

	/** What the merchant chose on the order: the rules, all with Bulgarian VAT, or the EU regime. */
	public const AUTO          = 'auto';
	public const FORCE_DOMESTIC = 'domestic';
	public const FORCE_EU      = 'eu';

	public const META = '_bulcom_vat_regime';

	/** On each line: its regime as decided when the order was placed. */
	public const ITEM_META = '_bulcom_vat_regime';

	private const SESSION = 'bulcom_eu_vat';

	/** EU member states by ISO code (Greece's VAT prefix is EL). Northern Ireland (XI) is left to the merchant. */
	private const MEMBER_STATES = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );

	/**
	 * The EU member states, for the parts of the plugin that must know them without WooCommerce.
	 *
	 * @return string[]
	 */
	public static function member_states(): array {
		return self::MEMBER_STATES;
	}

	/** Whether this ISO country code is an EU member state. Greece's VAT prefix EL counts as GR. */
	public static function is_member_state( string $country ): bool {
		$country = strtoupper( trim( $country ) );
		return in_array( 'EL' === $country ? 'GR' : $country, self::MEMBER_STATES, true );
	}

	public function register(): void {
		// Placing the order decides, before any payment is taken and before a document issued at placement.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_placed' ), 5, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_placed' ), 5 );
		// Recalculating an order in the admin keeps its regime.
		add_action( 'woocommerce_order_item_after_calculate_taxes', array( $this, 'item_taxes' ), 30 );
		add_action( 'woocommerce_order_item_shipping_after_calculate_taxes', array( $this, 'item_taxes' ), 30 );
		add_action( 'woocommerce_order_item_fee_after_calculate_taxes', array( $this, 'item_taxes' ), 30 );
		// The classic checkout shows it while the buyer fills in the form.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'preview' ) );
		add_filter( 'woocommerce_cart_totals_get_item_tax_rates', array( $this, 'cart_item_rates' ), 30, 2 );
		add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', array( $this, 'cart_fee_taxes' ), 30 );
		add_filter( 'woocommerce_cart_shipping_packages', array( $this, 'cart_packages' ), 30 );
		add_filter( 'woocommerce_package_rates', array( $this, 'cart_shipping_rates' ), 30 );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'refresh_on_change' ), 30 );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_block_checkout' ) );
		add_action( 'woocommerce_thankyou', array( self::class, 'forget_check' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_block_checkout();
		}
	}

	/** The classic checkout recalculates when the invoice box or the VAT number changes. */
	public function refresh_on_change( $fields ) {
		if ( self::enabled() && is_array( $fields ) ) {
			foreach ( array( 'bulcom_wants_invoice', 'bulcom_vat_number' ) as $key ) {
				if ( isset( $fields['billing'][ $key ] ) ) {
					$fields['billing'][ $key ]['class'][] = 'update_totals_on_change';
				}
			}
		}
		return $fields;
	}

	public static function enabled(): bool {
		return Settings::yes( 'eu_vat_regime' ) && Settings::vat_registered();
	}

	/**
	 * The rule itself.
	 *
	 * @param string $vat_country  the buyer's VAT number prefix ("EL" for Greece)
	 * @param bool   $vies_valid   VIES confirmed the number
	 * @param string $ship_country where the goods go (ISO)
	 * @return array{services:string,goods:string}
	 */
	public static function decide( string $vat_country, bool $vies_valid, string $ship_country, string $override = self::AUTO ): array {
		if ( self::FORCE_DOMESTIC === $override ) {
			return array( 'services' => self::DOMESTIC, 'goods' => self::DOMESTIC );
		}
		if ( self::FORCE_EU === $override ) {
			return array( 'services' => self::SERVICE_RC, 'goods' => self::ICS );
		}
		$vat_country  = 'EL' === strtoupper( $vat_country ) ? 'GR' : strtoupper( $vat_country );
		$ship_country = strtoupper( $ship_country );
		if ( ! $vies_valid || 'BG' === $vat_country || ! in_array( $vat_country, self::MEMBER_STATES, true ) ) {
			return array( 'services' => self::DOMESTIC, 'goods' => self::DOMESTIC );
		}
		return array(
			'services' => self::SERVICE_RC,
			'goods'    => 'BG' !== $ship_country && in_array( $ship_country, self::MEMBER_STATES, true ) ? self::ICS : self::DOMESTIC,
		);
	}

	/**
	 * The regime stored on the order; orders placed without one are domestic.
	 *
	 * @return array{services:string,goods:string,source:string,vat_number:string,vies:string,ship_country:string,at:string}
	 */
	public static function for_order( \WC_Order $order ): array {
		$stored = $order->get_meta( self::META );
		$base   = array(
			'services'     => self::DOMESTIC,
			'goods'        => self::DOMESTIC,
			'source'       => self::AUTO,
			'vat_number'   => '',
			'vies'         => '',
			'ship_country' => '',
			'at'           => '',
			'rule'         => array(),
		);
		return is_array( $stored ) ? array_merge( $base, array_intersect_key( $stored, $base ) ) : $base;
	}

	public static function applies( array $regime ): bool {
		return self::DOMESTIC !== $regime['services'] || self::DOMESTIC !== $regime['goods'];
	}

	/** Where the goods of the order go: the delivery address, or the billing one when there is none. */
	private static function ship_country( \WC_Order $order ): string {
		return strtoupper( (string) ( $order->get_shipping_country() ?: $order->get_billing_country() ) );
	}

	/**
	 * Works the regime out for the order from its buyer details (checking the number in VIES
	 * when the checkout did not) and stores it.
	 */
	public static function decide_for_order( \WC_Order $order, string $override = self::AUTO ): array {
		$details = BuyerDetails::from_order( $order );
		$vat     = $details->wants_invoice ? VatNumber::parse( $details->vat_number ) : null;
		$vies    = '';
		if ( self::FORCE_EU !== $override && self::FORCE_DOMESTIC !== $override && $vat && 'BG' !== $vat->country && self::enabled() ) {
			$result = $details->vies ?? ( new ViesClient() )->check( $vat );
			$vies   = $result->status;
		}
		$rule = ( self::enabled() || self::FORCE_EU === $override ) && ( $vat || self::FORCE_EU === $override )
			? self::decide( $vat ? $vat->country : '', ViesResult::VALID === $vies, self::ship_country( $order ), $override )
			: self::decide( '', false, '', self::FORCE_DOMESTIC );
		// The rule for both kinds is kept: a line of the other kind added to the order later follows it.
		$full = $rule;
		// Only what the order holds: a services-only order is no intra-Community supply, and the other way round.
		$kinds = self::kinds( $order );
		if ( ! $kinds['services'] ) {
			$rule['services'] = self::DOMESTIC;
		}
		if ( ! $kinds['goods'] ) {
			$rule['goods'] = self::DOMESTIC;
		}
		$regime = $rule + array(
			'rule'         => $full,
			'source'       => $override,
			'vat_number'   => $vat ? (string) $vat : '',
			'vies'         => $vies,
			'ship_country' => self::ship_country( $order ),
			'at'           => current_datetime()->format( 'Y-m-d H:i:s' ),
		);
		$order->update_meta_data( self::META, $regime );
		// Each line keeps its regime: a product later deleted or turned virtual does not change it.
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$item->update_meta_data( self::ITEM_META, self::item_regime( $item, $regime, $order, false ) );
			$item->save_meta_data();
		}
		return $regime;
	}

	/** @return array{services:bool,goods:bool} which kinds of products the order holds */
	private static function kinds( \WC_Order $order ): array {
		$kinds = array( 'services' => false, 'goods' => false );
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$kinds[ self::is_service( $item ) ? 'services' : 'goods' ] = true;
		}
		return $kinds;
	}

	/** Goods are what is shipped; a virtual product is a service. */
	private static function is_service( \WC_Order_Item $item ): bool {
		$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
		return $product instanceof \WC_Product && $product->is_virtual();
	}

	private static function has_goods( \WC_Order $order ): bool {
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! self::is_service( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** The regime of one line: products by their nature, delivery and fees with the goods. */
	public static function item_regime( \WC_Order_Item $item, array $regime, ?\WC_Order $order = null, bool $recorded = true ): string {
		$stored = $recorded ? (string) $item->get_meta( self::ITEM_META ) : '';
		if ( in_array( $stored, array( self::DOMESTIC, self::SERVICE_RC, self::ICS ), true ) ) {
			return $stored;
		}
		if ( $recorded && isset( $regime['rule']['services'], $regime['rule']['goods'] ) ) {
			$regime = $regime['rule'] + $regime; // a line added after placement: the rule, not the order's narrowed view
		}
		if ( $item instanceof \WC_Order_Item_Product ) {
			return self::is_service( $item ) ? $regime['services'] : $regime['goods'];
		}
		$order = $order ?? $item->get_order();
		return $order instanceof \WC_Order && ! self::has_goods( $order ) ? $regime['services'] : $regime['goods'];
	}

	/** @param \WC_Order|int $order_or_id */
	public function on_placed( $order_or_id, $posted = null, $maybe_order = null ): void {
		$order = $maybe_order instanceof \WC_Order ? $maybe_order : ( $order_or_id instanceof \WC_Order ? $order_or_id : wc_get_order( (int) $order_or_id ) );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		// What the checkout showed. It is kept until the order is paid (a declined card sends the buyer
		// back to the same checkout) and forgotten on the thank-you page.
		$preview = self::session_regime();
		$details = BuyerDetails::from_order( $order );
		$vat     = $details->wants_invoice ? VatNumber::parse( $details->vat_number ) : null;
		if ( ! self::enabled() || ! $vat || 'BG' === $vat->country ) {
			// The cart went without VAT on a preview that no longer holds (the buyer changed the details): charge it.
			if ( is_array( $preview ) && self::applies( $preview + array( 'services' => self::DOMESTIC, 'goods' => self::DOMESTIC ) ) ) {
				self::apply_taxes( $order, self::decide( '', false, '', self::FORCE_DOMESTIC ), true );
				$order->save();
			}
			return;
		}
		$regime = self::decide_for_order( $order );
		self::apply_taxes( $order, $regime, is_array( $preview ) && ( ( $preview['services'] ?? '' ) !== $regime['services'] || ( $preview['goods'] ?? '' ) !== $regime['goods'] ) );
		self::note( $order, $regime );
		$order->save();
	}

	/** Takes WooCommerce's tax off the lines the regime frees of Bulgarian VAT (and back on for the others). */
	public static function apply_taxes( \WC_Order $order, array $regime, bool $recalculate = false ): void {
		if ( OrderLines::MODE_WC !== OrderLines::mode( $order ) ) {
			return; // no WooCommerce tax: the document puts those lines at 0%
		}
		if ( $recalculate ) {
			$order->calculate_totals( true ); // item_taxes() strips what the regime frees; the loop below makes sure
		}
		$changed = false;
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			if ( self::DOMESTIC !== self::item_regime( $item, $regime, $order ) && (float) $item->get_total_tax() ) {
				$item->set_taxes( false );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->update_taxes();
			$order->calculate_totals( false );
		}
	}

	/** @param \WC_Order_Item $item */
	public function item_taxes( $item ): void {
		$order = $item instanceof \WC_Order_Item ? $item->get_order() : null;
		if ( ! $order instanceof \WC_Order || ! $order->meta_exists( self::META ) ) {
			return;
		}
		if ( self::DOMESTIC !== self::item_regime( $item, self::for_order( $order ), $order ) ) {
			$item->set_taxes( false );
		}
	}

	private static function note( \WC_Order $order, array $regime ): void {
		if ( self::DOMESTIC !== $regime['services'] ) {
			$order->add_order_note( sprintf( /* translators: %s: VAT number */ __( '[BulCommerce] Services to %s are without Bulgarian VAT: place of supply in another EU country (art. 21, par. 2 of the VAT Act), reverse charge. Include them in the VIES declaration.', 'bulcommerce' ), $regime['vat_number'] ) );
		}
		if ( self::ICS === $regime['goods'] ) {
			$order->add_order_note( sprintf( /* translators: 1: VAT number, 2: country */ __( '[BulCommerce] Goods to %1$s, sent to %2$s: intra-Community supply at 0%% (art. 7 and art. 53, par. 1 of the VAT Act), in the VIES declaration. Keep the documents that prove the transport to the other member state; without them the 0%% rate does not hold.', 'bulcommerce' ), $regime['vat_number'], $regime['ship_country'] ) );
		}
		if ( ViesResult::UNAVAILABLE === $regime['vies'] ) {
			$order->add_order_note( __( '[BulCommerce] VIES could not be reached, so the order was charged Bulgarian VAT. After checking the VAT number you can switch the order to the EU regime before issuing the invoice.', 'bulcommerce' ) );
		}
	}

	/** Legal notes for the document. */
	public static function notes( array $regime, ?array $lines = null ): array {
		// With the document's lines: each basis names the lines it covers, and only a basis some line uses is printed.
		$rows = array( self::SERVICE_RC => array(), self::ICS => array() );
		if ( null !== $lines ) {
			foreach ( array_values( $lines ) as $i => $line ) {
				$tag = (string) ( ( (array) $line )['vat_regime'] ?? '' );
				if ( isset( $rows[ $tag ] ) ) {
					$rows[ $tag ][] = $i + 1;
				}
			}
		}
		$which = static fn( array $numbers ): string => $numbers ? ( 1 === count( $numbers ) ? 'Ред ' : 'Редове ' ) . implode( ', ', $numbers ) . ': ' : '';
		$notes = array();
		// With lines, the lines decide (a line added after placement may be of the other kind).
		if ( null === $lines ? self::DOMESTIC !== $regime['services'] : (bool) $rows[ self::SERVICE_RC ] ) {
			$notes[] = $which( $rows[ self::SERVICE_RC ] ) . 'ДДС не се начислява - услуга с място на изпълнение в друга държава членка, чл. 21, ал. 2 от ЗДДС. Обратно начисляване / Reverse charge (данъкът се дължи от получателя).';
		}
		if ( null === $lines ? self::ICS === $regime['goods'] : (bool) $rows[ self::ICS ] ) {
			$notes[] = $which( $rows[ self::ICS ] ) . 'Вътреобщностна доставка на стоки по чл. 7, ал. 1 от ЗДДС - нулева ставка по чл. 53, ал. 1 от ЗДДС.';
		}
		return $notes;
	}

	/** What the VAT column shows for a line: nothing is charged under reverse charge, it is not a 0% rate. */
	public static function rate_cell( array $line ): ?string {
		return self::SERVICE_RC === ( $line['vat_regime'] ?? '' ) ? '-' : null;
	}

	/**
	 * The VAT summary of a document: each rate's base and VAT, with the 0% group split into the
	 * intra-Community supply (0% under art. 53), the reverse-charged services (no Bulgarian VAT, no
	 * VAT row) and any other 0% lines.
	 *
	 * @return array<int,array{0:string,1:int}> label, amount in minor units (unsigned)
	 */
	public static function summary_rows( array $payload ): array {
		$split = array( self::SERVICE_RC => 0, self::ICS => 0 );
		foreach ( (array) ( $payload['lines'] ?? array() ) as $line ) {
			$line = (array) $line;
			$tag  = (string) ( $line['vat_regime'] ?? '' );
			if ( isset( $split[ $tag ] ) && 0 === (int) ( $line['rate_bp'] ?? 0 ) ) {
				$split[ $tag ] += (int) ( $line['net_minor'] ?? 0 );
			}
		}
		$rows = array();
		foreach ( (array) ( $payload['groups'] ?? array() ) as $group ) {
			$bp   = (int) $group['rate_bp'];
			$rate = Rate::label( $bp );
			$base = (int) $group['base_minor'];
			if ( 0 === $bp ) {
				if ( $split[ self::ICS ] ) {
					$rows[] = array( 'Данъчна основа 0% (ВОД)', $split[ self::ICS ] );
					$rows[] = array( 'ДДС 0%', 0 );
				}
				if ( $split[ self::SERVICE_RC ] ) {
					$rows[] = array( 'Основа по чл. 21, ал. 2 (обр. начисл.)', $split[ self::SERVICE_RC ] );
				}
				$base -= $split[ self::ICS ] + $split[ self::SERVICE_RC ];
				if ( 0 === $base && ( $split[ self::ICS ] || $split[ self::SERVICE_RC ] ) ) {
					continue;
				}
			}
			$rows[] = array( 'Данъчна основа ' . $rate . '%', $base );
			$rows[] = array( 'ДДС ' . $rate . '%', (int) $group['vat_minor'] );
		}
		return $rows;
	}

	/** A short name of the regime, for lists and exports. */
	public static function label( array $regime ): string {
		$parts = array();
		if ( self::DOMESTIC !== $regime['services'] ) {
			$parts[] = __( 'EU services, reverse charge', 'bulcommerce' );
		}
		if ( self::ICS === $regime['goods'] ) {
			$parts[] = __( 'intra-Community supply', 'bulcommerce' );
		}
		return implode( ' + ', $parts );
	}

	// ── Classic checkout preview ────────────────────────────────────────────

	/** @param string $post_data the checkout form, URL-encoded */
	public function preview( $post_data ): void {
		parse_str( (string) $post_data, $form );
		$check = self::check_buyer( ! empty( $form['bulcom_wants_invoice'] ), (string) ( $form['bulcom_vat_number'] ?? '' ) );
		if ( $check && ViesResult::VALID !== $check['status'] && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( self::status_message( $check['status'] ), 'notice' );
		}
	}

	/**
	 * The buyer's VAT number as the checkout has it now: checked in VIES and kept in the shop session,
	 * so the cart is worked out without Bulgarian VAT from here on (classic and block checkout alike).
	 *
	 * @return array{number:string,country:string,status:string}|null null when there is nothing to check
	 */
	public static function check_buyer( bool $wants_invoice, string $vat_number ): ?array {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return null;
		}
		$vat   = self::enabled() && $wants_invoice ? VatNumber::parse( $vat_number ) : null;
		$check = null;
		if ( $vat && 'BG' !== $vat->country ) {
			$known = self::session_check();
			if ( $known && ( $known['number'] ?? '' ) === (string) $vat && ( ViesResult::UNAVAILABLE !== $known['status'] || time() - (int) ( $known['at'] ?? 0 ) < MINUTE_IN_SECONDS ) ) {
				// The same number as a moment ago (the checkout refreshes for any change): no new VIES call,
				// and an outage is asked about again only after a minute.
				return $known;
			}
			$cached = is_array( get_transient( 'bulcom_vies_' . md5( (string) $vat ) ) );
			// VIES is asked on the shop's behalf: an uncached number counts against the same kind of limits as
			// the company lookup; beyond them the answer is "cannot be checked now" (VAT stays).
			$allowed = $cached || \BulCommerce\Support\RateLimit::hit(
				array(
					'euvat:session:' . WC()->session->get_customer_id() => 20,
					'euvat:ip:' . \BulCommerce\Support\RateLimit::client_ip() => 60,
					'euvat:all'                                         => 600,
				)
			);
			$check = array(
				'number'  => (string) $vat,
				'country' => $vat->country,
				'status'  => $allowed ? ( new ViesClient() )->check( $vat )->status : ViesResult::UNAVAILABLE,
				'at'      => time(),
			);
		}
		WC()->session->set( self::SESSION, $check );
		return $check;
	}

	/** What the buyer is told about the VIES answer; an outage is never called an invalid number. */
	public static function status_message( string $status ): string {
		return match ( $status ) {
			ViesResult::VALID   => __( 'VAT number confirmed in VIES: the order is without Bulgarian VAT (reverse charge / intra-Community supply).', 'bulcommerce' ),
			ViesResult::INVALID => __( 'The EU VIES system reports this VAT number as not valid, so Bulgarian VAT is charged.', 'bulcommerce' ),
			default             => __( 'The VAT number cannot be checked in VIES right now, so Bulgarian VAT is charged. Try again in a few minutes.', 'bulcommerce' ),
		};
	}

	/** The order is done: the next checkout starts without the VIES answer. */
	public static function forget_check(): void {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION, null );
		}
	}

	/** The last VIES answer of this checkout, for the block checkout's message. */
	public static function session_check(): ?array {
		$check = function_exists( 'WC' ) && WC()->session ? WC()->session->get( self::SESSION ) : null;
		return is_array( $check ) && isset( $check['country'], $check['status'] ) ? $check : null;
	}

	/** The regime the checkout works with: the VIES answer against where the goods go now. */
	private static function session_regime(): ?array {
		$check = self::session_check();
		if ( ! $check ) {
			return null;
		}
		$customer = WC()->customer;
		$ship     = $customer ? (string) ( $customer->get_shipping_country() ?: $customer->get_billing_country() ) : '';
		$rule     = self::decide( $check['country'], ViesResult::VALID === $check['status'], $ship );
		return self::applies( $rule ) ? $rule : null;
	}

	private static function preview_regime(): ?array {
		// The shop's cart pages and the checkout's own requests (classic AJAX, block Store API).
		$context = is_checkout() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		return self::enabled() && $context ? self::session_regime() : null;
	}

	/** Block checkout: the VAT number typed is sent here, and the cart comes back recalculated. */
	public function register_block_checkout(): void {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => 'bulcom-eu-vat',
					'callback'  => static function ( $data ): void {
						$data = is_array( $data ) ? $data : array();
						self::check_buyer( ! empty( $data['wants_invoice'] ), sanitize_text_field( (string) ( $data['vat_number'] ?? '' ) ) );
					},
				)
			);
		}
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => 'bulcom-eu-vat',
					'data_callback'   => static function (): array {
						$check = self::enabled() ? self::session_check() : null;
						return $check
							? array(
								'number'  => $check['number'],
								'status'  => $check['status'],
								'message' => self::status_message( $check['status'] ),
							)
							: array( 'number' => '', 'status' => '', 'message' => '' );
					},
					'schema_callback' => static fn(): array => array(
						'number'  => array( 'type' => 'string', 'readonly' => true ),
						'status'  => array( 'type' => 'string', 'readonly' => true ),
						'message' => array( 'type' => 'string', 'readonly' => true ),
					),
					'schema_type'     => ARRAY_A,
				)
			);
		}
	}

	private static function cart_has_goods(): bool {
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $line ) {
			if ( isset( $line['data'] ) && $line['data'] instanceof \WC_Product && ! $line['data']->is_virtual() ) {
				return true;
			}
		}
		return false;
	}

	/** @param object $item a cart totals item */
	public function cart_item_rates( $rates, $item = null ) {
		$regime  = self::preview_regime();
		$product = is_object( $item ) && isset( $item->product ) ? $item->product : null;
		if ( ! $regime || ! $product instanceof \WC_Product ) {
			return $rates;
		}
		return self::DOMESTIC !== ( $product->is_virtual() ? $regime['services'] : $regime['goods'] ) ? array() : $rates;
	}

	public function cart_fee_taxes( $taxes ) {
		$regime = self::preview_regime();
		if ( ! $regime ) {
			return $taxes;
		}
		return self::DOMESTIC !== ( self::cart_has_goods() ? $regime['goods'] : $regime['services'] ) ? array() : $taxes;
	}

	/** The regime is part of the package, so rates worked out with or without VAT are not mixed up. */
	public function cart_packages( $packages ) {
		$regime = self::preview_regime();
		if ( ! is_array( $packages ) ) {
			return $packages;
		}
		foreach ( $packages as $i => $package ) {
			if ( is_array( $package ) ) {
				$packages[ $i ]['bulcom_eu_vat'] = $regime ? $regime['goods'] : '';
			}
		}
		return $packages;
	}

	public function cart_shipping_rates( $rates ) {
		$regime = self::preview_regime();
		if ( ! $regime || self::ICS !== $regime['goods'] || ! is_array( $rates ) ) {
			return $rates;
		}
		foreach ( $rates as $rate ) {
			if ( $rate instanceof \WC_Shipping_Rate ) {
				$rate->set_taxes( array() );
			}
		}
		return $rates;
	}
}
