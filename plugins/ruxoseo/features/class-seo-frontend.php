<?php
/**
 * SEO Frontend Output Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * SEO Frontend Output class
 *
 * Outputs SEO meta tags in frontend head for Posts, Pages, Products, and Taxonomies.
 */
class SEO_Frontend
{
    /**
     * Constructor
     */
    public function __construct()
    {
        // Title Tag
        add_filter('pre_get_document_title', [$this, 'filter_title'], 15);
        add_filter('wp_title', [$this, 'filter_title'], 15); // Legacy support

        // Meta Tags (Description, Robots, Canonical, OG)
        add_action('wp_head', [$this, 'output_meta_tags'], 1);

        // Google Analytics 4
        add_action('wp_enqueue_scripts', [$this, 'output_google_analytics']);

        // Google Tag Manager
        add_action('wp_head', [$this, 'output_gtm_head']);
        add_action('wp_body_open', [$this, 'output_gtm_body']);

        // BUG #15 FIX: dezactivează tag-urile duplicate generate de WP core
        // Fără asta apar 2x canonical și 2x robots în <head>
        remove_action('wp_head', 'rel_canonical');
        remove_action('wp_head', 'adjacent_posts_rel_link_wp_head');
        remove_action('wp_head', 'adjacent_posts_rel_link');

        // WordPress 5.7+ adaugă canonical via wp_robots filter
        add_filter('wp_robots', [$this, 'disable_wp_core_robots']);
    }

    /**
     * Dezactivează robots meta generat de WP core (WordPress 5.7+)
     * pentru a evita duplicate cu cel generat de plugin
     *
     * @param array $robots Array de directive robots din WP core
     * @return array Array gol — pluginul gestionează complet robots meta
     */
    public function disable_wp_core_robots($robots)
    {
        return [];
    }

    /**
     * Filter document title
     *
     * @param string $title Default title
     * @return string SEO Title
     */
    public function filter_title($title)
    {
        // 1. Taxonomy Archives (Categories, Tags, Custom Tax)
        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof \WP_Term) {
                $seo_title = get_term_meta($term->term_id, '_ruxoseo_title', true);
                if (!empty($seo_title)) {
                    return $seo_title;
                }
                // Fallback legacy key
                $old_title = get_term_meta($term->term_id, '_ruxoseo_cat_title', true);
                if (!empty($old_title)) {
                    return $old_title;
                }
            }
        }

        // 2. Singular Posts (Page, Post, Product, CPT)
        if (is_singular()) {
            global $post;
            if ($post) {
                $seo_title = get_post_meta($post->ID, '_ruxoseo_title', true);
                if (!empty($seo_title)) {
                    return $seo_title;
                }
            }
        }

        return $title;
    }

    /**
     * Output SEO meta tags
     *
     * @return void
     */
    public function output_meta_tags()
    {
        if (is_admin()) {
            return;
        }

        $desc      = '';
        $robots    = 'index, follow';
        $canonical = '';
        $og_image  = '';
        $og_title  = '';
        $type      = 'website';
        $object_id = 0;

        // ── Special pages / archive indexing (configurable) ──────────────────
        if (is_search()) {
            // Internal search result pages — duplicate content by nature.
            if (get_option('ruxoseo_noindex_search', '1') === '1') {
                $robots = 'noindex, follow';
            }
            // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
            $og_title  = __('Search Results', 'ruxoseo') . ': ' . get_search_query();
            echo "\n<!-- Ruxo SEO Meta Tags -->\n";
            echo '<meta name="robots" content="' . esc_attr($robots) . '" />' . "\n";
            echo "<!-- /Ruxo SEO Meta Tags -->\n\n";
            return;
        }

        if (is_404()) {
            // Pagina 404 nu trebuie indexată
            $robots = 'noindex, follow';
            echo "\n<!-- Ruxo SEO Meta Tags -->\n";
            echo '<meta name="robots" content="' . esc_attr($robots) . '" />' . "\n";
            echo "<!-- /Ruxo SEO Meta Tags -->\n\n";
            return;
        }

        if (is_feed()) {
            // Feed-urile nu au nevoie de meta SEO
            return;
        }

        // Author archives — noindex to avoid thin content (configurable).
        if (is_author() && get_option('ruxoseo_noindex_author', '1') === '1') {
            $robots = 'noindex, follow';
        }

        // Date-based archives (year/month/day) — configurable.
        if (is_date() && get_option('ruxoseo_noindex_date', '1') === '1') {
            $robots = 'noindex, follow';
        }

        // Paginated archive pages (page 2, 3, ...) — configurable, off by default.
        if (is_paged() && get_option('ruxoseo_noindex_paged', '0') === '1') {
            $robots = 'noindex, follow';
        }

        // Empty tag/category/term archives — configurable.
        if ((is_category() || is_tag() || is_tax()) && get_option('ruxoseo_noindex_empty_tax', '1') === '1') {
            $queried = get_queried_object();
            if ($queried instanceof \WP_Term && (int) $queried->count === 0) {
                $robots = 'noindex, follow';
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        // ── Context Detection ────────────────────────────────────────────────

        if (is_category() || is_tag() || is_tax()) {

            $term = get_queried_object();
            if ($term instanceof \WP_Term) {
                $object_id = $term->term_id;

                // Description
                $desc = get_term_meta($object_id, '_ruxoseo_desc', true);
                if (empty($desc)) {
                    $desc = get_term_meta($object_id, '_ruxoseo_cat_desc', true);
                }
                if (empty($desc)) {
                    $desc = term_description($object_id);
                }

                // Canonical — BUG #11 FIX: verificare is_wp_error()
                $canonical = get_term_meta($object_id, '_ruxoseo_canonical', true);
                if (empty($canonical)) {
                    $term_link = get_term_link($term);
                    $canonical = is_wp_error($term_link) ? '' : $term_link;
                }

                // Robots
                if (get_term_meta($object_id, '_ruxoseo_noindex', true) === '1') {
                    $robots = 'noindex, follow';
                }

                // OG Data
                $og_title = $this->filter_title($term->name);
                $thumb_id = get_term_meta($object_id, 'thumbnail_id', true);
                if ($thumb_id) {
                    $og_image = wp_get_attachment_image_url($thumb_id, 'full');
                }

                // BUG #5 FIX: 'object' non è un tipo OG valido — corretto in 'website'
                $type = 'website';
            }

        } elseif (is_singular()) {

            global $post;
            if ($post) {
                $object_id = $post->ID;

                // Description — BUG #21 FIX: evitare get_the_excerpt() che può triggerare loop
                $desc = get_post_meta($object_id, '_ruxoseo_desc', true);
                if (empty($desc)) {
                    $raw_excerpt = get_post_field('post_excerpt', $object_id);
                    if (!empty($raw_excerpt)) {
                        $desc = $raw_excerpt;
                    } else {
                        $desc = wp_trim_words(
                            wp_strip_all_tags(get_post_field('post_content', $object_id)),
                            30,
                            '...'
                        );
                    }
                }

                // Canonical
                $canonical = get_permalink($object_id);

                // OG Data
                $og_title     = get_post_meta($object_id, '_ruxoseo_og_title', true)
                                ?: $this->filter_title(get_the_title($post));
                $og_desc_meta = get_post_meta($object_id, '_ruxoseo_og_desc', true);
                if ($og_desc_meta) {
                    $desc = $og_desc_meta;
                }

                $og_image = get_post_meta($object_id, '_ruxoseo_og_image', true);
                if (empty($og_image) && has_post_thumbnail($post->ID)) {
                    $og_image = get_the_post_thumbnail_url($post->ID, 'full');
                }

                // BUG #12 FIX: 'product' non è un tipo OG standard — corretto in 'og:product'
                // Per compatibilità massima con Facebook/Google usiamo 'website' per prodotti
                $type = 'article';
                if (function_exists('is_product') && is_product()) {
                    $type = 'website';
                }
            }

        } elseif (is_front_page()) {

            // BUG #13 FIX: og_title era vuoto su homepage
            $desc      = get_bloginfo('description');
            $canonical = home_url('/');
            $og_title  = get_bloginfo('name');

        }

        // ── Clean Data ───────────────────────────────────────────────────────
        $desc = wp_strip_all_tags(strip_shortcodes($desc));
        $desc = trim(preg_replace('/\s+/', ' ', $desc));

        // ── Per-post robots override (din Meta Box) ──────────────────────────
        // Se aplică doar pe pagini singulare de post/produs, nu pe search/404/feed
        // (care au deja $robots setat mai sus și au făcut return).
        if (!empty($object_id)) {
            $index_meta  = get_post_meta($object_id, '_ruxoseo_robots_index', true);
            $follow_meta = get_post_meta($object_id, '_ruxoseo_robots_follow', true);

            $index_part  = ($index_meta === 'noindex') ? 'noindex' : 'index';
            $follow_part = ($follow_meta === 'nofollow') ? 'nofollow' : 'follow';

            $robots = $index_part . ', ' . $follow_part;

            // Directive avansate opționale (noarchive, nosnippet, noimageindex)
            $adv = get_post_meta($object_id, '_ruxoseo_robots_advanced', true);
            if (!empty($adv) && $adv !== 'none') {
                $robots .= ', ' . $adv;
            }
        }

        // ── Output ───────────────────────────────────────────────────────────
        echo "\n<!-- Ruxo SEO Meta Tags -->\n";

        // Description
        if ($desc) {
            echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
        }

        // Robots
        echo '<meta name="robots" content="' . esc_attr($robots) . '" />' . "\n";

        // Canonical
        if ($canonical) {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '" />' . "\n";
        }

        // Multilingual alternate links (WPML & Polylang)
        if (is_singular()) {
            $post_id = get_the_ID();
            $post_type = get_post_type($post_id);
            // WPML compatibility
            if (defined('ICL_SITEPRESS_VERSION')) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook, consumed for compatibility (not ours to prefix).
                $languages = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
                if (is_array($languages)) {
                    foreach ($languages as $lang) {
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook, consumed for compatibility (not ours to prefix).
                        $trans_id = apply_filters('wpml_object_id', $post_id, $post_type, false, $lang['code']);
                        if ($trans_id && $trans_id != $post_id) {
                            echo '<link rel="alternate" hreflang="' . esc_attr($lang['default_locale']) . '" href="' . esc_url(get_permalink($trans_id)) . '" />' . "\n";
                        }
                    }
                }
            }
            // Polylang compatibility
            if (function_exists('pll_get_post_translations')) {
                $translations = pll_get_post_translations($post_id);
                if (is_array($translations)) {
                    foreach ($translations as $lang_code => $trans_id) {
                        if ($trans_id && $trans_id != $post_id) {
                            $lang = pll_get_post_language($trans_id);
                            if ($lang) {
                                echo '<link rel="alternate" hreflang="' . esc_attr($lang->locale) . '" href="' . esc_url(get_permalink($trans_id)) . '" />' . "\n";
                            }
                        }
                    }
                }
            }
        }

        // Open Graph
        echo '<meta property="og:locale" content="' . esc_attr(get_locale()) . '" />' . "\n";
        echo '<meta property="og:type" content="' . esc_attr($type) . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($og_title ?: wp_get_document_title()) . '" />' . "\n";
        if ($desc) {
            echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if ($canonical) {
            echo '<meta property="og:url" content="' . esc_url($canonical) . '" />' . "\n";
        }
        echo '<meta property="og:site_name" content="' . esc_attr(get_bloginfo('name')) . '" />' . "\n";
        if ($og_image) {
            echo '<meta property="og:image" content="' . esc_url($og_image) . '" />' . "\n";
        }

        // Twitter Card Meta
        $tw_card = '';
        $tw_title = '';
        $tw_desc = '';
        $tw_image = '';
        if (is_singular()) {
            $post_id = get_the_ID();
            $tw_card = get_post_meta($post_id, '_ruxoseo_twitter_card', true);
            $tw_title = get_post_meta($post_id, '_ruxoseo_twitter_title', true);
            $tw_desc = get_post_meta($post_id, '_ruxoseo_twitter_desc', true);
            $tw_image = get_post_meta($post_id, '_ruxoseo_twitter_image', true);
        }

        $tw_card = $tw_card ?: 'summary_large_image';
        $tw_title = $tw_title ?: ($og_title ?: wp_get_document_title());
        $tw_desc = $tw_desc ?: $desc;
        $tw_image = $tw_image ?: $og_image;

        echo '<meta name="twitter:card" content="' . esc_attr($tw_card) . '" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($tw_title) . '" />' . "\n";
        if ($tw_desc) {
            echo '<meta name="twitter:description" content="' . esc_attr($tw_desc) . '" />' . "\n";
        }
        if ($tw_image) {
            echo '<meta name="twitter:image" content="' . esc_url($tw_image) . '" />' . "\n";
        }

        echo "<!-- /Ruxo SEO Meta Tags -->\n\n";
    }

    /**
     * Output Google Analytics 4 tracking script
     *
     * @return void
     */
    public function output_google_analytics()
    {
        $ga_id = get_option('ruxoseo_ga_measurement_id', '');

        if (empty($ga_id)) {
            return;
        }

        if (!preg_match('/^G-[A-Z0-9]{4,20}$/', $ga_id)) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        wp_enqueue_script(
            'ruxoseo-gtag',
            'https://www.googletagmanager.com/gtag/js?id=' . esc_attr($ga_id),
            [],
            RUXOSEO_VERSION,
            ['strategy' => 'async']
        );

        $inline_script = "window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', '" . esc_js($ga_id) . "');";

        wp_add_inline_script('ruxoseo-gtag', $inline_script);
    }

    /**
     * Output Google Tag Manager (GTM) script in <head>
     *
     * @return void
     */
    public function output_gtm_head()
    {
        $gtm_id = get_option('ruxoseo_gtm_id', '');

        if (empty($gtm_id) || !preg_match('/^GTM-[A-Z0-9]{4,20}$/', $gtm_id)) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        $inline = "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':"
            . "new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],"
            . "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src="
            . "'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);"
            . "})(window,document,'script','dataLayer'," . wp_json_encode($gtm_id) . ");";
        wp_register_script('ruxoseo-gtm', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-gtm');
        wp_add_inline_script('ruxoseo-gtm', $inline);
    }

    /**
     * Output Google Tag Manager (GTM) noscript in <body>
     *
     * @return void
     */
    public function output_gtm_body()
    {
        $gtm_id = get_option('ruxoseo_gtm_id', '');

        if (empty($gtm_id) || !preg_match('/^GTM-[A-Z0-9]{4,20}$/', $gtm_id)) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        ?>
<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?php echo esc_attr($gtm_id); ?>"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->
        <?php
    }
}
