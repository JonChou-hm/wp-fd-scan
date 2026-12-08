<?php
/**
 * WhatsApp connection orchestration service.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\API;

use Revenuza\RevenueAutomation\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Class ConnectionService
 */
final class ConnectionService {

	/**
	 * Save connection configuration without verifying the API yet.
	 *
	 * @param string      $waba_id        WABA ID.
	 * @param string      $phone_number_id Phone number ID.
	 * @param string|null $access_token   Access token or null to retain existing token.
	 * @return APIResponse
	 */
	public function save_configuration( string $waba_id, string $phone_number_id, ?string $access_token = null ): APIResponse {
		if ( '' === $waba_id || '' === $phone_number_id ) {
			return APIResponse::failure(
				__( 'WhatsApp Business Account ID and Phone Number ID are required.', 'revenuza-revenue-automation' )
			);
		}

		if ( ! WhatsAppAuth::is_test_mode() && null === $access_token && ! WhatsAppAuth::has_access_token() ) {
			return APIResponse::failure(
				__( 'A WhatsApp access token is required.', 'revenuza-revenue-automation' )
			);
		}

		WhatsAppAuth::save_configuration( $waba_id, $phone_number_id, $access_token );
		WhatsAppAuth::update_connection_metadata(
			array(
				'status'          => 'disconnected',
				'last_error'      => '',
				'last_error_code' => '',
			)
		);

		Logger::log( 'info', 'WhatsApp connection settings saved.' );

		return APIResponse::success(
			array(
				'message' => __( 'WhatsApp connection settings saved.', 'revenuza-revenue-automation' ),
			)
		);
	}

	/**
	 * Verify stored credentials against the Meta API.
	 *
	 * @return APIResponse
	 */
	public function verify_connection(): APIResponse {
		$client = WhatsAppClientFactory::create();

		if ( null === $client ) {
			return APIResponse::failure(
				__( 'WhatsApp credentials are incomplete. Please save your configuration first.', 'revenuza-revenue-automation' )
			);
		}

		Logger::log(
			'info',
			'WhatsApp connection verification started.',
			array(
				'mode' => WhatsAppAuth::get_api_mode(),
			)
		);

		$phone_response = $client->verify_connection();

		if ( ! $phone_response->success ) {
			$this->mark_connection_failed( $phone_response );

			return $phone_response;
		}

		$waba_response               = $client->get_business_account();
		$metadata                    = $this->build_metadata_from_responses( $phone_response, $waba_response );
		$metadata['status']          = 'connected';
		$metadata['verified_at']     = current_time( 'mysql' );
		$metadata['last_error']      = '';
		$metadata['last_error_code'] = '';

		WhatsAppAuth::update_connection_metadata( $metadata );

		Logger::log(
			'info',
			'WhatsApp connection verified successfully.',
			array(
				'phone_number_id' => WhatsAppAuth::get_phone_number_id(),
			)
		);

		return APIResponse::success(
			array(
				'message'    => __( 'WhatsApp connection verified successfully.', 'revenuza-revenue-automation' ),
				'connection' => WhatsAppAuth::get_connection_status(),
			)
		);
	}

	/**
	 * Refresh cached account and phone number information.
	 *
	 * @return APIResponse
	 */
	public function refresh_account_information(): APIResponse {
		$client = WhatsAppClientFactory::create();

		if ( null === $client ) {
			return APIResponse::failure(
				__( 'WhatsApp credentials are incomplete. Please save your configuration first.', 'revenuza-revenue-automation' )
			);
		}

		Logger::log( 'info', 'WhatsApp account information refresh started.' );

		$phone_response   = $client->get_phone_number();
		$waba_response    = $client->get_business_account();
		$numbers_response = $client->get_phone_numbers();

		if ( ! $phone_response->success ) {
			$this->mark_connection_failed( $phone_response );

			return $phone_response;
		}

		$metadata                    = $this->build_metadata_from_responses( $phone_response, $waba_response );
		$metadata['status']          = 'connected';
		$metadata['verified_at']     = current_time( 'mysql' );
		$metadata['last_error']      = '';
		$metadata['last_error_code'] = '';

		WhatsAppAuth::update_connection_metadata( $metadata );

		Logger::log( 'info', 'WhatsApp account information refreshed.' );

		return APIResponse::success(
			array(
				'message'       => __( 'WhatsApp account information refreshed.', 'revenuza-revenue-automation' ),
				'connection'    => WhatsAppAuth::get_connection_status(),
				'phone_numbers' => $numbers_response->success ? ( $numbers_response->data['data'] ?? array() ) : array(),
			)
		);
	}

	/**
	 * Send a controlled test template message.
	 *
	 * @param string             $recipient_phone Recipient phone number.
	 * @param string             $template_name_or_id Template name or DB record ID.
	 * @param string             $template_lang   Template language code.
	 * @param array<int, string> $parameters      Body parameter values.
	 * @param array<int, string> $header_params   Header parameter values / media link.
	 * @param array<string, string> $button_params Button parameter values keyed by index.
	 * @return APIResponse
	 */
	public function send_test_message(
		string $recipient_phone,
		string $template_name_or_id,
		string $template_lang = '',
		array $parameters = array(),
		array $header_params = array(),
		array $button_params = array()
	): APIResponse {
		$client = WhatsAppClientFactory::create();

		if ( null === $client ) {
			return APIResponse::failure(
				__( 'WhatsApp credentials are incomplete. Please verify your connection first.', 'revenuza-revenue-automation' )
			);
		}

		if ( 'connected' !== WhatsAppAuth::get_connection_status()['status'] ) {
			return APIResponse::failure(
				__( 'WhatsApp is not connected. Please verify your connection before sending a test message.', 'revenuza-revenue-automation' )
			);
		}

		$recipient_phone = $this->normalize_phone_number( $recipient_phone );

		if ( '' === $recipient_phone ) {
			return APIResponse::failure(
				__( 'Please enter a valid recipient phone number in international format.', 'revenuza-revenue-automation' )
			);
		}

		$waba_id      = WhatsAppAuth::get_waba_id();
		$phone_num_id = WhatsAppAuth::get_phone_number_id();
		$repo         = new \Revenuza\RevenueAutomation\Templates\TemplateRepository();
		$template_row = null;

		if ( is_numeric( $template_name_or_id ) && (int) $template_name_or_id > 0 ) {
			$template_row = $repo->find( (int) $template_name_or_id );
		}

		if ( ! $template_row && '' !== $template_name_or_id ) {
			$template_row = $repo->find_by_name_language( $template_name_or_id, $template_lang, $waba_id );
		}

		if ( ! $template_row && WhatsAppAuth::is_test_mode() ) {
			( new \Revenuza\RevenueAutomation\Templates\TemplateSyncService() )->seed_mock_templates();
			if ( is_numeric( $template_name_or_id ) && (int) $template_name_or_id > 0 ) {
				$template_row = $repo->find( (int) $template_name_or_id );
			}
			if ( ! $template_row && '' !== $template_name_or_id ) {
				$template_row = $repo->find_by_name_language( $template_name_or_id, $template_lang, $waba_id );
			}
		}

		if ( ! $template_row && '' !== $template_name_or_id && '' !== $template_lang ) {
			$any_lang_row = $repo->find_by_name_language( $template_name_or_id, '', $waba_id );
			if ( $any_lang_row ) {
				Logger::log(
					'error',
					'WhatsApp test message pre-send validation failed: language mismatch.',
					array(
						'template_name'   => $template_name_or_id,
						'requested_lang'  => $template_lang,
						'synced_lang'     => $any_lang_row['language'] ?? '',
						'waba_id'         => $waba_id,
						'phone_number_id' => $phone_num_id,
					)
				);
				return APIResponse::failure(
					__( 'Selected WhatsApp template is not available for the configured language. Please sync templates again.', 'revenuza-revenue-automation' ),
					400,
					'template_language_mismatch'
				);
			}
		}

		// Pre-send validation 1: Existence
		if ( ! $template_row ) {
			Logger::log(
				'error',
				'WhatsApp test message pre-send validation failed: template not found locally.',
				array(
					'identifier' => $template_name_or_id,
					'language'   => $template_lang,
					'waba_id'    => $waba_id,
				)
			);
			return APIResponse::failure(
				__( 'Template is no longer available. Please sync WhatsApp templates again.', 'revenuza-revenue-automation' ),
				400,
				'template_not_found'
			);
		}

		$exact_name = (string) ( $template_row['template_name'] ?? '' );
		$exact_lang = (string) ( $template_row['language'] ?? '' );
		$status     = strtolower( (string) ( $template_row['status'] ?? 'draft' ) );

		// Pre-send validation 2: Language Match (Section 3 & 11)
		if ( '' !== $template_lang && strtolower( $template_lang ) !== strtolower( $exact_lang ) ) {
			Logger::log(
				'error',
				'WhatsApp test message pre-send validation failed: language mismatch.',
				array(
					'template_name'     => $exact_name,
					'requested_lang'    => $template_lang,
					'synced_lang'       => $exact_lang,
					'template_status'   => $status,
					'waba_id'           => $waba_id,
					'phone_number_id'   => $phone_num_id,
				)
			);
			return APIResponse::failure(
				__( 'Selected WhatsApp template is not available for the configured language. Please sync templates again.', 'revenuza-revenue-automation' ),
				400,
				'template_language_mismatch'
			);
		}

		// Pre-send validation 3: Approved status (Section 4)
		if ( 'approved' !== $status ) {
			Logger::log(
				'error',
				'WhatsApp test message pre-send validation failed: template not approved.',
				array(
					'template_name'     => $exact_name,
					'template_language' => $exact_lang,
					'template_status'   => $status,
					'waba_id'           => $waba_id,
					'phone_number_id'   => $phone_num_id,
				)
			);
			return APIResponse::failure(
				sprintf(
					/* translators: %s: status label */
					__( 'Selected template is not approved in Meta (status: %s). Please select an approved template.', 'revenuza-revenue-automation' ),
					strtoupper( $status )
				),
				400,
				'template_not_approved'
			);
		}

		// Pre-send validation 4: WABA Scoping (Section 14)
		if ( ! empty( $template_row['waba_id'] ) && $template_row['waba_id'] !== $waba_id ) {
			Logger::log(
				'error',
				'WhatsApp test message pre-send validation failed: WABA mismatch.',
				array(
					'template_name'     => $exact_name,
					'template_language' => $exact_lang,
					'template_waba'     => $template_row['waba_id'],
					'active_waba'       => $waba_id,
				)
			);
			return APIResponse::failure(
				__( 'Selected template belongs to another WhatsApp Business Account.', 'revenuza-revenue-automation' ),
				400,
				'template_waba_mismatch'
			);
		}

		$components_def = is_array( $template_row['components'] ?? null ) ? $template_row['components'] : array();
		$variables_def  = is_array( $template_row['variables'] ?? null ) ? $template_row['variables'] : array();

		// Build API payload components from template structure & parameters
		$payload_build = $this->build_test_payload_components( $components_def, $variables_def, $parameters, $header_params, $button_params );

		if ( ! $payload_build['valid'] ) {
			return APIResponse::failure( $payload_build['error'], 400, 'missing_template_parameters' );
		}

		$components     = $payload_build['components'];
		$provided_count = count( $parameters );

		Logger::log(
			'info',
			'WhatsApp test message send started.',
			array(
				'provider'          => 'meta_whatsapp',
				'template_name'     => $exact_name,
				'template_language' => $exact_lang,
				'template_id'       => $template_row['id'] ?? 0,
				'template_status'   => $status,
				'component_count'   => count( $components ),
				'parameter_count'   => $payload_build['total_param_count'],
				'phone_number_id'   => $phone_num_id,
				'waba_id'           => $waba_id,
			)
		);

		$response = $client->send_template( $recipient_phone, $exact_name, $exact_lang, $components );

		if ( ! $response->success ) {
			$error_code = (string) ( $response->error_code ?? 'test_message_failed' );

			// Fix 132001 error (Section 11)
			if ( '132001' === $error_code || str_contains( strtolower( (string) $response->get_admin_message() ), 'translation' ) || str_contains( strtolower( (string) $response->get_admin_message() ), '132001' ) ) {
				$message = __( 'Selected WhatsApp template is not available for the configured language. Please sync templates again.', 'revenuza-revenue-automation' );
				$response = APIResponse::failure( $message, $response->http_status, '132001', $response->request_id, $response->data );
			}

			Logger::log(
				'error',
				'WhatsApp test message failed.',
				array(
					'provider'          => 'meta_whatsapp',
					'template_name'     => $exact_name,
					'template_language' => $exact_lang,
					'template_id'       => $template_row['id'] ?? 0,
					'phone_number_id'   => $phone_num_id,
					'http_status'       => $response->http_status,
					'error_code'        => $response->error_code,
					'error_message'     => $response->get_admin_message(),
					'request_id'        => $response->request_id,
				)
			);

			WhatsAppAuth::update_connection_metadata(
				array(
					'last_error'      => $response->get_admin_message(),
					'last_error_code' => (string) ( $response->error_code ?? 'test_message_failed' ),
				)
			);

			return $response;
		}

		Logger::log(
			'info',
			'WhatsApp test message sent successfully.',
			array(
				'provider'      => 'meta_whatsapp',
				'template_name' => $exact_name,
				'message_id'    => $response->data['messages'][0]['id'] ?? '',
			)
		);

		return APIResponse::success(
			array(
				'message'    => WhatsAppAuth::is_test_mode()
					? __( 'Test message simulated successfully. No WhatsApp message was sent.', 'revenuza-revenue-automation' )
					: __( 'Test message sent successfully.', 'revenuza-revenue-automation' ),
				'message_id' => $response->data['messages'][0]['id'] ?? '',
				'mock'       => WhatsAppAuth::is_test_mode(),
			)
		);
	}

	/**
	 * Build template payload components from defined components and user provided parameters.
	 *
	 * @param array<string, mixed>|array<int, mixed> $components_def Component definitions.
	 * @param array<int, string>                    $variables_def  Fallback variable definitions.
	 * @param array<int, string>                    $body_params    Provided body parameter values.
	 * @param array<int, string>                    $header_params  Provided header parameter values.
	 * @param array<string, string>                 $button_params  Provided button parameter values.
	 * @return array<string, mixed>
	 */
	private function build_test_payload_components(
		array $components_def,
		array $variables_def,
		array $body_params,
		array $header_params,
		array $button_params
	): array {
		$payload_components = array();
		$total_param_count  = 0;

		// Normalize indexed vs assoc components array
		$normalized_list = array();
		if ( isset( $components_def[0] ) && is_array( $components_def[0] ) ) {
			$normalized_list = $components_def;
		} else {
			foreach ( $components_def as $c_type => $c_data ) {
				if ( is_array( $c_data ) ) {
					$c_data['type']    = strtoupper( (string) $c_type );
					$normalized_list[] = $c_data;
				}
			}
		}

		$has_body_def   = false;
		$body_expected = 0;

		foreach ( $normalized_list as $comp ) {
			if ( ! is_array( $comp ) ) {
				continue;
			}

			$comp_type = strtoupper( (string) ( $comp['type'] ?? '' ) );

			if ( 'HEADER' === $comp_type ) {
				$format = strtoupper( (string) ( $comp['format'] ?? 'TEXT' ) );
				$text   = (string) ( $comp['text'] ?? '' );
				$h_vars = is_array( $comp['variables'] ?? null ) ? $comp['variables'] : array();

				if ( empty( $h_vars ) && '' !== $text && preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					$h_vars = $matches[1];
				}

				if ( 'TEXT' === $format && ! empty( $h_vars ) ) {
					$val = $header_params[0] ?? $body_params[0] ?? '';
					if ( '' === trim( (string) $val ) ) {
						return array(
							'valid' => false,
							'error' => __( 'Header parameter value is required for this template.', 'revenuza-revenue-automation' ),
						);
					}
					$payload_components[] = array(
						'type'       => 'header',
						'parameters' => array(
							array(
								'type' => 'text',
								'text' => (string) $val,
							),
						),
					);
					++$total_param_count;
				} elseif ( in_array( $format, array( 'IMAGE', 'VIDEO', 'DOCUMENT' ), true ) ) {
					$val = $header_params[0] ?? '';
					if ( '' === trim( (string) $val ) ) {
						return array(
							'valid' => false,
							'error' => sprintf(
								/* translators: %s: format type */
								__( 'Header %s URL is required for this template.', 'revenuza-revenue-automation' ),
								$format
							),
						);
					}
					$payload_components[] = array(
						'type'       => 'header',
						'parameters' => array(
							array(
								'type'              => strtolower( $format ),
								strtolower( $format ) => array(
									'link' => (string) $val,
								),
							),
						),
					);
					++$total_param_count;
				}
			} elseif ( 'BODY' === $comp_type ) {
				$has_body_def = true;
				$text         = (string) ( $comp['text'] ?? '' );
				$b_vars       = is_array( $comp['variables'] ?? null ) ? $comp['variables'] : array();

				if ( empty( $b_vars ) && '' !== $text && preg_match_all( '/{{\s*([a-z0-9_]+)\s*}}/i', $text, $matches ) ) {
					$b_vars = $matches[1];
				}

				$body_expected = count( $b_vars );
			} elseif ( 'BUTTONS' === $comp_type ) {
				$raw_buttons = is_array( $comp['buttons'] ?? null ) ? $comp['buttons'] : array();
				foreach ( $raw_buttons as $b_idx => $btn ) {
					if ( ! is_array( $btn ) ) {
						continue;
					}
					$btn_type  = strtoupper( (string) ( $btn['type'] ?? '' ) );
					$url       = (string) ( $btn['url'] ?? '' );
					$is_dynamic = ! empty( $btn['is_dynamic'] ) || preg_match( '/{{\s*([a-z0-9_]+)\s*}}/i', $url );

					if ( 'URL' === $btn_type && $is_dynamic ) {
						$btn_key = (string) ( $btn['index'] ?? $b_idx );
						$val     = $button_params[ $btn_key ] ?? $button_params[ $b_idx ] ?? '';

						if ( '' === trim( (string) $val ) ) {
							return array(
								'valid' => false,
								'error' => __( 'Button URL parameter value is required for this template.', 'revenuza-revenue-automation' ),
							);
						}

						$payload_components[] = array(
							'type'       => 'button',
							'sub_type'   => 'url',
							'index'      => (string) $btn_key,
							'parameters' => array(
								array(
									'type' => 'text',
									'text' => (string) $val,
								),
							),
						);
						++$total_param_count;
					}
				}
			}
		}

		if ( ! $has_body_def && ! empty( $variables_def ) ) {
			$body_expected = count( $variables_def );
		}

		if ( $body_expected > 0 ) {
			$provided = count( $body_params );
			if ( $provided < $body_expected ) {
				return array(
					'valid' => false,
					'error' => sprintf(
						/* translators: %d: required body parameter count */
						__( 'This template requires %d body parameters. Please provide all required values.', 'revenuza-revenue-automation' ),
						$body_expected
					),
				);
			}

			$b_params = array();
			for ( $i = 0; $i < $body_expected; $i++ ) {
				$param_val = trim( (string) ( $body_params[ $i ] ?? '' ) );
				if ( '' === $param_val ) {
					return array(
						'valid' => false,
						'error' => sprintf(
							/* translators: %d: required body parameter count */
							__( 'This template requires %d body parameters. Please provide all required values.', 'revenuza-revenue-automation' ),
							$body_expected
						),
					);
				}
				$b_params[] = array(
					'type' => 'text',
					'text' => $param_val,
				);
				++$total_param_count;
			}

			$payload_components[] = array(
				'type'       => 'body',
				'parameters' => $b_params,
			);
		}

		return array(
			'valid'             => true,
			'error'             => '',
			'components'        => $payload_components,
			'total_param_count' => $total_param_count,
		);
	}

	/**
	 * Disconnect and remove stored credentials.
	 *
	 * @return APIResponse
	 */
	public function disconnect(): APIResponse {
		WhatsAppAuth::delete_credentials();

		Logger::log( 'info', 'WhatsApp connection disconnected and credentials removed.' );

		return APIResponse::success(
			array(
				'message' => __( 'WhatsApp connection disconnected.', 'revenuza-revenue-automation' ),
			)
		);
	}

	/**
	 * Mark the connection as failed and store the latest error.
	 *
	 * @param APIResponse $response Failed API response.
	 * @return void
	 */
	private function mark_connection_failed( APIResponse $response ): void {
		WhatsAppAuth::update_connection_metadata(
			array(
				'status'          => 'error',
				'last_error'      => $response->get_admin_message(),
				'last_error_code' => (string) ( $response->error_code ?? 'connection_failed' ),
			)
		);

		Logger::log(
			'error',
			'WhatsApp connection verification failed.',
			array(
				'http_status' => $response->http_status,
				'error_code'  => $response->error_code,
				'request_id'  => $response->request_id,
			)
		);
	}

	/**
	 * Build connection metadata from API responses.
	 *
	 * @param APIResponse $phone_response Phone number response.
	 * @param APIResponse $waba_response  WABA response.
	 * @return array<string, string>
	 */
	private function build_metadata_from_responses( APIResponse $phone_response, APIResponse $waba_response ): array {
		$metadata = array(
			'waba_name'           => '',
			'phone_display'       => '',
			'phone_verified_name' => '',
		);

		if ( $waba_response->success && ! empty( $waba_response->data['name'] ) ) {
			$metadata['waba_name'] = (string) $waba_response->data['name'];
		}

		if ( $phone_response->success ) {
			$metadata['phone_display']       = (string) ( $phone_response->data['display_phone_number'] ?? '' );
			$metadata['phone_verified_name'] = (string) ( $phone_response->data['verified_name'] ?? '' );
		}

		return $metadata;
	}

	/**
	 * Normalize a phone number to digits only for Meta API requests.
	 *
	 * @param string $phone Raw phone number.
	 * @return string
	 */
	private function normalize_phone_number( string $phone ): string {
		$phone = preg_replace( '/\D+/', '', $phone );

		return is_string( $phone ) ? $phone : '';
	}
}
