<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Schema (Organization)', 'rankstorm'); ?></h1>
  <p class="description"><?php esc_html_e('Formulario con Settings API/nonce para evitar “Enlace caducado”.', 'rankstorm'); ?></p>
  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="schema"/>
    <table class="form-table" role="presentation"><tbody>
      <tr><th scope="row"><?php esc_html_e('Nombre (ES)', 'rankstorm'); ?></th><td><input type="text" class="regular-text" name="rankstorm_options[org_name_es]" value="<?php echo esc_attr(isset($opts['org_name_es'])?$opts['org_name_es']:''); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Nombre (EN)', 'rankstorm'); ?></th><td><input type="text" class="regular-text" name="rankstorm_options[org_name_en]" value="<?php echo esc_attr(isset($opts['org_name_en'])?$opts['org_name_en']:''); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Nombre legal', 'rankstorm'); ?></th><td><input type="text" class="regular-text" name="rankstorm_options[org_legal_name]" value="<?php echo esc_attr(isset($opts['org_legal_name'])?$opts['org_legal_name']:''); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('URL oficial', 'rankstorm'); ?></th><td><input type="url" class="regular-text" name="rankstorm_options[org_url]" value="<?php echo esc_attr(isset($opts['org_url'])?$opts['org_url']:home_url('/')); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Logo (URL)', 'rankstorm'); ?></th><td><input type="url" class="regular-text" name="rankstorm_options[org_logo_url]" value="<?php echo esc_attr(isset($opts['org_logo_url'])?$opts['org_logo_url']:get_site_icon_url(256)); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Teléfono', 'rankstorm'); ?></th><td><input type="text" class="regular-text" name="rankstorm_options[org_phone]" value="<?php echo esc_attr(isset($opts['org_phone'])?$opts['org_phone']:''); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Correo de la empresa', 'rankstorm'); ?></th><td><input type="email" class="regular-text" name="rankstorm_options[org_email]" value="<?php echo esc_attr(isset($opts['org_email'])?$opts['org_email']:''); ?>"></td></tr>
      <tr><th scope="row"><?php esc_html_e('sameAs (redes)', 'rankstorm'); ?><br><small><?php esc_html_e('una por línea', 'rankstorm'); ?></small></th><td><textarea class="large-text" rows="4" name="rankstorm_options[org_sameas]"><?php echo esc_textarea(isset($opts['org_sameas'])?$opts['org_sameas']:''); ?></textarea></td></tr>
    </tbody></table>
    <?php submit_button(__('Guardar Schema', 'rankstorm')); ?>
  </form>
</div>
