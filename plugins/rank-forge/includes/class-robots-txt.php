<?php
/**
 * Rank Forge — Robots.txt Control
 *
 * Virtual robots.txt via WordPress filter. Auto-appends sitemap URL.
 * Admin textarea for custom rules.
 *
 * WordPress only serves the virtual robots.txt when no physical
 * `robots.txt` file exists in the webroot — otherwise the web server returns
 * the file directly and the `robots_txt` filter never runs. On hosts that
 * ship a default physical robots.txt (Hostinger is one of them) the settings
 * textarea appeared to do nothing. We now detect that file, mirror saved
 * content into it when possible, and surface a notice in Settings when we
 * can't (not writable, etc).
 *
 * FREE feature — available on all plans.
 *
 * @package RankForge
 * @since 1.2.0
 */

if (!defined('ABSPATH')) exit;

class RANKFORGE_Robots_Txt {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    /** Marker we embed in files we own, so we only overwrite our own content. */
    const MANAGED_MARKER = '# Managed by Rank Forge';

    /**
 * After a write that could not be done, the repair that runs on every `init` waits this long before it tries
 * again: finding out whether WordPress may write costs a temporary file in the site root. Saving the settings
 * and opening the settings screen do not wait.
 */
    const REPAIR_WAIT_KEY = 'rankforge_robots_repair_wait';
    const REPAIR_WAIT     = 12 * HOUR_IN_SECONDS;

    private function __construct() {
        add_filter('robots_txt', [$this, 'custom_robots_txt'], 10, 2);
        add_action('template_redirect', [$this, 'maybe_render_robots_txt'], 0);
        add_action('init', [$this, 'maybe_repair_managed_file'], 20);
        // Mirror saved settings into the physical file when the filter is bypassed.
        add_action('update_option_rankforge_robots_txt', [$this, 'sync_physical_file'], 10, 2);
        add_action('add_option_rankforge_robots_txt',    [$this, 'sync_physical_file_added'], 10, 2);
    }

    /**
 * Filter robots.txt output (virtual path, no physical file).
 */
    public function custom_robots_txt($output, $public) {
        $output = $this->build_output(get_option('rankforge_robots_txt', ''), $public);
        return $output;
    }

    public function maybe_repair_managed_file() {
        $this->ensure_managed_file_current(null, true);
    }

    /**
 * Serve /robots.txt directly on installs where the core robots handler
 * does not fire for subdirectory paths. This keeps the public endpoint
 * working even when WordPress falls through to the theme 404 template.
 */
    public function maybe_render_robots_txt() {
        $request_path = wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), PHP_URL_PATH);
        $target_path  = wp_parse_url(home_url('/robots.txt'), PHP_URL_PATH);
        if (empty($request_path) || empty($target_path)) return;

        $request_path = rtrim($request_path, '/');
        $target_path  = rtrim($target_path, '/');
        if ($request_path !== $target_path) return;

        global $wp_query;
        if (isset($wp_query)) {
            $wp_query->is_404 = false;
        }
        status_header(200);
        nocache_headers();
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        // Not HTML: plain-text robots.txt body sent with the text/plain
        // Content-Type header above and exit below. esc_html would
        // entity-encode the directive syntax (User-agent:, Disallow:, etc.)
        // and corrupt the file WordPress serves to crawlers.
        echo $this->build_output(get_option('rankforge_robots_txt', '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- non-HTML plain-text payload, see comment above
        exit;
    }

    /**
 * Build the final robots.txt body from custom content + WP public flag.
 */
    public function build_output($custom, $public = null) {
        if ($public === null) $public = get_option('blog_public');

        if ('0' === (string) $public) {
            // A site that asks not to be indexed names no sitemap (nor serves one, see RANKFORGE_Sitemap::sitemap_for),
            // as WordPress core does in its own robots.txt.
            return "User-agent: *\nDisallow: /\n";
        }
        if (!empty(trim((string) $custom))) {
            $out = $custom;
        } else {
            $out = self::get_default();
        }

        $sitemap_url = RANKFORGE_Sitemap::map_url();
        $out = $this->normalize_managed_sitemap_line($out, $sitemap_url);
        // The line of our index is added unless the text carries it (normalize_managed_sitemap_line has just made any
        // line of ours the address of this site). A Sitemap line typed for another map (the video map) is the
        // owner's and stays, but it does not stand in for the index: the screen promises the index line is automatic.
        if (!preg_match('/^\s*Sitemap:\s*' . preg_quote($sitemap_url, '/') . '\s*$/mi', $out)) {
            $out = rtrim($out) . "\n\nSitemap: " . $sitemap_url . "\n";
        }
        return $out;
    }

    /**
 * Cloned sites can carry a managed robots.txt whose Sitemap line still
 * points at the source environment. Rewrite Rank Forge's sitemap-index line
 * to this site's home URL while preserving any unrelated custom Sitemap
 * entries the user may have added.
 */
    private function normalize_managed_sitemap_line($body, $sitemap_url) {
        $lines = preg_split('/\r\n|\r|\n/', (string) $body);
        if (!is_array($lines)) return (string) $body;

        $normalized = [];
        $wrote_current = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*Sitemap:\s*(\S+)\s*$/i', $line, $m)) {
                $path  = wp_parse_url($m[1], PHP_URL_PATH);
                $query = wp_parse_url($m[1], PHP_URL_QUERY);
                // Our index is /sitemap_index.xml, or /?rankforge_sitemap=index on a site with plain permalinks: a line
                // written while the site had the other kind of permalinks is ours and follows the site.
                $is_index = (is_string($path) && basename($path) === 'sitemap_index.xml')
                    || (is_string($query) && preg_match('/(?:^|&)rankforge_sitemap=index(?:&|$)/', $query));
                if ($is_index) {
                    if (!$wrote_current) {
                        $normalized[] = 'Sitemap: ' . $sitemap_url;
                        $wrote_current = true;
                    }
                    continue;
                }
            }
            $normalized[] = $line;
        }

        return implode("\n", $normalized);
    }

    /**
 * Get default robots.txt content (for admin textarea placeholder).
 */
    public static function get_default() {
        return "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
    }

    /**
 * All candidate on-disk locations for robots.txt. On hosts where
 * WP is installed in a subfolder (public_html/wp/) the web server
 * DocumentRoot differs from ABSPATH — writing to ABSPATH creates
 * a file the browser never hits because /robots.txt maps to
 * DocumentRoot/robots.txt. We check and write to BOTH locations.
 *
 * Order: DocumentRoot first (browser-visible), ABSPATH second.
 */
    public static function physical_paths() {
        $paths = [];
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $doc = rtrim(sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT'])), "/\\") . '/robots.txt';
            $paths[] = $doc;
        }
        $abs = rtrim(ABSPATH, "/\\") . '/robots.txt';
        if (!in_array($abs, $paths, true)) $paths[] = $abs;
        return $paths;
    }

    /**
 * The primary path users should see / edit. Prefers the file the
 * browser actually serves — DocumentRoot — but falls back to
 * ABSPATH when no file exists under DocumentRoot.
 */
    public static function physical_path() {
        foreach (self::physical_paths() as $p) {
            if (file_exists($p)) return $p;
        }
        // No file exists anywhere — return DocumentRoot so a fresh
        // write lands where the browser will actually see it.
        $paths = self::physical_paths();
        return $paths[0] ?? (rtrim(ABSPATH, "/\\") . '/robots.txt');
    }

    /** Does a physical file exist at ANY candidate location? */
    public static function physical_exists() {
        foreach (self::physical_paths() as $p) {
            if (file_exists($p)) return true;
        }
        return false;
    }

    /**
 * Can Rank Forge write the primary physical file (or create it)? Only when WordPress writes
 * to that directory directly, and the file (or the directory, when there is no file yet) is writable.
 */
    public static function physical_writable() {
        $path = self::physical_path();
        $fs   = self::direct_filesystem(dirname($path));
        if ($fs === null) return false;
        return $fs->is_writable(file_exists($path) ? $path : dirname($path));
    }

    /**
 * The WordPress filesystem object robots.txt is written with, or null when WordPress would need
 * FTP or SSH details to write into $dir. Rank Forge uses the "direct" method and no other: it
 * never asks for credentials, and on a host that cannot write directly it leaves the file alone.
 * The admin screen says what to do instead (delete the file; the virtual one takes over).
 *
 * @param string $dir Directory the file lives in; the method is decided by what PHP may do there.
 * @return object|null A WP_Filesystem_Base, or null.
 */
    private static function direct_filesystem($dir) {
        global $wp_filesystem;

        if (!function_exists('get_filesystem_method') || !function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (get_filesystem_method([], $dir) !== 'direct') return null;
        if (!WP_Filesystem(false, $dir) || !is_object($wp_filesystem)) return null;
        return $wp_filesystem;
    }

    /**
 * The first bytes of a physical robots.txt (enough to find our marker), or false when it cannot be
 * read. Reading is plain PHP on purpose: whether a file is ours must not depend on who may write
 * it, or on a host that cannot write every managed file would look like the server's own.
 */
    private static function read_head($path) {
        if (!is_file($path) || !is_readable($path)) return false;
        return file_get_contents($path, false, null, 0, 256);
    }

    /** The whole physical robots.txt, or false when it cannot be read. See read_head. */
    private static function read_all($path) {
        if (!is_file($path) || !is_readable($path)) return false;
        return file_get_contents($path);
    }

    /** Was the primary physical file written by this plugin (contains our marker)? */
    public static function physical_managed() {
        foreach (self::physical_paths() as $path) {
            if (!file_exists($path)) continue;
            $head = self::read_head($path);
            if ($head === false) continue;
            // All existing files must be managed for the banner to show green.
            if (strpos($head, self::MANAGED_MARKER) === false) return false;
        }
        return self::physical_exists();
    }

    /**
 * HTTP-level snapshot of /robots.txt as served by the web server.
 * Cached for 60s to avoid hammering the site on every settings page load.
 * Returns ['body' => string, 'status' => int] or null on failure.
 */
    public static function http_snapshot($force = false) {
        $cache_key = 'rankforge_robots_http_snap';
        if (!$force) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) return $cached;
        }
        $resp = wp_remote_get(home_url('/robots.txt'), [
            'timeout'   => 6,
            'sslverify' => false,
            'headers'   => ['Cache-Control' => 'no-cache'],
        ]);
        if (is_wp_error($resp)) return null;
        $snap = [
            'body'   => (string) wp_remote_retrieve_body($resp),
            'status' => (int) wp_remote_retrieve_response_code($resp),
        ];
        set_transient($cache_key, $snap, 60);
        return $snap;
    }

    /**
 * Fires when rankforge_robots_txt option is updated. Mirror content into
 * the physical file if one exists, or always mirror when safe to do so.
 */
    public function sync_physical_file($old_value, $value) {
        $this->write_if_possible($value);
    }

    public function sync_physical_file_added($option, $value) {
        $this->write_if_possible($value);
    }

    /**
 * Write managed content to the physical robots.txt when:
 * - a physical file already exists and we own it, OR
 * - admin explicitly requested a takeover, OR
 * - no physical file exists yet (we can safely create one)
 * Returns true on write success, false otherwise.
 */
    public function write_if_possible($custom, $force_takeover = false) {
        $body = self::MANAGED_MARKER . "\n" . $this->build_output($custom);
        $any_success = false;
        $attempted   = false;
        $stuck       = false;

        // (re-fix 2026-04-17): write to ALL candidate locations. When
        // WP is installed in a subfolder (public_html/wp/), ABSPATH differs
        // from DocumentRoot and the browser's /robots.txt lands at the
        // DocumentRoot file — not ABSPATH. Writing to only one silently
        // produced the symptom "settings don't match served file".
        foreach (self::physical_paths() as $path) {
            $exists = file_exists($path);

            if ($exists && !$force_takeover) {
                // Only overwrite files we already own (have our marker).
                $head = self::read_head($path);
                $is_managed = $head !== false && strpos($head, self::MANAGED_MARKER) !== false;
                if (!$is_managed) continue;
            }

            $attempted = true;
            if ($this->write_to($path, $body)) {
                $any_success = true;
            } elseif ($exists) {
                $stuck = true; // a file that is there could not be replaced
            }
        }

        // Invalidate HTTP snapshot cache so the admin panel shows fresh state.
        delete_transient('rankforge_robots_http_snap');

        // A try that left a file as it was, or wrote nothing at all, holds the repair on `init` back (REPAIR_WAIT);
        // a try that worked ends the wait. A call that tried nothing changes nothing.
        if ($attempted) {
            if ($stuck || !$any_success) {
                set_transient(self::REPAIR_WAIT_KEY, 1, self::REPAIR_WAIT);
            } else {
                delete_transient(self::REPAIR_WAIT_KEY);
            }
        }

        return $any_success;
    }

    /**
 * Repair stale managed physical files in-place when the site has been
 * cloned. Unmanaged user/server files are never touched here.
 *
 * @param string|null $custom Content of the settings; null reads the saved option.
 * @param bool $wait True for the repair that runs on every `init`: after a try that failed it leaves
 * the host alone for REPAIR_WAIT. The settings screen and a save do not wait.
 */
    public function ensure_managed_file_current($custom = null, $wait = false) {
        $custom = $custom === null ? get_option('rankforge_robots_txt', '') : $custom;
        if (!$this->managed_file_is_stale($custom)) return false;
        if ($wait && get_transient(self::REPAIR_WAIT_KEY)) return false;

        return $this->write_if_possible($custom, true);
    }

    /**
 * What is the matter with the physical robots.txt, as the settings screen has to say it:
 * 'foreign' - a file that is not ours is in the site root (the server's own);
 * 'stale' - the file is ours but is not what the settings produce. Asked after the repair was tried
 * (ensure_managed_file_current), it is a file WordPress could not update;
 * '' - no file, or ours and up to date.
 *
 * @param string|null $custom Content of the settings; null reads the saved option.
 */
    public function physical_problem($custom = null) {
        if (!self::physical_exists()) return '';
        if (!self::physical_managed()) return 'foreign';
        return $this->managed_file_is_stale($custom) ? 'stale' : '';
    }

    /**
 * Is there a physical robots.txt of ours (it carries our marker) that is not what the settings produce
 * now: written by an earlier version, or by the site this one was cloned from?
 *
 * @param string|null $custom Content of the settings; null reads the saved option.
 */
    public function managed_file_is_stale($custom = null) {
        if (!self::physical_managed()) return false;
        $custom = $custom === null ? get_option('rankforge_robots_txt', '') : $custom;
        $expected = trim(self::MANAGED_MARKER . "\n" . $this->build_output($custom));
        $current  = [];

        foreach (self::physical_paths() as $path) {
            if (!file_exists($path)) continue;
            $body = self::read_all($path);
            if ($body !== false) $current[] = trim($body);
        }

        return !($current && count(array_unique($current)) === 1 && reset($current) === $expected);
    }

    /**
 * Low-level write, shared by write_if_possible across the candidate paths. Returns true on success.
 *
 * One way only: WP_Filesystem, and only when it is the "direct" method (see direct_filesystem).
 * Any other method, or a write that fails, is false: the caller says so on the screen.
 *
 * The content is written to a file of its own in the same directory and moved over robots.txt only when it
 * is complete, so a write that fails (disk full, quota) never costs the file that is there. The move also
 * replaces a file PHP may not open for writing, as long as the directory is writable (Hostinger ships a
 * robots.txt like that, mode 0444). WP_Filesystem::move removes the file in the way before it renames,
 * which is why the old file is not touched earlier than that.
 */
    private function write_to($path, $body) {
        $fs = self::direct_filesystem(dirname($path));
        if ($fs === null) return false;

        $tmp = $path . '.' . uniqid('', true) . '.tmp';
        if (!$fs->put_contents($tmp, $body, 0644)) {
            if ($fs->exists($tmp)) $fs->delete($tmp, false, 'f');
            return false;
        }
        if (!$fs->move($tmp, $path, true)) {
            $fs->delete($tmp, false, 'f');
            return false;
        }
        $fs->chmod($path, 0644);
        return true;
    }

    /**
 * The plugin goes (deactivation, deletion): take away the physical robots.txt it wrote.
 *
 * The file names this plugin's sitemap, which stops existing with the plugin, and the web server keeps serving the
 * file instead of WordPress's own. Only a file that is ours AND still what we wrote goes: its body is the one
 * write_to produces for the settings now (the marker and the text of build_output, nothing else). A file of the
 * server or the host (no marker), and a file the owner changed (the marker stays in an edited file), are never
 * touched: they may hold rules that are the owner's. Where the file cannot be deleted (a directory PHP may not write)
 * it stays, and is not reported.
 *
 * @return string The paths removed.
 */
    public function remove_unchanged_managed_files() {
        $expected = trim(self::MANAGED_MARKER . "\n" . $this->build_output(get_option('rankforge_robots_txt', '')));
        $removed  = [];
        foreach (self::physical_paths() as $path) {
            if (!file_exists($path)) continue;
            $body = self::read_all($path);
            if ($body === false || trim($body) !== $expected) continue;
            wp_delete_file($path);
            if (!file_exists($path)) $removed[] = $path;
        }
        delete_transient('rankforge_robots_http_snap');
        return $removed;
    }

    /**
 * Delete every managed physical file we own. Returns true if at least one
 * file was removed.
 */
    public function remove_managed_file() {
        $any = false;
        foreach (self::physical_paths() as $path) {
            if (!file_exists($path)) continue;
            $head = self::read_head($path);
            if ($head !== false && strpos($head, self::MANAGED_MARKER) !== false) {
                wp_delete_file($path);
                if (!file_exists($path)) $any = true;
            }
        }
        delete_transient('rankforge_robots_http_snap');
        return $any;
    }
}
