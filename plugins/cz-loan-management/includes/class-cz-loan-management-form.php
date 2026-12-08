<?php
/** CZ Loan Management Admin Functions - Register **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
global $err , $succ ;
if(isset( $_POST['czlm_loan_user_bttn'] ) ) {
    if(is_user_logged_in()){
    	if (!wp_verify_nonce($_POST['my_cz-create-loan-request_nonce'],'cz-create-loan-request_nonce')) {
    		$err = 'Loan request does not sent for some security reasons. Please submit again.';
		    wp_redirect(esc_url (site_url('/cz-new-loan') ).'?msgerr='.$err);
    	}else{
		 	/** Require Upload Images Files **/
			require_once( ABSPATH . 'wp-admin/includes/image.php' );
			require_once( ABSPATH . 'wp-admin/includes/file.php' );
			require_once( ABSPATH . 'wp-admin/includes/media.php' );
			$current_user = wp_get_current_user();
		    $user_id = get_current_user_id();
	        $adminEmail = get_option( 'admin_email' );
	        $siteUser = get_user_by('email' , $adminEmail);
	        $siteUserId = $siteUser->ID ;
		 	$date = sanitize_text_field( $_POST['czlm-loan-needed-date'] );
		 	$ammount = sanitize_text_field( $_POST['czlm-loan-amount'] );
		 	$period = sanitize_text_field( $_POST['czlm-loan-period'] );
		 	$details = sanitize_text_field( $_POST['czlm-loan-details'] );
		 	$currency = sanitize_text_field( $_POST['czlm-loan-currency'] );
		 	$title = 'A user submit a request for loan  of '.$ammount.' on '.date('j-M-Y');
		 	if(empty($date)){
		 		$err = 'Please select a date.';
		 		return;
		 	}
		 	if(strlen($amount) < 0){
		 		$err = 'Please a loan amount.';
		 		return;
		 	}
		 	if(empty($period)){
		 		$err = 'Please enter a loan period.';
		 		return;
		 	}
		 	if(empty($details)){
		 		$err = 'Please enter loan details.';
		 		return;
		 	}
			/** Upload User Attachment Picture **/
if(isset($_FILES['czlm-loan-attachment-picture']) && ($_FILES['czlm-loan-attachment-picture']['size'] > 0)) {
    $attachPicture = wp_check_filetype(basename( sanitize_text_field( $_FILES['czlm-loan-attachment-picture']['name'] )));
    $attachPictureType = sanitize_text_field( $attachPicture['type'] );
    // Set an array containing a list of acceptable formats
    $allowed_file_types = array('image/jpg','image/jpeg','image/gif','image/png');
    // If the uploaded file is the right format
    if(in_array($attachPictureType, $allowed_file_types)) {
        // Options array for the wp_handle_upload function. 'test_upload' => false
        // These files need to be included as dependencies when on the front end.
        $upload_overrides= array( 'test_form' => false ); 
        $uploaded_attachmentPicture= wp_handle_upload($_FILES['czlm-loan-attachment-picture'], $upload_overrides);
        $attachmentUrl= $uploaded_attachmentPicture['url'];
    } else {
        $err = 'This image type not allowed to upload. Please use another image';
        return;
    }
}

			$all_emiDates = '';
	        $j = 1;
		    for ($i=1; $i<=$period; $i++) {
		      $emiDates[$j] .= date('Y-m-d', strtotime('+'.$i.' month', strtotime($date)));
		      $j++;
		    }
	       $all_emiDates = implode(",", $emiDates);
		    $loansPost = 'loans';
		    $publish   = 'publish';
			$loanId    = wp_insert_post(array( 
				                            'post_title' => $title, 
				                            'post_type' => $loansPost, 
				                            'post_author' => $user_id, 
				                            'post_content'=> $details,
				                            'post_status'=> $publish,
				                         )
		                            );
			/** Update user **/
			$datesubmit  = date('j-M-Y');
			$approveloan = 'no';
			$loanStatus = 'pending';
	        $getPeriodPercentage = $wpdb->get_results('SELECT `loan_percentage` FROM '.$wpdb->prefix.'cz_loan_management Where 	`loan_period`='.$period);
	        $emi_rate = $getPeriodPercentage[0]->loan_percentage;
	        $emi        = ( $emi_rate * ( $ammount/100 ) );
	        $TotalPrice = ( $ammount + $emi );
	        $withFloat  = ( $TotalPrice / $period );
	        $In_month   = number_format((float)$withFloat, 2, '.', '');
			update_post_meta($loanId , 'loan_date' , $date);
			update_post_meta($loanId , 'loan_emi_dates' , $all_emiDates);
			update_post_meta($loanId , 'loan_status' , $loanStatus);
			update_post_meta($loanId , 'loan_is_approve' , $approveloan);
			update_post_meta($loanId , 'loan_for_user' , $user_id);
			update_post_meta($loanId , 'loan_submit_date' , $datesubmit);
			update_post_meta($loanId , 'loan_emi_per_month' , $In_month);
			update_post_meta($loanId , 'loan_amount_total' , $TotalPrice);
			update_post_meta($loanId , 'loan_percentage' , $emi_rate);
			if(!empty($attachmentUrl)){
	     		update_post_meta($loanId , 'loan_attachment' , $attachmentUrl);
			}
			update_post_meta($loanId , 'loan_details' , $details);
			update_post_meta($loanId , 'loan_amount' , $ammount);
			update_post_meta($loanId , 'loan_period' , $period);
			update_post_meta($loanId , 'loan_currency' , $currency);
	        /** Start Create notification for admin when user submit a loan request **/
	        $loan_link = get_permalink($loanId);
			$notificationId = wp_insert_post(array( 
				                            'post_title' => $title, 
				                            'post_type'=>'notifications', 
				                            'post_author' => $user_id, 
				                            'post_content'=> $details,
				                            'post_status'=> 'publish'
				                         )
		                            );
			if(!empty($notificationId)){
				$notify = $siteUserId;
		    	update_post_meta($notificationId , 'notification_link' , $loan_link);
		    	update_post_meta($notificationId , 'notification_for' , $notify);
			}
			/** Close Create notification for admin when user submit a loan request **/
			$succ = 'Your loan request successfully submit after approve a notification sent to you.';
	    }
	}else{
		$err = 'Please register/login first for apply a loan';
		wp_redirect(esc_url( site_url('/cz-register') ).'?msgerr='.$err);
	}
}