<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('SEO Meta', 'rankstorm'); ?></h1>
  <form method="post" action="options.php">
    <?php settings_fields('rankstorm_seo'); ?>
    <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="general"/>
    <table class="form-table" role="presentation">
      <tbody>
        <tr>
          <th scope="row"><?php esc_html_e('SEO de la Home (ruta /)', 'rankstorm'); ?></th>
          <td>
            <?php $sitename = get_bloginfo('name'); $tagline = get_bloginfo('description'); $homeurl = home_url('/'); $siteicon = get_site_icon_url(128); ?>
            <p><label><?php esc_html_e('Título Home', 'rankstorm'); ?><br/>
              <input type="text" class="regular-text" name="rankstorm_options[home_title]" value="<?php echo esc_attr(isset($opts['home_title'])?$opts['home_title']:''); ?>" placeholder="%%sitename%% %%sep%% %%tagline%%" />
            </label><br/><span class="description"><?php esc_html_e('Máximo recomendado: 60 caracteres (ideal entre 30 y 60), con la palabra clave principal del sitio, para un mejor posicionamiento.', 'rankstorm'); ?></span></p>
            <p><label><?php esc_html_e('Meta Descripción Home', 'rankstorm'); ?><br/>
              <textarea name="rankstorm_options[home_desc]" rows="3" class="large-text" placeholder="<?php esc_attr_e('Resumen de la portada...', 'rankstorm'); ?>"><?php echo esc_textarea(isset($opts['home_desc'])?$opts['home_desc']:''); ?></textarea>
            </label><br/><span class="description"><?php esc_html_e('Máximo recomendado: 160 caracteres (ideal entre 120 y 160): resume de qué va el sitio e incluye la palabra clave principal, para un mejor posicionamiento.', 'rankstorm'); ?></span></p>
            <p><label><?php esc_html_e('Imagen OG/Twitter (URL)', 'rankstorm'); ?><br/>
              <input type="url" class="regular-text" name="rankstorm_options[home_image_url]" value="<?php echo esc_attr(isset($opts['home_image_url'])?$opts['home_image_url']:''); ?>" placeholder="https://.../imagen.jpg" />
            </label></p>
            <p><strong><?php esc_html_e('Palabras clave (Home) — hasta 5', 'rankstorm'); ?></strong></p>
            <div class="rankstorm-home-kws" style="display:grid;grid-template-columns:repeat(5,minmax(120px,1fr));gap:8px;max-width:900px">
              <?php for($i=1;$i<=5;$i++): $k='home_kw'.$i; ?>
              <?php /* translators: %d: número de la keyword de la portada. */ ?>
              <input type="text" name="rankstorm_options[<?php echo esc_attr($k); ?>]" value="<?php echo esc_attr(isset($opts[$k])?$opts[$k]:''); ?>" placeholder="<?php printf(esc_attr__('keyword %d', 'rankstorm'), intval($i)); ?>"/>
              <?php endfor; ?>
            </div>

            <p class="description"><?php esc_html_e('La primera es la principal: procura que esté en el título y en la descripción de la portada. La portada no lleva slug propio: su dirección es la raíz del sitio.', 'rankstorm'); ?></p>
            <div id="rankstorm-home-serp" style="margin-top:12px">
              <div class="rankstorm-home-serp-toggle" style="margin:6px 0 8px; display:flex; gap:8px;">
                <label><input type="radio" name="rankstorm_home_view" value="desktop" checked> <?php esc_html_e('Desktop', 'rankstorm'); ?></label>
                <label><input type="radio" name="rankstorm_home_view" value="mobile"> <?php esc_html_e('Mobile', 'rankstorm'); ?></label>
              </div>
              <div class="rankstorm-serp-block" id="rankstorm-home-serp-block">
                <div class="snippet" style="display:flex;gap:12px;align-items:flex-start">
                  <div class="thumb" style="width:100px;height:100px;overflow:hidden;border-radius:12px;border:1px solid #e5e7eb;background:#eef2ff">
                    <img src="<?php echo esc_url($siteicon); ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block">
                  </div>
                  <div class="text">
                    <div class="title" style="font-size:18px;color:#1a0dab;margin-bottom:4px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo esc_html($sitename); ?></div>
                    <div class="url" style="font-size:14px;color:#006621;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?php echo esc_html($homeurl); ?></div>
                    <div class="desc" style="font-size:13px;color:#4b5563;margin-top:6px"><?php echo esc_html($tagline); ?></div>
                  </div>
                </div>
              </div>
              <div id="rankstorm-home-kw-checks" style="margin-top:8px;padding:10px;border:1px dashed #e5e7eb;border-radius:10px;background:#fcfcfd"></div>
            </div>

            <?php
            wp_enqueue_script('rankstorm-home-preview', RANKSTORM_URL . 'assets/js/home-preview.js', ['jquery'], RANKSTORM_VERSION, true);
            wp_localize_script('rankstorm-home-preview', 'rankstormHome', ['sitename' => $sitename, 'tagline' => $tagline, 'siteicon' => $siteicon, 'i18n' => ['checklist' => __('Checklist de keywords', 'rankstorm'), 'addKws' => __('Agrega palabras clave para la Home (máx. 5).', 'rankstorm'), 'inTitle' => __('en Título', 'rankstorm'), 'inDesc' => __('en Descripción', 'rankstorm')]]);
            ?>
          </td>
        </tr>

        <tr>
          <th scope="row"><?php esc_html_e('Perfiles sociales', 'rankstorm'); ?></th>
          <td style="display:grid;grid-template-columns:repeat(2,minmax(260px,1fr));gap:8px;max-width:920px">
            <label><?php esc_html_e('X (Twitter)', 'rankstorm'); ?><br><input type="text" name="rankstorm_options[social_x]" value="<?php echo esc_attr(isset($opts['social_x'])?$opts['social_x']:''); ?>" class="regular-text" placeholder="<?php esc_attr_e('@tuusuario o https://x.com/tuusuario', 'rankstorm'); ?>"></label>
            <label><?php esc_html_e('Facebook (página)', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_facebook]" value="<?php echo esc_attr(isset($opts['social_facebook'])?$opts['social_facebook']:''); ?>" class="regular-text" placeholder="https://facebook.com/tu-pagina"></label>
            <label><?php esc_html_e('Instagram', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_instagram]" value="<?php echo esc_attr(isset($opts['social_instagram'])?$opts['social_instagram']:''); ?>" class="regular-text" placeholder="https://instagram.com/usuario"></label>
            <label><?php esc_html_e('LinkedIn', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_linkedin]" value="<?php echo esc_attr(isset($opts['social_linkedin'])?$opts['social_linkedin']:''); ?>" class="regular-text" placeholder="https://linkedin.com/company/..."></label>
            <label><?php esc_html_e('YouTube', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_youtube]" value="<?php echo esc_attr(isset($opts['social_youtube'])?$opts['social_youtube']:''); ?>" class="regular-text" placeholder="https://youtube.com/@canal"></label>
            <label><?php esc_html_e('Pinterest', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_pinterest]" value="<?php echo esc_attr(isset($opts['social_pinterest'])?$opts['social_pinterest']:''); ?>" class="regular-text" placeholder="https://pinterest.com/usuario"></label>
            <label><?php esc_html_e('TikTok', 'rankstorm'); ?><br><input type="url" name="rankstorm_options[social_tiktok]" value="<?php echo esc_attr(isset($opts['social_tiktok'])?$opts['social_tiktok']:''); ?>" class="regular-text" placeholder="https://www.tiktok.com/@usuario"></label>
          </td>
        </tr>

        <tr>
          <th scope="row"><?php esc_html_e('Verificación Search Consoles', 'rankstorm'); ?></th>
          <td>
            <label><?php esc_html_e('Google:', 'rankstorm'); ?> <input type="text" name="rankstorm_options[google_verification]" value="<?php echo esc_attr(isset($opts['google_verification'])?$opts['google_verification']:''); ?>" class="regular-text" /></label><br/>
            <label><?php esc_html_e('Bing:', 'rankstorm'); ?> <input type="text" name="rankstorm_options[bing_verification]" value="<?php echo esc_attr(isset($opts['bing_verification'])?$opts['bing_verification']:''); ?>" class="regular-text" /></label><br/>
            <label><?php esc_html_e('Yandex:', 'rankstorm'); ?> <input type="text" name="rankstorm_options[yandex_verification]" value="<?php echo esc_attr(isset($opts['yandex_verification'])?$opts['yandex_verification']:''); ?>" class="regular-text" /></label><br/>
            <label><?php esc_html_e('Pinterest:', 'rankstorm'); ?> <input type="text" name="rankstorm_options[pinterest_verification]" value="<?php echo esc_attr(isset($opts['pinterest_verification'])?$opts['pinterest_verification']:''); ?>" class="regular-text" /></label>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Social meta (OG/Twitter)', 'rankstorm'); ?></th>
          <td><label><input type="checkbox" name="rankstorm_options[social_meta_enabled]" value="1" <?php checked(!isset($opts['social_meta_enabled']) || !empty($opts['social_meta_enabled'])); ?>> <?php esc_html_e('Habilitar salida OG/Twitter', 'rankstorm'); ?></label></td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Idioma del panel', 'rankstorm'); ?></th>
          <td><select name="rankstorm_options[panel_lang]">
            <?php $pl = $opts['panel_lang'] ?? 'auto'; ?>
            <option value="auto" <?php selected($pl, 'auto'); ?>><?php esc_html_e('Automático (el idioma del sitio)', 'rankstorm'); ?></option>
            <option value="es" <?php selected($pl, 'es'); ?>>Español</option>
            <option value="en" <?php selected($pl, 'en'); ?>>English</option>
          </select>
          <p class="description"><?php esc_html_e('El idioma en que se muestra el panel de RankStorm. Para sitios en inglés, elige English y todo el panel se verá en inglés aunque el resto de WordPress esté en otro idioma.', 'rankstorm'); ?></p></td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Imagen social por defecto', 'rankstorm'); ?></th>
          <td>
            <input type="url" class="regular-text" name="rankstorm_options[default_social_image]" value="<?php echo esc_attr(isset($opts['default_social_image'])?$opts['default_social_image']:''); ?>" placeholder="https://.../imagen-por-defecto.jpg" />
            <p class="description"><?php esc_html_e('Se pone automáticamente en Open Graph y Twitter cuando un artículo o página no tiene imagen social propia ni imagen destacada. La portada sigue usando su imagen de la Home si la tiene.', 'rankstorm'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('Tema del editor SEO', 'rankstorm'); ?></th>
          <td>
            <label><input type="checkbox" name="rankstorm_options[force_editor_ui]" value="1" <?php checked(!empty($opts['force_editor_ui'])); ?>> <?php esc_html_e('Forzar UI del metabox', 'rankstorm'); ?></label><br/>
            <label><?php esc_html_e('Color de acento:', 'rankstorm'); ?>
              <select name="rankstorm_options[accent]">
                <?php $acc = isset($opts['accent'])?$opts['accent']:'blue'; foreach (['blue'=>__('blue', 'rankstorm'),'purple'=>__('purple', 'rankstorm'),'green'=>__('green', 'rankstorm'),'red'=>__('red', 'rankstorm')] as $c=>$c_label){ echo '<option value="'.esc_attr($c).'" '. selected($acc,$c,false) .'>'.esc_html($c_label).'</option>'; } ?>
              </select>
            </label>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php esc_html_e('ALT automático', 'rankstorm'); ?></th>
          <td><label><input type="checkbox" name="rankstorm_options[enable_auto_alt]" value="1" <?php checked(!empty($opts['enable_auto_alt'])); ?>> <?php esc_html_e('Usar el título del post si falta el alt', 'rankstorm'); ?></label></td>
        </tr>
      </tbody>
    </table>
    <?php submit_button(__('Guardar cambios', 'rankstorm')); ?>
  </form>
</div>
