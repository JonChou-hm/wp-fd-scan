<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Language_Handler {

    /**
     * Language codes that use right-to-left script.
     */
    private static $rtl_languages = ['ar', 'he', 'fa', 'ur'];

    /**
     * Check whether a language code uses a right-to-left script.
     *
     * @param string $code Language code.
     * @return bool
     */
    public static function is_rtl($code) {
        return in_array(strtolower(trim((string) $code)), self::$rtl_languages, true);
    }

    /**
     * ISO 639-1 language codes with display names in their native script.
     *
     * @return array Code => name.
     */
    public static function get_supported_languages() {
        return [
            'en' => 'English',
            'ar' => 'العربية',
            'es' => 'Español',
            'fr' => 'Français',
            'de' => 'Deutsch',
            'pt' => 'Português',
            'it' => 'Italiano',
            'nl' => 'Nederlands',
            'ru' => 'Русский',
            'tr' => 'Türkçe',
            'hi' => 'हिन्दी',
            'bn' => 'বাংলা',
            'ur' => 'اردو',
            'fa' => 'فارسی',
            'he' => 'עברית',
            'zh' => '中文',
            'ja' => '日本語',
            'ko' => '한국어',
            'vi' => 'Tiếng Việt',
            'th' => 'ไทย',
            'id' => 'Bahasa Indonesia',
            'ms' => 'Bahasa Melayu',
            'pl' => 'Polski',
            'cs' => 'Čeština',
            'sv' => 'Svenska',
            'el' => 'Ελληνικά',
            'ro' => 'Română',
            'ta' => 'தமிழ்',
            'te' => 'తెలుగు',
            'ml' => 'മലയാളം',
        ];
    }

    /**
     * Get the list of admin-selected available languages.
     *
     * @return array Code => name (ordered by selection).
     */
    public static function get_available_languages() {
        $all       = self::get_supported_languages();
        $raw       = get_option('sentient_ai_available_languages', 'en');
        $codes     = array_filter(array_map('trim', explode("\n", (string) $raw)));
        $available = [];

        foreach ($codes as $code) {
            $code = strtolower($code);
            if (isset($all[$code])) {
                $available[$code] = $all[$code];
            }
        }

        // Always guarantee the default language is present.
        $default = self::get_default_language();
        if (!isset($available[$default]) && isset($all[$default])) {
            $available = [$default => $all[$default]] + $available;
        }

        if (empty($available)) {
            $available = ['en' => 'English'];
        }

        return $available;
    }

    /**
     * Get the configured default language code.
     *
     * @return string
     */
    public static function get_default_language() {
        $default = strtolower(get_option('sentient_ai_default_language', 'en'));
        $all     = self::get_supported_languages();
        return isset($all[$default]) ? $default : 'en';
    }

    /**
     * Check whether multilingual mode is enabled.
     *
     * @return bool
     */
    public static function is_multilingual_enabled() {
        return (bool) get_option('sentient_ai_multilingual_enabled', false);
    }

    /**
     * Validate/normalize a language code against the available list.
     *
     * @param string $code Raw language code.
     * @return string Valid language code or default.
     */
    public static function normalize_language($code) {
        $code = strtolower(trim((string) $code));
        if ($code !== '' && isset(self::get_available_languages()[$code])) {
            return $code;
        }
        return self::get_default_language();
    }

    /**
     * Detect the visitor's language from the browser Accept-Language header.
     * Returns the best match among available languages.
     *
     * @return string Language code.
     */
    public static function detect_from_browser() {
        $available = self::get_available_languages();

        if (!isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            return self::get_default_language();
        }

        $header = sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE']));

        // Split on commas, each entry: "en" or "en-US" or "en;q=0.9"
        $entries = explode(',', $header);
        foreach ($entries as $entry) {
            $entry = trim($entry);
            if ('' === $entry) {
                continue;
            }
            // Drop the quality value and region, keep the base language.
            $base = strtolower(substr($entry, 0, strpos($entry, ';') !== false ? strpos($entry, ';') : strlen($entry)));
            $lang = strtolower(substr($base, 0, 2));
            if (isset($available[$lang])) {
                return $lang;
            }
        }

        return self::get_default_language();
    }

    /**
     * Detect language from text content using Unicode script ranges.
     * Only reliable for non-Latin scripts; Latin text returns the default.
     *
     * @param string $text Text to analyze.
     * @return string Detected language code or default.
     */
    public static function detect_from_text($text) {
        $text = trim((string) $text);
        if ('' === $text) {
            return self::get_default_language();
        }

        $available = self::get_available_languages();
        $checks    = [
            'ar' => '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}]/u',
            'he' => '/[\x{0590}-\x{05FF}]/u',
            'fa' => '/[\x{0600}-\x{06FF}]/u',
            'ur' => '/[\x{0600}-\x{06FF}]/u',
            'zh' => '/[\x{4E00}-\x{9FFF}]/u',
            'ja' => '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u',
            'ko' => '/[\x{AC00}-\x{D7AF}]/u',
            'hi' => '/[\x{0900}-\x{097F}]/u',
            'bn' => '/[\x{0980}-\x{09FF}]/u',
            'ta' => '/[\x{0B80}-\x{0BFF}]/u',
            'te' => '/[\x{0C00}-\x{0C7F}]/u',
            'ml' => '/[\x{0D00}-\x{0D7F}]/u',
            'th' => '/[\x{0E00}-\x{0E7F}]/u',
            'ru' => '/[\x{0400}-\x{04FF}]/u',
            'el' => '/[\x{0370}-\x{03FF}]/u',
        ];

        foreach ($checks as $code => $pattern) {
            if (!isset($available[$code])) {
                continue;
            }
            if (preg_match($pattern, $text)) {
                return $code;
            }
        }

        return self::get_default_language();
    }

    /**
     * Get the display name for a language code (native script).
     *
     * @param string $code Language code.
     * @return string
     */
    public static function get_language_name($code) {
        $all = self::get_supported_languages();
        return isset($all[$code]) ? $all[$code] : ucfirst($code);
    }

    /**
     * Build the AI instruction to respond in a given language.
     *
     * @param string $language_code Normalized language code.
     * @return string Instruction text (empty for English default).
     */
    public static function get_language_instruction($language_code) {
        if (empty($language_code) || 'en' === $language_code) {
            return '';
        }

        $name = self::get_language_name($language_code);

        return "IMPORTANT INSTRUCTION: Respond in {$name} ({$language_code}). "
            . "Do not translate to English and do not switch languages. "
            . "If the user writes in {$name}, respond in {$name}. "
            . "Only respond in English if the user explicitly asks for an English response.";
    }

    /**
     * Build the AI instruction to translate existing text into a language.
     *
     * @param string $language_code Normalized language code.
     * @return string Instruction text (empty for English default).
     */
    public static function get_translation_instruction($language_code) {
        if (empty($language_code) || 'en' === $language_code) {
            return '';
        }

        $name = self::get_language_name($language_code);

        return "You are a professional translator. Translate the following text into {$name} ({$language_code}). "
            . "Return ONLY the translated text. Do not add explanations, quotes, or markdown formatting.";
    }

    /**
     * Translate a piece of text into a target language using the AI provider.
     * Results are cached per (text hash, language) for 30 minutes to avoid
     * repeated API calls. Falls back to the original text if translation fails.
     *
     * @param string $text          Text to translate.
     * @param string $language_code Target language code.
     * @return string Translated text (or original when English/failure).
     */
    public static function get_translated_text($text, $language_code) {
        $text   = trim((string) $text);
        $lang   = strtolower(trim((string) $language_code));
        if ('' === $text || '' === $lang || 'en' === $lang) {
            return $text;
        }

        $cache_key = 'sai_translate_' . md5($text) . '_' . $lang;
        $cached    = wp_cache_get($cache_key, 'sentientai');
        if (is_string($cached)) {
            return $cached;
        }

        $instruction = self::get_translation_instruction($lang);
        if ('' === $instruction) {
            return $text;
        }

        $result = Failover_Handler::execute($text, [], $instruction, '');

        $translated = '';
        // Only accept a translation when a provider actually succeeded.
        // On total failure, Failover_Handler returns an error message with an
        // empty provider — never use that as a translation.
        if (is_array($result) && !empty($result['provider']) && !empty($result['response']) && is_string($result['response'])) {
            $translated = trim($result['response']);
        }
        if ('' === $translated) {
            return $text;
        }

        wp_cache_set($cache_key, $translated, 'sentientai', 30 * MINUTE_IN_SECONDS);

        return $translated;
    }

    /**
     * English originals for all translatable chatbot UI strings.
     *
     * @return array Key => English text.
     */
    public static function get_english_ui_strings() {
        return [
            'welcome'          => 'Hi! How can I help you today?',
            'placeholder'      => 'Type your question...',
            'moreDetail'       => 'Please enter a more detailed question.',
            'waitMessage'      => 'Please wait a moment before asking another question.',
            'fallback'         => 'Sorry, I could not understand that.',
            'error'            => 'There was an error processing your request.',
            'historyCleared'   => 'Chat history cleared.',
            'privacyNotice'    => 'This is an AI-powered assistant. Your messages may be processed by third-party AI services.',
            'headerTitle'      => 'Chat with us',
            'exportBtn'        => 'Export',
            'clearBtn'         => 'Clear',
            'preChatTitle'     => 'Before we start',
            'preChatDesc'      => 'Please introduce yourself',
            'preChatName'      => 'Your name',
            'preChatEmail'     => 'Your email',
            'preChatSubmit'    => 'Start Chat',
            'preChatNameError' => 'Please enter your name',
            'preChatEmailError'=> 'Please enter a valid email',
        ];
    }

    /**
     * Get admin-saved translations for a language.
     *
     * @param string $lang Normalized language code.
     * @return array Key => saved translation.
     */
    private static function get_saved_translations($lang) {
        $all = json_decode(get_option('sentient_ai_multilingual_translations', ''), true);
        if (is_array($all) && isset($all[$lang]) && is_array($all[$lang])) {
            return $all[$lang];
        }
        return [];
    }

    /**
     * Get all chatbot UI strings for a target language.
     *
     * Uses ONLY admin-saved translations; missing keys fall back to the
     * English original. No AI calls are made here, so this is always fast
     * and reliable (used on the frontend). AI translation is an explicit
     * admin action via translate_ui_strings().
     *
     * Returns an empty array for English or when multilingual is disabled.
     *
     * @param string $language_code Target language code.
     * @return array Key => translated (or English) string.
     */
    public static function get_all_ui_translations($language_code) {
        $lang = strtolower(trim((string) $language_code));
        if ('' === $lang || 'en' === $lang || !self::is_multilingual_enabled()) {
            return [];
        }

        // Group cache for this language (1 hour).
        $group_key = 'sai_ui_strings_' . $lang;
        $cached    = wp_cache_get($group_key, 'sentientai');
        if (is_array($cached)) {
            return $cached;
        }

        $english = self::get_english_ui_strings();
        $saved   = self::get_saved_translations($lang);

        $translated = [];
        foreach ($english as $key => $text) {
            if (isset($saved[$key]) && is_string($saved[$key]) && '' !== $saved[$key]) {
                $translated[$key] = $saved[$key];
            } else {
                // No saved translation — fall back to the English original.
                $translated[$key] = $text;
            }
        }

        // Quick replies: saved translation if present, otherwise English originals.
        $raw_quick = get_option('sentient_ai_quick_replies', '');
        if (!empty($raw_quick)) {
            if (isset($saved['quickReplies']) && is_array($saved['quickReplies']) && !empty($saved['quickReplies'])) {
                $translated['quickReplies'] = array_slice($saved['quickReplies'], 0, 5);
            } else {
                $lines = array_filter(array_map('trim', explode("\n", (string) $raw_quick)));
                $translated['quickReplies'] = array_slice(array_values($lines), 0, 5);
            }
        }

        // Canned responses: saved translation if present, otherwise originals.
        $raw_canned = get_option('sentient_ai_canned_responses', '');
        if (!empty($raw_canned)) {
            $decoded = json_decode($raw_canned, true);
            if (is_array($decoded)) {
                if (isset($saved['cannedResponses']) && is_array($saved['cannedResponses']) && !empty($saved['cannedResponses'])) {
                    $translated['cannedResponses'] = array_slice($saved['cannedResponses'], 0, 5);
                } else {
                    $translated['cannedResponses'] = array_slice(array_values($decoded), 0, 5);
                }
            }
        }

        // Cache the full array for 1 hour.
        wp_cache_set($group_key, $translated, 'sentientai', HOUR_IN_SECONDS);

        return $translated;
    }

    /**
     * Translate all English UI strings into a language via the AI provider.
     * Returns only the keys that were successfully translated (different from
     * the English source). Returns an empty array when the provider is
     * unavailable, so callers can report a clean failure without saving
     * untranslated English values.
     *
     * @param string $language_code Target language code.
     * @return array Key => translated string.
     */
    public static function translate_ui_strings($language_code) {
        $lang = strtolower(trim((string) $language_code));
        if ('' === $lang || 'en' === $lang || !self::is_multilingual_enabled()) {
            return [];
        }

        $english = self::get_english_ui_strings();
        $out     = [];

        foreach ($english as $key => $text) {
            $tr = self::get_translated_text($text, $lang);
            if (is_string($tr) && '' !== $tr && $tr !== $text) {
                $out[$key] = $tr;
            }
        }

        // Quick replies.
        $raw_quick = get_option('sentient_ai_quick_replies', '');
        if (!empty($raw_quick)) {
            $lines = array_slice(array_values(array_filter(array_map('trim', explode("\n", (string) $raw_quick)))), 0, 5);
            $quick = [];
            $ok    = false;
            foreach ($lines as $line) {
                $tr = self::get_translated_text($line, $lang);
                if ($tr !== $line) {
                    $ok = true;
                }
                $quick[] = $tr;
            }
            if ($ok && !empty($quick)) {
                $out['quickReplies'] = $quick;
            }
        }

        return $out;
    }

    /* ---------------------------------------------------------------------
     * Part 6: Auto-translation of new content (KB chunks + FAQs)
     * ------------------------------------------------------------------- */

    /**
     * Register hooks for the auto-translation subsystem.
     */
    public static function init() {
        add_action('init', [__CLASS__, 'ensure_content_translations_table']);
        add_action('sentientai_process_content_translations', [__CLASS__, 'process_content_translation_queue']);
        add_action('save_post_sentient_ai_faq', [__CLASS__, 'on_faq_saved'], 20, 3);
    }

    /**
     * Whether automatic content translation is enabled.
     *
     * @return bool
     */
    public static function is_auto_translate_content_enabled() {
        return self::is_multilingual_enabled() && (bool) get_option('sentient_ai_auto_translate_content', false);
    }

    /**
     * Create the content translations table if it does not exist (cached).
     */
    public static function ensure_content_translations_table() {
        $cache_key = 'sentient_ai_content_translations_table';
        if (get_transient($cache_key)) {
            return;
        }

        global $wpdb;
        $table  = $wpdb->prefix . 'sentient_ai_content_translations';
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) === $table;
        if (!$exists) {
            self::create_content_translations_table();
        }
        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    /**
     * Create the content translations table.
     */
    public static function create_content_translations_table() {
        global $wpdb;
        $table           = $wpdb->prefix . 'sentient_ai_content_translations';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            source_type VARCHAR(20) NOT NULL,
            source_id BIGINT(20) UNSIGNED NOT NULL,
            language VARCHAR(10) NOT NULL,
            translated_text LONGTEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_source_lang (source_type, source_id, language),
            KEY idx_source (source_type, source_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Get a stored content translation.
     *
     * @param string $source_type 'kb_chunk' or 'faq'.
     * @param int    $source_id   Chunk ID or FAQ post ID.
     * @param string $language    Target language code.
     * @return string Translated text or ''.
     */
    public static function get_content_translation($source_type, $source_id, $language) {
        $source_type = sanitize_text_field((string) $source_type);
        $source_id   = intval($source_id);
        $language    = strtolower(trim((string) $language));
        if ('' === $source_type || $source_id <= 0 || '' === $language) {
            return '';
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_content_translations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $text = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT translated_text FROM {$table} WHERE source_type = %s AND source_id = %d AND language = %s LIMIT 1",
                $source_type,
                $source_id,
                $language
            )
        );

        return is_string($text) ? $text : '';
    }

    /**
     * Store a content translation (upsert).
     *
     * @param string $source_type 'kb_chunk' or 'faq'.
     * @param int    $source_id   Chunk ID or FAQ post ID.
     * @param string $language    Target language code.
     * @param string $text        Translated text.
     * @return bool
     */
    public static function save_content_translation($source_type, $source_id, $language, $text) {
        $source_type = sanitize_text_field((string) $source_type);
        $source_id   = intval($source_id);
        $language    = strtolower(trim((string) $language));
        $text        = (string) $text;
        if ('' === $source_type || $source_id <= 0 || '' === $language || '' === trim($text)) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_content_translations';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->delete(
            $table,
            ['source_type' => $source_type, 'source_id' => $source_id, 'language' => $language],
            ['%s', '%d', '%s']
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table,
            [
                'source_type'     => $source_type,
                'source_id'       => $source_id,
                'language'        => $language,
                'translated_text' => $text,
                'created_at'      => current_time('mysql'),
            ],
            ['%s', '%d', '%s', '%s', '%s']
        );

        return true;
    }

    /**
     * Delete all stored translations for a source.
     *
     * @param string $source_type 'kb_chunk' or 'faq'.
     * @param int    $source_id   Chunk ID or FAQ post ID.
     */
    public static function delete_content_translations($source_type, $source_id) {
        $source_type = sanitize_text_field((string) $source_type);
        $source_id   = intval($source_id);
        if ('' === $source_type || $source_id <= 0) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sentient_ai_content_translations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->delete($table, ['source_type' => $source_type, 'source_id' => $source_id], ['%s', '%d']);
    }

    /**
     * Delete translations for every chunk of a KB file.
     *
     * @param int $file_id KB file ID.
     */
    public static function delete_kb_file_translations($file_id) {
        if (!class_exists('\SentientAi\KB_Handler')) {
            return;
        }
        $chunks = \SentientAi\KB_Handler::get_file_chunks($file_id);
        if (empty($chunks)) {
            return;
        }
        foreach ($chunks as $chunk) {
            if (!empty($chunk->id)) {
                self::delete_content_translations('kb_chunk', $chunk->id);
            }
        }
    }

    /**
     * Convenience getter for a KB chunk translation.
     *
     * @param int    $chunk_id Chunk ID.
     * @param string $language Target language code.
     * @return string
     */
    public static function get_kb_chunk_translation($chunk_id, $language) {
        return self::get_content_translation('kb_chunk', $chunk_id, $language);
    }

    /**
     * Convenience getter for a FAQ translation.
     *
     * @param int    $post_id  FAQ post ID.
     * @param string $language Target language code.
     * @return string
     */
    public static function get_faq_translation($post_id, $language) {
        return self::get_content_translation('faq', $post_id, $language);
    }

    /**
     * Available non-English language codes.
     *
     * @return array
     */
    private static function get_translatable_languages() {
        $languages = array_keys(self::get_available_languages());
        $out       = [];
        foreach ($languages as $code) {
            if ('en' !== $code) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /**
     * Queue a translation job (deduplicated, skips existing translations).
     *
     * @param string $source_type 'kb_chunk' or 'faq'.
     * @param int    $source_id   Chunk ID or FAQ post ID.
     * @param string $language    Target language code.
     * @return bool Whether a job was queued.
     */
    public static function queue_content_translation($source_type, $source_id, $language) {
        $source_type = sanitize_text_field((string) $source_type);
        $source_id   = intval($source_id);
        $language    = strtolower(trim((string) $language));
        if ('' === $source_type || $source_id <= 0 || '' === $language || 'en' === $language) {
            return false;
        }

        // Skip when a translation already exists.
        if ('' !== self::get_content_translation($source_type, $source_id, $language)) {
            return false;
        }

        $queue = get_option('sentient_ai_content_translation_queue', []);
        if (!is_array($queue)) {
            $queue = [];
        }

        // Deduplicate against pending jobs.
        foreach ($queue as $job) {
            if (($job['source_type'] ?? '') === $source_type
                && intval($job['source_id'] ?? 0) === $source_id
                && ($job['language'] ?? '') === $language) {
                return false;
            }
        }

        $queue[] = [
            'source_type' => $source_type,
            'source_id'   => $source_id,
            'language'    => $language,
            'attempts'    => 0,
        ];

        update_option('sentient_ai_content_translation_queue', $queue, false);
        self::schedule_translation_cron();

        return true;
    }

    /**
     * Queue translation of every chunk of a KB file.
     *
     * @param int $file_id KB file ID.
     * @return int Number of jobs queued.
     */
    public static function queue_kb_file_translation($file_id) {
        if (!self::is_auto_translate_content_enabled() || !class_exists('\SentientAi\KB_Handler')) {
            return 0;
        }

        $chunks = \SentientAi\KB_Handler::get_file_chunks($file_id);
        if (empty($chunks)) {
            return 0;
        }

        $languages = self::get_translatable_languages();
        if (empty($languages)) {
            return 0;
        }

        $queued = 0;
        foreach ($chunks as $chunk) {
            if (empty($chunk->id)) {
                continue;
            }
            foreach ($languages as $lang) {
                if (self::queue_content_translation('kb_chunk', $chunk->id, $lang)) {
                    $queued++;
                }
            }
        }

        return $queued;
    }

    /**
     * Queue translation of a FAQ post's content.
     *
     * @param int $post_id FAQ post ID.
     * @return int Number of jobs queued.
     */
    public static function queue_faq_translation($post_id) {
        if (!self::is_auto_translate_content_enabled()) {
            return 0;
        }

        $post = get_post($post_id);
        if (!$post || 'sentient_ai_faq' !== $post->post_type || 'publish' !== $post->post_status) {
            return 0;
        }
        if ('' === trim((string) $post->post_content)) {
            return 0;
        }

        $languages = self::get_translatable_languages();
        if (empty($languages)) {
            return 0;
        }

        $queued = 0;
        foreach ($languages as $lang) {
            if (self::queue_content_translation('faq', $post_id, $lang)) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Hook: queue FAQ translation when a published FAQ is saved.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     * @param bool    $update  Whether this is an update.
     */
    public static function on_faq_saved($post_id, $post, $update) {
        if (!self::is_auto_translate_content_enabled()) {
            return;
        }
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post || 'sentient_ai_faq' !== $post->post_type || 'publish' !== $post->post_status) {
            return;
        }
        self::queue_faq_translation($post_id);
    }

    /**
     * Schedule the background translation processor.
     */
    public static function schedule_translation_cron() {
        if (!wp_next_scheduled('sentientai_process_content_translations')) {
            wp_schedule_single_event(time() + 60, 'sentientai_process_content_translations');
        }
    }

    /**
     * Get the source text for a queued job.
     *
     * @param string $source_type 'kb_chunk' or 'faq'.
     * @param int    $source_id   Source ID.
     * @return string Source text or '' when unavailable.
     */
    private static function get_translation_source_text($source_type, $source_id) {
        if ('kb_chunk' === $source_type) {
            if (class_exists('\SentientAi\KB_Handler')) {
                $chunk = \SentientAi\KB_Handler::get_chunk($source_id);
                if ($chunk && !empty($chunk->chunk_text)) {
                    return (string) $chunk->chunk_text;
                }
            }
            return '';
        }

        if ('faq' === $source_type) {
            $post = get_post($source_id);
            if ($post && 'publish' === $post->post_status && 'sentient_ai_faq' === $post->post_type) {
                return (string) $post->post_content;
            }
            return '';
        }

        return '';
    }

    /**
     * Process a batch of queued translation jobs (WP-Cron).
     */
    public static function process_content_translation_queue() {
        if (!self::is_auto_translate_content_enabled()) {
            delete_option('sentient_ai_content_translation_queue');
            return;
        }

        $queue = get_option('sentient_ai_content_translation_queue', []);
        if (!is_array($queue) || empty($queue)) {
            return;
        }

        $batch     = 10;
        $processed = 0;
        $remaining = [];

        foreach ($queue as $job) {
            if ($processed >= $batch) {
                $remaining[] = $job;
                continue;
            }
            $processed++;

            $source_type = isset($job['source_type']) ? sanitize_text_field((string) $job['source_type']) : '';
            $source_id   = intval($job['source_id'] ?? 0);
            $language    = isset($job['language']) ? strtolower(trim((string) $job['language'])) : '';
            $attempts    = intval($job['attempts'] ?? 0);

            $text = self::get_translation_source_text($source_type, $source_id);
            if ('' === $text) {
                // Source gone — drop the job.
                continue;
            }

            // Skip if a translation now exists (e.g. queued twice).
            if ('' !== self::get_content_translation($source_type, $source_id, $language)) {
                continue;
            }

            $instruction = self::get_translation_instruction($language);
            if ('' === $instruction) {
                continue;
            }

            $result     = Failover_Handler::execute($text, [], $instruction, '');
            $translated = '';
            if (is_array($result) && !empty($result['provider']) && !empty($result['response']) && is_string($result['response'])) {
                $translated = trim($result['response']);
            }

            if ('' !== $translated && $translated !== $text) {
                self::save_content_translation($source_type, $source_id, $language, $translated);
            } else {
                // Provider unavailable — retry a limited number of times.
                $attempts++;
                if ($attempts < 3) {
                    $job['attempts'] = $attempts;
                    $remaining[]     = $job;
                }
            }
        }

        update_option('sentient_ai_content_translation_queue', $remaining, false);

        if (!empty($remaining)) {
            self::schedule_translation_cron();
        }
    }
}