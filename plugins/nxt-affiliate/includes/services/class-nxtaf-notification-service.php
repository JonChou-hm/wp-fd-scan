<?php
/**
 * Notification dispatcher, logs, and Email settings support.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_Service
 */
class NXTAF_Notification_Service {


	/**
	 * Notification DAO.
	 *
	 * @var NXTAF_Notification_DAO
	 */
	protected $notification_dao;

	/**
	 * Notification validator.
	 *
	 * @var NXTAF_Notification_Validator
	 */
	protected $validator;

	/**
	 * Registry service.
	 *
	 * @var NXTAF_Notification_Registry
	 */
	protected $registry;

	/**
	 * Template service.
	 *
	 * @var NXTAF_Notification_Template_Service
	 */
	protected $template_service;

	/**
	 * Email delivery service.
	 *
	 * @var NXTAF_Email_Notification_Service
	 */
	protected $email_service;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Notification_DAO              $notification_dao Notification DAO.
	 * @param NXTAF_Notification_Validator        $validator        Validator.
	 * @param NXTAF_Notification_Registry         $registry         Registry.
	 * @param NXTAF_Notification_Template_Service $template_service Template service.
	 * @param NXTAF_Email_Notification_Service    $email_service    Email service.
	 * @param NXTAF_Affiliate_DAO                 $affiliate_dao    Affiliate DAO.
	 */
	public function __construct( $notification_dao, $validator, $registry, $template_service, $email_service, $affiliate_dao ) {
		$this->notification_dao = $notification_dao;
		$this->validator        = $validator;
		$this->registry         = $registry;
		$this->template_service = $template_service;
		$this->email_service    = $email_service;
		$this->affiliate_dao    = $affiliate_dao;
	}

	/**
	 * Handle one emitted audit event and dispatch any matching notifications.
	 *
	 * @param  string $event   Audit event key.
	 * @param  array  $subject Event subject.
	 * @param  array  $context Event context.
	 * @return void
	 */
	public function handle_audit_event( $event, $subject, $context = array() ) {
		$event   = sanitize_key( (string) $event );
		$subject = is_array( $subject ) ? $subject : array();
		$context = is_array( $context ) ? $context : array();

		foreach ( $this->registry->get_definitions_by_trigger( $event, 'email' ) as $definition ) {
			$this->dispatch_email_notification( $definition, $subject, $context );
		}
	}

	/**
	 * Prepare list query arguments.
	 *
	 * @param  array $raw_filters Raw query args.
	 * @return array<string, mixed>
	 */
	public function prepare_list_query_args( $raw_filters ) {
		return $this->validator->sanitize_list_query_args( $raw_filters, array_keys( $this->registry->get_definitions() ) );
	}

	/**
	 * Get event options for filters and settings UIs.
	 *
	 * @return array<string, string>
	 */
	public function get_event_options() {
		$options = array();

		foreach ( $this->registry->get_definitions() as $event_key => $definition ) {
			$options[ $event_key ] = isset( $definition['label'] ) ? $definition['label'] : $event_key;
		}

		return $options;
	}

	/**
	 * Get paginated notification logs.
	 *
	 * @param  array $filters List filters.
	 * @return array<string, mixed>
	 */
	public function get_notifications( $filters ) {
		$list = $this->notification_dao->get_notifications( $filters );

		if ( empty( $list['items'] ) || ! is_array( $list['items'] ) ) {
			return $list;
		}

		foreach ( $list['items'] as $index => $item ) {
			$list['items'][ $index ] = $this->hydrate_notification_row( $item );
		}

		return $list;
	}

	/**
	 * Get one notification detail context.
	 *
	 * @param  int $notification_id Notification ID.
	 * @return array<string, mixed>|null
	 */
	public function get_notification_context( $notification_id ) {
		$notification = $this->notification_dao->get_notification( $notification_id );

		if ( empty( $notification ) ) {
			return null;
		}

		$notification               = $this->hydrate_notification_row( $notification );
		$notification['can_resend'] = 'email' === ( isset( $notification['channel'] ) ? $notification['channel'] : '' );

		$parent_notification = null;

		if ( ! empty( $notification['parent_notification_id'] ) ) {
			$parent_notification = $this->notification_dao->get_notification(
				absint( $notification['parent_notification_id'] ),
				array( 'id', 'notification_number', 'status', 'created_at' )
			);

			if ( is_array( $parent_notification ) ) {
				$parent_notification = $this->hydrate_notification_row( $parent_notification );
			}
		}

		return array(
			'notification'        => $notification,
			'parent_notification' => $parent_notification,
		);
	}

	/**
	 * Resend one stored notification using the original rendered snapshot.
	 *
	 * @param  int $notification_id Notification ID.
	 * @param  int $user_id         Acting user ID.
	 * @return array<string, mixed>
	 */
	public function resend_notification( $notification_id, $user_id = 0 ) {
		$validation = $this->validator->validate_notification_id( $notification_id );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$notification = $this->notification_dao->get_notification( $validation['data']['id'] );

		if ( empty( $notification ) ) {
			return NXTAF_Response::error( __( 'Notification not found.', 'nxt-affiliate' ) );
		}

		if ( 'email' !== ( isset( $notification['channel'] ) ? $notification['channel'] : '' ) ) {
			return NXTAF_Response::error( __( 'Only email notifications can be resent in this version.', 'nxt-affiliate' ) );
		}

		$timestamp       = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$global_settings = $this->get_email_global_settings();
		$new_id          = $this->notification_dao->insert_notification(
			array(
				'notification_number'    => $this->generate_temporary_notification_number(),
				'parent_notification_id' => absint( $notification_id ),
				'channel'                => 'email',
				'event_key'              => isset( $notification['event_key'] ) ? $notification['event_key'] : '',
				'entity_type'            => isset( $notification['entity_type'] ) ? $notification['entity_type'] : '',
				'entity_id'              => isset( $notification['entity_id'] ) ? absint( $notification['entity_id'] ) : 0,
				'dispatch_key'           => null,
				'recipient_mode'         => isset( $notification['recipient_mode'] ) ? $notification['recipient_mode'] : '',
				'recipient_target'       => isset( $notification['recipient_target'] ) ? $notification['recipient_target'] : '',
				'subject_snapshot'       => isset( $notification['subject_snapshot'] ) ? $notification['subject_snapshot'] : '',
				'content_type'           => isset( $notification['content_type'] ) ? $notification['content_type'] : 'text/html',
				'message_text_snapshot'  => isset( $notification['message_text_snapshot'] ) ? $notification['message_text_snapshot'] : '',
				'message_html_snapshot'  => isset( $notification['message_html_snapshot'] ) ? $notification['message_html_snapshot'] : '',
				'payload_json'           => isset( $notification['payload_json'] ) ? $notification['payload_json'] : '{}',
				'context_json'           => isset( $notification['context_json'] ) ? $notification['context_json'] : '{}',
				'provider_message_id'    => '',
				'provider_response_json' => '{}',
				'status'                 => 'pending',
				'attempt_count'          => 1,
				'last_error_code'        => '',
				'last_error_message'     => '',
				'triggered_by_user_id'   => absint( $user_id ),
				'sent_at'                => null,
				'last_attempt_at'        => $timestamp,
				'created_at'             => $timestamp,
				'updated_at'             => $timestamp,
			)
		);

		if ( ! $new_id ) {
			return NXTAF_Response::error( __( 'The notification could not be queued for resend.', 'nxt-affiliate' ) );
		}

		$this->notification_dao->update_notification(
			$new_id,
			array(
				'notification_number' => $this->format_notification_number( $new_id ),
				'updated_at'          => $timestamp,
			)
		);

		$resend_notification = $this->notification_dao->get_notification( $new_id );
		$delivery            = $this->email_service->deliver_notification( $resend_notification, $global_settings );

		$this->finalize_delivery_status( $new_id, $delivery );

		if ( ! NXTAF_Response::is_success( $delivery ) ) {
			return NXTAF_Response::error( $delivery['message'] );
		}

		return NXTAF_Response::success( __( 'Notification resent.', 'nxt-affiliate' ), array( 'notification_id' => $new_id ) );
	}

	/**
	 * Delete one notification log row.
	 *
	 * @param  int $notification_id Notification ID.
	 * @return array<string, mixed>
	 */
	public function delete_notification( $notification_id ) {
		$validation = $this->validator->validate_notification_id( $notification_id );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$deleted = $this->notification_dao->delete_notification( $validation['data']['id'] );

		if ( ! $deleted ) {
			return NXTAF_Response::error( __( 'The notification log could not be deleted.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success( __( 'Notification log deleted.', 'nxt-affiliate' ) );
	}

	/**
	 * Build view data for the Settings > Email tab.
	 *
	 * @param  array  $settings Plugin settings.
	 * @param  string $section  Selected event section.
	 * @return array<string, mixed>
	 */
	public function get_email_settings_context( $settings, $section = '' ) {
		$settings        = $this->registry->merge_email_settings( $settings );
		$section         = sanitize_key( (string) $section );
		$definitions     = $this->registry->get_email_event_definitions();
		$current_key     = isset( $definitions[ $section ] ) ? $section : '';
		$global_settings = isset( $settings['notifications']['email']['global'] ) ? $settings['notifications']['email']['global'] : array();
		$events_settings = isset( $settings['notifications']['email']['events'] ) ? $settings['notifications']['email']['events'] : array();
		$rows            = array();

		foreach ( $definitions as $event_key => $definition ) {
			$event_settings = isset( $events_settings[ $event_key ] ) && is_array( $events_settings[ $event_key ] ) ? $events_settings[ $event_key ] : array();

			$rows[] = array(
				'key'                  => $event_key,
				'label'                => isset( $definition['label'] ) ? $definition['label'] : $event_key,
				'description'          => isset( $definition['description'] ) ? $definition['description'] : '',
				'enabled'              => ! empty( $event_settings['enabled'] ),
				'content_type_label'   => $this->get_content_type_label( isset( $global_settings['content_type'] ) ? $global_settings['content_type'] : 'text/html' ),
				'recipient_mode'       => isset( $event_settings['recipient_mode'] ) ? $event_settings['recipient_mode'] : '',
				'recipient_mode_label' => $this->get_recipient_mode_label( isset( $event_settings['recipient_mode'] ) ? $event_settings['recipient_mode'] : '' ),
			);
		}

		$context = array(
			'global'              => $global_settings,
			'global_defaults'     => $this->registry->get_default_email_global_settings(),
			'rows'                => $rows,
			'is_manage_view'      => '' !== $current_key,
			'current_event'       => null,
			'event_settings'      => array(),
			'event_defaults'      => array(),
			'placeholder_catalog' => array(),
			'preview'             => array(),
			'preview_data'        => array(),
			'recipient_modes'     => array(),
		);

		if ( '' !== $current_key ) {
			$definition          = $definitions[ $current_key ];
			$placeholder_catalog = $this->registry->get_email_placeholder_catalog();
			$placeholders        = isset( $definition['placeholders'] ) && is_array( $definition['placeholders'] ) ? $definition['placeholders'] : array();
			$filtered_catalog    = array();

			foreach ( $placeholders as $placeholder_key ) {
				if ( isset( $placeholder_catalog[ $placeholder_key ] ) ) {
					$filtered_catalog[ $placeholder_key ] = $placeholder_catalog[ $placeholder_key ];
				}
			}

			$context['current_event']       = $definition;
			$context['event_settings']      = isset( $events_settings[ $current_key ] ) ? $events_settings[ $current_key ] : array();
			$context['event_defaults']      = $this->registry->get_default_email_event_settings( $current_key );
			$context['placeholder_catalog'] = $filtered_catalog;
			$context['preview']             = $this->build_email_preview( $current_key, $settings );
			$context['preview_data']        = array(
				'tokens' => $this->registry->get_sample_tokens( $current_key ),
				'global' => $global_settings,
			);
			$context['recipient_modes']     = $this->get_event_recipient_modes( $definition );
		}

		return $context;
	}

	/**
	 * Build a preview payload for one email notification event.
	 *
	 * @param  string $event_key Event key.
	 * @param  array  $settings  Plugin settings.
	 * @return array<string, string>
	 */
	public function build_email_preview( $event_key, $settings ) {
		$settings   = $this->registry->merge_email_settings( $settings );
		$definition = $this->registry->get_definition( $event_key );
		$global     = isset( $settings['notifications']['email']['global'] ) ? $settings['notifications']['email']['global'] : array();
		$event      = isset( $settings['notifications']['email']['events'][ $event_key ] ) ? $settings['notifications']['email']['events'][ $event_key ] : array();
		$tokens     = $this->registry->get_sample_tokens( $event_key );

		if ( empty( $definition ) ) {
			return array();
		}

		return $this->template_service->render_email_content( $definition, $event, $global, $tokens );
	}

	/**
	 * Send one test email for the selected event using the saved settings.
	 *
	 * @param  string $event_key Event key.
	 * @param  string $recipient Recipient email.
	 * @param  array  $settings  Plugin settings.
	 * @return array<string, mixed>
	 */
	public function send_test_email( $event_key, $recipient, $settings ) {
		$preview = $this->build_email_preview( $event_key, $settings );
		$global  = $this->get_email_global_settings( $settings );

		if ( empty( $preview ) ) {
			return NXTAF_Response::error( __( 'Notification event not found.', 'nxt-affiliate' ) );
		}

		return $this->email_service->send_test_email(
			$recipient,
			isset( $preview['subject'] ) ? $preview['subject'] : '',
			'text/plain' === ( isset( $preview['content_type'] ) ? $preview['content_type'] : 'text/html' )
			? ( isset( $preview['message_text'] ) ? $preview['message_text'] : '' )
			: ( isset( $preview['message_html'] ) ? $preview['message_html'] : '' ),
			$global,
			isset( $preview['content_type'] ) ? $preview['content_type'] : 'text/html'
		);
	}

	/**
	 * Dispatch one email notification definition.
	 *
	 * @param  array $definition Event definition.
	 * @param  array $subject    Event subject.
	 * @param  array $context    Event context.
	 * @return void
	 */
	protected function dispatch_email_notification( $definition, $subject, $context ) {
		$settings        = $this->registry->merge_email_settings( NXTAF_Config::get_settings() );
		$global_settings = isset( $settings['notifications']['email']['global'] ) ? $settings['notifications']['email']['global'] : array();
		$event_key       = isset( $definition['key'] ) ? sanitize_key( (string) $definition['key'] ) : '';
		$event_settings  = isset( $settings['notifications']['email']['events'][ $event_key ] ) ? $settings['notifications']['email']['events'][ $event_key ] : array();
		$dispatch_key    = $this->build_dispatch_key( $definition, $subject );

		if ( empty( $global_settings['enabled'] ) || empty( $event_settings['enabled'] ) ) {
			return;
		}

		if ( '' !== $dispatch_key && $this->notification_dao->get_notification_by_dispatch_key( $dispatch_key, array( 'id' ) ) ) {
			return;
		}

		$tokens          = $this->build_tokens( $definition, $subject, $context );
		$rendered        = $this->template_service->render_email_content( $definition, $event_settings, $global_settings, $tokens );
		$content_type    = isset( $global_settings['content_type'] ) ? sanitize_text_field( (string) $global_settings['content_type'] ) : ( isset( $rendered['content_type'] ) ? $rendered['content_type'] : 'text/html' );
		$recipient_mode  = isset( $event_settings['recipient_mode'] ) ? sanitize_key( (string) $event_settings['recipient_mode'] ) : '';
		$recipient       = $this->resolve_recipient_target( $recipient_mode, $subject, $context, $event_settings, $definition );
		$timestamp       = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$entity_id       = $this->get_subject_id( $subject );
		$notification_id = $this->notification_dao->insert_notification(
			array(
				'notification_number'    => $this->generate_temporary_notification_number(),
				'parent_notification_id' => null,
				'channel'                => 'email',
				'event_key'              => $event_key,
				'entity_type'            => isset( $definition['entity_type'] ) ? $definition['entity_type'] : '',
				'entity_id'              => $entity_id,
				'dispatch_key'           => '' !== $dispatch_key ? $dispatch_key : null,
				'recipient_mode'         => $recipient_mode,
				'recipient_target'       => $recipient,
				'subject_snapshot'       => isset( $rendered['subject'] ) ? $rendered['subject'] : '',
				'content_type'           => $content_type,
				'message_text_snapshot'  => isset( $rendered['message_text'] ) ? $rendered['message_text'] : '',
				'message_html_snapshot'  => isset( $rendered['message_html'] ) ? $rendered['message_html'] : '',
				'payload_json'           => NXTAF_Json_Helper::encode(
					array(
						'tokens' => $tokens,
					)
				),
				'context_json'           => NXTAF_Json_Helper::encode(
					array(
						'subject' => $subject,
						'context' => $context,
					)
				),
				'provider_message_id'    => '',
				'provider_response_json' => '{}',
				'status'                 => 'pending',
				'attempt_count'          => 1,
				'last_error_code'        => '',
				'last_error_message'     => '',
				'triggered_by_user_id'   => isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id(),
				'sent_at'                => null,
				'last_attempt_at'        => $timestamp,
				'created_at'             => $timestamp,
				'updated_at'             => $timestamp,
			)
		);

		if ( ! $notification_id ) {
			return;
		}

		$this->notification_dao->update_notification(
			$notification_id,
			array(
				'notification_number' => $this->format_notification_number( $notification_id ),
				'updated_at'          => $timestamp,
			)
		);

		$notification = $this->notification_dao->get_notification( $notification_id );
		$delivery     = $this->email_service->deliver_notification( $notification, $global_settings );

		$this->finalize_delivery_status( $notification_id, $delivery );
	}

	/**
	 * Finalize the persisted delivery status for one notification attempt.
	 *
	 * @param  int   $notification_id Notification ID.
	 * @param  array $delivery        Delivery response.
	 * @return void
	 */
	protected function finalize_delivery_status( $notification_id, $delivery ) {
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$delivery  = is_array( $delivery ) ? $delivery : array();

		if ( NXTAF_Response::is_success( $delivery ) ) {
			$this->notification_dao->update_notification(
				$notification_id,
				array(
					'status'                 => 'sent',
					'provider_response_json' => NXTAF_Json_Helper::encode( isset( $delivery['data'] ) ? $delivery['data'] : array() ),
					'last_error_code'        => '',
					'last_error_message'     => '',
					'sent_at'                => $timestamp,
					'last_attempt_at'        => $timestamp,
					'updated_at'             => $timestamp,
				)
			);

			return;
		}

		$this->notification_dao->update_notification(
			$notification_id,
			array(
				'status'                 => 'failed',
				'provider_response_json' => NXTAF_Json_Helper::encode( isset( $delivery['data'] ) ? $delivery['data'] : array() ),
				'last_error_code'        => isset( $delivery['errors']['code'] ) ? sanitize_key( (string) $delivery['errors']['code'] ) : '',
				'last_error_message'     => isset( $delivery['message'] ) ? sanitize_text_field( (string) $delivery['message'] ) : __( 'Delivery failed.', 'nxt-affiliate' ),
				'last_attempt_at'        => $timestamp,
				'updated_at'             => $timestamp,
			)
		);
	}

	/**
	 * Resolve the stored recipient string for one notification.
	 *
	 * @param  string $recipient_mode Recipient mode.
	 * @param  array  $subject        Event subject.
	 * @param  array  $context        Event context.
	 * @param  array  $event_settings Event settings.
	 * @param  array  $definition     Event definition.
	 * @return string
	 */
	protected function resolve_recipient_target( $recipient_mode, $subject, $context, $event_settings, $definition ) {
		$subject        = is_array( $subject ) ? $subject : array();
		$event_settings = is_array( $event_settings ) ? $event_settings : array();
		$recipient_mode = sanitize_key( (string) $recipient_mode );
		$custom         = $this->normalize_recipient_list( isset( $event_settings['custom_recipients'] ) ? $event_settings['custom_recipients'] : '' );
		$resolved       = array();

		switch ( $recipient_mode ) {
			case 'site_admin':
				$resolved[] = sanitize_email( (string) get_option( 'admin_email', '' ) );
				break;
			case 'site_admin_plus_custom':
				$resolved[] = sanitize_email( (string) get_option( 'admin_email', '' ) );
				$resolved   = array_merge( $resolved, $custom );
				break;
			case 'application_email':
				$resolved[] = isset( $subject['email'] ) ? sanitize_email( (string) $subject['email'] ) : '';
				break;
			case 'affiliate_email':
				$affiliate  = $this->resolve_affiliate_context( $subject, $definition );
				$resolved[] = isset( $affiliate['email'] ) ? sanitize_email( (string) $affiliate['email'] ) : '';
				break;
			case 'custom':
			default:
				$resolved = $custom;
				break;
		}

		unset( $context );

		$resolved = array_values( array_filter( array_unique( $resolved ) ) );

		return implode( ', ', $resolved );
	}

	/**
	 * Build placeholder tokens from an event subject/context pair.
	 *
	 * @param  array $definition Event definition.
	 * @param  array $subject    Event subject.
	 * @param  array $context    Event context.
	 * @return array<string, string>
	 */
	protected function build_tokens( $definition, $subject, $context ) {
		$subject      = is_array( $subject ) ? $subject : array();
		$context      = is_array( $context ) ? $context : array();
		$affiliate    = $this->resolve_affiliate_context( $subject, $definition );
		$portal_url   = $this->get_affiliate_dashboard_url();
		$review_url   = $this->get_review_url( $definition, $subject );
		$order_id     = isset( $subject['order_id'] ) ? (string) $subject['order_id'] : '';
		$currency     = isset( $subject['currency'] ) ? (string) $subject['currency'] : '';
		$display_name = isset( $affiliate['full_name'] ) && '' !== (string) $affiliate['full_name']
		? (string) $affiliate['full_name']
		: ( isset( $subject['full_name'] ) ? (string) $subject['full_name'] : '' );
		$name_parts   = $this->split_name( $display_name );
		$entity_type  = isset( $definition['entity_type'] ) ? (string) $definition['entity_type'] : '';
		$tokens       = array(
			'site_name'               => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'                => home_url( '/' ),
			'application_number'      => isset( $subject['application_number'] ) ? (string) $subject['application_number'] : '',
			'applicant_name'          => isset( $subject['full_name'] ) ? (string) $subject['full_name'] : '',
			'applicant_email'         => isset( $subject['email'] ) ? (string) $subject['email'] : '',
			'application_status'      => isset( $subject['status'] ) ? NXTAF_Config::get_status_label( $subject['status'] ) : '',
			'affiliate_name'          => isset( $affiliate['full_name'] ) ? (string) $affiliate['full_name'] : '',
			'affiliate_id'            => isset( $affiliate['id'] ) ? (string) absint( $affiliate['id'] ) : '',
			'affiliate_number'        => isset( $affiliate['affiliate_number'] ) ? (string) $affiliate['affiliate_number'] : '',
			'affiliate_email'         => isset( $affiliate['email'] ) ? (string) $affiliate['email'] : '',
			'affiliate_dashboard_url' => $portal_url,
			'referral_code'           => isset( $affiliate['referral_code'] ) ? (string) $affiliate['referral_code'] : '',
			'commission_number'       => isset( $subject['commission_number'] ) ? (string) $subject['commission_number'] : '',
			'commission_amount'       => $this->format_amount( isset( $subject['commission_amount'] ) ? $subject['commission_amount'] : 0, $currency ),
			'commission_status'       => isset( $subject['status'] ) && 'commission' === $entity_type ? NXTAF_Config::get_commission_status_label( $subject['status'] ) : '',
			'referral_id'             => ! empty( $subject['tracking_number'] ) ? (string) $subject['tracking_number'] : ( ! empty( $subject['tracking_id'] ) ? (string) absint( $subject['tracking_id'] ) : ( isset( $subject['commission_number'] ) ? (string) $subject['commission_number'] : '' ) ),
			'referral_amount'         => $this->format_amount( isset( $subject['commission_amount'] ) ? $subject['commission_amount'] : 0, $currency ),
			'order_id'                => $order_id,
			'order_number'            => $order_id,
			'order_total'             => $this->format_amount( isset( $subject['order_total'] ) ? $subject['order_total'] : 0, $currency ),
			'coupon_code'             => NXTAF_Config::format_coupon_code_for_display( isset( $subject['coupon_code_snapshot'] ) ? (string) $subject['coupon_code_snapshot'] : '' ),
			'coupon_discount_type'    => isset( $subject['discount_type'] ) ? (string) $subject['discount_type'] : '',
			'coupon_discount_amount'  => isset( $subject['amount_display'] ) ? (string) $subject['amount_display'] : '',
			'coupon_expiry'           => isset( $subject['expiry_date_display'] ) ? (string) $subject['expiry_date_display'] : '',
			'payment_id'              => isset( $subject['id'] ) && 'payment' === $entity_type ? (string) absint( $subject['id'] ) : '',
			'payment_number'          => isset( $subject['payment_number'] ) ? (string) $subject['payment_number'] : '',
			'payment_amount'          => $this->format_amount( isset( $subject['net_amount'] ) ? $subject['net_amount'] : 0, $currency ),
			'payment_status'          => isset( $subject['status'] ) && 'payment' === $entity_type ? NXTAF_Config::get_payment_status_label( $subject['status'] ) : '',
			'payout_id'               => isset( $subject['payment_number'] ) ? (string) $subject['payment_number'] : ( isset( $subject['id'] ) && 'payment' === $entity_type ? (string) absint( $subject['id'] ) : '' ),
			'payout_amount'           => $this->format_amount( isset( $subject['net_amount'] ) ? $subject['net_amount'] : 0, $currency ),
			'payout_method'           => isset( $subject['payment_method'] ) ? NXTAF_Config::get_payment_method_label( $subject['payment_method'] ) : '',
			'payment_method'          => isset( $subject['payment_method'] ) ? NXTAF_Config::get_payment_method_label( $subject['payment_method'] ) : '',
			'reference_number'        => isset( $subject['reference_number'] ) ? (string) $subject['reference_number'] : '',
			'date'                    => wp_date( get_option( 'date_format' ) ),
			'time'                    => wp_date( get_option( 'time_format' ) ),
			'admin_email'             => (string) get_option( 'admin_email', '' ),
			'first_name'              => $name_parts['first_name'],
			'last_name'               => $name_parts['last_name'],
			'username'                => isset( $subject['username'] ) ? (string) $subject['username'] : '',
			'currency_symbol'         => $this->get_currency_symbol( $currency ),
			'portal_url'              => $portal_url,
			'login_url'               => NXTAF_Config::get_login_button_url( '' !== $portal_url ? $portal_url : home_url( '/' ) ),
			'review_url'              => $review_url,
			'reason'                  => $this->resolve_reason_text( $subject, $context ),
			'notes'                   => $this->resolve_notes_text( $subject, $context ),
			'cta_url'                 => '' !== $portal_url ? $portal_url : $review_url,
			'cta_label'               => $this->get_default_cta_label( $definition ),
		);

		if ( isset( $context['payment_number'] ) && '' === $tokens['payment_number'] ) {
			$tokens['payment_number'] = (string) $context['payment_number'];
		}

		if ( '' === $tokens['payment_status'] && isset( $context['payment_status'] ) ) {
			$tokens['payment_status'] = NXTAF_Config::get_payment_status_label( $context['payment_status'] );
		}

		if ( '' === $tokens['payout_id'] && '' !== $tokens['payment_number'] ) {
			$tokens['payout_id'] = $tokens['payment_number'];
		}

		if ( '' === $tokens['cta_url'] ) {
			$tokens['cta_url'] = $review_url;
		}

		return $tokens;
	}

	/**
	 * Resolve affiliate data for a notification subject.
	 *
	 * @param  array $subject    Event subject.
	 * @param  array $definition Event definition.
	 * @return array<string, mixed>
	 */
	protected function resolve_affiliate_context( $subject, $definition ) {
		$subject    = is_array( $subject ) ? $subject : array();
		$definition = is_array( $definition ) ? $definition : array();
		$affiliate  = array();

		if ( ! empty( $subject['affiliate_id'] ) ) {
			$affiliate = $this->affiliate_dao->get_affiliate(
				absint( $subject['affiliate_id'] ),
				false,
				array( 'id', 'affiliate_number', 'full_name', 'email', 'referral_code' )
			);
		} elseif ( 'application' === ( isset( $definition['entity_type'] ) ? $definition['entity_type'] : '' ) && ! empty( $subject['id'] ) ) {
			$affiliate = $this->affiliate_dao->get_affiliate_by_application_id(
				absint( $subject['id'] ),
				true,
				array( 'id', 'affiliate_number', 'full_name', 'email', 'referral_code' )
			);
		}

		if ( ! is_array( $affiliate ) ) {
			$affiliate = array();
		}

		if ( empty( $affiliate ) && ! empty( $subject['email'] ) ) {
			$affiliate = array(
				'id'        => isset( $subject['affiliate_id'] ) ? absint( $subject['affiliate_id'] ) : 0,
				'full_name' => isset( $subject['full_name'] ) ? (string) $subject['full_name'] : '',
				'email'     => (string) $subject['email'],
			);
		}

		return $affiliate;
	}

	/**
	 * Hydrate a notification row with labels and admin links.
	 *
	 * @param  array $notification Notification row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_notification_row( $notification ) {
		$notification = is_array( $notification ) ? $notification : array();
		$event_key    = isset( $notification['event_key'] ) ? sanitize_key( (string) $notification['event_key'] ) : '';
		$definition   = $this->registry->get_definition( $event_key );

		$notification['channel_label']        = NXTAF_Config::get_notification_channel_label( isset( $notification['channel'] ) ? $notification['channel'] : '' );
		$notification['status_label']         = NXTAF_Config::get_notification_status_label( isset( $notification['status'] ) ? $notification['status'] : '' );
		$notification['event_label']          = ! empty( $definition['label'] ) ? $definition['label'] : $event_key;
		$notification['created_at_display']   = ! empty( $notification['created_at'] ) ? NXTAF_Datetime_Helper::format_utc_datetime_for_site( $notification['created_at'] ) : '';
		$notification['sent_at_display']      = ! empty( $notification['sent_at'] ) ? NXTAF_Datetime_Helper::format_utc_datetime_for_site( $notification['sent_at'] ) : '';
		$notification['related_record_url']   = $this->get_related_record_url( isset( $notification['entity_type'] ) ? $notification['entity_type'] : '', isset( $notification['entity_id'] ) ? absint( $notification['entity_id'] ) : 0 );
		$notification['related_record_label'] = $this->get_related_record_label( isset( $notification['entity_type'] ) ? $notification['entity_type'] : '', isset( $notification['entity_id'] ) ? absint( $notification['entity_id'] ) : 0 );

		return $notification;
	}

	/**
	 * Get a settings-aware global Email settings block.
	 *
	 * @param  array|null $settings Optional settings.
	 * @return array<string, mixed>
	 */
	protected function get_email_global_settings( $settings = null ) {
		$settings = $this->registry->merge_email_settings( is_array( $settings ) ? $settings : NXTAF_Config::get_settings() );

		return isset( $settings['notifications']['email']['global'] ) && is_array( $settings['notifications']['email']['global'] )
		? $settings['notifications']['email']['global']
		: array();
	}

	/**
	 * Get event recipient modes for the settings UI.
	 *
	 * @param  array $definition Event definition.
	 * @return array<string, string>
	 */
	protected function get_event_recipient_modes( $definition ) {
		$definition      = is_array( $definition ) ? $definition : array();
		$allowed_modes   = isset( $definition['recipient_modes'] ) && is_array( $definition['recipient_modes'] ) ? $definition['recipient_modes'] : array();
		$mode_labels     = NXTAF_Config::get_notification_recipient_modes();
		$filtered_labels = array();

		foreach ( $allowed_modes as $mode_key ) {
			if ( isset( $mode_labels[ $mode_key ] ) ) {
				$filtered_labels[ $mode_key ] = $mode_labels[ $mode_key ];
			}
		}

		return $filtered_labels;
	}

	/**
	 * Get one recipient mode label.
	 *
	 * @param  string $mode Recipient mode.
	 * @return string
	 */
	protected function get_recipient_mode_label( $mode ) {
		$modes = NXTAF_Config::get_notification_recipient_modes();
		$mode  = sanitize_key( (string) $mode );

		return isset( $modes[ $mode ] ) ? $modes[ $mode ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get one content type label.
	 *
	 * @param  string $content_type Content type.
	 * @return string
	 */
	protected function get_content_type_label( $content_type ) {
		$content_types = NXTAF_Config::get_notification_email_content_types();
		$content_type  = sanitize_text_field( (string) $content_type );

		return isset( $content_types[ $content_type ] ) ? $content_types[ $content_type ] : $content_type;
	}

	/**
	 * Build a unique dispatch key for one event/entity pair.
	 *
	 * @param  array $definition Event definition.
	 * @param  array $subject    Event subject.
	 * @return string
	 */
	protected function build_dispatch_key( $definition, $subject ) {
		$subject    = is_array( $subject ) ? $subject : array();
		$definition = is_array( $definition ) ? $definition : array();
		$entity_id  = $this->get_subject_id( $subject );

		if ( $entity_id < 1 ) {
			return '';
		}

		return sprintf(
			'email:%1$s:%2$s:%3$d',
			isset( $definition['key'] ) ? sanitize_key( (string) $definition['key'] ) : 'unknown',
			isset( $definition['entity_type'] ) ? sanitize_key( (string) $definition['entity_type'] ) : 'entity',
			$entity_id
		);
	}

	/**
	 * Get the primary subject ID.
	 *
	 * @param  array $subject Event subject.
	 * @return int
	 */
	protected function get_subject_id( $subject ) {
		return isset( $subject['id'] ) ? absint( $subject['id'] ) : 0;
	}

	/**
	 * Normalize a comma-separated recipient list.
	 *
	 * @param  string $recipient_list Recipient list.
	 * @return string[]
	 */
	protected function normalize_recipient_list( $recipient_list ) {
		$parts      = preg_split( '/[\r\n,;]+/', (string) $recipient_list );
		$recipients = array();

		foreach ( (array) $parts as $part ) {
			$email = sanitize_email( trim( (string) $part ) );

			if ( '' !== $email ) {
				$recipients[] = $email;
			}
		}

		return array_values( array_unique( $recipients ) );
	}

	/**
	 * Format a currency amount for tokens.
	 *
	 * @param  mixed  $amount   Amount.
	 * @param  string $currency Currency.
	 * @return string
	 */
	protected function format_amount( $amount, $currency ) {
		$amount   = (float) $amount;
		$currency = sanitize_text_field( (string) $currency );

		if ( '' === $currency ) {
			return number_format_i18n( $amount, 2 );
		}

		return number_format_i18n( $amount, 2 ) . ' ' . $currency;
	}

	/**
	 * Resolve the affiliate dashboard URL from the published shortcode page.
	 *
	 * @return string
	 */
	protected function get_affiliate_dashboard_url() {
		static $dashboard_url = null;

		if ( null !== $dashboard_url ) {
			return $dashboard_url;
		}

		$dashboard_url = NXTAF_Config::get_affiliate_portal_page_url();

		if ( '' !== $dashboard_url ) {
			return $dashboard_url;
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				's'              => 'nxtaf_affiliate_dashboard',
			)
		);

		foreach ( $pages as $page ) {
			if ( ! $page instanceof WP_Post ) {
				continue;
			}

			if ( has_shortcode( (string) $page->post_content, 'nxtaf_affiliate_dashboard' ) ) {
				$dashboard_url = get_permalink( $page );
				break;
			}
		}

		return is_string( $dashboard_url ) ? $dashboard_url : '';
	}

	/**
	 * Resolve the best review URL for one event.
	 *
	 * @param  array $definition Event definition.
	 * @param  array $subject    Event subject.
	 * @return string
	 */
	protected function get_review_url( $definition, $subject ) {
		$entity_type = isset( $definition['entity_type'] ) ? (string) $definition['entity_type'] : '';
		$entity_id   = $this->get_subject_id( $subject );
		$url         = $this->get_related_record_url( $entity_type, $entity_id );

		if ( '' !== $url ) {
			return $url;
		}

		if ( 'application' === $entity_type ) {
			return add_query_arg(
				array(
					'page' => NXTAF_Config::get_applications_page_slug(),
				),
				admin_url( 'admin.php' )
			);
		}

		return '';
	}

	/**
	 * Split a display name into first and last names.
	 *
	 * @param  string $name Full name.
	 * @return array<string, string>
	 */
	protected function split_name( $name ) {
		$name  = trim( (string) $name );
		$parts = preg_split( '/\s+/', $name );

		if ( empty( $parts ) ) {
			return array(
				'first_name' => '',
				'last_name'  => '',
			);
		}

		$first_name = array_shift( $parts );

		return array(
			'first_name' => (string) $first_name,
			'last_name'  => implode( ' ', $parts ),
		);
	}

	/**
	 * Get the currency symbol for one currency code.
	 *
	 * @param  string $currency Currency code.
	 * @return string
	 */
	protected function get_currency_symbol( $currency ) {
		$currency = sanitize_text_field( (string) $currency );

		if ( '' === $currency || ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return '';
		}

		return (string) get_woocommerce_currency_symbol( $currency );
	}

	/**
	 * Resolve the best reason text from the event subject/context.
	 *
	 * @param  array $subject Event subject.
	 * @param  array $context Event context.
	 * @return string
	 */
	protected function resolve_reason_text( $subject, $context ) {
		foreach ( array( 'reason', 'reason_code', 'hold_reason', 'cancel_reason', 'action_reason' ) as $key ) {
			if ( ! empty( $context[ $key ] ) ) {
				return (string) $context[ $key ];
			}

			if ( ! empty( $subject[ $key ] ) ) {
				return (string) $subject[ $key ];
			}
		}

		return '';
	}

	/**
	 * Resolve the best notes text from the event subject/context.
	 *
	 * @param  array $subject Event subject.
	 * @param  array $context Event context.
	 * @return string
	 */
	protected function resolve_notes_text( $subject, $context ) {
		foreach ( array( 'notes', 'admin_notes', 'note' ) as $key ) {
			if ( ! empty( $context[ $key ] ) ) {
				return (string) $context[ $key ];
			}

			if ( ! empty( $subject[ $key ] ) ) {
				return (string) $subject[ $key ];
			}
		}

		return '';
	}

	/**
	 * Get a default CTA label for one notification event.
	 *
	 * @param  array $definition Event definition.
	 * @return string
	 */
	protected function get_default_cta_label( $definition ) {
		$key = isset( $definition['key'] ) ? sanitize_key( (string) $definition['key'] ) : '';

		switch ( $key ) {
			case 'application_submitted_admin':
				return __( 'Review Application', 'nxt-affiliate' );
			case 'application_received_applicant':
				return __( 'Log In', 'nxt-affiliate' );
			case 'application_info_requested_applicant':
				return __( 'Review Request', 'nxt-affiliate' );
			case 'commission_approved_affiliate':
				return __( 'View Commissions', 'nxt-affiliate' );
			case 'coupon_assigned_affiliate':
				return __( 'View Coupons', 'nxt-affiliate' );
			case 'payment_processing_affiliate':
			case 'payment_paid_affiliate':
				return __( 'View Payouts', 'nxt-affiliate' );
			default:
				return __( 'View Dashboard', 'nxt-affiliate' );
		}
	}

	/**
	 * Get a related-record admin URL for one notification row.
	 *
	 * @param  string $entity_type Entity type.
	 * @param  int    $entity_id   Entity ID.
	 * @return string
	 */
	protected function get_related_record_url( $entity_type, $entity_id ) {
		$entity_type = sanitize_key( (string) $entity_type );
		$entity_id   = absint( $entity_id );

		if ( $entity_id < 1 ) {
			return '';
		}

		switch ( $entity_type ) {
			case 'application':
				return add_query_arg(
					array(
						'page' => NXTAF_Config::get_applications_page_slug(),
					),
					admin_url( 'admin.php' )
				);
			case 'commission':
				return add_query_arg(
					array(
						'page'          => NXTAF_Config::get_commissions_page_slug(),
						'action'        => 'view',
						'commission_id' => $entity_id,
					),
					admin_url( 'admin.php' )
				);
			case 'payment':
				return add_query_arg(
					array(
						'page'       => NXTAF_Config::get_payments_page_slug(),
						'action'     => 'view',
						'payment_id' => $entity_id,
					),
					admin_url( 'admin.php' )
				);
			case 'affiliate':
				return add_query_arg(
					array(
						'page'         => NXTAF_Config::get_affiliates_page_slug(),
						'action'       => 'view',
						'affiliate_id' => $entity_id,
					),
					admin_url( 'admin.php' )
				);
			case 'coupon_mapping':
				return add_query_arg(
					array(
						'page'       => NXTAF_Config::get_coupons_page_slug(),
						'action'     => 'view',
						'mapping_id' => $entity_id,
					),
					admin_url( 'admin.php' )
				);
			default:
				return '';
		}
	}

	/**
	 * Get a human-readable related-record label.
	 *
	 * @param  string $entity_type Entity type.
	 * @param  int    $entity_id   Entity ID.
	 * @return string
	 */
	protected function get_related_record_label( $entity_type, $entity_id ) {
		$entity_type = sanitize_key( (string) $entity_type );
		$entity_id   = absint( $entity_id );

		if ( $entity_id < 1 ) {
			return '';
		}

		switch ( $entity_type ) {
			case 'application':
				/* translators: %d: application ID */
				return sprintf( __( 'Application #%d', 'nxt-affiliate' ), $entity_id );
			case 'commission':
				/* translators: %d: commission ID */
				return sprintf( __( 'Commission #%d', 'nxt-affiliate' ), $entity_id );
			case 'payment':
				/* translators: %d: payment ID */
				return sprintf( __( 'Payment #%d', 'nxt-affiliate' ), $entity_id );
			case 'affiliate':
				/* translators: %d: affiliate ID */
				return sprintf( __( 'Affiliate #%d', 'nxt-affiliate' ), $entity_id );
			case 'coupon_mapping':
				/* translators: %d: coupon mapping ID */
				return sprintf( __( 'Coupon Mapping #%d', 'nxt-affiliate' ), $entity_id );
			default:
				return '';
		}
	}

	/**
	 * Format the final notification number.
	 *
	 * @param  int $notification_id Notification ID.
	 * @return string
	 */
	protected function format_notification_number( $notification_id ) {
		$padding = max( 1, NXTAF_Config::get_notification_number_padding() );

		return NXTAF_Config::get_notification_number_prefix() . str_pad( (string) absint( $notification_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary notification number before the final row ID exists.
	 *
	 * @return string
	 */
	protected function generate_temporary_notification_number() {
		return 'TEMP-NTF-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}
}
