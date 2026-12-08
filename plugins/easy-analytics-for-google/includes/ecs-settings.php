<?php
	if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

	$eafw_analytics = new EAFW_Easy_Analytics_Admin();
		
  
	// Save access code
	if ( isset( $_POST["save_code"]) and isset($_POST["access_code"]) ) {
		check_admin_referer( 'save-ecs-settings' ); // CSRF protection
		if ( !current_user_can( 'manage_options' ) ) { // Access control
			wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
		}
		$eafw_tracking_id = sanitize_text_field(trim($_POST["access_code"]));
		if (empty($eafw_tracking_id)) {
			$update_message = '<div class="notice notice-error is-dismissible"><p><strong>Google Analytics Tracking ID cannot be left blank.</strong></p></div>';
		} else if ( strlen( $eafw_tracking_id ) > 20 ) {
			$update_message = '<div class="notice notice-error is-dismissible"><p><strong>Google Analytics Tracking ID is not correct.</strong></p></div>';
		}
		if(!empty($eafw_tracking_id) && $eafw_analytics->eafw_save_analytics_data( $eafw_tracking_id )){

			$update_message = '<div class="notice notice-success is-dismissible"><p><strong>Google Analytics Tracking ID saved.</strong></p></div>';
		}

	}else {

		$eafw_tracking_id = get_option( 'access_code');
	}


	if (isset($update_message)) echo $update_message;
	
	
	$eafw_tracking_id = ( isset( $eafw_tracking_id ) ) ? $eafw_tracking_id : '';
?>

<div class="wrap">
  <h2 class='opt-title'>
    Easy Analytics Plugin Settings
  </h2>
  
 <p>You just need to add Google Analytics Tacking ID e.g. UA-XXXXXXXX-X and click "Save" button.

  <form action="<?php echo str_replace( '%7E', '~', $_SERVER['REQUEST_URI']); ?>" method="post" name="settings_form" id="settings_form">
  <?php wp_nonce_field( 'save-ecs-settings' ); ?>
    <table width="1004" class="form-table">
      <tbody>
             
        <tr>
              <th>Google Analytics Tracking ID: </th>
              <td>
				
                <input type="text" name="access_code" value="<?php echo esc_attr( $eafw_tracking_id ); ?>" style="width:200px;" placeholder="UA-XXXXXXXX-X"/>
              </td>
        </tr>
        <tr>
          <th></th>
          <td>
            <p class="submit">
              <input type="submit" class="button-primary" value = "Save" name = "save_code" />
            </p>
          </td>
        </tr>
      </tbody>
    </table>
  </form>
</div>
</div>
</div>