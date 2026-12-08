<?php
/**
 * Central outbound mail pipeline (wp_mail + optional SMTP).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends HTML mail for Sobi Forms with scoped PHPMailer SMTP configuration.
 */
class Sobiforms_Mail {

	/** @var bool */
	public static $sending = false;

	/** @var array<string, mixed>|null */
	private static $smtp_account = null;

	/** @var string */
	private static $last_error = '';

	/**
	 * Effective From address used by {@see send()} (active SMTP account, else WP defaults).
	 *
	 * @return array{email: string, name: string}
	 */
	public static function get_outbound_from() {
		$account = Sobiforms_Smtp::get_active_account();
		if ( $account ) {
			$email = sanitize_email( (string) ( $account['from_email'] ?? '' ) );
			$name  = sanitize_text_field( (string) ( $account['from_name'] ?? '' ) );
			if ( is_email( $email ) ) {
				if ( '' === $name ) {
					$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				}
				return array(
					'email' => $email,
					'name'  => $name,
				);
			}
		}

		$email = sanitize_email( (string) get_option( 'admin_email' ) );
		/**
		 * Matches WordPress core default when no custom wp_mail_from filter is set.
		 *
		 * @param string $email Default from email.
		 */
		$email = sanitize_email( (string) apply_filters( 'wp_mail_from', $email ) );
		$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/**
		 * @param string $name Default from name.
		 */
		$name = sanitize_text_field( (string) apply_filters( 'wp_mail_from_name', $name ) );

		return array(
			'email' => is_email( $email ) ? $email : '',
			'name'  => $name,
		);
	}

	/**
	 * Send HTML email through WordPress mail API.
	 *
	 * @param string|string[] $to          Recipient(s).
	 * @param string          $subject     Subject line.
	 * @param string          $body        HTML body.
	 * @param string[]        $headers     Optional extra headers.
	 * @param string[]        $attachments Optional file paths to attach.
	 * @return bool
	 */
	public static function send( $to, $subject, $body, $headers = array(), $attachments = array() ) {
		$account = Sobiforms_Smtp::get_active_account();
		if ( $account ) {
			return self::send_with_account( $account, $to, $subject, $body, $headers, $attachments );
		}

		return self::send_without_smtp( $to, $subject, $body, $headers, $attachments );
	}

	/**
	 * Send mail through a specific SMTP account (e.g. unsaved form values during admin test).
	 *
	 * @param array<string, mixed> $account     SMTP account row.
	 * @param string|string[]      $to          Recipient(s).
	 * @param string               $subject     Subject line.
	 * @param string               $body        HTML body.
	 * @param string[]             $headers     Optional extra headers.
	 * @param string[]             $attachments Optional file paths to attach.
	 * @return bool
	 */
	public static function send_with_account( $account, $to, $subject, $body, $headers = array(), $attachments = array() ) {
		self::$sending      = true;
		self::$last_error   = '';
		self::$smtp_account = $account;

		if ( empty( $headers ) ) {
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		}

		if ( ! is_array( $attachments ) ) {
			$attachments = array();
		}

		add_filter( 'wp_mail_content_type', array( __CLASS__, 'filter_content_type_html' ) );
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_phpmailer' ), 10, 1 );

		$sent = wp_mail( $to, $subject, $body, $headers, $attachments );

		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'filter_content_type_html' ) );
		remove_action( 'phpmailer_init', array( __CLASS__, 'configure_phpmailer' ), 10 );

		if ( ! $sent ) {
			self::capture_phpmailer_error();
		}

		self::$sending      = false;
		self::$smtp_account = null;

		return $sent;
	}

	/**
	 * Verify SMTP host, port, and credentials without sending an email.
	 *
	 * @param array<string, mixed> $account SMTP account row.
	 * @return bool
	 */
	public static function verify_connection( $account ) {
		self::$last_error = '';

		if ( ! Sobiforms_Smtp::is_connection_testable( $account ) ) {
			self::$last_error = __( 'SMTP host and password are required to test the connection.', 'sobi-forms' );
			return false;
		}

		if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer', false ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}

		$mail = new PHPMailer\PHPMailer\PHPMailer( true );
		$mail->SMTPDebug = 0;

		self::apply_smtp_to_phpmailer( $mail, $account );

		try {
			if ( $mail->smtpConnect() ) {
				$mail->smtpClose();
				return true;
			}

			self::$last_error = ! empty( $mail->ErrorInfo )
				? (string) $mail->ErrorInfo
				: __( 'Could not connect to the SMTP server.', 'sobi-forms' );
		} catch ( PHPMailer\PHPMailer\Exception $e ) {
			self::$last_error = $e->getMessage();
		} catch ( Exception $e ) {
			self::$last_error = $e->getMessage();
		}

		return false;
	}

	/**
	 * Last PHPMailer error from the most recent send or connection attempt.
	 *
	 * @return string
	 */
	public static function get_last_error() {
		return self::$last_error;
	}

	/**
	 * Configure PHPMailer for the active SMTP account (Sobi sends only).
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 */
	public static function configure_phpmailer( $phpmailer ) {
		if ( ! self::$sending || empty( self::$smtp_account ) || ! is_object( $phpmailer ) ) {
			return;
		}

		self::apply_smtp_to_phpmailer( $phpmailer, self::$smtp_account );
	}

	/**
	 * Apply SMTP settings to a PHPMailer instance.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 * @param array<string, mixed>          $account   SMTP account row.
	 */
	private static function apply_smtp_to_phpmailer( $phpmailer, $account ) {
		$phpmailer->isSMTP();
		$phpmailer->Host          = sanitize_text_field( $account['host'] ?? '' );
		$phpmailer->Port          = absint( $account['port'] ?? 587 );
		$phpmailer->SMTPAuth      = true;
		$phpmailer->Username      = sanitize_text_field( $account['username'] ?? '' );
		$phpmailer->Password      = Sobiforms_Smtp::get_password( $account );
		$phpmailer->Timeout       = 15;
		$phpmailer->SMTPKeepAlive = false;

		$encryption = Sobiforms_Smtp::sanitize_encryption( $account['encryption'] ?? 'tls' );
		if ( 'ssl' === $encryption ) {
			$phpmailer->SMTPSecure = 'ssl';
		} elseif ( 'tls' === $encryption ) {
			$phpmailer->SMTPSecure = 'tls';
		} else {
			$phpmailer->SMTPSecure  = '';
			$phpmailer->SMTPAutoTLS = false;
		}

		$from_email = sanitize_email( $account['from_email'] ?? '' );
		$from_name  = sanitize_text_field( $account['from_name'] ?? '' );
		if ( is_email( $from_email ) ) {
			$phpmailer->setFrom( $from_email, $from_name, false );
		}
	}

	/**
	 * @return string
	 */
	public static function filter_content_type_html() {
		return 'text/html';
	}

	/**
	 * @param string|string[] $to          Recipient(s).
	 * @param string          $subject     Subject line.
	 * @param string          $body        HTML body.
	 * @param string[]        $headers     Optional extra headers.
	 * @param string[]        $attachments Optional file paths to attach.
	 * @return bool
	 */
	private static function send_without_smtp( $to, $subject, $body, $headers = array(), $attachments = array() ) {
		self::$sending    = true;
		self::$last_error = '';

		if ( empty( $headers ) ) {
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		}

		if ( ! is_array( $attachments ) ) {
			$attachments = array();
		}

		add_filter( 'wp_mail_from_name', array( 'Sobiforms_Form_Handler', 'filter_mail_from_name_site' ) );
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'filter_content_type_html' ) );

		$sent = wp_mail( $to, $subject, $body, $headers, $attachments );

		remove_filter( 'wp_mail_from_name', array( 'Sobiforms_Form_Handler', 'filter_mail_from_name_site' ) );
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'filter_content_type_html' ) );

		if ( ! $sent ) {
			self::capture_phpmailer_error();
		}

		self::$sending = false;

		return $sent;
	}

	/**
	 * Store PHPMailer ErrorInfo when available.
	 */
	private static function capture_phpmailer_error() {
		global $phpmailer;
		if ( isset( $phpmailer ) && is_object( $phpmailer ) && ! empty( $phpmailer->ErrorInfo ) ) {
			self::$last_error = (string) $phpmailer->ErrorInfo;
		}
	}
}
