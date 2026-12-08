<?php
/**
 * Submission actions registry, migration, and dual-write sync.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Built-in post-submit action types and JSON persistence helpers.
 */
class Sobiforms_Submission_Actions {

	const ACTION_SAVE          = 'save_submission';
	const ACTION_ADMIN         = 'send_admin_notification';
	const ACTION_CONFIRMATION  = 'send_user_confirmation';
	const ACTION_WEBHOOK       = 'trigger_webhook';

	const EMAIL_SUBJECT_MAX = 200;
	const EMAIL_BODY_MAX    = 50000;

	/** @var int Max conditional recipient routing rules per admin notification. */
	const MAX_RECIPIENT_ROUTING_RULES = 10;

	/**
	 * Fixed execution order (v1 — not user-configurable).
	 *
	 * @var string[]
	 */
	const EXECUTION_ORDER = array(
		self::ACTION_SAVE,
		self::ACTION_ADMIN,
		self::ACTION_CONFIRMATION,
		self::ACTION_WEBHOOK,
	);

	/**
	 * Built-in action slugs available in the builder registry (v1).
	 *
	 * @return string[]
	 */
	public static function registry_types() {
		return self::EXECUTION_ORDER;
	}

	/**
	 * Build the default actions list from legacy form columns.
	 *
	 * @param array $row Form row (fields may be array or JSON string).
	 * @return array<int, array<string, mixed>>
	 */
	public static function default_actions_from_legacy( $row ) {
		$fields = $row['fields'] ?? array();
		if ( is_string( $fields ) ) {
			$decoded = json_decode( $fields, true );
			$fields  = is_array( $decoded ) ? $decoded : array();
		}

		$save_enabled = ! empty( $row['save_submissions'] );
		$recipient    = isset( $row['recipient_email'] ) ? trim( (string) $row['recipient_email'] ) : '';
		$admin_enabled = '' !== $recipient;

		$field_id = sanitize_key( $row['confirmation_email_field_id'] ?? '' );
		$confirmation_enabled = ! empty( $row['send_confirmation_email'] )
			&& '' !== $field_id
			&& Sobiforms_Form_Repository::is_valid_confirmation_field_id( $fields, $field_id );

		if ( ! empty( $row['send_confirmation_email'] ) && ! $confirmation_enabled ) {
			$email_fields = Sobiforms_Form_Repository::get_email_fields( $fields );
			if ( ! empty( $email_fields ) ) {
				$field_id             = sanitize_key( $email_fields[0]['id'] ?? '' );
				$confirmation_enabled = '' !== $field_id;
			}
		}

		$webhook_enabled = ! empty( $row['webhook_enabled'] );
		$webhook_url     = isset( $row['webhook_url'] ) ? (string) $row['webhook_url'] : '';
		$retention       = isset( $row['retention_days'] ) ? (int) $row['retention_days'] : Sobiforms_Form_Repository::DEFAULT_RETENTION_DAYS;

		$actions = array();

		if ( $save_enabled ) {
			$actions[] = self::build_action(
				self::ACTION_SAVE,
				true,
				array(
					'retention_days' => $retention > 0 ? $retention : 0,
					'purge_old'      => $retention > 0,
				)
			);
		}

		if ( $admin_enabled ) {
			$actions[] = self::build_action(
				self::ACTION_ADMIN,
				true,
				array(
					'recipient_email' => $recipient,
				)
			);
		}

		if ( $confirmation_enabled ) {
			$actions[] = self::build_action(
				self::ACTION_CONFIRMATION,
				true,
				array(
					'email_field_id' => $field_id,
				)
			);
		}

		if ( $webhook_enabled ) {
			$url = Sobiforms_Form_Repository::sanitize_webhook_url( $webhook_url, true );
			if ( false !== $url && '' !== $url ) {
				$actions[] = self::build_action(
					self::ACTION_WEBHOOK,
					true,
					array(
						'url' => $url,
					)
				);
			}
		}

		return $actions;
	}

	/**
	 * Default submission actions for a brand-new form in the builder.
	 *
	 * Seeds inbox storage and admin notification to the form creator's email.
	 * Only intended at creation time — not when loading saved forms.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function default_actions_for_new_form() {
		$actions = array(
			self::build_action(
				self::ACTION_SAVE,
				true,
				array(
					'retention_days' => 0,
					'purge_old'      => false,
				)
			),
		);

		$recipient = Sobiforms_Form_Repository::default_creator_recipient_email();
		$actions[] = self::build_action(
			self::ACTION_ADMIN,
			'' !== $recipient,
			array(
				'recipient_email' => $recipient,
			)
		);

		$actions[] = self::build_action(
			self::ACTION_CONFIRMATION,
			false,
			array(
				'email_field_id' => '',
			)
		);

		return self::sort_actions( $actions );
	}

	/**
	 * Decode stored JSON or return null when invalid.
	 *
	 * @param string $raw Raw DB column value.
	 * @return array{actions: array}|null
	 */
	public static function decode_storage( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['actions'] ) || ! is_array( $decoded['actions'] ) ) {
			return null;
		}

		if ( ! self::is_valid_actions_list( $decoded['actions'], false ) ) {
			return null;
		}

		return $decoded;
	}

	/**
	 * Resolve actions for a hydrated form row (DB JSON or in-memory legacy fallback).
	 *
	 * Does not write to the database.
	 *
	 * @param array $form Hydrated form row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function resolve_actions_for_form( $form ) {
		$stored = self::decode_storage( $form['submission_actions_raw'] ?? '' );
		if ( null !== $stored ) {
			return self::sort_actions(
				self::prune_incomplete_actions(
					self::prune_inactive_actions( $stored['actions'] )
				)
			);
		}

		return self::default_actions_from_legacy( $form );
	}

	/**
	 * Sanitize builder POST JSON and return normalized actions list.
	 *
	 * @param mixed $raw     JSON string or array.
	 * @param array $fields  Sanitized field schema.
	 * @return array{actions: array}|false
	 */
	public static function sanitize_submission_actions( $raw, $fields ) {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		if ( ! is_array( $raw ) || ! isset( $raw['actions'] ) || ! is_array( $raw['actions'] ) ) {
			return false;
		}

		$sanitized = array();
		$seen      = array();

		foreach ( $raw['actions'] as $action ) {
			if ( ! is_array( $action ) ) {
				return false;
			}

			$type = isset( $action['type'] ) ? sanitize_key( $action['type'] ) : '';
			if ( ! in_array( $type, self::registry_types(), true ) || isset( $seen[ $type ] ) ) {
				return false;
			}

			$seen[ $type ] = true;
			$enabled = ! empty( $action['enabled'] );
			$extra         = array();

			switch ( $type ) {
				case self::ACTION_SAVE:
					if ( array_key_exists( 'enabled', $action ) ) {
						$enabled = ! empty( $action['enabled'] );
					}
					$purge = ! empty( $action['purge_old'] );
					$extra['purge_old']        = $purge;
					$extra['retention_days'] = $purge
						? max( 1, absint( $action['retention_days'] ?? Sobiforms_Form_Repository::DEFAULT_RETENTION_DAYS ) )
						: 0;
					break;

				case self::ACTION_ADMIN:
					$recipient = isset( $action['recipient_email'] )
						? Sobiforms_Form_Repository::sanitize_recipient_emails( $action['recipient_email'], true )
						: '';
					if ( false === $recipient ) {
						return false;
					}
					$extra['recipient_email']   = $recipient;
					$extra['email_subject']     = self::sanitize_email_subject( $action['email_subject'] ?? '' );
					$extra['email_body']        = self::sanitize_email_body( $action['email_body'] ?? '' );
					$extra['recipient_routing'] = self::sanitize_recipient_routing( $action['recipient_routing'] ?? null );
					break;

				case self::ACTION_CONFIRMATION:
					$field_id = sanitize_key( $action['email_field_id'] ?? '' );
					if ( ! Sobiforms_Form_Repository::is_valid_confirmation_field_id( $fields, $field_id ) ) {
						$email_fields = Sobiforms_Form_Repository::get_email_fields( $fields );
						if ( empty( $email_fields ) ) {
							$field_id = '';
						} else {
							$field_id = sanitize_key( $email_fields[0]['id'] ?? '' );
						}
					}
					$extra['email_field_id'] = $field_id;
					$extra['email_subject']  = self::sanitize_email_subject( $action['email_subject'] ?? '' );
					$extra['email_body']     = self::sanitize_email_body( $action['email_body'] ?? '' );
					break;

				case self::ACTION_WEBHOOK:
					$url_raw = isset( $action['url'] ) ? (string) $action['url'] : '';
					$url     = Sobiforms_Form_Repository::sanitize_webhook_url( $url_raw, false );
					if ( false === $url ) {
						return false;
					}
					if ( '' === $url ) {
						continue 2;
					}
					$extra['url'] = $url;
					break;
			}

			$sanitized[] = self::build_action( $type, $enabled, $extra );
		}

		if ( Sobiforms_File_Upload::form_has_file_fields( array( 'fields' => $fields ) ) ) {
			$sanitized = self::ensure_save_action_in_list( $sanitized );
		} elseif ( ! isset( $seen[ self::ACTION_SAVE ] ) ) {
			$sanitized[] = self::build_action(
				self::ACTION_SAVE,
				false,
				array(
					'retention_days' => 0,
					'purge_old'      => false,
				)
			);
			$sanitized = self::sort_actions( $sanitized );
		}

		return array(
			'actions' => self::sort_actions( $sanitized ),
		);
	}

	/**
	 * Sanitize custom email subject (plain text, max length).
	 *
	 * @param mixed $raw Raw subject.
	 * @return string
	 */
	public static function sanitize_email_subject( $raw ) {
		$subject = sanitize_text_field( (string) $raw );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $subject ) > self::EMAIL_SUBJECT_MAX ) {
			return mb_substr( $subject, 0, self::EMAIL_SUBJECT_MAX );
		}

		if ( strlen( $subject ) > self::EMAIL_SUBJECT_MAX ) {
			return substr( $subject, 0, self::EMAIL_SUBJECT_MAX );
		}

		return $subject;
	}

	/**
	 * Sanitize custom email HTML body (wp_kses_post, max length).
	 *
	 * @param mixed $raw Raw body.
	 * @return string
	 */
	public static function sanitize_email_body( $raw ) {
		$body = wp_kses_post( (string) $raw );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $body ) > self::EMAIL_BODY_MAX ) {
			return mb_substr( $body, 0, self::EMAIL_BODY_MAX );
		}

		if ( strlen( $body ) > self::EMAIL_BODY_MAX ) {
			return substr( $body, 0, self::EMAIL_BODY_MAX );
		}

		return $body;
	}

	/**
	 * Whether a hydrated form stores conditional recipient routing rules.
	 *
	 * @param array $form Hydrated form row.
	 * @return bool
	 */
	public static function form_has_recipient_routing( $form ) {
		$actions = isset( $form['submission_actions'] ) && is_array( $form['submission_actions'] )
			? $form['submission_actions']
			: self::resolve_actions_for_form( $form );

		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) || self::ACTION_ADMIN !== ( $action['type'] ?? '' ) ) {
				continue;
			}
			if ( self::action_has_recipient_routing( $action ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an admin notification action has at least one routing rule.
	 *
	 * @param array $action Action row.
	 * @return bool
	 */
	public static function action_has_recipient_routing( $action ) {
		if ( ! is_array( $action ) ) {
			return false;
		}

		$routing = $action['recipient_routing'] ?? null;
		return is_array( $routing ) && ! empty( $routing );
	}

	/**
	 * Admin notification action settings from a hydrated form (first admin action).
	 *
	 * @param array<string, mixed> $form Form row.
	 * @return array<string, mixed>|null
	 */
	public static function get_admin_action_for_form( $form ) {
		$actions = isset( $form['submission_actions'] ) && is_array( $form['submission_actions'] )
			? $form['submission_actions']
			: self::resolve_actions_for_form( $form );

		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) || self::ACTION_ADMIN !== ( $action['type'] ?? '' ) ) {
				continue;
			}
			return $action;
		}

		return null;
	}

	/**
	 * Sanitize conditional recipient routing rules for the admin notification action.
	 *
	 * Persists even when Pro is off so downgrade preserves config.
	 *
	 * @param mixed $raw Raw routing list.
	 * @return array<int, array{conditions: array, recipients: string}>
	 */
	public static function sanitize_recipient_routing( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();

		foreach ( $raw as $rule ) {
			if ( count( $out ) >= self::MAX_RECIPIENT_ROUTING_RULES ) {
				break;
			}

			if ( ! is_array( $rule ) ) {
				continue;
			}

			$conditions = self::sanitize_routing_conditions( $rule['conditions'] ?? null );
			if ( null === $conditions ) {
				continue;
			}

			$recipients = Sobiforms_Form_Repository::sanitize_recipient_emails( $rule['recipients'] ?? '', true );
			if ( false === $recipients || '' === $recipients ) {
				continue;
			}

			$out[] = array(
				'conditions' => $conditions,
				'recipients' => $recipients,
			);
		}

		return $out;
	}

	/**
	 * Sanitize a flat AND/OR condition group for recipient routing.
	 *
	 * @param mixed $conditions Raw conditions.
	 * @return array{op: string, rules: array<int, array{field: string, operator: string, value: string}>}|null
	 */
	private static function sanitize_routing_conditions( $conditions ) {
		if ( ! is_array( $conditions ) ) {
			return null;
		}

		$op = sanitize_key( (string) ( $conditions['op'] ?? 'and' ) );
		if ( ! in_array( $op, array( 'and', 'or' ), true ) ) {
			$op = 'and';
		}

		$rules = array();
		if ( ! empty( $conditions['rules'] ) && is_array( $conditions['rules'] ) ) {
			foreach ( $conditions['rules'] as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				$field    = sanitize_key( (string) ( $rule['field'] ?? '' ) );
				$operator = sanitize_key( (string) ( $rule['operator'] ?? '' ) );
				if ( '' === $field || '' === $operator ) {
					continue;
				}

				$rules[] = array(
					'field'    => $field,
					'operator' => $operator,
					'value'    => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
				);
			}
		}

		if ( empty( $rules ) ) {
			return null;
		}

		return array(
			'op'    => $op,
			'rules' => $rules,
		);
	}

	/**
	 * Map sanitized actions to legacy column values for dual-write.
	 *
	 * @param array $actions Normalized actions list.
	 * @return array<string, mixed>
	 */
	public static function sync_legacy_from_actions( $actions ) {
		$legacy = array(
			'save_submissions'            => 0,
			'retention_days'              => 0,
			'recipient_email'             => '',
			'send_confirmation_email'     => 0,
			'confirmation_email_field_id' => '',
			'webhook_enabled'             => 0,
			'webhook_url'                 => '',
		);

		foreach ( $actions as $action ) {
			$type    = $action['type'] ?? '';
			$enabled = ! empty( $action['enabled'] );

			switch ( $type ) {
				case self::ACTION_SAVE:
					if ( $enabled ) {
						$legacy['save_submissions'] = 1;
						$legacy['retention_days']   = absint( $action['retention_days'] ?? 0 );
					}
					break;

				case self::ACTION_ADMIN:
					$legacy['recipient_email'] = isset( $action['recipient_email'] )
						? (string) $action['recipient_email']
						: '';
					if ( ! $enabled ) {
						$legacy['recipient_email'] = '';
					}
					break;

				case self::ACTION_CONFIRMATION:
					$legacy['send_confirmation_email']     = $enabled ? 1 : 0;
					$legacy['confirmation_email_field_id'] = $enabled
						? sanitize_key( $action['email_field_id'] ?? '' )
						: sanitize_key( $action['email_field_id'] ?? '' );
					break;

				case self::ACTION_WEBHOOK:
					$url = isset( $action['url'] ) ? (string) $action['url'] : '';
					$url = Sobiforms_Form_Repository::sanitize_webhook_url( $url, true );
					if ( false !== $url && '' !== $url ) {
						$legacy['webhook_enabled'] = $enabled ? 1 : 0;
						$legacy['webhook_url']     = $url;
					}
					break;
			}
		}

		return $legacy;
	}

	/**
	 * Whether at least one delivery action is enabled (admin email, inbox, or webhook).
	 *
	 * Confirmation alone does not count.
	 *
	 * @param array $form Hydrated form row.
	 * @return bool
	 */
	public static function form_has_delivery_action( $form ) {
		$actions = self::resolve_actions_for_form( $form );

		foreach ( $actions as $action ) {
			if ( empty( $action['enabled'] ) ) {
				continue;
			}

			switch ( $action['type'] ?? '' ) {
				case self::ACTION_SAVE:
					return true;

				case self::ACTION_ADMIN:
					$recipient = isset( $action['recipient_email'] )
						? trim( (string) $action['recipient_email'] )
						: trim( (string) ( $form['recipient_email'] ?? '' ) );
					if ( '' !== $recipient && Sobiforms_Form_Repository::has_recipient_emails( array( 'recipient_email' => $recipient ) ) ) {
						return true;
					}
					if ( self::action_has_recipient_routing( $action )
						&& function_exists( 'sobiforms_has_feature' )
						&& sobiforms_has_feature( 'conditional_workflows' ) ) {
						return true;
					}
					break;

				case self::ACTION_WEBHOOK:
					if ( self::form_has_automation_delivery( $form ) ) {
						break;
					}
					$url = isset( $action['url'] ) ? (string) $action['url'] : (string) ( $form['webhook_url'] ?? '' );
					if ( '' !== $url && false !== Sobiforms_Form_Repository::sanitize_webhook_url( $url, true ) ) {
						return true;
					}
					break;
			}
		}

		if ( self::form_has_automation_delivery( $form ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether automations provide a delivery path (webhook connector).
	 *
	 * @param array $form Hydrated form row.
	 * @return bool
	 */
	public static function form_has_automation_delivery( $form ) {
		return class_exists( 'Sobiforms_Automations' )
			&& Sobiforms_Automations::form_has_active_automation( $form );
	}

	/**
	 * Enabled action types in fixed execution order.
	 *
	 * @param array $form Hydrated form row.
	 * @return string[]
	 */
	public static function get_enabled_types_in_order( $form ) {
		$actions = self::resolve_actions_for_form( $form );
		$by_type = array();
		foreach ( $actions as $action ) {
			$by_type[ $action['type'] ] = $action;
		}

		$enabled = array();
		foreach ( self::EXECUTION_ORDER as $type ) {
			if ( empty( $by_type[ $type ] ) || empty( $by_type[ $type ]['enabled'] ) ) {
				continue;
			}

			switch ( $type ) {
				case self::ACTION_ADMIN:
					if ( Sobiforms_Form_Repository::has_recipient_emails( $form ) ) {
						$enabled[] = $type;
						break;
					}
					if ( self::action_has_recipient_routing( $by_type[ $type ] )
						&& function_exists( 'sobiforms_has_feature' )
						&& sobiforms_has_feature( 'conditional_workflows' ) ) {
						$enabled[] = $type;
					}
					break;

				case self::ACTION_CONFIRMATION:
					if ( ! Sobiforms_Form_Repository::form_sends_confirmation( $form ) ) {
						break;
					}
					$enabled[] = $type;
					break;

				case self::ACTION_WEBHOOK:
					if ( self::form_has_automation_delivery( $form ) ) {
						break;
					}
					if ( ! Sobiforms_Form_Repository::is_webhook_active( $form ) ) {
						break;
					}
					$enabled[] = $type;
					break;

				default:
					$enabled[] = $type;
					break;
			}
		}

		return $enabled;
	}

	/**
	 * Encode actions for DB storage.
	 *
	 * @param array $actions Normalized actions list.
	 * @return string
	 */
	public static function encode_storage( $actions ) {
		return wp_json_encode(
			array(
				'actions' => self::sort_actions( $actions ),
			)
		);
	}

	/**
	 * @param string               $type    Action slug.
	 * @param bool                 $enabled Whether the action runs on submit.
	 * @param array<string, mixed> $extra   Type-specific config.
	 * @return array<string, mixed>
	 */
	private static function build_action( $type, $enabled, $extra = array() ) {
		return array_merge(
			array(
				'type'    => $type,
				'enabled' => (bool) $enabled,
			),
			$extra
		);
	}

	/**
	 * Sort actions into canonical execution order.
	 *
	 * @param array $actions Actions list.
	 * @return array
	 */
	private static function sort_actions( $actions ) {
		$order_map = array_flip( self::EXECUTION_ORDER );
		usort(
			$actions,
			static function ( $a, $b ) use ( $order_map ) {
				$ai = $order_map[ $a['type'] ?? '' ] ?? 99;
				$bi = $order_map[ $b['type'] ?? '' ] ?? 99;
				return $ai <=> $bi;
			}
		);
		return array_values( $actions );
	}

	/**
	 * @param array $actions     Actions list.
	 * @param bool  $require_all Whether all registry types must be present.
	 * @return bool
	 */
	private static function is_valid_actions_list( $actions, $require_all = true ) {
		if ( ! is_array( $actions ) ) {
			return false;
		}

		if ( empty( $actions ) ) {
			return ! $require_all;
		}

		$seen = array();
		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) ) {
				return false;
			}
			$type = isset( $action['type'] ) ? sanitize_key( $action['type'] ) : '';
			if ( ! in_array( $type, self::registry_types(), true ) || isset( $seen[ $type ] ) ) {
				return false;
			}
			$seen[ $type ] = true;
		}

		if ( $require_all ) {
			return count( $seen ) === count( self::registry_types() );
		}

		return true;
	}

	/**
	 * Drop webhook actions without a valid destination URL.
	 *
	 * @param array $actions Actions list.
	 * @return array
	 */
	private static function prune_incomplete_actions( $actions ) {
		$complete = array();

		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}

			if ( self::ACTION_WEBHOOK === ( $action['type'] ?? '' ) ) {
				$url = isset( $action['url'] ) ? (string) $action['url'] : '';
				if ( '' === $url || false === Sobiforms_Form_Repository::sanitize_webhook_url( $url, true ) ) {
					continue;
				}
			}

			$complete[] = $action;
		}

		return $complete;
	}

	/**
	 * Drop disabled non-core entries from stored JSON.
	 *
	 * Save / admin email / visitor email stay in the list when disabled so the
	 * builder can show them as Off and keep their configuration.
	 *
	 * @param array $actions Actions list.
	 * @return array
	 */
	private static function prune_inactive_actions( $actions ) {
		$keep_when_disabled = array(
			self::ACTION_SAVE,
			self::ACTION_ADMIN,
			self::ACTION_CONFIRMATION,
		);
		$active             = array();
		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}

			$type    = isset( $action['type'] ) ? sanitize_key( $action['type'] ) : '';
			$enabled = ! empty( $action['enabled'] );
			if ( ! $enabled && ! in_array( $type, $keep_when_disabled, true ) ) {
				continue;
			}

			$action['enabled'] = $enabled;
			$active[]          = $action;
		}

		return $active;
	}

	/**
	 * Ensure save action exists and is enabled when the form has file fields.
	 *
	 * @param array $actions Actions list.
	 * @return array
	 */
	private static function ensure_save_action_in_list( $actions ) {
		foreach ( $actions as &$action ) {
			if ( self::ACTION_SAVE === ( $action['type'] ?? '' ) ) {
				$action['enabled'] = true;
				unset( $action );
				return $actions;
			}
		}
		unset( $action );

		array_unshift(
			$actions,
			self::build_action(
				self::ACTION_SAVE,
				true,
				array(
					'retention_days' => 0,
					'purge_old'      => false,
				)
			)
		);

		return $actions;
	}

	/**
	 * @deprecated Use ensure_save_action_in_list().
	 * @param array $actions Actions list.
	 * @return array
	 */
	private static function force_save_action_enabled( $actions ) {
		return self::ensure_save_action_in_list( $actions );
	}
}
