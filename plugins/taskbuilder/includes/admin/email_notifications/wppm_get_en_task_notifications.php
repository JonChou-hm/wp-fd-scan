<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wppmfunction, $wpdb;
if (!($current_user->ID && $current_user->has_cap('wppm_admin') || $current_user->has_cap('manage_options'))) {
	exit;
}
$wppm_email_notificatins = get_option('wppm_email_notification');
$notification_types = $wppmfunction->get_email_notification_types();
?>
<?php
// Recipient keys -> readable labels (project roles + the special recipients the edit form offers).
$wppm_en_role_labels = array();
$wppm_en_user_roles = get_option('wppm_user_role');
if(is_array($wppm_en_user_roles)){
  foreach($wppm_en_user_roles as $wppm_en_rk => $wppm_en_rv){
    if(!empty($wppm_en_rv['label'])){ $wppm_en_role_labels[(string) $wppm_en_rk] = $wppm_en_rv['label']; }
  }
}
$wppm_en_role_labels['previously_assigned_user'] = __('Previously Assigned Users','taskbuilder');
$wppm_en_role_labels['project_creator'] = __('Project Creator','taskbuilder');
$wppm_en_role_labels['task_creator'] = __('Task Creator','taskbuilder');
// Icon per event type (unknown/add-on types fall back to a generic envelope).
$wppm_en_icons = array(
  'new_project' => 'portfolio', 'new_task' => 'plus-alt',
  'change_project_status' => 'update', 'change_task_status' => 'update',
  'change_project_assign_users' => 'groups', 'change_task_assign_users' => 'groups',
  'new_discussion' => 'admin-comments', 'new_proj_discussion' => 'admin-comments',
);
?>
<div class="wppm-en-panel-head">
  <h3 class="wppm-en-panel-title wppm-title"><?php echo esc_html_e('Email Notifications','taskbuilder');?></h3>
  <p class="wppm-en-panel-desc"><?php echo esc_html__('Pick an event to edit its subject, message and recipients.','taskbuilder'); ?></p>
</div>
<div class="wppm-en-list">
  <?php if(!empty($wppm_email_notificatins)){
    foreach ( $wppm_email_notificatins as $key=>$email_template ) :
    $wppm_en_type_key = isset($email_template['type']) ? $email_template['type'] : '';
    $type  = isset($notification_types[$wppm_en_type_key]) ? $notification_types[$wppm_en_type_key] : '';
    $wppm_en_icon = isset($wppm_en_icons[$wppm_en_type_key]) ? $wppm_en_icons[$wppm_en_type_key] : 'email';
    $wppm_en_subject = isset($email_template['subject']) ? wp_unslash($email_template['subject']) : '';
    $wppm_en_recipients = (isset($email_template['recipients']) && is_array($email_template['recipients'])) ? $email_template['recipients'] : array();
    ?>
    <div class="wppm-en-item" role="button" tabindex="0" onclick="wppm_get_edit_email_notification(<?php echo esc_js($key)?>);" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_edit_email_notification(<?php echo esc_js($key)?>);}">
      <span class="wppm-en-item-icon" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr($wppm_en_icon); ?>"></span></span>
      <span class="wppm-en-item-body">
        <span class="wppm-en-item-title"><?php echo esc_html($type); ?></span>
        <?php if($wppm_en_subject !== ''){ ?>
          <span class="wppm-en-item-subject" title="<?php echo esc_attr($wppm_en_subject); ?>"><?php echo esc_html($wppm_en_subject); ?></span>
        <?php } ?>
        <span class="wppm-en-item-recipients">
          <?php if(empty($wppm_en_recipients)){ ?>
            <span class="wppm-en-chip is-warning"><span class="dashicons dashicons-warning"></span><?php echo esc_html__('No recipients','taskbuilder'); ?></span>
          <?php } else {
            foreach($wppm_en_recipients as $wppm_en_r){
              $wppm_en_r = (string) $wppm_en_r;
              $wppm_en_label = isset($wppm_en_role_labels[$wppm_en_r]) ? $wppm_en_role_labels[$wppm_en_r] : ucwords(str_replace(array('_','-'), ' ', $wppm_en_r)); ?>
              <span class="wppm-en-chip"><?php echo esc_html($wppm_en_label); ?></span>
          <?php }
          } ?>
        </span>
      </span>
      <span class="wppm-en-item-edit"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""><?php echo esc_html__('Edit','taskbuilder'); ?></span>
    </div>
	<?php endforeach;
  } ?>
</div>