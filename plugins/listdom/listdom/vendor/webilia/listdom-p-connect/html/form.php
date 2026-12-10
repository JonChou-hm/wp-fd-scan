<?php
// no direct access
defined('ABSPATH') || die();
/** @var string $subtab */

$connect = LSD_Options::addons('connect');
?>
<div id="lsd_panel_addons_connect" class="lsd-tab-content<?php echo $subtab === 'connect' ? ' lsd-tab-content-active' : ''; ?>"<?php echo $subtab === 'connect' ? '' : ' hidden'; ?>>
    <h3 class="lsd-mt-0 lsd-admin-title"><?php esc_html_e('Connect', 'listdom-connect'); ?></h3>
    <div class="lsd-settings-group-wrapper">
        <div class="lsd-settings-fields-wrapper">
            <div class="lsd-admin-section-heading">
                <h3 class="lsd-admin-title lsd-m-0"><?php esc_html_e('Shortcodes', 'listdom-connect'); ?></h3>
                <div class="lsd-settings-fields-sub-wrapper">
                    <div>
                        <h4 class="lsd-m-0"><code>[listdom-received-inquiries]</code></h4>
                        <p class="lsd-admin-description-tiny lsd-mb-0 lsd-mt-2"><?php esc_html_e('Use this shortcode to display received inquiries. They will also appear as a separate tab in the Listdom Frontend Dashboard.', 'listdom-connect'); ?></p>
                    </div>
                    <div>
                        <h4 class="lsd-m-0"><code>[listdom-sent-inquiries]</code></h4>
                        <p class="lsd-admin-description-tiny lsd-mb-0 lsd-mt-2"><?php esc_html_e('Use this shortcode to display inquiries sent by the current user.', 'listdom-connect'); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
