<?php
/**
 * Phase 1 REST routes: custom fields, form leads, CSV import.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers additional clientcrafter/v1 routes.
 */
class ClientCrafter_REST_Phase1 {

    /**
     * @var ClientCrafter_REST
     */
    private $core;

    /**
     * @param ClientCrafter_REST $core Core REST controller (for can_manage).
     */
    public function __construct( ClientCrafter_REST $core ) {
        $this->core = $core;
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        $ns       = ClientCrafter_REST::NS;
        $view     = array( $this->core, 'can_view' );
        $edit     = array( $this->core, 'can_edit' );
        $import   = array( $this->core, 'can_import_export' );
        $settings = array( $this->core, 'can_manage_settings' );

        register_rest_route(
            $ns,
            '/custom-fields',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_custom_fields' ),
                    'permission_callback' => $view,
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_custom_field' ),
                    'permission_callback' => $settings,
                ),
            )
        );

        register_rest_route(
            $ns,
            '/custom-fields/(?P<id>\d+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_custom_field' ),
                    'permission_callback' => $settings,
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_custom_field' ),
                    'permission_callback' => $settings,
                ),
            )
        );

        register_rest_route(
            $ns,
            '/form-adapters',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_form_adapters' ),
                'permission_callback' => $settings,
            )
        );

        register_rest_route(
            $ns,
            '/form-mappings',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_form_mappings' ),
                    'permission_callback' => $settings,
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_form_mapping' ),
                    'permission_callback' => $settings,
                ),
            )
        );

        register_rest_route(
            $ns,
            '/form-mappings/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'delete_form_mapping' ),
                'permission_callback' => $settings,
            )
        );

        register_rest_route(
            $ns,
            '/form-submissions',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_form_submissions' ),
                'permission_callback' => $settings,
            )
        );

        register_rest_route(
            $ns,
            '/form-submissions/(?P<id>\d+)/retry',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'retry_form_submission' ),
                'permission_callback' => $edit,
            )
        );

        register_rest_route(
            $ns,
            '/import/dry-run',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'import_dry_run' ),
                'permission_callback' => $import,
            )
        );

        register_rest_route(
            $ns,
            '/import/run',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'import_run' ),
                'permission_callback' => $import,
            )
        );

        register_rest_route(
            $ns,
            '/import-mappings',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_import_mappings' ),
                    'permission_callback' => $import,
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_import_mapping' ),
                    'permission_callback' => $import,
                ),
            )
        );

        register_rest_route(
            $ns,
            '/import-mappings/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'delete_import_mapping' ),
                'permission_callback' => $import,
            )
        );

        register_rest_route(
            $ns,
            '/export/(?P<object>companies|people|deals)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'export_csv' ),
                'permission_callback' => $import,
            )
        );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_custom_fields( WP_REST_Request $request ) {
        $type = $request->get_param( 'object_type' );
        return rest_ensure_response( ClientCrafter_Custom_Fields::list_definitions( is_string( $type ) ? $type : '' ) );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_custom_field( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        $result = ClientCrafter_Custom_Fields::create_definition( is_array( $params ) ? $params : array() );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_custom_field( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        $result = ClientCrafter_Custom_Fields::update_definition( (int) $request['id'], is_array( $params ) ? $params : array() );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_custom_field( WP_REST_Request $request ) {
        $result = ClientCrafter_Custom_Fields::delete_definition( (int) $request['id'] );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return new WP_REST_Response( null, 204 );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_form_adapters( WP_REST_Request $request ) {
        unset( $request );
        ClientCrafter_Form_Registry::boot();
        return rest_ensure_response(
            array(
                'adapters'     => ClientCrafter_Form_Registry::describe_adapters(),
                'woo_enabled'  => ClientCrafter_Adapter_Woocommerce::is_enabled(),
                'target_fields'=> ClientCrafter_Form_Leads::TARGET_FIELDS,
            )
        );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_form_mappings( WP_REST_Request $request ) {
        unset( $request );
        return rest_ensure_response( ClientCrafter_Form_Leads::list_mappings() );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function save_form_mapping( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        if ( isset( $params['woo_enabled'] ) ) {
            update_option(
                ClientCrafter_Settings::WOO_CAPTURE,
                ClientCrafter_Settings::is_truthy( $params['woo_enabled'] ) ? '1' : '0',
                false
            );
        }
        if ( empty( $params['adapter'] ) && empty( $params['form_id'] ) ) {
            return rest_ensure_response(
                array(
                    'woo_enabled' => ClientCrafter_Adapter_Woocommerce::is_enabled(),
                )
            );
        }
        $result = ClientCrafter_Form_Leads::save_mapping( is_array( $params ) ? $params : array() );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_form_mapping( WP_REST_Request $request ) {
        $result = ClientCrafter_Form_Leads::delete_mapping( (int) $request['id'] );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return new WP_REST_Response( null, 204 );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_form_submissions( WP_REST_Request $request ) {
        return rest_ensure_response(
            ClientCrafter_Form_Leads::list_submissions(
                array(
                    'page'     => (int) $request->get_param( 'page' ),
                    'per_page' => (int) $request->get_param( 'per_page' ),
                    'status'   => (string) $request->get_param( 'status' ),
                    'enforce_access' => true,
                )
            )
        );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function retry_form_submission( WP_REST_Request $request ) {
        $result = ClientCrafter_Form_Leads::retry_submission( (int) $request['id'], true );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function import_dry_run( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        $result = ClientCrafter_Csv_Import::dry_run(
            (string) ( $params['object_type'] ?? '' ),
            (string) ( $params['csv'] ?? '' ),
            is_array( $params['column_map'] ?? null ) ? $params['column_map'] : array(),
            is_array( $params['dedupe_rules'] ?? null ) ? $params['dedupe_rules'] : array()
        );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function import_run( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        $result = ClientCrafter_Csv_Import::import_batch(
            (string) ( $params['object_type'] ?? '' ),
            (string) ( $params['csv'] ?? '' ),
            is_array( $params['column_map'] ?? null ) ? $params['column_map'] : array(),
            is_array( $params['dedupe_rules'] ?? null ) ? $params['dedupe_rules'] : array(),
            (int) ( $params['offset'] ?? 0 ),
            (int) ( $params['limit'] ?? ClientCrafter_Csv_Import::BATCH_SIZE )
        );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function list_import_mappings( WP_REST_Request $request ) {
        unset( $request );
        return rest_ensure_response( ClientCrafter_Csv_Import::list_saved_mappings() );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function save_import_mapping( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_params();
        }
        $result = ClientCrafter_Csv_Import::save_mapping( is_array( $params ) ? $params : array() );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( $result );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function delete_import_mapping( WP_REST_Request $request ) {
        $result = ClientCrafter_Csv_Import::delete_saved_mapping( (int) $request['id'] );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return new WP_REST_Response( null, 204 );
    }

    /**
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function export_csv( WP_REST_Request $request ) {
        $slug = sanitize_key( (string) $request['object'] );
        $type = ClientCrafter_Custom_Fields::normalize_object_type( $slug );
        if ( ! $type ) {
            return new WP_Error( 'invalid_object', __( 'Invalid export object.', 'aix-agency-crm' ), array( 'status' => 400 ) );
        }
        global $wpdb;
        $table_map = array(
            'company' => 'companies',
            'person'  => 'people',
            'deal'    => 'deals',
        );
        $short  = $table_map[ $type ];
        $table  = ClientCrafter_Db::table( $short );
        $per    = 500;
        $offset = 0;
        $csv    = '';
        $header = true;
        do {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM %i ORDER BY id ASC LIMIT %d OFFSET %d",
                    $table,
                    $per,
                    $offset
                )
            );
            $items = array();
            foreach ( (array) $rows as $row ) {
                // Records the user may not view are left out of the file.
                if ( ! ClientCrafter_Access::can_view_ref( $short, (int) $row->id ) ) {
                    continue;
                }
                $formatted = ClientCrafter_Db::format_row( $row );
                if ( $formatted ) {
                    $items[] = $formatted;
                }
            }
            $chunk = ClientCrafter_Csv_Import::export_csv( $type, $items, $header );
            if ( $header ) {
                $csv    = $chunk;
                $header = false;
            } elseif ( '' !== $chunk ) {
                $csv .= "\n" . $chunk;
            }
            $offset += $per;
        } while ( count( (array) $rows ) === $per );
        $response = new WP_REST_Response( $csv, 200 );
        $response->header( 'Content-Type', 'text/csv; charset=utf-8' );
        $response->header( 'Content-Disposition', 'attachment; filename="clientcrafter-' . $slug . '.csv"' );
        return $response;
    }
}
