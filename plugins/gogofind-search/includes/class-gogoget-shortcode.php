<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * In-content shortcode: [gogo_search type="bar|icon"]
 */
class GogoGet_Shortcode
{
    /** @var list<string> */
    private const WIDTH_MODES = ['content', 'full', 'grow'];

    public static function init(): void
    {
        add_shortcode('gogo_search', [self::class, 'render']);
        add_action('wp_enqueue_scripts', [self::class, 'maybe_enqueue_assets']);
    }

    public static function normalize_width(string $width): string
    {
        $width = strtolower(trim($width));
        return in_array($width, self::WIDTH_MODES, true) ? $width : 'content';
    }

    /**
     * Width passed to the CDN widget (content = capped bar, full = use parent width).
     */
    public static function widget_width_attr(string $width): string
    {
        return self::normalize_width($width) === 'content' ? 'content' : 'full';
    }

    public static function width_wrapper_class(string $width): string
    {
        $width = self::normalize_width($width);
        if ($width === 'full') {
            return 'gogo-search-width-full';
        }
        if ($width === 'grow') {
            return 'gogo-search-width-grow';
        }

        return '';
    }

    /** Optional hex override; empty uses the Appearance color. */
    public static function resolve_accent_color(string $override): string
    {
        $raw = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $override) ?? '');
        if ($raw === '') {
            return GogoGet_Options::get_theme_color();
        }

        return GogoGet_Options::normalize_theme_color($override);
    }

    /** Returns normalized 6-digit hex without #, or empty when unset/invalid. */
    public static function optional_color(string $override): string
    {
        $raw = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $override) ?? '');
        if ($raw === '') {
            return '';
        }
        if (strlen($raw) === 3) {
            $raw = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
        }

        return strlen($raw) === 6 ? $raw : '';
    }

    public static function maybe_enqueue_assets(): void
    {
        // Inline widget assets are enqueued on demand in render() / enqueue_inline_widget().
        // Template parts (header/footer) are not in $post, so do not gate on post content here.
    }

    public static function enqueue_inline_widget(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        wp_enqueue_style(
            'gogoget-search-frontend',
            GOGOGET_PLUGIN_URL . 'assets/block/frontend.css',
            [],
            GOGOGET_PLUGIN_VERSION
        );

        wp_enqueue_style(
            'gogoget-inline-widget',
            GogoGet_Env::inline_widget_style_url(),
            ['gogoget-search-frontend'],
            GOGOGET_PLUGIN_VERSION
        );

        // React comes from WordPress core (not bundled) — required by Plugin Check.
        wp_enqueue_script(
            'gogoget-inline-widget',
            GogoGet_Env::inline_widget_url(),
            ['react', 'react-dom', 'wp-element'],
            GOGOGET_PLUGIN_VERSION,
            true
        );
        wp_add_inline_script(
            'gogoget-inline-widget',
            'window.gogoBrand=' . wp_json_encode([
                'name' => GogoGet_Env::brand_name(),
                'url' => GogoGet_Env::portal_origin(),
            ]) . ';',
            'before'
        );
    }

    /**
     * @param array<string,string>|string $atts
     */
    public static function render($atts): string
    {
        if (is_admin() && !wp_doing_ajax()) {
            return '';
        }

        $api_key = GogoGet_Options::get_api_key();
        if ($api_key === '') {
            if (current_user_can('manage_options')) {
                return '<!-- gogo_search: missing API key (add one in ' . esc_html(GogoGet_Env::brand_name()) . ' → Appearance) -->';
            }
            return '';
        }

        if (!GogoGet_Options::is_in_content_active()) {
            if (current_user_can('manage_options')) {
                return '<!-- gogo_search: inactive while Floating install mode is selected (switch to In-content in Appearance) -->';
            }
            return '';
        }

        $atts = shortcode_atts(
            [
                'type' => 'bar',
                'align' => 'left',
                'width' => 'content',
                'ai-mode' => 'false',
                'accent-color' => '',
                'background-color' => '',
                'border-color' => '',
            ],
            is_array($atts) ? $atts : [],
            'gogo_search'
        );

        $type = strtolower($atts['type']) === 'icon' ? 'icon' : 'bar';
        $width = self::normalize_width((string) $atts['width']);
        self::enqueue_inline_widget();

        $mount_classes = ['gogo-search-mount'];
        if ($width !== 'content') {
            $mount_classes[] = 'gogo-search-mount--' . $width;
        }

        $data_attrs = [
            'data-gogo-display' => $type,
            'data-api-key' => $api_key,
            'data-align' => $atts['align'],
            'data-width' => self::widget_width_attr($width),
            'data-ai-mode' => GogoGet_Options::normalize_ai_search_mode($atts['ai-mode']),
            'data-accent-color' => self::resolve_accent_color((string) $atts['accent-color']),
        ];

        $background = self::optional_color((string) $atts['background-color']);
        if ($background !== '') {
            $data_attrs['data-background-color'] = $background;
        }

        $border = self::optional_color((string) $atts['border-color']);
        if ($border !== '') {
            $data_attrs['data-border-color'] = $border;
        }

        $attr_html = '';
        foreach ($data_attrs as $name => $value) {
            $attr_html .= sprintf(' %s="%s"', esc_attr($name), esc_attr($value));
        }

        return sprintf(
            '<div class="%1$s"%2$s></div>',
            esc_attr(implode(' ', $mount_classes)),
            $attr_html
        );
    }
}
