<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Generator {

    public function __construct() {
        add_action( 'add_meta_boxes',               [ $this, 'register_meta_box' ] );
        add_action( 'admin_enqueue_scripts',         [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_aiseometa_generate', [ $this, 'ajax_generate' ] );
        add_action( 'wp_ajax_aiseometa_alt_text', [ $this, 'ajax_alt_text' ] );
        add_action( 'wp_ajax_aiseometa_save_manual', [ $this, 'ajax_save_manual' ] );
        add_action( 'save_post',                    [ $this, 'maybe_auto_generate' ], 20, 2 );
        add_action( 'aiseometa_async_generate',   [ $this, 'async_generate' ] );
    }

    // ── Meta box ─────────────────────────────────────────────────────
    public function register_meta_box() {
        $pts = (array) get_option( 'aiseometa_post_types', [ 'post', 'page' ] );
        foreach ( $pts as $pt ) {
            add_meta_box( 'aiseometa_box', '✨ PyCoreWeb AI Meta Generator',
                [ $this, 'render_meta_box' ], $pt, 'side', 'high' );
        }
    }

    public function render_meta_box( WP_Post $post ) {
        wp_nonce_field( 'aiseometa_nonce_action', 'aiseometa_nonce' );
        $client     = new PyCoreWeb_AI_Meta_API_Client();
        $has_key    = $client->has_key();
        $saved_title = get_post_meta( $post->ID, '_aiseometa_title', true );
        $saved_desc  = get_post_meta( $post->ID, '_aiseometa_desc',  true );
        $last_gen    = get_post_meta( $post->ID, '_aiseometa_generated_at', true );
        ?>
        <div id="aiseometa-box" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
        <?php if ( ! $has_key ) : ?>
            <div class="aism-notice error">
                <?php esc_html_e( 'No API key set.', 'pycoreweb-ai-meta-generator' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=pycoreweb-ai-meta-settings' ) ); ?>">
                    <?php esc_html_e( 'Add it here →', 'pycoreweb-ai-meta-generator' ); ?></a>
            </div>
        <?php else : ?>
            <button type="button" id="aism-gen-btn" class="button button-primary aism-full-btn">
                <span class="dashicons dashicons-superhero-alt"></span>
                <?php esc_html_e( 'Generate All SEO Fields', 'pycoreweb-ai-meta-generator' ); ?>
            </button>

            <div id="aism-spinner" style="display:none;text-align:center;padding:10px">
                <span class="spinner is-active" style="float:none"></span>
                <p style="margin:5px 0;color:#666;font-size:12px"><?php esc_html_e( 'Claude is writing…', 'pycoreweb-ai-meta-generator' ); ?></p>
            </div>

            <div id="aism-result" style="display:none;margin-top:10px">
                <div class="aism-field">
                    <label><strong><?php esc_html_e( 'Meta Title', 'pycoreweb-ai-meta-generator' ); ?></strong>
                    <span class="aism-chars" id="aism-title-chars">0/60</span></label>
                    <textarea id="aism-title" class="aism-ta" maxlength="70" rows="2"></textarea>
                </div>
                <div class="aism-field">
                    <label><strong><?php esc_html_e( 'Meta Description', 'pycoreweb-ai-meta-generator' ); ?></strong>
                    <span class="aism-chars" id="aism-desc-chars">0/160</span></label>
                    <textarea id="aism-desc" class="aism-ta" maxlength="170" rows="3"></textarea>
                </div>
                <div class="aism-field">
                    <label><strong><?php esc_html_e( 'OG Title', 'pycoreweb-ai-meta-generator' ); ?></strong></label>
                    <textarea id="aism-og-title" class="aism-ta" rows="2"></textarea>
                </div>
                <div class="aism-field">
                    <label><strong><?php esc_html_e( 'OG Description', 'pycoreweb-ai-meta-generator' ); ?></strong></label>
                    <textarea id="aism-og-desc" class="aism-ta" rows="2"></textarea>
                </div>
                <button type="button" id="aism-save-btn" class="button aism-full-btn" style="margin-top:6px">
                    <?php esc_html_e( '✓ Save to Post', 'pycoreweb-ai-meta-generator' ); ?>
                </button>
            </div>

            <?php if ( $saved_title ) : ?>
            <div class="aism-saved" id="aism-saved-wrap">
                <p class="aism-saved-label">✓ <?php esc_html_e( 'Saved SEO data', 'pycoreweb-ai-meta-generator' ); ?></p>
                <p class="aism-saved-item"><strong>Title:</strong> <?php echo esc_html( $saved_title ); ?></p>
                <?php if ( $saved_desc ) : ?>
                <p class="aism-saved-item"><strong>Desc:</strong> <?php echo esc_html( mb_substr( $saved_desc, 0, 80 ) . '…' ); ?></p>
                <?php endif; ?>
                <?php if ( $last_gen ) : ?>
                <p class="aism-saved-ts"><?php echo esc_html( human_time_diff( $last_gen ) . ' ago' ); ?></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div id="aism-error" class="aism-notice error" style="display:none"></div>

            <div class="aism-footer">
                <a href="https://aiseometa.com/dashboard" target="_blank">
                    <?php esc_html_e( 'View credits & plan →', 'pycoreweb-ai-meta-generator' ); ?></a>
            </div>
        <?php endif; ?>
        </div>
        <?php
    }

    // ── Assets ────────────────────────────────────────────────────────
    public function enqueue_assets( string $hook ) {
        global $post;
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) return;

        wp_enqueue_style( 'aiseometa', PYCOREWEB_AI_META_URL . 'admin/assets/css/admin.css', [], PYCOREWEB_AI_META_VERSION );
        wp_enqueue_script( 'aiseometa', PYCOREWEB_AI_META_URL . 'admin/assets/js/admin.js', [ 'jquery' ], PYCOREWEB_AI_META_VERSION, true );
        wp_localize_script( 'aiseometa', 'aiSeoMeta', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'aiseometa_nonce_action' ),
            'post_id'  => $post ? $post->ID : 0,
        ]);
    }

    // ── AJAX: generate meta ───────────────────────────────────────────
    public function ajax_generate() {
        check_ajax_referer( 'aiseometa_nonce_action', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id ) wp_send_json_error( 'Invalid post ID.' );
        if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error( 'Permission denied.' );

        $client = new PyCoreWeb_AI_Meta_API_Client();
        $result = $client->generate( $post_id, 'all' );

        if ( is_wp_error( $result ) ) wp_send_json_error( $result->get_error_message() );

        $saved = self::save_meta( $post_id, (array) $result );
        wp_send_json_success( $saved );
    }

    // ── AJAX: save edited values from the meta box ────────────────────
    public function ajax_save_manual() {
        check_ajax_referer( 'aiseometa_nonce_action', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! $post_id ) wp_send_json_error( 'Invalid post ID.' );
        if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error( 'Permission denied.' );

        $data = [
            'meta_title' => isset( $_POST['meta_title'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_title'] ) ) : '',
            'meta_desc'  => isset( $_POST['meta_desc'] )  ? sanitize_textarea_field( wp_unslash( $_POST['meta_desc'] ) ) : '',
            'og_title'   => isset( $_POST['og_title'] )   ? sanitize_text_field( wp_unslash( $_POST['og_title'] ) ) : '',
            'og_desc'    => isset( $_POST['og_desc'] )    ? sanitize_textarea_field( wp_unslash( $_POST['og_desc'] ) ) : '',
        ];
        // Keep the previously generated schema.
        $data['schema_json'] = get_post_meta( $post_id, '_aiseometa_schema', true );

        wp_send_json_success( self::save_meta( $post_id, $data, false ) );
    }

    // ── AJAX: alt text ────────────────────────────────────────────────
    public function ajax_alt_text() {
        check_ajax_referer( 'aiseometa_nonce_action', 'nonce' );
        if ( ! current_user_can( 'upload_files' ) ) wp_send_json_error( 'Permission denied.' );

        $attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
        if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) wp_send_json_error( 'Permission denied.' );
        $client        = new PyCoreWeb_AI_Meta_API_Client();
        $result        = $client->generate_alt_text( $attachment_id );

        if ( is_wp_error( $result ) ) wp_send_json_error( $result->get_error_message() );

        update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $result['alt_text'] ) );
        wp_send_json_success( $result );
    }

    // ── Auto-generate on publish ──────────────────────────────────────
    public function maybe_auto_generate( int $post_id, WP_Post $post ) {
        if ( ! get_option( 'aiseometa_auto_generate' ) )      return;
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )    return;
        if ( wp_is_post_revision( $post_id ) )                   return;
        if ( $post->post_status !== 'publish' )                  return;

        $allowed = (array) get_option( 'aiseometa_post_types', [ 'post', 'page' ] );
        if ( ! in_array( $post->post_type, $allowed, true ) )   return;

        $last = get_post_meta( $post_id, '_aiseometa_generated_at', true );
        if ( $last && ( time() - (int) $last ) < DAY_IN_SECONDS ) return;

        wp_schedule_single_event( time() + 5, 'aiseometa_async_generate', [ $post_id ] );
    }

    public function async_generate( int $post_id ) {
        $client = new PyCoreWeb_AI_Meta_API_Client();
        $result = $client->generate( $post_id, 'all' );
        if ( ! is_wp_error( $result ) ) self::save_meta( $post_id, (array) $result );
    }

    // ── Save to post meta + SEO plugin sync ──────────────────────────
    /**
     * Store generated data and copy it into the active SEO plugin(s).
     *
     * @param bool $touch_timestamp Update the "generated at" time (false for manual edits).
     * @return array Sanitized data plus the list of SEO plugins that were updated.
     */
    public static function save_meta( int $post_id, array $data, bool $touch_timestamp = true ): array {
        $clean = [
            'meta_title' => sanitize_text_field( (string) ( $data['meta_title'] ?? '' ) ),
            'meta_desc'  => sanitize_textarea_field( (string) ( $data['meta_desc'] ?? '' ) ),
            'og_title'   => sanitize_text_field( (string) ( $data['og_title'] ?? '' ) ),
            'og_desc'    => sanitize_textarea_field( (string) ( $data['og_desc'] ?? '' ) ),
        ];

        $schema = $data['schema_json'] ?? '';
        if ( is_array( $schema ) ) {
            $schema = wp_json_encode( $schema );
        }
        $schema = is_string( $schema ) && null !== json_decode( $schema, true ) ? $schema : '';

        foreach ( [ 'meta_title' => '_aiseometa_title', 'meta_desc' => '_aiseometa_desc', 'og_title' => '_aiseometa_og_title', 'og_desc' => '_aiseometa_og_desc' ] as $k => $meta_key ) {
            if ( '' !== $clean[ $k ] ) {
                update_post_meta( $post_id, $meta_key, $clean[ $k ] );
            }
        }
        if ( '' !== $schema ) {
            update_post_meta( $post_id, '_aiseometa_schema', wp_slash( $schema ) );
        }
        if ( $touch_timestamp ) {
            update_post_meta( $post_id, '_aiseometa_generated_at', time() );
        }

        $clean['synced_to'] = PyCoreWeb_AI_Meta_Integrations::sync( $post_id, $clean );
        return $clean;
    }
}
