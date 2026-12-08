<?php defined( 'WPINC' ) || exit;

/**
 * Display tabs.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 * 
 * @param $view_arr['tabs_arr']
 * @param $view_arr['tab_name']
 */
?>
<div class="nav-tab-wrapper" style="border-bottom: none; margin: 0; padding: 0;">
	<?php
	foreach ( $view_arr['tabs_arr'] as $tab => $name ) {
		if ( $tab === $view_arr['tab_name'] ) {
			$class = ' nav-tab-active';
		} else {
			$class = '';
		}
		printf(
			'<a class="nav-tab%1$s" href="?post_type=engo_email_template&page=%2$s&action=edit&current_display=debug_page&tab=%3$s">%4$s</a>',
			esc_attr( $class ),
			'envelope-go-debug',
			esc_attr( $tab ),
			esc_html( $name )
		);
	}
	?>
</div>