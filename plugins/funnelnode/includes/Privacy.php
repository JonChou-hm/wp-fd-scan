<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Privacy
{
    private const PER_PAGE = 100;

    public function can_manage_funnels(): bool
    {
        return current_user_can(Plugin::capability());
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'register_routes']);
        add_action('admin_post_funnelnode_delete_submission', [$this, 'handle_admin_delete']);
        add_action('admin_post_funnelnode_bulk_delete_submissions', [$this, 'handle_admin_bulk_delete']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_eraser']);
    }

    public function register_routes(): void
    {
        register_rest_route(Api::NAMESPACE, '/submissions/(?P<id>\d+)/export', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'export_submission'],
                'permission_callback' => [$this, 'can_manage_funnels'],
            ],
        ]);

        register_rest_route(Api::NAMESPACE, '/submissions/(?P<id>\d+)', [
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'delete_submission'],
                'permission_callback' => [$this, 'can_manage_funnels'],
            ],
        ]);
    }

    public function export_submission(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id  = absint($request['id']);
        $row = $this->row($id);

        if (! $row) {
            return new WP_Error('funnelnode_not_found', __('Lead not found.', 'funnelnode'), ['status' => 404]);
        }

        $service   = Plugin::instance()->get(Submissions::class);
        $funnel_id = (int) $row['funnel_id'];

        $export = [
            'submission_id' => (int) $row['id'],
            'funnel'        => [
                'id'    => $funnel_id,
                'title' => wp_specialchars_decode((string) get_the_title($funnel_id), ENT_QUOTES),
            ],
            'completed'       => (bool) $row['completed'],
            'created_at'      => (string) $row['created_at'],
            'updated_at'      => (string) $row['updated_at'],
            'completion_time' => null !== $row['completion_time'] ? (int) $row['completion_time'] : null,
            'answers'         => $service ? $service->answer_rows($funnel_id, (string) $row['step_data']) : [],
            'sections'        => $service ? $service->lead_sections($funnel_id, (string) $row['step_data']) : [],
            'answers_raw'     => json_decode((string) $row['step_data'], true),
            'consent'         => [
                'given'   => (bool) $row['consent_given'],
                'text'    => (string) $row['consent_text'],
                'version' => (string) $row['consent_version'],
                'at'      => $row['consent_at'],
            ],
            'meta'            => array_map(
                'strval',
                array_diff_key($row, array_flip([
                    'id', 'funnel_id', 'session_id', 'current_step', 'last_seen_step', 'step_data',
                    'completed', 'completion_time', 'created_at', 'updated_at',
                    'consent_given', 'consent_text', 'consent_version', 'consent_at',
                ]))
            ),
        ];
        $export = (array) apply_filters('funnelnode_privacy_export', $export, $id);

        $json     = (string) wp_json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $filename = sanitize_file_name('submission-' . $id . '-export.json');

        add_filter('rest_pre_serve_request', static function () use ($json, $filename): bool {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $json;
            return true;
        });

        return new WP_REST_Response(null, 200);
    }

    public function delete_submission(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = absint($request['id']);

        if (! $this->row($id)) {
            return new WP_Error('funnelnode_not_found', __('Lead not found.', 'funnelnode'), ['status' => 404]);
        }

        $service = Plugin::instance()->get(Submissions::class);
        $deleted = $service ? $service->delete_submission($id) : false;

        return new WP_REST_Response(['deleted' => $deleted, 'id' => $id], 200);
    }

    public function handle_admin_delete(): void
    {
        if (! current_user_can(Plugin::capability())) {
            wp_die(esc_html__('You are not allowed to do that.', 'funnelnode'));
        }

        check_admin_referer('funnelnode_delete_submission');
        $id = isset($_POST['submission_id']) ? absint(wp_unslash($_POST['submission_id'])) : 0;

        $service = Plugin::instance()->get(Submissions::class);
        if ($service && $id) {
            $service->delete_submission($id);
        }

        wp_safe_redirect(add_query_arg(
            ['page' => Admin::PAGE_DASHBOARD, 'deleted' => 1],
            admin_url('admin.php')
        ));
        exit;
    }

    public function handle_admin_bulk_delete(): void
    {
        if (! current_user_can(Plugin::capability())) {
            wp_die(esc_html__('You are not allowed to do that.', 'funnelnode'));
        }

        check_admin_referer('funnelnode_bulk_delete_submissions');

        $ids     = array_map('absint', (array) ($_POST['submission_ids'] ?? []));
        $service = Plugin::instance()->get(Submissions::class);
        $deleted = 0;

        foreach ($ids as $id) {
            if ($id && $service && $service->delete_submission($id)) {
                $deleted++;
            }
        }

        wp_safe_redirect(add_query_arg(
            ['page' => Admin::PAGE_DASHBOARD, 'deleted' => $deleted],
            admin_url('admin.php')
        ));
        exit;
    }

    public function register_exporter(array $exporters): array
    {
        $exporters['funnelnode'] = [
            'exporter_friendly_name' => __('FunnelNode leads', 'funnelnode'),
            'callback'               => [$this, 'export_by_email'],
        ];

        return $exporters;
    }

    public function register_eraser(array $erasers): array
    {
        $erasers['funnelnode'] = [
            'eraser_friendly_name' => __('FunnelNode leads', 'funnelnode'),
            'callback'             => [$this, 'erase_by_email'],
        ];

        return $erasers;
    }

    public function export_by_email(string $email, int $page = 1): array
    {
        $service = Plugin::instance()->get(Submissions::class);
        $data    = [];

        $page = max(1, $page);
        $rows = $this->rows_by_email($email, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        foreach ($rows as $row) {
            $items = [
                ['name' => __('Funnel', 'funnelnode'), 'value' => wp_specialchars_decode((string) get_the_title((int) $row['funnel_id']), ENT_QUOTES)],
                ['name' => __('Date', 'funnelnode'), 'value' => (string) $row['created_at']],
                ['name' => __('Status', 'funnelnode'), 'value' => Submissions::lead_status($row)['label']],
            ];
            $answers = $service ? $service->answer_rows((int) $row['funnel_id'], (string) $row['step_data']) : [];
            foreach ($answers as $answer) {
                $items[] = ['name' => $answer['label'], 'value' => $answer['value']];
            }

            $data[] = [
                'group_id'    => 'funnelnode_submissions',
                'group_label' => __('FunnelNode leads', 'funnelnode'),
                'item_id'     => 'funnelnode-submission-' . (int) $row['id'],
                'data'        => $items,
            ];
        }

        return ['data' => $data, 'done' => count($rows) < self::PER_PAGE];
    }

    public function erase_by_email(string $email, int $page = 1): array
    {
        $service = Plugin::instance()->get(Submissions::class);
        $removed = false;

        $rows = $this->rows_by_email($email, self::PER_PAGE, 0);

        foreach ($rows as $row) {
            if ($service && $service->delete_submission((int) $row['id'])) {
                $removed = true;
            }
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => [],
            'done'           => count($rows) < self::PER_PAGE,
        ];
    }

    private function row(int $id): ?array
    {
        global $wpdb;
        $table = Migrations::table(Migrations::TABLE_SUBMISSIONS);

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), // phpcs:ignore
            ARRAY_A
        );

        return $row ?: null;
    }

    private function rows_by_email(string $email, int $limit, int $offset = 0): array
    {
        $email = sanitize_email($email);
        if ('' === $email) {
            return [];
        }

        global $wpdb;
        $table = Migrations::table(Migrations::TABLE_SUBMISSIONS);

        $like = '%' . $wpdb->esc_like('"' . $email . '"') . '%';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE step_data LIKE %s ORDER BY id LIMIT %d OFFSET %d", // phpcs:ignore
                $like,
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }
}
