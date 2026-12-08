<?php
if (!defined('ABSPATH')) {
    exit;
}
?>  

        <div id="cpi-plugin-list" class="digages-aplwoo-activate-plugin"> 
            <?php
            // Load the plugin list copied from Direct Invoices.
            $json_file = plugin_dir_path( __FILE__ ) . 'fetch.json';
            $json_data = file_exists( $json_file ) ? file_get_contents( $json_file ) : '';
            $plugins   = json_decode( $json_data, true );
            
            if (empty($plugins)) {
                echo '<p>No plugins found.</p>';
                return;
            }
            
            foreach ($plugins as $plugin) {
                $plugin_path = isset($plugin['path']) ? $plugin['path'] : '';
                $plugin_settings = isset($plugin['settings']) ? $plugin['settings'] : '';
                $plugin_settingslink = site_url($plugin_settings);
                $wordpress_slug = dirname( $plugin_path );
                if ( '.' === $wordpress_slug || '' === $wordpress_slug ) {
                    $wordpress_slug = sanitize_title( $plugin['name'] );
                }
                $wordpress_plugin_url = 'https://wordpress.org/plugins/' . sanitize_title( $wordpress_slug ) . '/';
                $wordpress_review_url = 'https://wordpress.org/support/plugin/' . sanitize_title( $wordpress_slug ) . '/reviews/#new-post';
                $plugin_slug = sanitize_title($plugin['name']);
                $is_installed = digages_role_manager_is_plugin_installed($plugin_path);
                $is_active = $is_installed && is_plugin_active($plugin_path); 
                // phpcs:enable 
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
                                            <a href="<?php echo esc_url( $wordpress_review_url ); ?>" target="_blank" rel="noopener noreferrer">
                                                <button class="button cpi-deactivate">★ Write a review </button>
                                            </a>
                                        <?php } elseif ($is_installed && current_user_can( 'activate_plugins' )) { ?>
                                            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_path ) ), 'activate-plugin_' . $plugin_path ) ); ?>">
                                                <button type="button" class="button cpi-activate button-primary" data-slug="<?php echo esc_attr($plugin_slug); ?>" data-path="<?php echo esc_attr($plugin_path); ?>"><i class="bi bi-check2"></i> &nbsp;Activate</button>
                                            </a>
                                        <?php } else { ?>
                                            <a class="button cpi-install" href="<?php echo esc_url( $wordpress_plugin_url ); ?>" target="_blank" rel="noopener noreferrer" style="padding-top:9px;"><i class="bi bi-download"></i> &nbsp;Install</a>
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
