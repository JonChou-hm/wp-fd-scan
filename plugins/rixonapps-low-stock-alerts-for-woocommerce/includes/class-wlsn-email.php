<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles the notifier's email delivery configuration.
 *
 * The default mode deliberately uses WordPress' normal wp_mail() stack. This
 * means an SMTP plugin or host mail configuration already active on the site is
 * used automatically. The custom SMTP mode is isolated to this plugin's own
 * alerts and does not alter mail sent by WordPress, WooCommerce, or other plugins.
 */
class WLSN_Email {

    /**
     * Return the defaults for the dedicated email settings option.
     *
     * @return array<string, string|int>
     */
    public static function get_defaults() {
        return [
            'mode'            => 'site',
            'smtp_host'       => '',
            'smtp_port'       => 587,
            'smtp_encryption' => 'tls',
            'smtp_username'   => '',
            'smtp_password'   => '',
            'from_name'       => get_bloginfo( 'name' ),
            'from_email'      => get_option( 'admin_email' ),
            'reply_to'        => get_option( 'admin_email' ),
        ];
    }

    /**
     * Return the stored email settings merged with safe defaults.
     *
     * @return array<string, string|int>
     */
    public static function get_settings() {
        $defaults = self::get_defaults();
        $settings = get_option( 'wlsn_email_settings', [] );
        $settings = is_array( $settings ) ? $settings : [];
        $settings = wp_parse_args( $settings, $defaults );

        foreach ( $defaults as $key => $default ) {
            if ( ! is_scalar( $settings[ $key ] ) ) {
                $settings[ $key ] = $default;
            }
        }

        $settings['smtp_port'] = absint( $settings['smtp_port'] );
        if ( ! $settings['smtp_port'] ) {
            $settings['smtp_port'] = 587;
        }

        return $settings;
    }

    /**
     * Return one dedicated email setting.
     *
     * @param string|null $key     Setting key.
     * @param mixed       $default Default value.
     * @return mixed
     */
    public static function get( $key = null, $default = null ) {
        $settings = self::get_settings();

        if ( null === $key ) {
            return $settings;
        }

        return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
    }

    /**
     * Sanitise and save the dedicated email settings.
     *
     * @param mixed $input Raw Settings API input.
     * @return array<string, string|int>
     */
    public static function sanitize_settings( $input ) {
        $input   = is_array( $input ) ? $input : [];
        $current = self::get_settings();
        $clean   = [];

        $mode = self::get_input_value( $input, 'mode', 'site' );
        $clean['mode'] = 'smtp' === $mode ? 'smtp' : 'site';

        $clean['smtp_host'] = sanitize_text_field( self::get_input_value( $input, 'smtp_host', '' ) );

        $port = absint( self::get_input_value( $input, 'smtp_port', $current['smtp_port'] ) );
        $clean['smtp_port'] = $port ? $port : 587;

        $encryption = sanitize_key( self::get_input_value( $input, 'smtp_encryption', 'tls' ) );
        $clean['smtp_encryption'] = in_array( $encryption, [ 'tls', 'ssl', 'none' ], true ) ? $encryption : 'tls';

        $clean['smtp_username'] = sanitize_text_field( self::get_input_value( $input, 'smtp_username', '' ) );

        $clean['smtp_password'] = isset( $current['smtp_password'] ) ? (string) $current['smtp_password'] : '';
        if ( 'yes' === self::get_input_value( $input, 'clear_smtp_password', '' ) ) {
            $clean['smtp_password'] = '';
        } else {
            $password = self::get_input_value( $input, 'smtp_password', '' );

            if ( '' !== $password ) {
                $encrypted = self::encrypt_password( $password );

                if ( '' !== $encrypted ) {
                    $clean['smtp_password'] = $encrypted;
                } else {
                    add_settings_error(
                        'wlsn_email_settings',
                        'wlsn_email_encryption_unavailable',
                        __( 'The SMTP password was not saved because OpenSSL encryption is unavailable on this server.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                        'error'
                    );
                }
            }
        }

        $clean['from_name'] = sanitize_text_field( self::get_input_value( $input, 'from_name', get_bloginfo( 'name' ) ) );
        $clean['from_email'] = sanitize_email( self::get_input_value( $input, 'from_email', get_option( 'admin_email' ) ) );
        $clean['reply_to'] = sanitize_email( self::get_input_value( $input, 'reply_to', get_option( 'admin_email' ) ) );

        return $clean;
    }

    /**
     * Whether the notifier should use its isolated SMTP configuration.
     *
     * @return bool
     */
    public static function is_custom_smtp_selected() {
        return 'smtp' === self::get( 'mode', 'site' );
    }

    /**
     * Whether the isolated SMTP configuration has the minimum required details.
     *
     * @return bool
     */
    public static function is_custom_smtp_ready() {
        if ( ! self::is_custom_smtp_selected() ) {
            return true;
        }

        $host = trim( (string) self::get( 'smtp_host', '' ) );
        $port = absint( self::get( 'smtp_port', 0 ) );

        return '' !== $host && 0 !== $port;
    }

    /**
     * Return the mail headers used by all notifier emails.
     *
     * @return string[]
     */
    public static function get_mail_headers() {
        $settings = self::get_settings();
        $headers  = [ 'Content-Type: text/html; charset=UTF-8' ];

        $from_name  = isset( $settings['from_name'] ) ? self::to_string( $settings['from_name'] ) : '';
        $from_email = isset( $settings['from_email'] ) ? sanitize_email( self::to_string( $settings['from_email'] ) ) : '';
        $reply_to   = isset( $settings['reply_to'] ) ? sanitize_email( self::to_string( $settings['reply_to'] ) ) : '';

        if ( '' === $from_name ) {
            $from_name = sanitize_text_field( get_bloginfo( 'name' ) );
        }

        if ( ! is_email( $from_email ) ) {
            $from_email = sanitize_email( get_option( 'admin_email' ) );
        }

        if ( is_email( $from_email ) ) {
            $headers[] = 'From: ' . self::format_mailbox( $from_name, $from_email );
        }

        if ( is_email( $reply_to ) ) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }

        return $headers;
    }

    /**
     * Configure PHPMailer only while the notifier is sending custom-SMTP email.
     *
     * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     * @return void
     */
    public static function configure_phpmailer( $phpmailer ) {
        if ( ! self::is_custom_smtp_selected() || ! self::is_custom_smtp_ready() || ! is_object( $phpmailer ) ) {
            return;
        }

        $settings   = self::get_settings();
        $host       = trim( self::to_string( $settings['smtp_host'] ) );
        $port       = absint( $settings['smtp_port'] );
        $encryption = self::to_string( $settings['smtp_encryption'] );
        $username   = trim( self::to_string( $settings['smtp_username'] ) );
        $password   = self::get_smtp_password();

        $phpmailer->isSMTP();
        $phpmailer->Host       = $host;
        $phpmailer->Port       = $port;
        $phpmailer->SMTPAuth   = '' !== $username;
        $phpmailer->Username   = $username;
        $phpmailer->Password   = $password;
        $phpmailer->CharSet    = 'UTF-8';
        $phpmailer->SMTPDebug  = 0;
        $phpmailer->SMTPAutoTLS = 'none' !== $encryption;

        if ( 'none' === $encryption ) {
            $phpmailer->SMTPSecure = '';
            return;
        }

        $phpmailer->SMTPSecure = $encryption;
    }

    /**
     * Return the plain SMTP password only when dispatching a notifier email.
     *
     * @return string
     */
    public static function get_smtp_password() {
        $stored = self::to_string( self::get( 'smtp_password', '' ) );

        return self::decrypt_password( $stored );
    }

    /**
     * Format a safe RFC-style sender mailbox for wp_mail() headers.
     *
     * @param string $name  Sender name.
     * @param string $email Sender email address.
     * @return string
     */
    private static function format_mailbox( $name, $email ) {
        $name = str_replace( [ "\r", "\n" ], '', sanitize_text_field( $name ) );

        return '' === $name ? $email : $name . ' <' . $email . '>';
    }

    /**
     * Encrypt an SMTP password before it is written to the options table.
     *
     * @param string $password Plain password.
     * @return string
     */
    private static function encrypt_password( $password ) {
        if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_cipher_iv_length' ) || ! function_exists( 'openssl_random_pseudo_bytes' ) ) {
            return '';
        }

        $cipher    = 'AES-256-CBC';
        $iv_length = openssl_cipher_iv_length( $cipher );

        if ( ! $iv_length ) {
            return '';
        }

        $iv = openssl_random_pseudo_bytes( $iv_length );
        if ( false === $iv ) {
            return '';
        }

        $encrypted = openssl_encrypt( $password, $cipher, self::get_encryption_key(), OPENSSL_RAW_DATA, $iv );

        if ( false === $encrypted ) {
            return '';
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext must be encoded for safe option storage.
        $encoded_iv = base64_encode( $iv );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext must be encoded for safe option storage.
        $encoded    = base64_encode( $encrypted );

        return 'v1:' . $encoded_iv . ':' . $encoded;
    }

    /**
     * Decrypt an SMTP password read from the options table.
     *
     * @param string $stored Stored encrypted value.
     * @return string
     */
    private static function decrypt_password( $stored ) {
        if ( '' === $stored || ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }

        $parts = explode( ':', $stored, 3 );
        if ( 3 !== count( $parts ) || 'v1' !== $parts[0] ) {
            return '';
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding encrypted data stored by this class.
        $iv = base64_decode( $parts[1], true );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding encrypted data stored by this class.
        $encrypted = base64_decode( $parts[2], true );

        if ( false === $iv || false === $encrypted ) {
            return '';
        }

        $decrypted = openssl_decrypt( $encrypted, 'AES-256-CBC', self::get_encryption_key(), OPENSSL_RAW_DATA, $iv );

        return false === $decrypted ? '' : (string) $decrypted;
    }

    /**
     * Use the site's WordPress salt as a key material source.
     *
     * @return string
     */
    private static function get_encryption_key() {
        return hash( 'sha256', wp_salt( 'auth' ), true );
    }

    /**
     * Return a scalar Settings API input value after removing WordPress slashes.
     *
     * @param array<string, mixed> $input   Raw input array.
     * @param string               $key     Expected key.
     * @param mixed                $default Default value.
     * @return string
     */
    private static function get_input_value( array $input, $key, $default = '' ) {
        if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
            return self::to_string( $default );
        }

        return self::to_string( wp_unslash( $input[ $key ] ) );
    }

    /**
     * Convert only scalar values to strings, preventing malformed options or
     * request arrays from producing PHP warnings in email configuration paths.
     *
     * @param mixed $value Value to normalise.
     * @return string
     */
    private static function to_string( $value ) {
        return is_scalar( $value ) ? (string) $value : '';
    }
}
