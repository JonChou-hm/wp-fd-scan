<?php
/**
 * Cornerstone Content Feature Class
 *
 * @package RuxoSEO\Features
 * @since 16.2.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cornerstone Content Class
 */
class Cornerstone
{
    /**
     * Constructor
     */
    public function __construct()
    {
        // Save meta data
        add_action('save_post', [$this, 'save_cornerstone_meta'], 10, 2);

        // WP List View Columns
        add_filter('manage_post_posts_columns', [$this, 'add_cornerstone_column']);
        add_action('manage_post_posts_custom_column', [$this, 'render_cornerstone_column'], 10, 2);

        add_filter('manage_page_posts_columns', [$this, 'add_cornerstone_column']);
        add_action('manage_page_posts_custom_column', [$this, 'render_cornerstone_column'], 10, 2);

        add_filter('manage_edit-product_columns', [$this, 'add_cornerstone_column']);
        add_action('manage_product_posts_custom_column', [$this, 'render_product_cornerstone_column'], 10, 2);

        // Link Whisperer targets filter
        add_filter('ruxoseo_link_whisperer_targets', [$this, 'prioritize_cornerstone_targets']);

        // Register action hook for meta box UI injection
        add_action('ruxoseo_meta_box_seo_tab_after_focus_keyword', [$this, 'render_meta_box_field']);
    }

    /**
     * Render checkbox in post meta box
     *
     * @param int $post_id Post ID
     */
    public function render_meta_box_field($post_id)
    {
        $is_cornerstone = get_post_meta($post_id, '_ruxoseo_is_cornerstone', true);
        ?>
        <div class="mx-field" style="margin-top: 15px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
                <input type="checkbox" name="ruxoseo_is_cornerstone" value="1" <?php checked($is_cornerstone, '1'); ?> style="margin: 0;" />
                <span>💎 <?php esc_html_e('Cornerstone Content', 'ruxoseo'); ?></span>
            </label>
            <p class="description" style="margin: 4px 0 0 25px;">
                <?php esc_html_e('Mark this page as a cornerstone of the site. Link Whisperer will prioritize it as an internal linking target.', 'ruxoseo'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Save cornerstone meta field
     *
     * @param int $post_id Post ID
     * @param \WP_Post $post Post object
     */
    public function save_cornerstone_meta($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $nonce_valid = false;
        if (
            isset($_POST['ruxoseo_verify_nonce']) &&
            wp_verify_nonce(sanitize_key(wp_unslash($_POST['ruxoseo_verify_nonce'])), 'ruxoseo_save_meta_box')
        ) {
            $nonce_valid = true;
        }
        if (
            isset($_POST['ruxoseo_verify_location_nonce']) &&
            wp_verify_nonce(sanitize_key(wp_unslash($_POST['ruxoseo_verify_location_nonce'])), 'ruxoseo_save_location_meta_box')
        ) {
            $nonce_valid = true;
        }

        if (!$nonce_valid) {
            return;
        }

        $is_cornerstone = isset($_POST['ruxoseo_is_cornerstone']) ? '1' : '0';
        update_post_meta($post_id, '_ruxoseo_is_cornerstone', $is_cornerstone);
    }

    /**
     * Add cornerstone column to lists
     */
    public function add_cornerstone_column($columns)
    {
        $columns['ruxoseo_cornerstone'] = '💎 Cornerstone';
        return $columns;
    }

    /**
     * Render cornerstone column content
     */
    public function render_cornerstone_column($column_name, $post_id)
    {
        if ($column_name === 'ruxoseo_cornerstone') {
            $is_cornerstone = get_post_meta($post_id, '_ruxoseo_is_cornerstone', true);
            if ($is_cornerstone === '1') {
                echo '<span class="badge cornerstone" style="background:#0f172a; color:#fff; padding:3px 8px; border-radius:10px; font-weight:bold; font-size:11px;">⭐ Cornerstone</span>';
            } else {
                echo '<span style="color:#ccc;">-</span>';
            }
        }
    }

    /**
     * Render cornerstone column content for products
     */
    public function render_product_cornerstone_column($column_name, $post_id)
    {
        $this->render_cornerstone_column($column_name, $post_id);
    }

    /**
     * Prioritize cornerstone targets in Link Whisperer scan
     *
     * @param array $targets List of target pages
     * @return array
     */
    public function prioritize_cornerstone_targets($targets)
    {
        if (empty($targets) || !is_array($targets)) {
            return $targets;
        }

        usort($targets, function($a, $b) {
            $a_cornerstone = !$a['is_term'] ? get_post_meta($a['id'], '_ruxoseo_is_cornerstone', true) : '0';
            $b_cornerstone = !$b['is_term'] ? get_post_meta($b['id'], '_ruxoseo_is_cornerstone', true) : '0';

            $a_val = ($a_cornerstone === '1') ? 1 : 0;
            $b_val = ($b_cornerstone === '1') ? 1 : 0;

            if ($a_val === $b_val) {
                return 0;
            }
            return ($a_val > $b_val) ? -1 : 1;
        });

        return $targets;
    }
}

// Instantiate to register hooks
new \RuxoSEO\Features\Cornerstone();

// require_once RUXOSEO_DIR . 'features/class-cornerstone.php';
