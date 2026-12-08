<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wppmfunction;
if (!($current_user->ID && $current_user->has_cap('wppm_admin') || $current_user->has_cap('manage_options'))) {
	exit;
}
$id = isset($_POST) && isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : 0;
if(!$id) die();
$user_role = get_option('wppm_user_role');
$wppm_email_notificatins = get_option('wppm_email_notification');
$notification_types = $wppmfunction->get_email_notification_types();
$directionality = $wppmfunction->check_rtl();
if(!empty($wppm_email_notificatins)){
  foreach($wppm_email_notificatins as $key=>$email){
    if($id==$key){
      $type = $email['type'];
      $subject = $email['subject'];
      $body = $email['body'];
      $recipients = $email['recipients'];
    }
  }
}
?>
<div class="wppm-en-panel-head">
  <span class="wppm-en-back" role="button" tabindex="0" onclick="wppm_get_en_task_notifications();" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_en_task_notifications();}"><span class="dashicons dashicons-arrow-left-alt2"></span><?php echo esc_html_e('Project And Task Notifications','taskbuilder');?></span>
  <h4 class="wppm-en-panel-title"><?php echo esc_html_e('Edit email notification','taskbuilder');?><?php if(!empty($notification_types[$type])){ ?> <span class="wppm-en-type-chip"><?php echo esc_html($notification_types[$type]); ?></span><?php } ?></h4>
</div>
<form id="wppm_edit_email_notification_settings" class="wppm-en-form" method="post" action="javascript:wppm_set_edit_email_notification();">
  <div class="form-group">
    <label for="wppm_en_type"><?php echo esc_html_e('Type','taskbuilder');?></label>
    <p class="help-block"><?php echo esc_html_e('Select event to send this email.','taskbuilder');?></p>
    <select class="form-control" name="wppm_en_type" id="wppm_en_type">
      <?php foreach ($notification_types as $key => $value) :?>
        <option <?php echo esc_attr($key)==esc_attr($type) ?'selected="selected"':''?> value="<?php echo esc_attr($key)?>"><?php echo (esc_html($value))?></option>
      <?php endforeach;?>
    </select>
  </div>
  <div class="form-group">
    <label for="wppm_en_subject"><?php echo esc_html_e('Email Subject','taskbuilder');?></label>
    <p class="help-block"><?php echo esc_html_e('Subject for email to send.','taskbuilder');?></p>
    <input type="text" class="form-control" name="wppm_en_subject" id="wppm_en_subject" value="<?php echo esc_attr( wp_unslash( $subject ) ); ?>" />
  </div>
  <div class="form-group wppm-en-body-group">
    <label for="wppm_en_body"><?php echo esc_html_e('Email Body','taskbuilder');?></label>
    <p class="help-block"><?php echo esc_html_e('Body for email to send. Use macros for project and task specific details. Macros will get replaced by its value while sending an email.','taskbuilder');?></p>
    <div class="text-right wppm-en-editor-toggle">
      <button id="visual" class="btn btn-primary btn-xs" type="button" onclick="wppm_get_tinymce('wppm_en_body','email_body');"><?php echo esc_html_e('Visual', 'taskbuilder');?></button>
      <button id="text" class="btn btn-default btn-xs" type="button" onclick="wppm_get_textarea()"><?php echo esc_html_e('Text', 'taskbuilder');?></button>
    </div>
		<textarea type="text" class="form-control" name="wppm_en_body" id="wppm_en_body"><?php echo (esc_textarea(wp_unslash($body)))?></textarea>
    <div class="row attachment_link wppm-en-macros">
        <span role="button" tabindex="0" onclick="wppm_get_templates(); " onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_templates();}"><span class="dashicons dashicons-editor-code"></span><?php echo esc_html_e('Insert Macros','taskbuilder') ?></span>
    </div>
  </div>
  <div class="form-group">
    <label for=""><?php echo esc_html_e('Recipients','taskbuilder');?></label>
    <p class="help-block"><?php echo esc_html_e('Select roles who will receive email notifications.','taskbuilder');?></p>
    <div class="row wppm-en-recipients">
      <?php foreach ($user_role as $key => $role ) : ?>
        <label class="col-sm-4 wppm-en-recipient" style="margin-bottom:10px; display:flex;">
          <div style="width:25px;"><input type="checkbox" <?php echo esc_attr(in_array($key,$recipients))?'checked="checked"':''?> name="wppm_en_recipients[]" value="<?php echo esc_attr($key) ?>" /></div>
          <div style="padding-top:3px;"><?php echo esc_html($role['label']) ?></div>
        </label>
      <?php endforeach;?>
      <?php if($type=='new_project' || $type=='new_task'){ 
            $style='display:none';
        } else{
            $style='display:flex';
        }?>
      <label class="col-sm-4 prev_assigned wppm-en-recipient" style="margin-bottom:10px;<?php echo esc_attr($style) ?>">
				<div style="width:25px;"><input type="checkbox" <?php echo esc_attr(in_array('previously_assigned_user',$recipients))?'checked="checked"':''?> name="wppm_en_recipients[]" value="previously_assigned_user" /></div>
				<div style="padding-top:3px;"><?php echo esc_html_e('Previously Assigned Users','taskbuilder')?></div>
			</label>
		</div>
    <div class="row wppm-en-recipients">
      <label class="col-sm-4 proj_creator wppm-en-recipient" style="margin-bottom:10px;display:flex;">
      <div style="width:25px;"><input type="checkbox" <?php echo esc_attr(in_array('project_creator',$recipients))?'checked="checked"':''?> name="wppm_en_recipients[]" value="project_creator" /></div>
      <div style="padding-top:3px;"><?php echo esc_html_e('Project Creator','taskbuilder')?></div>
    </label>
    <?php 
    if($type=='new_task' || $type=='change_task_status' || $type=='change_task_assign_users'|| $type=='new_discussion'){ 
      $tc_style='margin-bottom:10px;display:flex';
    } else{
      $tc_style='display:none';
    }?>
      <label class="col-sm-4 task_creator wppm-en-recipient" style="<?php echo esc_attr($tc_style)?>">
        <div style="width:25px;"><input type="checkbox" <?php echo esc_attr(in_array('task_creator',$recipients))?'checked="checked"':''?> name="wppm_en_recipients[]" value="task_creator" /></div>
        <div style="padding-top:3px;"><?php echo esc_html_e('Task Creator','taskbuilder')?></div>
      </label>
    </div>
    <?php do_action('wppm_en_after_edit_recipients',$recipients);?>
  </div>
  <?php do_action('wppm_get_edit_email_notification',$id);?>
  
  <div class="wppm-en-actions">
  <button type="submit" class="wppm-submit-btn"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
  <img class="wppm_submit_wait" style="display:none;" src="<?php echo esc_url((WPPM_PLUGIN_URL)).'asset/images/ajax-loader@2x.gif';?>">
  </div>
  <input type="hidden" name="action" value="wppm_set_edit_email_notification" />
  <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_edit_email_notification' ) ); ?>">
	<input type="hidden" name="id" value="<?php echo (esc_attr($id)) ?>" />
</form>

<script>
  tinymce.remove();
  tinymce.init({ 
    selector:'#wppm_en_body',
    body_id: 'email_body',
    menubar: false,
    statusbar: false,
    height : '200',
    plugins: [
        'lists link image directionality'
    ],
    image_advtab: true,
    toolbar: 'bold italic underline blockquote | alignleft aligncenter alignright | bullist numlist | rtl | link image',
    branding: false,
    autoresize_bottom_margin: 20,
    browser_spellcheck : true,
    relative_urls : false,
    remove_script_host : false,
    convert_urls : true,
    setup: function (editor) {
    }
  });
</script>
<script>
  jQuery('#wppm_en_type').on('change', function(){  
    if(jQuery('#wppm_en_type').val() == 'new_ticket'){
      jQuery('.prev_assigned').css({"display" : "none"});
    } else{
      jQuery('.prev_assigned').css({"display" : "flex"});
    }
  });
</script>