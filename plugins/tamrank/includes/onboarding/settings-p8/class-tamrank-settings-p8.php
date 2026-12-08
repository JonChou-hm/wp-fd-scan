<?php
/** TamRank settings takeover, P8 seam (1.3.14). */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TamRank_Settings_P8 {

    /**
     * Package letter => class name, in call order.
     * @return string[]
     */
    private static function packages() {
        static $loaded = null;

        if ( null === $loaded ) {
            $loaded = array();
            foreach ( array( 'a', 'b', 'c', 'e' ) as $letter ) {
                require_once __DIR__ . '/' . $letter . '.php';
                $loaded[ $letter ] = 'TamRank_Settings_P8' . $letter;
            }
        }

        return $loaded;
    }

    /**
     * Load the package files, so their add_action() calls are in place.
     * @return void
     */
    public static function load() {
        self::packages();
    }

    /**
     * Hand $args[0] to $method of every package that has it, in turn, and return the last value.
     * @param string $method
     * @param array  $args
     * @return mixed
     */
    private static function pipe( $method, array $args ) {
        foreach ( self::packages() as $class ) {
            if ( method_exists( $class, $method ) ) {
                $args[0] = $class::$method( ...$args );
            }
        }

        return $args[0];
    }

    public static function read_seo( array $seo, $plugin ) {
        return self::pipe( __FUNCTION__, array( $seo, (string) $plugin ) );
    }

    public static function read_sitemap( array $config, $plugin ) {
        return self::pipe( __FUNCTION__, array( $config, (string) $plugin ) );
    }

    public static function plan_seo( array $plan, array $seo, $plugin ) {
        return self::pipe( __FUNCTION__, array( $plan, $seo, (string) $plugin ) );
    }

    public static function write_sitemap( array $report, array $source_config, $plugin ) {
        return self::pipe( __FUNCTION__, array( $report, $source_config, (string) $plugin ) );
    }

    public static function category_counts( array $counts, $plugin ) {
        return self::pipe( __FUNCTION__, array( $counts, (string) $plugin ) );
    }

    public static function seo_item_label( $label, $key, array $details ) {
        return (string) self::pipe( __FUNCTION__, array( (string) $label, (string) $key, $details ) );
    }

    public static function skip_labels( array $labels ) {
        return self::pipe( __FUNCTION__, array( $labels ) );
    }

    public static function seo_report_lines( array $lines, array $seo ) {
        return self::pipe( __FUNCTION__, array( $lines, $seo ) );
    }

    public static function sitemap_report_lines( array $lines, array $sitemap ) {
        return self::pipe( __FUNCTION__, array( $lines, $sitemap ) );
    }

    public static function rollback() {
        self::pipe( __FUNCTION__, array( null ) );
    }

    /**
     * An AIOSEO option blob decoded: a JSON string whose values may be HTML-entity encoded, or already an array.
     * @param mixed $raw
     * @return array
     */
    public static function aioseo_blob( $raw ) {
        if ( is_array( $raw ) ) {
            return $raw;
        }
        if ( ! is_string( $raw ) || '' === $raw ) {
            return array();
        }

        $decoded = json_decode( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ), true );
        if ( ! is_array( $decoded ) ) {
            $decoded = json_decode( $raw, true );
        }

        return is_array( $decoded ) ? $decoded : array();
    }

    /**
     * Rank Math's on/off values.
     * @param mixed $value
     * @return bool
     */
    public static function rm_on( $value ) {
        return in_array( $value, array( 'on', true, 1, '1' ), true );
    }

    /**
     * A source plugin's own default text in the site language.
     * @param string $domain The source's text domain.
     * @param string $msgid  The source's English text.
     * @return string
     */
    public static function source_l10n( $domain, $msgid ) {
        static $tried = array();

        $domain = (string) $domain;
        if ( ! isset( $tried[ $domain ] ) ) {
            $tried[ $domain ] = true;
            if ( ! is_textdomain_loaded( $domain ) && defined( 'WP_LANG_DIR' ) ) {
                $locale = get_locale();
                $mo     = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';
                if ( 'en_US' !== $locale && ( is_readable( $mo ) || is_readable( substr( $mo, 0, -3 ) . '.l10n.php' ) ) ) {
                    load_textdomain( $domain, $mo );
                }
            }
        }

        return (string) get_translations_for_domain( $domain )->translate( (string) $msgid );
    }

    /**
     * The English default and, when it differs, the translated one.
     * @param string   $domain The source's text domain.
     * @param string   $msgid  The source's English text, a %s or %1$s format allowed.
     * @param string[] $args   What fills the placeholders, in order.
     * @return string[]
     */
    public static function source_defaults( $domain, $msgid, array $args = array() ) {
        $out = array();
        $args = array_values( $args );
        foreach ( array( (string) $msgid, self::source_l10n( $domain, $msgid ) ) as $text ) {
            $next  = 0;
            $out[] = (string) preg_replace_callback(
                '/%(?:(\d+)\$)?s/',
                static function ( $m ) use ( $args, &$next ) {
                    $i = ( isset( $m[1] ) && '' !== $m[1] ) ? (int) $m[1] - 1 : $next++;
                    return isset( $args[ $i ] ) ? (string) $args[ $i ] : '';
                },
                $text
            );
        }

        return array_values( array_unique( $out ) );
    }
}
