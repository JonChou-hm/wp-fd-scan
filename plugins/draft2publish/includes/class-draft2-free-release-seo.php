<?php
/**
 * SEO helpers for Draft2Publish Free 1.0.10.
 *
 * This class has no hooks and is not loaded by the plugin until an integration
 * explicitly requires it.
 */
class Draft2_Free_Release_SEO {

    /** Return the active SEO plugin only when its runtime marker is present. */
    public static function detect_seo_plugin() {
        $yoast = defined('WPSEO_VERSION');
        $rank_math = defined('RANK_MATH_VERSION') || class_exists('RankMath\\Helper');
        if ($yoast && $rank_math) {
            return 'multiple';
        }
        if ($rank_math) {
            return 'rank_math';
        }
        if ($yoast) {
            return 'yoast';
        }
        return 'none';
    }

    /**
     * Derive deterministic fields from the final checked article.
     * An approved keyword is retained only when its words occur in the checked
     * title or body; otherwise a short phrase is taken from the checked title.
     */
    public static function derive_fields($article_title, $article_content, $approved_keyword = '') {
        $title = self::plain_text($article_title);
        $body = self::plain_text($article_content);
        $keyword = self::plain_text($approved_keyword);
        $haystack = self::normalize_for_match($title . ' ' . $body);
        if ($keyword === '' || !self::contains_phrase($haystack, self::normalize_for_match($keyword))) {
            $keyword = self::title_phrase($title);
        }
        if ($keyword === '') {
            $keyword = self::title_phrase($body);
        }
        return array(
            'title' => self::truncate($title, 70),
            'slug' => self::slug($title),
            'focus_keyword' => self::truncate($keyword, 80),
        );
    }

    /**
     * Return canonical D2P SEO metadata and, when unambiguous, one plugin map.
     * `slug` is returned separately because WordPress stores it as post_name.
     */
    public static function map_metadata($fields, $plugin = null) {
        $plugin = $plugin === null ? self::detect_seo_plugin() : $plugin;
        $title = self::plain_text($fields['title'] ?? '');
        $keyword = self::plain_text($fields['focus_keyword'] ?? '');
        $description = self::plain_text($fields['meta_description'] ?? '');
        $slug = self::slug($fields['slug'] ?? $title);
        $meta = array(
            '_draft2_seo_title' => $title,
            '_draft2_focus_keyword' => $keyword,
            '_draft2_seo_slug' => $slug,
        );
        if ($description !== '') {
            $meta['_draft2_meta_description'] = $description;
            // Keep the pre-1.0.10 description behavior for either SEO plugin.
            $meta['_yoast_wpseo_metadesc'] = $description;
            $meta['rank_math_description'] = $description;
        }
        if ($plugin === 'yoast' || $plugin === 'multiple') {
            $meta['_yoast_wpseo_title'] = $title;
            $meta['_yoast_wpseo_focuskw'] = $keyword;
        }
        if ($plugin === 'rank_math' || $plugin === 'multiple') {
            $meta['rank_math_title'] = $title;
            $meta['rank_math_focus_keyword'] = $keyword;
        }
        return array('slug' => $slug, 'meta' => $meta);
    }

    /**
     * Build FAQPage JSON-LD from the final visible FAQ section in article HTML.
     * Any active SEO plugin suppresses this standalone graph to avoid duplicate
     * schema output; existing FAQPage markup also suppresses a second graph.
     */
    public static function build_faq_jsonld($final_content, $enabled, $seo_plugin = null) {
        if (!$enabled) {
            return '';
        }
        $seo_plugin = $seo_plugin === null ? self::detect_seo_plugin() : $seo_plugin;
        if ($seo_plugin !== 'none' || preg_match('/\bFAQPage\b/i', (string) $final_content)) {
            return '';
        }
        $items = self::extract_visible_faq_pairs($final_content);
        if (!$items) {
            return '';
        }
        $entities = array();
        foreach ($items as $item) {
            $entities[] = array(
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => array('@type' => 'Answer', 'text' => $item['answer']),
            );
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $json = function_exists('wp_json_encode')
            ? wp_json_encode(array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities), $flags)
            : json_encode(array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities), $flags);
        if (!is_string($json) || $json === '') {
            return '';
        }
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /** Gate schema generation on a successful final fact-check. */
    public static function build_approved_faq_jsonld($final_content, $enabled, $factcheck_approved, $seo_plugin = null) {
        if (!$factcheck_approved) {
            return '';
        }
        return self::build_faq_jsonld($final_content, $enabled, $seo_plugin);
    }

    /** Extract Q/A pairs only from the visible FAQ heading through its section. */
    public static function extract_visible_faq_pairs($content) {
        $content = (string) $content;
        if (!preg_match('/<h([23])\b[^>]*>\s*(?:Frequently\s+Asked\s+Questions|FAQs?)\s*<\/h\1>/is', $content, $heading, PREG_OFFSET_CAPTURE)) {
            return array();
        }
        $section_start = $heading[0][1] + strlen($heading[0][0]);
        $section = substr($content, $section_start);
        $next_heading = $heading[1][0] === '2' ? '/<h2\b/i' : '/<h[23]\b/i';
        if (preg_match($next_heading, $section, $boundary, PREG_OFFSET_CAPTURE)) {
            $section = substr($section, 0, $boundary[0][1]);
        }
        $block_gap = '(?:\s|<!--[\s\S]*?-->)*';
        preg_match_all('/<h[34]\b[^>]*>(.*?)<\/h[34]>' . $block_gap . '<(?:p|div)\b[^>]*>(.*?)<\/(?:p|div)>/is', $section, $matches, PREG_SET_ORDER);
        $items = array();
        foreach ($matches as $match) {
            $question = self::plain_text($match[1]);
            $answer = self::plain_text($match[2]);
            if ($question !== '' && $answer !== '') {
                $items[] = array('question' => $question, 'answer' => $answer);
            }
            if (count($items) >= 4) {
                break;
            }
        }
        return $items;
    }

    private static function plain_text($value) {
        $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim($value);
        return function_exists('sanitize_text_field') ? sanitize_text_field($value) : $value;
    }

    private static function normalize_for_match($value) {
        $value = function_exists('remove_accents') ? remove_accents($value) : $value;
        return strtolower(trim(preg_replace('/[^\pL\pN]+/u', ' ', $value)));
    }

    private static function contains_phrase($haystack, $needle) {
        return $needle !== '' && preg_match('/(?:^|\s)' . preg_quote($needle, '/') . '(?:$|\s)/u', $haystack) === 1;
    }

    private static function title_phrase($text) {
        $words = preg_split('/\s+/u', self::plain_text($text), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_slice($words, 0, 6);
        return implode(' ', $words);
    }

    private static function truncate($text, $max) {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max, 'UTF-8');
        }
        return substr($text, 0, $max);
    }

    private static function slug($text) {
        $text = self::plain_text($text);
        if (function_exists('sanitize_title')) {
            return sanitize_title($text);
        }
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
