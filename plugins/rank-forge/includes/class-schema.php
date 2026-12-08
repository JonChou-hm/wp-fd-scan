<?php
if (!defined('ABSPATH')) exit;

// What the Product node says beyond the price (brand, GTIN, MPN, price date, shipping, returns).
require_once __DIR__ . '/class-product-schema.php';

class RANKFORGE_Schema {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        add_action('wp_head', [$this, 'output_schema'], 5);
        add_action('save_post', [$this, 'invalidate_ai_schema_cache'], 10, 1);

        // prevent duplicate Product JSON-LD. On single product pages
        // Rank Forge emits its own (Woo-accurate) Product schema via
        // output_schema/generate. WooCommerce also outputs a built-in
        // Product node by default, so two conflicting Product blocks would
        // appear — Google flags duplicates. Strip Woo's product node and keep
        // ours as the single source of truth. (The filter only fires on
        // product pages, so other Woo structured data is untouched.)
        if (class_exists('WooCommerce')) {
            add_filter('woocommerce_structured_data_product', '__return_empty_array', 99);

            // The same for the trail: Rank prints its own BreadcrumbList (shop-aware on a product), and WooCommerce prints
            // another one when the theme shows its breadcrumbs. Google takes several trails for real alternative paths,
            // not one path told twice by two plugins that may disagree. Woo's is emptied wherever Rank prints its own.
            add_filter('woocommerce_structured_data_breadcrumblist', [$this, 'drop_woo_breadcrumblist'], 99);
        }

        // The MPN field next to the SKU on the product screen of WooCommerce.
        RANKFORGE_Product_Schema::register_hooks();
    }

    public function output_schema() {
        if (is_admin()) return;
        if (is_singular()) {
            foreach ($this->collect_post_schemas(get_queried_object_id(), true) as $node) {
                echo '<script type="application/ld+json">' . wp_json_encode($node, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRETTY_PRINT) . '</script>' . "\n";
            }
        }

        // Breadcrumbs on all pages
        $breadcrumbs = $this->generate_breadcrumbs();
        if ($breadcrumbs) {
            echo '<script type="application/ld+json">' . wp_json_encode($breadcrumbs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
        }

        // Organization on homepage — skip if Local SEO already emits a
        // business entity (Organization / LocalBusiness and all its sub-
        // types are all Organization-rooted in schema.org, so two snippets
        // would confuse Google). Local SEO's emitter has phone/address/
        // logo/geo/hours, so it takes precedence.
        if (is_front_page()) {
            $local_already_emits = false;
            if (class_exists('RANKFORGE_Local_SEO')) {
                $ls = RANKFORGE_Local_SEO::get_settings();
                $local_already_emits = !empty($ls['enabled']) && !empty($ls['business_name']);
            }
            if (!$local_already_emits) {
                $org = $this->generate_organization();
                echo '<script type="application/ld+json">' . wp_json_encode($org, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
            }
        }
    }

    /**
 * The JSON-LD nodes the page of one post prints for the post itself (not the breadcrumbs and not the organisation of
 * the front page, which belong to the request), in the order they are printed. output_schema prints exactly these;
 * the tool that shows an agent the markup of a post asks the same method, so what it reports is what the page emits.
 *
 * @param int $post_id The post.
 * @param bool $fire_hooks Whether to fire rankforge_schemas_emitted (the page does; a read for a report does not).
 * @return array<int, array> Decoded nodes.
 */
    public function collect_post_schemas($post_id, $fire_hooks = false): array {
        $nodes = [];

        // Priority 0: Full manual schema JSON override from Schema Builder.
        // When the user pasted complete JSON-LD they own the entire emit,
        // so we don't add Article / auto-FAQ on top — that would conflict
        // with their hand-tuned shape. Breadcrumb still emits afterwards
        // (outside this branch) because it's site-structural.

        // A JSON that says nothing beyond its type is not markup, it is a
        // choice of type. The Schema Builder writes `{"@context":...,
        // "@type":"Event"}` the moment a type without a form (Event,
        // Review, WebPage, VideoObject) is picked, and again on every save,
        // so that stub used to be printed alone and the Article of the post
        // went with it. Such a value takes the additive path below, with
        // the chosen type built by generate from the post. Posts saved
        // before this was fixed keep the stub in the database, so it is
        // decided here and not only when saving.

        // The JSON the Builder form itself builds (Article, FAQ, Product,
        // HowTo, Recipe with the fields filled in) is not "pasted JSON-LD":
        // the screen has no place to paste one, the script writes this
        // value. It has only the keys the form writes for its type, and
        // joins the additive path below in place of generate for the
        // chosen type: the automatic type stays unless it is the same kind
        // of node (the owner's version wins), and the automatic FAQ is
        // added once. Anything the form cannot write (a `sameAs`, another
        // context, a list of types) is complete markup and replaces all.
        $manual_schema_json = get_post_meta($post_id, '_rankforge_manual_schema', true);
        $manual = !empty($manual_schema_json) ? json_decode($manual_schema_json, true) : null;
        $full_manual  = !empty($manual_schema_json) && !self::is_bare_manual_schema($manual);
        $builder_node = null;
        if ($full_manual && self::is_builder_made_schema($manual)) {
            $full_manual = false;
            // A form with its one required part left empty (HowTo with no
            // steps, Product with no price) or with nothing typed in
            // (Recipe: no steps, times or calories) is not markup either:
            // the chosen type is then built from the post, as without a
            // JSON. A Recipe with any of those typed in is the owner's.
            if (self::has_builder_payload($manual)) {
                $builder_node = $manual;
            }
        }
        if ($full_manual) {
            if (is_array($manual) && !empty($manual['@type'])) {
                $nodes[] = $manual;
            }
        } else {
            // R3 F4 (2026-04-28): build an additive list of schemas instead
            // of one-priority-wins. Output stack (the numbers match the
            // steps in the code below):
            // 1. Auto-detected default (e.g. Article on posts) — always
            // emitted so rich-result eligibility for the post type
            // is preserved even when the user picks a manual type.
            // 2. The node the Builder form wrote (Article / FAQ /
            // Product / HowTo / Recipe), when it holds the owner's
            // data — before the AI blocks, so that the owner's wins
            // when both are of one type.
            // 3. AI-cached blocks if present (Pro, behind the lock).
            // 4. Manual Schema-Builder selection built from the post
            // (FAQ / HowTo / Recipe / Event / Review / Product /
            // VideoObject) — added on top, deduped against types
            // already emitted; replaced by (2) when the form wrote a
            // node.
            // 5. Auto-FAQ when content has >= 2 Q/A heading pairs —
            // added independently of manual selection, deduped.

            // Pre-R3 behavior was "manual replaces Article" (class-schema.php
            // L31-36, "elseif" branch returned a single schema). KB and
            // user guide both promised "multiple schemas allowed", so the
            // old shape was a bug. See forge/reports/2026-04-28-audit-rankforge.md
            // F4 for context.
            $emitted_types = [];
            $emit = function($schema) use (&$emitted_types, &$nodes) {
                if (empty($schema) || empty($schema['@type'])) return;
                $t = $schema['@type'];
                if (in_array($t, $emitted_types, true)) return; // dedup
                $emitted_types[] = $t;
                $nodes[] = $schema;
            };

            $manual_type = get_post_meta($post_id, '_rankforge_schema_type', true);
            // Free/Pro boundary: the manual Schema Builder (type + fields)
            // is FREE, so a manually chosen $manual_type emits on Free.
            // AI schema is a PRO feature end-to-end — both GENERATION and
            // OUTPUT are gated behind 'ai_features' (2026-05-30 audit #11).
            // A Free (or downgraded) site does NOT emit a stored
            // `_rankforge_ai_schema`: AI-generated structured data is Pro
            // value and must not render on the front end without an active
            // licence — the add-on reports whether its AI features run.
            // Manual schema is unaffected.
            $ai_schema_enabled = RANKFORGE_Pro_Bridge::instance()->is_enabled('ai_features');
            $ai_schema   = $ai_schema_enabled ? get_post_meta($post_id, '_rankforge_ai_schema', true) : [];
            $auto_type   = $this->auto_detect_type($post_id);

            // 1. Auto-detected default (Article on posts, Product on
            // products, WebPage elsewhere). Skip when manual selection
            // overlaps the same type — generate already covers it.
            // Skip Product default if manual type also produces a
            // Product / Article-family node (manual wins).
            // The JSON the form built wins over the automatic node of
            // the same kind (Article and BlogPosting are one kind).
            $skip_auto = $builder_node !== null
                ? self::is_same_kind_of_node($builder_node['@type'], $auto_type)
                : ($manual_type === $auto_type);
            if (!$skip_auto) {
                $auto_schema = $this->generate($post_id, $auto_type);
                $emit($auto_schema);
            }

            // 2. The node the Builder form wrote. It goes before the AI
            // blocks: when both are of one type the first one printed
            // stays (emit dedups), and it is the owner's that must.
            // A form node is the owner's choice, so it is printed on
            // Free and Pro alike; the AI blocks below stay behind the
            // 'ai_features' lock.
            if ($builder_node !== null) {
                $emit($builder_node);
            }

            // 3. AI-cached blocks (legacy multi-block path).
            if (!empty($ai_schema) && is_array($ai_schema) && !empty($ai_schema['json_ld'])) {
                foreach ($ai_schema['json_ld'] as $ld_block) {
                    if (!empty($ld_block) && is_array($ld_block)) {
                        $emit($ld_block);
                    }
                }
            }

            // 4. Manual Schema-Builder selection — added on top of (1),
            // not replacing it. Manual HowTo with empty steps still
            // returns null per fc60364 → emit drops it cleanly.
            // A type that has nothing to say about this post (HowTo
            // with no steps, FAQ with no questions, Review with no
            // rating, Event with no date, Product with no price)
            // prints nothing, not a bare @type.
            // The JSON the form built replaces this generate step
            // (it was printed in step 2).
            if ($builder_node === null && !empty($manual_type) && $manual_type !== 'auto') {
                // The video of a post is Video SEO's to print, complete: a
                // second VideoObject next to it is a duplicate.
                $video_seo_has_it = $manual_type === 'VideoObject'
                    && class_exists('RANKFORGE_Video_Seo')
                    && RANKFORGE_Video_Seo::prints_schema_for($post_id);
                if (!$video_seo_has_it) {
                    $manual_schema = $this->generate($post_id, $manual_type);
                    if (self::manual_node_is_printable($manual_schema, $manual_type, $auto_type)) {
                        $emit($manual_schema);
                    }
                }
            }

            // 5. Auto-FAQ — independent of manual selection. Deduped
            // against any FAQPage already emitted (manual=FAQ or AI).
            // Skip when post type defaults to Product (commerce posts
            // rarely have Q/A patterns and FAQPage there is noisy).
            if ($auto_type !== 'Product' && !in_array('FAQPage', $emitted_types, true)) {
                $faq = $this->generate_faq($post_id, get_post($post_id), true);
                if (!empty($faq['mainEntity']) && count($faq['mainEntity']) >= self::MIN_FAQ_QUESTIONS) {
                    // Allow themes / users to opt-out of auto FAQ detection.
                    $faq = apply_filters('rankforge_auto_faq_schema', $faq, $post_id);
                    if (!empty($faq) && !empty($faq['mainEntity'])) {
                        $emit($faq);
                    }
                }
            }

            // Allow themes / extensions to filter or extend the final
            // emitted list. Filter receives the array of @type strings
            // already on the page; useful for diagnostics or extra dedup.
            if ($fire_hooks) {
                do_action('rankforge_schemas_emitted', $emitted_types, $post_id);
            }
        }

        return $nodes;
    }

    /**
 * Store what the Schema Builder sends for a post: the JSON of its form and the type from its select. The metabox save
 * (RANKFORGE_Analyzer::auto_analyze) and the tool that sets the schema type for an agent both come through here.
 *
 * A JSON that is only its type is not markup, it is the choice of a type the form has no group for; it is not stored,
 * and a value left by an earlier save is removed with it. 'auto' or an empty type clears the choice.
 *
 * @param int $post_id
 * @param mixed $schema_json The text of the hidden field; null leaves the stored JSON alone, '' or '{}' clears it.
 * @param mixed $type The select's value; null leaves the stored type alone.
 */
    public static function save_builder_choice($post_id, $schema_json, $type) {
        if ($schema_json !== null) {
            if (empty($schema_json) || $schema_json === '{}') {
                delete_post_meta($post_id, '_rankforge_manual_schema');
            } elseif (is_string($schema_json)) {
                $decoded = json_decode($schema_json, true);
                if (is_array($decoded)) {
                    if (self::is_bare_manual_schema($decoded)) {
                        delete_post_meta($post_id, '_rankforge_manual_schema');
                    } else {
                        // update_post_meta unslashes what it is given, which would strip the backslashes JSON needs
                        // for a quote, a newline or a backslash inside a value: the value goes in slashed.
                        update_post_meta($post_id, '_rankforge_manual_schema', wp_slash(wp_json_encode($decoded)));
                    }
                }
            }
        }
        if ($type !== null) {
            $type = sanitize_text_field((string) $type);
            if (!empty($type) && $type !== 'auto') {
                update_post_meta($post_id, '_rankforge_schema_type', $type);
            } else {
                delete_post_meta($post_id, '_rankforge_schema_type');
            }
        }
    }

    /**
 * True when a schema node says nothing beyond its type: no property other
 * than `@context` and `@type` holds a value ('', null, false and are
 * not values). This is what the Schema Builder stores for a type without
 * a form, and what an FAQPage with no questions looks like.
 *
 * @param mixed $schema Decoded JSON-LD node, or whatever generate returned.
 */
    public static function is_bare_manual_schema($schema): bool {
        if (!is_array($schema)) {
            return true;
        }
        foreach ($schema as $key => $value) {
            if ($key === '@context' || $key === '@type') {
                continue;
            }
            if ($value !== '' && $value !== null && $value !== false && $value !== []) {
                return false;
            }
        }
        return true;
    }

    /**
 * The keys buildJsonLd of the Schema Builder writes, per @type
 * (class-seo-schema-builder.php). A JSON that has only these (and
 * `@context`, `@type`) came from the form.
 */
    const BUILDER_KEYS = [
        'Article'     => ['headline', 'description', 'image', 'author', 'datePublished', 'dateModified', 'publisher', 'articleSection', 'keywords', 'inLanguage'],
        'BlogPosting' => ['headline', 'description', 'image', 'author', 'datePublished', 'dateModified', 'publisher', 'articleSection', 'keywords', 'inLanguage'],
        'NewsArticle' => ['headline', 'description', 'image', 'author', 'datePublished', 'dateModified', 'publisher', 'articleSection', 'keywords', 'inLanguage'],
        'FAQPage'     => ['mainEntity'],
        'Product'     => ['name', 'description', 'brand', 'offers'],
        'HowTo'       => ['name', 'description', 'step'],
        'Recipe'      => ['name', 'description', 'image', 'author', 'datePublished', 'prepTime', 'cookTime', 'totalTime', 'nutrition', 'recipeInstructions'],
    ];

    /**
 * True when a decoded JSON-LD node is what the Schema Builder form writes:
 * the context the script sets, a single @type the form has a group for,
 * and no key the form does not write for that type. Anything else is
 * hand-made markup.
 *
 * @param mixed $schema
 */
    public static function is_builder_made_schema($schema): bool {
        if (!is_array($schema) || ($schema['@context'] ?? null) !== 'https://schema.org') {
            return false;
        }
        $type = $schema['@type'] ?? null;
        if (!is_string($type) || !isset(self::BUILDER_KEYS[$type])) {
            return false;
        }
        foreach (array_keys($schema) as $key) {
            if ($key === '@context' || $key === '@type') {
                continue;
            }
            if (!in_array($key, self::BUILDER_KEYS[$type], true)) {
                return false;
            }
        }
        return true;
    }

    /** Questions a page needs before its FAQPage is printed on its own (the automatic FAQ and a chosen FAQ with an empty form). */
    const MIN_FAQ_QUESTIONS = 2;

    /**
 * Whether what generate built for the type chosen in the Builder is worth
 * printing: it says something beyond its type, and it has what Google
 * requires of that type and the post can give. generate returns null for
 * most of these; two rules live here because they depend on the page.
 *
 * @param mixed $node What generate returned.
 * @param string $chosen_type The type from the Builder select.
 * @param string $auto_type The automatic type of the page.
 */
    private static function manual_node_is_printable($node, $chosen_type, $auto_type): bool {
        if (self::is_bare_manual_schema($node)) {
            return false;
        }
        // A Product with no price has no `offers`, which Google reports as an
        // error. (The Product of a page that is a product by itself stays as
        // it was: it is the automatic markup, not a choice.)
        if ($chosen_type === 'Product' && $chosen_type !== $auto_type && empty($node['offers'])) {
            return false;
        }
        // A chosen FAQ with an empty form follows the automatic rule, so it
        // takes the same number of questions.
        if ($chosen_type === 'FAQ' && count($node['mainEntity'] ?? []) < self::MIN_FAQ_QUESTIONS) {
            return false;
        }
        return true;
    }

    /**
 * What only the owner can have typed into the Recipe group of the form:
 * the form writes these keys from the fields and from nothing else (it
 * pre-fills the name, the author and the date, so those tell nothing).
 */
    const RECIPE_TYPED_KEYS = ['recipeInstructions', 'prepTime', 'cookTime', 'totalTime', 'nutrition'];

    /**
 * Whether a form-built node holds what the owner typed in, or is only what
 * the form pre-fills. For a HowTo and a Product that is the part Google
 * cannot do without (the steps, the price): a form without it is not
 * markup, and the chosen type is built from the post instead. A Recipe
 * has no such part (Google asks for a name and an image, which the form
 * pre-fills; it has no field for ingredients), so a Recipe form is the
 * owner's as soon as one of RECIPE_TYPED_KEYS holds a value: steps are not
 * required, times or calories alone are kept, not thrown away.
 *
 * @param array $schema A node for which is_builder_made_schema is true.
 */
    public static function has_builder_payload(array $schema): bool {
        switch ($schema['@type'] ?? '') {
            case 'HowTo':
                return !empty($schema['step']);
            case 'Product':
                return is_array($schema['offers'] ?? null) && ($schema['offers']['price'] ?? '') !== '';
            case 'Recipe':
                foreach (self::RECIPE_TYPED_KEYS as $key) {
                    if (!empty($schema[$key])) {
                        return true;
                    }
                }
                return false;
            default:
                return true;
        }
    }

    /** Same @type, or both in the Article family (Article, BlogPosting, NewsArticle). */
    private static function is_same_kind_of_node($a, $b): bool {
        $article_family = ['Article', 'BlogPosting', 'NewsArticle'];
        if (in_array($a, $article_family, true) && in_array($b, $article_family, true)) {
            return true;
        }
        return $a === $b;
    }

    public function generate($post_id, $type = 'Article') {
        $post = get_post($post_id);
        if (!$post) return null;

        $base = [
            '@context' => 'https://schema.org',
            'name' => $post->post_title,
            'url' => get_permalink($post_id),
            'datePublished' => get_the_date('c', $post),
            'dateModified' => get_the_modified_date('c', $post),
        ];

        switch ($type) {
            case 'Article':
            case 'BlogPosting':
            case 'NewsArticle':
                // expanded Article schema matching popular generators
                // (Yoast, RankMath). Publisher now includes logo ImageObject,
                // author gets URL, article adds wordCount + articleBody +
                // articleSection + keywords.
                $featured_img_id = get_post_thumbnail_id($post_id);
                $img_url = $featured_img_id ? wp_get_attachment_image_url($featured_img_id, 'full') : '';
                $img_node = null;
                if ($img_url) {
                    $meta = $featured_img_id ? wp_get_attachment_metadata($featured_img_id) : [];
                    $img_node = [
                        '@type'  => 'ImageObject',
                        'url'    => $img_url,
                        'width'  => isset($meta['width']) ? (int)$meta['width'] : null,
                        'height' => isset($meta['height']) ? (int)$meta['height'] : null,
                    ];
                    $img_node = array_filter($img_node, function ($v) { return $v !== null; });
                }

                $author_id = (int) $post->post_author;
                $author_node = [
                    '@type' => 'Person',
                    'name'  => get_the_author_meta('display_name', $author_id),
                ];
                $author_url = get_author_posts_url($author_id);
                if ($author_url) $author_node['url'] = $author_url;

                $text = wp_strip_all_tags(strip_shortcodes($post->post_content));
                $word_count = $text ? str_word_count($text) : 0;

                // Rank Forge primary category (from Yoast-style meta or
                // first category). Schema.org `articleSection` accepts string.
                $section = null;
                if (taxonomy_exists('category')) {
                    $cats = get_the_category($post_id);
                    if ($cats && !empty($cats[0]->name)) $section = $cats[0]->name;
                }
                $tags = wp_get_post_tags($post_id, ['fields' => 'names']);
                $keywords = $tags ? implode(', ', $tags) : null;

                $article = array_merge($base, [
                    '@type'            => $type,
                    'headline'         => mb_substr($post->post_title, 0, 110),
                    'description'      => get_post_meta($post_id, '_rankforge_meta_description', true) ?: $this->content_excerpt($post->post_content, 25),
                    'author'           => $author_node,
                    'publisher'        => $this->build_publisher_node(),
                    'image'            => $img_node ?: $img_url,
                    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => get_permalink($post_id)],
                    'wordCount'        => $word_count > 0 ? $word_count : null, // 0 words is no statement of length: the key is left out (array_filter below)
                    'inLanguage'       => get_bloginfo('language'),
                ]);
                if ($section)  $article['articleSection'] = $section;
                if ($keywords) $article['keywords']       = $keywords;
                return array_filter($article, function ($v) { return $v !== null && $v !== ''; });

            case 'Product':
                $featured = get_post_thumbnail_id($post_id);
                $img_url  = $featured ? wp_get_attachment_image_url($featured, 'full') : '';
                // read live WooCommerce data when available so the
                // markup reflects sale price, variable-product price, real
                // stock status and review ratings — not stale raw postmeta.
                $wc_product = function_exists('wc_get_product') ? wc_get_product($post_id) : null;
                if ($wc_product) {
                    $price        = $wc_product->get_price();
                    $sku          = $wc_product->get_sku();
                    $currency     = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : get_option('woocommerce_currency', 'USD');
                    $availability = 'https://schema.org/' . ($wc_product->is_in_stock() ? 'InStock' : 'OutOfStock');
                    $rating_val   = (float) $wc_product->get_average_rating();
                    $rating_count = (int) $wc_product->get_review_count();
                } else {
                    $price        = get_post_meta($post_id, '_price', true) ?: get_post_meta($post_id, '_regular_price', true);
                    $sku          = get_post_meta($post_id, '_sku', true);
                    $currency     = get_option('woocommerce_currency', 'USD');
                    $availability = 'https://schema.org/InStock';
                    $rating_val   = 0.0;
                    $rating_count = 0;
                }
                // The brand of the product, else the default brand of the
                // settings, else no `brand`: the name of the site is the
                // seller, not the brand of what it sells.
                $brand = RANKFORGE_Product_Schema::brand_name($post_id, $wc_product);
                $prod = array_merge($base, [
                    '@type'       => 'Product',
                    'description' => get_post_meta($post_id, '_rankforge_meta_description', true) ?: $this->content_excerpt($post->post_content, 25),
                    'image'       => $img_url ?: '',
                    'brand'       => $brand !== '' ? ['@type' => 'Brand', 'name' => $brand] : null,
                    'sku'         => $sku ?: null,
                    'offers'      => ($price !== '' && $price !== null) ? [
                        '@type'         => 'Offer',
                        'url'           => get_permalink($post_id),
                        'price'         => $price,
                        'priceCurrency' => $currency,
                        'availability'  => $availability,
                        'itemCondition' => 'https://schema.org/NewCondition',
                    ] : null,
                ]);
                // GTIN and MPN of the product; in the offer the date the price
                // holds until and, from the settings, shipping and returns.
                $prod = RANKFORGE_Product_Schema::extend($prod, $post_id, $wc_product);
                // Google needs aggregateRating to render review stars. Only emit
                // when at least one review exists (an empty/zero rating node is
                // an invalid-markup warning in Search Console).
                if ($rating_count > 0 && $rating_val > 0) {
                    $prod['aggregateRating'] = [
                        '@type'       => 'AggregateRating',
                        'ratingValue' => $rating_val,
                        'reviewCount' => $rating_count,
                    ];
                }
                return array_filter($prod, function ($v) { return $v !== null && $v !== ''; });

            case 'FAQ':
                // Only the headings that are questions, as the automatic FAQ
                // reads a page: a chosen FAQ with an empty form must not turn
                // every H2/H3 of the post ("Cut it", "Glue it") into a question.
                return $this->generate_faq($post_id, $post, true);

            case 'HowTo':
                $steps = $this->extract_howto_steps($post->post_content, $post);
                // Google's HowTo structured data requires `step`. Emitting an
                // empty step array is invalid markup that triggers Search
                // Console errors and won't render rich results. Author
                // selected HowTo but didn't write any [rankforge_step] blocks
                // or H2/H3 sections -> skip the schema entirely (caller drops
                // null cleanly). Article + BreadcrumbList still get emitted
                // by the surrounding flow only when the auto-detect path
                // runs; for manual HowTo we degrade to no schema rather
                // than ship a broken one.
                if (empty($steps)) {
                    return null;
                }
                $howto = array_merge($base, [
                    '@type'       => 'HowTo',
                    'description' => $this->content_excerpt($post->post_content, 50),
                    'step'        => $steps,
                    'image'       => get_the_post_thumbnail_url($post_id, 'full') ?: null,
                ]);
                return array_filter($howto, function ($v) { return $v !== null && $v !== ''; });

            case 'Recipe':
                // A recipe is its ingredients and its steps. With neither the
                // post has no recipe to describe (as a HowTo without steps).
                $ingredients  = get_post_meta($post_id, '_rankforge_recipe_ingredients', true);
                $recipe_steps = $this->extract_howto_steps($post->post_content, $post);
                if (empty($ingredients) && empty($recipe_steps)) {
                    return null;
                }
                return array_filter(array_merge($base, [
                    '@type'             => 'Recipe',
                    'description'       => $this->content_excerpt($post->post_content, 40),
                    'image'             => get_the_post_thumbnail_url($post_id, 'full') ?: null,
                    'author'            => ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)],
                    'recipeIngredient'  => $ingredients ?: null,
                    'recipeInstructions'=> $recipe_steps ?: null,
                    'recipeYield'       => get_post_meta($post_id, '_rankforge_recipe_yield', true) ?: null,
                    'totalTime'         => get_post_meta($post_id, '_rankforge_recipe_total_time', true) ?: null,
                    'nutrition'         => null,
                ]), function ($v) { return $v !== null && $v !== ''; });

            case 'Event':
                // Google requires the start date of an Event. The post holds
                // one only if something wrote `_rankforge_event_start` (nothing
                // in the plugin does), and an Event that does not say when it
                // is no Event: nothing is printed, and no date is made up.
                $event_start = get_post_meta($post_id, '_rankforge_event_start', true);
                if (!is_string($event_start) || trim($event_start) === '') {
                    return null;
                }
                $event = array_merge($base, [
                    '@type'       => 'Event',
                    'description' => $this->content_excerpt($post->post_content, 40),
                    'startDate'   => $event_start,
                    'endDate'     => get_post_meta($post_id, '_rankforge_event_end', true)   ?: null,
                    'image'       => get_the_post_thumbnail_url($post_id, 'full') ?: null,
                    'organizer'   => $this->build_publisher_node(),
                ]);
                // A Place with an empty name and address says nothing.
                $place_name    = get_post_meta($post_id, '_rankforge_event_location', true);
                $place_address = get_post_meta($post_id, '_rankforge_event_address', true);
                if ($place_name || $place_address) {
                    $event['location'] = array_filter(['@type' => 'Place', 'name' => $place_name ?: null, 'address' => $place_address ?: null], function ($v) { return $v !== null; });
                }
                return array_filter($event, function ($v) { return $v !== null && $v !== ''; });

            case 'Review':
                // The rating of a Review is the reviewer's, not ours. It comes
                // from `_rankforge_review_rating` (nothing in the plugin writes
                // it) and must sit on the scale printed next to it; without one
                // the page gets no Review rather than "5 out of 5" nobody gave.
                $rating = get_post_meta($post_id, '_rankforge_review_rating', true);
                if (!is_numeric($rating) || (float) $rating < 1 || (float) $rating > 5) {
                    return null;
                }
                return array_filter(array_merge($base, [
                    '@type'        => 'Review',
                    'reviewBody'   => $this->content_excerpt($post->post_content, 50),
                    'author'       => ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $post->post_author)],
                    'itemReviewed' => ['@type' => 'Thing', 'name' => get_post_meta($post_id, '_rankforge_review_item', true) ?: $post->post_title],
                    'reviewRating' => [
                        '@type'       => 'Rating',
                        'ratingValue' => (string) $rating,
                        'bestRating'  => '5',
                        'worstRating' => '1',
                    ],
                    'publisher'    => $this->build_publisher_node(),
                ]), function ($v) { return $v !== null && $v !== ''; });

            case 'VideoObject':
                // A VideoObject without the address of the video is not
                // markup Google can use. The video of a post is Video SEO's
                // to describe (its own, complete VideoObject): this one is
                // for a post that holds an address and Video SEO is not
                // printing (see output_schema).
                $video_content = get_post_meta($post_id, '_rankforge_video_url', true);
                $video_embed   = get_post_meta($post_id, '_rankforge_video_embed_url', true);
                if (!$video_content && !$video_embed) {
                    return null;
                }
                return array_filter(array_merge($base, [
                    '@type'        => 'VideoObject',
                    'description'  => $this->content_excerpt($post->post_content, 40),
                    'thumbnailUrl' => get_the_post_thumbnail_url($post_id, 'full') ?: null,
                    'uploadDate'   => get_the_date('c', $post),
                    'contentUrl'   => $video_content ?: null,
                    'embedUrl'     => $video_embed ?: null,
                    'duration'     => get_post_meta($post_id, '_rankforge_video_duration', true) ?: null,
                    'publisher'    => $this->build_publisher_node(),
                ]), function ($v) { return $v !== null && $v !== ''; });

            default:
                return array_merge($base, ['@type' => 'WebPage']);
        }
    }

    /**
 * Publisher/Organization node with logo ImageObject — used by
 * Article, Review, Event and others. Logo falls back through custom
 * logo → site icon so Schema stays valid even without explicit setup.
 */
    private function build_publisher_node(): array {
        $node = [
            '@type' => 'Organization',
            'name'  => get_bloginfo('name'),
            'url'   => home_url('/'),
        ];
        $logo_id = (int) get_theme_mod('custom_logo');
        $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : '';
        if (!$logo_url) {
            $icon_id = (int) get_option('site_icon');
            $logo_url = $icon_id ? wp_get_attachment_image_url($icon_id, 'full') : '';
        }
        if ($logo_url) {
            $logo_meta = $logo_id ? wp_get_attachment_metadata($logo_id) : [];
            $node['logo'] = array_filter([
                '@type'  => 'ImageObject',
                'url'    => $logo_url,
                'width'  => isset($logo_meta['width'])  ? (int)$logo_meta['width']  : null,
                'height' => isset($logo_meta['height']) ? (int)$logo_meta['height'] : null,
            ], function ($v) { return $v !== null; });
        }
        return $node;
    }

    /**
 * Extract HowTo / Recipe steps from post content. Priority:
 * 1. Explicit [rankforge_step title="…"] shortcodes
 * 2. H2/H3 headings as step names (fallback)
 *
 * Review-2 N1 (2026-04-28): heading fallback now filters out question-form
 * headings (ending in `?` / `？` or starting with question-words like
 * "how/what/why/when/where/who/which"). Author selected HowTo as the
 * schema type but actually wrote FAQ-style content → emitting questions
 * as step names produces invalid HowTo (Google Search Console flags
 * steps that aren't imperative). Better to return and let the
 * caller skip the schema (existing fc60364 fall-through handles that).
 */
    /**
 * Round 3 (2026-04-28): public wrapper so the metabox can preview the
 * extracted steps in the Schema Builder before save. Runs the same
 * extraction logic used at frontend render time, including the
 * round 2 question-form filter — what the author sees here is what
 * Google will see.
 */
    public function preview_howto_steps(string $html): array {
        return $this->extract_howto_steps($html);
    }

    /**
 * @param string $html The post content.
 * @param WP_Post|null $post When given (markup being built for this post), the text of a step is read as the
 * visitor reads it, shortcodes rendered. Without it (the analyser's preview, which
 * only counts and names steps) nothing is rendered: no shortcode runs during analysis.
 */
    private function extract_howto_steps(string $html, $post = null): array {
        $steps = [];
        if (preg_match_all('/\[rankforge_step[^\]]*title=["\']([^"\']+)["\'][^\]]*\](.*?)\[\/rankforge_step\]/is', $html, $m)) {
            foreach ($m[1] as $idx => $title) {
                $steps[] = [
                    '@type' => 'HowToStep',
                    'name'  => $title,
                    'text'  => $post === null ? wp_strip_all_tags($m[2][$idx]) : $this->visible_text($m[2][$idx], $post),
                ];
            }
        }
        if (!$steps && preg_match_all('/<h([23])[^>]*>(.*?)<\/h\1>/is', $html, $hm)) {
            foreach ($hm[2] as $name) {
                $clean = trim($post === null ? wp_strip_all_tags($name) : $this->visible_text($name, $post));
                if ($clean === '' || $this->looks_like_question($clean)) {
                    continue;
                }
                $steps[] = ['@type' => 'HowToStep', 'name' => $clean];
            }
        }
        return $steps;
    }

    /**
 * Review-2 N1 helper. True when a heading looks like a question rather than
 * an imperative step (e.g. "How do I X?", "What is Y?"). Used by
 * extract_howto_steps to avoid building invalid HowTo schema from
 * FAQ-style content. ASCII `?` and full-width `？` both count, plus
 * the common English question-word prefixes.
 */
    private function looks_like_question(string $text): bool {
        $trim = rtrim($text, " \t\n\r\0\x0B.!");
        if ($trim === '') return false;
        $last = mb_substr($trim, -1);
        if ($last === '?' || $last === "\xEF\xBC\x9F") { // `？` U+FF1F
            return true;
        }
        $first = mb_strtolower(strtok($trim, " \t\n\r\0\x0B"));
        $question_words = ['how', 'what', 'why', 'when', 'where', 'who', 'which', 'whose', 'whom'];
        return in_array($first, $question_words, true);
    }

    /**
 * Review-2 N1 helper. wp_trim_words pipes content through wp_strip_all_tags
 * which collapses block-level boundaries with no separator → "How do I
 * prep?Wash them.180C." Used in HowTo / Recipe `description`. We
 * normalize block tags to spaces first so words stay separated.
 */
    private function content_excerpt(string $html, int $words): string {
        // Shortcodes come out first (taken out, not run): a post that opens with [rankforge_breadcrumbs] is not
        // described by that tag. Their attributes may hold ">" so they go before the tags are looked at.
        return wp_trim_words($this->space_blocks(strip_shortcodes($html)), $words);
    }

    /**
 * Block-level tags (opening and closing) and line breaks become a space, so the words either side of them stay
 * apart once the tags come off: "<li>Alpha</li><li>Beta</li>" reads "Alpha Beta", not "AlphaBeta". Inline tags
 * (strong, em, a, span) are left alone: "<strong>$59</strong>/year" is one piece to the visitor.
 */
    private function space_blocks(string $html): string {
        $html = preg_replace('/<\/?(?:p|h[1-6]|ul|ol|li|dl|dt|dd|div|section|article|aside|header|footer|nav|main|blockquote|pre|figure|figcaption|form|fieldset|legend|label|button|select|option|textarea|table|thead|tbody|tfoot|caption|tr|td|th|hr)\b[^>]*>/i', ' ', $html);
        return preg_replace('/<br\s*\/?>/i', ' ', $html);
    }

    /** How many words of the answer to the last question of a post go into the markup (see visible_text). */
    private const LAST_ANSWER_WORDS = 150;

    /**
 * The part of a fragment before its first form, aside, navigation, footer, frame or control. For text with no
 * heading after it to end it: the answer to the last question runs to the end of the post and would take in
 * whatever sits below the FAQ, a signup form or share buttons among it.
 */
    private function before_controls(string $html): string {
        if (preg_match('/<(?:form|aside|nav|footer|iframe|input|select|textarea|button)\b/i', $html, $found, PREG_OFFSET_CAPTURE)) {
            return substr($html, 0, $found[0][1]);
        }
        return $html;
    }

    /**
 * A fragment of the post as the visitor reads it: shortcodes rendered, then the tags taken off.
 *
 * For text the markup repeats word for word (FAQ question and answer, HowTo and Recipe step text): Google
 * wants it to match the visible page, and a raw "[forge_price ...]" is not what anybody sees. Hand it a
 * fragment, never the whole post_content: rendering runs the shortcodes in whatever it is given.
 *
 * A site that does not want shortcodes run for the sake of markup (a heavy one, one that counts something) turns
 * that off with the rankforge_schema_render_shortcodes filter: the text then goes in with the shortcodes
 * stripped, the way WordPress takes them out of an excerpt. Words that sat in different block tags stay apart.
 *
 * @param string $fragment HTML of one question, answer or step.
 * @param WP_Post $post The post the fragment belongs to.
 * @param bool $open_ended True for text no heading ends (the answer to the last question): it stops at
 * the first form or the like and keeps its first LAST_ANSWER_WORDS words only.
 * @return string
 */
    private function visible_text($fragment, $post, $open_ended = false) {
        $fragment = (string) $fragment;
        if (strpos($fragment, '[') !== false) {
            $fragment = apply_filters('rankforge_schema_render_shortcodes', true, $post)
                ? $this->render_shortcodes($fragment, $post)
                : strip_shortcodes($fragment);
        }
        if ($open_ended) {
            $fragment = $this->before_controls($fragment);
        }
        $text = wp_strip_all_tags($this->space_blocks($fragment), true);
        return $open_ended ? wp_trim_words($text, self::LAST_ANSWER_WORDS, '') : $text;
    }

    /**
 * do_shortcode as the post the fragment belongs to. The markup is also built outside the page itself (REST
 * preview, the cached fallback) where the global post is another one or none, and a shortcode that reads the global
 * post (get_the_ID, get_post, the_title) would answer for the wrong one. Only that global is swapped:
 * is_singular and get_queried_object_id read the query of the request, so they keep describing the request
 * and not this post.
 *
 * On the page this runs inside wp_head, so nothing a shortcode does may leave the call. What it echoes is thrown
 * away (only what it returns is the text), a buffer it leaves open is closed, the global post is put back
 * afterwards whatever the shortcode did to it (on the page itself too, where nothing is swapped), and an
 * exception of its own does not take the page down: that fragment goes in with its shortcodes stripped, the way
 * WordPress strips them from an excerpt, and the action rankforge_schema_shortcode_failed tells the site, once
 * the call is over (see shortcode_failed).
 */
    private function render_shortcodes($fragment, $post) {
        $had      = array_key_exists('post', $GLOBALS);
        $previous = $had ? $GLOBALS['post'] : null;
        $level    = ob_get_level();
        $swap     = is_object($post) && isset($post->ID)
            && !(is_object($previous) && isset($previous->ID) && (int) $previous->ID === (int) $post->ID);

        if ($swap) {
            $GLOBALS['post'] = $post;
        }
        $failure = null;
        // wporg-advisory-ok: the buffer only swallows what a shortcode prints and the finally below closes it.
        ob_start();
        try {
            $rendered = do_shortcode($fragment);
        } catch (\Throwable $e) {
            $failure  = $e;
            $rendered = strip_shortcodes($fragment);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            if ($had) {
                $GLOBALS['post'] = $previous;
            } else {
                unset($GLOBALS['post']);
            }
        }
        if (null !== $failure) {
            $this->shortcode_failed($failure, $post, $fragment);
        }
        return $rendered;
    }

    /**
 * Tells the site that a shortcode threw while the markup was built. Called once render_shortcodes is over: the
 * global post is back and the buffers are closed. The fragment went in without its shortcodes and nothing is
 * written to any log (a line in debug.log at every showing of a page would be noise), so a site that wants to know
 * hangs its own log on this action:
 *
 * add_action( 'rankforge_schema_shortcode_failed', function ( $e, $post, $fragment ) { ... }, 10, 3 );
 *
 * This too runs inside wp_head on the page, so a handler gets the same treatment as the shortcode did: what it
 * prints is thrown away, a buffer it leaves open is closed, and what it throws (an Error as well) goes no further.
 *
 * Action `rankforge_schema_shortcode_failed`:
 *
 * @param \Throwable $e What the shortcode threw.
 * @param WP_Post $post The post the fragment belongs to.
 * @param string $fragment HTML of the question, answer or step as it was handed to do_shortcode, shortcodes
 * still in it.
 */
    private function shortcode_failed($e, $post, $fragment) {
        $level = ob_get_level();
        // wporg-advisory-ok: the buffer only swallows what a handler prints and the finally below closes it.
        ob_start();
        try {
            do_action('rankforge_schema_shortcode_failed', $e, $post, $fragment);
        } catch (\Throwable $handler) {
            // A site's own code on a page that is being built: what it throws costs the page nothing.
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
 * @param int $post_id
 * @param WP_Post $post
 * @param bool $only_questions When true, only headings whose plain
 * text ends with `?` (or `？` full-width)
 * are treated as questions. Used by the
 * automatic detector and by a chosen "FAQ"
 * type (generate), so a regular article
 * with H2 sections doesn't get falsely
 * stamped as a FAQPage. When `false`
 * (the AI fallback's secondary detection),
 * every heading + paragraph pair is
 * treated as Q/A.
 */
    private function generate_faq($post_id, $post, $only_questions = false) {
        // Parse H2/H3 + following paragraph as Q&A pairs
        $content = $post->post_content;
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>\s*(.*?)(?=<h[23]|$)/is', $content, $matches);

        $items = [];
        if (!empty($matches[1])) {
            $last = count($matches[1]) - 1; // no heading ends the answer to this one: it runs to the end of the post
            foreach ($matches[1] as $i => $question) {
                // FAQ markup has to say what the page says, so each fragment is read the way the
                // visitor reads it (shortcodes rendered, then tags removed). Only the question and
                // the answer of an item are rendered, never the whole post_content, and the answer
                // of a heading the automatic path skips is not rendered at all.
                $question_text = trim($this->visible_text($question, $post));
                if ($only_questions) {
                    $last_char = mb_substr($question_text, -1);
                    if ($last_char !== '?' && $last_char !== '？') continue;
                }
                $answer = isset($matches[2][$i]) ? $this->visible_text($matches[2][$i], $post, $i === $last) : '';
                if ($answer && $question_text !== '') {
                    $items[] = [
                        '@type' => 'Question',
                        'name' => $question_text,
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim($answer)],
                    ];
                }
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $items,
        ];
    }

    /**
 * `woocommerce_structured_data_breadcrumblist`: an empty array (WooCommerce adds nothing for a value without a valid
 * @type, as for its Product node above) when Rank prints its own BreadcrumbList on this request, Woo's own markup
 * when Rank has no trail here. Decided by the same builder that prints ours, so the two cannot drift apart, and not
 * by whether our script ran yet: the theme may print its breadcrumbs before or after wp_head.
 *
 * @internal Hook callback.
 * @param mixed $markup
 * @return mixed
 */
    public function drop_woo_breadcrumblist($markup) {
        return $this->generate_breadcrumbs() ? [] : $markup;
    }

    private function generate_breadcrumbs() {
        // delegate to the Breadcrumbs engine so JSON-LD matches the
        // visual output byte-for-byte. Emitted regardless of the `enabled`
        // visual toggle — that's the "silent action" requirement.
        if (is_front_page()) return null;

        if (class_exists('RANKFORGE_Breadcrumbs')) {
            $trail = RANKFORGE_Breadcrumbs::instance()->trail();
            if (count($trail) < 2) return null;

            $items = [];
            foreach ($trail as $i => $crumb) {
                $entry = [
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'name'     => $crumb['name'],
                ];
                if (!empty($crumb['url'])) $entry['item'] = $crumb['url'];
                $items[] = $entry;
            }
            return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }

        // Legacy minimal fallback (should not hit in normal runtime).
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => get_bloginfo('name'), 'item' => home_url('/')]];
        if (is_singular()) {
            $post = get_queried_object();
            $items[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $post->post_title, 'item' => get_permalink($post)];
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    private function generate_organization() {
        // Drop empty values so we never ship a hollow property like
        // "description":"" when the site tagline is unset — an empty schema
        // field reads as low-quality to validators and AI knowledge-graph
        // parsers, and on the landings it produced a redundant Organization
        // node alongside the SoftwareApplication publisher.
        return array_filter([
            '@context'    => 'https://schema.org',
            '@type'       => 'Organization',
            'name'        => get_bloginfo('name'),
            'url'         => home_url('/'),
            'description' => get_bloginfo('description'),
        ], static function ($v) {
            return $v !== '' && $v !== null && $v !== false;
        });
    }

    public function auto_detect_type($post_id) {
        $post_type = get_post_type($post_id);
        if ($post_type === 'product') return 'Product';
        if ($post_type === 'post') return 'Article';
        return 'WebPage';
    }

    public static function get_available_types() {
        return ['Article', 'BlogPosting', 'Product', 'FAQ', 'HowTo', 'Recipe', 'Event', 'Review', 'WebPage', 'VideoObject'];
    }

    /**
 * AI-powered schema detection and JSON-LD generation.
 *
 * Sends post content to AI to detect applicable schema types
 * and generate valid JSON-LD markup. Results are cached in post_meta.
 *
 * @param int $post_id The post ID to analyze.
 * @param bool $force Force re-detection, ignoring cache.
 * @return array|null Array with 'detected_types' and 'json_ld', or null on failure.
 */
    public function ai_detect_and_generate( $post_id, $force = false ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return null;
        }

        // Check cache first (unless forced)
        if ( ! $force ) {
            $cached = get_post_meta( $post_id, '_rankforge_ai_schema', true );
            if ( ! empty( $cached ) && is_array( $cached ) && ! empty( $cached['detected_types'] ) ) {
                return $cached;
            }
        }

        // Check if AI is available. RANKFORGE_AI_Client lives in the Pro
        // add-on (post-split) — fall back to the deterministic schema
        // builder when Pro is not installed.
        if ( ! class_exists( 'RANKFORGE_AI_Client' ) ) {
            return $this->fallback_detect_and_generate( $post_id, $post );
        }
        $ai = RANKFORGE_AI_Client::instance();
        if ( ! $ai->is_configured() ) {
            return $this->fallback_detect_and_generate( $post_id, $post );
        }

        // Prepare content for AI
        $content = wp_strip_all_tags( $post->post_content );
        $content = mb_substr( $content, 0, 3000 );
        $post_title = get_the_title( $post_id );
        $post_url = get_permalink( $post_id );
        $post_type = get_post_type( $post_id );
        $author_name = get_the_author_meta( 'display_name', $post->post_author );
        $date_published = get_the_date( 'c', $post );
        $date_modified = get_the_modified_date( 'c', $post );
        $image_url = get_the_post_thumbnail_url( $post_id, 'full' ) ?: '';
        $site_name = get_bloginfo( 'name' );

        $system = 'You are a Schema.org and structured data expert. Analyze the provided content and generate valid JSON-LD schema markup.

RULES:
- Detect which schema types apply: Article, FAQ, Product, HowTo, Recipe, Event, Review, BlogPosting
- A post can have MULTIPLE types (e.g., Article + FAQ if it has Q&A sections)
- Extract REAL data from the content — never use placeholders
- Follow schema.org specifications exactly
- Include @context, @type, and all required properties for each type
- For FAQ: extract actual questions and answers from the content
- For HowTo: extract actual steps from the content
- For Recipe: extract ingredients, instructions, prep/cook time if present
- For Event: extract event name, date, location if present
- For Review: extract reviewed item, rating, author if present

Return a JSON object with this exact structure:
{
  "detected_types": ["Article", "FAQ"],
  "json_ld": [
    {
      "@context": "https://schema.org",
      "@type": "Article",
      ...all required properties...
    },
    {
      "@context": "https://schema.org",
      "@type": "FAQPage",
      ...all required properties...
    }
  ]
}

Return ONLY the JSON object. No explanations.';

        $user = "Post title: {$post_title}
Post URL: {$post_url}
Post type: {$post_type}
Author: {$author_name}
Published: {$date_published}
Modified: {$date_modified}
Image: {$image_url}
Site name: {$site_name}

Content:
{$content}

Analyze this content and generate JSON-LD schema markup:";

        $result = $ai->call_public( $system, $user );

        // If AI call failed, fall back to existing logic
        if ( is_wp_error( $result ) ) {
            return $this->fallback_detect_and_generate( $post_id, $post );
        }

        // Parse AI response
        $data = json_decode( $result, true );
        if ( ! is_array( $data ) || ! isset( $data['detected_types'] ) ) {
            // Try extracting JSON from response
            if ( preg_match( '/\{[\s\S]*\}/', $result, $m ) ) {
                $data = json_decode( $m[0], true );
            }
        }

        // Validate parsed data
        if ( ! is_array( $data ) || empty( $data['detected_types'] ) || empty( $data['json_ld'] ) ) {
            return $this->fallback_detect_and_generate( $post_id, $post );
        }

        // Ensure json_ld is an array of schema objects
        if ( ! is_array( $data['json_ld'] ) ) {
            return $this->fallback_detect_and_generate( $post_id, $post );
        }

        // Normalize: if json_ld is a single object (has @type), wrap it
        if ( isset( $data['json_ld']['@type'] ) ) {
            $data['json_ld'] = [ $data['json_ld'] ];
        }

        // Validate each JSON-LD block has @context and @type
        foreach ( $data['json_ld'] as &$block ) {
            if ( ! isset( $block['@context'] ) ) {
                $block['@context'] = 'https://schema.org';
            }
            if ( ! isset( $block['@type'] ) ) {
                continue;
            }
        }
        unset( $block );

        $schema_data = [
            'detected_types' => array_values( $data['detected_types'] ),
            'json_ld'        => array_values( $data['json_ld'] ),
            'generated_at'   => current_time( 'mysql' ),
            'source'         => 'ai',
        ];

        // Cache in post_meta
        update_post_meta( $post_id, '_rankforge_ai_schema', $schema_data );

        return $schema_data;
    }

    /**
 * Fallback schema detection using existing auto_detect_type and FAQ parsing.
 *
 * Used when AI is not configured or returns an error.
 *
 * @param int $post_id The post ID.
 * @param WP_Post $post The post object.
 * @return array|null
 */
    private function fallback_detect_and_generate( $post_id, $post ) {
        $type = $this->auto_detect_type( $post_id );
        $schema = $this->generate( $post_id, $type );

        if ( ! $schema ) {
            return null;
        }

        $detected_types = [ $type ];
        $json_ld = [ $schema ];

        // Also check for FAQ content via H2/H3 parsing
        if ( $type !== 'FAQ' ) {
            $faq = $this->generate_faq( $post_id, $post );
            if ( ! empty( $faq['mainEntity'] ) ) {
                $detected_types[] = 'FAQ';
                $json_ld[] = $faq;
            }
        }

        $schema_data = [
            'detected_types' => $detected_types,
            'json_ld'        => $json_ld,
            'generated_at'   => current_time( 'mysql' ),
            'source'         => 'fallback',
        ];

        // Cache fallback result too
        update_post_meta( $post_id, '_rankforge_ai_schema', $schema_data );

        return $schema_data;
    }

    /**
 * Invalidate AI schema cache when post content changes.
 *
 * Hooked to save_post action.
 *
 * @param int $post_id The post ID.
 */
    public function invalidate_ai_schema_cache( $post_id ) {
        // Skip autosaves and revisions
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        delete_post_meta( $post_id, '_rankforge_ai_schema' );
    }
}
