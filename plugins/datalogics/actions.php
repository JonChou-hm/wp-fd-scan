<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

add_action( 'wp_ajax_datalogics_register', 'datalogics_register' );
function datalogics_register() {

    $nonce = '';

    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }

    if (  !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }
    
    $responseObject['success'] = 0;   

    $url = datalogics_REST_API.'/w_register';

    $data = [
        'firstname'=>(isset($_POST['datalogics_firstname'])) ? sanitize_text_field(wp_unslash($_POST['datalogics_firstname'])) : '',
        'lastname'=>(isset($_POST['datalogics_lastname'])) ?sanitize_text_field(wp_unslash($_POST['datalogics_lastname'])) : '',
        'company'=>(isset($_POST['datalogics_company'])) ?sanitize_text_field(wp_unslash($_POST['datalogics_company'])) : '',
        'vat'=>(isset($_POST['datalogics_vat_number'])) ?sanitize_text_field(wp_unslash($_POST['datalogics_vat_number'])) : '',
        'email'=>(isset($_POST['datalogics_email'])) ?sanitize_text_field(wp_unslash($_POST['datalogics_email'])) : '',
        'phone'=>(isset($_POST['datalogics_phone'])) ?sanitize_text_field(wp_unslash($_POST['datalogics_phone'])) : '',
        'datalogics'=>sanitize_text_field(wp_unslash(datalogics_ID)),
    ];

    $result = wp_remote_post($url,
        array(
            "headers" => [
                'Content-Type' => 'text/xml',
            ],
            "body" => wp_json_encode($data),
            "sslverify" => false,
            'timeout'     => 30,
        )
    );
    if(!is_wp_error($result)){

        $response = json_decode($result['http_response']->get_response_object()->body);


        if($response->success){

            $responseObject['success'] = 1;
            $responseObject['token'] = $response->token;

            update_option('datalogics_token',$response->token);

            datalogics_send_update_platform_settings();


            
        } else {

            $responseObject['msg'] = esc_html( __('Please contact plugin support', 'datalogics') );

        }


    }

    

    wp_send_json($responseObject);
    die;

}


add_action( 'wp_ajax_datalogics_validate_key', 'datalogics_validate_key' );
function datalogics_validate_key() {

    $nonce = '';

    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }

    if (  !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    $responseObject['success'] = 0;

    if (isset($_POST['token'])) {        

        $token = sanitize_text_field(wp_unslash($_POST['token']));

        update_option('datalogics_token',$token);
        
        if ($token!='') {     

            $url = datalogics_REST_API.'/w_validate_key';

            $data = [];
            $data['token']   = $token;
            $data['datalogics'] = datalogics_ID;
            if($data['token'] != ''){
                $result = wp_remote_post($url,
                    array(
                        "headers" => [
                            'Content-Type' => 'text/xml',
                        ],
                        "body" => wp_json_encode($data),
                        "sslverify" => false,
                        'timeout'     => 30,
                    )
                );

                //var_dump($result);
                if(!is_wp_error($result)){

                    $response = json_decode($result['http_response']->get_response_object()->body);


                    if (isset($response->payment_link)) {
                        $responseObject['payment_link'] = $response->payment_link;
                    }

                    if($response->success){


                        $responseObject['success'] = 1;
                        if (isset($response->products)) {
                            $responseObject['products'] = $response->products;
                        }                   

                        
                    }


                }

                datalogics_send_update_platform_settings();
            }
        }

    }

    wp_send_json($responseObject);
    die;

}

function datalogics_send_update_platform_settings() {

    $order_statuses = wc_get_order_statuses();
    $available_statues = [];
    foreach($order_statuses as $key=>$value){
        $available_statues[] = [
            $key => $value
        ];
    }
    
    $available_shipping_options = [];
    $shipping_options = WC()->shipping->load_shipping_methods();
    foreach($shipping_options as $shipping_option){
        $available_shipping_options[] = [
            $shipping_option->id => $shipping_option->method_title
        ];
    }


    $url = datalogics_REST_API.'/w_update_shipping_methods';

    $data = [];
    $data['token'] = get_option('datalogics_token','');
    $data['platform'] = [
        'available_statues'=>$available_statues,
        'available_shipping_options'=>$available_shipping_options,
    ];
    $data['url'] = get_option('siteurl');

    if($data['token'] != ''){
        $result = wp_remote_post($url,
            array(
                "headers" => [
                    'Content-Type' => 'text/xml',
                ],
                "body" => wp_json_encode($data),
                "sslverify" => false,
                'timeout'     => 30,
            )
        );

    }

}


add_action('wp_ajax_datalogics_update_shipment_data', 'datalogics_update_shipment_data');
function datalogics_update_shipment_data() {

    $nonce = '';

    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }

    if ( ! wp_verify_nonce($nonce, 'datalogics_admin_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    if ( ! current_user_can('edit_shop_orders') ) {
        wp_send_json_error('Insufficient permissions.');
        wp_die();
    }

    $responseObject['success'] = 0;

    if (isset($_POST['order_id'])) {

        $order_id = sanitize_text_field(wp_unslash($_POST['order_id']));

        if (isset($order_id) && $order_id!='') { 

            if (isset($_POST['shipment'])) {

                $responseObject['success'] = 1;

                $exist_datalogics_shipping = sanitize_text_field(wp_unslash($_POST['shipment']));

                ///var_dump($exist_datalogics_shipping);
                update_post_meta( $order_id, 'datalogics_shipping', $exist_datalogics_shipping);

            }

        }

    }

    wp_send_json($responseObject);
    die;

}




add_action( 'wp_ajax_datalogics_add_order', 'datalogics_add_order' );

function datalogics_add_order() {

    $nonce = '';

    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }

    if ( ! wp_verify_nonce($nonce, 'datalogics_admin_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    if ( ! current_user_can('edit_shop_orders') ) {
        wp_send_json_error('Insufficient permissions.');
        wp_die();
    }

    $responseObject['success'] = 0;

    if (isset($_POST['order_id'])) {    

        $token = get_option('datalogics_token','');
        $order_id = sanitize_text_field(wp_unslash($_POST['order_id'])); 

        // NEW2024
        $orders = explode(",",$order_id);        

        if ($token!='') {
            
            foreach($orders as $order_id) {            
            
                $added = datalogics_add_shipping($order_id);
                if ($added['success']==1) {
                    $responseObject['success'] = 1;
                }

            }
        }

    }

    wp_send_json($responseObject);
    die;

}


function datalogics_get_order_data($order_id) {

    $order                  = wc_get_order( $order_id );
    $order_data             = $order->get_data();

    $shipping_lines = array();
    foreach ($order->get_items('shipping') as $item_id => $shipping_item) {
        $shipping_lines[] = $shipping_item->get_data();
    }



    $order_data['shipping_lines'] = $shipping_lines;


    $order_data['line_items'] = [];
    foreach($order->get_items() as $key=>$item) {

        $item_data = $item->get_data();
        $product = [];

        if (!isset($item_data['sku']) || empty($item_data['sku'])) {
            $product = $item->get_product();
            $item_data['sku'] = $product ? $product->get_sku() : '';
        }

        if (!isset($item_data['weight']) || empty($item_data['weight'])) {

            $product = $item->get_product();
            $item_data['weight'] = $product ? $product->get_weight() : '';

        }

        $order_data['line_items'][$item->get_id()] = $item_data;
        //$order_data['line_items'][$item->get_id()]->sku = $item->sku;

        if (isset($item['meta_data']) && count($item['meta_data'])>0) {

            $order_data['line_items'][$item->get_id()]['meta_data'] = [];

            foreach($item['meta_data'] as $meta) {

                $order_data['line_items'][$item->get_id()]['meta_data'][] = $meta->get_data();

            }

        }
    }

    $meta_data_array = $order_data['meta_data'] ? array_map(function($meta) {
        return [
            'key' => $meta->key,
            'value' => $meta->value,
        ];
    }, $order->get_meta_data()) : [];
    
    $all_post_meta = get_post_meta($order_id);
    foreach ($all_post_meta as $key => $value) {
        $meta_data_array[] = [
            'key' => $key,
            'value' => is_array($value) && count($value) === 1 ? $value[0] : $value,
        ];
    }

    $order_data['meta_data'] = $meta_data_array;


    return $order_data;
}


function datalogics_add_shipping($order_id = 0, $govina = '', $comment = '',$auto=''){


    datalogics_send_update_platform_settings();


    $url                    = datalogics_REST_API.'/datalogics_add_orders';
    $data                   = array();

    $order_data = datalogics_get_order_data($order_id);
    //$meta_ncode = get_post_meta($order_id,'datalogics_n_code',true);
    //var_dump($order_data,$meta_ncode);

    $data['order'] = $order_data;
    $data['platform_id'] = 4;
    $data['token'] = get_option('datalogics_token', '');
    $data['url'] = get_option('siteurl');

      
    $result = wp_remote_post($url,
        array(
            "headers" => [
                'Content-Type' => 'text/xml',
            ],
            "body" => wp_json_encode($data),
            "sslverify" => false,
            'timeout'    => 30, 
        )
    );

    $result_data = [];


    if(!is_wp_error($result))
    {

        $result_array = json_decode($result['http_response']->get_response_object()->body,true);  
        
        if($result_array['success'])
        {
            $result_data['success'] = 1;

        }       


    } else {
        
    }
    
    return $result_array;
}


add_action('woocommerce_order_status_changed', 'datalogics_order_status_change', 10, 3);
function datalogics_order_status_change($order_id,$old_status,$new_status) {

    if(!in_array($new_status,['failed','cancelled'])){
        datalogics_add_shipping($order_id);

            
        $auto_delivery = get_option('datalogics_shipping_auto_create_delivery', '');
        if ($auto_delivery == 1) {

            $allowed_status = get_option('datalogics_shipping_order_status',[]);
            if (in_array('wc-'.$new_status,$allowed_status)) {

                $shipping_method = datalogics_check_allowed_shipping($order_id);
                if ($shipping_method['passed'] == true) {
                    datalogics_create_shipping_to_api($order_id);
                }

                
            }
            

        
        }
        
    }

}

function datalogics_get_cities_and_streets_data($json = false, $cities_only = false) {
    
    $data = array();

    if ( $cities_only ) {
        // Try transient cache first (24h)
        $cached = get_transient( 'datalogics_il_cities' );
        if ( $cached !== false ) {
            return $cached;
        }

        $url = add_query_arg(
            array(
                'resource_id' => '5c78e9fa-c2e2-4771-93ff-7f400a12f7ba',
                'limit'       => 2000,
            ),
            'https://data.gov.il/api/3/action/datastore_search'
        );
        $resp = wp_remote_get( $url, array( 'timeout' => 15, 'sslverify' => false ) );
        if ( ! is_wp_error( $resp ) ) {
            $body = json_decode( wp_remote_retrieve_body( $resp ), true );
            if ( ! empty( $body['result']['records'] ) ) {
                foreach ( $body['result']['records'] as $rec ) {
                    if ( ! empty( $rec['שם_ישוב'] ) ) {
                        $data[] = trim( $rec['שם_ישוב'] );
                    }
                }
                sort( $data );
                set_transient( 'datalogics_il_cities', $data, DAY_IN_SECONDS );
            }
        }
        return $data;
    }

    return $data;
}


function datalogics_update_locations() {

    $data = [];

    $url = datalogics_REST_API.'/w_get_shipping_stores';
    
    $data['token']   = get_option('datalogics_token', '');
    $data['version'] = 2;
    
    if($data['token'] != ''){
        $result = wp_remote_post($url,
            array(
                    "headers" => [
                        'Content-Type' => 'text/xml',
                    ],
                    "body" => json_encode($data),
                    "sslverify" => false,
                    'timeout'     => 30,
            )
        );
        if(!is_wp_error($result)){


            $response = json_decode($result['http_response']->get_response_object()->body);


            //var_dump($response);

            // if ( is_user_logged_in() ) {
            //     $current_user = wp_get_current_user();
            
            //     if ( in_array( 'administrator', (array) $current_user->roles ) ) {
            //         var_dump($datalogics_shipping_method_string);
            //     }

            // }

            if($response->success){
                
                if($response->success == 1){

                    $datalogics_shipping_method = get_option('datalogics_shipping_method',[]);

                    if (is_string($datalogics_shipping_method)) {
                        $datalogics_shipping_method = json_decode($datalogics_shipping_method,true);
                    }

                    //var_dump($datalogics_shipping_method);

                    $data = $response->data;
                    $locations = array();
                    foreach ($data as $platform_id=>$store_by_platform) {

                        $platform_passed = false;

                        foreach($datalogics_shipping_method as $esy) {


                            if (isset($esy['shipping_push_supplier']) &&                                 
                                $esy['shipping_push_supplier']==$platform_id) 
                            {                           


                                $platform_passed = true;

                            }

                        }

                        if ( $platform_passed==false) {
                            continue;
                        }

                        

                        if (!isset($locations[$platform_id]))
                        {
                            $locations[$platform_id] = [];
                        }

                        foreach($store_by_platform as $city_name=>$city_data) {

                            $json  = json_encode($city_data);
                            $array = json_decode($json, true);

                            $locations[$platform_id][$city_name] = $array;

                        }

                    }
                    // var_dump($locations);
                    if (!empty($locations)) {
                        // $locations = serialize($locations);
                        // update_option('datalogics_shipping_locations', $locations);
                        delete_option('datalogics_shipping_locations');
                        // var_dump($locations);
                        datalogics_save_shipping_locations($locations);
                    }

                    if (isset($response->platforms)) {
                        $platforms = $response->platforms;
                        update_option('datalogics_platforms', json_encode($platforms));
                    }

                }
            }


        }
    }



}



function datalogics_set_crons($schedules){

    $minutes = 30;

    if(!isset($schedules["datalogics_get_stores_cron"])){


        $schedules["datalogics_get_stores_cron"] = array(
            'interval' => $minutes * 60,
            'display' => sprintf(
                // translators: %d is the number of minutes between occurrences
                __('Once every %d minutes', 'datalogics'),
                $minutes
            )
        );
    }

    return $schedules;
}
add_filter('cron_schedules','datalogics_set_crons');


//Scheduling our hook
if (!wp_next_scheduled('datalogics_update_locations_schedule')) {
    wp_schedule_event( time(), 'datalogics_get_stores_cron', 'datalogics_update_locations_schedule' );
}
add_action ('datalogics_update_locations_schedule', 'datalogics_update_locations' );


// add_action('init', function () {

//     if (!wp_next_scheduled('datalogics_update_locations_schedule')) {
//         wp_schedule_event(time(), 'datalogics_get_stores_cron', 'datalogics_update_locations_schedule');
//     }

// });





function datalogics_get_matching_cities($search) {

    $list = datalogics_get_cities_and_streets_data();

    $matching_cities = array();

    foreach ($list as $item) {

        if (stripos($item['city'], $search) !== false && !in_array($item['city'],$matching_cities)) {
            $matching_cities[] = $item['city'];
        }
    }


    return $matching_cities;
}




add_action( 'wp_ajax_datalogics_log_print', 'datalogics_log_print' );

function datalogics_log_print(){

    $nonce = '';
    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }
    if ( ! wp_verify_nonce($nonce, 'datalogics_admin_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    if ( ! current_user_can('edit_shop_orders') ) {
        wp_send_json_error('Insufficient permissions.');
        wp_die();
    }

    $order_id = $_POST['order_id'];

    $datalogics_shipping = get_post_meta( $order_id, 'datalogics_shipping', true);                
    if ($datalogics_shipping=='') 
    {
        $datalogics_shipping = [];
    } else {
        if (is_string($datalogics_shipping)) {  
            $datalogics_shipping = json_decode($datalogics_shipping,true);
        }
    }   
    
    $datalogics_shipping['printed'] = true;
    update_post_meta( $order_id, 'datalogics_shipping', json_encode($datalogics_shipping) );
    

}



add_action( 'wp_ajax_datalogics_create_shipping', 'datalogics_create_shipping' );

function datalogics_create_shipping($order_id = 0, $govina = '', $comment = '',$auto=''){
    
  
    $nonce = '';
    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }
    if ( isset($_POST['datalogics_order_id']) ) {
        if ( ! wp_verify_nonce($nonce, 'datalogics_admin_nonce') ) {
            wp_send_json_error('Invalid nonce.');
            wp_die();
        }
        if ( ! current_user_can('edit_shop_orders') ) {
            wp_send_json_error('Insufficient permissions.');
            wp_die();
        }
    }

    if (isset($_POST['datalogics_order_id']) && $_POST['datalogics_order_id']!='') {
        $order_id = sanitize_text_field(wp_unslash($_POST['datalogics_order_id']));
    }


    $shipping_method = datalogics_check_allowed_shipping($order_id);

    if ($shipping_method == false) {

        if(isset($_POST['datalogics_order_id'])) {
            wp_send_json(['success' => 0,'msg' => 'Shipping method is not allowed']);
        } else {
            return 0;
        }

    }

    
    $datalogics_shipment_type = sanitize_text_field(wp_unslash($_POST['datalogics_shipment_type']));
    update_post_meta($order_id, 'datalogics_shipment_type', $datalogics_shipment_type);
    
    
    $result_array =datalogics_create_shipping_to_api($order_id);


    if(isset($_POST['datalogics_order_id'])) {



        wp_send_json($result_array);



    } else {
        
        return $result_array;
    }
}


function datalogics_create_shipping_to_api($order_id) {


    $url  = datalogics_REST_API.'/w_create_shipping';
    $data = array();
    $order_data             = datalogics_get_order_data($order_id);

    $data['order'] = $order_data;
    $data['token'] = get_option('datalogics_token', '');
    $data['settings'] = [];
    $data['url'] = get_option('siteurl');

    $result = 0;
    $result = wp_remote_post($url,
        array(
            "headers" => [
                'Content-Type' => 'text/xml',
            ],
            "body" => json_encode($data),
            "sslverify" => false,
            'timeout'    => 30, 
        )
    );

    $passed = false;

    $result_array = [];



    if(!is_wp_error($result))
    {

        $passed = true;

        $result_array = json_decode($result['http_response']->get_response_object()->body,true);


        if($result_array['success'])
        {

            if (isset($result_array['tracking_number']) && $result_array['tracking_number']!='') {
                $result_array['msg'] = '';
            }

            $exist_datalogics_shipping = json_encode( $result_array);

            update_post_meta( $order_id, 'datalogics_shipping', $exist_datalogics_shipping);

            //$result_array['label_url'] = datalogics_PRINT_URL.''.$order_id; 


            $datalogics_myaccount_tracking_email = get_option('datalogics_myaccount_tracking_email','');

            if ($datalogics_myaccount_tracking_email!='') {

                if (isset($result_array['tracking_number'])) {                

                    datalogics_send_tracking_email($order_id); 

                }
        
            }

            
        }

    } else {
        $result_array = false;
    }

    return $result_array;

}


add_action( 'wp_ajax_datalogics_cancel_shipping', 'datalogics_cancel_shipping' );

function datalogics_cancel_shipping($order_id = 0, $govina = '', $comment = ''){

    $nonce = '';
    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }
    if ( ! wp_verify_nonce($nonce, 'datalogics_admin_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    if ( ! current_user_can('edit_shop_orders') ) {
        wp_send_json_error('Insufficient permissions.');
        wp_die();
    }

    $url = datalogics_REST_API.'/w_cancel_shipping';
    $data = array();

    if($order_id==0 || $order_id==''){      

        $order_id = isset($_POST['datalogics_order_id']) ? sanitize_text_field(wp_unslash($_POST['datalogics_order_id'])) : '';
        $data['datalogics_tracking_number'] = isset($_POST['datalogics_tracking_number']) ? sanitize_text_field(wp_unslash($_POST['datalogics_tracking_number'])) : '';
        
    }
    else{
        $data['datalogics_tracking_number'] = '';
    }

    $result_array = [];

    if ($order_id!='') {

        $order                  = wc_get_order( $order_id );
        $order_data             = $order->get_data();
           

        $data['token'] = get_option('datalogics_token', '');
        $data['order'] = $order_data;
        $data['settings'] = [];
        $data['url'] = get_option('siteurl');
        $result = 0;


        
        // if (isset($datalogics_shipping['tracking_number']) && $datalogics_shipping['tracking_number']==$data['datalogics_tracking_number'])
        // {


            $result = wp_remote_post($url,
                array(
                    "headers" => [
                        'Content-Type' => 'text/xml',
                    ],
                    "body" => json_encode($data),
                    "sslverify" => false,
                    "timeout"=>60
                )
            );        

            if(!is_wp_error($result))
            {

                $result_array = $result['http_response']->get_response_object()->body;
                $result_array = json_decode($result_array,true);

               
                if($result_array['success'])
                {                   

                    $datalogics_shipping_update = [];

                    update_post_meta( $order_id, 'datalogics_shipping', $datalogics_shipping_update);                    

                }
            }

        //}

    }

    
    if(isset($_POST['datalogics_order_id']))
    {
        wp_send_json($result_array);

    } else {

        return $result;
    }
}


add_filter( 'woocommerce_email_classes', 'datalogics_filter_woocommerce_email_classes' );
function datalogics_filter_woocommerce_email_classes( array $email_classes ): array {

    //var_dump(dirname( __FILE__ ));
    
    require_once dirname( __FILE__ ) .'/'. 'class_wc_shipping_order_email.php';

    $email_classes['Datalogics_WC_Shipping_Order_Email'] = new Datalogics_WC_Shipping_Order_Email();   
    

    return $email_classes;
}

function datalogics_send_tracking_email($order_id) {
      
                
    //plugins_url(dirname( __FILE__ ))

    if ( file_exists( dirname( __FILE__ )  .'/../woocommerce/includes/emails/class-wc-email.php' ) ) {
        require_once dirname( __FILE__ )  .'/../woocommerce/includes/emails/class-wc-email.php';
    } else {
        //var_dump('not exist 2' );
    }

    // Include custom email class
    if ( file_exists( dirname( __FILE__ ) .'/class_wc_shipping_order_email.php' ) ) {
        require_once dirname( __FILE__ ) .'/class_wc_shipping_order_email.php';
    } else {
        //var_dump('not exist 2' );
    }

    // Check if the custom email class is defined
    if ( class_exists( 'Datalogics_WC_Shipping_Order_Email' ) ) {
        // Trigger the email
        $email = new Datalogics_WC_Shipping_Order_Email();
        $email->trigger($order_id);
    } else {
        //var_dump('not function' );
        // Handle the case where the class does not exist
        //error_log('DATALOGICS WC_Shipping_Order_Email class not found. Email not sent.');
    }

    

}


add_filter( 'update_post_metadata', function( $check, $object_id, $meta_key, $meta_value ) {

    // Already short-circuited; bail.
    if ( null !== $check ) {
        return $check;
    }


    if ( 'datalogics_shipping' == $meta_key ) {
                        
        if ( ! empty( $meta_value ) ) { 

            $datalogics_myaccount_tracking_email = get_option('datalogics_myaccount_tracking_email','');
            if ($datalogics_myaccount_tracking_email!='' && $datalogics_myaccount_tracking_email!='0') {

                if (is_string($meta_value)) {
                
                    $meta_value_array = json_decode($meta_value,true);
                } else {
                    $meta_value_array = $meta_value;
                }

                $shipment = get_post_meta( $object_id, 'datalogics_shipping', true); 

                if ($meta_value_array['tracking_number']!='' && $meta_value!=$shipment) { 
                
                    datalogics_send_tracking_email($object_id); 

                }

            }

        }

    }

    


    return $check;    

}, 10, 4 );   



add_action( 'wp_ajax_datalogics_get_locations', 'datalogics_get_locations' );
add_action( 'wp_ajax_nopriv_datalogics_get_locations', 'datalogics_get_locations' );

function datalogics_get_locations() {

    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'datalogics_nonce')) {
        wp_send_json_error(['message' => __('Invalid or missing security token.', 'datalogics')]);
        wp_die();
    }

    //$city = $_POST['city'];
    // $locations = unserialize(get_option('datalogics_shipping_locations'));
    // $locations = get_option('datalogics_shipping_locations');
    // if ($locations!='' && !is_array($locations)) {
    //     $locations = unserialize($locations);
    // }
    $locations = datalogics_get_shipping_locations();
    $existing_companies = get_option('datalogics_shipping_method', '');
    if (is_string($existing_companies)) {
        $existing_companies = json_decode($existing_companies,true);
    }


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
            unset($locations[$platform_id]);
        }


        

    }


    //wp_send_json($locations[$city]);
    wp_send_json($locations);
}






add_shortcode( 'datalogics_shipping_tracker', 'datalogics_shipping_tracker' );

function datalogics_shipping_tracker() {

    add_filter( 'body_class', 'datalogics_tracking_custom_body_class' );

    wp_enqueue_style(
        'datalogics-tracking-plugin-style', 
        plugins_url( '/css/tracking.css', __FILE__ ),
        array(),
        datalogics_version
    );

    ob_start();

    $nonce = wp_create_nonce('datalogics_nonce');

    ?>
    <script type="text/javascript">
        

        let admin_url = "<?php echo esc_url(admin_url( 'admin-ajax.php' ))?>";
        
        jQuery(document).ready(function(){

            let loader = jQuery(".datalogics_loader");


            jQuery(".tracking_cells_last").on("click",function(){

                let button = jQuery(this);
                let parent = button.closest(".tracking_cells");
                if (button.hasClass("open")) {

                    button.removeClass("open")
                    parent.next(".big").hide(0);

                } else {

                    button.addClass("open")
                    parent.next(".big").css("display","table-row");

                }

            })

            let tracking = '<?php if (isset($_GET['tracking'])) { echo esc_js($_GET['tracking']); }?>';
            let order = '<?php if (isset($_GET['order'])) { echo esc_js($_GET['order']); }?>';

            if (tracking!='' && order!='') {
                SearchTracking(order,tracking) ;
            }

            jQuery(".tracking-search-button").on("click",function(){

                let parent = jQuery(".tracking-search-box");
                let order_no = parent.find("#order_no").val();
                let shipping_no = parent.find("#shipping_no").val();       
                SearchTracking(order_no,shipping_no) ;        

            })



            function SearchTracking(order_no,shipping_no) {

                loader.show(1);  

                let parent = jQuery(".tracking-search-box");

                let postData = {
                    action : 'datalogics_track_shipping',
                    order_no : order_no,
                    shipping_no : shipping_no,
                    nonce : '<?php echo esc_js($nonce);?>'
                }

                jQuery.ajax(admin_url, {
                    type: 'POST',
                    data: postData,
                    success: function (data, status, xhr) {


                        loader.hide(0);

                        var result = data;                        

                        if (result.success == 1) {

                            parent.find(".tracking-search-box-result").show(0);
                            parent.find(".tracking-search-box-not-found").hide(0);                            
                            // parent.find(".tracking-search-box-result-order-title-id").text(order_no);
                            // parent.find(".tracking-search-box-result-order-title-name").text(result.firstname + ' ' + result.lastname);
                            // parent.find(".tracking-search-box-result-order-title-address").text(result.address1 + ' ' + result.address2 + ' ' + result.city);
                            // parent.find(".tracking-search-box-result-order-title-value").text(result.total);
                            // parent.find(".tracking-search-box-result-order-title-date").text(result.date);

                            
                            let history = parent.find(".tracking-history");
                            let history_box = history.find(".tracking-history-step.hidden")[0];

                            history.find(".tracking-history-step:not(.hidden)").remove();
                            history.find(".tracking-history-step.hidden").find(".tracking-history-date").text(result.date);

                            let lastStatus = '';                            
                            
                            for(let key in result.status) {

                                let history_box_clone = jQuery(history_box).clone();
                                history_box_clone.removeClass("hidden");
                                history_box_clone.find(".tracking-history-status").text(result.status[key].status)
                                history_box_clone.find(".tracking-history-date").text(result.status[key].date)
                                history.append(history_box_clone);

                                lastStatus = result.status[key].status

                            }

                            if (lastStatus=='') {
                                lastStatus = "<?php echo esc_html__('Order in the system','datalogics')?>";
                            }

                            parent.find(".tracking-search-box-result-order-status").text(lastStatus);

             
                        }
                        else {

                            parent.find(".tracking-search-box-result").hide(0);
                            parent.find(".tracking-search-box-not-found").show(0);
             
                        }

                        

                    },
                    error: function (jqXhr, textStatus, errorMessage) {
                        console.log(textStatus);
                    }
                });
            }

        })

        
    </script>

    <div class="tracking-box">        
        <div class="tracking-search">
            <div class="tracking-search-title">
                <?php echo esc_html__('Search for any package with your order number or shipping number.','datalogics')?>                
            </div>
            <div class="tracking-search-box">

                <div style="display:none" class="datalogics_loader"></div>
                <?php /*
                <div>
                    <label for="order_no"><?php echo esc_html__('Order No.','datalogics')?></label>
                    <input type="text" id="order_no">
                </div>
                */
                ?>
                <div>
                    <label for="shipping_no"><?php echo esc_html__('Shipping No.','datalogics')?></label>
                    <input type="text" id="shipping_no">
                </div>
                <div>
                    <button type="button" class="tracking-search-button"><?php echo esc_html__('Search','datalogics')?></button>
                </div>
                <div class="tracking-search-box-not-found">
                    <?php echo esc_html__('There is not shipping match your order number and shipping ID','datalogics')?>
                </div>
                <div class="tracking-search-box-result">
                    <?php /*
                    <div class="tracking-search-box-result-order">
                        <strong class="tracking-search-box-result-order-title">
                            <?php echo esc_html__('Order No.','datalogics')?>:
                            <span class="tracking-search-box-result-order-title-id"></span>                    
                        </strong>
                        <span class="tracking-search-box-result-order-status"></span>
                    </div>
                    <div class="tracking-search-box-result-details">
                        <div class="tracking-search-box-result-details-title">
                            <?php echo esc_html__('Shipping Details','datalogics')?>
                        </div>
                        <div class="tracking-search-box-result-details-box">
                            <div>
                                <div>
                                    <div><?php echo esc_html__('Recipient','datalogics')?>:</div>
                                    <div class="tracking-search-box-result-order-title-name"></div>
                                </div>
                                <div>
                                    <div><?php echo esc_html__('Delivery Address','datalogics')?>:</div>
                                    <div class="tracking-search-box-result-order-title-address"></div>
                                </div>
                                <div>
                                    <div><?php echo esc_html__('Order Placed','datalogics')?>:</div>
                                    <div class="tracking-search-box-result-order-title-date"></div>
                                </div>                                
                            </div>
                            <div>
                                <div>
                                    <div><?php echo esc_html__('Order Value','datalogics')?>:</div>
                                    <div class="tracking-search-box-result-order-title-value"></div>
                                </div>
                                <div>
                                    <div><?php echo esc_html__('No. of Items','datalogics')?>:</div>
                                    <div class="tracking-search-box-result-order-title-items">-</div>
                                </div>                               
     
                            </div>
                        </div>             
                    </div>
                    */?>

                    <div class="tracking-history">

                        <div><strong class="tracking-history-title"><?php echo esc_html__('Order History','datalogics')?></strong></div>
                        <div class="tracking-history-step tracking-history-step1 hidden">
                            <span class="tracking-history-icon"></span>
                            <span class="tracking-history-box">
                                <strong class="tracking-history-status"><?php echo esc_html__('Order in the system','datalogics')?></strong>
                                <span class="tracking-history-date"></span>
                            </span>                            
                        </div>

                    </div>
                </div>

            </div>
        </div>
        <?php
        
        
        if (get_current_user_id()>0) {

            $args = array(
                'customer_id' => get_current_user_id(),
                'limit' => 10,
                //'return' => 'ids',
                'meta_query' => array(
                    array(
                        'key' => 'datalogics_shipping',
                        'value' => '',
                        'compare' => '!=',
                    ),
                ),
            );
            
            $query = new WC_Order_Query( $args );
            $orders = $query->get_orders();

            if (count($orders)>0) {
            ?>
            <h2 class="tracking-orders-list"><?php echo esc_html__('My Orders List','datalogics')?></h1>               
            <div class="shipping-number">
                <?php
                $counter = 0;           
                
                foreach( $orders as $order ) {

                    if ((int) $order->get_customer_id() === get_current_user_id()) {

                        $order = $order->get_data();

                        $counter++;

                        if ($counter==1) {
                        ?>
                        <div class="tracking_header">
                            <div><?php echo esc_html__('Order Number','datalogics')?></div>
                            <div><?php echo esc_html__('Customer Name','datalogics')?></div>
                            <div><?php echo esc_html__('Customer Address','datalogics')?></div>
                            <div><?php echo esc_html__('Order Value','datalogics')?></div>
                            <div><?php echo esc_html__('Order Date','datalogics')?></div>
                            <div><?php echo esc_html__('Tracking Number','datalogics')?></div>
                            <div><?php echo esc_html__('Status','datalogics')?></div>
                            <div></div>                    
                        </div>
                        <?php
                        }

                        $tracking = '';
                        $order_tracking_status = '';
                        $final_status = __('Order in the system','datalogics');
                        



                        foreach($order['meta_data'] as $meta) {
                            

                            $meta = (array)$meta;
                            $meta = end($meta);

                            if ($meta['key']=='datalogics_shipping') {

                                $data = json_decode($meta['value']); 
                                $tracking = $data->tracking_number;

                            }   
                            
                            if ($meta['key']=='datalogics_shipping_status') {
                                $order_tracking_status = $meta['value'];
                                if ($order_tracking_status=='') {

                                    $order_tracking_status = json_decode($order_tracking_status,true);
                                    foreach($order_tracking_status as $status) {
                                        
                                        $final_status = $status['status'];

                                    }

                                }
                            }


                            
                        }

                        ?>
                        <div class="tracking_cells">
                            <div>#<?php echo esc_html($order['id'])?> </div>
                            <div>
                                <?php echo esc_html(($order['shipping']['first_name']!='') ? $order['shipping']['first_name'] : $order['billing']['first_name']) ?> 
                                <?php echo esc_html(($order['shipping']['last_name']='') ? $order['shipping']['last_name'] : $order['billing']['last_name']) ?>
                                <?php echo esc_html(($order['shipping']['company']!='') ? $order['shipping']['company'] : $order['billing']['company']) ?> 
                            </div>
                            <div>
                                <?php echo esc_html(($order['shipping']['address_1']!='') ? $order['shipping']['address_1'] : $order['billing']['address_1']) ?> 
                                <?php echo esc_html(($order['shipping']['address_2']!='') ? $order['shipping']['address_2'] : $order['billing']['address_2']) ?>
                                <?php echo esc_html(($order['shipping']['city']!='') ? $order['shipping']['city'] : $order['billing']['city']) ?> 
                            </div>
                            <div><?php echo esc_html($order['total'])?> </div>
                            <div><?php echo esc_html(date("Y-m-d",strtotime($order['date_modified'])))?></div>
                            <div>
                            <?php if ($tracking!='') {
                                ?>                        
                                <?php echo esc_html($tracking)?>
                                <?php
                            } else  {
                                ?>
                                <?php echo esc_html__('No tracking yet','datalogics')?>
                                <?php
                            }                        
                            ?>
                            </div>
                            <div><span class="tracking-last-status"><?php echo esc_html($final_status); ?></span></div>
                            <div class="tracking_cells_last"></div>                    
                        </div>
                        <div class="tracking_cells big">
                            <div>
                                <div><strong class="tracking-history-title"><?php echo esc_html__('Order History','datalogics')?></strong></div>
                                <div class="tracking-history-step tracking-history-step1">
                                    <span class="tracking-history-icon"></span>
                                    <span class="tracking-history-box">
                                        <strong class="tracking-history-status"><?php echo esc_html__('Order in the system','datalogics')?></strong>
                                        <span class="tracking-history-date"><?php echo esc_html(date("Y-m-d H:i",strtotime($order['date_modified'])))?></span>
                                    </span>                            
                                </div>
                                <?php
                                if (is_array($order_tracking_status)) {

                                    foreach($order_tracking_status as $status) {
                                        
                                        ?>
                                        <div class="tracking-history-step tracking-history-step1">
                                            <span class="tracking-history-icon"></span>
                                            <span class="tracking-history-box">
                                                <strong class="tracking-history-status"><?php echo esc_html($status['status'])?></strong>
                                                <span class="tracking-history-date"><?php echo esc_html(date("Y-m-d H:i",strtotime($status['date'])))?></span>
                                            </span>                            
                                        </div>
                                        <?php

                                    }

                                }
                                ?>
                            </div>
                            <div></div>
                            <div></div>
                            <div></div>
                            <div></div>
                            <div></div>
                            <div></div>
                            <div>
                                &nbsp;<br>
                                &nbsp;<br>
                                &nbsp;<br>
                                &nbsp;<br>
                                &nbsp;<br>
                                &nbsp;<br>
                            </div>
                        </div>
                        <?php

                    }
                    
                }
                ?>            
            </div>
            <?php 
            }
        }
        ?>
    </div>        
        
    <?php

    return ob_get_clean();

}


function datalogics_tracking_custom_body_class($classes) {
    $classes[] = 'datalogics-tracking';
    return $classes;
}



add_action( 'wp_ajax_datalogics_track_shipping', 'datalogics_track_shipping' );
add_action( 'wp_ajax_nopriv_datalogics_track_shipping', 'datalogics_track_shipping' );

function datalogics_track_shipping()
{

    $nonce = '';
    if (isset($_POST['nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
    }
    if (  !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    $returnJsonData=true;
    if (isset($_POST['datalogics_return_json'])) {
        $returnJsonData = sanitize_text_field(wp_unslash($_POST['datalogics_return_json']));
    }
    

    $resultObject = [
        'success' => 0
    ];
    $order_id    = isset($_POST['order_no']) ? sanitize_text_field(wp_unslash($_POST['order_no'])) : '';
    $shipping_id = isset($_POST['shipping_no']) ? sanitize_text_field(wp_unslash($_POST['shipping_no'])) : '';
    


    $url = 'https://connect.datalogics.co.il/rest/w_get_shipping_status';


    $data['token']    = get_option('datalogics_token', '');
    $data['order_id'] = $order_id;
    $data['tracking_number'] = $shipping_id;

    $result = wp_remote_post($url,
        array(
            "headers" => [
                'Content-Type' => 'text/xml',
            ],
            "body" => json_encode($data),
            "sslverify" => false,
            'timeout'    => 30, 
        )
    );

    

    if(!is_wp_error($result))
    {


        $result_array = json_decode($result['http_response']->get_response_object()->body,true);

        // var_dump($result_array);

       
        if($result_array['success'])
        {
            

            // $order                  = wc_get_order( $order_id );
            // if (is_object($order)) {

            //     $order             = $order->get_data();
                
            //     if ($order['id']>0) {


                    // $datalogics_shipping = get_post_meta( $order_id, 'datalogics_shipping', true);                
                    // if ($datalogics_shipping=='') 
                    // {
                    //     $datalogics_shipping = [];
                    // } else {
                    //     if (is_string($datalogics_shipping)) {  
                    //         $datalogics_shipping = json_decode($datalogics_shipping,true);
                    //     }
                    // }         
                    

                    // $tracking_number = '';

                    // if (!empty($datalogics_shipping)) {
                    //     $tracking_number = $datalogics_shipping['tracking_number'];
                    // } else {
                         $tracking_number = $shipping_id;
                    // }


                    // $tracking = '';
                    $order_tracking_status = [];
                    $order_tracking_status = $result_array['data'];
                    
                    $tracking    = $tracking_number;
                  
                    $resultObject = ['success'=>0];
                    //if ($tracking==$shipping_id && $tracking!='' && $shipping_id!='') {

                        $resultObject = [
                            'success' => 1,
                            'tracking_number' => $tracking,
                            'status'=> $order_tracking_status,
                            // 'firstname' =>  ($order['shipping']['first_name']!='') ? $order['shipping']['first_name'] : $order['billing']['first_name'],
                            // 'lastname' => ($order['shipping']['last_name']='') ? $order['shipping']['last_name'] : $order['billing']['last_name'],
                            // 'company' => ($order['shipping']['company']!='') ? $order['shipping']['company'] : $order['billing']['company'],
                            // 'address1' => ($order['shipping']['address_1']!='') ? $order['shipping']['address_1'] : $order['billing']['address_1'],
                            // 'address2' => ($order['shipping']['address_2']!='') ? $order['shipping']['address_2'] : $order['billing']['address_2'],
                            // 'city' => ($order['shipping']['address_2']!='') ? $order['shipping']['address_2'] : $order['billing']['address_2'],
                            // 'total' => $order['total'],
                            // 'date' => gmdate("Y-m-d", strtotime($order['date_created'])),
                            'data'=> $result_array['data'],

                        ];

                    //} 
 

                    if ($returnJsonData==true) {

                        wp_send_json($resultObject);
                        die;

                    }
                    

                //}

            //}

        }

    } 


    if ($returnJsonData==true) {

        $resultObject = [
            'success' => 0
        ];

        wp_send_json([]);
        die;
        
    }

    return $resultObject;
}


add_action( 'wp_ajax_datalogics_get_close_locations', 'datalogics_get_close_locations' );
add_action( 'wp_ajax_nopriv_datalogics_get_close_locations', 'datalogics_get_close_locations' );



function datalogics_get_close_locations() {

    // Check if nonce is valid
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if ( !wp_verify_nonce($nonce, 'datalogics_nonce') ) {
        wp_send_json_error('Invalid nonce.');
        wp_die();
    }

    // Sanitize lat and long values
    $mylat = isset($_POST['lat']) ? floatval($_POST['lat']) : 0;
    $mylong = isset($_POST['long']) ? floatval($_POST['long']) : 0;

    if ( $mylat === 0 || $mylong === 0 ) {
        wp_send_json_error('Missing or invalid latitude/longitude.');
        wp_die();
    }

    // Get shipping locations
    $locations_by_platform = datalogics_get_shipping_locations();

    $existing_companies = get_option('datalogics_shipping_method',[]);
    if (is_string($existing_companies)) {
        $existing_companies = json_decode($existing_companies,true);
    }

    $locations_by_km = [];

    foreach ($locations_by_platform as $platform_id => $locations) {

        $company_exist_check = false;

        if ( isset($existing_companies) && is_array($existing_companies) ) {

            foreach($existing_companies as $exist_company) {

                if ( $exist_company['shipping_push_supplier'] == $platform_id ) {
                    $company_exist_check = true;
                    break;
                }
            }
        }

        // Skip if the company does not exist in the options
        if ( !$company_exist_check ) {
            continue;
        }

        foreach ($locations as $city => $values) {

            foreach ($values as $key => $value) {

                $deslat = (float) $value['latitude'];
                $deslong = (float) $value['longitude'];

                // Calculate distance
                $distance = datalogics_Distance($mylat, $mylong, $deslat, $deslong);
                $distance = number_format((float) $distance, 2, '.', '');

                ob_start();
                ?>
                <div class="datalogics_pickup_checkout_mid_list_row list-icon list-icon17" data-platform-id="<?php echo esc_attr($platform_id); ?>" data-ncode="<?php echo esc_attr($value['n_code']); ?>"
                    onclick="setLocation('<?php echo esc_attr($deslat); ?>','<?php echo esc_attr($deslong); ?>')">
                    <div>
                        <span class="list-marker-icon"></span>
                    </div>
                    <div>
                        <strong><?php echo esc_html($value['name']); ?> (<?php echo esc_html($distance); ?> <?php echo esc_html__('km','datalogics'); ?>)</strong><br>
                        <?php echo esc_html($value['street']); ?> <?php echo esc_html($value['house']); ?>, <?php echo esc_html($value['city']); ?>.<br>
                        <?php if (!is_array($value['remarks']) && !empty($value['remarks'])) { ?>
                            <?php echo esc_html($value['remarks']); ?>
                        <br>
                        <?php } ?> 
                        <button class="button" onclick="selectLocation('<?php echo esc_attr(str_replace('"','',$value['name'])); ?>','<?php echo esc_attr($value['street']); ?>','<?php echo esc_attr($value['house']); ?>','<?php echo esc_attr($value['city']); ?>','<?php echo esc_attr($value['n_code']); ?>','<?php echo esc_attr($platform_id); ?>')"><?php echo esc_html__('Choose Location', 'datalogics'); ?></button>
                    </div>
                </div>
                <?php
                // Save output and store by distance
                $locations_by_km[$distance] = ob_get_clean();
            }
        }
    }

    // Sort locations by distance
    ksort($locations_by_km);

    // Limit to top 20 locations
    $limit = 20;
    $counter = 0;

    foreach ($locations_by_km as $location) {
        echo ($location);
        $counter++;
        if ($counter >= $limit) {
            break;
        }
    }

    return;
}




add_action( 'woocommerce_product_options_inventory_product_data', 'datalogics_optical_woocommerce_product_custom_fields' );




function datalogics_optical_woocommerce_product_custom_fields () {

    global $woocommerce, $post;

    $datalogics_pickup_allowed = 'datalogics_pickup_allowed';

    echo '<div class="product_custom_field">';

    $options = [
        ''=>__('Choose', 'datalogics'),
        '0'=>__('Yes', 'datalogics'),
        '1'=>__('No', 'datalogics')
    ];

    $value = get_post_meta( $post->ID, $datalogics_pickup_allowed, true );

    woocommerce_wp_select(array(
        'id' => $datalogics_pickup_allowed,
        'label' => __('Datalogics Available for pickup locations?', 'datalogics'),
        'options' => $options, //this is where I am having trouble
        'value' => $value,
    ));


    echo '</div>';

}

add_action( 'woocommerce_process_product_meta', 'datalogics_pickup_woocommerce_product_custom_fields_save' );

function datalogics_pickup_woocommerce_product_custom_fields_save($post_id)
{
    $datalogics_pickup_allowed = 'datalogics_pickup_allowed';

    if (isset($_POST[$datalogics_pickup_allowed])) {
        $woocommerce_custom_product_text_field = sanitize_text_field(wp_unslash($_POST[$datalogics_pickup_allowed]));
        update_post_meta($post_id, $datalogics_pickup_allowed, esc_attr($woocommerce_custom_product_text_field));
    }

}


function datalogics_add_custom_information_to_order_email($order, $sent_to_admin, $plain_text, $email) {

    $ncode_platform_id = get_post_meta($order->get_id(), 'datalogics_n_code_platform_id',true);

    $datalogics_n_code = get_post_meta($order->get_id(), 'datalogics_n_code',true);

    $ncode_ex = explode("-",$datalogics_n_code);    
    
    if (count($ncode_ex)==2) {
        $datalogics_n_code = $ncode_ex[1];
        $ncode_platform_id = $ncode_ex[0];
    } 


    $ncode_list = datalogics_get_shipping_locations();
                       
    if (isset($ncode_list)) {  
        $ncode_list_pass = false;
        foreach ($ncode_list as $platform_id => $locations){ 
            if (!empty($locations)) {
                $ncode_list_pass = true; 
                break; 
            }
        }
        if ($ncode_list_pass==true) {

            foreach ($ncode_list as $platform_id => $locations){                                                        
                foreach ($locations as $values){
                    foreach($values as $value) {

                        if($value['n_code']==$datalogics_n_code && $platform_id==$ncode_platform_id) {

                            // Display the custom information in the email template
                            echo '<h2>'.esc_html__('Custom Information:','datalogics').'</h2>';
                            echo '<p>';
                            echo esc_html__('Pick your order from pickup location:','datalogics');
                            echo esc_html($value['name'] .', '.$value['city'].', '.$value['street']);
                            if (isset($value['remarks'])) {
                                echo esc_html('<br>' . $value['remarks']);
                            }
                            echo '</p>';

                        }
                    }
                }
            }
        }
    }

}
add_action('woocommerce_email_after_order_table', 'datalogics_add_custom_information_to_order_email', 10, 4);



















add_action('rest_api_init', 'datalogics_register_locations_endpoint');

function datalogics_register_locations_endpoint() {
    register_rest_route('datalogics/v1', '/get-locations', array(
        'methods' => 'GET',
        'callback' => 'datalogics_get_locations_callback',
        'permission_callback' => '__return_true',
    ));
}

function datalogics_get_locations_callback($request) {
    $ncode_list = datalogics_get_shipping_locations();
    if (empty($ncode_list)) {
        datalogics_update_locations();
        $ncode_list = datalogics_get_shipping_locations();
    }

    $existing_companies = get_option('datalogics_shipping_method', []);
    if (is_string($existing_companies)) {
        $existing_companies = json_decode($existing_companies, true);
    }

    $final_ncode_list = [];
    foreach ($ncode_list as $platform_id => $locations) {
        $company_exist_check = false;
        if (is_array($existing_companies)) {
            foreach ($existing_companies as $exist_company) {
                if ($exist_company['shipping_push_supplier'] == $platform_id) {
                    $company_exist_check = true;
                }
            }
        }
        if ($company_exist_check == false) {
            continue;
        }

        foreach ($locations as $city => $values) {
            foreach ($values as $value) {
                $value['n_code'] = isset($value['n_code']) ? $value['n_code'] : '';
                if (empty($value['n_code'])) {
                    continue;
                }
                $value['city'] = isset($value['city']) ? $value['city'] : '';
                $value['street'] = isset($value['street']) ? $value['street'] : '';
                $value['house'] = isset($value['house']) ? $value['house'] : '';
                $value['name'] = isset($value['name']) ? $value['name'] : '';
                $value['platform_id'] = $platform_id;

                if (empty($value['name'])) {
                    continue;
                }

                $final_ncode_list[] = $value;
            }
        }
    }

    return rest_ensure_response(array('locations' => $final_ncode_list));
}




add_action('wp_enqueue_scripts', 'datalogics_enqueue_checkout_scripts');

function datalogics_enqueue_checkout_scripts() {
    if (is_checkout()) {
        wp_enqueue_script(
            'datalogics-checkout',
            plugin_dir_url(__FILE__) . 'assets/js/datalogics-checkout.js',
            array(
                'react', 
                'react-jsx-runtime',
                'wp-i18n', 
                'wp-components', 
                'wc-blocks-components',
                'wc-blocks-checkout', 
                'wc-blocks-data-store', 
                'wc-blocks-registry',
                'wp-element',
                'wp-hooks',
                'wp-data',  
                'jquery'
            ),
            '1.0.54',
            true
        );

        wp_localize_script(
            'datalogics-checkout',
            'datalogics_params',
            array(
                'ajax_url' => home_url('/wp-json/datalogics/v1/get-locations'),
            )
        );
        wp_enqueue_style(
            'datalogics-checkout',
            plugin_dir_url(__FILE__) . 'assets/css/datalogics-checkout.css',
            array(),
            '1.0.53'
        );

        // Auto Address feature
        if ( get_option('datalogics_auto_address', '') == '1' ) {
            wp_enqueue_script(
                'datalogics-auto-address',
                plugin_dir_url(__FILE__) . 'assets/js/datalogics-auto-address.js',
                array('jquery'),
                datalogics_version,
                true
            );
            wp_localize_script(
                'datalogics-auto-address',
                'datalogics_auto_address_params',
                array(
                    'ajax_url'          => admin_url('admin-ajax.php'),
                    'nonce'             => wp_create_nonce('datalogics_auto_address_nonce'),
                    'street_nonce'      => wp_create_nonce('datalogics_nonce'),
                    'msg_invalid_city'  => esc_html(__('Please select a valid city from the list', 'datalogics')),
                    'msg_invalid_street'=> esc_html(__('Please select a valid street from the list', 'datalogics')),
                    'msg_validating'    => esc_html(__('Validating address...', 'datalogics')),
                    'msg_error'         => esc_html(__('Address validation failed. Please try again.', 'datalogics')),
                    'msg_city_not_found'=> esc_html(__('City not found in Israeli address database', 'datalogics')),
                    'msg_street_not_found' => esc_html(__('Street not found in the selected city\'s address database', 'datalogics')),
                )
            );
            wp_enqueue_style(
                'datalogics-auto-address',
                plugin_dir_url(__FILE__) . 'assets/css/datalogics-auto-address.css',
                array(),
                datalogics_version
            );
        }
    }
}

/* ============================================================
   Auto Address — Israeli Gov API helpers
   ============================================================ */

/**
 * Shared helper: validate city + street against data.gov.il.
 * Returns array( 'valid' => bool, 'message' => string ).
 */
function datalogics_check_il_address( $city, $street ) {
    $base = 'https://data.gov.il/api/3/action/datastore_search';

    // Step 1: find the city in the localities dataset
    $city_url = add_query_arg(
        array(
            'resource_id' => '5c78e9fa-c2e2-4771-93ff-7f400a12f7ba',
            'q'           => $city,
            'limit'       => 10,
        ),
        $base
    );
    $city_resp = wp_remote_get( $city_url, array( 'timeout' => 15, 'sslverify' => false ) );
    if ( is_wp_error( $city_resp ) ) {
        return array( 'valid' => false, 'message' => __( 'Could not validate address. Please try again.', 'datalogics' ) );
    }
    $city_body = json_decode( wp_remote_retrieve_body( $city_resp ), true );
    $city_code = null;
    if ( ! empty( $city_body['result']['records'] ) ) {
        foreach ( $city_body['result']['records'] as $rec ) {
            if ( isset( $rec['שם_ישוב'] ) && trim( $rec['שם_ישוב'] ) === trim( $city ) ) {
                $city_code = $rec['סמל_ישוב'];
                break;
            }
        }
    }
    if ( ! $city_code ) {
        return array(
            'valid'   => false,
            /* translators: %s: city name */
            'message' => sprintf( __( 'City "%s" was not found in the Israeli address database.', 'datalogics' ), $city ),
        );
    }

    // Step 2: verify street using shared street search helper (updated resources)
    $candidate_streets = datalogics_il_street_search( $city, $street );
    $street_found      = false;
    $street_trimmed    = trim( $street );
    foreach ( $candidate_streets as $candidate_street ) {
        if ( trim( $candidate_street ) === $street_trimmed ) {
            $street_found = true;
            break;
        }
    }
    if ( ! $street_found ) {
        return array(
            'valid'   => false,
            /* translators: %1$s: street name, %2$s: city name */
            'message' => sprintf( __( 'Street "%1$s" was not found in "%2$s" in the Israeli address database.', 'datalogics' ), $street, $city ),
        );
    }

    return array( 'valid' => true, 'message' => '' );
}

/* ---- AJAX: city search ---- */
add_action( 'wp_ajax_datalogics_auto_address_cities',        'datalogics_auto_address_cities' );
add_action( 'wp_ajax_nopriv_datalogics_auto_address_cities', 'datalogics_auto_address_cities' );
function datalogics_auto_address_cities() {
    $q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    if ( strlen( $q ) < 2 ) {
        wp_send_json( array() );
        wp_die();
    }
    $url = add_query_arg(
        array(
            'resource_id' => '5c78e9fa-c2e2-4771-93ff-7f400a12f7ba',
            'q'           => $q,
            'limit'       => 10,
        ),
        'https://data.gov.il/api/3/action/datastore_search'
    );
    $resp = wp_remote_get( $url, array( 'timeout' => 10, 'sslverify' => false ) );
    if ( is_wp_error( $resp ) ) {
        wp_send_json( array() );
        wp_die();
    }
    $body   = json_decode( wp_remote_retrieve_body( $resp ), true );
    $cities = array();
    if ( ! empty( $body['result']['records'] ) ) {
        foreach ( $body['result']['records'] as $rec ) {
            if ( ! empty( $rec['שם_ישוב'] ) ) {
                $cities[] = array(
                    'name' => trim( $rec['שם_ישוב'] ),
                    'code' => isset( $rec['סמל_ישוב'] ) ? intval( $rec['סמל_ישוב'] ) : 0,
                );
            }
        }
    }
    wp_send_json( $cities );
    wp_die();
}

/* ============================================================
   Shared core: resolve city name → city code, then search streets.
   Used by both datalogics_shipping.js and datalogics-auto-address.js.
   ============================================================ */
function datalogics_il_street_search( $city, $search ) {
    $base = 'https://data.gov.il/api/3/action/datastore_search';

    // Resolve city name → city code
    $city_url = add_query_arg(
        array(
            'resource_id' => '5c78e9fa-c2e2-4771-93ff-7f400a12f7ba',
            'q'           => $city,
            'limit'       => 10,
        ),
        $base
    );
    $city_resp = wp_remote_get( $city_url, array( 'timeout' => 10, 'sslverify' => false ) );
    if ( is_wp_error( $city_resp ) ) {
        return array();
    }
    $city_body = json_decode( wp_remote_retrieve_body( $city_resp ), true );
    $city_code = null;
    if ( ! empty( $city_body['result']['records'] ) ) {
        foreach ( $city_body['result']['records'] as $rec ) {
            if ( isset( $rec['שם_ישוב'] ) && trim( $rec['שם_ישוב'] ) === trim( $city ) ) {
                $city_code = intval( $rec['סמל_ישוב'] );
                break;
            }
        }
        // Fallback: use first result if no exact match
        if ( ! $city_code && ! empty( $city_body['result']['records'][0]['סמל_ישוב'] ) ) {
            $city_code = intval( $city_body['result']['records'][0]['סמל_ישוב'] );
        }
    }
    if ( ! $city_code ) {
        return array();
    }

    // Search streets filtered by city code.
    // Note: old resource id was removed from data.gov.il, so we try active street resources.
    $street_resource_ids = array(
        '9ad3862c-8391-4b2f-84a4-2d4c68625f4b', // רשימת רחובות בישראל - מתעדכן
        'a7296d1a-f8c9-4b70-96c2-6ebb4352f8e3', // older streets dataset variant
    );

    $streets = array();

    foreach ( $street_resource_ids as $street_resource_id ) {
        $street_url = add_query_arg(
            array(
                'resource_id' => $street_resource_id,
                'filters'     => wp_json_encode( array( 'סמל_ישוב' => $city_code ) ),
                'limit'       => 1000,
            ),
            $base
        );
        $street_resp = wp_remote_get( $street_url, array( 'timeout' => 12, 'sslverify' => false ) );
        if ( is_wp_error( $street_resp ) ) {
            continue;
        }

        $street_body = json_decode( wp_remote_retrieve_body( $street_resp ), true );
        if ( empty( $street_body['result']['records'] ) ) {
            continue;
        }

        foreach ( $street_body['result']['records'] as $rec ) {
            if ( empty( $rec['שם_רחוב'] ) ) {
                continue;
            }

            $name = trim( $rec['שם_רחוב'] );
            if ( function_exists( 'mb_stripos' ) ) {
                $match = ( mb_stripos( $name, $search ) !== false );
            } else {
                $match = ( stripos( $name, $search ) !== false );
            }

            if ( $match && ! in_array( $name, $streets, true ) ) {
                $streets[] = $name;
            }
        }

        if ( ! empty( $streets ) ) {
            break;
        }
    }

    return array_slice( $streets, 0, 15 );
}

/* ---- Shared AJAX: street lookup — used by datalogics_shipping.js and datalogics-auto-address.js ---- */
add_action( 'wp_ajax_datalogics_street_lookup',        'datalogics_street_lookup' );
add_action( 'wp_ajax_nopriv_datalogics_street_lookup', 'datalogics_street_lookup' );
function datalogics_street_lookup() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'datalogics_nonce' ) ) {
        wp_send_json( array() );
        wp_die();
    }
    $city   = isset( $_POST['city'] )   ? sanitize_text_field( wp_unslash( $_POST['city'] ) )   : '';
    $search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
    if ( empty( $city ) || strlen( $search ) < 1 ) {
        wp_send_json( array() );
        wp_die();
    }
    wp_send_json( datalogics_il_street_search( $city, $search ) );
    wp_die();
}

/* ---- AJAX: full address validate (used by JS before placing order) ---- */
add_action( 'wp_ajax_datalogics_auto_address_validate',        'datalogics_auto_address_validate_ajax' );
add_action( 'wp_ajax_nopriv_datalogics_auto_address_validate', 'datalogics_auto_address_validate_ajax' );
function datalogics_auto_address_validate_ajax() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'datalogics_auto_address_nonce' ) ) {
        wp_send_json( array( 'valid' => false, 'message' => __( 'Security check failed.', 'datalogics' ) ) );
        wp_die();
    }
    $city   = isset( $_POST['city'] )   ? sanitize_text_field( wp_unslash( $_POST['city'] ) )   : '';
    $street = isset( $_POST['street'] ) ? sanitize_text_field( wp_unslash( $_POST['street'] ) ) : '';
    if ( empty( $city ) || empty( $street ) ) {
        wp_send_json( array( 'valid' => false, 'message' => __( 'City and street are required.', 'datalogics' ) ) );
        wp_die();
    }
    wp_send_json( datalogics_check_il_address( $city, $street ) );
    wp_die();
}

/* ---- Server-side WooCommerce checkout validation ---- */
add_action( 'woocommerce_checkout_process', 'datalogics_auto_address_checkout_process' );
function datalogics_auto_address_checkout_process() {
    if ( get_option( 'datalogics_auto_address', '' ) != '1' ) {
        return;
    }
    $billing_city    = isset( $_POST['billing_city'] )    ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) )    : '';
    $billing_address = isset( $_POST['billing_address_1'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_1'] ) ) : '';
    if ( ! empty( $billing_city ) && ! empty( $billing_address ) ) {
        $result = datalogics_check_il_address( $billing_city, $billing_address );
        if ( ! $result['valid'] ) {
            wc_add_notice( $result['message'], 'error' );
        }
    }
    $ship_to_different = isset( $_POST['ship_to_different_address'] ) ? intval( $_POST['ship_to_different_address'] ) : 0;
    if ( $ship_to_different ) {
        $shipping_city    = isset( $_POST['shipping_city'] )    ? sanitize_text_field( wp_unslash( $_POST['shipping_city'] ) )    : '';
        $shipping_address = isset( $_POST['shipping_address_1'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_address_1'] ) ) : '';
        if ( ! empty( $shipping_city ) && ! empty( $shipping_address ) ) {
            $result = datalogics_check_il_address( $shipping_city, $shipping_address );
            if ( ! $result['valid'] ) {
                /* translators: %s: validation error message */
                wc_add_notice( sprintf( __( 'Shipping address: %s', 'datalogics' ), $result['message'] ), 'error' );
            }
        }
    }
}

