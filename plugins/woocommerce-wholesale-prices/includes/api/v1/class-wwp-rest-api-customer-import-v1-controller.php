<?php
/**
 * REST controller for the customer import: `wwp/v1/customer-import`.
 *
 * Four admin-only routes: `POST customer-import/preview` (#1106), `POST customer-import/{id}/start`,
 * `GET customer-import/{id}` (progress) and `GET customer-import` (the log) (#1108). The permission
 * check is complete here: every route needs the D1 import capability and a valid `X-WP-Nonce`.
 * {@see self::get_item_schema()} is the response contract the Import & Export screen (#1111) codes against.
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106), import job (#1108) and the Import & Export
 * screen (#1111).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_REST_Customer_Import_V1_Controller' ) ) {

    /**
     * Preview, start, progress and log routes for the customer import.
     *
     * @since 2.4.0
     */
    class WWP_REST_Customer_Import_V1_Controller extends WC_REST_Controller {

        /**
         * Endpoint namespace.
         *
         * @since 2.4.0
         * @var string
         */
        protected $namespace = 'wwp/v1';

        /**
         * Route base.
         *
         * @since 2.4.0
         * @var string
         */
        protected $rest_base = 'customer-import';

        /**
         * Constructor.
         *
         * @since 2.4.0
         * @access public
         */
        public function __construct() {
            add_action( 'rest_api_init', array( $this, 'register_routes' ) );
        }

        /**
         * Register the customer import routes.
         *
         * @since 2.4.0
         * @access public
         */
        public function register_routes() {
            $id_arg = array(
                'id' => array(
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => __( 'Import job ID.', 'woocommerce-wholesale-prices' ),
                ),
            );

            register_rest_route(
                $this->namespace,
                '/' . $this->rest_base,
                array(
                    array(
                        'methods'             => WP_REST_Server::READABLE,
                        'callback'            => array( $this, 'get_items' ),
                        'permission_callback' => array( $this, 'permissions_check' ),
                    ),
                    'schema' => array( $this, 'get_public_item_schema' ),
                )
            );

            register_rest_route(
                $this->namespace,
                '/' . $this->rest_base . '/preview',
                array(
                    array(
                        'methods'             => WP_REST_Server::CREATABLE,
                        'callback'            => array( $this, 'create_preview' ),
                        'permission_callback' => array( $this, 'permissions_check' ),
                        'args'                => $this->get_preview_args(),
                    ),
                    'schema' => array( $this, 'get_public_item_schema' ),
                )
            );

            register_rest_route(
                $this->namespace,
                '/' . $this->rest_base . '/(?P<id>[\d]+)',
                array(
                    array(
                        'methods'             => WP_REST_Server::READABLE,
                        'callback'            => array( $this, 'get_item' ),
                        'permission_callback' => array( $this, 'permissions_check' ),
                        'args'                => $id_arg,
                    ),
                    'schema' => array( $this, 'get_public_item_schema' ),
                )
            );

            register_rest_route(
                $this->namespace,
                '/' . $this->rest_base . '/(?P<id>[\d]+)/start',
                array(
                    array(
                        'methods'             => WP_REST_Server::CREATABLE,
                        'callback'            => array( $this, 'start_import' ),
                        'permission_callback' => array( $this, 'permissions_check' ),
                        'args'                => $id_arg,
                    ),
                    'schema' => array( $this, 'get_public_item_schema' ),
                )
            );
        }

        /**
         * Permission and security-token check shared by every route.
         *
         * Checks the nonce here rather than in each handler so a request without a valid
         * `X-WP-Nonce` is refused before any handler runs (NFR Security). The routes are for the
         * logged-in screen only: over cookie login, core treats a request with no nonce as logged out,
         * so it gets 401 from the capability check; other authentication, such as Application
         * Passwords, carries no nonce and gets 403.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request Request object.
         * @return true|WP_Error
         */
        public function permissions_check( $request ) {
            if ( ! WWP_Customer_Import_Permissions::can_import() ) {
                return new WP_Error(
                    'wwp_customer_import_forbidden',
                    __( 'You are not allowed to import wholesale customers.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $nonce = $request->get_header( 'X-WP-Nonce' );

            if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
                return new WP_Error(
                    'wwp_customer_import_invalid_nonce',
                    __( 'Invalid or missing nonce.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 403 )
                );
            }

            return true;
        }

        /**
         * GET the import log: the newest started jobs, newest first (FR9). Queues the next batch of a
         * stalled job first.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request Request object.
         * @return WP_REST_Response
         */
        public function get_items( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            $log = WWP_Customer_Import_Runner::get_log();

            foreach ( $log as $job ) {
                WWP_Customer_Import_Runner::instance()->maybe_revive( $job );
            }

            return rest_ensure_response( array_map( array( $this, 'prepare_job' ), $log ) );
        }

        /**
         * GET one job's progress. Queues the next batch of a stalled job first.
         *
         * Any importer may read any job, unlike {@see self::start_import()}: the screen follows
         * another user's running import, and a revive only re-queues a batch the job already
         * owns, with no new rights. The failed-rows download is shared among importers the same way.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request Request object.
         * @return WP_REST_Response|WP_Error
         */
        public function get_item( $request ) {
            $job = WWP_Customer_Import_Job::get( $request['id'] );

            if ( ! $job instanceof WWP_Customer_Import_Job ) {
                return $this->not_found();
            }

            WWP_Customer_Import_Runner::instance()->maybe_revive( $job );

            return rest_ensure_response( $this->prepare_job( $job ) );
        }

        /**
         * POST an upload and return its preview.
         *
         * Takes the CSV as the multipart `file` field plus the upload options, creates a `previewed`
         * job and returns it with `preview`. Writes no users (FR3.7).
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request Request object.
         * @return WP_REST_Response|WP_Error
         */
        public function create_preview( $request ) {
            $files = $request->get_file_params();
            $file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();

            // A body over post_max_size reaches PHP with $_FILES empty, so only its length shows it was too large.
            // PHP's own limit, not wp_max_upload_size(): plugins filter that above post_max_size, and 0 means no limit.
            $post_max  = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
            $too_large = empty( $files ) && $post_max > 0 && (int) $request->get_header( 'content_length' ) > $post_max;

            if ( $too_large || ( isset( $file['error'] ) && in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) ) {
                // Name the smallest real limit: the filtered one can be above what PHP accepts.
                $limits = array_filter( array( wp_max_upload_size(), $post_max, wp_convert_hr_to_bytes( ini_get( 'upload_max_filesize' ) ) ) );

                return new WP_Error(
                    'wwp_customer_import_file_too_large',
                    sprintf(
                        /* translators: %s: maximum upload size, e.g. "2 MB". */
                        __( 'The file is larger than this site allows (%s). Split it into smaller files, or ask your host to raise the upload limit.', 'woocommerce-wholesale-prices' ),
                        size_format( $limits ? min( $limits ) : wp_max_upload_size() )
                    ),
                    array( 'status' => 413 )
                );
            }

            if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
                return new WP_Error(
                    'wwp_customer_import_no_file',
                    __( 'Choose a CSV file to upload.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            return $this->preview_file( $request, $file['tmp_name'], isset( $file['name'] ) ? (string) $file['name'] : '' );
        }

        /**
         * Preview a received CSV with the request's upload options and answer with the new job.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request   Request object.
         * @param string          $file_path Path of the received file.
         * @param string          $file_name The file's original name.
         * @return WP_REST_Response|WP_Error The job with `preview` (201), or the error that stopped the preview.
         */
        public function preview_file( $request, $file_path, $file_name ) {
            $result = WWP_Customer_Import::instance()->preview(
                $file_path,
                $file_name,
                array(
                    'default_role'    => $request['default_role'],
                    'send_invitation' => $request['send_invitation'],
                    'update_profile'  => $request['update_profile'],
                    'source'          => $request['source'],
                )
            );

            if ( is_wp_error( $result ) ) {
                return $result;
            }

            $data                    = $result['job']->to_array();
            $data['failed_rows_url'] = null;
            $data['preview']         = $result['preview'];

            $response = rest_ensure_response( $data );
            $response->set_status( 201 );

            return $response;
        }

        /**
         * Arguments of the preview route: the upload options (FR3.6, FR1.6).
         *
         * @since 2.4.0
         * @access public
         *
         * @return array
         */
        public function get_preview_args() {
            return array(
                // Not required here: an upload over post_max_size arrives with no fields, and must reach create_preview() to get its 413. preview() refuses an empty role.
                'default_role'    => array(
                    'description'       => __( 'Wholesale role key or name for rows with no wholesale_role value.', 'woocommerce-wholesale-prices' ),
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'send_invitation' => array(
                    'description' => __( 'Email each new customer an invitation.', 'woocommerce-wholesale-prices' ),
                    'type'        => 'boolean',
                    'default'     => true,
                ),
                'update_profile'  => array(
                    'description' => __( 'Also update profile fields for existing customers.', 'woocommerce-wholesale-prices' ),
                    'type'        => 'boolean',
                    'default'     => false,
                ),
                'source'          => array(
                    'description'       => __( 'Entry point that opened the import screen.', 'woocommerce-wholesale-prices' ),
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ),
            );
        }

        /**
         * POST to start a previewed job.
         *
         * Moves the job from `previewed` to `queued` and queues its first batch. Answers 409 when the
         * job has already started or another import is queued or running (`job_id` in the error data).
         * Answers 404 for a job that doesn't exist or that another user previewed.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WP_REST_Request $request Request object.
         * @return WP_REST_Response|WP_Error
         */
        public function start_import( $request ) {
            $job = WWP_Customer_Import_Job::get( $request['id'] );

            // Only the previewer may start a preview: its batches run with the previewer's permissions.
            if ( ! $job instanceof WWP_Customer_Import_Job || get_current_user_id() !== $job->get_user_id() ) {
                return $this->not_found();
            }

            $started = WWP_Customer_Import_Runner::instance()->start( $job );

            if ( is_wp_error( $started ) ) {
                return $started;
            }

            return rest_ensure_response( $this->prepare_job( $job ) );
        }

        /**
         * A job as the start, progress and log routes return it.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WWP_Customer_Import_Job $job The job.
         * @return array
         */
        private function prepare_job( WWP_Customer_Import_Job $job ) {
            $data                    = $job->to_array();
            $data['failed_rows_url'] = WWP_Customer_Import_Runner::get_failed_rows_url( $job );

            return $data;
        }

        /**
         * The import job as every route returns it.
         *
         * The log route returns a list of these; the preview route adds `preview`.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array
         */
        public function get_item_schema() {
            $count  = array(
                'type'    => 'integer',
                'minimum' => 0,
                'context' => array( 'view' ),
            );
            $counts = array(
                'type'       => 'object',
                'context'    => array( 'view' ),
                'properties' => array_fill_keys( WWP_Customer_Import_Export::COUNT_KEYS, $count ),
            );

            $schema = array(
                '$schema'    => 'http://json-schema.org/draft-04/schema#',
                'title'      => 'wwp_customer_import',
                'type'       => 'object',
                'properties' => array(
                    'id'                 => array(
                        'description' => __( 'Import job ID.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'integer',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'status'             => array(
                        'description' => __( 'Job status.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'string',
                        'enum'        => WWP_Customer_Import_Job::STATUSES,
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'file_name'          => array(
                        'description' => __( 'Original name of the uploaded file.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'string',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'user_id'            => array(
                        'description' => __( 'ID of the user who started the import.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'integer',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'user_name'          => array(
                        'description' => __( 'Display name of the user who started the import, or an empty string when that user no longer exists.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'string',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'date_created'       => array(
                        'description' => __( 'When the job was created, in GMT.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'string',
                        'format'      => 'date-time',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'date_started'       => array(
                        'description' => __( 'When the import was started, in GMT, or null before it starts.', 'woocommerce-wholesale-prices' ),
                        'type'        => array( 'string', 'null' ),
                        'format'      => 'date-time',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'date_finished'      => array(
                        'description' => __( 'When the import ended, completed or failed, in GMT, or null while it hasn\'t.', 'woocommerce-wholesale-prices' ),
                        'type'        => array( 'string', 'null' ),
                        'format'      => 'date-time',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'total_rows'         => array(
                        'description' => __( 'Data rows in the file.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'integer',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'processed_rows'     => array(
                        'description' => __( 'Data rows processed so far.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'integer',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'counts'             => array_merge(
                        $counts,
                        array( 'description' => __( 'Result counts: created, updated, unchanged, skipped and failed.', 'woocommerce-wholesale-prices' ) )
                    ),
                    'result_rows'        => array(
                        'description' => sprintf(
                            /* translators: %d: most rows listed. */
                            __( 'The first %d failed or skipped rows, for the results screen. The failed-rows file has all of them.', 'woocommerce-wholesale-prices' ),
                            WWP_Customer_Import_Job::RESULT_ROWS_LIMIT
                        ),
                        'type'        => 'array',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                        'items'       => array(
                            'type'       => 'object',
                            'properties' => array(
                                'row'    => array( 'type' => 'integer' ),
                                'email'  => array( 'type' => 'string' ),
                                'column' => array( 'type' => 'string' ),
                                'status' => array(
                                    'type' => 'string',
                                    'enum' => WWP_Customer_Import_Row_Processor::ATTENTION_RESULTS,
                                ),
                                'reason' => array( 'type' => 'string' ),
                            ),
                        ),
                    ),
                    'failed_invitations' => array(
                        'description' => __( 'Invitation emails the site could not send. Mail a host accepts and drops later still counts as sent.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'integer',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'options'            => array(
                        'description' => __( 'Options chosen on the upload step.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'object',
                        'context'     => array( 'view' ),
                        'properties'  => array(
                            'default_role'    => array( 'type' => 'string' ),
                            'send_invitation' => array( 'type' => 'boolean' ),
                            'update_profile'  => array( 'type' => 'boolean' ),
                            'source'          => array(
                                'type' => 'string',
                                'enum' => array_merge( array( '' ), WWP_Customer_Import_Export::SURFACES ),
                            ),
                        ),
                    ),
                    'failed_rows_url'    => array(
                        'description' => __( 'Signed download link for the failed-rows file, or null when there is none.', 'woocommerce-wholesale-prices' ),
                        'type'        => array( 'string', 'null' ),
                        'format'      => 'uri',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                    ),
                    'preview'            => array(
                        'description' => __( 'Preview of the file, returned by the preview route only.', 'woocommerce-wholesale-prices' ),
                        'type'        => 'object',
                        'context'     => array( 'view' ),
                        'readonly'    => true,
                        'properties'  => array(
                            'counts'               => array_merge(
                                $counts,
                                array( 'description' => __( 'Predicted counts. "created" are new customers; "failed" are invalid rows.', 'woocommerce-wholesale-prices' ) )
                            ),
                            'first_rows'           => array(
                                'description' => __( 'The first rows as they will be imported, each with its row number, predicted result, the matched account\'s current role name, the wholesale role key it will get (empty when its role cell names no wholesale role) and its cells as in the file (column key => value).', 'woocommerce-wholesale-prices' ),
                                'type'        => 'array',
                                'items'       => array(
                                    'type'       => 'object',
                                    'properties' => array(
                                        'row'          => array( 'type' => 'integer' ),
                                        'result'       => array(
                                            'type' => 'string',
                                            'enum' => WWP_Customer_Import_Export::COUNT_KEYS,
                                        ),
                                        'current_role' => array( 'type' => 'string' ),
                                        'role_change'  => array( 'type' => 'boolean' ),
                                        'role'         => array( 'type' => 'string' ),
                                        'cells'        => array( 'type' => 'object' ),
                                    ),
                                ),
                            ),
                            'invalid_rows'         => array(
                                'description' => sprintf(
                                    /* translators: %d: most rows listed. */
                                    __( 'Rows that will be skipped or fail, with the reason. Lists the first %d.', 'woocommerce-wholesale-prices' ),
                                    WWP_Customer_Import::INVALID_ROWS_LIMIT
                                ),
                                'type'        => 'array',
                                'items'       => array(
                                    'type'       => 'object',
                                    'properties' => array(
                                        'row'    => array( 'type' => 'integer' ),
                                        'column' => array( 'type' => 'string' ),
                                        'reason' => array( 'type' => 'string' ),
                                        'status' => array(
                                            'type' => 'string',
                                            'enum' => WWP_Customer_Import_Row_Processor::ATTENTION_RESULTS,
                                        ),
                                    ),
                                ),
                            ),
                            'invalid_rows_total'   => array(
                                'description' => __( 'Number of invalid_rows entries before the list was cut short.', 'woocommerce-wholesale-prices' ),
                                'type'        => 'integer',
                            ),
                            'unrecognized_columns' => array(
                                'description' => __( 'Column names in the file that the import ignores.', 'woocommerce-wholesale-prices' ),
                                'type'        => 'array',
                                'items'       => array( 'type' => 'string' ),
                            ),
                        ),
                    ),
                ),
            );

            return $this->add_additional_fields_schema( $schema );
        }

        /**
         * The error for a job ID that isn't an import job.
         *
         * @since 2.4.0
         * @access private
         *
         * @return WP_Error
         */
        private function not_found() {
            return new WP_Error(
                'wwp_customer_import_not_found',
                __( 'This import no longer exists. Upload the file again.', 'woocommerce-wholesale-prices' ),
                array( 'status' => 404 )
            );
        }
    }
}
