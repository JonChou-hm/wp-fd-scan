<?php

/**
 * Class eshipper_plugin
 */
class EshipperPlugin
{
    public function __construct()
    {
        $this->load();
    }

    /**
     * init public function.
     *
     * @access public
     * @return void
     */
    public function load()
    {
        // Shipping Method Init Action
        add_action('woocommerce_shipping_init', [&$this, 'shipping_init'], 0);

        // Shipping Calculator: Require postal code option
        add_action('woocommerce_before_shipping_calculator', [&$this, 'eshipper_init_require_postal_code']);

        // Hooks filter woocommerce_cart_shipping_method_full_label to allow for better formatting.
        add_filter('woocommerce_cart_shipping_method_full_label', [&$this, 'eshipper_shipping_method_label']);

        // Database integration
        add_action('init', [&$this, 'eshipper_init']);

        // Wire up product shipping options

        // Load Localisation
        add_action('plugins_loaded', [&$this, 'load_localisation']);

        // For upgrades
        add_action('upgrader_process_complete', [&$this, 'eshipper_upgrades'], 10, 2);
        add_action('admin_notices', [&$this, 'wp_eshipper_display_update_notice']);
        add_action('admin_notices', [&$this, 'wp_eshipper_display_install_notice']);
        // Wire up plugins settings.
        add_action('admin_init', [&$this, 'eshipper_load_pluginsettings']);
    }

    // action: woocommerce_shipping_init
    //Shipping Method Init public function
    public function shipping_init()
    {
        if (class_exists('WC_Shipping_Method') && !class_exists('woocommerce_eshipper')) {
            // Main Class Files
            require_once(ESHIPPER_PLUGIN_PATH . '/framework/shippingmethod.php');
            require_once(ESHIPPER_PLUGIN_PATH . '/models/woocommerce_eshipper.php');

            // Add Class to woocommerce_shipping_methods filter
	        add_filter('woocommerce_shipping_methods', [&$this, 'add_method']);
        }
    }

    // filter: woocommerce_shipping_methods
    // Add Class to woocommerce_shipping_methods filter
    public function add_method($methods)
    {
        $methods['woocommerce_eshipper'] = 'woocommerce_eshipper';

        return $methods;
    }

    public function eshipper_load_pluginsettings()
    {
        $plugin = plugin_basename(ESHIPPER_PLUGIN_FILE);
        add_filter((is_network_admin() ? 'network_admin_' : '') . "plugin_action_links_$plugin", [&$this, 'eshipper_settings_link'], 10, 4);
    }

    // Add settings link on plugin page
    public function eshipper_settings_link($links, $plugin_file, $plugin_data, $context)
    {
        $settingsLink = pluginLifeCycle::getEshipperSettingsLink();

        return array_merge(
            ['settings' => "<a href='$settingsLink'>" . __('Settings', 'woocommerce-eshipper') . "</a>"],
            $links
        );
    }

    public function eshipper_init_require_postal_code()
    {
        add_filter('woocommerce_shipping_calculator_enable_postcode', [&$this, 'eshipper_require_postal_code']);
    }

    public function eshipper_require_postal_code($enabled)
    {
        if ($enabled && get_option('eshipper_require_postal', false) == 'yes') {
            wp_enqueue_script('eshipper-require-postalcode', plugins_url('lib/require-postalcode.js', ESHIPPER_PLUGIN_FILE), ['jquery'], ESHIPPER_VERSION, true);
            echo '<div id="calc_shipping_postcode_required" class="hidden woocommerce-info" style="display:none">' . __(
                'Zip / Postal Code is required to calculate shipping',
                'woocommerce-eshipper'
            ) . '</div>';
        }

        return $enabled;
    }

    public function eshipper_shipping_method_label($label)
    {
        if (get_option('woocommerce_shipping_method_format') != 'select' && strpos($label, '<span class="shipping-delivery">') === false) {
            // Update Label to have a <span> around the (Delivered by)
            $label = preg_replace('/(\(.+\))/', '<span class="shipping-delivery">$1</span>', $label);
        }

        return $label;
    }

    public function eshipper_upgrades($upgraderObject, $options)
    {
        wc_get_logger()->debug('[upgrader_process_complete]', ['source' => 'eshipper']);

        $eshipperPluginPathName = plugin_basename(ESHIPPER_PLUGIN_FILE);

        if ($options['action'] == 'update' &&
            $options['type'] == 'plugin' &&
            isset($options['plugins']) &&
            in_array($eshipperPluginPathName, $options['plugins'])
        ) {
            // Now we know that eshipper plugin was updated, so let's do things we're supposed to on updates
            $this->runPostUpdateTasks();
        } else {
            wc_get_logger()->error('Post-Update process interrupted.', ['source' => 'eshipper']);
        }
    }

    public function runPostUpdateTasks($markUpdate = true)
    {
        wc_get_logger()->debug('Plugin version updated to ' . ESHIPPER_VERSION . '. Now executing Post-Update tasks.', ['source' => 'eshipper']);

        if ($markUpdate) {
            // Set transient for update
            set_transient('wp_eshipper_updated', 1);
        }

        // Update the version number in options table
        wc_get_logger()->debug('Updating eshipper version in options table.', ['source' => 'eshipper']);
        update_option('eshipper_version', ESHIPPER_VERSION);

        // If the plugin is deactivated, activate it again
        require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        if (!is_plugin_active(plugin_basename(ESHIPPER_PLUGIN_FILE))) {
            wc_get_logger()->debug('Re-activating plugin.', ['source' => 'eshipper']);

            activate_plugin(ESHIPPER_PLUGIN_PATH);

            wc_get_logger()->debug('Re-activated plugin successfully!', ['source' => 'eshipper']);
        }

        // Apply DB updates
        wc_get_logger()->debug('Performing DB updates.', ['source' => 'eshipper']);

        require_once(ESHIPPER_PLUGIN_PATH . '/plugin/pluginLifeCycle.php');
        pluginLifeCycle::updateDB();

        // DONE
        wc_get_logger()->debug('Post-Update tasks completed!', ['source' => 'eshipper']);
    }


    /**
     * Show a notice to anyone who has just updated this plugin
     * This notice shouldn't display to anyone who has just installed the plugin for the first time
     */
    public function wp_eshipper_display_update_notice()
    {
        // Check the transient to see if we've just updated the plugin
        if (get_transient('wp_eshipper_updated')) {
            $pluginImage = ESHIPPER_PLUGIN_URL . 'img/eShipper.png';
            $imageHtml = '<b>
                <img src=' . $pluginImage . ' alt="eShipper" border="0" height="30" style="display: inline-block; vertical-align: middle;"/>
                <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
            </b><br>';

            echo '<div class="notice notice-success">' .
                '<p>' . $imageHtml .
                __('eShipper Commerce plugin has been updated and it just got even better!', 'woocommerce-eshipper') .
                '</p>' .
                $this->newFeatureUpdates() .
                '</div>';
            delete_transient('wp_eshipper_updated');
        }
    }

    /**
     * Show a notice to anyone who has just installed the plugin for the first time
     * This notice shouldn't display to anyone who has just updated this plugin
     */
    public function wp_eshipper_display_install_notice()
    {
        // Check the transient to see if we've just activated the plugin
        if (get_transient('wp_eshipper_activated')) {
            $pluginImage = ESHIPPER_PLUGIN_URL . 'img/eShipper.png';
            $imageHtml = '<b>
                <img src=' . $pluginImage . ' alt="eShipper" border="0" height="30" style="display: inline-block; vertical-align: middle;"/>
                <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
            </b><br>';
            echo '<div class="notice notice-success">' .
                '<p>' . $imageHtml .
                __('Thanks for installing eShipper Commerce plugin! We\'re excited to help you shipping!', 'woocommerce-eshipper') .
                '</p></div>';
            // Delete the transient, so we don't keep displaying the activation message
            delete_transient('wp_eshipper_activated');
        }
    }

    public function newFeatureUpdates()
    {
        return "<p><b>New Features/Updates: </b>
                    <ul>
                        <li>Security fix: Added authorization check on plugin uninstall endpoint (CVE-2026-39689)</li>
                        <li>Compatibility with High-Performance Order Storage (HPOS) for WooCommerce</li>
                        <li>Performance upgrades and improved stability</li>
                    </ul>
                </p>";
    }


    /**
     * @deprecated
     * @return void
     */
    public function eshipper_init()
    {
        // Update the version in options table
        $version = get_option('eshipper_version', '1.0');
        if (version_compare($version, ESHIPPER_VERSION, '<')) {
            // This is done to ensure database updates are applied
            $this->runPostUpdateTasks(false);
        }
    }


    /**
     * Load Localisation
     */
    public function load_localisation()
    {
        load_plugin_textdomain('woocommerce-eshipper', false, dirname(plugin_basename(ESHIPPER_PLUGIN_FILE)) . '/languages');
    }
}
