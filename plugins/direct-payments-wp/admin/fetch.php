<?php

if (!defined('ABSPATH')) {
    exit;
}
?>  

        <div id="cpi-plugin-list" class="digages-aplwoo-activate-plugin"> 
            <?php
            // Fetch and display plugins from JSON
            
            $data_url = plugins_url('fetch.json', __FILE__);
            $svgdata = get_option('digages_aplwoo_data_usage');
            if($svgdata == 'yes') 
            {
                $data_url = 'https://digages.com/dp-api-activate/digages-plugin-install.php'; 
            } 

            $json_url = $data_url; //JSON URL
            $response = wp_remote_get($json_url);
            
            if (is_wp_error($response)) {
                echo '<p>Error loading plugins.</p>';
                return;
            }
            
            $plugins = json_decode(wp_remote_retrieve_body($response), true);
            
            if (empty($plugins)) {
                echo '<p>No plugins found.</p>';
                return;
            }
            
            foreach ($plugins as $plugin) {
                $plugin_path = isset($plugin['path']) ? $plugin['path'] : '';
                $plugin_settings = isset($plugin['settings']) ? $plugin['settings'] : '';
                $plugin_settingslink = site_url($plugin_settings);
                $plugin_slug = sanitize_title($plugin['name']);
                $is_installed = digages_aplwoo_is_plugin_installed($plugin_path);
                $is_active = $is_installed && is_plugin_active($plugin_path);
                ?>
                <div>
                    <div class="digages-aplwoo-activate-plugin-item cpi-plugin-card">
                        
                            <div class="cpi-container cpi-margin-btm digages-aplwoo-activate-plugin-item-details">
                                <div class="cpi-box1"> 
                                    <?php // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?> 
                                    <img src="<?php echo esc_url($plugin['image']); ?>" alt="<?php echo esc_attr($plugin['name']); ?>">
                                    <?php // phpcs:enable ?>
                                </div>
                                <div class="digages-aplwoo-activate-plugin-item-details-item">
                                    <div class="cpi-box2 digages-aplwoo-activate-plugin-item-detailsh1"><?php echo esc_html($plugin['name']); ?></div>
                                    <div><?php echo esc_html($plugin['description']); ?></div>
                                </div>
                            </div> 

                            <div class="cpi-container2 digages-aplwoo-activate-plugin-item-details-btnbg">
                                <div>
                                    Status: <?php if($is_active)
                                        {
                                            echo '<span class="digages-aplwoo-activate-plugin-item-active-txt">Active</span>';
                                        }
                                        elseif ($is_installed) 
                                        { 
                                            echo '<span class="digages-aplwoo-activate-plugin-item-install-txt">Installed</span>';
                                        }
                                        else
                                        {
                                            echo 'Not installed';
                                        }
                                        ?>
                                </div>


                                <div class="digages-aplwoo-activate-plugin-item-details-btnbg-item">
                                    <div class="cpi-plugin-actions">
                                        <?php if ($is_active) { ?>
                                            <a href="<?php echo esc_url($plugin_settingslink); ?>" target="_blank">
                                                <button class="button cpi-deactivate">★ Write a review </button>
                                            </a>
                                        <?php } elseif ($is_installed) { ?>
                                            <button class="button cpi-activate button-primary" data-slug="<?php echo esc_attr($plugin_slug); ?>" data-path="<?php echo esc_attr($plugin_path); ?>"><i class="bi bi-check2"></i> &nbsp;Activate</button>
                                        <?php } else { ?>
                                            <button class="button cpi-install" data-slug="<?php echo esc_attr($plugin_slug); ?>" data-url="<?php echo esc_url($plugin['download_url']); ?>" data-path="<?php echo esc_attr($plugin_path); ?>"><i class="bi bi-download"></i> &nbsp;Install</button>
                                        <?php } ?>
                                    </div>

                            
                                    <div class="">
                                        <a href="<?php echo esc_url($plugin['learn_more']); ?>" target="_blank">
                                            <button class="button">Learn More</button>
                                        </a>
                                    </div>
                                </div>

                                
                            </div>

                        
                        
                    </div>
                </div>
                <?php
            }
            ?>
        </div>

