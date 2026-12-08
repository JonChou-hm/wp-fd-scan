<?php
/**
 * Action executor for automation workflows.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use Revenuza\RevenueAutomation\Messages\MessageQueue;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use Revenuza\RevenueAutomation\Templates\VariableResolver;
use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class ActionManager
 */
class ActionManager {

	/**
	 * Template repository.
	 *
	 * @var TemplateRepository
	 */
	private TemplateRepository $templates;

	/**
	 * Message repository.
	 *
	 * @var \Revenuza\RevenueAutomation\Messages\MessageRepository
	 */
	private \Revenuza\RevenueAutomation\Messages\MessageRepository $message_repository;

	/**
	 * Automation repository.
	 *
	 * @var AutomationRepository
	 */
	private AutomationRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param TemplateRepository|null              $templates          Template repository.
	 * @param \Revenuza\RevenueAutomation\Messages\MessageRepository|null $message_repository Message repository.
	 * @param AutomationRepository|null            $repository         Automation repository.
	 */
	public function __construct(
		?TemplateRepository $templates = null,
		?\Revenuza\RevenueAutomation\Messages\MessageRepository $message_repository = null,
		?AutomationRepository $repository = null
	) {
		$this->templates          = $templates ?? new TemplateRepository();
		$this->message_repository = $message_repository ?? new \Revenuza\RevenueAutomation\Messages\MessageRepository();
		$this->repository         = $repository ?? new AutomationRepository();
	}

	/**
	 * Execute all actions defined for an automation rule.
	 *
	 * @param array<string, mixed>               $automation Automation rule data.
	 * @param WC_Order|array<string, mixed>|null $context    Context object (Order or Cart array).
	 * @return bool
	 */
	public function execute_actions( array $automation, $context ): bool {
		$actions       = is_array( $automation['actions'] ?? null ) ? $automation['actions'] : array();
		$automation_id = absint( $automation['id'] ?? 0 );

		if ( empty( $actions ) ) {
			return false;
		}

		$success = true;

		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}

			$action_type = sanitize_key( (string) ( $action['type'] ?? 'send_whatsapp_message' ) );

			if ( 'send_whatsapp_message' === $action_type ) {
				$res = $this->execute_send_whatsapp_message( $automation_id, $action, $context );
				if ( ! $res ) {
					$success = false;
				}
			}
		}

		return $success;
	}

	/**
	 * Execute a send_whatsapp_message action.
	 *
	 * @param int                                $automation_id Automation ID.
	 * @param array<string, mixed>               $action        Action definition.
	 * @param WC_Order|array<string, mixed>|null $context       Context object.
	 * @return bool
	 */
	public function execute_send_whatsapp_message( int $automation_id, array $action, $context ): bool {
		$template_name     = (string) ( $action['template_name'] ?? '' );
		$template_language = (string) ( $action['template_language'] ?? 'en_US' );
		$custom_mapping    = is_array( $action['variable_mapping'] ?? null ) ? $action['variable_mapping'] : array();

		$order_id    = $context instanceof WC_Order ? $context->get_id() : null;
		$cart_id     = is_array( $context ) ? (int) ( $context['id'] ?? 0 ) : null;
		$customer_id = $context instanceof WC_Order ? $context->get_customer_id() : ( is_array( $context ) ? (int) ( $context['customer_id'] ?? 0 ) : null );

		// Extract recipient phone.
		$phone = '';
		if ( $context instanceof WC_Order ) {
			$phone = $context->get_billing_phone();
		} elseif ( is_array( $context ) ) {
			$phone = (string) ( $context['phone'] ?? '' );
		}

		if ( '' === $phone ) {
			$this->repository->log_execution(
				array(
					'automation_id' => $automation_id,
					'order_id'      => $order_id,
					'cart_id'       => $cart_id,
					'customer_id'   => $customer_id,
					'action_type'   => 'send_whatsapp_message',
					'status'        => 'failed',
					'error_message' => 'No phone number available in context.',
				)
			);
			return false;
		}

		// Find template.
		$template = $this->templates->find_by_name_language( $template_name, $template_language );

		if ( ! $template ) {
			$err_msg = sprintf( 'Template %s (%s) not found in repository.', $template_name, $template_language );
			$this->repository->log_execution(
				array(
					'automation_id' => $automation_id,
					'order_id'      => $order_id,
					'cart_id'       => $cart_id,
					'customer_id'   => $customer_id,
					'action_type'   => 'send_whatsapp_message',
					'status'        => 'failed',
					'error_message' => $err_msg,
				)
			);
			return false;
		}

		// Component structure inspection for unsupported formats (IMAGE, VIDEO, DOCUMENT, LOCATION, CAROUSEL).
		$components = is_array( $template['components'] ?? null ) ? $template['components'] : array();
		if ( ! empty( $components['HEADER']['format'] ) ) {
			$format = strtoupper( (string) $components['HEADER']['format'] );
			if ( in_array( $format, array( 'IMAGE', 'VIDEO', 'DOCUMENT', 'LOCATION', 'CAROUSEL' ), true ) ) {
				$err_msg = __( 'This template requires an image header, which is not configured for this event.', 'revenuza-revenue-automation' );
				$this->repository->log_execution(
					array(
						'automation_id' => $automation_id,
						'order_id'      => $order_id,
						'cart_id'       => $cart_id,
						'customer_id'   => $customer_id,
						'action_type'   => 'send_whatsapp_message',
						'status'        => 'failed',
						'error_message' => $err_msg,
					)
				);
				Logger::log(
					'error',
					'Automation action aborted due to unsupported template component.',
					array(
						'automation_id' => $automation_id,
						'template'      => $template_name,
						'format'        => $format,
					)
				);
				return false;
			}
		}

		$has_consent = false;
		if ( $order_id && $order_id > 0 ) {
			$has_consent = \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order_id );
		} elseif ( $cart_id && $cart_id > 0 ) {
			$has_consent = \Revenuza\RevenueAutomation\Privacy\ConsentService::has_cart_consent( $cart_id );
		} elseif ( $customer_id && $customer_id > 0 ) {
			$has_consent = \Revenuza\RevenueAutomation\Privacy\ConsentService::has_customer_consent( $customer_id );
		}

		if ( ! $has_consent ) {
				$err_msg = __( 'Automation message blocked: customer consent is absent or revoked.', 'revenuza-revenue-automation' );
				$this->repository->log_execution(
					array(
						'automation_id' => $automation_id,
						'order_id'      => $order_id,
						'cart_id'       => $cart_id,
						'customer_id'   => $customer_id,
						'action_type'   => 'send_whatsapp_message',
						'status'        => 'failed',
						'error_message' => $err_msg,
					)
				);
				Logger::log(
					'info',
					'Automation message send blocked: customer consent is absent or revoked.',
					array(
						'automation_id' => $automation_id,
						'order_id'      => $order_id,
						'cart_id'       => $cart_id,
						'customer_id'   => $customer_id,
					)
				);
				return false;
			}

		// Enqueue message.
		$message_type = 'automation_' . $automation_id;
		$message_id   = $this->message_repository->create(
			array(
				'order_id'          => $order_id,
				'customer_id'       => $customer_id,
				'automation_id'     => $automation_id,
				'cart_id'           => $cart_id,
				'phone'             => $phone,
				'template_name'     => $template_name,
				'template_language' => $template_language,
				'message_type'      => $message_type,
			)
		);

		if ( $message_id > 0 ) {
			MessageQueue::enqueue( $message_id );
			$this->repository->log_execution(
				array(
					'automation_id' => $automation_id,
					'order_id'      => $order_id,
					'cart_id'       => $cart_id,
					'customer_id'   => $customer_id,
					'action_type'   => 'send_whatsapp_message',
					'status'        => 'executed',
					'message_id'    => $message_id,
				)
			);
			return true;
		}

		$this->repository->log_execution(
			array(
				'automation_id' => $automation_id,
				'order_id'      => $order_id,
				'cart_id'       => $cart_id,
				'customer_id'   => $customer_id,
				'action_type'   => 'send_whatsapp_message',
				'status'        => 'failed',
				'error_message' => 'Failed to enqueue message to MessageQueue.',
			)
		);

		return false;
	}
}
