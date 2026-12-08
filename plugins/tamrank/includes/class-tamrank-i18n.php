<?php
/**
 * Tam Rank™ Internationalization (i18n)
 *
 * Multi-language support for admin UI
 * Supported languages: EN, NL, DE, FR
 *
 * @package TamRank
 * @since 7.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_i18n
{

    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Current language
     */
    private $language = 'en';

    /**
     * Available languages
     */
    private $available_languages = array(
        'en' => 'English',
        'nl' => 'Nederlands',
        'de' => 'Deutsch',
        'fr' => 'Français'
    );

    /**
     * Translations array
     */
    private $translations = array();

    /**
     * Whether the strings of the active language are in memory.
     *
     * Since 1.3.14 (P7 D4) they load on the first lookup instead of in the
     * constructor: the language file is 350 KB, and a front-end request that
     * never translates a TamRank string (most of them) no longer carries it.
     * A request that does translate gets the same file, so every string
     * comes out the same.
     *
     * @var bool
     */
    private $loaded = false;

    /**
     * Front-end strings of the active language (includes/i18n/
     * tamrank-i18n-{lang}-front.php), or null before the first lookup.
     *
     * A visitor's request looks a string up here first. Every request
     * translates the feature, block and widget names (about 500 strings,
     * 35 KB); the full file loads only when a string is missing here, so a
     * page that needs more still gets every translation.
     *
     * @var array|null
     */
    private $front = null;

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->load_language();

        // Add gettext filter to override translations
        add_filter('gettext', array($this, 'filter_gettext'), 10, 3);
        // Plural strings go through 'ngettext', not 'gettext' — handle them too.
        add_filter('ngettext', array($this, 'filter_ngettext'), 10, 5);
    }

    /**
     * Get singleton instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Load current language from settings
     */
    private function load_language()
    {
        $settings = function_exists('tam_rank_cached_option') ? tam_rank_cached_option('tam_rank_general_settings', array()) : get_option('tam_rank_general_settings', array());

        // Default to site locale when no preference is saved
        $default_language = substr(get_locale(), 0, 2);
        if (!array_key_exists($default_language, $this->available_languages)) {
            $default_language = 'en';
        }

        $this->language = isset($settings['language']) ? $settings['language'] : $default_language;

        // Validate language
        if (!array_key_exists($this->language, $this->available_languages)) {
            $this->language = $default_language;
        }
    }

    /**
     * Get current language
     */
    public function get_language()
    {
        return $this->language;
    }

    /**
     * Get available languages
     */
    public function get_available_languages()
    {
        return $this->available_languages;
    }

    /**
     * Translate a string
     *
     * @param string $key Translation key
     * @param string $default Default text (English)
     * @return string Translated text
     */
    public function translate($key, $default = '')
    {
        // If English, return default
        if ($this->language === 'en') {
            return $default ?: $key;
        }
        $value = $this->lookup($key);
        if (null !== $value) {
            return $value;
        }

        // Fallback to English (default)
        return $default ?: $key;
    }

    /**
     * An English source string in another language than the plugin's: for
     * text a visitor reads on a page in that language (1.3.14, 7c). Loads
     * that language's strings once, apart from the active set.
     *
     * @param string $text English source, as passed to __().
     * @param string $lang en, nl, de or fr; anything else gives the English.
     * @return string
     */
    public function translate_in($text, $lang)
    {
        static $loaded = array();
        if ('en' === $lang || !isset($this->available_languages[$lang])) {
            return $text;
        }
        if ($lang === $this->language) {
            $value = $this->lookup($text);
            return null !== $value ? $value : $text;
        }
        if (!isset($loaded[$lang])) {
            $file = __DIR__ . '/i18n/tamrank-i18n-' . $lang . '.php';
            $data = is_readable($file) ? include $file : array();
            $loaded[$lang] = is_array($data) ? $data : array();
        }
        $strings = $loaded[$lang];
        return isset($strings[$text]) ? $strings[$text] : $text;
    }

    /**
     * Filter gettext calls to provide translations
     *
     * @param string $translated_text Translated text
     * @param string $text Text to translate
     * @param string $domain Text domain
     * @return string
     */
    public function filter_gettext($translated_text, $text, $domain)
    {
        if ($domain !== 'tam-rank') {
            return $translated_text;
        }
        if ('en' === $this->language) {
            return $translated_text;
        }

        // Check if we have a translation for this text
        $value = $this->lookup($text);
        if (null !== $value) {
            return $value;
        }

        return $translated_text;
    }

    /**
     * Translate plural forms for the 'tam-rank' text domain.
     *
     * WordPress routes _n()/_nx() through the 'ngettext' filter (not 'gettext'),
     * so plural strings need their own handler. The English singular msgid is
     * the lookup key. nl/de/fr share English's "n == 1 ? singular : plural" rule.
     *
     * @param string $translation Default (English) form chosen by WP.
     * @param string $single      English singular msgid.
     * @param string $plural      English plural msgid.
     * @param int    $number      Count deciding which form to use.
     * @param string $domain      Text domain.
     * @return string
     */
    public function filter_ngettext($translation, $single, $plural, $number, $domain)
    {
        if ($domain !== 'tam-rank') {
            return $translation;
        }

        // Plural forms per language, keyed by the English singular msgid.
        // Add new plural strings here, mirroring the msgids used in _n() calls.
        static $plurals = array(
            'nl' => array(
                '%d critical issue' => array('%d Kritiek punt', '%d Kritieke punten'),
                '%d improvement' => array('%d Verbeterpunt', '%d Verbeterpunten'),
            ),
            'de' => array(
                '%d critical issue' => array('%d kritischer Punkt', '%d kritische Punkte'),
                '%d improvement' => array('%d Verbesserung', '%d Verbesserungen'),
            ),
            'fr' => array(
                '%d critical issue' => array('%d point critique', '%d points critiques'),
                '%d improvement' => array('%d amélioration', '%d améliorations'),
            ),
        );

        if (isset($plurals[$this->language][$single])) {
            $pair = $plurals[$this->language][$single];
            return ((int) $number === 1) ? $pair[0] : $pair[1];
        }

        return $translation;
    }

    /**
     * The translation of a key in the active language, or null.
     *
     * Before the full file is in memory, a request outside wp-admin, or an
     * admin-ajax request, tries the front-end subset first; a miss there loads the full file. The subset
     * holds the same values, so the answer never depends on which file gave it.
     *
     * @since 1.3.14
     * @param string $key Short key or English source.
     * @return string|null
     */
    private function lookup($key)
    {
        if (!$this->loaded && (!is_admin() || wp_doing_ajax())) {
            if (null === $this->front) {
                $file        = __DIR__ . '/i18n/tamrank-i18n-' . $this->language . '-front.php';
                $data        = is_readable($file) ? include $file : array();
                $this->front = is_array($data) ? $data : array();
            }
            if (isset($this->front[$key])) {
                return $this->front[$key];
            }
        }
        $this->ensure_loaded();
        return isset($this->translations[$this->language][$key]) ? $this->translations[$this->language][$key] : null;
    }

    /**
     * Load the strings of the active language on the first lookup.
     *
     * @since 1.3.14
     */
    private function ensure_loaded()
    {
        if (!$this->loaded) {
            $this->load_translations(array($this->language));
        }
    }

    /**
     * Load the translations of the given languages.
     *
     * One language per request (1.3.13): the strings of each language live in
     * includes/i18n/, and the constructor loads the active one only. English
     * is the source and has no file. Without an argument every language
     * loads, for the i18n harnesses.
     *
     * @param string[]|null $languages Language codes, or null for all.
     */
    private function load_translations($languages = null)
    {
        if (null === $languages) {
            $languages = array_keys($this->available_languages);
        }
        $this->loaded       = true;
        $this->translations = array();
        foreach ((array) $languages as $language) {
            if ('en' === $language || !isset($this->available_languages[$language])) {
                continue;
            }
            $strings = include __DIR__ . '/i18n/tamrank-i18n-' . $language . '.php';
            $this->translations[$language] = is_array($strings) ? $strings : array();
        }
    }
}

/**
 * Global translation function
 *
 * @param string $key Translation key
 * @param string $default Default text (English)
 * @return string Translated text
 */
function tamrank__($key, $default = '')
{
    return TamRank_i18n::get_instance()->translate($key, $default);
}

/**
 * A 'tam-rank' string for the page being shown.
 *
 * With a language plugin (WPML, Polylang) the page has its own language, set
 * as the locale of the request; the visitor reads that one, not the plugin
 * language chosen for the admin. Without one, or in the admin, the string as
 * __() translated it is kept, so a single-language site is unchanged. For
 * front-end text only (1.3.14, 7c).
 *
 *     tamrank_page__('Category: %s', __('Category: %s', 'tam-rank'))
 *
 * @param string $text       English source string.
 * @param string $translated The same string through __(), for the plugin language.
 * @return string
 */
function tamrank_page__($text, $translated)
{
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
    $multilingual = function_exists('pll_current_language') || null !== apply_filters('wpml_current_language', null);
    if (!$multilingual || is_admin()) {
        return $translated;
    }
    return TamRank_i18n::get_instance()->translate_in($text, strtolower(substr((string) get_locale(), 0, 2)));
}

/**
 * Echo translation
 *
 * @param string $key Translation key
 * @param string $default Default text (English)
 */
function tamrank_e($key, $default = '')
{
    echo esc_html(tamrank__($key, $default));
}

/**
 * Get current language
 *
 * @return string Language code (en, nl, de, fr)
 */
function tamrank_get_language()
{
    return TamRank_i18n::get_instance()->get_language();
}

/**
 * Get available languages
 *
 * @return array Available languages
 */
function tamrank_get_available_languages()
{
    return TamRank_i18n::get_instance()->get_available_languages();
}
