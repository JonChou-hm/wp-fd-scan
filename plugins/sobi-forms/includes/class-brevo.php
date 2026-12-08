<?php
/**
 * Brevo API client, contact upsert, and automation connector runner.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide Brevo integration and per-form automation dispatch.
 */
class Sobiforms_Brevo {

	const OPTION_API_KEY = 'sobiforms_brevo_api_key';
	const API_BASE             = 'https://api.brevo.com/v3';
	const LOG_DESTINATION      = 'https://api.brevo.com/v3/contacts';
	const LOG_DESTINATION_DOI  = 'https://api.brevo.com/v3/contacts/doubleOptinConfirmation';
	const LOG_DESTINATION_LIKE = '%api.brevo.com/v3/contacts%';
	const CACHE_TTL            = 300;
	const CONNECTOR        = 'brevo';
	const OUTBOUND_IP_TTL  = DAY_IN_SECONDS;

	/**
	 * Brevo system attributes excluded from builder mapping (EMAIL has a dedicated row).
	 *
	 * @var string[]
	 */
	private static $non_mappable_attribute_keys = array(
		'EMAIL',
		'CONTACT_ID',
		'OPT_IN',
		'DOUBLE_OPT_IN',
		'CONTACT_TIMEZONE',
		'DETECTED_LANGUAGE',
		'_DETECTED_LANGUAGE',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( null !== get_option( 'sobiforms_brevo_enabled', null ) ) {
			delete_option( 'sobiforms_brevo_enabled' );
		}

		add_filter( 'sobiforms_automation_run', array( __CLASS__, 'filter_automation_run' ), 10, 4 );

		if ( ! is_admin() ) {
			return;
		}

		add_action( 'wp_ajax_sobiforms_brevo_lists', array( __CLASS__, 'ajax_lists' ) );
		add_action( 'wp_ajax_sobiforms_brevo_attributes', array( __CLASS__, 'ajax_attributes' ) );
		add_action( 'wp_ajax_sobiforms_brevo_doi_templates', array( __CLASS__, 'ajax_doi_templates' ) );
		add_action( 'wp_ajax_sobiforms_brevo_automation_test', array( __CLASS__, 'ajax_automation_test' ) );
	}

	/**
	 * Whether a Brevo API key is available (stored or wp-config constant).
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::get_api_key();
	}

	/**
	 * @return string
	 */
	public static function get_api_key() {
		if ( defined( 'SOBIFORMS_BREVO_API_KEY' ) && is_string( SOBIFORMS_BREVO_API_KEY ) && '' !== SOBIFORMS_BREVO_API_KEY ) {
			return SOBIFORMS_BREVO_API_KEY;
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
		if ( defined( 'SOBIFORMS_BREVO_API_KEY' ) && is_string( SOBIFORMS_BREVO_API_KEY ) && '' !== SOBIFORMS_BREVO_API_KEY ) {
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
		delete_option( 'sobiforms_brevo_enabled' );

		if ( is_string( $new_key ) && '' !== $new_key ) {
			$encrypted = self::encrypt_secret( $new_key );
			if ( '' !== $encrypted ) {
				update_option( self::OPTION_API_KEY, $encrypted, false );
				delete_transient( 'sobiforms_brevo_attributes' );
				delete_transient( 'sobiforms_brevo_doi_templates' );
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
	 * Remove the stored Brevo API key and related caches.
	 * Does not affect SOBIFORMS_BREVO_API_KEY in wp-config.php.
	 */
	public static function clear_api_key() {
		delete_option( self::OPTION_API_KEY );
		delete_option( 'sobiforms_brevo_enabled' );
		delete_transient( 'sobiforms_brevo_attributes' );
		delete_transient( 'sobiforms_brevo_doi_templates' );
	}

	/**
	 * Validate redirect URL for double opt-in (http/https only).
	 *
	 * @param mixed $url Raw URL.
	 * @return string Sanitized URL or empty string when invalid.
	 */
	public static function sanitize_doi_redirection_url( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return '';
		}

		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['scheme'] ) ) {
			return '';
		}

		return in_array( strtolower( (string) $parsed['scheme'] ), array( 'http', 'https' ), true ) ? $url : '';
	}

	/**
	 * @param array<string, mixed> $source Request fields (typically $_POST).
	 * @return string
	 */
	public static function api_key_from_request( $source ) {
		$posted = '';
		if ( isset( $source['sobiforms_brevo_api_key'] ) ) {
			$posted = sanitize_text_field( wp_unslash( $source['sobiforms_brevo_api_key'] ) );
		}

		if ( '' !== $posted ) {
			return $posted;
		}

		return self::get_api_key();
	}

	/**
	 * @param string|null $api_key Optional explicit key; defaults to stored key.
	 * @return bool
	 */
	public static function is_connection_testable( $api_key = null ) {
		if ( null === $api_key ) {
			$api_key = self::get_api_key();
		}

		return is_string( $api_key ) && '' !== $api_key;
	}

	/**
	 * @param string|null $api_key Optional explicit key; defaults to stored key.
	 * @return array{ok: bool, message: string}
	 */
	public static function test_connection( $api_key = null ) {
		$key = null !== $api_key ? (string) $api_key : self::get_api_key();
		if ( '' === $key ) {
			return array(
				'ok'      => false,
				'message' => __( 'Brevo API key is not configured.', 'sobi-forms' ),
			);
		}

		$result = self::request( 'GET', '/account', null, array(), $key );

		if ( $result['ok'] ) {
			return array(
				'ok'      => true,
				'message' => __( 'Connected to Brevo.', 'sobi-forms' ),
			);
		}

		$message = $result['error_message'];
		if ( 401 === (int) ( $result['http_status'] ?? 0 ) ) {
			$message = self::append_outbound_ip_hint( $message );
		}

		return array(
			'ok'      => false,
			'message' => $message,
		);
	}

	/**
	 * Outbound IP seen by external APIs (cached). Empty when detection fails.
	 *
	 * @param bool $force_refresh Bypass cached value.
	 * @return string
	 */
	public static function get_outbound_ip( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'sobiforms_brevo_outbound_ip' );
			if ( is_string( $cached ) && self::is_detected_ip( $cached ) ) {
				return $cached;
			}
		}

		$ip = self::detect_outbound_ip();
		if ( '' !== $ip ) {
			set_transient( 'sobiforms_brevo_outbound_ip', $ip, self::OUTBOUND_IP_TTL );
		}

		return $ip;
	}

	/**
	 * @param string $message Existing Brevo error text.
	 * @return string
	 */
	private static function append_outbound_ip_hint( $message ) {
		$ip = self::get_outbound_ip();
		if ( '' === $ip ) {
			return $message;
		}

		return $message . ' ' . sprintf(
			/* translators: %s: server outbound IP address */
			__( 'Add %s to your Brevo API key authorized IPs.', 'sobi-forms' ),
			$ip
		);
	}

	/**
	 * @return string
	 */
	private static function detect_outbound_ip() {
		$endpoints = array(
			'https://api.ipify.org',
			'https://icanhazip.com',
		);

		foreach ( $endpoints as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 5,
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$body = trim( (string) wp_remote_retrieve_body( $response ) );
			if ( self::is_detected_ip( $body ) ) {
				return $body;
			}
		}

		return '';
	}

	/**
	 * @param string $ip Candidate IP address.
	 * @return bool
	 */
	private static function is_detected_ip( $ip ) {
		if ( ! is_string( $ip ) || '' === $ip ) {
			return false;
		}

		return (bool) filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * @return array{ok: bool, lists: array<int, array{id: int, name: string}>, message: string}
	 */
	public static function fetch_lists() {
		$result = self::request( 'GET', '/contacts/lists', null, array( 'limit' => 50 ) );
		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			$message = isset( $result['error_message'] ) && '' !== $result['error_message']
				? (string) $result['error_message']
				: __( 'Could not load Brevo lists.', 'sobi-forms' );

			return array(
				'ok'      => false,
				'lists'   => array(),
				'message' => $message,
			);
		}

		$lists = array();
		foreach ( (array) ( $result['data']['lists'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = absint( $row['id'] ?? 0 );
			if ( ! $id ) {
				continue;
			}
			$lists[] = array(
				'id'   => $id,
				'name' => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			);
		}

		return array(
			'ok'      => true,
			'lists'   => $lists,
			'message' => '',
		);
	}

	/**
	 * @return array<int, array{id: int, name: string}>
	 */
	public static function get_lists() {
		$fetch = self::fetch_lists();

		return $fetch['lists'];
	}

	/**
	 * Normalize a Brevo attribute name for blocklist comparisons.
	 *
	 * @param string $name Attribute name from API or saved mapping.
	 * @return string
	 */
	public static function normalize_attribute_key( $name ) {
		$key = strtoupper( trim( (string) $name ) );
		$key = preg_replace( '/[\s-]+/', '_', $key );

		return is_string( $key ) ? $key : '';
	}

	/**
	 * Whether an attribute may be mapped from form fields in the builder.
	 *
	 * @param string $name     Attribute name.
	 * @param string $category Attribute category from Brevo API.
	 * @return bool
	 */
	public static function is_mappable_contact_attribute( $name, $category = 'normal' ) {
		$key = self::normalize_attribute_key( $name );
		if ( '' === $key || in_array( $key, self::$non_mappable_attribute_keys, true ) ) {
			return false;
		}

		$category = sanitize_key( (string) $category );

		return ! in_array( $category, array( 'calculated', 'global' ), true );
	}

	/**
	 * @return array<int, array{name: string, type: string, category: string}>
	 */
	public static function get_attributes() {
		$cached = get_transient( 'sobiforms_brevo_attributes' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$result = self::request( 'GET', '/contacts/attributes' );
		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			return array();
		}

		$attributes = array();
		foreach ( (array) ( $result['data']['attributes'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name     = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$category = sanitize_key( (string) ( $row['category'] ?? 'normal' ) );
			if ( '' === $name || ! self::is_mappable_contact_attribute( $name, $category ) ) {
				continue;
			}
			$attributes[] = array(
				'name'     => $name,
				'type'     => sanitize_key( (string) ( $row['type'] ?? 'text' ) ),
				'category' => $category,
			);
		}

		set_transient( 'sobiforms_brevo_attributes', $attributes, self::CACHE_TTL );

		return $attributes;
	}

	/**
	 * Automation connector entry point.
	 *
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

		if ( Sobiforms_Automations::TYPE_BREVO !== ( $automation['type'] ?? '' ) ) {
			return $handled;
		}

		self::run_automation( $automation, $form, $context );

		return true;
	}

	/**
	 * Dispatch a Brevo automation for one submission.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 */
	public static function run_automation( $automation, $form, $context ) {
		if ( ! self::is_configured() ) {
			return;
		}

		$built = self::build_contact_payload( $automation, $form, $context );

		$log_context = array(
			'form_id'       => (int) ( $form['id'] ?? 0 ),
			'submission_id' => isset( $context['submission_id'] ) ? absint( $context['submission_id'] ) : 0,
			'automation_id' => sanitize_key( (string) ( $automation['id'] ?? '' ) ),
			'list_id'       => absint( $automation['list_id'] ?? 0 ),
		);

		if ( ! empty( $built['skip'] ) ) {
			self::log_skipped( $log_context, (string) $built['skip'], $built['snapshot'] ?? null );
			return;
		}

		$snapshot = $built['snapshot'];
		$result   = self::send_from_snapshot( $snapshot );

		if ( $result['ok'] ) {
			if ( ! empty( $built['warnings'] ) ) {
				self::log_warning( $log_context, $built['warnings'], $snapshot );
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
	 * Build contact payload from submission context.
	 *
	 * @param array<string, mixed> $automation Automation config.
	 * @param array<string, mixed> $form       Form row.
	 * @param array<string, mixed> $context    Runtime context.
	 * @return array{skip?: string, snapshot?: array<string, mixed>, warnings?: string[]}
	 */
	public static function build_contact_payload( $automation, $form, $context ) {
		$list_id = absint( $automation['list_id'] ?? 0 );
		if ( $list_id <= 0 ) {
			return array( 'skip' => __( 'Skipped: Brevo list not configured.', 'sobi-forms' ) );
		}

		$email_field_id = sanitize_key( (string) ( $automation['email_field_id'] ?? '' ) );
		$email          = self::resolve_field_email( $email_field_id, $context );

		if ( '' === $email || ! is_email( $email ) ) {
			return array( 'skip' => __( 'Skipped: Missing or invalid email address.', 'sobi-forms' ) );
		}

		$attribute_defs = self::get_attributes_by_name();
		$warnings       = array();
		$attributes     = array();

		$mapping = is_array( $automation['attribute_mapping'] ?? null ) ? $automation['attribute_mapping'] : array();
		foreach ( $mapping as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$attr_name = sanitize_text_field( (string) ( $row['attribute'] ?? '' ) );
			$field_id  = sanitize_key( (string) ( $row['field_id'] ?? '' ) );
			if ( '' === $attr_name || '' === $field_id ) {
				continue;
			}

			if ( ! self::is_mappable_contact_attribute( $attr_name ) ) {
				continue;
			}

			$raw_value = self::resolve_field_value( $field_id, $form, $context );
			if ( '' === $raw_value ) {
				continue;
			}

			$def   = $attribute_defs[ strtoupper( $attr_name ) ] ?? array( 'type' => 'text', 'name' => $attr_name );
			$valid = self::validate_attribute_value( $attr_name, $raw_value, $def, $warnings );
			if ( null === $valid ) {
				continue;
			}

			$attributes[ $attr_name ] = $valid;
		}

		$snapshot = array(
			'connector'  => self::CONNECTOR,
			'email'      => $email,
			'list_ids'   => array( $list_id ),
			'attributes' => $attributes,
		);

		if ( ! empty( $automation['double_opt_in'] ) ) {
			$template_id     = absint( $automation['doi_template_id'] ?? 0 );
			$redirection_url = self::sanitize_doi_redirection_url( $automation['doi_redirection_url'] ?? '' );

			if ( $template_id <= 0 || '' === $redirection_url ) {
				return array(
					'skip' => __( 'Skipped: Brevo double opt-in is misconfigured.', 'sobi-forms' ),
				);
			}

			$snapshot['mode']             = 'double_opt_in';
			$snapshot['template_id']      = $template_id;
			$snapshot['redirection_url']  = $redirection_url;
		}

		return array(
			'snapshot' => $snapshot,
			'warnings' => $warnings,
		);
	}

	/**
	 * POST contact from stored snapshot (Retry path).
	 *
	 * @param array<string, mixed> $snapshot Stored payload.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	public static function send_from_snapshot( $snapshot ) {
		if ( ! is_array( $snapshot ) ) {
			return self::error_result( __( 'Invalid Brevo snapshot.', 'sobi-forms' ) );
		}

		$email      = sanitize_email( (string) ( $snapshot['email'] ?? '' ) );
		$list_ids   = array_map( 'absint', (array) ( $snapshot['list_ids'] ?? array() ) );
		$list_ids   = array_values( array_filter( $list_ids ) );
		$attributes = is_array( $snapshot['attributes'] ?? null ) ? $snapshot['attributes'] : array();

		if ( '' === $email || empty( $list_ids ) ) {
			return self::error_result( __( 'Brevo snapshot is missing email or list.', 'sobi-forms' ) );
		}

		$mode = sanitize_key( (string) ( $snapshot['mode'] ?? '' ) );
		if ( 'double_opt_in' === $mode ) {
			$template_id     = absint( $snapshot['template_id'] ?? 0 );
			$redirection_url = self::sanitize_doi_redirection_url( $snapshot['redirection_url'] ?? '' );

			if ( $template_id <= 0 || '' === $redirection_url ) {
				return self::error_result( __( 'Brevo DOI snapshot is missing template or redirect URL.', 'sobi-forms' ) );
			}

			return self::double_opt_in_contact( $email, $list_ids, $template_id, $redirection_url, $attributes );
		}

		return self::upsert_contact( $email, $list_ids, $attributes );
	}

	/**
	 * POST double opt-in confirmation for a contact.
	 *
	 * @param string               $email           Contact email.
	 * @param array<int, int>      $list_ids        Brevo list IDs.
	 * @param int                  $template_id     DOI template ID.
	 * @param string               $redirection_url Post-confirm redirect URL.
	 * @param array<string, mixed> $attributes      Contact attributes.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	public static function double_opt_in_contact( $email, $list_ids, $template_id, $redirection_url, $attributes ) {
		$email           = sanitize_email( (string) $email );
		$template_id     = absint( $template_id );
		$redirection_url = self::sanitize_doi_redirection_url( $redirection_url );
		$list_ids        = array_values( array_filter( array_map( 'absint', (array) $list_ids ) ) );

		if ( '' === $email || empty( $list_ids ) || $template_id <= 0 || '' === $redirection_url ) {
			return self::error_result( __( 'Brevo double opt-in requires email, list, template, and redirect URL.', 'sobi-forms' ) );
		}

		$body = array(
			'email'           => $email,
			'includeListIds'  => $list_ids,
			'templateId'      => $template_id,
			'redirectionUrl'  => $redirection_url,
		);

		if ( ! empty( $attributes ) && is_array( $attributes ) ) {
			$body['attributes'] = $attributes;
		}

		$result = self::request( 'POST', '/contacts/doubleOptinConfirmation', $body );

		if ( $result['ok'] ) {
			return $result;
		}

		$list_id = ! empty( $list_ids[0] ) ? (int) $list_ids[0] : 0;
		if ( 404 === $result['http_status'] && $list_id > 0 ) {
			$result['error_message'] = sprintf(
				/* translators: %d: Brevo list ID */
				__( 'Brevo Error: List ID %d not found.', 'sobi-forms' ),
				$list_id
			);
		}

		return $result;
	}

	/**
	 * @param string               $email      Contact email.
	 * @param array<int, int>      $list_ids   Brevo list IDs.
	 * @param array<string, mixed> $attributes Contact attributes.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	public static function upsert_contact( $email, $list_ids, $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		$body = array(
			'email'         => $email,
			'listIds'       => array_values( array_map( 'absint', $list_ids ) ),
			'updateEnabled' => true,
		);

		// Brevo expects a JSON object for attributes, not an empty array.
		if ( ! empty( $attributes ) ) {
			$body['attributes'] = $attributes;
		}

		$result = self::request( 'POST', '/contacts', $body );

		if ( $result['ok'] ) {
			return $result;
		}

		if ( 400 === $result['http_status'] ) {
			$lower = strtolower( (string) $result['error_message'] );
			if ( false !== strpos( $lower, 'duplicate' ) || false !== strpos( $lower, 'already exist' ) ) {
				$result['ok']          = true;
				$result['error_message'] = '';
			}
		}

		if ( $result['ok'] ) {
			return $result;
		}

		$list_id = ! empty( $list_ids[0] ) ? (int) $list_ids[0] : 0;
		if ( 404 === $result['http_status'] && $list_id > 0 ) {
			$result['error_message'] = sprintf(
				/* translators: %d: Brevo list ID */
				__( 'Brevo Error: List ID %d not found.', 'sobi-forms' ),
				$list_id
			);
		}

		return $result;
	}

	/**
	 * @return array<string, array{name: string, type: string}>
	 */
	private static function get_attributes_by_name() {
		$map = array();
		foreach ( self::get_attributes() as $row ) {
			$key = strtoupper( (string) ( $row['name'] ?? '' ) );
			if ( '' !== $key ) {
				$map[ $key ] = $row;
			}
		}

		return $map;
	}

	/**
	 * @param string               $attr_name Attribute name.
	 * @param string               $raw_value Submitted value.
	 * @param array<string, mixed> $def       Brevo attribute metadata.
	 * @param array<int, string>   $warnings  Warning accumulator.
	 * @return mixed|null Value for API or null to omit.
	 */
	private static function validate_attribute_value( $attr_name, $raw_value, $def, &$warnings ) {
		$type = sanitize_key( (string) ( $def['type'] ?? 'text' ) );
		$name = (string) ( $def['name'] ?? $attr_name );

		if ( 'SMS' === strtoupper( $name ) || 'sms' === $type ) {
			if ( ! self::is_valid_international_phone( $raw_value ) ) {
				$warnings[] = sprintf(
					/* translators: %s: Brevo attribute name */
					__( 'Attribute %s omitted: invalid format (international + prefix required).', 'sobi-forms' ),
					$name
				);
				return null;
			}
			return $raw_value;
		}

		switch ( $type ) {
			case 'float':
			case 'id':
				if ( is_numeric( $raw_value ) ) {
					return 'float' === $type ? (float) $raw_value : (int) $raw_value;
				}
				break;
			case 'date':
				$timestamp = strtotime( $raw_value );
				if ( false !== $timestamp ) {
					return gmdate( 'Y-m-d', $timestamp );
				}
				break;
			case 'boolean':
				$lower = strtolower( $raw_value );
				if ( in_array( $lower, array( '1', 'true', 'yes', 'on' ), true ) ) {
					return true;
				}
				if ( in_array( $lower, array( '0', 'false', 'no', 'off', '' ), true ) ) {
					return false;
				}
				break;
			default:
				return sanitize_text_field( $raw_value );
		}

		$warnings[] = sprintf(
			/* translators: %s: Brevo attribute name */
			__( 'Attribute %s omitted: invalid format.', 'sobi-forms' ),
			$name
		);

		return null;
	}

	/**
	 * @param string $value Phone string.
	 * @return bool
	 */
	private static function is_valid_international_phone( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || '+' !== $value[0] ) {
			return false;
		}

		$digits = preg_replace( '/[^\d]/', '', substr( $value, 1 ) );

		return is_string( $digits ) && strlen( $digits ) >= 8 && strlen( $digits ) <= 15;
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
	 * @param array<string, mixed>|null $snapshot Optional request snapshot for DOI log routing.
	 * @return string
	 */
	private static function log_destination_for_snapshot( $snapshot ) {
		if ( is_array( $snapshot ) && 'double_opt_in' === sanitize_key( (string) ( $snapshot['mode'] ?? '' ) ) ) {
			return self::LOG_DESTINATION_DOI;
		}

		return self::LOG_DESTINATION;
	}

	/**
	 * @param array<string, mixed> $log_context Log context.
	 * @param string               $message     Skip reason.
	 * @param array<string, mixed> $snapshot    Optional snapshot for destination routing.
	 */
	private static function log_skipped( $log_context, $message, $snapshot = null ) {
		Sobiforms_Webhook_Log::insert_skipped(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => self::log_destination_for_snapshot( $snapshot ),
				'error_message'   => $message,
				'request_meta'    => self::request_meta( $log_context, null, $snapshot ),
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
		self::log_skipped( $log_context, $message, null );
	}

	/**
	 * @param array<string, mixed>   $log_context Log context.
	 * @param array<int, string>     $warnings    Warning messages.
	 * @param array<string, mixed>   $snapshot    Request snapshot.
	 */
	private static function log_warning( $log_context, $warnings, $snapshot ) {
		Sobiforms_Webhook_Log::insert_warning(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => self::log_destination_for_snapshot( $snapshot ),
				'error_message'   => implode( ' ', array_map( 'sanitize_text_field', $warnings ) ),
				'request_meta'    => self::request_meta( $log_context, $warnings, $snapshot ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $log_context Log context.
	 * @param array<string, mixed> $snapshot    Request snapshot.
	 * @param array<string, mixed> $result      API result.
	 */
	private static function log_failed( $log_context, $snapshot, $result ) {
		Sobiforms_Webhook_Log::insert_failure(
			array(
				'form_id'         => (int) ( $log_context['form_id'] ?? 0 ),
				'submission_id'   => (int) ( $log_context['submission_id'] ?? 0 ),
				'destination_url' => self::log_destination_for_snapshot( $snapshot ),
				'payload'         => $snapshot,
				'http_status'     => (int) ( $result['http_status'] ?? 0 ),
				'error_message'   => (string) ( $result['error_message'] ?? __( 'Brevo delivery failed.', 'sobi-forms' ) ),
				'request_meta'    => self::request_meta( $log_context, null, $snapshot ),
			)
		);
	}

	/**
	 * @param array<string, mixed>        $log_context Log context.
	 * @param array<int, string>|null     $warnings    Optional warnings.
	 * @param array<string, mixed>|null     $snapshot    Optional snapshot for mode metadata.
	 * @return array<string, mixed>
	 */
	private static function request_meta( $log_context, $warnings = null, $snapshot = null ) {
		$meta = array(
			'connector'     => self::CONNECTOR,
			'automation_id' => sanitize_key( (string) ( $log_context['automation_id'] ?? '' ) ),
			'list_id'       => absint( $log_context['list_id'] ?? 0 ),
		);

		if ( is_array( $warnings ) && ! empty( $warnings ) ) {
			$meta['warnings'] = array_values( $warnings );
		}

		if ( is_array( $snapshot ) && 'double_opt_in' === sanitize_key( (string) ( $snapshot['mode'] ?? '' ) ) ) {
			$meta['mode'] = 'double_opt_in';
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
	 * @param string                    $method HTTP method.
	 * @param string                    $path   API path.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @param array<string, mixed>      $query  Query args.
	 * @param string|null               $api_key Optional API key override.
	 * @return array{ok: bool, http_status: int, error_message: string, data: mixed}
	 */
	private static function request( $method, $path, $body = null, $query = array(), $api_key = null ) {
		$key = is_string( $api_key ) && '' !== $api_key ? $api_key : self::get_api_key();
		if ( '' === $key ) {
			return self::error_result( __( 'Brevo API key is not configured.', 'sobi-forms' ) );
		}

		$url = self::API_BASE . $path;
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'api-key'      => $key,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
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

		$message = self::parse_api_error( $data, $http_status, $raw_body );

		return array(
			'ok'            => false,
			'http_status'   => $http_status,
			'error_message' => $message,
			'data'          => $data,
		);
	}

	/**
	 * @param mixed  $data        Decoded JSON.
	 * @param int    $http_status HTTP status.
	 * @param string $raw_body    Raw response.
	 * @return string
	 */
	private static function parse_api_error( $data, $http_status, $raw_body ) {
		if ( is_array( $data ) ) {
			if ( ! empty( $data['message'] ) ) {
				$message = sanitize_text_field( (string) $data['message'] );
				if ( 400 === $http_status && preg_match( "/attribute '([^']+)'/i", $message, $matches ) ) {
					return sprintf(
						/* translators: %s: attribute name */
						__( 'Brevo Error: Attribute %s does not exist.', 'sobi-forms' ),
						sanitize_text_field( $matches[1] )
					);
				}

				return 'Brevo Error: ' . $message;
			}

			if ( ! empty( $data['code'] ) ) {
				return 'Brevo Error: ' . sanitize_text_field( (string) $data['code'] );
			}
		}

		if ( '' !== $raw_body ) {
			return 'Brevo Error: ' . sanitize_text_field( wp_html_excerpt( $raw_body, 200, '…' ) );
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'Brevo Error: HTTP %d.', 'sobi-forms' ),
			$http_status
		);
	}

	/**
	 * @return array{ok: bool, templates: array<int, array{id: int, name: string, subject: string}>, message: string}
	 */
	public static function fetch_doi_templates() {
		$cached = get_transient( 'sobiforms_brevo_doi_templates' );
		if ( is_array( $cached ) ) {
			return array(
				'ok'        => true,
				'templates' => $cached,
				'message'   => '',
			);
		}

		$result = self::request(
			'GET',
			'/smtp/templates',
			null,
			array(
				'templateStatus' => 'true',
				'limit'            => 100,
				'sort'             => 'desc',
			)
		);

		if ( ! $result['ok'] || ! is_array( $result['data'] ) ) {
			$message = isset( $result['error_message'] ) && '' !== $result['error_message']
				? (string) $result['error_message']
				: __( 'Could not load Brevo DOI templates.', 'sobi-forms' );

			return array(
				'ok'        => false,
				'templates' => array(),
				'message'   => $message,
			);
		}

		$templates = array();
		foreach ( (array) ( $result['data']['templates'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = absint( $row['id'] ?? 0 );
			if ( ! $id || empty( $row['isActive'] ) ) {
				continue;
			}

			$detail = self::request( 'GET', '/smtp/templates/' . $id );
			if ( ! $detail['ok'] || ! is_array( $detail['data'] ) || empty( $detail['data']['doiTemplate'] ) ) {
				continue;
			}

			$templates[] = array(
				'id'      => $id,
				'name'    => sanitize_text_field( (string) ( $detail['data']['name'] ?? '' ) ),
				'subject' => sanitize_text_field( (string) ( $detail['data']['subject'] ?? '' ) ),
			);
		}

		set_transient( 'sobiforms_brevo_doi_templates', $templates, self::CACHE_TTL );

		return array(
			'ok'        => true,
			'templates' => $templates,
			'message'   => '',
		);
	}

	/**
	 * AJAX: list picker data for builder.
	 */
	public static function ajax_lists() {
		self::ajax_require_cap();

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Brevo in Settings first.', 'sobi-forms' ) ), 400 );
		}

		$result = self::fetch_lists();
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		wp_send_json_success( array( 'lists' => $result['lists'] ) );
	}

	/**
	 * AJAX: attribute metadata for builder mapping.
	 */
	public static function ajax_attributes() {
		self::ajax_require_cap();

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Brevo in Settings first.', 'sobi-forms' ) ), 400 );
		}

		$attributes = self::get_attributes();
		if ( empty( $attributes ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not load Brevo attributes.', 'sobi-forms' ) ) );
		}

		wp_send_json_success( array( 'attributes' => $attributes ) );
	}

	/**
	 * AJAX: DOI-capable transactional templates for builder.
	 */
	public static function ajax_doi_templates() {
		self::ajax_require_cap();

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Brevo in Settings first.', 'sobi-forms' ) ), 400 );
		}

		$result = self::fetch_doi_templates();
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		wp_send_json_success( array( 'templates' => $result['templates'] ) );
	}

	/**
	 * AJAX: Run test — real contact upsert or DOI for admin email.
	 */
	public static function ajax_automation_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_brevo_automation_test', 'nonce' );

		if ( ! self::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Connect Brevo in Settings first.', 'sobi-forms' ) ) );
		}

		$list_id = isset( $_POST['list_id'] ) ? absint( wp_unslash( $_POST['list_id'] ) ) : 0;
		if ( $list_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Select a Brevo list.', 'sobi-forms' ) ) );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			$user  = wp_get_current_user();
			$email = sanitize_email( (string) $user->user_email );
		}
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid test email address.', 'sobi-forms' ) ) );
		}

		$double_opt_in   = ! empty( $_POST['double_opt_in'] );
		$template_id     = isset( $_POST['template_id'] ) ? absint( wp_unslash( $_POST['template_id'] ) ) : 0;
		$redirection_url = isset( $_POST['redirection_url'] )
			? self::sanitize_doi_redirection_url( wp_unslash( $_POST['redirection_url'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_doi_redirection_url().
			: '';

		if ( $double_opt_in && ( $template_id <= 0 || '' === $redirection_url ) ) {
			wp_send_json_error( array( 'message' => __( 'Select a DOI template and redirect URL.', 'sobi-forms' ) ) );
		}

		$started = microtime( true );
		if ( $double_opt_in ) {
			$result = self::double_opt_in_contact(
				$email,
				array( $list_id ),
				$template_id,
				$redirection_url,
				array()
			);
		} else {
			$result = self::upsert_contact(
				$email,
				array( $list_id ),
				array()
			);
		}

		$ms = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( $result['ok'] ) {
			wp_send_json_success(
				array(
					'http_status' => $result['http_status'],
					'ms'          => $ms,
					'email'       => $email,
					'outcome'     => self::automation_test_outcome( $result, $double_opt_in ),
				)
			);
		}

		$message = (string) ( $result['error_message'] ?? '' );
		if ( 401 === (int) ( $result['http_status'] ?? 0 ) ) {
			$message = self::append_outbound_ip_hint( $message );
		}
		if ( '' === $message ) {
			$message = __( 'Could not add contact to Brevo.', 'sobi-forms' );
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
	 * Map Brevo upsert HTTP status to a test-panel outcome slug.
	 *
	 * @param array{ok?: bool, http_status?: int} $result        API result.
	 * @param bool                                $double_opt_in Whether DOI mode was used.
	 * @return string created|updated|doi_sent
	 */
	private static function automation_test_outcome( array $result, $double_opt_in ) {
		if ( $double_opt_in ) {
			return 'doi_sent';
		}

		if ( 201 === (int) ( $result['http_status'] ?? 0 ) ) {
			return 'created';
		}

		return 'updated';
	}

	/**
	 * Capability + nonce check for read-only Brevo AJAX.
	 */
	private static function ajax_require_cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'sobi-forms' ) ), 403 );
		}

		check_ajax_referer( 'sobiforms_brevo_ajax', 'nonce' );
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
