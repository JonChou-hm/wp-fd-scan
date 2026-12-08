<?php defined( 'WPINC' ) || exit;

/**
 * Display tabs.
 * 
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 * @subpackage ENGO/admin/partials/mailing_page/views
 * 
 * @param $view_arr['tabs_arr']
 * @param $view_arr['tab_name']
 * @param $view_arr['mailing_id']
 */
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div class="nav-tab-wrapper" style="border-bottom: none; margin: 0; padding: 0;">
	<?php
	foreach ( $view_arr['tabs_arr'] as $tab => $name ) {
		if ( $tab === $view_arr['tab_name'] ) {
			$class = ' nav-tab-active';
		} else {
			$class = '';
		}
		printf(
			'<a class="nav-tab%1$s" href="?post_type=engo_email_template&page=%2$s&action=edit&mailing_id=%3$s&current_display=settings_mailing&tab=%4$s">%5$s</a>',
			esc_attr( $class ),
			'envelope-go-mailing',
			esc_attr( sanitize_key( $view_arr['mailing_id'] ) ),
			esc_attr( $tab ),
			esc_html( $name )
		);
	}
	?>
</div>