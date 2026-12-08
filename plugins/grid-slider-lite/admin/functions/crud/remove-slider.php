<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_remove_slider($remove_id){ 		
		wp_delete_post($remove_id);		
		$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
		echo "<script>window.location = '$screen_page';</script>";
}