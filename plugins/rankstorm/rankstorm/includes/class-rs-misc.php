<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Extras: contenido RSS, redirección de adjuntos, IndexNow y llms.txt.
 */

// --- RSS: texto antes/después de cada entrada del feed
add_filter('the_content_feed', function($content){
    $opts = rankstorm_options();
    $vars = function($s){
        return strtr($s, [
            '%%postlink%%' => '<a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a>',
            '%%sitename%%' => get_bloginfo('name'),
        ]);
    };
    $before = !empty($opts['rss_before']) ? $vars($opts['rss_before']) : '';
    $after  = !empty($opts['rss_after'])  ? $vars($opts['rss_after'])  : '';
    if ($before) $content = wpautop($before) . $content;
    if ($after)  $content = $content . wpautop($after);
    return $content;
});

// --- Adjuntos: llevar la página del adjunto al artículo padre o al archivo
add_action('template_redirect', function(){
    // Compatibilidad (2.2.0): Yoast/Rank Math ya redirigen adjuntos si así se configura.
    if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
    $opts = rankstorm_options();
    if (empty($opts['attachment_redirect'])) return;
    if (!is_attachment()) return;
    $att = get_queried_object();
    if (!$att) return;
    if (!empty($att->post_parent)){
        $dest = get_permalink($att->post_parent);
    } else {
        $dest = wp_get_attachment_url($att->ID);
    }
    if ($dest){ wp_redirect($dest, 301); exit; }
}, 1);

// --- IndexNow: avisa a Bing/Yandex al publicar (protocolo IndexNow)
add_action('transition_post_status', function($new, $old, $post){
    // Compatibilidad (2.2.0): con Yoast/Rank Math activo, el aviso IndexNow lo hace él.
    if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
    if ($new !== 'publish' || $old === 'publish') return;
    if (!in_array($post->post_type, ['post','page'], true)) return;
    $opts = rankstorm_options();
    if (empty($opts['indexnow_enabled']) || empty($opts['indexnow_key'])) return;
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    $payload = [
        'host' => $host,
        'key'  => $opts['indexnow_key'],
        'keyLocation' => home_url('/' . $opts['indexnow_key'] . '.txt'),
        'urlList' => [ get_permalink($post) ],
    ];
    wp_remote_post('https://api.indexnow.org/indexnow', [
        'timeout' => 8, 'blocking' => false,
        'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
        'body' => wp_json_encode($payload),
    ]);
}, 10, 3);

// --- IndexNow: archivo de clave (/{clave}.txt) para validar la propiedad.
// Espejo de la regla de llms.txt: sin esta ruta, IndexNow no puede verificar
// la clave del sitio y los avisos (automáticos y el ping manual) no se aceptan.
add_action('init', function(){
    $opts = rankstorm_options();
    if (!empty($opts['indexnow_key'])){
        add_rewrite_rule(preg_quote($opts['indexnow_key'], '/') . '\.txt$', 'index.php?rankstorm_indexnow_key=1', 'top');
    }
    add_rewrite_tag('%rankstorm_indexnow_key%', '([0-9]+)');
});
// Prioridad 1 (como la redirección de adjuntos): si corre después de
// redirect_canonical, WordPress añade la barra final a la URL y responde
// 301 en vez del archivo, y la validación de IndexNow puede fallar.
add_action('template_redirect', function(){
    if (!get_query_var('rankstorm_indexnow_key')) return;
    $opts = rankstorm_options();
    if (empty($opts['indexnow_key'])) return;
    header('Content-Type: text/plain; charset=utf-8');
    echo $opts['indexnow_key']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Endpoint text/plain de IndexNow: el contenido ES la clave del sitio, sin HTML.
    exit;
}, 1);

// --- Crédito en el pie del sitio (2.3.0): «Optimizado por RankStorm» con
// enlace a la página de plugins de la casa. En la Full lleva interruptor
// (activado por defecto); en la Gratis es obligatorio y no se apaga.
// 2.6.7: el crédito es una nota de marca, no una salida SEO, así que se
// imprime siempre, aunque Yoast/Rank Math gobierne el SEO del sitio. La
// supresión de compatibilidad sigue aplicando al resto de salidas.
add_action('wp_footer', function(){
    echo '<p class="rankstorm-footer-credit" style="text-align:center;font-size:12px;opacity:.75;margin:12px 0">' . esc_html__('Optimizado por', 'rankstorm') . ' <a href="https://tecnologiageek.com/plugins/" target="_blank" rel="noopener">RankStorm</a></p>' . "\n";
});

// --- llms.txt: resumen del sitio para modelos de lenguaje (ruta /llms.txt)
add_action('init', function(){
    add_rewrite_rule('llms\.txt$', 'index.php?rankstorm_llms=1', 'top');
    add_rewrite_tag('%rankstorm_llms%', '([0-9]+)');
});
add_action('template_redirect', function(){
    if (!get_query_var('rankstorm_llms')) return;
    $opts = rankstorm_options();
    if (isset($opts['llms_enabled']) && !$opts['llms_enabled']) return;
    // 2.7.0 (panel GEO): el mapa se arma desde los tipos de contenido y
    // las taxonomías que el dueño marca como compatibles, con caché que
    // se regenera al publicar o al cambiar los ajustes.
    $cached = get_transient('rankstorm_llms_cache');
    if (is_string($cached) && $cached !== ''){
        header('Content-Type: text/plain; charset=utf-8');
        echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Endpoint text/plain (llms.txt): contenido en texto plano generado por el plugin.
        exit;
    }
    $types = (isset($opts['llms_post_types']) && is_array($opts['llms_post_types']) && $opts['llms_post_types']) ? $opts['llms_post_types'] : ['page', 'post'];
    $taxes = (isset($opts['llms_taxonomies']) && is_array($opts['llms_taxonomies'])) ? $opts['llms_taxonomies'] : ['category'];
    $with_desc = !empty($opts['llms_include_desc']);
    $out = '# ' . get_bloginfo('name') . "\n\n";
    $out .= '> ' . wp_strip_all_tags(get_bloginfo('description')) . "\n\n";
    $out .= __('Sitio:', 'rankstorm') . ' ' . home_url('/') . "\n\n";
    foreach ($types as $type){
        $obj = get_post_type_object($type);
        if (!$obj) continue;
        $items = get_posts(['post_type' => $type, 'numberposts' => 60, 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC']);
        if (!$items) continue;
        $out .= '## ' . $obj->labels->name . "\n";
        foreach ($items as $p){
            $out .= '- [' . get_the_title($p) . '](' . get_permalink($p) . ')';
            if ($with_desc){
                $d = trim((string) get_post_meta($p->ID, '_rankstorm_desc', true)) ?: wp_trim_words(wp_strip_all_tags($p->post_content), 24, '');
                if ($d) $out .= ': ' . $d;
            }
            $out .= "\n";
        }
        $out .= "\n";
    }
    foreach ($taxes as $tax){
        $tobj = get_taxonomy($tax);
        if (!$tobj) continue;
        $terms = get_terms(['taxonomy' => $tax, 'hide_empty' => true, 'number' => 60]);
        if (is_wp_error($terms) || !$terms) continue;
        $out .= '## ' . $tobj->labels->name . "\n";
        foreach ($terms as $t){
            $link = get_term_link($t);
            if (!is_wp_error($link)) $out .= '- [' . $t->name . '](' . $link . ")\n";
        }
        $out .= "\n";
    }
    set_transient('rankstorm_llms_cache', $out, DAY_IN_SECONDS);
    header('Content-Type: text/plain; charset=utf-8');
    echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Endpoint text/plain (llms.txt): contenido en texto plano generado por el plugin.
    exit;
});
// La caché del llms.txt se invalida al publicar/editar contenido o al
// guardar los ajustes del plugin.
add_action('save_post', function(){ delete_transient('rankstorm_llms_cache'); });
add_action('deleted_post', function(){ delete_transient('rankstorm_llms_cache'); });
add_action('update_option_rankstorm_options', function(){ delete_transient('rankstorm_llms_cache'); });
