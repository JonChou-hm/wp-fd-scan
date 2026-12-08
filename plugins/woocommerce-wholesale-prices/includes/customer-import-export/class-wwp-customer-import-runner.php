<?php
/**
 * Runs confirmed customer imports in background batches.
 *
 * Starting a job queues it; Action Scheduler then processes about 50 rows per run, each run queueing
 * the next, so a 5,000-row file works on shared hosting (FR8.1). Only one import runs at a time. Each
 * failed or skipped row is written to the job's failed-rows file (FR8.4), the upload is deleted when
 * the job ends, and a daily cleanup prunes old previews, files and log entries (FR9).
 *
 * While batches run, the onboarding listeners on `set_user_role` and `add_user_role` are unhooked,
 * so a large import doesn't re-check onboarding after every row; they run once when the job ends.
 *
 * Implements #1108 for epic #1104.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1108
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Runner' ) ) {

    /**
     * Starts, batches, finishes and cleans up import jobs.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Runner {

        /**
         * Rows processed per batch.
         *
         * @since 2.4.0
         */
        const BATCH_SIZE = 50;

        /**
         * Seconds without progress, and with no batch queued or running, after which a job is stalled.
         *
         * @since 2.4.0
         */
        const STALL_SECONDS = 300;

        /**
         * Revives in a row, with no row finished in between, after which a stalled job fails.
         *
         * @since 2.4.0
         */
        const MAX_REVIVES = 3;

        /**
         * Seconds a never-started preview is kept.
         *
         * @since 2.4.0
         */
        const PREVIEW_TTL = DAY_IN_SECONDS;

        /**
         * Seconds a finished job, its files and its log entry are kept.
         *
         * @since 2.4.0
         */
        const RETENTION_SECONDS = 30 * DAY_IN_SECONDS;

        /**
         * Most finished jobs kept, and most entries the log returns.
         *
         * @since 2.4.0
         */
        const LOG_LIMIT = 20;

        /**
         * Statuses of a job that has started and not ended.
         *
         * @since 2.4.0
         */
        const ACTIVE_STATUSES = array( WWP_Customer_Import_Job::STATUS_QUEUED, WWP_Customer_Import_Job::STATUS_RUNNING );

        /**
         * Statuses of a job that has ended.
         *
         * @since 2.4.0
         */
        const FINISHED_STATUSES = array( WWP_Customer_Import_Job::STATUS_COMPLETED, WWP_Customer_Import_Job::STATUS_FAILED );

        /**
         * Hooks the onboarding listeners are unhooked from while batches run.
         *
         * @since 2.4.0
         */
        const ROLE_HOOKS = array( 'set_user_role', 'add_user_role' );

        /**
         * Header of the failed-rows file's extra column.
         *
         * @since 2.4.0
         */
        const REASON_COLUMN = 'reason';

        /**
         * Single main instance of WWP_Customer_Import_Runner.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Runner|null
         */
        private static $_instance = null;

        /**
         * Processes each row; anything with the row processor's `process()` method.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import_Row_Processor
         */
        private $processor;

        /**
         * Listeners unhooked for the running batch: hook, callback and priority.
         *
         * @since 2.4.0
         * @access private
         * @var array
         */
        private $unhooked = array();

        /**
         * Callbacks of each hook and priority the listeners were unhooked from, as they were before.
         *
         * @since 2.4.0
         * @access private
         * @var array
         */
        private $buckets = array();

        /**
         * Constructor.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WWP_Customer_Import_Row_Processor|null $processor Row processor. Default the shared one.
         */
        public function __construct( $processor = null ) {
            $this->processor = null === $processor ? WWP_Customer_Import_Row_Processor::instance() : $processor;
        }

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Runner
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Register hooks.
         *
         * @since 2.4.0
         * @access public
         */
        public function run() {
            add_action( WWP_Customer_Import_Export::BATCH_HOOK, array( $this, 'run_batch' ) );
            add_action( WWP_Customer_Import_Export::CLEANUP_HOOK, array( $this, 'cleanup' ) );
            add_action( 'action_scheduler_ensure_recurring_actions', array( $this, 'schedule_cleanup' ) );
            add_action( 'admin_post_' . WWP_Customer_Import_Export::FAILED_ROWS_ACTION, array( $this, 'download_failed_rows' ) );
        }

        /**
         * Start a previewed job: queue it and its first batch.
         *
         * The job is claimed with a conditional status update before anything else, so two requests
         * can't both start it. A job that finds another one active after claiming revives that one if it
         * stalled, then gives its claim back unless the revive failed it.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WWP_Customer_Import_Job $job The job.
         * @return true|WP_Error A 409 error when the job isn't a preview or another import is active.
         */
        public function start( WWP_Customer_Import_Job $job ) {
            if ( ! $job->claim_status( WWP_Customer_Import_Job::STATUS_PREVIEWED, WWP_Customer_Import_Job::STATUS_QUEUED ) ) {
                return new WP_Error(
                    'wwp_customer_import_already_started',
                    __( 'This import has already started. Upload the file again to run a new import.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 409 )
                );
            }

            $active_id = self::get_active_job_id( $job->get_id() );

            // Revive a stalled blocker here, or it blocks every new import until someone polls its ID.
            if ( $active_id ) {
                $active = WWP_Customer_Import_Job::get( $active_id );

                if ( $active instanceof WWP_Customer_Import_Job ) {
                    $this->maybe_revive( $active );
                }

                // The revive fails a job that stalled too often, which no longer blocks this one.
                $active_id = self::get_active_job_id( $job->get_id() );
            }

            if ( $active_id ) {
                $job->claim_status( WWP_Customer_Import_Job::STATUS_QUEUED, WWP_Customer_Import_Job::STATUS_PREVIEWED );

                return new WP_Error(
                    'wwp_customer_import_active_job',
                    __( 'Another import is running. Wait for it to finish, then start this one.', 'woocommerce-wholesale-prices' ),
                    array(
                        'status' => 409,
                        'job_id' => $active_id,
                    )
                );
            }

            $job->mark_started();
            $job->touch_progress();

            WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::IMPORT_RUNS );

            if ( '' !== $job->get_source() ) {
                WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::SOURCE_PREFIX . $job->get_source() );
            }

            $this->schedule_cleanup();
            self::enqueue_batch( $job );

            return true;
        }

        /**
         * Process the next batch of a job's rows, resuming from its stored offset.
         *
         * Re-reads the stored upload through {@see WWP_Customer_Import::parse()}, so the rows have the
         * numbers the preview gave them. Rows the preview rejected are not processed: they go to the
         * failed-rows file with their reasons, so the preview's Invalid count and the Failed count agree.
         *
         * Each row's result, the offset and the progress time are saved as soon as the row ends, so a
         * batch killed part-way (a timeout, running out of memory, an `exit` in an extension hook) loses
         * at most the row it was on. The next batch fails that row instead of running it again: it may
         * already have been imported, and a row that always kills the process would never end the job.
         * A row whose result was saved before the batch stopped only has its offset moved.
         *
         * @since 2.4.0
         * @access public
         *
         * @param int $job_id Job ID.
         */
        public function run_batch( $job_id ) {
            $job = WWP_Customer_Import_Job::get( $job_id );

            if ( ! $job instanceof WWP_Customer_Import_Job || ! in_array( $job->get_status(), self::ACTIVE_STATUSES, true ) ) {
                return;
            }

            $job->claim_status( WWP_Customer_Import_Job::STATUS_QUEUED, WWP_Customer_Import_Job::STATUS_RUNNING );

            $offset = $job->get_offset();

            // Keep the file's own cells only for the rows this batch can handle: the row a stopped
            // batch was on, at the offset, then up to a full batch after it.
            $parsed = WWP_Customer_Import::parse( WWP_Customer_Import_Storage::get_contents( $job->get_file_path() ), $offset, self::BATCH_SIZE + 1 );

            // The upload is gone or no longer readable, so no further row can be imported.
            if ( is_wp_error( $parsed ) ) {
                $this->finish( $job, WWP_Customer_Import_Job::STATUS_FAILED );
                return;
            }

            $header   = $parsed['header'];
            $rejected = $job->get_rejected_rows();
            $written  = true;

            // Each saved row adds 1 to the counts and 1 to the offset, so counts ahead of the offset mean
            // the last batch saved this row's result, then stopped before moving the offset.
            if ( array_sum( $job->get_counts() ) > $offset ) {
                $job->set_offset( ++$offset );
            } elseif ( $job->get_current_row() === $offset && $offset < count( $parsed['rows'] ) ) {
                // The last batch stopped part-way through this row.
                $stopped = array(
                    'result' => WWP_Customer_Import_Row_Processor::RESULT_FAILED,
                    'reason' => __( 'The import stopped while this row was being processed. Check this customer, then import the row again if needed.', 'woocommerce-wholesale-prices' ),
                );

                $stopped_row = array_slice( $parsed['rows'], $offset, 1, true );
                $number      = key( $stopped_row );

                if ( ! $this->record_row( $job, $header, $number, current( $stopped_row ), $parsed['cells'][ $number ], $stopped ) ) {
                    $this->finish( $job, WWP_Customer_Import_Job::STATUS_FAILED );
                    return;
                }

                $job->set_offset( ++$offset );
            }

            $this->unhook_listeners();

            try {
                foreach ( array_slice( $parsed['rows'], $offset, self::BATCH_SIZE, true ) as $number => $row ) {
                    if ( isset( $rejected[ $number ] ) ) {
                        $outcome = array(
                            'result' => WWP_Customer_Import_Row_Processor::RESULT_FAILED,
                            'reason' => implode( ' ', wp_list_pluck( $rejected[ $number ], 'reason' ) ),
                            'column' => (string) current( wp_list_pluck( $rejected[ $number ], 'column' ) ),
                        );
                    } else {
                        // Only a processed row runs hooks, so only it can stop the batch part-way.
                        $job->set_current_row( $offset );
                        $outcome = $this->process_row( $row, $number, $job );
                    }

                    $written = $this->record_row( $job, $header, $number, $row, $parsed['cells'][ $number ], $outcome );

                    if ( ! $written ) {
                        break;
                    }

                    $job->set_offset( ++$offset );
                    $job->touch_progress();
                }
            } finally {
                $this->rehook_listeners();
            }

            if ( ! $written ) {
                $this->finish( $job, WWP_Customer_Import_Job::STATUS_FAILED );
                return;
            }

            if ( $offset >= count( $parsed['rows'] ) ) {
                $this->finish( $job, WWP_Customer_Import_Job::STATUS_COMPLETED );
                return;
            }

            self::enqueue_batch( $job );
        }

        /**
         * Queue the next batch of a stalled job.
         *
         * A job is stalled when it is queued or running, no batch of it is pending or running, and it
         * has made no progress for {@see self::STALL_SECONDS}. The revive claims the job's progress time
         * with a conditional update first, so two requests can never both queue a batch.
         *
         * A job revived {@see self::MAX_REVIVES} times with no row finished in between fails instead,
         * so a job whose batches always die before a row ends (say, out of memory while reading the
         * upload) can't block every other import.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WWP_Customer_Import_Job $job The job.
         * @return bool True when a batch was queued.
         */
        public function maybe_revive( WWP_Customer_Import_Job $job ) {
            if ( ! in_array( $job->get_status(), self::ACTIVE_STATUSES, true ) ) {
                return false;
            }

            $progress_ts = $job->get_progress_ts();

            if ( time() - $progress_ts < self::STALL_SECONDS ) {
                return false;
            }

            if ( as_has_scheduled_action( WWP_Customer_Import_Export::BATCH_HOOK, array( $job->get_id() ), WWP_Customer_Import_Export::ACTION_GROUP ) ) {
                return false;
            }

            if ( ! $job->claim_progress( $progress_ts ) ) {
                return false;
            }

            $revives = $job->get_revives();
            $count   = $revives['offset'] === $job->get_offset() ? $revives['count'] + 1 : 1;

            if ( $count > self::MAX_REVIVES ) {
                $this->finish( $job, WWP_Customer_Import_Job::STATUS_FAILED );
                return false;
            }

            $job->set_revives( $job->get_offset(), $count );
            self::enqueue_batch( $job );

            return true;
        }

        /**
         * Schedule the daily cleanup once.
         *
         * @since 2.4.0
         * @access public
         */
        public function schedule_cleanup() {
            if ( ! function_exists( 'as_schedule_recurring_action' ) || as_has_scheduled_action( WWP_Customer_Import_Export::CLEANUP_HOOK, array(), WWP_Customer_Import_Export::ACTION_GROUP ) ) {
                return;
            }

            as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, WWP_Customer_Import_Export::CLEANUP_HOOK, array(), WWP_Customer_Import_Export::ACTION_GROUP );
        }

        /**
         * Delete never-started previews after a day, and finished jobs after 30 days or beyond the
         * newest 20, with their files. Queued and running jobs are never touched.
         *
         * @since 2.4.0
         * @access public
         */
        public function cleanup() {
            $now = time();

            foreach ( self::find_job_ids( array( WWP_Customer_Import_Job::STATUS_PREVIEWED ), $now - self::PREVIEW_TTL ) as $job_id ) {
                self::delete_job( $job_id );
            }

            $expired = self::find_job_ids( self::FINISHED_STATUSES, $now - self::RETENTION_SECONDS );
            $extra   = array_slice( self::find_job_ids( self::FINISHED_STATUSES ), self::LOG_LIMIT );

            foreach ( array_unique( array_merge( $expired, $extra ) ) as $job_id ) {
                self::delete_job( $job_id );
            }
        }

        /**
         * The import log: started jobs, newest first (FR9). The users who started them are loaded in one
         * query, so each job's user name costs none.
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Job[]
         */
        public static function get_log() {
            $statuses = array_merge( self::ACTIVE_STATUSES, self::FINISHED_STATUSES );
            $jobs     = array_values( array_filter( array_map( array( 'WWP_Customer_Import_Job', 'get' ), self::find_job_ids( $statuses, 0, self::LOG_LIMIT ) ) ) );
            $user_ids = array();

            foreach ( $jobs as $job ) {
                $user_ids[] = $job->get_user_id();
            }

            cache_users( array_unique( $user_ids ) );

            return $jobs;
        }

        /**
         * Signed link that downloads a job's failed-rows file, or null when it has none.
         *
         * Built without wp_nonce_url(), which HTML-escapes the `&` and would break the link in JSON.
         *
         * @since 2.4.0
         * @access public
         *
         * @param WWP_Customer_Import_Job $job The job.
         * @return string|null
         */
        public static function get_failed_rows_url( WWP_Customer_Import_Job $job ) {
            $path = $job->get_failed_rows_path();

            if ( ! WWP_Customer_Import_Storage::is_inside( $path ) || ! file_exists( $path ) ) {
                return null;
            }

            return add_query_arg(
                array(
                    'action'   => WWP_Customer_Import_Export::FAILED_ROWS_ACTION,
                    'job_id'   => $job->get_id(),
                    '_wpnonce' => wp_create_nonce( self::failed_rows_nonce_action( $job->get_id() ) ),
                ),
                admin_url( 'admin-post.php' )
            );
        }

        /**
         * Send a job's failed-rows file as a download. Needs the link's nonce and the import capability.
         *
         * @since 2.4.0
         * @access public
         */
        public function download_failed_rows() {
            $job_id = isset( $_GET['job_id'] ) ? absint( wp_unslash( $_GET['job_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is per job, so the ID is read first and verified on the next line.

            check_admin_referer( self::failed_rows_nonce_action( $job_id ) );

            if ( ! WWP_Customer_Import_Permissions::can_import() ) {
                wp_die(
                    esc_html__( 'You are not allowed to download failed import rows.', 'woocommerce-wholesale-prices' ),
                    '',
                    array( 'response' => 403 )
                );
            }

            $job  = WWP_Customer_Import_Job::get( $job_id );
            $path = $job instanceof WWP_Customer_Import_Job ? $job->get_failed_rows_path() : '';

            if ( ! WWP_Customer_Import_Storage::is_inside( $path ) || ! file_exists( $path ) ) {
                wp_die(
                    esc_html__( 'This failed-rows file is no longer available. Files are kept for 30 days.', 'woocommerce-wholesale-prices' ),
                    '',
                    array( 'response' => 404 )
                );
            }

            nocache_headers();
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( pathinfo( $job->get_file_name(), PATHINFO_FILENAME ) . '-failed-rows.csv' ) );

            echo WWP_Customer_Import_Storage::get_contents( $path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download; every cell is formula-escaped by WWP_Customer_Import_CSV::put_row().
            exit;
        }

        /**
         * Process one row, turning an error thrown by an extension hook into a failed row, so one bad
         * row never stops the rest of the import (FR8.2).
         *
         * @since 2.4.0
         * @access private
         *
         * @param array                   $row    Column key => cell value.
         * @param int                     $number 1-based data row number.
         * @param WWP_Customer_Import_Job $job    The job.
         * @return array{result:string,reason:string}
         */
        private function process_row( $row, $number, WWP_Customer_Import_Job $job ) {
            try {
                return $this->processor->process( $row, $number, $job );
            } catch ( Throwable $error ) {
                wc_get_logger()->error(
                    sprintf( 'Customer import job %d, row %d: %s', $job->get_id(), $number, $error->getMessage() ),
                    array( 'source' => WWP_Customer_Import_Export::ACTION_GROUP )
                );

                return array(
                    'result' => WWP_Customer_Import_Row_Processor::RESULT_FAILED,
                    'reason' => __( 'An error stopped this row from importing. Details are in WooCommerce > Status > Logs.', 'woocommerce-wholesale-prices' ),
                );
            }
        }

        /**
         * End a job: delete its upload, record the result, then run the onboarding checks once.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WWP_Customer_Import_Job $job    The job.
         * @param string                  $status STATUS_COMPLETED or STATUS_FAILED.
         */
        private function finish( WWP_Customer_Import_Job $job, $status ) {
            // Before the status, so a poll that sees the job ended also sees when.
            $job->mark_finished();
            $job->set_status( $status );

            WWP_Customer_Import_Storage::delete_file( $job->get_file_path() );
            $job->set_file_path( '' );

            $counts = $job->get_counts();

            // Unchanged rows don't count (D8). add_option() keeps the first import's time.
            if ( $counts['created'] + $counts['updated'] >= 1 ) {
                add_option( WWP_CUSTOMER_IMPORT_COMPLETED_TS, time() );
            }

            WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::IMPORT_CREATED, $counts['created'] );
            WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::IMPORT_UPDATED, $counts['updated'] );
            WWP_Customer_Import_Usage::increment( WWP_Customer_Import_Usage::IMPORT_FAILED, $counts['failed'] );

            // Caches first, so the onboarding checks after them read the imported customers.
            WWP_Onboarding_WWP_Section::instance()->flush_detector_cache();
            WooCommerceWholeSalePrices::instance()->wwp_dashboard->clear_cache();
            WWP_Onboarding_Emails::instance()->maybe_dispatch();
            WWP_Onboarding_Telemetry::instance()->record_transitions();

            if ( class_exists( 'WWPP_Onboarding_Telemetry' ) ) {
                WWPP_Onboarding_Telemetry::instance()->record_transitions();
            }

            if ( WWP_Customer_Import_Job::STATUS_COMPLETED !== $status ) {
                return;
            }

            /**
             * Fires once when an import completes. Doesn't fire for a job that failed.
             *
             * @since 2.4.0
             *
             * @param int   $job_id The import job's ID.
             * @param array $counts The five counts, keyed by WWP_Customer_Import_Export::COUNT_KEYS.
             */
            do_action( WWP_Customer_Import_Hooks::COMPLETED, $job->get_id(), $counts );
        }

        /**
         * Save one row's result: its line in the failed-rows file when it failed or was skipped, then
         * its count, then, for the first few failed or skipped rows, a summary for the results screen.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WWP_Customer_Import_Job $job     The job.
         * @param string[]                $header  The file's header row, as in the file.
         * @param int                     $number  1-based data row number.
         * @param array                   $row     Column key => cell value.
         * @param string[]                $cells   The row's cells, as in the file.
         * @param array                   $outcome The row's result and reason, and the column the reason is about when known.
         * @return bool False when the failed-rows file couldn't be written.
         */
        private function record_row( WWP_Customer_Import_Job $job, $header, $number, $row, $cells, $outcome ) {
            // Unchanged rows need no fix, so only failed and skipped rows go to the file (FR8.4).
            $needs_fix = in_array( $outcome['result'], WWP_Customer_Import_Row_Processor::ATTENTION_RESULTS, true );

            // The user's own columns come back as the import read them (put_row() re-adds any formula
            // guard), cut or padded to the header so the reason always lines up under its column.
            $line = array_map( array( 'WWP_Customer_Import_CSV', 'unescape_cell' ), array_slice( $cells, 0, count( $header ) ) );
            $line = array_pad( $line, count( $header ), '' );

            if ( $needs_fix && ! $this->append_failed_row( $job, $header, array_merge( $line, array( $outcome['reason'] ) ) ) ) {
                return false;
            }

            $job->increment_count( $outcome['result'] );

            if ( $needs_fix ) {
                $job->add_result_row(
                    array(
                        'row'    => $number,
                        'email'  => isset( $row['email'] ) ? (string) $row['email'] : '',
                        'column' => isset( $outcome['column'] ) ? (string) $outcome['column'] : '',
                        'status' => $outcome['result'],
                        'reason' => (string) $outcome['reason'],
                    )
                );
            }

            return true;
        }

        /**
         * Add a row to a job's failed-rows file, creating it with a BOM and a header on first use.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WWP_Customer_Import_Job $job    The job.
         * @param string[]                $header The file's header row, as in the file.
         * @param string[]                $line   The row's cells, then the reason.
         * @return bool True when the row was written.
         */
        private function append_failed_row( WWP_Customer_Import_Job $job, $header, $line ) {
            $path = $job->get_failed_rows_path();

            if ( ! WWP_Customer_Import_Storage::is_inside( $path ) ) {
                $path = WWP_Customer_Import_Storage::generate_path( 'csv' );

                if ( is_wp_error( $path ) ) {
                    return false;
                }

                // Stored before the file is written, so the cleanup finds it even if the batch stops here.
                $job->set_failed_rows_path( $path );
            }

            $exists = file_exists( $path );
            $handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            if ( ! $exists ) {
                fwrite( $handle, WWP_Customer_Import_CSV::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
                WWP_Customer_Import_CSV::put_row( $handle, array_merge( $header, array( self::REASON_COLUMN ) ) );
            }

            WWP_Customer_Import_CSV::put_row( $handle, $line );

            rewind( $handle );
            $csv = stream_get_contents( $handle );
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            // A new file goes through put_contents() for the folder's file permissions.
            $saved = $exists
                ? WWP_Customer_Import_Storage::append_contents( $path, $csv )
                : WWP_Customer_Import_Storage::put_contents( $path, $csv );

            return $saved;
        }

        /**
         * Unhook the onboarding listeners that would re-check onboarding after every row.
         *
         * Left hooked on purpose: WWPP_Onboarding_Section::flush_detector_cache(), which only deletes a
         * transient, and the inbox note's role listener (#1113), which must see every assignment.
         *
         * @since 2.4.0
         * @access private
         */
        private function unhook_listeners() {
            $listeners = array(
                array( WWP_Onboarding_Emails::instance(), 'maybe_dispatch' ),
                array( WWP_Onboarding_Telemetry::instance(), 'schedule_reconcile' ),
                array( WWP_Onboarding_WWP_Section::instance(), 'flush_detector_cache' ),
            );

            if ( class_exists( 'WWPP_Onboarding_Telemetry' ) ) {
                $listeners[] = array( WWPP_Onboarding_Telemetry::instance(), 'schedule_reconcile' );
            }

            $this->unhooked = array();
            $this->buckets  = array();

            foreach ( self::ROLE_HOOKS as $hook ) {
                foreach ( $listeners as $callback ) {
                    $priority = has_action( $hook, $callback );

                    if ( false === $priority ) {
                        continue;
                    }

                    if ( ! isset( $this->buckets[ $hook ][ $priority ] ) ) {
                        $this->buckets[ $hook ][ $priority ] = $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ];
                    }

                    remove_action( $hook, $callback, $priority );
                    $this->unhooked[] = array( $hook, $callback, $priority );
                }
            }
        }

        /**
         * Hook back the listeners {@see self::unhook_listeners()} removed, in their original order.
         *
         * Because add_action() appends, each priority the listeners were removed from is emptied and
         * filled again in its saved order; callbacks added while the batch ran go last. Only add_action()
         * and remove_action() are used, so WP_Hook's own priority bookkeeping stays right.
         *
         * @since 2.4.0
         * @access private
         */
        private function rehook_listeners() {
            foreach ( $this->unhooked as $listener ) {
                add_action( $listener[0], $listener[1], $listener[2] );
            }

            foreach ( $this->buckets as $hook => $buckets ) {
                foreach ( $buckets as $priority => $saved ) {
                    $current = $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ];
                    $ordered = array_intersect_key( $saved, $current ) + $current;

                    if ( array_keys( $ordered ) === array_keys( $current ) ) {
                        continue;
                    }

                    foreach ( $current as $callback ) {
                        remove_action( $hook, $callback['function'], $priority );
                    }

                    foreach ( $ordered as $callback ) {
                        add_action( $hook, $callback['function'], $priority, $callback['accepted_args'] );
                    }
                }
            }

            $this->unhooked = array();
            $this->buckets  = array();
        }

        /**
         * Queue a job's next batch.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WWP_Customer_Import_Job $job The job.
         */
        private static function enqueue_batch( WWP_Customer_Import_Job $job ) {
            as_enqueue_async_action( WWP_Customer_Import_Export::BATCH_HOOK, array( $job->get_id() ), WWP_Customer_Import_Export::ACTION_GROUP );
        }

        /**
         * The queued or running import, or null. A stalled one is revived first, as a poll of it
         * would, and isn't returned when the revive fails it.
         *
         * Lets the Import & Export screen open on the running import's progress straight away.
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import_Job|null
         */
        public static function get_active_job() {
            $job_id = self::get_active_job_id( 0 );

            // get_post( 0 ) falls back to the global post, so an empty ID is never looked up.
            $job = $job_id ? WWP_Customer_Import_Job::get( $job_id ) : null;

            if ( ! $job instanceof WWP_Customer_Import_Job ) {
                return null;
            }

            self::instance()->maybe_revive( $job );

            return in_array( $job->get_status(), self::ACTIVE_STATUSES, true ) ? $job : null;
        }

        /**
         * ID of a queued or running job other than the given one, or 0.
         *
         * @since 2.4.0
         * @access private
         *
         * @param int $exclude_id Job to leave out.
         * @return int
         */
        private static function get_active_job_id( $exclude_id ) {
            $ids = array_diff( self::find_job_ids( self::ACTIVE_STATUSES ), array( $exclude_id ) );

            return $ids ? (int) reset( $ids ) : 0;
        }

        /**
         * IDs of jobs with the given statuses, newest first.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string[] $statuses     Job statuses.
         * @param int      $created_before Only jobs created before this Unix time; 0 for any.
         * @param int      $limit        Most IDs returned; -1 for all.
         * @return int[]
         */
        private static function find_job_ids( $statuses, $created_before = 0, $limit = -1 ) {
            $args = array(
                'post_type'        => WWP_Customer_Import_Export::POST_TYPE,
                'post_status'      => 'private',
                'fields'           => 'ids',
                'posts_per_page'   => $limit,
                'orderby'          => array(
                    'date' => 'DESC',
                    'ID'   => 'DESC',
                ),
                'no_found_rows'    => true,
                'suppress_filters' => true,
                'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few posts: the cleanup keeps at most 20 finished jobs.
                    array(
                        'key'     => WWP_Customer_Import_Job::META_STATUS,
                        'value'   => $statuses,
                        'compare' => 'IN',
                    ),
                ),
            );

            if ( $created_before > 0 ) {
                $args['date_query'] = array(
                    array(
                        'column' => 'post_date_gmt',
                        'before' => gmdate( 'Y-m-d H:i:s', $created_before ),
                    ),
                );
            }

            return array_map( 'intval', get_posts( $args ) );
        }

        /**
         * Delete a job and every file it holds.
         *
         * @since 2.4.0
         * @access private
         *
         * @param int $job_id Job ID.
         */
        private static function delete_job( $job_id ) {
            $job = WWP_Customer_Import_Job::get( $job_id );

            if ( ! $job instanceof WWP_Customer_Import_Job ) {
                return;
            }

            WWP_Customer_Import_Storage::delete_file( $job->get_file_path() );
            WWP_Customer_Import_Storage::delete_file( $job->get_failed_rows_path() );
            WWP_Customer_Import_Storage::delete_file( $job->get_rejected_rows_path() );

            wp_delete_post( $job_id, true );
        }

        /**
         * Nonce action of one job's failed-rows download.
         *
         * @since 2.4.0
         * @access private
         *
         * @param int $job_id Job ID.
         * @return string
         */
        private static function failed_rows_nonce_action( $job_id ) {
            return WWP_Customer_Import_Export::FAILED_ROWS_ACTION . '_' . absint( $job_id );
        }
    }
}
