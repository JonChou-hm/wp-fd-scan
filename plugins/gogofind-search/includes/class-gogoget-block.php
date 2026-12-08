<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gutenberg block: gogoget/search
 */
class GogoGet_Block
{
    public static function init(): void
    {
        add_action('init', [self::class, 'register']);
        add_filter('render_block_gogoget/search', [self::class, 'filter_render_block'], 10, 2);
    }

    public static function register(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'gogoget-block-editor',
            GOGOGET_PLUGIN_URL . 'assets/block/block.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'],
            GOGOGET_PLUGIN_VERSION,
            true
        );

        wp_register_style(
            'gogoget-block-editor',
            GOGOGET_PLUGIN_URL . 'assets/block/block.css',
            [],
            GOGOGET_PLUGIN_VERSION
        );

        wp_localize_script('gogoget-block-editor', 'gogogetBlock', [
            'defaultThemeColor' => GogoGet_Options::get_theme_color(),
            'brandName' => GogoGet_Env::brand_name(),
        ]);

        register_block_type('gogoget/search', [
            'editor_script' => 'gogoget-block-editor',
            'editor_style' => 'gogoget-block-editor',
            'render_callback' => [self::class, 'render'],
            'attributes' => [
                'type' => [
                    'type' => 'string',
                    'default' => 'bar',
                ],
                'align' => [
                    'type' => 'string',
                    'default' => 'left',
                ],
                'width' => [
                    'type' => 'string',
                    'default' => 'content',
                ],
                'aiMode' => [
                    'type' => 'boolean',
                    'default' => false,
                ],
                'aiSearchMode' => [
                    'type' => 'string',
                    'default' => '',
                ],
                'themeColor' => [
                    'type' => 'string',
                    'default' => '',
                ],
                'backgroundColor' => [
                    'type' => 'string',
                    'default' => '',
                ],
                'borderColor' => [
                    'type' => 'string',
                    'default' => '',
                ],
            ],
        ]);
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public static function render(array $attributes): string
    {
        $atts = [
            'type' => isset($attributes['type']) ? (string) $attributes['type'] : 'bar',
            'align' => isset($attributes['align']) ? (string) $attributes['align'] : 'left',
            'width' => isset($attributes['width']) ? (string) $attributes['width'] : 'content',
            'ai-mode' => self::ai_search_mode_attr($attributes),
            'accent-color' => isset($attributes['themeColor']) ? (string) $attributes['themeColor'] : '',
            'background-color' => isset($attributes['backgroundColor']) ? (string) $attributes['backgroundColor'] : '',
            'border-color' => isset($attributes['borderColor']) ? (string) $attributes['borderColor'] : '',
        ];

        return GogoGet_Shortcode::render($atts);
    }

    /**
     * Prefer the string mode. Older blocks only stored boolean aiMode=true.
     *
     * @param array<string,mixed> $attributes
     */
    private static function ai_search_mode_attr(array $attributes): string
    {
        if (isset($attributes['aiSearchMode']) && $attributes['aiSearchMode'] !== '') {
            return GogoGet_Options::normalize_ai_search_mode($attributes['aiSearchMode']);
        }
        if (!empty($attributes['aiMode'])) {
            return 'ai';
        }
        return 'keyword';
    }

    /**
     * @param array<string,mixed> $block
     */
    public static function filter_render_block(string $content, array $block): string
    {
        $width = isset($block['attrs']['width']) ? (string) $block['attrs']['width'] : 'content';
        $class = GogoGet_Shortcode::width_wrapper_class($width);
        if ($class === '') {
            return $content;
        }

        $replacement = '$1 ' . esc_attr($class) . '$2';
        $updated = preg_replace(
            '/(<div class="wp-block-gogoget-search)([^"]*")/',
            $replacement,
            $content,
            1
        );

        return is_string($updated) ? $updated : $content;
    }
}
