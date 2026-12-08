<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Api
{
    private $post_settings;
    private $pasts_express_configs;

    public function __construct()
    {
        $this->pasts_express_configs = Pasts_Express_Core::get_configs();
        $this->post_settings = get_option($this->pasts_express_configs['settings_key']);
    }

    public function call_courier($parcels_number = 0, $pickup_date = null, $pickup_time_from = null, $pickup_time_to = null)
    {
        $shop = $this->get_shop_data();
        $pickStart = Pasts_Express_Helper::get_formated_time($pickup_time_from ? $pickup_time_from : $shop->pick_from, '8:00');
        $pickFinish = Pasts_Express_Helper::get_formated_time($pickup_time_to ? $pickup_time_to : $shop->pick_until, '17:00');
        $pickupDate = $pickup_date ? $pickup_date : $shop->pick_day;
        $parcels_number = ($parcels_number > 0) ? $parcels_number : 1;

        if (isset($this->post_settings['test_mode']) && $this->post_settings['test_mode'] === 'yes') {
            $url = 'https://expresstest.pasts.lv/courierApplicationsApi/create';
        } else {
            $url = 'https://express.pasts.lv/courierApplicationsApi/create';
        }

        $courier_data = array(
            array(
                "when"           => $pickupDate,
                "time_from"      => $pickStart,
                "time_to"        => $pickFinish,
                "cbm"            => "",
                "manifest"       => "",
                "ldm"            => "",
                "weight"         => "",
                "phone"          => $shop->phone,
                "email"          => $shop->email,
                "pallet_count"   => "0",
                "transport_type" => 1,
                "parcels"        => $parcels_number,
                "comments"       => "",
                "city"           => $shop->city,
                "street"         => $shop->street,
                "zipcode"        => $shop->postcode,
                "company_name"   => $shop->name,
                "area"           => "",
                "district"       => "",
                "village"        => "",
                "house"          => "",
                "apartment_nr"   => "",
            )
        );
        $post_data = array(
            "secret"       => $this->post_settings['api_user'],
            "applications" => $courier_data
        );
        $response = $this->send($url, json_encode($post_data), false);
        if (class_exists('Pasts_Express_Debug')) {
            Pasts_Express_Debug::courier_call_write($url, $post_data, $response);
        }
        $resp = json_decode($response, true);
        $json_err = json_last_error();

        if (!empty($resp['result'][0])) {
            if ($resp['result'][0] == 1) {
                $return = array('msg' => true);
            } else {
                $return = array('err' => json_encode($resp['result'][0], JSON_UNESCAPED_UNICODE));
            }
        } elseif (!empty($resp['error'])) {
            $return = array('err' => json_encode($resp['err'], JSON_UNESCAPED_UNICODE));
        } elseif ($json_err != 0) {
            $return = array('err' => substr(wp_strip_all_tags((string) $response), 0, 100));
        } else {
            $return = array('err' => $resp);
        }

        return $return;
    }

    private function get_shop_data($object = true)
    {
        $data = array(
            'name'       => $this->clean($this->post_settings['shop_name']),
            'street'     => $this->clean($this->post_settings['shop_address']),
            'city'       => $this->clean($this->post_settings['shop_city']),
            'postcode'   => $this->clean($this->post_settings['shop_postcode']),
            'phone'      => $this->clean($this->post_settings['shop_phone']),
            'email'      => $this->clean($this->post_settings['shop_email']),
            'pick_day'   => current_time('Y-m-d'),
            'pick_from'  => $this->post_settings['pick_up_start'] ? $this->clean($this->post_settings['pick_up_start']) : '8:00',
            'pick_until' => $this->post_settings['pick_up_end'] ? $this->clean($this->post_settings['pick_up_end']) : '17:00',
        );
        if (current_time('timestamp') > strtotime($data['pick_day'] . ' ' . $data['pick_until'])) {
            $data['pick_day'] = wp_date('Y-m-d', strtotime($data['pick_day'] . ' +1 days'));
        }

        return ($object) ? (object)$data : $data;
    }

    public function get_client_data($order, $object = true)
    {
        $data = array(
            'name'      => $this->clean($order->get_shipping_first_name()),
            'surname'   => $this->clean($order->get_shipping_last_name()),
            'address_1' => $this->clean($order->get_shipping_address_1()),
            'postcode'  => $this->clean($order->get_shipping_postcode()),
            'city'      => $this->clean($order->get_shipping_city()),
            'country'   => $this->clean($order->get_shipping_country()),
            'email'     => $this->clean($order->get_billing_email()),
        );
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() || $order instanceof WC_Order) {
            $data['phone'] = $this->clean($order->get_shipping_phone());
        } else {
            $data['phone'] = get_post_meta($order->get_id(), '_shipping_phone', true);
        }

        if (empty($data['postcode'])) $data['postcode'] = $this->clean($order->get_billing_postcode());
        if (empty($data['city'])) $data['city'] = $this->clean($order->get_billing_city());
        if (empty($data['address_1'])) $data['address_1'] = $this->clean($order->get_billing_address_1());
        if (empty($data['country'])) $data['country'] = $this->clean($order->get_billing_country());
        if (empty($data['name'])) $data['name'] = $this->clean($order->get_billing_first_name());
        if (empty($data['surname'])) $data['surname'] = $this->clean($order->get_billing_last_name());
        if (empty($data['country'])) $data['country'] = 'LV';
        if (empty($data['phone'])) $data['phone'] = $this->clean($order->get_billing_phone());

        //Fix postcode
        $data['postcode'] = preg_replace("/[^a-zA-Z0-9-]/", '', $data['postcode']);
        if (in_array($data['postcode'], array('LV', 'LT', 'EE'))) {
            $data['postcode'] = preg_replace("/[^0-9]/", "", $data['postcode']);
            if ($data['country'] == 'LV') {
                $data['postcode'] = 'LV-' . $data['postcode'];
            }
        }

        return ($object) ? (object)$data : $data;
    }

    private function get_order_weight($id_order)
    {
        $weight_unit = get_option('woocommerce_weight_unit');
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $order = wc_get_order($id_order);
            $weight = $order->get_meta('_cart_weight');
        } else {
            $weight = get_post_meta($id_order, '_cart_weight', true);
        }
        if ($weight_unit != 'kg') {
            $weight = wc_get_weight($weight, 'kg', $weight_unit);
        }

        return $weight;
    }

    public function get_send_method(WC_Order $order)
    {
        $send_method = '';
        foreach ($order->get_items('shipping') as $shipping_item_obj) {
            $send_method = $shipping_item_obj->get_method_id();
        }
        if ($send_method == 'post' || $send_method == 'pasts-expresspasts') {
            $send_method = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() || $order instanceof WC_Order
                ? $order->get_meta('_pasts_express_method')
                : get_post_meta($order->get_id(), '_pasts_express_method', true);
        } elseif (isset($shipping_item_obj)) {
            $send_method = $shipping_item_obj->get_method_id();
        }

        if (strpos($send_method, 'post') === false) {
            return '';
        }

        return str_replace('post_', '', $send_method);
    }

    protected static function getReferenceNumber($order_number)
    {
        $order_number = (string)$order_number;
        $kaal = array(7, 3, 1);
        $sl = $st = strlen($order_number);
        $total = 0;
        while ($sl > 0 and substr($order_number, --$sl, 1) >= '0') {
            $total += substr($order_number, ($st - 1) - $sl, 1) * $kaal[($sl % 3)];
        }
        $kontrollnr = ((ceil(($total / 10)) * 10) - $total);

        return $order_number . $kontrollnr;
    }

    private function makeReadableXmlResponse($xmlResponse)
    {
        $xmlResponse = str_ireplace(['SOAP-ENV:', 'SOAP:', 'ns3:'], '', $xmlResponse);
        $xml = simplexml_load_string($xmlResponse);

        // Another possible preparation variant
        /*$xmlWithNamespaces = simplexml_load_string($xmlResponse);
    $xml = str_replace(array_map(function($e) { return "$e:"; }, array_keys($xmlWithNamespaces->getNamespaces(true))), array(), $xmlResponse);*/

        return $xml;
    }

    private function get_xml_error_from_response($response)
    {
        if (
            strpos($response, 'HTTP Status 401') !== false
            && strpos($response, 'This request requires HTTP authentication.') !== false
        ) {
            return __('Bad API logins', 'pasts-expresspasts');
        }

        return __('Response is in the wrong format', 'pasts-expresspasts');
    }

    public function clean($string)
    {
        return str_replace('"', "'", $string);
    }

    private function send($url, $data = null, $checkCert = true)
    {
        if (is_string($data)) {
            $data = json_decode($data, true);
        }
        if (empty($data) || !is_array($data)) {
            $message = __('Invalid request payload.', 'pasts-expresspasts');
            return wp_json_encode(
                array(
                    'error'   => $message,
                    'code'    => 'invalid_request_payload',
                    'message' => $message,
                    'err'     => $message,
                ),
                JSON_UNESCAPED_UNICODE
            );
        }
        $response = wp_remote_post(
            $url,
            array(
                'timeout'    => 20,
                'redirection'=> 5,
                'sslverify'  => (bool) $checkCert,
                'headers'    => array(
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ),
                'body'       => http_build_query($data),
            )
        );
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            return wp_json_encode(
                array(
                    'error'   => $message,
                    'code'    => $response->get_error_code(),
                    'message' => $message,
                    'err'     => $message,
                ),
                JSON_UNESCAPED_UNICODE
            );
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($status_code < 200 || $status_code >= 300) {
            $message = is_string($body) && $body !== ''
                ? substr(wp_strip_all_tags($body), 0, 300)
                /* translators: %d: response HTTP status code */
                : sprintf(__('HTTP request failed with status %d.', 'pasts-expresspasts'), $status_code);
            return wp_json_encode(
                array(
                    'error'   => $message,
                    'code'    => 'http_status_' . $status_code,
                    'message' => $message,
                    'err'     => $message,
                    'status'  => $status_code,
                ),
                JSON_UNESCAPED_UNICODE
            );
        }

        if (!is_string($body) || $body === '') {
            $message = __('Empty response body.', 'pasts-expresspasts');
            return wp_json_encode(
                array(
                    'error'   => $message,
                    'code'    => 'empty_response_body',
                    'message' => $message,
                    'err'     => $message,
                ),
                JSON_UNESCAPED_UNICODE
            );
        }

        return $body;
    }
}
