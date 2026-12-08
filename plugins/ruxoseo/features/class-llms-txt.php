<?php
/**
 * LLMs.txt Generator Class — Extended
 *
 * Generează două fișiere pentru AI crawlers:
 *  - /llms.txt       — index rapid (URL-uri + titluri)
 *  - /llms-full.txt  — conținut complet cu rezumate, specificații, categorii
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

class LLMs_Txt_Generator
{
    public function __construct()
    {
        add_action('init',         [$this, 'check_request']);
        add_action('save_post',    [$this, 'clear_cache']);
        add_action('edited_term',  [$this, 'clear_cache']);
        add_action('created_term', [$this, 'clear_cache']);
    }

    public function check_request()
    {
        if (!isset($_SERVER['REQUEST_URI'])) return;
        $path = strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), '?');

        if ($path === '/llms-full.txt') { $this->output_full();  exit; }
        if ($path === '/llms.txt')      { $this->output_index(); exit; }
    }

    // ── llms.txt — INDEX RAPID ────────────────────────────────────────────────

    private function output_index()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=86400');

        $name = get_bloginfo('name');
        $desc = get_bloginfo('description');
        $url  = home_url('/');

        $out  = "# {$name}\n> {$desc}\n\n";
        $out .= "## Informații Site\n";
        $out .= "- URL: {$url}\n";
        $out .= "- LLMs version: 1.1 | Generat: " . gmdate('Y-m-d') . "\n";
        $out .= "- Context complet: " . home_url('/llms-full.txt') . "\n";
        $out .= "- AI Brand context: " . home_url('/ai-context.txt') . "\n\n";

        // Pagini principale
        $out .= "## Pagini Principale\n";
        $out .= "- [Acasă]({$url})\n";
        if (class_exists('WooCommerce')) {
            $shop = wc_get_page_id('shop');
            if ($shop > 0) $out .= "- [Magazin](" . get_permalink($shop) . ")\n";
        }
        $blog = get_option('page_for_posts');
        if ($blog) $out .= "- [Blog](" . get_permalink($blog) . ")\n";

        // Categorii
        if (class_exists('WooCommerce')) {
            $cats = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 30, 'orderby' => 'count', 'order' => 'DESC']);
            if (!is_wp_error($cats) && !empty($cats)) {
                $out .= "\n## Categorii Produse\n";
                foreach ($cats as $cat) {
                    $link = get_term_link($cat);
                    if (!is_wp_error($link)) $out .= "- [" . $cat->name . "](" . $link . ") — " . (int) $cat->count . " produse\n";
                }
            }
        }

        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $products = get_posts(['post_type' => 'product', 'posts_per_page' => 20, 'post_status' => 'publish', 'orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC']);
        if (!empty($products)) {
            $out .= "\n## Produse Populare\n";
            foreach ($products as $p) {
                $excerpt = wp_trim_words(wp_strip_all_tags(get_post_meta($p->ID, '_ruxoseo_description', true) ?: $p->post_excerpt), 15);
                $out .= "- [" . $p->post_title . "](" . get_permalink($p->ID) . ")";
                if ($excerpt) $out .= " — " . $excerpt;
                $out .= "\n";
            }
        }

        // Articole recente
        $posts = get_posts(['post_type' => 'post', 'posts_per_page' => 10, 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC']);
        if (!empty($posts)) {
            $out .= "\n## Articole Recente\n";
            foreach ($posts as $p) $out .= "- [" . $p->post_title . "](" . get_permalink($p->ID) . ") — " . get_the_date('Y-m-d', $p) . "\n";
        }

        $out .= "\n---\nGenerat de Ruxo SEO v" . RUXOSEO_VERSION . " | Context complet: " . home_url('/llms-full.txt') . "\n";

        echo esc_html($out);
    }

    // ── llms-full.txt — CONTEXT COMPLET ──────────────────────────────────────

    private function output_full()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=43200');

        $cached = get_transient('ruxoseo_llms_full_cache');
        if ($cached) {
            echo esc_html($cached);
            return;
        }

        $content = $this->render_full_content();
        set_transient('ruxoseo_llms_full_cache', $content, 43200);
        echo esc_html($content);
    }

    private function render_full_content()
    {
        $name    = get_bloginfo('name');
        $desc    = get_bloginfo('description');
        $url     = home_url('/');
        $lang    = get_option('ruxoseo_global_language', 'ro');
        $context = get_option('ruxoseo_store_context', '');

        $out  = "# {$name} — Context Complet pentru AI\n\n> {$desc}\n\n";
        $out .= "## Despre Acest Fișier\n";
        $out .= "Document structurat pentru AI crawlers și motoare generative (ChatGPT, Perplexity, Claude, Gemini, Copilot).\n";
        $out .= "Conține descrieri complete, specificații produse, categorii și structura site-ului.\n\n";
        $out .= "- **URL:** {$url}\n";
        $out .= "- **Limbă:** " . strtoupper($lang) . "\n";
        $out .= "- **Actualizat:** " . gmdate('Y-m-d H:i') . " UTC\n";
        $out .= "- **Index:** " . home_url('/llms.txt') . "\n";
        $out .= "- **AI Context:** " . home_url('/ai-context.txt') . "\n\n";

        if (!empty($context)) {
            $out .= "---\n\n## Despre Magazin\n\n" . wp_strip_all_tags($context) . "\n\n";
        }

        // Categorii cu descriere
        if (class_exists('WooCommerce')) {
            $cats = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 50]);
            if (!is_wp_error($cats) && !empty($cats)) {
                $out .= "---\n\n## Categorii de Produse\n\n";
                foreach ($cats as $cat) {
                    $link = get_term_link($cat);
                    if (is_wp_error($link)) continue;
                    $cat_desc  = wp_strip_all_tags(term_description($cat->term_id));
                    $seo_desc  = get_term_meta($cat->term_id, '_ruxoseo_description', true);
                    $display   = !empty($seo_desc) ? wp_strip_all_tags($seo_desc) : $cat_desc;
                    $out .= "### " . $cat->name . "\n";
                    $out .= "- **URL:** " . $link . "\n";
                    $out .= "- **Produse:** " . (int) $cat->count . "\n";
                    if (!empty($display)) $out .= "- **Descriere:** " . wp_trim_words($display, 50) . "\n";
                    $out .= "\n";
                }
            }
        }

        // Produse cu specificații complete
        $limit = (int) get_option('ruxoseo_llms_full_product_limit', 50);
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $products = get_posts(['post_type' => 'product', 'posts_per_page' => $limit, 'post_status' => 'publish', 'orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC']);

        if (!empty($products)) {
            $out .= "---\n\n## Produse\n\n";
            foreach ($products as $p) {
                $product = wc_get_product($p->ID);
                if (!$product) continue;

                $link    = get_permalink($p->ID);
                $price   = $product->get_price();
                $sku     = $product->get_sku();
                $stock   = $product->get_stock_status();
                $rating  = $product->get_average_rating();
                $r_count = $product->get_review_count();

                $seo_long   = get_post_meta($p->ID, '_ruxoseo_long_desc', true);
                $desc_plain = wp_trim_words(wp_strip_all_tags(!empty($seo_long) ? $seo_long : $product->get_description()), 80);
                $short      = wp_trim_words(wp_strip_all_tags($product->get_short_description()), 30);

                $cat_names = [];
                foreach ($product->get_category_ids() as $cid) {
                    $t = get_term($cid, 'product_cat');
                    if ($t && !is_wp_error($t)) $cat_names[] = $t->name;
                }

                $attrs = [];
                foreach ($product->get_attributes() as $attr) {
                    if ($attr->is_taxonomy()) {
                        $terms = wp_get_post_terms($p->ID, $attr->get_name(), ['fields' => 'names']);
                        if (!empty($terms)) $attrs[] = wc_attribute_label($attr->get_name()) . ': ' . implode(', ', $terms);
                    } else {
                        $opts = $attr->get_options();
                        if (!empty($opts)) $attrs[] = $attr->get_name() . ': ' . implode(', ', $opts);
                    }
                }

                $out .= "### " . $p->post_title . "\n";
                $out .= "- **URL:** " . $link . "\n";
                if ($price)              $out .= "- **Preț:** " . $price . " RON\n";
                if ($sku)                $out .= "- **SKU:** " . $sku . "\n";
                if (!empty($cat_names))  $out .= "- **Categorii:** " . implode(', ', $cat_names) . "\n";
                $out .= "- **Stoc:** " . ($stock === 'instock' ? 'Disponibil' : 'Indisponibil') . "\n";
                if ($rating > 0)         $out .= "- **Rating:** " . $rating . "/5 (" . (int) $r_count . " recenzii)\n";
                if (!empty($attrs))      $out .= "- **Specificații:** " . implode(' | ', $attrs) . "\n";
                if (!empty($short))      $out .= "- **Rezumat:** " . $short . "\n";
                if (!empty($desc_plain)) $out .= "\n**Descriere:**\n" . $desc_plain . "\n";
                $kw = get_post_meta($p->ID, '_ruxoseo_focus_keyword', true);
                if ($kw)                 $out .= "**Cuvânt cheie:** " . $kw . "\n";
                $out .= "\n";
            }
        }

        // Articole blog
        $posts = get_posts(['post_type' => 'post', 'posts_per_page' => 20, 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC']);
        if (!empty($posts)) {
            $out .= "---\n\n## Articole Blog\n\n";
            foreach ($posts as $p) {
                $excerpt = wp_trim_words(wp_strip_all_tags($p->post_excerpt ?: $p->post_content), 40);
                $author  = get_the_author_meta('display_name', $p->post_author);
                $out .= "### " . $p->post_title . "\n";
                $out .= "- **URL:** " . get_permalink($p->ID) . "\n";
                $out .= "- **Data:** " . get_the_date('Y-m-d', $p) . "\n";
                if ($author) $out .= "- **Autor:** " . $author . "\n";
                if ($excerpt) $out .= "\n" . $excerpt . "\n";
                $out .= "\n";
            }
        }

        // Pagini statice
        $pages = get_posts(['post_type' => 'page', 'posts_per_page' => 10, 'post_status' => 'publish', 'orderby' => 'menu_order']);
        if (!empty($pages)) {
            $out .= "---\n\n## Pagini\n\n";
            foreach ($pages as $p) {
                $excerpt = wp_trim_words(wp_strip_all_tags($p->post_content), 25);
                $out .= "- **[" . $p->post_title . "](" . get_permalink($p->ID) . ")** — " . $excerpt . "\n";
            }
            $out .= "\n";
        }

        $out .= "---\nGenerat de Ruxo SEO v" . RUXOSEO_VERSION . " | " . gmdate('Y-m-d H:i') . " UTC\n";

        return $out;
    }

    public function clear_cache()
    {
        delete_transient('ruxoseo_llms_full_cache');
    }
}
