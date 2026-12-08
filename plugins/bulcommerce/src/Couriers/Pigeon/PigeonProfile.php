<?php
/**
 * Pigeon Express: settings, credentials and client construction.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Pigeon;

use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\Transport\HttpTransport;

final class PigeonProfile extends CourierProfile {

	/** Pigeon Express API addresses (given by Pigeon Express with the account). */
	public const PRODUCTION = 'https://api.pigeonexpress.com/v1';
	public const DEMO       = 'https://api-demo.pigeonexpress.com/v1';

	/**
	 * An address typed before the environment was a drop-down stays a choice, so saving the settings
	 * never quietly turns a test address into production.
	 *
	 * @return array<string,string>
	 */
	private function saved_address_choice(): array {
		$saved = $this->get( 'base_url' );
		if ( '' === $saved || in_array( $saved, array( self::PRODUCTION, self::DEMO ), true ) ) {
			return array();
		}
		/* translators: %s: API address */
		return array( $saved => sprintf( __( 'Saved address: %s', 'bulcommerce' ), $saved ) );
	}

	/** The chosen environment's API address; none saved yet (older settings) is production. */
	public function base_url(): string {
		$url = $this->get( 'base_url' );
		return '' !== $url ? $url : self::PRODUCTION;
	}


	/**
	 * Written out rather than read from the courier's own ID, because this is asked on every request
	 * (the option name is built from it) and a constant on PigeonCourier would pull that whole
	 * courier in - its API client, its parsing, all of it - just to learn one word. The two are held
	 * together by a test, so they cannot drift apart.
	 */
	public function id(): string {
		return 'pigeon';
	}

	public function name(): string {
		return 'Pigeon Express';
	}

	protected function specific_defaults(): array {
		return array(
			'base_url'     => self::PRODUCTION,
			'api_key'      => '',
			'api_secret'   => '',
			'service_type' => 'standard',
			'cod_at_lockers' => 'no',
		);
	}

	public function specific_fields(): array {
		return array(
			'base_url'     => array(
				'credential'  => true,
				'label'       => __( 'Environment', 'bulcommerce' ),
				'type'        => 'select',
				'options'     => array(
					self::PRODUCTION => __( 'Production', 'bulcommerce' ) . ' - api.pigeonexpress.com',
					self::DEMO       => __( 'Test (demo)', 'bulcommerce' ) . ' - api-demo.pigeonexpress.com',
				) + $this->saved_address_choice(),
				'description' => __( 'The API key and secret come from Pigeon Express (support@pigeonexpress.com); each works only in its own environment.', 'bulcommerce' ),
			),
			'api_key'      => array(
				'credential' => true,
				'label' => __( 'API key', 'bulcommerce' ),
				'type'  => 'text',
			),
			'api_secret'   => array(
				'credential' => true,
				'label' => __( 'API secret', 'bulcommerce' ),
				'type'  => 'password',
			),
			'service_type' => array(
				'label'   => __( 'Service', 'bulcommerce' ),
				'type'    => 'select',
				'options' => array(
					'standard' => __( 'Standard', 'bulcommerce' ),
					'express'  => __( 'Express', 'bulcommerce' ),
				),
			),
			'cod_at_lockers' => array(
				'label'       => __( 'Allow cash on delivery to a parcel locker', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'A parcel locker takes no cash, so cash on delivery is hidden at the checkout for an order sent to one and the order is paid in advance. Turn this on only if your agreement with the courier lets the amount be collected at the machines, by card on the terminal or otherwise.', 'bulcommerce' ),
			),
		);
	}

	public function environment(): string {
		// Sandbox and production use different addresses; keep their data apart.
		return 'h' . substr( md5( strtolower( rtrim( $this->base_url(), '/' ) ) ), 0, 8 );
	}

	public function has_credentials(): bool {
		return '' !== $this->base_url() && '' !== $this->get( 'api_key' ) && '' !== $this->get( 'api_secret' );
	}

	public function settings_problems( array &$settings ): array {
		$problems = parent::settings_problems( $settings );
		$size     = array_map( static fn( $key ) => (float) str_replace( ',', '.', (string) ( $settings[ $key ] ?? '' ) ), array( 'default_length', 'default_width', 'default_height' ) );
		// The checkout's price is asked with the default box (sizes from products or a packaging come
		// only with the waybill), so it is needed whatever else is set.
		if ( min( $size ) <= 0 ) {
			$problems[] = __( 'Pigeon Express needs the size of every parcel: set the default box size (length, width, height).', 'bulcommerce' );
		}
		return $problems;
	}

	public function provides_streets(): bool {
		return true;
	}

	public function streets( int $city_id, string $query ): array {
		$query = trim( $query );
		if ( $city_id <= 0 || mb_strlen( $query ) < 2 ) {
			return array();
		}
		if ( ! $this->nomenclature()->city( $city_id ) ) {
			return array(); // not one of Pigeon Express' towns: nothing to ask
		}
		$key   = 'bulcom_pigeon_streets_' . md5( $this->environment() . '|' . $city_id . '|' . mb_strtolower( $query ) );
		$found = get_transient( $key );
		if ( 'unavailable' === $found ) {
			// A failing call is not repeated at every keystroke, but it stays a failure: the caller must not
			// cache "no streets" for the buyer's browser or a CDN.
			throw \BulCommerce\Shipping\CourierError::transport( __( 'The courier could not be reached. Please try again in a moment.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $found ) ) {
			set_transient( $key, 'unavailable', 5 * MINUTE_IN_SECONDS ); // replaced by the list below when the call succeeds
			$found = array();
			$types = array(
				'улица'            => 'ул.',
				'булевард'         => 'бул.',
				'квартал'          => 'кв.',
				'жилищен комплекс' => 'ж.к.',
				'местност'         => 'м-ст',
				'площад'           => 'пл.',
			);
			foreach ( (array) ( $this->client()->get( 'v1/cities/' . $city_id . '/streets', array( 'name' => $query, 'per_page' => 100 ), 20 )['data'] ?? array() ) as $row ) {
				if ( is_array( $row ) && (int) ( $row['id'] ?? 0 ) > 0 ) {
					$type    = mb_strtolower( trim( (string) ( $row['type'] ?? '' ) ) );
					$quarter = in_array( $type, array( 'квартал', 'жилищен комплекс' ), true );
					$found[] = array( 'id' => (int) $row['id'], 'name' => trim( ( $types[ $type ] ?? $type ) . ' ' . self::name_case( (string) ( $row['name'] ?? '' ) ) ), 'kind' => $quarter ? \BulCommerce\Shipping\AddressParts::QUARTER : \BulCommerce\Shipping\AddressParts::STREET );
				}
			}
			set_transient( $key, $found, DAY_IN_SECONDS );
		}
		return self::match_streets( $found, $query );
	}

	public function client( ?HttpTransport $transport = null ): PigeonClient {
		return new PigeonClient( $transport ?? self::transport(), $this->base_url(), $this->get( 'api_key' ), $this->get( 'api_secret' ) );
	}

	/** Pigeon Express takes the sender from the account: no sender name, person or phone is sent. */
	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'dimensions', 'multi_parcel' ), true ) || ( 'sender_contact' !== $feature && parent::supports( $feature ) );
	}

	/** Pigeon Express's public tracking page for customers (OpenAPI "Public Tracking Page"). */
	public function tracking_url( string $number ): string {
		return 'https://track.pigeonexpress.com/?tracking_number=' . rawurlencode( $number );
	}

	public function services_at_lockers(): bool {
		return false;
	}

	public function probe(): string {
		$result = $this->client()->get( 'v1/shipment-statuses' );
		return sprintf( /* translators: %d: count */ __( 'Connected to Pigeon Express (%d shipment statuses available).', 'bulcommerce' ), count( (array) $result['data'] ) );
	}

	protected function build_courier( HttpTransport $transport ): CourierInterface {
		return new PigeonCourier( $this->client( $transport ), in_array( $this->get( 'service_type' ), array( 'standard', 'express' ), true ) ? $this->get( 'service_type' ) : 'standard' );
	}
}
