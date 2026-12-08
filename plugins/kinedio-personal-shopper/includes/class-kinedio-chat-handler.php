<?php
/**
 * Chat turn orchestrator (AJAX entry point).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Chat_Handler
 */
class Kinedio_Chat_Handler {

	/**
	 * Run a complete turn.
	 *
	 * @param string                   $message         User message.
	 * @param array                    $history         History.
	 * @param array<string,mixed>|null $catalog_session  Previous-turn catalog state (round-tripped from the client).
	 * @param array<string,mixed>|null $products_context Previous-turn variable-product schema (round-tripped from the client).
	 * @param string|null              $progress_token   Client turn token for progress polling (optional).
	 * @return array|\WP_Error
	 */
	public function run_turn( $message, array $history, $catalog_session = null, $products_context = null, $progress_token = null ) {
		$this->maybe_set_request_locale();

		Kinedio_Turn_Time_Budget::begin();

		$emitter = new Kinedio_Turn_Emitter_Noop();
		$token   = Kinedio_Turn_Progress::sanitize_client_token( $progress_token );
		if ( Kinedio_Turn_Progress::is_enabled() && '' !== $token ) {
			$emitter = new Kinedio_Turn_Emitter_Store( $token );
			$emitter->emit(
				'start',
				array(
					'ts' => time(),
				)
			);
		}

		$turn_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'kinedio_', true );
		$t0      = microtime( true );

		$context = new Kinedio_Agent_Context();
		if ( is_array( $catalog_session ) ) {
			$context->hydrate_catalog_session_from_client( $catalog_session );
		}
		if ( is_array( $products_context ) ) {
			$context->hydrate_products_context_from_client( $products_context );
		}
		$loop   = new Kinedio_Agent_Loop();
		$result = $loop->run( $message, $history, $context, $emitter );

		$duration_ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );

		if ( is_wp_error( $result ) ) {
			$emitter->emit(
				'error',
				array(
					'ts' => time(),
				)
			);
			$emitter->finish();
			Kinedio_Turn_Logger::log_error(
				array(
					'turn_id'     => $turn_id,
					'duration_ms' => $duration_ms,
				),
				$result
			);
			Kinedio_Diagnostics_Store::record(
				array(
					'outcome'     => 'error',
					'duration_ms' => $duration_ms,
					'error_code'  => $result->get_error_code(),
					'model'       => Kinedio_Model_Tiers::get_selected_model_id(),
				)
			);
			return $result;
		}

		$builder = new Kinedio_Payload_Builder();
		$usage   = isset( $result['usage'] ) && is_array( $result['usage'] ) ? $result['usage'] : array();

		$terminated_by = isset( $result['terminated_by'] ) && is_string( $result['terminated_by'] ) ? $result['terminated_by'] : 'unknown';

		$tool_trace = isset( $result['tool_trace'] ) && is_array( $result['tool_trace'] ) ? $result['tool_trace'] : array();
		$final_text = Kinedio_Cart_Reply_Guard::sanitize( $result['final_text'], $tool_trace );

		$payload = $builder->build(
			$final_text,
			$context,
			array(
				'iterations'    => $result['iterations'],
				'tool_trace'    => $result['tool_trace'],
				'usage'         => $usage,
				'terminated_by' => $terminated_by,
			)
		);

		if ( ! Kinedio_Frontend::should_show_iterations_meta() && isset( $payload['meta'] ) && is_array( $payload['meta'] ) ) {
			unset( $payload['meta']['iterations'] );
		}

		$cards_log = array();
		if ( ! empty( $payload['cards'] ) && is_array( $payload['cards'] ) ) {
			foreach ( $payload['cards'] as $card ) {
				if ( ! is_array( $card ) ) {
					continue;
				}
				$cards_log[] = array(
					'id'    => isset( $card['product_id'] ) ? (int) $card['product_id'] : 0,
					'title' => isset( $card['title'] ) ? (string) $card['title'] : '',
					'link'  => isset( $card['url'] ) ? (string) $card['url'] : '',
				);
			}
		}

		$log_ctx = array(
			'turn_id'          => $turn_id,
			'duration_ms'      => $duration_ms,
			'iterations'       => $result['iterations'],
			'tool_trace'       => $result['tool_trace'],
			'api_calls_ms'     => isset( $result['api_calls_ms'] ) && is_array( $result['api_calls_ms'] ) ? $result['api_calls_ms'] : array(),
			'usage'            => $usage,
			'terminated_by'    => $terminated_by,
			'cards_count'      => isset( $payload['cards'] ) && is_array( $payload['cards'] ) ? count( $payload['cards'] ) : 0,
			'cards'            => $cards_log,
			'hydration_source' => isset( $payload['hydration_source'] ) ? (string) $payload['hydration_source'] : '',
		);
		if ( ! empty( $result['reply_language'] ) && is_array( $result['reply_language'] ) ) {
			$rl = $result['reply_language'];
			if ( ! empty( $rl['policy'] ) ) {
				$log_ctx['reply_language_policy'] = (string) $rl['policy'];
			}
			if ( ! empty( $rl['reply_locale'] ) ) {
				$log_ctx['reply_locale'] = (string) $rl['reply_locale'];
			}
			if ( ! empty( $rl['client_locale_hint'] ) ) {
				$log_ctx['client_locale_hint'] = (string) $rl['client_locale_hint'];
			}
		}
		Kinedio_Turn_Logger::log_success( $log_ctx );

		Kinedio_Diagnostics_Store::record(
			array_merge(
				$log_ctx,
				array(
					'outcome' => 'success',
					'model'   => Kinedio_Model_Tiers::get_selected_model_id(),
				)
			)
		);

		if ( class_exists( 'Kinedio_Availability' ) ) {
			Kinedio_Availability::clear_credit_block( 'turn_success' );
		}

		$response = array(
			'success'          => true,
			'message_payload'  => $payload,
			'message'          => $payload['text'],
			'turn_id'          => $turn_id,
			'duration_ms'      => $duration_ms,
			'catalog_session'  => $context->export_catalog_session_for_client(),
			'products_context' => $context->export_products_context_for_client(),
		);

		$cart_refresh = Kinedio_Cart_Fragments::build_client_payload_from_tool_trace( $tool_trace );
		if ( ! empty( $cart_refresh ) ) {
			$response = array_merge( $response, $cart_refresh );
		}

		$emitter->finish();

		return $response;
	}

	/**
	 * Apply user locale filter from the AJAX request (browser).
	 *
	 * @return void
	 */
	private function maybe_set_request_locale() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in Kinedio_Frontend::ajax_chat.
		if ( empty( $_POST['locale'] ) || ! is_string( $_POST['locale'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in Kinedio_Frontend::ajax_chat.
		$locale = sanitize_text_field( wp_unslash( $_POST['locale'] ) );
		if ( '' === $locale ) {
			return;
		}
		add_filter(
			'kinedio_user_locale',
			function () use ( $locale ) {
				return $locale;
			},
			5
		);
	}
}
