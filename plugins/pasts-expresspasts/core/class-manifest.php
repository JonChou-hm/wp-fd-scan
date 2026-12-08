<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Manifest
{
    public static function pasts_express_load_admin_scripts()
    {
        $folder_css = '/assets/css/';
        $folder_js = '/assets/js/';

        wp_enqueue_style('post_admin_manifest', plugins_url($folder_css . 'pasts-express-admin-manifest.css?v=2', Pasts_Express_Core::$main_file_path), array(), PASTS_EXPRESS_VERSION);
        wp_enqueue_style('bootstrap-datetimepicker', plugins_url($folder_js . 'datetimepicker/bootstrap-datetimepicker.min.css?v=2', Pasts_Express_Core::$main_file_path), array(), PASTS_EXPRESS_VERSION);

        wp_enqueue_script('moment');
        wp_enqueue_script('pasts_express_bootstrap_datetimepicker', plugins_url($folder_js . 'datetimepicker/bootstrap-datetimepicker.min.js', Pasts_Express_Core::$main_file_path), array('jquery', 'moment'), PASTS_EXPRESS_VERSION, true);
        wp_enqueue_script('pasts_express_post_helper', plugins_url($folder_js . 'pasts-express-helper.js', Pasts_Express_Core::$main_file_path), array(), PASTS_EXPRESS_VERSION, true);
        wp_enqueue_script('pasts_express_post_manifest', plugins_url($folder_js . 'pasts-express-manifest.js', Pasts_Express_Core::$main_file_path), array('jquery', 'pasts_express_post_helper', 'pasts_express_bootstrap_datetimepicker'), PASTS_EXPRESS_VERSION, true);

        wp_localize_script('pasts_express_post_manifest', 'pastsExpressGlobals', array(
            'cookie_checked_list' => 'pasts_express_checked',
        ));

        wp_localize_script('pasts_express_post_manifest', 'pastsExpressText', array(
            'alert_select_orders' => __('Please select orders', 'pasts-expresspasts'),
        ));

        wp_localize_script('pasts_express_post_manifest', 'pastsExpressManifestPageData', array(
            'setBoxSizeUrl' => esc_url_raw(rest_url('pasts-express/v1/set-box-size')),
            'restNonce'     => wp_create_nonce('wp_rest'),
        ));
    }

    public static function pasts_express_register_menu_pages()
    {
        add_submenu_page(
            'woocommerce',
            __('Pasts Courier & Locker', 'pasts-expresspasts'),
            __('Pasts Courier & Locker', 'pasts-expresspasts'),
            'manage_woocommerce',
            'pasts-expresspasts-manifest',
            'Pasts_Express_Manifest::manifest_page',
            1
        );
    }

    public static function manifest_page()
    {
        include_once(PASTS_EXPRESS_DIR . 'manifest-page.php');
    }

    /**
     * Handle a custom query variable to get orders.
     * @param array $query - Args for WP_Query.
     * @param array $query_vars - Query vars from WC_Order_Query.
     * @return array modified $query
     */
    public static function pasts_express_handle_custom_query_var($query, $query_vars)
    {
        $configs_meta = Pasts_Express_Core::get_configs('meta_keys');
        if (!empty($query_vars['post_method'])) {
            $query['meta_query'][] = array(
                'key'   => $configs_meta['method'],
                'value' => $query_vars['post_method'] //esc_attr( $query_vars['post_method'] ),
            );
        }

        if (isset($query_vars['post_barcode'])) {
            $query['meta_query'][] = array(
                'key'     => $configs_meta['barcode'],
                'value'   => $query_vars['post_barcode'],
                'compare' => 'LIKE'
            );
        }

        if (isset($query_vars['post_customer'])) {
            $query['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key'     => '_billing_first_name',
                    'value'   => $query_vars['post_customer'],
                    'compare' => 'LIKE'
                ),
                array(
                    'key'     => '_billing_last_name',
                    'value'   => $query_vars['post_customer'],
                    'compare' => 'LIKE'
                )
            );
        }

        if (isset($query_vars['post_manifest'])) {
            $query['meta_query'][] = array(
                'key'     => $configs_meta['manifest_date'],
                'compare' => ($query_vars['post_manifest'] ? 'EXISTS' : 'NOT EXISTS'),
            );
        }

        if (isset($query_vars['post_manifest_date'])) {
            $filter_by_date = false;
            if ($query_vars['post_manifest_date'][0] && $query_vars['post_manifest_date'][1]) {
                $filter_by_date = array(
                    'key'     => $configs_meta['manifest_date'],
                    'value'   => $query_vars['post_manifest_date'],
                    'compare' => 'BETWEEN'
                );
            } elseif ($query_vars['post_manifest_date'][0] && !$query_vars['post_manifest_date'][1]) {
                $filter_by_date = array(
                    'key'     => $configs_meta['manifest_date'],
                    'value'   => $query_vars['post_manifest_date'][0],
                    'compare' => '>='
                );
            } elseif (!$query_vars['post_manifest_date'][0] && $query_vars['post_manifest_date'][1]) {
                $filter_by_date = array(
                    'key'     => $configs_meta['manifest_date'],
                    'value'   => $query_vars['post_manifest_date'][1],
                    'compare' => '<='
                );
            }

            if ($filter_by_date) {
                $query['meta_query'][] = $filter_by_date;
            }
        }

        return $query;
    }

    public static function page_params()
    {
        return array(
            'strings'     => array(
                'all_orders'       => __('All orders', 'pasts-expresspasts'),
                'new_orders'       => __('New orders', 'pasts-expresspasts'),
                'completed_orders' => __('Completed orders', 'pasts-expresspasts'),
            ),
            'filter_keys' => array('customer', 'status', 'barcode', 'id', 'start_date', 'end_date'),
            'per_page'    => 25,
        );
    }

    public static function page_make_link($args)
    {
        $query_args = array('page' => 'pasts-expresspasts-manifest');
        $query_args = array_merge($query_args, $args);
        return add_query_arg($query_args, admin_url('/admin.php'));
    }

    public static function page_get_orders()
    {
        $configs = Pasts_Express_Core::get_configs();
        $page_params = self::page_params();

        $paged = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;
        if ($paged < 1) {
            $paged = 1;
        }

        $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : 'all_orders';
        $allowed_actions = array('all_orders', 'new_orders', 'completed_orders');
        if (!in_array($action, $allowed_actions, true)) {
            $action = 'all_orders';
        }

        $request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET';
        $is_post_request = strtoupper($request_method) === 'POST';
        if ($is_post_request) {
            check_admin_referer('pasts_express_labels', 'pasts_express_labels_nonce');
        }

        $filters = array();
        foreach ($page_params['filter_keys'] as $filter_key) {
            $posted_value = filter_input(INPUT_POST, 'filter_' . $filter_key, FILTER_DEFAULT);
            if (is_array($posted_value)) {
                $posted_value = '';
            }
            if ($posted_value !== null && (string)$posted_value !== '-1') {
                if ($filter_key === 'id') {
                    $filters[$filter_key] = absint($posted_value);
                } else {
                    $filters[$filter_key] = sanitize_text_field((string)$posted_value);
                }
            } else {
                $filters[$filter_key] = false;
            }
        }

        // Handle query variables depending on selected tab
        switch ($action) {
            case 'new_orders':
                $args = array(
                    'post_manifest' => false,
                );
                break;
            case 'completed_orders':
                $args = array(
                    'post_manifest' => true,
                    // Latest orders at the top.
                    'orderby'       => 'date',
                    'order'         => 'DESC',
                );
                break;
            case 'all_orders':
            default:
                $action = 'all_orders';
                $args = array();
                break;
        }

        foreach ($filters as $key => $filter) {
            if ($filter) {
                switch ($key) {
                    case 'status':
                        $args = array_merge(
                            $args,
                            array('status' => $filter)
                        );
                        break;
                    case 'barcode':
                        $args = array_merge(
                            $args,
                            array('post_barcode' => $filter)
                        );
                        break;
                    case 'customer':
                        $args = array_merge(
                            $args,
                            array('post_customer' => $filter)
                        );
                        break;
                }
            }
        }
        // Date filter is a special case
        if ($filters['start_date'] || $filters['end_date']) {
            $args = array_merge(
                $args,
                array('post_manifest_date' => array($filters['start_date'], $filters['end_date']))
            );
        }

        // Get orders with extra info about the results.
        $shipping_methods = array('post');
        foreach ($configs['method_params'] as $method) {
            if (!$method['is_shipping_method']) continue;

            $shipping_methods[] = 'post_' . $method['key'];
        }
        $args = array_merge(
            $args,
            array(
                'shipping_method' => $shipping_methods,
                'paginate'        => true,
                'limit'           => $page_params['per_page'],
                'paged'           => $paged,
            )
        );

        // Searching by ID takes priority
        $single_order = false;
        if ($filters['id']) {
            $single_order = wc_get_order($filters['id']);
            if ($single_order) {
                $orders = array($single_order); // Table printer expects array
                $paged = 1;
            }
        }

        // If there is no search by ID use to custom query
        $results = false;
        if (!$single_order) {
            $is_hpos_enabled = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
            if ($is_hpos_enabled) {
                add_filter('woocommerce_orders_table_query_clauses', function ($parts) {
                    global $wpdb;
                    $table_prefix = $wpdb->prefix;
                    $parts['join'] = $parts['join'] ?? '';
                    $parts['where'] = $parts['where'] ?? '';
                    $parts['join'] .= " LEFT JOIN {$table_prefix}woocommerce_order_items oi ON ({$table_prefix}wc_orders.id = oi.order_id AND oi.order_item_type = 'shipping')
                        LEFT JOIN {$table_prefix}woocommerce_order_itemmeta im ON (im.order_item_id = oi.order_item_id AND im.meta_key = 'method_id')";
                    if (!empty($parts['where'])) {
                        $parts['where'] .= ' AND';
                    }
                    $parts['where'] .= " im.meta_value IN ('post', 'pasts-expresspasts', 'post_c') AND {$table_prefix}wc_orders.type != 'shop_order_refund'";
                    return $parts;
                }, 10, 2);
            }

            $results = wc_get_orders($args);

            if ($is_hpos_enabled) {
                $orders = $results->orders;
            } else {
                $orders = array();
                foreach ($results->orders as $result) {
                    foreach ($result->get_items('shipping') as $item) {
                        $method_id = $item->get_method_id();
                        if ($method_id == 'post' || $method_id == 'pasts-expresspasts' || $method_id == 'post_c') {
                            $orders[] = $result;
                            break;
                        }
                    }
                }
            }
        }

        $there_is_orders = ($single_order || ($results && $results->total > 0));

        // make pagination
        $page_links = false;
        if ($results) {
            $page_links = paginate_links(array(
                'base'      => add_query_arg('paged', '%#%'),
                'format'    => '?paged=%#%',
                'prev_text' => __('&laquo;', 'pasts-expresspasts'),
                'next_text' => __('&raquo;', 'pasts-expresspasts'),
                'total'     => $results->max_num_pages,
                'current'   => $paged,
                'type'      => 'plain'
            ));
        }

        $order_statuses = wc_get_order_statuses();

        return array(
            'orders'    => $orders ?? array(),
            'statuses'  => $order_statuses,
            'paged'     => $paged,
            'action'    => $action,
            'links'     => $page_links,
            'is_orders' => $there_is_orders,
            'filters'   => $filters,
        );
    }
}
