<?php
/**
 * Handles order actions
 */
class Shipo_Order {

    public $order;

    /**
    * Constructor
    */
    public function __construct($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            throw new Exception(esc_html__('Order not found.', 'shipo'));
        }

        $this->order = $order;
    }

    public function generate_awb() {

        $dataToRequest = $this->prepare_data_to_request();

        if(empty($dataToRequest) || !empty($dataToRequest) && $dataToRequest['rate_id'] == null) {
            return;
        }

        // Call API to generate AWB
        $api = new Shipo_API();

        $expedition = $this->order->get_meta('_shipping_shipo_expedition');

        if($expedition != null) {
            $response = $api->request('shipment/send/' . $expedition, 'POST', $dataToRequest);
        }
        else {
            $response = $api->request('shipment', 'POST', $dataToRequest);
        }

        $this->order->update_meta_data('_shipo_awb_request', json_encode($dataToRequest));
        $this->order->update_meta_data('_shipo_awb_response', json_encode($response));
        $this->order->update_meta_data('_shipping_shipo_expedition', $response['expedition']);
        $this->order->save();

        if(empty($response)) {
            if($expedition != null) {
                throw new Exception(esc_html__('Error generating AWB.', 'shipo'));
            }

            return;
        }
        
        if(isset($response['success']) && $response['success'] == false) {
            if($expedition != null) {
                throw new Exception(
                    esc_html(isset($response['message']) ? $response['message'] : __('Error generating AWB.', 'shipo'))
                    . esc_html(wp_json_encode($response))
                );
            }

            return;
        }
        
        if(empty($response['awb'])) {
            if($expedition != null) {
                throw new Exception(esc_html__('Error generating AWB.', 'shipo'));
            }
            
            return;
        }
        
        // Update order with AWB
        $this->order->update_meta_data('_shipping_shipo_awb', $response['awb']);
        $this->order->update_meta_data('_shipping_shipo_awb_label_a4', $response['label_a4']);
        $this->order->update_meta_data('_shipping_shipo_awb_label_a6', $response['label_a6']);
        $this->order->save();
        
        return [
            'message' => __('AWB generated successfully.', 'shipo'),
            'data_to_request' => $dataToRequest,
            'api_response' => $response
        ];
    }

    private function prepare_data_to_request() {

        // Get order shipping data from order
        $order_shipping_data = $this->get_shipping_meta();

        // Get city and county from order
        $shipo_city_county = $this->order->get_meta('_shipping_shipo_city');
        $shipo_city_county = explode(', ', $shipo_city_county);
        $shipo_city = isset($shipo_city_county[0]) ? $shipo_city_county[0] : '';
        $shipo_county = isset($shipo_city_county[1]) ? $shipo_city_county[1] : (
            'bucuresti' === strtolower(remove_accents($shipo_city)) ? $shipo_city : ''
        );
        $recipient_address_type = $order_shipping_data['meta_data']['delivery_recipient'];

        $sender_address_type = get_option('shipo_sender_method');

        $shipment_data = array();
        $shipment_data["rate_id"] = (int)$order_shipping_data['meta_data']['rate_id'];
        $shipment_data["sender_address_type"] = $sender_address_type;
        $shipment_data["courier_slug"] = $order_shipping_data['meta_data']['courier_slug'];
        $shipment_data["courier_name"] = $order_shipping_data['name'];

        if($sender_address_type == 'locker' || $sender_address_type == 'pudo') {
            $locker_data = Shipo_Settings_Fields::get_sender_lockers();
            $locker_key = sanitize_key($shipment_data["courier_slug"] . '_' . $sender_address_type);
            $courier_locker = isset($locker_data[$locker_key]) && is_array($locker_data[$locker_key])
                ? $locker_data[$locker_key]
                : array();

            // The existing PUDO setup has no per-courier selector in admin.
            if ('pudo' === $sender_address_type && empty($courier_locker)) {
                $courier_locker = reset($locker_data);
            }

            if (is_array($courier_locker) && !empty($courier_locker['system_id'])) {
                $shipment_data["sender_address_id"] = $courier_locker['system_id'];
                $shipment_data["sender_locker_data"] = $locker_data;
            } else {
                throw new Exception(esc_html__('Select a sender locker for this courier in Shipo shipping settings before generating the AWB.', 'shipo'));
            }
        }
        else {
            $shipment_data["sender_address_id"] = (int)get_option('shipo_sender_address');
        }
        
        if($recipient_address_type == 'locker' || $recipient_address_type == 'pudo') {
            $shipment_data["recipient_address_id"] = $this->order->get_meta('_shipo_locker_system_id');
            $shipment_data["locker_data"] = json_decode($this->order->get_meta('_shipo_locker_data_json'), true);
            // The system id is stored as a plain string, not JSON. Reading it
            // through json_decode would yield null and break the API call.
            $shipment_data["locker_system_id"] = $this->order->get_meta('_shipo_locker_data_system_id');

            // For these rates the pickup point id is the destination, so an order missing it can never produce an AWB. Fail here with a message the merchant can act on, instead of sending a request the API can only reject.
            if ('' === trim((string) $shipment_data["recipient_address_id"])) {
                throw new Exception(esc_html__('This order has no pickup point saved. Ask the customer which locker or pickup point they want, then set it on the order before generating the AWB.', 'shipo'));
            }
        }
        
        $shipment_data["oras_sosire"] = $this->order->get_meta('_shipping_shipo_city');
        $shipment_data["strada_sosire"] = $this->order->get_meta('_shipping_shipo_street');

        $shipment_data["recipient_address_type"] = $recipient_address_type;
        $shipment_data["recipient_person_type"] = "personal";
        $shipment_data["recipient_name"] = $this->order->get_formatted_shipping_full_name();
        $shipment_data["recipient_email"] = $this->order->get_billing_email();
        $shipment_data["recipient_phone"] = $this->order->get_shipping_phone() ?: $this->order->get_billing_phone();
        $shipment_data["recipient_address_city"] = $shipo_city;
        $shipment_data["recipient_address_city_id"] = (int)$this->order->get_meta('_shipping_shipo_city_id');
        $shipment_data["recipient_address_county"] = $shipo_county;
        $shipment_data["recipient_address_municipality"] = $shipo_county;
        // $shipment_data["recipient_city_x"] = "27.5840500000";
        // $shipment_data["recipient_city_y"] = "47.1614940000";
        $recipient_postcode = in_array($recipient_address_type, array('locker', 'pudo'), true) && $this->order->meta_exists('_shipping_shipo_postcode')
            ? $this->order->get_meta('_shipping_shipo_postcode')
            : $this->order->get_shipping_postcode();
        $shipment_data["recipient_city_postal_code"] = $recipient_postcode;
        $shipping_sector = (string) $this->order->get_meta('_shipping_shipo_city_sector');
        $billing_sector = (string) $this->order->get_meta('_billing_shipo_city_sector');
        $billing_city = (string) $this->order->get_billing_city();
        $recipient_sector = '';
        if ('bucuresti' === strtolower(remove_accents($shipo_city))) {
            if (in_array($shipping_sector, array('1', '2', '3', '4', '5', '6'), true)) {
                $recipient_sector = (int) $shipping_sector;
            } elseif (
                'bucuresti' === strtolower(remove_accents($billing_city)) &&
                in_array($billing_sector, array('1', '2', '3', '4', '5', '6'), true)
            ) {
                $recipient_sector = (int) $billing_sector;
            }
        }
        $shipment_data["recipient_address_sector"] = $recipient_sector;
        $shipment_data["recipient_address_street_id"] = (int)$this->order->get_meta('_shipping_shipo_street_id');
        $shipment_data["recipient_address_street"] = $this->order->get_meta('_shipping_shipo_street');
        // $shipment_data["recipient_address_street_type"] = "Bulevardul";
        $shipment_data["recipient_address_postal_code"] = $recipient_postcode;
        $shipment_data["recipient_address_street_no"] = (int)$this->order->get_meta('_shipping_shipo_street_number');
        $shipment_data["recipient_address_building"] = $this->order->get_meta('_shipping_shipo_building') ? $this->order->get_meta('_shipping_shipo_building') : $this->order->get_meta('_billing_shipo_building');
        $shipment_data["recipient_address_entrance"] = $this->order->get_meta('_shipping_shipo_entrance') ? $this->order->get_meta('_shipping_shipo_entrance') : $this->order->get_meta('_billing_shipo_entrance');
        $shipment_data["recipient_address_floor"] = $this->order->get_meta('_shipping_shipo_floor') ? $this->order->get_meta('_shipping_shipo_floor') : $this->order->get_meta('_billing_shipo_floor');
        $shipment_data["recipient_address_apartment"] = $this->order->get_meta('_shipping_shipo_apartment') ? $this->order->get_meta('_shipping_shipo_apartment') : $this->order->get_meta('_billing_shipo_apartment');

        // Set Meta for expedition
        $expedition_meta["source"] = $this->order->get_meta('_wc_order_attribution_session_entry');
        $expedition_meta["platform"] = 'wordpress';
        $expedition_meta["plugin_version"] = SHIPO_PLUGIN_VERSION;
        $expedition_meta["device_type"] = $this->order->get_meta('_wc_order_attribution_device_type');
        $expedition_meta["user_agent"] = $this->order->get_meta('_wc_order_attribution_user_agent');

        $shipment_data["meta"] = $expedition_meta;

        // Get parcels data
        $parcels = new Shipo_Parcels($this->order->get_items());
        $parcels_data = $parcels->prepare();
        $shipment_data["parcels"] = $parcels_data["parcels"];
        
        $shipment_data["contents"] = wp_trim_words($parcels_data["contents"], 200);

        $payment_method = $this->order->get_payment_method();

        if($payment_method == 'cod') {
            $shipment_data['cod'] = (float)$this->order->get_total();
        }

        // The order's selected shipping line and payment method are the
        // authority at AWB time. Revalidate the saved value here so a forged
        // or manually-corrupted order meta value can never reach the API.
        if (Shipo_Insurance::order_requires_declared_value($this->order, '', false)) {
            $declared_value = $this->order->get_meta(Shipo_Insurance::DECLARED_VALUE_META_KEY, true);
            $declared_value_error = Shipo_Insurance::get_declared_value_error($declared_value);

            if ('' !== $declared_value_error) {
                throw new Exception(esc_html($declared_value_error));
            }

            $shipment_data['insurance'] = true;
            $shipment_data['declared_value'] = (float) Shipo_Insurance::normalize_declared_value($declared_value);
        }

        return $shipment_data;
    }

    public function get_shipping_meta() {
        $shipping_methods = $this->order->get_shipping_methods();
        $data = array();

        foreach ($shipping_methods as $shipping_method) {
            if ($shipping_method->get_method_id() === 'shipo') {
                $data['name'] = $shipping_method->get_name();
                $data['method_title'] = $shipping_method->get_method_title();
                $data['method_id'] = $shipping_method->get_method_id();
                $data['instance_id'] = $shipping_method->get_instance_id();
                $data['total'] = $shipping_method->get_total();
                $data['total_tax'] = $shipping_method->get_total_tax();

                $method_meta = $shipping_method->get_meta_data();
                
                if (!empty($method_meta)) {
                    foreach ($method_meta as $value) {
                        $data['meta_data'][$value->key] = $value->value;
                    }
                }
                
                break;
            }
        }

        return $data;
    }


    public function prepare_parcels() {
        $data = [
            "contents" => "",
            "parcels" => []
        ];

        $order_items = $this->order->get_items();
        foreach ($order_items as $item_id => $item) {
            $data["contents"] .= $item->get_name() . " x " . $item->get_quantity() . "\n";

            $product = $item->get_product();
            $length = $product->get_length();
            $width = $product->get_width();
            $height = $product->get_height();
            $weight = $product->get_weight();

            $data["parcels"][] = [
                "length" => $length,
                "width" => $width,
                "height" => $height,
                "declared_weight" => $weight,
                "weight" => $weight
            ];
        }

        return $data;
    }


    public function report_awb($message = null) {

        $dataToRequest = [];    
        $dataToRequest['request_data'] = json_decode($this->order->get_meta('_shipo_awb_request'), true);
        $dataToRequest['response_data'] = json_decode($this->order->get_meta('_shipo_awb_response'), true);
        $dataToRequest['endpoint'] = 'shipment';
        $dataToRequest['message'] = $message;

        $dataToRequest['other_data'] = [
            '_shipping_shipo_expedition' => $this->order->get_meta('_shipping_shipo_expedition'),
            '_billing_shipo_city' => $this->order->get_meta('_billing_shipo_city'),
            '_billing_shipo_city_id' => $this->order->get_meta('_billing_shipo_city_id'),
            '_billing_shipo_sector' => $this->order->get_meta('_billing_shipo_sector'),
            '_billing_shipo_street' => $this->order->get_meta('_billing_shipo_street'),
            '_billing_shipo_street_id' => $this->order->get_meta('_billing_shipo_street_id'),
            '_billing_shipo_street_number' => $this->order->get_meta('_billing_shipo_street_number'),
            '_billing_shipo_coord' => $this->order->get_meta('_billing_shipo_coord'),
            '_shipping_shipo_city' => $this->order->get_meta('_shipping_shipo_city'),
            '_shipping_shipo_city_id' => $this->order->get_meta('_shipping_shipo_city_id'),
            '_shipping_shipo_sector' => $this->order->get_meta('_shipping_shipo_sector'),
            '_shipping_shipo_street' => $this->order->get_meta('_shipping_shipo_street'),
            '_shipping_shipo_street_id' => $this->order->get_meta('_shipping_shipo_street_id'),
            '_shipping_shipo_street_number' => $this->order->get_meta('_shipping_shipo_street_number'),
            '_shipping_shipo_coord' => $this->order->get_meta('_shipping_shipo_coord'),
            '_shipo_address_id' => $this->order->get_meta('_shipo_address_id'),
        ];

        $api = new Shipo_API();
        $response = $api->request('report', 'POST', $dataToRequest);
        
        if(isset($response['success']) && $response['success'] == false) {
            throw new Exception(
                esc_html(isset($response['message']) ? $response['message'] : __('Error sending report.', 'shipo'))
                . esc_html(wp_json_encode($response))
            );
        }

        return [
            'success' => true,
            'message' => isset($response['message']) ? esc_html($response['message']) : esc_html(__('Report sent successfully.', 'shipo')),
        ];
    }
}
