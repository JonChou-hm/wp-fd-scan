<?php if (!defined('ABSPATH')) exit;
if (!isset($opts) || !is_array($opts)) $opts = rankstorm_options();
$types = RankStorm_Local::types();
$days_es = ['monday' => __('Lunes', 'rankstorm'), 'tuesday' => __('Martes', 'rankstorm'), 'wednesday' => __('Miércoles', 'rankstorm'), 'thursday' => __('Jueves', 'rankstorm'), 'friday' => __('Viernes', 'rankstorm'), 'saturday' => __('Sábado', 'rankstorm'), 'sunday' => __('Domingo', 'rankstorm')];
$hours = is_array($opts['local_hours'] ?? null) ? $opts['local_hours'] : [];
$hours_row = function($prefix, $hours, $days_es){
    foreach ($days_es as $dk => $label){
        $h = $hours[$dk] ?? [];
        echo '<tr><td>' . esc_html($label) . '</td>'
            . '<td><input type="time" name="' . esc_attr($prefix) . '[' . esc_attr($dk) . '][open]" value="' . esc_attr($h['open'] ?? '') . '"></td>'
            . '<td><input type="time" name="' . esc_attr($prefix) . '[' . esc_attr($dk) . '][close]" value="' . esc_attr($h['close'] ?? '') . '"></td>'
            . '<td><label><input type="checkbox" name="' . esc_attr($prefix) . '[' . esc_attr($dk) . '][closed]" value="1" ' . checked(!empty($h['closed']), true, false) . '> ' . esc_html__('Cerrado', 'rankstorm') . '</label></td></tr>';
    }
};
?>
<div class='wrap'>
  <h1>RankStorm — <?php esc_html_e('SEO local', 'rankstorm'); ?></h1>
  <p style="max-width:900px"><?php esc_html_e('Los datos de tu negocio se fusionan con el marcado de tu organización (Schema.org) sin duplicar la entidad: la misma ficha pasa a ser también tu negocio local, con su dirección, su ubicación y su horario. Si dejas el nombre, el teléfono o el sitio en blanco, se usan los de la Organización (pantalla Schema).', 'rankstorm'); ?></p>

  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="local">
    <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
      <h3>🏪 <?php esc_html_e('Negocio principal', 'rankstorm'); ?></h3>
      <table class="form-table">
        <tr><th scope="row"><?php esc_html_e('Activar el SEO local', 'rankstorm'); ?></th>
          <td><label><input type="checkbox" name="rankstorm_options[local_enabled]" value="1" <?php checked(!empty($opts['local_enabled'])); ?>> <?php esc_html_e('Emitir el marcado de negocio local', 'rankstorm'); ?></label></td></tr>
        <tr><th scope="row"><?php esc_html_e('Tipo de negocio', 'rankstorm'); ?></th>
          <td><select name="rankstorm_options[local_type]">
            <?php $lt = $opts['local_type'] ?? 'LocalBusiness'; foreach ($types as $k => $label): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($lt, $k); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
          </select></td></tr>
        <tr><th scope="row"><?php esc_html_e('Nombre del negocio', 'rankstorm'); ?></th>
          <td><input type="text" class="regular-text" name="rankstorm_options[local_name]" value="<?php echo esc_attr($opts['local_name'] ?? ''); ?>" placeholder="<?php echo esc_attr($opts['org_name_es'] ?? ''); ?>"></td></tr>
        <tr><th scope="row"><?php esc_html_e('Teléfono', 'rankstorm'); ?></th>
          <td><input type="text" class="regular-text" name="rankstorm_options[local_phone]" value="<?php echo esc_attr($opts['local_phone'] ?? ''); ?>" placeholder="<?php echo esc_attr($opts['org_phone'] ?? ''); ?>"></td></tr>
        <tr><th scope="row"><?php esc_html_e('Sitio web', 'rankstorm'); ?></th>
          <td><input type="url" class="regular-text" name="rankstorm_options[local_url]" value="<?php echo esc_attr($opts['local_url'] ?? ''); ?>" placeholder="<?php echo esc_attr($opts['org_url'] ?? home_url('/')); ?>"></td></tr>
        <tr><th scope="row"><?php esc_html_e('Dirección (NAP)', 'rankstorm'); ?></th>
          <td>
            <input type="text" class="large-text" name="rankstorm_options[local_street]" value="<?php echo esc_attr($opts['local_street'] ?? ''); ?>" placeholder="<?php esc_attr_e('Calle y número', 'rankstorm'); ?>"><br>
            <input type="text" name="rankstorm_options[local_city]" value="<?php echo esc_attr($opts['local_city'] ?? ''); ?>" placeholder="<?php esc_attr_e('Ciudad', 'rankstorm'); ?>">
            <input type="text" name="rankstorm_options[local_region]" value="<?php echo esc_attr($opts['local_region'] ?? ''); ?>" placeholder="<?php esc_attr_e('Estado/Provincia', 'rankstorm'); ?>">
            <input type="text" name="rankstorm_options[local_postal]" value="<?php echo esc_attr($opts['local_postal'] ?? ''); ?>" placeholder="<?php esc_attr_e('Código postal', 'rankstorm'); ?>">
            <input type="text" name="rankstorm_options[local_country]" value="<?php echo esc_attr($opts['local_country'] ?? ''); ?>" placeholder="<?php esc_attr_e('País (US, DO…)', 'rankstorm'); ?>">
          </td></tr>
        <tr><th scope="row"><?php esc_html_e('Ubicación (geo)', 'rankstorm'); ?></th>
          <td>
            <input type="text" name="rankstorm_options[local_lat]" value="<?php echo esc_attr($opts['local_lat'] ?? ''); ?>" placeholder="<?php esc_attr_e('Latitud (40.7128)', 'rankstorm'); ?>">
            <input type="text" name="rankstorm_options[local_lng]" value="<?php echo esc_attr($opts['local_lng'] ?? ''); ?>" placeholder="<?php esc_attr_e('Longitud (-74.0060)', 'rankstorm'); ?>">
          </td></tr>
      </table>
      <h4><?php esc_html_e('Horario de apertura', 'rankstorm'); ?></h4>
      <table class="widefat striped" style="max-width:640px">
        <thead><tr><th><?php esc_html_e('Día', 'rankstorm'); ?></th><th><?php esc_html_e('Abre', 'rankstorm'); ?></th><th><?php esc_html_e('Cierra', 'rankstorm'); ?></th><th></th></tr></thead>
        <tbody><?php $hours_row('rankstorm_options[local_hours]', $hours, $days_es); ?></tbody>
      </table>
      <p class="description"><?php esc_html_e('Las redes sociales (sameAs) se toman de la Organización. Pinta esta sede donde quieras con el shortcode [rankstorm_sedes].', 'rankstorm'); ?></p>
      <?php submit_button(); ?>
    </div>
  </form>
