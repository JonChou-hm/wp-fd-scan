<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 获取当前用户可操作、且带层级分类法的公开文章类型。
 *
 * @return array<string, array{label: string, taxonomies: array<string, array{label: string}>}>
 */
function lemovecata_get_supported_post_types(): array {
    $post_types = get_post_types(['public' => true], 'objects');
    $supported = [];

    foreach ($post_types as $post_type => $object) {
        $edit_cap = isset($object->cap->edit_posts) ? $object->cap->edit_posts : 'edit_posts';
        if (!current_user_can($edit_cap)) {
            continue;
        }

        $taxonomies = lemovecata_get_taxonomies_for_post_type($post_type);
        if (empty($taxonomies)) {
            continue;
        }

        $supported[$post_type] = [
            'label' => $object->labels->name,
            'taxonomies' => $taxonomies,
        ];
    }

    return $supported;
}

/**
 * @return array<string, array{label: string}>
 */
function lemovecata_get_taxonomies_for_post_type(string $post_type): array {
    $taxonomies = get_object_taxonomies($post_type, 'objects');
    $result = [];

    foreach ($taxonomies as $taxonomy => $tax_obj) {
        if (!$tax_obj->hierarchical || !$tax_obj->show_ui) {
            continue;
        }
        $assign_cap = isset($tax_obj->cap->assign_terms) ? $tax_obj->cap->assign_terms : 'manage_categories';
        if (!current_user_can($assign_cap)) {
            continue;
        }

        $result[$taxonomy] = [
            'label' => $tax_obj->labels->name,
        ];
    }

    return $result;
}

function lemovecata_sanitize_post_type(string $post_type): string {
    $supported = lemovecata_get_supported_post_types();

    if (isset($supported[$post_type])) {
        return $post_type;
    }

    return isset($supported['post']) ? 'post' : (string) array_key_first($supported);
}

function lemovecata_sanitize_taxonomy(string $post_type, string $taxonomy): string {
    $supported = lemovecata_get_supported_post_types();

    if (isset($supported[$post_type]['taxonomies'][$taxonomy])) {
        return $taxonomy;
    }

    if (!empty($supported[$post_type]['taxonomies'])) {
        return (string) array_key_first($supported[$post_type]['taxonomies']);
    }

    return 'category';
}

/**
 * @return array<int, array{id: int, name: string, count: int}>
 */
function lemovecata_get_terms_list(string $taxonomy): array {
    $terms = get_terms([
        'taxonomy' => $taxonomy,
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);

    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }

    $list = [];
    foreach ($terms as $term) {
        $list[] = [
            'id' => (int) $term->term_id,
            'name' => $term->name,
            'count' => (int) $term->count,
        ];
    }

    return $list;
}

/**
 * @return array{post_type: string, taxonomy: string}
 */
function lemovecata_get_request_context(): array {
    // Nonce is verified in the calling AJAX handlers before this helper reads $_POST.
    $post_type = isset($_POST['post_type']) // phpcs:ignore WordPress.Security.NonceVerification.Missing
        ? sanitize_key(wp_unslash((string) $_POST['post_type'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing
        : 'post';
    $taxonomy = isset($_POST['taxonomy']) // phpcs:ignore WordPress.Security.NonceVerification.Missing
        ? sanitize_key(wp_unslash((string) $_POST['taxonomy'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing
        : 'category';

    $post_type = lemovecata_sanitize_post_type($post_type);
    $taxonomy = lemovecata_sanitize_taxonomy($post_type, $taxonomy);

    return [
        'post_type' => $post_type,
        'taxonomy' => $taxonomy,
    ];
}

function lemovecata_get_default_context(): array {
    $supported = lemovecata_get_supported_post_types();

    if (empty($supported)) {
        return [
            'post_type' => 'post',
            'taxonomy' => 'category',
        ];
    }

    $post_type = isset($supported['post']) ? 'post' : (string) array_key_first($supported);
    $taxonomy = (string) array_key_first($supported[$post_type]['taxonomies']);

    return [
        'post_type' => $post_type,
        'taxonomy' => $taxonomy,
    ];
}

function lemovecata_get_post_type_config_for_js(): array {
    $supported = lemovecata_get_supported_post_types();
    $config = [];

    foreach ($supported as $post_type => $data) {
        $config[$post_type] = [
            'label' => $data['label'],
            'taxonomies' => $data['taxonomies'],
        ];
    }

    return $config;
}

function lemovecata_user_can_assign_term(int $term_id, string $taxonomy): bool {
    $taxonomy_obj = get_taxonomy($taxonomy);

    if (!$taxonomy_obj) {
        return false;
    }

    $assign_cap = isset($taxonomy_obj->cap->assign_terms) ? $taxonomy_obj->cap->assign_terms : 'manage_categories';

    return current_user_can($assign_cap);
}
