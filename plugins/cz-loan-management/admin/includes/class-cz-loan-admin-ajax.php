<?php
if( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Start Function For Ajax Call Admin Filtering Loans By Status **/
add_action( 'wp_ajax_cz_loan_filter_by_status', 'Cz_loan_filter_by_status' );
add_action( 'wp_ajax_nopriv_cz_loan_filter_by_status', 'Cz_loan_filter_by_status' );
function Cz_loan_filter_by_status(){

    global $wpdb;
    //update_user_meta(1 , 'czlm_fullname' , 'Admin');
    $selectedPostloan = 'loans';
	$ispublish        = 'publish';
	$loanStatus       = sanitize_text_field( $_POST['selectedPost'] );
	//print_r($loanStatus); die;
	$metaKey          = 'loan_status';
	$per_page         = 1;
	$pageIs           = sanitize_text_field( $_GET['paged'] );
	if($pageIs == '' && $pageIs == NULL){ $paged = 1; }else{ $paged = $pageIs; }
	if(!empty($loanStatus)) {
	$getLoans   = get_posts( 
		                    array( 'post_type'    => $selectedPostloan , 
		                    	    'post_status' => $ispublish,
		                            'meta_query'  => array(
		                            'relation'    => 'AND',
			                           array(
			                           'key'   	  => $metaKey,
			                           'value' 	  => $loanStatus
			                           ),
		                            )
	                            ) 
		                    );
	} else {
	$getLoans   = get_posts( 
        array( 'post_type'  => $selectedPostloan , 
        	    'post_status' => $ispublish
            ) 
	);
	}
	if(!empty($getLoans)){
    foreach($getLoans as $oneLoan) {
     $authorId 			 = $oneLoan->post_author;
     $loanId   			 = $oneLoan->ID;
     $userName           = get_user_meta($authorId , 'czlm_fullname' , false);
	 $loan_amount        = get_post_meta($loanId , 'loan_amount' , false);
	 $amount_total       = get_post_meta($loanId , 'loan_amount_total' , false);
	 $loan_emi_per_month = get_post_meta($loanId , 'loan_emi_per_month' , false);
	 $loan_status        = get_post_meta($loanId , 'loan_status' , false);
	 $loan_date          = get_post_meta($loanId , 'loan_date' , false);
	 $loan_period        = get_post_meta($loanId , 'loan_period' , false);
	 $loan_is_approve    = get_post_meta($loanId , 'loan_is_approve' , false);
	 $loan_currency      = get_post_meta($loanId , 'loan_currency' , false);
	$return_loanlist 	.= '<tr>
    <td>'. implode(' ', array_slice(explode(' ', $oneLoan->post_title), 0, 10)) .'</td>
    <td>'. ucwords( $userName[0] ) .'</td>
    <td>'. $loan_amount[0] .'</td>
    <td>'. $amount_total[0] .'</td>
    <td>'. $loan_emi_per_month[0] .'</td>
    <td>'. $loan_currency[0] .'</td>
    <td>'. $loan_date[0] .'</td>
    <td>'. ucfirst( $loan_status[0] ) .'</td>
    <td>'. $loan_period[0] .' months </td>';
     if($loan_is_approve[0] == 'no') {
	 $return_loanlist .=        '<td><a href="?page='.$requestpage.'&approve_loan='.base64_encode( $loanId ).'&useris='.base64_encode( $authorId ).'">Approve</a></td>';
     } else {
     $return_loanlist .=        '<td>Already Approved</td>';
     }
	 $return_loanlist .=        '<td><a href="?page='.$viewloanPage.'&view_loan='.base64_encode( $loanId ).'">View</a></td>';                       
	 $return_loanlist .=        '<td><a href="?page='.$editLoanPage.'&edit_loan='.base64_encode( $loanId ).'">Edit</a></td>';

	 $return_loanlist .=  '</tr>';
     } 
    }
	echo $return_loanlist;
	die();
}
/** Close Function For Ajax Call Admin Filtering Loans By Status **/

/** Start Function For Ajax Call Admin Update Time Duration Details **/
add_action( 'wp_ajax_cz_plugin_for_admin_update_time_duration', 'Cz_plugin_for_admin_update_time_duration' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_update_time_duration', 'Cz_plugin_for_admin_update_time_duration' );
function Cz_plugin_for_admin_update_time_duration(){

	global $wpdb;
	$duration_id   = sanitize_text_field( $_POST['duration_id'] );
	$duration_rate = sanitize_text_field( $_POST['duration_value'] );

	if(!empty($duration_id) AND ($duration_rate != NULL)){
		
		$setDuration = "UPDATE `".$wpdb->prefix."cz_loan_management` SET  `loan_percentage`=".$duration_rate." WHERE `id` =".$duration_id;
		$result = $wpdb->query($setDuration);
		if($result == 1){
			echo true;
		}else{
		    echo false;
		}
	}else{
		    echo false;
	}
	die();
}
/** Close Function For Ajax Call Admin Update Time Duration Details **/

/** Start Function For Ajax Call Admin Update Time Duration Status **/

   add_action( 'wp_ajax_cz_plugin_for_admin_update_time_duration_status_checked', 'cz_plugin_for_admin_update_time_duration_status_checked' );
   add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_update_time_duration_status_checked', 'cz_plugin_for_admin_update_time_duration_status_checked' );
	function cz_plugin_for_admin_update_time_duration_status_checked(){
		if (!wp_verify_nonce($_POST['security'],'security')){
          echo '-1';
          die;
        }else{
		
			global $wpdb;
			$duration_id     = sanitize_text_field( $_POST['duration_id'] );
			$duration_status = 'Y';

			if(!empty($duration_id)){

			$setStatus = "UPDATE `".$wpdb->prefix."cz_loan_management` SET  `status`='".$duration_status."' WHERE `id` =".$duration_id;
			$result = $wpdb->query($setStatus);
			if($result == 1){
				echo true;
			}else{
			    echo false;
			}
			}else{
			    echo false;
			}
			die();
	    }
	}
	add_action( 'wp_ajax_cz_plugin_for_admin_update_time_duration_status_un_checked', 'cz_plugin_for_admin_update_time_duration_status_un_checked' );
   add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_update_time_duration_status_un_checked', 'cz_plugin_for_admin_update_time_duration_status_un_checked' );
	function cz_plugin_for_admin_update_time_duration_status_un_checked(){
		if (!wp_verify_nonce($_POST['security'],'security')){
          echo '-1';
          die;
        }else{
			global $wpdb;
			$duration_id     = sanitize_text_field( $_POST['duration_id'] );
			$duration_status = 'N';

			if(!empty($duration_id)){

			$setStatus = "UPDATE `".$wpdb->prefix."cz_loan_management` SET  `status`='".$duration_status."' WHERE `id` =".$duration_id;
			$result = $wpdb->query($setStatus);
			if($result == 1){
				echo true;
			}else{
			    echo false;
			}
			}else{
			    echo false;
			}
			die();
		}
	}
/** Close Function For Ajax Call Admin Update Time Duration Status **/

/** Start Function For Ajax Call Admin Update Currency Status **/
   add_action( 'wp_ajax_cz_plugin_for_admin_update_currency_status_checked', 'Cz_plugin_for_admin_update_currency_status_checked' );
   add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_update_currency_status_checked', 'Cz_plugin_for_admin_update_currency_status_checked' );
	function Cz_plugin_for_admin_update_currency_status_checked(){
		if (!wp_verify_nonce($_POST['security'],'security_check')){
          echo '-1';
          die;
        }else{
			global $wpdb;
			$currency_id     = sanitize_text_field( $_POST['currency_id'] );
			$currency_status = 'Y';

			if(!empty($currency_id)){

			$setCurrencyStatus = "UPDATE `".$wpdb->prefix."cz_loan_management_currencies` SET  `status`='".$currency_status."' WHERE `id` =".$currency_id;
			$result = $wpdb->query($setCurrencyStatus);
			if($result == 1){
				echo true;
			}else{
			    echo false;
			}
			}else{
			    echo false;
			}
			die();
	    }
	}

add_action( 'wp_ajax_cz_plugin_for_admin_update_currency_status_un_checked', 'Cz_plugin_for_admin_update_currency_status_un_checked' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_update_currency_status_un_checked', 'Cz_plugin_for_admin_update_currency_status_un_checked' );
	function Cz_plugin_for_admin_update_currency_status_un_checked(){

		if (!wp_verify_nonce($_POST['security'],'security_check')){
          echo '-1';
          die;
        }else{
			global $wpdb;
			$currency_id     = sanitize_text_field( $_POST['currency_id'] );
			$currency_status = 'N';

			if(!empty($currency_id)){

	        $setCurrencyStatus = "UPDATE `".$wpdb->prefix."cz_loan_management_currencies` SET  `status`='".$currency_status."' WHERE `id` =".$currency_id;
	        
			$result = $wpdb->query($setCurrencyStatus);
			if($result == 1){
				echo true;
			}else{
			    echo false;
			}
			}else{
			    echo false;
			}
			die();
	    }
	}
/** Close Function For Ajax Call Admin Update Currency Status **/