<?php
/**
 * DadsFam AI for email — the Error Reader.
 *
 * Turns what a mail server said into plain English: what went wrong, why,
 * and exactly what to do about it. It reads the three things every SMTP
 * failure carries — the reply code (535), the enhanced status code (5.7.8)
 * and the stage the conversation reached (sign-in, sender, recipient,
 * message) — then matches the wording against what the big providers
 * actually say (Gmail, Microsoft 365, SendGrid, Amazon SES, Mailgun, Brevo,
 * Postmark, Zoho, Yahoo and cPanel/Exim hosting).
 *
 * When an old log entry holds only PHPMailer's short summary ("Could not
 * authenticate."), it falls back on what it knows about the server the site
 * uses, and says how sure it is.
 *
 * Every reading also says whether trying again can work:
 *   later     — a busy or unreachable server, a full mailbox, a rate limit;
 *   after_fix — nothing will get through until a setting or record changes;
 *   never     — this email, as it stands, can never be delivered.
 *
 * Runs on this server. Nothing is sent anywhere.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads SMTP failures.
 */
final class DFSMTP_Brain_Errors {

	/** Retry advice. */
	const LATER     = 'later';
	const AFTER_FIX = 'after_fix';
	const NEVER     = 'never';

	/** @var array|null Built once per request (translated). */
	private static ?array $rules = null;

	/** @var array<string,array> Readings already worked out this request. */
	private static array $memo = array();

	/**
	 * The kinds of problem, in plain words.
	 *
	 * @return array<string,string>
	 */
	public static function classes(): array {
		return array(
			'credentials' => __( 'Sign-in', 'dadsfam-email-smtp' ),
			'network'     => __( 'Connection', 'dadsfam-email-smtp' ),
			'encryption'  => __( 'Encryption', 'dadsfam-email-smtp' ),
			'sender'      => __( 'From address', 'dadsfam-email-smtp' ),
			'recipient'   => __( 'Recipient', 'dadsfam-email-smtp' ),
			'reputation'  => __( 'Spam filters', 'dadsfam-email-smtp' ),
			'limits'      => __( 'Sending limits', 'dadsfam-email-smtp' ),
			'content'     => __( 'Message content', 'dadsfam-email-smtp' ),
			'config'      => __( 'Settings', 'dadsfam-email-smtp' ),
			'site'        => __( 'Your website', 'dadsfam-email-smtp' ),
			'unknown'     => __( 'Other', 'dadsfam-email-smtp' ),
		);
	}

	/**
	 * Pull the codes and the stage out of an error message.
	 *
	 * @param string $error Error text as logged.
	 * @return array{code:int,ecode:string,stage:string,server:string}
	 */
	public static function parse( string $error ): array {
		$text = (string) preg_replace( '/\s+/', ' ', $error );
		$low  = strtolower( $text );

		$code = 0;
		// "SMTP code: 535" (PHPMailer's own label) wins, then a reply code at
		// the start of a server line ("535-5.7.8 …", "550 5.1.1 …").
		if ( preg_match( '/smtp code:\s*([245]\d\d)\b/i', $text, $m ) ) {
			$code = (int) $m[1];
		} elseif ( preg_match( '/(?:^|[\s(\[]|(?<![\w.]):)([245]\d\d)(?=[\s\-]|$)/', $text, $m ) ) {
			// Not a port ("example.com:465 (Connection refused)").
			$code = (int) $m[1];
		}

		$ecode = '';
		if ( preg_match( '/\b([245]\.\d{1,3}\.\d{1,3})\b/', $text, $m ) ) {
			$ecode = $m[1];
		}
		if ( 0 === $code && '' !== $ecode ) {
			// "5.7.8" alone still says which hundred the reply was in.
			$code = (int) ( $ecode[0] . '00' );
		}

		$stage = '';
		$map   = array(
			'auth'      => '/could not authenticate|auth(?:entication)? (?:command )?failed|password command failed|username command failed|auth command failed|\b(?:534|535|538)\b/',
			'tls'       => '/starttls|ssl operation failed|tls|certificate|crypto|wrong version number/',
			'sender'    => '/mail from command failed|from address failed|from_failed|sender address rejected/',
			'recipient' => '/rcpt to command failed|recipients failed|recipient address rejected/',
			'data'      => '/data (?:end )?command failed|data not accepted/',
			'greeting'  => '/ehlo command failed|helo command failed|greeting/',
			'connect'   => '/could not connect|connect\(\) failed|failed to connect|connection (?:refused|timed out)|timed out|getaddrinfo|network is unreachable|no route to host/',
		);
		foreach ( $map as $name => $pattern ) {
			if ( preg_match( $pattern, $low ) ) {
				$stage = $name;
				break;
			}
		}

		// What the server itself said, after PHPMailer's "Detail:" label when present.
		$server = '';
		if ( preg_match( '/detail:\s*(.+?)(?:\s+smtp code:|$)/i', $text, $m ) ) {
			$server = trim( $m[1] );
		} elseif ( preg_match( '/(?:failed|rejected|error):\s*(.+)$/i', $text, $m ) ) {
			$server = trim( $m[1] );
		}

		return array(
			'code'   => $code,
			'ecode'  => $ecode,
			'stage'  => $stage,
			'server' => $server,
		);
	}

	/**
	 * Read one failure.
	 *
	 * @param string $error   Error text as logged.
	 * @param array  $context Optional: host, port, encryption, provider, from,
	 *                        username, to (defaults to the saved settings).
	 * @return array Reading: id, class, stage, code, ecode, retry, title,
	 *               what, steps, action, confidence, short, raw.
	 */
	public static function read( string $error, array $context = array() ): array {
		$ctx = self::context( $context );
		$key = md5( $error . '|' . wp_json_encode( $ctx ) );
		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}

		$parsed = self::parse( $error );
		$low    = strtolower( (string) preg_replace( '/\s+/', ' ', $error ) );
		$host   = strtolower( (string) $ctx['host'] );

		$hit        = null;
		$confidence = 'sure';

		// A 4xx answer means "not now", whatever words come with it: a
		// server that turns the sender away with 451 at MAIL FROM is
		// greylisting or throttling, not refusing the address for good.
		$temporary = ( $parsed['code'] >= 400 && $parsed['code'] < 500 ) || 0 === strpos( (string) $parsed['ecode'], '4.' );
		foreach ( self::rules() as $rule ) {
			if ( $temporary && self::LATER !== $rule['retry'] ) {
				continue;
			}
			if ( self::matches( $rule, $low, $host, $parsed, $ctx ) ) {
				$hit = $rule;
				break;
			}
		}

		if ( null === $hit ) {
			$hit        = self::fallback( $parsed );
			$confidence = 'unsure';
		} elseif ( ! empty( $hit['inferred'] ) ) {
			$confidence = 'likely';
		}

		$out = array(
			'id'         => $hit['id'],
			'class'      => $hit['class'],
			'stage'      => '' !== $parsed['stage'] ? $parsed['stage'] : ( $hit['stage'] ?? '' ),
			'code'       => $parsed['code'],
			'ecode'      => $parsed['ecode'],
			'retry'      => $hit['retry'],
			'title'      => self::fill( $hit['title'], $ctx, $low ),
			'what'       => self::fill( $hit['what'], $ctx, $low ),
			'steps'      => array_values( array_map( static fn( $s ) => self::fill( $s, $ctx, $low ), (array) ( $hit['steps'] ?? array() ) ) ),
			'action'     => (string) ( $hit['action'] ?? '' ),
			'confidence' => $confidence,
			'raw'        => trim( $error ),
		);

		$out['short'] = $out['title'];
		if ( 'likely' === $confidence ) {
			/* translators: %s: the most likely cause of a failure. */
			$out['short'] = sprintf( __( 'Most likely: %s', 'dadsfam-email-smtp' ), $out['title'] );
		}

		self::$memo[ $key ] = $out;
		return $out;
	}

	/**
	 * Whether trying the same email again could ever work, from a reading.
	 *
	 * @param array $reading From read().
	 * @return bool
	 */
	public static function is_permanent( array $reading ): bool {
		return self::NEVER === ( $reading['retry'] ?? '' );
	}

	/**
	 * Explain a code someone typed on its own ("what does 535 mean?").
	 *
	 * @param string $code "535", "5.7.8" or "550 5.1.1".
	 * @return array Reading, or an empty array when it is not a mail code.
	 */
	public static function explain_code( string $code ): array {
		$code = trim( $code );
		if ( ! preg_match( '/^(?:[245]\d\d)?(?:\s*[245]\.\d{1,3}\.\d{1,3})?$/', $code ) || '' === $code ) {
			return array();
		}
		// A bare code reads like the server line it came from.
		return self::read( $code . ' ' );
	}

	// ── Internals ────────────────────────────────────────────────────────────

	/**
	 * Context with the saved settings filling the gaps.
	 *
	 * @param array $context Supplied context.
	 * @return array
	 */
	private static function context( array $context ): array {
		$s = get_option( 'dfsmtp_settings', array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'host'     => (string) ( $context['host'] ?? ( $s['host'] ?? '' ) ),
			'port'     => (int) ( $context['port'] ?? ( $s['port'] ?? 587 ) ),
			'enc'      => (string) ( $context['encryption'] ?? ( $s['encryption'] ?? 'tls' ) ),
			'provider' => (string) ( $context['provider'] ?? ( $s['provider'] ?? 'smtp' ) ),
			'from'     => (string) ( $context['from'] ?? ( $s['from_email'] ?? '' ) ),
			'username' => (string) ( $context['username'] ?? ( $s['username'] ?? '' ) ),
			'to'       => (string) ( $context['to'] ?? '' ),
		);
	}

	/**
	 * Does a rule fit this failure?
	 *
	 * @param array  $rule   Rule.
	 * @param string $low    Lower-cased error.
	 * @param string $host   Lower-cased host.
	 * @param array  $parsed parse() output.
	 * @param array  $ctx    Context.
	 * @return bool
	 */
	private static function matches( array $rule, string $low, string $host, array $parsed, array $ctx ): bool {
		if ( isset( $rule['m'] ) && ! preg_match( $rule['m'], $low ) ) {
			return false;
		}
		if ( isset( $rule['h'] ) ) {
			$provider = strtolower( $ctx['provider'] );
			if ( ! preg_match( $rule['h'], $host ) && ! preg_match( $rule['h'], $provider ) ) {
				return false;
			}
		}
		if ( isset( $rule['code'] ) && ! in_array( $parsed['code'], (array) $rule['code'], true ) ) {
			return false;
		}
		if ( isset( $rule['stage'] ) && isset( $rule['need_stage'] ) && $rule['stage'] !== $parsed['stage'] ) {
			return false;
		}
		return isset( $rule['m'] ) || isset( $rule['h'] ) || isset( $rule['code'] );
	}

	/**
	 * Fill {placeholders} in rule text.
	 *
	 * @param string $text Text.
	 * @param array  $ctx  Context.
	 * @param string $low  Lower-cased error, for {addr}.
	 * @return string
	 */
	private static function fill( string $text, array $ctx, string $low ): string {
		$addr = '';
		if ( preg_match( '/([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/i', $low, $m ) ) {
			$addr = $m[1];
		}
		$to     = '' !== $ctx['to'] ? $ctx['to'] : ( '' !== $addr ? $addr : __( 'the recipient', 'dadsfam-email-smtp' ) );
		$domain = strrchr( $to, '@' );
		$domain = $domain ? substr( $domain, 1 ) : __( 'that domain', 'dadsfam-email-smtp' );
		$enc    = array(
			'tls'  => 'TLS',
			'ssl'  => 'SSL',
			'none' => __( 'no encryption', 'dadsfam-email-smtp' ),
		);
		return strtr(
			$text,
			array(
				'{host}'     => '' !== $ctx['host'] ? $ctx['host'] : __( 'your mail server', 'dadsfam-email-smtp' ),
				'{port}'     => (string) $ctx['port'],
				'{enc}'      => $enc[ $ctx['enc'] ] ?? strtoupper( $ctx['enc'] ),
				'{from}'     => '' !== $ctx['from'] ? $ctx['from'] : __( 'your From address', 'dadsfam-email-smtp' ),
				'{username}' => '' !== $ctx['username'] ? $ctx['username'] : __( 'your username', 'dadsfam-email-smtp' ),
				'{to}'       => $to,
				'{domain}'   => $domain,
				'{addr}'     => '' !== $addr ? $addr : __( 'the address', 'dadsfam-email-smtp' ),
			)
		);
	}

	/**
	 * Reading when no rule fits: by reply code, then plain "something else".
	 *
	 * @param array $parsed parse() output.
	 * @return array
	 */
	private static function fallback( array $parsed ): array {
		$code = (int) $parsed['code'];
		if ( $code >= 400 && $code < 500 ) {
			return array(
				'id'    => 'code.temporary',
				'class' => 'unknown',
				'retry' => self::LATER,
				'title' => __( 'The mail server had a temporary problem', 'dadsfam-email-smtp' ),
				'what'  => __( 'A 4xx answer means "not right now". It usually clears by itself within minutes to hours.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send it again later.', 'dadsfam-email-smtp' ),
					__( 'If it keeps happening, the exact words the server used are below. Your email provider can tell you what they mean for your account.', 'dadsfam-email-smtp' ),
				),
			);
		}
		if ( $code >= 500 ) {
			return array(
				'id'     => 'code.refused',
				'class'  => 'unknown',
				'retry'  => self::AFTER_FIX,
				'title'  => __( 'The mail server refused the email', 'dadsfam-email-smtp' ),
				'what'   => __( 'A 5xx answer is a firm "no". Sending it again unchanged will get the same answer.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Read the server\'s own words below; they usually name the problem.', 'dadsfam-email-smtp' ),
					__( 'Run the Doctor: it checks your settings, connection and DNS in one go.', 'dadsfam-email-smtp' ),
				),
				'action' => 'doctor',
			);
		}
		return array(
			'id'     => 'unknown',
			'class'  => 'unknown',
			'retry'  => self::LATER,
			'title'  => __( 'Something went wrong sending this email', 'dadsfam-email-smtp' ),
			'what'   => __( 'The error does not match anything I know yet. The exact text is below.', 'dadsfam-email-smtp' ),
			'steps'  => array(
				__( 'Run the Doctor: it checks your settings, connection and DNS in one go.', 'dadsfam-email-smtp' ),
				__( 'Send a test email from Test & Tools to see the full conversation with the server.', 'dadsfam-email-smtp' ),
			),
			'action' => 'doctor',
		);
	}

	/**
	 * Everything the Error Reader knows, most specific first.
	 *
	 * Keys: id, class, retry, title, what, steps, action;
	 * m = pattern on the lower-cased error; h = pattern on the host or
	 * provider; code = reply codes; inferred = advice reached from the host
	 * rather than the server's own words.
	 *
	 * @return array<int,array>
	 */
	private static function rules(): array {
		if ( null !== self::$rules ) {
			return self::$rules;
		}

		$auth_fail = '/could not authenticate|\b535\b|5\.7\.8|5\.7\.3\b|authentication (?:failed|unsuccessful|credentials invalid)|username and password not accepted|invalid (?:login|credentials|user ?name or password)|bad username|incorrect authentication data|password command failed|auth(?:entication)? failed|\(#auth\d+\)|login (?:failed|denied|incorrect)/';

		$rules = array(

			// ── Your website (WordPress / PHPMailer) ─────────────────────────
			array(
				'id'    => 'site.no_recipient',
				'class' => 'site',
				'retry' => self::NEVER,
				'm'     => '/at least one recipient|no recipient(?:s)? (?:given|specified)/',
				'title' => __( 'The email had nobody to send it to', 'dadsfam-email-smtp' ),
				'what'  => __( 'Whatever sent it did not give an email address — often an order or form with the email field left empty.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Look at where the email comes from. For an order email, open the order and add the customer\'s email.', 'dadsfam-email-smtp' ),
					__( 'Then send it again from the order or from the log.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'site.from_invalid',
				'class'  => 'config',
				'retry'  => self::AFTER_FIX,
				'm'      => '/invalid address:?\s*\(from\)|following from address failed:?\s*$/',
				'title'  => __( 'The From address is not a valid email address', 'dadsfam-email-smtp' ),
				'what'   => __( 'The From email in the settings ({from}) is not a real address, so nothing can be sent.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Open Settings → Sender Identity and type the address you send from.', 'dadsfam-email-smtp' ),
				),
				'action' => 'settings',
			),
			array(
				'id'    => 'site.invalid_address',
				'class' => 'recipient',
				'retry' => self::NEVER,
				'm'     => '/invalid address|is not a valid (?:email )?address|5\.1\.3|bad recipient address syntax/',
				'title' => __( 'The email address is not valid', 'dadsfam-email-smtp' ),
				'what'  => __( '{addr} is not written like an email address, so the email could not go.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Correct the address where it was typed (the order, form entry or user profile), then send again.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'site.openssl',
				'class' => 'site',
				'retry' => self::AFTER_FIX,
				'm'     => '/extension missing:?\s*openssl|openssl (?:extension )?(?:is )?(?:not|missing)/',
				'title' => __( 'This server cannot make secure connections', 'dadsfam-email-smtp' ),
				'what'  => __( 'PHP\'s OpenSSL extension is missing, so encrypted mail servers (almost all of them) cannot be reached.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask your host to switch on the PHP OpenSSL extension. It is a standard part of PHP.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'site.mail_function',
				'class'  => 'config',
				'retry'  => self::AFTER_FIX,
				'm'      => '/could not instantiate mail function|could not execute:? .*sendmail|mail\(\) has been disabled|mail function is disabled/',
				'title'  => __( 'WordPress tried to use the server\'s own mail, which is switched off', 'dadsfam-email-smtp' ),
				'what'   => __( 'That only happens when SMTP is not being used for this email: either it is not set up yet, or another plugin switched the mailer back.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Make sure an SMTP host is saved in Settings.', 'dadsfam-email-smtp' ),
					__( 'Run the Doctor: it finds plugins that take over sending.', 'dadsfam-email-smtp' ),
				),
				'action' => 'doctor',
			),
			array(
				'id'    => 'site.empty',
				'class' => 'site',
				'retry' => self::NEVER,
				'm'     => '/message body empty/',
				'title' => __( 'The email had no message in it', 'dadsfam-email-smtp' ),
				'what'  => __( 'Whatever sent it passed an empty message, and mail servers will not send an empty email.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Check the plugin or form that sends this email.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'site.smtputf8',
				'class' => 'recipient',
				'retry' => self::NEVER,
				'm'     => '/smtputf8/',
				'title' => __( 'The address uses letters this mail server cannot handle', 'dadsfam-email-smtp' ),
				'what'  => __( 'The address has accented or non-English letters before the @, and the mail server does not support those.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask the person for another address, or send through a provider that supports international addresses.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'site.attachment',
				'class' => 'site',
				'retry' => self::NEVER,
				'm'     => '/could not access file|could not open file|file error/',
				'title' => __( 'An attachment could not be found', 'dadsfam-email-smtp' ),
				'what'  => __( 'The email was meant to include a file that is no longer there.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Check the plugin that adds the attachment (an invoice or PDF plugin, for example).', 'dadsfam-email-smtp' ),
				),
			),

			// ── Limits (before the generic "refused" rules) ──────────────────
			array(
				'id'    => 'limits.host_hourly',
				'class' => 'limits',
				'retry' => self::LATER,
				'm'     => '/max (?:defers and failures|emails) per hour|exceeded the max(?:imum)? (?:emails|messages) per hour|message discarded|defers and failures per hour/',
				'title' => __( 'Your hosting account hit its hourly email limit', 'dadsfam-email-smtp' ),
				'what'  => __( 'Hosting companies cap how many emails an account may send each hour (often 100 to 500). Once the cap is reached, further emails are thrown away until the hour is up.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask your host what your hourly limit is, and whether they can raise it.', 'dadsfam-email-smtp' ),
					__( 'Send big batches (newsletters, bulk invoices) more slowly, or through an email provider built for volume.', 'dadsfam-email-smtp' ),
					__( 'DadsFam SMTP PRO can hold emails back just under the limit so they wait instead of being thrown away.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'limits.daily',
				'class' => 'limits',
				'retry' => self::LATER,
				'm'     => '/5\.4\.5|daily (?:user )?sending (?:quota|limit)|daily (?:message|mail) limit|sending limit exceeded|exceeded (?:the )?(?:daily|24 ?hour) (?:sending )?(?:quota|limit)/',
				'title' => __( 'The mailbox reached its daily sending limit', 'dadsfam-email-smtp' ),
				'what'  => __( 'Mailboxes limit how much they send a day (Gmail about 500, Google Workspace about 2,000). Nothing more goes out until the day resets.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Wait for the limit to reset (usually 24 hours), then resend the failed emails from the log.', 'dadsfam-email-smtp' ),
					__( 'If your site sends this much regularly, use an email provider made for websites (Brevo, SendGrid, Amazon SES, Mailgun, Postmark).', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'limits.account',
				'class' => 'limits',
				'retry' => self::AFTER_FIX,
				'm'     => '/maximum credits exceeded|out of credits|credits? (?:exhausted|exceeded)|plan limit|account (?:is |has been )?(?:paused|suspended|disabled|blocked|under review)|sending (?:is |has been )?(?:paused|disabled|suspended)|5\.1\.8 email outgoing blocked|outgoing (?:mail|email) (?:is )?blocked/',
				'title' => __( 'Your email provider has paused or limited your account', 'dadsfam-email-smtp' ),
				'what'  => __( 'The provider is refusing everything from this account — out of credits, a plan limit, or a review after complaints.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Log in to your email provider\'s dashboard; it will say why and what to do.', 'dadsfam-email-smtp' ),
					__( 'Once it is sorted, resend the failed emails from the log.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'limits.mailgun_sandbox',
				'class' => 'limits',
				'retry' => self::AFTER_FIX,
				'm'     => '/free accounts are for test purposes|sandbox domain|authorized recipients|not (?:an )?authorized recipient/',
				'title' => __( 'Mailgun\'s test domain only sends to approved addresses', 'dadsfam-email-smtp' ),
				'what'  => __( 'The sandbox domain Mailgun gives you is for testing: it only delivers to addresses you have approved.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Add and verify your own domain in Mailgun, then use its SMTP login here.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'credentials.locked',
				'class' => 'credentials',
				'retry' => self::LATER,
				'm'     => '/too many (?:login|authentication|auth|bad auth|failed) attempts|4\.7\.0 .*too many|#auth005|account (?:is |has been )?(?:temporarily )?locked|temporarily (?:blocked|locked)/',
				'title' => __( 'The mail server paused sign-ins after too many tries', 'dadsfam-email-smtp' ),
				'what'  => __( 'Too many sign-ins failed in a row, so the account is locked for a while. It unlocks by itself.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Wait 15 to 60 minutes.', 'dadsfam-email-smtp' ),
					__( 'Fix the password first if it is wrong, or the next attempts lock it again.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'limits.rate',
				'class' => 'limits',
				'retry' => self::LATER,
				'm'     => '/rate limit|too many (?:messages|emails|mails|connections|recipients|concurrent)|throttl|4\.7\.28|unusual rate|maximum sending rate|sender thread limit|slow down|try again later.*(?:rate|volume)|421 4\.7\.0|4\.3\.2|too much mail/',
				'title' => __( 'The mail server asked you to slow down', 'dadsfam-email-smtp' ),
				'what'  => __( 'Too many emails went out too quickly, so the server is holding the rest back for a while.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Wait a little and resend the failed emails from the log.', 'dadsfam-email-smtp' ),
					__( 'For big batches, send in smaller groups. DadsFam SMTP PRO can pace emails automatically.', 'dadsfam-email-smtp' ),
				),
			),

			// ── Blocklists (before the From-address rules: "553 5.7.1 [BL21]" is a block, not a sender problem) ──
			array(
				'id'    => 'reputation.blocklist',
				'class' => 'reputation',
				'retry' => self::AFTER_FIX,
				'm'     => '/\[bl21\]|\[bl23\]|spamhaus|\bpbl\b|\bsbl\b|blocklist|blacklist|block list|black list|dnsbl|\brbl\b|listed (?:at|on|in|by)|ip (?:address )?(?:is )?(?:blocked|banned|listed)|poor reputation|bad reputation|5\.7\.606|5\.7\.511|banned sending ip/',
				'title' => __( 'Your sending address is on a spam blocklist', 'dadsfam-email-smtp' ),
				'what'  => __( 'The receiving server looked up the IP your email comes from and found it on a blocklist. Shared hosting servers often are, through no fault of yours.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send through an email provider made for websites (Brevo, SendGrid, Amazon SES, Mailgun, Postmark): their IPs are kept clean.', 'dadsfam-email-smtp' ),
					__( 'Or ask your host to get the server delisted.', 'dadsfam-email-smtp' ),
				),
			),
			// ── Encryption ───────────────────────────────────────────────────
			array(
				'id'     => 'tls.required',
				'class'  => 'encryption',
				'retry'  => self::AFTER_FIX,
				'm'      => '/must issue a starttls command first|starttls (?:is )?required|encryption required|must use (?:tls|ssl)|5\.7\.0 must issue|\b538\b|tls (?:is )?required/',
				'title'  => __( 'The mail server only accepts encrypted connections', 'dadsfam-email-smtp' ),
				'what'   => __( 'Encryption is set to {enc}, but {host} wants a secure connection before anything else.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Use TLS on port 587, or SSL on port 465. The Doctor can find the one that works and switch it for you.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'tls.cert_name',
				'class'  => 'encryption',
				'retry'  => self::AFTER_FIX,
				'm'      => '/peer certificate cn|did not match expected cn|subjectaltname did not match|did not match expected name|no alternative certificate subject name matches|certificate (?:name|host(?:name)?) (?:does not match|mismatch)|hostname mismatch|certificate is (?:only )?valid for/',
				'title'  => __( 'The mail server\'s certificate is for a different name', 'dadsfam-email-smtp' ),
				'what'   => __( 'You connect to {host}, but the security certificate it shows belongs to another name. Common on shared hosting, where mail.yourdomain points at a server with its own name.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Use the server\'s own name (the one on its certificate) as the SMTP host. The Doctor reads the certificate and can switch it for you, after checking it signs in.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'tls.cert_verify',
				'class'  => 'encryption',
				'retry'  => self::AFTER_FIX,
				'm'      => '/certificate verify failed|unable to get local issuer|self[- ]signed certificate|certificate has expired|certificate (?:is )?not (?:yet )?valid|ssl3_get_server_certificate|tls_process_server_certificate|0a000086/',
				'title'  => __( 'The mail server\'s security certificate could not be trusted', 'dadsfam-email-smtp' ),
				'what'   => __( 'It is expired, self-signed, or issued for another name, so PHP refuses to send your password over it.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Run the Doctor: it reads the certificate and tells you which it is.', 'dadsfam-email-smtp' ),
					__( 'If it is for another name, use that name as the host. If it has expired, ask the mail server\'s owner (usually your host) to renew it.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'tls.wrong_mode',
				'class'  => 'encryption',
				'retry'  => self::AFTER_FIX,
				'm'      => '/wrong version number|unknown protocol|packet length too long|http request|tls_get_more_records|record layer failure|ssl_routines.*(?:get_record|read_bytes)/',
				'title'  => __( 'The encryption does not match the port', 'dadsfam-email-smtp' ),
				'what'   => __( 'SSL goes with port 465 and TLS with port 587. Port {port} with {enc} speaks the wrong language to the server.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Use SSL on 465 or TLS on 587. The Doctor tries both and keeps the one that signs in.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'tls.handshake',
				'class'  => 'encryption',
				'retry'  => self::AFTER_FIX,
				'm'      => '/ssl operation failed|tls handshake|stream_socket_enable_crypto|starttls command failed|unable to (?:negotiate|establish) (?:a )?(?:secure|tls|ssl)|crypto enabling|ssl_connect/',
				'title'  => __( 'The secure connection could not be set up', 'dadsfam-email-smtp' ),
				'what'   => __( 'Your server and {host} could not agree on encryption.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Try the other combination: SSL on 465 or TLS on 587. The Doctor tries these for you.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),

			// ── Connection ───────────────────────────────────────────────────
			array(
				'id'    => 'network.dns_temporary',
				'class' => 'network',
				'retry' => self::LATER,
				'm'     => '/temporary failure in name resolution|try again.*getaddrinfo|eai_again/',
				'title' => __( 'Your server could not look up the mail server just then', 'dadsfam-email-smtp' ),
				'what'  => __( 'Your hosting server\'s own name lookup (DNS) had a hiccup. It normally clears by itself.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send again in a few minutes. If it keeps happening, tell your host their DNS is failing.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'network.dns',
				'class'  => 'network',
				'retry'  => self::AFTER_FIX,
				'm'      => '/getaddrinfo|name or service not known|no such host|php_network_getaddresses|could not resolve|nodename nor servname|unknown host|no address associated/',
				'title'  => __( 'There is no mail server called {host}', 'dadsfam-email-smtp' ),
				'what'   => __( 'The host name does not exist, so there was nobody to connect to. Usually a typing mistake, or the provider changed its address.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Check the SMTP host in Settings, letter by letter.', 'dadsfam-email-smtp' ),
					__( 'Pick your provider from the list so the host fills itself in. The Doctor can also suggest the right one.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'network.timeout',
				'class'  => 'network',
				'retry'  => self::AFTER_FIX,
				'm'      => '/timed out|timeout|errno 110\b|\(110\)|connection timed/',
				'title'  => __( 'Your server could not reach {host} on port {port}', 'dadsfam-email-smtp' ),
				'what'   => __( 'The connection timed out. Most hosting companies block outgoing mail ports to stop spam, so port {port} is probably blocked on your server.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Try the other usual ports: 587 with TLS, 465 with SSL, or 2525. The Doctor tries them and switches to the one that signs in.', 'dadsfam-email-smtp' ),
					__( 'If none connect, ask your host to allow outgoing connections to {host}.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'network.refused',
				'class'  => 'network',
				'retry'  => self::AFTER_FIX,
				'm'      => '/connection refused|errno 111\b|\(111\)|actively refused/',
				'title'  => __( '{host} refused the connection on port {port}', 'dadsfam-email-smtp' ),
				'what'   => __( 'Nothing is accepting connections on that port, or a firewall turned you away straight away.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Check the port: 587 (TLS) and 465 (SSL) are the usual ones. The Doctor tries them for you.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'network.unreachable',
				'class'  => 'network',
				'retry'  => self::AFTER_FIX,
				'm'      => '/network is unreachable|no route to host|errno 101\b|errno 113\b|host is unreachable/',
				'title'  => __( 'Your server has no route to {host}', 'dadsfam-email-smtp' ),
				'what'   => __( 'A firewall, or a network problem on your hosting server, stops it reaching the mail server at all.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Ask your host whether outgoing mail connections are allowed from your account.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'network.dropped',
				'class'  => 'network',
				'retry'  => self::LATER,
				'm'      => '/connection reset|broken pipe|connection closed|lost connection|closed (?:the )?connection|unexpectedly closed|eof caught|connection (?:was )?aborted|server closed/',
				'title'  => __( 'The connection dropped part-way through', 'dadsfam-email-smtp' ),
				'what'   => __( '{host} hung up during the conversation. Once is usually a hiccup; every time usually means the encryption or port is wrong.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Send it again. If it keeps happening, run the Doctor.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),

			// ── Sign-in: provider-specific first ─────────────────────────────
			array(
				'id'    => 'credentials.gmail_web_login',
				'class' => 'credentials',
				'retry' => self::AFTER_FIX,
				'm'     => '/534-?5\.7\.14|please log in (?:via|with) your web browser|web login required|continue to sign in/',
				'title' => __( 'Google blocked the sign-in as suspicious', 'dadsfam-email-smtp' ),
				'what'  => __( 'Google saw a sign-in from your web server, did not recognise it and stopped it.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Sign in to Gmail in a browser and approve the security alert.', 'dadsfam-email-smtp' ),
					__( 'Then use an App Password here, which Google trusts for this.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'credentials.gmail_app_password',
				'class' => 'credentials',
				'retry' => self::AFTER_FIX,
				'm'     => '/application-specific password|534-?5\.7\.9|invalidsecondfactor/',
				'title' => __( 'Gmail needs an App Password', 'dadsfam-email-smtp' ),
				'what'  => __( 'Google does not accept your normal password from a website. It wants a 16-letter App Password made for this.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Turn on 2-Step Verification for the Google account.', 'dadsfam-email-smtp' ),
					__( 'Create an App Password at myaccount.google.com/apppasswords.', 'dadsfam-email-smtp' ),
					__( 'Paste it into the password field in Settings (spaces do not matter).', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.gmail',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/gmail|google/',
				'inferred' => true,
				'title'    => __( 'Gmail needs an App Password', 'dadsfam-email-smtp' ),
				'what'     => __( 'Gmail turned the sign-in down. Nearly always that is because it wants an App Password, not your normal one.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'Turn on 2-Step Verification for the Google account.', 'dadsfam-email-smtp' ),
					__( 'Create an App Password at myaccount.google.com/apppasswords.', 'dadsfam-email-smtp' ),
					__( 'Paste it into the password field in Settings, and check the username is the full Gmail address.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'credentials.microsoft_smtp_off',
				'class' => 'credentials',
				'retry' => self::AFTER_FIX,
				'm'     => '/5\.7\.139|smtpclientauthentication is disabled|smtp auth(?:entication)? (?:is )?disabled|authenticated smtp (?:is )?disabled|security defaults|locked by your organi[sz]ation/',
				'title' => __( 'Microsoft 365 has SMTP sign-in switched off', 'dadsfam-email-smtp' ),
				'what'  => __( 'Microsoft blocks website sign-ins for this mailbox (Authenticated SMTP is off, or the organisation\'s security defaults stop it).', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'In the Microsoft 365 admin centre: Users → Active users → the mailbox → Mail → Manage email apps → tick Authenticated SMTP.', 'dadsfam-email-smtp' ),
					__( 'If security defaults are on, they block it for everyone. A sending provider (Brevo, SendGrid, Amazon SES) avoids this altogether.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'credentials.microsoft_basic_off',
				'class' => 'credentials',
				'retry' => self::AFTER_FIX,
				'm'     => '/basic auth(?:entication)? (?:is )?(?:disabled|deprecated|blocked|not supported)/',
				'title' => __( 'Microsoft has switched off password sign-in for this mailbox', 'dadsfam-email-smtp' ),
				'what'  => __( 'Microsoft is retiring password sign-in for mail apps, and it is already off here.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send through an email provider made for websites (Brevo, SendGrid, Amazon SES, Mailgun, Postmark) instead.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.microsoft',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/office365|outlook|microsoft|hotmail|live\.com/',
				'inferred' => true,
				'title'    => __( 'Microsoft turned the sign-in down', 'dadsfam-email-smtp' ),
				'what'     => __( 'Either the password is wrong, or Microsoft does not allow website sign-ins for this mailbox (Authenticated SMTP off, or two-step sign-in without an app password).', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'Check the username is the full mailbox address and re-type the password.', 'dadsfam-email-smtp' ),
					__( 'In the Microsoft 365 admin centre, switch on Authenticated SMTP for the mailbox.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.sendgrid',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/sendgrid/',
				'inferred' => true,
				'title'    => __( 'SendGrid wants the username "apikey"', 'dadsfam-email-smtp' ),
				'what'     => __( 'With SendGrid the username is always the word apikey, and the password is the API key itself (it starts with SG.).', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'Set the username to apikey (exactly that).', 'dadsfam-email-smtp' ),
					__( 'Paste the API key as the password. Create one in SendGrid under Settings → API Keys if needed.', 'dadsfam-email-smtp' ),
				),
				'action'   => 'username_apikey',
			),
			array(
				'id'       => 'credentials.ses',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => '/' . trim( $auth_fail, '/' ) . '|credential/',
				'h'        => '/amazonaws|\bses\b/',
				'inferred' => true,
				'title'    => __( 'Amazon SES needs its own SMTP login', 'dadsfam-email-smtp' ),
				'what'     => __( 'Amazon SES does not accept your AWS access keys or account password here. It wants SMTP credentials made for SES, in the same region as the host.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In the SES console, open SMTP settings and create SMTP credentials.', 'dadsfam-email-smtp' ),
					__( 'Check the host\'s region (email-smtp.REGION.amazonaws.com) matches where those credentials were made.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.mailgun',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/mailgun/',
				'inferred' => true,
				'title'    => __( 'Mailgun wants your domain\'s SMTP login', 'dadsfam-email-smtp' ),
				'what'     => __( 'The username is an address on your Mailgun domain (often postmaster@yourdomain) and the password is that SMTP user\'s password, not your account password.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In Mailgun: Sending → Domain settings → SMTP credentials. Reset the password if unsure.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.brevo',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/brevo|sendinblue/',
				'inferred' => true,
				'title'    => __( 'Brevo wants an SMTP key, not your password', 'dadsfam-email-smtp' ),
				'what'     => __( 'Brevo\'s username is your login email and the password is an SMTP key from your Brevo account.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In Brevo: SMTP & API → SMTP → Generate a new SMTP key, and paste it as the password.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.postmark',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/postmark/',
				'inferred' => true,
				'title'    => __( 'Postmark uses the Server API Token twice', 'dadsfam-email-smtp' ),
				'what'     => __( 'For Postmark, the username and the password are both your Server API Token.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In Postmark: your server → API Tokens. Paste the token into both fields.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.smtpsenpai',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/mailsenpai|smtpsenpai/',
				'inferred' => true,
				'title'    => __( 'SMTP Senpai wants its SMTP login, not the API key', 'dadsfam-email-smtp' ),
				'what'     => __( 'SMTP Senpai has a username and password just for SMTP. The API key (it starts with msp_) only works with its HTTP API, and is turned down here.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In your MailSenpai customer area, open the SMTP Senpai page and copy the SMTP username and SMTP password into Settings.', 'dadsfam-email-smtp' ),
					__( 'If you changed them there recently, paste the new ones here too.', 'dadsfam-email-smtp' ),
				),
				'action'   => 'settings',
			),
			array(
				'id'       => 'credentials.zoho',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/zoho/',
				'inferred' => true,
				'title'    => __( 'Zoho wants an application password', 'dadsfam-email-smtp' ),
				'what'     => __( 'With two-factor sign-in on, Zoho only accepts an application-specific password here.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In Zoho: My Account → Security → App Passwords. Create one and paste it here.', 'dadsfam-email-smtp' ),
					__( 'Check the host matches your account\'s region (smtp.zoho.com, .eu or .in).', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'credentials.yahoo',
				'class'    => 'credentials',
				'retry'    => self::AFTER_FIX,
				'm'        => $auth_fail,
				'h'        => '/yahoo|ymail|aol/',
				'inferred' => true,
				'title'    => __( 'Yahoo wants an app password', 'dadsfam-email-smtp' ),
				'what'     => __( 'Yahoo does not accept your normal password from a website.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In Yahoo: Account security → Generate app password. Paste it here.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'credentials.mechanism',
				'class'  => 'config',
				'retry'  => self::AFTER_FIX,
				'm'      => '/unrecognized authentication type|504 5\.7\.4|no supported authentication|authentication mechanism|5\.7\.11|auth not available|auth(?:entication)? not (?:supported|enabled)/',
				'title'  => __( 'The server does not accept this way of signing in', 'dadsfam-email-smtp' ),
				'what'   => __( 'Many servers only offer sign-in after the connection is encrypted.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Use TLS on 587 or SSL on 465. The Doctor checks which sign-in methods the server offers.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'credentials.required',
				'class'  => 'config',
				'retry'  => self::AFTER_FIX,
				'm'      => '/authentication required|530 5\.7\.(?:0|1)\b|5\.7\.57|client was not authenticated|sender not authenticated|smtp auth(?:entication)? required|you must authenticate|please authenticate|unauthenticated senders? not allowed/',
				'title'  => __( 'The mail server wants you to sign in', 'dadsfam-email-smtp' ),
				'what'   => __( 'Sending without signing in is not allowed on {host}: authentication is off, or the username is empty.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Tick "Enable SMTP authentication" in Settings and enter the username and password.', 'dadsfam-email-smtp' ),
				),
				'action' => 'settings',
			),
			array(
				'id'    => 'credentials.failed',
				'class' => 'credentials',
				'retry' => self::AFTER_FIX,
				'm'     => $auth_fail,
				'title' => __( 'The mail server turned the username or password down', 'dadsfam-email-smtp' ),
				'what'  => __( '{host} did not accept the sign-in for {username}.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Re-type the password (copy and paste can add a space at the end).', 'dadsfam-email-smtp' ),
					__( 'Check whether your provider wants an app password or an API key instead of your normal password.', 'dadsfam-email-smtp' ),
					__( 'Sign in to webmail with the same details to prove they work.', 'dadsfam-email-smtp' ),
				),
			),

			// ── From address ─────────────────────────────────────────────────
			array(
				'id'    => 'sender.sendgrid_identity',
				'class' => 'sender',
				'retry' => self::AFTER_FIX,
				'm'     => '/verified sender identity|from address does not match a verified/',
				'title' => __( 'SendGrid has not verified your From address', 'dadsfam-email-smtp' ),
				'what'  => __( 'SendGrid only sends from addresses or domains you have verified with it, and {from} is not one of them.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'In SendGrid: Settings → Sender Authentication. Verify the address or, better, the whole domain.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'sender.ses_unverified',
				'class' => 'sender',
				'retry' => self::AFTER_FIX,
				'm'     => '/email address is not verified|identities failed the check|not authori[sz]ed to send from|sending authori[sz]ation/',
				'title' => __( 'Amazon SES has not verified this address', 'dadsfam-email-smtp' ),
				'what'  => __( 'SES only sends from verified addresses or domains, and while your account is in the sandbox, only to verified recipients too.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'In SES: Verified identities → verify your domain (or {from}).', 'dadsfam-email-smtp' ),
					__( 'Ask for production access in the SES console so you can send to anybody.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'       => 'sender.smtpsenpai_domain',
				'class'    => 'sender',
				'retry'    => self::AFTER_FIX,
				'm'        => '/mail from command failed|from address failed|sender address rejected/',
				'h'        => '/mailsenpai|smtpsenpai/',
				'inferred' => true,
				'title'    => __( 'SMTP Senpai only sends from a verified domain', 'dadsfam-email-smtp' ),
				'what'     => __( 'SMTP Senpai turned {from} away. It sends only from a domain verified in your SMTP Senpai account, or one of its subdomains.', 'dadsfam-email-smtp' ),
				'steps'    => array(
					__( 'In your MailSenpai customer area, open Domains: publish the DNS records it shows for the domain of {from}, and wait for it to say the domain is verified.', 'dadsfam-email-smtp' ),
					__( 'Or set the From email in Settings to an address on a domain that is already verified there.', 'dadsfam-email-smtp' ),
				),
				'action'   => 'settings',
			),
			array(
				'id'     => 'sender.microsoft_send_as',
				'class'  => 'sender',
				'retry'  => self::AFTER_FIX,
				'm'      => '/sendasdenied|5\.2\.252|5\.7\.60|not allowed to send as|send ?as permission|cannot send as/',
				'title'  => __( 'Microsoft 365 will not send as {from}', 'dadsfam-email-smtp' ),
				'what'   => __( 'The mailbox you sign in with ({username}) has no permission to send as {from}.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Send from the mailbox you sign in with. The Doctor can switch the From address for you, with an Undo.', 'dadsfam-email-smtp' ),
					__( 'Or give {username} "Send as" permission on {from} in the Microsoft 365 admin centre.', 'dadsfam-email-smtp' ),
				),
				'action' => 'from_match',
			),
			array(
				'id'    => 'sender.unverified',
				'class' => 'sender',
				'retry' => self::AFTER_FIX,
				'm'     => '/sender signature not (?:defined|confirmed)|unverified (?:sender|domain)|sender (?:identity )?not (?:verified|valid)|sender not valid|domain not verified|not a verified (?:sender|domain)/',
				'title' => __( 'Your email provider has not verified the From address', 'dadsfam-email-smtp' ),
				'what'  => __( 'Providers only send from addresses or domains you have proved you own, and {from} is not verified yet.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'In your provider\'s dashboard, verify the address or the domain (usually by adding a DNS record).', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'sender.zoho_relay',
				'class'  => 'sender',
				'retry'  => self::AFTER_FIX,
				'm'      => '/relay|553/',
				'h'      => '/zoho/',
				'title'  => __( 'Zoho only sends from the address you sign in with', 'dadsfam-email-smtp' ),
				'what'   => __( 'Zoho refuses a From address that is not your account ({username}) or one of its aliases.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Set the From email to {username}. The Doctor can do it for you, with an Undo.', 'dadsfam-email-smtp' ),
				),
				'action' => 'from_match',
			),
			array(
				'id'     => 'sender.not_allowed',
				'class'  => 'sender',
				'retry'  => self::AFTER_FIX,
				'm'      => '/sender address rejected|not owned by (?:the )?user|sender (?:address )?(?:is )?not (?:allowed|authori[sz]ed|permitted)|mail from command failed.*5\.7\.1|553 5\.7\.1|mailbox name not allowed|from address .*(?:not|isn\'t) (?:allowed|authori[sz]ed)|sender verify failed|verification failed for|domain of sender address .* does not exist|5\.1\.7|5\.7\.1 .*sender|following from address failed/',
				'title'  => __( 'The mail server will not send from {from}', 'dadsfam-email-smtp' ),
				'what'   => __( 'Most mail servers only let you send from the account you sign in with ({username}), or from an address it has verified.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Send from {username}. The Doctor can switch the From address for you, with an Undo.', 'dadsfam-email-smtp' ),
					__( 'Or add {from} to the account as a verified alias at your provider.', 'dadsfam-email-smtp' ),
				),
				'action' => 'from_match',
			),
			array(
				'id'     => 'sender.relay_denied',
				'class'  => 'sender',
				'retry'  => self::AFTER_FIX,
				'm'      => '/relay(?:ing)? (?:access )?(?:denied|not permitted|disallowed|prohibited)|554 5\.7\.1 .*relay|unable to relay|we do not relay/',
				'title'  => __( 'The mail server will not pass this email on', 'dadsfam-email-smtp' ),
				'what'   => __( '"Relay denied" means the server does not accept you as one of its senders: not signed in, or sending as an address it does not handle.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Make sure SMTP authentication is on with the right username.', 'dadsfam-email-smtp' ),
					__( 'Send from the account you sign in with ({username}).', 'dadsfam-email-smtp' ),
				),
				'action' => 'from_match',
			),
			array(
				'id'    => 'sender.temporary',
				'class' => 'limits',
				'retry' => self::LATER,
				'm'     => '/(?:mail from command failed|following from address failed).*(?:\b4\d\d\b|\b4\.\d\.\d)/',
				'title' => __( 'Your mail server asked to try again later', 'dadsfam-email-smtp' ),
				'what'  => __( 'It turned the email away for now, not for good: it was busy, was slowing down how fast you send, or was checking you. Nothing is wrong with the email or your settings.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send it again in a few minutes from the email log.', 'dadsfam-email-smtp' ),
					__( 'If it keeps happening, your provider is limiting how much you send: ask them what the limit is.', 'dadsfam-email-smtp' ),
				),
			),

			// ── Recipient ────────────────────────────────────────────────────
			array(
				'id'    => 'recipient.provider_suppressed',
				'class' => 'recipient',
				'retry' => self::NEVER,
				'm'     => '/inactive recipient|on (?:the|your|a) suppression list|has (?:previously )?(?:hard[- ]?)?bounced|marked (?:as )?(?:inactive|spam)|unsubscribed recipient|recipient is suppressed/',
				'title' => __( 'Your email provider will not send to this address any more', 'dadsfam-email-smtp' ),
				'what'  => __( '{to} bounced or complained before, so your provider now blocks it to protect your sending reputation.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Confirm the address with the person. If it is right now, remove it from the suppression list in your provider\'s dashboard.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'recipient.unknown',
				'class'  => 'recipient',
				'retry'  => self::NEVER,
				'm'      => '/5\.1\.1|5\.1\.0|5\.1\.6|user unknown|no such user|unknown user|unknown recipient|user (?:does not|doesn\'t) exist|mailbox (?:does not|doesn\'t) exist|address (?:does not|doesn\'t) exist|recipient (?:address )?rejected|mailbox unavailable|invalid (?:recipient|mailbox)|address not found|unrouteable address|undeliverable address|no mailbox here|no such (?:mailbox|recipient|address)|account does not exist|not a valid mailbox|recipient not found/',
				'title'  => __( 'That email address does not exist', 'dadsfam-email-smtp' ),
				'what'   => __( '{to} is not a real mailbox at its provider. Usually a typing mistake, or an old address.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Check the address with the person and correct it where it was typed.', 'dadsfam-email-smtp' ),
					__( 'Sending to it again will fail the same way, and repeated bounces hurt how other providers see your email.', 'dadsfam-email-smtp' ),
				),
				'action' => 'suppress',
			),
			array(
				'id'     => 'recipient.domain',
				'class'  => 'recipient',
				'retry'  => self::NEVER,
				'm'      => '/5\.1\.2|5\.4\.4|host or domain name not found|domain (?:not found|does not exist|doesn\'t exist)|no mx|null mx|5\.7\.27|bad destination system|unable to route|unrouteable domain|no valid mx|domain has no (?:mx|mail)/',
				'title'  => __( 'The address\'s domain cannot receive email', 'dadsfam-email-smtp' ),
				'what'   => __( '{domain} has no mail service. Very often a typing mistake, such as gmial.com for gmail.com.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Check the part after the @ with the person.', 'dadsfam-email-smtp' ),
				),
				'action' => 'typo',
			),
			array(
				'id'    => 'recipient.disabled',
				'class' => 'recipient',
				'retry' => self::NEVER,
				'm'     => '/5\.2\.1|mailbox (?:is )?disabled|account (?:is |has been )?(?:disabled|inactive|deactivated)|mailbox (?:is )?(?:inactive|suspended)|recipient (?:is )?inactive/',
				'title' => __( 'That mailbox is switched off', 'dadsfam-email-smtp' ),
				'what'  => __( '{to} exists but no longer accepts email.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask the person for an address they still use.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'recipient.full',
				'class' => 'recipient',
				'retry' => self::LATER,
				'm'     => '/5\.2\.2|4\.2\.2|mailbox (?:is )?full|over (?:its )?quota|quota exceeded|exceeded (?:the |their |his |her )?(?:storage|quota)|insufficient (?:system )?storage|mailbox size limit/',
				'title' => __( 'The recipient\'s mailbox is full', 'dadsfam-email-smtp' ),
				'what'  => __( '{to} has run out of space, so it cannot accept anything until they clear some out.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Try again later, or contact the person another way.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'recipient.greylisted',
				'class' => 'recipient',
				'retry' => self::LATER,
				'm'     => '/greylist|graylist|451 4\.7\.1|temporarily (?:deferred|rejected)|please try again later|try again in \d+|4\.7\.1 .*try/',
				'title' => __( 'The receiving server asked to try again later', 'dadsfam-email-smtp' ),
				'what'  => __( 'Some mail servers turn a new sender away once, on purpose, and accept the same email a few minutes later.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send it again in a few minutes. It normally goes through on the second try.', 'dadsfam-email-smtp' ),
				),
			),

			// ── Spam filters and reputation ──────────────────────────────────
			array(
				'id'     => 'reputation.authentication',
				'class'  => 'reputation',
				'retry'  => self::AFTER_FIX,
				'm'      => '/5\.7\.26|5\.7\.23|5\.7\.509|dmarc|unauthenticated (?:email|mail|message)|spf (?:check )?fail|failed spf|dkim (?:check )?fail|not (?:pass|passing) (?:authentication|dmarc)|does not pass|sender authentication|authentication results/',
				'title'  => __( 'Your domain\'s anti-forgery records did not check out', 'dadsfam-email-smtp' ),
				'what'   => __( 'The receiver checked SPF, DKIM and DMARC for your domain, and they did not prove the email was really from you.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Run the Doctor: it reads your SPF, DKIM and DMARC and tells you the exact record to add.', 'dadsfam-email-smtp' ),
				),
				'action' => 'dns',
			),
			array(
				'id'    => 'reputation.reverse_dns',
				'class' => 'reputation',
				'retry' => self::AFTER_FIX,
				'm'     => '/5\.7\.25|reverse dns|ptr record|\brdns\b|reverse (?:lookup|mapping)/',
				'title' => __( 'The sending server has no reverse DNS', 'dadsfam-email-smtp' ),
				'what'  => __( 'The receiver could not match the sending IP back to a name. That is set on the sending server, not on your website.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask your host to set reverse DNS (PTR) for the server, or send through an email provider.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'reputation.helo',
				'class' => 'reputation',
				'retry' => self::AFTER_FIX,
				'm'     => '/invalid helo|helo .*(?:rejected|invalid|not allowed)|bad helo|helo name/',
				'title' => __( 'The mail server did not like how your site introduced itself', 'dadsfam-email-smtp' ),
				'what'  => __( 'Mail servers check the name a sender greets them with (HELO). Yours did not look right to {host}.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Ask your host to give the server a proper host name.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'     => 'reputation.spam',
				'class'  => 'reputation',
				'retry'  => self::AFTER_FIX,
				'm'      => '/spam|junk|unsolicited|policy reasons|5\.7\.9 message not accepted|content (?:rejected|filter)|suspicious|potential security issue|message (?:was )?(?:rejected|blocked) (?:due to|because|for)|5\.7\.1 .*(?:message|content)|virus|malware/',
				'title'  => __( 'The receiving server thought it looked like spam', 'dadsfam-email-smtp' ),
				'what'   => __( 'Its filters did not trust this email: the content, a link in it, or how your domain is set up.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Run the Doctor to check SPF, DKIM and DMARC.', 'dadsfam-email-smtp' ),
					__( 'Avoid link shorteners, all-capitals subjects and attachments people did not expect.', 'dadsfam-email-smtp' ),
				),
				'action' => 'dns',
			),

			// ── Message content ──────────────────────────────────────────────
			array(
				'id'    => 'content.too_big',
				'class' => 'content',
				'retry' => self::NEVER,
				'm'     => '/5\.3\.4|5\.2\.3|message (?:size|too (?:big|large))|exceeds? (?:the )?(?:size|maximum (?:message )?size)|size limit|too long/',
				'title' => __( 'The email was too big', 'dadsfam-email-smtp' ),
				'what'  => __( 'Almost always an attachment. Most servers stop at 10 to 25 MB.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send a link to the file instead of attaching it.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'content.attachment',
				'class' => 'content',
				'retry' => self::NEVER,
				'm'     => '/attachment .*(?:blocked|not allowed|rejected)|blocked .*(?:file|attachment) type|executable|5\.7\.0 .*security/',
				'title' => __( 'An attachment was blocked', 'dadsfam-email-smtp' ),
				'what'  => __( 'Some file types (.exe, .zip with programs inside, some macros) are refused outright.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Send a link to the file instead.', 'dadsfam-email-smtp' ),
				),
			),
			array(
				'id'    => 'content.format',
				'class' => 'content',
				'retry' => self::NEVER,
				'm'     => '/\b555\b|5\.5\.2|5\.6\.0|syntax error|line too long|bare lf|malformed|invalid (?:header|message)/',
				'title' => __( 'The mail server did not accept how the email was put together', 'dadsfam-email-smtp' ),
				'what'  => __( 'Usually a plugin building its own headers incorrectly.', 'dadsfam-email-smtp' ),
				'steps' => array(
					__( 'Look at which plugin sends this email (shown in the log) and check for an update to it.', 'dadsfam-email-smtp' ),
				),
			),

			// ── Generic connection / protocol ────────────────────────────────
			array(
				'id'     => 'config.greeting',
				'class'  => 'config',
				'retry'  => self::AFTER_FIX,
				'm'      => '/ehlo command failed|helo command failed|did not (?:get|receive) (?:a )?(?:valid )?(?:smtp )?greeting|unexpected (?:greeting|response)|not an smtp server/',
				'title'  => __( 'The server on port {port} did not answer like a mail server', 'dadsfam-email-smtp' ),
				'what'   => __( 'Something answered, but not in the language mail servers speak. Usually the wrong port.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Use 587 (TLS) or 465 (SSL). The Doctor tries them for you.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'config.connect',
				'class'  => 'network',
				'retry'  => self::AFTER_FIX,
				'm'      => '/could not connect to smtp host|smtp connect\(\) failed|failed to connect to server|connection failed/',
				'title'  => __( 'Your server could not connect to {host}', 'dadsfam-email-smtp' ),
				'what'   => __( 'The connection to {host} on port {port} ({enc}) did not work. A blocked port, the wrong encryption or a wrong host are the usual causes.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Run the Doctor: it tries the usual ports and encryption, and switches to the one that signs in.', 'dadsfam-email-smtp' ),
				),
				'action' => 'connection',
			),
			array(
				'id'     => 'config.data_refused',
				'class'  => 'reputation',
				'retry'  => self::AFTER_FIX,
				'm'      => '/data not accepted|data (?:end )?command failed/',
				'title'  => __( 'The mail server read the email and refused it', 'dadsfam-email-smtp' ),
				'what'   => __( 'Sign-in and addresses were fine; the server turned the message itself down. Its filters, the From address or your domain\'s records are the usual reasons.', 'dadsfam-email-smtp' ),
				'steps'  => array(
					__( 'Run the Doctor to check the From address and your SPF, DKIM and DMARC.', 'dadsfam-email-smtp' ),
				),
				'action' => 'doctor',
			),
		);

		/**
		 * Filters the Error Reader's rules, so a rule for another provider
		 * can be added. Rules are tried in order; the first that fits wins.
		 *
		 * @since 2.2.0
		 *
		 * @param array $rules Rules (see rules() for the keys).
		 */
		self::$rules = (array) apply_filters( 'dfsmtp_brain_error_rules', $rules );
		return self::$rules;
	}
}
