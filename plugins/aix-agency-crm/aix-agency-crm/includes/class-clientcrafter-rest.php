<?php
/**
 * REST API for AIX Agency CRM workspace.
 *
 * @package ClientCrafter
 */


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Namespace clientcrafter/v1 — CRUD, search, reorder, AI proxy.
 */
class ClientCrafter_REST {

    public const NS = 'clientcrafter/v1';

    /**
     * @var array<string, array<string, mixed>>
     */
    private $resources = array();

    public function __construct() {
        $this->resources = array(
            'companies'  => array(
                'table'    => 'companies',
                'singular' => 'company',
                'columns'  => array( 'name', 'domain', 'industry', 'status', 'metadata' ),
                'required' => array( 'name' ),
            ),
            'people'     => array(
                'table'    => 'people',
                'singular' => 'person',
                'columns'  => array( 'company_id', 'first_name', 'last_name', 'email', 'phone', 'title', 'metadata' ),
                'required' => array(),
            ),
            'pipelines'  => array(
                'table'    => 'pipelines',
                'singular' => 'pipeline',
                'columns'  => array( 'name', 'slug', 'is_default', 'position' ),
                'required' => array( 'name' ),
            ),
            'deals'      => array(
                'table'    => 'deals',
                'singular' => 'deal',
                'columns'  => array( 'pipeline_id', 'stage_id', 'company_id', 'person_id', 'title', 'amount', 'currency', 'status', 'position', 'closed_at', 'metadata' ),
                'required' => array( 'pipeline_id', 'stage_id', 'title' ),
            ),
            'tasks'      => array(
                'table'    => 'tasks',
                'singular' => 'task',
                'columns'  => array( 'deal_id', 'company_id', 'person_id', 'title', 'body', 'due_at', 'status', 'position' ),
                'required' => array( 'title' ),
            ),
            'notes'      => array(
                'table'    => 'notes',
                'singular' => 'note',
                'columns'  => array( 'entity_type', 'entity_id', 'body' ),
                'required' => array( 'entity_type', 'entity_id', 'body' ),
            ),
            'views'      => array(
                'table'    => 'views',
                'singular' => 'view',
                'columns'  => array( 'name', 'view_type', 'filters', 'sort', 'is_shared' ),
                'required' => array( 'name' ),
            ),
        );

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        foreach ( $this->resources as $slug => $config ) {
            register_rest_route(
                self::NS,
                '/' . $slug,
                array(
                    array(
                        'methods'             => WP_REST_Server::READABLE,
                        'callback'            => array( $this, 'list_items' ),
                        'permission_callback' => array( $this, 'can_view' ),
                        'args'                => $this->pagination_args(),
                    ),
                    array(
                        'methods'             => WP_REST_Server::CREATABLE,
                        'callback'            => array( $this, 'create_item' ),
                        'permission_callback' => array( $this, 'can_edit' ),
                    ),
                )
            );

            register_rest_route(
                self::NS,
                '/' . $slug . '/(?P<id>\d+)',
                array(
                    array(
                        'methods'             => WP_REST_Server::READABLE,
                        'callback'            => array( $this, 'get_item' ),
                        'permission_callback' => array( $this, 'can_view' ),
                    ),
                    array(
                        'methods'             => WP_REST_Server::EDITABLE,
                        'callback'            => array( $this, 'update_item' ),
                        'permission_callback' => array( $this, 'can_edit' ),
                    ),
                    array(
                        'methods'             => WP_REST_Server::DELETABLE,
                        'callback'            => array( $this, 'delete_item' ),
                        'permission_callback' => array( $this, 'can_delete' ),
                    ),
                )
            );
        }

        register_rest_route(
            self::NS,
            '/deals/reorder',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'reorder_deals' ),
                'permission_callback' => array( $this, 'can_edit' ),
            )
        );

        register_rest_route(
            self::NS,
            '/search',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'search' ),
                'permission_callback' => array( $this, 'can_view' ),
                'args'                => array(
                    'q'     => array(
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'limit' => array(
                        'default' => 20,
                        'type'    => 'integer',
                    ),
                ),
            )
        );


        register_rest_route(
            self::NS,
            '/stages',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_stages' ),
                    'permission_callback' => array( $this, 'can_view' ),
                    'args'                => array(
                        'pipeline_id' => array( 'type' => 'integer', 'required' => false ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_stage' ),
                    'permission_callback' => array( $this, 'can_edit' ),
                ),
            )
        );

        register_rest_route(
            self::NS,
            '/stages/reorder',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'reorder_stages' ),
                'permission_callback' => array( $this, 'can_edit' ),
            )
        );

        register_rest_route(
            self::NS,
            '/stages/(?P<id>\d+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_stage' ),
                    'permission_callback' => array( $this, 'can_edit' ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_stage' ),
                    'permission_callback' => array( $this, 'can_delete' ),
                ),
            )
        );

        register_rest_route(
            self::NS,
            '/analytics/mrr',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'mrr_summary' ),
                'permission_callback' => array( $this, 'can_view' ),
            )
        );

        register_rest_route(
            self::NS,
            '/activities',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_activities' ),
                'permission_callback' => array( $this, 'can_view' ),
                'args'                => array(
                    'entity_type' => array( 'type' => 'string', 'required' => false ),
                    'entity_id'   => array( 'type' => 'integer', 'required' => false ),
                    'page'        => array( 'default' => 1, 'type' => 'integer' ),
                    'per_page'    => array( 'default' => 50, 'type' => 'integer' ),
                ),
            )
        );

        register_rest_route(
            self::NS,
            '/settings',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_settings' ),
                    'permission_callback' => array( $this, 'can_view' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'update_settings' ),
                    'permission_callback' => array( $this, 'can_manage_settings' ),
                ),
            )
        );

        register_rest_route(
            self::NS,
            '/cloud/connect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cloud_connect' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
            )
        );

        register_rest_route(
            self::NS,
            '/cloud/disconnect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cloud_disconnect' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
            )
        );

        register_rest_route(
            self::NS,
            '/cloud/usage',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'cloud_usage' ),
                'permission_callback' => array( $this, 'can_view' ),
            )
        );

        register_rest_route(
            self::NS,
            '/seed-sample',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'seed_sample' ),
                'permission_callback' => array( $this, 'can_edit' ),
            )
        );

        register_rest_route(
            self::NS,
            '/remove-sample',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'remove_sample' ),
                'permission_callback' => array( $this, 'can_delete' ),
            )
        );

        register_rest_route(
            self::NS,
            '/ai/run',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'ai_run' ),
                'permission_callback' => array( $this, 'can_run_copilot' ),
            )
        );

        register_rest_route(
            self::NS,
            '/usage-log',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_usage_log' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
                'args'                => array(
                    'page'     => array( 'default' => 1, 'type' => 'integer' ),
                    'per_page' => array( 'default' => 50, 'type' => 'integer' ),
                ),
            )
        );

        register_rest_route(
            self::NS,
            '/system-info',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'system_info' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
            )
        );

        register_rest_route(
            self::NS,
            '/role-caps',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'update_role_caps' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
            )
        );

        register_rest_route(
            self::NS,
            '/onboarding',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'complete_onboarding' ),
                'permission_callback' => array( $this, 'can_manage_settings' ),
            )
        );

        register_rest_route(
            self::NS,
            '/feedback',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'submit_feedback' ),
                'permission_callback' => array( $this, 'can_view' ),
            )
        );
    }

    /**
     * @return bool
     */
    public function can_manage() {
        return $this->can_view();
    }

    /**
     * @return bool
     */
    public function can_view() {
        return ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::VIEW_RECORDS );
    }

    /**
     * @return bool
     */
    public function can_edit() {
        return $this->can_view() && ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::EDIT_RECORDS );
    }

    /**
     * @return bool
     */
    public function can_delete() {
        return $this->can_view() && ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::DELETE_RECORDS );
    }

    /**
     * @return bool
     */
    public function can_manage_settings() {
        return ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::MANAGE_SETTINGS );
    }

    /**
     * @return bool
     */
    public function can_import_export() {
        return $this->can_view() && ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::IMPORT_EXPORT );
    }

    /**
     * Permission for POST /ai/run.
     *
     * Needs the Copilot capability and the record-view capability. When the
     * action references CRM records by ID, the user must also be allowed to
     * view each of those records (same check as GET /companies/<id> etc.).
     *
     * @param WP_REST_Request $request Request.
     * @return bool|WP_Error
     */
    public function can_run_copilot( $request = null ) {
        if ( ! $this->can_use_copilot() || ! $this->can_view() ) {
            return false;
        }
        if ( ! $request instanceof WP_REST_Request ) {
            return true;
        }
        $body = $request->get_json_params();
        if ( ! is_array( $body ) ) {
            return true;
        }
        foreach ( self::ai_record_refs( $body ) as $ref ) {
            if ( ! ClientCrafter_Capabilities::current_user_can_view_record( $ref['type'], $ref['id'] ) ) {
                return new WP_Error(
                    'rest_forbidden',
                    __( 'You are not allowed to view this record.', 'aix-agency-crm' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }
        }
        return true;
    }

    /**
     * CRM records an AI Copilot request reads by ID.
     *
     * @param array<string, mixed> $body Raw /ai/run JSON body.
     * @return array<int, array{type: string, id: int}>
     */
    public static function ai_record_refs( array $body ) {
        $payload = ( isset( $body['payload'] ) && is_array( $body['payload'] ) ) ? $body['payload'] : array();
        $refs    = array();
        if ( isset( $payload['company_id'] ) && absint( $payload['company_id'] ) > 0 ) {
            $refs[] = array( 'type' => 'company', 'id' => absint( $payload['company_id'] ) );
        }
        if ( isset( $payload['entity_id'] ) && absint( $payload['entity_id'] ) > 0 ) {
            $type   = isset( $payload['entity_type'] ) ? sanitize_key( (string) $payload['entity_type'] ) : '';
            $refs[] = array( 'type' => $type, 'id' => absint( $payload['entity_id'] ) );
        }
        return $refs;
    }

    /**
     * @return bool
     */
    public function can_use_copilot() {
        return ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::USE_COPILOT );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function pagination_args() {
        return array(
            'page'     => array( 'default' => 1, 'type' => 'integer' ),
            'per_page' => array( 'default' => 50, 'type' => 'integer' ),
            'orderby'  => array( 'default' => 'id', 'type' => 'string' ),
            'order'    => array( 'default' => 'DESC', 'type' => 'string' ),
            'search'   => array( 'default' => '', 'type' => 'string' ),
        );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_items( WP_REST_Request $request ) {
        $slug   = $this->route_resource( $request );
        $config = $this->resource_config( $slug );
        if ( is_wp_error( $config ) ) {
            return $config;
        }

        global $wpdb;
        $table    = ClientCrafter_Db::table( $config['table'] );
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $per_page = min( 200, max( 1, (int) $request->get_param( 'per_page' ) ) );
        $offset   = ( $page - 1 ) * $per_page;
        $filters  = $this->list_filters( $slug, $request );
        $order    = $this->list_order_args( $slug, $request );

        // View types an add-on hides from the list (by type, applied after the query).
        $excluded_views = array();
        if ( 'views' === $slug ) {
            $args = apply_filters( 'clientcrafter_rest_view_query_args', array(), $request );
            if ( is_array( $args ) && ! empty( $args['exclude_view_types'] ) && is_array( $args['exclude_view_types'] ) ) {
                $excluded_views = array_filter( array_map( 'sanitize_key', array_map( 'strval', $args['exclude_view_types'] ) ) );
            }
        }

        $restricted = ClientCrafter_Access::is_restricted_mode() && ClientCrafter_Access::is_access_controlled( $config['table'] );
        if ( $restricted || $excluded_views ) {
            // Page through the matching rows and keep only those the user may
            // access (or that are not hidden view types), so rows and totals agree.
            $found = ClientCrafter_Access::scan(
                function ( $limit, $cursor ) use ( $slug, $table, $filters, $order ) {
                    return $this->query_list_rows( $slug, $table, $filters, $order, $limit, $cursor );
                },
                function ( $row ) use ( $config, $restricted, $excluded_views ) {
                    if ( $excluded_views && in_array( (string) ( $row->view_type ?? '' ), $excluded_views, true ) ) {
                        return false;
                    }
                    return ! $restricted || ClientCrafter_Access::can_access_row( $config['table'], $row );
                },
                $offset,
                $per_page
            );
            $rows  = $found['rows'];
            $total = $found['total'];
        } else {
            $total = $this->count_list_rows( $slug, $table, $filters );
            $rows  = $this->query_list_rows( $slug, $table, $filters, $order, $per_page, $offset );
        }

        // Avoid N+1 stage queries when listing pipelines.
        $stages_by_pipeline = array();
        if ( 'pipelines' === $slug ) {
            $stages_by_pipeline = $this->stages_grouped_by_pipeline();
        }

        $items = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( null === $formatted ) {
                continue;
            }
            if ( 'pipelines' === $slug && isset( $formatted['id'] ) ) {
                $pid                 = (int) $formatted['id'];
                $formatted['stages'] = $stages_by_pipeline[ $pid ] ?? array();
                $items[]             = $formatted;
                continue;
            }
            $presented = $this->present_row( $slug, $formatted, $request );
            if ( is_wp_error( $presented ) ) {
                continue;
            }
            $items[] = $presented;
        }

        $response = rest_ensure_response( $items );
        $response->header( 'X-WP-Total', (string) $total );
        $response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / max( 1, $per_page ) ) );
        return $response;
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_item( WP_REST_Request $request ) {
        $slug   = $this->route_resource( $request );
        $config = $this->resource_config( $slug );
        if ( is_wp_error( $config ) ) {
            return $config;
        }

        $id  = (int) $request['id'];
        $row = $this->fetch_row( $config['table'], $id );
        if ( is_wp_error( $row ) ) {
            return $row;
        }
        $denied = $this->check_row_access( $config['table'], $id );
        if ( $denied ) {
            return $denied;
        }
        $presented = $this->present_row( $slug, $row, $request );
        if ( is_wp_error( $presented ) ) {
            return $presented;
        }
        return rest_ensure_response( $presented );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( WP_REST_Request $request ) {
        $slug   = $this->route_resource( $request );
        $config = $this->resource_config( $slug );
        if ( is_wp_error( $config ) ) {
            return $config;
        }

        $data = $this->prepare_write_data( $config, $request, true );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        $denied = $this->check_link_access( $config['table'], $data['row'] );
        if ( $denied ) {
            return $denied;
        }
        $data = $this->stamp_closed_at( $slug, $data, null );

        global $wpdb;
        $table = ClientCrafter_Db::table( $config['table'] );
        $inserted = $wpdb->insert( $table, $data['row'], $data['formats'] );
        if ( false === $inserted ) {
            return new WP_Error( 'db_error', __( 'Could not save the record.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }

        $id = (int) $wpdb->insert_id;
        if ( 'pipelines' === $slug ) {
            ClientCrafter_Db::insert_default_stages( $id );
        }

        $row = $this->fetch_row( $config['table'], $id );
        if ( is_wp_error( $row ) ) {
            return $row;
        }
        $presented = $this->present_row( $slug, $row, $request );
        if ( is_wp_error( $presented ) ) {
            return $presented;
        }

        $this->log_activity( 'created', $config['singular'], $id, $presented['title'] ?? $presented['name'] ?? '' );
        do_action( 'clientcrafter_record_created', $slug, $presented );

        return rest_ensure_response( $presented );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( WP_REST_Request $request ) {
        $slug   = $this->route_resource( $request );
        $config = $this->resource_config( $slug );
        if ( is_wp_error( $config ) ) {
            return $config;
        }

        $id = (int) $request['id'];
        if ( ! $this->row_exists( $config['table'], $id ) ) {
            return new WP_Error( 'not_found', __( 'Record not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $denied = $this->check_row_access( $config['table'], $id );
        if ( $denied ) {
            return $denied;
        }

        $previous = ( 'deals' === $slug ) ? $this->fetch_row( 'deals', $id ) : null;

        $data = $this->prepare_write_data( $config, $request, false );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        // Only links this request changes are checked; a note keeps its type/ID pair together.
        $changed_links = $data['row'];
        if ( 'notes' === $config['table'] ) {
            $existing_row  = ClientCrafter_Access::fetch_row( 'notes', $id );
            $changed_links = array_merge( is_array( $existing_row ) ? $existing_row : array(), $data['row'] );
        }
        $denied = $this->check_link_access( $config['table'], $changed_links );
        if ( $denied ) {
            return $denied;
        }
        $data = $this->stamp_closed_at( $slug, $data, is_array( $previous ) ? $previous : null );
        if ( empty( $data['row'] ) ) {
            return $this->get_item( $request );
        }

        global $wpdb;
        $table = ClientCrafter_Db::table( $config['table'] );
        if ( 'pipelines' === $slug && ! empty( $data['row']['is_default'] ) ) {
            $wpdb->update( $table, array( 'is_default' => 0 ), array( 'is_default' => 1 ), array( '%d' ), array( '%d' ) );
        }
        $updated = $wpdb->update( $table, $data['row'], array( 'id' => $id ), $data['formats'], array( '%d' ) );
        if ( false === $updated ) {
            return new WP_Error( 'db_error', __( 'Could not update the record.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }

        $row = $this->fetch_row( $config['table'], $id );
        if ( is_wp_error( $row ) ) {
            return $row;
        }

        $presented = $this->present_row( $slug, $row, $request );
        if ( is_wp_error( $presented ) ) {
            return $presented;
        }

        $this->log_activity( 'updated', $config['singular'], $id, $presented['title'] ?? $presented['name'] ?? '' );
        if (
            'deals' === $slug
            && is_array( $previous )
            && isset( $data['row']['stage_id'] )
            && (int) $data['row']['stage_id'] !== (int) $previous['stage_id']
        ) {
            do_action( 'clientcrafter_deal_stage_changed', $id, (int) $data['row']['stage_id'], 'deal.stage_changed' );
        }

        return rest_ensure_response( $presented );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item( WP_REST_Request $request ) {
        $slug   = $this->route_resource( $request );
        $config = $this->resource_config( $slug );
        if ( is_wp_error( $config ) ) {
            return $config;
        }

        $id = (int) $request['id'];
        if ( ! $this->row_exists( $config['table'], $id ) ) {
            return new WP_Error( 'not_found', __( 'Record not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $denied = $this->check_row_access( $config['table'], $id );
        if ( $denied ) {
            return $denied;
        }

        global $wpdb;
        $table = ClientCrafter_Db::table( $config['table'] );
        if ( 'pipelines' === $slug ) {
            $pipeline_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(1) FROM %i', ClientCrafter_Db::table( 'pipelines' ) ) );
            if ( $pipeline_count <= 1 ) {
                return new WP_Error( 'last_pipeline', __( 'Keep at least one pipeline.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            $deals_table = ClientCrafter_Db::table( 'deals' );
            $deal_count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i WHERE pipeline_id = %d", $deals_table, $id ) );
            if ( $deal_count > 0 ) {
                return new WP_Error( 'pipeline_has_deals', __( 'Move or delete the deals in this pipeline first.', 'aix-agency-crm' ), array( 'status' => 409 ) );
            }
            $wpdb->delete( ClientCrafter_Db::table( 'stages' ), array( 'pipeline_id' => $id ), array( '%d' ) );
        }
        $deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
        if ( false === $deleted ) {
            return new WP_Error( 'db_error', __( 'Could not delete the record.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }

        return rest_ensure_response( array( 'deleted' => true, 'id' => $id ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function reorder_deals( WP_REST_Request $request ) {
        $body = $request->get_json_params();
        if ( ! is_array( $body ) || ! isset( $body['deals'] ) || ! is_array( $body['deals'] ) ) {
            return new WP_Error( 'invalid_request', __( 'Expected deals array.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }

        // Check every deal before changing any of them, so a denied ID cannot
        // leave the board half reordered.
        foreach ( $body['deals'] as $item ) {
            if ( ! is_array( $item ) || empty( $item['id'] ) ) {
                continue;
            }
            if ( $this->row_exists( 'deals', (int) $item['id'] ) && ! ClientCrafter_Capabilities::current_user_can_view_record( 'deals', (int) $item['id'] ) ) {
                return $this->forbidden_record();
            }
        }

        global $wpdb;
        $table = ClientCrafter_Db::table( 'deals' );
        $now   = ClientCrafter_Db::now();

        foreach ( $body['deals'] as $item ) {
            if ( ! is_array( $item ) || empty( $item['id'] ) ) {
                continue;
            }
            $deal_id   = (int) $item['id'];
            $new_stage = isset( $item['stage_id'] ) ? (int) $item['stage_id'] : 0;
            $existing  = $wpdb->get_row( $wpdb->prepare( "SELECT title, stage_id FROM %i WHERE id = %d", $table, $deal_id ) );
            $old_stage = $existing ? (int) $existing->stage_id : 0;
            $wpdb->update(
                $table,
                array(
                    'stage_id'   => isset( $item['stage_id'] ) ? (int) $item['stage_id'] : null,
                    'position'   => isset( $item['position'] ) ? (int) $item['position'] : 0,
                    'updated_at' => $now,
                ),
                array( 'id' => $deal_id ),
                array( '%d', '%d', '%s' ),
                array( '%d' )
            );
            if ( $existing && $new_stage > 0 && $new_stage !== $old_stage ) {
                $this->log_activity(
                    'stage_change',
                    'deal',
                    $deal_id,
                    (string) $existing->title,
                    array(
                        'from_stage_id' => $old_stage,
                        'to_stage_id'   => $new_stage,
                    )
                );
                do_action( 'clientcrafter_deal_stage_changed', $deal_id, $new_stage, 'deal.stage_changed' );
            }
        }

        return rest_ensure_response( array( 'ok' => true ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function search( WP_REST_Request $request ) {
        global $wpdb;

        $q     = (string) $request->get_param( 'q' );
        $limit = min( 50, max( 1, (int) $request->get_param( 'limit' ) ) );
        if ( '' === trim( $q ) ) {
            return rest_ensure_response( array() );
        }

        $like = '%' . $wpdb->esc_like( $q ) . '%';
        $out  = array();

        $companies = ClientCrafter_Db::table( 'companies' );
        $people    = ClientCrafter_Db::table( 'people' );
        $deals     = ClientCrafter_Db::table( 'deals' );
        $queries   = array(
            'company' => array(
                'table' => 'companies',
                'fetch' => static function ( $max, $cursor ) use ( $wpdb, $companies, $like ) {
                    return $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT * FROM %i WHERE name LIKE %s OR domain LIKE %s ORDER BY name ASC, id ASC LIMIT %d OFFSET %d',
                            $companies,
                            $like,
                            $like,
                            $max,
                            $cursor
                        )
                    );
                },
            ),
            'person'  => array(
                'table' => 'people',
                'fetch' => static function ( $max, $cursor ) use ( $wpdb, $people, $like ) {
                    return $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT * FROM %i WHERE first_name LIKE %s OR last_name LIKE %s OR email LIKE %s ORDER BY last_name ASC, id ASC LIMIT %d OFFSET %d',
                            $people,
                            $like,
                            $like,
                            $like,
                            $max,
                            $cursor
                        )
                    );
                },
            ),
            'deal'    => array(
                'table' => 'deals',
                'fetch' => static function ( $max, $cursor ) use ( $wpdb, $deals, $like ) {
                    return $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT * FROM %i WHERE title LIKE %s ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d',
                            $deals,
                            $like,
                            $max,
                            $cursor
                        )
                    );
                },
            ),
        );

        foreach ( $queries as $type => $query ) {
            if ( ClientCrafter_Access::is_restricted_mode() ) {
                // Keep reading until $limit accessible rows are found.
                $table = $query['table'];
                $found = ClientCrafter_Access::scan(
                    $query['fetch'],
                    static function ( $row ) use ( $table ) {
                        return ClientCrafter_Access::can_access_row( $table, $row );
                    },
                    0,
                    $limit,
                    false
                );
                $rows  = $found['rows'];
            } else {
                $rows = call_user_func( $query['fetch'], $limit, 0 );
            }
            foreach ( (array) $rows as $row ) {
                $formatted = ClientCrafter_Db::format_row( $row );
                if ( $formatted ) {
                    $formatted['type'] = $type;
                    $out[]             = $formatted;
                }
            }
        }

        return rest_ensure_response( $out );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function ai_run( WP_REST_Request $request ) {
        $body = $request->get_json_params();
        if ( ! is_array( $body ) ) {
            $body = array();
        }

        $sanitized = ClientCrafter_Cloud::sanitize_ai_request( $body );
        if ( is_wp_error( $sanitized ) ) {
            ClientCrafter_Usage_Log::record(
                (string) ( $body['action'] ?? 'unknown' ),
                'error',
                0,
                $sanitized->get_error_code(),
                $sanitized->get_error_message()
            );
            return $sanitized;
        }

        $action = (string) ( $sanitized['action'] ?? '' );
        $result = ClientCrafter_Cloud::ai_run( $sanitized );
        if ( is_wp_error( $result ) ) {
            $status = 502;
            $code   = $result->get_error_code();
            if ( in_array( $code, array( 'invalid_request', 'not_connected' ), true ) ) {
                $status = 400;
            } elseif ( 'unauthorized' === $code ) {
                $status = 401;
            } elseif ( in_array( $code, array( 'license_inactive', 'quota_exceeded', 'rate_limited' ), true ) ) {
                $status = 429;
            } elseif ( 'timeout' === $code ) {
                $status = 504;
            }
            // Failed runs never consume credits (API charges only after success).
            ClientCrafter_Usage_Log::record(
                $action,
                ClientCrafter_Usage_Log::status_for_error( $code ),
                0,
                $code,
                $result->get_error_message()
            );
            return new WP_Error( $code, $result->get_error_message(), array( 'status' => $status ) );
        }

        ClientCrafter_Usage_Log::record( $action, 'success', 1, '', '' );
        return rest_ensure_response( $result );
    }

    /**
     * @param array<string, mixed> $config  Resource config.
     * @param WP_REST_Request      $request Request.
     * @param bool                 $create  Whether this is a create.
     * @return array{row: array<string,mixed>, formats: string[]}|WP_Error
     */
    private function prepare_write_data( array $config, WP_REST_Request $request, $create ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }

        if ( $create ) {
            foreach ( $config['required'] as $field ) {
                if ( ! isset( $params[ $field ] ) || ( is_string( $params[ $field ] ) && '' === trim( $params[ $field ] ) ) ) {
                    return new WP_Error( 'invalid_request', sprintf( /* translators: %s: field name */ __( 'Missing required field: %s', 'aix-agency-crm' ), $field ), array( 'status' => 400 ) );
                }
            }
        }

        $row     = array();
        $formats = array();

        foreach ( $config['columns'] as $column ) {
            if ( ! array_key_exists( $column, $params ) ) {
                continue;
            }
            $value = $params[ $column ];
            if ( in_array( $column, array( 'metadata', 'filters', 'sort' ), true ) ) {
                $encoded = $this->sanitize_json_object( $value );
                if ( is_wp_error( $encoded ) ) {
                    return $encoded;
                }
                $row[ $column ] = $encoded;
                $formats[]      = '%s';
                continue;
            }
            if ( in_array( $column, array( 'company_id', 'person_id', 'pipeline_id', 'stage_id', 'deal_id', 'entity_id', 'position', 'is_default', 'is_shared' ), true ) ) {
                $row[ $column ] = null === $value || '' === $value ? null : (int) $value;
                $formats[]      = '%d';
                continue;
            }
            if ( 'amount' === $column ) {
                $row[ $column ] = (float) $value;
                $formats[]      = '%f';
                continue;
            }
            if ( 'currency' === $column ) {
                $currency = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $value ) );
                $row[ $column ] = ( 3 === strlen( $currency ) ) ? $currency : 'USD';
                $formats[]      = '%s';
                continue;
            }
            if ( 'email' === $column ) {
                $email = sanitize_email( (string) $value );
                $row[ $column ] = is_string( $email ) ? $email : '';
                $formats[]      = '%s';
                continue;
            }
            if ( 'entity_type' === $column ) {
                $etype = sanitize_key( (string) $value );
                if ( ! in_array( $etype, array( 'company', 'person', 'deal', 'task', 'note' ), true ) ) {
                    return new WP_Error( 'invalid_request', __( 'Invalid entity type.', 'aix-agency-crm' ), array( 'status' => 400 ) );
                }
                $row[ $column ] = $etype;
                $formats[]      = '%s';
                continue;
            }
            if ( 'status' === $column ) {
                $row[ $column ] = sanitize_key( (string) $value );
                $formats[]      = '%s';
                continue;
            }
            if ( 'body' === $column ) {
                $row[ $column ] = wp_kses_post( (string) $value );
                $formats[]      = '%s';
                continue;
            }
            if ( 'domain' === $column ) {
                $row[ $column ] = $this->sanitize_domain( $value );
                $formats[]      = '%s';
                continue;
            }
            $row[ $column ] = sanitize_text_field( (string) $value );
            $formats[]      = '%s';
        }

        // Merge custom field values into metadata (companies / people / deals).
        if (
            class_exists( 'ClientCrafter_Custom_Fields' )
            && in_array( $config['table'], array( 'companies', 'people', 'deals' ), true )
            && array_key_exists( 'custom_fields', $params )
            && is_array( $params['custom_fields'] )
        ) {
            $object_type  = ClientCrafter_Custom_Fields::normalize_object_type( $config['table'] );
            $meta         = array();
            $had_metadata = array_key_exists( 'metadata', $row );
            if ( $had_metadata && is_string( $row['metadata'] ) ) {
                $meta = ClientCrafter_Db::decode_metadata( $row['metadata'] );
            } elseif ( isset( $params['metadata'] ) && is_array( $params['metadata'] ) ) {
                $meta = $params['metadata'];
            } elseif ( ! $create ) {
                $existing_id = (int) $request['id'];
                if ( $existing_id > 0 ) {
                    $existing = $this->fetch_row( $config['table'], $existing_id );
                    if ( is_array( $existing ) && isset( $existing['metadata'] ) && is_array( $existing['metadata'] ) ) {
                        $meta = $existing['metadata'];
                    }
                }
            }
            $merged = ClientCrafter_Custom_Fields::merge_values_into_metadata( $meta, $params['custom_fields'], (string) $object_type );
            if ( is_wp_error( $merged ) ) {
                return $merged;
            }
            $row['metadata'] = wp_json_encode( $merged );
            if ( ! $had_metadata ) {
                $formats[] = '%s';
            }
        }

        $now = ClientCrafter_Db::now();
        if ( $create ) {
            $row['created_at'] = $now;
            $formats[]         = '%s';
            $row['updated_at'] = $now;
            $formats[]         = '%s';
            if ( 'notes' === $config['table'] || 'views' === $config['table'] ) {
                $row['author_id'] = get_current_user_id();
                $formats[]        = '%d';
            }
            if ( 'pipelines' === $config['table'] && empty( $row['slug'] ) && ! empty( $row['name'] ) ) {
                $row['slug'] = sanitize_title( $row['name'] );
                $formats[]   = '%s';
            }
        } else {
            $row['updated_at'] = $now;
            $formats[]         = '%s';
        }

        return array(
            'row'     => $row,
            'formats' => $formats,
        );
    }

    /**
     * @param string $table Table short name.
     * @param int    $id    Row ID.
     * @return array<string, mixed>|WP_Error
     */
    private function fetch_row( $table, $id ) {
        global $wpdb;
        $full = ClientCrafter_Db::table( $table );
        $row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $full, $id ) );
        if ( ! $row ) {
            return new WP_Error( 'not_found', __( 'Record not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $formatted = ClientCrafter_Db::format_row( $row );
        return $formatted ?? array();
    }

    /**
     * @return WP_Error
     */
    private function forbidden_record() {
        return new WP_Error( 'rest_forbidden', __( 'You are not allowed to view this record.', 'aix-agency-crm' ), array( 'status' => rest_authorization_required_code() ) );
    }

    /**
     * Per-record check for one existing row: companies, people and deals use the
     * record filter directly; notes and tasks inherit the access of the records
     * they belong to.
     *
     * @param string $table Table short name.
     * @param int    $id    Row ID.
     * @return WP_Error|null Error when access is denied.
     */
    private function check_row_access( $table, $id ) {
        if ( in_array( $table, array( 'companies', 'people', 'deals' ), true ) ) {
            return ClientCrafter_Capabilities::current_user_can_view_record( $table, $id ) ? null : $this->forbidden_record();
        }
        if ( in_array( $table, array( 'notes', 'tasks' ), true ) ) {
            $row = ClientCrafter_Access::fetch_row( $table, $id );
            if ( is_array( $row ) && ! ClientCrafter_Access::can_access_row( $table, $row ) ) {
                return $this->forbidden_record();
            }
        }
        return null;
    }

    /**
     * A row may only be linked to records the user can view (a person's company,
     * a deal's company and person, a task's records, a note's record).
     *
     * @param string               $table Table short name.
     * @param array<string, mixed> $row   Values being written.
     * @return WP_Error|null Error when a linked record is not viewable.
     */
    private function check_link_access( $table, array $row ) {
        if ( ! ClientCrafter_Access::can_view_refs( ClientCrafter_Access::linked_refs( $table, $row ) ) ) {
            return $this->forbidden_record();
        }
        return null;
    }

    /**
     * @param string $table Table short name.
     * @param int    $id    Row ID.
     * @return bool
     */
    private function row_exists( $table, $id ) {
        global $wpdb;
        $full = ClientCrafter_Db::table( $table );
        $found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id = %d", $full, $id ) );
        return $found === $id;
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return string
     */
    private function route_resource( WP_REST_Request $request ) {
        $route = $request->get_route();
        $parts = array_values( array_filter( explode( '/', trim( $route, '/' ) ) ) );
        $idx   = array_search( 'v1', $parts, true );
        if ( false !== $idx && isset( $parts[ $idx + 1 ] ) ) {
            return sanitize_key( $parts[ $idx + 1 ] );
        }
        return '';
    }

    /**
     * @param string $slug Resource slug.
     * @return array<string, mixed>|WP_Error
     */
    private function resource_config( $slug ) {
        if ( ! isset( $this->resources[ $slug ] ) ) {
            return new WP_Error( 'invalid_resource', __( 'Unknown resource.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        return $this->resources[ $slug ];
    }

    /**
     * @param string $action  created|updated.
     * @param string $type    Entity type.
     * @param int    $id      Entity ID.
     * @param string $subject Subject line.
     */

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_stages( WP_REST_Request $request ) {
        $pipeline_id = (int) $request->get_param( 'pipeline_id' );
        if ( $pipeline_id <= 0 ) {
            global $wpdb;
            $pipelines   = ClientCrafter_Db::table( 'pipelines' );
            $pipeline_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i ORDER BY is_default DESC, id ASC LIMIT 1", $pipelines ) );
        }
        return rest_ensure_response( $this->stages_for_pipeline( $pipeline_id ) );
    }

    /**
     * @param int $pipeline_id Pipeline ID.
     * @return array<int, array<string, mixed>>
     */
    private function stages_for_pipeline( $pipeline_id ) {
        global $wpdb;
        $stages = ClientCrafter_Db::table( 'stages' );
        $rows   = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE pipeline_id = %d ORDER BY position ASC, id ASC",
                $stages,
                $pipeline_id
            )
        );
        $items = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $items[] = $formatted;
            }
        }
        return $items;
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_activities( WP_REST_Request $request ) {
        global $wpdb;
        $table = ClientCrafter_Db::table( 'activities' );
        $page  = max( 1, (int) $request->get_param( 'page' ) );
        $per   = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
        $offset = ( $page - 1 ) * $per;

        $etype  = sanitize_key( (string) $request->get_param( 'entity_type' ) );
        $eid    = (int) $request->get_param( 'entity_id' );
        $f_type = '' !== $etype ? 1 : 0;
        $f_id   = $eid > 0 ? 1 : 0;

        // Activity subjects name the record they belong to, so with a per-record
        // filter active they get the same check as the record itself.
        $fetch = static function ( $limit, $cursor ) use ( $wpdb, $table, $f_type, $etype, $f_id, $eid ) {
            return $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE ( %d = 0 OR entity_type = %s ) AND ( %d = 0 OR entity_id = %d ) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
                    $table,
                    $f_type,
                    $etype,
                    $f_id,
                    $eid,
                    $limit,
                    $cursor
                )
            );
        };
        if ( ClientCrafter_Access::is_restricted_mode() ) {
            $found = ClientCrafter_Access::scan(
                $fetch,
                static function ( $row ) {
                    return ClientCrafter_Access::can_access_row( 'activities', $row );
                },
                $offset,
                $per
            );
            $rows  = $found['rows'];
            $total = $found['total'];
        } else {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR entity_type = %s ) AND ( %d = 0 OR entity_id = %d )',
                    $table,
                    $f_type,
                    $etype,
                    $f_id,
                    $eid
                )
            );
            $rows  = $fetch( $per, $offset );
        }

        $items = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( $formatted ) {
                $items[] = $formatted;
            }
        }
        $response = rest_ensure_response( $items );
        $response->header( 'X-WP-Total', (string) $total );
        return $response;
    }

    /**
     * Normalised list filters for a resource.
     *
     * @param string          $slug    Resource slug.
     * @param WP_REST_Request $request Request.
     * @return array<string, int|string>
     */
    private function list_filters( $slug, WP_REST_Request $request ) {
        global $wpdb;

        $f      = array();
        $status = sanitize_key( (string) $request->get_param( 'status' ) );
        if ( in_array( $slug, array( 'companies', 'deals', 'tasks' ), true ) ) {
            $f['status_on'] = '' !== $status ? 1 : 0;
            $f['status']    = $status;
        }
        foreach ( array( 'pipeline_id', 'stage_id', 'company_id', 'person_id', 'deal_id' ) as $field ) {
            $val = $request->get_param( $field );
            $on  = null !== $val && '' !== $val;
            $f[ $field . '_on' ] = $on ? 1 : 0;
            $f[ $field ]         = $on ? (int) $val : 0;
        }
        $etype               = sanitize_key( (string) $request->get_param( 'entity_type' ) );
        $eid                 = (int) $request->get_param( 'entity_id' );
        $f['entity_type_on'] = '' !== $etype ? 1 : 0;
        $f['entity_type']    = $etype;
        $f['entity_id_on']   = $eid > 0 ? 1 : 0;
        $f['entity_id']      = $eid;

        $search       = trim( (string) $request->get_param( 'search' ) );
        $f['search_on'] = ( '' !== $search && in_array( $slug, array( 'companies', 'people', 'deals', 'tasks', 'notes' ), true ) ) ? 1 : 0;
        $f['like']      = '%' . $wpdb->esc_like( $search ) . '%';
        return $f;
    }

    /**
     * Number of rows matching the list filters.
     *
     * Each filter is optional: its first placeholder is an on/off flag, so the
     * SQL text never changes with the request and every value is bound.
     *
     * @param string                    $slug  Resource slug.
     * @param string                    $table Full table name.
     * @param array<string, int|string> $f     Filters from list_filters().
     * @return int
     */
    private function count_list_rows( $slug, $table, array $f ) {
        global $wpdb;
        switch ( $slug ) {
            case 'companies':
                return (int) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR status = %s ) AND ( %d = 0 OR ( name LIKE %s OR domain LIKE %s OR industry LIKE %s ) )',
                        $table,
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like'],
                        $f['like'],
                        $f['like']
                    )
                );
            case 'people':
                return (int) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR ( first_name LIKE %s OR last_name LIKE %s OR email LIKE %s OR title LIKE %s ) )',
                        $table,
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['search_on'],
                        $f['like'],
                        $f['like'],
                        $f['like'],
                        $f['like']
                    )
                );
            case 'deals':
                return (int) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR pipeline_id = %d ) AND ( %d = 0 OR stage_id = %d ) AND ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR person_id = %d ) AND ( %d = 0 OR status = %s ) AND ( %d = 0 OR title LIKE %s )',
                        $table,
                        $f['pipeline_id_on'],
                        $f['pipeline_id'],
                        $f['stage_id_on'],
                        $f['stage_id'],
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['person_id_on'],
                        $f['person_id'],
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like']
                    )
                );
            case 'tasks':
                return (int) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR deal_id = %d ) AND ( %d = 0 OR person_id = %d ) AND ( %d = 0 OR status = %s ) AND ( %d = 0 OR title LIKE %s )',
                        $table,
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['deal_id_on'],
                        $f['deal_id'],
                        $f['person_id_on'],
                        $f['person_id'],
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like']
                    )
                );
            case 'notes':
                return (int) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT COUNT(1) FROM %i WHERE ( %d = 0 OR entity_type = %s ) AND ( %d = 0 OR entity_id = %d ) AND ( %d = 0 OR body LIKE %s )',
                        $table,
                        $f['entity_type_on'],
                        $f['entity_type'],
                        $f['entity_id_on'],
                        $f['entity_id'],
                        $f['search_on'],
                        $f['like']
                    )
                );
        }
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(1) FROM %i', $table ) );
    }

    /**
     * One page of rows matching the list filters, in the requested order.
     *
     * Sort columns are bound as identifiers (%i); the direction is a 1/0 flag.
     *
     * @param string                    $slug   Resource slug.
     * @param string                    $table  Full table name.
     * @param array<string, int|string> $f      Filters from list_filters().
     * @param array<int, int|string>    $o      Order values from list_order_args().
     * @param int                       $limit  Page size.
     * @param int                       $offset Rows to skip.
     * @return array<int, object>
     */
    private function query_list_rows( $slug, $table, array $f, array $o, $limit, $offset ) {
        global $wpdb;
        $rows = array();
        switch ( $slug ) {
            case 'companies':
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE ( %d = 0 OR status = %s ) AND ( %d = 0 OR ( name LIKE %s OR domain LIKE %s OR industry LIKE %s ) ) ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like'],
                        $f['like'],
                        $f['like'],
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
                break;
            case 'people':
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR ( first_name LIKE %s OR last_name LIKE %s OR email LIKE %s OR title LIKE %s ) ) ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['search_on'],
                        $f['like'],
                        $f['like'],
                        $f['like'],
                        $f['like'],
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
                break;
            case 'deals':
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE ( %d = 0 OR pipeline_id = %d ) AND ( %d = 0 OR stage_id = %d ) AND ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR person_id = %d ) AND ( %d = 0 OR status = %s ) AND ( %d = 0 OR title LIKE %s ) ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $f['pipeline_id_on'],
                        $f['pipeline_id'],
                        $f['stage_id_on'],
                        $f['stage_id'],
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['person_id_on'],
                        $f['person_id'],
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like'],
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
                break;
            case 'tasks':
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE ( %d = 0 OR company_id = %d ) AND ( %d = 0 OR deal_id = %d ) AND ( %d = 0 OR person_id = %d ) AND ( %d = 0 OR status = %s ) AND ( %d = 0 OR title LIKE %s ) ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $f['company_id_on'],
                        $f['company_id'],
                        $f['deal_id_on'],
                        $f['deal_id'],
                        $f['person_id_on'],
                        $f['person_id'],
                        $f['status_on'],
                        $f['status'],
                        $f['search_on'],
                        $f['like'],
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
                break;
            case 'notes':
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE ( %d = 0 OR entity_type = %s ) AND ( %d = 0 OR entity_id = %d ) AND ( %d = 0 OR body LIKE %s ) ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $f['entity_type_on'],
                        $f['entity_type'],
                        $f['entity_id_on'],
                        $f['entity_id'],
                        $f['search_on'],
                        $f['like'],
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
                break;
            default:
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i ORDER BY CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, CASE WHEN %d = 1 THEN %i END ASC, CASE WHEN %d = 0 THEN %i END DESC, id ASC LIMIT %d OFFSET %d',
                        $table,
                        $o[0],
                        $o[1],
                        $o[2],
                        $o[3],
                        $o[4],
                        $o[5],
                        $o[6],
                        $o[7],
                        $limit,
                        $offset
                    )
                );
        }
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Sort keys for list endpoints.
     *
     * Columns come from a fixed allowlist per resource and are bound with %i;
     * the direction is a 1/0 flag. Nothing the client sends is placed in the
     * SQL text.
     *
     * @param string          $slug    Resource slug.
     * @param WP_REST_Request $request Request.
     * @return array<int, int|string> Eight values: flag, column, flag, column for each of two sort keys.
     */
    private function list_order_args( $slug, WP_REST_Request $request ) {
        $orderby = sanitize_key( (string) $request->get_param( 'orderby' ) );
        $asc     = 'ASC' === strtoupper( (string) $request->get_param( 'order' ) ) ? 1 : 0;

        $allowed = array(
            'companies' => array( 'id', 'name', 'domain', 'status', 'updated_at', 'created_at' ),
            'people'    => array( 'id', 'first_name', 'last_name', 'email', 'updated_at', 'created_at' ),
            'deals'     => array( 'id', 'title', 'amount', 'status', 'position', 'stage_id', 'updated_at', 'created_at' ),
            'tasks'     => array( 'id', 'title', 'status', 'due_at', 'position', 'updated_at', 'created_at' ),
            'notes'     => array( 'id', 'created_at', 'updated_at' ),
            'pipelines' => array( 'id', 'position', 'name', 'created_at' ),
            'views'     => array( 'id', 'name', 'created_at', 'updated_at' ),
        );

        $cols = $allowed[ $slug ] ?? array( 'id' );
        if ( ! in_array( $orderby, $cols, true ) ) {
            // Without a valid column: newest id first, except deals, which fall back to board position.
            $orderby = ( 'deals' === $slug && $request->get_param( 'orderby' ) ) ? 'position' : 'id';
        }

        // Two sort keys of (direction flag, column); the query ends in a fixed id tie-breaker.
        $keys = array( array( $asc, $orderby ), array( $asc, 'id' ) );
        if ( 'people' === $slug && 'last_name' === $orderby ) {
            $keys = array( array( $asc, 'last_name' ), array( $asc, 'first_name' ) );
        } elseif ( 'deals' === $slug && 'position' === $orderby ) {
            $keys = array( array( $asc, 'position' ), array( 0, 'id' ) );
        }

        $out = array();
        foreach ( $keys as $key ) {
            array_push( $out, $key[0], $key[1], $key[0], $key[1] );
        }
        return $out;
    }

    /**
     * Load all stages once, keyed by pipeline_id (avoids N+1 on pipeline list).
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function stages_grouped_by_pipeline() {
        global $wpdb;

        $stages = ClientCrafter_Db::table( 'stages' );
        $rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY pipeline_id ASC, position ASC, id ASC", $stages ) );
        $out    = array();
        foreach ( (array) $rows as $row ) {
            $formatted = ClientCrafter_Db::format_row( $row );
            if ( null === $formatted ) {
                continue;
            }
            $pid = (int) ( $formatted['pipeline_id'] ?? 0 );
            if ( ! isset( $out[ $pid ] ) ) {
                $out[ $pid ] = array();
            }
            $out[ $pid ][] = $formatted;
        }
        return $out;
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_settings( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        if ( array_key_exists( 'focus_mode', $params ) ) {
            $on = ClientCrafter_Settings::is_truthy( $params['focus_mode'] );
            update_option( ClientCrafter_Settings::FOCUS_MODE, $on ? '1' : '0', false );
        }
        if ( isset( $params['api_base_url'] ) && is_string( $params['api_base_url'] ) ) {
            $base = ClientCrafter_Cloud::sanitize_api_base_url( $params['api_base_url'] );
            if ( is_wp_error( $base ) ) {
                return $base;
            }
            update_option( ClientCrafter_Settings::API_BASE_URL, $base, false );
        }
        if ( array_key_exists( 'delete_on_uninstall', $params ) ) {
            $on = ClientCrafter_Settings::is_truthy( $params['delete_on_uninstall'] );
            update_option( ClientCrafter_Settings::DELETE_ON_UNINSTALL, $on ? '1' : '0', false );
        }
        if ( array_key_exists( 'woo_capture', $params ) ) {
            $on = ClientCrafter_Settings::is_truthy( $params['woo_capture'] );
            update_option( ClientCrafter_Settings::WOO_CAPTURE, $on ? '1' : '0', false );
        }
        if ( array_key_exists( 'submission_retention', $params ) ) {
            update_option(
                ClientCrafter_Settings::SUBMISSION_RETENTION,
                ClientCrafter_Settings::sanitize_retention_days( $params['submission_retention'] ),
                false
            );
        }
        if ( array_key_exists( 'onboarding_done', $params ) ) {
            $on = ClientCrafter_Settings::is_truthy( $params['onboarding_done'] );
            update_option( ClientCrafter_Settings::ONBOARDING_DONE, $on ? '1' : '0', false );
        }
        /**
         * Lets a separately installed add-on save its own settings keys.
         * This plugin stores nothing for keys it does not know.
         *
         * @param WP_REST_Request $request Request.
         */
        $addon_result = apply_filters( 'clientcrafter_update_addon_settings', true, $request );
        if ( is_wp_error( $addon_result ) ) {
            return $addon_result;
        }
        return rest_ensure_response( $this->settings_payload() );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function cloud_connect() {
        $payload = ClientCrafter_Cloud::connect_payload();
        if ( is_wp_error( $payload ) ) {
            return $payload;
        }
        $result = ClientCrafter_Cloud::connect( $payload );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( array_merge( array( 'connected' => true ), $result ) );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function cloud_disconnect() {
        $result = ClientCrafter_Cloud::disconnect();
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( array( 'connected' => false ) );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function cloud_usage() {
        if ( ! ClientCrafter_Cloud::is_connected() ) {
            return new WP_Error( 'not_connected', __( 'This site is not connected to aixplugins Cloud.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        $credits = ClientCrafter_Cloud::usage();
        if ( is_wp_error( $credits ) ) {
            return $credits;
        }
        return rest_ensure_response(
            array(
                'credits'   => $credits,
                'connected' => true,
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function seed_sample() {
        require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-seed.php';
        $result = ClientCrafter_Seed::seed_sample();
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function remove_sample() {
        require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-seed.php';
        $result = ClientCrafter_Seed::remove_sample();
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @return WP_REST_Response
     */
    public function get_settings() {
        return rest_ensure_response( $this->settings_payload() );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_usage_log( WP_REST_Request $request ) {
        $data = ClientCrafter_Usage_Log::list_entries(
            array(
                'page'     => (int) $request->get_param( 'page' ),
                'per_page' => (int) $request->get_param( 'per_page' ),
            )
        );
        $response = rest_ensure_response( $data['items'] );
        $response->header( 'X-WP-Total', (string) $data['total'] );
        return $response;
    }

    /**
     * @return WP_REST_Response
     */
    public function system_info() {
        return rest_ensure_response(
            array(
                'info' => ClientCrafter_System_Info::collect(),
                'text' => ClientCrafter_System_Info::as_text(),
            )
        );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_role_caps( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        $grants = isset( $params['grants'] ) && is_array( $params['grants'] ) ? $params['grants'] : array();
        $saved  = ClientCrafter_Capabilities::save_role_grants( $grants );
        if ( is_wp_error( $saved ) ) {
            return $saved;
        }
        return rest_ensure_response( ClientCrafter_Capabilities::settings_payload() );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function complete_onboarding( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        if ( ! empty( $params['seed_sample'] ) ) {
            require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-seed.php';
            $seed = ClientCrafter_Seed::seed_sample();
            if ( is_wp_error( $seed ) && 'not_empty' !== $seed->get_error_code() ) {
                return $seed;
            }
        }
        if ( ! empty( $params['connect'] ) ) {
            $connect = $this->cloud_connect();
            if ( is_wp_error( $connect ) ) {
                return $connect;
            }
        }
        update_option( ClientCrafter_Settings::ONBOARDING_DONE, '1', false );
        return rest_ensure_response( $this->settings_payload() );
    }

    /**
     * Build a mailto payload for closed-beta feedback (no outbound mail required).
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function submit_feedback( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        $message = isset( $params['message'] ) ? sanitize_textarea_field( (string) $params['message'] ) : '';
        if ( '' === trim( $message ) ) {
            return new WP_Error( 'invalid_request', __( 'Feedback message is required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        $subject = isset( $params['subject'] ) ? sanitize_text_field( (string) $params['subject'] ) : '';
        if ( '' === $subject ) {
            $subject = __( 'AIX Agency CRM closed-beta feedback', 'aix-agency-crm' );
        }
        $include_info = ! empty( $params['include_system_info'] );
        $body         = $message;
        if ( $include_info ) {
            $body .= "\n\n---\n" . ClientCrafter_System_Info::as_text();
        }
        $mailto = 'mailto:' . rawurlencode( ClientCrafter_Settings::FEEDBACK_EMAIL )
            . '?subject=' . rawurlencode( $subject )
            . '&body=' . rawurlencode( $body );
        return rest_ensure_response(
            array(
                'mailto'  => $mailto,
                'to'      => ClientCrafter_Settings::FEEDBACK_EMAIL,
                'subject' => $subject,
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function settings_payload() {
        $name = ClientCrafter_Settings::get_local( ClientCrafter_Settings::WHITE_LABEL_NAME, '' );
        $hooks = get_option( ClientCrafter_Settings::WEBHOOKS, array() );
        require_once CLIENTCRAFTER_PLUGIN_DIR . 'includes/class-clientcrafter-seed.php';
        return array(
            'focus_mode'              => ClientCrafter_Settings::is_truthy( ClientCrafter_Settings::get_local( ClientCrafter_Settings::FOCUS_MODE, '0' ) ),
            'api_base_url'            => ClientCrafter_Settings::api_base_url(),
            'delete_on_uninstall'     => ClientCrafter_Settings::should_delete_on_uninstall(),
            'white_label'             => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WHITE_LABEL ),
            'white_label_name'        => is_string( $name ) ? $name : '',
            'weekly_digest'           => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WEEKLY_DIGEST ),
            'webhooks'                => is_array( $hooks ) ? array_values( $hooks ) : array(),
            'connected'               => ClientCrafter_Cloud::is_connected(),
            'version'                 => defined( 'CLIENTCRAFTER_VERSION' ) ? CLIENTCRAFTER_VERSION : '',
            'woo_capture'             => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WOO_CAPTURE, '0' ),
            'submission_retention'    => ClientCrafter_Settings::submission_retention_days(),
            'onboarding_done'         => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::ONBOARDING_DONE, '0' ),
            'has_sample_data'         => ClientCrafter_Seed::has_sample_marker(),
            'support_email'           => ClientCrafter_Settings::SUPPORT_EMAIL,
            'feedback_email'          => ClientCrafter_Settings::FEEDBACK_EMAIL,
            'capabilities'            => ClientCrafter_Capabilities::settings_payload(),
            'current_caps'            => array(
                'view'     => $this->can_view(),
                'edit'     => $this->can_edit(),
                'delete'   => $this->can_delete(),
                'settings' => $this->can_manage_settings(),
                'import'   => $this->can_import_export(),
                'copilot'  => $this->can_use_copilot(),
            ),
        );
    }

    /**
     * Encode metadata/filters/sort as a JSON object string.
     *
     * @param mixed $value Submitted value.
     * @return string|WP_Error
     */
    private function sanitize_json_object( $value ) {
        if ( is_string( $value ) ) {
            $trimmed = trim( $value );
            if ( '' === $trimmed ) {
                return wp_json_encode( array() );
            }
            $decoded = json_decode( $trimmed, true );
            if ( ! is_array( $decoded ) ) {
                return new WP_Error( 'invalid_request', __( 'Metadata must be a JSON object.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            $value = $decoded;
        }
        if ( ! is_array( $value ) ) {
            return new WP_Error( 'invalid_request', __( 'Metadata must be a JSON object.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        $json = wp_json_encode( $value );
        if ( ! is_string( $json ) ) {
            return new WP_Error( 'invalid_request', __( 'Could not encode metadata.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        return $json;
    }

    /**
     * @param mixed $value Submitted domain.
     * @return string
     */
    private function sanitize_domain( $value ) {
        $domain = strtolower( trim( (string) $value ) );
        $domain = preg_replace( '#^https?://#', '', $domain );
        $domain = preg_replace( '#/.*$#', '', $domain );
        return sanitize_text_field( (string) $domain );
    }

    /**
     * @param string               $slug    Resource slug.
     * @param array<string, mixed> $row     Formatted row.
     * @param WP_REST_Request      $request Request.
     * @return array<string, mixed>|WP_Error
     */
    private function present_row( $slug, array $row, $request ) {
        if ( 'pipelines' === $slug && isset( $row['id'] ) ) {
            $row['stages'] = $this->stages_for_pipeline( (int) $row['id'] );
        }
        if ( 'views' === $slug ) {
            $prepared = apply_filters( 'clientcrafter_rest_prepare_view', $row, $row, $request );
            if ( is_wp_error( $prepared ) ) {
                return $prepared;
            }
            if ( is_array( $prepared ) ) {
                return $prepared;
            }
        }
        return $row;
    }

    /**
     * Stamp closed_at when a deal first becomes won or lost.
     *
     * @param string                    $slug     Resource slug.
     * @param array<string, mixed>      $data     Prepared write payload.
     * @param array<string, mixed>|null $previous Previous deal row.
     * @return array<string, mixed>
     */
    private function stamp_closed_at( $slug, array $data, $previous ) {
        if ( 'deals' !== $slug || empty( $data['row']['status'] ) ) {
            return $data;
        }
        $status  = (string) $data['row']['status'];
        $closing = in_array( $status, array( 'won', 'lost' ), true );
        $was     = is_array( $previous ) ? (string) ( $previous['status'] ?? '' ) : '';
        if ( $closing && ! in_array( $was, array( 'won', 'lost' ), true ) ) {
            $data['row']['closed_at'] = ClientCrafter_Db::now();
            $data['formats'][]        = '%s';
        }
        return $data;
    }

    /**
     * @param mixed $color Submitted color.
     * @return string
     */
    private function sanitize_stage_color( $color ) {
        $color = is_string( $color ) ? trim( $color ) : '';
        if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ) {
            return strtolower( $color );
        }
        return '';
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_stage( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        $pipeline_id = isset( $params['pipeline_id'] ) ? (int) $params['pipeline_id'] : 0;
        $name        = isset( $params['name'] ) ? sanitize_text_field( (string) $params['name'] ) : '';
        if ( $pipeline_id <= 0 || '' === $name ) {
            return new WP_Error( 'invalid_request', __( 'A pipeline and stage name are required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        if ( ! $this->row_exists( 'pipelines', $pipeline_id ) ) {
            return new WP_Error( 'not_found', __( 'Pipeline not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }

        global $wpdb;
        $table    = ClientCrafter_Db::table( 'stages' );
        $position = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(position), -1) + 1 FROM %i WHERE pipeline_id = %d", $table, $pipeline_id ) );
        $now      = ClientCrafter_Db::now();
        $slug     = sanitize_title( $name );
        if ( '' === $slug ) {
            $slug = 'stage';
        }
        $inserted = $wpdb->insert(
            $table,
            array(
                'pipeline_id' => $pipeline_id,
                'name'        => $name,
                'slug'        => $slug,
                'position'    => $position,
                'color'       => $this->sanitize_stage_color( $params['color'] ?? '' ),
                'created_at'  => $now,
                'updated_at'  => $now,
            ),
            array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
        );
        if ( false === $inserted ) {
            return new WP_Error( 'db_error', __( 'Could not save the stage.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }
        return rest_ensure_response( $this->fetch_row( 'stages', (int) $wpdb->insert_id ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_stage( WP_REST_Request $request ) {
        $id = (int) $request['id'];
        if ( ! $this->row_exists( 'stages', $id ) ) {
            return new WP_Error( 'not_found', __( 'Stage not found.', 'aix-agency-crm' ), array( 'status' => 404 ) );
        }
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = array();
        }
        $row     = array( 'updated_at' => ClientCrafter_Db::now() );
        $formats = array( '%s' );
        if ( isset( $params['name'] ) ) {
            $name = sanitize_text_field( (string) $params['name'] );
            if ( '' === $name ) {
                return new WP_Error( 'invalid_request', __( 'Stage name is required.', 'aix-agency-crm' ), array( 'status' => 400 ) );
            }
            $row['name'] = $name;
            $formats[]   = '%s';
            $slug        = sanitize_title( $name );
            $row['slug'] = '' === $slug ? 'stage' : $slug;
            $formats[]   = '%s';
        }
        if ( array_key_exists( 'color', $params ) ) {
            $row['color'] = $this->sanitize_stage_color( $params['color'] );
            $formats[]    = '%s';
        }
        if ( isset( $params['position'] ) ) {
            $row['position'] = (int) $params['position'];
            $formats[]       = '%d';
        }

        global $wpdb;
        $updated = $wpdb->update( ClientCrafter_Db::table( 'stages' ), $row, array( 'id' => $id ), $formats, array( '%d' ) );
        if ( false === $updated ) {
            return new WP_Error( 'db_error', __( 'Could not update the stage.', 'aix-agency-crm' ), array( 'status' => 500 ) );
        }
        return rest_ensure_response( $this->fetch_row( 'stages', $id ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_stage( WP_REST_Request $request ) {
        $id = (int) $request['id'];
        $stage = $this->fetch_row( 'stages', $id );
        if ( is_wp_error( $stage ) ) {
            return $stage;
        }

        global $wpdb;
        $stages = ClientCrafter_Db::table( 'stages' );
        $count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i WHERE pipeline_id = %d", $stages, (int) $stage['pipeline_id'] ) );
        if ( $count <= 1 ) {
            return new WP_Error( 'last_stage', __( 'Keep at least one stage in the pipeline.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        $deals_table = ClientCrafter_Db::table( 'deals' );
        $deals       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(1) FROM %i WHERE stage_id = %d", $deals_table, $id ) );
        if ( $deals > 0 ) {
            return new WP_Error( 'stage_has_deals', __( 'Move the deals out of this stage first.', 'aix-agency-crm' ), array( 'status' => 409 ) );
        }
        $wpdb->delete( $stages, array( 'id' => $id ), array( '%d' ) );
        return rest_ensure_response( array( 'deleted' => true, 'id' => $id ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function reorder_stages( WP_REST_Request $request ) {
        $body = $request->get_json_params();
        if ( ! is_array( $body ) || empty( $body['stages'] ) || ! is_array( $body['stages'] ) ) {
            return new WP_Error( 'invalid_request', __( 'Expected stages array.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        global $wpdb;
        $table = ClientCrafter_Db::table( 'stages' );
        $now   = ClientCrafter_Db::now();
        foreach ( $body['stages'] as $item ) {
            if ( ! is_array( $item ) || empty( $item['id'] ) ) {
                continue;
            }
            $wpdb->update(
                $table,
                array(
                    'position'   => isset( $item['position'] ) ? (int) $item['position'] : 0,
                    'updated_at' => $now,
                ),
                array( 'id' => (int) $item['id'] ),
                array( '%d', '%s' ),
                array( '%d' )
            );
        }
        $pipeline_id = isset( $body['pipeline_id'] ) ? (int) $body['pipeline_id'] : 0;
        return rest_ensure_response( $this->stages_for_pipeline( $pipeline_id ) );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function mrr_summary() {
        $since = function_exists( 'wp_date' ) ? wp_date( 'Y-m-01 00:00:00' ) : gmdate( 'Y-m-01 00:00:00' );
        return rest_ensure_response( ClientCrafter_Db::revenue_snapshot( $since, true ) );
    }

    private function log_activity( $action, $type, $id, $subject, $metadata = array() ) {
        global $wpdb;
        $wpdb->insert(
            ClientCrafter_Db::table( 'activities' ),
            array(
                'entity_type'   => $type,
                'entity_id'     => $id,
                'activity_type' => $action,
                'subject'       => $subject,
                'body'          => '',
                'metadata'      => $metadata ? wp_json_encode( $metadata ) : '',
                'author_id'     => get_current_user_id(),
                'created_at'    => ClientCrafter_Db::now(),
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
        );
    }
}