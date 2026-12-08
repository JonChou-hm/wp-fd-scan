<?php
/**
 * Request profile: what the request headers say about the client.
 * The user agent is parsed into browser, version, operating system,
 * and device type, and the headers are checked against what that
 * browser really sends. Each inconsistency is a named signal with a
 * weight; the weights add up to a 0-100 score. The profile is a pure
 * function of the server variables, so it runs in microseconds and
 * never touches the network or the database.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Security;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Parses and scores one request's client headers.
 */
final class Gr_Request_Profile {

    /** Device types. */
    public const DEVICE_DESKTOP = 'desktop';
    public const DEVICE_MOBILE  = 'mobile';
    public const DEVICE_TABLET  = 'tablet';
    public const DEVICE_BOT     = 'bot';
    public const DEVICE_TOOL    = 'tool';
    public const DEVICE_UNKNOWN = 'unknown';

    /** Verdicts by score. */
    public const VERDICT_NORMAL     = 'normal';
    public const VERDICT_SUSPICIOUS = 'suspicious';
    public const VERDICT_BAD        = 'bad';

    /** Score at which a request reads as suspicious. */
    public const SUSPICIOUS_AT = 30;

    /** Score at which a request reads as bad. */
    public const BAD_AT = 60;

    /**
     * HTTP clients and automation frameworks by user-agent token.
     * Real browsers never carry these.
     */
    private const TOOL_PATTERN = '/\b(?:curl|wget|python-requests|python-urllib|python-httpx|aiohttp|httpx|go-http-client|okhttp|java\/|apache-httpclient|libwww-perl|lwp::|php\/\d|guzzlehttp|node-fetch|axios\/|undici|got \(|scrapy|mechanize|httpie|postmanruntime|insomnia|restsharp|winhttp|powershell|zgrab|masscan|nmap|nikto|sqlmap|nuclei|httpclient|dart:io|libcurl|http_request2|colly|feedparser)\b/i';

    /** Headless and automation browsers that announce themselves. */
    private const HEADLESS_PATTERN = '/headlesschrome|phantomjs|slimerjs|electron\/|puppeteer|playwright|selenium|webdriver|cypress/i';

    /** Self-declared crawlers, monitors, and link previewers. */
    private const BOT_PATTERN = '/bot\b|bot\/|crawl|spider|slurp|facebookexternalhit|embedly|preview|monitor|pingdom|uptime|statuscake|feedfetcher|mediapartners|ia_archiver|archive\.org/i';

    /**
     * Signal weights. A request's score is the capped sum of the
     * weights of the signals it raises.
     *
     * @var array<string, int>
     */
    public const WEIGHTS = array(
        'no_ua'              => 50,
        'tool_ua'            => 50,
        'headless_ua'        => 60,
        'malformed_ua'       => 25,
        'outdated_browser'   => 20,
        'no_accept'          => 15,
        'no_accept_language' => 20,
        'no_accept_encoding' => 15,
        'no_fetch_metadata'  => 15,
        'no_client_hints'    => 10,
        'platform_mismatch'  => 30,
        'mobile_mismatch'    => 20,
        'http10'             => 25,
        'ip_host'            => 15,
    );

    /**
     * Oldest major version of each browser that is still in ordinary
     * use; anything older is almost always a script with a stale
     * hard-coded user agent.
     *
     * @var array<string, int>
     */
    private const MIN_VERSION = array(
        'chrome'  => 100,
        'edge'    => 100,
        'firefox' => 100,
        'safari'  => 13,
        'opera'   => 80,
        'samsung' => 15,
    );

    /**
     * This request's profile, built once.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $current = null;

    /**
     * The current request's profile.
     *
     * @return array{ua: string, browser: string, version: int, os: string, device: string, signals: array<int, string>, score: int, verdict: string}
     */
    public static function current(): array {
        if ( null === self::$current ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each header is read as plain text below and only pattern-matched, never output or stored unsanitized.
            self::$current = self::analyze( wp_unslash( $_SERVER ), is_ssl() );
        }

        return self::$current;
    }

    /**
     * Test seam: forget the memoized profile.
     *
     * @return void
     */
    public static function reset(): void {
        self::$current = null;
    }

    /**
     * A profile with the user agent parsed and no header signals, for
     * requests whose headers are not analyzed.
     *
     * @param string $ua User agent.
     * @return array{ua: string, browser: string, version: int, os: string, device: string, signals: array<int, string>, score: int, verdict: string}
     */
    public static function neutral( string $ua ): array {
        $parsed = self::parse_ua( $ua );

        return array(
            'ua'      => $ua,
            'browser' => $parsed['browser'],
            'version' => $parsed['version'],
            'os'      => $parsed['os'],
            'device'  => $parsed['device'],
            'signals' => array(),
            'score'   => 0,
            'verdict' => self::VERDICT_NORMAL,
        );
    }

    /**
     * Profiles one set of server variables.
     *
     * @param array<string, mixed> $server Server variables ($_SERVER shape).
     * @param bool                 $https  Whether the request came over HTTPS.
     * @return array{ua: string, browser: string, version: int, os: string, device: string, signals: array<int, string>, score: int, verdict: string}
     */
    public static function analyze( array $server, bool $https ): array {
        $ua      = self::header( $server, 'HTTP_USER_AGENT' );
        $parsed  = self::parse_ua( $ua );
        $signals = array();

        if ( '' === $ua ) {
            $signals[] = 'no_ua';
        } elseif ( 1 === preg_match( self::HEADLESS_PATTERN, $ua ) ) {
            $signals[] = 'headless_ua';
        } elseif ( 1 === preg_match( self::TOOL_PATTERN, $ua ) ) {
            $signals[] = 'tool_ua';
        }

        if ( '' !== $parsed['browser'] && self::DEVICE_BOT !== $parsed['device'] && self::DEVICE_TOOL !== $parsed['device'] ) {
            $signals = array_merge( $signals, self::browser_signals( $server, $https, $ua, $parsed ) );
        }

        if ( 1 === preg_match( '/^HTTP\/1\.0$/i', self::header( $server, 'SERVER_PROTOCOL' ) ) && '' !== $parsed['browser'] ) {
            $signals[] = 'http10';
        }

        $host = preg_replace( '/:\d+$/', '', self::header( $server, 'HTTP_HOST' ) );
        if ( false !== filter_var( trim( (string) $host, '[]' ), FILTER_VALIDATE_IP ) ) {
            $signals[] = 'ip_host';
        }

        $signals = array_values( array_unique( $signals ) );
        $score   = 0;
        foreach ( $signals as $signal ) {
            $score += self::WEIGHTS[ $signal ] ?? 0;
        }
        $score = min( 100, $score );

        if ( $score >= self::BAD_AT ) {
            $verdict = self::VERDICT_BAD;
        } elseif ( $score >= self::SUSPICIOUS_AT ) {
            $verdict = self::VERDICT_SUSPICIOUS;
        } else {
            $verdict = self::VERDICT_NORMAL;
        }

        return array(
            'ua'      => $ua,
            'browser' => $parsed['browser'],
            'version' => $parsed['version'],
            'os'      => $parsed['os'],
            'device'  => $parsed['device'],
            'signals' => $signals,
            'score'   => $score,
            'verdict' => $verdict,
        );
    }

    /**
     * Browser, major version, operating system, and device type from a
     * user agent.
     *
     * @param string $ua User agent.
     * @return array{browser: string, version: int, os: string, device: string}
     */
    public static function parse_ua( string $ua ): array {
        $out = array(
            'browser' => '',
            'version' => 0,
            'os'      => '',
            'device'  => self::DEVICE_UNKNOWN,
        );
        if ( '' === $ua ) {
            return $out;
        }

        if ( 1 === preg_match( self::HEADLESS_PATTERN, $ua ) || 1 === preg_match( self::TOOL_PATTERN, $ua ) ) {
            $out['device'] = self::DEVICE_TOOL;

            return $out;
        }
        if ( 1 === preg_match( self::BOT_PATTERN, $ua ) ) {
            $out['device'] = self::DEVICE_BOT;

            return $out;
        }

        $browsers = array(
            'edge'    => '/\bEdg(?:e|A|iOS)?\/(\d+)/',
            'opera'   => '/\b(?:OPR|OPiOS)\/(\d+)/',
            'samsung' => '/\bSamsungBrowser\/(\d+)/',
            'firefox' => '/\b(?:Firefox|FxiOS)\/(\d+)/',
            'chrome'  => '/\b(?:Chrome|CriOS)\/(\d+)/',
            'safari'  => '/\bVersion\/(\d+)(?:\.\d+)*.*\bSafari\//',
            'ie'      => '/\b(?:MSIE |rv:(?=\d+\.\d+\) like Gecko))(\d+)/',
        );
        foreach ( $browsers as $name => $pattern ) {
            if ( 1 === preg_match( $pattern, $ua, $hit ) ) {
                $out['browser'] = $name;
                $out['version'] = (int) $hit[1];
                break;
            }
        }

        if ( 1 === preg_match( '/iPhone|iPad|iPod/', $ua ) ) {
            $out['os'] = 'ios';
        } elseif ( 1 === preg_match( '/Android/', $ua ) ) {
            $out['os'] = 'android';
        } elseif ( 1 === preg_match( '/HarmonyOS|OpenHarmony/', $ua ) ) {
            $out['os'] = 'harmonyos';
        } elseif ( 1 === preg_match( '/Windows/', $ua ) ) {
            $out['os'] = 'windows';
        } elseif ( 1 === preg_match( '/CrOS/', $ua ) ) {
            $out['os'] = 'chromeos';
        } elseif ( 1 === preg_match( '/Mac OS X|Macintosh/', $ua ) ) {
            $out['os'] = 'macos';
        } elseif ( 1 === preg_match( '/Linux|X11/', $ua ) ) {
            $out['os'] = 'linux';
        }

        if ( '' === $out['browser'] ) {
            return $out;
        }

        if ( 1 === preg_match( '/iPad|Tablet|Tab\b/', $ua ) || ( 'android' === $out['os'] && 1 !== preg_match( '/Mobile/', $ua ) ) ) {
            $out['device'] = self::DEVICE_TABLET;
        } elseif ( 1 === preg_match( '/Mobi|iPhone|iPod|Android.*Mobile|HarmonyOS.*Phone/', $ua ) ) {
            $out['device'] = self::DEVICE_MOBILE;
        } else {
            $out['device'] = self::DEVICE_DESKTOP;
        }

        return $out;
    }

    /**
     * Header checks for a request whose user agent claims a browser.
     *
     * @param array<string, mixed>                                             $server Server variables.
     * @param bool                                                             $https  HTTPS request.
     * @param string                                                           $ua     User agent.
     * @param array{browser: string, version: int, os: string, device: string} $parsed Parsed user agent.
     * @return array<int, string>
     */
    private static function browser_signals( array $server, bool $https, string $ua, array $parsed ): array {
        $signals = array();
        $browser = $parsed['browser'];
        $version = $parsed['version'];

        if ( 0 !== strpos( $ua, 'Mozilla/5.0 ' ) || ( 'chrome' === $browser && false === strpos( $ua, 'Safari/' ) ) ) {
            $signals[] = 'malformed_ua';
        }
        if ( 'ie' === $browser || ( isset( self::MIN_VERSION[ $browser ] ) && $version > 0 && $version < self::MIN_VERSION[ $browser ] ) ) {
            $signals[] = 'outdated_browser';
        }

        if ( '' === self::header( $server, 'HTTP_ACCEPT' ) ) {
            $signals[] = 'no_accept';
        }
        if ( '' === self::header( $server, 'HTTP_ACCEPT_LANGUAGE' ) ) {
            $signals[] = 'no_accept_language';
        }
        if ( '' === self::header( $server, 'HTTP_ACCEPT_ENCODING' ) ) {
            $signals[] = 'no_accept_encoding';
        }

        // Fetch metadata and client hints are sent only to secure origins.
        if ( $https ) {
            $fetch_since = array(
                'chrome'  => 80,
                'edge'    => 80,
                'opera'   => 67,
                'samsung' => 13,
                'firefox' => 90,
                'safari'  => 17,
            );
            // Every iOS browser is WebKit underneath: only Safari's own version says what it sends.
            $webkit_shell = 'ios' === $parsed['os'] && 'safari' !== $browser;
            if ( ! $webkit_shell && isset( $fetch_since[ $browser ] ) && $version >= $fetch_since[ $browser ] && '' === self::header( $server, 'HTTP_SEC_FETCH_MODE' ) ) {
                $signals[] = 'no_fetch_metadata';
            }

            $hints = self::header( $server, 'HTTP_SEC_CH_UA' );
            if ( in_array( $browser, array( 'chrome', 'edge', 'opera' ), true ) && $version >= 90 && 'ios' !== $parsed['os'] && '' === $hints ) {
                $signals[] = 'no_client_hints';
            }

            $platform = strtolower( trim( self::header( $server, 'HTTP_SEC_CH_UA_PLATFORM' ), '" ' ) );
            $expected = array(
                'windows'   => 'windows',
                'macos'     => 'macos',
                'android'   => 'android',
                'linux'     => 'linux',
                'chromeos'  => 'chrome os',
                'ios'       => 'ios',
                'harmonyos' => 'harmonyos',
            );
            if ( '' !== $platform && 'unknown' !== $platform && '' !== $parsed['os'] && isset( $expected[ $parsed['os'] ] ) && $expected[ $parsed['os'] ] !== $platform ) {
                $signals[] = 'platform_mismatch';
            }

            $mobile = self::header( $server, 'HTTP_SEC_CH_UA_MOBILE' );
            if ( ( '?1' === $mobile && self::DEVICE_DESKTOP === $parsed['device'] ) || ( '?0' === $mobile && self::DEVICE_MOBILE === $parsed['device'] ) ) {
                $signals[] = 'mobile_mismatch';
            }
        }

        return $signals;
    }

    /**
     * One server variable as trimmed text.
     *
     * @param array<string, mixed> $server Server variables.
     * @param string               $key    Variable name.
     * @return string
     */
    private static function header( array $server, string $key ): string {
        $value = $server[ $key ] ?? '';

        return is_scalar( $value ) ? trim( (string) $value ) : '';
    }

    /**
     * Human names of the signals, for the admin screens and logs.
     *
     * @return array<string, string>
     */
    public static function signal_labels(): array {
        return array(
            'no_ua'              => __( 'No user agent', 'greenpng' ),
            'tool_ua'            => __( 'HTTP library or scanner user agent', 'greenpng' ),
            'headless_ua'        => __( 'Headless or automated browser', 'greenpng' ),
            'malformed_ua'       => __( 'Malformed browser user agent', 'greenpng' ),
            'outdated_browser'   => __( 'Browser version long out of use', 'greenpng' ),
            'no_accept'          => __( 'Browser without an Accept header', 'greenpng' ),
            'no_accept_language' => __( 'Browser without a language header', 'greenpng' ),
            'no_accept_encoding' => __( 'Browser without a compression header', 'greenpng' ),
            'no_fetch_metadata'  => __( 'Modern browser without fetch metadata (Sec-Fetch)', 'greenpng' ),
            'no_client_hints'    => __( 'Chromium browser without client hints (Sec-CH-UA)', 'greenpng' ),
            'platform_mismatch'  => __( 'Client hints name a different operating system', 'greenpng' ),
            'mobile_mismatch'    => __( 'Client hints contradict the device type', 'greenpng' ),
            'http10'             => __( 'Browser over HTTP/1.0', 'greenpng' ),
            'ip_host'            => __( 'Site requested by IP address instead of domain', 'greenpng' ),
            'scanner_ua'         => __( 'Known scanner or crawler user agent', 'greenpng' ),
        );
    }

    /**
     * Human names of the device types.
     *
     * @return array<string, string>
     */
    public static function device_labels(): array {
        return array(
            self::DEVICE_DESKTOP => __( 'Desktop browser', 'greenpng' ),
            self::DEVICE_MOBILE  => __( 'Mobile browser', 'greenpng' ),
            self::DEVICE_TABLET  => __( 'Tablet browser', 'greenpng' ),
            self::DEVICE_BOT     => __( 'Self-declared crawler', 'greenpng' ),
            self::DEVICE_TOOL    => __( 'HTTP tool or automation', 'greenpng' ),
            self::DEVICE_UNKNOWN => __( 'Unknown client', 'greenpng' ),
        );
    }
}
