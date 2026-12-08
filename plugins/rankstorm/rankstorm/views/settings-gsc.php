<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); $gdata = (class_exists('RankStorm_Google') && RankStorm_Google::connected()) ? RankStorm_Google::data() : null; ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Google: Search Console + Analytics', 'rankstorm'); ?></h1>

<?php if (isset($_GET['rankstorm_notice'])): $n = sanitize_text_field($_GET['rankstorm_notice']); ?>
  <div class="notice <?php echo $n === 'google_ok' ? 'notice-success' : ($n === 'google_out' ? 'notice-info' : 'notice-error'); ?>" style="padding:10px;border-radius:8px;margin:10px 0">
    <?php if ($n === 'google_ok') esc_html_e('Cuenta de Google conectada.', 'rankstorm'); ?>
    <?php if ($n === 'google_fail') esc_html_e('No se pudo conectar con Google. Revisa el Client ID, el Client Secret y la URI de redirección autorizada.', 'rankstorm'); ?>
    <?php if ($n === 'google_out') esc_html_e('Cuenta de Google desconectada.', 'rankstorm'); ?>
  </div>
<?php endif; ?>

  <div class="rankstorm-block" style="max-width:900px">
    <h3>🔗 <?php esc_html_e('Conexión con tu cuenta de Google', 'rankstorm'); ?></h3>
    <p><?php esc_html_e('RankStorm se conecta con TU proyecto de Google Cloud (gratis): no usa credenciales de la casa ni servidores intermedios, y tus datos van directos de Google a tu panel.', 'rankstorm'); ?></p>
    <ol style="margin-left:18px">
      <li><?php esc_html_e('En Google Cloud Console crea un proyecto y activa «Google Search Console API» y «Google Analytics Data API».', 'rankstorm'); ?></li>
      <li><?php esc_html_e('Crea una credencial OAuth 2.0 (aplicación web) y añade esta URI de redirección autorizada:', 'rankstorm'); ?> <code><?php echo esc_html(RankStorm_Google::redirect_uri()); ?></code></li>
      <li><?php esc_html_e('Pega aquí el Client ID y el Client Secret, guarda y pulsa «Conectar con Google».', 'rankstorm'); ?></li>
    </ol>
    <form method="post" action="options.php">
      <?php settings_fields('rankstorm_seo'); ?>
      <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="google">
      <table class="form-table">
        <tr><th scope="row">Client ID</th>
          <td><input type="text" name="rankstorm_options[google_client_id]" class="regular-text" value="<?php echo esc_attr($opts['google_client_id'] ?? ''); ?>"></td></tr>
        <tr><th scope="row">Client Secret</th>
          <td><input type="password" name="rankstorm_options[google_client_secret]" class="regular-text" value="<?php echo esc_attr($opts['google_client_secret'] ?? ''); ?>" autocomplete="off"></td></tr>
        <tr><th scope="row"><?php esc_html_e('ID de propiedad GA4', 'rankstorm'); ?></th>
          <td><input type="text" name="rankstorm_options[ga4_property_id]" class="regular-text" value="<?php echo esc_attr($opts['ga4_property_id'] ?? ''); ?>">
          <p class="description"><?php esc_html_e('El número de la propiedad de GA4 (Administrar → Ajustes de la propiedad), no el ID de medición G-…', 'rankstorm'); ?></p></td></tr>
      </table>
      <?php submit_button(); ?>
    </form>
    <?php if (RankStorm_Google::connected()): ?>
      <p>✅ <?php esc_html_e('Conectado.', 'rankstorm'); ?></p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
        <?php wp_nonce_field('rankstorm_google_disconnect'); ?>
        <input type="hidden" name="action" value="rankstorm_google_disconnect">
        <button type="submit" class="button"><?php esc_html_e('Desconectar', 'rankstorm'); ?></button>
      </form>
    <?php else: ?>
      <p><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=rankstorm_google_connect'), 'rankstorm_google_connect')); ?>"><?php esc_html_e('Conectar con Google', 'rankstorm'); ?></a></p>
    <?php endif; ?>
  </div>

<?php if ($gdata && !empty($gdata['gsc'])): $g = $gdata['gsc']; $t = $g['totals']; ?>
  <div class="rankstorm-block" style="max-width:900px;margin-top:14px">
    <h3>🔍 <?php esc_html_e('Search Console — últimos 28 días', 'rankstorm'); ?></h3>
    <p class="description"><?php
    /* translators: %s: Search Console property URL. */
    printf(esc_html__('Propiedad: %s', 'rankstorm'), esc_html($g['site'])); ?></p>
    <?php if ($t): ?>
    <p style="font-size:15px">
      <strong><?php echo esc_html(number_format_i18n(intval($t['clicks'] ?? 0))); ?></strong> <?php esc_html_e('clics', 'rankstorm'); ?> ·
      <strong><?php echo esc_html(number_format_i18n(intval($t['impressions'] ?? 0))); ?></strong> <?php esc_html_e('impresiones', 'rankstorm'); ?> ·
      <strong><?php echo esc_html(number_format_i18n(floatval($t['ctr'] ?? 0) * 100, 2)); ?>%</strong> CTR ·
      <strong><?php echo esc_html(number_format_i18n(floatval($t['position'] ?? 0), 1)); ?></strong> <?php esc_html_e('posición media', 'rankstorm'); ?>
    </p>
    <?php endif; ?>
    <?php if (!empty($g['pages'])): ?>
    <table class="widefat striped"><thead><tr><th><?php esc_html_e('Página', 'rankstorm'); ?></th><th><?php esc_html_e('Clics', 'rankstorm'); ?></th><th><?php esc_html_e('Impresiones', 'rankstorm'); ?></th><th><?php esc_html_e('Posición', 'rankstorm'); ?></th></tr></thead><tbody>
    <?php foreach ($g['pages'] as $row): $url = $row['keys'][0] ?? ''; ?>
      <tr><td style="word-break:break-all"><?php echo esc_html(wp_parse_url($url, PHP_URL_PATH) ?: $url); ?></td>
      <td><?php echo esc_html(number_format_i18n(intval($row['clicks'] ?? 0))); ?></td>
      <td><?php echo esc_html(number_format_i18n(intval($row['impressions'] ?? 0))); ?></td>
      <td><?php echo esc_html(number_format_i18n(floatval($row['position'] ?? 0), 1)); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($gdata && !empty($gdata['ga4'])): $a = $gdata['ga4']; $sess = 0; $views = 0; foreach ($a['rows'] as $r){ $sess += intval($r['metricValues'][0]['value'] ?? 0); $views += intval($r['metricValues'][1]['value'] ?? 0); } ?>
  <div class="rankstorm-block" style="max-width:900px;margin-top:14px">
    <h3>📊 <?php esc_html_e('Google Analytics 4 — últimos 28 días', 'rankstorm'); ?></h3>
    <p style="font-size:15px">
      <strong><?php echo esc_html(number_format_i18n($sess)); ?></strong> <?php esc_html_e('sesiones', 'rankstorm'); ?> ·
      <strong><?php echo esc_html(number_format_i18n($views)); ?></strong> <?php esc_html_e('páginas vistas (en las 10 rutas principales)', 'rankstorm'); ?>
    </p>
    <?php if (!empty($a['rows'])): ?>
    <table class="widefat striped"><thead><tr><th><?php esc_html_e('Ruta', 'rankstorm'); ?></th><th><?php esc_html_e('Sesiones', 'rankstorm'); ?></th><th><?php esc_html_e('Vistas', 'rankstorm'); ?></th></tr></thead><tbody>
    <?php foreach ($a['rows'] as $r): ?>
      <tr><td style="word-break:break-all"><?php echo esc_html($r['dimensionValues'][0]['value'] ?? ''); ?></td>
      <td><?php echo esc_html(number_format_i18n(intval($r['metricValues'][0]['value'] ?? 0))); ?></td>
      <td><?php echo esc_html(number_format_i18n(intval($r['metricValues'][1]['value'] ?? 0))); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </div>
<?php endif; ?>

  <div class="rankstorm-block" style="max-width:900px;margin-top:14px">
    <h3>🛠️ <?php esc_html_e('Herramientas de Google (accesos directos)', 'rankstorm'); ?></h3>
    <p>
      <a class="button" target="_blank" rel="noopener" href="https://search.google.com/search-console">Search Console</a>
      <a class="button" target="_blank" rel="noopener" href="https://analytics.google.com/">Analytics</a>
      <a class="button" target="_blank" rel="noopener" href="https://pagespeed.web.dev/">PageSpeed Insights</a>
      <a class="button" target="_blank" rel="noopener" href="https://search.google.com/test/rich-results">Rich Results Test</a>
    </p>
  </div>

  <div style="margin-top:16px;padding:12px;border-top:1px solid #e5e7eb;opacity:.9;font-size:13px">
    © <?php echo esc_html(wp_date('Y')); ?> <a href="https://tecnologiageek.com" target="_blank" rel="noopener">TecnologiaGeek.com</a> — <?php esc_html_e('Soporte:', 'rankstorm'); ?> <a href="mailto:soporte@tecnologiageek.com">soporte@tecnologiageek.com</a>
  </div>
</div>
