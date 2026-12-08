<?php

if(!defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb , $err , $succ ;
if(isset( $_POST['czlm_admin_edit_submit'] ) ) {

	$dashpage       = '?page=cz-loan-management';

	$userId         = sanitize_text_field( base64_decode( $_POST['czlm_admin_edit_this_user'] ) );

 	$email          = sanitize_email( strtolower( $_POST['czlm_admin_edit_user_email'] ) );
 	$fullname       = ucwords( sanitize_text_field( $_POST['czlm_admin_edit_user_name'] ) );
 	$phone          = sanitize_text_field( $_POST['czlm_admin_edit_user_phone'] );
 	$fbname         = sanitize_text_field( $_POST['czlm_admin_edit_user_fb_name'] );
 	$lineid         = sanitize_text_field( $_POST['czlm_admin_edit_user_line_id'] );
 	$address        = sanitize_text_field( $_POST['czlm_admin_edit_user_address'] );

 	$user           = get_user_by('id' , $userId);

 	/** Require Upload Images Files **/
	require_once( ABSPATH . 'wp-admin/includes/image.php' );
	require_once( ABSPATH . 'wp-admin/includes/file.php' );
	require_once( ABSPATH . 'wp-admin/includes/media.php' );

 	if(empty($email)){
 		$email = strtolower( $user->user_email );
 	}
 	if(empty($phone)){
 		$userphn = get_user_meta($userId , 'czlm_phone_number', false);
 		$phone   = $userphn[0];
 	}
 	if(empty($fullname)){
 		$fullname_db = get_user_meta($userId , 'czlm_fullname', false);
 		$fullname    = $fullname_db[0];
 	}
 	if(empty($fbname)){
 		$userfb_name = get_user_meta($userId , 'czlm_facebook_name', false);
 		$fbname      = $userfb_name[0];
 	}
 	if(empty($lineid)){
 		$lineuser_id = get_user_meta($userId , 'czlm_line_id', false);
 		$lineid      = $lineuser_id[0];
 	}
 	if( empty($address) ){
 	  $user_address = get_user_meta($userId , 'czlm_address', false);
 	  $address      = $user_address[0];
 	}
 	
	// Check User In Database

	/** Upload User Profile Picture **/
	 	if(isset($_FILES['czlm_admin_edit_user_picture']) && ($_FILES['czlm_admin_edit_user_picture']['size'] > 0)) {
			// Get the type of the uploaded file. This is returned as "type/extension"
			$profilePictureName = wp_check_filetype(basename( sanitize_text_field( $_FILES['czlm_admin_edit_user_picture']['name'] ) ) );
			$profilePictureType =  $profilePictureName['type'] ;
			// Set an array containing a list of acceptable formats
			$allowed_file_types = array('image/jpg','image/jpeg','image/gif','image/png', 'image/JPEG');
			// If the uploaded file is the right format
			if(in_array($profilePictureType, $allowed_file_types)) {
				$profilePicture = sanitize_text_field( $_FILES['czlm_admin_edit_user_picture'] );
				// Options array for the wp_handle_upload function. 'test_upload' => false
				// These files need to be included as dependencies when on the front end.
				$upload_overrides= array( 'test_form' => false ); 
			    $uploaded__profilePicture= wp_handle_upload($profilePicture , $upload_overrides);
				$profileImageUrl= $uploaded__profilePicture['url'];
			}else{
				$err = 'This image type not allowed to upload. Please use another image';
				return;
			}
	}else{
		$userprofileurl  = get_user_meta($this_id , 'czlm_profile_picture', false);
		$profileImageUrl = $userprofileurl[0];
	}
	/** Upload Id Card Picture **/
	if(isset($_FILES['czlm_admin_edit_user_id_card']) && ($_FILES['czlm_admin_edit_user_id_card']['size'] > 0)) {
			// Get the type of the uploaded file. This is returned as "type/extension"
			$idCardPictureName = wp_check_filetype(basename( sanitize_text_field( $_FILES['czlm_admin_edit_user_id_card']['name'] ) ) );
			$idCardPictureType =  $idCardPictureName['type'];
			// Set an array containing a list of acceptable formats
			$allowed_file_types = array('image/jpg','image/jpeg', 'image/JPEG' ,'image/gif','image/png');
			// If the uploaded file is the right format
			if(in_array($idCardPictureType, $allowed_file_types)) {
				$idCardPicture =  sanitize_text_field( $_FILES['czlm_admin_edit_user_id_card'] );
				// Options array for the wp_handle_upload function. 'test_upload' => false
				// These files need to be included as dependencies when on the front end.
				$upload_overrides= array( 'test_form' => false ); 
				$uploaded__idCardPicture= wp_handle_upload($idCardPicture , $upload_overrides);
				$idImageUrl= $uploaded__idCardPicture['url'];
			}else{
			  	$err = 'This image type not allowed to upload. Please use another image';
				return;
			}
	}else{
		$useridcardurl  = get_user_meta($userId , 'czlm_id_card_picture', false);
		$idImageUrl     = $useridcardurl[0];
	}
	/** Update Usermeta **/
	    $getSiteName =   str_replace(' ', '', get_option( 'blogname' ));
		$userCode    = ucfirst($getSiteName[0]).ucfirst($getSiteName[1]).'0000'.$userId;
		update_usermeta($userId , 'czlm_user_code', $userCode);
	    wp_update_user($userId , 'user_email', $email);
		update_usermeta($userId , 'czlm_phone_number', $phone);
		update_usermeta($userId , 'czlm_fullname', $fullname);
		update_usermeta($userId , 'czlm_address', $address);
		update_usermeta($userId , 'czlm_line_id', $lineid);
		update_usermeta($userId , 'czlm_facebook_name' , $fbname);
		update_usermeta($userId , 'czlm_profile_picture' , $profileImageUrl);
		update_usermeta($userId , 'czlm_id_card_picture' , $idImageUrl);
		$succ = 'Updated !';
		//	return true;
		wp_redirect( $dashpage );
}