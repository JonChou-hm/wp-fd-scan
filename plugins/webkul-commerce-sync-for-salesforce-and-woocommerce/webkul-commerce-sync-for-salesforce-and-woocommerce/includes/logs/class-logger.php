<?php
/**
 * Sync logger.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Logs;

use Webkul\SalesforceConnector\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Writes sync attempts to the database (secrets redacted). In debug mode entries are mirrored
 * to the WooCommerce logger (source "salesforce-connector").
 */
class Logger {

	/** @var Log_Repository */
	private $repo;

	/** @var Settings */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Log_Repository $repo     Repo.
	 * @param Settings       $settings Settings.
	 */
	public function __construct( Log_Repository $repo, Settings $settings ) {
		$this->repo     = $repo;
		$this->settings = $settings;
	}

	/**
	 * Recursively redact secrets.
	 *
	 * @param mixed $data Data.
	 * @return mixed
	 */
	public static function redact( $data ) {
		/**
		 * Keys whose values are replaced by "***" in logs.
		 *
		 * @since 1.0.0
		 * @param string[] $keys Lower-case keys.
		 */
		$keys = (array) apply_filters( 'wksfc_log_redact_keys', array( 'access_token', 'refresh_token', 'client_secret', 'password', 'authorization', 'code_verifier', 'token' ) );
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				$data[ $k ] = in_array( strtolower( (string) $k ), $keys, true ) ? '***' : self::redact( $v );
			}
		}
		return $data;
	}

	/**
	 * Write an entry.
	 *
	 * @param array $entry account_id, feed_id, wc_type, wc_id, sf_object, sf_id, action, event, status
	 *                     (success|error|filtered|skipped), message, request, response, extra, duration_ms.
	 * @return int Log id (0 when not stored).
	 */
	public function log( array $entry ) {
		$entry = wp_parse_args(
			$entry,
			array(
				'account_id'  => 0,
				'feed_id'     => 0,
				'wc_type'     => '',
				'wc_id'       => 0,
				'sf_object'   => '',
				'sf_id'       => '',
				'action'      => '',
				'event'       => '',
				'status'      => 'success',
				'message'     => '',
				'request'     => null,
				'response'    => null,
				'extra'       => null,
				'duration_ms' => 0,
			)
		);

		/**
		 * Filter a log entry before it is stored. Return false to skip.
		 *
		 * @since 1.0.0
		 * @param array|false $entry Entry.
		 */
		$entry = apply_filters( 'wksfc_log_entry', $entry );
		if ( ! is_array( $entry ) ) {
			return 0;
		}

		if ( $this->settings->get( 'debug_mode' ) && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log(
				'error' === $entry['status'] ? 'error' : 'info',
				sprintf( '[%s] %s #%d → %s %s: %s', $entry['event'], $entry['wc_type'], $entry['wc_id'], $entry['sf_object'], $entry['sf_id'], $entry['message'] ),
				array(
					'source'  => 'salesforce-connector',
					'request' => self::redact( $entry['request'] ),
				)
			);
		}

		if ( 'success' === $entry['status'] && ! $this->settings->get( 'log_successful' ) ) {
			return 0;
		}

		$row = array(
			'account_id'  => (int) $entry['account_id'],
			'feed_id'     => (int) $entry['feed_id'],
			'wc_type'     => substr( (string) $entry['wc_type'], 0, 30 ),
			'wc_id'       => (int) $entry['wc_id'],
			'sf_object'   => substr( (string) $entry['sf_object'], 0, 100 ),
			'sf_id'       => substr( (string) $entry['sf_id'], 0, 18 ),
			'action'      => substr( (string) $entry['action'], 0, 20 ),
			'event'       => substr( (string) $entry['event'], 0, 60 ),
			'status'      => substr( (string) $entry['status'], 0, 20 ),
			'message'     => wp_strip_all_tags( (string) $entry['message'] ),
			'request'     => null === $entry['request'] ? null : wp_json_encode( self::redact( $entry['request'] ) ),
			'response'    => null === $entry['response'] ? null : wp_json_encode( self::redact( $entry['response'] ) ),
			'extra'       => null === $entry['extra'] ? null : wp_json_encode( self::redact( $entry['extra'] ) ),
			'duration_ms' => (int) $entry['duration_ms'],
			'created_at'  => current_time( 'mysql', true ),
		);
		$id  = $this->repo->insert( $row );

		/**
		 * Fires after a log entry was stored.
		 *
		 * @since 1.0.0
		 * @param int   $id    Log id.
		 * @param array $entry Entry.
		 */
		do_action( 'wksfc_logged', $id, $entry );
		return $id;
	}
}
