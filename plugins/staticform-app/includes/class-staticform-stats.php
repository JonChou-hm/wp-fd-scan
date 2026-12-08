<?php
/**
 * Cached counters and a bounded, background index of published form embeds.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Stats {
    const INDEX_HOOK = 'staticform_index_embeds';
    const COUNTS_HOOK = 'staticform_refresh_counts';
    const BATCH_SIZE = 50;
    const OPTIONS = [ 'staticform_embed_index', 'staticform_embed_scan', 'staticform_embed_revision', 'staticform_stats_snapshot' ];

    public static function register() {
        add_action( self::INDEX_HOOK, [ __CLASS__, 'index_batch' ] );
        add_action( self::COUNTS_HOOK, [ __CLASS__, 'refresh' ] );
        add_action( 'save_post', [ __CLASS__, 'post_changed' ], 10, 3 );
        add_action( 'deleted_post', [ __CLASS__, 'invalidate' ] );
        foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
            add_action( $hook, [ __CLASS__, 'meta_changed' ], 10, 4 );
        }
        add_action( 'added_option', [ __CLASS__, 'option_changed' ] );
        add_action( 'updated_option', [ __CLASS__, 'option_changed' ] );
        add_action( 'deleted_option', [ __CLASS__, 'option_changed' ] );
    }

    private static function schedule( $hook ) {
        if ( ! wp_next_scheduled( $hook ) ) {
            wp_schedule_single_event( time() + 1, $hook );
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::INDEX_HOOK );
        wp_clear_scheduled_hook( self::COUNTS_HOOK );
        delete_option( 'staticform_embed_scan' );
    }

    public static function invalidate() {
        update_option( 'staticform_embed_revision', uniqid( '', true ), false );
        delete_option( 'staticform_embed_scan' );
        delete_transient( self::cache_key() );
        if ( ( new StaticForm_API_Key_Auth() )->is_authenticated() ) {
            self::schedule( self::INDEX_HOOK );
        }
    }

    public static function post_changed( $post_id, $post, $update ) {
        if ( wp_is_post_revision( $post_id ) || $post->post_status === 'auto-draft' ) return;
        self::invalidate();
    }

    public static function meta_changed( $meta_id, $post_id, $key, $value ) {
        if ( $key === '_elementor_data' ) self::invalidate();
    }

    public static function option_changed( $option ) {
        if ( $option === 'staticform_api_key' || $option === StaticForm_Forms_Storage::OPTION_KEY ) {
            self::invalidate();
        }
    }

    private static function cache_key() {
        return 'staticform_stats_' . StaticForm_API_Key_Auth::cache_scope();
    }

    private static function index_ready() {
        $index = get_option( 'staticform_embed_index', [] );
        return isset( $index['revision'] ) && $index['revision'] === get_option( 'staticform_embed_revision', '' );
    }

    private static function form_ids() {
        $index = get_option( 'staticform_embed_index', [] );
        $ids = $index['ids'] ?? [];
        foreach ( StaticForm_Forms_Storage::all() as $config ) {
            $ids[] = $config['sf_form_id'] ?? '';
        }
        return array_values( array_unique( array_filter( $ids ) ) );
    }

    public static function read() {
        $empty = [ 'unread' => null, 'inbox_total' => null, 'spam_unread' => null, 'spam_total' => null, 'per_form' => [] ];
        if ( ! ( new StaticForm_API_Key_Auth() )->is_authenticated() ) return $empty;
        $ready = self::index_ready();
        $cached = get_transient( self::cache_key() );
        if ( $ready && is_array( $cached ) ) return $cached;

        self::schedule( $ready ? self::COUNTS_HOOK : self::INDEX_HOOK );
        $snapshot = get_option( 'staticform_stats_snapshot', [] );
        $stats = ( $snapshot['scope'] ?? '' ) === StaticForm_API_Key_Auth::cache_scope() ? $snapshot['stats'] : $empty;
        $stats['refresh_pending'] = true;
        return $stats;
    }

    public static function refresh() {
        if ( ! ( new StaticForm_API_Key_Auth() )->is_authenticated() ) return self::read();
        if ( ! self::index_ready() ) return self::read();
        $scope = StaticForm_API_Key_Auth::cache_scope();
        $revision = get_option( 'staticform_embed_revision', '' );
        $stats = ( new StaticForm_API() )->get_submission_stats( self::form_ids() );
        // A reconnect or edit during the request must not publish old results.
        if ( $scope !== StaticForm_API_Key_Auth::cache_scope() || $revision !== get_option( 'staticform_embed_revision', '' ) ) {
            return self::read();
        }
        update_option( 'staticform_stats_snapshot', [ 'scope' => $scope, 'stats' => $stats ], false );
        set_transient( self::cache_key(), $stats, ( $stats['unread'] === null ? 1 : 5 ) * MINUTE_IN_SECONDS );
        return $stats;
    }

    public static function index_batch() {
        if ( ! ( new StaticForm_API_Key_Auth() )->is_authenticated() || self::index_ready() ) return;
        $revision = get_option( 'staticform_embed_revision', '' );
        $scan = get_option( 'staticform_embed_scan', [ 'offset' => 0, 'ids' => [] ] );
        $ids = $scan['ids'];
        $posts = get_posts( [
            'post_type' => 'any', 'post_status' => 'publish', 'fields' => 'ids',
            'numberposts' => self::BATCH_SIZE, 'offset' => $scan['offset'],
            'orderby' => 'ID', 'order' => 'ASC',
        ] );
        foreach ( $posts as $post_id ) {
            $post = get_post( $post_id );
            if ( ! $post || $post->post_status !== 'publish' ) continue;
            self::collect_blocks( parse_blocks( $post->post_content ), $ids );
            // Direct form-ID shortcodes need no saved config.
            if ( preg_match_all( '/' . get_shortcode_regex( [ 'staticform-app' ] ) . '/s', $post->post_content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    if ( $match[1] === '[' && $match[6] === ']' ) continue;
                    $attrs = shortcode_parse_atts( $match[3] );
                    $id = is_array( $attrs ) ? ( $attrs['id'] ?? '' ) : '';
                    $config = StaticForm_Forms_Storage::get( $id );
                    $ids[] = $config['sf_form_id'] ?? sanitize_text_field( $id );
                }
            }
            $data = json_decode( get_post_meta( $post_id, '_elementor_data', true ), true );
            if ( is_array( $data ) ) self::collect_elementor( $data, $ids );
        }
        if ( $revision !== get_option( 'staticform_embed_revision', '' ) ) return;
        $ids = array_values( array_unique( array_filter( $ids ) ) );
        if ( count( $posts ) === self::BATCH_SIZE ) {
            update_option( 'staticform_embed_scan', [ 'offset' => $scan['offset'] + self::BATCH_SIZE, 'ids' => $ids ], false );
            self::schedule( self::INDEX_HOOK );
            return;
        }
        update_option( 'staticform_embed_index', [ 'revision' => $revision, 'ids' => $ids ], false );
        delete_option( 'staticform_embed_scan' );
        self::schedule( self::COUNTS_HOOK );
    }

    private static function collect_blocks( array $blocks, array &$ids ) {
        foreach ( $blocks as $block ) {
            if ( ( $block['blockName'] ?? '' ) === 'staticform/form-embed' ) {
                $ids[] = sanitize_text_field( $block['attrs']['formId'] ?? '' );
            }
            if ( ! empty( $block['innerBlocks'] ) ) self::collect_blocks( $block['innerBlocks'], $ids );
        }
    }

    private static function collect_elementor( array $elements, array &$ids ) {
        foreach ( $elements as $element ) {
            if ( ( $element['widgetType'] ?? '' ) === 'staticform_form' ) {
                $ids[] = sanitize_text_field( $element['settings']['form_id'] ?? '' );
            }
            if ( ! empty( $element['elements'] ) ) self::collect_elementor( $element['elements'], $ids );
        }
    }
}
