<?php

if(!defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb , $err , $succ ;
if(isset( $_POST['czlm_loan_edit_bttn'] ) ) {

	$loa_listpage       = '?page=cz-requests_page_init';

	$loanId             = sanitize_text_field( base64_decode( $_POST['czlm-admin-loan-edit-loan-id'] ) );

 	$loan_date          = sanitize_text_field( $_POST['czlm-admin-loan-edit-needed-date'] );
 	$loan_currency      = sanitize_text_field( $_POST['czlm-admin-loan-edit-currency'] );
 	$loan_amount        = sanitize_text_field( $_POST['czlm-admin-loan-edit-amount'] );
 	$loan_period        = sanitize_text_field( $_POST['czlm-admin-loan-edit-period'] );
 	$loan_detail        = sanitize_text_field( $_POST['czlm-admin-loan-edit-details'] );

 	$post               = get_post($loanId);
 	$userID             = $post->post_author;

 	/** Require Upload Images Files **/
	require_once( ABSPATH . 'wp-admin/includes/image.php' );
	require_once( ABSPATH . 'wp-admin/includes/file.php' );
	require_once( ABSPATH . 'wp-admin/includes/media.php' );

 	if(empty($loan_date)){
 		$loan_dateDb = get_post_meta($loanId , 'loan_date' , false);
 		$loan_date   = $loan_dateDb[0];
 	}
 	if(empty($loan_currency)){
 		$loan_currencyDb = get_post_meta($loanId , 'loan_currency', false);
 		$loan_currency   = $loan_currencyDb[0];
 	}
 	if(empty($loan_amount)){
 		$loan_amountDB = get_post_meta($loanId , 'loan_amount', false);
 		$loan_amount   = $loan_amountDB[0];
 	}
 	if(empty($loan_period)){
 		$loan_periodDb = get_post_meta($loanId , 'loan_period', false);
 		$loan_period   = $loan_periodDb[0];
 	}
 	if( empty($loan_detail) ){
 	  $loan_detailDB = get_post_meta($loanId , 'loan_details', false);
 	  $loan_detail   = $loan_detailDB[0];
 	}

	/** Upload User Attachment Picture **/
	if(isset($_FILES['czlm-admin-loan-edit-attachment-picture']) && ($_FILES['czlm-admin-loan-edit-attachment-picture']['size'] > 0)) {
	
		$attachPicture = wp_check_filetype(basename( sanitize_text_field( $_FILES['czlm-admin-loan-edit-attachment-picture']['name'] )));
		$attachPictureType = sanitize_text_field( $attachPicture['type'] );
		// Set an array containing a list of acceptable formats
		$allowed_file_types = array('image/jpg','image/jpeg','image/gif','image/png','image/JPEG');
		// If the uploaded file is the right format
		if(in_array($attachPictureType, $allowed_file_types)) {
			$attachmentPicture = sanitize_text_field( $_FILES['czlm-admin-loan-edit-attachment-picture'] );
			// Options array for the wp_handle_upload function. 'test_upload' => false
			// These files need to be included as dependencies when on the front end.
		$upload_overrides= array( 'test_form' => false ); 
		$uploaded__attachmentPicture= wp_handle_upload($attachmentPicture , $upload_overrides);
		$attachmentUrl = $uploaded__attachmentPicture['url'];
		}
	}else{
			$attachmentUrlDb  = get_post_meta($loanId , 'loan_attachment', false);
			$attachmentUrl    = $attachmentUrlDb[0];
		}
	$getPeriodPercentage = $wpdb->get_results('SELECT `loan_percentage` FROM '.$wpdb->prefix.'cz_loan_management Where `loan_period`='.$loan_period);
    $emi_rate = $getPeriodPercentage[0]->loan_percentage;
    
    $emi        = ( $emi_rate * ( $loan_amount/100 ) );
    $TotalPrice = ( $loan_amount + $emi );
    $withFloat  = ( $TotalPrice / $loan_period );
    $In_month   = number_format((float)$withFloat, 2, '.', '');

    $all_emiDates = '';
    $j = 1;
    for ($i=1; $i<=$loan_period; $i++) {
      $emiDates[$j] .= date('Y-m-d', strtotime('+'.$i.' month', strtotime($loan_date)));
      $j++;
    }
    $all_emiDates = implode(",", $emiDates);

    wp_update_post( array( 'ID' => $loanId,'post_content' => $loan_detail) );

	update_post_meta($loanId , 'loan_emi_per_month' , $In_month);
	update_post_meta($loanId , 'loan_amount_total' , $TotalPrice);
	update_post_meta($loanId , 'loan_percentage' , $emi_rate);
	update_post_meta($loanId , 'loan_emi_dates' , $all_emiDates);

	update_post_meta($loanId , 'loan_date' , $loan_date);
	update_post_meta($loanId , 'loan_attachment' , $attachmentUrl);
	update_post_meta($loanId , 'loan_details' , $loan_detail);
	update_post_meta($loanId , 'loan_amount' , $loan_amount);
	update_post_meta($loanId , 'loan_period' , $loan_period);
	update_post_meta($loanId , 'loan_currency' , $loan_currency);
    $title = 'Admin update your loan details. Please Check.';
    $loan_link = get_permalink($loanId);
	$notificationId = wp_insert_post(array( 
		                            'post_title' => $title, 
		                            'post_type'=>'notifications', 
		                            'post_author' => $userID, 
		                            'post_content'=> $loan_detail,
		                            'post_status'=> 'publish'
		                         )
	                        );
	if(!empty($notificationId)){
		$notify = $userID;
		update_post_meta($notificationId , 'notification_link' , $loan_link);
		update_post_meta($notificationId , 'notification_for' , $notify);
	}
	$succ = base64_encode('Loan Updated !');
	wp_redirect( $loa_listpage.'&msg='.$succ );
}