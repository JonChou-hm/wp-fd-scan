<?php
/**
 * Task overview > "Quick Edit" (next to the title): several key fields in one dialog.
 *
 * Only renders the form. Saving is done in admin.js (wppm_qe_save) by calling the
 * existing endpoints — wppm_set_change_task_status, wppm_set_task_users and
 * wppm_set_change_task_details — so permissions, activity logs, notifications and
 * add-on hooks behave exactly as when editing from the open task page.
 *
 * Returns JSON {body, footer}, or {open: 1} when the user may not change anything
 * on this task (the button is not shown then, so this is only a safeguard).
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction, $current_user;

$task_id     = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : 0;
if ( !$task_id || !$current_user->ID ) {
  echo wp_json_encode( array( 'open' => 1 ) );
  return;
}
$task_data = $wppmfunction->get_task($task_id);
if ( empty($task_data) ) {
  echo wp_json_encode( array( 'open' => 1 ) );
  return;
}

$is_admin     = $current_user->has_cap('manage_options');
$is_archived  = !empty($task_data['is_archived']) && $task_data['is_archived'] == 1;
$can_details  = !$is_archived && ( $is_admin || $wppmfunction->has_permission('change_task_details', $task_id) );
$can_status   = !$is_archived && ( $is_admin || $wppmfunction->has_permission('change_status', $task_id) );
$can_users    = !$is_archived && ( $is_admin || $wppmfunction->has_permission('assign_task_users', $task_id) );
if ( !$can_details && !$can_status && !$can_users ) {
  echo wp_json_encode( array( 'open' => 1 ) );
  return;
}

$task_project = absint($task_data['project']);
$project_data = $wppmfunction->get_project($task_project);
$statuses     = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses ORDER BY load_order ASC");
$priorities   = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_priorities ORDER BY load_order ASC");

// Same project list as the Edit Task Details dialog.
$orderby_proj_sql = sanitize_sql_orderby( "project_name" );
if ( $is_admin ) {
  $projects = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project ORDER BY $orderby_proj_sql");
} else {
  $sql = $wpdb->prepare(
    "SELECT Proj.*
     FROM {$wpdb->prefix}wppm_project AS Proj
     LEFT JOIN {$wpdb->prefix}wppm_project_meta AS proj_meta
       ON Proj.id = proj_meta.project_id
     WHERE FIND_IN_SET(%d, Proj.users)
       OR (proj_meta.meta_key = 'public_project' AND proj_meta.meta_value = 1)
     GROUP BY Proj.id",
    $current_user->ID
  );
  $projects = $wpdb->get_results( $sql . " ORDER BY $orderby_proj_sql" );
}

// Dates: "Y-m-d H:i" for the pickers, '' when unset.
$qe_date = function( $value ) {
  $value = (string) $value;
  return ( $value === '' || strpos($value, '0000-00-00') === 0 ) ? '' : substr($value, 0, 16);
};
$start_val = $qe_date( isset($task_data['start_date']) ? $task_data['start_date'] : '' );
$end_val   = $qe_date( isset($task_data['end_date']) ? $task_data['end_date'] : '' );

// Assignees shown on the task = task users who are still project members (same rule as the task page).
$proj_users = !empty($project_data['users']) ? explode(',', $project_data['users']) : array();
$task_users = array();
if ( !empty($task_data['users']) ) {
  foreach ( explode(',', $task_data['users']) as $uid ) {
    $uid = absint($uid);
    if ( $uid && in_array( (string) $uid, $proj_users, true ) ) {
      $task_users[] = $uid;
    }
  }
}
$task_users = array_values( array_unique($task_users) );

$status_id   = (string) $task_data['status'];
$priority_id = (string) $task_data['priority'];

ob_start();
?>
<form id="wppm_qe_form" class="wppm-qe" onsubmit="return false;"
  data-task="<?php echo esc_attr($task_id); ?>"
  data-saving="<?php esc_attr_e('Saving...','taskbuilder'); ?>"
  data-error="<?php esc_attr_e('Some changes could not be saved. Please open the task and try again.','taskbuilder'); ?>">

  <div class="wppm-qe-context">
    <span class="wppm-qe-id">#<?php echo esc_html($task_id); ?></span>
    <?php if ( !empty($project_data['project_name']) ) { ?>
      <span class="wppm-qe-crumb"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php echo esc_html($project_data['project_name']); ?></span>
    <?php } ?>
  </div>

  <!-- Title -->
  <div class="wppm-qe-field wppm-qe-title-field">
    <label for="wppm_qe_title"><?php esc_html_e('Title','taskbuilder'); ?></label>
    <input type="text" id="wppm_qe_title" class="wppm-qe-input" autocomplete="off"
      value="<?php echo esc_attr($task_data['task_name']); ?>"
      data-orig="<?php echo esc_attr($task_data['task_name']); ?>" <?php disabled(!$can_details); ?>>
  </div>

  <div class="wppm-qe-grid">
    <!-- Status -->
    <div class="wppm-qe-field">
      <label for="wppm_qe_status"><?php esc_html_e('Status','taskbuilder'); ?></label>
      <div class="wppm-qe-select-wrap">
        <span class="wppm-qe-dot" id="wppm_qe_status_dot" aria-hidden="true"></span>
        <select id="wppm_qe_status" class="wppm-qe-input wppm-qe-select" data-orig="<?php echo esc_attr($status_id); ?>" <?php disabled(!$can_status); ?>>
          <?php foreach ( (array) $statuses as $st ) { ?>
            <option value="<?php echo esc_attr($st->id); ?>" data-color="<?php echo esc_attr($st->bg_color); ?>" <?php selected( (string) $st->id, $status_id ); ?>><?php echo esc_html($st->name); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <!-- Project -->
    <div class="wppm-qe-field">
      <label for="wppm_qe_project"><?php esc_html_e('Project','taskbuilder'); ?></label>
      <div class="wppm-qe-select-wrap">
        <span class="dashicons dashicons-portfolio wppm-qe-select-icon" aria-hidden="true"></span>
        <select id="wppm_qe_project" class="wppm-qe-input wppm-qe-select" data-orig="<?php echo esc_attr($task_project); ?>" <?php disabled(!$can_details); ?>>
          <?php foreach ( (array) $projects as $proj ) { ?>
            <option value="<?php echo esc_attr($proj->id); ?>" <?php selected( absint($proj->id), $task_project ); ?>><?php echo esc_html($proj->project_name); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <!-- Start date -->
    <div class="wppm-qe-field">
      <label for="wppm_qe_start"><?php esc_html_e('Start date','taskbuilder'); ?></label>
      <div class="wppm-qe-input-icon">
        <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
        <input type="text" id="wppm_qe_start" class="wppm-qe-input" autocomplete="off" placeholder="<?php esc_attr_e('Not set','taskbuilder'); ?>"
          value="<?php echo esc_attr($start_val); ?>" data-orig="<?php echo esc_attr($start_val); ?>" <?php disabled(!$can_details); ?>>
      </div>
    </div>

    <!-- Due date -->
    <div class="wppm-qe-field">
      <label for="wppm_qe_end"><?php esc_html_e('Due date','taskbuilder'); ?></label>
      <div class="wppm-qe-input-icon">
        <span class="dashicons dashicons-flag" aria-hidden="true"></span>
        <input type="text" id="wppm_qe_end" class="wppm-qe-input" autocomplete="off" placeholder="<?php esc_attr_e('Not set','taskbuilder'); ?>"
          value="<?php echo esc_attr($end_val); ?>" data-orig="<?php echo esc_attr($end_val); ?>" <?php disabled(!$can_details); ?>>
      </div>
    </div>
  </div>

  <!-- Priority -->
  <div class="wppm-qe-field">
    <label id="wppm_qe_priority_label"><?php esc_html_e('Priority','taskbuilder'); ?></label>
    <div class="wppm-qe-chips" role="radiogroup" aria-labelledby="wppm_qe_priority_label" data-orig="<?php echo esc_attr($priority_id); ?>">
      <button type="button" class="wppm-qe-chip<?php echo empty($priority_id) ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo empty($priority_id) ? 'true' : 'false'; ?>" data-value="" <?php disabled(!$can_details); ?>><?php esc_html_e('None','taskbuilder'); ?></button>
      <?php foreach ( (array) $priorities as $pr ) {
        $on = ( (string) $pr->id === $priority_id ); ?>
        <button type="button" class="wppm-qe-chip<?php echo $on ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($pr->id); ?>"
          style="--chip-bg:<?php echo esc_attr($pr->bg_color); ?>;--chip-fg:<?php echo esc_attr($pr->color); ?>;" <?php disabled(!$can_details); ?>><span class="wppm-qe-chip-dot"></span><?php echo esc_html($pr->name); ?></button>
      <?php } ?>
    </div>
  </div>

  <!-- Assignees -->
  <div class="wppm-qe-field">
    <label for="wppm_qe_user_search"><?php esc_html_e('Assignees','taskbuilder'); ?></label>
    <div class="wppm-qe-people" id="wppm_qe_people" data-orig="<?php echo esc_attr( implode(',', $task_users) ); ?>">
      <?php foreach ( $task_users as $uid ) {
        $ud = get_userdata($uid);
        if ( !$ud ) { continue; } ?>
        <span class="wppm-qe-person" data-id="<?php echo esc_attr($uid); ?>">
          <?php echo get_avatar($uid, 40, 'mysteryman'); ?>
          <span class="wppm-qe-person-name"><?php echo esc_html($ud->display_name); ?></span>
          <?php if ( $can_users ) { ?>
            <button type="button" class="wppm-qe-person-remove" aria-label="<?php echo esc_attr( sprintf( __('Remove %s','taskbuilder'), $ud->display_name ) ); ?>" onclick="wppm_qe_remove_user(this);">&times;</button>
          <?php } ?>
        </span>
      <?php } ?>
      <span class="wppm-qe-people-empty"><?php esc_html_e('No one assigned','taskbuilder'); ?></span>
    </div>
    <?php if ( $can_users ) { ?>
      <div class="wppm-qe-search">
        <input type="text" id="wppm_qe_user_search" class="wppm-qe-input" autocomplete="off" placeholder="<?php esc_attr_e('Add people from this project...','taskbuilder'); ?>">
      </div>
    <?php } ?>
  </div>

  <!-- Existing description, sent back unchanged: the details endpoint always rewrites it. -->
  <textarea id="wppm_qe_description" hidden aria-hidden="true" tabindex="-1"><?php echo esc_textarea( isset($task_data['description']) ? $task_data['description'] : '' ); ?></textarea>
  <input type="hidden" id="wppm_qe_nonce_details" value="<?php echo esc_attr( wp_create_nonce('wppm_set_change_task_details') ); ?>">
  <input type="hidden" id="wppm_qe_nonce_status" value="<?php echo esc_attr( wp_create_nonce('wppm_set_change_task_status') ); ?>">
  <input type="hidden" id="wppm_qe_nonce_users" value="<?php echo esc_attr( wp_create_nonce('wppm_set_task_users') ); ?>">
  <input type="hidden" id="wppm_qe_can" value="<?php echo esc_attr( ($can_details ? 'd' : '') . ($can_status ? 's' : '') . ($can_users ? 'u' : '') ); ?>">
</form>
<script>
jQuery(function(){
  var $f = jQuery('#wppm_qe_form');

  // Status dot follows the selected status color.
  var syncDot = function(){
    var c = jQuery('#wppm_qe_status option:selected').attr('data-color') || '#94a3b8';
    jQuery('#wppm_qe_status_dot').css('background-color', c);
  };
  jQuery('#wppm_qe_status').on('change', syncDot);
  syncDot();

  // Date pickers (same format as the Edit Task Details dialog).
  if (typeof jQuery.fn.flatpickr === 'function') {
    jQuery('#wppm_qe_start, #wppm_qe_end').each(function(){
      if (!this.disabled) {
        jQuery(this).flatpickr({ enableTime: true, dateFormat: 'Y-m-d H:i', allowInput: true });
      }
    });
  }

  // Priority chips.
  $f.find('.wppm-qe-chip').on('click', function(){
    jQuery(this).addClass('is-active').attr('aria-checked','true')
      .siblings('.wppm-qe-chip').removeClass('is-active').attr('aria-checked','false');
  });

  // Assignee search (project members only — same source as the task page's Users dialog).
  var $search = jQuery('#wppm_qe_user_search');
  if ($search.length && typeof $search.autocomplete === 'function') {
    $search.autocomplete({
      minLength: 0,
      appendTo: $search.parent(),
      source: function(request, response){
        jQuery.getJSON(wppm_admin.ajax_url, {
          action: 'wppm_filter_autocomplete',
          term: request.term,
          field: 'task_user_name',
          task_id: <?php echo (int) $task_id; ?>,
          proj_id: <?php echo (int) $task_project; ?>
        }, function(data){ response(data); });
      },
      open: function(){
        // The search is the last field, so the menu opens below the popup body's visible area.
        // Scroll the popup body so the whole list is visible and can be scrolled.
        var menu = jQuery(this).autocomplete('widget')[0];
        if (menu && menu.scrollIntoView) { menu.scrollIntoView({ block: 'nearest' }); }
      },
      select: function(event, ui){
        if (ui.item && ui.item.user_id) { wppm_qe_add_user(ui.item.user_id, ui.item.label); }
        jQuery(this).val('');
        return false;
      }
    }).on('focus', function(){ jQuery(this).autocomplete('search', ''); })
      .on('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); } });
  }

  setTimeout(function(){ jQuery('#wppm_qe_title:not(:disabled)').trigger('focus'); }, 50);
});
</script>
<?php
$body = ob_get_clean();

ob_start();
?>
<?php if ( $can_details ) { ?>
<button type="button" class="btn wppm-qe-open" onclick="wppm_qe_full_edit();" title="<?php esc_attr_e('All fields, including the description','taskbuilder'); ?>"><span class="dashicons dashicons-edit-page" aria-hidden="true"></span><?php esc_html_e('Edit Task','taskbuilder'); ?></button>
<?php } ?>
<span class="wppm-qe-footer-spacer"></span>
<button type="button" class="btn wppm-qe-cancel" onclick="wppm_qe_cancel();"><?php esc_html_e('Cancel','taskbuilder'); ?></button>
<button type="button" class="btn wppm_task_popup_action wppm_popup_action wppm-qe-save" onclick="wppm_qe_save();"><?php esc_html_e('Save','taskbuilder'); ?></button>
<?php
$footer = ob_get_clean();

echo wp_json_encode( array(
  'body'   => $body,
  'footer' => $footer,
) );
