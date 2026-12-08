<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Edit_Loan_Class {
	public static function Cz_Admin_Edit_Loan_function($this_id){

		global $wpdb , $err , $succ;
		$get_currencies   = Cz_loan_management_set_currencies();
		$get_loan_periods = Cz_loan_management_set_loan_periods();
	    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-save-edit-loan-by-admin.php';

	    $loan              = get_post($this_id);
	    $userId            = $loan->post_author;
		$userName          = get_user_meta($userId,   'czlm_fullname' , false);
		$loan_amount       = get_post_meta($this_id , 'loan_amount' , false);
		$loan_date         = get_post_meta($this_id , 'loan_date' , false);
		$loan_period       = get_post_meta($this_id , 'loan_period' , false);
		$loan_currency     = get_post_meta($this_id , 'loan_currency' , false);

		$loan_attachment   = get_post_meta($this_id , 'loan_attachment' , false);
		$loan_detail       = get_post_meta($this_id , 'loan_details' , false);

		$edit_loan  = '';

        if(!empty($_GET['msg'])){
			$succ = sanitize_text_field( base64_decode( $_GET['msg'] ) );
		    $edit_loan .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($_GET['msgerr'])){
			$err = sanitize_text_field( base64_decode( $_GET['msgerr'] ) );
		    $edit_loan .= ' <div class="error">'.$err.'</div>';
		}
		if(!empty($succ)){
		    $edit_loan .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($err)){
		    $edit_loan .= ' <div class="error">'.$err.'</div>';
		}

		$edit_loan .= '<br />
		                    <form action="" method="post" name="czlm-loan-edit-by-admin" id="czlm-loan-edit-by-admin" enctype="multipart/form-data" style="width:95%">
								<div class="form-group">
								<img src="'.$loan_attachment[0].'" width="150" height="150"/>
								<input type="file" class="form-control" name="czlm-admin-loan-edit-attachment-picture"> Upload A Attachment File
								</div>
								<div class="form-group">
							               <input type="date" class="form-control required" name="czlm-admin-loan-edit-needed-date" value="'.$loan_date[0].'" >
								</div>
								<div class="form-group">
									<select class="form-control select-field required" name="czlm-admin-loan-edit-currency" style="max-width:100%">
										<option value="">Select Currency</option>';
										foreach ($get_currencies as $country => $currency) {
											$edit_loan .= '<option value="'.$currency.'"';
											if($loan_currency[0] == $currency){
												$edit_loan .= 'selected';
											}
											$edit_loan .= '>'.$country.'</option>';
										}
									  
		$edit_loan .=				'</select>
								</div>
								<div class="form-group">
									<input type="number" class="form-control required" name="czlm-admin-loan-edit-amount" placeholder="Amount" value="'.$loan_amount[0].'" min="1" max="9999999">
								</div>
								<div class="form-group">
									<select class="form-control select-field required" name="czlm-admin-loan-edit-period" style="max-width:100%">
										<option value="">Select Duration</option>';
										foreach ($get_loan_periods as $months => $duration) {
										    $edit_loan .= '<option value="'.$duration.'"';
											if($loan_period[0] == $duration){
											     $edit_loan .= 'selected';
											}
										    $edit_loan .= '>'.$months.'</option>';
									    }
		$edit_loan .=				'</select>
							        <!-- 	<input type="text" class="form-control required"  placeholder="Loan Period ( in months )" value="" >  -->
								</div>
								<div class="form-group">
								<textarea class="required form-control" name="czlm-admin-loan-edit-details" placeholder="Enter Details">'.$loan_detail[0].'</textarea>
								</div>
								<div class="form-group">
								<input type="hidden" name="czlm-admin-loan-edit-loan-id" value="'.base64_encode( $this_id ).'"/>
								<button type="submit" name="czlm_loan_edit_bttn" id="czlm_loan_edit_bttn" style="width:25%" class="btn btn-success btn-lg btn-block">Update Loan</button>
								</div>
								<span>All Fields are required!</span>
					    </form>';

       return $edit_loan;
    }
}