<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
/** Template Name: cz-loan-management-login-customer **/
if( isset( $_POST['czlm_login_user_bttn'] ) ){
	global $err , $succ;
	$creds = array();
	if(isset($_POST['czlm_loginlog'])){
	$user_login = sanitize_text_field( $_POST['czlm_loginlog'] );
	}else{
	$err = 'Your username or email is incorrect. Please check.';
	}
	if(isset($_POST['czlm_loginpwd'])){
	$user_password = sanitize_text_field( $_POST['czlm_loginpwd'] );
	}else{
	$err = 'Your password is incorrect. Please check.';
	}
	$userIDArray = $wpdb->get_results('SELECT * FROM '.$wpdb->prefix.'users WHERE `user_login` = "'.$user_login.'" OR `user_email` = "'.$user_login.'"');
	if(!empty($userIDArray)){

	$userID= $userIDArray[0]->ID;
	$userPass= $userIDArray[0]->user_pass;
	$user= get_user_by( 'id', $userID );
	$checkPass = wp_check_password($user_password , $userPass , $userID);

	if($checkPass == 1){

	$login_data = array();
	$login_data['user_login'] = $user_login;
	$login_data['user_password'] = $user_password;
	$user_verify = wp_signon( $login_data, false );
	wp_set_current_user( $userID, $user_login );
	wp_set_auth_cookie($userID);
	do_action( 'wp_login', $user_login , $user, false);
	wp_redirect( esc_url( site_url('/cz-profile')) );
	}else{
	   $err = 'Password did not match. Please check your password.';
	}

	}else{
	   $err = 'Username did not match. Please check your username and email address.';
	}
}