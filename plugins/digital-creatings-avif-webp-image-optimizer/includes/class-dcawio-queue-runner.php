<?php
defined( 'ABSPATH' ) || exit;

/**
 * Processes the DCAWIO conversion queue via WP-Cron and admin AJAX.
 */
class Dcawio_Queue_Runner {

    /** Maximum jobs claimed per batch (each job = one format × viewport variant). */
    public const MAX_BATCH_SIZE = 50;

    private const CRON_HOOK     = 'dcawio_process_image_queue';
    private const LOCK_KEY      = 'dcawio_queue_processing_lock';
    private const LOCK_TTL      = 90;

    private Dcawio_Settings $settings;
    private Dcawio_Queue    $queue;

    public function __construct( Dcawio_Settings $settings ) {
        $this->settings = $settings;
        $this->queue    = Dcawio_Queue::instance();
    }

    public function init(): void {
        add_filter( 'cron_schedules', [ $this, 'add_cron_interval' ] );
        add_action( self::CRON_HOOK, [ $this, 'cron_process' ] );

        add_action( 'wp_ajax_dcawio_process_queue', [ $this, 'ajax_process_queue' ] );
        add_action( 'wp_ajax_dcawio_queue_status', [ $this, 'ajax_queue_status' ] );
        add_action( 'wp_ajax_dcawio_live_dashboard', [ $this, 'ajax_live_dashboard' ] );
        add_action( 'wp_ajax_dcawio_clear_queue', [ $this, 'ajax_clear_queue' ] );
        add_action( 'wp_ajax_dcawio_retry_failed_queue', [ $this, 'ajax_retry_failed_queue' ] );

        add_action( 'shutdown', [ $this, 'maybe_process_on_shutdown' ], 20 );

        self::maybe_schedule();
    }

    public static function maybe_schedule(): void {
        self::ensure_cron_scheduled();
    }

    /**
     * Ensure a future cron event exists (WP-Cron often leaves past-due timestamps).
     */
    public static function ensure_cron_scheduled(): void {
        if ( ! Dcawio_Settings::instance()->get( 'queue_enabled', true ) ) {
            self::unschedule();
            return;
        }

        $next = wp_next_scheduled( self::CRON_HOOK );

        if ( ! $next || $next < ( time() - 30 ) ) {
            self::unschedule();
            wp_schedule_event( time() + 30, 'dcawio_every_minute', self::CRON_HOOK );
        }
    }

    public static function unschedule(): void {
        while ( $timestamp = wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }

    public function add_cron_interval( array $schedules ): array {
        $minutes = max( 1, min( 15, (int) Dcawio_Settings::instance()->get( 'queue_interval', 1 ) ) );

        $schedules['dcawio_every_minute'] = [
            'interval' => $minutes * MINUTE_IN_SECONDS,
            'display'  => sprintf(
                /* translators: %d: minutes */
                __( 'Every %d minutes (SIO)', 'digital-creatings-avif-webp-image-optimizer' ),
                $minutes
            ),
        ];

        return $schedules;
    }

    public function cron_process(): void {
        if ( ! $this->settings->get( 'queue_enabled', true ) ) {
            return;
        }

        $this->process_until_time_limit();
        $this->continue_bulk_scan_in_background();
    }

    /**
     * Keep Queue All scan progressing even when admin page is closed.
     *
     * The browser-driven loop can stop when the user navigates away. Cron picks up
     * the saved scanner state and advances one batch so discovery keeps moving.
     */
    private function continue_bulk_scan_in_background(): void {
        if ( ! class_exists( 'Dcawio_Media_Scanner', false ) ) {
            return;
        }

        if ( Dcawio_Media_Scanner::is_cancelled() ) {
            return;
        }

        $state = get_transient( Dcawio_Media_Scanner::STATE_KEY );
        if ( ! is_array( $state ) || ! empty( $state['done'] ) ) {
            return;
        }

        $scanner = new Dcawio_Media_Scanner( $this->settings );
        $scanner->process_batch();
    }

    /**
     * Process a few jobs at end of front-end requests when queue has pending work.
     */
    public function maybe_process_on_shutdown(): void {
        if ( is_admin() || wp_doing_cron() || wp_doing_ajax() ) {
            return;
        }

        if ( ! $this->settings->get( 'queue_enabled', true ) ) {
            return;
        }

        if ( ! $this->settings->get( 'queue_shutdown_process', true ) ) {
            return;
        }

        $this->queue->reconcile( $this->settings );

        $stats = $this->queue->stats();
        if ( $stats['pending'] < 1 ) {
            return;
        }

        $this->process_batch( $this->get_batch_size(), $this->get_time_limit() );
    }

    public function ajax_process_queue(): void {
        check_ajax_referer( Dcawio_Admin::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $batch  = isset( $_POST['batch'] ) ? max( 1, min( self::max_batch_size(), (int) $_POST['batch'] ) ) : null;
        $result = $this->process_until_time_limit( $batch );
        $result['queue'] = $this->queue_payload();

        wp_send_json_success( $result );
    }

    public function ajax_queue_status(): void {
        check_ajax_referer( Dcawio_Admin::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $filter = $this->sanitize_job_filter(
            isset( $_POST['queue_filter'] )
                ? sanitize_text_field( wp_unslash( $_POST['queue_filter'] ) )
                : 'active'
        );
        wp_send_json_success( $this->queue_payload( false, true, $filter ) );
    }

    public function ajax_live_dashboard(): void {
        check_ajax_referer( Dcawio_Admin::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $filter = $this->sanitize_job_filter(
            isset( $_POST['queue_filter'] )
                ? sanitize_text_field( wp_unslash( $_POST['queue_filter'] ) )
                : 'active'
        );
        $force  = ! empty( $_POST['refresh_cache'] );

        wp_send_json_success( $this->live_dashboard_payload( $filter, $force ) );
    }

    /**
     * @return array<string, mixed>
     */
    public function live_dashboard_payload( string $job_filter = 'active', bool $refresh_cache = false ): array {
        $converter = new Dcawio_Converter( $this->settings );
        $queue     = $this->queue_payload( false, true, $job_filter );

        $bulk_scan = null;
        if ( class_exists( 'Dcawio_Media_Scanner', false ) ) {
            $bulk_scan = Dcawio_Media_Scanner::status_snapshot();
        }

        return [
            'cache'         => $converter->cache_live_snapshot( 30, $refresh_cache ),
            'queue'         => $queue,
            'bulk_scan'     => $bulk_scan,
            'updated_at'    => time(),
            'updated_label' => wp_date( 'g:i:s a' ),
        ];
    }

    private function sanitize_job_filter( string $filter ): string {
        $allowed = [ 'active', 'all', 'pending', 'processing', 'failed', 'done' ];

        return in_array( $filter, $allowed, true ) ? $filter : 'active';
    }

    public function ajax_retry_failed_queue(): void {
        check_ajax_referer( Dcawio_Admin::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $retried = $this->queue->retry_failed_jobs();

        wp_send_json_success(
            [
                'retried' => $retried,
                'queue'   => $this->queue_payload( false ),
                'message' => $retried > 0
                    ? sprintf(
                        /* translators: %d: number of jobs moved back to pending */
                        __( 'Moved %d failed item(s) back to the queue for retry.', 'digital-creatings-avif-webp-image-optimizer' ),
                        $retried
                    )
                    : __( 'No failed items to retry.', 'digital-creatings-avif-webp-image-optimizer' ),
            ]
        );
    }

    public function ajax_clear_queue(): void {
        check_ajax_referer( Dcawio_Admin::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $scope = sanitize_key( wp_unslash( $_POST['scope'] ?? 'pending' ) );

        if ( 'all' === $scope ) {
            Dcawio_Media_Scanner::cancel_scan();
            Dcawio_Media_Scanner::resume_after_clear();
            delete_transient( Dcawio_Media_Scanner::DISCOVERY_PAUSE_KEY );
            $this->queue->flush_all();
            $removed = 0;
            $message = __( 'Queue cleared.', 'digital-creatings-avif-webp-image-optimizer' );
        } elseif ( 'failed' === $scope ) {
            $removed = $this->queue->clear( 'failed' );
            $message = sprintf(
                /* translators: %d: number of jobs removed */
                __( 'Removed %d failed item(s).', 'digital-creatings-avif-webp-image-optimizer' ),
                $removed
            );
        } else {
            Dcawio_Queue::lock_writes();
            Dcawio_Media_Scanner::cancel_scan();
            $removed = $this->queue->clear_pending_work();
            $message = sprintf(
                /* translators: %d: number of jobs removed */
                __( 'Removed %d queued item(s). Any running “Queue All Files” scan was stopped.', 'digital-creatings-avif-webp-image-optimizer' ),
                $removed
            );
        }

        wp_send_json_success(
            [
                'removed'       => $removed,
                'queue'         => $this->queue_payload( false ),
                'message'       => $message,
                'scan_aborted'  => in_array( $scope, [ 'all', 'pending' ], true ),
            ]
        );
    }

    /**
     * @return array{processed: int, succeeded: int, failed: int, remaining: int}
     */
    public function process_batch( ?int $batch_size = null, ?int $time_limit = null ): array {
        $this->queue->reconcile( $this->settings );

        if ( ! $this->acquire_processing_lock() ) {
            return [
                'processed' => 0,
                'succeeded' => 0,
                'failed'    => 0,
                'remaining' => $this->queue->stats()['pending'],
                'locked'    => true,
            ];
        }

        $batch_size = $batch_size ?? $this->get_batch_size();
        $time_limit = $time_limit ?? $this->get_time_limit();
        $started    = time();

        $converter = new Dcawio_Converter( $this->settings );
        $converter->set_queue_mode( false );

        $jobs       = $this->queue->claim_batch( $batch_size );
        $claimed_ids = array_map(
            static fn( array $job ): string => (string) $job['id'],
            $jobs
        );
        $processed = 0;
        $succeeded = 0;
        $failed    = 0;

        try {
            foreach ( $jobs as $job ) {
                if ( ( time() - $started ) >= $time_limit ) {
                    $this->queue->requeue( $job['id'] );
                    break;
                }

                $processed++;

                if ( $converter->variant_cache_ready(
                    (string) $job['src_url'],
                    (string) $job['format'],
                    (bool) $job['is_mobile']
                ) ) {
                    $this->queue->mark_done( $job['id'] );
                    $succeeded++;
                    continue;
                }

                $ok = $converter->convert_variant(
                    (string) $job['src_url'],
                    (string) $job['format'],
                    (bool) $job['is_mobile']
                );

                if ( $ok ) {
                    $this->queue->mark_done( $job['id'] );
                    $succeeded++;
                } else {
                    $this->queue->mark_failed( $job['id'], __( 'Conversion failed.', 'digital-creatings-avif-webp-image-optimizer' ) );
                    $failed++;
                }
            }
        } finally {
            $this->release_processing_lock();

            foreach ( $claimed_ids as $id ) {
                $this->queue->requeue_if_processing( $id );
            }
        }

        if ( $processed > 0 ) {
            update_option( 'dcawio_queue_last_run', time(), false );
        }

        if ( $succeeded > 0 ) {
            delete_transient( 'dcawio_cache_live_snapshot' );
            $this->update_throughput_estimate( $succeeded );
        }

        $remaining = $this->queue->stats()['pending'];

        self::ensure_cron_scheduled();

        return compact( 'processed', 'succeeded', 'failed', 'remaining' );
    }

    /**
     * Keep claiming batches until the time budget is used or pending is empty.
     *
     * @return array{processed: int, succeeded: int, failed: int, remaining: int, batches: int, locked?: bool}
     */
    public function process_until_time_limit( ?int $batch_size = null, ?int $time_limit = null ): array {
        $batch_size = $batch_size ?? $this->get_batch_size();
        $time_limit = $time_limit ?? $this->get_time_limit();
        $deadline   = time() + $time_limit;

        $totals = [
            'processed' => 0,
            'succeeded' => 0,
            'failed'    => 0,
            'remaining' => $this->queue->stats()['pending'],
            'batches'   => 0,
        ];

        while ( time() < $deadline ) {
            $remaining_seconds = $deadline - time();
            if ( $remaining_seconds < 1 ) {
                break;
            }

            $result = $this->process_batch( $batch_size, $remaining_seconds );

            if ( ! empty( $result['locked'] ) ) {
                $totals['locked'] = true;
                break;
            }

            $totals['batches']++;
            $totals['processed'] += (int) $result['processed'];
            $totals['succeeded'] += (int) $result['succeeded'];
            $totals['failed']    += (int) $result['failed'];
            $totals['remaining']  = (int) $result['remaining'];

            if ( (int) $result['processed'] < 1 || (int) $result['remaining'] < 1 ) {
                break;
            }
        }

        if ( (int) $totals['succeeded'] > 0 ) {
            $this->update_throughput_estimate( (int) $totals['succeeded'] );
        }

        return $totals;
    }

    public static function max_batch_size(): int {
        return max( 1, min( 100, (int) apply_filters( 'dcawio_max_queue_batch_size', self::MAX_BATCH_SIZE ) ) );
    }

    private function get_batch_size(): int {
        return max( 1, min( self::max_batch_size(), (int) $this->settings->get( 'queue_batch_size', 2 ) ) );
    }

    private function get_time_limit(): int {
        return max( 5, min( 60, (int) $this->settings->get( 'queue_time_limit', 20 ) ) );
    }

    /**
     * @return array<string, mixed>
     */
    public function queue_payload( bool $reconcile = true, bool $include_jobs = true, string $job_filter = 'active' ): array {
        self::ensure_cron_scheduled();

        if ( $reconcile ) {
            $this->queue->reconcile( $this->settings );
        }

        $stats      = $this->queue->stats();
        $job_limit  = (int) apply_filters( 'dcawio_admin_queue_jobs_limit', 100 );
        $job_limit  = max( 25, min( 200, $job_limit ) );
        $jobs       = $include_jobs ? $this->queue->list_jobs( $job_limit, $job_filter ) : [];
        $jobs_total = $include_jobs ? $this->queue->count_jobs( $job_filter ) : 0;
        $next       = wp_next_scheduled( self::CRON_HOOK ) ?: 0;
        $last       = (int) get_option( 'dcawio_queue_last_run', 0 );

        $cache_count = 0;
        if ( class_exists( 'Dcawio_Converter', false ) ) {
            $cache_count = (int) ( ( new Dcawio_Converter( $this->settings ) )->cache_live_snapshot( 1, false )['count'] ?? 0 );
        }

        $pipeline = class_exists( 'Dcawio_Media_Scanner', false )
            ? Dcawio_Media_Scanner::build_pipeline( $stats, $cache_count )
            : [];

        return [
            'stats'           => $stats,
            'jobs'            => $this->format_job_rows( $jobs ),
            'jobs_total'      => $jobs_total,
            'jobs_shown'      => count( $jobs ),
            'jobs_filter'     => $job_filter,
            'cron_next'       => $next,
            'cron_next_label' => $next
                ? wp_date( 'M j, Y g:i a', $next )
                : __( 'Not scheduled', 'digital-creatings-avif-webp-image-optimizer' ),
            'last_run'        => $last,
            'last_run_label'  => $last
                ? wp_date( 'M j, Y g:i a', $last )
                : __( 'Never', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_enabled'   => (bool) $this->settings->get( 'queue_enabled', true ),
            'is_active'       => $stats['pending'] > 0 || $stats['processing'] > 0,
            'batch_size'      => $this->get_batch_size(),
            'time_limit'      => $this->get_time_limit(),
            'pipeline'        => $pipeline,
        ];
    }

    private function update_throughput_estimate( int $succeeded ): void {
        if ( $succeeded < 1 ) {
            return;
        }

        $now  = time();
        $prev = get_option( 'dcawio_queue_throughput_sample', [] );
        $prev = is_array( $prev ) ? $prev : [ 'at' => $now, 'jobs' => 0 ];
        $elapsed = max( 20, $now - (int) ( $prev['at'] ?? $now ) );
        $rate    = (int) max( 120, ( ( $succeeded + (int) ( $prev['jobs'] ?? 0 ) ) / $elapsed ) * 3600 );
        $stored  = (int) get_option( 'dcawio_queue_throughput', 0 );
        $ema     = $stored > 0 ? (int) round( 0.65 * $stored + 0.35 * $rate ) : $rate;

        update_option( 'dcawio_queue_throughput', $ema, false );
        update_option( 'dcawio_queue_throughput_sample', [ 'at' => $now, 'jobs' => $succeeded ], false );
    }

    /**
     * @param list<array<string, mixed>> $jobs
     * @return list<array<string, mixed>>
     */
    private function format_job_rows( array $jobs ): array {
        return array_map(
            static function ( array $job ): array {
                $src_url  = (string) ( $job['src_url'] ?? '' );
                $parsed   = wp_parse_url( $src_url );
                $path     = (string) ( $parsed['path'] ?? '' );
                $basename = class_exists( 'Dcawio_Gravatar', false )
                    ? Dcawio_Gravatar::display_label_for_path( $path )
                    : basename( $path );

                return [
                    'id'         => $job['id'],
                    'src_url'    => $src_url,
                    'format'     => $job['format'],
                    'device'     => ! empty( $job['is_mobile'] ) ? 'mobile' : 'desktop',
                    'status'     => $job['status'],
                    'attempts'   => (int) ( $job['attempts'] ?? 0 ),
                    'added'      => (int) ( $job['added'] ?? 0 ),
                    'updated'    => (int) ( $job['updated'] ?? 0 ),
                    'error'      => (string) ( $job['error'] ?? '' ),
                    'basename'   => $basename,
                    'thumb_url'  => $src_url,
                    'path_label' => ltrim( str_replace( '/wp-content/uploads/', 'uploads/', $path ), '/' ),
                ];
            },
            $jobs
        );
    }

    private function acquire_processing_lock(): bool {
        if ( function_exists( 'wp_cache_add' ) && wp_using_ext_object_cache() ) {
            return wp_cache_add( self::LOCK_KEY, 1, 'dcawio_queue', self::LOCK_TTL );
        }

        if ( get_transient( self::LOCK_KEY ) ) {
            return false;
        }

        set_transient( self::LOCK_KEY, 1, self::LOCK_TTL );

        return true;
    }

    private function release_processing_lock(): void {
        if ( function_exists( 'wp_cache_delete' ) && wp_using_ext_object_cache() ) {
            wp_cache_delete( self::LOCK_KEY, 'dcawio_queue' );
        }
        delete_transient( self::LOCK_KEY );
    }
}
