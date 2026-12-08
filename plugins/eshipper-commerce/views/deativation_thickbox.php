<?php

/**
 * @var string $plugin_title
 * @var string $plugin_file
 * @var string $plugin_slug
 * @var string $thickbox_id
 * @var string $ajax_action
 * @var string $ajax_nonce
 */
if (!\defined('ABSPATH')) {
    exit;
}
$thickbox_id = 'woocommerce-eshipper-shipping-plugin-deactivate';
?>
    <style>

        .eshipper_deactivate input[type=text] {
            margin-left: 25px;
            width: 90%;
        }

        .eshipper_deactivate label {
            padding: 0;
        }
    </style>
    <div id="<?php echo esc_attr($thickbox_id); ?>" style="display:none;">
        <h2>You are deactivating eShipper WooCommerce Plugin.</h2>
        <div class="eshipper_deactivate <?php echo esc_attr($thickbox_id); ?>">
            <div class="body">
                <div class="panel" data-panel-id="confirm"><p></p></div>
                <div class="panel active" data-panel-id="reasons">
                    <h4><strong>If you have a moment, please let us know why you are deactivating the plugin</strong></h4>
                    <ul class="reasons-list">
                        <li class="reason">
                            <label>
	            	        <span>
	            		        <input type="radio" name="selected-reason" value="plugin_stopped_working">
                            </span>
                                <span>The plugin suddenly stopped working</span>
                            </label>
                        </li>
                        <li class="reason">
                            <label>
	            	        <span>
	            		        <input type="radio" name="selected-reason" value="broke_my_site">
                            </span>
                                <span>The plugin broke my site</span>
                            </label>
                        </li>
                        <li class="reason has-input">
                            <label>
		                    <span>
		                        <input type="radio" name="selected-reason" value="found_better_plugin" data-show="found-better-plugin">
	                        </span>
                                <span>I have found a better plugin</span>
                            </label>
                            <div class="reason-input" style="display: none">
                                <input type="text" class="additional-info" name="better_plugin_name" placeholder="What's the plugin's name?">
                            </div>
                        </li>
                        <li class="reason">
                            <label>
	            	        <span>
	            		        <input type="radio" name="selected-reason" value="plugin_for_short_period">
                            </span>
                                <span>I only needed the plugin for a short period</span>
                            </label>
                        </li>
                        <li class="reason">
                            <label>
	            	        <span>
	            		        <input type="radio" name="selected-reason" value="no_longer_need">
                            </span>
                                <span>I no longer need the plugin</span>
                            </label>
                        </li>
                        <li class="reason">
                            <label>
    	            	    <span>
	                		    <input type="radio" name="selected-reason" value="temporary_deactivation">
                            </span>
                                <span>It's a temporary deactivation. I'm just debugging an issue.</span>
                            </label>
                        </li>
                        <li class="reason has-input">
                            <label>
    	                	<span>
	                    		<input type="radio" name="selected-reason" value="other" data-show="other">
                            </span>
                                <span>Other</span>
                            </label>
                            <div class="reason-input" style="display: none">
                                <input type="text" name="other" class="additional-info" placeholder="Please let us know how we can improve our plugin">
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="footer">
                <a href="#" class="button button-secondary button-close tracker-button-close">Cancel</a>
                <a href="#" class="button button-primary button-deactivate allow-deactivate">Submit &amp; Deactivate</a>
            </div>
        </div>
    </div>

<?php
