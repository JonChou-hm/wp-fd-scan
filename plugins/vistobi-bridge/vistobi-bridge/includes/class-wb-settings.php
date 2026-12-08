<?php
if (!defined('ABSPATH')) exit;

class Vistobi_Bridge_Settings {
    const PAGE = 'vistobi-bridge';

    public static function admin_menu() {
        add_options_page('Vistobi Bridge', 'Vistobi Bridge', 'manage_options', self::PAGE, [__CLASS__, 'render']);
    }

    // Shows a notice only on the Plugins screen and this plugin's own settings page, never elsewhere.
    public static function plugin_screen_notice($message, $type = 'warning') {
        add_action('admin_notices', function () use ($message, $type) {
            if (!current_user_can('activate_plugins')) return;
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if (!$screen || !in_array($screen->id, ['plugins', 'settings_page_' . self::PAGE], true)) return;
            printf('<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr($type), esc_html($message));
        });
    }

    public static function page_url() {
        return admin_url('options-general.php?page=' . self::PAGE);
    }

    public static function action_links($links) {
        array_unshift($links, '<a href="' . esc_url(self::page_url()) . '">' . esc_html__('Connect to Vistobi', 'vistobi-bridge') . '</a>');
        return $links;
    }

    // One code holds both the address and the key, so the user pastes a single thing into Vistobi.
    public static function connection_code($token) {
        $json = wp_json_encode(['u' => rest_url(Vistobi_Bridge_API::NAMESPACE), 'k' => $token]);
        return 'VB1-' . rtrim(strtr(base64_encode($json), '+/', '-_'), '='); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- packs the address and key into one copyable code, not obfuscation.
    }

    public static function enqueue($hook) {
        if ($hook !== 'settings_page_' . self::PAGE) return;
        wp_register_script('vistobi-bridge-settings', false, [], VISTOBI_BRIDGE_VERSION, true);
        wp_enqueue_script('vistobi-bridge-settings');
        $done = wp_json_encode(__('Copied. Now paste it in Vistobi.', 'vistobi-bridge'));
        wp_add_inline_script('vistobi-bridge-settings', "(function(){document.querySelectorAll('[data-vb-copy]').forEach(function(b){b.addEventListener('click',function(){var i=document.getElementById(b.getAttribute('data-vb-copy'));var s=document.getElementById(b.getAttribute('data-vb-status'));var ok=function(){if(s)s.textContent=$done;};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(i.value).then(ok);}else{i.select();document.execCommand('copy');ok();}});});document.querySelectorAll('[data-vb-select]').forEach(function(t){t.addEventListener('click',function(){t.select();});});document.querySelectorAll('[data-vb-confirm]').forEach(function(f){f.addEventListener('submit',function(e){if(!window.confirm(f.getAttribute('data-vb-confirm')))e.preventDefault();});});})();");
    }

    // Users Vistobi may work as: anyone who can edit posts. Administrators are listed too, but an
    // Editor or Author account limits Vistobi to that role's rights.
    private static function eligible_users() {
        return get_users(['capability' => 'edit_posts', 'orderby' => 'display_name', 'number' => 200, 'fields' => ['ID', 'display_name', 'user_login']]);
    }

    private static function role_name($user_id) {
        $user = get_userdata($user_id);
        if (!$user || !$user->roles) return '';
        $roles = wp_roles()->get_names();
        $role = reset($user->roles);
        return isset($roles[$role]) ? translate_user_role($roles[$role]) : $role;
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;

        $new_token = null;
        $saved_user = false;
        if (isset($_POST['vistobi_bridge_regenerate']) && check_admin_referer('vistobi_bridge_regenerate_token')) {
            $new_token = Vistobi_Bridge_Auth::regenerate_token();
        }
        if (isset($_POST['vistobi_bridge_owner']) && check_admin_referer('vistobi_bridge_owner')) {
            $saved_user = Vistobi_Bridge_Auth::set_owner(absint(wp_unslash($_POST['vistobi_bridge_owner'])));
        }

        $has_token = Vistobi_Bridge_Auth::has_token();
        $created = Vistobi_Bridge_Auth::get_token_created();
        $owner_id = Vistobi_Bridge_Auth::owner_id();
        $seo_plugin = Vistobi_Bridge_SEO::active_plugin();
        $box = 'background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:20px 24px;margin:16px 0;max-width:820px;';
        ?>
        <div class="wrap">
            <h1>Vistobi Bridge <span style="font-size:13px;color:#646970;">v<?php echo esc_html(VISTOBI_BRIDGE_VERSION); ?></span></h1>
            <p style="max-width:820px;"><?php esc_html_e('Connects this site to Vistobi. Vistobi reads your posts, pages and products with their SEO data, and saves the drafts and changes you approve in Vistobi. It can only work with content (posts, pages, products, media and SEO fields), and only with the rights of the WordPress user chosen below. It cannot change settings, users, plugins or themes.', 'vistobi-bridge'); ?></p>

            <?php if ($saved_user): ?>
                <div class="notice notice-success inline"><p><?php esc_html_e('Saved.', 'vistobi-bridge'); ?></p></div>
            <?php endif; ?>

            <?php if ($new_token): ?>
                <div style="<?php echo esc_attr($box); ?>border-left:4px solid #00a32a;">
                    <h2 style="margin-top:0;"><?php esc_html_e('Your connection code is ready', 'vistobi-bridge'); ?></h2>
                    <p><?php esc_html_e('Copy it, go back to Vistobi and paste it in the last step, then click "Connect". For security the code is shown only now.', 'vistobi-bridge'); ?></p>
                    <textarea id="vb-code" readonly rows="3" style="width:100%;font-family:monospace;font-size:13px;" data-vb-select="1"><?php echo esc_textarea(self::connection_code($new_token)); ?></textarea>
                    <p>
                        <button type="button" class="button button-primary button-hero" data-vb-copy="vb-code" data-vb-status="vb-code-status"><?php esc_html_e('Copy connection code', 'vistobi-bridge'); ?></button>
                        <span id="vb-code-status" style="margin-left:12px;color:#00a32a;font-weight:600;"></span>
                    </p>
                    <details style="margin-top:12px;">
                        <summary style="cursor:pointer;color:#646970;"><?php esc_html_e('Advanced: API endpoint and key separately', 'vistobi-bridge'); ?></summary>
                        <p><strong><?php esc_html_e('API endpoint:', 'vistobi-bridge'); ?></strong> <code><?php echo esc_html(rest_url(Vistobi_Bridge_API::NAMESPACE)); ?></code></p>
                        <p><strong><?php esc_html_e('Key:', 'vistobi-bridge'); ?></strong></p>
                        <input id="vb-key" type="text" readonly style="width:100%;font-family:monospace;" value="<?php echo esc_attr($new_token); ?>">
                        <p><button type="button" class="button" data-vb-copy="vb-key" data-vb-status="vb-key-status"><?php esc_html_e('Copy key', 'vistobi-bridge'); ?></button> <span id="vb-key-status"></span></p>
                    </details>
                </div>
            <?php else: ?>
                <div style="<?php echo esc_attr($box); ?>">
                    <h2 style="margin-top:0;"><?php echo $has_token ? esc_html__('Connect again', 'vistobi-bridge') : esc_html__('Connect to Vistobi', 'vistobi-bridge'); ?></h2>
                    <ol style="margin-left:18px;">
                        <li><?php esc_html_e('Click the button below.', 'vistobi-bridge'); ?></li>
                        <li><?php esc_html_e('Copy the connection code that appears.', 'vistobi-bridge'); ?></li>
                        <li><?php esc_html_e('Paste it in Vistobi and click "Connect".', 'vistobi-bridge'); ?></li>
                    </ol>
                    <?php if ($has_token): ?>
                        <p style="color:#646970;"><?php esc_html_e('This site is already connected. A new code replaces the current one, so Vistobi needs the new code too.', 'vistobi-bridge'); ?></p>
                    <?php endif; ?>
                    <form method="post"<?php if ($has_token): ?> data-vb-confirm="<?php esc_attr_e('The current connection stops working until you paste the new code in Vistobi. Continue?', 'vistobi-bridge'); ?>"<?php endif; ?>>
                        <?php wp_nonce_field('vistobi_bridge_regenerate_token'); ?>
                        <input type="hidden" name="vistobi_bridge_regenerate" value="1">
                        <?php
                        submit_button(
                            $has_token ? __('Create a new connection code', 'vistobi-bridge') : __('Create connection code', 'vistobi-bridge'),
                            $has_token ? 'secondary large' : 'primary large',
                            'submit',
                            false
                        );
                        ?>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($has_token): ?>
                <div style="<?php echo esc_attr($box); ?>">
                    <h2 style="margin-top:0;"><?php esc_html_e('WordPress user for Vistobi', 'vistobi-bridge'); ?></h2>
                    <p><?php esc_html_e('Vistobi works with the rights of this user, and new drafts get this user as author. Choose an Editor or Author account if you want Vistobi to have fewer rights.', 'vistobi-bridge'); ?></p>
                    <form method="post">
                        <?php wp_nonce_field('vistobi_bridge_owner'); ?>
                        <select name="vistobi_bridge_owner">
                            <?php if (!$owner_id): ?><option value="0"><?php esc_html_e('Choose a user', 'vistobi-bridge'); ?></option><?php endif; ?>
                            <?php foreach (self::eligible_users() as $user): ?>
                                <option value="<?php echo esc_attr($user->ID); ?>" <?php selected((int) $user->ID, $owner_id); ?>><?php echo esc_html($user->display_name . ' (' . self::role_name($user->ID) . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php submit_button(__('Save', 'vistobi-bridge'), 'secondary', 'submit', false); ?>
                    </form>
                </div>
            <?php endif; ?>

            <h2><?php esc_html_e('Status', 'vistobi-bridge'); ?></h2>
            <p><strong><?php esc_html_e('Connection key:', 'vistobi-bridge'); ?></strong>
                <?php if ($has_token): ?>
                    <span style="color:#008a20;">&#9679; <?php esc_html_e('Active', 'vistobi-bridge'); ?></span><?php if ($created): ?> <span style="color:#646970;">(<?php
                        /* translators: %s: date and time the key was created, in UTC. */
                        echo esc_html(sprintf(__('created %s UTC', 'vistobi-bridge'), $created));
                    ?>)</span><?php endif; ?>
                <?php else: ?>
                    <?php esc_html_e('Not created yet', 'vistobi-bridge'); ?>
                <?php endif; ?>
            </p>
            <p><strong><?php esc_html_e('SEO plugin:', 'vistobi-bridge'); ?></strong> <?php echo esc_html($seo_plugin === 'yoast' ? 'Yoast SEO' : ($seo_plugin === 'rankmath' ? 'Rank Math' : __('none (Yoast or Rank Math recommended)', 'vistobi-bridge'))); ?></p>

            <details style="margin-top:16px;max-width:820px;">
                <summary style="cursor:pointer;color:#646970;"><?php esc_html_e('Technical details', 'vistobi-bridge'); ?></summary>
                <p><?php esc_html_e('API endpoint:', 'vistobi-bridge'); ?> <code><?php echo esc_html(rest_url(Vistobi_Bridge_API::NAMESPACE)); ?></code></p>
                <ul>
                    <li><code>GET /site</code></li>
                    <li><code>GET /content</code> – <?php esc_html_e('posts, pages, products with SEO data', 'vistobi-bridge'); ?></li>
                    <li><code>GET /content/{id}</code>, <code>PUT/PATCH /content/{id}</code></li>
                    <li><code>POST /content</code> – <?php esc_html_e('new draft', 'vistobi-bridge'); ?></li>
                    <li><code>POST /media</code>, <code>GET /categories</code>, <code>GET /tags</code></li>
                </ul>
                <p><code>Authorization: Bearer ******</code></p>
            </details>
        </div>
        <?php
    }
}
