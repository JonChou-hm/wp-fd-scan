<?php defined( 'WPINC' ) || exit;

/**
 * Display a mailing statistics list.
 * 
 * @since      0.1.0
 * @version    0.4.2 (05-08-2026)
 * @subpackage ENGO/admin/partials/statistics_page/views
 */

$feeds_list_table = new ENGO_Statistics_List_Table();
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div id="engo_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<h1>Envelope Go - <?php esc_html_e( 'Mailing statistics', 'envelope-go' ); ?></h1>

	<?php $feeds_list_table->display_html_form(); ?>

	<?php printf( '<p style="text-align: right;"><strong>%s:</strong> %s, <strong>%s:</strong> %s</p>',
		esc_html__( 'Current site time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 0 ) ),
		esc_html__( 'Current server time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 1 ) )
	); ?>

	<?php do_action( 'engo_print_view_html_icpd_my_plugins_list' ); ?>

</div> <!-- .wrap -->
<?php
