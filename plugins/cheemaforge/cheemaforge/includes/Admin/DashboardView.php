<?php
declare(strict_types=1);

namespace CheemaForge\Admin;

if (!defined('ABSPATH')) {
    exit;
}

final class DashboardView {
    public static function register(): void {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_dark_styles']);
        add_action('admin_menu', [self::class, 'apply_sidebar_logo'], 99);
        add_action('admin_notices', [self::class, 'render_subpage_tabs']);

        // Override quick_create cleanly so Page / Header / Footer creation never crashes
        remove_all_actions('admin_post_cheemaforge_quick_create');
        add_action('admin_post_cheemaforge_quick_create', [self::class, 'handle_quick_create']);

        add_action('admin_post_cheemaforge_tb_create', [self::class, 'handle_tb_create']);
        add_action('added_post_meta', [self::class, 'enforce_single_active_hf'], 10, 4);
        add_action('updated_post_meta', [self::class, 'enforce_single_active_hf'], 10, 4);
        add_action('admin_post_cheemaforge_kit_export', [self::class, 'handle_kit_export']);
        add_action('admin_post_cheemaforge_kit_import', [self::class, 'handle_kit_import']);
        add_action('admin_post_cheemaforge_save_webhook', [self::class, 'handle_save_webhook']);
    }

    private static function current_cf_page(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        return str_starts_with($page, 'cheemaforge') ? $page : '';
    }

    private static function find_logo_url(string $filename): string {
        if (file_exists(__DIR__ . '/' . $filename)) {
            return plugin_dir_url(__FILE__) . $filename;
        }
        if (defined('CHEEMAFORGE_DIR') && file_exists(CHEEMAFORGE_DIR . $filename)) {
            return plugins_url($filename, CHEEMAFORGE_DIR . 'cheemaforge.php');
        }
        return '';
    }

    public static function apply_sidebar_logo(): void {
        $png_url = self::find_logo_url('logo.png');
        if ($png_url === '' || empty($GLOBALS['menu']) || !is_array($GLOBALS['menu'])) {
            return;
        }
        foreach ($GLOBALS['menu'] as $idx => $item) {
            if (($item[2] ?? '') === 'cheemaforge') {
                $GLOBALS['menu'][$idx][6] = $png_url;
                break;
            }
        }
    }

    public static function enqueue_dark_styles(): void {
        if (self::find_logo_url('logo.png') !== '') {
            wp_register_style('cheemaforge-menu-icon', false, [], CHEEMAFORGE_VERSION);
            wp_enqueue_style('cheemaforge-menu-icon');
            wp_add_inline_style(
                'cheemaforge-menu-icon',
                '#adminmenu .toplevel_page_cheemaforge .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;object-fit:contain;opacity:0.92;}'
            );
        }

        if (self::current_cf_page() === '') {
            return;
        }
        wp_enqueue_style(
            'cheemaforge-admin-ui',
            plugin_dir_url(__FILE__) . 'admin-ui.css',
            [],
            CHEEMAFORGE_VERSION . '.6'
        );
    }

    public static function render_tabs_bar(): void {
        $current = self::current_cf_page();
        $items   = $GLOBALS['submenu']['cheemaforge'] ?? [];
        if (!is_array($items) || empty($items)) {
            return;
        }

        echo '<div class="cf-topbar-nav">';
        $gif_url    = self::find_logo_url('logo.gif');
        $brand_mark = $gif_url !== ''
            ? '<img src="' . esc_url($gif_url) . '" alt="CheemaForge" class="cf-brand-logo" />'
            : '<span class="cf-brand-mark">CF</span>';
        echo '<div class="cf-brand">' . wp_kses_post($brand_mark) . '<span class="cf-brand-name">CheemaForge</span><span class="cf-dash-ver">v' . esc_html(CHEEMAFORGE_VERSION) . '</span></div>';
        echo '<nav class="cf-admin-tabs" aria-label="' . esc_attr__('CheemaForge Navigation', 'cheemaforge') . '">';
        foreach ($items as $item) {
            $label = wp_strip_all_tags((string) ($item[0] ?? ''));
            $slug  = sanitize_key((string) ($item[2] ?? ''));
            if ($label === '' || $slug === '') {
                continue;
            }
            $active = ($current === $slug) ? ' is-active' : '';
            echo '<a class="cf-admin-tab' . esc_attr($active) . '" href="' . esc_url(admin_url('admin.php?page=' . $slug)) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav></div>';
    }

    public static function render_subpage_tabs(): void {
        $current = self::current_cf_page();
        if ($current === '' || $current === 'cheemaforge') {
            return;
        }
        echo '<div class="cf-subpage-header">';
        self::render_tabs_bar();
        echo '</div>';
    }

    public static function handle_quick_create(): void {
        if (!current_user_can('edit_pages') || !check_admin_referer('cheemaforge_quick_create')) {
            wp_die('Unauthorized', 403);
        }

        $kind = isset($_GET['kind']) ? sanitize_key(wp_unslash((string) $_GET['kind'])) : 'page';

        if ($kind === 'header' || $kind === 'footer') {
            $id = wp_insert_post([
                'post_title'  => 'Site ' . ucfirst($kind),
                'post_type'   => 'cheemaforge_hf',
                'post_status' => 'publish',
            ]);
            if (!is_wp_error($id) && $id > 0) {
                update_post_meta($id, '_cf_hf_type', $kind);
                update_post_meta($id, '_cf_hf_enabled', '1');
                update_post_meta($id, '_cf_hf_condition', 'all');
                wp_safe_redirect(admin_url('admin.php?cheemaforge_editor=1&post=' . $id));
                exit;
            }
        } else {
            $id = wp_insert_post([
                'post_title'  => 'Untitled Page',
                'post_type'   => 'page',
                'post_status' => 'draft',
            ]);
            if (!is_wp_error($id) && $id > 0) {
                wp_safe_redirect(admin_url('admin.php?cheemaforge_editor=1&post=' . $id));
                exit;
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=cheemaforge'));
        exit;
    }

    public static function render(): void {
        if (!current_user_can('edit_pages')) {
            wp_die('Unauthorized', 403);
        }

        $pages = get_posts([
            'post_type'   => 'page',
            'post_status' => ['publish', 'draft'],
            'numberposts' => 15,
            'orderby'     => 'modified',
            'order'       => 'DESC',
        ]);

        $tb_templates = get_posts(['post_type' => 'cheemaforge_template', 'post_status' => 'publish', 'numberposts' => 30]);
        $tb_map       = [];
        foreach ($tb_templates as $t) {
            $loc = (string) get_post_meta($t->ID, '_cf_tb_location', true);
            if ($loc !== '') {
                $tb_map[$loc] = $t;
            }
        }

        $entries = get_posts(['post_type' => 'cheemaforge_entry', 'post_status' => 'publish', 'numberposts' => 6]);
        $webhook = (string) get_option('cheemaforge_form_webhook', '');

        $new_page_url   = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_quick_create&kind=page'), 'cheemaforge_quick_create');
        $new_header_url = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_quick_create&kind=header'), 'cheemaforge_quick_create');
        $new_footer_url = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_quick_create&kind=footer'), 'cheemaforge_quick_create');
        $kit_export_url = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_kit_export'), 'cheemaforge_kit_export');

        echo '<div class="cf-dash-wrap">';
        self::render_tabs_bar();

        echo '<div class="cf-dash-hero">';
        echo '<div><h1>Workspace</h1><p class="cf-dash-sub">Manage pages, global theme templates, and form webhooks.</p></div>';
        echo '<div class="cf-dash-actions">';
        echo '<a class="cf-btn cf-btn-primary" href="' . esc_url($new_page_url) . '">New Page</a>';
        echo '<a class="cf-btn" href="' . esc_url($new_header_url) . '">New Header</a>';
        echo '<a class="cf-btn" href="' . esc_url($new_footer_url) . '">New Footer</a>';
        echo '<a class="cf-btn" href="' . esc_url($kit_export_url) . '">Export Kit</a>';
        echo '</div></div>';

        echo '<div class="cf-dash-grid">';
        echo '<div>';

        echo '<div class="cf-card"><div class="cf-card-head"><h2>Recent Pages</h2><a class="cf-btn cf-btn-sm" href="' . esc_url(admin_url('edit.php?post_type=page')) . '">View All</a></div>';
        echo '<table class="cf-table"><thead><tr><th>Title</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($pages as $p) {
            $is_pub     = ($p->post_status === 'publish');
            $next_st    = $is_pub ? 'draft' : 'publish';
            $toggle_lbl = $is_pub ? 'Unpublish' : 'Publish';
            $edit_url   = admin_url('admin.php?cheemaforge_editor=1&post=' . $p->ID);
            $view_url   = get_permalink($p->ID);
            $toggle_url = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_page_status&post_id=' . $p->ID . '&status=' . $next_st), 'cheemaforge_page_status_' . $p->ID);
            $dup_url    = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_page_duplicate&post_id=' . $p->ID), 'cheemaforge_page_dup_' . $p->ID);
            $del_url    = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_page_delete&post_id=' . $p->ID), 'cheemaforge_page_del_' . $p->ID);

            echo '<tr>';
            echo '<td class="cf-page-title">' . esc_html($p->post_title ?: '(Untitled)') . '</td>';
            echo '<td><span class="cf-status-dot ' . ($is_pub ? 'is-pub' : 'is-draft') . '">' . esc_html($p->post_status) . '</span></td>';
            echo '<td><div class="cf-row-links">';
            echo '<a class="cf-link-primary" href="' . esc_url($edit_url) . '">Edit</a>';
            if ($view_url) {
                echo '<a href="' . esc_url($view_url) . '" target="_blank" rel="noopener noreferrer">View</a>';
            }
            echo '<a href="' . esc_url($toggle_url) . '">' . esc_html($toggle_lbl) . '</a>';
            echo '<a href="' . esc_url($dup_url) . '">Duplicate</a>';
            echo '<a class="cf-link-del" href="' . esc_url($del_url) . '" onclick="return confirm(\'Move this page to Trash?\')">Trash</a>';
            echo '</div></td></tr>';
        }
        echo '</tbody></table></div>';

        echo '<div class="cf-card"><div class="cf-card-head"><h2>Theme Builder</h2><span class="cf-card-meta">Override core WordPress templates</span></div>';
        echo '<div class="cf-tb-grid">';
        $locs = [
            'single'  => ['Single Post', 'Layout for individual blog articles.'],
            'archive' => ['Post Archive', 'Category, tag, and blog index grid.'],
            '404'     => ['404 Page', 'Custom page for missing URLs.'],
            'search'  => ['Search Results', 'Layout for site search queries.'],
        ];
        foreach ($locs as $key => [$label, $desc]) {
            $existing = $tb_map[$key] ?? null;
            $url      = $existing
                ? admin_url('admin.php?cheemaforge_editor=1&post=' . $existing->ID)
                : wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_tb_create&loc=' . $key), 'cheemaforge_tb_create_' . $key);
            echo '<div class="cf-tb-card">';
            echo '<div><div class="cf-tb-top"><strong>' . esc_html($label) . '</strong><span class="cf-status-dot ' . ($existing ? 'is-pub' : '') . '">' . ($existing ? 'Active' : 'Default') . '</span></div><p>' . esc_html($desc) . '</p></div>';
            echo '<div><a class="cf-btn cf-btn-sm ' . ($existing ? 'cf-btn-primary' : '') . '" href="' . esc_url($url) . '">' . ($existing ? 'Edit Template' : 'Create Template') . '</a></div>';
            echo '</div>';
        }
        echo '</div></div>';
        echo '</div>';

        echo '<div>';
        echo '<div class="cf-card"><div class="cf-card-head"><h2>Form Entries &amp; Webhook</h2></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:8px;margin-bottom:14px;">';
        wp_nonce_field('cheemaforge_save_webhook');
        echo '<input type="hidden" name="action" value="cheemaforge_save_webhook" />';
        echo '<input class="cf-input-dark" type="url" name="webhook_url" value="' . esc_attr($webhook) . '" placeholder="https://hooks.example.com/..." />';
        echo '<button type="submit" class="cf-btn cf-btn-primary">Save</button></form>';
        if ($entries) {
            foreach ($entries as $en) {
                echo '<div class="cf-entry-item"><strong>' . esc_html($en->post_title) . '</strong><div style="color:#71717a;margin-top:3px;word-break:break-word;">' . esc_html(wp_trim_words((string) $en->post_content, 16)) . '</div></div>';
            }
        } else {
            echo '<p style="color:#71717a;font-size:12px;margin:0;">No submissions recorded yet.</p>';
        }
        echo '</div>';

        echo '<div class="cf-card"><div class="cf-card-head"><h2>Import Website Kit</h2></div>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;flex-direction:column;gap:10px;">';
        wp_nonce_field('cheemaforge_kit_import');
        echo '<input type="hidden" name="action" value="cheemaforge_kit_import" />';
        echo '<input class="cf-input-dark" type="file" name="kit_file" accept=".json" style="padding:5px 8px;height:auto;" required />';
        echo '<button type="submit" class="cf-btn">Import Kit (.json)</button></form></div>';

        echo '<div class="cf-card"><div class="cf-card-head"><h2>Environment</h2></div>';
        echo '<div class="cf-sys-row"><span>PHP</span><strong>' . esc_html(PHP_VERSION) . '</strong></div>';
        echo '<div class="cf-sys-row"><span>WordPress</span><strong>' . esc_html(get_bloginfo('version')) . '</strong></div>';
        echo '<div class="cf-sys-row"><span>Theme</span><strong>' . esc_html(wp_get_theme()->get('Name')) . '</strong></div>';
        echo '</div>';

        echo '</div></div></div>';
    }

    public static function handle_tb_create(): void {
        $loc = isset($_GET['loc']) ? sanitize_key(wp_unslash((string) $_GET['loc'])) : '';
        if (!in_array($loc, ['single', 'archive', '404', 'search'], true) || !current_user_can('edit_pages') || !check_admin_referer('cheemaforge_tb_create_' . $loc)) {
            wp_die('Unauthorized', 403);
        }
        $id = wp_insert_post([
            'post_title'  => 'Theme Template: ' . strtoupper($loc),
            'post_type'   => 'cheemaforge_template',
            'post_status' => 'publish',
        ]);
        if (!is_wp_error($id)) {
            update_post_meta($id, '_cf_tb_location', $loc);
            wp_safe_redirect(admin_url('admin.php?cheemaforge_editor=1&post=' . $id));
            exit;
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge'));
        exit;
    }

    public static function handle_save_webhook(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('cheemaforge_save_webhook')) {
            wp_die('Unauthorized', 403);
        }
        $url = isset($_POST['webhook_url']) ? esc_url_raw(wp_unslash((string) $_POST['webhook_url'])) : '';
        update_option('cheemaforge_form_webhook', $url);
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge&saved=1'));
        exit;
    }

    public static function handle_kit_export(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('cheemaforge_kit_export')) {
            wp_die('Unauthorized', 403);
        }
        $kit = [
            'version' => CHEEMAFORGE_VERSION,
            'tokens'  => get_option('cheemaforge_tokens', []),
            'fonts'   => get_option('cheemaforge_fonts', []),
            'pages'   => array_map(static fn($p) => [
                'title'   => $p->post_title,
                'content' => $p->post_content,
            ], get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 20])),
        ];
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="cheemaforge-site-kit.json"');
        echo wp_json_encode($kit, JSON_PRETTY_PRINT);
        exit;
    }

    public static function handle_kit_import(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('cheemaforge_kit_import')) {
            wp_die('Unauthorized', 403);
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via is_uploaded_file & json_decode.
        $tmp = $_FILES['kit_file']['tmp_name'] ?? '';
        if ($tmp && is_uploaded_file($tmp)) {
            $raw  = file_get_contents($tmp);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data)) {
                if (!empty($data['tokens']) && is_array($data['tokens'])) {
                    update_option('cheemaforge_tokens', $data['tokens']);
                }
                if (!empty($data['fonts']) && is_array($data['fonts'])) {
                    update_option('cheemaforge_fonts', $data['fonts']);
                }
                if (!empty($data['pages']) && is_array($data['pages'])) {
                    foreach ($data['pages'] as $pg) {
                        if (!empty($pg['title'])) {
                            wp_insert_post([
                                'post_title'   => sanitize_text_field((string) $pg['title']) . ' (Kit)',
                                'post_content' => wp_slash((string) ($pg['content'] ?? '')),
                                'post_type'    => 'page',
                                'post_status'  => 'draft',
                            ]);
                        }
                    }
                }
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge&imported=1'));
        exit;
    }


public static function enforce_single_active_hf(int $meta_id, int $object_id, string $meta_key, mixed $meta_value): void {
        static $syncing = false;
        if ($syncing || $meta_key !== '_cf_hf_enabled' || (string) $meta_value !== '1') {
            return;
        }
        if (get_post_type($object_id) !== 'cheemaforge_hf') {
            return;
        }
        $type = (string) get_post_meta($object_id, '_cf_hf_type', true);
        if ($type !== 'header' && $type !== 'footer') {
            return;
        }

        $syncing = true;
        $others  = get_posts([
            'post_type'   => 'cheemaforge_hf',
            'post_status' => 'any',
            'numberposts' => 50,
            'fields'      => 'ids',
        ]);
        foreach ($others as $other_id) {
            $other_id = (int) $other_id;
            if ($other_id === $object_id) {
                continue;
            }
            if (get_post_meta($other_id, '_cf_hf_type', true) === $type && get_post_meta($other_id, '_cf_hf_enabled', true) === '1') {
                update_post_meta($other_id, '_cf_hf_enabled', '0');
            }
        }
        $syncing = false;
    }
}