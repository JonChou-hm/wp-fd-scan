<?php
/**
 * Page type for the content analysis.
 *
 * Decides which tasks a page gets in the Content tab. It never changes the
 * score: the analyzer scores every page the same way, the page type only picks
 * which failing checks become a task and in which layer.
 *
 * Order (bouwplan 4.2): front page, then the type chosen in the Schema tab, then
 * the detected type when the detector is sure enough, then the post type.
 *
 * @package TamRank
 * @subpackage Content
 * @since 1.3.12
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Content_Page_Type {

    /**
     * Lowest detector confidence that may set the page type.
     *
     * Below this the detector is mostly guessing from the slug or the title, so
     * the post type decides. Filter: tamrank_content_page_type_min_confidence.
     */
    const MIN_CONFIDENCE = 0.7;

    /**
     * The seven page types, in display order.
     *
     * @return string[]
     */
    public static function types() {
        return array('artikel', 'pagina', 'product', 'overzicht', 'home', 'over', 'contact');
    }

    /**
     * Resolve the page type of a post.
     *
     * Read-only: reads post meta and options, writes nothing. A post that is not
     * saved yet (or post_id 0) falls through to the post type.
     *
     * @param int $post_id Post ID.
     * @return array {type, source, confidence, label, read_as}
     */
    public static function resolve($post_id) {
        $post_id = absint($post_id);
        $post = $post_id ? get_post($post_id) : null;

        if ($post && 'page' === $post->post_type && (int) get_option('page_on_front') === $post_id && 'page' === get_option('show_on_front')) {
            return self::result('home', 'front_page', 1.0);
        }

        if ($post) {
            // Same precedence as TAMRANK_Schema_Storage::krijg_effectief_schema(),
            // read directly because that method also cleans up meta.
            $bron = get_post_meta($post_id, 'tamrank_schema_bron', true);
            $manual_active = get_post_meta($post_id, '_tamrank_schema_manual_active', true);
            if ('automatisch' !== $bron && ('1' === $manual_active || 'handmatig' === $bron)) {
                $manual = get_post_meta($post_id, '_tamrank_schema_manual_type', true);
                if (is_string($manual) && '' !== $manual) {
                    return self::result(self::from_schema($manual), 'manual', 1.0);
                }
            }

            $auto = get_post_meta($post_id, '_tamrank_schema_auto_type', true);
            $confidence = (float) get_post_meta($post_id, '_tamrank_schema_auto_confidence', true);
            if (is_string($auto) && '' !== $auto && $confidence >= self::min_confidence()) {
                return self::result(self::from_schema($auto), 'auto', $confidence);
            }
        }

        $post_type = $post ? $post->post_type : 'page';
        if ('post' === $post_type) {
            $type = 'artikel';
        } elseif ('product' === $post_type) {
            $type = 'product';
        } else {
            $type = 'pagina';
        }
        return self::result($type, 'post_type', 0.0);
    }

    /**
     * The confidence threshold, after the filter.
     *
     * @return float
     */
    public static function min_confidence() {
        return (float) apply_filters('tamrank_content_page_type_min_confidence', self::MIN_CONFIDENCE);
    }

    /**
     * Map a schema.org type to a page type (triagevoorstel v5).
     *
     * @param string $schema_type Schema type, e.g. AboutPage.
     * @return string
     */
    public static function from_schema($schema_type) {
        switch ($schema_type) {
            case 'AboutPage':
                return 'over';
            case 'ContactPage':
                return 'contact';
            case 'CollectionPage':
                return 'overzicht';
            case 'Product':
            case 'SoftwareApplication':
                return 'product';
            case 'BlogPosting':
            case 'NewsArticle':
            case 'Article':
            case 'Recipe':
                return 'artikel';
            default:
                return 'pagina';
        }
    }

    /**
     * Short label for a page type, e.g. "article".
     *
     * @param string $type Page type.
     * @return string
     */
    public static function label($type) {
        $labels = array(
            'artikel'   => tamrank__('ct8_pt_artikel', 'article'),
            'pagina'    => tamrank__('ct8_pt_pagina', 'page'),
            'product'   => tamrank__('ct8_pt_product', 'product page'),
            'overzicht' => tamrank__('ct8_pt_overzicht', 'overview page'),
            'home'      => tamrank__('ct8_pt_home', 'your homepage'),
            'over'      => tamrank__('ct8_pt_over', 'about page'),
            'contact'   => tamrank__('ct8_pt_contact', 'contact page'),
        );
        return isset($labels[$type]) ? $labels[$type] : $labels['pagina'];
    }

    /**
     * The meta line phrase, e.g. "Read as an article".
     *
     * One string per type, so every language can pick its own article.
     *
     * @param string $type Page type.
     * @return string
     */
    public static function read_as($type) {
        $phrases = array(
            'artikel'   => tamrank__('ct8_pt_read_artikel', 'Read as an article'),
            'pagina'    => tamrank__('ct8_pt_read_pagina', 'Read as a page'),
            'product'   => tamrank__('ct8_pt_read_product', 'Read as a product page'),
            'overzicht' => tamrank__('ct8_pt_read_overzicht', 'Read as an overview page'),
            'home'      => tamrank__('ct8_pt_read_home', 'Read as your homepage'),
            'over'      => tamrank__('ct8_pt_read_over', 'Read as an about page'),
            'contact'   => tamrank__('ct8_pt_read_contact', 'Read as a contact page'),
        );
        return isset($phrases[$type]) ? $phrases[$type] : $phrases['pagina'];
    }

    /**
     * @param string $type       Page type.
     * @param string $source     front_page, manual, auto or post_type.
     * @param float  $confidence 0 for post_type, 1 for front_page and manual.
     * @return array
     */
    private static function result($type, $source, $confidence) {
        return array(
            'type'       => $type,
            'source'     => $source,
            'confidence' => round((float) $confidence, 2),
            'label'      => self::label($type),
            'read_as'    => self::read_as($type),
        );
    }
}
