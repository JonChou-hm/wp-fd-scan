<?php
/*
Plugin Name: Tricot
Description: Tricot – Translate and manage your multilingual website differently
Version: 3.14.0
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: tricot
Domain Path: /languages/
Author: Tricot
Author URI: https://tricotwp.com/

Tricot is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
any later version.

Tricot is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with Tricot. If not, see https://www.gnu.org/licenses/gpl-2.0.html.
*/

if (!defined('ABSPATH'))
    exit;

if (!defined('TRICOT_VERSION'))
    define('TRICOT_VERSION', '3.14.0');


define('TRICOT_PATH', plugin_dir_path(__FILE__));
define('TRICOT_URL', plugin_dir_url(__FILE__));
define('TRICOT_BASENAME', plugin_basename(__FILE__));


if (!defined('TRICOT_API_URL'))
    define('TRICOT_API_URL', "https://api.tricotapp.com");

if (!defined('TRICOT_APP_URL'))
    define('TRICOT_APP_URL', "https://tricotapp.com");

if (!defined('TRICOT_WP_URL'))
    define('TRICOT_WP_URL', "https://tricotwp.com");

if (!defined('TRICOT_APP_VERSION'))
    define('TRICOT_APP_VERSION', "v1");


if (!class_exists('Tricot')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot
    {
        /**
         * @var bool|Tricot Current instance of the class.
         */
        private static $instance = false;

        public $current_language = "";
        public $default_language = "";

        public $encode_hash = "sha256";

        private $active_languages = [];

        /** The Ajax class */
        public $ajax;

        /** The DB class */
        public $db;

        /** The License class */
        public $license;
        /** The URL class */
        public $urls;

        /** The DOM class */
        public $dom;

        /** The Translate class */
        public $translate;

        /** The glossary class */
        public $glossary;

        /** The media library integration class */
        public $media_library;

        /** The API class */
        public $api;

        /** The DEBUG class */
        public $debug;

        /** The API class */
        public $switcher;

        /** The API class */
        public $editor;

        /** The Admin class */
        public $admin;

        public $tierce;

        public $default_locale;
        private $language_support;


        /**
         * Constructor.
         */
        function __construct()
        {
            $this->init_components();

            //Attribute that means element will not be translated
            define('TRICOT_EXCLUDE_TRANSLATION', "tricot_exclude_translation");
            //Class marking a section not be translated.
            define('TRICOT_NOTRANSLATE_CLASS', 'notranslate');

            register_activation_hook(__FILE__, array($this, 'plugin_activated'));
            register_deactivation_hook(__FILE__, array($this, 'plugin_deactivated'));
        }

        /**
         * Returns the current instance. If it does not exist, it is first created.
         * @return Tricot_Plugin Current instance.
         */
        public static function getInstance(): Tricot
        {
            if (!self::$instance)
                self::$instance = new self;
            return self::$instance;
        }


        function init_components()
        {
            $this->default_locale = get_locale();
            $this->encode_hash = get_option("tricot_encode_hash","sha256");

            require_once(TRICOT_PATH . "includes/tricot_ajax.php");
            $this->ajax = new Tricot_AJAX($this);

            require_once(TRICOT_PATH . "includes/tricot_db.php");
            $this->db = new Tricot_DB($this);
            $this->maybe_upgrade_database();

            require_once(TRICOT_PATH . "includes/tricot_debug.php");
            $this->debug = new Tricot_Debug($this);

            require_once(TRICOT_PATH . "includes/tricot_license.php");
            $this->license = new Tricot_License($this);

            require_once(TRICOT_PATH . "includes/tricot_api.php");
            $this->api = new Tricot_API($this);

            require_once(TRICOT_PATH . "includes/tricot_unified_html.php");

            require_once(TRICOT_PATH . "includes/tricot_url.php");
            $this->urls = new Tricot_URL($this);

            require_once(TRICOT_PATH . "includes/tricot_dom.php");
            $this->dom = new Tricot_DOM($this);


            require_once(TRICOT_PATH . "includes/tricot_translate.php");
            $this->translate = new Tricot_Translate($this);

            require_once(TRICOT_PATH . "includes/tricot_glossary.php");
            $this->glossary = new Tricot_Glossary($this);

            require_once(TRICOT_PATH . "includes/tricot_media_library.php");
            $this->media_library = new Tricot_Media_Library($this);


            require_once(TRICOT_PATH . "includes/tricot_switcher.php");
            $this->switcher = new Tricot_Switcher($this);

            require_once(TRICOT_PATH . "includes/tricot_editor.php");
            $this->editor = new Tricot_Editor($this);

            require_once(TRICOT_PATH . "includes/tricot_tierce.php");
            $this->tierce = new Tricot_Tierce($this);

            require_once(TRICOT_PATH . "includes/admin/admin.php");
            $this->admin = new Tricot_Admin($this);

            $this->langues_actives();
        }

        /**
         * Ensures schema updates are applied when the plugin is updated
         * without deactivation/reactivation.
         *
         * In particular, upgrading from 3.4.2 to 3.5.2 must create the
         * glossary table introduced in 3.5.x.
         */
        function maybe_upgrade_database()
        {
            $installed_db_version = get_option("tricot_db_version", "");

            if (!$installed_db_version || version_compare($installed_db_version, TRICOT_VERSION, '<')) {
                $this->db->create_tables(true);
            }
        }


        function plugin_activated()
        {
            $this->db->create_tables(true);
            // permalink rewrite
            flush_rewrite_rules(false);

            // Daily license check so trial/refund handshakes are received even
            // without an admin visit. Idempotent; also re-armed on `init`.
            if (!wp_next_scheduled('tricot_daily_license_check')) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tricot_daily_license_check');
            }
        }

        function plugin_deactivated()
        {
            flush_rewrite_rules(false);

            // Nettoie le cron récurrent de détection pour ne pas laisser
            // un tick orphelin dans la DB WP quand le plugin est désactivé.
            // Re-programmé automatiquement via `ensure_detection_cron_scheduled`
            // à la réactivation si l'option est encore à un interval non-'disabled'.
            wp_unschedule_hook('tricot_cron_indexation');

            // Stoppe le check licence quotidien.
            wp_unschedule_hook('tricot_daily_license_check');

            // Stoppe le rattrapage horaire des chaînes non traduites.
            wp_unschedule_hook('tricot_retry_untranslated');
        }

        function can_translate()
        {
            if (!isset($this->current_language) || !$this->current_language || $this->current_language == $this->default_language) {
                return false;
            }

            if (
                isset($this->urls)
                && isset($this->urls->element)
                && $this->urls->element === 'post'
                && $this->is_source_post_type_excluded($this->urls->type)
            ) {
                return false;
            }

            /**
             * Allows third-party integrations (page builders, custom
             * workflows) to suppress translation globally for specific
             * contexts — e.g. Elementor preview mode, Bricks editor,
             * WP REST API requests that should preserve source text.
             *
             * @since 3.6.3
             * @param bool $can_translate Whether Tricot should translate the current response.
             */
            return (bool) apply_filters('tricot_can_translate', true);
        }

        /**
         * Check if a post is excluded from a given language.
         *
         * @param int    $post_id The post ID.
         * @param string $lang    The language code.
         * @return bool True if the post is excluded from the language.
         */
        function is_language_excluded_for_post($post_id, $lang)
        {
            if (!$post_id || $lang === $this->default_language) {
                return false;
            }
            $excluded = get_post_meta($post_id, '_tricot_excluded_languages', true);

            // If post has explicit settings, use them
            if (is_array($excluded)) {
                return in_array($lang, $excluded, true);
            }

            // No explicit setting: check global default
            $hidden_by_default = get_option('tricot_hidden_by_default_languages', array());
            if (is_array($hidden_by_default) && in_array($lang, $hidden_by_default, true)) {
                return true;
            }

            return false;
        }

        function langues_actives($force = false)
        {

            if (!$this->active_languages || $force) {
                $this->active_languages = get_option('tricot_active_languages', array());
                if (!$this->active_languages) {
                    $this->active_languages = [];
                }
                $locale = ($this->default_locale) ? $this->default_locale : get_locale();

                list ($code) = explode('_', $locale);

                //  var_dump($code);
                $this->default_language = $code;

                if (!defined("TRICOT_DEFAULT_LANG"))
                    define("TRICOT_DEFAULT_LANG", $this->default_language);

                if (!isset($this->active_languages[$code]["native_name"])) {
                    //require_once ABSPATH . 'wp-admin/includes/translation-install.php';
                    // $languages = wp_get_available_translations();
                    $languages = $this->languages_supported();
                    if (isset($languages[$locale])) {
                        $this->active_languages[$code]["native_name"] = $languages[$locale]["oname"];
                    } else {
                        $this->active_languages[$code]["native_name"] = $locale;
                    }
                }
                if (empty($this->active_languages[$code]["name"])) {
                    $this->active_languages[$code]["name"] = $this->active_languages[$code]["native_name"];
                }

                $this->active_languages[$code]["code_type"] = $locale;
                $this->active_languages[$code]["public"] = true;
                $this->active_languages[$code]["locale"] = $locale;
                $this->active_languages[$code]["date_format"] = get_option('date_format');
                $this->active_languages[$code]["time_format"] = get_option('time_format');

                foreach ($this->active_languages as $lg => &$lang) {
                    if (!$lang["code_type"]) {
                        $lang["code_type"] = $lang["locale"];
                    }

                    if ($lang["code_type"] == "en_US") {
                        $lang["code_type"] = "en";
                    }
                }


            }

            return $this->active_languages;
        }

        /**
         * Return internal/housekeeping custom post types that should not be
         * treated as translatable site content. This does not disable any
         * plugin integration hook; it only prevents Tricot from crawling
         * technical records such as SEO logs and metrics.
         *
         * @return array List of internal CPT slugs.
         */
        public function internal_post_types()
        {
            return apply_filters('tricot_internal_post_types', array(
                'elementor_library',
                'e-floating-buttons',
                'seopress_404',   // SEOPress 404 monitoring log.
                'seopress_bot',   // SEOPress broken link checker log.
                'od_url_metrics', // SEOPress URL metrics / Insights records.
            ));
        }

        /**
         * Return the list of custom post types to hide from selection UIs
         * (wizard, indexation options, manage-languages form). These are
         * internal/housekeeping CPTs that have no translatable content, so
         * showing them as "Translate this post type" options is just noise.
         *
         * Filterable via `tricot_ui_excluded_post_types`.
         *
         * @return array List of CPT slugs to hide from selection UIs.
         */
        public function ui_excluded_post_types()
        {
            return apply_filters('tricot_ui_excluded_post_types', $this->internal_post_types());
        }

        /**
         * Return post types excluded from Tricot source creation/indexation.
         * Kept separate from the UI filter so existing custom UI-only filters
         * do not unexpectedly alter crawling behavior.
         *
         * Filterable via `tricot_source_excluded_post_types`.
         *
         * @return array List of CPT slugs to skip as Tricot sources.
         */
        public function source_excluded_post_types()
        {
            return apply_filters('tricot_source_excluded_post_types', $this->internal_post_types());
        }

        public function is_source_post_type_excluded($post_type)
        {
            return in_array((string) $post_type, $this->source_excluded_post_types(), true);
        }

        function automatic_options()
        {

            $auto = $this->license->can("auto");
            $seo = $this->license->can("seo");

            $automatic_options = get_option('tricot_automatic_options', array(
                'post_type' => array(
                    'post' => $auto,
                    'page' => $auto,
                ),
                'seo' => $seo,
                'media_meta' => false,

            ));
            if (!isset($automatic_options['media_meta'])) {
                $automatic_options['media_meta'] = false;
            }

            return $automatic_options;
        }


        function language_deepl($lang)
        {
            $langues = $this->langues_actives();

            if (isset($langues[$lang])) {
                switch ($langues[$lang]["code_type"]) {

                    case "en":
                    case "en_US":
                    case "en_CA":
                        $lang = "en-US";
                        break;
                    case "pt_BR":
                        $lang = "PT-BR";
                        break;
                    case "pt_PT":
                        $lang = "PT-PT";
                        break;
                    case "zh_CN":
                        $lang = "ZH-HANS";
                        break;
                    case "zh_TW":
                        $lang = "ZH-HANT";
                        break;

                }
            }

            return $lang;
        }

        function current_date_format()
        {
            $langues = $this->langues_actives();
            return $langues[$this->current_language]["date_format"];
        }

        function default_date_format()
        {
            $langues = $this->langues_actives();
            return $langues[$this->default_language]["date_format"];
        }

        function default_locale()
        {
            return $this->default_locale; //locale

        }

        function current_locale()
        {
            $langues = $this->langues_actives();
            return $langues[$this->current_language]["locale"]; //locale

        }

        function current_time_format()
        {
            $langues = $this->langues_actives();
            return $langues[$this->current_language]["time_format"];

        }

        function default_time_format()
        {
            $langues = $this->langues_actives();
            return $langues[$this->default_language]["time_format"];
        }

        function tricot_date($datetime, $format)
        {
            $langues = $this->langues_actives();
            // switch_to_locale($this->current_locale());
            $date = date_i18n($langues[$this->current_language]["date_format"], $datetime);
            //  switch_to_locale($this->default_locale());
            return $date;
        }

        function tricot_time($datetime)
        {
            $langues = $this->langues_actives();
            //switch_to_locale($this->current_locale());
            $time = date_i18n($langues[$this->current_language]["time_format"], $datetime);
            //  switch_to_locale($this->default_locale());
            return $time;
        }

        function languages_supported()
        {
            if (!$this->language_support) {

                $this->language_support = array(
                    // Français - format: "15 janvier 2024" / "14h30"
                    'fr_FR' => array("code" => "fr", "name" => __("French", "tricot"), "extra" => "", "oname" => "Français", "locale" => "fr_FR", "date_format" => "j F Y", "time_format" => "G\hi", "show" => false),
                    'fr_CA' => array("code" => "fr", "name" => __("French", "tricot"), "extra" => "", "oname" => "Français", "locale" => "fr_CA", "date_format" => "j F Y", "time_format" => "G\hi", "show" => true),

                    // English - format: "January 15, 2024" / "2:30 PM"
                    'en' => array("code" => "en", "name" => __("English", "tricot"), "extra" => "", "oname" => "English", "locale" => "en_US", "date_format" => "F j, Y", "time_format" => "g:i A", "show" => true),
                    'en_US' => array("code" => "en", "name" => __("English", "tricot"), "extra" => "", "oname" => "English", "locale" => "en_US", "date_format" => "F j, Y", "time_format" => "g:i A", "show" => false),
                    'en_CA' => array("code" => "en", "name" => __("English", "tricot"), "extra" => "Canada", "oname" => "English", "locale" => "en_CA", "date_format" => "F j, Y", "time_format" => "g:i A", "show" => false),

                    // Español - format: "15/01/2024" / "14:30"
                    'es_ES' => array("code" => "es", "name" => __("Spanish", "tricot"), "extra" => "", "oname" => "Español", "locale" => "es_ES", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Български (Bulgarian) - format: "15.01.2024" / "14:30"
                    'bg_BG' => array("code" => "bg", "name" => __("Bulgarian", "tricot"), "extra" => "", "oname" => "Български", "locale" => "bg_BG", "date_format" => "d.m.Y", "time_format" => "H:i", "show" => true),

                    // Čeština (Czech) - format: "15. 1. 2024" / "14:30"
                    'cs_CZ' => array("code" => "cs", "name" => __("Czech", "tricot"), "extra" => "", "oname" => "Čeština", "locale" => "cs_CZ", "date_format" => "j. n. Y", "time_format" => "H:i", "show" => true),

                    // Dansk (Danish) - format: "15. januar 2024" / "14:30"
                    'da_DK' => array("code" => "da", "name" => __("Danish", "tricot"), "extra" => "", "oname" => "Dansk", "locale" => "da_DK", "date_format" => "j. F Y", "time_format" => "H:i", "show" => true),

                    // Deutsch (German) - format: "15. Januar 2024" / "14:30"
                    'de_DE' => array("code" => "de", "name" => __("German", "tricot"), "extra" => "", "oname" => "Deutsch", "locale" => "de_DE", "date_format" => "j. F Y", "time_format" => "H:i", "show" => true),

                    // Ελληνικά (Greek) - format: "15/01/2024" / "14:30"
                    'el' => array("code" => "el", "name" => __("Greek", "tricot"), "extra" => "", "oname" => "Ελληνικά", "locale" => "el", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Eesti (Estonian) - format: "15.01.2024" / "14:30"
                    'et' => array("code" => "et", "name" => __("Estonian", "tricot"), "extra" => "", "oname" => "Eesti", "locale" => "et", "date_format" => "d.m.Y", "time_format" => "H:i", "show" => true),

                    // Suomi (Finnish) - format: "15.1.2024" / "14:30"
                    'fi' => array("code" => "fi", "name" => __("Finnish", "tricot"), "extra" => "", "oname" => "Suomi", "locale" => "fi", "date_format" => "j.n.Y", "time_format" => "H:i", "show" => true),

                    // Magyar (Hungarian) - format: "2024. január 15." / "14:30"
                    'hu_HU' => array("code" => "hu", "name" => __("Hungarian", "tricot"), "extra" => "", "oname" => "Magyar", "locale" => "hu_HU", "date_format" => "Y. F j.", "time_format" => "H:i", "show" => true),

                    // Bahasa Indonesia (Indonesian) - format: "15 Januari 2024" / "14:30"
                    'id_ID' => array("code" => "id", "name" => __("Indonesian", "tricot"), "extra" => "", "oname" => "Bahasa Indonesia", "locale" => "id_ID", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Italiano (Italian) - format: "15 gennaio 2024" / "14:30"
                    'it_IT' => array("code" => "it", "name" => __("Italian", "tricot"), "extra" => "", "oname" => "Italiano", "locale" => "it_IT", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // 日本語 (Japanese) - format: "2024年1月15日" / "14:30"
                    'ja' => array("code" => "ja", "name" => __("Japanese", "tricot"), "extra" => "", "oname" => "日本語", "locale" => "ja", "date_format" => "Y年n月j日", "time_format" => "H:i", "show" => true),

                    // 한국어 (Korean) - format: "2024년 1월 15일" / "14:30"
                    'ko_KR' => array("code" => "ko", "name" => __("Korean", "tricot"), "extra" => "", "oname" => "한국어", "locale" => "ko_KR", "date_format" => "Y년 n월 j일", "time_format" => "H:i", "show" => true),

                    // Lietuvių (Lithuanian) - format: "2024-01-15" / "14:30"
                    'lt_LT' => array("code" => "lt", "name" => __("Lithuanian", "tricot"), "extra" => "", "oname" => "Lietuvių kalba", "locale" => "lt_LT", "date_format" => "Y-m-d", "time_format" => "H:i", "show" => true),

                    // Latviešu (Latvian) - format: "15.01.2024" / "14:30"
                    'lv' => array("code" => "lv", "name" => __("Latvian", "tricot"), "extra" => "", "oname" => "Latviešu valoda", "locale" => "lv", "date_format" => "d.m.Y", "time_format" => "H:i", "show" => true),

                    // Norsk bokmål (Norwegian) - format: "15. januar 2024" / "14:30"
                    'nb_NO' => array("code" => "nb", "name" => __("Norwegian Bokmål", "tricot"), "extra" => "", "oname" => "Norsk bokmål", "locale" => "nb_NO", "date_format" => "j. F Y", "time_format" => "H:i", "show" => true),

                    // Nederlands (Dutch) - format: "15 januari 2024" / "14:30"
                    'nl_NL' => array("code" => "nl", "name" => __("Dutch", "tricot"), "extra" => "", "oname" => "Nederlands", "locale" => "nl_NL", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Polski (Polish) - format: "15 stycznia 2024" / "14:30"
                    'pl_PL' => array("code" => "pl", "name" => __("Polish", "tricot"), "extra" => "", "oname" => "Polski", "locale" => "pl_PL", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Português (Portuguese) - format: "15 de janeiro de 2024" / "14:30"
                    'pt_PT' => array("code" => "pt", "name" => __("Portuguese", "tricot"), "extra" => "", "oname" => "Português", "locale" => "pt_PT", "date_format" => "j \\d\\e F \\d\\e Y", "time_format" => "H:i", "show" => true),
                    'pt_BR' => array("code" => "pt", "name" => __("Portuguese", "tricot"), "extra" => "Brazilian", "oname" => "Português do Brasil", "locale" => "pt_BR", "date_format" => "j \\d\\e F \\d\\e Y", "time_format" => "H:i", "show" => true),

                    // Română (Romanian) - format: "15 ianuarie 2024" / "14:30"
                    'ro_RO' => array("code" => "ro", "name" => __("Romanian", "tricot"), "extra" => "", "oname" => "Română", "locale" => "ro_RO", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Русский (Russian) - format: "15 января 2024" / "14:30"
                    'ru_RU' => array("code" => "ru", "name" => __("Russian", "tricot"), "extra" => "", "oname" => "Русский", "locale" => "ru_RU", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Slovenčina (Slovak) - format: "15. 1. 2024" / "14:30"
                    'sk_SK' => array("code" => "sk", "name" => __("Slovak", "tricot"), "extra" => "", "oname" => "Slovenčina", "locale" => "sk_SK", "date_format" => "j. n. Y", "time_format" => "H:i", "show" => true),

                    // Slovenščina (Slovenian) - format: "15. januar 2024" / "14:30"
                    'sl_SI' => array("code" => "sl", "name" => __("Slovenian", "tricot"), "extra" => "", "oname" => "Slovenščina", "locale" => "sl_SI", "date_format" => "j. F Y", "time_format" => "H:i", "show" => true),

                    // Svenska (Swedish) - format: "2024-01-15" / "14:30"
                    'sv_SE' => array("code" => "sv", "name" => __("Swedish", "tricot"), "extra" => "", "oname" => "Svenska", "locale" => "sv_SE", "date_format" => "Y-m-d", "time_format" => "H:i", "show" => true),

                    // ไทย (Thai) - format: "15/1/2567" / "14:30" (Buddhist calendar)
                    'th' => array("code" => "th", "name" => __("Thai", "tricot"), "extra" => "", "oname" => "ไทย", "locale" => "th", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Türkçe (Turkish) - format: "15 Ocak 2024" / "14:30"
                    'tr_TR' => array("code" => "tr", "name" => __("Turkish", "tricot"), "extra" => "", "oname" => "Türkçe", "locale" => "tr_TR", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Українська (Ukrainian) - format: "15 січня 2024" / "14:30"
                    'uk' => array("code" => "uk", "name" => __("Ukrainian", "tricot"), "extra" => "", "oname" => "Українська", "locale" => "uk", "date_format" => "j F Y", "time_format" => "H:i", "show" => true),

                    // Tiếng Việt (Vietnamese) - format: "15 tháng 1, 2024" / "14:30"
                    'vi' => array("code" => "vi", "name" => __("Vietnamese", "tricot"), "extra" => "", "oname" => "Tiếng Việt", "locale" => "vi", "date_format" => "j F, Y", "time_format" => "H:i", "show" => true),

                    // 简体中文 (Chinese Simplified) - format: "2024年1月15日" / "14:30"
                    'zh_CN' => array("code" => "zh", "name" => __("Chinese", "tricot"), "extra" => __("simplified", "tricot"), "oname" => "简体中文", "locale" => "zh_CN", "date_format" => "Y年n月j日", "time_format" => "H:i", "show" => true),

                    // 繁體中文 (Chinese Traditional) - format: "2024年1月15日" / "14:30"
                    'zh_TW' => array("code" => "zh", "name" => __("Chinese", "tricot"), "extra" => __("traditional", "tricot"), "oname" => "繁體中文", "locale" => "zh_TW", "date_format" => "Y年n月j日", "time_format" => "H:i", "show" => true),

                    // Langue personnalisée
                    'other' => array("code" => "", "name" => __("Customized language", "tricot"), "extra" => "", "oname" => "", "locale" => "", "date_format" => "Y-m-d", "time_format" => "H:i", "show" => true),
                );
            }
            return $this->language_support;

        }
    }

    $tricot = Tricot::getInstance();
}
