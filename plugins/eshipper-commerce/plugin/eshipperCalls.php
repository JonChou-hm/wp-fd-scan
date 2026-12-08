<?php

class eshipperCalls
{
    /*
     * Function call for fetching the dynamic rates through the eShipper Bridge.
     *
	 * @param $requestData
	 *
	 * @return array|false
	 */
    public function fetchRateList($requestData)
    {
        // TODO: send failure standard response
//        $rateResponse = ['statusCode' => 412, "msg" => 'Something went wrong while fetching shipping options. There might be issues with your order. Please contact support!'];
        $eshipperUser = $this->getLoggedInUser();
        if (!empty($eshipperUser)) {
            foreach ($eshipperUser as $user) {
                $domainUrl = $user->domain_url;
            }
            if (isset($domainUrl)) {
                $headerArray = [
                    'Accept: application/json',
                    'Content-Type: application/json',
                ];

                $uri = "$domainUrl/ecommerce/woocommerce/fetchRates";
                $method = "POST";
                $curlHandler = new curlHandler();
                $response = $curlHandler->sendCurlRequest($requestData, $uri, $method, $headerArray);

                if (!empty($response['response']) && !empty($response['httpResponseCode'])) {
                    $httpResponseCode = $response['httpResponseCode'];

                    if ($httpResponseCode == 200) {
                        return $response;
                    } elseif (isset($response['response']->errors)) {
                        return ['statusCode' => $httpResponseCode, "msg" => $response['response']->errors];
                    } else {
                        return false;
                    }
                }
            }
        } else {
            return false;
        }

        return false;
    }

	/**
	 * Function call for fetching the carrier services through the eShipper Bridge.
	 * @return array|false
	 */
    public function fetchCarriersList()
    {
        $eshipperUser = $this->getLoggedInUser();
        if (!empty($eshipperUser)) {
            foreach ($eshipperUser as $user) {
                $domainUrl = $user->domain_url;
            }

            //Creating request body for the bridge API call
            $requestBody = [];
            $shopName = self::extractShopNameFromDomain();
            $requestBody['shop'] = $shopName;
            $requestBody = json_encode($requestBody);

            if (isset($domainUrl)) {
                $headerArray = [
                    'Accept: application/json',
                    'Content-Type: application/json',
                ];
                $uri = "$domainUrl/ecommerce/woocommerce/fetchShipmentServices";
                $method = "POST";

                $curlHandler = new curlHandler();
                $response = $curlHandler->sendCurlRequest($requestBody, $uri, $method, $headerArray);

                $httpResponseCode = $response['httpResponseCode'];
                if (isset($response['response']->errors) && $httpResponseCode !== 200) {
                    $error_message = $response['response']->errors;

                    return ['statusCode' => $httpResponseCode, "msg" => $error_message];
                }

                return $response['response']->data->rates;
            }
        }

        return false;
    }

	/**
	 * @param $requestData
	 *
	 * @return void
	 */
    public function sendFeedback($requestData): void
    {
        $eshipperUser = $this->getLoggedInUser();
        if (!empty($eshipperUser)) {
            foreach ($eshipperUser as $user) {
                $domainUrl = $user->domain_url;
                $accessToken = $user->access_token;
                $refreshToken = $user->refresh_token;
            }
            if (isset($domainUrl) and isset($accessToken)) {
                $uri = "$domainUrl/api/sendfeedback";
                $method = "POST";
                $headers = [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $accessToken,
                ];
                $curlHandler = new curlHandler();
                $response = $curlHandler->sendCurlRequest($requestData, $uri, $method, $headers);
                $res = $response['response'];
                $httpResponseCode = $response['httpResponseCode'];

                if ($httpResponseCode == 401) {
                    /*$refreshToken =  new keykloakModules();
                    $refreshToken->keycloakRefreshToken();*/
                    self::sendFeedback($requestData);
                }
            }
        }
    }

    /*
    * Function call to deregister the store with eShipper through the eShipper Bridge.
	 * @return void
	 */
    public function deactivateAccount(): void
    {
        $eshipperUser = $this->getLoggedInUser();
        if (!empty($eshipperUser)) {
            foreach ($eshipperUser as $user) {
                $domainUrl = $user->domain_url;
            }
            if (isset($domainUrl)) {
                //Creating request body for the bridge API call
                $requestBody = [];
                $shopName = self::extractShopNameFromDomain();
                $requestBody['shop'] = $shopName;
                $requestBody = json_encode($requestBody);

                $uri = "$domainUrl/ecommerce/woocommerce/deactivation";
                $method = "POST";
                $headers = [
                    'Accept: application/json',
                    'Content-Type: application/json',
                ];
                $curlHandler = new curlHandler();
                $response = $curlHandler->sendCurlRequest($requestBody, $uri, $method, $headers);
                $res = $response['response'];
            }
        }
    }

    /*
    * Function call to fetch the details of the user logged on with the eShipper platform.
	 * @return array|object|\stdClass[]|null
	 */
    public function getLoggedInUser()
    {
        global $wpdb;
        $currently_active = 1;
        $eshipperUser = $wpdb->get_results($wpdb->prepare(
            "SELECT domain_url FROM {$wpdb->prefix}eshipper_access_tokens WHERE currently_active = %d ",
            $currently_active
        ));

        return $eshipperUser;
    }

    /*
     * This function is used for authenticate user with keykloak with provided data
     * After successful login following tasks will be performed by this function
     * 1 Woo-commerce REST API access tokens
     * 2 Webhooks addition
     * 3 Tables addition
     * 4 Add carrier services listing
     * 5 Store the Keycloak Access tokens in Woo-Commerce db
     * 6 Store default address from woocommerce to EShipper store address
     *
	 * @param $requestData
	 *
	 * @return array
	 */
    public function keycloakAuthentication($requestData): array
    {
        $apiKeys = pluginLifeCycle::createWooCommerceApiKeys();

        //Fetching the request body to be sent ot the bridge API
        $responseArray = [];
        $requestBody = [];
        $domain_url = rtrim($requestData['domain_url'], '/');

        $shopName = self::extractShopNameFromDomain();

        $requestBody['username'] = $requestData['username'];
        $requestBody['password'] = $requestData['password'];
        $requestBody['shop'] = $shopName;
        $requestBody['consumer_key'] = $apiKeys['consumer_key'];
        $requestBody['consumer_secret'] = $apiKeys['consumer_secret'];

        $requestBody = json_encode($requestBody);

        $headers = [
            "cache-control: no-cache",
            'Content-Type: application/json',
        ];
        $method = "POST";
        $uri = "$domain_url/ecommerce/woocommerce/authentication";
        $curlHandler = new curlHandler();
        $response = $curlHandler->sendCurlRequest($requestBody, $uri, $method, $headers);

        $httpResponseCode = $response['httpResponseCode'];
        $error_message = isset($response['response']->errors) ? $response['response']->errors : 'Something went wrong! Please contact support.';

        //if the response code is 200 then create tables and what not
        if ($httpResponseCode == 200) {
            $postLoginActivities = pluginLifeCycle::postLoginActivities($domain_url, $shopName, $requestData['username'], $requestData['password']);

            $pluginPage = pluginLifeCycle::getEshipperSettingsLink(true, true);

            // If no errors on post login activities, then it's a complete success.
            if ($postLoginActivities) {
                $responseArray['msg'] = "Login successful! <br>Please wait, redirecting you to plugin page. <br><br><small>Click <a href='$pluginPage'>here</a>, if the page does not redirect automatically.</small>";
            } else {
                // If there are issues/errors on post login activities, then send a warning message.
                $responseArray['msg'] = "Login successful! <br><span class='es-text-danger'>There are issues with plugin settings, please visit the plugin page to fix them.</span><br>Redirecting you to plugin page. <br><br><small>Click <a href='$pluginPage'>here</a>, if the page does not redirect automatically.</small>";
            }

            PluginHealthHelper::recordAccessKeysStatus(true);
        } else {
            global $wpdb;
            //delete consumer key and secret if store install fail
            $wpdb->query("DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description = 'eShipper Development Keys'");
            PluginHealthHelper::recordAccessKeysStatus(false);

            $responseArray["msg"] = $httpResponseCode === 404 ? "Please enter the correct Domain URL and try again." : $error_message;
        }

        $responseArray['statusCode'] = $httpResponseCode;

        return $responseArray;
    }

    /**
     * Check if store is connected by invoking eShipper API
     * @param $domainUrl
     * @return bool
     */
    public static function checkIfStoreIsConnected($domainUrl): bool
    {
        // Get the store domain name
        $shopName = self::extractShopNameFromDomain();

        // Call the eShipper API to check if this store is installed
        $response = (new curlHandler())->sendCurlRequest(
            json_encode(['shop' => $shopName]),
            "$domainUrl/ecommerce/woocommerce/is-store-installed",
            'POST',
            [
                'Accept: application/json',
                'Content-Type: application/json',
            ]
        );

        $httpResponseCode = $response['httpResponseCode'];

        // If the response is 200 then return true
        if (!empty($response['response']) &&
            !empty($httpResponseCode) &&
            $httpResponseCode === 200 &&
            $response['response']->success === true
        ) {
            return true;
        }

        // If response is not 200 return false
        return false;
    }

    /**
     * @return string
     */
    public static function extractShopNameFromDomain(): string
    {
        $siteUrl = get_site_url();
        $shopName = parse_url($siteUrl, PHP_URL_HOST);
        $sitePath = parse_url($siteUrl, PHP_URL_PATH);

        if($sitePath && $sitePath != '/') {
            $shopName .= $sitePath;
        }
        return (string)$shopName;
    }
}
