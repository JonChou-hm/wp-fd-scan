<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_View_Currencies_Class {
	public static function Cz_Admin_View_Currencies_function(){

		global $wpdb , $err , $succ;
		if (isset($_GET['msg'])) {
		    $msg = sanitize_text_field(base64_decode($_GET['msg']));
		} else {
		    $msg = ''; // Initialize the variable with an empty string if not set
		}
		$add_new_currency_page   = '?page=cz-loan-management-add-new-currency';
		$getAllCurrencies = $wpdb->get_results("SELECT * FROM  `".$wpdb->prefix."cz_loan_management_currencies` ORDER BY `".$wpdb->prefix."cz_loan_management_currencies`.`country_name` ASC");
	    $currencies_view  = '';
        if(!empty($getAllCurrencies)){

		$currencies_view .=  '<br /><h4>Save Currency Status For Loan Management</h4><hr/>';
		    $currencies_view .='<div class="container-fluid">
									<div class="success-msg">'.$msg.'</div><br />
									<div class="error-msg">'.$err.'</div>
			                        <div class="row">
					                    <div class="col-md-4">
					                        <a href="'.$add_new_currency_page.'">
					                            <button type="button" class="btn-success">Add New Currency</button>
					                        </a>
					                    </div>
				                    </div>
				                    <br />';
			$currencies_view .=     '<form action="" method="post" name=czlm-admin-add-currency" id="czlm-admin-add-currency" enctype="multipart/     
			                         form-data">
			                        <div class="container-fluid">';
			                            foreach($getAllCurrencies as $oneOption){
					    $currencies_view .=    '<div class="row">
						                        <div class="col-md-3">
						                            <div class="form-group">
							                            <label style="width:100%">Country : '.$oneOption->country_name.'</label>
							                            <label style="width:100%">Currency : '.$oneOption->currency.'</label>
							                        </div>
				                                </div>
				                                <div class="col-md-9">
				                                 <label style="width:100%; padding-block-end: 1%;">Checked this checkbox if you want <strong>'.$oneOption->country_name.'</strong> `s currency shows in available loan currency</label>
				                                        <input type="checkbox"  class="form-control save_currency_status_by_admin required" 
				                                        name="add_loan_periods" id="currency_id_status_'.$oneOption->id.'"
				                                        data-id="'.$oneOption->id.'"';
				                                        if($oneOption->status == 'Y'){
				             $currencies_view .=            'checked="checked"';
				                                        }
				        $currencies_view .=          '>
				                                </div>
						                     </div><hr/>';
			                                }
					$currencies_view .='</div>';
					$currencies_view .= '<input name="my_cz-loan-management-currency_status" type="hidden" id="my_cz_currency_status" value="'.wp_create_nonce( 'security_check' ).'" />';

					$currencies_view .= '</form>';

					$currencies_view .='<br />or<br/><br/> 
					                 <div class="row">
					                     <div class="col-md-4">
					                        <a href="'.$add_new_currency_page.'">
					                            <button type="button" class="btn-success">Add New Currency</button>
					                        </a>
					                    </div>
					                </div>
					        </div>';
		}
        return $currencies_view;
    }
}