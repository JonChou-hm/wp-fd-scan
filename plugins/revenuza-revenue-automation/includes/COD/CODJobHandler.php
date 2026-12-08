<?php
/**
 * Action Scheduler job handlers for COD verification sending, reminder, and expiration.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\COD;

use Revenuza\RevenueAutomation\Admin\Settings;
use Revenuza\RevenueAutomation\Messages\MessageQueue;
use Revenuza\RevenueAutomation\Messages\MessageRepository;
use Revenuza\RevenueAutomation\Support\Logger;
use Revenuza\RevenueAutomation\Support\PhoneNumber;
use Revenuza\RevenueAutomation\Templates\TemplateRepository;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class CODJobHandler
 */
class CODJobHandler {

	/**
	 * Action Scheduler hook names.
	 */
	public const ACTION_SEND_VERIFICATION = 'revenuza_send_cod_verification';
	public const ACTION_SEND_REMINDER     = 'revenuza_send_cod_reminder';
	public const ACTION_CHECK_EXPIRATION  = 'revenuza_check_cod_expiration';

	/**
	 * COD repository.
	 *
	 * @var CODRepository
	 */
	private CODRepository $repository;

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
	 * @param CODRepository|null      $repository Repository.
	 * @param MessageRepository|null  $messages   Message repository.
	 * @param TemplateRepository|null $templates  Template repository.
	 */
	public function __construct(
		?CODRepository $repository = null,
		?MessageRepository $messages = null,
		?TemplateRepository $templates = null
	) {
		$this->repository = $repository ?? new CODRepository();
		$this->messages   = $messages ?? new MessageRepository();
		$this->templates  = $templates ?? new TemplateRepository();
	}

	/**
	 * Register Action Scheduler hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::ACTION_SEND_VERIFICATION, array( $this, 'handle_send_verification' ), 10, 1 );
		add_action( self::ACTION_SEND_REMINDER, array( $this, 'handle_send_reminder' ), 10, 1 );
		add_action( self::ACTION_CHECK_EXPIRATION, array( $this, 'handle_check_expiration' ), 10, 1 );
	}

	/**
	 * Handle initial COD verification message dispatch.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_send_verification( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( ! Settings::is_enabled( 'revenuza_cod_verification_enabled' ) ) {
			return;
		}

		$cod_record = $this->repository->find_by_order_id( $order_id );

		if ( ! $cod_record || in_array( $cod_record['status'], array( 'confirmed', 'declined', 'cancelled', 'expired' ), true ) ) {
			return;
		}

		$template_id = absint( Settings::get( 'revenuza_cod_verification_template_id', 0 ) );
		$template    = $template_id > 0 ? $this->templates->find( $template_id ) : null;

		if ( ! $template ) {
			Logger::log(
				'warning',
				'COD verification skipped: template not mapped.',
				array( 'order_id' => $order_id )
			);
			return;
		}

		$phone_res = PhoneNumber::from_order( $order );

		if ( ! $phone_res['valid'] ) {
			return;
		}

		if ( ! \Revenuza\RevenueAutomation\Privacy\ConsentService::has_order_consent( $order_id ) ) {
			Logger::log(
				'info',
				'COD verification message send skipped: customer consent is absent or revoked.',
				array( 'order_id' => $order_id )
			);
			return;
		}

		// Generate secure cryptographic token.
		$token            = bin2hex( random_bytes( 16 ) );
		$expiration_hours = absint( Settings::get( 'revenuza_cod_expiration_hours', 24 ) );
		$now              = current_time( 'mysql' );
		$expires_at       = gmdate( 'Y-m-d H:i:s', time() + ( $expiration_hours * HOUR_IN_SECONDS ) );

		$this->repository->upsert(
			array(
				'id'          => $cod_record['id'],
				'order_id'    => $order_id,
				'customer_id' => $order->get_customer_id(),
				'phone'       => $phone_res['phone'],
				'status'      => 'verification_sent',
				'token'       => $token,
				'sent_at'     => $now,
				'expires_at'  => $expires_at,
			)
		);

		if ( $this->messages->duplicate_exists( $order_id, 'cod_verification', (string) $template['template_name'], (int) $order->get_customer_id() ) ) {
			return;
		}

		$message_id = $this->messages->create(
			array(
				'order_id'          => $order_id,
				'customer_id'       => $order->get_customer_id(),
				'phone'             => $phone_res['phone'],
				'template_name'     => (string) $template['template_name'],
				'template_language' => (string) $template['language'],
				'message_type'      => 'cod_verification',
				'status'            => 'queued',
			)
		);

		MessageQueue::enqueue( $message_id );

		Logger::log(
			'info',
			'COD verification message queued.',
			array(
				'order_id'   => $order_id,
				'message_id' => $message_id,
				'token'      => $token,
			)
		);

		// Schedule reminder if enabled.
		if ( Settings::is_enabled( 'revenuza_cod_reminder_enabled' ) ) {
			$reminder_delay = absint( Settings::get( 'revenuza_cod_reminder_delay', 12 ) ) * HOUR_IN_SECONDS;
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_unschedule_all_actions( self::ACTION_SEND_REMINDER, array( $order_id ), 'revenuza' );
				as_schedule_single_action( time() + $reminder_delay, self::ACTION_SEND_REMINDER, array( $order_id ), 'revenuza' );
			}
		}

		// Schedule expiration check.
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_unschedule_all_actions( self::ACTION_CHECK_EXPIRATION, array( $order_id ), 'revenuza' );
			as_schedule_single_action( time() + ( $expiration_hours * HOUR_IN_SECONDS ), self::ACTION_CHECK_EXPIRATION, array( $order_id ), 'revenuza' );
		}
	}

	/**
	 * Handle COD reminder message dispatch.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_send_reminder( int $order_id ): void {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$cod_record = $this->repository->find_by_order_id( $order_id );

		if ( ! $cod_record || 'verification_sent' !== $cod_record['status'] ) {
			return;
		}

		if ( ! empty( $cod_record['expires_at'] ) && strtotime( (string) $cod_record['expires_at'] ) < time() ) {
			$this->repository->update_status( (int) $cod_record['id'], 'expired' );
			return;
		}

		$template_id = absint( Settings::get( 'revenuza_cod_verification_template_id', 0 ) );
		$template    = $template_id > 0 ? $this->templates->find( $template_id ) : null;

		if ( ! $template ) {
			return;
		}

		$phone_res = PhoneNumber::from_order( $order );

		$message_id = $this->messages->create(
			array(
				'order_id'          => $order_id,
				'customer_id'       => $order->get_customer_id(),
				'phone'             => $phone_res['phone'],
				'template_name'     => (string) $template['template_name'],
				'template_language' => (string) $template['language'],
				'message_type'      => 'cod_verification_reminder',
				'status'            => 'queued',
			)
		);

		MessageQueue::enqueue( $message_id );

		$this->repository->upsert(
			array(
				'id'             => $cod_record['id'],
				'order_id'       => $order_id,
				'reminder_count' => absint( $cod_record['reminder_count'] ?? 0 ) + 1,
			)
		);

		Logger::log(
			'info',
			'COD verification reminder queued.',
			array(
				'order_id'   => $order_id,
				'message_id' => $message_id,
			)
		);
	}

	/**
	 * Handle COD expiration check.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_check_expiration( int $order_id ): void {
		$cod_record = $this->repository->find_by_order_id( $order_id );

		if ( ! $cod_record || in_array( $cod_record['status'], array( 'confirmed', 'declined', 'cancelled', 'expired' ), true ) ) {
			return;
		}

		if ( ! empty( $cod_record['expires_at'] ) && strtotime( (string) $cod_record['expires_at'] ) <= time() ) {
			$this->repository->update_status( (int) $cod_record['id'], 'expired' );

			Logger::log(
				'info',
				'COD verification request expired.',
				array( 'order_id' => $order_id )
			);
		}
	}
}
