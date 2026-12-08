<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wppmfunction,$wpdb,$current_user;
if (!($current_user->ID || $current_user->has_cap('manage_options'))) {
	exit;
}
$is_addons = apply_filters( 'wppm_is_add_on_installed', false );
$addons_url = 'https://taskbuilder.net/add-ons/';
if($is_addons) {
  $license_message = esc_html__('Enter your add-ons license keys here to receive updates for purchased add-ons. If your license key has expired, please renew your license.','taskbuilder');
} else {
  $license_message = sprintf(
      esc_html__('No add-ons installed. See available add-ons - %1$s.', 'taskbuilder'),
      '<a href="' . esc_url($addons_url) . '" target="_blank" rel="noopener noreferrer">' 
          . esc_url($addons_url) . 
      '</a>'
  );
}
$license_message = '<h4>' . $license_message . '</h4>';
?>
<div class="wppm_bootstrap wppm-lic-shell<?php echo $is_addons ? '' : ' wppm-lic-empty'; ?>">

  <div class="wppm-lic-header">
    <div class="wppm-lic-header-text">
      <h3 class="wppm-lic-title"><span class="wppm-lic-title-icon" aria-hidden="true"><span class="dashicons dashicons-admin-network"></span></span><?php echo esc_html_e('License','taskbuilder');?></h3>
      <p class="wppm-lic-subtitle"><?php esc_html_e('Manage license keys for your Taskbuilder add-ons.','taskbuilder'); ?></p>
    </div>
    <a href="https://taskbuilder.net/support/" target="_blank" rel="noopener noreferrer" class="wppm-lic-help"><span class="dashicons dashicons-sos" aria-hidden="true"></span><?php esc_html_e('Need Help?','taskbuilder');?></a>
  </div>
  <div class="row wppm-lic-notice">
    <span class="wppm-lic-notice-icon dashicons <?php echo $is_addons ? 'dashicons-info-outline' : 'dashicons-admin-plugins'; ?>" aria-hidden="true"></span>
    <?php echo !empty($license_message) ? wp_kses_post($license_message) : ''; ?>
  </div>
  <div class="row wppm-lic-grid"><?php do_action('wppm_addon_license_area')?></div>

  <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
    <i class="fa fa-check-circle"></i> <span class="wppm_alert_text"></span>
  </div>
  
  <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
    <i class="fa fa-exclamation-triangle"></i> <span class="wppm_alert_text"></span>
  </div>
  
</div>

<!-- Pop-up snippet start -->
<div id="wppm_popup_background" style="display:none;"></div>
<div id="wppm_popup_container" style="display:none;">
  <div class="wppm_bootstrap">
    <div class="row">
      <div id="wppm_popup" class="col-xs-10 col-xs-offset-1 col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
        <div id="wppm_popup_title" class="row"><h3><?php echo esc_html_e('Modal Title','taskbuilder');?></h3></h3></div>
        <div id="wppm_popup_body" class="row"><?php echo esc_html_e('I am body!','taskbuilder');?></div>
        <div id="wppm_popup_footer" class="row">
          <button type="button" class="btn wppm_popup_close"><?php echo esc_html_e('Close','taskbuilder');?></button>
          <button type="button" class="btn wppm_popup_action"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
        </div>
      </div>
    </div>
  </div>
</div>
<!-- Pop-up snippet end -->

<?php
add_action('admin_footer', 'wppm_page_inline_script');
function wppm_page_inline_script(){
  ?>
  <script>
    jQuery(document).ready(function(){
      wppm_get_general_settings();
      // Status pill on each add-on license card (an active license renders its key input disabled)
      jQuery('.wppm-lic-shell .wppm_addon_license_container').each(function(){
        var card = jQuery(this);
        var active = card.find('.wppm_lic_body input').first().is(':disabled');
        card.addClass(active ? 'wppm-lic-is-active' : 'wppm-lic-is-inactive');
        jQuery('<span class="wppm-lic-status"></span>')
          .text(active ? '<?php echo esc_js(__('Active','taskbuilder')); ?>' : '<?php echo esc_js(__('Not activated','taskbuilder')); ?>')
          .appendTo(card.find('.wppm_lic_title').first());
        card.find('.wppm_lic_body input').first().attr('placeholder', '<?php echo esc_js(__('Enter license key','taskbuilder')); ?>');
      });
    });
  </script>
  <?php
}
?>