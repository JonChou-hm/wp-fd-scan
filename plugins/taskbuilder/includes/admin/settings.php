<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction,$current_user;
$popup_settings = get_option("wppm-ap-modal");
$wppm_ap_settings = get_option("wppm-ap-settings");
if (!($current_user->ID && $current_user->has_cap('wppm_admin') || $current_user->has_cap('manage_options'))) {
	exit;
}
?>
<div class="wppm_bootstrap wppm-st-shell">
  <div class="wppm-st-header">
    <span class="wppm-st-header-icon" aria-hidden="true"><span class="dashicons dashicons-admin-settings"></span></span>
    <div class="wppm-st-header-text">
      <span class="wppm-heading-inline wppm_email_notification_header">
        <?php echo esc_html_e('Settings','taskbuilder');?>
      </span>
      <span class="wppm-st-header-subtitle"><?php echo esc_html__('Configure how projects and tasks work for your team.','taskbuilder'); ?></span>
    </div>
  </div>
  <div class="row wppm-st-layout">
    <div class="col-sm-4 wppm_setting_col1">
      <ul class="nav nav-pills nav-stacked wppm_setting_pills">
        <li id="wppm_settings_general" role="presentation" class="active"><a href="javascript:wppm_get_general_settings();"><?php echo esc_html_e('General','taskbuilder');?></a></li>
        <li id="wppm_settings_page" role="presentation" class="active"><a href="javascript:wppm_get_page_settings();"><?php echo esc_html_e('Page Setting','taskbuilder');?></a></li>
        <li id="wppm_settings_category" role="presentation"><a href="javascript:wppm_get_category_settings();"><?php echo esc_html_e('Project Categories','taskbuilder');?></a></li>
        <li id="wppm_settings_proj_status" role="presentation"><a href="javascript:wppm_get_proj_status_settings();"><?php echo esc_html_e('Project Statuses','taskbuilder');?></a></li>
        <li id="wppm_settings_task_priorities" role="presentation"><a href="javascript:wppm_get_task_prioriy_settings();"><?php echo esc_html_e('Tasks Priorities','taskbuilder');?></a></li>
        <li id="wppm_settings_task_status" role="presentation"><a href="javascript:wppm_get_task_status_settings();"><?php echo esc_html_e('Task Statuses','taskbuilder');?></a></li>
        <li id="wppm_settings_miscellaneous" role="presentation"><a href="javascript:wppm_get_miscellaneous_settings();"><?php echo esc_html_e('Miscellaneous','taskbuilder');?></a></li>
        <li id="wppm_settings_appearance" role="presentation"><a href="javascript:wppm_get_appearance_settings();"><?php echo esc_html_e('Appearance','taskbuilder');?></a></li>
        <li id="wppm_settings_coworker" role="presentation"><a href="javascript:wppm_get_coworker_permission_settings();"><?php echo esc_html_e('Co-workers Permission','taskbuilder');?></a></li>
        <li id="wppm_settings_rich_text_editor" role="presentation"><a href="javascript:wppm_get_rich_text_editor_settings();"><?php echo esc_html_e('Rich Text Editor','taskbuilder');?></a></li>
        <li id="wppm_settings_print_task" role="presentation"><a href="javascript:wppm_get_print_task_settings();"><?php echo esc_html_e('Print Task','taskbuilder');?></a></li>
        <li id="wppm_settings_ai" role="presentation"><a href="javascript:wppm_get_ai_settings();"><?php echo esc_html_e('AI Assistant','taskbuilder');?></a></li>
        <?php do_action('wppm_after_setting_pills');?>
        <?php foreach ( wppm_get_locked_pro_addons_by_placement('settings') as $wppm_addon_key => $wppm_addon ) : ?>
        <li id="wppm_settings_pro_<?php echo esc_attr( $wppm_addon_key ); ?>" role="presentation" class="wppm-locked-pill">
          <a href="javascript:void(0);" onclick="wppm_show_pro_addon_upsell('wppm_settings_pro_<?php echo esc_js( $wppm_addon_key ); ?>', '<?php echo esc_js( $wppm_addon['label'] ); ?>', '<?php echo esc_js( $wppm_addon['description'] ); ?>', '<?php echo esc_js( wppm_pro_upgrade_url() ); ?>', '<?php echo esc_js( $wppm_addon['details_url'] ); ?>');">
            <span class="wppm-pro-pill-lock"><?php echo wppm_pro_lock_svg( 12, '#999' ); ?></span> <?php echo esc_html( $wppm_addon['label'] ); ?> <span class="wppm-pro-badge" title="<?php esc_attr_e( 'Pro feature', 'taskbuilder' ); ?>"><?php echo wppm_pro_badge_svg(); ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="wppm-st-main">
      <div class="wppm-st-panel-head">
        <h2 class="wppm-st-panel-title" id="wppm_st_panel_title"><?php echo esc_html_e('General','taskbuilder');?></h2>
      </div>
      <div class="col-sm-8 wppm_setting_col2"></div>
    </div>
    <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success">  
      <span class="wppm_alert_text"></span>
      </div>
      <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"><span class="wppm_alert_text"></span>
    </div>
  </div>
  
</div>
<!-- Pop-up snippet start -->
<div id="wppm_popup_background" style="display:none;"></div>
<div id="wppm_popup_container" style="display:none;">
  <div class="wppm_bootstrap">
    <div class="row">
      <div id="wppm_popup" class="col-xs-10 col-xs-offset-1 col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
        <div id="wppm_popup_title" class="row"><h3><?php echo esc_html_e('Modal Title','taskbuilder');?></h3></div>
        <div id="wppm_popup_body" class="row"><?php echo esc_html_e('I am body!','taskbuilder');?></div>
        <div id="wppm_popup_footer" class="row">
          <button type="button" class="btn wppm_popup_close"><?php echo esc_html_e('Close','taskbuilder');?></button>
          <button type="button" class="btn wppm_popup_action"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
        </div>
      </div>
    </div>
  </div>
</div>
<style>
  #wppm_popup_title{
  background-color: <?php echo esc_attr($popup_settings['header-bg-color'])?>;
  }
  #wppm_popup_title h3{
    color:<?php echo esc_attr( $popup_settings['header-text-color'])?>;
  }
  #wppm_popup_body{
    background-color: <?php echo esc_attr($popup_settings['body-bg-color'])?>!important;
  }
  #wppm_popup_body label{
    color:<?php echo esc_attr( $popup_settings['body-label-color'])?>;
  }
  #wppm_popup_body input{
    color:<?php echo esc_attr( $popup_settings['body-text-color'])?>;
  }
  #wppm_popup_body select{
    color:<?php echo esc_attr( $popup_settings['body-text-color'])?>;
  }
  #wppm_popup_body span {
    color:<?php echo esc_attr( $popup_settings['body-text-color'])?>;
  }
  #wppm_popup_body .select2-results__options {
    color:<?php echo esc_attr( $popup_settings['body-text-color'])?>;
  }
  #wppm_popup_footer{
    background-color: <?php echo esc_attr($popup_settings['footer-bg-color'])?>!important;
  }
  .wppm_popup_action{
    background-color: <?php echo esc_attr($popup_settings['action-btn-bg-color'])?>!important;
    color:<?php echo esc_attr( $popup_settings['action-btn-text-color'])?>!important;
  }
  .wppm_bootstrap .nav-pills > li.active > a,
  .wppm_bootstrap .nav-pills > li.active > a:hover,
  .wppm_bootstrap .nav-pills > li.active > a:focus {
    color: <?php echo esc_attr( $wppm_ap_settings['tab-text-color'])?>!important;
    background-color:<?php echo esc_attr($wppm_ap_settings['tab-background-color'])?>!important;
  }
</style>
<!-- Pop-up snippet end -->
<script>
    jQuery(document).ready(function(){
      wppm_get_general_settings();
      // Panel title follows the selected nav item (core, add-on and Pro items alike).
      jQuery(document).on('click', '.wppm-st-shell .wppm_setting_pills > li > a', function(){
        var label = jQuery(this).clone().children('.wppm-pro-badge, .wppm-pro-pill-lock').remove().end().text().trim();
        if (label) { jQuery('#wppm_st_panel_title').text(label); }
      });
    });

    function wppm_show_pro_addon_upsell(pillId, label, description, upgradeUrl, detailsUrl) {
      jQuery('.wppm_setting_pills li').removeClass('active');
      jQuery('#' + pillId).addClass('active');
      var html = '<div class="wppm-pro-teaser wppm-pro-teaser-inline">'
        + '<div class="wppm-pro-teaser-icon"><span class="wppm-pro-teaser-lock"><?php echo wppm_pro_lock_svg( 12 ); ?></span></div>'
        + '<span class="wppm-pro-teaser-eyebrow"><?php echo esc_js( __( 'Pro feature', 'taskbuilder' ) ); ?></span>'
        + '<h2>' + label + ' <span class="wppm-pro-badge" title="<?php echo esc_js( __( 'Pro feature', 'taskbuilder' ) ); ?>"><?php echo wppm_pro_badge_svg( 18 ); ?></span></h2>'
        + '<p>' + description + '</p>'
        + '<div class="wppm-pro-teaser-actions">'
        + '<a href="' + upgradeUrl + '" target="_blank" rel="noopener noreferrer" class="btn btn-success"><?php echo esc_js( __( 'Upgrade to Pro', 'taskbuilder' ) ); ?></a>'
        + '<a href="' + detailsUrl + '" target="_blank" rel="noopener noreferrer" class="btn btn-default"><?php echo esc_js( __( 'View Details', 'taskbuilder' ) ); ?></a>'
        + '</div>'
        + '<div class="wppm-pro-teaser-note"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php echo esc_js( __( 'Included in every Taskbuilder Pro plan', 'taskbuilder' ) ); ?></div>'
        + '</div>';
      jQuery('.wppm_setting_col2').html(html);
    }
</script>