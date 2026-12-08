<?php
if (!defined('ABSPATH')) {
    exit;
}

$__hook_id = $plugin_slug . '_page_upgrade';

if (empty($GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id])) {
    $GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id] = true;

    add_action($__hook_id, function() {
        ?>
        <div class="wrap" style="max-width:900px;">
            <h1 style="font-size:2em;margin-bottom:0.2em;">🚀 <?php esc_html_e( 'SmartParallax Pro – More depth. More impact. More wow.', 'smartparallax' ); ?></h1>
            <p style="font-size:1.15em;color:#444;margin-top:-5px;">
                <?php esc_html_e( 'Get full creative control over movement, depth and dynamics – with', 'smartparallax' ); ?> <strong>SmartParallax&nbsp;Pro</strong>.
            </p>

            <div style="background:#f9fafc;border:1px solid #ccd0d5;padding:20px 25px;border-radius:10px;margin-top:25px;">
                <h2 style="margin-top:0;">✨ <?php esc_html_e( 'Why Pro?', 'smartparallax' ); ?></h2>
                <p style="font-size:1.05em;line-height:1.6em;">
                    <?php esc_html_e( 'The free version shows what\'s possible – but', 'smartparallax' ); ?> <strong>SmartParallax&nbsp;Pro</strong> <?php esc_html_e( 'opens up the full world of modern scroll animation: with', 'smartparallax' ); ?>
                    <strong><?php esc_html_e( 'Zoom, Blur and Opacity effects', 'smartparallax' ); ?></strong>, <?php esc_html_e( 'precise movement control,', 'smartparallax' ); ?>
                    <strong><?php esc_html_e( 'Stop-Sensitive Scrolling', 'smartparallax' ); ?></strong>, <?php esc_html_e( 'headline parallax, automatic updates and much more.', 'smartparallax' ); ?>
                </p>
                <p style="font-size:1.05em;line-height:1.6em;">
                    <?php esc_html_e( 'Everything runs', 'smartparallax' ); ?> <strong><?php esc_html_e( 'GPU-accelerated', 'smartparallax' ); ?></strong> <?php esc_html_e( 'for maximum performance – no jank, no effort, 100% visual.', 'smartparallax' ); ?>
                </p>
            </div>

            <div style="text-align:center;margin:40px 0 20px;">
                <a href="https://smartparallax.com/pro" target="_blank" rel="noopener noreferrer"
                   class="button button-primary button-hero" style="font-size:18px;padding:14px 28px;">
                    ⭐ <?php esc_html_e( 'Upgrade to SmartParallax Pro now', 'smartparallax' ); ?>
                </a>
                <a href="https://smartparallax.com/demo" target="_blank" rel="noopener noreferrer"
                   class="button" style="margin-left:10px;font-size:16px;padding:12px 20px;">
                    👁️ <?php esc_html_e( 'View live demo', 'smartparallax' ); ?>
                </a>
            </div>

            <hr style="margin:40px 0;">

            <h2>🔥 <?php esc_html_e( 'What makes Pro so special?', 'smartparallax' ); ?></h2>
            <ul style="font-size:1.05em;line-height:1.8em;margin-left:20px;">
                <li>🎨 <strong><?php esc_html_e( 'Extended effects', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'Zoom, Blur, Opacity, Greyscale and Rotation', 'smartparallax' ); ?></li>
                <li>🧭 <strong><?php esc_html_e( 'Full movement freedom', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'vertical, horizontal or combined', 'smartparallax' ); ?></li>
                <li>⛔ <strong><?php esc_html_e( 'Stop-Sensitive Motion', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'reacts to scroll direction for more depth', 'smartparallax' ); ?></li>
                <li>🪄 <strong><?php esc_html_e( 'Heading Parallax', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'dynamic headlines and text layers', 'smartparallax' ); ?></li>
                <li>⚙️ <strong><?php esc_html_e( 'Top-Origin & Geometry-Caching', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'maximum precision for every layout', 'smartparallax' ); ?></li>
                <li>⚡ <strong><?php esc_html_e( 'GPU-optimized engine', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'smooth 120 fps animations without reflows', 'smartparallax' ); ?></li>
                <li>🔑 <strong><?php esc_html_e( 'License system & auto-updates', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'conveniently directly from WordPress', 'smartparallax' ); ?></li>
                <li>💬 <strong><?php esc_html_e( 'Premium support', 'smartparallax' ); ?></strong> – <?php esc_html_e( 'direct contact with the developer team', 'smartparallax' ); ?></li>
            </ul>

            <div style="background:#f1f5f9;border-left:4px solid #007cba;padding:15px 20px;margin-top:30px;border-radius:6px;">
                <strong><?php esc_html_e( 'Tip:', 'smartparallax' ); ?></strong> <?php esc_html_e( 'At', 'smartparallax' ); ?> <a href="https://smartparallax.com/pro" target="_blank" rel="noopener noreferrer">smartparallax.com</a> <?php esc_html_e( 'you will find interactive demos, code examples and a direct comparison of Free vs Pro.', 'smartparallax' ); ?>
            </div>
        </div>
        <?php
    });
}
