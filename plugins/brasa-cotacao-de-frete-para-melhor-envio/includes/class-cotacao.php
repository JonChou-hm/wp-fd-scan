<?php
/** Quote adapter for Melhor Envio. It never creates labels or stores buyer details. */

namespace Brasa\CotacaoMelhorEnvio;

defined( 'ABSPATH' ) || exit;

final class Cotacao {
	/** Option holding the hash of the last token Melhor Envio refused (401/403). */
	public const RECUSADO = 'brasa_me_token_recusado';

	/** Without this the store just loses its rates at checkout and the reason sits only in the WooCommerce log. */
	public static function aviso(): void {
		if ( ! get_option( self::RECUSADO ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Brasa Cotação de Frete: o Melhor Envio recusou o token pessoal, e o checkout está sem as opções dessa conta. Gere um token novo com a permissão shipping-calculate e salve-o na zona de entrega.', 'brasa-cotacao-de-frete-para-melhor-envio' ),
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ),
			esc_html__( 'Abrir as zonas de entrega', 'brasa-cotacao-de-frete-para-melhor-envio' )
		);
	}

	/**
	 * @param array<int,mixed> $response
	 * @param float $fee     Fixed amount the store adds to each rate (negative discounts).
	 * @param float $percent Percent the store adds to each rate before the fee (negative discounts).
	 * @return array<int,array{service_id:string,label:string,cost:float,days:int}>
	 */
	public static function rates( array $response, int $extra_days = 0, float $fee = 0.0, float $percent = 0.0 ): array {
		$rates = [];
		foreach ( $response as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['error'] ) || ! isset( $row['id'], $row['name'] ) ) {
				continue;
			}
			$service = sanitize_text_field( (string) $row['name'] );
			$carrier = is_array( $row['company'] ?? null ) ? sanitize_text_field( (string) ( $row['company']['name'] ?? '' ) ) : '';
			$price   = is_numeric( $row['custom_price'] ?? null ) ? (float) $row['custom_price'] : ( is_numeric( $row['price'] ?? null ) ? (float) $row['price'] : -1 );
			$days    = is_numeric( $row['custom_delivery_time'] ?? null ) ? (int) $row['custom_delivery_time'] : ( is_numeric( $row['delivery_time'] ?? null ) ? (int) $row['delivery_time'] : 0 );
			if ( '' === $service || $price < 0 || $days < 0 ) {
				continue;
			}
			$range = is_array( $row['custom_delivery_range'] ?? null ) ? $row['custom_delivery_range'] : ( is_array( $row['delivery_range'] ?? null ) ? $row['delivery_range'] : [] );
			$min   = is_numeric( $range['min'] ?? null ) ? (int) $range['min'] : 0;
			$extra = $days > 0 ? max( 0, $extra_days ) : 0; // No term from the carrier stays without term.
			$days += $extra;
			$min   = $min > 0 ? $min + $extra : 0;
			/* translators: 1: fewest business days, 2: most business days until delivery. */
			$term    = $min > 0 && $min < $days ? sprintf( __( '%1$d a %2$d dias úteis', 'brasa-cotacao-de-frete-para-melhor-envio' ), $min, $days )
				/* translators: %d: business days until delivery. */
				: sprintf( _n( '%d dia útil', '%d dias úteis', $days, 'brasa-cotacao-de-frete-para-melhor-envio' ), $days );
			$rates[] = [
				'service_id' => (string) absint( $row['id'] ),
				'label'      => trim( $carrier . ' - ' . $service ) . ( $days > 0 ? ' (' . $term . ')' : '' ),
				'cost'       => round( max( 0.0, $price * ( 1 + $percent / 100 ) + $fee ), 2 ),
				'days'       => $days,
			];
		}
		usort( $rates, static fn( array $a, array $b ): int => $a['cost'] <=> $b['cost'] ); // WooCommerce preselects the first rate. Ties keep Melhor Envio's order on PHP 8+ (7.4 sort is not stable).
		return $rates;
	}

	/** @param array<string,mixed> $settings @param array<string,mixed> $package @return array<int,array<string,mixed>>|\WP_Error */
	public static function request( array $settings, array $package ) {
		$token  = trim( (string) ( $settings['token'] ?? '' ) );
		$origin = preg_replace( '/\D+/', '', (string) ( $settings['origin'] ?? '' ) );
		$dest   = preg_replace( '/\D+/', '', (string) ( $package['destination']['postcode'] ?? '' ) );
		if ( '' === $token || 8 !== strlen( (string) $origin ) || 8 !== strlen( (string) $dest ) ) {
			return new \WP_Error( 'brasa_me_config', __( 'Configure o token e o CEP de origem do Melhor Envio e informe um CEP de destino válido.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
		}
		if ( 'BRL' !== get_woocommerce_currency() ) {
			// Melhor Envio reads the declared value and answers in reais: another currency would go as reais and the rate show as that currency.
			return new \WP_Error( 'brasa_me_moeda', __( 'A cotação do Melhor Envio só funciona com o carrinho em reais (BRL).', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
		}
		$products = self::products( $package, $settings );
		if ( is_wp_error( $products ) ) {
			return $products;
		}
		$body = [ 'from' => [ 'postal_code' => $origin ], 'to' => [ 'postal_code' => $dest ], 'products' => $products ];
		$services = $settings['services'] ?? '';
		$services = preg_replace( '/[^0-9,]/', '', is_array( $services ) ? implode( ',', $services ) : (string) $services );
		if ( '' !== $services ) {
			$body['services'] = $services;
		}
		$receipt  = 'yes' === ( $settings['receipt'] ?? '' );
		$own_hand = 'yes' === ( $settings['own_hand'] ?? '' );
		if ( $receipt || $own_hand ) { // Melhor Envio charges these fees on the label, so the quote must carry them too.
			$body['options'] = [ 'receipt' => $receipt, 'own_hand' => $own_hand ];
		}
		$body_json = wp_json_encode( $body );
		$key_data  = wp_json_encode( [ $body, hash( 'sha256', $token ) ] );
		if ( ! is_string( $body_json ) || ! is_string( $key_data ) ) {
			return new \WP_Error( 'brasa_me_encode', __( 'Não foi possível preparar os dados da cotação.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
		}
		$key    = 'brasa_me_quote_' . hash( 'sha256', $key_data );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		[ $code, $response ] = self::post( $token, $body_json, 20 );
		if ( 200 !== $code ) {
			$status = 0 === $code ? 'rede' : (string) $code;
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( 'Cotação do Melhor Envio falhou; status ' . $status . '.', [ 'source' => 'brasa-cotacao-melhor-envio' ] );
			}
			return new \WP_Error( 'brasa_me_api', __( 'O Melhor Envio não respondeu à cotação agora. Tente novamente em instantes.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'brasa_me_response', __( 'A resposta do Melhor Envio não pôde ser lida. Tente novamente em instantes.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
		}
		set_transient( $key, $data, 5 * MINUTE_IN_SECONDS );
		return $data;
	}

	/**
	 * Quotes origin to origin with the default measures when the method is saved, uncached.
	 *
	 * @param array<string,mixed> $settings
	 * @return string Empty when Melhor Envio accepted the setup, otherwise what the store admin must fix.
	 */
	public static function testar( array $settings ): string {
		$token  = trim( (string) ( $settings['token'] ?? '' ) );
		$origin = (string) preg_replace( '/\D+/', '', (string) ( $settings['origin'] ?? '' ) );
		if ( '' === $token ) {
			return __( 'Brasa Cotação de Frete: informe o token pessoal do Melhor Envio, sem ele o checkout não mostra as opções desta zona.', 'brasa-cotacao-de-frete-para-melhor-envio' );
		}
		if ( 8 !== strlen( $origin ) ) {
			return __( 'Brasa Cotação de Frete: o CEP de origem precisa ter 8 dígitos, sem ele o checkout não mostra as opções desta zona.', 'brasa-cotacao-de-frete-para-melhor-envio' );
		}
		$medida = static fn( string $k, float $padrao ): float => is_numeric( $settings[ $k ] ?? null ) && (float) $settings[ $k ] > 0 ? (float) $settings[ $k ] : $padrao;
		$body   = wp_json_encode( [
			'from'     => [ 'postal_code' => $origin ],
			'to'       => [ 'postal_code' => $origin ],
			'products' => [ [ 'id' => 'teste', 'width' => $medida( 'default_width', 16 ), 'height' => $medida( 'default_height', 16 ), 'length' => $medida( 'default_length', 16 ), 'weight' => $medida( 'default_weight', 1 ), 'insurance_value' => 0, 'quantity' => 1 ] ],
		] );
		[ $code ] = self::post( $token, (string) $body, 10 );
		if ( in_array( $code, [ 401, 403 ], true ) ) {
			return __( 'Brasa Cotação de Frete: o Melhor Envio recusou o token pessoal. Gere um token novo com a permissão shipping-calculate e salve de novo.', 'brasa-cotacao-de-frete-para-melhor-envio' );
		}
		if ( 200 !== $code ) {
			return __( 'Brasa Cotação de Frete: a configuração foi salva, mas o Melhor Envio não respondeu ao teste do token agora. Salve de novo em alguns minutos para conferir.', 'brasa-cotacao-de-frete-para-melhor-envio' );
		}
		return '';
	}

	/**
	 * POSTs to the calculate endpoint and keeps the refused-token notice in step with the answer.
	 *
	 * @return array{0:int,1:array<string,mixed>|\WP_Error} HTTP status (0 on network failure) and the raw response.
	 */
	private static function post( string $token, string $body_json, int $timeout ): array {
		$response = wp_remote_post(
			'https://www.melhorenvio.com.br/api/v2/me/shipment/calculate',
			[
				'timeout' => $timeout,
				'headers' => [ 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => 'Brasa Cotacao de Frete para Melhor Envio (contato@designmaster.com.br)' ],
				'body'    => $body_json,
			]
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, [ 401, 403 ], true ) ) {
			update_option( self::RECUSADO, hash( 'sha256', $token ), false );
		} elseif ( 200 === $code && get_option( self::RECUSADO ) === hash( 'sha256', $token ) ) {
			delete_option( self::RECUSADO );
		}
		return [ $code, $response ];
	}

	/**
	 * Melhor Envio's public service list as id => "Carrier - Service", cached for a day (an hour after a failure).
	 *
	 * @return array<int,string>
	 */
	public static function servicos(): array {
		$cached = get_transient( 'brasa_me_servicos' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = wp_remote_get( 'https://www.melhorenvio.com.br/api/v2/me/shipment/services', [ 'timeout' => 10, 'headers' => [ 'Accept' => 'application/json', 'User-Agent' => 'Brasa Cotacao de Frete para Melhor Envio (contato@designmaster.com.br)' ] ] );
		$data     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$list     = [];
		foreach ( is_array( $data ) ? $data : [] as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['name'] ) ) {
				$carrier = is_array( $row['company'] ?? null ) ? (string) ( $row['company']['name'] ?? '' ) : '';
				$list[ (string) absint( $row['id'] ) ] = sanitize_text_field( trim( $carrier . ' - ' . $row['name'], ' -' ) );
			}
		}
		set_transient( 'brasa_me_servicos', $list, $list ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $list;
	}

	/** @param array<string,mixed> $package @param array<string,mixed> $settings @return array<int,array<string,int|float|string>>|\WP_Error */
	private static function products( array $package, array $settings ) {
		$products = [];
		foreach ( (array) ( $package['contents'] ?? [] ) as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() ) {
				continue;
			}
			$quantity = max( 1, absint( $item['quantity'] ?? 1 ) );
			$weight   = (float) wc_get_weight( (float) $product->get_weight(), 'kg' );
			$length   = (float) wc_get_dimension( (float) $product->get_length(), 'cm' );
			$width    = (float) wc_get_dimension( (float) $product->get_width(), 'cm' );
			$height   = (float) wc_get_dimension( (float) $product->get_height(), 'cm' );
			$weight   = $weight > 0 ? $weight : (float) ( $settings['default_weight'] ?? 0 );
			$length   = $length > 0 ? $length : (float) ( $settings['default_length'] ?? 0 );
			$width    = $width > 0 ? $width : (float) ( $settings['default_width'] ?? 0 );
			$height   = $height > 0 ? $height : (float) ( $settings['default_height'] ?? 0 );
			if ( min( $weight, $length, $width, $height ) <= 0 ) {
				return new \WP_Error( 'brasa_me_dimensions', __( 'Preencha peso e dimensões nos produtos ou configure medidas padrão para cotar o frete.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
			}
			$line_total = is_numeric( $item['line_total'] ?? null ) ? (float) $item['line_total'] : (float) $product->get_price() * $quantity;
			$products[] = [
				'id'             => (string) $product->get_id(),
				'width'          => $width,
				'height'         => $height,
				'length'         => $length,
				'weight'         => $weight,
				'insurance_value'=> round( $line_total / $quantity, 2 ),
				'quantity'       => $quantity,
			];
		}
		return $products ?: new \WP_Error( 'brasa_me_empty', __( 'Adicione ao carrinho um produto que precise de envio para calcular o frete.', 'brasa-cotacao-de-frete-para-melhor-envio' ) );
	}
}
