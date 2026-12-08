<?php
declare(strict_types=1);

namespace CheemaForge\HeaderFooter;

use WP_Post;

if (!defined('ABSPATH')) {
    exit;
}

final class DisplayEngine {
    private ?WP_Post $active_header = null;
    private ?WP_Post $active_footer = null;

    public function register(): void {
        add_action('wp', [$this, 'resolve_active']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_theme_override_css'], 99);
        add_action('wp_body_open', [$this, 'render_header'], 5);
        add_action('wp_footer', [$this, 'render_footer'], 5);
    }

    private function should_skip(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only third-party builder preview detection.
        if (isset($_GET['elementor-preview']) || isset($_GET['fl_builder']) || isset($_GET['et_fb'])) {
            return true;
        }
        if (is_singular() && get_page_template_slug(get_queried_object_id()) === 'elementor_canvas') {
            return true;
        }
        return false;
    }

    public function resolve_active(): void {
        if (is_admin() || $this->should_skip()) {
            return;
        }
        $this->active_header = $this->resolve_template('header');
        $this->active_footer = $this->resolve_template('footer');

        if ($this->active_header) {
            add_filter('hello_elementor_render_header', '__return_false');
        }
        if ($this->active_footer) {
            add_filter('hello_elementor_render_footer', '__return_false');
        }
    }

    public function enqueue_theme_override_css(): void {
        $css = '';
        if ($this->active_header) {
            $css .= '#site-header,.site-header,#masthead,header.wp-block-template-part{display:none!important;}';
        }
        if ($this->active_footer) {
            $css .= '#site-footer,.site-footer,#colophon,footer.wp-block-template-part{display:none!important;}';
        }
        if ($css !== '') {
            wp_register_style('cheemaforge-hf-override', false, [], CHEEMAFORGE_VERSION);
            wp_enqueue_style('cheemaforge-hf-override');
            wp_add_inline_style('cheemaforge-hf-override', $css);
        }
    }

    public static function kses_allowed_html(): array {
        $allowed = wp_kses_allowed_html('post');
        $svg_common = ['class' => true, 'id' => true, 'style' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'focusable' => true];
        $allowed['svg']      = array_merge($svg_common, ['xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'preserveaspectratio' => true, 'role' => true]);
        $allowed['path']     = array_merge($svg_common, ['d' => true]);
        $allowed['circle']   = array_merge($svg_common, ['cx' => true, 'cy' => true, 'r' => true]);
        $allowed['rect']     = array_merge($svg_common, ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true]);
        $allowed['line']     = array_merge($svg_common, ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true]);
        $allowed['polyline'] = array_merge($svg_common, ['points' => true]);
        $allowed['polygon']  = array_merge($svg_common, ['points' => true]);
        $allowed['g']        = $svg_common;
        $allowed['button']   = array_merge($allowed['button'] ?? [], ['type' => true, 'class' => true, 'id' => true, 'style' => true, 'aria-label' => true, 'aria-expanded' => true, 'aria-controls' => true, 'data-cf-modal-open' => true, 'data-cf-modal-close' => true, 'data-cf-copy' => true]);
        $allowed['form']     = ['action' => true, 'method' => true, 'class' => true, 'id' => true, 'role' => true, 'style' => true];
        $allowed['input']    = ['type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'class' => true, 'id' => true, 'style' => true, 'required' => true, 'aria-label' => true];
        $allowed['nav']      = array_merge($allowed['nav'] ?? [], ['aria-label' => true, 'class' => true, 'id' => true, 'style' => true]);
        return $allowed;
    }

    public function render_header(): void {
        if (!$this->active_header) {
            return;
        }
        $classes = ['cf-site-header'];
        if (get_post_meta($this->active_header->ID, '_cf_hf_sticky', true) === '1') {
            $classes[] = 'cf-header-sticky';
        }
        if (get_post_meta($this->active_header->ID, '_cf_hf_transparent', true) === '1') {
            $classes[] = 'cf-header-transparent';
        }
        echo '<header class="' . esc_attr(implode(' ', $classes)) . '">' . wp_kses(do_blocks($this->active_header->post_content), self::kses_allowed_html()) . '</header>';
    }

    public function render_footer(): void {
        if ($this->active_footer) {
            echo '<footer class="cf-site-footer">' . wp_kses(do_blocks($this->active_footer->post_content), self::kses_allowed_html()) . '</footer>';
        }
    }

    private function resolve_template(string $type): ?WP_Post {
        $items = get_posts([
            'post_type'   => 'cheemaforge_hf',
            'post_status' => 'publish',
            'numberposts' => 50,
        ]);

        $priority = ['front_page' => 3, 'pages' => 2, 'posts' => 2, 'all' => 1];
        $best     = null;
        $bestRank = 0;

        foreach ($items as $item) {
            if (get_post_meta($item->ID, '_cf_hf_type', true) !== $type) {
                continue;
            }
            if (get_post_meta($item->ID, '_cf_hf_enabled', true) !== '1') {
                continue;
            }
            $cond = (string) (get_post_meta($item->ID, '_cf_hf_condition', true) ?: 'all');
            if (!$this->matches($cond)) {
                continue;
            }
            $rank = $priority[$cond] ?? 0;
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best     = $item;
            }
        }
        return $best;
    }

    private function matches(string $condition): bool {
        return match ($condition) {
            'all'        => true,
            'front_page' => is_front_page(),
            'pages'      => is_page(),
            'posts'      => is_single(),
            default      => false,
        };
    }
}