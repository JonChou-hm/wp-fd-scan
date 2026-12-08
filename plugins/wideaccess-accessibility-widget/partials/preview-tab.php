<?php
/**
 * Admin Preview tab partial for the WideAccess plugin.
 *
 * Renders a live, non-interactive preview of the accessibility widget for
 * desktop, tablet, and mobile. The preview reflects the current settings for:
 * - Icon (built-in SVG key)
 * - Color (background of the circular button)
 * - Size (button diameter in px)
 *
 * Notes:
 * - The menu shown is a simplified mock for illustration only.
 * - Icon source assumes built-in icons under assets/svg/plugin/design/{icon}.svg.
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly


$wideaccess_current_icon = wideaccess_get_setting('wideaccess_icon', 'accessibility-icon-1');
$wideaccess_current_color = wideaccess_get_setting('wideaccess_icon_color', '#0048ff');
$wideaccess_current_size = wideaccess_get_setting('wideaccess_icon_size', '50');
?>

<div class="wideaccess-card preview-card">
    <h3>Live Preview</h3>
    
    <!-- Preview Device Tabs -->
    <div class="preview-device-tabs">
        <button type="button" class="preview-device-tab active" data-preview-device="desktop">
            <span class="device-icon">🖥️</span>
            Desktop
        </button>
        <button type="button" class="preview-device-tab" data-preview-device="tablet">
            <span class="device-icon">📱</span>
            Tablet
        </button>
        <button type="button" class="preview-device-tab" data-preview-device="mobile">
            <span class="device-icon">📱</span>
            Mobile
        </button>
    </div>

    <!-- Preview Container: shows mock site with widget across devices -->
    <div class="preview-container">
        <!-- Desktop Preview -->
        <div class="preview-content active" data-preview-device="desktop">
            <div class="browser-window desktop-preview">
                <div class="browser-header">
                    <div class="browser-controls">
                        <span class="control red"></span>
                        <span class="control yellow"></span>
                        <span class="control green"></span>
                    </div>
                    <div class="browser-url">yourwebsite.com</div>
                </div>
                <div class="browser-content">
                    <!-- Sample website content -->
                    <div class="sample-content">
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                    </div>
                    
                    <!-- Widget Preview: icon background uses current color; size reflects current px value -->
                    <div class="widget-preview bottom-right" id="widget-preview-desktop">
                        <div class="widget-icon" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: <?php echo esc_attr($wideaccess_current_size); ?>px; height: <?php echo esc_attr($wideaccess_current_size); ?>px;">
                            <img src="<?php echo esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/design/' . esc_attr($wideaccess_current_icon) . '.svg'); ?>" alt="Widget Icon" />
                        </div>
                    </div>
                    
                    <!-- Accessibility Widget Menu (simplified, non-interactive preview) -->
                    <div class="accessibility-widget-menu" id="accessibility-menu-desktop" style="display: none;">
                        <div class="widget-menu-header">
                            <div class="menu-title">Accessibility Settings</div>
                            <div class="menu-close">×</div>
                        </div>
                        <div class="widget-menu-content">
                            <div class="menu-section">
                                <div class="menu-section-title">Text & Spacing</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Text Size</div>
                                    <div class="menu-option">Line Height</div>
                                    <div class="menu-option">Letter Spacing</div>
                                    <div class="menu-option">Readable Font</div>
                                    <div class="menu-option">Text Align</div>
                                    <div class="menu-option">Highlight Links</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Visual Adjustments</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">High Contrast</div>
                                    <div class="menu-option">Grayscale</div>
                                    <div class="menu-option">Hide Images</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Navigation & Focus</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Focus Tunnel</div>
                                    <div class="menu-option">Reading Line</div>
                                    <div class="menu-option">Big Cursor</div>
                                    <div class="menu-option">Mute Sounds</div>
                                </div>
                            </div>
                        </div>
                        <div class="widget-menu-footer">
                            <div class="powered-by">
                                <span class="wideaccess-icon">🏔️</span>
                                <span class="powered-by-text">Powered by WideAccess</span>
                                <a href="#" class="learn-more-link">Learn more</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tablet Preview -->
        <div class="preview-content" data-preview-device="tablet">
            <div class="browser-window tablet-preview">
                <div class="browser-header">
                    <div class="browser-controls">
                        <span class="control red"></span>
                        <span class="control yellow"></span>
                        <span class="control green"></span>
                    </div>
                    <div class="browser-url">yourwebsite.com</div>
                </div>
                <div class="browser-content">
                    <!-- Sample website content -->
                    <div class="sample-content">
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                    </div>
                    
                    <!-- Widget Preview: icon background uses current color; size reflects current px value -->
                    <div class="widget-preview bottom-right" id="widget-preview-tablet">
                        <div class="widget-icon" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: <?php echo esc_attr($wideaccess_current_size); ?>px; height: <?php echo esc_attr($wideaccess_current_size); ?>px;">
                            <img src="<?php echo esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/design/' . esc_attr($wideaccess_current_icon) . '.svg'); ?>" alt="Widget Icon" />
                        </div>
                    </div>
                    
                    <!-- Accessibility Widget Menu (simplified, non-interactive preview) -->
                    <div class="accessibility-widget-menu tablet-menu" id="accessibility-menu-tablet" style="display: none;">
                        <div class="widget-menu-header">
                            <div class="menu-title">Accessibility Settings</div>
                            <div class="menu-close">×</div>
                        </div>
                        <div class="widget-menu-content">
                            <div class="menu-section">
                                <div class="menu-section-title">Text & Spacing</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Text Size</div>
                                    <div class="menu-option">Line Height</div>
                                    <div class="menu-option">Letter Spacing</div>
                                    <div class="menu-option">Readable Font</div>
                                    <div class="menu-option">Text Align</div>
                                    <div class="menu-option">Highlight Links</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Visual Adjustments</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">High Contrast</div>
                                    <div class="menu-option">Grayscale</div>
                                    <div class="menu-option">Hide Images</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Navigation & Focus</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Focus Tunnel</div>
                                    <div class="menu-option">Reading Line</div>
                                    <div class="menu-option">Big Cursor</div>
                                    <div class="menu-option">Mute Sounds</div>
                                </div>
                            </div>
                        </div>
                        <div class="widget-menu-footer">
                            <div class="powered-by">
                                <span class="wideaccess-icon">🏔️</span>
                                <span class="powered-by-text">Powered by WideAccess</span>
                                <a href="#" class="learn-more-link">Learn more</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile Preview -->
        <div class="preview-content" data-preview-device="mobile">
            <div class="browser-window mobile-preview">
                <div class="browser-header">
                    <div class="browser-controls">
                        <span class="control red"></span>
                        <span class="control yellow"></span>
                        <span class="control green"></span>
                    </div>
                    <div class="browser-url">yourwebsite.com</div>
                </div>
                <div class="browser-content">
                    <!-- Sample website content -->
                    <div class="sample-content">
                        <div class="content-block"></div>
                        <div class="content-block"></div>
                    </div>
                    
                    <!-- Widget Preview -->
                    <div class="widget-preview bottom-right" id="widget-preview-mobile">
                        <div class="widget-icon" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: <?php echo esc_attr($wideaccess_current_size); ?>px; height: <?php echo esc_attr($wideaccess_current_size); ?>px;">
                            <img src="<?php echo esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/design/' . esc_attr($wideaccess_current_icon) . '.svg'); ?>" alt="Widget Icon" />
                        </div>
                    </div>
                    
                    <!-- Accessibility Widget Menu (simplified) -->
                    <div class="accessibility-widget-menu mobile-menu" id="accessibility-menu-mobile" style="display: none;">
                        <div class="widget-menu-header">
                            <div class="menu-title">Accessibility Settings</div>
                            <div class="menu-close">×</div>
                        </div>
                        <div class="widget-menu-content">
                            <div class="menu-section">
                                <div class="menu-section-title">Text & Spacing</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Text Size</div>
                                    <div class="menu-option">Line Height</div>
                                    <div class="menu-option">Letter Spacing</div>
                                    <div class="menu-option">Readable Font</div>
                                    <div class="menu-option">Text Align</div>
                                    <div class="menu-option">Highlight Links</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Visual Adjustments</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">High Contrast</div>
                                    <div class="menu-option">Grayscale</div>
                                    <div class="menu-option">Hide Images</div>
                                </div>
                            </div>
                            <div class="menu-section">
                                <div class="menu-section-title">Navigation & Focus</div>
                                <div class="menu-options-grid">
                                    <div class="menu-option">Focus Tunnel</div>
                                    <div class="menu-option">Reading Line</div>
                                    <div class="menu-option">Big Cursor</div>
                                    <div class="menu-option">Mute Sounds</div>
                                </div>
                            </div>
                        </div>
                        <div class="widget-menu-footer">
                            <div class="powered-by">
                                <span class="wideaccess-icon">🏔️</span>
                                <span class="powered-by-text">Powered by WideAccess</span>
                                <a href="#" class="learn-more-link">Learn more</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
