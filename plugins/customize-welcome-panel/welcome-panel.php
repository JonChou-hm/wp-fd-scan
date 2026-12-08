<?php
/*
Plugin Name: Customize The Welcome Panel
Plugin URI: http://wpquickadminthemes.com
Description: It overlays portions of the original Welcome Panel on the Dashboard.
Version: 1.0
Author: Jessica
License: GPL2
*/

add_action('admin_head-index.php', 'wpse_57350_script_enqueuer');

	add_action('admin_menu', 'custom_welcome_screen');
	function custom_welcome_screen()
	{
		add_menu_page("Customized Welcome Screen", "Custom Welcome Panel", 0, "custom_welcome", "custom_welcome_screen_manager"); 
	}
	function custom_welcome_screen_manager()
	{
		if($_POST['welcome_text'] != "")
		{
			update_option("custom_welcome_screen_text", $_POST['welcome_text']);
		}

		$data = stripslashes(get_option("custom_welcome_screen_text"));
		if($data == "")
		add_option("custom_welcome_screen_text" , "");
		
		
		echo '<form method="post" action="" style="max-width: 90%;">';
		echo '<h1>Customize the Welcome Panel</h1>';
		wp_editor( $data, 'welcome_text', $settings = array('textarea_name' => 'welcome_text') );
		echo '</br></br><input type="submit" class="button-primary" value="Update welcome page text" />';
		echo '</form>';
	}


function wpse_57350_script_enqueuer() {
  $data = get_option("custom_welcome_screen_text");
    ?>
    <style type="text/css">
        #welcome-panel {opacity:0.01;} 
        p.welcome-panel-dismiss {display:none;}
    </style>
	
    <script type="text/javascript">
    jQuery(document).ready( function($) {
        $('#welcome-panel').html('<?php echo $data;?>');
        $('#welcome-panel').delay(300).fadeTo('slow',1);
    });     
    </script>
    <?php
}
add_action('admin_head-index.php', 'wpse_57350_script_enqueuer');

?>