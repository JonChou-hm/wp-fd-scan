<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Compartir', 'rankstorm'); ?></h1>
  <p class="description" style="max-width:820px"><?php esc_html_e('Botones nativos para compartir tus artículos: enlaces estándar, sin scripts externos ni rastreadores. El conteo es local (se guarda en tu base de datos) y mide la intención de compartir: el clic en el botón.', 'rankstorm'); ?></p>

  <?php if (isset($_GET['rankstorm_notice']) && $_GET['rankstorm_notice'] === 'share_reset'): ?>
  <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Contadores de compartir reiniciados.', 'rankstorm'); ?></p></div>
  <?php endif; ?>

  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="share"/>
    <table class="form-table" role="presentation">
      <tbody>
        <tr>
          <th scope="row"><?php esc_html_e('Posición de los botones', 'rankstorm'); ?></th>
          <td>
            <?php $pos = isset($opts['share_position']) ? $opts['share_position'] : 'after'; if (!in_array($pos, ['before','after','both','none'], true)) $pos = 'after'; ?>
            <select name="rankstorm_options[share_position]">
              <option value="after" <?php selected($pos, 'after'); ?>><?php esc_html_e('Después del contenido', 'rankstorm'); ?></option>
              <option value="before" <?php selected($pos, 'before'); ?>><?php esc_html_e('Antes del contenido', 'rankstorm'); ?></option>
              <option value="both" <?php selected($pos, 'both'); ?>><?php esc_html_e('Antes y después', 'rankstorm'); ?></option>
              <option value="none" <?php selected($pos, 'none'); ?>><?php esc_html_e('Desactivados', 'rankstorm'); ?></option>
            </select>
            <p class="description"><?php esc_html_e('Se muestran solo en los artículos individuales, nunca en la portada, los archivos ni el feed RSS.', 'rankstorm'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Redes visibles', 'rankstorm'); ?></th>
          <td>
            <?php foreach (RankStorm_Share::networks() as $key => $net): $on = !isset($opts[$net['option']]) || $opts[$net['option']]; ?>
            <label class="rankstorm-net-check"><input type="checkbox" name="rankstorm_options[<?php echo esc_attr($net['option']); ?>]" value="1" <?php checked($on); ?>> <?php echo esc_html($net['label']); ?></label>
            <?php endforeach; ?>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Crédito de la casa', 'rankstorm'); ?></th>
          <td>
            <label><input type="checkbox" name="rankstorm_options[share_credit]" value="1" <?php checked(!empty($opts['share_credit'])); ?>> <?php esc_html_e('Mostrar «Compartir con RankStorm · Tecnologia Geek» bajo los botones', 'rankstorm'); ?></label>
            <p class="description"><?php esc_html_e('Apagado por defecto. Actívalo solo si quieres apoyar a RankStorm con una línea de crédito discreta junto a los botones de compartir.', 'rankstorm'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('UTM por defecto', 'rankstorm'); ?></th>
          <td>
            <input type="text" class="regular-text" name="rankstorm_options[share_default_utm]" value="<?php echo esc_attr(isset($opts['share_default_utm']) ? $opts['share_default_utm'] : ''); ?>" placeholder="utm_source=compartir&amp;utm_medium=social" />
            <p class="description"><?php esc_html_e('Parámetros que se añaden al enlace compartido; p. ej. utm_source=compartir&utm_medium=social. Déjalo vacío para compartir el enlace limpio.', 'rankstorm'); ?></p>
          </td>
        </tr>
      </tbody>
    </table>
    <?php submit_button(__('Guardar ajustes de compartir', 'rankstorm')); ?>
  </form>

  <hr/>
  <h2><?php esc_html_e('Analítica de clics', 'rankstorm'); ?></h2>
  <?php
    $totals = RankStorm_Share::totals();
    $stats  = RankStorm_Share::network_stats();
    $days14 = RankStorm_Share::last_days(14);
    $top    = RankStorm_Share::top_posts(10);
    $labels = [];
    foreach (RankStorm_Share::networks() as $k => $n) $labels[$k] = $n['label'];
  ?>
  <?php if ($totals['total'] === 0): ?>
  <p class="description"><?php esc_html_e('Todavía no hay clics registrados. Cuando un lector pulse un botón de compartir, el conteo aparecerá aquí.', 'rankstorm'); ?></p>
  <?php else: ?>
  <p class="rankstorm-share-totals">
    <strong><?php esc_html_e('Clics totales', 'rankstorm'); ?>:</strong> <?php echo intval($totals['total']); ?> ·
    <strong><?php esc_html_e('Hoy', 'rankstorm'); ?>:</strong> <?php echo intval($totals['hoy']); ?> ·
    <strong><?php esc_html_e('Últimos 7 días', 'rankstorm'); ?>:</strong> <?php echo intval($totals['d7']); ?> ·
    <strong><?php esc_html_e('Últimos 30 días', 'rankstorm'); ?>:</strong> <?php echo intval($totals['d30']); ?>
  </p>

  <table class="widefat striped" style="max-width:720px">
    <thead><tr>
      <th><?php esc_html_e('Red', 'rankstorm'); ?></th>
      <th><?php esc_html_e('Hoy', 'rankstorm'); ?></th>
      <th><?php esc_html_e('Últimos 7 días', 'rankstorm'); ?></th>
      <th><?php esc_html_e('Últimos 30 días', 'rankstorm'); ?></th>
      <th><?php esc_html_e('Total', 'rankstorm'); ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($stats as $s): ?>
      <tr>
        <td><?php echo esc_html($s['label']); ?></td>
        <td><?php echo intval($s['hoy']); ?></td>
        <td><?php echo intval($s['d7']); ?></td>
        <td><?php echo intval($s['d30']); ?></td>
        <td><strong><?php echo intval($s['total']); ?></strong></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <h3><?php esc_html_e('Últimos 14 días', 'rankstorm'); ?></h3>
  <table class="widefat striped" style="max-width:420px">
    <thead><tr><th><?php esc_html_e('Fecha', 'rankstorm'); ?></th><th><?php esc_html_e('Clics', 'rankstorm'); ?></th></tr></thead>
    <tbody>
    <?php foreach ($days14 as $day => $count): ?>
      <tr><td><?php echo esc_html(date_i18n('d/m/Y', strtotime($day))); ?></td><td><?php echo intval($count); ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($top): ?>
  <h3><?php esc_html_e('Artículos más compartidos', 'rankstorm'); ?></h3>
  <table class="widefat striped" style="max-width:820px">
    <thead><tr>
      <th><?php esc_html_e('Artículo', 'rankstorm'); ?></th>
      <th style="width:90px"><?php esc_html_e('Total', 'rankstorm'); ?></th>
      <th><?php esc_html_e('Por red', 'rankstorm'); ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($top as $pid => $p): ?>
      <tr>
        <td><?php $edit = get_edit_post_link($pid); if ($edit): ?><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html(get_the_title($pid)); ?></a><?php else: echo esc_html(get_the_title($pid)); endif; ?></td>
        <td><strong><?php echo intval($p['total']); ?></strong></td>
        <td><?php $parts = []; foreach ($p['redes'] as $net => $n){ if ($n > 0 && isset($labels[$net])) $parts[] = esc_html($labels[$net]) . ' ' . intval($n); } echo esc_html(implode(' · ', $parts)); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px">
    <input type="hidden" name="action" value="rankstorm_share_reset"/>
    <?php wp_nonce_field('rankstorm_share_reset'); ?>
    <button type="submit" class="button" onclick="return confirm('<?php echo esc_js(__('¿Seguro que quieres reiniciar los contadores de compartir? Se borrarán todos los clics guardados.', 'rankstorm')); ?>');"><?php esc_html_e('Reiniciar contadores', 'rankstorm'); ?></button>
  </form>
  <?php endif; ?>

  <?php if (!get_user_meta(get_current_user_id(), 'rankstorm_geekpost_dismissed', true)): ?>
  <div class="rankstorm-promo">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rankstorm-promo__close">
      <input type="hidden" name="action" value="rankstorm_geekpost_dismiss"/>
      <?php wp_nonce_field('rankstorm_geekpost_dismiss'); ?>
      <button type="submit" class="button-link rankstorm-promo__close-btn" aria-label="<?php esc_attr_e('Cerrar', 'rankstorm'); ?>" title="<?php esc_attr_e('Cerrar', 'rankstorm'); ?>">&times;</button>
    </form>
    <h2><?php esc_html_e('¿Quieres que tus artículos se publiquen solos en X?', 'rankstorm'); ?></h2>
    <p><?php esc_html_e('GeekPost for X lo hace automático: conectas tu cuenta una vez y cada artículo nuevo se publica solo en tu X, sin mover un dedo.', 'rankstorm'); ?></p>
    <ol>
      <li><?php esc_html_e('Crea una app en developer.x.com', 'rankstorm'); ?></li>
      <li><?php esc_html_e('Genera tu clave API y tu token de acceso', 'rankstorm'); ?></li>
      <li><?php esc_html_e('Pégalos en los ajustes de GeekPost for X y activa el interruptor', 'rankstorm'); ?></li>
    </ol>
    <p><a class="button button-primary" href="https://tecnologiageek.com/plugins/" target="_blank" rel="noopener"><?php esc_html_e('Ver GeekPost for X', 'rankstorm'); ?></a></p>
  </div>
  <?php endif; ?>
</div>
