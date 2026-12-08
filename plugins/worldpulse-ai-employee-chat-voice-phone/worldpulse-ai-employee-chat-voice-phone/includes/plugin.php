<?php
/**
 * ChatAgentix plugin code: settings, widget loading, shortcode and sidebar widget.
 *
 * @package ChatAgentix
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tell WooCommerce this plugin works with its current order storage and the
 * block cart/checkout. It stores no order data, so both are safe; without the
 * declaration WooCommerce lists the plugin as incompatible.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', CHATAI_PLUGIN_FILE, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', CHATAI_PLUGIN_FILE, true);
    }
});

/** IDs are public identifiers, not API keys. Retain legacy wgt_ IDs. */
function chatai_valid_widget_id($value) {
    return is_string($value) && (bool) preg_match('/^(?:[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}|wgt_[a-zA-Z0-9]+)$/i', $value);
}

function chatai_widget_settings() {
    $saved = get_option('chatai_widget_settings', array());
    return wp_parse_args(is_array($saved) ? $saved : array(), array(
        'widget_id' => '', 'enabled' => false, 'auto_embed' => true,
        'position' => 'bottom-right', 'primary_color' => '#6366f1',
        'secondary_color' => '#8b5cf6', 'welcome_message' => 'Hi! How can I help you today?',
        'title' => 'Chat Support', 'show_on_pages' => array(), 'hide_on_pages' => array(),
        'show_for_roles' => array_merge(array_keys(wp_roles()->get_names()), array('guest')),
    ));
}

/** Also used by shortcodes and WooCommerce context: one display policy. */
function chatai_should_show_widget() {
    $settings = chatai_widget_settings();
    if (empty($settings['enabled']) || is_admin() || is_feed()) {
        return false;
    }
    $user = wp_get_current_user();
    $roles = $user->exists() && !empty($user->roles) ? (array) $user->roles : array('guest');
    if (!array_intersect($roles, (array) $settings['show_for_roles'])) {
        return false;
    }
    // Taxonomy IDs can collide with page IDs; only apply page rules to pages.
    $page_id = is_page() ? get_queried_object_id() : 0;
    $hidden = array_filter(array_map('absint', (array) $settings['hide_on_pages']));
    $shown = array_filter(array_map('absint', (array) $settings['show_on_pages']));
    return !in_array($page_id, $hidden, true) && (!$shown || in_array($page_id, $shown, true));
}

function chatai_enqueue_widget($widget_id) {
    if (!chatai_valid_widget_id($widget_id)) {
        return;
    }
    $args = version_compare(get_bloginfo('version'), '6.3', '>=')
        ? array('in_footer' => true, 'strategy' => 'defer') : true;
    wp_enqueue_script(
        'chatai-widget-embed-' . $widget_id,
        'https://chatagentix.com/api/widget/' . rawurlencode($widget_id) . '/embed',
        array(), null, $args // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- hosted script, versioned by the service.
    );
}

/**
 * Main ChatAgentix Widget Plugin Class
 */
class ChatAI_Widget_Plugin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Admin hooks
        if (is_admin()) {
            add_action('admin_menu', array($this, 'add_admin_menu'));
            add_action('admin_init', array($this, 'register_settings'));
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        }
        
        // AJAX hooks
        add_action('wp_ajax_chatai_test_api', array($this, 'test_api_connection'));
        add_action('wp_ajax_chatai_save_settings', array($this, 'save_settings'));
        
        // Activation/Deactivation hooks
        register_activation_hook(CHATAI_PLUGIN_FILE, array($this, 'activate'));
        register_deactivation_hook(CHATAI_PLUGIN_FILE, array($this, 'deactivate'));
        
        // Load WooCommerce integration if WooCommerce is active
        add_action('plugins_loaded', array($this, 'load_woocommerce_integration'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Initialize settings
        // Defaults are merged on read. Do not UPDATE options on every page view.
    }
    
    /**
     * Load WooCommerce integration
     */
    public function load_woocommerce_integration() {
        if (class_exists('WooCommerce')) {
            require_once CHATAI_PLUGIN_PATH . 'includes/woocommerce-integration.php';
        }
    }
    
    /**
     * Initialize default settings
     */
    private function init_settings() {
        add_option('chatai_widget_settings', chatai_widget_settings());
    }
    
    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_scripts() {
        $settings = chatai_widget_settings();
        
        if (empty($settings['auto_embed']) || empty($settings['widget_id'])) {
            return;
        }
        
        // Check if widget should be shown on current page
        if (!chatai_should_show_widget()) {
            return;
        }
        
        chatai_enqueue_widget($settings['widget_id']);
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_options_page(
            __('ChatAgentix Widget Settings', 'worldpulse-ai-employee-chat-voice-phone'),
            __('ChatAgentix Widget', 'worldpulse-ai-employee-chat-voice-phone'),
            'manage_options',
            'chatai-widget',
            array($this, 'admin_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('chatai_widget_settings', 'chatai_widget_settings', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_settings')
        ));
    }
    
    /**
     * Sanitize settings
     */
    public function sanitize_settings($settings) {
        $settings = is_array($settings) ? $settings : array();
        // Preserve old appearance values on upgrade; the hosted dashboard is
        // the authority for appearance, not these previously unused options.
        $clean = chatai_widget_settings();
        
        $clean['widget_id'] = sanitize_text_field($settings['widget_id'] ?? '');
        if ($clean['widget_id'] !== '' && !chatai_valid_widget_id($clean['widget_id'])) {
            add_settings_error('chatai_widget_settings', 'invalid_widget_id', __('Copy the complete Widget ID from your ChatAgentix dashboard (UUID or legacy wgt_ ID).', 'worldpulse-ai-employee-chat-voice-phone'));
            $clean['widget_id'] = chatai_widget_settings()['widget_id'];
        }
        $clean['position'] = in_array($settings['position'] ?? '', array('bottom-right', 'bottom-left', 'top-right', 'top-left')) 
            ? $settings['position'] : 'bottom-right';
        $clean['primary_color'] = sanitize_hex_color($settings['primary_color'] ?? '#6366f1');
        $clean['secondary_color'] = sanitize_hex_color($settings['secondary_color'] ?? '#8b5cf6');
        $clean['welcome_message'] = sanitize_textarea_field($settings['welcome_message'] ?? 'Hi! How can I help you today?');
        $clean['title'] = sanitize_text_field($settings['title'] ?? 'Chat Support');
        $clean['enabled'] = (bool) ($settings['enabled'] ?? false);
        $clean['auto_embed'] = (bool) ($settings['auto_embed'] ?? false);
        
        $clean['show_on_pages'] = array_values(array_filter(array_map('absint', (array) ($settings['show_on_pages'] ?? array()))));
        $clean['hide_on_pages'] = array_values(array_filter(array_map('absint', (array) ($settings['hide_on_pages'] ?? array()))));
        $valid_roles = array_merge(array_keys(wp_roles()->get_names()), array('guest'));
        $clean['show_for_roles'] = array_values(array_intersect($valid_roles, (array) ($settings['show_for_roles'] ?? array())));
        
        return $clean;
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_chatai-widget') {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        wp_enqueue_style(
            'chatai-admin',
            CHATAI_PLUGIN_URL . 'admin/admin.css',
            array(),
            CHATAI_PLUGIN_VERSION
        );
        
        wp_enqueue_script(
            'chatai-admin',
            CHATAI_PLUGIN_URL . 'admin/admin.js',
            array('jquery', 'wp-color-picker'),
            CHATAI_PLUGIN_VERSION,
            true
        );
        
        wp_localize_script('chatai-admin', 'chataiAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('chatai_admin_nonce'),
            'strings' => array(
                'testing' => __('Testing...', 'worldpulse-ai-employee-chat-voice-phone'),
                'success' => __('Connection successful!', 'worldpulse-ai-employee-chat-voice-phone'),
                'error' => __('Connection failed. Please check your settings.', 'worldpulse-ai-employee-chat-voice-phone'),
                'copied' => __('Copied!', 'worldpulse-ai-employee-chat-voice-phone'),
                'test' => __('Test Widget Connection', 'worldpulse-ai-employee-chat-voice-phone'),
            ),
        ));
    }
    
    /**
     * Display admin page
     */
    public function admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        
        include CHATAI_PLUGIN_PATH . 'admin/settings.php';
    }
    
    /**
     * Check the actual public embed endpoint; never collect an API secret.
     */
    public function test_api_connection() {
        check_ajax_referer('chatai_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        
        $widget_id = sanitize_text_field(wp_unslash($_POST['widget_id'] ?? ''));
        
        if (empty($widget_id)) {
            wp_send_json_error(__('Widget ID is required.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        
        if (!chatai_valid_widget_id($widget_id)) {
            wp_send_json_error(__('Invalid Widget ID. Copy the complete UUID or legacy wgt_ ID from the dashboard.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        $response = wp_safe_remote_head('https://chatagentix.com/api/widget/' . rawurlencode($widget_id) . '/embed', array(
            'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 1024,
        ));
        if (is_wp_error($response)) {
            wp_send_json_error(__('Could not reach ChatAgentix. Check your server HTTPS/firewall settings and try again.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status === 404) {
            wp_send_json_error(__('Widget not found or inactive. Check its ID and activation in ChatAgentix.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        $type = wp_remote_retrieve_header($response, 'content-type');
        if ($status !== 200 || !preg_match('/(?:javascript|ecmascript)/i', $type)) {
            wp_send_json_error(__('The server did not return a widget script. Please try again later.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        wp_send_json_success(__('Widget script is reachable. Save your settings. Also check that website deployment is not paused in your dashboard.', 'worldpulse-ai-employee-chat-voice-phone'));
    }
    
    /**
     * Save settings (AJAX)
     */
    public function save_settings() {
        check_ajax_referer('chatai_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions.', 'worldpulse-ai-employee-chat-voice-phone'));
        }
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized inside sanitize_settings().
        $settings = $this->sanitize_settings(wp_unslash($_POST['settings'] ?? array()));
        update_option('chatai_widget_settings', $settings);
        
        wp_send_json_success(__('Settings saved successfully!', 'worldpulse-ai-employee-chat-voice-phone'));
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        $this->init_settings();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up if needed
    }
}

// Initialize the plugin
new ChatAI_Widget_Plugin();

/**
 * Shortcode launcher for the hosted floating widget (not an iframe).
 */
function chatai_widget_shortcode($atts) {
    $atts = shortcode_atts(array(
        'widget_id' => '',
        'title' => 'Chat Support',
        'height' => '400px',
    ), $atts);
    
    if (!chatai_should_show_widget()) {
        return '';
    }
    if (empty($atts['widget_id'])) {
        $atts['widget_id'] = chatai_widget_settings()['widget_id'];
    }
    if (!chatai_valid_widget_id($atts['widget_id'])) {
        return '<p>' . esc_html__('ChatAgentix Widget ID is required.', 'worldpulse-ai-employee-chat-voice-phone') . '</p>';
    }
    
    chatai_enqueue_widget($atts['widget_id']);
    wp_enqueue_script('chatai-widget-launcher', CHATAI_PLUGIN_URL . 'assets/launcher.js', array(), CHATAI_PLUGIN_VERSION, true);
    return sprintf(
        '<button type="button" class="chatai-widget-launcher" data-widget-id="%s">%s</button>',
        esc_attr($atts['widget_id']),
        esc_html($atts['title'])
    );
}
add_shortcode('chatai_widget', 'chatai_widget_shortcode');

/**
 * Widget class for WordPress widgets
 */
class ChatAI_Widget extends WP_Widget {
    
    public function __construct() {
        parent::__construct(
            'chatai_widget',
            __('ChatAgentix Widget', 'worldpulse-ai-employee-chat-voice-phone'),
            array('description' => __('Add a ChatAgentix widget to your sidebar', 'worldpulse-ai-employee-chat-voice-phone'))
        );
    }
    
    public function widget($args, $instance) {
        // Theme-supplied wrapper markup, printed as WordPress core widgets do.
        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        
        if (!empty($instance['title'])) {
            echo $args['before_title'] . esc_html(apply_filters('widget_title', $instance['title'])) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        
        if (!empty($instance['widget_id'])) {
            echo wp_kses_post(chatai_widget_shortcode(array('widget_id' => $instance['widget_id'])));
        }
        
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    
    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : __('Chat Support', 'worldpulse-ai-employee-chat-voice-phone');
        $widget_id = !empty($instance['widget_id']) ? $instance['widget_id'] : '';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo esc_attr($title); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('widget_id')); ?>"><?php esc_html_e('Widget ID:', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('widget_id')); ?>" name="<?php echo esc_attr($this->get_field_name('widget_id')); ?>" type="text" value="<?php echo esc_attr($widget_id); ?>">
        </p>
        <?php
    }
    
    public function update($new_instance, $old_instance) {
        $instance = array();
        $instance['title'] = (!empty($new_instance['title'])) ? sanitize_text_field($new_instance['title']) : '';
        $instance['widget_id'] = (!empty($new_instance['widget_id'])) ? sanitize_text_field($new_instance['widget_id']) : '';
        return $instance;
    }
}

// Register the widget
function chatai_register_widget() {
    register_widget('ChatAI_Widget');
}
add_action('widgets_init', 'chatai_register_widget');
