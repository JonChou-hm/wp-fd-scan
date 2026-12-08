<?php

if(!defined( 'ABSPATH' ) ) {
	exit;
}

if(isset( $_POST['add_new_loan_periods'] ) ) {

    if (!wp_verify_nonce($_POST['my_add_period_nonce'],'add_period_nonce')) {
            $err = 'Your registration does not submit for some security reasons. Please submit again.';
    }else{
        global $wpdb , $err , $succ ;
        $details_page = '?page=cz-loan-management-add-details';

        $new_loan_months     = sanitize_text_field( $_POST['add_new_loan_periods_months'] );
        $new_loan_percentage = sanitize_text_field( $_POST['add_new_loan_periods_percentage'] );
        if(!empty( $new_loan_months ) AND !empty($new_loan_percentage)){
        $new_loan_status     = 'Y';

        $insertPeriod = "INSERT INTO `".$wpdb->prefix."cz_loan_management`(`loan_period`, `loan_percentage`, `status`) VALUES ( '".$new_loan_months."' , '".$new_loan_percentage."' , '".$new_loan_status."')";

    	$result = $wpdb->query($insertPeriod);
    		if($result == 1){
    			$msg = 'New time period saved successfully.';
    			wp_redirect($details_page.'&msg='.base64_encode($msg));
    		}else{
    		    $err = 'Server error during save. Please enter and check details again before save.';
    		}
        }else{
        	$err = 'Please enter required fields.';
        }
    }
}