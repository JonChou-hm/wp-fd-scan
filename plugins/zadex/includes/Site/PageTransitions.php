<?php
namespace Zadex\Site;

defined('ABSPATH') || exit;

use Zadex\Assets;
use Zadex\Editor\EditorLoader;
use Zadex\Settings;

/**
 * Page transitions + preloader (T163). Configured in the editor's Site settings > "Page transitions" and stored in
 * the global settings (`zadex_global` option, key `pageTransitions`, shape in src/editor/core/pageTransitions.ts).
 *
 * When enabled (never in wp-admin or the editor) it prints, site-wide:
 *  - in <head>, through the WordPress queues (handle `zadex-pt`, enqueued on wp_enqueue_scripts): the critical CSS
 *    (includes/Site/page-transitions.css + --zx-pt-* variables) and a tiny inline script that marks <html>
 *    (`zx-pt-js`, `zx-pt-preloading`, data-zx-pt-enter / -exit) and passes the runtime options on
 *    `window.zadexTransitions`;
 *  - wp_body_open (wp_footer fallback): the preloader markup `.zx-preloader[data-zx-ignore]`;
 *  - the `src/frontend/transitions.ts` entry (Assets::ENTRY_TRANSITIONS) which hides the preloader after load +
 *    the minimum display time, plays the enter animation and the exit animation on eligible link clicks.
 */
final class PageTransitions
{
    public const PRELOADERS = ['spinner', 'dots', 'bar', 'pulse', 'logo'];
    public const ANIMATIONS = ['none', 'fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'zoom-in', 'zoom-out'];

    private Settings $settings;
    private ?Assets $assets;
    private bool $printed = false;

    public function __construct(Settings $settings, ?Assets $assets = null)
    {
        $this->settings = $settings;
        $this->assets = $assets;
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_head'], 1);
        add_action('wp_body_open', [$this, 'print_preloader'], 1);
        add_action('wp_footer', [$this, 'print_footer'], 6);
    }

    /** Defaults (same as defaultPageTransitions() in src/editor/core/pageTransitions.ts). */
    public static function defaults(): array
    {
        return [
            'enabled'        => false,
            'preloader'      => false,
            'preloaderType'  => 'spinner',
            'preloaderColor' => '',
            'preloaderBg'    => '',
            'preloaderLogo'  => null,
            'preloaderSize'  => 48,
            'minDisplay'     => 300,
            'enter'          => 'fade',
            'exit'           => 'fade',
            'duration'       => 400,
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- CSS selector option of the page transitions, not a query argument.
            'exclude'        => '',
        ];
    }

    /** Strict shape (mirrors normalizePageTransitions()). */
    public static function sanitize($input): array
    {
        $d = self::defaults();
        $in = is_array($input) ? $input : [];
        $logo = null;
        if (isset($in['preloaderLogo']) && is_array($in['preloaderLogo']) && !empty($in['preloaderLogo']['url']) && is_string($in['preloaderLogo']['url'])) {
            $url = esc_url_raw($in['preloaderLogo']['url']);
            if ($url !== '') {
                $logo = [
                    'id'  => isset($in['preloaderLogo']['id']) && is_numeric($in['preloaderLogo']['id']) ? (int) $in['preloaderLogo']['id'] : 0,
                    'url' => $url,
                    'alt' => isset($in['preloaderLogo']['alt']) && is_string($in['preloaderLogo']['alt']) ? sanitize_text_field($in['preloaderLogo']['alt']) : '',
                ];
            }
        }
        $exclude = isset($in['exclude']) && is_string($in['exclude']) ? html_entity_decode($in['exclude'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        return [
            'enabled'        => ($in['enabled'] ?? false) === true,
            'preloader'      => ($in['preloader'] ?? false) === true,
            'preloaderType'  => self::pick($in['preloaderType'] ?? '', self::PRELOADERS, $d['preloaderType']),
            'preloaderColor' => FloatingButtons::color($in['preloaderColor'] ?? ''),
            'preloaderBg'    => FloatingButtons::color($in['preloaderBg'] ?? ''),
            'preloaderLogo'  => $logo,
            'preloaderSize'  => self::int($in['preloaderSize'] ?? null, $d['preloaderSize'], 16, 400),
            'minDisplay'     => self::int($in['minDisplay'] ?? null, $d['minDisplay'], 0, 10000),
            'enter'          => self::pick($in['enter'] ?? '', self::ANIMATIONS, $d['enter']),
            'exit'           => self::pick($in['exit'] ?? '', self::ANIMATIONS, $d['exit']),
            'duration'       => self::int($in['duration'] ?? null, $d['duration'], 100, 3000),
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- CSS selector option of the page transitions, not a query argument.
            'exclude'        => substr(wp_strip_all_tags($exclude), 0, 2000),
        ];
    }

    public function options(): array
    {
        $global = $this->settings->global();
        return self::sanitize($global['pageTransitions'] ?? []);
    }

    /** Whether the feature runs on this request. */
    public function active(): bool
    {
        if (is_admin() || EditorLoader::mode() !== '' || (function_exists('wp_is_json_request') && wp_is_json_request())) {
            return false;
        }
        $o = $this->options();
        return $o['enabled'] && ($o['preloader'] || $o['enter'] !== 'none' || $o['exit'] !== 'none');
    }

    /** Exclusion selectors as a list (one per line or comma separated). @return string[] */
    public static function selectors(string $exclude): array
    {
        $parts = preg_split('/[\r\n,]+/', $exclude) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn(string $s): bool => $s !== '' && strlen($s) <= 200));
    }

    /** wp_enqueue_scripts: the critical CSS and the init script (both printed in <head> by WordPress). */
    public function enqueue_head(): void
    {
        if (!$this->active()) {
            return;
        }
        $o = $this->options();
        wp_register_style('zadex-pt', false, [], ZADEX_VERSION);
        wp_add_inline_style('zadex-pt', wp_strip_all_tags(self::head_css($o)));
        wp_enqueue_style('zadex-pt');
        wp_register_script('zadex-pt', false, [], ZADEX_VERSION, false);
        wp_add_inline_script('zadex-pt', 'window.zadexTransitions=' . wp_json_encode(self::head_config($o), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . ';' . self::HEAD_INIT_JS);
        wp_enqueue_script('zadex-pt');
    }

    /** Critical CSS: the --zx-pt-* variables + includes/Site/page-transitions.css (comments stripped). */
    public static function head_css(array $o): string
    {
        $vars = '--zx-pt-duration:' . (int) $o['duration'] . 'ms;--zx-pt-size:' . (int) $o['preloaderSize'] . 'px;';
        if ($o['preloaderBg'] !== '') {
            $vars .= '--zx-pt-bg:' . $o['preloaderBg'] . ';';
        }
        if ($o['preloaderColor'] !== '') {
            $vars .= '--zx-pt-color:' . $o['preloaderColor'] . ';';
        }
        $file = __DIR__ . '/page-transitions.css'; // local plugin file (not a URL, never user input)
        $css = is_readable($file) ? (string) file_get_contents($file) : '';
        $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? $css;
        return ':root{' . $vars . '}' . str_ireplace('</style', '<\/style', trim($css));
    }

    /**
     * Static init script, printed right after `window.zadexTransitions` (the runtime options, JSON-encoded at the
     * wp_add_inline_script() call): marks the html element before the first paint.
     */
    public const HEAD_INIT_JS = '(function(h,c){if(!c){return;}h.classList.add("zx-pt-js");if(c.preloader){h.classList.add("zx-pt-preloading");}h.setAttribute("data-zx-pt-enter",c.enter);h.setAttribute("data-zx-pt-exit",c.preloader?"overlay":c.exit);})(document.documentElement,window.zadexTransitions);';

    /** Runtime options of the page transitions (`window.zadexTransitions`). */
    public static function head_config(array $o): array
    {
        return [
            'preloader'  => (bool) $o['preloader'],
            'minDisplay' => (int) $o['minDisplay'],
            'duration'   => (int) $o['duration'],
            'enter'      => (string) $o['enter'],
            'exit'       => (string) $o['exit'],
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- CSS selector option of the page transitions, not a query argument.
            'exclude'    => self::selectors((string) $o['exclude']),
        ];
    }

    /** The complete head script as printed (options + init), for tests. */
    public static function head_script(array $o): string
    {
        return 'window.zadexTransitions=' . wp_json_encode(self::head_config($o), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . ';' . self::HEAD_INIT_JS;
    }

    /** Preloader inner markup for a type (logo falls back to the spinner without an image). */
    public static function preloader_html(array $o): string
    {
        $type = $o['preloaderType'];
        if ($type === 'logo' && empty($o['preloaderLogo']['url'])) {
            $type = 'spinner';
        }
        switch ($type) {
            case 'dots':
                $inner = '<span class="zx-preloader__dots"><i></i><i></i><i></i></span>';
                break;
            case 'bar':
                $inner = '<span class="zx-preloader__bar"><i></i></span>';
                break;
            case 'pulse':
                $inner = '<span class="zx-preloader__pulse"></span>';
                break;
            case 'logo':
                $inner = '<img class="zx-preloader__logo" src="' . esc_url($o['preloaderLogo']['url']) . '" alt="' . esc_attr((string) ($o['preloaderLogo']['alt'] ?? '')) . '">';
                break;
            default:
                $inner = '<span class="zx-preloader__spinner"></span>';
        }
        return '<div class="zx-preloader zx-preloader--' . esc_attr($type) . '" data-zx-ignore role="status" aria-label="' . esc_attr__('Loading', 'zadex') . '">' . $inner . '</div>';
    }

    public function print_preloader(): void
    {
        if ($this->printed || !$this->active()) {
            return;
        }
        $o = $this->options();
        if (!$o['preloader']) {
            return;
        }
        $this->printed = true;
        echo wp_kses(self::preloader_html($o), \Zadex\Frontend\Kses::allowed_html()) . "\n";
    }

    /** wp_footer: preloader fallback for themes without wp_body_open + the runtime entry. */
    public function print_footer(): void
    {
        if (!$this->active()) {
            return;
        }
        $this->print_preloader();
        if ($this->assets) {
            $this->assets->enqueue_entry(Assets::ENTRY_TRANSITIONS, 'zadex-transitions');
        }
    }

    private static function pick($value, array $list, string $fallback): string
    {
        return is_string($value) && in_array($value, $list, true) ? $value : $fallback;
    }

    private static function int($value, int $fallback, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) round((float) $value))) : $fallback;
    }
}
