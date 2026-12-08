<?php
/** Administrative AJAX endpoints for the CepCerto account. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Account\AccountException;
use CepCerto\Application\Account\AccountService;

final class AccountController {
	/** @var AccountService */
	private $service;

	public function __construct( AccountService $service ) {
		$this->service = $service;
	}

	public function register() {
		add_action( 'wp_ajax_cepcerto_consultar_saldo', array( $this, 'balance' ) );
		add_action( 'wp_ajax_cepcerto_adicionar_credito', array( $this, 'add_credit' ) );
		add_action( 'wp_ajax_cepcerto_financeiro', array( $this, 'transactions' ) );
	}

	/** Render the credit and PIX screen without performing a financial request. */
	public function render_balance() {
		$this->render_view( 'balance.php' );
	}

	/** Render the transaction screen; data is loaded only after the browser AJAX request. */
	public function render_transactions() {
		$this->render_view( 'transactions.php' );
	}

	public function balance() {
		$this->authorize( 'cepcerto_consultar_saldo' );
		$this->respond(
			static function ( AccountService $service ) {
				return $service->balance();
			}
		);
	}

	public function add_credit() {
		$this->authorize( 'cepcerto_adicionar_credito' );
		$amount = $this->decimal_input( 'valor_credito' );
		$this->respond(
			static function ( AccountService $service ) use ( $amount ) {
				return $service->add_credit( $amount );
			}
		);
	}

	public function transactions() {
		$this->authorize( 'cepcerto_financeiro' );
		$limit  = $this->integer_input( 'limit' );
		$offset = $this->integer_input( 'offset' );
		$this->respond(
			static function ( AccountService $service ) use ( $limit, $offset ) {
				return $service->transactions( $limit, $offset );
			}
		);
	}

	private function authorize( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			wp_send_json_error( array( 'message' => 'Nonce inválido.' ), 400 );
		}
	}

	private function decimal_input( $key ) {
		$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
		$value = preg_replace( '/[^0-9,.-]+/', '', trim( $value ) );
		if ( false !== strpos( $value, ',' ) ) {
			$value = str_replace( '.', '', $value );
			$value = str_replace( ',', '.', $value );
		}
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	private function integer_input( $key ) {
		return isset( $_POST[ $key ] ) ? intval( wp_unslash( $_POST[ $key ] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by authorize().
	}

	private function respond( callable $operation ) {
		try {
			$result = call_user_func( $operation, $this->service );
		} catch ( AccountException $exception ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $exception->getMessage() ) ), 400 );
		}
		wp_send_json_success( $result, 200 );
	}

	private function render_view( $filename ) {
		$view = CEPCERTO_PLUGIN_DIR . 'views/admin/account/' . basename( (string) $filename );
		if ( is_readable( $view ) ) {
			require $view;
		}
	}
}
