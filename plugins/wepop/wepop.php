<?php
/*
Plugin Name: WePOP – Gutenberg Gallery & Video Lightbox
Plugin URI: https://wedok.jp/tools/wepop/
Description: Lightweight popup plugin for WordPress. Supports images, MP4, MOV, YouTube, and Vimeo with pure JavaScript — no jQuery required.
Version: 1.6.9
Author: WeDOK (Kazuhiro Konta)
Author URI: https://wedok.jp
Text Domain: wepop
Domain Path: /languages
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

if (!defined('ABSPATH')) exit;

define('WEPOP_VERSION', '1.6.9');

require_once plugin_dir_path(__FILE__) . 'includes/config.php';

/**
 * Asset filename suffix: minified in production, source when SCRIPT_DEBUG is on.
 */
function wepop_asset_suffix() {
    return (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) ? '' : '-min';
}

/**
 * Allowed language option values (settings).
 *
 * @return string[]
 */
function wepop_allowed_languages() {
    return array('auto', 'ja', 'en', 'fr', 'de', 'es', 'zh_CN', 'it_IT', 'ko_KR', 'pt_BR');
}

/**
 * Map a WePOP language option (manual) to a packaged .mo locale suffix.
 * IMPORTANT: keys must match settings <option value> and file names in /languages/.
 *
 * @return array<string, string>
 */
function wepop_manual_language_map() {
    return array(
        'ja'    => 'ja_JP',
        'en'    => 'en_US',
        'fr'    => 'fr',
        'de'    => 'de',
        'es'    => 'es',
        'zh_CN' => 'zh_CN',
        'it_IT' => 'it_IT',
        'ko_KR' => 'ko_KR',
        'pt_BR' => 'pt_BR',
    );
}

/**
 * Map a WordPress locale to a WePOP .mo locale suffix, or null if unsupported (English source strings).
 *
 * @param string $wp_locale WordPress locale (e.g. en_US, ja).
 * @return string|null
 */
function wepop_map_wp_locale_to_pack($wp_locale) {
    $wp_locale = str_replace('-', '_', (string) $wp_locale);

    $exact = array(
        'ja'      => 'ja_JP',
        'ja_JP'   => 'ja_JP',
        'en'      => 'en_US',
        'en_US'   => 'en_US',
        'en_GB'   => 'en_US',
        'en_AU'   => 'en_US',
        'en_CA'   => 'en_US',
        'en_NZ'   => 'en_US',
        'fr'      => 'fr',
        'fr_FR'   => 'fr',
        'fr_CA'   => 'fr',
        'fr_BE'   => 'fr',
        'de'      => 'de',
        'de_DE'   => 'de',
        'de_AT'   => 'de',
        'de_CH'   => 'de',
        'es'      => 'es',
        'es_ES'   => 'es',
        'es_MX'   => 'es',
        'es_AR'   => 'es',
        'es_CL'   => 'es',
        'es_CO'   => 'es',
        'zh_CN'   => 'zh_CN',
        'zh_Hans' => 'zh_CN',
        'it'      => 'it_IT',
        'it_IT'   => 'it_IT',
        'ko'      => 'ko_KR',
        'ko_KR'   => 'ko_KR',
        'pt_BR'   => 'pt_BR',
    );

    if (isset($exact[$wp_locale])) {
        return $exact[$wp_locale];
    }

    if (strpos($wp_locale, 'en_') === 0) {
        return 'en_US';
    }
    if (strpos($wp_locale, 'ja') === 0) {
        return 'ja_JP';
    }
    if (strpos($wp_locale, 'fr_') === 0) {
        return 'fr';
    }
    if (strpos($wp_locale, 'de_') === 0) {
        return 'de';
    }
    if (strpos($wp_locale, 'es_') === 0) {
        return 'es';
    }
    if (strpos($wp_locale, 'it_') === 0) {
        return 'it_IT';
    }
    if (strpos($wp_locale, 'ko') === 0) {
        return 'ko_KR';
    }
    if ($wp_locale === 'pt_BR' || strpos($wp_locale, 'pt_BR') === 0) {
        return 'pt_BR';
    }

    return null;
}

/**
 * Resolve which .mo locale pack to load from the language setting.
 *
 * @param string $language Setting value: auto|ja|en|...
 * @return string|null Pack suffix (e.g. ja_JP), or null for English source strings.
 */
function wepop_resolve_textdomain_locale($language) {
    $language = is_string($language) ? $language : 'auto';

    if ($language === 'auto' || $language === '') {
        $wp_locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        return wepop_map_wp_locale_to_pack($wp_locale);
    }

    $map = wepop_manual_language_map();
    if (isset($map[$language])) {
        return $map[$language];
    }

    // Invalid manual value: do not force Japanese; fall back to English source strings.
    return null;
}

/**
 * Load plugin translations.
 * - auto: follow WordPress locale (unsupported locales → English msgid)
 * - manual: fixed language from settings (existing installs keep their saved value)
 */
function wepop_load_textdomain() {

    $options  = get_option('wedok_pop_settings', array());
    $language = isset($options['language']) ? $options['language'] : 'auto';
    $locale   = wepop_resolve_textdomain_locale($language);

    if ($locale === null || $locale === '') {
        return;
    }

    $mo_path = plugin_dir_path(__FILE__) . 'languages/wepop-' . $locale . '.mo';

    if (file_exists($mo_path)) {
        load_textdomain('wepop', $mo_path);
    }
}
add_action('init', 'wepop_load_textdomain');


/**
 * Plugin activation defaults
 */
function wepop_activate() {
    $defaults = array(
        'show_alt_text'        => false,
        'group_mode'           => 'gallery',
        'language'             => 'auto',
        'popup_on_front_home'  => false,
    );

    if (!get_option('wedok_pop_settings')) {
        add_option('wedok_pop_settings', $defaults);
    }

    if (!get_option('wepop_disabled_links')) {
        add_option('wepop_disabled_links', array());
    }
}
register_activation_hook(__FILE__, 'wepop_activate');


/**
 * Add data-wepop attribute to image links
 */
function wepop_add_attribute($content) {

    $pattern = '/<a\s+[^>]*href=("|\')(.*?\.(jpg|jpeg|png|gif|webp|svg|avif))\1[^>]*>/i';

    $content = preg_replace_callback($pattern, function ($m) {
        return (strpos($m[0], 'data-wepop') === false)
            ? str_replace('<a ', '<a data-wepop ', $m[0])
            : $m[0];
    }, $content);

    return $content;
}
add_filter('the_content', 'wepop_add_attribute');


/**
 * Enqueue front-end scripts
 */
function wepop_enqueue_scripts() {

    if (!wepop_should_apply()) return;

    wp_enqueue_script(
        'wepop-script',
        plugins_url('js/popup' . wepop_asset_suffix() . '.js', __FILE__),
        array(),
        WEPOP_VERSION,
        true
    );

    wp_register_style(
        'wepop-style',
        plugins_url('css/popup' . wepop_asset_suffix() . '.css', __FILE__),
        array(),
        WEPOP_VERSION
    );

    $options  = get_option('wedok_pop_settings', array());
    $disabled = get_option('wepop_disabled_links', array());

    wp_localize_script(
        'wepop-script',
        'wedokPopSettings',
        array(
            'showAltText'         => !empty($options['show_alt_text']),
            'groupMode'           => isset($options['group_mode']) ? $options['group_mode'] : 'gallery',
            'language'            => isset($options['language']) ? $options['language'] : 'auto',
            'disabledLinks'       => is_array($disabled) ? $disabled : array(),
            'popupOnFrontHome'    => !empty($options['popup_on_front_home']),
            'closePopupLabel'     => __('Close popup', 'wepop'),
            'previousImageLabel'  => __('Previous image', 'wepop'),
            'nextImageLabel'      => __('Next image', 'wepop'),
        )
    );
}
add_action('wp_enqueue_scripts', 'wepop_enqueue_scripts');


/**
 * Force styles to print
 */
function wepop_print_styles() {
    if (wp_style_is('wepop-style', 'registered')) {
        wp_print_styles('wepop-style');
    }
}
add_action('wp_footer', 'wepop_print_styles');


/**
 * Conditions for applying popup
 */
function wepop_should_apply() {
    $options = wp_parse_args(
        get_option('wedok_pop_settings', array()),
        array('popup_on_front_home' => false)
    );

    /*
     * Front page and blog home: static front is still is_page(); evaluate first so
     * popup_on_front_home off does not load scripts there.
     */
    if (is_front_page() || is_home()) {
        return !empty($options['popup_on_front_home']);
    }

    if (is_page() || is_single()) {
        return true;
    }

    return false;
}


/**
 * Editor assets (Gutenberg)
 */
function wepop_editor_assets() {

    wp_enqueue_script(
        'wepop-editor',
        plugins_url('js/editor' . wepop_asset_suffix() . '.js', __FILE__),
        array('wp-hooks', 'wp-block-editor', 'wp-editor', 'wp-element', 'wp-components'),
        WEPOP_VERSION,
        true
    );

    wp_localize_script(
        'wepop-editor',
        'wepopEditorText',
        array(
            'panelTitle'   => __('WePOP Setting', 'wepop'),
            'disableLabel' => __('Disable Popup', 'wepop'),
        )
    );
}
add_action('enqueue_block_editor_assets', 'wepop_editor_assets');


/**
 * REST API endpoint
 */
add_action('rest_api_init', function () {
    register_rest_route('wepop/v1', '/disable', array(
        'methods'             => 'POST',
        'callback'            => 'wepop_disable_link',
        'permission_callback' => function () {
            return current_user_can('edit_posts');
        },
        'args'                => array(
            'url' => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
            ),
            'disable' => array(
                'required'          => true,
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
            ),
        ),
    ));
});


/**
 * Disable popup per-link
 */
function wepop_disable_link($req) {

    $url     = esc_url_raw($req->get_param('url'));
    $disable = (bool) $req->get_param('disable');
    $list    = get_option('wepop_disabled_links', array());

    if (!is_array($list)) {
        $list = array();
    }

    if ($disable) {
        if (!in_array($url, $list, true)) {
            $list[] = $url;
        }
    } else {
        $list = array_filter($list, function ($v) use ($url) {
            return $v !== $url;
        });
    }

    $list = array_values($list);
    update_option('wepop_disabled_links', $list);

    return rest_ensure_response(array(
        'success'        => true,
        'url'            => $url,
        'disabled_links' => $list,
    ));
}

?>
