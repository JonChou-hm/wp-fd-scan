<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

final class Form_Display_Rules
{
    public const OPTION_KEY = 'maildroppa_form_display_rules';

    private const PAGE_SIZE = 30;

    private Hosted_Signup_Forms $forms;

    public function __construct(Hosted_Signup_Forms $forms)
    {
        $this->forms = $forms;
    }

    public function register(callable $permission): void
    {
        add_action('rest_api_init', function () use ($permission): void {
            register_rest_route('maildroppa/v1', '/form-display-rules/(?P<form_id>[a-zA-Z0-9_-]+)', [
                ['methods' => 'GET', 'callback' => [$this, 'get'], 'permission_callback' => $permission],
                ['methods' => 'PUT', 'callback' => [$this, 'save'], 'permission_callback' => $permission],
            ]);
            register_rest_route('maildroppa/v1', '/form-display-pages', [
                'methods' => 'GET', 'callback' => [$this, 'pages'], 'permission_callback' => $permission,
            ]);
        });
    }

    /** @return array{scope:string,postIds:int[]} */
    private static function for_form(string $formId): array
    {
        $rules = get_option(self::OPTION_KEY, []);
        return $rules[$formId] ?? ['scope' => 'ALL', 'postIds' => []];
    }

    public static function shows_here(string $formId): bool
    {
        $rule = self::for_form($formId);
        $selected = (is_singular(['post', 'page']) || is_home()) && in_array(get_queried_object_id(), $rule['postIds'], true);
        return match ($rule['scope']) {
            'ALL' => true,
            'ONLY' => $selected,
            'EXCEPT' => ! $selected,
            default => throw new \UnexpectedValueException('Unknown signup form display scope.'),
        };
    }

    public function get(WP_REST_Request $request): WP_REST_Response
    {
        $rule = self::for_form((string) $request->get_url_params()['form_id']);
        $pages = [];
        foreach ($rule['postIds'] as $postId) {
            $post = get_post($postId);
            $pages[] = ['id' => $postId, 'title' => $post === null ? __('Deleted page or post', 'maildroppa') : $post->post_title];
        }
        return new WP_REST_Response($rule + ['pages' => $pages]);
    }

    public function save(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $request->get_json_params();
        if (! is_array($body) || count($body) !== 2 || ! isset($body['scope'], $body['postIds'])
            || ! in_array($body['scope'], ['ALL', 'ONLY', 'EXCEPT'], true)
            || ! is_array($body['postIds']) || ! \array_is_list($body['postIds'])
            || ($body['scope'] === 'ALL' && $body['postIds'] !== [])
            || ($body['scope'] !== 'ALL' && $body['postIds'] === [])) {
            return new WP_Error('maildroppa_display_rule_invalid', __('Choose where this form should appear.', 'maildroppa'), ['status' => 400]);
        }
        $formId = (string) $request->get_url_params()['form_id'];
        try {
            $this->forms->form_ids_for_placement([$formId], Hosted_Signup_Form_Placement::GLOBAL_WEBSITE);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_display_form_invalid', Translations::text('globalSignupFormPlacementInvalid'), ['status' => 422]);
        }
        $existing = self::for_form($formId);
        foreach ($body['postIds'] as $postId) {
            $post = is_int($postId) ? get_post($postId) : null;
            if (! is_int($postId) || $postId < 1 || (! in_array($postId, $existing['postIds'], true)
                && ($post === null || ! in_array($post->post_type, ['page', 'post'], true) || $post->post_status !== 'publish'))) {
                return new WP_Error('maildroppa_display_page_invalid', __('Choose published pages or posts.', 'maildroppa'), ['status' => 400]);
            }
        }
        $rules = get_option(self::OPTION_KEY, []);
        $rules[$formId] = ['scope' => $body['scope'], 'postIds' => array_values(array_unique($body['postIds']))];
        update_option(self::OPTION_KEY, $rules, false);
        return $this->get($request);
    }

    public function pages(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $search = $request->get_param('search');
        if ($search !== null && ! is_string($search)) {
            return new WP_Error('maildroppa_display_search_invalid', __('Invalid request.', 'maildroppa'), ['status' => 400]);
        }
        $posts = get_posts([
            'post_type' => ['page', 'post'], 'post_status' => 'publish',
            'numberposts' => self::PAGE_SIZE, 's' => sanitize_text_field($search ?? ''),
            'orderby' => 'title', 'order' => 'ASC',
        ]);
        return new WP_REST_Response(array_map(static fn (\WP_Post $post): array => [
            'id' => $post->ID, 'title' => $post->post_title,
        ], $posts));
    }
}
