<?php
/**
 * Automations engine — shared workflow runner (webhook connector v1.0).
 *
 * Core owns schema, free-tier gate, dispatch orchestration, and extension hooks.
 * Pro add-on registers condition evaluators, mapping builders, and test preview.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Automations registry, persistence, and post-submit dispatch.
 */
class Sobiforms_Automations {

	const TYPE_WEBHOOK       = 'webhook';
	const TYPE_BREVO         = 'brevo';
	const TYPE_MAILCHIMP     = 'mailchimp';
	const CRON_HOOK          = 'sobiforms_automation_dispatch';
	const STORAGE_VERSION    = 1;
	const PAYLOAD_MODE_DEFAULT  = 'default';
	const PAYLOAD_MODE_MAPPING  = 'mapping';
	const PAYLOAD_MODE_RAW_JSON = 'raw_json';
	const EPHEMERAL_PAYLOAD_TTL = 300;
	const DEDUP_TTL          = 5;

	/**
	 * Register cron handler and AJAX routes.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_dispatch' ), 10, 1 );
	}

	/**
	 * Built-in connector types (v1 — webhook only; future types via filter).
	 *
	 * @return string[]
	 */
	public static function registry_types() {
		/**
		 * Filter registered automation connector types.
		 *
		 * @param string[] $types Connector type slugs.
		 */
		$types = apply_filters( 'sobiforms_automation_types', array( self::TYPE_WEBHOOK, self::TYPE_BREVO, self::TYPE_MAILCHIMP ) );

		return array_values( array_unique( array_map( 'sanitize_key', (array) $types ) ) );
	}

	/**
	 * Decode stored JSON or return null when invalid.
	 *
	 * @param string $raw Raw DB column value.
	 * @return array{automations: array}|null
	 */
	public static function decode_storage( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['automations'] ) || ! is_array( $decoded['automations'] ) ) {
			return null;
		}

		return $decoded;
	}

	/**
	 * Encode automations for DB persistence.
	 *
	 * @param array<int, array<string, mixed>> $automations Sanitized automations.
	 * @return string
	 */
	public static function encode_storage( $automations ) {
		return wp_json_encode(
			array(
				'version'      => self::STORAGE_VERSION,
				'automations'  => array_values( $automations ),
			)
		);
	}

	/**
	 * Resolve automations for a hydrated form row.
	 *
	 * @param array $form Hydrated form row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function resolve_automations_for_form( $form ) {
		$stored = self::decode_storage( $form['automations_raw'] ?? '' );
		if ( null !== $stored ) {
			return self::prune_inactive_automations( $stored['automations'] );
		}

		$from_actions = self::migrate_from_submission_actions(
			Sobiforms_Submission_Actions::resolve_actions_for_form( $form )
		);
		if ( ! empty( $from_actions ) ) {
			return $from_actions;
		}

		return self::migrate_from_legacy_columns( $form );
	}

	/**
	 * Build automations[] from a trigger_webhook submission action.
	 *
	 * @param array<int, array<string, mixed>> $actions Resolved submission actions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function migrate_from_submission_actions( $actions ) {
		foreach ( $actions as $action ) {
			if ( Sobiforms_Submission_Actions::ACTION_WEBHOOK !== ( $action['type'] ?? '' ) ) {
				continue;
			}

			if ( empty( $action['enabled'] ) ) {
				return array();
			}

			$url = isset( $action['url'] ) ? (string) $action['url'] : '';
			$url = Sobiforms_Form_Repository::sanitize_webhook_url( $url, false );
			if ( false === $url || '' === $url ) {
				return array();
			}

			return array(
				self::build_automation(
					self::TYPE_WEBHOOK,
					true,
					array(
						'url'          => $url,
						'label'        => __( 'Webhook', 'sobi-forms' ),
						'payload_mode' => self::PAYLOAD_MODE_DEFAULT,
					)
				),
			);
		}

		return array();
	}

	/**
	 * Build automations[] from legacy webhook_enabled / webhook_url columns.
	 *
	 * @param array $row Form row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function migrate_from_legacy_columns( $row ) {
		if ( empty( $row['webhook_enabled'] ) ) {
			return array();
		}

		$url = isset( $row['webhook_url'] ) ? (string) $row['webhook_url'] : '';
		$url = Sobiforms_Form_Repository::sanitize_webhook_url( $url, false );
		if ( false === $url || '' === $url ) {
			return array();
		}

		return array(
			self::build_automation(
				self::TYPE_WEBHOOK,
				true,
				array(
					'url'          => $url,
					'label'        => __( 'Webhook', 'sobi-forms' ),
					'payload_mode' => self::PAYLOAD_MODE_DEFAULT,
				)
			),
		);
	}

	/**
	 * Sanitize builder POST payload for automations JSON.
	 *
	 * @param string|array $raw    Raw JSON string or decoded array.
	 * @param array        $fields Sanitized fields schema (placeholder validation).
	 * @return array{automations: array<int, array<string, mixed>>}|false
	 */
	public static function sanitize_automations( $raw, $fields ) {
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
		} else {
			$decoded = $raw;
		}

		if ( ! is_array( $decoded ) ) {
			return false;
		}

		$list = isset( $decoded['automations'] ) && is_array( $decoded['automations'] )
			? $decoded['automations']
			: ( isset( $decoded[0] ) ? $decoded : array() );

		$automations = array();
		$seen_ids    = array();

		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$sanitized = self::sanitize_automation_item( $item, $fields );
			if ( false === $sanitized ) {
				return false;
			}
			if ( null === $sanitized ) {
				continue;
			}

			if ( isset( $seen_ids[ $sanitized['id'] ] ) ) {
				continue;
			}

			$seen_ids[ $sanitized['id'] ] = true;
			$automations[]                = $sanitized;
		}

		$automations = self::apply_capability_gate( $automations );

		$schema = array(
			'automations' => $automations,
		);

		/**
		 * Filter sanitized automations before persistence (Pro extensions).
		 *
		 * @param array<string, mixed> $schema  Sanitized automations payload.
		 * @param array<string, mixed> $context Save context.
		 */
		$schema = Sobiforms_Pro_Extensions::sanitize_form_schema(
			$schema,
			array(
				'context' => 'automations',
				'fields'  => $fields,
			)
		);

		if ( ! isset( $schema['automations'] ) || ! is_array( $schema['automations'] ) ) {
			return false;
		}

		return array(
			'automations' => self::apply_capability_gate( $schema['automations'] ),
		);
	}

	/**
	 * Strip Pro-only config when the automations capability is off (downgrade-safe).
	 *
	 * @param array<int, array<string, mixed>> $automations Sanitized automations.
	 * @return array<int, array<string, mixed>>
	 */
	public static function apply_capability_gate( $automations ) {
		if ( ! is_array( $automations ) ) {
			return array();
		}

		if ( sobiforms_has_feature( 'automations' ) ) {
			return array_values( $automations );
		}

		$out = array();
		foreach ( $automations as $automation ) {
			if ( ! is_array( $automation ) ) {
				continue;
			}

			if ( self::TYPE_BREVO === ( $automation['type'] ?? '' ) ) {
				$brevo_item = array(
					'id'                => sanitize_key( (string) ( $automation['id'] ?? self::generate_id() ) ),
					'type'              => self::TYPE_BREVO,
					'label'             => sanitize_text_field( (string) ( $automation['label'] ?? __( 'Brevo', 'sobi-forms' ) ) ),
					'enabled'           => ! empty( $automation['enabled'] ),
					'paused'            => ! empty( $automation['paused'] ),
					'list_id'           => absint( $automation['list_id'] ?? 0 ),
					'email_field_id'    => sanitize_key( (string) ( $automation['email_field_id'] ?? '' ) ),
					'attribute_mapping' => self::sanitize_brevo_attribute_mapping( $automation['attribute_mapping'] ?? array() ),
				);
				if ( ! empty( $automation['double_opt_in'] ) ) {
					$brevo_item['double_opt_in']        = true;
					$brevo_item['doi_template_id']      = absint( $automation['doi_template_id'] ?? 0 );
					$brevo_item['doi_redirection_url']  = class_exists( 'Sobiforms_Brevo' )
						? Sobiforms_Brevo::sanitize_doi_redirection_url( $automation['doi_redirection_url'] ?? '' )
						: '';
				}
				$consent = self::sanitize_automation_consent_gate_from_stored( $automation );
				if ( ! empty( $consent ) ) {
					$brevo_item = array_merge( $brevo_item, $consent );
				}
				$out[] = $brevo_item;
				continue;
			}

			if ( self::TYPE_MAILCHIMP === ( $automation['type'] ?? '' ) ) {
				$mailchimp_item = array(
					'id'                   => sanitize_key( (string) ( $automation['id'] ?? self::generate_id() ) ),
					'type'                 => self::TYPE_MAILCHIMP,
					'label'                => sanitize_text_field( (string) ( $automation['label'] ?? __( 'Mailchimp', 'sobi-forms' ) ) ),
					'enabled'              => ! empty( $automation['enabled'] ),
					'paused'               => ! empty( $automation['paused'] ),
					'list_id'              => sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) ),
					'email_field_id'       => sanitize_key( (string) ( $automation['email_field_id'] ?? '' ) ),
					'double_opt_in'        => ! empty( $automation['double_opt_in'] ),
					'merge_field_mapping'  => self::sanitize_mailchimp_merge_field_mapping( $automation['merge_field_mapping'] ?? array() ),
				);
				$consent = self::sanitize_automation_consent_gate_from_stored( $automation );
				if ( ! empty( $consent ) ) {
					$mailchimp_item = array_merge( $mailchimp_item, $consent );
				}
				$out[] = $mailchimp_item;
				continue;
			}

			if ( self::TYPE_WEBHOOK !== ( $automation['type'] ?? '' ) ) {
				continue;
			}

			$signing_secret = self::sanitize_signing_secret( (string) ( $automation['signing_secret'] ?? '' ) );
			if ( '' === $signing_secret ) {
				$signing_secret = self::generate_signing_secret();
			}

			$out[] = array(
				'id'              => sanitize_key( (string) ( $automation['id'] ?? self::generate_id() ) ),
				'type'            => self::TYPE_WEBHOOK,
				'label'           => sanitize_text_field( (string) ( $automation['label'] ?? __( 'Webhook', 'sobi-forms' ) ) ),
				'enabled'         => ! empty( $automation['enabled'] ),
				'paused'          => ! empty( $automation['paused'] ),
				'url'             => (string) ( $automation['url'] ?? '' ),
				'payload_mode'    => self::PAYLOAD_MODE_DEFAULT,
				'signing_enabled' => true,
				'signing_secret'  => $signing_secret,
			);
		}

		return $out;
	}

	/**
	 * Whether an automation uses Pro-only configuration (conditions, mapping, headers).
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @return bool
	 */
	public static function automation_has_pro_config( $automation ) {
		if ( ! is_array( $automation ) ) {
			return false;
		}

		if ( self::PAYLOAD_MODE_MAPPING === ( $automation['payload_mode'] ?? self::PAYLOAD_MODE_DEFAULT ) ) {
			return true;
		}

		if ( self::PAYLOAD_MODE_RAW_JSON === ( $automation['payload_mode'] ?? self::PAYLOAD_MODE_DEFAULT ) ) {
			return true;
		}

		$headers = $automation['headers'] ?? null;
		if ( is_array( $headers ) && ! empty( $headers ) ) {
			return true;
		}

		$rules = $automation['conditions']['rules'] ?? null;
		if ( is_array( $rules ) && ! empty( $rules ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Dual-write first default-payload webhook automation to legacy columns.
	 *
	 * @param array<int, array<string, mixed>> $automations Sanitized automations.
	 * @return array{webhook_enabled: int, webhook_url: string}
	 */
	public static function sync_legacy_from_automations( $automations ) {
		$legacy = array(
			'webhook_enabled' => 0,
			'webhook_url'     => '',
		);

		foreach ( $automations as $automation ) {
			if ( empty( $automation['enabled'] ) || ! empty( $automation['paused'] ) ) {
				continue;
			}

			if ( self::TYPE_WEBHOOK !== ( $automation['type'] ?? '' ) ) {
				continue;
			}

			if ( self::PAYLOAD_MODE_DEFAULT !== ( $automation['payload_mode'] ?? self::PAYLOAD_MODE_DEFAULT ) ) {
				continue;
			}

			$url = Sobiforms_Form_Repository::sanitize_webhook_url( (string) ( $automation['url'] ?? '' ), true );
			if ( false !== $url && '' !== $url ) {
				$legacy['webhook_enabled'] = 1;
				$legacy['webhook_url']     = $url;
			}

			break;
		}

		return $legacy;
	}

	/**
	 * Whether the form has at least one active webhook automation.
	 *
	 * @param array $form Hydrated form row.
	 * @return bool
	 */
	public static function form_has_active_automation( $form ) {
		foreach ( self::resolve_runnable_automations( $form ) as $automation ) {
			if ( self::TYPE_BREVO === ( $automation['type'] ?? '' ) ) {
				if ( absint( $automation['list_id'] ?? 0 ) > 0 ) {
					return true;
				}
				continue;
			}

			if ( self::TYPE_MAILCHIMP === ( $automation['type'] ?? '' ) ) {
				if ( '' !== sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) ) ) {
					return true;
				}
				continue;
			}

			if ( self::TYPE_WEBHOOK === ( $automation['type'] ?? '' ) ) {
				$url = Sobiforms_Form_Repository::sanitize_webhook_url( (string) ( $automation['url'] ?? '' ), false );
				if ( false !== $url && '' !== $url ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Automations eligible for runtime dispatch (capability + enabled + not paused).
	 *
	 * @param array $form Hydrated form row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function resolve_runnable_automations( $form ) {
		$automations = self::resolve_automations_for_form( $form );
		$out         = array();

		foreach ( $automations as $automation ) {
			if ( empty( $automation['enabled'] ) || ! empty( $automation['paused'] ) ) {
				continue;
			}

			if ( ! sobiforms_has_feature( 'automations' ) ) {
				if ( self::automation_has_pro_config( $automation ) ) {
					continue;
				}
				if ( self::TYPE_BREVO === ( $automation['type'] ?? '' ) ) {
					$out[] = $automation;
					continue;
				}
				if ( self::TYPE_MAILCHIMP === ( $automation['type'] ?? '' ) ) {
					$out[] = $automation;
					continue;
				}
				if ( self::TYPE_WEBHOOK !== ( $automation['type'] ?? '' ) ) {
					continue;
				}
			}

			$out[] = $automation;
		}

		return $out;
	}

	/**
	 * Dispatch all eligible automations after a successful ham submission.
	 *
	 * @param array  $form                Form definition.
	 * @param array  $validated           Validated submission.
	 * @param int    $submission_id       Stored submission ID, or 0.
	 * @param array  $source_meta         Source page metadata.
	 * @param string $client_submit_token Client dedup token.
	 */
	public static function dispatch_for_submit( $form, $validated, $submission_id, $source_meta, $client_submit_token = '' ) {
		if ( $submission_id ) {
			self::dispatch_for_submission_row( (int) $submission_id, $form, $validated, $source_meta );
			return;
		}

		self::dispatch_ephemeral( $form, $validated, $source_meta, $client_submit_token );
	}

	/**
	 * Re-dispatch automations for an existing submission (ham, not yet dispatched per automation).
	 *
	 * @param int $submission_id Submission row ID.
	 */
	public static function maybe_dispatch_for_submission( $submission_id ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return;
		}

		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row || Sobiforms_Submission_Store::is_spam( $row ) ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( (int) $row['form_id'] );
		if ( ! $form ) {
			return;
		}

		self::dispatch_for_submission_row( $submission_id, $form, null, array() );
	}

	/**
	 * @param int        $submission_id Submission ID.
	 * @param array      $form          Form row.
	 * @param array|null $validated     Optional validated values for condition checks.
	 * @param array      $source_meta   Source metadata.
	 */
	private static function dispatch_for_submission_row( $submission_id, $form, $validated, $source_meta ) {
		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row || Sobiforms_Submission_Store::is_spam( $row ) ) {
			return;
		}

		$context = array(
			'submission_id' => $submission_id,
			'row'           => $row,
			'validated'     => $validated,
			'source_meta'   => $source_meta,
		);

		foreach ( self::resolve_runnable_automations( $form ) as $automation ) {
			$automation_id = sanitize_key( (string) ( $automation['id'] ?? '' ) );
			if ( '' === $automation_id ) {
				continue;
			}

			if ( ! self::automation_consent_gate_passes( $automation, $form, $context ) ) {
				self::log_automation_consent_skipped( $automation, $form, $context );
				continue;
			}

			$should_run = apply_filters(
				'sobiforms_automation_should_run',
				true,
				$automation,
				$form,
				$context
			);
			if ( ! $should_run ) {
				continue;
			}

			if ( Sobiforms_Submission_Store::is_automation_dispatched( $row, $automation_id ) ) {
				continue;
			}

			if ( ! Sobiforms_Submission_Store::mark_automation_dispatched( $submission_id, $automation_id ) ) {
				continue;
			}

			if ( self::should_dispatch_async( $automation, $form, $context ) ) {
				wp_schedule_single_event(
					time(),
					self::CRON_HOOK,
					array(
						array(
							'submission_id' => $submission_id,
							'automation_id' => $automation_id,
						),
					)
				);
				continue;
			}

			self::execute_automation( $automation, $form, $context );
		}
	}

	/**
	 * Ephemeral dispatch when inbox storage is off.
	 *
	 * @param array  $form                Form row.
	 * @param array  $validated           Validated submission.
	 * @param array  $source_meta         Source metadata.
	 * @param string $client_submit_token Client token.
	 */
	private static function dispatch_ephemeral( $form, $validated, $source_meta, $client_submit_token ) {
		$form_id = (int) ( $form['id'] ?? 0 );
		if ( ! $form_id ) {
			return;
		}

		$token = sanitize_text_field( (string) $client_submit_token );
		if ( '' === $token ) {
			$token = wp_generate_uuid4();
		}

		$context = array(
			'validated'   => $validated,
			'source_meta' => $source_meta,
			'ephemeral'   => true,
		);

		foreach ( self::resolve_runnable_automations( $form ) as $automation ) {
			$automation_id = sanitize_key( (string) ( $automation['id'] ?? '' ) );
			if ( '' === $automation_id ) {
				continue;
			}

			if ( ! self::automation_consent_gate_passes( $automation, $form, $context ) ) {
				self::log_automation_consent_skipped( $automation, $form, $context );
				continue;
			}

			$should_run = apply_filters(
				'sobiforms_automation_should_run',
				true,
				$automation,
				$form,
				$context
			);
			if ( ! $should_run ) {
				continue;
			}

			if ( ! self::claim_ephemeral_dedup( $form_id, $token, $automation_id ) ) {
				continue;
			}

			if ( self::should_dispatch_async( $automation, $form, $context ) ) {
				$key = 'sobiforms_automation_ephemeral_' . wp_hash( $form_id . '|' . $token . '|' . $automation_id . '|' . microtime( true ) );

				set_transient(
					$key,
					array(
						'form_id'       => $form_id,
						'automation_id' => $automation_id,
						'validated'     => $validated,
						'source_meta'   => $source_meta,
					),
					self::EPHEMERAL_PAYLOAD_TTL
				);

				wp_schedule_single_event( time(), self::CRON_HOOK, array( $key ) );
				continue;
			}

			self::execute_automation( $automation, $form, $context );
		}
	}

	/**
	 * Whether to queue this automation on WP-Cron instead of POSTing inline.
	 *
	 * Default is synchronous (false). Hosts that need fire-and-forget can filter this.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return bool
	 */
	private static function should_dispatch_async( $automation, $form, $context ) {
		/**
		 * Filter whether an automation should dispatch asynchronously via WP-Cron.
		 *
		 * @param bool                  $async      Default false (send in the submit request).
		 * @param array<string, mixed>  $automation Automation config.
		 * @param array<string, mixed>  $form       Form row.
		 * @param array<string, mixed>  $context    Runtime context.
		 */
		$async = (bool) apply_filters( 'sobiforms_automation_dispatch_async', false, $automation, $form, $context );

		if ( $async && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'Sobi Forms: automation dispatch queued on WP-Cron (async filter).' );
		}

		return $async;
	}

	/**
	 * Cron entry: structured job array or ephemeral transient key.
	 *
	 * @param array|string $arg Job descriptor.
	 */
	public static function run_scheduled_dispatch( $arg ) {
		if ( is_string( $arg ) ) {
			self::run_ephemeral_job( $arg );
			return;
		}

		if ( ! is_array( $arg ) ) {
			return;
		}

		$submission_id = absint( $arg['submission_id'] ?? 0 );
		$automation_id = sanitize_key( (string) ( $arg['automation_id'] ?? '' ) );

		if ( ! $submission_id || '' === $automation_id ) {
			return;
		}

		self::run_submission_job( $submission_id, $automation_id );
	}

	/**
	 * @param int    $submission_id Submission ID.
	 * @param string $automation_id Automation ID.
	 */
	private static function run_submission_job( $submission_id, $automation_id ) {
		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row || Sobiforms_Submission_Store::is_spam( $row ) ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( (int) $row['form_id'] );
		if ( ! $form ) {
			return;
		}

		$automation = self::find_automation_by_id( $form, $automation_id );
		if ( null === $automation ) {
			return;
		}

		self::execute_automation( $automation, $form, array(
			'submission_id' => $submission_id,
			'row'           => $row,
		) );
	}

	/**
	 * @param string $key Ephemeral transient key.
	 */
	private static function run_ephemeral_job( $key ) {
		$key = sanitize_text_field( $key );
		$job = get_transient( $key );

		if ( ! is_array( $job ) ) {
			delete_transient( $key );
			return;
		}

		$form_id       = absint( $job['form_id'] ?? 0 );
		$automation_id = sanitize_key( (string) ( $job['automation_id'] ?? '' ) );

		delete_transient( $key );

		if ( ! $form_id || '' === $automation_id ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( $form_id );
		if ( ! $form ) {
			return;
		}

		$automation = self::find_automation_by_id( $form, $automation_id );
		if ( null === $automation ) {
			return;
		}

		self::execute_automation(
			$automation,
			$form,
			array(
				'validated'   => is_array( $job['validated'] ?? null ) ? $job['validated'] : array(),
				'source_meta' => is_array( $job['source_meta'] ?? null ) ? $job['source_meta'] : array(),
				'ephemeral'   => true,
			)
		);
	}

	/**
	 * Execute a single automation connector.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 */
	private static function execute_automation( $automation, $form, $context ) {
		$type = sanitize_key( (string) ( $automation['type'] ?? '' ) );

		/**
		 * Run an automation connector.
		 *
		 * @param bool|null             $handled   Return true when handled.
		 * @param array<string, mixed>  $automation Automation config.
		 * @param array<string, mixed>  $form       Form row.
		 * @param array<string, mixed>  $context    Runtime context.
		 */
		$handled = apply_filters( 'sobiforms_automation_run', null, $automation, $form, $context );
		if ( true === $handled ) {
			return;
		}

		if ( self::TYPE_WEBHOOK === $type ) {
			self::run_webhook_automation( $automation, $form, $context );
		}
	}

	/**
	 * Default webhook connector — uses shared payload builder from Sobiforms_Webhooks.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 */
	private static function run_webhook_automation( $automation, $form, $context ) {
		$url = self::resolve_url( $automation, $form, $context );
		if ( '' === $url || false === Sobiforms_Form_Repository::sanitize_webhook_url( $url, true ) ) {
			return;
		}

		$payload = self::build_payload( $automation, $form, $context );
		$headers = self::resolve_headers( $automation, $form, $context );

		$log_context = array(
			'form_id'       => (int) ( $form['id'] ?? 0 ),
			'submission_id' => isset( $context['submission_id'] ) ? absint( $context['submission_id'] ) : 0,
			'automation_id' => sanitize_key( (string) ( $automation['id'] ?? '' ) ),
		);

		$result = Sobiforms_Webhooks::send_automation_payload(
			$url,
			$payload,
			$headers,
			$log_context,
			self::signing_config_for_automation( $automation )
		);

		if ( ! $result['ok'] && ! empty( $log_context['submission_id'] ) && ! empty( $log_context['automation_id'] ) ) {
			Sobiforms_Submission_Store::clear_automation_dispatched(
				(int) $log_context['submission_id'],
				(string) $log_context['automation_id']
			);
		}
	}

	/**
	 * Resolve destination URL with optional placeholders.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return string
	 */
	public static function resolve_url( $automation, $form, $context ) {
		$url = (string) ( $automation['url'] ?? '' );

		/**
		 * Filter resolved automation URL.
		 *
		 * @param string               $url        Resolved URL.
		 * @param array<string, mixed> $automation Automation config.
		 * @param array<string, mixed> $form       Form row.
		 * @param array<string, mixed> $context    Runtime context.
		 */
		return (string) apply_filters( 'sobiforms_automation_resolve_url', $url, $automation, $form, $context );
	}

	/**
	 * Resolve HTTP headers for webhook automations.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return array<string, string>
	 */
	public static function resolve_headers( $automation, $form, $context ) {
		$headers = array();

		if ( self::PAYLOAD_MODE_DEFAULT === ( $automation['payload_mode'] ?? self::PAYLOAD_MODE_DEFAULT ) ) {
			$headers['Content-Type'] = 'application/json; charset=utf-8';
		}

		/**
		 * Filter resolved automation HTTP headers.
		 *
		 * @param array<string, string> $headers    Header map.
		 * @param array<string, mixed>  $automation Automation config.
		 * @param array<string, mixed>  $form       Form row.
		 * @param array<string, mixed>  $context    Runtime context.
		 */
		return (array) apply_filters( 'sobiforms_automation_resolve_headers', $headers, $automation, $form, $context );
	}

	/**
	 * Build outbound payload for an automation.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return array<string, mixed>
	 */
	public static function build_payload( $automation, $form, $context ) {
		$payload = array();

		if ( self::TYPE_WEBHOOK === ( $automation['type'] ?? '' ) ) {
			if ( ! empty( $context['ephemeral'] ) ) {
				$validated   = is_array( $context['validated'] ?? null ) ? $context['validated'] : array();
				$source_meta = is_array( $context['source_meta'] ?? null ) ? $context['source_meta'] : array();
				$payload     = Sobiforms_Webhooks::build_ephemeral_payload_public( $form, $validated, $source_meta );
			} elseif ( ! empty( $context['row'] ) && is_array( $context['row'] ) ) {
				$payload = Sobiforms_Webhooks::build_submission_payload_public( $form, $context['row'] );
			}
		}

		/**
		 * Filter built automation payload.
		 *
		 * @param array<string, mixed> $payload    Outbound payload.
		 * @param array<string, mixed> $automation Automation config.
		 * @param array<string, mixed> $form       Form row.
		 * @param array<string, mixed> $context    Runtime context.
		 */
		return (array) apply_filters( 'sobiforms_automation_build_payload', $payload, $automation, $form, $context );
	}

	/**
	 * @param array $form Hydrated form row.
	 * @param string $automation_id Automation ID.
	 * @return array<string, mixed>|null
	 */
	private static function find_automation_by_id( $form, $automation_id ) {
		foreach ( self::resolve_automations_for_form( $form ) as $automation ) {
			if ( sanitize_key( (string) ( $automation['id'] ?? '' ) ) === $automation_id ) {
				return $automation;
			}
		}

		return null;
	}

	/**
	 * @param string $type    Connector type.
	 * @param bool   $enabled Whether enabled.
	 * @param array  $extra   Extra keys.
	 * @return array<string, mixed>
	 */
	public static function build_automation( $type, $enabled, $extra = array() ) {
		$automation = array_merge(
			array(
				'id'           => self::generate_id(),
				'type'         => sanitize_key( $type ),
				'label'        => '',
				'enabled'      => (bool) $enabled,
				'paused'       => false,
				'url'          => '',
				'payload_mode' => self::PAYLOAD_MODE_DEFAULT,
			),
			$extra
		);

		if ( '' === $automation['label'] ) {
			$automation['label'] = __( 'Webhook', 'sobi-forms' );
		}

		return $automation;
	}

	/**
	 * @return string
	 */
	public static function generate_id() {
		return sanitize_key( str_replace( '-', '', wp_generate_uuid4() ) );
	}

	/**
	 * @param array<string, mixed> $item   Raw automation item.
	 * @param array                $fields Fields schema.
	 * @return array<string, mixed>|null|false
	 */
	private static function sanitize_brevo_automation_item( $item, $fields ) {
		$list_id = absint( $item['list_id'] ?? 0 );
		if ( $list_id <= 0 ) {
			return null;
		}

		$id = sanitize_key( (string) ( $item['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = self::generate_id();
		}

		$email_field_id = sanitize_key( (string) ( $item['email_field_id'] ?? '' ) );
		$email_fields   = self::email_field_ids_from_schema( $fields );

		if ( ! empty( $email_fields ) && ( '' === $email_field_id || ! in_array( $email_field_id, $email_fields, true ) ) ) {
			return false;
		}

		$double_opt_in = ! empty( $item['double_opt_in'] );
		$item_out      = array(
			'id'                => $id,
			'type'              => self::TYPE_BREVO,
			'label'             => sanitize_text_field( (string) ( $item['label'] ?? __( 'Brevo', 'sobi-forms' ) ) ),
			'enabled'           => ! empty( $item['enabled'] ),
			'paused'            => ! empty( $item['paused'] ),
			'list_id'           => $list_id,
			'email_field_id'    => $email_field_id,
			'attribute_mapping' => self::sanitize_brevo_attribute_mapping( $item['attribute_mapping'] ?? array() ),
			'conditions'        => self::sanitize_conditions( $item['conditions'] ?? null ),
		);

		if ( $double_opt_in ) {
			$doi_template_id     = absint( $item['doi_template_id'] ?? 0 );
			$doi_redirection_url = class_exists( 'Sobiforms_Brevo' )
				? Sobiforms_Brevo::sanitize_doi_redirection_url( $item['doi_redirection_url'] ?? '' )
				: '';

			if ( $doi_template_id <= 0 || '' === $doi_redirection_url ) {
				return false;
			}

			$item_out['double_opt_in']        = true;
			$item_out['doi_template_id']      = $doi_template_id;
			$item_out['doi_redirection_url']  = $doi_redirection_url;
		}

		$consent = self::sanitize_automation_consent_gate( $item, $fields );
		if ( ! empty( $consent ) ) {
			$item_out = array_merge( $item_out, $consent );
		}

		return $item_out;
	}

	/**
	 * @param mixed $mapping Attribute mapping rows.
	 * @return array<int, array{attribute: string, field_id: string}>
	 */
	private static function sanitize_brevo_attribute_mapping( $mapping ) {
		if ( ! is_array( $mapping ) ) {
			return array();
		}

		$out = array();
		foreach ( $mapping as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$attribute = sanitize_text_field( (string) ( $row['attribute'] ?? '' ) );
			$field_id  = sanitize_key( (string) ( $row['field_id'] ?? '' ) );
			if ( '' === $attribute || '' === $field_id ) {
				continue;
			}

			if ( class_exists( 'Sobiforms_Brevo' ) && ! Sobiforms_Brevo::is_mappable_contact_attribute( $attribute ) ) {
				continue;
			}

			$out[] = array(
				'attribute' => $attribute,
				'field_id'  => $field_id,
			);
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $item   Raw automation item.
	 * @param array                $fields Fields schema.
	 * @return array<string, mixed>|null|false
	 */
	private static function sanitize_mailchimp_automation_item( $item, $fields ) {
		$list_id = sanitize_text_field( (string) ( $item['list_id'] ?? '' ) );
		if ( '' === $list_id ) {
			return null;
		}

		$id = sanitize_key( (string) ( $item['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = self::generate_id();
		}

		$email_field_id = sanitize_key( (string) ( $item['email_field_id'] ?? '' ) );
		$email_fields   = self::email_field_ids_from_schema( $fields );

		if ( ! empty( $email_fields ) && ( '' === $email_field_id || ! in_array( $email_field_id, $email_fields, true ) ) ) {
			return false;
		}

		$item_out = array(
			'id'                  => $id,
			'type'                => self::TYPE_MAILCHIMP,
			'label'               => sanitize_text_field( (string) ( $item['label'] ?? __( 'Mailchimp', 'sobi-forms' ) ) ),
			'enabled'             => ! empty( $item['enabled'] ),
			'paused'              => ! empty( $item['paused'] ),
			'list_id'             => $list_id,
			'email_field_id'      => $email_field_id,
			'double_opt_in'       => ! empty( $item['double_opt_in'] ),
			'merge_field_mapping' => self::sanitize_mailchimp_merge_field_mapping( $item['merge_field_mapping'] ?? array() ),
			'conditions'          => self::sanitize_conditions( $item['conditions'] ?? null ),
		);

		$consent = self::sanitize_automation_consent_gate( $item, $fields );
		if ( ! empty( $consent ) ) {
			$item_out = array_merge( $item_out, $consent );
		}

		return $item_out;
	}

	/**
	 * @param mixed $mapping Merge field mapping rows.
	 * @return array<int, array{merge_tag: string, field_id: string}>
	 */
	private static function sanitize_mailchimp_merge_field_mapping( $mapping ) {
		if ( ! is_array( $mapping ) ) {
			return array();
		}

		$out = array();
		foreach ( $mapping as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$merge_tag = sanitize_text_field( (string) ( $row['merge_tag'] ?? '' ) );
			$field_id  = sanitize_key( (string) ( $row['field_id'] ?? '' ) );
			if ( '' === $merge_tag || '' === $field_id ) {
				continue;
			}

			if ( class_exists( 'Sobiforms_Mailchimp' ) && ! Sobiforms_Mailchimp::is_mappable_merge_field( $merge_tag ) ) {
				continue;
			}

			$out[] = array(
				'merge_tag' => strtoupper( $merge_tag ),
				'field_id'  => $field_id,
			);
		}

		return $out;
	}

	/**
	 * @param array $fields Form fields schema.
	 * @return string[]
	 */
	private static function email_field_ids_from_schema( $fields ) {
		$ids = array();
		if ( ! is_array( $fields ) ) {
			return $ids;
		}

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( 'email' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' !== $field_id ) {
				$ids[] = $field_id;
			}
		}

		return $ids;
	}

	/**
	 * @param array<string, mixed> $item   Raw automation item.
	 * @param array                $fields Fields schema.
	 * @return array<string, mixed>|null|false Null when skipped, false when invalid.
	 */
	private static function sanitize_automation_item( $item, $fields ) {
		$type = sanitize_key( (string) ( $item['type'] ?? self::TYPE_WEBHOOK ) );
		if ( ! in_array( $type, self::registry_types(), true ) ) {
			return null;
		}

		if ( self::TYPE_BREVO === $type ) {
			return self::sanitize_brevo_automation_item( $item, $fields );
		}

		if ( self::TYPE_MAILCHIMP === $type ) {
			return self::sanitize_mailchimp_automation_item( $item, $fields );
		}

		if ( self::TYPE_WEBHOOK !== $type ) {
			return null;
		}

		$url = Sobiforms_Form_Repository::sanitize_webhook_url( (string) ( $item['url'] ?? '' ), false );
		if ( false === $url || '' === $url ) {
			return null;
		}

		$id = sanitize_key( (string) ( $item['id'] ?? '' ) );
		if ( '' === $id ) {
			$id = self::generate_id();
		}

		$payload_mode = sanitize_key( (string) ( $item['payload_mode'] ?? self::PAYLOAD_MODE_DEFAULT ) );
		if ( ! in_array( $payload_mode, array( self::PAYLOAD_MODE_DEFAULT, self::PAYLOAD_MODE_MAPPING, self::PAYLOAD_MODE_RAW_JSON ), true ) ) {
			$payload_mode = self::PAYLOAD_MODE_DEFAULT;
		}

		$payload_template = '';
		if ( self::PAYLOAD_MODE_RAW_JSON === $payload_mode ) {
			if ( ! class_exists( 'Sobiforms_Pro_Automation_Payload_Template' ) ) {
				$payload_mode = self::PAYLOAD_MODE_DEFAULT;
			} else {
				$payload_template = self::sanitize_payload_template( $item['payload_template'] ?? '' );
				if ( '' === $payload_template || ! Sobiforms_Pro_Automation_Payload_Template::is_valid_template( $payload_template ) ) {
					return false;
				}
			}
		}

		$signing_secret = self::sanitize_signing_secret( (string) ( $item['signing_secret'] ?? '' ) );
		if ( '' === $signing_secret ) {
			$signing_secret = self::generate_signing_secret();
		}

		return array(
			'id'              => $id,
			'type'            => $type,
			'label'           => sanitize_text_field( (string) ( $item['label'] ?? __( 'Webhook', 'sobi-forms' ) ) ),
			'enabled'         => ! empty( $item['enabled'] ),
			'paused'          => ! empty( $item['paused'] ),
			'url'             => $url,
			'payload_mode'     => $payload_mode,
			'mapping'          => self::sanitize_mapping_rows( $item['mapping'] ?? array() ),
			'payload_template' => $payload_template,
			'headers'          => self::sanitize_header_rows( $item['headers'] ?? array() ),
			'conditions'      => self::sanitize_conditions( $item['conditions'] ?? null ),
			'signing_enabled' => true,
			'signing_secret'  => $signing_secret,
		);
	}

	/**
	 * @param mixed $template Raw JSON template.
	 * @return string
	 */
	private static function sanitize_payload_template( $template ) {
		return sanitize_textarea_field( (string) $template );
	}

	/**
	 * @param mixed $mapping Mapping rows.
	 * @return array<int, array{key: string, value: string}>
	 */
	private static function sanitize_mapping_rows( $mapping ) {
		if ( ! is_array( $mapping ) ) {
			return array();
		}

		$out = array();
		foreach ( $mapping as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$key = sanitize_text_field( (string) ( $row['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}

			$out[] = array(
				'key'   => $key,
				'value' => sanitize_text_field( (string) ( $row['value'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * @param mixed $headers Header rows.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function sanitize_header_rows( $headers ) {
		if ( ! is_array( $headers ) ) {
			return array();
		}

		$out = array();
		foreach ( $headers as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}

			$out[] = array(
				'name'  => $name,
				'value' => sanitize_text_field( (string) ( $row['value'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * @param mixed $conditions Condition group.
	 * @return array<string, mixed>|null
	 */
	private static function sanitize_conditions( $conditions ) {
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

				$rules[] = array(
					'field'    => sanitize_key( (string) ( $rule['field'] ?? '' ) ),
					'operator' => sanitize_key( (string) ( $rule['operator'] ?? '' ) ),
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
	 * Drop disabled automations with empty URLs from runtime lists.
	 *
	 * @param array<int, array<string, mixed>> $automations Automations list.
	 * @return array<int, array<string, mixed>>
	 */
	private static function prune_inactive_automations( $automations ) {
		$out = array();

		foreach ( (array) $automations as $automation ) {
			if ( ! is_array( $automation ) ) {
				continue;
			}

			if ( empty( $automation['enabled'] ) ) {
				continue;
			}

			$type = sanitize_key( (string) ( $automation['type'] ?? self::TYPE_WEBHOOK ) );

			if ( self::TYPE_BREVO === $type ) {
				$list_id = absint( $automation['list_id'] ?? 0 );
				if ( $list_id <= 0 ) {
					continue;
				}
				$out[] = $automation;
				continue;
			}

			if ( self::TYPE_MAILCHIMP === $type ) {
				$list_id = sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) );
				if ( '' === $list_id ) {
					continue;
				}
				$out[] = $automation;
				continue;
			}

			$url = Sobiforms_Form_Repository::sanitize_webhook_url( (string) ( $automation['url'] ?? '' ), false );
			if ( false === $url || '' === $url ) {
				continue;
			}

			$automation['url'] = $url;
			$out[]             = $automation;
		}

		return $out;
	}

	/**
	 * Human-readable labels for active automations on a form (settings overview).
	 *
	 * @param array $form Hydrated form row.
	 * @return string[]
	 */
	public static function get_active_automation_labels( $form ) {
		$labels = array();

		foreach ( self::resolve_runnable_automations( $form ) as $automation ) {
			$label = trim( (string) ( $automation['label'] ?? '' ) );
			if ( '' === $label ) {
				$type  = (string) ( $automation['type'] ?? '' );
				$label = self::TYPE_BREVO === $type
					? __( 'Brevo', 'sobi-forms' )
					: ( self::TYPE_MAILCHIMP === $type ? __( 'Mailchimp', 'sobi-forms' ) : __( 'Webhook', 'sobi-forms' ) );
			}
			$labels[] = $label;
		}

		return $labels;
	}

	/**
	 * Logs table URL tooltip — automation label when matched.
	 *
	 * @param array  $form Hydrated form row.
	 * @param string $url  Destination URL from log row.
	 * @return string
	 */
	public static function format_log_url_title( $form, $url ) {
		$url = (string) $url;

		if ( class_exists( 'Sobiforms_Brevo' ) && Sobiforms_Brevo::LOG_DESTINATION === $url ) {
			foreach ( self::resolve_automations_for_form( $form ) as $automation ) {
				if ( self::TYPE_BREVO !== ( $automation['type'] ?? '' ) ) {
					continue;
				}
				$label   = trim( (string) ( $automation['label'] ?? __( 'Brevo', 'sobi-forms' ) ) );
				$list_id = absint( $automation['list_id'] ?? 0 );
				if ( $list_id > 0 ) {
					/* translators: 1: automation label, 2: Brevo list ID */
					return sprintf( __( 'Brevo — %1$s (#%2$d)', 'sobi-forms' ), $label, $list_id );
				}
			}

			return __( 'Brevo', 'sobi-forms' );
		}

		if ( class_exists( 'Sobiforms_Mailchimp' )
			&& false !== strpos( $url, 'api.mailchimp.com/3.0/lists/' )
			&& false !== strpos( $url, '/members/' )
		) {
			$list_id_from_url = '';
			if ( preg_match( '#/lists/([^/]+)/members/#', $url, $matches ) ) {
				$list_id_from_url = sanitize_text_field( rawurldecode( (string) $matches[1] ) );
			}

			foreach ( self::resolve_automations_for_form( $form ) as $automation ) {
				if ( self::TYPE_MAILCHIMP !== ( $automation['type'] ?? '' ) ) {
					continue;
				}
				$label   = trim( (string) ( $automation['label'] ?? __( 'Mailchimp', 'sobi-forms' ) ) );
				$list_id = sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) );
				if ( '' !== $list_id && ( '' === $list_id_from_url || $list_id === $list_id_from_url ) ) {
					/* translators: 1: automation label, 2: Mailchimp audience ID */
					return sprintf( __( 'Mailchimp — %1$s (#%2$s)', 'sobi-forms' ), $label, $list_id );
				}
			}

			return __( 'Mailchimp', 'sobi-forms' );
		}

		foreach ( self::resolve_automations_for_form( $form ) as $automation ) {
			$automation_url = (string) ( $automation['url'] ?? '' );
			if ( $automation_url !== $url ) {
				continue;
			}

			$label = trim( (string) ( $automation['label'] ?? '' ) );
			if ( '' !== $label ) {
				/* translators: 1: automation label, 2: destination URL */
				return sprintf( __( '%1$s — %2$s', 'sobi-forms' ), $label, $url );
			}
		}

		return $url;
	}

	/**
	 * Generate a random signing secret for webhook HMAC.
	 *
	 * @return string
	 */
	public static function generate_signing_secret() {
		return wp_generate_password( 32, false, false );
	}

	/**
	 * Sanitize stored signing secret (alphanumeric, min length enforced on save).
	 *
	 * @param string $secret Raw secret.
	 * @return string
	 */
	public static function sanitize_signing_secret( $secret ) {
		$secret = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $secret );

		return substr( $secret, 0, 128 );
	}

	/**
	 * Signing config for outbound webhook requests, or null when disabled.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @return array{enabled:bool,secret:string}|null
	 */
	public static function signing_config_for_automation( $automation ) {
		$secret = self::sanitize_signing_secret( (string) ( $automation['signing_secret'] ?? '' ) );
		if ( '' === $secret ) {
			return null;
		}

		return array(
			'enabled' => true,
			'secret'  => $secret,
		);
	}

	/**
	 * Build runtime context for Pro "Run test" automation pings.
	 *
	 * Populates sample field values so mapping placeholders and Zapier/Make schema
	 * detection receive realistic non-empty data.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized form fields schema.
	 * @return array<string, mixed>
	 */
	public static function build_test_context( $fields ) {
		$validated = self::build_test_validated_values( $fields );

		$context = array(
			'test'          => true,
			'ephemeral'     => true,
			'submission_id' => 12345,
			'validated'     => array( 'values' => $validated ),
			'source_meta'   => array(
				'source_path'  => '/sample-page/',
				'source_title' => __( 'Sample page', 'sobi-forms' ),
			),
		);

		/**
		 * Filter automation test runtime context (dummy values for Run test).
		 *
		 * @param array<string, mixed>             $context Test context.
		 * @param array<int, array<string, mixed>> $fields  Form fields schema.
		 */
		return apply_filters( 'sobiforms_automation_test_context', $context, $fields );
	}

	/**
	 * Sample submission values keyed by field id (matches validate_submission shape).
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized form fields schema.
	 * @return array<string, array<string, mixed>>
	 */
	public static function build_test_validated_values( $fields ) {
		$values = array();

		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			$type     = sanitize_key( (string) ( $field['type'] ?? 'text' ) );

			if ( '' === $field_id || Sobiforms_Form_Repository::is_layout_field( $type ) ) {
				continue;
			}

			$sample = self::sample_value_for_field( $field );
			if ( null === $sample ) {
				continue;
			}

			$values[ $field_id ] = array(
				'label' => Sobiforms_Form_Repository::submission_field_label( $field ),
				'type'  => $type,
				'value' => $sample,
			);
		}

		return $values;
	}

	/**
	 * @param array<string, mixed> $field Sanitized field row.
	 * @return mixed|null Sample value, or null to omit field from test payload.
	 */
	private static function sample_value_for_field( $field ) {
		$type  = sanitize_key( (string) ( $field['type'] ?? 'text' ) );
		$label = trim( Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $field['label'] ?? '' ) ) );
		if ( '' === $label ) {
			$label = __( 'Sample field', 'sobi-forms' );
		}

		switch ( $type ) {
			case 'email':
				return 'test@example.com';
			case 'phone':
				return '+33123456789';
			case 'url':
				return 'https://example.com';
			case 'number':
				return '42';
			case 'date':
				return gmdate( 'Y-m-d' );
			case 'textarea':
				/* translators: %s: field label */
				return sprintf( __( 'Sample text for %s', 'sobi-forms' ), $label );
			case 'select':
			case 'radio':
				return self::first_field_option( $field, 'Option 1' );
			case 'checkbox':
				return self::sample_checkbox_values( $field );
			case 'file':
				return 'sample.pdf';
			case 'text':
			default:
				/* translators: %s: field label */
				return sprintf( __( 'Sample text for %s', 'sobi-forms' ), $label );
		}
	}

	/**
	 * Sample checked options for multi-checkbox test payloads.
	 *
	 * Includes every per-option required choice (minimum valid submission). Falls back
	 * to the first non-empty option when none are individually required.
	 *
	 * @param array<string, mixed> $field Sanitized field row.
	 * @return array<int, string>
	 */
	private static function sample_checkbox_values( $field ) {
		$field   = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		if ( empty( $options ) ) {
			return array( 'Option 1' );
		}

		$selected         = array();
		$uses_option_flags = count( $options ) >= 2
			&& Sobiforms_Form_Repository::field_has_checkbox_option_required( $field );

		if ( $uses_option_flags ) {
			foreach ( $options as $index => $option ) {
				if ( ! Sobiforms_Form_Repository::checkbox_option_is_required( $field, (int) $index ) ) {
					continue;
				}

				$plain = trim( Sobiforms_Form_Repository::strip_linked_text_plain( (string) $option ) );
				if ( '' !== $plain && ! in_array( $plain, $selected, true ) ) {
					$selected[] = $plain;
				}
			}
		}

		if ( ! empty( $selected ) ) {
			return $selected;
		}

		return array( self::first_field_option( $field, 'Option 1' ) );
	}

	/**
	 * @param array<string, mixed> $field   Field row.
	 * @param string               $fallback Fallback when options empty.
	 * @return string
	 */
	private static function first_field_option( $field, $fallback ) {
		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		foreach ( $options as $option ) {
			$plain = trim( Sobiforms_Form_Repository::strip_linked_text_plain( (string) $option ) );
			if ( '' !== $plain ) {
				return $plain;
			}
		}

		return $fallback;
	}

	/**
	 * @param int    $form_id       Form ID.
	 * @param string $token         Client token.
	 * @param string $automation_id Automation ID.
	 * @return bool
	 */
	private static function claim_ephemeral_dedup( $form_id, $token, $automation_id ) {
		$key = 'sobiforms_automation_dedup_' . md5( $form_id . '|' . $token . '|' . $automation_id );

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, self::DEDUP_TTL );

		return true;
	}

	/**
	 * Whether a Brevo/Mailchimp automation should run for this submission (consent gate).
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return bool
	 */
	public static function automation_consent_gate_passes( $automation, $form, $context ) {
		$type = sanitize_key( (string) ( $automation['type'] ?? '' ) );
		if ( self::TYPE_BREVO !== $type && self::TYPE_MAILCHIMP !== $type ) {
			return true;
		}

		$consent_field_id = sanitize_key( (string) ( $automation['consent_field_id'] ?? '' ) );
		if ( '' === $consent_field_id ) {
			return true;
		}

		$consent_option_label = sanitize_text_field( (string) ( $automation['consent_option_label'] ?? '' ) );

		return self::consent_checkbox_checked( $form, $context, $consent_field_id, $consent_option_label );
	}

	/**
	 * Whether the configured consent checkbox target is checked on this submission.
	 *
	 * @param array<string, mixed> $form                 Form row.
	 * @param array<string, mixed> $context              Runtime context.
	 * @param string               $consent_field_id     Checkbox field id.
	 * @param string               $consent_option_label Plain option label for multi-checkbox groups.
	 * @return bool
	 */
	public static function consent_checkbox_checked( $form, $context, $consent_field_id, $consent_option_label = '' ) {
		$consent_field_id = sanitize_key( (string) $consent_field_id );
		if ( '' === $consent_field_id ) {
			return true;
		}

		$field = Sobiforms_Form_Repository::get_field_by_id( $form, $consent_field_id );
		if ( null === $field || 'checkbox' !== sanitize_key( (string) ( $field['type'] ?? '' ) ) ) {
			return false;
		}

		$field    = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
		$selected = self::consent_submission_checkbox_values( $consent_field_id, $context );
		$options  = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		if ( count( $options ) >= 2 ) {
			$target = Sobiforms_Form_Repository::strip_linked_text_plain( (string) $consent_option_label );
			if ( '' === $target ) {
				return false;
			}

			foreach ( $selected as $label ) {
				if ( $label === $target ) {
					return true;
				}
			}

			return false;
		}

		return ! empty( $selected );
	}

	/**
	 * @param string               $field_id Checkbox field id.
	 * @param array<string, mixed> $context  Runtime context.
	 * @return array<int, string>
	 */
	private static function consent_submission_checkbox_values( $field_id, $context ) {
		$values = array();
		if ( isset( $context['validated']['values'] ) && is_array( $context['validated']['values'] ) ) {
			$values = $context['validated']['values'];
		} elseif ( isset( $context['row']['values'] ) && is_array( $context['row']['values'] ) ) {
			$values = $context['row']['values'];
		}

		if ( ! isset( $values[ $field_id ] ) ) {
			return array();
		}

		$entry = $values[ $field_id ];
		$raw   = is_array( $entry ) ? ( $entry['value'] ?? '' ) : $entry;

		if ( is_array( $raw ) ) {
			$out = array();
			foreach ( $raw as $part ) {
				$part = sanitize_text_field( (string) $part );
				if ( '' !== $part ) {
					$out[] = $part;
				}
			}

			return $out;
		}

		if ( is_scalar( $raw ) && '' !== trim( (string) $raw ) ) {
			return array( sanitize_text_field( (string) $raw ) );
		}

		return array();
	}

	/**
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 */
	private static function log_automation_consent_skipped( $automation, $form, $context ) {
		if ( ! self::consent_gate_skip_should_log( $automation, $form ) ) {
			return;
		}

		$message = self::consent_skip_message_field_missing();

		$log_context = array(
			'form_id'       => (int) ( $form['id'] ?? 0 ),
			'submission_id' => isset( $context['submission_id'] ) ? absint( $context['submission_id'] ) : 0,
			'automation_id' => sanitize_key( (string) ( $automation['id'] ?? '' ) ),
		);

		if ( self::TYPE_BREVO === ( $automation['type'] ?? '' ) && class_exists( 'Sobiforms_Brevo' ) ) {
			$log_context['list_id'] = absint( $automation['list_id'] ?? 0 );
			Sobiforms_Brevo::log_consent_skipped( $log_context, $message );
			return;
		}

		if ( self::TYPE_MAILCHIMP === ( $automation['type'] ?? '' ) && class_exists( 'Sobiforms_Mailchimp' ) ) {
			$log_context['list_id'] = sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) );
			$log_context['email']   = '';
			Sobiforms_Mailchimp::log_consent_skipped( $log_context, $message );
		}
	}

	/**
	 * Whether a consent-gate block should write to Brevo/Mailchimp Logs.
	 *
	 * Unchecked consent is expected — only stale/misconfigured gates are logged.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @return bool
	 */
	public static function consent_gate_skip_should_log( $automation, $form ) {
		$consent_field_id = sanitize_key( (string) ( $automation['consent_field_id'] ?? '' ) );
		if ( '' === $consent_field_id ) {
			return false;
		}

		$field = Sobiforms_Form_Repository::get_field_by_id( $form, $consent_field_id );
		if ( null === $field || 'checkbox' !== sanitize_key( (string) ( $field['type'] ?? '' ) ) ) {
			return true;
		}

		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
		if ( count( $options ) >= 2 && '' === sanitize_text_field( (string) ( $automation['consent_option_label'] ?? '' ) ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether a log row is a legacy consent-unchecked skip (hidden from Logs UI).
	 *
	 * @param array<string, mixed> $row Log row.
	 * @return bool
	 */
	public static function is_consent_unchecked_skip_log( $row ) {
		if ( ! class_exists( 'Sobiforms_Webhook_Log' ) ) {
			return false;
		}

		if ( Sobiforms_Webhook_Log::STATUS_SKIPPED !== sanitize_key( (string) ( $row['status'] ?? '' ) ) ) {
			return false;
		}

		$message = trim( (string) ( $row['error_message'] ?? '' ) );
		if ( '' === $message ) {
			return false;
		}

		if ( self::consent_skip_message_unchecked() === $message ) {
			return true;
		}

		return false !== strpos( $message, 'Consent checkbox not checked' );
	}

	/**
	 * Skip log copy when the consent checkbox is unchecked.
	 *
	 * @return string
	 */
	public static function consent_skip_message_unchecked() {
		/**
		 * Filter the skipped-log message when a CRM consent gate blocks delivery.
		 *
		 * @param string $message Default message.
		 */
		return (string) apply_filters(
			'sobiforms_automation_consent_skip_message',
			__( 'Skipped: Consent checkbox not checked.', 'sobi-forms' )
		);
	}

	/**
	 * Skip log copy when the configured consent field no longer exists on the form.
	 *
	 * @return string
	 */
	public static function consent_skip_message_field_missing() {
		/**
		 * Filter the skipped-log message when a CRM consent field id is stale.
		 *
		 * @param string $message Default message.
		 */
		return (string) apply_filters(
			'sobiforms_automation_consent_field_missing_message',
			__( 'Skipped: Consent field not found.', 'sobi-forms' )
		);
	}

	/**
	 * Sanitize optional consent gate keys against the current form schema.
	 *
	 * @param array<string, mixed> $item   Raw automation item.
	 * @param array                $fields Form fields.
	 * @return array<string, string>
	 */
	private static function sanitize_automation_consent_gate( $item, $fields ) {
		$consent_field_id = sanitize_key( (string) ( $item['consent_field_id'] ?? '' ) );
		if ( '' === $consent_field_id ) {
			return array();
		}

		$field = self::find_checkbox_field_in_schema( $fields, $consent_field_id );
		if ( null === $field ) {
			return array();
		}

		$field   = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
		$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		if ( count( $options ) >= 2 ) {
			$label_plain = Sobiforms_Form_Repository::strip_linked_text_plain(
				(string) ( $item['consent_option_label'] ?? '' )
			);
			if ( '' === $label_plain ) {
				return array();
			}

			$valid = false;
			foreach ( $options as $option ) {
				if ( Sobiforms_Form_Repository::strip_linked_text_plain( (string) $option ) === $label_plain ) {
					$valid = true;
					break;
				}
			}

			if ( ! $valid ) {
				return array();
			}

			return array(
				'consent_field_id'     => $consent_field_id,
				'consent_option_label' => sanitize_text_field( $label_plain ),
			);
		}

		return array(
			'consent_field_id' => $consent_field_id,
		);
	}

	/**
	 * Preserve consent keys when stripping Pro config (already sanitized shape).
	 *
	 * @param array<string, mixed> $automation Stored automation row.
	 * @return array<string, string>
	 */
	private static function sanitize_automation_consent_gate_from_stored( $automation ) {
		$consent_field_id = sanitize_key( (string) ( $automation['consent_field_id'] ?? '' ) );
		if ( '' === $consent_field_id ) {
			return array();
		}

		$out = array(
			'consent_field_id' => $consent_field_id,
		);

		$consent_option_label = sanitize_text_field( (string) ( $automation['consent_option_label'] ?? '' ) );
		if ( '' !== $consent_option_label ) {
			$out['consent_option_label'] = $consent_option_label;
		}

		return $out;
	}

	/**
	 * @param array                $fields     Form fields.
	 * @param string               $field_id   Field id.
	 * @return array<string, mixed>|null
	 */
	private static function find_checkbox_field_in_schema( $fields, $field_id ) {
		if ( ! is_array( $fields ) ) {
			return null;
		}

		$field_id = sanitize_key( (string) $field_id );
		if ( '' === $field_id ) {
			return null;
		}

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( sanitize_key( (string) ( $field['id'] ?? '' ) ) !== $field_id ) {
				continue;
			}

			if ( 'checkbox' !== sanitize_key( (string) ( $field['type'] ?? '' ) ) ) {
				return null;
			}

			return $field;
		}

		return null;
	}
}
