<?php

/**
 * Translation file editor — Locales
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// === fluentor_get_available_translation_locales+fluentor_country_to_flag+fluentor_get_locale_info ===
function fluentor_get_available_translation_locales()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    // Build from WordPress installed languages + our expanded catalog
    $installed = [];
    if (function_exists('get_available_languages')) {
        $available = get_available_languages();
        if (is_array($available)) {
            $installed = array_values($available);
        }
    }

    // Comprehensive locale catalog: code => [English name, Native name, country code]
    $catalog = [
        'af'           => ['Afrikaans',            'Afrikaans',                 'ZA'],
        'ar'           => ['Arabic',               'العربية',                   'SA'],
        'ary'          => ['Moroccan Arabic',      'الدارجة',                   'MA'],
        'az'           => ['Azerbaijani',          'Azərbaycan',                'AZ'],
        'azb'          => ['South Azerbaijani',    'گؤنئی آذربایجان',           'IR'],
        'bel'          => ['Belarusian',           'Беларуская',                'BY'],
        'bg_BG'        => ['Bulgarian',            'Български',                 'BG'],
        'bn_BD'        => ['Bengali',              'বাংলা',                     'BD'],
        'bo'           => ['Tibetan',              'བོད་ཡིག',                    'CN'],
        'bs_BA'        => ['Bosnian',              'Bosanski',                  'BA'],
        'ca'           => ['Catalan',              'Català',                    'ES'],
        'ceb'          => ['Cebuano',              'Cebuano',                   'PH'],
        'cs_CZ'        => ['Czech',                'Čeština',                   'CZ'],
        'cy'           => ['Welsh',                'Cymraeg',                   'GB'],
        'da_DK'        => ['Danish',               'Dansk',                     'DK'],
        'de_DE'        => ['German',               'Deutsch',                   'DE'],
        'de_CH'        => ['German (Swiss)',       'Deutsch (Schweiz)',         'CH'],
        'de_AT'        => ['German (Austria)',     'Deutsch (Österreich)',      'AT'],
        'dv'           => ['Dhivehi',              'ދިވެހި',                    'MV'],
        'el'           => ['Greek',                'Ελληνικά',                  'GR'],
        'en_US'        => ['English',              'English',                   'US'],
        'en_GB'        => ['English (UK)',         'English (UK)',              'GB'],
        'en_AU'        => ['English (Australia)',  'English (Australia)',       'AU'],
        'en_CA'        => ['English (Canada)',     'English (Canada)',          'CA'],
        'en_NZ'        => ['English (NZ)',         'English (New Zealand)',     'NZ'],
        'en_ZA'        => ['English (SA)',         'English (South Africa)',    'ZA'],
        'eo'           => ['Esperanto',            'Esperanto',                 'EO'],
        'es_ES'        => ['Spanish',              'Español',                   'ES'],
        'es_MX'        => ['Spanish (Mexico)',     'Español de México',         'MX'],
        'es_AR'        => ['Spanish (Argentina)',  'Español de Argentina',      'AR'],
        'es_CL'        => ['Spanish (Chile)',      'Español de Chile',          'CL'],
        'es_CO'        => ['Spanish (Colombia)',   'Español de Colombia',       'CO'],
        'es_PE'        => ['Spanish (Peru)',       'Español de Perú',           'PE'],
        'es_VE'        => ['Spanish (Venezuela)',  'Español de Venezuela',      'VE'],
        'et'           => ['Estonian',             'Eesti',                     'EE'],
        'eu'           => ['Basque',               'Euskara',                   'ES'],
        'fa_IR'        => ['Persian',              'فارسی',                     'IR'],
        'fi'           => ['Finnish',              'Suomi',                     'FI'],
        'fr_FR'        => ['French',               'Français',                  'FR'],
        'fr_BE'        => ['French (Belgium)',     'Français de Belgique',      'BE'],
        'fr_CA'        => ['French (Canada)',      'Français du Canada',        'CA'],
        'gd'           => ['Scottish Gaelic',      'Gàidhlig',                  'GB'],
        'gl_ES'        => ['Galician',             'Galego',                    'ES'],
        'gu'           => ['Gujarati',             'ગુજરાતી',                   'IN'],
        'haz'          => ['Hazaragi',             'هزارگی',                    'AF'],
        'he_IL'        => ['Hebrew',               'עברית',                     'IL'],
        'hi_IN'        => ['Hindi',                'हिन्दी',                    'IN'],
        'hr'           => ['Croatian',             'Hrvatski',                  'HR'],
        'hu_HU'        => ['Hungarian',            'Magyar',                    'HU'],
        'hy'           => ['Armenian',             'Հայերեն',                   'AM'],
        'id_ID'        => ['Indonesian',           'Bahasa Indonesia',          'ID'],
        'is_IS'        => ['Icelandic',            'Íslenska',                  'IS'],
        'it_IT'        => ['Italian',              'Italiano',                  'IT'],
        'ja'           => ['Japanese',             '日本語',                     'JP'],
        'jv_ID'        => ['Javanese',             'Basa Jawa',                 'ID'],
        'ka_GE'        => ['Georgian',             'ქართული',                   'GE'],
        'kk'           => ['Kazakh',               'Қазақша',                   'KZ'],
        'km'           => ['Khmer',                'ភាសាខ្មែរ',                 'KH'],
        'ko_KR'        => ['Korean',               '한국어',                     'KR'],
        'lo'           => ['Lao',                  'ລາວ',                       'LA'],
        'lt_LT'        => ['Lithuanian',           'Lietuvių',                  'LT'],
        'lv'           => ['Latvian',              'Latviešu',                  'LV'],
        'mk_MK'        => ['Macedonian',           'Македонски',                'MK'],
        'ml_IN'        => ['Malayalam',            'മലയാളം',                    'IN'],
        'mn'           => ['Mongolian',            'Монгол',                    'MN'],
        'mr'           => ['Marathi',              'मराठी',                     'IN'],
        'ms_MY'        => ['Malay',                'Bahasa Melayu',             'MY'],
        'my_MM'        => ['Burmese',              'မြန်မာ',                    'MM'],
        'nb_NO'        => ['Norwegian (Bokmål)',   'Norsk bokmål',              'NO'],
        'ne_NP'        => ['Nepali',               'नेपाली',                    'NP'],
        'nl_NL'        => ['Dutch',                'Nederlands',                'NL'],
        'nl_BE'        => ['Dutch (Belgium)',      'Nederlands (België)',       'BE'],
        'nn_NO'        => ['Norwegian (Nynorsk)',  'Norsk nynorsk',             'NO'],
        'oci'          => ['Occitan',              'Occitan',                   'FR'],
        'pl_PL'        => ['Polish',               'Polski',                    'PL'],
        'ps'           => ['Pashto',               'پښتو',                      'AF'],
        'pt_PT'        => ['Portuguese',           'Português',                 'PT'],
        'pt_BR'        => ['Portuguese (Brazil)',  'Português do Brasil',       'BR'],
        'ro_RO'        => ['Romanian',             'Română',                    'RO'],
        'ru_RU'        => ['Russian',              'Русский',                   'RU'],
        'si_LK'        => ['Sinhala',              'සිංහල',                     'LK'],
        'sk_SK'        => ['Slovak',               'Slovenčina',                'SK'],
        'sl_SI'        => ['Slovenian',            'Slovenščina',               'SI'],
        'sq'           => ['Albanian',             'Shqip',                     'AL'],
        'sr_RS'        => ['Serbian',              'Српски',                    'RS'],
        'sv_SE'        => ['Swedish',              'Svenska',                   'SE'],
        'sw'           => ['Swahili',              'Kiswahili',                 'KE'],
        'ta_IN'        => ['Tamil',                'தமிழ்',                     'IN'],
        'te'           => ['Telugu',               'తెలుగు',                    'IN'],
        'th'           => ['Thai',                 'ไทย',                       'TH'],
        'tl'           => ['Tagalog',              'Tagalog',                   'PH'],
        'tr_TR'        => ['Turkish',              'Türkçe',                    'TR'],
        'ug_CN'        => ['Uyghur',               'ئۇيغۇرچە',                  'CN'],
        'uk'           => ['Ukrainian',            'Українська',                'UA'],
        'ur'           => ['Urdu',                 'اردو',                      'PK'],
        'uz_UZ'        => ['Uzbek',                'Oʻzbekcha',                 'UZ'],
        'vi'           => ['Vietnamese',           'Tiếng Việt',                'VN'],
        'zh_CN'        => ['Chinese (China)',      '简体中文',                   'CN'],
        'zh_TW'        => ['Chinese (Taiwan)',     '繁體中文',                   'TW'],
        'zh_HK'        => ['Chinese (Hong Kong)',  '香港中文',                   'HK'],
    ];

    // Merge: installed locales first, then remaining catalog sorted by name
    $seen = [];
    $result = [];
    foreach ($installed as $code) {
        if (isset($catalog[$code])) {
            list($name, $native, $country) = $catalog[$code];
            $result[] = ['code' => $code, 'name' => $name, 'native' => $native, 'country' => $country];
            $seen[$code] = true;
        } else {
            // Unknown locale — use code as display name
            $result[] = ['code' => $code, 'name' => $code, 'native' => '', 'country' => ''];
            $seen[$code] = true;
        }
    }
    // Sort remaining by English name
    $remaining = [];
    foreach ($catalog as $code => $info) {
        if (!isset($seen[$code])) {
            $remaining[$code] = $info;
        }
    }
    uasort($remaining, function ($a, $b) {
        return strcasecmp($a[0], $b[0]);
    });
    foreach ($remaining as $code => $info) {
        list($name, $native, $country) = $info;
        $result[] = ['code' => $code, 'name' => $name, 'native' => $native, 'country' => $country];
    }

    $cache = $result;
    return $result;
}

/**
 * Convert a 2-letter country code to a Unicode flag emoji.
 *
 * @param string $country Two-letter ISO country code (e.g. 'BG')
 * @return string Flag emoji or empty string
 */
function fluentor_country_to_flag($country)
{
    if (strlen($country) !== 2) {
        return '';
    }
    $country = strtoupper($country);
    // Regional indicator symbols: U+1F1E6 to U+1F1FF
    // A = U+1F1E6, so each letter offset from 'A'
    $flag = '';
    for ($i = 0; $i < 2; $i++) {
        $code_point = 0x1F1E6 + (ord($country[$i]) - ord('A'));
        $flag .= mb_chr($code_point, 'UTF-8');
    }
    return $flag;
}

/**
 * Look up a locale's display name and flag from the catalog.
 * Handles short codes (e.g. 'id' → 'id_ID', 'ar' → 'ar') by fuzzy matching.
 *
 * @param string $locale Locale code (e.g. 'bg_BG', 'id', 'ca')
 * @return array [name, flag_emoji]
 */
function fluentor_get_locale_info($locale)
{
    $catalog = fluentor_get_available_translation_locales();
    // Exact match first
    foreach ($catalog as $entry) {
        if ($entry['code'] === $locale) {
            return [
                'name' => $entry['name'],
                'flag' => !empty($entry['country']) ? fluentor_country_to_flag($entry['country']) : '',
            ];
        }
    }
    // Try matching 2-letter language code (e.g. 'id' matches 'id_ID')
    $parts = explode('_', $locale, 2);
    $lang = strtolower($parts[0]);
    if (strlen($lang) === 2 && !isset($parts[1])) {
        foreach ($catalog as $entry) {
            $entry_lang = strtolower(explode('_', $entry['code'], 2)[0]);
            if ($entry_lang === $lang) {
                return [
                    'name' => $entry['name'],
                    'flag' => !empty($entry['country']) ? fluentor_country_to_flag($entry['country']) : '',
                ];
            }
        }
    }
    // Fallback: use locale code as name
    return ['name' => $locale, 'flag' => ''];
}


