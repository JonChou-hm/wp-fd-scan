<?php
if (!defined('ABSPATH')) exit;

/* ---------- Barra de administración (2.6.11, estilo Yoast) ----------
 *
 * El menú «RankStorm» de la barra de administración, en paridad con la
 * versión Pro: semáforo del contenido en pantalla (solo desde la caché
 * _rankstorm_score/_rankstorm_light, nunca recalcula) y accesos a las pantallas de
 * la versión gratuita. Al FINAL del despliegue va la opción comercial
 * «⭐ RankStorm Pro Premium», que enlaza a la tienda en
 * tecnologiageek.com/plugins: es un enlace, no bloquea ni limita
 * ninguna función de esta versión.
 */
class RankStorm_Bar {

    /** Contenido singular en pantalla (editor o front-end), o 0. */
    public static function bar_current_post_id(){
        if (is_admin()){
            if (!empty($_GET['post'])){
                $id = intval(wp_unslash($_GET['post']));
                if ($id && get_post($id) && current_user_can('edit_post', $id)) return $id;
            }
            global $post;
            if (isset($post) && $post instanceof WP_Post) return intval($post->ID);
            return 0;
        }
        if (is_singular(['post', 'page', 'product'])) return intval(get_queried_object_id());
        return 0;
    }

    /** Estado del semáforo SOLO desde la caché (_rankstorm_score y _rankstorm_light). */
    public static function bar_score_state($post_id){
        $state = ['dot' => 'none', 'score' => null, 'kw' => ''];
        if (!$post_id) return $state;
        $state['kw'] = trim((string) get_post_meta($post_id, '_rankstorm_focus_kw', true));
        $score = get_post_meta($post_id, '_rankstorm_score', true);
        if ($score === '' || $score === false) return $state;
        $state['score'] = intval($score);
        if ($state['kw'] === '') return $state;
        $light = (string) get_post_meta($post_id, '_rankstorm_light', true);
        if (in_array($light, ['good', 'warn', 'bad'], true)) $state['dot'] = $light;
        return $state;
    }

    public static function admin_bar_node($wp_admin_bar){
        if (!current_user_can(rankstorm_cap_view())) return;
        $post_id = self::bar_current_post_id();
        $st = self::bar_score_state($post_id);
        $dot = '<span class="rankstorm-bar-dot rankstorm-bar-dot--' . esc_attr($st['dot']) . '"></span>';
        $wp_admin_bar->add_node([
            'id' => 'rankstorm',
            'title' => '<span class="ab-icon dashicons dashicons-chart-line"></span>RankStorm' . $dot,
            'href' => admin_url('admin.php?page=rankstorm'),
        ]);
        if ($post_id){
            $wp_admin_bar->add_node([
                'id' => 'rankstorm-kw',
                'parent' => 'rankstorm',
                /* translators: %s: la frase clave objetivo del contenido. */
                'title' => $st['kw'] !== '' ? sprintf(esc_html__('Frase clave objetivo: %s', 'rankstorm'), esc_html($st['kw'])) : esc_html__('Sin frase clave objetivo', 'rankstorm'),
                'href' => false,
            ]);
            if ($st['score'] !== null){
                $wp_admin_bar->add_node([
                    'id' => 'rankstorm-score',
                    'parent' => 'rankstorm',
                    /* translators: %d: puntuación SEO del contenido (de 0 a 100). */
                    'title' => $dot . ' ' . sprintf(esc_html__('Puntuación SEO: %d/100', 'rankstorm'), $st['score']),
                    'href' => false,
                ]);
            }
        }
        $sections = [
            ['rankstorm-dashboard', 'rankstorm', __('Panel', 'rankstorm')],
            ['rankstorm-seo-link', 'rankstorm-seo', __('SEO Meta', 'rankstorm')],
            ['rankstorm-gsc-link', 'rankstorm-gsc', __('Google Search Console', 'rankstorm')],
            ['rankstorm-tools-link', 'rankstorm-tools', __('Herramientas', 'rankstorm')],
        ];
        foreach ($sections as $s){
            $wp_admin_bar->add_node([
                'id' => $s[0],
                'parent' => 'rankstorm',
                'title' => esc_html($s[2]),
                'href' => admin_url('admin.php?page=' . $s[1]),
            ]);
        }
        if (is_admin() && $post_id){
            $edit = get_edit_post_link($post_id, 'raw');
            if ($edit){
                $wp_admin_bar->add_node([
                    'id' => 'rankstorm-metabox-link',
                    'parent' => 'rankstorm',
                    'title' => esc_html__('Ir a la caja de RankStorm', 'rankstorm'),
                    'href' => $edit . '#rankstorm_seo',
                ]);
            }
        }
        // Cierre del despliegue: la opción Premium (solo en la gratuita).
        $wp_admin_bar->add_node([
            'id' => 'rankstorm-pro-link',
            'parent' => 'rankstorm',
            'title' => esc_html__('⭐ RankStorm Pro Premium', 'rankstorm'),
            'href' => 'https://tecnologiageek.com/plugins/',
            'meta' => ['target' => '_blank', 'rel' => 'noopener'],
        ]);
    }

    /** CSS propio de la barra + dashicons en el front-end, solo si la barra se ve. */
    public static function bar_assets(){
        if (!is_admin_bar_showing() || !current_user_can(rankstorm_cap_view())) return;
        wp_enqueue_style('dashicons');
        wp_enqueue_style('rankstorm-admin-bar', RANKSTORM_URL . 'assets/css/admin-bar.css', ['dashicons'], RANKSTORM_VERSION);
    }
}
add_action('admin_bar_menu', ['RankStorm_Bar', 'admin_bar_node'], 90);
add_action('admin_enqueue_scripts', ['RankStorm_Bar', 'bar_assets']);
add_action('wp_enqueue_scripts', ['RankStorm_Bar', 'bar_assets']);
