<?php
/**
 * REST API Wholesale Products Controller.
 *
 * Serves the wholesale/v1 products endpoints, including the wholesale price range filter.
 *
 * @package WooCommerceWholeSalePrices
 * @since 1.12
 * @since 2.3.1 Filter the price range on the price that the wholesale customer pays.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * REST API Wholesale Products Controller class.
 *
 * @since 1.12
 * @since 2.3.1 Filter the price range on the wholesale price for wholesale customers.
 * @extends WC_REST_Products_Controller
 */
class WWP_REST_Wholesale_Products_V1_Controller extends WC_REST_Products_Controller {

    /**
     * Class Properties.
     */

    /**
     * Endpoint namespace.
     *
     * @var string
     */
    protected $namespace = WWP_REST_V1_NAMESPACE;

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'products';

    /**
     * Post type.
     *
     * @var string
     */
    protected $post_type = 'product';

    /**
     * Wholesale Roles.
     *
     * @var array
     */
    protected $registered_wholesale_roles = array();

    /**
     * Query var that carries the wholesale price range of a products query.
     *
     * @since 2.3.1
     * @var string
     */
    private const PRICE_RANGE_QUERY_VAR = 'wwp_wholesale_price_range';

    /**
     * Suffixes of the per-role wholesale pricing meta keys (prices, discounts, sale data, quantity rules) that WWP and
     * WWPP store on products and variations. Per-role visibility keys such as `{role}_exclusive_variation` stay visible
     * by design.
     *
     * A per-role key is the role slug, an optional currency code (`{role}_{CUR}_wholesale_price`, WWPP multi-currency)
     * and one of these suffixes. Only keys that end in one of them are treated as role pricing data in meta_data, so
     * custom meta such as `wholesale_pack_size` stays visible. Add keys through the
     * `wwp_rest_wholesale_price_meta_key_suffixes` filter.
     *
     * Sources: WWP `includes/admin-custom-fields/products/class-wwp-admin-custom-fields-{simple,variable}-product.php`,
     * `includes/class-wwp-wholesale-prices.php`, `includes/class-wwp-helper-functions.php`; WWPP
     * `includes/admin-custom-fields/products/class-wwpp-admin-custom-fields-*.php`,
     * `includes/class-wwpp-wholesale-prices.php`, `includes/class-wwpp-bootstrap.php`
     * (wwpp_clear_unused_product_meta and the sale price backfill). WWOF and WWLC only read `_wholesale_price`
     * and `_have_wholesale_price`-style keys and add none.
     *
     * `_variable_level_wholesale_minimum_order_quantity_mapping` is a per-role variable product key (a
     * `{role-slug}|{quantity}` mapping of the variable-level minimum order quantity). No current WWP or WWPP code
     * writes or reads it, but it exists on stored data, so it stays hidden defensively like its
     * `_variable_level_wholesale_minimum_order_quantity` sibling (the WWOF variations scrub lists it too). A key
     * that ends in two listed suffixes (`…_simple_wholesale_minimum_order_quantity` also ends in
     * `…_wholesale_minimum_order_quantity`) resolves its owner role from whichever suffix yields a registered role.
     *
     * @since 2.3.1
     * @var string[]
     */
    private const PRICE_META_KEY_SUFFIXES = array(
        '_wholesale_price',
        '_have_wholesale_price',
        '_min_wholesale_price',
        '_max_wholesale_price',
        '_have_wholesale_price_set_by_product_cat',
        '_variations_with_wholesale_price',
        '_variations_with_percentage_discount',
        '_wholesale_percentage_discount',
        '_wholesale_discount_type',
        '_wholesale_sale_price',
        '_wholesale_sale_discount',
        '_wholesale_sale_price_dates_from',
        '_wholesale_sale_price_dates_to',
        '_have_wholesale_sale_price',
        '_have_on_sale_wholesale_sale_price',
        '_variations_have_wholesale_sale_price',
        '_variations_have_on_sale_wholesale_sale_price',
        '_wholesale_signup_fee',
        '_wholesale_signup_fee_discount',
        '_wholesale_minimum_order_quantity',
        '_wholesale_order_quantity_step',
        '_simple_wholesale_minimum_order_quantity',
        '_simple_wholesale_order_quantity_step',
        '_variable_level_wholesale_minimum_order_quantity',
        '_variable_level_wholesale_order_quantity_step',
        '_variable_level_wholesale_minimum_order_quantity_mapping',
    );

    /**
     * Pattern of the key that names the wholesale role of a quantity discount rule row, with an optional currency prefix.
     *
     * @since 2.3.1
     * @var string
     */
    private const ROW_ROLE_KEY_PATTERN = '/^(?:[A-Za-z]{3}_)?wholesale[_-]role$/';

    /**
     * Wholesale price ranges of this request's products queries, keyed by the token set in their query var.
     *
     * The range itself never travels in the query var, so a query var set from request params (for example the
     * legacy `filter[]` param) cannot inject a range.
     *
     * @since 2.3.1
     * @var array
     */
    private $price_ranges = array();

    /**
     * Wholesale roles whose prices the viewer may see, keyed by user ID and requested role. A null entry means every role.
     *
     * Memoised per controller instance, so it is resolved once per request instead of once per product.
     *
     * @since 2.3.1
     * @var array<string, string[]|null>
     */
    private $viewer_roles_cache = array();

    /**
     * Per-role meta key suffixes after the filter, resolved once per request.
     *
     * @since 2.3.1
     * @var string[]|null
     */
    private $price_meta_key_suffixes = null;

    /**
     * Registered wholesale role slugs, longest first, for attributing a meta key to its role.
     *
     * @since 2.3.1
     * @var string[]|null
     */
    private $role_slugs_longest_first = null;

    /**
     * Class Methods.
     */

    /**
     * WWP_REST_Wholesale_Products_V1_Controller constructor.
     *
     * @since 1.12
     * @since 2.3.1 Hook the filters that compare the price range on the wholesale price and the WWOF variations cache bypass.
     * @access public
     */
    public function __construct() {
        global $wc_wholesale_prices;
        $this->registered_wholesale_roles = $wc_wholesale_prices->wwp_wholesale_roles->getAllRegisteredWholesaleRoles();

        // Inherit routes from 'wc/v3' namespace.
        $this->register_routes();

        // Filter the query arguments of the request.
        add_filter( "woocommerce_rest_{$this->post_type}_object_query", array( $this, 'query_args' ), 10, 2 );

        // Include wholesale data into the response.
        add_filter( "woocommerce_rest_prepare_{$this->post_type}_object", array( $this, 'add_wholesale_data_on_response' ), 10, 3 );

        // Fires after a single object is created or updated via the REST API.
        add_action( "woocommerce_rest_insert_{$this->post_type}_object", array( $this, 'create_update_wholesale_product' ), 10, 3 );

        // Filter the result returned.
        add_filter( 'wwp_rest_response_product_object', array( $this, 'filter_product_object' ), 10, 3 );

        // Stop WooCommerce comparing the price range on the retail price when it is compared on the wholesale price.
        add_filter( 'woocommerce_get_min_max_price_meta_query', array( $this, 'remove_retail_price_range_meta_query' ), 10, 2 );

        // Compare the price range on the price that the wholesale customer pays.
        add_filter( 'woocommerce_rest_query_vars', array( $this, 'allow_price_range_query_var' ) );
        add_filter( 'posts_clauses', array( $this, 'wholesale_price_range_posts_clauses' ), 10, 2 );

        // Keep the all-role payload of a manager out of WWOF's shared variations cache, and out of a customer's read of it.
        add_filter( 'wwof_variations_response_cache_bypass', array( $this, 'bypass_variations_cache_for_all_role_viewers' ), 10, 2 );
    }

    /**
     * Bypass WWOF's variations response cache for a viewer who sees every wholesale role.
     *
     * WWOF caches the wholesale/v1 variations payload per role bucket (`Variations_Response_Cache::resolve_role_bucket()`),
     * and puts every logged-in viewer without a wholesale role, managers included, in one `retail` bucket. A manager's payload carries every role, so it must never be stored there or read from there.
     *
     * @since 2.3.1
     *
     * @param bool            $bypass  Whether the cache is already bypassed.
     * @param WP_REST_Request $request Request data.
     * @return bool
     */
    public function bypass_variations_cache_for_all_role_viewers( $bypass, $request ) {
        return $bypass || null === $this->get_viewer_wholesale_roles( $request );
    }

    /**
     * Let the wholesale price range query var through to the REST products query.
     *
     * WooCommerce drops query args that are not in its allowed REST query vars before running the query. The var only
     * carries a token that query_args() generated for this request, so allowing it cannot let a request set a range.
     *
     * @since 2.3.1
     * @access public
     *
     * @param array $query_vars Allowed REST query vars.
     * @return array
     */
    public function allow_price_range_query_var( $query_vars ) {

        $query_vars[] = self::PRICE_RANGE_QUERY_VAR;

        return $query_vars;
    }

    /**
     * Get the price range to compare on the price that the wholesale customer pays.
     *
     * Mirrors how WooCommerce reads the `min_price` and `max_price` request params. Applies only on the wholesale
     * endpoints, with a registered wholesale role.
     *
     * @since 2.3.1
     * @access private
     *
     * @param WP_REST_Request|array $request Request data.
     * @return array|null The wholesale role, minimum and maximum price, or null when the wholesale price range does not apply.
     */
    private function get_wholesale_price_range( $request ) {

        if ( ! $this->is_wholesale_endpoint( $request ) || ( empty( $request['min_price'] ) && empty( $request['max_price'] ) ) ) {
            return null;
        }

        $wholesale_role = isset( $request['wholesale_role'] ) ? sanitize_text_field( $request['wholesale_role'] ) : '';

        if ( ! isset( $this->registered_wholesale_roles[ $wholesale_role ] ) ) {
            return null;
        }

        // Never compare the range on the prices of a role the viewer may not see.
        $viewer_roles = $this->get_viewer_wholesale_roles( $request );

        if ( null !== $viewer_roles && ! in_array( $wholesale_role, $viewer_roles, true ) ) {
            return null;
        }

        return array(
            'wholesale_role' => $wholesale_role,
            'min_price'      => isset( $request['min_price'] ) ? floatval( $request['min_price'] ) : 0,
            'max_price'      => isset( $request['max_price'] ) ? floatval( $request['max_price'] ) : PHP_INT_MAX,
        );
    }

    /**
     * Remove the WooCommerce price range meta query when the range is compared on the wholesale price.
     *
     * The wholesale price range is applied by wholesale_price_range_posts_clauses() instead.
     *
     * @since 2.3.1
     * @access public
     *
     * @param array                 $meta_query The price range meta query clause.
     * @param WP_REST_Request|array $request    Request data.
     * @return array
     */
    public function remove_retail_price_range_meta_query( $meta_query, $request ) {

        return null === $this->get_wholesale_price_range( $request ) ? $meta_query : array();
    }

    /**
     * Filter the products query on the price that the wholesale customer pays inside the price range.
     *
     * Applies only to queries that query_args() tagged with a wholesale price range token. WooCommerce compares the
     * price range against the `_price` meta, which is the retail price. For a wholesale customer the range is compared
     * instead against the price paid (see WWP_Wholesale_Prices::get_wholesale_price_paid_sql()): a variable product
     * matches when any of its published variations costs a price inside the range, every other product or variation
     * when its own price paid is inside the range. Like WooCommerce's own variable product prices, out of stock
     * variations are left out when the store hides out of stock items.
     *
     * SQL conditions are used because a meta query with these OR conditions joins the post meta table once per
     * condition without a meta key, which multiplies the rows to scan and is far too slow.
     *
     * @since 2.3.1
     * @access public
     *
     * @param array    $clauses The query clauses.
     * @param WP_Query $query   The query.
     * @return array
     */
    public function wholesale_price_range_posts_clauses( $clauses, $query ) {

        $token = $query->get( self::PRICE_RANGE_QUERY_VAR );

        if ( ! is_string( $token ) || ! isset( $this->price_ranges[ $token ] ) ) {
            return $clauses;
        }

        $price_range = $this->price_ranges[ $token ];

        if ( ! isset( $this->registered_wholesale_roles[ $price_range['wholesale_role'] ] ) ) {
            return $clauses;
        }

        global $wpdb;

        $user_id      = apply_filters( 'wwp_wholesale_price_current_user_id', get_current_user_id() );
        $in_range     = $wpdb->prepare( 'BETWEEN %f AND %f', $price_range['min_price'], $price_range['max_price'] );
        $own_price    = WWP_Wholesale_Prices::get_wholesale_price_paid_sql(
            "{$wpdb->posts}.ID",
            "IF( {$wpdb->posts}.post_type = 'product_variation', {$wpdb->posts}.post_parent, {$wpdb->posts}.ID )",
            $price_range['wholesale_role'],
            $user_id
        );
        $child_price  = WWP_Wholesale_Prices::get_wholesale_price_paid_sql( 'variation.ID', "{$wpdb->posts}.ID", $price_range['wholesale_role'], $user_id );
        $child_stock  = 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' )
            ? "AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = variation.ID AND meta_key = '_stock_status' AND meta_value = 'outofstock' )"
            : '';
        $has_children = "EXISTS ( SELECT 1 FROM {$wpdb->posts} AS variation WHERE variation.post_parent = {$wpdb->posts}.ID AND variation.post_type = 'product_variation' )";

        $clauses['where'] .= " AND (
            EXISTS (
                SELECT 1 FROM {$wpdb->posts} AS variation
                WHERE variation.post_parent = {$wpdb->posts}.ID
                AND variation.post_type = 'product_variation'
                AND variation.post_status = 'publish'
                {$child_stock}
                AND ( {$child_price} ) {$in_range}
            )
            OR ( NOT {$has_children} AND ( {$own_price} ) {$in_range} )
        )";

        return $clauses;
    }

    /**
     * Filter data result
     *
     * @since 1.16.1
     * @access public
     *
     * @param WP_REST_Response $response The response object.
     * @param WP_Post          $post   Post object.
     * @param string|array     $request Request data.
     * @return string|array $response
     */
    public function filter_product_object( $response, $post, $request ) {

        if ( isset( $request['fields'] ) && ! empty( $request['fields'] ) ) {
            $data    = $response->get_data();
            $newdata = array();
            foreach ( explode( ',', $request['fields'] ) as $field ) {
                $newdata[ $field ] = $data[ $field ];
            }
            $response->set_data( $newdata );
        }

        return $response;
    }

    /**
     * Override the parent method.
     * Overloaded the method, added $post_type parameter.
     * This method is also used in class WWP_REST_Wholesale_Product_Variations_V1_Controller.
     *
     * @param array           $args       Request args.
     * @param WP_REST_Request $request    Request data.
     * @param string          $post_type  Product post type.
     *
     * @since 1.12
     * @since 2.3.1 Add the wholesale meta query as a nested group so its OR relation cannot bypass the price range.
     *              Compare the price range on the price that the wholesale customer pays.
     * @access public
     * @return array
     */
    public function query_args( $args, $request, $post_type = 'product' ) {

        // Check if not wholesale endpoint.
        if ( ! $this->is_wholesale_endpoint( $request ) ) {
            return $args;
        }

        $args_copy = (array) $args;

        // Get request role type.
        $wholesale_role = isset( $request['wholesale_role'] ) ? sanitize_text_field( $request['wholesale_role'] ) : '';

        // Wholesale Meta Query.
        $wholesale_products_meta_query = $this->get_wholesale_products_meta_query( $wholesale_role, $args_copy, $request, $post_type );

        if ( ! isset( $args_copy['meta_query'] ) ) {
            $args_copy['meta_query'] = array();
        }

        // Add the wholesale clauses as one nested group so their own relation (e.g. OR) stays scoped to them.
        // WooCommerce appends more clauses (such as the price range) to this meta query afterwards, and a
        // root-level OR would let products bypass those clauses.
        if ( ! empty( $wholesale_products_meta_query ) ) {
            $args_copy['meta_query'][] = $wholesale_products_meta_query;
        }

        // Wholesale Tax Query.
        $wholesale_products_tax_query = $this->get_wholesale_products_tax_query( $wholesale_role, $args_copy, $request, $post_type );

        if ( ! isset( $args_copy['tax_query'] ) ) {
            $args_copy['tax_query'] = array();
        }

        $args_copy['tax_query'] = array_merge( $args_copy['tax_query'], $wholesale_products_tax_query );

        // Tag the query so wholesale_price_range_posts_clauses() compares the price range on the wholesale price.
        $price_range = $this->get_wholesale_price_range( $request );

        if ( null !== $price_range ) {
            // Derive the token from the range so identical requests share a key, and WP_Query can reuse its cached
            // results (it hashes the query args into the cache key). It still cannot be injected, because only ranges
            // stored here are resolved. The price paid also reads the product categories, which WP_Query only salts into
            // its cache key when the query has a tax_query, so salt the token with the terms last-changed value too.
            $token                                    = md5( (string) wp_json_encode( $price_range ) . wp_cache_get_last_changed( 'terms' ) );
            $this->price_ranges[ $token ]             = $price_range;
            $args_copy[ self::PRICE_RANGE_QUERY_VAR ] = $token;
        }

        return apply_filters( 'wwp_rest_wholesale_' . $post_type . '_query_args', $args_copy, $args, $request, $post_type );
    }

    /**
     * Custom method to set wholesale products meta query.
     *
     * @param string          $wholesale_role Wholesale role.
     * @param array           $args_copy      Request args.
     * @param WP_REST_Request $request        Request data.
     * @param string          $post_type      Product post type.
     *
     * @since 1.12
     * @since 1.16  Renamed function to get_wholesale_products_meta_query
     * @since 2.1.5 Add additional filter in condition that will check if general discount is set for the current wholesale user
     * @since 2.2.9 Cast the wholesale price as DECIMAL(10,2) instead of NUMERIC so prices below $1.00 are not truncated to 0.
     * @access public
     * @return array
     */
    public function get_wholesale_products_meta_query( $wholesale_role, $args_copy, $request, $post_type ) {

        $meta_query = array();

        // Only show wholesale products request.
        $only_return_wholesale_products = ! empty( $request['return_wholesale_products'] ) ? filter_var( $request['return_wholesale_products'], FILTER_VALIDATE_BOOLEAN ) : false;

        // Check if wholesale price is set at the category level.
        $wholesale_price_set_by_category = 'yes' === get_post_meta( $request['product_id'], $wholesale_role . '_have_wholesale_price_set_by_product_cat', true );

        if ( ( $only_return_wholesale_products || apply_filters( 'wwp_only_show_wholesale_products_to_wholesale_users', false, $request ) ) && apply_filters( 'wwp_general_discount_is_set', false, $request ) === false ) {

            $meta_query = array(
                'relation' => 'OR',
                array(
                    'key'     => $wholesale_role . '_have_wholesale_price',
                    'value'   => 'yes',
                    'compare' => '=',
                ),
                array(
                    'key'     => $wholesale_role . '_wholesale_price',
                    'value'   => 0,
                    'compare' => '>',
                    'type'    => 'DECIMAL(10,2)',
                ),
            );

            if ( $wholesale_price_set_by_category && 'product_variation' === $post_type ) {
                $meta_query[] = array(
                    'relation' => 'OR',
                    array(
                        'key'     => $wholesale_role . '_wholesale_price',
                        'compare' => 'EXISTS',
                    ),
                );
            }
        }

        return apply_filters( 'wwp_rest_wholesale_' . $post_type . '_meta_query', $meta_query, $wholesale_role, $args_copy, $request );
    }

    /**
     * Custom method to set wholesale products taxonomy query.
     *
     * @param string          $wholesale_role Wholesale role.
     * @param array           $args_copy      Request args.
     * @param WP_REST_Request $request        Request data.
     * @param string          $post_type      Product post type.
     *
     * @since 1.16
     * @access public
     * @return array
     */
    public function get_wholesale_products_tax_query( $wholesale_role, $args_copy, $request, $post_type ) {

        $tax_query = array();

        return apply_filters( 'wwp_rest_wholesale_' . $post_type . '_tax_query', $tax_query, $wholesale_role, $args_copy, $request );
    }

    /**
     * Custom method to modify the response to include WWP wholesale data.
     *
     * @param WP_REST_Response $response Response data.
     * @param WC_Product       $product   Product object.
     * @param WP_REST_Request  $request  Request object.
     *
     * @since 1.12
     * @since 2.1.7 Remove unseting WWP meta in meta data response.
     * @since 2.3.1 Only keep the meta data of the wholesale roles the viewer may see.
     *
     * @access public
     * @return array
     */
    public function add_wholesale_data_on_response( $response, $product, $request ) {

        do_action( 'wwp_before_adding_wholesale_data_on_response', $response, $product, $request );

        // Check if not wholesale endpoint.
        if ( ! $this->is_wholesale_endpoint( $request ) ) {
            return $response;
        }

        // Add wholesale data. Add also WWPP meta data.
        $response->data['wholesale_data'] = $this->get_wwp_meta_data( $product, $request );

        // Only show categories if 'show_categories = true' is provided in the api request else hide by default.
        if ( ! isset( $request['show_categories'] ) || ( isset( $request['show_categories'] ) && filter_var( $request['show_categories'], FILTER_VALIDATE_BOOLEAN ) === false ) ) {
            unset( $response->data['categories'] );
        }

        // Only show meta data if 'show_meta_data   = true' is provided in the api request else hide by default.
        if ( ! isset( $request['show_meta_data'] ) || ( isset( $request['show_meta_data'] ) && filter_var( $request['show_meta_data'], FILTER_VALIDATE_BOOLEAN ) === false ) ) {
            unset( $response->data['meta_data'] );
        } elseif ( isset( $response->data['meta_data'] ) ) {
            $viewer_roles = $this->get_viewer_wholesale_roles( $request );

            if ( null !== $viewer_roles ) {
                $response->data['meta_data'] = $this->scrub_meta_data_entries( $response->data['meta_data'], $viewer_roles );
            }
        }

        // Remove links in response.
        $links = $response->get_links();
        if ( ! empty( $links ) ) {
            foreach ( $links as $key => $link ) {
                $response->remove_link( $key );
            }
        }

        return apply_filters( "wwp_rest_response_{$this->post_type}_object", $response, $product, $request );
    }

    /**
     * Custom method to get wholesale meta data.
     *
     * @param WC_Product      $product Product object.
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.12
     * @since 2.3.1 Only return the wholesale data of the wholesale roles the viewer may see.
     * @since 2.3.1 Apply the WWOF 2.1 and below variation price fix only when WWOF is active, so the price is not
     *              filtered twice without WWOF.
     * @access public
     * @return array
     */
    public function get_wwp_meta_data( $product, $request ) {

        $product_id = $product->get_id();

        $meta_data = array(
            'wholesale_price'      => array(),
            'wholesale_sale_price' => array(),
        );

        // Get formatted Wholesale Price.
        if ( isset( $request['wholesale_role'] ) ) {

            global $wc_wholesale_prices;

            $wwp_wholesale_prices_instance = new WWP_Wholesale_Prices( array() );

            // Return price html, we don't use wholesale_price_html_filter() because the price is already altered by WWP .
            $meta_data['price_html'] = $product->get_price_html();

            /**
             * WWOF V2.1 and below compatibility.
             * If the product is a variation, we need to use the wholesale_price_html_filter() method to get the wholesale price.
             * This is because the wwof v2 API removing the wholesale price_html filter for variations.
             * Without WWOF the version is empty and the price is already filtered, so filtering it again would print it twice.
             */
            $wwof_version = WWP_Helper_Functions::get_wwof_version();

            if ( 'variation' === $product->get_type() && '' !== $wwof_version && version_compare( $wwof_version, '2.1', '<=' ) ) {
                $wholesale_role          = sanitize_text_field( $request['wholesale_role'] );
                $meta_data['price_html'] = $wwp_wholesale_prices_instance->wholesale_price_html_filter( $product->get_price_html(), $product, array( $wholesale_role ) );
            }
        }

        foreach ( $this->registered_wholesale_roles as $role => $data ) {

            $wholesale_price = $product->get_meta( $role . '_wholesale_price', true );

            if ( ! empty( $wholesale_price ) ) {
                $meta_data['wholesale_price'] = array_merge( $meta_data['wholesale_price'], array( $role => $wholesale_price ) );
            }

            // Get wholesale sale price.
            $wholesale_sale_price = $product->get_meta( $role . '_wholesale_sale_price', true );

            if ( ! empty( $wholesale_sale_price ) ) {
                $meta_data['wholesale_sale_price'] = array_merge( $meta_data['wholesale_sale_price'], array( $role => $wholesale_sale_price ) );
            }
        }

        /**
         * Filters the wholesale data of a wholesale/v1 product response.
         *
         * @since 1.12
         * @since 2.3.1 The returned data is scrubbed afterwards to the wholesale roles the viewer may see: role-keyed
         *              entries and role-tagged rule rows of other roles are removed for viewers who do not manage the store.
         *
         * @param array           $meta_data Wholesale data.
         * @param WC_Product      $product   Product object.
         * @param WP_REST_Request $request   Request object.
         */
        $meta_data = apply_filters( 'wwp_meta_data', array_filter( $meta_data ), $product, $request );

        // Scrub after the filter, so the per role data that WWPP and third parties add is covered too.
        $viewer_roles = $this->get_viewer_wholesale_roles( $request );

        return null === $viewer_roles ? $meta_data : $this->scrub_role_data( $meta_data, $viewer_roles );
    }

    /**
     * Get the wholesale roles whose prices the current user may see in a response.
     *
     * Users who manage the store or edit other users' products see every role. Anyone else sees the first wholesale
     * role they hold, or the wholesale_role of the request when they hold that role. A guest or a user without a
     * wholesale role sees none. A requested role the user does not hold never widens the set.
     *
     * @since 2.3.1
     * @access private
     *
     * @param WP_REST_Request|array $request Request data.
     * @return string[]|null The visible role slugs, or null when every role is visible.
     */
    private function get_viewer_wholesale_roles( $request ) {

        global $wc_wholesale_prices;

        $user_id   = get_current_user_id();
        $requested = ( isset( $request['wholesale_role'] ) && is_string( $request['wholesale_role'] ) ) ? sanitize_text_field( $request['wholesale_role'] ) : '';
        $cache_key = $user_id . '|' . $requested;

        if ( ! array_key_exists( $cache_key, $this->viewer_roles_cache ) ) {
            if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_others_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
                $this->viewer_roles_cache[ $cache_key ] = null;
            } else {
                $user_roles = array_values( array_filter( (array) $wc_wholesale_prices->wwp_wholesale_roles->getUserWholesaleRole() ) );

                if ( empty( $user_roles ) ) {
                    $this->viewer_roles_cache[ $cache_key ] = array();
                } else {
                    $this->viewer_roles_cache[ $cache_key ] = array( WWP_REST_API::resolve_viewer_wholesale_role( $requested, $user_roles ) );
                }
            }
        }

        return $this->viewer_roles_cache[ $cache_key ];
    }

    /**
     * Remove the data of wholesale roles the viewer may not see from a (nested) wholesale data array.
     *
     * An array keyed by wholesale role slugs loses the keys of the roles that are not visible. In a list of rows that
     * name a role (see get_row_role()), rows of other roles and rows that name no role are removed. Arrays nested in
     * what is kept are scrubbed the same way. An emptied array stays in place.
     *
     * @since 2.3.1
     * @access private
     *
     * @param mixed    $data         Data to scrub.
     * @param string[] $viewer_roles Visible role slugs.
     * @return mixed The scrubbed data.
     */
    private function scrub_role_data( $data, $viewer_roles ) {

        if ( ! is_array( $data ) ) {
            return $data;
        }

        $has_role_row  = false;
        $has_only_ints = true;
        $is_list       = true;
        $position      = 0;

        foreach ( $data as $key => $value ) {
            $is_list       = $is_list && $key === $position++;
            $has_only_ints = $has_only_ints && is_int( $key );

            if ( is_array( $value ) && null !== $this->get_row_role( $value ) ) {
                $has_role_row = true;
            }
        }

        // Only a list (every key an integer) is a list of rows, so a role-tagged sibling in a map never turns it into one.
        $is_row_list = $has_role_row && $has_only_ints;

        $scrubbed = array();

        foreach ( $data as $key => $value ) {

            if ( is_string( $key ) && isset( $this->registered_wholesale_roles[ $key ] ) && ! in_array( $key, $viewer_roles, true ) ) {
                continue;
            }

            if ( $is_row_list && is_array( $value ) ) {
                $row_role = $this->get_row_role( $value );

                if ( null === $row_role || ! in_array( $row_role, $viewer_roles, true ) ) {
                    continue;
                }
            }

            $scrubbed[ $key ] = $this->scrub_role_data( $value, $viewer_roles );
        }

        return $is_list ? array_values( $scrubbed ) : $scrubbed;
    }

    /**
     * Get the wholesale role a quantity discount rule row names.
     *
     * WWPP writes a base currency row with a `wholesale_role` key. A row of another currency (WWPP with a currency
     * switcher) prefixes its keys with the currency code instead: `{CUR}_wholesale_role`, next to a `currency` key.
     * The hyphenated `wholesale-role` key is deliberate defence in depth: category level rows use it. A row that
     * names more than one role, or a role that is not a string, resolves to an empty string, which no viewer holds.
     *
     * @since 2.3.1
     * @access private
     *
     * @param array $row Rule row.
     * @return string|null The role slug, or null when the row names no role.
     */
    private function get_row_role( $row ) {

        $roles = array();

        foreach ( $row as $key => $value ) {
            if ( is_string( $key ) && 1 === preg_match( self::ROW_ROLE_KEY_PATTERN, $key ) ) {
                $roles[] = is_string( $value ) ? $value : '';
            }
        }

        if ( empty( $roles ) ) {
            return null;
        }

        return 1 === count( array_unique( $roles ) ) ? $roles[0] : '';
    }

    /**
     * Sort strings by length, longest first.
     *
     * @since 2.3.1
     * @access private
     *
     * @param string[] $strings Strings.
     * @return string[] Re-indexed strings.
     */
    private function sort_longest_first( array $strings ) {

        $strings = array_values( $strings );

        usort(
            $strings,
            function ( $a, $b ) {
                return strlen( $b ) - strlen( $a );
            }
        );

        return $strings;
    }

    /**
     * Get the meta key suffixes that mark a per-role wholesale price key, longest first.
     *
     * @since 2.3.1
     * @access private
     *
     * @return string[] Suffixes.
     */
    private function get_price_meta_key_suffixes() {

        if ( ! is_array( $this->price_meta_key_suffixes ) ) {
            /**
             * Filters the meta key suffixes that mark a per-role wholesale price key in the wholesale/v1 `meta_data`.
             *
             * A meta key made of a wholesale role slug and one of these suffixes is only shown to viewers of that role
             * (and to managers). Other plugins that store their own per-role pricing meta add the suffix here.
             *
             * A key that ends in one of these suffixes but starts with no registered role slug, such as a merchant's own
             * `carton_wholesale_price`, is hidden from every viewer who does not manage the store. This is by design:
             * the key cannot be told apart from the price key of a role that was deleted.
             *
             * Add suffixes only: removing a default suffix shows that per-role price meta to every wholesale/v1 viewer.
             *
             * @since 2.3.1
             *
             * @param string[] $suffixes Meta key suffixes, each starting with an underscore, for example `_wholesale_price`.
             */
            $suffixes = apply_filters( 'wwp_rest_wholesale_price_meta_key_suffixes', self::PRICE_META_KEY_SUFFIXES );
            $suffixes = array_filter( array_unique( array_filter( (array) $suffixes, 'is_string' ) ), fn( $suffix ) => strlen( $suffix ) > 1 );

            $this->price_meta_key_suffixes = $this->sort_longest_first( $suffixes );
        }

        return $this->price_meta_key_suffixes;
    }

    /**
     * Resolve the registered wholesale role that owns the part of a meta key before its price suffix.
     *
     * The part is the role slug, optionally followed by an underscore and a three letter currency code. The longest
     * registered slug wins, so a role named `wholesale` does not capture `wholesale_customer` keys.
     *
     * @since 2.3.1
     * @access private
     *
     * @param string $prefix Meta key without its price suffix.
     * @return string|null The role slug, or null when the part belongs to no registered role.
     */
    private function resolve_meta_key_role( $prefix ) {

        foreach ( $this->role_slugs_longest_first as $slug ) {
            if ( $prefix === $slug ) {
                return $slug;
            }

            if ( 0 === strpos( $prefix, $slug . '_' ) && 1 === preg_match( '/^[A-Za-z]{3}$/', substr( $prefix, strlen( $slug ) + 1 ) ) ) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Remove the meta data entries of wholesale roles the viewer may not see.
     *
     * Only keys that end in a known per-role price suffix (see PRICE_META_KEY_SUFFIXES) are role pricing data; every
     * other key is returned untouched. A price key owned by a registered role is kept for that role's viewers only. A
     * price key that no registered role owns (a deleted tier, WWPP inactive) is dropped for every viewer, whatever its
     * prefix. A merchant's own key that ends in a price suffix, such as `carton_wholesale_price`, is hidden from
     * viewers who do not manage the store, by design. Array values (for example a quantity discount rule mapping) are scrubbed like wholesale data.
     *
     * @since 2.3.1
     * @access private
     *
     * @param array    $meta_data    Meta data entries, WC_Meta_Data objects or arrays with a key and a value.
     * @param string[] $viewer_roles Visible role slugs.
     * @return array The meta data entries that the viewer may see.
     */
    private function scrub_meta_data_entries( $meta_data, $viewer_roles ) {

        if ( ! is_array( $meta_data ) ) {
            return $meta_data;
        }

        if ( ! is_array( $this->role_slugs_longest_first ) ) {
            $this->role_slugs_longest_first = $this->sort_longest_first( array_map( 'strval', array_keys( $this->registered_wholesale_roles ) ) );
        }

        $suffixes = $this->get_price_meta_key_suffixes();
        $scrubbed = array();

        foreach ( $meta_data as $entry ) {
            $data = $entry instanceof WC_Meta_Data ? $entry->get_data() : (array) $entry;
            $key  = isset( $data['key'] ) ? (string) $data['key'] : '';

            $is_price_key = false;
            $owner        = null;

            foreach ( $suffixes as $suffix ) {
                $prefix_length = strlen( $key ) - strlen( $suffix );

                if ( $prefix_length < 0 || 0 !== substr_compare( $key, $suffix, $prefix_length ) ) {
                    continue;
                }

                $is_price_key = true;
                $owner        = $this->resolve_meta_key_role( substr( $key, 0, $prefix_length ) );

                if ( null !== $owner ) {
                    break;
                }
            }

            if ( $is_price_key ) {
                if ( null !== $owner ) {
                    if ( ! in_array( $owner, $viewer_roles, true ) ) {
                        continue;
                    }
                } else {
                    // A key of a role that is no longer registered (a deleted tier, or WWPP inactive) belongs to no viewer.
                    // No WWP or WWPP post meta key ends in a price suffix without a role, so no key is exempt.
                    continue;
                }
            }

            if ( isset( $data['value'] ) && is_array( $data['value'] ) ) {
                $value = $this->scrub_role_data( $data['value'], $viewer_roles );

                if ( $value !== $data['value'] ) {
                    if ( $entry instanceof WC_Meta_Data ) {
                        $data['value'] = $value;
                        $entry         = new WC_Meta_Data( $data );
                    } else {
                        $entry['value'] = $value;
                    }
                }
            }

            $scrubbed[] = $entry;
        }

        return $scrubbed;
    }

    /**
     * Custom method to check if the request coming from wholesale endpoint.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.12
     * @since 2.3.1 Match the wholesale/v1 route case-insensitively and anchored to the namespace.
     * @access public
     * @return bool
     */
    public static function is_wholesale_endpoint( $request ) {

        return apply_filters( 'wwp_is_wholesale_endpoint', is_a( $request, 'WP_REST_Request' ) && WWP_Helper_Functions::is_wholesale_v1_route( $request->get_route() ), $request );
    }

    /**
     * Custom method to create or update product wholesale data.
     * Fires after a single object is created or updated via the REST API.
     *
     * @param WC_Product      $product        Product object.
     * @param WP_REST_Request $request        Request object.
     * @param Boolean         $create_product True is creating, False is updating.
     *
     * @since 1.12
     * @access public
     */
    public function create_update_wholesale_product( $product, $request, $create_product ) {

        do_action( 'wwp_before_create_update_wholesale_product', $product, $request, $create_product );

        // Import variables into the current symbol table from an array.
        extract( $request->get_params() ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

        // Get product type.
        $product_type = WWP_Helper_Functions::wwp_get_product_type( $product );

        // The product id.
        $product_id = $product->get_id();

        // Get product object.
        $product_obj = wc_get_product( $product_id );

        // Product types to check.
        $product_types = apply_filters( 'wwp_create_update_product_types', array( 'simple', 'variation', 'bundle', 'composite' ) );

        // Check if wholesale price is set.
        if ( isset( $wholesale_price ) && in_array( $product_type, $product_types, true ) ) {

            // Multiple wholesale price is set.
            if ( is_array( $wholesale_price ) ) {

                foreach ( $wholesale_price as $role => $price ) {

                    // Validate if wholesale role exist.
                    if ( is_numeric( $price ) && array_key_exists( $role, $this->registered_wholesale_roles ) ) {

                        $product_obj->update_meta_data( $role . '_wholesale_price', $price );
                        $product_obj->update_meta_data( $role . '_have_wholesale_price', 'yes' );

                    }

                    // If user updates the wholesale and if its empty still do update the meta.
                    if ( ! $create_product && empty( $price ) ) {
                        $product_obj->update_meta_data( $role . '_wholesale_price', $price );
                    }
                }

                // Set sale price if available.
                // Multiple wholesale price is set.
                if ( isset( $wholesale_sale_price ) && is_array( $wholesale_sale_price ) ) {

                    foreach ( $wholesale_sale_price as $role => $sale_price ) {

                        // Validate if wholesale role exist.
                        if ( is_numeric( $sale_price ) && array_key_exists( $role, $this->registered_wholesale_roles ) ) {

                            $product_obj->update_meta_data( $role . '_wholesale_sale_price', $sale_price );
                            $product_obj->update_meta_data( $role . '_have_wholesale_sale_price', 'yes' );

                        }

                        // If user updates the wholesale and if its empty still do update the meta.
                        if ( ! $create_product && empty( $sale_price ) ) {
                            $product_obj->update_meta_data( $role . '_wholesale_sale_price', $sale_price );
                        }
                    }
                }

                // save product.
                $product_obj->save();
            }
        }

        do_action( 'wwp_after_create_update_wholesale_product', $product, $request, $create_product );
    }

    /**
     * Custom method that checks if wholesale price is valid
     *
     * @param WP_REST_Request $request                    Request object.
     * @param array           $registered_wholesale_roles Registered wholesale roles.
     * @param string          $type                       Type of request.
     *
     * @since 1.16
     * @since 2.1.7 Allow empty string for wholesale price to delete wholesale price.
     * @access public
     * @return bool|WP_Error
     */
    public static function validate_wholesale_price( $request, $registered_wholesale_roles, $type = 'product' ) {

        $method = $request->get_method();
        switch ( $method ) {
            case 'PUT':
                $method = 'update';
                break;
            case 'POST':
                $method = 'create';
                break;
        }

        if ( isset( $request['wholesale_price'] ) && is_array( $request['wholesale_price'] ) ) {

            $invalid_roles           = array();
            $invalid_wholesale_price = array();

            foreach ( $request['wholesale_price'] as $role => $wholesale_price ) {
                if ( ! array_key_exists( $role, $registered_wholesale_roles ) ) {
                    $invalid_roles[] = $role;
                }

                if ( ! is_numeric( $wholesale_price ) && '' !== $wholesale_price ) {
                    $invalid_wholesale_price[ $role ] = $wholesale_price;
                }
            }

            if ( ! empty( $invalid_roles ) || ! empty( $invalid_wholesale_price ) ) {
                return new WP_Error(
                    'wholesale_rest_' . $type . '_cannot_' . $method,
                    // translators: %s: method name.
                    sprintf( __( 'Unable to %s. Invalid wholesale price.', 'woocommerce-wholesale-prices' ), $method ),
                    array(
                        'status'                  => 400,
                        'invalid_roles'           => $invalid_roles,
                        'invalid_wholesale_price' => $invalid_wholesale_price,
                    )
                );
            } else {
                return true; // This is a valid parameter.
            }
        }

        // translators: %s: method name.
        return new WP_Error( 'wholesale_rest_' . $type . '_cannot_' . $method, sprintf( __( 'Unable to %s. Invalid wholesale price.', 'woocommerce-wholesale-prices' ), $method ), array( 'status' => 400 ) );
    }

    /**
     * Override the parent method.
     * Added validation for wholesale role.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.12
     * @access public
     * @return WP_REST_Response|WP_Error
     */
    public function get_items( $request ) {

        do_action( 'wwp_before_product_get_items', $request );

        $wholesale_role = isset( $request['wholesale_role'] ) ? sanitize_text_field( $request['wholesale_role'] ) : '';

        if ( ! empty( $wholesale_role ) && ! isset( $this->registered_wholesale_roles[ $wholesale_role ] ) ) {
            return new WP_Error( 'wholesale_rest_product_cannot_view', __( 'Invalid wholesale role.', 'woocommerce-wholesale-prices' ), array( 'status' => 400 ) );
        }

        $response = parent::get_items( $request );

        do_action( 'wwp_after_product_get_items', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     * Added validation.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.12
     * @access public
     * @return WP_REST_Response|WP_Error
     */
    public function get_item( $request ) {

        $extra_checks = apply_filters(
            "wwp_before_get_item_{$this->post_type}_extra_check",
            array(
                'is_valid' => true,
                'message'  => '',
            ),
            $request
        );

        if ( isset( $extra_checks['is_valid'] ) && ! $extra_checks['is_valid'] ) {
            return $extra_checks['message'];
        }

        do_action( 'wwp_before_product_get_item', $request );

        $wholesale_role = isset( $request['wholesale_role'] ) ? sanitize_text_field( $request['wholesale_role'] ) : '';

        if ( ! empty( $wholesale_role ) && ! isset( $this->registered_wholesale_roles[ $wholesale_role ] ) ) {
            return new WP_Error( 'wholesale_rest_product_cannot_view', __( 'Invalid wholesale role.', 'woocommerce-wholesale-prices' ), array( 'status' => 400 ) );
        }

        $only_return_wholesale_products = ! empty( $request['return_wholesale_products'] ) ? filter_var( $request['return_wholesale_products'], FILTER_VALIDATE_BOOLEAN ) : false;

        // Skip checking if wholesale product when general discount is set for this current wholesale role
        // If wholesale_customer is set and if "only_return_wholesale_products" parameter is true OR WWPP "Only show wholesale products to wholesale users" option is enabled then proceed checking if valid wholesale product.
        if ( apply_filters( 'wwp_general_discount_is_set', false, $request ) === false && ( $only_return_wholesale_products || apply_filters( 'wwp_only_show_wholesale_products_to_wholesale_users', false, $request ) ) ) {

            if ( empty( $wholesale_role ) ) {
                return new WP_Error( 'wholesale_rest_product_cannot_view', __( 'Cannot view, please provide wholesale_role parameter.', 'woocommerce-wholesale-prices' ), array( 'status' => 400 ) );
            }

            $product              = wc_get_product( $request['id'] );
            $wholesale_data       = WWP_Wholesale_Prices::get_product_wholesale_price_on_shop_v3( $request['id'], array( $wholesale_role ) );
            $wholesale_variations = WWP_Helper_Functions::get_formatted_meta_data( $product, $wholesale_role . '_variations_with_wholesale_price' );

            // If not variable type and wholesale price is empty return error.
            // If variable type and no wholesale variation then return error.
            if (
                ( ! $product->is_type( 'variable' ) && isset( $wholesale_data['wholesale_price'] ) && empty( $wholesale_data['wholesale_price'] ) )
                ||
                ( $product->is_type( 'variable' ) && empty( $wholesale_variations ) )
            ) {
                return new WP_Error( 'wholesale_rest_cannot_view', __( 'Not a wholesale product.', 'woocommerce-wholesale-prices' ), array( 'status' => rest_authorization_required_code() ) );
            }
        }

        $response = parent::get_item( $request );

        do_action( 'wwp_after_product_get_item', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     * Added validation.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.12
     * @access public
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( $request ) {

        do_action( 'wwp_before_product_create_item', $request );

        if ( isset( $request['wholesale_price'] ) && 'variable' !== $request['type'] ) {

            // Check if wholesale price is set. Make wholesale price as the basis to create wholesale product.
            $error = self::validate_wholesale_price( $request, $this->registered_wholesale_roles );

            if ( is_a( $error, 'WP_Error' ) ) {
                return $error;
            }
        }

        $response = parent::create_item( $request );

        do_action( 'wwp_after_product_create_item', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     * Added validation.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @since 1.16
     * @access public
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {

        do_action( 'wwp_before_product_update_item', $request );

        if ( isset( $request['wholesale_price'] ) ) {

            // Check if wholesale price is set. Make wholesale price as the basis to create wholesale product.
            $error = self::validate_wholesale_price( $request, $this->registered_wholesale_roles );

            if ( is_a( $error, 'WP_Error' ) ) {
                return $error;

            }
        }

        $response = parent::update_item( $request );

        do_action( 'wwp_after_product_update_item', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     *
     * @param  WP_REST_Request $request Full details about the request.
     *
     * @since 1.12.0
     * @access public
     * @return bool|WP_Error
     */
    public function delete_item( $request ) {

        do_action( 'wwp_before_product_delete_item', $request );

        $response = parent::delete_item( $request );

        do_action( 'wwp_after_product_delete_item', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     * Bulk create, update and delete items.
     * Note: This function is a copy of function batch_items from WC_REST_Controller.
     *       This will override the function set in parent (WC_REST_Controller).
     *       The only code added here is $_item->set_route($request->get_route()), this will be needed to perform create and update.
     *       Also added a code in update and delete that passes the query parmeters in order to trigger our custom parameters
     *       like show_meta_data, show_categories, and return_wholesale_products. This is the code added $_item->set_query_params($query);
     *
     * @since  1.16
     * @param WP_REST_Request $request        Full details about the request.
     * @param Object          $controller     WWP_REST_Wholesale_Products_V1_Controller|WWP_REST_Wholesale_Product_Variations_V1_Controller.
     * @return array Of WP_Error or WP_REST_Response.
     */
    public function batch_items( $request, $controller = null ) {

        if ( is_null( $controller ) ) {
            $controller = $this;
        }

        do_action( 'wwp_before_product_batch_update', $request );

        /**
         * REST Server
         *
         * @var WP_REST_Server $wp_rest_server
         */
        global $wp_rest_server;

        // Get the request params.
        $items    = array_filter( $request->get_params() );
        $query    = $request->get_query_params();
        $response = array();

        // Check batch limit.
        $limit = $controller->check_batch_limit( $items );
        if ( is_wp_error( $limit ) ) {
            return $limit;
        }

        if ( ! empty( $items['create'] ) ) {
            foreach ( $items['create'] as $item ) {
                $_item = new WP_REST_Request( 'POST' );

                // Set the route. This is needed in order to perform create, update wholesale data.
                $_item->set_route( $request->get_route() );

                // Default parameters.
                $defaults = array();
                $schema   = $controller->get_public_item_schema();
                foreach ( $schema['properties'] as $arg => $options ) {
                    if ( isset( $options['default'] ) ) {
                        $defaults[ $arg ] = $options['default'];
                    }
                }
                $_item->set_default_params( $defaults );

                // Set request parameters.
                $_item->set_body_params( $item );

                // Set query (GET) parameters.
                $_item->set_query_params( $query );

                // Create item.
                $_response = $controller->create_item( $_item );

                if ( is_wp_error( $_response ) ) {
                    $response['create'][] = array(
                        'id'    => 0,
                        'error' => array(
                            'code'    => $_response->get_error_code(),
                            'message' => $_response->get_error_message(),
                            'data'    => $_response->get_error_data(),
                        ),
                    );
                } else {
                    $response['create'][] = $wp_rest_server->response_to_data( $_response, '' );
                }
            }
        }

        if ( ! empty( $items['update'] ) ) {
            foreach ( $items['update'] as $item ) {
                $_item = new WP_REST_Request( 'PUT' );

                // Set the route. This is needed in order to perform create, update wholesale data.
                $_item->set_route( $request->get_route() );

                // Set query (GET) parameters.
                $_item->set_query_params( $query );

                // Set request parameters.
                $_item->set_body_params( $item );

                // Update item.
                $_response = $controller->update_item( $_item );

                if ( is_wp_error( $_response ) ) {
                    $response['update'][] = array(
                        'id'    => $item['id'],
                        'error' => array(
                            'code'    => $_response->get_error_code(),
                            'message' => $_response->get_error_message(),
                            'data'    => $_response->get_error_data(),
                        ),
                    );
                } else {
                    $response['update'][] = $wp_rest_server->response_to_data( $_response, '' );
                }
            }
        }

        if ( ! empty( $items['delete'] ) ) {
            foreach ( $items['delete'] as $id ) {
                $id = (int) $id;

                if ( 0 === $id ) {
                    continue;
                }

                $_item = new WP_REST_Request( 'DELETE' );

                // Set the route. This is needed in order to perform create, update wholesale data.
                $_item->set_route( $request->get_route() );

                // Set query (GET) parameters.
                $_item->set_query_params(
                    array_merge(
                        array(
                            'id'    => $id,
                            'force' => true,
                        ),
                        $query
                    )
                );

                // Delete item.
                $_response = $controller->delete_item( $_item );

                if ( is_wp_error( $_response ) ) {
                    $response['delete'][] = array(
                        'id'    => $id,
                        'error' => array(
                            'code'    => $_response->get_error_code(),
                            'message' => $_response->get_error_message(),
                            'data'    => $_response->get_error_data(),
                        ),
                    );
                } else {
                    $response['delete'][] = $wp_rest_server->response_to_data( $_response, '' );
                }
            }
        }

        do_action( 'wwp_after_product_batch_update', $request, $response );

        return $response;
    }

    /**
     * Override the parent method.
     * Add wholesale product query params.
     *
     * @since 2.2.5
     * @return array
     */
    public function get_collection_params() {
        $wholesale_price_properties = array();

        foreach ( $this->registered_wholesale_roles as $role => $data ) {
            // Validate $data is an array to prevent fatal errors in PHP 8.0+ when accessing array keys.
            if ( ! is_array( $data ) || ! isset( $data['roleName'] ) ) {
                continue;
            }
            $wholesale_price_properties[ $role ] = array(
                // translators: %s: wholesale role name.
                'description'       => sprintf( __( 'Wholesale price for %s', 'woocommerce-wholesale-prices' ), $data['roleName'] ),
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            );
        }

        $params = array(
            'wholesale_price' => array(
                'description' => __( 'The product wholesale price.', 'woocommerce-wholesale-prices' ),
                'type'        => 'object',
                'properties'  => $wholesale_price_properties,
            ),
        );

        $params = array_merge( parent::get_collection_params(), $params );

        return apply_filters( 'wwp_rest_wholesale_product_get_collection_params', $params, $this );
    }

    /**
     * Override the parent method.
     * Option to filter properties to return.
     * This useful if we only return specific fields in the response.
     *
     * @since 1.16
     *
     * @param WP_REST_Request $request Full details about the request.
     * @param string          $post_type Post type.
     * @return array
     */
    public function get_fields_for_response( $request, $post_type = 'product' ) {
        $properties = parent::get_fields_for_response( $request );

        return apply_filters( "wwp_rest_wholesale_{$post_type}_properties", $properties, $request );
    }
}
