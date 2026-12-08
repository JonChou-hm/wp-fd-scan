<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin settings page for Digital Creatings AVIF WebP Image Optimizer.
 */
class Dcawio_Admin {

    private Dcawio_Settings $settings;

    const PAGE_SLUG    = 'dcawio-image-optimizer';
    const OPTION_GROUP = 'dcawio_options_group';
    const NONCE_ACTION = 'dcawio_save_settings';
    const SUPPORT_EMAIL = 'puneet@digitalcreatings.com';

    public function __construct( Dcawio_Settings $settings ) {
        $this->settings = $settings;
        add_action( 'admin_menu',            [ $this, 'add_menu_page' ] );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_dcawio_flush_cache',      [ $this, 'ajax_flush_cache' ] );
        add_action( 'wp_ajax_dcawio_test_support',     [ $this, 'ajax_test_support' ] );
        add_action( 'wp_ajax_dcawio_enqueue_uploads',  [ $this, 'ajax_enqueue_uploads' ] );
    }

    // ── Menu ──────────────────────────────────────────────────────────────────

    public function add_menu_page(): void {
        add_menu_page(
            __( 'Image Optimizer', 'digital-creatings-avif-webp-image-optimizer' ),
            __( 'Image Optimizer', 'digital-creatings-avif-webp-image-optimizer' ),
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'render_page' ],
            'dashicons-format-image',
            59
        );
    }

    // ── Settings API ──────────────────────────────────────────────────────────

    public function register_settings(): void {
        register_setting( self::OPTION_GROUP, Dcawio_Settings::OPTION_KEY, [ $this, 'sanitize_settings' ] );

        add_settings_section( 'dcawio_format',   '', '__return_false', self::PAGE_SLUG );
        add_settings_section( 'dcawio_desktop',  '', '__return_false', self::PAGE_SLUG );
        add_settings_section( 'dcawio_mobile',   '', '__return_false', self::PAGE_SLUG );
        add_settings_section( 'dcawio_delivery', '', '__return_false', self::PAGE_SLUG );
        add_settings_section( 'dcawio_queue',    '', '__return_false', self::PAGE_SLUG );

        add_settings_field( 'format',             __( 'Preferred Format', 'digital-creatings-avif-webp-image-optimizer' ),       [ $this, 'field_format' ],             self::PAGE_SLUG, 'dcawio_format' );
        add_settings_field( 'desktop_quality',    __( 'Quality (1–100)', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_desktop_quality' ],    self::PAGE_SLUG, 'dcawio_desktop' );
        add_settings_field( 'desktop_max_width',  __( 'Max Width (px)', 'digital-creatings-avif-webp-image-optimizer' ),         [ $this, 'field_desktop_max_width' ],  self::PAGE_SLUG, 'dcawio_desktop' );
        add_settings_field( 'mobile_quality',     __( 'Quality (1–100)', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_mobile_quality' ],     self::PAGE_SLUG, 'dcawio_mobile' );
        add_settings_field( 'mobile_max_width',   __( 'Max Width (px)', 'digital-creatings-avif-webp-image-optimizer' ),         [ $this, 'field_mobile_max_width' ],   self::PAGE_SLUG, 'dcawio_mobile' );
        add_settings_field( 'mobile_breakpoint',  __( 'Mobile Breakpoint (px)', 'digital-creatings-avif-webp-image-optimizer' ), [ $this, 'field_mobile_breakpoint' ],  self::PAGE_SLUG, 'dcawio_mobile' );
        add_settings_field( 'process_backgrounds', __( 'CSS Backgrounds', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_process_backgrounds' ], self::PAGE_SLUG, 'dcawio_delivery' );
        add_settings_field( 'lazy_load',           __( 'Lazy Load Images', 'digital-creatings-avif-webp-image-optimizer' ),       [ $this, 'field_lazy_load' ],           self::PAGE_SLUG, 'dcawio_delivery' );
        add_settings_field( 'cache_gravatars',     __( 'Cache Gravatars', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_cache_gravatars' ],     self::PAGE_SLUG, 'dcawio_delivery' );
        add_settings_field( 'excluded_paths',      __( 'Excluded Paths', 'digital-creatings-avif-webp-image-optimizer' ),         [ $this, 'field_excluded_paths' ],      self::PAGE_SLUG, 'dcawio_delivery' );
        add_settings_field( 'cloudflare_mode',     __( 'Cloudflare Mode', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_cloudflare_mode' ],     self::PAGE_SLUG, 'dcawio_delivery' );
        add_settings_field( 'queue_enabled',          __( 'Enable queue', 'digital-creatings-avif-webp-image-optimizer' ),        [ $this, 'field_queue_enabled' ],          self::PAGE_SLUG, 'dcawio_queue' );
        add_settings_field( 'queue_batch_size',       __( 'Batch Size', 'digital-creatings-avif-webp-image-optimizer' ),          [ $this, 'field_queue_batch_size' ],       self::PAGE_SLUG, 'dcawio_queue' );
        add_settings_field( 'queue_time_limit',       __( 'Time Limit (sec)', 'digital-creatings-avif-webp-image-optimizer' ),    [ $this, 'field_queue_time_limit' ],       self::PAGE_SLUG, 'dcawio_queue' );
        add_settings_field( 'queue_interval',         __( 'Cron Interval (min)', 'digital-creatings-avif-webp-image-optimizer' ), [ $this, 'field_queue_interval' ],         self::PAGE_SLUG, 'dcawio_queue' );
        add_settings_field( 'queue_shutdown_process', __( 'Process on Page Load', 'digital-creatings-avif-webp-image-optimizer' ), [ $this, 'field_queue_shutdown_process' ], self::PAGE_SLUG, 'dcawio_queue' );
    }

    public function sanitize_settings( array $input ): array {
        $clean = $this->settings->all();
        $clean['format']              = in_array( $input['format'] ?? '', [ 'auto', 'avif', 'webp' ] ) ? $input['format'] : 'auto';
        $clean['desktop_quality']     = max( 1, min( 100, (int) ( $input['desktop_quality']   ?? 82 ) ) );
        $clean['desktop_max_width']   = max( 320, min( 7680, (int) ( $input['desktop_max_width'] ?? 1920 ) ) );
        $clean['mobile_quality']      = max( 1, min( 100, (int) ( $input['mobile_quality']    ?? 75 ) ) );
        $clean['mobile_max_width']    = max( 320, min( 2560, (int) ( $input['mobile_max_width']  ?? 828 ) ) );
        $clean['mobile_breakpoint']   = max( 320, min( 1280, (int) ( $input['mobile_breakpoint'] ?? 768 ) ) );
        $clean['process_backgrounds'] = ! empty( $input['process_backgrounds'] );
        $clean['lazy_load']           = ! empty( $input['lazy_load'] );
        $clean['cache_gravatars']     = ! empty( $input['cache_gravatars'] );
        $clean['excluded_paths']      = sanitize_textarea_field( $input['excluded_paths'] ?? '' );
        $clean['queue_enabled']          = ! empty( $input['queue_enabled'] );
        $clean['queue_batch_size']       = max( 1, min( Dcawio_Queue_Runner::max_batch_size(), (int) ( $input['queue_batch_size'] ?? 2 ) ) );
        $clean['queue_interval']         = max( 1, min( 15, (int) ( $input['queue_interval'] ?? 1 ) ) );
        $clean['queue_time_limit']       = max( 5, min( 60, (int) ( $input['queue_time_limit'] ?? 20 ) ) );
        $clean['queue_shutdown_process'] = ! empty( $input['queue_shutdown_process'] );
        $clean['cloudflare_mode']          = in_array( $input['cloudflare_mode'] ?? '', [ 'auto', 'on', 'off' ], true )
            ? $input['cloudflare_mode']
            : 'auto';
        $clean['cache_version']       = ( (int) $clean['cache_version'] ) + 1;

        Dcawio_Queue_Runner::unschedule();
        Dcawio_Queue_Runner::maybe_schedule();

        return $clean;
    }

    // ── Field renderers ───────────────────────────────────────────────────────

    public function field_format(): void {
        $value     = $this->settings->get( 'format', 'auto' );
        $caps      = Dcawio_Converter::server_capabilities();
        ?>
        <select id="dcawio-format" name="<?php echo esc_attr( Dcawio_Settings::OPTION_KEY ); ?>[format]">
            <option value="auto"<?php selected( $value, 'auto' ); ?>><?php esc_html_e( 'Auto – AVIF first, WebP fallback (both generated)', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
            <option value="avif"<?php selected( $value, 'avif' ); ?><?php disabled( ! $caps['avif_any'] ); ?>><?php esc_html_e( 'AVIF only', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
            <option value="webp"<?php selected( $value, 'webp' ); ?><?php disabled( ! $caps['webp_any'] ); ?>><?php esc_html_e( 'WebP only', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
        </select>
        <?php
    }

    private function number_field( string $key, string $id, int $min, int $max, string $desc = '' ): void {
        printf(
            '<input type="number" id="%s" name="%s[%s]" value="%d" min="%d" max="%d" class="small-text">',
            esc_attr( $id ),
            esc_attr( Dcawio_Settings::OPTION_KEY ),
            esc_attr( $key ),
            (int) $this->settings->get( $key ),
            absint( $min ),
            absint( $max )
        );
        if ( $desc ) echo '<p class="description">' . esc_html( $desc ) . '</p>';
    }

    public function field_desktop_quality(): void {
        $this->number_field( 'desktop_quality', 'dcawio-dq', 1, 100, '' );
    }
    public function field_desktop_max_width(): void { $this->number_field( 'desktop_max_width',  'dcawio-dmw', 320, 7680, __( 'Images wider than this are resized', 'digital-creatings-avif-webp-image-optimizer' ) ); }
    public function field_mobile_quality(): void {
        $this->number_field( 'mobile_quality', 'dcawio-mq', 1, 100, '' );
    }
    public function field_mobile_max_width():  void { $this->number_field( 'mobile_max_width',   'dcawio-mmw', 320, 2560, __( 'Retina iPhone: 828px, Android HD: 1080px', 'digital-creatings-avif-webp-image-optimizer' ) ); }
    public function field_mobile_breakpoint(): void { $this->number_field( 'mobile_breakpoint',  'dcawio-mb',  320, 1280, __( 'Screens ≤ this width get the mobile variant', 'digital-creatings-avif-webp-image-optimizer' ) ); }

    public function field_process_backgrounds(): void {
        $checked = $this->settings->get( 'process_backgrounds', true );
        echo '<label><input type="checkbox" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[process_backgrounds]" value="1"' . checked( $checked, true, false ) . '> ';
        esc_html_e( 'Optimise CSS background-image URLs in inline styles & <style> blocks', 'digital-creatings-avif-webp-image-optimizer' );
        echo '</label>';
    }

    public function field_lazy_load(): void {
        $checked = $this->settings->get( 'lazy_load', true );
        echo '<label><input type="checkbox" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[lazy_load]" value="1"' . checked( $checked, true, false ) . '> ';
        esc_html_e( 'Add loading="lazy" to <img> elements (native browser lazy loading)', 'digital-creatings-avif-webp-image-optimizer' );
        echo '</label>';
    }

    public function field_cache_gravatars(): void {
        $checked = $this->settings->get( 'cache_gravatars', true );
        echo '<label><input type="checkbox" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[cache_gravatars]" value="1"' . checked( $checked, true, false ) . '> ';
        esc_html_e( 'Download and serve Gravatar profile images from local cache (AVIF/WebP when available)', 'digital-creatings-avif-webp-image-optimizer' );
        echo '</label>';
        echo '<p class="description">' . esc_html__( 'Reduces requests to secure.gravatar.com. Avatars are refreshed weekly and served from wp-content/uploads/dcaw-cache/gravatars/.', 'digital-creatings-avif-webp-image-optimizer' ) . '</p>';
    }

    public function field_excluded_paths(): void {
        $value = $this->settings->get( 'excluded_paths', '' );
        echo '<textarea id="dcawio-excluded-paths" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[excluded_paths]" rows="4" class="large-text code">' . esc_textarea( $value ) . '</textarea>';
        echo '<p class="description">' . esc_html__( 'Comma-separated URL substrings. Matching images are skipped.', 'digital-creatings-avif-webp-image-optimizer' ) . '</p>';
    }

    public function field_queue_enabled(): void {
        $checked = $this->settings->get( 'queue_enabled', true );
        echo '<label><input type="checkbox" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[queue_enabled]" value="1"' . checked( $checked, true, false ) . '> ';
        esc_html_e( 'Queue conversions in the background instead of during page views (recommended)', 'digital-creatings-avif-webp-image-optimizer' );
        echo '</label>';
    }

    public function field_queue_batch_size(): void {
        $max = Dcawio_Queue_Runner::max_batch_size();
        $this->number_field(
            'queue_batch_size',
            'dcawio-qbs',
            1,
            $max,
            sprintf(
                /* translators: 1: recommended batch for small VPS, 2: max setting */
                __( 'Jobs claimed per batch (one variant each; processed sequentially, not in parallel). Cron and “Process Queue” keep claiming batches until the time limit. Throughput depends mainly on time limit and CPU, not batch size. 2-core VPS: use %1$d–8 batch and 30–45s time limit; raise batch only if many jobs skip instantly (already cached). Max %2$d.', 'digital-creatings-avif-webp-image-optimizer' ),
                4,
                $max
            )
        );
    }

    public function field_queue_time_limit(): void {
        $this->number_field(
            'queue_time_limit',
            'dcawio-qtl',
            5,
            60,
            __( 'Maximum seconds to spend converting per cron run, manual “Process Queue Now” click, or page-load batch.', 'digital-creatings-avif-webp-image-optimizer' )
        );
    }

    public function field_queue_interval(): void {
        $this->number_field( 'queue_interval', 'dcawio-qi', 1, 15, __( 'How often WP-Cron processes the queue (minutes)', 'digital-creatings-avif-webp-image-optimizer' ) );
    }

    public function field_queue_shutdown_process(): void {
        $checked = $this->settings->get( 'queue_shutdown_process', true );
        echo '<label><input type="checkbox" name="' . esc_attr( Dcawio_Settings::OPTION_KEY ) . '[queue_shutdown_process]" value="1"' . checked( $checked, true, false ) . '> ';
        esc_html_e( 'Process a batch at the end of front-end requests when the queue has pending items (uses the same batch size and time limit settings)', 'digital-creatings-avif-webp-image-optimizer' );
        echo '</label>';
    }

    public function field_cloudflare_mode(): void {
        $value   = $this->settings->get( 'cloudflare_mode', 'auto' );
        $detected = class_exists( 'Dcawio_Cloudflare', false ) && Dcawio_Cloudflare::is_proxy_active();
        ?>
        <select name="<?php echo esc_attr( Dcawio_Settings::OPTION_KEY ); ?>[cloudflare_mode]">
            <option value="auto"<?php selected( $value, 'auto' ); ?>><?php esc_html_e( 'Auto — queue on page views, CDN headers when needed', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
            <option value="on"<?php selected( $value, 'on' ); ?>><?php esc_html_e( 'On — sync-convert on page views (no queue)', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
            <option value="off"<?php selected( $value, 'off' ); ?>><?php esc_html_e( 'Off — background queue only', 'digital-creatings-avif-webp-image-optimizer' ); ?></option>
        </select>
        <p class="description">
            <?php
            if ( $detected ) {
                esc_html_e( 'Cloudflare proxy detected on this request. Compatibility mode converts images during origin hits and prevents HTML caching until a page is fully optimized.', 'digital-creatings-avif-webp-image-optimizer' );
            } else {
                esc_html_e( 'Auto mode enqueues images on page views and processes them in the background. Use “On” only if you need synchronous conversion on every page hit.', 'digital-creatings-avif-webp-image-optimizer' );
            }
            ?>
        </p>
        <?php
    }

    // ── AJAX ──────────────────────────────────────────────────────────────────

    public function ajax_flush_cache(): void {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        ( new Dcawio_Converter( $this->settings ) )->flush_cache();
        wp_send_json_success(
            [
                'message' => __( 'Cache and queue flushed successfully.', 'digital-creatings-avif-webp-image-optimizer' ),
                'queue'   => ( new Dcawio_Queue_Runner( $this->settings ) )->queue_payload(),
            ]
        );
    }

    public function ajax_test_support(): void {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        wp_send_json_success( Dcawio_Converter::server_capabilities() );
    }

    public function ajax_enqueue_uploads(): void {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        if ( ! class_exists( 'Dcawio_Media_Scanner', false ) ) {
            wp_send_json_error( __( 'Media scanner is unavailable. Reinstall or update the plugin and try again.', 'digital-creatings-avif-webp-image-optimizer' ), 500 );
        }

        if ( function_exists( 'set_time_limit' ) ) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Admin bulk scan may exceed default PHP timeout.
            set_time_limit( 120 );
        }

        $step          = sanitize_key( wp_unslash( $_POST['step'] ?? 'continue' ) );
        $force_restart = ! empty( $_POST['force_restart'] );

        if (
            class_exists( 'Dcawio_Media_Scanner', false )
            && Dcawio_Media_Scanner::is_cancelled()
            && 'start' !== $step
            && ! $force_restart
        ) {
            $runner = new Dcawio_Queue_Runner( $this->settings );
            wp_send_json_success(
                [
                    'done'      => true,
                    'cancelled' => true,
                    'message'   => __( 'Bulk scan was cancelled.', 'digital-creatings-avif-webp-image-optimizer' ),
                    'queue'     => $runner->queue_payload( false ),
                ]
            );
        }

        if ( 'continue' === $step && ! get_transient( Dcawio_Media_Scanner::STATE_KEY ) ) {
            $runner = new Dcawio_Queue_Runner( $this->settings );
            wp_send_json_success(
                [
                    'done'      => true,
                    'cancelled' => true,
                    'message'   => __( 'Bulk scan already finished or was stopped.', 'digital-creatings-avif-webp-image-optimizer' ),
                    'queue'     => $runner->queue_payload( false ),
                ]
            );
        }

        $scanner = new Dcawio_Media_Scanner( $this->settings );

        if ( 'start' === $step ) {
            $result = $scanner->start_or_resume( $force_restart );
        } elseif ( 'resume' === $step ) {
            $result = $scanner->resume_paused_scan();
        } else {
            $result = $scanner->process_batch();
        }

        $runner                  = new Dcawio_Queue_Runner( $this->settings );
        $result['queue']         = $runner->queue_payload( false, true, 'active' );
        $result['script_loaded'] = true;

        wp_send_json_success( $result );
    }

    // ── Assets ────────────────────────────────────────────────────────────────

    public function enqueue_assets( string $hook ): void {
        if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
            return;
        }
        wp_enqueue_style( 'dcawio-admin', DCAWIO_URI . 'assets/css/admin.css', [], (string) filemtime( DCAWIO_DIR . 'assets/css/admin.css' ) );
        wp_enqueue_script( 'dcawio-admin', DCAWIO_URI . 'assets/js/admin.js', [ 'jquery' ], (string) filemtime( DCAWIO_DIR . 'assets/js/admin.js' ), true );
        $bulk_scan         = null;
        $initial_pipeline  = [];
        if ( class_exists( 'Dcawio_Media_Scanner', false ) ) {
            $bulk_scan = Dcawio_Media_Scanner::status_snapshot();
            $runner    = new Dcawio_Queue_Runner( $this->settings );
            $stats     = Dcawio_Queue::instance()->stats();
            $cache_n   = 0;
            if ( class_exists( 'Dcawio_Converter', false ) ) {
                $cache_n = (int) ( ( new Dcawio_Converter( $this->settings ) )->cache_live_snapshot( 1, false )['count'] ?? 0 );
            }
            $initial_pipeline = Dcawio_Media_Scanner::build_pipeline( $stats, $cache_n );
        }

        wp_localize_script( 'dcawio-admin', 'DcawioAdmin', [
            'nonce'             => wp_create_nonce( self::NONCE_ACTION ),
            'ajax_url'          => admin_url( 'admin-ajax.php' ),
            'flush_confirm'     => __( 'Flush all cached images? They regenerate on next visit.', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_poll'        => 4000,
            'queue_poll_idle'   => 10000,
            'bulk_scan'         => $bulk_scan,
            'initial_pipeline'  => $initial_pipeline,
            'flush_button'      => __( 'Flush cache & queue', 'digital-creatings-avif-webp-image-optimizer' ),
            'i18n'              => $this->admin_i18n(),
        ] );

        $js_path = DCAWIO_DIR . 'assets/js/queue-bulk.js';
        if ( is_readable( $js_path ) ) {
            wp_add_inline_script(
                'dcawio-admin',
                file_get_contents( $js_path ),
                'after'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function admin_i18n(): array {
        return [
            'processing'     => __( 'Processing…', 'digital-creatings-avif-webp-image-optimizer' ),
            'process_now'    => __( 'Process Queue Now', 'digital-creatings-avif-webp-image-optimizer' ),
            'clear_pending'  => __( 'Clear Pending', 'digital-creatings-avif-webp-image-optimizer' ),
            'stop_clear_queue' => __( 'Stop & Clear Queue', 'digital-creatings-avif-webp-image-optimizer' ),
            'stop_clear_queue_confirm' => __( 'Stop the current scan/queue and remove all queued jobs? Cached files will NOT be deleted.', 'digital-creatings-avif-webp-image-optimizer' ),
            'clear_failed'   => __( 'Clear Failed', 'digital-creatings-avif-webp-image-optimizer' ),
            'retry_failed'   => __( 'Retry Failed', 'digital-creatings-avif-webp-image-optimizer' ),
            'stat_completed' => __( 'Completed (log)', 'digital-creatings-avif-webp-image-optimizer' ),
            'stat_failed'    => __( 'Failed (log)', 'digital-creatings-avif-webp-image-optimizer' ),
            'stats_note'     => __( 'Processing shows jobs in the current batch (up to batch size). Pending and processing are live queue work. Completed and failed show the most recent 100 records kept for this screen—not total images optimised on the site.', 'digital-creatings-avif-webp-image-optimizer' ),
            'no_jobs'        => __( 'Queue is empty.', 'digital-creatings-avif-webp-image-optimizer' ),
            'status_pending' => __( 'Pending', 'digital-creatings-avif-webp-image-optimizer' ),
            'status_processing' => __( 'Processing', 'digital-creatings-avif-webp-image-optimizer' ),
            'status_done'    => __( 'Done', 'digital-creatings-avif-webp-image-optimizer' ),
            'status_failed'  => __( 'Failed', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_all'       => __( 'Queue All Files', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_scanning'  => __( 'Scanning uploads…', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_starting'  => __( 'Starting upload scan…', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: %3$d: number of media items checked so far. */
            'queue_meta'      => __( 'Checked: %3$d', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: 1: scanned count, 2: total media items, 3: progress percentage. */
            'queue_progress_meta' => __( 'Scan: %1$s / %2$s media items (%3$s%%)', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: 1: scanned count, 2: total media items, 3: progress percentage, 4: active queue size. */
            'queue_progress_simple' => __( 'Scan: %1$s / %2$s media items (%3$s%%) · Active queue: %4$s', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_paused'    => __( 'Waiting for queue capacity…', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_resuming'  => __( 'Resuming scan…', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_complete'  => __( 'All files scanned and queued.', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_stopped'   => __( 'Queue is stopped. No active processing.', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_idle'      => __( 'Queue is idle.', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_restart_hint' => __( 'Shift+click to restart scan from the beginning.', 'digital-creatings-avif-webp-image-optimizer' ),
            'live'            => __( 'Live', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: %s: last dashboard refresh time. */
            'live_updated'    => __( 'Updated %s', 'digital-creatings-avif-webp-image-optimizer' ),
            'cache_recent'    => __( 'Recently cached files', 'digital-creatings-avif-webp-image-optimizer' ),
            'queue_list'      => __( 'Queue images', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: 1: jobs shown, 2: total jobs in list. */
            'showing_jobs'    => __( 'Showing %1$d of %2$d', 'digital-creatings-avif-webp-image-optimizer' ),
            'loading_jobs'    => __( 'Loading job list…', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: %1$d: number of active jobs in the queue. */
            'active_jobs'     => __( '%1$d active in queue', 'digital-creatings-avif-webp-image-optimizer' ),
            /* translators: 1: converted count, 2: total media items, 3: progress percentage. */
            'pipeline_overall_meta' => __( 'Converted %1$s of %2$s media items (%3$s%%)', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_active'   => __( 'Active', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_pending'  => __( 'Pending', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_processing' => __( 'Processing', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_failed'   => __( 'Failed', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_done'     => __( 'Done', 'digital-creatings-avif-webp-image-optimizer' ),
            'filter_all'      => __( 'All', 'digital-creatings-avif-webp-image-optimizer' ),
            'no_cache_files'  => __( 'No cached files yet.', 'digital-creatings-avif-webp-image-optimizer' ),
        ];
    }

    // ── Page ──────────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $vars
     */
    private function include_partial( string $name, array $vars = [] ): void {
        $path = DCAWIO_DIR . 'admin/partials/' . $name . '.php';
        if ( ! is_readable( $path ) ) {
            return;
        }

        $admin = $this;
        extract( $vars, EXTR_SKIP );
        include $path;
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $caps       = Dcawio_Converter::server_capabilities();
        $converter  = new Dcawio_Converter( $this->settings );
        $cache_live = $converter->cache_live_snapshot( 30, false );
        $stats      = [
            'count' => (int) ( $cache_live['count'] ?? 0 ),
            'size'  => (int) ( $cache_live['size'] ?? 0 ),
        ];
        $im_v       = Dcawio_Converter::im_cli_version();
        $queue_data = ( new Dcawio_Queue_Runner( $this->settings ) )->queue_payload();
        $q_stats    = $queue_data['stats'];

        $page_vars = compact( 'caps', 'converter', 'cache_live', 'stats', 'im_v', 'queue_data', 'q_stats' );
        ?>
        <div class="wrap dcawio-admin-wrap">
        <h1 class="screen-reader-text"><?php esc_html_e( 'Digital Creatings AVIF WebP Image Optimizer', 'digital-creatings-avif-webp-image-optimizer' ); ?></h1>

        <div class="dcawio-header">
            <div class="dcawio-header-inner">
                <div class="dcawio-logo">
                    <span class="dcawio-logo-icon" aria-hidden="true">⚡</span>
                    <div>
                        <span class="dcawio-logo-title"><?php esc_html_e( 'Digital Creatings AVIF WebP Image Optimizer', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
                        <p><?php esc_html_e( 'Convert uploads to AVIF / WebP, serve responsive variants, and process work in the background.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                    </div>
                </div>
                <div class="dcawio-status-badges">
                    <span class="dcawio-badge <?php echo $caps['avif_any'] ? 'dcawio-badge--ok' : 'dcawio-badge--warn'; ?>">
                        <?php esc_html_e( 'AVIF', 'digital-creatings-avif-webp-image-optimizer' ); ?> <?php echo $caps['avif_any'] ? '✓' : '✗'; ?>
                    </span>
                    <span class="dcawio-badge <?php echo $caps['webp_any'] ? 'dcawio-badge--ok' : 'dcawio-badge--warn'; ?>">
                        <?php esc_html_e( 'WebP', 'digital-creatings-avif-webp-image-optimizer' ); ?> <?php echo $caps['webp_any'] ? '✓' : '✗'; ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="dcawio-notices-container"></div>

        <nav class="dcawio-tabs" aria-label="<?php esc_attr_e( 'Image Optimizer sections', 'digital-creatings-avif-webp-image-optimizer' ); ?>">
            <button type="button" class="dcawio-tab is-active" data-dcawio-tab="dashboard" aria-selected="true">
                <?php esc_html_e( 'Dashboard', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            </button>
            <button type="button" class="dcawio-tab" data-dcawio-tab="settings" aria-selected="false">
                <?php esc_html_e( 'Settings', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            </button>
            <button type="button" class="dcawio-tab" data-dcawio-tab="help" aria-selected="false">
                <?php esc_html_e( 'Server & Help', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            </button>
        </nav>

        <div class="dcawio-main">

        <div class="dcawio-tab-panel is-active" id="dcawio-tab-dashboard" data-dcawio-panel="dashboard">
        <?php $this->include_partial( 'tab-dashboard', $page_vars ); ?>
        </div>

        <div class="dcawio-tab-panel" id="dcawio-tab-settings" data-dcawio-panel="settings" hidden>
        <?php $this->include_partial( 'tab-settings', $page_vars ); ?>
        </div>

        <div class="dcawio-tab-panel" id="dcawio-tab-help" data-dcawio-panel="help" hidden>
        <?php $this->include_partial( 'tab-help', $page_vars ); ?>
        </div>

        </div><!-- .dcawio-main -->
        </div><!-- .dcawio-admin-wrap -->
        <?php
    }

    private function render_panel_intro( string $text ): void {
        echo '<p class="dcawio-panel-intro">' . esc_html( $text ) . '</p>';
    }

    /**
     * Renders settings fields for a section as aligned rows.
     *
     * @param string               $section_id Settings section id.
     * @param list<string>|null    $only       Optional field ids to include.
     * @param list<string>|null    $exclude    Optional field ids to skip.
     * @param string               $layout     Row layout: inline, stacked, checkbox, wide.
     */
    public function render_settings_section( string $section_id, ?array $only = null, ?array $exclude = null, string $layout = 'inline' ): void {
        global $wp_settings_fields;

        if ( empty( $wp_settings_fields[ self::PAGE_SLUG ][ $section_id ] ) ) {
            return;
        }

        $row_class = 'dcawio-field-row dcawio-field-row--' . sanitize_html_class( $layout );

        echo '<div class="dcawio-field-list">';
        foreach ( (array) $wp_settings_fields[ self::PAGE_SLUG ][ $section_id ] as $field ) {
            $id = (string) ( $field['id'] ?? '' );
            if ( null !== $only && ! in_array( $id, $only, true ) ) {
                continue;
            }
            if ( null !== $exclude && in_array( $id, $exclude, true ) ) {
                continue;
            }
            if ( in_array( $id, [ 'desktop_quality', 'mobile_quality' ], true ) ) {
                continue;
            }

            echo '<div class="' . esc_attr( $row_class ) . '">';
            if ( 'checkbox' !== $layout ) {
                echo '<div class="dcawio-field-row__label"><label for="' . esc_attr( $this->field_id_for( $id ) ) . '">';
                echo esc_html( $field['title'] );
                echo '</label></div>';
            }
            echo '<div class="dcawio-field-row__control">';
            call_user_func( $field['callback'], $field['args'] );
            echo '</div></div>';
        }
        echo '</div>';
    }

    /**
     * Quality slider + hidden number input (synced by admin.js).
     */
    public function render_quality_row( string $device ): void {
        $is_mobile   = 'mobile' === $device;
        $key         = $is_mobile ? 'mobile_quality' : 'desktop_quality';
        $input_id    = $is_mobile ? 'dcawio-mq' : 'dcawio-dq';
        $range_id    = $is_mobile ? 'dcawio-mobile-quality-range' : 'dcawio-desktop-quality-range';
        $val_id      = $is_mobile ? 'dcawio-mobile-quality-val' : 'dcawio-desktop-quality-val';
        $default     = $is_mobile ? 75 : 82;
        $value       = (int) $this->settings->get( $key, $default );
        $hint        = $is_mobile
            ? __( 'Recommended: 70–80. Lower = smaller files.', 'digital-creatings-avif-webp-image-optimizer' )
            : __( 'Recommended: 80–90. Lower = smaller files.', 'digital-creatings-avif-webp-image-optimizer' );
        ?>
        <div class="dcawio-field-row dcawio-field-row--stacked">
            <div class="dcawio-field-row__label">
                <label for="<?php echo esc_attr( $range_id ); ?>"><?php esc_html_e( 'Quality', 'digital-creatings-avif-webp-image-optimizer' ); ?></label>
            </div>
            <div class="dcawio-field-row__control">
                <div class="dcawio-visually-hidden" aria-hidden="true">
                    <?php
                    printf(
                        '<input type="number" id="%1$s" name="%2$s[%3$s]" value="%4$d" min="1" max="100" tabindex="-1">',
                        esc_attr( $input_id ),
                        esc_attr( Dcawio_Settings::OPTION_KEY ),
                        esc_attr( $key ),
                        absint( $value )
                    );
                    ?>
                </div>
                <div class="dcawio-slider-wrap">
                    <input type="range" id="<?php echo esc_attr( $range_id ); ?>" min="1" max="100" value="<?php echo esc_attr( (string) $value ); ?>">
                    <span class="dcawio-slider-value" id="<?php echo esc_attr( $val_id ); ?>"><?php echo esc_html( (string) $value ); ?></span>
                </div>
                <p class="description"><?php echo esc_html( $hint ); ?></p>
            </div>
        </div>
        <?php
    }

    private function field_id_for( string $key ): string {
        $map = [
            'format'              => 'dcawio-format',
            'desktop_quality'     => 'dcawio-dq',
            'desktop_max_width'   => 'dcawio-dmw',
            'mobile_quality'      => 'dcawio-mq',
            'mobile_max_width'    => 'dcawio-mmw',
            'mobile_breakpoint'   => 'dcawio-mb',
            'excluded_paths'      => 'dcawio-excluded-paths',
            'queue_batch_size'    => 'dcawio-qbs',
            'queue_time_limit'    => 'dcawio-qtl',
            'queue_interval'      => 'dcawio-qi',
        ];

        return $map[ $key ] ?? 'dcawio-field-' . $key;
    }


    // ── Helper: capability row ────────────────────────────────────────────────

    /**
     * @param list<array<string, mixed>> $jobs
     */
    public function render_queue_rows( array $jobs ): void {
        if ( empty( $jobs ) ) {
            echo '<tr class="dcawio-queue-empty"><td colspan="7">' . esc_html__( 'Queue is empty.', 'digital-creatings-avif-webp-image-optimizer' ) . '</td></tr>';
            return;
        }

        foreach ( $jobs as $job ) {
            $status  = (string) ( $job['status'] ?? 'pending' );
            $updated = ! empty( $job['updated'] ) ? wp_date( 'M j, g:i a', (int) $job['updated'] ) : '—';
            $error   = ! empty( $job['error'] ) ? (string) $job['error'] : '';
            $thumb   = (string) ( $job['thumb_url'] ?? '' );
            ?>
            <tr>
                <td class="dcawio-col-thumb">
                    <?php if ( $thumb ) : ?>
                        <img src="<?php echo esc_url( $thumb ); ?>" alt="" class="dcawio-thumb" loading="lazy" width="48" height="48">
                    <?php endif; ?>
                </td>
                <td class="dcawio-queue-file"<?php echo $error ? ' title="' . esc_attr( $error ) . '"' : ''; ?>>
                    <strong><?php echo esc_html( (string) ( $job['basename'] ?? '' ) ); ?></strong>
                    <?php if ( ! empty( $job['path_label'] ) ) : ?>
                        <span class="dcawio-path-label"><?php echo esc_html( (string) $job['path_label'] ); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( strtoupper( (string) ( $job['format'] ?? '' ) ) ); ?></td>
                <td><?php echo esc_html( (string) ( $job['device'] ?? '' ) ); ?></td>
                <td><span class="dcawio-queue-status dcawio-queue-status--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
                <td><?php echo absint( (int) ( $job['attempts'] ?? 0 ) ); ?></td>
                <td><?php echo esc_html( $updated ); ?></td>
            </tr>
            <?php
        }
    }

    /**
     * @param list<array<string, mixed>> $files
     */
    public function render_cache_file_rows( array $files ): void {
        if ( empty( $files ) ) {
            echo '<tr class="dcawio-cache-empty"><td colspan="6">' . esc_html__( 'No cached files yet.', 'digital-creatings-avif-webp-image-optimizer' ) . '</td></tr>';
            return;
        }

        foreach ( $files as $file ) {
            $url = (string) ( $file['url'] ?? '' );
            ?>
            <tr>
                <td class="dcawio-col-thumb">
                    <?php if ( $url ) : ?>
                        <img src="<?php echo esc_url( $url ); ?>" alt="" class="dcawio-thumb" loading="lazy" width="48" height="48">
                    <?php endif; ?>
                </td>
                <td class="dcawio-queue-file">
                    <strong><?php echo esc_html( (string) ( $file['basename'] ?? '' ) ); ?></strong>
                    <?php if ( ! empty( $file['relative'] ) ) : ?>
                        <span class="dcawio-path-label"><?php echo esc_html( (string) $file['relative'] ); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( strtoupper( (string) ( $file['format'] ?? '' ) ) ); ?></td>
                <td><?php echo esc_html( (string) ( $file['device'] ?? '' ) ); ?></td>
                <td><?php echo esc_html( (string) ( $file['size_label'] ?? '' ) ); ?></td>
                <td><?php echo esc_html( (string) ( $file['mtime_label'] ?? '' ) ); ?></td>
            </tr>
            <?php
        }
    }

    /**
     * Dashboard notice: format readiness, missing server pieces, and support contact.
     *
     * @param array<string, bool> $caps
     * @param string|false        $im_v
     */
    public function render_dashboard_server_status( array $caps, $im_v ): void {
        $issues   = $this->server_capability_issues( $caps, $im_v );
        $all_ok   = $caps['avif_any'] && $caps['webp_any'];
        $mailto   = 'mailto:' . self::SUPPORT_EMAIL . '?subject=' . rawurlencode(
            __( 'AVIF/WebP server setup help', 'digital-creatings-avif-webp-image-optimizer' )
        ) . '&body=' . rawurlencode(
            sprintf(
                /* translators: %s: site URL */
                __( "Hi,\n\nI need help enabling AVIF/WebP image conversion on my server for:\n%s\n\n", 'digital-creatings-avif-webp-image-optimizer' ),
                home_url()
            )
        );
        ?>
        <section class="dcawio-server-status <?php echo $all_ok ? 'dcawio-server-status--ok' : 'dcawio-server-status--warn'; ?>" aria-labelledby="dcawio-server-status-title">
            <header class="dcawio-server-status__header">
                <h2 id="dcawio-server-status-title" class="dcawio-server-status__title"><?php esc_html_e( 'Server status', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
                <p class="dcawio-server-status__intro"><?php esc_html_e( 'These checks match the AVIF and WebP badges in the top bar. Fix anything marked “Not ready” before expecting conversions to work.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </header>

            <div class="dcawio-server-status__formats" role="list">
                <div class="dcawio-server-status__format <?php echo $caps['avif_any'] ? 'is-ready' : 'is-missing'; ?>" role="listitem">
                    <span class="dcawio-server-status__format-icon" aria-hidden="true"><?php echo $caps['avif_any'] ? '✓' : '✗'; ?></span>
                    <div>
                        <strong><?php esc_html_e( 'AVIF', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
                        <span class="dcawio-server-status__format-label">
                            <?php
                            echo $caps['avif_any']
                                ? esc_html__( 'Ready — server can create AVIF files', 'digital-creatings-avif-webp-image-optimizer' )
                                : esc_html__( 'Not ready — AVIF is not configured on this server', 'digital-creatings-avif-webp-image-optimizer' );
                            ?>
                        </span>
                    </div>
                </div>
                <div class="dcawio-server-status__format <?php echo $caps['webp_any'] ? 'is-ready' : 'is-missing'; ?>" role="listitem">
                    <span class="dcawio-server-status__format-icon" aria-hidden="true"><?php echo $caps['webp_any'] ? '✓' : '✗'; ?></span>
                    <div>
                        <strong><?php esc_html_e( 'WebP', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
                        <span class="dcawio-server-status__format-label">
                            <?php
                            echo $caps['webp_any']
                                ? esc_html__( 'Ready — server can create WebP files', 'digital-creatings-avif-webp-image-optimizer' )
                                : esc_html__( 'Not ready — WebP is not configured on this server', 'digital-creatings-avif-webp-image-optimizer' );
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <?php if ( $issues ) : ?>
                <div class="dcawio-server-status__issues">
                    <h3 class="dcawio-server-status__issues-title"><?php esc_html_e( 'What is not working', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                    <ul class="dcawio-server-status__issues-list">
                        <?php foreach ( $issues as $issue ) : ?>
                            <li>
                                <strong><?php echo esc_html( $issue['label'] ); ?></strong>
                                <?php if ( ! empty( $issue['hint'] ) ) : ?>
                                    <span><?php echo esc_html( $issue['hint'] ); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="dcawio-server-status__support">
                    <p><?php esc_html_e( 'Most hosts do not ship AVIF enabled by default. PHP extensions, ImageMagick, and server policy files must be configured on the server — not only in WordPress.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                    <div class="dcawio-server-status__support-actions">
                        <a class="button button-primary" href="<?php echo esc_url( $mailto ); ?>"><?php esc_html_e( 'Email Digital Creatings for setup help', 'digital-creatings-avif-webp-image-optimizer' ); ?></a>
                        <button type="button" class="button button-secondary" data-dcawio-goto-tab="help"><?php esc_html_e( 'Open server guide', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
                    </div>
                    <p class="dcawio-server-status__support-email">
                        <?php
                        printf(
                            /* translators: %s: support email address */
                            esc_html__( 'Support: %s', 'digital-creatings-avif-webp-image-optimizer' ),
                            esc_html( self::SUPPORT_EMAIL )
                        );
                        ?>
                    </p>
                </div>
            <?php else : ?>
                <p class="dcawio-server-status__ok-note"><?php esc_html_e( 'Your server can produce both formats. Continue with Quick start below.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param array<string, bool> $caps
     * @param string|false        $im_v
     * @return list<array{label: string, hint: string}>
     */
    private function server_capability_issues( array $caps, $im_v ): array {
        $issues = [];

        if ( ! $caps['gd_loaded'] ) {
            $issues[] = [
                'label' => __( 'GD extension', 'digital-creatings-avif-webp-image-optimizer' ),
                'hint'  => __( 'PHP GD is not loaded — install or enable the gd extension.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        if ( ! $caps['webp_any'] ) {
            if ( ! $caps['gd_webp'] ) {
                $issues[] = [
                    'label' => __( 'WebP via GD', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => __( 'Recompile PHP with WebP support or use Imagick/WebP CLI instead.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
            if ( ! $caps['im_ext_webp'] ) {
                $issues[] = [
                    'label' => __( 'WebP via Imagick', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => $caps['im_ext']
                        ? __( 'php-imagick is installed but WebP format is missing.', 'digital-creatings-avif-webp-image-optimizer' )
                        : __( 'Install php-imagick for WebP conversion.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
            if ( ! $caps['im_cli_webp'] ) {
                $issues[] = [
                    'label' => __( 'WebP via ImageMagick CLI', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => $im_v
                        ? __( 'ImageMagick CLI is present but WebP is not listed in supported formats.', 'digital-creatings-avif-webp-image-optimizer' )
                        : __( 'Install imagemagick and ensure exec() is allowed.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
        }

        if ( ! $caps['avif_any'] ) {
            if ( ! $caps['gd_avif'] ) {
                $issues[] = [
                    'label' => __( 'AVIF via GD', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => __( 'Requires PHP 8.1+ and GD built with libavif.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
            if ( ! $caps['im_ext_avif'] ) {
                $issues[] = [
                    'label' => __( 'AVIF via Imagick', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => $caps['im_ext']
                        ? __( 'ImageMagick needs libheif/libavif — common on unmanaged VPS hosts.', 'digital-creatings-avif-webp-image-optimizer' )
                        : __( 'Install php-imagick, then add AVIF support to ImageMagick.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
            if ( ! $caps['im_cli_avif'] ) {
                $issues[] = [
                    'label' => __( 'AVIF via ImageMagick CLI', 'digital-creatings-avif-webp-image-optimizer' ),
                    'hint'  => $im_v
                        ? __( 'Run convert -list format | grep -i avif — rebuild ImageMagick with libheif if missing.', 'digital-creatings-avif-webp-image-optimizer' )
                        : __( 'Install the imagemagick package and allow exec() in php.ini.', 'digital-creatings-avif-webp-image-optimizer' ),
                ];
            }
        }

        if ( ! $caps['exec_enabled'] && ( ! $caps['im_cli_avif'] || ! $caps['im_cli_webp'] ) ) {
            $issues[] = [
                'label' => __( 'exec() disabled', 'digital-creatings-avif-webp-image-optimizer' ),
                'hint'  => __( 'PHP exec() is in disable_functions — CLI ImageMagick conversion cannot run.', 'digital-creatings-avif-webp-image-optimizer' ),
            ];
        }

        return $issues;
    }

    public function cap_row( string $label, bool $ok, string $hint ): void {
        $cls = $ok ? 'dcawio-cap--ok' : 'dcawio-cap--fail';
        echo '<div class="dcawio-cap ' . esc_attr( $cls ) . '">';
        if ( $ok ) {
            echo '<span class="dcawio-cap-ok">✓</span> ';
        } else {
            echo '<span class="dcawio-cap-fail">✗</span> ';
        }
        echo '<strong>' . esc_html( $label ) . '</strong>';
        if ( $hint ) {
            echo ' <span class="dcawio-cap__hint">' . esc_html( $hint ) . '</span>';
        }
        echo '</div>';
    }
}
