<?php
/**
 * ChatAgentix admin settings page
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$chatai_settings = chatai_widget_settings();
$chatai_pages = get_pages();
$chatai_roles = wp_roles()->get_names();
?>

<div class="wrap chatai-admin">
    <h1><?php esc_html_e('ChatAgentix Widget Settings', 'worldpulse-ai-employee-chat-voice-phone'); ?></h1>
    
    <div class="chatai-admin-header">
        <div class="chatai-logo">
            <h2>ChatAgentix</h2>
            <p><?php esc_html_e('Your AI employee for chat, voice and store sales, in 100+ languages', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
        </div>
        <div class="chatai-status">
            <div class="status-indicator <?php echo $chatai_settings['enabled'] ? 'active' : 'inactive'; ?>">
                <span class="status-dot"></span>
                <?php echo esc_html($chatai_settings['enabled'] ? __('Active', 'worldpulse-ai-employee-chat-voice-phone') : __('Inactive', 'worldpulse-ai-employee-chat-voice-phone')); ?>
            </div>
        </div>
    </div>

    <?php settings_errors('chatai_widget_settings'); ?>
    <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by WordPress after a save.
    if (isset($_GET['settings-updated']) && !get_settings_errors('chatai_widget_settings')): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e('Settings saved successfully!', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
        </div>
    <?php endif; ?>

    <div class="chatai-admin-content">
        <div class="chatai-main">
            <form method="post" action="options.php" id="chatai-settings-form">
                <?php settings_fields('chatai_widget_settings'); ?>
                
                <div class="chatai-tabs">
                    <nav class="chatai-tab-nav">
                        <a href="#basic" class="tab-link active"><?php esc_html_e('Basic Settings', 'worldpulse-ai-employee-chat-voice-phone'); ?></a>
                        <a href="#appearance" class="tab-link"><?php esc_html_e('Appearance', 'worldpulse-ai-employee-chat-voice-phone'); ?></a>
                        <a href="#display" class="tab-link"><?php esc_html_e('Display Rules', 'worldpulse-ai-employee-chat-voice-phone'); ?></a>
                        <a href="#advanced" class="tab-link"><?php esc_html_e('Advanced', 'worldpulse-ai-employee-chat-voice-phone'); ?></a>
                    </nav>

                    <!-- Basic Settings Tab -->
                    <div id="basic" class="tab-content active">
                        <div class="chatai-card">
                            <h3><?php esc_html_e('Widget Configuration', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            <p class="description"><?php esc_html_e('Connect your ChatAgentix widget to your WordPress site.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="widget_id"><?php esc_html_e('Widget ID', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" id="widget_id" name="chatai_widget_settings[widget_id]" 
                                               value="<?php echo esc_attr($chatai_settings['widget_id']); ?>" 
                                               class="regular-text" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" />
                                        <p class="description">
                                            <?php esc_html_e('Your ChatAgentix Widget ID. You can find this in your', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                            <a href="https://chatagentix.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('ChatAgentix dashboard', 'worldpulse-ai-employee-chat-voice-phone'); ?></a> <?php esc_html_e('after creating a chat widget. UUID and legacy wgt_ IDs are supported; no API key is needed.', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                        </p>
                                        <p>
                                            <button type="button" class="button" id="chatai-test-connection"><?php esc_html_e('Test Widget Connection', 'worldpulse-ai-employee-chat-voice-phone'); ?></button>
                                            <span id="chatai-test-result"></span>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="chatai-card">
                            <h3><?php esc_html_e('Widget Settings', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="enabled"><?php esc_html_e('Enable Widget', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <label for="enabled">
                                            <input type="checkbox" id="enabled" name="chatai_widget_settings[enabled]" 
                                                   value="1" <?php checked($chatai_settings['enabled']); ?> />
                                            <?php esc_html_e('Show the chat widget on your website', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                        </label>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="auto_embed"><?php esc_html_e('Automatic Placement', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <label><input type="checkbox" id="auto_embed" name="chatai_widget_settings[auto_embed]" value="1" <?php checked($chatai_settings['auto_embed']); ?> />
                                            <?php esc_html_e('Load on allowed pages automatically. Turn off to load only where a shortcode or sidebar launcher is placed.', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                        </label>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <?php esc_html_e('Title and Welcome Message', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                    </th>
                                    <td>
                                        <p><?php esc_html_e('Edit these in your ChatAgentix dashboard. The hosted widget uses the dashboard values, not local WordPress appearance settings.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- Appearance Tab -->
                    <div id="appearance" class="tab-content">
                        <div class="chatai-card">
                            <h3><?php esc_html_e('Widget Appearance', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            
                            <p><?php esc_html_e('Colors, position, title, welcome message, voice and branding are managed in ChatAgentix. Older plugin versions showed local controls that did not affect the hosted widget.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            <p><a class="button button-primary" href="https://chatagentix.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open ChatAgentix Dashboard', 'worldpulse-ai-employee-chat-voice-phone'); ?></a></p>
                            <details><summary><?php esc_html_e('Previous local values (not applied to the widget)', 'worldpulse-ai-employee-chat-voice-phone'); ?></summary>
                            <fieldset disabled><table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="position"><?php esc_html_e('Position', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <select id="position" name="chatai_widget_settings[position]">
                                            <option value="bottom-right" <?php selected($chatai_settings['position'], 'bottom-right'); ?>>
                                                <?php esc_html_e('Bottom Right', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                            </option>
                                            <option value="bottom-left" <?php selected($chatai_settings['position'], 'bottom-left'); ?>>
                                                <?php esc_html_e('Bottom Left', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                            </option>
                                            <option value="top-right" <?php selected($chatai_settings['position'], 'top-right'); ?>>
                                                <?php esc_html_e('Top Right', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                            </option>
                                            <option value="top-left" <?php selected($chatai_settings['position'], 'top-left'); ?>>
                                                <?php esc_html_e('Top Left', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                            </option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="primary_color"><?php esc_html_e('Primary Color', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" id="primary_color" name="chatai_widget_settings[primary_color]" 
                                               value="<?php echo esc_attr($chatai_settings['primary_color']); ?>" 
                                               class="color-picker" />
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="secondary_color"><?php esc_html_e('Secondary Color', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" id="secondary_color" name="chatai_widget_settings[secondary_color]" 
                                               value="<?php echo esc_attr($chatai_settings['secondary_color']); ?>" 
                                               class="color-picker" />
                                    </td>
                                </tr>
                            </table></fieldset></details>
                        </div>

                        <div class="chatai-card">
                            <h3><?php esc_html_e('Previous Local Preview (Not Live)', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            <div class="widget-preview">
                                <div class="preview-container">
                                    <div id="widget-preview" class="widget-demo" 
                                         data-position="<?php echo esc_attr($chatai_settings['position']); ?>"
                                         data-primary="<?php echo esc_attr($chatai_settings['primary_color']); ?>"
                                         data-secondary="<?php echo esc_attr($chatai_settings['secondary_color']); ?>">
                                        <div class="demo-button">💬</div>
                                    </div>
                                </div>
                                <p class="description"><?php esc_html_e('This illustrates old local values only. Use the ChatAgentix dashboard and your storefront to preview the actual widget.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Display Rules Tab -->
                    <div id="display" class="tab-content">
                        <div class="chatai-card">
                            <h3><?php esc_html_e('Page Display Rules', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            <p class="description"><?php esc_html_e('Control where the chat widget appears on your site.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="show_on_pages"><?php esc_html_e('Show Only On', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <select id="show_on_pages" name="chatai_widget_settings[show_on_pages][]" multiple size="6" class="chatai-page-select">
                                            <option value=""><?php esc_html_e('All Pages (leave empty to show everywhere)', 'worldpulse-ai-employee-chat-voice-phone'); ?></option>
                                            <?php foreach ($chatai_pages as $chatai_page): ?>
                                                <option value="<?php echo esc_attr($chatai_page->ID); ?>" 
                                                        <?php selected(in_array($chatai_page->ID, (array)$chatai_settings['show_on_pages'])); ?>>
                                                    <?php echo esc_html($chatai_page->post_title); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p class="description"><?php esc_html_e('Select specific pages to show the widget. Leave empty to show on all pages.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="hide_on_pages"><?php esc_html_e('Hide On', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <select id="hide_on_pages" name="chatai_widget_settings[hide_on_pages][]" multiple size="6" class="chatai-page-select">
                                            <?php foreach ($chatai_pages as $chatai_page): ?>
                                                <option value="<?php echo esc_attr($chatai_page->ID); ?>" 
                                                        <?php selected(in_array($chatai_page->ID, (array)$chatai_settings['hide_on_pages'])); ?>>
                                                    <?php echo esc_html($chatai_page->post_title); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p class="description"><?php esc_html_e('Select pages where the widget should be hidden.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="chatai-card">
                            <h3><?php esc_html_e('User Role Restrictions', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="show_for_roles"><?php esc_html_e('Show For User Roles', 'worldpulse-ai-employee-chat-voice-phone'); ?></label>
                                    </th>
                                    <td>
                                        <?php foreach ($chatai_roles as $chatai_role_key => $chatai_role_name): ?>
                                            <label class="chatai-role-option">
                                                <input type="checkbox" name="chatai_widget_settings[show_for_roles][]" 
                                                       value="<?php echo esc_attr($chatai_role_key); ?>"
                                                       <?php checked(in_array($chatai_role_key, (array)$chatai_settings['show_for_roles'])); ?> />
                                                <?php echo esc_html($chatai_role_name); ?>
                                            </label>
                                        <?php endforeach; ?>
                                        <label class="chatai-role-option">
                                            <input type="checkbox" name="chatai_widget_settings[show_for_roles][]" 
                                                   value="guest"
                                                   <?php checked(in_array('guest', (array)$chatai_settings['show_for_roles'])); ?> />
                                            <?php esc_html_e('Guest (Not logged in)', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                                        </label>
                                        <p class="description"><?php esc_html_e('Select which user roles should see the chat widget.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- Advanced Tab -->
                    <div id="advanced" class="tab-content">
                        <div class="chatai-card">
                            <h3><?php esc_html_e('Integration Methods', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            
                            <div class="integration-method">
                                <h4><?php esc_html_e('Shortcode', 'worldpulse-ai-employee-chat-voice-phone'); ?></h4>
                                <p><?php esc_html_e('Use this shortcode to load the floating widget and show an Open Chat launcher. This is not an inline chat frame. Enable Widget and the display rules still apply.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                <code class="shortcode-example">[chatai_widget widget_id="<?php echo esc_attr($chatai_settings['widget_id']); ?>"]</code>
                                <button type="button" class="button button-small copy-shortcode"><?php esc_html_e('Copy', 'worldpulse-ai-employee-chat-voice-phone'); ?></button>
                            </div>

                            <div class="integration-method">
                                <h4><?php esc_html_e('PHP Template', 'worldpulse-ai-employee-chat-voice-phone'); ?></h4>
                                <p><?php esc_html_e('Add this code to your theme templates:', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                                <code class="php-example">&lt;?php echo do_shortcode('[chatai_widget widget_id="<?php echo esc_attr($chatai_settings['widget_id']); ?>"]'); ?&gt;</code>
                                <button type="button" class="button button-small copy-php"><?php esc_html_e('Copy', 'worldpulse-ai-employee-chat-voice-phone'); ?></button>
                            </div>

                            <div class="integration-method">
                                <h4><?php esc_html_e('Widget Area', 'worldpulse-ai-employee-chat-voice-phone'); ?></h4>
                                <p><?php esc_html_e('Go to', 'worldpulse-ai-employee-chat-voice-phone'); ?> <a href="<?php echo esc_url(admin_url('widgets.php')); ?>"><?php esc_html_e('Appearance → Widgets', 'worldpulse-ai-employee-chat-voice-phone'); ?></a> <?php esc_html_e('and add the ChatAgentix Widget to any widget area.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            </div>
                        </div>

                        <div class="chatai-card">
                            <h3><?php esc_html_e('Troubleshooting', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            
                            <div class="troubleshooting-item">
                                <h4><?php esc_html_e('Widget not appearing?', 'worldpulse-ai-employee-chat-voice-phone'); ?></h4>
                                <ul>
                                    <li><?php esc_html_e('Make sure the widget is enabled in Basic Settings', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                    <li><?php esc_html_e('Check your display rules in the Display Rules tab', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                    <li><?php esc_html_e('Verify your widget ID is correct', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                    <li><?php esc_html_e('Clear any caching plugins', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                </ul>
                            </div>

                            <div class="troubleshooting-item">
                                <h4><?php esc_html_e('Chat not responding?', 'worldpulse-ai-employee-chat-voice-phone'); ?></h4>
                                <ul>
                                    <li><?php esc_html_e('Test your connection using the Test Widget Connection button', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                    <li><?php esc_html_e('Check that your ChatAgentix subscription is active', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                    <li><?php esc_html_e('Check your message allowance in the ChatAgentix dashboard', 'worldpulse-ai-employee-chat-voice-phone'); ?></li>
                                </ul>
                            </div>
                        </div>

                        <div class="chatai-card">
                            <h3><?php esc_html_e('Support', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                            <p><?php esc_html_e('Need help? Visit our', 'worldpulse-ai-employee-chat-voice-phone'); ?> <a href="https://chatagentix.com" target="_blank"><?php esc_html_e('support center', 'worldpulse-ai-employee-chat-voice-phone'); ?></a> <?php esc_html_e('or contact us directly.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                            
                            <div class="support-info">
                                <p><strong><?php esc_html_e('Plugin Version:', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong> <?php echo esc_html(CHATAI_PLUGIN_VERSION); ?></p>
                                <p><strong><?php esc_html_e('WordPress Version:', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong> <?php echo esc_html(get_bloginfo('version')); ?></p>
                                <p><strong><?php esc_html_e('PHP Version:', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong> <?php echo esc_html(PHP_VERSION); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <?php submit_button(__('Save Settings', 'worldpulse-ai-employee-chat-voice-phone'), 'primary large', 'submit', true, array('id' => 'save-settings')); ?>
            </form>
        </div>

        <div class="chatai-sidebar">
            <div class="chatai-card">
                <h3><?php esc_html_e('Quick Start', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                <ol class="quick-start-list">
                    <li>
                        <span class="step-number">1</span>
                        <div class="step-content">
                            <strong><?php esc_html_e('Create a widget', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong>
                            <p><?php esc_html_e('Log in to your ChatAgentix dashboard and create a new chat widget. Copy the widget ID.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="step-number">2</span>
                        <div class="step-content">
                            <strong><?php esc_html_e('Configure the plugin', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong>
                            <p><?php esc_html_e('Enter your widget ID in the Basic Settings tab.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="step-number">3</span>
                        <div class="step-content">
                            <strong><?php esc_html_e('Customize appearance', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong>
                            <p><?php esc_html_e('Adjust colors and position in the Appearance tab.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="step-number">4</span>
                        <div class="step-content">
                            <strong><?php esc_html_e('Enable the widget', 'worldpulse-ai-employee-chat-voice-phone'); ?></strong>
                            <p><?php esc_html_e('Check the "Enable Widget" option and save your settings.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                        </div>
                    </li>
                </ol>
            </div>

            <div class="chatai-card">
                <h3><?php esc_html_e('Need Help?', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                <div class="help-links">
                    <a href="https://chatagentix.com" target="_blank" class="help-link">
                        <span class="dashicons dashicons-book"></span>
                        <?php esc_html_e('Documentation', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                    </a>
                    <a href="https://chatagentix.com" target="_blank" class="help-link">
                        <span class="dashicons dashicons-sos"></span>
                        <?php esc_html_e('Support Center', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                    </a>
                    <a href="https://chatagentix.com" target="_blank" class="help-link">
                        <span class="dashicons dashicons-email"></span>
                        <?php esc_html_e('Contact Us', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                    </a>
                </div>
            </div>

            <div class="chatai-card">
                <h3><?php esc_html_e('ChatAgentix Dashboard', 'worldpulse-ai-employee-chat-voice-phone'); ?></h3>
                <p><?php esc_html_e('Manage your widgets, view analytics, and access advanced features like WooCommerce integration.', 'worldpulse-ai-employee-chat-voice-phone'); ?></p>
                <a href="https://chatagentix.com/dashboard" target="_blank" class="button button-primary">
                    <?php esc_html_e('Open Dashboard', 'worldpulse-ai-employee-chat-voice-phone'); ?>
                </a>
            </div>
        </div>
    </div>
</div>
