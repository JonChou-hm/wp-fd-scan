<?php

/**
 * Class ShippingCalculator
 */
class ShippingCalculator
{
    /**
     * @param int $limit
     * @param int $page
     * @return array|\stdClass
     */
    public static function getAllProducts(int $limit = 10, int $page = 1)
    {
        return wc_get_products([
            'limit' => $limit,
            'page' => $page,
        ]);
    }

    /**
     * @param string $searchString
     * @param int $page
     * @return array|\stdClass
     */
    public static function searchProductsByName(string $searchString = '', int $page = 1)
    {
        return wc_get_products([
            's' => "$searchString",
            'page' => $page,
        ]);
    }

    /**
     * @param array $productIds
     * @return array|\stdClass
     */
    public static function getProductsById(array $productIds)
    {
        return wc_get_products([
            'include' => $productIds,
        ]);
    }

    /**
     * @param array $package
     * @return array
     */
    public static function calculateShipping(array $package = [])
    {
        global $wpdb;

        // Get Store address from DB
        $shippingAddress = $wpdb->get_results(
            "SELECT * FROM " . $wpdb->prefix . "eshipper_shipping_address ORDER BY p_id DESC LIMIT 1",
            ARRAY_A // to get associative array of results
        );

        // If no store address found in db, check the same in WooCommerce settings,
        // if both found empty, abort
        if (empty($shippingAddress) && empty(pluginLifeCycle::getWoocommerceStoreAddess())) {
            return [
                'statusCode' => 412,
                'msg' => 'You have not filled your store address. Please fill the store adress from woocommerce',
                'data' => null,
            ];
        }

        // If use default address is set to true, then use woocommerce store address
        // otherwise use saved store address from eshipper settings
        if ($shippingAddress[0]['use_default']) {
            $storeAddress = pluginLifeCycle::getWoocommerceStoreAddess();
        } else {
            $storeAddress = $shippingAddress[0];
        }

        // Set the 'from' (store) address
        $request['from'] = [
            'company' => $storeAddress['shipping_name'],
            'address1' => $storeAddress['address_line_1'] . ' ' . $storeAddress['address_line_2'],
            'city' => $storeAddress['city'],
            'state' => $storeAddress['province'],
            'country' => $storeAddress['country'],
            'zip' => $storeAddress['zipcode'],
        ];

        // Set the 'to' (destination) address
        $request['to'] = [
            'company' => null,
            'address1' => $package["destination"]["es-sc-address-line-1"],
            'address2' => $package["destination"]["es-sc-address-line-2"],
            'city' => $package["destination"]["es-sc-address-city"],
            'state' => $package["destination"]["es-sc-address-state"],
            'country' => $package["destination"]["es-sc-address-country"],
            'zip' => $package["destination"]["es-sc-address-zip"],
        ];

        // Set other required fields independent of the input request
        // Currency
        $request['currency'] = get_option('woocommerce_currency');

        // Measurement unit
        $request['unit'] = "METRIC";

        // Expected Ship date
        $d = new DateTime('+1day');
        $request['expectedShipDate'] = $d->format('Y-m-d\Th:i:s');

        // Package Type
        $request['packageType'] = "PACKAGE";

        // Shop Identifier (current shop domain)
        $shopName = eshipperCalls::extractShopNameFromDomain();
        $request['storeIdentifier'] = $shopName;

        // Loop through the products and add them to the request
        foreach ($package['products'] as $product) {
            /* @var $_product WC_Product */
            $_product = $product['object'];

            // Set product variation, if any
            $productParentId = $_product->get_parent_id();
            $productId = $_product->get_id();
            if ($productParentId != 0) {
                $prodId = $productParentId;
                $prodVariantId = $productId;
            } else {
                $prodId = $productId;
                $prodVariantId = 0;
            }

            // Get product's weight
            $weight = $_product->get_weight();

            // 'packages' to send
            $request['packages'][] = [
                'shopifyProductId' => $prodId,
                'shopifyVariantId' => $prodVariantId,
                'productId' => $prodId,
                'variantId' => $prodVariantId,
                'weight' => wc_get_weight(!empty($weight) ? $weight : 0, 'kg'),
                'quantity' => $product['quantity'],
            ];
        }

        // Now that all the request data has been collected,
        // Send rate request to eShipper
        $rateResponse = (new eshipperCalls())->fetchRateList(json_encode($request));

        wc_get_logger()->debug('SC: Shipping Rates retrieved.', ['source' => 'eshipper']);

        // If a successful response was not received from eShipper then abort
        if ($rateResponse === false) {
            return [
                'statusCode' => 412,
                'msg' => 'We are unable to fetch shipping rates right now! Please try again later or contact support if the issue persists.',
                'data' => null,
            ];
        }

        if (!isset($rateResponse['response']) || (isset($rateResponse['statusCode']) && $rateResponse['statusCode'] !== 200)) {
            return [
                'statusCode' => $rateResponse['statusCode'],
                'msg' => $rateResponse['msg'],
                'data' => null,
            ];
        }

        $responseData = (array)($rateResponse['response']->data);
        $ratesList = !empty($responseData) ? $responseData['rates'] : [];

        wc_get_logger()->debug('SC: ' . count($ratesList) . ' shipping rates received from eShipper', ['source' => 'eshipper']);

        // If rate list is empty, return a successful response with empty rate list and appropriate message to notify the user
        if (empty($ratesList)) {
            return [
                'statusCode' => 422,
                'msg' => 'No shipping rates available!',
                'data' => [],
            ];
        }

        wc_get_logger()->debug('SC: Retrieving enabled carrier services from DB', ['source' => 'eshipper']);

        // Get enabled carrier services from DB to match against the response
        $carrierServicesInDB = $wpdb->get_results("SELECT * FROM $wpdb->prefix" . "eshipper_carrier_service_master" . " WHERE ecsm_is_deleted = 0 AND ecsm_is_enabled = 1");
        $enabledCarrierServices = [];
        if (!empty($carrierServicesInDB)) {
            foreach ($carrierServicesInDB as $carrierService) {
                //TODO: OLD - to be changed with carrierservice id when changed in ratecal api
                //$enabledCarrierServiceName = preg_replace('/\s+/', '_', $carrierService->ecsm_carrier_name)."_".preg_replace('/\s+/', '_', $carrierService->ecsm_service_name);
                $enabledCarrierServiceId = preg_replace('/\s+/', '_', $carrierService->ecsm_carrier_id);
                $enabledCarrierServices[] = (string)$enabledCarrierServiceId;
            }
        }
        wc_get_logger()->debug('SC: ' . count($enabledCarrierServices) . ' enabled carrier services found in DB', ['source' => 'eshipper']);

        // Now that all checks have passed, format and return shipping rates
        $shippingRates = [];
        foreach ($ratesList as $rates) {
            // Get the carrier service code
            $serviceCode = $rates->serviceCode;

            // Check if the service is enabled in the DB, omit it otherwise
            if (!in_array($serviceCode, $enabledCarrierServices)) {
                continue;
            }

            // Set cost of shipping
            $cost = $rates->totalCharge;

            // If set by the user, add Margin percentage to the total cost of shipping
            $marginPercentage = pluginLifeCycle::getMarginPercentage();
            $marginValue = pluginLifeCycle::getMarginFixed();

            if ($marginPercentage > 0) {
                $cost = round($rates->totalCharge * (1 + $marginPercentage / 100), 2);
            } elseif ($marginValue > 0) {
                $cost = round($rates->totalCharge + $marginValue, 2);
            }

            // Worst case handling
            $cost = max($cost, 0);

            // Set delivery date
            $estimatedDeliveryText = (int)$rates->estTransitDays . " days";

            // Set the shipping rates data to send
            $shippingRates[] = [
                'id' => str_replace(' ', '_', $serviceCode),
                'label' => $rates->carrierName . "-" . $rates->serviceName . "(" . $estimatedDeliveryText . ")",
                'cost' => $cost,
                'meta_data' => [
                    'carrierName' => $rates->carrierName,
                    'serviceName' => $rates->serviceName,
                    'serviceCode' => $serviceCode,
                ],
            ];
        }
        wc_get_logger()->debug('SC: ' . count($shippingRates) . ' shipping rates will be shown', ['source' => 'eshipper']);

        // Successfully return shipping rates
        return [
            'statusCode' => 200,
            'msg' => 'Live Shipping Rates fetched successfully from eShipper!',
            'data' => $shippingRates,
        ];
    }
}
