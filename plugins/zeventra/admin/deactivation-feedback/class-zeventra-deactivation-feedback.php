<?php
/**
 * Deactivation feedback modal and remote submission.
 *
 * Collects a deactivation reason on plugins.php and sends it to the
 * Zeventra Feedback Collector at zeventra.zozothemes.com.
 * Feedback is not stored on the customer site.
 *
 * @package Zeventra
 */

namespace Zeventra\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugins-screen deactivation feedback for Zeventra.
 */
class Deactivation_Feedback {

	/**
	 * Remote feedback endpoint (Zeventra Feedback Collector).
	 *
	 * @var string
	 */
	const REMOTE_ENDPOINT = 'https://zeventra.zozothemes.com/wp-json/zeventra-feedback/v1/submissions';

	/**
	 * Payload schema version for the collector.
	 *
	 * @var int
	 */
	const FEEDBACK_SCHEMA_VERSION = 2;

	/**
	 * Max length for other_reason.
	 *
	 * @var int
	 */
	const OTHER_REASON_MAX = 1000;

	/**
	 * Max length for alternative_plugin_name.
	 *
	 * @var int
	 */
	const ALTERNATIVE_NAME_MAX = 200;

	/**
	 * AJAX action / nonce action.
	 *
	 * @var string
	 */
	const AJAX_ACTION = 'zeventra_deactivation_feedback';

	/**
	 * Plugin basename (e.g. zeventra/zeventra.php).
	 *
	 * @var string
	 */
	private $plugin_basename = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->plugin_basename = plugin_basename( \ZEVENTRA_PLUGIN_FILE );

		// Remove any previously stored local feedback if a legacy option exists.
		if ( false !== get_option( 'zeventra_deactivation_feedback', false ) ) {
			delete_option( 'zeventra_deactivation_feedback' );
		}

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'submit_deactivation_feedback' ) );
	}

	/**
	 * Allowed reason slugs (must match the modal radios and collector allow-list).
	 *
	 * @return string[]
	 */
	private function get_allowed_reasons() {
		return array(
			'not_using',
			'better_alternative',
			'missing_feature',
			'problem',
			'not_working',
			'difficult_to_use',
			'other',
		);
	}

	/**
	 * Enqueue modal assets on the plugins screen only.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'plugins.php' !== $hook_suffix ) {
			return;
		}

		$version = defined( 'ZEVENTRA_VERSION' ) ? \ZEVENTRA_VERSION : '1.0.0';

		wp_enqueue_style(
			'zeventra-deactivation-feedback',
			\ZEVENTRA_PLUGIN_URL . 'admin/assets/css/deactivation-feedback.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'zeventra-deactivation-feedback',
			\ZEVENTRA_PLUGIN_URL . 'admin/assets/js/deactivation-feedback.js',
			array( 'jquery' ),
			$version,
			true
		);

		wp_localize_script(
			'zeventra-deactivation-feedback',
			'ZeventraDeactivationFeedback',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( self::AJAX_ACTION ),
				'pluginBasename' => $this->plugin_basename,
				'i18n'           => array(
					'title'                   => __( 'Before You Deactivate Zeventra', 'zeventra' ),
					'intro'                   => __( 'We’d love to know why you’re deactivating the plugin. Your feedback helps us improve Zeventra.', 'zeventra' ),
					'privacy'                 => __( 'Submitting feedback sends your selected reason, optional comments, your site’s address, and plugin/WordPress/PHP version numbers to Zeventra’s feedback service.', 'zeventra' ),
					'question'                => __( 'Why are you deactivating Zeventra?', 'zeventra' ),
					'not_using'               => __( 'I’m not using the plugin right now', 'zeventra' ),
					'better_alternative'      => __( 'I found a better alternative', 'zeventra' ),
					'missing_feature'         => __( 'The plugin is missing a feature I need', 'zeventra' ),
					'problem'                 => __( 'I’m having a problem with the plugin', 'zeventra' ),
					'not_working'             => __( 'It’s not working as expected', 'zeventra' ),
					'difficult_to_use'        => __( 'The plugin is difficult to use', 'zeventra' ),
					'other'                   => __( 'Other', 'zeventra' ),
					'other_label'             => __( 'Tell us more', 'zeventra' ),
					'other_placeholder'       => __( 'Please tell us why you’re deactivating Zeventra…', 'zeventra' ),
					'alternative_label'       => __( 'Which alternative plugin are you using?', 'zeventra' ),
					'alternative_placeholder' => __( 'Enter the plugin name', 'zeventra' ),
					'skip'                    => __( 'Skip & Deactivate', 'zeventra' ),
					'submit'                  => __( 'Submit Feedback & Deactivate', 'zeventra' ),
					'submitting'              => __( 'Submitting…', 'zeventra' ),
					'close'                   => __( 'Close', 'zeventra' ),
					'select_reason'           => __( 'Please select a reason.', 'zeventra' ),
					'other_required'          => __( 'Please tell us why you are deactivating the plugin.', 'zeventra' ),
					'alternative_required'    => __( 'Please enter the alternative plugin name.', 'zeventra' ),
				),
			)
		);
	}

	/**
	 * Validate feedback and POST it to the collector.
	 *
	 * Remote failures never permanently block deactivation: the client still
	 * proceeds. Validation / capability failures return an error so the modal
	 * can stay open.
	 *
	 * @return void
	 */
	public function submit_deactivation_feedback() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'zeventra' ),
				),
				403
			);
		}

		check_ajax_referer( self::AJAX_ACTION, 'nonce' );

		$reason = isset( $_POST['reason'] )
			? sanitize_key( wp_unslash( $_POST['reason'] ) )
			: '';

		$other_reason = isset( $_POST['other_reason'] )
			? sanitize_textarea_field( wp_unslash( $_POST['other_reason'] ) )
			: '';

		$alternative = isset( $_POST['alternative_plugin_name'] )
			? sanitize_text_field( wp_unslash( $_POST['alternative_plugin_name'] ) )
			: '';

		if ( empty( $reason ) || ! in_array( $reason, $this->get_allowed_reasons(), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please select a reason.', 'zeventra' ),
				)
			);
		}

		if ( 'other' === $reason && '' === trim( $other_reason ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please tell us why you are deactivating the plugin.', 'zeventra' ),
				)
			);
		}

		if ( 'better_alternative' === $reason && '' === trim( $alternative ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please enter the alternative plugin name.', 'zeventra' ),
				)
			);
		}

		if ( strlen( $other_reason ) > self::OTHER_REASON_MAX ) {
			$other_reason = substr( $other_reason, 0, self::OTHER_REASON_MAX );
		}

		if ( strlen( $alternative ) > self::ALTERNATIVE_NAME_MAX ) {
			$alternative = substr( $alternative, 0, self::ALTERNATIVE_NAME_MAX );
		}

		$site_url = $this->normalize_site_url( home_url( '/' ) );
		if ( '' === $site_url ) {
			wp_send_json_error(
				array(
					'message' => __( 'Unable to determine a valid site URL for feedback.', 'zeventra' ),
				)
			);
		}

		$payload = array(
			'reason'                   => $reason,
			'other_reason'             => ( 'other' === $reason ) ? $other_reason : '',
			'alternative_plugin_name'  => ( 'better_alternative' === $reason ) ? $alternative : '',
			'site_url'                 => $site_url,
			'plugin_version'           => defined( 'ZEVENTRA_VERSION' ) ? \ZEVENTRA_VERSION : '',
			'wordpress_version'        => get_bloginfo( 'version' ),
			'php_version'              => PHP_VERSION,
			'feedback_schema_version'  => self::FEEDBACK_SCHEMA_VERSION,
			'submission_id'            => wp_generate_uuid4(),
		);

		$feedback_sent = $this->send_remote_feedback( $payload );

		wp_send_json_success(
			array(
				'feedback_sent' => (bool) $feedback_sent,
				'message'       => $feedback_sent
					? __( 'Thank you for your feedback.', 'zeventra' )
					: __( 'Feedback could not be sent. Continuing with deactivation.', 'zeventra' ),
			)
		);
	}

	/**
	 * Normalize home URL for the collector (metadata only; allows localhost).
	 *
	 * Does not use wp_http_validate_url() — that rejects localhost/private hosts
	 * for SSRF protection on outbound fetches. site_url is never fetched here.
	 *
	 * @param string $url Raw URL.
	 * @return string Normalized http(s) URL or empty string.
	 */
	private function normalize_site_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Whether temporary feedback diagnostics are enabled.
	 *
	 * Enable: define( 'ZEVENTRA_FEEDBACK_DEBUG', true ); in wp-config.php
	 * Or rely on WP_DEBUG + WP_DEBUG_LOG.
	 * Remove: delete the constant / disable WP_DEBUG_LOG when done.
	 *
	 * @return bool
	 */
	private function is_feedback_debug_enabled() {
		if ( defined( 'ZEVENTRA_FEEDBACK_DEBUG' ) && \ZEVENTRA_FEEDBACK_DEBUG ) {
			return true;
		}
		return ( defined( 'WP_DEBUG' ) && \WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && \WP_DEBUG_LOG );
	}

	/**
	 * Safe diagnostic log (no secrets, no comments, no full headers).
	 *
	 * @param string $message Message.
	 * @param array  $context Optional context (scalar values only).
	 * @return void
	 */
	private function log_feedback_debug( $message, $context = array() ) {
		if ( ! $this->is_feedback_debug_enabled() ) {
			return;
		}

		$parts = array( '[Zeventra Deactivation Feedback]', $message );
		if ( ! empty( $context ) && is_array( $context ) ) {
			$safe = array();
			foreach ( $context as $key => $value ) {
				if ( is_scalar( $value ) || null === $value ) {
					$safe[ sanitize_key( (string) $key ) ] = is_string( $value )
						? sanitize_text_field( $value )
						: $value;
				}
			}
			$parts[] = wp_json_encode( $safe );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated diagnostic.
		error_log( implode( ' ', $parts ) );
	}

	/**
	 * Best-effort HTTPS POST to the collector. Returns whether acceptance was confirmed.
	 *
	 * @param array $payload Sanitized payload.
	 * @return bool
	 */
	private function send_remote_feedback( $payload ) {
		$this->log_feedback_debug(
			'Submission attempt started.',
			array(
				'method' => 'POST',
				'dest'   => self::REMOTE_ENDPOINT,
				'reason' => isset( $payload['reason'] ) ? $payload['reason'] : '',
			)
		);

		$response = wp_remote_post(
			self::REMOTE_ENDPOINT,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'blocking'    => true,
				'sslverify'   => true,
				'headers'     => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode( $payload ),
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log_feedback_debug(
				'Collector request failed.',
				array(
					'error_code' => $response->get_error_code(),
					'accepted'   => 0,
				)
			);
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$msg  = ( is_array( $body ) && isset( $body['message'] ) )
			? sanitize_text_field( (string) $body['message'] )
			: '';

		if ( $code < 200 || $code >= 300 ) {
			$this->log_feedback_debug(
				'Collector rejected submission.',
				array(
					'http_status' => $code,
					'message'     => $msg,
					'accepted'    => 0,
				)
			);
			return false;
		}

		if ( ! is_array( $body ) || empty( $body['success'] ) ) {
			$this->log_feedback_debug(
				'Collector response missing success.',
				array(
					'http_status' => $code,
					'message'     => $msg,
					'accepted'    => 0,
				)
			);
			return false;
		}

		$this->log_feedback_debug(
			'Collector accepted submission.',
			array(
				'http_status' => $code,
				'accepted'    => 1,
			)
		);

		return true;
	}
}

if ( defined( 'ZEVENTRA_PLUGIN_FILE' ) ) {
	new Deactivation_Feedback();
}
