<?php
/**
 * Sends the fixed test email through wp_mail() and captures diagnostics.
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the test email through wp_mail() and captures diagnostics.
 */
final class EmailSendCheck_Mailer {

	/**
	 * Known SMTP / mail-delivery plugins, by WordPress.org slug (the plugin's
	 * folder name). Matching the slug rather than the main file keeps working
	 * if a plugin renames that file.
	*/
	const KNOWN_MAIL_PLUGINS = array(
		'mailin'                             => 'Brevo',
		'easy-wp-smtp'                       => 'Easy WP SMTP',
		'fluent-smtp'                        => 'FluentSMTP',
		'gmail-smtp'                         => 'Gmail SMTP',
		'gosmtp'                             => 'GoSMTP',
		'mailgun'                            => 'Mailgun',
		'postmark-approved-wordpress-plugin' => 'Postmark',
		'post-smtp'                          => 'Post SMTP',
		'site-mailer'                        => 'Site Mailer',
		'smtp-mailer'                        => 'SMTP Mailer',
		'smtp2go'                            => 'SMTP2GO',
		'suremails'                          => 'SureMail',
		'wp-mail-smtp'                       => 'WP Mail SMTP',
		'wp-mail-smtp-mailer'                => 'WP SMTP Mailer',
		'wp-mail-smtp-pro'                   => 'WP Mail SMTP Pro',
		'wp-offload-ses'                     => 'WP Offload SES',
		'wp-ses'                             => 'WP Offload SES Lite',
		'wp-smtp'                            => 'Solid Mail',
	);

	/**
	 * Send the test email. The recipient must already be validated against the allowlist.
	 *
	 * @param string $recipient Address at an allowed test inbox domain.
	 * @param string $test_id   Test ID from the service.
	 * @param string $site_id   Site ID this site is connected to.
	 * @return array Result and diagnostics returned to the service.
	 */
	public static function send_test( $recipient, $test_id, $site_id ) {
		$capture = array(
			'mailer' => null,
			'error'  => null,
		);

		// Runs last, so it sees the transport chosen by any SMTP plugin.
		// Only the transport type is recorded: no host names or addresses.
		$on_init = function ( $phpmailer ) use ( &$capture ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
			$capture['mailer'] = isset( $phpmailer->Mailer ) ? (string) $phpmailer->Mailer : null;
		};
		$on_fail = function ( $wp_error ) use ( &$capture ) {
			if ( is_wp_error( $wp_error ) ) {
				$capture['error'] = self::mask_emails( $wp_error->get_error_message() );
			}
		};

		add_action( 'phpmailer_init', $on_init, PHP_INT_MAX );
		add_action( 'wp_mail_failed', $on_fail );

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf( '[Email Send Check] %s', $test_id );
		$body      = implode(
			"\n",
			array(
				'This is an automated email delivery test.',
				'',
				'Test ID: ' . $test_id,
				'Site:    ' . $site_name . ' (' . home_url() . ')',
				'Sent:    ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC',
				'',
				'It was triggered by ' . EmailSendCheck_Config::SERVICE_NAME . ', which is connected to this site.',
				'No action is needed.',
			)
		);
		$headers   = array(
			'Content-Type: text/plain; charset=UTF-8',
			'X-EMSC-Test-ID: ' . $test_id,
			'X-EMSC-Site-ID: ' . $site_id,
		);

		$start = microtime( true );
		$sent  = (bool) wp_mail( $recipient, $subject, $body, $headers );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );

		remove_action( 'phpmailer_init', $on_init, PHP_INT_MAX );
		remove_action( 'wp_mail_failed', $on_fail );

		$mailer  = $capture['mailer'];
		$error   = $capture['error'];
		$plugins = self::active_mail_plugins();

		// No phpmailer_init and no wp_mail_failed: WordPress's own mailer never
		// ran. Either a plugin replaced wp_mail(), or one took over sending
		// through the pre_wp_mail filter. Say so, or a failure would come back
		// with no mailer and no reason at all.
		if ( null === $mailer && null === $error ) {
			$owner = self::wp_mail_owner();
			if ( null !== $owner ) {
				$mailer = $owner . ' (replaces wp_mail)';
				if ( ! in_array( $owner, $plugins, true ) ) {
					$plugins[] = $owner;
				}
			} elseif ( has_filter( 'pre_wp_mail' ) ) {
				$mailer = 'a plugin that takes over sending (pre_wp_mail)';
			}

			if ( ! $sent && null !== $mailer ) {
				$error = sprintf(
					'%s reported the email as not sent, without giving a reason. Its own email log may say why.',
					null !== $owner ? $owner : 'The plugin that sends this site\'s email'
				);
			}
		}

		return array(
			'sent'         => $sent,
			'error'        => $error,
			'duration_ms'  => $ms,
			'sent_at'      => gmdate( 'c' ),
			'mailer'       => $mailer,
			'mail_plugins' => $plugins,
		);
	}

	/**
	 * Who supplies wp_mail(), when it isn't WordPress itself. wp_mail() is
	 * pluggable: a plugin that defines its own replaces WordPress's mailer,
	 * and the phpmailer_init and wp_mail_failed hooks may never run.
	 *
	 * @return string|null The plugin's name, or null when WordPress's own wp_mail() is in use.
	 */
	public static function wp_mail_owner() {
		if ( ! function_exists( 'wp_mail' ) ) {
			return null;
		}

		try {
			$file = ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
		} catch ( ReflectionException $e ) {
			return null;
		}

		if ( ! is_string( $file ) ) {
			return null;
		}

		$file = wp_normalize_path( $file );
		if ( wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' ) === $file ) {
			return null;
		}

		foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ) as $dir ) {
			$dir = trailingslashit( wp_normalize_path( $dir ) );
			if ( 0 === strpos( $file, $dir ) ) {
				$relative = substr( $file, strlen( $dir ) );
				$folder   = false !== strpos( $relative, '/' ) ? strtok( $relative, '/' ) : basename( $relative, '.php' );

				return isset( self::KNOWN_MAIL_PLUGINS[ $folder ] ) ? self::KNOWN_MAIL_PLUGINS[ $folder ] : $folder;
			}
		}

		return 'the theme or other custom code';
	}

	/**
	 * Masks email addresses so personal data isn't sent back to the service.
	 * jane.smith@example.com becomes j*@example.com. The domain is kept, as it
	 * is usually what matters when diagnosing a sending problem.
	 *
	 * @param string $text Text that may contain email addresses.
	 * @return string
	 */
	public static function mask_emails( $text ) {
		return preg_replace(
			'/([A-Za-z0-9])[A-Za-z0-9._%+\-]*@([A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)+)/',
			'$1*@$2',
			(string) $text
		);
	}

	/**
	 * Names of known mail plugins that are active.
	 *
	 * @return string[]
	 */
	public static function active_mail_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$folders = array_map(
			function ( $basename ) {
				return strtok( (string) $basename, '/' );
			},
			$active
		);

		$found = array();
		foreach ( self::KNOWN_MAIL_PLUGINS as $folder => $label ) {
			if ( in_array( $folder, $folders, true ) ) {
				$found[] = $label;
			}
		}
		return $found;
	}
}
