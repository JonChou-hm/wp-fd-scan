<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class for managing settings fields
 */
class Shipo_Settings_Fields {

    /**
     * Read sender lockers saved as a WordPress array or in the legacy JSON format.
     *
     * @return array Lockers indexed by courier and pickup type.
     */
    public static function get_sender_lockers() {
        $lockers = get_option('shipo_sender_locker', array());
        if (is_string($lockers)) {
            $lockers = json_decode($lockers, true);
        }

        return is_array($lockers) ? $lockers : array();
    }

    public static function get_default_fields() {
        $html = '<h4 style="margin-bottom: 0;">' . esc_html__('Default settings', 'shipo') . '</h4>';
        $html .= '<table class="form-table">';
        
        // API Key
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="api_key">' . esc_html__('API Key', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Enter your Shipo API key.', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('API Key', 'shipo') . '</span></legend>';
        $html .= '<input class="input-text regular-input " type="text" name="api_key" id="api_key" value="' . esc_attr(get_option('shipo_api_key')) . '" placeholder="">';
        $html .= '</fieldset></td>';
        $html .= '</tr>';
        
        // If API key is empty, return
        if (get_option('shipo_api_key') == '') {
            return $html . '</table>';
        }
        
        // Test mode selector
        $testMode = get_option('shipo_test_mode') ?? 'no';
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="test_mode">' . esc_html__('Test Mode', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Enable test mode for testing purposes.', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Test Mode', 'shipo') . '</span></legend>';
        $html .= '<select class="select " name="test_mode" id="test_mode" style="">';
        $html .= '<option value="yes" ' . selected($testMode, 'yes', false) . '>' . esc_html__('Yes', 'shipo') . '</option>';
        $html .= '<option value="no" ' . selected($testMode, 'no', false) . '>' . esc_html__('No', 'shipo') . '</option>';
        $html .= '</select>';
        $html .= '</fieldset></td>';
        $html .= '</tr>';
        
        // Automation send AWB selector
        $automationAwb = get_option('shipo_automation_awb') ?? 'no';
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="automation_awb">' . esc_html__('Create AWB automatically', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Create AWB automatically when the order is complete.', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Create AWB automatically', 'shipo') . '</span></legend>';
        $html .= '<select class="select " name="automation_awb" id="automation_awb" style="">';
        $html .= '<option value="yes" ' . selected($automationAwb, 'yes', false) . '>' . esc_html__('Yes', 'shipo') . '</option>';
        $html .= '<option value="no" ' . selected($automationAwb, 'no', false) . '>' . esc_html__('No', 'shipo') . '</option>';
        $html .= '</select>';
        $html .= '</fieldset></td>';
        $html .= '</tr>';
        
        // Select sender method
        $senderMethod = get_option('shipo_sender_method');
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="sender_method">' . esc_html__('Pickup method', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Select how you\'ll give the parcel to the courier', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Sender method', 'shipo') . '</span></legend>';
        $html .= '<select class="select " name="sender_method" id="sender_method" style="">';
        $html .= '<option value="address" ' . selected($senderMethod, 'address', false) . '>' . esc_html__('Address', 'shipo') . '</option>';
        $html .= '<option value="locker" ' . selected($senderMethod, 'locker', false) . '>' . esc_html__('Locker', 'shipo') . '</option>';
        $html .= '<option value="pudo" ' . selected($senderMethod, 'pudo', false) . '>' . esc_html__('Pudo', 'shipo') . '</option>';
        $html .= '</select>';
        $html .= '</fieldset></td>';
        $html .= '</tr>';

        // Order value for free shipping amount threshold
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="free_shipping">' . esc_html__('Order value for free shipping', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Enter the minimum order value for free shipping', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Free shipping amount threshold', 'shipo') . '</span></legend>';
        $html .= '<input class="input-text regular-input " type="text" name="free_shipping" id="free_shipping" value="' . esc_attr(get_option('shipo_free_shipping')) . '" placeholder="">';
        $html .= '</fieldset></td>';
        $html .= '</tr>';
        
        // If sender method is address show address list
        if ($senderMethod == 'address') {
            $html .= '<tr>';
            $html .= '<th scope="row" class="titledesc">';
            $html .= '<label for="sender_address">' . esc_html__('Pickup address', 'shipo');
            $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Choose the pickup address (where the courier collects your parcel)', 'shipo') . '"></span>';
            $html .= '</label></th>';
            $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Sender address', 'shipo') . '</span></legend>';
            $html .= '<select class="select " name="sender_address" id="sender_address" style="">';
            $html .= '<option value="">' . esc_html__('Select address', 'shipo') . '</option>';
            
            $api = new Shipo_API();
            $addressList = $api->request('client/address_list', 'GET');
            
            if (!empty($addressList) && is_array($addressList)) {
                foreach ($addressList as $address) {
                    $prefix = isset($address['alias']) && $address['alias'] != null ? '[' . esc_html($address['alias']) . '] ' : '';
                    $name = isset($address['name']) ? esc_html($address['name']) : '';
                    $addr = isset($address['address']) ? esc_html($address['address']) : '';
                    $id = isset($address['id']) ? esc_attr($address['id']) : '';
                    
                    $selected = selected(get_option('shipo_sender_address'), $id, false);
                    $html .= '<option value="' . $id . '" ' . $selected . '>' . $prefix . $name . ' (' . $addr . ')' . '</option>';
                }
            }
            
            $html .= '</select>';
            $html .= '</fieldset></td>';
            $html .= '</tr>';
        }

        // Rewrite product weight over 30kg
        $rewriteProductWeight = get_option('shipo_rewrite_product_weight') ?? 'no';
        $html .= '<tr>';
        $html .= '<th scope="row" class="titledesc">';
        $html .= '<label for="rewrite_product_weight">' . esc_html__('Rewrite product weight', 'shipo');
        $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('When this option is enabled, any product with a weight greater than 30 kg will automatically have its weight replaced with the default value of 1 kg. The client/user is responsible for enabling and using this setting.', 'shipo') . '"></span>';
        $html .= '</label></th>';
        $html .= '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html__('Rewrite product weight', 'shipo') . '</span></legend>';
        $html .= '<select class="select " name="rewrite_product_weight" id="rewrite_product_weight" style="">';
        $html .= '<option value="no" ' . selected($rewriteProductWeight, 'no', false) . '>' . esc_html__('No', 'shipo') . '</option>';
        $html .= '<option value="yes" ' . selected($rewriteProductWeight, 'yes', false) . '>' . esc_html__('Yes', 'shipo') . '</option>';
        $html .= '</select>';
        $html .= '</fieldset></td>';
        $html .= '</tr>';
        
        $html .= '</table>';
        return $html;
    }


    public static function get_courier_fields() {
        // If API key is empty, return
        if (get_option('shipo_api_key') == '') {
            return '';
        }
        
        $html = '<h4 style="margin-bottom: 0;">' . esc_html__('Courier settings', 'shipo') . '</h4>';
        $html .= '<table class="form-table">';
        
        // Selected couriers to show in checkout page with service selector
        $api = new Shipo_API();
        
        $senderMethod = get_option('shipo_sender_method');
        $courierData = array(
            'sender_address_type' => $senderMethod == 'address' ? null : $senderMethod
        );
        
        $courierList = $api->request('couriers', 'POST', $courierData);
        $html .= '<tr>';
        
        if (!empty($courierList)) {
            $html .= '<th scope="row" class="titledesc">';
            $html .= '<label for="custom_delivery_name">' . esc_html__('Select couriers for checkout', 'shipo');
            $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Select the couriers you want to show in checkout page and select the services you want to show for each one.', 'shipo') . '"></span>';
            $html .= '</label></th>';
            $html .= '<td class="forminp">';
            $html .= '<div class="shipo-couriers-box-container">';
            
            $couriers_selected = get_option('shipo_couriers_show');
            if($couriers_selected != null) {
                $couriers_selected = json_decode($couriers_selected, true);
            }
            
            $couriersServices_selected = get_option('shipo_couriers_show_services');
            if($couriersServices_selected != null) {
                $couriersServices_selected = json_decode($couriersServices_selected, true);
            }
            
            $couriersCustomPrice = get_option('shipo_couriers_custom_price');
            if($couriersCustomPrice != null) {
                $couriersCustomPrice = json_decode($couriersCustomPrice, true);
            }
            
            $couriersCustomPriceType = get_option('shipo_couriers_custom_price_type');
            if($couriersCustomPriceType != null) {
                $couriersCustomPriceType = json_decode($couriersCustomPriceType, true);
            }
            
            $couriersCustomName = get_option('shipo_couriers_custom_name');
            if($couriersCustomName != null) {
                $couriersCustomName = json_decode($couriersCustomName, true);
            }
            
            $senderMethod = get_option('shipo_sender_method');
            $senderLockers = $senderMethod == 'locker' ? self::get_sender_lockers() : array();
            
            foreach ($courierList as $courier) {
                // Skip disabled couriers
                if(isset($courier['enabled']) && $courier['enabled'] == false) {
                    continue;
                }
                
                $courier_slug = isset($courier['slug']) ? sanitize_text_field($courier['slug']) : '';
                $courier_id = isset($courier['id']) ? sanitize_text_field($courier['id']) : '';
                $courier_name = isset($courier['name']) ? sanitize_text_field($courier['name']) : '';
                $courier_logo = isset($courier['logo']) ? esc_url($courier['logo']) : '';
                
                $courier_selected = isset($couriers_selected[$courier_slug]) ? sanitize_text_field($couriers_selected[$courier_slug]) : 'disabled';
                $courierServices_selected = isset($couriersServices_selected[$courier_slug]) ? (array)$couriersServices_selected[$courier_slug] : [];
                
                $html .= '<div class="shipo-couriers-box' . ($courier_selected == 'disabled' ? ' disabled' : '') . '">';
                $html .= '<div class="shipo-couriers-box-img">';
                $html .= '<img src="' . $courier_logo . '" alt="' . esc_attr($courier_name) . '" title="' . esc_attr($courier_name) . '"/>';
                $html .= '</div>';    
                $html .= '<div class="shipo-couriers-box-info">';
                $html .= '<h3>' . esc_html($courier_name) . '</h3>';
                $html .= '<div class="shipo-couriers-box-list">';
                $html .= '<label for="selected_courier">' . esc_html__('Status', 'shipo') . '</label>';
                $html .= '<select class="select shipo-couriers-status" name="couriers_show[' . esc_attr($courier_slug) . ']" style="">';
                $html .= '<option value="disabled" ' . selected($courier_selected, 'disabled', false) . '>' . esc_html__('Disabled', 'shipo') . '</option>';
                $html .= '<option value="enabled" ' . selected($courier_selected, 'enabled', false) . '>' . esc_html__('Enabled', 'shipo') . '</option>';
                $html .= '</select>';
                $html .= '</div>';    
                
                if($senderMethod == 'locker') {
                    $html .= '<div class="shipo-couriers-box-locker' . ($courier_selected == 'disabled' ? ' disabled' : '') . '">';
                    $html .= '<div id="shipo-' . esc_attr($courier_slug) . '_locker-data" class="shipo-locker-data">';
                    
                    $lockerKey = $courier_slug . '_locker';
                    if(isset($senderLockers[$lockerKey]) && is_array($senderLockers[$lockerKey])) {
                        $locker_name = isset($senderLockers[$lockerKey]['name']) ? sanitize_text_field($senderLockers[$lockerKey]['name']) : '';
                        $locker_address = isset($senderLockers[$lockerKey]['address']) ? sanitize_text_field($senderLockers[$lockerKey]['address']) : '';
                        
                        $html .= '<div class="shipo-locker-icon">';
                        $html .= '<span class="dashicons dashicons-location"></span>';
                        $html .= '</div><div class="shipo-locker-info">';
                        $html .= '<span>' . esc_html__('Selected drop-off point:', 'shipo') . '</span>';
                        $html .= '<div class="shipo-locker-name">' . esc_html($locker_name) . '</div>';
                        $html .= '<div class="shipo-locker-address">' . esc_html__('Address:', 'shipo') . ' ' . esc_html($locker_address) . '</div>';
                        $html .= '</div>';

                        // Include saved lockers in the form so selecting one
                        // courier's locker does not discard the others.
                        foreach ($senderLockers[$lockerKey] as $field_key => $field_value) {
                            if (!is_scalar($field_value)) {
                                continue;
                            }
                            $html .= '<input type="hidden" name="sender_locker[' . esc_attr($lockerKey) . '][' . esc_attr($field_key) . ']" value="' . esc_attr($field_value) . '">';
                        }
                    }

                    $coord = [44.9809810000, 26.0196120000];
                    
                    $html .= '</div>';
                    $html .= '<button '
                        . 'class="button alt" '
                        . 'type="button" '
                        . 'data-map-type="locker" '
                        . 'data-map-coord="' . implode(',', $coord) . '" '
                        . 'data-map-slug="' . esc_attr($courier_slug) . '" ' . ($courier_selected == 'disabled' ? 'disabled="disabled"' : '') . '>' . esc_html__('Select locker', 'shipo')
                        . '</button>';
                    $html .= '</div>';
                }
                
                $html .= '<div class="shipo-couriers-box-list">';
                $html .= '<label for="selected_courier_services">' . esc_html__('Delivery options in checkout', 'shipo') . '</label>';
                
                if (isset($courier['services']) && is_array($courier['services'])) {
                    foreach($courier['services'] as $service) {
                        if (isset($service['courier_id'], $service['sender_address_type'], $service['recipient_address_type'], $service['id']) &&
                            $service['courier_id'] == $courier_id && $senderMethod == $service['sender_address_type']) {
                            
                            $service_id = sanitize_text_field($service['id']);
                            $recipient_type = sanitize_text_field($service['recipient_address_type']);
                            $service_type = isset($service['type']) ? sanitize_text_field($service['type']) : '';
                            $service_desc = isset($service['description']) ? sanitize_text_field($service['description']) : '';
                            
                            $checked = in_array($recipient_type, $courierServices_selected) ? 'checked="checked"' : '';
                            
                            $html .= '<div class="shipo-couriers-box-service' . ($courier_selected == 'disabled' ? ' disabled' : '') . '">';
                            $html .= '<label for="' . esc_attr($recipient_type . $service_id) . '">';
                            $html .= '<input type="checkbox" id="' . esc_attr($recipient_type . $service_id) . '" name="couriers_show_services[' . esc_attr($courier_slug) . '][]" value="' . esc_attr($recipient_type) . '" ' . $checked . ' ' . ($courier_selected == 'disabled' ? 'disabled="disabled"' : '') . '/>';
                            $html .= '<span>' . esc_html(ucfirst($recipient_type)) . ($service_type != null ? ' - ' . esc_html($service_type) : '') . '</span>';
                            $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr($service_desc) . '"></span>';
                            $html .= '</label>';
                            
                            $courierCustomPrice = (isset($couriersCustomPrice[$courier_slug][$recipient_type]) ? sanitize_text_field($couriersCustomPrice[$courier_slug][$recipient_type]) : '');
                            $courierCustomPriceType = (isset($couriersCustomPriceType[$courier_slug][$recipient_type]) ? sanitize_text_field($couriersCustomPriceType[$courier_slug][$recipient_type]) : '');
                            $courierCustomName = (isset($couriersCustomName[$courier_slug][$recipient_type]) ? sanitize_text_field($couriersCustomName[$courier_slug][$recipient_type]) : '');
                            
                            $html .= '<div class="shipo-courier-item-details">';
                            $html .= '<div class="shipo-courier-item-price">';
                            $html .= '<label>' . esc_html__('Delivery price', 'shipo') . '</label>';
                            $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Set a custom price for this service and price calculation type. If left empty, the default price will be used.', 'shipo') . '"></span>';
                            $html .= '<div class="shipo-courier-item-wrapper">';
                            $html .= '<input type="number" name="couriers_custom_price[' . esc_attr($courier_slug) . '][' . esc_attr($recipient_type) . ']" value="' . esc_attr($courierCustomPrice) . '" step="0.01" ' . ($courier_selected == 'disabled' ? 'disabled="disabled"' : '') . ' />';
                            $html .= '<select name="couriers_custom_price_type[' . esc_attr($courier_slug) . '][' . esc_attr($recipient_type) . ']" ' . ($courier_selected == 'disabled' ? 'disabled="disabled"' : '') . '>';
                            $html .= '<option value="">' . esc_html__('Default Shipo price', 'shipo') . '</option>';
                            $html .= '<option value="flat" ' . selected($courierCustomPriceType, 'flat', false) . '>' . esc_html__('Add fixed markup to Shipo price', 'shipo') . '</option>';
                            $html .= '<option value="fixed" ' . selected($courierCustomPriceType, 'fixed', false) . '>' . esc_html__('Set your custom price', 'shipo') . '</option>';
                            $html .= '<option value="percentage" ' . selected($courierCustomPriceType, 'percentage', false) . '>' . esc_html__('Add % markup to Shipo price', 'shipo') . '</option>';
                            $html .= '</select>';
                            $html .= '</div>';
                            $html .= '</div>';
                            $html .= '<div class="shipo-courier-item-name">';
                            $html .= '<label>' . esc_html__('Delivery name', 'shipo') . '</label>';
                            $html .= '<span class="woocommerce-help-tip" tabindex="0" data-tip="' . esc_attr__('Set a custom name for this service. Leave empty to use the default name.', 'shipo') . '"></span>';
                            $html .= '<div class="shipo-courier-item-wrapper">';
                            $html .= '<input type="text" name="couriers_custom_name[' . esc_attr($courier_slug) . '][' . esc_attr($recipient_type) . ']" value="' . esc_attr($courierCustomName) . '" maxlength="255" ' . ($courier_selected == 'disabled' ? 'disabled="disabled"' : '') . '/>';
                            $html .= '</div>';
                            $html .= '</div>';
                            $html .= '</div>';
                            $html .= '</div>';
                        }
                    }
                }
                
                $html .= '</div>';
                $html .= '</div>';    
                $html .= '</div>';    
            }
            
            $html .= '</div>';
            $html .= '</td>';
        }
        else {
            $html .= '<th scope="row" class="titledesc">';
            $html .= '<label for="custom_delivery_name">' . esc_html__('Select couriers to show', 'shipo');
            $html .= '</label></th>';
            $html .= '<td class="forminp">';
            $html .= esc_html__('No couriers found', 'shipo');
            $html .= '</td>';
        }
        
        $html .= '</tr>';
        $html .= '</table>';
        
        // Register a handle for our script
        wp_register_script(
            'shipo-courier-settings',      // Handle
            false,                         // Src (false means inline script)
            array(),                       // Dependencies 
            '1.0.0',                       // Version number
            false                           // Load in footer
        );
        
        // Add inline script to our handle
        $inline_script = 'document.addEventListener("DOMContentLoaded", function(){
            document.querySelectorAll(".shipo-couriers-status").forEach(function(el){
                el.addEventListener("change", function(){
                    document.querySelector(".woocommerce-save-button").click();
                });
            });
        });';
        
        // Enqueue the script with inline code
        wp_add_inline_script('shipo-courier-settings', $inline_script);
        wp_enqueue_script('shipo-courier-settings');
        
        return $html;
    }

    public static function get_client_info() {
        $html = '<div class="shipo-notice">';
        
        if (get_option('shipo_api_key') == '') {
            $html .= '<p>' . esc_html__('Please set the API key provided by Shipo.', 'shipo') . ' <a href="' . esc_url('https://shipo.ro/docs/api') . '" target="_blank">' . esc_html__('Read more', 'shipo') . '</a></p>';
            return $html . '</div>';
        }
        
        $api = new Shipo_API();
        $client_info = $api->request('client', 'GET');
        $html .= '<h3>' . esc_html__('Client information', 'shipo') . '</h3>';
        
        if (empty($client_info)) {
            $html .= '<p>' . esc_html__('No client information is available.', 'shipo') . '</p>';
        } else {
            if(isset($client_info['billing_type']) && $client_info['billing_type'] != 'postpaid') {
                $html .= '<p class="shipo-notice-error">*** ' . esc_html__('You cannot use this plugin because your billing type is not "postpaid". Please contact your Shipo representative. ***', 'shipo') . '</p>';
            }
            
            $name = isset($client_info['name']) ? esc_html($client_info['name']) : '';
            $email = isset($client_info['email']) ? esc_html($client_info['email']) : '';
            $status = isset($client_info['status']) ? esc_html($client_info['status']) : '';
            
            $html .= '<p>' . esc_html__('Name', 'shipo') . ': <strong>' . $name . '</strong><br>';
            $html .= esc_html__('Email', 'shipo') . ': ' . $email . '<br>';
            $html .= esc_html__('Status', 'shipo') . ': ' . $status . '</p>';
            
            $html .= '<p>' . esc_html__('View more informations on', 'shipo') . ' <a href="' . esc_url('https://shipo.ro/') . '" target="_blank">shipo.ro</a>.</p>';
        }
        
        $html .= '</div>';
        return $html;
    }

    public static function get_percentage_fields() {
        $api = new Shipo_API();
        $courierList = $api->request('couriers', 'GET');

        $html = '';
        if (!empty($courierList)) {
            foreach ($courierList as $courier) {
                $html .= '<tr>
                    <td>' . $courier['name'] . '</td>
                    <td><input type="number" name="shipo_pricing_percentage[' . $courier['slug'] . ']" value="' . get_option('shipo_pricing_percentage_' . $courier['slug']) . '" step="0.01" /></td>
                </tr>';
            }
        }

        return $html;
    }

    /**
     * Build the location label required for locker-origin rate requests.
     *
     * The map payload has used both city/locality and county/state naming,
     * depending on the courier. Accept either shape and use the first saved
     * locker, as all sender lockers are expected to belong to the merchant's
     * pickup locality.
     *
     * @param array $lockers Saved sender lockers, indexed by courier.
     * @return string
     */
    private static function get_sender_locker_location($lockers) {
        foreach ($lockers as $locker) {
            if (!is_array($locker)) {
                continue;
            }

            $location_data = isset($locker['details']) && is_array($locker['details'])
                ? array_merge($locker['details'], $locker)
                : $locker;

            $city = '';
            foreach (array('locality', 'city') as $city_key) {
                if (!empty($location_data[$city_key])) {
                    $city = sanitize_text_field($location_data[$city_key]);
                    break;
                }
            }

            if ('' === $city) {
                continue;
            }

            $county = '';
            foreach (array('county', 'state') as $county_key) {
                if (!empty($location_data[$county_key])) {
                    $county = sanitize_text_field($location_data[$county_key]);
                    break;
                }
            }

            return '' !== $county ? $city . ', ' . $county : $city;
        }

        return '';
    }

    public static function update_field($name) {
        // Unslash and verify the nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'woocommerce-settings')) {
            wp_die(esc_html__('Security check failed. Please try again.', 'shipo'));
        }
        
        $defaultValues = [
            'sender_method' => 'address',
            'test_mode' => 'no',
        ];
        
        if(isset($_POST[$name])) {
            // Safe way to handle the input data
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- The value is unslashed here and each scalar is sanitized below.
            $raw_value = wp_unslash($_POST[$name]);

            if ('sender_locker' === $name) {
                if (!is_array($raw_value)) {
                    return;
                }

                $lockers = self::get_sender_lockers();
                foreach ($raw_value as $locker_key => $locker_fields) {
                    if (!is_array($locker_fields)) {
                        continue;
                    }

                    $locker = array();
                    foreach ($locker_fields as $field_key => $field_value) {
                        if (is_scalar($field_value)) {
                            $locker[sanitize_key($field_key)] = sanitize_text_field($field_value);
                        }
                    }

                    if (!empty($locker['system_id'])) {
                        $lockers[sanitize_key($locker_key)] = $locker;
                    }
                }

                update_option('shipo_sender_locker', $lockers);
                if ('locker' === get_option('shipo_sender_method')) {
                    $sender_location = self::get_sender_locker_location($lockers);
                    if ('' !== $sender_location) {
                        update_option('shipo_sender_address', $sender_location);
                    }
                }
                return;
            }

            if(is_array($raw_value)) {
                // For array values, we need to sanitize each element
                $dataToSave = [];
                
                // Get a sanitized copy of the input for processing
                // This ensures we're not directly using $_POST[$name] without sanitization
                $unslashed_array = $raw_value;
                
                foreach($unslashed_array as $key => $value) {
                    $sanitized_key = sanitize_text_field($key);
                    
                    if(is_array($value)) {
                        $dataToSave[$sanitized_key] = array_map('sanitize_text_field', $value);
                    } else {
                        $dataToSave[$sanitized_key] = sanitize_text_field($value);
                    }
                }
                $value = json_encode($dataToSave);
                
                // Special handling for api_key if it's an array (unlikely but being thorough)
                if($name == 'api_key') {
                    $sanitized_value = isset($dataToSave['api_key']) ? $dataToSave['api_key'] : '';
                    if($sanitized_value != get_option('shipo_api_key')) {
                        update_option('shipo_access_token', '', false);
                        update_option('shipo_token_expiry', '', false);
                    }
                }
            } else {
                // For scalar values
                $value = sanitize_text_field($raw_value);
                
                // Handle api_key check
                if($name == 'api_key' && $value != get_option('shipo_api_key')) {
                    update_option('shipo_access_token', '', false);
                    update_option('shipo_token_expiry', '', false);
                }
            }
            
            // Save the sanitized value
            update_option('shipo_' . sanitize_text_field($name), $value);

        }
        elseif(isset($defaultValues[$name])) {
            update_option('shipo_' . sanitize_text_field($name), $defaultValues[$name]);
        }
    }
}
