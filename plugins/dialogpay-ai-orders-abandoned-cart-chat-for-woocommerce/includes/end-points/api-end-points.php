<?php

if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_API
{
    private $namespace = 'dialogpay-api/v1';
    private $api_classes;

    public function __construct()
    {
        // H-2: Dialogpay_API_Order is instantiated unconditionally because its
        // constructor registers admin-only hooks (order columns, AJAX handlers,
        // admin scripts) that must be present on every admin page load, not just
        // during REST API requests.
        $this->api_classes['order'] = new Dialogpay_API_Order();

        // All other API classes are only needed during REST requests.
        // Instantiating them at priority 1 ensures they exist when
        // register_endpoints() runs at the default priority 10.
        add_action('rest_api_init', [$this, 'init_rest_classes'], 1);
        add_action('rest_api_init', [$this, 'register_endpoints']);
        add_action('init', [$this, 'add_rewrite_rules']);

        // M-4: Flush rewrite rules the first time init fires after activation
        // so that custom routes work without requiring a manual Permalinks save.
        add_action('init', [$this, 'maybe_flush_rewrite_rules'], 999);
    }

    /**
     * Instantiate REST-only API classes.
     * Runs at rest_api_init priority 1 (before register_endpoints at priority 10).
     */
    public function init_rest_classes()
    {
        $this->api_classes['auth']            = new Dialogpay_API_Auth();
        $this->api_classes['products']        = new Dialogpay_API_Products();
        $this->api_classes['cart']            = new Dialogpay_API_Cart();
        $this->api_classes['login']           = new Dialogpay_API_Login(); // L-2: was Dialogpay_API_login
        $this->api_classes['checkout']        = new Dialogpay_API_Checkout();
        $this->api_classes['payment_methods'] = new Dialogpay_API_Payment_Methods();
        $this->api_classes['abandoned_cart']  = new Dialogpay_API_Abandoned_Cart();
    }

    /**
     * M-4: Flush rewrite rules once after plugin activation.
     * Called at init priority 999 so the rewrite rules registered at init
     * default priority are already in place before flushing.
     */
    public function maybe_flush_rewrite_rules()
    {
        if (get_option('dialogpay_flush_rewrite_rules')) {
            flush_rewrite_rules();
            delete_option('dialogpay_flush_rewrite_rules');
            return;
        }

        // Auto-flush if the catalog sub-path rules are not yet in the rewrite cache.
        // This ensures a manual Permalinks save is not required after deployment.
        $rules = get_option('rewrite_rules', []);
        $ns    = $this->namespace;
        if (
            !isset($rules["^{$ns}/products/categories/?$"]) ||
            !isset($rules["^{$ns}/products/variations/?$"])
        ) {
            flush_rewrite_rules();
        }
    }

    /**
     * Register DialogPay API endpoints.
     */
    public function register_endpoints()
    {
        $routes = [
            ['route' => '/authenticate', 'methods' => 'POST', 'callback' => [$this->api_classes['auth'], 'authenticate_user'], 'permission_callback' => '__return_true'],
            ['route' => '/token/refresh', 'methods' => 'POST', 'callback' => [$this->api_classes['auth'], 'refresh_token'], 'permission_callback' => '__return_true'],
            ['route' => '/product-categories', 'methods' => 'GET', 'callback' => [$this->api_classes['products'], 'get_categories'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],

            // Catalog API — static sub-paths first to avoid shadowing by the /{id} dynamic route
            ['route' => '/products/categories', 'methods' => 'GET', 'callback' => [$this->api_classes['products'], 'catalog_categories'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/products/variations', 'methods' => 'GET', 'callback' => [$this->api_classes['products'], 'get_variations_batch'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/products', 'methods' => 'GET', 'callback' => [$this->api_classes['products'], 'catalog_products'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/products/(?P<id>\d+)', 'methods' => 'GET', 'callback' => [$this->api_classes['products'], 'get_product_by_id'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart', 'methods' => 'GET', 'callback' => [$this->api_classes['cart'], 'get_cart'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart/add', 'methods' => 'POST', 'callback' => [$this->api_classes['cart'], 'add_to_cart'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart/remove', 'methods' => 'POST', 'callback' => [$this->api_classes['cart'], 'remove_from_cart'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart/coupon/apply-coupon', 'methods' => 'POST', 'callback' => [$this->api_classes['cart'], 'apply_discount'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart/coupon/remove-coupon', 'methods' => 'POST', 'callback' => [$this->api_classes['cart'], 'remove_coupon'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/cart/shipping/calculate-shipping', 'methods' => 'POST', 'callback' => [$this->api_classes['cart'], 'calculate_shipping'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/customer/login', 'methods' => 'POST', 'callback' => [$this->api_classes['login'], 'customer_login'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],

            [
                'route' => '/customer/log-out-user',
                'methods' => 'POST',
                'callback' => [$this->api_classes['login'], 'customer_logout'],
                'permission_callback' => [$this->api_classes['auth'], 'verify_token']
            ],

            ['route' => '/customer/logged-in-user', 'methods' => 'GET', 'callback' => [$this->api_classes['login'], 'check_customer_login_status'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            [
                'route' => '/order/place-order',
                'methods' => 'POST',
                'callback' => function ($request) {
                    try {
                        return $this->api_classes['checkout']->processCheckout($request);
                    } catch (Throwable $e) {
                        error_log('Place Order Error: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
                        return new WP_REST_Response([
                            'success' => false,
                            'message' => 'An error occurred: ' . $e->getMessage(),
                            'data' => null
                        ], 400);
                    }
                },
                'permission_callback' => [$this->api_classes['auth'], 'verify_token']
            ],
            ['route' => '/order/track-order', 'methods' => 'GET', 'callback' => [$this->api_classes['checkout'], 'getOrderDetails'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/order/(?P<id>\d+)', 'methods' => 'GET', 'callback' => [$this->api_classes['order'], 'get_order_by_id'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/order/update', 'methods' => 'POST', 'callback' => [$this->api_classes['order'], 'update_order'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/order/cancel', 'methods' => 'POST', 'callback' => [$this->api_classes['order'], 'cancel_order'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/payment-methods', 'methods' => 'GET', 'callback' => [$this->api_classes['payment_methods'], 'get_payment_methods'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
            ['route' => '/abandoned-carts', 'methods' => 'GET', 'callback' => [$this->api_classes['abandoned_cart'], 'get_abandoned_carts'], 'permission_callback' => [$this->api_classes['auth'], 'verify_token']],
        ];

        foreach ($routes as $route) {
            register_rest_route($this->namespace, $route['route'], [
                'methods' => $route['methods'],
                'callback' => $route['callback'],
                'permission_callback' => $route['permission_callback'],
            ]);
        }
    }

    /**
     * Add rewrite rules for custom API endpoints.
     */
    public function add_rewrite_rules()
    {
        $endpoints = [
            'authenticate',
            'token/refresh',
            'products',
            'product-categories',
            'cart',
            'cart/add',
            'cart/remove',
            'cart/coupon/apply-coupon',
            'cart/coupon/remove-coupon',
            'cart/shipping/calculate-shipping',
            'customer/login',
            'customer/logged-in-user',
            'customer/log-out-user',
            'order/place-order',
            'order/track-order',
            'order/update',
            'order/cancel',
            'payment-methods',
            'abandoned-carts',
        ];

        foreach ($endpoints as $endpoint) {
            add_rewrite_rule(
                "^{$this->namespace}/{$endpoint}/?$",
                "index.php?rest_route=/{$this->namespace}/{$endpoint}",
                'top'
            );
        }

        // Catalog API static sub-paths — registered BEFORE the dynamic numeric
        // rules so that the literal words "categories" and "variations" are never
        // mistakenly captured by the products/([0-9]+) pattern.
        add_rewrite_rule(
            "^{$this->namespace}/products/categories/?$",
            "index.php?rest_route=/{$this->namespace}/products/categories",
            'top'
        );
        add_rewrite_rule(
            "^{$this->namespace}/products/variations/?$",
            "index.php?rest_route=/{$this->namespace}/products/variations",
            'top'
        );

        // Dynamic rule: GET /order/{numeric_id}  e.g. /dialogpay-api/v1/order/5861
        add_rewrite_rule(
            "^{$this->namespace}/order/([0-9]+)/?$",
            "index.php?rest_route=/{$this->namespace}/order/\$matches[1]",
            'top'
        );

        // Dynamic rule: GET /products/{numeric_id}  e.g. /dialogpay-api/v1/products/123
        // Registered AFTER the static sub-path rules above so numerics don't shadow them.
        add_rewrite_rule(
            "^{$this->namespace}/products/([0-9]+)/?$",
            "index.php?rest_route=/{$this->namespace}/products/\$matches[1]",
            'top'
        );
    }
}

