<?php
/**
 * Project overview > "Quick Edit" (next to the project name): key fields in one dialog.
 *
 * Only renders the form. Saving is done in admin.js (wppm_pqe_save) through the existing
 * endpoints — wppm_set_change_project_status and wppm_set_change_project_details — so
 * permissions, the category-change log and add-on hooks behave exactly as when editing
 * from the full Edit Project Details dialog. Users (with project roles) keep their own
 * dialog, reachable from the Users chip on the overview.
 *
 * Returns JSON {body, footer}, or {} when the user may not change anything.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction, $current_user;

$project_id = isset($_POST['project_id']) ? absint(sanitize_text_field(wp_unslash($_POST['project_id']))) : 0;
if ( !$project_id || !$current_user->ID ) {
  echo wp_json_encode( array() );
  return;
}
$project_data = $wppmfunction->get_project($project_id);
if ( empty($project_data) ) {
  echo wp_json_encode( array() );
  return;
}

// Same rules as the endpoints that save these fields.
$cap         = get_user_meta( $current_user->ID, 'wppm_capability', true );
$is_owner_pm = ( $project_data['created_by'] == $current_user->ID && $cap == 'wppm_manager' );
$is_live     = empty($project_data['is_archived']) || $project_data['is_archived'] != 1;
$can_details = $is_live && ( $current_user->has_cap('manage_options') || $wppmfunction->has_project_permission('change_project_details', $project_id) || $is_owner_pm || $cap == 'wppm_admin' );
$can_status  = $is_live && ( $current_user->has_cap('manage_options') || $wppmfunction->has_project_permission('change_project_status', $project_id) || $is_owner_pm || $cap == 'wppm_admin' );
if ( !$can_details && !$can_status ) {
  echo wp_json_encode( array() );
  return;
}

$statuses   = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_statuses ORDER BY load_order ASC");
$categories = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_categories ORDER BY load_order ASC");

$qe_date = function( $value ) {
  $value = (string) $value;
  return ( $value === '' || strpos($value, '0000-00-00') === 0 ) ? '' : substr($value, 0, 16);
};
$start_val = $qe_date( isset($project_data['start_date']) ? $project_data['start_date'] : '' );
$end_val   = $qe_date( isset($project_data['end_date']) ? $project_data['end_date'] : '' );
$status_id = (string) $project_data['status'];
$cat_id    = !empty($project_data['cat_id']) ? (string) $project_data['cat_id'] : '';

ob_start();
?>
<form id="wppm_pqe_form" class="wppm-qe wppm-pqe" onsubmit="return false;"
  data-project="<?php echo esc_attr($project_id); ?>"
  data-saving="<?php esc_attr_e('Saving...','taskbuilder'); ?>"
  data-error="<?php esc_attr_e('Some changes could not be saved. Please open Edit Project and try again.','taskbuilder'); ?>">

  <div class="wppm-qe-context">
    <span class="wppm-qe-id">#<?php echo esc_html($project_id); ?></span>
  </div>

  <!-- Name -->
  <div class="wppm-qe-field wppm-qe-title-field">
    <label for="wppm_pqe_name"><?php esc_html_e('Project name','taskbuilder'); ?></label>
    <input type="text" id="wppm_pqe_name" class="wppm-qe-input" autocomplete="off"
      value="<?php echo esc_attr($project_data['project_name']); ?>"
      data-orig="<?php echo esc_attr($project_data['project_name']); ?>" <?php disabled(!$can_details); ?>>
  </div>

  <div class="wppm-qe-grid">
    <!-- Status -->
    <div class="wppm-qe-field">
      <label for="wppm_pqe_status"><?php esc_html_e('Status','taskbuilder'); ?></label>
      <div class="wppm-qe-select-wrap">
        <span class="wppm-qe-dot" id="wppm_pqe_status_dot" aria-hidden="true"></span>
        <select id="wppm_pqe_status" class="wppm-qe-input wppm-qe-select" data-orig="<?php echo esc_attr($status_id); ?>" <?php disabled(!$can_status); ?>>
          <?php foreach ( (array) $statuses as $st ) { ?>
            <option value="<?php echo esc_attr($st->id); ?>" data-color="<?php echo esc_attr($st->bg_color); ?>" <?php selected( (string) $st->id, $status_id ); ?>><?php echo esc_html($st->name); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <!-- Category -->
    <div class="wppm-qe-field">
      <label for="wppm_pqe_category"><?php esc_html_e('Category','taskbuilder'); ?></label>
      <div class="wppm-qe-select-wrap">
        <span class="dashicons dashicons-tag wppm-qe-select-icon" aria-hidden="true"></span>
        <select id="wppm_pqe_category" class="wppm-qe-input wppm-qe-select" data-orig="<?php echo esc_attr($cat_id); ?>" <?php disabled(!$can_details); ?>>
          <option value="" <?php selected('', $cat_id); ?>><?php esc_html_e('None','taskbuilder'); ?></option>
          <?php foreach ( (array) $categories as $cat ) { ?>
            <option value="<?php echo esc_attr($cat->id); ?>" <?php selected( (string) $cat->id, $cat_id ); ?>><?php echo esc_html($cat->name); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <!-- Start date -->
    <div class="wppm-qe-field">
      <label for="wppm_pqe_start"><?php esc_html_e('Start date','taskbuilder'); ?></label>
      <div class="wppm-qe-input-icon">
        <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
        <input type="text" id="wppm_pqe_start" class="wppm-qe-input" autocomplete="off" placeholder="<?php esc_attr_e('Not set','taskbuilder'); ?>"
          value="<?php echo esc_attr($start_val); ?>" data-orig="<?php echo esc_attr($start_val); ?>" <?php disabled(!$can_details); ?>>
      </div>
    </div>

    <!-- Due date -->
    <div class="wppm-qe-field">
      <label for="wppm_pqe_end"><?php esc_html_e('Due date','taskbuilder'); ?></label>
      <div class="wppm-qe-input-icon">
        <span class="dashicons dashicons-flag" aria-hidden="true"></span>
        <input type="text" id="wppm_pqe_end" class="wppm-qe-input" autocomplete="off" placeholder="<?php esc_attr_e('Not set','taskbuilder'); ?>"
          value="<?php echo esc_attr($end_val); ?>" data-orig="<?php echo esc_attr($end_val); ?>" <?php disabled(!$can_details); ?>>
      </div>
    </div>
  </div>

  <!-- Existing description, sent back unchanged: the details endpoint always compares it. -->
  <textarea id="wppm_pqe_description" hidden aria-hidden="true" tabindex="-1"><?php echo esc_textarea( isset($project_data['description']) ? $project_data['description'] : '' ); ?></textarea>
  <input type="hidden" id="wppm_pqe_nonce_details" value="<?php echo esc_attr( wp_create_nonce('wppm_set_change_project_details') ); ?>">
  <input type="hidden" id="wppm_pqe_nonce_status" value="<?php echo esc_attr( wp_create_nonce('wppm_set_change_project_status') ); ?>">
  <input type="hidden" id="wppm_pqe_can" value="<?php echo esc_attr( ($can_details ? 'd' : '') . ($can_status ? 's' : '') ); ?>">
</form>
<script>
jQuery(function(){
  var syncDot = function(){
    var c = jQuery('#wppm_pqe_status option:selected').attr('data-color') || '#94a3b8';
    jQuery('#wppm_pqe_status_dot').css('background-color', c);
  };
  jQuery('#wppm_pqe_status').on('change', syncDot);
  syncDot();
  if (typeof jQuery.fn.flatpickr === 'function') {
    jQuery('#wppm_pqe_start, #wppm_pqe_end').each(function(){
      if (!this.disabled) {
        jQuery(this).flatpickr({ enableTime: true, dateFormat: 'Y-m-d H:i', allowInput: true });
      }
    });
  }
  setTimeout(function(){ jQuery('#wppm_pqe_name:not(:disabled)').trigger('focus'); }, 50);
});
</script>
<?php
$body = ob_get_clean();

ob_start();
?>
<?php if ( $can_details ) { ?>
<button type="button" class="btn wppm-qe-open" onclick="wppm_modal_close(); wppm_edit_proj_details(<?php echo (int) $project_id; ?>);" title="<?php esc_attr_e('All fields, including the description','taskbuilder'); ?>"><span class="dashicons dashicons-edit-page" aria-hidden="true"></span><?php esc_html_e('Edit Project','taskbuilder'); ?></button>
<?php } ?>
<span class="wppm-qe-footer-spacer"></span>
<button type="button" class="btn wppm-qe-cancel" onclick="wppm_modal_close();"><?php esc_html_e('Cancel','taskbuilder'); ?></button>
<button type="button" class="btn wppm_popup_action wppm-qe-save" onclick="wppm_pqe_save();"><?php esc_html_e('Save','taskbuilder'); ?></button>
<?php
$footer = ob_get_clean();

echo wp_json_encode( array(
  'body'   => $body,
  'footer' => $footer,
) );
