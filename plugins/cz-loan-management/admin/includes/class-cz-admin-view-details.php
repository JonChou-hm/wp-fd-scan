<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Add_Details_Class {
	public static function Cz_Admin_Add_Details_function(){

		global $wpdb , $err , $succ;
		if (isset($_GET['msg'])) {
		    $msg = sanitize_text_field(base64_decode($_GET['msg']));
		} else {
		    $msg = ''; // Initialize the variable with an empty string if not set
		}
		$add_newpage   = '?page=cz-loan-management-add-new-duration';
		$downloadPage  =  '?page=cz-loan-management-download-csv';
		$loan_period   = 'loan_period';
		$getAllPeriods = $wpdb->get_results('SELECT * FROM '.$wpdb->prefix.'cz_loan_management ORDER BY '.$loan_period.' ASC');
	    $details_page  = '';
        if(!empty($getAllPeriods)){

		    $details_page .= '<br /><h4>Save Important Details For Loan Management</h4><hr/>
		                      <div class="container-fluid">
		                      <div class="success-msg">'.$msg.'</div>
		                      <div class="error-msg">'.$err.'</div><br />';
			    $details_page .= '<form action="" method="post" name=czlm-admin-add-details" id="czlm-admin-add-details" enctype="multipart/form-data">';
		                            foreach($getAllPeriods as $oneOption){
				    $details_page .=    '<div class="row">
					                        <div class="col-md-4">
					                            <div class="form-group">
						                            <label style="width:100%">Enter Percentage ( in % ) for '.$oneOption->loan_period.'  months </label>
						                            <input type="number" style="width:100%" class="form-control save_periods_by_admin required" name="add_loan_periods" id="duration_id_'.$oneOption->id.'" data-old="'.$oneOption->loan_percentage.'" data-id="'.$oneOption->id.'" value="'.$oneOption->loan_percentage.'">
						                            <div class="error" style="display:none;" id="err_duration_id_'.$oneOption->id.'" min="0" max="100"></div>
						                        </div>
			                                </div>
			                                <div class="col-md-8">
			                                 <label style="width:100%; padding-block-end: 1%;">Checked this checkbox if you want to show '.$oneOption->loan_period.'  months Loan Period  Add into Site </label>
			                                        <input type="checkbox"  class="form-control save_periods_status_by_admin required" 
			                                        name="add_loan_periods" id="duration_id_status_'.$oneOption->id.'"
			                                        data-id="'.$oneOption->id.'"';
			                                        if($oneOption->status == 'Y'){
			             $details_page .=            'checked="checked"';
			                                        }
			        $details_page .=          '>
			                                </div>
					                     </div><hr/>';
		                                }
		            $details_page .= '<input name="my_cz-loan-management-period_status" type="hidden" id="my_cz_period_status" value="'.wp_create_nonce( 'security' ).'" />';
				$details_page .='</form>';

				$details_page .='<br />or<br/><br/> 
				                 <div class="row">
				                     <div class="col-md-4">
				                        <a href="'.$add_newpage.'">
				                            <button type="button" class="btn-success">Add New Time Period</button>
				                        </a>
				                    </div>
				                </div>
				                <br />And<br/><br/> 
				                 <div class="row">
				                     <div class="col-md-4">
				                        <a href="'.$downloadPage.'">
				                            <button type="button" id="download-csv-file-of-loans" class="btn-success" style="background-color:#484343">Download CSV File</button>
				                            </a>
				                    </div>
				                </div>
				            </div>';
		}
        return $details_page;
    }
}