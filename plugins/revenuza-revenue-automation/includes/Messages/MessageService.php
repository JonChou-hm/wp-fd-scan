<?php
/**
 * Central WhatsApp message orchestration service.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Messages;

use Revenuza\RevenueAutomation\Orders\OrderEventRegistry;
use Revenuza\RevenueAutomation\Orders\OrderNotificationSettings;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class MessageService
 */
final class MessageService {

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
	 * Queue an order notification if configured.
	 *
	 * @param WC_Order $order     WooCommerce order.
	 * @param string   $event_key Event key.
	 * @return array<string, mixed>
	 */
	public function queue_order_notification( WC_Order $order, string $event_key ): array {
		$event = OrderEventRegistry::get_event( $event_key );

		if ( ! $event ) {
			return $this->result( false, 'invalid_event', __( 'Invalid order event.', 'revenuza-revenue-automation' ) );
		}

		if ( ! OrderNotificationSettings::is_event_enabled( $event_key ) ) {
			return $this->result( false, 'event_disabled', __( 'Order notification is disabled for this event.', 'revenuza-revenue-automation' ) );
		}

		$template_id = OrderNotificationSettings::get_template_id_for_event( $event_key );

		if ( $template_id <= 0 ) {
			return $this->result( false, 'template_not_mapped', __( 'No template is mapped to this order event.', 'revenuza-revenue-automation' ) );
		}

		$template = $this->templates->find( $template_id );

		if ( ! $template ) {
			return $this->result( false, 'template_missing', __( 'Mapped template could not be found.', 'revenuza-revenue-automation' ) );
		}

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order->get_id() ) ) {
			Logger::log(
				'info',
				'Order notification skipped: customer consent is absent or revoked.',
				array(
					'order_id' => $order->get_id(),
					'event'    => $event_key,
				)
			);
			return $this->result( false, 'consent_missing', __( 'Order notification skipped: customer consent is absent or revoked.', 'revenuza-revenue-automation' ) );
		}

		$phone_result = PhoneNumber::from_order( $order );

		if ( ! $phone_result['valid'] ) {
			$message_id = $this->messages->create(
				array(
					'order_id'          => $order->get_id(),
					'customer_id'       => $order->get_customer_id(),
					'phone'             => $phone_result['phone'],
					'template_name'     => (string) $template['template_name'],
					'template_language' => (string) $template['language'],
					'message_type'      => (string) $event['message_type'],
					'status'            => 'failed',
					'error_code'        => 'invalid_phone',
					'error_message'     => $phone_result['error'],
				)
			);

			Logger::log(
				'warning',
				'Order notification failed due to invalid phone.',
				array(
					'order_id'   => $order->get_id(),
					'event'      => $event_key,
					'message_id' => $message_id,
				)
			);

			return $this->result( false, 'invalid_phone', $phone_result['error'], $message_id );
		}

		if ( $this->messages->duplicate_exists(
			$order->get_id(),
			(string) $event['message_type'],
			(string) $template['template_name'],
			(int) $order->get_customer_id()
		) ) {
			return $this->result( false, 'duplicate', __( 'Duplicate order notification prevented.', 'revenuza-revenue-automation' ) );
		}

		$message_id = $this->messages->create(
			array(
				'order_id'          => $order->get_id(),
				'customer_id'       => $order->get_customer_id(),
				'phone'             => $phone_result['phone'],
				'template_name'     => (string) $template['template_name'],
				'template_language' => (string) $template['language'],
				'message_type'      => (string) $event['message_type'],
				'status'            => 'queued',
			)
		);

		MessageQueue::enqueue( $message_id );

		Logger::log(
			'info',
			'Order notification queued.',
			array(
				'order_id'   => $order->get_id(),
				'event'      => $event_key,
				'message_id' => $message_id,
			)
		);

		return $this->result( true, 'queued', __( 'Order notification queued.', 'revenuza-revenue-automation' ), $message_id );
	}

	/**
	 * Build a standard service result array.
	 *
	 * @param bool   $success    Whether the operation succeeded.
	 * @param string $code       Result code.
	 * @param string $message    Result message.
	 * @param int    $message_id Optional message ID.
	 * @return array<string, mixed>
	 */
	private function result( bool $success, string $code, string $message, int $message_id = 0 ): array {
		return array(
			'success'    => $success,
			'code'       => $code,
			'message'    => $message,
			'message_id' => $message_id,
		);
	}
}
