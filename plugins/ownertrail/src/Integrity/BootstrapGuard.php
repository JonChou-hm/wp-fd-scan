<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

/**
 * R9: the files that run before WordPress does.
 *
 * The code check compares wp-config.php and .htaccess with the first copy
 * OwnerTrail saw, which proves nothing when the site was already infected
 * on that day. This reads them, and the other start-up files, for the
 * shapes a loader takes instead: hidden text decoded and run, a stylesheet
 * or image loaded as PHP, PHP told to run another file before every page,
 * search engines sent somewhere visitors are not, and sitemaps that list
 * another site's pages.
 *
 * Files are read, never run, and never shown: a finding names the file, the
 * kind of thing found and its line, not its content. wp-config.php holds
 * the database password.
 */
final class BootstrapGuard
{
    const RULE = 'R9';
    const SLUG = 'bootstrap';
    const RESULTS_OPTION = 'ownertrail_bootstrap_results';
    const SEEN_OPTION = 'ownertrail_bootstrap_seen';

    /** Read at most this much of one file. */
    const MAX_BYTES = 2097152;
    /** A line longer than this in a start-up file is packed code. */
    const LONG_LINE = Inspector::LONG_LINE;

    const PHP_FILES = array('wp-config.php', 'index.php', 'wp-blog-header.php', 'wp-load.php', 'wordfence-waf.php');
    const SERVER_FILES = array('.htaccess', '.user.ini');
    const SEO_FILES = array('robots.txt', 'sitemap.xml', 'sitemap_index.xml', 'maps.xml');

    /** Shared with Inspector, which holds the PHP reading R9 uses. */
    const DECODERS = Inspector::DECODERS;
    const EXECUTORS = Inspector::EXECUTORS;
    /** Extensions that are never code: loading one as PHP is the trick. */
    const ASSET_TYPES = Inspector::ASSET_TYPES;
    const PHP_TYPES = array('php', 'phtml', 'php5', 'php7', 'php8', 'phar', 'inc');
    /** Prepend files a known firewall installs on purpose. */
    const KNOWN_PREPENDS = array('wordfence-waf.php');
    const SEARCH_BOTS = 'google|googlebot|bingbot|bing|msnbot|yahoo|slurp|yandex|baidu|baiduspider|duckduckbot|naver|sogou';

    const HIGH = array('decoder', 'runs_code', 'wrapper', 'include_asset', 'disguised', 'nonascii_var', 'packed', 'prepend', 'handler', 'bot_rewrite', 'referer_redirect', 'foreign_sitemap', 'foreign_urls');
    const MEDIUM = array('anon_class', 'goto', 'long_line', 'prepend_missing', 'new_file');

    /** @var Plugin */
    private $plugin;
    /** @var string */
    private $root;
    /** @var string */
    private $host;

    /**
     * @param string $root the folder WordPress is installed in (ABSPATH)
     * @param string $host this site's own host, from home_url()
     */
    public function __construct(Plugin $plugin, string $root, string $host)
    {
        $this->plugin = $plugin;
        $this->root = rtrim(str_replace(chr(92), '/', $root), '/');
        $this->host = self::bareHost($host);
    }

    public static function fromWordPress(Plugin $plugin): ?self
    {
        if (!defined('ABSPATH')) {
            return null;
        }

        return new self($plugin, ABSPATH, (string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }

    /**
     * Reads every start-up file, stores what it found for the Code screen,
     * and records one R9 finding when anything is wrong.
     *
     * @return array<string, array{present: bool, signals: array<string, int[]>, severity: string}>
     */
    public function check(int $now): array
    {
        $seen = get_option(self::SEEN_OPTION, array());
        $firstLook = !is_array($seen) || $seen === array();
        $seen = is_array($seen) ? $seen : array();
        $results = array();
        $nextSeen = array();

        foreach ($this->files() as $name => $path) {
            $present = $path !== null && is_file($path) && !is_link($path);
            $signals = array();
            // A file the web server may not read (or that security software holds
            // open) is listed as present with nothing found, never an error.
            $content = $present && is_readable($path) ? file_get_contents($path, false, null, 0, self::MAX_BYTES) : false;
            if ($present && $content !== false) {
                $signals = $this->signals($name, $content);
                $mode = (int) (fileperms($path) & 0777);
                $before = isset($seen[$name]) && is_array($seen[$name]) ? $seen[$name] : null;
                if ($before === null && !$firstLook && in_array($name, self::SEO_FILES, true) && $name !== 'robots.txt') {
                    $signals['new_file'] = array();
                }
                if ($before !== null && isset($before['mode']) && in_array($name, array('wp-config.php', '.htaccess'), true)
                    && ((int) $before['mode'] & 0200) && !($mode & 0200)) {
                    $signals['read_only'] = array();
                }
                $nextSeen[$name] = array('mode' => $mode, 'hash' => (string) hash('sha256', $content));
            }
            $results[$name] = array('present' => $present, 'signals' => $signals, 'severity' => self::severityOf($signals));
        }

        update_option(self::SEEN_OPTION, $nextSeen, false);
        update_option(self::RESULTS_OPTION, array('checked' => $now, 'files' => $results), false);
        $this->record($results, $nextSeen, $now);

        return $results;
    }

    /** @return array<string, string|null> display name => absolute path, or null when it cannot exist */
    private function files(): array
    {
        $out = array();
        foreach (array_merge(self::PHP_FILES, self::SERVER_FILES, self::SEO_FILES) as $name) {
            $out[$name] = $this->root . '/' . $name;
        }
        // WordPress also loads wp-config.php from one folder up, when that
        // folder is not itself another WordPress install.
        if (!is_file($out['wp-config.php'])) {
            $parent = dirname($this->root);
            $out['wp-config.php'] = is_file($parent . '/wp-config.php') && !is_file($parent . '/wp-settings.php') ? $parent . '/wp-config.php' : null;
        }

        return $out;
    }

    /** @return array<string, int[]> signal => line numbers (empty when a line means nothing) */
    public function signals(string $name, string $content): array
    {
        if (in_array($name, self::PHP_FILES, true)) {
            return self::phpSignals($content);
        }
        if ($name === '.htaccess') {
            return self::htaccessSignals($content, $this->root);
        }
        if ($name === '.user.ini') {
            return self::userIniSignals($content, $this->root);
        }
        if ($name === 'robots.txt') {
            return $this->robotsSignals($content);
        }

        return $this->sitemapSignals($content);
    }

    /**
     * Single signs of a loader, by line. The reading itself lives in
     * Inspector, which applies the same rules to every file on the site.
     *
     * @return array<string, int[]>
     */
    public static function phpSignals(string $content): array
    {
        return Inspector::phpSignals($content);
    }

    /** @return array<string, int[]> */
    public static function htaccessSignals(string $content, string $root): array
    {
        $signals = array();
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $lines = is_array($lines) ? $lines : array();
        $pending = null; // a search-engine condition waiting for its RewriteRule
        foreach ($lines as $i => $raw) {
            $line = trim($raw);
            $number = $i + 1;
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^php_value\s+auto_(?:prepend|append)_file\s+["\']?([^"\'\s]+)/i', $line, $m)) {
                self::prepend($signals, $m[1], $root, $number);
            } elseif (preg_match('/^(?:AddHandler|AddType)\s+(\S+)\s+(.+)$/i', $line, $m) && preg_match('/php|x-httpd/i', $m[1])) {
                foreach (preg_split('/\s+/', strtolower($m[2])) as $extension) {
                    if (in_array(ltrim((string) $extension, '.'), self::ASSET_TYPES, true)) {
                        $signals['handler'][] = $number;
                        break;
                    }
                }
            } elseif (preg_match('/^RewriteCond\s+%\{HTTP_USER_AGENT\}\s+(.+)$/i', $line, $m) && preg_match('/' . self::SEARCH_BOTS . '/i', $m[1])) {
                $pending = array('bot_rewrite', $number);
            } elseif (preg_match('/^RewriteCond\s+%\{HTTP_REFERER\}\s+(.+)$/i', $line, $m) && preg_match('/' . self::SEARCH_BOTS . '/i', $m[1])) {
                $pending = array('referer_redirect', $number);
            } elseif (preg_match('/^RewriteRule\s+(\S+)\s+(\S+)(?:\s+\[([^\]]*)\])?/i', $line, $m)) {
                if ($pending !== null) {
                    $flags = isset($m[3]) ? strtoupper($m[3]) : '';
                    // Refusing a crawler ([F], [G]) is blocking, not cloaking.
                    $blocks = (bool) preg_match('/(^|,)\s*(F|G|FORBIDDEN|GONE)\s*(,|$)/', $flags);
                    $redirects = (bool) preg_match('#^https?://#i', $m[2]) || (bool) preg_match('/(^|,)\s*R(=\d+)?\s*(,|$)/', $flags);
                    if (!$blocks && ($pending[0] === 'bot_rewrite' || $redirects)) {
                        $signals[$pending[0]][] = $pending[1];
                    }
                }
                $pending = null;
            } elseif (preg_match('/^RewriteCond\b/i', $line)) {
                continue; // another condition on the same rule
            } else {
                $pending = null;
            }
        }

        return array_map(static function (array $lines): array {
            return array_slice(array_values(array_unique($lines)), 0, 5);
        }, $signals);
    }

    /** @return array<string, int[]> */
    public static function userIniSignals(string $content, string $root): array
    {
        $signals = array();
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: array() as $i => $raw) {
            $line = trim($raw);
            if ($line !== '' && $line[0] !== ';' && preg_match('/^auto_(?:prepend|append)_file\s*=\s*["\']?([^"\'\s;]+)/i', $line, $m)) {
                self::prepend($signals, $m[1], $root, $i + 1);
            }
        }

        return $signals;
    }

    /** PHP told to run a file before (or after) every request. */
    private static function prepend(array &$signals, string $target, string $root, int $line): void
    {
        if (strtolower($target) === 'none' || $target === '') {
            return;
        }
        $path = $target[0] === '/' || preg_match('#^[A-Za-z]:#', $target) ? $target : $root . '/' . $target;
        if (!is_file($path)) {
            // An orphaned hook: often what a cleanup leaves when it deletes the loader but not the line.
            $signals['prepend_missing'][] = $line;
        } elseif (!in_array(strtolower(basename($target)), self::KNOWN_PREPENDS, true)) {
            $signals['prepend'][] = $line;
        }
    }

    /** @return array<string, int[]> */
    private function robotsSignals(string $content): array
    {
        $signals = array();
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: array() as $i => $line) {
            if (preg_match('/^\s*sitemap\s*:\s*(\S+)/i', $line, $m) && $this->foreign($m[1])) {
                $signals['foreign_sitemap'][] = $i + 1;
            }
        }

        return array_map(static function (array $lines): array {
            return array_slice($lines, 0, 5);
        }, $signals);
    }

    /** A sitemap is never parsed as XML here: only its <loc> addresses are read. */
    private function sitemapSignals(string $content): array
    {
        if (!preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $content, $m, PREG_OFFSET_CAPTURE)) {
            return array();
        }
        $lines = array();
        foreach ($m[1] as $match) {
            if ($this->foreign(html_entity_decode((string) $match[0], ENT_QUOTES | ENT_XML1, 'UTF-8'))) {
                $lines[] = substr_count($content, "\n", 0, (int) $match[1]) + 1;
                if (count($lines) >= 5) {
                    break;
                }
            }
        }

        return $lines === array() ? array() : array('foreign_urls' => $lines);
    }

    /** Whether an address points at a different site. www. and letter case do not count. */
    private function foreign(string $url): bool
    {
        $host = self::bareHost((string) wp_parse_url(trim($url), PHP_URL_HOST));
        if ($host === '' || $this->host === '' || $host === $this->host) {
            return false;
        }
        // cdn.example.org or a parent domain serving the sitemap is still this site.
        return !self::subdomainOf($host, $this->host) && !self::subdomainOf($this->host, $host);
    }

    /** Whether $a is a subdomain of $b. */
    private static function subdomainOf(string $a, string $b): bool
    {
        return substr($a, -strlen('.' . $b)) === '.' . $b;
    }

    private static function bareHost(string $host): string
    {
        $host = strtolower(trim($host));

        return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
    }

    /** @param array<string, int[]> $signals */
    public static function severityOf(array $signals): string
    {
        if (array_intersect(array_keys($signals), self::HIGH) !== array()) {
            return Event::SEVERITY_HIGH;
        }
        if (array_intersect(array_keys($signals), self::MEDIUM) !== array()) {
            return Event::SEVERITY_MEDIUM;
        }

        return $signals === array() ? '' : Event::SEVERITY_LOW;
    }

    /** One finding for everything wrong right now; never the same one twice; a note once it is all clean again. */
    private function record(array $results, array $seen, int $now): void
    {
        $flagged = array();
        $severity = '';
        foreach ($results as $name => $result) {
            if ($result['signals'] === array()) {
                continue;
            }
            $flagged[$name] = $result['signals'];
            if (Event::severityRank($result['severity']) > Event::severityRank($severity)) {
                $severity = $result['severity'];
            }
        }
        $events = $this->plugin->events();
        $open = array_values(array_filter($events->forSlugSince(self::SLUG, 0), static function (Event $event): bool {
            return $event->ruleId === self::RULE && $event->acknowledgedAt === null && $event->id !== null;
        }));

        if ($flagged === array()) {
            foreach ($open as $event) {
                if (!isset($event->detail['restored_at'])) {
                    $events->markRestored((int) $event->id, $now);
                }
            }

            return;
        }

        $pairs = array();
        foreach ($flagged as $name => $signals) {
            ksort($signals);
            $pairs[] = $name . ':' . (isset($seen[$name]['hash']) ? $seen[$name]['hash'] : '') . ':' . implode(',', array_keys($signals));
        }
        sort($pairs);
        $fingerprint = md5(implode("\n", $pairs));

        $names = array_keys($flagged);
        $summary = sprintf(
            /* translators: 1: number of files, 2: comma-separated file names */
            _n('%1$d start-up file looks tampered with: %2$s.', '%1$d start-up files look tampered with: %2$s.', count($names), 'ownertrail'),
            count($names),
            implode(', ', $names)
        );
        $event = new Event(self::SLUG, self::RULE, $severity, $summary, array('files' => $names, 'signals' => $flagged, 'fingerprint' => $fingerprint), $now);
        if (\OwnerTrail\Storage\Findings::record($events, $event) === null) {
            return;
        }
        \OwnerTrail\Notify\UrgentAlert::take($event, false);
        /** This action is documented in src/Integrity/Runner.php. */
        do_action('ownertrail_code_finding', $event, self::SLUG);
    }

    /** What one signal means, for the Code screen and the history. */
    public static function label(string $signal): string
    {
        $labels = array(
            'decoder' => __('decodes hidden text (encoded or compressed)', 'ownertrail'),
            'runs_code' => __('runs code it builds while running', 'ownertrail'),
            'wrapper' => __('loads a file through a stream wrapper such as compress.zlib://', 'ownertrail'),
            'include_asset' => __('loads a stylesheet, image or text file as PHP', 'ownertrail'),
            'disguised' => __('writes a PHP keyword in mixed case, a trick to get past scanners', 'ownertrail'),
            'nonascii_var' => __('uses variable names in non-Latin letters', 'ownertrail'),
            'packed' => __('holds a long encoded string', 'ownertrail'),
            'anon_class' => __('defines a class with no name', 'ownertrail'),
            'goto' => __('jumps with goto, rare outside obfuscated code', 'ownertrail'),
            'long_line' => __('has a line over 2,000 characters long', 'ownertrail'),
            'prepend' => __('makes PHP run another file before every page', 'ownertrail'),
            'prepend_missing' => __('makes PHP run a file before every page, but that file is gone', 'ownertrail'),
            'handler' => __('makes the server run stylesheets, scripts or images as PHP', 'ownertrail'),
            'bot_rewrite' => __('sends search engines somewhere visitors are not sent (fine for a prerendering service, cloaking otherwise)', 'ownertrail'),
            'referer_redirect' => __('redirects visitors who arrive from a search engine', 'ownertrail'),
            'foreign_sitemap' => __('points search engines at a sitemap on another site', 'ownertrail'),
            'foreign_urls' => __('lists pages on another site', 'ownertrail'),
            'new_file' => __('appeared after OwnerTrail first looked, and overrides the sitemap WordPress makes', 'ownertrail'),
            'read_only' => __('was made read-only since OwnerTrail last looked', 'ownertrail'),
        );

        return isset($labels[$signal]) ? $labels[$signal] : $signal;
    }
}
