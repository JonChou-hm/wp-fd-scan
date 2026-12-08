<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Registro de errores 404 (para detectar enlaces rotos y crear redirecciones).
 * Se guarda agregado por ruta en la opción rankstorm_404_log (máx. 200 rutas).
 */
add_action('template_redirect', function(){
    if (!is_404()) return;
    $opts = rankstorm_options();
    if (isset($opts['log_404']) && !$opts['log_404']) return;
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    if ($ua === '') return; // sin agente: casi siempre ruido
    $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $path = wp_parse_url($uri, PHP_URL_PATH);
    if (!$path) return;
    // Con enlaces permanentes simples la identidad está en la query (?p=99999): se conserva.
    $query = wp_parse_url($uri, PHP_URL_QUERY);
    if ($query) $path .= '?' . $query;
    $log = get_option('rankstorm_404_log', []);
    if (!is_array($log)) $log = [];
    if (!isset($log[$path])) $log[$path] = ['hits' => 0, 'first' => '', 'last' => '', 'ref' => ''];
    $log[$path]['hits']++;
    $now = current_time('mysql');
    if (!$log[$path]['first']) $log[$path]['first'] = $now;
    $log[$path]['last'] = $now;
    $ref = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
    if ($ref) $log[$path]['ref'] = $ref;
    if (count($log) > 200){
        uasort($log, function($a, $b){ return strcmp($b['last'], $a['last']); });
        $log = array_slice($log, 0, 200, true);
    }
    update_option('rankstorm_404_log', $log, false);
}, 99);
