<?php
/**
 * Challenge page for firewall rules with the challenge action. The
 * visitor gets a small page instead of the site; solving it sets a
 * signed pass cookie bound to the address and user agent, and the
 * site opens for the configured hours.
 *
 * Two methods: a built-in proof of work (the browser computes a
 * SHA-256 puzzle in about a second — scripts without a JavaScript
 * engine cannot pass, and nothing leaves the site), or the Turnstile
 * or hCaptcha widget when the owner configured one. Only GET and HEAD
 * requests can show the page; any other method without a pass is
 * refused.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Core\Gr_Siteverify;

/**
 * Issues and checks challenge passes.
 */
final class Gr_Challenge {

    /** Pass cookie name. */
    public const COOKIE = 'greenpng_pass';

    /** Form marker field. */
    public const FIELD = 'greenpng_challenge';

    /** Leading zero bits the proof of work must reach. */
    public const DIFFICULTY = 16;

    /** Seconds a puzzle stays solvable. */
    private const SEED_TTL = 600;

    /**
     * Whether the request carries a valid pass.
     *
     * @param string $ip Client address.
     * @param string $ua User agent.
     * @return bool
     */
    public static function has_pass( string $ip, string $ua ): bool {
        $raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
        $raw = (string) $raw;
        if ( 1 !== preg_match( '/^(\d{10})\.([a-f0-9]{64})$/', $raw, $hit ) ) {
            return false;
        }

        return (int) $hit[1] >= time() && hash_equals( self::sign( 'pass|' . $hit[1] . '|' . $ip . '|' . md5( $ua ) ), $hit[2] );
    }

    /**
     * The pass cookie value for an address and user agent.
     *
     * @param string $ip      Client address.
     * @param string $ua      User agent.
     * @param int    $expires Expiry timestamp.
     * @return string
     */
    public static function pass_value( string $ip, string $ua, int $expires ): string {
        return $expires . '.' . self::sign( 'pass|' . $expires . '|' . $ip . '|' . md5( $ua ) );
    }

    /**
     * A fresh puzzle seed for an address.
     *
     * @param string $ip Client address.
     * @return string
     */
    public static function seed( string $ip ): string {
        $expires = time() + self::SEED_TTL;
        $nonce   = bin2hex( random_bytes( 8 ) );

        return $expires . '.' . $nonce . '.' . substr( self::sign( 'seed|' . $expires . '|' . $nonce . '|' . $ip ), 0, 32 );
    }

    /**
     * Whether a proof of work answers a seed issued to this address.
     *
     * @param string $ip     Client address.
     * @param string $seed   Seed from the page.
     * @param string $answer Counter the browser found.
     * @return bool
     */
    public static function check_work( string $ip, string $seed, string $answer ): bool {
        if ( 1 !== preg_match( '/^(\d{10})\.([a-f0-9]{16})\.([a-f0-9]{32})$/', $seed, $hit ) || 1 !== preg_match( '/^\d{1,12}$/', $answer ) ) {
            return false;
        }
        if ( (int) $hit[1] < time() || ! hash_equals( substr( self::sign( 'seed|' . $hit[1] . '|' . $hit[2] . '|' . $ip ), 0, 32 ), $hit[3] ) ) {
            return false;
        }

        return self::leading_zero_bits( hash( 'sha256', $seed . ':' . $answer, true ) ) >= self::DIFFICULTY;
    }

    /**
     * Leading zero bits of a binary string.
     *
     * @param string $bin Binary digest.
     * @return int
     */
    public static function leading_zero_bits( string $bin ): int {
        $bits = 0;
        $len  = strlen( $bin );
        for ( $i = 0; $i < $len; $i++ ) {
            $byte = ord( $bin[ $i ] );
            if ( 0 === $byte ) {
                $bits += 8;
                continue;
            }
            while ( 0 === ( $byte & 0x80 ) ) {
                ++$bits;
                $byte <<= 1;
            }
            break;
        }

        return $bits;
    }

    /**
     * The method in use: 'captcha' when the owner chose it and a
     * provider is configured, otherwise the built-in proof of work.
     *
     * @return string
     */
    public static function method(): string {
        return 'captcha' === greenpng()->settings()->get( 'firewall_challenge' ) && '' !== Gr_Progressive_Verification::active_provider() ? 'captcha' : 'pow';
    }

    /**
     * Handles a challenge form submission, if this request is one.
     *
     * @param string $ip Client address.
     * @param string $ua User agent.
     * @return bool|null True when solved (the pass cookie is set), false when it failed, null when no submission.
     */
    public static function handle_submission( string $ip, string $ua ): ?bool {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the challenge form is anonymous by design; the signed, address-bound seed or the provider token is its proof.
        if ( ! isset( $_POST[ self::FIELD ] ) || 'POST' !== self::method_of_request() ) {
            return null;
        }

        if ( 'captcha' === self::method() ) {
            $provider = Gr_Progressive_Verification::active_provider();
            $field    = Gr_Siteverify::token_field( $provider );
            $token    = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
            $solved   = '' !== $token && 'ok' === Gr_Siteverify::verify( $provider, (string) $token, $ip );
        } else {
            $seed   = isset( $_POST['greenpng_seed'] ) ? sanitize_text_field( wp_unslash( $_POST['greenpng_seed'] ) ) : '';
            $answer = isset( $_POST['greenpng_answer'] ) ? sanitize_text_field( wp_unslash( $_POST['greenpng_answer'] ) ) : '';
            $solved = self::check_work( $ip, (string) $seed, (string) $answer );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( $solved ) {
            $hours   = max( 1, min( 168, (int) greenpng()->settings()->get( 'firewall_pass_hours' ) ) );
            $expires = time() + $hours * HOUR_IN_SECONDS;
            if ( ! headers_sent() ) {
                setcookie(
                    self::COOKIE,
                    self::pass_value( $ip, $ua, $expires ),
                    array(
                        'expires'  => $expires,
                        'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
                        'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
                        'secure'   => is_ssl(),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    )
                );
            }
            $_COOKIE[ self::COOKIE ] = self::pass_value( $ip, $ua, $expires );
        }

        return $solved;
    }

    /**
     * The request method, upper-case.
     *
     * @return string
     */
    public static function method_of_request(): string {
        return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
    }

    /**
     * Sends the challenge page and ends the request.
     *
     * @param string $ip     Client address.
     * @param bool   $failed Whether the previous attempt failed.
     * @return void
     */
    public static function render( string $ip, bool $failed = false ): void {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the shared signal page cache plugins read; a prefixed name would be ignored.
        }
        nocache_headers();
        if ( ! headers_sent() ) {
            status_header( 403 );
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'X-Robots-Tag: noindex, nofollow' );
        }

        echo self::page( $ip, $failed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page() escapes every value it prints.
        exit;
    }

    /**
     * The challenge page HTML.
     *
     * @param string $ip     Client address.
     * @param bool   $failed Whether the previous attempt failed.
     * @return string
     */
    public static function page( string $ip, bool $failed = false ): string {
        $method   = self::method();
        $provider = 'captcha' === $method ? Gr_Progressive_Verification::active_provider() : '';

        $html  = '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . esc_html__( 'Checking your browser', 'greenpng' ) . '</title>';
        $html .= '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f6f7f7;color:#1d2327;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}.box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:32px;max-width:420px;text-align:center}.err{color:#b32d2e}button{font-size:15px;padding:8px 20px;cursor:pointer}</style></head><body><div class="box">';
        $html .= '<h1 style="font-size:20px">' . esc_html( get_bloginfo( 'name' ) ) . '</h1>';
        $html .= '<p>' . esc_html__( 'Please wait a moment while we check that you are a visitor and not an automated program.', 'greenpng' ) . '</p>';
        if ( $failed ) {
            $html .= '<p class="err">' . esc_html__( 'The check did not pass. Please try again.', 'greenpng' ) . '</p>';
        }

        $html .= '<form method="post" action="" id="greenpng-challenge" data-difficulty="' . esc_attr( (string) self::DIFFICULTY ) . '">';
        $html .= '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="1">';

        if ( '' !== $provider ) {
            $html .= Gr_Progressive_Verification::widget_markup( $provider, Gr_Progressive_Verification::site_key( $provider ) );
            $html .= '<p><button type="submit">' . esc_html__( 'Continue', 'greenpng' ) . '</button></p>';
        } else {
            $html .= '<input type="hidden" name="greenpng_seed" value="' . esc_attr( self::seed( $ip ) ) . '">';
            $html .= '<input type="hidden" name="greenpng_answer" value="">';
            $html .= '<p id="greenpng-challenge-status">' . esc_html__( 'Checking…', 'greenpng' ) . '</p>';
        }
        $html .= '<noscript><p class="err">' . esc_html__( 'Please enable JavaScript to continue.', 'greenpng' ) . '</p></noscript>';
        $html .= '</form></div>';

        if ( '' !== $provider ) {
            $url = Gr_Siteverify::PROVIDER_TURNSTILE === $provider
                // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the Turnstile widget is the third-party service itself and Cloudflare only supports loading it from this URL; it loads only after the owner enables Turnstile, enters keys, and picks it as the challenge method (disclosed in readme).
                ? 'https://challenges.cloudflare.com/turnstile/v0/api.js'
                : 'https://js.hcaptcha.com/1/api.js';
            $html .= wp_get_script_tag(
                array(
                    'src'   => $url,
                    'async' => true,
                    'defer' => true,
                )
            );
        } else {
            $html .= wp_get_script_tag(
                array(
                    'src' => GREENPNG_PLUGIN_URL . 'assets/js/gr-challenge.js?ver=' . rawurlencode( GREENPNG_VERSION ),
                )
            );
        }
        $html .= '</body></html>';

        return $html;
    }

    /**
     * HMAC with a key derived from the site's salts.
     *
     * @param string $data Data.
     * @return string Hex digest.
     */
    private static function sign( string $data ): string {
        return hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . '|greenpng-challenge' );
    }
}
