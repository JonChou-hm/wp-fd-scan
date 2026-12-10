<?php

class LSD_PTypes_Report extends LSD_PTypes
{
    public $PT = LSD_Base::PTYPE_REPORT;

    public function init()
    {
        // Post Type
        add_action('init', [$this, 'register_post_type']);

        // List Columns & Actions
        add_filter('manage_' . $this->PT . '_posts_columns', [$this, 'columns']);
        add_action('manage_' . $this->PT . '_posts_custom_column', [$this, 'column'], 10, 2);
        add_filter('post_row_actions', [$this, 'actions'], 10, 2);
        add_action('admin_post_lsd_resolve_report', [$this, 'resolve_report']);

        // Report Panel & Filters
        add_action('add_meta_boxes_' . $this->PT, [$this, 'register_metaboxes']);
        add_action('restrict_manage_posts', [$this, 'filters']);
        add_action('pre_get_posts', [$this, 'query']);
    }

    public function register_post_type(): void
    {
        register_post_type($this->PT, [
            'labels' => ['name' => __('Content Reports', 'listdom'), 'singular_name' => __('Content Report', 'listdom')],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_rest' => false,
            'supports' => ['title', 'editor'],
            'capabilities' => [
                'create_posts' => 'do_not_allow',
                'edit_post' => 'manage_options', 'read_post' => 'manage_options', 'delete_post' => 'manage_options',
                'edit_posts' => 'manage_options', 'edit_others_posts' => 'manage_options',
                'publish_posts' => 'manage_options', 'read_private_posts' => 'manage_options',
                'delete_posts' => 'manage_options', 'delete_private_posts' => 'manage_options',
                'delete_published_posts' => 'manage_options', 'delete_others_posts' => 'manage_options',
            ],
            // manage_options is a primitive capability and must not become a post meta capability.
            'map_meta_cap' => false,
        ]);
    }

    public function columns(array $columns): array
    {
        $columns['lsd_target'] = __('Reported content', 'listdom');
        $columns['lsd_status'] = __('Status', 'listdom');
        $columns['lsd_report_source'] = __('Source', 'listdom');
        $columns['lsd_report_email'] = __('Reporter', 'listdom');
        return $columns;
    }

    public function column(string $column, int $post_id): void
    {
        if (in_array($column, ['lsd_report_source', 'lsd_report_email'], true))
        {
            echo esc_html($column === 'lsd_report_source' ? $this->source($post_id) : get_post_meta($post_id, '_lsd_report_email', true));
            return;
        }

        if ($column === 'lsd_status')
        {
            echo esc_html(get_post_meta($post_id, '_lsd_report_resolved', true) ? __('Resolved', 'listdom') : __('Open', 'listdom'));
            return;
        }
        if ($column !== 'lsd_target') return;

        // Link to the reported content through its existing admin route.
        $kind = (string) get_post_meta($post_id, '_lsd_report_kind', true);
        $target_id = (int) get_post_meta($post_id, '_lsd_report_target', true);
        $url = '';
        switch ($kind)
        {
            case 'listing':
                $url = (string) get_edit_post_link($target_id);
                break;
            case 'comment':
                $url = (string) get_comment_link($target_id);
                break;
            case 'user':
                $url = (string) get_edit_user_link($target_id);
                break;
            case 'review':
                $url = (string) get_edit_post_link($target_id);
                if ($url === '') $url = (string) get_edit_post_link((int) get_post_meta($post_id, '_lsd_report_listing', true));
                break;
        }
        $label = ucfirst($kind) . ' #' . $target_id;
        $name = (string) get_post_meta($post_id, '_lsd_report_target_name', true);
        if ($name === '') $name = self::target_name($kind, $target_id, (int) get_post_meta($post_id, '_lsd_report_listing', true));
        if ($name !== '') $label .= ' - ' . $name;
        echo $url ? '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>' : esc_html($label);
    }

    public static function target_name(string $kind, int $id, int $listing_id = 0): string
    {
        if (!$id) return '';
        switch ($kind)
        {
            case 'listing':
                $name = get_the_title($id);
                break;
            case 'user':
                $user = get_userdata($id);
                $name = $user ? ($user->display_name ?: $user->user_login) : '';
                break;
            case 'comment':
                $comment = get_comment($id);
                $name = $comment ? wp_trim_words(wp_strip_all_tags($comment->comment_content), 12, '...') : '';
                break;
            case 'review':
                // Read the canonical record without requiring an active review add-on.
                $review = get_post($id);
                $name = $review && $review->post_type === 'listdom-review' ? $review->post_title : '';
                if ($name === '' && $listing_id) $name = get_the_title($listing_id);
                break;
            default:
                return '';
        }
        return sanitize_text_field(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function actions(array $actions, WP_Post $post): array
    {
        if ($post->post_type !== $this->PT || get_post_meta($post->ID, '_lsd_report_resolved', true)) return $actions;
        $url = wp_nonce_url(admin_url('admin-post.php?action=lsd_resolve_report&report_id=' . $post->ID), 'lsd_resolve_report_' . $post->ID);
        $actions['lsd_resolve_report'] = '<a href="' . esc_url($url) . '">' . esc_html__('Mark resolved', 'listdom') . '</a>';
        return $actions;
    }

    public function resolve_report(): void
    {
        // Only administrators with the report-specific nonce can resolve a report.
        $id = isset($_GET['report_id']) ? absint($_GET['report_id']) : 0;
        if (!current_user_can('manage_options') || get_post_type($id) !== $this->PT) wp_die(esc_html__('You cannot manage this report.', 'listdom'));
        check_admin_referer('lsd_resolve_report_' . $id);

        // Preserve the existing resolution state and return route.
        update_post_meta($id, '_lsd_report_resolved', current_time('mysql', true));
        wp_safe_redirect(admin_url('edit.php?post_type=' . $this->PT));
        exit;
    }

    public function source(int $id): string
    {
        $source = get_post_meta($id, '_lsd_report_source', true);
        $labels = ['website' => __('Website', 'listdom'), 'api' => __('API', 'listdom'), 'mobile' => __('Mobile App', 'listdom')];
        return $labels[$source] ?? __('Content report', 'listdom');
    }

    public function register_metaboxes(): void
    {
        add_meta_box('lsd_report', esc_html__('Report', 'listdom'), [$this, 'metabox'], $this->PT, 'normal', 'high');
    }

    public function metabox(WP_Post $post): void
    {
        if (!current_user_can('manage_options')) return;
        $this->include_html_file('menus/submissions/report.php', ['parameters' => ['report' => $post]]);
    }

    public function filters(string $post_type): void
    {
        if ($post_type !== $this->PT || !current_user_can('manage_options')) return;
        $this->include_html_file('menus/submissions/filters.php');
    }

    public function query(WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query() || $query->get('post_type') !== $this->PT || !current_user_can('manage_options')) return;

        // Add the selected report filters without replacing other query constraints.
        $meta = $query->get('meta_query') ?: [];
        $status = isset($_GET['lsd_report_status']) ? sanitize_key(wp_unslash($_GET['lsd_report_status'])) : '';
        if (in_array($status, ['open', 'resolved'], true)) $meta[] = ['key' => '_lsd_report_resolved', 'compare' => $status === 'open' ? 'NOT EXISTS' : 'EXISTS'];
        $source = isset($_GET['lsd_report_source']) ? sanitize_key(wp_unslash($_GET['lsd_report_source'])) : '';
        if (in_array($source, ['website', 'api', 'mobile'], true)) $meta[] = ['key' => '_lsd_report_source', 'value' => $source];
        if ($meta) $query->set('meta_query', $meta);
    }
}
