<?php
if (!defined('ABSPATH')) {
    exit;
}

$__hook_id = $plugin_slug . '_page_' . $submenu_key;

if (!empty($GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id])) {
    return;
}

$GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id] = true;

add_action($__hook_id, function () {
    $plugin_url = plugin_dir_url(dirname(__FILE__, 2));
    ?>
    <style>
    .sp-info-wrap { max-width: 100%; font-size: 15px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #1e1e1e; }
    .sp-info-wrap h1 { display: none; }

    /* Hero */
    .sp-hero { background: #0f2e3d; border-radius: 12px; padding: 48px 48px 40px; margin-bottom: 40px; color: #fff; }
    .sp-hero h2 { font-size: 2.2em; margin: 0 0 8px; font-weight: 700; color: #fff; }
    .sp-hero p { font-size: 1.05em; color: #7ecfd4; margin: 0 0 32px; }
    .sp-hero-rules { display: flex; gap: 24px; flex-wrap: wrap; }
    .sp-hero-rule { display: flex; align-items: center; gap: 10px; background: rgba(255,255,255,.07); border-radius: 8px; padding: 14px 20px; font-size: 1em; color: #e0f4f6; flex: 1; min-width: 180px; }
    .sp-hero-rule span.icon { font-size: 1.4em; }

    /* How-to cards */
    .sp-how { display: flex; gap: 20px; margin-bottom: 40px; flex-wrap: wrap; }
    .sp-how-card { flex: 1; min-width: 260px; border-radius: 10px; padding: 28px 24px; }
    .sp-how-card.editor { background: #f6f7f7; border: 1.5px solid #ddd; }
    .sp-how-card.live { background: #e8f4f8; border: 1.5px solid #b8dde8; }
    .sp-how-card h3 { font-size: 1.05em; font-weight: 700; margin: 0 0 16px; display: flex; align-items: center; gap: 8px; }
    .sp-badge-new { background: #e8720c; color: #fff; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 3px; letter-spacing: .04em; }
    .sp-how-card ol { margin: 0 0 16px; padding-left: 20px; font-size: 1em; color: #444; line-height: 1.9; }
    .sp-how-card .sp-note { font-size: 0.9em; color: #666; background: #fff3cd; border-radius: 5px; padding: 10px 14px; }
    .sp-how-card.live .sp-note { background: #fff; }
    .sp-how-card img { width: 100%; border-radius: 6px; margin-top: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
    .sp-settings-link { display: inline-block; margin-top: 12px; font-size: 0.95em; color: #0073aa; text-decoration: none; font-weight: 600; }
    .sp-settings-link:hover { color: #005177; }

    /* Warning */
    .sp-warn { background: #fff3cd; border: 1px solid #ffd966; border-radius: 8px; padding: 14px 20px; font-size: 1em; color: #7a5300; margin-bottom: 40px; display: flex; align-items: center; gap: 10px; }

    /* Section label */
    .sp-section-label { font-size: 0.75em; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: #0096a6; margin: 0 0 6px; }
    .sp-section { margin-bottom: 60px; }
    .sp-section h2 { font-size: 1.5em; margin: 0 0 12px; }
    .sp-section p { font-size: 1em; color: #555; margin: 0 0 20px; }

    /* Class table */
    .sp-class-grid { display: grid; grid-template-columns: auto 1fr; gap: 0; border-radius: 8px; overflow: hidden; border: 1px solid #e0e0e0; max-width: 800px; }
    .sp-class-grid .row { display: contents; }
    .sp-class-grid .row > * { padding: 12px 18px; border-bottom: 1px solid #f0f0f0; font-size: 1em; }
    .sp-class-grid .row:last-child > * { border-bottom: none; }
    .sp-class-grid .row:nth-child(even) > * { background: #f9f9f9; }
    .sp-class-grid code { font-family: monospace; color: #0073aa; background: none; }

    /* Demo grid */
    .sp-demo-grid { display: grid; grid-template-columns: repeat(2,1fr); grid-template-rows: repeat(2,220px); gap: 20px; }
    .sp-demo-cell { background: #f6f7f7; border: 2px dashed #0096A6; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-family: monospace; font-size: 0.95em; color: #333; text-align: center; line-height: 1.7; }
    .sp-demo-cell.stop { background: #eef6f8; border-color: #1E3D59; }

    /* Footer */
    .sp-footer { padding: 32px 0 0; border-top: 1px solid #e0e0e0; font-size: 1em; color: #888; }
    .sp-footer a { color: #0073aa; }
    </style>

    <div class="wrap sp-info-wrap" style="min-height:190vh">

        <h1><?php esc_html_e( 'SmartParallax – How to use it', 'smartparallax' ); ?></h1>

        <!-- Hero -->
        <div class="sp-hero">
            <h2>SmartParallax</h2>
            <p><?php esc_html_e( 'Scroll-linked parallax effects — no code, no JavaScript, no configuration.', 'smartparallax' ); ?></p>
            <div class="sp-hero-rules">
                <div class="sp-hero-rule"><span class="icon">✏️</span> <?php esc_html_e( 'No code', 'smartparallax' ); ?></div>
                <div class="sp-hero-rule"><span class="icon">🧱</span> <?php esc_html_e( 'Works in any editor', 'smartparallax' ); ?></div>
                <div class="sp-hero-rule"><span class="icon">🏷️</span> <?php esc_html_e( 'Just add a CSS class', 'smartparallax' ); ?></div>
            </div>
        </div>

        <!-- Warning -->
        <div class="sp-warn">
            ⚠️ <?php esc_html_e( 'No class on the element → no movement.', 'smartparallax' ); ?>
        </div>

        <!-- How-to cards -->
        <div class="sp-how">

            <div class="sp-how-card editor">
                <h3>🧱 <?php esc_html_e( 'Option 1 — In the editor', 'smartparallax' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Add an element in the editor', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( 'Make it visible (text, border, image …)', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( 'Add a CSS class', 'smartparallax' ); ?></li>
                </ol>
                <div class="sp-note">
                    <strong>Gutenberg:</strong> <?php esc_html_e( 'Block → right sidebar → Advanced → "Additional CSS class(es)"', 'smartparallax' ); ?><br>
                    <strong><?php esc_html_e( 'Other editors:', 'smartparallax' ); ?></strong> <?php esc_html_e( '"CSS Class", "Custom Class" or similar', 'smartparallax' ); ?>
                </div>
            </div>

            <div class="sp-how-card live">
                <div style="display:flex;align-items:flex-start;gap:16px;margin-bottom:14px;">
                    <div style="flex:1;">
                        <h3 style="margin-bottom:6px;">⚡ <?php esc_html_e( 'Option 2 — Live Mode', 'smartparallax' ); ?> <span class="sp-badge-new"><?php esc_html_e( 'New', 'smartparallax' ); ?></span></h3>
                        <p style="font-size:0.85em;color:#555;margin:0;"><?php esc_html_e( 'Assign classes directly on your live site — no editor needed.', 'smartparallax' ); ?></p>
                    </div>
                    <img src="<?php echo esc_url($plugin_url . 'assets/img/admin/LiveMode.webp'); ?>" alt="Live Mode"
                         style="width:130px;border-radius:6px;box-shadow:0 2px 10px rgba(0,0,0,.15);flex-shrink:0;">
                </div>
                <ol style="margin-bottom:12px;">
                    <li><?php esc_html_e( 'Enable Live Mode in Settings', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( 'Open your page in the browser (logged in)', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( 'Click "SP Live" → click any element', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( 'Enter classes → see effect immediately', 'smartparallax' ); ?></li>
                    <li><?php esc_html_e( '"Save for all" → applied for all visitors', 'smartparallax' ); ?></li>
                </ol>
                <a class="sp-settings-link" href="<?php echo esc_url(admin_url('admin.php?page=smartparallax_settings')); ?>">
                    <?php esc_html_e( 'Enable Live Mode in Settings →', 'smartparallax' ); ?>
                </a>
            </div>

        </div>

        <!-- Example 1 -->
        <div class="sp-section">
            <div class="sp-section-label"><?php esc_html_e( 'Example 1:', 'smartparallax' ); ?></div>
            <h2><code>parallax-image</code></h2>
            <p><?php esc_html_e( 'Moves ONLY the background image.', 'smartparallax' ); ?> <?php esc_html_e( 'Without a background image → no movement.', 'smartparallax' ); ?></p>
            <div class="parallax-image parallax-05"
                 style="width:100%;height:30vh;min-height:220px;background-image:url('<?php echo esc_url($plugin_url . "assets/img/admin/parallax-demo.jpg.webp"); ?>');background-size:cover;background-position:center;display:flex;align-items:center;justify-content:center;border-radius:10px;">
                <div style="background:rgba(0,0,0,0.55);color:#fff;padding:12px 22px;border-radius:6px;font-family:monospace;font-size:0.9em;">parallax-image parallax-05</div>
            </div>
        </div>

        <!-- Example 2 -->
        <div class="sp-section">
            <div class="sp-section-label"><?php esc_html_e( 'Example 2:', 'smartparallax' ); ?></div>
            <h2><code>parallax-container</code></h2>
            <p><?php esc_html_e( 'These examples show the standard parallax movement of elements. Each element moves independently from the background.', 'smartparallax' ); ?></p>
            <div class="sp-demo-grid">
                <div class="parallax-container parallax-02 sp-demo-cell">parallax-container<br>parallax-02</div>
                <div class="parallax-container parallax--02 sp-demo-cell">parallax-container<br>parallax--02</div>
                <div class="parallax-container parallax-02 parallax-x sp-demo-cell">parallax-container<br>parallax-02 parallax-x</div>
                <div class="parallax-container parallax--02 parallax-x sp-demo-cell">parallax-container<br>parallax--02 parallax-x</div>
            </div>
        </div>

        <!-- Example 3 -->
        <div class="sp-section">
            <div class="sp-section-label"><?php esc_html_e( 'Example 3:', 'smartparallax' ); ?></div>
            <h2><?php esc_html_e( 'The movement stops exactly at the center of the viewport.', 'smartparallax' ); ?></h2>
            <p><?php esc_html_e( 'These examples show the same setup with', 'smartparallax' ); ?> <code>-s</code></p>
            <div class="sp-demo-grid">
                <div class="parallax-container parallax-02-s sp-demo-cell stop">parallax-container<br>parallax-02-s</div>
                <div class="parallax-container parallax--02-s sp-demo-cell stop">parallax-container<br>parallax--02-s</div>
                <div class="parallax-container parallax-02-s parallax-x sp-demo-cell stop">parallax-container<br>parallax-02-s parallax-x</div>
                <div class="parallax-container parallax--02-s parallax-x sp-demo-cell stop">parallax-container<br>parallax--02-s parallax-x</div>
            </div>
        </div>

        <!-- Example 4 -->
        <div class="sp-section">
            <div class="sp-section-label"><?php esc_html_e( 'Example 4:', 'smartparallax' ); ?></div>
            <h2><?php esc_html_e( 'Nested movements', 'smartparallax' ); ?></h2>
            <p><?php esc_html_e( 'Parallax elements can be nested freely. Each element reacts independently to the scroll.', 'smartparallax' ); ?></p>
            <div class="parallax-container parallax-02"
                 style="background:#f0f4f8;padding:60px 40px;border-radius:10px;border:2px solid #0096A6;font-family:monospace;font-size:0.85em;color:#333;">
                parallax-container parallax-02 (<?php esc_html_e( 'outer', 'smartparallax' ); ?>)
                <div class="parallax-container parallax--02-s parallax-x"
                     style="margin-top:30px;background:#fff;padding:30px;border-radius:8px;border:2px dashed #1E3D59;">
                    parallax-container parallax--02 parallax-x (<?php esc_html_e( 'inner', 'smartparallax' ); ?>)
                </div>
            </div>
        </div>

        <!-- Class reference -->
        <div class="sp-section">
            <div class="sp-section-label"><?php esc_html_e( 'Classes', 'smartparallax' ); ?></div>
            <h2><?php esc_html_e( 'What do the classes do?', 'smartparallax' ); ?></h2>
            <div class="sp-class-grid">
                <div class="row"><div><code>parallax-container</code></div><div><?php esc_html_e( 'Moves the element itself.', 'smartparallax' ); ?></div></div>
                <div class="row"><div><code>parallax-image</code></div><div><?php esc_html_e( 'Moves only the background image.', 'smartparallax' ); ?></div></div>
                <div class="row"><div><code>parallax-01 … 10</code></div><div><?php esc_html_e( 'Movement strength / direction.', 'smartparallax' ); ?></div></div>
                <div class="row"><div><code>parallax--01 … 10</code></div><div><?php esc_html_e( 'Inverted direction.', 'smartparallax' ); ?></div></div>
                <div class="row"><div><code>parallax-x</code></div><div><?php esc_html_e( 'Horizontal movement.', 'smartparallax' ); ?></div></div>
                <div class="row"><div><code>-s</code></div><div><?php esc_html_e( 'Stops movement exactly at the center of the viewport.', 'smartparallax' ); ?></div></div>
            </div>
        </div>

        <!-- Footer -->
        <div class="sp-footer">
            <?php esc_html_e( 'More information at', 'smartparallax' ); ?>
            <a href="https://smartparallax.com/" target="_blank" rel="noopener noreferrer">smartparallax.com</a>
        </div>

        <div style="height:60vh"></div>

    </div>
    <?php
});
