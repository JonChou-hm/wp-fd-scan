<?php
declare(strict_types=1);

namespace CheemaForge\Core;

use CheemaForge\Admin\AdminMenu;
use CheemaForge\Blocks\BlockRegistry;
use CheemaForge\Blocks\ExtraBlocks;
use CheemaForge\HeaderFooter\DisplayEngine;
use CheemaForge\REST\EditorController;
use CheemaForge\Theme\CanvasTemplate;
use CheemaForge\WooCommerce\WooWidgets;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin {
    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function init(): void {
        add_action('init', [$this, 'register_post_types']);
        add_action('wp_head', [$this, 'output_page_seo'], 5);
        add_filter('pre_get_document_title', [$this, 'filter_seo_title'], 20);
                add_filter('template_include', [$this, 'maybe_render_theme_template'], 99);

        add_filter('safe_style_css', static function (array $styles): array {
            return array_unique(array_merge($styles, ['font-family', 'font-weight', 'font-style', 'color', 'background-color', 'text-decoration', 'padding', 'border-radius']));
        });

        add_filter('render_block', [$this, 'filter_block_visibility'], 10, 2);

        (new BlockRegistry())->register();
        (new ExtraBlocks())->register();
        do_action('cheemaforge_register_blocks');
        (new AdminMenu())->register();
        \CheemaForge\Admin\DashboardView::register();
        (new EditorController())->register();
        (new DisplayEngine())->register();
        (new CanvasTemplate())->register();
        (new WooWidgets())->register();
    }

    public function filter_block_visibility(string $content, array $block): string {
        if (!str_starts_with((string) ($block['blockName'] ?? ''), 'cheemaforge/')) {
            return $content;
        }
        $attrs = is_array($block['attrs'] ?? null) ? $block['attrs'] : [];

        $vis = (string) ($attrs['visibility'] ?? '');
        if ($vis === 'logged_in' && !is_user_logged_in()) {
            return '';
        }
        if ($vis === 'logged_out' && is_user_logged_in()) {
            return '';
        }

        $role = (string) ($attrs['visRole'] ?? '');
        if ($role !== '') {
            if (!is_user_logged_in()) {
                return '';
            }
            $user = wp_get_current_user();
            if (!in_array($role, (array) $user->roles, true)) {
                return '';
            }
        }

        $today = current_time('Y-m-d');
        $start = (string) ($attrs['visStart'] ?? '');
        $end   = (string) ($attrs['visEnd'] ?? '');
        if ($start !== '' && $today < $start) {
            return '';
        }
        if ($end !== '' && $today > $end) {
            return '';
        }

        $url_match = (string) ($attrs['visUrl'] ?? '');
        if ($url_match !== '' && isset($_SERVER['REQUEST_URI'])) {
            $req = sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']));
            if (!str_contains($req, $url_match)) {
                return '';
            }
        }

        if (str_contains($content, '{{')) {
            $content = $this->resolve_dynamic_tags($content);
            $content = (string) preg_replace_callback(
                '/\b(href|src)=(["\'])([^"\']*)\2/i',
                static fn(array $m): string => $m[1] . '=' . $m[2] . esc_url(html_entity_decode($m[3], ENT_QUOTES, 'UTF-8')) . $m[2],
                $content
            );
        }

        return (string) apply_filters('cheemaforge_block_output', $content, $block);
    }

    private function resolve_dynamic_tags(string $html): string {
        $post_id = get_queried_object_id() ?: (int) get_the_ID();
        $author  = $post_id ? get_the_author_meta('display_name', (int) get_post_field('post_author', $post_id)) : '';
        $map     = [
            '{{post_title}}'   => $post_id ? esc_html(get_the_title($post_id)) : '',
            '{{post_date}}'    => $post_id ? esc_html((string) get_the_date('', $post_id)) : '',
            '{{post_author}}'  => esc_html((string) $author),
            '{{post_excerpt}}' => $post_id ? esc_html(wp_strip_all_tags((string) get_the_excerpt($post_id))) : '',
            '{{site_title}}'   => esc_html((string) get_bloginfo('name')),
            '{{site_url}}'     => esc_url(home_url('/')),
            '{{year}}'         => esc_html(current_time('Y')),
            '{{search_query}}' => esc_html(get_search_query()),
        ];
        $html = strtr($html, $map);

        if (str_contains($html, '{{meta:') && $post_id) {
            $html = (string) preg_replace_callback('/\{\{meta:([a-zA-Z0-9_\-]+)\}\}/', static function (array $m) use ($post_id): string {
                $val = get_post_meta($post_id, $m[1], true);
                return is_scalar($val) ? esc_html((string) $val) : '';
            }, $html);
        }
        return $html;
    }

    public function maybe_render_theme_template(string $template): string {
        $loc = '';
        if (is_404()) {
            $loc = '404';
        } elseif (is_search()) {
            $loc = 'search';
        } elseif (is_archive()) {
            $loc = 'archive';
        } elseif (is_singular('post')) {
            $loc = 'single';
        }
        if ($loc === '') {
            return $template;
        }

        $items = get_posts(['post_type' => 'cheemaforge_template', 'post_status' => 'publish', 'numberposts' => 30]);
        foreach ($items as $item) {
            if (get_post_meta($item->ID, '_cf_tb_location', true) === $loc) {
                $GLOBALS['cheemaforge_active_theme_template'] = $item;
                return CHEEMAFORGE_DIR . 'templates/theme-builder.php';
            }
        }
        return $template;
    }

    public function filter_seo_title(string $title): string {
        if (!is_singular() || defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION')) {
            return $title;
        }
        $custom = trim((string) get_post_meta(get_queried_object_id(), '_cf_seo_title', true));
        return $custom !== '' ? $custom : $title;
    }

    public function output_page_seo(): void {
        if (!is_singular() || defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION')) {
            return;
        }
        $id = get_queried_object_id();
        if (!$id) {
            return;
        }
        $desc = trim((string) get_post_meta($id, '_cf_seo_desc', true));
        $can  = trim((string) get_post_meta($id, '_cf_seo_canonical', true));
        $noix = get_post_meta($id, '_cf_seo_noindex', true) === '1';

        if ($desc !== '') {
            echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if ($can !== '') {
            echo '<link rel="canonical" href="' . esc_url($can) . '" />' . "\n";
        }
        if ($noix) {
            echo '<meta name="robots" content="noindex,nofollow" />' . "\n";
        }
    }

    public function register_post_types(): void {
        register_post_type('cheemaforge_hf', [
            'labels'       => ['name' => __('Headers & Footers', 'cheemaforge'), 'singular_name' => __('Header/Footer', 'cheemaforge')],
            'public'       => false,
            'show_ui'      => false,
            'show_in_rest' => true,
            'supports'     => ['title', 'editor', 'custom-fields', 'revisions'],
        ]);

        register_post_type('cheemaforge_template', [
            'labels'       => ['name' => __('Templates', 'cheemaforge'), 'singular_name' => __('Template', 'cheemaforge')],
            'public'       => false,
            'show_ui'      => false,
            'show_in_rest' => true,
            'supports'     => ['title', 'editor', 'custom-fields', 'revisions'],
        ]);
    

register_post_type('cheemaforge_entry', [
            'labels'       => ['name' => __('Form Entries', 'cheemaforge'), 'singular_name' => __('Form Entry', 'cheemaforge')],
            'public'       => false,
            'show_ui'      => false,
            'show_in_rest' => false,
            'supports'     => ['title', 'editor', 'custom-fields'],
        ]);
    }
}