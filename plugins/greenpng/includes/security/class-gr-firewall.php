<?php
/**
 * Firewall front door: runs before the detectors on every front-end
 * request and carries out the rule verdict — allow, tag, challenge,
 * block, or temporary ban — plus the owner's static bans and the
 * automatic ban for addresses that keep getting refused.
 *
 * Allow-listed addresses and allow rules skip every check that
 * follows, header and device analysis included. Logged-in users skip
 * the header and device analysis (their browsers already proved
 * themselves at login) but not the address rules. Monitor-mode
 * matches are logged at most once per address, rule, and hour, so a
 * site-wide monitor rule never costs a database write per request.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Counter;
use GreenPNG\Core\Gr_Request;
use GreenPNG\Storage\Gr_Security_Log_Repository;

/**
 * Enforces firewall verdicts.
 */
final class Gr_Firewall {

    /** Reason prefix of temporary bans the firewall issues; these are enforced in every action mode. */
    public const BAN_PREFIX = 'firewall: ';

    /** Log rule id of automatic bans. */
    public const AUTOBAN_RULE = 'fw_autoban';

    /** Log rule id of solved challenges. */
    public const PASSED_RULE = 'fw_challenge_passed';

    /**
     * Runs the front door for the current request.
     *
     * @return bool True when the request may continue to the detectors.
     */
    public static function front_door(): bool {
        $ip     = Gr_Ip_Resolver::resolve();
        $ua     = Gr_Request::user_agent();
        $path   = Gr_Request::path();
        $method = Gr_Challenge::method_of_request();

        $solved = Gr_Challenge::handle_submission( $ip, $ua );
        if ( true === $solved ) {
            self::log( $ip, self::PASSED_RULE, $path, $ua, Gr_Challenge::method(), 'allowed' );
            self::redirect_back();
        }

        $eval = Gr_Ip_Policy_Manager::evaluate( $ip, $path, $ua, self::profile( $ua ), $method );
        self::record_monitored( $ip, $path, $ua, $eval['monitored'] );

        switch ( $eval['action'] ) {
            case Gr_Ip_Policy_Manager::ACTION_ALLOW_SPIDER:
                return true;

            case Gr_Ip_Policy_Manager::ACTION_ALLOW:
                if ( '' !== $eval['policy_id'] ) {
                    return false;
                }
                break;

            case Gr_Ip_Policy_Manager::ACTION_BLOCK_403:
                self::alert( $ip, $eval, 'blocked' );
                self::deny( $ip, $eval['policy_id'], $eval['reason'] );

                return false;

            case Gr_Ip_Policy_Manager::ACTION_TEMP_BAN:
                Gr_Temp_Bans::block( $ip, self::BAN_PREFIX . $eval['reason'], $eval['temp_ban_hours'] * HOUR_IN_SECONDS );
                self::alert( $ip, $eval, 'temp_banned' );
                self::deny( $ip, $eval['policy_id'], $eval['reason'] );

                return false;

            case Gr_Ip_Policy_Manager::ACTION_CHALLENGE:
                if ( Gr_Challenge::has_pass( $ip, $ua ) ) {
                    break;
                }
                if ( in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
                    self::log( $ip, $eval['policy_id'], $path, $ua, $eval['reason'], 'challenged' );
                    if ( false === $solved ) {
                        self::strike( $ip );
                    }
                    Gr_Challenge::render( $ip, false === $solved );
                }
                self::deny( $ip, $eval['policy_id'], 'challenge required: ' . $eval['reason'] );

                return false;

            case Gr_Ip_Policy_Manager::ACTION_TAG_ONLY:
                self::log_once( $ip, $eval['policy_id'], $path, $ua, $eval['reason'], 'tagged' );
                break;
        }

        if ( Gr_Access_Rules::is_static_banned( $ip ) ) {
            self::deny( $ip, 'ip_ban', 'static ban rule' );

            return false;
        }

        if ( Gr_Temp_Bans::is_locked( $ip ) && self::lock_denies_site( Gr_Temp_Bans::lock_reason( $ip ) ) ) {
            self::deny( $ip, 'temp_ban', 'temporary lock' );

            return false;
        }

        return ! Gr_Access_Rules::is_url_allowed( $path );
    }

    /**
     * Whether a temporary lock shuts the whole site: firewall bans
     * always do, login lockouts never do (the sign-in gate enforces
     * them), and the trap locks follow security_action_mode.
     *
     * @param string $reason Stored lock reason.
     * @return bool
     */
    public static function lock_denies_site( string $reason ): bool {
        if ( 0 === strpos( $reason, self::BAN_PREFIX ) ) {
            return true;
        }
        if ( 0 === strpos( $reason, Gr_Login_Protection::LOCK_PREFIX ) ) {
            return false;
        }

        return 'block' === greenpng()->settings()->get( 'security_action_mode' );
    }

    /**
     * The header profile the rules see: the full analysis, or a
     * neutral one when analysis is off or a logged-in user skips it.
     *
     * @param string $ua User agent.
     * @return array<string, mixed>
     */
    public static function profile( string $ua ): array {
        $settings = greenpng()->settings();
        $skip     = 1 === (int) $settings->get( 'firewall_skip_logged_in' ) && is_user_logged_in();

        if ( 1 !== (int) $settings->get( 'firewall_header_checks' ) || $skip ) {
            return Gr_Request_Profile::neutral( $ua );
        }

        return Gr_Request_Profile::current();
    }

    /**
     * Counts one refusal against an address and bans it for a while
     * once the count reaches the threshold inside the window.
     *
     * @param string $ip Client address.
     * @return bool Whether this strike banned the address.
     */
    public static function strike( string $ip ): bool {
        $settings = greenpng()->settings();
        if ( 1 !== (int) $settings->get( 'firewall_autoban' ) || Gr_Temp_Bans::is_locked( $ip ) || Gr_Access_Rules::is_trusted_ip( $ip ) ) {
            return false;
        }

        $threshold = max( 3, min( 1000, (int) $settings->get( 'firewall_autoban_threshold' ) ) );
        $window    = max( 1, min( 1440, (int) $settings->get( 'firewall_autoban_window' ) ) );
        $hours     = max( 1, min( 720, (int) $settings->get( 'firewall_autoban_hours' ) ) );

        $counter = 'fw_strike_' . md5( $ip );
        if ( Gr_Counter::increment( $counter, $window * MINUTE_IN_SECONDS ) < $threshold ) {
            return false;
        }
        Gr_Counter::reset( $counter );

        $reason = sprintf( '%1$d refused requests in %2$d minutes', $threshold, $window );
        Gr_Temp_Bans::block( $ip, self::BAN_PREFIX . $reason, $hours * HOUR_IN_SECONDS );
        self::log( $ip, self::AUTOBAN_RULE, Gr_Request::path(), Gr_Request::user_agent(), $reason, 'temp_banned' );
        self::alert(
            $ip,
            array(
                'policy_name' => 'Automatic ban',
                'provider'    => '',
                'reason'      => $reason,
            ),
            'temp_banned'
        );

        return true;
    }

    /**
     * Refuses the request with a 403. The refusal is logged under its
     * rule, counts toward the automatic ban, and never feeds the
     * conclusions channel.
     *
     * @param string $ip     Client address.
     * @param string $rule   Rule id.
     * @param string $reason Reason.
     * @return void
     */
    public static function deny( string $ip, string $rule, string $reason ): void {
        self::log( $ip, $rule, Gr_Request::path(), Gr_Request::user_agent(), $reason, 'blocked' );
        self::strike( $ip );

        $site = (string) get_bloginfo( 'name' );
        wp_die( wp_kses_post( self::denial_page( $ip ) ), esc_html( '' !== $site ? $site : __( 'Access denied.', 'greenpng' ) ), array( 'response' => 403 ) );
    }

    /**
     * The refusal a visitor sees: what happened, and the two facts the
     * site owner needs to find the entry in the firewall log. The
     * address is the visitor's own, shown only to that visitor.
     *
     * @param string $ip Client address.
     * @return string HTML for wp_die.
     */
    public static function denial_page( string $ip ): string {
        return '<h1>' . esc_html__( 'Access denied.', 'greenpng' ) . '</h1>'
            . '<p>' . esc_html__( 'This website\'s firewall refused this request.', 'greenpng' ) . '</p>'
            . '<p>' . esc_html__( 'If you think this is a mistake, contact the site owner and give them these details:', 'greenpng' ) . '</p>'
            . '<p id="greenpng-denial-details"><code>' . esc_html(
                sprintf(
                    /* translators: 1: visitor IP address, 2: UTC date and time. */
                    __( 'Address %1$s · %2$s UTC', 'greenpng' ),
                    $ip,
                    gmdate( 'Y-m-d H:i:s' )
                )
            ) . '</code></p>';
    }

    /**
     * Logs monitor-mode matches, once per address, rule, and hour.
     *
     * @param string                                                                       $ip        Client address.
     * @param string                                                                       $path      Request path.
     * @param string                                                                       $ua        User agent.
     * @param array<int, array{id: string, name: string, action: string, reason?: string}> $monitored Matches.
     * @return void
     */
    private static function record_monitored( string $ip, string $path, string $ua, array $monitored ): void {
        foreach ( $monitored as $hit ) {
            $reason = 'would ' . $hit['action'] . ': ' . $hit['name'] . ( isset( $hit['reason'] ) && '' !== $hit['reason'] ? ' (' . $hit['reason'] . ')' : '' );
            self::log_once( $ip, $hit['id'], $path, $ua, $reason, 'monitored' );
        }
    }

    /**
     * Logs a row at most once per address, rule, and hour.
     *
     * @param string $ip     Client address.
     * @param string $rule   Rule id.
     * @param string $path   Path.
     * @param string $ua     User agent.
     * @param string $reason Reason.
     * @param string $action Outcome word.
     * @return void
     */
    private static function log_once( string $ip, string $rule, string $path, string $ua, string $reason, string $action ): void {
        $key = 'greenpng_fwl_' . md5( $ip . '|' . $rule . '|' . $action );
        if ( false !== get_transient( $key ) ) {
            return;
        }
        set_transient( $key, 1, HOUR_IN_SECONDS );
        self::log( $ip, $rule, $path, $ua, $reason, $action );
    }

    /**
     * One security log row.
     *
     * @param string $ip     Client address.
     * @param string $rule   Rule id.
     * @param string $path   Path.
     * @param string $ua     User agent.
     * @param string $reason Reason.
     * @param string $action Outcome word.
     * @return void
     */
    private static function log( string $ip, string $rule, string $path, string $ua, string $reason, string $action ): void {
        ( new Gr_Security_Log_Repository() )->log( $ip, '' !== $rule ? $rule : 'firewall', $path, $ua, $reason, 0, $action );
    }

    /**
     * Sends the visitor back to the URL they asked for after a solved challenge.
     *
     * @return void
     */
    private static function redirect_back(): void {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
        $uri = 0 === strpos( $uri, '/' ) && 0 !== strpos( $uri, '//' ) ? $uri : '/';

        wp_safe_redirect( wp_validate_redirect( $uri, home_url( '/' ) ), 303 );
        exit;
    }

    /**
     * Emits a security alert on the event bus.
     *
     * @param string               $ip      Client IP.
     * @param array<string, mixed> $verdict Policy evaluation result.
     * @param string               $action  Action word.
     * @return void
     */
    private static function alert( string $ip, array $verdict, string $action ): void {
        if ( ! function_exists( 'greenpng_dispatch_event' ) ) {
            return;
        }

        try {
            greenpng_dispatch_event(
                'security_alert',
                array(
                    'alert_type'   => 'ip_blocked',
                    'ip'           => $ip,
                    'policy_name'  => $verdict['policy_name'] ?? '',
                    'provider'     => $verdict['provider'] ?? '',
                    'action_taken' => $action,
                    'reason'       => $verdict['reason'] ?? '',
                )
            );
        } catch ( \Throwable $error ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the literal 'greenpng_inspector_error'; the sniff cannot resolve class constants.
            do_action( Gr_Request_Inspector::ERROR_HOOK, 'security_alert', $error );
        }
    }
}
