<?php defined( 'WPINC' ) || exit;

/**
 * Display the Debug settings tab.
 * 
 * @version    0.8.0 (19-11-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 * 
 * @param $view_arr['keeplogs']
 * @param $view_arr['plugin_notifications']
 * @param $view_arr['plugin_virtual_mode']
 */
?>
<div class="engo-postbox postbox">

	<table class="form-table">
		<tbody>
			<tr>
				<th class="engo_th" scope="row"><?php esc_html_e( 'Keep logs', 'envelope-go' ); ?></th>
				<td class="engo_td overalldesc">
					<select id="engo_keeplogs" class="engo_select" name="engo_keeplogs">
						<option value="disabled" <?php selected( $view_arr['keeplogs'], 'disabled' ); ?>>
							<?php esc_html_e( 'Disabled', 'envelope-go' ); ?>
						</option>
						<option value="enabled" <?php selected( $view_arr['keeplogs'], 'enabled' ); ?>>
							<?php esc_html_e( 'Enabled', 'envelope-go' ); ?>
						</option>
					</select>
				</td>
			</tr>
			<?php if ( $view_arr['keeplogs'] === 'enabled' ) : ?>
				<tr>
					<th class="engo_th" scope="row"><?php esc_html_e( 'Plugin logs', 'envelope-go' ); ?>
					</th>
					<td class="engo_td overalldesc">
						<?php
						$log_file_path = ENGO_PLUGIN_UPLOADS_DIR_PATH . '/' . ENGO_Error_Log::get_log_file_name();
						if ( ! file_exists( $log_file_path ) ) {
							printf( '<p><em>%s</em></p>',
								esc_html__( 'The log file does not exist', 'envelope-go' )
							);
						} else {
							$log_content = ENGO_Error_Log::read_tail( $log_file_path );
							if ( '' === $log_content || false === $log_content ) {
								printf( '<p><em>%s</em>.</p>',
									esc_html__( 'The log file is empty', 'envelope-go' )
								);
							} else {
								printf( '<textarea readonly style="width: 100%%; height: 300px;" id="y4ym_log_content">%s</textarea>',
									esc_textarea( $log_content )
								);
								printf( '<p><em>%s: %s</em></p>',
									esc_html__( 'Location on your server', 'envelope-go' ),
									esc_html( $log_file_path )
								);
							}
						}
						?>
					</td>
				</tr>
			<?php endif; ?>

			<tr>
				<th class="engo_th" scope="row"><?php esc_html_e( 'Plugin notifications', 'envelope-go' ); ?>
				</th>
				<td class="engo_td overalldesc">
					<select id="engo_plugin_notifications" class="engo_select" name="engo_plugin_notifications">
						<option value="enabled" <?php selected( $view_arr['plugin_notifications'], 'enabled' ); ?>>
							<?php esc_html_e( 'Enabled', 'envelope-go' ); ?>
						</option>
						<option value="disabled" <?php selected( $view_arr['plugin_notifications'], 'disabled' ); ?>>
							<?php esc_html_e( 'Disabled', 'envelope-go' ); ?>
						</option>
					</select>
					<p><?php esc_html_e( 'Disables most of the plugin notifications', 'envelope-go' ); ?>.</p>
				</td>

			<tr>
				<th class="engo_th" scope="row">
					<?php esc_html_e( 'Plugin virtual mode', 'envelope-go' ); ?>
				</th>
				<td class="engo_td overalldesc">
					<select id="engo_plugin_virtual_mode" class="engo_select" name="engo_plugin_virtual_mode">
						<option value="enabled" <?php selected( $view_arr['plugin_virtual_mode'], 'enabled' ); ?>>
							<?php esc_html_e( 'Enabled', 'envelope-go' ); ?>
						</option>
						<option value="disabled" <?php selected( $view_arr['plugin_virtual_mode'], 'disabled' ); ?>>
							<?php esc_html_e( 'Disabled', 'envelope-go' ); ?>
						</option>
					</select>
					<p>
						<?php esc_html_e( 'Disables the actual sending of emails', 'envelope-go' ); ?>.
					</p>
				</td>
			</tr>
		</tbody>
	</table>

</div>