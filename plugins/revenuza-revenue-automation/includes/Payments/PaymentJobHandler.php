<?php
/**
 * Action Scheduler job handler for payment recovery sending.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Payments;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Messages\MessageQueue;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class PaymentJobHandler
 */
class PaymentJobHandler {

	/**
	 * Action Scheduler hook name.
	 */
	public const ACTION_SEND_PAYMENT_RECOVERY = 'revenuza_send_payment_recovery';

	/**
	 * Payment recovery service.
	 *
	 * @var PaymentRecoveryService
	 */
	private PaymentRecoveryService $service;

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
	 * @param PaymentRecoveryService|null $service   Service instance.
	 * @param MessageRepository|null      $messages  Message repository.
	 * @param TemplateRepository|null     $templates Template repository.
	 */
	public function __construct(
		?PaymentRecoveryService $service = null,
		?MessageRepository $messages = null,
		?TemplateRepository $templates = null
	) {
		$this->service   = $service ?? new PaymentRecoveryService();
		$this->messages  = $messages ?? new MessageRepository();
		$this->templates = $templates ?? new TemplateRepository();
	}

	/**
	 * Register Action Scheduler hook.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::ACTION_SEND_PAYMENT_RECOVERY, array( $this, 'handle_send_payment_recovery' ), 10, 2 );
	}

	/**
	 * Handle payment recovery step dispatch.
	 *
	 * @param int $order_id Order ID.
	 * @param int $step     Step index (1, 2, 3).
	 * @return void
	 */
	public function handle_send_payment_recovery( int $order_id, int $step = 1 ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		// Re-verify fresh eligibility dynamically.
		if ( ! $this->service->is_order_eligible( $order, $step ) ) {
			Logger::log(
				'info',
				'Payment recovery step skipped due to eligibility check.',
				array(
					'order_id' => $order_id,
					'step'     => $step,
				)
			);
			return;
		}

		$template_id = absint( Settings::get( 'revenuza_payment_recovery_step_' . $step . '_template_id', 0 ) );
		$template    = $template_id > 0 ? $this->templates->find( $template_id ) : null;

		if ( ! $template ) {
			Logger::log(
				'warning',
				'Payment recovery step skipped: template not mapped.',
				array(
					'order_id' => $order_id,
					'step'     => $step,
				)
			);
			return;
		}

		$phone_res    = PhoneNumber::from_order( $order );
		$message_type = 'payment_recovery_' . $step;

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order_id ) ) {
			Logger::log(
				'info',
				'Payment recovery step skipped: customer consent is absent or revoked.',
				array(
					'order_id' => $order_id,
					'step'     => $step,
				)
			);
			return;
		}

		if ( $this->messages->duplicate_exists( $order_id, $message_type, (string) $template['template_name'], (int) $order->get_customer_id() ) ) {
			return;
		}

		$message_id = $this->messages->create(
			array(
				'order_id'          => $order_id,
				'customer_id'       => $order->get_customer_id(),
				'phone'             => $phone_res['phone'],
				'template_name'     => (string) $template['template_name'],
				'template_language' => (string) $template['language'],
				'message_type'      => $message_type,
				'status'            => 'queued',
			)
		);

		MessageQueue::enqueue( $message_id );

		Logger::log(
			'info',
			'Payment recovery message queued.',
			array(
				'order_id'   => $order_id,
				'step'       => $step,
				'message_id' => $message_id,
			)
		);

		// Find and schedule next enabled payment recovery step.
		$next_step = $this->service->find_next_enabled_payment_step( $step );

		if ( null !== $next_step ) {
			$this->service->schedule_payment_recovery( $order_id, $next_step );
		}
	}
}
