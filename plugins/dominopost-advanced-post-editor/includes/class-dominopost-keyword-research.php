<?php
/**
 * DominoPost Keyword Research.
 *
 * Expands a seed keyword with Google Autocomplete (questions, A-Z, modifiers), classifies the
 * search intent and checks which keywords the site already covers.
 *
 * REST: POST dominopost/v1/keywords/research
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Keyword_Research
{
    const NS            = 'dominopost/v1';
    const MAX_RESULTS   = 400;
    const RATE_PER_HOUR = 60;

    public function __construct()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function register_routes()
    {
        register_rest_route(self::NS, '/keywords/research', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'research'),
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ));
    }

    /* ------------------------------------------------------------------ */
    /* Endpoint                                                            */
    /* ------------------------------------------------------------------ */

    public function research($request)
    {
        $p       = $request->get_json_params();
        $p       = is_array($p) ? $p : array();
        $keyword = DominoPost_SEO::clean_line(isset($p['keyword']) ? $p['keyword'] : '');
        $keyword = function_exists('mb_substr') ? mb_substr($keyword, 0, 80, 'UTF-8') : substr($keyword, 0, 80);
        if ($keyword === '') {
            return new WP_Error('dp_kw_empty', __('Please enter a keyword.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }

        $lang = isset($p['lang']) && preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', $p['lang']) ? $p['lang'] : 'en';
        $gl   = isset($p['country']) && preg_match('/^[A-Za-z]{2}$/', $p['country']) ? strtolower($p['country']) : '';

        $all_modes = array('suggest', 'questions', 'alphabet', 'modifiers');
        $modes     = isset($p['modes']) && is_array($p['modes']) ? array_values(array_intersect($all_modes, $p['modes'])) : array('suggest', 'questions');
        if (!$modes) {
            $modes = array('suggest');
        }

        // Cache the raw suggestions (content coverage is always computed fresh).
        $cache_key = 'dp_kw_' . md5(wp_json_encode(array($keyword, $lang, $gl, $modes)));
        $raw       = get_transient($cache_key);
        $cached    = is_array($raw);
        $failed    = 0;

        if (!$cached) {
            if (!$this->within_rate_limit()) {
                return new WP_Error('dp_kw_rate', __('Too many searches this hour. Please try again a little later.', 'dominopost-advanced-post-editor'), array('status' => 429));
            }
            $queries = $this->build_queries($keyword, $lang, $modes);
            $result  = $this->collect($queries, $lang, $gl);
            $raw     = $result['items'];
            $failed  = $result['failed'];

            if (empty($raw) && $failed > 0) {
                return new WP_Error('dp_kw_network', __('Could not reach Google Autocomplete. This is usually temporary - please try again in a moment.', 'dominopost-advanced-post-editor'), array('status' => 502));
            }
            if ($failed < count($queries)) {
                set_transient($cache_key, $raw, 6 * HOUR_IN_SECONDS);
            }
        }

        $items = $this->enrich($raw, $keyword, $lang);
        $stats = $this->stats($items);

        return rest_ensure_response(array(
            'keyword'  => $keyword,
            'keywords' => $items,
            'stats'    => $stats,
            'failed'   => $failed,
            'cached'   => $cached,
        ));
    }

    /* ------------------------------------------------------------------ */
    /* Query building                                                      */
    /* ------------------------------------------------------------------ */

    private function build_queries($kw, $lang, $modes)
    {
        $queries = array(); // query => source

        if (in_array('suggest', $modes, true)) {
            $queries[$kw] = 'suggest';
        }
        if (in_array('questions', $modes, true)) {
            foreach ($this->question_words($lang) as $w) {
                $queries[$w . ' ' . $kw] = 'questions';
            }
        }
        if (in_array('alphabet', $modes, true)) {
            foreach ($this->alphabet($lang) as $ch) {
                $queries[$kw . ' ' . $ch] = 'alphabet';
            }
        }
        if (in_array('modifiers', $modes, true)) {
            foreach ($this->modifiers($lang) as $m) {
                $queries[$kw . ' ' . $m] = 'modifiers';
            }
        }
        return $queries;
    }

    private function base_lang($lang)
    {
        return strtolower(substr($lang, 0, 2));
    }

    private function question_words($lang)
    {
        $map = array(
            'en' => array('what', 'why', 'how', 'when', 'where', 'who', 'which', 'can', 'is', 'are', 'does', 'do', 'should', 'will'),
            'bn' => array('কিভাবে', 'কেন', 'কি', 'কী', 'কোথায়', 'কখন', 'কে', 'কোন', 'কত'),
            'hi' => array('क्या', 'कैसे', 'क्यों', 'कब', 'कहाँ', 'कौन', 'कितना'),
            'es' => array('qué', 'cómo', 'por qué', 'cuándo', 'dónde', 'quién', 'cuál', 'puedo'),
            'fr' => array('comment', 'pourquoi', 'quand', 'où', 'qui', 'quel', 'est-ce que'),
            'de' => array('wie', 'was', 'warum', 'wann', 'wo', 'wer', 'welche'),
            'pt' => array('como', 'o que', 'por que', 'quando', 'onde', 'quem', 'qual'),
            'id' => array('apa', 'bagaimana', 'kenapa', 'kapan', 'dimana', 'siapa', 'mana'),
            'tr' => array('nasıl', 'neden', 'ne', 'ne zaman', 'nerede', 'kim', 'hangi'),
        );
        $b = $this->base_lang($lang);
        return isset($map[$b]) ? $map[$b] : $map['en'];
    }

    private function alphabet($lang)
    {
        $b = $this->base_lang($lang);
        if ($b === 'bn') {
            return preg_split('//u', 'অআইউএওকখগঘচছজটডতথদধনপফবভমযরলশষসহ', -1, PREG_SPLIT_NO_EMPTY);
        }
        if ($b === 'hi') {
            return preg_split('//u', 'अआइउएओकखगघचछजटडतथदधनपफबभमयरलवशषसह', -1, PREG_SPLIT_NO_EMPTY);
        }
        return range('a', 'z');
    }

    private function modifiers($lang)
    {
        $map = array(
            'en' => array('for', 'with', 'without', 'to', 'near me', 'vs', 'or', 'and', 'like', 'best', 'review', 'price', 'free', 'online', 'alternative', 'tutorial'),
            'bn' => array('দাম', 'সেরা', 'রিভিউ', 'অনলাইনে', 'বাংলা', 'ফ্রি', 'টিউটোরিয়াল', 'এর', 'জন্য'),
            'hi' => array('कीमत', 'बेस्ट', 'रिव्यू', 'ऑनलाइन', 'फ्री', 'के लिए', 'हिंदी'),
            'es' => array('para', 'con', 'sin', 'mejor', 'precio', 'gratis', 'online', 'vs', 'opiniones'),
            'fr' => array('pour', 'avec', 'sans', 'meilleur', 'prix', 'gratuit', 'en ligne', 'vs', 'avis'),
            'de' => array('für', 'mit', 'ohne', 'beste', 'preis', 'kostenlos', 'online', 'vs', 'erfahrungen'),
        );
        $b = $this->base_lang($lang);
        return isset($map[$b]) ? $map[$b] : array('vs', 'best', 'review', 'price', 'free', 'online', 'near me', 'for');
    }

    /* ------------------------------------------------------------------ */
    /* Fetching (parallel)                                                 */
    /* ------------------------------------------------------------------ */

    /**
     * @return array { items: [ [keyword, source], ... ], failed: int }
     */
    private function collect($queries, $lang, $gl)
    {
        $urls = array();
        foreach ($queries as $q => $source) {
            $args = array('client' => 'chrome', 'hl' => $lang, 'q' => $q);
            if ($gl !== '') {
                $args['gl'] = $gl;
            }
            $urls[$q] = add_query_arg($args, 'https://suggestqueries.google.com/complete/search');
        }

        $bodies = $this->fetch_many($urls);

        $items  = array();
        $seen   = array();
        $failed = 0;
        foreach ($queries as $q => $source) {
            $body = isset($bodies[$q]) ? $bodies[$q] : null;
            if ($body === null) {
                $failed++;
                continue;
            }
            $body = trim(preg_replace('/^\xEF\xBB\xBF/', '', $body));
            $data = json_decode($body, true);
            if (!is_array($data) || !isset($data[1]) || !is_array($data[1])) {
                $failed++;
                continue;
            }
            foreach ($data[1] as $suggestion) {
                if (!is_string($suggestion)) {
                    continue;
                }
                $s   = trim(preg_replace('/\s+/u', ' ', $suggestion));
                $key = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
                if ($s === '' || isset($seen[$key]) || (function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s)) > 100) {
                    continue;
                }
                $seen[$key] = true;
                $items[]    = array('keyword' => $s, 'source' => $source);
                if (count($items) >= self::MAX_RESULTS) {
                    break 2;
                }
            }
        }
        return array('items' => $items, 'failed' => $failed);
    }

    /**
     * Fetch many URLs in parallel batches. Returns query => body (null on failure).
     */
    private function fetch_many($urls)
    {
        $out   = array();
        $class = class_exists('WpOrg\Requests\Requests') ? 'WpOrg\Requests\Requests' : (class_exists('Requests') ? 'Requests' : '');
        $ua    = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

        if ($class === '') {
            // Very old WordPress: sequential fallback.
            foreach (array_slice($urls, 0, 12, true) as $q => $url) {
                $r         = wp_remote_get($url, array('timeout' => 8, 'user-agent' => $ua));
                $out[$q]   = (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) ? wp_remote_retrieve_body($r) : null;
            }
            return $out;
        }

        $verify = apply_filters('https_ssl_verify', true, 'https://suggestqueries.google.com')
            ? ABSPATH . WPINC . '/certificates/ca-bundle.crt'
            : false;

        foreach (array_chunk($urls, 10, true) as $chunk) {
            $requests = array();
            foreach ($chunk as $q => $url) {
                $requests[$q] = array('url' => $url, 'type' => 'GET', 'headers' => array('User-Agent' => $ua));
            }
            try {
                $responses = $class::request_multiple($requests, array('timeout' => 10, 'connect_timeout' => 6, 'verify' => $verify));
            } catch (\Throwable $e) {
                $responses = array();
            }
            foreach ($chunk as $q => $url) {
                $r       = isset($responses[$q]) ? $responses[$q] : null;
                $out[$q] = (is_object($r) && isset($r->status_code) && (int) $r->status_code === 200) ? (string) $r->body : null;
            }
        }
        return $out;
    }

    private function within_rate_limit()
    {
        $key   = 'dp_kw_rate_' . get_current_user_id();
        $count = (int) get_transient($key);
        if ($count >= self::RATE_PER_HOUR) {
            return false;
        }
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        return true;
    }

    /* ------------------------------------------------------------------ */
    /* Enrichment                                                          */
    /* ------------------------------------------------------------------ */

    private function enrich($raw, $seed, $lang)
    {
        $titles = self::site_titles();
        $out    = array();
        $seed_l = function_exists('mb_strtolower') ? mb_strtolower($seed, 'UTF-8') : strtolower($seed);

        foreach ($raw as $row) {
            $kw    = $row['keyword'];
            $kw_l  = function_exists('mb_strtolower') ? mb_strtolower($kw, 'UTF-8') : strtolower($kw);
            if ($kw_l === $seed_l) {
                continue;
            }
            $words = count(preg_split('/\s+/u', $kw, -1, PREG_SPLIT_NO_EMPTY));
            $out[] = array(
                'keyword'  => $kw,
                'words'    => $words,
                'source'   => $row['source'],
                // Judge intent on what the searcher ADDED to the seed (the seed itself, e.g. "best ...", says nothing new).
                'intent'   => $this->intent(trim(str_replace($seed_l, ' ', $kw_l)), $lang),
                'question' => $this->is_question($kw_l, $lang),
                'covered'  => self::coverage($kw_l, $titles),
            );
        }
        return $out;
    }

    private function has_any($text, $terms)
    {
        foreach ($terms as $term) {
            if (preg_match('/^[\x20-\x7E]+$/', $term)) {
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/iu', $text)) {
                    return true;
                }
            } elseif (function_exists('mb_stripos') ? mb_stripos($text, $term, 0, 'UTF-8') !== false : stripos($text, $term) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rule-based intent: transactional > commercial > navigational > informational.
     */
    private function intent($kw, $lang)
    {
        if (trim($kw) === '') {
            return 'general';
        }
        $rules = array(
            'transactional' => array('buy', 'price', 'prices', 'pricing', 'cheap', 'cheapest', 'discount', 'coupon', 'deal', 'deals', 'order', 'purchase', 'for sale', 'near me', 'cost', 'hire', 'subscription', 'free trial', 'দাম', 'কিনুন', 'কিনতে', 'অর্ডার', 'ডিসকাউন্ট', 'कीमत', 'खरीदें', 'precio', 'comprar', 'prix', 'acheter', 'preis', 'kaufen'),
            'commercial'    => array('best', 'top', 'review', 'reviews', 'vs', 'versus', 'alternative', 'alternatives', 'compare', 'comparison', 'recommended', 'better than', 'সেরা', 'রিভিউ', 'তুলনা', 'बेस्ट', 'रिव्यू', 'mejor', 'meilleur', 'beste', 'opiniones', 'avis'),
            'navigational'  => array('login', 'log in', 'sign in', 'signin', 'official', 'website', 'portal', 'contact', 'customer service', 'dashboard', 'download', 'app'),
            'informational' => array('what', 'why', 'how', 'when', 'where', 'who', 'guide', 'tutorial', 'tips', 'ideas', 'examples', 'example', 'meaning', 'definition', 'learn', 'steps', 'ways', 'checklist', 'course', 'কিভাবে', 'কেন', 'কি', 'কী', 'টিউটোরিয়াল', 'গাইড', 'क्या', 'कैसे', 'क्यों', 'qué', 'cómo', 'comment', 'pourquoi', 'wie', 'warum'),
        );
        foreach ($rules as $intent => $terms) {
            if ($this->has_any($kw, $terms)) {
                return $intent;
            }
        }
        return 'general';
    }

    private function is_question($kw, $lang)
    {
        if (substr($kw, -1) === '?') {
            return true;
        }
        $starters = array_merge($this->question_words($lang), array('what', 'why', 'how', 'when', 'where', 'who', 'which', 'can', 'is', 'are', 'does', 'do', 'will', 'should', 'could', 'would', 'did', 'was'));
        foreach ($starters as $w) {
            $w = function_exists('mb_strtolower') ? mb_strtolower($w, 'UTF-8') : strtolower($w);
            if (strpos($kw, $w . ' ') === 0) {
                return true;
            }
        }
        return false;
    }

    /* ---- content coverage --------------------------------------------- */

    public static function site_titles()
    {
        global $wpdb;
        $types = array_keys(DominoPost_SEO::get_post_types());
        if (!$types) {
            return array();
        }
        $in   = implode(',', array_fill(0, count($types), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) ORDER BY ID DESC LIMIT 3000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $types
        ));
        $titles = array();
        foreach ((array) $rows as $r) {
            $t = html_entity_decode(wp_strip_all_tags($r->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $titles[] = array('id' => (int) $r->ID, 'title' => $t, 'lower' => function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t));
        }
        return $titles;
    }

    public static function coverage($kw, $titles)
    {
        static $stop = array('the', 'a', 'an', 'and', 'or', 'of', 'to', 'for', 'in', 'on', 'with', 'is', 'are', 'how', 'what', 'why', 'best', 'vs', 'near', 'me', 'do', 'does', 'can', 'my', 'your');
        $tokens = array();
        foreach (preg_split('/[\s\-_,.:;!?()]+/u', $kw, -1, PREG_SPLIT_NO_EMPTY) as $t) {
            $len = function_exists('mb_strlen') ? mb_strlen($t, 'UTF-8') : strlen($t);
            if ($len >= 3 && !in_array($t, $stop, true)) {
                $tokens[] = $t;
            }
        }
        if (count($tokens) < 1) {
            return null;
        }
        $need = count($tokens) <= 3 ? count($tokens) : (int) ceil(count($tokens) * 0.75);

        foreach ($titles as $t) {
            $hit = 0;
            foreach ($tokens as $tok) {
                if (strpos($t['lower'], $tok) !== false) {
                    $hit++;
                }
            }
            if ($hit >= $need) {
                if (!current_user_can('edit_post', $t['id'])) {
                    return null;
                }
                return array('id' => $t['id'], 'title' => $t['title'], 'edit' => get_edit_post_link($t['id'], 'raw'));
            }
        }
        return null;
    }

    private function stats($items)
    {
        $intents   = array('informational' => 0, 'commercial' => 0, 'transactional' => 0, 'navigational' => 0, 'general' => 0);
        $questions = $long = $covered = 0;
        foreach ($items as $i) {
            $intents[$i['intent']]++;
            if ($i['question']) {
                $questions++;
            }
            if ($i['words'] >= 4) {
                $long++;
            }
            if ($i['covered']) {
                $covered++;
            }
        }
        return array(
            'total'     => count($items),
            'questions' => $questions,
            'long_tail' => $long,
            'covered'   => $covered,
            'gaps'      => count($items) - $covered,
            'intents'   => $intents,
        );
    }
}
