<?php
declare(strict_types=1);

namespace CheemaForge\Admin;

use CheemaForge\DesignSystem\FontManager;
use CheemaForge\DesignSystem\GlobalTokens;

final class AdminMenu {
    public function register(): void {
        add_action('admin_menu', [$this, 'register_menus']);
        add_action('admin_post_cheemaforge_create', [$this, 'handle_create']);
        add_action('admin_post_cheemaforge_hf_update', [$this, 'handle_hf_update']);
        add_action('admin_post_cheemaforge_hf_delete', [$this, 'handle_hf_delete']);
        add_action('admin_post_cheemaforge_hf_duplicate', [$this, 'handle_hf_duplicate']);
        add_action('admin_post_cheemaforge_page_status', [$this, 'handle_page_status']);
        add_action('admin_post_cheemaforge_page_duplicate', [$this, 'handle_page_duplicate']);
        add_action('admin_post_cheemaforge_page_delete', [$this, 'handle_page_delete']);
        add_action('admin_post_cheemaforge_save_tokens', [$this, 'handle_save_tokens']);
        add_action('admin_post_cheemaforge_save_fonts', [$this, 'handle_save_fonts']);
        add_action('admin_init', [$this, 'maybe_render_editor']);
    }

    public function register_menus(): void {
        add_menu_page('CheemaForge', 'CheemaForge', 'edit_pages', 'cheemaforge', [$this, 'render_dashboard'], 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSJibGFjayIgc3Ryb2tlLXdpZHRoPSIyIiBzdHJva2UtbGluZWNhcD0icm91bmQiIHN0cm9rZS1saW5lam9pbj0icm91bmQiPjxyZWN0IHg9IjMiIHk9IjMiIHdpZHRoPSI3IiBoZWlnaHQ9IjciIHJ4PSIxLjUiLz48cmVjdCB4PSIxNCIgeT0iMyIgd2lkdGg9IjciIGhlaWdodD0iNyIgcng9IjEuNSIvPjxyZWN0IHg9IjMiIHk9IjE0IiB3aWR0aD0iNyIgaGVpZ2h0PSI3IiByeD0iMS41Ii8+PHBhdGggZD0iTTE0IDE3LjVoN00xNy41IDE0djciLz48L3N2Zz4=', 58);
        add_submenu_page('cheemaforge', 'Dashboard', 'Dashboard', 'edit_pages', 'cheemaforge', [$this, 'render_dashboard']);
        add_submenu_page('cheemaforge', 'Header & Footer', 'Header & Footer', 'edit_pages', 'cheemaforge-hf', [$this, 'render_hf_manager']);
        add_submenu_page('cheemaforge', 'Global Styles', 'Global Styles', 'manage_options', 'cheemaforge-styles', [$this, 'render_global_styles']);
        add_submenu_page('cheemaforge', 'Font Manager', 'Font Manager', 'manage_options', 'cheemaforge-fonts', [$this, 'render_font_manager']);
    }

    public function handle_create(): void {
        if (!current_user_can('edit_pages') || !check_admin_referer('cheemaforge_create_action')) {
            wp_die('Unauthorized', 403);
        }

        $kind = isset($_GET['kind']) ? sanitize_key(wp_unslash((string) $_GET['kind'])) : 'page';
        $isHf = in_array($kind, ['header', 'footer'], true);

        $post_id = wp_insert_post([
            'post_title'  => $isHf ? ucfirst($kind) . ' Template' : 'New CheemaForge Page',
            'post_type'   => $isHf ? 'cheemaforge_hf' : 'page',
            'post_status' => $isHf ? 'publish' : 'draft',
        ], true);

        if (is_wp_error($post_id)) {
            wp_die(esc_html($post_id->get_error_message()));
        }

        if ($isHf) {
            update_post_meta($post_id, '_cf_hf_type', $kind);
            update_post_meta($post_id, '_cf_hf_condition', 'all');
            update_post_meta($post_id, '_cf_hf_enabled', '0');
        }

        wp_safe_redirect(admin_url('admin.php?cheemaforge_editor=1&post=' . $post_id));
        exit;
    }

    public function handle_hf_update(): void {
        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id) || !check_admin_referer('cheemaforge_hf_update_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }

        $cond    = isset($_POST['condition']) ? sanitize_key(wp_unslash((string) $_POST['condition'])) : 'all';
        $allowed = ['all', 'front_page', 'pages', 'posts'];
        update_post_meta($post_id, '_cf_hf_condition', in_array($cond, $allowed, true) ? $cond : 'all');
        update_post_meta($post_id, '_cf_hf_enabled', !empty($_POST['enabled']) ? '1' : '0');
        update_post_meta($post_id, '_cf_hf_sticky', !empty($_POST['sticky']) ? '1' : '0');
        update_post_meta($post_id, '_cf_hf_transparent', !empty($_POST['transparent']) ? '1' : '0');

        wp_safe_redirect(admin_url('admin.php?page=cheemaforge-hf&updated=1'));
        exit;
    }

public function handle_hf_delete(): void {
        $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        if (!$post_id || !current_user_can('delete_post', $post_id) || !check_admin_referer('cheemaforge_hf_delete_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }
        $post = get_post($post_id);
        if ($post && $post->post_type === 'cheemaforge_hf') {
            wp_delete_post($post_id, true);
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge-hf&deleted=1'));
        exit;
    }

    public function handle_hf_duplicate(): void {
        $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id) || !check_admin_referer('cheemaforge_hf_dup_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }
        $src = get_post($post_id);
        if ($src && $src->post_type === 'cheemaforge_hf') {
            $new_id = wp_insert_post([
                'post_title'   => $src->post_title . ' (Copy)',
                'post_content' => wp_slash($src->post_content),
                'post_type'    => 'cheemaforge_hf',
                'post_status'  => 'publish',
            ]);
            if (!is_wp_error($new_id)) {
                foreach (['_cf_hf_type', '_cf_hf_condition', '_cf_hf_sticky', '_cf_hf_transparent'] as $k) {
                    update_post_meta($new_id, $k, get_post_meta($post_id, $k, true));
                }
                update_post_meta($new_id, '_cf_hf_enabled', '0');
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge-hf&duplicated=1'));
        exit;
    }

public function handle_page_status(): void {
        $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        $status  = isset($_GET['status']) ? sanitize_key(wp_unslash((string) $_GET['status'])) : '';
        if (!$post_id || !in_array($status, ['publish', 'draft'], true) || !current_user_can('publish_pages') || !current_user_can('edit_post', $post_id) || !check_admin_referer('cheemaforge_page_status_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }
        wp_update_post(['ID' => $post_id, 'post_status' => $status]);
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge&updated=1'));
        exit;
    }

    public function handle_page_duplicate(): void {
        $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        if (!$post_id || !current_user_can('edit_pages') || !current_user_can('edit_post', $post_id) || !check_admin_referer('cheemaforge_page_dup_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }
        $src = get_post($post_id);
        if ($src && $src->post_type === 'page') {
            $new_id = wp_insert_post([
                'post_title'   => $src->post_title . ' (Copy)',
                'post_content' => wp_slash($src->post_content),
                'post_type'    => 'page',
                'post_status'  => 'draft',
            ]);
            if (!is_wp_error($new_id)) {
                foreach (['_wp_page_template', '_cf_hide_title'] as $k) {
                    $val = get_post_meta($post_id, $k, true);
                    if ($val !== '') {
                        update_post_meta($new_id, $k, $val);
                    }
                }
            }
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge&duplicated=1'));
        exit;
    }

    public function handle_page_delete(): void {
        $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        if (!$post_id || !current_user_can('delete_post', $post_id) || !check_admin_referer('cheemaforge_page_del_' . $post_id)) {
            wp_die('Unauthorized', 403);
        }
        $post = get_post($post_id);
        if ($post && $post->post_type === 'page') {
            wp_trash_post($post_id);
        }
        wp_safe_redirect(admin_url('admin.php?page=cheemaforge&trashed=1'));
        exit;
    }

    public function handle_save_tokens(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('cheemaforge_tokens_action')) {
            wp_die('Unauthorized', 403);
        }

        $next = [];
        foreach (array_keys(GlobalTokens::defaults()) as $key) {
            $next[$key] = isset($_POST[$key]) ? GlobalTokens::clean(sanitize_text_field(wp_unslash((string) $_POST[$key]))) : '';
        }
        update_option(GlobalTokens::OPTION_KEY, $next);

        wp_safe_redirect(admin_url('admin.php?page=cheemaforge-styles&saved=1'));
        exit;
    }

    public function handle_save_fonts(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('cheemaforge_fonts_action')) {
            wp_die('Unauthorized', 403);
        }

        update_option(FontManager::OPTION_KEY, [
            'google_enabled' => !empty($_POST['google_enabled']),
            'google_family'  => isset($_POST['google_family']) ? sanitize_text_field(wp_unslash((string) $_POST['google_family'])) : '',
            'local_name'     => isset($_POST['local_name']) ? sanitize_text_field(wp_unslash((string) $_POST['local_name'])) : '',
            'local_url'      => isset($_POST['local_url']) ? esc_url_raw(wp_unslash((string) $_POST['local_url'])) : '',
        ]);

        wp_safe_redirect(admin_url('admin.php?page=cheemaforge-fonts&saved=1'));
        exit;
    }

    public function render_dashboard(): void {
        DashboardView::render();
    }

    public function render_hf_manager(): void {
        $create_header = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_create&kind=header'), 'cheemaforge_create_action');
        $create_footer = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_create&kind=footer'), 'cheemaforge_create_action');
        $items         = get_posts(['post_type' => 'cheemaforge_hf', 'post_status' => ['publish', 'draft'], 'numberposts' => 50]);
        $conditions    = ['all' => 'Entire Website', 'front_page' => 'Front Page', 'pages' => 'All Pages', 'posts' => 'All Posts'];

        echo '<div class="wrap"><h1>Header &amp; Footer Builder</h1><p>';
        echo '<a class="button button-primary" href="' . esc_url($create_header) . '">Create New Header</a> ';
        echo '<a class="button button-primary" href="' . esc_url($create_footer) . '">Create New Footer</a></p>';
        echo '<table class="widefat striped"><thead><tr><th>Title</th><th>Type</th><th>Display &amp; Behavior</th><th>Action</th></tr></thead><tbody>';

        foreach ($items as $item) {
            $type        = (string) (get_post_meta($item->ID, '_cf_hf_type', true) ?: 'header');
            $cond        = (string) (get_post_meta($item->ID, '_cf_hf_condition', true) ?: 'all');
            $enabled     = get_post_meta($item->ID, '_cf_hf_enabled', true) === '1';
            $sticky      = get_post_meta($item->ID, '_cf_hf_sticky', true) === '1';
            $transparent = get_post_meta($item->ID, '_cf_hf_transparent', true) === '1';
            $edit        = admin_url('admin.php?cheemaforge_editor=1&post=' . $item->ID);

            echo '<tr><td>' . esc_html($item->post_title) . '</td><td>' . esc_html(ucfirst($type)) . '</td><td>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">';
            echo '<input type="hidden" name="action" value="cheemaforge_hf_update" />';
            echo '<input type="hidden" name="post_id" value="' . esc_attr((string) $item->ID) . '" />';
            wp_nonce_field('cheemaforge_hf_update_' . $item->ID);
            echo '<label><input type="checkbox" name="enabled" value="1" ' . checked($enabled, true, false) . ' /> Active</label>';
            if ($type === 'header') {
                echo '<label><input type="checkbox" name="sticky" value="1" ' . checked($sticky, true, false) . ' /> Sticky</label>';
                echo '<label><input type="checkbox" name="transparent" value="1" ' . checked($transparent, true, false) . ' /> Transparent</label>';
            }
            echo '<select name="condition">';
            foreach ($conditions as $k => $label) {
                echo '<option value="' . esc_attr($k) . '" ' . selected($cond, $k, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select><button type="submit" class="button button-small">Save Rule</button></form></td>';
            $dup = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_hf_duplicate&post_id=' . $item->ID), 'cheemaforge_hf_dup_' . $item->ID);
            $del = wp_nonce_url(admin_url('admin-post.php?action=cheemaforge_hf_delete&post_id=' . $item->ID), 'cheemaforge_hf_delete_' . $item->ID);
            echo '<td style="display:flex;gap:6px;align-items:center;">';
            echo '<a class="button button-primary button-small" href="' . esc_url($edit) . '">Edit Visual</a>';
            echo '<a class="button button-small" href="' . esc_url($dup) . '">Duplicate</a>';
            echo '<a class="button button-small button-link-delete" href="' . esc_url($del) . '" onclick="return confirm(\'Delete this template permanently?\')">Delete</a>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public function render_global_styles(): void {
        $tokens = GlobalTokens::get();
        echo '<div class="wrap"><h1>Global Design Tokens</h1>';
        if (!empty($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag.
            echo '<div class="notice notice-success"><p>Global tokens saved.</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="cheemaforge_save_tokens" />';
        wp_nonce_field('cheemaforge_tokens_action');
        echo '<table class="form-table">';
        foreach ($tokens as $k => $v) {
            echo '<tr><th><label for="cf-' . esc_attr($k) . '">' . esc_html(ucwords(str_replace('_', ' ', $k))) . '</label></th>';
            echo '<td><input id="cf-' . esc_attr($k) . '" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '" class="regular-text" /></td></tr>';
        }
        echo '</table><p><button type="submit" class="button button-primary">Save Tokens</button></p></form></div>';
    }

    public function render_font_manager(): void {
        $cfg = FontManager::get();
        echo '<div class="wrap"><h1>Font Manager</h1>';
        if (!empty($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag.
            echo '<div class="notice notice-success"><p>Font settings saved.</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="cheemaforge_save_fonts" />';
        wp_nonce_field('cheemaforge_fonts_action');
        echo '<table class="form-table">';
        echo '<tr><th>Local Font Family Name</th><td><input name="local_name" value="' . esc_attr($cfg['local_name']) . '" class="regular-text" placeholder="e.g. InterLocal" /></td></tr>';
        echo '<tr><th>Local Font File URL</th><td><input name="local_url" value="' . esc_attr($cfg['local_url']) . '" class="regular-text" placeholder="https://yoursite.com/wp-content/uploads/font.woff2" /><p class="description">Supports .woff2, .woff, .ttf, .otf (no external requests).</p></td></tr>';
        echo '<tr><th>Optional Google Fonts</th><td><label><input type="checkbox" name="google_enabled" value="1" ' . checked($cfg['google_enabled'], true, false) . ' /> Enable Google Fonts request</label></td></tr>';
        echo '<tr><th>Google Font Family</th><td><input name="google_family" value="' . esc_attr($cfg['google_family']) . '" class="regular-text" placeholder="e.g. Inter:wght@400;600;700" /></td></tr>';
        echo '</table><p><button type="submit" class="button button-primary">Save Fonts</button></p></form></div>';
    }

    public function maybe_render_editor(): void {
        if (empty($_GET['cheemaforge_editor']) || empty($_GET['post'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor route check.
            return;
        }
        $post_id = absint(wp_unslash($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Capability checked immediately below.
        if (!current_user_can('edit_post', $post_id)) {
            wp_die('Unauthorized', 403);
        }

        wp_enqueue_media();
        FontManager::enqueue_google();

        $asset_file = CHEEMAFORGE_DIR . 'build/index.asset.php';
        $asset      = is_readable($asset_file) ? require $asset_file : ['dependencies' => [], 'version' => CHEEMAFORGE_VERSION];

        wp_enqueue_script('cheemaforge-editor', CHEEMAFORGE_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true);
        wp_enqueue_style('cheemaforge-editor', CHEEMAFORGE_URL . 'build/index.css', [], $asset['version']);

        $menus = array_map(static function ($m) {
            $raw   = wp_get_nav_menu_items($m->term_id);
            $items = is_array($raw) ? array_values(array_map(static fn($i) => ['title' => $i->title, 'url' => $i->url], $raw)) : [];
            return ['id' => $m->term_id, 'name' => $m->name, 'items' => $items];
        }, wp_get_nav_menus());
        $logo_id  = (int) get_theme_mod('custom_logo');
        $logo_url = $logo_id ? (string) wp_get_attachment_image_url($logo_id, 'full') : '';

$wp_fonts = [];
        if (function_exists('wp_get_global_settings')) {
            $fams = wp_get_global_settings(['typography', 'fontFamilies']);
            if (is_array($fams)) {
                foreach ($fams as $group) {
                    if (!is_array($group)) continue;
                    foreach ($group as $f) {
                        if (!empty($f['fontFamily']) && !empty($f['name'])) {
                            $wp_fonts[] = ['label' => $f['name'] . ' (Theme)', 'value' => $f['fontFamily'], 'google' => false];
                        }
                    }
                }
            }
        }
        // Native WordPress 6.5+ Font Library (wp_font_family)
        $lib_fonts = get_posts(['post_type' => 'wp_font_family', 'post_status' => 'publish', 'numberposts' => 50]);
        foreach ($lib_fonts as $lf) {
            $data = json_decode((string) $lf->post_content, true);
            $fam  = is_array($data) && !empty($data['fontFamily']) ? (string) $data['fontFamily'] : $lf->post_title;
            if ($fam !== '') {
                $wp_fonts[] = ['label' => $lf->post_title . ' (WP Font Library)', 'value' => $fam, 'google' => false];
            }
        }
        $local_font = FontManager::get();
        if (!empty($local_font['local_name'])) {
            $wp_fonts[] = ['label' => $local_font['local_name'] . ' (Local)', 'value' => '"' . $local_font['local_name'] . '", sans-serif', 'google' => false];
        }

        wp_localize_script('cheemaforge-editor', 'CheemaForgeConfig', [
            'fonts'    => $wp_fonts,
            'postId'   => $post_id,
            'restUrl'  => esc_url_raw(rest_url('cheemaforge/v1/')),
            'nonce'    => wp_create_nonce('wp_rest'),
            'backUrl'  => esc_url_raw(admin_url('admin.php?page=cheemaforge')),
            'siteName' => get_bloginfo('name'),
            'logoUrl'  => $logo_url,
            'menus'    => $menus,
            'sitePages' => array_values(array_map(static fn($p) => [
                'id'    => $p->ID,
                'title' => $p->post_title !== '' ? $p->post_title : '(Untitled #' . $p->ID . ')',
                'url'   => (string) get_permalink($p->ID),
                'type'  => $p->post_type,
            ], get_posts([
                'post_type'      => ['page', 'post'],
                'post_status'    => ['publish', 'draft'],
                'numberposts'    => 200,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            ]))),
            'wooActive' => class_exists('WooCommerce'),
        ]);

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CheemaForge Editor</title>';
        if (function_exists('wp_print_font_faces')) {
            wp_print_font_faces();
        }
        wp_add_inline_style('cheemaforge-editor', FontManager::to_css() . GlobalTokens::to_css());
        wp_print_styles();
        wp_print_head_scripts();
        echo '</head><body style="margin:0;overflow:hidden;"><div id="cheemaforge-root"></div>';
        wp_print_media_templates();
        wp_print_footer_scripts();
        echo '</body></html>';
        exit;
    }
}