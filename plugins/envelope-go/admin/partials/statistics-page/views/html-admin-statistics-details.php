<?php defined( 'WPINC' ) || exit;

/**
 * Display a details statistics list.
 * 
 * @since      0.1.0
 * @version    0.8.0 (19-11-2026)
 * @subpackage ENGO/admin/partials/statistics_page/views
 * 
 * @param $view_arr['campaign_id']
 */

$statistics_details_list_table = new ENGO_Statistics_Details_List_Table();
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div id="engo_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<?php

	if ( preg_match( '/_(\d+)_\w+_(\d+)/', $view_arr['campaign_id'], $matches ) ) {
		$mailing_id = $matches[1];
		$template_id = $matches[2];
		$assignment = ENGO_Options::settings_get(
			'engo_assignment',
			'',
			$mailing_id,
			'engo'
		) . ' ';

		// Название шаблона: с фолбэком, если пост удалён
		$template_title = get_the_title( (int) $template_id );
		if ( '' === $template_title ) {
			$template_title = sprintf( '%s #%s',
				__( 'Email template not found', 'envelope-go' ),
				$template_id );
		}
	} else {
		$assignment = '';
		$template_title = '';
	}
	printf( '<h1>Envelope Go - %s<br/><small>(%s) %s(Campaign ID: %s)</small></h1>',
		esc_html__( 'Statistics Details', 'envelope-go' ),
		esc_html( $template_title ),
		esc_html( $assignment ),
		esc_html( $view_arr['campaign_id'] )
	);

	$statistics_details_list_table->display_html_form();
	?>
	<?php printf( '<p style="text-align: right;"><strong>%s:</strong> %s, <strong>%s:</strong> %s</p>',
		esc_html__( 'Current site time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 0 ) ),
		esc_html__( 'Current server time', 'envelope-go' ),
		esc_html( current_time( 'mysql', 1 ) )
	); ?>

	<?php do_action( 'engo_print_view_html_icpd_my_plugins_list' ); ?>

</div> <!-- .wrap -->
<?php
