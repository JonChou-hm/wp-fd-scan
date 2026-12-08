<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Compatibilidad con Yoast SEO y Rank Math (directriz del dueño,
 * 24 nov 2026 — OBLIGATORIA).
 *
 * RankStorm es el plugin SEO insignia de la casa y su estándar de potencia es
 * Yoast SEO, pero NUNCA debe pelear con él ni con Rank Math: si cualquiera de
 * los dos está activo, RankStorm detecta su presencia y CEDE toda la salida
 * que solape en el front-end — sin errores fatales ni avisos de PHP — para no
 * imprimir doble título, doble meta descripción, doble Open Graph/Twitter,
 * doble schema ni sitemaps en conflicto:
 *
 *   - RankStorm_Meta: no imprime metas/OG/Twitter/schema, no filtra el
 *     <title>, no retira el canonical del núcleo ni redirige archivos de autor.
 *   - RankStorm_Sitemaps: no sirve su sitemap, no desactiva el sitemap del
 *     núcleo y no añade líneas a robots.txt.
 *   - Extras (class-rs-misc): no redirige adjuntos ni envía pings IndexNow.
 *
 * Lo que NO solapa sigue funcionando con normalidad: botones de compartir y
 * su analítica de clics, registro de 404, redirecciones simples, enlaces
 * internos, análisis de contenido en el editor, editor masivo y el importador
 * desde Yoast / Rank Math / AIOSEO.
 *
 * Si no hay ningún competidor activo, RankStorm es el motor SEO completo.
 *
 * La detección se resuelve de forma perezosa (en el momento en que cada hook
 * se ejecuta, cuando todos los plugins ya están cargados) y se cachea en la
 * petición. Se comprueba por constantes/clases del propio plugin y, en el
 * admin, también por is_plugin_active().
 */
class RankStorm_Compat {

    /** @var null|false|string  null = sin resolver, false = ninguno, 'yoast'|'rankmath' */
    private static $competitor = null;
    private static $resolved = false;

    /** Devuelve 'yoast', 'rankmath' o null si no hay competidor activo. */
    public static function competitor(){
        if (self::$resolved) return self::$competitor;
        self::$resolved = true;
        self::$competitor = null;

        // Yoast SEO (gratis o Premium).
        if (defined('WPSEO_VERSION')
            || class_exists('WPSEO_Frontend', false)
            || class_exists('WPSEO_Options', false)
            || class_exists('YoastSEO', false)){
            self::$competitor = 'yoast';
            return self::$competitor;
        }
        // Rank Math (gratis o PRO).
        if (defined('RANK_MATH_VERSION')
            || defined('RANK_MATH_FILE')
            || class_exists('RankMath', false)
            || class_exists('RankMathSEO', false)){
            self::$competitor = 'rankmath';
            return self::$competitor;
        }
        // Squirrly SEO (lo usa EnMinutos): mismas señales, cede igual.
        if (defined('SQ_VERSION')
            || class_exists('SQ_Models_Qss', false)
            || class_exists('SQ_Classes_Helpers_Tools', false)){
            self::$competitor = 'squirrly';
            return self::$competitor;
        }
        // Respaldo en el admin: lista de plugins activos.
        if (function_exists('is_plugin_active')){
            foreach (['wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php'] as $p){
                if (is_plugin_active($p)){ self::$competitor = 'yoast'; return self::$competitor; }
            }
            foreach (['seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php'] as $p){
                if (is_plugin_active($p)){ self::$competitor = 'rankmath'; return self::$competitor; }
            }
            foreach (['squirrly-seo/squirrly.php'] as $p){
                if (is_plugin_active($p)){ self::$competitor = 'squirrly'; return self::$competitor; }
            }
        }
        return null;
    }

    /** ¿Debe RankStorm ceder su salida SEO en el front-end? */
    public static function suppressed(){
        return self::competitor() !== null;
    }

    /** Nombre visible del competidor detectado. */
    public static function competitor_name(){
        $c = self::competitor();
        if ($c === 'yoast') return 'Yoast SEO';
        if ($c === 'rankmath') return 'Rank Math';
        if ($c === 'squirrly') return 'Squirrly SEO';
        return '';
    }

    public function __construct(){
        add_action('admin_notices', [$this, 'notice']);
    }

    /**
     * Aviso claro en el panel: solo en pantallas de RankStorm y en la lista
     * de plugins, para quien puede ver el panel.
     */
    public function notice(){
        if (!self::suppressed()) return;
        if (!current_user_can(rankstorm_cap_view())) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen) return;
        $on_rankstorm = (strpos((string) $screen->id, 'rankstorm') !== false);
        if (!$on_rankstorm && $screen->id !== 'plugins') return;
        echo '<div class="notice notice-warning"><p><strong>RankStorm:</strong> '
            . esc_html(sprintf(
                /* translators: %s: nombre del plugin SEO detectado (Yoast SEO o Rank Math). */
                __('%s está activo: RankStorm no duplica su salida (título, meta descripción, Open Graph/Twitter, schema y sitemaps están en pausa). El resto de módulos — compartir, analítica de clics, 404, redirecciones, enlaces internos y el importador — sigue funcionando.', 'rankstorm'),
                self::competitor_name()
            ))
            . '</p></div>';
    }
}
new RankStorm_Compat();
