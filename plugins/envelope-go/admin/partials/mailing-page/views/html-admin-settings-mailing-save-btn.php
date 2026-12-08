<?php defined( 'WPINC' ) || exit;

/**
 * Print the Save button.
 * 
 * @since      0.1.0
 * @version    0.5.2 (02-10-2026)
 * @subpackage ENGO/admin/partials/mailing_page/views
 * 
 * @param $view_arr['tab_name']
 * @param $view_arr['mailing_id']
 */

if ( $view_arr['tab_name'] === 'no_submit_tab' ) {
	return;
}
// Проверяем, активна ли серия писем
$status = ENGO_Options::settings_get(
	'engo_mailing_status',
	'enabled',
	$view_arr['mailing_id'],
	'engo'
);
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<?php wp_nonce_field( 'engo_nonce_action', 'engo_nonce_field' ); ?>
<input id="button-primary" class="button-primary" name="engo_submit_action_save" type="submit" value="<?php
printf( '%s (ID: %s)',
	esc_html__( 'Save', 'envelope-go' ),
	esc_attr( $view_arr['mailing_id'] )
);
?>" <?php if ( $status === 'completed' ) {
	echo 'disabled';
} ?> />
<?php
switch ( $status ) {
	case 'disabled':
	case 'enabled':
	case 'failed': ?>

		<input class="button" type="submit" id="engo_submit_action_start_mailing" name="engo_submit_action_start_mailing"
			value="<?php esc_html_e( 'Start mailing', 'envelope-go' ); ?>" />

		<?php break;
	case 'paused': ?>

		<input class="button" type="submit" id="engo_submit_action_start_mailing" name="engo_submit_action_start_mailing"
			value="<?php esc_html_e( 'Resume mailing', 'envelope-go' ); ?>" />

		<?php break;
	case 'in_progress': ?>

		<input class="button" type="submit" id="engo_submit_action_pause_mailing" name="engo_submit_action_pause_mailing"
			value="<?php esc_html_e( 'Pause', 'envelope-go' ); ?>" />
		<input class="button" type="submit" id="engo_submit_action_stop_mailing" name="engo_submit_action_stop_mailing"
			value="<?php esc_html_e( 'Stop', 'envelope-go' ); ?>" />

		<?php break;
	default: // 'completed'
}
