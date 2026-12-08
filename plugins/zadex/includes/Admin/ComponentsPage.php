<?php
namespace Zadex\Admin;

defined('ABSPATH') || exit;

use Zadex\Components\ComponentPost;
use Zadex\Components\Usage;
use Zadex\Editor\EditorLoader;

/**
 * "Zadex → Components" (T168): components and global widgets with their type, usage count (posts that place them,
 * from the usage index), an edit link (the component opens in the editor as its own document) and delete, which
 * warns when the component is still in use (its instances then render nothing).
 */
final class ComponentsPage
{
    public const SLUG = 'zadex-components';
    public const ACTION_DELETE = 'zadex_component_delete';

    private EditorLoader $editor;

    public function __construct(EditorLoader $editor)
    {
        $this->editor = $editor;
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu'], 21);
        add_action('admin_post_' . self::ACTION_DELETE, [$this, 'handle_delete']);
    }

    public static function url(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => self::SLUG], $args), admin_url('admin.php'));
    }

    public function menu(): void
    {
        add_submenu_page('zadex', __('Components', 'zadex'), __('Components', 'zadex'), 'edit_posts', self::SLUG, [$this, 'render']);
    }

    public function delete_url(int $id): string
    {
        return wp_nonce_url(add_query_arg(['action' => self::ACTION_DELETE, 'id' => $id], admin_url('admin-post.php')), self::ACTION_DELETE . '_' . $id);
    }

    public static function kind_label(string $kind): string
    {
        return $kind === 'widget' ? __('Global widget', 'zadex') : __('Component', 'zadex');
    }

    public function render(): void
    {
        if (!current_user_can('edit_posts')) {
            return;
        }
        $posts = ComponentPost::all();
        ?>
<div class="wrap zadex-components">
  <h1 class="wp-heading-inline"><?php esc_html_e('Components', 'zadex'); ?></h1>
  <?php Notices::render(self::SLUG); ?>
  <p class="description"><?php esc_html_e('Reusable sections and global widgets. Create one in the editor: right-click an element and choose “Save as component…”. Editing a component updates every page that uses it.', 'zadex'); ?></p>
  <table class="widefat striped zadex-components__list" style="margin-top:12px">
    <thead><tr>
      <th><?php esc_html_e('Name', 'zadex'); ?></th>
      <th><?php esc_html_e('Type', 'zadex'); ?></th>
      <th><?php esc_html_e('Used on', 'zadex'); ?></th>
      <th><?php esc_html_e('Modified', 'zadex'); ?></th>
      <th><?php esc_html_e('Actions', 'zadex'); ?></th>
    </tr></thead>
    <tbody>
    <?php if (!$posts) : ?>
      <tr><td colspan="5"><?php esc_html_e('No components yet.', 'zadex'); ?></td></tr>
    <?php endif; ?>
    <?php foreach ($posts as $post) :
        $id = (int) $post->ID;
        $usage = Usage::count($id);
        $edit = $this->editor->edit_url($id);
        $warning = $usage > 0
            /* translators: %d: number of pages */
            ? sprintf(_n('This component is used on %d page. Its instances will disappear from it. Delete it permanently?', 'This component is used on %d pages. Its instances will disappear from them. Delete it permanently?', $usage, 'zadex'), $usage)
            : __('Delete this component permanently?', 'zadex');
        ?>
      <tr data-component-id="<?php echo (int) $id; ?>">
        <td><strong><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($post->post_title !== '' ? $post->post_title : __('(no title)', 'zadex')); ?></a></strong></td>
        <td><?php echo esc_html(self::kind_label(ComponentPost::kind($id))); ?></td>
        <td class="zadex-components__usage" data-usage="<?php echo (int) $usage; ?>"><?php
            /* translators: %d: number of pages */
            echo esc_html(sprintf(_n('%d page', '%d pages', $usage, 'zadex'), $usage));
        ?></td>
        <td><?php echo esc_html((string) ($post->post_modified ?? $post->post_modified_gmt)); ?></td>
        <td>
          <a class="button button-small" href="<?php echo esc_url($edit); ?>"><?php esc_html_e('Edit with Zadex', 'zadex'); ?></a>
          <?php if (current_user_can('delete_post', $id)) : ?>
          <a class="button button-small button-link-delete" href="<?php echo esc_url($this->delete_url($id)); ?>" data-zadex-confirm="<?php echo esc_attr($warning); ?>"><?php esc_html_e('Delete', 'zadex'); ?></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
        <?php
    }

    /** admin-post.php: delete a component (nonce + delete_post), back to the list. */
    public function handle_delete(): void
    {
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        if ($id <= 0 || !current_user_can('delete_post', $id)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_DELETE . '_' . $id);
        $url = $this->delete($id);
        Notices::add(self::SLUG, __('Component deleted.', 'zadex'));
        wp_safe_redirect($url);
        exit;
    }

    /** Capability + nonce check, delete; returns the redirect URL. */
    public function delete(int $id): string
    {
        if ($id <= 0 || !ComponentPost::exists($id) || !current_user_can('delete_post', $id)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::ACTION_DELETE . '_' . $id);
        wp_delete_post($id, true);
        ComponentPost::reset_cache($id);
        return self::url();
    }
}
