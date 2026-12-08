<?php
if (!defined('ABSPATH')) {
	exit;
}
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.8
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/admin/partials
 */
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->

<div class="wrap ibs_webmcp_for_wpforms_outer">
	<div class="ibs_webmcp_for_wpforms_header">
		<div class="ibs_webmcp_for_wpforms_header_in">
			<div class="ibs_webmcp_for_wpforms_logo">
				<img src="<?php echo esc_url(IBS_WEBMCP_FOR_WPFORMS_PLUGIN_URL . 'admin/images/ibs-webmcp-for-wpforms-logo.png'); ?>"
					alt="ibs-webmcp-for-wpforms-logo">
			</div>
			<div class="ibs_webmcp_for_wpforms_header_con">
				<h1>IBS WebMCP for WPForms</h1>
				<p>Make your WPForms AI agent ready </p>
			</div>
		</div>
	</div>
	<?php if ($forms_count == 0): ?>
		<div class="ibs_webmcp_for_wpforms_noforms">
			<h3>
				No forms are exposed to AI yet.
			</h3>
			<p style="margin-bottom: 10px;">
				Follow these steps to register your first WebMCP tool:
			</p>
			<ol>
				<li>
					Navigate to <a href="<?php echo esc_url(
						admin_url('admin.php?page=wpforms-overview')
					); ?>">
						All Forms</a> list.
				</li>
				<li>
					Hover over the form you want to expose and click <strong>Edit</strong>.
				</li>
				<li>
					Open the <strong>Settings</strong> tab from the left-hand menu.
				</li>
				<li>
					Scroll down and enable the option:
					<strong>
						Allow AI agents to discover and submit this form via WebMCP.
					</strong>
				</li>
				<li>
					Click <strong>Save</strong>. The form will immediately appear in the list of exposed forms.
				</li>
			</ol>
		</div>
	<?php endif; ?>
	<div class="ibs_webmcp_for_wpforms_wrapper">
		<div class="webmcpfy_wpform_log">
			<h2>IBS WebMCP fo WPForms Log</h2>
			<p>
				Recent activity from the WebMCP endpoint and WPForms submitter.
			</p>
			<?php

			$ibs_webmcp_for_wpforms_log_file = Ibs_Webmcp_For_Wpforms_Logger::get_log_file();

			$ibs_webmcp_for_wpforms_log_content = '';

			if (file_exists($ibs_webmcp_for_wpforms_log_file)) {

				$ibs_webmcp_for_wpforms_lines = file($ibs_webmcp_for_wpforms_log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

				$ibs_webmcp_for_wpforms_lines = array_reverse($ibs_webmcp_for_wpforms_lines);

				$ibs_webmcp_for_wpforms_lines = array_slice($ibs_webmcp_for_wpforms_lines, 0, 50);

				$ibs_webmcp_for_wpforms_log_content = implode("\n", $ibs_webmcp_for_wpforms_lines);
			} ?>

			<div class="ibs_webmcp_for_wpforms_log_viewer">

				<?php if (!empty($ibs_webmcp_for_wpforms_log_content)): ?>

					<textarea readonly><?php echo esc_textarea($ibs_webmcp_for_wpforms_log_content); ?></textarea>
				<?php else: ?>
					<textarea
						readonly>Activity log is currently empty. Recent tool executions, validation events, and form submissions will be displayed here.</textarea>
				<?php endif; ?>

			</div>
		</div>
		<div class="webmcpfy_wpform_rgt">
			<div class="webmcpfy_wpform_registry">
				<div class="webmcpfy_wpform_registry_hdr">
					<h2>
						Registry Status
					</h2>
					<div class="webmcpfy_wpform_refresh">
						<?php

						if (!empty($is_gateway_dashboard)) {

							$refresh_url = add_query_arg(
								'action',
								'ibs_webmcp_for_wpforms_refresh_gateway_cache',
								admin_url('admin-post.php')
							);

							$refresh_url = wp_nonce_url(
								$refresh_url,
								'ibs_webmcp_for_wpforms_refresh_gateway_cache'
							);

						} else {

							// Preserve the existing standalone dashboard refresh.
							$refresh_url = wp_nonce_url(
								admin_url(
									'admin.php?page=ibs-webmcp-for-wpforms&refreshed=1'
								),
								'webmcpfy_refresh_cache'
							);

						} ?>
						<a href="<?php echo esc_url($refresh_url); ?>" class="button button-primary">
							↻ Refresh
						</a>
					</div>
				</div>
				<div class="ibs_webmcp_for_wpforms_stats">
					<div class="ibs_webmcp_for_wpforms_lft ibs_webmcp_for_wpforms_sat_con">
						<div class="webmcp_wpforms_active_tools">
							<?php echo esc_html($forms_count); ?>
						</div>
						<div class="webmcp_wpforms_rgrtools">
							Registered tools
						</div>
					</div>
					<div class="ibs_webmcp_for_wpforms_rgt ibs_webmcp_for_wpforms_sat_con">
						<div class="ibs_webmcp_for_wpforms_act">
							<?php if (false !== get_transient('ibs_webmcp_for_wpforms_cache')): ?>
								<span class="active">Active</span>
							<?php else: ?>
								<span class="empty">Empty</span>
							<?php endif; ?>
						</div>
						<div class="ibs_webmcp_for_wpforms_act_label">
							Cache
						</div>
					</div>
				</div>
			</div>
			<div class="webmcpfy_wpform_registered_tools">
				<div class="webmcpfy_wpform_reg_tools_hdr">
					<h2>
						Registered Tools
					</h2>
					<div class="webmcpfy_wpform_no_of_tools">
						<?php echo esc_html($forms_count); ?>
					</div>
				</div>
				<?php if ($forms_count == 0): ?>
					<div class="ibs_webmcp_for_wpforms_notoolsyet">
						<p>No tools registered yet.</p>
						<p>Enable <em>Expose to AI (WebMCP)</em> on a WPForms to get started.</p>
						<p>Supported Fields: Name, Email, text and Textarea</p>
						<a href="<?php echo esc_url(
							admin_url('admin.php?page=wpforms-overview')
						); ?>">
							Go to Forms →
						</a>
					</div>
				<?php endif; ?>
				<div class="ibs_webmcp_for_wpforms_list_out">
					<?php
					$ibs_webmcp_for_wpforms_name_counts = [];
					foreach ($forms as $ibs_webmcp_for_wpforms_form):

						$ibs_webmcp_for_wpforms_tool_name = sanitize_title($ibs_webmcp_for_wpforms_form['title']);
						$ibs_webmcp_for_wpforms_tool_name = str_replace('-', '_', $ibs_webmcp_for_wpforms_tool_name);

						$ibs_webmcp_for_wpforms_required_count = 0;

						foreach ($ibs_webmcp_for_wpforms_form['fields'] as $ibs_webmcp_for_wpforms_field) {

							if (!empty($ibs_webmcp_for_wpforms_field['required'])) {
								$ibs_webmcp_for_wpforms_required_count++;
							}
						}

						?>
						<div class="ibs_webmcp_for_wpforms_list">
							<div class="ibs_webmcp_for_wpforms_item">
								<div class="ibs_webmcp_for_wpforms_formName">
									<?php //echo esc_html($ibs_webmcp_for_wpforms_tool_name) .'_'.absint($ibs_webmcp_for_wpforms_form['id']); ?>
									<?php echo esc_html($ibs_webmcp_for_wpforms_tool_name); ?>
								</div>
								<div class="ibs_webmcp_for_wpforms_formId">
									<a href="<?php echo esc_url(
										admin_url(
											'admin.php?page=wpforms-builder&view=fields&form_id=' . absint($ibs_webmcp_for_wpforms_form['id'])
										)
									); ?>" target="_blank">
										#<?php echo absint($ibs_webmcp_for_wpforms_form['id']); ?>
									</a>
								</div>

							</div>

							<div class="ibs_webmcp_for_wpforms_submitMsg">
								Submit the "<?php echo esc_html($ibs_webmcp_for_wpforms_tool_name); ?>" form.
							</div>

							<div class="ibs_webmcp_for_wpforms_meta">
								<?php
								$ibs_webmcp_for_wpforms_supported_fields = [
									'name',
									'email',
									'text',
									'textarea',
								];

								$ibs_webmcp_for_wpforms_supported_count = 0;

								foreach ($ibs_webmcp_for_wpforms_form['fields'] as $ibs_webmcp_for_wpforms_field) {

									if (
										in_array(
											$ibs_webmcp_for_wpforms_field['type'] ?? '',
											$ibs_webmcp_for_wpforms_supported_fields,
											true
										)
									) {
										$ibs_webmcp_for_wpforms_supported_count++;
									}
								} ?>

								<div class="ibs_webmcp_for_wpforms_metaCount">
									<?php echo esc_html($ibs_webmcp_for_wpforms_supported_count); ?> Params
								</div>

								<?php if ($ibs_webmcp_for_wpforms_required_count != 0): ?>
									<div class="ibs_webmcp_for_wpforms_requiredCount">
										<?php
										echo absint($ibs_webmcp_for_wpforms_required_count);
										?> Required
									</div>
								<?php endif; ?>
								<div class="ibs_webmcp_for_wpforms_fieldOut">

									<?php foreach ($ibs_webmcp_for_wpforms_form['fields'] as $ibs_webmcp_for_wpforms_field): ?>

										<?php if (!in_array($ibs_webmcp_for_wpforms_field['type'], $ibs_webmcp_for_wpforms_supported_fields, true)) {
											continue;
										} ?>

										<div class="ibs_webmcp_for_wpforms_field">
											<?php echo esc_html($ibs_webmcp_for_wpforms_field['type']); ?>
										</div>

									<?php endforeach; ?>

								</div>

							</div>

						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

		<div class="ibs_webmcp_for_wpforms_endpoint_card">

			<h3>Endpoint URLs</h3>

			<p class="ibs_webmcp_for_wpforms_endpoint_desc">
				Share these with your AI agent configuration.
			</p>

			<div class="ibs_webmcp_for_wpforms_endpoint_row">
				<span class="method get">GET</span>

				<code>
			<?php echo esc_url(
				rest_url(
					IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE . '/tools'
				)
			); ?>
		</code>
			</div>

			<div class="ibs_webmcp_for_wpforms_endpoint_row">
				<span class="method get">GET</span>

				<code>
			<?php echo esc_html(
				rest_url(
					IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE . '/tools/{tool_name}'
				)
			); ?>
		</code>
			</div>

			<div class="ibs_webmcp_for_wpforms_endpoint_row">
				<span class="method post">POST</span>
				<code>
			<?php echo esc_html(
				rest_url(
					IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE . '/tools/{tool_name}/run'
				)
			); ?>
		</code>
			</div>
		</div>
	</div>
</div>