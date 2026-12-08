<?php // Silence is golden

add_action( 'admin_menu', 'fvadd_admin_menu', 9, 0 );

function fvadd_admin_menu() {
	global $_wp_last_object_menu;
	$_wp_last_object_menu++;
	do_action( 'wpcf7_admin_menu' );

	add_menu_page( 
		esc_html(__( 'Floating Video Add', 'floating-video-fvadd' )),
		esc_html(__( 'Floating Video', 'floating-video-fvadd' )),
		'manage_options', 
		'fvadd',
		'fvadd_admin_management_page',
		'dashicons-video-alt3',
		$_wp_last_object_menu );

	$addnew = add_submenu_page(
		'fvadd',
		esc_html(__( 'Add New Floating Video', 'floating-video-fvadd' )),
		esc_html(__( 'Add New', 'floating-video-fvadd' )),
		'manage_options', 
		'fvadd-new',
		'fvadd_admin_add_new_page' );

	add_action( 'load-' . $addnew, 'fvadd_load_contact_form_admin', 10, 0 );


	$shortcode = add_submenu_page(
		'fvadd',
		esc_html(__( 'Add New Floating Video Shortcode', 'floating-video-fvadd' )),
		esc_html(__( 'Shortcode', 'floating-video-fvadd' )),
		'manage_options', 
		'fvadd-shortcode',
		'fvadd_admin_add_shortcode' );

	add_action( 'load-' . $addnew, 'fvadd_load_contact_form_admin', 10, 0 );
}

function fvadd_admin_management_page(){
	if(isset($_GET['type']))
	{
		global $wpdb;
		$table = $wpdb->prefix. 'fvadd_videos';

		if($_GET['type']==1)
		{
			$data = array(
				'type' => '0' 
			);
			$where = array(
				'id' => esc_attr(sanitize_key($_GET['id']))
			);

			$wpdb->query("UPDATE " . $wpdb->prefix ."fvadd_videos SET type = '0'");
			$data = array(
				'type' => '1' 
			);
			$wpdb->update($table, $data, $where);

			echo '<script> window.location = "admin.php?page='. esc_attr(sanitize_key($_REQUEST['page'])) .'" </script>';
		}
		else if($_GET['type']==2)
		{	

			$varmi = $wpdb->get_var( "SELECT COUNT(*) FROM ". $table . " WHERE id='" . esc_attr(sanitize_key($_GET['id'])) . "' AND type2='1'");
			if($varmi){
				$data = array(
				'type2' => '0' 
				);
			}
			else
			{
				$data = array(
				'type2' => '1' 
				);
			}

			$where = array(
				'id' => esc_attr(sanitize_key($_GET['id']))
			);
			
			$wpdb->update($table, $data, $where);

			echo '<script> window.location = "admin.php?page='. esc_attr(sanitize_key($_REQUEST['page'])) .'" </script>';

		}
		else if($_GET['type']==3)
		{
			$varmi = $wpdb->get_var( "SELECT COUNT(*) FROM ". $table . " WHERE id='" . sanitize_key($_GET['id']) . "' AND type3='1'");
			if($varmi){
				$data = array(
				'type3' => '0' 
				);
			}
			else
			{
				$data = array(
				'type3' => '1' 
				);
			}

			$where = array(
				'id' => esc_attr(sanitize_key($_GET['id']))
			);
			
			$wpdb->update($table, $data, $where);

			echo '<script> window.location = "admin.php?page='. esc_attr(sanitize_key($_REQUEST['page'])) .'" </script>';
		}
	}
	else
	{
		require_once plugin_dir_path( __FILE__ ) . 'partials/easy-floating-video-admin-display.php';
	}
}

function fvadd_admin_add_shortcode(){
	require_once plugin_dir_path( __FILE__ ) . 'partials/fvadd-admin-shortcode.php';
}

function fvadd_admin_add_new_page(){
	
	if(isset($_POST['youtube']))
	{
		$pos = strpos($_POST['youtube'], "youtube");
		$pos2 = strpos($_POST['youtube'], "v=");

		if($_POST['youtube']=="" || $pos === false || $pos2 === false)
		{
			$errorMessage = esc_html(__( 'URL Error', 'floating-video-fvadd' ));
			require_once plugin_dir_path( __FILE__ ) . 'partials/add-new-floating-video.php';
		}
		else
		{
			require_once plugin_dir_path( __FILE__ ) . 'source/post-youtube-add-video.php';
		}
		
	}
	else if(isset($_POST['vimeo']))
	{
		if($_POST['vimeo']=="")
		{
			$errorMessage = esc_html(__( 'URL Error', 'floating-video-fvadd' ));
			require_once plugin_dir_path( __FILE__ ) . 'partials/add-new-floating-video.php';
		}
		else
		{
			require_once plugin_dir_path( __FILE__ ) . 'source/post-vimeo-add-video.php';
		}
	}
	else
	{
		require_once plugin_dir_path( __FILE__ ) . 'partials/add-new-floating-video.php';
	}
}

function fvadd_load_contact_form_admin(){
	
}