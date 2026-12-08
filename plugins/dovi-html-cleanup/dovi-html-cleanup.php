<?php
/*
Plugin Name: Pasted HTML Cleanup
Description: Cleans up post content, Elementor widgets, ACF WYSIWYG fields and other meta.
Author: Dovi Solutions
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Version: 1.1.1
Requires at least: 5.0
Requires PHP: 7.4
Text Domain: dovi-html-cleanup
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------
define( 'DOVI_HTML_CLEANUP_VERSION', '1.1.1' );
define( 'DOVI_HTML_CLEANUP_SLUG',    'dovi-html-cleanup' );
define( 'DOVI_HTML_CLEANUP_PATH',    plugin_dir_path( __FILE__ ) );
define( 'DOVI_HTML_CLEANUP_URL',     plugin_dir_url( __FILE__ ) );

// ---------------------------------------------------------------------
// Main class
// ---------------------------------------------------------------------
class Dovi_HTML_Cleanup {

    public function __construct() {
        add_action( 'save_post',               [ $this, 'clean_post_on_save' ], 999, 3 );
        add_action( 'admin_menu',              [ $this, 'register_tools_page' ] );
        add_action( 'admin_enqueue_scripts',   [ $this, 'enqueue_admin_scripts' ] );

        // AJAX
        add_action( 'wp_ajax_dovi_html_cleanup',        [ $this, 'ajax_cleanup_posts' ] );
        add_action( 'wp_ajax_dovi_save_post_types',     [ $this, 'save_post_types_setting' ] );
        add_action( 'wp_ajax_dovi_save_cleanup_options',[ $this, 'save_cleanup_options' ] );
        add_action( 'wp_ajax_dovi_clean_single_html',   [ $this, 'ajax_clean_single_html' ] );
        add_action( 'wp_ajax_dovi_html_cleanup_count',  [ $this, 'ajax_cleanup_count' ] );
    }

    /* --------------------------------------------------------------
       SAVE-POST CLEANUP
    -------------------------------------------------------------- */
    public function clean_post_on_save( $post_ID, $post, $update ) {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( wp_is_post_revision( $post_ID ) ) return;
        if ( ! $update ) return;

        $allowed = get_option( 'dovi_cleanup_post_types', [ 'post', 'page' ] );
        if ( ! in_array( $post->post_type, $allowed, true ) ) return;

        remove_action( 'save_post', [ $this, 'clean_post_on_save' ], 999 );

        $opts = $this->get_cleanup_options();

        // ---------- 1. CLASSIC POST CONTENT ----------
        $clean = $this->clean_html( $post->post_content );
        if ( $clean !== $post->post_content ) {
            global $wpdb;
            // Direct update on purpose: wp_update_post() would re-fire save_post and every other save hook.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update( $wpdb->posts, [ 'post_content' => $clean ], [ 'ID' => $post_ID ] );
            clean_post_cache( $post_ID );
        }

        // ---------- 2. ELEMENTOR ----------
        if ( $opts['elementor'] && get_post_meta( $post_ID, '_elementor_edit_mode', true ) === 'builder' ) {
            $data = get_post_meta( $post_ID, '_elementor_data', true );
            if ( $data ) {
                $elements = json_decode( $data, true );
                if ( is_array( $elements ) ) {
                    $this->clean_elementor_elements( $elements );
                    update_post_meta( $post_ID, '_elementor_data', wp_slash( json_encode( $elements ) ) );
                }
            }
        }

        // ---------- 3. ACF / OTHER WYSIWYG ----------
        if ( $opts['wysiwyg'] && function_exists( 'get_field_objects' ) ) {
            $fields = get_field_objects( $post_ID );
            if ( $fields ) {
                foreach ( $fields as $field ) {
                    if ( $field['type'] === 'wysiwyg' && ! empty( $field['value'] ) ) {
                        $cleaned = $this->clean_html( $field['value'] );
                        if ( $cleaned !== $field['value'] ) {
                            update_field( $field['key'], $cleaned, $post_ID );
                        }
                    }
                }
            }
        }

        // ---------- 4. GENERIC META ----------
        if ( $opts['meta'] ) {
            global $wpdb;
            // One-off lookup at save time for meta values that contain markup; nothing worth caching.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $keys = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_value LIKE %s",
                $post_ID,
                '%' . $wpdb->esc_like( '<' ) . '%'
            ) );

            foreach ( $keys as $key ) {
                if ( ! preg_match( '/_(content|html|editor|desc|description)$/i', $key ) ) continue;
                $val = get_post_meta( $post_ID, $key, true );
                if ( ! is_string( $val ) || strpos( $val, '<' ) === false ) continue;
                $cleaned = $this->clean_html( $val );
                if ( $cleaned !== $val ) {
                    update_post_meta( $post_ID, $key, $cleaned );
                }
            }
        }

        add_action( 'save_post', [ $this, 'clean_post_on_save' ], 999, 3 );
    }

    private function clean_elementor_elements( &$elements ) {
        foreach ( $elements as &$el ) {
            if ( isset( $el['widgetType'] ) && $el['widgetType'] === 'text-editor' && isset( $el['settings']['editor'] ) ) {
                $el['settings']['editor'] = $this->clean_html( $el['settings']['editor'] );
            }
            if ( ! empty( $el['elements'] ) ) {
                $this->clean_elementor_elements( $el['elements'] );
            }
        }
    }

    private function clean_html($html) {
        if (!is_string($html) || trim($html) === '') return $html;

        // 1. Remove the clipboard markers Word and Google Docs wrap a paste in.
        //    Only these specific comments are targeted, so block delimiters like
        //    <!-- wp:paragraph --> and <!--more--> are left alone.
        $html = preg_replace('/<!--\[if[^\]]*\]>.*?<!\[endif\]-->/is', '', $html); // Word conditional markup
        $html = preg_replace('/<!--\s*(?:Start|End)Fragment\s*-->/i', '', $html);

        // 2. Replace <b>/<i> with semantic tags
        $html = str_ireplace(['<b>', '</b>'], ['<strong>', '</strong>'], $html);
        $html = str_ireplace(['<i>', '</i>'], ['<em>', '</em>'], $html);

        // 3. Strip ALL attributes (except on <br> and <p>)
        $html = preg_replace('/<(p|br)([^>]*?)>/i', '<$1>', $html); // Clean <p> and <br>
        $html = preg_replace('/\s+(style|class|id|aria-[^\s=]+|data-[^\s=]+)(="[^"]*")?/i', '', $html);

        // 4. Unwrap <span> but keep content + newlines
        $html = preg_replace('/<span[^>]*>(.*?)<\/span>/is', '$1', $html);

        // 5. Turn non-breaking spaces into ordinary spaces. Word uses runs of them
        //    for indentation, so a run collapses to a single space. This runs before
        //    the empty paragraph check so <p>&nbsp;&nbsp;</p> is still caught there.
        $nbsp = '(?:&nbsp;|&#0*160;|&#x0*a0;|\xC2\xA0)';
        $html = preg_replace('/' . $nbsp . '(?:[ \t]|' . $nbsp . ')*/i', ' ', $html);

        // 6. Remove TRULY empty <p></p> or <p>&nbsp;</p>
        $html = preg_replace('/<p[^>]*>\s*(?:&nbsp;|\xC2\xA0|&#160;)?\s*<\/p>/i', '', $html);

        // 7. Limit consecutive <br> to max 2 (for spacing)
        $html = preg_replace('/(<br\s*\/?>\s*){3,}/i', '<br><br>', $html);

        // 8. Balance tags (ensures <p> are closed)
        $html = force_balance_tags($html);

        // 9. Normalize line endings
        $html = preg_replace('/\r\n|\r/', "\n", $html);
        $html = preg_replace('/\n{3,}/', "\n\n", $html); // Max 2 blank lines

        return trim($html);
    }

    /* --------------------------------------------------------------
       TOOLS PAGE
    -------------------------------------------------------------- */
    public function register_tools_page() {
        add_management_page( 'HTML Cleanup', 'HTML Cleanup', 'manage_options', 'dovi-html-cleanup', [ $this, 'render_tools_page' ] );
    }

    public function render_tools_page() {
        $post_types = $this->get_editable_post_types();
        $selected   = get_option( 'dovi_cleanup_post_types', [ 'post', 'page' ] );
        $opts       = $this->get_cleanup_options();
        ?>
        <div class="wrap">
            <h1>HTML Cleanup Tool</h1>

            <!-- POST TYPES -->
            <div class="dovi-card">
                <h2>Post Types to Clean</h2>
                <form id="dovi-post-types">
                    <div class="dovi-checkbox-group">
                        <?php foreach ( $post_types as $type => $label ) :
                            ?>
                            <label>
                                <input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $selected, true ) ); ?>>
                                <?php echo esc_html( $label ); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p>
                        <button type="submit" class="button button-primary" id="dovi-save-posttypes">Save Post Types</button>
                        <span id="dovi-pt-status"></span>
                    </p>
                </form>
            </div>

            <!-- CLEANUP OPTIONS -->
            <div class="dovi-card">
                <h2>Cleanup Scope</h2>
                <form id="dovi-cleanup-options">
                    <div class="dovi-checkbox-group">
                        <label><input type="checkbox" name="scope[]" value="elementor" <?php checked( $opts['elementor'] ); ?>> Elementor Text Widgets</label>
                        <label><input type="checkbox" name="scope[]" value="wysiwyg"   <?php checked( $opts['wysiwyg'] ); ?>> ACF / Other WYSIWYG Fields</label>
                        <label><input type="checkbox" name="scope[]" value="meta"      <?php checked( $opts['meta'] ); ?>> Generic Meta (keys ending in _content, _html, …)</label>
                    </div>
                    <p>
                        <button type="submit" class="button button-primary" id="dovi-save-options">Save Scope</button>
                        <span id="dovi-scope-status"></span>
                    </p>
                </form>
            </div>

            <!-- MANUAL CLEANER -->
            <div class="dovi-card">
                <h2>Clean HTML Manually</h2>
                <div class="dovi-split">
                    <div class="dovi-editor">
                        <?php
                        wp_editor( '', 'dovi-input-html', [
                            'textarea_rows' => 12,
                            'teeny'         => false,
                            'media_buttons' => false,
                            'tinymce'       => [ 'toolbar1' => 'bold,italic,link,undo,redo', 'toolbar2' => '' ],
                            'quicktags'     => true,
                        ] );
                        ?>
                    </div>
                    <div class="dovi-output">
                        <textarea id="dovi-output-html" readonly placeholder="Cleaned HTML will appear here…"></textarea>
                    </div>
                </div>
                <p><button id="dovi-run-single-clean" class="button">Clean HTML</button></p>
            </div>

            <!-- BULK CLEANUP -->
            <div class="dovi-card">
                <h2>Bulk Cleanup</h2>
                <p><button id="dovi-start-cleanup" class="button button-primary">Start Cleanup</button></p>
                <div id="dovi-progress" style="margin-top:15px;">
                    <progress value="0" max="100" style="width:100%;height:20px;"></progress>
                    <div id="dovi-status" style="margin-top:8px;font-weight:500;"></div>
                </div>
            </div>
        </div>

        <?php
    }

    /* --------------------------------------------------------------
       SETTINGS HELPERS
    -------------------------------------------------------------- */
    private function get_cleanup_options() {
        return wp_parse_args( get_option( 'dovi_cleanup_scope', [] ), [
            'elementor' => true,
            'wysiwyg'   => true,
            'meta'      => false,
        ] );
    }

    public function save_cleanup_options() {
        check_ajax_referer( 'dovi_cleanup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }
        $scope = isset( $_POST['scope'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['scope'] ) ) : [];
        $opts  = [
            'elementor' => in_array( 'elementor', $scope, true ),
            'wysiwyg'   => in_array( 'wysiwyg',   $scope, true ),
            'meta'      => in_array( 'meta',      $scope, true ),
        ];
        update_option( 'dovi_cleanup_scope', $opts );
        wp_send_json_success();
    }

    /* --------------------------------------------------------------
       POST TYPES
    -------------------------------------------------------------- */
    private function get_editable_post_types() {
        $builtin = [ 'post' => 'Posts', 'page' => 'Pages' ];
        $custom  = get_post_types( [ 'public' => true, '_builtin' => false ], 'objects' );
        $types   = $builtin;
        foreach ( $custom as $type => $obj ) {
            if ( post_type_supports( $type, 'editor' ) ) {
                $types[ $type ] = $obj->labels->name;
            }
        }
        return $types;
    }

    public function save_post_types_setting() {
        check_ajax_referer( 'dovi_cleanup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }
        $types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['post_types'] ) ) : [];
        update_option( 'dovi_cleanup_post_types', $types );
        wp_send_json_success();
    }

    /* --------------------------------------------------------------
       ENQUEUE
    -------------------------------------------------------------- */
    public function enqueue_admin_scripts( $hook ) {
        if ( $hook !== 'tools_page_dovi-html-cleanup' ) return;

        wp_enqueue_editor(); // TinyMCE + Quicktags

        wp_enqueue_style(
            'dovi-html-cleanup-admin',
            DOVI_HTML_CLEANUP_URL . 'assets/css/html-cleanup-admin.css',
            [],
            DOVI_HTML_CLEANUP_VERSION
        );

        wp_enqueue_script(
            'dovi-html-cleanup',
            DOVI_HTML_CLEANUP_URL . 'assets/js/html-cleanup.js',
            [ 'jquery' ],
            DOVI_HTML_CLEANUP_VERSION,
            true
        );

        wp_localize_script( 'dovi-html-cleanup', 'DoviCleanup', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'dovi_cleanup_nonce' ),
        ] );
    }

    /* --------------------------------------------------------------
       BULK AJAX
    -------------------------------------------------------------- */
    public function ajax_cleanup_posts() {
        check_ajax_referer( 'dovi_cleanup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }

        $paged     = isset( $_POST['page'] ) ? intval( $_POST['page'] ) : 1;
        $per_page  = 10;
        $post_types = get_option( 'dovi_cleanup_post_types', [ 'post', 'page' ] );

        $query = new WP_Query( [
            'post_type'      => $post_types,
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'post_status'    => 'any',
        ] );

        foreach ( $query->posts as $p ) {
            $this->clean_post_on_save( $p->ID, $p, true );
        }

        wp_send_json( [
            'done'  => count( $query->posts ) < $per_page,
            'count' => count( $query->posts ),
        ] );
    }

    public function ajax_cleanup_count() {
        check_ajax_referer( 'dovi_cleanup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }

        $post_types = get_option( 'dovi_cleanup_post_types', [ 'post', 'page' ] );
        $total      = self::count_posts_array( $post_types );

        wp_send_json_success( [ 'count' => $total ] );
    }

    /** STATIC helper – stays inside the class */
    public static function count_posts_array( $types ) {
        $total = 0;
        foreach ( (array) $types as $type ) {
            $counts = wp_count_posts( $type );
            foreach ( $counts as $c ) {
                $total += (int) $c;
            }
        }
        return $total;
    }

    public function ajax_clean_single_html() {
        check_ajax_referer( 'dovi_cleanup_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }
        $html = isset( $_POST['html'] ) ? wp_kses_post( wp_unslash( $_POST['html'] ) ) : '';
        wp_send_json_success( [ 'cleaned' => $this->clean_html( $html ) ] );
    }
}

new Dovi_HTML_Cleanup();