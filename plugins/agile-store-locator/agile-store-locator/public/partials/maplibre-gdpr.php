<?php
// Render map-only consent in its final location before JavaScript initializes.
if (!defined('ASL_PLUGIN_PATH')) {
    exit;
}
?>
<div class="sl-gdpr-cont" data-asl-map-consent="1" style="position:absolute;inset:0;width:100%;height:100%;z-index:10000">
    <div class="gdpr-ol-bg" style="position:absolute;inset:0;width:100%;height:100%;box-sizing:border-box;background-color:#1f1f1f">
        <div class="gdpr-box">
            <p><?php echo esc_html__('Due to GDPR, we need your consent to load map data from the selected map provider. See our privacy policy for details.', 'asl_locator'); ?></p>
            <a class="btn btn-asl" id="sl-btn-gdpr"><?php echo asl_esc_lbl('load'); ?></a>
        </div>
    </div>
</div>
