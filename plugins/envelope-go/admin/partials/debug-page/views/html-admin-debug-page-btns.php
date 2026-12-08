<?php defined( 'WPINC' ) || exit;

/**
 * Print the Save and Clear logs button for Debug page.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 * 
 * @param $view_arr['tab_name']
 */

?>
<?php wp_nonce_field( 'engo_nonce_action', 'engo_nonce_field' ); ?>
<input id="button-primary" class="button-primary" type="submit"
	name="engo_submit_action_<?php echo esc_attr( $view_arr['tab_name'] ); ?>" value="<?php
		 if ( $view_arr['tab_name'] === 'simulation' ) {
			 printf( '%s', esc_html__( 'Simulation', 'envelope-go' ) );
		 } else {
			 printf( '%s', esc_html__( 'Save', 'envelope-go' ) );
		 }
		 ?>" />

<?php if ( $view_arr['tab_name'] === 'debug_options' ) : ?>
	<input class="button" type="submit" id="engo_submit_action_clear_logs" name="engo_submit_action_clear_logs"
		value="<?php esc_html_e( 'Clear logs', 'envelope-go' ); ?>" />
<?php endif; ?>