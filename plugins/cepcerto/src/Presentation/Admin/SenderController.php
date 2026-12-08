<?php
/** Administrative AJAX endpoints for sender setup. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Sender\PostalCodeLookupException;
use CepCerto\Application\Sender\PostalCodeLookupService;
use CepCerto\Application\Sender\SenderService;
use CepCerto\Application\Sender\SenderValidationException;

final class SenderController {
	/** @var SenderService */
	private $sender_service;

	/** @var PostalCodeLookupService */
	private $postal_code_service;

	public function __construct( SenderService $sender_service, PostalCodeLookupService $postal_code_service ) {
		$this->sender_service      = $sender_service;
		$this->postal_code_service = $postal_code_service;
	}

	public function register() {
		add_action( 'wp_ajax_cepcerto_consultar_cep_origem', array( $this, 'lookup_postal_code' ) );
		add_action( 'wp_ajax_cepcerto_salvar_remetente', array( $this, 'save' ) );
	}

	public function render() {
		$model = $this->sender_service->current();
		$view  = CEPCERTO_PLUGIN_DIR . 'views/admin/sender.php';
		if ( is_readable( $view ) ) {
			require $view;
		}
	}

	public function lookup_postal_code() {
		$this->authorize( 'cepcerto_consultar_cep_origem', 'Nonce inválido.' );
		$postal_code = isset( $_POST['cep'] ) ? sanitize_text_field( wp_unslash( $_POST['cep'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().

		try {
			$result = $this->postal_code_service->lookup( $postal_code );
		} catch ( PostalCodeLookupException $exception ) {
			wp_send_json_error(
				array( 'message' => sanitize_text_field( $exception->getMessage() ), 'error_code' => $exception->error_code() ),
				400
			);
		}

		wp_send_json_success( $result, 200 );
	}

	public function save() {
		$this->authorize( 'cepcerto_salvar_remetente', 'Não foi possível validar a solicitação.' );

		try {
			$this->sender_service->save(
				array(
					'name'         => $this->text_input( 'cepcerto_nome_remetente' ),
					'document'     => $this->text_input( 'cepcerto_cpf_cnpj_remetente' ),
					'whatsapp'     => $this->text_input( 'cepcerto_whatsapp_remetente' ),
					'email'        => $this->email_input( 'cepcerto_email_remetente' ),
					'postal_code'  => $this->text_input( 'cepcerto_origin_cep' ),
					'street'       => $this->text_input( 'cepcerto_logradouro_remetente' ),
					'neighborhood' => $this->text_input( 'cepcerto_bairro_remetente' ),
					'number'       => $this->text_input( 'cepcerto_numero_endereco_remetente' ),
					'complement'   => $this->text_input( 'cepcerto_complemento_remetente' ),
					'city'         => $this->text_input( 'cepcerto_cidade_remetente' ),
					'state'        => $this->text_input( 'cepcerto_uf_remetente' ),
				)
			);
		} catch ( SenderValidationException $exception ) {
			wp_send_json_error( array( 'message' => $exception->getMessage() ), 422 );
		}

		wp_send_json_success(
			array(
				'message'        => 'Dados salvos com sucesso. As demais abas foram liberadas.',
				'setup_complete' => cepcerto_sender_setup_complete(),
			)
		);
	}

	private function authorize( $action, $message ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			wp_send_json_error( array( 'message' => $message ), 400 );
		}
	}

	private function text_input( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
	}

	private function email_input( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_email( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
	}
}
