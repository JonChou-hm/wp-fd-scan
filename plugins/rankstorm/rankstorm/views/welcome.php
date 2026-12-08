<?php if (!defined('ABSPATH')) exit; ?>
<?php // 2.6.9: pantalla de bienvenida del asistente de configuración
      // inicial. Solo enlaza a las pantallas que ya existen; no guarda
      // ningún ajuste por su cuenta. ?>
<?php $steps = RankStorm_Setup::steps(); $done_count = 0; foreach ($steps as $s){ if ($s['done']) $done_count++; } $all_done = ($done_count === count($steps)); ?>
<div class="wrap">
  <h1>🚀 <?php esc_html_e('Bienvenido a RankStorm', 'rankstorm'); ?></h1>
  <p style="max-width:760px;font-size:14px"><?php esc_html_e('Tu SEO queda listo en tres pasos cortos. Cada paso te lleva a la pantalla de siempre de RankStorm: no hay formularios nuevos que aprender. Puedes saltarte esta guía y volver a cada pantalla cuando quieras desde el menú de RankStorm.', 'rankstorm'); ?></p>
  <?php /* translators: %1$d: número de pasos completados. %2$d: total de pasos del asistente. */ ?>
  <p><strong><?php printf(esc_html__('%1$d de %2$d pasos completados', 'rankstorm'), intval($done_count), intval(count($steps))); ?></strong></p>

  <?php foreach ($steps as $i => $s): ?>
  <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
    <h3 style="margin-top:0"><?php echo intval($i + 1); ?>. <?php echo esc_html($s['title']); ?>
      <?php if ($s['done']): ?>
        <span style="color:#16a34a;font-size:13px">✔ <?php esc_html_e('Completado', 'rankstorm'); ?></span>
      <?php elseif ($s['pro']): ?>
        <span style="background:#4f46e5;color:#fff;border-radius:3px;padding:2px 8px;font-size:12px">PRO</span>
      <?php else: ?>
        <span style="color:#b45309;font-size:13px">○ <?php esc_html_e('Pendiente', 'rankstorm'); ?></span>
      <?php endif; ?>
    </h3>
    <p style="max-width:760px"><?php echo esc_html($s['desc']); ?></p>
    <?php if ($s['pro']): ?>
      <p class="description"><?php esc_html_e('Esta función forma parte de RankStorm PRO: en esta versión gratuita el paso se muestra a modo de guía y no bloquea nada.', 'rankstorm'); ?></p>
      <p><a class="button" href="<?php echo esc_url($s['url']); ?>"><?php esc_html_e('Ver la pantalla', 'rankstorm'); ?></a></p>
    <?php elseif ($s['done']): ?>
      <p><a class="button" href="<?php echo esc_url($s['url']); ?>"><?php esc_html_e('Revisar el ajuste', 'rankstorm'); ?></a></p>
    <?php else: ?>
      <p><a class="button button-primary" href="<?php echo esc_url($s['url']); ?>"><?php esc_html_e('Configurar ahora', 'rankstorm'); ?></a></p>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px">
    <?php wp_nonce_field('rankstorm_setup_skip'); ?>
    <input type="hidden" name="action" value="rankstorm_setup_skip"/>
    <?php if ($all_done): ?>
      <button type="submit" class="button button-primary"><?php esc_html_e('Terminar: ya está todo configurado', 'rankstorm'); ?></button>
      <p class="description"><?php esc_html_e('Al terminar, esta pantalla no vuelve a salir.', 'rankstorm'); ?></p>
    <?php else: ?>
      <button type="submit" class="button"><?php esc_html_e('Saltar configuración', 'rankstorm'); ?></button>
      <p class="description"><?php esc_html_e('Cierra esta guía para siempre. Los ajustes siguen en su pantalla de siempre, en el menú de RankStorm.', 'rankstorm'); ?></p>
    <?php endif; ?>
  </form>

  <div style="margin-top:16px;padding:12px;border-top:1px solid #e5e7eb;opacity:.9;font-size:13px">
    © <?php echo esc_html(gmdate('Y')); ?> <a href="https://tecnologiageek.com" target="_blank" rel="noopener">TecnologiaGeek.com</a> — <?php esc_html_e('Soporte:', 'rankstorm'); ?> <a href="mailto:soporte@tecnologiageek.com">soporte@tecnologiageek.com</a>
  </div>
</div>
