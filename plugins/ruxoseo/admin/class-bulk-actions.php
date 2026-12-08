<?php
/**
 * Bulk Actions for RuxoSEO
 *
 * Adds bulk editing capabilities for AI generation.
 *
 * @package RuxoSEO\Admin
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class Bulk_Actions
{

    /**
     * Constructor
     */
    public function __construct()
    {
        if (is_admin()) {
            // Register bulk action for products
            add_filter('bulk_actions-edit-product', [$this, 'register_bulk_action']);

            // Register bulk action for posts (optional, user asked for products mainly)
            // add_filter('bulk_actions-edit-post', [$this, 'register_bulk_action']);

            // Enqueue assets
            add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

            // Render hidden modal
            add_action('admin_footer', [$this, 'render_modal']);
        }
    }

    /**
     * Add "Generate AI SEO" to bulk dropdown
     *
     * @param array $bulk_actions Existing bulk actions
     * @return array Modified actions
     */
    public function register_bulk_action($bulk_actions)
    {
        $bulk_actions['ruxoseo_generate'] = '🚀 Ruxo SEO: Generate AI';
        return $bulk_actions;
    }

    /**
     * Enqueue JS and CSS
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_assets($hook)
    {
        // Only on list tables
        if ($hook !== 'edit.php') {
            return;
        }

        // Just check if we are on a supported post type
        global $post_type;
        if (!in_array($post_type, ['product', 'post', 'page'])) {
            return;
        }

        // Enqueue
        wp_enqueue_script(
            'ruxoseo-bulk',
            RUXOSEO_URL . 'assets/js/ruxoseo-bulk.js',
            ['jquery'],
            RUXOSEO_VERSION,
            true
        );

        wp_enqueue_style(
            'ruxoseo-bulk',
            RUXOSEO_URL . 'assets/css/ruxoseo-bulk.css',
            [],
            RUXOSEO_VERSION
        );

        // Localize
        wp_localize_script('ruxoseo-bulk', 'ruxoseo_bulk', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ruxoseo_generate'), // Reuse existing nonce
            'confirm_msg' => 'Ești sigur că vrei să generezi conținut pentru produsele selectate?'
        ]);
    }

    /**
     * Render the modal HTML in the footer
     */
    public function render_modal()
    {
        global $pagenow, $post_type;

        // Only on edit.php
        if ($pagenow !== 'edit.php') {
            return;
        }

        // Only supported types
        if (!in_array($post_type, ['product', 'post', 'page'])) {
            return;
        }
        ?>
        <div id="ruxoseo-bulk-modal" style="display:none;">
            <div class="ruxoseo-modal-overlay"></div>
            <div class="ruxoseo-modal-content">
                <div class="ruxoseo-modal-header">
                    <h3><?php echo esc_html__('🚀 Ruxo SEO: Bulk Generation', 'ruxoseo'); ?></h3>
                    <button type="button" class="ruxoseo-modal-close">&times;</button>
                </div>

                <div class="ruxoseo-modal-body">
                    <p style="margin-bottom:15px; color:#555;">Selectează modulele AI pe care vrei să le generezi pentru
                        elementele selectate:</p>

                    <div class="ruxoseo-bulk-options">
                        <label>
                            <input type="checkbox" value="title" checked>
                            <span>SEO Title</span>
                        </label>
                        <label>
                            <input type="checkbox" value="desc" checked>
                            <span>Meta Description</span>
                        </label>
                        <label>
                            <input type="checkbox" value="keyword" checked>
                            <span>Focus Keyword</span>
                        </label>
                        <label>
                            <input type="checkbox" value="tags" checked>
                            <span>Tags</span>
                        </label>

                        <?php if ($post_type === 'product'): ?>
                            <label>
                                <input type="checkbox" value="short_desc">
                                <span>Short Description</span>
                            </label>
                            <label>
                                <input type="checkbox" value="long_desc">
                                <span>Long Description</span>
                            </label>
                            <label>
                                <input type="checkbox" value="faq">
                                <span>FAQ Schema</span>
                            </label>
                        <?php endif; ?>
                    </div>

                    <div class="ruxoseo-progress-wrapper" style="display:none;">
                        <div class="ruxoseo-progress-bar">
                            <div class="ruxoseo-progress-fill"></div>
                        </div>
                        <p class="ruxoseo-progress-status"><?php echo esc_html__('Initializing...', 'ruxoseo'); ?></p>
                        <ul class="ruxoseo-log"></ul>
                    </div>
                </div>

                <div class="ruxoseo-modal-footer">
                    <button type="button" class="button button-secondary ruxoseo-modal-close"><?php echo esc_html__('Cancel', 'ruxoseo'); ?></button>
                    <button type="button" class="button button-primary" id="ruxoseo-start-bulk">Start Generare</button>
                </div>
            </div>
        </div>
        <?php
    }
}
