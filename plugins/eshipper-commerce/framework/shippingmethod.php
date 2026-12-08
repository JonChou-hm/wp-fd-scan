<?php

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Class eshipper_shippingmethod
 * Main Shipping Method Webservice Class
 */
class eshipper_shippingmethod extends WC_Shipping_Method
{

	/**
	 * @var int
	 */
	public $instance_id = 0;

	/**
	 * @var mixed
	 */
	public $options;

	/**
	 * @param int $instance_id
	 */
    public function __construct($instance_id = 0)
    {
        parent::__construct($instance_id);
        $this->init();
    }

	/**
	 * @return void
	 */
    public function init()
    {
        $this->id = 'woocommerce_eshipper';
        $this->method_title = $this->get_resource('method_title');
        $this->method_description = $this->get_resource('method_description');
        $this->supports = ['shipping-zones', 'settings', 'instance-settings']; // 'instance-settings-modal'

        $default_options = (object)[
            'enabled' => 'no',
            'title' => $this->method_title,
            'api_user' => '',
            'api_key' => '',
            'account' => '',
            'contractid' => '',
            'source_postalcode' => '',
            'mode' => 'live',
            'prefer_service' => false,
            'geolocate_origin' => true,
            'geolocate_limit' => false,
            'packagetype' => '',
            'packing_method' => '',
            'max_box' => false,
            'limit_rates' => '',
            'limit_prefer_delivery' => false,
            'limit_same_delivery' => false,
            'delivery' => '',
            'delivery_guarantee' => false,
            'delivery_label' => '',
            'margin' => '',
            'margin_value' => '',
            'service_margin' => [],
            'exchange_rate' => '',
            'packageweight' => floatval('0'),
            'boxes_enable' => false,
            'boxes_switch' => true,
            'lettermail_enable' => false,
            'altrates_enable' => false,
            'rules_enable' => false,
            'volumetric_weight' => true,
            'product_shipping_options' => true,
            'weight_only_enabled' => true,
            'shipping_tracking' => true,
            'email_tracking' => true,
            'log_enable' => false,
            'lettermail_limits' => false,
            'lettermail_maxlength' => '',
            'lettermail_maxwidth' => '',
            'lettermail_maxheight' => '',
            'lettermail_override_weight' => false,
            'lettermail_packageweight' => '',
            'lettermail_exclude_tax' => false,
            'tracking_icons' => true,
            'tracking_action_email' => '',
            'tracking_action_customer' => '',
            'tracking_dateformat' => '',
            'display_required_notice' => true,
            'shipments_enabled' => true,
            'shipment_mode' => 'dev',
            'shipment_log' => false,
            'api_dev_url' => 'https://dev.eshipper.com',
            'api_dev_user' => '',
            'api_dev_key' => '',
            'display_units' => 'cm',
            'display_weights' => 'kg',
            'delivery_format' => '',
            'availability' => '',
            'availability_countries' => '',
            'tracking_template' => '',
            'template_package' => true,
            'template_customs' => true,
            'shipment_hscodes' => false,
            'legacytracking' => true,
            'altrates_defaults' => false,
            'altrates_weight' => '',
            'altrates_length' => '',
            'altrates_width' => '',
            'altrates_height' => '',
        ];
        $default_options->volumetric_weight = $this->get_resource('volumetric_weight_default');
        $this->options = get_option('woocommerce_eshipper', $default_options);
        $this->options = (object)array_merge((array)$default_options, (array)$this->options); // ensure all keys exist, as defined in default_options.
        $this->enabled = $this->options->enabled;
        $this->title = $this->options->title;
        // Display Units (only in/lb and cm/kg supported).
        $this->options->display_units = get_option('woocommerce_dimension_unit');
        if (empty($this->options->display_units)) {
            $this->options->display_units = 'cm';
        }
        $this->options->display_weights = get_option('woocommerce_weight_unit');
        if (empty($this->options->display_weights)) {
            $this->options->display_weights = 'kg';
        }
        $this->options->exchange_rate = apply_filters('eshipper_exchange_rate', $this->options->exchange_rate);
        // Filter to set packing method (Boxpacking is default)
        $this->options->packing_method = apply_filters('eshipper_packing_method', $this->options->packing_method);
        $this->options->boxes_switch = apply_filters('eshipper_boxes_switch', $this->options->boxes_switch);
        // Deprecated
        $this->availability = $this->options->availability; // used by parent class WC_Shipping_Method.is_available( array $package )
        $this->countries = !empty($this->options->availability_countries) ? explode(',', $this->options->availability_countries) : [];

        // Actions
        add_action('woocommerce_update_options_shipping_' . $this->id, [&$this, 'process_admin_options']);
        // WPML Method labels
        if (apply_filters('eshipper_wpml_method_labels', true)) {
            $this->wpml_woocommerce_init();
        }
    }

	/**
	 * @param $id
	 *
	 * @return array|bool|int[]|string|string[]|null
	 */
	public function get_resource($id)
	{
		require_once(ESHIPPER_PLUGIN_PATH . '/models/Resources.php');
		return Resources::resource($id);
	}

	/**
	 * @return bool
	 */
    public function process_admin_options()
    {
        // TODO: This is stale code not in use anywhere. Remove this carefully
        global $wpdb;
        require_once(ABSPATH . "wp-admin/includes/upgrade.php");
        $carrier_service_table = $wpdb->prefix . "eshipper_carrier_service_master";

        if (isset($_POST['woocommerce_eshipper_margin_value'])) {
            $this->options->margin_value = floatval(wc_clean($_POST['woocommerce_eshipper_margin_value']));
        }
        if (isset($_POST['woocommerce_eshipper_margin'])) {
            $this->options->margin = floatval(wc_clean($_POST['woocommerce_eshipper_margin']));
        }

        if (isset($_POST['carrier_services']) && is_array($_POST['carrier_services'])) {
            $disableAllServices = "UPDATE $carrier_service_table SET ecsm_is_enabled ='0',updated_time = CURRENT_TIMESTAMP ";
            dbDelta($disableAllServices);
            foreach ($_POST['carrier_services'] as $carrierService) {
                $enableCheckedService = "UPDATE $carrier_service_table SET ecsm_is_enabled ='1',updated_time = CURRENT_TIMESTAMP WHERE ecsm_carrier_id = $carrierService ";
                dbDelta($enableCheckedService);
            }
        }

        return update_option('woocommerce_eshipper', $this->options);
    }

	/**
	 * @return void
	 */
    public function admin_options()
    {
        // security nonce
        wp_nonce_field(plugin_basename(__FILE__), 'eshipper_options_noncename');
        ?>
        <style>
            #wpbody {
                background-color: #f0f0f1;
            }

            .es_inputBox {
                background-color: #ecedf0;
                border-radius: .35rem;
                padding: .8rem;
                width: 400px;
                margin-bottom: 0.1rem !important;
            }

            .es_save_address_button {
                background-color: #31b5c1;
                color: white;
                min-width: 96px;
                font-size: 14px;
                font-weight: 600;
                letter-spacing: .46rem;
                text-transform: uppercase;
                padding: .50rem;
                text-decoration: none;
            }

            .es_save_address_button:hover {
                color: ghostwhite;
            }

            .es_Wrapper {
                max-width: 50%;
                margin: 4px auto 4px 2px;
            }

            .es_form-table td {
                padding: 8px 10px;
            }

            .es_form-table th {
                padding: 2px 10px 2px 0;
            }

            .es_Checkbox-parent {
                border-radius: 6px;
                cursor: pointer;
            }

            ul {
                list-style: none;
            }

            .es_Checkbox-child li {
                margin-bottom: 15px;
            }

            .es_input_box_checkbox {
                margin-left: 2% !important;
            }

            /* Accordion */
            .es_Accordion:after {
                content: '\002B';
                color: #4f5766;
                font-weight: bold;
                float: right;
                margin-left: 25px;
                margin-right: 16px;
                margin-top: 10px;
            }

            .es_Accordion--active:after {
                content: "\2212";
                color: #4f5766;
            }

            .es_Accordion-panel {
                max-height: 0;
                overflow: hidden;
                transition: max-height 0.2s ease-out;
                margin-left: 50px;
            }

            .es_Accordion-panel:last-of-type {
                /*border-bottom: solid 1px #e8e8e8;*/
                /*padding-bottom: 16px;*/
            }

            .es_input_class_label {
                padding: 12px 12px 12px 0;
                display: inline-block;
            }

            .eshipper-settings-content {
                background: #ffffff;
                box-shadow: 0 1px 1px rgba(0, 0, 0, .04);
                border-top: 4px solid #31B5C1;
                padding: 10px;
                margin-top: 10px;
            }

        </style>
        <?php
        // Find active tab
        $current_page = admin_url("admin.php?page=" . $_GET["page"]);
        $showAddressTab = $showCarrierTab = $showShippingCalculatorTab = $showHealthTab = false;
        if (str_contains($current_page, '#eshipper_settings')) {
            $showAddressTab = true;
        } elseif (str_contains($current_page, '#eshipper_services')) {
            $showCarrierTab = true;
        } elseif (str_contains($current_page, '#eshipper_shipping_calculator')) {
            $showShippingCalculatorTab = true;
        } else {
            $showHealthTab = true; // By default, we will show plugin health tab
        }
        $activeTabClass = 'nav-tab-active';
        $hiddenTabClass = 'eshipper_hidden';
        ?>
        <div class="eshipper-settings-content">
            <h2 style="display: block;">
                <img alt="eShipper" height="35" style="display: inline-block; vertical-align: middle;"
                     src="<?php echo ESHIPPER_PLUGIN_URL . 'img/eShipper.png'; ?>"/>
                <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
            </h2>
            <div id="eshipper_tabs" class="nav-tab-wrapper woo-nav-tab-wrapper" style="margin-bottom: 0">
                <a href="#eshipper_settings" class="nav-tab <?php if ($showAddressTab) {
                    echo $activeTabClass;
                } ?>" id="eshipper_settings_tab">
                    <?php _e('Settings', 'woocommerce-eshipper') ?>
                </a>
                <a href="#eshipper_services" class="nav-tab <?php if ($showCarrierTab) {
                    echo $activeTabClass;
                } ?>" id="eshipper_services_tab">
                    <?php _e('Carrier Services', 'woocommerce-eshipper') ?>
                </a>
                <a href="#eshipper_shipping_calculator" class="nav-tab <?php if ($showShippingCalculatorTab) {
                    echo $activeTabClass;
                } ?>" id="eshipper_shipping_calculator_tab">
                    <?php _e('Shipping Calculator', 'woocommerce-eshipper') ?>
                </a>
                <a href="#eshipper_health" class="nav-tab <?php if ($showHealthTab) {
                    echo $activeTabClass;
                } ?>" id="eshipper_health_tab">
                    <?php _e('Plugin Health', 'woocommerce-eshipper') ?>
                </a>
            </div>

            <div class="eshipper_panel <?php if (!$showAddressTab) {
                echo $hiddenTabClass;
            } ?>" id="eshipper_settings">
                <div class="es-row">
                    <div class="es-col">
                        <div class="es-table-container">
                            <table class="es_health_table" id="eshipper-address-settings-table">
                                <thead>
                                <tr>
                                    <th colspan="2">
                                        <h3>Store Address</h3>
                                    </th>
                                </tr>
                                <tr>
                                    <td colspan="2">
                                        <p>
                                            If 'Use Default' is enabled, eShipper will use your store address from 'WooCommerce -> Settings ->
                                            General'.
                                            <br>You can disable this field and enter a custom store address to use for shipping.
                                        </p>
                                    </td>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_use_default">
                                            Use Default (Woocommerce Store Address)
                                        </label>
                                    </td>
                                    <td>
                                        <input type="checkbox" id="woocommerce_eshipper_shipping_address_use_default"
                                               name="woocommerce_eshipper_shipping_address_use_default">
                                    </td>
                                </tr>

                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_line_1">Address Line 1</label><span
                                            class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input type="text" id="woocommerce_eshipper_shipping_address_line_1"
                                               name="woocommerce_eshipper_shipping_address_line_1" class="es-table-form-input" required>
                                    </td>
                                </tr>
                                <tr>
                                    <td scope="row" class="titledesc">
                                        <label for="woocommerce_eshipper_shipping_address_line_2">Address Line 2</label>
                                    </td>
                                    <td class="forminp forminp-text">
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_line_2"
                                               name="woocommerce_eshipper_shipping_address_line_2">
                                    </td>
                                </tr>

                                <tr>
                                    <td>
                                        <label for="es-settings-address-country">Country</label><span class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <?php
                                        woocommerce_form_field(
                'es-settings-address-country',
                [
                                                'type' => 'country',
                                                'input_class' => ['es-table-form-input'],
                                                'label' => '',
                                                'placeholder' => __('Select a Country'),
                                                'id' => 'es-settings-address-country',
                                                'required' => true,
                                                'autocomplete' => true,
                                            ]
            );
        ?>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="es-settings-address-state">State/Province</label><span class="es-text-danger"> *</span>
                                        <span id="es-settings-address-state-loader" class="es-d-none es-table-form-loader">
                                                <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                            </span>
                                    </td>
                                    <td>
                                        <select name="es-settings-address-state" id="es-settings-address-state" class="es-table-form-input"
                                                placeholder="Select state / province" required disabled>
                                            <option value="">Select state / province</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_city">City</label><span class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_city"
                                               name="woocommerce_eshipper_shipping_address_city" required>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_zipcode">Zipcode</label><span
                                            class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_zipcode"
                                               name="woocommerce_eshipper_shipping_address_zipcode" required>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_phone">Phone</label>
                                    </td>
                                    <td>
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_phone"
                                               name="woocommerce_eshipper_shipping_address_phone" maxlength="15">
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_email">Email</label>
                                    </td>
                                    <td>
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_email"
                                               name="woocommerce_eshipper_shipping_address_email">
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="woocommerce_eshipper_shipping_address_name">Shipping Name</label>
                                    </td>
                                    <td>
                                        <input class="es-table-form-input" type="text" id="woocommerce_eshipper_shipping_address_name"
                                               name="woocommerce_eshipper_shipping_address_name">
                                    </td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <tr>
                                    <th>
                                        <p id="shipping_save_message_display" class="es-d-none"></p>
                                    </th>
                                    <th>
                                        <button id="es-settings-address-save-button"
                                                class="es-button es-button-primary es-table-footer-submit-btn">
                                            <?php _e('Save', 'woocommerce-eshipper') ?>
                                            <span id="es-settings-address-submit-loader" class="es-d-none es-table-button-loader">
                                                <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                            </span>
                                        </button>
                                    </th>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="es-col">
                        <div class="es-table-container">
                            <table class="es_health_table" id="eshipper-margin-settings-table">
                                <thead>
                                <tr>
                                    <th colspan="2">
                                        <h3>Margin Settings</h3>
                                    </th>
                                </tr>
                                <tr>
                                    <td colspan="2">
                                        <p>Add margin on shipping rates. Your customers will see the cost of shipping for each carrier service as
                                            <b>Shipping Rate + Margin</b>. <br>
                                            You can use either a percentage OR a fixed value to set the margin cost.
                                        </p>
                                    </td>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td>
                                        <label for="es-settings-margin-percentage">
                                            <?php _e('Add Margin Percentage to Shipping Cost (%)', 'woocommerce-eshipper-webservice') ?>
                                        </label>
                                        <span class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input type="number" id="es-settings-margin-percentage" name="es-settings-margin-percentage"
                                               class="es-table-form-input non-negative-number-input"
                                               value="<?= pluginLifeCycle::getMarginPercentage() ?>"
                                               placeholder="Enter a number" min="0" required>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <label for="es-settings-margin-fixed">
                                            <?php _e('Add Fixed Margin Amount to Shipping Cost ($)', 'woocommerce-eshipper-webservice') ?>
                                        </label>
                                        <span class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input type="number" id="es-settings-margin-fixed" name="es-settings-margin-fixed"
                                               class="es-table-form-input non-negative-number-input" value="<?= pluginLifeCycle::getMarginFixed() ?>"
                                               placeholder="Enter a number" min="0" required>
                                    </td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <tr>
                                    <th>
                                        <p id="es-settings-margin-save-message" class="es-d-none"></p>
                                    </th>
                                    <th>
                                        <button id="es-settings-margin-save-button" class="es-button es-button-primary es-table-footer-submit-btn">
                                            <?php _e('Save', 'woocommerce-eshipper') ?>
                                            <span id="es-settings-margin-submit-loader" class="es-d-none es-table-button-loader">
                                            <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                        </span>
                                        </button>
                                    </th>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                        <div class="es-table-container" style="margin-top: 30px;">
                            <table class="es_health_table" id="eshipper-checkout-settings-table">
                                <thead>
                                <tr>
                                    <th colspan="2">
                                        <h3>Checkout Settings</h3>
                                    </th>
                                </tr>
                                <tr>
                                    <td colspan="2">
                                        <p>Manage how the shipping rates are displayed at checkout</p>
                                    </td>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td>
                                        <label for="es-settings-transit-time-display">
                                            <?php _e('Hide transit time (delivery days)', 'woocommerce-eshipper-webservice') ?>
                                        </label>
                                        <span class="es-text-danger"> *</span>
                                    </td>
                                    <td>
                                        <input type="checkbox" id="es-settings-transit-time-display"
                                               name="es-settings-transit-time-display"
	                                        <?= pluginLifeCycle::getTransitTimeDisplay() === 0 ? "checked" : "" ?>
                                               required>
                                    </td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <tr>
                                    <th>
                                        <p id="es-settings-checkout-save-message" class="es-d-none"></p>
                                    </th>
                                    <th>
                                        <button id="es-settings-checkout-save-button"
                                                class="es-button es-button-primary es-table-footer-submit-btn">
			                                <?php _e( 'Save', 'woocommerce-eshipper' ) ?>
                                            <span id="es-settings-checkout-submit-loader" class="es-d-none es-table-button-loader">
                                                <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                            </span>
                                        </button>
                                    </th>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="eshipper_panel <?php if (!$showCarrierTab) {
                echo $hiddenTabClass;
            } ?>" id="eshipper_services">
                <div class="es-row">
                    <div class="es-col">
                        <div class="es-table-container">
                            <table class="es_health_table" id="eshipper-carrier-services-table">
                                <thead>
                                <tr>
                                    <th>
                                        <h3>Manage Carrier Services</h3>
                                    </th>
                                </tr>
                                <tr>
                                    <td>
                                        <p>
                                            Here you can <b>enable or disable</b> the carrier services.<br>
                                            Shipping rates from the carrier services you enable here,
                                            will show up during checkout and in shipping calculator.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
		                                <?php


		                                global $wpdb;
		                                $carrier_master_table = $wpdb->prefix . "eshipper_carrier_service_master";
		                                //Fetch the listing of carrier services from eShipper
                                        // TODO: Performance
		                                $eshippercall = new eshipperCalls();
		                                $response_array = $eshippercall->fetchCarriersList();

		                                // Function call to save the carrier listing in the Woo-Commerce DB
		                                if ($response_array === false) {
			                                echo "<p class='es-text-danger'>Could not connect to EShipper to retrieve Carrier Services.<br>
                    Please re-activate the EShipper Plugin with correct login details.</p>";
		                                } elseif (isset($response_array['msg'])) {
			                                echo "<p class='es-text-danger'>Could not retrieve carrier services from eShipper<br>
                    Error - " . $response_array['msg'] . "</p>";
		                                }
		                                if ($response_array && count($response_array) > 0) {
			                                self::insert_carrier_service($response_array);
		                                }

		                                $fetchAllCarrierServices = $wpdb->get_results("SELECT * FROM $carrier_master_table");
		                                $serviceArrayWithAllDetails = [];
		                                $carrierArrayWithAllDetails = [];
		                                $accordionArray = [];
		                                $enabledServicesCount = 0;
		                                if (!empty($fetchAllCarrierServices)) {
			                                foreach ($fetchAllCarrierServices as $carrierService) {
				                                if ($carrierService->ecsm_carrier_name != '') {
					                                $accordionArray[$carrierService->ecsm_carrier_name][] = $carrierService->ecsm_carrier_id;
					                                $serviceArrayWithAllDetails[$carrierService->ecsm_carrier_id]['ecsm_carrier_id'] = $carrierService->ecsm_carrier_id;
					                                $serviceArrayWithAllDetails[$carrierService->ecsm_carrier_id]['ecsm_service_name'] = $carrierService->ecsm_service_name;
					                                $serviceArrayWithAllDetails[$carrierService->ecsm_carrier_id]['ecsm_is_enabled'] = $carrierService->ecsm_is_enabled;
					                                $serviceArrayWithAllDetails[$carrierService->ecsm_carrier_id]['ecsm_is_deleted'] = $carrierService->ecsm_is_deleted;

					                                if ($carrierService->ecsm_is_enabled == '1') {
						                                $carrierArrayWithAllDetails[$carrierService->ecsm_carrier_name]['is_checked'] = '1';
                                                        $enabledServicesCount++;
					                                } else {
						                                $carrierArrayWithAllDetails[$carrierService->ecsm_carrier_name]['is_checked'] = '0';
					                                }
				                                }
			                                }
		                                }
		                                ?>

	                                    <?php
	                                    $selectAllChecked = 0;
	                                    $selectAllText = "Select All";
	                                    if (count($serviceArrayWithAllDetails) === $enabledServicesCount) {
		                                    $selectAllChecked = 1;
		                                    $selectAllText = "Clear All"; // If all are selected then show 'Unselect'
	                                    }
	                                    ?>
                                        <a id="select-all-carriers" data-selected="<?= $selectAllChecked ?>" style="cursor:pointer;">
                                            <?= $selectAllText ?>
                                        </a><?= " - " . count($carrierArrayWithAllDetails) ?> Carriers

                                        <div style="float: right;">
                                            <p id="es-settings-carrier-services-reset-help-text" class="es-d-none" style="display: inline-block;
                                            margin: 0;">
                                                <i style="border-radius: 100%; padding: 5px 10px; background-color: #2fb5c0; color: #ffffff">i</i>
                                                This will sync carrier services from your eShipper account and the changes here will be reset.
                                            </p>
                                            <button id="es-settings-carrier-services-reset-button"
                                                    class="es-button es-button-secondary" style="margin-right: 15px;">
		                                        <?php _e('Reset', 'woocommerce-eshipper') ?>
                                                <span id="es-settings-carrier-services-reset-loader" class="es-d-none es-table-button-loader">
                                                    <img src='<?= ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                                </span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                </thead>
                                <tbody>

                                <?php
                                if (!empty($accordionArray)) {
                                    foreach ($accordionArray as $carrier => $carrierServices) {
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="es_Checkbox-parent Accordion es_Accordion">
                                                    <input class="material-icons es_input_box_checkbox"
                                                           id="<?= esc_attr((string)$carrier) ?>"
                                                           type="checkbox" <?php echo ($carrierArrayWithAllDetails[$carrier]['is_checked'] == '1') ? "checked" : ''; ?> />
                                                    <label class="es_input_class_label" for="<?= esc_attr((string)$carrier) ?>">
                                                        <?= esc_attr((string)$carrier) ?>
                                                    </label>
                                                </div>

                                                <div class="Accordion-panel es_Accordion-panel">
                                                    <ul class="es_Checkbox-child">
                                                        <?php foreach ($carrierServices as $carrierId) {
                                                            ?>
                                                            <li>
                                                                <input class="material-icons es_carrier_service_setting" name="carrier_services[]"
                                                                       id="es-carrier-<?= $carrierId ?>"
                                                                       value="<?= $carrierId ?>" <?= ($serviceArrayWithAllDetails[$carrierId]['ecsm_is_enabled'] === '1') ? "checked" : ''; ?>
	                                                                <?= ($serviceArrayWithAllDetails[$carrierId]['ecsm_is_deleted'] === '1') ? "disabled" : ''; ?>
                                                                       type="checkbox"/>
                                                                <label for="es-carrier-<?= $carrierId ?>">
                                                                    <?= esc_attr($serviceArrayWithAllDetails[$carrierId]['ecsm_service_name']) ?>
                                                                </label>
	                                                            <?= ($serviceArrayWithAllDetails[$carrierId]['ecsm_is_deleted'] === '1') ? "<span style='color: red'>This service is disabled in your eShipper Account</span>" : ''; ?>
                                                            </li>
                                                        <?php } ?>
                                                    </ul>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php }
                                    }
        ?>
                                </tbody>
                                <tfoot>
                                <tr>
                                    <th>
                                        <p id="es-settings-carrier-services-save-message" class="es-d-none" style="display: inline-block;"></p>

                                        <button id="es-settings-carrier-services-save-button"
                                                class="es-button es-button-primary es-table-footer-submit-btn">
		                                    <?php _e( 'Save', 'woocommerce-eshipper' ) ?>
                                            <span id="es-settings-carrier-services-submit-loader" class="es-d-none es-table-button-loader">
                                                    <img src='<?= ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                                </span>
                                        </button>
                                    </th>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="eshipper_panel <?php if (!$showShippingCalculatorTab) {
                echo $hiddenTabClass;
            } ?>" id="eshipper_shipping_calculator">
                <div class="es-row">
                    <div class="es-col">
                        <div class="es-box es-box-primary">
                            <h3 class="es-text-primary es-text-bold">
                                Calculate Shipping and check live rates from eShipper
                            </h3>
                            <p>This page helps you (the site-admin) check live shipping rates for a set of products and shipping address without
                                having to go through the checkout process.</p>
                            <p>If you are able to see shipping rates on this page after clicking 'Calculate Shipping', this implies that your store is
                                able to receive live rates from eShipper.</p>
                            <p>To ensure shipping rates from eShipper are also visible to your customers on checkout,
                            <ul>
                                <li>- Make sure you have enabled eShipper in your Shipping Zones.</li>
                                <li>- Then verify shipping rates on your customer-checkout page as well.</li>
                            </ul>
                        </div>
                    </div>
                </div>
                <?php
                // Enable Shipping Calculator feature only on PHP v8.0 and above
                $validPhpVersion = false;
        if (version_compare(phpversion(), '8.0', '>=')) {
            $validPhpVersion = true;
        }
        ?>
                <?php if (!$validPhpVersion) { ?>
                    <div class="es-row">
                        <div class="es-col">
                            <div class="es-box es-box-danger">
                                <p>
                                    <span class="es-text-danger es-text-bold">Action Required to view page: </span>
                                    <br>
                                    To view this page, minimum required version of PHP is 8.0
                                    <br>Your site is currently running on PHP version - <span class="es-text-danger"><?= phpversion(); ?></span>
                                    <br>Upgrade your PHP version to experience the latest features.
                                </p>
                                <p class="es-text-primary es-text-bold">Don't worry if you are not able to view this page properly, this does NOT
                                    affect any eShipper services on your store!</p>
                            </div>
                        </div>
                    </div>
                <?php } else { ?>

                    <div class="es-row">
                        <div class="es-col">
                            <div class="es-table-container">
                                <table class="es_health_table es-table-fixed" id="es-sc-product-table">
                                    <thead>
                                    <tr>
                                        <th style="width: 50px; text-align: center">#</th>
                                        <th>Product</th>
                                        <th style="width: 100px;">Quantity</th>
                                        <th style="width: 100px;">Rate</th>
                                        <th style="width: 100px;">Total Price</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <tr class="es-sc-product-row" id="es-sc-first-product-row">
                                        <td style="width: 50px; text-align: center">
                                            <button class="es-button es-button-danger es-text-light es-sc-remove-product-btn">X</button>
                                        </td>
                                        <td class="es-sc-products-select-td">
                                            <select name="products[][id]" class="es-sc-products-select es-table-form-input"
                                                    placeholder="Start typing to search.." required>
                                                <option value=""><?= __('Select a Product') ?></option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" name="products[][qty]" class="es-sc-quantity es-table-form-input" min="1" value=""
                                                   required>
                                        </td>
                                        <td>
                                            <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                                class="es-sc-product-rate" data-value=""></span>
                                        </td>
                                        <td>
                                            <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                                class="es-sc-product-price" data-value=""></span>
                                        </td>
                                    </tr>

                                    <tr class="es-d-none" id="es-sc-sample-product-row">
                                        <td style="width: 50px; text-align: center">
                                            <button class="es-button es-button-danger es-text-light es-sc-remove-product-btn">X</button>
                                        </td>
                                        <td class="es-sc-products-select-td">
                                            <select name="products[][id]" class="es-sc-products-select es-table-form-input"
                                                    placeholder="Start typing to search.." required>
                                                <option value=""><?= __('Select a Product') ?></option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" name="products[][qty]" class="es-sc-quantity es-table-form-input" min="1" value=""
                                                   required>
                                        </td>
                                        <td>
                                            <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                                class="es-sc-product-rate" data-value=""></span>
                                        </td>
                                        <td>
                                            <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                                class="es-sc-product-price" data-value=""></span>
                                        </td>
                                    </tr>
                                    </tbody>
                                    <tfoot>
                                    <tr>
                                        <th colspan="2">
                                            <button class="es-button es-button-primary es-text-light" id="es-sc-add-product-btn">Add Item</button>
                                        </th>
                                        <th colspan="2" style="text-align: right"><?= __('Sub Total', 'woocommerce-eshipper') ?></th>
                                        <th>
                                            <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                                class="es-sc-total-price"></span>
                                        </th>
                                    </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="es-row">
                        <div class="es-col">
                            <div class="es-table-container">
                                <table class="es_health_table" id="es-sc-shipping-address">
                                    <thead>
                                    <tr>
                                        <th colspan="2">
                                            <?= __('Enter Shipping Address', 'woocommerce-eshipper') ?>
                                        </th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <tr>
                                        <td style="width: 30%">
                                            <label for="es-sc-address-line-1">Address Line 1</label><span class="es-text-danger"> *</span>
                                        </td>
                                        <td style="width: 70%">
                                            <input type="text" name="es-sc-address-line-1" id="es-sc-address-line-1" class="es-sc-form-input"
                                                   required>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="es-sc-address-line-2">Address Line 2</label>
                                        </td>
                                        <td>
                                            <input type="text" name="es-sc-address-line-2" id="es-sc-address-line-2" class="es-sc-form-input">
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="es-sc-address-country">Country</label><span class="es-text-danger"> *</span>
                                        </td>
                                        <td>
                                            <?php
                                    woocommerce_form_field(
            'es-sc-address-country',
            [
                                            'type' => 'country',
                                            'input_class' => ['es-sc-form-input'],
                                            'label' => '',
                                            'placeholder' => __('Select a Country'),
                                            'id' => 'es-sc-address-country',
                                            'required' => true,
                                            'autocomplete' => true,
                                        ]
        );
                    ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="es-sc-address-state">State/Province</label><span class="es-text-danger"> *</span>
                                            <span id="es-sc-address-state-loader" class="es-d-none es-table-form-loader">
                                                <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                            </span>
                                        </td>
                                        <td>
                                            <select name="es-sc-address-state" id="es-sc-address-state" class="es-sc-form-input"
                                                    placeholder="Select state / province" required disabled>
                                                <option value="">Select state / province</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="es-sc-address-city">City</label><span class="es-text-danger"> *</span>
                                        </td>
                                        <td>
                                            <input type="text" name="es-sc-address-city" id="es-sc-address-city" class="es-sc-form-input" required>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <label for="es-sc-address-zip">Zip Code</label><span class="es-text-danger">*</span>
                                        </td>
                                        <td>
                                            <input type="text" name="es-sc-address-zip" id="es-sc-address-zip" class="es-sc-form-input" required>
                                        </td>
                                    </tr>
                                    </tbody>
                                    <tfoot>
                                    <tr>
                                        <td colspan="2">
                                            <p class="es-text-small">
                                                Note: Only those countries are available which are allowed in 'Selling Locations' in WooCommerce
                                                Settings.
                                            </p>
                                        </td>
                                    </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                        <div class="es-col">
                            <table class="es_health_table" id="es-sc-shipping-rate-table">
                                <thead>
                                <tr>
                                    <th colspan="2" style="text-align: center">
                                        <button type="button" class="es-button es-button-primary" id="es-sc-submit-btn">
                                            <?= __('Calculate Shipping', 'woocommerce-eshipper') ?>
                                        </button>
                                    </th>
                                </tr>
                                <tr>
                                    <th style="width: 80%">Carrier</th>
                                    <th style="width: 20%">Cost</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr id="es-sc-shipping-placeholder-row">
                                    <td colspan="2">
                                        <div>
                                            <p class="es-text-large es-text-bold">To check live shipping rates:</p>
                                            <ol>
                                                <li>Select products and desired quantity</li>
                                                <li>Enter shipping address</li>
                                                <li>Hit 'Calculate Shipping' button</li>
                                            </ol>
                                        </div>
                                    </td>
                                </tr>
                                <tr id="es-sc-message-row" class="es-d-none">
                                    <td colspan="2">
                                        <div>
                                            <p class="es-text-bold">Error occurred while calculating shipping rates:</p>
                                            <p class="es-text-danger" id="es-sc-message-text"></p>
                                        </div>
                                    </td>
                                </tr>
                                <tr id="es-sc-overlay-row" class="es-d-none">
                                    <td colspan="2" style="position: relative;">
                                        <div class="es-sc-overlay">
                                            <div class="eshipper-preloader">
                                                <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr class="es-d-none" id="es-sc-sample-shipping-rate-row">
                                    <td class="es-sc-shipping-carrier"></td>
                                    <td>
                                        <span class="es-sc-currency"><?= get_woocommerce_currency_symbol() ?></span><span
                                            class="es-sc-shipping-rate"></span>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php } ?>

            </div>

            <div class="eshipper_panel <?php if (!$showHealthTab) {
                echo $hiddenTabClass;
            } ?>" id="eshipper_health">

                <div id="eshipper_health_panel_overlay">
                    <div class="eshipper-preloader">
                        <img src='<?php echo ESHIPPER_PLUGIN_URL . "/img/preloader.gif"; ?>' alt='Please wait...'>
                    </div>
                </div>

                <div class="es-row">
                    <div class="es-col">
                        <div class="es-box es-box-primary">
                            <h3 class="es-text-primary es-text-bold">
                                eShipper Plugin Health<span class="es-text-small">*</span>
                            </h3>
                            <p>This page visualizes various parameters to help you gauge the health of the eShipper Plugin and it's settings</p>
                            <p>The all new eShipper Plugin can now fix issues automatically! You can view, validate & fix most of the issues
                                automatically by just clicking the 'Fix' button against the issue item in the 'Health Check' table.
                            </p>
                            <p><b>Now you can also validate plugin settings!</b> When you make any changes to eShipper's settings, you can validate
                                them by clicking on the 'Verify' button against the related health item and wait for the result. If anything goes
                                wrong, use the 'Fix' button! You can also use this feature to validate any future updates to the eShipper Plugin.
                            </p>
                            <p><b>NOTE: While this page covers most of the common issues that usually occur in the plugin as observed on many
                                    stores like yours, it should be noted that this is not a comprehensive list and some issues are specific to your
                                    WordPress installation which would need manual resolution. For any such issues, please contact <em>eShipper
                                        Support</em>.</b>
                            </p>
                        </div>
                        <hr>
                    </div>
                </div>

                <?php
                // Enable Plugin Health feature only on PHP v8.0 and above
                $validPhpVersion = false;
        if (version_compare(phpversion(), '8.0', '<')) {
            $pluginHealth = null;
        } else {
            $validPhpVersion = true;
            $pluginHealth = PluginHealthHelper::getPluginHealth();
        }
        ?>

                <?php if (empty($pluginHealth)) {
                    // This will be executed when the plugin health table does not exist in the db
                    // Show the user an option to update db, if for any reason table could not be created during install/update.
                    ?>
                    <div class="es-row">
                        <div class="es-col">
                            <div class="es-box es-box-danger">
                                <p>
                                    <span class="es-text-danger es-text-bold">Action Required to view this page: </span>
                                    <br>
                                    <?php if ($validPhpVersion) { ?>
                                        <span>To view this page, a database update is required. Please click the button below to run the
                                        update.</span>
                                    <?php } else { ?>
                                        To view this page, minimum required version of PHP is 8.0
                                        <br>Your site is currently running on PHP version - <span class="es-text-danger"><?= phpversion(); ?></span>
                                        <br>Upgrade your PHP version to experience the latest features.
                                    <?php } ?>
                                </p>
                                <p class="es-text-primary"><b>Don't worry if you are not able to view this page properly, this does NOT affect any
                                        eShipper services on your store!</b></p>

                                <?php if ($validPhpVersion) { ?>
                                    <button class='es-button es-button-primary' id="es-plugin-health-db-update">Update Database</button>
                                    <p class="es-d-none" id="es-plugin-health-db-update-message"></p>
                                    <div class="es-d-none" id="es-plugin-health-db-update-manual">
                                        <p>To resolve this error, follow the steps below - </p>
                                        <ol>
                                            <li>
                                                Copy the WordPress database table prefix from ‘wp-config.php’ file located at the root of the
                                                WordPress installation.
                                                <br><br>
                                                Look for this line and copy the value - <br>
                                                <code>$table_prefix = 'wp_';</code>
                                                <br><br>
                                                Default value is ‘wp_’
                                                <br><br>
                                            </li>
                                            <li>
                                                Run the following MySQL query in the database after replacing ‘wp_’ in
                                                ‘wp_eshipper_plugin_health’ with the prefix obtained in Step 1.<br><br>
                                                <code>
                                                    CREATE TABLE `wp_eshipper_plugin_health` ( `auth` tinyint(1) DEFAULT '0', `access_keys` tinyint(1) DEFAULT '0', `store_address` tinyint(1) DEFAULT '0', `webhooks` tinyint(1) DEFAULT '0', `carrier_services` tinyint(1) DEFAULT '0', `created_time` timestamp NULL DEFAULT CURRENT_TIMESTAMP, `updated_time` timestamp NULL DEFAULT CURRENT_TIMESTAMP );
                                                </code>
                                                <br><br>
                                            </li>
                                            <li>
                                                Come back to this page and hit refresh. The error should be gone, so you will be able to see this page
                                                properly.<br>
                                                If the issue is still not resolved, please contact eShipper support and we'll be happy to help you
                                                out.
                                            </li>
                                        </ol>
                                    </div>
                                <?php } ?>

                            </div>
                        </div>
                    </div>
                <?php } else {
                    // If table exists, then show the plugin health page.
                    // (dev note: closing tag for else is below the following div)
                    ?>

                    <div class="es-row">
                        <div class="es-col es_health_font_size">

                            <div class="es_health_check_chart">
                                <div class="flex-wrapper">
                                    <div class="single-chart">
                                        <svg viewBox="0 0 36 36" class="circular-chart blue" id="health-chart">
                                            <path class="circle-bg"
                                                  d="M18 2.0845
          a 15.9155 15.9155 0 0 1 0 31.831
          a 15.9155 15.9155 0 0 1 0 -31.831"
                                            />
                                            <path class="circle"
                                                  stroke-dasharray="<?php echo $pluginHealth['percentage_health'] ?>, 100"
                                                  d="M18 2.0845
          a 15.9155 15.9155 0 0 1 0 31.831
          a 15.9155 15.9155 0 0 1 0 -31.831"
                                            />
                                            <text x="18" y="20.35" class="percentage"><?php echo $pluginHealth['percentage_health'] . '%' ?></text>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="es-row">
                                <div class="es-col">
                                    <h3>eShipper Plugin Status: <span id="plugin-stats-status"><?php echo $pluginHealth['status']; ?></span>
                                    </h3>

                                    <p>
                                        <b>Issues found: </b> <span id="plugin-stats-issue-count"><?php echo $pluginHealth['issue_count'] ?></span>
                                    </p>

                                    <p>
                                        <b>Last updated at: </b> <span
                                            id="plugin-stats-updated-time"><?php echo $pluginHealth['updated_time']; ?></span>
                                    </p>
                                </div>
                                <div class="es-col">
                                    <button class='es-button es-button-primary' onclick="window.location.reload();">Recheck</button>
                                </div>
                            </div>

	                        <?php
	                        if (OrderUtil::custom_orders_table_usage_is_enabled()) {
		                        // HPOS is enabled
                                // Show a message on the health page for user awareness
                                echo "
                                <div class='es-row'>
                                    <div class='es-col'>
                                    <p>High-Performance Order Storage (HPOS) is enabled. eShipper plugin is fully compatible with HPOS!</p>
                                    </div>
                                </div>
                                ";
	                        }
                                ?>


                            <?php if (!empty($pluginHealth['notice'])) { ?>
                                <div class="es-box es-box-danger" id="health-action-notice">
                                    <p>
                                        <span class="es-text-danger es-text-bold">Action Required: </span>
                                        <span id="health-action-message"><?php echo $pluginHealth['notice']; ?></span>
                                    </p>
                                </div>
                            <?php } ?>
                            <div class="es-box es-box-success" style="display: none;" id="fix-success-message"></div>
                        </div>

                        <div class="es-col">
                            <table class="es_health_table">
                                <thead>
                                <tr>
                                    <th colspan="2">Health Check</th>
                                    <th style="text-align: center">Status</th>
                                    <th style="text-align: center">Action</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $validAuth = $pluginHealth['items'][PluginHealthHelper::ATTR_AUTH];
                    foreach ($pluginHealth['items'] as $item => $health) {
                        $name = PluginHealthHelper::getDisplayName($item);

                        // Insert trigger for auth dialog (this will only be done for auth FIX button)
                        $auth = $item === PluginHealthHelper::ATTR_AUTH && !$validAuth ? "onclick='show_login_popup()'" : "";

                        // When Auth is NOT working, all other buttons except FIX button for Auth, will be disabled.
                        $disabled = $item !== PluginHealthHelper::ATTR_AUTH && !$validAuth ? "disabled title='Please fix Authentication!'" : "";

                        $loaderUrl = ESHIPPER_PLUGIN_URL . '/img/preloader.gif';
                        $loader = "<div class='fix-loader-icon es-d-none' id='$item-fix-loader'>
                                                <img src='$loaderUrl' alt='Please wait...'>
                                            </div>";

                        // Health item status is OK
                        if ($health) {
                            $icon = "<span class='es-text-success' id='$item-status'>OK</span>";
                            // If these items are OK, no action is required
                            if ($item === PluginHealthHelper::ATTR_AUTH) {
                                $action = "";
                            } else {
                                $action = "<button class='es-button es-button-primary fix-health-btn' $disabled $auth data-issue='$item' data-type='verify'>
                                    <span class='btn-text'>Verify</span>
                                    $loader
                               </button>";
                            }
                        } else {
                            $icon = "<span class='es-text-danger' id='$item-status'>X</span>";

                            // If these items are NOT OK, only re-install can fix the problem, hence just display 'Re-install'
                            if ($item === PluginHealthHelper::ATTR_BACKEND_SYNC) {
                                if (!$validAuth) {
                                    $action = "";
                                } else {
                                    $action = "Re-install";
                                }
                            } else {
                                $action = "<button class='es-button es-button-danger fix-health-btn' $disabled $auth data-issue='$item' data-type='fix'>
                                <span class='btn-text'>Fix</span>
                                $loader
                                </button>";
                            }
                        }

                        echo "
                                    <tr>
                                        <td colspan='2'>$name</td>
                                        <td style='text-align: center'>$icon</td>
                                        <td style='text-align: center;'>$action</td>
                                    </tr>
                                    ";
                    }
                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php } ?>

                <div class="es-row" style="margin-top: 50px">
                    <div class="es-col">
                        <hr>
                        <p>
                            <small>
                                * This page is only a visual representation of the eShipper plugin's health and is only meant for reporting purposes.
                                <b> * If you are not able to view this page, it does NOT affect any eShipper services on your store.</b> *
                                To view this page, minimum required PHP
                                version is 8.0
                            </small>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <?php
    }


    /**
     * Return admin options as a html string.
     *
	 * @return string
	 */
    public function get_admin_options_html()
    {
        if ($this->instance_id) {
            $settings_html = 'Configure options.' . $this->instance_id;
        } else {
            $settings_html = 'Global options.';
        }

        return '<table class="form-table">' . $settings_html . '</table>';
    }

	/**
     * Function to store the carrier service listing in the Woo-Commerce DB
	 * @param $response_array
	 *
	 * @return void
	 */
    public function insert_carrier_service($response_array): void
    {
        $providedServicesToUser = [];
        $serviceExistedInDb = [];
        foreach ($response_array as $providedService) {
            $providedServicesToUser[] = $providedService->id;
        }
        global $wpdb;
        require_once(ABSPATH . "wp-admin/includes/upgrade.php");
        $carrier_service_table = $wpdb->prefix . "eshipper_carrier_service_master";
        $fetchAllCarrierServices = $wpdb->get_results("SELECT * FROM $carrier_service_table");
        if (!empty($fetchAllCarrierServices)) {
            foreach ($fetchAllCarrierServices as $carrierService) {
                $serviceExistedInDb[] = $carrierService->ecsm_carrier_id;
                $carrierServiceId = $carrierService->ecsm_carrier_id;
                if (in_array($carrierServiceId, $providedServicesToUser)) {
                    //set ecsm_is_deleted flag to 0

                    //check if service is set to deleted then enable service
                    if ($carrierService->ecsm_is_deleted == '1') {
                        $enableService = "UPDATE $carrier_service_table SET ecsm_is_deleted = '0',updated_time = CURRENT_TIMESTAMP WHERE ecsm_carrier_id = $carrierServiceId";
                        dbDelta($enableService);
                    }
                } else {
                    //set ecsm_is_deleted flag to 1

                    //check if service is not set to deleted then disable service
                    if ($carrierService->ecsm_is_deleted == '0') {
                        $disableService = "UPDATE $carrier_service_table SET ecsm_is_deleted='1',ecsm_is_enabled='0',updated_time = CURRENT_TIMESTAMP WHERE ecsm_carrier_id = $carrierServiceId";
                        dbDelta($disableService);
                    }
                }
            }
        }

        $notExistedServices = array_diff($providedServicesToUser, $serviceExistedInDb);
        if (!empty($notExistedServices)) {
            foreach ($notExistedServices as $notExistedService) {
                $notExistedServiceId = $notExistedService;
                $keyForNonExistedService = array_search($notExistedServiceId, array_column($response_array, 'id'));
                $serviceData = $response_array[$keyForNonExistedService];

                //Insert the carrier service in the db bcoz there is no record with the same carrier id
                if (isset($serviceData->id)) {
                    $carrier_service_table_data = [
                        'ecsm_carrier_id' => $serviceData->id,
                        'ecsm_service_name' => $serviceData->service_name,
                        'ecsm_carrier_name' => $serviceData->service_code,
                    ];
                    $wpdb->insert(
                        $wpdb->prefix . 'eshipper_carrier_service_master',
                        $carrier_service_table_data,
                        [
                            '%d',
                            '%s',
                            '%s',
                        ]
                    );
                }
            }
        }
    }

    /*
     * Main Lookup Rates function
     * Calculate shipping cost based on weight and shipping address
     * Add margin to shipping rate if defined
     *
	 * @param $package
	 *
	 * @return void
	 */
    public function calculate_shipping($package = [])
    {
        global $wpdb;
        $dataToSend = [];
        $packagesDataToSend = [];

        $shippingAddressTable = $wpdb->prefix . "eshipper_shipping_address";
        $shippingAddress = $wpdb->get_results(
            "SELECT * FROM $shippingAddressTable ORDER BY p_id DESC LIMIT 1",
            ARRAY_A // to get associative array of results
        );

        if (!empty($shippingAddress)) {
            // If use default address is set to true, then use woocommerce store address
            // otherwise use saved store address from eshipper settings
            if ($shippingAddress[0]['use_default']) {
                $storeAddress = pluginLifeCycle::getWoocommerceStoreAddess();
            } else {
                $storeAddress = $shippingAddress[0];
            }

            $dataToSend['from'] = [
                'company' => $storeAddress['shipping_name'],
                'address1' => $storeAddress['address_line_1'] . ' ' . $storeAddress['address_line_2'],
                'city' => $storeAddress['city'],
                'state' => $storeAddress['province'],
                'country' => $storeAddress['country'],
                'zip' => $storeAddress['zipcode'],
            ];

            $dataToSend['to'] = [
                'company' => null,
                'address1' => $package["destination"]["address"],
                'city' => $package["destination"]["city"],
                'state' => $package["destination"]["state"],
                'country' => $package["destination"]["country"],
                'zip' => $package["destination"]["postcode"],
            ];
            $dataToSend['currency'] = get_option('woocommerce_currency');
            $dataToSend['unit'] = "METRIC";
            $d = new DateTime('+1day');
            $dataToSend['expectedShipDate'] = $d->format('Y-m-d\Th:i:s');
            $dataToSend['packageType'] = "PACKAGE";
            $shopName = eshipperCalls::extractShopNameFromDomain();
            $dataToSend['storeIdentifier'] = $shopName;

            $weight = 0;
            foreach ($package['contents'] as $item_id => $values) {
                $_product = $values['data'];
                $weight = $_product->get_weight();
                $quantity = $values['quantity'];
                $productsWeight = 0;
                if (isset($weight) && $weight != '') {
                    $productsWeight = $weight;
                }

                $productParentId = $_product->get_parent_id();
                $productId = $_product->get_id();
                if ($productParentId != 0) {
                    $prodId = $productParentId;
                    $prodVariantId = $productId;
                } else {
                    $prodId = $productId;
                    $prodVariantId = 0;
                }
                $packagesDataToSend[] = [
                    'shopifyProductId' => $prodId,
                    'shopifyVariantId' => $prodVariantId,
                    'productId' => $prodId,
                    'variantId' => $prodVariantId,
                    'weight' => round(wc_get_weight($productsWeight, 'kg'), 2),
                    'quantity' => $quantity,
                ];
            }
            $dataToSend['packages'] = $packagesDataToSend;

            $requestData = json_encode($dataToSend);

            //get enabled carrier services
            $enabledCarrierServices = [];
            $shippingCarrierServices = $wpdb->prefix . "eshipper_carrier_service_master";
            $shippingCarrierServices = $wpdb->get_results("SELECT * FROM $shippingCarrierServices WHERE ecsm_is_deleted = 0 AND ecsm_is_enabled = 1");

            if (!empty($shippingCarrierServices)) {
                foreach ($shippingCarrierServices as $carrierService) {
                    //TODO::to be changed with carrierservice id when changed in ratecal api
                    //$enabledCarrierServiceName = preg_replace('/\s+/', '_', $carrierService->ecsm_carrier_name)."_".preg_replace('/\s+/', '_', $carrierService->ecsm_service_name);
                    $enabledCarrierServiceId = preg_replace('/\s+/', '_', $carrierService->ecsm_carrier_id);
                    $enabledCarrierServices[] = $enabledCarrierServiceId;
                }
            }

            //send curl request to keycloak
            $eshipperRateCal = new eshipperCalls();

            $response = $eshipperRateCal->fetchRateList($requestData);

            if ($response && isset($response['response']) && isset($response['httpResponseCode'])) {
                $res = $response['response']->data;
                $httpResponseCode = $response['httpResponseCode'];

                if ($httpResponseCode == 200) {
                    $ratesList = (array)($res);
                    if ($ratesList != null && $ratesList != '') {
                        // List of enabled carrier services
                        $enabledCarrierServices = array_flip($enabledCarrierServices);

                        // Margin calculation
                        $marginPercentage = pluginLifeCycle::getMarginPercentage();
                        $marginFixed = pluginLifeCycle::getMarginFixed();

                        foreach ($ratesList['rates'] as $rates) {
                            $serviceId = $rates->serviceCode;

                            // Check if the serviceId is enabled
                            if (!isset($enabledCarrierServices[$serviceId])) {
                                continue;
                            }

                            if ($marginPercentage > 0) {
                                $rates->totalCharge = round($rates->totalCharge * (1 + $marginPercentage / 100), 2); //Add margin
                            } elseif ($marginFixed > 0) {
                                $rates->totalCharge = round($rates->totalCharge + $marginFixed, 2); //Add margin_value
                            }

                            // Worst case handling
                            $rates->totalCharge = max($rates->totalCharge, 0);

                            // Day/Days logic
	                        $dayText = intval($rates->estTransitDays) > 1 ? 'days' : 'day';
	                        // Show transit time only when it is enabled
	                        $estimatedDeliveryText = pluginLifeCycle::getTransitTimeDisplay() === 0 ? "" :
                                " (" . $rates->estTransitDays . " " . $dayText . ")";

                            $rate = [
                                'id' => str_replace(' ', '_', $serviceId),
                                'label' => $rates->carrierName . "-" . $rates->serviceName . $estimatedDeliveryText,
                                'cost' => $rates->totalCharge,
                                'meta_data' => [
                                    'carrierName' => $rates->carrierName,
                                    'serviceName' => $rates->serviceName,
                                    'serviceCode' => $serviceId,
                                ],
                            ];
                            $this->add_rate($rate);
                        }
                    }
                }
            }
        }
    }

	/**
	 * @return void
	 */
    public function wpml_woocommerce_init()
    {
        global $sitepress, $woocommerce_wpml;
        if (isset($sitepress) && isset($woocommerce_wpml)) { // only when delivery dates are there.  && !empty($this->options->delivery)
            // WPML translates Method labels but unfortunately, Delivery dates are in them!
            // This will override the filter, so that this plugin's labels can be skipped from being translated.
            remove_filter('woocommerce_package_rates', [$woocommerce_wpml->shipping, 'translate_shipping_methods_in_package']);
            //add_filter('woocommerce_package_rates', array($this, 'translate_shipping_methods_in_package'));
        }
    }
}
