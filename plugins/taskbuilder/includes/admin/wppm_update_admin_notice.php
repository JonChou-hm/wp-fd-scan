<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
if (!get_option('wppm_show_update_notice')) {
    return;
}

?>
<div class="notice notice-success is-dismissible">
    <p>
    <strong> <?php echo esc_html__('Taskbuilder Updated!', 'taskbuilder'); ?></strong><br>
    <?php echo esc_html__('The menu has moved to', 'taskbuilder'); ?> <b><?php echo esc_html__('Taskbuilder', 'taskbuilder'); ?></b>.  
    <?php echo esc_html__('You can now access', 'taskbuilder'); ?> <b> <?php echo esc_html__('Projects, Tasks and Dashboard etc.', 'taskbuilder'); ?>  </b> <?php echo esc_html__('from the new menu.', 'taskbuilder'); ?>
    </p>
</div>
<?php
delete_option('wppm_show_update_notice');
?>