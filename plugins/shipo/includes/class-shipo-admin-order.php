<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Gestionează afișarea informațiilor despre comandă în panoul de administrare
 */
class Shipo_Admin_Order {
    /**
     * Constructor
     */
    public function __construct() {

        // For traditional WooCommerce (post_type=shop_order)
        add_filter('manage_edit-shop_order_columns', array($this, 'add_awb_tracking_column'), 10, 1);
        // For newer HPOS (wc-orders)
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_awb_tracking_column'), 10, 1);

        // For traditional WooCommerce (post_type=shop_order)
        add_filter('manage_edit-shop_order_columns', array($this, 'add_awb_info_column'), 10, 1);

        // For newer HPOS (wc-orders)
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_awb_info_column'), 10, 1);
        
        add_action('woocommerce_admin_order_data_after_shipping_address', array($this, 'display_shipping_info'), 10, 1);

        // Blocks adds its sector field to the order editor automatically.
        // Classic checkout stores the same sector in Shipo order meta, so
        // expose it in the billing and shipping columns as well.
        add_filter('woocommerce_admin_billing_fields', array($this, 'add_classic_billing_sector_field'), 20, 3);
        add_filter('woocommerce_admin_shipping_fields', array($this, 'add_classic_shipping_sector_field'), 20, 3);

        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'display_wc_order_list_custom_column_content'), 20, 2 );
        
        // For traditional WooCommerce (post_type=shop_order)
        add_action('manage_shop_order_posts_custom_column', array($this, 'add_awb_tracking_column_content'), 10, 2);
        // For newer HPOS (wc-orders)
        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'add_awb_tracking_column_content'), 10, 2);

        // For traditional WooCommerce (post_type=shop_order)
        add_action('manage_shop_order_posts_custom_column', array($this, 'add_awb_info_column_content'), 10, 2);
        // For newer HPOS (wc-orders)
        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'add_awb_info_column_content'), 10, 2);

        add_action('woocommerce_order_status_changed', array($this, 'check_order_status'), 10, 4);
    }

    /**
     * @param array          $fields  Admin billing fields.
     * @param WC_Order|false $order   Order being displayed.
     * @param string         $context View or edit context.
     * @return array
     */
    public function add_classic_billing_sector_field($fields, $order = false, $context = 'edit') {
        return $this->add_classic_sector_field($fields, $order, $context, 'billing');
    }

    /**
     * @param array          $fields  Admin shipping fields.
     * @param WC_Order|false $order   Order being displayed.
     * @param string         $context View or edit context.
     * @return array
     */
    public function add_classic_shipping_sector_field($fields, $order = false, $context = 'edit') {
        return $this->add_classic_sector_field($fields, $order, $context, 'shipping');
    }

    /**
     * Show the saved classic sector in the same admin position as the Blocks field.
     *
     * @param array          $fields  Admin address fields.
     * @param WC_Order|false $order   Order being displayed.
     * @param string         $context View or edit context.
     * @param string         $scope   Billing or shipping.
     * @return array
     */
    private function add_classic_sector_field($fields, $order, $context, $scope) {
        if (!is_a($order, 'WC_Order') || 'store-api' === $order->get_created_via() || isset($fields['shipo_city_sector'])) {
            return $fields;
        }

        $city = 'billing' === $scope ? $order->get_billing_city() : $order->get_shipping_city();
        if (false === strpos(strtolower(remove_accents((string) $city)), 'bucuresti')) {
            return $fields;
        }

        $sector = (string) $order->get_meta('_' . $scope . '_shipo_city_sector');
        if ('view' === $context && !in_array($sector, array('1', '2', '3', '4', '5', '6'), true)) {
            return $fields;
        }

        $sector_field = array(
            'label'         => __('Sector', 'shipo'),
            'id'            => '_' . $scope . '_shipo_city_sector',
            'value'         => 'view' === $context && '' !== $sector
                ? sprintf(
                    /* translators: %d: Bucharest sector number. */
                    __('Sector %d', 'shipo'),
                    (int) $sector
                )
                : $sector,
            'type'          => 'select',
            'show'          => true,
            'wrapper_class' => 'form-field-wide',
            'options'       => array(
                '' => __('Selectează un sector', 'shipo'),
                '1' => __('Sector 1', 'shipo'),
                '2' => __('Sector 2', 'shipo'),
                '3' => __('Sector 3', 'shipo'),
                '4' => __('Sector 4', 'shipo'),
                '5' => __('Sector 5', 'shipo'),
                '6' => __('Sector 6', 'shipo'),
            ),
        );

        $state_position = array_search('state', array_keys($fields), true);
        if (false === $state_position) {
            $fields['shipo_city_sector'] = $sector_field;
        } else {
            $fields = array_slice($fields, 0, $state_position + 1, true)
                + array('shipo_city_sector' => $sector_field)
                + array_slice($fields, $state_position + 1, null, true);
        }

        return $fields;
    }
    
    /**
     * Adaugă casetă meta pe pagina comenzii
     */
    public function add_meta_boxes() {
        add_meta_box(
            'shipo_shipping_details',
            esc_html__('Shipo Shipping Details', 'shipo'),
            array($this, 'render_meta_box'),
            'shop_order',
            'side',
            'default'
        );
    }
    
    /**
     * Randează conținutul casetei meta
     */
    public function render_meta_box($post) {
        // Obține obiectul comenzii
        $order = wc_get_order($post->ID);
        if (!$order) return;
        
        // Recuperează meta-datele Shipo
        $city = $order->get_meta('_shipo_city');
        $street = $order->get_meta('_shipo_street');
        $coord = $order->get_meta('_shipo_coord');
        $shipping_method = $order->get_shipping_method();
        $shipping_meta = $this->get_shipping_method_meta($order);
        
        // Afișează informațiile
        echo '<div class="shipo-shipping-details">';
        
        echo '<h4>' . esc_html__('Delivery Address', 'shipo') . '</h4>';
        echo '<p><strong>' . esc_html__('City:', 'shipo') . '</strong> ' . esc_html($city) . '</p>';
        echo '<p><strong>' . esc_html__('Street:', 'shipo') . '</strong> ' . esc_html($street) . '</p>';
        
        if (!empty($coord)) {
            echo '<p><strong>' . esc_html__('Coordinates:', 'shipo') . '</strong><br>';
            echo '<a href="https://maps.google.com/?q=' . esc_attr($coord) . '" target="_blank" class="button">';
            echo esc_html__('View on Map', 'shipo') . '</a></p>';
        }
        
        echo '<h4>' . esc_html__('Shipo Delivery Options', 'shipo') . '</h4>';
        echo '<p><strong>' . esc_html__('Method:', 'shipo') . '</strong> ' . esc_html($shipping_method) . '</p>';
        
        if (!empty($shipping_meta)) {
            foreach ($shipping_meta as $key => $value) {
                echo '<p><strong>' . esc_html(ucfirst(str_replace('_', ' ', $key))) . ':</strong> ' . esc_html($value) . '</p>';
            }
        }
        
        echo '</div>';
    }
    
    /**
     * Show shipping info in order page
     */
    public function display_shipping_info($order) {

        // Verify if the order uses Shipo
        $shipping_methods = $order->get_shipping_methods();
        $shipping_method = null;
        $uses_shipo = false;
        
        foreach ($shipping_methods as $shipping_method) {
            if ($shipping_method->get_method_id() === 'shipo') {
                $uses_shipo = true;
                break;
            }
        }

        if (!$uses_shipo) return;
        
        $shipoAWB = $order->get_meta('_shipping_shipo_awb');
        $orderParcels = new Shipo_Order($order->get_id());
        $orderShippingMeta = $orderParcels->get_shipping_meta();

        echo '<div class="shipo_info_awb">';

        if(!empty($orderShippingMeta['meta_data'])) {
            if($shipoAWB == null) {

                $shipo_response = json_decode($order->get_meta('_shipo_awb_response'), true);
                echo '<button type="button" class="button button-primary" data-generate-awb="' . esc_html($order->get_id()) . '">' . esc_html__('Generate AWB', 'shipo') . '</button>';

                if(isset($shipo_response['message']) && !empty($shipo_response['message'])) {   
                    echo '<h4><b>' . esc_html($shipo_response['message']) . ':</b></h4>';
                    echo '<p>';                
                    
                    if(isset($shipo_response['errors']) && !empty($shipo_response['errors'])) {
                        foreach($shipo_response['errors'] as $error) {
                            if(!isset($error['field'])) continue;
                            echo '- ' . esc_html($error['message']) . ' (' . esc_html($error['field']) . ')<br/>';
                        }
                    }
                    
                    echo '</p>';
                }

                echo '<p><a href="#" class="shipo_report_awb">Report a problem</a></p>';

                echo '<div class="shipo_report_awb_form" style="display: none;">';
                echo '<h4>' . esc_html__('Report a problem', 'shipo') . '</h4>';
                echo '<p><label for="shipo_report_awb_message">' . esc_html__('Message:', 'shipo') . '</label><br/>';
                echo '<textarea id="shipo_report_awb_message" name="shipo_report_awb_message" style="widtH: 100%;"></textarea></p>';
                echo '<button type="button" class="button button-primary" data-report-awb="' . esc_html($order->get_id()) . '">' . esc_html__('Send', 'shipo') . '</button>';
                echo '</div>';
            }
            else {
                $tracking_url_awb = SHIPO_TEST_MODE ? 'https://pt.shipo.ro' : 'https://shipo.ro';
                echo '<p>AWB: <a href="' . esc_html($tracking_url_awb) . '/tracking?awb_track=' . esc_html($shipoAWB) . '" target="_blank"><b>' . esc_html($shipoAWB) . '</b></a> - ';

                $api = new Shipo_API();
                $tracking_data = $api->request('tracking', 'GET', array('awb' => $shipoAWB));

                if(!empty($tracking_data)) {
                    echo ($tracking_data['success'] == true) ? esc_html($tracking_data['data']['statusName']) : esc_html($tracking_data['message']);
                }
                echo '</p>';

                echo '<p><a href="' . esc_html($order->get_meta('_shipping_shipo_awb_label_a6')) . '/0" target="_blank" data-print-awb="' . esc_html($order->get_id()) . '"><span class="dashicons dashicons-printer" title="' . esc_attr__('Print', 'shipo') . '" alt="' . esc_attr__('Print', 'shipo') . '"></span></a> <a href="' . esc_html($order->get_meta('_shipping_shipo_awb_label_a6')) . '" target="_blank" data-download-awb="' . esc_html($order->get_id()) . '"><span class="dashicons dashicons-download" title="' . esc_attr__('Download', 'shipo') . '" alt="' . esc_attr__('Download', 'shipo') . '"></span></a></p>';
            }
        }
        else {
            echo '<p>' . esc_html__('No rate information available', 'shipo') . '</p>';
        }

        echo '</div>';
    }

    
    /**
     * Populează coloana cu informații
     */
    public function populate_order_column($column, $post_id) {
        if ('shipo_shipping' === $column) {
            $order = wc_get_order($post_id);
            
            // Verifică dacă comanda folosește Shipo
            $shipping_methods = $order->get_shipping_methods();
            $uses_shipo = false;
            
            foreach ($shipping_methods as $shipping_method) {
                if ($shipping_method->get_method_id() === 'shipo') {
                    $uses_shipo = true;
                    break;
                }
            }
            
            if ($uses_shipo) {
                $city = $order->get_meta('_shipo_city');
                echo '<strong>' . esc_html($city) . '</strong><br>';
                
                $courier = '';
                $shipping_meta = $this->get_shipping_method_meta($order);
                if (!empty($shipping_meta['courier_slug'])) {
                    $courier = $shipping_meta['courier_slug'];
                    echo '<span class="shipo-courier-' . esc_attr($courier) . '">' . esc_html(ucfirst($courier)) . '</span>';
                }
            } else {
                echo '—';
            }
        }
    }
    
    /**
     * Obține meta-datele metodei de transport
     */
    private function get_shipping_method_meta($order) {
        $meta = array();
        $shipping_methods = $order->get_shipping_methods();
        
        foreach ($shipping_methods as $shipping_method) {
            if ($shipping_method->get_method_id() === 'shipo') {
                // Obține meta-datele metodei de transport
                $method_meta = $shipping_method->get_meta_data();
                
                if (!empty($method_meta)) {
                    foreach ($method_meta as $key => $value) {
                        $meta[$key] = $value;
                    }
                }
                
                break;
            }
        }
        
        return $meta;
    }

    /**
     * Set AWB to Ship To orders column
     * @param mixed $column
     * @param mixed $order
     * @return void
     */
    function display_wc_order_list_custom_column_content( $column, $order ) {
    
        if ( $column == 'shipping_address' ) {
            $awb = $order->get_meta('_shipping_shipo_awb');
            
            echo '<span class="description">';
            
            if($awb != null) {
                $shipo_recipient_data = $order->get_meta('_shipo_awb_request');
                $shipo_recipient_data = json_decode($shipo_recipient_data, true);

                echo esc_html__('Recipient:', 'shipo') . ' ' . esc_html($shipo_recipient_data['recipient_name']) . ' - ' . esc_html__('Phone:', 'shipo') . ' ' . esc_html($shipo_recipient_data['recipient_phone']);
            }
            else {
                echo esc_html__('-- No AWB --', 'shipo');
            }

            echo '</span>';
        }
    }

    
    /**
     * Set AWB to Ship To orders column
     * @param mixed $columns
     * @return array
     */
    public function add_awb_tracking_column($columns) {
        $new_columns = array();
        
        // Inserează coloana după coloana de adresă de livrare
        foreach ($columns as $column_name => $column_info) {
            $new_columns[$column_name] = $column_info;
            
            if ('shipping_address' == $column_name) {
                $new_columns['shipo_tracking'] = esc_html__('AWB Status', 'shipo');
            }
        }
        
        return $new_columns;
    }

    /**
     * Show AWB tracking data
     * @param mixed $column
     * @param mixed $order
     * @return void|false
     */
    function add_awb_tracking_column_content( $column, $order ) {
        if ( $column == 'shipo_tracking' ) {
            if (!is_object($order)) {
                $order = wc_get_order($order);
            }
            
            $awb = $order->get_meta('_shipping_shipo_awb');

            if(empty($awb)) return false;

            $api = new Shipo_API();
            $tracking_data = $api->request('tracking', 'GET', array('awb' => $awb));

            if(empty($tracking_data)) return false;
        
            if($tracking_data['success'] == true) {
                echo esc_html($tracking_data['data']['statusName']);
            }
            else {
                echo esc_html($tracking_data['message']);
            }
        }
    }

    /**
     * Set AWB info to Ship To orders column
     * @param mixed $columns
     * @return array
     */
    public function add_awb_info_column($columns) {
        $new_columns = array();
        
        // Inserează coloana după coloana de adresă de livrare
        foreach ($columns as $column_name => $column_info) {
            $new_columns[$column_name] = $column_info;
            
            if ('shipping_address' === $column_name) {
                $new_columns['shipo_awb'] = esc_html__('AWB Info', 'shipo');
            }
        }
        
        return $new_columns;
    }

    /**
     * Show AWB info data
     * @param mixed $column
     * @param mixed $order
     * @return void|false
     */
    function add_awb_info_column_content( $column, $order ) {
        if ( $column == 'shipo_awb' ) {
            if (!is_object($order)) {
                $order = wc_get_order($order);
            }

            $awb = $order->get_meta('_shipping_shipo_awb');
            
            echo '<div class="shipo_print_download_awb">';
            
            if($awb != null) {
                $tracking_url_awb = SHIPO_TEST_MODE ? 'https://pt.shipo.ro' : 'https://shipo.ro';
                $printed_awb = $order->get_meta('_shipping_shipo_awb_printed') ?? false;
                $downloaded_awb = $order->get_meta('_shipping_shipo_awb_downloaded') ?? false;
                
                echo '<a href="' . esc_html($tracking_url_awb) . '/tracking?awb_track=' . esc_html($awb) . '" target="_blank">' . esc_html($awb) . '</a><br>'; 
                echo '<a href="' . esc_html($order->get_meta('_shipping_shipo_awb_label_a6')) . '/0" target="_blank" data-print-awb="' . esc_html($order->get_id()) . '" ' . ($printed_awb ? 'style="color: #00a32a"' : '') . '><span class="dashicons dashicons-printer" title="' . esc_attr__('Print', 'shipo') . '" alt="' . esc_attr__('Print', 'shipo') . '"></span> ' . ($printed_awb ? esc_html__('Printed', 'shipo') . ' <span class="dashicons dashicons-yes" title="' . esc_attr__('Printed', 'shipo') . '" alt="' . esc_attr__('Printed', 'shipo') . '"></span>' : esc_html__('Print', 'shipo')) . '</a><br>';
                echo '<a href="' . esc_html($order->get_meta('_shipping_shipo_awb_label_a6')) . '" target="_blank" data-download-awb="' . esc_html($order->get_id()) . '" ' . ($downloaded_awb ? 'style="color: #00a32a"' : '') . '><span class="dashicons dashicons-download" title="' . esc_attr__('Download', 'shipo') . '" alt="' . esc_attr__('Download', 'shipo') . '"></span> ' . ($downloaded_awb ? esc_html__('Downloaded', 'shipo') . ' <span class="dashicons dashicons-yes" title="' . esc_attr__('Downloaded', 'shipo') . '" alt="' . esc_attr__('Downloaded', 'shipo') . '"></span>' : esc_html__('Download', 'shipo')) . '</a>';
            }
            else {
                echo esc_html__('-- No AWB --', 'shipo');
            }

            echo '</div>';
        }
    }

    function check_order_status($order_id, $old_status, $new_status) {     
         
        if (in_array($new_status, array('cancelled', 'trash'))) {
            
            $order = wc_get_order($order_id);  
            $awb = $order->get_meta('_shipping_shipo_awb');
            if(empty($awb)) return false;

            $api = new Shipo_API();
            $cancel_awb = $api->request('shipment/cancel/' . $awb, 'GET');

            $order->update_meta_data('_shipo_awb_response', json_encode($cancel_awb));
            $order->save();
        }
    }
}
