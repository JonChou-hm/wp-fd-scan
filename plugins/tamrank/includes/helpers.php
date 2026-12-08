<?php
/**
 * Tam Rank™ Helper Functions
 */

if (!defined('ABSPATH')) {
    exit;
}





/**
 * mbstring polyfills. The content/schema parsers use mb_* functions; on the rare
 * host without the mbstring extension these calls would fatal. Defined only when
 * the real functions are absent, so on normal hosts this block is a no-op. The
 * fallbacks are byte-oriented (not multibyte-correct) but prevent a hard crash.
 */
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        return strlen((string) $string);
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) {
        return strtolower((string) $string);
    }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($string, $encoding = null) {
        return strtoupper((string) $string);
    }
}
if (!function_exists('mb_encode_numericentity')) {
    function mb_encode_numericentity($string, $map = array(), $encoding = null, $hex = false) {
        return (string) $string;
    }
}

/**
 * Load UTF-8 HTML into a DOMDocument without losing its characters.
 *
 * libxml reads HTML as ISO-8859-1 unless told otherwise. With the real
 * mb_encode_numericentity() every non-ASCII character becomes an entity first,
 * as before. Without mbstring (the polyfill above passes the text through) the
 * encoding is declared up front instead, so the text is not garbled.
 *
 * @since 1.3.11
 * @param DOMDocument $doc  Document to load into.
 * @param string      $html UTF-8 HTML.
 * @return bool Whether libxml parsed it.
 */
function tamrank_dom_load_html(DOMDocument $doc, $html) {
    static $echte_mb = null;
    if (null === $echte_mb) {
        $echte_mb = function_exists('mb_encode_numericentity') && (new ReflectionFunction('mb_encode_numericentity'))->isInternal();
    }
    $html = (string) $html;
    $html = $echte_mb
        ? mb_encode_numericentity($html, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8')
        : '<?xml encoding="UTF-8">' . $html;
    return @$doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- real-world HTML is never valid.
}

/**
 * Get meta title for post
 */
function tam_rank_get_meta_title($post_id = null) {
    if (!$post_id) {
        global $post;
        $post_id = $post ? $post->ID : 0;
    }
    
    if (!$post_id) {
        return '';
    }
    
    $meta_title = get_post_meta($post_id, '_tam_rank_meta_title', true);
    
    if (empty($meta_title)) {
        $meta_title = get_the_title($post_id);
    }
    
    return $meta_title;
}

/**
 * Get meta description for post
 */
function tam_rank_get_meta_description($post_id = null) {
    if (!$post_id) {
        global $post;
        $post_id = $post ? $post->ID : 0;
    }
    
    if (!$post_id) {
        return '';
    }
    
    return get_post_meta($post_id, '_tam_rank_meta_description', true);
}


/**
 * Check if post is noindex
 */
function tam_rank_is_noindex($post_id = null) {
    if (!$post_id) {
        global $post;
        $post_id = $post ? $post->ID : 0;
    }
    
    if (!$post_id) {
        return false;
    }
    
    return get_post_meta($post_id, '_tam_rank_noindex', true) === '1';
}

/**
 * Check if post is nofollow
 */
function tam_rank_is_nofollow($post_id = null) {
    if (!$post_id) {
        global $post;
        $post_id = $post ? $post->ID : 0;
    }
    
    if (!$post_id) {
        return false;
    }
    
    return get_post_meta($post_id, '_tam_rank_nofollow', true) === '1';
}



/**
 * Controleer of TamRank PRO actief is
 *
 * Wrapper rond licentiecontrole zodat nieuwe modules (zoals WebP) hierop kunnen steunen
 *
 * @return bool
 */
// Guarded: tamrank_is_pro() is also aliased in includes/license-helpers.php.
// Without this guard a load path where license-helpers.php loads first would
// fatal on redeclare. Both definitions resolve to tam_rank_premium_active.
if (!function_exists('tamrank_is_pro')) {
    function tamrank_is_pro() {
        if (function_exists('tam_rank_license_active')) {
            return tam_rank_license_active();
        }
        return false; // fallback: treated as free
    }
}




/**
 * Get plugin settings
 */
function tam_rank_get_settings() {
    return function_exists('tam_rank_cached_option')
        ? tam_rank_cached_option('tam_rank_general_settings', array())
        : get_option('tam_rank_general_settings', array());
}

/**
 * Get sitemap settings
 */
function tam_rank_get_sitemap_settings() {
    return function_exists('tam_rank_cached_option')
        ? tam_rank_cached_option('tam_rank_sitemap_settings', array())
        : get_option('tam_rank_sitemap_settings', array());
}






/**
 * Get 404 errors count
 *
 * Counts the hits that are still a problem. A URL with an active redirect is
 * fixed, so it no longer feeds the dashboard warning or the agent-facing total —
 * the same rule the 404 Monitor and the dashboard task use. Nothing is deleted:
 * deactivate the rule and the hits count again.
 */
function tam_rank_get_404_count() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'tam_rank_404_log';

    if (!class_exists('TamRank_404_Resolution')) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table/column identifier ({prefix}tam_rank_404_log) is interpolated; no user values; admin-context count read, caching not applicable
        return $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
    }

    // Flagged scanner noise (TamRank_404_Noise) is not a problem to fix.
    $unresolved = TamRank_404_Resolution::unresolved_sql_for_column('url')
        . (class_exists('TamRank_404_Noise') ? ' AND ' . TamRank_404_Noise::real_sql() : '');

    if (!TamRank_404_Resolution::has_regex_rules()) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier ({prefix}tam_rank_404_log) and the plugin's own resolution predicate are interpolated; no user values; admin-context count read, caching not applicable
        return $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE $unresolved");
    }

    // Regex rules cannot be resolved in SQL: group the surviving hits per URL
    // and add up the ones no pattern answers. One query, not one per row.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table identifier ({prefix}tam_rank_404_log) and the plugin's own resolution predicate are interpolated; no user values; admin-context count read, caching not applicable
    $rows = (array) $wpdb->get_results("SELECT url, COUNT(*) AS hits FROM $table_name WHERE $unresolved GROUP BY url");

    $hits_by_url = array();
    foreach ($rows as $row) {
        $hits_by_url[(string) $row->url] = (int) $row->hits;
    }

    $total = 0;
    foreach (TamRank_404_Resolution::drop_regex_resolved(array_keys($hits_by_url)) as $url) {
        $total += $hits_by_url[$url];
    }

    return $total;
}

/**
 * Get redirects count
 */
function tam_rank_get_redirects_count() {
    global $wpdb;
    
    $table_name = $wpdb->prefix . 'tam_rank_redirects';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the table/column identifier ({prefix}tam_rank_redirects) is interpolated; no user values; admin-context count read, caching not applicable
    return $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE active = 1");
}






/**
 * Format date for display
 *
 * Geeft een LEGE STRING terug als er geen bruikbare datum is, en nadrukkelijk
 * geen opmaak: wat er dan op het scherm hoort te staan (een streepje, een zin,
 * niets) is een keuze van de aanroeper en niet van een formatteerfunctie.
 *
 * De guard is nodig omdat strtotime() bij een lege of onleesbare waarde false
 * teruggeeft, en date_i18n() bij false terugvalt op de HUIDIGE tijd. Zonder
 * guard zou deze functie dus een datum verzinnen die er echt uitziet. Zelfde
 * val als in de schematabel (class-schema-manager.php).
 *
 * @param mixed       $date   Datumstring, bij voorkeur uit current_time('mysql')
 * @param string|null $format Vrij formaat; standaard de datum- en tijdinstelling van de site
 * @return string Opgemaakte datum, of '' als er niets te tonen valt
 */
function tam_rank_format_date($date, $format = null) {
    if (!$format) {
        $format = get_option('date_format') . ' ' . get_option('time_format');
    }

    if (!is_scalar($date) || '' === trim((string) $date)) {
        return '';
    }

    $timestamp = strtotime((string) $date);

    return (false === $timestamp) ? '' : date_i18n($format, $timestamp);
}




/**
 * Get words count from content
 */
function tam_rank_get_word_count($content) {
    $content = wp_strip_all_tags($content);
    return str_word_count($content);
}


/**
 * The site-wide fallback image for social sharing.
 *
 * Last rung of the social-image chain: per-post override, then the featured
 * image, then this, then nothing. Reads the stored option straight rather than
 * going through TAMRANK_Schema_Settings::get_settings(), because that one
 * normalises the localbusiness and merchant subtrees on every read and this
 * runs on every front-end request.
 *
 * @return string Image URL, '' when the user never set one.
 */
function tam_rank_get_default_social_image() {
    $settings = get_option('tamrank_schema_global_settings', array());

    if (!is_array($settings) || empty($settings['default_social_image'])) {
        return '';
    }

    return (string) $settings['default_social_image'];
}


/**
 * The one place that decides which social meta tags a page carries.
 *
 * Everything that prints og:*, article:* or twitter:* reads this array; there is
 * no second list. Until 1.3.8.2 there were two - this function, which nothing in
 * production called, and a hand-written run of echo's in output_meta_tags() that
 * was missing half the set. That is why a site migrating from Yoast lost og:url,
 * og:site_name, og:locale and the image dimensions without anything reporting it.
 *
 * The caller resolves the page's own title, description, image and canonical
 * (output_meta_tags() does that for posts, terms and archives alike, including
 * the %variable% replacement) and hands them over in $context. What stays here
 * is the social-specific part: which tags exist, in which order, and the
 * fallbacks that are social and nothing else.
 *
 * @since 1.0.0
 * @param int|null $post_id Post ID, or null for the current post.
 * @param array    $context Optional resolved values: title, description, image, url.
 * @return array Tag name => value, in output order. Empty values are already dropped.
 */
function tam_rank_get_social_meta_tags($post_id = null, $context = array()) {
    if (!is_array($context)) {
        $context = array();
    }

    $context = array_merge(array(
        'title'       => '',
        'description' => '',
        'image'       => '',
        'url'         => '',
    ), $context);

    if (!$post_id && tam_rank_social_global_post_is_the_page()) {
        global $post;
        $post_id = $post ? (int) $post->ID : 0;
    }

    $post_id = (int) $post_id;

    // A singular view of a real post. Called straight (the harness, a template)
    // there is no query to ask yet, so a post id is enough on its own.
    $is_singular = $post_id > 0;
    if ($is_singular && function_exists('is_singular') && function_exists('did_action') && did_action('wp')) {
        $is_singular = is_singular();
    }

    $title       = $context['title'];
    $description = $context['description'];
    $image       = $context['image'];
    $url         = $context['url'];

    // Nothing handed over: resolve the same chain output_meta_tags() walks.
    if ($post_id) {
        // Social title or description, then the own one, then the post's
        // template (1.3.14, P8a), then the post title (title only).
        $has_templates = class_exists('TamRank_Title_Templates');
        if ('' === $title) {
            $social_title = get_post_meta($post_id, '_tam_rank_social_title', true);
            if (!empty($social_title)) {
                $title = $social_title;
            } else {
                if ($has_templates && empty(get_post_meta($post_id, '_tam_rank_meta_title', true))) {
                    $title = TamRank_Title_Templates::resolve_post($post_id, 'title');
                }
                if ('' === $title) {
                    $title = tam_rank_get_meta_title($post_id);
                }
            }
        }
        if ('' === $description) {
            $social_description = get_post_meta($post_id, '_tam_rank_social_description', true);
            if (!empty($social_description)) {
                $description = $social_description;
            } else {
                $description = tam_rank_get_meta_description($post_id);
                if (empty($description) && $has_templates) {
                    $description = TamRank_Title_Templates::resolve_post($post_id, 'description');
                }
            }
        }
        if ('' === $image) {
            $social_image = get_post_meta($post_id, '_tam_rank_social_image', true);
            $image        = !empty($social_image) ? $social_image : (string) get_the_post_thumbnail_url($post_id, 'large');
        }
        if ('' === $url) {
            $canonical = get_post_meta($post_id, '_tam_rank_canonical', true);
            $url       = !empty($canonical) ? $canonical : (string) get_permalink($post_id);
        }
    }

    if ('' === $image) {
        $image = tam_rank_get_default_social_image();
    }

    if ('' === $url) {
        $url = tam_rank_get_social_archive_url();
    }

    $meta_tags = array();

    // Yoast's order, so a head diff between the two reads top to bottom.
    $og_type = tam_rank_get_social_og_type($post_id, $is_singular);

    $meta_tags['og:locale'] = tam_rank_get_social_locale();

    // A page that does not exist is not a thing to share. Yoast prints locale,
    // site_name and a title on a 404 and nothing more; og:type=website there
    // tells a crawler the miss is a real page, and tam_rank_get_social_archive_url()
    // leaves og:url empty for the same reason.
    if (!tam_rank_social_view_is_404()) {
        $meta_tags['og:type'] = $og_type;
    }

    if (!empty($title)) {
        $meta_tags['og:title'] = $title;
    }
    if (!empty($description)) {
        $meta_tags['og:description'] = $description;
    }
    if (!empty($url)) {
        $meta_tags['og:url'] = $url;
    }

    $site_name = get_bloginfo('name');
    if (!empty($site_name)) {
        $meta_tags['og:site_name'] = $site_name;
    }

    // A WooCommerce product page: price and stock, as Rank Math prints them
    // (1.3.14, K1). Tied to og:type like article:* below.
    if ('product' === $og_type) {
        foreach (tam_rank_get_social_product_tags($post_id) as $key => $value) {
            $meta_tags[$key] = $value;
        }
    }

    // Tied to og:type, not to "is this singular": article:* on something we just
    // called a website (the front page) is markup that contradicts itself.
    if ('article' === $og_type) {
        // Yoast's rule, and the reason it is not simply "always": a page that was
        // never touched after publishing gets no modified_time, and a post type
        // that is not an article gets no published_time. Printing more than Yoast
        // here is not parity, it is a second set of dates to keep true.
        if ('post' === get_post_type($post_id)) {
            $published = get_the_date('c', $post_id);
            if (!empty($published)) {
                $meta_tags['article:published_time'] = $published;
            }
        }

        // Later than publication, not merely different from it. A post that cron
        // published on schedule keeps a post_modified from before it went live,
        // and printing that as modified_time dates the page backwards. Compare
        // the GMT timestamps, so a timezone or a format never decides this.
        $modified      = get_the_modified_date('c', $post_id);
        $modified_gmt  = get_post_modified_time('U', true, $post_id);
        $published_gmt = get_post_time('U', true, $post_id);
        if (!empty($modified) && false !== $modified_gmt && false !== $published_gmt
            && (int) $modified_gmt > (int) $published_gmt) {
            $meta_tags['article:modified_time'] = $modified;
        }
    }

    if (!empty($image)) {
        $meta_tags['og:image'] = $image;

        // Real numbers or none. A hardcoded 1200x630 next to a 1598x896 image is
        // worse than no tag: the crawler crops to what we claim.
        $dimensions = tam_rank_get_social_image_dimensions($image);
        foreach ($dimensions as $key => $value) {
            $meta_tags[$key] = $value;
        }
    }

    // Only alongside an image, exactly as before 1.3.8.2: a large-image card
    // without a large image is a promise the page cannot keep.
    if (!empty($image)) {
        $meta_tags['twitter:card'] = 'summary_large_image';
    }

    if (!empty($title)) {
        $meta_tags['twitter:title'] = $title;
    }
    if (!empty($description)) {
        $meta_tags['twitter:description'] = $description;
    }
    if (!empty($image)) {
        $meta_tags['twitter:image'] = $image;
    }

    return $meta_tags;
}

/**
 * article on a singular view, website everywhere else.
 *
 * The front page is the exception even when it is a static page: it is the site,
 * not an article about something.
 *
 * @since 1.3.8.2
 * @param int  $post_id     Post ID.
 * @param bool $is_singular Is this a singular view?
 * @return string
 */
function tam_rank_get_social_og_type($post_id, $is_singular) {
    if (!$is_singular) {
        return 'website';
    }

    if (function_exists('is_front_page') && function_exists('did_action') && did_action('wp') && is_front_page()) {
        return 'website';
    }

    if ($post_id && (int) get_option('page_on_front') === (int) $post_id) {
        return 'website';
    }

    $post_type = get_post_type($post_id);
    if ($post_type && function_exists('is_post_type_viewable') && !is_post_type_viewable($post_type)) {
        return 'website';
    }

    // A WooCommerce product is a product, not an article (1.3.14, K1).
    if ('product' === $post_type && function_exists('wc_get_product') && wc_get_product($post_id)) {
        return 'product';
    }

    return 'article';
}

/**
 * product:price:amount, product:price:currency and product:availability for
 * a WooCommerce product page (og:type product).
 *
 * The price is WooCommerce's active price, get_price(), the same value the
 * Offer in TamRank's Product node carries. For a variable product that is the
 * lowest price of its variations (the lowPrice of the AggregateOffer): Open
 * Graph has room for one price, and the lowest is the one a visitor sees as
 * "from". No price, no price tags. Stock: instock, oos, or pending for a
 * backorder; a stock status WooCommerce does not ship gets no tag.
 *
 * @since 1.3.14
 * @param int $post_id Product post ID.
 * @return array Tag name => value.
 */
function tam_rank_get_social_product_tags($post_id) {
    $tags = array();
    if (!function_exists('wc_get_product')) {
        return $tags;
    }

    $product = wc_get_product($post_id);
    if (!$product) {
        return $tags;
    }

    $price = (string) $product->get_price();
    if ($price !== '' && function_exists('get_woocommerce_currency')) {
        $tags['product:price:amount']   = function_exists('wc_format_decimal') && function_exists('wc_get_price_decimals')
            ? (string) wc_format_decimal($price, wc_get_price_decimals())
            : $price;
        $tags['product:price:currency'] = (string) get_woocommerce_currency();
    }

    $availability = array(
        'instock'     => 'instock',
        'outofstock'  => 'oos',
        'onbackorder' => 'pending',
    );
    $status = (string) $product->get_stock_status();
    if (isset($availability[$status])) {
        $tags['product:availability'] = $availability[$status];
    }

    return $tags;
}

/**
 * The locale the way Open Graph wants it: language_TERRITORY.
 *
 * WordPress serves a bare language code ('en', 'nl') as readily as a full one,
 * and og:locale does not take a bare code: a crawler that reads 'en' has to
 * guess a territory, and Facebook simply drops the value. This is Yoast's
 * mapping, so two SEO plugins on one page never print two different locales
 * for the same site: a handful of codes that do not become a locale by doubling
 * get a fixed territory, a two letter code doubles ('nl' becomes 'nl_NL'), a
 * variant like 'de_DE_formal' drops to its first two parts, and anything that
 * is still not a locale Facebook knows falls back to en_US.
 *
 * inLanguage in the schema graph is a different value with different rules
 * (BCP 47, where a bare 'en' is correct) and keeps its own source.
 *
 * @since 1.3.8.2
 * @return string
 */
function tam_rank_get_social_locale() {
    // The locales Facebook accepts. Anything outside this list is not a value
    // og:locale can carry, however valid a locale it is to WordPress.
    static $valid = array(
        'af_ZA', 'ak_GH', 'am_ET', 'ar_AR', 'as_IN', 'ay_BO', 'az_AZ', 'be_BY', 'bg_BG', 'bn_IN',
        'br_FR', 'bs_BA', 'ca_ES', 'cb_IQ', 'ck_US', 'co_FR', 'cs_CZ', 'cx_PH', 'cy_GB', 'da_DK',
        'de_DE', 'el_GR', 'en_GB', 'en_IN', 'en_PI', 'en_UD', 'en_US', 'eo_EO', 'es_CL', 'es_CO',
        'es_ES', 'es_LA', 'es_MX', 'es_VE', 'et_EE', 'eu_ES', 'fa_IR', 'fb_LT', 'ff_NG', 'fi_FI',
        'fo_FO', 'fr_CA', 'fr_FR', 'fy_NL', 'ga_IE', 'gl_ES', 'gn_PY', 'gu_IN', 'gx_GR', 'ha_NG',
        'he_IL', 'hi_IN', 'hr_HR', 'hu_HU', 'hy_AM', 'id_ID', 'ig_NG', 'is_IS', 'it_IT', 'ja_JP',
        'ja_KS', 'jv_ID', 'ka_GE', 'kk_KZ', 'km_KH', 'kn_IN', 'ko_KR', 'ku_TR', 'ky_KG', 'la_VA',
        'lg_UG', 'li_NL', 'ln_CD', 'lo_LA', 'lt_LT', 'lv_LV', 'mg_MG', 'mi_NZ', 'mk_MK', 'ml_IN',
        'mn_MN', 'mr_IN', 'ms_MY', 'mt_MT', 'my_MM', 'nb_NO', 'nd_ZW', 'ne_NP', 'nl_BE', 'nl_NL',
        'nn_NO', 'ny_MW', 'or_IN', 'pa_IN', 'pl_PL', 'ps_AF', 'pt_BR', 'pt_PT', 'qu_PE', 'rm_CH',
        'ro_RO', 'ru_RU', 'rw_RW', 'sa_IN', 'sc_IT', 'se_NO', 'si_LK', 'sk_SK', 'sl_SI', 'sn_ZW',
        'so_SO', 'sq_AL', 'sr_RS', 'sv_SE', 'sw_KE', 'sy_SY', 'sz_PL', 'ta_IN', 'te_IN', 'tg_TJ',
        'th_TH', 'tk_TM', 'tl_PH', 'tl_ST', 'tr_TR', 'tt_RU', 'tz_MA', 'uk_UA', 'ur_PK', 'uz_UZ',
        'vi_VN', 'wo_SN', 'xh_ZA', 'yi_DE', 'yo_NG', 'zh_CN', 'zh_HK', 'zh_TW', 'zu_ZA', 'zz_TR',
    );

    // The bare codes WordPress serves that do not become a locale by doubling.
    static $fixed = array(
        'ca' => 'ca_ES',
        'el' => 'el_GR',
        'en' => 'en_US',
        'et' => 'et_EE',
        'ja' => 'ja_JP',
        'sq' => 'sq_AL',
        'uk' => 'uk_UA',
        'vi' => 'vi_VN',
        'zh' => 'zh_CN',
    );

    $locale = function_exists('get_locale') ? (string) get_locale() : '';

    if (isset($fixed[$locale])) {
        $locale = $fixed[$locale];
    }

    if (2 === strlen($locale)) {
        $locale = strtolower($locale) . '_' . strtoupper($locale);
    }

    // A variant such as 'de_DE_formal' is the same locale with a tone of voice.
    if (!in_array($locale, $valid, true)) {
        $parts = explode('_', $locale);
        if (count($parts) > 2) {
            $locale = strtolower($parts[0]) . '_' . strtoupper($parts[1]);
        }
    }

    // A territory we do not know a locale for, such as 'de_AT': keep the
    // language and let it name its own territory.
    if (!in_array($locale, $valid, true)) {
        $language = strtolower(substr($locale, 0, 2));
        $locale   = $language . '_' . strtoupper($language);
    }

    if (!in_array($locale, $valid, true)) {
        $locale = 'en_US';
    }

    return $locale;
}

/**
 * Is there a query yet, and is this a 404 inside it?
 *
 * Guarded on did_action('wp') because the conditional tags lie before the main
 * query has run: called from a template or the harness there is no view to ask
 * about, and is_404() would answer false for a page that is very much there.
 *
 * @since 1.3.8.2
 * @return bool
 */
function tam_rank_social_view_is_404() {
    if (!function_exists('did_action') || !did_action('wp')) {
        return false;
    }

    return function_exists('is_404') && is_404();
}

/**
 * May we read the page from global $post?
 *
 * Outside a query (a template, the harness) global $post is the post being
 * worked on and the only thing there is to read. Inside one it is that post
 * only on a singular view: on an archive it is whichever post the loop reached
 * first, and until 1.3.8.2 the social set borrowed that post's permalink,
 * image, title and description for the archive it happened to appear on.
 *
 * @since 1.3.8.2
 * @return bool
 */
function tam_rank_social_global_post_is_the_page() {
    if (!function_exists('did_action') || !did_action('wp')) {
        return true;
    }

    return function_exists('is_singular') && is_singular();
}

/**
 * The URL a non-singular view is, or '' when it is not a place of its own.
 *
 * Only reached when the caller handed over no canonical and no permalink, so
 * this is the archive half of og:url. An archive is a real, indexable URL and
 * says so; a search page, a date archive and a 404 are not, and there the
 * honest answer is no og:url at all rather than the home page (which is what
 * this fell back to before 1.3.8.2, on a 404 included).
 *
 * TamRank prints no canonical of its own on archives, so the URL is built here:
 * from the term, the post type, the author or the posts page the query resolved
 * to, and from get_pagenum_link() on page two and up so /page/3/ does not claim
 * to be page one.
 *
 * @since 1.3.8.2
 * @return string
 */
function tam_rank_get_social_archive_url() {
    // No query to ask: the caller is a template or the harness, and the home
    // URL is the same answer it got before 1.3.8.2.
    if (!function_exists('did_action') || !did_action('wp')) {
        return function_exists('home_url') ? (string) home_url('/') : '';
    }

    if (is_404() || is_search() || is_date()) {
        return '';
    }

    $url = '';

    if (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $term_link = get_term_link($term);
            if (!is_wp_error($term_link)) {
                $url = (string) $term_link;
            }
        }
    } elseif (is_post_type_archive()) {
        $post_type = get_queried_object();
        $post_type_name = '';
        if ($post_type instanceof WP_Post_Type) {
            $post_type_name = $post_type->name;
        } elseif (tamrank_get_shop_page_id_for_context()) {
            // The WooCommerce shop is the product archive, but WooCommerce
            // makes the shop PAGE (a WP_Post) the queried object, so the
            // check above found nothing and /shop/ had no canonical or og:url.
            $post_type_name = 'product';
        }
        if ('' !== $post_type_name) {
            $archive_link = get_post_type_archive_link($post_type_name);
            if ($archive_link) {
                $url = (string) $archive_link;
            }
        }
    } elseif (is_author()) {
        $author_id = get_queried_object_id();
        if ($author_id) {
            $url = (string) get_author_posts_url($author_id);
        }
    } elseif (is_home() || is_front_page()) {
        // The blog index: its own page when the site has one, the home page
        // when the posts live on the front page.
        // page_for_posts only counts while the front page is a static page:
        // switched back to "latest posts", WordPress ignores the leftover
        // option and so must this (1.3.14).
        $posts_page = (is_home() && 'page' === get_option('show_on_front')) ? (int) get_option('page_for_posts') : 0;
        if ($posts_page) {
            $url = (string) get_permalink($posts_page);
        } elseif (function_exists('pll_home_url')) {
            // Polylang filters home_url() for themes only: /en/ would get the
            // default language's home as canonical and og:url (1.3.14).
            $url = (string) pll_home_url();
        } else {
            $url = (string) home_url('/');
        }
    }

    if ('' === $url) {
        return '';
    }

    $paged = (int) get_query_var('paged');
    if ($paged > 1) {
        $paged_url = get_pagenum_link($paged, false);
        if ($paged_url) {
            $url = (string) $paged_url;
        }
    }

    return $url;
}

/**
 * The WooCommerce shop page ID when the current view is the shop, else 0.
 *
 * The shop is the product post type archive, not a singular page, so every
 * is_singular() branch that reads a page's own SEO fields skipped it: the
 * title, description, robots and canonical stored on the shop page (by hand or
 * by a migration from Rank Math, Yoast or AIOSEO) never reached /shop/. The
 * callers read the shop page's fields when this returns an ID. Without
 * WooCommerce, or on any other view, it is 0 and nothing changes.
 *
 * @since 1.3.13
 * @return int
 */
function tamrank_get_shop_page_id_for_context() {
    if (!function_exists('is_shop') || !function_exists('wc_get_page_id')) {
        return 0;
    }
    if (!did_action('wp') || is_singular() || !is_shop()) {
        return 0;
    }
    $shop_id = (int) wc_get_page_id('shop');
    if ($shop_id <= 0 || 'page' !== get_post_type($shop_id)) {
        return 0;
    }
    return $shop_id;
}

/**
 * The real pixel size and mime type of a social image, or nothing at all.
 *
 * Reads the attachment metadata for the exact URL we print, resized variants
 * included: a 'large' thumbnail is 1024 wide, not the 1598 of the original, and
 * claiming the original's numbers makes the crawler crop. An image that is not a
 * local attachment (a CDN URL, an external image) has no metadata to read, and
 * then the honest answer is no width and height tags at all.
 *
 * @since 1.3.8.2
 * @param string $url Image URL.
 * @return array og:image:width/height/type, or an empty array.
 */
function tam_rank_get_social_image_dimensions($url) {
    $url = (string) $url;

    if ('' === $url || !function_exists('attachment_url_to_postid')) {
        return array();
    }

    $attachment_id = (int) attachment_url_to_postid($url);

    // A resized file (name-1024x576.png) is not in the posts table under that
    // name; the original is. Strip the suffix and ask again.
    if (!$attachment_id) {
        $stripped = preg_replace('/-\d+x\d+(\.[a-zA-Z0-9]+)$/', '$1', $url);
        if ($stripped && $stripped !== $url) {
            $attachment_id = (int) attachment_url_to_postid($stripped);
        }
    }

    if (!$attachment_id) {
        return array();
    }

    $metadata = wp_get_attachment_metadata($attachment_id);
    if (!is_array($metadata)) {
        return array();
    }

    $basename = wp_basename(wp_parse_url($url, PHP_URL_PATH));
    $width    = 0;
    $height   = 0;

    if (!empty($metadata['file']) && wp_basename($metadata['file']) === $basename) {
        $width  = isset($metadata['width']) ? (int) $metadata['width'] : 0;
        $height = isset($metadata['height']) ? (int) $metadata['height'] : 0;
    } elseif (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
        foreach ($metadata['sizes'] as $size) {
            if (isset($size['file']) && $size['file'] === $basename) {
                $width  = isset($size['width']) ? (int) $size['width'] : 0;
                $height = isset($size['height']) ? (int) $size['height'] : 0;
                break;
            }
        }
    }

    // URL we cannot place in the metadata: fall back to the original's size only
    // when the URL IS the original, never as a guess.
    if ((!$width || !$height) && empty($metadata['sizes'])) {
        $width  = isset($metadata['width']) ? (int) $metadata['width'] : 0;
        $height = isset($metadata['height']) ? (int) $metadata['height'] : 0;
    }

    if (!$width || !$height) {
        return array();
    }

    $tags = array(
        'og:image:width'  => (string) $width,
        'og:image:height' => (string) $height,
    );

    $mime = get_post_mime_type($attachment_id);
    if (!empty($mime)) {
        $tags['og:image:type'] = $mime;
    }

    return $tags;
}

/**
 * Does this post have a focus keyword?
 *
 * The one check every score display goes through. Without a focus keyword the
 * content analyzer drops the keyword checks and the rest scales up to 100, so
 * the number says little; FREE then shows "No keyword" instead of a content or
 * total score, and leaves the page out of averages and band counts. Same source
 * as the analyzer and the score service: the `_tam_rank_focus_keyword` meta,
 * trimmed. Display only: what gets calculated and stored does not change.
 *
 * @param int|WP_Post|object $post Post ID, WP_Post, or an audit row that carries
 *                                 a `focus_keyword` property (the audit SQL join).
 * @return bool
 */
function tam_rank_post_has_focus_keyword($post) {
    if (is_object($post) && property_exists($post, 'focus_keyword')) {
        $keyword = $post->focus_keyword;
    } else {
        $post_id = is_object($post) ? (int) ($post->ID ?? 0) : (int) $post;
        $keyword = $post_id > 0 ? get_post_meta($post_id, '_tam_rank_focus_keyword', true) : '';
    }
    return trim((string) $keyword) !== '';
}

/**
 * SQL twin of tam_rank_post_has_focus_keyword() for counts and averages.
 *
 * Returns an " AND [NOT] EXISTS (...)" fragment for a query that aliases the
 * posts table as $alias. EXISTS rather than a JOIN, so a post never counts twice.
 * MySQL TRIM() strips spaces only; the PHP helper also strips tabs and newlines,
 * which the single-line keyword input cannot hold.
 *
 * @param string $alias       Posts table alias in the surrounding query.
 * @param bool   $has_keyword True for posts with a keyword, false for posts without.
 * @return string
 */
function tam_rank_focus_keyword_sql($alias = 'p', $has_keyword = true) {
    global $wpdb;
    $alias = preg_replace('/[^a-z0-9_]/i', '', (string) $alias);
    return ' AND ' . ($has_keyword ? '' : 'NOT ') . "EXISTS (SELECT 1 FROM {$wpdb->postmeta} trfk
        WHERE trfk.post_id = {$alias}.ID AND trfk.meta_key = '_tam_rank_focus_keyword' AND TRIM(trfk.meta_value) <> '') ";
}

/**
 * Editor link that lands in the focus keyword field (SEO tab of the meta box).
 *
 * Same deep link the dashboard tasks use (tr_focus + meta box anchor).
 *
 * @param int $post_id
 * @return string Empty when the user cannot edit the post.
 */
function tam_rank_focus_keyword_edit_url($post_id) {
    $url = get_edit_post_link((int) $post_id, 'raw');
    if (empty($url)) {
        return '';
    }
    return add_query_arg('tr_focus', 'focus_keyword', $url) . '#tam-rank-seo';
}

/**
 * Get average SEO score
 *
 * Averages the stored _tam_rank_audit_score over exactly the set the dashboard
 * headline and the SEO Audit show (TamRank_Audit_Page::get_keyword_score_stats()):
 * published, an audited post type, not excluded (noindex, manual, robots.txt) and
 * with a focus keyword. Pages without a keyword have no score, so they are left
 * out. Returns 0 when no page has one; the dashboard shows "–" there.
 *
 * Its own query on purpose: PRO calls this from REST and cron, where the audit
 * class is not loaded. Computed live, like get_keyword_score_stats(), so a score
 * or keyword saved a moment ago is in it.
 *
 * @return int
 */
function tam_rank_get_average_seo_score() {
    global $wpdb;

    $slugs = class_exists('TamRank_Content_Type_Config') ? TamRank_Content_Type_Config::get_enabled_audit_slugs() : array();
    if (empty($slugs)) {
        $slugs = array('post', 'page'); // same fallback as TamRank_Audit_Page::build_post_type_in_clause()
    }
    $placeholders = implode(', ', array_fill(0, count($slugs), '%s'));
    $excl         = tam_rank_audit_exclusion_clauses('p');
    $with_kw      = tam_rank_focus_keyword_sql('p', true);

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb table identifiers, the runtime-built %s,%s placeholder string, the $excl clause (built from intval'd IDs) and the fixed keyword EXISTS fragment are interpolated; post-type slug values bound via prepare(); read on core tables, computed live on purpose.
    $scores = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT pm.meta_value FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE pm.meta_key = '_tam_rank_audit_score'
               AND p.post_status = 'publish'
               AND p.post_type IN ({$placeholders})
               {$excl}
               {$with_kw}",
            ...$slugs
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

    if (empty($scores)) {
        return 0;
    }
    $sum = 0;
    foreach ($scores as $score) {
        $sum += (int) $score;
    }
    return (int) round($sum / count($scores));
}

/**
 * The cached audit summary, rebuilt when it is missing.
 *
 * Every reader of tam_rank_audit_overall_stats goes through here, so a summary
 * dropped by tam_rank_flush_audit_overall_stats() is rebuilt on the next read
 * instead of the dashboard showing 0 analysed pages.
 * The rebuild is the same aggregation the audit page already ran as its fallback.
 * Outside wp-admin (REST, MCP) the audit class is not loaded yet, hence the require.
 *
 * @return array The option payload ({stats, post_count, calculated_at, version}) or
 *               an empty array when no page has a stored score.
 */
function tam_rank_get_audit_overall_stats_cache() {
    $cached = get_option('tam_rank_audit_overall_stats', array());
    if (is_array($cached) && isset($cached['stats'])) {
        return $cached;
    }

    if (!class_exists('TamRank_Audit_Page')) {
        require_once TAM_RANK_PLUGIN_PATH . 'admin/audit-page.php';
    }
    TamRank_Audit_Page::rebuild_overall_stats_cache();

    $cached = get_option('tam_rank_audit_overall_stats', array());
    return is_array($cached) && isset($cached['stats']) ? $cached : array();
}

/**
 * Term rows of the last scan that count as analysed.
 *
 * The count itself is cached by the scan, over every term of an audited taxonomy that
 * holds a post. The terms robots.txt closes off come off here, at read time, from the
 * same list the term rows leave out (tam_rank_audit_robots_excluded_term_ids()), so the
 * count follows a robots.txt edit without waiting for the next scan. Never below zero:
 * the list is live and the cached count dates from the last scan.
 *
 * @return int
 */
function tam_rank_get_audited_term_total() {
    $tax_stats = get_option('tam_rank_audit_taxonomy_stats', array('total_count' => 0));
    $total     = intval($tax_stats['total_count'] ?? 0);

    // The term rows leave the robots.txt terms out first and stop at 200
    // (LIMIT 200 in get_terms_audit_data()); the count does the same.
    return min(200, max(0, $total - count(tam_rank_audit_robots_excluded_term_ids())));
}

/**
 * How many pages the SEO audit has analysed: the posts with a stored score plus the
 * taxonomy archives the scan went through, the rows the audit lists. The dashboard
 * chip and the audit's "X of Y" line both read this, and PRO/MCP can call it outside
 * wp-admin, so every screen says the same number. 0 before the first scan.
 *
 * @return int
 */
function tam_rank_get_analyzed_page_count() {
    $cache = tam_rank_get_audit_overall_stats_cache();
    $posts = isset($cache['stats']['audited_pages']) ? (int) $cache['stats']['audited_pages'] : 0;

    return $posts > 0 ? $posts + tam_rank_get_audited_term_total() : 0;
}

/**
 * Mark the audit summary stale for the rest of this request.
 *
 * Only sets a flag and, the first time, queues one flush on shutdown. A bulk edit,
 * a CSV import or a scan batch that writes hundreds of scores in one request still
 * costs one delete_option(); the aggregation runs once, on the next read.
 * calculate_and_cache_stats() passes false after a full scan has just written a
 * fresh summary, so that request does not drop it again.
 *
 * @param bool|null|int $stale False cancels a queued flush, null only asks whether
 *                            one is queued, anything else queues it (the deleted_post
 *                            hook passes a post ID).
 * @return bool Whether a flush is queued.
 */
function tam_rank_mark_audit_stats_stale($stale = true) {
    static $queued = false;
    static $hooked = false;

    if (null === $stale) {
        return $queued;
    }
    $queued = (false !== $stale);
    if ($queued && !$hooked) {
        $hooked = true;
        add_action('shutdown', 'tam_rank_flush_audit_overall_stats');
    }
    return $queued;
}

/**
 * Hook: a post meta write that moves the audit summary.
 *
 * @param int|int[] $meta_id   Unused.
 * @param int       $object_id Unused.
 * @param string    $meta_key  Meta key that changed.
 * @return void
 */
function tam_rank_audit_stats_meta_changed($meta_id, $object_id, $meta_key) {
    if ('_tam_rank_audit_score' === $meta_key || '_tam_rank_noindex' === $meta_key) {
        tam_rank_mark_audit_stats_stale();
    }
}

/**
 * Hook: a post entering or leaving 'publish' changes which pages are counted.
 *
 * @param string $new_status New post status.
 * @param string $old_status Old post status.
 * @return void
 */
function tam_rank_audit_stats_status_changed($new_status, $old_status) {
    if ($new_status !== $old_status && ('publish' === $new_status || 'publish' === $old_status)) {
        tam_rank_mark_audit_stats_stale();
    }
}

/**
 * Shutdown: drop the audit summary when this request marked it stale.
 *
 * Leaves tam_rank_last_scan alone; only a full scan sets that. The dashboard's
 * data transient holds the average too, so it goes with it, as after a scan.
 *
 * @return void
 */
function tam_rank_flush_audit_overall_stats() {
    if (!tam_rank_mark_audit_stats_stale(null)) {
        return;
    }
    delete_option('tam_rank_audit_overall_stats');
    delete_transient('tam_rank_dashboard_data');
}

/**
 * Query args that keep a language plugin out of a WP_Query.
 *
 * WPML narrows WP_Query through posts_join/posts_where, which suppress_filters
 * switches off; Polylang adds its language tax_query in pre_get_posts, which
 * still fires, and stands down for an empty 'lang'. In wp-admin both narrow to
 * the language picked in the admin bar, while every raw-SQL total next to these
 * queries counts all languages, so a translation (its own post ID) would be
 * skipped. Without a language plugin both keys change nothing.
 *
 * @param array $args WP_Query arguments.
 * @return array The same arguments, language-blind.
 */
function tamrank_all_languages_query_args( array $args ) {
    $args['suppress_filters'] = true; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- deliberate: admin-only counts/scans must see every language to match the raw-SQL totals beside them (see docblock).
    $args['lang']             = '';
    return $args;
}

/**
 * Get count of indexed pages
 */
function tam_rank_get_indexed_pages_count() {
    $args = array(
        'post_type' => array('post', 'page'),
        'post_status' => 'publish',
        // Only the count is used: one ID plus found_posts (SQL_CALC_FOUND_ROWS
        // over the same WHERE and GROUP BY). posts_per_page -1 loaded every
        // post object to count them, a fatal at 128M on a site of 20,000.
        'posts_per_page' => 1,
        'fields' => 'ids',
        'cache_results' => false,
        // phpcs:ignore WordPress.DB.SlowDBQuery -- admin-only count over the site's posts/pages, run on dashboard widget render
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'key' => '_tam_rank_noindex',
                'compare' => 'NOT EXISTS'
            ),
            array(
                'key' => '_tam_rank_noindex',
                'value' => '1',
                'compare' => '!='
            )
        )
    );
    
    $query = new WP_Query(tamrank_all_languages_query_args($args));
    return $query->found_posts;
}


/**
 * The robots.txt body that is actually live on this site, and whether it can exclude.
 *
 * Who serves robots.txt decides which text a crawler sees, and that is not always the
 * text in our own editor: a physical file in the web root never reaches WordPress at
 * all, and "discourage search engines" makes core serve its own. tam_rank_robots_status()
 * already settles that question for the settings screen - this reuses its verdict so
 * there is exactly one answer to "who serves it" in the plugin.
 *
 * `applies` is false for the nonpublic case on purpose. There core hands out a blanket
 * `Disallow: /`, which is true of the whole site and would empty the audit entirely.
 * An empty audit teaches the user nothing; the toggle hint says the site is set to
 * non-public instead, which is the fact they can act on.
 *
 * @return array{server: string, body: string, applies: bool}
 */
function tam_rank_effective_robots_body() {
    $status = tam_rank_robots_status();
    $server = $status['server'];

    if ( 'file' === $server ) {
        return array(
            'server'  => $server,
            'body'    => TamRank_Physical_Robots::read(),
            'applies' => true,
        );
    }

    if ( 'nonpublic' === $server ) {
        // Core's blanket Disallow: / is about the whole site, not about single pages.
        return array(
            'server'  => $server,
            'body'    => '',
            'applies' => false,
        );
    }

    if ( 'tamrank' === $server ) {
        return array(
            'server'  => $server,
            'body'    => (string) tam_rank_cached_option( 'tam_rank_robots_txt', '' ),
            'applies' => true,
        );
    }

    // WordPress' own default, rebuilt the way do_robots() composes it (including the
    // subdirectory prefix of a site installed in a folder). Read here instead of
    // captured from do_robots(), which sends headers and would end the response.
    $site_path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
    $site_path = rtrim( $site_path, '/' );

    return array(
        'server'  => 'wordpress',
        'body'    => "User-agent: *\nDisallow: {$site_path}/wp-admin/\nAllow: {$site_path}/wp-admin/admin-ajax.php\n",
        'applies' => true,
    );
}

/**
 * The robots.txt lines WordPress and TamRank put there themselves.
 *
 * Both of the bodies nobody typed carry the same pair: core's do_robots() composes
 * `Disallow: /wp-admin/` plus `Allow: /wp-admin/admin-ajax.php`, and plugin activation
 * seeds that exact pair into tam_rank_robots_txt (see set_default_options()). So on a
 * default install the rule set is this pair and nothing else.
 *
 * That matters for cost, not for correctness: a rule the OWNER never wrote is not a
 * statement about a page, and /wp-admin/ can never be the permalink of a published
 * post anyway. Recognising the pair lets the audit skip the permalink scan on every
 * install where robots.txt was left alone - which is most of them.
 *
 * The site path prefix is included the way core includes it, so a WordPress in a
 * subdirectory is recognised too.
 *
 * @return string[] Rule paths, lower-cased comparison is NOT applied (paths are exact).
 */
function tam_rank_robots_seeded_rule_paths() {
    $site_path = rtrim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );

    return array(
        $site_path . '/wp-admin/',
        $site_path . '/wp-admin/admin-ajax.php',
    );
}

/**
 * Is the "skip pages robots.txt closes off" audit exclusion switched on?
 *
 * Default on, like the noindex exclusion next to it: a page no crawler may fetch
 * cannot rank, so counting it is misleading by default. The user can switch it off
 * in the audit's exclusion panel.
 *
 * @return bool
 */
function tam_rank_audit_excludes_robots_disallow() {
    $settings = tam_rank_cached_option( 'tam_rank_general_settings', array() );

    return isset( $settings['audit_exclude_robots_disallow'] )
        ? (bool) $settings['audit_exclude_robots_disallow']
        : true;
}

/**
 * The robots.txt rules the audit exclusion works with, or nothing when there is no work.
 *
 * Shared by the post list and the term list, so both answer "is there anything to
 * exclude" the same way. Empty when the toggle is off, when the site is set to
 * non-public (see tam_rank_effective_robots_body()), and when the body carries no
 * Disallow the owner wrote: an Allow-only body, bare `Disallow:` lines (which mean
 * "allow everything"), or nothing beyond the pair WordPress and TamRank seed
 * themselves. Callers bail on empty before spending a single query, which is what a
 * default install and an untouched robots.txt cost.
 *
 * @return array{rules: array, server: string}|array Empty array when nothing can be excluded.
 */
function tam_rank_audit_robots_blocking_rules() {
    if ( ! tam_rank_audit_excludes_robots_disallow() || ! class_exists( 'TamRank_Robots_Matcher' ) ) {
        return array();
    }

    $effective = tam_rank_effective_robots_body();
    $rules     = $effective['applies'] ? TamRank_Robots_Matcher::parse_rules( $effective['body'] ) : array();

    $seeded = tam_rank_robots_seeded_rule_paths();
    foreach ( $rules as $rule ) {
        if ( ! $rule['allow'] && '' !== $rule['path'] && ! in_array( $rule['path'], $seeded, true ) ) {
            return array(
                'rules'  => $rules,
                'server' => $effective['server'],
            );
        }
    }

    return array();
}

/**
 * Post IDs whose permalink falls under a robots.txt Disallow for every crawler.
 *
 * robots.txt matches PATHS, and a path only exists once a permalink is built, so this
 * cannot be a SQL clause. It is a cached ID list instead, for two reasons: the audit
 * row query carries a LIMIT 200, so filtering after the query would quietly return
 * fewer than 200 rows, and the audit stat cards count over the whole posts table -
 * both need the same set, as SQL.
 *
 * The cache key covers the rules, the audited post types and the permalink structures
 * that turn a post into a path: the site's own (`/%postname%/` to `/%year%/%postname%/`
 * moves every post and page) and each custom post type's permastruct (its rewrite
 * slug, a shop's product base). Editing robots.txt or either structure invalidates the
 * list without a hook. What the key cannot see - a new page, a renamed slug - is what
 * tam_rank_flush_audit_robots_exclusions() on save_post is for.
 *
 * The common case costs one option read and no permalink work at all: a body that
 * carries no owner-written Disallow for `*` returns before a single post is touched.
 * That covers a robots.txt nobody edited (the seeded `Disallow: /wp-admin/` pair -
 * see tam_rank_robots_seeded_rule_paths()), WordPress' own default, an empty editor
 * and a site set to non-public. Measured cost of the scan itself when there IS a rule:
 * ~25 us per published post, so ~50 ms on 2.000 posts, once per invalidation, and
 * 0,6 ms for every read after that. No static memo on top of the option: get_option()
 * is already request-cached by WordPress, and a memo would serve a stale list to
 * whatever runs after a flush inside the same request.
 *
 * Posts only. Term rows have their own list, tam_rank_audit_robots_excluded_term_ids():
 * a term_id and a post ID are separate number spaces that regularly collide.
 *
 * @return int[] Post IDs, empty when the toggle is off or nothing is disallowed.
 */
function tam_rank_audit_robots_excluded_ids() {
    $blocking = tam_rank_audit_robots_blocking_rules();
    if ( empty( $blocking ) ) {
        return array();
    }
    $rules = $blocking['rules'];

    $types = class_exists( 'TamRank_Content_Type_Config' )
        ? TamRank_Content_Type_Config::get_enabled_audit_slugs()
        : array();
    if ( empty( $types ) ) {
        $types = array( 'post', 'page' );
    }
    sort( $types );

    global $wp_rewrite;
    $structures = array();
    foreach ( $types as $type ) {
        $structures[ $type ] = $wp_rewrite instanceof WP_Rewrite ? $wp_rewrite->get_extra_permastruct( $type ) : false;
    }

    $signature = md5( wp_json_encode( array( 'rules' => $rules, 'types' => $types, 'structure' => get_option( 'permalink_structure' ), 'structures' => $structures ) ) );
    $cache     = get_option( 'tam_rank_audit_robots_excluded', array() );

    if ( is_array( $cache ) && isset( $cache['sig'], $cache['ids'] )
        && $cache['sig'] === $signature && is_array( $cache['ids'] ) ) {
        return array_map( 'intval', $cache['ids'] );
    }

    $ids = tam_rank_scan_robots_excluded_posts( $rules, $types );

    update_option(
        'tam_rank_audit_robots_excluded',
        array(
            'sig'     => $signature,
            'ids'     => $ids,
            'built'   => time(),
            'server'  => $blocking['server'],
        ),
        false // autoload=no: only the audit and dashboard counters read this.
    );

    return $ids;
}

/**
 * Term IDs whose archive link falls under a robots.txt Disallow for every crawler.
 *
 * The term counterpart of tam_rank_audit_robots_excluded_ids(), under the same toggle:
 * `Disallow: /category/` and `Disallow: /tag/` are the common robots.txt lines on a
 * WordPress site, and to the owner a category archive is a page like any other. Kept
 * as a list of its own and never merged into the post list - a term_id and a post ID
 * are separate number spaces, and one list would drop the post that happens to carry
 * the number of an excluded term.
 *
 * Which terms: the ones the audit shows as rows - every taxonomy enabled for the audit
 * minus the taxonomies excluded in the panel, and only terms that hold at least one
 * object (`tt.count > 0`, the condition the term rows and the term total both use).
 *
 * The cache key covers the rules, those taxonomies and each taxonomy's permalink
 * structure. The structure is what turns a term into a path (`category_base`,
 * `tag_base`, a custom taxonomy's rewrite slug, plain permalinks), so changing it
 * invalidates this list without a hook. What the key cannot see - a renamed slug, a
 * new parent, a term getting its first post - is flushed by
 * tam_rank_flush_audit_robots_exclusions() on the term and post hooks.
 *
 * @return int[] Term IDs, empty when the toggle is off or nothing is disallowed.
 */
function tam_rank_audit_robots_excluded_term_ids() {
    $blocking = tam_rank_audit_robots_blocking_rules();
    if ( empty( $blocking ) || ! class_exists( 'TamRank_Content_Type_Config' ) ) {
        return array();
    }
    $rules = $blocking['rules'];

    $taxonomies = TamRank_Content_Type_Config::get_enabled_audit_taxonomy_slugs();
    $settings   = tam_rank_cached_option( 'tam_rank_general_settings', array() );
    $excluded   = isset( $settings['audit_excluded_taxonomies'] ) ? (array) $settings['audit_excluded_taxonomies'] : array();
    // Only registered taxonomies can build a link. A slug left in the saved config by
    // a theme that is no longer active still shows as rows, but has no path to test.
    $taxonomies = array_values( array_filter( array_diff( $taxonomies, $excluded ), 'taxonomy_exists' ) );
    if ( empty( $taxonomies ) ) {
        return array();
    }
    sort( $taxonomies );

    global $wp_rewrite;
    $structures = array();
    foreach ( $taxonomies as $taxonomy ) {
        $structures[ $taxonomy ] = $wp_rewrite instanceof WP_Rewrite ? $wp_rewrite->get_extra_permastruct( $taxonomy ) : false;
    }

    $signature = md5( wp_json_encode( array( 'rules' => $rules, 'taxonomies' => $taxonomies, 'structures' => $structures ) ) );
    $cache     = get_option( 'tam_rank_audit_robots_excluded_terms', array() );

    if ( is_array( $cache ) && isset( $cache['sig'], $cache['ids'] )
        && $cache['sig'] === $signature && is_array( $cache['ids'] ) ) {
        return array_map( 'intval', $cache['ids'] );
    }

    $ids = tam_rank_scan_robots_excluded_terms( $rules, $taxonomies );

    update_option(
        'tam_rank_audit_robots_excluded_terms',
        array(
            'sig'    => $signature,
            'ids'    => $ids,
            'built'  => time(),
            'server' => $blocking['server'],
        ),
        false // autoload=no: only the audit screen reads this.
    );

    return $ids;
}

/**
 * Walk every term the audit shows as a row and test its archive link.
 *
 * Read with the same WHERE as the term rows and the term total (audited taxonomies,
 * `tt.count > 0`), not through get_terms(): a language plugin filters get_terms() to
 * the current language, and the rows are not filtered that way. Keyset-paged on
 * term_taxonomy_id, which is unique per row even for a legacy shared term. Each batch
 * is put into the term cache first, so the parent lookups of a hierarchical link come
 * from memory instead of one query per ancestor.
 *
 * @param array $rules      Rules from TamRank_Robots_Matcher::parse_rules().
 * @param array $taxonomies Registered taxonomy slugs to walk.
 * @return int[] Term IDs that are disallowed.
 */
function tam_rank_scan_robots_excluded_terms( array $rules, array $taxonomies ) {
    global $wpdb;

    $excluded     = array();
    $batch        = 500;
    $after        = 0;
    $placeholders = implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) );

    do {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only $wpdb table identifiers and the runtime-built %s,%s placeholder string are interpolated; taxonomy slugs and the paging values are bound via prepare(); admin-context read on core tables, the result is cached by the caller.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.term_id, t.name, t.slug, t.term_group,
                        tt.term_taxonomy_id, tt.taxonomy, tt.description, tt.parent, tt.count
                 FROM {$wpdb->terms} t
                 INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                 WHERE tt.taxonomy IN ({$placeholders})
                   AND tt.count > 0
                   AND tt.term_taxonomy_id > %d
                 ORDER BY tt.term_taxonomy_id ASC
                 LIMIT %d",
                array_merge( $taxonomies, array( $after, $batch ) )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

        update_term_cache( $rows );

        foreach ( $rows as $row ) {
            $after = (int) $row->term_taxonomy_id;
            $link  = get_term_link( new WP_Term( sanitize_term( $row, $row->taxonomy, 'raw' ) ) );
            if ( is_wp_error( $link ) ) {
                continue;
            }
            if ( TamRank_Robots_Matcher::is_disallowed( TamRank_Robots_Matcher::url_to_path( $link ), $rules ) ) {
                $excluded[] = (int) $row->term_id;
            }
        }

        $fetched = count( $rows );
    } while ( $fetched === $batch );

    return array_values( array_unique( $excluded ) );
}

/**
 * Walk every published post of the audited types and test its permalink.
 *
 * Batched through WP_Query rather than a raw ID list plus get_permalink() per ID: the
 * query primes the post cache for its own batch, so building the permalink does not
 * fire a single-row lookup per post. Term and meta caches stay off - a permalink needs
 * neither. Language-blind, like the raw-SQL audit rows these IDs are matched against.
 *
 * @param array $rules Rules from TamRank_Robots_Matcher::parse_rules().
 * @param array $types Post type slugs to walk.
 * @return int[] Post IDs that are disallowed.
 */
function tam_rank_scan_robots_excluded_posts( array $rules, array $types ) {
    $excluded = array();
    $per_page = 200;
    $page     = 1;

    do {
        $query = new WP_Query(
            tamrank_all_languages_query_args( array(
                'post_type'              => $types,
                'post_status'            => 'publish',
                'posts_per_page'         => $per_page,
                'paged'                  => $page,
                'orderby'                => 'ID',
                'order'                  => 'ASC',
                'no_found_rows'          => true,
                'ignore_sticky_posts'    => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ) )
        );

        foreach ( $query->posts as $post ) {
            $path = TamRank_Robots_Matcher::url_to_path( get_permalink( $post ) );
            if ( TamRank_Robots_Matcher::is_disallowed( $path, $rules ) ) {
                $excluded[] = (int) $post->ID;
            }
        }

        $fetched = count( $query->posts );
        ++$page;
    } while ( $fetched === $per_page );

    return $excluded;
}

/**
 * Drop both cached robots-exclusion lists, the post IDs and the term IDs.
 *
 * Called when a link could have changed under unchanged rules and when the exclusion
 * panel is saved. The rules themselves are part of both cache keys, so an edited
 * robots.txt needs no flush - but flushing there too costs nothing and keeps the
 * invalidation story in one place.
 *
 * Both lists go together because the events cross over: a post save moves term counts
 * (a category with its first post becomes a row), and a renamed category moves the
 * permalinks of posts under a `%category%` structure.
 *
 * Hooked on term-count updates too, which fire once per term per post save, so the
 * delete only runs for a list that exists: get_option() answers a missing option from
 * WordPress' notoptions cache, and delete_option() puts it there, so every flush after
 * the first in a request costs no query.
 *
 * @return void
 */
function tam_rank_flush_audit_robots_exclusions() {
    foreach ( array( 'tam_rank_audit_robots_excluded', 'tam_rank_audit_robots_excluded_terms' ) as $option ) {
        if ( false !== get_option( $option, false ) ) {
            delete_option( $option );
        }
    }
}


/**
 * Shared SQL exclusion clauses for the audit/dashboard post counters.
 *
 * Single source of truth so the SEO Audit stat cards, the audit "Most Common Issues"
 * widget, the dashboard health counters and the dashboard quick-win suggestions all
 * count the SAME set of posts: skip noindex pages (when the setting is on), pages
 * robots.txt closes off for every crawler (when that setting is on) and posts
 * manually excluded from the audit.
 *
 * Returns a string of " AND ..." clauses to append to a WHERE that already aliases
 * {$wpdb->posts} as $alias. The string is built only from intval'd IDs and table
 * identifiers — it never contains user input, so it is safe to interpolate directly.
 * The robots-disallow set is an ID list for the reason explained on
 * tam_rank_audit_robots_excluded_ids(): robots.txt matches paths, not columns.
 *
 * @param string $alias Table alias used for {$wpdb->posts} in the calling query.
 * @return string
 */
function tam_rank_audit_exclusion_clauses( $alias = 'p' ) {
    global $wpdb;

    // Hard-sanitize the alias even though callers only pass literals.
    $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
    if ($alias === '') {
        $alias = 'p';
    }

    $settings = tam_rank_cached_option('tam_rank_general_settings', array());
    $noindex  = isset($settings['audit_exclude_noindex']) ? (bool) $settings['audit_exclude_noindex'] : true;
    $excl_ids = get_option('tam_rank_audit_excluded_posts', array());

    $clauses = '';
    if ($noindex) {
        $clauses .= " AND NOT EXISTS (
            SELECT 1 FROM {$wpdb->postmeta} ni
            WHERE ni.post_id = {$alias}.ID AND ni.meta_key = '_tam_rank_noindex' AND ni.meta_value = '1'
        )";
    }
    if (!empty($excl_ids)) {
        $safe_ids = implode(',', array_map('intval', $excl_ids));
        $clauses .= " AND {$alias}.ID NOT IN ({$safe_ids})";
    }

    // Pages robots.txt closes off for every crawler. Not a clause of its own but a
    // cached ID list, because robots.txt matches permalink paths and SQL has none.
    $robots_ids = tam_rank_audit_robots_excluded_ids();
    if (!empty($robots_ids)) {
        $safe_robots = implode(',', array_map('intval', $robots_ids));
        $clauses .= " AND {$alias}.ID NOT IN ({$safe_robots})";
    }

    return $clauses;
}


/**
 * Get plugin statistics
 */
function tam_rank_get_statistics() {
    global $wpdb;
    
    $stats = array();
    
    // Posts with meta titles
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct count over core postmeta ({$wpdb->postmeta}); admin-context statistics read, caching not applicable
    $stats['posts_with_meta_titles'] = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key = '_tam_rank_meta_title'
         AND meta_value != ''"
    );

    // Posts with meta descriptions
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct count over core postmeta ({$wpdb->postmeta}); admin-context statistics read, caching not applicable
    $stats['posts_with_meta_descriptions'] = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key = '_tam_rank_meta_description'
         AND meta_value != ''"
    );

    // Posts with focus keywords
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct count over core postmeta ({$wpdb->postmeta}); admin-context statistics read, caching not applicable
    $stats['posts_with_focus_keywords'] = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key = '_tam_rank_focus_keyword'
         AND meta_value != ''"
    );

    // Noindex posts
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct count over core postmeta ({$wpdb->postmeta}); admin-context statistics read, caching not applicable
    $stats['noindex_posts'] = $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
         WHERE meta_key = '_tam_rank_noindex'
         AND meta_value = '1'"
    );
    
    return $stats;
}

/**
 * Get the global schema manager instance
 *
 * @return TAMRANK_Schema_Manager|null
 */
function tamrank_get_schema_manager() {
    global $tamrank_schema;
    return $tamrank_schema;
}

// =============================================================================
// AI BRANDPROFIEL FUNCTIES
// =============================================================================

/**
 * Haal het AI brand profiel op
 *
 * @return array Brand profiel data met standaard waarden
 */
function tamrank_get_ai_brand_profile() {
    $defaults = array(
        'name'            => '',
        'description'     => '',
        'tone'            => '',
        'tone_extra'      => '',
        'audience'        => '',
        'usps'            => array(),
        'forbidden_words' => array(),
    );

    $profile = get_option('tamrank_ai_brand_profile', array());

    // Merge met defaults om zeker te zijn dat alle keys bestaan
    return wp_parse_args($profile, $defaults);
}


/**
 * Controleer of er een brand profiel is ingesteld
 *
 * @return bool True als er minimaal één veld is ingevuld
 */
function tamrank_has_brand_profile() {
    $profile = tamrank_get_ai_brand_profile();

    return !empty($profile['name']) ||
           !empty($profile['description']) ||
           !empty($profile['tone']) ||
           !empty($profile['audience']) ||
           !empty($profile['usps']) ||
           !empty($profile['forbidden_words']);
}

/**
 * Haal het brand profiel op als array voor de AI payload
 * Dit formaat wordt direct in de API request meegestuurd
 *
 * @return array Brand profiel klaar voor AI payload
 */
function tamrank_get_brand_profile_for_payload() {
    $profile = tamrank_get_ai_brand_profile();

    return array(
        'name'            => $profile['name'],
        'description'     => $profile['description'],
        'tone'            => $profile['tone'],
        'tone_extra'      => $profile['tone_extra'],
        'audience'        => $profile['audience'],
        'usps'            => $profile['usps'],
        'forbidden_words' => $profile['forbidden_words'],
    );
}

// =============================================================================
// DYNAMISCHE VARIABELEN VOOR META TITEL EN BESCHRIJVING
// =============================================================================

/**
 * Krijg beschikbare dynamische variabelen
 *
 * @return array Associatieve array met variabele => beschrijving
 */
function tamrank_get_available_variables() {
    return array(
        '%title%'    => __('Page/post title', 'tam-rank'),
        '%sitename%' => __('Site name', 'tam-rank'),
        '%excerpt%'  => __('Excerpt/summary', 'tam-rank'),
        '%date%'     => __('Publication date', 'tam-rank'),
        '%category%' => __('Primary category', 'tam-rank'),
        '%tag%'      => __('Primary tag', 'tam-rank'),
    );
}

/**
 * Translate a task priority value for display.
 *
 * The stored priority value (also used as a CSS class) may be Dutch
 * ('hoog'/'middel'/'laag') or English ('high'/'medium'/'low'); this maps it to
 * a translated, capitalized label without altering the stored value.
 *
 * @param string $priority Stored priority value.
 * @return string Translated label.
 */
function tamrank_priority_label($priority) {
    $key = strtolower((string) $priority);
    $map = array(
        'hoog'   => __('High', 'tam-rank'),
        'high'   => __('High', 'tam-rank'),
        'middel' => __('Medium', 'tam-rank'),
        'medium' => __('Medium', 'tam-rank'),
        'laag'   => __('Low', 'tam-rank'),
        'low'    => __('Low', 'tam-rank'),
    );
    return isset($map[$key]) ? $map[$key] : ucfirst((string) $priority);
}

/**
 * Sanitize an own SEO title or description that may hold %variables%.
 *
 * sanitize_text_field() removes every "%" followed by two hex characters
 * (URL octets), which also eats the start of %date% ("te%") and %category%
 * ("tegory%"). The variable tokens are masked with \x1E before it runs and put
 * back after, the same protection as TamRank_Title_Templates::clean_text().
 * Everything else (tags, real %xx octets, line breaks) is sanitized as before.
 *
 * @param mixed $value     Raw value (unslashed).
 * @param bool  $multiline True keeps line breaks (sanitize_textarea_field()).
 * @return string
 */
function tamrank_sanitize_meta_text($value, $multiline = false) {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return '';
    }
    $mark  = "\x1E";
    $value = str_replace($mark, '', (string) $value);
    $value = preg_replace('/%([a-z_]+)%/', $mark . '$1' . $mark, $value);
    $value = $multiline ? sanitize_textarea_field($value) : sanitize_text_field($value);
    return str_replace($mark, '%', $value);
}

/**
 * Sanitize callback for a one-line own title (REST arg_options).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function tamrank_sanitize_meta_title($value) {
    return tamrank_sanitize_meta_text($value, false);
}

/**
 * Sanitize callback for an own description (REST arg_options).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function tamrank_sanitize_meta_description($value) {
    return tamrank_sanitize_meta_text($value, true);
}

/**
 * Vervang dynamische variabelen in een tekst
 *
 * @param string $text De tekst met variabelen
 * @param int|null $post_id Het post ID (optioneel, gebruikt global $post als niet opgegeven)
 * @return string De tekst met vervangen variabelen
 */
function tamrank_replace_dynamic_variables($text, $post_id = null) {
    // PHP 8.1+ null-safe check - voorkom deprecation warnings
    if ($text === null || $text === '') {
        return $text ?? '';
    }

    // Zorg dat $text een string is
    $text = (string) $text;

    // Geen variabelen in de tekst? Geen verwerking nodig
    if (strpos($text, '%') === false) {
        return $text;
    }

    if (!$post_id) {
        global $post;
        $post_id = $post ? $post->ID : 0;
    }

    if (!$post_id) {
        return $text;
    }

    $post_obj = get_post($post_id);
    if (!$post_obj) {
        return $text;
    }

    // Bouw de vervangingen array
    $replacements = array(
        '%title%'    => get_the_title($post_id),
        '%sitename%' => get_bloginfo('name'),
        '%excerpt%'  => tamrank_get_post_excerpt($post_id),
        '%date%'     => get_the_date('', $post_id),
        '%category%' => tamrank_get_primary_category($post_id),
        '%tag%'      => tamrank_get_primary_tag($post_id),
    );

    // Vervang alle variabelen
    return str_replace(array_keys($replacements), array_values($replacements), $text);
}

/**
 * Krijg de excerpt van een post
 *
 * @param int $post_id Het post ID
 * @return string De excerpt
 */
function tamrank_get_post_excerpt($post_id) {
    $post = get_post($post_id);
    if (!$post) {
        return '';
    }

    // Eerst kijken of er een handmatige excerpt is
    if (!empty($post->post_excerpt)) {
        return wp_strip_all_tags($post->post_excerpt);
    }

    // Anders genereren uit de content
    $content = $post->post_content;
    $content = wp_strip_all_tags($content);
    $content = strip_shortcodes($content);

    return wp_trim_words($content, 25, '...');
}

/**
 * Krijg de primaire categorie van een post
 *
 * @param int $post_id Het post ID
 * @return string De naam van de primaire categorie
 */
function tamrank_get_primary_category($post_id) {
    $term = tamrank_get_primary_category_term($post_id);
    return $term ? $term->name : '';
}

/**
 * The primary category of a post as a term, or null when it has none.
 *
 * TamRank keeps no primary-category field of its own, so it reads the one the
 * previous SEO plugin left behind, in this order: Yoast
 * (_yoast_wpseo_primary_category), Rank Math (rank_math_primary_category),
 * AIOSEO (the primary_term column of {prefix}aioseo_posts, JSON such as
 * {"category":12}). A stored ID only counts when that category still exists
 * and the post is still in it; otherwise the next source is tried, and in the
 * end the first category WordPress returns.
 *
 * One rule for every reader: %category% in titles and descriptions and the
 * category crumb in the breadcrumb trail. Other hierarchical taxonomies work
 * the same way, each with its own keys: for WooCommerce's product_cat those
 * are _yoast_wpseo_primary_product_cat, rank_math_primary_product_cat and
 * the "product_cat" entry of AIOSEO's primary_term (the product crumb).
 *
 * @since 1.3.14
 * @param int    $post_id  Post ID.
 * @param string $taxonomy Taxonomy, 'category' by default.
 * @return WP_Term|null
 */
function tamrank_get_primary_category_term($post_id, $taxonomy = 'category') {
    $post_id    = (int) $post_id;
    $taxonomy   = (string) $taxonomy;
    $categories = $taxonomy === 'category' ? get_the_category($post_id) : get_the_terms($post_id, $taxonomy);

    if (empty($categories) || is_wp_error($categories)) {
        return null;
    }

    $by_id = array();
    foreach ($categories as $cat) {
        $by_id[(int) $cat->term_id] = $cat;
    }

    // Post meta first (cached with the post), the AIOSEO table query last.
    foreach (array('_yoast_wpseo_primary_' . $taxonomy, 'rank_math_primary_' . $taxonomy) as $meta_key) {
        $candidate = (int) get_post_meta($post_id, $meta_key, true);
        if ($candidate > 0 && isset($by_id[$candidate])) {
            return $by_id[$candidate];
        }
    }

    $candidate = tamrank_get_aioseo_primary_category_id($post_id, $taxonomy);
    if ($candidate > 0 && isset($by_id[$candidate])) {
        return $by_id[$candidate];
    }

    return $categories[0];
}

/**
 * AIOSEO's primary category for a post, read from its own table.
 *
 * AIOSEO keeps it in the primary_term column of {prefix}aioseo_posts as a
 * JSON object keyed by taxonomy (app/Common/Models/Post.php, 5.0.4). The table
 * check runs once per request; a site that never had AIOSEO pays one query.
 *
 * @since 1.3.14
 * @param int    $post_id  Post ID.
 * @param string $taxonomy Taxonomy key in the JSON, 'category' by default.
 * @return int Term ID, or 0.
 */
function tamrank_get_aioseo_primary_category_id($post_id, $taxonomy = 'category') {
    global $wpdb;
    static $has_table = null;

    // Escaped identifier: $wpdb->prefix is [A-Za-z0-9_], so esc_sql() leaves
    // it as it is; it only makes the interpolation below provably safe.
    $table = esc_sql($wpdb->prefix . 'aioseo_posts');
    if (null === $has_table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one existence check per request.
        $has_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table);
        if ($has_table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the esc_sql()'d table identifier ($wpdb->prefix . 'aioseo_posts') is interpolated; no user values.
            $has_table = null !== $wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'primary_term'");
        }
    }
    if (!$has_table) {
        return 0;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the esc_sql()'d table identifier is interpolated; the post ID is bound via prepare().
    $raw = $wpdb->get_var($wpdb->prepare("SELECT primary_term FROM `{$table}` WHERE post_id = %d LIMIT 1", (int) $post_id));
    if (!is_string($raw) || $raw === '') {
        return 0;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded[$taxonomy])) {
        return 0;
    }

    return (int) $decoded[$taxonomy];
}

/**
 * Krijg de primaire tag van een post
 *
 * @param int $post_id Het post ID
 * @return string De naam van de primaire tag
 */
function tamrank_get_primary_tag($post_id) {
    $tags = get_the_tags($post_id);

    if (empty($tags) || is_wp_error($tags)) {
        return '';
    }

    return $tags[0]->name;
}

/**
 * Allowed HTML tags for inline SVG icons rendered from internal config.
 * Used by wp_kses() when echoing trusted SVG markup that we nevertheless
 * want to pass through an HTML filter as defense-in-depth.
 *
 * @return array
 */
function tam_rank_kses_svg() {
    return array(
        'svg'      => array( 'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'xmlns' => true, 'class' => true, 'opacity' => true ),
        'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true ),
        'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'opacity' => true ),
        'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'opacity' => true ),
        'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'opacity' => true ),
        'polyline' => array( 'points' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'fill' => true, 'opacity' => true ),
        'polygon'  => array( 'points' => true, 'fill' => true, 'stroke' => true, 'opacity' => true ),
        'g'        => array( 'fill' => true, 'stroke' => true, 'transform' => true, 'opacity' => true ),
    );
}

/**
 * Mask an API key for safe display.
 *
 * Returns the first 4 characters followed by bullet characters and the last
 * 3 characters (e.g. `AIza••••••••••••xyz`). Empty strings pass through.
 * Short keys (< 8 chars) are fully masked to avoid exposing most of the key.
 *
 * @param string $key The raw API key.
 * @return string     HTML-safe masked key (bullet chars are raw Unicode, not entities).
 */
function tam_rank_mask_api_key( $key ) {
    $key = (string) $key;
    if ( '' === $key ) {
        return '';
    }
    if ( strlen( $key ) < 8 ) {
        return str_repeat( '•', strlen( $key ) );
    }
    return substr( $key, 0, 4 ) . str_repeat( '•', 12 ) . substr( $key, -3 );
}

/**
 * Ensure sensitive API key options are stored with autoload=no.
 *
 * WordPress loads every autoload=yes option into memory on each request via
 * wp_load_alloptions() and many "export all options" backup plugins include
 * that cache in their dumps. Keeping API keys out of the alloptions set
 * reduces the chance that a backup or debug-export leaks the key.
 *
 * Runs idempotently on admin_init — only rewrites the option when its
 * current autoload flag is not a no-autoload value ('no', 'off', 'auto-off').
 */
function tam_rank_ensure_api_keys_not_autoloaded() {
    // 'tamrank_api_key' is a legacy option name read as a fallback by the API
    // client; cover it here so an upgraded site's old key cannot linger in the
    // autoloaded alloptions cache (and thus in backup/debug dumps).
    $sensitive_keys = array( 'tam_rank_api_key', 'tam_rank_pagespeed_api_key', 'tamrank_api_key' );

    foreach ( $sensitive_keys as $opt_name ) {
        $value = get_option( $opt_name, null );
        if ( null === $value || '' === $value ) {
            continue;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct read of the autoload flag on core options ({$wpdb->options}); option_name bound via prepare(); admin_init one-off read, caching not applicable
        $autoload = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                $opt_name
            )
        );

        // WordPress 6.6+ stores autoload=no as 'off' ('auto-off' for its own
        // choice); before, it was 'no'. Comparing with 'no' alone rewrote
        // every key on every admin_init (1.3.14, N1).
        // Re-save with autoload=no on every supported WordPress version (6.0+;
        // wp_set_option_autoload() needs 6.4). update_option with the 3rd arg
        // is a no-op when the value is unchanged, so delete + add to force it.
        if ( ! in_array( $autoload, array( 'no', 'off', 'auto-off' ), true ) ) {
            delete_option( $opt_name );
            add_option( $opt_name, $value, '', 'no' );
        }
    }
}
add_action( 'admin_init', 'tam_rank_ensure_api_keys_not_autoloaded' );

/**
 * Read the pending site-verification nonce, if one is live.
 *
 * Single source of truth for the ownership-proof challenge exposed during site
 * registration. Both public expose surfaces (the /.well-known text endpoint and
 * the tamrank/v1/site-verify REST route) read through this, and LicenseManager
 * writes the option ('tam_rank_verify_challenge', autoload=no, see
 * LicenseManager::OPTION_VERIFY_CHALLENGE). The value is a short-lived, one-time
 * token issued by the VPS — NOT the api_key, and worthless once verified/expired.
 *
 * Expiry is checked at read time (not just on the option TTL) so a stale or
 * object-cached row can never serve a token past its window.
 *
 * @return string The live nonce, or '' when no challenge is pending/valid.
 */
function tamrank_get_pending_verify_nonce() {
    $challenge = get_option( 'tam_rank_verify_challenge' );
    if ( ! is_array( $challenge ) || empty( $challenge['nonce'] ) || empty( $challenge['expires_at'] ) ) {
        return '';
    }
    if ( time() > (int) $challenge['expires_at'] ) {
        return '';
    }
    return (string) $challenge['nonce'];
}

/**
 * Validate that a user-supplied URL points at a public host (SSRF guard).
 *
 * wp_http_validate_url() rejects non-http(s) schemes, embedded credentials,
 * odd ports and the RFC-1918 private ranges (10/8, 172.16/12, 192.168/16,
 * 127/8) — but it does NOT reject the link-local range 169.254.0.0/16, which
 * is exactly the cloud-metadata endpoint (169.254.169.254 on AWS/GCP/Azure).
 * So after the WP check we resolve the host and reject every IP that fails
 * filter_var()'s NO_PRIV_RANGE | NO_RES_RANGE test (covers link-local,
 * loopback, multicast, reserved and private ranges, IPv4 and IPv6).
 *
 * @param string $url User-supplied URL.
 * @return true|WP_Error
 */
function tam_rank_validate_public_url( $url ) {
    $err = function () {
        return new WP_Error( 'unsafe_url', tamrank__( 'error_unsafe_url', 'The URL is not a valid public address.' ) );
    };

    if ( ! wp_http_validate_url( $url ) ) {
        return $err();
    }

    $host = wp_parse_url( $url, PHP_URL_HOST );
    if ( empty( $host ) ) {
        return $err();
    }
    $host = trim( $host, '[]' ); // strip IPv6 brackets

    // Collect the IP(s) the host resolves to.
    $ips = array();
    if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
        $ips[] = $host;
    } else {
        $v4 = gethostbynamel( $host );
        if ( is_array( $v4 ) ) {
            $ips = array_merge( $ips, $v4 );
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record emits warnings on lookup failure; we handle the empty result below.
        $aaaa = @dns_get_record( $host, DNS_AAAA );
        if ( is_array( $aaaa ) ) {
            foreach ( $aaaa as $rec ) {
                if ( ! empty( $rec['ipv6'] ) ) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }
    }

    if ( empty( $ips ) ) {
        return $err(); // unresolvable — refuse rather than let WP_Http guess
    }

    foreach ( $ips as $ip ) {
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
            return $err();
        }
    }

    return true;
}

/**
 * SSRF-safe outbound GET for user-supplied URLs.
 *
 * Validates the URL with tam_rank_validate_public_url() (scheme + resolved-IP
 * private/reserved/link-local block), then fetches via wp_safe_remote_get().
 * Always use this instead of wp_remote_get() when the URL originates from user
 * input. See Plugin-Security-Reference.md (A10 SSRF).
 *
 * Redirects are followed BY HAND, and every Location goes through the same
 * tam_rank_validate_public_url() as the start URL (security review 9 October
 * 2026, A3). Leaving them to WP_Http meant a hop was only checked by core's
 * wp_http_validate_url(): that waves through any hop to this site's own host
 * and anything the http_request_host_is_external filter opens up, and it
 * resolves IPv4 only, so a host whose AAAA record points inward passed. The
 * body is capped with 'limit_response_size', as tam_rank_self_fetch() does.
 *
 * What this does not close: the host is resolved here and again by the HTTP
 * transport, so a DNS answer that changes in between (rebinding) is not
 * caught. The check is for administrators only, which is what keeps that
 * acceptable.
 *
 * @param string $url  User-supplied URL.
 * @param array  $args Optional wp_remote_get args, merged over safe defaults.
 *                     'redirection' is the number of hops to follow (default 3).
 * @return array|WP_Error Response array, or WP_Error if the URL or a hop is unsafe.
 */
function tam_rank_safe_remote_get( $url, $args = array() ) {
    $validation = tam_rank_validate_public_url( $url );
    if ( is_wp_error( $validation ) ) {
        return $validation;
    }

    $defaults = array(
        'timeout'     => 30,
        'redirection' => 3,
        'user-agent'  => 'Tam Rank SEO Audit Bot',
    );

    $request_args = array_merge( $defaults, $args );
    $max_hops     = max( 0, (int) $request_args['redirection'] );

    /**
     * Maximum number of response bytes the URL check reads.
     *
     * @since 1.3.12
     * @param int $bytes Default 2 MB.
     */
    $max_bytes = max( 1, (int) apply_filters( 'tamrank_safe_remote_get_max_bytes', 2 * MB_IN_BYTES ) );

    // Not negotiable by callers: we follow by hand, and the body is bounded.
    $request_args['redirection']         = 0;
    $request_args['limit_response_size'] = $max_bytes;

    $current = $url;

    for ( $hop = 0; $hop <= $max_hops; $hop++ ) {
        $response = wp_safe_remote_get( $current, $request_args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 300 || $code > 399 ) {
            return $response;
        }

        $location = wp_remote_retrieve_header( $response, 'location' );
        if ( is_array( $location ) ) {
            $location = reset( $location );
        }
        if ( ! is_string( $location ) || '' === $location ) {
            return $response; // a redirect without a destination is just a response
        }

        if ( $hop === $max_hops ) {
            break;
        }

        // A Location may be relative; resolve it against the URL that sent it.
        $next       = WP_Http::make_absolute_url( $location, $current );
        $validation = tam_rank_validate_public_url( $next );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $current = $next;
    }

    return new WP_Error( 'tamrank_too_many_redirects', __( 'Refused: too many redirects.', 'tam-rank' ) );
}

/**
 * Fetch one of this site's OWN pages, with the redirect chain and the response
 * size bounded.
 *
 * The security scan of 5 September 2026 flagged the self-fetches in the content
 * and schema analysis: they call wp_remote_get() on a permalink and follow up to
 * five redirects without ever looking at where those redirects go, and they read
 * the body in full however large it is. There is no route from an unauthenticated
 * visitor to a forged permalink, so this is a bound and not a patched hole, but
 * an unbounded hop is a hop the plugin does not decide about.
 *
 * tam_rank_safe_remote_get() cannot serve here. It runs the URL past
 * tam_rank_validate_public_url(), which rejects private and loopback addresses,
 * and a self-fetch is a loopback by definition: on a Local/intranet install the
 * site's own host resolves to 127.0.0.1 and every analysis would go dark. So this
 * is the self-fetch sibling of that function, with the same shape and a different
 * rule: the target does not have to be public, it has to be US.
 *
 * What it bounds:
 *
 *   1. The start URL must live on this site's own host (home_url()), over http
 *      or https. Anything else never leaves the building.
 *   2. Redirects are followed BY HAND, at most three hops, and every Location is
 *      resolved against the URL it came from and must land on that same host
 *      again. WP_Http's own follower cannot do this: 'redirection' only counts
 *      hops, it does not look at the destination.
 *   3. The body is capped with WP_Http's 'limit_response_size', so a page that
 *      streams forever fills a known number of bytes and not the memory limit.
 *
 * @since 1.3.11
 *
 * @param string $url  A permalink on this site.
 * @param array  $args Optional wp_remote_get() args, merged over the defaults.
 *                     'tamrank_redirect_teruggeven' => true returns the redirect
 *                     response that would exceed the hop limit, instead of an
 *                     error, so the caller can decide on it (the background
 *                     content check follows only redirects to the same post).
 * @return array|WP_Error Response array, or WP_Error when the URL or a redirect
 *                        leaves this site.
 */
/**
 * Is this HTML the WordPress login screen (wp-login.php)?
 *
 * A private-site plugin sends visitors to wp-login.php; tam_rank_self_fetch()
 * follows that redirect and gets the login screen with a 200. Its body class
 * (login-action-*) only exists on wp-login.php itself, so a login widget on a
 * normal page does not count. Every self-fetch that keeps a page as a source
 * (content analysis, schema render, detector, link graph) refuses it.
 *
 * @since 1.3.17 (was TamRank_Content_Analyzer::is_login_screen, 1.3.15)
 * @param string $html Page HTML.
 * @return bool
 */
function tam_rank_is_login_screen( $html ) {
    return 1 === preg_match( '/<body[^>]*\bclass=(["\'])[^"\']*\blogin-action-[a-z]/i', (string) $html );
}

function tam_rank_self_fetch( $url, $args = array() ) {
    $host = tam_rank_self_fetch_host();
    if ( '' === $host ) {
        return new WP_Error( 'tamrank_self_fetch_no_host', __( 'Could not determine this site\'s own host.', 'tam-rank' ) );
    }

    if ( ! tam_rank_url_is_own_host( $url, $host ) ) {
        return new WP_Error( 'tamrank_self_fetch_foreign', __( 'Refused: that URL does not belong to this site.', 'tam-rank' ) );
    }

    /**
     * Maximum number of redirects a self-fetch follows.
     *
     * @since 1.3.11
     * @param int $hops Default 3.
     */
    $max_hops = max( 0, (int) apply_filters( 'tamrank_self_fetch_max_redirects', 3 ) );

    /**
     * Maximum number of response bytes a self-fetch reads.
     *
     * @since 1.3.11
     * @param int $bytes Default 2 MB.
     */
    $max_bytes = max( 1, (int) apply_filters( 'tamrank_self_fetch_max_bytes', 2 * MB_IN_BYTES ) );

    $defaults = array(
        'timeout'     => 15,
        // Self-fetch of this site's own permalink. Verify TLS in production; relax only on local WP_DEBUG dev.
        'sslverify'   => ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
        'user-agent'  => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' ),
        'cookies'     => array(),
        'httpversion' => '1.1',
        'blocking'    => true,
    );

    $redirect_teruggeven = ! empty( $args['tamrank_redirect_teruggeven'] );
    unset( $args['tamrank_redirect_teruggeven'] );

    $request_args = array_merge( $defaults, $args );

    // The two arguments this function exists for are not negotiable by callers.
    $request_args['redirection']         = 0; // we follow by hand, see below
    $request_args['limit_response_size'] = $max_bytes;

    $current = $url;

    for ( $hop = 0; $hop <= $max_hops; $hop++ ) {
        $response = wp_remote_get( $current, $request_args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 300 || $code > 399 ) {
            return $response;
        }

        $location = wp_remote_retrieve_header( $response, 'location' );
        if ( is_array( $location ) ) {
            $location = reset( $location );
        }
        if ( ! is_string( $location ) || '' === $location ) {
            return $response; // a redirect without a destination is just a response
        }
        if ( $redirect_teruggeven && $hop === $max_hops ) {
            return $response; // the caller decides on this redirect itself
        }

        // A Location may be relative; resolve it against the URL that sent it.
        $next = WP_Http::make_absolute_url( $location, $current );

        if ( ! tam_rank_url_is_own_host( $next, $host ) ) {
            return new WP_Error(
                'tamrank_self_fetch_offsite_redirect',
                __( 'Refused: this page redirects off this site.', 'tam-rank' )
            );
        }

        $current = $next;
    }

    return new WP_Error( 'tamrank_self_fetch_too_many_redirects', __( 'Refused: too many redirects.', 'tam-rank' ) );
}

/**
 * The host a self-fetch is allowed to talk to: this site's own.
 *
 * @since 1.3.11
 * @return string Lowercased host, or '' when it cannot be read.
 */
function tam_rank_self_fetch_host() {
    $host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
    return is_string( $host ) ? strtolower( $host ) : '';
}

/**
 * Whether a URL is an http(s) URL on this site's own host and port.
 *
 * The scheme may differ from home_url(): a site that is reachable over both http
 * and https is still the same site, and the loopback that WordPress itself uses
 * may differ in scheme from home_url(). The port may not: another port on the
 * same host is another service (a database, a cache, an admin panel), so a URL
 * passes only on the port home_url() uses, or on the default port of its own
 * scheme when home_url() itself sits on a default port.
 *
 * Userinfo ("http://x@this.site/") is refused outright, and so is any URL with a
 * backslash, whitespace or a control character in it. Those are the spots where
 * wp_parse_url() and the Requests library that does the actual fetch can read a
 * different host out of the same string, and a self-fetch never needs them.
 *
 * @since 1.3.11
 * @param string $url  URL to test.
 * @param string $host Expected host, lowercased.
 * @return bool
 */
function tam_rank_url_is_own_host( $url, $host ) {
    if ( ! is_string( $url ) || '' === $url ) {
        return false;
    }

    if ( preg_match( '/[\\\\\s\x00-\x1f\x7f]/', $url ) ) {
        return false;
    }

    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) ) {
        return false;
    }

    $scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
    if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
        return false;
    }

    if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
        return false;
    }

    // An '@' anywhere in the authority is userinfo to some parser, whatever this one made of it.
    $after_scheme = substr( $url, strlen( $scheme ) + 3 );
    $authority    = (string) strtok( $after_scheme, '/?#' );
    if ( false !== strpos( $authority, '@' ) ) {
        return false;
    }

    if ( ! isset( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
        return false;
    }

    if ( strtolower( $parts['host'] ) !== $host ) {
        return false;
    }

    return tam_rank_url_port_is_own( $scheme, isset( $parts['port'] ) ? (int) $parts['port'] : null );
}

/**
 * Whether a port on this site's own host is the port the site itself answers on.
 *
 * @since 1.3.11
 * @param string   $scheme 'http' or 'https', lowercased.
 * @param int|null $port   Explicit port from the URL, or null when it has none.
 * @return bool
 */
function tam_rank_url_port_is_own( $scheme, $port ) {
    $defaults = array(
        'http'  => 80,
        'https' => 443,
    );

    $home        = wp_parse_url( home_url( '/' ) );
    $home_scheme = ( is_array( $home ) && isset( $home['scheme'] ) ) ? strtolower( (string) $home['scheme'] ) : 'http';
    $home_def    = isset( $defaults[ $home_scheme ] ) ? $defaults[ $home_scheme ] : 80;
    $home_port   = ( is_array( $home ) && isset( $home['port'] ) ) ? (int) $home['port'] : $home_def;
    $url_def     = isset( $defaults[ $scheme ] ) ? $defaults[ $scheme ] : 80;
    $url_port    = null === $port ? $url_def : (int) $port;

    if ( $url_port === $home_port ) {
        return true;
    }

    // The same site over the other scheme: both sides on their own default port.
    return $home_port === $home_def && $url_port === $url_def;
}

/**
 * Resolve a file path and refuse it when it lands outside the uploads directory.
 *
 * The WebP pipeline derives its paths from attachment metadata: the sizes array
 * carries a bare filename per size, and the code glues that onto the directory of
 * the attached file. The 5 September 2026 security scan found no route for an
 * unprivileged user to plant that metadata, so this is defence against metadata
 * from somewhere else in the stack rather than a patched hole. But a generator
 * that writes a file and a delete hook that removes one should both be able to
 * say where they are allowed to do that, and neither could.
 *
 * The directory is resolved with realpath(), not the whole path: the .webp twin a
 * caller is about to write does not exist yet, and realpath() on a missing file
 * returns false. Resolving the parent and re-attaching the basename handles both
 * cases and still collapses '..' and symlinks, which a string comparison alone
 * would walk straight past.
 *
 * @since 1.3.11
 *
 * @param string $path Absolute path, or one built from attachment metadata.
 * @return string|false The resolved absolute path, or false when it is outside
 *                      the uploads directory (or the directory does not exist).
 */
function tam_rank_uploads_path( $path ) {
    if ( ! is_string( $path ) || '' === $path ) {
        return false;
    }

    // A path with a null byte never reaches the filesystem functions.
    if ( false !== strpos( $path, "\0" ) ) {
        return false;
    }

    $uploads = wp_get_upload_dir();
    if ( empty( $uploads['basedir'] ) || ! empty( $uploads['error'] ) ) {
        return false;
    }

    $base_real = realpath( $uploads['basedir'] );
    if ( false === $base_real ) {
        return false;
    }
    $base = trailingslashit( wp_normalize_path( $base_real ) );

    $dir_real = realpath( dirname( $path ) );
    if ( false === $dir_real ) {
        return false;
    }

    $resolved = trailingslashit( wp_normalize_path( $dir_real ) ) . basename( $path );

    if ( 0 !== strpos( $resolved, $base ) ) {
        return false;
    }

    return $resolved;
}

/**
 * Request-scoped cache for get_option() calls.
 *
 * WordPress already caches autoloaded options via wp_load_alloptions(), but
 * (a) autoload=no options (like API keys) bypass that cache and hit the DB
 * each call, and (b) on hosts that disable the alloptions cache, even
 * autoloaded options cause repeated DB hits when read multiple times per
 * request. This helper gives a uniform request-scope cache that sits above
 * WP's own caching and is automatically invalidated when the option changes.
 *
 * Cache is invalidated via updated_option/added_option/deleted_option hooks
 * registered below.
 *
 * @param string $key     Option name.
 * @param mixed  $default Default value if option is missing.
 * @return mixed          Option value, or $default.
 */
function tam_rank_cached_option( $key, $default = false ) {
    global $tam_rank_option_cache;
    if ( ! is_array( $tam_rank_option_cache ) ) {
        $tam_rank_option_cache = array();
    }
    if ( ! array_key_exists( $key, $tam_rank_option_cache ) ) {
        $tam_rank_option_cache[ $key ] = get_option( $key, $default );
    }
    return $tam_rank_option_cache[ $key ];
}

/**
 * Invalidate the request-scope option cache for a specific key.
 * Hooked to option mutation actions so mid-request writes are never stale.
 *
 * @param string $option Option name that was mutated.
 */
function tam_rank_cached_option_invalidate( $option ) {
    global $tam_rank_option_cache;
    if ( isset( $tam_rank_option_cache[ $option ] ) ) {
        unset( $tam_rank_option_cache[ $option ] );
    }
}
add_action( 'updated_option', 'tam_rank_cached_option_invalidate' );
add_action( 'added_option',   'tam_rank_cached_option_invalidate' );
add_action( 'deleted_option', 'tam_rank_cached_option_invalidate' );

/**
 * Render an info-icon tooltip using the canonical .tr-tooltip component.
 *
 * Replaces the legacy .tam-info-icon[data-tooltip="…"] pattern with a
 * keyboard-accessible button + role="tooltip" bubble.
 *
 * @param string $text   Tooltip body text (plain text, may contain inline HTML).
 * @param array  $args   Optional. {
 *     @type string $position  Position modifier: 'top'|'bottom'|'right'|'left'. Default 'bottom'.
 *     @type string $size      Size modifier: 'sm'|'md'|'lg'. Default 'md'.
 *     @type string $variant   Theme variant: 'dark'|'light'. Default 'dark'.
 *     @type string $title     Optional bold title shown above the body text.
 *     @type bool   $allow_html  Treat $text as HTML (no esc_html). Default false.
 * }
 * @return string HTML markup.
 */
function tamrank_render_info_tooltip( $text, $args = array() ) {
    static $counter = 0;
    $counter++;
    $id = 'tt-info-' . $counter;

    $defaults = array(
        'position'   => 'bottom',
        'size'       => 'md',
        'variant'    => 'dark',
        'title'      => '',
        'allow_html' => false,
    );
    $args = array_merge( $defaults, $args );

    $classes = array( 'tr-tooltip' );
    if ( in_array( $args['position'], array( 'top', 'bottom', 'right', 'left' ), true ) && $args['position'] !== 'top' ) {
        $classes[] = 'tr-tooltip--' . $args['position'];
    }
    if ( in_array( $args['size'], array( 'sm', 'md', 'lg' ), true ) ) {
        $classes[] = 'tr-tooltip--' . $args['size'];
    }
    if ( $args['variant'] === 'light' ) {
        $classes[] = 'tr-tooltip--light';
    }

    $body = $args['allow_html'] ? $text : esc_html( $text );
    $title_html = '';
    if ( ! empty( $args['title'] ) ) {
        $title_html = '<strong>' . esc_html( $args['title'] ) . '</strong>';
    }

    $svg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>'
        . '</svg>';

    return sprintf(
        '<span class="%s"><button type="button" class="tr-tooltip-trigger" aria-label="%s" aria-describedby="%s">%s</button><span class="tr-tooltip__bubble" role="tooltip" id="%s">%s%s</span></span>',
        esc_attr( implode( ' ', $classes ) ),
        // The button holds only an icon: give it a name for screen readers (N38).
        esc_attr( tamrank__( 'tooltip_more_info', 'More information' ) ),
        esc_attr( $id ),
        $svg,
        esc_attr( $id ),
        $title_html,
        $body
    );
}

/**
 * Human-readable time difference in the plugin language.
 *
 * Same units and rounding as WP human_time_diff(), but the words come from
 * the TamRank translations. switch_to_locale() only helps when WordPress has
 * that language pack installed; without one the NL audit read "1 second
 * geleden".
 *
 * @param int      $from Unix timestamp from which the difference begins.
 * @param int|null $to   Unix timestamp to which the difference ends. Default: now.
 * @return string Human-readable time difference in plugin language.
 */
function tamrank_human_time_diff( $from, $to = null ) {
    if ( null === $to ) {
        $to = current_time( 'timestamp' );
    }

    $diff = (int) abs( (int) $to - (int) $from );

    if ( $diff < MINUTE_IN_SECONDS ) {
        $n    = max( $diff, 1 );
        $unit = array( tamrank__( 'time_diff_second', '%s second' ), tamrank__( 'time_diff_seconds', '%s seconds' ) );
    } elseif ( $diff < HOUR_IN_SECONDS ) {
        $n    = max( (int) round( $diff / MINUTE_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_min', '%s min' ), tamrank__( 'time_diff_mins', '%s mins' ) );
    } elseif ( $diff < DAY_IN_SECONDS ) {
        $n    = max( (int) round( $diff / HOUR_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_hour', '%s hour' ), tamrank__( 'time_diff_hours', '%s hours' ) );
    } elseif ( $diff < WEEK_IN_SECONDS ) {
        $n    = max( (int) round( $diff / DAY_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_day', '%s day' ), tamrank__( 'time_diff_days', '%s days' ) );
    } elseif ( $diff < MONTH_IN_SECONDS ) {
        $n    = max( (int) round( $diff / WEEK_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_week', '%s week' ), tamrank__( 'time_diff_weeks', '%s weeks' ) );
    } elseif ( $diff < YEAR_IN_SECONDS ) {
        $n    = max( (int) round( $diff / MONTH_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_month', '%s month' ), tamrank__( 'time_diff_months', '%s months' ) );
    } else {
        $n    = max( (int) round( $diff / YEAR_IN_SECONDS ), 1 );
        $unit = array( tamrank__( 'time_diff_year', '%s year' ), tamrank__( 'time_diff_years', '%s years' ) );
    }

    return sprintf( 1 === $n ? $unit[0] : $unit[1], number_format_i18n( $n ) );
}

/**
 * Advanced robots directives (FREE, since 1.3.7)
 * -----------------------------------------------------------------------------
 * noindex / nofollow keep their own meta keys and their own output path so no
 * migration is needed. Everything below is additive: seven extra directives that
 * can be set per post/page/CPT and per taxonomy term.
 */

/**
 * Definition of the advanced robots directives.
 *
 * Single source of truth for the meta keys, the field type and the directive
 * name that ends up in the <meta name="robots"> tag. Used by the meta box, the
 * taxonomy screen, the save handlers and the front-end output.
 *
 * @return array<string,array{key:string,type:string,directive:string}>
 */
function tamrank_robots_directive_defs() {
    return array(
        'noarchive'         => array( 'key' => '_tam_rank_noarchive',         'type' => 'bool', 'directive' => 'noarchive' ),
        'nosnippet'         => array( 'key' => '_tam_rank_nosnippet',         'type' => 'bool', 'directive' => 'nosnippet' ),
        'noimageindex'      => array( 'key' => '_tam_rank_noimageindex',      'type' => 'bool', 'directive' => 'noimageindex' ),
        'notranslate'       => array( 'key' => '_tam_rank_notranslate',       'type' => 'bool', 'directive' => 'notranslate' ),
        'max_snippet'       => array( 'key' => '_tam_rank_max_snippet',       'type' => 'int',  'directive' => 'max-snippet' ),
        'max_image_preview' => array( 'key' => '_tam_rank_max_image_preview', 'type' => 'enum', 'directive' => 'max-image-preview' ),
        'max_video_preview' => array( 'key' => '_tam_rank_max_video_preview', 'type' => 'int',  'directive' => 'max-video-preview' ),
    );
}

/**
 * Allowed values for the max-image-preview enum.
 *
 * @return string[]
 */
function tamrank_robots_image_preview_values() {
    return array( 'none', 'standard', 'large' );
}

/**
 * Sanitize one raw directive value coming from $_POST.
 *
 * Returns '' when the value must not be stored at all (empty / invalid), so the
 * caller can delete the meta row instead of writing a meaningless value.
 *
 * @param string $name Directive name as used in tamrank_robots_directive_defs().
 * @param mixed  $raw  Raw, unslashed request value.
 * @return string Sanitized value, or '' when nothing should be stored.
 */
function tamrank_sanitize_robots_value( $name, $raw ) {
    $defs = tamrank_robots_directive_defs();
    if ( ! isset( $defs[ $name ] ) ) {
        return '';
    }

    switch ( $defs[ $name ]['type'] ) {
        case 'bool':
            return ! empty( $raw ) ? '1' : '';

        case 'int':
            $raw = trim( (string) $raw );
            if ( $raw === '' ) {
                return '';
            }
            // Only an optional single leading minus followed by digits. -1 means
            // "no limit"; anything below -1 is meaningless to search engines.
            if ( ! preg_match( '/^-?\d+$/', $raw ) ) {
                return '';
            }
            $int = (int) $raw;
            if ( $int < -1 ) {
                return '';
            }
            return (string) $int;

        case 'enum':
            $raw = sanitize_key( (string) $raw );
            return in_array( $raw, tamrank_robots_image_preview_values(), true ) ? $raw : '';
    }

    return '';
}

/**
 * Read the stored advanced directives for one object.
 *
 * @param int    $object_id   Post ID or term ID.
 * @param string $object_type 'post' or 'term'.
 * @return array<string,string> Directive name => stored value ('' when unset).
 */
function tamrank_get_robots_directive_values( $object_id, $object_type = 'post' ) {
    $object_id = (int) $object_id;
    $values    = array();

    foreach ( tamrank_robots_directive_defs() as $name => $def ) {
        if ( $object_id <= 0 ) {
            $values[ $name ] = '';
            continue;
        }
        $stored = ( $object_type === 'term' )
            ? get_term_meta( $object_id, $def['key'], true )
            : get_post_meta( $object_id, $def['key'], true );

        // Re-sanitize on read: a value written by an older version or by code
        // outside the plugin never reaches the output tag unchecked.
        $values[ $name ] = tamrank_sanitize_robots_value( $name, $stored );
    }

    return $values;
}

/**
 * Build the advanced directive strings for one object.
 *
 * @param int    $object_id   Post ID or term ID.
 * @param string $object_type 'post' or 'term'.
 * @return string[] e.g. array('noarchive', 'max-snippet:120')
 */
function tamrank_build_robots_directives( $object_id, $object_type = 'post' ) {
    $defs   = tamrank_robots_directive_defs();
    $values = tamrank_get_robots_directive_values( $object_id, $object_type );
    $out    = array();

    foreach ( $defs as $name => $def ) {
        $value = $values[ $name ];
        if ( $value === '' ) {
            continue;
        }
        if ( $def['type'] === 'bool' ) {
            $out[] = $def['directive'];
        } else {
            $out[] = $def['directive'] . ':' . $value;
        }
    }

    return $out;
}

/**
 * Has a page its own robots setting?
 *
 * The one rule behind the contextual noindex (a post type, taxonomy or archive
 * type flagged noindex, a 404): it only applies to a page that sets nothing
 * itself. A page with only "noarchive" or "max-snippet:90" counts as set and
 * stays indexable. filter_robots(), the X-Robots-Tag header and the sitemap
 * all ask this function, so the three never disagree (1.3.14).
 *
 * @since 1.3.14
 * @param bool     $noindex  Own noindex.
 * @param bool     $nofollow Own nofollow.
 * @param string[] $advanced Own advanced directives, see tamrank_build_robots_directives().
 * @return bool
 */
function tamrank_robots_has_own( $noindex, $nofollow, array $advanced ) {
    return (bool) $noindex || (bool) $nofollow || ! empty( $advanced );
}

/**
 * The post meta keys a page's own robots setting lives in.
 *
 * @since 1.3.14
 * @return string[]
 */
function tamrank_robots_meta_keys() {
    $keys = array( '_tam_rank_noindex', '_tam_rank_nofollow' );
    foreach ( tamrank_robots_directive_defs() as $def ) {
        $keys[] = $def['key'];
    }
    return $keys;
}

/**
 * Does a post of a type flagged noindex send noindex, judged from its meta?
 *
 * For readers that hold the raw meta of many posts at once (the sitemap reads
 * it in one query) instead of one post per request. The same reading as the
 * front end: noindex and nofollow as booleans, the advanced directives
 * re-sanitized, so a value the front end ignores is ignored here too.
 *
 * @since 1.3.14
 * @param array $meta Meta key => raw value, for the keys of tamrank_robots_meta_keys(); missing keys count as unset.
 * @return bool True when the page sends noindex.
 */
function tamrank_noindex_type_post_sends_noindex( array $meta ) {
    $noindex  = ! empty( $meta['_tam_rank_noindex'] );
    $nofollow = ! empty( $meta['_tam_rank_nofollow'] );
    $advanced = array();
    foreach ( tamrank_robots_directive_defs() as $name => $def ) {
        if ( isset( $meta[ $def['key'] ] ) && tamrank_sanitize_robots_value( $name, $meta[ $def['key'] ] ) !== '' ) {
            $advanced[] = $name;
        }
    }

    return $noindex || ! tamrank_robots_has_own( $noindex, $nofollow, $advanced );
}

/**
 * Persist the advanced directives from a $_POST-shaped array.
 *
 * The caller is responsible for the nonce and capability check; this helper only
 * sanitizes and writes. Field names in the request mirror the meta keys.
 *
 * @param int    $object_id   Post ID or term ID.
 * @param array  $source      Unslashed request data.
 * @param string $object_type 'post' or 'term'.
 * @return void
 */
function tamrank_save_robots_directives( $object_id, $source, $object_type = 'post' ) {
    $object_id = (int) $object_id;
    if ( $object_id <= 0 ) {
        return;
    }

    foreach ( tamrank_robots_directive_defs() as $name => $def ) {
        $raw   = isset( $source[ $def['key'] ] ) ? $source[ $def['key'] ] : '';
        $value = tamrank_sanitize_robots_value( $name, $raw );

        if ( $value === '' ) {
            if ( $object_type === 'term' ) {
                delete_term_meta( $object_id, $def['key'] );
            } else {
                delete_post_meta( $object_id, $def['key'] );
            }
            continue;
        }

        if ( $object_type === 'term' ) {
            update_term_meta( $object_id, $def['key'], $value );
        } else {
            update_post_meta( $object_id, $def['key'], $value );
        }
    }
}

/**
 * Render one robots directive as a checkbox with its name and a one-line
 * explanation underneath.
 *
 * Shared by every robots surface (post meta box, taxonomy term screen, advanced
 * panel) so all of them get the same green checkbox instead of WP-admin's blue
 * default: WP sets `appearance: none` on admin checkboxes, which makes CSS
 * `accent-color` a no-op, so the box has to be painted by us.
 *
 * @param array $args {
 *     @type string $id      Element id, must be unique on the screen.
 *     @type string $name    Field name (the meta key).
 *     @type bool   $checked Whether the box is ticked.
 *     @type string $label   Directive name, e.g. 'Noindex'.
 *     @type string $desc    One-line explanation, optional.
 * }
 * @return void
 */
function tamrank_render_robots_checkbox( $args ) {
    $args = array_merge(
        array(
            'id'      => '',
            'name'    => '',
            'checked' => false,
            'label'   => '',
            'desc'    => '',
        ),
        $args
    );
    ?>
    <label class="tr-robots__opt" for="<?php echo esc_attr( $args['id'] ); ?>">
        <input type="checkbox" class="tr-robots__check"
               id="<?php echo esc_attr( $args['id'] ); ?>"
               name="<?php echo esc_attr( $args['name'] ); ?>" value="1"
               <?php checked( $args['checked'] ); ?>>
        <span class="tr-robots__text">
            <span class="tr-robots__name"><?php echo esc_html( $args['label'] ); ?></span>
            <?php if ( $args['desc'] !== '' ) : ?>
                <span class="tr-robots__desc"><?php echo esc_html( $args['desc'] ); ?></span>
            <?php endif; ?>
        </span>
    </label>
    <?php
}

/**
 * Render the advanced robots directive fields.
 *
 * Shared by the post meta box and the taxonomy term screen so both surfaces stay
 * identical. Output only — the caller supplies the nonce and handles the save.
 *
 * Collapsed by default: seven extra directives are noise for the vast majority
 * of pages. It opens on load when something is set, and the summary carries a
 * counter, so a collapsed panel can never hide an active directive.
 *
 * @param array  $values    Directive name => stored value, from tamrank_get_robots_directive_values().
 * @param string $id_prefix Prefix for the element ids, to keep them unique per screen.
 * @return void
 */
function tamrank_render_advanced_robots_fields( $values, $id_prefix = 'post' ) {
    $defs      = tamrank_robots_directive_defs();
    $id_prefix = sanitize_key( $id_prefix );

    $labels = array(
        'noarchive'    => array( tamrank__( 'noarchive', 'Noarchive' ), tamrank__( 'noarchive_help', 'No cached copy of this page' ) ),
        'nosnippet'    => array( tamrank__( 'nosnippet', 'Nosnippet' ), tamrank__( 'nosnippet_help', 'No text snippet or video preview' ) ),
        'noimageindex' => array( tamrank__( 'noimageindex', 'Noimageindex' ), tamrank__( 'noimageindex_help', 'Do not index images on this page' ) ),
        'notranslate'  => array( tamrank__( 'notranslate', 'Notranslate' ), tamrank__( 'notranslate_help', 'Do not offer a translation of this page' ) ),
    );

    $not_set = tamrank__( 'robots_not_set', 'Not set' );

    // An empty string is "not set" for every directive, boolean or not, because
    // tamrank_sanitize_robots_value() normalises unticked boxes to ''.
    $active = 0;
    foreach ( array_keys( $defs ) as $name ) {
        if ( isset( $values[ $name ] ) && $values[ $name ] !== '' ) {
            $active++;
        }
    }
    ?>
    <?php
    /* translators: %d: number of advanced robots directives that are set. */
    $count_label = tamrank__( 'robots_advanced_active', '%d active' );
    ?>
    <details class="tr-robots-adv" data-tr-count-label="<?php echo esc_attr( $count_label ); ?>"<?php echo $active > 0 ? ' open' : ''; ?>>
        <summary class="tr-robots-adv__summary">
            <svg class="tr-robots-adv__chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M6 3l5 5-5 5"/>
            </svg>
            <span class="tr-robots-adv__label"><?php echo esc_html( tamrank__( 'robots_advanced', 'Advanced directives' ) ); ?></span>
            <?php // Always rendered so tr-robots.js only has to toggle it; hidden while nothing is set. ?>
            <span class="tr-robots-adv__count"<?php echo $active > 0 ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( $count_label, $active ) ); ?></span>
        </summary>

        <div class="tr-robots-adv__body">
            <p class="tr-robots-adv__hint">
                <?php echo esc_html( tamrank__( 'robots_advanced_help', 'Extra instructions for search engines. Leave these alone unless you know you need them.' ) ); ?>
            </p>

            <div class="tr-robots__grid">
                <?php foreach ( $labels as $name => $label ) : ?>
                    <?php
                    tamrank_render_robots_checkbox(
                        array(
                            'id'      => $id_prefix . '-' . $defs[ $name ]['key'],
                            'name'    => $defs[ $name ]['key'],
                            'checked' => $values[ $name ] === '1',
                            'label'   => $label[0],
                            'desc'    => $label[1],
                        )
                    );
                    ?>
                <?php endforeach; ?>
            </div>

            <div class="tr-robots-adv__limits">
                <?php
                $snippet_id = $id_prefix . '-' . $defs['max_snippet']['key'];
                $image_id   = $id_prefix . '-' . $defs['max_image_preview']['key'];
                $video_id   = $id_prefix . '-' . $defs['max_video_preview']['key'];
                ?>
                <div class="tr-robots-adv__limit">
                    <label for="<?php echo esc_attr( $snippet_id ); ?>">
                        <?php echo esc_html( tamrank__( 'max_snippet_label', 'Max snippet' ) ); ?>
                        <?php echo tamrank_render_info_tooltip( tamrank__( 'max_snippet_help', 'Maximum number of characters in a text snippet. Use -1 for no limit; leave empty to not set it.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?>
                    </label>
                    <input type="number" step="1" min="-1" class="tam-input"
                           id="<?php echo esc_attr( $snippet_id ); ?>"
                           name="<?php echo esc_attr( $defs['max_snippet']['key'] ); ?>"
                           value="<?php echo esc_attr( $values['max_snippet'] ); ?>"
                           placeholder="<?php echo esc_attr( $not_set ); ?>">
                </div>

                <div class="tr-robots-adv__limit">
                    <label for="<?php echo esc_attr( $image_id ); ?>">
                        <?php echo esc_html( tamrank__( 'max_image_preview_label', 'Max image preview' ) ); ?>
                        <?php echo tamrank_render_info_tooltip( tamrank__( 'max_image_preview_help', 'Largest image preview search engines may show for this page.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?>
                    </label>
                    <?php
                    $enum_labels = array(
                        'none'     => tamrank__( 'max_image_preview_none', 'None' ),
                        'standard' => tamrank__( 'max_image_preview_standard', 'Standard' ),
                        'large'    => tamrank__( 'max_image_preview_large', 'Large' ),
                    );
                    ?>
                    <select class="tam-input" id="<?php echo esc_attr( $image_id ); ?>"
                            name="<?php echo esc_attr( $defs['max_image_preview']['key'] ); ?>">
                        <option value=""><?php echo esc_html( $not_set ); ?></option>
                        <?php foreach ( tamrank_robots_image_preview_values() as $enum_value ) : ?>
                            <option value="<?php echo esc_attr( $enum_value ); ?>" <?php selected( $values['max_image_preview'], $enum_value ); ?>>
                                <?php echo esc_html( $enum_labels[ $enum_value ] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="tr-robots-adv__limit">
                    <label for="<?php echo esc_attr( $video_id ); ?>">
                        <?php echo esc_html( tamrank__( 'max_video_preview_label', 'Max video preview' ) ); ?>
                        <?php echo tamrank_render_info_tooltip( tamrank__( 'max_video_preview_help', 'Maximum number of seconds of a video preview. Use -1 for no limit; leave empty to not set it.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?>
                    </label>
                    <input type="number" step="1" min="-1" class="tam-input"
                           id="<?php echo esc_attr( $video_id ); ?>"
                           name="<?php echo esc_attr( $defs['max_video_preview']['key'] ); ?>"
                           value="<?php echo esc_attr( $values['max_video_preview'] ); ?>"
                           placeholder="<?php echo esc_attr( $not_set ); ?>">
                </div>
            </div>
        </div>
    </details>
    <?php
}

/**
 * Whether the TamRank XML sitemap is switched on.
 *
 * Missing key means ON. That keeps every running installation behaving exactly as
 * before (no upgrade backfill, see the migration wizard notes) and matches what all
 * three competitors do with their own master switch.
 *
 * IMPORTANT: this deliberately does NOT read the legacy 'auto_generate' key. That key
 * never had an input field while it was in the sanitizer whitelist, so on every install
 * that ever saved the settings page it is stored as false. Reading it would silently
 * switch the sitemap off on those sites during a plain plugin update.
 *
 * @return bool True when the sitemap should be served.
 */
function tam_rank_sitemap_is_enabled() {
    $settings = tam_rank_cached_option( 'tam_rank_sitemap_settings', array() );

    if ( ! is_array( $settings ) || ! array_key_exists( 'sitemap_enabled', $settings ) ) {
        return true;
    }

    return (bool) $settings['sitemap_enabled'];
}

/**
 * Whether a Sitemap: value points at a sitemap TamRank itself serves.
 *
 * TamRank serves exactly two shapes: <home>/sitemap.xml and the <home>/sitemap-*.xml
 * sub-sitemaps. Everything else stays out of scope on purpose - core's
 * /wp-sitemap.xml, a same-host sitemap from another plugin (Yoast's
 * /sitemap_index.xml, say) and any external host are lines the user or another tool
 * put there, not ours to remove.
 *
 * Relative or otherwise host-less values are treated as NOT ours and are left alone.
 * The robots.txt spec requires an absolute URL in a Sitemap: directive, so such a line
 * is invalid either way; deleting it would mean guessing that we wrote it.
 *
 * @param string $url      Value of the Sitemap: directive.
 * @param string $own_host Lower-cased host of home_url().
 * @param string $own_base Path prefix of home_url() without trailing slash ('' at root).
 * @return bool
 */
function tam_rank_is_own_sitemap_url( $url, $own_host, $own_base ) {
    $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

    if ( '' === $host || $host !== $own_host ) {
        return false;
    }

    return null !== tam_rank_own_sitemap_path( $url, $own_base );
}

/**
 * The sitemap path inside a URL, when that URL has the shape TamRank serves.
 *
 * Split off from tam_rank_is_own_sitemap_url() so the host test and the shape
 * test can be asked separately: the stale-Sitemap check below needs a URL that
 * has our shape but NOT our host, which is exactly a line left over from a
 * domain move.
 *
 * @param string $url      Value of the Sitemap: directive.
 * @param string $own_base Path prefix of home_url() without trailing slash ('' at root).
 * @return string|null Path below the install root ('/sitemap.xml'), or null when the
 *                     URL is not a sitemap TamRank would serve.
 */
function tam_rank_own_sitemap_path( $url, $own_base ) {
    $path = (string) wp_parse_url( $url, PHP_URL_PATH );
    if ( '' === $path ) {
        return null;
    }

    // A WordPress in a subdirectory serves /subdir/sitemap.xml; compare below the
    // install root, not below the domain root.
    if ( '' !== $own_base ) {
        if ( 0 !== strpos( $path, $own_base . '/' ) ) {
            return null;
        }
        $path = substr( $path, strlen( $own_base ) );
    }

    return 1 === preg_match( '#^/sitemap(-[^/]*)?\.xml$#i', $path ) ? $path : null;
}

/**
 * Remove Sitemap: directives that point at our own sitemap.
 *
 * robots.txt is free-form text in TamRank, so the stored value keeps advertising
 * <home>/sitemap.xml even after the master switch is turned off. Matching happens on
 * our own sitemap URL, not merely on our host: with the switch off, core's
 * /wp-sitemap.xml is exactly what a user would want to advertise instead, and a
 * same-host sitemap from another tool is none of our business either. That is also
 * what the UI promises - only "the Sitemap line to TamRank" is not served.
 *
 * NB: the migration path has its own, deliberately broader rule in
 * TamRank_Settings_Migrator::build_robots_target() - there we are rewriting an
 * imported robots.txt from another SEO plugin, where any same-host sitemap line IS the
 * line being replaced.
 *
 * @param string $robots_txt Raw robots.txt body.
 * @param bool   $force      Strip regardless of the master switch.
 * @return string
 */
function tam_rank_strip_own_sitemap_directives( $robots_txt, $force = false ) {
    if ( ! $force && tam_rank_sitemap_is_enabled() ) {
        return $robots_txt;
    }

    $own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $own_base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
    $lines    = preg_split( '/\R/', (string) $robots_txt );
    $kept     = array();

    foreach ( $lines as $line ) {
        if ( preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m ) ) {
            if ( tam_rank_is_own_sitemap_url( $m[1], $own_host, $own_base ) ) {
                continue;
            }
        }
        $kept[] = $line;
    }

    // Collapse the blank line that a removed directive can leave behind at the end.
    return rtrim( implode( "\n", $kept ) );
}

/**
 * Sitemap: lines that carry our own sitemap shape on somebody else's host.
 *
 * The Sitemap: line is composed once, at activation, out of home_url() (see
 * set_default_options()), and never again. Move the site - staging to live,
 * http to https, a domain change - and that line keeps advertising the address
 * the site had on the day the plugin was switched on. Nothing downstream
 * repairs it: the robots.txt body is free-form user text and TamRank does not
 * rewrite user text.
 *
 * So this only reports. Matching is deliberately narrow: the path has to be a
 * sitemap TamRank itself serves (/sitemap.xml or /sitemap-*.xml, below the
 * install root) while the host is not ours. A Sitemap: line pointing at some
 * other website's sitemap is a supported thing to have - the card says so in
 * as many words - and never matches here. A host-less (relative) value does
 * not match either; that line is invalid robots.txt whatever we think of it,
 * and we would be guessing that we wrote it.
 *
 * @param string $robots_txt Raw robots.txt body.
 * @return array[] One entry per stale line: line (index), url, offset (of the
 *                 URL inside the line) and fixed (the same sitemap on this site).
 */
function tam_rank_stale_sitemap_directives( $robots_txt ) {
    $own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $own_base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
    $stale    = array();

    if ( '' === $own_host ) {
        return $stale;
    }

    foreach ( preg_split( '/\R/', (string) $robots_txt ) as $index => $line ) {
        if ( ! preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m, PREG_OFFSET_CAPTURE ) ) {
            continue;
        }

        $url  = $m[1][0];
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

        if ( '' === $host || $host === $own_host ) {
            continue;
        }

        $path = tam_rank_own_sitemap_path( $url, $own_base );
        if ( null === $path ) {
            continue;
        }

        $stale[] = array(
            'line'   => $index,
            'url'    => $url,
            'offset' => $m[1][1],
            'fixed'  => home_url( $path ),
        );
    }

    return $stale;
}

/**
 * The same robots.txt with every stale Sitemap: line pointed at this site.
 *
 * Only ever called from the button in the robots.txt card, never on a read: the
 * user presses it, the corrected text goes into the editor field and saves
 * through the normal settings form. The rest of every line is left exactly as
 * it was - only the URL token is swapped - so a trailing comment or unusual
 * spacing survives.
 *
 * @param string $robots_txt Raw robots.txt body.
 * @return string
 */
function tam_rank_fix_stale_sitemap_directives( $robots_txt ) {
    $stale = tam_rank_stale_sitemap_directives( $robots_txt );

    if ( empty( $stale ) ) {
        return (string) $robots_txt;
    }

    $lines = preg_split( '/\R/', (string) $robots_txt );

    foreach ( $stale as $hit ) {
        $lines[ $hit['line'] ] = substr_replace(
            $lines[ $hit['line'] ],
            $hit['fixed'],
            $hit['offset'],
            strlen( $hit['url'] )
        );
    }

    return implode( "\n", $lines );
}

/**
 * What the robots.txt card says about itself, in one shot.
 *
 * Presentation only. Every fact below comes from a check that already existed and
 * already decided something on this screen or in the serve path - the physical file,
 * the blog_public bypass in custom_robots_txt(), the stale Sitemap: report and the
 * sitemap master switch. Nothing here fetches, probes or detects anything new: no
 * outbound call, no filesystem write, no option.
 *
 * The deliberate limit: this describes what WORDPRESS HANDS OUT. It says nothing
 * about whether a crawler actually reaches the site - hosting, a CDN or a firewall
 * sit in front of WordPress and are invisible from here. The card carries that
 * caveat in as many words, because "all green" reads as "crawlers can get in" and
 * that is the one thing this screen cannot know.
 *
 * @return array {
 *     @type string $server   'file' | 'nonpublic' | 'tamrank' | 'wordpress'.
 *     @type string $file     Absolute path of the physical robots.txt, or ''.
 *     @type array  $stale    Stale Sitemap: lines, from tam_rank_stale_sitemap_directives().
 *     @type string $fixed    The body with those lines repaired, for the fix button.
 *     @type bool   $sitemap  Whether the TamRank XML sitemap is switched on.
 *     @type bool   $own_line Whether the body carries a Sitemap: line of our own shape.
 *     @type string $level    'ok' | 'off' | 'attention'.
 * }
 */
function tam_rank_robots_status() {
    $body     = (string) tam_rank_cached_option( 'tam_rank_robots_txt', '' );
    $file     = TamRank_Physical_Robots::find();
    $public   = (bool) get_option( 'blog_public' );
    $stale    = '' !== $body ? tam_rank_stale_sitemap_directives( $body ) : array();
    $sitemap  = tam_rank_sitemap_is_enabled();
    $own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    $own_base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

    // Does the body advertise a sitemap TamRank itself serves? Same test the strip
    // filter uses, so "your own Sitemap line" means the same thing in both places.
    $own_line = false;
    foreach ( preg_split( '/\R/', $body ) as $line ) {
        if ( preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m )
            && tam_rank_is_own_sitemap_url( $m[1], $own_host, $own_base ) ) {
            $own_line = true;
            break;
        }
    }

    // Who actually serves it, in the order the serve path decides: a physical file
    // never reaches WordPress at all, blog_public = 0 makes custom_robots_txt()
    // step aside, and an empty option leaves WordPress' own output in place.
    if ( '' !== $file ) {
        $server = 'file';
    } elseif ( ! $public ) {
        $server = 'nonpublic';
    } elseif ( '' !== $body ) {
        $server = 'tamrank';
    } else {
        $server = 'wordpress';
    }

    if ( 'file' === $server || 'nonpublic' === $server || $stale ) {
        $level = 'attention';
    } elseif ( 'tamrank' !== $server ) {
        $level = 'off';
    } else {
        $level = 'ok';
    }

    return array(
        'server'   => $server,
        'file'     => $file,
        'stale'    => $stale,
        'fixed'    => $stale ? tam_rank_fix_stale_sitemap_directives( $body ) : '',
        'sitemap'  => $sitemap,
        'own_line' => $own_line,
        'level'    => $level,
    );
}

/**
 * The status line at the top of the robots.txt section.
 *
 * One glance has to answer "do I need to do anything here?". robots.txt is
 * opt-out: leave it alone and search engines read everything, which is what
 * most sites want. So the healthy answer is "no" and it is ONE quiet line with
 * a green dot - deliberately not a card, because a green panel shouts about the
 * one state that needs no attention at all.
 *
 * Fact rows only render when there IS something to act on: a file that beats
 * this screen, a Sitemap: line left behind by a domain move, a sitemap switched
 * off. The three notices they replace are not gone - their texts are the detail
 * lines of those rows, and the stale-sitemap row carries the same one-click fix
 * button it always had (same id, same data attribute, same handler).
 *
 * @param array $status Output of tam_rank_robots_status().
 * @return void
 */
function tamrank_render_robots_status_line( $status ) {
    $own_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
    $rows     = array();

    // -- Row: a physical file wins over everything on this screen ----------
    if ( 'file' === $status['server'] ) {
        $rows[] = array(
            'level'  => 'warn',
            'label'  => tamrank__( 'robots_status_label_server', 'Who serves your robots.txt' ),
            'value'  => sprintf( tamrank__( 'robots_status_value_file', 'A file in your site root: %s' ), $status['file'] ),
            'detail' => sprintf(
                tamrank__( 'robots_physical_file', 'There is a robots.txt file in your site root (%s). As long as that file is there it beats anything you set in TamRank, so changes here have no effect. We import its contents, but we do not delete the file - remove it yourself over FTP or through your hosting panel if you want TamRank to manage your robots.txt.' ),
                $status['file']
            ),
        );
    }

    // -- Row: "discourage search engines" makes WordPress serve its own ----
    if ( 'nonpublic' === $status['server'] ) {
        $rows[] = array(
            'level'  => 'warn',
            'label'  => tamrank__( 'robots_status_label_server', 'Who serves your robots.txt' ),
            'value'  => tamrank__( 'robots_status_value_nonpublic', 'WordPress, because search engines are being discouraged' ),
            'detail' => tamrank__( 'robots_status_nonpublic', 'Under Settings - Reading this site asks search engines not to index it. While that is on, WordPress serves its own robots.txt and the text below is not live.' ),
        );
    }

    // -- Row: a Sitemap: line left behind by a domain move -----------------
    if ( $status['stale'] ) {
        $count = count( $status['stale'] );
        $rows[] = array(
            'level'  => 'warn',
            'label'  => tamrank__( 'robots_status_label_sitemap', 'Sitemap line' ),
            'value'  => 1 === $count
                ? sprintf( tamrank__( 'robots_status_value_stale', 'Points at %s, not at this site' ), $status['stale'][0]['url'] )
                : sprintf( tamrank__( 'robots_status_value_stale_plural', '%d lines point at another domain' ), $count ),
            'detail' => 1 === $count
                ? sprintf(
                    tamrank__( 'robots_sitemap_stale', 'The Sitemap: line in your robots.txt still points at %1$s, while this site now runs on %2$s. Search engines are being sent to the old address. TamRank does not change your robots.txt on its own - press the button and only that line is updated.' ),
                    $status['stale'][0]['url'],
                    $own_host
                )
                : sprintf(
                    tamrank__( 'robots_sitemap_stale_plural', '%1$d Sitemap: lines in your robots.txt still point at another domain, while this site now runs on %2$s. Search engines are being sent to the old address. TamRank does not change your robots.txt on its own - press the button and only those lines are updated.' ),
                    $count,
                    $own_host
                ),
            'button' => 1 === $count
                ? tamrank__( 'robots_sitemap_stale_fix', 'Update the Sitemap line' )
                : tamrank__( 'robots_sitemap_stale_fix_plural', 'Update the Sitemap lines' ),
            'fixed'  => $status['fixed'],
        );
    }

    // -- Row: our own Sitemap: line is filtered out of what is served ------
    if ( 'tamrank' === $status['server'] && ! $status['sitemap'] && $status['own_line'] ) {
        $rows[] = array(
            'level'  => 'info',
            'label'  => tamrank__( 'robots_status_label_sitemap', 'Sitemap line' ),
            'value'  => tamrank__( 'robots_status_value_suppressed', 'Your own Sitemap line is not served' ),
            'detail' => tamrank__( 'robots_sitemap_line_suppressed', 'Your XML sitemap is switched off, so the Sitemap: line pointing at TamRank is not served - even though it is still in the text below. A Sitemap: line pointing at another website is served as normal.' ),
        );
    }

    // -- The line itself ---------------------------------------------------
    // Attention states keep it to the verdict; the row underneath carries the
    // detail, so repeating it here would say the same thing twice.
    if ( 'attention' === $status['level'] ) {
        $line = 'file' === $status['server']
            ? tamrank__( 'robots_status_head_file', 'A file in your site root serves your robots.txt' )
            : ( 'nonpublic' === $status['server']
                ? tamrank__( 'robots_status_head_nonpublic', 'What you set here is not being served' )
                : tamrank__( 'robots_status_head_stale', 'Your Sitemap line points at another domain' ) );
    } elseif ( 'off' === $status['level'] ) {
        $line = tamrank__( 'robots_status_head_off', 'TamRank does not manage your robots.txt' ) . ' '
            . tamrank__( 'robots_status_sub_off', 'WordPress serves its own default. Switch it on below if you want to manage it yourself.' );
    } else {
        // Only claim what is actually in the text. No Sitemap: line of our own
        // is not a fault, so it gets its own wording rather than a silent omission.
        $line = tamrank__( 'robots_status_line_ok', 'Everything is fine.' ) . ' '
            . tamrank__( 'robots_status_sub_ok', 'TamRank serves your robots.txt.' ) . ' '
            . ( $status['own_line']
                ? tamrank__( 'robots_status_sub_sitemap_ok', 'The Sitemap line points at this site.' )
                : tamrank__( 'robots_status_sub_sitemap_none', 'There is no Sitemap line of your own in it.' ) );
    }
    ?>
    <div class="tr-robots-status tr-robots-status--<?php echo esc_attr( $status['level'] ); ?>">
        <p class="tr-robots-status__line">
            <span class="tr-robots-status__dot" aria-hidden="true"></span>
            <span class="tr-robots-status__text"><?php echo esc_html( $line ); ?></span>
        </p>

        <?php if ( $rows ) : ?>
            <ul class="tr-robots-status__facts">
                <?php foreach ( $rows as $row ) : ?>
                    <li class="tr-robots-status__fact tr-robots-status__fact--<?php echo esc_attr( $row['level'] ); ?>">
                        <p class="tr-robots-status__fact-head">
                            <span class="tr-robots-status__fact-label"><?php echo esc_html( $row['label'] ); ?></span>
                            <span class="tr-robots-status__fact-value"><?php echo esc_html( $row['value'] ); ?></span>
                        </p>
                        <p class="tr-robots-status__fact-detail"><?php echo esc_html( $row['detail'] ); ?></p>
                        <?php if ( ! empty( $row['button'] ) ) : ?>
                            <div class="tr-robots-status__fact-action" id="tr-robots-sitemap-stale">
                                <button type="button" class="tr-btn tr-btn--secondary tr-btn--sm" id="tr-robots-sitemap-fix"
                                    data-robots-fixed="<?php echo esc_attr( $row['fixed'] ); ?>">
                                    <?php echo esc_html( $row['button'] ); ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Post types that page builders register as public but that are not pages.
 *
 * Elementor and friends need `public => true` on their template types, because
 * that is what makes the editor preview loadable on the front end. The items
 * themselves are building blocks — a saved template, a global kit, a floating
 * button, a mega menu — so they have no place in a sitemap, in the audit, or in
 * the settings toggles. `exclude_from_search` is deliberately not used as the
 * criterion: legitimate custom post types set that too.
 *
 * The base list is the one All in One SEO filters out in
 * app/Common/Main/Filters.php::removeInvalidPublicPostTypes(), plus Royal
 * Elementor Addons' two types, which AIOSEO does not list.
 *
 * @return string[] Post type slugs, values only.
 */
function tam_rank_internal_post_types() {
    $slugs = array(
        // Elementor.
        'elementor_library',    // Saved templates and the global kit.
        'e-floating-buttons',   // Floating buttons / contact widgets.
        'elementor_component',  // Reusable components.

        // Royal Elementor Addons.
        'wpr_templates',
        'wpr_mega_menu',

        // Other builders and tools.
        'fusion_element',       // Avada.
        'redirect_rule',        // Safe Redirect Manager.
        'seedprod',
        'tcb_lightbox',
        'bricks_template',      // Bricks Builder.
        '_et_pb_speculation',   // Divi visual builder prerender type.

        // Thrive Themes.
        'tva_module',
        'tvo_display',
        'tvo_capture',
        'tve_lead_1c_signup',
        'tve_form_type',
        'tvd_login_edit',
        'tve_global_cond_set',
        'tve_cond_display',
        'tve_lead_2s_lightbox',
        'tcb_symbol',
        'td_nm_notification',
        'tvd_content_set',
        'tve_saved_lp',
        'tve_notifications',
        'tve_user_template',
        'tve_video_data',
        'tva_course_type',
        'tva-acc-restriction',
        'tva_course_overview',
        'tve_ult_schedule',
        'tqb_optin',
        'tqb_splash',
        'tva_certificate',
    );

    /**
     * Filter the internal post types TamRank keeps out of its type lists.
     *
     * Add a slug to hide a builder type TamRank does not know yet; remove one to
     * treat it as ordinary content again.
     *
     * @param string[] $slugs Post type slugs.
     */
    $slugs = apply_filters( 'tam_rank_internal_post_types', $slugs );

    return array_values( array_unique( array_filter( array_map( 'strval', (array) $slugs ) ) ) );
}

/**
 * Every transient key the sitemap uses, for a complete cache flush.
 *
 * Single source for the settings AJAX toggle, the migration write path and the
 * rollback, which all have to invalidate the exact same set.
 *
 * @return string[]
 */
function tam_rank_sitemap_transient_keys() {
    $keys = array(
        'tam_rank_sitemap_main',
        'tam_rank_sitemap_index',
        'tam_rank_sitemap_posts',
        'tam_rank_sitemap_pages',
        'tam_rank_sitemap_images',
        'tam_rank_sitemap_categories',
        'tam_rank_sitemap_tags',
    );

    foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
        $keys[] = 'tam_rank_sitemap_' . $pt;
    }
    foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
        $keys[] = 'tam_rank_sitemap_tax-' . $tax;
    }

    return array_values( array_unique( $keys ) );
}

/**
 * Delete every sitemap transient.
 *
 * @return void
 */
function tam_rank_flush_sitemap_transients() {
    foreach ( tam_rank_sitemap_transient_keys() as $key ) {
        delete_transient( $key );
    }

    // Pages 2 and up of a paginated sitemap (sitemap-posts2.xml, 1.3.14) have
    // no fixed name; the sitemap class keeps track of them.
    if ( class_exists( 'TamRank_Sitemap' ) ) {
        TamRank_Sitemap::delete_paged_transients();
    }

    // A site with a language plugin can serve a sitemap per language (a
    // domain per language): those keys carry a version number instead of a
    // fixed name, see TamRank_Sitemap::sitemap_cache_key(). Bump it, as
    // clear_sitemap_cache() does, so they are rebuilt too (1.3.14, N25).
    if ( class_exists( 'SitePress' ) || function_exists( 'PLL' ) ) {
        update_option( 'tam_rank_sitemap_cache_version', (int) get_option( 'tam_rank_sitemap_cache_version', 0 ) + 1, false );
    }

    // And the HTML sitemap, keyed per attribute combination and language.
    if ( class_exists( 'TamRank_HTML_Sitemap' ) ) {
        TamRank_HTML_Sitemap::bump_cache_version();
    }
}

/**
 * Write an option without running its register_setting sanitizer.
 *
 * register_setting() attaches its sanitize_callback to the sanitize_option_{$option}
 * filter, and update_option() always runs through that filter - in AJAX requests too.
 * That is correct for form input, but wrong for the two callers here:
 *
 *  - the migration wizard writes values it has already validated itself, including
 *    legacy keys the strict form whitelist would drop;
 *  - the rollback writes back the exact pre-migration database state, which must come
 *    out byte-identical.
 *
 * The filter is removed for the duration of this one write and restored afterwards, so
 * anything later in the same request still gets the normal sanitizing behaviour.
 *
 * @param string $option Option name.
 * @param mixed  $value  Value to store verbatim.
 * @return bool Result of update_option().
 */
function tam_rank_write_option_raw( $option, $value ) {
    global $wp_filter;

    $hook  = 'sanitize_option_' . $option;
    $saved = isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ] : null;

    if ( null !== $saved ) {
        unset( $wp_filter[ $hook ] );
    }

    $result = update_option( $option, $value );

    if ( null !== $saved ) {
        $wp_filter[ $hook ] = $saved;
    }

    tam_rank_cached_option_invalidate( $option );

    return $result;
}

/**
 * Which archive types get a contextual noindex, and what they default to.
 *
 * Single source of truth for the three switches on the Technical SEO tab. The
 * defaults are not a taste question, they mirror what a migrant already had:
 *
 *  - date:   ON. Yoast ships noindex-archive-wpseo => true out of the box
 *            (measured in Yoast 27.4, inc/options/class-wpseo-option-titles.php),
 *            so somebody moving over from Yoast would otherwise silently gain a
 *            handful of indexable duplicates of his own blog.
 *  - author: OFF. Yoast's noindex-author-wpseo defaults to false, and on a
 *            one-author blog the author archive is often a real landing page.
 *            Turning it off for everybody would take away something people use.
 * Search results are NOT in this list on purpose. They were already noindexed
 * unconditionally before 1.3.8, and WordPress core noindexes them itself
 * (wp_robots_noindex_search(), hooked in default-filters.php). Measured on this
 * branch: with our own rule switched off the tag still reads "noindex, follow",
 * because core put it there. A switch that cannot deliver its "off" position is
 * worse than no switch, so search stays a rule and the card says so.
 *
 * Since 1.3.14 two more switches live here, both OFF by default so a site that
 * never saves them keeps exactly the robots it had:
 *  - empty_taxonomies:   a term archive with no posts (count 0). Rank Math's
 *                        noindex_empty_taxonomies; off unless taken over.
 *                        After an AIOSEO 5.0.4+ takeover it covers empty
 *                        categories only, see tam_rank_empty_taxonomies_scope().
 *  - password_protected: a singular view that asks for a password. Rank Math's
 *                        noindex_password_protected; off unless taken over.
 *
 * @return array<string,bool> Setting key => default.
 */
function tam_rank_archive_noindex_defaults() {
    return array(
        'noindex_date_archives'      => true,
        'noindex_author_archives'    => false,
        'noindex_empty_taxonomies'   => false,
        'noindex_password_protected' => false,
    );
}

/**
 * Is the "noindex" flag set for a post type or taxonomy (Content Types)?
 *
 * Stored per row in tam_rank_general_settings['content_types'][$group][$slug]
 * ['noindex']. Absent means off: a site that never set it keeps its robots.
 *
 * @since 1.3.14
 * @param string $group 'post_types' or 'taxonomies'.
 * @param string $slug  Post type or taxonomy slug.
 * @return bool
 */
function tam_rank_content_type_noindex( $group, $slug ) {
    $settings = tam_rank_cached_option( 'tam_rank_general_settings', array() );
    if ( ! is_array( $settings ) || empty( $settings['content_types'][ $group ][ $slug ] ) ) {
        return false;
    }
    $row = $settings['content_types'][ $group ][ $slug ];
    return is_array( $row ) && ! empty( $row['noindex'] );
}

/**
 * Is one of the archive noindex switches on?
 *
 * @param string $key One of the keys from tam_rank_archive_noindex_defaults().
 * @return bool
 */
function tam_rank_archive_noindex_enabled( $key ) {
    $defaults = tam_rank_archive_noindex_defaults();

    if ( ! array_key_exists( $key, $defaults ) ) {
        return false;
    }

    $settings = tam_rank_cached_option( 'tam_rank_general_settings', array() );
    $settings = is_array( $settings ) ? $settings : array();

    if ( array_key_exists( $key, $settings ) ) {
        return (bool) $settings[ $key ];
    }

    return $defaults[ $key ];
}

/**
 * Does the query being served right now ask for a contextual noindex?
 *
 * The name dates from 1.3.8, when this only covered the three archive types
 * that have no place of their own to carry a setting (date, author, search).
 * Since 1.3.14 it is the one answer for every site-wide noindex rule:
 *
 *  - search results: always (hard rule).
 *  - author archive: the switch, or an author with no published posts (hard
 *    rule, what Yoast and Rank Math do: an empty author page is thin content).
 *  - date archive: the switch.
 *  - singular view of a post type flagged "noindex" in Content Types, and any
 *    singular view that asks for a password when that switch is on. The front
 *    page and the posts page are never noindexed by a post-type flag: a page
 *    type flag must not take the homepage out of Google.
 *  - term archive of a taxonomy flagged "noindex" in Content Types, and a term
 *    with no posts when that switch is on.
 *
 * Callers only apply it when the post or term sets no robots of its own (the
 * `!$has_own` rule in filter_robots() and tam_rank_send_robots_header()), so a
 * page that chose "index" or even just "noarchive" keeps its own answer.
 *
 * Deliberately ONE function for both output channels. filter_robots() writes
 * the meta tag and tam_rank_send_robots_header() writes the X-Robots-Tag; the
 * two disagreeing is exactly the bug that was fixed in 1.3.7, so they read the
 * same answer here instead of each deciding for themselves.
 *
 * @return bool True when this request should be noindexed on context alone.
 */
function tam_rank_context_is_noindex_archive() {
    if ( is_search() ) {
        // Hard rule, unchanged since before 1.3.8. See the note on
        // tam_rank_archive_noindex_defaults() for why this has no switch.
        return true;
    }

    if ( is_author() ) {
        if ( tam_rank_archive_noindex_enabled( 'noindex_author_archives' ) ) {
            return true;
        }
        return tam_rank_author_has_no_public_posts( (int) get_queried_object_id() );
    }

    if ( is_date() ) {
        return tam_rank_archive_noindex_enabled( 'noindex_date_archives' );
    }

    if ( is_singular() ) {
        $post = get_queried_object();
        if ( ! ( $post instanceof WP_Post ) ) {
            return false;
        }

        if ( tam_rank_archive_noindex_enabled( 'noindex_password_protected' ) && post_password_required( $post ) ) {
            return true;
        }

        $is_home_page = (int) $post->ID === (int) get_option( 'page_on_front' )
            || (int) $post->ID === (int) get_option( 'page_for_posts' );

        return ! $is_home_page && tam_rank_content_type_noindex( 'post_types', $post->post_type );
    }

    if ( is_category() || is_tag() || is_tax() ) {
        $term = get_queried_object();
        if ( ! ( $term instanceof WP_Term ) ) {
            return false;
        }

        if ( tam_rank_content_type_noindex( 'taxonomies', $term->taxonomy ) ) {
            return true;
        }

        if ( ! tam_rank_archive_noindex_enabled( 'noindex_empty_taxonomies' ) ) {
            return false;
        }

        if ( 'category' === tam_rank_empty_taxonomies_scope() && 'category' !== $term->taxonomy ) {
            return false;
        }

        return ! tam_rank_term_has_posts( $term );
    }

    return false;
}

/**
 * Which terms the "noindex empty taxonomies" switch covers.
 *
 * Option tam_rank_empty_tax_scope (no UI). Only the AIOSEO takeover writes it,
 * and only for AIOSEO 5.0.4 and later: that version noindexes empty archives of
 * the category taxonomy alone, counting a category's descendants. 'category'
 * copies exactly that. Missing or anything else reads as '' (every taxonomy,
 * count 0), the rule the switch always had.
 *
 * @since 1.3.14
 * @return string 'category' or ''.
 */
function tam_rank_empty_taxonomies_scope() {
    return 'category' === get_option( 'tam_rank_empty_tax_scope', '' ) ? 'category' : '';
}

/**
 * Does a term archive list any posts? In a hierarchical taxonomy the archive
 * also lists its descendants' posts, so one non-empty descendant counts (the
 * test of AIOSEO 5.0.4, Meta/Robots.php categoryHasPosts(), for categories).
 * A flat taxonomy only has the term's own count.
 *
 * @since 1.3.15 (1.3.14: categories only, tam_rank_category_has_posts())
 * @param WP_Term $term Term.
 * @return bool
 */
function tam_rank_term_has_posts( $term ) {
    if ( ! empty( $term->count ) ) {
        return true;
    }
    if ( ! is_taxonomy_hierarchical( $term->taxonomy ) ) {
        return false;
    }

    $descendants = get_term_children( $term->term_id, $term->taxonomy );
    if ( empty( $descendants ) || is_wp_error( $descendants ) ) {
        return false;
    }

    $non_empty = get_terms(
        array(
            'taxonomy'     => $term->taxonomy,
            'include'      => $descendants,
            'hide_empty'   => true,
            'hierarchical' => false,
            'fields'       => 'ids',
            'number'       => 1,
        )
    );

    return ! empty( $non_empty ) && ! is_wp_error( $non_empty );
}

/**
 * Has this author published nothing a visitor can reach?
 *
 * Counts published posts of every public post type except attachments, the
 * same set an author archive can list. Unknown user (0) counts as empty.
 *
 * @since 1.3.14
 * @param int $user_id Author ID.
 * @return bool
 */
function tam_rank_author_has_no_public_posts( $user_id ) {
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return true;
    }

    $types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
    if ( empty( $types ) ) {
        return false;
    }

    return 0 === (int) count_user_posts( $user_id, $types, true );
}

/**
 * The character TamRank puts between a page title and the site name.
 *
 * Option tam_rank_title_separator (no UI; set when taking over from Yoast,
 * Rank Math or AIOSEO). Missing, empty or longer than three characters reads
 * as '|', the separator TamRank always used, so a site without the option
 * sees no change. Entities such as '&#45;' (AIOSEO's stored form) are decoded
 * and tags stripped; the caller escapes for its own context.
 *
 * @since 1.3.14
 * @return string
 */
function tam_rank_get_title_separator() {
    $sep = get_option( 'tam_rank_title_separator', '|' );
    if ( ! is_string( $sep ) ) {
        return '|';
    }

    $sep = trim( wp_strip_all_tags( html_entity_decode( $sep, ENT_QUOTES, 'UTF-8' ) ) );
    $len = function_exists( 'mb_strlen' ) ? mb_strlen( $sep, 'UTF-8' ) : strlen( $sep );

    if ( '' === $sep || $len > 3 ) {
        return '|';
    }

    return $sep;
}

/**
 * The meta description for a page that has none of its own.
 *
 * On a homepage that lists the latest posts (is_front_page() && is_home())
 * tam_rank_home_description comes first; everywhere else, and when that is
 * empty, tam_rank_default_description. A static front page is a page with its
 * own description field, so it does not read the homepage option.
 *
 * @since 1.3.14
 * @return string
 */
function tam_rank_get_fallback_description() {
    if ( is_front_page() && is_home() ) {
        $home = get_option( 'tam_rank_home_description', '' );
        if ( is_string( $home ) && '' !== trim( $home ) ) {
            return $home;
        }
    }

    $default = get_option( 'tam_rank_default_description', '' );
    return is_string( $default ) ? $default : '';
}

/**
 * Does a singular view of this post type carry a BreadcrumbList?
 *
 * One rule, every reader: the front-end renderer, the schema overview, the
 * URL tester, the meta box, the total-score column and the detector. They used
 * to hold ten copies of `array('post', 'page', 'product')` between them, which
 * is where the bug lived: a registered custom post type got the visible
 * breadcrumb — that has never had a post-type gate — but no BreadcrumbList, so
 * the page showed a trail Google could not read. The rule is now the same one
 * the visible breadcrumb follows: if a visitor can land on the singular view,
 * the trail they read goes into the structured data too.
 *
 * post, page and product are all viewable, so nothing about the existing
 * output changes; what changes is that a public CPT stops being an exception.
 *
 * @since 1.3.9
 * @param string $post_type Post type slug.
 * @return bool
 */
function tamrank_post_type_has_breadcrumb_schema( $post_type ) {
    $post_type = (string) $post_type;

    // is_post_type_viewable() needs a registered type; an unregistered slug is
    // not reachable on the front end, so it gets nothing.
    if ( $post_type === '' || ! post_type_exists( $post_type ) ) {
        return false;
    }

    return (bool) is_post_type_viewable( $post_type );
}

/**
 * Post meta key that held the last fetched rendered page source from 1.3.9 to
 * 1.3.12. Since 1.3.13 the source lives in its own table
 * (TamRank_Rendered_Source_Store); after the update the copies left here are
 * moved or removed in portions. The key stays defined for that cleanup and for
 * the code that has to skip it.
 *
 * @since 1.3.9
 */
if ( ! defined( 'TAMRANK_RENDERED_SOURCE_META' ) ) {
    define( 'TAMRANK_RENDERED_SOURCE_META', '_tamrank_schema_rendered_source' );
}

/**
 * Post meta key flagging that the stored page source could not be confirmed.
 *
 * '1' while a fetch that was needed failed or was backed off and the last known
 * source is still in use; absent otherwise. Machine-written, no timestamp: a
 * fresh stored source or the removal of the source clears it.
 */
if ( ! defined( 'TAMRANK_RENDERED_SOURCE_UNVERIFIED_META' ) ) {
    define( 'TAMRANK_RENDERED_SOURCE_UNVERIFIED_META', '_tamrank_schema_added_unverified' );
}

/**
 * Post meta key holding when the stored page source was fetched (Unix time).
 *
 * Deliberately outside the _tamrank_schema_ prefix: writing it must not change
 * the outcome key or plan a schema check.
 *
 * @since 1.3.13
 */
if ( ! defined( 'TAMRANK_RENDERED_SOURCE_AT_META' ) ) {
    define( 'TAMRANK_RENDERED_SOURCE_AT_META', '_tamrank_rendered_source_at' );
}

/**
 * Option holding the moment every stored page source older than it became
 * stale: a theme switch or a theme or plugin update can change what a template
 * prints. One option write instead of deleting the meta of every post.
 *
 * @since 1.3.13
 */
if ( ! defined( 'TAMRANK_RENDERED_SOURCE_SINCE_OPTION' ) ) {
    define( 'TAMRANK_RENDERED_SOURCE_SINCE_OPTION', 'tamrank_rendered_source_since' );
}

/**
 * Is a page source fetched at $fetched_at still usable?
 *
 * Not when it is older than the last theme switch or theme/plugin update, and
 * never when it is older than the maximum age (7 days by default), so a
 * template change made some other way does not stay invisible for good. A
 * source stored before 1.3.13 has no time and counts as stale.
 *
 * @since 1.3.13
 * @param int $fetched_at Unix time of the fetch, 0 when unknown.
 * @return bool
 */
function tamrank_rendered_source_is_fresh( $fetched_at ) {
    $fetched_at = (int) $fetched_at;
    if ( $fetched_at <= 0 ) {
        return false;
    }

    /**
     * Maximum age of a stored page source, in seconds.
     *
     * @since 1.3.13
     * @param int $max_age Defaults to 7 days.
     */
    $max_age = (int) apply_filters( 'tamrank_rendered_source_max_age', 7 * DAY_IN_SECONDS );
    if ( $max_age > 0 && $fetched_at < time() - $max_age ) {
        return false;
    }

    return $fetched_at >= (int) get_option( TAMRANK_RENDERED_SOURCE_SINCE_OPTION, 0 );
}

/**
 * Mark every stored page source stale (theme switch).
 *
 * @since 1.3.13
 */
function tamrank_invalidate_rendered_sources() {
    // +1: a source fetched in this same second may predate the change.
    update_option( TAMRANK_RENDERED_SOURCE_SINCE_OPTION, time() + 1, true );
}
add_action( 'switch_theme', 'tamrank_invalidate_rendered_sources' );

/**
 * A theme or plugin was updated, or a zip replaced an installed one: what a
 * template prints may have changed. A fresh install changes no page until it
 * is activated, and activating a theme is a switch.
 *
 * @since 1.3.13
 * @param WP_Upgrader|null $upgrader   Upgrader.
 * @param array            $hook_extra Type and action.
 */
function tamrank_invalidate_rendered_sources_after_upgrade( $upgrader = null, $hook_extra = array() ) {
    $hook_extra = is_array( $hook_extra ) ? $hook_extra : array();
    $type       = isset( $hook_extra['type'] ) ? $hook_extra['type'] : '';
    if ( 'theme' !== $type && 'plugin' !== $type ) {
        return;
    }
    if ( isset( $hook_extra['action'] ) && 'install' === $hook_extra['action']
        && ! ( is_object( $upgrader ) && isset( $upgrader->skin ) && is_object( $upgrader->skin ) && ! empty( $upgrader->skin->overwrite ) ) ) {
        return;
    }
    tamrank_invalidate_rendered_sources();
}
add_action( 'upgrader_process_complete', 'tamrank_invalidate_rendered_sources_after_upgrade', 10, 2 );

/**
 * Does this post need a separately fetched page source?
 *
 * The decision is made on the RENDERED content, never on raw post_content. With
 * the page builder active `the_content` already expands the shortcodes, and then
 * the rendered content is itself the source material. Only shortcodes that
 * survive the filter chain (builder inactive) or content rendered in the
 * template rather than in post_content ("thin content") need a second source.
 *
 * @since 1.3.9
 * @param WP_Post $post             Post object.
 * @param string  $rendered_content Result of the `the_content` filter chain.
 * @return bool
 */
function tamrank_needs_rendered_source( $post, $rendered_content ) {
    if ( ! $post instanceof WP_Post ) {
        return false;
    }

    $rendered_content = (string) $rendered_content;

    // Page builder shortcodes that survived the filter chain.
    if ( preg_match( '/\[et_pb_|\[vc_|\[fusion_/', $rendered_content ) ) {
        return true;
    }

    // Block and custom themes often render their content in the template, out of
    // post_content. Without a second source a FAQ page built from <details>
    // accordions has no material to build FAQPage schema from.
    return str_word_count( wp_strip_all_tags( $rendered_content ) ) < 50 && $post->post_status === 'publish';
}

/**
 * Does the content carry page builder shortcodes that nobody renders?
 *
 * Cheap and side-effect free: we do not run the shortcodes, we only ask whether
 * they are registered at all. An unregistered tag survives `the_content` and so
 * leaves the front end with unusable source material.
 *
 * @since 1.3.9
 * @param string $content Raw post_content.
 * @return bool
 */
function tamrank_has_unregistered_builder_shortcodes( $content ) {
    if ( ! preg_match_all( '/\[((?:et_pb_|vc_|fusion_)[a-z0-9_]+)/i', (string) $content, $matches ) ) {
        return false;
    }

    foreach ( array_unique( $matches[1] ) as $tag ) {
        if ( ! shortcode_exists( strtolower( $tag ) ) ) {
            return true;
        }
    }

    return false;
}

/**
 * Read the stored rendered page source.
 *
 * Falls back to the one-hour transient that versions before 1.3.9 wrote, so a
 * site that has not been re-saved yet does not suddenly lose its source.
 * A stale source (see tamrank_rendered_source_is_fresh()) reads as none, so
 * the caller fetches a fresh one where it may (1.3.13).
 *
 * @since 1.3.9
 * @param int $post_id Post ID.
 * @return string Stored source, or an empty string.
 */
function tamrank_get_rendered_source( $post_id ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return '';
    }

    // The age first: a stale copy (and every copy from before 1.3.13) is not
    // read at all, only asked after.
    if ( tamrank_rendered_source_is_fresh( get_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_AT_META, true ) ) ) {
        $stored = tamrank_read_stored_rendered_source( $post_id );
        if ( '' !== $stored ) {
            return $stored;
        }
    } elseif ( tamrank_has_stored_rendered_source( $post_id ) ) {
        return '';
    }

    // The legacy transient lives an hour at most; not across a recent change.
    if ( (int) get_option( TAMRANK_RENDERED_SOURCE_SINCE_OPTION, 0 ) > time() - HOUR_IN_SECONDS ) {
        return '';
    }
    $legacy = get_transient( 'tamrank_rendered_' . $post_id );

    return ( is_string( $legacy ) && $legacy !== '' ) ? $legacy : '';
}

/**
 * The stored page source of a post, whatever its age.
 *
 * Since 1.3.13 in its own table (TamRank_Rendered_Source_Store), not in post
 * meta: WordPress loads all meta of a post with the post, and a copy is about
 * 600 KB. Callers that need a fresh copy use tamrank_get_rendered_source().
 *
 * @since 1.3.13
 * @param int $post_id Post ID.
 * @return string Source, or an empty string.
 */
function tamrank_read_stored_rendered_source( $post_id ) {
    if ( ! class_exists( 'TamRank_Rendered_Source_Store' ) ) {
        return '';
    }
    $html = TamRank_Rendered_Source_Store::get( $post_id );

    return is_string( $html ) ? $html : '';
}

/**
 * Is a page source stored for this post, whatever its age?
 *
 * @since 1.3.13
 * @param int $post_id Post ID.
 * @return bool
 */
function tamrank_has_stored_rendered_source( $post_id ) {
    return class_exists( 'TamRank_Rendered_Source_Store' ) && TamRank_Rendered_Source_Store::exists( $post_id );
}

/**
 * Has this site ever stored a page source? Tells a self-fetch that never
 * worked here apart from one that failed this once.
 *
 * @since 1.3.13
 * @return bool
 */
function tamrank_rendered_source_ever_stored() {
    return class_exists( 'TamRank_Rendered_Source_Store' ) && TamRank_Rendered_Source_Store::ever_stored();
}

/**
 * Store the rendered page source persistently.
 *
 * @since 1.3.9
 * @param int    $post_id Post ID.
 * @param string $html    Filtered page source.
 * @return bool Whether anything was stored.
 */
function tamrank_store_rendered_source( $post_id, $html ) {
    $post_id = (int) $post_id;
    $html    = is_string( $html ) ? $html : '';

    if ( $post_id <= 0 || trim( $html ) === '' ) {
        return false;
    }

    // Only what the analyses read is kept: the scripts and styles of the
    // head go (1.3.14). Before the size limit, so a page that was cut off at
    // 1 MB because of its scripts is now kept whole.
    if ( method_exists( 'TamRank_Rendered_Source_Store', 'slim' ) ) {
        $html = TamRank_Rendered_Source_Store::slim( $html );
    }

    /**
     * Maximum size of the stored page source, in bytes.
     *
     * A pathologically large page is truncated instead of stored whole.
     *
     * @since 1.3.9
     * @param int $max_bytes Defaults to 1 MB.
     */
    $max_bytes = (int) apply_filters( 'tamrank_rendered_source_max_bytes', MB_IN_BYTES );
    if ( $max_bytes > 0 && strlen( $html ) > $max_bytes ) {
        $html = substr( $html, 0, $max_bytes );
    }

    if ( ! class_exists( 'TamRank_Rendered_Source_Store' ) || ! TamRank_Rendered_Source_Store::put( $post_id, $html ) ) {
        return false;
    }
    update_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_AT_META, time() );
    delete_transient( 'tamrank_rendered_source_fail_' . $post_id );
    delete_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_UNVERIFIED_META );

    return true;
}

/**
 * Remove the stored rendered page source, legacy transient included.
 *
 * @since 1.3.9
 * @param int $post_id Post ID.
 */
function tamrank_delete_rendered_source( $post_id ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return;
    }

    if ( class_exists( 'TamRank_Rendered_Source_Store' ) ) {
        TamRank_Rendered_Source_Store::delete( $post_id );
    }
    delete_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_AT_META );
    delete_transient( 'tamrank_rendered_' . $post_id );
    delete_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_UNVERIFIED_META );
}

/**
 * Is the self-fetch for this post currently backed off?
 *
 * After a failed fetch (host blocks loopbacks, timeout) the next attempts are
 * skipped for five minutes, so a broken loopback cannot make every save in the
 * editor wait out the timeout again.
 *
 * @since 1.3.9
 * @param int $post_id Post ID.
 * @return bool
 */
function tamrank_rendered_source_fetch_blocked( $post_id ) {
    return (bool) get_transient( 'tamrank_rendered_source_fail_' . (int) $post_id );
}

/**
 * Mark a failed self-fetch, which starts the backoff.
 *
 * @since 1.3.9
 * @param int $post_id Post ID.
 */
function tamrank_mark_rendered_source_fetch_failed( $post_id ) {
    set_transient( 'tamrank_rendered_source_fail_' . (int) $post_id, 1, 5 * MINUTE_IN_SECONDS );
    tamrank_mark_rendered_source_unverified( $post_id );
}

/**
 * Flag that a needed fetch did not happen, so the stored source is unconfirmed.
 *
 * Called after a failed fetch and when the fetch is backed off. Only a page that
 * still has a stored source gets the flag: without one there is nothing
 * unconfirmed to fall back on.
 *
 * @param int $post_id Post ID.
 */
function tamrank_mark_rendered_source_unverified( $post_id ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 || '' === tamrank_get_rendered_source( $post_id ) ) {
        return;
    }
    update_post_meta( $post_id, TAMRANK_RENDERED_SOURCE_UNVERIFIED_META, '1' );
}

/**
 * Post meta key holding whether the page already carries someone else's FAQPage.
 *
 * '1' = yes, '0' = no, absent = never looked. Deliberately its own key and not a
 * corner of the stored rendered source: the answer needs the WHOLE page, and the
 * whole page is exactly what the front end stopped fetching in 1.3.8.2.
 *
 * @since 1.3.8.2
 * @return string
 */
function tamrank_external_faqpage_meta_key() {
    return '_tamrank_external_faqpage';
}

/**
 * Does this page already carry a FAQPage from the theme or another plugin?
 *
 * @since 1.3.8.2
 * @param int $post_id Post ID.
 * @return bool|null True or false once looked at, null when never checked.
 */
function tamrank_get_external_faqpage( $post_id ) {
    $waarde = get_post_meta( (int) $post_id, tamrank_external_faqpage_meta_key(), true );

    if ( '' === $waarde || null === $waarde ) {
        return null;
    }

    return '1' === (string) $waarde;
}

/**
 * Record the answer of one look at the whole page.
 *
 * @since 1.3.8.2
 * @param int  $post_id  Post ID.
 * @param bool $gevonden Was someone else's FAQPage found?
 */
function tamrank_store_external_faqpage( $post_id, $gevonden ) {
    update_post_meta( (int) $post_id, tamrank_external_faqpage_meta_key(), $gevonden ? '1' : '0' );
}

/**
 * Forget the recorded answer.
 *
 * @since 1.3.8.2
 * @param int $post_id Post ID.
 */
function tamrank_delete_external_faqpage( $post_id ) {
    delete_post_meta( (int) $post_id, tamrank_external_faqpage_meta_key() );
}

/**
 * Queue the one background look at the whole page.
 *
 * Never fetches anything itself: it only writes a scheduled event, so the
 * request that queues it - a visitor's pageview included - never waits. At most
 * one attempt per post per hour, so a site whose loopback is broken cannot
 * queue on every single pageview.
 *
 * @since 1.3.8.2
 * @param int  $post_id  Post ID.
 * @param bool $opnieuw  Force a fresh look (after an edit), ignoring the hourly cap.
 * @return bool True when an event was scheduled.
 */
function tamrank_queue_external_faqpage_scan( $post_id, $opnieuw = false ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return false;
    }

    $rem = 'tamrank_extfaq_queued_' . $post_id;

    if ( $opnieuw ) {
        delete_transient( $rem );
    } elseif ( get_transient( $rem ) ) {
        return false;
    }

    if ( wp_next_scheduled( 'tamrank_scan_external_faqpage', array( $post_id ) ) ) {
        return false;
    }

    set_transient( $rem, 1, HOUR_IN_SECONDS );
    wp_schedule_single_event( time() + 30, 'tamrank_scan_external_faqpage', array( $post_id ) );

    return true;
}

/**
 * Option holding the primary schema type a site chose per post type.
 *
 * Empty on every site that never migrated: the detector's read of the page stays
 * in charge. The Yoast migration fills it from schema-article-type-<pt> and
 * schema-page-type-<pt>, which is where a Yoast site says "every page here is an
 * Article" - a statement the detector can never derive from content alone.
 *
 * @since 1.3.8.2
 * @return string
 */
function tamrank_schema_default_types_option() {
    return 'tamrank_schema_default_types';
}

/**
 * The primary schema type this site chose for a whole post type.
 *
 * @since 1.3.8.2
 * @param string $post_type Post type slug.
 * @return string Schema type, or '' when the site never set one.
 */
function tamrank_get_default_schema_type( $post_type ) {
    $post_type = (string) $post_type;
    if ('' === $post_type) {
        return '';
    }

    $defaults = get_option(tamrank_schema_default_types_option(), array());
    if (!is_array($defaults) || empty($defaults[$post_type])) {
        return '';
    }

    return (string) $defaults[$post_type];
}

/* -------------------------------------------------------------------------
 * De typebrede poort: zwijgen over een @type dat al van iemand anders is.
 *
 * De FAQ-poort uit 1.3.8.2/1.3.9 (zie tamrank_external_faqpage_meta_key() en
 * verder omhoog) beschermde precies één type. Sinds 1.3.10 geldt dezelfde regel
 * voor elk paginatype dat TamRank zou zetten: staat het er al, dan zwijgen we,
 * en het schemapaneel zegt waarom. De FAQ-route blijft ongemoeid - die kent nog
 * een tweede bron (de blok-marker in post_content) die de generieke route niet
 * heeft, en is daarmee strikt rijker dan wat hier staat.
 * ---------------------------------------------------------------------- */

/**
 * Post meta key holding the foreign @types found on the whole rendered page.
 *
 * A JSON list of type strings once looked at, absent when never looked. Its own
 * key, next to _tamrank_external_faqpage and not inside it: that one answers a
 * yes/no question about a single type and a rename would cost every site its
 * stored answer for nothing.
 *
 * @since 1.3.10
 * @return string
 */
function tamrank_external_schema_types_meta_key() {
    return '_tamrank_external_schema_types';
}

/**
 * Which @types does someone else already put on this page?
 *
 * @since 1.3.10
 * @param int $post_id Post ID.
 * @return array|null List of type strings, or null when never looked.
 */
function tamrank_get_external_schema_types( $post_id ) {
    $waarde = get_post_meta( (int) $post_id, tamrank_external_schema_types_meta_key(), true );

    if ( '' === $waarde || null === $waarde || false === $waarde ) {
        return null;
    }

    $types = json_decode( (string) $waarde, true );

    return is_array( $types ) ? array_values( array_filter( $types, 'is_string' ) ) : array();
}

/**
 * Record the answer of one look at the whole page.
 *
 * An empty list is a real answer ("looked, found nothing") and must be stored as
 * such, otherwise every pageview queues a fresh scan on a clean site.
 *
 * @since 1.3.10
 * @param int   $post_id Post ID.
 * @param array $types   Foreign @types found.
 */
function tamrank_store_external_schema_types( $post_id, $types ) {
    $types = is_array( $types ) ? array_values( array_unique( array_filter( $types, 'is_string' ) ) ) : array();

    update_post_meta( (int) $post_id, tamrank_external_schema_types_meta_key(), wp_json_encode( $types ) );
}

/**
 * Forget the recorded answer.
 *
 * @since 1.3.10
 * @param int $post_id Post ID.
 */
function tamrank_delete_external_schema_types( $post_id ) {
    delete_post_meta( (int) $post_id, tamrank_external_schema_types_meta_key() );
}

/**
 * Queue the one background look at the whole page.
 *
 * Same contract as tamrank_queue_external_faqpage_scan(): it only writes a
 * scheduled event, so the request that queues it - a visitor's pageview
 * included - never waits, and at most one attempt per post per hour.
 *
 * @since 1.3.10
 * @param int  $post_id Post ID.
 * @param bool $opnieuw Force a fresh look (after an edit), ignoring the hourly cap.
 * @return bool True when an event was scheduled.
 */
function tamrank_queue_external_schema_scan( $post_id, $opnieuw = false ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return false;
    }

    $rem = 'tamrank_exttypes_queued_' . $post_id;

    if ( $opnieuw ) {
        delete_transient( $rem );
    } elseif ( get_transient( $rem ) ) {
        return false;
    }

    if ( wp_next_scheduled( 'tamrank_scan_external_schema_types', array( $post_id ) ) ) {
        return false;
    }

    set_transient( $rem, 1, HOUR_IN_SECONDS );
    wp_schedule_single_event( time() + 30, 'tamrank_scan_external_schema_types', array( $post_id ) );

    return true;
}

/**
 * Does another plugin on this site emit schema at all?
 *
 * The gate's generic half - the background scan of the whole page - stays
 * completely dormant when the answer is no, and that is the point: a site whose
 * only schema comes from TamRank must keep byte-identical JSON-LD and must not
 * pay for a single loopback request. Only the plugins that actually print
 * JSON-LD count; an SEO plugin that only writes meta tags is no rival here.
 *
 * @since 1.3.10
 * @return bool
 */
function tamrank_site_has_rival_schema_source() {
    // Bewust niet gecachet in een static: het zijn negen class_exists/defined-
    // lookups, dat is goedkoper dan de verwarring van een antwoord dat binnen
    // een proces niet meer kan veranderen (en het maakt de regressieharness
    // mogelijk, die de situatie halverwege omzet).
    $antwoord = class_exists( 'WooCommerce' )                 // WC_Structured_Data
        || defined( 'WPSEO_VERSION' )                          // Yoast SEO
        || class_exists( 'RankMath' )                          // Rank Math
        || defined( 'AIOSEO_VERSION' )                         // All in One SEO
        || defined( 'SEOPRESS_VERSION' )                       // SEOPress
        || class_exists( 'The_SEO_Framework\\Load' )            // The SEO Framework 5.x
        || function_exists( 'the_seo_framework' )              // The SEO Framework 4.x
        || defined( 'SLIM_SEO_VERSION' )                       // Slim SEO
        || defined( 'SCHEMA_PRO_VERSION' )                     // Schema Pro
        || class_exists( 'Saswp_Output_Service' );             // Schema & Structured Data for WP

    /**
     * Filter of deze site een concurrerende schemabron heeft.
     *
     * @since 1.3.10
     * @param bool $antwoord Heeft de site een andere JSON-LD-bron?
     */
    $antwoord = (bool) apply_filters( 'tamrank_site_has_rival_schema_source', $antwoord );

    return $antwoord;
}

/**
 * Does WooCommerce itself already own the Product node on this post?
 *
 * The one case that needs no scan at all. WooCommerce ships WC_Structured_Data
 * and prints a Product node on every product single; Woo active plus a product
 * post is therefore enough to know, and knowing it without a loopback request is
 * what makes the biggest case of all free.
 *
 * @since 1.3.10
 * @param WP_Post|int $post Post object or ID.
 * @return bool
 */
function tamrank_woocommerce_owns_product_schema( $post ) {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return false;
    }

    $post = is_object( $post ) ? $post : get_post( (int) $post );

    return ( $post instanceof WP_Post ) && 'product' === $post->post_type;
}

/**
 * Option holding the @types this site decided TamRank may take over.
 *
 * @since 1.3.10
 * @return string
 */
function tamrank_schema_takeover_option() {
    return 'tamrank_schema_takeover';
}

/**
 * The @types this site took over. Empty on every site that never clicked.
 *
 * @since 1.3.10
 * @return array
 */
function tamrank_get_schema_takeover_types() {
    $types = get_option( tamrank_schema_takeover_option(), array() );

    return is_array( $types ) ? array_values( array_filter( $types, 'is_string' ) ) : array();
}

/**
 * Did this site choose that TamRank writes this @type itself?
 *
 * @since 1.3.10
 * @param string $type Schema type.
 * @return bool
 */
function tamrank_schema_type_is_taken_over( $type ) {
    $type = (string) $type;
    if ( '' === $type ) {
        return false;
    }

    return in_array( $type, tamrank_get_schema_takeover_types(), true );
}

/**
 * Record (or undo) the site's choice to take one @type over.
 *
 * @since 1.3.10
 * @param string $type Schema type.
 * @param bool   $aan  True to take over, false to hand back.
 * @return array The stored list after the change.
 */
function tamrank_set_schema_takeover_type( $type, $aan ) {
    $type = (string) $type;
    if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9]{0,39}$/', $type ) ) {
        return tamrank_get_schema_takeover_types();
    }

    $types = tamrank_get_schema_takeover_types();

    if ( $aan ) {
        if ( ! in_array( $type, $types, true ) ) {
            $types[] = $type;
        }
    } else {
        $types = array_values( array_diff( $types, array( $type ) ) );
    }

    update_option( tamrank_schema_takeover_option(), $types );

    return $types;
}

/**
 * Can we actually remove the other party's node for this @type?
 *
 * Only WooCommerce offers a documented seam (the woocommerce_structured_data_*
 * filters). For any other source the honest answer is no, and the panel says so
 * instead of promising a removal the code cannot perform.
 *
 * @since 1.3.10
 * @param string $reden Reason code from the gate.
 * @return bool
 */
function tamrank_schema_takeover_removes_rival( $reden ) {
    return 'woocommerce_product_schema' === (string) $reden;
}

/**
 * Neutralize spreadsheet formula injection in a CSV cell.
 *
 * A cell value starting with =, +, -, @, tab or CR can be executed as a
 * formula by Excel/Sheets. Prefix such values with a single quote so they
 * render as literal text.
 *
 * This is the single copy: audit-page.php and redirect-manager.php each carried
 * a private, word-for-word identical method before 1.3.9.
 *
 * @since 1.3.9
 * @param mixed $value Cell value.
 * @return string Safe cell value.
 */
function tamrank_csv_safe( $value ) {
    $value = (string) $value;
    if ( $value !== '' && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Build a single RFC 4180 CSV line from an array of fields.
 *
 * Hand-built instead of fputcsv() so an export needs no PHP file handles
 * (php://temp) — Plugin Check flags fopen/fclose as filesystem operations, and
 * the in-memory exports only ever build a string. Fields are quoted only when
 * they contain a comma, quote, CR or LF; inner quotes are doubled.
 *
 * @since 1.3.9
 * @param array $fields Row values (already passed through tamrank_csv_safe()).
 * @return string CSV line without trailing newline.
 */
function tamrank_csv_row( array $fields ) {
    $cells = array();
    foreach ( $fields as $field ) {
        $field = (string) $field;
        if ( preg_match( '/[",\r\n]/', $field ) ) {
            $field = '"' . str_replace( '"', '""', $field ) . '"';
        }
        $cells[] = $field;
    }
    return implode( ',', $cells );
}

/**
 * The other SEO plugins that write to the front-end head right now.
 *
 * TamRank_SEO_Scanner::detect_active_seo_plugins() answers "who is active";
 * this narrows it to "who actually prints a title, meta tags and schema". The
 * one difference today is Rank Math: until its registration is done or
 * skipped it loads no front end at all (rank-math.php, init_frontend() bails
 * on an invalid registration), so it writes nothing. Stepping aside for it
 * would leave the page without any meta description or social tags.
 *
 * @since 1.3.12
 * @return array List of array { plugin, plugin_name }, detection priority order.
 */
function tamrank_coexist_writing_seo_plugins() {
    if ( ! class_exists( 'TamRank_SEO_Scanner' ) ) {
        require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-seo-scanner.php';
    }

    $scanner = new TamRank_SEO_Scanner();
    $writing = array();

    foreach ( $scanner->detect_active_seo_plugins() as $plugin ) {
        if ( 'rankmath' === $plugin['plugin'] && ! tamrank_coexist_rank_math_is_writing() ) {
            continue;
        }
        $writing[] = $plugin;
    }

    return $writing;
}

/**
 * Has Rank Math loaded its modules? It only does once registration is valid
 * or skipped; until then RankMath\Helper::is_plugin_ready() is false and the
 * front end prints nothing. Plugins load before any head output, so by the
 * time a page renders the answer is final.
 *
 * @since 1.3.12
 * @return bool
 */
function tamrank_coexist_rank_math_is_writing() {
    if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_plugin_ready' ) ) {
        return (bool) \RankMath\Helper::is_plugin_ready();
    }

    // Unknown Rank Math version: assume it writes, the same as the others.
    return true;
}

/**
 * Does TamRank leave the head to another SEO plugin on this request?
 *
 * While Yoast SEO, Rank Math, All in One SEO or SEOPress writes the head,
 * two answers to the same question is worse than one: Google picks one of two
 * meta descriptions, two og:title tags and two WebSite nodes. TamRank then
 * writes no title, meta description, canonical, robots directives or
 * og/twitter tags, and only the schema the other plugin does not make (see
 * tamrank_coexist_schema_overlap_types()).
 *
 * Off by default once the migration's done and the other plugin is switched
 * off: then nothing is detected and TamRank writes everything again.
 *
 * @since 1.3.12
 * @return bool
 */
function tamrank_coexist_steps_aside() {
    $writing = tamrank_coexist_writing_seo_plugins();
    if ( empty( $writing ) ) {
        return false;
    }

    $settings = tam_rank_cached_option( 'tam_rank_general_settings', array() );
    $full     = is_array( $settings ) && ! empty( $settings['coexist_full_output'] );

    /**
     * Let TamRank write its full head output next to another SEO plugin.
     *
     * Return true to keep TamRank's title, meta description, canonical,
     * robots, og/twitter tags and all of its schema while Yoast SEO, Rank
     * Math, All in One SEO or SEOPress is active as well. The default follows
     * the "Write everything next to another SEO plugin" setting (off).
     *
     *     add_filter( 'tamrank_coexist_output', '__return_true' );
     *
     * @since 1.3.12
     * @param bool  $full    True = TamRank writes everything.
     * @param array $writing The other SEO plugins that write the head, each
     *                       array { plugin, plugin_name }.
     */
    return ! (bool) apply_filters( 'tamrank_coexist_output', $full, $writing );
}

/**
 * The schema types another SEO plugin writes itself, so TamRank drops them
 * while it steps aside: WebSite, Organization, the WebPage and Article
 * families and BreadcrumbList. Yoast SEO and Rank Math both write those on
 * every page. The site entity goes whatever its type (LocalBusiness, Person):
 * tamrank_coexist_prune_graph() drops it by its @id, so a LocalBusiness that
 * is a page's own subject is not caught by accident.
 *
 * FAQPage is a WebPage subtype but is deliberately not here: neither plugin
 * builds one from the content, and it is exactly what TamRank still adds.
 * Product, SoftwareApplication, HowTo, VideoObject and ImageObject from the
 * content stay too.
 *
 * @since 1.3.12
 * @return string[]
 */
function tamrank_coexist_schema_overlap_types() {
    $types = array(
        'WebSite', 'Organization', 'BreadcrumbList',
        'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'ItemPage',
        'ProfilePage', 'SearchResultsPage', 'CheckoutPage', 'MedicalWebPage',
        'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'ScholarlyArticle',
        'Report', 'SocialMediaPosting', 'LiveBlogPosting', 'OpinionNewsArticle',
        'ReportageNewsArticle', 'AnalysisNewsArticle', 'BackgroundNewsArticle',
        'ReviewNewsArticle', 'SatiricalArticle',
    );

    /**
     * The schema types TamRank leaves to another active SEO plugin.
     *
     * @since 1.3.12
     * @param string[] $types Schema.org type names.
     */
    return (array) apply_filters( 'tamrank_coexist_schema_types', $types );
}

/**
 * Take the overlapping nodes out of a graph, and the references to them.
 *
 * A node goes when every one of its types overlaps (['WebPage', 'FAQPage']
 * stays) or when it is the site entity, whatever its type: that is the node
 * the other plugin's Organization or Person describes. A reference is a bare
 * { "@id": ... } pointing at a node that no longer exists here; it is removed
 * instead of left dangling. The other plugin's graph cannot be read from
 * here, so a reference into it would be a guess. A node left with no
 * properties but its @type and @id is still valid, it just says less.
 *
 * @since 1.3.12
 * @param array       $graph     List of nodes.
 * @param string|null $entity_id @id of the site entity node, if any.
 * @return array The remaining nodes, re-indexed.
 */
function tamrank_coexist_prune_graph( array $graph, $entity_id = null ) {
    $overlap = tamrank_coexist_schema_overlap_types();
    $kept    = array();

    foreach ( $graph as $node ) {
        if ( ! is_array( $node ) ) {
            continue;
        }
        if ( null !== $entity_id && isset( $node['@id'] ) && $node['@id'] === $entity_id ) {
            continue;
        }
        $types = isset( $node['@type'] ) ? (array) $node['@type'] : array();
        if ( ! empty( $types ) && ! array_diff( $types, $overlap ) ) {
            continue;
        }
        $kept[] = $node;
    }

    $ids = tamrank_coexist_defined_ids( $kept );

    foreach ( $kept as $i => $node ) {
        $kept[ $i ] = tamrank_coexist_drop_dangling_refs( $node, $ids );
    }

    return $kept;
}

/**
 * Every @id a graph defines: an object carrying @id next to other properties.
 * A bare { "@id": X } is a reference, not a definition, and does not count.
 *
 * @since 1.3.12
 * @param array $node Graph, node or part of one.
 * @return array @id => true.
 */
function tamrank_coexist_defined_ids( array $node ) {
    $ids = array();
    if ( isset( $node['@id'] ) && is_string( $node['@id'] ) && array( '@id' ) !== array_keys( $node ) ) {
        $ids[ $node['@id'] ] = true;
    }
    foreach ( $node as $value ) {
        if ( is_array( $value ) ) {
            $ids += tamrank_coexist_defined_ids( $value );
        }
    }
    return $ids;
}

/**
 * Remove { "@id": X } references whose X is not defined in $ids, all the way
 * down. A list that loses every entry is removed as a whole.
 *
 * @since 1.3.12
 * @param array $node Node or part of one.
 * @param array $ids  @id => true for every @id still in the graph.
 * @return array
 */
function tamrank_coexist_drop_dangling_refs( array $node, array $ids ) {
    $is_list = array_values( $node ) === $node;

    foreach ( $node as $key => $value ) {
        if ( ! is_array( $value ) || array() === $value ) {
            continue;
        }
        if ( array( '@id' ) === array_keys( $value ) ) {
            if ( ! isset( $ids[ $value['@id'] ] ) ) {
                unset( $node[ $key ] );
            }
            continue;
        }
        $value = tamrank_coexist_drop_dangling_refs( $value, $ids );
        if ( array() === $value ) {
            unset( $node[ $key ] );
            continue;
        }
        $node[ $key ] = $value;
    }

    // A list keeps its JSON array shape after an entry went.
    return $is_list ? array_values( $node ) : $node;
}

/**
 * Is this <video> decoration: it plays by itself, silent and in a loop, with no controls (a cover or hero background)?
 *
 * @since 1.3.17.2
 * @param string $attributes The attributes of the <video> tag.
 * @return bool
 */
function tamrank_is_decorative_video( $attributes ) {
    $attributes = ' ' . (string) $attributes;
    foreach ( array( 'autoplay', 'muted', 'loop' ) as $naam ) {
        if ( ! preg_match( '/\s' . $naam . '(?=[\s=\/>]|$)/i', $attributes ) ) {
            return false;
        }
    }

    return ! preg_match( '/\scontrols(?=[\s=\/>]|$)/i', $attributes );
}
