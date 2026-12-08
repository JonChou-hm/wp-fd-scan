<?php
/** Builds the legacy label payload from a WooCommerce order. */

namespace CepCerto\Infrastructure\WooCommerce;

use CepCerto\Application\Contracts\LabelPayloadBuilderInterface;
use CepCerto\Application\Label\LabelException;
use CepCerto\Domain\Package\MeasurementConverter;

final class WooCommerceLabelPayloadBuilder implements LabelPayloadBuilderInterface {
	public function build( $order, $token ) {
		$converter       = new MeasurementConverter();
		$origin_postcode = $this->digits( cepcerto_get_option( 'cepcerto_origin_cep', '' ) );
		$destination     = (string) $order->get_shipping_postcode();
		$destination     = $this->digits( '' !== $destination ? $destination : $order->get_billing_postcode() );
		if ( '' === $origin_postcode || '' === $destination ) {
			throw new LabelException( 'CEP de origem ou destino não configurado.' );
		}

		$weight = $converter->weight_to_kilograms( cepcerto_get_option( 'cepcerto_default_weight', 1 ), get_option( 'woocommerce_weight_unit', 'kg' ) );
		$width  = $converter->dimension_to_centimeters( cepcerto_get_option( 'cepcerto_default_width', 15.2 ), get_option( 'woocommerce_dimension_unit', 'cm' ) );
		$height = $converter->dimension_to_centimeters( cepcerto_get_option( 'cepcerto_default_height', 10.5 ), get_option( 'woocommerce_dimension_unit', 'cm' ) );
		$length = $converter->dimension_to_centimeters( cepcerto_get_option( 'cepcerto_default_length', 20 ), get_option( 'woocommerce_dimension_unit', 'cm' ) );
		if ( $weight <= 0 || $width <= 0 || $height <= 0 || $length <= 0 ) {
			throw new LabelException( 'Dimensões ou peso padrão inválidos. Verifique as configurações.' );
		}

		$products = array();
		$total    = 0.0;
		foreach ( $order->get_items() as $item ) {
			$quantity = max( 1, (int) $item->get_quantity() );
			$item_total = (float) $item->get_total();
			$total += $item_total;
			$products[] = array(
				'descricao'  => $this->truncate( $item->get_name(), 80 ),
				'valor'      => number_format( $item_total / $quantity, 2, ',', '' ),
				'quantidade' => (string) $quantity,
			);
		}

		$name = trim( (string) $order->get_shipping_first_name() . ' ' . (string) $order->get_shipping_last_name() );
		$name = '' !== $name ? $name : trim( (string) $order->get_formatted_billing_full_name() );
		$phone = $this->phone_digits( $order->get_billing_phone() );
		if ( strlen( $phone ) < 10 || strlen( $phone ) > 11 ) {
			throw new LabelException( 'O telefone do destinatário deve conter DDD e 10 ou 11 dígitos.' );
		}
		$document = $this->order_document( $order );
		if ( 11 !== strlen( $document ) && 14 !== strlen( $document ) ) {
			throw new LabelException( 'Informe CPF ou CNPJ válido no pedido antes de gerar a etiqueta.' );
		}

		$street = (string) $order->get_shipping_address_1();
		$street = '' !== $street ? $street : (string) $order->get_billing_address_1();
		$complement = (string) $order->get_shipping_address_2();
		$complement = '' !== $complement ? $complement : (string) $order->get_billing_address_2();
		$complement = '' !== trim( $complement ) ? $complement : '-';
		$number = $order->get_meta( '_shipping_number', true );
		$number = ! empty( $number ) ? $number : $order->get_meta( '_billing_number', true );
		$number = ! empty( $number ) ? (string) $number : 'S/N';
		$neighborhood = $order->get_meta( '_shipping_neighborhood', true );
		$neighborhood = ! empty( $neighborhood ) ? $neighborhood : $order->get_meta( '_billing_neighborhood', true );
		if ( '' === trim( (string) $neighborhood ) ) {
			throw new LabelException( 'Informe o bairro do destinatário no pedido antes de gerar a etiqueta.' );
		}

		return array(
			// Stable per store/order: retries recover the same API job and never issue twice.
			'request_id' => 'wordpress_' . hash( 'sha256', home_url( '/' ) ) . '_order_' . (string) $order->get_id(),
			'pedido' => 'WC-' . (string) $order->get_id(),
			'token_cliente_postagem' => $token, 'tipo_entrega' => $this->delivery_type( $order ),
			'cep_remetente' => $origin_postcode, 'cep_destinatario' => $destination,
			'peso' => $converter->format( $weight ), 'altura' => $converter->format( $height ),
			'largura' => $converter->format( $width ), 'comprimento' => $converter->format( $length ),
			'valor_encomenda' => (string) max( 50, min( 35000, $total ) ),
			'nome_remetente' => (string) cepcerto_get_option( 'cepcerto_nome_remetente', '' ),
			'cpf_cnpj_remetente' => $this->digits( cepcerto_get_option( 'cepcerto_cpf_cnpj_remetente', '' ) ),
			'whatsapp_remetente' => $this->digits( cepcerto_get_option( 'cepcerto_whatsapp_remetente', '' ) ),
			'email_remetente' => (string) cepcerto_get_option( 'cepcerto_email_remetente', '' ),
			'logradouro_remetente' => (string) cepcerto_get_option( 'cepcerto_logradouro_remetente', '' ),
			'bairro_remetente' => (string) cepcerto_get_option( 'cepcerto_bairro_remetente', '' ),
			'numero_endereco_remetente' => (string) cepcerto_get_option( 'cepcerto_numero_endereco_remetente', '' ),
			'complemento_remetente' => (string) cepcerto_get_option( 'cepcerto_complemento_remetente', '' ),
			'nome_destinatario' => $name, 'cpf_cnpj_destinatario' => $document,
			'whatsapp_destinatario' => $phone, 'email_destinatario' => $this->truncate( $order->get_billing_email(), 50 ),
			'logradouro_destinatario' => $this->truncate( $street, 40 ), 'bairro_destinatario' => $this->truncate( $neighborhood, 30 ),
			'numero_endereco_destinatario' => $this->truncate( $number, 10 ), 'complemento_destinatario' => $this->truncate( $complement, 20 ),
			'tipo_doc_fiscal' => 'declaracao', 'produtos' => $products,
		);
	}

	private function delivery_type( $order ) {
		$map = array( 'pac' => 'pac', 'sedex' => 'sedex', 'jadlog_package' => 'jadlog-package', 'jadlog_dotcom' => 'jadlog-dotcom', 'loggi' => 'loggi' );
		foreach ( $order->get_shipping_methods() as $method ) {
			$id = strtolower( (string) $method->get_method_id() );
			$key = 0 === strpos( $id, 'cepcerto_' ) ? str_replace( 'cepcerto_', '', $id ) : '';
			if ( isset( $map[ $key ] ) ) { return $map[ $key ]; }
			$title = strtolower( (string) $method->get_method_title() );
			foreach ( array( 'loggi', 'sedex', 'pac' ) as $type ) { if ( false !== strpos( $title, $type ) ) { return $type; } }
		}
		return 'pac';
	}

	private function order_document( $order ) {
		foreach ( array( '_billing_cpf', '_billing_cnpj', '_billing_cpf_cnpj', 'billing_cpf' ) as $key ) {
			$value = $order->get_meta( $key, true );
			if ( ! empty( $value ) ) { return $this->digits( $value ); }
		}
		return '';
	}

	private function digits( $value ) { return (string) preg_replace( '/\D+/', '', (string) $value ); }
	private function phone_digits( $value ) {
		$digits = $this->digits( $value );
		if ( in_array( strlen( $digits ), array( 12, 13 ), true ) && 0 === strpos( $digits, '55' ) ) {
			$digits = substr( $digits, 2 );
		}
		return $digits;
	}
	private function truncate( $value, $length ) { return function_exists( 'mb_substr' ) ? mb_substr( (string) $value, 0, $length ) : substr( (string) $value, 0, $length ); }
}
