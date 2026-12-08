<?php if (!defined('ABSPATH')) exit;
$pairs = RankStorm_Duplicates::scan();
$ai = RankStorm_Duplicates::ai_available();
$log = (array) get_option('rankstorm_dup_log', []);
$reason_labels = ['title_exact' => __('Mismo título', 'rankstorm'), 'title_near' => __('Título casi idéntico', 'rankstorm'), 'content' => __('Contenido sustancialmente duplicado', 'rankstorm')];
?>
<div class="wrap">
  <h1>RankStorm PRO — <?php esc_html_e('Detector de duplicados', 'rankstorm'); ?></h1>
  <p class="description" style="max-width:820px"><?php esc_html_e('Escaneo del sitio: pares con el mismo título, título casi idéntico o contenido sustancialmente duplicado. El detector solo detecta y propone: nada se resuelve sin que pulses tú. El artículo retirado pasa a borrador o a la papelera (nunca se borra del todo sin pasar por la papelera) y puedes dejar una redirección 301 al que se queda.', 'rankstorm'); ?></p>
  <?php if (isset($_GET['rankstorm_dup_msg']) && $_GET['rankstorm_dup_msg'] === 'done'): ?><div class="notice notice-success"><p><?php esc_html_e('Par resuelto y registrado.', 'rankstorm'); ?></p></div><?php endif; ?>
  <?php if (isset($_GET['rankstorm_dup_msg']) && $_GET['rankstorm_dup_msg'] === 'noai'): ?><div class="notice notice-warning"><p><?php esc_html_e('La IA no está conectada: ajusta ai_enabled y la clave del proveedor en RankStorm → Herramientas.', 'rankstorm'); ?></p></div><?php endif; ?>
  <?php /* translators: %d: número de pares duplicados detectados. */ ?>
  <p><strong><?php echo esc_html(sprintf(__('%d pares detectados.', 'rankstorm'), count($pairs))); ?></strong>
  <?php if ($ai): ?> · <?php esc_html_e('IA conectada: el botón «Resolver con IA» está disponible en cada par.', 'rankstorm'); ?><?php else: ?> · <?php esc_html_e('IA no conectada: solo está disponible la resolución manual.', 'rankstorm'); ?><?php endif; ?></p>
  <?php foreach ($pairs as $pair): $a = $pair['a']; $b = $pair['b']; $prop = $ai ? RankStorm_Duplicates::ai_propose($a, $b) : null; ?>
    <div class="card" style="max-width:980px">
      <p><?php foreach ($pair['reasons'] as $r) echo '<span class="badge" style="background:#f0f0f1;padding:2px 8px;border-radius:10px;margin-right:6px">' . esc_html($reason_labels[$r] ?? $r) . '</span>'; ?>
      <?php /* translators: %1$s: similitud de título (de 0 a 1). %2$s: similitud de contenido (de 0 a 1). */ ?>
      <span class="description"><?php echo esc_html(sprintf(__('Similitud de título: %1$s · de contenido: %2$s', 'rankstorm'), $pair['title_sim'], $pair['content_sim'])); ?></span></p>
      <ul>
        <li><a href="<?php echo esc_url(get_permalink($a)); ?>" target="_blank"><?php echo esc_html($a->post_title); ?></a> — #<?php echo intval($a->ID); ?> · <?php echo esc_html($a->post_date); ?> · <?php echo intval($pair['words_a']); ?> <?php esc_html_e('palabras', 'rankstorm'); ?> (<a href="<?php echo esc_url(get_edit_post_link($a->ID)); ?>"><?php esc_html_e('editar', 'rankstorm'); ?></a>)</li>
        <li><a href="<?php echo esc_url(get_permalink($b)); ?>" target="_blank"><?php echo esc_html($b->post_title); ?></a> — #<?php echo intval($b->ID); ?> · <?php echo esc_html($b->post_date); ?> · <?php echo intval($pair['words_b']); ?> <?php esc_html_e('palabras', 'rankstorm'); ?> (<a href="<?php echo esc_url(get_edit_post_link($b->ID)); ?>"><?php esc_html_e('editar', 'rankstorm'); ?></a>)</li>
      </ul>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:16px">
        <?php wp_nonce_field('rankstorm_dup_resolve'); ?>
        <input type="hidden" name="action" value="rankstorm_dup_manual">
        <strong><?php esc_html_e('Resolución manual — se queda:', 'rankstorm'); ?></strong>
        <label><input type="radio" name="rankstorm_keep" value="<?php echo intval($a->ID); ?>" checked> #<?php echo intval($a->ID); ?></label>
        <label><input type="radio" name="rankstorm_keep" value="<?php echo intval($b->ID); ?>"> #<?php echo intval($b->ID); ?></label>
        <input type="hidden" name="rankstorm_retire" value="">
        <label><?php esc_html_e('El otro pasa a:', 'rankstorm'); ?> <select name="rankstorm_mode"><option value="draft"><?php esc_html_e('Borrador', 'rankstorm'); ?></option><option value="trash"><?php esc_html_e('Papelera', 'rankstorm'); ?></option></select></label>
        <label><input type="checkbox" name="rankstorm_redirect" value="1" checked> <?php esc_html_e('Dejar redirección 301 al que se queda', 'rankstorm'); ?></label>
        <button class="button" onclick="this.form.rankstorm_retire.value = this.form.rankstorm_keep[0].checked ? '<?php echo intval($b->ID); ?>' : '<?php echo intval($a->ID); ?>';"><?php esc_html_e('Resolver manualmente', 'rankstorm'); ?></button>
      </form>
      <?php if ($ai && $prop): ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block">
        <?php wp_nonce_field('rankstorm_dup_ai_apply'); ?>
        <input type="hidden" name="action" value="rankstorm_dup_ai_apply">
        <input type="hidden" name="rankstorm_keep" value="<?php echo intval($prop['keep']->ID); ?>">
        <input type="hidden" name="rankstorm_retire" value="<?php echo intval($prop['retire']->ID); ?>">
        <input type="hidden" name="rankstorm_mode" value="draft">
        <strong><?php esc_html_e('Propuesta de la IA:', 'rankstorm'); ?></strong>
        <?php /* translators: %1$d: ID del contenido que se queda. %2$d: ID del contenido que pasa a borrador. */ ?>
        <?php echo esc_html(sprintf(__('se queda #%1$d y #%2$d pasa a borrador con redirección 301.', 'rankstorm'), $prop['keep']->ID, $prop['retire']->ID)); ?>
        <span class="description"><?php echo esc_html($prop['why']); ?></span>
        <button class="button button-primary"><?php esc_html_e('Resolver con IA', 'rankstorm'); ?></button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($log): ?>
    <h2><?php esc_html_e('Registro de acciones', 'rankstorm'); ?></h2>
    <?php /* translators: %1$d: ID del contenido que se quedó. %2$d: ID del contenido retirado. %3$s: destino del retirado. %4$s: vía de resolución. %5$s: si se dejó redirección 301 (sí o no). */ ?>
    <ul><?php foreach (array_reverse($log) as $e): ?><li><?php echo esc_html($e['when']); ?> — <?php echo esc_html(sprintf(__('se quedó #%1$d, se retiró #%2$d (%3$s, vía %4$s, 301: %5$s)', 'rankstorm'), $e['keep'], $e['retire'], $e['mode'], $e['via'], $e['redirect'] ? 'sí' : 'no')); ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div>
