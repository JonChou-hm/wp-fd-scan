<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); ?>
<div class="wrap"><h1><?php esc_html_e('Sitemaps', 'rankstorm'); ?></h1>
<p><?php esc_html_e('Índice:', 'rankstorm'); ?> <code><?php echo esc_html(home_url('/sitemap.xml')); ?></code></p>
<form method="post" action="options.php" style="margin:12px 0;padding:12px;border:1px solid #e5e7eb;border-radius:10px;max-width:760px">
  <?php settings_fields('rankstorm_seo'); ?>
  <input type="hidden" name="rankstorm_options[_rankstorm_form]" value="sitemaps"/>
  <p><strong><?php esc_html_e('Sitemap de noticias (Google News)', 'rankstorm'); ?></strong> — <code><?php echo esc_html(home_url('/sitemap-news.xml')); ?></code></p>
  <p><label><input type="checkbox" name="rankstorm_options[news_sitemap]" value="1" <?php checked(!isset($opts['news_sitemap']) || !empty($opts['news_sitemap'])); ?>> <?php esc_html_e('Activar el sitemap de noticias', 'rankstorm'); ?></label></p>
  <p class="description"><?php esc_html_e('Las noticias de las últimas 48 horas en el formato que pide Google News. Se anuncia en robots.txt y alimenta Google News y Discover.', 'rankstorm'); ?></p>
  <hr style="margin:12px 0">
  <p><strong><?php esc_html_e('Sitemap de video', 'rankstorm'); ?></strong> — <code><?php echo esc_html(home_url('/video-sitemap.xml')); ?></code></p>
  <p><label><input type="checkbox" name="rankstorm_options[video_sitemap]" value="1" <?php checked(!isset($opts['video_sitemap']) || !empty($opts['video_sitemap'])); ?>> <?php esc_html_e('Activar el sitemap de video', 'rankstorm'); ?></label></p>
  <p class="description"><?php esc_html_e('Un sitemap separado con los videos de tus piezas (YouTube, Vimeo o subidos a la biblioteca): título, descripción, miniatura y duración se extraen solos del embed, y los campos que fijes a mano en el editor mandan sobre lo extraído. Se enlaza desde el índice de sitemaps.', 'rankstorm'); ?></p>
  <?php submit_button(__('Guardar cambios', 'rankstorm'), 'primary', 'submit', false); ?>
</form>
<ul>
  <li><?php esc_html_e('Entradas publicadas:', 'rankstorm'); ?> <?php $c=wp_count_posts('post'); echo intval($c? $c->publish : 0); ?></li>
  <li><?php esc_html_e('Páginas publicadas:', 'rankstorm'); ?> <?php $c=wp_count_posts('page'); echo intval($c? $c->publish : 0); ?></li>
  <li><?php esc_html_e('Categorías:', 'rankstorm'); ?> <?php echo intval( wp_count_terms('category') ); ?></li>
  <li><?php esc_html_e('Etiquetas:', 'rankstorm'); ?> <?php echo intval( wp_count_terms('post_tag') ); ?></li>
</ul>
</div>
