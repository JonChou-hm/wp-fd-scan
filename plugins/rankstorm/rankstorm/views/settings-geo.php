<?php if (!defined('ABSPATH')) exit;
if (!isset($opts) || !is_array($opts)) $opts = rankstorm_options();
$answer = RankStorm_Tools::answer_bots();
$training = RankStorm_Tools::training_bots();
$blocked_answer = (array) ($opts['geo_blocked_answer'] ?? []);
$blocked_training = (array) ($opts['geo_blocked_training'] ?? []);
$llms_types = (isset($opts['llms_post_types']) && is_array($opts['llms_post_types']) && $opts['llms_post_types']) ? $opts['llms_post_types'] : ['page', 'post'];
$llms_taxes = (isset($opts['llms_taxonomies']) && is_array($opts['llms_taxonomies'])) ? $opts['llms_taxonomies'] : ['category'];
$physical_robots = file_exists(ABSPATH . 'robots.txt');
?>
<div class='wrap'>
  <h1>RankStorm — <?php esc_html_e('GEO: visibilidad en las respuestas de la IA', 'rankstorm'); ?></h1>
  <p style="max-width:900px"><?php esc_html_e('GEO (Generative Engine Optimization) controla cómo la IA ve y usa tu sitio: qué mapa de contenido le ofreces (llms.txt), si el plugin completa solo el SEO de las piezas nuevas y qué rastreadores pueden entrar. Por defecto todo está permitido: bloquear los motores de respuesta puede dejar tu sitio fuera de las respuestas de ChatGPT, Perplexity o Claude.', 'rankstorm'); ?></p>

  <?php if ($physical_robots): ?>
  <div class="notice notice-warning" style="padding:10px;margin:10px 0;max-width:900px">
    <?php esc_html_e('Este sitio tiene un archivo robots.txt físico en el servidor: ese archivo manda y las reglas de este panel no se aplicarán hasta que lo retires o lo edites a mano.', 'rankstorm'); ?>
  </div>
  <?php endif; ?>
  <?php if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()): ?>
  <div class="notice notice-info" style="padding:10px;margin:10px 0;max-width:900px">
    <?php printf(esc_html__('Yoast SEO o Rank Math está gobernando el SEO del sitio, así que RankStorm no añade sus reglas al robots.txt (el llms.txt sí se sigue sirviendo).', 'rankstorm')); ?>
  </div>
  <?php endif; ?>

  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="geo">

    <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
      <h3>🗺️ <?php esc_html_e('llms.txt: el mapa de tu sitio para la IA', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Publica en /llms.txt un mapa curado y legible por IA de tu contenido, para ayudar a los asistentes a encontrar y entender lo que tu sitio quiere ofrecer. Se genera solo y se regenera al publicar o al cambiar estos ajustes.', 'rankstorm'); ?></p>
      <p><label><input type="checkbox" name="rankstorm_options[llms_enabled]" value="1" <?php checked(!isset($opts['llms_enabled']) || !empty($opts['llms_enabled'])); ?>> <?php esc_html_e('Servir el archivo llms.txt', 'rankstorm'); ?></label>
      &nbsp; <a href="<?php echo esc_url(home_url('/llms.txt')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Ver tu llms.txt', 'rankstorm'); ?></a></p>
      <p><strong><?php esc_html_e('Tipos de contenido incluidos', 'rankstorm'); ?></strong></p>
      <?php foreach (get_post_types(['public' => true], 'objects') as $pt): if (in_array($pt->name, ['attachment'], true)) continue; ?>
      <label style="display:inline-block;margin:0 14px 6px 0"><input type="checkbox" name="rankstorm_options[llms_post_types][]" value="<?php echo esc_attr($pt->name); ?>" <?php checked(in_array($pt->name, $llms_types, true)); ?>> <?php echo esc_html($pt->labels->name); ?></label>
      <?php endforeach; ?>
      <p><strong><?php esc_html_e('Taxonomías incluidas', 'rankstorm'); ?></strong></p>
      <?php foreach (get_taxonomies(['public' => true], 'objects') as $tx): ?>
      <label style="display:inline-block;margin:0 14px 6px 0"><input type="checkbox" name="rankstorm_options[llms_taxonomies][]" value="<?php echo esc_attr($tx->name); ?>" <?php checked(in_array($tx->name, $llms_taxes, true)); ?>> <?php echo esc_html($tx->labels->name); ?></label>
      <?php endforeach; ?>
      <p><label><input type="checkbox" name="rankstorm_options[llms_include_desc]" value="1" <?php checked(!empty($opts['llms_include_desc'])); ?>> <?php esc_html_e('Incluir la descripción de cada pieza junto a su enlace', 'rankstorm'); ?></label></p>
    </div>


    <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
      <h3>💬 <?php esc_html_e('Motores de respuesta (answer engines)', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Son los rastreadores que traen tus páginas para que ChatGPT, Perplexity y Claude puedan citar tu sitio en sus respuestas. Permitidos por defecto.', 'rankstorm'); ?></p>
      <p><label><input type="checkbox" name="rankstorm_options[geo_block_answer_all]" value="1" <?php checked(!empty($opts['geo_block_answer_all'])); ?>> <strong><?php esc_html_e('Bloquear todos', 'rankstorm'); ?></strong></label></p>
      <?php foreach ($answer as $key => $row): ?>
      <p style="margin:4px 0 4px 18px"><label>
        <input type="checkbox" name="rankstorm_options[geo_blocked_answer][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $blocked_answer, true)); ?>>
        <?php echo esc_html($row['label']); ?> — <code><?php echo esc_html(implode(', ', $row['agents'])); ?></code>
      </label></p>
      <?php endforeach; ?>
    </div>

    <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
      <h3>🏋️ <?php esc_html_e('Rastreadores de entrenamiento (training crawlers)', 'rankstorm'); ?></h3>
      <p><?php esc_html_e('Son los que recogen contenido para entrenar modelos. Bloquearlos mantiene tu contenido fuera de ese entrenamiento. Ojo: bloquear Google-Extended también deja tu sitio fuera de las respuestas de la app de Gemini. Permitidos por defecto.', 'rankstorm'); ?></p>
      <p><label><input type="checkbox" name="rankstorm_options[geo_block_training_all]" value="1" <?php checked(!empty($opts['geo_block_training_all'])); ?>> <strong><?php esc_html_e('Bloquear todos', 'rankstorm'); ?></strong></label></p>
      <?php foreach ($training as $key => $row): ?>
      <p style="margin:4px 0 4px 18px"><label>
        <input type="checkbox" name="rankstorm_options[geo_blocked_training][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $blocked_training, true)); ?>>
        <?php echo esc_html($row['label']); ?> — <code><?php echo esc_html(implode(', ', $row['agents'])); ?></code>
      </label></p>
      <?php endforeach; ?>
      <p><a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Ver tu robots.txt', 'rankstorm'); ?></a></p>
    </div>

    <?php submit_button(); ?>
  </form>
</div>
