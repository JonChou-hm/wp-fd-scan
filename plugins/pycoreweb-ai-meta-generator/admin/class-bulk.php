<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Bulk {
    public function __construct() {
        add_action( 'wp_ajax_aiseometa_get_queue',   [ $this, 'ajax_get_queue' ] );
        add_action( 'wp_ajax_aiseometa_bulk_single', [ $this, 'ajax_bulk_single' ] );
    }

    public function render_page() { ?>
        <div class="wrap aiseometa-wrap">
            <h1>⚡ <?php esc_html_e( 'Bulk SEO Meta Generator', 'pycoreweb-ai-meta-generator' ); ?></h1>
            <p><?php esc_html_e( 'Generates AI meta, OG tags, and schema for all posts missing them. Processes one at a time to stay reliable.', 'pycoreweb-ai-meta-generator' ); ?></p>

            <div id="smbulk-status" class="notice notice-info" style="padding:10px"><p>Loading queue…</p></div>

            <div id="smbulk-prog-wrap" style="display:none;margin:15px 0">
                <div class="aism-progress-wrap"><div id="smbulk-bar" class="aism-progress-bar" style="width:0%"></div></div>
                <p id="smbulk-label" style="margin-top:6px;font-size:13px;color:#555"></p>
            </div>

            <div style="margin:15px 0;display:flex;gap:10px">
                <button id="smbulk-start" class="button button-primary button-hero" disabled>Start Bulk Generation</button>
                <button id="smbulk-pause" class="button button-secondary button-hero" style="display:none">Pause</button>
            </div>

            <table id="smbulk-log" class="wp-list-table widefat fixed striped" style="display:none">
                <thead><tr>
                    <th>Post</th><th width="100">Type</th><th width="80">Status</th><th>Generated Title</th>
                </tr></thead>
                <tbody id="smbulk-log-body"></tbody>
            </table>
        </div>

    <?php }

    public function ajax_get_queue() {
        check_ajax_referer( 'aiseometa_nonce_action', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

        $pts = array_values( array_filter( array_map( 'sanitize_key', (array) get_option( 'aiseometa_post_types', [ 'post', 'page' ] ) ) ) );
        if ( ! $pts ) wp_send_json_success( [] );

        // Published posts that have no generated meta title yet.
        $query = new WP_Query( [
            'post_type'              => $pts,
            'post_status'            => 'publish',
            'posts_per_page'         => 500,
            'orderby'                => 'date',
            'order'                  => 'DESC',
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'relation' => 'OR',
                [
                    'key'     => '_aiseometa_title',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => '_aiseometa_title',
                    'value'   => '',
                    'compare' => '=',
                ],
            ],
        ] );
        $posts = $query->posts;

        wp_send_json_success( array_map( fn($p) => [
            'ID'        => (int) $p->ID,
            'title'     => $p->post_title,
            'post_type' => $p->post_type,
            'edit_url'  => get_edit_post_link( $p->ID, 'raw' ),
        ], $posts ));
    }

    public function ajax_bulk_single() {
        check_ajax_referer( 'aiseometa_nonce_action', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Permission denied.' );

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error( 'Permission denied.' );
        $client  = new PyCoreWeb_AI_Meta_API_Client();
        $result  = $client->generate( $post_id, 'all' );

        if ( is_wp_error( $result ) ) wp_send_json_error( $result->get_error_message() );
        wp_send_json_success( PyCoreWeb_AI_Meta_Generator::save_meta( $post_id, (array) $result ) );
    }
}
