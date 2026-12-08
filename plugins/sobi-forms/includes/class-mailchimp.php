<?php
/**
 * Mailchimp Marketing API client, member upsert, and automation connector runner.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide Mailchimp integration and per-form automation dispatch.
 */
class Sobiforms_Mailchimp {

	const OPTION_API_KEY           = 'sobiforms_mailchimp_api_key';
	const CACHE_TTL                = 300;
	const CONNECTOR                = 'mailchimp';
	const LOG_DESTINATION_LIKE     = '%api.mailchimp.com/3.0/lists/%/members/%';

	/**
	 * Merge tags excluded from builder mapping (EMAIL has a dedicated row).
	 *
	 * @var string[]
	 */
	private static $non_mappable_merge_tags = array(
		'EMAIL',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'sobiforms_automation_run', array( __CLASS__, 'filter_automation_run' ), 10, 4 );

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'wp_ajax_sobiforms_mailchimp_audiences', array( __CLASS__, 'ajax_audiences' ) );
		add_action( 'wp_ajax_sobiforms_mailchimp_merge_fields', array( __CLASS__, 'ajax_merge_fields' ) );
		add_action( 'wp_ajax_sobiforms_mailchimp_automation_test', array( __CLASS__, 'ajax_automation_test' ) );
	}

	/**
	 * Whether API key + datacenter are available.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::get_api_key() && '' !== self::get_datacenter();
	}

	/**
	 * @return string
	 */
	public static function get_api_key() {
		if ( defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY ) {
			return SOBIFORMS_MAILCHIMP_API_KEY;
		}

		$encrypted = get_option( self::OPTION_API_KEY, '' );
		if ( ! is_string( $encrypted ) || '' === $encrypted ) {
			return '';
		}

		return self::decrypt_secret( $encrypted );
	}

	/**
	 * @return bool
	 */
	public static function has_stored_key() {
		if ( defined( 'SOBIFORMS_MAILCHIMP_API_KEY' ) && is_string( SOBIFORMS_MAILCHIMP_API_KEY ) && '' !== SOBIFORMS_MAILCHIMP_API_KEY ) {
			return true;
		}

		$encrypted = get_option( self::OPTION_API_KEY, '' );

		return is_string( $encrypted ) && '' !== $encrypted && '' !== self::decrypt_secret( $encrypted );
	}

	/**
	 * @return string
	 */
	public static function mask_stored_key() {
		if ( ! self::has_stored_key() ) {
			return '';
		}

		return str_repeat( '•', 16 );
	}

	/**
	 * @param string $new_key Plain API key; empty keeps existing.
	 */
	public static function save_settings( $new_key = '' ) {
		if ( is_string( $new_key ) && '' !== $new_key ) {
			$encrypted = self::encrypt_secret( $new_key );
			if ( '' !== $encrypted ) {
				update_option( self::OPTION_API_KEY, $encrypted, false );
				self::clear_audience_caches();
			}
		}
	}

	/**
	 * Whether an API key is stored in the database (not only via wp-config).
	 *
	 * @return bool
	 */
	public static function has_database_key() {
		$encrypted = get_option( self::OPTION_API_KEY, '' );

		return is_string( $encrypted ) && '' !== $encrypted && '' !== self::decrypt_secret( $encrypted );
	}

	/**
	 * Remove the stored Mailchimp API key and related caches.
	 * Does not affect SOBIFORMS_MAILCHIMP_API_KEY in wp-config.php.
	 */
	public static function clear_api_key() {
		delete_option( self::OPTION_API_KEY );
		self::clear_audience_caches();
	}

	/**
	 * @param array<string, mixed> $source Request fields.
	 * @return string
	 */
	public static function api_key_from_request( $source ) {
		$posted = '';
		if ( isset( $source['sobiforms_mailchimp_api_key'] ) ) {
			$posted = sanitize_text_field( wp_unslash( $source['sobiforms_mailchimp_api_key'] ) );
		}

		if ( '' !== $posted ) {
			return $posted;
		}

		return self::get_api_key();
	}

	/**
	 * @param string|null $api_key Optional explicit key.
	 * @return bool
	 */
	public static function is_connection_testable( $api_key = null ) {
		$key = null !== $api_key ? (string) $api_key : self::get_api_key();

		return '' !== $key && '' !== self::parse_datacenter( $key );
	}

	/**
	 * @param string|null $api_key Optional explicit key.
	 * @return array{ok: bool, message: string}
	 */
	public static function test_connection( $api_key = null ) {
		$key = null !== $api_key ? (string) $api_key : self::get_api_key();
		if ( '' === $key ) {
			return array(
				'ok'      => false,
				'message' => __( 'Mailchimp API key is not configured.', 'sobi-forms' ),
			);
		}

		if ( '' === self::parse_datacenter( $key ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Mailchimp API key must include a datacenter suffix (for example -us14).', 'sobi-forms' ),
			);
		}

		$result = self::request( 'GET', '/ping', null, array(), $key );

		if ( $result['ok'] ) {
			return array(
				'ok'      => true,
				'message' => __( 'Connected to Mailchimp.', 'sobi-forms' ),
			);
		}

		return array(
			'ok'      => false,
			'message' => (string) ( $result['error_message'] ?? __( 'Could not connect to Mailchimp.', 'sobi-forms' ) ),
		);
	}

	/**
	 * Parse datacenter suffix from API key (e.g. key-us14 → us14).
	 *
	 * @param string|null $api_key Optional key; defaults to stored key.
	 * @return string
	 */
	public static function parse_datacenter( $api_key = null ) {
		$key = null !== $api_key ? (string) $api_key : self::get_api_key();
		if ( '' === $key ) {
			return '';
		}

		$pos = strrpos( $key, '-' );
		if ( false === $pos ) {
			return '';
		}

		$dc = sanitize_key( substr( $key, $pos + 1 ) );
		if ( '' === $dc || ! preg_match( '/^[a-z]{2}\d+$/', $dc ) ) {
			return '';
		}

		return $dc;
	}

	/**
	 * @return string
	 */
	public static function get_datacenter() {
		return self::parse_datacenter();
	}

	/**
	 * @param string $email Contact email.
	 * @return string
	 */
	public static function subscriber_hash( $email ) {
		$email = strtolower( trim( (string) $email ) );

		return md5( $email );
	}

	/**
	 * Log destination URL for a member upsert.
	 *
	 * @param string $list_id Audience ID.
	 * @param string $email   Contact email.
	 * @return string
	 */
	public static function log_destination_url( $list_id, $email ) {
		$dc   = self::get_datacenter();
		$list = rawurlencode( sanitize_text_field( (string) $list_id ) );
		$hash = self::subscriber_hash( $email );

		if ( '' === $dc || '' === $list || '' === $hash ) {
			return '';
		}

		return 'https://' . $dc . '.api.mailchimp.com/3.0/lists/' . $list . '/members/' . $hash;
	}

	/**
	 * SQL LIKE pattern for Mailchimp member log rows.
	 *
	 * @return string
	 */
	public static function log_destination_like_pattern() {
		return self::LOG_DESTINATION_LIKE;
	}

	/**
	 * @param string $tag Merge tag.
	 * @return bool
	 */
	public static function is_mappable_merge_field( $tag ) {
		$key = strtoupper( trim( (string) $tag ) );

		return '' !== $key && ! in_array( $key, self::$non_mappable_merge_tags, true );
	}

	/**
	 * @return array{ok: bool, audiences: array<int, array{id: string, name: string}>, message: string}
	 */
	public static function fetch_audiences() {
		$result = self::request( 'GET', '/lists', null, array( 'count' => 100 ) );
		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			$message = isset( $result['error_message'] ) && '' !== $result['error_message']
				? (string) $result['error_message']
				: __( 'Could not load Mailchimp audiences.', 'sobi-forms' );

			return array(
				'ok'        => false,
				'audiences' => array(),
				'message'   => $message,
			);
		}

		$audiences = array();
		foreach ( (array) ( $result['data']['lists'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
			if ( '' === $id ) {
				continue;
			}
			$audiences[] = array(
				'id'   => $id,
				'name' => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			);
		}

		return array(
			'ok'        => true,
			'audiences' => $audiences,
			'message'   => '',
		);
	}

	/**
	 * @return array<int, array{id: string, name: string}>
	 */
	public static function get_audiences() {
		$cached = get_transient( 'sobiforms_mailchimp_audiences' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$fetch = self::fetch_audiences();
		if ( ! $fetch['ok'] ) {
			return array();
		}

		set_transient( 'sobiforms_mailchimp_audiences', $fetch['audiences'], self::CACHE_TTL );

		return $fetch['audiences'];
	}

	/**
	 * @param string $list_id Audience ID.
	 * @return array{ok: bool, merge_fields: array<int, array{tag: string, name: string, type: string, options: array<int, string>}>, message: string}
	 */
	public static function fetch_merge_fields( $list_id ) {
		$list_id = sanitize_text_field( (string) $list_id );
		if ( '' === $list_id ) {
			return array(
				'ok'           => false,
				'merge_fields' => array(),
				'message'      => __( 'Select a Mailchimp audience.', 'sobi-forms' ),
			);
		}

		$result = self::request( 'GET', '/lists/' . rawurlencode( $list_id ) . '/merge-fields', null, array( 'count' => 100 ) );
		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			$message = isset( $result['error_message'] ) && '' !== $result['error_message']
				? (string) $result['error_message']
				: __( 'Could not load Mailchimp merge fields.', 'sobi-forms' );

			return array(
				'ok'           => false,
				'merge_fields' => array(),
				'message'      => $message,
			);
		}

		$fields = array();
		foreach ( (array) ( $result['data']['merge_fields'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$tag = sanitize_text_field( (string) ( $row['tag'] ?? '' ) );
			if ( '' === $tag || ! self::is_mappable_merge_field( $tag ) ) {
				continue;
			}

			$options = array();
			foreach ( (array) ( $row['options'] ?? array() ) as $option ) {
				if ( is_array( $option ) && isset( $option['label'] ) ) {
					$label = sanitize_text_field( (string) $option['label'] );
					if ( '' !== $label ) {
						$options[] = $label;
					}
				}
			}

			$fields[] = array(
				'tag'     => $tag,
				'name'    => sanitize_text_field( (string) ( $row['name'] ?? $tag ) ),
				'type'    => sanitize_key( (string) ( $row['type'] ?? 'text' ) ),
				'options' => $options,
			);
		}

		return array(
			'ok'           => true,
			'merge_fields' => $fields,
			'message'      => '',
		);
	}

	/**
	 * @param string $list_id Audience ID.
	 * @return array<int, array{tag: string, name: string, type: string, options: array<int, string>}>
	 */
	public static function get_merge_fields( $list_id ) {
		$list_id = sanitize_text_field( (string) $list_id );
		if ( '' === $list_id ) {
			return array();
		}

		$cache_key = 'sobiforms_mailchimp_merge_' . md5( $list_id );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$fetch = self::fetch_merge_fields( $list_id );
		if ( ! $fetch['ok'] ) {
			return array();
		}

		set_transient( $cache_key, $fetch['merge_fields'], self::CACHE_TTL );

		return $fetch['merge_fields'];
	}

	/**
	 * @param bool|null            $handled    Prior filter result.
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return bool|null
	 */
	public static function filter_automation_run( $handled, $automation, $form, $context ) {
		if ( true === $handled ) {
			return $handled;
		}

		if ( Sobiforms_Automations::TYPE_MAILCHIMP !== ( $automation['type'] ?? '' ) ) {
			return $handled;
		}

		self::run_automation( $automation, $form, $context );

		return true;
	}

	/**
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 */
	public static function run_automation( $automation, $form, $context ) {
		if ( ! self::is_configured() ) {
			return;
		}

		$built = self::build_member_payload( $automation, $form, $context );

		$list_id = sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) );
		$log_context = array(
			'form_id'       => (int) ( $form['id'] ?? 0 ),
			'submission_id' => isset( $context['submission_id'] ) ? absint( $context['submission_id'] ) : 0,
			'automation_id' => sanitize_key( (string) ( $automation['id'] ?? '' ) ),
			'list_id'       => $list_id,
			'email'         => is_array( $built['snapshot'] ?? null ) ? (string) ( $built['snapshot']['email'] ?? '' ) : '',
		);

		if ( ! empty( $built['skip'] ) ) {
			self::log_skipped( $log_context, (string) $built['skip'] );
			return;
		}

		$snapshot = $built['snapshot'];
		$result   = self::send_from_snapshot( $snapshot );

		if ( $result['ok'] ) {
			if ( ! empty( $built['warnings'] ) ) {
				self::log_warning( $log_context, $built['warnings'] );
			}
			return;
		}

		self::log_failed( $log_context, $snapshot, $result );

		if ( ! empty( $log_context['submission_id'] ) && ! empty( $log_context['automation_id'] ) ) {
			Sobiforms_Submission_Store::clear_automation_dispatched(
				(int) $log_context['submission_id'],
				(string) $log_context['automation_id']
			);
		}
	}

	/**
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return array{skip?: string, snapshot?: array<string, mixed>, warnings?: string[]}
	 */
	public static function build_member_payload( $automation, $form, $context ) {
		$list_id = sanitize_text_field( (string) ( $automation['list_id'] ?? '' ) );
		if ( '' === $list_id ) {
			return array( 'skip' => __( 'Skipped: Mailchimp audience not configured.', 'sobi-forms' ) );
		}

		$email_field_id = sanitize_key( (string) ( $automation['email_field_id'] ?? '' ) );
		$email          = self::resolve_field_email( $email_field_id, $context );

		if ( '' === $email || ! is_email( $email ) ) {
			return array( 'skip' => __( 'Skipped: Missing or invalid email address.', 'sobi-forms' ) );
		}

		$double_opt_in   = ! empty( $automation['double_opt_in'] );
		$status_if_new   = $double_opt_in ? 'pending' : 'subscribed';
		$merge_field_defs = self::get_merge_fields_by_tag( $list_id );
		$warnings         = array();
		$merge_fields     = array();

		$mapping = is_array( $automation['merge_field_mapping'] ?? null ) ? $automation['merge_field_mapping'] : array();
		foreach ( $mapping as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$merge_tag = sanitize_text_field( (string) ( $row['merge_tag'] ?? '' ) );
			$field_id  = sanitize_key( (string) ( $row['field_id'] ?? '' ) );
			if ( '' === $merge_tag || '' === $field_id || ! self::is_mappable_merge_field( $merge_tag ) ) {
				continue;
			}

			$raw_value = self::resolve_field_value( $field_id, $form, $context );
			if ( '' === $raw_value ) {
				continue;
			}

			$def   = $merge_field_defs[ strtoupper( $merge_tag ) ] ?? array( 'type' => 'text', 'tag' => $merge_tag, 'options' => array() );
			$valid = self::validate_merge_field_value( $merge_tag, $raw_value, $def, $warnings );
			if ( null === $valid ) {
				continue;
			}

			$merge_fields[ $merge_tag ] = $valid;
		}

		$snapshot = array(
			'connector'     => self::CONNECTOR,
			'email'           => $email,
			'list_id'         => $list_id,
			'status_if_new'   => $status_if_new,
			'merge_fields'    => $merge_fields,
		);

		return array(
			'snapshot' => $snapshot,
			'warnings' => $warnings,
		);
	}

	/**
	 * @param array<string, mixed> $snapshot Stored payload.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	public static function send_from_snapshot( $snapshot ) {
		if ( ! is_array( $snapshot ) ) {
			return self::error_result( __( 'Invalid Mailchimp snapshot.', 'sobi-forms' ) );
		}

		$email         = sanitize_email( (string) ( $snapshot['email'] ?? '' ) );
		$list_id       = sanitize_text_field( (string) ( $snapshot['list_id'] ?? '' ) );
		$status_if_new = sanitize_key( (string) ( $snapshot['status_if_new'] ?? 'subscribed' ) );
		$merge_fields  = is_array( $snapshot['merge_fields'] ?? null ) ? $snapshot['merge_fields'] : array();

		if ( ! in_array( $status_if_new, array( 'subscribed', 'pending' ), true ) ) {
			$status_if_new = 'subscribed';
		}

		if ( '' === $email || '' === $list_id ) {
			return self::error_result( __( 'Mailchimp snapshot is missing email or audience.', 'sobi-forms' ) );
		}

		return self::upsert_member( $list_id, $email, $status_if_new, $merge_fields );
	}

	/**
	 * @param string               $list_id       Audience ID.
	 * @param string               $email         Contact email.
	 * @param string               $status_if_new subscribed|pending for new members only.
	 * @param array<string, mixed> $merge_fields  Merge field values.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	public static function upsert_member( $list_id, $email, $status_if_new, $merge_fields ) {
		$list_id = sanitize_text_field( (string) $list_id );
		$email   = sanitize_email( (string) $email );
		if ( '' === $list_id || '' === $email ) {
			return self::error_result( __( 'Mailchimp audience and email are required.', 'sobi-forms' ) );
		}

		if ( ! in_array( $status_if_new, array( 'subscribed', 'pending' ), true ) ) {
			$status_if_new = 'subscribed';
		}

		$body = array(
			'email_address' => $email,
			'status_if_new' => $status_if_new,
		);

		if ( ! empty( $merge_fields ) && is_array( $merge_fields ) ) {
			$body['merge_fields'] = $merge_fields;
		}

		$hash   = self::subscriber_hash( $email );
		$result = self::request( 'PUT', '/lists/' . rawurlencode( $list_id ) . '/members/' . $hash, $body );

		if ( $result['ok'] ) {
			return $result;
		}

		if ( 404 === $result['http_status'] ) {
			$result['error_message'] = sprintf(
				/* translators: %s: Mailchimp audience ID */
				__( 'Mailchimp Error: Audience ID %s not found.', 'sobi-forms' ),
				$list_id
			);
		} elseif ( self::is_permanently_deleted_error( $result ) ) {
			$result['error_message'] = sprintf(
				/* translators: %s: contact email address */
				__( 'Mailchimp Error: %1$s was permanently deleted and cannot be re-added via the API (Mailchimp privacy policy). For testing, archive contacts instead of permanently deleting them, or use a different email. Real contacts must re-subscribe through a Mailchimp signup form.', 'sobi-forms' ),
				$email
			);
		}

		return $result;
	}

	/**
	 * @param string $list_id Audience ID.
	 * @return array<string, array{tag: string, type: string, options: array<int, string>}>
	 */
	private static function get_merge_fields_by_tag( $list_id ) {
		$map = array();
		foreach ( self::get_merge_fields( $list_id ) as $row ) {
			$key = strtoupper( (string) ( $row['tag'] ?? '' ) );
			if ( '' !== $key ) {
				$map[ $key ] = $row;
			}
		}

		return $map;
	}

	/**
	 * @param string               $merge_tag Merge tag.
	 * @param string               $raw_value Submitted value.
	 * @param array<string, mixed> $def       Merge field metadata.
	 * @param array<int, string>   $warnings  Warning accumulator.
	 * @return mixed|null
	 */
	private static function validate_merge_field_value( $merge_tag, $raw_value, $def, &$warnings ) {
		$type = sanitize_key( (string) ( $def['type'] ?? 'text' ) );
		$tag  = (string) ( $def['tag'] ?? $merge_tag );

		switch ( $type ) {
			case 'address':
			case 'birthday':
				$warnings[] = sprintf(
					/* translators: %s: merge field tag */
					__( 'Merge field %s omitted: unsupported field type in this version.', 'sobi-forms' ),
					$tag
				);
				return null;
			case 'number':
				if ( is_numeric( $raw_value ) ) {
					return 0 + $raw_value;
				}
				break;
			case 'date':
				$timestamp = strtotime( $raw_value );
				if ( false !== $timestamp ) {
					return gmdate( 'Y-m-d', $timestamp );
				}
				break;
			case 'dropdown':
			case 'radio':
				$options = is_array( $def['options'] ?? null ) ? $def['options'] : array();
				if ( ! empty( $options ) && ! in_array( $raw_value, $options, true ) ) {
					break;
				}
				return sanitize_text_field( $raw_value );
			case 'phone':
			case 'text':
			case 'url':
			case 'zip':
			case 'imageurl':
			default:
				$value = sanitize_text_field( $raw_value );
				if ( '' !== $value ) {
					return $value;
				}
				return null;
		}

		$warnings[] = sprintf(
			/* translators: %s: merge field tag */
			__( 'Merge field %s omitted: invalid format.', 'sobi-forms' ),
			$tag
		);

		return null;
	}

	/**
	 * @param string               $field_id Field id.
	 * @param array<string, mixed> $form     Form row.
	 * @param array<string, mixed> $context  Runtime context.
	 * @return string
	 */
	private static function resolve_field_value( $field_id, $form, $context ) {
		if ( ! class_exists( 'Sobiforms_Template_Resolver' ) ) {
			return '';
		}

		$token = '{{field.' . $field_id . '}}';

		return Sobiforms_Template_Resolver::resolve(
			$token,
			Sobiforms_Template_Resolver::build_context_from_runtime( $form, $context ),
			Sobiforms_Template_Resolver::FORMAT_JSON
		);
	}

	/**
	 * @param string               $field_id Email field id.
	 * @param array<string, mixed> $context  Runtime context.
	 * @return string
	 */
	private static function resolve_field_email( $field_id, $context ) {
		if ( '' === $field_id ) {
			return '';
		}

		$values = array();
		if ( isset( $context['validated']['values'] ) && is_array( $context['validated']['values'] ) ) {
			$values = $context['validated']['values'];
		} elseif ( isset( $context['row']['values'] ) && is_array( $context['row']['values'] ) ) {
			$values = $context['row']['values'];
		}

		if ( ! isset( $values[ $field_id ] ) ) {
			return '';
		}

		$entry = $values[ $field_id ];
		$value = is_array( $entry ) ? ( $entry['value'] ?? '' ) : $entry;

		return sanitize_email( (string) $value );
	}

	/**
	 * @param array<string, mixed> $log_context Log context.
	 * @param string               $message     Skip reason.
	 */
	private static function log_skipped( $log_context, $message ) {
		$destination = self::log_destination_url(
			(string) ( $log_context['list_id'] ?? '' ),
			(string) ( $log_context['email'] ?? '' )
		);
		if ( '' === $destination ) {
			$destination = 'https://api.mailchimp.com/3.0/lists/members';
		}

		Sobiforms_Webhook_Log::insert_skipped(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => $destination,
				'error_message'   => $message,
				'request_meta'    => self::request_meta( $log_context ),
			)
		);
	}

	/**
	 * Log a consent-gate skip (no API call).
	 *
	 * @param array<string, mixed> $log_context Log context.
	 * @param string               $message     Skip reason.
	 */
	public static function log_consent_skipped( $log_context, $message ) {
		self::log_skipped( $log_context, $message );
	}

	/**
	 * @param array<string, mixed>   $log_context Log context.
	 * @param array<int, string>     $warnings    Warning messages.
	 */
	private static function log_warning( $log_context, $warnings ) {
		$destination = self::log_destination_url(
			(string) ( $log_context['list_id'] ?? '' ),
			(string) ( $log_context['email'] ?? '' )
		);
		if ( '' === $destination ) {
			$destination = 'https://api.mailchimp.com/3.0/lists/members';
		}

		Sobiforms_Webhook_Log::insert_warning(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => $destination,
				'error_message'   => implode( ' ', array_map( 'sanitize_text_field', $warnings ) ),
				'request_meta'    => self::request_meta( $log_context, $warnings ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $log_context Log context.
	 * @param array<string, mixed> $snapshot    Request snapshot.
	 * @param array<string, mixed> $result      API result.
	 */
	private static function log_failed( $log_context, $snapshot, $result ) {
		$email       = sanitize_email( (string) ( $snapshot['email'] ?? $log_context['email'] ?? '' ) );
		$list_id     = sanitize_text_field( (string) ( $snapshot['list_id'] ?? $log_context['list_id'] ?? '' ) );
		$destination = self::log_destination_url( $list_id, $email );
		if ( '' === $destination ) {
			$destination = 'https://api.mailchimp.com/3.0/lists/members';
		}

		Sobiforms_Webhook_Log::insert_failure(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => $destination,
				'payload'         => $snapshot,
				'http_status'     => (int) ( $result['http_status'] ?? 0 ),
				'error_message'   => (string) ( $result['error_message'] ?? __( 'Mailchimp delivery failed.', 'sobi-forms' ) ),
				'request_meta'    => self::request_meta( $log_context ),
			)
		);
	}

	/**
	 * @param array<string, mixed>    $log_context Log context.
	 * @param array<int, string>|null $warnings    Optional warnings.
	 * @return array<string, mixed>
	 */
	private static function request_meta( $log_context, $warnings = null ) {
		$meta = array(
			'connector'     => self::CONNECTOR,
			'automation_id' => sanitize_key( (string) ( $log_context['automation_id'] ?? '' ) ),
			'list_id'       => sanitize_text_field( (string) ( $log_context['list_id'] ?? '' ) ),
		);

		if ( is_array( $warnings ) && ! empty( $warnings ) ) {
			$meta['warnings'] = array_values( $warnings );
		}

		return $meta;
	}

	/**
	 * @param string $message Error message.
	 * @return array{ok: bool, http_status: int, error_message: string, data: null}
	 */
	private static function error_result( $message ) {
		return array(
			'ok'            => false,
			'http_status'   => 0,
			'error_message' => (string) $message,
			'data'          => null,
		);
	}

	/**
	 * @param string                    $method  HTTP method.
	 * @param string                    $path    API path.
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param array<string, mixed>      $query   Query args.
	 * @param string|null               $api_key Optional API key override.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	private static function request( $method, $path, $body = null, $query = array(), $api_key = null ) {
		$key = is_string( $api_key ) && '' !== $api_key ? $api_key : self::get_api_key();
		$dc  = self::parse_datacenter( $key );
		if ( '' === $key || '' === $dc ) {
			return self::error_result( __( 'Mailchimp API key is not configured.', 'sobi-forms' ) );
		}

		$url = 'https://' . $dc . '.api.mailchimp.com/3.0' . $path;
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( 'sobiforms:' . $key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'            => false,
				'http_status'   => 0,
				'error_message' => $response->get_error_message(),
				'data'          => null,
			);
		}

		$http_status = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );

		if ( $http_status >= 200 && $http_status < 300 ) {
			return array(
				'ok'            => true,
				'http_status'   => $http_status,
				'error_message' => '',
				'data'          => $data,
			);
		}

		return array(
			'ok'            => false,
			'http_status'   => $http_status,
			'error_message' => self::parse_api_error( $data, $http_status, $raw_body ),
			'data'          => $data,
		);
	}

	/**
	 * @param mixed  $data        Decoded JSON.
	 * @param int    $http_status HTTP status.
	 * @param string $raw_body    Raw response.
	 * @return string
	 */
	/**
	 * Mailchimp rejects API upserts for GDPR "forgotten" contacts.
	 *
	 * @param array<string, mixed> $result upsert_member / request result.
	 * @return bool
	 */
	private static function is_permanently_deleted_error( $result ) {
		if ( 400 !== (int) ( $result['http_status'] ?? 0 ) ) {
			return false;
		}

		$data = $result['data'] ?? null;
		if ( is_array( $data ) ) {
			$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
			if ( 'Forgotten Email Not Subscribed' === $title ) {
				return true;
			}
		}

		$message = (string) ( $result['error_message'] ?? '' );

		return false !== stripos( $message, 'permanently deleted' );
	}

	/**
	 * @param mixed  $data        Decoded JSON.
	 * @param int    $http_status HTTP status.
	 * @param string $raw_body    Raw response.
	 * @return string
	 */
	private static function parse_api_error( $data, $http_status, $raw_body ) {
		if ( is_array( $data ) ) {
			if ( ! empty( $data['detail'] ) ) {
				return 'Mailchimp Error: ' . sanitize_text_field( (string) $data['detail'] );
			}
			if ( ! empty( $data['title'] ) ) {
				return 'Mailchimp Error: ' . sanitize_text_field( (string) $data['title'] );
			}
		}

		if ( '' !== $raw_body ) {
			return 'Mailchimp Error: ' . sanitize_text_field( wp_html_excerpt( $raw_body, 200, '…' ) );
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'Mailchimp Error: HTTP %d.', 'sobi-forms' ),
			$http_status
		);
	}

	/**
	 * AJAX: audience picker for builder.
	 */
	public static function ajax_audiences() {
		self::ajax_require_cap();

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Mailchimp in Settings first.', 'sobi-forms' ) ), 400 );
		}

		$result = self::fetch_audiences();
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		wp_send_json_success( array( 'audiences' => $result['audiences'] ) );
	}

	/**
	 * AJAX: merge field metadata for builder mapping.
	 */
	public static function ajax_merge_fields() {
		self::ajax_require_cap();

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Mailchimp in Settings first.', 'sobi-forms' ) ), 400 );
		}

		$list_id = isset( $_POST['list_id'] ) ? sanitize_text_field( wp_unslash( $_POST['list_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in ajax_require_cap().
		if ( '' === $list_id ) {
			wp_send_json_error( array( 'message' => __( 'Select a Mailchimp audience.', 'sobi-forms' ) ) );
		}

		$result = self::fetch_merge_fields( $list_id );
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		wp_send_json_success( array( 'merge_fields' => $result['merge_fields'] ) );
	}

	/**
	 * AJAX: Run test — real member upsert for current user.
	 */
	public static function ajax_automation_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_mailchimp_automation_test', 'nonce' );

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Mailchimp in Settings first.', 'sobi-forms' ) ) );
		}

		$list_id = isset( $_POST['list_id'] ) ? sanitize_text_field( wp_unslash( $_POST['list_id'] ) ) : '';
		if ( '' === $list_id ) {
			wp_send_json_error( array( 'message' => __( 'Select a Mailchimp audience.', 'sobi-forms' ) ) );
		}

		$double_opt_in = ! empty( $_POST['double_opt_in'] );
		$status_if_new = $double_opt_in ? 'pending' : 'subscribed';

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			$user  = wp_get_current_user();
			$email = sanitize_email( (string) $user->user_email );
		}
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid test email address.', 'sobi-forms' ) ) );
		}

		$started = microtime( true );
		$result  = self::upsert_member( $list_id, $email, $status_if_new, array() );
		$ms      = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( $result['ok'] ) {
			wp_send_json_success(
				array(
					'http_status' => $result['http_status'],
					'ms'          => $ms,
					'email'       => $email,
				)
			);
		}

		$message = (string) ( $result['error_message'] ?? '' );
		if ( '' === $message ) {
			$message = __( 'Could not add member to Mailchimp.', 'sobi-forms' );
		}

		wp_send_json_error(
			array(
				'message'     => $message,
				'http_status' => $result['http_status'],
				'ms'          => $ms,
			)
		);
	}

	/**
	 * Capability + nonce check for read-only Mailchimp AJAX.
	 */
	private static function ajax_require_cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_mailchimp_ajax', 'nonce' );
	}

	/**
	 * Clear cached audience / merge field transients.
	 */
	private static function clear_audience_caches() {
		delete_transient( 'sobiforms_mailchimp_audiences' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Option cleanup for merge field cache keys.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_sobiforms_mailchimp_merge_' ) . '%'
			)
		);
	}

	/**
	 * @param string $plain Plain secret.
	 * @return string
	 */
	private static function encrypt_secret( $plain ) {
		if ( ! is_string( $plain ) || '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv     = openssl_random_pseudo_bytes( 16 );
		$cipher = openssl_encrypt( $plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return '';
		}

		return base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * @param string $blob Encrypted blob.
	 * @return string
	 */
	private static function decrypt_secret( $blob ) {
		if ( ! is_string( $blob ) || '' === $blob || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$raw = base64_decode( $blob, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}

		$iv     = substr( $raw, 0, 16 );
		$cipher = substr( $raw, 16 );
		$key    = hash( 'sha256', wp_salt( 'auth' ), true );
		$plain  = openssl_decrypt( $cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		return is_string( $plain ) ? $plain : '';
	}
}
