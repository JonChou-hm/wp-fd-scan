<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
} 
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$wppm_ap_settings = get_option("wppm-ap-settings");
?>
<form id="wppm_frm_rich_text_editor_settings" method="post" action="javascript:wppm_set_rich_text_editor_settings();">
    <div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs-category/settings/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
    <span>
      <label><?php echo esc_html_e('Enable','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable rich text editor .','taskbuilder');?></p>
    <select class="form-control" name="wppm_rich_text_editor_setting" id="wppm_rich_text_editor_setting">
      <option value="1" <?php selected( $wppm_rich_text_editor, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_rich_text_editor, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Toolbar actions','taskbuilder');?></label>
    </span><br>
    <div class="checkboxes-group">
        <?php
        $toolbar = $wppmfunction->wppm_toolbar_options_setting();
        foreach ( $toolbar as $action ) :
            ?>
            <div class="inner-group">
                <?php
                  $checked =  $wppm_toolbar_actions[$action['value']] == 1  ? 'checked' : '';
                ?>
                <input name="wppm_toolbar[]" type="checkbox" <?php echo esc_attr( $checked ); ?> value="<?php echo esc_attr( $action['value'] ); ?>">
                <?php echo esc_attr( $action['name'] ); ?>
            </div>
            <?php
        endforeach;
        ?>
    </div>
    <hr>
    <button type="submit" class="wppm-submit-btn" style="background-color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-bg-color'])?>!important;color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-text-color'])?>!important;"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
    <span class="wppm_submit_wait" style="display:none;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/loading_buffer.svg'); ?>" alt="edit"></span>  
    <input type="hidden" name="action" value="wppm_set_rich_text_editor_settings" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_rich_text_editor_settings' ) ); ?>">
</form>