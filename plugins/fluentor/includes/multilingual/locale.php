<?php

/**
 * Multilingual — Front-end locale switching per language
 *
 * Makes WordPress load the current language's locale (for example bg_BG on
 * /bg/ URLs) so every gettext string — the theme's patterns and templates,
 * WooCommerce, other plugins — renders in that language. Elementor content is
 * stored as data and never needed this, but on block themes most of the
 * visible chrome (header, footer, Woo cart/checkout text) is gettext.
 *
 * The language is read from the URL alone (fluentor_get_language_from_request_url_state()),
 * never from fluentor_get_current_language(): determine_locale fires on the
 * first translated string — since WordPress 6.7 translations load just in
 * time, often before the query is parsed — and that function's static cache
 * would otherwise remember the wrong language for the rest of the request.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only request inspection to choose a display locale; no state changes.

/**
 * Return the locale the current front-end request should render in, or ''
 * to leave WordPress's own locale untouched.
 *
 * The default language always keeps the site's own locale, so single-language
 * sites and default-language pages are never affected.
 *
 * @return string
 */
function fluentor_get_request_frontend_locale()
{
    static $resolved = null;
    static $resolving = false;

    // Set by fluentor_correct_frontend_locale_after_parse() once the request
    // language is known for certain; wins over the early URL-only answer.
    if (isset($GLOBALS['fluentor_frontend_locale_override']) && is_string($GLOBALS['fluentor_frontend_locale_override'])) {
        return $GLOBALS['fluentor_frontend_locale_override'];
    }
    if ($resolved !== null) {
        return $resolved;
    }
    // Loading the settings calls get_locale(), which re-enters the locale
    // filter. Answer '' (no change) while the outer call is still resolving.
    if ($resolving) {
        return '';
    }
    $resolving = true;
    $locale = fluentor_resolve_request_frontend_locale();
    $resolving = false;

    // Only cache once the plugin's settings helpers are loaded; a call that
    // arrives earlier must not pin the "no change" answer for the request.
    if (function_exists('fluentor_get_language_from_request_url_state')) {
        $resolved = $locale;
    }

    return $locale;
}

/**
 * Work out the front-end locale for this request (uncached).
 *
 * @return string
 */
function fluentor_resolve_request_frontend_locale()
{
    if (!function_exists('fluentor_get_language_from_request_url_state') || !function_exists('fluentor_is_native_multilingual_runtime_enabled')) {
        return '';
    }
    if (!fluentor_is_native_multilingual_runtime_enabled()) {
        return '';
    }
    // wp-admin (including admin-ajax) uses the user's admin language. Editor
    // REST calls that ask for the user's locale keep it too.
    if (is_admin() || (defined('WP_CLI') && WP_CLI)) {
        return '';
    }
    // wp.apiFetch() adds _locale=user to every call; a front-end page's call
    // also carries fluentor_lang (see fluentor_add_api_fetch_language_middleware()).
    if (isset($_GET['_locale']) && sanitize_key(wp_unslash($_GET['_locale'])) === 'user' && !isset($_GET['fluentor_lang'])) {
        return '';
    }
    if (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php') {
        return '';
    }

    $language_code = fluentor_get_language_from_request_url_state();
    // Plain permalinks (and some generated links) carry the language as a
    // query argument instead of a path prefix.
    if ($language_code === '' && isset($_GET['fluentor_lang'])) {
        $candidate = sanitize_key(wp_unslash($_GET['fluentor_lang']));
        $language_code = fluentor_language_exists($candidate) ? $candidate : '';
    }
    if ($language_code === '') {
        $language_code = fluentor_get_background_request_language();
    }
    if ($language_code === '' || $language_code === fluentor_get_default_language()) {
        return '';
    }

    $language = fluentor_get_language($language_code);
    $locale = $language && !empty($language['locale']) ? (string) $language['locale'] : '';
    $locale = preg_replace('/[^A-Za-z0-9_@-]/', '', str_replace('-', '_', $locale));

    /**
     * Filters the locale Fluentor applies to a front-end request.
     *
     * Return '' to keep WordPress's own locale for this request.
     *
     * @param string $locale        Locale for the request's language (e.g. bg_BG).
     * @param string $language_code Fluentor language code (e.g. bg).
     */
    return (string) apply_filters('fluentor_frontend_locale', (string) $locale, $language_code);
}

/**
 * determine_locale / locale filter: swap in the request language's locale.
 *
 * @param string $locale Locale WordPress resolved.
 * @return string
 */
function fluentor_filter_frontend_locale($locale)
{
    $frontend_locale = fluentor_get_request_frontend_locale();
    return $frontend_locale !== '' ? $frontend_locale : $locale;
}
// determine_locale drives every load_*textdomain() call; locale covers code
// that reads get_locale() directly (html lang attribute, some plugins).
add_filter('determine_locale', 'fluentor_filter_frontend_locale', 20);
add_filter('locale', 'fluentor_filter_frontend_locale', 20);

/**
 * Cookie holding the language of the page the visitor last opened.
 */
define('FLUENTOR_REQUEST_LANGUAGE_COOKIE', 'fluentor_request_lang');

/**
 * Return whether this is a request a page makes in the background: the REST
 * API (WooCommerce's cart and checkout blocks use the Store API) or
 * WooCommerce's wc-ajax endpoints. Their URLs carry no language, so the
 * language comes from the page that sent them.
 *
 * @return bool
 */
function fluentor_is_background_frontend_request()
{
    if (isset($_GET['wc-ajax']) || isset($_GET['rest_route'])) {
        return true;
    }
    if (!function_exists('rest_get_url_prefix')) {
        return false;
    }

    $home_path = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
    $rest_path = $home_path . trim(rest_get_url_prefix(), '/') . '/';
    return strpos(trailingslashit(fluentor_get_request_path()), $rest_path) === 0;
}

/**
 * Return the language of the page that sent a background request, or ''.
 *
 * Read from the fluentor_lang argument the page adds to its API and wc-ajax
 * calls, then from the cookie the page sets (for scripts that call the API
 * with fetch() directly). The cookie is ignored for requests that ask for the
 * user's locale (the block editor, wp-admin screens).
 *
 * @return string
 */
function fluentor_get_background_request_language()
{
    if (!fluentor_is_background_frontend_request()) {
        return '';
    }

    $candidates = [];
    if (isset($_GET['fluentor_lang'])) {
        $candidates[] = sanitize_key(wp_unslash($_GET['fluentor_lang']));
    }
    if (!isset($_GET['_locale']) && isset($_COOKIE[FLUENTOR_REQUEST_LANGUAGE_COOKIE])) {
        $candidates[] = sanitize_key(wp_unslash($_COOKIE[FLUENTOR_REQUEST_LANGUAGE_COOKIE]));
    }
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && fluentor_language_exists($candidate)) {
            return $candidate;
        }
    }

    return '';
}

/**
 * Tell background requests which language the page is in.
 *
 * Sets the cookie on every front-end page (from JavaScript, so it also works
 * on cached pages) and adds fluentor_lang to WordPress API calls, which keeps
 * cached REST responses apart per language.
 *
 * @return void
 */
function fluentor_print_background_request_language_script()
{
    if (is_admin() || !function_exists('fluentor_is_native_multilingual_runtime_enabled') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }
    $language_code = fluentor_get_current_language();
    if (!fluentor_language_exists($language_code)) {
        return;
    }

    $cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
    wp_print_inline_script_tag(sprintf(
        'try{document.cookie=%s+"="+%s+";path="+%s+";SameSite=Lax"}catch(e){}',
        wp_json_encode(FLUENTOR_REQUEST_LANGUAGE_COOKIE),
        wp_json_encode($language_code),
        wp_json_encode($cookie_path)
    ));
}
add_action('wp_head', 'fluentor_print_background_request_language_script', 1);

/**
 * Add the page language to every wp.apiFetch() call made on the page.
 *
 * @return void
 */
function fluentor_add_api_fetch_language_middleware()
{
    if (is_admin() || !wp_script_is('wp-api-fetch', 'registered')) {
        return;
    }
    if (!function_exists('fluentor_is_native_multilingual_runtime_enabled') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }
    $language_code = fluentor_get_current_language();
    if (!fluentor_language_exists($language_code)) {
        return;
    }

    $script = sprintf(
        '(function(l,r){if(!window.wp||!wp.apiFetch||!wp.url){return;}wp.apiFetch.use(function(o,n){var k=o.url?"url":(o.path?"path":"");if(!k||(k==="url"&&o.url.indexOf(r)!==0)||wp.url.hasQueryArg(o[k],"fluentor_lang")){return n(o);}var c=Object.assign({},o);c[k]=wp.url.addQueryArgs(o[k],{fluentor_lang:l});return n(c);});})(%s,%s);',
        wp_json_encode($language_code),
        wp_json_encode(get_rest_url())
    );
    wp_add_inline_script('wp-api-fetch', $script, 'after');
}
add_action('wp_enqueue_scripts', 'fluentor_add_api_fetch_language_middleware', 20);

/**
 * Add the page language to WooCommerce's wc-ajax URLs (classic cart and
 * checkout updates, cart fragments).
 *
 * @param string $url wc-ajax endpoint URL.
 * @return string
 */
function fluentor_localize_woocommerce_ajax_endpoint($url)
{
    if (is_admin() || !function_exists('fluentor_is_native_multilingual_runtime_enabled') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return $url;
    }
    $language_code = fluentor_get_current_language();
    if (!fluentor_language_exists($language_code) || $language_code === fluentor_get_default_language()) {
        return $url;
    }
    // Appended by hand: add_query_arg() would encode the %%endpoint%%
    // placeholder WooCommerce's scripts replace.
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'fluentor_lang=' . rawurlencode($language_code);
}
add_filter('woocommerce_ajax_get_endpoint', 'fluentor_localize_woocommerce_ajax_endpoint');

/**
 * Safety net: once WordPress has parsed the request, make sure the active
 * locale matches the page's language, and switch it if not.
 *
 * The early, URL-only decision above can miss: an unusual URL setup, or a
 * translation loaded before Fluentor could decide. By the `wp` action the
 * page's language is known for certain (the same answer the template, menu
 * and Woo page swaps use), so any mismatch is corrected with
 * switch_to_locale(), which reloads every loaded text domain in the new
 * locale before the page renders.
 *
 * @return void
 */
function fluentor_correct_frontend_locale_after_parse()
{
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || !function_exists('switch_to_locale')) {
        return;
    }
    if (!function_exists('fluentor_is_native_multilingual_runtime_enabled') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    $language_code = fluentor_get_current_language();
    $wanted = '';
    if (fluentor_language_exists($language_code) && $language_code !== fluentor_get_default_language()) {
        $language = fluentor_get_language($language_code);
        $wanted = $language && !empty($language['locale']) ? preg_replace('/[^A-Za-z0-9_@-]/', '', str_replace('-', '_', (string) $language['locale'])) : '';
        $wanted = (string) apply_filters('fluentor_frontend_locale', (string) $wanted, $language_code);
    }

    $decided = fluentor_get_request_frontend_locale();
    $GLOBALS['fluentor_frontend_locale_source'] = 'url';
    if ($wanted === $decided) {
        return;
    }

    // Switch first (switch_to_locale() is a no-op when determine_locale()
    // already reports the target), then pin the corrected answer.
    if ($wanted !== '') {
        switch_to_locale($wanted);
    } else {
        $GLOBALS['fluentor_frontend_locale_override'] = '';
        switch_to_locale(determine_locale());
    }
    $GLOBALS['fluentor_frontend_locale_override'] = $wanted;
    $GLOBALS['fluentor_frontend_locale_source'] = 'corrected';

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Corrected the front-end locale after parsing the request.', 'INFO', [
            'language' => $language_code,
            'early_locale' => $decided,
            'locale' => $wanted,
            'request_path' => fluentor_get_request_path(),
            'home_path' => (string) wp_parse_url(home_url('/'), PHP_URL_PATH),
        ]);
    }
}
add_action('wp', 'fluentor_correct_frontend_locale_after_parse', 0);

/**
 * Record which translation files WordPress loads for WooCommerce this request,
 * for the admin diagnostic below. load_translation_file (WP 6.5+) reports the
 * file actually read, including a preferred .l10n.php sibling of the .mo.
 *
 * @param string $file   Translation file WordPress is about to read.
 * @param string $domain Text domain.
 * @param string $locale Locale.
 * @return string
 */
function fluentor_record_woocommerce_translation_file($file, $domain = '', $locale = '')
{
    if ($domain === 'woocommerce' && is_string($file)) {
        $GLOBALS['fluentor_woocommerce_translation_files'][] = $locale . ':' . str_replace(wp_normalize_path(WP_CONTENT_DIR), 'wp-content', wp_normalize_path($file)) . (file_exists($file) ? '' : '(missing)');
    }
    return $file;
}
add_filter('load_translation_file', 'fluentor_record_woocommerce_translation_file', 999, 3);

/**
 * For administrators, print how the page's locale was chosen as an HTML
 * comment, with a WooCommerce sample string, so wrong-language reports can be
 * checked with View Source. Page caches normally skip logged-in users, so
 * visitors never receive it.
 *
 * @return void
 */
function fluentor_print_frontend_locale_diagnostic()
{
    if (!is_user_logged_in() || !current_user_can('manage_options') || is_admin()) {
        return;
    }
    if (!function_exists('fluentor_is_native_multilingual_runtime_enabled') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    $parts = [
        'language=' . fluentor_get_current_language(),
        'locale=' . determine_locale(),
        'via=' . (isset($GLOBALS['fluentor_frontend_locale_source']) ? (string) $GLOBALS['fluentor_frontend_locale_source'] : 'url'),
    ];
    if (function_exists('fluentor_is_woocommerce_active') && fluentor_is_woocommerce_active()) {
        // phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.TextDomainMismatch -- Deliberately samples WooCommerce's own translation to show which file is active.
        $parts[] = 'woocommerce_sample=' . translate('Add to cart', 'woocommerce');
        $files = isset($GLOBALS['fluentor_woocommerce_translation_files']) ? (array) $GLOBALS['fluentor_woocommerce_translation_files'] : [];
        $parts[] = 'woocommerce_files=' . (empty($files) ? 'none' : implode(',', array_unique($files)));
        if (function_exists('fluentor_find_translation_override_mo')) {
            $override = fluentor_find_translation_override_mo('woocommerce', determine_locale(), '');
            $parts[] = 'fluentor_override=' . ($override !== '' ? str_replace(wp_normalize_path(WP_CONTENT_DIR), 'wp-content', wp_normalize_path($override)) : 'none');
        }
    }

    echo "\n<!-- Fluentor locale: " . esc_html(implode(' ', $parts)) . " -->\n";
}
add_action('wp_footer', 'fluentor_print_frontend_locale_diagnostic', 999);

/**
 * Return the text domains whose missing language packs are worth flagging:
 * WordPress core, the active theme (and parent), and WooCommerce.
 *
 * @return array<string,array{label:string,type:string,domain:string}>
 */
function fluentor_get_locale_pack_targets()
{
    $targets = [
        'core' => ['label' => __('WordPress core', 'fluentor'), 'type' => 'core', 'domain' => 'default'],
    ];

    $themes = array_unique(array_filter([get_stylesheet(), get_template()]));
    foreach ($themes as $theme_slug) {
        $theme = wp_get_theme($theme_slug);
        if (!$theme->exists()) {
            continue;
        }
        $domain = (string) $theme->get('TextDomain');
        $targets['theme:' . $theme_slug] = [
            'label' => (string) $theme->get('Name'),
            'type' => 'theme',
            'domain' => $domain !== '' ? $domain : $theme_slug,
        ];
    }

    if (function_exists('fluentor_is_woocommerce_active') && fluentor_is_woocommerce_active()) {
        $targets['plugin:woocommerce'] = ['label' => 'WooCommerce', 'type' => 'plugin', 'domain' => 'woocommerce'];
    }

    return $targets;
}

/**
 * Whether any compiled translation file exists for a text domain + locale in
 * the standard WordPress language folders or Fluentor's override folder.
 *
 * @param string $type   core|theme|plugin.
 * @param string $domain Text domain.
 * @param string $locale Locale.
 * @return bool
 */
function fluentor_locale_pack_exists($type, $domain, $locale)
{
    $base = $type === 'core' ? $locale : $domain . '-' . $locale;
    $dirs = [
        $type === 'core' ? WP_LANG_DIR : trailingslashit(WP_LANG_DIR) . ($type === 'theme' ? 'themes' : 'plugins'),
    ];
    if ($type === 'theme') {
        // Themes may ship their own translations as {locale}.mo.
        $theme_dir = trailingslashit(get_stylesheet_directory()) . 'languages';
        foreach (['.mo', '.l10n.php'] as $suffix) {
            if (file_exists(trailingslashit($theme_dir) . $locale . $suffix)) {
                return true;
            }
        }
    }
    if (defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
        $dirs[] = trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . ($type === 'core' ? 'wordpress' : ($type === 'theme' ? 'themes' : 'plugins'));
    }

    foreach ($dirs as $dir) {
        foreach (['.mo', '.l10n.php'] as $suffix) {
            $name = $type === 'core' && strpos($dir, 'fluentor') !== false ? 'core-' . $locale : $base;
            if (file_exists(trailingslashit($dir) . $name . $suffix)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Return missing language packs per non-default language.
 *
 * @return array<string,array{language:string,locale:string,missing:string[]}>
 */
function fluentor_get_missing_locale_packs()
{
    $missing = [];
    $default = fluentor_get_default_language();
    $targets = fluentor_get_locale_pack_targets();

    foreach (fluentor_get_languages() as $language) {
        if (empty($language['code']) || $language['code'] === $default || empty($language['locale'])) {
            continue;
        }
        $locale = (string) $language['locale'];
        // English variants ship as the source strings; nothing to install.
        if ($locale === 'en_US') {
            continue;
        }
        $labels = [];
        foreach ($targets as $target) {
            if (!fluentor_locale_pack_exists($target['type'], $target['domain'], $locale)) {
                $labels[] = $target['label'];
            }
        }
        if (!empty($labels)) {
            $missing[$language['code']] = [
                'language' => function_exists('fluentor_get_language_display_name') ? fluentor_get_language_display_name($language) : (string) $language['name'],
                'locale' => $locale,
                'missing' => $labels,
            ];
        }
    }

    return $missing;
}

/**
 * On Fluentor's own admin screens, warn when a language's locale has no
 * language pack for core, the theme or WooCommerce — those strings would stay
 * in the source language on that language's pages.
 *
 * @return void
 */
function fluentor_render_missing_locale_pack_notice()
{
    if (!current_user_can('manage_options') || !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || strpos((string) $screen->id, 'fluentor') === false) {
        return;
    }

    $missing = fluentor_get_missing_locale_packs();
    if (empty($missing)) {
        return;
    }

    echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Some languages are missing translation files.', 'fluentor') . '</strong> ';
    echo esc_html__('Fluentor switches each language\'s pages to its locale, so theme and plugin text appears in that language only when its translation files are installed:', 'fluentor') . '</p><ul style="list-style:disc;margin-left:20px;">';
    foreach ($missing as $entry) {
        /* translators: 1: language name, 2: locale code, 3: comma-separated list of components (WordPress core, theme name, WooCommerce) */
        echo '<li>' . esc_html(sprintf(__('%1$s (%2$s): %3$s', 'fluentor'), $entry['language'], $entry['locale'], implode(', ', $entry['missing']))) . '</li>';
    }
    echo '</ul><p>' . sprintf(
        /* translators: 1: opening link tag to the Translation Files screen, 2: closing link tag, 3: opening link tag to Dashboard > Updates */
        esc_html__('Install them from %1$sFluentor → Translation Files%2$s, or add the language under Settings → General and run %3$sDashboard → Updates%2$s.', 'fluentor'),
        '<a href="' . esc_url(admin_url('admin.php?page=fluentor-translation-files')) . '">',
        '</a>',
        '<a href="' . esc_url(admin_url('update-core.php')) . '">'
    ) . '</p></div>';
}
add_action('admin_notices', 'fluentor_render_missing_locale_pack_notice');
