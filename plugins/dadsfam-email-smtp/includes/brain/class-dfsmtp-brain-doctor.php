<?php
/**
 * DadsFam AI for email — the Doctor.
 *
 * Examines everything that decides whether this site's email arrives, and
 * says in plain English what is fine, what is wrong and what to do:
 *
 *  - SENDING: is SMTP set up, has another plugin taken over WordPress's
 *    mail, does the mail server answer and accept the sign-in (a real
 *    conversation, nothing sent), is its certificate valid and for the right
 *    name, is the password sent encrypted, is staging mode left on, does
 *    the From address belong to the account.
 *  - DELIVERABILITY: SPF evaluated against the way this site really sends,
 *    DKIM found by itself, DMARC read and weighed, MX for replies.
 *  - THE SITE: logging, scheduled tasks, the log table, recipients who do
 *    not exist and addresses with typing mistakes.
 *
 * And it repairs what can be repaired safely. A connection repair is never
 * a guess: the Doctor tries the other usual ports, encryption and the names
 * on the server's own certificate, and switches only to a combination that
 * has just signed in with the site's own username and password. Every
 * repair reports exactly which settings it changed, so it can be undone.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks and repairs.
 */
final class DFSMTP_Brain_Doctor {

	/** Mail plugins that replace or reconfigure WordPress's mailer. */
	const OTHER_MAILERS = array(
		'wp-mail-smtp'                       => 'WP Mail SMTP',
		'post-smtp'                          => 'Post SMTP',
		'fluent-smtp'                        => 'FluentSMTP',
		'easy-wp-smtp'                       => 'Easy WP SMTP',
		'smtp-mailer'                        => 'SMTP Mailer',
		'wp-smtp'                            => 'WP SMTP',
		'gmail-smtp'                         => 'Gmail SMTP',
		'mailgun'                            => 'Mailgun for WordPress',
		'sendgrid-email-delivery-simplified' => 'SendGrid',
		'wp-ses'                             => 'WP Offload SES',
		'offload-ses'                        => 'WP Offload SES',
		'suremails'                          => 'SureMail',
		'mailin'                             => 'Brevo',
		'wp-mail-bank'                       => 'WP Mail Bank',
		'smtp2go'                            => 'SMTP2GO',
		'postmark-approved-wordpress-plugin' => 'Postmark',
		'sparkpost'                          => 'SparkPost',
		'mailjet-for-wordpress'              => 'Mailjet',
		'site-mailer'                        => 'Site Mailer',
		'smtp-senpai'                        => 'SMTP Senpai for WordPress',
	);

	/** @var array|null What the last full check read from DNS (2.3.0). */
	private static ?array $seen_dns = null;

	/**
	 * What the last full check read from DNS: the records, as they were.
	 *
	 * @since 2.3.0
	 *
	 * @return array|null domain, spf, dkim (selectors), dmarc, mx; null when DNS could not be read.
	 */
	public static function seen_dns(): ?array {
		return self::$seen_dns;
	}

	/**
	 * Run the checks.
	 *
	 * @param bool $deep Also talk to the mail server and read DNS (slower).
	 * @return array{at:int,deep:bool,checks:array,counts:array}
	 */
	public static function examine( bool $deep = true ): array {
		$s      = self::settings();
		$pulse  = DFSMTP_Brain_Pulse::snapshot();
		$checks = array();

		$checks[] = self::check_configured( $s );
		foreach ( self::check_takeover() as $c ) {
			$checks[] = $c;
		}
		$checks[] = self::check_blocking( $s );
		$checks[] = self::check_recent( $pulse );

		$probe = null;
		if ( $deep && ! empty( $s['host'] ) ) {
			$probe    = self::probe_current( $s );
			$checks[] = self::check_connection( $s, $probe );
			$cert     = self::check_certificate( $s, $probe );
			if ( null !== $cert ) {
				$checks[] = $cert;
			}
		}
		$checks[] = self::check_encryption( $s );
		$checks[] = self::check_username( $s, $probe );
		$checks[] = self::check_sender( $s, $pulse );

		if ( $deep ) {
			foreach ( self::check_dns( $s ) as $c ) {
				$checks[] = $c;
			}
		}
		$checks[] = self::check_return_path( $s );

		$checks[] = self::check_logging( $s );
		$checks[] = self::check_table();
		$checks[] = self::check_cron();
		$checks[] = self::check_recipients( $pulse );
		$checks[] = self::check_php();
		$wc       = self::check_woocommerce( $s );
		if ( null !== $wc ) {
			$checks[] = $wc;
		}

		/**
		 * Lets an add-on (PRO) add its own checks.
		 *
		 * @since 2.2.0
		 *
		 * @param array $checks Checks so far.
		 * @param array $s      Settings.
		 * @param bool  $deep   Whether this is a full examination.
		 */
		$checks = (array) apply_filters( 'dfsmtp_brain_checks', array_values( array_filter( $checks ) ), $s, $deep );

		$counts = array(
			'pass' => 0,
			'info' => 0,
			'warn' => 0,
			'fail' => 0,
		);
		foreach ( $checks as $c ) {
			if ( isset( $counts[ $c['status'] ] ) ) {
				++$counts[ $c['status'] ];
			}
		}

		return array(
			'at'     => time(),
			'deep'   => $deep,
			'checks' => $checks,
			'counts' => $counts,
			'probe'  => $probe ? self::public_probe( $probe ) : null,
		);
	}

	/**
	 * Saved settings, with the password readable for a probe.
	 *
	 * @return array
	 */
	public static function settings(): array {
		$s = get_option( 'dfsmtp_settings', array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * A probe of the saved connection.
	 *
	 * @param array $s       Settings.
	 * @param array $opts    Probe options.
	 * @return array
	 */
	public static function probe_current( array $s, array $opts = array() ): array {
		return DFSMTP_Brain_Probe::run( self::probe_config( $s ), $opts );
	}

	/**
	 * Settings as a probe configuration.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	public static function probe_config( array $s ): array {
		return array(
			'host'       => (string) ( $s['host'] ?? '' ),
			'port'       => (int) ( $s['port'] ?? 587 ),
			'encryption' => (string) ( $s['encryption'] ?? 'tls' ),
			'auth'       => ! empty( $s['auth'] ),
			'username'   => (string) ( $s['username'] ?? '' ),
			'password'   => DFSMTP_Encryption::decrypt( (string) ( $s['password'] ?? '' ) ),
			'from'       => (string) ( $s['from_email'] ?? '' ),
		);
	}

	/**
	 * A probe result without the transcript's server chatter, safe to show
	 * and to keep.
	 *
	 * @param array $p Probe.
	 * @return array
	 */
	public static function public_probe( array $p ): array {
		unset( $p['transcript'] );
		return $p;
	}

	// ── Sending ──────────────────────────────────────────────────────────────

	/**
	 * Is SMTP set up at all?
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function check_configured( array $s ): array {
		if ( empty( $s['host'] ) ) {
			return self::check(
				'configured',
				'sending',
				'fail',
				__( 'SMTP is not set up yet', 'dadsfam-email-smtp' ),
				__( 'WordPress is sending with the server\'s own mail, which most hosts block or which lands in spam. Choose your provider in Settings and enter the username and password.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'open_settings',
					'label' => __( 'Set it up', 'dadsfam-email-smtp' ),
				)
			);
		}
		/* translators: 1: host, 2: port. */
		return self::check( 'configured', 'sending', 'pass', __( 'SMTP is set up', 'dadsfam-email-smtp' ), sprintf( __( 'Email goes through %1$s on port %2$d.', 'dadsfam-email-smtp' ), $s['host'], (int) ( $s['port'] ?? 587 ) ) );
	}

	/**
	 * Has something else taken over sending?
	 *
	 * @return array[]
	 */
	private static function check_takeover(): array {
		$out = array();

		// 1. wp_mail() replaced outright: then none of this plugin's settings apply.
		$file = '';
		if ( function_exists( 'wp_mail' ) ) {
			try {
				$ref  = new ReflectionFunction( 'wp_mail' );
				$file = wp_normalize_path( (string) $ref->getFileName() );
			} catch ( ReflectionException $e ) {
				unset( $e );
			}
		}
		$core = wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' );
		if ( '' !== $file && $file !== $core ) {
			$who   = self::owner_of( $file );
			$out[] = self::check(
				'takeover',
				'sending',
				'fail',
				/* translators: %s: plugin name. */
				sprintf( __( '%s has replaced WordPress\'s email function', 'dadsfam-email-smtp' ), $who ),
				__( 'Every email goes through that plugin instead, so DadsFam SMTP\'s settings are not used at all. Deactivate it, or deactivate DadsFam SMTP if that one is meant to send.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'open_plugins',
					'label' => __( 'Open Plugins', 'dadsfam-email-smtp' ),
				)
			);
			return $out;
		}

		// 2. Another mail plugin active alongside.
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$others = array();
		foreach ( $active as $plugin ) {
			$slug = strtok( (string) $plugin, '/' );
			if ( isset( self::OTHER_MAILERS[ $slug ] ) ) {
				$others[] = self::OTHER_MAILERS[ $slug ];
			}
		}

		// 3. Code that changes the mailer after DadsFam SMTP has set it up.
		global $wp_filter;
		$late = array();
		if ( isset( $wp_filter['phpmailer_init'] ) && is_object( $wp_filter['phpmailer_init'] ) ) {
			foreach ( (array) $wp_filter['phpmailer_init']->callbacks as $priority => $callbacks ) {
				if ( (int) $priority <= 9999 ) {
					continue;
				}
				foreach ( (array) $callbacks as $cb ) {
					$owner = self::callback_owner( $cb['function'] ?? null );
					if ( '' !== $owner && 'dadsfam-email-smtp' !== $owner && 'dadsfam-smtp-pro' !== $owner ) {
						$late[] = DFSMTP_Brain_Pulse::plugin_name( $owner );
					}
				}
			}
		}

		if ( ! empty( $others ) || ! empty( $late ) ) {
			$names = array_values( array_unique( array_merge( $others, $late ) ) );
			$out[] = self::check(
				'takeover',
				'sending',
				'warn',
				/* translators: %s: plugin names. */
				sprintf( __( 'Another mail plugin is active: %s', 'dadsfam-email-smtp' ), implode( ', ', $names ) ),
				__( 'Two plugins configuring email fight over every message, and the last one to act wins. Keep one.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'open_plugins',
					'label' => __( 'Open Plugins', 'dadsfam-email-smtp' ),
				)
			);
		} else {
			$out[] = self::check( 'takeover', 'sending', 'pass', __( 'Nothing else is taking over your email', 'dadsfam-email-smtp' ), __( 'WordPress\'s own email function is in place and no other plugin changes the mailer after this one.', 'dadsfam-email-smtp' ) );
		}
		return $out;
	}

	/**
	 * Staging mode left on where it should not be.
	 *
	 * @param array $s Settings.
	 * @return array|null
	 */
	private static function check_blocking( array $s ): ?array {
		if ( empty( $s['blocking_mode'] ) ) {
			return null;
		}
		$env = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		if ( 'production' === $env ) {
			return self::check(
				'blocking',
				'sending',
				'fail',
				__( 'Staging mode is blocking every email', 'dadsfam-email-smtp' ),
				__( '"Block all outgoing email" is switched on, and this looks like a live site. Nothing is being delivered: order emails, password resets and contact forms all stop here.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'blocking_off',
					'label' => __( 'Start sending again', 'dadsfam-email-smtp' ),
					'kind'  => 'blocking',
				)
			);
		}
		/* translators: %s: environment type, e.g. staging. */
		return self::check( 'blocking', 'sending', 'info', __( 'Staging mode is on', 'dadsfam-email-smtp' ), sprintf( __( 'Emails are logged but not sent, which is right for a %s site.', 'dadsfam-email-smtp' ), $env ) );
	}

	/**
	 * How sending has actually been going.
	 *
	 * @param array $pulse Pulse snapshot.
	 * @return array
	 */
	private static function check_recent( array $pulse ): array {
		$t      = (array) ( $pulse['totals'] ?? array() );
		$streak = (int) ( $pulse['streak'] ?? 0 );
		if ( $streak >= 2 ) {
			$last  = (array) ( $pulse['anomalies'] ?? array() );
			$error = '';
			foreach ( $last as $a ) {
				if ( 'streak' === ( $a['type'] ?? '' ) ) {
					$error = (string) ( $a['error'] ?? '' );
				}
			}
			$reading = DFSMTP_Brain_Errors::read( $error );
			return self::check(
				'recent',
				'sending',
				'fail',
				1 === $streak
					? __( 'The last email failed', 'dadsfam-email-smtp' )
					/* translators: %d: number of emails. */
					: sprintf( __( 'The last %d emails all failed', 'dadsfam-email-smtp' ), $streak ),
				$reading['title'] . '. ' . $reading['what'],
				self::fix_for_reading( $reading ),
				$reading['steps']
			);
		}
		$sent   = (int) ( $t['sent_7d'] ?? 0 );
		$failed = (int) ( $t['failed_7d'] ?? 0 );
		if ( 0 === $sent + $failed ) {
			return self::check( 'recent', 'sending', 'info', __( 'No emails in the last 7 days', 'dadsfam-email-smtp' ), __( 'Nothing to judge yet. Send a test email to see the whole conversation with your mail server.', 'dadsfam-email-smtp' ) );
		}
		if ( 0 === $failed ) {
			/* translators: %s: number of emails. */
			return self::check( 'recent', 'sending', 'pass', __( 'Every email this week went out', 'dadsfam-email-smtp' ), sprintf( _n( '%s email delivered to the mail server, none failed.', '%s emails delivered to the mail server, none failed.', $sent, 'dadsfam-email-smtp' ), number_format_i18n( $sent ) ) );
		}
		// Rounded down, so 543 of 544 reads 99.8%, never 100% while one failed.
		$rate = DFSMTP_Logger::rate( $sent, $failed );
		return self::check(
			'recent',
			'sending',
			$rate >= 95 ? 'warn' : 'fail',
			/* translators: 1: failed count, 2: total. */
			sprintf( __( '%1$s of %2$s emails failed this week', 'dadsfam-email-smtp' ), number_format_i18n( $failed ), number_format_i18n( $sent + $failed ) ),
			/* translators: %s: share that went out ("99.8%"). */
			sprintf( __( '%s went out. Each failure is explained in plain words in the email log.', 'dadsfam-email-smtp' ), DFSMTP_Logger::rate_text( $sent, $failed ) )
		);
	}

	/**
	 * Does the server answer and accept the sign-in?
	 *
	 * @param array $s     Settings.
	 * @param array $probe Probe.
	 * @return array
	 */
	private static function check_connection( array $s, array $probe ): array {
		if ( ! empty( $probe['ok'] ) ) {
			$detail = DFSMTP_Brain_Probe::summary( $probe );
			if ( ! empty( $probe['auto_tls'] ) ) {
				$detail .= ' ' . __( 'The server upgraded the connection to encrypted by itself.', 'dadsfam-email-smtp' );
			}
			return self::check( 'connection', 'sending', 'pass', __( 'Your mail server answers and accepts the sign-in', 'dadsfam-email-smtp' ), $detail );
		}
		$reading = DFSMTP_Brain_Errors::read(
			(string) $probe['error'],
			array(
				'host'       => $s['host'] ?? '',
				'port'       => $s['port'] ?? 587,
				'encryption' => $s['encryption'] ?? 'tls',
			)
		);
		return self::check(
			'connection',
			'sending',
			'fail',
			$reading['title'],
			$reading['what'],
			self::fix_for_reading( $reading ),
			$reading['steps']
		);
	}

	/**
	 * The mail server's certificate: valid, for this name, not about to expire.
	 *
	 * @param array      $s     Settings.
	 * @param array|null $probe Probe.
	 * @return array|null
	 */
	private static function check_certificate( array $s, ?array $probe ): ?array {
		$cert = (array) ( $probe['cert'] ?? array() );
		if ( empty( $cert ) || ( 'none' === ( $s['encryption'] ?? 'tls' ) && empty( $probe['auto_tls'] ) ) ) {
			return null;
		}
		$names = (array) ( $cert['names'] ?? array() );
		if ( empty( $cert['matches'] ) ) {
			$plain = array_values( array_filter( $names, static fn( $n ) => 0 !== strpos( $n, '*.' ) ) );
			return self::check(
				'certificate',
				'sending',
				'fail',
				__( 'The mail server\'s certificate is for a different name', 'dadsfam-email-smtp' ),
				/* translators: 1: host, 2: certificate names. */
				sprintf( __( 'You connect to %1$s, but its certificate is for %2$s.', 'dadsfam-email-smtp' ), $s['host'] ?? '', implode( ', ', array_slice( $names, 0, 3 ) ) ),
				empty( $plain ) ? null : array(
					'op'    => 'connection',
					'label' => __( 'Find the right name and switch', 'dadsfam-email-smtp' ),
					'kind'  => 'connection',
					'safe'  => true,
				)
			);
		}
		$days = (int) ( $cert['days_left'] ?? 0 );
		if ( $days < 0 ) {
			return self::check( 'certificate', 'sending', 'fail', __( 'The mail server\'s certificate has expired', 'dadsfam-email-smtp' ), __( 'Ask whoever runs the mail server (usually your host) to renew it. Until then, secure sign-ins are refused.', 'dadsfam-email-smtp' ) );
		}
		if ( $days < 14 ) {
			/* translators: %d: days. */
			return self::check( 'certificate', 'sending', 'warn', __( 'The mail server\'s certificate expires soon', 'dadsfam-email-smtp' ), sprintf( _n( 'It expires in %d day. Hosts usually renew automatically; if email stops then, this is why.', 'It expires in %d days. Hosts usually renew automatically; if email stops then, this is why.', $days, 'dadsfam-email-smtp' ), $days ) );
		}
		/* translators: 1: issuer, 2: days left. */
		return self::check( 'certificate', 'sending', 'pass', __( 'The mail server\'s certificate is valid', 'dadsfam-email-smtp' ), sprintf( __( 'Issued by %1$s, valid for another %2$d days.', 'dadsfam-email-smtp' ), '' !== (string) ( $cert['issuer'] ?? '' ) ? $cert['issuer'] : __( 'a trusted authority', 'dadsfam-email-smtp' ), $days ) );
	}

	/**
	 * Is the password sent encrypted?
	 *
	 * @param array $s Settings.
	 * @return array|null
	 */
	private static function check_encryption( array $s ): ?array {
		if ( empty( $s['host'] ) ) {
			return null;
		}
		$host  = strtolower( (string) $s['host'] );
		$local = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
		if ( 'none' === ( $s['encryption'] ?? 'tls' ) && ! empty( $s['auth'] ) && ! $local ) {
			return self::check(
				'encryption',
				'security',
				'warn',
				__( 'Your password is sent without encryption', 'dadsfam-email-smtp' ),
				__( 'Encryption is set to None, so the mail password crosses the internet as plain text unless the server upgrades the connection itself. Use TLS on 587 or SSL on 465.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'connection',
					'label' => __( 'Switch to encrypted', 'dadsfam-email-smtp' ),
					'args'  => array( 'want' => 'encrypted' ),
					'kind'  => 'connection',
				)
			);
		}
		if ( $local ) {
			return self::check( 'encryption', 'security', 'pass', __( 'The mail server is on this machine', 'dadsfam-email-smtp' ), __( 'Nothing crosses the internet on the way to it, so encryption is not needed.', 'dadsfam-email-smtp' ) );
		}
		if ( 'none' === ( $s['encryption'] ?? 'tls' ) ) {
			return self::check(
				'encryption',
				'security',
				'info',
				__( 'Emails travel without encryption', 'dadsfam-email-smtp' ),
				__( 'No password is sent, but the emails themselves cross the internet as plain text unless the server upgrades the connection itself. Use TLS on 587 if your provider offers it.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'connection',
					'label' => __( 'Switch to encrypted', 'dadsfam-email-smtp' ),
					'args'  => array( 'want' => 'encrypted' ),
					'kind'  => 'connection',
				)
			);
		}
		return self::check( 'encryption', 'security', 'pass', __( 'The connection is encrypted', 'dadsfam-email-smtp' ), __( 'Your password and emails travel encrypted.', 'dadsfam-email-smtp' ) );
	}

	/**
	 * Provider-specific usernames (SendGrid's "apikey"), and SMTP Senpai's API
	 * key typed where its SMTP login belongs (2.3.1).
	 *
	 * @param array      $s     Settings.
	 * @param array|null $probe Probe.
	 * @return array|null
	 */
	private static function check_username( array $s, ?array $probe ): ?array {
		$host   = strtolower( (string) ( $s['host'] ?? '' ) );
		$failed = $probe && empty( $probe['ok'] ) && 'auth' === ( $probe['stage_failed'] ?? '' );

		// SMTP Senpai: the API key starts with msp_ and only works with its
		// HTTP API. Signing in over SMTP needs the SMTP username and password.
		if ( false !== strpos( $host, 'mailsenpai' ) ) {
			$user = (string) ( $s['username'] ?? '' );
			$pass = DFSMTP_Encryption::decrypt( (string) ( $s['password'] ?? '' ) );
			if ( 0 !== strpos( $user, 'msp_' ) && 0 !== strpos( $pass, 'msp_' ) ) {
				return null;
			}
			return self::check(
				'username',
				'sending',
				$failed ? 'fail' : 'warn',
				__( 'That looks like your SMTP Senpai API key', 'dadsfam-email-smtp' ),
				__( 'The API key (it starts with msp_) only works with SMTP Senpai\'s HTTP API. Sending over SMTP needs the SMTP username and SMTP password from the SMTP Senpai page of your customer area.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'open_settings',
					'label' => __( 'Open Settings', 'dadsfam-email-smtp' ),
				)
			);
		}

		if ( false === strpos( $host, 'sendgrid' ) || 'apikey' === (string) ( $s['username'] ?? '' ) ) {
			return null;
		}
		return self::check(
			'username',
			'sending',
			$failed ? 'fail' : 'warn',
			__( 'SendGrid\'s username should be "apikey"', 'dadsfam-email-smtp' ),
			__( 'SendGrid always uses the word apikey as the username, with the API key as the password.', 'dadsfam-email-smtp' ),
			array(
				'op'    => 'username_apikey',
				'label' => __( 'Fix the username', 'dadsfam-email-smtp' ),
				'kind'  => 'username',
				'safe'  => true,
			)
		);
	}

	/**
	 * Does the From address belong to the account that signs in?
	 *
	 * @param array $s     Settings.
	 * @param array $pulse Pulse.
	 * @return array|null
	 */
	private static function check_sender( array $s, array $pulse ): ?array {
		unset( $pulse ); // Kept in the signature for add-ons that call it with the pulse.
		$from = strtolower( (string) ( $s['from_email'] ?? '' ) );
		$user = strtolower( (string) ( $s['username'] ?? '' ) );
		if ( '' === $from || ! is_email( $from ) ) {
			return self::check(
				'sender',
				'sending',
				'warn',
				__( 'No From address is set', 'dadsfam-email-smtp' ),
				__( 'Emails go out from the WordPress admin address instead. Set the address you want people to see in Settings → Sender Identity.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'open_settings',
					'label' => __( 'Open Settings', 'dadsfam-email-smtp' ),
				)
			);
		}
		$provider = DFSMTP_Brain_DNS::provider_for( (string) ( $s['host'] ?? '' ), (string) ( $s['provider'] ?? '' ) );
		$strict   = in_array( $provider, array( 'gmail', 'outlook', 'zoho', 'yahoo' ), true );
		if ( $strict && is_email( $user ) && $from !== $user && self::domain( $from ) !== self::domain( $user ) ) {
			// Proven, not guessed: have real sends been refused for the sender?
			$refused = self::recent_reading_ids( array( 'sender.not_allowed', 'sender.microsoft_send_as', 'sender.zoho_relay', 'sender.relay_denied' ) );
			return self::check(
				'sender',
				'sending',
				$refused > 0 ? 'fail' : 'warn',
				/* translators: %s: From address. */
				sprintf( __( 'Your mail account may not send as %s', 'dadsfam-email-smtp' ), $from ),
				/* translators: 1: provider account, 2: From address. */
				sprintf( __( 'You sign in as %1$s but send from %2$s. This provider only allows that once the address is added to the account.', 'dadsfam-email-smtp' ), $user, $from ),
				array(
					'op'    => 'from_match',
					'label' => __( 'Send from the account address', 'dadsfam-email-smtp' ),
					'kind'  => 'sender',
					'safe'  => $refused > 0,
				)
			);
		}
		/* translators: %s: From address. */
		return self::check( 'sender', 'sending', 'pass', __( 'The From address is set', 'dadsfam-email-smtp' ), sprintf( __( 'Emails go out from %s.', 'dadsfam-email-smtp' ), $from ) );
	}

	/**
	 * Return-Path on another domain breaks DMARC alignment.
	 *
	 * @param array $s Settings.
	 * @return array|null
	 */
	private static function check_return_path( array $s ): ?array {
		$rp   = strtolower( (string) ( $s['return_path'] ?? '' ) );
		$from = strtolower( (string) ( $s['from_email'] ?? '' ) );
		if ( '' === $rp || '' === $from ) {
			return null;
		}
		if ( DFSMTP_Brain_DNS::org_domain( self::domain( $rp ) ) !== DFSMTP_Brain_DNS::org_domain( self::domain( $from ) ) ) {
			return self::check( 'return_path', 'deliverability', 'warn', __( 'The Return-Path is on another domain', 'dadsfam-email-smtp' ), __( 'Bounces go to an address on a different domain from your From address, which can fail DMARC checks at Gmail and Microsoft. Use an address on your own domain, or leave it empty.', 'dadsfam-email-smtp' ) );
		}
		return null;
	}

	// ── Deliverability ───────────────────────────────────────────────────────

	/**
	 * SPF, DKIM, DMARC and MX for the From domain, reasoned about together.
	 *
	 * @param array $s Settings.
	 * @return array[]
	 */
	public static function check_dns( array $s ): array {
		$from   = (string) ( $s['from_email'] ?? '' );
		$domain = '' !== $from ? self::domain( $from ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$domain = strtolower( (string) preg_replace( '/^www\./', '', $domain ) );
		if ( '' === $domain ) {
			return array();
		}
		$provider       = DFSMTP_Brain_DNS::provider_for( (string) ( $s['host'] ?? '' ), (string) ( $s['provider'] ?? '' ) );
		$known          = DFSMTP_Brain_DNS::providers();
		$profile        = $known[ $provider ] ?? $known['smtp'];
		$out            = array();
		self::$seen_dns = null;
		DFSMTP_Brain_DNS::flush(); // Read DNS as it is now, not as it was earlier in this request.

		// Nothing answers at all: this server cannot look DNS up, so say so once.
		if ( empty( DFSMTP_Brain_DNS::records( $domain, DNS_NS ) ) && empty( DFSMTP_Brain_DNS::txt( $domain ) ) && empty( DFSMTP_Brain_DNS::mx( $domain ) ) && empty( DFSMTP_Brain_DNS::addresses( $domain ) ) ) {
			/* translators: %s: domain. */
			return array( self::check( 'dns', 'deliverability', 'info', __( 'DNS could not be read from this server', 'dadsfam-email-smtp' ), sprintf( __( 'No records came back for %s. Either the domain does not exist, or this hosting server cannot look DNS up from PHP. The SPF, DKIM and DMARC checks are skipped.', 'dadsfam-email-smtp' ), $domain ) ) );
		}

		// SPF.
		$spf_records = DFSMTP_Brain_DNS::spf_records( $domain );
		$tree        = DFSMTP_Brain_DNS::spf_tree( $domain );
		$suggest     = self::suggested_spf( $domain, $s, $profile );
		if ( empty( $spf_records ) && '' === $suggest ) {
			// A sending service whose SPF include is not published (2.3.1):
			// point to the record it gives you rather than guess one.
			$out[] = self::check(
				'spf',
				'deliverability',
				'fail',
				__( 'Your domain has no SPF record', 'dadsfam-email-smtp' ),
				/* translators: 1: domain, 2: sending service, such as SMTP Senpai. */
				sprintf( __( 'Receivers cannot tell which servers may send for %1$s, so more of your email lands in spam. Add the SPF record %2$s shows for your domain at your DNS host.', 'dadsfam-email-smtp' ), $domain, DFSMTP_Mailer::provider_name( $provider ) )
			);
		} elseif ( empty( $spf_records ) ) {
			$out[] = self::check(
				'spf',
				'deliverability',
				'fail',
				__( 'Your domain has no SPF record', 'dadsfam-email-smtp' ),
				/* translators: %s: domain. */
				sprintf( __( 'Receivers cannot tell which servers may send for %s, so more of your email lands in spam. Add this TXT record at your DNS host:', 'dadsfam-email-smtp' ), $domain ),
				null,
				array(),
				array(
					'name'  => $domain,
					'type'  => 'TXT',
					'value' => $suggest,
				)
			);
		} elseif ( count( $spf_records ) > 1 ) {
			$out[] = self::check(
				'spf',
				'deliverability',
				'fail',
				__( 'Your domain has two SPF records', 'dadsfam-email-smtp' ),
				__( 'Receivers treat two SPF records as broken and ignore both. Merge them into one. This single record covers both:', 'dadsfam-email-smtp' ),
				null,
				array(),
				array(
					'name'  => $domain,
					'type'  => 'TXT',
					'value' => self::merge_spf( $spf_records ),
				)
			);
		} elseif ( in_array( 'too_many_lookups', $tree['problems'], true ) ) {
			$out[] = self::check(
				'spf',
				'deliverability',
				'fail',
				__( 'Your SPF record needs too many lookups', 'dadsfam-email-smtp' ),
				/* translators: %d: lookups. */
				sprintf( __( 'Receivers stop after 10 lookups and then treat SPF as broken; yours needs %d. Remove includes for services you no longer use.', 'dadsfam-email-smtp' ), (int) $tree['lookups'] )
			);
		} elseif ( in_array( 'plus_all', $tree['problems'], true ) ) {
			$out[] = self::check( 'spf', 'deliverability', 'fail', __( 'Your SPF record lets anyone send as you', 'dadsfam-email-smtp' ), __( 'It ends in "+all", which tells receivers every server in the world may send for your domain. Change it to "~all".', 'dadsfam-email-smtp' ) );
		} else {
			$covered = self::spf_covers( $domain, $s, $profile, $tree );
			if ( true === $covered ) {
				$out[] = self::check( 'spf', 'deliverability', 'pass', __( 'SPF allows your mail server to send for your domain', 'dadsfam-email-smtp' ), (string) $spf_records[0] );
			} elseif ( false === $covered ) {
				$out[] = self::check(
					'spf',
					'deliverability',
					'relay' === $profile['type'] ? 'warn' : 'fail',
					__( 'Your SPF record does not include your mail server', 'dadsfam-email-smtp' ),
					__( 'You have SPF, but it does not name the service you send through, so receivers may treat your email as forged. Replace it with:', 'dadsfam-email-smtp' ),
					null,
					array(),
					array(
						'name'  => $domain,
						'type'  => 'TXT',
						'value' => self::merge_spf( array( (string) $spf_records[0], $suggest ) ),
					)
				);
			} else {
				$out[] = self::check( 'spf', 'deliverability', 'pass', __( 'Your domain has an SPF record', 'dadsfam-email-smtp' ), (string) $spf_records[0] );
			}
		}

		// DKIM: found by itself, starting with the provider's own selectors.
		$saved     = sanitize_key( (string) ( $s['dkim_selector'] ?? '' ) );
		$preferred = array_values( array_unique( array_filter( array_merge( array( $saved ), $profile['dkim'] ) ) ) );
		$found     = DFSMTP_Brain_DNS::find_dkim( $domain, $preferred );
		$selectors = array_column( $found, 'selector' );
		if ( empty( $found ) ) {
			$out[] = self::check(
				'dkim',
				'deliverability',
				'warn',
				__( 'No DKIM signature found for your domain', 'dadsfam-email-smtp' ),
				__( 'DKIM signs your email so receivers can prove it is really from you. Switch it on where your email is sent from (your host\'s cPanel → Email Deliverability, or your provider\'s domain settings), then add the record they give you.', 'dadsfam-email-smtp' )
			);
		} elseif ( '' !== $saved && ! in_array( $saved, $selectors, true ) ) {
			$out[] = self::check(
				'dkim',
				'deliverability',
				'warn',
				/* translators: %s: selector. */
				sprintf( __( 'DKIM is set up, but under "%s"', 'dadsfam-email-smtp' ), $selectors[0] ),
				/* translators: 1: saved selector, 2: found selector. */
				sprintf( __( 'The settings say "%1$s", but your domain publishes "%2$s". The health score was checking the wrong one.', 'dadsfam-email-smtp' ), $saved, $selectors[0] ),
				array(
					'op'    => 'dkim_selector',
					'label' => __( 'Use the right one', 'dadsfam-email-smtp' ),
					'args'  => array( 'selector' => $selectors[0] ),
					'kind'  => 'dkim',
					'safe'  => true,
				)
			);
		} else {
			/* translators: %s: selectors. */
			$out[] = self::check( 'dkim', 'deliverability', 'pass', __( 'Your domain signs email with DKIM', 'dadsfam-email-smtp' ), sprintf( __( 'Found under: %s.', 'dadsfam-email-smtp' ), implode( ', ', $selectors ) ) );
		}

		// DMARC: read the policy and weigh it against SPF and DKIM.
		$dmarc = DFSMTP_Brain_DNS::dmarc( $domain );
		if ( ! $dmarc['found'] ) {
			$out[] = self::check(
				'dmarc',
				'deliverability',
				'warn',
				__( 'Your domain has no DMARC policy', 'dadsfam-email-smtp' ),
				__( 'Gmail and Yahoo now expect one. Start with this gentle policy, which changes nothing about delivery but tells receivers you are watching:', 'dadsfam-email-smtp' ),
				null,
				array(),
				array(
					'name'  => '_dmarc.' . $domain,
					'type'  => 'TXT',
					'value' => 'v=DMARC1; p=none; rua=mailto:dmarc@' . $domain,
				)
			);
		} else {
			$strict  = in_array( $dmarc['p'], array( 'quarantine', 'reject' ), true );
			$spf_bad = empty( $spf_records );
			$spf_ok  = ! $spf_bad && 'pass' === self::status_of( $out, 'spf' );
			$dkim_ok = 'pass' === self::status_of( $out, 'dkim' );
			if ( $strict && empty( $found ) && $spf_bad ) {
				/* translators: %s: policy. */
				$out[] = self::check( 'dmarc', 'deliverability', 'fail', sprintf( __( 'DMARC says "%s" but nothing proves your email is yours', 'dadsfam-email-smtp' ), $dmarc['p'] ), __( 'With no SPF and no DKIM, receivers following your own DMARC policy will junk or refuse your email. Add SPF first (above).', 'dadsfam-email-smtp' ) );
			} elseif ( ! $strict ) {
				// p=none (2.3.0): it only watches. Say what that means, and when it
				// is safe to tighten, with the record to use.
				if ( $spf_ok && $dkim_ok ) {
					$rua   = '' !== (string) $dmarc['rua'] ? (string) $dmarc['rua'] : 'mailto:dmarc@' . $domain;
					$out[] = self::check(
						'dmarc',
						'deliverability',
						'info',
						__( 'DMARC is only watching (p=none)', 'dadsfam-email-smtp' ),
						__( 'Your policy tells receivers to deliver email that fails the checks anyway, so anyone can still send email that pretends to be from your domain. Your SPF and DKIM both pass, so you can tighten it safely. Start with a quarter of failing email going to spam, then raise pct to 100 after a couple of weeks:', 'dadsfam-email-smtp' ),
						null,
						array(),
						array(
							'name'  => (string) ( '' !== (string) $dmarc['at'] ? $dmarc['at'] : '_dmarc.' . $domain ),
							'type'  => 'TXT',
							'value' => 'v=DMARC1; p=quarantine; pct=25; rua=' . $rua,
						)
					);
				} else {
					$out[] = self::check( 'dmarc', 'deliverability', 'info', __( 'DMARC is only watching (p=none)', 'dadsfam-email-smtp' ), __( 'That is right for now: tighten it only once SPF and DKIM both pass (above), or receivers would junk your own email.', 'dadsfam-email-smtp' ) );
				}
			} else {
				/* translators: %s: policy. */
				$out[] = self::check( 'dmarc', 'deliverability', 'pass', sprintf( __( 'DMARC policy: %s', 'dadsfam-email-smtp' ), $dmarc['p'] . ( (int) $dmarc['pct'] < 100 ? ' (' . (int) $dmarc['pct'] . '%)' : '' ) ), (string) $dmarc['record'] );
			}
		}

		// What was read, for the watch on what changes from one day to the next.
		$mx             = DFSMTP_Brain_DNS::mx( $domain );
		self::$seen_dns = array(
			'domain' => $domain,
			'spf'    => implode( ' | ', array_map( 'strval', $spf_records ) ),
			'dkim'   => array_values( array_map( 'strval', $selectors ) ),
			'dmarc'  => (string) ( $dmarc['record'] ?? '' ),
			'mx'     => array_values( array_map( static fn( $m ) => strtolower( (string) ( is_array( $m ) ? ( $m['target'] ?? '' ) : $m ) ), (array) $mx ) ),
		);

		// MX: can replies and bounces come back?
		if ( empty( $mx ) ) {
			/* translators: %s: domain. */
			$out[] = self::check( 'mx', 'deliverability', 'warn', __( 'Your domain cannot receive email', 'dadsfam-email-smtp' ), sprintf( __( '%s has no MX record, so replies and bounce messages have nowhere to go, and some receivers distrust a sender they cannot reply to.', 'dadsfam-email-smtp' ), $domain ) );
		}
		return $out;
	}

	/**
	 * The status of one check in a list ("" when it is not there).
	 *
	 * @param array  $checks Checks.
	 * @param string $id     Check id.
	 * @return string
	 */
	private static function status_of( array $checks, string $id ): string {
		foreach ( $checks as $c ) {
			if ( ( $c['id'] ?? '' ) === $id ) {
				return (string) $c['status'];
			}
		}
		return '';
	}

	/**
	 * Does SPF authorise how this site sends? true / false / null (cannot tell).
	 *
	 * @param string $domain  Domain.
	 * @param array  $s       Settings.
	 * @param array  $profile Provider profile.
	 * @param array  $tree    spf_tree() result.
	 * @return bool|null
	 */
	private static function spf_covers( string $domain, array $s, array $profile, array $tree ): ?bool {
		if ( ! empty( $profile['spf'] ) ) {
			foreach ( $profile['spf'] as $inc ) {
				if ( in_array( $inc, $tree['includes'], true ) ) {
					return true;
				}
			}
			return false;
		}
		// A sending service whose SPF include is not known (2.3.1): the address
		// you hand mail to is not the one receivers see, so it cannot tell.
		if ( 'relay' === ( $profile['type'] ?? '' ) ) {
			return null;
		}
		// Own or cPanel mail server: the server you send through is the one receivers see.
		$host = (string) ( $s['host'] ?? '' );
		$ips  = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : DFSMTP_Brain_DNS::addresses( $host );
		if ( empty( $ips ) ) {
			return null;
		}
		foreach ( $ips as $ip ) {
			$res = DFSMTP_Brain_DNS::spf_check( $ip, $domain );
			if ( 'pass' === $res['result'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The SPF record this site should have.
	 *
	 * @param string $domain  Domain.
	 * @param array  $s       Settings.
	 * @param array  $profile Provider profile.
	 * @return string Empty for a sending service whose SPF include is not known (2.3.1).
	 */
	private static function suggested_spf( string $domain, array $s, array $profile ): string {
		if ( 'relay' === ( $profile['type'] ?? '' ) && empty( $profile['spf'] ) ) {
			return '';
		}
		$parts = array( 'v=spf1' );
		if ( ! empty( $profile['spf'] ) ) {
			$parts[] = 'include:' . $profile['spf'][0];
		} else {
			$parts[] = 'a';
			$parts[] = 'mx';
			$host    = strtolower( (string) ( $s['host'] ?? '' ) );
			if ( '' !== $host && $host !== $domain && 'localhost' !== $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
				$parts[] = 'a:' . $host;
			}
		}
		$parts[] = '~all';
		return implode( ' ', $parts );
	}

	/**
	 * Merge SPF records into one, keeping every mechanism once.
	 *
	 * @param string[] $records SPF records.
	 * @return string
	 */
	public static function merge_spf( array $records ): string {
		$mechs = array();
		$all   = '~all';
		foreach ( $records as $r ) {
			foreach ( preg_split( '/\s+/', trim( (string) $r ) ) as $term ) {
				$lt = strtolower( $term );
				if ( '' === $lt || 'v=spf1' === $lt ) {
					continue;
				}
				if ( preg_match( '/^[+\-~?]?all$/', $lt ) ) {
					if ( '-all' === $lt ) {
						$all = '-all';
					}
					continue;
				}
				$mechs[ $lt ] = $term;
			}
		}
		return trim( 'v=spf1 ' . implode( ' ', array_values( $mechs ) ) . ' ' . $all );
	}

	// ── The site ─────────────────────────────────────────────────────────────

	/**
	 * Logging on? The Brain learns from the log.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function check_logging( array $s ): array {
		if ( empty( $s['log_enabled'] ) ) {
			return self::check(
				'logging',
				'site',
				'warn',
				__( 'Email logging is switched off', 'dadsfam-email-smtp' ),
				__( 'Without the log you cannot see what was sent, resend a failed email, or let DadsFam AI learn what normal looks like on your site.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'logging_on',
					'label' => __( 'Switch logging on', 'dadsfam-email-smtp' ),
					'kind'  => 'logging',
				)
			);
		}
		$days = (int) ( $s['log_retention_days'] ?? 90 );
		/* translators: %d: days. */
		return self::check( 'logging', 'site', 'pass', __( 'Every email is logged', 'dadsfam-email-smtp' ), 0 === $days ? __( 'Kept forever.', 'dadsfam-email-smtp' ) : sprintf( _n( 'Kept for %d day.', 'Kept for %d days.', $days, 'dadsfam-email-smtp' ), $days ) );
	}

	/**
	 * The log table and its columns.
	 *
	 * @return array
	 */
	private static function check_table(): array {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checking this plugin's own table exists.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found !== $table ) {
			return self::check(
				'table',
				'site',
				'fail',
				__( 'The email log table is missing', 'dadsfam-email-smtp' ),
				__( 'Emails still send, but nothing is recorded. DadsFam AI can rebuild the table.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'repair_table',
					'label' => __( 'Rebuild it', 'dadsfam-email-smtp' ),
					'kind'  => 'table',
					'safe'  => true,
				)
			);
		}
		return self::check( 'table', 'site', 'pass', __( 'The email log is healthy', 'dadsfam-email-smtp' ), '' );
	}

	/**
	 * Are scheduled tasks running? (Retries, clean-up and the Brain need them.)
	 *
	 * @return array
	 */
	private static function check_cron(): array {
		$state = DFSMTP_Brain::state();
		$last  = (int) ( $state['last_tick'] ?? 0 );
		$since = (int) ( $state['since'] ?? 0 );
		$age   = time() - max( $last, $since );
		if ( $last > 0 && $age < 3 * HOUR_IN_SECONDS ) {
			/* translators: %s: time ago. */
			return self::check( 'cron', 'site', 'pass', __( 'Scheduled tasks are running', 'dadsfam-email-smtp' ), sprintf( __( 'DadsFam AI last checked in %s ago.', 'dadsfam-email-smtp' ), human_time_diff( $last ) ) );
		}
		if ( $age < 3 * HOUR_IN_SECONDS ) {
			return self::check( 'cron', 'site', 'info', __( 'Waiting for the first scheduled check', 'dadsfam-email-smtp' ), __( 'DadsFam AI runs every hour in the background.', 'dadsfam-email-smtp' ) );
		}
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		return self::check(
			'cron',
			'site',
			'warn',
			__( 'Scheduled tasks are not running', 'dadsfam-email-smtp' ),
			$disabled
				? __( 'WordPress\'s own scheduler is switched off (DISABLE_WP_CRON) and no server task is running it either. Log clean-up, PRO retries and DadsFam AI\'s checks are not happening. Ask your host to run wp-cron.php every 5–15 minutes.', 'dadsfam-email-smtp' )
				: __( 'The background check has not run for over three hours. Scheduled tasks only run when someone visits the site; a quiet site, or a host blocking loopback requests, stops them.', 'dadsfam-email-smtp' ),
			array(
				'op'    => 'cron',
				'label' => __( 'Reschedule the tasks', 'dadsfam-email-smtp' ),
				'kind'  => 'cron',
				'safe'  => true,
			)
		);
	}

	/**
	 * Recipients: typing mistakes and addresses that do not exist.
	 *
	 * @param array $pulse Pulse.
	 * @return array
	 */
	private static function check_recipients( array $pulse ): array {
		$typos   = (array) ( $pulse['typos'] ?? array() );
		$bounces = (array) ( $pulse['bounces'] ?? array() );
		if ( ! empty( $typos ) ) {
			$first = $typos[0];
			return self::check(
				'recipients',
				'site',
				'warn',
				/* translators: %d: count. */
				sprintf( _n( '%d recipient domain looks like a typing mistake', '%d recipient domains look like typing mistakes', count( $typos ), 'dadsfam-email-smtp' ), count( $typos ) ),
				/* translators: 1: typed domain, 2: likely domain. */
				sprintf( __( 'For example %1$s, which is almost certainly %2$s. Those people never got their email. Ask me "Are there typing mistakes in addresses?" to see them all.', 'dadsfam-email-smtp' ), $first['domain'], $first['meant'] )
			);
		}
		if ( ! empty( $bounces ) ) {
			return self::check(
				'recipients',
				'site',
				'info',
				/* translators: %d: count. */
				sprintf( _n( '%d address does not exist', '%d addresses do not exist', count( $bounces ), 'dadsfam-email-smtp' ), count( $bounces ) ),
				__( 'Mail servers said these addresses are not real. Sending to them again only hurts how providers see your email.', 'dadsfam-email-smtp' ),
				array(
					'op'    => 'suppress',
					'label' => __( 'Stop sending to them', 'dadsfam-email-smtp' ),
					'args'  => array( 'addresses' => array_column( $bounces, 'address' ) ),
					'kind'  => 'suppress',
				)
			);
		}
		return self::check( 'recipients', 'site', 'pass', __( 'Recipient addresses look right', 'dadsfam-email-smtp' ), __( 'No typing mistakes and no addresses that bounced.', 'dadsfam-email-smtp' ) );
	}

	/**
	 * What PHP on this server can do.
	 *
	 * @return array
	 */
	private static function check_php(): array {
		$missing = array();
		if ( ! extension_loaded( 'openssl' ) ) {
			$missing[] = 'OpenSSL';
		}
		if ( ! function_exists( 'stream_socket_client' ) ) {
			$missing[] = 'stream_socket_client()';
		}
		if ( ! empty( $missing ) ) {
			/* translators: %s: missing PHP features. */
			return self::check( 'php', 'site', 'fail', __( 'This server\'s PHP is missing something email needs', 'dadsfam-email-smtp' ), sprintf( __( 'Missing: %s. Ask your host to enable it.', 'dadsfam-email-smtp' ), implode( ', ', $missing ) ) );
		}
		/* translators: %s: PHP version. */
		return self::check( 'php', 'site', 'pass', __( 'PHP has everything email needs', 'dadsfam-email-smtp' ), sprintf( __( 'PHP %s with OpenSSL.', 'dadsfam-email-smtp' ), PHP_VERSION ) );
	}

	/**
	 * WooCommerce's own From address (informational: this plugin's wins).
	 *
	 * @param array $s Settings.
	 * @return array|null
	 */
	private static function check_woocommerce( array $s ): ?array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}
		$wc   = strtolower( (string) get_option( 'woocommerce_email_from_address', '' ) );
		$from = strtolower( (string) ( $s['from_email'] ?? '' ) );
		if ( '' !== $wc && '' !== $from && $wc !== $from ) {
			/* translators: 1: WooCommerce address, 2: plugin address. */
			return self::check( 'woocommerce', 'site', 'info', __( 'WooCommerce shows a different From address', 'dadsfam-email-smtp' ), sprintf( __( 'WooCommerce is set to %1$s, but shop emails go out from %2$s (this plugin\'s setting wins). Match them in WooCommerce → Settings → Emails to avoid confusion.', 'dadsfam-email-smtp' ), $wc, $from ) );
		}
		return null;
	}

	// ── Repairs ──────────────────────────────────────────────────────────────

	/**
	 * Carry out a repair. Nothing is changed unless the repair is proven to
	 * work first (connection repairs sign in before switching).
	 *
	 * @param string $op   Repair.
	 * @param array  $args Arguments.
	 * @return array{ok:bool,message:string,changes:array,detail:array}
	 */
	public static function repair( string $op, array $args = array() ): array {
		$s = self::settings();
		switch ( $op ) {
			case 'connection':
				$found = self::find_connection( $s, $args );
				if ( empty( $found['found'] ) ) {
					return self::result( false, $found['message'], array(), $found );
				}
				$changes = array();
				foreach ( array( 'host', 'port', 'encryption' ) as $key ) {
					if ( (string) ( $s[ $key ] ?? '' ) !== (string) $found['config'][ $key ] ) {
						$changes[ $key ] = $found['config'][ $key ];
					}
				}
				if ( empty( $changes ) ) {
					return self::result( true, __( 'The connection already works. Nothing needed changing.', 'dadsfam-email-smtp' ), array(), $found );
				}
				return self::result( true, $found['message'], self::write( $changes ), $found );

			case 'username_apikey':
				$cfg             = self::probe_config( $s );
				$cfg['username'] = 'apikey';
				$probe           = DFSMTP_Brain_Probe::run( $cfg );
				if ( empty( $probe['ok'] ) ) {
					return self::result( false, __( 'Signing in as "apikey" did not work either, so nothing was changed. Check the API key in the password field.', 'dadsfam-email-smtp' ), array(), array( 'probe' => self::public_probe( $probe ) ) );
				}
				return self::result( true, __( 'SendGrid accepted the sign-in with "apikey", so the username is fixed.', 'dadsfam-email-smtp' ), self::write( array( 'username' => 'apikey' ) ) );

			case 'from_match':
				$user = (string) ( $s['username'] ?? '' );
				if ( ! is_email( $user ) ) {
					return self::result( false, __( 'The username is not an email address, so there is no account address to send from.', 'dadsfam-email-smtp' ), array() );
				}
				$cfg         = self::probe_config( $s );
				$cfg['from'] = $user;
				$cfg['rcpt'] = (string) get_option( 'admin_email' );
				$probe       = DFSMTP_Brain_Probe::run( $cfg, array( 'until' => 'recipient' ) );
				if ( empty( $probe['ok'] ) && in_array( $probe['stage_failed'], array( 'sender', 'auth', 'connect', 'tls', 'resolve', 'greeting' ), true ) ) {
					return self::result( false, __( 'The mail server did not accept the account address as the sender either, so nothing was changed.', 'dadsfam-email-smtp' ), array(), array( 'probe' => self::public_probe( $probe ) ) );
				}
				/* translators: %s: address. */
				return self::result( true, sprintf( __( 'Emails now go out from %s, the address the mail server accepts.', 'dadsfam-email-smtp' ), $user ), self::write( array( 'from_email' => strtolower( $user ) ) ) );

			case 'dkim_selector':
				$sel = sanitize_key( (string) ( $args['selector'] ?? '' ) );
				if ( '' === $sel ) {
					return self::result( false, __( 'No selector to use.', 'dadsfam-email-smtp' ), array() );
				}
				/* translators: %s: selector. */
				return self::result( true, sprintf( __( 'The DKIM check now looks at "%s", the selector your domain publishes.', 'dadsfam-email-smtp' ), $sel ), self::write( array( 'dkim_selector' => $sel ) ) );

			case 'blocking_off':
				return self::result( true, __( 'Staging mode is off. Emails are being delivered again.', 'dadsfam-email-smtp' ), self::write( array( 'blocking_mode' => false ) ) );

			case 'blocking_on':
				return self::result( true, __( 'All email is paused: nothing goes out until you switch it back on, and every email is still logged.', 'dadsfam-email-smtp' ), self::write( array( 'blocking_mode' => true ) ) );

			case 'unsuppress':
				$drop = array();
				foreach ( (array) ( $args['addresses'] ?? array() ) as $addr ) {
					$addr = strtolower( sanitize_email( (string) $addr ) );
					if ( is_email( $addr ) ) {
						$drop[] = $addr;
					}
				}
				$list = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $s['suppression_list'] ?? '' ) ) ) ) );
				$keep = array_values( array_diff( $list, $drop ) );
				if ( count( $keep ) === count( $list ) ) {
					return self::result( false, __( 'Those addresses are not on the suppression list.', 'dadsfam-email-smtp' ), array() );
				}
				/* translators: %d: count. */
				return self::result( true, sprintf( _n( '%d address taken off the suppression list: it gets email again.', '%d addresses taken off the suppression list: they get email again.', count( $list ) - count( $keep ), 'dadsfam-email-smtp' ), count( $list ) - count( $keep ) ), self::write( array( 'suppression_list' => implode( "\n", $keep ) ) ) );

			case 'logging_on':
				return self::result( true, __( 'Logging is on. Every email is recorded from now on.', 'dadsfam-email-smtp' ), self::write( array( 'log_enabled' => true ) ) );

			case 'repair_table':
				DFSMTP_Logger::create_table();
				delete_option( DFSMTP_Logger::OPT_TABLE_VER );
				return self::result( true, __( 'The email log table was rebuilt.', 'dadsfam-email-smtp' ), array() );

			case 'cron':
				DFSMTP_Brain::schedule( true );
				if ( ! wp_next_scheduled( 'dfsmtp_purge_logs' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dfsmtp_purge_logs' );
				}
				return self::result( true, __( 'The scheduled tasks are back in place.', 'dadsfam-email-smtp' ), array() );

			case 'suppress':
				$add = array();
				foreach ( (array) ( $args['addresses'] ?? array() ) as $addr ) {
					$addr = strtolower( sanitize_email( (string) $addr ) );
					if ( is_email( $addr ) ) {
						$add[] = $addr;
					}
				}
				if ( empty( $add ) ) {
					return self::result( false, __( 'No valid addresses to add.', 'dadsfam-email-smtp' ), array() );
				}
				$list = array_filter( array_map( 'trim', explode( "\n", strtolower( (string) ( $s['suppression_list'] ?? '' ) ) ) ) );
				$list = array_values( array_unique( array_merge( $list, $add ) ) );
				/* translators: %d: count. */
				return self::result( true, sprintf( _n( '%d address added to the suppression list.', '%d addresses added to the suppression list.', count( $add ), 'dadsfam-email-smtp' ), count( $add ) ), self::write( array( 'suppression_list' => implode( "\n", $list ) ) ) );
		}
		return self::result( false, __( 'That is not something the Doctor knows how to do.', 'dadsfam-email-smtp' ), array() );
	}

	/**
	 * Find a connection that works, trying the usual alternatives and the
	 * names on the server's own certificate, and proving each by signing in.
	 *
	 * @param array $s    Settings.
	 * @param array $args want = 'encrypted' to only try encrypted options.
	 * @return array{found:bool,config:array,message:string,tried:array}
	 */
	public static function find_connection( array $s, array $args = array() ): array {
		$budget  = time() + 40;
		$current = self::probe_config( $s );
		$tried   = array();

		if ( function_exists( 'set_time_limit' ) ) {
			// Several slow network probes in one request; some hosts forbid raising the limit, and then the 40-second budget applies.
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- see above.
		}

		$first   = DFSMTP_Brain_Probe::run( $current, array( 'timeout' => 8 ) );
		$tried[] = self::public_probe( $first );
		$want    = (string) ( $args['want'] ?? '' );
		if ( ! empty( $first['ok'] ) && 'encrypted' !== $want ) {
			return array(
				'found'   => true,
				'config'  => array(
					'host'       => $current['host'],
					'port'       => $current['port'],
					'encryption' => $current['encryption'],
				),
				'message' => __( 'The current settings already sign in.', 'dadsfam-email-smtp' ),
				'tried'   => $tried,
			);
		}
		if ( empty( $first['ok'] ) && 'auth' === $first['stage_failed'] && false === stripos( (string) $first['error'], 'not available' ) && false === stripos( (string) $first['error'], 'unrecognized' ) ) {
			// The server answered and turned the password down: no port or
			// host change can fix that, and guessing would lock the account.
			$reading = DFSMTP_Brain_Errors::read( (string) $first['error'], array( 'host' => $current['host'] ) );
			return array(
				'found'   => false,
				'config'  => array(),
				'message' => $reading['title'] . '. ' . __( 'The connection itself is fine; only the username or password can fix this.', 'dadsfam-email-smtp' ),
				'tried'   => $tried,
			);
		}

		foreach ( self::candidates( $current, $first, $s, $want ) as $cand ) {
			if ( time() >= $budget ) {
				break;
			}
			$cfg     = array_merge( $current, $cand );
			$res     = DFSMTP_Brain_Probe::run( $cfg, array( 'timeout' => 6 ) );
			$tried[] = self::public_probe( $res );
			if ( ! empty( $res['ok'] ) ) {
				$enc = array(
					'tls'  => 'TLS',
					'ssl'  => 'SSL',
					'none' => __( 'no encryption', 'dadsfam-email-smtp' ),
				);
				return array(
					'found'   => true,
					'config'  => array(
						'host'       => $cand['host'],
						'port'       => (int) $cand['port'],
						'encryption' => $cand['encryption'],
					),
					/* translators: 1: host, 2: port, 3: encryption, 4: milliseconds. */
					'message' => sprintf( __( 'Found a connection that works: %1$s on port %2$d with %3$s. It signed in with your own username and password in %4$s ms.', 'dadsfam-email-smtp' ), $cand['host'], (int) $cand['port'], $enc[ $cand['encryption'] ] ?? $cand['encryption'], number_format_i18n( (int) $res['ms'] ) ),
					'tried'   => $tried,
				);
			}
			if ( 'auth' === $res['stage_failed'] && false === stripos( (string) $res['error'], 'not available' ) ) {
				// This one connects but turns the password down: the password is the problem.
				$reading = DFSMTP_Brain_Errors::read( (string) $res['error'], array( 'host' => $cand['host'] ) );
				return array(
					'found'   => false,
					'config'  => array(),
					/* translators: 1: host, 2: port. */
					'message' => sprintf( __( '%1$s on port %2$d connects, but turns the sign-in down: ', 'dadsfam-email-smtp' ), $cand['host'], (int) $cand['port'] ) . $reading['title'] . '.',
					'tried'   => $tried,
				);
			}
		}

		$reading = DFSMTP_Brain_Errors::read(
			(string) $first['error'],
			array(
				'host'       => $current['host'],
				'port'       => $current['port'],
				'encryption' => $current['encryption'],
			)
		);
		return array(
			'found'   => false,
			'config'  => array(),
			/* translators: %d: number of combinations tried. */
			'message' => sprintf( _n( 'I tried %d other way to connect and none worked. ', 'I tried %d other ways to connect and none worked. ', max( 0, count( $tried ) - 1 ), 'dadsfam-email-smtp' ), max( 0, count( $tried ) - 1 ) ) . $reading['title'] . '.',
			'tried'   => $tried,
		);
	}

	/**
	 * The combinations worth trying, closest to the current settings first.
	 *
	 * @param array  $current Probe config now.
	 * @param array  $first   Probe of the current settings.
	 * @param array  $s       Settings.
	 * @param string $want    'encrypted' to skip unencrypted options.
	 * @return array<int,array{host:string,port:int,encryption:string}>
	 */
	public static function candidates( array $current, array $first, array $s, string $want = '' ): array {
		$host  = strtolower( (string) $current['host'] );
		$hosts = array( $host );

		// The names on the server's own certificate (shared hosting: the server's real name).
		foreach ( (array) ( $first['cert']['names'] ?? array() ) as $name ) {
			if ( 0 !== strpos( $name, '*.' ) && $name !== $host ) {
				$hosts[] = $name;
			}
		}
		// The host could not be found: the provider's own host, or a near spelling of it.
		if ( 'resolve' === ( $first['stage_failed'] ?? '' ) ) {
			$preset = DFSMTP_Mailer::get_provider_preset( (string) ( $s['provider'] ?? 'smtp' ) );
			if ( ! empty( $preset['host'] ) && $preset['host'] !== $host ) {
				$hosts[] = $preset['host'];
			}
			foreach ( DFSMTP_Mailer::all_providers() as $p ) {
				if ( ! empty( $p['host'] ) && $p['host'] !== $host && DFSMTP_Brain_DNS::distance( $host, $p['host'] ) <= 2 ) {
					$hosts[] = $p['host'];
				}
			}
			$from = strtolower( (string) ( $s['from_email'] ?? '' ) );
			if ( false !== strpos( $from, '@' ) ) {
				$hosts[] = 'mail.' . self::domain( $from );
			}
		}
		$hosts = array_values( array_unique( array_filter( $hosts ) ) );

		$local  = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
		$combos = array(
			array( (int) $current['port'], (string) $current['encryption'] ),
			array( 587, 'tls' ),
			array( 465, 'ssl' ),
			array( 2525, 'tls' ),
			array( 25, 'tls' ),
		);
		if ( $local && 'encrypted' !== $want ) {
			// A relay on this same machine (Postfix, Exim, a local catcher such
			// as Mailpit or MailHog) usually listens without encryption; the
			// traffic never leaves the server.
			foreach ( array( 25, 587, 2525, 1025 ) as $plain ) {
				$combos[] = array( $plain, 'none' );
			}
		}

		$out  = array();
		$seen = array();
		foreach ( $hosts as $h ) {
			foreach ( $combos as $c ) {
				list( $port, $enc ) = $c;
				if ( 'none' === $enc && ( 'encrypted' === $want || ! $local ) ) {
					continue;
				}
				$key = $h . '|' . $port . '|' . $enc;
				if ( isset( $seen[ $key ] ) || ( $h === $host && (int) $port === (int) $current['port'] && $enc === (string) $current['encryption'] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$out[]        = array(
					'host'       => $h,
					'port'       => (int) $port,
					'encryption' => $enc,
				);
			}
		}
		return array_slice( $out, 0, 9 );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Build one check.
	 *
	 * @param string      $id     Id.
	 * @param string      $group  sending|security|deliverability|site.
	 * @param string      $status pass|info|warn|fail.
	 * @param string      $title  One line.
	 * @param string      $detail Plain English.
	 * @param array|null  $fix    op, label, args, kind, safe.
	 * @param array       $steps  Steps to follow.
	 * @param array|null  $record A DNS record to add (name, type, value).
	 * @return array
	 */
	private static function check( string $id, string $group, string $status, string $title, string $detail, ?array $fix = null, array $steps = array(), ?array $record = null ): array {
		if ( $fix ) {
			$fix = array_merge(
				array(
					'args' => array(),
					'kind' => $fix['op'],
					'safe' => false,
				),
				$fix
			);
		}
		return array(
			'id'     => $id,
			'group'  => $group,
			'status' => $status,
			'title'  => $title,
			'detail' => $detail,
			'fix'    => $fix,
			'steps'  => array_values( $steps ),
			'record' => $record,
		);
	}

	/**
	 * The repair that matches a reading's suggested action, if any.
	 *
	 * @param array $reading Error reading.
	 * @return array|null
	 */
	public static function fix_for_reading( array $reading ): ?array {
		switch ( $reading['action'] ?? '' ) {
			case 'connection':
				return array(
					'op'    => 'connection',
					'label' => __( 'Find a connection that works', 'dadsfam-email-smtp' ),
					'kind'  => 'connection',
					'safe'  => true,
				);
			case 'from_match':
				return array(
					'op'    => 'from_match',
					'label' => __( 'Send from the account address', 'dadsfam-email-smtp' ),
					'kind'  => 'sender',
					'safe'  => true,
				);
			case 'username_apikey':
				return array(
					'op'    => 'username_apikey',
					'label' => __( 'Fix the username', 'dadsfam-email-smtp' ),
					'kind'  => 'username',
					'safe'  => true,
				);
			case 'settings':
				return array(
					'op'    => 'open_settings',
					'label' => __( 'Open Settings', 'dadsfam-email-smtp' ),
				);
			case 'dns':
			case 'doctor':
				return array(
					'op'    => 'doctor',
					'label' => __( 'Run the Doctor', 'dadsfam-email-smtp' ),
				);
		}
		return null;
	}

	/**
	 * Write settings directly, touching only the keys given.
	 *
	 * Deliberately not through the dfsmtp_save_settings filter: that filter
	 * belongs to the Settings form, and an add-on may rebuild its own keys
	 * from the form fields there (PRO 2.1.x reset every PRO setting when no
	 * form was posted).
	 *
	 * @param array $changes key => new value.
	 * @return array key => [ before, after ].
	 */
	public static function write( array $changes ): array {
		$s    = self::settings();
		$diff = array();
		foreach ( $changes as $key => $value ) {
			$before = $s[ $key ] ?? null;
			if ( $before !== $value ) {
				$diff[ $key ] = array( $before, $value );
				$s[ $key ]    = $value;
			}
		}
		if ( ! empty( $diff ) ) {
			update_option( 'dfsmtp_settings', $s );
			DFSMTP_Mailer::instance()->flush_settings_cache();
		}
		return $diff;
	}

	/**
	 * Repair result.
	 *
	 * @param bool   $ok      Worked.
	 * @param string $message What happened.
	 * @param array  $changes key => [ before, after ].
	 * @param array  $detail  Extra detail.
	 * @return array
	 */
	private static function result( bool $ok, string $message, array $changes, array $detail = array() ): array {
		return array(
			'ok'      => $ok,
			'message' => $message,
			'changes' => $changes,
			'detail'  => $detail,
		);
	}

	/**
	 * The domain of an address.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	public static function domain( string $address ): string {
		$at = strrpos( $address, '@' );
		return false === $at ? '' : strtolower( substr( $address, $at + 1 ) );
	}

	/**
	 * How many recent failures (7 days) had one of these readings.
	 *
	 * @param string[] $ids Reading ids.
	 * @return int
	 */
	private static function recent_reading_ids( array $ids ): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$cols  = DFSMTP_Brain_Pulse::columns( $table );
		if ( in_array( 'diagnosis', $cols, true ) ) {
			$in = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- this plugin's own log table; placeholders built from a fixed list.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'failed' AND sent_at >= DATE_SUB( NOW(), INTERVAL 7 DAY ) AND diagnosis IN ({$in})", $ids ) );
		}
		return 0;
	}

	/**
	 * Which plugin or theme a file belongs to.
	 *
	 * @param string $file File path.
	 * @return string Readable name.
	 */
	private static function owner_of( string $file ): string {
		$file    = wp_normalize_path( $file );
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = wp_normalize_path( WPMU_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $plugins ) ) {
			return DFSMTP_Brain_Pulse::plugin_name( (string) strtok( substr( $file, strlen( $plugins ) ), '/' ) );
		}
		if ( 0 === strpos( $file, $mu ) ) {
			/* translators: %s: file name. */
			return sprintf( __( 'A must-use plugin (%s)', 'dadsfam-email-smtp' ), basename( $file ) );
		}
		return __( 'Another plugin', 'dadsfam-email-smtp' );
	}

	/**
	 * The plugin slug a hook callback belongs to.
	 *
	 * @param mixed $callback Callback.
	 * @return string Slug, or '' when unknown.
	 */
	private static function callback_owner( $callback ): string {
		$fn = $callback;
		try {
			if ( is_string( $fn ) && function_exists( $fn ) ) {
				$ref = new ReflectionFunction( $fn );
			} elseif ( $fn instanceof Closure ) {
				$ref = new ReflectionFunction( $fn );
			} elseif ( is_array( $fn ) && 2 === count( $fn ) ) {
				$ref = new ReflectionMethod( is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0], (string) $fn[1] );
			} else {
				return '';
			}
		} catch ( ReflectionException $e ) {
			unset( $e );
			return '';
		}
		$file    = wp_normalize_path( (string) $ref->getFileName() );
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $plugins ) ) {
			return (string) strtok( substr( $file, strlen( $plugins ) ), '/' );
		}
		return '';
	}
}
