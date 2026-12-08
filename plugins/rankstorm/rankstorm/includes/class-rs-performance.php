<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm 2.7.1 — Módulo «Rendimiento SEO» (Core Web Vitals orientado a SEO).
 * Tres ayudas, cada una con su interruptor en RankStorm → Rendimiento SEO,
 * TODAS apagadas por defecto (una instalación nueva no cambia nada del frontal):
 *  - Precarga de la imagen principal (LCP): imprime <link rel="preload"
 *    as="image" fetchpriority="high"> con srcset/sizes reales de la imagen
 *    destacada en portada y posts. Se aparta si otro plugin (p. ej. Jetpack
 *    Boost) ya precarga esa misma imagen: nunca duplica precargas.
 *  - Prioridad única: deja UNA sola imagen con fetchpriority="high" por
 *    página (la principal) y baja las demás —logo incluido— a prioridad baja.
 *  - Dimensiones siempre: añade width/height donde falten en las imágenes
 *    servidas, contra el CLS.
 * Se aplica post-procesando el HTML servido (buffer en template_redirect),
 * sin tocar la base de datos ni el contenido guardado.
 */
class RankStorm_Performance {

    public static function enabled($key){
        $o = function_exists('rankstorm_options') ? rankstorm_options() : [];
        return !empty($o[$key]);
    }
    public static function any_enabled(){
        return self::enabled('perf_preload_lcp') || self::enabled('perf_unique_priority') || self::enabled('perf_dimensions');
    }

    public function __construct(){
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        add_action('template_redirect', [$this, 'start_buffer'], 0);
    }

    /** Nivel del buffer propio, para cerrarlo sin tocar buffers ajenos. */
    private $buffer_level = 0;

    public function start_buffer(){
        if (!self::any_enabled()) return;
        if (is_feed() || is_robots() || is_trackback()) return;
        ob_start([$this, 'process']);
        $this->buffer_level = ob_get_level();
        // Cierre explícito y emparejado del buffer: se vacía en shutdown,
        // dentro del mismo flujo lógico que lo abrió, sin dejar la pila
        // de buffers abierta a la espera de que otro la cierre.
        add_action('shutdown', [$this, 'end_buffer'], 0);
    }

    public function end_buffer(){
        if ($this->buffer_level > 0 && ob_get_level() === $this->buffer_level){
            ob_end_flush();
        }
        $this->buffer_level = 0;
    }

    /** ID del adjunto héroe: la destacada del contenido consultado. */
    private function hero_id(){
        $qo = get_queried_object_id();
        if (!$qo) return 0;
        $tid = get_post_thumbnail_id($qo);
        return $tid ? intval($tid) : 0;
    }

    public function process($html){
        if (!is_string($html) || stripos($html, '<html') === false) return $html;
        $hero = $this->hero_id();
        $hero_url = $hero ? (string) wp_get_attachment_url($hero) : '';
        // --- Precarga LCP ---
        if (self::enabled('perf_preload_lcp') && $hero && $hero_url !== ''){
            $already = false;
            if (preg_match_all('/<link\b[^>]*rel=["\']preload["\'][^>]*>/i', $html, $mm)){
                foreach ($mm[0] as $tag){ if (strpos($tag, basename($hero_url)) !== false){ $already = true; break; } }
            }
            // Filtro para integraciones/pruebas: otro sistema ya precarga esta imagen.
            $already = (bool) apply_filters('rankstorm_perf_already_preloaded', $already, $hero_url, $hero);
            if (!$already && stripos($html, '</head>') !== false){
                $srcset = (string) wp_get_attachment_image_srcset($hero, 'full');
                $sizes  = (string) wp_get_attachment_image_sizes($hero, 'full');
                $link = '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($hero_url) . '"'
                    . ($srcset !== '' ? ' imagesrcset="' . esc_attr($srcset) . '"' : '')
                    . ($sizes !== '' ? ' imagesizes="' . esc_attr($sizes) . '"' : '') . '>' . "\n";
                $html = preg_replace('/<\/head>/i', $link . '</head>', $html, 1);
            }
        }
        // --- Dimensiones siempre (CLS) ---
        if (self::enabled('perf_dimensions')){
            $html = preg_replace_callback('/<img\b[^>]*>/i', function($m){
                $tag = $m[0];
                if (preg_match('/\bwidth\s*=/i', $tag) && preg_match('/\bheight\s*=/i', $tag)) return $tag;
                if (!preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $sm)) return $tag;
                $id = attachment_url_to_postid($sm[1]);
                if (!$id) return $tag;
                $meta = wp_get_attachment_metadata($id);
                if (empty($meta['width']) || empty($meta['height'])) return $tag;
                $add = (!preg_match('/\bwidth\s*=/i', $tag) ? ' width="' . intval($meta['width']) . '"' : '')
                     . (!preg_match('/\bheight\s*=/i', $tag) ? ' height="' . intval($meta['height']) . '"' : '');
                return preg_replace('/<img\b/i', '<img' . $add, $tag, 1);
            }, $html);
        }
        // --- Prioridad única ---
        if (self::enabled('perf_unique_priority')){
            $kept = false;
            $html = preg_replace_callback('/<img\b[^>]*>/i', function($m) use (&$kept, $hero_url){
                $tag = $m[0];
                $is_hero = $hero_url !== '' && strpos($tag, basename($hero_url)) !== false;
                if (preg_match('/fetchpriority\s*=\s*["\']high["\']/i', $tag)){
                    if ($is_hero && !$kept){ $kept = true; return $tag; }
                    return preg_replace('/fetchpriority\s*=\s*["\']high["\']/i', 'fetchpriority="low"', $tag);
                }
                return $tag;
            }, $html);
        }
        return $html;
    }
}
new RankStorm_Performance();
