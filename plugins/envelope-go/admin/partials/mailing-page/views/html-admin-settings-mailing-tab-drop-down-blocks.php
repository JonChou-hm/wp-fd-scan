<?php defined( 'WPINC' ) || exit;

/**
 * The Another page tab
 * 
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 * @subpackage ENGO/admin/partials/mailing_page/views
 * 
 * @param $view_arr['mailing_id']
 * @param $view_arr['tab_name']
 */

// придерживаться правил. 1 из 2
$plugin_date = new ENGO_Data();
// * в качестве аргумента фукнцкии передаём массив опций, которые будут на вкладке `mailing_data_tab`.
$attr_arr = $plugin_date->get_options( [ 'engo_mailing_rules' ] );
if ( $view_arr['tab_name'] === 'mailing_rules_tab' ) {
	$html_header = $view_arr['tab_name'];
	$html_body = '';
	$html_th = '';
	$html_td = '';
	for ( $i = 0; $i < count( $attr_arr ); $i++ ) {
		include __DIR__ . '/html-admin-settings-mailing-tab-item-loop-body.php';
	}
	if ( ! empty( $html_body ) ) {
		printf(
			'<div class="engo-postbox postbox"><table class="form-table" role="presentation"><tbody>%1$s</tbody></table></div>',
			wp_kses( $html_body, ENGO_ALLOWED_HTML_ARR )
		);
		$html_body = '';
	}
}
// end придерживаться правил. 1 из 2

$attr_arr = $plugin_date->get_data_for_tabs( $view_arr['tab_name'] );
$html_header = '';
$html_body = '';
$html_th = '';
$html_td = '';

// придерживаться правил. 2 из 2
$mailing_rules = ENGO_Options::settings_get(
	'engo_mailing_rules',
	'one_time_email',
	$view_arr['mailing_id'],
	'engo'
);
$rules_obj = new ENGO_Mailing_Rules_List();
$rules_arr = $rules_obj->get_rules_arr();
$attr_arr_new = [];
for ( $i = 0; $i < count( $attr_arr ); $i++ ) {
	$block_name = $attr_arr[ $i ]['data']['block_name'];
	if ( ( isset( $rules_arr[ $mailing_rules ] ) && in_array( $block_name, $rules_arr[ $mailing_rules ] ) )
		|| $block_name === 'always' ) { // тег есть в этих правилах		
		$attr_arr_new[] = $attr_arr[ $i ];
	}
}
if ( ! empty( $attr_arr_new ) ) {
	unset( $attr_arr );
	$attr_arr = $attr_arr_new;
	unset( $attr_arr_new );
}
// end придерживаться правил. 2 из 2

for ( $i = 0; $i < count( $attr_arr ); $i++ ) {

	include __DIR__ . '/html-admin-settings-mailing-tab-item-loop-body.php';

	// --- уникальная часть ---

	// зададим название для раскрывающегося блока
	if ( isset( $attr_arr[ $i ]['data']['block_name_for_desc'] ) ) {
		$html_header = $attr_arr[ $i ]['data']['block_name_for_desc'];
	} else {
		$html_header = $attr_arr[ $i ]['data']['block_name'];
	}

	// пристыкуем к названию блока название тега
	if ( empty( $html_header ) ) {
		if ( isset( $attr_arr[ $i ]['data']['div_header'] ) ) {
			$html_header = sprintf( '%s &lt;%s&gt;', $attr_arr[ $i ]['data']['div_header'], $block_name_for_desc );
		} else {
			$html_header = sprintf( '%s &lt;%s&gt;', $tag_label, $block_name_for_desc );
		}
	}

	if ( ! isset( $attr_arr[ $i + 1 ]['data']['block_name'] )
		|| (
			$attr_arr[ $i + 1 ]['data']['block_name'] === 'always'
			// HACK: тут у нас небольшой костыль для метаполя `engo_source_id_post_meta`
			// ! по хорошему нужно как-то иначе без строки ниже
			&& $attr_arr[ $i + 1 ]['data']['block_name_for_desc'] !== 'id'
		)
		|| ( $attr_arr[ $i ]['data']['block_name'] !== $attr_arr[ $i + 1 ]['data']['block_name'] )
	) : ?>
		<div class="engo-postbox postbox closed">
			<div class="postbox-header">
				<h2 class="hndle ui-sortable-handle"><?php echo wp_kses( $html_header, ENGO_ALLOWED_HTML_ARR ); ?></h2>
			</div>
			<div class="inside" style="padding: 0 !important;">
				<table class="form-table" role="presentation">
					<tbody>
						<?php echo wp_kses( $html_body, ENGO_ALLOWED_HTML_ARR ); ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
		$html_header = '';
		$html_body = '';
	endif;

}
