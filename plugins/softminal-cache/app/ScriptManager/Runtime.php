<?php

namespace SoftminalCache\App\ScriptManager;

use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Takes script and style files off pages according to the rules, by dequeuing them in WordPress
 * (the page's HTML is never edited), and remembers which files an administrator's page loaded so the
 * Script Manager can list them.
 *
 * Nothing is dequeued in the admin, on the login screen, in AJAX, cron or REST requests, in previews,
 * the Customizer or a page builder's editor.
 *
 * @phpstan-import-type Rule from Rules
 * @phpstan-import-type Context from Rules
 * @phpstan-import-type FileInfo from Seen
 */
final class Runtime
{
    /** @var list<Rule> */
    private array $rules;

    /** @var list<string> */
    private array $hosts;

    /** @var array<string, array<string, string>> Files removed on this request, by type then handle. */
    private array $removed = ['js' => [], 'css' => []];

    /** @var Context|null */
    private ?array $context = null;

    /**
     * @param list<Rule>   $rules Cleaned rules.
     * @param list<string> $hosts Hosts this site answers on.
     */
    public function __construct(array $rules, array $hosts)
    {
        $this->rules = $rules;
        $this->hosts = $hosts;
    }

    public function init(): void
    {
        if ($this->rules !== []) {
            add_action('wp_enqueue_scripts', [$this, 'apply'], 9999);
            add_action('wp_print_styles', [$this, 'apply'], 1);
            add_action('wp_print_scripts', [$this, 'apply'], 1);
            add_action('wp_footer', [$this, 'apply'], 1);
        }
        add_action('wp_footer', [$this, 'record'], 99999);
    }

    /** Take the files the rules keep off this page out of the queue. Safe to run more than once. */
    public function apply(): void
    {
        if (!$this->active()) {
            return;
        }
        $context = $this->context();

        foreach ([['js', wp_scripts()], ['css', wp_styles()]] as [$type, $registry]) {
            foreach (self::removals($this->rules, $type, $registry, $context) as $handle) {
                if ($type === 'js') {
                    wp_dequeue_script($handle);
                } else {
                    wp_dequeue_style($handle);
                }
                $this->removed[$type][$handle] = $handle;
            }
        }
    }

    /** Remember what this page loaded (administrators only, after everything has been printed). */
    public function record(): void
    {
        if (!$this->active() || !current_user_can('manage_options') || is_404() || is_search()) {
            return;
        }

        $context = $this->context();
        $files   = array_merge(
            self::entries('js', wp_scripts(), array_values($this->removed['js']), $this->hosts, [self::class, 'sizeOf']),
            self::entries('css', wp_styles(), array_values($this->removed['css']), $this->hosts, [self::class, 'sizeOf'])
        );
        $path = (string) strtok($context['path'], '?');
        Seen::record($context['home'] ? 'home' : substr(sha1($path), 0, 10), $context['home'] ? __('Homepage', 'softminal-cache') : substr($path, 0, 80), $path, $files);
    }

    /**
     * The files this page should lose.
     *
     * @param list<Rule> $rules
     * @param 'js'|'css' $type
     * @param object     $registry A WP_Scripts or WP_Styles.
     * @param Context    $context
     * @return list<string>
     */
    public static function removals(array $rules, string $type, $registry, array $context): array
    {
        $queued = self::strings($registry->queue ?? []);

        return $queued === [] ? [] : Rules::removals($rules, $type, $queued, self::dependencies($registry), $context);
    }

    /**
     * What every registered file depends on.
     *
     * @param object $registry
     * @return array<string, list<string>>
     */
    public static function dependencies($registry): array
    {
        $deps = [];
        foreach (is_array($registry->registered ?? null) ? $registry->registered : [] as $handle => $item) {
            if (is_object($item) && isset($item->deps) && is_array($item->deps)) {
                $deps[(string) $handle] = self::strings($item->deps);
            }
        }

        return $deps;
    }

    /**
     * The files a page printed (plus the ones we removed), as the list shown in the Script Manager.
     *
     * @param 'js'|'css'            $type
     * @param object                $registry
     * @param list<string>          $removed
     * @param list<string>          $hosts
     * @param callable(string, string, list<string>): int $sizeOf Returns the size in bytes of a file's address.
     * @return list<FileInfo>
     */
    public static function entries(string $type, $registry, array $removed, array $hosts, callable $sizeOf): array
    {
        $printed = self::strings($registry->done ?? []);
        $handles = array_values(array_unique(array_merge($printed, $removed)));
        $deps    = self::dependencies($registry);
        $files   = [];

        foreach ($handles as $handle) {
            $item = is_array($registry->registered ?? null) && isset($registry->registered[$handle]) && is_object($registry->registered[$handle]) ? $registry->registered[$handle] : null;
            $src  = $item !== null && isset($item->src) && is_string($item->src) ? $item->src : '';
            if ($src !== '' && $src[0] === '/' && strpos($src, '//') !== 0) {
                $src = rtrim((string) ($registry->base_url ?? ''), '/') . $src;
            }

            $files[] = [
                'handle'     => $handle,
                'type'       => $type,
                'from'       => self::from($src),
                'size'       => $src === '' ? 0 : $sizeOf($src, $type, $hosts),
                'requiredBy' => Rules::requiredBy($handle, $printed, $deps),
                'removed'    => in_array($handle, $removed, true),
            ];
        }

        return $files;
    }

    /**
     * Size of a local file in bytes, or 0 when it is not one of ours to read.
     *
     * @param list<string> $hosts
     */
    public static function sizeOf(string $src, string $type, array $hosts): int
    {
        $path = Assets::localPath($src, $type, $hosts);

        return $path === null ? 0 : (int) filesize($path);
    }

    /** Where a file comes from, in words: a plugin, the theme, WordPress, or another site. */
    public static function from(string $src): string
    {
        if ($src === '') {
            return 'WordPress';
        }
        $path = (string) wp_parse_url($src, PHP_URL_PATH);
        if (preg_match('~/plugins/([^/]+)/~', $path, $m) === 1) {
            return self::pretty($m[1]);
        }
        if (preg_match('~/themes/([^/]+)/~', $path, $m) === 1) {
            /* translators: %s: name of a theme */
            return sprintf(__('%s (theme)', 'softminal-cache'), self::pretty($m[1]));
        }
        if (strpos($path, '/wp-includes/') !== false || strpos($path, '/wp-admin/') !== false) {
            return 'WordPress';
        }
        $host = wp_parse_url($src, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'WordPress';
    }

    private static function pretty(string $slug): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }

    /** Whether rules may run on this request. */
    private function active(): bool
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }
        if (is_customize_preview() || is_preview() || Compat::builderRequest() !== null) {
            return false;
        }
        $page = isset($GLOBALS['pagenow']) && is_string($GLOBALS['pagenow']) ? $GLOBALS['pagenow'] : '';

        return $page !== 'wp-login.php';
    }

    /** @return Context */
    private function context(): array
    {
        if ($this->context === null) {
            // The path only: the page cache serves a page with only tracking arguments (?utm_…) from the clean address,
            // so a pattern must never be matched against text a visitor can put in the query string.
            $uri  = isset($_SERVER['REQUEST_URI']) ? (string) strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), '?') : '/';
            $shop = function_exists('is_woocommerce') && (is_woocommerce() || (function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout()) || (function_exists('is_account_page') && is_account_page()));

            $this->context = [
                'path'     => substr($uri, 0, 300),
                'loggedIn' => is_user_logged_in(),
                'home'     => is_front_page(),
                'shop'     => (bool) $shop,
            ];
        }

        return $this->context;
    }

    /**
     * @param mixed $values
     * @return list<string>
     */
    private static function strings($values): array
    {
        $out = [];
        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value) && $value !== '') {
                $out[] = $value;
            }
        }

        return $out;
    }
}
