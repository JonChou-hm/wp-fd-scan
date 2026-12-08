<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Background copy queue.
 *
 * Manual Sync submissions are split into chunks of 3 source items.
 * Each chunk is scheduled independently so the browser request can return
 * immediately and later chunks are not lost if one worker times out.
 */
class Multixor_Background {
    const OPTION = 'multixor_background_jobs';
    const HOOK   = 'multixor_process_copy_batch';
    const GROUP  = 'multixor-multisite-sync';
    const CHUNK_SIZE = 3;
    const MAX_ITEMS = 1000;
    const MAX_DESTINATIONS = 50;
    const WORKER_TOKEN_TTL = 604800;

    public static function init() {
        add_action( self::HOOK, array( __CLASS__, 'process_batch' ), 10, 2 );

        // Independent loopback worker. This does not rely on the browser staying open
        // and does not require normal WP-Cron traffic to start the first batch.
        add_action( 'wp_ajax_multixor_background_worker', array( __CLASS__, 'ajax_worker' ) );
        add_action( 'wp_ajax_nopriv_multixor_background_worker', array( __CLASS__, 'ajax_worker' ) );
        add_action( 'wp_ajax_multixor_cancel_job', array( __CLASS__, 'ajax_cancel_job' ) );
        add_action( 'wp_ajax_multixor_resume_job', array( __CLASS__, 'ajax_resume_job' ) );
        add_action( 'wp_ajax_multixor_retry_failed_job', array( __CLASS__, 'ajax_retry_failed_job' ) );
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::HOOK );
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            foreach ( self::recent_jobs( 200 ) as $job ) {
                foreach ( (array)($job['batches']??array()) as $index=>$batch ) {
                    as_unschedule_all_actions( self::HOOK, array((string)$job['id'],(int)$index), self::GROUP );
                }
            }
        }
    }

    public static function enqueue( $source_blog, $type, array $items, array $destinations, array $options, $batch_size = self::CHUNK_SIZE ) {
        $source_blog  = absint( $source_blog );
        $items        = array_values( array_unique( array_filter( array_map( 'absint', $items ) ) ) );
        $destinations = array_values( array_unique( array_filter( array_map( 'absint', $destinations ) ) ) );

        if ( ! $source_blog || ! $type || ! $items || ! $destinations ) {
            return new WP_Error( 'multixor_invalid_job', 'Missing source, content, or destination.' );
        }

        $batch_size = max( 1, min( self::CHUNK_SIZE, absint( $batch_size ) ) );
        $job_id  = wp_generate_uuid4();
        $chunks  = array_chunk( $items, $batch_size );
        $now_gmt = current_time( 'mysql', true );

        $job = array(
            'id'            => $job_id,
            'created'       => $now_gmt,
            'updated'       => $now_gmt,
            'source_blog'   => $source_blog,
            'type'          => sanitize_text_field( $type ),
            'items'         => $items,
            'destinations'  => $destinations,
            'options'       => $options,
            'total_items'   => count( $items ),
            'batch_size'    => $batch_size,
            'total_batches' => count( $chunks ),
            'done_batches'  => 0,
            'done_items'    => 0,
            'successful'    => 0,
            'failed'        => 0,
            'failed_items'  => array(),
            'verification'  => array(),
            'status'        => 'queued',
            'worker_token'  => wp_generate_password( 40, false, false ),
            'worker_token_created' => time(),
            'batches'       => array(),
        );

        foreach ( $chunks as $index => $chunk ) {
            $job['batches'][ $index ] = array(
                'items'    => array_values( $chunk ),
                'status'   => 'queued',
                'started'  => '',
                'finished' => '',
                'ok'       => 0,
                'failed'   => 0,
                'message'  => '',
            );
        }

        self::save_job( $job );

        // Schedule every batch up-front. This is deliberate: if one worker hits
        // a PHP timeout, later batches are still independently queued.
        foreach ( array_keys( $job['batches'] ) as $index ) {
            self::schedule_batch( $job_id, (int) $index, $index );
        }

        // Start the first worker immediately using a non-blocking loopback request.
        // Later batches are chained one-at-a-time. The scheduled actions above remain
        // as rescue jobs if a loopback worker is ever interrupted.
        self::spawn_worker( $job_id, 0 );

        Multixor_Logger::add( array(
            'time'        => $now_gmt,
            'type'        => 'background_queued',
            'batch_id'    => $job_id,
            'source_blog' => $source_blog,
            'source_post' => 0,
            'results'     => array(
                'queued_items'   => count( $items ),
                'queued_batches' => count( $chunks ),
                'chunk_size'     => $batch_size,
            ),
        ) );

        return $job_id;
    }

    private static function schedule_batch( $job_id, $index, $sequence = 0 ) {
        $timestamp = time() + 15 + ( max( 0, (int) $sequence ) * 25 );

        // Prefer Action Scheduler when available (WooCommerce ships it).
        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action(
                $timestamp,
                self::HOOK,
                array( $job_id, (int) $index ),
                self::GROUP,
                true
            );
            return;
        }

        // Generic WordPress fallback.
        if ( ! wp_next_scheduled( self::HOOK, array( $job_id, (int) $index ) ) ) {
            wp_schedule_single_event( $timestamp, self::HOOK, array( $job_id, (int) $index ) );
        }
    }


    public static function ajax_worker() {
        if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) { status_header( 405 ); exit; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by worker token.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by worker token.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $index = absint( $_POST['batch'] ?? 0 );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the worker authentication token.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this token is the worker authentication credential.
        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        $job = self::get_job( $job_id );
        $created = (int) ( $job['worker_token_created'] ?? 0 );
        if ( ! $job || in_array( (string)($job['status']??''), array('completed','cancelled','failed'), true ) || empty($job['worker_token']) || ! $created || (time()-$created)>self::WORKER_TOKEN_TTL || empty($job['batches'][$index]) || !hash_equals((string)$job['worker_token'],$token) ) {
            status_header(403); exit;
        }
        if ( function_exists( 'ignore_user_abort' ) ) ignore_user_abort( true );
        self::process_batch( $job_id, $index );
        wp_die();
    }

    private static function spawn_worker( $job_id, $index ) {
        $job = self::get_job( $job_id );
        if ( ! $job || empty( $job['batches'][ $index ] ) || 'done' === ( $job['batches'][ $index ]['status'] ?? '' ) ) {
            return;
        }

        $url = admin_url( 'admin-ajax.php' );
        wp_remote_post( $url, array(
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => true,
            'body'      => array(
                'action' => 'multixor_background_worker',
                'job_id' => $job_id,
                'batch'  => (int) $index,
                'token'  => (string) $job['worker_token'],
            ),
        ) );
    }

    private static function next_queued_batch_index( array $job ) {
        foreach ( (array) ( $job['batches'] ?? array() ) as $index => $batch ) {
            if ( 'queued' === ( $batch['status'] ?? '' ) ) {
                return (int) $index;
            }
        }
        return null;
    }

    public static function process_batch( $job_id, $index ) {
        $job_id = sanitize_text_field( (string) $job_id );
        $index  = (int) $index;

        $job = self::get_job( $job_id );
        if ( ! $job || empty( $job['batches'][ $index ] ) ) return;
        if ( 'cancelled' === ( $job['status'] ?? '' ) ) return;

        // Idempotency: Action Scheduler, cron and loopback recovery may overlap.
        $batch_status = (string) ( $job['batches'][ $index ]['status'] ?? '' );
        if ( 'done' === $batch_status ) return;

        // Earlier batches must finish first. If a rescue action fires early,
        // reschedule this batch instead of running in parallel.
        if ( $index > 0 ) {
            for ( $i = 0; $i < $index; $i++ ) {
                $prev = (string) ( $job['batches'][ $i ]['status'] ?? 'queued' );
                if ( 'done' !== $prev ) {
                    self::schedule_batch( $job_id, $index, 0 );
                    return;
                }
            }
        }

        if ( 'running' === $batch_status ) {
            $started = strtotime( (string) ( $job['batches'][ $index ]['started'] ?? '' ) . ' UTC' );
            if ( $started && ( time() - $started ) < 600 ) {
                return;
            }
            // A worker that has been "running" for 10+ minutes is considered stale
            // and can safely be retried by the rescue action.
        }

        $job['status'] = 'running';
        $job['batches'][ $index ]['status']  = 'running';
        $job['batches'][ $index ]['started'] = current_time( 'mysql', true );
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        $ok = 0;
        $fail = 0;
        $messages = array();
        $failed_items = array();

        $copier = new Multixor_Copier();
        $type   = (string) $job['type'];
        $job_batch_size = max( 1, min( self::CHUNK_SIZE, absint( $job['batch_size'] ?? self::CHUNK_SIZE ) ) );
        $items  = array_slice( array_values( $job['batches'][ $index ]['items'] ), 0, $job_batch_size );
        $dests  = array_map( 'intval', (array) $job['destinations'] );
        $opts   = (array) $job['options'];

        try {
            if ( 0 === strpos( $type, 'term:' ) ) {
                $taxonomy = sanitize_key( substr( $type, 5 ) );
                $r = $copier->copy_terms( (int) $job['source_blog'], $taxonomy, $items, $dests, $opts );

                if ( is_wp_error( $r ) ) {
                    $fail += count( $items ) * count( $dests );
                    $messages[] = $r->get_error_message();
                } else {
                    foreach ( (array) ( $r['results'] ?? array() ) as $site_results ) {
                        foreach ( (array) $site_results as $result ) {
                            ! empty( $result['ok'] ) ? $ok++ : $fail++;
                        }
                    }
                }
            } else {
                foreach ( $items as $item_id ) {
                    $r = $copier->copy( (int) $job['source_blog'], (int) $item_id, $dests, $opts );
                    if ( is_wp_error( $r ) ) {
                        $fail += count( $dests );
                        $messages[] = '#' . (int) $item_id . ': ' . $r->get_error_message();
                        $failed_items[(int)$item_id] = $r->get_error_message();
                        continue;
                    }

                    $item_failed = false;
                    foreach ( (array) ( $r['results'] ?? array() ) as $result ) {
                        if ( ! empty( $result['ok'] ) ) $ok++; else { $fail++; $item_failed = true; }
                    }
                    if ( $item_failed ) $failed_items[(int)$item_id] = 'One or more destinations failed.';
                }
            }
        } catch ( Throwable $e ) {
            // Recoverable exceptions are logged. Fatal process-level timeouts can still
            // terminate this worker, but the remaining batches were already scheduled.
            $fail += max( 1, count( $items ) * count( $dests ) );
            $messages[] = $e->getMessage();
        }

        $batch_verification = array();
        if ( 0 !== strpos( $type, 'term:' ) ) {
            $batch_verification = Multixor_Verifier::verify_many( (int)$job['source_blog'], $items, $dests, $opts );
        }

        // Reload because another independently scheduled batch may have updated the job.
        $job = self::get_job( $job_id );
        if ( ! $job || empty( $job['batches'][ $index ] ) ) return;

        $job['batches'][ $index ]['status']   = 'done';
        $job['batches'][ $index ]['finished'] = current_time( 'mysql', true );
        $job['batches'][ $index ]['ok']       = $ok;
        $job['batches'][ $index ]['failed']   = $fail;
        $job['batches'][ $index ]['message']  = implode( ' | ', array_filter( $messages ) );
        $job['batches'][ $index ]['failed_items'] = $failed_items;
        $job['batches'][ $index ]['verification'] = $batch_verification;

        $job['done_batches'] = 0;
        $job['done_items']   = 0;
        $job['successful']   = 0;
        $job['failed']       = 0;
        $job['failed_items'] = array();
        $job['verification'] = array('status'=>'verified','checked'=>0,'verified'=>0,'issues'=>array(),'issue_count'=>0);

        foreach ( (array) $job['batches'] as $batch ) {
            if ( 'done' === ( $batch['status'] ?? '' ) ) {
                $job['done_batches']++;
                $job['done_items'] += count( (array) ( $batch['items'] ?? array() ) );
                $job['successful'] += (int) ( $batch['ok'] ?? 0 );
                $job['failed']     += (int) ( $batch['failed'] ?? 0 );
                foreach((array)($batch['failed_items']??array()) as $fid=>$fmsg) $job['failed_items'][(int)$fid]=(string)$fmsg;
                $bv=(array)($batch['verification']??array());
                $job['verification']['checked']+=(int)($bv['checked']??0);
                $job['verification']['verified']+=(int)($bv['verified']??0);
                $job['verification']['issue_count']+=(int)($bv['issue_count']??0);
                foreach((array)($bv['issues']??array()) as $issue) if(count($job['verification']['issues'])<100)$job['verification']['issues'][]=$issue;
            }
        }

        if ( 'cancelled' !== ( $job['status'] ?? '' ) ) {
            $job['status'] = ( $job['done_batches'] >= $job['total_batches'] ) ? 'completed' : 'running';
            if('completed'===$job['status']){ $job['worker_token']=''; $job['worker_token_created']=0; }
        }
        if ( 0 === strpos( $type, 'term:' ) ) {
            $job['verification']=array('status'=>empty($job['failed'])?'verified':'issues','checked'=>(int)$job['done_items'],'verified'=>(int)$job['successful'],'issues'=>array(),'issue_count'=>(int)$job['failed'],'note'=>'Taxonomy copies verified by operation results.');
        } elseif ( !empty($job['verification']['issue_count']) ) {
            $job['verification']['status']='issues';
        }
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        // Continue sequentially with the next group of up to 3 items.
        // This keeps server pressure predictable instead of launching every batch together.
        if ( 'completed' !== $job['status'] ) {
            $next_index = self::next_queued_batch_index( $job );
            if ( null !== $next_index ) {
                self::spawn_worker( $job_id, $next_index );
            }
        }

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'type'        => 'background_batch',
            'batch_id'    => $job_id,
            'source_blog' => (int) $job['source_blog'],
            'source_post' => 0,
            'results'     => array(
                'batch'      => $index + 1,
                'items'      => $items,
                'successful' => $ok,
                'failed'     => $fail,
                'message'    => implode( ' | ', array_filter( $messages ) ),
            ),
        ) );
    }


    private static function verify_job( array $job ) {
        if ( 0 === strpos( (string)($job['type']??''), 'term:' ) ) {
            return array('status'=>'verified','checked'=>(int)($job['done_items']??0),'verified'=>(int)($job['successful']??0),'issues'=>array(),'issue_count'=>(int)($job['failed']??0),'note'=>'Taxonomy copies verified by operation result.');
        }
        return Multixor_Verifier::verify_many(
            (int)($job['source_blog']??0),
            array_map('absint',(array)($job['items']??array())),
            array_map('absint',(array)($job['destinations']??array())),
            (array)($job['options']??array())
        );
    }

    public static function ajax_retry_failed_job(){
        if(!current_user_can('manage_network')) wp_send_json_error(array('message'=>'Forbidden'),403);
        check_ajax_referer('multixor_admin_ajax','nonce');
        $job_id=sanitize_text_field(wp_unslash($_POST['job_id']??''));
        $job=self::get_job($job_id);
        if(!$job) wp_send_json_error(array('message'=>'Job not found'),404);
        $failed_ids=array_values(array_unique(array_filter(array_map('absint',array_keys((array)($job['failed_items']??array()))))));
        if(!$failed_ids) wp_send_json_error(array('message'=>'There are no failed source items to retry.'),400);
        $new=self::enqueue((int)$job['source_blog'],(string)$job['type'],$failed_ids,(array)$job['destinations'],(array)$job['options'],(int)($job['batch_size']??self::CHUNK_SIZE));
        if(is_wp_error($new)) wp_send_json_error(array('message'=>$new->get_error_message()),400);
        wp_send_json_success(array('message'=>'Failed items queued for retry.','job_id'=>$new));
    }

    public static function ajax_cancel_job() {
        if ( ! current_user_can( 'manage_network' ) ) {
            wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
        }
        check_ajax_referer( 'multixor_admin_ajax', 'nonce' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        $result = self::cancel_job( $job_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }

        wp_send_json_success( array(
            'message' => 'Sync cancelled.',
            'job'     => $result,
        ) );
    }

    public static function ajax_resume_job() {
        if ( ! current_user_can( 'manage_network' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
        check_ajax_referer( 'multixor_admin_ajax', 'nonce' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        $result = self::resume_job( $job_id );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }

        wp_send_json_success( array(
            'message' => 'Sync resumed from the last completed batch.',
            'job'     => $result,
        ) );
    }

    public static function resume_job( $job_id ) {
        $job = self::get_job( $job_id );
        if ( ! $job ) return new WP_Error( 'multixor_job_missing', 'Background job not found.' );
        if ( 'completed' === ( $job['status'] ?? '' ) ) return new WP_Error( 'multixor_job_complete', 'This sync is already complete.' );

        // Preserve every completed batch. Only reopen unfinished/running/cancelled batches.
        $first_unfinished = null;
        foreach ( (array) ( $job['batches'] ?? array() ) as $index => $batch ) {
            if ( 'done' === ( $batch['status'] ?? '' ) ) continue;
            if ( null === $first_unfinished ) $first_unfinished = (int) $index;
            $job['batches'][ $index ]['status'] = 'queued';
            $job['batches'][ $index ]['started'] = '';
        }

        if ( null === $first_unfinished ) {
            $job['status'] = 'completed';
            $job['updated'] = current_time( 'mysql', true );
            self::save_job( $job );
            return $job;
        }

        $job['status'] = 'queued';
        $job['worker_token'] = wp_generate_password( 40, false, false );
        $job['worker_token_created'] = time();
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        // Resume exactly at the first unfinished batch; do not rebuild the job.
        self::schedule_batch( $job_id, $first_unfinished, 0 );
        self::spawn_worker( $job_id, $first_unfinished );

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'type'        => 'background_resumed',
            'batch_id'    => $job_id,
            'source_blog' => (int) ( $job['source_blog'] ?? 0 ),
            'source_post' => 0,
            'results'     => array( 'resume_batch' => $first_unfinished ),
        ) );

        return $job;
    }

    public static function cancel_job( $job_id ) {
        $job = self::get_job( $job_id );
        if ( ! $job ) {
            return new WP_Error( 'multixor_job_missing', 'Background job not found.' );
        }

        if ( 'completed' === ( $job['status'] ?? '' ) ) {
            return new WP_Error( 'multixor_job_complete', 'This sync has already completed.' );
        }

        $job['status']  = 'cancelled';
        $job['worker_token'] = '';
        $job['worker_token_created'] = 0;
        $job['updated'] = current_time( 'mysql', true );

        foreach ( (array) ( $job['batches'] ?? array() ) as $index => $batch ) {
            if ( 'done' !== ( $batch['status'] ?? '' ) ) {
                $job['batches'][ $index ]['status'] = 'cancelled';
            }

            $args = array( $job_id, (int) $index );

            if ( function_exists( 'as_unschedule_all_actions' ) ) {
                as_unschedule_all_actions( self::HOOK, $args, self::GROUP );
            }

            $timestamp = wp_next_scheduled( self::HOOK, $args );
            while ( $timestamp ) {
                wp_unschedule_event( $timestamp, self::HOOK, $args );
                $timestamp = wp_next_scheduled( self::HOOK, $args );
            }
        }

        self::save_job( $job );

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'type'        => 'background_cancelled',
            'batch_id'    => $job_id,
            'source_blog' => (int) ( $job['source_blog'] ?? 0 ),
            'source_post' => 0,
            'results'     => array(
                'done_items'      => (int) ( $job['done_items'] ?? 0 ),
                'remaining_items' => max( 0, (int) ( $job['total_items'] ?? 0 ) - (int) ( $job['done_items'] ?? 0 ) ),
            ),
        ) );

        return $job;
    }

    public static function get_job( $job_id ) {
        $job = Multixor_Storage::get_job( 'sync', $job_id );
        if ( $job ) return $job;
        // Backward compatibility with jobs created before v1 storage.
        $legacy = get_site_option( self::OPTION, array() );
        if ( isset( $legacy[$job_id] ) && is_array( $legacy[$job_id] ) ) {
            Multixor_Storage::save_job( 'sync', $legacy[$job_id] );
            return $legacy[$job_id];
        }
        return null;
    }

    public static function recent_jobs( $limit = 10, $status = '' ) {
        Multixor_Storage::migrate_legacy_option_jobs( self::OPTION, 'sync' );
        return Multixor_Storage::recent_jobs( 'sync', $limit, $status );
    }

    private static function save_job( array $job ) {
        Multixor_Storage::save_job( 'sync', $job );
    }
}
