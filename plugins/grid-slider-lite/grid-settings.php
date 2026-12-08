<?php 
// Function Grid Settings
if( !defined( 'ABSPATH') ) exit();
function cyt_grid_settings() {
    ?>
    <div class="wrap">
        <div class="grid-slider-content">
            <h2 class="settings-ico"><?php _e('Global Settings', GRID_TEXT_DOMAIN); ?>                
            </h2> 
                <?php //settings_errors(); ?>
            <div class="clear"></div>
            <form method="post" action="options.php" id="post-grid" >
                <div class="options-header-settings">
                    <?php //echo grid_slider_menu_admin(); ?>                  
                    <?php submit_button('Save All Changes', 'button-primary'); ?>
                    <div class="clear"></div>
                </div>
            <div class="grid-slider-post">
                    <div id="grid-tabs-settings">
                        <ul class="settings-menu-tabs">                             
                            <li><a href="#tabs-1"><span class="dashicons dashicons-arrow-right"></span> <?php _e('Permissions', GRID_TEXT_DOMAIN); ?></a></li>
							<li><a href="#tabs-2"><span class="dashicons dashicons-arrow-right"></span> <?php _e('Images Settings', GRID_TEXT_DOMAIN); ?></a></li>		
                        </ul> 
                        <!-- ########### TABS 01 ############### -->
                        <div id="tabs-1" class="settings-tabs-container">
                            <h1><?php _e('Permissions', GRID_TEXT_DOMAIN); ?></h1>
                            <?php 							
							$grid_roles = get_option('grid_roles', false);
							
							?>
                            <h3><?php _e('Permission to manage sliders', GRID_TEXT_DOMAIN); ?></h3>
							<p><?php _e('Allow non-admin users to manage their sliders.', GRID_TEXT_DOMAIN); ?></p>							
                            <ul style="padding: 0 30px;">
								
								<li><input type="checkbox" name="grid_roles" value="1"  <?php if ($grid_roles){echo 'checked="checked"';}?> /> <?php _e('Allow users with editor role', GRID_TEXT_DOMAIN); ?></li>								
							
							</ul>                            
                            <p><strong><?php _e('Observations', GRID_TEXT_DOMAIN); ?></strong> <br />
							<?php _e('The administrator already has full access to the plugin.', GRID_TEXT_DOMAIN); ?> <br />							
							</p> 
                        </div>  
						<!-- ########### TABS 02 ############### -->
                        <div id="tabs-2" class="settings-tabs-container">
                            <h1><?php _e('Images Settings', GRID_TEXT_DOMAIN); ?></h1>
                            <?php $images_settings = get_option('gridslider_images_settings', 'yes'); ?>
                            <h3><?php _e('Enable Smart Size', GRID_TEXT_DOMAIN); ?></h3>
                            <p>
                                <select id="gridslider-images-settings" name="gridslider_images_settings" >
                                    <option id="1" value="yes" <?php if($images_settings == 'yes'){echo 'selected="selected"';}?>><?php _e('Yes', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="2" value="no" <?php if($images_settings == 'no'){echo 'selected="selected"';}?>><?php _e('No', GRID_TEXT_DOMAIN); ?></option>                                    
                                </select>
                            </p>
                            <p>
								<strong><?php _e('Observation', GRID_TEXT_DOMAIN); ?></strong> <br />
								<?php _e('By enabling this feature the plugin will create 3 custom image sizes to be used in their grids. So you can have better results in their presentations.', GRID_TEXT_DOMAIN); ?> <br />
								<?php _e('We highly recommend using the plugin Regenerate Thumbnails to update your images, otherwise the old images will not have the new sizes.',GRID_TEXT_DOMAIN); ?> <br />
								<?php _e('To regenerate your thumbnails we recommend this plugin: ',GRID_TEXT_DOMAIN); ?><a href="https://wordpress.org/plugins/regenerate-thumbnails/" target="_blank">Regenerate Thumbnails</a> <br />
								<?php _e("Don't forget to make a full backup of your database and files before using this plugin.", GRID_TEXT_DOMAIN); ?>
							</p>
                        </div>  	
                         

                        <div class="clear"></div>
    <?php settings_fields('grid_slider_settings_group'); ?>
    <?php do_settings_sections('grid_slider_settings_group'); ?>
                    </div>
                    <div class="options-footer-settings">
    <?php submit_button('Save All Changes', 'button-primary'); ?>
                    </div>    
                </form>
                <div class="clear"></div>
                <script>
                    var $j = jQuery.noConflict();
                    $j(document).ready(function () {
                        $j("#grid-tabs-settings").tabs({
                            active: 0
                        });
                    });
                </script>
            </div>
        </div>

    </div>
    <?php
}