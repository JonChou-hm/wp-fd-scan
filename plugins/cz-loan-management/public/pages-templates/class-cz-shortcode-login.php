<?php
if(!defined( 'ABSPATH' ) ) {
    exit;
}
/** Login Page **/
class Cz_loan_management_shortcode_login {
  public static function output($pagedata){ 
    global $err;
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'includes/class-cz-for-login-form.php';
    ?>
    <div class="signup-form czlm-login">
    <form action="" method="post" name="loginform" id="loginform">
    <h2>Login</h2>
    <div class="form-group">
    <input type="text" class="form-control required" id="user_loginlog" name="czlm_loginlog" placeholder="Username or Email address" value="" >
    </div>
    <div class="form-group">
    <input type="password" class="form-control required" name="czlm_loginpwd" placeholder="Password" id="user_loginpass" >
    </div>
    <div class="form-group">
    <input type="hidden" value="<?php echo esc_url( site_url() ); ?>" name="redirect_to">
    <button type="submit" name="czlm_login_user_bttn" id="czlm_login_user_bttn" class="btn btn-success btn-lg btn-block">Login</button>
    </div>
    </form>
    <div class="error"><?php if(isset($_GET["msgerr"])){ ?><?php esc_html_e( $_GET["msgerr"] ); ?><?php } ?></div>
    <div class="error"><?php if(isset($err)) { ?><?php esc_html_e( $err ); ?><?php } ?></div>
    <div class="msg"><?php if(isset($_GET["msgsucc"])){ ?><?php esc_html_e( $_GET["msgsucc"] ); ?><?php echo $succ; ?><?php } ?></div>
    <div class="msg"><?php if(isset($succ)) { ?><?php esc_html_e( $succ ); ?><?php } ?></div>
    <?php 
  } 
}