<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Runtime-only AI optimization layer.
 */
class KICC_Optimizer
{
    const INDEXNOW_THROTTLE_SECONDS = 600;
    const ROBOTS_BEGIN_MARKER = '# BEGIN KI-Console Connect';
    const ROBOTS_END_MARKER = '# END KI-Console Connect';
    const ROBOTS_BACKUP_OPTION = 'kicc_robots_backup';

    /**
     * Registers frontend hooks.
     */
    public static function init()
    {
        // Key-Datei so frueh wie moeglich direkt ausliefern - VOR WordPress'
        // redirect_canonical (template_redirect). Sonst dreht sich bei der
        // virtuellen /<key>.txt-Route der Canonical-Redirect im Kreis (301-Loop);
        // eine physische Datei haette das Problem nicht.
        add_action('init', array(__CLASS__, 'maybe_serve_indexnow_key_early'), 0);
        add_action('init', array(__CLASS__, 'register_rewrite'));
        add_filter('query_vars', array(__CLASS__, 'register_query_vars'));
        add_action('template_redirect', array(__CLASS__, 'maybe_serve_indexnow_key'));
        add_filter('robots_txt', array(__CLASS__, 'filter_robots_txt'), 20, 2);
        add_action('wp_head', array(__CLASS__, 'render_meta_tags'), 1);
        add_action('wp_head', array(__CLASS__, 'render_schema'), 20);
        add_action('save_post', array(__CLASS__, 'maybe_ping_indexnow_for_post'), 20, 2);
        add_action('transition_post_status', array(__CLASS__, 'maybe_ping_indexnow_for_transition'), 20, 3);
    }

    /**
     * Activation hook.
     */
    public static function activate()
    {
        self::register_rewrite();
        flush_rewrite_rules(false);
    }

    /**
     * Deactivation hook.
     */
    public static function deactivate()
    {
        self::remove_physical_robots();
        flush_rewrite_rules(false);
    }

    /**
     * Enables all runtime optimizations that can be safely applied.
     */
    public static function optimize_all()
    {
        $settings = self::get_settings();
        $settings['robots_write_physical'] = !empty($settings['robots_write_physical']) && self::physical_robots_exists();
        $settings['robots'] = !self::physical_robots_exists();
        $settings['meta'] = true;
        $settings['schema'] = !self::seo_plugin_active();
        $settings['indexnow'] = true;

        self::store_settings($settings);
        if (!empty($settings['robots_write_physical'])) {
            self::apply_physical_robots();
        } else {
            self::remove_physical_robots();
        }
        self::set_connect_flags(true, true);
        KICC_Connect::refresh(true);
        flush_rewrite_rules(false);
    }

    /**
     * Disables every optimization.
     */
    public static function reset_all()
    {
        self::remove_physical_robots();
        delete_option(KICC_OPTION_OPTIMIZER);
        self::set_connect_flags(false, false);
        flush_rewrite_rules(false);
    }

    /**
     * Saves individual module choices from admin UI.
     *
     * @param array<string,bool> $modules Module flags.
     */
    public static function save_modules($modules)
    {
        $settings = self::get_settings();
        foreach (array('robots', 'meta', 'schema', 'indexnow', 'robots_write_physical') as $module) {
            if (array_key_exists($module, $modules)) {
                $settings[$module] = !empty($modules[$module]);
            }
        }

        if (self::physical_robots_exists()) {
            $settings['robots'] = false;
        } else {
            $settings['robots_write_physical'] = false;
        }

        if (!empty($settings['schema']) && self::seo_plugin_active()) {
            $settings['schema'] = false;
        }

        if (empty($settings['indexnow'])) {
            $settings['indexnow_last_pings'] = array();
        }

        self::store_settings($settings);
        if (!empty($settings['robots_write_physical'])) {
            self::apply_physical_robots();
        } else {
            self::remove_physical_robots();
        }
        flush_rewrite_rules(false);
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function module_status()
    {
        $settings = self::get_settings();
        $token_ok = self::token_is_ok();
        $seo_active = self::seo_plugin_active();
        $physical_robots = self::physical_robots_exists();
        $llms_info = KICC_Connect::get_llms_route_info();
        $connect_settings = self::get_connect_settings();
        $indexnow_key = self::get_indexnow_key();
        $physical_robots_written = $physical_robots ? self::physical_robots_block_exists() : false;
        $physical_robots_writable = $physical_robots ? self::physical_robots_is_writable() : false;

        return array(
            'robots' => array(
                'enabled' => !empty($settings['robots']),
                'active' => !empty($settings['robots']) && $token_ok && !$physical_robots,
                'applicable' => !$physical_robots,
                'warning' => $physical_robots ? __('Physische robots.txt gefunden - bitte diese Zeilen manuell ergänzen:', 'ki-console-connect') : '',
                'physical_exists' => $physical_robots,
                'write_physical_enabled' => !empty($settings['robots_write_physical']),
                'write_physical_active' => !empty($settings['robots_write_physical']) && $token_ok && $physical_robots_written,
                'write_physical_writable' => $physical_robots_writable,
                'write_physical_written' => $physical_robots_written,
            ),
            'meta' => array(
                'enabled' => !empty($settings['meta']),
                'active' => !empty($settings['meta']) && $token_ok && !$seo_active,
                'applicable' => true,
                'warning' => $seo_active ? __('SEO-Plugin erkannt - Meta-Tags werden nicht doppelt ausgegeben.', 'ki-console-connect') : '',
            ),
            'schema' => array(
                'enabled' => !empty($settings['schema']),
                'active' => !empty($settings['schema']) && $token_ok && !$seo_active,
                'applicable' => !$seo_active,
                'warning' => $seo_active ? __('SEO-Plugin erkannt - Schema wird ausgelassen, damit es keine Konflikte gibt.', 'ki-console-connect') : '',
            ),
            'indexnow' => array(
                'enabled' => !empty($settings['indexnow']),
                'active' => !empty($settings['indexnow']) && $token_ok && '' !== $indexnow_key,
                'applicable' => true,
                'warning' => '',
                'key_url' => '' !== $indexnow_key ? home_url('/' . $indexnow_key . '.txt') : '',
            ),
            'llms' => array(
                'enabled' => !empty($connect_settings['llms_enabled']),
                'active' => !empty($connect_settings['llms_enabled']) && $token_ok && empty($llms_info['blocked_by_physical_file']),
                'applicable' => empty($llms_info['blocked_by_physical_file']),
                'warning' => !empty($llms_info['blocked_by_physical_file']) ? __('Physische llms.txt gefunden - die Plugin-Auslieferung bleibt aus Sicherheitsgründen aus.', 'ki-console-connect') : '',
                'route_url' => isset($llms_info['route_url']) ? (string) $llms_info['route_url'] : home_url('/llms.txt'),
            ),
            'badge' => array(
                'enabled' => !empty($connect_settings['footer_badge_enabled']),
                'active' => !empty($connect_settings['footer_badge_enabled']) && $token_ok,
                'applicable' => true,
                'warning' => '',
            ),
        );
    }

    /**
     * @return array<int,string>
     */
    public static function robots_manual_lines()
    {
        $lines = array();
        foreach (KICC_Catalog::get_bots() as $bot) {
            if (empty($bot['name'])) {
                continue;
            }

            $name = trim((string) $bot['name']);
            if ('' === $name) {
                continue;
            }

            $lines[] = 'User-agent: ' . $name;
            $lines[] = 'Allow: /';
        }

        $sitemap = self::detect_sitemap_url();
        if ('' !== $sitemap) {
            $lines[] = 'Sitemap: ' . $sitemap;
        }

        return $lines;
    }

    /**
     * Removes the physical robots.txt block when the saved opt-in is no longer entitled.
     */
    public static function enforce_physical_robots_fail_closed()
    {
        $settings = self::get_settings();
        if (empty($settings['robots_write_physical'])) {
            return;
        }

        if (!self::token_is_ok()) {
            self::remove_physical_robots();
        }
    }

    /**
     * Registers the virtual IndexNow key endpoint.
     */
    public static function register_rewrite()
    {
        add_rewrite_rule('^([a-f0-9]{32,64})\.txt$', 'index.php?kicc_indexnow_key=$matches[1]', 'top');
    }

    /**
     * @param array<int,string> $vars Query vars.
     * @return array<int,string>
     */
    public static function register_query_vars($vars)
    {
        $vars[] = 'kicc_indexnow_key';

        return $vars;
    }

    /**
     * Serves /<key>.txt directly on 'init', before WordPress routing and
     * redirect_canonical run. This prevents the 301 redirect loop that the
     * virtual rewrite route can trigger on some sites; a physical file would
     * bypass WordPress entirely, so we imitate that here.
     */
    public static function maybe_serve_indexnow_key_early()
    {
        if (is_admin()) {
            return;
        }

        $key = self::get_indexnow_key();
        if ('' === $key) {
            return;
        }

        $request = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        $path = (string) wp_parse_url($request, PHP_URL_PATH);
        $path = strtolower(ltrim($path, '/'));

        if ($path !== strtolower($key) . '.txt') {
            return;
        }

        if (!headers_sent()) {
            status_header(200);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=300');
        }

        echo esc_html($key) . "\n";
        exit;
    }

    /**
     * Serves /<indexnow-key>.txt virtually. No file is written.
     */
    public static function maybe_serve_indexnow_key()
    {
        $requested_key = (string) get_query_var('kicc_indexnow_key');
        if ('' === $requested_key) {
            return;
        }

        if (!self::module_available('indexnow')) {
            status_header(404);
            exit;
        }

        $key = self::get_indexnow_key();
        if ('' === $key || !hash_equals($key, $requested_key)) {
            status_header(404);
            exit;
        }

        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=300');
        }

        status_header(200);
        echo esc_html($requested_key) . "\n";
        exit;
    }

    /**
     * @param string $output Robots.txt output.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public static function filter_robots_txt($output, $public)
    {
        if (!self::module_available('robots') || self::physical_robots_exists()) {
            return $output;
        }

        $output = rtrim((string) $output);
        $append = array();

        foreach (KICC_Catalog::get_bots() as $bot) {
            if (empty($bot['name'])) {
                continue;
            }

            $name = trim((string) $bot['name']);
            if ('' === $name || false !== stripos($output, 'User-agent: ' . $name)) {
                continue;
            }

            $append[] = 'User-agent: ' . $name;
            $append[] = 'Allow: /';
        }

        if (false === stripos($output, 'Sitemap:')) {
            $sitemap = self::detect_sitemap_url();
            if ('' !== $sitemap) {
                $append[] = 'Sitemap: ' . $sitemap;
            }
        }

        if (array() === $append) {
            return '' === $output ? '' : $output . "\n";
        }

        return $output . "\n\n# KI-Console Connect\n" . implode("\n", $append) . "\n";
    }

    /**
     * Writes or updates the marked KI-Console block in a physical robots.txt.
     *
     * @return bool
     */
    public static function apply_physical_robots()
    {
        $settings = self::get_settings();
        if (empty($settings['robots_write_physical']) || !self::token_is_ok() || !self::physical_robots_exists()) {
            self::remove_physical_robots();

            return false;
        }

        try {
            $filesystem = self::filesystem();
            $path = self::physical_robots_path();
            if (!$filesystem || '' === $path || !$filesystem->exists($path) || !self::physical_robots_is_writable()) {
                return false;
            }

            $original = $filesystem->get_contents($path);
            if (!is_string($original)) {
                return false;
            }

            if (false === get_option(self::ROBOTS_BACKUP_OPTION, false)) {
                add_option(self::ROBOTS_BACKUP_OPTION, $original, '', 'no');
            }

            $updated = self::with_physical_robots_block($original);
            if ($updated === $original) {
                return true;
            }

            return (bool) $filesystem->put_contents($path, $updated, FS_CHMOD_FILE);
        } catch (Throwable $exception) {
            return false;
        }
    }

    /**
     * Removes the marked KI-Console block from a physical robots.txt.
     *
     * @return bool
     */
    public static function remove_physical_robots()
    {
        if (!self::physical_robots_exists()) {
            return true;
        }

        try {
            $filesystem = self::filesystem();
            $path = self::physical_robots_path();
            if (!$filesystem || '' === $path || !$filesystem->exists($path) || !self::physical_robots_is_writable()) {
                return false;
            }

            $content = $filesystem->get_contents($path);
            if (!is_string($content) || false === strpos($content, self::ROBOTS_BEGIN_MARKER)) {
                return true;
            }

            $updated = self::remove_physical_robots_block($content);
            if ($updated === $content) {
                return true;
            }

            return (bool) $filesystem->put_contents($path, $updated, FS_CHMOD_FILE);
        } catch (Throwable $exception) {
            return false;
        }
    }

    /**
     * Renders conservative meta tags when no known SEO plugin owns them.
     */
    public static function render_meta_tags()
    {
        if (!self::module_available('meta') || self::seo_plugin_active()) {
            return;
        }

        $description = self::description();
        $title = wp_get_document_title();
        $url = self::canonical_url();
        $image = self::image_url();

        echo "\n<!-- KI-Console Connect Optimizer -->\n";

        if ('' !== $url && (!is_singular() || false === has_action('wp_head', 'rel_canonical'))) {
            echo '<link rel="canonical" href="' . esc_url($url) . '" />' . "\n";
        }

        if ('' !== $description) {
            echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
        }

        if ('' !== $title) {
            echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
        }

        if ('' !== $description) {
            echo '<meta property="og:description" content="' . esc_attr($description) . '" />' . "\n";
        }

        if ('' !== $url) {
            echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        }

        if ('' !== $image) {
            echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
        }

        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
    }

    /**
     * Renders JSON-LD only when no known SEO plugin already owns schema output.
     */
    public static function render_schema()
    {
        if (!self::module_available('schema') || self::seo_plugin_active()) {
            return;
        }

        $home = home_url('/');
        $name = get_bloginfo('name');
        $logo = self::logo_url();

        $graph = array(
            array(
                '@type' => 'Organization',
                '@id' => trailingslashit($home) . '#organization',
                'name' => $name,
                'url' => $home,
            ),
            array(
                '@type' => 'WebSite',
                '@id' => trailingslashit($home) . '#website',
                'url' => $home,
                'name' => $name,
                'publisher' => array('@id' => trailingslashit($home) . '#organization'),
            ),
        );

        if ('' !== $logo) {
            $graph[0]['logo'] = array(
                '@type' => 'ImageObject',
                'url' => $logo,
            );
        }

        $json = wp_json_encode(
            array(
                '@context' => 'https://schema.org',
                '@graph' => $graph,
            ),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        if (is_string($json) && '' !== $json) {
            echo "\n" . '<script type="application/ld+json">' . wp_kses($json, array()) . '</script>' . "\n";
        }
    }

    /**
     * @param int     $post_id Post ID.
     * @param WP_Post $post Post object.
     */
    public static function maybe_ping_indexnow_for_post($post_id, $post)
    {
        if (!self::module_available('indexnow')) {
            return;
        }

        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }

        if (!($post instanceof WP_Post) || 'publish' !== $post->post_status) {
            return;
        }

        if (!self::is_public_post_type($post)) {
            return;
        }

        self::maybe_ping_indexnow_url(get_permalink($post));
    }

    /**
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post Post object.
     */
    public static function maybe_ping_indexnow_for_transition($new_status, $old_status, $post)
    {
        if (!self::module_available('indexnow')) {
            return;
        }

        if ('publish' !== $new_status || 'publish' === $old_status || !($post instanceof WP_Post)) {
            return;
        }

        if (wp_is_post_autosave($post->ID) || wp_is_post_revision($post->ID) || !self::is_public_post_type($post)) {
            return;
        }

        self::maybe_ping_indexnow_url(get_permalink($post));
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_settings()
    {
        $settings = get_option(KICC_OPTION_OPTIMIZER, array());
        if (!is_array($settings)) {
            $settings = array();
        }

        $last_pings = isset($settings['indexnow_last_pings']) && is_array($settings['indexnow_last_pings']) ? $settings['indexnow_last_pings'] : array();

        return array(
            'robots' => !empty($settings['robots']),
            'meta' => !empty($settings['meta']),
            'schema' => !empty($settings['schema']),
            'indexnow' => !empty($settings['indexnow']),
            'robots_write_physical' => !empty($settings['robots_write_physical']),
            'indexnow_last_pings' => $last_pings,
        );
    }

    /**
     * @param string $module Module name.
     * @return bool
     */
    private static function module_available($module)
    {
        $settings = self::get_settings();

        if (empty($settings[$module])) {
            return false;
        }

        $entitlements = KICC_Connect::get_entitlements();

        return is_array($entitlements) && 'ok' === (string) ($entitlements['status'] ?? '');
    }

    /**
     * @return bool
     */
    private static function token_is_ok()
    {
        $entitlements = KICC_Connect::get_entitlements();

        return is_array($entitlements) && 'ok' === (string) ($entitlements['status'] ?? '');
    }

    /**
     * @return bool
     */
    public static function seo_plugin_active()
    {
        return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION');
    }

    /**
     * @return bool
     */
    public static function physical_robots_exists()
    {
        $path = self::physical_robots_path();

        return '' !== $path && is_file($path);
    }

    /**
     * @param array<string,mixed> $settings Optimizer settings.
     */
    private static function store_settings($settings)
    {
        $clean = array(
            'robots' => !empty($settings['robots']) ? 1 : 0,
            'meta' => !empty($settings['meta']) ? 1 : 0,
            'schema' => !empty($settings['schema']) ? 1 : 0,
            'indexnow' => !empty($settings['indexnow']) ? 1 : 0,
            'robots_write_physical' => !empty($settings['robots_write_physical']) ? 1 : 0,
            'indexnow_last_pings' => isset($settings['indexnow_last_pings']) && is_array($settings['indexnow_last_pings']) ? $settings['indexnow_last_pings'] : array(),
        );

        if (false === get_option(KICC_OPTION_OPTIMIZER, false)) {
            add_option(KICC_OPTION_OPTIMIZER, $clean, '', 'no');
        } else {
            update_option(KICC_OPTION_OPTIMIZER, $clean, 'no');
        }
    }

    /**
     * @param bool $llms_enabled Whether llms.txt should be enabled.
     * @param bool $badge_enabled Whether footer badge should be enabled.
     */
    private static function set_connect_flags($llms_enabled, $badge_enabled)
    {
        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings)) {
            $settings = array();
        }

        $settings['llms_enabled'] = $llms_enabled && !KICC_Connect::physical_llms_exists() ? 1 : 0;
        $settings['footer_badge_enabled'] = $badge_enabled ? 1 : 0;

        if (false === get_option(KICC_OPTION_SETTINGS, false)) {
            add_option(KICC_OPTION_SETTINGS, $settings, '', 'yes');
        } else {
            update_option(KICC_OPTION_SETTINGS, $settings);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private static function get_connect_settings()
    {
        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings)) {
            $settings = array();
        }

        return array(
            'llms_enabled' => !empty($settings['llms_enabled']) && !KICC_Connect::physical_llms_exists(),
            'footer_badge_enabled' => !empty($settings['footer_badge_enabled']),
        );
    }

    /**
     * @return string
     */
    private static function detect_sitemap_url()
    {
        if (self::seo_plugin_active()) {
            return home_url('/sitemap_index.xml');
        }

        // get_sitemap_url() ist die dafuer vorgesehene Funktion (ab WP 5.5) und
        // beruecksichtigt abweichende Permalink-Einstellungen. Der feste Pfad
        // bleibt nur als Rueckfallebene fuer aeltere Installationen.
        if (function_exists('get_sitemap_url')) {
            $sitemap_url = get_sitemap_url('index');

            if (is_string($sitemap_url) && '' !== $sitemap_url) {
                return $sitemap_url;
            }
        }

        return home_url('/wp-sitemap.xml');
    }

    /**
     * @return string
     */
    private static function physical_robots_path()
    {
        // Wurzel der SEITE statt der Konstanten ABSPATH (die auf das
        // WordPress-Verzeichnis zeigt). Die gemeinsame Hilfsfunktion laedt im
        // Frontend bewusst keine Admin-Dateien nach - robots-Pruefungen laufen
        // auch dort.
        $root = KICC_Connect::site_root_path();

        return '' !== $root ? $root . 'robots.txt' : '';
    }

    /**
     * @return WP_Filesystem_Base|false
     */
    private static function filesystem()
    {
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        global $wp_filesystem;

        if (!WP_Filesystem()) {
            return false;
        }

        return $wp_filesystem;
    }

    /**
     * @return bool
     */
    private static function physical_robots_is_writable()
    {
        $path = self::physical_robots_path();
        if ('' === $path || !is_file($path)) {
            return false;
        }

        try {
            $filesystem = self::filesystem();
            if (!$filesystem) {
                return false;
            }

            return $filesystem->is_writable($path);
        } catch (Throwable $exception) {
            return false;
        }
    }

    /**
     * @return bool
     */
    private static function physical_robots_block_exists()
    {
        $path = self::physical_robots_path();
        if ('' === $path || !is_file($path)) {
            return false;
        }

        try {
            $filesystem = self::filesystem();
            if (!$filesystem || !$filesystem->exists($path)) {
                return false;
            }

            $content = $filesystem->get_contents($path);

            return is_string($content)
                && false !== strpos($content, self::ROBOTS_BEGIN_MARKER)
                && false !== strpos($content, self::ROBOTS_END_MARKER);
        } catch (Throwable $exception) {
            return false;
        }
    }

    /**
     * @param string $content Existing robots.txt content.
     * @return string
     */
    private static function with_physical_robots_block($content)
    {
        $content = str_replace("\0", '', (string) $content);
        $outside = self::remove_physical_robots_block($content);
        $lines = self::physical_robots_block_lines($outside);

        $block = self::ROBOTS_BEGIN_MARKER . "\n" . implode("\n", $lines) . "\n" . self::ROBOTS_END_MARKER;
        $pattern = self::physical_robots_block_pattern();

        if (preg_match($pattern, $content)) {
            $updated = preg_replace($pattern, $block, $content, 1);

            return is_string($updated) ? $updated : $content;
        }

        $prefix = rtrim($content);
        if ('' === $prefix) {
            return $block . "\n";
        }

        return $prefix . "\n\n" . $block . "\n";
    }

    /**
     * @param string $content Existing robots.txt content.
     * @return string
     */
    private static function remove_physical_robots_block($content)
    {
        $updated = preg_replace(self::physical_robots_block_pattern(), '', (string) $content, 1);
        if (!is_string($updated)) {
            return (string) $content;
        }

        $trimmed = trim($updated);
        $normalized = preg_replace("/\n{3,}/", "\n\n", $trimmed);
        if (!is_string($normalized)) {
            return (string) $content;
        }

        return '' === $trimmed ? '' : $normalized . "\n";
    }

    /**
     * @param string $outside_block Existing content without the KI-Console block.
     * @return array<int,string>
     */
    private static function physical_robots_block_lines($outside_block)
    {
        $lines = array();
        foreach (KICC_Catalog::get_bots() as $bot) {
            if (empty($bot['name'])) {
                continue;
            }

            $name = trim((string) $bot['name']);
            if ('' === $name || false !== stripos($outside_block, 'User-agent: ' . $name)) {
                continue;
            }

            $lines[] = 'User-agent: ' . $name;
            $lines[] = 'Allow: /';
        }

        $sitemap = self::detect_sitemap_url();
        if ('' !== $sitemap) {
            $lines[] = 'Sitemap: ' . $sitemap;
        }

        return $lines;
    }

    /**
     * @return string
     */
    private static function physical_robots_block_pattern()
    {
        return '/\R*' . preg_quote(self::ROBOTS_BEGIN_MARKER, '/') . '\R.*?' . preg_quote(self::ROBOTS_END_MARKER, '/') . '\R*/s';
    }

    /**
     * @return string
     */
    private static function canonical_url()
    {
        if (is_singular()) {
            return get_permalink();
        }

        if (is_front_page() || is_home()) {
            return home_url('/');
        }

        $request = isset($GLOBALS['wp']->request) ? (string) $GLOBALS['wp']->request : '';
        $url = home_url('/' . ltrim($request, '/'));

        return '' !== $url ? $url : home_url('/');
    }

    /**
     * @param WP_Post $post Post object.
     * @return bool
     */
    private static function is_public_post_type($post)
    {
        $post_type = get_post_type($post);
        if (!is_string($post_type) || '' === $post_type) {
            return false;
        }

        $object = get_post_type_object($post_type);

        return is_object($object) && !empty($object->public);
    }

    /**
     * @return string
     */
    private static function description()
    {
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $excerpt = has_excerpt($post) ? $post->post_excerpt : wp_trim_words(wp_strip_all_tags($post->post_content), 28, '');
                $excerpt = trim((string) $excerpt);
                if ('' !== $excerpt) {
                    return $excerpt;
                }
            }
        }

        return trim((string) get_bloginfo('description'));
    }

    /**
     * @return string
     */
    private static function image_url()
    {
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && has_post_thumbnail($post)) {
                $image = get_the_post_thumbnail_url($post, 'full');
                if (is_string($image) && '' !== $image) {
                    return $image;
                }
            }
        }

        $logo = self::logo_url();
        if ('' !== $logo) {
            return $logo;
        }

        $icon = get_site_icon_url(512);

        return is_string($icon) ? $icon : '';
    }

    /**
     * @return string
     */
    private static function logo_url()
    {
        $custom_logo_id = get_theme_mod('custom_logo');
        if ($custom_logo_id) {
            $image = wp_get_attachment_image_url((int) $custom_logo_id, 'full');
            if (is_string($image) && '' !== $image) {
                return $image;
            }
        }

        $icon = get_site_icon_url(512);

        return is_string($icon) ? $icon : '';
    }

    /**
     * @param string|false $url URL.
     */
    private static function maybe_ping_indexnow_url($url)
    {
        $url = is_string($url) ? esc_url_raw($url) : '';
        if ('' === $url) {
            return;
        }

        $settings = self::get_settings();
        $key = self::get_indexnow_key();
        if ('' === $key) {
            return;
        }

        $hash = md5($url);
        $last_pings = isset($settings['indexnow_last_pings']) && is_array($settings['indexnow_last_pings']) ? $settings['indexnow_last_pings'] : array();
        $last = isset($last_pings[$hash]) ? (int) $last_pings[$hash] : 0;
        if ($last > 0 && time() - $last < self::INDEXNOW_THROTTLE_SECONDS) {
            return;
        }

        $last_pings[$hash] = time();
        arsort($last_pings);
        $settings['indexnow_last_pings'] = array_slice($last_pings, 0, 25, true);
        self::store_settings($settings);

        $payload = array(
            'host' => (string) wp_parse_url(home_url('/'), PHP_URL_HOST),
            'key' => $key,
            'keyLocation' => home_url('/' . $key . '.txt'),
            'urlList' => array($url),
        );

        try {
            wp_remote_post(
                'https://api.indexnow.org/indexnow',
                array(
                    'timeout' => 2,
                    'blocking' => false,
                    'redirection' => 0,
                    'headers' => array(
                        'Content-Type' => 'application/json; charset=utf-8',
                        'User-Agent' => 'KI-Console Connect/' . KICC_VERSION . '; ' . home_url('/'),
                    ),
                    'body' => wp_json_encode($payload),
                )
            );
        } catch (Throwable $exception) {
            // IndexNow must never break publishing.
        }
    }

    /**
     * Submits a manual IndexNow batch and returns a status summary.
     *
     * @param array<int,string> $urls URLs.
     * @return array{ok:bool,count:int,status:int}
     */
    public static function submit_urls_now(array $urls)
    {
        $clean_urls = array();
        foreach ($urls as $url) {
            $url = is_string($url) ? esc_url_raw($url) : '';
            if ('' === $url || isset($clean_urls[$url])) {
                continue;
            }

            $clean_urls[$url] = $url;
        }

        $key = self::get_indexnow_key();
        if ('' === $key || array() === $clean_urls) {
            return array('ok' => false, 'count' => 0, 'status' => 0);
        }

        $payload = array(
            'host' => (string) wp_parse_url(home_url('/'), PHP_URL_HOST),
            'key' => $key,
            'keyLocation' => home_url('/' . $key . '.txt'),
            'urlList' => array_values($clean_urls),
        );

        try {
            $response = wp_remote_post(
                'https://api.indexnow.org/indexnow',
                array(
                    'timeout' => 5,
                    'blocking' => true,
                    'redirection' => 0,
                    'headers' => array(
                        'Content-Type' => 'application/json; charset=utf-8',
                        'User-Agent' => 'KI-Console Connect/' . KICC_VERSION . '; ' . home_url('/'),
                    ),
                    'body' => wp_json_encode($payload),
                )
            );

            if (is_wp_error($response)) {
                return array('ok' => false, 'count' => count($clean_urls), 'status' => 0);
            }

            $status = (int) wp_remote_retrieve_response_code($response);

            return array(
                'ok' => $status >= 200 && $status < 300,
                'count' => count($clean_urls),
                'status' => $status,
            );
        } catch (Throwable $exception) {
            return array('ok' => false, 'count' => count($clean_urls), 'status' => 0);
        }
    }

    /**
     * @return string
     */
    public static function get_indexnow_key()
    {
        $entitlements = KICC_Connect::get_entitlements();
        if (!is_array($entitlements) || 'ok' !== (string) ($entitlements['status'] ?? '')) {
            return '';
        }

        $key = isset($entitlements['indexnow_key']) ? (string) $entitlements['indexnow_key'] : '';

        return 1 === preg_match('/^[a-f0-9]{32,64}$/', $key) ? $key : '';
    }
}
