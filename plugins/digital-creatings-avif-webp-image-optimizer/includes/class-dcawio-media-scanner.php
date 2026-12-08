<?php
defined( 'ABSPATH' ) || exit;

/**
 * Scans uploads and bulk-enqueues image conversions.
 *
 * Uses the media library database first (fast for large sites), then walks
 * remaining upload folders for non-library files.
 */
class Dcawio_Media_Scanner {

    public const STATE_KEY           = 'dcawio_bulk_enqueue_state';
    public const DISCOVERY_PAUSE_KEY = 'dcawio_queue_discovery_paused';
    public const SCAN_CANCELLED_KEY  = 'dcawio_bulk_scan_cancelled';

    private const FS_COUNT_CACHE_KEY   = 'dcawio_upload_image_file_count';
    public const SCAN_SUMMARY_OPTION   = 'dcawio_bulk_scan_summary';
    private const BATCH_LOCK_KEY       = 'dcawio_bulk_scan_batch_lock';
    private const STATE_TTL            = DAY_IN_SECONDS;
    private const PATH_SAMPLE_SIZE   = 250;
    /** Max registered size files counted per attachment (guards corrupt metadata). */
    private const MAX_PATHS_PER_ATTACHMENT = 64;
    private const BATCH_ATTACHMENTS  = 250;
    private const BATCH_FS_FILES     = 400;
    private const BATCH_SECONDS      = 18;

    /** @var list<string> */
    private const IMAGE_EXTENSIONS = [ 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'avif' ];

    private Dcawio_Settings  $settings;
    private Dcawio_Converter $converter;
    private Dcawio_Queue     $queue;

    private string $upload_basedir = '';
    private string $upload_baseurl = '';

    public function __construct( Dcawio_Settings $settings ) {
        $this->settings  = $settings;
        $this->converter = new Dcawio_Converter( $settings );
        $this->converter->set_queue_mode( false );
        $this->queue = Dcawio_Queue::instance();

        $upload               = wp_upload_dir();
        $this->upload_basedir = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
        $this->upload_baseurl = (string) ( $upload['baseurl'] ?? '' );
    }

    public static function has_resumable_state(): bool {
        $state = get_transient( self::STATE_KEY );

        return is_array( $state )
            && ! empty( $state['stopped_pending'] )
            && empty( $state['done'] )
            && ! self::is_cancelled();
    }

    /**
     * Active bulk scan snapshot for admin UI restore (survives page refresh).
     *
     * @return array<string, mixed>|null
     */
    public static function status_snapshot(): ?array {
        if ( self::is_cancelled() ) {
            return null;
        }

        $state = get_transient( self::STATE_KEY );
        if ( ! is_array( $state ) || ! empty( $state['done'] ) ) {
            return null;
        }

        $scanner = new self( Dcawio_Settings::instance() );
        $state['done'] = false;

        $payload                 = $scanner->payload( $state );
        $payload['scan_active']  = true;
        $payload['restore_hint'] = __( 'Bulk scan in progress — restored after page reload. It will continue automatically.', 'digital-creatings-avif-webp-image-optimizer' );
        $payload['queue']        = ( new Dcawio_Queue_Runner( Dcawio_Settings::instance() ) )->queue_payload( false, true, 'active' );

        return $payload;
    }

    /**
     * Start fresh or continue a paused scan (preserves library/filesystem offset).
     *
     * @return array<string, mixed>
     */
    public function start_or_resume( bool $force_restart = false ): array {
        if ( ! $force_restart && self::has_resumable_state() ) {
            if ( $this->queue->can_resume_bulk_scan() ) {
                return $this->resume_paused_scan();
            }

            return $this->payload_for_paused_state( get_transient( self::STATE_KEY ) );
        }

        return $this->start();
    }

    /**
     * Continue after queue cap pause (same scan position).
     *
     * @return array<string, mixed>
     */
    public function resume_paused_scan(): array {
        $state = get_transient( self::STATE_KEY );
        if ( ! is_array( $state ) ) {
            return $this->start();
        }

        $state['stopped_pending'] = false;
        set_transient( self::STATE_KEY, $state, self::STATE_TTL );

        return $this->process_batch();
    }

    /**
     * @param array<string, mixed>|false $state
     * @return array<string, mixed>
     */
    private function payload_for_paused_state( $state ): array {
        if ( ! is_array( $state ) ) {
            return [
                'done'    => true,
                'message' => __( 'No bulk enqueue in progress.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        $state['stopped_pending'] = true;
        $state['done']            = false;

        return $this->payload( $state );
    }

    /**
     * @return array<string, mixed>
     */
    public function start(): array {
        delete_transient( self::SCAN_CANCELLED_KEY );
        delete_transient( self::DISCOVERY_PAUSE_KEY );
        delete_transient( self::STATE_KEY );
        Dcawio_Queue::unlock_writes();

        if ( $this->upload_basedir === '' || ! is_dir( $this->upload_basedir ) ) {
            return [
                'done'    => true,
                'error'   => __( 'Uploads directory not found.', 'digital-creatings-avif-webp-image-optimizer' ),
                'message' => __( 'Uploads directory not found.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        $attachment_ids = $this->load_attachment_ids();

        $scan_total = $this->compute_scan_total( $attachment_ids );

        $state = [
            'phase'             => [] !== $attachment_ids ? 'library' : 'filesystem',
            'attachment_ids'    => $attachment_ids,
            'library_offset'    => 0,
            'library_total'     => count( $attachment_ids ),
            'scan_total'        => $scan_total,
            'stack'             => [ $this->upload_basedir ],
            'fs_cursor'         => null,
            'queued'            => 0,
            'skipped'           => 0,
            'scanned'           => 0,
            'jobs_added'        => 0,
            'started_at'        => time(),
            'stopped_pending'   => false,
            'done'              => false,
        ];

        set_transient( self::STATE_KEY, $state, self::STATE_TTL );

        return $this->process_batch();
    }

    /**
     * @return array<string, mixed>
     */
    public function process_batch(): array {
        if ( self::is_cancelled() ) {
            delete_transient( self::STATE_KEY );

            return [
                'done'      => true,
                'cancelled' => true,
                'message'   => __( 'Bulk scan stopped because the queue was cleared.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        if ( get_transient( self::BATCH_LOCK_KEY ) ) {
            $state = get_transient( self::STATE_KEY );
            if ( is_array( $state ) ) {
                return $this->payload( $state );
            }

            return [
                'done'    => true,
                'message' => __( 'Bulk scan is already running in another request.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        set_transient( self::BATCH_LOCK_KEY, 1, 30 );

        $state = get_transient( self::STATE_KEY );

        if ( ! is_array( $state ) ) {
            delete_transient( self::BATCH_LOCK_KEY );

            return [
                'done'    => true,
                'message' => __( 'No bulk enqueue in progress.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        if ( ! empty( $state['stopped_pending'] ) && $this->queue->can_resume_bulk_scan() ) {
            $state['stopped_pending'] = false;
        }

        $deadline = microtime( true ) + self::BATCH_SECONDS;

        if ( 'library' === ( $state['phase'] ?? '' ) ) {
            $state = $this->process_library_batch( $state, $deadline );
        } else {
            $state = $this->process_filesystem_batch( $state, $deadline );
        }

        $paused_at_limit = ! empty( $state['stopped_pending'] );

        if ( ! $paused_at_limit ) {
            $state['done'] = ! empty( $state['done'] ) || (
                'filesystem' === ( $state['phase'] ?? '' )
                && empty( $state['stack'] )
                && empty( $state['fs_cursor'] )
            );
        } else {
            $state['done'] = false;
        }

        $state = $this->sync_scan_total( $state );

        if ( $paused_at_limit && ! empty( $state['scan_total'] ) ) {
            $checked = (int) ( $state['scanned'] ?? 0 );
            $total   = (int) $state['scan_total'];
            if ( $total > 0 && $checked >= $total - 1 ) {
                self::save_scan_summary( $state );
            }
        }

        if ( ! empty( $state['done'] ) ) {
            self::save_scan_summary( $state );
            delete_transient( self::STATE_KEY );
        } else {
            set_transient( self::STATE_KEY, $state, self::STATE_TTL );
        }

        delete_transient( self::BATCH_LOCK_KEY );

        return $this->payload( $state );
    }

    /**
     * @param array<string, mixed> $state
     */
    public static function save_scan_summary( array $state ): void {
        update_option(
            self::SCAN_SUMMARY_OPTION,
            [
                'library_total' => (int) ( $state['library_total'] ?? 0 ),
                'scanned'       => (int) ( $state['scanned'] ?? 0 ),
                'skipped'       => (int) ( $state['skipped'] ?? 0 ),
                'queued'        => (int) ( $state['queued'] ?? 0 ),
                'jobs_added'    => (int) ( $state['jobs_added'] ?? 0 ),
                'scan_total'    => (int) ( $state['scan_total'] ?? 0 ),
                'started_at'    => (int) ( $state['started_at'] ?? time() ),
                'finished_at'   => time(),
            ],
            false
        );
    }

    /**
     * Real-world file counts for honest admin labels (not path-estimate totals).
     *
     * @return array{media_attachments: int, upload_image_files: int}
     */
    public static function site_inventory(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Single aggregate count for admin inventory labels.
        $attachments = (int) $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->posts}
            WHERE post_type = 'attachment'
            AND post_status IN ('inherit', 'private')
            AND post_mime_type LIKE 'image/%'"
        );

        $upload_images = get_transient( self::FS_COUNT_CACHE_KEY );
        if ( ! is_numeric( $upload_images ) ) {
            $scanner       = new self( Dcawio_Settings::instance() );
            $upload_images = $scanner->walk_count_upload_images( $scanner->upload_basedir );
            set_transient( self::FS_COUNT_CACHE_KEY, $upload_images, DAY_IN_SECONDS );
        }

        return [
            'media_attachments'  => max( 0, $attachments ),
            'upload_image_files' => max( 0, (int) $upload_images ),
        ];
    }

    public static function clear_scan_summary(): void {
        delete_option( self::SCAN_SUMMARY_OPTION );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get_scan_summary(): ?array {
        $summary = get_option( self::SCAN_SUMMARY_OPTION );

        return is_array( $summary ) ? $summary : null;
    }

    /**
     * Drop inflated counters saved by older scans (concurrent batches over-counted paths).
     *
     * @param array{pending: int, processing: int, failed: int, done: int, total: int} $queue_stats
     */
    public static function repair_scan_summary_if_needed( array $queue_stats ): void {
        $summary = self::get_scan_summary();
        if ( ! is_array( $summary ) ) {
            return;
        }

        $library_total = (int) ( $summary['library_total'] ?? 0 );
        if ( $library_total < 1 ) {
            $library_total = (int) ( self::site_inventory()['media_attachments'] ?? 0 );
        }

        $scanned = (int) ( $summary['scanned'] ?? 0 );
        if ( $library_total < 1 || $scanned <= $library_total * self::MAX_PATHS_PER_ATTACHMENT ) {
            return;
        }

        $queue_total = max( 0, (int) ( $queue_stats['total'] ?? 0 ) );

        update_option(
            self::SCAN_SUMMARY_OPTION,
            [
                'library_total' => $library_total,
                'scanned'       => 0,
                'skipped'       => (int) ( $summary['skipped'] ?? 0 ),
                'queued'        => $queue_total,
                'jobs_added'    => $queue_total,
                'scan_total'    => $library_total,
                'started_at'    => (int) ( $summary['started_at'] ?? (int) ( $summary['finished_at'] ?? time() ) ),
                'finished_at'   => (int) ( $summary['finished_at'] ?? time() ),
                'repaired_at'   => time(),
            ],
            false
        );
    }

    /**
     * @param array{pending: int, processing: int, failed: int, done: int, active: int} $queue_stats
     * @param array<string, mixed>|null                                                $scan_payload
     * @return array<string, mixed>
     */
    public static function build_pipeline( array $queue_stats, int $cache_variants, ?array $scan_payload = null ): array {
        self::repair_scan_summary_if_needed( $queue_stats );

        $state     = get_transient( self::STATE_KEY );
        $summary   = self::get_scan_summary();
        $inventory = self::site_inventory();

        $library_total = (int) ( $inventory['media_attachments'] ?? 0 );
        $upload_files  = (int) ( $inventory['upload_image_files'] ?? 0 );
        $paths_checked = 0;
        $paths_skip    = 0;
        $paths_queue   = 0;
        $scan_pct      = 0.0;
        $scan_done     = false;
        $scan_paused   = false;

        if ( is_array( $scan_payload ) ) {
            $scan_pct      = (float) ( $scan_payload['progress_percent'] ?? 0 );
            $library_total = max( $library_total, (int) ( $scan_payload['library_total'] ?? 0 ) );
            $paths_checked = (int) ( $scan_payload['scanned'] ?? 0 );
            $paths_queue   = (int) ( $scan_payload['queued'] ?? 0 );
            $paths_skip    = (int) ( $scan_payload['skipped'] ?? 0 );
            $scan_done     = ! empty( $scan_payload['done'] );
            $scan_paused   = ! empty( $scan_payload['paused_at_limit'] );
        } elseif ( is_array( $state ) ) {
            $scanner       = new self( Dcawio_Settings::instance() );
            $state         = $scanner->sync_scan_total( $state );
            $scan_pct      = $scanner->scan_progress_percent( $state );
            $library_total = max( $library_total, (int) ( $state['library_total'] ?? 0 ) );
            $paths_checked = (int) ( $state['scanned'] ?? 0 );
            $paths_queue   = (int) ( $state['queued'] ?? 0 );
            $paths_skip    = (int) ( $state['skipped'] ?? 0 );
            $scan_done     = ! empty( $state['done'] );
            $scan_paused   = ! empty( $state['stopped_pending'] );
        } elseif ( is_array( $summary ) ) {
            $library_total = max( $library_total, (int) ( $summary['library_total'] ?? 0 ) );
            $paths_checked = (int) ( $summary['scanned'] ?? 0 );
            $paths_queue   = (int) ( $summary['queued'] ?? 0 );
            $paths_skip    = (int) ( $summary['skipped'] ?? 0 );
            $scan_pct      = 100.0;
            $scan_done     = true;
            $scan_paused   = false;
        } else {
            return [
                'phase'                => 'idle',
                'scan_percent'         => 0.0,
                'scan_complete'        => false,
                'conversion_percent'   => 0.0,
                'overall_percent'      => 0.0,
                'media_converted'      => 0,
                'media_attachments'    => $library_total,
                'upload_image_files'   => $upload_files,
                'scan_checked'         => 0,
                'scan_total'           => max( 1, $library_total ),
                'paths_checked'        => 0,
                'paths_skipped'        => 0,
                'paths_needing_queue'  => 0,
                'jobs_enqueued'        => 0,
                'jobs_skipped_scan'    => 0,
                'cache_variants'       => $cache_variants,
                'queue_jobs_total'     => (int) ( (int) ( $queue_stats['pending'] ?? 0 ) + (int) ( $queue_stats['processing'] ?? 0 ) + (int) ( $queue_stats['done'] ?? 0 ) ),
                'queue_jobs_done'      => (int) ( $queue_stats['done'] ?? 0 ),
                'queue_jobs_failed'    => (int) ( $queue_stats['failed'] ?? 0 ),
                'remaining_estimate'   => 0,
                'queue_pending'        => (int) ( $queue_stats['pending'] ?? 0 ),
                'queue_processing'     => (int) ( $queue_stats['processing'] ?? 0 ),
                'eta_label'            => '',
                'headline'             => '',
            ];
        }

        $has_active_queue = ( (int) ( $queue_stats['pending'] ?? 0 ) + (int) ( $queue_stats['processing'] ?? 0 ) ) > 0;
        if ( ! is_array( $state ) && ! $has_active_queue ) {
            return [
                'phase'                => 'idle',
                'scan_percent'         => 0.0,
                'scan_complete'        => false,
                'conversion_percent'   => 0.0,
                'overall_percent'      => 0.0,
                'media_converted'      => 0,
                'media_attachments'    => $library_total,
                'upload_image_files'   => $upload_files,
                'scan_checked'         => 0,
                'scan_total'           => max( 1, $library_total ),
                'paths_checked'        => 0,
                'paths_skipped'        => 0,
                'paths_needing_queue'  => 0,
                'jobs_enqueued'        => 0,
                'jobs_skipped_scan'    => 0,
                'cache_variants'       => $cache_variants,
                'queue_jobs_total'     => 0,
                'queue_jobs_done'      => 0,
                'queue_jobs_failed'    => 0,
                'remaining_estimate'   => 0,
                'queue_pending'        => 0,
                'queue_processing'     => 0,
                'elapsed_label'        => '',
                'eta_label'            => '',
                'headline'             => '',
            ];
        }

        if ( $library_total > 0 && $paths_checked > $library_total * self::MAX_PATHS_PER_ATTACHMENT ) {
            $paths_checked = 0;
            $paths_queue   = 0;
            $paths_skip    = 0;
        }

        $pending         = (int) ( $queue_stats['pending'] ?? 0 );
        $processing      = (int) ( $queue_stats['processing'] ?? 0 );
        $queue_failed    = max( 0, (int) ( $queue_stats['failed'] ?? 0 ) );
        $queue_done      = max( 0, (int) ( $queue_stats['done'] ?? 0 ) );
        $queue_total     = max( 0, $pending + $processing + $queue_done );
        $active          = $pending + $processing;
        $jobs_added      = is_array( $summary ) ? (int) ( $summary['jobs_added'] ?? 0 ) : 0;
        $queue_job_count = $queue_total > 0 ? $queue_total : max( $jobs_added, $paths_queue );

        $conversion_target = max( 1, $queue_job_count );
        $conversion_pct    = $queue_total > 0
            ? min( 99.9, ( $queue_done / $conversion_target ) * 100.0 )
            : ( $scan_done && $cache_variants > 0 ? min( 99.9, ( $cache_variants / max( 1, $paths_queue ) ) * 100.0 ) : 0.0 );

        $remaining     = max( 0, $pending + $processing );
        $jobs_per_hour = (int) get_option( 'dcawio_queue_throughput', 0 );
        $queue_eta_sec = self::queue_eta_seconds( $remaining, $jobs_per_hour );
        $started_at    = is_array( $state )
            ? (int) ( $state['started_at'] ?? 0 )
            : (int) ( is_array( $summary ) ? ( $summary['started_at'] ?? 0 ) : 0 );
        $elapsed_sec   = self::elapsed_seconds( $started_at );
        $scan_eta_sec  = self::scan_eta_seconds( $scan_done, $scan_pct, $elapsed_sec );
        $total_eta_sec = $scan_eta_sec + $queue_eta_sec;
        $eta_label     = self::format_eta_label( $remaining, $jobs_per_hour, $total_eta_sec );
        $elapsed_label = self::format_elapsed_label( $elapsed_sec );
        $media_total   = max( 1, $library_total );
        $media_converted = self::estimate_media_converted( $scan_done, $scan_pct, $queue_done, $queue_job_count, $media_total );
        $overall_pct     = min( 100.0, ( $media_converted / $media_total ) * 100.0 );

        if ( $scan_paused && ! $scan_done ) {
            $phase    = 'scan_paused';
            $headline = __( 'Step 1: Checking media library items (paused — queue full). Step 2 converts queued jobs in the background.', 'digital-creatings-avif-webp-image-optimizer' );
        } elseif ( ! $scan_done ) {
            $phase    = 'scanning';
            $headline = __( 'Step 1: Walking the WordPress media library (not every file in wp-content/uploads).', 'digital-creatings-avif-webp-image-optimizer' );
        } elseif ( $active > 0 || $remaining > 0 ) {
            $phase    = 'converting';
            $headline = __( 'Step 1 complete. Step 2: Converting queued AVIF/WebP jobs (progress uses the real queue, not upload folder file count).', 'digital-creatings-avif-webp-image-optimizer' );
        } else {
            $phase    = 'complete';
            $headline = __( 'Scan and queue work finished. Cached variants are ready to serve.', 'digital-creatings-avif-webp-image-optimizer' );
        }

        return [
            'phase'               => $phase,
            'scan_percent'        => round( $scan_pct, 1 ),
            'scan_complete'       => $scan_done,
            'overall_percent'     => round( $overall_pct, 1 ),
            'media_converted'     => $media_converted,
            'scan_checked'        => max( 0, (int) round( ( $scan_pct / 100.0 ) * max( 1, $library_total ) ) ),
            'scan_total'          => max( 1, $library_total ),
            'media_attachments'   => $library_total,
            'upload_image_files'  => $upload_files,
            'paths_checked'       => $paths_checked,
            'paths_skipped'       => $paths_skip,
            'paths_needing_queue' => $paths_queue,
            'conversion_percent'  => round( $conversion_pct, 1 ),
            'jobs_enqueued'       => $queue_job_count,
            'jobs_skipped_scan'   => $paths_skip,
            'cache_variants'      => $cache_variants,
            'queue_jobs_total'    => $queue_total,
            'queue_jobs_done'     => $queue_done,
            'queue_jobs_failed'   => $queue_failed,
            'remaining_estimate'  => $remaining,
            'queue_pending'       => $pending,
            'queue_processing'    => $processing,
            'elapsed_label'       => $elapsed_label,
            'eta_label'           => $eta_label,
            'headline'            => $headline,
        ];
    }

    private static function estimate_media_converted( bool $scan_done, float $scan_pct, int $queue_done, int $queue_total, int $media_total ): int {
        $media_total = max( 1, $media_total );
        $scan_ratio  = min( 1.0, max( 0.0, $scan_pct / 100.0 ) );
        if ( ! $scan_done ) {
            return (int) round( $media_total * $scan_ratio * 0.9 );
        }

        if ( $queue_total < 1 ) {
            return $media_total;
        }

        $queue_ratio = min( 1.0, max( 0.0, $queue_done / max( 1, $queue_total ) ) );

        return (int) round( $media_total * $queue_ratio );
    }

    private static function format_eta_label( int $remaining_jobs, int $jobs_per_hour, int $total_eta_seconds = 0 ): string {
        if ( $remaining_jobs < 1 && $total_eta_seconds < 1 ) {
            return '';
        }

        if ( $total_eta_seconds > 0 ) {
            return sprintf(
                /* translators: %s: ETA text */
                __( 'ETA: %s', 'digital-creatings-avif-webp-image-optimizer' ),
                self::format_duration_compact( $total_eta_seconds )
            );
        }

        if ( $jobs_per_hour < 1 ) {
            $jobs_per_hour = 1200;
        }

        $hours = $remaining_jobs / $jobs_per_hour;

        if ( $hours < 1 ) {
            return sprintf(
                /* translators: %d: minutes */
                __( 'Rough ETA: ~%d minutes at current speed', 'digital-creatings-avif-webp-image-optimizer' ),
                max( 1, (int) round( $hours * 60 ) )
            );
        }

        if ( $hours < 48 ) {
            return sprintf(
                /* translators: %s: hours with one decimal */
                __( 'Rough ETA: ~%s hours at current speed (varies with server load)', 'digital-creatings-avif-webp-image-optimizer' ),
                number_format_i18n( $hours, 1 )
            );
        }

        return sprintf(
            /* translators: %s: days with one decimal */
            __( 'Rough ETA: ~%s days at current speed (large library — keep cron enabled)', 'digital-creatings-avif-webp-image-optimizer' ),
            number_format_i18n( $hours / 24, 1 )
        );
    }

    private static function queue_eta_seconds( int $remaining_jobs, int $jobs_per_hour ): int {
        if ( $remaining_jobs < 1 ) {
            return 0;
        }
        if ( $jobs_per_hour < 1 ) {
            $jobs_per_hour = 1200;
        }

        return (int) max( 60, round( ( $remaining_jobs / $jobs_per_hour ) * HOUR_IN_SECONDS ) );
    }

    private static function elapsed_seconds( int $started_at ): int {
        if ( $started_at < 1 ) {
            return 0;
        }

        return max( 0, time() - $started_at );
    }

    private static function scan_eta_seconds( bool $scan_done, float $scan_percent, int $elapsed_seconds ): int {
        if ( $scan_done || $scan_percent <= 0.0 || $elapsed_seconds < 1 ) {
            return 0;
        }

        $ratio = min( 99.0, max( 1.0, $scan_percent ) ) / 100.0;
        $total = $elapsed_seconds / $ratio;

        return (int) max( 30, round( $total - $elapsed_seconds ) );
    }

    private static function format_elapsed_label( int $elapsed_seconds ): string {
        if ( $elapsed_seconds < 1 ) {
            return '';
        }

        return sprintf(
            /* translators: %s: elapsed duration */
            __( 'Elapsed: %s', 'digital-creatings-avif-webp-image-optimizer' ),
            self::format_duration_compact( $elapsed_seconds )
        );
    }

    private static function format_duration_compact( int $seconds ): string {
        $seconds = max( 0, $seconds );

        if ( $seconds < MINUTE_IN_SECONDS ) {
            return sprintf(
                /* translators: %d: seconds */
                __( '%d sec', 'digital-creatings-avif-webp-image-optimizer' ),
                $seconds
            );
        }

        $minutes = (int) floor( $seconds / MINUTE_IN_SECONDS );
        $hours   = (int) floor( $minutes / 60 );
        $minutes = $minutes % 60;

        if ( $hours < 1 ) {
            return sprintf(
                /* translators: 1: minutes, 2: seconds */
                __( '%1$d min %2$d sec', 'digital-creatings-avif-webp-image-optimizer' ),
                $minutes,
                $seconds % MINUTE_IN_SECONDS
            );
        }

        return sprintf(
            /* translators: 1: hours, 2: minutes */
            __( '%1$d hr %2$d min', 'digital-creatings-avif-webp-image-optimizer' ),
            $hours,
            $minutes
        );
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function process_library_batch( array $state, float $deadline ): array {
        $ids    = $state['attachment_ids'] ?? [];
        $offset = (int) ( $state['library_offset'] ?? 0 );
        $total  = (int) ( $state['library_total'] ?? count( $ids ) );

        while ( $offset < $total && microtime( true ) < $deadline ) {
            if ( self::is_cancelled() ) {
                $state['stopped_pending'] = true;
                break;
            }

            $batch_ids = array_slice( $ids, $offset, self::BATCH_ATTACHMENTS );
            if ( [] === $batch_ids ) {
                break;
            }

            update_meta_cache( 'post', $batch_ids );

            $entries               = [];
            $processed_attachments = 0;

            foreach ( $batch_ids as $attachment_id ) {
                if ( ! empty( $state['stopped_pending'] ) ) {
                    break 2;
                }

                $processed_attachments++;

                foreach ( $this->paths_for_attachment( (int) $attachment_id ) as $path ) {
                    $state['scanned']++;
                    if ( $this->collect_entries_for_path( $path, $entries ) ) {
                        $state['queued']++;
                    } else {
                        $state['skipped']++;
                    }
                }
            }

            if ( [] !== $entries ) {
                if ( self::is_cancelled() ) {
                    $state['stopped_pending'] = true;
                    break;
                }

                $bulk = $this->queue->enqueue_bulk( $entries );
                $state['jobs_added'] = (int) ( $state['jobs_added'] ?? 0 ) + (int) ( $bulk['added'] ?? 0 );
                $entries             = [];
                if ( ! empty( $bulk['stopped_pending'] ) ) {
                    $state['stopped_pending'] = true;
                    break;
                }
            }

            $offset += $processed_attachments;
        }

        $state['library_offset'] = $offset;

        if ( $offset >= $total && empty( $state['stopped_pending'] ) ) {
            if ( $total > 0 ) {
                $state['done'] = true;
            } else {
                $state['phase'] = 'filesystem';
            }
        }

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function process_filesystem_batch( array $state, float $deadline ): array {
        $processed = 0;
        $entries   = [];

        while (
            $processed < self::BATCH_FS_FILES
            && microtime( true ) < $deadline
            && ( ! empty( $state['fs_cursor'] ) || ! empty( $state['stack'] ) )
        ) {
            if ( self::is_cancelled() ) {
                $state['stopped_pending'] = true;
                break;
            }

            if ( empty( $state['fs_cursor'] ) ) {
                $dir = array_pop( $state['stack'] );
                if ( ! is_string( $dir ) || ! is_dir( $dir ) || ! is_readable( $dir ) ) {
                    continue;
                }

                $entries_list = @scandir( $dir );
                if ( ! is_array( $entries_list ) ) {
                    continue;
                }

                $state['fs_cursor'] = [
                    'dir'     => $dir,
                    'entries' => $entries_list,
                    'index'   => 0,
                ];
            }

            $cursor = &$state['fs_cursor'];
            $dir    = (string) $cursor['dir'];
            $index  = (int) $cursor['index'];

            for ( $i = $index, $count = count( $cursor['entries'] ); $i < $count; $i++ ) {
                $entry = $cursor['entries'][ $i ];
                $cursor['index'] = $i + 1;

                if ( $entry === '.' || $entry === '..' || str_starts_with( $entry, '.' ) ) {
                    continue;
                }

                $path = wp_normalize_path( $dir . '/' . $entry );

                if ( is_dir( $path ) ) {
                    if ( Dcawio_Gravatar::is_gravatar_cache_path( $path ) ) {
                        continue;
                    }
                    $state['stack'][] = $path;
                    continue;
                }

                if ( Dcawio_Gravatar::is_gravatar_cache_path( $path ) ) {
                    continue;
                }

                if ( ! is_file( $path ) || ! $this->is_supported_image( $path ) ) {
                    continue;
                }

                $state['scanned']++;
                $processed++;

                if ( $this->collect_entries_for_path( $path, $entries ) ) {
                    $state['queued']++;
                } else {
                    $state['skipped']++;
                }

                if ( $processed >= self::BATCH_FS_FILES || microtime( true ) >= $deadline ) {
                    break;
                }
            }

            if ( $cursor['index'] >= count( $cursor['entries'] ) ) {
                $state['fs_cursor'] = null;
            }
        }

        if ( [] !== $entries ) {
            if ( ! self::is_cancelled() ) {
                $bulk = $this->queue->enqueue_bulk( $entries );
                $state['jobs_added'] = (int) ( $state['jobs_added'] ?? 0 ) + (int) ( $bulk['added'] ?? 0 );
                if ( ! empty( $bulk['stopped_pending'] ) ) {
                    $state['stopped_pending'] = true;
                }
            }
        }

        return $state;
    }

    public static function cancel_scan(): void {
        set_transient( self::SCAN_CANCELLED_KEY, 1, HOUR_IN_SECONDS );
        set_transient( self::DISCOVERY_PAUSE_KEY, 1, 15 * MINUTE_IN_SECONDS );
        delete_transient( self::STATE_KEY );
    }

    /**
     * Allow page-view enqueues again after Clear Pending (cancel flag must not block saves).
     */
    public static function resume_after_clear(): void {
        delete_transient( self::SCAN_CANCELLED_KEY );
        delete_transient( self::DISCOVERY_PAUSE_KEY );
    }

    public static function is_cancelled(): bool {
        return (bool) get_transient( self::SCAN_CANCELLED_KEY )
            || (bool) get_transient( self::DISCOVERY_PAUSE_KEY );
    }

    /**
     * @param list<array{src_url: string, format: string, is_mobile: bool}> $entries
     */
    private function collect_entries_for_path( string $path, array &$entries ): bool {
        if ( Dcawio_Gravatar::is_gravatar_cache_path( $path ) || str_contains( basename( $path ), '-source.' ) ) {
            return false;
        }

        $url = $this->converter->path_to_url_fast( $path, $this->upload_basedir, $this->upload_baseurl );
        if ( ! $url || $this->settings->is_excluded( $url ) ) {
            return false;
        }

        $mtime   = (int) @filemtime( $path );
        $missing = $this->converter->missing_variants_for_path( $path, $mtime );

        if ( [] === $missing ) {
            return false;
        }

        foreach ( $missing as $variant ) {
            $entries[] = [
                'src_url'   => $url,
                'format'    => $variant['format'],
                'is_mobile' => $variant['is_mobile'],
            ];
        }

        return true;
    }

    /**
     * @return list<int>
     */
    private function load_attachment_ids(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Media library ID list for bulk scan bootstrap.
        $ids = $wpdb->get_col(
            "SELECT ID
            FROM {$wpdb->posts}
            WHERE post_type = 'attachment'
            AND post_status IN ('inherit', 'private')
            AND post_mime_type LIKE 'image/%'
            ORDER BY ID ASC"
        );

        return array_map( 'intval', $ids ?: [] );
    }

    /**
     * @return list<string>
     */
    private function paths_for_attachment( int $attachment_id ): array {
        $file = get_attached_file( $attachment_id );
        if ( ! is_string( $file ) || $file === '' ) {
            return [];
        }

        $file = wp_normalize_path( $file );
        $paths = is_file( $file ) ? [ $file ] : [];

        $meta = wp_get_attachment_metadata( $attachment_id );
        if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
            return $paths;
        }

        $dir = wp_normalize_path( dirname( $file ) );

        foreach ( $meta['sizes'] as $size ) {
            if ( empty( $size['file'] ) || ! is_string( $size['file'] ) ) {
                continue;
            }

            $size_path = wp_normalize_path( $dir . '/' . $size['file'] );
            if ( is_file( $size_path ) ) {
                $paths[] = $size_path;
            }
        }

        $paths = array_values( array_unique( $paths ) );

        if ( count( $paths ) > self::MAX_PATHS_PER_ATTACHMENT ) {
            $paths = array_slice( $paths, 0, self::MAX_PATHS_PER_ATTACHMENT );
        }

        return $paths;
    }

    private function is_supported_image( string $path ): bool {
        $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

        return in_array( $ext, self::IMAGE_EXTENSIONS, true );
    }

    /**
     * Total image file paths to check for this site scan (library paths or upload folder files).
     *
     * @param list<int> $attachment_ids
     */
    private function compute_scan_total( array $attachment_ids ): int {
        if ( [] !== $attachment_ids ) {
            return max( 1, count( $attachment_ids ) );
        }

        return max( 1, $this->count_upload_image_files() );
    }

    private function count_upload_image_files(): int {
        $cached = get_transient( self::FS_COUNT_CACHE_KEY );
        if ( is_numeric( $cached ) ) {
            return max( 1, (int) $cached );
        }

        $count = $this->walk_count_upload_images( $this->upload_basedir );
        set_transient( self::FS_COUNT_CACHE_KEY, $count, DAY_IN_SECONDS );

        return max( 1, $count );
    }

    private function walk_count_upload_images( string $dir ): int {
        if ( $dir === '' || ! is_dir( $dir ) || ! is_readable( $dir ) ) {
            return 0;
        }

        $count = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }

                $path = wp_normalize_path( $file->getPathname() );

                if ( Dcawio_Gravatar::is_gravatar_cache_path( $path ) || str_contains( $path, '/dcaw-cache/' ) || str_contains( $path, '/sio-cache/' ) ) {
                    continue;
                }

                if ( $this->is_supported_image( $path ) ) {
                    $count++;
                }
            }
        } catch ( Exception $e ) {
            return max( 0, $count );
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public function sync_scan_total( array $state ): array {
        $library_total = max( 0, (int) ( $state['library_total'] ?? 0 ) );

        if ( 'library' === ( $state['phase'] ?? '' ) && $library_total > 0 ) {
            $state['scan_total'] = $library_total;
        } elseif ( (int) ( $state['scan_total'] ?? 0 ) < 1 ) {
            $state['scan_total'] = max( 1, (int) ( $state['scanned'] ?? 0 ) );
        }

        return $state;
    }

    /**
     * Scan progress (0–100): media library items processed, not raw upload folder file count.
     *
     * @param array<string, mixed> $state
     */
    public function scan_progress_percent( array $state ): float {
        if ( ! empty( $state['done'] ) ) {
            return 100.0;
        }

        $state = $this->sync_scan_total( $state );

        if ( 'library' === ( $state['phase'] ?? '' ) ) {
            $total  = max( 1, (int) ( $state['library_total'] ?? 0 ) );
            $offset = (int) ( $state['library_offset'] ?? 0 );

            return min( 99.9, ( $offset / $total ) * 100.0 );
        }

        $scanned = (int) ( $state['scanned'] ?? 0 );
        $total   = max( 1, (int) ( $state['scan_total'] ?? 1 ) );

        return min( 99.9, ( $scanned / $total ) * 100.0 );
    }

    private function payload( array $state ): array {
        $done            = ! empty( $state['done'] );
        $paused_at_limit = ! $done && ! empty( $state['stopped_pending'] );
        $limit           = Dcawio_Queue::max_pending();
        $pending         = $this->queue->count_pending();
        $resume_below    = $limit > 0 ? max( 0, $limit - Dcawio_Queue::bulk_resume_headroom() ) : 0;
        $can_auto_resume = $paused_at_limit && $this->queue->can_resume_bulk_scan();
        $state           = $this->sync_scan_total( $state );
        $progress        = $this->scan_progress_percent( $state );
        $scanned         = (int) ( $state['scanned'] ?? 0 );
        $library_offset  = (int) ( $state['library_offset'] ?? 0 );
        $library_total   = max( 1, (int) ( $state['library_total'] ?? 0 ) );
        $scan_total      = 'library' === ( $state['phase'] ?? '' ) ? $library_total : max( 1, (int) ( $state['scan_total'] ?? 1 ) );
        $progress_current = 'library' === ( $state['phase'] ?? '' ) ? min( $library_offset, $library_total ) : $scanned;
        $jobs_added      = (int) ( $state['jobs_added'] ?? 0 );

        if ( $paused_at_limit ) {
            if ( $can_auto_resume ) {
                $message = sprintf(
                    /* translators: 1: items checked, 2: total items, 3: pending, 4: limit */
                    __( 'Queue full (%4$d cap). Media scan paused at %1$s / %2$s items · %3$d pending. Resuming automatically…', 'digital-creatings-avif-webp-image-optimizer' ),
                    number_format_i18n( $progress_current ),
                    number_format_i18n( $scan_total ),
                    $pending,
                    $limit
                );
            } else {
                $message = sprintf(
                    /* translators: 1: items checked, 2: total, 3: pending, 4: resume below, 5: limit */
                    __( 'Queue at capacity (%5$d). Media scan paused at %1$s / %2$s items · %3$d pending. Continues when pending < %4$s.', 'digital-creatings-avif-webp-image-optimizer' ),
                    number_format_i18n( $progress_current ),
                    number_format_i18n( $scan_total ),
                    $pending,
                    number_format_i18n( $resume_below ),
                    $limit
                );
            }
        } elseif ( $done ) {
            if ( $library_total < 1 && $scanned < 1 ) {
                $message = __( 'Scan complete. No image files were found in uploads.', 'digital-creatings-avif-webp-image-optimizer' );
            } elseif ( $jobs_added < 1 && (int) ( $state['queued'] ?? 0 ) < 1 ) {
                $message = sprintf(
                    /* translators: 1: skipped paths, 2: library items */
                    __( 'Scan complete. All %2$d media item(s) checked; %1$d file path(s) already optimised. No new queue jobs.', 'digital-creatings-avif-webp-image-optimizer' ),
                    (int) $state['skipped'],
                    $library_total
                );
            } else {
                $message = sprintf(
                    /* translators: 1: queue jobs added, 2: skipped paths, 3: library items */
                    __( 'Scan complete. %1$d queue job(s) added from %3$d media item(s); %2$d file path(s) skipped (already optimised).', 'digital-creatings-avif-webp-image-optimizer' ),
                    max( $jobs_added, (int) ( $state['queued'] ?? 0 ) ),
                    (int) $state['skipped'],
                    $library_total
                );
            }
        } else {
            $phase_label = 'library' === ( $state['phase'] ?? '' ) && $library_total > 0
                ? sprintf(
                    /* translators: 1: current offset, 2: total attachments */
                    __( 'Media library %1$d/%2$d ·', 'digital-creatings-avif-webp-image-optimizer' ),
                    min( $library_offset, $library_total ),
                    $library_total
                )
                : __( 'Upload folders ·', 'digital-creatings-avif-webp-image-optimizer' );

            $message = sprintf(
                /* translators: 1: percent, 2: items checked, 3: total items, 4: phase label, 5: paths queued, 6: paths skipped */
                __( 'Scanning… %1$s%% (%2$s / %3$s media items). %4$s %5$d paths queued · %6$d skipped.', 'digital-creatings-avif-webp-image-optimizer' ),
                number_format_i18n( $progress, 1 ),
                number_format_i18n( $progress_current ),
                number_format_i18n( $scan_total ),
                $phase_label,
                (int) $state['queued'],
                (int) $state['skipped']
            );
        }

        $queue_stats  = $this->queue->stats();
        $cache_count  = (int) ( ( new Dcawio_Converter( Dcawio_Settings::instance() ) )->cache_live_snapshot( 1, false )['count'] ?? 0 );
        $scan_context = [
            'done'              => $done,
            'paused_at_limit'   => $paused_at_limit,
            'progress_percent'  => round( $progress, 1 ),
            'library_total'     => $library_total,
            'scan_total'        => $scan_total,
            'scanned'           => $scanned,
            'queued'            => (int) ( $state['queued'] ?? 0 ),
            'skipped'           => (int) ( $state['skipped'] ?? 0 ),
            'jobs_added'        => $jobs_added,
        ];

        $payload = [
            'done'              => $done,
            'in_progress'       => ! $done,
            'paused_at_limit'   => $paused_at_limit,
            'can_auto_resume'   => $can_auto_resume,
            'has_resumable'     => self::has_resumable_state() || $paused_at_limit,
            'progress_percent'  => round( $progress, 1 ),
            'scan_total'        => $scan_total,
            'progress_current'  => $progress_current,
            'library_total'     => $library_total,
            'pending_count'     => $pending,
            'max_pending'       => $limit,
            'resume_below'      => $resume_below,
            'phase'             => (string) ( $state['phase'] ?? '' ),
            'library_offset'    => (int) ( $state['library_offset'] ?? 0 ),
            'library_total'     => (int) ( $state['library_total'] ?? 0 ),
            'queued'            => (int) ( $state['queued'] ?? 0 ),
            'skipped'           => (int) ( $state['skipped'] ?? 0 ),
            'scanned'           => (int) ( $state['scanned'] ?? 0 ),
            'folders_remaining' => count( $state['stack'] ?? [] ),
            'stopped_pending'   => ! empty( $state['stopped_pending'] ),
            'message'           => $message,
            'pipeline'          => self::build_pipeline( $queue_stats, $cache_count, $scan_context ),
        ];

        if ( empty( $payload['pipeline']['headline'] ) ) {
            $payload['pipeline']['headline'] = $message;
        }

        return $payload;
    }
}
