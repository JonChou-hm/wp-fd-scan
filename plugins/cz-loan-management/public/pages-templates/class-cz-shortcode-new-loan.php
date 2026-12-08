<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}
/** Template Name: cz-loan-management-register-customer **/
class Cz_loan_management_Shortcode_new_loan {
public static function output($pagedata){
	global $err , $succ;
	require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'includes/class-cz-loan-management-form.php';
	$get_currencies   = Cz_loan_management_set_currencies();
	$get_loan_periods = Cz_loan_management_set_loan_periods();
?>
	<div class="signup-form czlm-register">
		<?php if(isset($_GET["msgerr"])){ ?><div class="error"><?php esc_html_e( $_GET["msgerr"] ); ?></div><?php } ?>
		<?php if(isset($err)) { ?><div class="error"><?php esc_html_e( $err ); ?></div><?php } ?>
		<?php if(isset($_GET["msgsucc"]) ){ ?><div class="msg"><?php esc_html_e( $_GET["msgsucc"] ); ?></div><?php } ?>
		<?php if(isset($succ)) { ?><div class="msg"><?php esc_html_e( $succ ); ?></div><?php } ?>
		<form action="" method="post" name="cz-lm-loan-form" id="czlm_loan_form_id" enctype="multipart/form-data">
				<h2>Apply For a Loan</h2>
			<div class="form-group">
			<input type="file" class="form-control czlm-loan-attachment-picture required" name="czlm-loan-attachment-picture"> Upload A Attachment File
			</div>
			<div class="form-group">
				<input type="date" class="form-control required" name="czlm-loan-needed-date" value="<?php if(isset($_POST["czlm-loan-needed-date"])){ esc_html_e( $_POST["czlm-loan-needed-date"] ); } ?>" >
			</div>
			<div class="form-group">
				<select class="form-control select-field required" id="czlm-loan-currency" name="czlm-loan-currency" style="max-width: 100%;">
					<option value="">Select Any Country</option>
					<?php foreach ($get_currencies as $country => $currency) {  ?>
							<option value="<?php esc_html_e( $currency ); ?>"
					         <?php if(isset($_POST['czlm-loan-currency'] ) ){ if($_POST['czlm-loan-currency'] == $currency ){ ?>
								selected="selected"
					        <?php } } ?> ><?php esc_html_e( $country ); ?></option>
					<?php 	} ?>
				</select>
			</div>
			<div class="form-group">
			 <input type="number" class="form-control required" id="loan_amount" name="czlm-loan-amount" value="<?php if(isset($_POST['czlm-loan-amount']) ){  esc_html_e( $_POST['czlm-loan-amount'] ); } ?>" placeholder="Amount"  min="1" max="9999999">
			</div>
			<div class="form-group">
				<select class="form-control select-field required" name="czlm-loan-period" id="add_loan_period">
					<option value="">Select Any</option>
					<?php foreach ($get_loan_periods as $months => $duration) {  ?>
							<option value="<?php esc_html_e( $duration ); ?>"
					         <?php if(isset($_POST['czlm-loan-period'] ) ){ if($_POST['czlm-loan-period'] == $duration ){ ?>
								selected="selected"
					        <?php } } ?> data-rate="" ><?php esc_html_e( $months ).' Months'; ?></option>
					<?php 	} ?>
				</select>
			</div>
			<div class="form-group">
			<textarea class="required" name="czlm-loan-details" placeholder="Enter Details"><?php if(isset($_POST["czlm-loan-details"])){ esc_html_e( $_POST["czlm-loan-details"] ); } ?></textarea>
			</div>
			<div class="form-group">
			 <span id="emi_charges">EMI charges: </span>
			</div>
			<div class="form-group">
			 <span id="emi_perMonth">EMI per month: </span>
			</div>
			<div class="form-group">
			 <span id="loan_total">Total payble loan: </span>
			</div>
			<div class="form-group">
				<input name="my_cz-create-loan-request_nonce" type="hidden" value="<?php esc_html_e( wp_create_nonce('cz-create-loan-request_nonce') ); ?>" />
				<button type="submit" name="czlm_loan_user_bttn" id="czlm_loan_user_bttn" class="btn btn-success btn-lg btn-block">Request Now</button>
			</div>
		</form>
		<p>All fields are <strong class="error">required</strong>.</p>
	</div>
<?php 
}
}