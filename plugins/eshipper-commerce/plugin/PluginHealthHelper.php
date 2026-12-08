<?php

/**
 * Class PluginHealthHelper
 */
class PluginHealthHelper
{
    /**
     * @const TABLE_NAME Table name of plugin health table
     */
    const TABLE_NAME = 'eshipper_plugin_health';
    /**
     * Constants of attributes in plugin health table
     */
    const ATTR_AUTH = 'auth';
    const ATTR_STORE_ADDRESS = 'store_address';
    const ATTR_WEBHOOKS = 'webhooks';
    const ATTR_CARRIER_SERVICES = 'carrier_services';
    const ATTR_ACCESS_KEYS = 'access_keys';
    const ATTR_BACKEND_SYNC = 'backend_sync';
    const ATTR_CREATED_TIME = 'created_time';
    const ATTR_UPDATED_TIME = 'updated_time';
    const ERROR_CARRIERS_NOT_ENABLED = 'eshipper_health_carriers_not_enabled';

    /**
     * Dev Note: To disable using any of these, comment it out
     * Also remember to comment out respective validation in validatePluginHealth() method
     *
     * @return string[]
     */
    private static function getEnabledAttributes(): array
    {
        return [
            self::ATTR_AUTH,
            self::ATTR_ACCESS_KEYS,
//            self::ATTR_BACKEND_SYNC,
            self::ATTR_STORE_ADDRESS,
            self::ATTR_WEBHOOKS,
            self::ATTR_CARRIER_SERVICES,
        ];
    }

    /*
     * Function to create eshipper_plugin_health table in WordPress DB
     *
     * @return bool
     */
    /**
     * @return bool
     */
    public static function createEshipperPluginHealthTable(): bool
    {
        $table = self::getPluginHealthTableName();

        wc_get_logger()->debug("Attempting to create table - $table", ['source' => 'eshipper']);

        $columns = '';
        foreach (self::getEnabledAttributes() as $index => $attribute) {
            // Add a new line for every column (as per wordpress doc here: https://codex.wordpress.org/Creating_Tables_with_Plugins#Creating_or_Updating_the_Table)
            // DO NOT REMOVE the formatting below:
            $columns .= '
            ' . $attribute . ' tinyint(1) DEFAULT 0,';
        }

        $create_plugin_health_table = " CREATE TABLE $table($columns
            created_time timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_time timestamp DEFAULT CURRENT_TIMESTAMP
        )";

        $tableUpdate = pluginLifeCycle::updateTable($table, $create_plugin_health_table);

        // Case - updated_time default null value was not working on strict SQL settings
        // Ensure the new structure was applied for 'updated_time' with an explicit alter query
        global $wpdb;
        $update = $wpdb->query("ALTER TABLE $table MODIFY COLUMN updated_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP");

		if (!$update) {
			wc_get_logger()->error("Health table update query did not run - $table", ['source' => 'eshipper']);
		}


        if (!$tableUpdate) {
            return false;
        }

        return self::initTable();
    }

    /**
     * @return bool
     */
    private static function initTable(): bool
    {
        global $wpdb;
        $table = self::getPluginHealthTableName();

        // Empty the table
        $wpdb->query("TRUNCATE TABLE $table");

        $tableData = [];
        foreach (self::getEnabledAttributes() as $attribute) {
            $tableData[$attribute] = 0;
        }

        if (empty($tableData)) {
            return false;
        }

        // Seed the initial values
        $result = $wpdb->insert(
            $table,
            $tableData,
            ['%d', '%d', '%d', '%d', '%d', '%d', '%d',]
        );

        return boolval($result);
    }

    /**
     * @param bool $fix
     * @return bool
     */
    public static function validatePluginHealth(bool $fix = false): bool
    {
        // First validate auth credentials/access token
        // If auth is not valid or has issues, then no further checks are required
        // Since auth cannot be fixed automatically, manual action is required from the user,
        // which means re-activating the plugin
        if (!self::validateAuth()) {
            return false;
        }

        // Validate all parameters and return the end result
        $storeAddress = self::validateStoreAddress($fix);
        $carrierServices = self::validateCarrierServices($fix);
        $webhooks = self::validateWebhooks($fix);
        $accessKeys = self::validateAccessKeys($fix);

//        $backendSync = self::validateBackendSync(); // Also commented out in getEnabledAttributes()

        return $storeAddress
            && $carrierServices
            && $webhooks
            && $accessKeys;
//            && $backendSync; // Also commented out in getEnabledAttributes()
    }

    /**
     * DEV NOTICE: DO NOT put '?array' as return type - breaks on PHP <= 7.0
     * @param bool $validate
     * @return array|null
     */
    public static function getPluginHealth(bool $validate = false)
    {
        if (version_compare(phpversion(), '8.0', '<')) {
            return null;
        }

        // Get the table name
        global $wpdb;

        // This also checks and creates the table if it doesn't exist in the db
        $table = self::getPluginHealthTableName(true);

        if (!$table) {
            return null;
        }

        // First update the plugin health
        // Skip this update if this is an async request to fix a specific health item
        // because this will be handled by woocommerce-eshipper.php/fix_eshipper_plugin()
        if (!$validate) {
            self::validatePluginHealth();
        }

        // Get the items & their respective status from health table
        $healthItems = $wpdb->get_row("SELECT * from $table", ARRAY_A);

        // If there are no items populated in the db, return null
        if (empty($healthItems)) {
            return null;
        }

        // Filter out items to be displayed
        $displayItems = array_filter($healthItems, function ($key) {
            return $key !== 'created_time' && $key !== 'updated_time';
        }, ARRAY_FILTER_USE_KEY);

        // Get the number of issues (unhealthy items) from the health items list
        $issueCount = count(array_filter($healthItems, function ($value) {
            return intval($value) === 0;
        }));

        // Calculate the total number of items (to further calculate percentage health)
        $total = count(self::getEnabledAttributes());

        // Calculate the total healthy percentage
        $percentageHealth = round((($total - $issueCount) / $total) * 100, 2);

        // Set status as 'Healthy' if there are no issues or 'Unhealthy' if there are issues
        $status = $issueCount === 0 ?
            "<span class='es-text-success'>Healthy</span>" :
            "<span class='es-text-danger'>Unhealthy</span>";

        // Format the Action Required notice message according to the issue
        if (!$displayItems[self::ATTR_AUTH]) {
            // If auth is not fixed
            $notice = "Please re-authenticate the eShipper plugin to fix the issues.<br>Click on 'Fix' button in the 'Authentication' row in the 'Health Table'<br><br>If the issue persists please try <b>re-installing the plugin</b> or contact support.";
        } elseif ($issueCount !== 0) {
            // This is a generic message
            $notice = "There are issues with the plugin configuration. <br> You can easily fix them using the 'FIX' button";
        } else {
            $notice = '';
        }

        return [
            'items' => $displayItems,
            'status' => $status,
            'issue_count' => $issueCount,
            'percentage_health' => $percentageHealth,
            'updated_time' => $healthItems['updated_time'],
            'notice' => $notice,
        ];
    }

    /**
     * @param $name
     * @return string
     */
    public static function getDisplayName($name): string
    {
        $names = [
            self::ATTR_AUTH => 'Authentication',
            self::ATTR_STORE_ADDRESS => 'Store Address',
            self::ATTR_WEBHOOKS => 'Webhooks',
            self::ATTR_CARRIER_SERVICES => 'Carrier Services',
            self::ATTR_ACCESS_KEYS => 'Access Keys',
            self::ATTR_BACKEND_SYNC => 'Sync with eShipper',
            self::ATTR_CREATED_TIME => 'First Recorded At',
            self::ATTR_UPDATED_TIME => 'Last Updated At',
            'status' => 'Status',
        ];

        return $names[$name];
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordAuthStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_AUTH, intval($success));
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordStoreAddressStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_STORE_ADDRESS, intval($success));
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordCarrierServicesStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_CARRIER_SERVICES, intval($success));
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordWebhooksStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_WEBHOOKS, intval($success));
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordAccessKeysStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_ACCESS_KEYS, intval($success));
    }

    /**
     * @param bool $success
     * @return bool
     */
    public static function recordBackendSyncStatus(bool $success): bool
    {
        return self::setStatus(self::ATTR_BACKEND_SYNC, intval($success));
    }

    /**
     * @return bool
     */
    public static function validateAuth(): bool
    {
        global $wpdb;

        // Get the domain url from access token table
        $domainUrl = $wpdb->get_var("SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1");

        // If domain is empty, no further action - mark auth as false
        if (empty($domainUrl)) {
            return self::recordAuthStatus(false);
        }

        // Check in real time if store is connected
        $storeConnected = eshipperCalls::checkIfStoreIsConnected($domainUrl);

        return self::recordAuthStatus($storeConnected);
    }

    /**
     * @param bool $fix
     * @return bool
     */
    public static function validateStoreAddress(bool $fix = false): bool
    {
        global $wpdb;

        // Get the store address saved in eshipper address settings
        $eshipperAddressTable = $wpdb->prefix . 'eshipper_shipping_address';
        $eshipperAddress = $wpdb->get_row("SELECT * FROM $eshipperAddressTable", ARRAY_A);

        // Get the store address from woocommerce
        $woocomStoreAddress = pluginLifeCycle::getWoocommerceStoreAddess();

        // Set store_address invalid if either -
        // both address tables (eshipper's & woocom's) are empty
        if ((empty($eshipperAddress) && empty($woocomStoreAddress))) {
            return self::recordStoreAddressStatus(false);
        }

        // If eshipper address table is empty, try FIXING it by copying over address from woocom
        if (empty($eshipperAddress) && $fix) {
            $wpdb->insert(
                $eshipperAddressTable,
                $woocomStoreAddress,
                ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
            );

            // From this point onwards eshipper's & woocom's address are same
            $eshipperAddress = $woocomStoreAddress;
        }

        // If use_default is set to true in eshipper address table, then use woocom address & validate it in the next step
        if ($eshipperAddress['use_default'] === '1') {
            $eshipperAddress = $woocomStoreAddress;
        }

        // If any of these - city/province/country/zip/address_line_1
        // are not set, then store_address is invalid
        if (
            !isset($eshipperAddress['address_line_1']) || $eshipperAddress['address_line_1'] === '' ||
            !isset($eshipperAddress['city']) || $eshipperAddress['city'] === '' ||
            !isset($eshipperAddress['province']) || $eshipperAddress['province'] === '' ||
            !isset($eshipperAddress['country']) || $eshipperAddress['country'] === '' ||
            !isset($eshipperAddress['zipcode']) || $eshipperAddress['zipcode'] === ''
        ) {
            return self::recordStoreAddressStatus(false);
        }

        // If all of the above checks pass, then address is valid
        return self::recordStoreAddressStatus(true);
    }

    /**
     * @param bool $fix
     * @return bool
     */
    public static function validateCarrierServices(bool $fix = false): bool
    {
        global $wpdb;

        $table = $wpdb->prefix . 'eshipper_carrier_service_master';

        $totalCount = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $enabledCount = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE ecsm_is_deleted = 0 AND ecsm_is_enabled = 1");

        // Mark the status as invalid if there are no enabled carrier services
        // Also set a transient to show specific error message/notice on the plugin health page
        if (intval($enabledCount) === 0) {
            set_transient(self::ERROR_CARRIERS_NOT_ENABLED, 1);

            return self::recordCarrierServicesStatus(false);
        }

        // Delete the transient now since at least one service is enabled
        delete_transient(self::ERROR_CARRIERS_NOT_ENABLED);

        if (intval($totalCount) !== 0) {
            return self::recordCarrierServicesStatus(true);
        }

        // Attempt to fix carrier services if we have valid auth credentials
        if ($fix && self::validateAuth()) {
            return pluginLifeCycle::addCarrierServices();
        }

        return self::recordCarrierServicesStatus(false);
    }

    /**
     * @param bool $fix
     * @return bool
     */
    public static function validateWebhooks(bool $fix = false): bool
    {
        // Get number of eShipper webhooks
        global $wpdb;
        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wc_webhooks WHERE status='active' AND name IN ('eshipper_order_created','eshipper_order_updated','eshipper_order_deleted','eshipper_product_created','eshipper_product_updated','eshipper_product_deleted')");

        // All 6 webhooks should be present
        if (intval($count) === 6) {
            return self::recordWebhooksStatus(true);
        }

        // Attempt to Fix Webhooks
        if ($fix) {
            // Get the domain url from access token table
            $domainUrl = $wpdb->get_var("SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1");

            if (empty($domainUrl)) {
                self::recordAuthStatus(false);

                return self::recordWebhooksStatus(false);
            }

            // Trim the domain url for safety
            $domainUrl = rtrim($domainUrl, '/');

            // Get the shop name from current domain of the WP site.
            $shopName = eshipperCalls::extractShopNameFromDomain();

            // Attempt to Create/Refresh webhooks
            return pluginLifeCycle::createEshipperWebhooks($domainUrl, $shopName);
        }

        // At this point all required webhooks are not present no action was taken to fix them, hence record & return false.
        return self::recordWebhooksStatus(false);
    }

    /**
     * @param bool $fix
     *
     * @return bool
     */
    public static function validateAccessKeys(bool $fix = false): bool
    {
        global $wpdb;

        // Get access keys from db
        $accessKeys = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}woocommerce_api_keys WHERE description = 'eShipper Development Keys' order by last_access desc",
            ARRAY_A
        );

        // Check if any access keys are present
        if (!empty($accessKeys)) {
            // If there are, by any chance, more than one access keys, then use the latest one
            $accessKey = $accessKeys[0];

            // Check if consumer key/secret is not null or read-write permissions are present
            // These cannot be fixed automatically hence record invalid
            // Additional info: In this case manual re-authentication is required because these keys are sent to the backed in the authentication
            // request and the backend then stores them to access wc APIs
            if (empty($accessKey['consumer_key']) || empty($accessKey['consumer_secret'])) {
                return self::recordAccessKeysStatus(false);
            }

            // Last step of validating access keys:
            // If proper read/write permissions are present then access keys are now completely validated,
            // mark valid and return true since all of the above checks have passed
            if ($accessKey['permissions'] === 'read_write') {
                return self::recordAccessKeysStatus(true);
            }

            // Now at this point the access keys don't have read/write permissions
            // If the fix was requested, give proper permissions and mark valid and return true
            if ($fix) {
                // Give read_write access permissions
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}woocommerce_api_keys SET permissions = %s WHERE description = 'eShipper Development Keys'",
                    ['read_write']
                ));

                return self::recordAccessKeysStatus(true);
            }
            // If the fix was not requested then the last line will mark invalid and return false
        }

        // At this point no access keys are found
        // If asked to fix, create new access keys
        if ($fix) {
            // Get the domain url from access token table
            $authDetails = $wpdb->get_row(
                "SELECT * FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = 1",
                ARRAY_A
            );

            // If auth is not valid, then mark both auth and access keys invlalid
            if (empty($authDetails) || empty($authDetails['domain_url']) || empty($authDetails['username']) || empty($authDetails['password'])) {
                self::recordAuthStatus(false);

                return self::recordAccessKeysStatus(false);
            }

            $authResult = (new eshipperCalls())->keycloakAuthentication([
                'domain_url' => $authDetails['domain_url'],
                'username' => $authDetails['username'],
                'password' => $authDetails['password'],

            ]);

            // Status of Access Key status would have already been marked by keycloakAuthentication() method above,
            // hence simply return the status true/false
            return $authResult['statusCode'] === 200;
        }

        // Access Keys are invalid if all the above checks fail
        return self::recordAccessKeysStatus(false);
    }

    /**
     * @todo This method is not in use yet
	 * @return bool
	 */
    public static function validateBackendSync(): bool
    {
        // TODO: code to validate backend sync
        return self::recordBackendSyncStatus(true);
    }

    /**
     * @param string $key
     * @param int $value
     * @return bool
     */
    private static function setStatus(string $key, int $value): bool
    {
        // Abort and return if php version is less than 8.0
        if (version_compare(phpversion(), '8.0', '<')) {
            return boolval($value);
        }

        global $wpdb;
        $table = self::getPluginHealthTableName();

        // Check if table exists before updating
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") === $table) {
            // Perform the update
            $wpdb->query($wpdb->prepare(
                "UPDATE $table SET $key = %d,updated_time = %s",
                [$value, wp_date('Y-m-d H:i:s')]
            ));
        }

        return boolval($value);
    }

    /**
     * DEV NOTICE: DO NOT put 'string|bool' as return type - breaks on PHP < 8.0
     * @param bool $createTableIfDoesntExist
     * @return string|bool
     */
    private static function getPluginHealthTableName(bool $createTableIfDoesntExist = false)
    {
        global $wpdb;

        $table = $wpdb->prefix . self::TABLE_NAME;

        // Check if the plugin health table exists and create if it doesn't
        if ($createTableIfDoesntExist && $wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            $tableCreated = self::createEshipperPluginHealthTable();

            if (!$tableCreated) {
                return false;
            }
        }

        return $table;
    }
}
