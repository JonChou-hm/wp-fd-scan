<?php
namespace PISOL\AAOT\ADMIN;

defined('ABSPATH') || exit;

/**
 * Class for managing tag colors
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */
class Order_Tags_Color {

    /**
     * The single instance of this class
     *
     * @var Order_Tags_Color
     */
    private static $instance = null;

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Order_Tags_Color
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    public function __construct() {
        // Add color field after title
        add_action('edit_form_after_title', array($this, 'add_color_field'));
        
        // Save color field
        add_action('save_post_pisol_aaot_tags', array($this, 'save_color_field'), 10, 3);
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Add color to display in order table
        add_filter('pisol_aaot_tag_display_attributes', array($this, 'add_color_to_display'), 10, 2);
    }
    
    /**
     * Add color field after title
     * 
     * @param \WP_Post $post Post object
     */
    public function add_color_field($post) {
        // Only run on our post type
        if ('pisol_aaot_tags' !== $post->post_type) {
            return;
        }
        
        // Get saved color
        $color = get_post_meta($post->ID, '_pisol_aaot_tag_color', true);
        if (empty($color)) {
            $color = '#aaaaaa'; // Default color
        }
        
        // Add nonce field for security
        wp_nonce_field('pisol_aaot_save_color', 'pisol_aaot_color_nonce');
        
        // Output field
        ?>
        <div class="pisol-aaot-tag-color-field" style="margin-top: 15px; margin-bottom: 15px;">
            <label for="pisol_aaot_tag_color">
                <strong><?php esc_html_e('Tag Color', 'auto-assign-order-tags-for-woocommerce'); ?></strong>
                <span class="description">
                    <?php esc_html_e('Choose a color for this tag.', 'auto-assign-order-tags-for-woocommerce'); ?>
                </span>
            </label>
            <div style="margin-top: 10px;">
                <input 
                    type="text" 
                    id="pisol_aaot_tag_color" 
                    name="pisol_aaot_tag_color" 
                    value="<?php echo esc_attr($color); ?>" 
                    class="pisol-aaot-color-picker" 
                />
            </div>
        </div>
        <?php
    }
    
    /**
     * Save color field
     * 
     * @param int $post_id Post ID
     * @param \WP_Post $post Post object
     * @param bool $update Whether this is an existing post being updated
     */
    public function save_color_field($post_id, $post, $update) {
        // Check if nonce is valid
        if (!isset($_POST['pisol_aaot_color_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pisol_aaot_color_nonce'])), 'pisol_aaot_save_color')) {
            return;
        }
        
        // Check if user has permission
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Don't save during autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check if correct post type
        if ('pisol_aaot_tags' !== $post->post_type) {
            return;
        }
        
        // Sanitize and save color field
        if (isset($_POST['pisol_aaot_tag_color'])) {
            $color = sanitize_hex_color(wp_unslash( $_POST['pisol_aaot_tag_color'] ));
            if (!empty($color)) {
                update_post_meta($post_id, '_pisol_aaot_tag_color', $color);
            }
        }
    }
    
    /**
     * Enqueue scripts and styles for the color picker
     * 
     * @param string $hook Current admin page
     */
    public function enqueue_scripts($hook) {
        global $post_type, $pagenow;
        
        // Only enqueue on our post type edit/add screens
        if ('pisol_aaot_tags' !== $post_type || !in_array($pagenow, array('post.php', 'post-new.php'))) {
            return;
        }
        
        // Enqueue WordPress color picker
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        // Enqueue our custom script to initialize the color picker
        wp_enqueue_script(
            'pisol-aaot-color-picker',
            plugin_dir_url(__FILE__) . 'assets/js/tag-color.js',
            array('jquery', 'wp-color-picker'),
            '1.0.0',
            true
        );
    }
    
    /**
     * Add color to tag display attributes
     * 
     * @param array $attrs Display attributes
     * @param int $tag_id Tag post ID
     * @return array Modified display attributes
     */
    public function add_color_to_display($attrs, $tag_id) {
        $color = get_post_meta($tag_id, '_pisol_aaot_tag_color', true);
        
        if (!empty($color)) {
            $attrs['style'] = isset($attrs['style']) ? $attrs['style'] . 'background-color: ' . esc_attr($color) . ';' : 'background-color: ' . esc_attr($color) . ';';
            
            // Add contrasting text color for better visibility
            $text_color = $this->get_contrasting_text_color($color);
            $attrs['style'] .= 'color: ' . esc_attr($text_color) . ';';
        }
        
        return $attrs;
    }
    
    /**
     * Get contrasting text color (black or white) based on background color
     * 
     * @param string $hex_color Hex color code
     * @return string Black or white color code
     */
    private function get_contrasting_text_color($hex_color) {
        // Remove # if present
        $hex_color = ltrim($hex_color, '#');
        
        // Convert to RGB
        $r = hexdec(substr($hex_color, 0, 2));
        $g = hexdec(substr($hex_color, 2, 2));
        $b = hexdec(substr($hex_color, 4, 2));
        
        // Calculate luminance
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        
        return ($luminance > 0.5) ? '#000000' : '#ffffff';
    }
}