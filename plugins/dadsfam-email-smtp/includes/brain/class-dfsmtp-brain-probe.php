<?php
/**
 * DadsFam AI for email — the Probe.
 *
 * Talks to a mail server the way PHPMailer does, step by step — connect,
 * greeting, EHLO, STARTTLS, sign-in, and (when asked) MAIL FROM and RCPT TO —
 * then says "RSET" and "QUIT" without ever sending a message. It records
 * how far it got, how long each part took, what the server offers, and the
 * certificate it showed, so the Doctor can tell a blocked port from a wrong
 * password from a certificate issued to another name, and can try another
 * port or host and prove it signs in before switching anything.
 *
 * It verifies certificates exactly as PHP does for a real send, so "it works
 * here" means it works for your emails too. Passwords never reach the
 * transcript.
 *
 * Talking to the site's own configured mail server is the one network call
 * this needs; it contacts nothing else.
 *
 * A raw socket is the point: no WordPress HTTP or filesystem API can speak
 * SMTP, so the stream functions are annotated rather than replaced.
 * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
 * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
 * phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
 * phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe, send-nothing SMTP conversations.
 */
final class DFSMTP_Brain_Probe {

	/** Stages, in the order a conversation reaches them. */
	const STAGES = array( 'resolve', 'connect', 'greeting', 'ehlo', 'tls', 'auth', 'sender', 'recipient', 'done' );

	/**
	 * Run one conversation.
	 *
	 * @param array $cfg  host, port, encryption (tls|ssl|none), auth (bool),
	 *                    username, password (plain text), from, rcpt.
	 * @param array $opts until ('auth' or 'recipient'; default 'auth'),
	 *                    timeout (seconds, default 10).
	 * @return array {
	 *     ok, reached, stage_failed, error, code, ms, connect_ms, ip, greeting,
	 *     ehlo, starttls, auth_methods, auto_tls, cert, transcript
	 * }
	 */
	public static function run( array $cfg, array $opts = array() ): array {
		$host    = strtolower( trim( (string) ( $cfg['host'] ?? '' ) ) );
		$port    = (int) ( $cfg['port'] ?? 587 );
		$enc     = (string) ( $cfg['encryption'] ?? 'tls' );
		$auth    = ! empty( $cfg['auth'] );
		$user    = (string) ( $cfg['username'] ?? '' );
		$pass    = (string) ( $cfg['password'] ?? '' );
		$until   = (string) ( $opts['until'] ?? 'auth' );
		$timeout = max( 3, min( 30, (int) ( $opts['timeout'] ?? 10 ) ) );

		$r = array(
			'ok'           => false,
			'host'         => $host,
			'port'         => $port,
			'encryption'   => $enc,
			'reached'      => 'resolve',
			'stage_failed' => '',
			'error'        => '',
			'code'         => 0,
			'ms'           => 0,
			'connect_ms'   => 0,
			'ip'           => '',
			'greeting'     => '',
			'ehlo'         => array(),
			'starttls'     => false,
			'auth_methods' => array(),
			'auto_tls'     => false,
			'cert'         => array(),
			'transcript'   => array(),
		);

		if ( '' === $host || $port < 1 || $port > 65535 ) {
			return self::fail( $r, 'resolve', __( 'No mail server host and port to test.', 'dadsfam-email-smtp' ) );
		}
		if ( ! function_exists( 'stream_socket_client' ) ) {
			return self::fail( $r, 'connect', __( 'This server does not allow outgoing connections from PHP (stream_socket_client is disabled).', 'dadsfam-email-smtp' ) );
		}
		if ( 'none' !== $enc && ! extension_loaded( 'openssl' ) ) {
			return self::fail( $r, 'connect', 'Extension missing: openssl' );
		}

		$started = microtime( true );

		// 1. Resolve, so "there is no such server" is told apart from "it will not answer".
		$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : '';
		if ( '' === $ip ) {
			$ips = function_exists( 'gethostbynamel' ) ? gethostbynamel( $host ) : false;
			if ( empty( $ips ) && function_exists( 'dns_get_record' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing record is an answer here, not a fault.
				$aaaa = @dns_get_record( $host, DNS_AAAA );
				$ips  = ! empty( $aaaa[0]['ipv6'] ) ? array( $aaaa[0]['ipv6'] ) : array();
			}
			if ( empty( $ips ) ) {
				return self::fail( $r, 'resolve', sprintf( 'php_network_getaddresses: getaddrinfo for %s failed: Name or service not known', $host ) );
			}
			$ip = (string) $ips[0];
		}
		$r['ip']      = $ip;
		$r['reached'] = 'connect';

		// 2. Connect, verifying the certificate exactly as a real send does.
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'       => true,
					'verify_peer_name'  => true,
					'allow_self_signed' => false,
					'peer_name'         => $host,
					'SNI_enabled'       => true,
					'capture_peer_cert' => true,
				),
			)
		);

		$target = ( 'ssl' === $enc ? 'ssl://' : 'tcp://' ) . $host . ':' . $port;
		$errno  = 0;
		$errstr = '';
		$t0     = microtime( true );
		$warn   = self::catch_warnings();
		$fp     = stream_socket_client( $target, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx );
		$msg    = self::release_warnings( $warn );

		$r['connect_ms'] = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( ! $fp ) {
			$why = trim( $errstr . ( '' !== $msg ? ' ' . $msg : '' ) );
			if ( '' === $why ) {
				$why = 'Connection failed';
			}
			$r = self::fail( $r, 'connect', sprintf( 'Connection failed. Error #%d: %s', $errno, $why ) );
			if ( 'ssl' === $enc ) {
				$r['cert'] = self::peek_cert( $host, $port, true, $timeout );
			}
			return self::finish( $r, $started );
		}
		stream_set_timeout( $fp, $timeout );

		if ( 'ssl' === $enc ) {
			$r['cert'] = self::cert_from_stream( $fp, $host );
		}

		// 3. Greeting.
		$r['reached']  = 'greeting';
		$greet         = self::read( $fp, $r );
		$r['greeting'] = $greet['text'];
		if ( 220 !== $greet['code'] ) {
			fclose( $fp );
			$r = self::fail( $r, 'greeting', '' !== $greet['text'] ? 'Did not receive a valid SMTP greeting: ' . $greet['text'] : 'Did not receive a valid SMTP greeting (timed out)' );
			return self::finish( $r, $started );
		}

		// 4. EHLO.
		$r['reached'] = 'ehlo';
		$helo         = self::client_name();
		$ehlo         = self::command( $fp, 'EHLO ' . $helo, $r );
		if ( 250 !== $ehlo['code'] ) {
			$ehlo = self::command( $fp, 'HELO ' . $helo, $r );
			if ( 250 !== $ehlo['code'] ) {
				fclose( $fp );
				$r = self::fail( $r, 'ehlo', 'EHLO command failed: ' . $ehlo['text'], $ehlo['code'] );
				return self::finish( $r, $started );
			}
		}
		self::read_capabilities( $ehlo['lines'], $r );

		// 5. STARTTLS — asked for (tls), or done automatically by PHPMailer
		// when encryption is off and the server offers it.
		$want_tls = ( 'tls' === $enc ) || ( 'none' === $enc && $r['starttls'] );
		if ( 'tls' === $enc && ! $r['starttls'] ) {
			self::command( $fp, 'QUIT', $r );
			fclose( $fp );
			$r = self::fail( $r, 'tls', 'STARTTLS command failed: the server does not offer STARTTLS on this port' );
			return self::finish( $r, $started );
		}
		if ( $want_tls ) {
			$r['reached']  = 'tls';
			$r['auto_tls'] = ( 'none' === $enc );
			$st            = self::command( $fp, 'STARTTLS', $r );
			if ( 220 !== $st['code'] ) {
				fclose( $fp );
				$r = self::fail( $r, 'tls', 'STARTTLS command failed: ' . $st['text'], $st['code'] );
				return self::finish( $r, $started );
			}
			$crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
			if ( defined( 'STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT' ) ) {
				$crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
			}
			if ( defined( 'STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT' ) ) {
				$crypto |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
			}
			$warn = self::catch_warnings();
			$ok   = stream_socket_enable_crypto( $fp, true, $crypto );
			$msg  = self::release_warnings( $warn );
			if ( true !== $ok ) {
				fclose( $fp );
				$r         = self::fail( $r, 'tls', 'stream_socket_enable_crypto(): SSL operation failed. ' . ( '' !== $msg ? $msg : 'TLS handshake failed' ) );
				$r['cert'] = self::peek_cert( $host, $port, false, $timeout );
				return self::finish( $r, $started );
			}
			$r['cert'] = self::cert_from_stream( $fp, $host );
			$again     = self::command( $fp, 'EHLO ' . $helo, $r );
			if ( 250 !== $again['code'] ) {
				fclose( $fp );
				$r = self::fail( $r, 'ehlo', 'EHLO command failed after STARTTLS: ' . $again['text'], $again['code'] );
				return self::finish( $r, $started );
			}
			self::read_capabilities( $again['lines'], $r );
		}

		// 6. Sign in, choosing the method the way PHPMailer does.
		if ( $auth ) {
			$r['reached'] = 'auth';
			if ( empty( $r['auth_methods'] ) ) {
				self::command( $fp, 'QUIT', $r );
				fclose( $fp );
				$r = self::fail( $r, 'auth', 'AUTH not available: the server offers no sign-in methods on this connection' );
				return self::finish( $r, $started );
			}
			$res = self::authenticate( $fp, $user, $pass, $r );
			if ( true !== $res['ok'] ) {
				self::command( $fp, 'QUIT', $r );
				fclose( $fp );
				$r = self::fail( $r, 'auth', 'SMTP Error: Could not authenticate. ' . $res['text'], $res['code'] );
				return self::finish( $r, $started );
			}
		}

		// 7. Optional envelope test: proves the server accepts this sender
		// (and this recipient) without a message ever being sent.
		if ( 'recipient' === $until || 'sender' === $until ) {
			$from = (string) ( $cfg['from'] ?? '' );
			if ( '' !== $from ) {
				$r['reached'] = 'sender';
				$mf           = self::command( $fp, 'MAIL FROM:<' . $from . '>', $r );
				if ( 250 !== $mf['code'] ) {
					self::command( $fp, 'QUIT', $r );
					fclose( $fp );
					$r = self::fail( $r, 'sender', 'MAIL FROM command failed: ' . $mf['text'], $mf['code'] );
					return self::finish( $r, $started );
				}
				$rcpt = (string) ( $cfg['rcpt'] ?? '' );
				if ( 'recipient' === $until && '' !== $rcpt ) {
					$r['reached'] = 'recipient';
					$rt           = self::command( $fp, 'RCPT TO:<' . $rcpt . '>', $r );
					if ( ! in_array( $rt['code'], array( 250, 251 ), true ) ) {
						self::command( $fp, 'RSET', $r );
						self::command( $fp, 'QUIT', $r );
						fclose( $fp );
						$r = self::fail( $r, 'recipient', 'RCPT TO command failed: ' . $rt['text'], $rt['code'] );
						return self::finish( $r, $started );
					}
				}
				self::command( $fp, 'RSET', $r );
			}
		}

		self::command( $fp, 'QUIT', $r );
		fclose( $fp );

		$r['ok']      = true;
		$r['reached'] = 'done';
		return self::finish( $r, $started );
	}

	/**
	 * How a probe result reads, for a person.
	 *
	 * @param array $r Result of run().
	 * @return string
	 */
	public static function summary( array $r ): string {
		$where = $r['host'] . ':' . $r['port'];
		if ( ! empty( $r['ok'] ) ) {
			/* translators: 1: host:port, 2: milliseconds. */
			return sprintf( __( '%1$s answered and accepted the sign-in in %2$s ms.', 'dadsfam-email-smtp' ), $where, number_format_i18n( (int) $r['ms'] ) );
		}
		$reading = DFSMTP_Brain_Errors::read(
			(string) $r['error'],
			array(
				'host'       => $r['host'],
				'port'       => $r['port'],
				'encryption' => $r['encryption'],
			)
		);
		/* translators: 1: host:port, 2: what went wrong. */
		return sprintf( __( '%1$s: %2$s.', 'dadsfam-email-smtp' ), $where, rtrim( $reading['title'], '.' ) );
	}

	/**
	 * The names a certificate is valid for, from its parsed form.
	 *
	 * @param array $parsed openssl_x509_parse() output.
	 * @return string[]
	 */
	public static function cert_names( array $parsed ): array {
		$names = array();
		if ( ! empty( $parsed['subject']['CN'] ) ) {
			$names[] = strtolower( (string) ( is_array( $parsed['subject']['CN'] ) ? end( $parsed['subject']['CN'] ) : $parsed['subject']['CN'] ) );
		}
		$san = (string) ( $parsed['extensions']['subjectAltName'] ?? '' );
		foreach ( explode( ',', $san ) as $part ) {
			$part = trim( $part );
			if ( 0 === stripos( $part, 'DNS:' ) ) {
				$names[] = strtolower( trim( substr( $part, 4 ) ) );
			}
		}
		return array_values( array_unique( array_filter( $names ) ) );
	}

	/**
	 * Whether a host name is covered by a certificate name (wildcards included).
	 *
	 * @param string   $host  Host.
	 * @param string[] $names Certificate names.
	 * @return bool
	 */
	public static function name_matches( string $host, array $names ): bool {
		$host = strtolower( $host );
		foreach ( $names as $name ) {
			if ( $name === $host ) {
				return true;
			}
			if ( 0 === strpos( $name, '*.' ) ) {
				$suffix = substr( $name, 1 ); // ".example.com".
				$dot    = strpos( $host, '.' );
				if ( false !== $dot && substr( $host, $dot ) === $suffix ) {
					return true;
				}
			}
		}
		return false;
	}

	// ── Internals ────────────────────────────────────────────────────────────

	/**
	 * Mark a probe failed at a stage.
	 *
	 * @param array  $r     Result so far.
	 * @param string $stage Stage.
	 * @param string $error Error text, worded like PHPMailer so the Error Reader reads it.
	 * @param int    $code  Reply code, if any.
	 * @return array
	 */
	private static function fail( array $r, string $stage, string $error, int $code = 0 ): array {
		$r['ok']           = false;
		$r['stage_failed'] = $stage;
		$r['error']        = $error;
		$r['code']         = $code;
		return $r;
	}

	/**
	 * Stamp the total time.
	 *
	 * @param array $r       Result.
	 * @param float $started microtime() at the start.
	 * @return array
	 */
	private static function finish( array $r, float $started ): array {
		$r['ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );
		return $r;
	}

	/**
	 * The name to greet the server with, the way PHPMailer chooses it.
	 *
	 * @return string
	 */
	private static function client_name(): string {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' === $host || ! preg_match( '/^[a-z0-9.\-]+$/i', $host ) ) {
			$host = 'localhost.localdomain';
		}
		return $host;
	}

	/**
	 * Read one full reply (all continuation lines).
	 *
	 * @param resource $fp Stream.
	 * @param array    $r  Result (transcript is appended).
	 * @return array{code:int,text:string,lines:string[]}
	 */
	private static function read( $fp, array &$r ): array {
		$lines = array();
		$code  = 0;
		while ( ! feof( $fp ) ) {
			$line = fgets( $fp, 2048 );
			if ( false === $line ) {
				break;
			}
			$line    = rtrim( $line, "\r\n" );
			$lines[] = $line;
			if ( count( $r['transcript'] ) < 80 ) {
				$r['transcript'][] = 'S: ' . $line;
			}
			if ( preg_match( '/^(\d{3})([ \-])/', $line, $m ) ) {
				$code = (int) $m[1];
				if ( ' ' === $m[2] ) {
					break;
				}
			} elseif ( strlen( $line ) < 4 ) {
				break;
			}
			$meta = stream_get_meta_data( $fp );
			if ( ! empty( $meta['timed_out'] ) ) {
				break;
			}
		}
		return array(
			'code'  => $code,
			'text'  => implode( ' ', array_map( static fn( $l ) => trim( (string) preg_replace( '/^\d{3}[ \-]/', '', $l ) ), $lines ) ),
			'lines' => $lines,
		);
	}

	/**
	 * Send one command and read the reply.
	 *
	 * @param resource    $fp      Stream.
	 * @param string      $cmd     Command.
	 * @param array       $r       Result (transcript is appended).
	 * @param string|null $display What to show in the transcript instead.
	 * @return array{code:int,text:string,lines:string[]}
	 */
	private static function command( $fp, string $cmd, array &$r, ?string $display = null ): array {
		fwrite( $fp, $cmd . "\r\n" );
		if ( count( $r['transcript'] ) < 80 ) {
			$r['transcript'][] = 'C: ' . ( null === $display ? $cmd : $display );
		}
		return self::read( $fp, $r );
	}

	/**
	 * Note what the server offers after EHLO.
	 *
	 * @param string[] $lines EHLO reply lines.
	 * @param array    $r     Result.
	 */
	private static function read_capabilities( array $lines, array &$r ): void {
		$r['ehlo'] = array();
		foreach ( $lines as $line ) {
			$cap = strtoupper( trim( (string) substr( $line, 4 ) ) );
			if ( '' === $cap ) {
				continue;
			}
			$r['ehlo'][] = $cap;
			if ( 'STARTTLS' === $cap ) {
				$r['starttls'] = true;
			}
			if ( 0 === strpos( $cap, 'AUTH' ) ) {
				$methods           = preg_split( '/[\s=]+/', trim( substr( $cap, 4 ) ) );
				$r['auth_methods'] = array_values( array_unique( array_merge( $r['auth_methods'], array_filter( (array) $methods ) ) ) );
			}
		}
	}

	/**
	 * Sign in with CRAM-MD5, LOGIN or PLAIN, in PHPMailer's order of preference.
	 *
	 * @param resource $fp   Stream.
	 * @param string   $user Username.
	 * @param string   $pass Password.
	 * @param array    $r    Result.
	 * @return array{ok:bool,code:int,text:string}
	 */
	private static function authenticate( $fp, string $user, string $pass, array &$r ): array {
		$methods = $r['auth_methods'];
		$method  = '';
		foreach ( array( 'CRAM-MD5', 'LOGIN', 'PLAIN' ) as $m ) {
			if ( in_array( $m, $methods, true ) ) {
				$method = $m;
				break;
			}
		}
		if ( '' === $method ) {
			return array(
				'ok'   => false,
				'code' => 504,
				'text' => '504 5.7.4 Unrecognized authentication type: the server only offers ' . implode( ', ', $methods ),
			);
		}

		if ( 'PLAIN' === $method ) {
			$res = self::command( $fp, 'AUTH PLAIN ' . base64_encode( "\0" . $user . "\0" . $pass ), $r, 'AUTH PLAIN [credentials]' );
		} elseif ( 'LOGIN' === $method ) {
			$res = self::command( $fp, 'AUTH LOGIN', $r );
			if ( 334 === $res['code'] ) {
				$res = self::command( $fp, base64_encode( $user ), $r, '[username]' );
				if ( 334 === $res['code'] ) {
					$res = self::command( $fp, base64_encode( $pass ), $r, '[password]' );
				}
			}
		} else {
			$res = self::command( $fp, 'AUTH CRAM-MD5', $r );
			if ( 334 === $res['code'] ) {
				$challenge = base64_decode( trim( (string) substr( (string) ( $res['lines'][0] ?? '' ), 4 ) ), true );
				$digest    = hash_hmac( 'md5', (string) $challenge, $pass );
				$res       = self::command( $fp, base64_encode( $user . ' ' . $digest ), $r, '[credentials]' );
			}
		}

		return array(
			'ok'   => 235 === $res['code'],
			'code' => $res['code'],
			'text' => trim( $res['code'] . ' ' . $res['text'] ),
		);
	}

	/**
	 * Read the certificate off an open encrypted stream.
	 *
	 * @param resource $fp   Stream.
	 * @param string   $host Host connected to.
	 * @return array
	 */
	private static function cert_from_stream( $fp, string $host ): array {
		$params = stream_context_get_params( $fp );
		$cert   = $params['options']['ssl']['peer_certificate'] ?? null;
		return self::describe_cert( $cert, $host, true );
	}

	/**
	 * Connect again without checking the certificate, only to read it, so a
	 * failed check can say what the certificate actually is.
	 *
	 * @param string $host     Host.
	 * @param int    $port     Port.
	 * @param bool   $implicit True for SSL (465), false for STARTTLS.
	 * @param int    $timeout  Seconds.
	 * @return array
	 */
	private static function peek_cert( string $host, int $port, bool $implicit, int $timeout ): array {
		$ctx    = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
					'capture_peer_cert' => true,
				),
			)
		);
		$errno  = 0;
		$errstr = '';
		$warn   = self::catch_warnings();
		$fp     = stream_socket_client( ( $implicit ? 'ssl://' : 'tcp://' ) . $host . ':' . $port, $errno, $errstr, min( 8, $timeout ), STREAM_CLIENT_CONNECT, $ctx );
		self::release_warnings( $warn );
		if ( ! $fp ) {
			return array();
		}
		stream_set_timeout( $fp, min( 8, $timeout ) );
		$scratch = array( 'transcript' => array() );
		if ( ! $implicit ) {
			self::read( $fp, $scratch );
			self::command( $fp, 'EHLO ' . self::client_name(), $scratch );
			$st = self::command( $fp, 'STARTTLS', $scratch );
			if ( 220 !== $st['code'] ) {
				fclose( $fp );
				return array();
			}
			$warn = self::catch_warnings();
			$ok   = stream_socket_enable_crypto( $fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT );
			self::release_warnings( $warn );
			if ( true !== $ok ) {
				fclose( $fp );
				return array();
			}
		}
		$out = self::cert_from_stream( $fp, $host );
		fclose( $fp );
		if ( ! empty( $out ) ) {
			$out['trusted'] = false;
		}
		return $out;
	}

	/**
	 * Describe a certificate: names, issuer, expiry, and whether it fits the host.
	 *
	 * @param mixed  $cert    OpenSSL certificate resource/object, or null.
	 * @param string $host    Host connected to.
	 * @param bool   $trusted Whether PHP accepted it.
	 * @return array
	 */
	private static function describe_cert( $cert, string $host, bool $trusted ): array {
		if ( empty( $cert ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return array();
		}
		$parsed = openssl_x509_parse( $cert );
		if ( ! is_array( $parsed ) ) {
			return array();
		}
		$names  = self::cert_names( $parsed );
		$expiry = (int) ( $parsed['validTo_time_t'] ?? 0 );
		$issuer = $parsed['issuer']['O'] ?? ( $parsed['issuer']['CN'] ?? '' );
		return array(
			'names'     => $names,
			'issuer'    => is_array( $issuer ) ? (string) end( $issuer ) : (string) $issuer,
			'expires'   => $expiry,
			'days_left' => $expiry > 0 ? (int) floor( ( $expiry - time() ) / DAY_IN_SECONDS ) : 0,
			'matches'   => self::name_matches( $host, $names ),
			'trusted'   => $trusted,
		);
	}

	/**
	 * Collect PHP warnings (OpenSSL explains itself only through them).
	 *
	 * @return array{0:string} Box the warning lands in.
	 */
	private static function catch_warnings(): array {
		$box = new ArrayObject( array( '' ) );
		// Catches the TLS library's warning so it can be shown in plain words; restored straight after.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $errno, $errstr ) use ( $box ) {
				unset( $errno );
				$box[0] = trim( $box[0] . ' ' . (string) $errstr );
				return true;
			}
		);
		return array( $box );
	}

	/**
	 * Stop collecting warnings and return what was caught.
	 *
	 * @param array $handle From catch_warnings().
	 * @return string
	 */
	private static function release_warnings( array $handle ): string {
		restore_error_handler();
		return trim( (string) ( $handle[0][0] ?? '' ) );
	}
}
