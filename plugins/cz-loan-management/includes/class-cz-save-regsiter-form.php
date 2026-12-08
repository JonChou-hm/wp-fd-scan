<?php
/** CZ Loan Management Admin Functions - Register **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
global $err , $succ ;
if(isset( $_POST['czlm_register_user_bttn'] ) ) {
	if (!wp_verify_nonce($_POST['my_cz-loan-management-register_nonce'],'cz-loan-management-register_nonce')) {
    		$err = 'Your registration does not submit for some security reasons. Please submit again.';
		    wp_redirect(site_url().'/cz-new-loan?msgerr='.$err);
    }else{
	 	/** Require Upload Images Files **/
		require_once( ABSPATH . 'wp-admin/includes/image.php' );
		require_once( ABSPATH . 'wp-admin/includes/file.php' );
		require_once( ABSPATH . 'wp-admin/includes/media.php' );
	 	$email= sanitize_email( $_POST['czlm-register-email'] );
	 	$fullname = ucwords( sanitize_text_field( $_POST['czlm-register-fullname'] ) );
	 	$phone= sanitize_text_field( $_POST['czlm-register-telephone'] );
	 	$fbname= sanitize_text_field( $_POST['czlm-register-facebook-name'] );
	 	$lineid= sanitize_text_field( $_POST['czlm-register-line-id'] );
	 	$address = sanitize_text_field( $_POST['czlm_address'] );
	 	$password= sanitize_text_field( $_POST['czlm-register-password'] );
	 	$confirmPassword = sanitize_text_field( $_POST['czlm-register-confirmpassword'] );
	 	$approveUser = 'not_approved';
	 	if(empty($email)){
	 		$err = 'Please enter your email address.';
	 		return;
	 	}
	 	if(empty($phone)){
	 		$err = 'Please enter your phone number.';
	 		return;
	 	}
	 	if(empty($fullname)){
	 		$err = 'Please enter your name.';
	 		return;
	 	}
	 	if(empty($fbname)){
	 		$err = 'Please enter your facebook name.';
	 		return;
	 	}
	 	if(empty($lineid)){
	 		$err = 'Please enter your line id.';
	 		return;
	 	}
	 	if(strlen($password) < 8){
	 		$err = 'Your Password Must Contain At Least 8 Characters!';
	 		return;
	 	}
	 	if(empty($password)){
	 		$err = 'Please enter your password.';
	 		return;
	 	}
	 	if( $password!= $confirmPassword ){
	 		$err = 'Password and confirm passowrd fields not match';
	 		return;
	 	}
	 	if( empty($address) ){
	 		$err = 'Please enter your address.';
	 		return;
	 	}
	 	if(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$err = "Invalid email format";
		return;
		}
	 	$wpusername = str_replace('.', '', str_replace('@', '', $email));
	 	$checkUser= email_exists( $email );
		// Check User In Database
		if(!$checkUser && false == email_exists( $email ) ) {
		/** Upload User Profile Picture **/
		 	if(isset($_FILES['czlm-register-profile-picture']) && ($_FILES['czlm-register-profile-picture']['size'] > 0)) {
				// Get the type of the uploaded file. This is returned as "type/extension"
				$profilePictureName = wp_check_filetype(basename( sanitize_text_field( $_FILES['czlm-register-profile-picture']['name'] )));
				$profilePictureType = sanitize_text_field( $profilePictureName['type'] );
				// Set an array containing a list of acceptable formats
				$allowed_file_types = array('image/jpg','image/jpeg','image/gif','image/png');
				// If the uploaded file is the right format
				if(in_array($profilePictureType, $allowed_file_types)) {
					$profilePicture =  sanitize_text_field( $_FILES['czlm-register-profile-picture'] );
					// Options array for the wp_handle_upload function. 'test_upload' => false
					// These files need to be included as dependencies when on the front end.
					$upload_overrides= array( 'test_form' => false ); 
				    $uploaded__profilePicture= wp_handle_upload($_FILES['czlm-register-profile-picture'] , $upload_overrides);
					$profileImageUrl= $uploaded__profilePicture['url'];
				}else{
					$err = 'This image type not allowed to upload. Please use another image';
					return;
				}
		}
		/** Upload Id Card Picture **/
		if(isset($_FILES['czlm-register-id-card-picture']) && ($_FILES['czlm-register-id-card-picture']['size'] > 0)) {
				// Get the type of the uploaded file. This is returned as "type/extension"
				$idCardPictureName = wp_check_filetype(basename(sanitize_text_field( $_FILES['czlm-register-id-card-picture']['name'] )));
				$idCardPictureType = sanitize_text_field( $idCardPictureName['type'] );
				// Set an array containing a list of acceptable formats
				$allowed_file_types = array('image/jpg','image/jpeg','image/gif','image/png');
				// If the uploaded file is the right format
				if(in_array($idCardPictureType, $allowed_file_types)) {
					$idCardPicture =  sanitize_text_field( $_FILES['czlm-register-id-card-picture'] );
					// Options array for the wp_handle_upload function. 'test_upload' => false
					// These files need to be included as dependencies when on the front end.
					$upload_overrides= array( 'test_form' => false ); 
					$uploaded__idCardPicture= wp_handle_upload($_FILES['czlm-register-id-card-picture'] , $upload_overrides);
					$idImageUrl= $uploaded__idCardPicture['url'];
				}else{
					$err = 'This image type not allowed to upload. Please use another image';
					return;
				}
		}
	        /** Create user **/
		    $userId = wp_create_user( $wpusername, $password, $email );
		    /** Update Usermeta **/
			$getSiteName =   str_replace(' ', '', get_option( 'blogname' ));
			$userCode    = ucfirst($getSiteName[0]).ucfirst($getSiteName[1]).'0000'.$userId;
			update_usermeta($userId , 'czlm_user_code', $userCode);
			update_usermeta($userId , 'czlm_phone_number', $phone);
			update_usermeta($userId , 'czlm_approve_user', $approveUser);
			update_usermeta($userId , 'czlm_fullname', $fullname);
			update_usermeta($userId , 'czlm_address', $address);
			update_usermeta($userId , 'user_role', 'subscriber');
			update_usermeta($userId , 'czlm_line_id', $lineid);
			update_usermeta($userId , 'czlm_facebook_name' , $fbname);
			if(isset($profileImageUrl)){
				update_usermeta($userId , 'czlm_profile_picture' , $profileImageUrl);
			}
			if(isset($idImageUrl)){
				update_usermeta($userId , 'czlm_id_card_picture' , $idImageUrl);
			}
			$succ = 'You are succfully registered. Please login for check profile.';
			wp_redirect(esc_url( site_url('/cz-login') ).'?msgsucc='.$succ);
		}else{
			$err = 'A user already exits with this email address. Please use another email address for register.';
		}
	}
}