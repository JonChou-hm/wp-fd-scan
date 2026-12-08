<?php
if (!defined('ABSPATH')) exit;

class RankStorm_Admin {
    public $scan_result = null;
    public $psi_mobile = null;
    public $psi_desktop = null;

    public function __construct(){
        add_action('admin_menu', [$this,'menu']);
        add_action('admin_enqueue_scripts', [$this,'assets']);
        add_action('admin_post_rankstorm_ping', [$this,'admin_post_ping']);
        add_action('admin_post_rankstorm_export', [$this,'admin_post_export']);
        add_action('admin_post_rankstorm_cache', [$this,'admin_post_cache']);
        add_action('admin_post_rankstorm_import', [$this,'admin_post_import']);
        add_action('admin_post_rankstorm_export_meta', [$this,'admin_post_export_meta']);
        add_action('admin_post_rankstorm_import_meta', [$this,'admin_post_import_meta']);
        add_action('admin_post_rankstorm_bulk', [$this,'admin_post_bulk']);
        add_action('admin_post_rankstorm_404clear', [$this,'admin_post_404clear']);
        // 2.6.10: selector de idioma del panel por usuario.
        add_action('admin_post_rankstorm_lang', [$this,'admin_post_lang']);
        add_action('wp_ajax_rankstorm_set_lang', [$this,'ajax_set_lang']);
        add_action('all_admin_notices', [$this,'lang_bar']);
        // 2.5.0: columna SEO en las listas de entradas, páginas y productos.
        foreach (['post','page','product'] as $pt){
            add_filter("manage_{$pt}_posts_columns", [$this,'list_columns']);
            add_action("manage_{$pt}_posts_custom_column", [$this,'list_column_content'], 10, 2);
            add_filter("manage_edit-{$pt}_sortable_columns", [$this,'list_sortable']);
        }
        add_action('pre_get_posts', [$this,'list_orderby']);
        add_action('save_post', [$this,'refresh_score_cache'], 20, 2);
    }

    /* ---------- 2.5.0: columna SEO en las listas ---------- */

    private function scored_types(){
        return ['post','page','product'];
    }

    public function list_columns($cols){
        $out = [];
        foreach ($cols as $k => $label){
            $out[$k] = $label;
            if ($k === 'title') $out['rankstorm_seo'] = __('SEO', 'rankstorm');
        }
        if (!isset($out['rankstorm_seo'])) $out['rankstorm_seo'] = __('SEO', 'rankstorm');
        return $out;
    }

    public function list_sortable($cols){
        $cols['rankstorm_seo'] = 'rankstorm_seo';
        return $cols;
    }

    public function list_orderby($query){
        if (!is_admin() || !$query->is_main_query()) return;
        if ($query->get('orderby') !== 'rankstorm_seo') return;
        if (!in_array($query->get('post_type'), $this->scored_types(), true)) return;
        $query->set('meta_query', [
            'relation' => 'OR',
            ['key' => '_rankstorm_score', 'compare' => 'EXISTS'],
            ['key' => '_rankstorm_score', 'compare' => 'NOT EXISTS'],
        ]);
        $query->set('orderby', 'meta_value_num');
        $query->set('meta_key', '_rankstorm_score');
    }

    /** Puntaje guardado; si falta, lo calcula una vez y lo guarda. */
    private function score_of($post){
        $s = get_post_meta($post->ID, '_rankstorm_score', true);
        if ($s !== '' && $s !== false){
            return ['score' => intval($s), 'light' => (string) get_post_meta($post->ID, '_rankstorm_light', true) ?: 'bad'];
        }
        if (!class_exists('RankStorm_Analysis')) return null;
        $a = RankStorm_Analysis::analyze($post);
        update_post_meta($post->ID, '_rankstorm_score', intval($a['score']));
        update_post_meta($post->ID, '_rankstorm_light', (string) $a['light']);
        return $a;
    }

    public function refresh_score_cache($post_id, $post){
        if (!in_array($post->post_type, $this->scored_types(), true)) return;
        if ($post->post_status === 'auto-draft' || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        if (!class_exists('RankStorm_Analysis')) return;
        $a = RankStorm_Analysis::analyze($post);
        update_post_meta($post_id, '_rankstorm_score', intval($a['score']));
        update_post_meta($post_id, '_rankstorm_light', (string) $a['light']);
    }

    public function list_column_content($column, $post_id){
        if ($column !== 'rankstorm_seo') return;
        $post = get_post($post_id);
        if (!$post) return;
        $a = $this->score_of($post);
        if (!$a) { echo '—'; return; }
        $colors = ['good' => '#16a34a', 'warn' => '#f59e0b', 'bad' => '#dc2626'];
        $c = $colors[$a['light']] ?? $colors['bad'];
        $label = $a['light'] === 'good' ? __('Bueno', 'rankstorm') : ($a['light'] === 'warn' ? __('A mejorar', 'rankstorm') : __('Necesita arreglos', 'rankstorm'));
        echo '<span title="' . esc_attr($label) . '" style="display:inline-block;width:9px;height:9px;border-radius:50%;background:' . esc_attr($c) . ';margin-right:6px"></span>' . intval($a['score']) . '/100';
    }
    public function assets($hook){
        $is_rankstorm_page = (strpos((string)$hook, 'rankstorm') !== false);
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $is_post = $screen && $screen->base === 'post' && in_array($screen->post_type, ['post','page','product'], true);
        if (!$is_rankstorm_page && !$is_post) return;
        wp_enqueue_style('rankstorm-admin', RANKSTORM_URL . 'assets/css/admin.css', [], RANKSTORM_VERSION);
        if ($is_post){
            wp_enqueue_script('rankstorm-metabox', RANKSTORM_URL . 'assets/js/metabox.js', ['jquery'], RANKSTORM_VERSION, true);
            wp_localize_script('rankstorm-metabox', 'rankstormAi', ['nonce' => wp_create_nonce('rankstorm_ai')]);
            // 2.6.0: nonce del análisis SEO en vivo del editor.
            // Análisis SEO en vivo del editor: hasta la 2.6.11 el JS pedía
            // la nota al servidor por AJAX en cada cambio; desde la 2.6.12
            // la calcula en el navegador y rankstormLive solo lleva el host del
            // sitio y las cadenas del análisis (las mismas del PHP).
            wp_localize_script('rankstorm-metabox', 'rankstormLive', ['nonce' => wp_create_nonce('rankstorm_live'), 'home' => home_url('/'), 'strings' => $this->analysis_strings()]);
            // 2.6.7: nonce y cadenas del asistente de enlaces internos.
            wp_localize_script('rankstorm-metabox', 'rankstormLinks', ['nonce' => wp_create_nonce('rankstorm_links'), 'i18n' => $this->links_strings()]);
        }
    }
    /** Cadenas del análisis en vivo del editor (2.6.12): los mismos
     * textos que pinta RankStorm_Analysis en PHP, para que el cálculo
     * local del navegador hable igual que el del servidor. */
    private function analysis_strings(){
        return [
            'lblGood' => __('Bien', 'rankstorm'),
            'lblWarn' => __('A mejorar', 'rankstorm'),
            'lblBad' => __('Necesita arreglos', 'rankstorm'),
            'noKw' => __('Falta la keyword objetivo: defínela en el metabox para activar el análisis completo.', 'rankstorm'),
            'noKwTip' => __('Escribe la frase que quieres posicionar en «Frase clave objetivo».', 'rankstorm'),
            'naTitle' => __('La keyword está en el título SEO.', 'rankstorm'),
            'naDesc' => __('La keyword está en la meta descripción.', 'rankstorm'),
            'naIntro' => __('La keyword aparece en la introducción (primeras 100 palabras).', 'rankstorm'),
            'naSub' => __('La keyword aparece en algún subtítulo (H2/H3).', 'rankstorm'),
            'naUrl' => __('La keyword está en la URL.', 'rankstorm'),
            'naTip' => __('Define primero la keyword objetivo.', 'rankstorm'),
            'kwTitleGood' => __('La keyword está en el título SEO.', 'rankstorm'),
            'kwTitleBad' => __('La keyword NO está en el título SEO.', 'rankstorm'),
            'kwTitleTip' => __('Añade la keyword al título SEO, al principio si encaja.', 'rankstorm'),
            'kwDescGood' => __('La keyword está en la meta descripción.', 'rankstorm'),
            'kwDescBad' => __('La keyword no aparece en la meta descripción.', 'rankstorm'),
            'kwDescTip' => __('Menciona la keyword en la meta descripción.', 'rankstorm'),
            'kwIntroGood' => __('La keyword aparece en la introducción (primeras 100 palabras).', 'rankstorm'),
            'kwIntroBad' => __('La keyword no aparece en las primeras 100 palabras.', 'rankstorm'),
            'kwIntroTip' => __('Nombra la keyword en el primer párrafo.', 'rankstorm'),
            'kwSubGood' => __('La keyword aparece en algún subtítulo (H2/H3).', 'rankstorm'),
            'kwSubBad' => __('Usa la keyword en al menos un subtítulo H2 o H3.', 'rankstorm'),
            'kwSubTip' => __('Pon la keyword en un subtítulo H2 o H3.', 'rankstorm'),
            'kwUrlGood' => __('La keyword está en la URL.', 'rankstorm'),
            'kwUrlBad' => __('La keyword no está en la URL (slug).', 'rankstorm'),
            'kwUrlTip' => __('Incluye la keyword en el slug, en minúsculas y con guiones.', 'rankstorm'),
            /* translators: %1$.1f: densidad de la keyword en porcentaje. %2$d: número de apariciones de la keyword. */
            'densGood' => __('Densidad de keyword saludable: %1$.1f%% (%2$d veces).', 'rankstorm'),
            /* translators: %.1f: densidad de la keyword en porcentaje. */
            'densLow' => __('Densidad de keyword baja: %.1f%%. Menciona la keyword alguna vez más, sin forzar.', 'rankstorm'),
            'densLowTip' => __('Repite la keyword una o dos veces más en el texto, de forma natural.', 'rankstorm'),
            /* translators: %.1f: densidad de la keyword en porcentaje. */
            'densHigh' => __('Densidad de keyword alta: %.1f%%. Riesgo de sobreoptimización.', 'rankstorm'),
            'densHighTip' => __('Quita repeticiones de la keyword y usa sinónimos.', 'rankstorm'),
            /* translators: %1$s: la keyword adicional. %2$d: número de sitios clave donde aparece (de 3). */
            'xkw' => __('Keyword adicional «%1$s»: presente en %2$d de 3 sitios clave (título, introducción, subtítulos).', 'rankstorm'),
            /* translators: %s: la keyword adicional. */
            'xkwTip' => __('Usa «%s» en el título, la introducción o un subtítulo.', 'rankstorm'),
            /* translators: %d: número de caracteres del título. */
            'titleLen' => __('Longitud del título: %d caracteres (ideal 30–60).', 'rankstorm'),
            'titleShortTip' => __('Alarga el título con la keyword o un detalle del tema.', 'rankstorm'),
            'titleLongTip' => __('Acorta el título: lo que pase de 60 caracteres no se ve en Google.', 'rankstorm'),
            'descMissing' => __('Falta la meta descripción.', 'rankstorm'),
            'descMissingTip' => __('Escribe la meta descripción: 120–160 caracteres que inviten al clic.', 'rankstorm'),
            /* translators: %d: número de caracteres de la descripción. */
            'descLen' => __('Longitud de la descripción: %d caracteres (ideal 120–160).', 'rankstorm'),
            'descShortTip' => __('Alarga la descripción hasta 120–160 caracteres.', 'rankstorm'),
            'descLongTip' => __('Acorta la descripción a 160 caracteres como máximo.', 'rankstorm'),
            /* translators: %d: número de enlaces salientes. */
            'extGood' => __('Enlaces salientes: %d.', 'rankstorm'),
            'extNone' => __('Sin enlaces salientes: enlaza alguna fuente o recurso externo.', 'rankstorm'),
            'extTip' => __('Enlaza la fuente o un recurso externo dentro del texto.', 'rankstorm'),
            /* translators: %d: número de enlaces internos. */
            'intGood' => __('Enlaces internos: %d.', 'rankstorm'),
            'intNone' => __('Sin enlaces internos: enlaza a otros contenidos de tu sitio.', 'rankstorm'),
            'intTip' => __('Enlaza a otro artículo relacionado de tu sitio.', 'rankstorm'),
            'imgNone' => __('El contenido no tiene imágenes.', 'rankstorm'),
            'imgNoneTip' => __('Añade al menos una imagen relacionada con el tema.', 'rankstorm'),
            /* translators: %1$d: número total de imágenes. %2$d: número de imágenes con texto alternativo. */
            'imgCount' => __('Imágenes: %1$d, con texto alternativo: %2$d.', 'rankstorm'),
            'imgAltTip' => __('Ponle texto alternativo (ALT) a cada imagen.', 'rankstorm'),
            'thumbGood' => __('Tiene imagen destacada.', 'rankstorm'),
            'thumbBad' => __('Falta la imagen destacada.', 'rankstorm'),
            'thumbTip' => __('Sube la imagen destacada: es la que se ve en Google y en redes.', 'rankstorm'),
            /* translators: %1$d: número de palabras del contenido. %2$d: mínimo de palabras recomendado. %3$s: nota adicional opcional. */
            'words' => __('Extensión: %1$d palabras (mínimo recomendado %2$d%3$s).', 'rankstorm'),
            'wordsTip' => __('Desarrolla el tema con un ejemplo o un paso más.', 'rankstorm'),
            'pillarSuffix' => __(', contenido pilar', 'rankstorm'),
            /* translators: %.1f: promedio de palabras por frase. */
            'sentAvg' => __('Frases de %.1f palabras en promedio (ideal ≤ 20).', 'rankstorm'),
            'sentTip' => __('Parte las frases largas en dos: una idea por frase.', 'rankstorm'),
            /* translators: %1$.0f: puntuación de legibilidad Fernández Huerta. %2$s: etiqueta del nivel de legibilidad. */
            'fh' => __('Legibilidad Fernández Huerta: %1$.0f (%2$s).', 'rankstorm'),
            'fhTip' => __('Usa palabras más cortas y frases más directas.', 'rankstorm'),
            'fhVeryEasy' => __('muy fácil', 'rankstorm'),
            'fhEasy' => __('fácil', 'rankstorm'),
            'fhNormal' => __('normal', 'rankstorm'),
            'fhHardish' => __('algo difícil', 'rankstorm'),
            'fhHard' => __('difícil', 'rankstorm'),
            'paraGood' => __('Ningún párrafo supera las 150 palabras.', 'rankstorm'),
            /* translators: %d: número de párrafos (en esta forma singular siempre es 1). */
            'paraOne' => __('%d párrafo supera las 150 palabras: divídelo.', 'rankstorm'),
            /* translators: %d: número de párrafos que superan las 150 palabras. */
            'paraMany' => __('%d párrafos superan las 150 palabras: divídelos.', 'rankstorm'),
            'paraTip' => __('Divide los párrafos largos con un subtítulo o un punto y aparte.', 'rankstorm'),
            /* translators: %.0f: porcentaje aproximado de frases en voz pasiva. */
            'passive' => __('Voz pasiva aproximada: %.0f%% de las frases (ideal ≤ 10%%).', 'rankstorm'),
            'passiveTip' => __('Cambia la voz pasiva por activa: «la empresa anunció» en vez de «fue anunciado».', 'rankstorm'),
            /* translators: %.0f: porcentaje de frases con palabras de transición. */
            'trans' => __('Frases con palabras de transición: %.0f%% (ideal ≥ 30%%).', 'rankstorm'),
            'transTip' => __('Une las ideas con conectores: además, por ejemplo, después, por eso.', 'rankstorm'),
            'tooShort' => __('Contenido demasiado corto para medir la legibilidad.', 'rankstorm'),
            'tooShortTip' => __('Escribe al menos 3 frases para medir la legibilidad.', 'rankstorm'),
            /* translators: %1$d: número de palabras. %2$d: minutos estimados de lectura. */
            'readNote' => __('%1$d palabras · ~%2$d min de lectura · Legibilidad Fernández Huerta', 'rankstorm'),
        ];
    }
    /** Cadenas del JS de enlaces internos (2.6.7), traducibles. */
    private function links_strings(){
        return [
            'needBoth'     => __('Escribe primero la URL interna y la palabra o frase a enlazar.', 'rankstorm'),
            'self'         => __('Esa URL es la de este mismo contenido.', 'rankstorm'),
            'already'      => __('Ese destino ya está enlazado en el texto.', 'rankstorm'),
            'copied'       => __('No se pudo insertar con seguridad (la frase no aparece como texto libre): el enlace se copió para que lo pegues donde quieras.', 'rankstorm'),
            'inserted'     => __('Enlace insertado en el contenido.', 'rankstorm'),
            'none'         => __('Sin sugerencias: ninguna frase de tus otros contenidos aparece en tu texto.', 'rankstorm'),
            'noResults'    => __('Sin resultados.', 'rankstorm'),
            'networkError' => __('Error de red al buscar.', 'rankstorm'),
            'insertBtn'    => __('Insertar enlace', 'rankstorm'),
        ];
    }
    public function menu(){
        $parent = 'rankstorm';
        add_menu_page('RankStorm PRO','RankStorm PRO', rankstorm_cap_view(), $parent, [$this,'dashboard_page'], 'dashicons-chart-line', 56);
        add_submenu_page($parent, __('Panel', 'rankstorm'), __('Panel', 'rankstorm'), rankstorm_cap_view(), 'rankstorm', [$this,'dashboard_page']);
        add_submenu_page($parent, __('SEO Meta', 'rankstorm'), __('SEO Meta', 'rankstorm'), rankstorm_cap_view(), 'rankstorm-seo', [$this,'general_page']);
        add_submenu_page($parent, __('Apariencia en buscadores', 'rankstorm'), __('Apariencia', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-appearance', [$this,'appearance_page']);
        add_submenu_page($parent, __('Schema', 'rankstorm'), __('Schema', 'rankstorm'), rankstorm_cap_view(), 'rankstorm-schema', [$this,'schema_page']);
        add_submenu_page($parent, __('Sitemaps', 'rankstorm'), __('Sitemaps', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-sitemaps', [$this,'sitemaps_page']);
        add_submenu_page($parent, __('Indexación', 'rankstorm'), __('Indexación', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-indexing', [$this,'indexing_page']);
        add_submenu_page($parent, __('Google Search Console', 'rankstorm'), __('Google Search Console', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-gsc', [$this,'gsc_page']);
        add_submenu_page($parent, __('Redirecciones & 404', 'rankstorm'), __('Redirecciones & 404', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-redirects', [$this,'redirects_page']);
        add_submenu_page($parent, __('Enlaces internos', 'rankstorm'), __('Enlaces internos', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-links', [$this,'links_page']);
        add_submenu_page($parent, __('Duplicados', 'rankstorm'), __('Duplicados', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-duplicates', [$this,'duplicates_page']);
        add_submenu_page($parent, __('Rendimiento SEO', 'rankstorm'), __('Rendimiento SEO', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-performance', [$this,'performance_page']);
        add_submenu_page($parent, __('Auditoría SEO', 'rankstorm'), __('Auditoría SEO', 'rankstorm'), rankstorm_cap_view(), 'rankstorm-audit', [$this,'audit_page']);
        add_submenu_page($parent, __('Editor masivo', 'rankstorm'), __('Editor masivo', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-bulk', [$this,'bulk_page']);
        add_submenu_page($parent, __('Herramientas', 'rankstorm'), __('Herramientas', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-tools', [$this,'tools_page']);
        add_submenu_page($parent, __('GEO — IA y rastreadores', 'rankstorm'), __('GEO', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-geo', [$this,'geo_page']);
        add_submenu_page($parent, __('SEO local', 'rankstorm'), __('SEO local', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-local', [$this,'local_page']);
        // 2.6.9: asistente de configuración inicial. Visible en el menú
        // solo mientras está pendiente; al cerrarse queda accesible por
        // URL directa pero fuera del menú.
        if (class_exists('RankStorm_Setup') && RankStorm_Setup::status() === 'pending'){
            add_submenu_page($parent, __('Configuración inicial', 'rankstorm'), __('🚀 Configuración inicial', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-welcome', [$this,'welcome_page']);
        } else {
            add_submenu_page(null, __('Configuración inicial', 'rankstorm'), __('Configuración inicial', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-welcome', [$this,'welcome_page']);
        }
    }

    // Pages
    public function dashboard_page(){ if (!current_user_can(rankstorm_cap_view())) return; include RANKSTORM_DIR.'views/dashboard.php'; }
    public function general_page(){ if (!current_user_can(rankstorm_cap_view())) return; include RANKSTORM_DIR.'views/settings-general.php'; }
    public function appearance_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-appearance.php'; }
    public function schema_page(){ if (!current_user_can(rankstorm_cap_view())) return; include RANKSTORM_DIR.'views/schema.php'; }
    public function sitemaps_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-sitemaps.php'; }
    public function indexing_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-indexing.php'; }
    public function gsc_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-gsc.php'; }
    public function redirects_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-redirects.php'; }
    public function links_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-links.php'; }
    public function duplicates_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/duplicates.php'; }
    public function performance_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-performance.php'; }
    public function bulk_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/bulk-editor.php'; }
    public function audit_page(){
        if (!current_user_can(rankstorm_cap_view())) return;
        // Escanear URLs arbitrarias exige capacidad de gestión y nonce válido
        // (anti-CSRF/SSRF): sin nonce, solo se escanea la portada.
        $scan_url = home_url('/');
        if (current_user_can(rankstorm_cap_manage()) && isset($_GET['url'], $_GET['_wpnonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'rankstorm_audit_scan')){
            $scan_url = esc_url_raw(wp_unslash($_GET['url']));
        }
        $this->scan_result = $this->audit_scan($scan_url);
        $this->psi_mobile = $this->audit_pagespeed($this->scan_result['url'], 'mobile');
        $this->psi_desktop= $this->audit_pagespeed($this->scan_result['url'], 'desktop');
        $this->record_audit_history($this->scan_result['url'], $this->psi_mobile, $this->psi_desktop);
        include RANKSTORM_DIR.'views/audit.php';
    }
    private function record_audit_history($url, $m, $d){
        // 2.3.0: historial de auditorías PageSpeed (últimas 30), para ver la
        // evolución del rendimiento. No se duplica la misma medición en 6 horas.
        if (!is_array($m) || !isset($m['score']) || $m['score'] === null) return;
        $hist = get_option('rankstorm_audit_history', []);
        if (!is_array($hist)) $hist = [];
        $now = time();
        foreach ($hist as $h){
            if (isset($h['url'], $h['ts']) && $h['url'] === $url && ($now - intval($h['ts'])) < 6 * HOUR_IN_SECONDS
                && isset($h['m_score'], $m['score']) && floatval($h['m_score']) === floatval($m['score'])) return;
        }
        array_unshift($hist, [
            'ts' => $now, 'url' => $url,
            'm_score' => isset($m['score']) ? floatval($m['score']) : null,
            'm_lcp' => isset($m['lcp']) ? floatval($m['lcp']) : null,
            'm_cls' => isset($m['cls']) ? floatval($m['cls']) : null,
            'm_tbt' => isset($m['tbt']) ? floatval($m['tbt']) : null,
            'd_score' => (is_array($d) && isset($d['score'])) ? floatval($d['score']) : null,
        ]);
        update_option('rankstorm_audit_history', array_slice($hist, 0, 30), false);
    }
    public function tools_page(){ if (!current_user_can(rankstorm_cap_manage())) return; if (!empty($_GET['rankstorm_report'])){ include RANKSTORM_DIR.'views/report.php'; return; } include RANKSTORM_DIR.'views/settings-tools.php'; }
    public function geo_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-geo.php'; }
    public function local_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/settings-local.php'; }
    public function welcome_page(){ if (!current_user_can(rankstorm_cap_manage())) return; include RANKSTORM_DIR.'views/welcome.php'; }

    // Handlers
    public function admin_post_ping(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_ping');
        // 2.5.1: Google y Bing retiraron sus endpoints de ping de sitemaps en
        // 2023 (responden 404/410). El aviso manual se hace por IndexNow, que
        // llega a Bing, Yandex y los demás buscadores del protocolo con una
        // sola llamada. Si el sitio aún no tiene clave, se genera aquí mismo.
        $opts = rankstorm_options();
        if (empty($opts['indexnow_key'])){
            $opts['indexnow_key'] = bin2hex(random_bytes(16));
            $opts['indexnow_enabled'] = 1;
            // rankstorm_options pasa por rankstorm_sanitize_options en cada guardado, y
            // ese filtro solo escribe los booleanos del formulario enviado
            // (sin _rankstorm_form manda «general»): indexnow_enabled se perdería
            // y los booleanos generales se pondrían a 0. Esta escritura
            // interna guarda el array completo sin pasar por ese filtro.
            remove_filter('sanitize_option_rankstorm_options', 'rankstorm_sanitize_options');
            rankstorm_update_options($opts);
            add_filter('sanitize_option_rankstorm_options', 'rankstorm_sanitize_options');
            // La regla que sirve /{clave}.txt se registra en init, cuando en
            // esta petición la clave aún no existía: se registra aquí mismo
            // con la clave nueva y se regeneran las reglas para que
            // IndexNow pueda validarla desde el primer aviso.
            add_rewrite_rule(preg_quote($opts['indexnow_key'], '/') . '\.txt$', 'index.php?rankstorm_indexnow_key=1', 'top');
            flush_rewrite_rules(false);
        }
        $payload = [
            'host' => wp_parse_url(home_url(), PHP_URL_HOST),
            'key'  => $opts['indexnow_key'],
            'keyLocation' => home_url('/' . $opts['indexnow_key'] . '.txt'),
            'urlList' => [ home_url('/'), home_url('/sitemap.xml') ],
        ];
        $r = wp_remote_post('https://api.indexnow.org/indexnow', [
            'timeout' => 15, 'user-agent' => 'RankStorm/'.RANKSTORM_VERSION,
            'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
            'body' => wp_json_encode($payload),
        ]);
        $code = is_wp_error($r) ? 0 : intval(wp_remote_retrieve_response_code($r));
        $ok = ($code === 200 || $code === 202);
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-tools');
        $ref = add_query_arg(['rankstorm_notice'=>$ok?'ping_ok':'ping_fail','rankstorm_code'=>$code], $ref);
        wp_safe_redirect($ref); exit;
    }
    public function admin_post_export(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_export');
        // Exportación real del SEO de los contenidos.
        $q = new WP_Query(['post_type'=>['post','page'], 'post_status'=>'publish', 'posts_per_page'=>500, 'orderby'=>'modified', 'order'=>'DESC']);
        $rows = [["titulo","url","titulo_seo","long_titulo","descripcion","long_descripcion","keyword","tiene_destacada"]];
        while ($q->have_posts()){ $q->the_post();
            $pid = get_the_ID();
            $t = get_post_meta($pid, '_rankstorm_title', true);
            $d = get_post_meta($pid, '_rankstorm_desc', true);
            $rows[] = [
                get_the_title($pid),
                get_permalink($pid),
                $t,
                $t ? mb_strlen($t) : 0,
                $d,
                $d ? mb_strlen($d) : 0,
                get_post_meta($pid, '_rankstorm_focus_kw', true),
                has_post_thumbnail($pid) ? 'si' : 'no',
            ];
        }
        wp_reset_postdata();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=rankstorm-export.csv');
        foreach ($rows as $r){
            $r = array_map(function($v){ $v = str_replace('"', '""', (string)$v); return '"' . $v . '"'; }, $r);
            echo implode(',', $r) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Descarga CSV: cada valor va entre comillas con las comillas internas duplicadas (escape propio del formato CSV).
        }
        exit;
    }
    /** Claves de metadatos SEO que viajan en la exportación/importación JSON. */
    public static function meta_keys(){
        return ['_rankstorm_title','_rankstorm_desc','_rankstorm_focus_kw','_rankstorm_kw2','_rankstorm_kw3','_rankstorm_kw4','_rankstorm_kw5','_rankstorm_canonical','_rankstorm_robots','_rankstorm_faq','_rankstorm_schema_type','_rankstorm_schema_data','_rankstorm_cornerstone'];
    }
    /** Exportación completa de metadatos (JSON): el archivo que la importación sabe leer. */
    public function admin_post_export_meta(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_export_meta');
        $items = [];
        $ids = get_posts(['post_type'=>['post','page','product'], 'post_status'=>'any', 'posts_per_page'=>-1, 'fields'=>'ids']);
        foreach ($ids as $pid){
            $meta = [];
            foreach (self::meta_keys() as $k){ $v = get_post_meta($pid, $k, true); if (is_string($v) && $v !== '') $meta[$k] = $v; }
            if (!$meta) continue;
            $items[] = [
                'path' => (string) wp_parse_url(get_permalink($pid), PHP_URL_PATH),
                'type' => get_post_type($pid),
                'slug' => get_post_field('post_name', $pid),
                'meta' => $meta,
            ];
        }
        $data = ['plugin'=>'RankStorm', 'version'=>RANKSTORM_VERSION, 'exported'=>current_time('mysql'), 'site'=>home_url('/'), 'items'=>$items];
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=rankstorm-metadatos.json');
        echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    /** Importación de metadatos (JSON): casa cada contenido por su URL y aplica sus metadatos. */
    public function admin_post_import_meta(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_import_meta');
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-tools');
        $raw = '';
        if (isset($_FILES['rankstorm_meta_file']['tmp_name']) && is_uploaded_file($_FILES['rankstorm_meta_file']['tmp_name'])){
            $raw = (string) file_get_contents($_FILES['rankstorm_meta_file']['tmp_name']);
        }
        $data = json_decode($raw, true);
        $applied = 0;
        if (is_array($data) && isset($data['items']) && is_array($data['items'])){
            $textarea = ['_rankstorm_desc','_rankstorm_faq','_rankstorm_schema_data'];
            foreach ($data['items'] as $item){
                if (!is_array($item) || empty($item['meta']) || !is_array($item['meta'])) continue;
                $pid = 0;
                if (!empty($item['path'])) $pid = url_to_postid(home_url($item['path']));
                if (!$pid && !empty($item['slug']) && !empty($item['type'])){
                    $p = get_page_by_path($item['slug'], OBJECT, $item['type']);
                    if ($p) $pid = $p->ID;
                }
                if (!$pid) continue;
                $touched = false;
                foreach (self::meta_keys() as $k){
                    if (!isset($item['meta'][$k]) || !is_string($item['meta'][$k])) continue;
                    $v = in_array($k, $textarea, true) ? sanitize_textarea_field($item['meta'][$k]) : sanitize_text_field($item['meta'][$k]);
                    update_post_meta($pid, $k, $v);
                    $touched = true;
                }
                if ($touched) $applied++;
            }
        }
        $ref = add_query_arg(['rankstorm_notice'=>'import_done','rankstorm_count'=>$applied], $ref);
        wp_safe_redirect($ref); exit;
    }
    public function admin_post_cache(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_cache');
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rankstorm_%' OR option_name LIKE '_transient_timeout_rankstorm_%'");
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-tools');
        $ref = add_query_arg('rankstorm_notice','cache_cleared', $ref);
        wp_safe_redirect($ref); exit;
    }
    public function admin_post_import(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_import');
        $source = isset($_POST['source']) ? sanitize_key($_POST['source']) : '';
        $maps = [
            'yoast' => [
                '_yoast_wpseo_title' => '_rankstorm_title',
                '_yoast_wpseo_metadesc' => '_rankstorm_desc',
                '_yoast_wpseo_focuskw' => '_rankstorm_focus_kw',
                '_yoast_wpseo_canonical' => '_rankstorm_canonical',
            ],
            'rankmath' => [
                'rank_math_title' => '_rankstorm_title',
                'rank_math_description' => '_rankstorm_desc',
                'rank_math_focus_keyword' => '_rankstorm_focus_kw',
                'rank_math_canonical_url' => '_rankstorm_canonical',
            ],
            'aioseo' => [
                '_aioseo_title' => '_rankstorm_title',
                '_aioseo_description' => '_rankstorm_desc',
            ],
        ];
        $count = 0;
        if (isset($maps[$source])){
            $ids = get_posts(['post_type'=>['post','page'], 'post_status'=>'any', 'posts_per_page'=>-1, 'fields'=>'ids']);
            foreach ($ids as $pid){
                $touched = false;
                foreach ($maps[$source] as $from => $to){
                    if (get_post_meta($pid, $to, true) === ''){
                        $v = get_post_meta($pid, $from, true);
                        if (is_string($v) && $v !== ''){ update_post_meta($pid, $to, $v); $touched = true; }
                    }
                }
                if ($source === 'yoast' && intval(get_post_meta($pid, '_yoast_wpseo_meta-robots-noindex', true)) === 1){
                    if (get_post_meta($pid, '_rankstorm_robots', true) === ''){ update_post_meta($pid, '_rankstorm_robots', 'noindex'); $touched = true; }
                }
                if ($source === 'rankmath'){
                    $rb = get_post_meta($pid, 'rank_math_robots', true);
                    if (is_array($rb) && in_array('noindex', $rb, true) && get_post_meta($pid, '_rankstorm_robots', true) === ''){ update_post_meta($pid, '_rankstorm_robots', 'noindex'); $touched = true; }
                }
                if ($touched) $count++;
            }
        }
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-tools');
        $ref = add_query_arg(['rankstorm_notice'=>'import_done','rankstorm_count'=>$count], $ref);
        wp_safe_redirect($ref); exit;
    }
    public function admin_post_bulk(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_bulk');
        $n = 0;
        if (isset($_POST['rankstorm_bulk']) && is_array($_POST['rankstorm_bulk'])){
            foreach ($_POST['rankstorm_bulk'] as $pid => $row){
                $pid = intval($pid);
                if (!current_user_can('edit_post', $pid)) continue;
                if (!is_array($row)) continue;
                if (isset($row['title'])){ $v = sanitize_text_field($row['title']); if ($v !== get_post_meta($pid,'_rankstorm_title',true)){ update_post_meta($pid,'_rankstorm_title',$v); $n++; } }
                if (isset($row['desc'])){ $v = sanitize_textarea_field($row['desc']); if ($v !== get_post_meta($pid,'_rankstorm_desc',true)){ update_post_meta($pid,'_rankstorm_desc',$v); $n++; } }
                if (isset($row['kw'])){ $v = sanitize_text_field($row['kw']); if ($v !== get_post_meta($pid,'_rankstorm_focus_kw',true)){ update_post_meta($pid,'_rankstorm_focus_kw',$v); $n++; } }
            }
        }
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-bulk');
        $ref = add_query_arg(['rankstorm_notice'=>'bulk_done','rankstorm_count'=>$n], $ref);
        wp_safe_redirect($ref); exit;
    }
    public function admin_post_404clear(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_404clear');
        delete_option('rankstorm_404_log');
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-redirects');
        $ref = add_query_arg('rankstorm_notice','log_cleared', $ref);
        wp_safe_redirect($ref); exit;
    }

    // Audit helpers
    private function audit_scan($url){
        $res = ['url'=>$url,'ok'=>false,'http'=>0,'notes'=>[],'counts'=>[],'sources'=>[],'raw'=>''];
        $r = wp_remote_get($url, ['timeout'=>10,'user-agent'=>'RankStorm-Audit/'.RANKSTORM_VERSION]);
        /* translators: %s: mensaje del error devuelto por la petición HTTP. */
        if (is_wp_error($r)){ $res['notes'][] = sprintf(__('HTTP error: %s', 'rankstorm'), $r->get_error_message()); return $res; }
        $code = wp_remote_retrieve_response_code($r);
        $body = wp_remote_retrieve_body($r);
        $res['http']=$code; $res['ok']=($code>=200 && $code<400); $res['raw']=$body;
        $counts = [
            'title'=> preg_match_all('/<title\b/i',$body),
            'meta_desc'=> preg_match_all('/<meta\s+name=["\']description["\']/i',$body),
            'og'=> preg_match_all('/<meta\s+property=["\']og:/i',$body),
            'twitter'=> preg_match_all('/<meta\s+name=["\']twitter:/i',$body),
            'canonical'=> preg_match_all('/<link\s+rel=["\']canonical["\']/i',$body),
            'robots'=> preg_match_all('/<meta\s+name=["\']robots["\']/i',$body),
            'ldjson'=> preg_match_all('/<script\s+type=["\']application\/ld\+json["\']/i',$body),
        ];
        $res['counts']=$counts;
        $src=[];
        if (strpos($body,'wpseo')!==false) $src[]='Yoast';
        if (preg_match('/Rank Math/i',$body)) $src[]='Rank Math';
        if (preg_match('/SEOPress/i',$body)) $src[]='SEOPress';
        if (strpos($body,'aioseo')!==false) $src[]='AIOSEO';
        if (preg_match('/Jetpack/i',$body)) $src[]='Jetpack';
        $res['sources']=$src;
        if ($counts['title']>1) $res['notes'][] = __('Múltiples <title> detectados.', 'rankstorm');
        if ($counts['meta_desc']>1) $res['notes'][] = __('Múltiples meta description.', 'rankstorm');
        /* translators: %d: número de etiquetas Open Graph encontradas. */
        if ($counts['og']>20) $res['notes'][] = sprintf(__('Demasiadas etiquetas OG (%d).', 'rankstorm'), $counts['og']);
        /* translators: %d: número de etiquetas Twitter Card encontradas. */
        if ($counts['twitter']>10) $res['notes'][] = sprintf(__('Demasiadas etiquetas Twitter Card (%d).', 'rankstorm'), $counts['twitter']);
        if ($counts['canonical']>1) $res['notes'][] = __('Más de un canonical.', 'rankstorm');
        if ($counts['robots']>1) $res['notes'][] = __('Más de un meta robots.', 'rankstorm');
        return $res;
    }
    private function audit_pagespeed($url, $strategy='mobile'){
        $out = ['ok'=>false,'strategy'=>$strategy,'score'=>null,'lcp'=>null,'cls'=>null,'tbt'=>null,'notes'=>[]];
        $opts = rankstorm_options(); $key = !empty($opts['psi_api_key'])? $opts['psi_api_key'] : '';
        if (!$key){ $out['notes'][] = __('Falta API key', 'rankstorm'); return $out; }
        $api = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url='.rawurlencode($url).'&key='.rawurlencode($key).'&strategy='.rawurlencode($strategy);
        // 2.5.1: la API de PageSpeed tarda 20-60 s en responder en sitios
        // reales; con 20 s la auditoría moría en «cURL error 28». Ahora 90 s.
        $r = wp_remote_get($api, ['timeout'=>90,'user-agent'=>'RankStorm-Audit/'.RANKSTORM_VERSION]);
        /* translators: %s: mensaje del error devuelto por la API de PageSpeed. */
        if (is_wp_error($r)){ $out['notes'][] = sprintf(__('Error PSI: %s', 'rankstorm'), $r->get_error_message()); return $out; }
        /* translators: %d: código de estado HTTP de la API de PageSpeed. */
        $code = wp_remote_retrieve_response_code($r); if ($code<200||$code>=400){ $out['notes'][] = sprintf(__('PSI HTTP %d', 'rankstorm'), $code); return $out; }
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (!is_array($j)){ $out['notes'][] = __('PSI JSON inválido', 'rankstorm'); return $out; }
        $lh = isset($j['lighthouseResult'])? $j['lighthouseResult'] : null;
        if (is_array($lh) && isset($lh['categories']['performance']['score']) && is_numeric($lh['categories']['performance']['score'])) $out['score']= floatval($lh['categories']['performance']['score'])*100.0;
        $getn = function($path) use ($j){ $cur=$j; foreach($path as $k){ if (is_array($cur)&&isset($cur[$k])) $cur=$cur[$k]; else return null; } return is_numeric($cur)? floatval($cur) : null; };
        $out['lcp'] = $getn(['lighthouseResult','audits','largest-contentful-paint','numericValue']);
        $out['cls'] = $getn(['lighthouseResult','audits','cumulative-layout-shift','numericValue']);
        $out['tbt'] = $getn(['lighthouseResult','audits','total-blocking-time','numericValue']);
        $out['ok']=true; return $out;
    }

    /* ---------- 2.6.10: selector de idioma del panel (por usuario) ---------- */

    /** Idioma elegido por el usuario actual: auto | en_US | es_ES. */
    public static function user_lang(){
        $uid = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if (!$uid) return 'auto';
        $v = get_user_meta($uid, 'rankstorm_admin_lang', true);
        return in_array($v, ['en_US','es_ES'], true) ? $v : 'auto';
    }

    private static function save_user_lang($v){
        if (!in_array($v, ['auto','en_US','es_ES'], true)) $v = 'auto';
        $uid = get_current_user_id();
        if ($uid) update_user_meta($uid, 'rankstorm_admin_lang', $v);
    }

    private static function lang_options_html(){
        $cur = self::user_lang();
        $out  = '<option value="auto"' . selected($cur, 'auto', false) . '>' . esc_html__('Automático', 'rankstorm') . '</option>';
        $out .= '<option value="en_US"' . selected($cur, 'en_US', false) . '>English</option>';
        $out .= '<option value="es_ES"' . selected($cur, 'es_ES', false) . '>Español</option>';
        return $out;
    }

    /** Selector compacto para la cabecera de la caja del editor (sin form:
     * la caja vive dentro del formulario del post; guarda por AJAX). */
    public static function lang_switch_html(){
        return '<span class="rankstorm-lang-switch"><label for="rankstorm-lang-select-box">' . esc_html__('Idioma del panel', 'rankstorm') . '</label>'
            . '<select id="rankstorm-lang-select-box" class="rankstorm-lang-select" data-rankstorm-lang-nonce="' . esc_attr(wp_create_nonce('rankstorm_set_lang')) . '">'
            . self::lang_options_html() . '</select></span>';
    }

    /** Barra con el selector en la cabecera de todas las pantallas de
     * RankStorm (se imprime solo en páginas del plugin). */
    public function lang_bar(){
        if (!current_user_can(rankstorm_cap_view())) return;
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'rankstorm') !== 0) return;
        echo '<div class="rankstorm-langbar"><span class="rankstorm-langbar-bolt" aria-hidden="true">⚡</span>'
            . '<form class="rankstorm-langbar-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="rankstorm_lang">'
            . wp_nonce_field('rankstorm_lang') // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragmento de formulario construido por el plugin: wp_nonce_field() y las opciones ya salen escapados de sus funciones.
            . '<label for="rankstorm-langbar-select">' . esc_html__('Idioma del panel', 'rankstorm') . '</label>'
            . '<select id="rankstorm-langbar-select" name="rankstorm_admin_lang" onchange="this.form.submit()">'
            . self::lang_options_html() . '</select>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fragmento de formulario construido por el plugin: wp_nonce_field() y las opciones ya salen escapados de sus funciones.
            . '<noscript><button type="submit" class="button">' . esc_html__('Cambiar', 'rankstorm') . '</button></noscript>'
            . '</form></div>';
    }

    /** Guardado desde la barra del panel (formulario con nonce). */
    public function admin_post_lang(){
        if (!current_user_can(rankstorm_cap_view())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_lang');
        self::save_user_lang(isset($_POST['rankstorm_admin_lang']) ? sanitize_text_field(wp_unslash($_POST['rankstorm_admin_lang'])) : 'auto');
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm');
        wp_safe_redirect($ref); exit;
    }

    /** Guardado desde la caja del editor (AJAX con nonce). */
    public function ajax_set_lang(){
        check_ajax_referer('rankstorm_set_lang');
        if (!current_user_can(rankstorm_cap_view())) wp_send_json_error();
        self::save_user_lang(isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : 'auto');
        wp_send_json_success();
    }
}
new RankStorm_Admin();
