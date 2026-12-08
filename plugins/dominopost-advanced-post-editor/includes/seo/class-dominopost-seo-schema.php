<?php
/**
 * DominoPost SEO Suite - JSON-LD structured data.
 *
 * Outputs a single @graph: WebSite (+SearchAction), Organization/Person,
 * WebPage, BreadcrumbList and Article/BlogPosting/NewsArticle.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH') && !defined('DOMINOPOST_CLI_TEST')) {
    exit;
}

class DominoPost_SEO_Schema
{
    public function __construct()
    {
        // Decide on 'init' - after every plugin (e.g. Yoast / Rank Math) has loaded.
        add_action('init', array($this, 'boot'), 0);
    }

    public function boot()
    {
        if (is_admin() || !DominoPost_SEO::should_output() || DominoPost_SEO::get('schema_enabled') !== '1') {
            return;
        }
        add_action('wp_head', array($this, 'output'), 30);
    }

    private function id($fragment)
    {
        return trailingslashit(home_url('/')) . '#' . $fragment;
    }

    public function output()
    {
        $graph = $this->build_graph();
        $graph = apply_filters('dominopost_seo_schema_graph', $graph);
        if (empty($graph)) {
            return;
        }
        $json = wp_json_encode(
            array('@context' => 'https://schema.org', '@graph' => array_values($graph)),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json) {
            // "</" must never close the script tag early.
            echo '<script type="application/ld+json" class="dominopost-schema">' . str_replace('</', '<\/', $json) . "</script>\n";
        }
    }

    private function build_graph()
    {
        $ctx   = DominoPost_SEO_Frontend::context();
        $o     = DominoPost_SEO::get_options();
        $graph = array();

        $publisher_id = $this->id($o['org_type'] === 'Person' ? 'person' : 'organization');

        // WebSite
        $graph['website'] = array(
            '@type'     => 'WebSite',
            '@id'       => $this->id('website'),
            'url'       => home_url('/'),
            'name'      => get_bloginfo('name'),
            'publisher' => array('@id' => $publisher_id),
            'inLanguage' => get_bloginfo('language'),
        );
        if (get_bloginfo('description')) {
            $graph['website']['description'] = get_bloginfo('description');
        }
        $graph['website']['potentialAction'] = array(
            '@type'       => 'SearchAction',
            'target'      => array('@type' => 'EntryPoint', 'urlTemplate' => home_url('/?s={search_term_string}')),
            'query-input' => 'required name=search_term_string',
        );

        // Organization / Person
        $graph['publisher'] = $this->publisher_node($publisher_id);

        // Page-level nodes
        $canonical = DominoPost_SEO_Frontend::get_canonical($ctx);
        if ($canonical === '') {
            $canonical = home_url(add_query_arg(array()));
        }
        $page_id   = $canonical . '#webpage';
        $page_type = 'WebPage';
        if (in_array($ctx['type'], array('term', 'archive', 'date', 'home'), true)) {
            $page_type = 'CollectionPage';
        } elseif ($ctx['type'] === 'author') {
            $page_type = 'ProfilePage';
        } elseif ($ctx['type'] === 'search') {
            $page_type = 'SearchResultsPage';
        }

        $webpage = array(
            '@type'      => $page_type,
            '@id'        => $page_id,
            'url'        => $canonical,
            'name'       => DominoPost_SEO_Frontend::get_title($ctx) ?: wp_get_document_title(),
            'isPartOf'   => array('@id' => $this->id('website')),
            'inLanguage' => get_bloginfo('language'),
        );
        $desc = DominoPost_SEO_Frontend::get_description($ctx);
        if ($desc !== '') {
            $webpage['description'] = $desc;
        }

        $crumbs = DominoPost_SEO_Breadcrumbs::get_items();
        if (count($crumbs) > 1) {
            $webpage['breadcrumb'] = array('@id' => $canonical . '#breadcrumb');
            $list = array();
            foreach ($crumbs as $i => $c) {
                $item = array('@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name']);
                $item['item'] = $c['url'] !== '' ? $c['url'] : $canonical;
                $list[] = $item;
            }
            $graph['breadcrumb'] = array(
                '@type'           => 'BreadcrumbList',
                '@id'             => $canonical . '#breadcrumb',
                'itemListElement' => $list,
            );
        }

        if ($ctx['type'] === 'singular') {
            $post = $ctx['post'];
            $webpage['datePublished'] = get_post_time('c', true, $post);
            $webpage['dateModified']  = get_post_modified_time('c', true, $post);

            $img = DominoPost_SEO_Frontend::get_social_image($ctx);
            if ($img['url'] !== '') {
                $webpage['primaryImageOfPage'] = array('@id' => $canonical . '#primaryimage');
                $graph['primaryimage'] = array_filter(array(
                    '@type'      => 'ImageObject',
                    '@id'        => $canonical . '#primaryimage',
                    'url'        => $img['url'],
                    'contentUrl' => $img['url'],
                    'width'      => $img['width'] ?: null,
                    'height'     => $img['height'] ?: null,
                ));
            }

            $article = $this->article_node($post, $canonical, $page_id, $publisher_id, $img);
            if ($article) {
                $graph['article'] = $article;
                $author = $this->author_node($post->post_author);
                if ($author) {
                    $graph['article_author'] = $author;
                }
                $webpage['mainEntity'] = array('@id' => $canonical . '#article');
            }

            // Rich FAQ schema
            $faq = self::build_faq_node($post->post_content, $canonical);
            if ($faq) {
                $graph['faq'] = $faq;
            }

            // Custom AI-generated Schema (FAQ, HowTo, Review, etc.)
            $custom_schema = get_post_meta($post->ID, '_dominopost_seo_custom_schema', true);
            if (!empty($custom_schema)) {
                $decoded = is_array($custom_schema) ? $custom_schema : json_decode($custom_schema, true);
                if (is_array($decoded) && !empty($decoded['@type'])) {
                    $graph['custom_schema'] = $decoded;
                }
            }

            // Rich Product schema
            if ($post->post_type === 'product') {
                $product = self::build_product_node($post, $canonical);
                if ($product) {
                    $graph['product'] = $product;
                }
            }
        }

        if (!empty($o['local_type'])) {
            $lb = self::build_local_business_node($o, home_url('/'));
            if ($lb) {
                $graph['local_business'] = $lb;
            }
        }

        if ($ctx['type'] === 'author' && $ctx['author'] instanceof WP_User) {
            $webpage['mainEntity'] = array('@id' => $this->author_id($ctx['author']->ID));
            $graph['author'] = $this->author_node($ctx['author']->ID);
        }

        $graph['webpage'] = $webpage;
        return $graph;
    }

    private function publisher_node($id)
    {
        $o    = DominoPost_SEO::get_options();
        $name = $o['org_name'] !== '' ? $o['org_name'] : get_bloginfo('name');

        $node = array(
            '@type' => $o['org_type'] === 'Person' ? 'Person' : 'Organization',
            '@id'   => $id,
            'name'  => $name,
            'url'   => home_url('/'),
        );
        $logo = $o['org_logo'];
        if ($logo === '' && has_custom_logo()) {
            $logo = (string) wp_get_attachment_image_url(get_theme_mod('custom_logo'), 'full');
        }
        if ($logo === '' && function_exists('get_site_icon_url')) {
            $logo = (string) get_site_icon_url(512);
        }
        if ($logo !== '') {
            $node['logo'] = array('@type' => 'ImageObject', '@id' => $this->id('logo'), 'url' => $logo, 'contentUrl' => $logo);
            $node['image'] = array('@id' => $this->id('logo'));
        }
        if (!empty($o['social_profiles'])) {
            $node['sameAs'] = array_values(array_filter(array_map('trim', explode("\n", $o['social_profiles']))));
        }
        return $node;
    }

    private function author_id($user_id)
    {
        return $this->id('author-' . (int) $user_id);
    }

    private function author_node($user_id)
    {
        $user = get_userdata($user_id);
        if (!$user) {
            return array();
        }
        $node = array(
            '@type' => 'Person',
            '@id'   => $this->author_id($user_id),
            'name'  => $user->display_name,
            'url'   => get_author_posts_url($user_id),
        );
        if ($user->user_url) {
            $node['sameAs'] = array(esc_url_raw($user->user_url));
        }
        return $node;
    }

    private function article_node($post, $canonical, $page_id, $publisher_id, $img)
    {
        $o    = DominoPost_SEO::get_options();
        $type = (string) get_post_meta($post->ID, '_dominopost_seo_schema_type', true);

        if ($type === '' || $type === 'default') {
            $type = $post->post_type === 'post' ? $o['schema_article'] : 'none';
        }
        if ($type === 'none' || !in_array($type, array('Article', 'BlogPosting', 'NewsArticle'), true)) {
            return null;
        }

        $headline = get_the_title($post);
        $node = array(
            '@type'            => $type,
            '@id'              => $canonical . '#article',
            'isPartOf'         => array('@id' => $page_id),
            'mainEntityOfPage' => array('@id' => $page_id),
            'headline'         => DominoPost_SEO::truncate(html_entity_decode(wp_strip_all_tags($headline), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 110),
            'datePublished'    => get_post_time('c', true, $post),
            'dateModified'     => get_post_modified_time('c', true, $post),
            'author'           => array('@id' => $this->author_id($post->post_author)),
            'publisher'        => array('@id' => $publisher_id),
            'inLanguage'       => get_bloginfo('language'),
            'wordCount'        => str_word_count(DominoPost_SEO::plain_text($post->post_content)),
        );
        if ($img['url'] !== '') {
            $node['image'] = array('@id' => $canonical . '#primaryimage');
        }
        $cats = get_the_category($post->ID);
        if (!empty($cats) && !is_wp_error($cats)) {
            $node['articleSection'] = wp_list_pluck($cats, 'name');
        }
        $tags = get_the_tags($post->ID);
        if (!empty($tags) && !is_wp_error($tags)) {
            $node['keywords'] = implode(', ', wp_list_pluck($tags, 'name'));
        }

        return $node;
    }

    /**
     * Build an FAQPage JSON-LD node by parsing FAQ accordions from post content.
     *
     * @param string $content Post HTML content.
     * @param string $canonical Canonical page URL.
     * @return array|null
     */
    public static function build_faq_node($content, $canonical)
    {
        if (empty($content)) {
            return null;
        }

        $questions = array();
        // Match DominoPost FAQ questions and answers
        if (preg_match_all('/class="[^"]*dominopost-faq-question[^"]*">\s*(.*?)\s*<\/h[1-6]>/si', $content, $q_matches)) {
            preg_match_all('/class="[^"]*dominopost-faq-answer[^"]*">\s*(.*?)\s*<\/div>/si', $content, $a_matches);
            if (!empty($q_matches[1]) && !empty($a_matches[1])) {
                foreach ($q_matches[1] as $idx => $q_text) {
                    if (isset($a_matches[1][$idx])) {
                        $questions[] = array(
                            '@type'          => 'Question',
                            'name'           => trim(strip_tags($q_text)),
                            'acceptedAnswer' => array(
                                '@type' => 'Answer',
                                'text'  => trim(strip_tags($a_matches[1][$idx])),
                            ),
                        );
                    }
                }
            }
        }

        if (empty($questions)) {
            return null;
        }

        return array(
            '@type'      => 'FAQPage',
            '@id'        => $canonical . '#faq',
            'mainEntity' => $questions,
        );
    }

    /**
     * Build a LocalBusiness JSON-LD schema node.
     *
     * @param array  $options SEO settings array.
     * @param string $home_url Home URL.
     * @return array|null
     */
    public static function build_local_business_node($options, $home_url)
    {
        if (empty($options['local_type'])) {
            return null;
        }

        $node = array(
            '@type' => $options['local_type'],
            '@id'   => rtrim($home_url, '/') . '/#localbusiness',
            'name'  => !empty($options['local_name']) ? $options['local_name'] : '',
            'url'   => $home_url,
        );

        if (!empty($options['local_phone'])) {
            $node['telephone'] = $options['local_phone'];
        }

        if (!empty($options['local_street']) || !empty($options['local_city'])) {
            $node['address'] = array(
                '@type'           => 'PostalAddress',
                'streetAddress'   => !empty($options['local_street']) ? $options['local_street'] : '',
                'addressLocality' => !empty($options['local_city']) ? $options['local_city'] : '',
                'addressRegion'   => !empty($options['local_state']) ? $options['local_state'] : '',
                'postalCode'      => !empty($options['local_postcode']) ? $options['local_postcode'] : '',
                'addressCountry'  => !empty($options['local_country']) ? $options['local_country'] : '',
            );
        }

        return $node;
    }

    /**
     * Build a Product schema node for WooCommerce products.
     *
     * @param WP_Post $post
     * @param string  $canonical
     * @return array|null
     */
    public static function build_product_node($post, $canonical)
    {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($post->ID);
        if (!$product) {
            return null;
        }

        $brand = (string) get_post_meta($post->ID, '_dominopost_seo_product_brand', true);
        if ($brand === '' && function_exists('taxonomy_exists') && taxonomy_exists('product_brand')) {
            $terms = get_the_terms($post->ID, 'product_brand');
            if (!empty($terms) && !is_wp_error($terms)) {
                $brand = $terms[0]->name;
            }
        }
        if ($brand === '') {
            $brand = function_exists('get_bloginfo') ? get_bloginfo('name') : 'Store';
        }

        $node = array(
            '@type'         => 'Product',
            '@id'           => $canonical . '#product',
            'name'          => $product->get_name(),
            'description'   => function_exists('wp_strip_all_tags') ? wp_strip_all_tags($product->get_short_description() ?: $product->get_description()) : strip_tags($product->get_short_description() ?: $product->get_description()),
            'sku'           => $product->get_sku() ?: null,
            'brand'         => array(
                '@type' => 'Brand',
                'name'  => $brand,
            ),
            'itemCondition' => 'https://schema.org/NewCondition',
            'offers'        => array(
                '@type'           => 'Offer',
                'price'           => $product->get_price(),
                'priceCurrency'   => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
                'priceValidUntil' => date('Y-12-31', strtotime('+1 year')),
                'availability'    => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url'             => $canonical,
            ),
        );

        if (method_exists($product, 'get_rating_count') && $product->get_rating_count() > 0) {
            $node['aggregateRating'] = array(
                '@type'       => 'AggregateRating',
                'ratingValue' => (float) $product->get_average_rating(),
                'reviewCount' => (int) $product->get_rating_count(),
            );
        }

        return $node;
    }
}
