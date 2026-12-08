<?php
/** Administrative label endpoints. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Label\LabelCancellationService;
use CepCerto\Application\Label\LabelCreationService;
use CepCerto\Application\Label\LabelException;

final class LabelController {
	/** @var LabelCancellationService */
	private $cancellation;
	/** @var LabelCreationService */
	private $creation;

	public function __construct( LabelCancellationService $cancellation, LabelCreationService $creation ) {
		$this->cancellation = $cancellation;
		$this->creation     = $creation;
	}

	public function register() {
		add_action( 'wp_ajax_cepcerto_cancelar_etiqueta', array( $this, 'cancel' ) );
		add_action( 'wp_ajax_cepcerto_gerar_etiqueta', array( $this, 'create' ) );
		add_action( 'wp_ajax_cepcerto_order_lookup_postcode', array( $this, 'lookup_postcode' ) );
	}

	public function lookup_postcode() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'cepcerto_etiqueta' ) ) {
			wp_send_json_error( array( 'message' => 'Nonce inválido.' ), 400 );
		}
		$postcode = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$postcode = preg_replace( '/\D+/', '', $postcode );
		if ( 8 !== strlen( $postcode ) ) {
			wp_send_json_error( array( 'message' => 'Informe um CEP válido.' ), 422 );
		}
		$result = ( new \CEPCERTO_Api() )->consultar_cep( $postcode );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $result->get_error_message() ) ), 422 );
		}
		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : $result;
		wp_send_json_success( array(
			'street' => sanitize_text_field( (string) ( $data['logradouro'] ?? '' ) ),
			'neighborhood' => sanitize_text_field( (string) ( $data['bairro'] ?? '' ) ),
			'city' => sanitize_text_field( (string) ( $data['localidade'] ?? $data['cidade'] ?? '' ) ),
			'state' => strtoupper( sanitize_text_field( (string) ( $data['uf'] ?? '' ) ) ),
		) );
	}

	public function create() {
		$order = $this->authorized_order();
		if ( isset( $_POST['recipient_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorized_order().
			$recipient = $this->recipient_input();
			$this->validate_recipient( $recipient );
			$this->save_recipient( $order, $recipient );
		}
		try {
			$result = $this->creation->create( $order );
		} catch ( LabelException $exception ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $exception->getMessage() ) ), 400 );
		}
		$result['message'] = sanitize_text_field( $result['message'] );
		wp_send_json_success( $result, 200 );
	}

	private function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( in_array( strlen( $digits ), array( 12, 13 ), true ) && 0 === strpos( $digits, '55' ) ) {
			$digits = substr( $digits, 2 );
		}
		return $digits;
	}

	private function recipient_input() {
		$fields = array( 'name', 'document', 'phone', 'email', 'postcode', 'street', 'number', 'complement', 'neighborhood', 'city', 'state' );
		$data   = array();
		foreach ( $fields as $field ) {
			$key = 'recipient_' . $field;
			$data[ $field ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorized_order().
		}
		$data['document'] = preg_replace( '/\D+/', '', $data['document'] );
		$data['phone']    = $this->normalize_phone( $data['phone'] );
		$data['postcode'] = preg_replace( '/\D+/', '', $data['postcode'] );
		$data['state']    = strtoupper( $data['state'] );
		$data['email']    = sanitize_email( $data['email'] );
		return $data;
	}

	private function validate_recipient( array $data ) {
		$required = array(
			'name' => 'nome completo', 'postcode' => 'CEP', 'street' => 'logradouro', 'number' => 'número',
			'neighborhood' => 'bairro', 'city' => 'cidade', 'state' => 'UF',
		);
		foreach ( $required as $field => $label ) {
			if ( '' === trim( (string) $data[ $field ] ) ) {
				$this->recipient_error( $field, 'Informe ' . $label . ' do destinatário.' );
			}
		}
		if ( ! in_array( strlen( $data['document'] ), array( 11, 14 ), true ) ) {
			$this->recipient_error( 'document', 'Informe CPF ou CNPJ com 11 ou 14 dígitos.' );
		}
		if ( strlen( $data['phone'] ) < 10 || strlen( $data['phone'] ) > 11 ) {
			$this->recipient_error( 'phone', 'Informe telefone com DDD e 10 ou 11 dígitos.' );
		}
		if ( 8 !== strlen( $data['postcode'] ) ) {
			$this->recipient_error( 'postcode', 'Informe um CEP com 8 dígitos.' );
		}
		if ( 2 !== strlen( $data['state'] ) ) {
			$this->recipient_error( 'state', 'Informe a UF com 2 letras.' );
		}
		if ( '' !== $data['email'] && ! is_email( $data['email'] ) ) {
			$this->recipient_error( 'email', 'Informe um e-mail válido.' );
		}
	}

	private function recipient_error( $field, $message ) {
		wp_send_json_error( array( 'code' => 'invalid_recipient_data', 'field' => sanitize_key( $field ), 'message' => sanitize_text_field( $message ) ), 422 );
	}

	private function save_recipient( $order, array $data ) {
		$name_parts = preg_split( '/\s+/', trim( $data['name'] ), 2 );
		$first_name = (string) ( $name_parts[0] ?? '' );
		$last_name  = (string) ( $name_parts[1] ?? '' );
		foreach ( array( 'shipping', 'billing' ) as $type ) {
			$order->{ 'set_' . $type . '_first_name' }( $first_name );
			$order->{ 'set_' . $type . '_last_name' }( $last_name );
			$order->{ 'set_' . $type . '_postcode' }( $data['postcode'] );
			$order->{ 'set_' . $type . '_address_1' }( $data['street'] );
			$order->{ 'set_' . $type . '_address_2' }( $data['complement'] );
			$order->{ 'set_' . $type . '_city' }( $data['city'] );
			$order->{ 'set_' . $type . '_state' }( $data['state'] );
			$order->update_meta_data( '_' . $type . '_number', $data['number'] );
			$order->update_meta_data( '_' . $type . '_neighborhood', $data['neighborhood'] );
		}
		$order->set_billing_phone( $data['phone'] );
		if ( is_callable( array( $order, 'set_shipping_phone' ) ) ) {
			$order->set_shipping_phone( $data['phone'] );
		} else {
			$order->update_meta_data( '_shipping_phone', $data['phone'] );
		}
		if ( '' !== $data['email'] ) { $order->set_billing_email( $data['email'] ); }
		$order->update_meta_data( '_billing_cpf_cnpj', $data['document'] );
		$order->delete_meta_data( '_billing_cpf' );
		$order->delete_meta_data( '_billing_cnpj' );
		$order->update_meta_data( 11 === strlen( $data['document'] ) ? '_billing_cpf' : '_billing_cnpj', $data['document'] );
		$order->save();
	}

	public function cancel() {
		$order = $this->authorized_order();
		try {
			$result = $this->cancellation->cancel( $order );
		} catch ( LabelException $exception ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $exception->getMessage() ) ), 400 );
		}
		$result['message'] = sanitize_text_field( $result['message'] );
		wp_send_json_success( $result, 200 );
	}

	private function authorized_order() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'cepcerto_etiqueta' ) ) {
			wp_send_json_error( array( 'message' => 'Nonce inválido.' ), 400 );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		if ( $order_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Pedido inválido.' ), 400 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_send_json_error( array( 'message' => 'Pedido não encontrado.' ), 404 );
		}

		return $order;
	}
}
