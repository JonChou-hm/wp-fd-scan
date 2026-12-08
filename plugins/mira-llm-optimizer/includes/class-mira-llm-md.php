<?php
/**
 * Per-post/page LLM settings and Markdown uploads handler
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mirallmopt_MD {
    public function __construct() {
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_post'));
        add_action('post_edit_form_tag', array($this, 'post_edit_form_tag'));
        add_filter('upload_mimes', array($this, 'upload_mimes'));
    }

    /**
     * Add markdown MIME type to WordPress allowed uploads
     */
    public function upload_mimes($mimes) {
        $mimes['md'] = 'text/plain';
        return $mimes;
    }

    /**
     * Set form multipart encoding for file uploads on post edits
     */
    public function post_edit_form_tag() {
        echo ' enctype="multipart/form-data"';
    }

    /**
     * Register the metabox on configured post types.
     * Always enabled — no setting gate required.
     */
    public function add_meta_boxes() {
        $settings           = get_option( 'mirallmopt_generator_settings', array() );
        $enabled_post_types = isset( $settings['post_types'] ) ? $settings['post_types'] : array( 'page', 'post' );

        foreach ( $enabled_post_types as $post_type ) {
            add_meta_box(
                'mirallmopt_meta_box',
                __( 'Mira LLM Optimizer', 'mira-llm-optimizer' ),
                array( $this, 'render_meta_box' ),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Render the metabox HTML
     */
    public function render_meta_box($post) {
        $exclude = get_post_meta($post->ID, '_mirallmopt_exclude', true);
        $md_url = get_post_meta($post->ID, '_mirallmopt_md_url', true);
        $custom_note = get_post_meta($post->ID, '_mirallmopt_custom_note', true);

        wp_nonce_field('mirallmopt_save_meta', 'mirallmopt_meta_nonce');
        ?>
        <div class="mirallmopt-meta-wrap">
            <p>
                <label class="mirallmopt-switch">
                    <input type="checkbox" name="mirallmopt_exclude" value="1" <?php checked($exclude, 'yes'); ?> />
                    <span class="mirallmopt-slider"></span>
                    <strong><?php esc_html_e('Exclude this post from llms.txt', 'mira-llm-optimizer'); ?></strong>
                </label>
            </p>
            
            <hr style="border:0; border-top:1px solid #ddd; margin:12px 0;" />
            
            <p>
                <label><strong><?php esc_html_e('Attach Custom Markdown (.md)', 'mira-llm-optimizer'); ?></strong></label>
                <input type="file" name="mirallmopt_md_file" accept=".md" style="margin-top:6px; width:100%;" />
            </p>

            <?php if ($md_url) : ?>
                <div class="mirallmopt-current-file" style="margin-top:8px; padding:6px; background:#f9f9f9; border:1px solid #ddd; border-radius:4px; font-size:12px;">
                    <?php esc_html_e('Linked file:', 'mira-llm-optimizer'); ?> 
                    <a href="<?php echo esc_url($md_url); ?>" target="_blank" style="word-break:break-all; font-weight:600;">
                        <?php echo esc_html(basename($md_url)); ?>
                    </a>
                    <div style="margin-top:6px;">
                        <button type="submit" name="mirallmopt_delete_md" value="1" class="button button-secondary button-small" style="color:#D31238; border-color:#ffe4e6;">
                            <?php esc_html_e('Delete Markdown File', 'mira-llm-optimizer'); ?>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <hr style="border:0; border-top:1px solid #ddd; margin:12px 0;" />

            <p>
                <label><strong><?php esc_html_e('Custom LLM Override Note', 'mira-llm-optimizer'); ?></strong></label>
                <textarea name="mirallmopt_custom_note" rows="4" style="width:100%; margin-top:6px; font-family:monospace; font-size:12px;"><?php echo esc_textarea($custom_note); ?></textarea>
                <span class="description" style="font-size:11px; display:block; margin-top:4px;">
                    <?php esc_html_e('If provided, this text overrides the automatically generated post content in llms.txt.', 'mira-llm-optimizer'); ?>
                </span>
            </p>
        </div>
        <?php
    }

    /**
     * Save metabox options
     */
    public function save_post($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!isset($_POST['mirallmopt_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mirallmopt_meta_nonce'])), 'mirallmopt_save_meta')) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // 1. Save Exclude flag
        if (isset($_POST['mirallmopt_exclude'])) {
            update_post_meta($post_id, '_mirallmopt_exclude', 'yes');
        } else {
            delete_post_meta($post_id, '_mirallmopt_exclude');
        }

        // 2. Save custom note
        if (isset($_POST['mirallmopt_custom_note'])) {
            $note = sanitize_textarea_field(wp_unslash($_POST['mirallmopt_custom_note']));
            if (!empty($note)) {
                update_post_meta($post_id, '_mirallmopt_custom_note', $note);
            } else {
                delete_post_meta($post_id, '_mirallmopt_custom_note');
            }
        }

        // 3. Delete markdown file if requested
        if ( isset( $_POST['mirallmopt_delete_md'] ) && '1' === sanitize_key( wp_unslash( $_POST['mirallmopt_delete_md'] ) ) ) {
            $md_url = get_post_meta($post_id, '_mirallmopt_md_url', true);
            if ($md_url) {
                $path = $this->get_path_from_url($md_url);
                if ($path && file_exists($path)) {
                    wp_delete_file($path);
                }
                delete_post_meta($post_id, '_mirallmopt_md_url');
            }
            return;
        }

        // 4. Process new file upload
        if (isset($_FILES['mirallmopt_md_file']) && !empty($_FILES['mirallmopt_md_file']['tmp_name'])) {
            require_once ABSPATH . 'wp-admin/includes/file.php';

            // Override upload directory to wp-content/uploads/mirallmopt_md
            add_filter('upload_dir', array($this, 'upload_dir_override'));
            $uploaded = wp_handle_upload($_FILES['mirallmopt_md_file'], array('test_form' => false));
            remove_filter('upload_dir', array($this, 'upload_dir_override'));

            if (!isset($uploaded['error'])) {
                // Delete previous file if exists
                $old_url = get_post_meta($post_id, '_mirallmopt_md_url', true);
                if ($old_url) {
                    $old_path = $this->get_path_from_url($old_url);
                    if ($old_path && file_exists($old_path)) {
                        wp_delete_file($old_path);
                    }
                }
                update_post_meta($post_id, '_mirallmopt_md_url', esc_url_raw($uploaded['url']));
            }
        }
    }

    private function get_path_from_url($url) {
        $upload_dir = wp_upload_dir();
        $base_url   = $upload_dir['baseurl'];
        $base_dir   = $upload_dir['basedir'];

        if (strpos($url, $base_url) !== false) {
            $relative_path = str_replace($base_url, '', $url);
            return $base_dir . $relative_path;
        }
        return false;
    }

    public function upload_dir_override($dirs) {
        $subdir = '/mirallmopt_md';
        $dirs['subdir'] = $subdir;
        $dirs['path']   = $dirs['basedir'] . $subdir;
        $dirs['url']    = $dirs['baseurl'] . $subdir;
        return $dirs;
    }
}
