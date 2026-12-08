<?php
namespace Zadex\Admin;

defined('ABSPATH') || exit;

use Zadex\Editor\EditorLoader;
use Zadex\Theme\Conditions;
use Zadex\Theme\TemplatePost;

/**
 * "Zadex → Theme Builder": theme templates by type (tabs), each with its conditions summary, status, an edit
 * link and delete; "Add new" (name + type) creates a draft and opens it in the editor.
 */
final class ThemeBuilderPage
{
    public const SLUG = 'zadex-theme-builder';
    public const ACTION_CREATE = 'zadex_theme_create';
    public const ACTION_DELETE = 'zadex_theme_delete';

    private EditorLoader $editor;

    public function __construct(EditorLoader $editor)
    {
        $this->editor = $editor;
    }

    public function register(): void
    {
        // After Admin::menu() added the parent "Zadex" menu.
        add_action('admin_menu', [$this, 'menu'], 20);
        add_action('admin_post_' . self::ACTION_CREATE, [$this, 'handle_create']);
        add_action('admin_post_' . self::ACTION_DELETE, [$this, 'handle_delete']);
    }

    public static function url(string $type = ''): string
    {
        $args = ['page' => self::SLUG];
        if ($type !== '') {
            $args['type'] = $type;
        }
        return add_query_arg($args, admin_url('admin.php'));
    }

    public function menu(): void
    {
        add_submenu_page('zadex', __('Theme Builder', 'zadex'), __('Theme Builder', 'zadex'), TemplatePost::CAPABILITY, self::SLUG, [$this, 'render']);
    }

    /** Templates of a type ('' = all), newest first. @return \WP_Post[] */
    public static function templates(string $type = ''): array
    {
        $args = [
            'post_type'        => TemplatePost::POST_TYPE,
            'post_status'      => ['publish', 'draft', 'pending', 'private', 'future'],
            'numberposts'      => 200,
            'orderby'          => 'modified',
            'order'            => 'DESC',
        ];
        if ($type !== '') {
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- templates are filtered by their type meta; bounded admin list.
            $args['meta_key'] = TemplatePost::META_TYPE;
            $args['meta_value'] = $type;
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        }
        return get_posts($args);
    }

    public function render(): void
    {
        if (!current_user_can(TemplatePost::CAPABILITY)) {
            return;
        }
        $labels = TemplatePost::type_labels();
        // List filter tab (?type=header): display only, validated against the known template types; nothing is
        // changed on this screen (create / delete go through the nonce-checked admin-post handlers below).
        $current = TemplatePost::sanitize_type(isset($_GET['type']) ? sanitize_key(wp_unslash($_GET['type'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $posts = self::templates($current);
        ?>
<div class="wrap zadex-theme-builder">
  <h1 class="wp-heading-inline"><?php esc_html_e('Theme Builder', 'zadex'); ?></h1>
  <?php Notices::render(self::SLUG); ?>
  <?php MigratorBanner::render(self::SLUG); ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="zadex-theme-builder__new" style="display:flex;gap:8px;align-items:center;margin:12px 0;flex-wrap:wrap">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION_CREATE); ?>">
    <?php wp_nonce_field(self::ACTION_CREATE); ?>
    <label class="screen-reader-text" for="zadex-template-name"><?php esc_html_e('Template name', 'zadex'); ?></label>
    <input type="text" id="zadex-template-name" name="name" class="regular-text" placeholder="<?php esc_attr_e('Template name', 'zadex'); ?>" required>
    <label class="screen-reader-text" for="zadex-template-type"><?php esc_html_e('Template type', 'zadex'); ?></label>
    <select id="zadex-template-type" name="type">
      <?php foreach ($labels as $value => $label) : ?>
        <option value="<?php echo esc_attr($value); ?>" <?php selected($value, $current !== '' ? $current : 'header'); ?>><?php echo esc_html($label); ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="button button-primary"><?php esc_html_e('Add new', 'zadex'); ?></button>
  </form>
  <nav class="nav-tab-wrapper">
    <a href="<?php echo esc_url(self::url()); ?>" class="nav-tab<?php echo $current === '' ? ' nav-tab-active' : ''; ?>"><?php esc_html_e('All', 'zadex'); ?></a>
    <?php foreach ($labels as $value => $label) : ?>
      <a href="<?php echo esc_url(self::url($value)); ?>" class="nav-tab<?php echo $current === $value ? ' nav-tab-active' : ''; ?>" data-type="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></a>
    <?php endforeach; ?>
  </nav>
  <table class="widefat striped zadex-theme-builder__list" style="margin-top:12px">
    <thead><tr>
      <th><?php esc_html_e('Name', 'zadex'); ?></th>
      <th><?php esc_html_e('Type', 'zadex'); ?></th>
      <th><?php esc_html_e('Display conditions', 'zadex'); ?></th>
      <th><?php esc_html_e('Status', 'zadex'); ?></th>
      <th><?php esc_html_e('Actions', 'zadex'); ?></th>
    </tr></thead>
    <tbody>
    <?php if (!$posts) : ?>
      <tr><td colspan="5"><?php esc_html_e('No templates yet. Add one above.', 'zadex'); ?></td></tr>
    <?php endif; ?>
    <?php foreach ($posts as $post) :
        $type = TemplatePost::type((int) $post->ID);
        $edit = $this->editor->edit_url((int) $post->ID);
        $delete = wp_nonce_url(add_query_arg(['action' => self::ACTION_DELETE, 'id' => (int) $post->ID], admin_url('admin-post.php')), self::ACTION_DELETE . '_' . (int) $post->ID);
        $status = get_post_status_object($post->post_status);
        ?>
      <tr data-template-id="<?php echo (int) $post->ID; ?>">
        <td><strong><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($post->post_title !== '' ? $post->post_title : __('(no title)', 'zadex')); ?></a></strong></td>
        <td><?php echo esc_html($labels[$type] ?? $type); ?></td>
        <td><?php echo esc_html(Conditions::summary(TemplatePost::conditions((int) $post->ID))); ?></td>
        <td><?php echo esc_html($status ? $status->label : $post->post_status); ?></td>
        <td>
          <a class="button button-small" href="<?php echo esc_url($edit); ?>"><?php esc_html_e('Edit with Zadex', 'zadex'); ?></a>
          <a class="button button-small button-link-delete" href="<?php echo esc_url($delete); ?>" data-zadex-confirm="<?php echo esc_attr__('Delete this template permanently?', 'zadex'); ?>"><?php esc_html_e('Delete', 'zadex'); ?></a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
        <?php
    }

    /** admin-post.php: capability + nonce, then create a draft template and open it in the editor. */
    public function handle_create(): void
    {
        if (!current_user_can(TemplatePost::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_CREATE);
        $url = $this->create([
            'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '',
            'type' => isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '',
        ]);
        if ($url === null) {
            Notices::add(self::SLUG, __('The template could not be created.', 'zadex'), 'error');
            $url = self::url();
        }
        wp_safe_redirect($url);
        exit;
    }

    /** Capability + nonce check, create; returns the editor URL, or null when the template could not be created. */
    public function create(array $input): ?string
    {
        if (!current_user_can(TemplatePost::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_CREATE);
        $name = sanitize_text_field((string) ($input['name'] ?? ''));
        $type = TemplatePost::sanitize_type(sanitize_key((string) ($input['type'] ?? '')));
        $id = $type !== '' ? TemplatePost::create($name, $type) : 0;
        return $id ? $this->editor->edit_url($id) : null;
    }

    /** admin-post.php: capability + per-template nonce, then delete. */
    public function handle_delete(): void
    {
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        if (!current_user_can(TemplatePost::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_DELETE . '_' . $id);
        $url = $this->delete($id);
        Notices::add(self::SLUG, __('Template deleted.', 'zadex'));
        wp_safe_redirect($url);
        exit;
    }

    public function delete(int $id): string
    {
        if (!current_user_can(TemplatePost::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_DELETE . '_' . $id);
        $type = '';
        if (TemplatePost::is_template($id)) {
            $type = TemplatePost::type($id);
            wp_delete_post($id, true);
        }
        return self::url($type);
    }
}
