<?php
declare(strict_types=1);

namespace CheemaForge\REST;

use CheemaForge\Rendering\StyleGenerator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class EditorController {
    public function register(): void {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void {
        register_rest_route('cheemaforge/v1', '/global-widgets', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'list_global_widgets'],
                'permission_callback' => static fn() => current_user_can('publish_pages'),
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'save_global_widget'],
                'permission_callback' => static fn() => current_user_can('publish_pages'),
            ],
        ]);

        register_rest_route('cheemaforge/v1', '/posts/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_post'],
                'permission_callback' => [$this, 'can_edit'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'save_post'],
                'permission_callback' => [$this, 'can_edit'],
            ],
        ]);

        register_rest_route('cheemaforge/v1', '/templates', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'list_templates'],
                'permission_callback' => static fn(): bool => current_user_can('publish_pages'),
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'create_template'],
                'permission_callback' => static fn(): bool => current_user_can('publish_pages'),
            ],
        ]);

        register_rest_route('cheemaforge/v1', '/form-submit', ['methods' => 'POST', 'callback' => [$this, 'submit_form'], 'permission_callback' => '__return_true']);

        register_rest_route('cheemaforge/v1', '/templates/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'delete_template'],
            'permission_callback' => static fn(WP_REST_Request $r): bool => current_user_can('delete_post', (int) $r->get_param('id')),
        ]);
    }

    public function can_edit(WP_REST_Request $request): bool {
        $id = (int) $request->get_param('id');
        return $id > 0 && current_user_can('edit_post', $id);
    }

    private function render_active_hf(string $type): ?array {
        $items = get_posts([
            'post_type'   => 'cheemaforge_hf',
            'post_status' => 'publish',
            'numberposts' => 50,
        ]);
        $p = null;
        foreach ($items as $item) {
            if (get_post_meta($item->ID, '_cf_hf_type', true) === $type && get_post_meta($item->ID, '_cf_hf_enabled', true) === '1') {
                $p = $item;
                break;
            }
        }
        if (!$p) {
            return null;
        }
        return [
            'id'      => $p->ID,
            'title'   => $p->post_title ?: ucfirst($type),
            'html'    => do_blocks($p->post_content),
            'editUrl' => admin_url('admin.php?cheemaforge_editor=1&post=' . $p->ID),
        ];
    }

    public function get_post(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $post = get_post((int) $request->get_param('id'));
        if (!$post) {
            return new WP_Error('not_found', 'Post not found.', ['status' => 404]);
        }

        $header = null;
        $footer = null;
        $hfCss  = '';

        if ($post->post_type !== 'cheemaforge_hf') {
            $header = $this->render_active_hf('header');
            $footer = $this->render_active_hf('footer');
            $hfCss  = StyleGenerator::flush_css();
        }

        return new WP_REST_Response([
            'id'      => $post->ID,
            'title'   => $post->post_title,
            'type'    => $post->post_type,
            'hfType'  => get_post_meta($post->ID, '_cf_hf_type', true) ?: 'page',
            'blocks'  => parse_blocks($post->post_content),
            'viewUrl' => get_permalink($post->ID) ?: home_url('/'),
            'hideTitle'    => get_post_meta($post->ID, '_cf_hide_title', true) === '1',
            'pageTemplate' => get_page_template_slug($post->ID) ?: '',
            'seoTitle'     => (string) get_post_meta($post->ID, '_cf_seo_title', true),
            'seoDesc'      => (string) get_post_meta($post->ID, '_cf_seo_desc', true),
            'seoCanonical' => (string) get_post_meta($post->ID, '_cf_seo_canonical', true),
            'seoNoindex'   => get_post_meta($post->ID, '_cf_seo_noindex', true) === '1',
            'header'  => $header,
            'footer'  => $footer,
            'hfCss'   => $hfCss,
            'externalBuilder' => get_post_meta($post->ID, '_elementor_edit_mode', true) === 'builder' ? 'Elementor' : (get_post_meta($post->ID, '_et_pb_use_builder', true) === 'on' ? 'Divi' : (get_post_meta($post->ID, '_fl_builder_enabled', true) ? 'Beaver Builder' : '')),
        ], 200);
    }

    public function save_post(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $id      = (int) $request->get_param('id');
        $content = (string) $request->get_param('content');
        $title   = sanitize_text_field((string) ($request->get_param('title') ?? ''));

        $update = [
            'ID'           => $id,
            'post_content' => wp_slash($content),
        ];
        if ($title !== '') {
            $update['post_title'] = $title;
        }

        $result = wp_update_post($update, true);
        if (is_wp_error($result)) {
            return $result;
        }

        if ($request->has_param('hideTitle')) { update_post_meta($id, '_cf_hide_title', $request->get_param('hideTitle') ? '1' : '0'); }
        if ($request->has_param('seoTitle')) { update_post_meta($id, '_cf_seo_title', sanitize_text_field((string) $request->get_param('seoTitle'))); }
        if ($request->has_param('seoDesc')) { update_post_meta($id, '_cf_seo_desc', sanitize_textarea_field((string) $request->get_param('seoDesc'))); }
        if ($request->has_param('seoCanonical')) { update_post_meta($id, '_cf_seo_canonical', esc_url_raw((string) $request->get_param('seoCanonical'))); }
        if ($request->has_param('seoNoindex')) { update_post_meta($id, '_cf_seo_noindex', $request->get_param('seoNoindex') ? '1' : '0'); }
        if ($request->has_param('pageTemplate')) {
            $tpl = sanitize_text_field((string) $request->get_param('pageTemplate'));
            if (in_array($tpl, ['', 'cheemaforge-full-width', 'cheemaforge-canvas'], true)) {
                update_post_meta($id, '_wp_page_template', $tpl ?: 'default');
            }
        }
        return new WP_REST_Response(['saved' => true, 'id' => $id], 200);
    }

    public function list_templates(): WP_REST_Response {
        $posts = get_posts([
            'post_type'   => 'cheemaforge_template',
            'post_status' => 'publish',
            'numberposts' => 50,
        ]);

        $data = array_map(static fn($p) => [
            'id'     => $p->ID,
            'title'  => $p->post_title ?: '(Untitled Template)',
            'blocks' => parse_blocks($p->post_content),
        ], $posts);

        return new WP_REST_Response($data, 200);
    }

    public function create_template(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $title   = sanitize_text_field((string) ($request->get_param('title') ?? 'Saved Template'));
        $content = (string) $request->get_param('content');

        $id = wp_insert_post([
            'post_type'    => 'cheemaforge_template',
            'post_status'  => 'publish',
            'post_title'   => $title ?: 'Saved Template',
            'post_content' => wp_slash($content),
        ], true);

        if (is_wp_error($id)) {
            return $id;
        }

        return new WP_REST_Response(['id' => $id, 'title' => $title, 'blocks' => parse_blocks($content)], 201);
    }

    public function delete_template(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $id   = (int) $request->get_param('id');
        $post = get_post($id);
        if (!$post || $post->post_type !== 'cheemaforge_template') {
            return new WP_Error('not_found', 'Template not found.', ['status' => 404]);
        }
        wp_delete_post($id, true);
        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }


public function submit_form(WP_REST_Request $request): WP_REST_Response {
        $fields = $request->get_param('fields');
        if (!is_array($fields) || empty($fields)) {
            return new WP_REST_Response(['ok' => false, 'message' => 'No form data received.'], 400);
        }
        $lines = [];
        foreach ($fields as $k => $v) {
            $lines[] = sanitize_text_field((string) $k) . ': ' . sanitize_textarea_field((string) $v);
        }
        $sent =         wp_insert_post([
            'post_type'    => 'cheemaforge_entry',
            'post_status'  => 'publish',
            'post_title'   => 'Form Entry - ' . current_time('M j, Y g:i a'),
            'post_content' => wp_slash(wp_json_encode($fields)),
        ]);
        $webhook = esc_url_raw((string) get_option('cheemaforge_form_webhook', ''));
        if ($webhook !== '') {
            wp_remote_post($webhook, [
                'timeout'  => 5,
                'blocking' => false,
                'headers'  => ['Content-Type' => 'application/json'],
                'body'     => wp_json_encode(['source' => 'cheemaforge', 'fields' => $fields]),
            ]);
        }
        wp_mail(get_option('admin_email'), 'New Form Submission — ' . get_bloginfo('name'), implode("\n", $lines));
        return new WP_REST_Response(['ok' => (bool) $sent], 200);
    }


public function get_revisions(WP_REST_Request $request): WP_REST_Response {
        $id   = absint($request['id']);
        $revs = wp_get_post_revisions($id, ['posts_per_page' => 15]);
        $out  = [];
        foreach ($revs as $rev) {
            $out[] = [
                'id'      => $rev->ID,
                'date'    => get_date_from_gmt($rev->post_date_gmt, 'M j, Y g:i a'),
                'author'  => get_the_author_meta('display_name', (int) $rev->post_author) ?: 'Editor',
                'content' => $rev->post_content,
            ];
        }
        return new WP_REST_Response(['revisions' => $out], 200);
    }


public function list_global_widgets(): WP_REST_Response {
        $posts = get_posts(['post_type' => 'cheemaforge_template', 'post_status' => 'publish', 'numberposts' => 50]);
        $out   = [];
        foreach ($posts as $p) {
            if (get_post_meta($p->ID, '_cf_global_widget', true) === '1') {
                $out[] = [
                    'id'      => $p->ID,
                    'title'   => $p->post_title,
                    'editUrl' => admin_url('admin.php?cheemaforge_editor=1&post=' . $p->ID),
                ];
            }
        }
        return new WP_REST_Response(['items' => $out], 200);
    }

    public function save_global_widget(WP_REST_Request $request): WP_REST_Response {
        $title   = sanitize_text_field((string) $request->get_param('title')) ?: 'Global Widget';
        $content = (string) $request->get_param('content');
        $new_id  = wp_insert_post([
            'post_title'   => $title,
            'post_content' => wp_slash($content),
            'post_type'    => 'cheemaforge_template',
            'post_status'  => 'publish',
        ]);
        if (is_wp_error($new_id)) {
            return new WP_REST_Response(['error' => $new_id->get_error_message()], 500);
        }
        update_post_meta($new_id, '_cf_global_widget', '1');
        return new WP_REST_Response([
            'id'      => $new_id,
            'title'   => $title,
            'editUrl' => admin_url('admin.php?cheemaforge_editor=1&post=' . $new_id),
        ], 200);
    }
}