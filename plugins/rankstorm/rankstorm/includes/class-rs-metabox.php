<?php
if (!defined('ABSPATH')) exit;

class RankStorm_Metabox {
    private static $slug_guard = false;
    public function __construct(){
        add_action('add_meta_boxes', [$this,'add_meta_boxes']);
        add_action('save_post', [$this,'save_post'], 10, 2);
        // 2.6.0: análisis SEO en vivo mientras se edita.
        add_action('wp_ajax_rankstorm_live_analysis', [$this,'live_analysis']);
        // 2.6.7: sugerencias de enlaces internos (buscar y escanear).
        add_action('wp_ajax_rankstorm_link_search', [$this,'link_search']);
        add_action('wp_ajax_rankstorm_link_suggest', [$this,'link_suggest']);
    }
    public function add_meta_boxes(){
        $types = ['post','page'];
        foreach ($types as $pt){
            add_meta_box('rankstorm_seo', __('RankStorm SEO', 'rankstorm'), [$this,'render_box'], $pt, 'normal', 'high');
        }
    }

    /**
     * Análisis SEO en vivo (AJAX, 2.6.0): recalcula la nota y las
     * comprobaciones con los valores del editor sin guardar.
     */
    public function live_analysis(){
        check_ajax_referer('rankstorm_live', 'nonce');
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso para editar este contenido.', 'rankstorm')], 403);
        $post = get_post($post_id);
        if (!$post) wp_send_json_error(['msg' => __('Contenido no encontrado.', 'rankstorm')], 404);
        $post = clone $post;
        if (isset($_POST['content'])) $post->post_content = wp_unslash($_POST['content']);
        if (isset($_POST['slug'])) $post->post_name = sanitize_title(wp_unslash($_POST['slug']));
        $overrides = [
            'title'       => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            'desc'        => isset($_POST['desc']) ? sanitize_textarea_field(wp_unslash($_POST['desc'])) : '',
            'focus_kw'    => isset($_POST['kw']) ? sanitize_text_field(wp_unslash($_POST['kw'])) : '',
            'cornerstone' => !empty($_POST['cornerstone']) ? '1' : '0',
            'has_thumb'   => !empty($_POST['has_thumb']),
            'slug'        => $post->post_name,
            'post_title'  => isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : get_the_title($post_id),
        ];
        wp_send_json_success(RankStorm_Analysis::analyze($post, $overrides));
    }

    /**
     * Buscador de posts del sitio (2.6.7): alimenta el campo «URL interna»
     * del asistente de enlaces con contenidos publicados reales.
     */
    public function link_search(){
        check_ajax_referer('rankstorm_links', 'nonce');
        if (!current_user_can('edit_posts')) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        $exclude = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (mb_strlen($q) < 2) wp_send_json_success(['items' => []]);
        $query = new WP_Query(['post_type' => ['post','page'], 's' => $q, 'post_status' => 'publish', 'posts_per_page' => 8, 'post__not_in' => $exclude ? [$exclude] : []]);
        $items = [];
        while ($query->have_posts()){ $query->the_post();
            $items[] = ['id' => get_the_ID(), 'title' => get_the_title(), 'url' => get_permalink(), 'kw' => (string) get_post_meta(get_the_ID(), '_rankstorm_focus_kw', true)];
        }
        wp_reset_postdata();
        wp_send_json_success(['items' => $items]);
    }

    /**
     * Sugerencias desde el texto (2.6.7): cruza el contenido del post con
     * los títulos y las palabras clave de otros contenidos publicados y
     * devuelve hasta 5 frases que ya aparecen en el texto, listas para
     * enlazar a su contenido. Sin IA: coincidencia literal con límites de
     * palabra. No sugiere destinos ya enlazados ni el propio post, y el
     * texto buscable excluye lo que ya va dentro de un enlace.
     */
    public function link_suggest(){
        check_ajax_referer('rankstorm_links', 'nonce');
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if ($post_id && !current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        if (!$post_id && !current_user_can('edit_posts')) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        $html = isset($_POST['content']) ? (string) wp_unslash($_POST['content']) : '';
        if ($html === '' && $post_id){ $p = get_post($post_id); if ($p) $html = (string) $p->post_content; }
        if (trim(wp_strip_all_tags($html)) === '') wp_send_json_success(['items' => []]);
        $linked = [];
        if (preg_match_all('#<a\b[^>]*href=["\']([^"\']+)#i', $html, $mm)){
            foreach ($mm[1] as $u) $linked[rtrim(html_entity_decode($u, ENT_QUOTES), '/')] = true;
        }
        $plain = wp_strip_all_tags(preg_replace('#<a\b[^>]*>.*?</a>#is', ' ', $html));
        $query = new WP_Query(['post_type' => ['post','page'], 'post_status' => 'publish', 'posts_per_page' => 150, 'post__not_in' => $post_id ? [$post_id] : [], 'orderby' => 'modified', 'order' => 'DESC']);
        $found = [];
        while ($query->have_posts()){ $query->the_post();
            $cid = get_the_ID();
            $url = get_permalink();
            if (!$url || isset($linked[rtrim($url, '/')])) continue;
            $phrases = [];
            $kw = trim((string) get_post_meta($cid, '_rankstorm_focus_kw', true));
            if (mb_strlen($kw) >= 3) $phrases[] = [$kw, 2];
            $title = trim(get_the_title());
            if (mb_strlen($title) >= 3 && mb_strlen($title) <= 70) $phrases[] = [$title, 1];
            foreach ($phrases as $ph){
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($ph[0], '/') . '(?![\p{L}\p{N}])/iu', $plain, $m)){
                    $found[] = ['phrase' => $m[0], 'id' => $cid, 'title' => $title, 'url' => $url, 'score' => $ph[1] * 1000 + mb_strlen($ph[0])];
                    break; // una frase por destino: la mejor (la keyword va primero)
                }
            }
        }
        wp_reset_postdata();
        usort($found, function($a, $b){ return $b['score'] <=> $a['score']; });
        $items = [];
        $seen = [];
        foreach ($found as $f){
            $k = mb_strtolower($f['phrase']);
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            unset($f['score']);
            $items[] = $f;
            if (count($items) >= 5) break;
        }
        wp_send_json_success(['items' => $items]);
    }

    /** Una comprobación: punto de color + texto + sugerencia (si no está en verde). */
    private function check_item($c){
        $dot = '<span class="rankstorm-dot rankstorm-dot--' . esc_attr($c['status']) . '"></span>';
        $tip = (!empty($c['tip'])) ? '<span class="rankstorm-tip">' . esc_html($c['tip']) . '</span>' : '';
        return '<li>' . $dot . '<span class="rankstorm-check-text">' . esc_html($c['text']) . '</span>' . $tip . '</li>';
    }
    private function checks_html($checks, $group){
        $out = '';
        foreach ($checks as $c){ if (($c['group'] ?? 'seo') === $group) $out .= $this->check_item($c); }
        return $out;
    }

    public function render_box($post){
        wp_nonce_field('rankstorm_seo_save','rankstorm_seo_nonce');
        $g = function($k) use ($post){ return get_post_meta($post->ID, '_rankstorm_'.$k, true); };
        $t = $g('title'); $d = $g('desc'); $kw = $g('focus_kw');
        $ogt = $g('og_title'); $ogd = $g('og_desc'); $ogi = $g('og_image');
        $canon = $g('canonical');
        $robots_arr = array_filter(array_map('trim', preg_split('/[,\s]+/', (string) $g('robots'))));
        $corner = $g('cornerstone');
        $analysis = ($post->ID && $post->post_status !== 'auto-draft') ? RankStorm_Analysis::analyze($post) : null;
        $light_color = ['good'=>'#16a34a','warn'=>'#f59e0b','bad'=>'#dc2626','na'=>'#94a3b8'];
        $face = ['good'=>'🙂','warn'=>'😐','bad'=>'😟'];
        $light_label = ['good'=>__('Bien', 'rankstorm'),'warn'=>__('A mejorar', 'rankstorm'),'bad'=>__('Necesita arreglos', 'rankstorm')];
        $light = $analysis ? $analysis['light'] : 'bad';

        // 2.6.0 — Social que jala del panel principal: los campos se ven ya
        // llenos con título, descripción e imagen destacada. Si el editor no
        // los toca, al guardar quedan vacíos y el front-end usa el jalado.
        $thumb_url = $post->ID ? get_the_post_thumbnail_url($post->ID, 'large') : false;
        $ogt_eff = $ogt !== '' ? $ogt : ($t !== '' ? $t : get_the_title($post));
        $ogd_eff = $ogd !== '' ? $ogd : $d;
        $ogi_eff = $ogi !== '' ? $ogi : ($thumb_url ?: '');
        $ogt_auto = ($ogt === ''); $ogd_auto = ($ogd === ''); $ogi_auto = ($ogi === '');

        // 2.6.0 — Pestaña Noticias: ¿entra este post en el sitemap de noticias?
        $opts = get_option('rankstorm_options', []);
        $news_on = !isset($opts['news_sitemap']) || !empty($opts['news_sitemap']);
        $news_fresh = $post->post_date && (time() - strtotime($post->post_date)) < 2 * DAY_IN_SECONDS;
        $news_checks = [
            ['status' => $news_on ? 'good' : 'bad', 'text' => $news_on ? __('El sitemap de noticias está activado.', 'rankstorm') : __('El sitemap de noticias está desactivado (Ajustes → Sitemaps).', 'rankstorm'), 'tip' => $news_on ? '' : __('Activa el sitemap de noticias en RankStorm → Sitemaps.', 'rankstorm')],
            ['status' => $news_fresh ? 'good' : 'warn', 'text' => $news_fresh ? __('Publicado en las últimas 48 horas.', 'rankstorm') : __('Publicado hace más de 48 horas: Google News solo toma artículos recientes.', 'rankstorm'), 'tip' => ''],
            ['status' => $t !== '' ? 'good' : 'warn', 'text' => $t !== '' ? __('Tiene título SEO.', 'rankstorm') : __('Falta el título SEO.', 'rankstorm'), 'tip' => ''],
            ['status' => $d !== '' ? 'good' : 'warn', 'text' => $d !== '' ? __('Tiene meta descripción.', 'rankstorm') : __('Falta la meta descripción.', 'rankstorm'), 'tip' => ''],
            ['status' => $thumb_url ? 'good' : 'bad', 'text' => $thumb_url ? __('Tiene imagen destacada.', 'rankstorm') : __('Falta la imagen destacada.', 'rankstorm'), 'tip' => $thumb_url ? '' : __('Sube la imagen destacada para entrar en el sitemap de noticias.', 'rankstorm')],
        ];

        // 2.6.0 — Pestaña Vídeo: mismo detector que el VideoObject del schema.
        $content_raw = (string) $post->post_content;
        $video_url = ''; $video_kind = '';
        if (preg_match('~youtube\.com/embed/([A-Za-z0-9_-]{6,})~', $content_raw, $vm)) { $video_url = 'https://www.youtube.com/watch?v=' . $vm[1]; $video_kind = 'YouTube'; }
        elseif (preg_match('~youtu\.be/([A-Za-z0-9_-]{6,})~', $content_raw, $vm)) { $video_url = 'https://www.youtube.com/watch?v=' . $vm[1]; $video_kind = 'YouTube'; }
        elseif (preg_match('~player\.vimeo\.com/video/(\d+)~', $content_raw, $vm)) { $video_url = 'https://vimeo.com/' . $vm[1]; $video_kind = 'Vimeo'; }
        elseif (preg_match('/<video[^>]+src=["\']([^"\']+)["\']/i', $content_raw, $vm)) { $video_url = $vm[1]; $video_kind = __('Archivo de video', 'rankstorm'); }
        ?>
        <div class="rankstorm-box rankstorm-box--v26" data-post-id="<?php echo intval($post->ID); ?>">
          <div class="rankstorm-brand"><span class="rankstorm-brand-bolt">⚡</span> RankStorm <span class="rankstorm-brand-sub"><?php esc_html_e('SEO del contenido', 'rankstorm'); ?></span><?php if (class_exists('RankStorm_Admin')) echo RankStorm_Admin::lang_switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url). ?></div>

          <div class="rankstorm-tabs" role="tablist">
            <button type="button" class="rankstorm-tab is-active" data-rankstorm-tab="seo"><span class="rankstorm-face" id="rankstorm-face" style="color:<?php echo $analysis ? esc_attr($light_color[$light]) : '#94a3b8'; ?>"><?php echo $analysis ? esc_html($face[$light]) : '○'; ?></span> <?php esc_html_e('SEO', 'rankstorm'); ?> <span class="rankstorm-tab-score" id="rankstorm-tab-score"><?php echo $analysis ? intval($analysis['score']) . '/100' : ''; ?></span></button>
            <button type="button" class="rankstorm-tab" data-rankstorm-tab="read"><span aria-hidden="true">📖</span> <?php esc_html_e('Legibilidad', 'rankstorm'); ?></button>
            <button type="button" class="rankstorm-tab" data-rankstorm-tab="schema"><span aria-hidden="true">🧩</span> <?php esc_html_e('Esquema', 'rankstorm'); ?></button>
            <button type="button" class="rankstorm-tab" data-rankstorm-tab="social"><span aria-hidden="true">🔗</span> <?php esc_html_e('Social', 'rankstorm'); ?></button>
            <button type="button" class="rankstorm-tab" data-rankstorm-tab="news"><span aria-hidden="true">📰</span> <?php esc_html_e('Noticias', 'rankstorm'); ?></button>
            <button type="button" class="rankstorm-tab" data-rankstorm-tab="video"><span aria-hidden="true">🎬</span> <?php esc_html_e('Vídeo', 'rankstorm'); ?></button>
          </div>

          <div class="rankstorm-pane is-active" data-rankstorm-pane="seo">
            <div class="field">
              <label><?php esc_html_e('Frase clave objetivo', 'rankstorm'); ?></label>
              <input type="text" class="widefat" name="rankstorm_focus_kw" id="rankstorm-focus-kw" value="<?php echo esc_attr($kw); ?>" placeholder="<?php esc_attr_e('ej. plugin SEO WordPress', 'rankstorm'); ?>">
              <p class="desc"><?php esc_html_e('La frase que quieres posicionar. El análisis la busca en el título, la introducción, los subtítulos y el slug.', 'rankstorm'); ?></p>
            </div>
            <div class="field">
              <label><?php esc_html_e('Título SEO', 'rankstorm'); ?> <span class="counter" data-rankstorm-counter>0</span></label>
              <input type="text" class="widefat" name="rankstorm_title" value="<?php echo esc_attr($t); ?>" data-rankstorm-count data-max="60" placeholder="<?php echo esc_attr(get_the_title($post)); ?>">
              <p class="rankstorm-alert" data-rankstorm-alert><?php esc_html_e('Te pasaste de 60 caracteres: el título se corta en Google. Acórtalo, pero puedes publicar así.', 'rankstorm'); ?></p>
              <p class="desc"><?php esc_html_e('El título que se ve en Google. Máximo recomendado: 60 caracteres (ideal entre 30 y 60), con la palabra clave principal si encaja.', 'rankstorm'); ?></p>
            </div>
            <div class="field">
              <label><?php esc_html_e('Meta Descripción', 'rankstorm'); ?> <span class="counter" data-rankstorm-counter>0</span></label>
              <textarea class="widefat" name="rankstorm_desc" rows="3" data-rankstorm-count data-max="160"><?php echo esc_textarea($d); ?></textarea>
              <p class="rankstorm-alert" data-rankstorm-alert><?php esc_html_e('Te pasaste de 160 caracteres: la descripción se corta en Google. Acórtala, pero puedes publicar así.', 'rankstorm'); ?></p>
              <p class="desc"><?php esc_html_e('El texto bajo el título en Google. Máximo recomendado: 160 caracteres (ideal entre 120 y 160), que invite al clic e incluya la palabra clave.', 'rankstorm'); ?></p>
            </div>
            <div class="field">
              <label><?php esc_html_e('Slug (la URL)', 'rankstorm'); ?></label>
              <input type="text" class="widefat" name="rankstorm_slug" id="rankstorm-slug" value="<?php echo esc_attr($post->post_name); ?>" placeholder="<?php esc_attr_e('ej. plugin-seo-wordpress', 'rankstorm'); ?>">
              <p class="desc"><?php esc_html_e('La parte final de la dirección. En minúsculas y con guiones, e incluye la palabra clave principal. Si cambias el slug de un contenido ya publicado, RankStorm crea solo la redirección 301 a la nueva dirección.', 'rankstorm'); ?></p>
            </div>
            <div class="rankstorm-serp">
              <div class="rankstorm-serp-text">
                <div class="rankstorm-serp-title" id="rankstorm-serp-title"><?php echo esc_html($t ?: get_the_title($post)); ?></div>
                <div class="rankstorm-serp-url"><?php echo esc_html(get_permalink($post)); ?></div>
                <div class="rankstorm-serp-desc" id="rankstorm-serp-desc"><?php echo esc_html($d ?: wp_strip_all_tags(get_the_excerpt($post))); ?></div>
                <p class="rankstorm-serp-note" id="rankstorm-serp-nophoto" <?php if ($thumb_url) echo 'hidden'; ?>><?php esc_html_e('Sube una imagen destacada y aparecerá en esta vista previa.', 'rankstorm'); ?></p>
              </div>
              <div class="rankstorm-serp-media" id="rankstorm-serp-media" <?php if (!$thumb_url) echo 'hidden'; ?>><img id="rankstorm-serp-img" src="<?php echo esc_url($thumb_url ?: ''); ?>" alt=""></div>
            </div>

            <details class="rankstorm-acc" open>
              <summary><?php esc_html_e('Análisis SEO', 'rankstorm'); ?></summary>
              <div class="rankstorm-indicator" id="rankstorm-indicator">
                <div class="rankstorm-ind-head">
                  <span class="rankstorm-ind-score" id="rankstorm-ind-score"><?php echo $analysis ? intval($analysis['score']) . '%' : ''; ?></span>
                  <div class="rankstorm-ind-bar"><span id="rankstorm-ind-bar" style="width:<?php echo $analysis ? intval($analysis['score']) : 0; ?>%;background:<?php echo $analysis ? esc_attr($light_color[$light]) : '#94a3b8'; ?>"></span></div>
                  <span class="rankstorm-ind-label" id="rankstorm-ind-label"><?php echo $analysis ? esc_html($light_label[$light]) : ''; ?></span>
                </div>
                <ul class="rankstorm-checks" id="rankstorm-checks-seo">
                  <?php if ($analysis) echo $this->checks_html($analysis['checks'], 'seo'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url). ?>
                </ul>
                <p class="rankstorm-analysis-note"><?php esc_html_e('La nota se calcula en vivo mientras escribes, sin guardar; al guardar, el cálculo del servidor la confirma.', 'rankstorm'); ?></p>
              </div>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Añadir frase clave relacionada', 'rankstorm'); ?></summary>
              <div class="field">
                <label><?php esc_html_e('Keywords adicionales (hasta 4 más)', 'rankstorm'); ?></label>
                <?php for ($i = 2; $i <= 5; $i++): ?>
                <?php /* translators: %d: número de la keyword adicional. */ ?>
                <input type="text" class="widefat" style="margin-bottom:4px" name="rankstorm_kw<?php echo intval($i); ?>" value="<?php echo esc_attr($g('kw'.$i)); ?>" placeholder="<?php printf(esc_attr__('keyword %d', 'rankstorm'), intval($i)); ?>">
                <?php endfor; ?>
                <p class="desc"><?php esc_html_e('La principal recibe el análisis completo; las adicionales se comprueban en título, introducción y subtítulos.', 'rankstorm'); ?></p>
              </div>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Rastrear el rendimiento SEO', 'rankstorm'); ?></summary>
              <p class="desc"><?php esc_html_e('Las visitas, los clics de Google y la velocidad de esta página se ven en el Panel de resultados, sin salir del escritorio.', 'rankstorm'); ?></p>
              <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-panel')); ?>"><?php esc_html_e('Abrir el Panel de resultados', 'rankstorm'); ?></a></p>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Bloques de contenido', 'rankstorm'); ?></summary>
              <div class="field">
                <label><?php esc_html_e('Preguntas frecuentes (schema FAQ)', 'rankstorm'); ?></label>
                <textarea class="widefat" name="rankstorm_faq" rows="4" placeholder="<?php esc_attr_e('¿Pregunta frecuente? | Respuesta breve y directa', 'rankstorm'); ?>"><?php echo esc_textarea($g('faq')); ?></textarea>
                <p class="desc"><?php esc_html_e('Una por línea, con el formato Pregunta | Respuesta. Se publican como schema FAQPage en el mismo grafo.', 'rankstorm'); ?></p>
              </div>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Sugerencias de enlaces internos', 'rankstorm'); ?></summary>
              <div class="rankstorm-linkbox">
                <strong><?php esc_html_e('Asistente de enlace interno', 'rankstorm'); ?></strong> <span class="rankstorm-pill">BETA</span>
                <div class="field">
                  <label><?php esc_html_e('URL interna', 'rankstorm'); ?></label>
                  <input type="url" class="widefat" name="rankstorm_link_url" value="<?php echo esc_attr($g('link_url')); ?>" placeholder="<?php echo esc_attr(home_url('/')); ?>">
                </div>
                <div class="field">
                  <label><?php esc_html_e('Palabra/Frase a enlazar', 'rankstorm'); ?></label>
                  <input type="text" class="widefat" name="rankstorm_link_anchor" value="<?php echo esc_attr($g('link_anchor')); ?>" placeholder="<?php esc_attr_e('texto exacto a enlazar', 'rankstorm'); ?>">
                </div>
                <label class="rankstorm-check"><input type="checkbox" name="rankstorm_link_all" value="1" <?php checked($g('link_all'), '1'); ?>> <?php echo wp_kses_post(__('Enlazar <em>todas</em> las coincidencias (si no, solo la primera)', 'rankstorm')); ?></label>
                <div class="field">
                  <label><?php esc_html_e('Buscar un post del sitio', 'rankstorm'); ?></label>
                  <input type="text" class="widefat" id="rankstorm-link-search" placeholder="<?php esc_attr_e('Escribe parte del título…', 'rankstorm'); ?>" autocomplete="off">
                  <div class="rankstorm-link-results" id="rankstorm-link-search-results" style="margin-top:6px"></div>
                  <p class="desc"><?php esc_html_e('Al elegir un resultado se rellena la URL interna y, si la frase está vacía, su palabra clave o su título.', 'rankstorm'); ?></p>
                </div>
                <p><button type="button" class="button button-primary" id="rankstorm-link-generate"><?php esc_html_e('Generar enlace', 'rankstorm'); ?></button></p>
                <p class="desc"><?php esc_html_e('«Generar enlace» inserta el enlace en tu texto sobre la primera aparición libre de la frase, sin tocar los enlaces que ya tengas ni duplicar el destino.', 'rankstorm'); ?></p>
                <hr>
                <strong><?php esc_html_e('Sugerencias desde tu texto', 'rankstorm'); ?></strong>
                <p class="desc"><?php esc_html_e('RankStorm lee tu contenido y lo cruza con los títulos y las palabras clave de tus otros contenidos publicados, sin IA. Te propone las frases que ya aparecen en tu texto y el contenido al que enlazar.', 'rankstorm'); ?></p>
                <p><button type="button" class="button" id="rankstorm-link-scan">🔍 <?php esc_html_e('Buscar sugerencias en mi texto', 'rankstorm'); ?></button></p>
                <div class="rankstorm-link-results" id="rankstorm-link-suggest-results" style="margin-top:6px"></div>
                <div class="rankstorm-ai-notice" id="rankstorm-link-notice" role="status" hidden></div>
                <details>
                  <summary><?php esc_html_e('Sugerencias internas relacionadas', 'rankstorm'); ?></summary>
                  <div style="margin-top:8px">
                    <?php
                      $query = null;
                      if ($kw){
                        $query = new WP_Query(['post_type'=>['post','page'],'s'=>$kw,'post__not_in'=>[$post->ID],'posts_per_page'=>8,'post_status'=>'publish']);
                      }
                      if ($query && $query->have_posts()): echo '<ul style="margin:0 0 0 18px">';
                        while ($query->have_posts()): $query->the_post();
                          echo '<li><a href="'. esc_url(get_permalink()) .'" target="_blank">'. esc_html(get_the_title()) .'</a> — ';
                          echo '<a href="#" class="rankstorm-use-link" data-url="'. esc_url(get_permalink()) .'" data-anchor="'. esc_attr(get_the_title()) .'">' . esc_html__('[Usar]', 'rankstorm') . '</a></li>';
                        endwhile; wp_reset_postdata();
                        echo '</ul>';
                      else:
                        echo '<p class="desc">' . esc_html__('Guarda la keyword objetivo y actualiza para ver sugerencias.', 'rankstorm') . '</p>';
                      endif;
                    ?>
                  </div>
                </details>
              </div>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Contenido esencial', 'rankstorm'); ?></summary>
              <div class="field">
                <label class="rankstorm-check"><input type="checkbox" name="rankstorm_cornerstone" value="1" <?php checked($corner, '1'); ?>> <?php esc_html_e('Contenido pilar (cornerstone): el más importante de su tema', 'rankstorm'); ?></label>
                <p class="desc"><?php esc_html_e('El contenido pilar se mide con más exigencia: mínimo 900 palabras.', 'rankstorm'); ?></p>
              </div>
            </details>

            <details class="rankstorm-acc">
              <summary><?php esc_html_e('Avanzado', 'rankstorm'); ?></summary>
              <div class="field">
                <label><?php esc_html_e('URL canónica (opcional)', 'rankstorm'); ?></label>
                <input type="url" class="widefat" name="rankstorm_canonical" value="<?php echo esc_attr($canon); ?>" placeholder="<?php esc_attr_e('Vacío = la URL del artículo', 'rankstorm'); ?>">
              </div>
              <div class="field">
                <label><?php esc_html_e('Robots', 'rankstorm'); ?></label><br/>
                <label class="rankstorm-check"><input type="checkbox" name="rankstorm_robots_noindex" value="1" <?php checked(in_array('noindex', $robots_arr, true)); ?>> <?php esc_html_e('noindex (no mostrar en buscadores)', 'rankstorm'); ?></label>
                <label class="rankstorm-check"><input type="checkbox" name="rankstorm_robots_nofollow" value="1" <?php checked(in_array('nofollow', $robots_arr, true)); ?>> <?php esc_html_e('nofollow (no seguir sus enlaces)', 'rankstorm'); ?></label>
              </div>
              <div class="field">
                <label><?php esc_html_e('Enlaces internos automáticos', 'rankstorm'); ?></label><br/>
                <label class="rankstorm-check"><input type="checkbox" name="rankstorm_disable_autolinks" value="1" <?php checked($g('disable_autolinks'), '1'); ?>> <?php esc_html_e('Desactivar las reglas globales de auto-enlace en este contenido', 'rankstorm'); ?></label>
              </div>
              <div class="field">
                <label><?php esc_html_e('Video del sitemap de video (opcional)', 'rankstorm'); ?></label>
                <input type="text" class="widefat" name="rankstorm_video_title" value="<?php echo esc_attr($g('video_title')); ?>" placeholder="<?php esc_attr_e('Título del video: vacío = el que se extrae del embed', 'rankstorm'); ?>">
                <textarea class="widefat" rows="2" name="rankstorm_video_desc" placeholder="<?php esc_attr_e('Descripción del video: vacía = la meta descripción o el extracto', 'rankstorm'); ?>"><?php echo esc_textarea($g('video_desc')); ?></textarea>
                <input type="number" class="small-text" name="rankstorm_video_duration" min="0" step="1" value="<?php echo esc_attr($g('video_duration')); ?>"> <?php esc_html_e('Duración en segundos (0 = automática si el embed la da)', 'rankstorm'); ?>
                <p class="desc"><?php esc_html_e('Estos campos mandan sobre los datos que el sitemap de video extrae solo de YouTube, Vimeo o la biblioteca.', 'rankstorm'); ?></p>
              </div>
            </details>
          </div>

          <div class="rankstorm-pane" data-rankstorm-pane="read">
            <ul class="rankstorm-checks" id="rankstorm-checks-read">
              <?php if ($analysis) echo $this->checks_html($analysis['checks'], 'read'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url). ?>
            </ul>
            <?php /* translators: %1$d: número de palabras. %2$d: minutos estimados de lectura. */ ?>
            <p class="rankstorm-analysis-note" id="rankstorm-read-note"><?php if ($analysis) printf(esc_html__('%1$d palabras · ~%2$d min de lectura · Legibilidad Fernández Huerta', 'rankstorm'), intval($analysis['words']), intval($analysis['reading_time'])); ?></p>
          </div>

          <div class="rankstorm-pane" data-rankstorm-pane="schema">
            <div class="field">
              <label><?php esc_html_e('Schema adicional', 'rankstorm'); ?></label>
              <select name="rankstorm_schema_type" class="widefat">
                <?php $st = $g('schema_type'); foreach (['' => __('Ninguno', 'rankstorm'), 'event' => __('Evento', 'rankstorm'), 'recipe' => __('Receta', 'rankstorm'), 'job' => __('Empleo (JobPosting)', 'rankstorm')] as $v => $lbl): ?>
                <option value="<?php echo esc_attr($v); ?>" <?php selected($st, $v); ?>><?php echo esc_html($lbl); ?></option>
                <?php endforeach; ?>
              </select>
              <textarea class="widefat" name="rankstorm_schema_data" rows="4" style="margin-top:6px" placeholder="<?php esc_attr_e("inicio: 2026-12-01T19:00\nlugar: Santo Domingo", 'rankstorm'); ?>"><?php echo esc_textarea($g('schema_data')); ?></textarea>
              <p class="desc"><?php esc_html_e('Datos del schema, una línea por dato con el formato clave: valor. Evento: inicio, fin, lugar. Receta: preparacion, coccion, porciones, ingredientes (separados por comas). Empleo: empresa, lugar, jornada, salario, vence. El video se detecta solo si el contenido lleva uno.', 'rankstorm'); ?></p>
            </div>
            <p class="desc"><?php esc_html_e('El schema principal del artículo (Article, Organization, BreadcrumbList y FAQ) se genera solo desde los datos de esta caja.', 'rankstorm'); ?></p>
          </div>

          <div class="rankstorm-pane" data-rankstorm-pane="social">
            <p class="rankstorm-pane-intro"><?php esc_html_e('Los campos ya vienen llenos con el título, la descripción y la imagen destacada del artículo. Si cambias uno a mano, manda tu valor; si no lo tocas, se publica lo del panel principal.', 'rankstorm'); ?></p>
            <div class="field">
              <label><?php esc_html_e('Título para redes (Open Graph / Twitter)', 'rankstorm'); ?></label>
              <input type="text" class="widefat" name="rankstorm_og_title" id="rankstorm-og-title" value="<?php echo esc_attr($ogt_eff); ?>" data-rankstorm-auto="<?php echo $ogt_auto ? '1' : '0'; ?>">
              <input type="hidden" name="rankstorm_og_title_auto" id="rankstorm-og-title-auto" value="<?php echo $ogt_auto ? '1' : '0'; ?>">
            </div>
            <div class="field">
              <label><?php esc_html_e('Descripción para redes', 'rankstorm'); ?></label>
              <textarea class="widefat" name="rankstorm_og_desc" id="rankstorm-og-desc" rows="3" data-rankstorm-auto="<?php echo $ogd_auto ? '1' : '0'; ?>"><?php echo esc_textarea($ogd_eff); ?></textarea>
              <input type="hidden" name="rankstorm_og_desc_auto" id="rankstorm-og-desc-auto" value="<?php echo $ogd_auto ? '1' : '0'; ?>">
            </div>
            <div class="field">
              <label><?php esc_html_e('Imagen para redes (URL)', 'rankstorm'); ?></label>
              <input type="url" class="widefat" name="rankstorm_og_image" id="rankstorm-og-image" value="<?php echo esc_attr($ogi_eff); ?>" placeholder="https://.../imagen-1200x630.jpg" data-rankstorm-auto="<?php echo $ogi_auto ? '1' : '0'; ?>">
              <input type="hidden" name="rankstorm_og_image_auto" id="rankstorm-og-image-auto" value="<?php echo $ogi_auto ? '1' : '0'; ?>">
              <p class="desc"><?php esc_html_e('Ideal: 1200×630 px. Sustituye a la imagen destacada solo en las tarjetas sociales.', 'rankstorm'); ?></p>
            </div>
            <div class="rankstorm-social-card">
              <div class="rankstorm-social-media" id="rankstorm-social-media" <?php if (!$ogi_eff) echo 'hidden'; ?>><img id="rankstorm-social-img" src="<?php echo esc_url($ogi_eff); ?>" alt=""></div>
              <div class="rankstorm-social-body">
                <div class="rankstorm-social-title" id="rankstorm-social-title"><?php echo esc_html($ogt_eff); ?></div>
                <div class="rankstorm-social-desc" id="rankstorm-social-desc"><?php echo esc_html($ogd_eff); ?></div>
                <div class="rankstorm-social-url"><?php echo esc_html(get_permalink($post)); ?></div>
              </div>
            </div>
          </div>

          <div class="rankstorm-pane" data-rankstorm-pane="news">
            <p class="rankstorm-pane-intro"><?php esc_html_e('Google News solo toma artículos de los últimos 2 días con título, descripción e imagen destacada.', 'rankstorm'); ?></p>
            <ul class="rankstorm-checks">
              <?php foreach ($news_checks as $c) echo $this->check_item($c); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url). ?>
            </ul>
            <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-sitemaps')); ?>"><?php esc_html_e('Ajustes del sitemap de noticias', 'rankstorm'); ?></a></p>
          </div>

          <div class="rankstorm-pane" data-rankstorm-pane="video">
            <?php if ($video_url): ?>
            <ul class="rankstorm-checks">
              <?php /* translators: %s: tipo de video detectado (p. ej. YouTube o Vimeo). */ ?>
              <?php echo $this->check_item(['status'=>'good','text'=>sprintf(__('Video detectado (%s).', 'rankstorm'), $video_kind),'tip'=>'']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url). ?>
            </ul>
            <p class="desc"><a href="<?php echo esc_url($video_url); ?>" target="_blank"><?php echo esc_html($video_url); ?></a></p>
            <p class="desc"><?php esc_html_e('Se publicará como VideoObject en el schema del artículo.', 'rankstorm'); ?></p>
            <?php else: ?>
            <p class="desc"><?php esc_html_e('Este contenido no lleva video. Si añades un video de YouTube, Vimeo o un archivo de video, RankStorm lo publicará como VideoObject en el schema, sin tocar nada más.', 'rankstorm'); ?></p>
            <?php endif; ?>
          </div>
        </div>
        <?php
    }
    public function save_post($post_id, $post){
        if (!isset($_POST['rankstorm_seo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rankstorm_seo_nonce'])),'rankstorm_seo_save')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!in_array($post->post_type, ['post','page','product'], true)) return;
        if (!current_user_can('edit_post',$post_id)) return;
        // Slug editable (2.3.0): se aplica con wp_update_post para que el
        // gancho post_updated cree solo el 301 si el contenido está publicado.
        // La guarda evita la recursión del propio guardado.
        if (isset($_POST['rankstorm_slug']) && empty(self::$slug_guard)){
            $new_slug = sanitize_title(wp_unslash($_POST['rankstorm_slug']));
            if ($new_slug !== '' && $new_slug !== $post->post_name){
                $unique = wp_unique_post_slug($new_slug, $post_id, $post->post_status, $post->post_type, $post->post_parent);
                self::$slug_guard = true;
                wp_update_post(['ID' => $post_id, 'post_name' => $unique]);
                self::$slug_guard = false;
            }
        }
        $title = isset($_POST['rankstorm_title']) ? sanitize_text_field($_POST['rankstorm_title']) : '';
        $desc  = isset($_POST['rankstorm_desc']) ? sanitize_textarea_field($_POST['rankstorm_desc']) : '';
        $kw    = isset($_POST['rankstorm_focus_kw']) ? sanitize_text_field($_POST['rankstorm_focus_kw']) : '';
        update_post_meta($post_id, '_rankstorm_title', $title);
        update_post_meta($post_id, '_rankstorm_desc', $desc);
        update_post_meta($post_id, '_rankstorm_focus_kw', $kw);
        for ($i = 2; $i <= 5; $i++){
            update_post_meta($post_id, '_rankstorm_kw'.$i, isset($_POST['rankstorm_kw'.$i]) ? sanitize_text_field($_POST['rankstorm_kw'.$i]) : '');
        }
        update_post_meta($post_id, '_rankstorm_faq', isset($_POST['rankstorm_faq']) ? sanitize_textarea_field($_POST['rankstorm_faq']) : '');
        $schema_type = isset($_POST['rankstorm_schema_type']) ? sanitize_key($_POST['rankstorm_schema_type']) : '';
        if (!in_array($schema_type, ['', 'event', 'recipe', 'job'], true)) $schema_type = '';
        update_post_meta($post_id, '_rankstorm_schema_type', $schema_type);
        update_post_meta($post_id, '_rankstorm_schema_data', isset($_POST['rankstorm_schema_data']) ? sanitize_textarea_field($_POST['rankstorm_schema_data']) : '');
        update_post_meta($post_id, '_rankstorm_cornerstone', !empty($_POST['rankstorm_cornerstone']) ? '1' : '0');
        // Social (2.6.0): si el campo sigue en automático, se guarda vacío y
        // el front-end usa el título, la descripción y la imagen del panel
        // principal. Si el editor lo cambió a mano, manda su valor.
        $ogt_auto = !empty($_POST['rankstorm_og_title_auto']);
        $ogd_auto = !empty($_POST['rankstorm_og_desc_auto']);
        $ogi_auto = !empty($_POST['rankstorm_og_image_auto']);
        update_post_meta($post_id, '_rankstorm_og_title', $ogt_auto ? '' : (isset($_POST['rankstorm_og_title']) ? sanitize_text_field($_POST['rankstorm_og_title']) : ''));
        update_post_meta($post_id, '_rankstorm_og_desc', $ogd_auto ? '' : (isset($_POST['rankstorm_og_desc']) ? sanitize_textarea_field($_POST['rankstorm_og_desc']) : ''));
        update_post_meta($post_id, '_rankstorm_og_image', $ogi_auto ? '' : (isset($_POST['rankstorm_og_image']) ? esc_url_raw($_POST['rankstorm_og_image']) : ''));
        // Avanzado
        update_post_meta($post_id, '_rankstorm_canonical', isset($_POST['rankstorm_canonical']) ? esc_url_raw($_POST['rankstorm_canonical']) : '');
        // Video (2.7.0): campos manuales del sitemap de video.
        update_post_meta($post_id, '_rankstorm_video_title', isset($_POST['rankstorm_video_title']) ? sanitize_text_field($_POST['rankstorm_video_title']) : '');
        update_post_meta($post_id, '_rankstorm_video_desc', isset($_POST['rankstorm_video_desc']) ? sanitize_textarea_field($_POST['rankstorm_video_desc']) : '');
        update_post_meta($post_id, '_rankstorm_video_duration', isset($_POST['rankstorm_video_duration']) ? intval($_POST['rankstorm_video_duration']) : 0);
        $robots_sel = [];
        if (!empty($_POST['rankstorm_robots_noindex'])) $robots_sel[] = 'noindex';
        if (!empty($_POST['rankstorm_robots_nofollow'])) $robots_sel[] = 'nofollow';
        update_post_meta($post_id, '_rankstorm_robots', implode(',', $robots_sel));
        update_post_meta($post_id, '_rankstorm_disable_autolinks', !empty($_POST['rankstorm_disable_autolinks']) ? '1' : '0');

        // Asistente de enlace interno
        $url = isset($_POST['rankstorm_link_url']) ? esc_url_raw($_POST['rankstorm_link_url']) : '';
        $anchor = isset($_POST['rankstorm_link_anchor']) ? wp_kses_post($_POST['rankstorm_link_anchor']) : '';
        $all = !empty($_POST['rankstorm_link_all']) ? '1' : '0';
        update_post_meta($post_id, '_rankstorm_link_url', $url);
        update_post_meta($post_id, '_rankstorm_link_anchor', $anchor);
        update_post_meta($post_id, '_rankstorm_link_all', $all);

        if ($url && $anchor){
            $content = $post->post_content;
            // Enlazado seguro: solo texto fuera de enlaces y fuera de etiquetas; idempotente.
            $pattern = '/(' . preg_quote($anchor, '/') . ')/u';
            $link_html = '<a href="'. esc_url($url) .'">$1</a>';
            $done = false;
            $segments = preg_split('/(<a\b[^>]*>.*?<\/a>)/is', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($segments as $si => $seg){
                if ($si % 2 === 1) continue;
                if ($done && $all!=='1') break;
                $parts = preg_split('/(<[^>]+>)/', $seg, -1, PREG_SPLIT_DELIM_CAPTURE);
                foreach ($parts as $pi => $part){
                    if ($pi % 2 === 1) continue;
                    if ($done && $all!=='1') break;
                    if ($all==='1') $parts[$pi] = preg_replace($pattern, $link_html, $part);
                    else {
                        $rep = preg_replace($pattern, $link_html, $part, 1, $cnt);
                        if ($cnt){ $parts[$pi] = $rep; $done = true; }
                    }
                }
                $segments[$si] = implode('', $parts);
            }
            $new = implode('', $segments);
            if (is_string($new) && $new!==$content){
                remove_action('save_post', [$this,'save_post'], 10);
                wp_update_post(['ID'=>$post_id, 'post_content'=>$new]);
                add_action('save_post', [$this,'save_post'], 10, 2);
            }
        }
    }
}
new RankStorm_Metabox();
