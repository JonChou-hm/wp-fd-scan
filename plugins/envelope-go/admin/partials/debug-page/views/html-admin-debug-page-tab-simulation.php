<?php defined( 'WPINC' ) || exit;

/**
 * Display the Simulation tab.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 * 
 * @param $view_arr['simulation_user_id']
 * @param $view_arr['simulation_email_template_id']
 * @param $view_arr['simulation_result_report']
 * @param $view_arr['simulation_result']
 */
?>
<div class="postbox">
	<table class="form-table">
		<tbody>
			<tr>
				<th scope="row"><label for="engo_simulation_user_id">User ID</label></th>
				<td class="overalldesc">
					<input type="number" min="1" name="engo_simulation_user_id"
						value="<?php echo esc_attr( $view_arr['simulation_user_id'] ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label
						for="engo_simulation_email_template_id"><?php esc_html_e( 'Email template', 'envelope-go' ); ?></label>
				</th>
				<td class="overalldesc">
					<select style="width: 100%" name="engo_simulation_email_template_id"
						id="engo_simulation_email_template_id">
						<?php
						$email_templates_arr = engo_get_email_templates();
						for ( $i = 0; $i < count( $email_templates_arr ); $i++ ) {
							$email_id = (int) $email_templates_arr[ $i ]['value'];
							$email_name = $email_templates_arr[ $i ]['text'];
							printf( '<option value="%1$s" %2$s>%3$s (ID: %1$s)</option>',
								esc_attr( $email_id ),
								selected( $view_arr['simulation_email_template_id'], $email_id, false ),
								esc_html( $email_name )
							);
						}
						?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row" colspan="2">
					<textarea style="width: 100%;" rows="4"><?php
					echo esc_textarea( $view_arr['simulation_result_report'] );
					?></textarea>
				</th>
			</tr>
			<tr>
				<th scope="row" colspan="2">
					<textarea rows="16" style="width: 100%;"><?php
					echo esc_textarea( $view_arr['simulation_result'] );
					?></textarea>
				</th>
			</tr>
		</tbody>
	</table>
</div>