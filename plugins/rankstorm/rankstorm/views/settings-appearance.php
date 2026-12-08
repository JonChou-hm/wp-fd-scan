<?php if (!defined('ABSPATH')) exit; $o = rankstorm_options(); $v = function($k) use ($o){ return isset($o[$k]) ? $o[$k] : ''; }; ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Apariencia en buscadores', 'rankstorm'); ?></h1>
  <p class="description" style="max-width:760px"><?php echo wp_kses_post(__('Las plantillas se aplican cuando un contenido no tiene título o descripción propios. Variables: <code>%%title%%</code> título del contenido · <code>%%term%%</code> nombre del término · <code>%%name%%</code> autor · <code>%%search%%</code> búsqueda · <code>%%excerpt%%</code> extracto · <code>%%termdesc%%</code> descripción del término · <code>%%sitename%%</code> nombre del sitio · <code>%%tagline%%</code> descripción del sitio · <code>%%sep%%</code> separador.', 'rankstorm')); ?></p>
  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="appearance"/>
    <table class="form-table" role="presentation"><tbody>
      <tr>
        <th scope="row"><?php esc_html_e('Separador de títulos', 'rankstorm'); ?></th>
        <td>
          <?php $sep = $v('sep_char') !== '' ? $v('sep_char') : '–'; foreach (['–','-','|','•','»','·'] as $c): ?>
          <label style="margin-right:12px"><input type="radio" name="rankstorm_options[sep_char]" value="<?php echo esc_attr($c); ?>" <?php checked($sep, $c); ?>> <?php echo esc_html($c); ?></label>
          <?php endforeach; ?>
        </td>
      </tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Artículos', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_post]" value="<?php echo esc_attr($v('tpl_title_post')); ?>" placeholder="%%title%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Páginas', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_page]" value="<?php echo esc_attr($v('tpl_title_page')); ?>" placeholder="%%title%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Categorías', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_cat]" value="<?php echo esc_attr($v('tpl_title_cat')); ?>" placeholder="%%term%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Etiquetas', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_tag]" value="<?php echo esc_attr($v('tpl_title_tag')); ?>" placeholder="%%term%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Autor', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_author]" value="<?php echo esc_attr($v('tpl_title_author')); ?>" placeholder="%%name%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla título — Búsqueda', 'rankstorm'); ?></th><td><input type="text" class="large-text" name="rankstorm_options[tpl_title_search]" value="<?php echo esc_attr($v('tpl_title_search')); ?>" placeholder="Resultados: %%search%% %%sep%% %%sitename%%"></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla descripción — Artículos/Páginas', 'rankstorm'); ?></th><td><textarea class="large-text" rows="2" name="rankstorm_options[tpl_desc_post]" placeholder="%%excerpt%%"><?php echo esc_textarea($v('tpl_desc_post')); ?></textarea></td></tr>
      <tr><th scope="row"><?php esc_html_e('Plantilla descripción — Términos', 'rankstorm'); ?></th><td><textarea class="large-text" rows="2" name="rankstorm_options[tpl_desc_term]" placeholder="%%termdesc%%"><?php echo esc_textarea($v('tpl_desc_term')); ?></textarea></td></tr>
      <tr>
        <th scope="row"><?php esc_html_e('Migas de pan', 'rankstorm'); ?></th>
        <td>
          <?php /* translators: %s: el shortcode de las migas de pan. */ ?>
          <label><input type="checkbox" name="rankstorm_options[breadcrumbs_enabled]" value="1" <?php checked(!isset($o['breadcrumbs_enabled']) || !empty($o['breadcrumbs_enabled'])); ?>> <?php printf(wp_kses_post(__('Activar migas de pan (shortcode <code>%s</code>)', 'rankstorm')), '[rankstorm_breadcrumbs]'); ?></label><br/>
          <label><?php esc_html_e('Separador:', 'rankstorm'); ?> <input type="text" name="rankstorm_options[breadcrumb_sep]" value="<?php echo esc_attr($v('breadcrumb_sep') !== '' ? $v('breadcrumb_sep') : '»'); ?>" size="4"></label>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('Páginas de adjuntos', 'rankstorm'); ?></th>
        <td><label><input type="checkbox" name="rankstorm_options[attachment_redirect]" value="1" <?php checked(!empty($o['attachment_redirect'])); ?>> <?php esc_html_e('Redirigir la página de cada adjunto a su artículo (o al archivo) — recomendado', 'rankstorm'); ?></label></td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('Registro de 404', 'rankstorm'); ?></th>
        <td><label><input type="checkbox" name="rankstorm_options[log_404]" value="1" <?php checked(!isset($o['log_404']) || !empty($o['log_404'])); ?>> <?php esc_html_e('Registrar rutas no encontradas (se ven en el Panel y en Redirecciones & 404)', 'rankstorm'); ?></label></td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('Contenido en el feed RSS', 'rankstorm'); ?></th>
        <td>
          <label><?php esc_html_e('Antes de cada entrada', 'rankstorm'); ?><br><textarea class="large-text" rows="2" name="rankstorm_options[rss_before]" placeholder=""><?php echo esc_textarea($v('rss_before')); ?></textarea></label><br/>
          <label><?php esc_html_e('Después de cada entrada', 'rankstorm'); ?><br><textarea class="large-text" rows="2" name="rankstorm_options[rss_after]" placeholder="Publicado en %%sitename%%: %%postlink%%"><?php echo esc_textarea($v('rss_after')); ?></textarea></label>
          <p class="description"><?php echo wp_kses_post(__('Variables: <code>%%postlink%%</code> enlace al artículo · <code>%%sitename%%</code>.', 'rankstorm')); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('robots.txt — líneas extra', 'rankstorm'); ?></th>
        <td><textarea class="large-text" rows="3" name="rankstorm_options[robots_extra]" placeholder="Disallow: /wp-admin/"><?php echo esc_textarea($v('robots_extra')); ?></textarea>
        <p class="description"><?php esc_html_e('Se añaden al robots.txt virtual de WordPress (además de la línea del sitemap de RankStorm).', 'rankstorm'); ?></p></td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('IndexNow (Bing/Yandex)', 'rankstorm'); ?></th>
        <td>
          <label><input type="checkbox" name="rankstorm_options[indexnow_enabled]" value="1" <?php checked(!empty($o['indexnow_enabled'])); ?>> <?php esc_html_e('Avisar automáticamente al publicar contenido nuevo', 'rankstorm'); ?></label><br/>
          <label><?php esc_html_e('Clave API:', 'rankstorm'); ?> <input type="text" class="regular-text" name="rankstorm_options[indexnow_key]" value="<?php echo esc_attr($v('indexnow_key')); ?>" placeholder="tu-clave-indexnow"></label>
          <?php /* translators: %s: ruta de ejemplo del archivo con la clave (p. ej. /tu-clave.txt). */ ?>
          <p class="description"><?php printf(wp_kses_post(__('Genera una clave en indexnow.org y súbela también como archivo <code>%s</code> en la raíz de tu sitio.', 'rankstorm')), '/tu-clave.txt'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row">llms.txt</th>
        <?php /* translators: %s: ruta del archivo llms.txt. */ ?>
        <td><label><input type="checkbox" name="rankstorm_options[llms_enabled]" value="1" <?php checked(!isset($o['llms_enabled']) || !empty($o['llms_enabled'])); ?>> <?php printf(wp_kses_post(__('Publicar <code>%s</code> (resumen del sitio para modelos de lenguaje)', 'rankstorm')), '/llms.txt'); ?></label></td>
      </tr>
      <tr>
        <th scope="row"><?php esc_html_e('Tipo de organización (Schema)', 'rankstorm'); ?></th>
        <td>
          <select name="rankstorm_options[org_type]">
            <?php $ot = $v('org_type') !== '' ? $v('org_type') : 'Organization'; foreach (['Organization','LocalBusiness','NewsMediaOrganization','Corporation','NGO','EducationalOrganization'] as $t): ?>
            <option value="<?php echo esc_attr($t); ?>" <?php selected($ot, $t); ?>><?php echo esc_html($t); ?></option>
            <?php endforeach; ?>
          </select>
        </td>
      </tr>
    </tbody></table>
    <?php submit_button(__('Guardar apariencia', 'rankstorm')); ?>
  </form>
</div>
