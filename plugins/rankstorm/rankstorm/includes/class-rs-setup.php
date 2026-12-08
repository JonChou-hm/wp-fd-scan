<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Asistente de configuración inicial (2.6.9).
 * Al activar el plugin por primera vez se marca la bandera
 * «rankstorm_setup_wizard» como pendiente y la siguiente visita al wp-admin
 * redirige UNA sola vez a la pantalla de bienvenida, que enlaza a las
 * pantallas de ajustes que ya existen (sin duplicar formularios):
 * 1) datos de la empresa (Schema), 2) conectar Google y 3) la IA.
 * Cada paso se marca completado solo cuando ese ajuste ya tiene datos.
 * Si todos los pasos tienen datos, el asistente se cierra solo; el
 * botón «Saltar configuración» lo cierra para siempre. Cerrado o
 * completado, no vuelve a salir.
 */
class RankStorm_Setup {

    const OPT = 'rankstorm_setup_wizard';

    public static function status(){
        $s = get_option(self::OPT, '');
        return in_array($s, ['pending', 'done'], true) ? $s : '';
    }

    /** Activation hook: solo la primera vez (la bandera no existe). */
    public static function activate(){
        if (get_option(self::OPT, false) === false){
            update_option(self::OPT, 'pending', false);
            set_transient('rankstorm_setup_redirect', 1, MINUTE_IN_SECONDS);
        }
    }

    /** Los tres pasos, con su estado calculado desde los datos reales. */
    public static function steps(){
        $o = rankstorm_options();
        $org_done = !empty($o['org_name_es']) || !empty($o['org_name_en']) || !empty($o['org_legal_name']);
        $google_pro = !class_exists('RankStorm_Google');
        $google_done = !$google_pro && RankStorm_Google::connected();
        $ai_pro = !class_exists('RankStorm_AI');
        $ai_done = !$ai_pro && !empty(RankStorm_AI::chain($o));
        return [
            [
                'title' => __('Datos de tu empresa para el schema', 'rankstorm'),
                'desc'  => __('El nombre, el logo y los datos de tu empresa alimentan el schema Organization que Google muestra de tu sitio. Se rellena en la pantalla Schema, en un minuto.', 'rankstorm'),
                'url'   => admin_url('admin.php?page=rankstorm-schema'),
                'done'  => $org_done,
                'pro'   => false,
            ],
            [
                'title' => __('Conecta Google (Search Console y Analytics)', 'rankstorm'),
                'desc'  => __('Con tu cuenta de Google, RankStorm trae tus clics, tus páginas vistas y el estado de tu sitemap sin que pegues ninguna credencial a mano.', 'rankstorm'),
                'url'   => admin_url('admin.php?page=rankstorm-gsc'),
                'done'  => $google_done,
                'pro'   => $google_pro,
            ],
            [
                'title' => __('Configura tu inteligencia artificial', 'rankstorm'),
                'desc'  => __('Con tu propia clave de Gemini, ChatGPT o Claude, el botón «Optimizar este post con IA» del editor genera el título SEO, la descripción, la frase clave y las etiquetas de cada artículo.', 'rankstorm'),
                'url'   => admin_url('admin.php?page=rankstorm-tools'),
                'done'  => $ai_done,
                'pro'   => $ai_pro,
            ],
        ];
    }

    public static function all_done(){
        foreach (self::steps() as $s){
            if (!$s['done']) return false;
        }
        return true;
    }

    /** Cierre definitivo: completado o saltado, no vuelve a salir. */
    public static function finish(){
        update_option(self::OPT, 'done', false);
        delete_transient('rankstorm_setup_redirect');
    }
}

add_action('admin_init', function(){
    if (!current_user_can(rankstorm_cap_manage())) return;
    if (RankStorm_Setup::status() !== 'pending') return;
    // Si el sitio ya tiene todo configurado (instalaciones que ya
    // existían), el asistente se cierra solo sin molestar a nadie.
    if (RankStorm_Setup::all_done()){
        RankStorm_Setup::finish();
        return;
    }
    if (!get_transient('rankstorm_setup_redirect')) return;
    delete_transient('rankstorm_setup_redirect');
    if (wp_doing_ajax() || wp_doing_cron()) return;
    if (isset($_GET['page']) && $_GET['page'] === 'rankstorm-welcome') return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    wp_safe_redirect(admin_url('admin.php?page=rankstorm-welcome'));
    exit;
});

add_action('admin_post_rankstorm_setup_skip', function(){
    if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
    check_admin_referer('rankstorm_setup_skip');
    RankStorm_Setup::finish();
    wp_safe_redirect(admin_url('admin.php?page=rankstorm'));
    exit;
});
