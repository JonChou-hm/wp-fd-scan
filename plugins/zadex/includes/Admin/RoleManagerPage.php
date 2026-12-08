<?php
namespace Zadex\Admin;

defined('ABSPATH') || exit;

use Zadex\Team\Access;

/**
 * "Zadex → Role Manager" (T170): the editor access mode of every role except administrator (No access / Content
 * only / Full access), plus the notes email switch (T169, `zadex_settings.notes_emails`).
 */
final class RoleManagerPage
{
    public const SLUG = 'zadex-roles';
    public const ACTION = 'zadex_save_roles';

    public function register(): void
    {
        // After Admin::menu() added the parent "Zadex" menu.
        add_action('admin_menu', [$this, 'menu'], 20);
        add_action('admin_post_' . self::ACTION, [$this, 'handle_save']);
    }

    public function menu(): void
    {
        add_submenu_page('zadex', __('Role Manager', 'zadex'), __('Role Manager', 'zadex'), 'manage_options', self::SLUG, [$this, 'render']);
    }

    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::SLUG] + $args, admin_url('admin.php'));
    }

    /** @return array<string, string> role slug => translated name, administrator excluded */
    public static function roles(): array
    {
        $names = function_exists('wp_roles') ? (array) wp_roles()->get_names() : [];
        unset($names['administrator']);
        $out = [];
        foreach ($names as $slug => $name) {
            $out[(string) $slug] = function_exists('translate_user_role') ? translate_user_role((string) $name) : (string) $name;
        }
        return $out;
    }

    /** @return array<string, string> */
    public static function mode_labels(): array
    {
        return [
            Access::NONE    => __('No access', 'zadex'),
            Access::CONTENT => __('Content only', 'zadex'),
            Access::FULL    => __('Full access', 'zadex'),
        ];
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $config = Access::roles_config();
        $labels = self::mode_labels();
        $settings = get_option('zadex_settings', []);
        $emails = !is_array($settings) || !array_key_exists('notes_emails', $settings) || !empty($settings['notes_emails']);
        ?>
<div class="wrap zadex-role-manager">
  <h1><?php esc_html_e('Role Manager', 'zadex'); ?></h1>
  <?php Notices::render(self::SLUG); ?>
  <p class="description" style="max-width:720px"><?php esc_html_e('Choose what each role can do in the Zadex editor. Administrators always have full access. "Content only" users can change the text, images and links of existing widgets, but cannot add, remove or move elements, change styles, site settings or page settings. Elements marked "Lock design" cannot be changed by them at all.', 'zadex'); ?></p>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
    <?php wp_nonce_field(self::ACTION); ?>
    <table class="widefat striped" style="max-width:720px">
      <thead><tr><th><?php esc_html_e('Role', 'zadex'); ?></th><?php foreach ($labels as $label) : ?><th><?php echo esc_html($label); ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach (self::roles() as $slug => $name) :
          $mode = $config[$slug] ?? Access::FULL; ?>
        <tr data-role="<?php echo esc_attr($slug); ?>">
          <td><strong><?php echo esc_html($name); ?></strong> <code><?php echo esc_html($slug); ?></code></td>
          <?php foreach ($labels as $value => $label) : ?>
            <td><label><input type="radio" name="roles[<?php echo esc_attr($slug); ?>]" value="<?php echo esc_attr($value); ?>" <?php checked($mode, $value); ?>> <span class="screen-reader-text"><?php echo esc_html($label); ?></span></label></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <h2><?php esc_html_e('Notes', 'zadex'); ?></h2>
    <label><input type="hidden" name="notes_emails" value="0"><input type="checkbox" name="notes_emails" value="1" <?php checked($emails); ?>> <?php esc_html_e('Email users when they are @mentioned in a note', 'zadex'); ?></label>
    <?php submit_button(); ?>
  </form>
</div>
        <?php
    }

    /** admin-post.php: capability + nonce, then only the two known fields (sanitized), persist, redirect back. */
    public function handle_save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION);
        $input = [
            'roles'        => isset($_POST['roles']) && is_array($_POST['roles']) ? map_deep(wp_unslash($_POST['roles']), 'sanitize_key') : [],
            'notes_emails' => isset($_POST['notes_emails']) && sanitize_key(wp_unslash($_POST['notes_emails'])) === '1',
        ];
        $this->save($input);
        Notices::add(self::SLUG, __('Settings saved.', 'zadex'));
        wp_safe_redirect(self::url());
        exit;
    }

    /**
     * Capability + nonce check, then sanitize and persist (split from handle_save for tests).
     *
     * @return array{roles: array<string, string>, notes_emails: bool}
     */
    public function save(array $input): array
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION);
        $roles = Access::sanitize_roles(is_array($input['roles'] ?? null) ? $input['roles'] : [], array_keys(self::roles()));
        update_option(Access::OPTION, $roles);
        $emails = !empty($input['notes_emails']);
        $settings = get_option('zadex_settings', []);
        $settings = is_array($settings) ? $settings : [];
        $settings['notes_emails'] = $emails;
        update_option('zadex_settings', $settings);
        return ['roles' => $roles, 'notes_emails' => $emails];
    }
}
