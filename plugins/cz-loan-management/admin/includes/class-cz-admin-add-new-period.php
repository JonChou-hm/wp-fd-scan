<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Add_New_Period_Class {
	public static function Cz_Admin_Add_New_Period_function(){

		global $wpdb , $err , $succ;
		require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-save-new-period.php';

		$firstlabel  = 'Enter how many months for new period (duration)';
		$secondlabel = 'Enter percentage number ( % ) for per month ( this is % per month)';

		$add_view = '<br /><h4>Add New Time Period Into Loan Form</h4><hr />
		               <div class="error-msg">'.$err.'</div>
		                <form action="" method="post" name=czlm-admin-add-new-period" id="czlm-admin-add-new-period">
		                    <div class="container-fluid">';

			    $add_view .=    '<div class="row">
				                        <div class="col-md-6">
				                            <div class="form-group">
					                            <label style="width:100%">'.$firstlabel.'</label>
					                            <input type="number" style="width:100%" class="form-control required" name="add_new_loan_periods_months" value="">
					                        </div>
		                                </div>
				                 </div>
				                 <div class="row">
				                        <div class="col-md-6">
				                            <div class="form-group">
					                            <label style="width:100%">'.$secondlabel.'</label>
					                            <input type="number" style="width:100%" class="form-control required" name="add_new_loan_periods_percentage" value="">
					                        </div>
		                                </div>
				                 </div>';

				    $add_view .= '<br><div class="row">
					                        <div class="col-md-6">
					                        <input name="my_add_period_nonce" type="hidden" value="'.wp_create_nonce('add_period_nonce').'" />
				                               <input type="submit" id="add_new_loan_periods" name="add_new_loan_periods" class="btn-success" value="Save">
					                        </div>
				                      </div>
				            </div>';

			$add_view .='</form>';

        return $add_view;
    }
}