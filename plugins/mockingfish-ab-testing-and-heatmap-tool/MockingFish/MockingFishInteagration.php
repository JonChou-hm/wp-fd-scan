<?php
/*
  Plugin name: MockingFish Integration
  Plugin URI: http://velsof.com
  Description: A simple plugin to add MockingFish script in header.
  Author: Velocity Software Solutions
  Author URI: http://velsof.com
  Version: 0.1
 */

// Call mockingfish_integration_menu function to load plugin menu in dashboard
add_action('admin_menu', 'mockingfish_integration_menu');
add_action('admin_init', 'mockingfish_integration_admin_init');

if (!function_exists("mockingfish_integration_admin_init")) {

	function mockingfish_integration_admin_init() {
		/* Register our stylesheet. */
		if ($_SERVER['QUERY_STRING'] == 'page=mockingfish-integration' || $_SERVER['QUERY_STRING'] == 'page=mockingfish-integration&settings-updated=true') {
			wp_enqueue_style('bootstrap', plugin_dir_url(__FILE__) . 'css/bootstrap/bootstrap.css');
			wp_enqueue_style('glyphicons_regular', plugin_dir_url(__FILE__) . 'css/theme/fonts/glyphicons/css/glyphicons_regular.css');
			wp_enqueue_style('font-awesome.min', plugin_dir_url(__FILE__) . 'css/theme/fonts/font-awesome/css/font-awesome.min.css');
			wp_enqueue_style('uniform.default', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/forms/pixelmatrix-uniform/css/uniform.default.css');
			wp_enqueue_style('bootstrap-select', plugin_dir_url(__FILE__) . 'css/bootstrap/extend/bootstrap-select/bootstrap-select.css');
			wp_enqueue_style('bootstrap-switch', plugin_dir_url(__FILE__) . 'css/bootstrap/extend/bootstrap-switch/static/stylesheets/bootstrap-switch.css');
			wp_enqueue_style('select2', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/forms/select2/select2.css');
			wp_enqueue_style('jquery.notyfy', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/notifications/notyfy/jquery.notyfy.css');
			wp_enqueue_style('default', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/notifications/notyfy/themes/default.css');
			wp_enqueue_style('jquery.gritter', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/notifications/Gritter/css/jquery.gritter.css');
			wp_enqueue_style('style-light', plugin_dir_url(__FILE__) . 'css/theme/style-light.css?1386063042');
			wp_enqueue_style('iThing', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/sliders/jQRangeSlider/css/iThing.css');
			wp_enqueue_style('jquery.miniColors', plugin_dir_url(__FILE__) . 'css/theme/scripts/plugins/color/jquery-miniColors/jquery.miniColors.css');
			wp_enqueue_style('mockingfish-integration', plugin_dir_url(__FILE__) . 'css/mockingfish-integration.css');
			wp_enqueue_script('jquery');
			wp_enqueue_script('less.min', plugin_dir_url(__FILE__) . 'javascript/theme/plugins/system/less.min.js');
			wp_enqueue_script('jquery.tinysort.min', plugin_dir_url(__FILE__) . 'javascript/tinysort/jquery.tinysort.min.js');
			wp_enqueue_script('jquery.autosize.min', plugin_dir_url(__FILE__) . 'javascript/jquery/jquery.autosize.min.js');
			wp_enqueue_script('jquery.uniform.min', plugin_dir_url(__FILE__) . 'javascript/uniform/jquery.uniform.min.js');
			wp_enqueue_script('codemirror', plugin_dir_url(__FILE__) . 'javascript/codemirror/codemirror.js');
			wp_enqueue_script('jquery.miniColors', plugin_dir_url(__FILE__) . 'javascript/codemirror/css.js');
			wp_enqueue_script('css', plugin_dir_url(__FILE__) . 'javascript/tooltip/tooltip.js');
			wp_enqueue_script('bootbox', plugin_dir_url(__FILE__) . 'javascript/bootbox.js');


			wp_enqueue_script('common', plugin_dir_url(__FILE__) . 'javascript/theme/demo/common.js?1386063042');
			wp_enqueue_script('bootstrap.min', plugin_dir_url(__FILE__) . 'javascript/bootstrap/bootstrap.min.js');
			wp_enqueue_script('bootstrap-select', plugin_dir_url(__FILE__) . 'javascript/bootstrap/extend/bootstrap-select/bootstrap-select.js');
			wp_enqueue_script('jquery.gritter.min', plugin_dir_url(__FILE__) . 'javascript/theme/plugins/notifications/Gritter/js/jquery.gritter.min.js');
			wp_enqueue_script('jquery.notyfy', plugin_dir_url(__FILE__) . 'javascript/theme/plugins/notifications/notyfy/jquery.notyfy.js');

			wp_enqueue_script('mockingfish-integration', plugin_dir_url(__FILE__) . 'javascript/mockingfish-integration.js', array('jquery'));
		}
	}

}
// Create WordPress admin menu
if (!function_exists("mockingfish_integration_menu")) {

	function mockingfish_integration_menu() {

		$page_title = 'WordPress MockingFish Integration';
		$menu_title = 'MockingFish Integration';
		$capability = 'manage_options';
		$menu_slug = 'mockingfish-integration';
		$function = 'mockingfish_integration_info_page';
		$icon_url = 'dashicons-media-code';
		$position = 4;

		add_menu_page($page_title, $menu_title, $capability, $menu_slug, $function, $icon_url, $position);

		// Call update_mockingfish_code function to update database
		add_action('admin_init', 'update_mockingfish_code');
	}

}

// Create function to register plugin settings in the database
if (!function_exists("update_mockingfish_code")) {

	function update_mockingfish_code() {
		register_setting('mockingfish-integration-settings', 'mockingfish_code');
	}

}

// Create mockingfish integration plugin
if (!function_exists("mockingfish_integration_info_page")) {

	function mockingfish_integration_info_page() {
		?>
		<!-- Main Container Fluid -->
		<div class="container-960 fluid menu-left">
		    <!-- Top navbar -->
		    <div class="navbar main hidden-print">
		        <!-- Brand & save buttons -->
		        <ul class="pull-left">
		            <li class="hidden-sm"><a href="" class="appbrand"><span>MockingFish Integration</span></a></li>
		        </ul>
				<div class="topbuttons">
					<a onClick="save();" class="btn btn-default"><span>Save</span></a>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<a onClick="location = 'index.php';" class="btn btn-default"><span>Cancel</span></a>
		            <span class="gritter-add-primary btn btn-default btn-block hidden">For notifications on saving</span>

		        </div>


		    </div>
		    <!-- Top navbar END -->

		    <!-- Sidebar menu & content wrapper -->
		    <div id="wrapper">
		        <!-- Sidebar Menu -->
		        <div id="menuVel" class="hidden-sm hidden-print">
		            <!-- Scrollable menu wrapper with Maximum height -->
		            <div class="slim-scroll" data-scroll-height="800px">
		                <!-- Regular Size Menu -->
		                <ul id="mi-tabs">
		                    <!-- Menu Regular Item -->
		                    <li class="glyphicons settings  active"><a href="#tab_general_settings" data-toggle="tab"><i></i><span>General Settings</span></a></li>
							<li class="glyphicons address_book"><a href="#contact_details" data-toggle="tab"><i></i><span>Contact Details</span></a></li>
		                    <li class="glyphicons anchor"><a href="http://www.mockingfish.com/support" target="_blank"><i></i><span>Get Support</span></a></li>
		                    <!-- // Menu Regular Items END -->
		                </ul>
		                <div class="clearfix"></div>
		                <div class="separator bottom"></div>
		                <!-- // Regular Size Menu END -->
		                <!-- // Menu Position Change END -->                      
		            </div>
		            <!-- // Scrollable Menu wrapper with Maximum Height END -->
		        </div>
		        <!-- // Sidebar Menu END -->

		        <!-- Content -->
		        <div id="content">
					<div class="alert alert-success" style="display:none;">
                <strong>Success! </strong>
                MockingFish script is embedded in head successfully. 
            </div>
		            <div class="box"> 
		                <!-- 960px -->
		                <div class="content tabs" style="padding:0 50px;">
		                    <form id ="mf_code" method="post" action="options.php">
		<?php settings_fields('mockingfish-integration-settings'); ?>
		<?php do_settings_sections('mockingfish-integration-settings'); ?>
		                        <div class="layout">                                    
		                            <div class="tab-content even-height">

		                                <!---------------------------------- General ---------------------------------->
		                                <div id="tab_general_settings" class="tab-pane active">
		                                    <h3 class="heading-mosaic">General Settings</h3>
		                                    <div class="block">
		                                        <table class="form">
		                                            <tr>
		                                                <td class="name no-border"><span class="control-label">MockingFish Code</span>                                                                
		                                                    <i class="icon-question-sign" data-toggle="tooltip"  data-placement="top" data-original-title="Enter your MockingFish code here."></i>
		                                                </td>
		                                                <td class="settings ">
															<textarea class="input-sm form-control col-md-12" name="mockingfish_code" rows="10" cols="70" /><?php echo get_option('mockingfish_code'); ?> </textarea>
		                                                </td>
		                                            </tr>
		                                            <tr>
		                                        </table>
		                                    </div>
		                                </div>
										<!---------------------------------- General ---------------------------------->
										<div id="contact_details" class="tab-pane">
		                                    <div class="block" style="padding-top: 5px;">
                                                            <table class="form" >
															<th colspan="3">Contact Details</th>
															<th colspan="2" class="pad-left">Application Details</th>
														<tbody>
															<tr>
																<td class="name al glyphicons globe"><i></i><span>Website</span>
			                                                <td class="bor-right">
																<span class="uniformjs">
																	<a href="http://www.velsof.com/" target="_blank">http://www.velsof.com/</a>
																</span>
															</td>
															<td class="empty">&nbsp;</td>
															<td class="name al glyphicons globe"><i></i><span>Website</span>
			                                                <td style='text-align: center'>
																<span class="uniformjs">
																	<a href='https://www.mockingfish.com/' target="_blank">https://www.mockingfish.com/</a>
																</span>
															</td>
															</tr>
															<tr class="odd">
															<td class="name al glyphicons address_book"><i></i><span>Address</span>
			                                                <td class="bor-right">
																<span class="uniformjs">
																	E23, Sector 63, Noida - 201 301, UP, India
																</span>
															</td>
															<td class="empty">&nbsp;</td>
															<td class="name al glyphicons link" style="text-align: left;"><i></i><span>Application URL</span>
			                                                <td style='text-align: center'>
																<span class="uniformjs">
																	<a href="https://app.mockingfish.com/" target="_blank">https://app.mockingfish.com/</a>
																</span>
															</td>
														</tr>
														<tr class="odd">
															<td class="name al glyphicons earphone"><i></i><span>Contact No.</span>
			                                                <td class="bor-right">
																<span class="uniformjs">
																	+91-120-4243310
																</span>
															</td>
															<td>&nbsp;</td>
														</tr>
														<tr class="odd">
															<td class="name al glyphicons fax" style="text-align: left;"><i></i><span>Fax</span></td>
																 <td class="bor-right"><span class="uniformjs">
																	565656565
																</span>
															</td>
															<td >&nbsp;</td>
														</tr>
													</tbody>
												</table>
                                                    </div>
		                                </div>

									</div>
								</div>
								<!-- layout-->
							</form>
						</div>
						<!-- content tabs--> 
					</div>
					<!-- box -->

					<div class="wait"><span></span></div>  

				</div>
			</div>
			<div class="clearfix"></div>
			<!-- // Sidebar menu & content wrapper END -->

		</div>
		<?php
	}

}

// Plugin logic for adding mockingfish code
if (!function_exists("mockingfish_code")) {

	function mockingfish_code() {
		echo get_option('mockingfish_code');
	}

}
// Apply the mockingfish_code function on our content  
add_action('wp_head', 'mockingfish_code');
?>