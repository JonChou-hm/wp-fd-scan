<div class="wrap logichop-ai">
    <style>
        .logichop-ai .lh-card { border:1px solid rgba(16,24,40,.08); background:#fff; border-radius:12px; box-shadow:0 6px 20px rgba(2,6,23,.05); padding:14px; margin:12px 0; }
        .logichop-ai .lh-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(260px,1fr)); gap:12px; }
        .logichop-ai .lh-badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:12px; line-height:18px; }
        .logichop-ai .is-active { background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; }
        .logichop-ai .is-installed { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; }
        .logichop-ai .is-unavailable { background:#fff7ed; color:#9a3412; border:1px solid #fed7aa; }
        .logichop-ai .lh-actions { margin-top:8px; display:flex; gap:8px; }
        .logichop-ai h2.lh-title { margin:8px 0 10px; font-size:16px; color:#334155; }
    </style>

    <?php printf('<h2>%s</h2>', __('Logic Hop Integrations', 'logichop')); ?>

    <div class="lh-card">
        <h2 class="lh-title"><?php echo esc_html__('What are integrations?', 'logichop'); ?></h2>
        <p style="margin:6px 0 0; color:#475569;">
            <?php echo esc_html__('Integrations extend the Logic Hop core to work seamlessly with popular page builders, analytics, and marketing platforms. Install or activate them here to unlock features without custom code.', 'logichop'); ?>
        </p>
    </div>

    <div class="lh-grid">
        <?php foreach ( $this->logic->get_integrations() as $plugin_file => $integration ): ?>
            <?php
                $status = isset($integration['status']) ? $integration['status'] : 'unavailable';
                $name   = isset($integration['name']) ? $integration['name'] : '';
                $desc   = isset($integration['desc']) ? $integration['desc'] : '';

                $badge_class = 'is-unavailable';
                $badge_label = __('Unavailable', 'logichop');
                if ($status === 'active') { $badge_class = 'is-active'; $badge_label = __('Active', 'logichop'); }
                elseif ($status === 'installed') { $badge_class = 'is-installed'; $badge_label = __('Installed', 'logichop'); }

                $action_html = '';
                if ($status === 'installed') {
                    $activate_link = wp_nonce_url(
                        self_admin_url('plugins.php?action=activate&plugin=' . $plugin_file),
                        'activate-plugin_' . $plugin_file
                    );
                    $action_html = sprintf(
                        '<a class="button button-primary" href="%s">%s</a>',
                        esc_url($activate_link),
                        esc_html__('Activate', 'logichop')
                    );
                } elseif ($status === 'unavailable') {
                    $slash_pos = strpos($plugin_file, '/');
                    $install_key = ($slash_pos !== false) ? substr($plugin_file, 0, $slash_pos) : $plugin_file;
                    $install_link = wp_nonce_url(
                        self_admin_url('update.php?action=install-plugin&plugin=' . $install_key),
                        'install-plugin_' . $install_key
                    );
                    $action_html = sprintf(
                        '<a class="button" href="%s">%s</a>',
                        esc_url($install_link),
                        esc_html__('Install', 'logichop')
                    );
                } else {
                    $action_html = sprintf('<span class="lh-badge is-active">%s</span>', esc_html__('Active', 'logichop'));
                }
            ?>
            <div class="lh-card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
                    <strong><?php echo esc_html($name); ?></strong>
                    <span class="lh-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html($badge_label); ?></span>
                </div>
                <p style="margin:8px 0 0; color:#475569;"><?php echo esc_html($desc); ?></p>
                <div class="lh-actions"><?php echo $action_html; // already escaped above ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>