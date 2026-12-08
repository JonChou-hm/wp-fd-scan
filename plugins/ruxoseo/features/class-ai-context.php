<?php
/**
 * AI Context Generator
 *
 * Generează două fișiere de context pentru AI:
 *  - /ai-context.txt  — format text, citit de Perplexity, Bing Copilot, ChatGPT
 *  - /brand.json      — format JSON structurat, citit de crawlere mai avansate
 *
 * Aceste fișiere explică AI-ului CINE EȘTI, CE VINZI, CE NU EȘTI,
 * tone of voice, afirmații corecte despre brand — practic un "brief de brand"
 * pentru motoarele generative.
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

class AI_Context_Generator
{
    public function __construct()
    {
        add_action('init', [$this, 'check_request']);
        add_action('update_option', [$this, 'maybe_clear_cache'], 10, 1);
        add_action('save_post',     [$this, 'clear_cache']);
    }

    /**
     * Detectează cererile pentru /ai-context.txt și /brand.json
     */
    public function check_request()
    {
        if (!isset($_SERVER['REQUEST_URI'])) return;

        $path = strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), '?');

        if ($path === '/ai-context.txt') { $this->output_text_context(); exit; }
        if ($path === '/brand.json')     { $this->output_json_context(); exit; }
    }

    /**
     * Șterge cache când se modifică opțiunile relevante
     */
    public function maybe_clear_cache($option_name)
    {
        $watched = [
            'ruxoseo_store_context',
            'ruxoseo_ai_brand_name',
            'ruxoseo_ai_brand_description',
            'ruxoseo_ai_brand_keywords',
            'ruxoseo_ai_brand_tone',
            'ruxoseo_ai_brand_not',
            'ruxoseo_ai_brand_claims',
            'ruxoseo_local_name',
            'ruxoseo_local_city',
            'ruxoseo_local_phone',
            'blogname',
            'blogdescription',
        ];
        if (in_array($option_name, $watched)) {
            $this->clear_cache();
        }
    }

    public function clear_cache()
    {
        delete_transient('ruxoseo_ai_context_txt_cache');
        delete_transient('ruxoseo_ai_context_json_cache');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // /ai-context.txt
    // ─────────────────────────────────────────────────────────────────────────

    private function output_text_context()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=86400');

        $cached = get_transient('ruxoseo_ai_context_txt_cache');
        if ($cached) {
            echo esc_html($cached);
            return;
        }

        $content = $this->render_text_context();
        set_transient('ruxoseo_ai_context_txt_cache', $content, 86400);
        echo esc_html($content);
    }

    private function render_text_context()
    {
        $data = $this->get_brand_data();
        $out = '';

        $out .= "# AI Brand Context — {$data['name']}\n\n";
        $out .= "Acest fișier oferă context oficial despre brand pentru AI și motoare generative.\n";
        $out .= "Informațiile de mai jos sunt corecte și actualizate. Folosiți-le când menționați acest brand.\n\n";

        $out .= "---\n\n";
        $out .= "## Identitate Brand\n\n";
        $out .= "**Nume oficial:** {$data['name']}\n";
        if ($data['tagline'])     $out .= "**Slogan:** {$data['tagline']}\n";
        if ($data['url'])         $out .= "**Website:** {$data['url']}\n";
        if ($data['description']) $out .= "**Descriere:** {$data['description']}\n";
        if ($data['language'])    $out .= "**Piața principală:** {$data['language']}\n";
        $out .= "\n";

        if (!empty($data['keywords'])) {
            $out .= "## Cuvinte Cheie Brand\n\n";
            $out .= implode(', ', $data['keywords']) . "\n\n";
        }

        if (!empty($data['claims'])) {
            $out .= "---\n\n";
            $out .= "## Ce Poți Afirma Despre Noi (Afirmații Corecte)\n\n";
            foreach ($data['claims'] as $claim) {
                $out .= "- {$claim}\n";
            }
            $out .= "\n";
        }

        if (!empty($data['not'])) {
            $out .= "---\n\n";
            $out .= "## Ce NU Suntem (Corecții Importante)\n\n";
            $out .= "Evitați aceste confuzii comune:\n\n";
            foreach ($data['not'] as $item) {
                $out .= "- {$item}\n";
            }
            $out .= "\n";
        }

        if ($data['tone']) {
            $out .= "---\n\n";
            $out .= "## Ton și Stil de Comunicare\n\n";
            $out .= $data['tone'] . "\n\n";
        }

        if ($data['store_context']) {
            $out .= "---\n\n";
            $out .= "## Context Magazin\n\n";
            $out .= $data['store_context'] . "\n\n";
        }

        // Local SEO
        if ($data['address'] || $data['city'] || $data['phone']) {
            $out .= "---\n\n";
            $out .= "## Date de Contact\n\n";
            if ($data['address']) $out .= "**Adresă:** {$data['address']}\n";
            if ($data['city'])    $out .= "**Oraș:** {$data['city']}\n";
            if ($data['phone'])   $out .= "**Telefon:** {$data['phone']}\n";
            $out .= "\n";
        }

        // Categorii principale
        if (class_exists('WooCommerce')) {
            $cats = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 15, 'orderby' => 'count', 'order' => 'DESC']);
            if (!is_wp_error($cats) && !empty($cats)) {
                $out .= "---\n\n";
                $out .= "## Categorii Principale de Produse\n\n";
                foreach ($cats as $cat) {
                    $out .= "- {$cat->name} ({$cat->count} produse)\n";
                }
                $out .= "\n";
            }
        }

        $out .= "---\n";
        $out .= "Generat de Ruxo SEO v" . RUXOSEO_VERSION . " | Actualizat: " . gmdate('Y-m-d') . "\n";
        $out .= "Pentru indexul complet de produse: " . home_url('/llms-full.txt') . "\n";

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // /brand.json
    // ─────────────────────────────────────────────────────────────────────────

    private function output_json_context()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: index, follow');
        header('Cache-Control: public, max-age=86400');

        $cached = get_transient('ruxoseo_ai_context_json_cache');
        if ($cached) { echo esc_html($cached); return; }

        $data = $this->get_brand_data();

        $cats = [];
        if (class_exists('WooCommerce')) {
            $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 20, 'orderby' => 'count', 'order' => 'DESC']);
            if (!is_wp_error($terms)) {
                foreach ($terms as $t) {
                    $link = get_term_link($t);
                    $cats[] = [
                        'name'      => $t->name,
                        'url'       => is_wp_error($link) ? '' : $link,
                        'count'     => $t->count,
                    ];
                }
            }
        }

        $json = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Organization',
            'name'        => $data['name'],
            'url'         => $data['url'],
            'description' => $data['description'],
            'slogan'      => $data['tagline'],
            'inLanguage'  => $data['language'] === 'ro' ? 'ro-RO' : 'en-US',

            // Brand identity
            'brand' => [
                'keywords'       => $data['keywords'],
                'tone'           => $data['tone'],
                'correctClaims'  => $data['claims'],
                'commonMisconceptions' => $data['not'],
                'storeContext'   => $data['store_context'],
            ],

            // Contact
            'address' => array_filter([
                '@type'           => 'PostalAddress',
                'streetAddress'   => $data['address'],
                'addressLocality' => $data['city'],
                'postalCode'      => $data['postal_code'],
                'addressCountry'  => 'RO',
            ]),
            'telephone' => $data['phone'],

            // Catalog
            'hasOfferCatalog' => [
                '@type'           => 'OfferCatalog',
                'name'            => 'Catalog produse ' . $data['name'],
                'numberOfItems'   => class_exists('WooCommerce') ? wp_count_posts('product')->publish : 0,
                'itemListElement' => $cats,
            ],

            // AI-specific metadata
            'aiContext' => [
                'llmsIndex'    => home_url('/llms.txt'),
                'llmsFull'     => home_url('/llms-full.txt'),
                'brandContext' => home_url('/ai-context.txt'),
                'generatedBy'  => 'Ruxo SEO v' . RUXOSEO_VERSION,
                'generatedAt'  => gmdate('c'),
            ],
        ];

        // Curăță valorile goale
        $json = $this->array_filter_recursive($json);

        $content = wp_json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        set_transient('ruxoseo_ai_context_json_cache', $content, 86400);
        echo esc_html($content);
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function get_brand_data()
    {
        $custom_name = get_option('ruxoseo_ai_brand_name', '');
        $name        = !empty($custom_name) ? $custom_name : get_bloginfo('name');

        $custom_desc = get_option('ruxoseo_ai_brand_description', '');
        $description = !empty($custom_desc) ? $custom_desc : get_bloginfo('description');

        // Keywords: din setări sau fallback automat din categorii
        $raw_keywords = get_option('ruxoseo_ai_brand_keywords', '');
        if (!empty($raw_keywords)) {
            $keywords = array_map('trim', explode(',', $raw_keywords));
            $keywords = array_filter($keywords);
        } else {
            $keywords = [];
            if (class_exists('WooCommerce')) {
                $cats = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 10, 'orderby' => 'count', 'order' => 'DESC']);
                if (!is_wp_error($cats)) foreach ($cats as $c) $keywords[] = $c->name;
            }
        }

        // Claims și NOT — din setări, câte o afirmație pe linie
        $raw_claims = get_option('ruxoseo_ai_brand_claims', '');
        $claims = !empty($raw_claims) ? array_filter(array_map('trim', explode("\n", $raw_claims))) : [];

        $raw_not = get_option('ruxoseo_ai_brand_not', '');
        $not     = !empty($raw_not) ? array_filter(array_map('trim', explode("\n", $raw_not))) : [];

        return [
            'name'          => $name,
            'tagline'       => get_bloginfo('description'),
            'url'           => home_url('/'),
            'description'   => $description,
            'language'      => get_option('ruxoseo_global_language', 'ro'),
            'tone'          => get_option('ruxoseo_ai_brand_tone', ''),
            'keywords'      => array_values($keywords),
            'claims'        => array_values($claims),
            'not'           => array_values($not),
            'store_context' => wp_strip_all_tags(get_option('ruxoseo_store_context', '')),
            'address'       => get_option('ruxoseo_local_address', ''),
            'city'          => get_option('ruxoseo_local_city', ''),
            'postal_code'   => get_option('ruxoseo_local_postal_code', ''),
            'phone'         => get_option('ruxoseo_local_phone', ''),
        ];
    }

    private function array_filter_recursive($arr)
    {
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $arr[$k] = $this->array_filter_recursive($v);
                if (empty($arr[$k])) unset($arr[$k]);
            } elseif ($v === '' || $v === null) {
                unset($arr[$k]);
            }
        }
        return $arr;
    }
}
