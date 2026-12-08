<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Panel en el Escritorio de WordPress (wp-admin/index.php).
 * 2.6.4 (orden del dueño, 25 nov 2026): un panel como los demás plugins,
 * con todas las secciones y el resumen del sitio: logros de SEO, arreglos
 * (404 y redirecciones), analítica de Google (si está conectada) y accesos
 * directos a cada módulo. La analítica se lee de la caché del Panel de
 * resultados: el Escritorio nunca llama a la API al cargar.
 */
class RankStorm_DashWidget {

    /** CSS del widget: se encola la hoja del admin solo en el Escritorio. */
    public static function assets($hook){
        if ($hook === 'index.php'){
            wp_enqueue_style('rankstorm-admin', RANKSTORM_URL . 'assets/css/admin.css', [], RANKSTORM_VERSION);
        }
    }

    public static function register(){
        if (!current_user_can('edit_posts')) return;
        wp_add_dashboard_widget(
            'rankstorm_dashboard_widget',
            '⚡ ' . __('RankStorm — Resumen del sitio', 'rankstorm'),
            [__CLASS__, 'render']
        );
    }

    private static function bar($label, $n, $total){
        $pct = $total ? (int) round(($n / $total) * 100) : 0;
        ?>
        <div class="rankstorm-dw-row">
          <span class="rankstorm-dw-lbl"><?php echo esc_html($label); ?></span>
          <span class="rankstorm-dw-bar"><i style="width:<?php echo intval($pct); ?>%"></i></span>
          <span class="rankstorm-dw-num"><?php echo intval($pct); ?>%</span>
        </div>
        <?php
        return $pct;
    }

    public static function render(){
        if (!current_user_can('edit_posts')) return;
        $ids = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC']);
        $total = count($ids);
        $with_title = 0; $with_desc = 0; $with_kw = 0; $corner = 0;
        foreach ($ids as $pid){
            if (get_post_meta($pid, '_rankstorm_title', true) !== '') $with_title++;
            if (get_post_meta($pid, '_rankstorm_desc', true) !== '') $with_desc++;
            if (get_post_meta($pid, '_rankstorm_focus_kw', true) !== '') $with_kw++;
            if (get_post_meta($pid, '_rankstorm_cornerstone', true) === '1') $corner++;
        }
        $redirects = get_option('rankstorm_redirects', []); $n_red = is_array($redirects) ? count($redirects) : 0;
        $log404 = get_option('rankstorm_404_log', []); if (!is_array($log404)) $log404 = [];
        $hits404 = 0; foreach ($log404 as $e) $hits404 += intval($e['hits'] ?? 0);
        $autolinks = get_option('rankstorm_autolinks', []); $n_auto = is_array($autolinks) ? count($autolinks) : 0;
        $ga4 = get_transient('rankstorm_panel_ga4');
        ?>

        <div class="rankstorm-dw-sec">🏆 <?php esc_html_e('Logros de SEO', 'rankstorm'); ?></div>
        <?php self::bar(__('Con título SEO', 'rankstorm'), $with_title, $total); ?>
        <?php self::bar(__('Con meta descripción', 'rankstorm'), $with_desc, $total); ?>
        <?php self::bar(__('Con keyword objetivo', 'rankstorm'), $with_kw, $total); ?>
        <?php /* translators: %1$d: número de contenidos publicados revisados. %2$d: número de contenidos pilar. */ ?>
        <p class="rankstorm-dw-note"><?php echo esc_html(sprintf(_n('%1$d contenido publicado revisado · %2$d pilar', '%1$d contenidos publicados revisados · %2$d pilares', $corner, 'rankstorm'), $total, $corner)); ?></p>

        <div class="rankstorm-dw-sec">🛠 <?php esc_html_e('Arreglos', 'rankstorm'); ?></div>
        <div class="rankstorm-dw-grid">
          <div class="rankstorm-dw-stat"><b><?php echo count($log404); ?></b><span><?php esc_html_e('rutas con error 404', 'rankstorm'); ?></span></div>
          <div class="rankstorm-dw-stat"><b><?php echo intval($n_red); ?></b><span><?php esc_html_e('redirecciones activas', 'rankstorm'); ?></span></div>
          <div class="rankstorm-dw-stat"><b><?php echo intval($n_auto); ?></b><span><?php esc_html_e('reglas de enlaces automáticos', 'rankstorm'); ?></span></div>
        </div>
        <?php /* translators: %d: número de visitas a páginas inexistentes (errores 404). */ ?>
        <p class="rankstorm-dw-note"><?php echo esc_html(sprintf(_n('%d visita a páginas inexistentes', '%d visitas a páginas inexistentes', $hits404, 'rankstorm'), $hits404)); ?></p>

        <div class="rankstorm-dw-sec">📊 <?php esc_html_e('Analítica (últimos 28 días)', 'rankstorm'); ?></div>
        <?php if (is_array($ga4) && isset($ga4['totals'])): ?>
        <div class="rankstorm-dw-grid">
          <div class="rankstorm-dw-stat"><b><?php echo esc_html(number_format_i18n(intval($ga4['totals']['sessions']))); ?></b><span><?php esc_html_e('sesiones', 'rankstorm'); ?></span></div>
          <div class="rankstorm-dw-stat"><b><?php echo esc_html(number_format_i18n(intval($ga4['totals']['users']))); ?></b><span><?php esc_html_e('usuarios', 'rankstorm'); ?></span></div>
          <div class="rankstorm-dw-stat"><b><?php echo esc_html(number_format_i18n(intval($ga4['totals']['views']))); ?></b><span><?php esc_html_e('páginas vistas', 'rankstorm'); ?></span></div>
        </div>
        <?php else: ?>
        <p class="rankstorm-dw-note"><?php esc_html_e('Sin datos en caché todavía: abre el Panel de resultados de RankStorm para cargar tu analítica de Google aquí.', 'rankstorm'); ?></p>
        <?php endif; ?>

        <div class="rankstorm-dw-sec">🧭 <?php esc_html_e('Secciones', 'rankstorm'); ?></div>
        <div class="rankstorm-dw-links">
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm')); ?>"><?php esc_html_e('Panel', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-seo')); ?>"><?php esc_html_e('SEO Meta', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-appearance')); ?>"><?php esc_html_e('Apariencia', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-schema')); ?>">Schema</a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-sitemaps')); ?>">Sitemaps</a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-indexing')); ?>"><?php esc_html_e('Indexación', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-links')); ?>"><?php esc_html_e('Enlaces', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-redirects')); ?>"><?php esc_html_e('Redirecciones', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-audit')); ?>"><?php esc_html_e('Auditoría', 'rankstorm'); ?></a>
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-tools')); ?>"><?php esc_html_e('Herramientas', 'rankstorm'); ?></a>

        </div>
        <?php
    }
}
add_action('wp_dashboard_setup', ['RankStorm_DashWidget', 'register']);
add_action('admin_enqueue_scripts', ['RankStorm_DashWidget', 'assets']);
