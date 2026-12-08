<?php
/**
 * Admin Statement tab partial for the WideAccess plugin.
 *
 * Provides controls to expose an Accessibility Statement via the widget footer,
 * with two modes:
 * - External Link: point the footer button to an existing URL
 * - Generated: build an editable statement from company info and a template
 *
 * Key settings loaded via wideaccess_get_setting(...):
 * - wideaccess_show_statement: whether the footer button is visible
 * - wideaccess_statement_mode: 'generated' | 'link'
 * - wideaccess_statement_link: external URL when in link mode
 * - wideaccess_company_name, wideaccess_business_email, wideaccess_company_website
 * - wideaccess_statement_content: saved HTML content for generated mode
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

 
// Get current statement settings
$wideaccess_show_statement = wideaccess_get_setting('wideaccess_show_statement', '0');
// Statement mode determines which UI/section is shown below: 'generated' or 'link'
$wideaccess_statement_mode = wideaccess_get_setting('wideaccess_statement_mode', 'generated'); // 'generated' or 'link'
$wideaccess_statement_link = wideaccess_get_setting('wideaccess_statement_link', '');
$wideaccess_company_name = wideaccess_get_setting('wideaccess_company_name', 'Example Company');
$wideaccess_business_email = wideaccess_get_setting('wideaccess_business_email', 'contact@example.com');
$wideaccess_company_website = wideaccess_get_setting('wideaccess_company_website', 'www.example.com');
$wideaccess_statement_content = wideaccess_get_setting('wideaccess_statement_content', '');

// Default statement template
// Placeholders supported: [company_name], [company_website], [business_email]
// The date is injected at render time. Admins may edit the content directly.
$wideaccess_default_statement = '<h2>Accessibility Statement for [company_website]</h2>

<p>[company_name] is committed to ensuring digital accessibility for people with disabilities. We are continually improving the user experience for everyone and applying the relevant accessibility standards.</p>

<h3>Conformance status</h3>

<p>The Web Content Accessibility Guidelines (WCAG) defines requirements for designers and developers to improve accessibility for people with disabilities. It defines three levels of conformance: Level A, Level AA, and Level AAA.</p>

<p>[company_name] is making constant efforts to improve the accessibility of its site and services in the belief that it is our collective moral obligation to allow seamless, accessible, and unhindered use for those of us with disabilities.</p>

<p>We aim to make all pages and content on [company_website] accessible, but some content may not yet fully meet the highest accessibility standards. This could be due to challenges in identifying the most suitable technological solution.</p>

<p>We may revise this Statement periodically to reflect improvements or changes to our accessibility practices.</p>

<h3>Feedback</h3>

<p>We welcome your feedback on the accessibility of [company_name] website. Please let us know if you encounter accessibility barriers on our website:</p>

<p>E-mail: [business_email]</p>

<p>We try to respond to feedback within 3-5 business days.</p>

<p>This statement was created on ' . gmdate('m/d/Y') . '.</p>';

// Use default if no content is saved
if (empty($wideaccess_statement_content)) {
    $wideaccess_statement_content = $wideaccess_default_statement;
}
?>

<div class="wideaccess-card">
    <h3>Accessibility Statement Settings</h3>
    
    <!-- Enable/Disable Accessibility Statement -->
    <div class="wideaccess-section">
        <div class="module-item">
            <div class="module-content">
                <div class="module-header">
                    <h4>Show Accessibility Statement Button</h4>
                </div>
                <p class="module-description">Display an "Accessibility Statement" button in the widget footer. Users can click it to view your accessibility commitment.</p>
            </div>
            <div class="module-toggle">
                <label class="toggle-switch">
                    <input type="checkbox" name="wideaccess_show_statement" id="show_statement_toggle" value="1" <?php checked($wideaccess_show_statement, '1'); ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>
        </div>
    </div>

    <!-- Statement Mode Selection -->
    <div class="wideaccess-section" id="statement-mode-section" style="<?php echo esc_attr($wideaccess_show_statement === '1' ? '' : 'display: none;'); ?>">
        <h4>Statement Mode</h4>
        <p class="module-description" style="margin-bottom: 16px;">Choose how to handle the Accessibility Statement:</p>
        
        <div class="statement-mode-options">
            <label class="mode-option-card <?php echo esc_attr($wideaccess_statement_mode === 'link' ? 'selected' : ''); ?>">
                <input type="radio" name="wideaccess_statement_mode" value="link" <?php checked($wideaccess_statement_mode, 'link'); ?>>
                <div class="mode-option-content">
                    <div class="mode-option-icon">🔗</div>
                    <div class="mode-option-text">
                        <h4>External Link</h4>
                        <p>Redirect users to an existing accessibility statement page on your website.</p>
                    </div>
                </div>
            </label>
            
            <label class="mode-option-card <?php echo esc_attr($wideaccess_statement_mode === 'generated' ? 'selected' : ''); ?>">
                <input type="radio" name="wideaccess_statement_mode" value="generated" <?php checked($wideaccess_statement_mode, 'generated'); ?>>
                <div class="mode-option-content">
                    <div class="mode-option-icon">📝</div>
                    <div class="mode-option-text">
                        <h4>Generated Statement</h4>
                        <p>Show a professional statement generated from your company information in a modal.</p>
                    </div>
                </div>
            </label>
        </div>
    </div>
</div>

<!-- External Link Section: shown when statement is enabled and mode === 'link' -->
<div class="wideaccess-card" id="link-mode-section" style="<?php echo esc_attr(($wideaccess_show_statement === '1' && $wideaccess_statement_mode === 'link') ? '' : 'display: none;'); ?>">
    <h3>External Link</h3>
    <div class="wideaccess-section">
        <div class="field-group">
            <label for="statement_link">Accessibility Statement URL</label>
            <input type="url" id="statement_link" name="wideaccess_statement_link" value="<?php echo esc_attr($wideaccess_statement_link); ?>" class="company-input" placeholder="https://yourwebsite.com/accessibility-statement">
            <p class="field-description">Enter the full URL to your existing accessibility statement page.</p>
        </div>
    </div>
</div>

<!-- Generated Statement Section: shown when statement is enabled and mode === 'generated' -->
<div class="statement-generator" id="generated-mode-section" style="<?php echo esc_attr(($wideaccess_show_statement === '1' && $wideaccess_statement_mode === 'generated') ? '' : 'display: none;'); ?>">
    <div class="statement-generator-layout">
        <!-- Left Panel - Company Info -->
        <div class="company-info-panel">
            <div class="panel-header">
                <h3>Enter your company info</h3>
                <p class="panel-description">This will generate an accessibility statement that you can preview on the right.</p>
            </div>
            
            <div class="company-fields">
                <!-- Company Name -->
                <div class="field-group">
                    <label for="company_name">Company name</label>
                    <input type="text" id="company_name" name="wideaccess_company_name" value="<?php echo esc_attr($wideaccess_company_name); ?>" class="company-input">
                </div>

                <!-- Company Website -->
                <div class="field-group">
                    <label for="company_website">Company website</label>
                    <input type="text" id="company_website" name="wideaccess_company_website" value="<?php echo esc_attr($wideaccess_company_website); ?>" class="company-input">
                </div>

                <!-- Business Email -->
                <div class="field-group">
                    <label for="business_email">Business email</label>
                    <input type="email" id="business_email" name="wideaccess_business_email" value="<?php echo esc_attr($wideaccess_business_email); ?>" class="company-input">
                </div>
            </div>
        </div>

        <!-- Right Panel - Editable Statement -->
        <div class="statement-preview-panel">
            <div class="panel-header">
                <h3>Edit your accessibility statement</h3>
                <div class="statement-actions">
                    <!-- Actions: Generate replaces placeholders with company info; Reset restores default template -->
                    <button type="button" id="generate-statement-btn" class="wideaccess-btn wideaccess-btn-primary">
                        Generate Statement
                    </button>
                    <button type="button" id="reset-statement-btn" class="wideaccess-btn wideaccess-btn-secondary">
                        Reset
                    </button>
                </div>
            </div>
            
            <!-- Editable Statement Text -->
            <div class="statement-editor">
                <textarea 
                    name="wideaccess_statement_content" 
                    id="statement_content_editor" 
                    class="statement-textarea"
                    rows="20"><?php 
                    // Display existing content or default template
                    // Note: Placeholder replacement typically occurs on generate action in the admin script
                    if (!empty($wideaccess_statement_content)) {
                        echo esc_textarea($wideaccess_statement_content);
                    } else {
                        echo esc_textarea($wideaccess_default_statement);
                    }
                ?></textarea>
                <p class="field-description" style="margin-top: 12px;">
                    <strong>Tip:</strong> Click "Generate Statement" to replace placeholders like [company_name], [company_website], and [business_email] with your company information. You can also manually edit the text.
                </p>
            </div>
        </div>
    </div>
</div>
