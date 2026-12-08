<?php
/**
 * DFSMTP_Mailer — the SMTP send pipeline.
 *
 * Responsibilities:
 *  - Configure PHPMailer from the saved settings on every outgoing email.
 *  - Force the From / From Name / Return-Path so no server default leaks out.
 *  - Log every send attempt.
 *  - Provide staging safeguards (blocking mode, suppression list).
 *  - Expose extension points so add-ons can layer extra behaviour on top.
 *
 * The connection tests show the real server conversation. Since 2.3.1 they
 * hold it through DFSMTP_Brain_Probe, which checks the certificate and the
 * host name exactly as a real send does and never signs in over a connection
 * that should be encrypted but is not.
 *
 * PHPMailer exposes StudlyCaps properties ($m->Host, $m->SMTPAuth). Those are
 * its public API and cannot be renamed.
 *
 * phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DFSMTP_Mailer {

	private static ?DFSMTP_Mailer $instance = null;

	/**
	 * Pre-configured SMTP providers.
	 */
	public static array $providers = array(
		'smtp'       => array(
			'label' => '⚙️ Custom SMTP',
			'host'  => '',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'gmail'      => array(
			'label' => '📧 Gmail',
			'host'  => 'smtp.gmail.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'outlook'    => array(
			'label' => '📨 Outlook / Office 365',
			'host'  => 'smtp.office365.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'sendgrid'   => array(
			'label' => '⚡ SendGrid',
			'host'  => 'smtp.sendgrid.net',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'mailgun'    => array(
			'label' => '📮 Mailgun',
			'host'  => 'smtp.mailgun.org',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'ses'        => array(
			'label' => '🌐 Amazon SES',
			'host'  => 'email-smtp.us-east-1.amazonaws.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'brevo'      => array(
			'label' => '🟢 Brevo (Sendinblue)',
			'host'  => 'smtp-relay.brevo.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'postmark'   => array(
			'label' => '📬 Postmark',
			'host'  => 'smtp.postmarkapp.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'sparkpost'  => array(
			'label' => '✨ SparkPost',
			'host'  => 'smtp.sparkpostmail.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		// SMTP Senpai (2.3.1): STARTTLS on 587, or 2525 where a host blocks 587.
		'smtpsenpai' => array(
			'label' => '🥋 SMTP Senpai',
			'host'  => 'relay.mailsenpai.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'zoho'       => array(
			'label' => '🔷 Zoho Mail',
			'host'  => 'smtp.zoho.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'yahoo'      => array(
			'label' => '💜 Yahoo Mail',
			'host'  => 'smtp.mail.yahoo.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'hostinger'  => array(
			'label' => '🏠 Hostinger',
			'host'  => 'smtp.hostinger.com',
			'port'  => 587,
			'enc'   => 'tls',
		),
		'cpanel'     => array(
			'label' => '🖥️ cPanel / Generic',
			'host'  => '',
			'port'  => 465,
			'enc'   => 'ssl',
		),
	);

	private ?array $settings_cache = null;
	private bool $is_wc_email      = false;
	private array $pending_mail    = array();

	/**
	 * The WooCommerce email id (e.g. 'customer_completed_order') reported by
	 * WooCommerce itself for the email currently being built. Empty when the
	 * outgoing email is not a WooCommerce email.
	 */
	private string $wc_email_id = '';

	/**
	 * True while the plugin itself is sending (resend, retry, failover, alert).
	 * Add-ons must check this before re-processing an email, otherwise they
	 * can create send loops.
	 */
	private bool $internal_send = false;

	/**
	 * Re-entrancy guard for the delivery-failure alert.
	 *
	 * Without this, a failing SMTP server causes: send fails -> wp_mail_failed
	 * -> alert email -> that also fails -> wp_mail_failed -> alert email ...
	 * an unbounded loop that exhausts PHP memory and hammers the mail server.
	 */
	private bool $sending_alert = false;

	/**
	 * Log row being resent (a PRO retry or failover, or Resend in the log),
	 * while that resend is in flight.
	 *
	 * Its outcome is written to this row instead of a new one, and it sends no
	 * second failure alert: the admin was already told about this email once.
	 */
	private int $retry_of = 0;

	/**
	 * What the mail server said during the current email (its last few
	 * replies). PHPMailer drops the server's words when a sign-in fails: it
	 * says QUIT straight after, which clears them. Keeping the replies is
	 * what lets the log say "535 5.7.8 Username and Password not accepted"
	 * instead of only "Could not authenticate." (2.2.0).
	 *
	 * @var string[]
	 */
	private array $server_lines = array();

	/**
	 * Kind and source for the next email, set by this plugin (and add-ons)
	 * before sending their own: 'test', 'alert', 'letter', or a resent
	 * email's original kind.
	 */
	private string $next_kind   = '';
	private string $next_source = '';

	/**
	 * WordPress's own email functions, and the kind of email each sends.
	 * Class::method for methods.
	 */
	const CORE_KINDS = array(
		'retrieve_password'                             => 'wp:password_reset',
		'wp_new_user_notification'                      => 'wp:new_user',
		'wp_send_new_user_notifications'                => 'wp:new_user',
		'wp_password_change_notification'               => 'wp:admin',
		'wp_notify_postauthor'                          => 'wp:comment',
		'wp_notify_moderator'                           => 'wp:comment',
		'WP_Automatic_Updater::send_email'              => 'wp:updates',
		'WP_Automatic_Updater::send_plugin_theme_email' => 'wp:updates',
		'WP_Automatic_Updater::send_debug_email'        => 'wp:updates',
		'WP_Recovery_Mode_Email_Service::send_recovery_mode_email' => 'wp:recovery',
		'wp_send_user_request'                          => 'wp:privacy',
		'_wp_privacy_send_request_confirmation_notification' => 'wp:privacy',
		'wp_privacy_send_personal_data_export_email'    => 'wp:privacy',
		'_wp_privacy_send_erasure_fulfillment_notification' => 'wp:privacy',
		'wp_site_admin_email_change_notification'       => 'wp:admin',
		'update_option_new_admin_email'                 => 'wp:admin',
		'send_confirmation_on_profile_email'            => 'wp:admin',
		'wp_update_user'                                => 'wp:admin',
	);

	/** Plugins whose emails are form submissions. */
	const FORM_PLUGINS = array( 'contact-form-7', 'wpforms', 'wpforms-lite', 'gravityforms', 'ninja-forms', 'formidable', 'fluentform', 'forminator', 'everest-forms', 'happyforms', 'caldera-forms', 'ws-form', 'weforms', 'quform', 'contact-form-plugin', 'elementor-pro', 'kadence-blocks', 'kadence-blocks-pro', 'metform', 'otter-blocks', 'jetpack', 'jetpack-forms', 'formidable-pro', 'wpforms-pro' );

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {
		// Priority 9999 — after WooCommerce (10) and every other mail plugin.
		add_action( 'phpmailer_init', array( $this, 'configure_mailer' ), 9999 );

		add_filter( 'wp_mail_from', array( $this, 'filter_from_email' ), 9999 );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_from_name' ), 9999 );
		add_filter( 'woocommerce_email_from_address', array( $this, 'filter_from_email' ), 9999 );
		add_filter( 'woocommerce_email_from_name', array( $this, 'filter_from_name' ), 9999 );

		// WooCommerce renders its email body (firing woocommerce_email_header)
		// before calling wp_mail, so we flag on the header and consume the flag
		// in before_send() so it applies to exactly one outgoing email.
		add_action( 'woocommerce_email_header', array( $this, 'mark_wc_email_start' ), 1, 2 );
		// Plain-text WooCommerce emails never fire that header: WC_Email::send()
		// hands every email, HTML or plain, through this filter just before
		// it calls wp_mail() (2.3.0).
		add_filter( 'woocommerce_mail_callback_params', array( $this, 'mark_wc_email_params' ), 1, 2 );

		add_filter( 'pre_wp_mail', array( $this, 'maybe_block_send' ), 10, 2 );
		add_filter( 'wp_mail', array( $this, 'before_send' ), 10, 1 );

		add_action( 'wp_mail_succeeded', array( $this, 'on_succeeded' ) );
		add_action( 'wp_mail_failed', array( $this, 'on_failed' ) );

		// AJAX.
		add_action( 'wp_ajax_dfsmtp_send_test', array( $this, 'ajax_send_test' ) );
		add_action( 'wp_ajax_dfsmtp_test_connect', array( $this, 'ajax_test_connect' ) );
		add_action( 'wp_ajax_dfsmtp_resend_email', array( $this, 'ajax_resend_email' ) );
		add_action( 'wp_ajax_dfsmtp_test_wc_email', array( $this, 'ajax_test_wc_email' ) );
	}

	// ── Settings ─────────────────────────────────────────────────────────────
	public function get_settings(): array {
		if ( null === $this->settings_cache ) {
			$this->settings_cache = get_option( 'dfsmtp_settings', array() );
		}
		return $this->settings_cache;
	}

	public function flush_settings_cache(): void {
		$this->settings_cache = null;
	}

	/**
	 * Whether the plugin (or an add-on) is currently performing its own send.
	 */
	public function is_internal_send(): bool {
		return $this->internal_send;
	}

	/**
	 * Add-ons wrap their own wp_mail() calls in this so the pipeline knows the
	 * send is internal and must not be re-processed.
	 */
	public function set_internal_send( bool $state ): void {
		$this->internal_send = $state;
	}

	/**
	 * Mark the start of a resend of an existing log row.
	 *
	 * @param int $log_id Row being resent.
	 */
	public function begin_retry( int $log_id ): void {
		$this->retry_of = max( 0, $log_id );
	}

	/**
	 * Mark the end of a resend.
	 */
	public function end_retry(): void {
		$this->retry_of = 0;
	}

	/**
	 * Whether an email can never be delivered as it stands, however often it
	 * is retried: it has no valid recipient, or the mailer refused the address.
	 *
	 * @param string $to    Recipient(s) as logged.
	 * @param string $error Error message from the mailer.
	 * @return bool
	 */
	public static function is_permanent_failure( string $to, string $error = '' ): bool {
		$has_valid = false;
		foreach ( explode( ',', $to ) as $part ) {
			$part    = trim( $part );
			$address = preg_match( '/<([^>]+)>/', $part, $m ) ? trim( $m[1] ) : $part;
			if ( '' !== $address && is_email( $address ) ) {
				$has_valid = true;
				break;
			}
		}
		if ( ! $has_valid ) {
			return true;
		}
		// PHPMailer's own wording when it refuses a recipient outright.
		return false !== stripos( $error, 'at least one recipient' ) || 0 === stripos( $error, 'Invalid address' );
	}

	public function get_pending_mail(): array {
		return $this->pending_mail;
	}

	// ── PHPMailer configuration ──────────────────────────────────────────────
	public function configure_mailer( $m ): void {
		$s = $this->get_settings();

		// The mail server conversation starts after this: time it for the Brain.
		$this->pending_mail['_t0'] = microtime( true );

		/**
		 * Allow an add-on to configure the mailer instead (e.g. smart routing).
		 * Return true to signal it has been fully handled.
		 *
		 * @param bool  $handled
		 * @param mixed $m        PHPMailer instance.
		 * @param array $s        Saved settings.
		 */
		$handled = apply_filters( 'dfsmtp_configure_mailer', false, $m, $s );
		if ( true === $handled ) {
			$this->apply_common_headers( $m, $s );
			do_action( 'dfsmtp_after_configure_mailer', $m, $s );
			$this->note_reply_to( $m );
			$this->listen( $m );
			return;
		}

		if ( empty( $s['host'] ) ) {
			$this->note_reply_to( $m );
			return; // Not configured yet — leave WordPress to its default.
		}

		self::apply_settings_to_mailer( $m, $s );
		$this->apply_common_headers( $m, $s );

		/**
		 * Fires after the mailer has been configured. Add-ons use this for
		 * things like a global BCC address.
		 */
		do_action( 'dfsmtp_after_configure_mailer', $m, $s );

		$this->note_reply_to( $m );
		$this->listen( $m );
	}

	/**
	 * Keep the mail server's replies for this email, unless something else
	 * is already reading PHPMailer's conversation.
	 *
	 * Only the server's side is kept. At this level PHPMailer hides the
	 * sign-in itself, and nothing is printed.
	 *
	 * @param mixed $m PHPMailer instance.
	 */
	private function listen( $m ): void {
		if ( ! is_object( $m ) || 'smtp' !== ( $m->Mailer ?? '' ) || ! empty( $m->SMTPDebug ) ) {
			return;
		}
		$m->SMTPDebug   = 2;
		$m->Debugoutput = array( $this, 'hear' );
	}

	/**
	 * PHPMailer's conversation, one line at a time (see listen()).
	 *
	 * @param string $line  Line.
	 * @param int    $level Debug level.
	 */
	public function hear( $line, $level = 0 ): void {
		unset( $level );
		$line = trim( (string) $line );
		if ( 0 === strpos( $line, 'SERVER -> CLIENT:' ) ) {
			$line = trim( substr( $line, 17 ) );
		} elseif ( 0 !== strpos( $line, 'SMTP ERROR:' ) ) {
			return;
		}
		if ( '' === $line ) {
			return;
		}
		$this->server_lines[] = mb_substr( $line, 0, 300 );
		if ( count( $this->server_lines ) > 12 ) {
			array_shift( $this->server_lines );
		}
	}

	/**
	 * Reply-To and Return-Path apply regardless of which SMTP account was
	 * selected, so they live outside apply_settings_to_mailer().
	 *
	 * The Reply-To setting is a default, not an override. By the time this
	 * runs, WordPress has already put the email's own Reply-To on it, and
	 * PHPMailer's addReplyTo() adds to that list rather than replacing it.
	 * Adding the setting as well sent every reply to both addresses, so a
	 * contact form's "reply to the visitor" copied the site owner into a
	 * private conversation. The setting now only fills in for an email that
	 * has no Reply-To of its own.
	 *
	 * @param mixed $m PHPMailer instance.
	 * @param array $s Saved settings.
	 */
	private function apply_common_headers( $m, array $s ): void {
		if ( ! self::has_reply_to( $m ) ) {
			// A resend keeps the Reply-To the email first went out with.
			$addresses = self::split_addresses( $this->resend_reply_to() );
			if ( empty( $addresses ) && ! empty( $s['reply_to'] ) ) {
				$addresses = array( array( (string) $s['reply_to'], '' ) );
			}
			foreach ( $addresses as $address ) {
				try {
					$m->addReplyTo( $address[0], $address[1] );
				} catch ( \Exception $e ) {
					unset( $e ); // Invalid Reply-To: skip the header, still send the email.
				}
			}
		}
		if ( ! empty( $s['return_path'] ) ) {
			$m->Sender = $s['return_path'];
		}
	}

	/**
	 * Whether the email already carries a Reply-To of its own.
	 *
	 * PHPMailer holds an address with an international domain name (such as
	 * a@münchen.de) in a queue until the moment it sends, so it is not in
	 * getReplyToAddresses() yet. Both are checked, or such an address would
	 * still get the setting added on top of it.
	 *
	 * @param mixed $m PHPMailer instance.
	 * @return bool
	 */
	private static function has_reply_to( $m ): bool {
		return array() !== self::reply_to_addresses( $m );
	}

	/**
	 * Every Reply-To address on the email, as [ address, name ] pairs,
	 * including any still waiting in PHPMailer's international-domain queue.
	 *
	 * @param mixed $m PHPMailer instance.
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function reply_to_addresses( $m ): array {
		$out = array();
		if ( is_object( $m ) && method_exists( $m, 'getReplyToAddresses' ) ) {
			foreach ( (array) $m->getReplyToAddresses() as $pair ) {
				if ( is_array( $pair ) && ! empty( $pair[0] ) ) {
					$out[] = array( (string) $pair[0], (string) ( $pair[1] ?? '' ) );
				}
			}
		}
		if ( is_object( $m ) ) {
			// The queue is protected, so it is read from the class's own scope.
			$queued = \Closure::bind(
				static function ( $mailer ): array {
					return ( property_exists( $mailer, 'ReplyToQueue' ) && is_array( $mailer->ReplyToQueue ) ) ? $mailer->ReplyToQueue : array();
				},
				null,
				get_class( $m )
			);
			if ( $queued ) {
				// Queue entries are [ kind, address, name ].
				foreach ( (array) $queued( $m ) as $params ) {
					if ( is_array( $params ) && ! empty( $params[1] ) ) {
						$out[] = array( (string) $params[1], (string) ( $params[2] ?? '' ) );
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Remember the Reply-To the email is actually going out with, so the log
	 * records the truth rather than the setting.
	 *
	 * @param mixed $m PHPMailer instance.
	 */
	private function note_reply_to( $m ): void {
		$this->pending_mail['_reply_to'] = self::format_addresses( self::reply_to_addresses( $m ) );
	}

	/**
	 * The Reply-To recorded for the log row being resent, if a resend is in
	 * flight.
	 *
	 * @return string
	 */
	private function resend_reply_to(): string {
		if ( $this->retry_of <= 0 ) {
			return '';
		}
		$row = DFSMTP_Logger::instance()->get_log( $this->retry_of );
		return ( $row && ! empty( $row->reply_to ) ) ? (string) $row->reply_to : '';
	}

	/**
	 * The Reply-To to write to the log for the email being processed.
	 *
	 * Normally this is what the mailer actually used. When the send stopped
	 * before the mailer was set up (blocked, suppressed, or refused by
	 * WordPress itself), it is the Reply-To the email asked for, or failing
	 * that the default that would have been applied.
	 *
	 * @param array $mail wp_mail() arguments as captured in before_send().
	 * @param array $s    Saved settings.
	 * @return string
	 */
	private static function logged_reply_to( array $mail, array $s ): string {
		if ( isset( $mail['_reply_to'] ) ) {
			return (string) $mail['_reply_to'];
		}
		$own = self::reply_to_from_headers( $mail['headers'] ?? '' );
		return '' !== $own ? $own : (string) ( $s['reply_to'] ?? '' );
	}

	/**
	 * Read the Reply-To out of wp_mail() headers, as a string or an array.
	 *
	 * @param mixed $headers Headers as passed to wp_mail().
	 * @return string Comma-separated addresses, or '' when there is none.
	 */
	public static function reply_to_from_headers( $headers ): string {
		if ( empty( $headers ) ) {
			return '';
		}
		$lines = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$found = array();
		foreach ( $lines as $line ) {
			if ( ! is_string( $line ) || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $name, $content ) = explode( ':', $line, 2 );
			if ( 'reply-to' === strtolower( trim( $name ) ) && '' !== trim( $content ) ) {
				$found = array_merge( $found, self::split_addresses( $content ) );
			}
		}
		return self::format_addresses( $found );
	}

	/**
	 * Split an address list ("Ann <a@x.com>, b@y.com") into [ address, name ]
	 * pairs. Anything that is not an email address is dropped.
	 *
	 * @param string $addresses Address list.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function split_addresses( string $addresses ): array {
		$out = array();
		foreach ( explode( ',', $addresses ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			$name    = '';
			$address = $part;
			if ( preg_match( '/^(.*)<([^>]+)>\s*$/', $part, $m ) ) {
				$name    = trim( trim( $m[1] ), " \t\"'" );
				$address = trim( $m[2] );
			}
			if ( false !== strpos( $address, '@' ) && ! preg_match( '/[\s<>"]/', $address ) ) {
				$out[] = array( $address, $name );
			}
		}
		return $out;
	}

	/**
	 * Write [ address, name ] pairs back as one readable list. Characters that
	 * would break the list apart again are taken out of the names.
	 *
	 * @param array $pairs Address pairs.
	 * @return string
	 */
	private static function format_addresses( array $pairs ): string {
		$seen = array();
		$out  = array();
		foreach ( $pairs as $pair ) {
			$address = trim( (string) ( $pair[0] ?? '' ) );
			$key     = strtolower( $address );
			if ( '' === $address || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$name         = trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( ',', '"', '<', '>', ';' ), ' ', (string) ( $pair[1] ?? '' ) ) ) );
			$out[]        = '' !== $name ? $name . ' <' . $address . '>' : $address;
		}
		return implode( ', ', $out );
	}

	/**
	 * Apply a connection config array to a PHPMailer instance.
	 * Public + static so add-ons can reuse it for routed or backup accounts.
	 *
	 * @param mixed $m PHPMailer instance.
	 * @param array $s Connection config.
	 */
	public static function apply_settings_to_mailer( $m, array $s ): void {
		$m->isSMTP();
		$m->Host       = $s['host'] ?? '';
		$m->Port       = (int) ( $s['port'] ?? 587 );
		$m->SMTPSecure = $s['encryption'] ?? 'tls';
		$m->SMTPAuth   = ! empty( $s['auth'] );

		if ( $m->SMTPAuth ) {
			$m->Username = $s['username'] ?? '';
			$m->Password = DFSMTP_Encryption::decrypt( $s['password'] ?? '' );
		}

		$m->Timeout   = 30;
		$m->CharSet   = 'UTF-8';
		$m->SMTPDebug = 0;

		// Always override From so neither the server default nor another
		// plugin can leak an unauthenticated sender address.
		$from_email = ! empty( $s['from_email'] ) ? $s['from_email'] : get_option( 'admin_email' );
		$from_name  = ! empty( $s['from_name'] ) ? $s['from_name'] : get_bloginfo( 'name' );

		try {
			$m->setFrom( $from_email, $from_name, false );
		} catch ( \Exception $e ) {
			unset( $e ); // Invalid address: WordPress falls back to its own default.
		}

		// Envelope sender. Without this, some hosts expose the cPanel system
		// address as the visible "sent from" in certain mail clients.
		$m->Sender = $from_email;
	}

	public static function get_provider_preset( string $p ): array {
		return self::$providers[ $p ] ?? self::$providers['smtp'];
	}

	/**
	 * Every provider preset, keyed by provider slug.
	 *
	 * Exposed so the operations layer (used by WP-CLI and the AI Abilities
	 * interface) can list the providers a site can pick from without having to
	 * duplicate the table.
	 *
	 * @return array<string,array>
	 */
	public static function all_providers(): array {
		return self::$providers;
	}

	/**
	 * Send a diagnostic test email and capture the SMTP conversation.
	 *
	 * This is the single send path shared by the admin "Send Test" button and
	 * the AI Abilities interface, so both behave identically. It performs no
	 * capability or nonce checks of its own — the caller is responsible for
	 * those (the AJAX handler checks the nonce; the ability checks the cap).
	 *
	 * @param string $to Recipient. Falls back to the admin email when empty.
	 * @return array{ok:bool,message:string,to:string,debug:string[]}
	 */
	public function send_test_email( string $to = '' ): array {
		$to = sanitize_email( $to );
		if ( ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return array(
				'ok'      => false,
				'message' => 'No valid recipient address is available.',
				'to'      => '',
				'debug'   => array(),
			);
		}

		$site    = get_bloginfo( 'name' );
		$subject = sprintf( '[DadsFam SMTP Test] Configuration check — %s', $site );
		$body    = $this->build_test_email( $site, $to );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$GLOBALS['dfsmtp_debug_log'] = array();

		// Priority 10000 — after configure_mailer (9999), so SMTPDebug = 0
		// does not overwrite the debug level we want here.
		$debug_hook = function ( $m ) {
			$m->SMTPDebug   = 2;
			$m->Debugoutput = function ( $str ) {
				$this->hear( (string) $str );
				$line = esc_html( trim( (string) $str ) );
				if ( '' !== $line ) {
					$GLOBALS['dfsmtp_debug_log'][] = $line;
				}
			};
		};
		add_action( 'phpmailer_init', $debug_hook, 10000 );

		// What the mail server actually said, when it fails (2.2.0).
		$error   = '';
		$catcher = static function ( $wp_error ) use ( &$error ) {
			if ( is_wp_error( $wp_error ) ) {
				$error = self::full_error( $wp_error->get_error_message() );
			}
		};
		add_action( 'wp_mail_failed', $catcher, 5 );

		$this->tag_next( 'test' );
		$result = wp_mail( $to, $subject, $body, $headers );

		remove_action( 'phpmailer_init', $debug_hook, 10000 );
		remove_action( 'wp_mail_failed', $catcher, 5 );

		$debug = $GLOBALS['dfsmtp_debug_log'] ?? array();

		return array(
			'ok'      => (bool) $result,
			'message' => $result
				? sprintf( 'Test email sent to %s.', $to )
				: ( '' !== $error ? sprintf( 'Test email failed: %s', $error ) : 'Test email failed. Check your SMTP credentials.' ),
			'to'      => $to,
			'debug'   => array_values( (array) $debug ),
			'error'   => $error,
		);
	}

	/**
	 * Check the configured mail server without signing in or sending: it must
	 * answer, and when encryption is set, show a certificate that is valid for
	 * its name (2.3.1). Used by the AI Abilities interface.
	 *
	 * @return array{ok:bool,message:string,log:string[],stage_failed:string}
	 */
	public function run_connection_test(): array {
		return $this->verified_test( false );
	}

	/**
	 * Talk to the configured mail server the way a real send does (2.3.1).
	 *
	 * Both connection tests run through DadsFam AI's probe, which checks the
	 * certificate and the host name exactly as PHPMailer does when it sends.
	 * When the connection should be encrypted and is not (the server refuses
	 * STARTTLS, or its certificate cannot be trusted) it stops there, before
	 * the username and password are sent. Before 2.3.1 the tests did not
	 * check the certificate, and the Settings test signed in even after a
	 * server refused STARTTLS, so a test could pass where a real send fails.
	 *
	 * @param bool $sign_in Also sign in with the saved username and password.
	 * @return array{ok:bool,message:string,log:string[],stage_failed:string}
	 */
	private function verified_test( bool $sign_in ): array {
		$s = $this->get_settings();
		if ( empty( $s['host'] ) ) {
			return array(
				'ok'           => false,
				'message'      => __( 'No SMTP host is configured yet.', 'dadsfam-email-smtp' ),
				'log'          => array(),
				'stage_failed' => 'resolve',
			);
		}

		$cfg = array(
			'host'       => (string) $s['host'],
			'port'       => (int) ( $s['port'] ?? 587 ),
			'encryption' => (string) ( $s['encryption'] ?? 'tls' ),
			'auth'       => $sign_in && ! empty( $s['auth'] ),
			'username'   => (string) ( $s['username'] ?? '' ),
			'password'   => $sign_in ? DFSMTP_Encryption::decrypt( (string) ( $s['password'] ?? '' ) ) : '',
		);
		$r   = DFSMTP_Brain_Probe::run( $cfg, array( 'timeout' => 15 ) );

		$where = $cfg['host'] . ':' . $cfg['port'];
		$names = array(
			'tls'  => 'TLS',
			'ssl'  => 'SSL',
			'none' => __( 'no encryption', 'dadsfam-email-smtp' ),
		);
		$log   = array();
		/* translators: 1: host:port, 2: TLS, SSL or "no encryption". */
		$log[] = '> ' . sprintf( __( 'Connecting to %1$s (%2$s)...', 'dadsfam-email-smtp' ), $where, $names[ $cfg['encryption'] ] ?? strtoupper( $cfg['encryption'] ) );
		foreach ( (array) ( $r['transcript'] ?? array() ) as $line ) {
			$log[] = (string) $line;
		}
		if ( ! empty( $r['cert'] ) ) {
			$log[] = self::certificate_line( (array) $r['cert'] );
		}

		if ( empty( $r['ok'] ) ) {
			$stage = (string) ( $r['stage_failed'] ?? '' );
			$log[] = 'x ' . (string) ( $r['error'] ?? '' );
			$msg   = DFSMTP_Brain_Probe::summary( $r );
			if ( $cfg['auth'] && 'auth' !== $stage ) {
				$note  = __( 'It stopped before signing in, so your username and password were not sent.', 'dadsfam-email-smtp' );
				$log[] = 'x ' . $note;
				$msg  .= ' ' . $note;
			}
			return array(
				'ok'           => false,
				'message'      => $msg,
				'log'          => $log,
				'stage_failed' => $stage,
			);
		}

		// Encrypted: SSL from the start, or STARTTLS (asked for, or offered by
		// the server and taken the way PHPMailer takes it).
		$encrypted = 'none' !== $cfg['encryption'] || ! empty( $r['auto_tls'] );
		if ( $cfg['auth'] ) {
			$msg = $encrypted
				/* translators: %s: host:port. */
				? sprintf( __( 'Signed in to %s over an encrypted connection with a verified certificate. Nothing was sent.', 'dadsfam-email-smtp' ), $where )
				/* translators: %s: host:port. */
				: sprintf( __( 'Signed in to %s, but the connection is not encrypted, so your password crossed the internet as plain text. Nothing was sent.', 'dadsfam-email-smtp' ), $where );
		} elseif ( $sign_in ) {
			$msg = $encrypted
				/* translators: %s: host:port. */
				? sprintf( __( '%s answered over an encrypted connection with a verified certificate. Sign-in is switched off, so it was not tested.', 'dadsfam-email-smtp' ), $where )
				/* translators: %s: host:port. */
				: sprintf( __( '%s answered. The connection is not encrypted. Sign-in is switched off, so it was not tested.', 'dadsfam-email-smtp' ), $where );
		} else {
			$msg = $encrypted
				/* translators: %s: host:port. */
				? sprintf( __( 'Reached %s and set up an encrypted connection with a verified certificate, without signing in or sending anything.', 'dadsfam-email-smtp' ), $where )
				/* translators: %s: host:port. */
				: sprintf( __( 'Reached %s and received a valid SMTP greeting, without signing in or sending anything. The connection is not encrypted.', 'dadsfam-email-smtp' ), $where );
		}
		$log[] = 'v ' . $msg;

		return array(
			'ok'           => true,
			'message'      => $msg,
			'log'          => $log,
			'stage_failed' => '',
		);
	}

	/**
	 * One line about the certificate the server showed, for the test output.
	 *
	 * @param array $cert From the probe: names, issuer, days_left, matches, trusted.
	 * @return string
	 */
	private static function certificate_line( array $cert ): string {
		$names  = implode( ', ', array_slice( array_map( 'strval', (array) ( $cert['names'] ?? array() ) ), 0, 3 ) );
		$issuer = '' !== (string) ( $cert['issuer'] ?? '' ) ? (string) $cert['issuer'] : __( 'an unknown issuer', 'dadsfam-email-smtp' );
		$days   = (int) ( $cert['days_left'] ?? 0 );
		if ( ! empty( $cert['trusted'] ) ) {
			/* translators: 1: names on the certificate, 2: issuer, 3: days until it expires. */
			return 'v ' . sprintf( __( 'Certificate verified: valid for %1$s, issued by %2$s, expires in %3$d days.', 'dadsfam-email-smtp' ), $names, $issuer, $days );
		}
		if ( empty( $cert['matches'] ) ) {
			$why = __( 'it was issued for another name', 'dadsfam-email-smtp' );
		} elseif ( $days < 0 ) {
			$why = __( 'it has expired', 'dadsfam-email-smtp' );
		} else {
			$why = __( 'it was not issued by an authority this server trusts (self-signed, or the chain is incomplete)', 'dadsfam-email-smtp' );
		}
		/* translators: 1: names on the certificate, 2: issuer, 3: why it is not trusted. */
		return 'x ' . sprintf( __( 'Certificate not trusted: valid for %1$s, issued by %2$s, but %3$s.', 'dadsfam-email-smtp' ), $names, $issuer, $why );
	}

	// ── From filters ─────────────────────────────────────────────────────────
	public function filter_from_email( $e ): string {
		$s     = $this->get_settings();
		$email = $s['from_email'] ?? '';
		if ( ! empty( $email ) && is_email( $email ) ) {
			return $email;
		}
		return ( ! empty( $e ) && is_email( $e ) ) ? $e : get_option( 'admin_email' );
	}

	public function filter_from_name( $n ): string {
		$s    = $this->get_settings();
		$name = $s['from_name'] ?? '';
		if ( ! empty( $name ) ) {
			return $name;
		}
		return ! empty( $n ) ? $n : get_bloginfo( 'name' );
	}

	// ── WooCommerce detection ────────────────────────────────────────────────
	/**
	 * Hooked to woocommerce_email_header, which WooCommerce fires from its own
	 * email templates as do_action( 'woocommerce_email_header', $heading, $email )
	 * while building the body — always before wp_mail() is called.
	 *
	 * The $email object is WooCommerce's authority on what this email is, so we
	 * take the id straight from it. Never infer the type from the subject line:
	 * any plugin whose subject happens to contain a word like "Completed" or
	 * "Invoice" would be mislabelled as a WooCommerce order email.
	 *
	 * @param string        $email_heading Heading text. Unused.
	 * @param WC_Email|null $email         The WooCommerce email object.
	 */
	public function mark_wc_email_start( $email_heading = '', $email = null ): void {
		$this->is_wc_email = true;
		$this->wc_email_id = ( is_object( $email ) && ! empty( $email->id ) )
			? sanitize_key( (string) $email->id )
			: '';
	}

	/**
	 * Hooked to woocommerce_mail_callback_params: the same as
	 * mark_wc_email_start(), for WooCommerce's plain-text emails as well.
	 *
	 * @since 2.3.0
	 *
	 * @param array         $params wp_mail() arguments, passed through untouched.
	 * @param WC_Email|null $email  The WooCommerce email object.
	 * @return array
	 */
	public function mark_wc_email_params( $params, $email = null ) {
		if ( is_object( $email ) && ! empty( $email->id ) ) {
			$this->mark_wc_email_start( '', $email );
		}
		return $params;
	}

	/**
	 * An email's own headers as text, kept with an email that is held back
	 * or failed, so sending it later sends it as it was meant: its Cc and
	 * Bcc, plain text or HTML (2.3.0).
	 *
	 * @param mixed $headers Headers: a string, or a list of lines.
	 * @return string
	 */
	public static function headers_text( $headers ): string {
		$lines = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$keep  = array();
		foreach ( $lines as $line ) {
			$line = is_scalar( $line ) ? trim( (string) $line ) : '';
			if ( '' !== $line && false !== strpos( $line, ':' ) ) {
				$keep[] = $line;
			}
		}
		return mb_substr( implode( "\n", $keep ), 0, 8000 );
	}

	/**
	 * Whether a body is HTML (so an email sent again goes as HTML).
	 *
	 * @param string $body Body.
	 * @return bool
	 */
	private static function looks_html( string $body ): bool {
		return (bool) preg_match( '/<(?:html|body|p|br|div|table|a|span|strong|b|em|ul|ol|li|h[1-6]|img)\b/i', $body );
	}

	/**
	 * Work out the label written to the log's provider column.
	 *
	 * Normally this is the configured SMTP transport — which pipe the mail went
	 * down. WooCommerce emails are additionally tagged with their WooCommerce
	 * email id so order mail can be identified in the log and analytics.
	 *
	 * @param array $mail Pending mail array as captured in before_send().
	 * @return string
	 */
	private function resolve_provider_label( array $mail ): string {
		if ( ! empty( $mail['_wc_type'] ) ) {
			return 'woocommerce/' . $mail['_wc_type'];
		}
		$s = $this->get_settings();
		return $s['provider'] ?? 'smtp';
	}

	// ── Staging safeguards ───────────────────────────────────────────────────
	/**
	 * Hooked to pre_wp_mail. Returning a non-null value short-circuits the send.
	 *
	 * This filter only ever ADDS a stop. If an earlier filter has already
	 * decided (another plugin's test mode, a staging guard), that decision
	 * is passed on untouched: returning null here used to turn such a stop
	 * back into a send, so mail another plugin had blocked went out anyway.
	 *
	 * @param null|bool $short_circuit Short-circuit value from earlier filters.
	 * @param array     $atts wp_mail arguments.
	 * @return null|bool
	 */
	public function maybe_block_send( $short_circuit, $atts ) {
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}

		$s = $this->get_settings();

		// 1) Suppression list — never send to these addresses or domains.
		if ( ! empty( $s['suppression_list'] ) ) {
			$entries    = array_filter( array_map( 'trim', explode( "\n", strtolower( $s['suppression_list'] ) ) ) );
			$recipients = (array) ( $atts['to'] ?? array() );

			foreach ( $entries as $entry ) {
				if ( '' === $entry ) {
					continue;
				}
				foreach ( $recipients as $recipient ) {
					if ( $this->recipient_matches_suppression( strtolower( (string) $recipient ), $entry ) ) {
						DFSMTP_Logger::instance()->log(
							false,
							'[SUPPRESSED] ' . ( $atts['subject'] ?? '' ),
							implode( ', ', $recipients ),
							$s['from_email'] ?? get_option( 'admin_email' ),
							'suppressed',
							'',
							sprintf( 'Recipient matched suppression list entry: %s', $entry ),
							self::headers_text( $atts['headers'] ?? '' ),
							$atts['message'] ?? '',
							self::logged_reply_to( (array) $atts, $s ),
							0,
							$this->log_extra( $this->pending_mail )
						);
						return true; // Silently drop.
					}
				}
			}
		}

		// 2) Blocking mode — stop all outgoing mail (staging / dev sites).
		if ( ! empty( $s['blocking_mode'] ) ) {
			$to = is_array( $atts['to'] ?? '' ) ? implode( ', ', $atts['to'] ) : ( $atts['to'] ?? '' );
			DFSMTP_Logger::instance()->log(
				false,
				'[BLOCKED] ' . ( $atts['subject'] ?? '' ),
				$to,
				$s['from_email'] ?? get_option( 'admin_email' ),
				'blocked',
				'',
				'Email blocking mode is enabled — this email was not sent.',
				self::headers_text( $atts['headers'] ?? '' ),
				$atts['message'] ?? '',
				self::logged_reply_to( (array) $atts, $s ),
				0,
				$this->log_extra( $this->pending_mail )
			);
			return true; // Report success so calling plugins do not error.
		}

		// 3) DadsFam AI holding a flood of one kind of email (2.3.0). Never
		// this plugin's own resends: those are a person's (or a retry's) call.
		// Never an email with attachments: the files are often gone by the
		// time it could be sent (a form deletes its uploads straight after).
		if ( ! $this->internal_send && empty( $atts['attachments'] ) && class_exists( 'DFSMTP_Brain_Guard' ) && DFSMTP_Brain_Guard::should_hold( (string) ( $this->pending_mail['_kind'] ?? '' ) ) ) {
			$to = is_array( $atts['to'] ?? '' ) ? implode( ', ', $atts['to'] ) : ( $atts['to'] ?? '' );
			DFSMTP_Logger::instance()->log(
				false,
				(string) ( $atts['subject'] ?? '' ),
				$to,
				$s['from_email'] ?? get_option( 'admin_email' ),
				'held',
				'',
				'Held by DadsFam AI: a flood of this kind of email. It is kept here, not sent, until you send or delete it.',
				self::headers_text( $atts['headers'] ?? '' ),
				$atts['message'] ?? '',
				self::logged_reply_to( (array) $atts, $s ),
				0,
				$this->log_extra( $this->pending_mail )
			);
			return true; // The sender is told it went, as with staging mode.
		}

		return $short_circuit;
	}

	/**
	 * Match a recipient against one suppression entry.
	 *
	 * Entries are matched precisely rather than by naive substring, so an
	 * entry like "sam@x.com" can never accidentally block "notsam@x.com".
	 */
	private function recipient_matches_suppression( string $recipient, string $entry ): bool {
		// Extract a bare address from "Name <addr@example.com>".
		if ( preg_match( '/<([^>]+)>/', $recipient, $m ) ) {
			$recipient = trim( $m[1] );
		}
		$recipient = trim( $recipient );

		if ( str_starts_with( $entry, '@' ) ) {
			return str_ends_with( $recipient, $entry );
		}
		if ( str_starts_with( $entry, '*@' ) ) {
			return str_ends_with( $recipient, substr( $entry, 1 ) );
		}
		return $recipient === $entry;
	}

	/**
	 * A logged provider key as people read it ("cpanel" → "cPanel").
	 * Anything else, such as an add-on's own connection name, is shown as it
	 * was logged.
	 *
	 * @since 2.2.0
	 *
	 * @param string $key Logged provider.
	 * @return string
	 */
	public static function provider_name( string $key ): string {
		if ( ! isset( self::$providers[ $key ]['label'] ) ) {
			return $key;
		}
		// "🖥️ cPanel / Generic" → "cPanel": no icon, and the short name before any " / ".
		$name = trim( (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', (string) self::$providers[ $key ]['label'] ) );
		return trim( explode( ' / ', $name )[0] );
	}

	/**
	 * Whether an address is on the suppression list (exactly, or by a
	 * "@domain" / "*@domain" entry), so nothing is sent to it.
	 *
	 * @since 2.2.0
	 *
	 * @param string $address Address.
	 * @return bool
	 */
	public function is_suppressed( string $address ): bool {
		$list = (string) ( $this->get_settings()['suppression_list'] ?? '' );
		if ( '' === trim( $list ) ) {
			return false;
		}
		$address = strtolower( trim( $address ) );
		foreach ( array_filter( array_map( 'trim', explode( "\n", strtolower( $list ) ) ) ) as $entry ) {
			if ( $this->recipient_matches_suppression( $address, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Say what the next email is, before sending it. Used for this plugin's
	 * own emails, and available to add-ons.
	 *
	 * @since 2.2.0
	 *
	 * @param string $kind   Kind: 'test', 'alert', 'letter', or any stream key.
	 * @param string $source Who sends it (defaults to this plugin).
	 */
	public function tag_next( string $kind, string $source = '' ): void {
		$this->next_kind   = sanitize_text_field( $kind );
		$this->next_source = sanitize_text_field( $source );
	}

	/**
	 * Which plugin, theme or part of WordPress is sending, and what kind of
	 * email it is, read from the call stack (function names and file paths
	 * only; no arguments are collected).
	 *
	 * @return array{source:string,kind:string}
	 */
	private function detect_origin(): array {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- names the plugin that sent each email, for the log; arguments are not collected.
		$frames  = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 80 );
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = wp_normalize_path( WPMU_PLUGIN_DIR ) . '/';
		$themes  = wp_normalize_path( get_theme_root() ) . '/';
		$self    = wp_normalize_path( DFSMTP_DIR );
		$source  = '';
		$core    = '';

		foreach ( $frames as $f ) {
			$fn = (string) ( $f['function'] ?? '' );
			if ( '' === $core ) {
				$key = isset( $f['class'] ) ? $f['class'] . '::' . $fn : $fn;
				if ( isset( self::CORE_KINDS[ $key ] ) ) {
					$core = self::CORE_KINDS[ $key ];
				}
			}
			if ( '' !== $source || empty( $f['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( (string) $f['file'] );
			if ( 0 === strpos( $file, $self ) ) {
				continue;
			}
			if ( 0 === strpos( $file, $plugins ) ) {
				$source = 'plugin:' . strtok( substr( $file, strlen( $plugins ) ), '/' );
			} elseif ( 0 === strpos( $file, $mu ) ) {
				$source = 'mu:' . strtok( substr( $file, strlen( $mu ) ), '/' );
			} elseif ( 0 === strpos( $file, $themes ) ) {
				$source = 'theme:' . strtok( substr( $file, strlen( $themes ) ), '/' );
			}
		}

		$slug = 0 === strpos( $source, 'plugin:' ) ? substr( $source, 7 ) : '';
		if ( '' !== $core ) {
			$kind = $core;
		} elseif ( '' !== $slug && in_array( $slug, self::FORM_PLUGINS, true ) ) {
			$kind = 'form:' . $slug;
		} elseif ( '' !== $source ) {
			$kind = $source;
		} else {
			$kind = 'other';
		}
		return array(
			'source' => '' !== $source ? $source : 'wordpress',
			'kind'   => $kind,
		);
	}

	/**
	 * The Brain's extra log fields for the email being processed.
	 *
	 * @param array  $mail  Pending mail.
	 * @param string $error Error, when it failed.
	 * @return array
	 */
	private function log_extra( array $mail, string $error = '' ): array {
		global $phpmailer;
		$extra = array(
			'source' => (string) ( $mail['_source'] ?? '' ),
			'kind'   => (string) ( $mail['_kind'] ?? '' ),
		);
		if ( ! empty( $mail['_t0'] ) ) {
			$extra['duration_ms'] = (int) round( ( microtime( true ) - (float) $mail['_t0'] ) * 1000 );
		}
		if ( is_object( $phpmailer ) && isset( $phpmailer->Mailer ) ) {
			$extra['mailer_host'] = 'smtp' === $phpmailer->Mailer ? (string) $phpmailer->Host : (string) $phpmailer->Mailer;
		}
		if ( '' !== $error && class_exists( 'DFSMTP_Brain_Errors' ) ) {
			$extra['diagnosis'] = DFSMTP_Brain_Errors::read(
				$error,
				array(
					'host' => $extra['mailer_host'] ?? '',
					'to'   => is_array( $mail['to'] ?? '' ) ? (string) reset( $mail['to'] ) : (string) ( $mail['to'] ?? '' ),
				)
			)['id'];
		}
		return $extra;
	}

	/**
	 * The full error: WordPress passes on only PHPMailer's short summary
	 * ("Could not authenticate."), while PHPMailer keeps what the server
	 * actually said in ErrorInfo. Logging both is what lets the Brain (and
	 * you) see "535 5.7.8 Username and Password not accepted".
	 *
	 * @param string $msg Message WordPress passed on.
	 * @return string
	 */
	private static function full_error( string $msg ): string {
		global $phpmailer;
		$info = ( is_object( $phpmailer ) && ! empty( $phpmailer->ErrorInfo ) ) ? trim( (string) $phpmailer->ErrorInfo ) : '';
		if ( '' !== $info && false === strpos( $msg, $info ) ) {
			$msg = 0 === strpos( $info, $msg ) ? $info : trim( $msg . ' ' . $info );
		}
		// The server's own refusal, when PHPMailer's summary lost it.
		if ( ! preg_match( '/\b[45]\d\d\b/', $msg ) ) {
			$heard = self::instance()->server_lines;
			for ( $i = count( $heard ) - 1; $i >= 0; $i-- ) {
				if ( preg_match( '/^[45]\d\d[ \-]/', $heard[ $i ] ) ) {
					$msg .= ' ' . $heard[ $i ];
					break;
				}
			}
		}
		return $msg;
	}

	// ── Mail intercept ───────────────────────────────────────────────────────
	public function before_send( $args ) {
		$this->pending_mail = $args;
		$this->server_lines = array();

		// What this email is and who sent it, for the log and the Brain.
		if ( '' !== $this->next_kind ) {
			$this->pending_mail['_kind']   = $this->next_kind;
			$this->pending_mail['_source'] = '' !== $this->next_source ? $this->next_source : 'dadsfam-email-smtp';
			$this->next_kind               = '';
			$this->next_source             = '';
		} else {
			$origin                        = $this->detect_origin();
			$this->pending_mail['_kind']   = $origin['kind'];
			$this->pending_mail['_source'] = $origin['source'];
		}

		// Snapshot and consume the WooCommerce flag so it applies to this
		// email only and never leaks into the next one.
		$this->pending_mail['_is_wc'] = $this->is_wc_email;
		$this->is_wc_email            = false;

		// Record the email type only when WooCommerce actually rendered this
		// email, using the id WooCommerce reported for it. Consume the id here
		// too, so a WooCommerce body that never reaches wp_mail() cannot leak
		// its label onto whatever sends next.
		if ( ! empty( $this->pending_mail['_is_wc'] ) && '' !== $this->wc_email_id ) {
			$this->pending_mail['_wc_type'] = $this->wc_email_id;
			$this->pending_mail['_kind']    = 'wc:' . $this->wc_email_id;
		}
		$this->wc_email_id = '';

		return $args;
	}

	public function on_succeeded( $data ): void {
		$logger = DFSMTP_Logger::instance();
		$s      = $this->get_settings();
		$to     = is_array( $data['to'] ?? array() ) ? implode( ', ', $data['to'] ) : ( $data['to'] ?? '' );

		if ( $this->retry_of > 0 ) {
			// A resend that worked: the original entry now says sent, with the
			// Message-ID it went out with (a bounce names it).
			global $phpmailer;
			$logger->mark_sent( $this->retry_of, ( is_object( $phpmailer ) && method_exists( $phpmailer, 'getLastMessageID' ) ) ? (string) $phpmailer->getLastMessageID() : '' );
			/** This action is documented below. */
			do_action( 'dfsmtp_mail_logged', $this->retry_of, $data, true );
			return;
		}

		$provider = $this->resolve_provider_label( $this->pending_mail );

		// The Message-ID the email went out with (2.3.0): a bounce that comes
		// back later names it, which is how it is matched to this entry.
		global $phpmailer;
		$message_id = ( is_object( $phpmailer ) && method_exists( $phpmailer, 'getLastMessageID' ) ) ? (string) $phpmailer->getLastMessageID() : '';

		$log_id = $logger->log(
			true,
			$data['subject'] ?? '',
			$to,
			$s['from_email'] ?? get_option( 'admin_email' ),
			$provider,
			$message_id,
			'',
			'',
			$data['message'] ?? '',
			self::logged_reply_to( $this->pending_mail, $s ),
			0,
			$this->log_extra( $this->pending_mail )
		);

		/**
		 * Fires after a successful send has been logged.
		 *
		 * @param int   $log_id
		 * @param array $data
		 * @param bool  $success
		 */
		do_action( 'dfsmtp_mail_logged', $log_id, $data, true );
	}

	public function on_failed( $error ): void {
		$msg = is_object( $error ) && method_exists( $error, 'get_error_message' ) ? $error->get_error_message() : (string) $error;
		$msg = self::full_error( $msg );

		// Start the next email on a fresh connection. See close_connection().
		self::close_connection();

		$logger = DFSMTP_Logger::instance();
		$s      = $this->get_settings();
		$mail   = $this->pending_mail;
		$to     = is_array( $mail['to'] ?? array() ) ? implode( ', ', $mail['to'] ) : ( $mail['to'] ?? '' );

		if ( $this->retry_of > 0 ) {
			// A resend that failed again: update the original entry. No new row,
			// so nothing new becomes retryable, and no second alert or webhook.
			$logger->record_failed_attempt( $this->retry_of, $msg );
			/** This action is documented in on_succeeded(). */
			do_action( 'dfsmtp_mail_logged', $this->retry_of, $mail, false );
			return;
		}

		$log_id = $logger->log(
			false,
			$mail['subject'] ?? '(unknown)',
			$to,
			$s['from_email'] ?? '',
			$this->resolve_provider_label( $mail ),
			'',
			$msg,
			self::headers_text( $mail['headers'] ?? '' ),
			$mail['message'] ?? '',
			self::logged_reply_to( $mail, $s ),
			0,
			$this->log_extra( $mail, $msg )
		);

		// Some failures no retry can fix: an email with nobody to send it to,
		// an address that does not exist, a message too big for the server.
		// Take those out of the retry queue now, so PRO never resends them.
		$permanent = self::is_permanent_failure( $to, $msg );
		if ( ! $permanent && class_exists( 'DFSMTP_Brain_Errors' ) ) {
			$permanent = DFSMTP_Brain_Errors::is_permanent( DFSMTP_Brain_Errors::read( $msg, array( 'to' => $to ) ) );
		}
		if ( $permanent && $log_id > 0 ) {
			$logger->mark_permanent( $log_id );
		}

		do_action( 'dfsmtp_mail_logged', $log_id, $mail, false );

		// Admin failure alert. Guarded so a broken SMTP server cannot start a
		// recursive alert-about-a-failed-alert loop.
		if ( ! empty( $s['failure_alert'] ) && ! $this->sending_alert ) {
			$this->send_failure_alert( $msg, $mail['subject'] ?? '', $to, $permanent );
		}

		/**
		 * Fires after a failed send has been logged. Add-ons use this for
		 * webhook notifications and SMTP failover.
		 *
		 * Note: handlers that send email must set_internal_send( true ) first.
		 *
		 * @param string $msg    Error message.
		 * @param array  $mail   Original wp_mail arguments.
		 * @param array  $s      Saved settings.
		 * @param int    $log_id Log row id.
		 */
		do_action( 'dfsmtp_mail_failed', $msg, $mail, $s, $log_id );
	}

	/**
	 * Close the mail server connection after a failed send.
	 *
	 * When a server turns an email down at MAIL FROM or after reading it
	 * (DATA), PHPMailer throws before it says QUIT, so the connection stays
	 * open. The next wp_mail() in the same request then reuses that open
	 * connection without checking which server it belongs to. The failure
	 * alert went out over the connection that had just failed, PRO's backup
	 * server was never actually used (the email went back to the primary),
	 * and every retry after the first in a run reused the failed session.
	 */
	private static function close_connection(): void {
		global $phpmailer;
		if ( is_object( $phpmailer ) && method_exists( $phpmailer, 'smtpClose' ) ) {
			try {
				$phpmailer->smtpClose();
			} catch ( \Throwable $e ) {
				unset( $e ); // Already gone: nothing left to close.
			}
		}
	}

	/**
	 * Email the site admin about a delivery failure.
	 *
	 * Deliberately sends through the normal configured SMTP: if the primary
	 * server is down the alert will fail too, and the re-entrancy guard stops
	 * it there rather than looping.
	 */
	private function send_failure_alert( string $error, string $subject, string $to, bool $permanent = false ): void {
		$this->sending_alert = true;

		$admin = get_option( 'admin_email' );
		$site  = get_bloginfo( 'name' );
		$shown = '' !== trim( $to ) ? $to : __( '(nobody: the email had no recipient address)', 'dadsfam-email-smtp' );
		$body  = "DadsFam SMTP — email delivery failure\n\n"
			. "Site: {$site}\n"
			. "Attempted to: {$shown}\n"
			. "Subject: {$subject}\n"
			. "Error: {$error}\n"
			. 'Time: ' . current_time( 'mysql' );
		if ( $permanent ) {
			$body .= "\n\n" . __( 'This email cannot be delivered as it stands, so it will not be retried. Fix the address where the email comes from (for example, add an email address to the order), then send it again.', 'dadsfam-email-smtp' );
		}

		// What it means, in plain words, from the Brain's Error Reader.
		if ( class_exists( 'DFSMTP_Brain_Errors' ) ) {
			$reading = DFSMTP_Brain_Errors::read( $error, array( 'to' => $to ) );
			$body   .= "\n\n" . __( 'What it means:', 'dadsfam-email-smtp' ) . ' ' . $reading['title'] . '. ' . $reading['what'];
			if ( ! empty( $reading['steps'] ) ) {
				$body .= "\n" . __( 'What to do:', 'dadsfam-email-smtp' );
				foreach ( $reading['steps'] as $step ) {
					$body .= "\n - " . $step;
				}
			}
			$body .= "\n\n" . __( 'Open DadsFam SMTP → DadsFam AI in your dashboard to see everything that failed and fix it.', 'dadsfam-email-smtp' );
		}

		$this->tag_next( 'alert' );
		wp_mail( $admin, sprintf( '[%s] SMTP delivery failure', $site ), $body );

		$this->sending_alert = false;
	}

	// ── AJAX: send test email ────────────────────────────────────────────────
	public function ajax_send_test(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
		}

		$to = sanitize_email( wp_unslash( $_POST['test_email'] ?? '' ) );

		$res = $this->send_test_email( $to );

		if ( $res['ok'] ) {
			wp_send_json_success(
				array(
					'message' => $res['message'],
					'debug'   => $res['debug'],
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => $res['message'],
				'debug'   => $res['debug'],
			)
		);
	}

	// ── AJAX: SMTP connection test ───────────────────────────────────────────
	/**
	 * The "Test connection" buttons (Settings, and Test & Tools): talk to the
	 * mail server the way a real send does and show the whole conversation,
	 * without sending anything.
	 *
	 * Since 2.3.1 the certificate and host name are verified, and the test
	 * stops before signing in when the connection should be encrypted and is
	 * not. See verified_test().
	 */
	public function ajax_test_connect(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized.', 'dadsfam-email-smtp' ) ) );
		}

		$res = $this->verified_test( true );

		// The screen shows the message as HTML; the mail server's own words
		// can be part of it, so they are escaped here.
		$out = array(
			'message' => esc_html( $res['message'] ),
			'debug'   => $res['log'],
		);
		if ( $res['ok'] ) {
			wp_send_json_success( $out );
		}
		wp_send_json_error( $out );
	}

	// ── AJAX: resend a logged email ──────────────────────────────────────────
	public function ajax_resend_email(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$res = $this->resend_logged( absint( wp_unslash( $_POST['log_id'] ?? 0 ) ) );
		if ( $res['ok'] ) {
			wp_send_json_success( esc_html( $res['message'] ) );
		}
		wp_send_json_error( esc_html( $res['message'] ) );
	}

	/**
	 * Send a logged email again (the log screen, DadsFam AI and abilities).
	 *
	 * @since 2.2.0
	 *
	 * @param int $id Log row.
	 * @return array{ok:bool,message:string,error:string}
	 */
	public function resend_logged( int $id ): array {
		$log = DFSMTP_Logger::instance()->get_log( $id );

		if ( ! $log ) {
			return array(
				'ok'      => false,
				'message' => __( 'That email is no longer in the log.', 'dadsfam-email-smtp' ),
				'error'   => '',
			);
		}
		if ( empty( $log->body ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'No message was stored for this email, so it cannot be sent again.', 'dadsfam-email-smtp' ),
				'error'   => '',
			);
		}

		// Resending a FAILED entry, or one held back (staging mode, the
		// suppression list, a flood), writes the result onto that entry: an
		// email is never sent a second time by the PRO retry job, and a send
		// that fails leaves one failed entry, not a second copy (2.3.0).
		// Resending one that already went is a deliberate new send, logged as one.
		$status    = (string) $log->status;
		$held_back = in_array( $status, array( 'blocked', 'suppressed', 'held' ), true );
		if ( 'failed' === $status || $held_back ) {
			$this->begin_retry( (int) $log->id );
		}

		// The email as it was meant: its own headers when they were kept (Cc,
		// Bcc, plain text or HTML), or else the Reply-To it had, so replies to
		// a contact form enquiry still reach the person who wrote it.
		$kept    = ( 'failed' === $status || $held_back ) ? trim( (string) ( $log->headers ?? '' ) ) : '';
		$headers = '' !== $kept ? array_values( array_filter( array_map( 'trim', explode( "\n", $kept ) ) ) ) : array();
		if ( '' === $kept && '' !== trim( (string) ( $log->reply_to ?? '' ) ) ) {
			$headers[] = 'Reply-To: ' . $log->reply_to;
		}
		if ( empty( preg_grep( '/^content-type\s*:/i', $headers ) ) && self::looks_html( (string) $log->body ) ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$error   = '';
		$catcher = static function ( $wp_error ) use ( &$error ) {
			if ( is_wp_error( $wp_error ) ) {
				$error = self::full_error( $wp_error->get_error_message() );
			}
		};
		add_action( 'wp_mail_failed', $catcher, 5 );

		// An email held back was logged with a marker in front of its subject
		// ("[BLOCKED] Your order"). The marker is for the log, not the person.
		// Once it is being sent its entry loses the marker too, so whatever
		// happens next (a retry of a failed send) sends the real subject.
		$subject = (string) preg_replace( '/^\[(?:BLOCKED|SUPPRESSED|HELD)\] /', '', (string) $log->subject );
		if ( $held_back && $subject !== (string) $log->subject ) {
			DFSMTP_Logger::instance()->set_subject( (int) $log->id, $subject );
		}

		$this->internal_send = true;
		if ( ! empty( $log->kind ) ) {
			$this->tag_next( (string) $log->kind, DFSMTP_Brain_Kinds::real_source( (string) ( $log->source ?? '' ) ) );
		}
		$result              = wp_mail(
			$log->to_email,
			$subject,
			$log->body,
			$headers
		);
		$this->internal_send = false;
		$this->end_retry();
		remove_action( 'wp_mail_failed', $catcher, 5 );

		if ( $result ) {
			// An email held back and now sent: its entry says so, so it is never offered again.
			if ( $held_back ) {
				DFSMTP_Logger::instance()->mark_released( (int) $log->id );
			}
			return array(
				/* translators: %s: recipient. */
				'message' => sprintf( __( 'Sent again to %s.', 'dadsfam-email-smtp' ), $log->to_email ),
				'ok'      => true,
				'error'   => '',
			);
		}
		// Held back and the send failed for now (the server, not the address):
		// it stays held back, with why it failed this time, so it is offered
		// again with the rest instead of sitting among failed emails no retry
		// looks at (2.3.0). One that can never go stays failed.
		if ( $held_back && ! ( '' !== $error && DFSMTP_Brain_Errors::is_permanent( DFSMTP_Brain_Errors::read( $error, array( 'to' => (string) $log->to_email ) ) ) ) ) {
			DFSMTP_Logger::instance()->set_status( (int) $log->id, $status );
		}
		if ( '' !== $error ) {
			$reading = DFSMTP_Brain_Errors::read( $error, array( 'to' => (string) $log->to_email ) );
			return array(
				/* translators: %s: why it failed, in plain English. */
				'message' => sprintf( __( 'It failed again: %s.', 'dadsfam-email-smtp' ), rtrim( $reading['title'], '.' ) ),
				'ok'      => false,
				'error'   => $error,
			);
		}
		return array(
			'ok'      => false,
			'message' => __( 'It could not be sent. Check your SMTP settings.', 'dadsfam-email-smtp' ),
			'error'   => '',
		);
	}

	// ── AJAX: WooCommerce diagnostic send ────────────────────────────────────
	public function ajax_test_wc_email(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_error( 'WooCommerce is not active on this site.' );
		}

		$type  = sanitize_key( wp_unslash( $_POST['wc_email_type'] ?? 'customer_processing_order' ) );
		$admin = get_option( 'admin_email' );
		$site  = get_bloginfo( 'name' );
		$s     = $this->get_settings();
		$from  = $s['from_email'] ?? $admin;

		$subject = sprintf( '[WooCommerce Test — %s] from %s', $type, $site );

		$rows = array(
			'Email type' => $type,
			'Sent from'  => $from,
			'Sent to'    => $admin,
			'Site'       => $site,
			'Time'       => current_time( 'mysql' ),
		);
		$html = '';
		foreach ( $rows as $k => $v ) {
			$html .= '<tr><td style="padding:6px;color:#666;font-weight:600;">' . esc_html( $k )
				. '</td><td style="padding:6px;">' . esc_html( $v ) . '</td></tr>';
		}

		$body = '<html><body style="font-family:sans-serif;padding:20px;">'
			. '<h2 style="color:#2563eb;">WooCommerce email test</h2>'
			. '<p>This is a diagnostic email for the <strong>' . esc_html( $type ) . '</strong> WooCommerce email type.</p>'
			. '<table style="border-collapse:collapse;width:100%;max-width:420px;">' . $html . '</table>'
			. '<p style="color:#6b7a8d;font-size:12px;margin-top:20px;">Sent via DadsFam SMTP. If the From address is correct, WooCommerce email routing is working.</p>'
			. '</body></html>';

		$this->tag_next( 'test' );
		$result = wp_mail( $admin, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );

		if ( $result ) {
			wp_send_json_success(
				sprintf(
					'Test email sent to %s. Check the From address — it should read %s.',
					esc_html( $admin ),
					esc_html( $from )
				)
			);
		}
		wp_send_json_error( 'Test send failed. Check your SMTP settings and try the Send Test page.' );
	}

	// ── Test email body ──────────────────────────────────────────────────────
	private function build_test_email( string $site, string $to ): string {
		$time    = current_time( 'mysql' );
		$version = DFSMTP_VERSION;
		$s       = $this->get_settings();
		$prov    = self::$providers[ $s['provider'] ?? 'smtp' ]['label'] ?? 'Custom SMTP';

		$rows = array(
			'Sent to'  => $to,
			'Provider' => $prov,
			'Sent at'  => $time,
			'Plugin'   => 'DadsFam SMTP v' . $version,
		);
		if ( ! empty( $s['reply_to'] ) ) {
			$rows = array_slice( $rows, 0, 2, true )
				+ array( 'Reply-To' => $s['reply_to'] )
				+ array_slice( $rows, 2, null, true );
		}

		$cells = '';
		foreach ( $rows as $k => $v ) {
			$cells .= '<tr><td style="padding:6px 0;color:#6b7a8d;font-size:.88em;font-weight:600;width:110px;">'
				. esc_html( $k ) . '</td><td style="color:#1a2332;font-size:.88em;">' . esc_html( $v ) . '</td></tr>';
		}

		return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1"></head>'
			. '<body style="margin:0;padding:0;background:#f0f4f8;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">'
			. '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f4f8;padding:40px 20px;"><tr><td align="center">'
			. '<table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,.08);">'
			. '<tr><td style="background:linear-gradient(135deg,#2563eb,#4f46e5);padding:30px 40px;">'
			. '<h1 style="color:#fff;margin:0;font-size:1.5em;font-weight:700;">DadsFam SMTP — test email</h1>'
			. '<p style="color:rgba(255,255,255,.75);margin:6px 0 0;font-size:.9em;">' . esc_html( $site ) . '</p>'
			. '</td></tr><tr><td style="padding:32px 40px;">'
			. '<p style="color:#1a2332;font-size:.95em;line-height:1.7;margin:0 0 20px;">Your SMTP configuration is working. This email was delivered using <strong>DadsFam SMTP v'
			. esc_html( $version ) . '</strong>.</p>'
			. '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f8faff;border-radius:8px;padding:18px;margin-bottom:22px;">'
			. $cells . '</table>'
			. '<p style="color:#6b7a8d;font-size:.82em;margin:0;">If you received this, your site is routing mail through your SMTP provider correctly.</p>'
			. '</td></tr><tr><td style="background:#f0f4f8;padding:16px 40px;text-align:center;border-top:1px solid #dde3ea;">'
			. '<p style="color:#6b7a8d;font-size:.78em;margin:0;"><strong>DadsFam SMTP</strong> &middot; '
			. '<a href="https://www.dadsfam.co.za" style="color:#2563eb;text-decoration:none;">dadsfam.co.za</a></p>'
			. '</td></tr></table></td></tr></table></body></html>';
	}
}
