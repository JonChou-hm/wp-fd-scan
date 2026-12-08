<?php
/**
 * Plugin Name: RankStorm
 * Plugin URI: https://tecnologiageek.com/plugins/
 * Description: Complete, honest SEO for WordPress: titles and descriptions, content analysis with Spanish readability, schema graph, sitemaps, redirects, 404 log and native share buttons with local click analytics. No bloat, no trackers. Coexists with Yoast SEO and Rank Math without duplicating output.
 * Version: 2.7.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Tecnologia Geek LLC
 * Author URI: https://tecnologiageek.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rankstorm
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) exit;
define('RANKSTORM_VERSION', '2.7.4');
define('RANKSTORM_DIR', plugin_dir_path(__FILE__));
define('RANKSTORM_URL', plugin_dir_url(__FILE__));

// Helpers
function rankstorm_options(){ $o = get_option('rankstorm_options', []); return is_array($o)? $o : []; }
function rankstorm_update_options($o){ if (!is_array($o)) $o=[]; update_option('rankstorm_options', $o); }
if (!function_exists('rankstorm_cap_view')){ function rankstorm_cap_view(){ return apply_filters('rankstorm_capability_view','edit_posts'); } }
if (!function_exists('rankstorm_cap_manage')){ function rankstorm_cap_manage(){ return apply_filters('rankstorm_capability_manage','manage_options'); } }

// Sanitize — IMPORTANTE (1.19.0): varios formularios comparten el grupo 'rankstorm_seo'.
// La versión anterior devolvía SOLO las claves del formulario enviado, así que guardar
// desde Indexación o Schema borraba el resto de ajustes (home, social, PSI, etc.).
// Ahora se fusiona con lo ya guardado y cada formulario declara sus booleanos con _rankstorm_form.
if (!function_exists('rankstorm_sanitize_options')){
function rankstorm_sanitize_options($in){
    if (!is_array($in)) $in = [];
    $out = rankstorm_options();
    $text_keys = ['editor_theme','accent','x_template','home_title','home_desc','google_verification','bing_verification','yandex_verification','pinterest_verification','share_position','share_default_utm','home_kw1','home_kw2','home_kw3','home_kw4','home_kw5','org_name_es','org_name_en','org_legal_name','org_phone','org_email','org_sameas','psi_api_key','sep_char','tpl_title_post','tpl_title_page','tpl_title_cat','tpl_title_tag','tpl_title_author','tpl_title_search','indexnow_key','breadcrumb_sep','org_type','ai_provider','ai_endpoint','ai_api_key','ai_model','ai_monthly_cap','ai_key_gemini','ai_key_openai','ai_key_anthropic','ai_key_custom','ai_backup1','ai_backup2','ai_custom_endpoint','ai_custom_model','google_client_id','google_client_secret','ga4_property_id','panel_lang','local_type','local_name','local_phone','local_street','local_city','local_region','local_postal','local_country','local_lat','local_lng'];
    foreach ($text_keys as $k){ if (isset($in[$k])) $out[$k] = sanitize_text_field($in[$k]); }
    $textarea_keys = ['tpl_desc_post','tpl_desc_term','rss_before','rss_after','robots_extra'];
    foreach ($textarea_keys as $k){ if (isset($in[$k])) $out[$k] = sanitize_textarea_field($in[$k]); }
    $url_keys = ['home_image_url','org_url','org_logo_url','default_social_image','local_url','social_x','social_facebook','social_instagram','social_linkedin','social_youtube','social_pinterest','social_tiktok'];
    foreach ($url_keys as $k){ if (isset($in[$k])) $out[$k] = esc_url_raw($in[$k]); }
    $bool_by_form = [
        'general'    => ['enable_auto_alt','social_meta_enabled','force_editor_ui'],
        'indexing'   => ['noindex_archives','noindex_paged','noindex_search','disable_author_archives'],
        'appearance' => ['attachment_redirect','llms_enabled','indexnow_enabled','breadcrumbs_enabled','log_404'],
        'share'      => ['share_net_x','share_net_facebook','share_net_whatsapp','share_net_telegram','share_net_linkedin','share_net_pinterest','share_net_copy','share_credit'],
        'sitemaps'   => ['news_sitemap','video_sitemap'],
        'geo'        => ['llms_enabled','llms_include_desc','geo_block_answer_all','geo_block_training_all'],
        'local'      => ['local_enabled'],
        'performance' => ['perf_preload_lcp','perf_unique_priority','perf_dimensions'],
        'tools'      => ['ai_enabled'],
    ];
    // 2.6.14: sin marcador no se toca NINGÚN booleano. Antes el valor por
    // defecto era «general»: un guardado sin marcador ponía a 0 los
    // booleanos generales. Un formulario que no se identifica no borra
    // los interruptores de los demás.
    $form = isset($in['_rankstorm_form']) ? sanitize_key($in['_rankstorm_form']) : '';
    if ($form !== '' && isset($bool_by_form[$form])){
        foreach ($bool_by_form[$form] as $k){ $out[$k] = !empty($in[$k]) ? 1 : 0; }
    }
    // 2.7.0: arrays del panel GEO y horarios del SEO local. Solo se tocan
    // cuando el formulario GEO/local es el que se está guardando.
    if ($form === 'geo'){
        foreach (['geo_blocked_answer','geo_blocked_training','llms_post_types','llms_taxonomies'] as $ak){
            $out[$ak] = (isset($in[$ak]) && is_array($in[$ak])) ? array_values(array_map('sanitize_key', $in[$ak])) : [];
        }
    }
    if (isset($in['local_hours']) && is_array($in['local_hours'])){
        $hours = [];
        foreach (['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $dk){
            $h = $in['local_hours'][$dk] ?? null;
            if (!is_array($h)) continue;
            $hours[$dk] = [
                'open'   => preg_match('/^\d{2}:\d{2}$/', (string) ($h['open'] ?? '')) ? $h['open'] : '',
                'close'  => preg_match('/^\d{2}:\d{2}$/', (string) ($h['close'] ?? '')) ? $h['close'] : '',
                'closed' => !empty($h['closed']) ? 1 : 0,
            ];
        }
        $out['local_hours'] = $hours;
    }
    if (isset($in['org_email'])) $out['org_email'] = sanitize_email($in['org_email']);
    if (isset($in['org_sameas'])){
        $lines = [];
        foreach (preg_split('/\r?\n/', (string) $in['org_sameas']) as $ln){ $ln = esc_url_raw(trim($ln)); if ($ln) $lines[] = $ln; }
        $out['org_sameas'] = implode("\n", $lines);
    }
    unset($out['_rankstorm_form']);
    return $out;
}}

// Sin load_plugin_textdomain(): desde WP 4.6 las traducciones se cargan solas
// (en wp.org llegan por translate.wordpress.org); el selector de idioma del
// panel carga su .mo explícitamente más abajo.
// Idioma del panel (2.3.0): opción propia para forzar el panel en español o en
// inglés (pensado para sitios en inglés); en «Automático» manda el sitio.
add_filter('plugin_locale', function($locale, $domain){
    if ($domain !== 'rankstorm-pro' && $domain !== 'rankstorm') return $locale;
    // 2.6.10: preferencia POR USUARIO (user meta rankstorm_admin_lang: auto /
    // en_US / es_ES). Si el usuario eligió idioma en el selector del panel,
    // manda el suyo; en «Automático» se mantiene el comportamiento de
    // siempre (opción del sitio panel_lang y, si no, el idioma de
    // WordPress del usuario). Solo afecta al textdomain de RankStorm en el
    // admin: ni el sitio, ni otros plugins, ni el front-end se tocan.
    if (is_admin() && function_exists('get_current_user_id')){
        $uid = get_current_user_id();
        if ($uid){
            $u = get_user_meta($uid, 'rankstorm_admin_lang', true);
            if ($u === 'en_US') return 'en_US';
            if ($u === 'es_ES') return 'es_ES';
        }
    }
    $o = function_exists('rankstorm_options') ? rankstorm_options() : [];
    $p = $o['panel_lang'] ?? 'auto';
    if ($p === 'en') return 'en_US';
    if ($p === 'es') return 'es_ES';
    return $locale;
}, 10, 2);
// 2.6.10: imposición efectiva del idioma del panel. Desde WordPress 6.7
// las traducciones se cargan «justo a tiempo» con determine_locale() y el
// filtro plugin_locale ya no se aplica en el núcleo, así que la preferencia
// se impone aquí: se resuelve el idioma (primero la preferencia del
// usuario; en «Automático», la opción del sitio panel_lang de siempre), se
// descarga el dominio y se carga el .mo del propio paquete con ese idioma.
// Solo admin y solo este dominio: el front-end nunca se toca.
add_action('init', function(){
    if (!is_admin()) return;
    $lang = '';
    $uid = function_exists('get_current_user_id') ? get_current_user_id() : 0;
    if ($uid){
        $u = get_user_meta($uid, 'rankstorm_admin_lang', true);
        if ($u === 'en_US' || $u === 'es_ES') $lang = $u;
    }
    if ($lang === ''){
        $o = function_exists('rankstorm_options') ? rankstorm_options() : [];
        $p = $o['panel_lang'] ?? 'auto';
        if ($p === 'en') $lang = 'en_US';
        elseif ($p === 'es') $lang = 'es_ES';
    }
    if ($lang === '') return;
    unload_textdomain('rankstorm');
    $rankstorm_mo = WP_LANG_DIR . '/plugins/rankstorm-' . $lang . '.mo';
    if (!file_exists($rankstorm_mo)) $rankstorm_mo = RANKSTORM_DIR . 'languages/rankstorm-' . $lang . '.mo';
    if (file_exists($rankstorm_mo)) load_textdomain('rankstorm', $rankstorm_mo, $lang);
}, 20);
add_action('admin_init', function(){
    register_setting('rankstorm_seo', 'rankstorm_options', 'rankstorm_sanitize_options');
    register_setting('rankstorm_links_cap', 'rankstorm_autolinks_per_post', function($in){ $v = intval($in); return ($v === 1) ? 1 : 2; });
    register_setting('rankstorm_links', 'rankstorm_autolinks', function($in){
        if (!is_array($in)) return [];
        $out = [];
        foreach ($in as $row){
            if (!is_array($row)) continue;
            $phrase = isset($row['phrase']) ? sanitize_text_field($row['phrase']) : '';
            $url    = isset($row['url']) ? esc_url_raw($row['url']) : '';
            $max    = isset($row['max']) ? intval($row['max']) : 1;
            if ($max < 1) $max = 1; if ($max > 5) $max = 5;
            if ($phrase && $url) $out[] = ['phrase'=>$phrase, 'url'=>$url, 'max'=>$max];
        }
        return $out;
    });
    register_setting('rankstorm_redirects', 'rankstorm_redirects', function($in){
        if (!is_array($in)) return [];
        $out = [];
        foreach ($in as $row){
            $from = isset($row['from']) ? esc_url_raw(trim((string) $row['from'])) : '';
            $to   = isset($row['to']) ? esc_url_raw($row['to']) : '';
            $code = isset($row['code']) ? intval($row['code']) : 301;
            if ($from && $to){ $out[] = ['from'=>$from,'to'=>$to,'code'=> (in_array($code,[301,302,307,308])? $code : 301)]; }
        }
        return $out;
    });
});

// 2.7.2 (revisión wp.org): el prefijo «rsp» era demasiado corto; todos los
// nombres propios del plugin pasan a «rankstorm». Migración única y segura:
// COPIA opciones y metadatos con el nombre nuevo y deja los viejos intactos
// (la versión Pro instalada en paralelo sigue leyendo los suyos).
if (!function_exists('rankstorm_migrate_legacy_prefix')){
function rankstorm_migrate_legacy_prefix(){
    if (get_option('rankstorm_prefix_migrated', false)) return;
    global $wpdb;
    $pat = $wpdb->esc_like('rsp_') . '%';
    $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pat));
    foreach ((array) $names as $name){
        $new = 'rankstorm_' . substr($name, 4);
        if (get_option($new, null) === null){
            $row = $wpdb->get_row($wpdb->prepare("SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name));
            if ($row) $wpdb->insert($wpdb->options, ['option_name' => $new, 'option_value' => $row->option_value, 'autoload' => in_array($row->autoload, ['yes', 'on', 'auto'], true) ? 'yes' : 'no']);
        }
    }
    $mpat = $wpdb->esc_like('_rsp_') . '%';
    // Los metadatos también se COPIAN (INSERT ... SELECT), nunca se renombran
    // en sitio: las claves viejas quedan para cualquier código que las lea.
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) SELECT post_id, CONCAT('_rankstorm_', SUBSTRING(meta_key, 6)), meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $mpat));
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value) SELECT term_id, CONCAT('_rankstorm_', SUBSTRING(meta_key, 6)), meta_value FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $mpat));
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) SELECT user_id, CONCAT('_rankstorm_', SUBSTRING(meta_key, 6)), meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $mpat));
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) SELECT user_id, CONCAT('rankstorm_', SUBSTRING(meta_key, 5)), meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $pat));
    update_option('rankstorm_prefix_migrated', RANKSTORM_VERSION, false);
    wp_cache_delete('alloptions', 'options');
}}
add_action('admin_init', 'rankstorm_migrate_legacy_prefix', 1);

// Activation: flush rewrites for sitemaps + asistente inicial (2.6.9)
register_activation_hook(__FILE__, function(){
    flush_rewrite_rules();
    if (class_exists('RankStorm_Setup')) RankStorm_Setup::activate();
    elseif (get_option('rankstorm_setup_wizard', false) === false) update_option('rankstorm_setup_wizard', 'pending', false);
});
register_deactivation_hook(__FILE__, function(){ flush_rewrite_rules(); });

// Includes
foreach ([
  'includes/class-rs-compat.php',
  'includes/class-rs-admin.php',
  'includes/class-rs-dashwidget.php',
  'includes/class-rs-meta.php',
  'includes/class-rs-analysis.php',
  'includes/class-rs-audit-fix.php',
  'includes/class-rs-metabox.php',
  'includes/class-rs-terms.php',
  'includes/class-rs-sitemaps.php',
  'includes/class-rs-redirects.php',
  'includes/class-rs-404.php',
  'includes/class-rs-autolinks.php',
  'includes/class-rs-breadcrumbs.php',
  'includes/class-rs-misc.php',
  'includes/class-rs-share.php',
  'includes/class-rs-setup.php',
  'includes/class-rs-bar.php',
  'includes/class-rs-ai.php',
  'includes/class-rs-google.php',
  'includes/class-rs-tools.php',
  'includes/class-rs-local.php',
  'includes/class-rs-video.php',
  'includes/class-rs-duplicates.php',
  'includes/class-rs-performance.php',
] as $rel){ require_once RANKSTORM_DIR.$rel; }
