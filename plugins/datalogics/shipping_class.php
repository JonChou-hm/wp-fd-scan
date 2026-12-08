<?php


if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/*
 * Check if WooCommerce is active
 */
if (in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {

    function datalogics_enque_map()
    {

        if ( is_checkout() ) {



            $datalogics_view_option = get_option('datalogics_view_option','');

            if ($datalogics_view_option < 2) {

                $datalogics_google_key = get_option('datalogics_google_key', '');

                if ($datalogics_google_key!='') {            
                
                    wp_enqueue_script(
                        'datalogics-shipping2',
                        'https://maps.googleapis.com/maps/api/js?v=3.exp&amp;sensor=false&amp;key=' . $datalogics_google_key . '&amp;libraries=places&amp;callback=Function.prototype',
                        array(),
                        datalogics_version,
                        true // This ensures the script is loaded in the footer
                    );

                    // Enqueue the Leaflet JS file
                    wp_enqueue_script('leaflet', plugins_url('/js/leaflet.js', __FILE__), array(), datalogics_version, true);

                    // Enqueue the Leaflet MarkerCluster JS file
                    wp_enqueue_script('leaflet-markercluster', plugins_url('/js/leaflet.markercluster-src.js', __FILE__), array(), datalogics_version, true);

                    // Enqueue the Leaflet CSS file
                    wp_enqueue_style('leaflet', plugin_dir_url(__FILE__) . '/css/leaflet.css', array(), datalogics_version);

                    // Enqueue MarkerCluster CSS files
                    wp_enqueue_style('leaflet-markercluster-css', plugins_url('/css/MarkerCluster.css', __FILE__), array(), datalogics_version);
                    wp_enqueue_style('leaflet-markercluster-css-def', plugins_url('/css/MarkerCluster.Default.css', __FILE__), array(), datalogics_version);

                
                } else {

                    update_option('datalogics_view_option','2');

                    // Optional: Add admin notice if key is missing
                    if (is_admin()) {
                        add_action('admin_notices', function() {
                            ?>
                            <div class="notice notice-warning is-dismissible">
                                <p><?php esc_html_e('Please configure your Google Maps API key in the Datalogics settings to enable address autocomplete.', 'datalogics'); ?></p>
                            </div>
                            <?php
                        });
                    }
                }                            

            }

            wp_enqueue_script('jquery');
            wp_enqueue_script('jquery-ui-autocomplete');

            wp_enqueue_style(
                'jquery-ui-autocomplete-style',
                plugin_dir_url(__FILE__) . 'css/jquery-ui.css',
                array(),
                datalogics_version
            );

            $cities = datalogics_get_cities_and_streets_data(false,true);


            wp_enqueue_script(
                'datalogics-shipping', 
                plugin_dir_url(__FILE__) . 'js/datalogics_shipping.js',
                array(),
                datalogics_version,
                true // Load in the footer
            );

            $nonce = wp_create_nonce('datalogics_nonce');
            
            // Localizing the script to pass data to the front-end
            wp_localize_script('datalogics-shipping', 'datalogics_object_data', 
                array(                    
                    'ajax_url' => admin_url( 'admin-ajax.php'),
                    'datalogics_view_option' => $datalogics_view_option,
                    'datalogics_cities_auto' => get_option('datalogics_cities_auto', ''),
                    'datalogics_auto_address' => get_option('datalogics_auto_address', ''),
                    'datalogics_cities_auto_validation' => get_option('datalogics_cities_auto_validation', ''),
                    'datalogics_ncode_auto' => get_option('datalogics_ncode_auto', ''),
                    'cities' => $cities,
                    'nonce'=>$nonce
                )
            );


            $ncode_list = datalogics_get_shipping_locations();

            if ($ncode_list==''){
                $ncode_list = [];
            }

            $datalogics_ncode_list = [];

            foreach($ncode_list  as $platform_id=>$list) {

                foreach($list as $key=>$value) {
                    $datalogics_ncode_list[] = $key;
                }

            }
            wp_localize_script('datalogics-shipping', 'datalogics_ncode_list', $datalogics_ncode_list);

            wp_enqueue_style('datalogics-shipping', plugin_dir_url(__FILE__).'css/style.css',array(),datalogics_version);


        }

    }

    add_action('wp_enqueue_scripts', 'datalogics_enque_map');

    add_action('woocommerce_shipping_init', 'datalogics_pickup_shipping_method');

    function datalogics_pickup_shipping_method()
    {
        if (!class_exists('Datalogics_WC_door2door_Shipping_Method')) {
            class Datalogics_WC_door2door_Shipping_Method extends WC_Shipping_Method
            {

                public function __construct($instance_id = 0)
                {
                    $this->instance_id = absint($instance_id);
                    $this->id = 'datalogics_door2door';//this is the id of our shipping method
                    $this->method_title = esc_html__('Datalogics Door2Door Shipping', 'datalogics');
                    $this->method_description = esc_html__('Datalogics Door2Door', 'datalogics');
                    //add to shipping zones list
                    $this->supports = array(
                        'shipping-zones',
                        //'settings', //use this for separate settings page
                        'instance-settings',
                        'instance-settings-modal',
                    );
                    //make it always enabled

                    $this->title = esc_html__('Datalogics Door2Door Shipping', 'datalogics');
                    $this->enabled = 'yes';

                    $this->init();

                }

                function init()
                {
                    // Load the settings API
                    $this->init_form_fields();
                    $this->init_settings();

                    $this->tax_status  = $this->get_option( 'tax_status' );
                    $this->type        = $this->get_option( 'type', 'class' );

                    // Save settings in admin if you have any defined
                    add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
                }

                //Fields for the settings page
                function init_form_fields()
                {

                    //fileds for the modal form from the Zones window
                    $this->instance_form_fields = array(

                        'title' => array(
                            'title' => __('Title', 'datalogics'),
                            'type' => 'text',
                            'description' => __('Title to be display on site', 'datalogics'),
                            'default' => __('Datalogics Door2Door', 'datalogics')
                        ),
                        'cost' => array(
                            'title' => __('Shipping Cost', 'datalogics'),
                            'type' => 'number',
                            'default' => 0
                        ),
                        'free' => array(
                            'title' => __('Free Shipping from', 'datalogics'),
                            'type' => 'number',
                            'default' => ''
                        ),
                        'max_weight' => array(
                            'title'       => __( 'Max Weight', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Above this Weight value this shipping method wont be available.', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),
                        'weight_enabled' => array(
                            'title'       => __( 'Weight Calculation Enable/Disable', 'datalogics'),
                            'type'        => 'checkbox',
                            'label'       => __( 'Enable Custom Weight-Based Shipping', 'datalogics'),
                            'default'     => 'no',
                        ),                        
                        'weight_threshold' => array(
                            'title'       => __( 'Weight Threshold (kg)', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Weight threshold for additional charges (e.g., 20.5 kg).', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),
                        'additional_price' => array(
                            'title'       => __( 'Additional Price Per Threshold', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Additional price for every threshold increment.', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),
                        
                    );


                    $shipping_classes = WC()->shipping()->get_shipping_classes();

                    if ( ! empty( $shipping_classes ) ) {

                        $cost_desc = __( 'Enter a cost (excl. tax) or sum, e.g. <code>10.00 * [qty]</code>.', 'datalogics') . '<br/><br/>' . __( 'Use <code>[qty]</code> for the number of items, <br/><code>[cost]</code> for the total cost of items, and <code>[fee percent="10" min_fee="20" max_fee=""]</code> for percentage based fees.', 'datalogics');


                        $this->instance_form_fields['class_costs'] = array(
                            'title'       => __( 'Shipping class costs', 'datalogics'),
                            'type'        => 'title',
                            'default'     => '',
                            /* translators: %s: URL for link. */
                            'description' => sprintf( __( 'These costs can optionally be added based on the <a href="%s">product shipping class</a>.', 'datalogics'), admin_url( 'admin.php?page=wc-settings&tab=shipping&section=classes' ) ),
                        );
                        foreach ( $shipping_classes as $shipping_class ) {
                            if ( ! isset( $shipping_class->term_id ) ) {
                                continue;
                            }

                            $this->instance_form_fields[ 'class_cost_' . $shipping_class->term_id ] = array(
                                /* translators: %s: shipping class name */
                                'title'             => sprintf( __( '"%s" shipping class cost', 'datalogics'), esc_html( $shipping_class->name ) ),
                                'type'              => 'text',
                                'placeholder'       => __( 'N/A', 'datalogics'),
                                'description'       => $cost_desc,
                                'default'           => $this->get_option( 'class_cost_' . $shipping_class->slug ), // Before 2.5.0, we used slug here which caused issues with long setting names.
                                'desc_tip'          => true,
                                'sanitize_callback' => array( $this, 'sanitize_cost' ),
                            );
                        }

                        $this->instance_form_fields['no_class_cost'] = array(
                            'title'             => __( 'No shipping class cost', 'datalogics'),
                            'type'              => 'text',
                            'placeholder'       => __( 'N/A', 'datalogics'),
                            'description'       => $cost_desc,
                            'default'           => '',
                            'desc_tip'          => true,
                            'sanitize_callback' => array( $this, 'sanitize_cost' ),
                        );

                        $this->instance_form_fields['type'] = array(
                            'title'   => __( 'Calculation type', 'datalogics'),
                            'type'    => 'select',
                            'class'   => 'wc-enhanced-select',
                            'default' => 'class',
                            'options' => array(
                                'class' => __( 'Per class: Charge shipping for each shipping class individually', 'datalogics'),
                                'order' => __( 'Per order: Charge shipping for the most expensive shipping class', 'datalogics'),
                            ),
                        );
                    }





                    $this->form_fields = array(

                        'enabled' => array(
                            'title' => __('Enable', 'datalogics'),
                            'type' => 'checkbox',
                            'description' => __('Enable this shipping.', 'datalogics'),
                            'default' => 'yes'
                        ),
                        'location_select' => array(
                            'title' => __('Show locations on:', 'datalogics'),
                            'type' => 'select',
                            'description' => __('List type for locations.', 'datalogics'),
                            'options' => array(
                                'map' => 'Map',
                                'list' => 'List'),
                            'default' => 'map'
                        ),
                        'title' => array(
                            'title' => __('Title', 'datalogics'),
                            'type' => 'text',
                            'description' => __('Title to be display on site', 'datalogics'),
                            'default' => __('Datalogics Shipping', 'datalogics')
                        )

                    );
                    //$this->form_fields - use this with the same array as above for setting fields for separate settings page
                }

                public function calculate_shipping($package = array())
                {

                    global $woocommerce;

                    //as we are using instances for the cost and the title we need to take those values drom the instance_settings
                    $intance_settings = $this->instance_settings;


                    $label = $intance_settings['title'];
                    $cost = $intance_settings['cost'];
                    $weight_enabled = $intance_settings['weight_enabled'];
                    $weight_threshold = (float)$intance_settings['weight_threshold'];
                    $additional_price = (float)$intance_settings['additional_price'];
                    $max_weight = (float)$intance_settings['max_weight'];

                    $rate = array(
                        //'id'      => $this->get_rate_id(),//$this->id,
                        'id'      => $this->id,
                        'label'   => $label,
                        'cost'    => 0,
                        'package' => $package,
                    );



                    // Calculate the costs.
                    $has_costs = false; // True when a cost is set. False if all costs are blank strings.

                    if ( '' !== $cost ) {
                        $has_costs    = true;
                        $rate['cost'] = $this->evaluate_cost(
                            $cost,
                            array(
                                'qty'  => $this->get_package_item_qty( $package ),
                                'cost' => $package['contents_cost'],
                            )
                        );
                    }

                    // Add shipping class costs.
                    $shipping_classes = WC()->shipping()->get_shipping_classes();

                    if ( ! empty( $shipping_classes ) ) {
                        $found_shipping_classes = $this->find_shipping_classes( $package );
                        $highest_class_cost     = 0;

                        foreach ( $found_shipping_classes as $shipping_class => $products ) {
                            // Also handles BW compatibility when slugs were used instead of ids.
                            $shipping_class_term = get_term_by( 'slug', $shipping_class, 'product_shipping_class' );
                            $class_cost_string   = $shipping_class_term && $shipping_class_term->term_id ? $this->get_option( 'class_cost_' . $shipping_class_term->term_id, $this->get_option( 'class_cost_' . $shipping_class, '' ) ) : $this->get_option( 'no_class_cost', '' );

                            if ( '' === $class_cost_string ){
                                continue;
                            }

                            $has_costs  = true;
                            $class_cost = $this->evaluate_cost(
                                $class_cost_string,
                                array(
                                    'qty'  => array_sum( wp_list_pluck( $products, 'quantity' ) ),
                                    'cost' => array_sum( wp_list_pluck( $products, 'line_total' ) ),
                                )
                            );

                            if ( 'class' === $this->type ) {
                                $rate['cost'] += $class_cost;
                            } else {
                                $highest_class_cost = $class_cost > $highest_class_cost ? $class_cost : $highest_class_cost;
                            }
                        }

                        if ( 'order' === $this->type && $highest_class_cost ) {
                            $rate['cost'] += $highest_class_cost;
                        }
                    }


                    $sub_total = 0;
                    $total_weight = 0;

                    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
                        


                        $sub_total = $sub_total + (float)$cart_item["line_total"];

                        if (isset($cart_item['data']) && $cart_item['data'] instanceof WC_Product) {
                            $product = $cart_item['data'];

                            
                            $weight = $product->get_weight(); 

                            if ($weight) {
                               
                                $total_weight += $weight * $cart_item['quantity'];
                            }
                        }     
                        

                    }

                    if ($total_weight > $max_weight && $max_weight!='' && $max_weight!=0) {
                        return;
                    }

                    if ( $weight_enabled && $weight_enabled=='yes' ) {
                        if ($total_weight > $weight_threshold && $weight_threshold!=0 && $additional_price!=0) {
                            $increments = ceil(($total_weight - $weight_threshold) / $weight_threshold);
                            $rate['cost'] += $increments * $additional_price;
                        }

                    }


                    if ((float)$intance_settings['free']>0 && (float)$sub_total>=(float)$intance_settings['free'])
                    {

                        $has_costs = true;
                        $cost = 0;

                        $label .= __('(Free shipping)','datalogics');

                        $rate['label'] = $label;
                        $rate['cost']  = $cost;

                    }



                    if ( $has_costs ) {

                        // Register the rate

                        $this->add_rate($rate);

                    }
                }


                /**
                 * Evaluate a cost from a sum/string.
                 *
                 * @param  string $sum Sum of shipping.
                 * @param  array  $args Args, must contain `cost` and `qty` keys. Having `array()` as default is for back compat reasons.
                 * @return string
                 */
                protected function evaluate_cost( $sum, $args = array() ) {
                    // Add warning for subclasses.
                    if ( ! is_array( $args ) || ! array_key_exists( 'qty', $args ) || ! array_key_exists( 'cost', $args ) ) {
                        wc_doing_it_wrong( __FUNCTION__, '$args must contain `cost` and `qty` keys.', '4.0.1' );
                    }

                    include_once WC()->plugin_path() . '/includes/libraries/class-wc-eval-math.php';

                    // Allow 3rd parties to process shipping cost arguments.
                    $args           = apply_filters( 'woocommerce_evaluate_shipping_cost_args', $args, $sum, $this );
                    $locale         = localeconv();
                    $decimals       = array( wc_get_price_decimal_separator(), $locale['decimal_point'], $locale['mon_decimal_point'], ',' );
                    $this->fee_cost = $args['cost'];

                    // Expand shortcodes.
                    //$sum = 0;
                    // Do the math.
                    return $sum ? WC_Eval_Math::evaluate( $sum ) : 0;
                }


                /**
                 * Get items in package.
                 *
                 * @param  array $package Package of items from cart.
                 * @return int
                 */
                public function get_package_item_qty( $package ) {
                    $total_quantity = 0;
                    foreach ( $package['contents'] as $item_id => $values ) {
                        if ( $values['quantity'] > 0 && $values['data']->needs_shipping() ) {
                            $total_quantity += $values['quantity'];
                        }
                    }
                    return $total_quantity;
                }

                /**
                 * Finds and returns shipping classes and the products with said class.
                 *
                 * @param mixed $package Package of items from cart.
                 * @return array
                 */
                public function find_shipping_classes( $package ) {
                    $found_shipping_classes = array();

                    foreach ( $package['contents'] as $item_id => $values ) {
                        if ( $values['data']->needs_shipping() ) {
                            $found_class = $values['data']->get_shipping_class();

                            if ( ! isset( $found_shipping_classes[ $found_class ] ) ) {
                                $found_shipping_classes[ $found_class ] = array();
                            }

                            $found_shipping_classes[ $found_class ][ $item_id ] = $values;
                        }
                    }

                    return $found_shipping_classes;
                }

                /**
                 * Sanitize the cost field.
                 *
                 * @since 3.4.0
                 * @param string $value Unsanitized value.
                 * @throws Exception Last error triggered.
                 * @return string
                 */
                public function sanitize_cost( $value ) {
                    $value = is_null( $value ) ? '' : $value;
                    $value = wp_kses_post( trim( wp_unslash( $value ) ) );
                    $value = str_replace( array( get_woocommerce_currency_symbol(), html_entity_decode( get_woocommerce_currency_symbol() ) ), '', $value );
                    // Thrown an error on the front end if the evaluate_cost will fail.
                    $dummy_cost = $this->evaluate_cost(
                        $value,
                        array(
                            'cost' => 1,
                            'qty'  => 1,
                        )
                    );
                    if ( false === $dummy_cost ) {
                        //throw new Exception( WC_Eval_Math::$last_error );
                    }
                    return $value;
                }
            }

        }
        if (!class_exists('Datalogics_WC_pickup_Shipping_Method')) {
            class Datalogics_WC_pickup_Shipping_Method extends WC_Shipping_Method
            {

                public function __construct($instance_id = 0)
                {
                    $this->instance_id = absint($instance_id);
                    $this->id = 'datalogics_pickup';//this is the id of our shipping method
                    $this->method_title = __('Datalogics Pickup Shipping', 'datalogics');
                    $this->method_description = __('Datalogics Pickup', 'datalogics');
                    //add to shipping zones list
                    $this->supports = array(
                        'shipping-zones',
                        //'settings', //use this for separate settings page
                        'instance-settings',
                        'instance-settings-modal',
                    );
                    //make it always enabled

                    $this->title = __('Datalogics Pickup Shipping', 'datalogics');
                    $this->enabled = 'yes';

                    $this->init();

                    //var_dump('instance_id',$this);

                }

                function init()
                {
                    // Load the settings API
                    $this->init_form_fields();
                    $this->init_settings();

                    $this->tax_status  = $this->get_option( 'tax_status' );
                    $this->type        = $this->get_option( 'type', 'class' );

                    // Save settings in admin if you have any defined
                    add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
                }

                //Fields for the settings page
                function init_form_fields()
                {

                    //fileds for the modal form from the Zones window
                    $this->instance_form_fields = array(

                        'title' => array(
                            'title' => __('Title', 'datalogics'),
                            'type' => 'text',
                            'description' => __('Title to be display on site', 'datalogics'),
                            'default' => __('Datalogics Pickup', 'datalogics')
                        ),
                        'cost' => array(
                            'title' => __('Shipping Cost', 'datalogics'),
                            'type' => 'number',
                            'default' => 0
                        ),
                        'free' => array(
                            'title' => __('Free Shipping from', 'datalogics'),
                            'type' => 'number',
                            'default' => ''
                        ),
                        'max_weight' => array(
                            'title'       => __( 'Max Weight', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Above this Weight value this shipping method wont be available.', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),
                        'weight_enabled' => array(
                            'title'       => __( 'Weight Calculation Enable/Disable', 'datalogics'),
                            'type'        => 'checkbox',
                            'label'       => __( 'Enable Custom Weight-Based Shipping', 'datalogics'),
                            'default'     => 'no',
                        ),                        
                        'weight_threshold' => array(
                            'title'       => __( 'Weight Threshold (kg)', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Weight threshold for additional charges (e.g., 20.5 kg).', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),
                        'additional_price' => array(
                            'title'       => __( 'Additional Price Per Threshold', 'datalogics'),
                            'type'        => 'number',
                            'description' => __( 'Additional price for every threshold increment.', 'datalogics'),
                            'default'     => '', // Admin sets this dynamically
                            'desc_tip'    => true,
                        ),                        
                    );

                    $shipping_classes = WC()->shipping()->get_shipping_classes();

                    if ( ! empty( $shipping_classes ) ) {

                        $cost_desc = __( 'Enter a cost (excl. tax) or sum, e.g. <code>10.00 * [qty]</code>.', 'datalogics') . '<br/><br/>' . __( 'Use <code>[qty]</code> for the number of items, <br/><code>[cost]</code> for the total cost of items, and <code>[fee percent="10" min_fee="20" max_fee=""]</code> for percentage based fees.', 'datalogics');


                        $this->instance_form_fields['class_costs'] = array(
                            'title'       => __( 'Shipping class costs', 'datalogics'),
                            'type'        => 'title',
                            'default'     => '',
                            /* translators: %s: URL for link. */
                            'description' => sprintf( __( 'These costs can optionally be added based on the <a href="%s">product shipping class</a>.', 'datalogics'), admin_url( 'admin.php?page=wc-settings&tab=shipping&section=classes' ) ),
                        );
                        foreach ( $shipping_classes as $shipping_class ) {
                            if ( ! isset( $shipping_class->term_id ) ) {
                                continue;
                            }

                            $this->instance_form_fields[ 'class_cost_' . $shipping_class->term_id ] = array(
                                /* translators: %s: shipping class name */
                                'title'             => sprintf( __( '"%s" shipping class cost', 'datalogics'), esc_html( $shipping_class->name ) ),
                                'type'              => 'text',
                                'placeholder'       => __( 'N/A', 'datalogics'),
                                'description'       => $cost_desc,
                                'default'           => $this->get_option( 'class_cost_' . $shipping_class->slug ), // Before 2.5.0, we used slug here which caused issues with long setting names.
                                'desc_tip'          => true,
                                'sanitize_callback' => array( $this, 'sanitize_cost' ),
                            );
                        }

                        $this->instance_form_fields['no_class_cost'] = array(
                            'title'             => __( 'No shipping class cost', 'datalogics'),
                            'type'              => 'text',
                            'placeholder'       => __( 'N/A', 'datalogics'),
                            'description'       => $cost_desc,
                            'default'           => '',
                            'desc_tip'          => true,
                            'sanitize_callback' => array( $this, 'sanitize_cost' ),
                        );

                        $this->instance_form_fields['type'] = array(
                            'title'   => __( 'Calculation type', 'datalogics'),
                            'type'    => 'select',
                            'class'   => 'wc-enhanced-select',
                            'default' => 'class',
                            'options' => array(
                                'class' => __( 'Per class: Charge shipping for each shipping class individually', 'datalogics'),
                                'order' => __( 'Per order: Charge shipping for the most expensive shipping class', 'datalogics'),
                            ),
                        );
                    }


                    $this->form_fields = array(

                        'enabled' => array(
                            'title' => __('Enable', 'datalogics'),
                            'type' => 'checkbox',
                            'description' => __('Enable this shipping.', 'datalogics'),
                            'default' => 'yes'
                        ),
                        'location_select' => array(
                            'title' => __('Show locations on:', 'datalogics'),
                            'type' => 'select',
                            'description' => __('List type for locations.', 'datalogics'),
                            'options' => array(
                                'map' => 'Map',
                                'list' => 'List'),
                            'default' => 'map'
                        ),
                        'title' => array(
                            'title' => __('Title', 'datalogics'),
                            'type' => 'text',
                            'description' => __('Title to be display on site', 'datalogics'),
                            'default' => __('Datalogics Shipping', 'datalogics')
                        )

                    );
                    //$this->form_fields - use this with the same array as above for setting fields for separate settings page
                }

                public function calculate_shipping($package = array())
                {
                    

                    global $woocommerce;

                    //as we are using instances for the cost and the title we need to take those values drom the instance_settings
                    $intance_settings = $this->instance_settings;

                    $label = $intance_settings['title'];
                    $cost = $intance_settings['cost'];
                    $weight_enabled = $intance_settings['weight_enabled'];
                    $weight_threshold = (float)$intance_settings['weight_threshold'];
                    $additional_price = (float)$intance_settings['additional_price'];
                    $max_weight = (float)$intance_settings['max_weight'];


                    $rate = array(
                        //'id'      => $this->get_rate_id(),//$this->id,
                        'id'      => $this->id,
                        'label'   => $label,
                        'cost'    => 0,
                        'package' => $package,
                    );

                    



                    // Calculate the costs.
                    $has_costs = false; // True when a cost is set. False if all costs are blank strings.

                    if ( '' !== $cost ) {
                        $has_costs    = true;
                        $rate['cost'] = $this->evaluate_cost(
                            $cost,
                            array(
                                'qty'  => $this->get_package_item_qty( $package ),
                                'cost' => $package['contents_cost'],
                            )
                        );
                    }

                    // Add shipping class costs.
                    $shipping_classes = WC()->shipping()->get_shipping_classes();

                    if ( ! empty( $shipping_classes ) ) {
                        $found_shipping_classes = $this->find_shipping_classes( $package );
                        $highest_class_cost     = 0;

                        foreach ( $found_shipping_classes as $shipping_class => $products ) {
                            // Also handles BW compatibility when slugs were used instead of ids.
                            $shipping_class_term = get_term_by( 'slug', $shipping_class, 'product_shipping_class' );
                            $class_cost_string   = $shipping_class_term && $shipping_class_term->term_id ? $this->get_option( 'class_cost_' . $shipping_class_term->term_id, $this->get_option( 'class_cost_' . $shipping_class, '' ) ) : $this->get_option( 'no_class_cost', '' );

                            if ( '' === $class_cost_string ) {
                                continue;
                            }

                            $has_costs  = true;
                            $class_cost = $this->evaluate_cost(
                                $class_cost_string,
                                array(
                                    'qty'  => array_sum( wp_list_pluck( $products, 'quantity' ) ),
                                    'cost' => array_sum( wp_list_pluck( $products, 'line_total' ) ),
                                )
                            );

                            if ( 'class' === $this->type ) {
                                $rate['cost'] += $class_cost;
                            } else {
                                $highest_class_cost = $class_cost > $highest_class_cost ? $class_cost : $highest_class_cost;
                            }
                        }

                        if ( 'order' === $this->type && $highest_class_cost ) {
                            $rate['cost'] += $highest_class_cost;
                        }
                    }


                    $sub_total = 0;
                    $total_weight = 0;


                    foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

                        $product_id = (int)$cart_item['product_id'];

                        //var_dump($cart_item);

                        if ($product_id>0) {

                            $datalogics_pickup_allowed = 'datalogics_pickup_allowed';

                            $check_allowed_value = get_post_meta($product_id, $datalogics_pickup_allowed, true);
                            
                            if ($check_allowed_value==1)
                            {
                                return false;
                            }

                        }

                        $sub_total = $sub_total + (float)$cart_item["line_total"];

                        //var_dump($cart_item);
                        
                        if (isset($cart_item['data']) && $cart_item['data'] instanceof WC_Product) {

                            $product = $cart_item['data'];

                            // Get the weight of the product
                            $weight = $product->get_weight(); // Weight in WooCommerce is stored in kilograms by default
                            //error_log('tallllllll: ' . $weight );
                            if ($weight) {
                                // Multiply by quantity and add to total weight
                                $total_weight += $weight * $cart_item['quantity'];
                            }
                        }

                    }

                    if ($total_weight > $max_weight && $max_weight!='' && $max_weight!=0) {
                        return;
                    }

                    if ($weight_enabled && $weight_enabled=='yes') {
                        if ($total_weight > $weight_threshold && $weight_threshold!=0 && $additional_price!=0) {
                            $increments = ceil(($total_weight - $weight_threshold) / $weight_threshold);
                            $rate['cost'] += $increments * $additional_price;
                        }

                    }

 

                    if ((float)$intance_settings['free']>0 && (float)$sub_total>=(float)$intance_settings['free'])
                    {

                        $has_costs = true;
                        $cost = 0;

                        $label .= __('(Free shipping)','datalogics');

                        $rate['label'] = $label;
                        $rate['cost']  = $cost;

                    }



                    if ( $has_costs ) {

                        // Register the rate

                        $this->add_rate($rate);


                    }
                }


                /**
                 * Evaluate a cost from a sum/string.
                 *
                 * @param  string $sum Sum of shipping.
                 * @param  array  $args Args, must contain `cost` and `qty` keys. Having `array()` as default is for back compat reasons.
                 * @return string
                 */
                protected function evaluate_cost( $sum, $args = array() ) {
                    // Add warning for subclasses.
                    if ( ! is_array( $args ) || ! array_key_exists( 'qty', $args ) || ! array_key_exists( 'cost', $args ) ) {
                        wc_doing_it_wrong( __FUNCTION__, '$args must contain `cost` and `qty` keys.', '4.0.1' );
                    }

                    include_once WC()->plugin_path() . '/includes/libraries/class-wc-eval-math.php';

                    // Allow 3rd parties to process shipping cost arguments.
                    $args           = apply_filters( 'woocommerce_evaluate_shipping_cost_args', $args, $sum, $this );
                    $locale         = localeconv();
                    $decimals       = array( wc_get_price_decimal_separator(), $locale['decimal_point'], $locale['mon_decimal_point'], ',' );
                    $this->fee_cost = $args['cost'];

                    //$sum = 0;
                    
                    // Do the math.
                    return $sum ? WC_Eval_Math::evaluate( $sum ) : 0;
                }


                /**
                 * Get items in package.
                 *
                 * @param  array $package Package of items from cart.
                 * @return int
                 */
                public function get_package_item_qty( $package ) {
                    $total_quantity = 0;
                    foreach ( $package['contents'] as $item_id => $values ) {
                        if ( $values['quantity'] > 0 && $values['data']->needs_shipping() ) {
                            $total_quantity += $values['quantity'];
                        }
                    }
                    return $total_quantity;
                }

                /**
                 * Finds and returns shipping classes and the products with said class.
                 *
                 * @param mixed $package Package of items from cart.
                 * @return array
                 */
                public function find_shipping_classes( $package ) {
                    $found_shipping_classes = array();

                    foreach ( $package['contents'] as $item_id => $values ) {
                        if ( $values['data']->needs_shipping() ) {
                            $found_class = $values['data']->get_shipping_class();

                            if ( ! isset( $found_shipping_classes[ $found_class ] ) ) {
                                $found_shipping_classes[ $found_class ] = array();
                            }

                            $found_shipping_classes[ $found_class ][ $item_id ] = $values;
                        }
                    }

                    return $found_shipping_classes;
                }

                /**
                 * Sanitize the cost field.
                 *
                 * @since 3.4.0
                 * @param string $value Unsanitized value.
                 * @throws Exception Last error triggered.
                 * @return string
                 */
                public function sanitize_cost( $value ) {
                    $value = is_null( $value ) ? '' : $value;
                    $value = wp_kses_post( trim( wp_unslash( $value ) ) );
                    $value = str_replace( array( get_woocommerce_currency_symbol(), html_entity_decode( get_woocommerce_currency_symbol() ) ), '', $value );
                    // Thrown an error on the front end if the evaluate_cost will fail.
                    $dummy_cost = $this->evaluate_cost(
                        $value,
                        array(
                            'cost' => 1,
                            'qty'  => 1,
                        )
                    );
                    if ( false === $dummy_cost ) {
                        //throw new Exception( WC_Eval_Math::$last_error );
                    }
                    return $value;
                }
            }
        }

        //add your shipping method to WooCommers list of Shipping methods
        add_filter('woocommerce_shipping_methods', 'add_datalogics_pickup_shipping_method');

        if (!function_exists('add_datalogics_pickup_shipping_method')) {

            function add_datalogics_pickup_shipping_method($methods)
            {
                //var_dump($methods);
                $methods['datalogics_pickup'] = 'Datalogics_WC_pickup_Shipping_Method';
                $methods['datalogics_door2door'] = 'Datalogics_WC_door2door_Shipping_Method';
                return $methods;
            }

        }
    }

    add_action('woocommerce_after_checkout_form', 'datalogics_add_checkout_popup', 10, 2);

    function datalogics_add_checkout_popup()
    {

        $datalogics_google_key = get_option('datalogics_google_key', '');
        $datalogics_view_option = get_option('datalogics_view_option','');

        $existing_companies = get_option('datalogics_shipping_method', []);
        if (is_string($existing_companies)) {
            $existing_companies = json_decode($existing_companies,true); 
        }

        $locations = datalogics_get_shipping_locations();

        ?>
        <div class="datalogics_pickup_checkout">
            <div class="datalogics_pickup_checkout_inner<?php if ($datalogics_view_option == 2) { ?> list-only<?php } ?>">
                <div class="datalogics_pickup_checkout_top">
                    <div class="datalogics_pickup_checkout_close">x</div>
                    <div class="datalogics_pickup_checkout_logo logo<?php echo esc_attr(get_option('shipping_push_supplier', '')) ?>"></div>
                    
                    <div class="datalogics_pickup_checkout_input<?php if ($datalogics_view_option == 2) { ?> list-only<?php } ?>">
                        <input type="text" id="datalogics-location-input"
                               placeholder="<?php echo esc_attr__('Please fill your address..', 'datalogics') ?>">
                        <button class="datalogics_pickup_locate_button"><?php echo esc_html__('locate', 'datalogics') ?></button>
                    </div>
                    
                </div>
                <div class="datalogics_pickup_checkout_top2">
                    <?php if ($datalogics_view_option == 0 || $datalogics_view_option == 2) { ?>
                    <div class="datalogics_pickup_checkout_top2_button<?php if ($datalogics_view_option == 2) { ?> datal-fullw<?php } ?>"
                         data-action="list"><?php echo esc_html__('list', 'datalogics') ?></div>
                    <?php } ?>
                    <?php if ($datalogics_view_option == 0 || $datalogics_view_option == 1) { ?>
                    <div class="datalogics_pickup_checkout_top2_button<?php if ($datalogics_view_option == 1) { ?> datal-fullw<?php } ?>"
                         data-action="map"><?php echo esc_html__('map', 'datalogics') ?></div>
                    <?php } ?>
                </div>
                <div class="datalogics_pickup_checkout_mid">
                    <div class="datalogics_pickup_checkout_mid_notice">
                        <div><?php echo esc_html__('Showing 20 stores closed to your location', 'datalogics') ?></div>
                        <div class="datalogics_pickup_checkout_mid_notice_close">x</div>
                    </div>
                    <div class="datalogics_pickup_checkout_mid_list">
                        <div class="datalogics_pickup_checkout_msg"><?php echo esc_html__('Please fill your address on the search field', 'datalogics') ?></div>
                        <?php if ($datalogics_google_key=='') { ?>
                            <?php
                            
                            foreach ($locations as $platform_id => $values){

                                $company_exist_check = false;

                                if (isset($existing_companies) && is_array($existing_companies)) {
                                
                                    foreach($existing_companies as $exist_company) {

                                        if ($exist_company['shipping_push_supplier']==$platform_id) {

                                            $company_exist_check = true;

                                        }

                                    }

                                }

                                if ($company_exist_check == false) {
                                    continue;
                                }

                                foreach ($values as $key => $value) {

                                    $value['n_code'] = (!isset($value['n_code'])) ? '' : $value['n_code'];
                                    if ($value['n_code']=='') {
                                        continue;
                                    }
                                    $value['city'] = (!isset($value['city'])) ? '' : $value['city'];
                                    $value['street'] = (!isset($value['street'])) ? '' : $value['street'];
                                    $value['house'] = (!isset($value['house'])) ? '' : $value['house'];
                                    $value['name'] = (!isset($value['name'])) ? '' : $value['name'];
                                    

                                   $distance = '';
                                    ?>
                                    <div class="datalogics_pickup_checkout_mid_list_row list-icon list-icon17" data-ncode="<?php echo esc_attr(sanitize_text_field($value['n_code'])) ?>"
                                        onclick="selectLocation('<?php echo esc_attr(sanitize_text_field(str_replace('"','',$value['name']))) ?>','<?php echo esc_attr(sanitize_text_field($value['street'])) ?>','<?php echo esc_attr(sanitize_text_field($value['house'])) ?>','<?php echo esc_attr(sanitize_text_field($value['city'])) ?>','<?php echo esc_attr(sanitize_text_field($value['n_code'])) ?>')">
                                        <strong><?php echo esc_html($value['name']) ?></strong><br>
                                        <?php echo esc_html($value['street']) ?> <?php echo esc_html($value['house']) ?>
                                        ,<?php echo esc_html($value['city']) ?>.<br>
                                        <?php if ($distance!='') { ?>
                                        <?php echo esc_html__('Distance from destination','datalogics')?> <?php echo esc_html($distance);?><?php echo esc_html__('km','datalogics')?>
                                        <?php } ?>
                                        <button class="button"><?php echo esc_html__('Choose Location','datalogics')?></button>
                                    </div>
                                    <?php
                                }
                            }   
                        }                     
                        ?>
                    </div>
                    <?php if ($datalogics_view_option == 0 || $datalogics_view_option == 1) { ?>
                    <div id="datalogics-map" class="datalogics_pickup_checkout_mid_map">
                    </div>
                    <?php } ?>
                </div>
            </div>
        </div>
        <?php

    }

    add_action('woocommerce_after_shipping_rate', 'datalogics_add_checkout_item_pickup_location_field', 20, 2);

    function datalogics_add_checkout_item_pickup_location_field($method, $index)
    {

        if (is_checkout()) {
            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            $chosen_shipping = $chosen_methods[0];
            //var_dump($chosen_shipping);
            if ($chosen_shipping == 'datalogics_pickup' && $method->get_id() == 'datalogics_pickup') {

                $existing_companies = get_option('datalogics_shipping_method', []);
                if (is_string($existing_companies)) {
                    $existing_companies = json_decode($existing_companies,true); 
                }

                $datalogics_view_option = get_option('datalogics_view_option','');       
                //var_dump($datalogics_view_option);
                ?>
                <p id="datalogics_pickup_cities_message"></p>
                <?php 
                if ($datalogics_view_option == 0 || $datalogics_view_option == 1) {
                ?>
                <span id="datalogics-choose-location" class="datalogics-choose-location">
                    <span class="datalogics-choose-location-icon"></span>
                    <span class="datalogics-choose-location-text"><?php echo esc_html__('Choose Location', 'datalogics') ?></span>
                </span>
                <?php
                } else {

                    $ncode_list = datalogics_get_shipping_locations();
                    //var_dump($ncode_list);
                    if (empty($ncode_list)){
                        datalogics_update_locations();
                        $ncode_list = datalogics_get_shipping_locations();
                    }                    
                    $datalogics_n_code = '';
                    /*
                    ?>
                    <span style="display: none;"><?php var_dump($ncode_list);?></span>
                    <?php
                    */

                    //var_dump($ncode_list);

                    //var_dump(count($ncode_list));

                    if (!empty($ncode_list)) {

                        $cities = [];
                        if (get_option('datalogics_ncode_auto')) {
                        ?>
                        <div class="datalogics-n-city-con">
                            <label for="datalogics_n_code_city_select"><?php echo esc_html__('Please fill pickup city', 'datalogics') ?></label>
                            <input id="datalogics_n_code_city_select" class="datalogics_n_code_city_select" type="text">
                        </div>                        
                        <?php
                        } else {                        
                        ?>  
                        <select id="datalogics_n_code_city_select" class="datalogics_n_code_city_select">
                        <option value="">בחירת עיר</option>
                        <?php
                        
                        foreach ($ncode_list as $platform_id => $locations){
                            
                            $company_exist_check = false;

                            if (isset($existing_companies) && is_array($existing_companies)) {
                                
                                foreach($existing_companies as $exist_company) {

                                    if ($exist_company['shipping_push_supplier']==$platform_id) {

                                        $company_exist_check = true;

                                    }

                                }

                            }

                            if ($company_exist_check == false) {
                                continue;
                            }

                            foreach ($locations as $city=>$values){
                                if (!in_array($city,$cities)) {
                                    $cities[] = $city;                                
                                }
                            }
                        }    
                        sort($cities);                
                        foreach($cities as $city) {
                            ?>                            
                            <option data-city="<?php echo esc_attr($city)?>"><?php echo esc_html($city)?></option>
                            <?php
                        }
                        ?>
                        </select>
                        <?php
                        }
                        ?>
                        <select id="datalogics_n_code_select" name="datalogics_n_code">        
                            <option value="">בחירת נקודת חלוקה</option>
                        <?php
                        $final_ncode_list = [];
                        foreach ($ncode_list as $platform_id => $locations){   
                            
                            $company_exist_check = false;

                            if (isset($existing_companies) && is_array($existing_companies)) {
                            
                                foreach($existing_companies as $exist_company) {

                                    if ($exist_company['shipping_push_supplier']==$platform_id) {

                                        $company_exist_check = true;

                                    }

                                }

                            }

                            if ($company_exist_check == false) {
                                continue;
                            }


                            
                            foreach ($locations as $city=>$values){
                                foreach($values as $value) {

                                    $value['n_code'] = (!isset($value['n_code'])) ? '' : $value['n_code'];
                                    if ($value['n_code']=='') {
                                        continue;
                                    }
                                    $value['city'] = (!isset($value['city'])) ? '' : $value['city'];
                                    $value['street'] = (!isset($value['street'])) ? '' : $value['street'];
                                    $value['house'] = (!isset($value['house'])) ? '' : $value['house'];
                                    $value['name'] = (!isset($value['name'])) ? '' : $value['name'];
                                    $value['platform_id'] = $platform_id;

                                    if ($value['name']=='') {
                                        continue;
                                    }

                                    $final_ncode_list[$value['platform_id'].'-'.$value['n_code']] = $value;
                                }
                            }
                        }

                        ksort($final_ncode_list);
                        foreach($final_ncode_list  as $value) {
                            
                            $platform_id = $value['platform_id'];
                            $city = $value['city'];
                            
                            ?>
                            <option class="datalogics-hide-option" data-city="<?php echo esc_attr($city)?>" data-platform-id="<?php echo esc_attr($platform_id)?>" value="<?php echo esc_attr($platform_id.'-'.$value['n_code'])?>"><?php echo esc_html($value['name'])?>, <?php echo esc_html($value['street'])?> <?php echo esc_html($value['house'])?>, <?php echo esc_html($value['city'])?></option>
                            <?php
                        }
                        ?>
                        </select>              
                    <?php                        
                    }
                }
            }
        }
    }


    //Validating that location is selected
    add_action('woocommerce_after_checkout_validation', 'datalogics_validate_location', 10, 2);

    function datalogics_validate_location($fields, $errors)
    {

        // $nonce = '';
        // if (isset($_POST['nonce'])) {
        //     $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
        // }
        // if (  !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        //     wp_send_json_error('Invalid nonce.');
        //     wp_die();
        // }


        if (WC()->cart->needs_shipping()) {
            
            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            $chosen_shipping = $chosen_methods[0];

            
            if ((!isset($_POST['datalogics_n_code']) || (isset($_POST['datalogics_n_code']) && $_POST['datalogics_n_code']=='')) && $chosen_shipping=='datalogics_pickup') 
            {
                $validation = esc_html__('You did not choose pickup location. <a href="#datalogics-choose-location">Click here to choose your pickup location.</a>', 'datalogics');
                $errors->add('validation', $validation);
            }

        }

        /*

        $datalogics_cities_auto_validation = get_option('datalogics_cities_auto_validation', '');
        if ($datalogics_cities_auto_validation) {

            // Get the list of allowed cities
            

            // Get the billing and shipping cities from the checkout form
            $billing_city = isset($fields['billing_city']) ? trim($fields['billing_city']) : '';
            $billing_cities = datalogics_get_matching_cities($billing_city );
            $shipping_city = isset($fields['shipping_city']) ? trim($fields['shipping_city']) : '';
            $shipping_cities = datalogics_get_matching_cities($shipping_city );

            // Check if the billing city is in the list of allowed cities
            if (!in_array($billing_city, $billing_cities)) {
                $errors->add('validation', esc_html__('Billing city is not allowed. Please select a valid city.', 'datalogics'));
            }

            // Check if the shipping city is in the list of allowed cities
            if (!in_array($shipping_city, $shipping_cities)) {
                $errors->add('validation', esc_html__('Shipping city is not allowed. Please select a valid city.', 'datalogics'));
            }

        }

        */


    }


    
    add_filter('woocommerce_checkout_fields', 'datalogics_add_n_code_fields');
    function datalogics_add_n_code_fields($fields)
    {
        // Get the option to check the condition
        $datalogics_view_option = get_option('datalogics_view_option', '');

        // Only add the first field if the condition is met
        if ($datalogics_view_option == 0 || $datalogics_view_option == 1) {
            $fields['billing']['datalogics_n_code'] = [
                'type' => 'hidden',
                'default' => '',
            ];
        }

        // Add the second hidden field regardless of the condition
        $fields['billing']['datalogics_n_code_platform_id'] = [
            'type' => 'hidden',
            'default' => '',
        ];

        return $fields;
    }


    add_action( 'woocommerce_store_api_checkout_update_order_from_request', function( $order, $request ) {
        $data = $request->get_params();

        if ( isset( $data['extensions']['datalogics']['datalogics_n_code'] ) ) {
            $order->update_meta_data(
                'datalogics_n_code',
                sanitize_text_field( $data['extensions']['datalogics']['datalogics_n_code'] )
            );
        }
    }, 10, 2 );


    add_action('woocommerce_checkout_update_order_meta', 'datalogics_save_n_code');
    
    function datalogics_save_n_code($order_id)
    {

        update_post_meta($order_id, 'datalogics_test_one', 1);


        // $nonce = '';
        // if (isset($_POST['nonce'])) {
        //     $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
        // }
        // if (  !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        //     wp_send_json_error('Invalid nonce.');
        //     wp_die();
        // }
        
        $chosen_methods = WC()->session->get('chosen_shipping_methods');
        //update_post_meta($order_id, 'datalogics_chosen_methods', sanitize_text_field($chosen_methods));
        if (!empty($chosen_methods)) {
            $chosen_shipping = $chosen_methods[0];
            //update_post_meta($order_id, 'datalogics_test_two', $chosen_shipping);
            //var_dump('choosen 1',$chosen_shipping);
        } else {
            if ($chosen_methods=='') {
                //var_dump('choosen 2',$_POST['shipping_method']);
                if (isset($_POST['shipping_method']) && is_array($_POST['shipping_method']) && !empty($_POST['shipping_method']) && isset($_POST['shipping_method'][0])) {
                    $chosen_shipping = sanitize_text_field(wp_unslash($_POST['shipping_method'][0]));
                    //update_post_meta($order_id, 'datalogics_test_three', $chosen_shipping);

                }   
                
                
                  
            }
        }

        //var_dump($order_id);
        

        if (isset($_POST['datalogics_n_code']) && !empty($_POST['datalogics_n_code']) && $chosen_shipping == 'datalogics_pickup') {
            $ncode = explode("-",$_POST['datalogics_n_code']);
            if (isset($ncode[1])) {
                update_post_meta($order_id, 'datalogics_n_code', sanitize_text_field(wp_unslash($ncode[1])));
                update_post_meta($order_id, 'datalogics_n_code_platform_id', sanitize_text_field(wp_unslash($ncode[0])));
            } else {
                update_post_meta($order_id, 'datalogics_n_code', sanitize_text_field(wp_unslash($_POST['datalogics_n_code'])));
                if (isset($_POST['datalogics_n_code_platform_id'])) {
                    update_post_meta($order_id, 'datalogics_n_code_platform_id', sanitize_text_field(wp_unslash($_POST['datalogics_n_code_platform_id'])));
                }
            }
        }
    }

    


    


    /**
     * Calculates the great-circle distance between two points, with
     * the Vincenty formula.
     * @param float $latitudeFrom Latitude of start point in [deg decimal]
     * @param float $longitudeFrom Longitude of start point in [deg decimal]
     * @param float $latitudeTo Latitude of target point in [deg decimal]
     * @param float $longitudeTo Longitude of target point in [deg decimal]
     * @param float $earthRadius Mean earth radius in [m]
     * @return float Distance between points in [m] (same as earthRadius)
     */
    function datalogics_vincentyGreatCircleDistance(
        $latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo, $earthRadius = 6371000)
    {
        // convert from degrees to radians
        $latFrom = deg2rad($latitudeFrom);
        $lonFrom = deg2rad($longitudeFrom);
        $latTo = deg2rad($latitudeTo);
        $lonTo = deg2rad($longitudeTo);

        $lonDelta = $lonTo - $lonFrom;
        $a = pow(cos($latTo) * sin($lonDelta), 2) +
            pow(cos($latFrom) * sin($latTo) - sin($latFrom) * cos($latTo) * cos($lonDelta), 2);
        $b = sin($latFrom) * sin($latTo) + cos($latFrom) * cos($latTo) * cos($lonDelta);

        $angle = atan2(sqrt($a), $b);
        return $angle * $earthRadius;
    }

    function datalogics_Distance($lat1, $lon1, $lat2, $lon2, $unit = 'K')
    {

        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $dist = acos($dist);
        $dist = rad2deg($dist);
        $miles = $dist * 60 * 1.1515;
        $unit = strtoupper($unit);

        if ($unit == "K") {
            return ($miles * 1.609344);
        } else if ($unit == "N") {
            return ($miles * 0.8684);
        } else {
            return $miles;
        }
    }

}

