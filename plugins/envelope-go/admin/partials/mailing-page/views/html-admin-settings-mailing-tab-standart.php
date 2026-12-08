<?php defined( 'WPINC' ) || exit;

/**
 * View of the standard tab.
 * 
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 * @subpackage ENGO/admin/partials/mailing_page/views
 * 
 * @param $view_arr['mailing_id']
 * @param $view_arr['tab_name']
 */

$plugin_date = new ENGO_Data();
$attr_arr = $plugin_date->get_data_for_tabs( $view_arr['tab_name'] );

$html_header = $view_arr['tab_name'];
$html_body = '';
$html_th = '';
$html_td = '';

for ( $i = 0; $i < count( $attr_arr ); $i++ ) {

	include __DIR__ . '/html-admin-settings-mailing-tab-item-loop-body.php';

}

if ( ! empty( $html_body ) ) {
	printf(
		'<div class="y4ym-postbox postbox"><table class="form-table" role="presentation"><tbody>%1$s</tbody></table></div>',
		wp_kses( $html_body, ENGO_ALLOWED_HTML_ARR )
	);
	$html_body = '';
}
