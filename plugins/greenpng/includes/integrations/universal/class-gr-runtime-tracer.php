<?php
/**
 * Universal dynamic runtime tracer: captures live hooks executed by a
 * specific target plugin using callstack path isolation, recording
 * the chronological event flow and real user identities.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Integrations\Universal;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Sandboxed live hook recorder for any WordPress plugin.
 */
final class Gr_Runtime_Tracer {

    /** Transient key for active tracing session config. */
    public const OPTION_SESSION = 'greenpng_tracer_session';

    /** Transient key for recorded trace events buffer. */
    public const OPTION_BUFFER = 'greenpng_tracer_buffer';

    /** Maximum events held in the trace buffer. */
    public const MAX_EVENTS = 100;

    /** System/noisy hooks to bypass without backtrace inspection. */
    private const NOISY_HOOKS = array(
        'gettext',
        'ngettext',
        'sanitize_key',
        'sanitize_title',
        'query',
        'pre_get_posts',
        'posts_selection',
        'the_posts',
        'shutdown',
        'wp_loaded',
        'set_current_user',
    );

    /**
     * In-memory memoized session for the current request.
     *
     * @var array<string, mixed>|null|false
     */
    private static $cached_session = null;

    /**
     * Registers the runtime tracer hook into WordPress if an active session exists.
     *
     * @return void
     */
    public static function register_hooks(): void {
        if ( ! self::is_active() ) {
            return;
        }

        add_action(
            'all',
            static function ( ...$args ): void {
                if ( empty( $args ) ) {
                    return;
                }
                $hook = (string) array_shift( $args );
                self::on_any_hook( $hook, $args );
            },
            9999,
            10
        );
    }

    /**
     * Starts a live tracing session for a target plugin.
     *
     * @param string $plugin_slug Target plugin directory name.
     * @param int    $duration    Session validity in seconds (default 300).
     * @return bool
     */
    public static function start( string $plugin_slug, int $duration = 300 ): bool {
        $clean = trim( str_replace( array( '..', "\0" ), '', $plugin_slug ) );
        // A slug names exactly one directory below the plugins root; '.'
        // or a path would widen the trace to unrelated code.
        if ( '' === $clean || '.' === $clean || false !== strpbrk( $clean, '/\\' ) ) {
            return false;
        }

        $dir = defined( 'WP_PLUGIN_DIR' ) ? realpath( WP_PLUGIN_DIR . '/' . $clean ) : '';
        if ( ! $dir || ! is_dir( $dir ) ) {
            return false;
        }

        $now     = microtime( true );
        $session = array(
            'target_slug' => $clean,
            'target_dir'  => $dir,
            'user_id'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
            'started_at'  => $now,
            'expires_at'  => $now + $duration,
        );

        update_option( self::OPTION_SESSION, $session, false );
        update_option( self::OPTION_BUFFER, array(), false );
        self::$cached_session = $session;

        return true;
    }

    /**
     * Checks if a live tracing session is currently active.
     *
     * @return bool
     */
    public static function is_active(): bool {
        if ( null !== self::$cached_session ) {
            return false !== self::$cached_session;
        }

        $session = get_option( self::OPTION_SESSION, null );
        if ( ! is_array( $session ) ) {
            self::$cached_session = false;
            return false;
        }

        $expires = (float) ( $session['expires_at'] ?? 0 );
        if ( microtime( true ) > $expires ) {
            self::stop();
            self::$cached_session = false;
            return false;
        }

        self::$cached_session = $session;
        return true;
    }

    /**
     * Polls the current live buffer without stopping the session.
     *
     * @return array<string, mixed>
     */
    public static function poll(): array {
        $session = get_option( self::OPTION_SESSION, null );
        $buffer  = get_option( self::OPTION_BUFFER, array() );

        return array(
            'is_active'   => self::is_active(),
            'target_slug' => is_array( $session ) ? (string) ( $session['target_slug'] ?? '' ) : '',
            'count'       => is_array( $buffer ) ? count( $buffer ) : 0,
            'events'      => is_array( $buffer ) ? $buffer : array(),
        );
    }

    /**
     * Stops the tracing session and returns the recorded event timeline.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function stop(): array {
        $buffer = get_option( self::OPTION_BUFFER, array() );
        delete_option( self::OPTION_SESSION );
        delete_option( self::OPTION_BUFFER );
        self::$cached_session = false;

        return is_array( $buffer ) ? $buffer : array();
    }

    /**
     * Core handler triggered by add_action('all').
     *
     * @param string            $hook Hook name.
     * @param array<int, mixed> $args Hook arguments.
     * @return void
     */
    private static function on_any_hook( string $hook, array $args ): void {
        if ( in_array( $hook, self::NOISY_HOOKS, true ) ) {
            return;
        }

        $session = self::$cached_session;
        if ( ! is_array( $session ) || empty( $session['target_dir'] ) ) {
            return;
        }

        $target_dir = rtrim( (string) $session['target_dir'], '/\\' ) . DIRECTORY_SEPARATOR;

        // Inspect callstack to ensure this hook originated inside the target plugin.
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- attribution, not debugging output: only runs during an admin-started trace session (nonce + manage_options, expires after 300 s), args are not captured, and only the file/line of the first frame inside the traced plugin is kept.
        $backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 8 );
        $origin    = null;

        foreach ( $backtrace as $frame ) {
            $file = isset( $frame['file'] ) ? (string) $frame['file'] : '';
            if ( '' !== $file && 0 === strpos( $file, $target_dir ) ) {
                $origin = array(
                    'file' => substr( $file, strlen( $target_dir ) ),
                    'line' => isset( $frame['line'] ) ? (int) $frame['line'] : 0,
                );
                break;
            }
        }

        if ( null === $origin ) {
            return;
        }

        // Hook originated inside the target plugin! Capture event.
        $actor   = Gr_Actor_Extractor::extract( $args );
        $now     = microtime( true );
        $started = (float) ( $session['started_at'] ?? $now );
        $rel_sec = round( $now - $started, 3 );

        $entry = array(
            'timestamp'  => $now,
            'rel_time'   => sprintf( '+%0.3fs', $rel_sec ),
            'hook'       => $hook,
            'file'       => $origin['file'],
            'line'       => $origin['line'],
            'actor_type' => $actor['actor_type'],
            'actor_id'   => $actor['actor_id'],
            'email'      => $actor['email'],
            'is_guest'   => $actor['is_guest'],
            'args_count' => count( $args ),
        );

        self::append_buffer( $entry );
    }

    /**
     * Appends an entry to the trace buffer in options/transients.
     *
     * @param array<string, mixed> $entry New event entry.
     * @return void
     */
    private static function append_buffer( array $entry ): void {
        $buffer = get_option( self::OPTION_BUFFER, array() );
        if ( ! is_array( $buffer ) ) {
            $buffer = array();
        }

        if ( count( $buffer ) >= self::MAX_EVENTS ) {
            array_shift( $buffer );
        }

        $buffer[] = $entry;
        update_option( self::OPTION_BUFFER, $buffer, false );
    }
}
