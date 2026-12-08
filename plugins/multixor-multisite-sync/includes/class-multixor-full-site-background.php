<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Full_Site_Background {
    const OPTION = 'multixor_full_site_jobs';
    const HOOK   = 'multixor_process_full_site_job';
    const GROUP  = 'multixor-full-site';
    const CHUNK_SIZE = 3;
    const VERIFY_CHUNK_SIZE = 10;
    const WATCHDOG_HOOK = 'multixor_full_site_watchdog';
    const WORKER_TOKEN_TTL = 604800;

    public static function init() {
        add_action( self::HOOK, array( __CLASS__, 'process' ), 10, 1 );
        add_action( self::WATCHDOG_HOOK, array( __CLASS__, 'watchdog' ), 10, 1 );
        add_action( 'wp_ajax_multixor_full_site_worker', array( __CLASS__, 'ajax_worker' ) );
        add_action( 'wp_ajax_nopriv_multixor_full_site_worker', array( __CLASS__, 'ajax_worker' ) );
        add_action( 'wp_ajax_multixor_full_site_status', array( __CLASS__, 'ajax_status' ) );
        add_action( 'wp_ajax_multixor_cancel_full_site', array( __CLASS__, 'ajax_cancel' ) );
        add_action( 'wp_ajax_multixor_resume_full_site', array( __CLASS__, 'ajax_resume' ) );
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::HOOK );
        wp_clear_scheduled_hook( self::WATCHDOG_HOOK );
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            foreach ( self::recent_jobs( 200 ) as $job ) {
                $id=(string)($job['id']??''); if(!$id)continue;
                as_unschedule_all_actions( self::HOOK, array($id), self::GROUP );
                as_unschedule_all_actions( self::WATCHDOG_HOOK, array($id), self::GROUP );
            }
        }
    }

    public static function enqueue( $source_blog_id, $mode, array $site_data, $destination_blog_id, array $components ) {
        $source_blog_id = absint( $source_blog_id );
        if ( ! get_site( $source_blog_id ) ) return new WP_Error( 'bad_source', 'Source site not found.' );

        $mode = 'existing' === $mode ? 'existing' : 'new';
        $destination_blog_id = absint( $destination_blog_id );

        if ( 'existing' === $mode ) {
            if ( ! $destination_blog_id || ! get_site( $destination_blog_id ) || $destination_blog_id === $source_blog_id ) {
                return new WP_Error( 'bad_destination', 'Invalid destination site.' );
            }
        }

        $job_id = wp_generate_uuid4();
        $manifest = self::build_manifest( $job_id, $source_blog_id, $components );
        if ( is_wp_error( $manifest ) ) return $manifest;

        $job = array(
            'id'                 => $job_id,
            'worker_token'       => wp_generate_password( 40, false, false ),
            'worker_token_created' => time(),
            'status'             => 'queued',
            'stage'              => 'Preparing',
            'created'            => current_time( 'mysql', true ),
            'updated'            => current_time( 'mysql', true ),
            'source_blog'        => $source_blog_id,
            'destination_mode'   => $mode,
            'destination_blog'   => $destination_blog_id,
            'site_data'          => $site_data,
            'components'         => $components,
            'manifest_storage'   => 'table',
            'manifest_counts'    => array( 'terms'=>(int)$manifest['terms'], 'content'=>(int)$manifest['content'] ),
            'setup_done'         => 0,
            'term_cursor'        => 0,
            'content_cursor'     => 0,
            'menus_done'         => 0,
            'verification_cursor' => 0,
            'verification_total'  => (int)$manifest['content'],
            'verification'        => array('status'=>'verifying','checked'=>0,'verified'=>0,'issues'=>array(),'issue_count'=>0),
            'db_total'           => (int)$manifest['terms'] + (int)$manifest['content'],
            'db_done'            => 0,
            'files_total'        => (int) $manifest['source_attachments'],
            'files_synced'       => 0,
            'files_skipped'      => 0,
            'success'            => 0,
            'failed'             => 0,
            'message'            => '',
            'worker_lock'        => '',
            'worker_started'     => '',
            'last_heartbeat'     => current_time( 'mysql', true ),
            'retries'            => 0,
            'max_retries'        => 8,
        );

        self::save_job( $job );

        self::schedule_rescue( $job_id, 15 );
        self::schedule_watchdog( $job_id, 45 );
        self::spawn( $job_id );

        Multixor_Logger::add( array(
            'type'        => 'full_site_queued',
            'batch_id'    => $job_id,
            'source_blog' => $source_blog_id,
            'source_post' => 0,
            'results'     => array(
                'database_items' => $job['db_total'],
                'source_media'   => $job['files_total'],
            ),
        ) );

        return $job_id;
    }

    private static function build_manifest( $job_id, $source_blog_id, array $components ) {
        $term_count = 0;
        $content_count = 0;
        $source_attachments = 0;
        Multixor_Storage::clear_manifest( $job_id );

        switch_to_blog( $source_blog_id );
        try {
            $attachment_counts = wp_count_posts( 'attachment' );
            $source_attachments = isset($attachment_counts->inherit) ? (int)$attachment_counts->inherit : 0;

            if ( ! empty( $components['taxonomies'] ) ) {
                foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
                    if ( in_array( $tax, array( 'post_format', 'nav_menu', 'link_category' ), true ) ) continue;
                    $offset = 0;
                    do {
                        $ids = get_terms( array(
                            'taxonomy'=>$tax, 'hide_empty'=>false, 'fields'=>'ids',
                            'number'=>500, 'offset'=>$offset, 'orderby'=>'term_id', 'order'=>'ASC'
                        ) );
                        if ( is_wp_error( $ids ) ) break;
                        $items = array();
                        foreach ( (array)$ids as $term_id ) $items[] = array('taxonomy'=>$tax,'id'=>(int)$term_id);
                        if ( $items ) $term_count = Multixor_Storage::add_manifest_items( $job_id, 'term', $items, $term_count );
                        $offset += count($ids);
                    } while ( count($ids) === 500 );
                }
            }

            if ( ! empty( $components['content'] ) ) {
                $types = get_post_types( array( 'public' => true ), 'names' );
                $types = array_values( array_diff( $types, array( 'attachment' ) ) );
                if ( empty( $components['products'] ) ) $types = array_values( array_diff( $types, array( 'product' ) ) );
                if ( empty( $components['elementor_templates'] ) ) $types = array_values( array_diff( $types, array( 'elementor_library' ) ) );

                foreach ( $types as $type ) {
                    $paged = 1;
                    do {
                        $q = new WP_Query( array(
                            'post_type'=>$type, 'post_status'=>'any', 'posts_per_page'=>500, 'paged'=>$paged,
                            'fields'=>'ids', 'orderby'=>'ID', 'order'=>'ASC', 'no_found_rows'=>false,
                            'update_post_meta_cache'=>false, 'update_post_term_cache'=>false,
                        ) );
                        $items = array();
                        foreach ( (array)$q->posts as $id ) $items[] = array('post_type'=>$type,'id'=>(int)$id);
                        if ( $items ) $content_count = Multixor_Storage::add_manifest_items( $job_id, 'content', $items, $content_count );
                        $has_more = $paged < (int)$q->max_num_pages;
                        $paged++;
                    } while ( $has_more );
                }
            }
        } catch ( Throwable $e ) {
            restore_current_blog();
            Multixor_Storage::clear_manifest( $job_id );
            return new WP_Error( 'manifest_failed', $e->getMessage() );
        }
        restore_current_blog();

        return array( 'terms'=>$term_count, 'content'=>$content_count, 'source_attachments'=>$source_attachments );
    }

    private static function manifest_slice( array $job, $kind, $offset, $limit ) {
        if ( 'table' === ($job['manifest_storage']??'') ) return Multixor_Storage::manifest_slice( $job['id'], $kind, $offset, $limit );
        // Legacy v0.x jobs.
        $legacy_key = 'term' === $kind ? 'terms' : 'content';
        $items = array_slice( (array)($job['manifest'][$legacy_key]??array()), $offset, $limit );
        $out=array();
        foreach($items as $item) $out[]=array('type'=>(string)($item['taxonomy']??$item['post_type']??''),'id'=>(int)($item['id']??0));
        return $out;
    }

    private static function manifest_count( array $job, $kind ) {
        if ( 'table' === ($job['manifest_storage']??'') ) return (int)($job['manifest_counts']['term'===$kind?'terms':'content']??0);
        return count((array)($job['manifest']['term'===$kind?'terms':'content']??array()));
    }

    public static function ajax_worker() {
        if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) { status_header(405); exit; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by worker token.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the worker authentication token.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this token is the worker authentication credential.
        $token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
        $job = self::get_job( $job_id );
        $created = (int) ( $job['worker_token_created'] ?? 0 );
        if ( ! $job || in_array((string)($job['status']??''),array('completed','cancelled','failed'),true) || empty($job['worker_token']) || ! $created || (time()-$created)>self::WORKER_TOKEN_TTL || !hash_equals((string)$job['worker_token'],$token) ) {
            status_header(403); exit;
        }
        ignore_user_abort( true );
        self::process( $job_id );
        wp_die();
    }

    private static function spawn( $job_id ) {
        $job = self::get_job( $job_id );
        if ( ! $job || in_array( (string) ( $job['status'] ?? '' ), array( 'completed', 'cancelled' ), true ) ) return;

        wp_remote_post( admin_url( 'admin-ajax.php' ), array(
            'timeout'   => 0.01,
            'blocking'  => false,
            'sslverify' => true,
            'body'      => array(
                'action' => 'multixor_full_site_worker',
                'job_id' => $job_id,
                'token'  => (string) $job['worker_token'],
            ),
        ) );
    }

    private static function schedule_rescue( $job_id, $delay = 30 ) {
        $timestamp = time() + max( 10, absint( $delay ) );

        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( $timestamp, self::HOOK, array( $job_id ), self::GROUP, true );
        } elseif ( ! wp_next_scheduled( self::HOOK, array( $job_id ) ) ) {
            wp_schedule_single_event( $timestamp, self::HOOK, array( $job_id ) );
        }
    }

    public static function process( $job_id ) {
        $job_id = sanitize_text_field( (string) $job_id );
        $job = self::get_job( $job_id );

        if ( ! $job || in_array( (string) ( $job['status'] ?? '' ), array( 'completed', 'cancelled' ), true ) ) return;

        // Atomic-ish network lock: a worker owns the job only briefly. A stale lock is recoverable.
        $now = time();
        $heartbeat = strtotime( (string) ( $job['last_heartbeat'] ?? $job['updated'] ?? '' ) . ' UTC' );
        if ( ! empty( $job['worker_lock'] ) && $heartbeat && ( $now - $heartbeat ) < 90 ) {
            return;
        }

        $job['worker_lock']    = wp_generate_uuid4();
        $job['worker_started'] = current_time( 'mysql', true );
        $job['last_heartbeat'] = current_time( 'mysql', true );
        $job['status']         = 'running';
        $job['updated']        = current_time( 'mysql', true );
        self::save_job( $job );

        try {
            if ( empty( $job['setup_done'] ) ) {
                $job['stage'] = 'Creating destination & syncing settings';
                self::save_job( $job );

                $cloner = new Multixor_Site_Cloner();

                if ( 'new' === $job['destination_mode'] && empty( $job['destination_blog'] ) ) {
                    $dest = $cloner->create_destination( (int) $job['source_blog'], (array) $job['site_data'] );
                    if ( is_wp_error( $dest ) ) throw new Exception( $dest->get_error_message() );
                    $job['destination_blog'] = (int) $dest;
                }

                $cloner->clone_setup_components(
                    (int) $job['source_blog'],
                    (int) $job['destination_blog'],
                    (array) $job['components']
                );

                $job['setup_done'] = 1;
                $job['updated'] = current_time( 'mysql', true );
                self::save_job( $job );
            }

            // Terms: small resumable batches. Each item is checkpointed independently.
            $term_total = self::manifest_count( $job, 'term' );
            if ( (int) $job['term_cursor'] < $term_total ) {
                $job['stage'] = 'Syncing taxonomies';
                $job['last_heartbeat'] = current_time( 'mysql', true );
                self::save_job( $job );

                $copier = new Multixor_Copier();
                $processed = 0;

                while ( (int) $job['term_cursor'] < $term_total && $processed < self::CHUNK_SIZE ) {
                    $fresh = self::get_job( $job_id );
                    if ( ! $fresh || 'cancelled' === ( $fresh['status'] ?? '' ) ) return;

                    $index = (int) $job['term_cursor'];
                    $slice = self::manifest_slice( $job, 'term', $index, 1 );
                    if ( empty($slice) ) { $job['term_cursor']=$term_total; break; }
                    $term = $slice[0];

                    try {
                        $r = $copier->copy_terms(
                            (int) $job['source_blog'],
                            sanitize_key( $term['type'] ),
                            array( (int) $term['id'] ),
                            array( (int) $job['destination_blog'] ),
                            self::copy_options( $job )
                        );
                        if ( is_wp_error( $r ) ) $job['failed']++;
                        else $job['success']++;
                    } catch ( Throwable $term_error ) {
                        $job['failed']++;
                        $job['message'] = 'Taxonomy item failed: ' . $term_error->getMessage();
                    }

                    // Advance even when one taxonomy item fails; never poison the whole queue.
                    $job['term_cursor'] = $index + 1;
                    $job['db_done'] = min( (int) $job['db_total'], (int) $job['db_done'] + 1 );
                    $job['last_heartbeat'] = current_time( 'mysql', true );
                    $job['updated'] = current_time( 'mysql', true );
                    self::save_job( $job );
                    $processed++;
                }

                self::release_and_continue( $job_id, $job );
                return;
            }

            // Content: 3 per worker.
            $content_total = self::manifest_count( $job, 'content' );
            if ( $job['content_cursor'] < $content_total ) {
                $job['stage'] = 'Syncing content & media';
                $copier = new Multixor_Copier();
                $slice = self::manifest_slice( $job, 'content', (int) $job['content_cursor'], self::CHUNK_SIZE );

                foreach ( $slice as $item ) {
                    $fresh = self::get_job( $job_id );
                    if ( ! $fresh || 'cancelled' === ( $fresh['status'] ?? '' ) ) return;

                    $before_files = self::attachment_count( (int) $job['destination_blog'] );

                    $r = $copier->copy(
                        (int) $job['source_blog'],
                        (int) $item['id'],
                        array( (int) $job['destination_blog'] ),
                        self::copy_options( $job )
                    );

                    $after_files = self::attachment_count( (int) $job['destination_blog'] );
                    $created_files = max( 0, $after_files - $before_files );

                    if ( is_wp_error( $r ) ) $job['failed']++;
                    else $job['success']++;

                    $job['files_synced'] += $created_files;
                    $job['content_cursor']++;
                    $job['db_done']++;
                    $job['updated'] = current_time( 'mysql', true );
                    self::save_job( $job );
                }

                self::release_and_continue( $job_id, $job );
                return;
            }

            if ( empty( $job['menus_done'] ) && ! empty( $job['components']['menus'] ) ) {
                $job['stage'] = 'Syncing menus';
                self::save_job( $job );

                $cloner = new Multixor_Site_Cloner();
                $cloner->clone_menus_public( (int) $job['source_blog'], (int) $job['destination_blog'] );

                $job['menus_done'] = 1;
                $job['updated'] = current_time( 'mysql', true );
                self::save_job( $job );
            }

            $verification_total = self::manifest_count( $job, 'content' );
            $job['verification_total'] = $verification_total;
            if ( (int)($job['verification_cursor']??0) < $verification_total ) {
                $job['stage'] = 'Verifying copied content';
                $verify_slice = self::manifest_slice( $job, 'content', (int)($job['verification_cursor']??0), self::VERIFY_CHUNK_SIZE );
                if ( empty($job['verification']) || !is_array($job['verification']) ) $job['verification']=array('status'=>'verifying','checked'=>0,'verified'=>0,'issues'=>array(),'issue_count'=>0);
                foreach($verify_slice as $item){
                    $vr=Multixor_Verifier::verify_post((int)$job['source_blog'],(int)$item['id'],(int)$job['destination_blog'],self::copy_options($job));
                    $job['verification']['checked']++;
                    if(!empty($vr['ok']))$job['verification']['verified']++;
                    else{
                        $job['verification']['issue_count']++;
                        if(count((array)$job['verification']['issues'])<100)$job['verification']['issues'][]=$vr;
                    }
                    $job['verification_cursor']++;
                    $job['last_heartbeat']=current_time('mysql',true);
                    $job['updated']=current_time('mysql',true);
                    self::save_job($job);
                }
                self::release_and_continue($job_id,$job);
                return;
            }

            $job['verification']['status']=empty($job['verification']['issue_count'])?'verified':'issues';
            $job['worker_lock'] = '';
            $job['status'] = 'completed';
            $job['worker_token']='';
            $job['worker_token_created']=0;
            $job['stage'] = ( 'verified' === ($job['verification']['status']??'') ) ? 'Completed & Verified' : 'Completed with verification issues';
            $job['updated'] = current_time( 'mysql', true );
            self::save_job( $job );

            Multixor_Logger::add( array(
                'type'        => 'full_site_completed',
                'batch_id'    => $job_id,
                'source_blog' => (int) $job['source_blog'],
                'source_post' => 0,
                'results'     => array(
                    (int) $job['destination_blog'] => array(
                        'ok'            => true,
                        'database_done' => (int) $job['db_done'],
                        'files_synced'  => (int) $job['files_synced'],
                    ),
                ),
            ) );

        } catch ( Throwable $e ) {
            $job = self::get_job( $job_id );
            if ( ! $job ) return;

            $job['worker_lock'] = '';
            $job['retries'] = (int) ( $job['retries'] ?? 0 ) + 1;
            $job['message'] = $e->getMessage();
            $job['last_heartbeat'] = current_time( 'mysql', true );
            $job['updated'] = current_time( 'mysql', true );

            if ( $job['retries'] <= (int) ( $job['max_retries'] ?? 8 ) ) {
                $job['status'] = 'queued';
                $job['stage'] = 'Recovering background copy';
                self::save_job( $job );
                self::schedule_rescue( $job_id, min( 120, 10 * $job['retries'] ) );
                self::schedule_watchdog( $job_id, 45 );
                self::spawn( $job_id );
            } else {
                $job['status'] = 'failed';
                $job['worker_token']='';
                $job['worker_token_created']=0;
                $job['stage'] = 'Failed after retries';
                self::save_job( $job );
            }
        }
    }

    private static function release_and_continue( $job_id, array $job ) {
        $job['worker_lock'] = '';
        $job['status'] = 'queued';
        $job['last_heartbeat'] = current_time( 'mysql', true );
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        // Two independent continuation paths: immediate loopback + delayed Action Scheduler/WP-Cron rescue.
        self::schedule_rescue( $job_id, 20 );
        self::schedule_watchdog( $job_id, 45 );
        self::spawn( $job_id );
    }

    private static function schedule_watchdog( $job_id, $delay = 45 ) {
        $timestamp = time() + max( 30, absint( $delay ) );
        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( $timestamp, self::WATCHDOG_HOOK, array( $job_id ), self::GROUP, true );
        } elseif ( ! wp_next_scheduled( self::WATCHDOG_HOOK, array( $job_id ) ) ) {
            wp_schedule_single_event( $timestamp, self::WATCHDOG_HOOK, array( $job_id ) );
        }
    }

    public static function watchdog( $job_id ) {
        $job = self::get_job( sanitize_text_field( (string) $job_id ) );
        if ( ! $job || in_array( (string) ( $job['status'] ?? '' ), array( 'completed','cancelled','failed' ), true ) ) return;

        $heartbeat = strtotime( (string) ( $job['last_heartbeat'] ?? $job['updated'] ?? '' ) . ' UTC' );
        if ( ! $heartbeat || ( time() - $heartbeat ) >= 60 ) {
            $job['worker_lock'] = '';
            $job['status'] = 'queued';
            $job['stage'] = 'Recovering stalled full site copy';
            $job['updated'] = current_time( 'mysql', true );
            self::save_job( $job );
            self::spawn( $job_id );
        }

        self::schedule_watchdog( $job_id, 45 );
    }

    public static function copy_options( array $job ) {
        return array(
            'existing'             => 'update',
            'status'               => 'same',
            'slug_mode'            => 'source',
            'media_mode'           => sanitize_key( $job['components']['media_mode'] ?? 'duplicate' ),
            'elementor'            => 'auto',
            'featured'             => true,
            'taxonomies'           => true,
            'meta'                 => true,
            'keep_date'            => true,
            'elementor_regenerate' => true,
            'elementor_dynamic'    => true,
        );
    }

    private static function attachment_count( $blog_id ) {
        switch_to_blog( $blog_id );
        $counts = wp_count_posts( 'attachment' );
        $count = 0;
        foreach ( (array) $counts as $value ) $count += (int) $value;
        restore_current_blog();
        return $count;
    }

    public static function ajax_status() {
        if ( ! current_user_can( 'manage_network' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
        check_ajax_referer( 'multixor_admin_ajax', 'nonce' );

        $job_id = sanitize_text_field( wp_unslash( $_GET['job_id'] ?? '' ) );
        $job = self::get_job( $job_id );
        if ( ! $job ) wp_send_json_error( array( 'message' => 'Job not found' ), 404 );

        $db_total = max( 0, (int) ( $job['db_total'] ?? 0 ) );
        $db_done  = min( $db_total, max( 0, (int) ( $job['db_done'] ?? 0 ) ) );

        $setup_weight = 10;
        $menus_weight = ! empty( $job['components']['menus'] ) ? 5 : 0;
        $verify_weight = 5;
        $work_weight  = max( 1, 100 - $setup_weight - $menus_weight - $verify_weight );

        $work_pct = $db_total > 0 ? ( $db_done / $db_total ) : 1;
        $percent = ! empty( $job['setup_done'] ) ? $setup_weight : 2;
        $percent += (int) round( $work_pct * $work_weight );
        if ( ! empty( $job['menus_done'] ) ) $percent += $menus_weight;
        $verify_total=max(0,(int)($job['verification_total']??0));
        $verify_done=min($verify_total,max(0,(int)($job['verification_cursor']??0)));
        if($verify_total>0)$percent+=(int)round(($verify_done/$verify_total)*$verify_weight);
        elseif($db_done>=$db_total)$percent+=$verify_weight;
        if ( 'completed' === ( $job['status'] ?? '' ) ) $percent = 100;
        $percent = max( 0, min( 100, $percent ) );

        wp_send_json_success( array(
            'id'               => $job_id,
            'status'           => (string) ( $job['status'] ?? 'queued' ),
            'stage'            => (string) ( $job['stage'] ?? 'Preparing' ),
            'percent'          => $percent,
            'database_done'    => $db_done,
            'database_total'   => $db_total,
            'database_left'    => max( 0, $db_total - $db_done ),
            'files_synced'     => (int) ( $job['files_synced'] ?? 0 ),
            'files_total'      => (int) ( $job['files_total'] ?? 0 ),
            'success'          => (int) ( $job['success'] ?? 0 ),
            'failed'           => (int) ( $job['failed'] ?? 0 ),
            'destination_blog' => (int) ( $job['destination_blog'] ?? 0 ),
            'verification_done' => (int)($job['verification_cursor']??0),
            'verification_total' => (int)($job['verification_total']??0),
            'verification_issues' => (int)($job['verification']['issue_count']??0),
            'message'          => (string) ( $job['message'] ?? '' ),
        ) );
    }

    public static function ajax_resume() {
        if ( ! current_user_can( 'manage_network' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
        check_ajax_referer( 'multixor_admin_ajax', 'nonce' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        $job = self::get_job( $job_id );
        if ( ! $job ) wp_send_json_error( array( 'message' => 'Job not found' ), 404 );
        if ( 'completed' === ( $job['status'] ?? '' ) ) wp_send_json_error( array( 'message' => 'Full site copy is already complete.' ), 400 );

        // Never reset manifest, destination, taxonomy cursor, content cursor,
        // database counters, file counters, menus or completed setup state.
        $job['worker_lock'] = '';
        $job['worker_started'] = '';
        $job['worker_token'] = wp_generate_password( 40, false, false );
        $job['worker_token_created'] = time();
        $job['status'] = 'queued';
        $job['stage'] = 'Resuming from saved checkpoint';
        $job['message'] = '';
        $job['last_heartbeat'] = current_time( 'mysql', true );
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        self::schedule_rescue( $job_id, 2 );
        self::schedule_watchdog( $job_id, 45 );
        self::spawn( $job_id );

        Multixor_Logger::add( array(
            'time'        => current_time( 'mysql', true ),
            'type'        => 'full_site_resumed',
            'batch_id'    => $job_id,
            'source_blog' => (int) ( $job['source_blog'] ?? 0 ),
            'source_post' => 0,
            'results'     => array(
                'destination_blog' => (int) ( $job['destination_blog'] ?? 0 ),
                'term_cursor'      => (int) ( $job['term_cursor'] ?? 0 ),
                'content_cursor'   => (int) ( $job['content_cursor'] ?? 0 ),
                'database_done'    => (int) ( $job['db_done'] ?? 0 ),
            ),
        ) );

        wp_send_json_success( array(
            'message' => 'Full site copy resumed from the saved checkpoint.',
            'job'     => $job,
        ) );
    }

    public static function ajax_cancel() {
        if ( ! current_user_can( 'manage_network' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
        check_ajax_referer( 'multixor_admin_ajax', 'nonce' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public loopback worker authenticates with the per-job token below.
        $job_id = sanitize_text_field( wp_unslash( $_POST['job_id'] ?? '' ) );
        $job = self::get_job( $job_id );
        if ( ! $job ) wp_send_json_error( array( 'message' => 'Job not found' ), 404 );

        $job['status'] = 'cancelled';
        $job['worker_token']='';
        $job['worker_token_created']=0;
        $job['stage'] = 'Cancelled';
        $job['updated'] = current_time( 'mysql', true );
        self::save_job( $job );

        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( self::HOOK, array( $job_id ), self::GROUP );
            as_unschedule_all_actions( self::WATCHDOG_HOOK, array( $job_id ), self::GROUP );
        }

        $timestamp = wp_next_scheduled( self::HOOK, array( $job_id ) );
        while ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::HOOK, array( $job_id ) );
            $timestamp = wp_next_scheduled( self::HOOK, array( $job_id ) );
        }

        $watchdog_timestamp = wp_next_scheduled( self::WATCHDOG_HOOK, array( $job_id ) );
        while ( $watchdog_timestamp ) {
            wp_unschedule_event( $watchdog_timestamp, self::WATCHDOG_HOOK, array( $job_id ) );
            $watchdog_timestamp = wp_next_scheduled( self::WATCHDOG_HOOK, array( $job_id ) );
        }

        wp_send_json_success( array( 'message' => 'Full site copy stopped.' ) );
    }

    public static function get_job( $job_id ) {
        $job=Multixor_Storage::get_job('full',$job_id);
        if($job) return $job;
        $legacy=get_site_option(self::OPTION,array());
        if(isset($legacy[$job_id])&&is_array($legacy[$job_id])){
            Multixor_Storage::save_job('full',$legacy[$job_id]);
            return $legacy[$job_id];
        }
        return null;
    }

    public static function recent_jobs( $limit = 10, $status = '' ) {
        Multixor_Storage::migrate_legacy_option_jobs(self::OPTION,'full');
        return Multixor_Storage::recent_jobs('full',$limit,$status);
    }

    private static function save_job( array $job ) {
        Multixor_Storage::save_job('full',$job);
    }

}
