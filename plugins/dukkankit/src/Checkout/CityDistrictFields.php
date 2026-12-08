<?php
/**
 * Türkiye city/district checkout integration.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use WC_Admin_Settings;
use WC_Order;
use DukkanKit\Admin\SettingsPage;
use DukkanKit\Domain\DistrictDirectory;
use WP_Error;

final class CityDistrictFields {
	private const OPTION_ENABLED = 'wctt_enable_city_district';

	private ?DistrictDirectory $directory = null;

	public function register(): void {
		add_filter( 'woocommerce_get_country_locale', array( $this, 'country_locale' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'normalize_classic' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_blocks' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_settings_tabs_dukkankit', array( $this, 'render_settings' ), 20 );
		add_action( 'dukkankit_save_section_city-district', array( $this, 'save_settings' ) );
		add_action( 'woocommerce_update_options_dukkankit', array( $this, 'save_settings' ), 20 );
	}

	/**
	 * @param array<string, mixed> $locale WooCommerce country locale definitions.
	 * @return array<string, mixed>
	 */
	public function country_locale( array $locale ): array {
		if ( ! $this->is_enabled() ) {
			return $locale;
		}
		$locale['TR']['state']['label']      = __( 'City (İl)', 'dukkankit' );
		$locale['TR']['state']['priority']   = 70;
		$locale['TR']['city']['label']       = __( 'District (İlçe)', 'dukkankit' );
		$locale['TR']['city']['placeholder'] = __( 'Select a district', 'dukkankit' );
		$locale['TR']['city']['priority']    = 80;
		return $locale;
	}

	/** @return array<string, string> */
	public function district_options( string $province ): array {
		$options = array( '' => __( 'Select a district', 'dukkankit' ) );
		foreach ( $this->directory()->all()[ $province ] ?? array() as $district ) {
			$options[ $district ] = $district;
		}
		return $options;
	}

	public function enqueue_assets(): void {
		if ( ! $this->is_enabled() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		wp_enqueue_script( 'dukkankit-city-district', plugins_url( 'assets/js/city-district.js', DUKKANKIT_PLUGIN_FILE ), array(), DUKKANKIT_VERSION, true );
		wp_add_inline_script( 'dukkankit-city-district', 'window.dukkankitDistrictDirectory=' . wp_json_encode( $this->directory()->all() ) . ';', 'before' );
		wp_add_inline_script( 'dukkankit-city-district', 'window.dukkankitDistrictPlaceholder=' . wp_json_encode( __( 'Select a district', 'dukkankit' ) ) . ';', 'before' );
	}

	/**
	 * @param array<string, mixed> $data Posted checkout data.
	 * @return array<string, mixed>
	 */
	public function normalize_classic( array $data ): array {
		if ( ! $this->is_enabled() ) {
			return $data;
		}
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( 'TR' !== ( $data[ $type . '_country' ] ?? '' ) ) {
				continue;
			}
			$canonical = $this->directory()->canonical_district( $data[ $type . '_state' ] ?? '', $data[ $type . '_city' ] ?? '' );
			if ( null !== $canonical ) {
				$data[ $type . '_city' ] = $canonical;
			}
		}
		return $data;
	}

	/** @param array<string, mixed> $data */
	public function validate_classic( array $data, WP_Error $errors ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		$this->validate_address( $data, 'billing', $errors );
		if ( ! empty( $data['ship_to_different_address'] ) ) {
			$this->validate_address( $data, 'shipping', $errors );
		}
	}

	public function validate_blocks( WC_Order $order ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$country = $order->{ 'get_' . $type . '_country' }();
			if ( 'TR' !== $country ) {
				continue;
			}
			$canonical = $this->directory()->canonical_district( $order->{ 'get_' . $type . '_state' }(), $order->{ 'get_' . $type . '_city' }() );
			if ( null === $canonical ) {
				$this->log_failure( $type );
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- RouteException safely renders its translated message.
				throw new RouteException( 'dukkankit_invalid_' . $type . '_district', __( 'Select a district that belongs to the chosen city.', 'dukkankit' ), 400 );
			}
			$order->{ 'set_' . $type . '_city' }( $canonical );
		}
	}

	public function render_settings(): void {
		if ( SettingsPage::is_standalone() && ! SettingsPage::is_current( 'city-district' ) ) {
			return;
		}
		SettingsPage::open_panel( SettingsPage::CITY_DISTRICT );
		WC_Admin_Settings::output_fields( $this->settings() );
		SettingsPage::close_panel();
	}

	public function save_settings(): void {
		WC_Admin_Settings::save_fields( $this->settings() );
	}

	/** @return array<int, array<string, mixed>> */
	private function settings(): array {
		return array(
			array(
				'title' => __( 'City and district', 'dukkankit' ),
				'type'  => 'title',
				'id'    => 'dukkankit_city_district_options',
			),
			array(
				'title'   => __( 'Türkiye city and district selectors', 'dukkankit' ),
				'desc'    => __( 'Replace the standard Turkish city and district inputs with linked selectors and validate that the district belongs to the selected city.', 'dukkankit' ),
				'id'      => self::OPTION_ENABLED,
				'default' => 'yes',
				'type'    => 'checkbox',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dukkankit_city_district_options',
			),
		);
	}

	private function is_enabled(): bool {
		return 'yes' === get_option( self::OPTION_ENABLED, 'yes' );
	}

	/** @param array<string, mixed> $data */
	private function validate_address( array $data, string $type, WP_Error $errors ): void {
		if ( 'TR' !== ( $data[ $type . '_country' ] ?? '' ) ) {
			return;
		}
		if ( null === $this->directory()->canonical_district( $data[ $type . '_state' ] ?? '', $data[ $type . '_city' ] ?? '' ) ) {
			$this->log_failure( $type );
			$errors->add( 'dukkankit_invalid_' . $type . '_district', __( 'Select a district that belongs to the chosen city.', 'dukkankit' ) );
		}
	}

	private function directory(): DistrictDirectory {
		if ( null === $this->directory ) {
			$this->directory = DistrictDirectory::from_file( dirname( DUKKANKIT_PLUGIN_FILE ) . '/assets/data/districts.json' );
		}
		return $this->directory;
	}

	private function log_failure( string $address_type ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->notice(
				'city_district.validation_failed',
				array(
					'source'       => 'dukkankit',
					'component'    => 'city_district',
					'address_type' => $address_type,
				)
			);
		}
	}
}
