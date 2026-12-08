<?php
/**
 * Breadcrumb Schema Generator
 *
 * Injectează automat Schema.org BreadcrumbList JSON-LD în <head>
 * pentru toate tipurile de pagini: produse, categorii, articole, pagini statice.
 *
 * BreadcrumbList este unul din cele mai citite de AI Overviews Google
 * deoarece explică ierarhia site-ului și contextul fiecărei pagini.
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

class Breadcrumb_Schema
{
    public function __construct()
    {
        // Prioritate mare (5) — se execută înainte de alte schema-uri
        add_action('wp_head', [$this, 'output_breadcrumb_schema'], 5);
        add_action('wp_enqueue_scripts', [$this, 'register_breadcrumb_styles']);

        // Visual breadcrumbs: shortcode + optional auto-display on products.
        add_shortcode('ruxoseo_breadcrumbs', [$this, 'render_breadcrumbs_shortcode']);

        if (get_option('ruxoseo_breadcrumbs_auto_product', '0') === '1') {
            // woocommerce_single_product_summary runs above the title (priority 4).
            add_action('woocommerce_before_single_product_summary', [$this, 'auto_display_breadcrumbs'], 5);
        }
    }

    /**
     * Register and enqueue the breadcrumb styles via wp_add_inline_style.
     *
     * @return void
     */
    public function register_breadcrumb_styles()
    {
        $css = '.ruxoseo-breadcrumbs{font-size:.875rem;line-height:1.5;margin:0 0 1rem;color:#6b7280;}'
            . '.ruxoseo-breadcrumbs a{color:inherit;text-decoration:none;}'
            . '.ruxoseo-breadcrumbs a:hover{text-decoration:underline;}'
            . '.ruxoseo-breadcrumb-current{color:#111827;font-weight:600;}'
            . '.ruxoseo-breadcrumb-sep{opacity:.6;}';
        wp_register_style('ruxoseo-breadcrumbs', false, [], RUXOSEO_VERSION);
        wp_enqueue_style('ruxoseo-breadcrumbs');
        wp_add_inline_style('ruxoseo-breadcrumbs', $css);
    }

    /**
     * Shortcode handler: [ruxoseo_breadcrumbs]
     *
     * @return string HTML breadcrumb trail (empty string on homepage / when < 2 items).
     */
    public function render_breadcrumbs_shortcode($atts = [])
    {
        return $this->get_breadcrumbs_html();
    }

    /**
     * Auto-display callback for WooCommerce product pages.
     */
    public function auto_display_breadcrumbs()
    {
        // Already handled by echo inside get_breadcrumbs_html()'s caller.
        echo $this->get_breadcrumbs_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is fully escaped inside get_breadcrumbs_html().
    }

    /**
     * Build the visual (HTML) breadcrumb trail for the current page.
     *
     * Reuses the same trail used for the JSON-LD schema, so the visible
     * breadcrumbs and the structured data always match.
     *
     * @return string Escaped HTML, or '' when breadcrumbs shouldn't show.
     */
    public function get_breadcrumbs_html()
    {
        if (is_front_page() || is_home()) {
            return '';
        }

        $items = $this->build_breadcrumb_items();
        if (empty($items) || count($items) < 2) {
            return '';
        }

        $separator = get_option('ruxoseo_breadcrumbs_separator', '›');
        $home_label = get_option('ruxoseo_breadcrumbs_home_label', '');

        $count = count($items);

        $html = '';

        $html .= '<nav class="ruxoseo-breadcrumbs" aria-label="' . esc_attr__('Breadcrumb', 'ruxoseo') . '">';

        foreach ($items as $i => $item) {
            $name = $item['name'];
            // Allow overriding the first (home) label from settings.
            if ($i === 0 && !empty($home_label)) {
                $name = $home_label;
            }

            $is_last = ($i === $count - 1);

            if ($is_last || empty($item['url'])) {
                $html .= '<span class="ruxoseo-breadcrumb-current" aria-current="page">' . esc_html($name) . '</span>';
            } else {
                $html .= '<a class="ruxoseo-breadcrumb-link" href="' . esc_url($item['url']) . '">' . esc_html($name) . '</a>';
            }

            if (!$is_last) {
                $html .= '<span class="ruxoseo-breadcrumb-sep" aria-hidden="true"> ' . esc_html($separator) . ' </span>';
            }
        }

        $html .= '</nav>';

        return $html;
    }

    /**
     * Detectează tipul de pagină și generează schema corespunzătoare
     */
    public function output_breadcrumb_schema()
    {
        // Nu pe homepage
        if (is_front_page() || is_home()) return;

        $items = $this->build_breadcrumb_items();

        if (empty($items) || count($items) < 2) return;

        $schema = [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => [],
        ];

        foreach ($items as $position => $item) {
            $schema['itemListElement'][] = [
                '@type'    => 'ListItem',
                'position' => $position + 1,
                'name'     => $item['name'],
                'item'     => $item['url'],
            ];
        }

        echo '<script type="application/ld+json">' . "\n";
        echo wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP);
        echo "\n" . '</script>' . "\n";
    }

    /**
     * Construiește lista de elemente breadcrumb pentru pagina curentă
     *
     * @return array [{name, url}, ...]
     */
    private function build_breadcrumb_items()
    {
        $items = [];

        // Mereu începe cu homepage
        $items[] = [
            'name' => get_bloginfo('name'),
            'url'  => home_url('/'),
        ];

        // ── Produs WooCommerce ────────────────────────────────────────────────
        $wc_active = function_exists('is_product') && function_exists('wc_get_product');

        if ($wc_active && is_product()) {
            global $post;
            $product = wc_get_product($post->ID);
            if (!$product) return [];

            // Magazin
            $shop_id = wc_get_page_id('shop');
            if ($shop_id > 0) {
                $items[] = [
                    'name' => get_the_title($shop_id),
                    'url'  => get_permalink($shop_id),
                ];
            }

            // Categoria principală a produsului (cea cu slug-ul cel mai scurt = cea mai generală)
            $cat_ids = $product->get_category_ids();
            if (!empty($cat_ids)) {
                // Sortăm după adâncimea termenului (parent = 0 primul)
                usort($cat_ids, function($a, $b) {
                    $ta = get_term($a, 'product_cat');
                    $tb = get_term($b, 'product_cat');
                    return $ta->parent <=> $tb->parent;
                });

                // Construiește ierarhia categoriei principale
                $this->add_term_ancestors($items, $cat_ids[0], 'product_cat');
            }

            // Produsul însuși
            $items[] = [
                'name' => $product->get_name(),
                'url'  => get_permalink($post->ID),
            ];

            return $items;
        }

        // ── Categorie / Arhivă WooCommerce ───────────────────────────────────
        if ($wc_active && is_product_category()) {
            $term = get_queried_object();
            if (!$term) return [];

            $shop_id = wc_get_page_id('shop');
            if ($shop_id > 0) {
                $items[] = [
                    'name' => get_the_title($shop_id),
                    'url'  => get_permalink($shop_id),
                ];
            }

            // Părinți categorie
            $this->add_term_ancestors($items, $term->term_id, 'product_cat', false);

            // Categoria curentă
            $items[] = [
                'name' => $term->name,
                'url'  => get_term_link($term),
            ];

            return $items;
        }

        // ── Arhivă shop (pagina principală magazin) ──────────────────────────
        if ($wc_active && is_shop()) {
            $shop_id = wc_get_page_id('shop');
            $items[] = [
                'name' => $shop_id > 0 ? get_the_title($shop_id) : 'Magazin',
                'url'  => class_exists('WooCommerce') ? get_permalink(wc_get_page_id('shop')) : home_url('/shop'),
            ];
            return $items;
        }

        // ── Articol de blog ──────────────────────────────────────────────────
        if (is_single() && get_post_type() === 'post') {
            global $post;

            $blog_id = get_option('page_for_posts');
            if ($blog_id) {
                $items[] = [
                    'name' => get_the_title($blog_id),
                    'url'  => get_permalink($blog_id),
                ];
            } else {
                $items[] = [
                    'name' => 'Blog',
                    'url'  => home_url('/blog'),
                ];
            }

            // Categoria principală a articolului
            $cats = get_the_category($post->ID);
            if (!empty($cats)) {
                // Sortează după parent ASC
                usort($cats, function($a, $b) { return $a->parent <=> $b->parent; });
                $this->add_term_ancestors($items, $cats[0]->term_id, 'category');
            }

            $items[] = [
                'name' => get_the_title($post->ID),
                'url'  => get_permalink($post->ID),
            ];

            return $items;
        }

        // ── Categorie blog ────────────────────────────────────────────────────
        if (is_category()) {
            $term = get_queried_object();
            if (!$term) return [];

            $blog_id = get_option('page_for_posts');
            if ($blog_id) {
                $items[] = [
                    'name' => get_the_title($blog_id),
                    'url'  => get_permalink($blog_id),
                ];
            }

            $this->add_term_ancestors($items, $term->term_id, 'category', false);
            $items[] = [
                'name' => $term->name,
                'url'  => get_term_link($term),
            ];

            return $items;
        }

        // ── Pagină statică ────────────────────────────────────────────────────
        if (is_page()) {
            global $post;

            // Pagini părinte
            if ($post->post_parent) {
                $ancestors = array_reverse(get_post_ancestors($post->ID));
                foreach ($ancestors as $ancestor_id) {
                    $items[] = [
                        'name' => get_the_title($ancestor_id),
                        'url'  => get_permalink($ancestor_id),
                    ];
                }
            }

            $items[] = [
                'name' => get_the_title($post->ID),
                'url'  => get_permalink($post->ID),
            ];

            return $items;
        }

        // ── Post type personalizat ────────────────────────────────────────────
        if (is_single()) {
            global $post;
            $pt      = get_post_type_object($post->post_type);
            $archive = get_post_type_archive_link($post->post_type);

            if ($pt && $archive) {
                $items[] = [
                    'name' => $pt->labels->name,
                    'url'  => $archive,
                ];
            }

            $items[] = [
                'name' => get_the_title($post->ID),
                'url'  => get_permalink($post->ID),
            ];

            return $items;
        }

        return [];
    }

    /**
     * Adaugă ancestorii unui termen în items (recursiv, top-down)
     *
     * @param array  &$items       Lista de items breadcrumb
     * @param int    $term_id      ID-ul termenului curent
     * @param string $taxonomy     Taxonomia
     * @param bool   $include_self Include și termenul curent
     */
    private function add_term_ancestors(&$items, $term_id, $taxonomy, $include_self = true)
    {
        $term = get_term($term_id, $taxonomy);
        if (!$term || is_wp_error($term)) return;

        // Colectăm toți ancestorii (de la root la termen)
        $chain = [];
        $current = $term;

        while ($current && !is_wp_error($current)) {
            array_unshift($chain, $current);
            if ($current->parent) {
                $current = get_term($current->parent, $taxonomy);
            } else {
                break;
            }
        }

        // Adăugăm în items (fără ultimul dacă include_self = false)
        $limit = $include_self ? count($chain) : count($chain) - 1;
        for ($i = 0; $i < $limit; $i++) {
            $t    = $chain[$i];
            $link = get_term_link($t, $taxonomy);
            if (!is_wp_error($link)) {
                $items[] = [
                    'name' => $t->name,
                    'url'  => $link,
                ];
            }
        }
    }
}
