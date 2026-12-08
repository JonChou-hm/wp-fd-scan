<?php
/**
 * Universal, self-healing submission engine supporting WPForms, Divi 4/5,
 * Contact Form 7, Elementor Pro, Gravity Forms, Fluent Forms, and Forminator.
 *
 * @package FairShare\MiaaloConnector
 */

namespace FairShare\MiaaloConnector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sender {

	public function register_hooks() {
		add_action( 'wpforms_process_complete', array( $this, 'handle_wpforms_submission' ), 10, 4 );
		add_action( 'et_pb_contact_form_submit', array( $this, 'handle_divi_submission' ), 10, 3 );
		add_action( 'wpcf7_mail_sent', array( $this, 'handle_cf7_submission' ), 10, 1 );
		add_action( 'elementor_pro/forms/new_record', array( $this, 'handle_elementor_submission' ), 10, 2 );
		add_action( 'gform_after_submission', array( $this, 'handle_gf_submission' ), 10, 2 );
		add_action( 'fluentform/submission_inserted', array( $this, 'handle_fluentform_submission' ), 10, 3 );
		add_action( 'forminator_custom_form_submit_before_set_fields', array( $this, 'handle_forminator_submission' ), 10, 3 );
		add_action( Plugin::CRON_HOOK, array( $this, 'process_retry_queue' ) );
	}

	public function handle_wpforms_submission( $fields, $entry, $form_data, $entry_id ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_form_id = isset( $form_data['id'] ) ? absint( $form_data['id'] ) : 0;

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'wpforms' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_form_id !== $source['id'] ) {
				return;
			}

			$normalized = array();
			if ( is_array( $fields ) ) {
				foreach ( $fields as $fid => $f_data ) {
					$normalized[ (string) $fid ] = array(
						'type'  => isset( $f_data['type'] ) ? strtolower( (string) $f_data['type'] ) : '',
						'label' => isset( $f_data['name'] ) ? strtolower( (string) $f_data['name'] ) : '',
						'value' => isset( $f_data['value'] ) ? (string) $f_data['value'] : '',
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_form_id, absint( $entry_id ), 'wpforms' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated WPForms exception: ' . $e->getMessage(), 0, absint( $entry_id ) );
		}
	}

	public function handle_divi_submission( $processed_fields_values, $et_contact_error, $contact_form_info ) {
		try {
			if ( true === $et_contact_error ) {
				return;
			}
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_post_id = isset( $contact_form_info['post_id'] ) ? absint( $contact_form_info['post_id'] ) : absint( get_the_ID() );

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'divi' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_post_id > 0 && $current_post_id !== $source['id'] ) {
				return;
			}

			$normalized = array();
			if ( is_array( $processed_fields_values ) ) {
				foreach ( $processed_fields_values as $fkey => $f_data ) {
					$normalized[ strtolower( (string) $fkey ) ] = array(
						'type'  => '',
						'label' => isset( $f_data['label'] ) ? strtolower( (string) $f_data['label'] ) : strtolower( (string) $fkey ),
						'value' => isset( $f_data['value'] ) ? (string) $f_data['value'] : '',
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_post_id, 0, 'divi' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated Divi exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	public function handle_cf7_submission( $contact_form ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) || ! class_exists( 'WPCF7_Submission' ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_form_id = is_object( $contact_form ) && method_exists( $contact_form, 'id' ) ? absint( $contact_form->id() ) : 0;

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'cf7' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_form_id !== $source['id'] ) {
				return;
			}

			$submission = \WPCF7_Submission::get_instance();
			if ( ! $submission ) {
				return;
			}
			$posted     = $submission->get_posted_data();
			$normalized = array();
			if ( is_array( $posted ) ) {
				foreach ( $posted as $k => $v ) {
					if ( 0 === strpos( (string) $k, '_wpcf7' ) ) {
						continue;
					}
					$val = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
					$normalized[ strtolower( (string) $k ) ] = array(
						'type'  => '',
						'label' => strtolower( (string) $k ),
						'value' => $val,
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_form_id, 0, 'cf7' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated CF7 exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	public function handle_elementor_submission( $record, $handler ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) || ! is_object( $record ) ) {
				return;
			}
			$source = $this->resolve_form_source( $settings );
			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'elementor' !== $source['provider'] ) {
				return;
			}
			$raw_fields = $record->get( 'fields' );
			$normalized = array();
			if ( is_array( $raw_fields ) ) {
				foreach ( $raw_fields as $fid => $f_data ) {
					$normalized[ strtolower( (string) $fid ) ] = array(
						'type'  => strtolower( (string) ( $f_data['type'] ?? '' ) ),
						'label' => strtolower( (string) ( $f_data['title'] ?? $fid ) ),
						'value' => (string) ( $f_data['value'] ?? '' ),
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, 0, 0, 'elementor' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated Elementor exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	public function handle_gf_submission( $entry, $form ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_form_id = isset( $form['id'] ) ? absint( $form['id'] ) : 0;

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'gf' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_form_id !== $source['id'] ) {
				return;
			}

			$normalized = array();
			if ( ! empty( $form['fields'] ) && is_array( $form['fields'] ) ) {
				foreach ( $form['fields'] as $field ) {
					$fid   = (string) $field->id;
					$value = function_exists( 'rgar' ) ? (string) rgar( $entry, $fid ) : (string) ( $entry[ $fid ] ?? '' );
					$normalized[ $fid ] = array(
						'type'  => strtolower( (string) ( $field->type ?? '' ) ),
						'label' => strtolower( (string) ( $field->label ?? '' ) ),
						'value' => $value,
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_form_id, absint( $entry['id'] ?? 0 ), 'gf' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated GF exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	public function handle_fluentform_submission( $entry_id, $form_data, $form ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_form_id = is_object( $form ) ? absint( $form->id ?? 0 ) : 0;

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'fluentform' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_form_id !== $source['id'] ) {
				return;
			}

			$normalized = array();
			if ( is_array( $form_data ) ) {
				foreach ( $form_data as $k => $v ) {
					$val = is_array( $v ) ? implode( ' ', $v ) : (string) $v;
					$normalized[ strtolower( (string) $k ) ] = array(
						'type'  => '',
						'label' => strtolower( (string) $k ),
						'value' => $val,
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_form_id, absint( $entry_id ), 'fluentform' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated FluentForm exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	public function handle_forminator_submission( $entry, $form_id, $field_data_array ) {
		try {
			$settings = get_option( Plugin::OPTION_KEY, array() );
			if ( empty( $settings['enabled'] ) ) {
				return;
			}
			$source          = $this->resolve_form_source( $settings );
			$current_form_id = absint( $form_id );

			if ( '' !== $source['provider'] && 'all' !== $source['provider'] && 'forminator' !== $source['provider'] ) {
				return;
			}
			if ( $source['id'] > 0 && $current_form_id !== $source['id'] ) {
				return;
			}

			$normalized = array();
			if ( is_array( $field_data_array ) ) {
				foreach ( $field_data_array as $item ) {
					$fid = strtolower( (string) ( $item['name'] ?? '' ) );
					if ( '' === $fid ) {
						continue;
					}
					$val = is_array( $item['value'] ?? '' ) ? implode( ' ', $item['value'] ) : (string) ( $item['value'] ?? '' );
					$normalized[ $fid ] = array(
						'type'  => '',
						'label' => $fid,
						'value' => $val,
					);
				}
			}
			$this->dispatch_normalized_fields( $settings, $normalized, $current_form_id, 0, 'forminator' );
		} catch ( \Throwable $e ) {
			$this->record_event( false, 'Isolated Forminator exception: ' . $e->getMessage(), 0, 0 );
		}
	}

	private function dispatch_normalized_fields( array $settings, array $normalized_fields, $form_or_post_id, $entry_id, $event_provider = '' ) {
		if ( ! empty( $settings['spam_enabled'] ) ) {
			$spam_check = Spam_Guard::inspect( $settings, $normalized_fields, $event_provider, $form_or_post_id, $entry_id );
			if ( ! empty( $spam_check['blocked'] ) ) {
				Spam_Guard::log_blocked( $spam_check['reason'], $normalized_fields, $event_provider, $form_or_post_id, $entry_id );
				$this->record_event( false, 'Blocked spam (API credit saved): ' . $spam_check['reason'], $form_or_post_id, $entry_id );
				return;
			}
		}

		$api_key      = Crypto::get_api_key( $settings );
		$endpoint_url = Crypto::get_endpoint_url( $settings );

		if ( '' === $api_key || '' === $endpoint_url ) {
			$this->record_event( false, 'Missing API Key or Endpoint URL.', $form_or_post_id, $entry_id );
			return;
		}

		$connections = $this->get_form_connections( $settings );
		$auto_91     = ! empty( $settings['phone_prefix_91'] );
		$smart_fb    = ! isset( $settings['smart_fallback'] ) || ! empty( $settings['smart_fallback'] );
		$timeout     = isset( $settings['timeout'] ) ? absint( $settings['timeout'] ) : 10;

		foreach ( $connections as $conn ) {
			if ( isset( $conn['enabled'] ) && empty( $conn['enabled'] ) ) {
				continue;
			}

			$source = $this->parse_form_source( $conn['form_source'] ?? '' );
			if ( 'all' !== $source['provider'] && '' !== $event_provider && $source['provider'] !== $event_provider ) {
				continue;
			}
			if ( 'all' !== $source['provider'] && $source['id'] > 0 && absint( $form_or_post_id ) > 0 && absint( $form_or_post_id ) !== $source['id'] ) {
				continue;
			}

			$payload     = array( 'api_key' => $api_key );
			$mappings    = isset( $conn['field_mappings'] ) && is_array( $conn['field_mappings'] ) ? $conn['field_mappings'] : array();
			$is_all_mode = ( 'all' === $source['provider'] );

			if ( $is_all_mode ) {
				foreach ( array( 'name' => 'text', 'phone' => 'digits', 'email' => 'email', 'message' => 'textarea' ) as $k => $fmt ) {
					$val = $this->format_value( $this->find_fallback_field_value( $normalized_fields, $k, $fmt ), $fmt, $auto_91 );
					if ( '' !== $val ) {
						$payload[ $k ] = $val;
					}
				}
			} else {
				$skip_conn = false;
				foreach ( $mappings as $row ) {
					$key      = isset( $row['payload_key'] ) ? sanitize_key( $row['payload_key'] ) : '';
					$field_id = isset( $row['field_id'] ) ? strtolower( sanitize_text_field( (string) $row['field_id'] ) ) : '';
					$format   = isset( $row['format'] ) ? sanitize_key( $row['format'] ) : 'text';
					$required = ! empty( $row['required'] ) ? 1 : 0;

					if ( '' === $key || '' === $field_id ) {
						continue;
					}

					if ( isset( $normalized_fields[ $field_id ]['value'] ) ) {
						$raw_val = (string) $normalized_fields[ $field_id ]['value'];
					} elseif ( $smart_fb ) {
						$raw_val = $this->find_fallback_field_value( $normalized_fields, $key, $format );
					} else {
						$raw_val = '';
					}

					$formatted_val = $this->format_value( $raw_val, $format, $auto_91 );

					if ( $required && '' === $formatted_val ) {
						$this->record_event(
							false,
							sprintf( 'Skipped: required field "%s" (%s) was empty.', $key, $field_id ),
							$form_or_post_id,
							$entry_id
						);
						$skip_conn = true;
						break;
					}

					if ( '' !== $formatted_val || in_array( $key, array( 'name', 'phone' ), true ) ) {
						$payload[ $key ] = $formatted_val;
					}
				}
				if ( $skip_conn ) {
					continue;
				}

				if ( empty( $mappings ) && $smart_fb ) {
					foreach ( array( 'name' => 'text', 'phone' => 'digits', 'email' => 'email', 'message' => 'textarea' ) as $k => $fmt ) {
						$val = $this->format_value( $this->find_fallback_field_value( $normalized_fields, $k, $fmt ), $fmt, $auto_91 );
						if ( '' !== $val ) {
							$payload[ $k ] = $val;
						}
					}
				}
			}

			$result = $this->send_payload( $endpoint_url, $payload, $timeout, $form_or_post_id, $entry_id );
			if ( empty( $result['success'] ) && ! empty( $result['retryable'] ) && ! empty( $settings['auto_retry'] ) ) {
				$this->enqueue_retry( $endpoint_url, $payload, $form_or_post_id, $entry_id );
			}
		}
	}

	private function get_form_connections( array $settings ) {
		if ( ! empty( $settings['form_connections'] ) && is_array( $settings['form_connections'] ) ) {
			return $settings['form_connections'];
		}
		return array(
			array(
				'enabled'        => 1,
				'form_source'    => ! empty( $settings['form_source'] ) ? (string) $settings['form_source'] : ( ! empty( $settings['form_id'] ) ? 'wpforms:' . absint( $settings['form_id'] ) : 'all' ),
				'field_mappings' => isset( $settings['field_mappings'] ) && is_array( $settings['field_mappings'] ) ? $settings['field_mappings'] : array(),
			),
		);
	}

	private function resolve_form_source( array $settings ) {
		if ( ! empty( $settings['form_connections'] ) && is_array( $settings['form_connections'] ) && count( $settings['form_connections'] ) > 1 ) {
			return array( 'provider' => 'all', 'id' => 0 );
		}
		if ( ! empty( $settings['form_connections'][0]['form_source'] ) ) {
			return $this->parse_form_source( (string) $settings['form_connections'][0]['form_source'] );
		}
		$raw = isset( $settings['form_source'] ) ? (string) $settings['form_source'] : '';
		if ( '' === $raw && ! empty( $settings['form_id'] ) ) {
			$raw = 'wpforms:' . absint( $settings['form_id'] );
		}
		return $this->parse_form_source( $raw );
	}

	private function parse_form_source( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw || '0' === $raw || 'all' === $raw ) {
			return array( 'provider' => 'all', 'id' => 0 );
		}
		$parts = explode( ':', $raw, 3 );
		return array(
			'provider' => sanitize_key( $parts[0] ?? '' ),
			'id'       => isset( $parts[1] ) ? absint( $parts[1] ) : 0,
		);
	}

	private function find_fallback_field_value( array $fields, $key, $format ) {
		foreach ( $fields as $f ) {
			$type  = $f['type'] ?? '';
			$label = $f['label'] ?? '';
			$val   = $f['value'] ?? '';

			if ( '' === $val ) {
				continue;
			}

			if ( 'name' === $key && ( 'name' === $type || false !== strpos( $label, 'name' ) ) ) {
				return $val;
			}
			if ( ( 'phone' === $key || 'digits' === $format ) && ( 'phone' === $type || 'tel' === $type || false !== strpos( $label, 'phone' ) || false !== strpos( $label, 'mobile' ) || false !== strpos( $label, 'whatsapp' ) || false !== strpos( $label, 'tel' ) ) ) {
				return $val;
			}
			if ( ( 'email' === $key || 'email' === $format ) && ( 'email' === $type || false !== strpos( $label, 'email' ) ) ) {
				return $val;
			}
			if ( ( 'message' === $key || 'textarea' === $format ) && ( 'textarea' === $type || false !== strpos( $label, 'message' ) || false !== strpos( $label, 'enquiry' ) || false !== strpos( $label, 'comment' ) ) ) {
				return $val;
			}
			if ( sanitize_key( str_replace( ' ', '_', $label ) ) === $key ) {
				return $val;
			}
		}

		return '';
	}

	public function format_value( $value, $format, $auto_91 = false ) {
		switch ( $format ) {
			case 'digits':
				$digits = preg_replace( '/\D/', '', $value );
				if ( $auto_91 ) {
					if ( 11 === strlen( $digits ) && '0' === $digits[0] ) {
						$digits = substr( $digits, 1 );
					}
					if ( 10 === strlen( $digits ) ) {
						$digits = '91' . $digits;
					}
				}
				return $digits;
			case 'email':
				return sanitize_email( $value );
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'number':
				return (string) intval( $value );
			default:
				return sanitize_text_field( $value );
		}
	}

	public function send_payload( $endpoint_url, array $payload, $timeout = 10, $form_id = 0, $entry_id = 0 ) {
		$endpoint_url = trim( (string) $endpoint_url );
		$parsed       = wp_parse_url( $endpoint_url );

		if ( empty( $parsed['scheme'] ) || 'https' !== strtolower( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			$msg = 'Blocked: Endpoint URL must be a valid https:// URL.';
			$this->record_event( false, $msg, $form_id, $entry_id );
			return array( 'success' => false, 'message' => $msg, 'retryable' => false );
		}

		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $endpoint_url ) ) {
			$msg = 'Blocked by SSRF guard: Endpoint URL resolves to a private or restricted IP/port.';
			$this->record_event( false, $msg, $form_id, $entry_id );
			return array( 'success' => false, 'message' => $msg, 'retryable' => false );
		}

		$response = wp_safe_remote_post(
			esc_url_raw( $endpoint_url ),
			array(
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'User-Agent'   => 'Miaalo-Connector/' . Plugin::VERSION,
				),
				'body'        => wp_json_encode( $payload ),
				'timeout'     => max( 5, min( 20, absint( $timeout ) ) ),
				'redirection' => 0,
				'sslverify'   => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$this->record_event( false, $err, $form_id, $entry_id );
			return array( 'success' => false, 'message' => $err, 'retryable' => true );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			$msg = sprintf( 'HTTP %d: Delivered successfully.', $code );
			$this->record_event( true, $msg, $form_id, $entry_id );
			return array( 'success' => true, 'message' => $msg, 'retryable' => false );
		}

		$retryable = ( $code >= 500 || 429 === $code || 408 === $code );
		$msg       = sprintf( 'HTTP %d: %s', $code, wp_strip_all_tags( substr( $body, 0, 160 ) ) );
		$this->record_event( false, $msg, $form_id, $entry_id );
		return array( 'success' => false, 'message' => $msg, 'retryable' => $retryable );
	}

	private function enqueue_retry( $endpoint_url, array $payload, $form_id, $entry_id ) {
		$queue = get_option( Plugin::QUEUE_KEY, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}

		$encrypted_body = Crypto::encrypt( wp_json_encode( $payload ) );
		if ( '' === $encrypted_body ) {
			return;
		}

		$queue[] = array(
			'endpoint_url'   => esc_url_raw( $endpoint_url ),
			'encrypted_body' => $encrypted_body,
			'form_id'        => absint( $form_id ),
			'entry_id'       => absint( $entry_id ),
			'attempts'       => 1,
			'queued_at'      => time(),
		);

		$queue = array_slice( $queue, -25 );
		update_option( Plugin::QUEUE_KEY, $queue, false );

		if ( ! wp_next_scheduled( Plugin::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 300, Plugin::CRON_HOOK );
		}
	}

	public function process_retry_queue() {
		try {
			$queue = get_option( Plugin::QUEUE_KEY, array() );
			if ( empty( $queue ) || ! is_array( $queue ) ) {
				return;
			}

			$settings  = get_option( Plugin::OPTION_KEY, array() );
			$timeout   = isset( $settings['timeout'] ) ? absint( $settings['timeout'] ) : 10;
			$remaining = array();
			$now       = time();

			foreach ( $queue as $item ) {
				$queued_at = isset( $item['queued_at'] ) ? (int) $item['queued_at'] : $now;
				if ( ( $now - $queued_at ) > ( 7 * DAY_IN_SECONDS ) ) {
					continue;
				}

				$json    = Crypto::decrypt( (string) ( $item['encrypted_body'] ?? '' ) );
				$payload = json_decode( $json, true );
				if ( ! is_array( $payload ) || empty( $item['endpoint_url'] ) ) {
					continue;
				}

				$res = $this->send_payload(
					$item['endpoint_url'],
					$payload,
					$timeout,
					absint( $item['form_id'] ?? 0 ),
					absint( $item['entry_id'] ?? 0 )
				);

				if ( empty( $res['success'] ) ) {
					$item['attempts'] = isset( $item['attempts'] ) ? ( (int) $item['attempts'] + 1 ) : 2;
					if ( $item['attempts'] <= 3 && ! empty( $res['retryable'] ) ) {
						$remaining[] = $item;
					} else {
						$this->maybe_send_failure_alert( $settings, $res['message'] ?? 'Persistent endpoint error' );
					}
				}
			}

			update_option( Plugin::QUEUE_KEY, $remaining, false );

			if ( ! empty( $remaining ) && ! wp_next_scheduled( Plugin::CRON_HOOK ) ) {
				wp_schedule_single_event( time() + 900, Plugin::CRON_HOOK );
			}
		} catch ( \Throwable $e ) {
			// Fail silently in background cron.
		}
	}

	private function maybe_send_failure_alert( array $settings, $error_detail ) {
		if ( empty( $settings['alert_on_failure'] ) ) {
			return;
		}
		if ( get_transient( 'miaalo_v5_alert_lock' ) ) {
			return;
		}
		set_transient( 'miaalo_v5_alert_lock', 1, DAY_IN_SECONDS );

		$admin_email = get_option( 'admin_email' );
		if ( ! is_email( $admin_email ) ) {
			return;
		}

		$subject = sprintf( '[%s] Miaalo Connector Alert', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
		$body    = sprintf(
			"Miaalo Connector could not deliver a form submission after multiple attempts.\n\nLast Error: %s\nSettings URL: %s\n",
			sanitize_text_field( $error_detail ),
			admin_url( 'options-general.php?page=' . Plugin::SLUG )
		);

		wp_mail( $admin_email, $subject, $body );
	}

	private function record_event( $success, $message, $form_id = 0, $entry_id = 0 ) {
		$entry = array(
			'success'   => (bool) $success,
			'message'   => sanitize_text_field( $message ),
			'form_id'   => absint( $form_id ),
			'entry_id'  => absint( $entry_id ),
			'timestamp' => current_time( 'mysql' ),
		);

		update_option( Plugin::STATUS_KEY, $entry, false );

		$logs = get_option( Plugin::LOG_KEY, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}
		array_unshift( $logs, $entry );
		$logs = array_slice( $logs, 0, 15 );
		update_option( Plugin::LOG_KEY, $logs, false );
	}
}
