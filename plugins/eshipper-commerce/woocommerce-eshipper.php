<?php
/*
    Plugin Name: eShipper Commerce
    Plugin URI: https://ww2.eshipper.com/ecommerce/
    Description: Extends WooCommerce with Shipping Rates from eShipper
    Version: 2.16.13
    Author: eShipper
    Author URI: https://ww2.eshipper.com/
    Text Domain: eShipper
    Domain Path: /languages
    Requires at least: 3.1
    Tested up to: 6.8
    WC tested up to: 9.8.1
    WC requires at least: 2.4.0

    Copyright (c) Canada Worldwide Services Inc.

    This code and information is the exclusive property of eShipper, a division of Canada Worldwide Services Inc., a company registered in Canada and having its office at 9 Van Der Graaf Ct, Brampton Ontario, L6T 5E5, Canada. No part of this code can be distributed, copied, transmitted, transferred, or disclosed to any party outside of eShipper through any means, without prior written consent from eShipper. Any act of distribution, copying, transmission, transfer, or disclosure of this code to any party outside of eShipper will be deemed to be an act of criminal intent and will attract strict legal action under the prevailing laws of Canada.
*/
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

//Check if WooCommerce is active
if (in_array(
    'woocommerce/woocommerce.php',
    apply_filters('active_plugins', get_option('active_plugins'))
) || (is_multisite() && array_key_exists(
    'woocommerce/woocommerce.php',
    get_site_option('active_sitewide_plugins')
))) {
    define('ESHIPPER_VERSION', '2.16.13');
    // Dev Note - When release a new version update, please add/change the list of new features/updates in EshipperPlugin.php::newFeatureUpdates() method
    // This let's the user see an admin notice after update showing what has been updated.
    define('ESHIPPER_PLUGIN_PATH', dirname(__FILE__));
    define('ESHIPPER_PLUGIN_FILE', __FILE__);
    define('ESHIPPER_PLUGIN_URL', plugin_dir_url(__FILE__));

    require_once(ABSPATH . 'wp-admin/includes/plugin.php');
    require_once(ESHIPPER_PLUGIN_PATH . '/framework/EshipperPlugin.php');

    require_once(ESHIPPER_PLUGIN_PATH . '/plugin/curlHandler.php');
    require_once(ESHIPPER_PLUGIN_PATH . '/plugin/eshipperCalls.php');
    require_once(ESHIPPER_PLUGIN_PATH . '/plugin/pluginLifeCycle.php');
    require_once(ESHIPPER_PLUGIN_PATH . '/plugin/PluginHealthHelper.php');
    require_once(ESHIPPER_PLUGIN_PATH . '/plugin/ShippingCalculator.php');

    // Initialize the plugin
    $eshipper = new EshipperPlugin();

    add_action('before_woocommerce_init', function () {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'custom_order_tables',
                __FILE__,
                true
            );
        }
    });


    add_action('admin_enqueue_scripts', 'load_eShipper_resources');

    // load eShipper resources
    function load_eShipper_resources($hook_suffix)
    {
        require_once ESHIPPER_PLUGIN_PATH . '/views/login_modal.php';
        require_once ESHIPPER_PLUGIN_PATH . '/views/deativation_thickbox.php';

        // External Scripts/Styles
        wp_register_script('jQueryModal', 'https://cdnjs.cloudflare.com/ajax/libs/jquery-modal/0.9.1/jquery.modal.min.js', [], null, true);
        wp_register_style('jQueryModalCSS', 'https://cdnjs.cloudflare.com/ajax/libs/jquery-modal/0.9.1/jquery.modal.min.css');
        wp_enqueue_script('jQueryModal');
        wp_enqueue_style('jQueryModalCSS');
        wp_enqueue_style(
            'eshipper_woocommerce_admin',
            ESHIPPER_PLUGIN_URL . 'framework/lib/admin.css',
            [],
            ESHIPPER_VERSION
        );
        wp_enqueue_style(
            'eshipper_woocommerce_health',
            ESHIPPER_PLUGIN_URL .  'framework/lib/plugin_health.css',
            [],
            ESHIPPER_VERSION
        );

        // Internal Scripts
        wp_enqueue_script('eShipper-admin-js', ESHIPPER_PLUGIN_URL . '/assets/eShipper.js', ['jquery'], ESHIPPER_VERSION, true);

        // Following conditions are to check if the user is on the eShipper settings page
        // And then load scripts which should only be loading on eShipper settings page and not on any other admin page in Wordpress
        // This was introduced to tackle any issues caused by these scripts when they were loaded on all admin pages.
        $screen = get_current_screen();
        if (is_admin() && $screen->id === 'woocommerce_page_wc-settings' &&
            isset($_GET['page'], $_GET['tab'], $_GET['section']) &&
            ($_GET['page'] === 'wc-settings' || $_GET['page'] === 'woocommerce_settings') &&
            $_GET['tab'] === 'shipping' &&
            $_GET['section'] === 'woocommerce_eshipper') {
            // We're on the eShipper settings page here
            // So, we'll enqueue the scripts that eShipper settings page requires
            wp_enqueue_script(
                'eshipper_admin_settings',
                ESHIPPER_PLUGIN_URL . 'framework/lib/admin-settings.js',
                [ 'jquery' ],
                ESHIPPER_VERSION
            );
            wp_localize_script(
                'eshipper_admin_settings',
                'eshipper_admin_settings',
                [ 'confirm' => __('Are you sure you wish to delete?', 'woocommerce-eshipper') ]
            );

            wp_register_style('select2CSS', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css');
            wp_register_script('select2JS', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', [], null, true);

            wp_enqueue_style('select2CSS');
            wp_enqueue_script('select2JS');
        }
    }

    // Evaluate and Show admin notice
    add_action('admin_notices', 'eshipper_health_check_admin_notice');

    /**
     * --------------------------------------------------------
     * Asynchronous requests from JS
     * --------------------------------------------------------
     */
    add_action('wp_ajax_keycloak_authentication', 'keycloak_authentication');
    add_action('wp_ajax_save_shipping_address', 'save_shipping_address');
    add_action('wp_ajax_update_shipping_margin', 'update_shipping_margin');
    add_action('wp_ajax_save_checkout_settings', 'save_checkout_settings');
    add_action('wp_ajax_update_carrier_services', 'update_carrier_services');
    add_action('wp_ajax_reset_carrier_services', 'reset_carrier_services');
    add_action('wp_ajax_fix_eshipper_plugin', 'fix_eshipper_plugin');
    add_action('wp_ajax_plugin_health_db_update', 'plugin_health_db_update');
    add_action('wp_ajax_es_select_products', 'es_select_products');
    add_action('wp_ajax_es_select_country_states', 'es_select_country_states');
    add_action('wp_ajax_get_rates_for_shipping_calculator', 'get_rates_for_shipping_calculator');

    function save_shipping_address()
    {
        global $wpdb;
        $store_flag = sanitize_text_field($_POST['formdata']['flag']);
        if ($store_flag == "store") {
            $shipping_address_table = $wpdb->prefix . "eshipper_shipping_address";
            $wpdb->query("TRUNCATE TABLE $shipping_address_table");
            $use_default = sanitize_text_field($_POST['formdata']['use_default']);
            $shipping_line_1 = sanitize_text_field($_POST['formdata']['address_line_1']);
            $shipping_line_2 = sanitize_text_field($_POST['formdata']['address_line_2']);
            $country = sanitize_text_field($_POST['formdata']['country']);
            $province = sanitize_text_field($_POST['formdata']['province']);
            $city = sanitize_text_field($_POST['formdata']['city']);
            $zipcode = sanitize_text_field($_POST['formdata']['zipcode']);
            $shipping_name = sanitize_text_field($_POST['formdata']['shipping_name']);
            $shipping_phone = sanitize_text_field($_POST['formdata']['shipping_phone']);
            $shipping_email = sanitize_text_field($_POST['formdata']['shipping_email']);

            $data = [
                'use_default' => intval($use_default),
                'address_line_1' => $shipping_line_1,
                'address_line_2' => $shipping_line_2,
                'country' => $country,
                'province' => $province,
                'city' => $city,
                'zipcode' => $zipcode,
                'shipping_name' => $shipping_name,
                'phone_no' => $shipping_phone,
                'email_id' => $shipping_email,
            ];
            $status = $wpdb->insert(
                $wpdb->prefix . 'eshipper_shipping_address',
                $data,
                ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
            );

            if ($status) {
                echo json_encode([
                    'statusCode' => 200,
                    "msg" => "Store Address updated successfully!",
                    "store_flag" => "store",
                ]);
            } else {
                echo json_encode([
                    'statusCode' => 422,
                    "msg" => "Could not update Store Address in your database. Please try again later!",
                    "store_flag" => "store",
                ]);
            }
            die();
        } elseif ($store_flag == "show_data") {
            $shipping_address_table = $wpdb->prefix . "eshipper_shipping_address";
            $shipping_address_count = $wpdb->get_results("SELECT COUNT(*) as count FROM $shipping_address_table");
            if ($shipping_address_count[0]->count > 0) {
                $shipping_address = $wpdb->get_results("SELECT * FROM $shipping_address_table ORDER BY p_id ASC LIMIT 1");
                $resultArray['use_default'] = $shipping_address[0]->use_default;
                $resultArray['address_line_1'] = $shipping_address[0]->address_line_1;
                $resultArray['address_line_2'] = $shipping_address[0]->address_line_2;
                $resultArray['country'] = $shipping_address[0]->country;
                $resultArray['province'] = $shipping_address[0]->province;
                $resultArray['city'] = $shipping_address[0]->city;
                $resultArray['zipcode'] = $shipping_address[0]->zipcode;
                $resultArray['shipping_name'] = $shipping_address[0]->shipping_name;
                $resultArray['phone_no'] = $shipping_address[0]->phone_no;
                $resultArray['email_id'] = $shipping_address[0]->email_id;

                $responseArray = ['statusCode' => "200", "data" => $resultArray, "store_flag" => "show_data"];
                echo json_encode($responseArray);
                die();
            } else {
                $responseArray = ['statusCode' => "200", "data" => null, "msg" => 'No Data Available', "store_flag" => "show_data"];
                echo json_encode($responseArray);
                die();
            }
        }
    }

    function update_shipping_margin()
    {
        wc_get_logger()->debug('MarginSetting: Request received to update margin settings', ['source' => 'eshipper']);

        // If no data in post request, return error
        if (!isset($_POST['formdata']) || !isset($_POST['formdata']['margin_percentage']) || !isset($_POST['formdata']['margin_fixed'])) {
            wc_get_logger()->error('MarginSetting: No form data present', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Something is not right here. Please contact support to fix the issue.',
            ]);
            die();
        }

        // Get the post data
        $formData = $_POST['formdata'];
        $marginPercentage = intval($formData['margin_percentage']);
        $marginFixed = intval($formData['margin_fixed']);

        if ($marginPercentage < 0 || $marginFixed < 0) {
            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Please select a valid positive number for margin',
            ]);
            die();
        }

        $marginPercentageSaved = pluginLifeCycle::setMarginPercentage($marginPercentage);
        $marginFixedSaved = pluginLifeCycle::setMarginFixed($marginFixed);

        if ($marginPercentageSaved && $marginFixedSaved) {
            echo json_encode([
                'statusCode' => 200,
                'msg' => 'Margin Settings updated successfully!',
            ]);
            die();
        }

        echo json_encode([
            'statusCode' => 422,
            'msg' => 'Margin Settings could not be updated in your database. Please try later!',
        ]);
        die();
    }

    function save_checkout_settings()
    {
        wc_get_logger()->debug('Checkout Setting: Request received to update checkout settings', ['source' => 'eshipper']);

        // If no data in post request, return error
        if (!isset($_POST['formdata']) || !isset($_POST['formdata']['transit_time_display'])) {
            wc_get_logger()->error('Checkout Setting: No form data present', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Something is not right here. Please contact support to fix the issue.',
            ]);
            die();
        }

        // Get the post data
        $formData = $_POST['formdata'];
        $transitTimeDisplay = intval(sanitize_text_field($formData['transit_time_display']));

        $settingsSaved = pluginLifeCycle::setTransitTimeDisplay($transitTimeDisplay);

        if ($settingsSaved) {
            echo json_encode([
                'statusCode' => 200,
                'msg' => 'Checkout Settings updated successfully!',
            ]);
            die();
        }

        echo json_encode([
            'statusCode' => 422,
            'msg' => 'Checkout Settings could not be updated. Please try later!',
        ]);
        die();
    }

    function update_carrier_services()
    {
        wc_get_logger()->debug('CarrierService: Request received to update (enable/disable) Carrier Services', ['source' => 'eshipper']);

        // If no data in post request, return error
        if (!isset($_POST['formdata']) || !isset($_POST['formdata']['services'])) {
            wc_get_logger()->error('CarrierService: No form data present', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Something is not right here. Please contact support to fix the issue.',
            ]);
            die();
        }

        // Get the post data
        $formData = $_POST['formdata'];

        if (empty($services = $formData['services'])) {
            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Invalid request. No service selected.',
            ]);
            die();
        }

        $enabledServices = $disabledServices = [];
        foreach ($services as $service) {
            if (intval($service['enabled']) === 1) {
                $enabledServices[] = $service['carrier_id'];
            } else {
                $disabledServices[] = $service['carrier_id'];
            }
        }

        global $wpdb;
        $enabledResult = 0;
        if (!empty($enabledServices)) {
            $enabledServiceIds = implode(',', $enabledServices);
            $enabledResult = $wpdb->query(
                "UPDATE {$wpdb->prefix}eshipper_carrier_service_master SET ecsm_is_enabled=1,updated_time=CURRENT_TIMESTAMP WHERE ecsm_carrier_id in("
                . $enabledServiceIds . ");"
            );
        }

        $disabledResult = 0;
        if (!empty($disabledServices)) {
            $disabledServiceIds = implode(',', $disabledServices);
            $disabledResult = $wpdb->query(
                "UPDATE {$wpdb->prefix}eshipper_carrier_service_master SET ecsm_is_enabled=0,updated_time=CURRENT_TIMESTAMP WHERE ecsm_carrier_id in("
                . $disabledServiceIds . ");"
            );
        }

        // If all rows were affected, return success
        if ($enabledResult === count($enabledServices) && $disabledResult === count($disabledServices)) {
            echo json_encode([
                'statusCode' => 200,
                'msg' => 'Carrier Services updated successfully',
            ]);
            die();
        }

        // Return failure
        echo json_encode([
            'statusCode' => 422,
            'msg' => 'Carrier Services could not be updated. Please try again or contact support of the issue persists.',
        ]);
        die();
    }

    function reset_carrier_services()
    {
        wc_get_logger()->debug('CarrierService: Request received to RESET Carrier Services', ['source' => 'eshipper']);

        $reset = pluginLifeCycle::addCarrierServices();

        // If all rows were affected, return success
        if ($reset) {
            echo json_encode([
                'statusCode' => 200,
                'msg' => 'Carrier Services reset successfully from your eShipper Account.',
            ]);
            die();
        }

        // Return failure
        echo json_encode([
            'statusCode' => 422,
            'msg' => 'Carrier Services could not be reset. Please try again or contact support of the issue persists.',
        ]);
        die();
    }

    function fix_eshipper_plugin()
    {
        // If no data in post request, return error
        if (!isset($_POST['formdata'])) {
            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Something is not right here. Please contact support to fix the issue.',
            ]);
            die();
        }

        // Get the post data
        $formData = $_POST['formdata'];

        // Get the issue item from post data
        $issue = isset($formData['issue']) ? $formData['issue'] : false;
        // (If a specific issue is not found, the default statement of switch will execute validate (recheck)).
        // This will never happen unless request is forged!

        // Whether the button is 'fix' or 'verify'
        $fix = isset($formData['fix']) && $formData['fix'] === 'true';

        // Validate & attempt to fix the issue
        switch ($issue) {
            case PluginHealthHelper::ATTR_STORE_ADDRESS:
                {
                    $status = PluginHealthHelper::validateStoreAddress($fix);
                    break;
                }
            case PluginHealthHelper::ATTR_CARRIER_SERVICES:
                {
                    $status = PluginHealthHelper::validateCarrierServices($fix);
                    break;
                }
            case PluginHealthHelper::ATTR_WEBHOOKS:
                {
                    $status = PluginHealthHelper::validateWebhooks($fix);
                    break;
                }
            case PluginHealthHelper::ATTR_ACCESS_KEYS:
                {
                    $status = PluginHealthHelper::validateAccessKeys($fix);
                    break;
                }
            case PluginHealthHelper::ATTR_BACKEND_SYNC:
                {
                    $status = PluginHealthHelper::validateBackendSync();
                    break;
                }
            default:
                {
                    $status = PluginHealthHelper::validatePluginHealth($fix);
                    break;
                }
        }

        $data = PluginHealthHelper::getPluginHealth(true);

        // If status is ok, return appropriate success message
        if ($status) {
            // Format the success message according to what was requested
            if ($fix) {
                // If fix was requested (with Fix button)
                $successMessage = "Great! The issue with <b>" . PluginHealthHelper::getDisplayName($issue) . "</b> is resolved.";
            } else {
                // If fix was not request (with Verify button)
                $successMessage = "No issues detected with <b>" . PluginHealthHelper::getDisplayName($issue) . "</b>";
            }

            echo json_encode([
                'statusCode' => 200,
                'msg' => $successMessage,
                'data' => $data,
            ]);
            die();
        }

        // Status is false. Now format the error message accordingly

        // If there is an error in store address, return a specific message
        if ($fix) {
            /**
             * This if-else statement is to handle specific error messages
             * For now this handling is fine since there are only two specific error messages to be shown
             * If the need arises to handle more cases, then a better way would be to set a transient against each issue
             * in respective PluginHealthHelper::validate{Issue}() methods,
             * and then retrieve it here as error message to pass on.
             */
            if ($issue === PluginHealthHelper::ATTR_STORE_ADDRESS) {
                $errorMessage = "Please fill out the complete <b>Store Address</b> in either of the following places: <br>1. 'WooCommerce -> Settings -> General' page OR<br>2. 'Address Settings' tab on this page and uncheck the checkbox labelled - 'Use Default Woocommerce Store Address'<br><br>For further help, please contact support!";
            } elseif ($issue === PluginHealthHelper::ATTR_CARRIER_SERVICES && get_transient(PluginHealthHelper::ERROR_CARRIERS_NOT_ENABLED)) {
                $errorMessage = "<b>" . PluginHealthHelper::getDisplayName($issue) . "</b> are NOT ENABLED. Enable at least one carrier service to show live shipping rates from eShipper.";
            } else {
                // Default error message shown when other issues could not be fixed.
                $errorMessage = "The issue with <b>" . PluginHealthHelper::getDisplayName($issue) . "</b> could NOT be fixed automatically. <br>Please try <b>re-installing</b> (deactivate, delete & install) the plugin to fix the issue or contact support if it persists";
            }
        } else {
            // Error message shown when 'Verify' button is pressed. (Fix was not requested)
            $errorMessage = "There are issues with <b>" . PluginHealthHelper::getDisplayName($issue) . "</b>. Use the 'Fix' button to repair it.";
        }

        $result = [
            'statusCode' => 412,
            'msg' => $errorMessage,
            'data' => $data,
        ];

        // Return Error Response
        echo json_encode($result);
        die();
    }

    function plugin_health_db_update()
    {
        $update = false;
        try {
            // Log the activity
            wc_get_logger()->debug('Attempting to create plugin health table', ['source' => 'eshipper']);

            // Attempt to create plugin health table
            $update = PluginHealthHelper::createEshipperPluginHealthTable();
        } catch (Exception $e) {
            wc_get_logger()->error(
                'ERROR creating plugin health table: [CODE]: ' . $e->getCode() . ' [ERROR] - ' . print_r($e->getMessage(), true),
                ['source' => 'eshipper']
            );
        }

        if ($update) {
            $statusCode = 200;
            $msg = 'Database Update is successful!';

            wc_get_logger()->debug('Successfully created plugin health table.', ['source' => 'eshipper']);

            // Validate Plugin health to populate current state of the plugin
            PluginHealthHelper::validatePluginHealth();
        } else {
            $statusCode = 412;
            $msg = 'Could not update database, something went wrong while processing your request. Please contact support to fix the issue.';

            wc_get_logger()->error('Failed to create plugin health table.', ['source' => 'eshipper']);
        }

        $result = [
            'statusCode' => $statusCode,
            'msg' => $msg,
        ];

        // Return Error Response
        echo json_encode($result);
        die();
    }

    function eshipper_health_check_admin_notice()
    {
        require_once(ABSPATH . 'wp-admin/includes/plugin.php');

        $pluginImage = ESHIPPER_PLUGIN_URL . 'img/eShipper.png';
        $imageHtml = '<b>
                <img src=' . $pluginImage . ' alt="eShipper" border="0" height="30" style="display: inline-block; vertical-align: middle;"/>
                <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
            </b><br>';
        // Perform health checks only if the plugin is active
        // If the plugin is not active, show the admin notice to prompt the user to activate it.
        if (is_plugin_active(plugin_basename(ESHIPPER_PLUGIN_FILE))) {
            // NOTE - If PHP version is less than 8.0, instead of using PluginHealth (which requires >= 8.0), we will directly communicate with
            // the DB
            if (version_compare(phpversion(), '8.0', '<')) {
                global $wpdb;
                // Get the domain url from access token table to validate if the plugin is authenticated
                $domainUrl = $wpdb->get_var("SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1");
                // If not authenticated, show an admin notice to enable the user to authenticate again
                if (empty($domainUrl)) {
                    // Show notice
                    echo '<div class="notice notice-error is-dismissible">
              <p> ' . $imageHtml . '
              eShipper Plugin is active but NOT connected to eShipper. <br>
              <b>Click <a id="eshipper-reauth" href="">here</a> to authenticate and connect.</b></p>
             </div>';
                }
            } else {
                // Check if the plugin is authenticated with eshipper backend
                if (!PluginHealthHelper::validateAuth()) {
                    // set eshipper activation as false
                    delete_option('eshipper_plugin_activation');

                    // Show notice
                    echo '<div class="notice notice-error is-dismissible">
              <p> ' . $imageHtml . '
              eShipper Plugin is NOT authenticated properly. eShipper services will not work until you fix this problem.<br>
              <b>Click <a id="eshipper-reauth" href="">here</a> to fix.</b></p>
             </div>';
                } elseif (!PluginHealthHelper::validatePluginHealth()) {
                    // Check the health of the plugin
                    // This performs validations on various parameters to determine proper functioning of eshipper plugin

                    // Settings link
                    $settingsLink = pluginLifeCycle::getEshipperSettingsLink();

                    echo '<div class="notice notice-warning is-dismissible">
              <p> ' . $imageHtml . '
              There are issues in eShipper Commerce plugin configuration.<br>
              <b>Click <a href="' . $settingsLink . '">here</a> to resolve them.</b></p>
             </div>';
                }
            }
        } else {
            echo '<div class="notice notice-warning is-dismissible">
          <p> ' . $imageHtml . '
          You have not yet activated eShipper Commerce plugin. Activate the plugin NOW to avail shipping services from eShipper!</p>
         </div>';
        }
    }

    function es_select_products()
    {
        $results = [];

        // If no data in post request, return error
        if (isset($_POST['formdata'])) {
            // Get the post data
            $formData = $_POST['formdata'];

            $search = isset($formData['search']) ? $formData['search'] : '';
            $page = isset($formData['page']) ? $formData['page'] : 1;

            $products = ShippingCalculator::searchProductsByName($search, $page);

            if (!empty($products) && is_array($products)) {
                foreach ($products as $product) {
                    /* @var $product \WC_Product */
                    $results[] = [
                        'id' => $product->get_id(),
                        'text' => $product->get_name() . ' (sku- ' . $product->get_sku() . ')',
                        'price' => round($product->get_price(), 2),
                    ];
                }
            }
        }

        $response = [
            'results' => $results,
            'pagination' => ['more' => false],
        ];

        echo json_encode($response);
        die();
    }

    function es_select_country_states()
    {
        wc_get_logger()->debug('SC: Request received for States', ['source' => 'eshipper']);

        $data = [];

        // If no data in post request, return error
        if (isset($_POST['formdata']) && isset($_POST['formdata']['country_code'])) {
            $country = $_POST['formdata']['country_code'];
            wc_get_logger()->debug('SC: Fetching states for country - ' . $country, ['source' => 'eshipper']);

            $states = (new WC_Countries())->get_states($country);

            if (!empty($states)) {
                foreach ($states as $stateCode => $stateName) {
                    $data[] = [
                        'code' => $stateCode,
                        'name' => $stateName,
                    ];
                }
            }
        }

        $response = json_encode([
            'data' => $data,
        ]);

        wc_get_logger()->debug('SC: Response sent for States - ' . $response, ['source' => 'eshipper']);

        echo $response;
        die();
    }

    function get_rates_for_shipping_calculator()
    {
        wc_get_logger()->debug('SC: Request received for Shipping calculator', ['source' => 'eshipper']);

        // If no data in post request, return error
        if (!isset($_POST['formdata'])) {
            wc_get_logger()->error('SC: No form data present', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Something is not right here. Please contact support to fix the issue.',
            ]);
            die();
        }

        // Get the post data
        $formData = $_POST['formdata'];

        // Abort if no products present in the request
        // Extract product-ids from product rows input and checking empty IDs because there can be an empty product row in the input
        if (empty($productRequest = $formData['products']) || empty($productIds = array_filter(array_column($productRequest, 'id')))) {
            wc_get_logger()->error('SC: No products present in the request', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Please select at least one Product.',
            ]);
            die();
        }
        wc_get_logger()->debug('SC: ' . count($productIds) . ' products present in the request', ['source' => 'eshipper']);

        // Validate address. If no valid destination address in the request, abort.
        $shippingAddress = $formData['shipping_address'];
        if (empty($shippingAddress) ||
            empty($shippingAddress['es-sc-address-line-1']) ||
            empty($shippingAddress['es-sc-address-city']) ||
            empty($shippingAddress['es-sc-address-state']) ||
            empty($shippingAddress['es-sc-address-country']) ||
            empty($shippingAddress['es-sc-address-zip'])
        ) {
            wc_get_logger()->error('SC: Invalid address', ['source' => 'eshipper']);

            echo json_encode([
                'statusCode' => 412,
                'msg' => 'Please provide a valid Shipping Address and fill the required fields',
            ]);
            die();
        }


        // Get products from DB with product ids
        $productObjects = ShippingCalculator::getProductsById($productIds);

        // Reformat product objects into array as -
        // ['{id}' => {object}]
        $products = [];
        if (is_array($productObjects)) {
            wc_get_logger()->debug('SC: ' . count($productObjects) . ' products found in db', ['source' => 'eshipper']);

            foreach ($productObjects as $product) {
                /* @var $product \WC_Product */
                $products[$product->get_id()] = $product;
            }
        }

        // Now set the product data as required by ShippingCalculator::calculateShipping()
        $productData = [];
        foreach ($productRequest as $product) {
            if (empty($product['id'])) {
                continue;
            }
            $productData[] = [
                'object' => $products[$product['id']],
                'quantity' => $product['qty'],
            ];
        }

        wc_get_logger()->debug('SC: Calculating Shipping', ['source' => 'eshipper']);

        // Calculate Shipping
        $response = ShippingCalculator::calculateShipping([
            'products' => $productData,
            'destination' => $shippingAddress,
        ]);

        $response = json_encode($response, JSON_UNESCAPED_SLASHES);

        wc_get_logger()->debug('SC Response - ' . var_export($response, true), ['source' => 'eshipper']);

        // Send the response (status handling is already done by ShippingCalculator::calculateShipping())
        echo $response;
        die();
    }

    add_action('rest_api_init', function () {
        register_rest_route('wl/v3', 'uninstall-eshipper-plugin', [
            'methods' => 'DELETE',
            'callback' => 'uninstallEshipperPlugin',
            'permission_callback' => 'eshipper_verify_uninstall_permission',
        ]);
    });

    function eshipper_verify_uninstall_permission(WP_REST_Request $request){

        global $wpdb;

        $headers = $request->get_headers();
        $token   = $headers['x_eshipper_token'][0] ?? '';

        if (empty($token)) {
            return new WP_Error('rest_forbidden', 'Missing authorization token', ['status' => 401]);
        }

        // Verify token exists in DB and is currently active
        $stored = $wpdb->get_var($wpdb->prepare(
            "SELECT access_token FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1 AND access_token = %s LIMIT 1",
            $token
        ));

        if (empty($stored)) {
            return new WP_Error('rest_forbidden', 'Invalid authorization token', ['status' => 401]);
        }

        return true;
    }

    function uninstallEshipperPlugin($request)
    {
        wc_get_logger()->debug('Attempting to deactivate eShipper plugin. Store was detached from eShipper', ['source' => 'eshipper']);

        /**
         * @var WP_REST_Request $request
         */
        // Get request headers
        $all_headers = $request->get_headers();

        $log = json_encode([
            'METHOD' => $request->get_method(),
            'BODY' => $request->get_body(),
            'HEADERS' => $all_headers,
        ], JSON_UNESCAPED_SLASHES);

        wc_get_logger()->debug('Request from eShipper - ' . var_export($log, true), ['source' => 'eshipper']);

        // Check if x-eshipper-token token present in the header.
        if (!isset($all_headers['x_eshipper_token']) || !is_numeric($all_headers['x_eshipper_token'][0])) {
            $responseArray = ['statusCode' => "401", "msg" => "Sorry, you are not authorized to do this event"];

            wc_get_logger()->error('Failed to deactivate eShipper plugin', ['source' => 'eshipper']);

            return new WP_REST_Response($responseArray, 401);
        }

        // Deactivate the plugin
        require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        deactivate_plugins(ESHIPPER_PLUGIN_FILE);

        // If the plugin is still active at this point then return error
        if (is_plugin_active(plugin_basename(ESHIPPER_PLUGIN_FILE))) {
            wc_get_logger()->error(
                'Failed to deactivate eShipper plugin. Please deactivate the plugin directly from your store.',
                ['source' => 'eshipper']
            );

            $responseArray = [
                'statusCode' => "412",
                "msg" => "Failed to deactivate eShipper plugin. Please deactivate the plugin directly from your store.",
            ];

            return new WP_REST_Response($responseArray, 412);
        } else {
            wc_get_logger()->debug('eShipper plugin deactivated successfully. Good bye!', ['source' => 'eshipper']);

            $responseArray = [
                'statusCode' => "200",
                "msg" => "eShipper plugin deactivated successfully!",
            ];

            return new WP_REST_Response($responseArray, 200);
        }
    }

    /*add_action('rest_api_init',function (){
        register_rest_route('wc/wl/v3','mark-order-shipped',[
            'methods' => 'POST',
            'callback' => 'markOrderShipped',
        ]);
    });*/

    //mark the order status to shipped and add order not with tracking details
    function markOrderShipped($request)
    {
        $authTokens = $_GET;
        $requestBody = json_decode($request->get_body(), true);

        if (empty($authTokens['oauth_consumer_key']) || empty($authTokens['oauth_signature']) || empty($authTokens['oauth_signature_method'])) {
            $responseArray = [
                'code' => "woocommerce_rest_cannot_view",
                "message" => "Sorry, you cannot view this resource.",
                'data' => ['status' => 401],
            ];

            return new WP_REST_Response($responseArray, 401);
        }

        if (empty($requestBody['order_id'])) {
            $responseArray = ['code' => "rest_invalid_json", "message" => "Please provide correct order ID", 'data' => ['status' => 400]];

            return new WP_REST_Response($responseArray, 400);
        }

        if (empty($requestBody['tracking_number'])) {
            $responseArray = ['code' => "rest_invalid_json", "message" => "Please provide correct tracking number", 'data' => ['status' => 400]];

            return new WP_REST_Response($responseArray, 400);
        }

        if (empty($requestBody['tracking_provider'])) {
            $responseArray = [
                'code' => "rest_invalid_json",
                "message" => "Please provide correct tracking provide name",
                'data' => ['status' => 400],
            ];

            return new WP_REST_Response($responseArray, 400);
        }

        $orderId = $requestBody['order_id'];
        $trackingNumber = $requestBody['tracking_number'];
        $trackingProviderName = $requestBody['tracking_provider'];

        $order = wc_get_order($orderId);

        //check if order id is valid or not
        if (!$order) {
            $responseArray = ['code' => "woocommerce_rest_shop_order_invalid_id", "message" => "Invalid order ID", 'data' => ['status' => 404]];

            return new WP_REST_Response($responseArray, 404);
        }

        $note = __("Order was shipped with $trackingProviderName and tracking number is: $trackingNumber");

        //update order status to "shipped"
        $order->update_status('shipped', '');

        //add order note
        $order->add_order_note($note);

        $responseArray = [
            'code' => "woocommerce_rest_shop_order_updated",
            "message" => "Order status set to SHIPPED successfully",
            'data' => ['status' => 200],
        ];

        return new WP_REST_Response($responseArray, 200);
    }

    /*add_action('rest_api_init',function (){
        register_rest_route('wc/wl/v3','mark-order-fulfilled',[
            'methods' => 'POST',
            'callback' => 'markOrderFulfilled',
        ]);
    });*/

    //mark the order status to completed
    function markOrderFulfilled($request)
    {
        $authTokens = $_GET;
        $requestBody = json_decode($request->get_body(), true);

        if (empty($authTokens['oauth_consumer_key']) || empty($authTokens['oauth_signature']) || empty($authTokens['oauth_signature_method'])) {
            $responseArray = [
                'code' => "woocommerce_rest_cannot_view",
                "message" => "Sorry, you cannot view this resource.",
                'data' => ['status' => 401],
            ];

            return new WP_REST_Response($responseArray, 401);
        }

        if (empty($requestBody['order_id'])) {
            $responseArray = ['code' => "rest_invalid_json", "message" => "Please provide correct order ID", 'data' => ['status' => 400]];

            return new WP_REST_Response($responseArray, 400);
        }

        $orderId = $requestBody['order_id'];

        $order = wc_get_order($orderId);

        //check if order id is valid or not
        if (!$order) {
            $responseArray = ['code' => "woocommerce_rest_shop_order_invalid_id", "message" => "Invalid order ID", 'data' => ['status' => 404]];

            return new WP_REST_Response($responseArray, 404);
        }

        //update order status to "completed"
        $order->update_status('completed', '');

        $responseArray = [
            'code' => "woocommerce_rest_shop_order_updated",
            "message" => "Order status set to COMPLETED successfully",
            'data' => ['status' => 200],
        ];

        return new WP_REST_Response($responseArray, 200);
    }

    /*add_action('rest_api_init',function (){
        register_rest_route('wc/wl/v3','mark-order-failed',[
            'methods' => 'POST',
            'callback' => 'markOrderFailed',
        ]);
    });*/

    //mark the order status to failed
    function markOrderFailed($request)
    {
        $authTokens = $_GET;
        $requestBody = json_decode($request->get_body(), true);

        if (empty($authTokens['oauth_consumer_key']) || empty($authTokens['oauth_signature']) || empty($authTokens['oauth_signature_method'])) {
            $responseArray = [
                'code' => "woocommerce_rest_cannot_view",
                "message" => "Sorry, you cannot view this resource.",
                'data' => ['status' => 401],
            ];

            return new WP_REST_Response($responseArray, 401);
        }

        if (empty($requestBody['order_id'])) {
            $responseArray = ['code' => "rest_invalid_json", "message" => "Please provide correct order ID", 'data' => ['status' => 400]];

            return new WP_REST_Response($responseArray, 400);
        }

        $orderId = $requestBody['order_id'];

        $order = wc_get_order($orderId);

        //check if order id is valid or not
        if (!$order) {
            $responseArray = ['code' => "woocommerce_rest_shop_order_invalid_id", "message" => "Invalid order ID", 'data' => ['status' => 404]];

            return new WP_REST_Response($responseArray, 404);
        }

        //update order status to "failed"
        $order->update_status('failed', '');

        $responseArray = [
            'code' => "woocommerce_rest_shop_order_updated",
            "message" => "Order status set to FAILED successfully",
            'data' => ['status' => 200],
        ];

        return new WP_REST_Response($responseArray, 200);
    }

    /*Called by ajax on submit from deactivation form*/
    function deactivation_feedback()
    {
        //TODO::Add feedback API when provided
        $response = ['response' => "success", 'httpResponseCode' => 200];
        echo json_encode($response);
        die;

        $requestData = [];
        $requestData['reason'] = sanitize_text_field($_POST['reason']);
        $requestData['additional_info'] = sanitize_text_field($_POST['additional_info']);

        //return if parameters are not correct
        if (!isset($_POST['reason']) || $_POST['reason'] == '' || $_POST['reason'] == 'undefined' || $_POST['reason'] == null) {
            echo "Please select any reason";
            die();
        }

        //call keycloak authentication api
        $deactivationFeedback = new eshipperCalls();
        $deactivationFeedback->sendFeedback($requestData);
    }

    add_action('wp_ajax_deactivation_feedback', 'deactivation_feedback');

    /*
     * Function call at the time of activation
     */
    register_activation_hook(__FILE__, ['pluginLifeCycle', 'on_plugin_activation']);

    //init hook
    add_action('init', 'add_eshipper_login_popup');

    //add_eshipper_login_popup function hooked to init
    function add_eshipper_login_popup()
    {
        if (is_admin() && get_option('eshipper_plugin_activation') == 'just-activated-eshipper-plugin') {
            delete_option('eshipper_plugin_activation'); ?>
            <button id="show_popup_eshipper" style="display: none" data-name="show_eshipper_popup">Show Popup</button>
            <?php
        }
    }

    /*Called by ajax on submit from popup*/
    function keycloak_authentication()
    {
        //validate request parameters
        $validateParameters = 1;
        $requestData = [];
        $msg = '';
        if (isset($_POST['formdata']) && is_array($_POST['formdata'])) {
            foreach ($_POST['formdata'] as $k => $formdata) {
                //check for empty or null values
                if ($formdata['value'] == '' || $formdata['value'] == 'undefined' || $formdata['value'] == 'null' || $formdata['value'] == null) {
                    $validateParameters = 0;
                    break;
                }

                // Validate eShipper's domain (this check is also applied in js hence the code below is a fail safe)
                if ($formdata['name'] === 'domain_url' && !str_contains($formdata['value'], 'eshipper.com')) {
                    $validateParameters = 0;
                    $msg = 'Invalid Domain URL. Please enter the correct eshipper domain';
                    break;
                }

                $key = $formdata['name'];
                $val = $formdata['value'];
                $requestData[$key] = $val;
            }
        }

        //return if parameters are not correct
        if ($validateParameters == 0) {
            echo json_encode([
                'statusCode' => 412,
                'msg' => !empty($msg) ? $msg : 'The credentials you entered are incorrect. Please provide correct data.',
            ]);
            die();
        }

        //call eShipper Bridge authentication API
        $eshipperAuthentication = new eshipperCalls();
        $response = $eshipperAuthentication->keycloakAuthentication($requestData);
        echo json_encode($response);
        die;
    }

    //add new order status  - Shipped
    add_filter('init', 'wpex_wc_register_post_statuses');
    function wpex_wc_register_post_statuses()
    {
        register_post_status('wc-shipped', [
            'label' => _x('Shipped', 'WooCommerce Order status', 'text_domain'),
            'public' => true,
            'exclude_from_search' => false,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop('Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>'),
        ]);
    }

    add_filter('wc_order_statuses', 'wpex_wc_add_order_statuses');
    function wpex_wc_add_order_statuses($order_statuses)
    {
        $order_statuses['wc-shipped'] = _x('Shipped', 'WooCommerce Order status');

        return $order_statuses;
    }

    add_filter('wc_order_statuses', 'add_shipped_to_order_statuses');
    function add_shipped_to_order_statuses($order_statuses)
    {
        $new_order_statuses = [];
        // add new order status after Completed
        foreach ($order_statuses as $key => $status) {
            $new_order_statuses[$key] = $status;
            if ('wc-completed' === $key) {
                $new_order_statuses['wc-shipped'] = __('Shipped', 'WooCommerce Order status');
            }
        }

        return $new_order_statuses;
    }


    /*
     *
     * Function call at the time of deactivation
     */

    register_deactivation_hook(__FILE__, ['pluginLifeCycle', 'on_plugin_deactivation']);
} else {
    //show admin notice if woocommerce plugin is not installed or active.
    add_action(
        'admin_notices',
        function () {
            $pluginImage = plugin_dir_url(__FILE__) . 'img/eShipper.png';
            echo '<div class="notice notice-error is-dismissible">
                  <p><b><img src=' . $pluginImage . ' alt="eShipper Commerce" border="0" height="30" /></b><br>
                  eShipper requires the WooCommerce plugin to be installed and active. You can download <a href="https://wordpress.org/plugins/woocommerce/" target="_blank">WooCommerce</a> here.</p>
                 </div>';

            deactivate_plugins(__FILE__);
        }
    );

    return;
}
?>
