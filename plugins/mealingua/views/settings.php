<?php
if (!defined('ABSPATH'))
{
    die('No direct access allowed!');
}
?>
<div class="wrap nosubsub">
    <div class="form-wrap">
        <div class="icon32 icon32-posts-mealingua" id="icon-edit"><br></div>
        <h2><?php _e("Mealingua Settings", 'mealingua') ?></h2>

        <?php if (!PluginusNet_Mealingua::$default_language): ?>
            <div class="error below-h2" id="message">
                <p>
                    <?php _e("Please set default language:", 'mealingua') ?>&nbsp;<a href="<?php echo admin_url() . 'edit-tags.php?taxonomy=languages&post_type=' . PluginusNet_Mealingua::$post_type_name ?>"><?php _e("Languages", 'mealingua') ?></a><br />
                </p>
            </div>
        <?php endif; ?>

        <div style="width: 50%">
            <form action="/" method="post" id="mealingua_settings_form">
                <div class="form-field">
                    <label for="post_type_name"><?php _e("Custom post type slug", 'mealingua') ?>:</label>
                    <input type="text" value="<?php echo $post_type_name ?>" name="post_type_name" />
                    <div id="current_post_type_name" style="display: none;"><?php echo $post_type_name ?></div>
                    <p><?php _e("This option is for your SEO preferences. Post slug name can contain only: numbers, letters and underscores. Read more here: ", 'mealingua') ?> <a target="_blank" href="http://codex.wordpress.org/Post_Types">http://codex.wordpress.org/Post_Types</a></p>
                </div>

                <!-- <div class="form-field">
                    <label for="post_types"><?php _e("Enter more post type", 'mealingua') ?>:</label>
                    <input type="text" value="" name="post_types" />
                    <p><?php _e("Use comma to enter more custom post types in which you want to use translation except of posts and pages", 'mealingua') ?></p>
                </div> -->

                <div class="form-field">
                    <label style="display: inline-block" for="plugin_turnoff_ajax"><?php _e("Turn off ajax translation on flag panel", 'mealingua') ?>:</label>&nbsp;<input style="width: auto !important;" class="mealingua_checkbox_selfupdated" type="checkbox" name="plugin_turnoff_ajax" <?php if (@$plugin_turnoff_ajax): ?>checked=""<?php endif; ?> value="<?php echo $plugin_turnoff_ajax ?>" />
                    <p><?php _e("If you plan to get comments on different languages, or something else. Recommend!", 'mealingua') ?></p>
                </div>

                <div class="form-field">
                    <label style="display: inline-block" for="plugin_flag_panel_right"><?php _e("Set flag panel on the right", 'mealingua') ?>:</label>&nbsp;<input style="width: auto !important;" class="mealingua_checkbox_selfupdated" type="checkbox" name="plugin_flag_panel_right" <?php if (@$plugin_flag_panel_right): ?>checked=""<?php endif; ?> value="<?php echo $plugin_flag_panel_right ?>" />
                    <p><?php _e("By default it is on the left. (index.php #158, for developers)", 'mealingua') ?></p>
                </div>

                <div class="form-field">
                    <label style="display: inline-block" for="mannual_plugin_installation_on_front"><?php _e("Manual plugin installation on front", 'mealingua') ?>:</label>&nbsp;<input style="width: auto !important;" class="mealingua_checkbox_selfupdated" type="checkbox" name="mannual_plugin_installation_on_front" <?php if ($mannual_plugin_installation_on_front): ?>checked=""<?php endif; ?> value="<?php echo $mannual_plugin_installation_on_front ?>" />
                    <p><?php _e("For experienced user. Read and watch", 'mealingua') ?> <a href="#" class="mealingua_help_popup" data-help-id="mannual_plugin_installation_on_front" data-help-title="<?php _e("Manual plugin installation on front", 'mealingua') ?>"><?php _e("help", 'mealingua') ?></a>.</p>
                </div>


                <p class="submit">
                    <input type="submit" value="<?php _e("Save settings", 'mealingua') ?>" class="button button-primary" name="submit" />
                </p>               
            </form>
            <br />
            <cite>Powered by <a href="http://www.pluginus.net" target="_blank">www.pluginus.net</a></cite>
        </div>
        <hr />
        <h3>Wordpress Meta Data and Taxonomies Filter</h3>   
        <i>The main purpose of the plugin – indexing site pages by metafields values and as result create convenient and logical search of information or products with the plugin search widget. Plugin works with posts and with the custom types. Also you can use the plugin with woocommerce to create smart product filters.</i>&nbsp;<a href="http://wp-filter.com/demo-sites/" target="_blank" class="button-primary">Look Demo</a><br /><br />

        <a rel="rel nofollow" target="_blank" href="http://codecanyon.net/item/wordpress-meta-data-filter/7002700?ref=realmag777">
            <img alt="PluginusNet plugins" src="<?php echo PLUGINUSNET_PLUGIN_MEALINGUA2_URI ?>images/banners/mdtf_banner.jpg">
        </a><br />

        <hr />

        <h3>WooCommerce plugins</h3>

        <a rel="rel nofollow" target="_blank" href="http://codecanyon.net/item/woocommerce-currency-switcher/8085217?ref=realmag777">
            <img alt="PluginusNet plugins" src="<?php echo PLUGINUSNET_PLUGIN_MEALINGUA2_URI ?>images/banners/woocs_banner.jpg">
        </a>&nbsp;<a rel="rel nofollow" target="_blank" href="http://codecanyon.net/item/woof-woocommerce-products-filter/11498469?ref=realmag777">
            <img alt="PluginusNet plugins" src="<?php echo PLUGINUSNET_PLUGIN_MEALINGUA2_URI ?>images/banners/woof_banner.png">
        </a>

    </div>
</div>

<div style="display: none;">
    <div id="mannual_plugin_installation_on_front">
        Sometimes when plugin doesn work in some themes, it is better to set 'Manual plugin installation on front'.<br />
        For this you need to edit two files in theme: single.php and page.php or content.php and content-page.php in twentytwelve(v.2.0.2).<br />
        <a href="https://pluginus.net/shop/wordpress-plugins/mealingua/" target="_blank"><?php _e("Video look here", 'mealingua') ?></a><br />
        Instead:<br />
        <pre class="brush: php">
            the_title();
        </pre> in page heading set<br />
        <pre class="brush: php">
        
            if (class_exists('PluginusNet_Mealingua')) {
                PluginusNet_Mealingua::draw_post_title();
            } else {
                the_title();
            }
            
        </pre><br />
        <br />
        Instead:<br />
        <pre class="brush: php">
           the_content(); 
        </pre> set next:<br />
        <pre class="brush: php">
            //flag panel
             if (class_exists('PluginusNet_Mealingua')) PluginusNet_Mealingua::draw_flags_panel()
          
            if (class_exists('PluginusNet_Mealingua')) {
                PluginusNet_Mealingua::draw_post_content();
            } else {
                the_content();
            }
          
        </pre>
    </div>
</div>


<script type="text/javascript">
    jQuery(function () {
        SyntaxHighlighter.all();
    });
</script>

