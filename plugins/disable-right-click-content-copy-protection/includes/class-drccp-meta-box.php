<?php
/**
 * Per-Page/Post Protection Override Meta Box
 *
 * Adds a meta box to the post editor allowing per-item override
 * of the global content protection setting.
 */

if (!defined('ABSPATH')) {
    exit;
}

class DRCCP_Meta_Box {

    /**
     * Meta key used to store the override value.
     */
    const META_KEY = '_drccp_protection_override';

    public function __construct() {
        add_action( 'init', array( $this, 'register_post_meta_fields' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_plugin' ) );
    }

    /**
     * Register post meta with REST support so the block editor (and real-time
     * collaboration) can read and write it through the data store.
     */
    public function register_post_meta_fields() {
        register_post_meta(
            '',
            self::META_KEY,
            array(
                'show_in_rest'      => true,
                'single'            => true,
                'type'              => 'string',
                'default'           => '',
                'revisions_enabled' => true,
                'sanitize_callback' => array( $this, 'sanitize_meta_value' ),
                'auth_callback'     => function () {
                    return current_user_can( 'edit_posts' );
                },
            )
        );
    }

    /**
     * Sanitize the meta value: only 'enabled' or 'disabled' are stored;
     * everything else (including 'default') becomes an empty string so the
     * frontend logic correctly falls back to the global setting.
     */
    public function sanitize_meta_value( $value ) {
        return in_array( $value, array( 'enabled', 'disabled' ), true ) ? $value : '';
    }

    /**
     * Enqueue the block editor sidebar plugin. This panel replaces the
     * classic meta box in the block editor and is compatible with real-time
     * collaboration because it reads/writes through the WP data store.
     */
    public function enqueue_block_editor_plugin() {
        wp_enqueue_script(
            'drccp-block-editor-plugin',
            DRCCP_PLUGIN_URL . 'assets/js/block-editor-plugin.js',
            array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n' ),
            DRCCP_VERSION,
            true
        );
    }

    /**
     * Register the meta box only for the classic editor.
     * When the block editor is active the sidebar plugin handles this instead,
     * preventing the classic meta box from disabling real-time collaboration.
     */
    public function add_meta_box() {
        $screen = get_current_screen();
        if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
            return;
        }

        $post_types = get_post_types( array( 'public' => true ), 'names' );

        foreach ($post_types as $post_type) {
            add_meta_box(
                'drccp_protection_override',
                esc_html__('Content Protection', 'disable-right-click-content-copy-protection'),
                array($this, 'render_meta_box'),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Render the meta box HTML.
     */
    public function render_meta_box($post) {
        $value = get_post_meta($post->ID, self::META_KEY, true);
        if (!in_array($value, array('enabled', 'disabled'), true)) {
            $value = 'default';
        }

        wp_nonce_field('drccp_meta_box_save', 'drccp_meta_box_nonce');
        ?>
        <div style="line-height: 2;">
            <label style="display:block;">
                <input type="radio" name="drccp_protection_override" value="default" <?php checked($value, 'default'); ?>>
                <?php esc_html_e('Default (use global setting)', 'disable-right-click-content-copy-protection'); ?>
            </label>
            <label style="display:block;">
                <input type="radio" name="drccp_protection_override" value="enabled" <?php checked($value, 'enabled'); ?>>
                <?php esc_html_e('Force Enable protection', 'disable-right-click-content-copy-protection'); ?>
            </label>
            <label style="display:block;">
                <input type="radio" name="drccp_protection_override" value="disabled" <?php checked($value, 'disabled'); ?>>
                <?php esc_html_e('Force Disable protection', 'disable-right-click-content-copy-protection'); ?>
            </label>
        </div>
        <p style="margin-top:8px; color:#666; font-size:12px;">
            <?php esc_html_e('Override the global protection setting for this item only.', 'disable-right-click-content-copy-protection'); ?>
        </p>
        <?php
    }

    /**
     * Save the meta box value on post save.
     */
    public function save_meta_box($post_id, $post) {
        // Verify nonce
        if (!isset($_POST['drccp_meta_box_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['drccp_meta_box_nonce'])), 'drccp_meta_box_save')) {
            return;
        }

        // Skip autosaves and revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id)) {
            return;
        }

        // Check user permissions
        $post_type_obj = get_post_type_object($post->post_type);
        if (!$post_type_obj || !current_user_can($post_type_obj->cap->edit_post, $post_id)) {
            return;
        }

        // Validate and save
        if (isset($_POST['drccp_protection_override'])) {
            $override = sanitize_text_field(wp_unslash($_POST['drccp_protection_override']));
            if (in_array($override, array('default', 'enabled', 'disabled'), true)) {
                if ($override === 'default') {
                    delete_post_meta($post_id, self::META_KEY);
                } else {
                    update_post_meta($post_id, self::META_KEY, $override);
                }
            }
        }
    }
}
