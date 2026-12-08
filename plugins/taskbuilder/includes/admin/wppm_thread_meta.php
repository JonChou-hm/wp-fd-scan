<?php
/**
 * Shared "which comment is this" strip for the Edit / Delete Thread dialogs
 * (task and project). Purely presentational.
 *
 * Expects, from the including file:
 *   $wppm_thr_comment  comment row as an array (created_by, create_time, body)
 *   $wppm_thr_excerpt  optional; true also prints a short plain-text excerpt of the body
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
if ( empty($wppm_thr_comment) || !is_array($wppm_thr_comment) ) {
  return;
}
$wppm_thr_author = !empty($wppm_thr_comment['created_by']) ? get_userdata($wppm_thr_comment['created_by']) : false;
$wppm_thr_date   = !empty($wppm_thr_comment['create_time'])
  ? wp_date( get_option('date_format') . ' ' . get_option('time_format'), strtotime($wppm_thr_comment['create_time']) )
  : '';
$wppm_thr_text   = !empty($wppm_thr_excerpt) && !empty($wppm_thr_comment['body'])
  ? wp_trim_words( wp_strip_all_tags( $wppm_thr_comment['body'] ), 28, '…' )
  : '';
?>
<div class="wppm-thr-meta">
  <span class="wppm-thr-avatar"><?php echo get_avatar( !empty($wppm_thr_comment['created_by']) ? $wppm_thr_comment['created_by'] : 0, 64, 'mysteryman' ); ?></span>
  <span class="wppm-thr-who">
    <span class="wppm-thr-name"><?php echo $wppm_thr_author ? esc_html($wppm_thr_author->display_name) : esc_html__('Unknown user','taskbuilder'); ?></span>
    <?php if ( $wppm_thr_date !== '' ) : ?>
      <span class="wppm-thr-date"><?php echo esc_html($wppm_thr_date); ?></span>
    <?php endif; ?>
  </span>
</div>
<?php if ( $wppm_thr_text !== '' ) : ?>
  <blockquote class="wppm-thr-quote"><?php echo esc_html($wppm_thr_text); ?></blockquote>
<?php endif; ?>
