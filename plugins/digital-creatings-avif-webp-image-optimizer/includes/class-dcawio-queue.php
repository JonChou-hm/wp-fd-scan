<?php
defined( 'ABSPATH' ) || exit;

/**
 * Persistent queue for deferred image conversions.
 */
class Dcawio_Queue {

    private const OPTION_KEY       = 'dcawio_image_queue';
    public const CLEAR_LOCK_KEY    = 'dcawio_queue_clear_lock';
    /** Max pending jobs; prevents oversized queue DB writes and admin hangs. */
    private const MAX_PENDING      = 5000;
    private const MAX_DONE_STORE   = 100;
    private const MAX_FAILED_STORE = 100;
    private const MAX_ATTEMPTS     = 3;

    private static ?Dcawio_Queue $instance = null;

    /** @var array{jobs: array<string, array<string, mixed>>}|null */
    private ?array $data = null;

    private bool $dirty = false;

    private static bool $shutdown_flush_registered = false;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function max_pending(): int {
        $limit = (int) apply_filters( 'dcawio_max_pending', self::MAX_PENDING );

        return max( 0, $limit );
    }

    /**
     * Whether the pending queue has reached its capacity limit.
     */
    public function is_pending_full(): bool {
        $limit = self::max_pending();
        if ( $limit < 1 ) {
            return false;
        }

        $this->load();

        return $this->count_by_status( 'pending' ) >= $limit;
    }

    public function count_pending(): int {
        $this->load();

        return $this->count_by_status( 'pending' );
    }

    /**
     * Pending slots available before bulk scan should pause again.
     */
    public static function bulk_resume_headroom(): int {
        $limit = self::max_pending();
        if ( $limit < 1 ) {
            return PHP_INT_MAX;
        }

        $headroom = (int) apply_filters( 'dcawio_bulk_resume_headroom', max( 250, (int) floor( $limit * 0.12 ) ) );

        return max( 50, min( $limit - 1, $headroom ) );
    }

    /**
     * Pending count low enough to resume a bulk scan after hitting the cap.
     */
    public function can_resume_bulk_scan(): bool {
        $limit = self::max_pending();
        if ( $limit < 1 ) {
            return true;
        }

        return $this->count_pending() <= max( 0, $limit - self::bulk_resume_headroom() );
    }

    public static function lock_writes(): void {
        set_transient( self::CLEAR_LOCK_KEY, time(), 5 * MINUTE_IN_SECONDS );
    }

    public static function unlock_writes(): void {
        delete_transient( self::CLEAR_LOCK_KEY );
    }

    public static function writes_locked(): bool {
        return (bool) get_transient( self::CLEAR_LOCK_KEY );
    }

    public function abort_deferred_writes(): void {
        $this->dirty = false;
        remove_action( 'shutdown', [ $this, 'flush_deferred' ], 5 );
    }

    public function reset_memory(): void {
        $this->data  = null;
        $this->dirty = false;
    }

    /**
     * Queue all variants needed for a responsive image URL.
     */
    public function enqueue_responsive( string $src_url, Dcawio_Settings $settings ): void {
        if ( $settings->is_excluded( $src_url ) ) {
            return;
        }

        foreach ( $settings->get_formats() as $format ) {
            if ( $format === 'original' ) {
                continue;
            }
            $this->enqueue( $src_url, $format, false );
            $this->enqueue( $src_url, $format, true );
        }
    }

  /**
   * Add a single conversion job (deduplicated).
   */
    public function enqueue( string $src_url, string $format, bool $is_mobile ): bool {
        $this->load();

        return $this->enqueue_loaded( $src_url, $format, $is_mobile, true, null, true );
    }

    /**
     * Queue many jobs with a single database write.
     *
     * @param list<array{src_url: string, format: string, is_mobile: bool}> $entries
     * @return array{added: int, skipped: int, stopped_pending: bool}
     */
    public function enqueue_bulk( array $entries ): array {
        if ( class_exists( 'Dcawio_Media_Scanner', false ) && Dcawio_Media_Scanner::is_cancelled() ) {
            return [
                'added'           => 0,
                'skipped'         => count( $entries ),
                'stopped_pending' => true,
                'cancelled'       => true,
            ];
        }

        $this->load();

        $added           = 0;
        $skipped         = 0;
        $pending         = $this->count_by_status( 'pending' );
        $stopped_pending = false;
        $now             = time();
        $dirty           = false;

        foreach ( $entries as $entry ) {
            if ( class_exists( 'Dcawio_Media_Scanner', false ) && Dcawio_Media_Scanner::is_cancelled() ) {
                $stopped_pending = true;
                break;
            }

            if ( self::writes_locked() ) {
                $stopped_pending = true;
                break;
            }

            if ( self::max_pending() > 0 && $pending >= self::max_pending() ) {
                $stopped_pending = true;
                break;
            }

            $src_url   = (string) ( $entry['src_url'] ?? '' );
            $format    = (string) ( $entry['format'] ?? '' );
            $is_mobile = (bool) ( $entry['is_mobile'] ?? false );

            if ( $src_url === '' || $format === '' ) {
                $skipped++;
                continue;
            }

            if ( $this->enqueue_loaded( $src_url, $format, $is_mobile, false, $pending, false ) ) {
                $added++;
                $pending++;
                $dirty = true;
            } else {
                $skipped++;
            }
        }

        if ( $dirty ) {
            if ( ! self::writes_locked() && ! ( class_exists( 'Dcawio_Media_Scanner', false ) && Dcawio_Media_Scanner::is_cancelled() ) ) {
                $this->save();
                Dcawio_Queue_Runner::maybe_schedule();
            } else {
                $this->dirty = false;
            }
        }

        return [
            'added'           => $added,
            'skipped'         => $skipped,
            'stopped_pending' => $stopped_pending,
        ];
    }

    private function enqueue_loaded( string $src_url, string $format, bool $is_mobile, bool $persist, ?int $pending_count, bool $defer_persist ): bool {
        $src_url = $this->canonical_src_url( $src_url );

        if ( Dcawio_Converter::is_gravatar_source_url( $src_url ) ) {
            $converter = new Dcawio_Converter( Dcawio_Settings::instance() );
            if ( $converter->gravatar_variant_cache_ready( $src_url, $format, $is_mobile ) ) {
                return false;
            }
        }

        $id = $this->job_id( $src_url, $format, $is_mobile );

        if ( isset( $this->data['jobs'][ $id ] ) ) {
            $job = $this->data['jobs'][ $id ];
            if ( in_array( $job['status'], [ 'pending', 'processing' ], true ) ) {
                return false;
            }
            if ( 'failed' === $job['status'] && (int) $job['attempts'] >= self::MAX_ATTEMPTS ) {
                return false;
            }
        } else {
            $pending = null !== $pending_count ? $pending_count : $this->count_by_status( 'pending' );
            if ( self::max_pending() > 0 && $pending >= self::max_pending() ) {
                return false;
            }
        }

        $now = time();

        $this->data['jobs'][ $id ] = [
            'id'        => $id,
            'src_url'   => $src_url,
            'format'    => $format,
            'is_mobile' => $is_mobile,
            'status'    => 'pending',
            'attempts'  => isset( $this->data['jobs'][ $id ] ) ? (int) $this->data['jobs'][ $id ]['attempts'] : 0,
            'added'     => $this->data['jobs'][ $id ]['added'] ?? $now,
            'updated'   => $now,
            'error'     => '',
        ];

        if ( $persist ) {
            if ( $defer_persist ) {
                $this->dirty = true;
                $this->register_shutdown_flush();
            } else {
                $this->save();
            }
            Dcawio_Queue_Runner::maybe_schedule();
        }

        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function claim_batch( int $limit ): array {
        $this->load();
        $batch   = [];
        $claimed = 0;

        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( 'pending' !== $job['status'] ) {
                continue;
            }
            if ( (int) $job['attempts'] >= self::MAX_ATTEMPTS ) {
                continue;
            }

            $this->data['jobs'][ $id ]['status']   = 'processing';
            $this->data['jobs'][ $id ]['attempts'] = (int) ( $job['attempts'] ?? 0 ) + 1;
            $this->data['jobs'][ $id ]['updated']  = time();
            $batch[]                               = $this->data['jobs'][ $id ];
            $claimed++;

            if ( $claimed >= $limit ) {
                break;
            }
        }

        if ( $claimed > 0 ) {
            $this->save();
        }

        return $batch;
    }

    public function mark_done( string $id ): void {
        $this->update_status( $id, 'done', '' );
    }

    public function requeue( string $id ): void {
        $this->load();
        if ( ! isset( $this->data['jobs'][ $id ] ) ) {
            return;
        }

        $this->data['jobs'][ $id ]['status']  = 'pending';
        $this->data['jobs'][ $id ]['updated'] = time();
        $this->save();
    }

    public function mark_failed( string $id, string $error ): void {
        $this->load();
        if ( ! isset( $this->data['jobs'][ $id ] ) ) {
            return;
        }

        $attempts = (int) $this->data['jobs'][ $id ]['attempts'];
        $status   = $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending';

        $this->data['jobs'][ $id ]['status'] = $status;
        $this->data['jobs'][ $id ]['error']    = $error;
        $this->data['jobs'][ $id ]['updated']  = time();
        $this->save();

        if ( 'failed' === $status ) {
            $this->prune_failed();
        }
    }

    /**
     * Reset stuck processing jobs (e.g. after timeout).
     */
    public function release_stale_processing( int $max_age_seconds = 90 ): void {
        $this->load();
        $cutoff = time() - $max_age_seconds;
        $dirty  = false;

        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( 'processing' === $job['status'] && (int) $job['updated'] < $cutoff ) {
                $this->data['jobs'][ $id ]['status']  = 'pending';
                $this->data['jobs'][ $id ]['updated'] = time();
                $dirty                                  = true;
            }
        }

        if ( $dirty ) {
            $this->save();
        }
    }

    /**
     * Release stuck jobs and mark complete when cache files already exist.
     */
    public function reconcile( Dcawio_Settings $settings, int $stale_seconds = 90, bool $force = false ): void {
        $this->release_stale_processing( $stale_seconds );

        $throttle_key = $force ? 'dcawio_queue_reconcile_force_ts' : 'dcawio_queue_reconcile_ts';
        $interval     = $force ? 30 : 60;
        $last         = (int) get_transient( $throttle_key );

        if ( $last > 0 && ( time() - $last ) < $interval ) {
            return;
        }

        set_transient( $throttle_key, time(), $interval * 2 );

        $this->load();

        $converter = new Dcawio_Converter( $settings );
        $converter->set_queue_mode( false );

        $dirty = false;

        foreach ( $this->data['jobs'] as $id => $job ) {
            $status = (string) ( $job['status'] ?? '' );
            if ( ! in_array( $status, [ 'pending', 'processing', 'failed' ], true ) ) {
                continue;
            }

            $src_url = (string) ( $job['src_url'] ?? '' );
            if ( ! $converter->source_file_exists( $src_url ) ) {
                unset( $this->data['jobs'][ $id ] );
                $dirty = true;
                continue;
            }

            if ( ! $converter->variant_cache_ready(
                $src_url,
                (string) ( $job['format'] ?? '' ),
                (bool) ( $job['is_mobile'] ?? false )
            ) ) {
                continue;
            }

            $this->data['jobs'][ $id ]['status']  = 'done';
            $this->data['jobs'][ $id ]['error']   = '';
            $this->data['jobs'][ $id ]['updated'] = time();
            $dirty                                  = true;
        }

        if ( $dirty ) {
            $this->save();
            $this->prune_done();
            $this->prune_failed();
        }
    }

    /**
     * Move permanently failed jobs back to pending (e.g. after fixing AVIF support).
     */
    public function retry_failed_jobs(): int {
        $this->load();
        $retried = 0;

        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( 'failed' !== ( $job['status'] ?? '' ) ) {
                continue;
            }

            $this->data['jobs'][ $id ]['status']   = 'pending';
            $this->data['jobs'][ $id ]['attempts'] = 0;
            $this->data['jobs'][ $id ]['error']    = '';
            $this->data['jobs'][ $id ]['updated']  = time();
            $retried++;
        }

        if ( $retried > 0 ) {
            $this->save();
            Dcawio_Queue_Runner::maybe_schedule();
        }

        return $retried;
    }

    /**
     * Return a claimed job to pending if it was never finished.
     */
    public function requeue_if_processing( string $id ): void {
        $this->load();
        if ( ! isset( $this->data['jobs'][ $id ] ) ) {
            return;
        }

        if ( 'processing' !== ( $this->data['jobs'][ $id ]['status'] ?? '' ) ) {
            return;
        }

        $this->data['jobs'][ $id ]['status']  = 'pending';
        $this->data['jobs'][ $id ]['updated'] = time();
        $this->save();
    }

    public function clear( ?string $status = null ): int {
        $this->load();
        $removed = 0;

        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( null !== $status && $job['status'] !== $status ) {
                continue;
            }
            unset( $this->data['jobs'][ $id ] );
            $removed++;
        }

        if ( $removed > 0 ) {
            $this->save();
        }

        return $removed;
    }

    /**
     * Remove pending/processing jobs and completed history so counts stay cleared.
     * Keeps failed jobs for review.
     */
    public function clear_pending_work(): int {
        self::lock_writes();
        $this->abort_deferred_writes();
        $this->reset_memory();
        $this->load();

        $removed = 0;

        foreach ( $this->data['jobs'] as $id => $job ) {
            $status = (string) ( $job['status'] ?? 'pending' );
            if ( ! in_array( $status, [ 'pending', 'processing', 'done' ], true ) ) {
                continue;
            }

            unset( $this->data['jobs'][ $id ] );
            $removed++;
        }

        $this->save( true );
        $this->abort_deferred_writes();
        $this->reset_memory();

        self::unlock_writes();

        if ( class_exists( 'Dcawio_Media_Scanner', false ) ) {
            Dcawio_Media_Scanner::resume_after_clear();
        }

        return $removed;
    }

    public function flush_all(): void {
        self::lock_writes();
        $this->abort_deferred_writes();
        delete_option( self::OPTION_KEY );
        wp_cache_delete( self::OPTION_KEY, 'options' );
        $this->data  = [ 'jobs' => [] ];
        $this->dirty = false;
        self::unlock_writes();
    }

    /**
     * @return array{pending: int, processing: int, failed: int, done: int, total: int, active: int}
     */
    public function stats(): array {
        $this->load();
        $stats = [
            'pending'    => 0,
            'processing' => 0,
            'failed'     => 0,
            'done'       => 0,
            'total'      => 0,
            'active'     => 0,
        ];

        foreach ( $this->data['jobs'] as $job ) {
            $status = $job['status'] ?? 'pending';
            if ( isset( $stats[ $status ] ) ) {
                $stats[ $status ]++;
            }
            $stats['total']++;
        }

        $stats['active'] = $stats['pending'] + $stats['processing'];

        return $stats;
    }

    /**
     * Recent jobs for admin table (newest first).
     *
     * @return list<array<string, mixed>>
     */
    public function recent_jobs( int $limit = 25 ): array {
        return $this->list_jobs( $limit, 'all' );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list_jobs( int $limit = 75, string $filter = 'active' ): array {
        $this->load();
        $jobs = array_values( $this->data['jobs'] );

        if ( 'active' === $filter ) {
            $jobs = array_filter(
                $jobs,
                static function ( array $job ): bool {
                    return in_array( $job['status'] ?? '', [ 'pending', 'processing' ], true );
                }
            );
        } elseif ( 'all' !== $filter ) {
            $jobs = array_filter(
                $jobs,
                static function ( array $job ) use ( $filter ): bool {
                    return ( $job['status'] ?? '' ) === $filter;
                }
            );
        }

        usort(
            $jobs,
            static function ( array $a, array $b ): int {
                return (int) ( $b['updated'] ?? 0 ) <=> (int) ( $a['updated'] ?? 0 );
            }
        );

        return array_slice( $jobs, 0, $limit );
    }

    public function count_jobs( ?string $filter = null ): int {
        $this->load();

        if ( null === $filter || 'all' === $filter ) {
            return count( $this->data['jobs'] );
        }

        if ( 'active' === $filter ) {
            $filter = null;
            $count  = 0;
            foreach ( $this->data['jobs'] as $job ) {
                if ( in_array( $job['status'] ?? '', [ 'pending', 'processing' ], true ) ) {
                    $count++;
                }
            }

            return $count;
        }

        $count = 0;
        foreach ( $this->data['jobs'] as $job ) {
            if ( ( $job['status'] ?? '' ) === $filter ) {
                $count++;
            }
        }

        return $count;
    }

    private function update_status( string $id, string $status, string $error ): void {
        $this->load();
        if ( ! isset( $this->data['jobs'][ $id ] ) ) {
            return;
        }

        $this->data['jobs'][ $id ]['status']  = $status;
        $this->data['jobs'][ $id ]['error']   = $error;
        $this->data['jobs'][ $id ]['updated'] = time();
        $this->save();
        $this->prune_done();
    }

    private function prune_done(): void {
        $done = [];
        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( 'done' === $job['status'] ) {
                $done[ $id ] = (int) ( $job['updated'] ?? 0 );
            }
        }

        if ( count( $done ) <= self::MAX_DONE_STORE ) {
            return;
        }

        arsort( $done );
        $keep = array_slice( array_keys( $done ), 0, self::MAX_DONE_STORE, true );

        foreach ( array_keys( $done ) as $id ) {
            if ( ! in_array( $id, $keep, true ) ) {
                unset( $this->data['jobs'][ $id ] );
            }
        }

        $this->save();
    }

    private function prune_failed(): void {
        $failed = [];
        foreach ( $this->data['jobs'] as $id => $job ) {
            if ( 'failed' === ( $job['status'] ?? '' ) ) {
                $failed[ $id ] = (int) ( $job['updated'] ?? 0 );
            }
        }

        if ( count( $failed ) <= self::MAX_FAILED_STORE ) {
            return;
        }

        arsort( $failed );
        $keep = array_slice( array_keys( $failed ), 0, self::MAX_FAILED_STORE, true );

        foreach ( array_keys( $failed ) as $id ) {
            if ( ! in_array( $id, $keep, true ) ) {
                unset( $this->data['jobs'][ $id ] );
            }
        }

        $this->save();
    }

    private function count_by_status( string $status ): int {
        $count = 0;
        foreach ( $this->data['jobs'] ?? [] as $job ) {
            if ( ( $job['status'] ?? '' ) === $status ) {
                $count++;
            }
        }
        return $count;
    }

    private function job_id( string $src_url, string $format, bool $is_mobile ): string {
        return md5( $src_url . '|' . $format . '|' . ( $is_mobile ? '1' : '0' ) );
    }

    /**
     * Canonical URL for deduplication and queue storage (no query string, stable host/path).
     */
    private function canonical_src_url( string $src_url ): string {
        $src_url = html_entity_decode( $src_url, ENT_QUOTES, 'UTF-8' );
        $src_url = strtok( $src_url, '?' ) ?: $src_url;

        if ( str_starts_with( $src_url, '//' ) ) {
            $src_url = 'https:' . $src_url;
        }

        if ( class_exists( 'Dcawio_Cloudflare', false ) ) {
            $path = Dcawio_Cloudflare::url_to_local_path( $src_url );
            if ( $path ) {
                $upload = wp_upload_dir();
                $basedir = wp_normalize_path( (string) ( $upload['basedir'] ?? '' ) );
                $baseurl = (string) ( $upload['baseurl'] ?? '' );
                $normalized = wp_normalize_path( $path );

                if ( $basedir !== '' && $baseurl !== '' && str_starts_with( $normalized, $basedir ) ) {
                    $relative = ltrim( substr( $normalized, strlen( $basedir ) ), '/' );

                    return trailingslashit( $baseurl ) . str_replace( '\\', '/', $relative );
                }

                $abspath = wp_normalize_path( ABSPATH );
                if ( str_starts_with( $normalized, $abspath ) ) {
                    $relative = ltrim( substr( $normalized, strlen( $abspath ) ), '/' );

                    return site_url( $relative );
                }
            }
        }

        if ( str_contains( $src_url, '/dcaw-cache/gravatars/' ) || str_contains( $src_url, '/sio-cache/gravatars/' ) ) {
            $path = (string) wp_parse_url( $src_url, PHP_URL_PATH );
            if ( $path !== '' ) {
                return rtrim( site_url(), '/' ) . $path;
            }
        }

        if ( str_starts_with( $src_url, '/' ) ) {
            return rtrim( site_url(), '/' ) . $src_url;
        }

        $parsed = wp_parse_url( $src_url );
        if ( is_array( $parsed ) && ! empty( $parsed['host'] ) ) {
            $site     = wp_parse_url( site_url() );
            $site_host = is_array( $site ) ? strtolower( (string) ( $site['host'] ?? '' ) ) : '';
            $host     = strtolower( (string) $parsed['host'] );
            if ( $site_host !== '' && ( $host === $site_host || $host === 'www.' . $site_host || 'www.' . $host === $site_host ) ) {
                $path = (string) ( $parsed['path'] ?? '' );

                return rtrim( site_url(), '/' ) . $path;
            }
        }

        return $src_url;
    }

    /**
     * Persist deferred enqueues once per request instead of per image.
     */
    public function flush_deferred(): void {
        if ( ! $this->dirty ) {
            return;
        }

        if ( self::writes_locked() ) {
            $this->dirty = false;
            return;
        }

        $this->save();
        $this->dirty = false;
    }

    private function register_shutdown_flush(): void {
        if ( self::$shutdown_flush_registered ) {
            return;
        }

        self::$shutdown_flush_registered = true;
        add_action( 'shutdown', [ $this, 'flush_deferred' ], 5 );
    }

    private function load(): void {
        if ( null !== $this->data ) {
            return;
        }

        $stored     = get_option( self::OPTION_KEY, [] );
        $this->data = is_array( $stored ) && isset( $stored['jobs'] ) && is_array( $stored['jobs'] )
            ? $stored
            : [ 'jobs' => [] ];
    }

    private function save( bool $force = false ): void {
        if ( ! $force && self::writes_locked() ) {
            $this->dirty = false;
            return;
        }

        update_option( self::OPTION_KEY, $this->data, false );
        wp_cache_delete( self::OPTION_KEY, 'options' );
        $this->dirty = false;
    }
}
