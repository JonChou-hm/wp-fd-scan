<?php
if (! defined('ABSPATH')) {
    exit;
}
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.7
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/admin/partials
 */

$ibs_webmcp_for_ninja_forms = $this->get_ninja_forms();
$ibs_webmcp_for_ninja_forms_enabled_forms = get_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS, array());
$ibs_webmcp_for_ninja_forms_valid_enabled_forms = array();

foreach ($ibs_webmcp_for_ninja_forms_enabled_forms as $ibs_webmcp_for_ninja_forms_enabled_form_id) {

    $ibs_webmcp_for_ninja_forms_form = Ninja_Forms()->form($ibs_webmcp_for_ninja_forms_enabled_form_id)->get();

    $ibs_webmcp_for_ninja_forms_ai_check = IBS_Webmcp_For_Ninja_Forms_AI_Form_Service::evaluate($ibs_webmcp_for_ninja_forms_form);

    if ($ibs_webmcp_for_ninja_forms_ai_check['allowed']) {
        $ibs_webmcp_for_ninja_forms_valid_enabled_forms[] = $ibs_webmcp_for_ninja_forms_enabled_form_id;
    }
}
if ($ibs_webmcp_for_ninja_forms_valid_enabled_forms !== $ibs_webmcp_for_ninja_forms_enabled_forms) {

    update_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS, $ibs_webmcp_for_ninja_forms_valid_enabled_forms);
    $ibs_webmcp_for_ninja_forms_enabled_forms = $ibs_webmcp_for_ninja_forms_valid_enabled_forms;
}
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->
 <div class="wrap <?php echo esc_attr(IBS_WEBMCP_FOR_NINJA_FORMS_PREFIX); ?>_outer">
	<h1 class="webmcpfy_gatewaynotshow"></h1>
	<div class="header">
		<div class="header_in">
			<div class="logo">
				<img src="<?php echo esc_url(IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_URL . 'admin/images/ibs-webmcp-for-ninja-forms-logo.png');?>" alt="<?php echo esc_attr(IBS_WEBMCP_FOR_NINJA_FORMS_SLUG); ?>-logo">
			</div>
			<div class="header_con">
				<h1><?php echo esc_html(IBS_WEBMCP_FOR_NINJA_FORMS_NAME); ?></h1>
				<p>AI agent bridge for <?php echo esc_html(IBS_WEBMCP_FOR_NINJA_FORMS_PARENT_PLUGIN);?></p>
			</div>
		</div>
	</div>
    <?php
        $ibs_webmcp_for_ninja_forms_forms_count = count($ibs_webmcp_for_ninja_forms_enabled_forms);
if ($ibs_webmcp_for_ninja_forms_forms_count == 0) :
    ?>
	<div class="ibs_webmcp_for_ninja_forms_noforms">
		 <h3>
			No forms are exposed to AI yet.
		</h3>
        <p style="margin-bottom: 10px;">
			Follow these steps to register your first WebMCP tool:
		</p>
		<ol>
			<li>
				Scroll down to the <strong>"Expose Forms to WebMCP"</strong> section.
			</li>
			<li>
				Review the list of available forms.
			</li>
			<li>
				Check the <strong>Expose To AI (WebMCP)</strong> box for each form you want to make available.
			</li>
			<li>
				Click <strong>Save Settings</strong>.
			</li>
			<li>
				Exposed forms will be automatically discoverable and can be submitted by connected AI agents via WebMCP.
			</li>	
		</ol>
	</div>
	<?php endif;?>
    <div class="ibs_webmcp_for_ninja_forms_wrapper">
		<!-- Start ibs_webmcp_for_ninja_forms_expose -->
		<div class="ibs_webmcp_for_ninja_forms_expose">
    		<h3>Expose <strong>Ninja Forms</strong> to <strong>WebMCP</strong></h3>
			<p>
				Enable WebMCP access for supported Ninja Forms. Forms containing unsupported required fields cannot be exposed to AI agents.
			</p>
    		<?php if (empty($ibs_webmcp_for_ninja_forms)) : ?>
			<div class="notice notice-warning inline">
				<p>No Ninja Forms found.</p>
			</div>
    		<?php else : ?>
				<?php settings_errors('ibs_webmcp_for_ninja_forms'); ?>
        	<form method="post">
            <?php wp_nonce_field(IBS_WEBMCP_FOR_NINJA_FORMS_NONCE_ACTION, 'ibs_webmcp_for_ninja_forms_nonce');?>
			<div class="tbl_outer">
				<table class="widefat striped">
					<thead>
						<tr>
							<th>Form Name</th>
							<th>Status</th>
							<th>Expose To AI (WebMCP)</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($ibs_webmcp_for_ninja_forms as $ibs_webmcp_for_ninja_forms_form) :
						    $ibs_webmcp_for_ninja_forms_form_id = $ibs_webmcp_for_ninja_forms_form->get_id();
						    $ibs_webmcp_for_ninja_forms_ai_check =
						        IBS_Webmcp_For_Ninja_Forms_AI_Form_Service::evaluate(
						            $ibs_webmcp_for_ninja_forms_form
						        );
						    $ibs_webmcp_for_ninja_forms_ai_supported =
						        $ibs_webmcp_for_ninja_forms_ai_check['allowed'];

						    $ibs_webmcp_for_ninja_forms_blocking_labels = array();

						    if (
						        ! empty(
						            $ibs_webmcp_for_ninja_forms_ai_check['blocking_fields']
						        )
						    ) {

						        $ibs_webmcp_for_ninja_forms_blocking_labels =
						            wp_list_pluck(
						                $ibs_webmcp_for_ninja_forms_ai_check['blocking_fields'],
						                'label'
						            );
						    }

						    ?>
	
							<tr>
								<td>
									<strong>
    <a href="<?php echo esc_url(admin_url('admin.php?page=ninja-forms&form_id=' . $ibs_webmcp_for_ninja_forms_form_id)); ?>" target="_blank">
        <?php echo esc_html($ibs_webmcp_for_ninja_forms_form->get_setting('title')); ?>
    </a>
</strong>
								</td>	
								<td>	
									<?php if ($ibs_webmcp_for_ninja_forms_ai_supported) : ?>	
										<span style="color:green;font-weight:600;">
											Supported
										</span>	
									<?php else : ?>	
										<span style="color:#d63638;font-weight:600;">
											Not Supported
										</span>	
									<?php endif; ?>	
								</td>	
								<td>	
									<input
										type="checkbox"
										name="enabled_forms[]"
										value="<?php echo esc_attr($ibs_webmcp_for_ninja_forms_form_id); ?>"
										<?php checked(
										    in_array(
										        $ibs_webmcp_for_ninja_forms_form_id,
										        $ibs_webmcp_for_ninja_forms_enabled_forms,
										        true
										    )
										); ?>
										<?php disabled(! $ibs_webmcp_for_ninja_forms_ai_supported); ?>
									>	
								</td>	
							</tr>
							<?php if (! $ibs_webmcp_for_ninja_forms_ai_supported) : ?>
							<tr>
								<td colspan="3">
	
									<div style="padding:10px;background:#fbeaea;border-left:4px solid #dc3232;">
										<p style="margin:0;color:#dc3232;font-weight:600;">
											<?php
										        printf(
										            'The form "%s" cannot be exposed to AI.',
										            esc_html(
										                $ibs_webmcp_for_ninja_forms_form->get_setting('title')
										            )
										        );
							    ?>
										</p>
	
										<p style="margin:4px 0 0; color:#666; line-height:1.5;">
											<?php
							                    echo sprintf(
							                        'This form contains unsupported required fields: %s. Only First Name, Last Name, Email, Phone, Single Line Text, and Paragraph Text fields can be marked as required for AI exposure. Remove the required flag from those fields to enable AI exposure.',
							                        esc_html(
							                            implode(
							                                ', ',
							                                $ibs_webmcp_for_ninja_forms_blocking_labels
							                            )
							                        )
							                    );

							    ?>
	
										</p>
									</div>
								</td>
							</tr>
								<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
            <p class="description">
                Changes will take effect after saving the settings.
            </p>

            <div class="expose_save_settings">

                <input
                    type="submit"
                    class="button button-primary"
                    value="Save Settings"
                >

            </div>

        </form>

    <?php endif; ?>

</div>
		<!-- End ibs_webmcp_for_ninja_forms_expose -->
		
		<div class="webmcpfy_wpform_rgt">
			<div class="ibs_webmcp_for_ninja_forms_registry">
				<div class="ibs_webmcp_for_ninja_forms_registry_hdr">
					<h2>
						Registry Status
					</h2>
					<?php
                    if (!empty($is_gateway_dashboard)) {

                        $refresh_action = 'ibs_webmcp_for_ninja_forms_refresh_gateway_cache';

                        $refresh_url = wp_nonce_url(
                            add_query_arg(
                                'action',
                                $refresh_action,
                                admin_url('admin-post.php')
                            ),
                            $refresh_action
                        );

                    } else {

                        // Preserve standalone dashboard refresh.
                        $refresh_url = wp_nonce_url(
                            admin_url(
                                'admin.php?page=' .
                                IBS_WEBMCP_FOR_NINJA_FORMS_SLUG .
                                '&refreshed=1'
                            ),
                            'ibs_webmcp_for_ninja_forms_refresh_cache'
                        );

                    } ?>

					<div class="ibs_webmcp_for_ninja_forms_refresh">
						<a
							href="<?php echo esc_url($refresh_url); ?>"
							class="button button-primary"
						>
							↻ Refresh
						</a>
					</div>
				</div>
				<div class="ibs_webmcp_for_ninja_forms_stats">
					<div class="ibs_webmcp_for_ninja_forms_lft ibs_webmcp_for_ninja_forms_sat_con">
						<div class="ibs_webmcp_for_ninja_forms_active_tools">
							<?php echo esc_html($ibs_webmcp_for_ninja_forms_forms_count);?>
						</div>
						<div class="webmcp_wpforms_rgrtools">
							Registered tools
						</div>
					</div>
					<div class="ibs_webmcp_for_ninja_forms_rgt ibs_webmcp_for_ninja_forms_sat_con">
						<div class="ibs_webmcp_for_ninja_forms_act">
							 <?php if (! empty($ibs_webmcp_for_ninja_forms_cache)) :?>
								<span class="active">Active</span>
							<?php else :?>
								<span  class="empty">Empty</span>
							<?php endif;?>
						</div>
						<div class="ibs_webmcp_for_ninja_forms_act_label">
							Cache
						</div>	
					</div>
				</div>



<div class="ibs_webmcp_for_ninja_forms_cache_details">
    <div class="ibs_webmcp_for_ninja_forms_cache_inner">
        <strong>Last Refresh:</strong>

        <?php if (! empty($ibs_webmcp_for_ninja_forms_last_refresh)) : ?>
            <?php
            echo esc_html(
                wp_date(
                    'd M Y, g:i A',
                    $ibs_webmcp_for_ninja_forms_last_refresh
                )
            );
            ?>
        <?php else : ?>
            Never
        <?php endif; ?>
    </div>

					<div class="ibs_webmcp_for_ninja_forms_cache_inner">
						<strong>Cache Expiry:</strong>

						<?php if (! empty($ibs_webmcp_for_ninja_forms_cache_expiry)) : ?>
							<span
								id="ibs-webmcp-for-ninja-forms-cache-expiry"
								data-expiry="<?php echo esc_attr($ibs_webmcp_for_ninja_forms_cache_expiry); ?>"
							>
								Loading...
							</span>
						<?php else : ?>
							<span>Expired</span>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<div class="ibs_webmcp_for_ninja_forms_registered_tools">
				<div class="ibs_webmcp_for_ninja_forms_reg_tools_hdr">
					<h2>
						Registered Tools
					</h2>
					<div class="webmcpfy_wpform_no_of_tools">
						<?php echo esc_html($ibs_webmcp_for_ninja_forms_forms_count);?>
					</div>
				</div>
				<?php if ($ibs_webmcp_for_ninja_forms_forms_count == 0) :?>
				<div class="ibs_webmcp_for_ninja_forms_notoolsyet">
					<p>No tools registered yet.</p>
					<p>Enable <em>Expose To WebMCP</em> from the "Expose Forms to WebMCP" section.</p>
					<p>Supported Fields: <strong>Name</strong>, <strong>Email</strong>, <strong>text</strong>, <strong>phone</strong> and <strong>Textarea</strong></p>
				</div>
				<?php endif;?>
				<?php $ibs_webmcp_for_ninja_forms = $this->get_ninja_forms();

$ibs_webmcp_for_ninja_forms_enabled_forms = get_option(
    IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS,
    array()
);

$ibs_webmcp_for_ninja_forms_enabled_forms = array_map('absint', (array) $ibs_webmcp_for_ninja_forms_enabled_forms);
?>
				<div class="ibs_webmcp_for_ninja_forms_list_out">

	<?php foreach ($ibs_webmcp_for_ninja_forms as $ibs_webmcp_for_ninja_forms_form) : ?>

		<?php
        $ibs_webmcp_for_ninja_forms_form_id = $this->get_ninja_form_id($ibs_webmcp_for_ninja_forms_form);

	    /*
	     * Remove this IF block if you want to show every Ninja Form.
	     * Keep it if you want to show only exposed/selected forms.
	     */
	    if (! in_array($ibs_webmcp_for_ninja_forms_form_id, $ibs_webmcp_for_ninja_forms_enabled_forms, true)) {
	        continue;
	    }

	    $ibs_webmcp_for_ninja_forms_tool_name      = $this->get_ninja_form_tool_name($ibs_webmcp_for_ninja_forms_form);
	    $ibs_webmcp_for_ninja_forms_fields         = $this->get_ninja_supported_form_fields($ibs_webmcp_for_ninja_forms_form);
	    $ibs_webmcp_for_ninja_forms_params_count   = $this->get_ninja_supported_fields_count($ibs_webmcp_for_ninja_forms_form);
	    $ibs_webmcp_for_ninja_forms_required_count = $this->get_ninja_required_fields_count($ibs_webmcp_for_ninja_forms_form);
	    ?>

		<div class="ibs_webmcp_for_ninja_forms_list">

			<div class="ibs_webmcp_for_ninja_forms_item">

				<div class="ibs_webmcp_for_ninja_forms_formName">
					<?php echo esc_html($ibs_webmcp_for_ninja_forms_tool_name); ?>
				</div>

				<div class="ibs_webmcp_for_ninja_forms_formId">
					<a
						href="<?php echo esc_url(admin_url('admin.php?page=ninja-forms&form_id=' . $ibs_webmcp_for_ninja_forms_form_id)); ?>"
						target="_blank"
						rel="noopener noreferrer"
					>
						#<?php echo esc_html($ibs_webmcp_for_ninja_forms_form_id); ?>
					</a>
				</div>

			</div>

			<div class="ibs_webmcp_for_ninja_forms_submitMsg">
				Submit the "<?php echo esc_html($ibs_webmcp_for_ninja_forms_tool_name); ?>" form.
			</div>

			<div class="ibs_webmcp_for_ninja_forms_meta">
				<div class="ibs_webmcp_for_ninja_forms_metaCount">
					<?php echo esc_html($ibs_webmcp_for_ninja_forms_params_count); ?> Params
				</div>
					<div class="ibs_webmcp_for_ninja_forms_requiredCount">
						<?php echo esc_html($ibs_webmcp_for_ninja_forms_required_count); ?> Required
					</div>
				<div class="ibs_webmcp_for_ninja_forms_fieldOut">
    <?php foreach ($ibs_webmcp_for_ninja_forms_fields as $ibs_webmcp_for_ninja_forms_field) : ?>

        <?php
	    $ibs_webmcp_for_ninja_forms_field_label = $this->get_ninja_field_label($ibs_webmcp_for_ninja_forms_field);
        $ibs_webmcp_for_ninja_forms_field_type  = $this->get_ninja_field_type($ibs_webmcp_for_ninja_forms_field);
        ?>

        <div class="ibs_webmcp_for_ninja_forms_field">
            <?php echo esc_html($ibs_webmcp_for_ninja_forms_field_label . ' (' . $ibs_webmcp_for_ninja_forms_field_type . ')'); ?>
        </div>

    <?php endforeach; ?>
</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>
	</div>
	</div>
		<div class="ibs_webmcp_for_ninja_forms_log">
			<h2>IBS WebMCP For Ninja Forms Log</h2>
			<p>
				Recent activity from the WebMCP endpoint and <strong>Ninja Forms</strong> submitter.
			</p>
			<?php

$ibs_webmcp_for_ninja_forms_log_content = IBS_WebMCP_For_Ninja_Forms_Logger::get_log_contents();

if (! empty($ibs_webmcp_for_ninja_forms_log_content)) {

    $ibs_webmcp_for_ninja_forms_separator = str_repeat('=', 60);

    $ibs_webmcp_for_ninja_forms_entries = explode($ibs_webmcp_for_ninja_forms_separator, $ibs_webmcp_for_ninja_forms_log_content);

    $ibs_webmcp_for_ninja_forms_entries = array_filter(
        array_map('trim', $ibs_webmcp_for_ninja_forms_entries)
    );

    $ibs_webmcp_for_ninja_forms_entries = array_reverse($ibs_webmcp_for_ninja_forms_entries);

    $ibs_webmcp_for_ninja_forms_log_content = '';

    foreach ($ibs_webmcp_for_ninja_forms_entries as $ibs_webmcp_for_ninja_forms_entry) {

        $ibs_webmcp_for_ninja_forms_lines = preg_split('/\R/', trim($ibs_webmcp_for_ninja_forms_entry));

        $ibs_webmcp_for_ninja_forms_response = array_pop($ibs_webmcp_for_ninja_forms_lines);

        $ibs_webmcp_for_ninja_forms_lines = array_reverse($ibs_webmcp_for_ninja_forms_lines);

        array_unshift($ibs_webmcp_for_ninja_forms_lines, $ibs_webmcp_for_ninja_forms_response);

        $ibs_webmcp_for_ninja_forms_log_content .= $ibs_webmcp_for_ninja_forms_separator . PHP_EOL;
        $ibs_webmcp_for_ninja_forms_log_content .= implode(PHP_EOL, $ibs_webmcp_for_ninja_forms_lines) . PHP_EOL;
    }
}

?>

<div class="ibs_webmcp_for_ninja_forms_log_viewer">

    <?php if (! empty($ibs_webmcp_for_ninja_forms_log_content)) : ?>

        <textarea readonly id="ninja_log_content"><?php echo esc_textarea(trim($ibs_webmcp_for_ninja_forms_log_content)); ?></textarea>

    <?php else : ?>

        <textarea readonly>Activity log is currently empty. Recent tool executions, validation events, and form submissions will be displayed here.</textarea>

    <?php endif; ?>

</div>
		</div>
		
		<div class="ibs_webmcp_for_ninja_forms_endpoint_card">

    <h3>Endpoint URLs</h3>

    <p class="ibs_webmcp_for_ninja_forms_endpoint_desc">
        Share these with your AI agent configuration.
    </p>

    <div class="ibs_webmcp_for_ninja_forms_endpoint_row">
        <span class="method get">GET</span>

        <code>
            <?php  echo esc_url(
                rest_url(
                    IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE . '/tools'
                )
            ) ?>
        </code>
    </div>

    <div class="ibs_webmcp_for_ninja_forms_endpoint_row">
        <span class="method get">GET</span>

        <code>
            <?php  echo esc_html(
                rest_url(
                    IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE . '/tools/{tool_name}'
                )
            ); ?>
        </code>
    </div>

    <div class="ibs_webmcp_for_ninja_forms_endpoint_row">
        <span class="method post">POST</span>
        <code>
            <?php echo esc_html(
                rest_url(
                    IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE . '/tools/{tool_name}/run'
                )
            ); ?>
        </code>
    </div>
</div>
	</div>
