<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}
/** Template Name: cz-loan-management-register-customer **/
class Cz_loan_management_shortcode_register {
 public static function output($pagedata){
	global $err , $succ;
	require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'includes/class-cz-save-regsiter-form.php';
?>
<div class="signup-form czlm-register">
	<?php if(isset($_GET["msgerr"])){ ?><div class="error"><?php  esc_html_e( $_GET["msgerr"] ); ?></div><?php } ?>
	<?php if(isset($err)) { ?><div class="error"><?php esc_html_e( $err ); ?></div><?php } ?>
	<?php if(isset($_GET["msgsucc"]) ){ ?><div class="msg"><?php  esc_html_e( $_GET["msgsucc"] ); ?></div><?php } ?>
	<?php if(isset($succ)) { ?><div class="msg"><?php  esc_html_e( $succ ); ?></div><?php } ?>
	<form action="" method="post" name="cz-lm-register-form" id="czlm_register_form_id" enctype="multipart/form-data">
		<h2>Register</h2>
		<p class="hint-text">Create your account. It's free and only takes a minute.</p>
		<div class="form-group">
			<input type="tel" class="form-control required" name="czlm-register-fullname" placeholder="Name" value="<?php if(isset($_POST["czlm-register-fullname"])){ esc_html_e( $_POST["czlm-register-fullname"] ); } ?>">
		</div>
		<div class="form-group">
			<input type="file" class="form-control required" name="czlm-register-profile-picture"> Upload Your Profile Picture
		</div>
		<div class="form-group">
			<input type="email" class="form-control required" name="czlm-register-email" placeholder="Enter Email" value="<?php if(isset($_POST["czlm-register-email"])){ esc_html_e( $_POST["czlm-register-email"] ); } ?>" >
		</div>
		<div class="form-group">
			<input type="tel" class="form-control required" name="czlm-register-telephone" placeholder="Telephone Number" value="<?php if(isset($_POST["czlm-register-telephone"])){ esc_html_e( $_POST["czlm-register-telephone"] ); } ?>">
		</div>
		<div class="form-group">
			<input type="text" class="form-control required" name="czlm-register-facebook-name" placeholder="Enter Facebook name" value="<?php if(isset($_POST["czlm-register-facebook-name"])){ esc_html_e( $_POST["czlm-register-facebook-name"] ); } ?>" >
		</div>
		<div class="form-group">
			<input type="file" class="form-control required" name="czlm-register-id-card-picture"> Upload Your Id Card Picture
		</div>
		<div class="form-group">
			<input type="text" class="form-control required" name="czlm-register-line-id" placeholder="Enter Line-id" value="<?php if(isset($_POST["czlm-register-line-id"])){ esc_html_e( $_POST["czlm-register-line-id"] ); } ?>">
		</div>
		<div class="form-group">
			<textarea class="required" name="czlm_address" placeholder="Address"><?php if(isset($_POST["czlm_address"])){ esc_html_e ( $_POST["czlm_address"] ); } ?></textarea>
		</div>
		<div class="form-group" id="mainpassworddiv">
			<input type="password" class="form-control required" name="czlm-register-password" placeholder="Password" id="mainpassword" >
		</div>
		<div class="form-group">
			<input type="password" class="form-control required" name="czlm-register-confirmpassword" id="txtConfirmPassword" placeholder="Confirm Password" >
		</div>
		<span id="msgbox"></span>
		<div class="form-group">
			<input name="my_cz-loan-management-register_nonce" type="hidden" value="<?php esc_html_e( wp_create_nonce('cz-loan-management-register_nonce') ); ?>" />
			<button type="submit" name="czlm_register_user_bttn" id="czlm_register_user_bttn" class="btn btn-success btn-lg btn-block">Register Now</button>
		</div>
	</form>
	<p>All fields are <strong class="error">required</strong>.</p>
	<div class="text-center signin-link">Already have an account? <a href="<?php echo esc_url( site_url('/cz-login') ); ?>">Sign in</a></div>
</div>
<?php
	}
}