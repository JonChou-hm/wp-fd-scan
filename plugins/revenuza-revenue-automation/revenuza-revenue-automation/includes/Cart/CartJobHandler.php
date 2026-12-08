<?php
/**
 * Action Scheduler job handlers for abandoned cart check and recovery sequence sending.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Cart;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Messages\MessageQueue;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use Revenuza\RevenueAutomation\Templates\VariableResolver;

defined( 'ABSPATH' ) || exit;

/**
 * Class CartJobHandler
 */
class CartJobHandler {

	/**
	 * Action Scheduler hook for checking abandonment.
	 */
	public const ACTION_CHECK_ABANDONMENT = 'revenuza_check_abandoned_cart';

	/**
	 * Action Scheduler hook for sending recovery message step.
	 */
	public const ACTION_SEND_RECOVERY = 'revenuza_send_cart_recovery';

	/**
	 * Cart repository.
	 *
	 * @var CartRepository
	 */
	private CartRepository $carts;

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
	 * @param CartRepository|null     $carts     Cart repository.
	 * @param MessageRepository|null  $messages  Message repository.
	 * @param TemplateRepository|null $templates Template repository.
	 */
	public function __construct(
		?CartRepository $carts = null,
		?MessageRepository $messages = null,
		?TemplateRepository $templates = null
	) {
		$this->carts     = $carts ?? new CartRepository();
		$this->messages  = $messages ?? new MessageRepository();
		$this->templates = $templates ?? new TemplateRepository();
	}

	/**
	 * Register Action Scheduler job hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::ACTION_CHECK_ABANDONMENT, array( $this, 'handle_check_abandonment' ), 10, 1 );
		add_action( self::ACTION_SEND_RECOVERY, array( $this, 'handle_send_recovery' ), 10, 2 );
	}

	/**
	 * Handle abandonment check job.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	public function handle_check_abandonment( int $cart_id ): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Abandonment check skipped: master setting disabled.', array( 'cart_id' => $cart_id ) );
			return;
		}

		$cart = $this->carts->find( $cart_id );

		if ( ! $cart ) {
			Logger::log( 'warning', '[Revenuza Abandoned Cart] Abandonment check skipped: cart not found.', array( 'cart_id' => $cart_id ) );
			return;
		}

		if ( 'active' !== $cart['status'] ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Abandonment check skipped: cart status is not active.', array( 'cart_id' => $cart_id, 'status' => $cart['status'] ) );
			return;
		}

		if ( empty( $cart['cart_data'] ) ) {
			Logger::log( 'warning', '[Revenuza Abandoned Cart] Abandonment check skipped: cart data is empty.', array( 'cart_id' => $cart_id ) );
			return;
		}

		$phone_res = PhoneNumber::validate( (string) ( $cart['phone'] ?? '' ) );

		if ( ! $phone_res['valid'] ) {
			Logger::log(
				'warning',
				'[Revenuza Abandoned Cart] Cart abandonment check skipped: phone_missing or invalid phone number.',
				array(
					'cart_id' => $cart_id,
					'phone'   => $cart['phone'] ?? '',
				)
			);
			return;
		}

		// Generate secure cryptographic token for recovery URL.
		$recovery_token   = bin2hex( random_bytes( 16 ) );
		$now              = current_time( 'mysql' );
		$expiration_hours = Settings::get( 'revenuza_cart_expiration_hours', 72 );
		$expires_at       = gmdate( 'Y-m-d H:i:s', time() + ( absint( $expiration_hours ) * HOUR_IN_SECONDS ) );

		$this->carts->upsert(
			array(
				'id'             => $cart_id,
				'session_id'     => $cart['session_id'],
				'customer_id'    => $cart['customer_id'],
				'email'          => $cart['email'],
				'phone'          => $phone_res['phone'],
				'cart_hash'      => $cart['cart_hash'],
				'cart_data'      => $cart['cart_data'],
				'cart_total'     => $cart['cart_total'],
				'currency'       => $cart['currency'],
				'status'         => 'abandoned',
				'recovery_token' => $recovery_token,
				'abandoned_at'   => $now,
				'expires_at'     => $expires_at,
			)
		);

		Logger::log(
			'info',
			'[Revenuza Abandoned Cart] Cart marked as abandoned.',
			array(
				'cart_id'        => $cart_id,
				'recovery_token' => $recovery_token,
				'phone'          => $phone_res['phone'],
				'email_exists'   => ! empty( $cart['email'] ),
			)
		);

		// Schedule first enabled recovery step.
		$first_step = $this->find_next_enabled_recovery_step( 0 );

		if ( null !== $first_step ) {
			$delay_minutes = Settings::get( 'revenuza_cart_recovery_step_' . $first_step . '_delay', 30 );
			$action_id     = $this->schedule_recovery_step( $cart_id, $first_step, absint( $delay_minutes ) );
			Logger::log(
				'info',
				'[Revenuza Abandoned Cart] Eligible cart abandoned. Scheduled revenuza_send_cart_recovery.',
				array(
					'cart_id'   => $cart_id,
					'step'      => $first_step,
					'action_id' => $action_id,
					'delay_min' => $delay_minutes,
				)
			);
		} else {
			Logger::log( 'info', '[Revenuza Abandoned Cart] No enabled recovery steps configured.', array( 'cart_id' => $cart_id ) );
		}
	}

	/**
	 * Handle sending a recovery sequence step.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $step    Step index (1, 2, 3...).
	 * @return void
	 */
	public function handle_send_recovery( int $cart_id, int $step = 1 ): void {
		if ( ! Settings::is_enabled( 'revenuza_abandoned_cart_enabled' ) ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Recovery step send skipped: master setting disabled.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		$step_enabled = Settings::is_enabled( 'revenuza_cart_recovery_step_' . $step . '_enabled' );

		if ( ! $step_enabled ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Recovery step send skipped: step disabled.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		$cart = $this->carts->find( $cart_id );

		// Fresh eligibility check.
		if ( ! $cart || empty( $cart['cart_data'] ) ) {
			Logger::log( 'warning', '[Revenuza Abandoned Cart] Recovery step send skipped: cart or cart_data empty.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		if ( in_array( $cart['status'], array( 'recovered', 'expired', 'cancelled' ), true ) ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Recovery step send skipped: cart status inappropriate.', array( 'cart_id' => $cart_id, 'status' => $cart['status'], 'step' => $step ) );
			return;
		}

		if ( ! empty( $cart['expires_at'] ) && strtotime( (string) $cart['expires_at'] ) < time() ) {
			$this->carts->update_status( $cart_id, 'expired' );
			Logger::log( 'info', '[Revenuza Abandoned Cart] Recovery step send skipped: cart expired.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		$phone_res = PhoneNumber::validate( (string) ( $cart['phone'] ?? '' ) );

		if ( ! $phone_res['valid'] ) {
			Logger::log( 'warning', '[Revenuza Abandoned Cart] Recovery step send skipped: phone_missing or invalid.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_cart_consent( $cart ) ) {
			Logger::log(
				'info',
				'[Revenuza Abandoned Cart] Recovery step send skipped: customer consent is absent or revoked.',
				array(
					'cart_id' => $cart_id,
					'step'    => $step,
				)
			);
			return;
		}

		$template_id = absint( Settings::get( 'revenuza_cart_recovery_step_' . $step . '_template_id', 0 ) );
		$template    = $template_id > 0 ? $this->templates->find( $template_id ) : null;

		if ( ! $template ) {
			Logger::log(
				'warning',
				'[Revenuza Abandoned Cart] Cart recovery step skipped: template not mapped.',
				array(
					'cart_id'     => $cart_id,
					'step'        => $step,
					'template_id' => $template_id,
				)
			);
			return;
		}

		$message_type = 'cart_recovery_' . $step;

		do_action_ref_array( 'revenuza_cart_recovery_step_before_send', array( $cart_id, $step, &$cart ) );

		// Prevent duplicate sends for the same step.
		if ( $this->messages->duplicate_exists( 0, $message_type, (string) $template['template_name'], (int) ( $cart['customer_id'] ?? 0 ), 0, $cart_id ) ) {
			Logger::log( 'info', '[Revenuza Abandoned Cart] Recovery step skipped: duplicate message exists.', array( 'cart_id' => $cart_id, 'step' => $step ) );
			return;
		}

		$message_id = $this->messages->create(
			array(
				'order_id'          => null,
				'customer_id'       => $cart['customer_id'],
				'cart_id'           => $cart_id,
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
			'[Revenuza Abandoned Cart] Cart recovery message queued.',
			array(
				'cart_id'    => $cart_id,
				'step'       => $step,
				'message_id' => $message_id,
			)
		);

		// Find and schedule next enabled recovery step.
		$next_step = $this->find_next_enabled_recovery_step( $step );

		if ( null !== $next_step ) {
			$next_delay = Settings::get( 'revenuza_cart_recovery_step_' . $next_step . '_delay', 1440 );
			$next_act   = $this->schedule_recovery_step( $cart_id, $next_step, absint( $next_delay ) );
			Logger::log(
				'info',
				'[Revenuza Abandoned Cart] Next recovery step scheduled.',
				array(
					'cart_id'   => $cart_id,
					'next_step' => $next_step,
					'action_id' => $next_act,
				)
			);
		}
	}

	/**
	 * Find the next enabled recovery step after the current step.
	 *
	 * @param int $current_step Current step number (e.g. 0 for initial check, 1 after step 1).
	 * @return int|null Next enabled step number, or null if no further step is enabled.
	 */
	public function find_next_enabled_recovery_step( int $current_step ): ?int {
		$max_steps = (int) apply_filters(
			'revenuza_cart_recovery_max_steps',
			10
		);

		for ( $next = $current_step + 1; $next <= $max_steps; $next++ ) {
			if ( Settings::is_enabled( 'revenuza_cart_recovery_step_' . $next . '_enabled' ) ) {
				return $next;
			}
		}

		return null;
	}

	/**
	 * Cancel all pending recovery step actions for a specific cart.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	public function cancel_pending_recovery_steps( int $cart_id ): void {
		if ( $cart_id <= 0 ) {
			return;
		}

		for ( $step = 1; $step <= 10; $step++ ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions(
					self::ACTION_SEND_RECOVERY,
					array( $cart_id, $step ), 'revenuza' );
			}
		}
	}

	/**
	 * Schedule recovery step execution.
	 *
	 * @param int $cart_id       Cart ID.
	 * @param int $step          Step index.
	 * @param int $delay_minutes Delay in minutes.
	 * @return int Action Scheduler Action ID or 0.
	 */
	private function schedule_recovery_step( int $cart_id, int $step, int $delay_minutes ): int {
		$delay_seconds = max( 60, $delay_minutes * MINUTE_IN_SECONDS );
		$args          = array( $cart_id, $step );

		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::ACTION_SEND_RECOVERY, $args, 'revenuza' ) ) {
			return 0;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			return (int) as_schedule_single_action( time() + $delay_seconds, self::ACTION_SEND_RECOVERY, $args, 'revenuza' );
		}

		return 0;
	}
}
