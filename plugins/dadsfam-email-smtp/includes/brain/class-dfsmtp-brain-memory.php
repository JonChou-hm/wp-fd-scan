<?php
/**
 * DadsFam AI for email — what it remembers from experience.
 *
 * The Error Reader knows what mail servers mean in general. This is what
 * this site has been through:
 *
 *  - Every stretch of time when email was failing (an "episode") is
 *    remembered: what went wrong, for how long, how many emails it cost and
 *    what made it work again — a fix in the diary, a change in Settings, or
 *    nothing at all (the server came back by itself). The next time the
 *    same thing happens it can say "this happened on 3 October; switching
 *    to port 465 fixed it then", or "last time it cleared by itself within
 *    40 minutes".
 *  - The emails that failed during an episode are kept in mind, so once
 *    sending works again they can be sent after all (by you, or on
 *    Autopilot when you allow it), once each.
 *  - The domain's DNS records (SPF, DKIM, DMARC, MX) are compared with the
 *    day before, so when a check starts failing it can say what changed and
 *    when ("your SPF record changed on 14 October; it used to include your
 *    mail server").
 *
 * Kept in one option on this site. Nothing is sent anywhere.
 *
 * Direct $wpdb reads of this plugin's own log table.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 * @since   2.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Brain's memory of what happened on this site.
 */
final class DFSMTP_Brain_Memory {

	/** What is remembered (not autoloaded). */
	const OPT = 'dfsmtp_brain_memory';

	/** Kinds of error remembered. */
	const KEEP_ERRORS = 30;

	/** Episodes remembered per kind of error. */
	const KEEP_HISTORY = 5;

	/** Settings that decide how email reaches the mail server. */
	const CONNECTION_KEYS = array( 'host', 'port', 'encryption', 'auth', 'username', 'password', 'from_email', 'provider' );

	/** Failures that say nothing about the mail server: one address, one email. */
	const NOT_THE_SERVER = array( 'recipient', 'content' );

	/** Emails never sent again by themselves: their links expire, and people ask again. */
	const NO_RESEND_KINDS = array( 'wp:password_reset', 'wc:customer_reset_password', 'test', 'alert', 'brain', 'letter' );

	/** How far back failed emails are sent again. */
	const RESEND_WITHIN = DAY_IN_SECONDS;

	/** @var array|null */
	private static ?array $cache = null;

	// ── Storage ──────────────────────────────────────────────────────────────

	/**
	 * Everything remembered.
	 *
	 * @return array
	 */
	public static function get(): array {
		if ( null === self::$cache ) {
			$m           = get_option( self::OPT, array() );
			self::$cache = array_merge(
				array(
					'episode'   => null,
					'errors'    => array(),
					'changes'   => array(),
					'recovered' => null,
					'dns'       => array(),
				),
				is_array( $m ) ? $m : array()
			);
		}
		return self::$cache;
	}

	/**
	 * Save part of it.
	 *
	 * @param array $changes Keys to set.
	 */
	private static function put( array $changes ): void {
		self::$cache = array_merge( self::get(), $changes );
		update_option( self::OPT, self::$cache, false );
	}

	/**
	 * Forget everything (used by tests and by a reset).
	 */
	public static function forget(): void {
		self::$cache = null;
		delete_option( self::OPT );
	}

	// ── Episodes: when email was failing ─────────────────────────────────────

	/**
	 * An email failed: open an episode, or add to the one already open.
	 * Failures about one address or one email are not the server's, so
	 * they are left out.
	 *
	 * @param string $error  Error.
	 * @param int    $log_id Log row.
	 */
	public static function failed( string $error, int $log_id ): void {
		$reading = DFSMTP_Brain_Errors::read( $error );
		if ( in_array( $reading['class'], self::NOT_THE_SERVER, true ) ) {
			return;
		}
		$m   = self::get();
		$key = self::key( $reading, $error );
		$ep  = is_array( $m['episode'] ) ? $m['episode'] : null;
		if ( null === $ep ) {
			$ep = array(
				'key'      => $key,
				'reading'  => $reading['id'],
				'title'    => $reading['title'],
				'retry'    => $reading['retry'],
				'start'    => time(),
				'first_id' => $log_id,
				'fails'    => 0,
				'error'    => mb_substr( trim( $error ), 0, 300 ),
			);
		}
		++$ep['fails'];
		$ep['last']    = time();
		$ep['last_id'] = $log_id;
		self::put( array( 'episode' => $ep ) );
	}

	/**
	 * An email went out. If email had been failing, the episode is over:
	 * work out what made it work again and remember it. A send through a
	 * backup server proves nothing about the main one, so it does not count.
	 *
	 * @param int $log_id Log row.
	 */
	public static function sent( int $log_id ): void {
		$m = self::get();
		if ( ! is_array( $m['episode'] ) ) {
			return;
		}
		// The server this very send went through (a retry's entry still names
		// the server of the first attempt, so ask the mailer, not the log).
		global $phpmailer, $wpdb;
		$host = '';
		$s    = DFSMTP_Brain_Doctor::settings();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property names.
		if ( is_object( $phpmailer ) && isset( $phpmailer->Mailer ) && 'smtp' === $phpmailer->Mailer ) {
			$host = (string) $phpmailer->Host;
			$port = (int) $phpmailer->Port;
			// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			// The same host on another port is another server too (a backup).
			if ( $port > 0 && (int) ( $s['port'] ?? 0 ) > 0 && $port !== (int) $s['port'] ) {
				return;
			}
		} else {
			$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
			$host  = in_array( 'mailer_host', DFSMTP_Brain_Pulse::columns( $table ), true )
				? (string) $wpdb->get_var( $wpdb->prepare( "SELECT mailer_host FROM {$table} WHERE id = %d", $log_id ) )
				: '';
		}
		if ( '' !== $host && '' !== (string) ( $s['host'] ?? '' ) && strtolower( $host ) !== strtolower( (string) $s['host'] ) ) {
			return; // Through a backup or routed server: the main one may still be broken.
		}

		$ep        = $m['episode'];
		$ep['end'] = time();
		// Everything logged so far belongs to the episode, not only what came
		// before this entry: a resend writes onto an older entry (2.3.0).
		$table        = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$ep['end_id'] = max( $log_id, (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ) ) + 1;
		$ep['healed'] = self::what_fixed_it( (int) $ep['start'], (int) $ep['end'], $m );

		$errors = (array) $m['errors'];
		$e      = (array) ( $errors[ $ep['key'] ] ?? array() );
		$e      = array_merge(
			array(
				'reading' => $ep['reading'],
				'title'   => $ep['title'],
				'example' => $ep['error'],
				'first'   => (int) $ep['start'],
				'times'   => 0,
				'history' => array(),
			),
			$e
		);
		++$e['times'];
		$e['last']            = (int) $ep['start'];
		$e['history'][]       = array(
			'start'  => (int) $ep['start'],
			'end'    => (int) $ep['end'],
			'fails'  => (int) $ep['fails'],
			'healed' => $ep['healed'],
		);
		$e['history']         = array_slice( $e['history'], -self::KEEP_HISTORY );
		$errors[ $ep['key'] ] = $e;
		uasort( $errors, static fn( $a, $b ) => (int) ( $b['last'] ?? 0 ) <=> (int) ( $a['last'] ?? 0 ) );

		self::put(
			array(
				'episode'   => null,
				'errors'    => array_slice( $errors, 0, self::KEEP_ERRORS, true ),
				'recovered' => array(
					'key'       => $ep['key'],
					'title'     => $ep['title'],
					'retry'     => $ep['retry'],
					'start'     => (int) $ep['start'],
					'end'       => (int) $ep['end'],
					'first_id'  => (int) $ep['first_id'],
					'end_id'    => (int) $ep['end_id'],
					'healed'    => $ep['healed'],
					'dismissed' => false,
				),
			)
		);
	}

	/**
	 * What made email work again: the last fix in the diary, or the last
	 * change to the connection settings, made while it was failing.
	 *
	 * @param int   $start Episode start.
	 * @param int   $end   Episode end.
	 * @param array $m     Memory.
	 * @return array{how:string,at:int,text:string,op:string,entry:int,changes:array}
	 */
	private static function what_fixed_it( int $start, int $end, array $m ): array {
		$best = array(
			'how'     => 'itself',
			'at'      => 0,
			'text'    => '',
			'op'      => '',
			'entry'   => 0,
			'changes' => array(),
		);
		foreach ( DFSMTP_Brain::diary() as $e ) {
			$at = (int) ( $e['at'] ?? 0 );
			if ( $at < $start || $at > $end || ! empty( $e['undone'] ) || empty( $e['changes'] ) || $at < $best['at'] ) {
				continue;
			}
			$best = array(
				'how'     => 'fix',
				'at'      => $at,
				'text'    => DFSMTP_Brain_Answers::changes_text( (array) $e['changes'] ),
				'op'      => (string) $e['op'],
				'entry'   => (int) $e['id'],
				'changes' => array_keys( (array) $e['changes'] ),
			);
		}
		foreach ( (array) $m['changes'] as $c ) {
			$at = (int) ( $c['at'] ?? 0 );
			if ( $at < $start || $at > $end || $at <= $best['at'] ) {
				continue;
			}
			$best = array(
				'how'     => 'settings',
				'at'      => $at,
				'text'    => '',
				'op'      => '',
				'entry'   => 0,
				'changes' => (array) ( $c['keys'] ?? array() ),
			);
		}
		return $best;
	}

	/**
	 * The connection settings changed (by hand, by an import, by a fix or an
	 * Undo): remember when, and which.
	 *
	 * @param array $before Settings before.
	 * @param array $after  Settings after.
	 */
	public static function settings_changed( array $before, array $after ): void {
		$keys = array();
		foreach ( self::CONNECTION_KEYS as $k ) {
			if ( (string) ( $before[ $k ] ?? '' ) !== (string) ( $after[ $k ] ?? '' ) ) {
				$keys[] = $k;
			}
		}
		if ( empty( $keys ) ) {
			return;
		}
		$changes   = array_values( array_filter( (array) self::get()['changes'], static fn( $c ) => (int) ( $c['at'] ?? 0 ) > time() - 30 * DAY_IN_SECONDS ) );
		$changes[] = array(
			'at'   => time(),
			'keys' => $keys,
		);
		self::put( array( 'changes' => array_slice( $changes, -20 ) ) );
	}

	/**
	 * Which remembered error a failure is: the Error Reader's reading, or
	 * for one it cannot read, the error's own words with the parts that
	 * change taken out.
	 *
	 * @param array  $reading Reading.
	 * @param string $error   Error.
	 * @return string
	 */
	public static function key( array $reading, string $error ): string {
		if ( 'unknown' !== ( $reading['id'] ?? 'unknown' ) ) {
			return (string) $reading['id'];
		}
		$plain = strtolower( (string) preg_replace( array( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+/i', '/\d+/', '/\s+/' ), array( '@', '#', ' ' ), $error ) );
		return 'unknown:' . substr( md5( trim( $plain ) ), 0, 12 );
	}

	/**
	 * What happened the last time this error was seen, if it was.
	 *
	 * @param array  $reading Reading.
	 * @param string $error   Error.
	 * @return array|null Last episode: start, end, fails, healed; plus times.
	 */
	public static function recall( array $reading, string $error ): ?array {
		$e = self::get()['errors'][ self::key( $reading, $error ) ] ?? null;
		if ( ! is_array( $e ) || empty( $e['history'] ) ) {
			return null;
		}
		$last          = (array) end( $e['history'] );
		$last['times'] = (int) $e['times'];
		return $last;
	}

	/**
	 * The memory in a sentence. About an email that is failing now: "This
	 * happened before, on 3 October. What fixed it then: Port: 587 → 465."
	 * About failures from the last day, which are the episode itself: "It
	 * worked again at 09:52, once the password changed in Settings."
	 *
	 * @param array  $reading Reading.
	 * @param string $error   Error.
	 * @param bool   $now     Email is failing right now.
	 * @return string Empty when nothing is remembered.
	 */
	public static function recall_text( array $reading, string $error, bool $now = true ): string {
		$last = self::recall( $reading, $error );
		if ( null === $last ) {
			return '';
		}
		$healed = (array) ( $last['healed'] ?? array() );
		$how    = (string) ( $healed['how'] ?? 'itself' );
		$took   = human_time_diff( (int) $last['start'], max( (int) $last['start'] + 60, (int) $last['end'] ) );

		if ( ! $now && time() - (int) $last['end'] < DAY_IN_SECONDS ) {
			$at = wp_date( get_option( 'time_format', 'H:i' ), (int) $last['end'] );
			if ( 'fix' === $how && '' !== (string) $healed['text'] ) {
				/* translators: 1: time, 2: what was changed ("Port: 587 → 465"). */
				return sprintf( __( 'It worked again at %1$s, after this change: %2$s.', 'dadsfam-email-smtp' ), $at, rtrim( (string) $healed['text'], '.' ) );
			}
			if ( 'settings' === $how ) {
				/* translators: 1: time, 2: which settings ("the password"). */
				return sprintf( __( 'It worked again at %1$s, once %2$s changed in Settings.', 'dadsfam-email-smtp' ), $at, self::keys_text( (array) ( $healed['changes'] ?? array() ) ) );
			}
			/* translators: 1: time, 2: how long ("40 mins"). */
			return sprintf( __( 'It cleared by itself at %1$s, after %2$s.', 'dadsfam-email-smtp' ), $at, $took );
		}

		$when = wp_date( get_option( 'date_format', 'j F Y' ), (int) $last['start'] );
		switch ( $how ) {
			case 'fix':
				return '' !== (string) $healed['text']
					/* translators: 1: date, 2: what was changed ("Port: 587 → 465"). */
					? sprintf( __( 'This happened before, on %1$s. What fixed it then: %2$s.', 'dadsfam-email-smtp' ), $when, rtrim( (string) $healed['text'], '.' ) )
					/* translators: %s: date. */
					: sprintf( __( 'This happened before, on %s, and a fix in the diary put it right.', 'dadsfam-email-smtp' ), $when );
			case 'settings':
				/* translators: 1: date, 2: which settings ("the password"). */
				return sprintf( __( 'This happened before, on %1$s, and it stopped once %2$s changed in Settings.', 'dadsfam-email-smtp' ), $when, self::keys_text( (array) ( $healed['changes'] ?? array() ) ) );
		}
		/* translators: 1: date, 2: how long ("40 mins"). */
		return sprintf( __( 'This happened before, on %1$s, and cleared by itself after %2$s.', 'dadsfam-email-smtp' ), $when, $took );
	}

	/**
	 * Setting names in words: "the password", "the port and the encryption".
	 *
	 * @param string[] $keys Settings keys.
	 * @return string
	 */
	public static function keys_text( array $keys ): string {
		$names = array(
			'host'       => __( 'the mail server', 'dadsfam-email-smtp' ),
			'port'       => __( 'the port', 'dadsfam-email-smtp' ),
			'encryption' => __( 'the encryption', 'dadsfam-email-smtp' ),
			'auth'       => __( 'signing in', 'dadsfam-email-smtp' ),
			'username'   => __( 'the username', 'dadsfam-email-smtp' ),
			'password'   => __( 'the password', 'dadsfam-email-smtp' ),
			'from_email' => __( 'the From address', 'dadsfam-email-smtp' ),
			'provider'   => __( 'the provider', 'dadsfam-email-smtp' ),
		);
		$words = array();
		foreach ( $keys as $k ) {
			if ( isset( $names[ $k ] ) ) {
				$words[] = $names[ $k ];
			}
		}
		if ( empty( $words ) ) {
			return __( 'the settings', 'dadsfam-email-smtp' );
		}
		if ( 1 === count( $words ) ) {
			return $words[0];
		}
		$last = array_pop( $words );
		/* translators: 1: a list, 2: the last item. */
		return sprintf( __( '%1$s and %2$s', 'dadsfam-email-smtp' ), implode( ', ', $words ), $last );
	}

	/**
	 * Whether email is failing right now, by what the last emails did.
	 *
	 * @return array|null The open episode.
	 */
	public static function open_episode(): ?array {
		$ep = self::get()['episode'];
		return is_array( $ep ) ? $ep : null;
	}

	// ── Sending the failed ones once it works again ─────────────────────────

	/**
	 * The emails that failed while email was broken and can be sent now
	 * that it works again: not ones that can never be delivered, not to a
	 * suppressed address, not password resets (their links expire, and
	 * people ask again), not this plugin's own, none sent again already,
	 * and none older than a day.
	 *
	 * @return array{episode:array|null,ids:int[]}
	 */
	public static function recoverable(): array {
		$out = array(
			'episode' => null,
			'ids'     => array(),
		);
		$rec = self::get()['recovered'];
		if ( ! is_array( $rec ) || ! empty( $rec['dismissed'] ) || time() - (int) $rec['end'] > self::RESEND_WITHIN ) {
			return $out;
		}
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( (string) $wpdb->get_var( 'SELECT NOW()' ) . ' UTC' ) - self::RESEND_WITHIN );
		$rows   = in_array( 'kind', DFSMTP_Brain_Pulse::columns( $table ), true )
			? $wpdb->get_results( $wpdb->prepare( "SELECT id, to_email, error_msg, sent_at, kind FROM {$table} WHERE status = 'failed' AND retry_count = 0 AND id >= %d AND id < %d AND sent_at >= %s ORDER BY id ASC LIMIT 500", (int) $rec['first_id'], (int) $rec['end_id'], $since ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT id, to_email, error_msg, sent_at, '' AS kind FROM {$table} WHERE status = 'failed' AND retry_count = 0 AND id >= %d AND id < %d AND sent_at >= %s ORDER BY id ASC LIMIT 500", (int) $rec['first_id'], (int) $rec['end_id'], $since ) );
		$mailer = DFSMTP_Mailer::instance();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( in_array( (string) $row->kind, self::NO_RESEND_KINDS, true ) ) {
				continue;
			}
			$reading = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => (string) $row->to_email ) );
			if ( DFSMTP_Brain_Errors::is_permanent( $reading ) || in_array( $reading['class'], self::NOT_THE_SERVER, true ) ) {
				continue;
			}
			$blocked = false;
			foreach ( DFSMTP_Mailer::split_addresses( (string) $row->to_email ) as $pair ) {
				if ( $mailer->is_suppressed( (string) $pair[0] ) ) {
					$blocked = true;
				}
			}
			if ( ! $blocked ) {
				$out['ids'][] = (int) $row->id;
			}
		}
		$out['episode'] = $rec;
		return $out;
	}

	/**
	 * How many of the last day's failures belong to a server problem that is
	 * already over (2.3.0). Those are told once, as that episode, not again
	 * as an unusual number of failures.
	 *
	 * @return int
	 */
	public static function failures_explained(): int {
		$rec = self::get()['recovered'];
		if ( ! is_array( $rec ) || time() - (int) $rec['end'] > self::RESEND_WITHIN ) {
			return 0;
		}
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'failed' AND id >= %d AND id < %d AND sent_at >= %s",
				(int) $rec['first_id'],
				(int) $rec['end_id'],
				gmdate( 'Y-m-d H:i:s', strtotime( (string) $wpdb->get_var( 'SELECT NOW()' ) . ' UTC' ) - DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * Send them, once each. Each result is written on the email's own log
	 * entry, so nothing is sent twice.
	 *
	 * @param string $by  Who asked: you, autopilot.
	 * @param int    $max Emails at most this time.
	 * @return array{sent:int,failed:int,left:int,ids:int[]}
	 */
	public static function resend_recovered( string $by = 'you', int $max = 50 ): array {
		$r     = self::recoverable();
		$ids   = array_slice( $r['ids'], 0, max( 1, $max ) );
		$sent  = 0;
		$fail  = 0;
		$until = microtime( true ) + 20; // The rest wait for the next tap, or the next hour.
		foreach ( $ids as $id ) {
			$res = DFSMTP_Mailer::instance()->resend_logged( $id );
			if ( ! empty( $res['ok'] ) ) {
				++$sent;
			} else {
				++$fail;
				// A resend that fails is not tried again by this.
				DFSMTP_Logger::instance()->increment_retry( $id );
			}
			if ( $fail >= 3 && 0 === $sent ) {
				break; // Still broken after all: stop, and say so.
			}
			if ( microtime( true ) > $until ) {
				break;
			}
		}
		$left = max( 0, count( $r['ids'] ) - $sent - $fail );
		if ( $sent + $fail > 0 && is_array( $r['episode'] ) ) {
			DFSMTP_Brain::write_diary(
				array(
					'by'      => $by,
					'op'      => 'note',
					'kind'    => 'resend',
					'title'   => __( 'Sent the emails that failed while email was broken', 'dadsfam-email-smtp' ),
					'message' => sprintf(
						/* translators: 1: emails sent, 2: emails tried, 3: why they had failed. */
						__( '%1$s of %2$s went out. They had failed because %3$s.', 'dadsfam-email-smtp' ),
						number_format_i18n( $sent ),
						number_format_i18n( $sent + $fail ),
						self::lower_first( rtrim( (string) $r['episode']['title'], '.' ) )
					),
				)
			);
		}
		if ( 0 === $left || ( $fail >= 3 && 0 === $sent ) ) {
			$rec = self::get()['recovered'];
			if ( is_array( $rec ) ) {
				$rec['dismissed'] = true;
				self::put( array( 'recovered' => $rec ) );
			}
		}
		DFSMTP_Brain_Pulse::forget();
		return array(
			'sent'   => $sent,
			'failed' => $fail,
			'left'   => $left,
			'ids'    => $ids,
		);
	}

	/**
	 * "Not now": stop offering to send them.
	 */
	public static function dismiss_recovered(): void {
		$rec = self::get()['recovered'];
		if ( is_array( $rec ) ) {
			$rec['dismissed'] = true;
			self::put( array( 'recovered' => $rec ) );
		}
	}

	// ── DNS: what changed since yesterday ────────────────────────────────────

	/**
	 * Compare the domain's records with the last full check, and remember
	 * them. A record that disappears is only believed when it is still gone
	 * at the next check (a lookup that timed out is not a deleted record).
	 *
	 * @param array|null $seen What the Doctor read: domain, spf, dkim, dmarc, mx.
	 * @return array[] Changes found now: what, was, now.
	 */
	public static function watch_dns( ?array $seen ): array {
		if ( null === $seen || empty( $seen['domain'] ) ) {
			return array();
		}
		$dns     = (array) self::get()['dns'];
		$prev    = (array) ( $dns['seen'] ?? array() );
		$pending = (array) ( $dns['pending'] ?? array() );
		$changes = array();
		if ( ! empty( $prev ) && ( $prev['domain'] ?? '' ) === $seen['domain'] ) {
			foreach ( array( 'spf', 'dmarc' ) as $what ) {
				$was = (string) ( $prev[ $what ] ?? '' );
				$now = (string) ( $seen[ $what ] ?? '' );
				if ( $was === $now ) {
					unset( $pending[ $what ] );
					continue;
				}
				if ( '' === $now && ! isset( $pending[ $what ] ) ) {
					$pending[ $what ] = $was; // Gone? Look again next time.
					$seen[ $what ]    = $was;
					continue;
				}
				$changes[] = array(
					'what' => $what,
					'was'  => '' === $now && isset( $pending[ $what ] ) ? (string) $pending[ $what ] : $was,
					'now'  => $now,
				);
				unset( $pending[ $what ] );
			}
			foreach ( array( 'dkim', 'mx' ) as $what ) {
				$was = array_values( (array) ( $prev[ $what ] ?? array() ) );
				$now = array_values( (array) ( $seen[ $what ] ?? array() ) );
				sort( $was );
				sort( $now );
				if ( $was === $now ) {
					unset( $pending[ $what ] );
					continue;
				}
				if ( empty( $now ) && ! isset( $pending[ $what ] ) ) {
					$pending[ $what ] = $was;
					$seen[ $what ]    = $was;
					continue;
				}
				$changes[] = array(
					'what' => $what,
					'was'  => implode( ', ', empty( $now ) && isset( $pending[ $what ] ) ? (array) $pending[ $what ] : $was ),
					'now'  => implode( ', ', $now ),
				);
				unset( $pending[ $what ] );
			}
		}
		$dns['seen']    = array_merge( $seen, array( 'at' => time() ) );
		$dns['pending'] = $pending;
		if ( ! empty( $changes ) ) {
			$dns['changed'] = array(
				'at'      => time(),
				'domain'  => (string) $seen['domain'],
				'changes' => $changes,
			);
		}
		self::put( array( 'dns' => $dns ) );

		if ( ! empty( $changes ) ) {
			DFSMTP_Brain::write_diary(
				array(
					'by'      => 'ai',
					'op'      => 'note',
					'kind'    => 'dns',
					/* translators: %s: domain. */
					'title'   => sprintf( __( 'The DNS records of %s changed', 'dadsfam-email-smtp' ), (string) $seen['domain'] ),
					'message' => self::dns_text( $changes ),
				)
			);
		}
		return $changes;
	}

	/**
	 * DNS changes in words.
	 *
	 * @param array[] $changes what, was, now.
	 * @return string
	 */
	public static function dns_text( array $changes ): string {
		$names = array(
			'spf'   => 'SPF',
			'dkim'  => 'DKIM',
			'dmarc' => 'DMARC',
			'mx'    => 'MX',
		);
		$bits  = array();
		foreach ( $changes as $c ) {
			$name = $names[ $c['what'] ] ?? strtoupper( (string) $c['what'] );
			if ( '' === (string) $c['now'] ) {
				/* translators: 1: record type, 2: what it was. */
				$bits[] = sprintf( __( '%1$s is gone (it was "%2$s").', 'dadsfam-email-smtp' ), $name, $c['was'] );
			} elseif ( '' === (string) $c['was'] ) {
				/* translators: 1: record type, 2: what it is now. */
				$bits[] = sprintf( __( '%1$s is new: "%2$s".', 'dadsfam-email-smtp' ), $name, $c['now'] );
			} else {
				/* translators: 1: record type, 2: what it was, 3: what it is now. */
				$bits[] = sprintf( __( '%1$s was "%2$s" and is now "%3$s".', 'dadsfam-email-smtp' ), $name, $c['was'], $c['now'] );
			}
		}
		return implode( ' ', $bits );
	}

	/**
	 * A recent change to one DNS record, for the check it explains.
	 *
	 * @param string $check Check id: spf, dkim, dmarc, mx.
	 * @return string "This changed on 14 October: it was "…"." or "".
	 */
	public static function dns_change_for( string $check ): string {
		$changed = (array) ( self::get()['dns']['changed'] ?? array() );
		if ( empty( $changed['at'] ) || time() - (int) $changed['at'] > 14 * DAY_IN_SECONDS ) {
			return '';
		}
		foreach ( (array) $changed['changes'] as $c ) {
			if ( $c['what'] === $check && '' !== (string) $c['was'] ) {
				return sprintf(
					/* translators: 1: date, 2: what the record was. */
					__( 'This record changed on %1$s. Before that it was: %2$s', 'dadsfam-email-smtp' ),
					wp_date( get_option( 'date_format', 'j F Y' ), (int) $changed['at'] ),
					(string) $c['was']
				);
			}
		}
		return '';
	}

	/**
	 * Lower-case the first letter, keeping names as they are.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower_first( string $text ): string {
		if ( preg_match( '/^[A-Z][a-z]/', $text ) && ! preg_match( '/^(?:DadsFam|WooCommerce|WordPress|Gmail|Google|Microsoft|SendGrid|Amazon|Mailgun|Brevo|Postmark|Zoho|Yahoo)\b/', $text ) ) {
			return strtolower( $text[0] ) . substr( $text, 1 );
		}
		return $text;
	}
}
