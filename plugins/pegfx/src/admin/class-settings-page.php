<?php
/**
 * WooCommerce > Settings > Currencies.
 *
 * @package PegFX
 */

namespace PegFX\Admin;

use PegFX\Domain\Currency_Config;
use PegFX\Domain\Currency_Decimals;
use PegFX\Domain\Settings;
use PegFX\Exchange;
use PegFX\Store;

/**
 * Settings tab: general options and the extra currency.
 */
final class Settings_Page {

	public const TAB = 'pegfx_currencies';

	/**
	 * Create the page.
	 *
	 * @param Store    $store    Option storage.
	 * @param Exchange $exchange Offered currencies.
	 */
	public function __construct(
		private readonly Store $store,
		private readonly Exchange $exchange
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_' . self::TAB, array( $this, 'output' ) );
		add_action( 'woocommerce_settings_save_' . self::TAB, array( $this, 'save' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param mixed $tabs Tabs.
	 * @return mixed
	 */
	public function add_tab( $tabs ) {
		if ( is_array( $tabs ) ) {
			$tabs[ self::TAB ] = __( 'Currencies', 'pegfx' );
		}
		return $tabs;
	}

	/**
	 * Settings URL.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB );
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public function output(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		\WC_Admin_Settings::output_fields( array_merge( ...array_values( $this->sections() ) ) );
	}

	/**
	 * The tab's sections in display order, each a list of WooCommerce settings fields.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function sections(): array {
		$sections = array(
			'general'  => $this->general_fields(),
			'currency' => $this->currency_fields(),
		);

		/**
		 * Filters the sections of the Currencies settings tab, in display order.
		 *
		 * Each section is a list of WooCommerce settings fields, from its 'title' field to its
		 * 'sectionend'. Peg FX's sections are 'general' and 'currency' (the extra currency). Code
		 * that replaces or adds a section saves its own fields on the
		 * `woocommerce_settings_save_pegfx_currencies` action; Peg FX saves the extra currency only
		 * when its fields were on the form.
		 *
		 * @param array<string, array<int, array<string, mixed>>> $sections Sections keyed by name.
		 */
		$filtered = apply_filters( 'pegfx_settings_sections', $sections );
		return is_array( $filtered ) ? array_filter( $filtered, 'is_array' ) : $sections;
	}

	/**
	 * General settings fields, with current values.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function general_fields(): array {
		$settings = $this->store->settings();

		return array(
			array(
				'title' => __( 'Peg FX', 'pegfx' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: base currency code */
					__( 'Visitors see and pay in their local currency. The base currency is the store currency, %s: you keep entering prices in it.', 'pegfx' ),
					esc_html( $this->exchange->base() )
				),
				'id'    => 'pegfx_general',
			),
			array(
				'title'   => __( 'Where to convert', 'pegfx' ),
				'id'      => 'pegfx_settings[display]',
				'type'    => 'radio',
				'options' => array(
					Settings::DISPLAY_SHOP     => __( 'Whole shop: prices, cart and checkout are in the visitor\'s currency, and they pay in it. Orders keep that currency.', 'pegfx' ),
					Settings::DISPLAY_CHECKOUT => sprintf(
						/* translators: %1$s: base currency code */
						__( 'Checkout only: prices stay in %1$s and visitors pay in %1$s. The cart and checkout also show the total in the visitor\'s currency as an estimate.', 'pegfx' ),
						esc_html( $this->exchange->base() )
					),
				),
				'value'   => $settings->display,
			),
			array(
				'title' => __( 'Geolocation', 'pegfx' ),
				'desc'  => __( 'Pick the currency from the visitor\'s country (Cloudflare header, proxy headers or the WooCommerce MaxMind integration). The switcher always overrides it.', 'pegfx' ),
				'id'    => 'pegfx_settings[geolocate]',
				'type'  => 'checkbox',
				'value' => $settings->geolocate ? 'yes' : 'no',
			),
			array(
				'title'    => __( 'Cached pages', 'pegfx' ),
				'desc_tip' => __( 'Pages shown in another currency are never cached. "Refresh prices" also corrects base-currency pages served from a page cache to the visitor\'s currency.', 'pegfx' ),
				'id'       => 'pegfx_settings[cache_mode]',
				'type'     => 'select',
				'options'  => array(
					Settings::CACHE_REFRESH => __( 'Refresh prices on cached pages', 'pegfx' ),
					Settings::CACHE_OFF     => __( 'Off', 'pegfx' ),
				),
				'value'    => $settings->cache_mode,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'pegfx_general',
			),
		);
	}

	/**
	 * Extra currency fields, with current values.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function currency_fields(): array {
		$config = $this->store->extra_currency();
		$base   = $this->exchange->base();
		$codes  = array();
		foreach ( get_woocommerce_currencies() as $code => $name ) {
			if ( $code !== $base ) {
				$codes[ $code ] = $code . ' – ' . $name;
			}
		}

		return array(
			array(
				'title' => __( 'Extra currency', 'pegfx' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: base currency code */
					__( 'Offered next to %s at the exchange rate you set. Shipping and fees are converted too; prices round to the currency\'s decimals.', 'pegfx' ),
					esc_html( $base )
				),
				'id'    => 'pegfx_currency_section',
			),
			array(
				'title'   => __( 'Currency', 'pegfx' ),
				'id'      => 'pegfx_currency[code]',
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				// Once chosen, the currency is switched off with "Enabled", never removed: removing
				// the first row would make whatever follows it in the option the extra currency.
				'options' => ( null === $config ? array( '' => __( 'Choose a currency…', 'pegfx' ) ) : array() ) + $codes,
				'value'   => null === $config ? '' : $config->code,
			),
			array(
				'title' => __( 'Enabled', 'pegfx' ),
				'desc'  => __( 'Offer this currency to visitors', 'pegfx' ),
				'id'    => 'pegfx_currency[enabled]',
				'type'  => 'checkbox',
				'value' => null !== $config && $config->enabled ? 'yes' : 'no',
			),
			array(
				'title'             => __( 'Exchange rate', 'pegfx' ),
				'desc'              => sprintf(
					/* translators: %s: base currency code */
					__( 'Units of this currency per 1 %s. Without a rate the currency is not offered.', 'pegfx' ),
					esc_html( $base )
				),
				'id'                => 'pegfx_currency[fixed_rate]',
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '0',
					'step' => 'any',
				),
				'value'             => null === $config || null === $config->fixed_rate ? '' : (string) $config->fixed_rate,
			),
			array(
				'title'    => __( 'Countries', 'pegfx' ),
				'desc_tip' => __( 'Visitors geolocated in these countries get this currency.', 'pegfx' ),
				'id'       => 'pegfx_currency[countries]',
				'type'     => 'multi_select_countries',
				'value'    => null === $config ? array() : $config->countries,
			),
			array(
				'title'             => __( 'Decimals', 'pegfx' ),
				'desc_tip'          => __( 'Empty uses the currency\'s standard (0 for JPY, 3 for KWD, 2 for most others).', 'pegfx' ),
				'id'                => 'pegfx_currency[decimals]',
				'type'              => 'number',
				'placeholder'       => null === $config ? '' : (string) Currency_Decimals::standard( $config->code ),
				'custom_attributes' => array(
					'min'  => '0',
					'max'  => '4',
					'step' => '1',
				),
				'value'             => null === $config || null === $config->decimals ? '' : (string) $config->decimals,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'pegfx_currency_section',
			),
		);
	}

	/**
	 * Save the tab. WooCommerce has already verified the settings nonce; it is checked again here.
	 *
	 * @return void
	 */
	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'woocommerce-settings' );

		// Each section is saved only when it was on the form: an older form, or one another plugin
		// changed through `pegfx_settings_sections`, must not reset what it did not show.
		if ( isset( $_POST['pegfx_settings'] ) && is_array( $_POST['pegfx_settings'] ) ) {
			$raw_settings              = map_deep( wp_unslash( $_POST['pegfx_settings'] ), 'sanitize_text_field' );
			$raw_settings['geolocate'] = ! empty( $raw_settings['geolocate'] );
			$this->store->save_settings( Settings::from_array( $raw_settings ) );
		}

		if ( isset( $_POST['pegfx_currency'] ) && is_array( $_POST['pegfx_currency'] ) ) {
			$raw   = map_deep( wp_unslash( $_POST['pegfx_currency'] ), 'sanitize_text_field' );
			$error = $this->save_extra_currency( is_array( $raw ) ? $raw : array() );
			if ( null !== $error ) {
				/* translators: %s: reason */
				\WC_Admin_Settings::add_error( sprintf( __( 'The currency was not saved: %s', 'pegfx' ), $error ) );
			}

			$this->exchange->flush();
			$extra = $this->store->extra_currency();
			if ( null !== $extra && $extra->enabled && ! $this->exchange->is_offered( $extra->code ) ) {
				/* translators: %s: currency code */
				\WC_Admin_Settings::add_error( sprintf( __( '%s is enabled but has no exchange rate, so visitors cannot use it yet.', 'pegfx' ), $extra->code ) );
			}
		}
	}

	/**
	 * Validate and save the submitted extra currency. Nothing is saved before one is chosen.
	 *
	 * @param array<string, mixed> $raw Submitted fields.
	 * @return string|null Why nothing was saved, or null otherwise.
	 */
	private function save_extra_currency( array $raw ): ?string {
		$submitted = is_scalar( $raw['code'] ?? null ) ? trim( (string) $raw['code'] ) : '';
		if ( '' === $submitted ) {
			return null;
		}

		$code  = Currency_Config::normalize_code( $submitted );
		$known = get_woocommerce_currencies();
		if ( null === $code || ! isset( $known[ $code ] ) ) {
			/* translators: %s: submitted currency code */
			return sprintf( __( '%s is not a currency WooCommerce knows.', 'pegfx' ), $submitted );
		}
		if ( $code === $this->exchange->base() ) {
			/* translators: %s: currency code */
			return sprintf( __( '%s is the store currency and is always available with rate 1.', 'pegfx' ), $code );
		}

		$countries = WC()->countries->get_countries();
		foreach ( Currency_Config::normalize_countries( $raw['countries'] ?? array() ) as $country ) {
			if ( ! isset( $countries[ $country ] ) ) {
				/* translators: %s: country code */
				return sprintf( __( '%s is not a country code WooCommerce knows.', 'pegfx' ), $country );
			}
		}

		$config = Currency_Config::from_array( array( 'code' => $code ) + $raw );
		if ( null !== $config ) {
			$this->store->save_extra_currency( $config );
		}
		return null;
	}
}
