<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\Jetpack\Constants;

class Pasts_Express_Labels
{
    private $post_api;
    private $post_emails;
    private $post_settings;
    private $pasts_express_configs;
    private $send_methods = array();

    public function __construct()
    {
        $this->post_api = new Pasts_Express_Api();
        $this->post_emails = new Pasts_Express_Emails();
        $this->pasts_express_configs = Pasts_Express_Core::get_configs();
        $this->post_settings = Pasts_Express_Core::get_settings();

        foreach ($this->pasts_express_configs['method_params'] as $method_values) {
            if (!$method_values['is_shipping_method']) continue;
            $this->send_methods[$method_values['key']] = 'post_' . $method_values['key'];
        }
    }

    public function create_parcel($orderIds = array(), $regenerate = false)
    {
        if (isset($this->post_settings['test_mode']) && $this->post_settings['test_mode'] === 'yes') {
            $url = 'https://expresstest.pasts.lv/parcelsApi/create';
        } else {
            $url = 'https://express.pasts.lv/parcelsApi/create';
        }
        $secret = $this->post_settings['api_user'];
        $hs_code = $this->post_settings['hs_code'];
        $origin_country_id = $this->post_settings['origin_country_id'];
        $error = array();
        $countries = $this->getCountries();
        $is_hpos_enabled = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        foreach ($orderIds as $orderId) {
            $wc_order = wc_get_order($orderId);
            $barcode = $is_hpos_enabled
                ? $wc_order->get_meta(Pasts_Express_Core::get_configs()['meta_keys']['barcode'])
                : get_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['barcode'], true);

            if (!$barcode || $regenerate) {
                $send_method = $this->post_api->get_send_method($wc_order);
                $terminal_id = $is_hpos_enabled
                    ? $wc_order->get_meta(Pasts_Express_Core::get_configs()['meta_keys']['terminal_id'])
                    : get_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['terminal_id'], true);
                $phone = $wc_order->get_shipping_phone();
                if (empty($phone)) {
                    $phone = $wc_order->get_billing_phone();
                }

                // Cash on delivery data
                if ($wc_order->get_payment_method() == 'cod') {
                    $cod = array(
                        'insured'          => 1,
                        'insurance_sum'    => $wc_order->get_total(),
                        'post_payment'     => 1,
                        'post_payment_sum' => $wc_order->get_total(),
                        'post_payment_aim' => "Order " . $orderId,
                    );
                } else {
                    $cod = array();
                }

                $first_name = $wc_order->get_shipping_first_name();
                if (empty($first_name)) {
                    $first_name = $wc_order->get_billing_first_name();
                }
                $last_name = $wc_order->get_shipping_last_name();
                if (empty($last_name)) {
                    $last_name = $wc_order->get_billing_last_name();
                }
                $country = $wc_order->get_shipping_country();
                if (empty($country)) {
                    $country = $wc_order->get_billing_country();
                }
                $country = $this->normalizeCountryCode($country);
                $order_city = $wc_order->get_shipping_city();
                if (empty($order_city)) {
                    $order_city = $wc_order->get_billing_city();
                }
                $order_address = $wc_order->get_shipping_address_1();
                if (empty($order_address)) {
                    $order_address = $wc_order->get_billing_address_1();
                }

                // Make 1 variable that stores country ID for LV, LT or EE
                switch ($country) {
                    case 'LV':
                        $baltic_country_id = $countries['LV']['id'] ?? '7';
                        break;
                    case 'LT':
                        $baltic_country_id = $countries['LT']['id'] ?? '2';
                        break;
                    case 'EE':
                        $baltic_country_id = $countries['EE']['id'] ?? '1';
                        break;
                    default:
                        $baltic_country_id = '';
                }

                $zipcode = $wc_order->get_shipping_postcode();
                if (empty($zipcode)) {
                    $zipcode = $wc_order->get_billing_postcode();
                }
                $zipcode = preg_replace("/[^a-zA-Z0-9-]/", '', $zipcode);
                if (in_array($country, array('LT', 'EE'))) {
                    $zipcode = preg_replace('/[^0-9]/', '', $zipcode);
                }

                $package_weight = 0;
                $product_data = array();
                foreach ($wc_order->get_items() as $item) {
                    if ($item->get_product()->get_weight() !== '') {
                        $weight = $item->get_product()->get_weight();
                    } else {
                        $weight = 0.001;
                    }

                    $package_weight += $weight;

                    $product_data[] = array(
                        'hs_code'           => $hs_code,
                        'origin_country_id' => $origin_country_id,
                        'title'             => $item->get_name(),
                        'amount'            => $item->get_quantity(),
                        'value'             => round($item->get_total(), 2),
                        'weight'            => round($weight, 3),
                    );
                }
                $package_weight = round($package_weight, 3);

                $original_comment = $wc_order->get_customer_note();
                $comment = $this->remove_emoji($original_comment);

                if ($original_comment !== $comment) {
                    $wc_order->set_customer_note($comment);
                }

                if ($send_method == 'pt') {
                    $shipment_data = array(
                        $orderId => array(
                            'name_surname'   => $first_name . ' ' . $last_name,
                            'phone'          => $phone,
                            'email'          => $wc_order->get_billing_email(),
                            'country_id'     => $baltic_country_id,
                            'comments'       => $comment,
                            'ParcelContent'  => $product_data,
                            'package_weight' => $package_weight
                        )
                    );
                    $shipment_data[$orderId] = array_merge($shipment_data[$orderId], $cod);

                    if ($country == 'LV') {
                        if (substr($terminal_id, 0, 4) === 'ext_') {
                            $box_size = $is_hpos_enabled
                                ? $wc_order->get_meta($this->pasts_express_configs['meta_keys']['box_size'])
                                : get_post_meta($orderId, $this->pasts_express_configs['meta_keys']['box_size'], true);
                            if (empty($box_size)) {
                                Pasts_Express_Helper::add_msg($orderId . ' - ' . __('Please select box size.', 'pasts-expresspasts'), 'error');
                                wp_safe_redirect(wp_get_referer());
                                return false;
                            }
                            $shipment_data[$orderId]['ext_station_size'] = $box_size;
                            $shipment_data[$orderId]['ext_station_id'] = str_replace('ext_', '', $terminal_id);
                        } else {
                            $shipment_data[$orderId]['station_id'] = $terminal_id;
                        }

                        $shipment_data[$orderId]['type'] = 'Ie';
                    } elseif (in_array($country, array('LT', 'EE'))) {
                        if (substr($terminal_id, 0, 4) === 'ext_') {
                            $terminals = Pasts_Express_Terminals::read_ext_terminals_file();
                            if (is_array($terminals) && $terminal_id) {
                                foreach ($terminals as $terminal) {
                                    if ($terminal['id'] == $terminal_id) {
                                        $postcode = $terminal['zipcode'];
                                        $city = $terminal['city'] ?? $terminal['area'];
                                        break;
                                    }
                                }
                            }

                            $box_size = $is_hpos_enabled
                                ? $wc_order->get_meta($this->pasts_express_configs['meta_keys']['box_size'])
                                : get_post_meta($orderId, $this->pasts_express_configs['meta_keys']['box_size'], true);
                            if (empty($box_size)) {
                                Pasts_Express_Helper::add_msg($orderId . ' - ' . __('Please select box size.', 'pasts-expresspasts'), 'error');
                                wp_safe_redirect(wp_get_referer());
                                return false;
                            }
                            $shipment_data[$orderId]['ext_station_size'] = $box_size;
                            $shipment_data[$orderId]['ext_station_id'] = str_replace('ext_', '', $terminal_id);
                        } else {
                            $terminals = Pasts_Express_Terminals::read_terminals_file_lt();
                            if (is_array($terminals) && $terminal_id) {
                                foreach ($terminals as $terminal) {
                                    if ($terminal['id'] == $terminal_id) {
                                        $postcode = str_replace('LT-', '', $terminal['postal_code']);
                                        $city = $terminal['city'] ?? $terminal['area'];
                                        break;
                                    }
                                }
                            }

                            $shipment_data[$orderId]['terminal_id'] = $terminal_id;
                        }

                        $box_size = $is_hpos_enabled
                            ? $wc_order->get_meta($this->pasts_express_configs['meta_keys']['box_size'])
                            : get_post_meta($orderId, $this->pasts_express_configs['meta_keys']['box_size'], true);
                        if (empty($box_size)) {
                            Pasts_Express_Helper::add_msg($orderId . ' - ' . __('Please select box size.', 'pasts-expresspasts'), 'error');
                            wp_safe_redirect(wp_get_referer());
                            return false;
                        }
                        $shipment_data[$orderId]['size'] = $box_size;
                        $shipment_data[$orderId]['type'] = 'Be';
                        $shipment_data[$orderId]['zipcode'] = $postcode ?? $zipcode;
                        $shipment_data[$orderId]['city'] = $city ?? $order_city;
                    } else {
                        Pasts_Express_Helper::add_msg($orderId . ' - ' . __("Can't use this shipping method with selected country.", 'pasts-expresspasts'), 'error');
                        wp_safe_redirect(wp_get_referer());
                        return false;
                    }
                } elseif ($send_method == 'c') {
                    $country_number = $this->getCountryIdByIso2($country, $countries);

                    if ($country == 'LT' || $country == 'EE') {
                        $country_type = 'Be';
                    } elseif ($country == 'LV') {
                        $country_type = 'Ie';
                    } else {
                        $country_type = 'Ems';
                    }

                    if (empty($country_number)) {
                        Pasts_Express_Debug::debug_write(array(
                            'order_id' => $orderId,
                            'shipping_country' => $wc_order->get_shipping_country(),
                            'billing_country' => $wc_order->get_billing_country(),
                            'normalized_country' => $country,
                            'countries_loaded' => is_array($countries) ? count($countries) : 0,
                            'countries_has_key' => is_array($countries) && isset($countries[$country]) ? 'yes' : 'no',
                        ), 'COUNTRY ID RESOLVE FAILED');

                        Pasts_Express_Helper::add_msg(
                            /* translators: %s: country code */
                            $orderId . ' - ' . sprintf(__('Country ID could not be resolved for country code: %s', 'pasts-expresspasts'), $country),
                            'error'
                        );

                        wp_safe_redirect(wp_get_referer());
                        return false;
                    }

                    $shipment_data = array(
                        $orderId => array(
                            'type'             => $country_type,
                            'name_surname'     => $first_name . ' ' . $last_name,
                            'phone'            => $phone,
                            'email'            => $wc_order->get_billing_email(),
                            'country_id'       => $country_number,
                            'city'             => $order_city,
                            'street'           => $order_address,
                            'zipcode'          => $zipcode,
                            'comments'         => $comment,
                            'package_contents' => 'Prece',
                            'content_currency' => 'EUR',
                            'ParcelContent'    => $product_data,
                            'package_weight'   => $package_weight
                        )
                    );
                    $shipment_data[$orderId] = array_merge($shipment_data[$orderId], $cod);

                    if ($country == 'US') {
                        $order_state = $wc_order->get_shipping_state();
                        if (empty($order_state)) {
                            $order_state = $wc_order->get_billing_state();
                        }

                        $shipment_data[$orderId]['zip_state'] = $order_state;
                        $shipment_data[$orderId]['house'] = '.';
                    }
                    if ($country == 'RU') {
                        $shipment_data[$orderId]['house'] = '.';
                    }
                } elseif ($send_method == 'po') {
                    if ($country == 'LV' || $country == 'LT') {
                        $shipment_data = array(
                            $orderId => array(
                                'name_surname'   => $first_name . ' ' . $last_name,
                                'phone'          => $phone,
                                'email'          => $wc_order->get_billing_email(),
                                'country_id'     => $baltic_country_id,
                                'city'           => $order_city,
                                'street'         => $order_address,
                                'zipcode'        => $zipcode,
                                'comments'       => $comment,
                                'pickup'         => 1,
                                'ParcelContent'  => $product_data,
                                'package_weight' => $package_weight
                            )
                        );
                        $shipment_data[$orderId] = array_merge($shipment_data[$orderId], $cod);

                        // Different data for LV and LT
                        switch ($country) {
                            case 'LV':
                                $terminals = Pasts_Express_Terminals::read_post_file_lv();
                                if (is_array($terminals) && $terminal_id) {
                                    foreach ($terminals as $terminal) {
                                        if ($terminal['id'] == $terminal_id) {
                                            $terminal_postcode = 'LV-' . $terminal['postcode'];
                                            $terminal_city = $terminal['city'] ?? $terminal['area'] ?? $terminal['district'] ?? '';
                                            $terminal_address = $terminal['street'] ?? '';
                                            if (!empty($terminal['house'])) {
                                                $terminal_address .= " {$terminal['house']}";
                                            }
                                            if (!empty($terminal['apartment'])) {
                                                $terminal_address .= "-{$terminal['apartment']}";
                                            }
                                        }
                                    }
                                }
                                $shipment_data[$orderId]['type'] = 'Ie';
                                $shipment_data[$orderId]['pickup_zipcode'] = $terminal_postcode ?? '';
                                $shipment_data[$orderId]['sms_invite'] = 1;

                                // Fill address if order address is empty
                                if (empty($shipment_data[$orderId]['zipcode']) && empty($shipment_data[$orderId]['city']) && empty($shipment_data[$orderId]['street'])) {
                                    $shipment_data[$orderId]['city'] = $terminal_city ?? '';
                                    $shipment_data[$orderId]['zipcode'] = $terminal_id;
                                    $shipment_data[$orderId]['street'] = $terminal_address ?? '';
                                }
                                break;
                            case 'LT':
                                $shipment_data[$orderId]['type'] = 'Be';
                                $shipment_data[$orderId]['pickup_zipcode'] = $terminal_id;
                                if (empty($shipment_data[$orderId]['city']) || empty($shipment_data[$orderId]['street'])) {
                                    $terminals = Pasts_Express_Terminals::read_post_file_lt();
                                    if (is_array($terminals) && $terminal_id) {
                                        foreach ($terminals as $terminal) {
                                            if ($terminal['id'] == $terminal_id) {
                                                $terminal_city = $terminal['city'] ?? $terminal['area'] ?? $terminal['district'] ?? '';
                                                $terminal_address = $terminal['street'] ?? '';
                                                if (!empty($terminal['house'])) {
                                                    $terminal_address .= " {$terminal['house']}";
                                                }
                                                if (!empty($terminal['apartment'])) {
                                                    $terminal_address .= "-{$terminal['apartment']}";
                                                }
                                            }
                                        }
                                    }
                                }

                                // Fill address if order address is empty
                                if (empty($shipment_data[$orderId]['zipcode']) && empty($shipment_data[$orderId]['city']) && empty($shipment_data[$orderId]['street'])) {
                                    $shipment_data[$orderId]['city'] = $terminal_city ?? '';
                                    $shipment_data[$orderId]['zipcode'] = $terminal_id;
                                    $shipment_data[$orderId]['street'] = $terminal_address ?? '';
                                }
                                break;
                            default:
                        }
                    } else {
                        Pasts_Express_Helper::add_msg($orderId . ' - ' . __("Can't use this shipping method with selected country.", 'pasts-expresspasts'), 'error');
                        wp_safe_redirect(wp_get_referer());
                        return false;
                    }
                } elseif ($send_method == 'ck') {
                    if ($country == 'LV') {
                        $shipment_data = array(
                            $orderId => array(
                                'type'           => 'Ie',
                                'name_surname'   => $first_name . ' ' . $last_name,
                                'phone'          => $phone,
                                'email'          => $wc_order->get_billing_email(),
                                'country_id'     => $baltic_country_id,
                                'comments'       => $comment,
                                'statoil_id'     => $terminal_id,
                                'ParcelContent'  => $product_data,
                                'package_weight' => $package_weight
                            )
                        );
                        $shipment_data[$orderId] = array_merge($shipment_data[$orderId], $cod);
                    } else {
                        Pasts_Express_Helper::add_msg($orderId . ' - ' . __("Can't use this shipping method with selected country.", 'pasts-expresspasts'), 'error');
                        wp_safe_redirect(wp_get_referer());
                        return false;
                    }
                } else {
                    Pasts_Express_Helper::add_msg($orderId . ' - ' . __('Shipping method not supported.', 'pasts-expresspasts'), 'error');
                    wp_safe_redirect(wp_get_referer());
                    return false;
                }

                $shipment_data[$orderId]['data_source'] = 'WooCommerce WebDev';
                $shipment_data[$orderId]['data_version'] = Constants::get_constant('WC_VERSION');

                $data = array(
                    'secret'  => $secret,
                    'parcels' => $shipment_data,
                );

                $response = $this->send($url, $data);

                //Debug
                $data['url'] = $url;
                Pasts_Express_Debug::debug_write($data, 'CREATE PARCEL REQUEST');
                Pasts_Express_Debug::debug_write($response, 'CREATE PARCEL RESPONSE');

                // Checks response for errors. They can be in multiple levels
                if (!is_array($response)) {
                    $response = json_decode($response, true);
                    $err_keys = array('phone', 'zipcode', 'pickup_zipcode', 'zip_state', 'country_id');
                    if (isset($response['error']) || !isset($response[$orderId])) {
                        $error[$orderId] = $response['error'];
                        if ($is_hpos_enabled) {
                            $wc_order->update_meta_data(Pasts_Express_Core::get_configs()['meta_keys']['error'], $response['error']);
                            $wc_order->update_meta_data('_pasts_express_barcode', '');
                        } else {
                            update_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['error'], $response['error']);
                            update_post_meta($orderId, '_pasts_express_barcode', '');
                        }
                    } else {
                        if (is_array($response[$orderId])) {
                            $err_msg = '';
                            foreach ($err_keys as $key) {
                                if (array_key_exists($key, $response[$orderId])) {
                                    $err_msg .= $response[$orderId][$key] . '; ';
                                }
                            }

                            if (isset($response[$orderId]['ParcelContent'])) {
                                $err_msg .= json_encode($response[$orderId]['ParcelContent'], JSON_UNESCAPED_UNICODE) . '; ';
                            } elseif (empty($err_msg)) {
                                $err_msg = json_encode($response[$orderId], JSON_UNESCAPED_UNICODE);
                            }

                            $error[$orderId] = $err_msg;
                            if ($is_hpos_enabled) {
                                $wc_order->update_meta_data(Pasts_Express_Core::get_configs()['meta_keys']['error'], $err_msg);
                                $wc_order->update_meta_data('_pasts_express_barcode', '');
                            } else {
                                update_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['error'], $err_msg);
                                update_post_meta($orderId, '_pasts_express_barcode', '');
                            }
                        } else {
                            if ($is_hpos_enabled) {
                                $wc_order->update_meta_data(Pasts_Express_Core::get_configs()['meta_keys']['error'], '');

                                if (count($response) > 1) {
                                    $wc_order->update_meta_data('_pasts_express_barcode', implode(',', $response));
                                } else {
                                    $wc_order->update_meta_data('_pasts_express_barcode', $response[$orderId]);
                                }
                            } else {
                                update_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['error'], '');

                                if (count($response) > 1) {
                                    update_post_meta($orderId, '_pasts_express_barcode', implode(',', $response));
                                } else {
                                    update_post_meta($orderId, '_pasts_express_barcode', $response[$orderId]);
                                }
                            }
                        }
                    }
                }

                $wc_order->save();

                if (empty($error[$orderId])) {
                    $barcode = $is_hpos_enabled
                        ? $wc_order->get_meta(Pasts_Express_Core::get_configs()['meta_keys']['barcode'])
                        : get_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['barcode'], true);
                    do_action('pasts_expresspasts_label_register_successful', $wc_order, $barcode);
                } else {
                    do_action('pasts_expresspasts_label_register_failed', $wc_order, $error[$orderId]);
                }
            }
        }

        return $error;
    }

    public function print_labels($orderIds = array(), $download = true, $regenerate = false)
    {
        $error = $this->create_parcel($orderIds, $regenerate);

        if (empty($error)) {
            $label_barcodes = $sticker_barcodes = array();
            $time = time();
            foreach ($orderIds as $orderId) {
                $wc_order = wc_get_order($orderId);
                $send_method = $this->post_api->get_send_method($wc_order);
                $country = $wc_order->get_shipping_country();
                if (empty($country)) {
                    $country = $wc_order->get_billing_country();
                }

                $country = $this->normalizeCountryCode($country);
                $barcode = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
                    ? $wc_order->get_meta(Pasts_Express_Core::get_configs()['meta_keys']['barcode'])
                    : get_post_meta($orderId, Pasts_Express_Core::get_configs()['meta_keys']['barcode'], true);

                if (($send_method == 'c') && ($country != 'LT' && $country != 'LV')) {
                    $label_barcodes = array_merge($label_barcodes, explode(',', $barcode));
                } else {
                    $sticker_barcodes = array_merge($sticker_barcodes, explode(',', $barcode));
                }
            }

            if (!empty($label_barcodes)) {
                if (isset($this->post_settings['test_mode']) && $this->post_settings['test_mode'] === 'yes') {
                    $url = 'https://expresstest.pasts.lv/parcelsDocumentsApi/labels';
                } else {
                    $url = 'https://express.pasts.lv/parcelsDocumentsApi/labels';
                }
                $data = array(
                    'secret'  => $this->post_settings['api_user'],
                    'parcels' => $label_barcodes,
                );

                //Debug
                $data['url'] = $url;
                Pasts_Express_Debug::debug_write($data, 'LABEL REQUEST');

                $label_response = $this->send($url, $data);
                //Pasts_Express_Debug::debug_write($label_response, 'LABEL RESPONSE');
            }
            if (!empty($sticker_barcodes)) {
                if (isset($this->post_settings['test_mode']) && $this->post_settings['test_mode'] === 'yes') {
                    $url = 'https://expresstest.pasts.lv/parcelsDocumentsApi/stickers';
                } else {
                    $url = 'https://express.pasts.lv/parcelsDocumentsApi/stickers';
                }
                $data = array(
                    'secret'  => $this->post_settings['api_user'],
                    'size'    => '150x100',
                    'parcels' => $sticker_barcodes,
                );

                //Debug
                $data['url'] = $url;
                Pasts_Express_Debug::debug_write($data, 'STICKER REQUEST');

                $sticker_response = $this->send($url, $data);
                //Pasts_Express_Debug::debug_write($sticker_response, 'STICKER RESPONSE');
            }

            if (!empty($label_response) xor !empty($sticker_response)) {
                $response = !empty($label_response) ? $label_response : $sticker_response;
                $resp = json_decode($response, true);
                $name = !empty($label_response) ? 'labels_' . $time . '.pdf' : 'stickers_' . $time . '.pdf';

                if (!is_array($response) && json_last_error() != 0) {
                    $refresh_url = wp_validate_redirect(wp_get_referer(), admin_url('edit.php?post_type=shop_order'));
                    if ($this->redirect_to_generated_file($name, $response, $refresh_url)) {
                        return;
                    }

                    Pasts_Express_Helper::add_msg(__('Failed to prepare labels file.', 'pasts-expresspasts'), 'error');
                    wp_safe_redirect(wp_get_referer());
                } else {
                    /* translators: %s: document type */
                    $err_msg = sprintf(__('Can\'t generate %s. API response: ', 'pasts-expresspasts'), 'labels');
                    Pasts_Express_Helper::add_msg($err_msg . $response, 'error');
                    wp_safe_redirect(wp_get_referer());
                }
            } elseif (!empty($label_response) && !empty($sticker_response)) {
                $label_resp = json_decode($label_response, true);
                $sticker_resp = json_decode($sticker_response, true);
                if (!is_array($label_response) && !is_array($sticker_response) && json_last_error() != 0) {
                    //Output files as ZIP
                    if (class_exists('ZipArchive')) {
                        $zip = new ZipArchive();
                        $zipname = 'labels_' . $time . '.zip'; // Zip name
                        $zip->open($zipname, ZipArchive::CREATE);
                        $zip->addFromString('labels_' . $time . '.pdf', $label_response);
                        $zip->addFromString('stickers_' . $time . '.pdf', $sticker_response);
                        $zip->close();

                        $refresh_url = wp_validate_redirect(wp_get_referer(), admin_url('edit.php?post_type=shop_order'));
                        $zip_content = file_get_contents($zipname);
                        if ($zip_content !== false) {
                            if ($this->redirect_to_generated_file($zipname, $zip_content, $refresh_url)) {
                                wp_delete_file($zipname);
                                return;
                            }
                        }

                        wp_delete_file($zipname);
                        Pasts_Express_Helper::add_msg(__('Failed to prepare ZIP file.', 'pasts-expresspasts'), 'error');
                        wp_safe_redirect(wp_get_referer());
                    } else {
                        Pasts_Express_Helper::add_msg(__('PHP ZipArchive library not installed https://www.php.net/manual/en/class.ziparchive.php', 'pasts-expresspasts'), 'error');
                        wp_safe_redirect(wp_get_referer());
                    }
                } else {
                    $resp = is_array($label_response) ? json_encode($label_response, JSON_UNESCAPED_UNICODE) : json_encode($sticker_response, JSON_UNESCAPED_UNICODE);
                    /* translators: %s: document type */
                    $err_msg = sprintf(__('Can\'t generate %s. API response: ', 'pasts-expresspasts'), 'labels');
                    Pasts_Express_Helper::add_msg($err_msg . $resp, 'error');
                    wp_safe_redirect(wp_get_referer());
                }
            } else {
                Pasts_Express_Helper::add_msg(__('Can\'t generate labels. Empty API response', 'pasts-expresspasts'), 'error');
                wp_safe_redirect(wp_get_referer());
            }
        } else {
            foreach ($error as $id => $err) {
                Pasts_Express_Helper::add_msg('Order #' . $id . ' - ' . $err, 'error');
            }
            wp_safe_redirect(wp_get_referer());
        }
    }

    private function redirect_to_generated_file($name, $content, $refresh_url)
    {
        if (!is_string($content) || $content === '') {
            return false;
        }

        $upload = Pasts_Express_Uploads_Files::upload_to_plugin_uploads($name, $content, 'stickers');
        if (!empty($upload['error']) || empty($upload['url'])) {
            return false;
        }

        header('refresh:1;url=' . esc_url_raw($refresh_url));
        wp_safe_redirect(esc_url_raw($upload['url']));
        exit;
    }

    public function clean($string)
    {
        return str_replace('"', "'", $string);
    }

    public static function pasts_express_call_courier_actions()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'pasts-expresspasts'));
        }
        check_admin_referer('pasts_express_call_courier', 'pasts_express_call_courier_nonce');

        $pickup_date = isset($_GET['courier_pickup_date']) ? sanitize_text_field(wp_unslash($_GET['courier_pickup_date'])) : '';
        $pickup_time_from = isset($_GET['courier_time_from']) ? sanitize_text_field(wp_unslash($_GET['courier_time_from'])) : '';
        $pickup_time_to = isset($_GET['courier_time_to']) ? sanitize_text_field(wp_unslash($_GET['courier_time_to'])) : '';

        $post_api = new Pasts_Express_Api();
        $call_quantity = isset($_GET['call_quantity']) ? absint(wp_unslash($_GET['call_quantity'])) : 0;
        $call_quantity = max(0, min(29, $call_quantity));

        $validation_errors = self::validate_courier_call_fields($pickup_date, $pickup_time_from, $pickup_time_to, $call_quantity);
        if (!empty($validation_errors)) {
            Pasts_Express_Helper::add_msg(implode(' ', $validation_errors), 'error');
            wp_safe_redirect(wp_get_referer());
            exit;
        }

        $callCarrierReturn = $post_api->call_courier($call_quantity, $pickup_date, $pickup_time_from, $pickup_time_to);

        if (!empty($callCarrierReturn['msg'])) {
            Pasts_Express_Helper::add_msg(__('Pasts courier delivery called', 'pasts-expresspasts'), 'pasts-express-notice');
        } else {
            Pasts_Express_Helper::add_msg(__('There was an error calling Pasts courier delivery.', 'pasts-expresspasts') . ' ' . __('Error', 'pasts-expresspasts') . ': ' . $callCarrierReturn['err'], 'error');
        }
        wp_safe_redirect(wp_get_referer());
        exit;
    }

    private static function validate_courier_call_fields($pickup_date, $pickup_time_from, $pickup_time_to, $call_quantity)
    {
        $errors = array();

        if ($call_quantity < 1 || $call_quantity > 29) {
            $errors[] = __('Number of parcels must be between 1 and 29.', 'pasts-expresspasts');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pickup_date)) {
            $errors[] = __('Pickup date must be in YYYY-MM-DD format.', 'pasts-expresspasts');
        } else {
            $date_timestamp = strtotime($pickup_date . ' 00:00:00');
            $today_timestamp = strtotime(current_time('Y-m-d') . ' 00:00:00');

            if (!$date_timestamp) {
                $errors[] = __('Pickup date is invalid.', 'pasts-expresspasts');
            } elseif ($date_timestamp < $today_timestamp) {
                $errors[] = __('Pickup date cannot be in the past.', 'pasts-expresspasts');
            } elseif ((int) wp_date('N', $date_timestamp) > 5) {
                $errors[] = __('Pickup date must be a working day.', 'pasts-expresspasts');
            }
        }

        $time_from_minutes = self::courier_time_to_minutes($pickup_time_from);
        $time_to_minutes = self::courier_time_to_minutes($pickup_time_to);

        if ($time_from_minutes === false) {
            $errors[] = __('Pickup time from must be in HH:MM format.', 'pasts-expresspasts');
        }
        if ($time_to_minutes === false) {
            $errors[] = __('Pickup time to must be in HH:MM format.', 'pasts-expresspasts');
        }

        if ($time_from_minutes !== false && ($time_from_minutes < 480 || $time_from_minutes > 1020)) {
            $errors[] = __('Pickup time from must be between 08:00 and 17:00.', 'pasts-expresspasts');
        }
        if ($time_to_minutes !== false && ($time_to_minutes < 480 || $time_to_minutes > 1020)) {
            $errors[] = __('Pickup time to must be between 08:00 and 17:00.', 'pasts-expresspasts');
        }

        if ($time_from_minutes !== false && $time_to_minutes !== false) {
            if ($time_to_minutes <= $time_from_minutes) {
                $errors[] = __('Pickup time to must be later than pickup time from.', 'pasts-expresspasts');
            } elseif (($time_to_minutes - $time_from_minutes) < 120) {
                $errors[] = __('Pickup time interval must be at least 2 hours.', 'pasts-expresspasts');
            }
        }

        return $errors;
    }

    private static function courier_time_to_minutes($time)
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $time, $matches)) {
            return false;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    public function send($url, $data = null, $checkCert = true)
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
                'timeout'     => 20,
                'redirection' => 5,
                'sslverify'   => (bool) $checkCert,
                'headers'     => array(
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ),
                'body'        => http_build_query($data),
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

    public function getCountries()
    {
        $results = Pasts_Express_Terminals::read_countries_file();

        if (empty($results) || !is_array($results) || count($results) <= 3) {
            $remote_results = $this->fetchCountriesFromApi();

            if (!empty($remote_results) && is_array($remote_results)) {
                $results = $remote_results;
            }
        }

        $countries = array();

        foreach ($results as $result) {
            if (isset($result['iso2'], $result['id']) && !is_numeric($result['iso2'])) {
                $countries[mb_strtoupper($result['iso2'])] = $result;
            }

            if (isset($result['Country']['iso2'], $result['Country']['id']) && !is_numeric($result['Country']['iso2'])) {
                $countries[mb_strtoupper($result['Country']['iso2'])] = $result['Country'];
            }
        }

        return $countries;
    }

    private function normalizeCountryCode($country)
    {
        $country = trim((string) $country);

        if ($country === '') {
            return '';
        }

        $country = html_entity_decode($country, ENT_QUOTES, 'UTF-8');

        if (strlen($country) === 2) {
            return mb_strtoupper($country);
        }

        if (function_exists('WC') && WC()->countries) {
            $wc_countries = WC()->countries->get_countries();

            foreach ($wc_countries as $code => $name) {
                if (mb_strtolower($name) === mb_strtolower($country)) {
                    return mb_strtoupper($code);
                }
            }
        }

        $aliases = array(
            'ROMANIA'  => 'RO',
            'RUMĀNIJA' => 'RO',
            'ROUMANIA' => 'RO',
        );

        $key = mb_strtoupper($country);

        return $aliases[$key] ?? $key;
    }

    private function getCountryIdByIso2($country, $countries = array())
    {
        $country = $this->normalizeCountryCode($country);

        if ($country === '') {
            return '';
        }

        if (isset($countries[$country]['id'])) {
            return $countries[$country]['id'];
        }

        if (is_array($countries)) {
            foreach ($countries as $result) {
                if (isset($result['iso2']) && mb_strtoupper($result['iso2']) === $country && isset($result['id'])) {
                    return $result['id'];
                }

                if (
                    isset($result['Country']['iso2']) &&
                    mb_strtoupper($result['Country']['iso2']) === $country &&
                    isset($result['Country']['id'])
                ) {
                    return $result['Country']['id'];
                }
            }
        }

        $remote_countries = $this->fetchCountriesFromApi();

        foreach ($remote_countries as $result) {
            if (isset($result['iso2']) && mb_strtoupper($result['iso2']) === $country && isset($result['id'])) {
                return $result['id'];
            }

            if (
                isset($result['Country']['iso2']) &&
                mb_strtoupper($result['Country']['iso2']) === $country &&
                isset($result['Country']['id'])
            ) {
                return $result['Country']['id'];
            }
        }

        return '';
    }

    private function fetchCountriesFromApi()
    {
        $urls = array(
            'https://express.pasts.lv/countriesApi/index',
            'https://express.pasts.lv/countriesApi',
        );

        foreach ($urls as $url) {
            $response = wp_remote_get($url, array(
                'timeout'   => 10,
                'sslverify' => false,
            ));

            if (is_wp_error($response)) {
                continue;
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            if ((int) $code !== 200 || empty($body)) {
                continue;
            }

            $data = json_decode($body, true);

            if (is_array($data) && !empty($data)) {
                return $data;
            }
        }

        return array();
    }

    private function remove_emoji($string)
    {
        $regex = '/[\x{1F600}-\x{1F64F}' .
            '\x{1F300}-\x{1F5FF}' .
            '\x{1F680}-\x{1F6FF}' .
            '\x{1F1E0}-\x{1F1FF}' .
            '\x{1F700}-\x{1F77F}' .
            '\x{1F780}-\x{1F7FF}' .
            '\x{1F800}-\x{1F8FF}' .
            '\x{1F900}-\x{1F9FF}' .
            '\x{1FA70}-\x{1FAFF}' .
            '\x{2600}-\x{26FF}' .
            '\x{2700}-\x{27BF}' .
            '\x{FE0F}' .
            '\x{200D}]/u';
        return preg_replace($regex, '', $string);
    }
}
