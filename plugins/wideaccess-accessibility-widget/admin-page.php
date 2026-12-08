<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Helper: Get setting from custom table (with caching)
 */
function wideaccess_get_setting($key, $default = '') {
    // Try to get from cache first
    $cache_key = 'wideaccess_setting_' . $key;
    $cached_value = wp_cache_get($cache_key, 'wideaccess_settings');
    
    // If found in cache, return it (handle false as "not found" vs null as "found but empty")
    if ($cached_value !== false) {
        // If cached value is null, it means the setting doesn't exist in DB, return default
        if ($cached_value === null) {
            return $default;
        }
        return $cached_value;
    }
    
    // Not in cache, query database
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
    $value = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM " . esc_sql($wideaccess_table_name) . " WHERE setting_key = %s", $key)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Store in cache (store null if not found to avoid repeated DB queries)
    if ($value === null) {
        wp_cache_set($cache_key, null, 'wideaccess_settings', 3600); // Cache for 1 hour
        return $default;
    }

    // Cache the value for 1 hour
    wp_cache_set($cache_key, $value, 'wideaccess_settings', 3600);
    return $value;
}

/**
 * Helper: Check if current site has premium/pro access
 */
function wideaccess_is_premium() {
    // Premium is enabled only when license is activated
    return wideaccess_get_setting('wideaccess_license_enabled', '0') === '1';
}

/**
 * AJAX Handler: Save statement content
 */
function wideaccess_save_statement_ajax() {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }
    
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    $wideaccess_statement_content = isset($_POST['statement_content']) ? wp_kses_post(wp_unslash($_POST['statement_content'])) : '';
    $wideaccess_company_name = isset($_POST['company_name']) ? sanitize_text_field(wp_unslash($_POST['company_name'])) : '';
    $wideaccess_company_website = isset($_POST['company_website']) ? sanitize_text_field(wp_unslash($_POST['company_website'])) : '';
    $wideaccess_business_email = isset($_POST['business_email']) ? sanitize_email(wp_unslash($_POST['business_email'])) : '';
    
    // Save all fields
    $wideaccess_fields = [
        'wideaccess_statement_content' => $wideaccess_statement_content,
        'wideaccess_company_name' => $wideaccess_company_name,
        'wideaccess_company_website' => $wideaccess_company_website,
        'wideaccess_business_email' => $wideaccess_business_email
    ];
    
    foreach ($wideaccess_fields as $wideaccess_key => $wideaccess_value) {
        $wpdb->replace($wideaccess_table_name, [
            'setting_key' => $wideaccess_key,
            'setting_value' => $wideaccess_value
        ]);
        
        // Update cache after DB write
        $cache_key = 'wideaccess_setting_' . $wideaccess_key;
        wp_cache_set($cache_key, $wideaccess_value, 'wideaccess_settings', 3600);
    }
    
    // Invalidate the all_settings cache since we've updated settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
    
    wp_send_json_success('Statement saved successfully');
}
add_action('wp_ajax_wideaccess_save_statement', 'wideaccess_save_statement_ajax');

/**
 * Helper: Save settings to custom table
 */
function wideaccess_save_settings() {
    if (!current_user_can('manage_options') || !isset($_POST['wideaccess_settings_nonce'])) {
        return;
    }

    $wideaccess_nonce = isset($_POST['wideaccess_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['wideaccess_settings_nonce'])) : '';
    if (!wp_verify_nonce($wideaccess_nonce, 'wideaccess_save_settings')) {
        return;
    }

    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';

    // Define field defaults for checkboxes
    $field_defaults = [
        // Hide settings (default to 0 - not hidden)
        'wideaccess_hide_desktop' => '0',
        'wideaccess_hide_tablet' => '0',
        'wideaccess_hide_mobile' => '0',
        'wideaccess_hide_logo' => '0',
        // Module settings with their default values
        'module_text_size' => '1',
        'module_letter_spacing' => '1',
        'module_line_height' => '1',
        'module_readable_font' => '1',
        'module_text_magnifier' => '0',
        'module_aligned_text' => '1',
        'module_text_to_speech' => '0',
        'module_dyslexia_mode' => '0',
        'module_high_contrast' => '1',
        'module_grayscale_mode' => '0',
        'module_low_saturation' => '0',
        'module_high_saturation' => '0',
        'module_hide_media' => '0',
        'module_highlight_links' => '1',
        'module_focus_tunnel' => '0',
        'module_reading_line' => '0',
        'module_big_cursor' => '1',
        'module_mute_sounds' => '0',
        // Profiles settings
        'wideaccess_profiles_enabled' => '0',
        // Statement settings
        'wideaccess_show_statement' => '0',
        'wideaccess_statement_confirmed' => '0',
    ];

    $fields = [
        'wideaccess_icon',
        'wideaccess_icon_size',
        'wideaccess_custom_size',
        'wideaccess_icon_color',
        'wideaccess_widget_language',
        'wideaccess_desktop_position',
        'wideaccess_tablet_position',
        'wideaccess_mobile_position',
        'wideaccess_desktop_vertical_offset',
        'wideaccess_desktop_horizontal_offset',
        'wideaccess_tablet_vertical_offset',
        'wideaccess_tablet_horizontal_offset',
        'wideaccess_mobile_vertical_offset',
        'wideaccess_mobile_horizontal_offset',
        'wideaccess_hide_desktop',
        'wideaccess_hide_tablet',
        'wideaccess_hide_mobile',
        'wideaccess_hide_logo',
        // Module settings
        'module_text_size',
        'module_letter_spacing',
        'module_line_height',
        'module_readable_font',
        'module_text_magnifier',
        'module_aligned_text',
        'module_text_to_speech',
        'module_dyslexia_mode',
        'module_high_contrast',
        'module_grayscale_mode',
        'module_low_saturation',
        'module_high_saturation',
        'module_hide_media',
        'module_highlight_links',
        'module_focus_tunnel',
        'module_reading_line',
        'module_big_cursor',
        'module_mute_sounds',
        // Profiles settings
        'wideaccess_profiles_enabled',
        // Statement settings
        'wideaccess_show_statement',
        'wideaccess_statement_mode',
        'wideaccess_statement_language',
        'wideaccess_company_name',
        'wideaccess_business_email',
        'wideaccess_company_website',
        'wideaccess_statement_content',
        'wideaccess_statement_link',
        'wideaccess_statement_confirmed',
    ];

    $is_premium = (wideaccess_get_setting('wideaccess_license_enabled', '0') === '1');

    foreach ($fields as $field) {
        if ($field === 'wideaccess_statement_content') {
            // Handle HTML content specially
            $value = isset($_POST[$field]) ? wp_kses_post(wp_unslash($_POST[$field])) : '';
        } else {
            // For checkboxes, if not present in POST, it means they are unchecked (value = 0)
            if (isset($field_defaults[$field])) {
                // Checkbox field - if present, it's checked (1), if not present, it's unchecked (0)
                $value = isset($_POST[$field]) ? '1' : '0';
            } else {
                // Regular field
                $value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : '';
            }
        }
        
        // Enforce premium gating at save: premium-only flags are forced off if not premium
        if (!$is_premium) {
            // Premium-only controls
            if ($field === 'wideaccess_hide_logo') {
                $value = '0';
            }
            if ($field === 'wideaccess_widget_language') {
                // prevent saving 'auto' when not premium
                if ($value === 'auto') {
                    $value = 'en';
                }
            }
            if ($field === 'wideaccess_profiles_enabled') {
                // Profiles is premium-only
                $value = '0';
            }
        }
        
        $wpdb->replace($wideaccess_table_name, [
            'setting_key'   => $field,
            'setting_value' => $value,
        ]);
        
        // Update cache after DB write
        $cache_key = 'wideaccess_setting_' . $field;
        wp_cache_set($cache_key, $value, 'wideaccess_settings', 3600);
    }
    
    // Invalidate the all_settings cache since we've updated settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');

    add_settings_error('wideaccess_messages', 'wideaccess_message', 'Settings Saved', 'updated');
    
    // Redirect back to the admin page to prevent resubmission
    wp_safe_redirect(admin_url('admin.php?page=wideaccess-accessibility-widget&settings-updated=true'));
    exit;
}
add_action('admin_post_wideaccess_save_settings', 'wideaccess_save_settings');


/**
 * Render admin page
 */
function wideaccess_plugin_welcome_page() {
    ?>
  <div class="wideaccess-admin-wrapper">
    <!-- Header -->
    <div class="wideaccess-header">
      <div class="wideaccess-logo">
        <div class="logo-icon">
          <img src="<?php echo esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/wideaccess_logo_light.svg'); ?>" alt="WideAccess Logo" style="width: 100%; height: 100%; object-fit: contain;">
        </div>
        <h1>WideAccess</h1>
      </div>
      <div class="wideaccess-header-actions">
        <a href="https://wideaccess.ca/support" target="_blank" rel="noopener noreferrer" class="wideaccess-btn wideaccess-btn-secondary">Support</a>
        <button type="submit" form="wideaccess-settings-form" class="wideaccess-btn wideaccess-btn-primary">Save Changes</button>
      </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="wideaccess-nav">
      <a href="#widget" class="nav-tab nav-tab-active" data-tab="widget">
        Widget
      </a>
      <a href="#modules" class="nav-tab" data-tab="modules">
        Modules
      </a>
      <a href="#statement" class="nav-tab" data-tab="statement">
        Statement
      </a>
      <a href="#settings" class="nav-tab pro-license-tab" data-tab="settings">
        PRO License
      </a>
    </div>

    <?php 
      $license_failed = wideaccess_get_setting('wideaccess_license_failed', '0') === '1';
      if ($license_failed): ?>
      <div class="wideaccess-license-alert">
        <span>License verification failed. Please renew your subscription or contact support.</span>
        <button type="button" id="wideaccess-dismiss-alert" class="wideaccess-btn wideaccess-btn-dismiss">Dismiss</button>
      </div>
    <?php endif; ?>

    <!-- Main Content -->
    <div class="wideaccess-main">
      <?php settings_errors('wideaccess_messages'); ?>
      
      <!-- Single Form for All Tabs -->
      <form id="wideaccess-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wideaccess-form">
        <input type="hidden" name="action" value="wideaccess_save_settings">
        <?php wp_nonce_field('wideaccess_save_settings', 'wideaccess_settings_nonce'); ?>
        
        <!-- Widget Tab -->
        <div id="widget-tab" class="tab-content active">
          <div class="wideaccess-content-grid">
            <!-- Left Column - Settings -->
            <div class="wideaccess-settings-column">
              <?php include WIDEACCESS_PLUGIN_DIR.'partials/design-tab.php'; ?>
            </div>
            
            <!-- Right Column - Live Preview -->
            <div class="wideaccess-preview-column">
              <?php include WIDEACCESS_PLUGIN_DIR.'partials/preview-tab.php'; ?>
            </div>
          </div>
        </div>

        <!-- Modules Tab -->
        <div id="modules-tab" class="tab-content">
          <?php include WIDEACCESS_PLUGIN_DIR.'partials/modules-tab.php'; ?>
        </div>
        
        <!-- Statement Tab -->
        <div id="statement-tab" class="tab-content">
          <?php include WIDEACCESS_PLUGIN_DIR.'partials/statement-tab.php'; ?>
        </div>
        
        <!-- Settings Tab -->
        <div id="settings-tab" class="tab-content">
          <!-- License Activation Section -->
          <div class="wideaccess-card" style="margin-top: 16px;">
            <h3>License Activation</h3>
            
            <?php 
            $license_key = wideaccess_get_setting('wideaccess_license_key', '');
            $license_enabled_flag = wideaccess_get_setting('wideaccess_license_enabled', '0');
            // PRO is considered active when DB flag is enabled (license key optional)
            $is_activated = ($license_enabled_flag === '1');
            ?>
            
            <?php if (!$is_activated): ?>
              <!-- License Activation Form -->
              <div class="wideaccess-section">
                <p class="module-description" style="margin-bottom: 20px;">
                  Enter your license key to activate premium features. <strong>This must be the same domain you used when purchasing the subscription.</strong>
                </p>
                
                <div class="license-activation-form">
                  <div class="field-group">
                    <label for="license_key_input">License Key</label>
                    <input type="text" id="license_key_input" class="company-input" placeholder="WP-XXXX-XXXX-XXXX-XXXX" style="max-width: 400px;">
                    <p class="field-description">Provided after purchase via email or customer portal</p>
                  </div>
                  
                  <div class="field-group" style="margin-top: 16px;">
                    <label for="license_domain_input">Domain</label>
                    <input type="text" id="license_domain_input" class="company-input" placeholder="example.com" value="" style="max-width: 400px;">
                    <p class="field-description">Enter the exact domain you used during purchase (e.g., example.com).</p>
                  </div>
                  
                  <div style="margin-top: 16px; display: flex; gap: 12px; align-items: center;">
                    <a href="https://wideaccess.ca/" target="_blank" rel="noopener noreferrer" class="wideaccess-btn wideaccess-btn-green">
                      Buy
                    </a>
                    <button type="button" id="activate-license-btn" class="wideaccess-btn wideaccess-btn-primary">
                      Activate License
                    </button>
                  </div>
                  
                  <div id="license-activation-message" style="margin-top: 16px; display: none;"></div>
                </div>
              </div>
            <?php else: ?>
              <!-- License Info (Activated) -->
              <div class="wideaccess-section">
                <div class="license-info-display">
                  <div class="license-info-row">
                    <span class="license-info-label">License Key:</span>
                    <span class="license-info-value"><code><?php echo esc_html($license_key); ?></code></span>
                    <input type="hidden" id="license_key_value" value="<?php echo esc_attr($license_key); ?>" />
                  </div>
                  <div class="license-info-row">
                    <span class="license-info-label">Status:</span>
                    <span class="license-info-value">
                      <?php if ($license_enabled_flag === '1'): ?>
                        <span class="premium-badge" style="background: linear-gradient(135deg, #10b981, #059669);">ACTIVE</span>
                      <?php else: ?>
                        <span class="premium-badge" style="background: linear-gradient(135deg, #6b7280, #4b5563);">INACTIVE</span>
                      <?php endif; ?>
                    </span>
                  </div>
                  <?php $licensed_domain = wideaccess_get_setting('wideaccess_license_domain', str_replace(['http://', 'https://', 'www.'], '', get_site_url())); ?>
                  <div class="license-info-row">
                    <span class="license-info-label">Domain:</span>
                    <span class="license-info-value"><code><?php echo esc_html($licensed_domain); ?></code></span>
                    <input type="hidden" id="license_domain_value" value="<?php echo esc_attr($licensed_domain); ?>" />
                  </div>
                  
                  <?php 
                  $expires_at = wideaccess_get_setting('wideaccess_license_expires_at', '');
                  if (!empty($expires_at)): 
                  ?>
                  <div class="license-info-row">
                    <span class="license-info-label">Expires:</span>
                    <span class="license-info-value"><?php echo esc_html(gmdate('F j, Y', strtotime($expires_at))); ?></span>
                  </div>
                  <?php endif; ?>
                </div>
                
                <div style="margin-top: 20px; display: flex; gap: 12px; align-items: center;">
                  <button type="button" id="deactivate-license-btn" class="wideaccess-btn wideaccess-btn-secondary">
                    Deactivate License
                  </button>
                  <button type="button" id="verify-license-btn" class="wideaccess-btn wideaccess-btn-secondary">
                    Verify License
                  </button>
                </div>
                <p class="field-description" style="margin-top: 12px;">
                    Deactivating here will disable premium features on this site. To stop future charges, please <a href="https://wideaccess.ca" target="_blank" rel="noopener noreferrer">unsubscribe</a> in your WideAccess account portal.
                  </p>
                
                <div id="license-action-message" style="margin-top: 16px; display: none;"></div>
              </div>
            <?php endif; ?>
          </div>
          
          
        </div>
      </form>
    </div>
  </div>
    <?php
}