<?php if (!defined('ABSPATH')) exit; $o=rankstorm_options(); ?>
<div class="wrap"><h1><?php esc_html_e('Indexación', 'rankstorm'); ?></h1>
<form method="post" action="options.php">
  <?php settings_fields('rankstorm_seo'); ?>
  <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="indexing"/>
  <table class="form-table"><tbody>
    <tr><th scope="row"><?php esc_html_e('Noindex en páginas de archivo', 'rankstorm'); ?></th><td><label><input type="checkbox" name="rankstorm_options[noindex_archives]" value="1" <?php checked(!empty($o['noindex_archives'])); ?>> <?php esc_html_e('Categorías, etiquetas, autor, fecha', 'rankstorm'); ?></label></td></tr>
    <tr><th scope="row"><?php esc_html_e('Noindex en paginación', 'rankstorm'); ?></th><td><label><input type="checkbox" name="rankstorm_options[noindex_paged]" value="1" <?php checked(!empty($o['noindex_paged'])); ?>> /page/2, /page/3…</label></td></tr>
    <tr><th scope="row"><?php esc_html_e('Noindex en búsqueda', 'rankstorm'); ?></th><td><label><input type="checkbox" name="rankstorm_options[noindex_search]" value="1" <?php checked(!empty($o['noindex_search'])); ?>> /?s=</label></td></tr>
    <tr><th scope="row"><?php esc_html_e('Desactivar archivos de autor', 'rankstorm'); ?></th><td><label><input type="checkbox" name="rankstorm_options[disable_author_archives]" value="1" <?php checked(!empty($o['disable_author_archives'])); ?>> <?php esc_html_e('Redirigir a Home', 'rankstorm'); ?></label></td></tr>
  </tbody></table>
  <?php submit_button(__('Guardar cambios', 'rankstorm')); ?>
</form>
</div>
