<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Botones de compartir y analítica local de clics (Bloque A, nivel Gratis).
 *
 * Botones nativos: enlaces directos a las intenciones de compartir de cada red,
 * sin scripts externos ni rastreadores. El clic se cuenta con un ping en segundo
 * plano (sendBeacon/fetch con keepalive) a un endpoint propio que lo guarda en
 * una opción local (el patrón del plugin «Anuncio de la app»: series por día
 * con poda a 120 días). La URL de destino NUNCA se acepta del visitante: se
 * reconstruye en el servidor desde el ID del artículo, así el endpoint no
 * sirve de open-redirect.
 *
 * 2.6.15: los botones ya NO enlazan a la URL de conteo (/?rankstorm_share=...),
 * porque Google la descubría y la registraba como «Página con redirección»
 * (y sus variantes en 5xx/404/noindex) en Search Console. El conteo viaja
 * ahora por el ping y el enlace apunta directo a la red. El endpoint viejo
 * sigue respondiendo a enlaces ya compartidos, pero a los rastreadores les
 * devuelve 410 para que Google retire esas URLs en vez de registrar otra
 * redirección.
 *
 * Ajustes (grupo rankstorm_seo, formulario «share»): share_position y
 * share_default_utm ya existían como claves de texto; las redes visibles se
 * guardan como booleanos share_net_* (sin guardar = visibles todas).
 */
class RankStorm_Share {

    const OPTION_CLICKS = 'rankstorm_share_clicks';

    public function __construct(){
        add_filter('the_content', [$this, 'content_filter'], 30);
        add_action('init', [$this, 'endpoint']);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('admin_menu', [$this, 'menu'], 11);
        add_action('admin_post_rankstorm_share_reset', [$this, 'admin_post_reset']);
        add_action('admin_post_rankstorm_geekpost_dismiss', [$this, 'admin_post_dismiss']);
    }

    /* ---------------- Definiciones y ajustes ---------------- */

    public static function networks(){
        return [
            'x'         => ['label' => 'X',         'option' => 'share_net_x'],
            'facebook'  => ['label' => 'Facebook',  'option' => 'share_net_facebook'],
            'whatsapp'  => ['label' => 'WhatsApp',  'option' => 'share_net_whatsapp'],
            'telegram'  => ['label' => 'Telegram',  'option' => 'share_net_telegram'],
            'linkedin'  => ['label' => 'LinkedIn',  'option' => 'share_net_linkedin'],
            'pinterest' => ['label' => 'Pinterest', 'option' => 'share_net_pinterest'],
            'copy'      => ['label' => __('Copiar enlace', 'rankstorm'), 'option' => 'share_net_copy'],
        ];
    }

    public static function enabled_networks(){
        $opts = rankstorm_options();
        $out = [];
        foreach (self::networks() as $key => $net){
            if (!isset($opts[$net['option']]) || $opts[$net['option']]) $out[$key] = $net;
        }
        return $out;
    }

    public static function position(){
        $opts = rankstorm_options();
        $pos = isset($opts['share_position']) ? (string)$opts['share_position'] : '';
        if (!in_array($pos, ['before', 'after', 'both', 'none'], true)) $pos = 'after';
        return $pos;
    }

    public static function post_types(){
        return apply_filters('rankstorm_share_post_types', ['post']);
    }

    /* ---------------- URLs de compartir ---------------- */

    public static function shared_url($post){
        $url = get_permalink($post);
        if (!$url) return '';
        $opts = rankstorm_options();
        $utm = isset($opts['share_default_utm']) ? trim((string)$opts['share_default_utm']) : '';
        if ($utm !== ''){
            $params = [];
            wp_parse_str(ltrim($utm, '?'), $params);
            if ($params) $url = add_query_arg($params, $url);
        }
        return $url;
    }

    public static function intent_url($net, $post){
        $url   = self::shared_url($post);
        $title = get_the_title($post);
        switch ($net){
            case 'x':
                return add_query_arg(['url' => $url, 'text' => $title], 'https://twitter.com/intent/tweet');
            case 'facebook':
                return add_query_arg(['u' => $url], 'https://www.facebook.com/sharer/sharer.php');
            case 'whatsapp':
                return add_query_arg(['text' => $title . ' ' . $url], 'https://wa.me/');
            case 'telegram':
                return add_query_arg(['url' => $url, 'text' => $title], 'https://t.me/share/url');
            case 'linkedin':
                return add_query_arg(['url' => $url], 'https://www.linkedin.com/sharing/share-offsite/');
            case 'pinterest':
                $args = ['url' => $url, 'description' => $title];
                if (has_post_thumbnail($post)){
                    $img = get_the_post_thumbnail_url($post, 'large');
                    if ($img) $args['media'] = $img;
                }
                return add_query_arg($args, 'https://pinterest.com/pin/create/button/');
        }
        return $url;
    }

    public static function count_url($net, $post_id, $ping = false){
        $args = ['rankstorm_share' => $net, 'rankstorm_post' => $post_id];
        if ($ping) $args['rankstorm_ping'] = 1;
        return add_query_arg($args, home_url('/'));
    }

    /* ---------------- Render en el contenido ---------------- */

    public function assets(){
        if (!is_singular(self::post_types())) return;
        if (self::position() === 'none') return;
        $nets = self::enabled_networks();
        if (!$nets) return;
        wp_enqueue_style('rankstorm-share', RANKSTORM_URL . 'assets/css/share.css', [], RANKSTORM_VERSION);
        // 2.6.15: el JS hace el ping de conteo de TODOS los botones, no solo
        // del de copiar, así que se encola siempre que se muestren botones.
        wp_enqueue_script('rankstorm-share', RANKSTORM_URL . 'assets/js/share.js', [], RANKSTORM_VERSION, true);
    }

    public function content_filter($content){
        if (is_admin() || is_feed()) return $content;
        if (!is_singular(self::post_types())) return $content;
        if (!in_the_loop() || !is_main_query()) return $content;
        $pos = self::position();
        if ($pos === 'none') return $content;
        $post = get_post();
        if (!$post || $post->post_status !== 'publish') return $content;
        $html = self::buttons_html($post);
        if ($html === '') return $content;
        if ($pos === 'before') return $html . $content;
        if ($pos === 'both')   return $html . $content . $html;
        return $content . $html;
    }

    public static function buttons_html($post){
        $nets = self::enabled_networks();
        if (!$nets) return '';
        $html = '<div class="rankstorm-share"><span class="rankstorm-share__label">' . esc_html__('Compartir:', 'rankstorm') . '</span>';
        foreach ($nets as $key => $net){
            if ($key === 'copy'){
                $html .= '<button type="button" class="rankstorm-share__btn rankstorm-share__btn--copy"'
                    . ' data-rankstorm-copy-url="' . esc_url(self::shared_url($post)) . '"'
                    . ' data-rankstorm-ping="' . esc_url(self::count_url('copy', $post->ID, true)) . '"'
                    . ' data-rankstorm-copied-label="' . esc_attr__('¡Enlace copiado!', 'rankstorm') . '">'
                    . esc_html($net['label']) . '</button>';
                continue;
            }
            // 2.6.15: enlace directo a la intención de la red; el conteo viaja
            // por el ping en segundo plano (data-rankstorm-ping) para que Google no
            // descubra ni registre la URL de conteo /?rankstorm_share=... como página.
            $html .= '<a class="rankstorm-share__btn rankstorm-share__btn--' . esc_attr($key) . '"'
                . ' href="' . esc_url(self::intent_url($key, $post)) . '"'
                . ' data-rankstorm-ping="' . esc_url(self::count_url($key, $post->ID, true)) . '"'
                . ' target="_blank" rel="noopener nofollow"'
                /* translators: %s: nombre de la red social. */
                . ' aria-label="' . esc_attr(sprintf(__('Compartir en %s', 'rankstorm'), $net['label'])) . '">'
                . esc_html($net['label']) . '</a>';
        }
        $html .= '</div>';
        // Crédito de la casa (2.2.0): SOLO con opt-in expreso del administrador
        // (ajuste «share_credit», apagado por defecto — regla de la casa para
        // las builds de WordPress.org, 22 nov 2026).
        $opts = rankstorm_options();
        if (!empty($opts['share_credit'])){
            $html .= '<p class="rankstorm-share__credit">'
                . esc_html__('Compartir con', 'rankstorm')
                . ' <a href="https://tecnologiageek.com/plugins/" target="_blank" rel="noopener">RankStorm</a>'
                . ' · Tecnologia Geek</p>';
        }
        return $html;
    }

    /* ---------------- Endpoint de conteo ---------------- */

    private static function is_bot(){
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        return (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|headless/i', $ua);
    }

    public function endpoint(){
        if (is_admin() || !isset($_GET['rankstorm_share'])) return;
        $net     = isset($_GET['rankstorm_share']) ? sanitize_key($_GET['rankstorm_share']) : '';
        $post_id = isset($_GET['rankstorm_post']) ? intval($_GET['rankstorm_post']) : 0;
        $ping    = !empty($_GET['rankstorm_ping']);
        $post    = $post_id ? get_post($post_id) : null;
        $valid   = isset(self::networks()[$net]) && $post && $post->post_status === 'publish'
            && in_array($post->post_type, self::post_types(), true);
        if (!$valid){
            if ($ping){ status_header(204); exit; }
            wp_safe_redirect(home_url('/'));
            exit;
        }
        // 2.6.15: un rastreador que llega a la URL de conteo vieja recibe 410
        // (la URL es de seguimiento, no contenido) para que Google la retire
        // en vez de registrar otra redirección. El conteo humano no cambia.
        if (self::is_bot()){
            status_header(410);
            header('X-Robots-Tag: noindex, nofollow');
            exit;
        }
        self::count($net, $post_id);
        if ($ping || $net === 'copy'){ status_header(204); exit; }
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        wp_redirect(self::intent_url($net, $post), 302);
        exit;
    }

    /* ---------------- Datos de clics (opción local) ---------------- */

    private static function empty_series(){ return ['total' => 0, 'dias' => []]; }

    private static function normalize_series($s){
        if (!is_array($s) || !isset($s['total']) || !isset($s['dias']) || !is_array($s['dias'])) return self::empty_series();
        $s['total'] = intval($s['total']);
        foreach ($s['dias'] as $d => $n) $s['dias'][$d] = intval($n);
        return $s;
    }

    public static function get_data(){
        $raw  = get_option(self::OPTION_CLICKS, false);
        $data = ['redes' => [], 'posts' => []];
        if (!is_array($raw)) return $data;
        $nets = self::networks();
        if (isset($raw['redes']) && is_array($raw['redes'])){
            foreach ($raw['redes'] as $net => $s){
                if (isset($nets[$net])) $data['redes'][$net] = self::normalize_series($s);
            }
        }
        if (isset($raw['posts']) && is_array($raw['posts'])){
            foreach ($raw['posts'] as $pid => $p){
                if (!is_array($p)) continue;
                $entry = ['total' => isset($p['total']) ? intval($p['total']) : 0, 'redes' => [], 'dias' => []];
                if (isset($p['redes']) && is_array($p['redes'])){
                    foreach ($p['redes'] as $net => $n){ if (isset($nets[$net])) $entry['redes'][$net] = intval($n); }
                }
                if (isset($p['dias']) && is_array($p['dias'])){
                    foreach ($p['dias'] as $d => $n) $entry['dias'][$d] = intval($n);
                }
                $data['posts'][intval($pid)] = $entry;
            }
        }
        return $data;
    }

    private static function prune(&$data){
        $limit = wp_date('Y-m-d', current_time('timestamp') - 120 * DAY_IN_SECONDS);
        foreach ($data['redes'] as &$s){
            foreach (array_keys($s['dias']) as $d){ if ($d < $limit) unset($s['dias'][$d]); }
        }
        unset($s);
        foreach ($data['posts'] as &$p){
            foreach (array_keys($p['dias']) as $d){ if ($d < $limit) unset($p['dias'][$d]); }
        }
        unset($p);
    }

    public static function count($net, $post_id){
        $data  = self::get_data();
        $today = current_time('Y-m-d');
        if (!isset($data['redes'][$net])) $data['redes'][$net] = self::empty_series();
        $data['redes'][$net]['total']++;
        $data['redes'][$net]['dias'][$today] = isset($data['redes'][$net]['dias'][$today]) ? $data['redes'][$net]['dias'][$today] + 1 : 1;
        if (!isset($data['posts'][$post_id])) $data['posts'][$post_id] = ['total' => 0, 'redes' => [], 'dias' => []];
        $data['posts'][$post_id]['total']++;
        $data['posts'][$post_id]['redes'][$net] = isset($data['posts'][$post_id]['redes'][$net]) ? $data['posts'][$post_id]['redes'][$net] + 1 : 1;
        $data['posts'][$post_id]['dias'][$today] = isset($data['posts'][$post_id]['dias'][$today]) ? $data['posts'][$post_id]['dias'][$today] + 1 : 1;
        self::prune($data);
        update_option(self::OPTION_CLICKS, $data, false);
    }

    /* ---------------- Estadísticas para el panel ---------------- */

    public static function sum_days($dias, $days){
        $total = 0;
        $now = current_time('timestamp');
        for ($i = 0; $i < $days; $i++){
            $d = wp_date('Y-m-d', $now - $i * DAY_IN_SECONDS);
            if (isset($dias[$d])) $total += intval($dias[$d]);
        }
        return $total;
    }

    public static function network_stats(){
        $data = self::get_data();
        $out  = [];
        foreach (self::networks() as $key => $net){
            $s = isset($data['redes'][$key]) ? $data['redes'][$key] : self::empty_series();
            $out[$key] = [
                'label' => $net['label'],
                'total' => $s['total'],
                'hoy'   => self::sum_days($s['dias'], 1),
                'd7'    => self::sum_days($s['dias'], 7),
                'd30'   => self::sum_days($s['dias'], 30),
            ];
        }
        return $out;
    }

    public static function totals(){
        $t = ['total' => 0, 'hoy' => 0, 'd7' => 0, 'd30' => 0];
        foreach (self::network_stats() as $s){
            $t['total'] += $s['total'];
            $t['hoy']   += $s['hoy'];
            $t['d7']    += $s['d7'];
            $t['d30']   += $s['d30'];
        }
        return $t;
    }

    public static function last_days($n = 14){
        $data = self::get_data();
        $out  = [];
        $now  = current_time('timestamp');
        for ($i = $n - 1; $i >= 0; $i--){
            $d = wp_date('Y-m-d', $now - $i * DAY_IN_SECONDS);
            $c = 0;
            foreach ($data['redes'] as $s){ if (isset($s['dias'][$d])) $c += intval($s['dias'][$d]); }
            $out[$d] = $c;
        }
        return $out;
    }

    public static function top_posts($n = 10){
        $data  = self::get_data();
        $posts = $data['posts'];
        uasort($posts, function($a, $b){ return $b['total'] <=> $a['total']; });
        return array_slice($posts, 0, $n, true);
    }

    /* ---------------- Panel: menú y acciones ---------------- */

    public function menu(){
        add_submenu_page('rankstorm', __('Compartir', 'rankstorm'), __('Compartir', 'rankstorm'), rankstorm_cap_manage(), 'rankstorm-share', [$this, 'page']);
    }

    public function page(){
        if (!current_user_can(rankstorm_cap_manage())) return;
        include RANKSTORM_DIR . 'views/settings-share.php';
    }

    public function admin_post_reset(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_share_reset');
        delete_option(self::OPTION_CLICKS);
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-share');
        wp_safe_redirect(add_query_arg('rankstorm_notice', 'share_reset', $ref));
        exit;
    }

    public function admin_post_dismiss(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_geekpost_dismiss');
        update_user_meta(get_current_user_id(), 'rankstorm_geekpost_dismissed', 1);
        $ref = wp_get_referer(); if (!$ref) $ref = admin_url('admin.php?page=rankstorm-share');
        wp_safe_redirect($ref);
        exit;
    }
}
new RankStorm_Share();
