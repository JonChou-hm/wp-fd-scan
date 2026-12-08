<?php
/**
 * Admin Pages Handler
 */

if (!defined('ABSPATH')) {
    exit;
}

class PBMC_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        // Main menu
        add_menu_page(
            __('Affiliate Links', 'publishermagic-link-converter-for-impact-com'),
            __('Affiliate Links', 'publishermagic-link-converter-for-impact-com'),
            'manage_options',
            'publisher-affiliate-links',
            array($this, 'render_converter_page'),
            'dashicons-admin-links',
            30
        );
        
        // Link Converter (same as main)
        add_submenu_page(
            'publisher-affiliate-links',
            __('Link Converter', 'publishermagic-link-converter-for-impact-com'),
            __('Link Converter', 'publishermagic-link-converter-for-impact-com'),
            'manage_options',
            'publisher-affiliate-links',
            array($this, 'render_converter_page')
        );
        
        // Bulk Converter
        add_submenu_page(
            'publisher-affiliate-links',
            __('Bulk Converter', 'publishermagic-link-converter-for-impact-com'),
            __('Bulk Converter', 'publishermagic-link-converter-for-impact-com'),
            'manage_options',
            'publisher-affiliate-bulk',
            array($this, 'render_bulk_page')
        );
        
        // Settings
        add_submenu_page(
            'publisher-affiliate-links',
            __('Settings', 'publishermagic-link-converter-for-impact-com'),
            __('Settings', 'publishermagic-link-converter-for-impact-com'),
            'manage_options',
            'publisher-affiliate-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('pbmc_settings_group', 'pbmc_settings', array($this, 'sanitize_settings'));
    }
    
    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();
        
        if (isset($input['account_sid'])) {
            $sanitized['account_sid'] = trim(sanitize_text_field($input['account_sid']));
        }
        
        if (isset($input['auth_token'])) {
            // Auth tokens can contain special characters, don't overly sanitize
            $sanitized['auth_token'] = trim(wp_unslash($input['auth_token']));
        }
        
        if (isset($input['default_program_id'])) {
            $sanitized['default_program_id'] = trim(sanitize_text_field($input['default_program_id']));
        }
        
        if (isset($input['default_media_partner_id'])) {
            $sanitized['default_media_partner_id'] = trim(sanitize_text_field($input['default_media_partner_id']));
        }

        return $sanitized;
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $settings = get_option('pbmc_settings', array());
        $account_sid = isset($settings['account_sid']) ? $settings['account_sid'] : '';
        $auth_token = isset($settings['auth_token']) ? $settings['auth_token'] : '';
        $default_program_id = isset($settings['default_program_id']) ? $settings['default_program_id'] : '';
        $default_media_partner_id = isset($settings['default_media_partner_id']) ? $settings['default_media_partner_id'] : '';
        ?>
        <div class="wrap pbmc-settings-page">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php settings_errors('pbmc_messages'); ?>
            
            <div class="pbmc-card">
                <h2><?php esc_html_e('Impact API Authentication', 'publishermagic-link-converter-for-impact-com'); ?></h2>
                <p class="description">
                    <?php esc_html_e('Enter your Impact partner API credentials. You can find these in your network account settings.', 'publishermagic-link-converter-for-impact-com'); ?>
                    <br>
                    <a href="https://integrations.impact.com/impact-publisher/reference/authentication" target="_blank">
                        <?php esc_html_e('View Partner API Documentation', 'publishermagic-link-converter-for-impact-com'); ?>
                    </a>
                </p>
                
                <form method="post" action="options.php">
                    <?php settings_fields('pbmc_settings_group'); ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="account_sid"><?php esc_html_e('Account SID', 'publishermagic-link-converter-for-impact-com'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="account_sid" 
                                       name="pbmc_settings[account_sid]" 
                                       value="<?php echo esc_attr($account_sid); ?>" 
                                       class="regular-text" 
                                       required>
                                <p class="description">
                                    <?php esc_html_e('Your partner account SID (found in API settings)', 'publishermagic-link-converter-for-impact-com'); ?>
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="auth_token"><?php esc_html_e('Auth Token', 'publishermagic-link-converter-for-impact-com'); ?></label>
                            </th>
                            <td>
                                <input type="password" 
                                       id="auth_token" 
                                       name="pbmc_settings[auth_token]" 
                                       value="<?php echo esc_attr($auth_token); ?>" 
                                       class="regular-text" 
                                       required>
                                <p class="description">
                                    <?php esc_html_e('Your API auth token', 'publishermagic-link-converter-for-impact-com'); ?>
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="default_program_id"><?php esc_html_e('Default Program ID', 'publishermagic-link-converter-for-impact-com'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="default_program_id" 
                                       name="pbmc_settings[default_program_id]" 
                                       value="<?php echo esc_attr($default_program_id); ?>" 
                                       class="regular-text">
                                <p class="description">
                                    <?php esc_html_e('Default Program/Campaign ID (optional)', 'publishermagic-link-converter-for-impact-com'); ?>
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="default_media_partner_id"><?php esc_html_e('Media Property ID', 'publishermagic-link-converter-for-impact-com'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="default_media_partner_id" 
                                       name="pbmc_settings[default_media_partner_id]" 
                                       value="<?php echo esc_attr($default_media_partner_id); ?>" 
                                       class="regular-text">
                                <p class="description">
                                    <?php esc_html_e('Your media property ID (optional - only if required by specific programs)', 'publishermagic-link-converter-for-impact-com'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                    
                    <?php submit_button(__('Save Settings', 'publishermagic-link-converter-for-impact-com')); ?>
                </form>
                
                <hr>
                
                <h3><?php esc_html_e('Test Connection', 'publishermagic-link-converter-for-impact-com'); ?></h3>
                <p>
                    <button type="button" id="pbmc-test-connection" class="button button-secondary">
                        <?php esc_html_e('Test API Connection', 'publishermagic-link-converter-for-impact-com'); ?>
                    </button>
                </p>
                <div id="pbmc-test-result" style="display:none;"></div>
                
              
            </div>
        </div>
        <?php
    }
    
    /**
     * Render link converter page
     */
    public function render_converter_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $api = new PBMC_API();
        $settings = get_option('pbmc_settings', array());
        
        ?>
        <div class="wrap pbmc-converter-page">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php if (!$api->is_configured()): ?>
                <div class="notice notice-warning">
                    <p>
                        <?php esc_html_e('Please configure your API credentials first.', 'publishermagic-link-converter-for-impact-com'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=publisher-affiliate-settings')); ?>">
                            <?php esc_html_e('Go to Settings', 'publishermagic-link-converter-for-impact-com'); ?>
                        </a>
                    </p>
                </div>
            <?php else: ?>
                
                <div class="pbmc-card">
                    <h2><?php esc_html_e('Convert Link to Tracking Link', 'publishermagic-link-converter-for-impact-com'); ?></h2>
                    
                    <form id="pbmc-converter-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="program_id"><?php esc_html_e('Select Brand/Program', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <select id="program_id" name="program_id" class="regular-text" required>
                                        <option value=""><?php esc_html_e('Loading programs...', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e('Select the brand/program for the tracking link', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="deep_link"><?php esc_html_e('Link to Convert', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <input type="url" 
                                           id="deep_link" 
                                           name="deep_link" 
                                           value="" 
                                           class="regular-text" 
                                           placeholder="https://example.com/product">
                                    <p class="description">
                                        <?php esc_html_e('Enter the URL to convert. Leave empty for a general tracking link.', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                        
                        <p class="submit">
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Generate Tracking Link', 'publishermagic-link-converter-for-impact-com'); ?>
                            </button>
                        </p>
                    </form>
                    
                    <div id="pbmc-converter-result" style="display:none;">
                        <hr>
                        <h3><?php esc_html_e('Generated Tracking Link', 'publishermagic-link-converter-for-impact-com'); ?></h3>
                        <div class="pbmc-result-box">
                            <input type="text" id="pbmc-result-url" class="regular-text" readonly>
                            <button type="button" class="button button-secondary" id="pbmc-copy-btn">
                                <?php esc_html_e('Copy', 'publishermagic-link-converter-for-impact-com'); ?>
                            </button>
                        </div>
                    </div>
                    
                    <div id="pbmc-converter-error" class="notice notice-error" style="display:none; margin-top: 20px;">
                        <p></p>
                    </div>
                </div>
                
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Render bulk converter page
     */
    public function render_bulk_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $api = new PBMC_API();
        
        $post_types = get_post_types(array('public' => true), 'objects');
        
        ?>
        <div class="wrap pbmc-bulk-page">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php if (!$api->is_configured()): ?>
                <div class="notice notice-warning">
                    <p>
                        <?php esc_html_e('Please configure your API credentials first.', 'publishermagic-link-converter-for-impact-com'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=publisher-affiliate-settings')); ?>">
                            <?php esc_html_e('Go to Settings', 'publishermagic-link-converter-for-impact-com'); ?>
                        </a>
                    </p>
                </div>
            <?php else: ?>
                
                <div class="pbmc-card">
                    <h2><?php esc_html_e('Bulk Convert Links', 'publishermagic-link-converter-for-impact-com'); ?></h2>
                    
                    <div class="pbmc-stats">
                        <div class="pbmc-stat-item">
                            <span class="pbmc-stat-number" id="pbmc-total-items">-</span>
                            <span class="pbmc-stat-label"><?php esc_html_e('Total Items', 'publishermagic-link-converter-for-impact-com'); ?></span>
                        </div>
                        
                        <div class="pbmc-stat-item">
                            <span class="pbmc-stat-number" id="pbmc-matching-items">-</span>
                            <span class="pbmc-stat-label"><?php esc_html_e('Matching Items', 'publishermagic-link-converter-for-impact-com'); ?></span>
                        </div>
                        
                        <div class="pbmc-stat-item">
                            <span class="pbmc-stat-number" id="pbmc-ready-items">-</span>
                            <span class="pbmc-stat-label"><?php esc_html_e('Need Conversion', 'publishermagic-link-converter-for-impact-com'); ?></span>
                        </div>
                    </div>
                    
                    <form id="pbmc-bulk-form">
                        <input type="hidden" id="pbmc-total-courses" value="0">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="bulk_program_id"><?php esc_html_e('Select Brand/Program', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <select id="bulk_program_id" name="program_id" class="regular-text" required>
                                        <option value=""><?php esc_html_e('Loading programs...', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e('Select the brand/program to use for all matching links', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="pbmc_target_post_type"><?php esc_html_e('Target Post Type', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <select id="pbmc_target_post_type" class="regular-text">
                                        <?php foreach ($post_types as $post_type): ?>
                                            <option value="<?php echo esc_attr($post_type->name); ?>" <?php selected('post', $post_type->name); ?>>
                                                <?php echo esc_html($post_type->label . ' (' . $post_type->name . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e('Select post, page, or any custom post type.', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="pbmc_source_mode"><?php esc_html_e('Check Links In', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <select id="pbmc_source_mode" class="regular-text">
                                        <option value="meta_field"><?php esc_html_e('Custom Field', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                        <option value="post_content"><?php esc_html_e('Post/Page Content', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                    </select>
                                </td>
                            </tr>
                            <tr class="pbmc-meta-only-row">
                                <th scope="row">
                                    <label for="pbmc_storage_engine"><?php esc_html_e('Field Storage Engine', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <select id="pbmc_storage_engine" class="regular-text">
                                        <option value="postmeta"><?php esc_html_e('WordPress Post Meta', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                        <option value="acf"><?php esc_html_e('Advanced Custom Fields (ACF)', 'publishermagic-link-converter-for-impact-com'); ?></option>
                                    </select>
                                </td>
                            </tr>
                            <tr class="pbmc-meta-only-row">
                                <th scope="row">
                                    <label for="pbmc_source_meta_key"><?php esc_html_e('Source URL Field Key', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="pbmc_source_meta_key" class="regular-text" value="affiliate_source_url">
                                    <p class="description">
                                        <?php esc_html_e('Field key that stores the URL to convert.', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="pbmc_converted_flag_key"><?php esc_html_e('Converted Flag Key', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="pbmc_converted_flag_key" class="regular-text" value="affiliate_converted">
                                    <p class="description">
                                        <?php esc_html_e('Used to skip already converted items.', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="url_filter"><?php esc_html_e('Filter by URL', 'publishermagic-link-converter-for-impact-com'); ?></label>
                                </th>
                                <td>
                                    <input type="text" 
                                           id="url_filter" 
                                           name="url_filter" 
                                           class="regular-text" 
                                           placeholder="https://www.coursera.org/">
                                    <p class="description">
                                        <?php esc_html_e('Only convert links that start with this URL (optional)', 'publishermagic-link-converter-for-impact-com'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                        
                        <p class="submit">
                            <button type="button" id="pbmc-filter-btn" class="button button-secondary">
                                <?php esc_html_e('Check Matching Items', 'publishermagic-link-converter-for-impact-com'); ?>
                            </button>
                            <button type="submit" class="button button-primary">
                                <?php esc_html_e('Start Bulk Conversion', 'publishermagic-link-converter-for-impact-com'); ?>
                            </button>
                        </p>
                    </form>
                    
                    <div id="pbmc-filter-results" style="display:none; margin-top: 20px;">
                        <hr>
                        <h3><?php esc_html_e('Matching Items', 'publishermagic-link-converter-for-impact-com'); ?> <span id="pbmc-filter-count"></span></h3>
                        <div id="pbmc-filter-list" style="max-height: 400px; overflow-y: auto; border: 1px solid #ddd; padding: 15px; background: #f9f9f9; border-radius: 4px;"></div>
                    </div>
                    
                    <div id="pbmc-bulk-progress" style="display:none;">
                        <hr>
                        <h3><?php esc_html_e('Conversion Progress', 'publishermagic-link-converter-for-impact-com'); ?></h3>
                        <div class="pbmc-progress-bar">
                            <div class="pbmc-progress-fill" id="pbmc-progress-fill"></div>
                        </div>
                        <p id="pbmc-progress-text">0 / 0</p>
                        <div id="pbmc-progress-log" class="pbmc-log"></div>
                    </div>
                </div>
                
            <?php endif; ?>
        </div>
        <?php
    }

}

// Initialize admin
new PBMC_Admin();

