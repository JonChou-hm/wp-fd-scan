<?php if (!defined('ABSPATH')) exit; $rows = get_option('rankstorm_redirects', []); if(!is_array($rows)) $rows=[]; $prefill = isset($_GET['rankstorm_from']) ? sanitize_text_field(wp_unslash($_GET['rankstorm_from'])) : ''; ?>
<div class="wrap"><h1><?php esc_html_e('Redirecciones & 404', 'rankstorm'); ?></h1>
<?php if (isset($_GET['rankstorm_notice']) && $_GET['rankstorm_notice'] === 'log_cleared'): ?>
<div class="notice notice-success" style="padding:10px;margin:12px 0"><?php esc_html_e('Registro de 404 vaciado.', 'rankstorm'); ?></div>
<?php endif; ?>
<?php if (isset($_GET['rankstorm_tool_msg']) && $_GET['rankstorm_tool_msg'] === '404_redirect_ok'): ?>
<div class="notice notice-success" style="padding:10px;margin:12px 0"><?php esc_html_e('Redirección creada desde el registro 404 y entrada retirada del registro.', 'rankstorm'); ?></div>
<?php endif; ?>
<form method="post" action="options.php">
  <?php settings_fields('rankstorm_redirects'); ?>
  <table class="widefat striped" style="max-width:980px">
    <thead><tr><th><?php esc_html_e('De (path)', 'rankstorm'); ?></th><th><?php esc_html_e('A (URL destino)', 'rankstorm'); ?></th><th><?php esc_html_e('Código', 'rankstorm'); ?></th><th style="width:90px"><span class="screen-reader-text"><?php esc_html_e('Quitar', 'rankstorm'); ?></span></th></tr></thead>
    <tbody id="rankstorm-redirects-body">
      <?php if (!$rows){ $rows=[['from'=>'/viejo-articulo','to'=>home_url('/nuevo-articulo'),'code'=>301]]; } ?>
      <?php foreach ($rows as $i=>$r): ?>
      <tr class="rankstorm-redirect-row">
        <td><input type="text" name="rankstorm_redirects[<?php echo intval($i); ?>][from]" value="<?php echo esc_attr($r['from']); ?>" class="regular-text" placeholder="/ruta-vieja"/></td>
        <td><input type="url" name="rankstorm_redirects[<?php echo intval($i); ?>][to]" value="<?php echo esc_attr($r['to']); ?>" class="regular-text" placeholder="<?php echo esc_attr(home_url('/')); ?>"/></td>
        <td><select name="rankstorm_redirects[<?php echo intval($i); ?>][code]"><?php foreach([301,302,307,308] as $c){ echo '<option value="'.intval($c).'" '. selected(intval($r['code']),$c,false) .'>'.intval($c).'</option>'; } ?></select></td>
        <td><button type="button" class="button-link rankstorm-redirect-remove"><?php esc_html_e('Quitar', 'rankstorm'); ?></button></td>
      </tr>
      <?php endforeach; ?>
      <tr class="rankstorm-redirect-row">
        <td><input type="text" name="rankstorm_redirects[<?php echo count($rows); ?>][from]" value="<?php echo esc_attr($prefill); ?>" class="regular-text" placeholder="/otra-ruta"/></td>
        <td><input type="url" name="rankstorm_redirects[<?php echo count($rows); ?>][to]" value="" class="regular-text" placeholder="<?php echo esc_attr(home_url('/')); ?>"/></td>
        <td><select name="rankstorm_redirects[<?php echo count($rows); ?>][code]"><?php foreach([301,302,307,308] as $c){ echo '<option value="'.intval($c).'">'.intval($c).'</option>'; } ?></select></td>
        <td><button type="button" class="button-link rankstorm-redirect-remove"><?php esc_html_e('Quitar', 'rankstorm'); ?></button></td>
      </tr>
    </tbody>
  </table>
  <p><button type="button" class="button" id="rankstorm-redirect-add"><?php esc_html_e('Añadir otra redirección', 'rankstorm'); ?></button></p>
  <?php submit_button(__('Guardar redirecciones', 'rankstorm')); ?>
</form>
<p class="description"><?php esc_html_e('Coincidencia por ruta normalizada: la barra final, la codificación y la cadena de consulta no rompen la redirección. Para quitar una, usa su botón «Quitar» (o vacía su campo «De») y guarda.', 'rankstorm'); ?></p>
<?php
wp_enqueue_script('rankstorm-redirects', RANKSTORM_URL . 'assets/js/redirects.js', [], RANKSTORM_VERSION, true);
wp_localize_script('rankstorm-redirects', 'rankstormRedirects', ['from' => '/otra-ruta', 'to' => home_url('/'), 'remove' => __('Quitar', 'rankstorm'), 'codes' => [301, 302, 307, 308], 'next' => intval(count($rows) + 1)]);
?>

<hr/>
<h2><?php esc_html_e('Registro de errores 404', 'rankstorm'); ?></h2>
<?php $log = get_option('rankstorm_404_log', []); if (!is_array($log)) $log = []; uasort($log, function($a,$b){ return intval($b['hits'] ?? 0) - intval($a['hits'] ?? 0); }); ?>
<?php if (!$log): ?>
<p><?php esc_html_e('Todavía no hay errores 404 registrados. Cuando un visitante llegue a una página inexistente, aparecerá aquí.', 'rankstorm'); ?></p>
<?php else: ?>
<table class="widefat striped" style="max-width:980px">
  <thead><tr><th><?php esc_html_e('Ruta', 'rankstorm'); ?></th><th><?php esc_html_e('Visitas', 'rankstorm'); ?></th><th><?php esc_html_e('Primera vez', 'rankstorm'); ?></th><th><?php esc_html_e('Última vez', 'rankstorm'); ?></th><th><?php esc_html_e('Referencia', 'rankstorm'); ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($log as $path => $e): ?>
    <tr>
      <td><code><?php echo esc_html($path); ?></code></td>
      <td><?php echo intval($e['hits']); ?></td>
      <td><?php echo esc_html($e['first'] ?? ''); ?></td>
      <td><?php echo esc_html($e['last'] ?? ''); ?></td>
      <td><?php echo !empty($e['ref']) ? '<a href="'. esc_url($e['ref']) .'" target="_blank" rel="noopener">' . esc_html__('origen', 'rankstorm') . '</a>' : '—'; ?></td>
      <td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:4px;align-items:center">
        <?php wp_nonce_field('rankstorm_tools'); ?>
        <input type="hidden" name="action" value="rankstorm_404_redirect"/>
        <input type="hidden" name="rankstorm_path" value="<?php echo esc_attr($path); ?>"/>
        <input type="text" name="rankstorm_to" class="regular-text" style="max-width:220px" placeholder="/destino/" required>
        <button type="submit" class="button button-small button-primary"><?php esc_html_e('Redirigir en un clic', 'rankstorm'); ?></button>
      </form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px">
  <?php wp_nonce_field('rankstorm_404clear'); ?>
  <input type="hidden" name="action" value="rankstorm_404clear"/>
  <button type="submit" class="button"><?php esc_html_e('Vaciar registro de 404', 'rankstorm'); ?></button>
</form>
<?php endif; ?>
</div>
