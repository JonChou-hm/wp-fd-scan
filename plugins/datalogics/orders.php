<?php
if ( ! defined( 'ABSPATH' ) ) exit; 
$datalogics_woo_page = '';
$datalogics_woo_type = 1;

if (isset($_SERVER['REQUEST_URI'])) {
    $uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
}


if(isset($uri) && (strpos( $uri, 'post.php') || strpos( $uri, 'edit.php') || strpos( $uri, 'admin.php'))) {

    if (isset($_GET)) {

        $id = '';
        if (isset($post)) {
            $id = $post->ID;
        }



        if (isset($_GET['post'])) {
            $id = sanitize_text_field(wp_unslash($_GET['post']));
        }

        if (isset($_GET['page']) && $_GET['page']=='wc-orders') {

            $datalogics_woo_type = 2;
            $datalogics_woo_page = 'orders';

            if (isset($_GET['action']) && $_GET['action']=='edit') {
                $datalogics_woo_page = 'edit';
                
            }
        } else if (isset($_GET['post_type']) && $_GET['post_type']=='shop_order') {

            $datalogics_woo_type = 1;
            $datalogics_woo_page = 'orders';

        }

        if (get_post_type($id) == "shop_order") {
            
            $datalogics_woo_page = 'edit';
            
        }

        add_action('admin_enqueue_scripts', 'datalogics_my_script_enqueue');

    }

}



//Load Scripts only on order pages!
function datalogics_my_script_enqueue() {

    global $datalogics_woo_page;

    $nonce = wp_create_nonce('datalogics_nonce');

    $path = 'admin.php?page=datalogics-settings';

    $settings_url = admin_url($path);    

    $settings = array();
    $settings['user_id'] = get_current_user_id();
    $token = get_option('datalogics_token', '');

    $datalogics_object_data = array(
        "print_link"=>datalogics_PRINT_URL,
        "token" => $token, 
        'ajax_url' => admin_url( 'admin-ajax.php' ), 
        "submit" => esc_html(__('Submit','datalogics')), 
        "cancel" => esc_html(__('Cancel', 'datalogics')),
        "iframe_url"=> datalogics_IFRAME,
        'nonce'       => $nonce,
        'admin_nonce' => wp_create_nonce('datalogics_admin_nonce'),
    );

    if($datalogics_woo_page == 'edit'){

        if (isset($_GET['post'])) {
            $post_data = sanitize_text_field(wp_unslash($_GET['post']));
        }

        if (isset($_GET['id'])){
            $id = sanitize_text_field(wp_unslash($_GET['id']));
        }

        $id = (isset($post_data) && $post_data!='') ? $post_data : $id;

        $order = new WC_Order( $id );

        $datalogics_object_data['order_data'] = $order->get_data();

    }    
    
    wp_enqueue_style('datalogics-plugin-style', plugins_url( '/css/style_admin.css', __FILE__ ), [],datalogics_version );
    wp_enqueue_script( 'datalogics-scripts',  plugins_url( '/js/scripts.js', __FILE__ ) , [],datalogics_version ,true);
    wp_localize_script( 'datalogics-scripts', 'datalogics_data', $datalogics_object_data);

    
}

//admin_print_scripts-edit.php



if (in_array($datalogics_woo_page,['edit','orders'])) {
   
    add_filter('admin_footer','datalogics_add_filter_shipping');

    function datalogics_add_filter_shipping() {

        ?>

        <div class="datalogics-dso-modal datalogics-iframe">
            <div class="datalogics-dso-bg"></div>
            <div class="datalogics-dso-con">                              
                <div class="datalogics-dso-con-box">                     
                    <div class="datalogics-dso-con-box-close"></div>  
                    <iframe src="" class="datalogics-iframe"></iframe>
                </div>
            </div>
        </div> 
        
        
        <div class="dso-modal dso-status-modal">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title"><?php echo esc_html__('Shipment Status', 'datalogics')?><span></span></div>
                <div class="dso-con-box"> 
                </div>
            </div>
        </div>

        <div class="dso-modal dso-send-modal">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title">
                    <div><?php echo esc_html__('Send Shipping', 'datalogics')?></div>
                    <span></span>
                </div>
                <div class="dso-con-box">
                <?php //datalogics_fields(1); ?>
                </div>
            </div>
        </div>

        <div class="dso-modal dso-bulk-send-modal">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title"><?php echo esc_html__('Bulk Shipment', 'datalogics')?><span></span></div>
                <div class="dso-con-box dso-con-box-bulk"> 
                    <div class="dso-con-box-bulk-orders">
                        <span></span>    
                        <?php echo esc_html(__('Orders where selected', 'datalogics'))?>
                        
                    </div>
                    <select>
                        <option value="1"><?php echo esc_html__( 'Regular', 'datalogics')?></option>
                        <option value="2"><?php echo esc_html__('Double', 'datalogics')?></option>
                        <option value="3"><?php echo esc_html__('Return', 'datalogics')?></option>
                    </select>
                    <button type="button" class="datalogics-dso-row-btn-bulk-send">
                        <?php echo esc_html(__('Send Shipment', 'datalogics'))?>
                    </button>    
                </div>
            </div>
        </div>

        <div class="dso-modal dso-bulk-cancel-modal">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title"><?php echo esc_html__('Bulk Cancel', 'datalogics')?><span></span></div>
                <div class="dso-con-box"> 
                </div>
            </div>
        </div>

        <div class="dso-modal dso-bulk-printing-modal">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title"><?php echo esc_html__('Bulk Printing', 'datalogics')?><span></span></div>
                <div class="dso-con-box">
                </div>
            </div>
        </div>

        <div class="dso-modal dso-error-modal datalogics-dso-error-modal-box">
            <div class="dso-bg"></div>
            <div class="dso-con">
                <div class="dso-con-title"><?php echo esc_html__('Error', 'datalogics')?><span></span></div>
                <div class="dso-con-box">
                    <div class="dso-error-modal-box">
                    </div>
                </div>
            </div>
        </div>

        <?php
        
    }

}




function datalogics_check_allowed_shipping($order_id){

    $passed = true;
    $current_shipping_options = [];

    $datalogics_shipping_options_enabled = get_option('datalogics_shipping_options_enabled','');
    if ($datalogics_shipping_options_enabled=="true" || $datalogics_shipping_options_enabled==1) {

        $datalogics_shipping_options_enabled = 1;        

        $current_shipping_options = get_option('datalogics_shipping_options', '');
        if ($current_shipping_options!='') {
            $passed = false;
            if (is_string($current_shipping_options)) {  
                $current_shipping_options = json_decode($current_shipping_options);
            }
        }

    }
    
    $order = wc_get_order($order_id);
    if (!$order) {
        if ($datalogics_shipping_options_enabled==1) {
            $passed = false;
        } else {
            $passed = true;
        }
        return ['passed'=>$passed, 'name'=>''];
    }

    $shipping_method_title =  $order->get_items( 'shipping' );
    foreach($shipping_method_title as $v) {

        if ($datalogics_shipping_options_enabled==1) {

            if (in_array($v['method_id'], $current_shipping_options)) {
                $name= $v['method_title'];
                $passed = true;
            }

        } else {

            $name = $v['method_title'];
            $passed = true;

        }

       
    }

    if (empty($shipping_method_title)) {

        $name = __('No shipping method selected','datalogics');
    }
    
    
    return ['passed'=>$passed, 'name'=>$name];

}






add_action( 'add_meta_boxes', 'datalogics_add_meta_boxes' );
if ( ! function_exists( 'datalogics_add_meta_boxes' ) )
{
    function datalogics_add_meta_boxes()
    {      
        global $post,$theorder, $datalogics_woo_page; 
        

        $id = '';
        if (is_object($post)) {
            $id = $post->ID;

        } else  if (is_object($theorder)) {
            $id = $theorder->get_id();

        } else if (isset($_GET['id'])){
            $id = sanitize_text_field(wp_unslash($_GET['id']));

        } elseif (isset($_GET['post'])){
            $id = sanitize_text_field(wp_unslash($_GET['post']));
        }         
        
               
        if($datalogics_woo_page == 'edit') {


            //var_dump('$datalogics_woo_page',$datalogics_woo_page,$id);
            

            $shipping_method = datalogics_check_allowed_shipping($id);
            if ($shipping_method['passed'] == false) {
                return;
            }
         

            // if ( $screen ) {
            //     var_dump($screen->id);
            // }

            $screen = 'shop_order';

            if (function_exists('wc_get_page_screen_id')) {
                //$screen = wc_get_page_screen_id( 'shop-order' );
            } else {
                //$screen = 'shop_order';
            }
            add_meta_box('datalogics_meta_fields', esc_html(__('Datalogics', 'datalogics'))   , 'datalogics_fields', $screen , 'side', 'core');
            
            $screen_check = get_current_screen();
            if ($screen_check->id=='woocommerce_page_wc-orders') {
                add_meta_box('datalogics_meta_fields', esc_html(__('Datalogics', 'datalogics'))   , 'datalogics_fields', $screen_check->id , 'side', 'core');
            }

            
            

        }
    }
}
if ( ! function_exists( 'datalogics_fields' ) )
{


    function datalogics_fields($post)
    {
        

        global $theorder;

        $order_data = new stdClass;

        
        
        if (is_object($theorder) && $theorder!='') {            
            $order_data = new stdClass;
            $order_data->ID = $theorder->get_id();        
        }

        if (is_object($post) && $post!='') {            
            $order_data = new stdClass;
            $order_data->ID = $post->ID;        
        }
        if (($order_data->ID=='' || $order_data->ID=='0') && isset($_GET['id']) && $_GET['id']!='') {
            $order_data = new stdClass;
            $order_data->ID = sanitize_text_field(wp_unslash($_GET['id']));

        }


        // if ($post_data!='' && !is_array($post_data) ) {
        //     $order_data = $post_data;
        // }

        // var_dump('iddddd');
        // var_dump($order_data->ID);

       
       

        $shipping_method = datalogics_check_allowed_shipping($order_data->ID);
        if ($shipping_method['passed']==false) {
            return;
        } 

  
        $shipment = get_post_meta( $order_data->ID, 'datalogics_shipping', true);

              
        if ($shipment=='') {

            $shipment = [];

        } else {      
            
            if (is_string($shipment)) {

                $shipment = json_decode($shipment,true);

            }

        }


        $order = wc_get_order( $order_data->ID );

        if ( ! $order ) {
            // Handle error gracefully
            error_log("Order not found: " . $order_data->ID);
            return;
        }

        $order = $order->get_data(); 

        

        $ncode_meta = get_post_meta($order_data->ID, 'datalogics_n_code', true);

        $platforms = [];
        $platforms_string = get_option('datalogics_platforms','');
        if ($platforms_string=='') {
            $platforms = json_decode($platforms_string, true);             
        }
      
        
        /*
        ?>   
        <div>
            <iframe src="<?php echo datalogics_IFRAME."/#/shipment/".$order_data->ID?>" class="datalogics-iframe"></iframe>
        </div>
        */
        ?>
        <div class="datalogics-shipping-box shipped" data-order-id="<?php echo esc_html($order_data->ID)?>">  
            <div style="display:none" class="datalogics_loader"></div>
            
            <div class="dsb-logo">
                <img src="<?php echo esc_html(plugins_url( '/images/datalogics.svg', __FILE__ ));?>">
            </div>


            <div class="datalogics-orders-colum" data-order-id="<?php echo esc_html($order_data->ID)?>"> 
                
                <div class="datalogics-shipping-orders-container dupe" style="display:none">
                    <div>
                        <span class="datalogics-dso-row-tracking-number"></span> 
                    </div>
                    <div>                                     
                        <button type="button" class="datalogics-dso-row-btn print <?php if (isset($shipment['printed'])) { echo 'printed'; }?>" data-label="">
                            <span><?php echo esc_html(__('Print Shipment', 'datalogics'))?></span>
                        </button> 
                        <button type="button" class="datalogics-dso-row-btn status datalogics_open_iframe" data-order-id="<?php echo esc_html($order_data->ID)?>">
                            <span><?php echo esc_html(__('Status Shipment', 'datalogics'))?></span>
                        </button>                        
                        <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                            <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                        </button> 
                        <button type="button" class="datalogics-dso-row-btn cancel" data-tracking-number="">
                            <span><?php echo esc_html(__('Cancel', 'datalogics'))?></span>
                        </button>  
                        <button type="button" class="datalogics-dso-row-btn send">
                            <?php echo esc_html(__('Send Shipment', 'datalogics'))?>
                        </button>                 
                    </div>
                </div>               
                <?php
                // var_dump($shipment);          
                if (
                    empty($shipment) ||
                    (
                        array_key_exists('tracking_number', $shipment) &&
                        ($shipment['tracking_number'] === '' || $shipment['tracking_number'] === null)
                    )
                ) {
                    
                    ?>
                    <div class="datalogics-shipping-orders-container">
                        <div class="datalogics-flex">
                            <button type="button" class="datalogics-dso-row-btn send">
                                <?php echo esc_html(__('Send Shipment', 'datalogics'))?>
                            </button>
                            <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                                <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                            </button>
                        </div>
                        <span class="datalogics-dso-row-method"><?php echo esc_html($shipping_method['name'])?></span> 
                        <?php 
                        if ($ncode_meta!='') {
                            $ncode_meta = explode("-", $ncode_meta);

                            if (count($ncode_meta) > 1) {
                                $platform_id = $ncode_meta[0];
                                $ncode_number = $ncode_meta[1];
                            } else {
                                $ncode_number = $ncode_meta[0];
                                $platform_id = get_post_meta($order_data->ID, 'datalogics_n_code_platform_id', true);
                            }

                            $platform_name = isset($platforms[$platform_id]) ? $platforms[$platform_id] : '';
                            ?>
                        <span class="datalogics-dso-row-ncode_details">
                            <?php echo esc_html($platform_name); ?>
                            <?php echo esc_html(__('ncode number', 'datalogics')); ?>: 
                            <?php echo esc_html($ncode_number); ?>
                        </span>
                        <?php
                        }
                        ?>                  
                    </div>
                    <?php 
                } else {    

                    $shipment['label_url'] = datalogics_PRINT_URL.''.$order_data->ID;
                    $status = get_post_meta($order_data->ID, 'datalogics_shipping_status', true);

                    
                    ?>
                        <div class="datalogics-shipping-orders-container">
                            <div>
                                <span class="datalogics-dso-row-tracking-number"><?php echo esc_html($shipment['tracking_number'])?></span>                                      
                            </div>
                            <?php
                            if ($status!='') {
                                ?>
                                <div>
                                    <span class="datalogics-dso-row-status"><?php echo esc_html($status); ?></span>
                                </div>
                                <?php
                            }
                            ?>
                            <div>
                                <button type="button" class="datalogics-dso-row-btn print <?php if (isset($shipment['printed'])) { echo 'printed'; }?>" data-label="<?php echo ($shipment['label_url']!='') ? esc_html($shipment['label_url']) : '';?>">
                                    <span><?php echo esc_html(__('Print Shipment', 'datalogics'))?></span>
                                </button>
                                <button type="button" class="datalogics-dso-row-btn status datalogics_open_iframe" data-order-id="<?php echo esc_html($order_data->ID)?>">
                                    <span><?php echo esc_html(__('Status Shipment', 'datalogics'))?></span>
                                </button>
                                                    
                                <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                                    <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                                </button>
                                <button type="button" class="datalogics-dso-row-btn cancel" data-tracking-number="<?php echo esc_html($shipment['tracking_number'])?>">
                                    <span><?php echo esc_html(__('Cancel', 'datalogics'))?></span>
                                </button>    
                            </div>
                            <span class="datalogics-dso-row-method"><?php echo esc_html($shipping_method['name'])?></span>     
                            <?php
                            if (!empty($shipment['ncode_details'])) {                            
                            ?>
                            <span class="datalogics-dso-row-ncode_details">
                                <?php echo esc_html($shipment['ncode_details']['ncode'])?> , <?php echo esc_html($shipment['ncode_details']['name'])?> , <?php echo esc_html($shipment['ncode_details']['address'])?>
                            </span>
                            <?php 
                            } else if ($ncode_meta!='') {
                                $ncode_meta = explode("-", $ncode_meta);

                                if (count($ncode_meta) > 1) {
                                    $platform_id = $ncode_meta[0];
                                    $ncode_number = $ncode_meta[1];
                                } else {
                                    $ncode_number = $ncode_meta[0];
                                    $platform_id = get_post_meta($order_data->ID, 'datalogics_n_code_platform_id', true);
                                }

                                $platform_name = isset($platforms[$platform_id]) ? $platforms[$platform_id] : '';
                                ?>
                            <span class="datalogics-dso-row-ncode_details">
                                <?php echo esc_html($platform_name); ?>
                                <?php echo esc_html(__('ncode number', 'datalogics')); ?>: 
                                <?php echo esc_html($ncode_number); ?>
                            </span>
                            <?php
                            }                            
                            ?>

                        </div>
                    <?php
                    
                } 
                ?>                
            </div>

            <?php /*
            
            <div class="dsb-con">
            
                <div class="datalogics-shipping-exist">
                <?php
                //Echo shipping number if exists

                if (
                    empty($datalogics_shipping) ||
                    (
                        array_key_exists('tracking_number', $datalogics_shipping) &&
                        ($datalogics_shipping['tracking_number'] === '' || $datalogics_shipping['tracking_number'] === null)
                    )
                ) {
                    ?>
                    <button class="datalogics_submit send" type="button"><?php echo esc_html(__('Submit', 'datalogics'));?></button>
                    <button class="datalogics_submit edit datalogics_open_iframe" type="button"><?php echo esc_html(__('Edit Shipment', 'datalogics'));?></button>
                    <?php


                } else {

                    $shipment = $datalogics_shipping; 
                    $tracking_number    = $shipment['tracking_number'];  
                    
                    if (isset($shipment['location_name'])) {
                        $location_name = $shipment['location_name'];
                    } else {
                        $location_name = '';
                    }  

                    if (!isset($shipment['platform_id'])) {
                        $shipment['platform_id'] = '';
                    }                                       
                    
                    $shipment['label_url'] = datalogics_PRINT_URL.''.$order_data->ID;
                    $label_url = $shipment['label_url'];

                   
                    
                    ?>
                    <div class="datalogics-shipping-exist-box" data-order-id="<?php echo esc_html($order_data->ID)?>">
                        <p class="datalogics-shipping-message">
                            <div class="datalogics_dsb-shipping-location"><?php echo esc_html($location_name)?></div>
                            <div class="datalogics_tracking_number_label"><?php echo esc_html(__('Your tracking number:', 'datalogics'))?></div>
                            <div class="datalogics_tracking_number"><?php echo esc_html($tracking_number)?></div>
                            
                        </p>
                        <button class="datalogics_check_status datalogics_open_iframe"  type="button" data-tracking-number="<?php echo esc_html($tracking_number)?>"><?php echo esc_html(__('Check Shipment Status', 'datalogics'));?></button>
                        <button class="datalogics_submit print_label" data-label="<?php echo esc_html($label_url)?>" type="button" data-tracking-number="<?php echo esc_html($tracking_number)?>"><?php echo esc_html(__('Print Label', 'datalogics'));?></button>
                        <button class="datalogics_submit cancel"  type="button" data-tracking-number="<?php echo esc_html($tracking_number)?>"><?php echo esc_html(__('Cancel Shipment', 'datalogics'));?></button>
                                                
                        
                    </div>
                <?php
                    
                }
                ?>
                </div>       

               
            </div>

            */
            ?>
        </div>      

     
        <?php

        



    }
}


if (!function_exists('datalogics_orders_column'))
{

    function datalogics_orders_column($columns)
    {
       
        $new_columns = array();
        foreach ($columns as $column_name => $column_info)
        {
            
            $new_columns[$column_name] = $column_info;
            if ('order_total' === $column_name)
            {
                $new_columns['datalogics_column'] = '
                            <div>
                            <div><img src="'. plugins_url( '/images/datalogics.svg', __FILE__ ) .'"></div>
                            <div>
                            <button type="button" class="datalogics-bulk send">
                                <span>' .esc_html(__('Bulk Shipments', 'datalogics')). '
                            </button> 
                            '. '<button type="button" class="datalogics-bulk print">
                                <span>' . esc_html(__('Bulk print Labels', 'datalogics')). '</span>
                            </button>' .'
                            <button type="button" class="datalogics-bulk cancel datalogics_open_iframe">
                                 <span>' . esc_html(__('Bulk cancel Shipments', 'datalogics')). '</span>
                            </button> 
                            </div>
                            <div>
                ';
            }
        }

        return $new_columns;
    }
    add_filter('manage_edit-shop_order_columns', 'datalogics_orders_column', 20);
    add_filter( 'manage_woocommerce_page_wc-orders_columns', 'datalogics_orders_column' );
}

if (!function_exists('datalogics_orders_column_populate')) {

    function datalogics_orders_column_populate_hpos($column,$order) {
        datalogics_orders_column_populate($column,$order);
    }
    function datalogics_orders_column_populate_legacy($column) {
        global $post;
        datalogics_orders_column_populate($column,$post);
    }

    function datalogics_orders_column_populate($column,$post)
    {

         
        

        $shipping_method = datalogics_check_allowed_shipping($post->ID);
        if ($shipping_method['passed'] == false) {
            return;
        }


        //$order = wc_get_order($post->ID);

        if ('datalogics_column' === $column) {      
            
            $shipment = get_post_meta($post->ID, 'datalogics_shipping', true);
            if ($shipment=='') {
                $shipment = [];
            } else {
                if (is_string($shipment)) {
                    $shipment = json_decode($shipment,true);
                }
            }

            $ncode_meta = get_post_meta($post->ID, 'datalogics_n_code', true);

            $platforms = [];
            $platforms_string = get_option('datalogics_platforms','');
            if ($platforms_string=='') {
                $platforms = json_decode($platforms_string, true);             
            }

            ?>
            <div class="datalogics-orders-colum" data-order-id="<?php echo esc_html($post->ID)?>"> 
                
                <div class="datalogics-shipping-orders-container dupe" style="display:none">
                    <div>
                        <span class="datalogics-dso-row-tracking-number"></span> 
                    </div>
                    <div>                                     
                        <button type="button" class="datalogics-dso-row-btn print" data-label="">
                            <span><?php echo esc_html(__('Print Shipment', 'datalogics'))?></span>
                        </button> 
                        <button type="button" class="datalogics-dso-row-btn status datalogics_open_iframe" data-order-id="<?php echo esc_html($post->ID)?>">
                            <span><?php echo esc_html(__('Status Shipment', 'datalogics'))?></span>
                        </button>                           
                        <button type="button" class="datalogics-dso-row-btn send">
                            <?php echo esc_html(__('Send Shipment', 'datalogics'))?>
                        </button>
                        <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                            <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                        </button> 
                        <button type="button" class="datalogics-dso-row-btn cancel" data-tracking-number="">
                            <span><?php echo esc_html(__('Cancel', 'datalogics'))?></span>
                        </button>                
                    </div>
                </div>               
                <?php
                if (!empty($shipment) && isset($shipment['tracking_number']) && $shipment['tracking_number']!='') {

                    $shipment['label_url'] = datalogics_PRINT_URL.''.$post->ID;
                    $status = get_post_meta($post->ID, 'datalogics_shipping_status', true);

                    
                    ?>
                        <div class="datalogics-shipping-orders-container">
                            <div>
                                <span class="datalogics-dso-row-tracking-number"><?php echo esc_html($shipment['tracking_number'])?></span>                                      
                            </div>
                            <?php
                            if ($status!='') {
                                ?>
                                <div>
                                    <span class="datalogics-dso-row-status"><?php echo esc_html($status); ?></span>
                                </div>
                                <?php
                            }
                            ?>
                            <div>                                  

                                <button type="button" class="datalogics-dso-row-btn print <?php if (isset($shipment['printed'])) { echo 'printed'; }?>" data-label="<?php echo ($shipment['label_url']!='') ? esc_html($shipment['label_url']) : '';?>">
                                    <span><?php echo esc_html(__('Print Shipment', 'datalogics'))?></span>
                                </button>
                                
                                <button type="button" class="datalogics-dso-row-btn status datalogics_open_iframe" data-order-id="<?php echo esc_html($post->ID)?>">
                                    <span><?php echo esc_html(__('Status Shipment', 'datalogics'))?></span>
                                </button>

                                <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                                    <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                                </button>
                                    
                                <button type="button" class="datalogics-dso-row-btn cancel" data-tracking-number="<?php echo esc_html($shipment['tracking_number'])?>">
                                    <span><?php echo esc_html(__('Cancel', 'datalogics'))?></span>
                                </button> 
                                    
                                                               
                            </div>
                            <span class="datalogics-dso-row-method"><?php echo esc_html($shipping_method['name'])?></span>                   
                            <?php
                            if (!empty($shipment['ncode_details'])) {                            
                            ?>
                            <span class="datalogics-dso-row-ncode_details">
                                <?php echo esc_html($shipment['ncode_details']['ncode'])?> , <?php echo esc_html($shipment['ncode_details']['name'])?> , <?php echo esc_html($shipment['ncode_details']['address'])?>
                            </span>
                            <?php 
                            } else if ($ncode_meta!='') {
                                $ncode_meta = explode("-", $ncode_meta);

                                if (count($ncode_meta) > 1) {
                                    $platform_id = $ncode_meta[0];
                                    $ncode_number = $ncode_meta[1];
                                } else {
                                    $ncode_number = $ncode_meta[0];
                                    $platform_id = get_post_meta($post->ID, 'datalogics_n_code_platform_id', true);
                                }

                                $platform_name = isset($platforms[$platform_id]) ? $platforms[$platform_id] : '';
                                ?>
                            <span class="datalogics-dso-row-ncode_details">
                                <?php echo esc_html($platform_name); ?>
                                <?php echo esc_html(__('ncode number', 'datalogics')); ?>: 
                                <?php echo esc_html($ncode_number); ?>
                            </span>
                            <?php
                            }                            
                            ?>

                        </div>
                    <?php
                    
                } else {
                    ?>
                    <div class="datalogics-shipping-orders-container">
                        <div class="datalogics-flex">
                            <button type="button" class="datalogics-dso-row-btn send">
                                <?php echo esc_html(__('Send Shipment', 'datalogics'))?>
                            </button>
                            <button type="button" class="datalogics-dso-row-btn edit datalogics_open_iframe">
                                <span><?php echo esc_html(__('Edit Shipment', 'datalogics'))?></span>
                            </button>
                        </div>
                        <span class="datalogics-dso-row-method"><?php echo esc_html($shipping_method['name'])?></span>                   
                        <?php 
                        if ($ncode_meta!='') {
                            $ncode_meta = explode("-", $ncode_meta);

                            if (count($ncode_meta) > 1) {
                                $platform_id = $ncode_meta[0];
                                $ncode_number = $ncode_meta[1];
                            } else {
                                $ncode_number = $ncode_meta[0];
                                $platform_id = get_post_meta($post->ID, 'datalogics_n_code_platform_id', true);
                            }

                            $platform_name = isset($platforms[$platform_id]) ? $platforms[$platform_id] : '';
                            ?>
                        <span class="datalogics-dso-row-ncode_details">
                            <?php echo esc_html($platform_name); ?>
                            <?php echo esc_html(__('ncode number', 'datalogics')); ?>: 
                            <?php echo esc_html($ncode_number); ?>
                        </span>
                        <?php
                        }
                        ?>
                    </div>
                    <?php 
                }
                ?>                
            </div>
            <?php
        }
    }
    add_action('manage_shop_order_posts_custom_column', 'datalogics_orders_column_populate_legacy');
    add_action('manage_woocommerce_page_wc-orders_custom_column', 'datalogics_orders_column_populate_hpos', 10, 2);
}




