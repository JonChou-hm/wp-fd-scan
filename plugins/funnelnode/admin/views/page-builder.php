<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$funnelnode_build_ready = is_readable(FUNNELNODE_DIR . 'assets/dist/' . \FunnelNode\Edition::assets_subdir() . 'builder.js');
?>
<div class="wrap wpfb-wrap">
    <?php ?>
    <hr class="wp-header-end">
    <?php if (! $funnelnode_build_ready) : ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e('The builder assets have not been built yet. Run the following in the plugin directory:', 'funnelnode'); ?>
            </p>
            <p><code>npm install &amp;&amp; npm run build</code></p>
        </div>
    <?php endif; ?>

    <div id="funnelnode-builder"></div>
</div>
