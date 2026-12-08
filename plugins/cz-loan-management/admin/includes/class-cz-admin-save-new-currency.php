<?php

if(!defined( 'ABSPATH' ) ) {
	exit;
}

if(isset( $_POST['add_new_loan_currency_and_country'] ) ) {

    if (!wp_verify_nonce($_POST['my_add_currency_nonce'],'add_currency_nonce')) {
            $err = 'Your registration does not submit for some security reasons. Please submit again.';
    }else{

        global $wpdb , $err , $succ ;
        $currency_page = '?page=cz-loan-management-add-currency';

        $add_new_loan_country     = ucwords( sanitize_text_field( $_POST['add_new_loan_country'] ) );
        $add_new_loan_currency    = strtoupper( str_replace(' ', '',  sanitize_text_field( $_POST['add_new_loan_currency'] ) ) );
        if(!empty( $add_new_loan_country ) AND !empty($add_new_loan_currency)){
        $new_currency_status     = 'Y';

        $insertCurrency = "INSERT INTO `".$wpdb->prefix."cz_loan_management_currencies`(`country_name`, `currency`, `status`) VALUES ( '".$add_new_loan_country."' , '".$add_new_loan_currency."' , '".$new_currency_status."')";

    	$result = $wpdb->query($insertCurrency);
    		if($result == 1){
    			$msg = 'New currency saved successfully.';
    			wp_redirect($currency_page.'&msg='.base64_encode($msg));
    		}else{
    		    $err = 'Server error during save. Please enter and check details again before save.';
    		}
        }else{
        	$err = 'Please enter required fields.';
        }
    }
}