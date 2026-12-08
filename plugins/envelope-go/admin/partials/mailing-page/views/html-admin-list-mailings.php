<?php defined( 'WPINC' ) || exit;

/**
 * Display a list of mailings and the "Add new mailing" button.
 * 
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 * @subpackage ENGO/admin/partials/mailing_page/views
 */

$mailings_list_table = new ENGO_Mailings_List_Table();
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div id="engo_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<h1>Envelope Go - <?php esc_html_e( 'Mailings list', 'envelope-go' ); ?></h1>
	<form action="<?php echo esc_url( sanitize_text_field( $_SERVER['REQUEST_URI'] ) ); ?>" method="post" enctype="multipart/form-data">
		<?php wp_nonce_field( 'engo_nonce_action_add_new_mailing', 'engo_nonce_field_add_new_mailing' ); ?>
		<input value="+ <?php esc_html_e( 'Add New Mailing', 'envelope-go' ); ?>" class="button-primary" type="submit"
			name="engo_submit_action_add_new_mailing" />
	</form>

	<?php $mailings_list_table->display_html_form(); ?>

	<?php printf( '<p style="text-align: right;"><strong>%s:</strong> %s, <strong>%s:</strong> %s</p>',
		esc_html__( 'Current site time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 0 ) ),
		esc_html__( 'Current server time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 1 ) )
	); ?>

	<?php do_action( 'engo_print_view_html_icpd_my_plugins_list' ); ?>

</div> <!-- .wrap -->
<?php
