<?php if (!defined('ABSPATH')) exit;
// 2.7.0: buscador y filtro por tipo de contenido del plan.
$rankstorm_search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$rankstorm_ptype = isset($_GET['ptype']) && in_array($_GET['ptype'], ['post', 'page'], true) ? $_GET['ptype'] : '';
$qargs = ['post_type'=> $rankstorm_ptype ? [$rankstorm_ptype] : ['post','page'], 'post_status'=>'publish', 'posts_per_page'=>100, 'orderby'=>'modified', 'order'=>'DESC'];
if ($rankstorm_search !== '') $qargs['s'] = $rankstorm_search;
$q = new WP_Query($qargs);
?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Editor masivo de títulos y descripciones', 'rankstorm'); ?></h1>
  <?php if (isset($_GET['rankstorm_notice']) && $_GET['rankstorm_notice'] === 'bulk_done'): ?>
  <?php /* translators: %d: número de campos guardados. */ ?>
  <div class="notice notice-success" style="padding:10px;margin:12px 0"><?php $rankstorm_bulk_count = isset($_GET['rankstorm_count']) ? intval(wp_unslash($_GET['rankstorm_count'])) : 0; printf(esc_html(_n('Cambios guardados: %d campo.', 'Cambios guardados: %d campos.', $rankstorm_bulk_count, 'rankstorm')), intval($rankstorm_bulk_count)); ?></div>
  <?php endif; ?>
  <p class="description"><?php esc_html_e('Los 100 contenidos publicados modificados más recientemente. Edita y guarda todo de una vez, o guarda cada fila sola con su botón.', 'rankstorm'); ?></p>
  <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin:10px 0">
    <input type="hidden" name="page" value="rankstorm-bulk">
    <input type="search" name="s" value="<?php echo esc_attr($rankstorm_search); ?>" placeholder="<?php esc_attr_e('Buscar por título…', 'rankstorm'); ?>" style="min-width:260px">
    <select name="ptype">
      <option value=""><?php esc_html_e('Entradas y páginas', 'rankstorm'); ?></option>
      <option value="post" <?php selected($rankstorm_ptype, 'post'); ?>><?php esc_html_e('Solo entradas', 'rankstorm'); ?></option>
      <option value="page" <?php selected($rankstorm_ptype, 'page'); ?>><?php esc_html_e('Solo páginas', 'rankstorm'); ?></option>
    </select>
    <button type="submit" class="button"><?php esc_html_e('Filtrar', 'rankstorm'); ?></button>
  </form>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('rankstorm_bulk'); ?>
    <input type="hidden" name="action" value="rankstorm_bulk"/>
    <table class="widefat striped">
      <thead><tr><th style="width:20%"><?php esc_html_e('Contenido', 'rankstorm'); ?></th><th style="width:26%"><?php esc_html_e('Título SEO', 'rankstorm'); ?></th><th><?php esc_html_e('Meta descripción', 'rankstorm'); ?></th><th style="width:15%"><?php esc_html_e('Palabra clave', 'rankstorm'); ?></th><th style="width:60px"><?php esc_html_e('Chars', 'rankstorm'); ?></th><th style="width:110px"></th></tr></thead>
      <tbody>
      <?php while ($q->have_posts()): $q->the_post(); $pid = get_the_ID(); $d = get_post_meta($pid,'_rankstorm_desc',true); ?>
        <tr>
          <td><strong><?php echo esc_html(get_the_title()); ?></strong><br/>
            <a href="<?php echo esc_url(get_edit_post_link($pid)); ?>"><?php esc_html_e('Editar', 'rankstorm'); ?></a> · <a href="<?php echo esc_url(get_permalink()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Ver', 'rankstorm'); ?></a><br/>
            <small><?php echo esc_html(get_post_type($pid)); ?> · <?php echo esc_html(get_the_modified_date('Y-m-d')); ?></small></td>
          <td><input type="text" class="widefat" name="rankstorm_bulk[<?php echo intval($pid); ?>][title]" value="<?php echo esc_attr(get_post_meta($pid,'_rankstorm_title',true)); ?>" placeholder="<?php echo esc_attr(get_the_title()); ?>"></td>
          <td><textarea class="widefat" rows="2" name="rankstorm_bulk[<?php echo intval($pid); ?>][desc]"><?php echo esc_textarea($d); ?></textarea></td>
          <td><input type="text" class="widefat" name="rankstorm_bulk[<?php echo intval($pid); ?>][kw]" value="<?php echo esc_attr(get_post_meta($pid,'_rankstorm_focus_kw',true)); ?>"></td>
          <td><?php echo $d !== '' ? intval(mb_strlen($d)) : 0; ?></td>
          <td><button type="button" class="button rankstorm-bulk-save-btn" data-post="<?php echo intval($pid); ?>"><?php esc_html_e('Guardar fila', 'rankstorm'); ?></button></td>
        </tr>
      <?php endwhile; wp_reset_postdata(); ?>
      </tbody>
    </table>
    <?php submit_button(__('Guardar todos los cambios', 'rankstorm')); ?>
  </form>
  <?php
  wp_enqueue_script('rankstorm-bulk-editor', RANKSTORM_URL . 'assets/js/bulk-editor.js', [], RANKSTORM_VERSION, true);
  wp_localize_script('rankstorm-bulk-editor', 'rankstormBulk', ['nonce' => wp_create_nonce('rankstorm_tools'), 'ajaxurl' => admin_url('admin-ajax.php'), 'saved' => __('Guardado', 'rankstorm')]);
  ?>
</div>
