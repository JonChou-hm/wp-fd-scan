<?php
namespace SentientAi;

defined('ABSPATH') || exit;

/**
 * Key-free answers from the site's own content.
 *
 * Builds FAQ entries from published pages, posts and products, and matches a
 * visitor question against the FAQ entries on the server. Nothing here calls an
 * outside service.
 */
class Site_Brain {

    const FAQ_POST_TYPE   = 'sentient_ai_faq';
    const META_KEYWORDS   = '_sentient_ai_faq_keywords';
    const META_IMPORTED   = '_sentient_ai_imported_from';
    const IMPORT_LIMIT    = 30;

    /**
     * Option names that hold a provider key.
     */
    private static function key_options() {
        return [
            'sentient_ai_assistant_api_key',
            'sentient_ai_claude_api_key',
            'sentient_ai_gemini_api_key',
            'sentient_ai_openrouter_api_key',
            'sentient_ai_huggingface_api_key',
        ];
    }

    /**
     * True when any AI provider key is saved. With no key the plugin makes no
     * calls to an AI provider.
     */
    public static function has_any_ai_key() {
        foreach (self::key_options() as $option) {
            if (!empty(get_option($option))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Text of the small notice at the top of the chat window.
     */
    public static function default_privacy_notice() {
        if (self::has_any_ai_key()) {
            return __('This is an AI-powered assistant. Your messages may be processed by third-party AI services.', 'sentient-ai');
        }
        return __('Answers come from this site\'s own content. Your messages are not sent to any outside service.', 'sentient-ai');
    }

    public static function faq_count() {
        $ids = get_posts([
            'post_type'      => self::FAQ_POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);
        return count($ids);
    }

    public static function imported_count() {
        $ids = get_posts([
            'post_type'      => self::FAQ_POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => self::META_IMPORTED,
        ]);
        return count($ids);
    }

    private static function stopwords() {
        return ['the', 'and', 'for', 'are', 'you', 'your', 'with', 'what', 'when', 'where', 'who', 'why', 'how',
            'can', 'does', 'did', 'was', 'were', 'will', 'would', 'could', 'should', 'about', 'this', 'that', 'these',
            'those', 'from', 'have', 'has', 'had', 'not', 'but', 'our', 'out', 'any', 'all', 'get', 'got', 'its', 'into',
            'there', 'their', 'they', 'them', 'than', 'then', 'also', 'just', 'like', 'more', 'some', 'tell', 'please',
            'want', 'need', 'know', 'home', 'page', 'post', 'welcome', 'hello'];
    }

    /**
     * Distinctive lowercase words of a text, plural endings removed.
     *
     * @return string[]
     */
    private static function tokens($text, $stem = true) {
        $text = strtolower(wp_strip_all_tags((string) $text));
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $words = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
        $stop = self::stopwords();
        $out = [];
        foreach ($words as $word) {
            if (strlen($word) < 4 || in_array($word, $stop, true)) {
                continue;
            }
            if ($stem) {
                $word = self::stem($word);
            }
            $out[$word] = true;
        }
        return array_keys($out);
    }

    /**
     * Very light English stemming plus a few common synonyms, so "opening"
     * meets "open" and "delivery" meets "shipping". Not a language model.
     */
    private static function stem($word) {
        $synonyms = [
            'delivery' => 'shipping', 'deliver' => 'shipping', 'postage' => 'shipping',
            'shipped' => 'shipping', 'ship' => 'shipping',
            'refund' => 'return', 'refunds' => 'return', 'returns' => 'return',
            'phone' => 'contact', 'email' => 'contact', 'call' => 'contact',
            'cost' => 'price', 'costs' => 'price', 'prices' => 'price', 'pricing' => 'price',
        ];
        if (isset($synonyms[$word])) {
            return $synonyms[$word];
        }
        $len = strlen($word);
        if ($len > 5 && 'ing' === substr($word, -3)) {
            $word = substr($word, 0, -3);
            if (isset($synonyms[$word])) {
                return $synonyms[$word];
            }
            return $word;
        }
        if ($len > 5 && 'ed' === substr($word, -2)) {
            return substr($word, 0, -2);
        }
        if ($len > 4 && 's' === substr($word, -1) && 'ss' !== substr($word, -2)) {
            return substr($word, 0, -1);
        }
        return $word;
    }

    /**
     * Create FAQ entries from published pages, posts and products. Safe to run
     * again: a source that was already imported is skipped.
     *
     * @return array {created:int, skipped:int}
     */
    public static function import_site_content() {
        $types = ['page', 'product', 'post'];
        $types = array_values(array_filter($types, 'post_type_exists'));

        $already = [];
        $imported = get_posts([
            'post_type'      => self::FAQ_POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => self::META_IMPORTED,
        ]);
        foreach ($imported as $faq_id) {
            $already[(int) get_post_meta($faq_id, self::META_IMPORTED, true)] = true;
        }

        $room = self::IMPORT_LIMIT - count($imported);
        $created = 0;
        $skipped = 0;

        foreach ($types as $type) {
            if ($room <= 0) {
                break;
            }
            $sources = get_posts([
                'post_type'      => $type,
                'post_status'    => 'publish',
                'has_password'   => false,
                'posts_per_page' => 40,
                'orderby'        => 'page' === $type ? 'menu_order title' : 'date',
                'order'          => 'page' === $type ? 'ASC' : 'DESC',
                'no_found_rows'  => true,
            ]);
            foreach ($sources as $source) {
                if ($room <= 0) {
                    break;
                }
                if (isset($already[$source->ID])) {
                    continue;
                }
                if (in_array($source->post_name, ['hello-world', 'sample-page'], true) && $source->ID < 10) {
                    continue; // WordPress's own sample content.
                }
                $text = !empty($source->post_excerpt) ? $source->post_excerpt : $source->post_content;
                $text = wp_strip_all_tags(strip_shortcodes($text));
                $text = trim(preg_replace('/\s+/u', ' ', $text));
                if (strlen($text) < 40) {
                    $skipped++;
                    continue;
                }

                $answer = wp_trim_words($text, 55, '…');
                $link = get_permalink($source);
                if ($link) {
                    $answer .= "\n\n" . $link;
                }

                $title_words = self::tokens($source->post_title, false);
                $keywords = array_slice($title_words, 0, 4);
                if (!$keywords) {
                    $skipped++;
                    continue;
                }

                $faq_id = wp_insert_post([
                    'post_type'    => self::FAQ_POST_TYPE,
                    'post_status'  => 'publish',
                    'post_title'   => $source->post_title,
                    'post_content' => $answer,
                ], true);
                if (is_wp_error($faq_id) || !$faq_id) {
                    $skipped++;
                    continue;
                }
                update_post_meta($faq_id, self::META_KEYWORDS, implode(', ', $keywords));
                update_post_meta($faq_id, self::META_IMPORTED, $source->ID);
                $already[$source->ID] = true;
                $created++;
                $room--;
            }
        }

        wp_cache_delete('sentient_ai_faqs_cache', 'sentientai');
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Remove every FAQ entry that import_site_content() created.
     *
     * @return int Number removed.
     */
    public static function remove_imported() {
        $ids = get_posts([
            'post_type'      => self::FAQ_POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => self::META_IMPORTED,
        ]);
        foreach ($ids as $id) {
            wp_delete_post($id, true);
        }
        wp_cache_delete('sentient_ai_faqs_cache', 'sentientai');
        return count($ids);
    }

    /**
     * Best FAQ entry for a question, or null.
     *
     * Step 1 is the same keyword rule the chat window runs in the browser, so a
     * preview shows what a visitor would see. Step 2 scores word overlap with
     * the title, keywords and answer text.
     *
     * @return array|null {title, content, confidence}
     */
    public static function match($query) {
        $query = trim((string) $query);
        if (strlen($query) < 3) {
            return null;
        }
        $faqs = get_posts([
            'post_type'      => self::FAQ_POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 50,
            'no_found_rows'  => true,
        ]);
        if (!$faqs) {
            return null;
        }

        $q = strtolower($query);
        $best = null;
        $best_score = 0;
        foreach ($faqs as $faq) {
            $score = 0;
            $keywords = strtolower((string) get_post_meta($faq->ID, self::META_KEYWORDS, true));
            foreach (explode(',', $keywords) as $kw) {
                $kw = trim($kw);
                if ('' !== $kw && false !== strpos($q, $kw)) {
                    $score += strlen($kw);
                }
            }
            $title = strtolower($faq->post_title);
            if ('' !== $title && false !== strpos($q, $title)) {
                $score += strlen($title);
            }
            if ($score > $best_score) {
                $best_score = $score;
                $best = $faq;
            }
        }
        if ($best && $best_score >= 3) {
            return self::result($best, min(90, 50 + $best_score * 5));
        }

        $query_tokens = self::tokens($query);
        if (!$query_tokens) {
            return null;
        }
        $best = null;
        $best_score = 0;
        $best_strong = false;
        foreach ($faqs as $faq) {
            $title_tokens = self::tokens($faq->post_title);
            $kw_tokens = self::tokens(str_replace(',', ' ', (string) get_post_meta($faq->ID, self::META_KEYWORDS, true)));
            $body_tokens = self::tokens($faq->post_content);
            $score = 0;
            $strong = false;
            $body_hits = 0;
            foreach ($query_tokens as $token) {
                if (in_array($token, $title_tokens, true)) {
                    $score += 3;
                    $strong = true;
                } elseif (in_array($token, $kw_tokens, true)) {
                    $score += 2;
                    $strong = true;
                } elseif (in_array($token, $body_tokens, true)) {
                    $score += 1;
                    $body_hits++;
                }
            }
            // A title or keyword hit counts alone; otherwise two words from the answer text.
            if (($strong || $body_hits >= 2) && $score > $best_score) {
                $best_score = $score;
                $best = $faq;
                $best_strong = $strong;
            }
        }
        if ($best && $best_score >= 2) {
            if (!empty($best_strong) && $best_score >= 3) {
                return self::result($best, min(85, 45 + $best_score * 6));
            }
            if (empty($best_strong)) {
                return self::result($best, min(55, 40 + $best_score * 5));
            }
        }
        return null;
    }

    private static function result($faq, $confidence) {
        return [
            'id'         => $faq->ID,
            'title'      => $faq->post_title,
            'content'    => wp_strip_all_tags($faq->post_content),
            'confidence' => (int) $confidence,
        ];
    }

    /**
     * What the chat says when no key is saved and nothing matched.
     */
    public static function no_answer_message() {
        return __('I do not have an answer for that yet. Please contact the site owner and they will help you.', 'sentient-ai');
    }
}
