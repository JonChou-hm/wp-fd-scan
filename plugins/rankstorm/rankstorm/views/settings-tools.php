<?php if (!defined('ABSPATH')) exit; ?>
<div class='wrap'>
  <h1>RankStorm — <?php esc_html_e('Herramientas', 'rankstorm'); ?></h1>

<?php if (isset($_GET['rankstorm_notice'])): $n = sanitize_text_field($_GET['rankstorm_notice']); $code = isset($_GET['rankstorm_code'])? intval($_GET['rankstorm_code']) : 0; $cnt = isset($_GET['rankstorm_count'])? intval($_GET['rankstorm_count']) : 0; ?>
  <div class="notice <?php echo in_array($n, ['ping_ok','cache_cleared','import_done'], true) ? 'notice-success' : 'notice-error'; ?>" style="padding:10px;border-radius:8px;margin:10px 0">
    <?php /* translators: %d: código de estado HTTP del ping. */ ?>
    <?php if ($n==='ping_ok'): ?><?php printf(esc_html__('Ping enviado correctamente (HTTP %d).', 'rankstorm'), intval($code)); ?><?php endif; ?>
    <?php /* translators: %d: código de estado HTTP del ping. */ ?>
    <?php if ($n==='ping_fail'): ?><?php printf(esc_html__('No se pudo completar el ping (HTTP %d).', 'rankstorm'), intval($code)); ?><?php endif; ?>
    <?php if ($n==='cache_cleared'): ?><?php esc_html_e('Cachés internas limpiadas.', 'rankstorm'); ?><?php endif; ?>
    <?php /* translators: %d: número de contenidos que recibieron metadatos. */ ?>
    <?php if ($n==='import_done'): ?><?php printf(esc_html(_n('Importación terminada: %d contenido recibió metadatos del plugin anterior.', 'Importación terminada: %d contenidos recibieron metadatos del plugin anterior.', $cnt, 'rankstorm')), intval($cnt)); ?><?php endif; ?>
  </div>
<?php endif; ?>

  <div class="rankstorm-block" style="max-width:900px;margin:12px 0">
    <h3>🔍 <?php esc_html_e('Auditoría SEO + Core Web Vitals', 'rankstorm'); ?></h3>
    <p><?php esc_html_e('Escanea duplicados (title, descriptions, OG/Twitter, canonical, robots), revisa JSON‑LD y consulta LCP/CLS/TBT con PageSpeed.', 'rankstorm'); ?></p>
    <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=rankstorm-audit')); ?>"><?php esc_html_e('Ir a Auditoría', 'rankstorm'); ?></a></p>
  </div>

  <h2><?php esc_html_e('Utilidades', 'rankstorm'); ?></h2>
  <div class="rankstorm-block" style="max-width:900px">
    <p><?php esc_html_e('IndexNow avisa a Bing, Yandex y los demás buscadores del protocolo de que tu portada y tu sitemap cambiaron. Google y Bing retiraron sus servicios de ping en 2023, por eso ya no hay botones separados.', 'rankstorm'); ?></p>
    <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline-block;margin-right:10px">
      <?php wp_nonce_field('rankstorm_ping'); ?>
      <input type="hidden" name="action" value="rankstorm_ping"/>
      <button type="submit" class="button button-primary"><?php esc_html_e('Avisar a los buscadores (IndexNow)', 'rankstorm'); ?></button>
    </form>
    <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline-block;margin-right:10px">
      <?php wp_nonce_field('rankstorm_cache'); ?>
      <input type="hidden" name="action" value="rankstorm_cache"/>
      <button type="submit" class="button"><?php esc_html_e('Limpiar cachés', 'rankstorm'); ?></button>
    </form>
  </div>

  <h2>🤖 <?php esc_html_e('Inteligencia artificial (con tu clave)', 'rankstorm'); ?></h2>
  <div class="rankstorm-block" style="max-width:900px">
    <p><?php esc_html_e('Usa la IA que quieras con tu propia clave: Google Gemini, OpenAI (ChatGPT) o Anthropic (Claude), o cualquier endpoint compatible con OpenAI. Genera títulos, descripciones, keywords y textos ALT desde el editor. El gasto lo pagas tú a tu proveedor (con un modelo económico sale a centavos al mes) y RankStorm lo mide en tokens con un tope mensual.', 'rankstorm'); ?></p>
    <p><?php esc_html_e('Puedes guardar la clave de varios proveedores a la vez y ordenar su uso: un principal y hasta dos de respaldo. Si el principal falla, la generación pasa sola al siguiente y el aviso del editor te dice qué proveedor respondió.', 'rankstorm'); ?></p>
    <p style="background:#f0f7ff;border:1px solid #bfdbfe;border-radius:8px;padding:10px 12px;max-width:760px">💰 <strong><?php esc_html_e('Tú controlas el presupuesto, sin sorpresas:', 'rankstorm'); ?></strong> <?php esc_html_e('con un modelo económico, generar el SEO completo de un artículo (título, descripción, keywords y ALT) cuesta menos de una décima de centavo. Un sitio que publica 100 artículos al mes gasta unos 4 centavos; incluso a 60 artículos diarios el gasto ronda US$1 al mes. Y con el tope de tokens de abajo, la IA se detiene sola al llegar a tu límite.', 'rankstorm'); ?></p>
    <?php $aiu = class_exists('RankStorm_AI') ? RankStorm_AI::usage() : ['prompt'=>0,'completion'=>0,'calls'=>0]; $aicap = isset($opts['ai_monthly_cap']) ? intval($opts['ai_monthly_cap']) : 2000000; ?>
    <form method="post" action="options.php">
      <?php settings_fields('rankstorm_seo'); ?>
      <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="tools">
      <table class="form-table">
        <tr><th scope="row"><?php esc_html_e('Activar la IA', 'rankstorm'); ?></th>
          <td><label><input type="checkbox" name="rankstorm_options[ai_enabled]" value="1" <?php checked(!empty($opts['ai_enabled'])); ?>> <?php esc_html_e('Mostrar los botones de IA en el editor', 'rankstorm'); ?></label></td></tr>
        <tr><th scope="row"><?php esc_html_e('Proveedor principal', 'rankstorm'); ?></th>
          <td><select name="rankstorm_options[ai_provider]" id="rankstorm_ai_provider">
            <?php $aiprov = $opts['ai_provider'] ?? 'custom'; foreach (RankStorm_AI::providers() as $pkey => $pinfo){ ?>
              <option value="<?php echo esc_attr($pkey); ?>" <?php selected($aiprov, $pkey); ?>><?php echo esc_html($pinfo['label']); ?></option>
            <?php } ?>
          </select>
          <p class="description"><?php esc_html_e('La lista va de la IA más económica a la más cara. Al elegir un proveedor se rellenan solos el endpoint y el modelo económico recomendado; con «Personalizado» escribes los tuyos.', 'rankstorm'); ?></p></td></tr>
        <?php foreach ([1, 2] as $rankstorm_bn): $rankstorm_bk = 'ai_backup' . $rankstorm_bn; $rankstorm_bv = $opts[$rankstorm_bk] ?? ''; ?>
        <tr><th scope="row"><?php
        /* translators: %d: backup provider number (1 or 2). */
        printf(esc_html__('Proveedor de respaldo %d', 'rankstorm'), esc_html($rankstorm_bn)); ?></th>
          <td><select name="rankstorm_options[<?php echo esc_attr($rankstorm_bk); ?>]">
            <option value="" <?php selected($rankstorm_bv, ''); ?>><?php esc_html_e('Ninguno', 'rankstorm'); ?></option>
            <?php foreach (RankStorm_AI::providers() as $pkey => $pinfo){ ?>
              <option value="<?php echo esc_attr($pkey); ?>" <?php selected($rankstorm_bv, $pkey); ?>><?php echo esc_html($pinfo['label']); ?></option>
            <?php } ?>
          </select>
          <p class="description"><?php esc_html_e('Si el principal falla (un error, un timeout o una respuesta vacía), la generación pasa sola a este proveedor, y el aviso del editor dice quién respondió.', 'rankstorm'); ?></p></td></tr>
        <?php endforeach; ?>
        <?php foreach (RankStorm_AI::providers() as $pkey => $pinfo): ?>
        <tr><th scope="row"><?php
        /* translators: %s: AI provider short name. */
        printf(esc_html__('Clave de %s', 'rankstorm'), esc_html($pinfo['short'])); ?></th>
          <td><input type="password" name="rankstorm_options[ai_key_<?php echo esc_attr($pkey); ?>]" class="regular-text" value="<?php echo esc_attr(RankStorm_AI::key_for($pkey, $opts)); ?>" autocomplete="off">
          <p class="description">🔑 <?php
          /* translators: %s: URL of the step-by-step guide to create an API key. */
          printf(wp_kses_post(__('¿Aún no tienes tu clave API? Crea la de OpenAI, Google o Anthropic en minutos con la <a href="%s" target="_blank" rel="noopener">guía paso a paso</a>.', 'rankstorm')), esc_url('https://tecnologiageek.com/conectar-aplicacion-chatgpt-gemini-claude-clave-api/')); ?></p></td></tr>
        <?php endforeach; ?>
        <tr><th scope="row"><?php esc_html_e('Endpoint de la API (principal)', 'rankstorm'); ?></th>
          <td><input type="url" name="rankstorm_options[ai_endpoint]" class="regular-text" value="<?php echo esc_attr($opts['ai_endpoint'] ?? 'https://api.openai.com/v1'); ?>">
          <p class="description"><?php esc_html_e('Solo lo usa el proveedor principal cuando es «Personalizado»; los integrados traen el suyo.', 'rankstorm'); ?></p></td></tr>
        <tr><th scope="row"><?php esc_html_e('Modelo (principal)', 'rankstorm'); ?></th>
          <td><input type="text" name="rankstorm_options[ai_model]" class="regular-text" value="<?php echo esc_attr($opts['ai_model'] ?? 'gpt-4o-mini'); ?>"></td></tr>
        <tr><th scope="row"><?php esc_html_e('Endpoint del Personalizado de respaldo', 'rankstorm'); ?></th>
          <td><input type="url" name="rankstorm_options[ai_custom_endpoint]" class="regular-text" value="<?php echo esc_attr($opts['ai_custom_endpoint'] ?? ''); ?>">
          <p class="description"><?php esc_html_e('Solo hace falta si «Personalizado» es uno de los respaldos: cada respaldo integrado usa su propio endpoint, y el principal usa el suyo de arriba.', 'rankstorm'); ?></p></td></tr>
        <tr><th scope="row"><?php esc_html_e('Modelo del Personalizado de respaldo', 'rankstorm'); ?></th>
          <td><input type="text" name="rankstorm_options[ai_custom_model]" class="regular-text" value="<?php echo esc_attr($opts['ai_custom_model'] ?? ''); ?>"></td></tr>
        <tr><th scope="row"><?php esc_html_e('Tope mensual (tokens)', 'rankstorm'); ?></th>
          <td><input type="number" name="rankstorm_options[ai_monthly_cap]" class="small-text" min="0" step="1000" value="<?php echo esc_attr($aicap); ?>">
          <p class="description"><?php
          /* translators: %1$s: tokens used this month. %2$s: number of AI calls made this month. %3$s: monthly token cap. */
          printf(esc_html__('Consumo de este mes: %1$s tokens en %2$s llamadas (tope: %3$s). Al llegar al tope, la IA deja de llamar hasta el mes siguiente.', 'rankstorm'), esc_html(number_format_i18n(intval($aiu['prompt']) + intval($aiu['completion']))), esc_html(number_format_i18n(intval($aiu['calls']))), esc_html(number_format_i18n($aicap))); ?></p></td></tr>
      </table>
      <?php submit_button(); ?>
    </form>
    <?php
    wp_enqueue_script('rankstorm-ai-provider', RANKSTORM_URL . 'assets/js/ai-provider.js', [], RANKSTORM_VERSION, true);
    wp_localize_script('rankstorm-ai-provider', 'rankstormAiProviders', RankStorm_AI::providers());
    ?>
  </div>

  <h2>⇄ <?php esc_html_e('Exportar / Importar metadatos', 'rankstorm'); ?></h2>
  <div class="rankstorm-block" style="max-width:900px">
    <p><?php esc_html_e('Una sola herramienta para mover los metadatos SEO: exporta los de este sitio y llévalos a otro, o trae los de otro plugin. La exportación completa (JSON) guarda títulos, descripciones, keywords, canónicas, robots, FAQ y schemas de cada contenido; la importación los casa por su dirección (URL) y los aplica.', 'rankstorm'); ?></p>
    <p>
      <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline-block;margin-right:8px">
        <?php wp_nonce_field('rankstorm_export_meta'); ?>
        <input type="hidden" name="action" value="rankstorm_export_meta"/>
        <button type="submit" class="button button-primary"><?php esc_html_e('Exportar metadatos (JSON)', 'rankstorm'); ?></button>
      </form>
      <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline-block">
        <?php wp_nonce_field('rankstorm_export'); ?>
        <input type="hidden" name="action" value="rankstorm_export"/>
        <button type="submit" class="button"><?php esc_html_e('Exportar resumen (CSV)', 'rankstorm'); ?></button>
      </form>
    </p>
    <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="margin-top:6px">
      <?php wp_nonce_field('rankstorm_import_meta'); ?>
      <input type="hidden" name="action" value="rankstorm_import_meta"/>
      <label><?php esc_html_e('Archivo de metadatos (JSON):', 'rankstorm'); ?>
        <input type="file" name="rankstorm_meta_file" accept=".json,application/json" required>
      </label>
      <button type="submit" class="button button-primary"><?php esc_html_e('Importar metadatos', 'rankstorm'); ?></button>
    </form>
    <hr style="margin:14px 0">
    <p><?php echo wp_kses_post(__('Desde otro plugin SEO: copia títulos, descripciones, keywords, canónicas y noindex a RankStorm <strong>solo donde RankStorm aún no tenga datos</strong> — nunca sobrescribe lo que ya editaste aquí. Primero te enseñamos una <strong>vista previa</strong> (cuántas piezas recibirían datos y qué ajustes globales se copiarían) y solo aplicas si te convence. Después puedes desactivar el plugin anterior y usar la Auditoría para comprobar que no queden etiquetas duplicadas.', 'rankstorm')); ?></p>
    <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
      <?php wp_nonce_field('rankstorm_tools'); ?>
      <input type="hidden" name="action" value="rankstorm_import_preview"/>
      <label><?php esc_html_e('Plugin de origen:', 'rankstorm'); ?>
        <select name="source">
          <option value="yoast">Yoast SEO</option>
          <option value="rankmath">Rank Math</option>
          <option value="aioseo">All in One SEO</option>
        </select>
      </label>
      <button type="submit" class="button"><?php esc_html_e('Ver la vista previa de la importación', 'rankstorm'); ?></button>
    </form>
  </div>

  <h2>💾 <?php esc_html_e('Exportar / Importar ajustes', 'rankstorm'); ?></h2>
  <div class="rankstorm-block" style="max-width:900px">
    <p><?php esc_html_e('Descarga los ajustes de RankStorm de este sitio (sin claves de API ni licencias: esos nunca viajan en el archivo) junto con tus redirecciones, y súbelos en otro sitio con vista previa antes de aplicar.', 'rankstorm'); ?></p>
    <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" style="display:inline-block">
      <?php wp_nonce_field('rankstorm_tools'); ?>
      <input type="hidden" name="action" value="rankstorm_export_settings"/>
      <button type="submit" class="button"><?php esc_html_e('Exportar ajustes', 'rankstorm'); ?></button>
    </form>
    <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" enctype="multipart/form-data" style="display:inline-block;margin-left:8px">
      <?php wp_nonce_field('rankstorm_tools'); ?>
      <input type="hidden" name="action" value="rankstorm_import_settings_preview"/>
      <input type="file" name="rankstorm_settings_file" accept=".json,application/json" required>
      <button type="submit" class="button"><?php esc_html_e('Subir y ver la vista previa', 'rankstorm'); ?></button>
    </form>
  </div>

  <?php include RANKSTORM_DIR . 'views/tools-panel.php'; ?>

  <div style="margin-top:16px;padding:12px;border-top:1px solid #e5e7eb;opacity:.9;font-size:13px">
    © <?php echo esc_html(gmdate('Y')); ?> <a href="https://tecnologiageek.com" target="_blank" rel="noopener">TecnologiaGeek.com</a> — <?php esc_html_e('Soporte:', 'rankstorm'); ?> <a href="mailto:soporte@tecnologiageek.com">soporte@tecnologiageek.com</a>
  </div>
</div>
