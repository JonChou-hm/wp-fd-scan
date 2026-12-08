<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
ob_start();
include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_project_tasks_table.php';
$body = ob_get_clean();
ob_start();
?>
<div class="col-md-3" style="text-align: right;">
		<button type="button" class="btn <?php echo (isset($project_id))?'wppm_popup_close':'wppm_task_popup_close'?>" onclick="<?php echo (isset($project_id))?'wppm_modal_close();':'wppm_task_modal_close();'?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
</div><?php

$footer = ob_get_clean();

$response = array(
  'body'      => $body,
	'footer'    => $footer
);

echo wp_json_encode($response);