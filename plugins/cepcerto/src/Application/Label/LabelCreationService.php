<?php
/** Label creation use case. */

namespace CepCerto\Application\Label;

use CepCerto\Application\Contracts\LabelGatewayInterface;
use CepCerto\Application\Contracts\LabelPayloadBuilderInterface;

final class LabelCreationService {
	/** @var LabelGatewayInterface */
	private $gateway;
	/** @var LabelPayloadBuilderInterface */
	private $payload_builder;
	/** @var callable */
	private $token_provider;

	public function __construct( LabelGatewayInterface $gateway, LabelPayloadBuilderInterface $payload_builder, callable $token_provider ) {
		$this->gateway         = $gateway;
		$this->payload_builder = $payload_builder;
		$this->token_provider  = $token_provider;
	}

	public function create( $order ) {
		$existing = $order->get_meta( '_cepcerto_etiqueta', true );
		if ( is_array( $existing ) && ! empty( $existing['codigoObjeto'] ) ) {
			throw new LabelException( 'Etiqueta já gerada para este pedido.' );
		}
		$token = trim( (string) call_user_func( $this->token_provider ) );
		if ( '' === $token ) {
			throw new LabelException( 'Token de cliente não configurado.' );
		}

		$result = $this->gateway->create( $this->payload_builder->build( $order, $token ) );
		if ( ! is_array( $result ) ) {
			throw new LabelException( 'Resposta inválida da API.' );
		}
		$freight = isset( $result['frete'] ) && is_array( $result['frete'] ) ? $result['frete'] : array();
		$status  = strtolower( trim( (string) ( $result['status'] ?? '' ) ) );
		$message = isset( $result['mensagem'] ) ? (string) $result['mensagem'] : '';
		$is_processing = in_array( $status, array( 'pendente', 'processing', 'rendering_label' ), true )
			&& ! empty( $freight['codigoObjeto'] )
			&& ! preg_match( '/saldo.*(?:insuficiente|indispon[ií]vel)/iu', $message );

		if ( $is_processing ) {
			return array(
				'frete'        => $freight,
				'pending'      => true,
				'message'      => '' !== $message ? $message : 'A transportadora está preparando a etiqueta.',
				'retry_after'  => 5,
				'reload_saldo' => true,
			);
		}
		if ( empty( $result['sucesso'] ) ) {
			throw new LabelException( isset( $result['mensagem'] ) ? (string) $result['mensagem'] : 'Erro desconhecido da API.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sanitized by controller before JSON output.
		}

		$order->update_meta_data( '_cepcerto_etiqueta', $freight );
		$order->save();

		return array(
			'frete'        => $freight,
			'message'      => isset( $result['mensagem'] ) ? (string) $result['mensagem'] : 'Etiqueta gerada com sucesso.',
			'reload_saldo' => true,
		);
	}
}
