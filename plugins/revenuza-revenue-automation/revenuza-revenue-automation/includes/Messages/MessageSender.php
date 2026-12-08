<?php
/**
 * Queued WhatsApp message sender.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Messages;

use Revenuza\RevenueAutomation\API\WhatsAppClientFactory;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use Revenuza\RevenueAutomation\Templates\VariableResolver;
use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class MessageSender
 */
final class MessageSender {

	/**
	 * Message repository.
	 *
	 * @var MessageRepository
	 */
	private MessageRepository $messages;

	/**
	 * Template repository.
	 *
	 * @var TemplateRepository
	 */
	private TemplateRepository $templates;

	/**
	 * Constructor.
	 *
	 * @param MessageRepository|null  $messages  Message repository.
	 * @param TemplateRepository|null $templates Template repository.
	 */
	public function __construct( ?MessageRepository $messages = null, ?TemplateRepository $templates = null ) {
		$this->messages  = $messages ?? new MessageRepository();
		$this->templates = $templates ?? new TemplateRepository();
	}

	/**
	 * Send a queued message by ID.
	 *
	 * @param int $message_id Message ID.
	 * @return void
	 */
	public function send( int $message_id ): void {
		$message = $this->messages->find( $message_id );

		if ( ! $message ) {
			return;
		}

		if ( 'queued' !== ( $message['status'] ?? '' ) ) {
			return;
		}

		// Final outbound consent enforcement.
		// Recheck consent on every scheduled job, worker run, retry, and administrative send.
		$consent_check = \Revenuza\RevenueAutomation\Privacy\ConsentService::check_consent_for_message( $message );
		if ( ! $consent_check['consented'] ) {
			$this->mark_failed(
				$message_id,
				'consent_missing',
				$consent_check['reason']
			);
			Logger::log(
				'info',
				'Outbound WhatsApp message blocked due to absent or revoked customer consent.',
				array(
					'message_id'   => $message_id,
					'order_id'     => $message['order_id'] ?? null,
					'cart_id'      => $message['cart_id'] ?? null,
					'customer_id'  => $message['customer_id'] ?? null,
					'message_type' => $message['message_type'] ?? '',
					'reason'       => $consent_check['reason'],
				)
			);
			return;
		}

		$this->messages->update(
			$message_id,
			array(
				'status' => 'sending',
			)
		);

		$client = WhatsAppClientFactory::create();

		if ( null === $client ) {
			$this->mark_failed( $message_id, 'client_unavailable', __( 'WhatsApp client is not configured.', 'revenuza-revenue-automation' ) );
			return;
		}

		$template = $this->templates->find_by_name_language(
			(string) ( $message['template_name'] ?? '' ),
			(string) ( $message['template_language'] ?? '' )
		);

		$components    = array();
		$order         = ! empty( $message['order_id'] ) ? wc_get_order( (int) $message['order_id'] ) : false;
		$cart          = ! empty( $message['cart_id'] ) ? ( new \Revenuza\RevenueAutomation\Cart\CartRepository() )->find( (int) $message['cart_id'] ) : null;
		$template_name = (string) ( $message['template_name'] ?? '' );

		if ( $template ) {
			$tmpl_components = ! empty( $template['components'] ) && is_array( $template['components'] ) ? $template['components'] : array();
			$events_setting  = (array) get_option( 'revenuza_order_notification_events', array() );
			$msg_type        = (string) ( $message['message_type'] ?? '' );
			$custom_mapping  = array();
			if ( ! empty( $events_setting[ $msg_type ]['variable_mapping'] ) && is_array( $events_setting[ $msg_type ]['variable_mapping'] ) ) {
				$custom_mapping = $events_setting[ $msg_type ]['variable_mapping'];
			}

			if ( ! empty( $tmpl_components ) ) {
				$tmpl_components = TemplateRepository::normalize_components( $tmpl_components );

				// Process components in standard order: HEADER, BODY, BUTTONS.
				$order_types = array( 'HEADER', 'BODY', 'BUTTONS' );
				foreach ( $order_types as $comp_type ) {
					if ( empty( $tmpl_components[ $comp_type ] ) || ! is_array( $tmpl_components[ $comp_type ] ) ) {
						continue;
					}

					$comp_def = $tmpl_components[ $comp_type ];

					// 1. Check for unsupported header component formats (e.g. IMAGE, VIDEO, DOCUMENT, LOCATION, CAROUSEL)
					if ( 'HEADER' === $comp_type ) {
						$format = strtoupper( (string) ( $comp_def['format'] ?? 'TEXT' ) );
						if ( in_array( $format, array( 'IMAGE', 'VIDEO', 'DOCUMENT', 'LOCATION', 'CAROUSEL' ), true ) ) {
							$err_msg = __( 'This template requires an image header, which is not configured for this event.', 'revenuza-revenue-automation' );
							$this->mark_failed( $message_id, 'unsupported_template_component', $err_msg );
							Logger::log(
								'error',
								'Queued WhatsApp message failed due to unsupported template component.',
								array(
									'message_id' => $message_id,
									'format'     => $format,
								)
							);
							return;
						}
					}

					// 2. Process BUTTONS component if dynamic URL button exists
					if ( 'BUTTONS' === $comp_type ) {
						$buttons_def = is_array( $comp_def['buttons'] ?? null ) ? $comp_def['buttons'] : array();
						foreach ( $buttons_def as $btn ) {
							if ( ! empty( $btn['is_dynamic'] ) && 'URL' === strtoupper( (string) ( $btn['type'] ?? '' ) ) ) {
								$btn_idx = (string) ( $btn['index'] ?? '0' );
								$url_val = '';
								if ( $order instanceof WC_Order ) {
									$url_val = VariableResolver::resolve_variable( 'order_url', $order );
								} elseif ( is_array( $cart ) ) {
									$url_val = VariableResolver::resolve_for_cart( $cart, array( 'cart_url' ) )['cart_url'] ?? '';
								}

								if ( '' !== $url_val ) {
									$components[] = array(
										'type'       => 'button',
										'sub_type'   => 'url',
										'index'      => $btn_idx,
										'parameters' => array(
											array(
												'type' => 'text',
												'text' => $url_val,
											),
										),
									);
								}
							}
						}
						continue;
					}

					$var_list = is_array( $comp_def['variables'] ?? null ) ? $comp_def['variables'] : array();

					if ( empty( $var_list ) ) {
						continue;
					}

					if ( $order instanceof WC_Order ) {
						$resolved = VariableResolver::resolve_selected( $order, $var_list, $custom_mapping );
					} elseif ( is_array( $cart ) ) {
						$resolved = VariableResolver::resolve_for_cart( $cart, $var_list );
					} else {
						$resolved = array();
					}

					$validation = VariableResolver::build_component_parameters_with_validation(
						$comp_type,
						$var_list,
						$resolved,
						$template_name
					);

					if ( ! $validation['valid'] ) {
						$this->mark_failed(
							$message_id,
							'unresolved_parameter',
							$validation['error']
						);

						Logger::log(
							'error',
							'Queued WhatsApp message failed parameter validation.',
							array(
								'message_id' => $message_id,
								'error'      => $validation['error'],
							)
						);

						return;
					}

					$components[] = array(
						'type'       => strtolower( $comp_type ),
						'parameters' => $validation['parameters'],
					);
				}
			}

			// Fallback: If no components were constructed yet template has variables, resolve body parameters.
			// This guarantees an empty component array is NEVER sent when required template parameters exist.
			if ( empty( $components ) && ! empty( $template['variables'] ) && is_array( $template['variables'] ) ) {
				// Fallback for flat variables (legacy / mock).
				if ( $order instanceof WC_Order ) {
					$resolved = VariableResolver::resolve_selected( $order, (array) $template['variables'], $custom_mapping );
				} elseif ( is_array( $cart ) ) {
					$resolved = VariableResolver::resolve_for_cart( $cart, (array) $template['variables'] );
				} else {
					$resolved = array();
				}

				$validation = VariableResolver::build_component_parameters_with_validation(
					'BODY',
					(array) $template['variables'],
					$resolved,
					$template_name
				);

				if ( ! $validation['valid'] ) {
					$this->mark_failed(
						$message_id,
						'unresolved_parameter',
						$validation['error']
					);

					Logger::log(
						'error',
						'Queued WhatsApp message failed parameter validation.',
						array(
							'message_id' => $message_id,
							'error'      => $validation['error'],
						)
					);

					return;
				}

				if ( ! empty( $validation['parameters'] ) ) {
					$components[] = array(
						'type'       => 'body',
						'parameters' => $validation['parameters'],
					);
				}
			}
		}

		Logger::log(
			'debug',
			'Sending WhatsApp template request.',
			array(
				'message_id' => $message_id,
				'phone'      => (string) ( $message['phone'] ?? '' ),
				'template'   => $template_name,
				'components' => $components,
			)
		);

		$response = $client->send_template(
			(string) ( $message['phone'] ?? '' ),
			$template_name,
			(string) ( $message['template_language'] ?? '' ),
			$components
		);

		if ( ! $response->success ) {
			$this->mark_failed(
				$message_id,
				(string) ( $response->error_code ?? 'send_failed' ),
				$response->get_admin_message()
			);

			Logger::log(
				'error',
				'Queued WhatsApp message failed.',
				array(
					'message_id'  => $message_id,
					'http_status' => $response->http_status,
					'error_code'  => $response->error_code,
				)
			);

			return;
		}

		$this->messages->update(
			$message_id,
			array(
				'status'          => 'sent',
				'meta_message_id' => sanitize_text_field( (string) ( $response->data['messages'][0]['id'] ?? '' ) ),
				'sent_at'         => current_time( 'mysql' ),
				'error_code'      => null,
				'error_message'   => null,
			)
		);

		Logger::log(
			'info',
			'Queued WhatsApp message sent.',
			array(
				'message_id' => $message_id,
			)
		);
	}

	/**
	 * Mark a message as failed.
	 *
	 * @param int    $message_id Message ID.
	 * @param string $error_code Error code.
	 * @param string $error_message Error message.
	 * @return void
	 */
	private function mark_failed( int $message_id, string $error_code, string $error_message ): void {
		$this->messages->update(
			$message_id,
			array(
				'status'        => 'failed',
				'error_code'    => sanitize_text_field( $error_code ),
				'error_message' => sanitize_textarea_field( $error_message ),
			)
		);
	}
}
