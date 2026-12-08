<?php
/**
 * The public-facing functionality of the plugin.
 *
 * Coordinates conditional checks, enqueues frontend CSS with dynamic
 * custom property overrides, and triggers the footer renderer.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes/frontend
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_Frontend {

    /**
     * The ID of this plugin.
     *
     * @var string
     */
    private string $plugin_name;

    /**
     * The version of this plugin.
     *
     * @var string
     */
    private string $version;

    /**
     * Initialize the class and set its properties.
     *
     * @param string $plugin_name The name of the plugin.
     * @param string $version     The version of this plugin.
     */
    public function __construct(string $plugin_name, string $version) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Determine if the mobile footer should render on the current request.
     *
     * @return bool
     */
    public function should_render(): bool {
        // Never render in admin, feed, trackback, or REST/AJAX requests
        if (is_admin() || is_feed() || is_trackback() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }

        // Global master switch
        $is_enabled = DesignMatra_Mobile_Footer_Builder_Settings::is_enabled();
        if (! $is_enabled) {
            return false;
        }

        // Check if there are active items to display
        $items = DesignMatra_Mobile_Footer_Builder_Settings::get_navigation_items(true);
        if (empty($items)) {
            return false;
        }

        return (bool) apply_filters('designmatra_mobile_footer_builder_should_render', true);
    }

    /**
     * Enqueue frontend stylesheets and inject dynamic CSS custom properties.
     *
     * @return void
     */
    public function enqueue_styles(): void {
        if (! $this->should_render()) {
            return;
        }

        $css_handle = 'dmfb-frontend-css';

        wp_enqueue_style(
            $css_handle,
            DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_URL . 'assets/css/dmfb-frontend.css',
            [],
            $this->version,
            'all'
        );

        // Build dynamic CSS custom properties based on administrator settings
        $settings   = DesignMatra_Mobile_Footer_Builder_Settings::get_all();
        $general    = $settings['general'];
        $appearance = $settings['appearance'];

        $breakpoint    = absint($general['mobile_breakpoint'] ?? 768);
        $min_desktop   = $breakpoint + 1;
        $z_index       = absint($general['z_index'] ?? 99999);
        $height        = absint($appearance['footer_height'] ?? 60);
        $icon_size     = absint($appearance['icon_size'] ?? 22);
        $text_size     = absint($appearance['text_size'] ?? 11);
        $border_radius = absint($appearance['border_radius'] ?? 0);
        $max_width     = absint($appearance['max_width'] ?? 0);
        $item_spacing  = absint($appearance['item_spacing'] ?? 0);
        $v_padding     = absint($appearance['vertical_padding'] ?? 6);
        $glass_blur    = absint($appearance['glass_blur'] ?? 12);
        $glass_opacity = max(10, min(100, (int) ($appearance['glass_opacity'] ?? 85)));
        $glass_alpha   = round($glass_opacity / 100, 2);

        $bg_color          = DesignMatra_Mobile_Footer_Builder_Sanitizer::sanitize_color_value($appearance['background_color'] ?? '#ffffff', '#ffffff');
        $border_color      = DesignMatra_Mobile_Footer_Builder_Sanitizer::sanitize_color_value($appearance['border_color'] ?? '#e2e8f0', '#e2e8f0');
        $icon_color        = sanitize_hex_color($appearance['icon_color'] ?? '#64748b') ?: '#64748b';
        $active_color      = sanitize_hex_color($appearance['active_color'] ?? '#2563eb') ?: '#2563eb';
        $active_icon_color = sanitize_hex_color($appearance['active_icon_color'] ?? $active_color) ?: $active_color;
        $text_color        = sanitize_hex_color($appearance['text_color'] ?? '#64748b') ?: '#64748b';
        $active_text_color = sanitize_hex_color($appearance['active_text_color'] ?? $active_color) ?: $active_color;

        // Derive safe RGBA glass background from the configured background color
        $glass_bg_color = $bg_color;
        if (preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $bg_color)) {
            $hex = ltrim($bg_color, '#');
            if (strlen($hex) === 3) {
                $r = hexdec(str_repeat(substr($hex, 0, 1), 2));
                $g = hexdec(str_repeat(substr($hex, 1, 1), 2));
                $b = hexdec(str_repeat(substr($hex, 2, 1), 2));
            } else {
                $r = hexdec(substr($hex, 0, 2));
                $g = hexdec(substr($hex, 2, 2));
                $b = hexdec(substr($hex, 4, 2));
            }
            $glass_bg_color = sprintf('rgba(%d, %d, %d, %.2f)', $r, $g, $b, $glass_alpha);
        } elseif (preg_match('/^rgba\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(0|1|0?\.\d+)\s*\)$/i', $bg_color, $matches)) {
            $glass_bg_color = sprintf('rgba(%d, %d, %d, %.2f)', (int) $matches[1], (int) $matches[2], (int) $matches[3], $glass_alpha);
        }

        // Font family CSS mapping with strict whitelist and character validation
        $font_family_raw = sanitize_key($appearance['font_family'] ?? 'system-ui');
        $font_family_map = [
            'system-ui'  => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, Cantarell, "Helvetica Neue", sans-serif',
            'sans-serif' => '"Inter", -apple-system, "Segoe UI", sans-serif',
            'serif'      => 'Georgia, "Times New Roman", Times, serif',
            'monospace'  => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
        ];
        $font_family_css = $font_family_map[$font_family_raw] ?? $font_family_map['system-ui'];

        // Strict defense-in-depth validation: ensure value contains only valid font characters and no CSS breakout characters
        if (! preg_match('/^[a-zA-Z0-9,\s"\'\-]+$/', $font_family_css)) {
            $font_family_css = $font_family_map['system-ui'];
        }

        $font_weight_raw      = sanitize_key($appearance['font_weight'] ?? '500');
        $allowed_font_weights = ['400', '500', '600', '700'];
        $font_weight          = in_array($font_weight_raw, $allowed_font_weights, true) ? $font_weight_raw : '500';

        $inline_css = sprintf(
            ':root {
                --mfb-bg: %s;
                --mfb-glass-bg: %s;
                --mfb-border-color: %s;
                --mfb-icon-color: %s;
                --mfb-active-icon-color: %s;
                --mfb-text-color: %s;
                --mfb-active-text-color: %s;
                --mfb-active-color: %s;
                --mfb-height: %dpx;
                --mfb-icon-size: %dpx;
                --mfb-text-size: %dpx;
                --mfb-radius: %dpx;
                --mfb-max-width: %s;
                --mfb-item-spacing: %dpx;
                --mfb-v-padding: %dpx;
                --mfb-glass-blur: %dpx;
                --mfb-glass-opacity: %.2f;
                --mfb-font-family: %s;
                --mfb-font-weight: %s;
                --mfb-z-index: %d;
            }
            @media screen and (min-width: %dpx) {
                #mfb-mobile-footer-wrapper,
                #mfb-footer-spacer {
                    display: none !important;
                }
            }
            @media screen and (max-width: %dpx) {
                #mfb-mobile-footer-wrapper {
                    display: block;
                }
                #mfb-footer-spacer {
                    display: block;
                }
            }',
            esc_attr($bg_color),
            esc_attr($glass_bg_color),
            esc_attr($border_color),
            esc_attr($icon_color),
            esc_attr($active_icon_color),
            esc_attr($text_color),
            esc_attr($active_text_color),
            esc_attr($active_color),
            $height,
            $icon_size,
            $text_size,
            $border_radius,
            $max_width > 0 ? absint($max_width) . 'px' : '100%',
            $item_spacing,
            $v_padding,
            $glass_blur,
            $glass_alpha,
            $font_family_css,
            $font_weight,
            $z_index,
            $min_desktop,
            $breakpoint
        );

        wp_add_inline_style($css_handle, $inline_css);
    }

    /**
     * Enqueue minimal frontend JavaScript.
     *
     * @return void
     */
    public function enqueue_scripts(): void {
        if (! $this->should_render()) {
            return;
        }

        // Use strategy => defer if supported (WP 6.3+), or boolean in_footer fallback (WP 6.2)
        global $wp_version;
        $supports_strategy = version_compare($wp_version, '6.3', '>=');

        $script_path = DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_DIR . 'assets/js/dmfb-frontend.js';
        $script_version = file_exists($script_path) ? (string) filemtime($script_path) : $this->version;

        wp_enqueue_script(
            'dmfb-frontend-js',
            DESIGNMATRA_MOBILE_FOOTER_BUILDER_PLUGIN_URL . 'assets/js/dmfb-frontend.js',
            [],
            $script_version,
            $supports_strategy ? ['strategy' => 'defer', 'in_footer' => true] : true
        );

        // The Store API is read-only here: it provides the current cart item
        // count after WooCommerce Blocks updates the cart asynchronously.
        if (class_exists('DesignMatra_Mobile_Footer_Builder_WooCommerce') && DesignMatra_Mobile_Footer_Builder_WooCommerce::is_active()) {
            wp_localize_script(
                'dmfb-frontend-js',
                'dmfbFrontend',
                [
                    'wcStoreCartUrl'      => esc_url_raw(rest_url('wc/store/v1/cart')),
                    'cartItemSingular'    => esc_html__('item in shopping cart', 'dm-mobile-footer-builder'),
                    'cartItemsPlural'     => esc_html__('items in shopping cart', 'dm-mobile-footer-builder'),
                ]
            );
        }
    }

    /**
     * Hook into wp_footer and render the mobile footer.
     *
     * @return void
     */
    public function render_footer(): void {
        if (! $this->should_render()) {
            return;
        }

        DesignMatra_Mobile_Footer_Builder_Renderer::render();
    }
}
