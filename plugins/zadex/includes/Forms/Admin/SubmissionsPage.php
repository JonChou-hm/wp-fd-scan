<?php
namespace Zadex\Forms\Admin;

defined('ABSPATH') || exit;

use Zadex\Admin\Notices;
use Zadex\Forms\Submissions;

/**
 * Admin screen "Zadex > Submissions": list (WP_List_Table) with form / status filters, search, row and bulk
 * actions (view, mark read / unread, delete), CSV export honouring the filters, and a view screen per entry
 * (uploads as links). The menu item carries the unread count bubble.
 *
 * Every value shown here was typed by a visitor: it is escaped on output (esc_html / esc_url / esc_attr).
 */
final class SubmissionsPage
{
    public const SLUG = 'zadex-submissions';
    public const CAP = 'manage_options';
    public const EXPORT_ACTION = 'zadex_export_submissions';
    public const NONCE_ROW = 'zadex_submission_row';

    private ?Submissions $repo;
    private ?int $unread = null;

    public function __construct(?Submissions $repo = null)
    {
        $this->repo = $repo;
    }

    private function repo(): Submissions
    {
        if ($this->repo === null) {
            $this->repo = new Submissions();
        }
        return $this->repo;
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu'], 20);
        add_filter('zadex/admin/menu_title', [$this, 'menu_title']);
        add_action('admin_post_' . self::EXPORT_ACTION, [$this, 'export']);
    }

    /** Unread entries, counted once per request (top-level menu title + submenu title). */
    private function unread(): int
    {
        if ($this->unread === null) {
            $this->unread = $this->repo()->count_unread();
        }
        return $this->unread;
    }

    /** The count bubble WordPress core uses in menu titles (escaped; empty for 0). */
    public static function bubble(int $count): string
    {
        return $count > 0 ? ' <span class="awaiting-mod count-' . esc_attr((string) $count) . '"><span class="pending-count">' . esc_html(number_format_i18n($count)) . '</span></span>' : '';
    }

    /** `zadex/admin/menu_title`: the top-level "Zadex" menu title carries the unread bubble too. */
    public function menu_title(string $title): string
    {
        return str_contains($title, 'awaiting-mod') ? $title : $title . self::bubble($this->unread());
    }

    public function menu(): void
    {
        $hook = add_submenu_page('zadex', __('Submissions', 'zadex'), esc_html__('Submissions', 'zadex') . self::bubble($this->unread()), self::CAP, self::SLUG, [$this, 'render']);
        if (is_string($hook) && $hook !== '') {
            add_action('load-' . $hook, [$this, 'handle']);
        }
    }

    public static function url(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => self::SLUG], $args), admin_url('admin.php'));
    }

    /** Current list filters from the query string (sanitized). */
    public static function filters(array $query): array
    {
        $form = isset($query['form_id']) && is_string($query['form_id']) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower($query['form_id'])) : '';
        $status = isset($query['status']) && in_array($query['status'], Submissions::STATUSES, true) ? (string) $query['status'] : '';
        $search = isset($query['s']) && is_string($query['s']) ? sanitize_text_field($query['s']) : '';
        return array_filter(['form_id' => $form, 'status' => $status, 'search' => $search]);
    }

    /**
     * List filters of the current request (`form_id`, `status`, `s`), each sanitized. They only narrow what the
     * list / the CSV export shows to a user who already has the capability; they never change anything.
     */
    public static function request_filters(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters (see above).
        return self::filters([
            'form_id' => isset($_GET['form_id']) ? sanitize_key(wp_unslash($_GET['form_id'])) : '',
            'status'  => isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '',
            's'       => isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '',
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * load-{page}: row actions (GET `action` + `id`, per-row nonce) and bulk actions (POST `action`/`action2` +
     * `ids[]`, the list-table nonce). Capability first, then the nonce, then the change; redirect back (PRG).
     */
    public function handle(): void
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        if ($action === '' || $action === '-1') {
            $action = isset($_REQUEST['action2']) ? sanitize_key(wp_unslash($_REQUEST['action2'])) : '';
        }
        if (!in_array($action, ['delete', 'read', 'unread'], true)) {
            return; // Plain list view (filters, search, paging): nothing to process.
        }
        $id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        if ($id > 0) {
            check_admin_referer(self::NONCE_ROW . '_' . $id);
            $ids = [$id];
        } elseif (isset($_POST['ids']) && is_array($_POST['ids'])) {
            check_admin_referer('bulk-submissions');
            $ids = array_values(array_filter(array_map('absint', wp_unslash($_POST['ids']))));
        } else {
            return;
        }
        $this->apply($action, $ids);
        Notices::add(self::SLUG, __('Done.', 'zadex'));
        wp_safe_redirect(self::url(self::request_filters()));
        exit;
    }

    /** @param int[] $ids */
    private function apply(string $action, array $ids): void
    {
        if ($action === 'delete') {
            $this->repo()->delete($ids);
        } else {
            $this->repo()->mark($ids, $action === 'read' ? 'read' : 'new');
        }
    }

    /**
     * Applies a row (`action` + `id`, GET with nonce) or bulk (`action`/`action2` + `ids[]`, POST with the
     * list-table nonce) action. Returns the performed action name, or null when there was nothing to do.
     */
    public function process(array $input): ?string
    {
        $action = (string) ($input['action'] ?? '');
        if ($action === '' || $action === '-1') {
            $action = (string) ($input['action2'] ?? '');
        }
        if (!in_array($action, ['delete', 'read', 'unread'], true)) {
            return null;
        }
        if (!empty($input['id'])) {
            check_admin_referer(self::NONCE_ROW . '_' . absint($input['id']));
            $ids = [absint($input['id'])];
        } elseif (!empty($input['ids']) && is_array($input['ids'])) {
            check_admin_referer('bulk-submissions');
            $ids = array_map('absint', $input['ids']);
        } else {
            return null;
        }
        $this->apply($action, $ids);
        return $action;
    }

    /** admin-post.php?action=zadex_export_submissions: streams the CSV. */
    public function export(): void
    {
        if (!current_user_can(self::CAP)) {
            wp_die(esc_html__('Not allowed.', 'zadex'), 403);
        }
        check_admin_referer(self::EXPORT_ACTION);
        $csv = $this->repo()->csv(self::request_filters());
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="zadex-submissions-' . gmdate('Y-m-d') . '.csv"');
        // The body is a text/csv download, not HTML: it is written to the output stream (no echo, so no HTML escaping
        // that would corrupt the cells). Cells are quoted and formula-neutralised by Submissions::csv_cell().
        $out = fopen('php://output', 'wb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- PHP output stream, not a file; WP_Filesystem cannot stream a download.
        if ($out !== false) {
            fwrite($out, $csv); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- see above.
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
        }
        exit;
    }

    public function export_url(array $filters): string
    {
        return wp_nonce_url(add_query_arg(array_merge(['action' => self::EXPORT_ACTION], $filters), admin_url('admin-post.php')), self::EXPORT_ACTION);
    }

    public function render(): void
    {
        if (!current_user_can(self::CAP)) {
            return;
        }
        // Screen routing: ?view=<id> opens one entry (the capability is checked above; nothing else changes).
        $view = isset($_GET['view']) ? absint(wp_unslash($_GET['view'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($view > 0) {
            $this->render_view($view);
            return;
        }
        if (!class_exists('WP_List_Table')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
        }
        $filters = self::request_filters();
        $table = new SubmissionsTable($this->repo(), $filters);
        $table->prepare_items();
        $forms = $this->repo()->forms();
        ?>
<div class="wrap zadex-submissions">
  <h1 class="wp-heading-inline"><?php esc_html_e('Submissions', 'zadex'); ?></h1>
  <a class="page-title-action" data-testid="export-csv" href="<?php echo esc_url($this->export_url($filters)); ?>"><?php esc_html_e('Export CSV', 'zadex'); ?></a>
  <hr class="wp-header-end">
  <?php Notices::render(self::SLUG); ?>
  <form method="get">
    <input type="hidden" name="page" value="<?php echo esc_attr(self::SLUG); ?>">
    <div class="alignleft actions" style="margin:0 0 8px">
      <label class="screen-reader-text" for="zx-sub-form"><?php esc_html_e('Form', 'zadex'); ?></label>
      <select id="zx-sub-form" name="form_id">
        <option value=""><?php esc_html_e('All forms', 'zadex'); ?></option>
        <?php foreach ($forms as $id => $name) : ?>
          <option value="<?php echo esc_attr($id); ?>" <?php selected(($filters['form_id'] ?? '') === $id); ?>><?php echo esc_html($name !== '' ? $name : $id); ?></option>
        <?php endforeach; ?>
      </select>
      <label class="screen-reader-text" for="zx-sub-status"><?php esc_html_e('Status', 'zadex'); ?></label>
      <select id="zx-sub-status" name="status">
        <option value=""><?php esc_html_e('All statuses', 'zadex'); ?></option>
        <option value="new" <?php selected(($filters['status'] ?? '') === 'new'); ?>><?php esc_html_e('Unread', 'zadex'); ?></option>
        <option value="read" <?php selected(($filters['status'] ?? '') === 'read'); ?>><?php esc_html_e('Read', 'zadex'); ?></option>
      </select>
      <?php submit_button(__('Filter', 'zadex'), '', 'filter_action', false); ?>
    </div>
    <?php $table->search_box(__('Search submissions', 'zadex'), 'zx-submission'); ?>
  </form>
  <form method="post">
    <?php $table->display(); ?>
  </form>
</div>
        <?php
    }

    private function render_view(int $id): void
    {
        $row = $this->repo()->get($id);
        if (!$row) {
            echo '<div class="wrap"><h1>' . esc_html__('Submission', 'zadex') . '</h1><p>' . esc_html__('Submission not found.', 'zadex') . '</p></div>';
            return;
        }
        if ($row['status'] === 'new') {
            $this->repo()->mark_read([$id]);
        }
        echo wp_kses(self::view_html($row, $this->row_nonce_url($id, 'delete')), \Zadex\Frontend\Kses::allowed_html());
    }

    public function row_nonce_url(int $id, string $action): string
    {
        return wp_nonce_url(self::url(['action' => $action, 'id' => $id]), self::NONCE_ROW . '_' . $id);
    }

    /** Detail screen markup (pure: used by render_view and tests). Every value is escaped. */
    public static function view_html(array $row, string $delete_url): string
    {
        /* translators: %d: submission id. */
        $h = '<div class="wrap zadex-submission" data-testid="submission-view"><h1>' . esc_html(sprintf(__('Submission #%d', 'zadex'), $row['id'])) . '</h1>';
        $h .= '<p><a href="' . esc_url(self::url()) . '">&larr; ' . esc_html__('All submissions', 'zadex') . '</a></p>';
        $h .= '<table class="widefat striped" style="max-width:900px"><tbody>';
        foreach ($row['data'] as $fid => $field) {
            $label = is_array($field) && isset($field['label']) && $field['label'] !== '' ? (string) $field['label'] : (string) $fid;
            $value = is_array($field) ? ($field['value'] ?? '') : $field;
            $type = is_array($field) ? (string) ($field['type'] ?? '') : '';
            if ($type === 'upload' && is_array($value)) {
                $cell = implode('<br>', array_map(static fn($u): string => '<a href="' . esc_url((string) $u) . '" target="_blank" rel="noopener noreferrer">' . esc_html(basename((string) wp_parse_url((string) $u, PHP_URL_PATH))) . '</a>', $value));
            } else {
                $text = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
                $cell = nl2br(esc_html($text), false);
            }
            $h .= '<tr><th scope="row" style="width:220px">' . esc_html($label) . '</th><td>' . ($cell !== '' ? $cell : '&mdash;') . '</td></tr>';
        }
        $h .= '</tbody></table><h2>' . esc_html__('Details', 'zadex') . '</h2><table class="widefat striped" style="max-width:900px"><tbody>';
        $meta = $row['meta'];
        $details = [
            __('Form', 'zadex')       => esc_html($row['form_name'] !== '' ? $row['form_name'] : $row['form_id']),
            __('Date', 'zadex')       => esc_html($row['created_at'] . ' UTC'),
            __('Page', 'zadex')       => !empty($meta['page']) ? '<a href="' . esc_url((string) $meta['page']) . '">' . esc_html((string) $meta['page']) . '</a>' : esc_html('#' . $row['post_id']),
            __('IP', 'zadex')         => esc_html((string) ($meta['ip'] ?? '')),
            __('User agent', 'zadex') => esc_html((string) ($meta['user_agent'] ?? '')),
            __('Referrer', 'zadex')   => esc_html((string) ($meta['referrer'] ?? '')),
            __('User ID', 'zadex')    => esc_html((string) ($meta['user_id'] ?? 0)),
        ];
        // Delivery status of integrations that track it (webhook retry queue: delivered / retrying / failed).
        foreach (is_array($meta['integrations'] ?? null) ? $meta['integrations'] : [] as $name => $status) {
            if (is_array($status)) {
                /* translators: %d: number of delivery attempts. */
                $text = (string) ($status['status'] ?? '') . (isset($status['attempts']) ? ' (' . sprintf(__('%d attempts', 'zadex'), (int) $status['attempts']) . ')' : '') . (!empty($status['error']) ? ' — ' . (string) $status['error'] : '');
                $details[ucfirst((string) $name)] = esc_html($text);
            }
        }
        foreach ($details as $label => $cell) {
            $h .= '<tr><th scope="row" style="width:220px">' . esc_html($label) . '</th><td>' . $cell . '</td></tr>';
        }
        $h .= '</tbody></table>';
        $h .= '<p><a class="button button-link-delete" href="' . esc_url($delete_url) . '">' . esc_html__('Delete', 'zadex') . '</a></p></div>';
        return $h;
    }
}
