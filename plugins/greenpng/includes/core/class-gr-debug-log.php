<?php
/**
 * Debug log: an owner-switched record of what the plugin's background
 * work did — every outbound call's outcome, and every error the
 * modules report on their error hooks instead of breaking the page.
 *
 * Off by default, and switching it on lasts seven days so a forgotten
 * switch cannot log forever. Entries live in one non-autoloaded option
 * capped at MAX_ENTRIES; addresses are masked, and email local parts
 * and everything after a URL's host (webhook and bot URLs carry their
 * tokens in the path or query) are cut before storage.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Security\Gr_Ip_Mask;
use GreenPNG\Security\Gr_Request_Inspector;

/**
 * Bounded, redacted debug log.
 */
final class Gr_Debug_Log {

    /** Entry storage; autoload=no. */
    public const OPTION = 'greenpng_debug_log';

    /** Settings key: Unix time the switch turns itself off; 0 when off. */
    public const SETTING_UNTIL = 'debug_log_until';

    /** How long one switch-on lasts. */
    public const DURATION = 7 * DAY_IN_SECONDS;

    /** Newest entries kept. */
    public const MAX_ENTRIES = 200;

    /** Longest stored message. */
    private const MAX_MESSAGE = 300;

    public const LEVEL_INFO    = 'info';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_ERROR   = 'error';

    /**
     * Listens on the modules' error hooks.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'greenpng_adapter_error', array( __CLASS__, 'on_error' ), 10, 2 );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Gr_Request_Inspector::ERROR_HOOK is the literal 'greenpng_inspector_error'; the sniff cannot resolve class constants.
        add_action( Gr_Request_Inspector::ERROR_HOOK, array( __CLASS__, 'on_error' ), 10, 2 );
    }

    /**
     * Whether entries are being recorded now.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (int) ( new Gr_Settings() )->get( self::SETTING_UNTIL, 0 ) > time();
    }

    /**
     * When the current switch-on ends; 0 when off.
     *
     * @return int
     */
    public static function until(): int {
        $until = (int) ( new Gr_Settings() )->get( self::SETTING_UNTIL, 0 );

        return $until > time() ? $until : 0;
    }

    /**
     * Switches recording on for DURATION, or off.
     *
     * @param bool $on Desired state.
     * @return void
     */
    public static function set_enabled( bool $on ): void {
        ( new Gr_Settings() )->set( self::SETTING_UNTIL, $on ? time() + self::DURATION : 0 );
    }

    /**
     * Error-hook listener: one error entry per reported throwable.
     *
     * @param mixed $source Module or check id that caught the error.
     * @param mixed $error  The caught throwable.
     * @return void
     */
    public static function on_error( $source, $error = null ): void {
        if ( ! $error instanceof \Throwable ) {
            return;
        }

        self::record(
            self::LEVEL_ERROR,
            is_string( $source ) ? $source : 'unknown',
            get_class( $error ) . ': ' . $error->getMessage() . ' (' . basename( $error->getFile() ) . ':' . (string) $error->getLine() . ')'
        );
    }

    /**
     * Appends one entry when recording is on.
     *
     * @param string $level   One of the LEVEL_* constants.
     * @param string $source  Short origin label, e.g. 'http:ga4_mp'.
     * @param string $message Human-readable detail; redacted here.
     * @return void
     */
    public static function record( string $level, string $source, string $message ): void {
        if ( ! self::enabled() ) {
            return;
        }

        $entries = self::entries();
        array_unshift(
            $entries,
            array(
                'time'    => time(),
                'level'   => in_array( $level, array( self::LEVEL_INFO, self::LEVEL_WARNING, self::LEVEL_ERROR ), true ) ? $level : self::LEVEL_INFO,
                'source'  => substr( sanitize_key( str_replace( ':', '-', $source ) ), 0, 60 ),
                'message' => self::redact( $message ),
            )
        );

        update_option( self::OPTION, array_slice( $entries, 0, self::MAX_ENTRIES ), false );
    }

    /**
     * Stored entries, newest first.
     *
     * @return list<array{time: int, level: string, source: string, message: string}>
     */
    public static function entries(): array {
        $stored = get_option( self::OPTION, array() );
        if ( ! is_array( $stored ) ) {
            return array();
        }

        $out = array();
        foreach ( $stored as $entry ) {
            if ( is_array( $entry ) && isset( $entry['time'], $entry['level'], $entry['source'], $entry['message'] ) ) {
                $out[] = array(
                    'time'    => (int) $entry['time'],
                    'level'   => (string) $entry['level'],
                    'source'  => (string) $entry['source'],
                    'message' => (string) $entry['message'],
                );
            }
        }

        return $out;
    }

    /**
     * Empties the log.
     *
     * @return void
     */
    public static function clear(): void {
        delete_option( self::OPTION );
    }

    /**
     * Strips what must not be stored: URL paths and queries, email
     * local parts, the last segment of every address, and excess length.
     *
     * @param string $message Raw message.
     * @return string
     */
    public static function redact( string $message ): string {
        $message = (string) preg_replace( '#(https?://[^/\s?\#]+)[/?\#]\S*#i', '$1/…', $message );
        $message = (string) preg_replace( '/[A-Za-z0-9._%+\-]+@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/', '***@$1', $message );
        $message = (string) preg_replace_callback(
            '/(?<![\w.:])(?:\d{1,3}\.){3}\d{1,3}(?![\w.])|(?<![\w:])[0-9A-Fa-f]{0,4}(?::[0-9A-Fa-f]{0,4}){2,7}(?![\w:])/',
            static function ( array $found ): string {
                $masked = Gr_Ip_Mask::mask( $found[0] );

                return '' === $masked ? $found[0] : $masked;
            },
            $message
        );
        $message = trim( (string) preg_replace( '/\s+/', ' ', $message ) );

        if ( mb_strlen( $message ) > self::MAX_MESSAGE ) {
            $message = mb_substr( $message, 0, self::MAX_MESSAGE ) . '…';
        }

        return $message;
    }
}
