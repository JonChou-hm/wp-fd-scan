<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
} 
global $current_user,$wpdb,$wppmfunction;
$project_id  = isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : '' ;
$project = $wppmfunction->get_project($project_id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$public_project=$wppmfunction->get_project_meta($project_id,'public_project',true);
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || ($current_user->ID && $current_user->has_cap('wppm_admin')) || ($project['created_by']==$current_user->ID && $wppm_current_user_capability == 'wppm_manager'))) {exit;}
ob_start();
?>
<?php $wppm_vis_is_public = ( (string) $public_project === '1' ); ?>
<div class="wppm-vis" data-project="<?php echo esc_attr($project_id); ?>">
    <div class="wppm-vis-head">
        <span class="wppm-vis-label" id="wppm_vis_label"><?php echo esc_html_e('Change Project visibility','taskbuilder');?></span>
        <span class="wppm-vis-status" aria-live="polite"
            data-saving="<?php esc_attr_e('Saving...','taskbuilder'); ?>"
            data-saved="<?php esc_attr_e('Saved','taskbuilder'); ?>"
            data-error="<?php esc_attr_e('Not saved','taskbuilder'); ?>"></span>
    </div>
    <div class="wppm-vis-options" role="radiogroup" aria-labelledby="wppm_vis_label">
        <!-- Radios (same name and values as before): only one can be on, and the
             existing wppm_select_project_visibility() reads the checked one. -->
        <label class="wppm-vis-option">
            <input type="radio" name="wppm_project_visibility_option" value="0" <?php checked( !$wppm_vis_is_public ); ?>>
            <span class="wppm-vis-icon is-private" aria-hidden="true"><span class="dashicons dashicons-lock"></span></span>
            <span class="wppm-vis-text">
                <span class="wppm-vis-title"><?php echo esc_html_e('Private','taskbuilder');?></span>
                <span class="wppm-vis-desc"><?php esc_html_e('Only users added to this project can see it.','taskbuilder'); ?></span>
            </span>
            <span class="wppm-vis-check" aria-hidden="true"></span>
        </label>
        <label class="wppm-vis-option">
            <input type="radio" name="wppm_project_visibility_option" value="1" <?php checked( $wppm_vis_is_public ); ?>>
            <span class="wppm-vis-icon is-public" aria-hidden="true"><span class="dashicons dashicons-admin-site-alt3"></span></span>
            <span class="wppm-vis-text">
                <span class="wppm-vis-title"><?php echo esc_html_e('Public','taskbuilder');?></span>
                <span class="wppm-vis-desc"><?php esc_html_e('Every Taskbuilder user can see this project.','taskbuilder'); ?></span>
            </span>
            <span class="wppm-vis-check" aria-hidden="true"></span>
        </label>
    </div>
    <p class="wppm-vis-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><?php esc_html_e('Changes are saved as soon as you pick an option.','taskbuilder'); ?></p>
</div>
<input type="hidden" name="wppm_proj_visibility_ajax_nonce" id="wppm_proj_visibility_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_change_project_visibility' ) ); ?>">
<script>
jQuery(function(){
  // Scoped to this dialog (the old handler unticked every checkbox on the page).
  jQuery('.wppm-vis input[name="wppm_project_visibility_option"]').on('change', function(){
    var $status = jQuery('.wppm-vis-status');
    $status.removeClass('is-saved is-error').addClass('is-saving').text($status.attr('data-saving'));
    var req = wppm_select_project_visibility(<?php echo (int) $project_id; ?>);
    if (req && typeof req.done === 'function') {
      req.done(function(){
        $status.removeClass('is-saving').addClass('is-saved').text($status.attr('data-saved'));
      }).fail(function(){
        $status.removeClass('is-saving').addClass('is-error').text($status.attr('data-error'));
      });
    }
  });
});
</script>
<?php
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_popup_close"  onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<?php

$footer = ob_get_clean();

$response = array(
   'body'      => $body,
   'footer'    => $footer
);

echo wp_json_encode($response);