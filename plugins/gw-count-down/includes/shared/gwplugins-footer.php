<?php
/**
 * Admin footer - GW Plugins
 * Version:2025-08-04
 */
defined('ABSPATH') || exit;

$support_url = 'https://www.buymeacoffee.com/mattiasjohansson';
?>
<div style="margin-top:40px; padding:20px; background:#fff; border:1px solid #ccd0d4; border-radius:6px; box-shadow:0 1px 3px rgba(0,0,0,0.05); max-width:600px;">
    <div style="display:flex; align-items:center; gap:20px;">
        <div style="flex:1;">
            <h2 style="margin-top:0; font-size:20px;"><?php echo esc_html__('Enjoying this plugin?', 'gw-count-down'); ?></h2>
            <p style="font-size:14px; color:#444; margin-bottom:1em;">
                <?php echo esc_html__('If this free plugin has helped you, feel free to buy me a coffee. Your support is more than appreciated!', 'gw-count-down'); ?>
            </p>
            <a href="<?php echo esc_url($support_url); ?>" target="_blank" class="button button-primary">
                 <?php echo esc_html__('Donate via BuyMeACoffee', 'gw-count-down'); ?>
            </a>
        </div>
    </div>
</div>
<?php
// No closing PHP tag
