<?php
/**
 * Attachments section of the Edit Thread dialogs (task and project comments).
 *
 * Lists the comment's files with a Remove toggle and lets the user upload more
 * (same 'wppm_upload_file' upload as the comment box). Nothing changes until the
 * dialog is saved: removed files post as wppm_thr_remove_attachment[], new ones as
 * wppm_thr_new_attachment[] (see WPPM_Functions::wppm_edit_comment_attachments()).
 * Close keeps the comment as it was.
 *
 * Expects, from the including file:
 *   $wppm_thr_comment  comment row as an array (attachment_ids)
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb;
$wppm_thr_files = array();
$wppm_thr_ids   = !empty($wppm_thr_comment['attachment_ids']) ? array_filter( array_map( 'absint', explode( ',', $wppm_thr_comment['attachment_ids'] ) ) ) : array();
foreach ( $wppm_thr_ids as $wppm_thr_id ) {
  $wppm_thr_file = $wpdb->get_row( $wpdb->prepare( "SELECT id, file_name FROM {$wpdb->prefix}wppm_attachments WHERE id = %d", $wppm_thr_id ) );
  if ( $wppm_thr_file ) {
    $wppm_thr_files[] = $wppm_thr_file;
  }
}
?>
<div class="wppm-thr-files" data-max-mb="<?php echo esc_attr( (int) ini_get('upload_max_filesize') ); ?>"
  data-type-error="<?php echo esc_attr__( 'Attached file type not allowed!', 'taskbuilder' ); ?>"
  data-size-error="<?php echo esc_attr__( 'File size exceed allowed limit!', 'taskbuilder' ); ?>"
  data-remove-label="<?php echo esc_attr__( 'Remove', 'taskbuilder' ); ?>"
  data-undo-label="<?php echo esc_attr__( 'Undo', 'taskbuilder' ); ?>">
  <div class="wppm-thr-files-head">
    <span class="wppm-thr-files-title"><?php esc_html_e( 'Attachments', 'taskbuilder' ); ?></span>
    <button type="button" class="wppm-thr-files-add" onclick="wppm_thr_edit_add_file(this);"><?php esc_html_e( 'Attach Files', 'taskbuilder' ); ?></button>
  </div>
  <ul class="wppm-thr-files-list">
    <?php foreach ( $wppm_thr_files as $wppm_thr_file ) : ?>
      <li class="wppm-thr-file">
        <span class="wppm-thr-file-name" title="<?php echo esc_attr( $wppm_thr_file->file_name ); ?>"><?php echo esc_html( $wppm_thr_file->file_name ); ?></span>
        <button type="button" class="wppm-thr-file-remove" onclick="wppm_thr_edit_toggle_remove(this);"><?php esc_html_e( 'Remove', 'taskbuilder' ); ?></button>
        <input type="hidden" name="wppm_thr_remove_attachment[]" value="<?php echo esc_attr( $wppm_thr_file->id ); ?>" disabled>
      </li>
    <?php endforeach; ?>
  </ul>
  <p class="wppm-thr-files-empty"<?php echo !empty($wppm_thr_files) ? ' style="display:none;"' : ''; ?>><?php esc_html_e( 'No attachments', 'taskbuilder' ); ?></p>
  <input type="file" class="wppm-thr-files-input" multiple style="display:none;">
  <input type="hidden" class="wppm-thr-files-nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_upload_file' ) ); ?>">
</div>
