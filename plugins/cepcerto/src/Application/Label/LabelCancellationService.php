<?php
/** Label cancellation use case. */

namespace CepCerto\Application\Label;

use CepCerto\Application\Contracts\LabelGatewayInterface;

final class LabelCancellationService {
	/** @var LabelGatewayInterface */
	private $gateway;

	/** @var callable */
	private $token_provider;

	public function __construct( LabelGatewayInterface $gateway, callable $token_provider ) {
		$this->gateway        = $gateway;
		$this->token_provider = $token_provider;
	}

	/**
	 * @param object $order WooCommerce order adapter.
	 * @return array<string,mixed>
	 */
	public function cancel( $order ) {
		$label = $order->get_meta( '_cepcerto_etiqueta', true );
		if ( ! is_array( $label ) || empty( $label['codigoObjeto'] ) ) {
			throw new LabelException( 'Nenhuma etiqueta encontrada para este pedido.' );
		}

		$token = trim( (string) call_user_func( $this->token_provider ) );
		if ( '' === $token ) {
			throw new LabelException( 'Token de cliente não configurado.' );
		}

		$result = $this->gateway->cancel( $token, (string) $label['codigoObjeto'] );
		if ( ! is_array( $result ) ) {
			throw new LabelException( 'Resposta inválida da API.' );
		}
		if ( empty( $result['sucesso'] ) ) {
			throw new LabelException( isset( $result['mensagem'] ) ? (string) $result['mensagem'] : 'Erro ao cancelar.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Transported to controller and sanitized before JSON output.
		}

		$order->delete_meta_data( '_cepcerto_etiqueta' );
		$order->save();

		return array(
			'message'      => isset( $result['mensagem'] ) ? (string) $result['mensagem'] : 'Etiqueta cancelada com sucesso.',
			'reload_saldo' => true,
		);
	}
}
