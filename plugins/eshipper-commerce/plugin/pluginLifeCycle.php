<?php
/*
 Plugin Installation class
 */

require_once(ESHIPPER_PLUGIN_PATH . '/plugin/PluginHealthHelper.php');

class pluginLifeCycle
{
    /**
     * Function call at the time of activation of eShipper plugin
     * @return void
     */
    public static function on_plugin_activation()
    {
        // Set a transient so that we know we've just activated the plugin
        // only when update is not already set
        // This is done so that after update the user is not prompted for authentication
        if (!get_transient('wp_eshipper_updated')) {
            add_option('eshipper_plugin_activation', 'just-activated-eshipper-plugin');
            set_transient('wp_eshipper_activated', 1);
        }

        // Create all required tables for the plugin
        self::updateDB();
    }

    /**
     * Create/update all required tables for the plugin
     * @return void
     */
    public static function updateDB()
    {
        // All methods called here use dbDelta to create/update the tables
        // and hence always contain the latest structure of the table
        self::createEshipperAccessTokensTable();
        self::createEshipperCarrierServicesTable();
        self::createEshipperShippingAddressTable();

        if (version_compare(phpversion(), '8.0', '>=')) {
            PluginHealthHelper::createEshipperPluginHealthTable();
        }
    }

    public static function updateTable($table, $query)
    {
        wc_get_logger()->debug("Attempting to create table - $table", ['source' => 'eshipper']);

        require_once(ABSPATH . "wp-admin/includes/upgrade.php");
        $queryResult = dbDelta($query);

        wc_get_logger()->debug("Query Result - \n" . var_export($queryResult, true), ['source' => 'eshipper']);

        // Check if table exists at this point before proceeding.
        global $wpdb;
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            wc_get_logger()->error("Could not create table - $table", ['source' => 'eshipper']);
            return false;
        }

        wc_get_logger()->debug("Successfully created table - $table", ['source' => 'eshipper']);
        return  true;
    }

    /**
     * Performs required activities after successful authentication with EShipper
     *
     * @param string $domain
     * @param string $shopName
     * @param string $username
     * @param string $password
     * @return bool
     */
    public static function postLoginActivities($domain, $shopName, $username, $password)
    {
        // Store access token
        $auth = self::storeAccessTokens($domain, $username, $password);

        // Copy store address
        $address = self::initStoreAddressFromWoocommerce();

        // Retrieve and store carrier services
        $carriers = self::addCarrierServices();

        // Create webhooks
        $webhooks = self::createEshipperWebhooks($domain, $shopName);

        // Returns true only if all the activities are performed successfully
        return $auth && $address && $carriers && $webhooks;
    }

    public static function createWooCommerceApiKeys()
    {
        // Creating the consumer key and consumer secret for woocommerce API hits
        $consumer_key = 'ck_' . wc_rand_hash();
        $consumer_secret = 'cs_' . wc_rand_hash();

        /*
        * Creation the Woo-commerce REST API access tokens starts
        */
        global $wpdb;
        //delete all the previously present key with description "eShipper Development keys"
        $wpdb->query("DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description = 'eShipper Development Keys'");

        $current_user = wp_get_current_user();
        $user_id = $current_user->ID;
        $description = "eShipper Development Keys";
        $permissions = "read_write";
        $data = [
            'user_id' => $user_id,
            'description' => $description,
            'permissions' => $permissions,
            'consumer_key' => wc_api_hash($consumer_key),
            'consumer_secret' => $consumer_secret,
            'truncated_key' => substr($consumer_key, -7),
        ];
        $wpdb->insert(
            $wpdb->prefix . 'woocommerce_api_keys',
            $data,
            ['%d', '%s', '%s', '%s', '%s', '%s',]
        );

        // Modify data to be returned
        $data['consumer_key'] = $consumer_key;

        return $data;
    }

    /**
     *  Function call at the time of deactivation
     * @return void
     * @throws \Exception
     */
    public static function on_plugin_deactivation()
    {
        /*
        * Removing the wordpress API credentials from the API_key table which were created for eShipper.
        */
        global $wpdb;

        // Get the domain url from access token table
        $domainUrl = $wpdb->get_var("SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1");

        // Before sending deactivation request to eShipper, check if the store is connected
        // This will prevent a loop callbacks when eShipper hits wp rest API to deactivate the plugin.
        if (eshipperCalls::checkIfStoreIsConnected($domainUrl)) {
            //Call the bridge API to delete the store from the eshipper DB.
            (new eshipperCalls())->deactivateAccount();
        }

        $wpdb->query("DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description = 'eShipper Development Keys'");

        // remove wp_options data on deactivation
        // This will delete the following from options table:
        // 'eshipper_version'
        // 'eshipper_shipping_margin_percentage'
        // 'eshipper_shipping_margin_fixed'
        // Any other old eshipper options
        $wpdb->query("DELETE FROM `{$wpdb->prefix}options` WHERE `autoload` = 'yes' AND `option_name` LIKE '%eshipper%'");

        /*
         * Dropping the tables that were created as a part of the plugin life cycle
         */
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}eshipper_access_tokens");
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}eshipper_carrier_service_master");
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}eshipper_shipping_address");
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}eshipper_plugin_health");

        /*
         * Delete all eShipper webhooks(Orders-Create,Update,Delete)
         */
        $eshipperWebhooks = $wpdb->get_results($wpdb->prepare("SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE name IN ('eshipper_order_created','eshipper_order_updated','eshipper_order_deleted','eshipper_product_created','eshipper_product_updated','eshipper_product_deleted')"));
        if (!empty($eshipperWebhooks)) {
            foreach ($eshipperWebhooks as $eshipperWebhook) {
                $webhookId = $eshipperWebhook->webhook_id;
                $webhook = wc_get_webhook($webhookId);
				if ($webhook) {
					$webhook->delete(true);
				}
            }
        }

        // Delete old tables if they still exist
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}eshipper_boxing_services_master");
    }

    /*
     * Creating a table at the time of activation to store the Keycloak access tokens in Woo-Commerce DB
     */
    private static function createEshipperAccessTokensTable()
    {
        global $wpdb;
        $table = $wpdb->prefix . "eshipper_access_tokens";

        $access_tokens_query = " CREATE TABLE $table(
            p_id int(10) NOT NULL AUTO_INCREMENT,
            domain_url varchar(255),
            username varchar(255) ,
            password varchar(255) ,
            currently_active int(10) NOT NULL DEFAULT 0,
            created_time timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_time timestamp,
            PRIMARY KEY (p_id)
        )";

        self::updateTable($table, $access_tokens_query);
    }

    /**
     * Creating a table at the time of activation to store the Eshipper Carrier Services in Woo-Commerce DB
     *
     * @return void
     */
    private static function createEshipperCarrierServicesTable()
    {
        global $wpdb;
        $table = $wpdb->prefix . "eshipper_carrier_service_master";

        $access_tokens_query = " CREATE TABLE $table(
            cl_id int(10) NOT NULL AUTO_INCREMENT,
            ecsm_carrier_id int(10) ,
            ecsm_carrier_name varchar(255) DEFAULT null,           
            ecsm_service_name varchar(255) DEFAULT null,           
            ecsm_is_enabled int(10) NOT NULL DEFAULT '1',
            ecsm_is_deleted int(10) NOT NULL DEFAULT '0', 
            created_time timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_time timestamp,
            PRIMARY KEY (cl_id)
        )";

        self::updateTable($table, $access_tokens_query);
    }

    /*
     * Function to store the Keycloak Access tokens in Woo-Commerce db
     */
    public static function storeAccessTokens($domain_url, $username, $password)
    {
        wc_get_logger()->debug('Attempting to store eshipper access token in DB', ['source' => 'eshipper']);

        global $wpdb;

        try {
            // First delete all the tokens preciously stored, if any
            $wpdb->query("TRUNCATE " . $wpdb->prefix . "eshipper_access_tokens");

            // Insert new token
            $wpdb->insert(
                $wpdb->prefix . 'eshipper_access_tokens',
                [
                    'domain_url' => $domain_url,
                    'username' => $username,
                    'password' => $password,
                    'currently_active' => 1,
                ],
                [
                    '%s',
                    '%s',
                    '%s',
                    '%d',
                ]
            );

            wc_get_logger()->debug('eshipper access token stored successfully in DB', ['source' => 'eshipper']);

            $status = PluginHealthHelper::recordAuthStatus(true);
        } catch (Exception $exception) {
            wc_get_logger()->error(
                'Error while storing eshipper access token in DB - [ERROR] - ' . print_r($exception->getMessage(), true),
                ['source' => 'eshipper']
            );

            $status = PluginHealthHelper::recordAuthStatus(false);
        }

        return $status;
    }

    /**
     * This method is only called ONCE after successful authentication with EShipper
     * to save store address from Woocommerce settings to EShipper settings
     * @return bool
     */
    private static function initStoreAddressFromWoocommerce()
    {
        global $wpdb;

        wc_get_logger()->debug('Attempting to copy store address from woocommerce', ['source' => 'eshipper']);

        try {
            // First delete store address already stored in eshipper table
            $wpdb->query("TRUNCATE " . $wpdb->prefix . 'eshipper_shipping_address');

            $woocomStoreAddress = self::getWoocommerceStoreAddess();

            $wpdb->insert(
                $wpdb->prefix . 'eshipper_shipping_address',
                $woocomStoreAddress,
                ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
            );

            wc_get_logger()->debug('eShipper store address copied successfully from woocommerce ', ['source' => 'eshipper']);

            $status = PluginHealthHelper::recordStoreAddressStatus(true);
        } catch (Exception $exception) {
            wc_get_logger()->error(
                'Error while copying store address from woocommerce - [ERROR] - ' . print_r($exception->getMessage(), true),
                ['source' => 'eshipper']
            );

            $status = PluginHealthHelper::recordStoreAddressStatus(false);
        }

        return $status;
    }

    /**
     * @return array
     */
    public static function getWoocommerceStoreAddess()
    {
        $woocomStoreAddress = [
            'address_line_1' => get_option('woocommerce_store_address'),
            'address_line_2' => get_option('woocommerce_store_address_2'),
            'city' => get_option('woocommerce_store_city'),
            'zipcode' => get_option('woocommerce_store_postcode'),
            'shipping_name' => get_option('woocommerce_email_from_name'),
            'email_id' => get_option('woocommerce_email_from_address'),
        ];

        // The country/state
        $store_raw_country = get_option('woocommerce_default_country');

        // Split the country/state.
        // Woocommerce stores country & province/state in a format like - US:CA
        $split_country = explode(":", $store_raw_country);

        // Country and state separated:
        $store_country = $split_country[0];
        $store_state = $split_country[1] ?? null;

        $woocomStoreAddress['country'] = $store_country;
        $woocomStoreAddress['province'] = $store_state;

        return $woocomStoreAddress;
    }

    /*
     * Function to create the webhooks for orders and products
     */
    public static function createEshipperWebhooks($domain_url, $shopName)
    {
        wc_get_logger()->debug('Attempting to create eshipper webhooks', ['source' => 'eshipper']);

        // First Check & Delete the already existing ones:
        global $wpdb;
        $eshipperWebhooks = $wpdb->get_results($wpdb->prepare("SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE name IN ('eshipper_order_created','eshipper_order_updated','eshipper_order_deleted','eshipper_product_created','eshipper_product_updated','eshipper_product_deleted')"));
        if (!empty($eshipperWebhooks)) {
            foreach ($eshipperWebhooks as $eshipperWebhook) {
                $webhookId = $eshipperWebhook->webhook_id;
                $webhook = wc_get_webhook($webhookId);
				if ($webhook) {
					$webhook->delete(true);
				}
            }
        }

        /*
         * Woo-commerce Webhooks for orders and Products - (create, update and delete)
         */
        //url to send data to eshipper on order/* and product/* events
        $eshipperSyncBaseUrl = $domain_url . '/api/ecommerce/webhook/WO/sync/' . $shopName;
        $eshipperOrderCreatedUrl = $eshipperSyncBaseUrl . '/order-created';
        $eshipperOrderUpdatedUrl = $eshipperSyncBaseUrl . '/order-updated';
        $eshipperOrderDeletedUrl = $eshipperSyncBaseUrl . '/order-deleted';
        $eshipperProductCreatedUrl = $eshipperSyncBaseUrl . '/product-created';
        $eshipperProductUpdatedUrl = $eshipperSyncBaseUrl . '/product-updated';
        $eshipperProductDeletedUrl = $eshipperSyncBaseUrl . '/product-deleted';

        try {
            //order creation webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_order_created'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('order.created'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperOrderCreatedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            //order updation webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_order_updated'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('order.updated'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperOrderUpdatedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            //order deletion webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_order_deleted'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('order.deleted'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperOrderDeletedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            //product create webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_product_created'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('product.created'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperProductCreatedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            //product update webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_product_updated'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('product.updated'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperProductUpdatedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            //product delete webhook
            $webhook = new WC_Webhook();
            $webhook->set_name('eshipper_product_deleted'); // User ID used while generating the webhook payload.
            $webhook->set_user_id(1); // User ID used while generating the webhook payload.
            $webhook->set_topic('product.deleted'); // Event used to trigger a webhook.
            $webhook->set_secret('secret'); // Secret to validate webhook when received.
            $webhook->set_delivery_url($eshipperProductDeletedUrl); // URL where webhook should be sent.
            $webhook->set_status('active'); // Webhook status.
            $webhook->save();

            wc_get_logger()->debug('eshipper webhoooks created successfully', ['source' => 'eshipper']);

            $status = PluginHealthHelper::recordWebhooksStatus(true);
        } catch (Exception $exception) {
            wc_get_logger()->error('Error while creating webhooks. - [ERROR] - ' . print_r($exception->getMessage(), true), ['source' => 'eshipper']);

            $status = PluginHealthHelper::recordWebhooksStatus(false);
        }

        return $status;
    }

    /*
    * Function to send feedback to eShipper
    */
    public function sendDeactivationFeedback($requestData)
    {
        self::on_plugin_deactivation();

        return ['statusCode' => 200, "msg" => "Feedback shared successfully"];


        //TODO::modify request data according to the API

        //get domain url from DB for logged in user
        global $wpdb;
        $eshipperUser = $wpdb->get_results($wpdb->prepare("SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1"));

        if (!empty($eshipperUser)) {
            foreach ($eshipperUser as $user) {
                $domainUrl = $user->domain_url;
            }
        }

        //if domain url present then hit eshipper deactivate api to deactivate account and share feedback and at the same time detach all webhooks and keys
        if (isset($domainUrl)) {
            $eshipperDeactivationCalls = new eshipperCalls();
            $eshipperDeactivationCalls->sendFeedback(json_encode($requestData));
            $eshipperDeactivationCalls->deactivateAccount();
            self::on_plugin_deactivation();
            $responseArray = ['statusCode' => $httpResponseCode, "msg" => "Feedback shared successfully"];

            return $responseArray;
        } else {
            $responseArray = ['statusCode' => 200, "msg" => "Plugin deactivated successfully"];
            self::on_plugin_deactivation();

            return $responseArray;
        }
    }

    /*
     * Function to create table in Woo-Commerce DB to store the Shipping Address
     */
    public static function createEshipperShippingAddressTable()
    {
        global $wpdb;
        $table = $wpdb->prefix . "eshipper_shipping_address";

        $create_shipping_address_query = " CREATE TABLE $table(
            p_id int(10) NOT NULL AUTO_INCREMENT,
            use_default tinyint(1) DEFAULT 1,
            address_line_1 text,
            address_line_2 text,
            country varchar(255) ,
            province varchar(255) ,
            city varchar(255) ,
            zipcode varchar(255) ,
            shipping_name text ,
            phone_no varchar(20) ,
            email_id varchar (255),
            created_time timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (p_id)
        )";

        self::updateTable($table, $create_shipping_address_query);
    }

    /*
     * Function to add carriers list for user
     *
     * @return bool
     */
    public static function addCarrierServices()
    {
        wc_get_logger()->debug('Attempting to add eshipper carrier services', ['source' => 'eshipper']);

        global $wpdb;
        $carrierService = new eshipperCalls();
        $response = $carrierService->fetchCarriersList();

        if ($response === false || (isset($response['statusCode']) && $response['statusCode'] !== 200)) {
			if ($response) {
				wc_get_logger()->error( 'Error while adding eShipper carrier services [HTTP ' . $response['statusCode'] . '] - ' . $response['msg'],
					[ 'source' => 'eshipper', ] );
			} else {
				wc_get_logger()->error( 'Error while adding eShipper carrier services',
					[ 'source' => 'eshipper', ] );
			}

            return false;
        }

        try {
            // First delete all the carrier services previously stored, if any
            $wpdb->query("TRUNCATE " . $wpdb->prefix . "eshipper_carrier_service_master");

            foreach ($response as $serviceData) {
                if (isset($serviceData->id)) {
                    $carrier_service_table_data = [
                        'ecsm_carrier_id' => $serviceData->id,
                        'ecsm_service_name' => $serviceData->service_name,
                        'ecsm_carrier_name' => $serviceData->carrier_name,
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

            wc_get_logger()->debug('Carrier services added successfully', ['source' => 'eshipper']);

            $status = PluginHealthHelper::recordCarrierServicesStatus(true);
        } catch (Exception $exception) {
            wc_get_logger()->error(
                'Error while adding eshipper carrier services - [ERROR] - ' . print_r($exception->getMessage(), true),
                ['source' => 'eshipper']
            );

            $status = PluginHealthHelper::recordCarrierServicesStatus(false);
        }

        return $status;
    }

    public static function getEshipperSettingsLink(bool $healthPage = true, bool $asyncRequest = false)
    {
        // Settings link
        global $submenu;
        if ($asyncRequest || (isset($submenu['woocommerce']) && in_array('wc-settings', wp_list_pluck($submenu['woocommerce'], 2)))) {
            $settingsLink = 'admin.php?page=wc-settings&tab=shipping&section=woocommerce_eshipper';
        } else {
            $settingsLink = 'admin.php?page=woocommerce_settings&tab=shipping&section=woocommerce_eshipper';
        }

        if ($healthPage) {
            $settingsLink .= '#eshipper_health';
        }

        return get_admin_url(null, $settingsLink);
    }

    /**
     * Get the base URL of the current admin page, with query params.
     *
     * @return string
     */
    public static function getCurrentAdminUrl(): string
    {
        return admin_url(sprintf(basename($_SERVER['REQUEST_URI'])));
    }

    /**
     * @return int
     */
    public static function getMarginPercentage()
    {
        return intval(get_option('eshipper_shipping_margin_percentage', 0));
    }

    /**
     * @return int
     */
    public static function getMarginFixed()
    {
        return intval(get_option('eshipper_shipping_margin_fixed', 0));
    }

    /**
     * @return int
     */
    public static function getTransitTimeDisplay()
    {
		// The default value of 'eshipper_transit_time_display' is defined as '1'
        return intval(get_option('eshipper_transit_time_display', 1));
    }

    /**
     * @param int $value
     * @return bool
     */
    public static function setMarginPercentage(int $value)
    {
        // If value to be updated is the same as stored value, then no need to update, just return success
        if ($value === self::getMarginPercentage()) {
            return true;
        }

        return update_option('eshipper_shipping_margin_percentage', $value);
    }

    /**
     * @param int $value
     * @return bool
     */
    public static function setMarginFixed(int $value)
    {
        // If value to be updated is the same as stored value, then no need to update, just return success
        if ($value === self::getMarginFixed()) {
            return true;
        }

        return update_option('eshipper_shipping_margin_fixed', $value);
    }

    /**
     * @param int $value
     * @return bool
     */
    public static function setTransitTimeDisplay(int $value)
    {
        // If value to be updated is the same as stored value, then no need to update, just return success
        if ($value === self::getTransitTimeDisplay()) {
            return true;
        }

        return update_option('eshipper_transit_time_display', $value);
    }
}
