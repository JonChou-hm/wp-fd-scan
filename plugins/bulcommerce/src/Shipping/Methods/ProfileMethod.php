<?php
/**
 * A courier shipping method backed by a CourierProfile.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

use BulCommerce\Shipping\Address;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;

abstract class ProfileMethod extends CourierMethod {

	abstract protected function courier_key(): string;

	/**
	 * A method named just after the courier ("Econt") says which kind it is, so two options
	 * of one courier can be told apart on every checkout and on the order.
	 */
	protected function display_title(): string {
		$title = trim( (string) $this->title );
		if ( '' === $title || mb_strtolower( $title ) !== mb_strtolower( $this->profile()->name() ) ) {
			return (string) $this->title;
		}
		return $title . ' - ' . \BulCommerce\Shipping\Checkout\DeliveryDisplay::kind_label( $this );
	}

	public function profile(): CourierProfile {
		return CourierProfiles::get( $this->courier_key() );
	}

	public function courier_id(): string {
		return $this->courier_key();
	}

	protected function courier_ready(): bool {
		return $this->profile()->ready();
	}

	protected function needs_picker(): bool {
		return ! $this instanceof UsesOrderAddress && ! $this->profile()->uses_wc_address();
	}

	protected function shows_delivery_date(): bool {
		return $this->profile()->supports( 'delivery_date' ) && $this->profile()->yes( 'show_delivery_date' );
	}

	protected function delivery_date_text( string $date, array $selection ): string {
		return trim( \BulCommerce\Shipping\Checkout\DeliveryDates::text( $date ) . ' ' . \BulCommerce\Shipping\Checkout\DeliveryDates::serving_days( $this->profile(), (int) ( $selection['city_id'] ?? 0 ) ) );
	}

	protected function supports_live_quote(): bool {
		return $this->profile()->supports( 'live_quote' );
	}

	protected function max_weight_kg(): ?float {
		return $this->profile()->max_weight_kg();
	}

	protected function max_cod_minor(): ?int {
		return $this->profile()->max_cod_minor();
	}

	protected function default_item_weight(): float {
		return $this->profile()->default_item_weight();
	}

	protected function receiver_pays_courier(): bool {
		return $this->profile()->receiver_pays();
	}

	protected function charges_when_prepaid(): bool {
		return $this->profile()->charges_when_prepaid();
	}

	protected function fixed_receiver(): bool {
		return $this->profile()->receiver_fixed();
	}

	protected function folds_into_cod(): bool {
		return $this->profile()->may_fold_delivery_into_cod();
	}

	public function is_available( $package ) {
		// A courier sends only where it delivers, whatever the shipping zone around it covers.
		if ( ! $this->profile()->delivers_to( (string) ( $package['destination']['country'] ?? '' ) ) ) {
			return false;
		}
		return parent::is_available( $package );
	}

	protected function quote_request( float $weight_kg, ?int $cod_minor, int $goods_minor, array $selection ): ShipmentRequest {
		$profile = $this->profile();
		$city    = $profile->nomenclature()->city( (int) $selection['city_id'] );
		if ( ! $city ) {
			throw CourierError::config( 'unknown locality' );
		}
		$office = ShipmentRequest::TO_OFFICE === $this->destination_type() ? $profile->nomenclature()->office( (string) $selection['office_code'] ) : null;

		$customer = function_exists( 'WC' ) && WC()->customer ? WC()->customer : null;
		$name     = $customer ? trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() ) : '';
		$phone    = $customer ? trim( $customer->get_billing_phone() ) : '';

		return $profile->request(
			array(
				// Couriers price by locality, office and services; the receiver identity is a placeholder.
				'name'  => '' !== $name ? $name : 'Клиент',
				'phone' => '' !== $phone ? $phone : $profile->get( 'sender_phone' ),
				'email' => '',
			),
			$this->destination_type(),
			(string) ( $office['code'] ?? '' ),
			ShipmentRequest::TO_ADDRESS === $this->destination_type() ? new Address( $city['name'], $city['post_code'], '', '', '', '', 'BGR', $city['id'] ) : null,
			$weight_kg,
			$cod_minor && $cod_minor > 0 ? $cod_minor : null,
			$goods_minor,
			get_woocommerce_currency(),
			'quote',
			(bool) ( $office['is_locker'] ?? false ),
			1,
			max( 1, $this->quote_packs ),
			$this->quote_parcel_weights,
			// For a courier that wants the contents described with the price, as with the waybill.
			array( 'packing_items' => $this->quote_items ) + $this->default_box()
		);
	}

	/**
	 * The courier settings' default box, as the waybill will have it (a courier that prices by size,
	 * or needs it, gets the same size for the checkout price).
	 *
	 * @return array{length?:string,width?:string,height?:string}
	 */
	private function default_box(): array {
		// Accurate pricing / a split set the box for this package in calculate_shipping(); otherwise the
		// courier settings' own default box. Reading the computed box here lets quote_request() use it.
		return $this->quote_box ?: $this->configured_box();
	}

	/**
	 * The box from the courier settings (default length/width/height), independent of the computed
	 * $this->quote_box, so split_box() can fall back to it while quote_box is still being assigned.
	 *
	 * @return array{length?:string,width?:string,height?:string}
	 */
	private function configured_box(): array {
		$profile = $this->profile();
		if ( ! $profile->supports( 'dimensions' ) ) {
			return array();
		}
		$size = array_map( static fn( $key ) => (float) str_replace( ',', '.', $profile->get( $key ) ), array( 'length' => 'default_length', 'width' => 'default_width', 'height' => 'default_height' ) );
		return min( $size ) > 0 ? array_map( 'strval', $size ) : array();
	}

	protected function quote_box_for( array $package ): array {
		$profile = $this->profile();
		$mode    = $profile->accurate_pricing_mode();
		if ( 'off' === $mode ) {
			return array();
		}
		if ( 'over7' === $mode && $this->package_weight( $package ) <= $profile->accurate_pricing_min_kg() ) {
			// A parcel at or under the threshold is billed by its physical weight whatever its size, so its
			// box is left out: sending it would only quote a volumetric weight the courier will not charge.
			return array();
		}
		$box = \BulCommerce\Shipping\WaybillService::box_from_products( self::package_products( $package ) );
		return $box ? array( 'length' => (string) $box[0], 'width' => (string) $box[1], 'height' => (string) $box[2] ) : array();
	}

	/**
	 * The single-parcel box (cm) for a point's size-limit check: the box the products make, else the
	 * courier settings' default box, else null when neither is known.
	 *
	 * @param array<string,mixed> $package
	 * @return array{0:float,1:float,2:float}|null
	 */
	protected function parcel_box_cm( array $package ): ?array {
		$box = \BulCommerce\Shipping\WaybillService::box_from_products( self::package_products( $package ) );
		if ( $box ) {
			return array( (float) $box[0], (float) $box[1], (float) $box[2] );
		}
		$configured = $this->configured_box();
		return $configured ? array( (float) $configured['length'], (float) $configured['width'], (float) $configured['height'] ) : null;
	}

	protected function split_plan( array $package, float $weight ): array {
		$profile = $this->profile();
		if ( ! $profile->splits_parcels() ) {
			return array( 'packs' => 1, 'weights' => array() );
		}
		$volume = \BulCommerce\Shipping\WaybillService::products_volume_cm3( self::package_products( $package ) );
		return \BulCommerce\Shipping\ParcelSplit::plan( $weight, $volume, $profile->split_products_kg(), $profile->box_volume_cm3() );
	}

	protected function split_box(): array {
		$profile = $this->profile();
		$box     = $profile->largest_packaging();
		if ( $box ) {
			return array( 'length' => (string) $box['l'], 'width' => (string) $box['w'], 'height' => (string) $box['h'] );
		}
		return $this->configured_box(); // split only by weight: the courier's default box (not the computed one)
	}

	/**
	 * The shippable products of a cart package as [product, quantity] pairs.
	 *
	 * @param array<string,mixed> $package
	 * @return array<int,array{0:\WC_Product,1:float}>
	 */
	private static function package_products( array $package ): array {
		$products = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$product = $line['data'] ?? null;
			if ( $product instanceof \WC_Product && $product->needs_shipping() ) {
				$products[] = array( $product, (float) ( $line['quantity'] ?? 1 ) );
			}
		}
		return $products;
	}

	protected function quote_with( ShipmentRequest $request ): Quote {
		return $this->profile()->courier()->quote( $request );
	}

	protected function quote_cache_identity( ShipmentRequest $request ): string {
		return $this->profile()->quote_identity( $request );
	}
}
