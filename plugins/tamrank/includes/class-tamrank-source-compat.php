<?php
/**
 * Front-end output that settings taken over from another SEO plugin rely on.
 *
 * Since 1.3.14 the migration from Yoast SEO, Rank Math and All in One SEO
 * carries over a handful of site-wide settings. This file makes TamRank act on
 * the ones that have no other home:
 *
 *  - Webmaster verification codes (option tam_rank_verification): one <meta>
 *    per filled code in wp_head, on every page, the way Yoast prints them.
 *  - Feeds: X-Robots-Tag "noindex, follow", as Yoast and AIOSEO send it. A feed
 *    is a copy of content that has its own URL.
 *  - Title separator: core's document_title_separator follows
 *    tam_rank_title_separator, but only once that option exists, so a site
 *    that never had it keeps core's '-' on the titles core builds.
 *  - Shortcode aliases: [rank_math_breadcrumb], [aioseo_breadcrumbs],
 *    [wpseo_breadcrumb], [rank_math_html_sitemap] and [aioseo_html_sitemap]
 *    keep working after the other plugin is switched off. Registered only when
 *    nobody else owns the tag, so an active source plugin keeps its own.
 *
 * Everything that writes into the head steps aside when another SEO plugin
 * writes it (tamrank_coexist_steps_aside()), same as the rest of the meta
 * output. The shortcode aliases do not: they render body content.
 *
 * @package TamRank
 * @since   1.3.14
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Source_Compat
{
    /** Option holding the verification codes. */
    const VERIFICATION_OPTION = 'tam_rank_verification';

    /**
     * Shortcode tag => TamRank renderer ('breadcrumb' or 'sitemap').
     *
     * @var array<string,string>
     */
    private static $shortcode_aliases = array(
        'rank_math_breadcrumb'   => 'breadcrumb',
        'aioseo_breadcrumbs'     => 'breadcrumb',
        'wpseo_breadcrumb'       => 'breadcrumb',
        'rank_math_html_sitemap' => 'sitemap',
        'aioseo_html_sitemap'    => 'sitemap',
    );

    /** Hook everything. Called once when this file loads. */
    public static function init()
    {
        add_action('wp_head', array(__CLASS__, 'print_verification_meta'), 2);
        add_action('send_headers', array(__CLASS__, 'send_feed_robots_header'), 20);
        add_action('init', array(__CLASS__, 'register_shortcode_aliases'), 99);
        add_filter('document_title_separator', array(__CLASS__, 'filter_title_separator'), 20);
    }

    /* ==================================================================
     * Verification codes
     * ================================================================*/

    /**
     * Engine key => meta name, in print order.
     *
     * @return array<string,string>
     */
    public static function verification_engines()
    {
        return array(
            'google'    => 'google-site-verification',
            'bing'      => 'msvalidate.01',
            'yandex'    => 'yandex-verification',
            'baidu'     => 'baidu-site-verification',
            'pinterest' => 'p:domain_verify',
            'ahrefs'    => 'ahrefs-site-verification',
            'norton'    => 'norton-safeweb-site-verification',
        );
    }

    /**
     * Clean one verification code.
     *
     * Accepts the bare code or the whole tag the search engine hands out
     * (<meta name="..." content="X" />) and keeps X. Only the characters these
     * codes are made of survive, so nothing can break out of the attribute.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public static function sanitize_code($value)
    {
        if (!is_scalar($value)) {
            return '';
        }

        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/content\s*=\s*(["\'])(.*?)\1/i', $value, $m)) {
            $value = $m[2];
        } elseif (stripos($value, '<meta') !== false) {
            // A tag without a readable content attribute holds no code.
            return '';
        }

        $value = sanitize_text_field($value);
        $value = preg_replace('/[^A-Za-z0-9_\-=.:+\/]/', '', $value);

        return substr((string) $value, 0, 200);
    }

    /**
     * register_setting() sanitizer for tam_rank_verification.
     *
     * Builds the array from the engine whitelist; unknown keys are dropped.
     * A non-array (the form did not post the card) keeps what is stored.
     *
     * @param mixed $input Raw option value.
     * @return array<string,string>
     */
    public static function sanitize_verification($input)
    {
        if (!is_array($input)) {
            $stored = get_option(self::VERIFICATION_OPTION, array());
            $input  = is_array($stored) ? $stored : array();
        }

        $out = array();
        foreach (array_keys(self::verification_engines()) as $engine) {
            $out[$engine] = isset($input[$engine]) ? self::sanitize_code($input[$engine]) : '';
        }

        // Own meta tags (1.3.14). Stored under 'custom' ONLY when there is at
        // least one valid row, so an install without own tags keeps exactly
        // the seven keys it had (byte-identical option).
        $custom = self::sanitize_custom_verification(isset($input['custom']) ? $input['custom'] : array());
        if ($custom) {
            $out['custom'] = $custom;
        }

        return $out;
    }

    /** Most own verification tags a site can store. */
    const CUSTOM_VERIFICATION_MAX = 10;

    /** Transient that carries refused own tag names to the next settings screen. */
    const CUSTOM_VERIFICATION_REFUSED = 'tam_rank_verification_refused';

    /**
     * Meta names an own verification tag may not use: tags that steer
     * indexing or the page itself, and the seven fixed services (those have
     * their own field).
     *
     * @return string[] Lower-case names.
     */
    public static function reserved_meta_names()
    {
        return array_merge(
            array('robots', 'googlebot', 'description', 'viewport', 'keywords'),
            array_map('strtolower', array_values(self::verification_engines()))
        );
    }

    /**
     * Clean the own verification rows: a list of {name, content}.
     *
     * A whole <meta> tag pasted in the code field gives both name and content
     * (the name field wins when filled). Name: [A-Za-z0-9:._-], at most 64.
     * Content: sanitize_text_field, at most 256. Reserved or invalid names
     * are refused and remembered for a notice; empty rows and duplicates are
     * dropped; at most CUSTOM_VERIFICATION_MAX rows.
     *
     * @param mixed $rows     Raw rows.
     * @param bool  $remember Remember refused names for the settings notice
     *                        (false on the front-end output path).
     * @return array<int,array{name:string,content:string}>
     */
    public static function sanitize_custom_verification($rows, $remember = true)
    {
        if (!is_array($rows)) {
            return array();
        }

        $reserved = self::reserved_meta_names();
        $out      = array();
        $seen     = array();
        $refused  = array();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name    = isset($row['name']) && is_scalar($row['name']) ? trim((string) $row['name']) : '';
            $content = isset($row['content']) && is_scalar($row['content']) ? trim((string) $row['content']) : '';

            if (stripos($content, '<meta') !== false) {
                if ($name === '' && preg_match('/name\s*=\s*(["\'])(.*?)\1/i', $content, $nm)) {
                    $name = trim($nm[2]);
                }
                $content = preg_match('/content\s*=\s*(["\'])(.*?)\1/i', $content, $cm) ? $cm[2] : '';
            }

            $content = mb_substr(sanitize_text_field($content), 0, 256, 'UTF-8');
            if ($name === '' && $content === '') {
                continue; // empty row
            }
            if ($name === '' || $content === '') {
                $refused[] = $name !== '' ? sanitize_text_field($name) : '?';
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9:._-]{1,64}$/', $name) || in_array(strtolower($name), $reserved, true)) {
                $refused[] = mb_substr(sanitize_text_field($name), 0, 64, 'UTF-8');
                continue;
            }
            $key = strtolower($name);
            if (isset($seen[$key])) {
                continue;
            }
            if (count($out) >= self::CUSTOM_VERIFICATION_MAX) {
                $refused[] = $name;
                continue;
            }
            $seen[$key] = true;
            $out[]      = array('name' => $name, 'content' => $content);
        }

        if ($remember && $refused && function_exists('set_transient') && function_exists('get_current_user_id')) {
            set_transient(self::CUSTOM_VERIFICATION_REFUSED . '_' . get_current_user_id(), array_values(array_unique($refused)), 300);
        }

        return $out;
    }

    /**
     * The verification meta tags for the current request, as HTML.
     *
     * @return string Empty when no code is filled or another SEO plugin writes the head.
     */
    public static function get_verification_meta_html()
    {
        if (function_exists('tamrank_coexist_steps_aside') && tamrank_coexist_steps_aside()) {
            return '';
        }

        $codes = get_option(self::VERIFICATION_OPTION, array());
        if (!is_array($codes) || empty($codes)) {
            return '';
        }

        $html = '';
        foreach (self::verification_engines() as $engine => $meta_name) {
            if (empty($codes[$engine])) {
                continue;
            }
            $code = self::sanitize_code($codes[$engine]);
            if ($code === '') {
                continue;
            }
            $html .= '<meta name="' . esc_attr($meta_name) . '" content="' . esc_attr($code) . '" />' . "\n";
        }

        // Own tags: re-validated on output too, so a value written past the
        // sanitizer (database edit, import) still cannot print a reserved or
        // malformed name.
        if (!empty($codes['custom']) && is_array($codes['custom'])) {
            foreach (self::sanitize_custom_verification($codes['custom'], false) as $row) {
                $html .= '<meta name="' . esc_attr($row['name']) . '" content="' . esc_attr($row['content']) . '" />' . "\n";
            }
        }

        return $html;
    }

    /** wp_head: print the verification tags. */
    public static function print_verification_meta()
    {
        echo self::get_verification_meta_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr() above.
    }

    /* ==================================================================
     * Feeds
     * ================================================================*/

    /**
     * The X-Robots-Tag value a feed request gets, or '' for anything else.
     *
     * @return string
     */
    public static function feed_robots_header_value()
    {
        if (!is_feed()) {
            return '';
        }
        if (function_exists('tamrank_coexist_steps_aside') && tamrank_coexist_steps_aside()) {
            return '';
        }
        // Same switch as TamRank's other X-Robots-Tag.
        if (!apply_filters('tam_rank_send_x_robots', true)) {
            return '';
        }

        return 'noindex, follow';
    }

    /** send_headers: noindex every feed, unless a header is already there. */
    public static function send_feed_robots_header()
    {
        $value = self::feed_robots_header_value();
        if ($value === '' || headers_sent()) {
            return;
        }

        foreach (headers_list() as $header) {
            if (stripos($header, 'X-Robots-Tag:') === 0) {
                return;
            }
        }

        header('X-Robots-Tag: ' . $value, true);
    }

    /* ==================================================================
     * Title separator
     * ================================================================*/

    /**
     * document_title_separator: the taken-over separator on titles core builds.
     *
     * @param string $sep Core's separator.
     * @return string
     */
    public static function filter_title_separator($sep)
    {
        // No option: core's own separator, exactly as before 1.3.14.
        if (false === get_option('tam_rank_title_separator', false)) {
            return $sep;
        }
        if (function_exists('tamrank_coexist_steps_aside') && tamrank_coexist_steps_aside()) {
            return $sep;
        }
        return function_exists('tam_rank_get_title_separator') ? tam_rank_get_title_separator() : $sep;
    }

    /* ==================================================================
     * Shortcode aliases
     * ================================================================*/

    /** init (late): claim the aliases nobody else registered. */
    public static function register_shortcode_aliases()
    {
        foreach (self::$shortcode_aliases as $tag => $renderer) {
            if (shortcode_exists($tag)) {
                continue;
            }
            add_shortcode($tag, array(__CLASS__, 'sitemap' === $renderer ? 'render_sitemap_alias' : 'render_breadcrumb_alias'));
        }
    }

    /**
     * The other plugin's attributes mean something else in TamRank, so the
     * aliases render with TamRank's own defaults. Those follow the breadcrumb
     * settings (TamRank_Breadcrumbs::OPTION, 1.3.14), which the migration fills
     * with what the old plugin showed: separator, homepage label, prefix and
     * the rest, so the trail behind the old shortcode looks as before.
     *
     * @return string
     */
    public static function render_breadcrumb_alias()
    {
        return class_exists('TamRank_Breadcrumbs') ? TamRank_Breadcrumbs::render(array()) : '';
    }

    /** @return string */
    public static function render_sitemap_alias()
    {
        return class_exists('TamRank_HTML_Sitemap') ? TamRank_HTML_Sitemap::render(array()) : '';
    }
}

TamRank_Source_Compat::init();
