<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class='wrap'>
    <h2><?php echo esc_html( get_admin_page_title() ); ?></h2>

    <!-- Main Plugin Tabs -->
    <nav class="nav-tab-wrapper wpj-main-tabs" style="margin-bottom: 20px;">
        <a href="#" class="nav-tab nav-tab-active" data-tab="wpj-tab-settings">Settings</a>
        <a href="#" class="nav-tab" data-tab="wpj-tab-pro">&#10024; PRO Features</a>
    </nav>

<?php
	do_action( 'save_wpjsv_settings' );
?>
    <div id="wpj-tab-settings" class="wpj-tab-content">
    <div class="wpj-settings-container">
    	<div class="wpj-settings-left">
    		<!-- Device Tabs -->
    		<div class="device-tabs" style="margin-bottom: 20px;">
    			<button type="button" class="button device-tab active" data-device="desktop">
    				<span class="dashicons dashicons-desktop"></span> Desktop
    			</button>
    			<button type="button" class="button device-tab" data-device="tablet">
    				<span class="dashicons dashicons-tablet"></span> Tablet
    			</button>
    			<button type="button" class="button device-tab" data-device="mobile">
    				<span class="dashicons dashicons-smartphone"></span> Mobile
    			</button>
    		</div>
    		
    		<form method="post" >
    			<!-- Desktop Settings -->
    			<div class="device-settings" id="desktop-settings">
    				<h3><?php echo esc_html__( 'Desktop Settings', 'wpj-sticky-video'); ?></h3>
    				<table class="form-table">
    				    <tbody>
    				        <!-- Horizontal Position -->
    				        <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Horizontal Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $desktop_left = wpjsv_get_setting( 'desktop_left', '' );
                            $desktop_right = wpjsv_get_setting( 'desktop_right', '20px' );
                            $desktop_h_pos = empty($desktop_left) ? 'right' : 'left';
                            $desktop_h_value = empty($desktop_left) ? $desktop_right : $desktop_left;
                            
                            // Extract numeric value and unit
                            preg_match('/^([\d.]+)(.*)$/', $desktop_h_value, $matches);
                            $desktop_h_num = isset($matches[1]) ? $matches[1] : '20';
                            $desktop_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="desktop_h_position" value="left" <?php checked($desktop_h_pos, 'left'); ?> />
                            		<?php echo esc_html__('LEFT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="desktop_h_position" value="right" <?php checked($desktop_h_pos, 'right'); ?> />
                            		<?php echo esc_html__('RIGHT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="desktop_h_value" value="<?php echo esc_attr($desktop_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="desktop_h_unit" style="width: 70px;">
                            		<option value="px" <?php selected($desktop_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($desktop_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($desktop_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($desktop_h_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Vertical Position -->
                    <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Vertical Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $desktop_top = wpjsv_get_setting( 'desktop_top', '' );
                            $desktop_bottom = wpjsv_get_setting( 'desktop_bottom', '20px' );
                            $desktop_v_pos = empty($desktop_top) ? 'bottom' : 'top';
                            $desktop_v_value = empty($desktop_top) ? $desktop_bottom : $desktop_top;
                            $desktop_v_value = wpjsv_convert_vh_to_vw( $desktop_v_value );
                            
                            // Extract numeric value and unit
                            preg_match('/^([\d.]+)(.*)$/', $desktop_v_value, $matches);
                            $desktop_v_num = isset($matches[1]) ? $matches[1] : '20';
                            $desktop_v_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="desktop_v_position" value="top" <?php checked($desktop_v_pos, 'top'); ?> />
                            		<?php echo esc_html__('TOP', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="desktop_v_position" value="bottom" <?php checked($desktop_v_pos, 'bottom'); ?> />
                            		<?php echo esc_html__('BOTTOM', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="desktop_v_value" value="<?php echo esc_attr($desktop_v_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="desktop_v_unit" style="width: 70px;">
                            		<option value="px" <?php selected($desktop_v_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($desktop_v_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($desktop_v_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($desktop_v_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Video Width -->
                    <tr>
                        <th scope="row">
                        	<label for="desktop_width"><?php echo esc_html__( 'Video Width', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $desktop_width = wpjsv_get_setting( 'desktop_width', '384px' );
                            preg_match('/^([\d.]+)(.*)$/', $desktop_width, $matches);
                            $desktop_w_num = isset($matches[1]) ? $matches[1] : '384';
                            $desktop_w_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="desktop_width_value" value="<?php echo esc_attr($desktop_w_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="desktop_width_unit" style="width: 70px;">
                            		<option value="px" <?php selected($desktop_w_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($desktop_w_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($desktop_w_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($desktop_w_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Video Height -->
                    <tr>
                        <th scope="row">
                        	<label for="desktop_height"><?php echo esc_html__( 'Video Height', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $desktop_height = wpjsv_get_setting( 'desktop_height', '216px' );
                            preg_match('/^([\d.]+)(.*)$/', $desktop_height, $matches);
                            $desktop_h_num = isset($matches[1]) ? $matches[1] : '216';
                            $desktop_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="desktop_height_value" value="<?php echo esc_attr($desktop_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="0.1" />
                            	<select name="desktop_height_unit" style="width: 70px;">
                            		<option value="px" <?php selected($desktop_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($desktop_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($desktop_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($desktop_h_unit, 'vw'); ?>>vw</option>
                            		<option value="vh" <?php selected($desktop_h_unit, 'vh'); ?>>vh</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <tr>
                        <td colspan="2">
                            <button type="button" class="button reset-device-settings" data-device="desktop">
                                <?php echo esc_html__( 'Reset Desktop Settings', 'wpj-sticky-video'); ?>
                            </button>
                        </td>
                    </tr>
    				    </tbody>
    				</table>
    			</div>
    			
    			<!-- Tablet Settings -->
    			<div class="device-settings" id="tablet-settings" style="display:none;">
    				<h3><?php echo esc_html__( 'Tablet Settings', 'wpj-sticky-video'); ?></h3>
    				<table class="form-table">
    				    <tbody>
    				        <!-- Horizontal Position -->
    				        <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Horizontal Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $tablet_left = wpjsv_get_setting( 'tablet_left', '' );
                            $tablet_right = wpjsv_get_setting( 'tablet_right', '20px' );
                            $tablet_h_pos = empty($tablet_left) ? 'right' : 'left';
                            $tablet_h_value = empty($tablet_left) ? $tablet_right : $tablet_left;
                            
                            preg_match('/^([\d.]+)(.*)$/', $tablet_h_value, $matches);
                            $tablet_h_num = isset($matches[1]) ? $matches[1] : '20';
                            $tablet_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="tablet_h_position" value="left" <?php checked($tablet_h_pos, 'left'); ?> />
                            		<?php echo esc_html__('LEFT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="tablet_h_position" value="right" <?php checked($tablet_h_pos, 'right'); ?> />
                            		<?php echo esc_html__('RIGHT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="tablet_h_value" value="<?php echo esc_attr($tablet_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="tablet_h_unit" style="width: 70px;">
                            		<option value="px" <?php selected($tablet_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($tablet_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($tablet_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($tablet_h_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Vertical Position -->
                    <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Vertical Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $tablet_top = wpjsv_get_setting( 'tablet_top', '' );
                            $tablet_bottom = wpjsv_get_setting( 'tablet_bottom', '20px' );
                            $tablet_v_pos = empty($tablet_top) ? 'bottom' : 'top';
                            $tablet_v_value = empty($tablet_top) ? $tablet_bottom : $tablet_top;
                            $tablet_v_value = wpjsv_convert_vh_to_vw( $tablet_v_value );
                            
                            preg_match('/^([\d.]+)(.*)$/', $tablet_v_value, $matches);
                            $tablet_v_num = isset($matches[1]) ? $matches[1] : '20';
                            $tablet_v_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="tablet_v_position" value="top" <?php checked($tablet_v_pos, 'top'); ?> />
                            		<?php echo esc_html__('TOP', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="tablet_v_position" value="bottom" <?php checked($tablet_v_pos, 'bottom'); ?> />
                            		<?php echo esc_html__('BOTTOM', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="tablet_v_value" value="<?php echo esc_attr($tablet_v_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="tablet_v_unit" style="width: 70px;">
                            		<option value="px" <?php selected($tablet_v_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($tablet_v_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($tablet_v_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($tablet_v_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Video Width -->
                    <tr>
                        <th scope="row">
                        	<label for="tablet_width"><?php echo esc_html__( 'Video Width', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $tablet_width = wpjsv_get_setting( 'tablet_width', '320px' );
                            preg_match('/^([\d.]+)(.*)$/', $tablet_width, $matches);
                            $tablet_w_num = isset($matches[1]) ? $matches[1] : '300';
                            $tablet_w_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="tablet_width_value" value="<?php echo esc_attr($tablet_w_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="tablet_width_unit" style="width: 70px;">
                            		<option value="px" <?php selected($tablet_w_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($tablet_w_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($tablet_w_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($tablet_w_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Video Height -->
                    <tr>
                        <th scope="row">
                        	<label for="tablet_height"><?php echo esc_html__( 'Video Height', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $tablet_height = wpjsv_get_setting( 'tablet_height', '180px' );
                            preg_match('/^([\d.]+)(.*)$/', $tablet_height, $matches);
                            $tablet_h_num = isset($matches[1]) ? $matches[1] : '150';
                            $tablet_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="tablet_height_value" value="<?php echo esc_attr($tablet_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="0.1" />
                            	<select name="tablet_height_unit" style="width: 70px;">
                            		<option value="px" <?php selected($tablet_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($tablet_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($tablet_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($tablet_h_unit, 'vw'); ?>>vw</option>
                            		<option value="vh" <?php selected($tablet_h_unit, 'vh'); ?>>vh</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <tr>
                        <td colspan="2">
                            <button type="button" class="button reset-device-settings" data-device="tablet">
                                <?php echo esc_html__( 'Reset Tablet Settings', 'wpj-sticky-video'); ?>
                            </button>
                        </td>
                    </tr>
    				    </tbody>
    				</table>
    			</div>
    			
    			<!-- Mobile Settings -->
    			<div class="device-settings" id="mobile-settings" style="display:none;">
    				<h3><?php echo esc_html__( 'Mobile Settings', 'wpj-sticky-video'); ?></h3>
    				<table class="form-table">
    				    <tbody>
    				        <!-- Horizontal Position -->
    				        <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Horizontal Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $mobile_left = wpjsv_get_setting( 'mobile_left', '' );
                            $mobile_right = wpjsv_get_setting( 'mobile_right', '5px' );
                            $mobile_h_pos = empty($mobile_left) ? 'right' : 'left';
                            $mobile_h_value = empty($mobile_left) ? $mobile_right : $mobile_left;
                            
                            preg_match('/^([\d.]+)(.*)$/', $mobile_h_value, $matches);
                            $mobile_h_num = isset($matches[1]) ? $matches[1] : '10';
                            $mobile_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="mobile_h_position" value="left" <?php checked($mobile_h_pos, 'left'); ?> />
                            		<?php echo esc_html__('LEFT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="mobile_h_position" value="right" <?php checked($mobile_h_pos, 'right'); ?> />
                            		<?php echo esc_html__('RIGHT', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="mobile_h_value" value="<?php echo esc_attr($mobile_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="mobile_h_unit" style="width: 70px;">
                            		<option value="px" <?php selected($mobile_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($mobile_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($mobile_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($mobile_h_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Vertical Position -->
                    <tr>
                        <th scope="row">
                        	<label><?php echo esc_html__( 'Vertical Position', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $mobile_top = wpjsv_get_setting( 'mobile_top', '' );
                            $mobile_bottom = wpjsv_get_setting( 'mobile_bottom', '5px' );
                            $mobile_v_pos = empty($mobile_top) ? 'bottom' : 'top';
                            $mobile_v_value = empty($mobile_top) ? $mobile_bottom : $mobile_top;
                            $mobile_v_value = wpjsv_convert_vh_to_vw( $mobile_v_value );
                            
                            preg_match('/^([\d.]+)(.*)$/', $mobile_v_value, $matches);
                            $mobile_v_num = isset($matches[1]) ? $matches[1] : '10';
                            $mobile_v_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<label style="margin: 0;">
                            		<input type="radio" name="mobile_v_position" value="top" <?php checked($mobile_v_pos, 'top'); ?> />
                            		<?php echo esc_html__('TOP', 'wpj-sticky-video'); ?>
                            	</label>
                            	<label style="margin: 0;">
                            		<input type="radio" name="mobile_v_position" value="bottom" <?php checked($mobile_v_pos, 'bottom'); ?> />
                            		<?php echo esc_html__('BOTTOM', 'wpj-sticky-video'); ?>
                            	</label>
                            	<input type="number" name="mobile_v_value" value="<?php echo esc_attr($mobile_v_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="mobile_v_unit" style="width: 70px;">
                            		<option value="px" <?php selected($mobile_v_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($mobile_v_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($mobile_v_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($mobile_v_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- Video Width -->
                    <tr>
                        <th scope="row">
                        	<label for="mobile_width"><?php echo esc_html__( 'Video Width', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $mobile_width = wpjsv_get_setting( 'mobile_width', '208px' );
                            preg_match('/^([\d.]+)(.*)$/', $mobile_width, $matches);
                            $mobile_w_num = isset($matches[1]) ? $matches[1] : '250';
                            $mobile_w_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="mobile_width_value" value="<?php echo esc_attr($mobile_w_num); ?>" 
                            	       style="width: 80px;" min="0" step="1" />
                            	<select name="mobile_width_unit" style="width: 70px;">
                            		<option value="px" <?php selected($mobile_w_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($mobile_w_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($mobile_w_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($mobile_w_unit, 'vw'); ?>>vw</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    <!-- Video Height -->
                    <tr>
                        <th scope="row">
                        	<label for="mobile_height"><?php echo esc_html__( 'Video Height', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $mobile_height = wpjsv_get_setting( 'mobile_height', '117px' );
                            preg_match('/^([\d.]+)(.*)$/', $mobile_height, $matches);
                            $mobile_h_num = isset($matches[1]) ? $matches[1] : '140';
                            $mobile_h_unit = isset($matches[2]) && !empty($matches[2]) ? $matches[2] : 'px';
                            ?>
                            <div style="display: flex; align-items: center; gap: 10px;">
                            	<input type="number" name="mobile_height_value" value="<?php echo esc_attr($mobile_h_num); ?>" 
                            	       style="width: 80px;" min="0" step="0.1" />
                            	<select name="mobile_height_unit" style="width: 70px;">
                            		<option value="px" <?php selected($mobile_h_unit, 'px'); ?>>px</option>
                            		<option value="%" <?php selected($mobile_h_unit, '%'); ?>>%</option>
                            		<option value="em" <?php selected($mobile_h_unit, 'em'); ?>>em</option>
                            		<option value="vw" <?php selected($mobile_h_unit, 'vw'); ?>>vw</option>
                            		<option value="vh" <?php selected($mobile_h_unit, 'vh'); ?>>vh</option>
                            	</select>
                            </div>
                        </td>
                    </tr>
                    
                    <tr>
                        <td colspan="2">
                            <button type="button" class="button reset-device-settings" data-device="mobile">
                                <?php echo esc_html__( 'Reset Mobile Settings', 'wpj-sticky-video'); ?>
                            </button>
                        </td>
                    </tr>
    				    </tbody>
    				</table>
    			</div>
    			
    		<!-- Auto Stick & Auto Play Settings -->
    		<table class="form-table" style="margin-top: 20px;">
    		    <tbody>
    		        <tr>
    		            <th scope="row">
    		                <label for="wpjsv_auto_stick"><?php echo esc_html__( 'Auto Stick', 'wpj-sticky-video'); ?></label>
    		            </th>
    		            <td>
    		                <?php $auto_stick = wpjsv_get_setting( 'auto_stick', '0' ); ?>
    		                <label for="wpjsv_auto_stick"><input type="checkbox" id="wpjsv_auto_stick" name="wpjsv_auto_stick" value="1" <?php checked( '1', $auto_stick ); ?> /> <?php echo esc_html__( 'Videos auto-stick to position on page load (no scroll required).', 'wpj-sticky-video'); ?></label>
    		            </td>
    		        </tr>
    		        <tr id="wpjsv-auto-play-row">
    		            <th scope="row">
    		                <label for="wpjsv_auto_play"><?php echo esc_html__( 'Auto Play', 'wpj-sticky-video'); ?></label>
    		            </th>
    		            <td>
    		                <?php $auto_play = wpjsv_get_setting( 'auto_play', '0' ); ?>
    		                <label for="wpjsv_auto_play"><input type="checkbox" id="wpjsv_auto_play" name="wpjsv_auto_play" value="1" <?php checked( '1', $auto_play ); ?> /> <?php echo esc_html__( 'Videos auto-play on page load. Muted autoplay for browser compatibility.', 'wpj-sticky-video'); ?></label>
    		
    		            </td>
    		        </tr>
    		    </tbody>
    		</table>
    		
    			<!-- Generate CSS Option -->
    			<table class="form-table" style="margin-top: 20px;">
    			    <tbody>
            <tr>
                <th scope="row">
                        <label for="wpjsv_load_plugin_css"><?php echo esc_html__( 'Load Plugin CSS', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                        $value = wpjsv_get_css_enabled();
                    ?>
                    <label for="wpjsv_load_plugin_css"><input type="checkbox" id="wpjsv_load_plugin_css" name="wpjsv_load_plugin_css" value="1" <?php echo checked( 1, $value, false ); ?>/> <?php echo esc_html__( 'Uncheck and manually add plugin CSS to your theme, reduces 1 asset call &mdash; DEVELOPERS ONLY.', 'wpj-sticky-video'); ?></label>
                        
                        <!-- Combined CSS Preview (shown only when unchecked) -->
                        <div id="combined-css-preview" style="display: <?php echo ($value == '1') ? 'none' : 'block'; ?>; margin-top: 15px;">
                        	<p class="description" style="color: #d63638; font-weight: bold;">
                        		⚠️ <?php echo esc_html__('Important: Copy all CSS below to your theme\'s style.css file.', 'wpj-sticky-video'); ?>
                        	</p>
                        	<div id="css-code-block" style="background: #f5f5f5; padding: 15px; border-radius: 4px; border: 1px solid #ddd; max-height: 500px; overflow-y: auto;">
                        		<pre style="margin: 0; white-space: pre-wrap; font-family: 'Courier New', monospace; font-size: 12px;"><?php
                        		// Generate complete CSS including base styles
                        		echo "/* ===== Sticky Video Plugin - Complete CSS ===== */\n\n";
                        		
                        		echo "/* Base Animations */\n";
                        		echo "@keyframes fade-in-up {\n";
                        		echo "  0% {\n";
                        		echo "    opacity: 0;\n";
                        		echo "  }\n";
                        		echo "  100% {\n";
                        		echo "    transform: translateY(0);\n";
                        		echo "    opacity: 1;\n";
                        		echo "  }\n";
                        		echo "}\n\n";
                        		
                       		echo "/* Video Wrap Container - maintains proper height */\n";
                       		echo ".video-wrap {\n";
                       		echo "  position: relative;\n";
                       		echo "  display: block !important;\n";
                       		echo "  visibility: visible !important;\n";
                       		echo "  opacity: 1 !important;\n";
                       		echo "  width: 100%;\n";
                       		echo "  height: auto;\n";
                       		echo "  min-height: inherit;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Normal video state (non-sticky) - ensure proper display */\n";
                       		echo ".video-wrap .video:not(.stuck) {\n";
                       		echo "  position: relative !important;\n";
                       		echo "  display: block !important;\n";
                       		echo "  visibility: visible !important;\n";
                       		echo "  opacity: 1 !important;\n";
                       		echo "  width: 100%;\n";
                       		echo "  height: auto;\n";
                       		echo "  line-height: 0;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Ensure iframe displays properly in normal state */\n";
                       		echo ".video-wrap .video:not(.stuck) iframe {\n";
                       		echo "  position: relative !important;\n";
                       		echo "  display: block !important;\n";
                       		echo "  visibility: visible !important;\n";
                       		echo "  opacity: 1 !important;\n";
                       		echo "  width: 100%;\n";
                       		echo "  height: auto;\n";
                       		echo "  aspect-ratio: 16 / 9;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Fix WordPress responsive embed padding issue - prevents 75% padding-top */\n";
                       		echo ".wp-embed-responsive .wp-embed-aspect-4-3 .wp-block-embed__wrapper:before,\n";
                       		echo ".wp-embed-responsive .wp-embed-aspect-16-9 .wp-block-embed__wrapper:before,\n";
                       		echo ".wp-embed-responsive .wp-embed-aspect-21-9 .wp-block-embed__wrapper:before {\n";
                       		echo "  padding-top: 0 !important;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Fix WordPress responsive embed iframe height - allow natural height */\n";
                       		echo ".wp-embed-responsive .wp-has-aspect-ratio iframe {\n";
                       		echo "  height: revert-layer !important;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Only remove WordPress responsive embed padding when video is stuck */\n";
                       		echo ".video.stuck:before,\n";
                       		echo ".video.stuck:after {\n";
                       		echo "  display: none !important;\n";
                       		echo "  content: none !important;\n";
                       		echo "  padding-top: 0 !important;\n";
                       		echo "}\n\n";
                       		
                       		echo "/* Base Sticky Video Styles - only when stuck */\n";
                       		echo "body .video-wrap .video.stuck iframe {\n";
                       		echo "  max-width: 100% !important;\n";
                       		echo "  max-height: 100% !important;\n";
                       		echo "}\n\n";
                        		
                        		echo "body .video-wrap .video.stuck,\n";
                        		echo "body .ast-oembed-container .video.stuck,\n";
                        		echo ".video.stuck {\n";
                        		echo "  position: fixed !important;\n";
                        		echo "  transform: translateY(0) !important;\n";
                        		echo "  animation: fade-in-up 0.25s ease forwards !important;\n";
                        		echo "  z-index: 999999 !important;\n";
                        		echo "  opacity: 1 !important;\n";
                        		echo "  display: block !important;\n";
                        		echo "  visibility: visible !important;\n";
                        		echo "}\n\n";
                        		
                        		echo "/* Iframe Inside Stuck Video */\n";
                        		echo "body .video-wrap .video.stuck iframe,\n";
                        		echo "body .ast-oembed-container .video.stuck iframe {\n";
                        		echo "  position: relative !important;\n";
                        		echo "  top: 0 !important;\n";
                        		echo "  left: 0 !important;\n";
                        		echo "  width: 100% !important;\n";
                        		echo "  height: 100% !important;\n";
                        		echo "}\n\n";
                        		
                        		echo "/* Top Bar - Facebook Style */\n";
                        		echo ".video.stuck .wpj-video-top-bar {\n";
                        		echo "  position: absolute !important;\n";
                        		echo "  top: 0 !important;\n";
                        		echo "  left: 0 !important;\n";
                        		echo "  right: 0 !important;\n";
                        		echo "  height: 40px !important;\n";
                        		echo "  display: flex !important;\n";
                        		echo "  align-items: center !important;\n";
                        		echo "  justify-content: space-between !important;\n";
                        		echo "  padding: 0 10px !important;\n";
                        		echo "  z-index: 1000001 !important;\n";
                        		echo "  border-radius: 4px 4px 0 0 !important;\n";
                        		echo "}\n\n";
                        		
                        		
                        		echo "/* Close Button in Top Bar */\n";
                        		echo ".video.stuck .wpj-close-btn {\n";
                        		echo "  position: relative !important;\n";
                        		echo "  width: 28px !important;\n";
                        		echo "  height: 28px !important;\n";
                        		echo "  background: rgba(255, 255, 255, 0.2) !important;\n";
                        		echo "  border: none !important;\n";
                        		echo "  border-radius: 4px !important;\n";
                        		echo "  cursor: pointer !important;\n";
                        		echo "  z-index: 1000002 !important;\n";
                        		echo "  display: flex !important;\n";
                        		echo "  align-items: center !important;\n";
                        		echo "  justify-content: center !important;\n";
                        		echo "  transition: all 0.2s ease !important;\n";
                        		echo "  flex-shrink: 0 !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video.stuck .wpj-close-btn::before,\n";
                        		echo ".video.stuck .wpj-close-btn::after {\n";
                        		echo "  content: '' !important;\n";
                        		echo "  position: absolute !important;\n";
                        		echo "  width: 12px !important;\n";
                        		echo "  height: 2px !important;\n";
                        		echo "  background: white !important;\n";
                        		echo "  border-radius: 1px !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video.stuck .wpj-close-btn::before {\n";
                        		echo "  transform: rotate(45deg) !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video.stuck .wpj-close-btn::after {\n";
                        		echo "  transform: rotate(-45deg) !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video.stuck .wpj-close-btn:hover {\n";
                        		echo "  background: rgba(255, 255, 255, 0.3) !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video:not(.stuck) .wpj-close-btn {\n";
                        		echo "  display: none !important;\n";
                        		echo "}\n\n";
                        		
                        		echo ".video:not(.stuck) .wpj-video-top-bar {\n";
                        		echo "  display: none !important;\n";
                        		echo "}\n\n";
                        		
                        		echo "/* Mobile adjustments for top bar */\n";
                        		echo "@media (max-width: 768px) {\n";
                        		echo "  .video.stuck .wpj-video-top-bar {\n";
                        		echo "    height: 35px !important;\n";
                        		echo "    padding: 0 8px !important;\n";
                        		echo "  }\n";
                        		echo "  .video.stuck .wpj-close-btn {\n";
                        		echo "    width: 26px !important;\n";
                        		echo "    height: 26px !important;\n";
                        		echo "  }\n";
                        		echo "}\n\n";
                        		
                        		echo "/* ===== Device-Specific Position & Size ===== */\n\n";
                        		
                        		// Desktop CSS
                        		echo "/* Desktop (>1024px) */\n";
                        		echo "@media (min-width: 1025px) {\n";
                        		echo "  .video.stuck {\n";
                        		$d_left   = wpjsv_esc_css_length_value( wpjsv_get_setting( 'desktop_left', '' ) );
                        		$d_right  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'desktop_right', '20px' ) );
                        		$d_top    = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'desktop_top', '' ) ) );
                        		$d_bottom = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'desktop_bottom', '20px' ) ) );
                        		$d_width  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'desktop_width', '384px' ) );
                        		$d_height = wpjsv_esc_css_length_value( wpjsv_get_setting( 'desktop_height', '216px' ) );
                        		if ( '' === $d_right ) {
                        			$d_right = '20px';
                        		}
                        		if ( '' === $d_bottom ) {
                        			$d_bottom = '20px';
                        		}
                        		if ( '' === $d_width ) {
                        			$d_width = '384px';
                        		}
                        		if ( '' === $d_height ) {
                        			$d_height = '216px';
                        		}
                        		if ( '' !== $d_left ) {
                        			echo esc_html( "    left: {$d_left};\n    right: auto;\n" );
                        		} else {
                        			echo esc_html( "    right: {$d_right};\n    left: auto;\n" );
                        		}
                        		if ( '' !== $d_top ) {
                        			echo esc_html( "    top: {$d_top};\n    bottom: auto;\n" );
                        		} else {
                        			echo esc_html( "    bottom: {$d_bottom};\n    top: auto;\n" );
                        		}
                        		echo esc_html( "    width: {$d_width};\n" );
                        		echo esc_html( "    height: {$d_height};\n" );
                        		echo "  }\n}\n\n";
                        		
                        		// Tablet CSS
                        		echo "/* Tablet (769px - 1024px) */\n";
                        		echo "@media (min-width: 769px) and (max-width: 1024px) {\n";
                        		echo "  .video.stuck {\n";
                        		$t_left   = wpjsv_esc_css_length_value( wpjsv_get_setting( 'tablet_left', '' ) );
                        		$t_right  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'tablet_right', '20px' ) );
                        		$t_top    = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'tablet_top', '' ) ) );
                        		$t_bottom = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'tablet_bottom', '20px' ) ) );
                        		$t_width  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'tablet_width', '320px' ) );
                        		$t_height = wpjsv_esc_css_length_value( wpjsv_get_setting( 'tablet_height', '180px' ) );
                        		if ( '' === $t_right ) {
                        			$t_right = '20px';
                        		}
                        		if ( '' === $t_bottom ) {
                        			$t_bottom = '20px';
                        		}
                        		if ( '' === $t_width ) {
                        			$t_width = '320px';
                        		}
                        		if ( '' === $t_height ) {
                        			$t_height = '180px';
                        		}
                        		if ( '' !== $t_left ) {
                        			echo esc_html( "    left: {$t_left};\n    right: auto;\n" );
                        		} else {
                        			echo esc_html( "    right: {$t_right};\n    left: auto;\n" );
                        		}
                        		if ( '' !== $t_top ) {
                        			echo esc_html( "    top: {$t_top};\n    bottom: auto;\n" );
                        		} else {
                        			echo esc_html( "    bottom: {$t_bottom};\n    top: auto;\n" );
                        		}
                        		echo esc_html( "    width: {$t_width};\n" );
                        		echo esc_html( "    height: {$t_height};\n" );
                        		echo "  }\n}\n\n";
                        		
                        		// Mobile CSS
                        		echo "/* Mobile (≤768px) */\n";
                        		echo "@media (max-width: 768px) {\n";
                        		echo "  .video.stuck {\n";
                        		$m_left   = wpjsv_esc_css_length_value( wpjsv_get_setting( 'mobile_left', '' ) );
                        		$m_right  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'mobile_right', '5px' ) );
                        		$m_top    = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'mobile_top', '' ) ) );
                        		$m_bottom = wpjsv_esc_css_length_value( wpjsv_convert_vh_to_vw( wpjsv_get_setting( 'mobile_bottom', '5px' ) ) );
                        		$m_width  = wpjsv_esc_css_length_value( wpjsv_get_setting( 'mobile_width', '208px' ) );
                        		$m_height = wpjsv_esc_css_length_value( wpjsv_get_setting( 'mobile_height', '117px' ) );
                        		if ( '' === $m_right ) {
                        			$m_right = '5px';
                        		}
                        		if ( '' === $m_bottom ) {
                        			$m_bottom = '5px';
                        		}
                        		if ( '' === $m_width ) {
                        			$m_width = '208px';
                        		}
                        		if ( '' === $m_height ) {
                        			$m_height = '117px';
                        		}
                        		if ( '' !== $m_left ) {
                        			echo esc_html( "    left: {$m_left};\n    right: auto;\n" );
                        		} else {
                        			echo esc_html( "    right: {$m_right};\n    left: auto;\n" );
                        		}
                        		if ( '' !== $m_top ) {
                        			echo esc_html( "    top: {$m_top};\n    bottom: auto;\n" );
                        		} else {
                        			echo esc_html( "    bottom: {$m_bottom};\n    top: auto;\n" );
                        		}
                        		echo esc_html( "    width: {$m_width};\n" );
                        		echo esc_html( "    height: {$m_height};\n" );
                        		echo "  }\n}\n\n";
                        		
                        		echo "/* ===== End of Sticky Video CSS ===== */";
                        		?></pre>
                        	</div>
                        	<button type="button" class="button button-primary" id="copy-css-btn" style="margin-top: 10px;">
                        		📋 <?php echo esc_html__('Copy All CSS to Clipboard', 'wpj-sticky-video'); ?>
                        	</button>
                        </div>
                </td>
            </tr>
    			    </tbody>
    			</table>

    		<?php
    			wp_nonce_field( 'wpjsv_save_settings', 'wpjsv_settings_nonce' );
    		?>
    		<p class="submit" style="margin:0; padding-bottom:0;">
    			<input type="submit" name="submit" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'wpj-sticky-video'); ?>">
    		</p>
    		</form>
    	</div>
    	
    	<!-- Live Preview Section -->
        <div class="wpj-settings-right">
            <h3><?php echo esc_html__('Live Preview', 'wpj-sticky-video'); ?></h3>
            <p class="description"><?php echo esc_html__('This shows how your sticky video will appear based on current settings.', 'wpj-sticky-video'); ?></p>
            <div id="live-preview-container" class="preview-container-desktop" style="background: #f5f5f5; border: 2px solid #ddd; border-radius: 4px; padding: 20px; height: 600px; position: relative; overflow: hidden;">
            	<div class="preview-device-info" style="text-align: center; margin-bottom: 15px; font-weight: bold; color: #0073aa; font-size: 13px;">
            		<span id="preview-device-name">Desktop Preview</span>
            	</div>
            	<!-- Background canvas area -->
            	<div id="preview-canvas" style="width: 100%; height: calc(100% - 40px); background: linear-gradient(135deg, #e8e8e8 0%, #f0f0f0 100%); position: relative; border: 2px dashed #999; border-radius: 4px; box-shadow: inset 0 1px 3px rgba(0,0,0,0.1); overflow: hidden;">
            		<!-- Sticky video preview -->
            		<div id="preview-video" style="position: absolute; background: linear-gradient(135deg, #1a1a1a 0%, #333 100%); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 12px; box-shadow: 0 3px 10px rgba(0,0,0,0.4); border-radius: 4px; right: 20px; bottom: 20px; width: 384px; height: 216px; font-weight: bold;">
            			<span>Sticky Video</span>
            		</div>
            	</div>
            </div>
        </div>
    </div>
    </div><!-- end #wpj-tab-settings -->

    <!-- PRO Features Tab -->
    <div id="wpj-tab-pro" class="wpj-tab-content" style="display:none;">
        <div style="max-width: 720px; padding: 20px 0;">
            <h2 style="color: #1d2327; margin-bottom: 8px;">&#10024; Upgrade to Sticky Video PRO</h2>
            <p style="font-size: 15px; color: #50575e; margin-bottom: 25px;">Get powerful PRO features and customizations:</p>

            <table class="widefat striped" style="margin-bottom: 30px;">
                <thead>
                    <tr>
                        <th style="padding: 12px 15px; font-size: 14px;">Features</th>
                        <th style="padding: 12px 15px; text-align: center;">FREE</th>
                        <th style="padding: 12px 15px; text-align: center; background: #2271b1; color: #fff;">PRO</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $wpjsv_features = array(
                        array( 'Sticky video on scroll',                                                                                                    '&#10003;', '&#10003;' ),
                        array( 'Responsive sizing (Desktop, Tablet, Mobile)',                                                                               '&#10003;', '&#10003;' ),
                        array( 'Close button',                                                                                                              '&#10003;', '&#10003;' ),
                        array( 'Auto Stick (stick immediately)',                                                                                            '&#10003;', '&#10003;' ),
                        array( 'Auto Play (muted)',                                                                                                         '&#10003;', '&#10003;' ),
                        array( 'Drag to reposition',                                                                                                        '&mdash;',  '&#10003;' ),
                        array( 'Resizable widget',                                                                                                          '&mdash;',  '&#10003;' ),
                        array( 'Multiple sticky videos',                                                                                                    '&mdash;',  '&#10003;' ),
                        array( 'YouTube &amp; Vimeo support',                                                                                               '&#10003;', '&#10003;' ),
                        array( '<a href="https://wpjohnny.com/downloads/wpj-sticky-video-pro/" target="_blank">Other video platforms</a> support',                                                        '&mdash;',  '&#10003;' ),
                        array( 'Custom frame theme &amp; color',                                                                                            '&mdash;',  '&#10003;' ),
                        array( 'Auto Play with sound control',                                                                                              '&mdash;',  '&#10003;' ),
                        array( 'Priority support',                                                                                                          '&mdash;',  '&#10003;' ),
                    );
                    foreach ( $wpjsv_features as $wpjsv_f ) :
                    ?>
                    <tr>
                        <td style="padding: 10px 15px;"><?php echo wp_kses_post( $wpjsv_f[0] ); ?></td>
                        <td style="padding: 10px 15px; text-align: center; color: <?php echo esc_attr( ( $wpjsv_f[1] === '&#10003;' ) ? '#00a32a' : '#aaa' ); ?>; font-weight: bold;"><?php echo wp_kses_post( $wpjsv_f[1] ); ?></td>
                        <td style="padding: 10px 15px; text-align: center; color: <?php echo esc_attr( ( $wpjsv_f[2] === '&#10003;' ) ? '#00a32a' : '#aaa' ); ?>; font-weight: bold; background: #f0f6fc;"><?php echo wp_kses_post( $wpjsv_f[2] ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <a href="https://wpjohnny.com/downloads/wpj-sticky-video-pro/" target="_blank" class="button button-primary" style="font-size: 15px; padding: 8px 24px; height: auto; line-height: 1.8;">
                Get Sticky Video PRO &rarr;
            </a>
        </div>
    </div><!-- end #wpj-tab-pro -->

    <hr style="margin-top: 30px;" />
    <p style="color: #50575e; font-size: 13px; margin-bottom: 20px;">
        Like this WPJohnny plugin? Please <a href="https://wordpress.org/support/plugin/sticky-video/reviews/#new-post" target="_blank">leave a 5-star review &#9733;</a> and check out <a href="https://wpjohnny.com/downloads/wpj-sticky-video-pro/" target="_blank">Sticky Video PRO</a>.
    </p>

</div>

