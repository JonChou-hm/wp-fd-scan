<?php if (!defined('ABSPATH')) exit;
// Informe imprimible: con «Imprimir / Guardar como PDF» el navegador
// genera el PDF del informe para clientes.
$opts = rankstorm_options();
$site_name = trim((string) ($opts['org_name_es'] ?? '')) ?: get_bloginfo('name');
$logo = !empty($opts['org_logo_url']) ? esc_url($opts['org_logo_url']) : get_site_icon_url(256);
?>
<div class="wrap">
  <div class="rankstorm-print-bar">
    <button class="button button-primary" onclick="window.print()">🖨️ <?php esc_html_e('Imprimir / Guardar como PDF', 'rankstorm'); ?></button>
    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-tools')); ?>"><?php esc_html_e('Volver a Herramientas', 'rankstorm'); ?></a>
  </div>

<?php
    // ---- Informe para clientes ----
    $scores = [];
    $recent = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'modified', 'order' => 'DESC']);
    if (class_exists('RankStorm_Analysis')){
        foreach ($recent as $p){ $an = RankStorm_Analysis::analyze($p); $scores[] = intval($an['score']); }
    }
    $avg = $scores ? round(array_sum($scores) / count($scores)) : 0;
    $gsc = null;
    if (class_exists('RankStorm_Google') && RankStorm_Google::connected()){
        $d = RankStorm_Google::data();
        $gsc = $d['gsc']['totals'] ?? null;
    }
    $log404 = (array) get_option('rankstorm_404_log', []);
    $refresh = class_exists('RankStorm_Tools') ? RankStorm_Tools::refresh_candidates() : [];
    $cann = class_exists('RankStorm_Tools') ? RankStorm_Tools::cannibalization() : [];
?>
  <div class="rankstorm-report">
    <?php if ($logo): ?><img src="<?php echo esc_url($logo); ?>" alt="" style="max-height:56px"><?php endif; ?>
    <?php /* translators: %s: nombre del sitio. */ ?>
    <h1><?php printf(esc_html__('Informe SEO — %s', 'rankstorm'), esc_html($site_name)); ?></h1>
    <p><?php echo esc_url(home_url('/')); ?> · <?php echo esc_html(wp_date('Y-m-d')); ?></p>
    <table>
      <tr><th><?php esc_html_e('Nota SEO global (últimas 50 piezas)', 'rankstorm'); ?></th><td><span class="rankstorm-big"><?php echo intval($avg); ?>/100</span></td></tr>
      <tr><th><?php esc_html_e('Contenidos publicados analizados', 'rankstorm'); ?></th><td><?php echo count($recent); ?></td></tr>
      <?php if ($gsc): ?>
      <tr><th><?php esc_html_e('Clics de Search Console (28 días)', 'rankstorm'); ?></th><td><?php echo esc_html(number_format_i18n(intval($gsc['clicks'] ?? 0))); ?></td></tr>
      <tr><th><?php esc_html_e('Impresiones (28 días)', 'rankstorm'); ?></th><td><?php echo esc_html(number_format_i18n(intval($gsc['impressions'] ?? 0))); ?></td></tr>
      <tr><th><?php esc_html_e('Posición media', 'rankstorm'); ?></th><td><?php echo esc_html(number_format_i18n(floatval($gsc['position'] ?? 0), 1)); ?></td></tr>
      <?php else: ?>
      <tr><th><?php esc_html_e('Search Console', 'rankstorm'); ?></th><td><?php esc_html_e('Sin conexión en este sitio: la sección de clics no se incluye.', 'rankstorm'); ?></td></tr>
      <?php endif; ?>
      <tr><th><?php esc_html_e('Errores 404 abiertos', 'rankstorm'); ?></th><td><?php echo count($log404); ?></td></tr>
      <tr><th><?php esc_html_e('Notas a refrescar (caída de tráfico)', 'rankstorm'); ?></th><td><?php echo count($refresh); ?></td></tr>
      <tr><th><?php esc_html_e('Palabras clave en canibalización', 'rankstorm'); ?></th><td><?php echo count($cann); ?></td></tr>
    </table>
    <?php if ($refresh): ?>
    <h2><?php esc_html_e('Notas a refrescar', 'rankstorm'); ?></h2>
    <table>
      <tr><th><?php esc_html_e('Contenido', 'rankstorm'); ?></th><th><?php esc_html_e('Clics antes', 'rankstorm'); ?></th><th><?php esc_html_e('Clics ahora', 'rankstorm'); ?></th><th><?php esc_html_e('Caída', 'rankstorm'); ?></th></tr>
      <?php foreach (array_slice($refresh, 0, 15) as $r): ?>
      <tr><td><?php echo esc_html(get_the_title($r['post_id'])); ?></td><td><?php echo intval($r['prev']); ?></td><td><?php echo intval($r['cur']); ?></td><td><?php echo intval($r['drop']); ?>%</td></tr>
      <?php endforeach; ?>
    </table>
    <?php /* translators: %s: versión de RankStorm. */ ?>
    <p class="description"><?php printf(esc_html__('Informe generado por RankStorm %s.', 'rankstorm'), esc_html(defined('RANKSTORM_VERSION') ? RANKSTORM_VERSION : '')); ?></p>
  </div>
<?php endif; ?>
</div>
