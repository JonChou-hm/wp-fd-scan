<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Herramientas avanzadas y panel GEO.
 *
 * Piezas:
 *  - Importar/exportar ajustes con vista previa antes de aplicar.
 *  - Editor masivo: guardado por fila (AJAX) además del guardado completo.
 *  - Optimizar datos de SEO (huérfanos y limpieza) por pasos con progreso.
 *  - «Optimizar todo» con UN clic: metas vacías, textos alternativos y
 *    limpieza de huérfanos.
 *  - Registro 404: crear la redirección desde la misma fila.
 *  - Detector de canibalización (palabras clave que compiten entre sí).
 *  - Detección de duplicados con corrección en un clic.
 *  - Revisor de imágenes en lote (sin alt, pesadas, sin WebP).
 *  - Notas que pierden tráfico (con Google conectado) + botón «Refrescar».
 *  - Panel GEO: reglas de rastreadores en el robots.txt virtual.
 *  - Notas de preparación Discover/News y de citabilidad por IA.
 */
class RankStorm_Tools {

    public static function has_ai(){ return class_exists('RankStorm_AI') && RankStorm_AI::ready(); }
    public static function has_google(){ return class_exists('RankStorm_Google') && RankStorm_Google::connected(); }
    private static function can(){ return current_user_can(rankstorm_cap_manage()); }

    public static function init(){
        add_action('wp_ajax_rankstorm_bulk_save_row', [__CLASS__, 'ajax_bulk_save_row']);
        add_action('wp_ajax_rankstorm_optimize_step', [__CLASS__, 'ajax_optimize_step']);
        add_action('wp_ajax_rankstorm_oneclick_step', [__CLASS__, 'ajax_oneclick_step']);
        add_action('wp_ajax_rankstorm_images_fix', [__CLASS__, 'ajax_images_fix']);
        add_action('admin_post_rankstorm_export_settings', [__CLASS__, 'export_settings']);
        add_action('admin_post_rankstorm_import_settings_preview', [__CLASS__, 'import_settings_preview']);
        add_action('admin_post_rankstorm_import_settings_apply', [__CLASS__, 'import_settings_apply']);
        add_action('admin_post_rankstorm_import_preview', [__CLASS__, 'import_preview']);
        // Los ajustes globales equivalentes se copian en la misma pasada
        // que el importador de metadatos de siempre (que corre después y
        // hace la redirección de vuelta).
        add_action('admin_post_rankstorm_import', [__CLASS__, 'import_globals_hook'], 5);
        add_action('admin_post_rankstorm_404_redirect', [__CLASS__, 'post_404_redirect']);
        add_action('admin_post_rankstorm_dup_fix', [__CLASS__, 'post_dup_fix']);
        add_action('admin_post_rankstorm_refresh', [__CLASS__, 'post_refresh']);
        add_action('admin_post_rankstorm_proposal', [__CLASS__, 'post_proposal']);
        add_filter('robots_txt', [__CLASS__, 'robots_txt'], 20, 2);
    }

    // ---------------------------------------------------------------
    // Utilidades
    // ---------------------------------------------------------------

    /** Normaliza para comparar: minúsculas, sin tildes, espacios únicos. */
    public static function norm($s){
        $s = mb_strtolower(trim((string) $s), 'UTF-8');
        if (function_exists('remove_accents')) $s = remove_accents($s);
        $s = preg_replace('/\s+/u', ' ', $s);
        return trim($s);
    }

    private static function back($params = []){
        $url = admin_url('admin.php?page=rankstorm-tools');
        if ($params) $url = add_query_arg($params, $url);
        wp_safe_redirect($url);
        exit;
    }

    private static function guard(){
        if (!self::can()) wp_die(esc_html__('Sin permiso.', 'rankstorm'));
        check_admin_referer('rankstorm_tools');
    }

    private static function ajax_guard(){
        check_ajax_referer('rankstorm_tools', 'nonce');
        if (!self::can()) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
    }

    /** Claves de ajustes que nunca viajan en una exportación (secretos). */
    private static function secret_key($k){
        return (bool) preg_match('/(key|secret|license|token|password)/i', (string) $k);
    }

    // ---------------------------------------------------------------
    // Importar / exportar ajustes (con vista previa)
    // ---------------------------------------------------------------

    public static function export_settings(){
        self::guard();
        $opts = rankstorm_options();
        foreach (array_keys($opts) as $k){ if (self::secret_key($k)) unset($opts[$k]); }
        $data = [
            'rankstorm' => 'settings',
            'version'   => defined('RANKSTORM_VERSION') ? RANKSTORM_VERSION : '',
            'site'      => home_url('/'),
            'exported'  => current_time('mysql'),
            'options'   => $opts,
            'redirects' => get_option('rankstorm_redirects', []),
        ];
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="rankstorm-ajustes-' . gmdate('Ymd-His') . '.json"');
        echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function import_settings_preview(){
        self::guard();
        if (empty($_FILES['rankstorm_settings_file']) || !empty($_FILES['rankstorm_settings_file']['error'])){
            self::back(['rankstorm_tool_msg' => 'file_error']);
        }
        $raw = file_get_contents($_FILES['rankstorm_settings_file']['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || ($data['rankstorm'] ?? '') !== 'settings' || !isset($data['options']) || !is_array($data['options'])){
            self::back(['rankstorm_tool_msg' => 'file_invalid']);
        }
        $current = rankstorm_options();
        $diff = [];
        foreach ($data['options'] as $k => $v){
            if (self::secret_key($k)) continue;
            $old = $current[$k] ?? null;
            if ($old !== $v) $diff[] = ['key' => $k, 'from' => is_scalar($old) ? (string) $old : wp_json_encode($old), 'to' => is_scalar($v) ? (string) $v : wp_json_encode($v)];
        }
        $redir_new = 0;
        if (!empty($data['redirects']) && is_array($data['redirects'])){
            $have = array_map(function($r){ return $r['from'] ?? ''; }, (array) get_option('rankstorm_redirects', []));
            foreach ($data['redirects'] as $r){ if (!empty($r['from']) && !in_array($r['from'], $have, true)) $redir_new++; }
        }
        set_transient('rankstorm_import_settings_' . get_current_user_id(), ['data' => $data, 'diff' => $diff, 'redir_new' => $redir_new], 30 * MINUTE_IN_SECONDS);
        self::back(['rankstorm_tool_msg' => 'settings_preview']);
    }

    public static function import_settings_apply(){
        self::guard();
        $t = get_transient('rankstorm_import_settings_' . get_current_user_id());
        if (!is_array($t) || empty($t['data']['options'])) self::back(['rankstorm_tool_msg' => 'preview_expired']);
        $clean = rankstorm_sanitize_options($t['data']['options']);
        rankstorm_update_options($clean);
        $added = 0;
        if (!empty($t['data']['redirects']) && is_array($t['data']['redirects'])){
            $rows = (array) get_option('rankstorm_redirects', []);
            $have = array_map(function($r){ return $r['from'] ?? ''; }, $rows);
            foreach ($t['data']['redirects'] as $r){
                if (empty($r['from']) || empty($r['to']) || in_array($r['from'], $have, true)) continue;
                $rows[] = ['from' => $r['from'], 'to' => $r['to'], 'code' => in_array(intval($r['code'] ?? 301), [301,302,307,308], true) ? intval($r['code']) : 301];
                $added++;
            }
            update_option('rankstorm_redirects', $rows);
        }
        delete_transient('rankstorm_import_settings_' . get_current_user_id());
        self::back(['rankstorm_tool_msg' => 'settings_applied', 'rankstorm_n' => count($t['diff']) + $added]);
    }

    /**
     * Vista previa de la importación desde otro plugin SEO: cuenta qué
     * contenidos recibirían datos y qué ajustes globales se copiarían,
     * sin tocar nada. La aplicación reutiliza el importador existente.
     */
    public static function import_preview(){
        self::guard();
        $source = isset($_POST['source']) ? sanitize_key($_POST['source']) : 'yoast';
        if (!in_array($source, ['yoast', 'rankmath', 'aioseo'], true)) $source = 'yoast';
        $maps = [
            'yoast'    => ['title' => '_yoast_wpseo_title', 'desc' => '_yoast_wpseo_metadesc', 'kw' => '_yoast_wpseo_focuskw', 'canon' => '_yoast_wpseo_canonical'],
            'rankmath' => ['title' => 'rank_math_title', 'desc' => 'rank_math_description', 'kw' => 'rank_math_focus_keyword', 'canon' => 'rank_math_canonical_url'],
            'aioseo'   => ['title' => '_aioseo_title', 'desc' => '_aioseo_description', 'kw' => '_aioseo_keywords', 'canon' => ''],
        ];
        $m = $maps[$source];
        global $wpdb;
        $would = 0; $already = 0;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' GROUP BY post_id", $m['title']));
        foreach ((array) $ids as $pid){
            if (get_post_meta($pid, '_rankstorm_title', true)) $already++;
            else $would++;
        }
        $globals = [];
        if ($source === 'yoast'){
            $y = get_option('wpseo_titles', []);
            if (is_array($y)){
                if (!empty($y['title-home-wpseo'])) $globals[] = __('Título de la portada', 'rankstorm');
                if (!empty($y['metadesc-home-wpseo'])) $globals[] = __('Descripción de la portada', 'rankstorm');
            }
        } elseif ($source === 'rankmath'){
            $r = get_option('rank-math-options-titles', []);
            if (is_array($r) && (!empty($r['homepage_title']) || !empty($r['homepage_description']))) $globals[] = __('Título y descripción de la portada', 'rankstorm');
        } else {
            $a = get_option('aioseo_options', []);
            if ($a) $globals[] = __('Ajustes globales equivalentes detectados', 'rankstorm');
        }
        set_transient('rankstorm_import_preview_' . get_current_user_id(), ['source' => $source, 'would' => $would, 'already' => $already, 'globals' => $globals], 30 * MINUTE_IN_SECONDS);
        self::back(['rankstorm_tool_msg' => 'import_preview']);
    }

    public static function import_globals_hook(){
        if (!self::can()) return;
        // El nonce se verifica AQUÍ, antes de modificar cualquier opción:
        // este hook corre con prioridad 5 sobre la misma acción que el
        // importador principal (que también lo verifica al procesar).
        check_admin_referer('rankstorm_import');
        $source = isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : '';
        if (in_array($source, ['yoast', 'rankmath', 'aioseo'], true)) self::import_globals($source);
    }

    /** Copia los ajustes globales equivalentes del plugin de origen. */
    public static function import_globals($source){
        $o = rankstorm_options(); $changed = 0;
        if ($source === 'yoast'){
            $y = get_option('wpseo_titles', []);
            if (is_array($y)){
                if (!empty($y['title-home-wpseo']) && empty($o['home_title'])){ $o['home_title'] = sanitize_text_field($y['title-home-wpseo']); $changed++; }
                if (!empty($y['metadesc-home-wpseo']) && empty($o['home_desc'])){ $o['home_desc'] = sanitize_text_field($y['metadesc-home-wpseo']); $changed++; }
                if (!empty($y['separator']) && empty($o['sep_char'])){ $o['sep_char'] = sanitize_text_field($y['separator']); $changed++; }
            }
        } elseif ($source === 'rankmath'){
            $r = get_option('rank-math-options-titles', []);
            if (is_array($r)){
                if (!empty($r['homepage_title']) && empty($o['home_title'])){ $o['home_title'] = sanitize_text_field($r['homepage_title']); $changed++; }
                if (!empty($r['homepage_description']) && empty($o['home_desc'])){ $o['home_desc'] = sanitize_text_field($r['homepage_description']); $changed++; }
            }
        }
        if ($changed) rankstorm_update_options($o);
        return $changed;
    }

    // ---------------------------------------------------------------
    // Registro 404: redirección en un clic desde la misma fila
    // ---------------------------------------------------------------

    public static function post_404_redirect(){
        self::guard();
        $path = isset($_POST['rankstorm_404_path']) ? sanitize_text_field(wp_unslash($_POST['rankstorm_404_path'])) : '';
        $to   = isset($_POST['rankstorm_404_to']) ? esc_url_raw(wp_unslash($_POST['rankstorm_404_to'])) : '';
        if ($path === '' || $to === '') wp_safe_redirect(admin_url('admin.php?page=rankstorm-redirects&rankstorm_tool_msg=404_missing'));
        if ($path === '' || $to === '') exit;
        $rows = (array) get_option('rankstorm_redirects', []);
        $found = false;
        foreach ($rows as $r){ if (($r['from'] ?? '') === $path) $found = true; }
        if (!$found){ $rows[] = ['from' => $path, 'to' => $to, 'code' => 301]; update_option('rankstorm_redirects', $rows); }
        $log = (array) get_option('rankstorm_404_log', []);
        if (isset($log[$path])){ unset($log[$path]); update_option('rankstorm_404_log', $log, false); }
        wp_safe_redirect(admin_url('admin.php?page=rankstorm-redirects&rankstorm_tool_msg=404_redirect_ok'));
        exit;
    }

    // ---------------------------------------------------------------
    // Canibalización: palabras clave objetivo que compiten
    // ---------------------------------------------------------------

    public static function cannibalization(){
        global $wpdb;
        $rows = $wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_rankstorm_focus_kw' AND meta_value <> ''", ARRAY_A);
        $groups = [];
        foreach ((array) $rows as $r){
            $post = get_post($r['post_id']);
            if (!$post || $post->post_status !== 'publish') continue;
            $key = self::norm($r['meta_value']);
            if ($key === '') continue;
            $groups[$key]['kw'] = $r['meta_value'];
            $groups[$key]['posts'][] = $post;
        }
        return array_filter($groups, function($g){ return count($g['posts']) > 1; });
    }

    // ---------------------------------------------------------------
    // Duplicados reales dentro del sitio (herramienta 6)
    // ---------------------------------------------------------------

    public static function duplicates(){
        $posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 500, 'orderby' => 'date', 'order' => 'ASC']);
        $by = ['title' => [], 'seo_title' => [], 'seo_desc' => [], 'content' => []];
        foreach ($posts as $p){
            $t = self::norm($p->post_title);
            if ($t !== '') $by['title'][$t][] = $p;
            $st = self::norm(get_post_meta($p->ID, '_rankstorm_title', true));
            if ($st !== '') $by['seo_title'][$st][] = $p;
            $sd = self::norm(get_post_meta($p->ID, '_rankstorm_desc', true));
            if ($sd !== '') $by['seo_desc'][$sd][] = $p;
            $words = self::content_words($p->post_content);
            if (count($words) > 30){
                $sig = md5(implode(' ', array_slice($words, 0, 600)));
                $by['content'][$sig][] = $p;
            }
        }
        $out = [];
        foreach ($by as $kind => $groups){
            foreach ($groups as $key => $members){
                if (count($members) > 1) $out[] = ['kind' => $kind, 'key' => $key, 'posts' => $members];
            }
        }
        return $out;
    }

    /** Palabras normalizadas del contenido (sin etiquetas ni shortcodes). */
    public static function content_words($content){
        $text = wp_strip_all_tags(strip_shortcodes((string) $content));
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = self::norm($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $words ?: [];
    }

    public static function post_dup_fix(){
        self::guard();
        $mode = isset($_POST['rankstorm_dup_mode']) ? sanitize_key($_POST['rankstorm_dup_mode']) : '';
        $keep = isset($_POST['rankstorm_keep']) ? intval($_POST['rankstorm_keep']) : 0;
        $dup  = isset($_POST['rankstorm_dup']) ? intval($_POST['rankstorm_dup']) : 0;
        if (!$keep || !$dup || $keep === $dup || !current_user_can('edit_post', $dup)) self::back(['rankstorm_tool_msg' => 'dup_error']);
        if ($mode === 'draft'){
            wp_update_post(['ID' => $dup, 'post_status' => 'draft']);
            self::back(['rankstorm_tool_msg' => 'dup_drafted']);
        }
        if ($mode === 'redirect'){
            $target = get_permalink($keep);
            $from = wp_parse_url(get_permalink($dup), PHP_URL_PATH);
            if ($target && $from){
                update_post_meta($dup, '_rankstorm_canonical', $target);
                $rows = (array) get_option('rankstorm_redirects', []);
                $found = false;
                foreach ($rows as $r){ if (rtrim($r['from'] ?? '', '/') === rtrim($from, '/')) $found = true; }
                if (!$found){ $rows[] = ['from' => $from, 'to' => $target, 'code' => 301]; update_option('rankstorm_redirects', $rows); }
            }
            self::back(['rankstorm_tool_msg' => 'dup_redirected']);
        }
        self::back(['rankstorm_tool_msg' => 'dup_error']);
    }

    // ---------------------------------------------------------------
    // Optimizar datos de SEO (por pasos, con progreso)
    // ---------------------------------------------------------------

    public static function optimize_step_run($step){
        global $wpdb;
        $n = 0; $label = '';
        if ($step === 'orphan_postmeta'){
            $n = intval($wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key LIKE '\\_rankstorm\\_%' AND p.ID IS NULL"));
            $label = __('Metadatos de contenidos que ya no existen', 'rankstorm');
        } elseif ($step === 'orphan_termmeta'){
            $n = intval($wpdb->query("DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE tm.meta_key LIKE '\\_rankstorm\\_%' AND t.term_id IS NULL"));
            $label = __('Metadatos de términos que ya no existen', 'rankstorm');
        } elseif ($step === 'transients'){
            $n = intval($wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_rankstorm\\_%' OR option_name LIKE '\\_transient\\_timeout\\_rankstorm\\_%'"));
            $label = __('Cachés temporales de RankStorm', 'rankstorm');
        } elseif ($step === 'log404'){
            $log = (array) get_option('rankstorm_404_log', []);
            $before = count($log);
            $cut = current_time('timestamp') - 90 * DAY_IN_SECONDS;
            foreach ($log as $k => $e){ if (!empty($e['last']) && strtotime($e['last']) < $cut) unset($log[$k]); }
            if (count($log) > 200){ uasort($log, function($a, $b){ return strcmp($b['last'] ?? '', $a['last'] ?? ''); }); $log = array_slice($log, 0, 200, true); }
            update_option('rankstorm_404_log', $log, false);
            $n = $before - count($log);
            $label = __('Entradas viejas del registro 404', 'rankstorm');
        }
        return ['removed' => $n, 'label' => $label];
    }

    public static function ajax_optimize_step(){
        self::ajax_guard();
        $step = isset($_POST['step']) ? sanitize_key($_POST['step']) : '';
        $steps = ['orphan_postmeta', 'orphan_termmeta', 'transients', 'log404'];
        if (!in_array($step, $steps, true)) wp_send_json_error(['msg' => __('Paso no válido.', 'rankstorm')]);
        $r = self::optimize_step_run($step);
        wp_send_json_success(['removed' => $r['removed'], 'label' => $r['label'], 'last' => $step === 'log404']);
    }

    // ---------------------------------------------------------------
    // Editor masivo: guardado por fila (AJAX)
    // ---------------------------------------------------------------

    public static function ajax_bulk_save_row(){
        check_ajax_referer('rankstorm_tools', 'nonce');
        $pid = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$pid || !current_user_can('edit_post', $pid)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        update_post_meta($pid, '_rankstorm_title', isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '');
        update_post_meta($pid, '_rankstorm_desc', isset($_POST['desc']) ? sanitize_textarea_field(wp_unslash($_POST['desc'])) : '');
        update_post_meta($pid, '_rankstorm_focus_kw', isset($_POST['kw']) ? sanitize_text_field(wp_unslash($_POST['kw'])) : '');
        wp_send_json_success(['msg' => __('Fila guardada.', 'rankstorm')]);
    }

    // ---------------------------------------------------------------
    // Revisor de imágenes en lote
    // ---------------------------------------------------------------

    const IMG_HEAVY = 307200; // 300 KB

    public static function image_issues($limit = 500){
        $atts = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'DESC',
            'post_mime_type' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif']]);
        $out = [];
        foreach ($atts as $a){
            $issues = [];
            $alt = get_post_meta($a->ID, '_wp_attachment_image_alt', true);
            if (trim((string) $alt) === '') $issues[] = 'noalt';
            $file = get_attached_file($a->ID);
            $size = ($file && file_exists($file)) ? filesize($file) : 0;
            if ($size > self::IMG_HEAVY) $issues[] = 'heavy';
            if ($a->post_mime_type !== 'image/webp') $issues[] = 'nowebp';
            if ($issues) $out[] = ['att' => $a, 'issues' => $issues, 'size' => $size, 'alt' => (string) $alt];
        }
        return $out;
    }

    /** Texto alternativo propuesto: IA si está conectada; si no, del título/nombre. Nunca sobrescribe. */
    public static function propose_alt($att){
        $alt = get_post_meta($att->ID, '_wp_attachment_image_alt', true);
        if (trim((string) $alt) !== '') return '';
        if (self::has_ai()){
            $parent = $att->post_parent ? get_the_title($att->post_parent) : '';
            $sys = 'Escribes textos alternativos (alt) de imágenes para SEO y accesibilidad. Respondes SOLO con el texto alternativo, sin comillas.';
            $usr = 'Imagen: ' . $att->post_title . '. Artículo al que pertenece: ' . $parent . '. Escribe un texto alternativo descriptivo de máximo 125 caracteres, en el idioma del artículo, sin empezar por «imagen de».';
            $out = RankStorm_AI::chat($sys, $usr, 60);
            if (!is_wp_error($out) && trim((string) $out) !== '') return mb_substr(trim((string) $out), 0, 125);
        }
        $base = trim((string) $att->post_title);
        if ($base === ''){
            $file = get_attached_file($att->ID);
            $base = $file ? pathinfo($file, PATHINFO_FILENAME) : '';
            $base = str_replace(['-', '_'], ' ', $base);
        }
        if ($base === '' && $att->post_parent) $base = get_the_title($att->post_parent);
        return mb_substr(trim($base), 0, 125);
    }

    public static function ajax_images_fix(){
        self::ajax_guard();
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $atts = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 10, 'offset' => $offset, 'orderby' => 'date', 'order' => 'DESC',
            'post_mime_type' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], 'fields' => 'ids']);
        $fixed = 0;
        foreach ($atts as $aid){
            $att = get_post($aid);
            if (!$att) continue;
            $alt = self::propose_alt($att);
            if ($alt !== ''){ update_post_meta($aid, '_wp_attachment_image_alt', $alt); $fixed++; }
        }
        wp_send_json_success(['processed' => count($atts), 'fixed' => $fixed, 'finished' => count($atts) < 10]);
    }

    // ---------------------------------------------------------------
    // «Optimizar todo»: UN clic, cola completa por lotes
    // ---------------------------------------------------------------

    public static function oneclick_counts(){
        global $wpdb;
        $empty_meta = intval($wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_rankstorm_title' LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_rankstorm_desc' WHERE p.post_status = 'publish' AND p.post_type IN ('post','page') AND (t.meta_value IS NULL OR t.meta_value = '' OR d.meta_value IS NULL OR d.meta_value = '')"));
        $noalt = intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND (a.meta_value IS NULL OR a.meta_value = '')"));
        return ['empty_meta' => $empty_meta, 'noalt' => $noalt];
    }

    public static function ajax_oneclick_step(){
        self::ajax_guard();
        $task = isset($_POST['task']) ? sanitize_key($_POST['task']) : 'meta';
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $done = 0; $processed = 0; $finished = false; $next = $task;
        if ($task === 'meta'){
            $posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 10, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids']);
            foreach ($posts as $pid){
                $processed++;
                $t = get_post_meta($pid, '_rankstorm_title', true);
                $d = get_post_meta($pid, '_rankstorm_desc', true);
                if (trim((string) $t) === ''){ update_post_meta($pid, '_rankstorm_title', mb_substr(get_the_title($pid), 0, 60)); $done++; }
                if (trim((string) $d) === ''){
                    $p = get_post($pid);
                    $ex = $p && $p->post_excerpt ? $p->post_excerpt : wp_trim_words(wp_strip_all_tags(strip_shortcodes($p ? $p->post_content : '')), 28, '');
                    if ($ex !== ''){ update_post_meta($pid, '_rankstorm_desc', mb_substr($ex, 0, 160)); $done++; }
                }
            }
            if (count($posts) < 10){ $next = 'alt'; $offset = 0; } else $offset += 10;
        } elseif ($task === 'alt'){
            $atts = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 10, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids',
                'post_mime_type' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif']]);
            foreach ($atts as $aid){
                $processed++;
                $att = get_post($aid);
                if (!$att) continue;
                $alt = self::propose_alt($att);
                if ($alt !== ''){ update_post_meta($aid, '_wp_attachment_image_alt', $alt); $done++; }
            }
            if (count($atts) < 10){ $next = 'clean'; $offset = 0; } else $offset += 10;
        } elseif ($task === 'clean'){
            foreach (['orphan_postmeta', 'orphan_termmeta', 'transients', 'log404'] as $s){ $r = self::optimize_step_run($s); $done += $r['removed']; }
            $processed = 1;
            $next = '';
            $offset = 0;
            $finished = true;
        } else {
            $finished = true; $next = '';
        }
        wp_send_json_success(['task' => $task, 'next_task' => $next, 'offset' => $offset, 'processed' => $processed, 'done' => $done, 'finished' => $finished]);
    }

    // ---------------------------------------------------------------
    // Notas que pierden tráfico + «Refrescar» (datos de Google)
    // ---------------------------------------------------------------

    /** Lista de notas a refrescar: caída de clics ≥ 30 % y ≥ 5 clics previos. */
    public static function refresh_candidates(){
        if (!self::has_google() || !method_exists('RankStorm_Google', 'pages_compare')) return [];
        $cmp = RankStorm_Google::pages_compare();
        if (!is_array($cmp)) return [];
        $out = [];
        foreach ($cmp as $url => $vals){
            $prev = intval($vals['prev']); $cur = intval($vals['cur']);
            if ($prev < 5) continue;
            $drop = $prev > 0 ? round((($prev - $cur) / $prev) * 100) : 0;
            if ($drop < 30) continue;
            $pid = url_to_postid($url);
            if (!$pid) continue;
            $out[] = ['post_id' => $pid, 'url' => $url, 'prev' => $prev, 'cur' => $cur, 'drop' => $drop];
        }
        usort($out, function($a, $b){ return $b['drop'] - $a['drop']; });
        return $out;
    }

    public static function post_refresh(){
        self::guard();
        $pid = isset($_POST['rankstorm_post']) ? intval($_POST['rankstorm_post']) : 0;
        if (!$pid || !current_user_can('edit_post', $pid)) self::back(['rankstorm_tool_msg' => 'refresh_error']);
        // 1) Fecha de modificación a hoy (revisión real, no solo la fecha:
        //    siguen el análisis, la revisión de enlaces y la propuesta).
        wp_update_post(['ID' => $pid, 'post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', 1), 'edit_date' => true]);
        $post = get_post($pid);
        $info = ['date' => current_time('mysql')];
        // 2) Análisis SEO de nuevo.
        if ($post && class_exists('RankStorm_Analysis')){
            $an = RankStorm_Analysis::analyze($post);
            $info['score'] = intval($an['score']);
        }
        // 3) Enlaces e imágenes de la pieza siguen vivos (muestra ligera).
        $broken = [];
        if ($post){
            $found = [];
            if (preg_match_all('/(?:href|src)\s*=\s*["\']([^"\']+)["\']/i', $post->post_content, $mm)){
                foreach ($mm[1] as $u){ if (strpos($u, 'http') === 0) $found[$u] = true; }
            }
            foreach (array_slice(array_keys($found), 0, 10) as $u){
                $r = wp_remote_head($u, ['timeout' => 5, 'redirection' => 2]);
                if (is_wp_error($r) || wp_remote_retrieve_response_code($r) >= 400) $broken[] = $u;
            }
        }
        $info['broken'] = $broken;
        update_post_meta($pid, '_rankstorm_refresh_info', $info);
        // 4) Propuesta de IA (el dueño la aprueba antes de aplicarla).
        if (self::has_ai() && $post){
            $sys = 'Eres un experto en SEO editorial. Respondes SOLO con un objeto JSON válido: {"title":"...","description":"..."}.';
            $usr = 'Artículo: ' . get_the_title($pid) . "\n\n" . wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 500, '')
                . "\n\nPropón un título SEO renovado (máx. 60 caracteres) y una meta descripción renovada (140–160 caracteres), en el idioma del artículo.";
            $out = RankStorm_AI::chat($sys, $usr, 300);
            if (!is_wp_error($out) && preg_match('/\{.*\}/s', (string) $out, $jm)){
                $j = json_decode($jm[0], true);
                if (is_array($j) && (!empty($j['title']) || !empty($j['description']))){
                    update_post_meta($pid, '_rankstorm_proposal_title', sanitize_text_field($j['title'] ?? ''));
                    update_post_meta($pid, '_rankstorm_proposal_desc', sanitize_textarea_field($j['description'] ?? ''));
                }
            }
        }
        self::back(['rankstorm_tool_msg' => 'refreshed', 'rankstorm_n' => intval($info['score'] ?? 0)]);
    }

    public static function post_proposal(){
        self::guard();
        $pid = isset($_POST['rankstorm_post']) ? intval($_POST['rankstorm_post']) : 0;
        $mode = isset($_POST['rankstorm_mode']) ? sanitize_key($_POST['rankstorm_mode']) : '';
        if (!$pid || !current_user_can('edit_post', $pid)) self::back(['rankstorm_tool_msg' => 'refresh_error']);
        if ($mode === 'apply'){
            $t = get_post_meta($pid, '_rankstorm_proposal_title', true);
            $d = get_post_meta($pid, '_rankstorm_proposal_desc', true);
            if ($t) update_post_meta($pid, '_rankstorm_title', $t);
            if ($d) update_post_meta($pid, '_rankstorm_desc', $d);
        }
        delete_post_meta($pid, '_rankstorm_proposal_title');
        delete_post_meta($pid, '_rankstorm_proposal_desc');
        self::back(['rankstorm_tool_msg' => $mode === 'apply' ? 'proposal_applied' : 'proposal_discarded']);
    }

    // ---------------------------------------------------------------
    // Panel GEO: rastreadores en el robots.txt virtual
    // ---------------------------------------------------------------

    public static function answer_bots(){
        return [
            'chatgpt_search' => ['label' => 'ChatGPT Search', 'agents' => ['OAI-SearchBot']],
            'claude_search'  => ['label' => 'Claude Search', 'agents' => ['Claude-SearchBot']],
            'perplexity'     => ['label' => 'Perplexity', 'agents' => ['PerplexityBot']],
            'alexa'          => ['label' => 'Amazon Alexa', 'agents' => ['Amzn-SearchBot']],
            'meta_search'    => ['label' => 'Meta AI Search', 'agents' => ['meta-webindexer']],
            'duckduckgo'     => ['label' => 'DuckDuckGo Search Assist', 'agents' => ['DuckAssistBot']],
        ];
    }

    public static function training_bots(){
        return [
            'gptbot'          => ['label' => 'ChatGPT', 'agents' => ['GPTBot']],
            'claude'          => ['label' => 'Claude', 'agents' => ['ClaudeBot', 'anthropic-ai', 'Claude-Web']],
            'google_extended' => ['label' => 'Google Gemini', 'agents' => ['Google-Extended']],
            'apple'           => ['label' => 'Apple Intelligence', 'agents' => ['Applebot-Extended']],
            'meta'            => ['label' => 'Meta AI', 'agents' => ['meta-externalagent', 'FacebookBot']],
            'bytedance'       => ['label' => 'ByteDance', 'agents' => ['Bytespider']],
            'commoncrawl'     => ['label' => 'Common Crawl', 'agents' => ['CCBot']],
            'amazon'          => ['label' => 'Amazon', 'agents' => ['Amazonbot']],
            'webz'            => ['label' => 'Webz.io', 'agents' => ['omgili', 'omgilibot', 'Webzio-Extended']],
        ];
    }

    public static function robots_txt($output, $public){
        if (!$public) return $output;
        // Coherencia con el resto del plugin: si Yoast/Rank Math gobierna
        // el SEO del sitio, RankStorm no añade salida propia.
        if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return $output;
        $o = rankstorm_options();
        $blocked = [];
        $collect = function($map, $all_key, $list_key) use ($o, &$blocked){
            if (!empty($o[$all_key])){ foreach ($map as $row) $blocked = array_merge($blocked, $row['agents']); return; }
            foreach ((array) ($o[$list_key] ?? []) as $k){ if (isset($map[$k])) $blocked = array_merge($blocked, $map[$k]['agents']); }
        };
        $collect(self::answer_bots(), 'geo_block_answer_all', 'geo_blocked_answer');
        $collect(self::training_bots(), 'geo_block_training_all', 'geo_blocked_training');
        $blocked = array_values(array_unique($blocked));
        if (!$blocked) return $output;
        $output .= "\n# RankStorm GEO: rastreadores bloqueados por el dueño del sitio\n";
        foreach ($blocked as $ua) $output .= 'User-agent: ' . $ua . "\n";
        $output .= "Disallow: /\n";
        return $output;
    }

    // ---------------------------------------------------------------
    // Preparación Discover/News y citabilidad por IA (Pro)
    // ---------------------------------------------------------------

    public static function discover_score($post){
        $pts = 0; $max = 100; $notes = [];
        $thumb = get_post_thumbnail_id($post->ID);
        $wide = false;
        if ($thumb){ $src = wp_get_attachment_image_src($thumb, 'full'); if ($src && intval($src[1]) >= 1200) $wide = true; }
        if ($wide) $pts += 30; else $notes[] = __('Foto destacada de al menos 1200 px de ancho', 'rankstorm');
        $t = trim((string) get_post_meta($post->ID, '_rankstorm_title', true)) ?: get_the_title($post);
        $len = mb_strlen($t);
        if ($len >= 40 && $len <= 110) $pts += 15; else $notes[] = __('Titular entre 40 y 110 caracteres', 'rankstorm');
        if (preg_match('/\d|\?|¿/u', $t)) $pts += 15; else $notes[] = __('Titular con cifra o pregunta (gancho sin clickbait)', 'rankstorm');
        $age = current_time('timestamp') - get_post_modified_time('U', false, $post);
        if ($age <= 7 * DAY_IN_SECONDS) $pts += 15; else $notes[] = __('Frescura: actualizado en los últimos 7 días', 'rankstorm');
        $wc = count(self::content_words($post->post_content));
        if ($wc >= 600) $pts += 15; else $notes[] = __('Contenido de al menos 600 palabras', 'rankstorm');
        if (trim((string) get_post_meta($post->ID, '_rankstorm_desc', true)) !== '') $pts += 10; else $notes[] = __('Meta descripción presente', 'rankstorm');
        return ['score' => $pts, 'max' => $max, 'notes' => $notes];
    }

    public static function cite_score($post){
        $pts = 0; $notes = [];
        $content = (string) $post->post_content;
        if (preg_match('/<h[23][^>]*>[^<]*(\?|¿|qué|cómo|cuándo|dónde|por qué)/iu', $content)) $pts += 25; else $notes[] = __('Subtítulos que responden preguntas concretas', 'rankstorm');
        $plain = wp_strip_all_tags($content);
        if (preg_match_all('/\d+([.,]\d+)?\s?(%|€|\$|USD|millones|mil)/u', $plain) >= 1 || preg_match('/\b\d{4}\b/', $plain)) $pts += 20; else $notes[] = __('Datos citables: cifras, fechas o importes', 'rankstorm');
        if (preg_match('/<(ul|ol|table)\b/i', $content)) $pts += 15; else $notes[] = __('Listas o tablas que la IA puede extraer', 'rankstorm');
        if (trim((string) get_post_meta($post->ID, '_rankstorm_desc', true)) !== '') $pts += 15; else $notes[] = __('Meta descripción que resume la respuesta', 'rankstorm');
        if (count(self::content_words($content)) >= 800) $pts += 15; else $notes[] = __('Contenido de al menos 800 palabras', 'rankstorm');
        if (get_post_meta($post->ID, '_rankstorm_focus_kw', true)) $pts += 10; else $notes[] = __('Entidad/tema claro: palabra clave objetivo definida', 'rankstorm');
        return ['score' => $pts, 'max' => 100, 'notes' => $notes];
    }
}
RankStorm_Tools::init();
