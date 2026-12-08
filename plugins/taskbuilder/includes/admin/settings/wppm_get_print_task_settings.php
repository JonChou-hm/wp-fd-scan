<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;
$wppm_print_settings = get_option('wppm_print_settings');
$wppm_font_size = isset($wppm_print_settings['wppm_print_body_font_size']) ? $wppm_print_settings['wppm_print_body_font_size'] : '10';  
?>
<form id="wppm_print_task_settings" method="post" action="javascript:wppm_set_print_task_settings();">
  <h4 style="margin-bottom:20px;"><?php echo esc_html_e('Print Task Settings','taskbuilder');?></h4>
   <div class="form-group">
    <label for="wppm_print_body_font_size"><?php echo esc_html_e('Body Font Size(px)','taskbuilder');?></label>
    <p class="help-block"><?php echo esc_html_e('Set the body font size for the print view.','taskbuilder');?></p>
    <input type="text" class="form-control" name="wppm_print_body_font_size" id="wppm_print_body_font_size" value="<?php echo esc_attr($wppm_font_size);?>" />
  </div>
  <hr>
  <?php do_action('wppm_get_print_general_settings');?>
  <button type="submit" class="wppm-submit-btn"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
  <span class="wppm_submit_wait" style="display:none;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/loading_buffer.svg'); ?>" alt="loading_icon"></span>  
  <input type="hidden" name="action" value="wppm_set_print_task_settings" />
  <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_print_task_settings' ) ); ?>">
</form>