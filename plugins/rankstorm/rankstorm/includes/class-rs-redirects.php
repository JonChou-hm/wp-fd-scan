<?php
if (!defined('ABSPATH')) exit;
// 1.19.0: coincidencia normalizada. La versión anterior comparaba el texto guardado
// contra REQUEST_URI completo (con query string y tal cual se tecleó), así que las
// redirecciones fallaban en silencio por una barra final, una codificación o una
// cadena de consulta. Ahora se comparan rutas normalizadas en ambos lados.
add_action('template_redirect', function(){
    $rows = get_option('rankstorm_redirects', []);
    if (!is_array($rows) || empty($rows)) return;
    $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $normalize = function($path){
        $p = wp_parse_url($path, PHP_URL_PATH);
        if ($p === null || $p === false) $p = $path;
        $p = urldecode($p);
        // Quita el prefijo de instalación (subdirectorio) para comparar rutas relativas al sitio
        $home_path = wp_parse_url(home_url('/'), PHP_URL_PATH);
        if ($home_path && $home_path !== '/' && strpos($p, $home_path) === 0) $p = '/' . substr($p, strlen($home_path));
        if ($p !== '/') $p = rtrim($p, '/');
        if ($p === '') $p = '/';
        if ($p[0] !== '/') $p = '/' . $p;
        return $p;
    };
    $current = $normalize($uri);
    $current_query = urldecode((string) wp_parse_url($uri, PHP_URL_QUERY));
    foreach ($rows as $r){
        $from = isset($r['from'])? trim($r['from']) : ''; $to = isset($r['to'])? $r['to'] : ''; $code = isset($r['code'])? intval($r['code']) : 301;
        if (!$from || !$to) continue;
        // Una regla CON cadena de consulta (p. ej. /?p=123) solo coincide con
        // esa URL exacta: la query forma parte de la coincidencia y nunca se
        // descarta, porque al descartarla la regla caería sobre la ruta sola
        // (la portada) y redirigiría peticiones que no le corresponden.
        $from_query = urldecode((string) wp_parse_url($from, PHP_URL_QUERY));
        if ($from_query !== ''){
            if ($normalize($from) === $current && $from_query === $current_query){
                if (!headers_sent()){ wp_redirect($to, $code); exit; }
            }
            continue;
        }
        if ($normalize($from) === $current){
            if (!headers_sent()){ wp_redirect($to, $code); exit; }
        }
    }
}, 1);
