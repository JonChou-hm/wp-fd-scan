<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

function lemovecata_parse_keep_original($value): bool {
    if (is_bool($value)) {
        return $value;
    }
    if (is_string($value)) {
        return in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true);
    }
    return (bool) $value;
}

function lemovecata_get_terms_handler(): void {
    check_ajax_referer('lemovecata_get_posts');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('您没有足够的权限执行此操作。', 'lemovecata')]);
    }

    $context = lemovecata_get_request_context();

    wp_send_json_success([
        'terms' => lemovecata_get_terms_list($context['taxonomy']),
        'post_type' => $context['post_type'],
        'taxonomy' => $context['taxonomy'],
    ]);
}

function lemovecata_get_posts_handler(): void {
    check_ajax_referer('lemovecata_get_posts');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('您没有足够的权限执行此操作。', 'lemovecata')]);
    }

    $context = lemovecata_get_request_context();
    $post_type = $context['post_type'];
    $taxonomy = $context['taxonomy'];

    $page = isset($_POST['page']) ? absint($_POST['page']) : 1;
    $per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 20;
    $per_page = min(max($per_page, 1), 50);

    $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
    $term_id = isset($_POST['category']) ? absint($_POST['category']) : 0;

    $post_status = ['publish', 'draft', 'pending', 'private', 'future'];
    if (function_exists('get_post_stati')) {
        $stati = get_post_stati(['internal' => false], 'names');
        if (!empty($stati) && is_array($stati)) {
            $post_status = array_values($stati);
        }
    }

    $args = [
        'post_type' => $post_type,
        'posts_per_page' => $per_page,
        'paged' => $page,
        'orderby' => 'date',
        'order' => 'DESC',
        'post_status' => $post_status,
        'fields' => 'ids',
        'no_found_rows' => false,
    ];

    if ($search !== '') {
        $args['s'] = $search;
    }

    if ($term_id > 0) {
        // Filtering by a single selected term is required for this admin tool.
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
        $args['tax_query'] = [
            [
                'taxonomy' => $taxonomy,
                'field' => 'term_id',
                'terms' => $term_id,
            ],
        ];
    }

    $query = new WP_Query($args);
    $posts = [];
    $post_ids = $query->posts;

    if (!empty($post_ids)) {
        if (function_exists('update_post_author_cache')) {
            update_post_author_cache($post_ids);
        }
        if (function_exists('update_post_term_cache')) {
            update_post_term_cache($post_ids, $taxonomy);
        } elseif (function_exists('_prime_post_caches')) {
            _prime_post_caches($post_ids, false, true);
        }

        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                continue;
            }

            $post = get_post($post_id);
            if (!$post) {
                continue;
            }

            $post_terms = get_the_terms($post_id, $taxonomy);
            $term_names = [];

            if (is_array($post_terms)) {
                $term_names = array_map(
                    static function ($term) {
                        return $term->name;
                    },
                    $post_terms
                );
            }

            $posts[] = [
                'ID' => $post_id,
                'post_title' => get_the_title($post_id),
                'categories' => $term_names,
                'post_author' => get_the_author_meta('display_name', (int) $post->post_author),
                'post_date' => get_the_date('', $post_id),
            ];
        }
    }

    wp_reset_postdata();

    wp_send_json_success([
        'posts' => $posts,
        'total_pages' => (int) ceil($query->found_posts / $per_page),
        'total_posts' => (int) $query->found_posts,
        'current_page' => $page,
        'per_page' => $per_page,
        'post_type' => $post_type,
        'taxonomy' => $taxonomy,
    ]);
}

function lemovecata_move_posts_ajax_handler(): void {
    check_ajax_referer('lemovecata_move_posts');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('您没有足够的权限执行此操作。', 'lemovecata')]);
    }

    $result = lemovecata_move_posts_process();

    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }

    wp_send_json_success([
        'message' => sprintf(
            /* translators: 1: number of posts moved successfully. 2: number of posts skipped. */
            __('成功移动 %1$d 篇内容，跳过 %2$d 篇（已在目标分类中或无权限）。', 'lemovecata'),
            $result['success_count'],
            $result['skipped_count']
        ),
    ]);
}

function lemovecata_move_posts_process() {
    // Nonce is verified in lemovecata_move_posts_ajax_handler(); re-check for clarity and PHPCS.
    check_ajax_referer('lemovecata_move_posts');

    $context = lemovecata_get_request_context();
    $post_type = $context['post_type'];
    $taxonomy = $context['taxonomy'];

    $posts = isset($_POST['posts']) ? array_map('absint', (array) wp_unslash($_POST['posts'])) : [];
    $posts = array_values(array_filter($posts));
    $target_term = isset($_POST['target_category']) ? absint($_POST['target_category']) : 0;
    $keep_original_raw = isset($_POST['keep_original'])
        ? sanitize_text_field(wp_unslash($_POST['keep_original']))
        : '1';
    $keep_original = lemovecata_parse_keep_original($keep_original_raw);

    if (empty($posts)) {
        return new WP_Error('no_posts', __('请选择要移动的内容。', 'lemovecata'));
    }

    if (count($posts) > LEMOVECATA_MAX_MOVE_BATCH) {
        return new WP_Error(
            'too_many_posts',
            sprintf(
                /* translators: %d: maximum number of posts allowed per batch. */
                __('每次最多移动 %d 篇内容，请分批操作。', 'lemovecata'),
                LEMOVECATA_MAX_MOVE_BATCH
            )
        );
    }

    if ($target_term <= 0) {
        return new WP_Error('no_category', __('请选择目标分类。', 'lemovecata'));
    }

    if (!lemovecata_user_can_assign_term($target_term, $taxonomy)) {
        return new WP_Error('no_permission', __('您没有权限分配到该分类。', 'lemovecata'));
    }

    $term = get_term($target_term, $taxonomy);
    if (!$term || is_wp_error($term)) {
        return new WP_Error('invalid_category', __('无效的目标分类。', 'lemovecata'));
    }

    $success_count = 0;
    $skipped_count = 0;

    foreach ($posts as $post_id) {
        $post = get_post($post_id);

        if (!$post || $post->post_type !== $post_type) {
            $skipped_count++;
            continue;
        }

        if (!current_user_can('edit_post', $post_id)) {
            $skipped_count++;
            continue;
        }

        $current_terms = wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
        if (is_wp_error($current_terms)) {
            $skipped_count++;
            continue;
        }

        $current_terms = array_map('intval', $current_terms);

        if ($current_terms === [$target_term]) {
            $skipped_count++;
            continue;
        }

        $moved = false;

        if ($keep_original) {
            if (!in_array($target_term, $current_terms, true)) {
                $new_terms = array_merge($current_terms, [$target_term]);
                $result = wp_set_post_terms($post_id, $new_terms, $taxonomy, false);
                $moved = !is_wp_error($result);
            } else {
                $skipped_count++;
                continue;
            }
        } else {
            $result = wp_set_post_terms($post_id, [$target_term], $taxonomy, false);
            $moved = !is_wp_error($result);
        }

        if ($moved) {
            $success_count++;
            clean_post_cache($post_id);
        }
    }

    return [
        'success_count' => $success_count,
        'skipped_count' => $skipped_count,
    ];
}
