<?php

namespace SoftminalCache\App\Bloat;

use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Removes things WordPress adds to every page that most sites never use: the emoji script,
 * the embeds script, discovery links in the head, XML-RPC, and so on. Each one is a switch,
 * and every switch is off until it is turned on (a new install's Safe profile turns on only emoji).
 */
final class Bloat implements Module
{
    const HEARTBEAT = ['default', '60', '120', 'frontend'];
    const REVISIONS = [0, 3, 5, 10, 20];
    /** Editor autosave choices in seconds; 0 is WordPress's own interval. */
    const AUTOSAVE = [0, 120, 300, 600];
    /** On/off switches, older ones first. */
    const FLAGS = [
        'emoji', 'embeds', 'dashicons', 'xmlrpc', 'head_links', 'self_pingbacks', 'query_strings',
        'block_css', 'feeds', 'google_fonts', 'rest_anonymous', 'cart_fragments', 'woo_assets',
    ];

    public function id(): string
    {
        return 'bloat';
    }

    public function label(): string
    {
        return __('Bloat', 'softminal-cache');
    }

    public function defaults(): array
    {
        return [
            'emoji'          => false,
            'embeds'         => false,
            'dashicons'      => false,
            'xmlrpc'         => false,
            'head_links'     => false,
            'self_pingbacks' => false,
            'query_strings'  => false,
            'heartbeat'      => 'default',
            'revisions'      => 0,
            // Added in 1.1.3 (G14); see Extras.
            'block_css'      => false,
            'feeds'          => false,
            'google_fonts'   => false,
            'rest_anonymous' => false,
            'cart_fragments' => false,
            'woo_assets'     => false,
            'autosave'       => 0,
        ];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (isset($input['heartbeat']) && in_array((string) $input['heartbeat'], self::HEARTBEAT, true)) {
            $clean['heartbeat'] = (string) $input['heartbeat'];
        }
        if (isset($input['revisions']) && in_array((int) $input['revisions'], self::REVISIONS, true)) {
            $clean['revisions'] = (int) $input['revisions'];
        }
        if (isset($input['autosave']) && in_array((int) $input['autosave'], self::AUTOSAVE, true)) {
            $clean['autosave'] = (int) $input['autosave'];
        }

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);
        foreach (['dashicons', 'embeds', 'query_strings', 'block_css', 'google_fonts', 'woo_assets'] as $risky) {
            if ($now[$risky] && !$was[$risky]) {
                return true;
            }
        }

        return false;
    }

    public function isSupported(): bool
    {
        // Someone else already handles bloat: do not fight over the same hooks.
        return Compat::overlaps('bloat') === null;
    }

    public function isEnabled(array $settings): bool
    {
        return $this->options($settings) !== $this->defaults();
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = $this->options(\SoftminalCache\App\Cache\Config::get());

        if ($options['emoji']) {
            $this->removeEmoji();
        }
        if ($options['embeds']) {
            $this->removeEmbeds();
        }
        if ($options['dashicons']) {
            add_action('wp_enqueue_scripts', [$this, 'dropDashicons'], 100);
        }
        if ($options['xmlrpc']) {
            add_filter('xmlrpc_enabled', '__return_false');
            add_filter('wp_headers', [$this, 'dropPingbackHeader']);
            remove_action('wp_head', 'rsd_link');
        }
        if ($options['head_links']) {
            $this->removeHeadLinks();
        }
        if ($options['self_pingbacks']) {
            add_action('pre_ping', [$this, 'dropSelfPings']);
        }
        if ($options['query_strings']) {
            add_filter('script_loader_src', [$this, 'dropVersion'], 15);
            add_filter('style_loader_src', [$this, 'dropVersion'], 15);
        }
        if ($options['heartbeat'] !== 'default') {
            add_filter('heartbeat_settings', [$this, 'heartbeatSettings']);
            if ($options['heartbeat'] === 'frontend') {
                add_action('wp_enqueue_scripts', [$this, 'dropHeartbeat'], 100);
            }
        }
        if ($options['revisions'] > 0) {
            $keep = (int) $options['revisions'];
            add_filter('wp_revisions_to_keep', static fn(): int => $keep);
        }

        (new Extras($options))->boot();
    }

    /**
     * Just this module's settings, cleaned.
     *
     * @param array<string, mixed> $settings Settings, or a module section.
     * @return array<string, mixed>
     */
    private function options(array $settings): array
    {
        $section = isset($settings['modules']) && is_array($settings['modules']) && isset($settings['modules'][$this->id()]) && is_array($settings['modules'][$this->id()])
            ? $settings['modules'][$this->id()]
            : [];

        return $this->sanitize($section);
    }

    private function removeEmoji(): void
    {
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        add_filter('tiny_mce_plugins', [$this, 'dropEmojiEditorPlugin']);
        // With the script gone, nothing needs the emoji image host: older WordPress versions add a DNS hint for it
        // from these filters, and an empty address is skipped.
        add_filter('emoji_svg_url', '__return_empty_string');
        add_filter('emoji_url', '__return_empty_string');
    }

    private function removeEmbeds(): void
    {
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('wp_head', 'wp_oembed_add_host_js');
        remove_filter('embed_oembed_html', 'wp_maybe_enqueue_oembed_host_js');
        add_action('wp_enqueue_scripts', [$this, 'dropEmbedScript'], 100);
    }

    private function removeHeadLinks(): void
    {
        remove_action('wp_head', 'rsd_link');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('wp_head', 'wp_shortlink_wp_head', 10);
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'rest_output_link_wp_head', 10);
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('template_redirect', 'rest_output_link_header', 11);
        remove_action('template_redirect', 'wp_shortlink_header', 11);
        add_filter('the_generator', '__return_empty_string');
    }

    /**
     * @param mixed $plugins
     * @return mixed
     */
    public function dropEmojiEditorPlugin($plugins)
    {
        return is_array($plugins) ? array_values(array_diff($plugins, ['wpemoji'])) : $plugins;
    }

    public function dropEmbedScript(): void
    {
        wp_dequeue_script('wp-embed');
        wp_deregister_script('wp-embed');
    }

    /** Visitors lose the icon font; logged-in users keep it for the admin bar. */
    public function dropDashicons(): void
    {
        if (!is_user_logged_in()) {
            wp_dequeue_style('dashicons');
            wp_deregister_style('dashicons');
        }
    }

    /**
     * @param mixed $headers
     * @return mixed
     */
    public function dropPingbackHeader($headers)
    {
        if (is_array($headers)) {
            unset($headers['X-Pingback']);
        }

        return $headers;
    }

    /** @param array<int|string, string> $links */
    public function dropSelfPings(&$links): void
    {
        $home = home_url();
        foreach ($links as $index => $link) {
            if (strpos((string) $link, $home) === 0) {
                unset($links[$index]);
            }
        }
    }

    /** Remove ?ver= from this site's own scripts and styles. Others keep theirs. */
    public function dropVersion(string $src): string
    {
        if (is_admin() || strpos($src, 'ver=') === false) {
            return $src;
        }
        $relative = strpos($src, '/') === 0 && strpos($src, '//') !== 0;
        $local = $relative || strpos($src, home_url()) === 0 || strpos($src, site_url()) === 0;

        return $local ? remove_query_arg('ver', $src) : $src;
    }

    /**
     * @param mixed $settings
     * @return mixed
     */
    public function heartbeatSettings($settings)
    {
        $mode = $this->options(\SoftminalCache\App\Cache\Config::get())['heartbeat'];
        if (is_array($settings) && in_array($mode, ['60', '120'], true)) {
            $settings['interval'] = (int) $mode;
        }

        return $settings;
    }

    /** The front end rarely needs it; the editor and dashboard keep theirs. */
    public function dropHeartbeat(): void
    {
        wp_deregister_script('heartbeat');
    }
}
