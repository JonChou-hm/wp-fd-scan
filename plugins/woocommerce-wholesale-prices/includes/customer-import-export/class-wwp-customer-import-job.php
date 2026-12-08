<?php
/**
 * One customer import job, stored as a private post.
 *
 * Each import is a `wwp_customer_import` post owned by the user who started it, titled with the
 * original file name. The posts double as the import log (FR9). The job's state lives in post meta:
 * its status, the stored file, progress, the five result counts and the options chosen on the upload
 * step. The post status is always 'private', so uninstall (#1114) can delete jobs by post type even
 * though nothing is registered while the plugin is not loaded.
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106, creates the job), row processor (#1107,
 * reads the options), import job (#1108, drives status, progress and counts), invitation email
 * (#1109, reads the send-invitation option) and uninstall cleanup (#1114).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Job' ) ) {

    /**
     * Model for one import job.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Job {

        /**
         * Previewed, not started yet. Previews never started are deleted after 24 hours.
         *
         * @since 2.4.0
         */
        const STATUS_PREVIEWED = 'previewed';

        /**
         * Started and waiting for its first batch.
         *
         * @since 2.4.0
         */
        const STATUS_QUEUED = 'queued';

        /**
         * Batches are running.
         *
         * @since 2.4.0
         */
        const STATUS_RUNNING = 'running';

        /**
         * Every row has been processed.
         *
         * @since 2.4.0
         */
        const STATUS_COMPLETED = 'completed';

        /**
         * Stopped by an error that ended the whole job.
         *
         * @since 2.4.0
         */
        const STATUS_FAILED = 'failed';

        /**
         * Every job status, in lifecycle order.
         *
         * @since 2.4.0
         */
        const STATUSES = array( self::STATUS_PREVIEWED, self::STATUS_QUEUED, self::STATUS_RUNNING, self::STATUS_COMPLETED, self::STATUS_FAILED );

        /**
         * Meta key: the job status, one of {@see self::STATUSES}.
         *
         * @since 2.4.0
         */
        const META_STATUS = '_wwp_import_status';

        /**
         * Meta key: the original name of the uploaded file (FR9.1).
         *
         * Meta, not the post title: `wp_insert_post()` runs the title through kses for importers
         * without `unfiltered_html`, which rewrites `&` as `&amp;`.
         *
         * @since 2.4.0
         */
        const META_FILE_NAME = '_wwp_import_file_name';

        /**
         * Title of every job post. Nothing reads it: the file name lives in {@see self::META_FILE_NAME}.
         *
         * @since 2.4.0
         */
        const POST_TITLE = 'Customer import';

        /**
         * Meta key: path of the stored upload.
         *
         * @since 2.4.0
         */
        const META_FILE_PATH = '_wwp_import_file_path';

        /**
         * Meta key: path of the failed-rows file.
         *
         * @since 2.4.0
         */
        const META_FAILED_ROWS_PATH = '_wwp_import_failed_rows_path';

        /**
         * Meta key: data rows in the file.
         *
         * @since 2.4.0
         */
        const META_TOTAL_ROWS = '_wwp_import_total_rows';

        /**
         * Meta key: data rows processed so far.
         *
         * @since 2.4.0
         */
        const META_OFFSET = '_wwp_import_offset';

        /**
         * Meta key: the five result counts.
         *
         * @since 2.4.0
         */
        const META_COUNTS = '_wwp_import_counts';

        /**
         * Meta key: role for rows with no `wholesale_role`.
         *
         * @since 2.4.0
         */
        const META_DEFAULT_ROLE = '_wwp_import_default_role';

        /**
         * Meta key: 'yes' when created customers get the invitation email.
         *
         * @since 2.4.0
         */
        const META_SEND_INVITATION = '_wwp_import_send_invitation';

        /**
         * Meta key: 'yes' when matched customers' profile fields are updated.
         *
         * @since 2.4.0
         */
        const META_UPDATE_PROFILE = '_wwp_import_update_profile';

        /**
         * Meta key: the entry point that opened the screen.
         *
         * @since 2.4.0
         */
        const META_SOURCE = '_wwp_import_source';

        /**
         * Meta key: path of the JSON file holding the rows the preview rejected.
         *
         * A file, not meta: a file where every row is invalid would make one meta value megabytes
         * long, and every read of the job loads all of its meta.
         *
         * @since 2.4.0
         */
        const META_REJECTED_ROWS_PATH = '_wwp_import_rejected_rows_path';

        /**
         * Meta key: Unix time the job last made progress (it started, or a row finished).
         *
         * @since 2.4.0
         */
        const META_PROGRESS_TS = '_wwp_import_progress_ts';

        /**
         * Meta key: position, from 0, of the row a batch started processing last.
         *
         * @since 2.4.0
         */
        const META_CURRENT_ROW = '_wwp_import_current_row';

        /**
         * Meta key: revives in a row with no progress between them, and the offset they found.
         *
         * @since 2.4.0
         */
        const META_REVIVES = '_wwp_import_revives';

        /**
         * Meta key: Unix time the job was started (moved from `previewed` to `queued`).
         *
         * @since 2.4.0
         */
        const META_STARTED_TS = '_wwp_import_started_ts';

        /**
         * Meta key: Unix time the job ended, completed or failed.
         *
         * @since 2.4.0
         */
        const META_FINISHED_TS = '_wwp_import_finished_ts';

        /**
         * Meta key: the first failed or skipped rows, for the results screen.
         *
         * @since 2.4.0
         */
        const META_RESULT_ROWS = '_wwp_import_result_rows';

        /**
         * Meta key: how many invitation emails the site's mailer refused to send.
         *
         * @since 2.4.0
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1115
         */
        const META_FAILED_INVITATIONS = '_wwp_import_failed_invitations';

        /**
         * Most failed or skipped rows kept for the results screen. The failed-rows file has all of them.
         *
         * @since 2.4.0
         */
        const RESULT_ROWS_LIMIT = 3;

        /**
         * The job's post.
         *
         * @since 2.4.0
         * @access private
         * @var WP_Post
         */
        private $post;

        /**
         * The decoded rejected rows, read once per job instance so batches don't re-read the file.
         *
         * @since 2.4.0
         * @access private
         * @var array|null
         */
        private $rejected_rows = null;

        /**
         * Wrap an existing job post. Use {@see self::get()} or {@see self::create()} instead.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WP_Post $post The job's post.
         */
        private function __construct( WP_Post $post ) {
            $this->post = $post;
        }

        /**
         * Register the private job post type.
         *
         * @since 2.4.0
         * @access public
         */
        public static function register_post_type() {
            register_post_type(
                WWP_Customer_Import_Export::POST_TYPE,
                array(
                    'labels'              => array(
                        'name'          => __( 'Wholesale customer imports', 'woocommerce-wholesale-prices' ),
                        'singular_name' => __( 'Wholesale customer import', 'woocommerce-wholesale-prices' ),
                    ),
                    'public'              => false,
                    'publicly_queryable'  => false,
                    'exclude_from_search' => true,
                    'show_ui'             => false,
                    'show_in_menu'        => false,
                    'show_in_nav_menus'   => false,
                    'show_in_rest'        => false,
                    'query_var'           => false,
                    'rewrite'             => false,
                    'can_export'          => false,
                    'capability_type'     => WWP_Customer_Import_Export::POST_TYPE,
                    'map_meta_cap'        => true,
                    'delete_with_user'    => false,
                    'supports'            => array( 'title', 'author' ),
                )
            );
        }

        /**
         * Create a job in the `previewed` status.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $args {
         *     Job details.
         *
         *     @type string $file_name       Original name of the uploaded file. Required.
         *     @type string $file_path       Path of the stored upload. Default ''.
         *     @type int    $user_id         User who started the import. Default the current user.
         *     @type int    $total_rows      Data rows in the file. Default 0.
         *     @type string $default_role    Wholesale role key or name for rows with no `wholesale_role`,
         *                                   stored as the registered role key ('' when none matches). Default ''.
         *     @type bool   $send_invitation Email each created customer an invitation. Default true.
         *     @type bool   $update_profile  Update profile fields of matched customers. Default false.
         *     @type string $source          Entry point that opened the screen. Default ''.
         * }
         * @return WWP_Customer_Import_Job|WP_Error The new job, or the error that stopped it.
         */
        public static function create( $args ) {
            $args = wp_parse_args(
                $args,
                array(
                    'file_name'       => '',
                    'file_path'       => '',
                    'user_id'         => get_current_user_id(),
                    'total_rows'      => 0,
                    'default_role'    => '',
                    'send_invitation' => true,
                    'update_profile'  => false,
                    'source'          => '',
                )
            );

            // Only invalid UTF-8 and control characters are removed: the log shows the name as uploaded
            // (FR9.1), the stored file already has its own random name, and the name is escaped where shown.
            $file_name = trim( preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $args['file_name'], true ) ) );

            if ( '' === $file_name ) {
                return new WP_Error( 'wwp_customer_import_missing_file_name', __( 'The import needs the uploaded file\'s name.', 'woocommerce-wholesale-prices' ) );
            }

            $post_id = wp_insert_post(
                array(
                    'post_type'   => WWP_Customer_Import_Export::POST_TYPE,
                    'post_status' => 'private',
                    'post_title'  => self::POST_TITLE,
                    'post_author' => absint( $args['user_id'] ),
                    'meta_input'  => array(
                        self::META_STATUS          => self::STATUS_PREVIEWED,
                        self::META_FILE_NAME       => wp_slash( $file_name ),
                        self::META_FILE_PATH       => wp_slash( (string) $args['file_path'] ),
                        self::META_TOTAL_ROWS      => absint( $args['total_rows'] ),
                        self::META_OFFSET          => 0,
                        self::META_COUNTS          => array_fill_keys( WWP_Customer_Import_Export::COUNT_KEYS, 0 ),
                        self::META_DEFAULT_ROLE    => WWP_Customer_Import_Roles::resolve_role( $args['default_role'] ),
                        self::META_SEND_INVITATION => $args['send_invitation'] ? 'yes' : 'no',
                        self::META_UPDATE_PROFILE  => $args['update_profile'] ? 'yes' : 'no',
                        self::META_SOURCE          => WWP_Customer_Import_Export::sanitize_source( $args['source'] ),
                    ),
                ),
                true
            );

            if ( is_wp_error( $post_id ) ) {
                return $post_id;
            }

            return new self( get_post( $post_id ) );
        }

        /**
         * Load a job by ID.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $job_id Job post ID.
         * @return WWP_Customer_Import_Job|null The job, or null when the ID is not an import job.
         */
        public static function get( $job_id ) {
            $post = get_post( absint( $job_id ) );

            if ( ! $post instanceof WP_Post || WWP_Customer_Import_Export::POST_TYPE !== $post->post_type ) {
                return null;
            }

            return new self( $post );
        }

        /**
         * Job ID.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_id() {
            return (int) $this->post->ID;
        }

        /**
         * Current status, one of {@see self::STATUSES}.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_status() {
            $status = (string) get_post_meta( $this->get_id(), self::META_STATUS, true );

            return in_array( $status, self::STATUSES, true ) ? $status : self::STATUS_FAILED;
        }

        /**
         * Change the status. Which transitions are allowed is the import job's rule (#1108).
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $status One of {@see self::STATUSES}.
         * @return bool False when the status is unknown.
         */
        public function set_status( $status ) {
            if ( ! in_array( $status, self::STATUSES, true ) ) {
                return false;
            }

            update_post_meta( $this->get_id(), self::META_STATUS, $status );

            return true;
        }

        /**
         * Change the status only while it is still `$from`.
         *
         * One conditional database update, so when two requests make the same change at once, only
         * one of them succeeds.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $from The status the job must have.
         * @param string $to   One of {@see self::STATUSES}.
         * @return bool True when this call changed the status.
         */
        public function claim_status( $from, $to ) {
            if ( ! in_array( $to, self::STATUSES, true ) ) {
                return false;
            }

            return (bool) update_post_meta( $this->get_id(), self::META_STATUS, $to, $from );
        }

        /**
         * Unix time the job last made progress, or 0 when it never started.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_progress_ts() {
            return absint( get_post_meta( $this->get_id(), self::META_PROGRESS_TS, true ) );
        }

        /**
         * Record that the job made progress now.
         *
         * @since 2.4.0
         * @access public
         */
        public function touch_progress() {
            update_post_meta( $this->get_id(), self::META_PROGRESS_TS, time() );
        }

        /**
         * Record that the job made progress now, only while the stored time is still `$expected`.
         *
         * One conditional database update, so when two requests claim the same stalled job at once,
         * only one of them succeeds.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $expected The progress time the job must still have.
         * @return bool True when this call recorded the time. Always false for an expected time of 0.
         */
        public function claim_progress( $expected ) {
            // update_metadata() ignores an empty previous value and would write unconditionally.
            if ( 0 === absint( $expected ) ) {
                return false;
            }

            return (bool) update_post_meta( $this->get_id(), self::META_PROGRESS_TS, time(), absint( $expected ) );
        }

        /**
         * Position, from 0, of the row a batch started processing last, or -1 when none has.
         *
         * A batch that ended normally has moved the offset past it, so it equals the offset only when
         * the batch stopped part-way through that row.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_current_row() {
            $position = get_post_meta( $this->get_id(), self::META_CURRENT_ROW, true );

            return '' === $position ? -1 : absint( $position );
        }

        /**
         * Record that a batch is starting to process the row at this position.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $position Position of the row, from 0.
         */
        public function set_current_row( $position ) {
            update_post_meta( $this->get_id(), self::META_CURRENT_ROW, absint( $position ) );
        }

        /**
         * Revives in a row with no progress between them, and the offset the last one found.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array{offset:int,count:int}
         */
        public function get_revives() {
            $stored = get_post_meta( $this->get_id(), self::META_REVIVES, true );

            return array(
                'offset' => is_array( $stored ) && isset( $stored['offset'] ) ? absint( $stored['offset'] ) : 0,
                'count'  => is_array( $stored ) && isset( $stored['count'] ) ? absint( $stored['count'] ) : 0,
            );
        }

        /**
         * Record a revive.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $offset The offset the revive found.
         * @param int $count  Revives in a row at that offset.
         */
        public function set_revives( $offset, $count ) {
            update_post_meta(
                $this->get_id(),
                self::META_REVIVES,
                array(
                    'offset' => absint( $offset ),
                    'count'  => absint( $count ),
                )
            );
        }

        /**
         * Original name of the uploaded file, shown in the log (FR9.1).
         *
         * The value is raw: it can hold `<`, `>`, `&` and `%xx`. Escape it on output, and run it through
         * `sanitize_file_name()` before any header or filesystem use.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_file_name() {
            return (string) get_post_meta( $this->get_id(), self::META_FILE_NAME, true );
        }

        /**
         * ID of the user who started the import.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_user_id() {
            return (int) $this->post->post_author;
        }

        /**
         * When the job was created, as a GMT MySQL datetime.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_date_created_gmt() {
            return (string) $this->post->post_date_gmt;
        }

        /**
         * Path of the stored upload, or '' once it has been deleted.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_file_path() {
            return (string) get_post_meta( $this->get_id(), self::META_FILE_PATH, true );
        }

        /**
         * Set the path of the stored upload. Pass '' after deleting it.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path File path.
         */
        public function set_file_path( $path ) {
            update_post_meta( $this->get_id(), self::META_FILE_PATH, wp_slash( (string) $path ) );
        }

        /**
         * Path of the failed-rows file, or '' when there is none.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_failed_rows_path() {
            return (string) get_post_meta( $this->get_id(), self::META_FAILED_ROWS_PATH, true );
        }

        /**
         * Set the path of the failed-rows file.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path File path.
         */
        public function set_failed_rows_path( $path ) {
            update_post_meta( $this->get_id(), self::META_FAILED_ROWS_PATH, wp_slash( (string) $path ) );
        }

        /**
         * Number of data rows in the file.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_total_rows() {
            return absint( get_post_meta( $this->get_id(), self::META_TOTAL_ROWS, true ) );
        }

        /**
         * Number of data rows already processed; the next batch resumes here.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_offset() {
            return absint( get_post_meta( $this->get_id(), self::META_OFFSET, true ) );
        }

        /**
         * Record how many data rows have been processed.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $offset Processed rows.
         */
        public function set_offset( $offset ) {
            update_post_meta( $this->get_id(), self::META_OFFSET, absint( $offset ) );
        }

        /**
         * The five result counts, keyed by {@see WWP_Customer_Import_Export::COUNT_KEYS}.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<string,int>
         */
        public function get_counts() {
            $stored = get_post_meta( $this->get_id(), self::META_COUNTS, true );
            $counts = array();

            foreach ( WWP_Customer_Import_Export::COUNT_KEYS as $key ) {
                $counts[ $key ] = is_array( $stored ) && isset( $stored[ $key ] ) ? absint( $stored[ $key ] ) : 0;
            }

            return $counts;
        }

        /**
         * Add to one of the result counts.
         *
         * Each call reads and writes the counts meta. The import's batches call it once per row, so a
         * batch that stops part-way keeps the counts of the rows it finished.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $key One of {@see WWP_Customer_Import_Export::COUNT_KEYS}.
         * @param int    $by  Amount to add.
         * @return bool False when the key is unknown.
         */
        public function increment_count( $key, $by = 1 ) {
            if ( ! in_array( $key, WWP_Customer_Import_Export::COUNT_KEYS, true ) ) {
                return false;
            }

            $counts         = $this->get_counts();
            $counts[ $key ] = $counts[ $key ] + absint( $by );

            update_post_meta( $this->get_id(), self::META_COUNTS, $counts );

            return true;
        }

        /**
         * Role used for rows with no `wholesale_role` value.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_default_role() {
            return (string) get_post_meta( $this->get_id(), self::META_DEFAULT_ROLE, true );
        }

        /**
         * Whether each created customer gets the invitation email (FR3.6, FR6.3).
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool
         */
        public function should_send_invitation() {
            return 'yes' === get_post_meta( $this->get_id(), self::META_SEND_INVITATION, true );
        }

        /**
         * Whether matched customers' profile fields are updated (FR3.6, FR5.3).
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool
         */
        public function should_update_profile() {
            return 'yes' === get_post_meta( $this->get_id(), self::META_UPDATE_PROFILE, true );
        }

        /**
         * Entry point that opened the screen, one of {@see WWP_Customer_Import_Export::SURFACES}, or ''.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_source() {
            return (string) get_post_meta( $this->get_id(), self::META_SOURCE, true );
        }

        /**
         * Store the rows the preview rejected (FR8.3 checks and `wwp_customer_import_validate_row`).
         *
         * The batches skip these rows and write them to the failed-rows file, so the preview's
         * Invalid count and the results' Failed count agree.
         *
         * The rows go to a JSON file in the private folder ({@see self::get_rejected_rows_path()}),
         * which the import job's cleanup (#1108) and uninstall (#1114) delete with the job's other files.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $rows Rejected rows, each `array{row:int, column:string, reason:string}` with a
         *                    1-based data row number.
         * @return true|WP_Error
         */
        public function set_rejected_rows( $rows ) {
            $this->rejected_rows = null;
            $rejected            = array();

            foreach ( (array) $rows as $row ) {
                $number = isset( $row['row'] ) ? absint( $row['row'] ) : 0;

                if ( 0 === $number ) {
                    continue;
                }

                $rejected[ $number ][] = array(
                    'column' => isset( $row['column'] ) ? (string) $row['column'] : '',
                    'reason' => isset( $row['reason'] ) ? (string) $row['reason'] : '',
                );
            }

            $path = $this->get_rejected_rows_path();

            if ( empty( $rejected ) ) {
                WWP_Customer_Import_Storage::delete_file( $path );
                delete_post_meta( $this->get_id(), self::META_REJECTED_ROWS_PATH );

                return true;
            }

            if ( ! WWP_Customer_Import_Storage::is_inside( $path ) ) {
                $path = WWP_Customer_Import_Storage::generate_path( 'json' );

                if ( is_wp_error( $path ) ) {
                    return $path;
                }
            }

            $json = wp_json_encode( $rejected );

            if ( false === $json || ! WWP_Customer_Import_Storage::put_contents( $path, $json ) ) {
                return new WP_Error( 'wwp_customer_import_storage', __( 'The rejected rows could not be saved.', 'woocommerce-wholesale-prices' ) );
            }

            update_post_meta( $this->get_id(), self::META_REJECTED_ROWS_PATH, wp_slash( $path ) );

            return true;
        }

        /**
         * The rows the preview rejected, keyed by 1-based data row number; a row keeps every error found on it.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<int,array<int,array{column:string,reason:string}>>
         */
        public function get_rejected_rows() {
            if ( null === $this->rejected_rows ) {
                $stored              = json_decode( WWP_Customer_Import_Storage::get_contents( $this->get_rejected_rows_path() ), true );
                $this->rejected_rows = is_array( $stored ) ? $stored : array();
            }

            return $this->rejected_rows;
        }

        /**
         * Path of the file holding the rows the preview rejected, or '' when there is none.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_rejected_rows_path() {
            return (string) get_post_meta( $this->get_id(), self::META_REJECTED_ROWS_PATH, true );
        }

        /**
         * Unix time the job was started, or 0 when it hasn't been.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_started_ts() {
            return absint( get_post_meta( $this->get_id(), self::META_STARTED_TS, true ) );
        }

        /**
         * Record that the job was started now.
         *
         * @since 2.4.0
         * @access public
         */
        public function mark_started() {
            update_post_meta( $this->get_id(), self::META_STARTED_TS, time() );
        }

        /**
         * Unix time the job ended, or 0 while it hasn't.
         *
         * @since 2.4.0
         * @access public
         *
         * @return int
         */
        public function get_finished_ts() {
            return absint( get_post_meta( $this->get_id(), self::META_FINISHED_TS, true ) );
        }

        /**
         * Record that the job ended now.
         *
         * @since 2.4.0
         * @access public
         */
        public function mark_finished() {
            update_post_meta( $this->get_id(), self::META_FINISHED_TS, time() );
        }

        /**
         * The first failed or skipped rows, in the order they were processed, for the results screen.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array<int,array{row:int,email:string,column:string,status:string,reason:string}>
         */
        public function get_result_rows() {
            $stored = get_post_meta( $this->get_id(), self::META_RESULT_ROWS, true );

            return is_array( $stored ) ? array_values( $stored ) : array();
        }

        /**
         * Keep a failed or skipped row for the results screen, while fewer than
         * {@see self::RESULT_ROWS_LIMIT} are kept. A row number already kept is ignored, so a batch
         * that re-records a row after a restart doesn't list it twice.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array $entry {
         *     The row.
         *
         *     @type int    $row    1-based data row number.
         *     @type string $email  The row's email cell.
         *     @type string $column Column the reason is about, or '' when it isn't about one.
         *     @type string $status `failed` or `skipped`.
         *     @type string $reason What went wrong.
         * }
         */
        public function add_result_row( $entry ) {
            $rows   = $this->get_result_rows();
            $number = isset( $entry['row'] ) ? absint( $entry['row'] ) : 0;

            if ( 0 === $number || count( $rows ) >= self::RESULT_ROWS_LIMIT || in_array( $number, wp_list_pluck( $rows, 'row' ), true ) ) {
                return;
            }

            $rows[] = array(
                'row'    => $number,
                'email'  => isset( $entry['email'] ) ? (string) $entry['email'] : '',
                'column' => isset( $entry['column'] ) ? (string) $entry['column'] : '',
                'status' => isset( $entry['status'] ) ? (string) $entry['status'] : '',
                'reason' => isset( $entry['reason'] ) ? (string) $entry['reason'] : '',
            );

            update_post_meta( $this->get_id(), self::META_RESULT_ROWS, wp_slash( $rows ) );
        }

        /**
         * How many invitation emails the site's mailer refused to send.
         *
         * Counts only what `wp_mail()` reports as not sent. A host that accepts mail and drops it
         * later, for example over an hourly limit, still counts as sent.
         *
         * @since 2.4.0
         * @access public
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1115
         *
         * @return int
         */
        public function get_failed_invitations() {
            return absint( get_post_meta( $this->get_id(), self::META_FAILED_INVITATIONS, true ) );
        }

        /**
         * Add one invitation email the site's mailer refused to send.
         *
         * @since 2.4.0
         * @access public
         * @see   https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1115
         */
        public function increment_failed_invitations() {
            update_post_meta( $this->get_id(), self::META_FAILED_INVITATIONS, $this->get_failed_invitations() + 1 );
        }

        /**
         * Display name of the user who started the import, or '' when that user no longer exists.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public function get_user_name() {
            $user = get_userdata( $this->get_user_id() );

            return $user instanceof WP_User ? (string) $user->display_name : '';
        }

        /**
         * The job as the REST routes return it.
         *
         * Matches the `job` part of {@see WWP_REST_Customer_Import_V1_Controller::get_item_schema()};
         * the routes add `failed_rows_url` and, for a preview, `preview`. Times are GMT, in RFC 3339
         * without a timezone suffix, like `date_created`.
         *
         * @since 2.4.0
         * @access public
         *
         * @return array
         */
        public function to_array() {
            return array(
                'id'                 => $this->get_id(),
                'status'             => $this->get_status(),
                'file_name'          => $this->get_file_name(),
                'user_id'            => $this->get_user_id(),
                'user_name'          => $this->get_user_name(),
                'date_created'       => mysql_to_rfc3339( $this->get_date_created_gmt() ),
                'date_started'       => self::format_ts( $this->get_started_ts() ),
                'date_finished'      => self::format_ts( $this->get_finished_ts() ),
                'total_rows'         => $this->get_total_rows(),
                'processed_rows'     => $this->get_offset(),
                'counts'             => $this->get_counts(),
                'result_rows'        => $this->get_result_rows(),
                'failed_invitations' => $this->get_failed_invitations(),
                'options'            => array(
                    'default_role'    => $this->get_default_role(),
                    'send_invitation' => $this->should_send_invitation(),
                    'update_profile'  => $this->should_update_profile(),
                    'source'          => $this->get_source(),
                ),
            );
        }

        /**
         * A Unix time as an RFC 3339 GMT date, or null for 0.
         *
         * @since 2.4.0
         * @access private
         *
         * @param int $timestamp Unix time.
         * @return string|null
         */
        private static function format_ts( $timestamp ) {
            return $timestamp ? mysql_to_rfc3339( gmdate( 'Y-m-d H:i:s', $timestamp ) ) : null;
        }
    }
}
