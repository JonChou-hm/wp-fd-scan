<?php if (!defined('ABSPATH')) exit; $rows = get_option('rankstorm_autolinks', []); if (!is_array($rows)) $rows = []; ?>
<div class="wrap">
  <h1>RankStorm PRO — <?php esc_html_e('Enlaces internos automáticos', 'rankstorm'); ?></h1>
  <p class="description" style="max-width:820px"><?php echo wp_kses_post(__('Cada regla enlaza una frase con una URL interna en todos los artículos y páginas. Se aplica <strong>al mostrar</strong> el contenido (no reescribe tu base de datos), con estos cuidados: nunca dentro de otros enlaces, titulares ni código; nunca hacia el mismo artículo; máximo configurable por regla; y cada artículo puede desactivarlo en su metabox (Avanzado). El <strong>modo manual</strong> sigue disponible dentro de cada artículo con el Asistente de enlace interno.', 'rankstorm')); ?></p>
  <form method="post" action="options.php" style="margin-bottom:18px">
    <?php settings_fields('rankstorm_links_cap'); ?>
    <label><strong><?php esc_html_e('Auto-enlaces por artículo (tope global):', 'rankstorm'); ?></strong>
    <select name="rankstorm_autolinks_per_post">
      <option value="1" <?php selected(RankStorm_Autolinks::per_post_cap(), 1); ?>>1</option>
      <option value="2" <?php selected(RankStorm_Autolinks::per_post_cap(), 2); ?>>2</option>
    </select></label>
    <p class="description" style="max-width:820px"><?php esc_html_e('Es el máximo total de enlaces automáticos que se insertan en cada artículo, sumando todas las reglas. Además, un mismo destino (URL) nunca se enlaza dos veces dentro del mismo artículo, aunque dos frases distintas apunten a él. El máximo por frase de cada regla se mantiene.', 'rankstorm'); ?></p>
    <?php submit_button(__('Guardar cantidad', 'rankstorm'), 'secondary'); ?>
  </form>
  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_links'); ?>
    <table class="widefat striped" style="max-width:980px">
      <thead><tr><th style="width:30%"><?php esc_html_e('Frase a enlazar', 'rankstorm'); ?></th><th><?php esc_html_e('URL destino', 'rankstorm'); ?></th><th style="width:110px"><?php esc_html_e('Máx. por artículo', 'rankstorm'); ?></th><th style="width:90px"><span class="screen-reader-text"><?php esc_html_e('Quitar', 'rankstorm'); ?></span></th></tr></thead>
      <tbody id="rankstorm-autolinks-body">
      <?php foreach ($rows as $i => $r): ?>
        <tr class="rankstorm-autolink-row">
          <td><input type="text" class="widefat" name="rankstorm_autolinks[<?php echo intval($i); ?>][phrase]" value="<?php echo esc_attr($r['phrase'] ?? ''); ?>" placeholder="<?php esc_attr_e('ej. seo local', 'rankstorm'); ?>"></td>
          <td><input type="url" class="widefat" name="rankstorm_autolinks[<?php echo intval($i); ?>][url]" value="<?php echo esc_attr($r['url'] ?? ''); ?>" placeholder="<?php echo esc_attr(home_url('/')); ?>"></td>
          <td><input type="number" min="1" max="5" name="rankstorm_autolinks[<?php echo intval($i); ?>][max]" value="<?php echo intval($r['max'] ?? 1); ?>"></td>
          <td><button type="button" class="button-link rankstorm-autolink-remove"><?php esc_html_e('Quitar', 'rankstorm'); ?></button></td>
        </tr>
      <?php endforeach; ?>
      <?php $n = count($rows); for ($k = 0; $k < 2; $k++): $i = $n + $k; ?>
        <tr class="rankstorm-autolink-row">
          <td><input type="text" class="widefat" name="rankstorm_autolinks[<?php echo intval($i); ?>][phrase]" value="" placeholder="<?php esc_attr_e('nueva frase', 'rankstorm'); ?>"></td>
          <td><input type="url" class="widefat" name="rankstorm_autolinks[<?php echo intval($i); ?>][url]" value="" placeholder="<?php echo esc_attr(home_url('/')); ?>"></td>
          <td><input type="number" min="1" max="5" name="rankstorm_autolinks[<?php echo intval($i); ?>][max]" value="1"></td>
          <td><button type="button" class="button-link rankstorm-autolink-remove"><?php esc_html_e('Quitar', 'rankstorm'); ?></button></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table>
    <p><button type="button" class="button" id="rankstorm-autolink-add"><?php esc_html_e('Añadir otra regla', 'rankstorm'); ?></button></p>
    <?php submit_button(__('Guardar reglas de enlaces', 'rankstorm')); ?>
  </form>
  <p class="description"><?php esc_html_e('Para eliminar una regla, vacía su frase y guarda. Consejo: usa frases específicas (2–4 palabras) y un máximo de 1–2 por artículo para que el enlazado se vea natural.', 'rankstorm'); ?></p>
</div>
<?php
wp_enqueue_script('rankstorm-autolinks', RANKSTORM_URL . 'assets/js/autolinks.js', [], RANKSTORM_VERSION, true);
wp_localize_script('rankstorm-autolinks', 'rankstormAutolinks', ['phrase' => __('nueva frase', 'rankstorm'), 'url' => home_url('/'), 'remove' => __('Quitar', 'rankstorm'), 'next' => intval(count($rows) + 2)]);
?>
