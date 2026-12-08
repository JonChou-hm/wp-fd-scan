<?php
/**
 * Reads WooCommerce Shipment Tracking / Advanced Shipment Tracking data.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Mapping;

use DisputeGuard\WooCommerce\Support\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Normalises the `_wc_shipment_tracking_items` order meta written by both
 * WooCommerce Shipment Tracking and Advanced Shipment Tracking (AST).
 */
class ShipmentTracking {

	const META_KEY = '_wc_shipment_tracking_items';

	/**
	 * Tracking URL templates for common providers (Shipment Tracking / AST provider slugs).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	const PROVIDERS = array(
		'ups'                 => array( 'UPS', 'https://www.ups.com/track?tracknum=%s' ),
		'usps'                => array( 'USPS', 'https://tools.usps.com/go/TrackConfirmAction?tLabels=%s' ),
		'fedex'               => array( 'FedEx', 'https://www.fedex.com/fedextrack/?trknbr=%s' ),
		'dhl'                 => array( 'DHL', 'https://www.dhl.com/en/express/tracking.html?AWB=%s' ),
		'dhl-express'         => array( 'DHL Express', 'https://www.dhl.com/en/express/tracking.html?AWB=%s' ),
		'dhl-us'              => array( 'DHL eCommerce', 'https://webtrack.dhlecs.com/?trackingnumber=%s' ),
		'canada-post'         => array( 'Canada Post', 'https://www.canadapost-postescanada.ca/track-reperage/en#/search?searchFor=%s' ),
		'royal-mail'          => array( 'Royal Mail', 'https://www.royalmail.com/track-your-item#/tracking-results/%s' ),
		'australia-post'      => array( 'Australia Post', 'https://auspost.com.au/mypost/track/#/details/%s' ),
		'new-zealand-post'    => array( 'NZ Post', 'https://www.nzpost.co.nz/tools/tracking?trackid=%s' ),
		'dpd'                 => array( 'DPD', 'https://tracking.dpd.de/parcelstatus?query=%s' ),
		'dpd-uk'              => array( 'DPD UK', 'https://track.dpd.co.uk/parcels/%s' ),
		'postnl'              => array( 'PostNL', 'https://postnl.nl/tracktrace/?B=%s' ),
		'deutsche-post-dhl'   => array( 'Deutsche Post DHL', 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=%s' ),
		'la-poste-colissimo'  => array( 'La Poste Colissimo', 'https://www.laposte.fr/outils/suivre-vos-envois?code=%s' ),
		'purolator'           => array( 'Purolator', 'https://www.purolator.com/en/shipping/tracker?pin=%s' ),
		'evri'                => array( 'Evri', 'https://www.evri.com/track/parcel/%s' ),
	);

	/**
	 * Normalised tracking entries for an order, oldest first.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, array{carrier: string|null, tracking_number: string, tracking_url: string|null, shipped_at: string|null, tracking_id: string|null}>
	 */
	public function items( $order ): array {
		$raw = $order->get_meta( self::META_KEY, true );
		return $this->normalize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Normalise raw tracking item arrays.
	 *
	 * @param array<int, mixed> $raw Raw items.
	 * @return array<int, array{carrier: string|null, tracking_number: string, tracking_url: string|null, shipped_at: string|null, tracking_id: string|null}>
	 */
	public function normalize( array $raw ): array {
		$items = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$number = isset( $entry['tracking_number'] ) ? trim( (string) $entry['tracking_number'] ) : '';
			if ( '' === $number ) {
				continue;
			}

			$provider_slug = isset( $entry['tracking_provider'] ) ? strtolower( trim( (string) $entry['tracking_provider'] ) ) : '';
			$custom_name   = isset( $entry['custom_tracking_provider'] ) ? trim( (string) $entry['custom_tracking_provider'] ) : '';
			$custom_link   = isset( $entry['custom_tracking_link'] ) ? trim( (string) $entry['custom_tracking_link'] ) : '';
			$formatted     = isset( $entry['formatted_tracking_link'] ) ? trim( (string) $entry['formatted_tracking_link'] ) : '';

			$carrier = '' !== $custom_name ? $custom_name : $this->provider_name( $provider_slug );
			$url     = '' !== $custom_link ? $custom_link : ( '' !== $formatted ? $formatted : $this->provider_url( $provider_slug, $number ) );

			$items[] = array(
				'carrier'         => '' !== (string) $carrier ? $carrier : null,
				'tracking_number' => $number,
				'tracking_url'    => '' !== (string) $url ? $url : null,
				'shipped_at'      => isset( $entry['date_shipped'] ) ? Dates::iso( $entry['date_shipped'] ) : null,
				'tracking_id'     => isset( $entry['tracking_id'] ) && '' !== (string) $entry['tracking_id'] ? (string) $entry['tracking_id'] : null,
			);
		}

		usort(
			$items,
			static function ( $a, $b ) {
				return strcmp( (string) $a['shipped_at'], (string) $b['shipped_at'] );
			}
		);

		return $items;
	}

	/**
	 * Human carrier name for a provider slug.
	 *
	 * @param string $slug Provider slug.
	 */
	public function provider_name( string $slug ): ?string {
		if ( '' === $slug ) {
			return null;
		}
		if ( isset( self::PROVIDERS[ $slug ] ) ) {
			return self::PROVIDERS[ $slug ][0];
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
	}

	/**
	 * Public tracking URL for known providers.
	 *
	 * @param string $slug   Provider slug.
	 * @param string $number Tracking number.
	 */
	public function provider_url( string $slug, string $number ): ?string {
		$url = isset( self::PROVIDERS[ $slug ] ) ? sprintf( self::PROVIDERS[ $slug ][1], rawurlencode( $number ) ) : null;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the tracking URL for a provider.
			 *
			 * @param string|null $url    URL.
			 * @param string      $slug   Provider slug.
			 * @param string      $number Tracking number.
			 */
			$url = apply_filters( 'disputeguard_tracking_url', $url, $slug, $number );
		}

		return is_string( $url ) && '' !== $url ? $url : null;
	}
}
