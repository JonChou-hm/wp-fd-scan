<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Add_New_Currency_Class {
	public static function Cz_Admin_Add_New_Currency_function(){

		global $wpdb , $err , $succ;
		require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-save-new-currency.php' ;

		$firstlabel  = 'Please Enter Country Name Like ( United States America )';
		$secondlabel = 'Please Enter Country`s Currency Code Like (USD)';

		$add_view = '<br /><h4>Add New Country Currency Into Loan Form</h4><hr />
		               <div class="error-msg">'.$err.'</div>
		                <form action="" method="post" name=czlm-admin-add-new-currency-form" id="czlm-admin-add-new-currency-form">
		                    <div class="container-fluid">';

			    $add_view .=    '<div class="row">
				                        <div class="col-md-6">
				                            <div class="form-group">
					                            <label style="width:100%">'.$firstlabel.'</label>
					                            <input type="text" style="width:100%" class="form-control required" name="add_new_loan_country" value="" placeholder="United States America">
					                        </div>
		                                </div>
				                 </div>
				                 <div class="row">
				                        <div class="col-md-6">
				                            <div class="form-group">
					                            <label style="width:100%">'.$secondlabel.'</label>
					                            <input type="text" style="width:100%" class="form-control required" name="add_new_loan_currency" value="" placeholder="USD">
					                        </div>
		                                </div>
				                 </div>';

				    $add_view .= '<br><div class="row">
					                        <div class="col-md-6">
					                           <input name="my_add_currency_nonce" type="hidden" value="'.wp_create_nonce('add_currency_nonce').'" />
				                               <input type="submit" id="add_new_loan_currency_and_country" name="add_new_loan_currency_and_country" class="btn-success" value="Save">
					                        </div>
				                      </div>
				            </div>';

			$add_view .='</form>';

        return $add_view;
    }
}