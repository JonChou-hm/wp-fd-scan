<?php
/**
 * GreenOrbStatistics_Device_Detector
 *
 * Lightweight user agent parser that extracts:
 *   - Device type:      desktop | mobile | tablet
 *   - Browser:          chrome | firefox | safari | edge | opera | ie | other
 *   - Browser version:  major version integer as string, e.g. '120'
 *   - OS name:          windows | macos | ios | android | linux | chromeos | other
 *
 * Deliberately simple — no external library needed for Phase 1.
 * Can be swapped for a full library (e.g. DeviceDetector) in a future phase.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Device_Detector {

    /**
     * Detect the device type from a user agent string.
     *
     * @param  string $user_agent
     * @param  int    $touch_points  navigator.maxTouchPoints from the browser (0 = unknown/none).
     *                               Used to identify iPadOS 13+ which sends a Mac desktop UA.
     * @return string  'mobile' | 'tablet' | 'desktop'
     */
    public static function get_device_type( string $user_agent, int $touch_points = 0 ): string {
        $ua = strtolower( $user_agent );

        // Tablets first (many tablet UAs also contain 'mobile')
        if (
            strpos( $ua, 'ipad' ) !== false ||
            ( strpos( $ua, 'android' ) !== false && strpos( $ua, 'mobile' ) === false ) ||
            strpos( $ua, 'tablet' ) !== false ||
            strpos( $ua, 'kindle' ) !== false ||
            strpos( $ua, 'silk' ) !== false ||
            strpos( $ua, 'playbook' ) !== false
        ) {
            return 'tablet';
        }

        // iPadOS 13+ detection: iPad now sends a Mac desktop UA string
        // (e.g. "Macintosh; Intel Mac OS X") but reports touch support.
        // Real Macs have maxTouchPoints of 0; iPads report 5.
        if (
            $touch_points > 1 &&
            strpos( $ua, 'macintosh' ) !== false &&
            strpos( $ua, 'safari' ) !== false
        ) {
            return 'tablet';
        }

        // Mobile
        if (
            strpos( $ua, 'mobile' ) !== false ||
            strpos( $ua, 'iphone' ) !== false ||
            strpos( $ua, 'ipod' ) !== false ||
            strpos( $ua, 'blackberry' ) !== false ||
            strpos( $ua, 'windows phone' ) !== false ||
            strpos( $ua, 'opera mini' ) !== false ||
            strpos( $ua, 'opera mobi' ) !== false
        ) {
            return 'mobile';
        }

        return 'desktop';
    }

    /**
     * Detect the browser from a user agent string.
     * Order matters: Edge must be checked before Chrome (Edge includes 'Chrome' in its UA).
     *
     * @param  string $user_agent
     * @return string  'chrome' | 'firefox' | 'safari' | 'edge' | 'opera' | 'ie' | 'other'
     */
    public static function get_browser( string $user_agent ): string {
        $ua = strtolower( $user_agent );

        if ( strpos( $ua, 'edg/' ) !== false || strpos( $ua, 'edge/' ) !== false ) {
            return 'edge';
        }
        if ( strpos( $ua, 'opr/' ) !== false || strpos( $ua, 'opera' ) !== false ) {
            return 'opera';
        }
        if ( strpos( $ua, 'firefox' ) !== false || strpos( $ua, 'fxios' ) !== false ) {
            return 'firefox';
        }
        if ( strpos( $ua, 'chrome' ) !== false || strpos( $ua, 'crios' ) !== false ) {
            return 'chrome';
        }
        if ( strpos( $ua, 'safari' ) !== false ) {
            return 'safari';
        }
        if ( strpos( $ua, 'msie' ) !== false || strpos( $ua, 'trident' ) !== false ) {
            return 'ie';
        }

        return 'other';
    }

    /**
     * Detect the operating system from a user agent string.
     *
     * @param  string $user_agent
     * @return string  'windows' | 'macos' | 'ios' | 'android' | 'linux' | 'chromeos' | 'other'
     */
    public static function get_os( string $user_agent ): string {
        $ua = strtolower( $user_agent );

        // ChromeOS before Linux so it isn't misidentified
        if ( strpos( $ua, 'cros' ) !== false ) {
            return 'chromeos';
        }
        if ( strpos( $ua, 'android' ) !== false ) {
            return 'android';
        }
        // iOS: iPhone, iPad, iPod
        if (
            strpos( $ua, 'iphone' ) !== false ||
            strpos( $ua, 'ipad' ) !== false ||
            strpos( $ua, 'ipod' ) !== false
        ) {
            return 'ios';
        }
        if ( strpos( $ua, 'windows' ) !== false ) {
            return 'windows';
        }
        // macOS — must come after iOS check ('mac' appears in both)
        if ( strpos( $ua, 'macintosh' ) !== false || strpos( $ua, 'mac os x' ) !== false ) {
            return 'macos';
        }
        if ( strpos( $ua, 'linux' ) !== false ) {
            return 'linux';
        }

        return 'other';
    }

    /**
     * Extract the browser's major version number from a user agent string.
     *
     * Returns the major version as a string (e.g. '120'), or '' when not found.
     *
     * @param  string $user_agent
     * @param  string $browser    Result of get_browser() — avoids double-parsing.
     * @return string
     */
    public static function get_browser_version( string $user_agent, string $browser = '' ): string {
        if ( $browser === '' ) {
            $browser = self::get_browser( $user_agent );
        }

        $patterns = array(
            'edge'    => '/(?:edg|edge)\/(\d+)/i',
            'opera'   => '/(?:opr)\/(\d+)/i',
            'firefox' => '/(?:firefox|fxios)\/(\d+)/i',
            'chrome'  => '/(?:chrome|crios)\/(\d+)/i',
            'safari'  => '/version\/(\d+)/i',
            'ie'      => '/(?:msie\s|rv:)(\d+)/i',
        );

        if ( isset( $patterns[ $browser ] ) ) {
            if ( preg_match( $patterns[ $browser ], $user_agent, $m ) ) {
                return $m[1];
            }
        }

        return '';
    }

    /**
     * Convenience method: returns device, browser, browser version, and OS in one call.
     *
     * @param  string $user_agent
     * @param  int    $touch_points  navigator.maxTouchPoints from the browser (0 = unknown/none).
     * @return array  ['device' => string, 'browser' => string, 'browser_version' => string, 'os_name' => string]
     */
    public static function detect( string $user_agent, int $touch_points = 0 ): array {
        $browser = self::get_browser( $user_agent );
        return array(
            'device'          => self::get_device_type( $user_agent, $touch_points ),
            'browser'         => $browser,
            'browser_version' => self::get_browser_version( $user_agent, $browser ),
            'os_name'         => self::get_os( $user_agent ),
        );
    }
}
