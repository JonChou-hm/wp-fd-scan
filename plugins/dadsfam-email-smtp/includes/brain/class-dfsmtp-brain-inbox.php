<?php
/**
 * DadsFam AI for email — the inbox sensor: bounces after sending.
 *
 * Your mail server accepting an email is not the end of its story. The
 * receiving server can still send it back minutes later: no such mailbox,
 * mailbox full, refused as spam. Those "bounce" messages land in the
 * mailbox you send from, and nothing on the website ever sees them, so the
 * log says "Sent" for an email that never arrived.
 *
 * Switched on (it is off until you switch it on), this reads that mailbox
 * over IMAP once an hour, picks out the bounce messages, reads them the way
 * mail servers write them (RFC 3464 delivery reports, and the plain-text
 * ones Exim, qmail and others send), finds the email each one is about —
 * by its Message-ID, which is now recorded for every email sent — and marks
 * it Bounced, with the reason in plain English. Ask then knows ("it left
 * your site, but her mail server sent it back: that mailbox does not
 * exist"), and addresses that do not exist are offered for the suppression
 * list.
 *
 * It only reads. The mailbox is opened read-only, messages are fetched
 * without being marked as read, and nothing is moved or deleted. It talks
 * only to the mail server you give it.
 *
 * A raw socket is the point: no WordPress HTTP or filesystem API speaks
 * IMAP, so the stream functions are annotated rather than replaced.
 * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
 * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fread
 * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
 * phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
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
 * Reads bounce messages from the sending mailbox.
 */
final class DFSMTP_Brain_Inbox {

	/** Settings and what it has read so far (not autoloaded). */
	const OPT = 'dfsmtp_brain_inbox';

	/** Days looked back the first time. */
	const FIRST_DAYS = 3;

	/** Messages looked at per run at most. */
	const PER_RUN = 60;

	/** Most of one message read (bounce reports are small). */
	const MAX_BYTES = 262144;

	/** The longest line a server may send before it is cut (2.3.0). */
	const LINE_MAX = 65536;

	/** The biggest piece a server may announce before the read stops. */
	const LITERAL_MAX = 4 * 262144;

	// ── Settings ─────────────────────────────────────────────────────────────

	/**
	 * Settings and state.
	 *
	 * @return array
	 */
	public static function get(): array {
		$o = get_option( self::OPT, array() );
		return array_merge(
			array(
				'on'         => false,
				'host'       => '',
				'port'       => 993,
				'encryption' => 'ssl',
				'username'   => '',
				'password'   => '',
				'same'       => true,
				'folder'     => 'INBOX',
				'state'      => array(),
			),
			is_array( $o ) ? $o : array()
		);
	}

	/**
	 * Save settings (the password encrypted, as the sending password is).
	 *
	 * @param array $in on, host, port, encryption, username, password, same.
	 * @return array{ok:bool,message:string}
	 */
	public static function save( array $in ): array {
		$o    = self::get();
		$host = strtolower( trim( sanitize_text_field( (string) ( $in['host'] ?? $o['host'] ) ) ) );
		if ( '' !== $host && ! preg_match( '/^[a-z0-9.\-]+$/', $host ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That does not look like a mail server name (for example mail.example.com).', 'dadsfam-email-smtp' ),
			);
		}
		$enc = (string) ( $in['encryption'] ?? $o['encryption'] );
		$enc = in_array( $enc, array( 'ssl', 'tls', 'none' ), true ) ? $enc : 'ssl';

		$o['on']         = ! empty( $in['on'] );
		$o['host']       = $host;
		$o['port']       = max( 1, min( 65535, absint( $in['port'] ?? $o['port'] ) ) );
		$o['encryption'] = $enc;
		$o['username']   = sanitize_text_field( (string) ( $in['username'] ?? $o['username'] ) );
		$o['same']       = ! empty( $in['same'] );
		$o['folder']     = '' !== trim( (string) ( $in['folder'] ?? '' ) ) ? sanitize_text_field( (string) $in['folder'] ) : 'INBOX';
		if ( ! $o['same'] && isset( $in['password'] ) && '' !== (string) $in['password'] ) {
			$enc_pass = DFSMTP_Encryption::encrypt( (string) $in['password'] );
			if ( '' === $enc_pass ) {
				return array(
					'ok'      => false,
					'message' => __( 'This server cannot encrypt the password, so it was not saved.', 'dadsfam-email-smtp' ),
				);
			}
			$o['password'] = $enc_pass;
		}
		if ( $o['on'] && ( '' === $o['host'] || '' === self::credentials( $o )['username'] ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Fill in the mailbox server and the username first.', 'dadsfam-email-smtp' ),
			);
		}
		update_option( self::OPT, $o, false );
		return array(
			'ok'      => true,
			'message' => $o['on']
				? __( 'On. I will read the bounces in that mailbox every hour, and only read them.', 'dadsfam-email-smtp' )
				: __( 'Off. I am not reading your mailbox.', 'dadsfam-email-smtp' ),
		);
	}

	/**
	 * The mailbox server most likely to go with the sending server.
	 *
	 * @param string $smtp_host Sending server.
	 * @return array{host:string,port:int,encryption:string}
	 */
	public static function suggest( string $smtp_host ): array {
		$h     = strtolower( trim( $smtp_host ) );
		$known = array(
			'smtp.gmail.com'           => 'imap.gmail.com',
			'smtp.googlemail.com'      => 'imap.gmail.com',
			'smtp.office365.com'       => 'outlook.office365.com',
			'smtp-mail.outlook.com'    => 'outlook.office365.com',
			'smtp.mail.yahoo.com'      => 'imap.mail.yahoo.com',
			'smtp.zoho.com'            => 'imap.zoho.com',
			'smtp.zoho.eu'             => 'imap.zoho.eu',
			'smtp.mail.me.com'         => 'imap.mail.me.com',
			'smtp.fastmail.com'        => 'imap.fastmail.com',
			'mail.smtp2go.com'         => '',
			'smtp.sendgrid.net'        => '',
			'smtp.mailgun.org'         => '',
			'smtp-relay.brevo.com'     => '',
			'smtp.postmarkapp.com'     => '',
			'relay.mailsenpai.com'     => '',
			'email-smtp.amazonaws.com' => '',
		);
		$host  = $known[ $h ] ?? null;
		if ( null === $host ) {
			if ( preg_match( '/^email-smtp\..+\.amazonaws\.com$/', $h ) ) {
				$host = '';
			} elseif ( 0 === strpos( $h, 'smtp.' ) ) {
				$host = 'imap.' . substr( $h, 5 );
			} else {
				$host = $h; // cPanel and most hosts: mail.example.com does both.
			}
		}
		return array(
			'host'       => $host,
			'port'       => 993,
			'encryption' => 'ssl',
		);
	}

	/**
	 * The username and password to sign in with.
	 *
	 * @param array $o Settings.
	 * @return array{username:string,password:string}
	 */
	private static function credentials( array $o ): array {
		$s    = DFSMTP_Brain_Doctor::settings();
		$user = '' !== (string) $o['username'] ? (string) $o['username'] : (string) ( $s['username'] ?? '' );
		$pass = ! empty( $o['same'] ) ? (string) ( $s['password'] ?? '' ) : (string) $o['password'];
		return array(
			'username' => $user,
			'password' => '' !== $pass ? DFSMTP_Encryption::decrypt( $pass ) : '',
		);
	}

	// ── Reading the mailbox ──────────────────────────────────────────────────

	/**
	 * Sign in and look, without reading anything (the "Test" button).
	 *
	 * @param array|null $o Settings to test (defaults to the saved ones).
	 * @return array{ok:bool,message:string,stage:string,messages:int}
	 */
	public static function test( ?array $o = null ): array {
		$o    = null === $o ? self::get() : array_merge( self::get(), $o );
		$conn = self::open( $o, 12 );
		if ( ! $conn['ok'] ) {
			return array(
				'ok'       => false,
				'message'  => $conn['error'],
				'stage'    => $conn['stage'],
				'messages' => 0,
			);
		}
		$box = self::examine( $conn['fp'], (string) $o['folder'], microtime( true ) + 10 );
		self::close( $conn['fp'] );
		if ( ! $box['ok'] ) {
			return array(
				'ok'       => false,
				'message'  => $box['error'],
				'stage'    => 'folder',
				'messages' => 0,
			);
		}
		return array(
			'ok'       => true,
			/* translators: 1: number of messages, 2: folder name. */
			'message'  => sprintf( _n( 'Signed in. %1$s message in %2$s. I will read only the bounce messages, and never change anything.', 'Signed in. %1$s messages in %2$s. I will read only the bounce messages, and never change anything.', $box['exists'], 'dadsfam-email-smtp' ), number_format_i18n( $box['exists'] ), (string) $o['folder'] ),
			'stage'    => 'done',
			'messages' => (int) $box['exists'],
		);
	}

	/**
	 * The hourly read: new messages since last time, bounces among them,
	 * the emails they are about marked Bounced.
	 *
	 * @param float $seconds Time allowed.
	 * @return array{ok:bool,error:string,looked:int,bounces:int,marked:int}
	 */
	public static function run( float $seconds = 20.0 ): array {
		$out = array(
			'ok'      => false,
			'error'   => '',
			'looked'  => 0,
			'bounces' => 0,
			'marked'  => 0,
		);
		$o   = self::get();
		if ( empty( $o['on'] ) ) {
			$out['error'] = 'off';
			return $out;
		}
		$deadline = microtime( true ) + max( 3.0, $seconds );
		$st       = (array) $o['state'];
		$conn     = self::open( $o, (int) max( 3, min( 12, floor( $seconds / 2 ) ) ), $deadline );
		if ( ! $conn['ok'] ) {
			$out['error'] = $conn['error'];
			self::remember_run( $out );
			return $out;
		}
		$fp  = $conn['fp'];
		$box = self::examine( $fp, (string) $o['folder'], $deadline );
		if ( ! $box['ok'] ) {
			self::close( $fp );
			$out['error'] = $box['error'];
			self::remember_run( $out );
			return $out;
		}
		$last = (int) ( $st['last_uid'] ?? 0 );
		if ( (int) ( $st['uidvalidity'] ?? 0 ) !== (int) $box['uidvalidity'] ) {
			$last = 0; // The mailbox was rebuilt: its numbers mean something else now.
		}
		$uids = 0 === $last
			? self::search( $fp, 'SINCE ' . gmdate( 'j-M-Y', time() - self::FIRST_DAYS * DAY_IN_SECONDS ), $deadline )
			: self::search( $fp, 'UID ' . ( $last + 1 ) . ':*', $deadline );
		$uids = array_values( array_filter( $uids, static fn( $u ) => $u > $last ) );
		sort( $uids );
		// Oldest first, a batch at a time for as long as the time allows. The
		// read position moves only past what was actually read: a message that
		// could not be read now is read next time, never skipped (2.3.0).
		$top   = $last;
		$found = array();
		$stop  = false;
		$stuck = array_map( 'intval', (array) ( $st['stuck'] ?? array() ) ); // UID => runs it could not be read.
		foreach ( array_chunk( $uids, self::PER_RUN ) as $batch ) {
			if ( $stop || microtime( true ) > $deadline ) {
				break;
			}
			$heads = self::fetch_headers( $fp, $batch, $deadline );
			foreach ( $batch as $uid ) {
				if ( microtime( true ) > $deadline ) {
					$stop = true;
					break;
				}
				if ( ! isset( $heads['heads'][ $uid ] ) ) {
					if ( ! $heads['ok'] ) {
						$stop = true; // The fetch broke off: from here, next time.
						break;
					}
					$top = max( $top, (int) $uid ); // No longer in the mailbox.
					continue;
				}
				++$out['looked'];
				if ( self::looks_like_bounce( $heads['heads'][ $uid ] ) ) {
					$raw = self::fetch_message( $fp, (int) $uid, $deadline );
					if ( '' === $raw ) {
						$tries = (int) ( $stuck[ $uid ] ?? 0 ) + 1;
						if ( $tries < 3 && microtime( true ) <= $deadline ) {
							$stuck = array( $uid => $tries ); // Could not read it now: next time.
							$stop  = true;
							break;
						}
						if ( $tries >= 3 ) {
							$stuck = array(); // The third time: one damaged message must not stop the rest.
							$top   = max( $top, (int) $uid );
							continue;
						}
						$stop = true; // Out of time: next time, without counting it.
						break;
					}
					$b = self::parse_bounce( $raw );
					if ( null !== $b ) {
						$found[] = $b;
					}
				}
				$top = max( $top, (int) $uid );
			}
		}
		self::close( $fp );

		foreach ( $found as $b ) {
			++$out['bounces'];
			$out['marked'] += self::apply_bounce( $b );
		}
		$out['ok']         = true;
		$st                = (array) self::get()['state'];
		$st['uidvalidity'] = (int) $box['uidvalidity'];
		$st['last_uid']    = $top;
		$st['stuck']       = $stuck;
		$o                 = self::get();
		$o['state']        = $st;
		update_option( self::OPT, $o, false );
		self::remember_run( $out );
		if ( $out['marked'] > 0 ) {
			DFSMTP_Brain_Pulse::forget();
		}
		return $out;
	}

	/**
	 * Remember how the last read went, for the screen.
	 *
	 * @param array $out Result.
	 */
	private static function remember_run( array $out ): void {
		$o                = self::get();
		$st               = (array) $o['state'];
		$st['last_run']   = time();
		$st['last_ok']    = ! empty( $out['ok'] );
		$st['last_error'] = (string) $out['error'];
		$st['found']      = (int) ( $st['found'] ?? 0 ) + (int) $out['marked'];
		$o['state']       = $st;
		update_option( self::OPT, $o, false );
	}

	// ── IMAP, read-only ──────────────────────────────────────────────────────

	/**
	 * Connect and sign in.
	 *
	 * @param array      $o       Settings.
	 * @param int        $timeout Seconds to wait for each answer.
	 * @param float|null $until   Never later than this (microtime), when given.
	 * @return array{ok:bool,fp:resource|null,error:string,stage:string}
	 */
	private static function open( array $o, int $timeout, ?float $until = null ): array {
		$host = strtolower( trim( (string) $o['host'] ) );
		$port = (int) $o['port'];
		$enc  = (string) $o['encryption'];
		$fail = static fn( string $stage, string $error ) => array(
			'ok'    => false,
			'fp'    => null,
			'error' => $error,
			'stage' => $stage,
		);
		if ( '' === $host ) {
			return $fail( 'connect', __( 'No mailbox server is set.', 'dadsfam-email-smtp' ) );
		}
		if ( ! function_exists( 'stream_socket_client' ) ) {
			return $fail( 'connect', __( 'This server does not allow outgoing connections from PHP (stream_socket_client is disabled).', 'dadsfam-email-smtp' ) );
		}
		$cred = self::credentials( $o );
		if ( '' === $cred['username'] || '' === $cred['password'] ) {
			return $fail( 'login', __( 'There is no username or password to sign in with.', 'dadsfam-email-smtp' ) );
		}
		$ctx    = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'       => true,
					'verify_peer_name'  => true,
					'allow_self_signed' => false,
					'peer_name'         => $host,
					'SNI_enabled'       => true,
				),
			)
		);
		$errno  = 0;
		$errstr = '';
		$heard  = '';
		// OpenSSL explains a failed handshake only in a PHP warning: catch it, restored straight after.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $no, $str ) use ( &$heard ) {
				unset( $no );
				$heard .= ' ' . (string) $str;
				return true;
			}
		);
		$fp = stream_socket_client( ( 'ssl' === $enc ? 'ssl://' : 'tcp://' ) . $host . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx );
		restore_error_handler();
		if ( ! $fp ) {
			if ( preg_match( '/certificate|SSL operation failed|ssl3|tls/i', $heard ) ) {
				/* translators: %s: server. */
				return $fail( 'tls', sprintf( __( 'The secure connection to %s failed: its certificate is not valid for that name. Use the server name your host gives for email (often the server\'s own name rather than mail.yourdomain).', 'dadsfam-email-smtp' ), $host ) );
			}
			/* translators: 1: server, 2: port, 3: what went wrong. */
			return $fail( 'connect', sprintf( __( 'Could not reach %1$s on port %2$d: %3$s', 'dadsfam-email-smtp' ), $host, $port, '' !== $errstr ? $errstr : __( 'no answer', 'dadsfam-email-smtp' ) ) );
		}
		stream_set_timeout( $fp, $timeout );
		$deadline = min( microtime( true ) + $timeout + 10, $until ?? PHP_FLOAT_MAX );
		$greet    = self::line( $fp, $deadline );
		if ( 0 !== stripos( $greet, '* OK' ) && 0 !== stripos( $greet, '* PREAUTH' ) ) {
			fclose( $fp );
			/* translators: %s: what the server said. */
			return $fail( 'greeting', sprintf( __( 'That server did not answer like a mailbox (IMAP) server: %s', 'dadsfam-email-smtp' ), '' !== trim( $greet ) ? trim( $greet ) : __( 'nothing', 'dadsfam-email-smtp' ) ) );
		}
		if ( 'tls' === $enc ) {
			$st = self::command( $fp, 'STARTTLS', $deadline );
			if ( ! $st['ok'] ) {
				fclose( $fp );
				return $fail( 'tls', __( 'The server does not offer a secure connection on this port. Try port 993 with SSL.', 'dadsfam-email-smtp' ) );
			}
			$crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
			if ( defined( 'STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT' ) ) {
				$crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
			}
			if ( defined( 'STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT' ) ) {
				$crypto |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
			}
			if ( true !== @stream_socket_enable_crypto( $fp, true, $crypto ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- reported in plain words.
				fclose( $fp );
				return $fail( 'tls', __( 'The secure connection failed: the server\'s certificate is not valid for this name.', 'dadsfam-email-smtp' ) );
			}
		}
		if ( 0 !== stripos( $greet, '* PREAUTH' ) ) {
			$login = self::login( $fp, $cred['username'], $cred['password'], $deadline );
			if ( ! $login['ok'] ) {
				fclose( $fp );
				$why = trim( (string) preg_replace( '/^(?:NO|BAD)\s*(?:\[[^\]]*\]\s*)?/i', '', (string) $login['text'] ) );
				if ( false !== strpos( $host, 'office365' ) || false !== strpos( $host, 'outlook' ) ) {
					$why .= ' ' . __( 'Microsoft 365 no longer lets most mailboxes sign in to IMAP with a password.', 'dadsfam-email-smtp' );
				} elseif ( false !== strpos( $host, 'gmail' ) ) {
					$why .= ' ' . __( 'Gmail needs an App Password here, and IMAP switched on in Gmail\'s settings.', 'dadsfam-email-smtp' );
				}
				/* translators: %s: what the server said. */
				return $fail( 'login', trim( sprintf( __( 'The mailbox turned the sign-in down: %s', 'dadsfam-email-smtp' ), '' !== $why ? $why : __( 'wrong username or password', 'dadsfam-email-smtp' ) ) ) );
			}
		}
		return array(
			'ok'    => true,
			'fp'    => $fp,
			'error' => '',
			'stage' => 'done',
		);
	}

	/**
	 * Sign in, with the username and password sent as IMAP literals when
	 * they hold anything a quoted string cannot.
	 *
	 * @param resource $fp       Connection.
	 * @param string   $user     Username.
	 * @param string   $pass     Password.
	 * @param float    $deadline Stop by.
	 * @return array{ok:bool,text:string}
	 */
	private static function login( $fp, string $user, string $pass, float $deadline ): array {
		$plain = static fn( string $v ) => (bool) preg_match( '/^[\x20-\x7e]*$/', $v );
		if ( $plain( $user ) && $plain( $pass ) ) {
			$q = static fn( string $v ) => '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $v ) . '"';
			return self::command( $fp, 'LOGIN ' . $q( $user ) . ' ' . $q( $pass ), $deadline );
		}
		$tag = self::tag();
		fwrite( $fp, $tag . ' LOGIN {' . strlen( $user ) . "}\r\n" );
		if ( 0 !== strpos( self::line( $fp, $deadline ), '+' ) ) {
			return array(
				'ok'   => false,
				'text' => 'NO literal refused',
			);
		}
		fwrite( $fp, $user . ' {' . strlen( $pass ) . "}\r\n" );
		if ( 0 !== strpos( self::line( $fp, $deadline ), '+' ) ) {
			return array(
				'ok'   => false,
				'text' => 'NO literal refused',
			);
		}
		fwrite( $fp, $pass . "\r\n" );
		return self::response( $fp, $tag, $deadline );
	}

	/**
	 * Open a folder read-only.
	 *
	 * @param resource $fp       Connection.
	 * @param string   $folder   Folder.
	 * @param float    $deadline Stop by.
	 * @return array{ok:bool,error:string,exists:int,uidvalidity:int}
	 */
	private static function examine( $fp, string $folder, float $deadline ): array {
		$name = '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), '' !== $folder ? $folder : 'INBOX' ) . '"';
		$r    = self::command( $fp, 'EXAMINE ' . $name, $deadline );
		$out  = array(
			'ok'          => $r['ok'],
			/* translators: %s: folder name. */
			'error'       => $r['ok'] ? '' : sprintf( __( 'The folder "%s" could not be opened.', 'dadsfam-email-smtp' ), $folder ),
			'exists'      => 0,
			'uidvalidity' => 0,
		);
		foreach ( $r['lines'] as $l ) {
			if ( preg_match( '/^\*\s+(\d+)\s+EXISTS/i', $l['line'], $m ) ) {
				$out['exists'] = (int) $m[1];
			}
			if ( preg_match( '/UIDVALIDITY\s+(\d+)/i', $l['line'], $m ) ) {
				$out['uidvalidity'] = (int) $m[1];
			}
		}
		return $out;
	}

	/**
	 * UIDs matching a search.
	 *
	 * @param resource $fp       Connection.
	 * @param string   $criteria Search criteria.
	 * @param float    $deadline Stop by.
	 * @return int[]
	 */
	private static function search( $fp, string $criteria, float $deadline ): array {
		$r    = self::command( $fp, 'UID SEARCH ' . $criteria, $deadline );
		$uids = array();
		foreach ( $r['lines'] as $l ) {
			if ( preg_match( '/^\*\s+SEARCH\b(.*)$/i', $l['line'], $m ) ) {
				foreach ( preg_split( '/\s+/', trim( $m[1] ) ) as $u ) {
					if ( ctype_digit( $u ) ) {
						$uids[] = (int) $u;
					}
				}
			}
		}
		return $uids;
	}

	/**
	 * The headers that tell a bounce, for several messages at once.
	 *
	 * @param resource $fp       Connection.
	 * @param int[]    $uids     UIDs.
	 * @param float    $deadline Stop by.
	 * @return array{ok:bool,heads:array<int,string>} Whether the fetch finished, and UID => headers.
	 */
	private static function fetch_headers( $fp, array $uids, float $deadline ): array {
		$r   = self::command( $fp, 'UID FETCH ' . implode( ',', $uids ) . ' (UID BODY.PEEK[HEADER.FIELDS (FROM SUBJECT CONTENT-TYPE X-FAILED-RECIPIENTS AUTO-SUBMITTED)])', $deadline );
		$out = array();
		foreach ( $r['lines'] as $l ) {
			if ( preg_match( '/\bUID\s+(\d+)/i', $l['line'], $m ) && ! empty( $l['literals'] ) ) {
				$out[ (int) $m[1] ] = (string) $l['literals'][0];
			}
		}
		return array(
			'ok'    => ! empty( $r['ok'] ),
			'heads' => $out,
		);
	}

	/**
	 * One message, up to a size (bounce reports are small; the copy of a
	 * large original is cut off, its headers are what matter).
	 *
	 * @param resource $fp       Connection.
	 * @param int      $uid      UID.
	 * @param float    $deadline Stop by.
	 * @return string
	 */
	private static function fetch_message( $fp, int $uid, float $deadline ): string {
		$r = self::command( $fp, 'UID FETCH ' . $uid . ' (UID BODY.PEEK[]<0.' . self::MAX_BYTES . '>)', $deadline );
		foreach ( $r['lines'] as $l ) {
			if ( ! empty( $l['literals'] ) ) {
				return (string) $l['literals'][0];
			}
		}
		return '';
	}

	/**
	 * Say goodbye and close.
	 *
	 * @param resource $fp Connection.
	 */
	private static function close( $fp ): void {
		if ( is_resource( $fp ) ) {
			fwrite( $fp, self::tag() . " LOGOUT\r\n" );
			fclose( $fp );
		}
	}

	/**
	 * A new command tag.
	 *
	 * @return string
	 */
	private static function tag(): string {
		static $n = 0;
		++$n;
		return 'df' . $n;
	}

	/**
	 * Send a command and read its whole answer.
	 *
	 * @param resource $fp       Connection.
	 * @param string   $cmd      Command.
	 * @param float    $deadline Stop by.
	 * @return array{ok:bool,status:string,text:string,lines:array}
	 */
	private static function command( $fp, string $cmd, float $deadline ): array {
		$tag = self::tag();
		fwrite( $fp, $tag . ' ' . $cmd . "\r\n" );
		return self::response( $fp, $tag, $deadline );
	}

	/**
	 * Read up to the tagged answer, collecting untagged lines and their
	 * literals ({123} followed by 123 bytes).
	 *
	 * @param resource $fp       Connection.
	 * @param string   $tag      Tag.
	 * @param float    $deadline Stop by.
	 * @return array{ok:bool,status:string,text:string,lines:array}
	 */
	private static function response( $fp, string $tag, float $deadline ): array {
		$lines = array();
		while ( microtime( true ) < $deadline ) {
			$line = self::line( $fp, $deadline );
			if ( '' === $line && feof( $fp ) ) {
				break;
			}
			$entry = array(
				'line'     => $line,
				'literals' => array(),
			);
			while ( preg_match( '/\{(\d+)\}$/', $entry['line'], $m ) ) {
				if ( (int) $m[1] > self::LITERAL_MAX ) {
					// Far more than was asked for: stop reading this server.
					return array(
						'ok'     => false,
						'status' => 'TOOBIG',
						'text'   => 'NO the server sent far more than was asked for',
						'lines'  => $lines,
					);
				}
				$entry['literals'][] = self::bytes( $fp, (int) $m[1], $deadline );
				$entry['line']      .= ' ' . self::line( $fp, $deadline );
			}
			if ( 0 === strpos( $entry['line'], $tag . ' ' ) ) {
				$text = substr( $entry['line'], strlen( $tag ) + 1 );
				$word = strtoupper( (string) strtok( $text, ' ' ) );
				return array(
					'ok'     => 'OK' === $word,
					'status' => $word,
					'text'   => $text,
					'lines'  => $lines,
				);
			}
			$lines[] = $entry;
		}
		return array(
			'ok'     => false,
			'status' => 'TIMEOUT',
			'text'   => 'NO the server stopped answering',
			'lines'  => $lines,
		);
	}

	/**
	 * One line, without its line ending. A line longer than LINE_MAX is read
	 * to its end but only its start is kept.
	 *
	 * @param resource $fp       Connection.
	 * @param float    $deadline Stop by.
	 * @return string
	 */
	private static function line( $fp, float $deadline ): string {
		$out  = '';
		$have = 0;
		while ( microtime( true ) < $deadline ) {
			$part = fgets( $fp, 8192 );
			if ( false === $part ) {
				break;
			}
			if ( $have < self::LINE_MAX ) {
				$out  .= $part;
				$have += strlen( $part );
			}
			if ( "\n" === substr( $part, -1 ) ) {
				break;
			}
		}
		return rtrim( $out, "\r\n" );
	}

	/**
	 * Exactly so many bytes.
	 *
	 * @param resource $fp       Connection.
	 * @param int      $size     Bytes.
	 * @param float    $deadline Stop by.
	 * @return string
	 */
	private static function bytes( $fp, int $size, float $deadline ): string {
		$out  = '';
		$have = 0;
		while ( $have < $size && microtime( true ) < $deadline && ! feof( $fp ) ) {
			$chunk = fread( $fp, min( 65536, $size - $have ) );
			if ( false === $chunk || ( '' === $chunk && feof( $fp ) ) ) {
				break;
			}
			$out  .= $chunk;
			$have += strlen( $chunk );
		}
		return $out;
	}

	// ── Reading a bounce ─────────────────────────────────────────────────────

	/**
	 * Whether a message's headers say it could be a bounce (so only those
	 * are read in full).
	 *
	 * @param string $head Headers.
	 * @return bool
	 */
	public static function looks_like_bounce( string $head ): bool {
		$h = self::headers( $head );
		if ( preg_match( '/^(?:automatic reply|auto(?:matic)?[- ]?(?:reply|response)|out of (?:the )?office)\b/i', (string) ( $h['subject'] ?? '' ) ) ) {
			return false; // Someone is on holiday: that is not a bounce.
		}
		if ( ! empty( $h['x-failed-recipients'] ) || preg_match( '/report-type\s*=\s*"?delivery-status/i', (string) ( $h['content-type'] ?? '' ) ) ) {
			return true;
		}
		if ( preg_match( '/mailer-daemon|postmaster|mail delivery (?:subsystem|system|service)/i', (string) ( $h['from'] ?? '' ) ) ) {
			return true;
		}
		return (bool) preg_match( '/undeliver|delivery status notification|delivery (?:has )?failed|failure notice|returned mail|mail delivery failed|non.?delivery|could not be delivered|delivery failure/i', (string) ( $h['subject'] ?? '' ) );
	}

	/**
	 * Read a bounce: who it was for, what happened, why, and which email
	 * it was. Null when it is not a failure report.
	 *
	 * @param string $raw Whole message.
	 * @return array{recipients:array,message_id:string,subject:string,to:string,date:int,source:string}|null
	 */
	public static function parse_bounce( string $raw ): ?array {
		$raw                 = str_replace( "\r\n", "\n", $raw );
		list( $head, $body ) = array_pad( explode( "\n\n", $raw, 2 ), 2, '' );
		$h                   = self::headers( $head );
		$out                 = array(
			'recipients' => array(),
			'message_id' => '',
			'subject'    => '',
			'to'         => '',
			'date'       => ! empty( $h['date'] ) ? (int) strtotime( (string) $h['date'] ) : time(),
			'source'     => '',
		);

		// 1. A standard delivery report (RFC 3464), anywhere in the parts.
		$parts = self::parts( (string) ( $h['content-type'] ?? 'text/plain' ), $body, (string) ( $h['content-transfer-encoding'] ?? '' ) );
		foreach ( $parts as $p ) {
			if ( 'message/delivery-status' === $p['type'] ) {
				$out['source'] = 'dsn';
				foreach ( preg_split( "/\n\s*\n/", trim( $p['body'] ) ) as $block ) {
					$f    = self::headers( $block );
					$addr = self::address( (string) ( $f['final-recipient'] ?? $f['original-recipient'] ?? '' ) );
					if ( '' === $addr ) {
						continue;
					}
					$out['recipients'][] = array(
						'address'    => $addr,
						'action'     => strtolower( trim( (string) ( $f['action'] ?? '' ) ) ),
						'status'     => trim( (string) ( $f['status'] ?? '' ) ),
						'diagnostic' => trim( (string) preg_replace( '/^\s*(?:smtp|x-[a-z\-]+)\s*;\s*/i', '', (string) ( $f['diagnostic-code'] ?? '' ) ) ),
					);
				}
			} elseif ( in_array( $p['type'], array( 'message/rfc822', 'text/rfc822-headers', 'message/rfc822-headers' ), true ) ) {
				self::original( $p['body'], $out );
			}
		}

		// 2. A plain-text bounce (Exim, qmail, and many hosts).
		if ( empty( $out['recipients'] ) ) {
			$text = '';
			foreach ( $parts as $p ) {
				if ( 0 === strpos( $p['type'], 'text/' ) ) {
					$text .= "\n" . $p['body'];
				}
			}
			$text  = '' !== $text ? $text : $body;
			$addrs = array();
			if ( ! empty( $h['x-failed-recipients'] ) ) {
				$addrs = array_map( array( __CLASS__, 'address' ), explode( ',', (string) $h['x-failed-recipients'] ) );
			}
			if ( empty( $addrs ) && preg_match( '/(?:failed|could not be delivered|undeliverable|not delivered)[^\n]*:\s*\n+\s*<?([^\s<>@]+@[^\s<>]+?)>?[:\s]*\n/i', $text, $m ) ) {
				$addrs[] = self::address( $m[1] );
			}
			if ( empty( $addrs ) && preg_match( '/^<([^\s<>@]+@[^\s<>]+)>:\s*$/m', $text, $m ) ) {
				$addrs[] = self::address( $m[1] ); // qmail.
			}
			$addrs = array_values( array_unique( array_filter( $addrs ) ) );
			if ( empty( $addrs ) ) {
				return null;
			}
			$diag = '';
			if ( preg_match( '/\b([45]\d\d)[ \-]((?:[45]\.\d{1,3}\.\d{1,3})?[^\n]{0,240})/', $text, $m ) ) {
				$diag = trim( $m[1] . ' ' . $m[2] );
			}
			$status = preg_match( '/\b([245]\.\d{1,3}\.\d{1,3})\b/', $diag, $m ) ? $m[1] : '';
			$temp   = (bool) preg_match( '/\b(?:delayed|will (?:be )?retr|still trying|temporar)/i', $text ) && ! preg_match( '/permanent/i', $text );
			foreach ( $addrs as $a ) {
				$out['recipients'][] = array(
					'address'    => $a,
					'action'     => $temp ? 'delayed' : 'failed',
					'status'     => $status,
					'diagnostic' => $diag,
				);
			}
			$out['source'] = 'text';
			// The copy of the original that comes after the report.
			if ( preg_match( '/^(?:-+ ?This is a copy of the message|-+ ?Below this line is a copy of the message|-+ ?Original message|-+ ?The header of the original message)[^\n]*\n+(.*)$/ims', $text, $m ) ) {
				self::original( $m[1], $out );
			} elseif ( preg_match( '/^Message-ID:\s*(<[^>\s]+>)/im', $text, $m ) ) {
				$out['message_id'] = $m[1];
			}
		}

		$out['recipients'] = array_values( array_filter( $out['recipients'], static fn( $r ) => 'failed' === $r['action'] ) );
		return empty( $out['recipients'] ) ? null : $out;
	}

	/**
	 * Read the copy of the original email in a bounce: its Message-ID,
	 * subject and recipient.
	 *
	 * @param string $text Original (headers, maybe a body).
	 * @param array  $out  Bounce (filled in).
	 */
	private static function original( string $text, array &$out ): void {
		list( $head ) = explode( "\n\n", ltrim( str_replace( "\r\n", "\n", $text ) ), 2 );
		$h            = self::headers( $head );
		if ( '' === $out['message_id'] && preg_match( '/<[^>\s]+>/', (string) ( $h['message-id'] ?? '' ), $m ) ) {
			$out['message_id'] = $m[0];
		}
		if ( '' === $out['subject'] && ! empty( $h['subject'] ) ) {
			$out['subject'] = self::decode_words( (string) $h['subject'] );
		}
		if ( '' === $out['to'] && ! empty( $h['to'] ) ) {
			$out['to'] = self::address( (string) $h['to'] );
		}
	}

	/**
	 * Headers into name => value (names lower case, folded lines joined).
	 *
	 * @param string $head Header block.
	 * @return array<string,string>
	 */
	public static function headers( string $head ): array {
		$out  = array();
		$last = '';
		foreach ( explode( "\n", str_replace( "\r\n", "\n", $head ) ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			if ( ( ' ' === $line[0] || "\t" === $line[0] ) && '' !== $last ) {
				$out[ $last ] .= ' ' . trim( $line );
				continue;
			}
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$last = strtolower( trim( substr( $line, 0, $pos ) ) );
			if ( ! isset( $out[ $last ] ) ) {
				$out[ $last ] = trim( substr( $line, $pos + 1 ) );
			} else {
				$last         = '_' . $last; // Keep the first of a repeated header.
				$out[ $last ] = trim( substr( $line, $pos + 1 ) );
			}
		}
		return $out;
	}

	/**
	 * The parts of a MIME body, flattened (type, body decoded).
	 *
	 * @param string $content_type Content-Type.
	 * @param string $body         Body.
	 * @param string $encoding     Content-Transfer-Encoding.
	 * @param int    $depth        Nesting so far.
	 * @return array[] Each: type, body.
	 */
	private static function parts( string $content_type, string $body, string $encoding = '', int $depth = 0 ): array {
		$type = strtolower( trim( (string) strtok( $content_type, ';' ) ) );
		if ( 0 === strpos( $type, 'multipart/' ) && $depth < 5 && preg_match( '/boundary\s*=\s*(?:"([^"]+)"|([^;\s]+))/i', $content_type, $m ) ) {
			$boundary = '' !== $m[1] ? $m[1] : $m[2];
			$out      = array();
			$chunks   = preg_split( '/^--' . preg_quote( $boundary, '/' ) . '(?:--)?[ \t]*$/m', $body );
			foreach ( array_slice( (array) $chunks, 1 ) as $chunk ) {
				$chunk = ltrim( $chunk, "\n" );
				if ( '' === trim( $chunk ) ) {
					continue;
				}
				list( $ph, $pb ) = array_pad( explode( "\n\n", $chunk, 2 ), 2, '' );
				$h               = self::headers( $ph );
				$out             = array_merge( $out, self::parts( (string) ( $h['content-type'] ?? 'text/plain' ), $pb, (string) ( $h['content-transfer-encoding'] ?? '' ), $depth + 1 ) );
			}
			return $out;
		}
		$enc = strtolower( trim( $encoding ) );
		if ( 'base64' === $enc ) {
			$body = (string) base64_decode( (string) preg_replace( '/\s+/', '', $body ) );
		} elseif ( 'quoted-printable' === $enc ) {
			$body = quoted_printable_decode( $body );
		}
		return array(
			array(
				'type' => '' !== $type ? $type : 'text/plain',
				'body' => str_replace( "\r\n", "\n", $body ),
			),
		);
	}

	/**
	 * The address in "rfc822; Bob <bob@example.com>".
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function address( string $text ): string {
		return preg_match( '/([a-z0-9._%+\-=]+@[a-z0-9.\-]+\.[a-z]{2,})/i', $text, $m ) ? strtolower( $m[1] ) : '';
	}

	/**
	 * Decode =?UTF-8?B?…?= words in a header.
	 *
	 * @param string $text Header value.
	 * @return string
	 */
	private static function decode_words( string $text ): string {
		if ( false === strpos( $text, '=?' ) ) {
			return $text;
		}
		if ( function_exists( 'iconv_mime_decode' ) ) {
			$d = iconv_mime_decode( $text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' );
			if ( false !== $d ) {
				return $d;
			}
		}
		return $text;
	}

	// ── What a bounce means for the log ──────────────────────────────────────

	/**
	 * Find the email a bounce is about and mark it: by its Message-ID, or
	 * failing that by who it was to and its subject (sent in the three days
	 * before the bounce).
	 *
	 * @param array $b Bounce.
	 * @return int Emails marked.
	 */
	public static function apply_bounce( array $b ): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$when  = (int) ( $b['date'] ?? 0 ) > 0 ? (int) $b['date'] : time();
		$id    = 0;
		if ( '' !== (string) $b['message_id'] ) {
			// Bounces come back within days: look only that far, on the sent_at index.
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE sent_at >= %s AND message_id = %s ORDER BY id DESC LIMIT 1",
					gmdate( 'Y-m-d H:i:s', $when - 10 * DAY_IN_SECONDS ),
					(string) $b['message_id']
				)
			);
		}

		// Who it came back for: every recipient the report says failed.
		$failed = array();
		foreach ( (array) ( $b['recipients'] ?? array() ) as $r ) {
			$addr = strtolower( trim( (string) ( $r['address'] ?? '' ) ) );
			if ( '' !== $addr && 'delayed' !== strtolower( (string) ( $r['action'] ?? 'failed' ) ) ) {
				$failed[ $addr ] = $r;
			}
		}
		$first = empty( $failed ) ? array() : (array) reset( $failed );
		$to    = '' !== (string) ( $first['address'] ?? '' ) ? strtolower( (string) $first['address'] ) : strtolower( (string) $b['to'] );

		// No Message-ID to go by: the same subject, sent to exactly that address
		// in the three days before (never an address that only contains it).
		if ( 0 === $id && '' !== $to && '' !== (string) $b['subject'] ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, to_email FROM {$table} WHERE sent_at >= %s AND status = 'sent' AND subject = %s AND to_email LIKE %s ORDER BY id DESC LIMIT 20",
					gmdate( 'Y-m-d H:i:s', $when - 3 * DAY_IN_SECONDS ),
					(string) $b['subject'],
					'%' . $wpdb->esc_like( $to ) . '%'
				)
			);
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				foreach ( DFSMTP_Mailer::split_addresses( (string) $row->to_email ) as $pair ) {
					if ( strtolower( (string) $pair[0] ) === $to ) {
						$id = (int) $row->id;
						break 2;
					}
				}
			}
		}

		// Only an email the bounce is really about: one of its own recipients
		// came back. A bounce for a Bcc copy, a forward or a member of a group
		// address leaves the email as it was (its recipients got it).
		if ( $id > 0 ) {
			$on_row = false;
			foreach ( DFSMTP_Mailer::split_addresses( (string) $wpdb->get_var( $wpdb->prepare( "SELECT to_email FROM {$table} WHERE id = %d", $id ) ) ) as $pair ) {
				$addr = strtolower( (string) $pair[0] );
				if ( isset( $failed[ $addr ] ) || ( empty( $failed ) && $addr === $to ) ) {
					$on_row = true;
				}
			}
			if ( ! $on_row ) {
				$id = 0;
			}
		}

		// The reason, naming each address it came back for, so only those are
		// ever offered for "stop emailing" (the others on the email got it).
		$parts = array();
		foreach ( ( empty( $failed ) ? array( $to => $first ) : $failed ) as $addr => $r ) {
			$why     = trim( (string) ( $r['diagnostic'] ?? '' ) );
			$parts[] = $addr . ': ' . ( '' !== $why ? $why : (string) ( $r['status'] ?? '' ) );
		}
		$error   = trim( 'Bounced after it was sent: ' . implode( '; ', $parts ) );
		$reading = DFSMTP_Brain_Errors::read( $error, array( 'to' => $to ) );

		$o            = self::get();
		$st           = (array) $o['state'];
		$st['recent'] = array_slice(
			array_merge(
				(array) ( $st['recent'] ?? array() ),
				array(
					array(
						'at'      => time(),
						'address' => $to,
						'subject' => (string) $b['subject'],
						'why'     => (string) $reading['title'],
						'log_id'  => $id,
					),
				)
			),
			-20
		);
		$o['state']   = $st;
		update_option( self::OPT, $o, false );

		if ( 0 === $id ) {
			return 0;
		}
		$row = array(
			'status'    => 'bounced',
			'error_msg' => mb_substr( $error, 0, 2000 ),
		);
		$fmt = array( '%s', '%s' );
		if ( in_array( 'diagnosis', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			$row['diagnosis'] = mb_substr( (string) $reading['id'], 0, 60 );
			$fmt[]            = '%s';
		}
		$n = $wpdb->update( $table, $row, array( 'id' => $id ), $fmt, array( '%d' ) );
		return $n ? 1 : 0;
	}

	/**
	 * What the screen shows: on or off, when it last read, what it found.
	 *
	 * @return array
	 */
	public static function summary(): array {
		$o  = self::get();
		$st = (array) $o['state'];
		return array(
			'on'         => ! empty( $o['on'] ),
			'last_run'   => (int) ( $st['last_run'] ?? 0 ),
			'last_ok'    => ! empty( $st['last_ok'] ),
			'last_error' => (string) ( $st['last_error'] ?? '' ),
			'found'      => (int) ( $st['found'] ?? 0 ),
			'recent'     => array_reverse( (array) ( $st['recent'] ?? array() ) ),
		);
	}
}
