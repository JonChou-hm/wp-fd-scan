<?php
/**
 * DadsFam SMTP — Operations layer.
 *
 * A thin, UI-independent façade over the mailer, logger and diagnostics. Every
 * method takes a plain array of input and returns a plain array (or WP_Error),
 * with no echoing, no nonces and no wp_die(). That makes it safe to call from a
 * machine context — in particular the WordPress Abilities API, which is how an
 * AI assistant connected through an MCP plugin (such as WPVibe) discovers and
 * runs these actions on the site.
 *
 * Security model:
 *   • The ability layer gates every call behind a permission_callback that
 *     requires `manage_options`, so only administrators reach this class.
 *   • Read methods NEVER return the SMTP password. They report only whether a
 *     password is stored, so the secret can never leak through an AI transcript.
 *
 * @package DadsFam_Email_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stateless operations façade. All methods are static.
 */
class DFSMTP_Operations {

	/**
	 * Settings keys the operations layer is allowed to write, with the
	 * sanitiser used for each. Mirrors the admin Settings form exactly so the
	 * two entry points can never drift apart. `password` is handled separately
	 * because it must be encrypted at rest.
	 *
	 * @return array<string,callable>
	 */
	private static function writable_fields(): array {
		return array(
			'provider'               => static fn( $v ) => sanitize_key( (string) $v ),
			'host'                   => static fn( $v ) => sanitize_text_field( (string) $v ),
			'port'                   => static fn( $v ) => min( 65535, absint( $v ) ),
			'encryption'             => static fn( $v ) => sanitize_key( (string) $v ),
			'auth'                   => static fn( $v ) => (bool) $v,
			'username'               => static fn( $v ) => sanitize_text_field( (string) $v ),
			'from_name'              => static fn( $v ) => sanitize_text_field( (string) $v ),
			'from_email'             => static fn( $v ) => sanitize_email( (string) $v ),
			'reply_to'               => static fn( $v ) => sanitize_email( (string) $v ),
			'return_path'            => static fn( $v ) => sanitize_email( (string) $v ),
			'log_enabled'            => static fn( $v ) => (bool) $v,
			'log_retention_days'     => static fn( $v ) => min( 3650, absint( $v ) ),
			'failure_alert'          => static fn( $v ) => (bool) $v,
			'blocking_mode'          => static fn( $v ) => (bool) $v,
			'suppression_list'       => static fn( $v ) => sanitize_textarea_field( (string) $v ),
			'dkim_selector'          => static fn( $v ) => sanitize_key( (string) $v ),
			'keep_data_on_uninstall' => static fn( $v ) => (bool) $v,
		);
	}

	/**
	 * Strip the stored password out of a settings array and replace it with a
	 * boolean flag, so the secret is never returned to a caller.
	 *
	 * @param array $s Raw settings.
	 * @return array Safe settings.
	 */
	private static function mask_settings( array $s ): array {
		$has_password = ! empty( $s['password'] );
		unset( $s['password'] );
		$s['has_password'] = $has_password;
		return $s;
	}

	/**
	 * Current SMTP configuration, with the password masked.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$s = get_option( 'dfsmtp_settings', array() );
		return array(
			'settings' => self::mask_settings( is_array( $s ) ? $s : array() ),
		);
	}

	/**
	 * Update one or more SMTP settings. Only the keys present in $input are
	 * touched; everything else is left as it was. The password, if supplied, is
	 * encrypted before it is stored.
	 *
	 * @param array $input Partial settings to change.
	 * @return array|WP_Error Masked settings on success.
	 */
	public static function update_settings( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to change SMTP settings.', array( 'status' => 403 ) );
		}

		$existing = get_option( 'dfsmtp_settings', array() );
		$existing = is_array( $existing ) ? $existing : array();
		$merged   = $existing;
		$changed  = array();

		foreach ( self::writable_fields() as $key => $sanitize ) {
			if ( array_key_exists( $key, $input ) ) {
				$merged[ $key ] = $sanitize( $input[ $key ] );
				$changed[]      = $key;
			}
		}

		// Password is opt-in and encrypted at rest. An empty string is ignored
		// so a caller cannot wipe the password by omitting it.
		if ( array_key_exists( 'password', $input ) && '' !== (string) $input['password'] ) {
			$merged['password'] = DFSMTP_Encryption::encrypt( (string) $input['password'] );
			$changed[]          = 'password';
		}

		if ( empty( $changed ) ) {
			return new WP_Error( 'dfsmtp_no_changes', 'No recognised settings were supplied to update.', array( 'status' => 400 ) );
		}

		/** Documented in the free plugin's admin save handler. */
		$filtered = apply_filters( 'dfsmtp_save_settings', $merged, $existing );
		$filtered = is_array( $filtered ) ? $filtered : $merged;

		// Only what was asked for may change. The filter belongs to the
		// Settings form, and an add-on can rebuild its own keys there from the
		// form fields: PRO 2.1.x did, so with no form posted every PRO setting
		// (tracking, retries, the backup server) was reset by a call that only
		// meant to change, say, the From name (fixed in 2.2.0).
		foreach ( $existing as $key => $value ) {
			if ( ! in_array( $key, $changed, true ) ) {
				$filtered[ $key ] = $value;
			}
		}
		$merged = $filtered;

		update_option( 'dfsmtp_settings', $merged );
		DFSMTP_Mailer::instance()->flush_settings_cache();

		return array(
			'updated'  => $changed,
			'settings' => self::mask_settings( $merged ),
		);
	}

	/**
	 * List the built-in provider presets a site can choose from.
	 *
	 * @return array
	 */
	public static function list_providers(): array {
		$out = array();
		foreach ( DFSMTP_Mailer::all_providers() as $slug => $preset ) {
			$out[] = array(
				'slug'       => $slug,
				'label'      => isset( $preset['label'] ) ? wp_strip_all_tags( (string) $preset['label'] ) : $slug,
				'host'       => $preset['host'] ?? '',
				'port'       => isset( $preset['port'] ) ? (int) $preset['port'] : 587,
				// Presets keep it under "enc" (2.3.1: this read a key they never had).
				'encryption' => (string) ( $preset['enc'] ?? ( $preset['encryption'] ?? '' ) ),
			);
		}
		return array( 'providers' => $out );
	}

	/**
	 * Send a diagnostic test email through the configured SMTP account.
	 *
	 * @param array $input { @type string $to Optional recipient. }
	 * @return array|WP_Error
	 */
	public static function send_test( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to send test emails.', array( 'status' => 403 ) );
		}
		$to  = isset( $input['to'] ) ? (string) $input['to'] : '';
		$res = DFSMTP_Mailer::instance()->send_test_email( $to );
		return array(
			'sent'    => $res['ok'],
			'to'      => $res['to'],
			'message' => $res['message'],
			'log'     => $res['debug'],
		);
	}

	/**
	 * Probe the configured SMTP host without signing in or sending mail. When
	 * encryption is set, its certificate must be valid for the host (2.3.1).
	 *
	 * @return array
	 */
	public static function test_connection(): array {
		$res = DFSMTP_Mailer::instance()->run_connection_test();
		return array(
			'reachable'    => $res['ok'],
			'message'      => $res['message'],
			'log'          => $res['log'],
			'stage_failed' => $res['stage_failed'],
		);
	}

	/**
	 * Check the sender domain's SPF, DKIM, DMARC and MX DNS records.
	 *
	 * @param array $input { @type string $dkim_selector Optional selector override. }
	 * @return array
	 */
	public static function check_dns( array $input = array() ): array {
		$s      = get_option( 'dfsmtp_settings', array() );
		$s      = is_array( $s ) ? $s : array();
		$domain = DFSMTP_Admin::sender_domain( $s );

		$sel = isset( $input['dkim_selector'] ) ? sanitize_key( (string) $input['dkim_selector'] ) : sanitize_key( (string) ( $s['dkim_selector'] ?? 'default' ) );
		if ( '' === $sel ) {
			$sel = 'default';
		}

		$results = array();

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$mx            = @dns_get_record( $domain, DNS_MX );
		$results['mx'] = array(
			'pass'   => (bool) $mx,
			'detail' => $mx
				? implode( ', ', array_slice( array_map( static fn( $r ) => $r['target'] . ' (pri ' . $r['pri'] . ')', $mx ), 0, 3 ) )
				: sprintf( 'No MX records found for %s.', $domain ),
		);

		$spf            = DFSMTP_Admin::find_txt( $domain, 'v=spf1', true );
		$results['spf'] = array(
			'pass'   => '' !== $spf,
			'detail' => '' !== $spf ? substr( $spf, 0, 200 ) : sprintf( 'No SPF record. Suggested: v=spf1 a mx include:%s ~all', $domain ),
		);

		$dkim_host       = "{$sel}._domainkey.{$domain}";
		$dkim            = DFSMTP_Admin::find_txt_either( $dkim_host, array( 'v=DKIM1', 'k=rsa' ) );
		$results['dkim'] = array(
			'pass'   => $dkim,
			'detail' => $dkim ? "Valid DKIM key at {$dkim_host}" : "No DKIM record at {$dkim_host} (selector '{$sel}').",
		);

		$dmarc            = DFSMTP_Admin::find_txt( "_dmarc.{$domain}", 'v=DMARC1', true );
		$results['dmarc'] = array(
			'pass'   => '' !== $dmarc,
			'detail' => '' !== $dmarc ? substr( $dmarc, 0, 200 ) : sprintf( 'No DMARC record at _dmarc.%s', $domain ),
		);

		$passed = count( array_filter( $results, static fn( $r ) => $r['pass'] ) );

		return array(
			'domain'        => $domain,
			'dkim_selector' => $sel,
			'passed'        => $passed,
			'total'         => count( $results ),
			'checks'        => $results,
		);
	}

	/**
	 * Compute the deliverability score (0–100) the same way the admin dashboard
	 * does: SMTP configured (20), SPF/DKIM/DMARC (15 each), send success (20).
	 *
	 * @return array
	 */
	public static function deliverability_score(): array {
		$s      = get_option( 'dfsmtp_settings', array() );
		$s      = is_array( $s ) ? $s : array();
		$domain = DFSMTP_Admin::sender_domain( $s );
		$sel    = sanitize_key( (string) ( $s['dkim_selector'] ?? 'default' ) );
		if ( '' === $sel ) {
			$sel = 'default';
		}

		$score = 0;
		$max   = 0;
		$items = array();

		$max       += 20;
		$configured = ( ! empty( $s['host'] ) && ! empty( $s['from_email'] ) );
		$score     += $configured ? 20 : 0;
		$items[]    = array(
			'label'  => $configured ? 'SMTP configured' : 'SMTP not fully configured',
			'pass'   => $configured,
			'points' => $configured ? 20 : 0,
			'max'    => 20,
		);

		$checks = array(
			'SPF record'           => (bool) DFSMTP_Admin::find_txt( $domain, 'v=spf1', true ),
			"DKIM record ({$sel})" => DFSMTP_Admin::find_txt_either( "{$sel}._domainkey.{$domain}", array( 'v=DKIM1', 'k=rsa' ) ),
			'DMARC record'         => (bool) DFSMTP_Admin::find_txt( "_dmarc.{$domain}", 'v=DMARC1', true ),
		);
		foreach ( $checks as $label => $pass ) {
			$max    += 15;
			$score  += $pass ? 15 : 0;
			$items[] = array(
				'label'  => $label,
				'pass'   => $pass,
				'points' => $pass ? 15 : 0,
				'max'    => 15,
			);
		}

		$max    += 20;
		$counts  = DFSMTP_Logger::instance()->get_status_counts();
		$tot     = $counts['sent'] + $counts['failed'];
		$rate    = 0 < $tot ? (int) round( ( $counts['sent'] / $tot ) * 20 ) : 20;
		$score  += $rate;
		$items[] = array(
			'label'  => 0 < $tot ? sprintf( 'Send success rate (%d/%d delivered)', $counts['sent'], $tot ) : 'No sends recorded yet',
			'pass'   => ( 0 === $tot || 0 === $counts['failed'] ),
			'points' => $rate,
			'max'    => 20,
		);

		$pct = 0 < $max ? (int) round( ( $score / $max ) * 100 ) : 0;

		return array(
			'score'   => $score,
			'max'     => $max,
			'percent' => $pct,
			'domain'  => $domain,
			'items'   => $items,
		);
	}

	/**
	 * Sending statistics: today, last 7 days, per-day breakdown and per-provider
	 * totals.
	 *
	 * @return array
	 */
	public static function get_stats(): array {
		$logger = DFSMTP_Logger::instance();
		return array(
			'totals'      => $logger->get_totals(),
			'last_7_days' => $logger->get_7day_stats(),
			'providers'   => array_map(
				static fn( $r ) => array(
					'provider' => $r->provider,
					'total'    => (int) $r->total,
					'sent'     => (int) $r->sent,
					'failed'   => (int) $r->failed,
				),
				$logger->get_provider_stats()
			),
		);
	}

	/**
	 * Recent email log entries (metadata only — never the message body).
	 *
	 * @param array $input { @type int $per_page @type int $page @type string $search @type string $status }
	 * @return array
	 */
	public static function get_logs( array $input = array() ): array {
		$per_page = isset( $input['per_page'] ) ? min( 100, max( 1, absint( $input['per_page'] ) ) ) : 25;
		$page     = isset( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
		$search   = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';
		$status   = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : '';
		if ( ! in_array( $status, array( '', 'sent', 'failed', 'blocked', 'suppressed', 'deferred' ), true ) ) {
			$status = '';
		}

		$res  = DFSMTP_Logger::instance()->get_logs( $per_page, $page, $search, $status );
		$rows = array();
		foreach ( (array) $res['rows'] as $r ) {
			$rows[] = array(
				'id'          => (int) ( $r->id ?? 0 ),
				'sent_at'     => $r->sent_at ?? '',
				'status'      => $r->status ?? '',
				'subject'     => $r->subject ?? '',
				'to_email'    => $r->to_email ?? '',
				'from_email'  => $r->from_email ?? '',
				'provider'    => $r->provider ?? '',
				'error_msg'   => isset( $r->error_msg ) ? (string) $r->error_msg : '',
				'open_count'  => isset( $r->open_count ) ? (int) $r->open_count : 0,
				'click_count' => isset( $r->click_count ) ? (int) $r->click_count : 0,
			);
		}

		return array(
			'rows'     => $rows,
			'total'    => (int) $res['total'],
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Delete a single log entry by id.
	 *
	 * @param array $input { @type int $id }
	 * @return array|WP_Error
	 */
	public static function delete_log( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to delete logs.', array( 'status' => 403 ) );
		}
		$id = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
		if ( 0 === $id ) {
			return new WP_Error( 'dfsmtp_bad_id', 'A valid log id is required.', array( 'status' => 400 ) );
		}
		DFSMTP_Logger::instance()->delete_log( $id );
		return array(
			'deleted' => true,
			'id'      => $id,
		);
	}

	/**
	 * Delete every email log entry. Destructive and irreversible. Emails
	 * DadsFam AI is holding back from a flood are kept: they are waiting to
	 * be sent or deleted by a person, and live only in the log.
	 *
	 * @return array|WP_Error
	 */
	public static function clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to clear logs.', array( 'status' => 403 ) );
		}
		DFSMTP_Logger::instance()->clear_all( true );
		return array( 'cleared' => true );
	}

	/**
	 * One log entry, so a failure can be read properly rather than guessed at
	 * from a truncated list row.
	 *
	 * The stored message body and raw headers are deliberately withheld. The
	 * logger keeps the body so Pro can retry a failed send, but that is the
	 * content of somebody's email — it has no place in an assistant's
	 * transcript. What comes back is delivery metadata and the error the
	 * server gave, which is what actually explains a failure.
	 *
	 * @param array $input { @type int $id }
	 * @return array|WP_Error
	 */
	public static function get_log_entry( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to read email logs.', array( 'status' => 403 ) );
		}

		$id  = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
		$row = $id ? DFSMTP_Logger::instance()->get_log( $id ) : null;

		if ( ! $row ) {
			return new WP_Error( 'dfsmtp_log_not_found', 'No log entry with that id.', array( 'status' => 404 ) );
		}

		$entry    = (array) $row;
		$has_body = ! empty( $entry['body'] );
		unset( $entry['body'], $entry['headers'] );
		$entry['body_stored'] = $has_body; // Whether a retry would have something to send.

		return array( 'entry' => $entry );
	}

	/**
	 * Failed emails that are still eligible to be tried again.
	 *
	 * Retrying is a Pro feature, so on a free site this is a read-only view of
	 * what would be retried if Pro were active — which is exactly what someone
	 * asking "why did these never arrive?" needs to see.
	 *
	 * @param array $input { @type int $limit @type int $max_retries }
	 * @return array|WP_Error
	 */
	public static function get_retry_queue( array $input = array() ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to read email logs.', array( 'status' => 403 ) );
		}

		$limit   = isset( $input['limit'] ) ? max( 1, min( 100, absint( $input['limit'] ) ) ) : 20;
		$retries = isset( $input['max_retries'] ) ? max( 1, min( 10, absint( $input['max_retries'] ) ) ) : 3;

		$rows = DFSMTP_Logger::instance()->get_retryable( $limit, 0, $retries );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$row   = (array) $row;
			$out[] = array(
				'id'        => isset( $row['id'] ) ? (int) $row['id'] : 0,
				'to'        => isset( $row['to_email'] ) ? (string) $row['to_email'] : '',
				'subject'   => isset( $row['subject'] ) ? (string) $row['subject'] : '',
				'error'     => isset( $row['error_msg'] ) ? (string) $row['error_msg'] : '',
				'retries'   => isset( $row['retry_count'] ) ? (int) $row['retry_count'] : 0,
				'failed_at' => isset( $row['sent_at'] ) ? (string) $row['sent_at'] : '',
			);
		}

		return array(
			'waiting'     => count( $out ),
			'entries'     => $out,
			'retries_run' => class_exists( 'DFSMTPP_Features' ),
			'note'        => class_exists( 'DFSMTPP_Features' )
				? 'Pro is active, so these are retried automatically.'
				: 'Automatic retrying is a Pro feature. These are shown so you can see what failed.',
		);
	}

	/**
	 * The mail configuration in a form that can be read now and applied to
	 * another site later.
	 *
	 * The password is never included, so what comes back is safe to pass
	 * around. Each site still supplies its own credentials.
	 *
	 * @return array|WP_Error
	 */
	public static function export_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to read SMTP settings.', array( 'status' => 403 ) );
		}

		$settings = get_option( 'dfsmtp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		$portable = array();
		foreach ( array_keys( self::writable_fields() ) as $field ) {
			if ( isset( $settings[ $field ] ) ) {
				$portable[ $field ] = $settings[ $field ];
			}
		}

		$export = array(
			'version'  => DFSMTP_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => $portable,
			'note'     => 'No password is included. The receiving site supplies its own.',
		);

		/**
		 * Let the Pro add-on contribute its own configuration (connections and
		 * routing rules, with their passwords stripped).
		 *
		 * @param array $export The configuration being exported.
		 */
		return apply_filters( 'dfsmtp_export_config', $export );
	}

	/**
	 * Apply a configuration produced by export-settings.
	 *
	 * The password is never taken from a bundle, so this can set a site up to
	 * point at the right server without ever carrying a credential between
	 * sites.
	 *
	 * @param array $input { @type array $settings }
	 * @return array|WP_Error
	 */
	public static function import_settings( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to change SMTP settings.', array( 'status' => 403 ) );
		}

		$applied = array();

		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$settings = $input['settings'];
			unset( $settings['password'] ); // Never carried between sites.
			$result = self::update_settings( $settings );
			if ( is_wp_error( $result ) && 'dfsmtp_no_changes' !== $result->get_error_code() ) {
				return $result;
			}
			if ( ! is_wp_error( $result ) ) {
				$applied = $result['updated'];
			}
		}

		/**
		 * Let the Pro add-on apply its own part of the bundle.
		 *
		 * @param array $input The configuration being imported.
		 */
		do_action( 'dfsmtp_import_config', $input );

		if ( empty( $applied ) ) {
			return new WP_Error( 'dfsmtp_no_changes', 'Nothing in that configuration could be applied to this site.', array( 'status' => 400 ) );
		}

		return array(
			'updated'  => $applied,
			'settings' => self::mask_settings( get_option( 'dfsmtp_settings', array() ) ),
			'reminder' => 'The password is never imported — set it on this site before sending.',
		);
	}

	/**
	 * Everything worth knowing before reporting a mail problem, in one call:
	 * versions, what the site is configured to use, whether DNS agrees, and
	 * how sending has actually been going.
	 *
	 * @return array|WP_Error
	 */
	public static function get_system_report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'dfsmtp_forbidden', 'You do not have permission to read SMTP settings.', array( 'status' => 403 ) );
		}

		return array(
			'free_version'   => DFSMTP_VERSION,
			'pro_version'    => defined( 'DFSMTPP_VERSION' ) ? DFSMTPP_VERSION : null,
			'wp_version'     => get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'site_url'       => home_url(),
			'abilities_api'  => function_exists( 'wp_register_ability' ),
			'settings'       => self::get_settings(),
			'deliverability' => self::deliverability_score(),
			'stats'          => self::get_stats(),
		);
	}
}
