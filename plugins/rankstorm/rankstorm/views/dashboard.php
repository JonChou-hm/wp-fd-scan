<?php if (!defined('ABSPATH')) exit;
$opts = rankstorm_options();
$ids = get_posts(['post_type'=>['post','page'], 'post_status'=>'publish', 'posts_per_page'=>300, 'fields'=>'ids', 'orderby'=>'date', 'order'=>'DESC']);
$total = count($ids);
$with_desc = 0; $with_kw = 0; $corner = 0; $with_title = 0;
foreach ($ids as $pid){
    if (get_post_meta($pid, '_rankstorm_desc', true) !== '') $with_desc++;
    if (get_post_meta($pid, '_rankstorm_focus_kw', true) !== '') $with_kw++;
    if (get_post_meta($pid, '_rankstorm_title', true) !== '') $with_title++;
    if (get_post_meta($pid, '_rankstorm_cornerstone', true) === '1') $corner++;
}
$pct = function($n) use ($total){ return $total ? (int) round(($n / $total) * 100) : 0; };
$redirects = get_option('rankstorm_redirects', []); $n_red = is_array($redirects) ? count($redirects) : 0;
$log404 = get_option('rankstorm_404_log', []); if (!is_array($log404)) $log404 = [];
$hits404 = 0; foreach ($log404 as $e) $hits404 += intval($e['hits'] ?? 0);
uasort($log404, function($a,$b){ return intval($b['hits'] ?? 0) - intval($a['hits'] ?? 0); });
$top404 = array_slice($log404, 0, 5, true);
?>
<div class="wrap">
  <div class="rankstorm-hero">
    <span class="rankstorm-badge">RankStorm <?php echo esc_html(RANKSTORM_VERSION); ?></span>
    <h1><?php esc_html_e('Panel', 'rankstorm'); ?> <span class="rankstorm-bolt">SEO</span></h1>
    <p><?php esc_html_e('El estado de tu sitio de un vistazo: cobertura de metadatos, errores 404, redirecciones y accesos rápidos a cada módulo.', 'rankstorm'); ?></p>
  </div>

  <?php if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()): ?>
  <div class="notice notice-warning inline" style="margin:0 0 16px">
    <?php /* translators: %s: nombre del plugin SEO activo en el sitio (p. ej. Yoast SEO). */ ?>
    <p><strong>RankStorm:</strong> <?php echo esc_html(sprintf(__(' %s está activo: RankStorm no duplica su salida (título, meta descripción, Open Graph/Twitter, schema y sitemaps están en pausa). Compartir, analítica de clics, 404, redirecciones, enlaces internos y el importador siguen funcionando.', 'rankstorm'), RankStorm_Compat::competitor_name())); ?></p>
  </div>
  <?php endif; ?>

  <div class="rankstorm-cards">
    <div class="rankstorm-card">
      <div class="rankstorm-num"><?php echo intval($pct($with_desc)); ?>%</div>
      <div class="rankstorm-lbl"><?php esc_html_e('Con meta descripción', 'rankstorm'); ?></div>
      <div class="rankstorm-bar"><i style="width:<?php echo intval($pct($with_desc)); ?>%"></i></div>
      <?php /* translators: %1$d: número de contenidos con el dato. %2$d: total de contenidos publicados. */ ?>
      <div class="rankstorm-sub"><?php echo esc_html(sprintf(_n('%1$d de %2$d contenido publicado', '%1$d de %2$d contenidos publicados', $total, 'rankstorm'), $with_desc, $total)); ?></div>
    </div>
    <div class="rankstorm-card">
      <div class="rankstorm-num"><?php echo intval($pct($with_title)); ?>%</div>
      <div class="rankstorm-lbl"><?php esc_html_e('Con título SEO', 'rankstorm'); ?></div>
      <div class="rankstorm-bar"><i style="width:<?php echo intval($pct($with_title)); ?>%"></i></div>
      <?php /* translators: %1$d: número de contenidos con título SEO. %2$d: total de contenidos publicados. */ ?>
      <div class="rankstorm-sub"><?php echo esc_html(sprintf(__('%1$d de %2$d', 'rankstorm'), $with_title, $total)); ?></div>
    </div>
    <div class="rankstorm-card">
      <div class="rankstorm-num"><?php echo intval($pct($with_kw)); ?>%</div>
      <div class="rankstorm-lbl"><?php esc_html_e('Con keyword objetivo', 'rankstorm'); ?></div>
      <div class="rankstorm-bar"><i style="width:<?php echo intval($pct($with_kw)); ?>%"></i></div>
      <?php /* translators: %1$d: número de contenidos con frase clave. %2$d: total de contenidos publicados. %3$d: número de contenidos pilar. */ ?>
      <div class="rankstorm-sub"><?php echo esc_html(sprintf(_n('%1$d de %2$d · %3$d pilar', '%1$d de %2$d · %3$d pilares', $corner, 'rankstorm'), $with_kw, $total, $corner)); ?></div>
    </div>
    <div class="rankstorm-card">
      <div class="rankstorm-num"><?php echo count($log404); ?></div>
      <div class="rankstorm-lbl"><?php esc_html_e('Rutas con error 404', 'rankstorm'); ?></div>
      <?php /* translators: %d: número de visitas a páginas inexistentes (errores 404). */ ?>
      <div class="rankstorm-sub"><?php echo esc_html(sprintf(_n('%d visita a páginas inexistentes', '%d visitas a páginas inexistentes', $hits404, 'rankstorm'), $hits404)); ?></div>
    </div>
    <div class="rankstorm-card">
      <div class="rankstorm-num"><?php echo intval($n_red); ?></div>
      <div class="rankstorm-lbl"><?php esc_html_e('Redirecciones activas', 'rankstorm'); ?></div>
      <div class="rankstorm-sub"><a href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-redirects')); ?>"><?php esc_html_e('Gestionar', 'rankstorm'); ?></a></div>
    </div>
  </div>

  <?php if ($top404): ?>
  <div class="rankstorm-block" style="margin-bottom:20px">
    <h3><?php esc_html_e('404 más visitados — crea una redirección y recupera ese tráfico', 'rankstorm'); ?></h3>
    <table class="widefat striped">
      <thead><tr><th><?php esc_html_e('Ruta', 'rankstorm'); ?></th><th><?php esc_html_e('Visitas', 'rankstorm'); ?></th><th><?php esc_html_e('Última vez', 'rankstorm'); ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($top404 as $path => $e): ?>
        <tr>
          <td><code><?php echo esc_html($path); ?></code></td>
          <td><?php echo intval($e['hits']); ?></td>
          <td><?php echo esc_html($e['last'] ?? ''); ?></td>
          <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-redirects&rankstorm_from=' . urlencode($path))); ?>"><?php esc_html_e('Crear redirección', 'rankstorm'); ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <div class="rankstorm-blocks">
    <div class="rankstorm-block">
      <h3>✍️ <?php esc_html_e('Optimizar contenidos', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Edita títulos y descripciones de muchos artículos a la vez, sin abrirlos uno a uno.', 'rankstorm'); ?></p>
      <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-bulk')); ?>"><?php esc_html_e('Abrir editor masivo', 'rankstorm'); ?></a>
    </div>
    <div class="rankstorm-block">
      <h3>🔍 <?php esc_html_e('Auditoría del sitio', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Detecta etiquetas duplicadas, revisa el JSON-LD y mide Core Web Vitals con PageSpeed.', 'rankstorm'); ?></p>
      <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-audit')); ?>"><?php esc_html_e('Ejecutar auditoría', 'rankstorm'); ?></a>
    </div>
    <div class="rankstorm-block">
      <h3>🎨 <?php esc_html_e('Apariencia en buscadores', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Plantillas de títulos y descripciones, separador, migas de pan, RSS e IndexNow.', 'rankstorm'); ?></p>
      <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-appearance')); ?>"><?php esc_html_e('Configurar apariencia', 'rankstorm'); ?></a>
    </div>
    <div class="rankstorm-block">
      <h3>🗺️ <?php esc_html_e('Sitemaps', 'rankstorm'); ?></h3>
      <?php /* translators: %s: URL del índice de sitemaps del sitio. */ ?>
      <p><?php printf(wp_kses_post(__('Tu índice está en <code>%s</code> y se anuncia en robots.txt.', 'rankstorm')), esc_html(home_url('/sitemap.xml'))); ?></p>
      <a class="button" href="<?php echo esc_url(home_url('/sitemap.xml')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Ver sitemap', 'rankstorm'); ?></a>
      <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-tools')); ?>"><?php esc_html_e('Enviar ping', 'rankstorm'); ?></a>
    </div>
    <div class="rankstorm-block">
      <h3>📥 <?php esc_html_e('¿Vienes de otro plugin SEO?', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Importa títulos, descripciones y keywords de Yoast, Rank Math o AIOSEO sin perder tu trabajo.', 'rankstorm'); ?></p>
      <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-tools')); ?>"><?php esc_html_e('Importar metadatos', 'rankstorm'); ?></a>
    </div>
    <div class="rankstorm-block">
      <h3>🧭 <?php esc_html_e('Migas de pan', 'rankstorm'); ?></h3>
      <?php /* translators: %1$s: shortcode de las migas de pan. %2$s: función de plantilla de las migas de pan. */ ?>
      <p><?php printf(wp_kses_post(__('Muéstralas con el shortcode <code>%1$s</code> o la función <code>%2$s</code> en tu tema. También alimentan el Schema.', 'rankstorm')), '[rankstorm_breadcrumbs]', 'rankstorm_breadcrumbs()'); ?></p>
      <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-appearance')); ?>"><?php esc_html_e('Ajustes de migas', 'rankstorm'); ?></a>
    </div>
  </div>

  <p style="margin-top:18px;color:#64748b;font-size:12.5px">© <?php echo esc_html(gmdate('Y')); ?> <a href="https://tecnologiageek.com" target="_blank" rel="noopener">Tecnología Geek</a> — RankStorm <?php echo esc_html(RANKSTORM_VERSION); ?></p>
</div>
