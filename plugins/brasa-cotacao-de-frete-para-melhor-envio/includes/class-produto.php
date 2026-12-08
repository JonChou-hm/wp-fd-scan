<?php
/** Lightweight product-page calculator. */

namespace Brasa\CotacaoMelhorEnvio;

defined( 'ABSPATH' ) || exit;

final class Produto {
	public static function init(): void {
		add_action( 'woocommerce_after_add_to_cart_form', [ self::class, 'campo' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'wp_ajax_brasa_me_product_quote', [ self::class, 'ajax' ] );
		add_action( 'wp_ajax_nopriv_brasa_me_product_quote', [ self::class, 'ajax' ] );
	}

	public static function assets(): void {
		if ( is_product() ) {
			$asset_path = plugin_dir_path( BRASA_ME_FILE ) . 'assets/';
			$style_file = $asset_path . 'calculadora.css';
			$script_file = $asset_path . 'calculadora.js';
			wp_enqueue_style( 'brasa-me-calculadora', plugin_dir_url( BRASA_ME_FILE ) . 'assets/calculadora.css', [], (string) ( filemtime( $style_file ) ?: '0.1.0' ) );
			wp_enqueue_script( 'brasa-me-calculadora', plugin_dir_url( BRASA_ME_FILE ) . 'assets/calculadora.js', [], (string) ( filemtime( $script_file ) ?: '0.1.0' ), true );
		}
	}

	public static function campo(): void {
		if ( ! is_product() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() ) {
			return;
		}
		$endpoint = admin_url( 'admin-ajax.php' );
		$nonce    = wp_create_nonce( 'brasa_me_product_quote' );
		echo '<section class="brasa-me-quote" aria-label="' . esc_attr__( 'Calcular frete do Melhor Envio', 'brasa-cotacao-de-frete-para-melhor-envio' ) . '">';
		echo '<label for="brasa-me-postcode">' . esc_html__( 'Calcule o frete para seu CEP', 'brasa-cotacao-de-frete-para-melhor-envio' ) . '</label>';
		echo '<div><input id="brasa-me-postcode" inputmode="numeric" autocomplete="postal-code" maxlength="9" placeholder="00000-000"><button type="button" class="button wp-element-button" data-endpoint="' . esc_url( $endpoint ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-product="' . esc_attr( (string) $product->get_id() ) . '">' . esc_html__( 'Calcular', 'brasa-cotacao-de-frete-para-melhor-envio' ) . '</button></div>';
		echo '<p class="brasa-me-result" aria-live="polite"></p>';
		echo '</section>';
	}

	public static function ajax(): void {
		check_ajax_referer( 'brasa_me_product_quote', 'nonce' );
		$address = \WC_Geolocation::get_ip_address();
		$limit   = 'brasa_me_limit_' . hash( 'sha256', $address );
		$count   = (int) get_transient( $limit );
		if ( $count >= 10 ) {
			wp_send_json_error( [ 'message' => __( 'Você fez várias consultas seguidas. Aguarde um minuto e tente novamente.', 'brasa-cotacao-de-frete-para-melhor-envio' ) ], 429 );
		}
		set_transient( $limit, $count + 1, MINUTE_IN_SECONDS );
		$parent    = wc_get_product( absint( $_POST['product'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$variation = absint( $_POST['variation'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		if ( $parent instanceof \WC_Product && $parent->is_type( 'variable' ) && ! $variation ) {
			// The parent's weight and price would show a quote the cart then changes.
			wp_send_json_error( [ 'message' => __( 'Escolha as opções do produto para calcular o frete.', 'brasa-cotacao-de-frete-para-melhor-envio' ) ], 400 );
		}
		$product = $variation ? wc_get_product( $variation ) : $parent;
		if ( $variation && ( ! $parent instanceof \WC_Product || ! $product instanceof \WC_Product || $product->get_parent_id() !== $parent->get_id() ) ) {
			$product = null;
		}
		$qty     = max( 1, absint( $_POST['quantity'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$cep     = preg_replace( '/\D+/', '', sanitize_text_field( (string) wp_unslash( $_POST['postcode'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() || 8 !== strlen( (string) $cep ) ) {
			wp_send_json_error( [ 'message' => __( 'Confira o produto e informe um CEP válido.', 'brasa-cotacao-de-frete-para-melhor-envio' ) ], 400 );
		}
		$item     = [ 'data' => $product, 'quantity' => $qty, 'line_total' => (float) $product->get_price() * $qty ];
		$package  = [ 'destination' => [ 'country' => 'BR', 'state' => self::uf( (string) $cep ), 'postcode' => wc_format_postcode( (string) $cep, 'BR' ) ], 'contents' => [ $item ] ];
		$settings = self::settings_da_zona( $package );
		if ( null === $settings ) {
			self::lembrar( (string) $cep );
			wp_send_json_error( [ 'message' => __( 'Para este CEP, as opções de entrega aparecem no carrinho.', 'brasa-cotacao-de-frete-para-melhor-envio' ) ], 200 );
		}
		$result   = Cotacao::request( $settings, $package );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 200 ); // a 5xx body is swapped for an HTML page by Cloudflare
		}
		self::lembrar( (string) $cep );
		$rates = array_map(
			static fn( array $rate ): array => [ 'label' => $rate['label'], 'price' => html_entity_decode( wp_strip_all_tags( wc_price( $rate['cost'] ) ), ENT_QUOTES, 'UTF-8' ) ],
			Cotacao::rates( $result, absint( $settings['extra_days'] ?? 0 ), (float) wc_format_decimal( $settings['extra_fee'] ?? 0 ), (float) wc_format_decimal( $settings['extra_percent'] ?? 0 ) )
		);
		wp_send_json_success( $rates );
	}

	/**
	 * Carries the quoted CEP to the cart and checkout so the buyer does not type it twice.
	 * A logged-in buyer with a saved address keeps it: the checkout prefills from it, and a new CEP would blank its street.
	 */
	private static function lembrar( string $cep ): void {
		$customer = function_exists( 'WC' ) ? WC()->customer : null;
		if ( ! $customer instanceof \WC_Customer || ( is_user_logged_in() && '' !== $customer->get_shipping_postcode() ) ) {
			return;
		}
		$props = [];
		foreach ( [ 'shipping' => $customer->get_shipping_postcode(), 'billing' => $customer->get_billing_postcode() ] as $tipo => $antes ) {
			$antes = (string) preg_replace( '/\D+/', '', (string) $antes );
			if ( '' !== $antes && $antes !== $cep ) { // Street and city belonged to the old CEP.
				$props += [ "{$tipo}_address_1" => '', "{$tipo}_address_2" => '', "{$tipo}_city" => '' ];
			}
			$props += [ "{$tipo}_country" => 'BR', "{$tipo}_state" => self::uf( $cep ), "{$tipo}_postcode" => wc_format_postcode( $cep, 'BR' ) ];
		}
		$customer->set_props( $props );
		if ( WC()->session instanceof \WC_Session_Handler && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true ); // A guest with an empty cart has no session yet.
		}
		$customer->save();
	}

	/** State of a Brazilian CEP by the Correios ranges; empty outside them. */
	public static function uf( string $cep ): string {
		$n = (int) substr( (string) preg_replace( '/\D+/', '', $cep ) . '00000', 0, 5 );
		$faixas = [ [ 1000, 19999, 'SP' ], [ 20000, 28999, 'RJ' ], [ 29000, 29999, 'ES' ], [ 30000, 39999, 'MG' ], [ 40000, 48999, 'BA' ], [ 49000, 49999, 'SE' ], [ 50000, 56999, 'PE' ], [ 57000, 57999, 'AL' ], [ 58000, 58999, 'PB' ], [ 59000, 59999, 'RN' ], [ 60000, 63999, 'CE' ], [ 64000, 64999, 'PI' ], [ 65000, 65999, 'MA' ], [ 66000, 68899, 'PA' ], [ 68900, 68999, 'AP' ], [ 69000, 69299, 'AM' ], [ 69300, 69399, 'RR' ], [ 69400, 69899, 'AM' ], [ 69900, 69999, 'AC' ], [ 70000, 72799, 'DF' ], [ 72800, 72999, 'GO' ], [ 73000, 73699, 'DF' ], [ 73700, 76799, 'GO' ], [ 76800, 76999, 'RO' ], [ 77000, 77999, 'TO' ], [ 78000, 78899, 'MT' ], [ 79000, 79999, 'MS' ], [ 80000, 87999, 'PR' ], [ 88000, 89999, 'SC' ], [ 90000, 99999, 'RS' ] ];
		foreach ( $faixas as [ $de, $ate, $uf ] ) {
			if ( $n >= $de && $n <= $ate ) {
				return $uf;
			}
		}
		return '';
	}

	/**
	 * Settings of this method in the zone the checkout will use for the CEP, so the page never shows options the cart will not offer.
	 *
	 * @param array<string,mixed> $package
	 * @return array<string,mixed>|null Null when that zone has no enabled Melhor Envio method.
	 */
	private static function settings_da_zona( array $package ): ?array {
		foreach ( \WC_Shipping_Zones::get_zone_matching_package( $package )->get_shipping_methods( true ) as $method ) {
			if ( 'brasa_cotacao_me' === $method->id ) {
				return (array) $method->instance_settings;
			}
		}
		return null;
	}
}
