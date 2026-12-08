<?php if (!defined('ABSPATH')) exit;
// Panel de herramientas 2.7.0, incluido desde Herramientas.
$rankstorm_uid = get_current_user_id();
$rankstorm_msg = isset($_GET['rankstorm_tool_msg']) ? sanitize_key($_GET['rankstorm_tool_msg']) : '';
$rankstorm_n = isset($_GET['rankstorm_n']) ? intval($_GET['rankstorm_n']) : 0;
$rankstorm_messages = [
    'file_error' => __('No se recibió el archivo de ajustes.', 'rankstorm'),
    'file_invalid' => __('El archivo no es un archivo de ajustes de RankStorm válido.', 'rankstorm'),
    /* translators: %d: número de cambios de ajustes aplicados. */
    'settings_applied' => sprintf(__('Ajustes importados y aplicados: %d cambios.', 'rankstorm'), $rankstorm_n),
    'preview_expired' => __('La vista previa caducó: vuelve a subir el archivo.', 'rankstorm'),
    'dup_drafted' => __('La copia se pasó a borrador.', 'rankstorm'),
    'dup_redirected' => __('La copia quedó con canónica y redirección hacia la pieza principal.', 'rankstorm'),
    'dup_error' => __('No se pudo aplicar la corrección del duplicado.', 'rankstorm'),
    /* translators: %d: nota SEO del contenido (de 0 a 100). */
    'refreshed' => sprintf(__('Nota refrescada: revisión guardada con nota SEO %d/100 y enlaces comprobados.', 'rankstorm'), $rankstorm_n),
    'refresh_error' => __('No se pudo refrescar la nota.', 'rankstorm'),
    'proposal_applied' => __('Propuesta aplicada: el título y la descripción nuevos ya están guardados.', 'rankstorm'),
    'proposal_discarded' => __('Propuesta descartada sin tocar la nota.', 'rankstorm'),
    '404_redirect_ok' => __('Redirección creada desde el registro 404.', 'rankstorm'),
];
?>
<?php if ($rankstorm_msg && isset($rankstorm_messages[$rankstorm_msg])): ?>
<div class="notice notice-success" style="padding:10px;margin:12px 0;max-width:900px"><?php echo esc_html($rankstorm_messages[$rankstorm_msg]); ?></div>
<?php endif; ?>

<?php
// ---------- Vista previa: importar ajustes propios ----------
$prev = get_transient('rankstorm_import_settings_' . $rankstorm_uid);
if ($rankstorm_msg === 'settings_preview' && is_array($prev)): ?>
<div class="rankstorm-block" style="max-width:900px;margin:12px 0;border:2px solid #2271b1">
  <h3>👀 <?php esc_html_e('Vista previa: importar ajustes de RankStorm', 'rankstorm'); ?></h3>
  <?php /* translators: %1$d: número de cambios de ajustes que trae el archivo. %2$d: número de redirecciones nuevas. */ ?>
  <p><?php printf(esc_html__('El archivo trae %1$d cambios de ajustes frente a los actuales y %2$d redirecciones nuevas. Nada se ha aplicado todavía.', 'rankstorm'), count($prev['diff']), intval($prev['redir_new'])); ?></p>
  <?php if ($prev['diff']): ?>
  <table class="widefat striped"><thead><tr><th><?php esc_html_e('Ajuste', 'rankstorm'); ?></th><th><?php esc_html_e('Valor actual', 'rankstorm'); ?></th><th><?php esc_html_e('Valor nuevo', 'rankstorm'); ?></th></tr></thead>
  <tbody><?php foreach (array_slice($prev['diff'], 0, 40) as $d): ?>
    <tr><td><code><?php echo esc_html($d['key']); ?></code></td><td><?php echo esc_html(mb_substr((string) $d['from'], 0, 80)); ?></td><td><?php echo esc_html(mb_substr((string) $d['to'], 0, 80)); ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px">
    <?php wp_nonce_field('rankstorm_tools'); ?>
    <input type="hidden" name="action" value="rankstorm_import_settings_apply"/>
    <button type="submit" class="button button-primary"><?php esc_html_e('Aplicar la importación', 'rankstorm'); ?></button>
  </form>
</div>
<?php endif; ?>

<?php
// ---------- Vista previa: importar desde otro plugin ----------
$prev2 = get_transient('rankstorm_import_preview_' . $rankstorm_uid);
if ($rankstorm_msg === 'import_preview' && is_array($prev2)): ?>
<div class="rankstorm-block" style="max-width:900px;margin:12px 0;border:2px solid #2271b1">
  <h3>👀 <?php esc_html_e('Vista previa: importar desde otro plugin SEO', 'rankstorm'); ?></h3>
  <?php /* translators: %1$d: número de contenidos que recibirían metadatos. %2$s: nombre del plugin SEO de origen. %3$d: número de contenidos que ya tienen datos de RankStorm. */ ?>
  <p><?php printf(esc_html__('%1$d contenidos recibirían metadatos de %2$s y %3$d ya tienen datos de RankStorm (esos no se tocan). La importación nunca sobrescribe lo que ya editaste aquí.', 'rankstorm'), intval($prev2['would']), esc_html($prev2['source']), intval($prev2['already'])); ?></p>
  <?php if (!empty($prev2['globals'])): ?>
  <p><?php esc_html_e('Ajustes globales que también se copiarían:', 'rankstorm'); ?> <?php echo esc_html(implode(', ', $prev2['globals'])); ?></p>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px">
    <?php wp_nonce_field('rankstorm_import'); ?>
    <input type="hidden" name="action" value="rankstorm_import"/>
    <input type="hidden" name="source" value="<?php echo esc_attr($prev2['source']); ?>"/>
    <button type="submit" class="button button-primary"><?php esc_html_e('Aplicar la importación', 'rankstorm'); ?></button>
  </form>
</div>
<?php endif; ?>

<h2>🧰 <?php esc_html_e('Herramientas de datos (2.7.0)', 'rankstorm'); ?></h2>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>⚡ <?php esc_html_e('Optimizar todo', 'rankstorm'); ?></h3>
  <?php $counts = RankStorm_Tools::oneclick_counts(); ?>
  <?php /* translators: %1$d: número de piezas con las metas vacías. %2$d: número de imágenes sin texto alternativo. %3$s: texto opcional sobre la limpieza de datos. */ ?>
  <p><?php printf(esc_html__('Un solo clic procesa la cola completa: rellenar las metas vacías desde el propio contenido (%1$d piezas), poner los textos alternativos que faltan (%2$d imágenes) y limpiar los datos huérfanos. Con barra de progreso y sin tocar el contenido publicado.', 'rankstorm'), intval($counts['empty_meta']), intval($counts['noalt'])); ?></p>
  <p><button type="button" class="button button-primary" id="rankstorm-oneclick-btn"><?php esc_html_e('Optimizar todo', 'rankstorm'); ?></button></p>
  <div id="rankstorm-oneclick-wrap" hidden>
    <progress id="rankstorm-oneclick-bar" max="100" value="0" style="width:100%;height:18px"></progress>
    <ul id="rankstorm-oneclick-log" style="margin:8px 0"></ul>
  </div>
  <hr style="margin:14px 0">
  <h4><?php esc_html_e('Optimizar datos de SEO', 'rankstorm'); ?></h4>
  <p><?php esc_html_e('Solo la limpieza: metadatos de contenidos y términos que ya no existen, cachés temporales y entradas viejas del registro 404. Por pasos, con progreso.', 'rankstorm'); ?></p>
  <p><button type="button" class="button" id="rankstorm-optimize-btn"><?php esc_html_e('Optimizar datos', 'rankstorm'); ?></button></p>
  <div id="rankstorm-optimize-wrap" hidden>
    <progress id="rankstorm-optimize-bar" max="100" value="0" style="width:100%;height:18px"></progress>
    <ul id="rankstorm-optimize-log" style="margin:8px 0"></ul>
  </div>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>🎯 <?php esc_html_e('Detector de canibalización', 'rankstorm'); ?></h3>
  <?php $cann = RankStorm_Tools::cannibalization(); ?>
  <?php if (!$cann): ?>
  <p><?php esc_html_e('Sin canibalización: ninguna palabra clave objetivo se repite entre piezas publicadas (tampoco en su variante sin tildes).', 'rankstorm'); ?></p>
  <?php else: ?>
  <p><?php esc_html_e('Estas palabras clave las persiguen dos o más piezas a la vez y se reparten las visitas. Consolida las piezas o diferencia sus claves.', 'rankstorm'); ?></p>
  <table class="widefat striped"><thead><tr><th><?php esc_html_e('Palabra clave', 'rankstorm'); ?></th><th><?php esc_html_e('Piezas en competencia', 'rankstorm'); ?></th></tr></thead>
  <tbody><?php foreach ($cann as $g): ?>
    <tr><td><strong><?php echo esc_html($g['kw']); ?></strong></td>
    <td><?php foreach ($g['posts'] as $p): ?>
      <a href="<?php echo esc_url(get_edit_post_link($p->ID)); ?>"><?php echo esc_html(get_the_title($p)); ?></a> · <a href="<?php echo esc_url(get_permalink($p)); ?>" target="_blank" rel="noopener"><?php esc_html_e('ver', 'rankstorm'); ?></a><br>
    <?php endforeach; ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>👯 <?php esc_html_e('Detección de duplicados', 'rankstorm'); ?></h3>
  <?php $dups = RankStorm_Tools::duplicates(); $kind_labels = ['title' => __('Mismo título', 'rankstorm'), 'seo_title' => __('Mismo título SEO', 'rankstorm'), 'seo_desc' => __('Misma descripción SEO', 'rankstorm'), 'content' => __('Contenido repetido', 'rankstorm')]; ?>
  <?php if (!$dups): ?>
  <p><?php esc_html_e('Sin duplicados: no hay títulos repetidos, ni títulos o descripciones SEO compartidos, ni contenido repetido entre piezas.', 'rankstorm'); ?></p>
  <?php else: ?>
  <p><?php esc_html_e('Elige la pieza principal de cada grupo y corrige la copia en un clic: pasarla a borrador, o dejarla con canónica y redirección hacia la principal.', 'rankstorm'); ?></p>
  <?php foreach ($dups as $g): $main = $g['posts'][0]; ?>
  <div style="border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;margin:10px 0">
    <strong><?php echo esc_html($kind_labels[$g['kind']] ?? $g['kind']); ?>:</strong> «<?php echo esc_html(mb_substr($g['key'], 0, 90)); ?>»<br>
    <?php esc_html_e('Principal:', 'rankstorm'); ?> <a href="<?php echo esc_url(get_edit_post_link($main->ID)); ?>"><?php echo esc_html(get_the_title($main)); ?></a>
    <?php foreach (array_slice($g['posts'], 1) as $dup): ?>
    <div style="margin:8px 0 0 14px">
      ↳ <a href="<?php echo esc_url(get_edit_post_link($dup->ID)); ?>"><?php echo esc_html(get_the_title($dup)); ?></a>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-left:8px">
        <?php wp_nonce_field('rankstorm_tools'); ?>
        <input type="hidden" name="action" value="rankstorm_dup_fix"/>
        <input type="hidden" name="rankstorm_keep" value="<?php echo intval($main->ID); ?>"/>
        <input type="hidden" name="rankstorm_dup" value="<?php echo intval($dup->ID); ?>"/>
        <button type="submit" name="rankstorm_dup_mode" value="draft" class="button button-small"><?php esc_html_e('Pasar la copia a borrador', 'rankstorm'); ?></button>
        <button type="submit" name="rankstorm_dup_mode" value="redirect" class="button button-small"><?php esc_html_e('Canónica + redirección a la principal', 'rankstorm'); ?></button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>🖼️ <?php esc_html_e('Revisor de imágenes en lote', 'rankstorm'); ?></h3>
  <?php $issues = RankStorm_Tools::image_issues(300); $n_noalt = 0; $n_heavy = 0; $n_webp = 0;
    foreach ($issues as $it){ if (in_array('noalt', $it['issues'], true)) $n_noalt++; if (in_array('heavy', $it['issues'], true)) $n_heavy++; if (in_array('nowebp', $it['issues'], true)) $n_webp++; } ?>
  <?php /* translators: %1$d: número de imágenes sin texto alternativo. %2$d: número de imágenes pesadas. %3$d: número de imágenes que no están en WebP. */ ?>
  <p><?php printf(esc_html__('Revisadas las imágenes recientes: %1$d sin texto alternativo, %2$d pesadas (más de 300 KB) y %3$d que no están en WebP. El arreglo por lotes genera el texto alternativo de las que no lo tienen (con la IA si está conectada) y nunca sobrescribe uno existente; el peso y el formato se señalan para que los trates en la biblioteca.', 'rankstorm'), intval($n_noalt), intval($n_heavy), intval($n_webp)); ?></p>
  <?php if ($issues): ?>
  <table class="widefat striped"><thead><tr><th><?php esc_html_e('Imagen', 'rankstorm'); ?></th><th><?php esc_html_e('Problemas', 'rankstorm'); ?></th><th><?php esc_html_e('Peso', 'rankstorm'); ?></th></tr></thead>
  <tbody><?php foreach (array_slice($issues, 0, 25) as $it): ?>
    <tr><td><a href="<?php echo esc_url(get_edit_post_link($it['att']->ID)); ?>"><?php echo esc_html($it['att']->post_title ?: basename((string) get_attached_file($it['att']->ID))); ?></a></td>
    <td><?php $lbl = []; if (in_array('noalt', $it['issues'], true)) $lbl[] = __('sin alt', 'rankstorm'); if (in_array('heavy', $it['issues'], true)) $lbl[] = __('pesada', 'rankstorm'); if (in_array('nowebp', $it['issues'], true)) $lbl[] = __('no es WebP', 'rankstorm'); echo esc_html(implode(', ', $lbl)); ?></td>
    <td><?php echo $it['size'] ? esc_html(size_format($it['size'])) : '—'; ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <p style="margin-top:10px"><button type="button" class="button" id="rankstorm-images-btn"><?php esc_html_e('Generar los textos alternativos que faltan', 'rankstorm'); ?></button></p>
  <div id="rankstorm-images-wrap" hidden><progress id="rankstorm-images-bar" max="100" value="0" style="width:100%;height:18px"></progress><p id="rankstorm-images-log"></p></div>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>📄 <?php esc_html_e('Informe PDF para clientes', 'rankstorm'); ?></h3>
  <p><?php esc_html_e('Un informe limpio y con la marca de tu sitio: nota SEO global, clics e impresiones de Search Console, errores 404 abiertos y notas a refrescar. Listo para entregar a un cliente.', 'rankstorm'); ?></p>
  <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-tools&rankstorm_report=1')); ?>"><?php esc_html_e('Abrir el informe', 'rankstorm'); ?></a></p>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>📉 <?php esc_html_e('Notas que pierden tráfico', 'rankstorm'); ?></h3>
  <?php if (!RankStorm_Tools::has_google()): ?>
  <p><?php esc_html_e('Conecta Google en la pantalla de Search Console para detectar las notas cuyo tráfico cae frente al periodo anterior.', 'rankstorm'); ?></p>
  <?php else: $cands = RankStorm_Tools::refresh_candidates(); ?>
  <?php if (!$cands): ?>
  <p><?php esc_html_e('Ninguna nota pierde un 30 % o más de sus clics frente al periodo anterior. Buen trabajo.', 'rankstorm'); ?></p>
  <?php else: ?>
  <p><?php esc_html_e('Estas notas caen en clics. «Refrescar» hace una revisión real: fecha de modificación a hoy, análisis SEO nuevo, comprobación de que sus enlaces e imágenes siguen vivos y, si la IA está conectada, una propuesta de título y descripción que tú apruebas antes de aplicar.', 'rankstorm'); ?></p>
  <table class="widefat striped"><thead><tr><th><?php esc_html_e('Nota', 'rankstorm'); ?></th><th><?php esc_html_e('Clics antes', 'rankstorm'); ?></th><th><?php esc_html_e('Clics ahora', 'rankstorm'); ?></th><th><?php esc_html_e('Caída', 'rankstorm'); ?></th><th></th></tr></thead>
  <tbody><?php foreach ($cands as $c): ?>
    <tr><td><a href="<?php echo esc_url(get_edit_post_link($c['post_id'])); ?>"><?php echo esc_html(get_the_title($c['post_id'])); ?></a></td>
    <td><?php echo intval($c['prev']); ?></td><td><?php echo intval($c['cur']); ?></td><td><strong><?php echo intval($c['drop']); ?>%</strong></td>
    <td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('rankstorm_tools'); ?>
      <input type="hidden" name="action" value="rankstorm_refresh"/>
      <input type="hidden" name="rankstorm_post" value="<?php echo intval($c['post_id']); ?>"/>
      <button type="submit" class="button button-small button-primary"><?php esc_html_e('Refrescar', 'rankstorm'); ?></button>
    </form></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <?php
  // Propuestas de IA pendientes de aprobación
  $prop_posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 20, 'meta_key' => '_rankstorm_proposal_title', 'orderby' => 'modified', 'order' => 'DESC']);
  foreach ($prop_posts as $pp): $info = get_post_meta($pp->ID, '_rankstorm_refresh_info', true); ?>
  <div style="border:1px solid #bfdbfe;background:#f0f7ff;border-radius:8px;padding:10px 12px;margin:10px 0">
    <strong><?php echo esc_html(get_the_title($pp)); ?></strong>
    <?php /* translators: %1$s: fecha de la última actualización. %2$d: nota SEO (de 0 a 100). %3$d: número de enlaces rotos. */ ?>
    <?php if (is_array($info)): ?> — <?php printf(esc_html__('refrescada el %1$s · nota %2$d/100 · enlaces rotos: %3$d', 'rankstorm'), esc_html($info['date'] ?? ''), intval($info['score'] ?? 0), count($info['broken'] ?? [])); ?><?php endif; ?><br>
    <?php esc_html_e('Título propuesto:', 'rankstorm'); ?> «<?php echo esc_html(get_post_meta($pp->ID, '_rankstorm_proposal_title', true)); ?>»<br>
    <?php esc_html_e('Descripción propuesta:', 'rankstorm'); ?> «<?php echo esc_html(get_post_meta($pp->ID, '_rankstorm_proposal_desc', true)); ?>»
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:8px">
      <?php wp_nonce_field('rankstorm_tools'); ?>
      <input type="hidden" name="action" value="rankstorm_proposal"/>
      <input type="hidden" name="rankstorm_post" value="<?php echo intval($pp->ID); ?>"/>
      <button type="submit" name="rankstorm_mode" value="apply" class="button button-small button-primary"><?php esc_html_e('Aplicar propuesta', 'rankstorm'); ?></button>
      <button type="submit" name="rankstorm_mode" value="discard" class="button button-small"><?php esc_html_e('Descartar', 'rankstorm'); ?></button>
    </form>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="rankstorm-block" style="max-width:900px;margin:12px 0">
  <h3>🚀 <?php esc_html_e('Discover, News y citabilidad por IA', 'rankstorm'); ?></h3>
  <p><?php esc_html_e('Dos notas por pieza: preparación para Google Discover y Google News (foto grande, titular con gancho sin clickbait, frescura) y «¿te puede citar la IA?» (respuestas concretas, datos citables y entidades claras). Son los diferenciadores de RankStorm frente a los análisis pensados solo en inglés.', 'rankstorm'); ?></p>
  <table class="widefat striped"><thead><tr><th><?php esc_html_e('Pieza reciente', 'rankstorm'); ?></th><th><?php esc_html_e('Discover/News', 'rankstorm'); ?></th><th><?php esc_html_e('Citable por IA', 'rankstorm'); ?></th><th><?php esc_html_e('Qué falta', 'rankstorm'); ?></th></tr></thead>
  <tbody>
  <?php foreach (get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 15, 'orderby' => 'modified', 'order' => 'DESC']) as $p):
      $ds = RankStorm_Tools::discover_score($p); $cs = RankStorm_Tools::cite_score($p);
      $badge = function($v){ $c = $v >= 80 ? '#067647;background:#dcfae6' : ($v >= 50 ? '#92400e;background:#fdf3d7' : '#9b1c1c;background:#fde8e8'); return '<span style="display:inline-block;padding:1px 8px;border-radius:8px;font-weight:700;color:' . $c . '">' . intval($v) . '/100</span>'; };
  ?>
    <tr><td><a href="<?php echo esc_url(get_edit_post_link($p->ID)); ?>"><?php echo esc_html(get_the_title($p)); ?></a></td>
    <td><?php echo $badge($ds['score']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Insignia construida por el plugin con el valor pasado por intval() y colores fijos. ?></td><td><?php echo $badge($cs['score']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Igual que la anterior. ?></td>
    <td><small><?php echo esc_html(implode(' · ', array_slice(array_merge($ds['notes'], $cs['notes']), 0, 3))); ?></small></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>

<?php
$rankstorm_counts_js = RankStorm_Tools::oneclick_counts();
wp_enqueue_script('rankstorm-tools', RANKSTORM_URL . 'assets/js/tools.js', [], RANKSTORM_VERSION, true);
wp_localize_script('rankstorm-tools', 'rankstormTools', ['ajaxurl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('rankstorm_tools'), 'total' => intval($rankstorm_counts_js['empty_meta'] + $rankstorm_counts_js['noalt']) + 4, 'i18n' => ['optimizeDone' => __('Optimización terminada.', 'rankstorm'), 'genericError' => __('Hubo un error: recarga la página y reinténtalo.', 'rankstorm'), 'oneclickDone' => __('Optimizar todo: cola completa procesada.', 'rankstorm'), 'networkError' => __('Error de red durante el proceso.', 'rankstorm'), 'altsGenerated' => __('textos alternativos generados. Recarga para ver la lista actualizada.', 'rankstorm')]]);
?>
