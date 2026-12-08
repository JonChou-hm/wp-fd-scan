<?php
/**
 * The callback key that signs payment notifications: fetched from the Cryptoway project
 * profile, never typed in. Stored as callback_key_secret in woocommerce_cryptoway_settings,
 * where stores that pasted it by hand still have it.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class CallbackKey {

    public const OPTION_SETTINGS = 'woocommerce_cryptoway_settings';

    public const SETTING = 'callback_key_secret';

    /** When a webhook last asked Cryptoway for a missing key (Unix time). */
    public const OPTION_LAST_ATTEMPT = 'cryptoway_callback_key_attempt';

    /** Minimum gap between key fetches started by the public webhook endpoint. */
    public const WEBHOOK_RETRY_GAP = 5 * MINUTE_IN_SECONDS;

    /** Response fields the key may be under. */
    private const FIELDS = [ 'callback_key', 'callback_key_secret', 'callback_secret' ];

    /** The stored key, or an empty string. */
    public static function stored(): string {
        $settings = get_option( self::OPTION_SETTINGS, [] );

        return is_array( $settings ) ? trim( (string) ( $settings[ self::SETTING ] ?? '' ) ) : '';
    }

    /**
     * Ask Cryptoway for the key and store it, replacing the stored one (a store moved to
     * another project gets that project's key). On failure the stored key is kept.
     *
     * @return array{ok: bool, error: string} error is a merchant-readable reason.
     */
    public static function refresh(): array {

        $settings = get_option( self::OPTION_SETTINGS, [] );
        $settings = is_array( $settings ) ? $settings : [];

        if ( '' === trim( (string) ( $settings['api_key_id'] ?? '' ) )
            || '' === trim( (string) ( $settings['api_key_secret'] ?? '' ) ) ) {
            return [
                'ok'    => false,
                'error' => __( 'Project ID and Secret key are not both saved yet.', 'cryptoway-payments' ),
            ];
        }

        $profile = ApiClient::from_settings()->get_profile();

        if ( is_wp_error( $profile ) ) {
            return [ 'ok' => false, 'error' => $profile->get_error_message() ];
        }

        $key = self::read( $profile );

        if ( '' === $key ) {
            return [
                'ok'    => false,
                'error' => __( 'the answer does not contain a callback key', 'cryptoway-payments' ),
            ];
        }

        // Read again before writing: a settings save during the request must not be undone.
        $fresh = get_option( self::OPTION_SETTINGS, [] );
        $fresh = is_array( $fresh ) ? $fresh : [];

        if ( ( $fresh[ self::SETTING ] ?? '' ) !== $key ) {
            $fresh[ self::SETTING ] = $key;
            update_option( self::OPTION_SETTINGS, $fresh );
        }

        return [ 'ok' => true, 'error' => '' ];
    }

    /**
     * The key for an incoming webhook, fetched first when none is stored, at most once
     * per WEBHOOK_RETRY_GAP.
     */
    public static function for_webhook(): string {

        $key = self::stored();

        if ( '' !== $key ) {
            return $key;
        }

        $last = (int) get_option( self::OPTION_LAST_ATTEMPT, 0 );

        if ( $last > 0 && time() - $last < self::WEBHOOK_RETRY_GAP ) {
            return '';
        }

        // Written before the request, so a burst of notifications starts one fetch.
        update_option( self::OPTION_LAST_ATTEMPT, time(), false );

        $result = self::refresh();

        if ( ! $result['ok'] && function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->warning(
                '[Cryptoway webhook] Could not get the callback key from Cryptoway: ' . $result['error'],
                [ 'source' => 'cryptoway-payments' ]
            );
        }

        return self::stored();
    }

    /** Pull the key out of the profile response. */
    private static function read( $profile ): string {

        if ( ! is_array( $profile ) ) {
            return '';
        }

        // Some endpoints wrap the payload; look one level down as well.
        $candidates = [ $profile ];
        foreach ( [ 'data', 'result', 'user', 'project' ] as $wrapper ) {
            if ( isset( $profile[ $wrapper ] ) && is_array( $profile[ $wrapper ] ) ) {
                $candidates[] = $profile[ $wrapper ];
            }
        }

        foreach ( $candidates as $candidate ) {
            foreach ( self::FIELDS as $field ) {
                if ( isset( $candidate[ $field ] ) && is_string( $candidate[ $field ] ) && '' !== trim( $candidate[ $field ] ) ) {
                    return trim( $candidate[ $field ] );
                }
            }
        }

        return '';
    }
}
