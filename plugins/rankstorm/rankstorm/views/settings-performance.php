<?php if (!defined('ABSPATH')) exit; $o = rankstorm_options(); ?>
<div class="wrap">
  <h1>RankStorm PRO — <?php esc_html_e('Rendimiento SEO', 'rankstorm'); ?></h1>
  <p class="description" style="max-width:820px"><?php esc_html_e('Las métricas web esenciales (Core Web Vitals) influyen en el posicionamiento: Google premia las páginas que cargan rápido y no se mueven al cargar. Estas tres ayudas trabajan sobre el HTML que se sirve, sin tocar tu contenido. Todas vienen apagadas: actívalas solo si las quieres.', 'rankstorm'); ?></p>
  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="performance">
    <table class="form-table">
      <tr><th scope="row"><?php esc_html_e('Precarga de la imagen principal (LCP)', 'rankstorm'); ?></th>
        <td><label><input type="checkbox" name="rankstorm_options[perf_preload_lcp]" value="1" <?php checked(!empty($o['perf_preload_lcp'])); ?>> <?php esc_html_e('Activar', 'rankstorm'); ?></label>
        <p class="description"><?php esc_html_e('La imagen principal es lo primero grande que ve el visitante (el LCP). Precargarla le dice al navegador que la descargue antes que nada, así la página «pinta» antes y mejora la nota que Google usa para posicionar. Si otro plugin (como Jetpack Boost) ya precarga esa misma imagen, RankStorm se aparta y no la duplica.', 'rankstorm'); ?></p></td></tr>
      <tr><th scope="row"><?php esc_html_e('Prioridad única', 'rankstorm'); ?></th>
        <td><label><input type="checkbox" name="rankstorm_options[perf_unique_priority]" value="1" <?php checked(!empty($o['perf_unique_priority'])); ?>> <?php esc_html_e('Activar', 'rankstorm'); ?></label>
        <p class="description"><?php esc_html_e('Si varias imágenes piden «prioridad alta» a la vez (la principal, el logo, otras), compiten entre sí y la importante llega tarde. Esta ayuda deja una sola con prioridad alta —la principal— y baja las demás a prioridad normal.', 'rankstorm'); ?></p></td></tr>
      <tr><th scope="row"><?php esc_html_e('Dimensiones siempre (CLS)', 'rankstorm'); ?></th>
        <td><label><input type="checkbox" name="rankstorm_options[perf_dimensions]" value="1" <?php checked(!empty($o['perf_dimensions'])); ?>> <?php esc_html_e('Activar', 'rankstorm'); ?></label>
        <p class="description"><?php esc_html_e('Cuando una imagen no declara su ancho y alto, el texto salta de sitio al cargarla (el CLS) y Google lo penaliza. Esta ayuda añade el ancho y el alto que falten en las imágenes servidas, usando los datos reales de la biblioteca de medios.', 'rankstorm'); ?></p></td></tr>
    </table>
    <?php submit_button(__('Guardar rendimiento', 'rankstorm')); ?>
  </form>
</div>
