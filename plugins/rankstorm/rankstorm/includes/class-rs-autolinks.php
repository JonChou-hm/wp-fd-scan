<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Enlaces internos automáticos (reglas globales frase → URL).
 * Se aplica al mostrar el contenido (the_content), nunca reescribe la base de datos.
 * Seguro: no enlaza dentro de enlaces, titulares, código ni etiquetas; respeta un
 * máximo por regla y artículo, evita autoenlaces y se puede desactivar por artículo
 * con el meta _rankstorm_disable_autolinks. El modo manual sigue en el metabox de cada post.
 */
class RankStorm_Autolinks {

    public function __construct(){
        add_filter('the_content', [$this, 'apply'], 20);
    }

    private function rules(){
        $rows = get_option('rankstorm_autolinks', []);
        if (!is_array($rows)) return [];
        $out = [];
        foreach ($rows as $r){
            if (!is_array($r)) continue;
            $phrase = isset($r['phrase']) ? trim((string) $r['phrase']) : '';
            $url    = isset($r['url']) ? trim((string) $r['url']) : '';
            $max    = isset($r['max']) ? intval($r['max']) : 1;
            if ($phrase !== '' && $url !== '') $out[] = ['phrase' => $phrase, 'url' => $url, 'max' => max(1, min(5, $max))];
        }
        return $out;
    }

    /** Tope GLOBAL de auto-enlaces por post (2.7.1): lo elige el dueño en el panel (1 o 2; por defecto 2). */
    public static function per_post_cap(){
        $v = intval(get_option('rankstorm_autolinks_per_post', 2));
        return ($v === 1) ? 1 : 2;
    }

    public function apply($content){
        if (is_admin() || is_feed() || !is_singular(['post', 'page'])) return $content;
        global $post;
        if (!$post) return $content;
        // Solo el contenido principal de la página: el objeto consultado. (En temas de
        // bloques in_the_loop() no es fiable, por eso no se usa como puerta.)
        $qo = get_queried_object_id();
        if ($qo && intval($post->ID) !== intval($qo)) return $content;
        if (get_post_meta($post->ID, '_rankstorm_disable_autolinks', true) === '1') return $content;
        $rules = $this->rules();
        if (!$rules) return $content;
        // Clave de comparación ruta+query: con permalinks simples (?p=12) todas las
        // entradas comparten la ruta '/', así que la query forma parte de la identidad.
        $key = function($u){
            $p = wp_parse_url($u);
            $path = isset($p['path']) ? rtrim($p['path'], '/') : '';
            return $path . (isset($p['query']) ? '?' . $p['query'] : '');
        };
        $current_key = $key(get_permalink($post));

        // 2.7.1: tope global por post y destino nunca repetido en el mismo post.
        $cap = self::per_post_cap();
        $total = 0; $used = [];
        foreach ($rules as $rule){
            if ($total >= $cap) break;
            $rk = $key($rule['url']);
            if ($rk === $current_key) continue; // sin autoenlaces
            if (isset($used[$rk])) continue; // mismo destino ya enlazado en este post
            $count = 0;
            // Un destino se enlaza UNA sola vez por post: el tope efectivo de
            // la regla es 1 cuando su URL aún no se ha usado en este artículo.
            $content = $this->link_in_text_nodes($content, $rule, $count, min($cap - $total, 1));
            if ($count > 0){ $used[$rk] = true; $total += $count; }
        }
        return $content;
    }

    private function link_in_text_nodes($html, $rule, &$count, $global_left = PHP_INT_MAX){
        $max = min($rule['max'], $global_left);
        // Segmentos protegidos: enlaces completos y bloques donde no se debe enlazar.
        $protected = '/(<a\b[^>]*>.*?<\/a>|<h[1-6]\b[^>]*>.*?<\/h[1-6]>|<code\b[^>]*>.*?<\/code>|<pre\b[^>]*>.*?<\/pre>|<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>)/is';
        $segments = preg_split($protected, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($segments === false) return $html;
        foreach ($segments as $i => $seg){
            if ($i % 2 === 1) continue; // protegido
            if ($count >= $max) break;
            // Dentro del segmento, solo nodos de texto (fuera de etiquetas).
            $parts = preg_split('/(<[^>]+>)/', $seg, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($parts === false) continue;
            foreach ($parts as $j => $part){
                if ($j % 2 === 1) continue; // etiqueta
                if ($count >= $max) break;
                if ($part === '' || mb_stripos($part, $rule['phrase']) === false) continue;
                $pattern = '/(?<![\p{L}\p{N}_])(' . preg_quote($rule['phrase'], '/') . ')(?![\p{L}\p{N}_])/iu';
                $parts[$j] = preg_replace_callback($pattern, function($m) use ($rule, &$count, $max){
                    if ($count >= $max) return $m[0];
                    $count++;
                    return '<a href="' . esc_url($rule['url']) . '">' . $m[0] . '</a>';
                }, $part);
            }
            $segments[$i] = implode('', $parts);
        }
        return implode('', $segments);
    }
}
new RankStorm_Autolinks();
