<?php
defined('ABSPATH') || exit;

/**
 * REST routes (namespace fajaedeai-geo/v1). Entities of a post need edit rights on that post; site-wide
 * entities (post_id 0) end up in the schema of every page, so changing them needs manage_options.
 */
class FajaedeAI_Geo_REST {
    const NS = 'fajaedeai-geo/v1';

    public static function register(): void {
        $post_id_arg = ['post_id' => ['type' => 'integer', 'default' => 0, 'minimum' => 0, 'sanitize_callback' => 'absint']];

        register_rest_route(self::NS, '/entities', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [__CLASS__, 'list_entities'],
             'permission_callback' => [__CLASS__, 'can_read_post_entities'], 'args' => $post_id_arg],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [__CLASS__, 'create_entity'],
             'permission_callback' => [__CLASS__, 'can_change_post_entities'], 'args' => $post_id_arg],
        ]);
        register_rest_route(self::NS, '/entities/(?P<id>\d+)', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [__CLASS__, 'get_entity'],
             'permission_callback' => [__CLASS__, 'can_read_entity']],
            ['methods' => WP_REST_Server::EDITABLE, 'callback' => [__CLASS__, 'update_entity'],
             'permission_callback' => [__CLASS__, 'can_change_entity']],
            ['methods' => WP_REST_Server::DELETABLE, 'callback' => [__CLASS__, 'delete_entity'],
             'permission_callback' => [__CLASS__, 'can_change_entity']],
        ]);
        register_rest_route(self::NS, '/generate-llm-ready', [
            'methods' => WP_REST_Server::CREATABLE, 'callback' => [__CLASS__, 'llm_ready'],
            'permission_callback' => [__CLASS__, 'can_edit_requested_post'],
            'args' => ['post_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint']],
        ]);
        register_rest_route(self::NS, '/geo-audit/(?P<post_id>\d+)', [
            'methods' => WP_REST_Server::READABLE, 'callback' => [__CLASS__, 'geo_audit'],
            'permission_callback' => [__CLASS__, 'can_edit_requested_post'],
        ]);
    }

    // ---------------------------------------------------------------- permissions

    private static function post_id(WP_REST_Request $request): int {
        return absint($request->get_param('post_id'));
    }

    /** Post entities: edit rights on that post. Site-wide ones are readable for every editor. */
    public static function can_read_post_entities(WP_REST_Request $request): bool {
        $post_id = self::post_id($request);
        return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('edit_posts');
    }

    /** Creating: edit rights on the post, or manage_options for a site-wide entity. */
    public static function can_change_post_entities(WP_REST_Request $request): bool {
        $post_id = self::post_id($request);
        return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('manage_options');
    }

    private static function entity_post_id(WP_REST_Request $request): ?int {
        $entity = FajaedeAI_Geo_Entity_Storage::get_entity(absint($request['id']));
        return $entity ? (int) ($entity['post_id'] ?? 0) : null;
    }

    public static function can_read_entity(WP_REST_Request $request): bool {
        $post_id = self::entity_post_id($request);
        return $post_id ? current_user_can('edit_post', $post_id) : current_user_can('edit_posts');
    }

    public static function can_change_entity(WP_REST_Request $request): bool {
        $post_id = self::entity_post_id($request);
        if ($post_id === null) {
            return current_user_can('edit_posts');          // the callback answers 404
        }
        return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('manage_options');
    }

    public static function can_edit_requested_post(WP_REST_Request $request): bool {
        $post_id = self::post_id($request);
        return $post_id > 0 && current_user_can('edit_post', $post_id);
    }

    // ---------------------------------------------------------------- callbacks

    private static function not_found(): WP_Error {
        return new WP_Error('fajaedeai_geo_not_found', __('Entity not found.', 'fajaedeai-geo'), ['status' => 404]);
    }

    public static function list_entities(WP_REST_Request $request) {
        return rest_ensure_response(FajaedeAI_Geo_Entity_Storage::get_entities(self::post_id($request)));
    }

    public static function create_entity(WP_REST_Request $request) {
        $data = FajaedeAI_Geo_Entity_Storage::sanitize((array) $request->get_json_params());
        if ($data['name'] === '') {
            return new WP_Error('fajaedeai_geo_name_required', __('Enter a name for the entity.', 'fajaedeai-geo'), ['status' => 400]);
        }
        $id = FajaedeAI_Geo_Entity_Storage::create_entity($data, self::post_id($request));
        return rest_ensure_response(['success' => true, 'id' => $id]);
    }

    public static function get_entity(WP_REST_Request $request) {
        $entity = FajaedeAI_Geo_Entity_Storage::get_entity(absint($request['id']));
        return $entity ? rest_ensure_response($entity) : self::not_found();
    }

    public static function update_entity(WP_REST_Request $request) {
        $data = FajaedeAI_Geo_Entity_Storage::sanitize((array) $request->get_json_params(), true);
        if (!FajaedeAI_Geo_Entity_Storage::update_entity(absint($request['id']), $data)) {
            return self::not_found();
        }
        return rest_ensure_response(['success' => true]);
    }

    public static function delete_entity(WP_REST_Request $request) {
        return FajaedeAI_Geo_Entity_Storage::delete_entity(absint($request['id']))
            ? rest_ensure_response(['success' => true]) : self::not_found();
    }

    public static function llm_ready(WP_REST_Request $request) {
        $payload = FajaedeAI_Geo_LLM_Payload::generate_for_post(self::post_id($request));
        return $payload ? rest_ensure_response($payload)
            : new WP_Error('fajaedeai_geo_no_post', __('Post not found.', 'fajaedeai-geo'), ['status' => 404]);
    }

    public static function geo_audit(WP_REST_Request $request) {
        return rest_ensure_response(FajaedeAI_Geo_Audit::run_for_post(self::post_id($request)));
    }
}

add_action('rest_api_init', ['FajaedeAI_Geo_REST', 'register']);
