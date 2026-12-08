<?php
/**
 * DadsFam AI for email — the Brain.
 *
 * Runs everything else on its own:
 *
 *  - Every hour (and within a minute of a failed email) it re-learns the
 *    site's rhythm, checks the fast things, and when email is failing it
 *    talks to the mail server to find out why.
 *  - Once a day it runs the full Doctor: a real sign-in, the certificate,
 *    SPF, DKIM and DMARC.
 *  - In "Ask me first" mode it prepares every fix and explains it; on
 *    Autopilot it applies the safe ones itself — a connection that has just
 *    been proven to sign in, the DKIM selector the domain really publishes,
 *    the From address the mail server accepts, a rebuilt log table.
 *  - It checks its own work: after switching a connection it keeps
 *    watching, and puts the old one back if the new one stops working
 *    while the old one works again.
 *  - It learns from you: every Undo and every "Not this one" counts against
 *    that kind of fix, and twice in a month makes Autopilot ask you first.
 *  - Every change goes in the diary with what it replaced, and every change
 *    can be undone.
 *
 * Switch it off completely with define( 'DFSMTP_BRAIN_OFF', true ) in
 * wp-config.php. Nothing here sends anything anywhere; the only network
 * traffic is to the site's own mail server and its DNS.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Brain's hub.
 */
final class DFSMTP_Brain {

	/** Settings (small, autoloaded). */
	const OPT = 'dfsmtp_brain';

	/** Working state and the diary (not autoloaded). */
	const OPT_STATE = 'dfsmtp_brain_state';
	const OPT_DIARY = 'dfsmtp_brain_diary';

	/** Scheduled tasks. */
	const HOOK_TICK   = 'dfsmtp_brain_tick';
	const HOOK_DAILY  = 'dfsmtp_brain_daily';
	const HOOK_LETTER = 'dfsmtp_brain_letter';

	/** Diary entries kept. */
	const DIARY_MAX = 200;

	/** How often the mail server may be probed when nothing asks for it. */
	const PROBE_EVERY = 900;

	/**
	 * Things Autopilot does only once you switch them on (2.3.0): sending
	 * failed emails again, and holding a flood of emails from one form.
	 */
	const OPT_IN = array( 'resend', 'hold' );

	/** Repairs that only change settings: with nothing to change, nothing happened. */
	const SETTINGS_OPS = array( 'connection', 'dkim_selector', 'from_match', 'username_apikey', 'blocking_off', 'blocking_on', 'logging_on', 'suppress', 'unsuppress' );

	/** @var array|null */
	private static ?array $state_cache = null;

	/**
	 * Wire the Brain in.
	 */
	public static function init(): void {
		if ( self::disabled() ) {
			return;
		}
		add_action( self::HOOK_TICK, array( __CLASS__, 'tick' ) );
		add_action( self::HOOK_DAILY, array( __CLASS__, 'daily' ) );
		add_action( self::HOOK_LETTER, array( __CLASS__, 'letter' ) );
		add_action( 'dfsmtp_mail_failed', array( __CLASS__, 'on_failure' ), 20, 4 );
		add_action( 'dfsmtp_mail_logged', array( __CLASS__, 'on_logged' ), 20, 3 );
		add_action( 'update_option_dfsmtp_settings', array( __CLASS__, 'settings_changed' ), 20, 2 );

		// The activation hook does not run when a plugin is updated in place,
		// which is how every fleet update arrives, so make sure the schedule
		// exists from admin, cron and WP-CLI requests.
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'init', array( __CLASS__, 'schedule' ) );
		}
	}

	/**
	 * Whether the Brain is switched off by the recovery constant.
	 *
	 * @return bool
	 */
	public static function disabled(): bool {
		return defined( 'DFSMTP_BRAIN_OFF' ) && DFSMTP_BRAIN_OFF;
	}

	// ── Settings, state and diary ────────────────────────────────────────────

	/**
	 * The Brain's settings.
	 *
	 * @return array{mode:string,letter:bool,letter_to:string,kinds_off:string[],kinds_on:string[]}
	 */
	public static function settings(): array {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		$s = array_merge(
			array(
				'mode'      => 'ask',
				'letter'    => false,
				'letter_to' => '',
				'kinds_off' => array(),
				'kinds_on'  => array(),
			),
			$s
		);
		if ( ! in_array( $s['mode'], array( 'ask', 'autopilot', 'off' ), true ) ) {
			$s['mode'] = 'ask';
		}
		$s['kinds_off'] = array_values( array_filter( array_map( 'sanitize_key', (array) $s['kinds_off'] ) ) );
		$s['kinds_on']  = array_values( array_intersect( array_map( 'sanitize_key', (array) $s['kinds_on'] ), self::OPT_IN ) );
		return $s;
	}

	/**
	 * Change some of the Brain's settings.
	 *
	 * @param array $changes Keys to change.
	 * @return array The settings now.
	 */
	public static function update_settings( array $changes ): array {
		$s = self::settings();
		if ( isset( $changes['mode'] ) && in_array( $changes['mode'], array( 'ask', 'autopilot', 'off' ), true ) ) {
			$s['mode'] = $changes['mode'];
		}
		if ( isset( $changes['letter'] ) ) {
			$s['letter'] = (bool) $changes['letter'];
		}
		if ( isset( $changes['letter_to'] ) ) {
			$to             = sanitize_email( (string) $changes['letter_to'] );
			$s['letter_to'] = is_email( $to ) ? $to : '';
		}
		if ( isset( $changes['kinds_off'] ) ) {
			$s['kinds_off'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $changes['kinds_off'] ) ) ) );
		}
		if ( isset( $changes['kinds_on'] ) ) {
			$s['kinds_on'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) $changes['kinds_on'] ), self::OPT_IN ) ) );
		}
		update_option( self::OPT, $s, true );
		if ( isset( $changes['mode'] ) || isset( $changes['kinds_on'] ) || isset( $changes['kinds_off'] ) ) {
			DFSMTP_Brain_Guard::settings_changed(); // Paused, or holding switched off: holds end.
		}
		return $s;
	}

	/**
	 * Working state.
	 *
	 * @return array
	 */
	public static function state(): array {
		if ( null === self::$state_cache ) {
			$st                = get_option( self::OPT_STATE, array() );
			self::$state_cache = is_array( $st ) ? $st : array();
			if ( empty( self::$state_cache['since'] ) ) {
				self::$state_cache['since'] = time();
				update_option( self::OPT_STATE, self::$state_cache, false );
			}
		}
		return self::$state_cache;
	}

	/**
	 * Save part of the working state.
	 *
	 * @param array $changes Keys to set.
	 */
	public static function save_state( array $changes ): void {
		$st                = array_merge( self::state(), $changes );
		self::$state_cache = $st;
		update_option( self::OPT_STATE, $st, false );
	}

	/**
	 * The diary, newest last.
	 *
	 * @return array[]
	 */
	public static function diary(): array {
		$d = get_option( self::OPT_DIARY, array() );
		return is_array( $d ) ? array_values( $d ) : array();
	}

	/**
	 * Add a diary entry.
	 *
	 * @param array $entry Entry.
	 * @return int Entry id.
	 */
	public static function write_diary( array $entry ): int {
		$d    = self::diary();
		$last = end( $d );
		$id   = $last ? (int) $last['id'] + 1 : 1;
		$d[]  = array_merge(
			array(
				'id'      => $id,
				'at'      => time(),
				'by'      => 'you',
				'op'      => '',
				'kind'    => '',
				'title'   => '',
				'message' => '',
				'changes' => array(),
				'undo'    => array(),
				'undone'  => false,
			),
			$entry,
			array( 'id' => $id )
		);
		if ( count( $d ) > self::DIARY_MAX ) {
			$d = array_slice( $d, -self::DIARY_MAX );
		}
		update_option( self::OPT_DIARY, $d, false );
		return $id;
	}

	/**
	 * Replace one diary entry.
	 *
	 * @param int   $id      Entry id.
	 * @param array $changes Keys to set.
	 */
	public static function update_diary( int $id, array $changes ): void {
		$d = self::diary();
		foreach ( $d as $i => $e ) {
			if ( (int) $e['id'] === $id ) {
				$d[ $i ] = array_merge( $e, $changes );
			}
		}
		update_option( self::OPT_DIARY, $d, false );
	}

	// ── Scheduling ───────────────────────────────────────────────────────────

	/**
	 * Make sure the Brain's tasks are scheduled.
	 *
	 * @param bool $force Reschedule even if present.
	 */
	public static function schedule( bool $force = false ): void {
		if ( self::disabled() ) {
			return;
		}
		if ( $force ) {
			wp_clear_scheduled_hook( self::HOOK_TICK );
			wp_clear_scheduled_hook( self::HOOK_DAILY );
			wp_clear_scheduled_hook( self::HOOK_LETTER );
		}
		if ( ! wp_next_scheduled( self::HOOK_TICK ) ) {
			wp_schedule_event( time() + 120, 'hourly', self::HOOK_TICK );
		}
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + 900, 'daily', self::HOOK_DAILY );
		}
		if ( ! wp_next_scheduled( self::HOOK_LETTER ) ) {
			wp_schedule_event( self::next_monday_morning(), 'weekly', self::HOOK_LETTER );
		}
	}

	/**
	 * Remove the Brain's tasks (deactivation): the regular ones and every
	 * one-off check still waiting ("failure", "hold", "inbox"...).
	 */
	public static function unschedule(): void {
		wp_unschedule_hook( self::HOOK_TICK );
		wp_unschedule_hook( self::HOOK_DAILY );
		wp_unschedule_hook( self::HOOK_LETTER );
	}

	/**
	 * Next Monday at 07:00 in the site's time zone, as a timestamp.
	 *
	 * @return int
	 */
	private static function next_monday_morning(): int {
		try {
			$tz   = wp_timezone();
			$next = new DateTimeImmutable( 'next monday 07:00', $tz );
			return $next->getTimestamp();
		} catch ( Exception $e ) {
			unset( $e );
			return time() + WEEK_IN_SECONDS;
		}
	}

	/**
	 * A failed email: look into it within a minute instead of waiting for the hour.
	 *
	 * @param string $error  Error.
	 * @param array  $mail   Mail.
	 * @param array  $s      Settings.
	 * @param int    $log_id Log id.
	 */
	public static function on_failure( $error, $mail, $s, $log_id ): void {
		unset( $mail, $s );
		if ( 'off' === self::settings()['mode'] ) {
			return;
		}
		DFSMTP_Brain_Memory::failed( is_string( $error ) ? $error : '', (int) $log_id );
		// WordPress ignores a second identical single event within ten minutes.
		wp_schedule_single_event( time() + 60, self::HOOK_TICK, array( 'failure' ) );
	}

	/**
	 * Keep the picture current when it matters: a failure, or the first
	 * success after failures, makes the learned picture stale straight away
	 * (a healthy site's every email does not).
	 *
	 * @param int   $log_id  Log row.
	 * @param array $mail    Mail.
	 * @param bool  $success Whether it went.
	 */
	public static function on_logged( $log_id, $mail, $success ): void {
		unset( $mail );
		if ( ! $success ) {
			DFSMTP_Brain_Pulse::forget();
			return;
		}
		// Email works again after failing: remember what fixed it.
		if ( null !== DFSMTP_Brain_Memory::open_episode() && 'off' !== self::settings()['mode'] ) {
			DFSMTP_Brain_Memory::sent( (int) $log_id );
			DFSMTP_Brain_Pulse::forget();
		}
		$cached = get_option( DFSMTP_Brain_Pulse::OPT, array() );
		if ( is_array( $cached ) && (int) ( $cached['streak'] ?? 0 ) > 0 ) {
			DFSMTP_Brain_Pulse::forget();
		}
	}

	/**
	 * The connection settings changed (by hand, by an import, by a fix or an
	 * Undo): what the Brain knew about the mail server no longer holds. Drop
	 * it, so nothing on the screen describes the old server, and look again
	 * within a minute.
	 *
	 * @param mixed $before Settings before.
	 * @param mixed $after  Settings after.
	 */
	public static function settings_changed( $before, $after ): void {
		$old = is_array( $before ) ? $before : array();
		$new = is_array( $after ) ? $after : array();

		// The suppression list changed by hand: which addresses still need
		// dealing with changed with it, so the picture is redrawn now rather
		// than within the half hour.
		if ( (string) ( $old['suppression_list'] ?? '' ) !== (string) ( $new['suppression_list'] ?? '' ) ) {
			DFSMTP_Mailer::instance()->flush_settings_cache();
			DFSMTP_Brain_Pulse::forget();
			if ( ! self::disabled() ) {
				self::save_state( array( 'quick' => DFSMTP_Brain_Doctor::examine( false ) ) );
			}
		}

		DFSMTP_Brain_Memory::settings_changed( $old, $new );

		$changed = false;
		foreach ( array( 'host', 'port', 'encryption', 'auth', 'username', 'password', 'from_email', 'provider' ) as $key ) {
			if ( (string) ( $old[ $key ] ?? '' ) !== (string) ( $new[ $key ] ?? '' ) ) {
				$changed = true;
				break;
			}
		}
		if ( ! $changed ) {
			return;
		}
		$doctor = (array) ( self::state()['doctor'] ?? array() );
		if ( ! empty( $doctor['checks'] ) ) {
			$doctor['checks'] = array_values( array_filter( (array) $doctor['checks'], static fn( $c ) => ! in_array( $c['id'] ?? '', array( 'connection', 'certificate', 'sender', 'username' ), true ) ) );
			$doctor['counts'] = self::count_checks( $doctor['checks'] );
		}
		self::save_state(
			array(
				'probe'      => null,
				'last_probe' => 0,
				'doctor'     => $doctor,
			)
		);
		if ( ! self::disabled() && 'off' !== self::settings()['mode'] ) {
			wp_schedule_single_event( time() + 60, self::HOOK_TICK, array( 'settings' ) );
		}
	}

	/**
	 * Checks counted by status.
	 *
	 * @param array $checks Checks.
	 * @return array<string,int>
	 */
	private static function count_checks( array $checks ): array {
		$counts = array(
			'pass' => 0,
			'info' => 0,
			'warn' => 0,
			'fail' => 0,
		);
		foreach ( $checks as $c ) {
			if ( isset( $counts[ $c['status'] ?? '' ] ) ) {
				++$counts[ $c['status'] ];
			}
		}
		return $counts;
	}

	// ── The background work ──────────────────────────────────────────────────

	/**
	 * The hourly (and after-a-failure) check.
	 *
	 * @param string $reason Why it runs.
	 */
	public static function tick( $reason = '' ): void {
		if ( self::disabled() ) {
			return;
		}
		if ( 'off' === self::settings()['mode'] ) {
			DFSMTP_Brain_Guard::tick(); // Paused: nothing is checked, and no hold outlives the pause.
			return;
		}
		$reason = is_string( $reason ) ? $reason : '';
		if ( 'settings' === $reason ) {
			self::daily(); // New settings: the full check, a minute after the change.
			return;
		}
		if ( 'hold' === $reason ) {
			DFSMTP_Brain_Guard::tell_owner(); // A flood is being held: say so by email.
			return;
		}
		if ( 'inbox' === $reason ) {
			DFSMTP_Brain_Inbox::run( 20.0 ); // Just switched on: the first read now.
			return;
		}
		self::save_state( array( 'last_tick' => time() ) );

		$pulse   = DFSMTP_Brain_Pulse::snapshot( true );
		$quick   = DFSMTP_Brain_Doctor::examine( false );
		$state   = self::state();
		$failing = (int) ( $pulse['streak'] ?? 0 ) >= 2 || 'failure' === $reason || self::has_anomaly( $pulse, array( 'failures', 'streak' ) );

		$probe = null;
		$s     = DFSMTP_Brain_Doctor::settings();
		if ( $failing && ! empty( $s['host'] ) && ( time() - (int) ( $state['last_probe'] ?? 0 ) ) > self::PROBE_EVERY ) {
			$probe = DFSMTP_Brain_Doctor::probe_current( $s );
			self::save_state(
				array(
					'last_probe' => time(),
					'probe'      => DFSMTP_Brain_Doctor::public_probe( $probe ),
				)
			);
		}
		self::save_state( array( 'quick' => $quick ) );

		if ( 'autopilot' === self::settings()['mode'] ) {
			self::autopilot( $pulse, $probe );
		}
		self::watch();
		DFSMTP_Brain_Guard::tick();

		// The slower extras last, so the checks above always get their turn.
		// Older emails logged without a kind: work out a few seconds' worth.
		if ( self::trusted( 'kinds' ) ) {
			DFSMTP_Brain_Kinds::learn_old( 2.0 );
		}
		// Bounces that came back to the sending mailbox (only when switched on).
		if ( DFSMTP_Brain_Inbox::get()['on'] ) {
			DFSMTP_Brain_Inbox::run( 15.0 );
		}
	}

	/**
	 * The daily full examination.
	 */
	public static function daily(): void {
		if ( self::disabled() || 'off' === self::settings()['mode'] ) {
			return;
		}
		$exam = self::with_dns_history( DFSMTP_Brain_Doctor::examine( true ) );
		self::save_state(
			array(
				'last_daily' => time(),
				'doctor'     => $exam,
				'last_probe' => time(),
				'probe'      => $exam['probe'],
			)
		);
		if ( 'autopilot' === self::settings()['mode'] ) {
			self::autopilot( DFSMTP_Brain_Pulse::snapshot(), null, $exam );
		}
	}

	/**
	 * Compare the domain's DNS with the last full check, note any change in
	 * the diary, and tell each DNS problem what changed and when.
	 *
	 * @since 2.3.0
	 *
	 * @param array $exam Full examination.
	 * @return array The same, with the history added to DNS problems.
	 */
	private static function with_dns_history( array $exam ): array {
		DFSMTP_Brain_Memory::watch_dns( DFSMTP_Brain_Doctor::seen_dns() );
		foreach ( (array) ( $exam['checks'] ?? array() ) as $i => $c ) {
			if ( in_array( $c['id'] ?? '', array( 'spf', 'dkim', 'dmarc', 'mx' ), true ) && in_array( $c['status'], array( 'fail', 'warn' ), true ) ) {
				$was = DFSMTP_Brain_Memory::dns_change_for( (string) $c['id'] );
				if ( '' !== $was ) {
					$exam['checks'][ $i ]['detail'] = trim( (string) $c['detail'] . ' ' . $was );
				}
			}
		}
		return $exam;
	}

	/**
	 * Run the full Doctor now (from the screen, an ability or the assistant).
	 *
	 * @return array Examination.
	 */
	public static function examine_now(): array {
		$exam = self::with_dns_history( DFSMTP_Brain_Doctor::examine( true ) );
		DFSMTP_Brain_Pulse::snapshot( true );
		self::save_state(
			array(
				'last_daily' => time(),
				'doctor'     => $exam,
				'last_probe' => time(),
				'probe'      => $exam['probe'],
			)
		);
		return $exam;
	}

	/**
	 * The first look, when the DadsFam AI screen opens before any full
	 * check has run: the full Doctor straight away (rather than waiting for
	 * the schedule, so the health score is measured, not assumed), and a
	 * first go at working out what the older emails in the log were.
	 *
	 * @return array{exam:array,learned:array}
	 */
	public static function first_look(): array {
		// The check first: it is what makes this the first look, done.
		$exam    = self::examine_now();
		$learned = array(
			'labelled' => 0,
			'by'       => array(),
			'done'     => true,
		);
		if ( self::trusted( 'kinds' ) ) {
			$learned = DFSMTP_Brain_Kinds::learn_old( 4.0 );
		}
		return array(
			'exam'    => $exam,
			'learned' => $learned,
		);
	}

	/**
	 * Whether the screen should take its first look: set up, not paused,
	 * and no full check has run yet.
	 *
	 * @return bool
	 */
	public static function needs_first_look(): bool {
		if ( self::disabled() || 'off' === self::settings()['mode'] ) {
			return false;
		}
		$s = DFSMTP_Brain_Doctor::settings();
		return ! empty( $s['host'] ) && empty( self::state()['last_daily'] );
	}

	/**
	 * The weekly letter (only when switched on).
	 */
	public static function letter(): void {
		if ( self::disabled() || empty( self::settings()['letter'] ) ) {
			return;
		}
		DFSMTP_Brain_Letter::send();
	}

	// ── Fixes ────────────────────────────────────────────────────────────────

	/**
	 * The latest examination: the full one if recent, refreshed by the quick
	 * hourly checks.
	 *
	 * @return array
	 */
	public static function examination(): array {
		$st   = self::state();
		$deep = (array) ( $st['doctor'] ?? array() );
		$fast = (array) ( $st['quick'] ?? array() );
		if ( empty( $deep['checks'] ) && empty( $fast['checks'] ) ) {
			return array(
				'at'     => 0,
				'checks' => array(),
				'counts' => array(),
			);
		}
		if ( empty( $deep['checks'] ) ) {
			return $fast;
		}
		if ( empty( $fast['checks'] ) || (int) $fast['at'] <= (int) $deep['at'] ) {
			return $deep;
		}
		// Newer quick results replace the same checks; the rest stay from the full run.
		$by_id = array();
		foreach ( $deep['checks'] as $c ) {
			$by_id[ $c['id'] ] = $c;
		}
		foreach ( $fast['checks'] as $c ) {
			$by_id[ $c['id'] ] = $c;
		}
		$deep['checks'] = array_values( $by_id );
		return $deep;
	}

	/**
	 * Fixes ready to apply.
	 *
	 * @return array[] Each: id, op, args, kind, label, title, detail, safe.
	 */
	public static function fixes(): array {
		$exam      = self::examination();
		$dismissed = (array) ( self::state()['dismissed'] ?? array() );
		$out       = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			if ( empty( $c['fix'] ) || ! in_array( $c['status'], array( 'fail', 'warn', 'info' ), true ) ) {
				continue;
			}
			$fix = $c['fix'];
			if ( in_array( $fix['op'], array( 'open_settings', 'open_plugins', 'doctor' ), true ) ) {
				continue; // Navigation, not a repair.
			}
			$id = self::fix_id( $fix['op'], (array) $fix['args'], $c['id'] );
			if ( isset( $dismissed[ $id ] ) && ( time() - (int) $dismissed[ $id ] ) < 30 * DAY_IN_SECONDS ) {
				continue;
			}
			$out[] = array(
				'id'     => $id,
				'check'  => $c['id'],
				'op'     => $fix['op'],
				'args'   => (array) $fix['args'],
				'kind'   => (string) $fix['kind'],
				'label'  => (string) $fix['label'],
				'title'  => $c['title'],
				'detail' => $c['detail'],
				'safe'   => ! empty( $fix['safe'] ),
				'status' => $c['status'],
			);
		}
		return $out;
	}

	/**
	 * A stable id for a fix.
	 *
	 * @param string $op    Op.
	 * @param array  $args  Args.
	 * @param string $check Check id.
	 * @return string
	 */
	public static function fix_id( string $op, array $args, string $check ): string {
		return substr( md5( $op . '|' . wp_json_encode( $args ) . '|' . $check ), 0, 12 );
	}

	/**
	 * Apply a prepared fix by id.
	 *
	 * @param string $fix_id Fix id.
	 * @param string $by     Who asked: you, autopilot, assistant, ability.
	 * @return array Result (ok, message, entry).
	 */
	public static function apply_fix( string $fix_id, string $by = 'you' ): array {
		foreach ( self::fixes() as $fix ) {
			if ( $fix['id'] === $fix_id ) {
				return self::apply( $fix['op'], $fix['args'], $by, $fix['title'], $fix['kind'] );
			}
		}
		return array(
			'ok'      => false,
			'message' => __( 'That fix is no longer needed, or was already applied.', 'dadsfam-email-smtp' ),
			'entry'   => 0,
		);
	}

	/**
	 * Carry out a repair and write it in the diary.
	 *
	 * @param string $op    Repair.
	 * @param array  $args  Arguments.
	 * @param string $by    Who asked.
	 * @param string $title What the problem was.
	 * @param string $kind  Kind (for learning).
	 * @return array{ok:bool,message:string,entry:int,detail:array}
	 */
	public static function apply( string $op, array $args, string $by = 'you', string $title = '', string $kind = '' ): array {
		$kind   = '' !== $kind ? $kind : $op;
		$before = DFSMTP_Brain_Doctor::settings();
		$res    = DFSMTP_Brain_Doctor::repair( $op, $args );
		$entry  = 0;

		// A settings fix that was already in place changed nothing: say so, keep
		// it out of the diary and out of what Autopilot learns from, and bring
		// the stored check up to date so the fix is not offered again.
		if ( $res['ok'] && empty( $res['changes'] ) && in_array( $op, self::SETTINGS_OPS, true ) ) {
			self::recheck_after( $op );
			if ( 'connection' === $op ) {
				self::remember_working_probe( $res );
			}
			return array(
				'ok'      => true,
				'message' => 'connection' === $op ? $res['message'] : __( 'That was already in place, so nothing needed changing.', 'dadsfam-email-smtp' ),
				'entry'   => 0,
				'detail'  => $res['detail'],
			);
		}

		if ( $res['ok'] ) {
			$undo = array();
			if ( in_array( $op, array( 'suppress', 'unsuppress' ), true ) && isset( $res['changes']['suppression_list'] ) ) {
				$old  = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $before['suppression_list'] ?? '' ) ) ) ) );
				$new  = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) $res['changes']['suppression_list'][1] ) ) ) );
				$undo = 'suppress' === $op
					? array( 'remove_suppressed' => array_values( array_diff( $new, $old ) ) )
					: array( 'add_suppressed' => array_values( array_diff( $old, $new ) ) );
			}
			$entry = self::write_diary(
				array(
					'by'      => $by,
					'op'      => $op,
					'kind'    => $kind,
					'title'   => '' !== $title ? $title : $res['message'],
					'message' => $res['message'],
					'changes' => $res['changes'],
					'undo'    => $undo,
				)
			);
			self::learn( $kind, 'applied' );

			// The connection just proven is what the mail server looks like now.
			if ( 'connection' === $op ) {
				self::remember_working_probe( $res );
			}

			// Autopilot connection changes are watched, and put back if they turn out worse.
			if ( 'connection' === $op && ! empty( $res['changes'] ) ) {
				$watch   = (array) ( self::state()['watch'] ?? array() );
				$watch[] = array(
					'entry' => $entry,
					'at'    => time(),
				);
				self::save_state( array( 'watch' => array_slice( $watch, -5 ) ) );
			}

			// Whatever was fixed is re-checked straight away, against a fresh
			// picture (a suppressed address must not still count as a bounce).
			DFSMTP_Brain_Pulse::forget();
			self::recheck_after( $op );
			self::save_state( array( 'quick' => DFSMTP_Brain_Doctor::examine( false ) ) );
		}

		return array(
			'ok'      => $res['ok'],
			'message' => $res['message'],
			'entry'   => $entry,
			'detail'  => $res['detail'],
		);
	}

	/**
	 * Keep the connection a repair just proved as the latest look at the
	 * mail server.
	 *
	 * @param array $res Repair result.
	 */
	private static function remember_working_probe( array $res ): void {
		foreach ( array_reverse( (array) ( $res['detail']['tried'] ?? array() ) ) as $p ) {
			if ( ! empty( $p['ok'] ) ) {
				self::save_state(
					array(
						'last_probe' => time(),
						'probe'      => $p,
					)
				);
				return;
			}
		}
	}

	/**
	 * Re-check, after a fix, what only the full examination looks at. The
	 * hourly quick check refreshes everything else, but DNS is read only in
	 * the full one, so without this a fixed DKIM selector would still show as
	 * a problem (and be offered, and re-applied by Autopilot) until the next
	 * daily check.
	 *
	 * @param string $op Repair just made.
	 */
	private static function recheck_after( string $op ): void {
		if ( 'dkim_selector' !== $op ) {
			return;
		}
		$deep = (array) ( self::state()['doctor'] ?? array() );
		if ( empty( $deep['checks'] ) ) {
			return;
		}
		$dns    = array( 'dns', 'spf', 'dkim', 'dmarc', 'mx' );
		$fresh  = DFSMTP_Brain_Doctor::check_dns( DFSMTP_Brain_Doctor::settings() );
		$checks = array();
		$placed = false;
		foreach ( (array) $deep['checks'] as $c ) {
			if ( ! in_array( $c['id'] ?? '', $dns, true ) ) {
				$checks[] = $c;
				continue;
			}
			if ( ! $placed ) {
				$checks = array_merge( $checks, $fresh );
				$placed = true;
			}
		}
		if ( ! $placed ) {
			$checks = array_merge( $checks, $fresh );
		}
		$deep['checks'] = $checks;
		$deep['counts'] = self::count_checks( $checks );
		self::save_state( array( 'doctor' => $deep ) );
	}

	/**
	 * Undo a diary entry. A setting changed by hand since is left alone.
	 *
	 * @param int    $entry_id Entry id.
	 * @param string $by       Who asked.
	 * @param string $note     Why (shown in the diary).
	 * @return array{ok:bool,message:string,kept:string[]}
	 */
	public static function undo( int $entry_id, string $by = 'you', string $note = '' ): array {
		$entry = null;
		foreach ( self::diary() as $e ) {
			if ( (int) $e['id'] === $entry_id ) {
				$entry = $e;
			}
		}
		if ( ! $entry ) {
			return array(
				'ok'      => false,
				'message' => __( 'That change is no longer in the diary.', 'dadsfam-email-smtp' ),
				'kept'    => array(),
			);
		}
		if ( ! empty( $entry['undone'] ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That change was already undone.', 'dadsfam-email-smtp' ),
				'kept'    => array(),
			);
		}

		// What older emails were: every one worked out goes back to having no
		// kind, and it is not tried again until switched back on.
		if ( 'learn_kinds' === ( $entry['op'] ?? '' ) ) {
			$n = DFSMTP_Brain_Kinds::forget_learned();
			self::update_settings( array( 'kinds_off' => array_merge( self::settings()['kinds_off'], array( 'kinds' ) ) ) );
			foreach ( self::diary() as $e ) {
				if ( 'learn_kinds' === ( $e['op'] ?? '' ) && empty( $e['undone'] ) ) {
					self::update_diary(
						(int) $e['id'],
						array(
							'undone'    => true,
							'undone_at' => time(),
							'undone_by' => $by,
							'note'      => $note,
						)
					);
				}
			}
			self::learn( 'kinds', 'undone' );
			return array(
				'ok'      => true,
				'message' => sprintf(
					/* translators: %s: number of emails. */
					_n( 'Put back: %s older email is one of "Other emails" again, and I will leave older emails alone. Switch "Recognising older emails" back on under What you have taught me to let me try again.', 'Put back: %s older emails are "Other emails" again, and I will leave older emails alone. Switch "Recognising older emails" back on under What you have taught me to let me try again.', $n, 'dadsfam-email-smtp' ),
					number_format_i18n( $n )
				),
				'kept'    => array(),
			);
		}

		$s       = DFSMTP_Brain_Doctor::settings();
		$restore = array();
		$kept    = array();
		foreach ( (array) $entry['changes'] as $key => $pair ) {
			if ( 'suppression_list' === $key && ( ! empty( $entry['undo']['remove_suppressed'] ) || ! empty( $entry['undo']['add_suppressed'] ) ) ) {
				// Only the addresses this change touched, whatever else changed since.
				$list = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $s['suppression_list'] ?? '' ) ) ) ) );
				$list = array_values( array_diff( $list, (array) ( $entry['undo']['remove_suppressed'] ?? array() ) ) );
				$list = array_values( array_unique( array_merge( $list, (array) ( $entry['undo']['add_suppressed'] ?? array() ) ) ) );

				$restore['suppression_list'] = implode( "\n", $list );
				continue;
			}
			$now = $s[ $key ] ?? null;
			if ( $now == $pair[1] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- "587" and 587 are the same setting.
				$restore[ $key ] = $pair[0];
			} else {
				$kept[] = $key;
			}
		}
		if ( ! empty( $restore ) ) {
			DFSMTP_Brain_Doctor::write( $restore );
		}

		self::update_diary(
			$entry_id,
			array(
				'undone'    => true,
				'undone_at' => time(),
				'undone_by' => $by,
				'note'      => $note,
			)
		);
		if ( 'autopilot' !== $by ) {
			self::learn( (string) $entry['kind'], 'undone' );
		}
		self::save_state( array( 'quick' => DFSMTP_Brain_Doctor::examine( false ) ) );

		$message = empty( $kept )
			? __( 'Put back as it was.', 'dadsfam-email-smtp' )
			/* translators: %s: setting names. */
			: sprintf( __( 'Put back, except %s, which you have changed yourself since.', 'dadsfam-email-smtp' ), implode( ', ', $kept ) );
		return array(
			'ok'      => true,
			'message' => $message,
			'kept'    => $kept,
		);
	}

	/**
	 * Undo everything the Brain changed that is still in place.
	 *
	 * @param string $by Who asked.
	 * @return int How many changes were undone.
	 */
	public static function undo_all( string $by = 'you' ): int {
		$n = 0;
		foreach ( array_reverse( self::diary() ) as $e ) {
			if ( empty( $e['undone'] ) && ! empty( $e['changes'] ) ) {
				$res = self::undo( (int) $e['id'], $by );
				if ( $res['ok'] ) {
					++$n;
				}
			}
		}
		return $n;
	}

	/**
	 * "Not this one": hide a fix for 30 days and learn from it.
	 *
	 * @param string $fix_id Fix id.
	 * @return bool
	 */
	public static function dismiss( string $fix_id ): bool {
		foreach ( self::fixes() as $fix ) {
			if ( $fix['id'] === $fix_id ) {
				$dismissed            = (array) ( self::state()['dismissed'] ?? array() );
				$dismissed[ $fix_id ] = time();
				self::save_state( array( 'dismissed' => $dismissed ) );
				self::learn( $fix['kind'], 'dismissed' );
				return true;
			}
		}
		return false;
	}

	// ── Learning from you ────────────────────────────────────────────────────

	/**
	 * Remember what you did with a kind of fix.
	 *
	 * @param string $kind  Kind.
	 * @param string $event applied|undone|dismissed.
	 */
	public static function learn( string $kind, string $event ): void {
		if ( '' === $kind ) {
			return;
		}
		$trust = (array) ( self::state()['trust'] ?? array() );
		$t     = (array) ( $trust[ $kind ] ?? array() );
		$t     = array_merge(
			array(
				'applied'   => 0,
				'undone'    => array(),
				'dismissed' => array(),
			),
			$t
		);
		if ( 'applied' === $event ) {
			++$t['applied'];
		} else {
			$t[ $event ][] = time();
			$t[ $event ]   = array_slice( array_values( array_filter( (array) $t[ $event ], static fn( $ts ) => (int) $ts > time() - 90 * DAY_IN_SECONDS ) ), -20 );
		}
		$trust[ $kind ] = $t;
		self::save_state( array( 'trust' => $trust ) );
	}

	/**
	 * Whether Autopilot may do a kind of fix by itself.
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function trusted( string $kind ): bool {
		if ( in_array( $kind, self::settings()['kinds_off'], true ) ) {
			return false;
		}
		if ( in_array( $kind, self::OPT_IN, true ) && ! in_array( $kind, self::settings()['kinds_on'], true ) ) {
			return false; // Off until you switch it on.
		}
		$t      = (array) ( ( self::state()['trust'] ?? array() )[ $kind ] ?? array() );
		$recent = 0;
		foreach ( array_merge( (array) ( $t['undone'] ?? array() ), (array) ( $t['dismissed'] ?? array() ) ) as $ts ) {
			if ( (int) $ts > time() - 30 * DAY_IN_SECONDS ) {
				++$recent;
			}
		}
		return $recent < 2;
	}

	/**
	 * What the Brain has learned about each kind of fix, for the screen.
	 *
	 * @return array[]
	 */
	public static function lessons(): array {
		$kinds = array(
			'connection' => __( 'Switching to a connection that works', 'dadsfam-email-smtp' ),
			'sender'     => __( 'Sending from the account address', 'dadsfam-email-smtp' ),
			'dkim'       => __( 'Using the DKIM selector your domain publishes', 'dadsfam-email-smtp' ),
			'username'   => __( 'Correcting a provider\'s username', 'dadsfam-email-smtp' ),
			'table'      => __( 'Rebuilding the email log table', 'dadsfam-email-smtp' ),
			'cron'       => __( 'Putting scheduled tasks back', 'dadsfam-email-smtp' ),
			'kinds'      => __( 'Recognising older emails', 'dadsfam-email-smtp' ),
			'resend'     => __( 'Sending emails again once a fix has worked', 'dadsfam-email-smtp' ),
			'hold'       => __( 'Holding a flood of emails from one form or plugin', 'dadsfam-email-smtp' ),
		);
		$off   = self::settings()['kinds_off'];
		$on    = self::settings()['kinds_on'];
		$trust = (array) ( self::state()['trust'] ?? array() );
		$out   = array();
		foreach ( $kinds as $kind => $label ) {
			$t     = (array) ( $trust[ $kind ] ?? array() );
			$opt   = in_array( $kind, self::OPT_IN, true );
			$out[] = array(
				'kind'      => $kind,
				'label'     => $label,
				'opt_in'    => $opt,
				'on'        => $opt ? in_array( $kind, $on, true ) && ! in_array( $kind, $off, true ) : ! in_array( $kind, $off, true ),
				'applied'   => (int) ( $t['applied'] ?? 0 ),
				'undone'    => count( (array) ( $t['undone'] ?? array() ) ),
				'dismissed' => count( (array) ( $t['dismissed'] ?? array() ) ),
				'asks'      => ! self::trusted( $kind ),
			);
		}
		return $out;
	}

	// ── Autopilot ────────────────────────────────────────────────────────────

	/**
	 * Apply what is safe, by itself.
	 *
	 * @param array      $pulse Pulse.
	 * @param array|null $probe A probe just taken, if any.
	 * @param array|null $exam  A full examination just taken, if any.
	 */
	private static function autopilot( array $pulse, ?array $probe = null, ?array $exam = null ): void {
		$s = DFSMTP_Brain_Doctor::settings();

		// 1. Email is failing and the mail server cannot be reached the way it
		// is set up: find a connection that signs in and switch to it.
		$probe = $probe ?? ( $exam['probe'] ?? null );
		if ( is_array( $probe ) && empty( $probe['ok'] ) && in_array( $probe['stage_failed'] ?? '', array( 'resolve', 'connect', 'greeting', 'ehlo', 'tls' ), true ) && self::trusted( 'connection' ) ) {
			$res = self::apply( 'connection', array(), 'autopilot', __( 'Your mail server could not be reached the way it was set up', 'dadsfam-email-smtp' ), 'connection' );
			if ( ! $res['ok'] ) {
				self::note_once( 'connection-' . md5( (string) ( $probe['error'] ?? '' ) ), $res['message'] );
			}
		}

		// 2. Fixes the Doctor marked safe (proven DKIM selector, rebuilt table,
		// lost schedules, SendGrid's username, a From address the server refused).
		foreach ( self::fixes() as $fix ) {
			if ( ! $fix['safe'] || 'connection' === $fix['op'] || ! self::trusted( $fix['kind'] ) ) {
				continue;
			}
			if ( 'from_match' === $fix['op'] && 'fail' !== $fix['status'] ) {
				continue; // Only once real emails have been refused for the sender.
			}
			self::apply( $fix['op'], $fix['args'], 'autopilot', $fix['title'], $fix['kind'] );
		}

		// 3. Email works again after failing: send what failed meanwhile,
		// once, when you have allowed it (2.3.0).
		if ( self::trusted( 'resend' ) && ! self::pro_retries() && 0 === (int) ( $pulse['streak'] ?? 0 ) ) {
			$r = DFSMTP_Brain_Memory::recoverable();
			if ( ! empty( $r['ids'] ) ) {
				DFSMTP_Brain_Memory::resend_recovered( 'autopilot' );
				self::learn( 'resend', 'applied' );
			}
		}
	}

	/**
	 * Whether DadsFam SMTP PRO's automatic retry is on: it sends failed
	 * emails again by itself, so nothing here should as well.
	 *
	 * @return bool
	 */
	public static function pro_retries(): bool {
		$s = DFSMTP_Brain_Doctor::settings();
		return defined( 'DFSMTPP_VERSION' ) && ! empty( $s['retry_enabled'] );
	}

	/**
	 * Check Autopilot's own connection changes, and put one back if it made
	 * things worse.
	 */
	private static function watch(): void {
		$watch = (array) ( self::state()['watch'] ?? array() );
		if ( empty( $watch ) ) {
			return;
		}
		$keep = array();
		foreach ( $watch as $w ) {
			if ( time() - (int) $w['at'] > DAY_IN_SECONDS ) {
				continue; // A day without trouble: it worked.
			}
			$entry = null;
			foreach ( self::diary() as $e ) {
				if ( (int) $e['id'] === (int) $w['entry'] ) {
					$entry = $e;
				}
			}
			if ( ! $entry || ! empty( $entry['undone'] ) || 'autopilot' !== $entry['by'] ) {
				continue;
			}
			$s   = DFSMTP_Brain_Doctor::settings();
			$now = DFSMTP_Brain_Doctor::probe_current( $s, array( 'timeout' => 8 ) );
			if ( ! empty( $now['ok'] ) ) {
				$keep[] = $w;
				continue;
			}
			// The new connection stopped working: would the old one work again?
			$old = $s;
			foreach ( (array) $entry['changes'] as $key => $pair ) {
				$old[ $key ] = $pair[0];
			}
			$then = DFSMTP_Brain_Doctor::probe_current( $old, array( 'timeout' => 8 ) );
			if ( ! empty( $then['ok'] ) ) {
				self::undo( (int) $entry['id'], 'autopilot', __( 'The new connection stopped working and the old one works again, so I put it back.', 'dadsfam-email-smtp' ) );
				self::learn( (string) $entry['kind'], 'undone' );
			} else {
				$keep[] = $w;
			}
		}
		self::save_state( array( 'watch' => $keep ) );
	}

	/**
	 * Note something in the diary once (for things Autopilot could not fix).
	 *
	 * @param string $key     Dedupe key.
	 * @param string $message Message.
	 */
	private static function note_once( string $key, string $message ): void {
		$notes = (array) ( self::state()['notes'] ?? array() );
		if ( isset( $notes[ $key ] ) && time() - (int) $notes[ $key ] < DAY_IN_SECONDS ) {
			return;
		}
		$notes[ $key ] = time();
		self::save_state( array( 'notes' => array_slice( $notes, -30, null, true ) ) );
		self::write_diary(
			array(
				'by'      => 'autopilot',
				'op'      => 'note',
				'kind'    => 'note',
				'title'   => __( 'Could not fix this by myself', 'dadsfam-email-smtp' ),
				'message' => $message,
			)
		);
	}

	/**
	 * Whether the pulse shows one of these anomalies.
	 *
	 * @param array    $pulse Pulse.
	 * @param string[] $types Types.
	 * @return bool
	 */
	private static function has_anomaly( array $pulse, array $types ): bool {
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			if ( in_array( $a['type'] ?? '', $types, true ) ) {
				return true;
			}
		}
		return false;
	}

	// ── What it tells you ────────────────────────────────────────────────────

	/**
	 * Everything that needs a person, most urgent first.
	 *
	 * @return array[] Each: id, severity, title, text, actions.
	 */
	public static function findings(): array {
		$out   = array();
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$sev   = array(
			'critical' => 0,
			'high'     => 1,
			'medium'   => 2,
			'low'      => 3,
		);

		// A flood that is already being held explains the jump in all email,
		// so it is told once, as the hold (2.3.0).
		$holds    = DFSMTP_Brain_Guard::holds();
		$held_now = 0;
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			$k = (string) ( $a['stream'] ?? '' );
			if ( 'surge' === ( $a['type'] ?? '' ) && '*' !== $k && isset( $holds[ $k ] ) && empty( $holds[ $k ]['ended'] ) ) {
				$held_now += (int) $a['count'];
			}
		}
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			if ( $held_now > 0 && 'surge' === ( $a['type'] ?? '' ) && '*' === ( $a['stream'] ?? '' ) ) {
				$rest = (int) $a['count'] - $held_now;
				if ( $rest < 15 || $rest < 4 * (float) $a['expected'] + 10 ) {
					continue;
				}
			}
			// Failures from a server problem that is over are told as that problem.
			if ( 'failures' === ( $a['type'] ?? '' ) && (int) $a['failed'] - DFSMTP_Brain_Memory::failures_explained() < 3 ) {
				continue;
			}
			$f = self::finding_for_anomaly( $a );
			if ( $f ) {
				$out[] = $f;
			}
		}

		foreach ( (array) ( self::examination()['checks'] ?? array() ) as $c ) {
			if ( 'fail' !== $c['status'] || 'recent' === $c['id'] ) {
				continue; // The failure streak is already told above, from the log.
			}
			$actions = array();
			if ( ! empty( $c['fix'] ) ) {
				$actions[] = array(
					'op'    => $c['fix']['op'],
					'label' => $c['fix']['label'],
					'args'  => $c['fix']['args'] ?? array(),
				);
			}
			$out[] = array(
				'id'       => 'check-' . $c['id'],
				'severity' => in_array( $c['id'], array( 'configured', 'takeover', 'blocking', 'connection' ), true ) ? 'critical' : 'high',
				'title'    => $c['title'],
				'text'     => $c['detail'],
				'actions'  => $actions,
				'steps'    => $c['steps'] ?? array(),
			);
		}

		// A flood being held, or held emails waiting for a person (2.3.0).
		$held = DFSMTP_Brain_Guard::held_counts();
		foreach ( DFSMTP_Brain_Guard::holds() as $kind => $h ) {
			$n      = (int) ( $held[ $kind ] ?? 0 );
			$active = empty( $h['ended'] );
			if ( $n <= 0 ) {
				continue; // Nothing waiting to look at (a hold that is on stays quiet until one comes).
			}
			$what  = DFSMTP_Brain_Pulse::phrase( (string) $kind );
			$out[] = array(
				'id'       => 'hold-' . $kind,
				'severity' => 'high', // Email works; one kind is being held.
				'first'    => $active,
				'title'    => $active
					/* translators: 1: kind of email, 2: number held. */
					? sprintf( _n( 'A flood of %1$s is being held: %2$s so far', 'A flood of %1$s is being held: %2$s so far', $n, 'dadsfam-email-smtp' ), $what, number_format_i18n( $n ) )
					/* translators: 1: kind of email, 2: number still held. */
					: sprintf( _n( 'The flood of %1$s is over: %2$s still held', 'The flood of %1$s is over: %2$s still held', $n, 'dadsfam-email-smtp' ), $what, number_format_i18n( $n ) ),
				'text'     => $active
					? __( 'They came far faster than your site has ever sent them, which is what a form used for spam, or a plugin stuck sending the same email, looks like. They are kept in the log, not sent. Everything else is still going out. Look at them, then send them all or delete them.', 'dadsfam-email-smtp' )
					: __( 'The flood has stopped and these emails flow again. The ones I held are still waiting: send them all if they are real, or delete them.', 'dadsfam-email-smtp' ),
				'actions'  => array(
					array(
						'op'    => 'open_held',
						'label' => __( 'Look at them', 'dadsfam-email-smtp' ),
						'args'  => array( 'kind' => (string) $kind ),
					),
					array(
						'op'      => 'release_hold',
						'label'   => __( 'Send them all', 'dadsfam-email-smtp' ),
						'args'    => array( 'kind' => (string) $kind ),
						'confirm' => __( 'Send every email I held? Do this only if they are real.', 'dadsfam-email-smtp' ),
					),
					array(
						'op'      => 'discard_hold',
						'label'   => __( 'Delete them', 'dadsfam-email-smtp' ),
						'args'    => array( 'kind' => (string) $kind ),
						'confirm' => __( 'Delete every email I held? They are not sent, and they are removed from the log.', 'dadsfam-email-smtp' ),
					),
				),
			);
		}

		// Emails the receiving side sent back, read from the mailbox (2.3.0).
		$bounced = (int) ( $pulse['totals']['bounced_7d'] ?? 0 );
		if ( $bounced > 0 ) {
			$recent = DFSMTP_Brain_Inbox::summary()['recent'];
			$dead   = array();
			foreach ( (array) ( $pulse['bounces'] ?? array() ) as $b ) {
				$dead[] = (string) $b['address'];
			}
			$first   = (array) ( $recent[0] ?? array() );
			$actions = array(
				array(
					'op'    => 'open_bounced',
					'label' => __( 'See them', 'dadsfam-email-smtp' ),
				),
			);
			if ( ! empty( $dead ) ) {
				$actions[] = array(
					'op'      => 'suppress',
					'label'   => __( 'Stop emailing addresses that do not exist', 'dadsfam-email-smtp' ),
					'args'    => array( 'addresses' => array_slice( $dead, 0, 200 ) ),
					'kind'    => 'suppress',
					'confirm' => __( 'Stop all email to the addresses that do not exist? You can undo this.', 'dadsfam-email-smtp' ),
				);
			}
			$out[] = array(
				'id'       => 'bounced',
				'severity' => 'medium',
				/* translators: %s: number of emails. */
				'title'    => sprintf( _n( '%s email came back after it was sent', '%s emails came back after they were sent', $bounced, 'dadsfam-email-smtp' ), number_format_i18n( $bounced ) ),
				'text'     => ( 1 === $bounced
					? __( 'Your mail server accepted it, but the receiving side sent it back.', 'dadsfam-email-smtp' )
					: __( 'Your mail server accepted them, but the receiving side sent them back.', 'dadsfam-email-smtp' ) )
					. ( ! empty( $first['address'] )
						/* translators: 1: address, 2: why. */
						? ' ' . sprintf( __( 'The latest, to %1$s: %2$s.', 'dadsfam-email-smtp' ), (string) $first['address'], self::lower_first( rtrim( (string) $first['why'], '.' ) ) )
						: ' ' . __( 'The email log says why for each one.', 'dadsfam-email-smtp' ) ),
				'actions'  => $actions,
			);
		}

		// Email works again: the emails that failed meanwhile can go now (2.3.0).
		$streak = (int) ( $pulse['streak'] ?? 0 );
		if ( 0 === $streak && ! self::pro_retries() ) {
			$r = DFSMTP_Brain_Memory::recoverable();
			$n = count( $r['ids'] );
			if ( $n > 0 && is_array( $r['episode'] ) ) {
				$ep    = $r['episode'];
				$label = 1 === $n
					? __( 'Send it now', 'dadsfam-email-smtp' )
					/* translators: %s: number of emails. */
					: sprintf( __( 'Send all %s now', 'dadsfam-email-smtp' ), number_format_i18n( $n ) );
				/* translators: %s: number of emails. */
				$ask   = sprintf( _n( 'Send %s email that failed earlier? It goes to the person it was meant for, once.', 'Send %s emails that failed earlier? Each goes to the person it was meant for, once.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) );
				$out[] = array(
					'id'       => 'recovered',
					'severity' => 'high',
					'first'    => true, // Before the failure rate it explains.

					'title'    => sprintf(
						/* translators: %s: number of emails. */
						_n( '%s email failed earlier and was never sent', '%s emails failed earlier and were never sent', $n, 'dadsfam-email-smtp' ),
						number_format_i18n( $n )
					),
					'text'     => self::when_text( (int) $ep['start'], (int) $ep['end'], self::lower_first( rtrim( (string) $ep['title'], '.' ) ) )
						. ' ' . __( 'Email works again now, so they can go out after all, once each, to the people they were meant for.', 'dadsfam-email-smtp' ),
					'actions'  => array(
						array(
							'op'      => 'resend_recovered',
							'label'   => $label,
							'confirm' => $ask,
						),
						array(
							'op'    => 'dismiss_recovered',
							'label' => __( 'Leave them', 'dadsfam-email-smtp' ),
						),
					),
				);
			}
		}

		usort(
			$out,
			static function ( $a, $b ) use ( $sev ) {
				$by = ( $sev[ $a['severity'] ] ?? 9 ) <=> ( $sev[ $b['severity'] ] ?? 9 );
				return 0 !== $by ? $by : (int) empty( $a['first'] ) <=> (int) empty( $b['first'] );
			}
		);
		return $out;
	}

	/**
	 * One anomaly in plain words.
	 *
	 * @param array $a Anomaly.
	 * @return array|null
	 */
	private static function finding_for_anomaly( array $a ): ?array {
		switch ( $a['type'] ?? '' ) {
			case 'streak':
				$reading = DFSMTP_Brain_Errors::read( (string) ( $a['error'] ?? '' ) );
				$fix     = DFSMTP_Brain_Doctor::fix_for_reading( $reading );
				$before  = DFSMTP_Brain_Memory::recall_text( $reading, (string) ( $a['error'] ?? '' ) );
				return array(
					'id'       => 'streak',
					'severity' => 'critical',
					/* translators: %d: number of emails. */
					'title'    => sprintf( __( 'Email is failing: the last %d all failed', 'dadsfam-email-smtp' ), (int) $a['failed'] ),
					'text'     => trim( $reading['title'] . '. ' . $reading['what'] . ' ' . $before ),
					'actions'  => $fix ? array( $fix ) : array(),
					'steps'    => $reading['steps'],
				);
			case 'failures':
				return array(
					'id'       => 'failures',
					'severity' => $a['severity'],
					/* translators: 1: failed, 2: total. */
					'title'    => sprintf( __( '%1$d of %2$d emails failed in the last day', 'dadsfam-email-smtp' ), (int) $a['failed'], (int) $a['of'] ),
					/* translators: %s: usual failure percentage. */
					'text'     => sprintf( __( 'Normally only %s%% fail on your site. The email log shows what the mail server said for each one.', 'dadsfam-email-smtp' ), number_format_i18n( (float) $a['base'], 1 ) ),
					'actions'  => array(
						array(
							'op'    => 'open_failed',
							'label' => __( 'See the failed emails', 'dadsfam-email-smtp' ),
						),
					),
				);
			case 'silence':
				$hours = (int) $a['hours'];
				$all   = '*' === $a['stream'];
				return array(
					'id'       => 'silence-' . $a['stream'],
					'severity' => $a['severity'],
					'title'    => $all
						/* translators: %s: how long. */
						? sprintf( __( 'Your site has not sent an email for %s', 'dadsfam-email-smtp' ), self::hours_text( $hours ) )
						/* translators: 1: kind of email, 2: how long. */
						: sprintf( __( 'No %1$s for %2$s', 'dadsfam-email-smtp' ), DFSMTP_Brain_Pulse::phrase( (string) $a['stream'] ), self::hours_text( $hours ) ),
					'text'     => $all
						/* translators: %s: expected number. */
						? sprintf( __( 'It usually sends about %s in that time. Nothing failed, so nothing was logged: if another plugin has taken over sending, or WordPress cannot send at all, it looks exactly like this.', 'dadsfam-email-smtp' ), number_format_i18n( (float) $a['expected'], 0 ) )
						/* translators: %s: expected number. */
						: sprintf( __( 'Your site usually sends about %s of these by now. Check they are still switched on, and that orders or forms are still coming in.', 'dadsfam-email-smtp' ), number_format_i18n( (float) $a['expected'], 0 ) ),
					'actions'  => array(
						array(
							'op'    => 'doctor',
							'label' => __( 'Run the Doctor', 'dadsfam-email-smtp' ),
						),
						array(
							'op'    => 'send_test',
							'label' => __( 'Send a test email', 'dadsfam-email-smtp' ),
						),
					),
				);
			case 'surge':
				$holds   = DFSMTP_Brain_Guard::holds();
				$stream  = (string) $a['stream'];
				$actions = array(
					array(
						'op'    => 'open_log',
						'label' => __( 'Look at them', 'dadsfam-email-smtp' ),
					),
				);
				if ( '*' !== $stream && ! DFSMTP_Brain_Guard::protected_kind( $stream ) ) {
					if ( isset( $holds[ $stream ] ) && empty( $holds[ $stream ]['ended'] ) ) {
						return null; // Already held: the hold says it all.
					}
					// Only this kind, not everything: receipts and resets keep going.
					$actions[] = array(
						'op'      => 'hold_stream',
						'label'   => __( 'Hold these emails', 'dadsfam-email-smtp' ),
						'args'    => array( 'kind' => $stream ),
						'confirm' => __( 'Hold this kind of email from now on? They are kept in the log, not sent, until you send or delete them. Every other email keeps going out.', 'dadsfam-email-smtp' ),
					);
				}
				$actions[] = array(
					'op'      => 'pause_all',
					'label'   => __( 'Pause all email', 'dadsfam-email-smtp' ),
					'confirm' => __( 'Stop every outgoing email until you switch it back on? Each one is still logged.', 'dadsfam-email-smtp' ),
				);
				return array(
					'id'       => 'surge-' . $a['stream'],
					'severity' => 'high',
					/* translators: 1: count, 2: kind of email. */
					'title'    => sprintf( __( '%1$d %2$s in the last hour', 'dadsfam-email-smtp' ), (int) $a['count'], DFSMTP_Brain_Pulse::phrase( $stream ) ),
					/* translators: %s: usual number. */
					'text'     => sprintf( __( 'Your site usually sends about %s at this time. If this is not a busy moment, a form may be being used to send spam, or a plugin may be stuck sending the same email. Providers suspend accounts that do this.', 'dadsfam-email-smtp' ), number_format_i18n( (float) $a['expected'], 1 ) ),
					'actions'  => $actions,
				);
			case 'slow':
				return array(
					'id'       => 'slow',
					'severity' => 'medium',
					'title'    => __( 'Your mail server has become slow', 'dadsfam-email-smtp' ),
					/* translators: 1: ms now, 2: usual ms. */
					'text'     => sprintf( __( 'Each email now takes about %1$s ms to hand over, against a usual %2$s ms. Pages that send email (checkout, contact forms) wait for it.', 'dadsfam-email-smtp' ), number_format_i18n( (int) $a['recent'] ), number_format_i18n( (int) $a['baseline'] ) ),
					'actions'  => array(
						array(
							'op'    => 'doctor',
							'label' => __( 'Run the Doctor', 'dadsfam-email-smtp' ),
						),
					),
				);
		}
		return null;
	}

	/**
	 * When email was failing, and why, in a sentence: "Between 09:10 and
	 * 09:52 every email failed because …", or "At 09:10 …" for a moment.
	 *
	 * @param int    $start Start.
	 * @param int    $end   End.
	 * @param string $why   Why (lower case, no full stop).
	 * @return string
	 */
	private static function when_text( int $start, int $end, string $why ): string {
		$fmt   = (string) get_option( 'time_format', 'H:i' );
		$today = wp_date( 'Y-m-d', $start ) === wp_date( 'Y-m-d' );
		if ( ! $today ) {
			$fmt = (string) get_option( 'date_format', 'j F' ) . ' ' . $fmt;
		}
		$from = wp_date( $fmt, $start );
		$to   = wp_date( (string) get_option( 'time_format', 'H:i' ), $end );
		if ( wp_date( 'YmdHi', $start ) === wp_date( 'YmdHi', $end ) ) {
			/* translators: 1: time, 2: why. */
			return sprintf( __( 'At %1$s emails failed because %2$s.', 'dadsfam-email-smtp' ), $from, $why );
		}
		/* translators: 1: start time, 2: end time, 3: why. */
		return sprintf( __( 'Between %1$s and %2$s every email failed because %3$s.', 'dadsfam-email-smtp' ), $from, $to, $why );
	}

	/**
	 * Hours as words ("9 hours", "2 days").
	 *
	 * @param int $hours Hours.
	 * @return string
	 */
	private static function hours_text( int $hours ): string {
		if ( $hours >= 48 ) {
			$days = (int) floor( $hours / 24 );
			/* translators: %d: days. */
			return sprintf( _n( '%d day', '%d days', $days, 'dadsfam-email-smtp' ), $days );
		}
		/* translators: %d: hours. */
		return sprintf( _n( '%d hour', '%d hours', max( 1, $hours ), 'dadsfam-email-smtp' ), max( 1, $hours ) );
	}

	/**
	 * Lower-case the first letter (for labels inside a sentence).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower_first( string $text ): string {
		// Keep proper names ("WooCommerce", "DadsFam") and "I" as they are.
		if ( preg_match( '/^(?:[A-Z][a-z]|A )/', $text ) && ! preg_match( '/^(?:DadsFam|WooCommerce|WordPress|Contact Form)/', $text ) ) {
			return strtolower( $text[0] ) . substr( $text, 1 );
		}
		return $text;
	}

	/**
	 * The health score: is this site's email working, out of 100.
	 *
	 * @return array{score:int,parts:array}
	 */
	public static function health(): array {
		$s     = DFSMTP_Brain_Doctor::settings();
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$exam  = self::examination();
		$by_id = array();
		foreach ( (array) ( $exam['checks'] ?? array() ) as $c ) {
			$by_id[ $c['id'] ] = $c['status'];
		}

		$t        = (array) ( $pulse['totals'] ?? array() );
		$attempts = (int) ( $t['sent_7d'] ?? 0 ) + (int) ( $t['failed_7d'] ?? 0 );
		$delivery = $attempts > 0 ? 45 * ( (int) $t['sent_7d'] / $attempts ) : 45;
		if ( (int) ( $pulse['streak'] ?? 0 ) >= 3 ) {
			$delivery = 0;
		}
		$conn_map   = array(
			'pass' => 25,
			'warn' => 15,
			'fail' => 0,
		);
		$connection = isset( $by_id['connection'] ) ? ( $conn_map[ $by_id['connection'] ] ?? 18 ) : 18;
		$dns        = 0;
		$dns_parts  = array(
			'spf'   => 8,
			'dkim'  => 7,
			'dmarc' => 5,
		);
		if ( isset( $by_id['dns'] ) ) {
			$dns = 14; // DNS cannot be read from this server: do not punish the site for it.
		} else {
			foreach ( $dns_parts as $id => $pts ) {
				$st     = $by_id[ $id ] ?? '';
				$weight = array(
					'pass' => 1.0,
					'info' => 0.8, // Fine, with advice (DMARC p=none: watching, not protecting).
					'warn' => 0.5,
					''     => 0.6, // Not checked yet.
				);
				$dns   += $pts * ( $weight[ $st ] ?? 0.0 );
			}
		}
		$config = 10;
		foreach ( array( 'takeover', 'logging', 'table', 'php' ) as $id ) {
			if ( 'fail' === ( $by_id[ $id ] ?? '' ) ) {
				$config = 0;
			} elseif ( 'warn' === ( $by_id[ $id ] ?? '' ) ) {
				$config = min( $config, 6 );
			}
		}
		$score = (int) round( $delivery + $connection + $dns + $config );
		if ( empty( $s['host'] ) ) {
			$score = min( $score, 10 );
		}
		if ( 'fail' === ( $by_id['blocking'] ?? '' ) || 'fail' === ( $by_id['takeover'] ?? '' ) ) {
			$score = min( $score, 25 );
		}
		return array(
			'score' => max( 0, min( 100, $score ) ),
			'parts' => array(
				'delivery'       => (int) round( $delivery ),
				'connection'     => (int) $connection,
				'deliverability' => (int) round( $dns ),
				'setup'          => (int) $config,
			),
		);
	}

	/**
	 * The one-sentence answer to "is my email working?", for the hero.
	 *
	 * @return array{state:string,headline:string,sub:string,score:int,parts:array}
	 */
	public static function status(): array {
		$s      = DFSMTP_Brain_Doctor::settings();
		$pulse  = DFSMTP_Brain_Pulse::snapshot();
		$health = self::health();
		$find   = self::findings();
		$t      = (array) ( $pulse['totals'] ?? array() );
		$sent   = (int) ( $t['sent_7d'] ?? 0 );
		$failed = (int) ( $t['failed_7d'] ?? 0 );
		$last   = (array) ( $pulse['last'] ?? array() );

		$out = array(
			'state'    => 'good',
			'headline' => '',
			'sub'      => '',
			'score'    => $health['score'],
			'parts'    => $health['parts'],
		);

		if ( empty( $s['host'] ) ) {
			$out['state']    = 'bad';
			$out['headline'] = __( 'Email is not set up yet.', 'dadsfam-email-smtp' );
			$out['sub']      = __( 'WordPress is sending with the server\'s own mail, which most hosts block or which lands in spam. Pick your provider in Settings: it takes about two minutes.', 'dadsfam-email-smtp' );
			return $out;
		}
		if ( ! empty( $find ) && 'critical' === $find[0]['severity'] ) {
			$out['state'] = 'bad';
			/* translators: %s: the problem. */
			$out['headline'] = sprintf( __( 'No — %s.', 'dadsfam-email-smtp' ), rtrim( self::lower_first( $find[0]['title'] ), '.' ) );
			$out['sub']      = $find[0]['text'];
			return $out;
		}
		if ( ! empty( $find ) && 'high' === $find[0]['severity'] ) {
			$out['state'] = 'warn';
			/* translators: %s: the problem. */
			$out['headline'] = sprintf( __( 'Mostly — but %s.', 'dadsfam-email-smtp' ), rtrim( self::lower_first( $find[0]['title'] ), '.' ) );
			$out['sub']      = $find[0]['text'];
			return $out;
		}
		if ( 0 === $sent + $failed ) {
			$out['headline'] = __( 'Ready. Nothing has been sent this week.', 'dadsfam-email-smtp' );
			$out['sub']      = __( 'Everything is set up. Send a test email any time to see the whole conversation with your mail server.', 'dadsfam-email-smtp' );
			return $out;
		}
		$tries  = $sent + $failed;
		$streak = (int) ( $pulse['streak'] ?? 0 );
		if ( 0 === $failed ) {
			/* translators: %s: number of emails. */
			$out['headline'] = sprintf( _n( 'Yes. %s email went out this week and none failed.', 'Yes. %s emails went out this week and none failed.', $sent, 'dadsfam-email-smtp' ), number_format_i18n( $sent ) );
		} elseif ( $streak > 0 ) {
			// The newest failed, but not yet three in a row (that is a finding of its own).
			$out['state']    = 'warn';
			$out['headline'] = 1 === $streak
				? __( 'Not right now: the last email failed.', 'dadsfam-email-smtp' )
				/* translators: %d: number of emails. */
				: sprintf( __( 'Not right now: the last %d emails failed.', 'dadsfam-email-smtp' ), $streak );
			global $wpdb;
			$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own log table.
			$error      = (string) $wpdb->get_var( "SELECT error_msg FROM {$table} WHERE status = 'failed' ORDER BY id DESC LIMIT 1" );
			$reading    = DFSMTP_Brain_Errors::read( $error );
			$out['sub'] = $reading['title'] . '. ' . $reading['what'];
			return $out;
		} elseif ( $failed / $tries < 0.02 ) {
			/* translators: 1: sent, 2: failed. */
			$out['headline'] = sprintf( _n( 'Yes. %1$s email went out this week; %2$s failed.', 'Yes. %1$s emails went out this week; %2$s failed.', $sent, 'dadsfam-email-smtp' ), number_format_i18n( $sent ), number_format_i18n( $failed ) );
		} elseif ( $failed / $tries <= 0.1 ) {
			$out['state'] = 'warn';
			/* translators: 1: sent, 2: failed. */
			$out['headline'] = sprintf( _n( 'Mostly. %1$s email went out this week and %2$s failed.', 'Mostly. %1$s emails went out this week and %2$s failed.', $sent, 'dadsfam-email-smtp' ), number_format_i18n( $sent ), number_format_i18n( $failed ) );
		} else {
			$out['state'] = 'warn';
			/* translators: 1: failed, 2: tried. */
			$out['headline'] = sprintf( _n( 'It works now, but %1$s of %2$s email failed this week.', 'It works now, but %1$s of %2$s emails failed this week.', $tries, 'dadsfam-email-smtp' ), number_format_i18n( $failed ), number_format_i18n( $tries ) );
		}
		$bits = array();
		$ms   = (int) ( self::state()['probe']['ms'] ?? 0 );
		if ( $ms > 0 && ! empty( self::state()['probe']['ok'] ) ) {
			/* translators: %s: milliseconds. */
			$bits[] = sprintf( __( 'Your mail server answered in %s ms.', 'dadsfam-email-smtp' ), number_format_i18n( $ms ) );
		}
		if ( ! empty( $last['subject'] ) ) {
			$ago = strtotime( (string) $last['at'] . ' UTC' );
			/* translators: 1: subject, 2: how long ago. */
			$bits[] = sprintf( __( 'The last one, "%1$s", left %2$s ago.', 'dadsfam-email-smtp' ), wp_html_excerpt( (string) $last['subject'], 60, '…' ), human_time_diff( self::db_time( (string) $last['at'] ) ) );
			unset( $ago );
		}
		$out['sub'] = implode( ' ', $bits );
		return $out;
	}

	/**
	 * A time from the log (database clock) as a Unix timestamp.
	 *
	 * @param string $datetime Y-m-d H:i:s in the database's clock.
	 * @return int
	 */
	public static function db_time( string $datetime ): int {
		static $offset = null;
		if ( null === $offset ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the database clock, once per request.
			$now    = (string) $wpdb->get_var( 'SELECT NOW()' );
			$db     = strtotime( $now . ' UTC' );
			$offset = $db ? $db - time() : 0;
		}
		$ts = strtotime( $datetime . ' UTC' );
		return $ts ? $ts - $offset : time();
	}

	/**
	 * Everything the screen needs in one array.
	 *
	 * @return array
	 */
	public static function snapshot(): array {
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$diary = array_reverse( self::diary() );
		$made  = 0;
		foreach ( $diary as $e ) {
			if ( ! empty( $e['changes'] ) && empty( $e['undone'] ) ) {
				++$made;
			}
		}
		return array(
			'settings' => self::settings(),
			'status'   => self::status(),
			'findings' => self::findings(),
			'fixes'    => self::fixes(),
			'exam'     => self::examination(),
			'pulse'    => $pulse,
			'diary'    => array_slice( $diary, 0, 40 ),
			'made'     => $made,
			'lessons'  => self::lessons(),
			'state'    => array(
				'last_tick'  => (int) ( self::state()['last_tick'] ?? 0 ),
				'last_daily' => (int) ( self::state()['last_daily'] ?? 0 ),
				'probe'      => self::state()['probe'] ?? null,
			),
			'off'      => self::disabled(),
		);
	}
}
