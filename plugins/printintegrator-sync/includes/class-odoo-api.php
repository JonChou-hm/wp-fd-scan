<?php
/**
 * Odoo JSON-RPC API Client
 *
 * Handles all HTTP communication with the Odoo backend:
 *   - Session authentication (uid + session token)
 *   - API key authentication (Odoo 14+)
 *   - model.read / model.search_read / model.create / model.write
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_API {

    /** @var string */
    private $url;

    /** @var string */
    private $db;

    /** @var string */
    private $username;

    /** @var string */
    private $password;

    /** @var string|null  e.g. "some_api_key_here" */
    private $api_key;

    /** @var int|null  Odoo user id after authentication */
    private $uid = null;

    /** @var string  Error message from last operation */
    public $last_error = '';

    // ------------------------------------------------------------------ //
    //  Constructor                                                         //
    // ------------------------------------------------------------------ //

    public function __construct( $url, $db, $username, $password, $api_key = '' ) {
        $this->url      = rtrim( $url, '/' );
        $this->db       = $db;
        $this->username = $username;
        $this->password = $password;
        $this->api_key  = $api_key ?: '';
    }

    /** Build from saved WordPress options. */
    public static function from_settings() {
        $opts = get_option( 'storecanvas_settings', [] );
        return new self(
            $opts['odoo_url']      ?? '',
            $opts['odoo_db']       ?? '',
            $opts['odoo_username'] ?? '',
            $opts['odoo_password'] ?? '',
            $opts['odoo_api_key']  ?? '',
        );
    }

    // ------------------------------------------------------------------ //
    //  JSON-RPC transport                                                  //
    // ------------------------------------------------------------------ //

    /**
     * Send a JSON-RPC 2.0 request to Odoo.
     *
     * @param string $endpoint  e.g. /web/session/authenticate
     * @param array  $params
     * @return array|WP_Error
     */
    private function jsonrpc( $endpoint, $params ) {
        $payload = wp_json_encode( [
            'jsonrpc' => '2.0',
            'method'  => 'call',
            'id'      => 1,
            'params'  => $params,
        ] );

        $headers = [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ];

        // If API key is set, use HTTP Basic Auth instead of session cookies
        if ( $this->api_key ) {
            $credentials = base64_encode( $this->api_key . ':' . $this->api_key );
            $headers['Authorization'] = 'Basic ' . $credentials;
        }

        $response = wp_remote_post( $this->url . $endpoint, [
            'method'    => 'POST',
            'timeout'   => 30,
            'headers'   => $headers,
            'body'      => $payload,
            'sslverify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ] );

        if ( is_wp_error( $response ) ) {
            $this->last_error = $response->get_error_message();
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            $msg = $body['error']['data']['message'] ?? $body['error']['message'] ?? 'Unknown Odoo error';
            $this->last_error = $msg;
            return new WP_Error( 'odoo_api_error', $msg );
        }

        return $body['result'] ?? [];
    }

    // ------------------------------------------------------------------ //
    //  Authentication                                                      //
    // ------------------------------------------------------------------ //

    /**
     * Authenticate and store the uid.
     * Returns true on success, false on failure.
     */
    public function authenticate() {
        if ( $this->uid ) {
            return true;
        }

        // Use API key auth (Odoo 14+): uid = call common/version then authenticate
        $password = $this->api_key ?: $this->password;

        $result = $this->jsonrpc( '/web/session/authenticate', [
            'db'       => $this->db,
            'login'    => $this->username,
            'password' => $password,
        ] );

        if ( is_wp_error( $result ) ) {
            return false;
        }

        $uid = $result['uid'] ?? null;
        if ( ! $uid ) {
            $this->last_error = 'Authentication failed — invalid credentials or database name.';
            return false;
        }

        $this->uid = (int) $uid;
        return true;
    }

    // ------------------------------------------------------------------ //
    //  ORM helpers                                                         //
    // ------------------------------------------------------------------ //

    /**
     * Call a method on an Odoo model.
     *
     * @param string $model   e.g. 'product.product'
     * @param string $method  e.g. 'search_read'
     * @param array  $args    positional arguments
     * @param array  $kwargs  keyword arguments
     * @return mixed|WP_Error
     */
    public function call( $model, $method, $args = [], $kwargs = [] ) {
        if ( ! $this->authenticate() ) {
            return new WP_Error( 'odoo_auth', $this->last_error );
        }

        return $this->jsonrpc( '/web/dataset/call_kw', [
            'model'   => $model,
            'method'  => $method,
            'args'    => $args,
            'kwargs'  => $kwargs,
        ] );
    }

    /**
     * Search and read records from an Odoo model.
     *
     * @param string $model
     * @param array  $domain   e.g. [['default_code', '=', 'SKU001']]
     * @param array  $fields   e.g. ['id', 'name', 'default_code']
     * @param int    $limit
     * @return array|WP_Error
     */
    public function search_read( $model, $domain = [], $fields = [], $limit = 100 ) {
        return $this->call( $model, 'search_read', [ $domain ], [
            'fields' => $fields,
            'limit'  => $limit,
        ] );
    }

    /**
     * Create a record on an Odoo model.
     *
     * @param string $model
     * @param array  $vals
     * @return int|WP_Error  New record ID
     */
    public function create( $model, $vals ) {
        return $this->call( $model, 'create', [ $vals ] );
    }

    /**
     * Write (update) one or more records on an Odoo model.
     *
     * @param string    $model
     * @param int|int[] $ids
     * @param array     $vals
     * @return bool|WP_Error
     */
    public function write( $model, $ids, $vals ) {
        if ( ! is_array( $ids ) ) {
            $ids = [ $ids ];
        }
        return $this->call( $model, 'write', [ $ids, $vals ] );
    }

    /**
     * Find a product.product in Odoo by SKU (default_code).
     *
     * @param string $sku
     * @return array|null  Odoo record array or null if not found
     */
    public function find_product_by_sku( $sku ) {
        $result = $this->search_read(
            'product.product',
            [ [ 'default_code', '=', $sku ] ],
            [ 'id', 'name', 'default_code', 'qty_available' ],
            1
        );
        if ( is_wp_error( $result ) || empty( $result ) ) {
            return null;
        }
        return $result[0];
    }

    /**
     * Update stock via stock.quant (same mechanism used by the Odoo module).
     *
     * @param int    $product_id   Odoo product.product id
     * @param float  $qty
     * @param int    $location_id  Odoo stock.location id
     * @return bool|WP_Error
     */
    public function update_stock( $product_id, $qty, $location_id ) {
        // Find existing quant
        $quants = $this->search_read(
            'stock.quant',
            [ [ 'product_id', '=', $product_id ], [ 'location_id', '=', $location_id ] ],
            [ 'id', 'quantity', 'inventory_quantity' ],
            1
        );

        if ( is_wp_error( $quants ) ) {
            return $quants;
        }

        if ( ! empty( $quants ) ) {
            $quant_id = $quants[0]['id'];
            $write_result = $this->write( 'stock.quant', $quant_id, [
                'inventory_quantity' => (float) $qty,
            ] );
            if ( is_wp_error( $write_result ) ) {
                return $write_result;
            }
            // Apply inventory adjustment
            return $this->call( 'stock.quant', 'action_apply_inventory', [ [ $quant_id ] ] );
        } else {
            // Create quant and apply
            $new_id = $this->create( 'stock.quant', [
                'product_id'         => $product_id,
                'location_id'        => $location_id,
                'inventory_quantity' => (float) $qty,
            ] );
            if ( is_wp_error( $new_id ) ) {
                return $new_id;
            }
            return $this->call( 'stock.quant', 'action_apply_inventory', [ [ $new_id ] ] );
        }
    }

    /**
     * Test the connection: authenticate and return version info.
     *
     * @return array|WP_Error
     */
    public function test_connection() {
        $ok = $this->authenticate();
        if ( ! $ok ) {
            return new WP_Error( 'odoo_auth', $this->last_error );
        }

        $version = $this->jsonrpc( '/web/webclient/version_info', [] );
        return [
            'uid'            => $this->uid,
            'server_version' => is_array( $version ) ? ( $version['server_version'] ?? '?' ) : '?',
        ];
    }
}
