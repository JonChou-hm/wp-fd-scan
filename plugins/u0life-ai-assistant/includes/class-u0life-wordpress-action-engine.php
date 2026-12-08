<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress-specific executor for the restricted WordPress.org edition.
 *
 * The engine changes WordPress content only through public WordPress APIs. It
 * does not expose filesystem paths, arbitrary options, SQL, plugin/theme
 * management or executable-code operations.
 */
final class U0life_WordPress_Action_Engine
{
    const MAX_ACTIONS = 20;

    private $storage_resolver;
    private $writes_allowed;

    public function __construct($storage_resolver, $writes_allowed = true)
    {
        $this->storage_resolver = $storage_resolver;
        $this->writes_allowed = (bool)$writes_allowed;
    }

    public static function action_descriptions()
    {
        return array(
            'query_posts' => 'Find WordPress posts, pages, public custom post types or media records.',
            'save_post' => 'Create or update one allowed WordPress post record and public metadata.',
            'trash_post' => 'Move one allowed WordPress post or media record to Trash.',
            'replace_post_content' => 'Find or replace literal text in title, content or excerpt fields.',
            'query_terms' => 'Find terms in one public WordPress taxonomy.',
            'save_term' => 'Create or update one term in a public WordPress taxonomy.',
            'assign_terms' => 'Assign existing public taxonomy terms to one allowed post.',
            'import_media' => 'Import one staged safe task attachment into the WordPress Media Library.',
            'read_settings' => 'Read the allowlisted public WordPress site settings.',
            'update_settings' => 'Update the allowlisted public WordPress site settings.',
        );
    }

    public static function safe_upload_mimes()
    {
        return array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'mp3|m4a|m4b' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4|m4v' => 'video/mp4',
            'mov|qt' => 'video/quicktime',
            'webm' => 'video/webm',
        );
    }

    public static function allowed_setting_names()
    {
        return array(
            'blogname',
            'blogdescription',
            'timezone_string',
            'date_format',
            'time_format',
            'start_of_week',
            'posts_per_page',
            'default_comment_status',
            'show_on_front',
            'page_on_front',
            'page_for_posts',
        );
    }

    public function execute_plan($plan, $context = array())
    {
        if (!is_array($plan)
            || !array_key_exists('task_completed', $plan)
            || !is_array($plan['actions'] ?? null)) {
            return array('status' => 'failed', 'task_completed' => false, 'changed' => false, 'error' => 'ActionPlanInvalid', 'actions' => array(), 'errors' => array());
        }

        $actions = array_values($plan['actions']);
        if (count($actions) < 1 || count($actions) > self::MAX_ACTIONS) {
            return array('status' => 'failed', 'task_completed' => false, 'changed' => false, 'error' => 'ActionCountInvalid', 'actions' => array(), 'errors' => array());
        }

        $results = array();
        $errors = array();
        $warnings = array();
        $changed = false;

        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                $result = array('error' => 'ActionInvalid', 'changed' => false);
                $type = '';
            } else {
                $type = $this->action_type((string)($action['type'] ?? ''));
                $scopedAction = $action;
                foreach (array('task_id', 'run_id', 'project_id', 'user_id') as $scopeKey) {
                    if (array_key_exists($scopeKey, $context)) $scopedAction[$scopeKey] = $context[$scopeKey];
                }
                $result = $this->apply_action($type, $scopedAction);
            }

            $results[] = array('index' => $index, 'type' => $type, 'result' => $result);
            if (!empty($result['changed'])) $changed = true;
            if (!empty($result['warning'])) $warnings[] = array('index' => $index, 'type' => $type, 'warning' => $result['warning']);
            if (!empty($result['error'])) {
                $errors[] = array('index' => $index, 'type' => $type, 'error' => $result['error']);
                break;
            }
        }

        return array(
            'status' => $errors ? 'failed' : 'ok',
            'task_completed' => (bool)$plan['task_completed'] && !$errors,
            'changed' => $changed,
            'actions' => $results,
            'warnings' => $warnings,
            'errors' => $errors,
        );
    }

    private function apply_action($type, $action)
    {
        switch ($type) {
            case 'query_posts': return $this->query_posts($action);
            case 'save_post': return $this->save_post($action);
            case 'trash_post': return $this->trash_post($action);
            case 'replace_post_content': return $this->replace_post_content($action);
            case 'query_terms': return $this->query_terms($action);
            case 'save_term': return $this->save_term($action);
            case 'assign_terms': return $this->assign_terms($action);
            case 'import_media': return $this->import_media($action);
            case 'read_settings': return $this->read_settings($action);
            case 'update_settings': return $this->update_settings($action);
            default: return array('error' => 'ActionNotAllowed', 'changed' => false);
        }
    }

    private function query_posts($action)
    {
        $queryArgs = $this->post_query_args($action);
        if (!empty($queryArgs['error'])) return $queryArgs;

        $includeContent = !empty($action['include_content']);
        $query = new WP_Query($queryArgs);
        $posts = array();
        foreach ((array)$query->posts as $post) {
            $posts[] = $this->post_summary($post, $includeContent);
        }

        return array(
            'posts' => $posts,
            'count' => count($posts),
            'total' => (int)$query->found_posts,
            'pages' => (int)$query->max_num_pages,
            'page' => max(1, (int)($action['page'] ?? 1)),
            'changed' => false,
        );
    }

    private function save_post($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);

        $postId = (int)($action['post_id'] ?? 0);
        $current = $postId > 0 ? get_post($postId) : null;
        if ($postId > 0 && !$current) return array('error' => 'PostNotFound', 'changed' => false);

        $postType = sanitize_key((string)($action['post_type'] ?? ($current ? $current->post_type : 'post')));
        if (!$this->post_type_allowed($postType)) return array('error' => 'PostTypeNotAllowed', 'changed' => false);
        if ($current && (string)$current->post_type !== $postType) return array('error' => 'PostTypeChangeNotAllowed', 'changed' => false);
        if (!$current && $postType === 'attachment') return array('error' => 'UseImportMedia', 'changed' => false);

        $validatedMeta = array();
        if (array_key_exists('meta', $action)) {
            if (!is_array($action['meta'])) return array('error' => 'MetaFieldsInvalid', 'changed' => false);
            $metaCount = 0;
            foreach ($action['meta'] as $rawKey => $value) {
                if (++$metaCount > 50) return array('error' => 'TooManyMetaFields', 'changed' => false);
                $key = sanitize_key((string)$rawKey);
                if ($key === '' || $key !== (string)$rawKey || strpos($key, '_') === 0) return array('error' => 'MetaKeyNotAllowed', 'key' => (string)$rawKey, 'changed' => false);
                if ($value !== null && !is_scalar($value)) return array('error' => 'MetaValueNotAllowed', 'key' => $key, 'changed' => false);
                $validatedMeta[$key] = is_string($value) ? sanitize_textarea_field($value) : $value;
            }
        }

        $featuredMediaId = null;
        if (array_key_exists('featured_media_id', $action)) {
            $featuredMediaId = max(0, (int)$action['featured_media_id']);
            if ($featuredMediaId > 0 && (get_post_type($featuredMediaId) !== 'attachment' || !wp_attachment_is_image($featuredMediaId))) {
                return array('error' => 'FeaturedMediaNotAllowed', 'changed' => false);
            }
        }
        if (array_key_exists('alt_text', $action) && (!$current || (string)$current->post_type !== 'attachment')) {
            return array('error' => 'AltTextRequiresAttachment', 'changed' => false);
        }

        $data = array('post_type' => $postType);
        $fieldMap = array(
            'title' => 'post_title',
            'content' => 'post_content',
            'excerpt' => 'post_excerpt',
            'slug' => 'post_name',
            'parent_id' => 'post_parent',
            'menu_order' => 'menu_order',
            'comment_status' => 'comment_status',
        );
        foreach ($fieldMap as $input => $field) {
            $legacyInput = $field;
            if (!array_key_exists($input, $action) && !array_key_exists($legacyInput, $action)) continue;
            $value = array_key_exists($input, $action) ? $action[$input] : $action[$legacyInput];
            if ($field === 'post_content' || $field === 'post_excerpt') $data[$field] = wp_kses_post((string)$value);
            elseif ($field === 'post_title') $data[$field] = sanitize_text_field((string)$value);
            elseif ($field === 'post_name') $data[$field] = sanitize_title((string)$value);
            elseif ($field === 'post_parent' || $field === 'menu_order') $data[$field] = max(0, (int)$value);
            elseif ($field === 'comment_status') $data[$field] = in_array((string)$value, array('open', 'closed'), true) ? (string)$value : 'closed';
        }

        if (array_key_exists('status', $action) || array_key_exists('post_status', $action)) {
            $status = sanitize_key((string)($action['status'] ?? $action['post_status']));
            $allowedStatuses = $postType === 'attachment'
                ? array('inherit', 'private')
                : array('draft', 'pending', 'publish', 'private', 'future');
            if (!in_array($status, $allowedStatuses, true)) return array('error' => 'PostStatusNotAllowed', 'changed' => false);
            $data['post_status'] = $status;
        } elseif (!$current) {
            $data['post_status'] = 'draft';
        }

        if ($current) $data['ID'] = $postId;
        $hasPostFields = count($data) > 2;
        if (!$current || $hasPostFields) {
            $savedId = $current ? wp_update_post($data, true) : wp_insert_post($data, true);
            if (is_wp_error($savedId)) return array('error' => $savedId->get_error_code(), 'message' => $savedId->get_error_message(), 'changed' => false);
            $postId = (int)$savedId;
        }

        $changed = !$current || $hasPostFields;
        if ($validatedMeta) {
            foreach ($validatedMeta as $key => $value) {
                if ($value === null) {
                    if (metadata_exists('post', $postId, $key)) {
                        delete_post_meta($postId, $key);
                        $changed = true;
                    }
                    continue;
                }
                if (update_post_meta($postId, $key, $value)) $changed = true;
            }
        }

        if ($featuredMediaId !== null) {
            if ($featuredMediaId === 0) {
                if (has_post_thumbnail($postId)) {
                    delete_post_thumbnail($postId);
                    $changed = true;
                }
            } elseif (set_post_thumbnail($postId, $featuredMediaId)) {
                $changed = true;
            } else {
                return array('error' => 'FeaturedMediaAssignmentFailed', 'changed' => $changed);
            }
        }

        if (array_key_exists('alt_text', $action)) {
            if (update_post_meta($postId, '_wp_attachment_image_alt', sanitize_text_field((string)$action['alt_text']))) $changed = true;
        }

        return array('post' => $this->post_summary(get_post($postId), true), 'changed' => $changed);
    }

    private function trash_post($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);
        if (defined('EMPTY_TRASH_DAYS') && (int)EMPTY_TRASH_DAYS === 0) return array('error' => 'TrashUnavailable', 'changed' => false);
        $postId = (int)($action['post_id'] ?? 0);
        $post = get_post($postId);
        if (!$post) return array('error' => 'PostNotFound', 'changed' => false);
        if (!$this->post_type_allowed((string)$post->post_type)) return array('error' => 'PostTypeNotAllowed', 'changed' => false);
        if ((string)$post->post_status === 'trash') return array('post_id' => $postId, 'status' => 'trash', 'changed' => false);
        $trashed = wp_trash_post($postId);
        if (!$trashed) return array('error' => 'PostTrashFailed', 'changed' => false);
        return array('post_id' => $postId, 'status' => 'trash', 'changed' => true);
    }

    private function replace_post_content($action)
    {
        $search = (string)($action['search'] ?? '');
        if ($search === '') return array('error' => 'SearchMissing', 'changed' => false);
        $dryRun = array_key_exists('dry_run', $action) ? !empty($action['dry_run']) : true;
        if (!$dryRun && !$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);

        $fields = array_values(array_unique(array_map('strval', (array)($action['fields'] ?? array('content')))));
        $allowedFields = array('title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt');
        foreach ($fields as $field) if (!isset($allowedFields[$field])) return array('error' => 'ReplaceFieldNotAllowed', 'field' => $field, 'changed' => false);

        $queryInput = $action;
        unset($queryInput['search']);
        $queryInput['limit'] = min(50, max(1, (int)($action['limit'] ?? 50)));
        $queryArgs = $this->post_query_args($queryInput);
        if (!empty($queryArgs['error'])) return $queryArgs;
        $query = new WP_Query($queryArgs);

        $items = array();
        $matchedPosts = 0;
        $changedPosts = 0;
        $replacementCount = 0;
        foreach ((array)$query->posts as $post) {
            $updates = array('ID' => (int)$post->ID);
            $fieldMatches = array();
            foreach ($fields as $field) {
                $property = $allowedFields[$field];
                $current = (string)$post->$property;
                $count = substr_count($current, $search);
                if ($count < 1) continue;
                $updated = str_replace($search, (string)($action['replace'] ?? ''), $current);
                $updates[$property] = $property === 'post_title' ? sanitize_text_field($updated) : wp_kses_post($updated);
                $fieldMatches[$field] = array('matches' => $count, 'sample' => $this->match_sample($current, $search));
                $replacementCount += $count;
            }
            if (!$fieldMatches) continue;
            $matchedPosts++;
            $changed = false;
            if (!$dryRun) {
                $saved = wp_update_post($updates, true);
                if (is_wp_error($saved)) return array('error' => $saved->get_error_code(), 'message' => $saved->get_error_message(), 'changed' => $changedPosts > 0);
                $changed = true;
                $changedPosts++;
            }
            $items[] = array('post_id' => (int)$post->ID, 'post_type' => (string)$post->post_type, 'title' => (string)$post->post_title, 'fields' => $fieldMatches, 'changed' => $changed);
        }

        return array(
            'posts' => $items,
            'scanned_post_count' => count((array)$query->posts),
            'matched_post_count' => $matchedPosts,
            'changed_post_count' => $changedPosts,
            'replacements' => $replacementCount,
            'query_total' => (int)$query->found_posts,
            'query_pages' => (int)$query->max_num_pages,
            'page' => max(1, (int)($action['page'] ?? 1)),
            'has_more' => max(1, (int)($action['page'] ?? 1)) < (int)$query->max_num_pages,
            'dry_run' => $dryRun,
            'changed' => !$dryRun && $changedPosts > 0,
        );
    }

    private function query_terms($action)
    {
        $taxonomy = sanitize_key((string)($action['taxonomy'] ?? 'category'));
        if (!$this->taxonomy_allowed($taxonomy)) return array('error' => 'TaxonomyNotAllowed', 'changed' => false);

        $limit = min(100, max(1, (int)($action['limit'] ?? 50)));
        $args = array(
            'taxonomy' => $taxonomy,
            'hide_empty' => !empty($action['hide_empty']),
            'number' => $limit,
            'offset' => max(0, ((int)($action['page'] ?? 1) - 1) * $limit),
            'orderby' => 'name',
            'order' => 'ASC',
        );
        if (!empty($action['search'])) $args['search'] = sanitize_text_field((string)$action['search']);
        if (array_key_exists('parent_id', $action)) $args['parent'] = max(0, (int)$action['parent_id']);
        if (!empty($action['term_ids'])) $args['include'] = array_values(array_filter(array_map('intval', (array)$action['term_ids'])));

        $terms = get_terms($args);
        if (is_wp_error($terms)) return array('error' => $terms->get_error_code(), 'message' => $terms->get_error_message(), 'changed' => false);
        $result = array();
        foreach ((array)$terms as $term) $result[] = $this->term_summary($term);
        return array('taxonomy' => $taxonomy, 'terms' => $result, 'count' => count($result), 'changed' => false);
    }

    private function save_term($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);
        $taxonomy = sanitize_key((string)($action['taxonomy'] ?? 'category'));
        if (!$this->taxonomy_allowed($taxonomy)) return array('error' => 'TaxonomyNotAllowed', 'changed' => false);

        $termId = (int)($action['term_id'] ?? 0);
        $args = array();
        if (array_key_exists('slug', $action)) $args['slug'] = sanitize_title((string)$action['slug']);
        if (array_key_exists('description', $action)) $args['description'] = wp_kses_post((string)$action['description']);
        if (array_key_exists('parent_id', $action)) $args['parent'] = max(0, (int)$action['parent_id']);

        if ($termId > 0) {
            $current = get_term($termId, $taxonomy);
            if (!$current || is_wp_error($current)) return array('error' => 'TermNotFound', 'changed' => false);
            if (array_key_exists('name', $action)) $args['name'] = sanitize_text_field((string)$action['name']);
            if (!$args) return array('error' => 'TermFieldsMissing', 'changed' => false);
            $saved = wp_update_term($termId, $taxonomy, $args);
        } else {
            $name = sanitize_text_field((string)($action['name'] ?? ''));
            if ($name === '') return array('error' => 'TermNameMissing', 'changed' => false);
            $saved = wp_insert_term($name, $taxonomy, $args);
        }

        if (is_wp_error($saved)) return array('error' => $saved->get_error_code(), 'message' => $saved->get_error_message(), 'changed' => false);
        $savedId = (int)($saved['term_id'] ?? $termId);
        return array('term' => $this->term_summary(get_term($savedId, $taxonomy)), 'changed' => true);
    }

    private function assign_terms($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);
        $postId = (int)($action['post_id'] ?? 0);
        $post = get_post($postId);
        if (!$post || !$this->post_type_allowed((string)$post->post_type)) return array('error' => 'PostNotFound', 'changed' => false);
        $taxonomy = sanitize_key((string)($action['taxonomy'] ?? 'category'));
        if (!$this->taxonomy_allowed($taxonomy) || !is_object_in_taxonomy((string)$post->post_type, $taxonomy)) return array('error' => 'TaxonomyNotAllowedForPostType', 'changed' => false);
        if (!array_key_exists('term_ids', $action)) return array('error' => 'TermIdsMissing', 'changed' => false);

        $termIds = array_values(array_unique(array_filter(array_map('intval', (array)$action['term_ids']))));
        foreach ($termIds as $termId) if (!term_exists($termId, $taxonomy)) return array('error' => 'TermNotFound', 'term_id' => $termId, 'changed' => false);
        $assigned = wp_set_object_terms($postId, $termIds, $taxonomy, !empty($action['append']));
        if (is_wp_error($assigned)) return array('error' => $assigned->get_error_code(), 'message' => $assigned->get_error_message(), 'changed' => false);
        return array('post_id' => $postId, 'taxonomy' => $taxonomy, 'term_ids' => array_values(array_map('intval', (array)$assigned)), 'changed' => true);
    }

    private function import_media($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);
        $rawStoredName = (string)($action['stored_name'] ?? '');
        $storedName = sanitize_file_name($rawStoredName);
        $originalName = sanitize_file_name((string)($action['original_name'] ?? $storedName));
        $expectedSuffix = '_' . $originalName;
        if ($storedName === ''
            || $originalName === ''
            || $rawStoredName !== $storedName
            || basename($rawStoredName) !== $rawStoredName
            || substr($storedName, -strlen($expectedSuffix)) !== $expectedSuffix) {
            return array('error' => 'StoredFileInvalid', 'changed' => false);
        }

        $scope = is_callable($this->storage_resolver) ? call_user_func($this->storage_resolver, $action) : array('error' => 'StorageUnavailable');
        if (!is_array($scope) || !empty($scope['error']) || empty($scope['path'])) return is_array($scope) ? $scope : array('error' => 'StorageUnavailable', 'changed' => false);
        $root = rtrim(str_replace('\\', '/', (string)$scope['path']), '/');
        $source = $root . '/' . $storedName;
        $realRoot = realpath($root);
        $realSource = realpath($source);
        if ($realRoot === false || $realSource === false || strpos(str_replace('\\', '/', $realSource) . '/', rtrim(str_replace('\\', '/', $realRoot), '/') . '/') !== 0 || !is_file($realSource)) {
            return array('error' => 'StoredFileNotFound', 'changed' => false);
        }

        $expectedBytes = (int)($action['bytes'] ?? 0);
        $expectedHash = strtolower(trim((string)($action['sha256'] ?? '')));
        if ($expectedBytes < 1 || !preg_match('/^[a-f0-9]{64}$/', $expectedHash)) return array('error' => 'StoredFileMetadataMissing', 'changed' => false);
        if ((int)filesize($realSource) !== $expectedBytes || !hash_equals($expectedHash, strtolower((string)hash_file('sha256', $realSource)))) {
            return array('error' => 'StoredFileMetadataMismatch', 'changed' => false);
        }

        $fileType = wp_check_filetype($originalName, self::safe_upload_mimes());
        if (empty($fileType['ext']) || empty($fileType['type'])) return array('error' => 'MediaTypeNotAllowed', 'changed' => false);
        $parentId = max(0, (int)($action['parent_post_id'] ?? 0));
        if ($parentId > 0 && !get_post($parentId)) return array('error' => 'ParentPostNotFound', 'changed' => false);
        $featuredPostId = max(0, (int)($action['featured_for_post_id'] ?? 0));
        if ($featuredPostId > 0) {
            $featuredPost = get_post($featuredPostId);
            if (!$featuredPost || !$this->post_type_allowed((string)$featuredPost->post_type) || strpos((string)$fileType['type'], 'image/') !== 0) {
                return array('error' => 'FeaturedMediaAssignmentInvalid', 'changed' => false);
            }
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $file = array('name' => $originalName, 'tmp_name' => $realSource, 'size' => (int)filesize($realSource), 'type' => (string)$fileType['type'], 'error' => 0);
        $postData = array();
        if (array_key_exists('title', $action)) $postData['post_title'] = sanitize_text_field((string)$action['title']);
        if (array_key_exists('caption', $action)) $postData['post_excerpt'] = wp_kses_post((string)$action['caption']);
        if (array_key_exists('description', $action)) $postData['post_content'] = wp_kses_post((string)$action['description']);
        $attachmentId = media_handle_sideload($file, $parentId, null, $postData);
        if (is_wp_error($attachmentId)) return array('error' => $attachmentId->get_error_code(), 'message' => $attachmentId->get_error_message(), 'changed' => false);
        $attachmentId = (int)$attachmentId;

        if (array_key_exists('alt_text', $action)) update_post_meta($attachmentId, '_wp_attachment_image_alt', sanitize_text_field((string)$action['alt_text']));
        if ($featuredPostId > 0) {
            if (!wp_attachment_is_image($attachmentId) || !set_post_thumbnail($featuredPostId, $attachmentId)) {
                return array('error' => 'FeaturedMediaAssignmentFailed', 'attachment_id' => $attachmentId, 'changed' => true);
            }
        }

        return array('attachment' => $this->post_summary(get_post($attachmentId), true), 'changed' => true);
    }

    private function read_settings($action)
    {
        $requested = isset($action['settings']) ? array_map('strval', (array)$action['settings']) : self::allowed_setting_names();
        $allowed = array_flip(self::allowed_setting_names());
        $settings = array();
        foreach ($requested as $name) {
            if (!isset($allowed[$name])) return array('error' => 'SettingNotAllowed', 'setting' => $name, 'changed' => false);
            $settings[$name] = get_option($name);
        }
        return array('settings' => $settings, 'changed' => false);
    }

    private function update_settings($action)
    {
        if (!$this->writes_allowed) return array('error' => 'WritesDisabled', 'changed' => false);
        if (!isset($action['settings']) || !is_array($action['settings']) || !$action['settings']) return array('error' => 'SettingsMissing', 'changed' => false);
        $allowed = array_flip(self::allowed_setting_names());
        $validated = array();
        $changed = array();
        $unchanged = array();

        foreach ($action['settings'] as $name => $rawValue) {
            $name = (string)$name;
            if (!isset($allowed[$name])) return array('error' => 'SettingNotAllowed', 'setting' => $name, 'changed' => false);
            $value = $this->sanitize_setting($name, $rawValue);
            if (is_wp_error($value)) return array('error' => $value->get_error_code(), 'setting' => $name, 'message' => $value->get_error_message(), 'changed' => false);
            $validated[$name] = $value;
        }

        foreach ($validated as $name => $value) {
            if (update_option($name, $value)) $changed[$name] = get_option($name);
            else $unchanged[$name] = get_option($name);
        }

        return array('changed_settings' => $changed, 'unchanged_settings' => $unchanged, 'changed' => !empty($changed));
    }

    private function post_query_args($action)
    {
        $rawTypes = $action['post_types'] ?? ($action['post_type'] ?? array('post', 'page'));
        $postTypes = array_values(array_unique(array_filter(array_map('sanitize_key', (array)$rawTypes))));
        if (!$postTypes) return array('error' => 'PostTypeMissing', 'changed' => false);
        foreach ($postTypes as $postType) if (!$this->post_type_allowed($postType)) return array('error' => 'PostTypeNotAllowed', 'post_type' => $postType, 'changed' => false);

        $defaultStatuses = count($postTypes) === 1 && $postTypes[0] === 'attachment'
            ? array('inherit', 'private')
            : array('publish', 'draft', 'pending', 'private', 'future');
        $rawStatuses = $action['statuses'] ?? ($action['status'] ?? ($action['post_status'] ?? $defaultStatuses));
        $statuses = array_values(array_unique(array_filter(array_map('sanitize_key', (array)$rawStatuses))));
        $allowedStatuses = array_flip((array)get_post_stati(array(), 'names'));
        foreach ($statuses as $status) if (!isset($allowedStatuses[$status])) return array('error' => 'PostStatusNotAllowed', 'status' => $status, 'changed' => false);

        $limit = min(50, max(1, (int)($action['limit'] ?? 20)));
        $orderby = strtolower((string)($action['orderby'] ?? 'date'));
        $orderbyMap = array('id' => 'ID', 'date' => 'date', 'modified' => 'modified', 'title' => 'title', 'slug' => 'name', 'menu_order' => 'menu_order', 'relevance' => 'relevance');
        if (!isset($orderbyMap[$orderby])) $orderby = 'date';
        $args = array(
            'post_type' => $postTypes,
            'post_status' => $statuses,
            'posts_per_page' => $limit,
            'paged' => max(1, (int)($action['page'] ?? 1)),
            'orderby' => $orderbyMap[$orderby],
            'order' => strtoupper((string)($action['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
            'ignore_sticky_posts' => true,
        );
        if (!empty($action['post_ids'])) $args['post__in'] = array_values(array_filter(array_map('intval', (array)$action['post_ids'])));
        if (!empty($action['search'])) $args['s'] = sanitize_text_field((string)$action['search']);
        if (!empty($action['slug'])) $args['name'] = sanitize_title((string)$action['slug']);
        if (array_key_exists('parent_id', $action)) $args['post_parent'] = max(0, (int)$action['parent_id']);
        if (!empty($action['author_id'])) $args['author'] = max(1, (int)$action['author_id']);
        if (!empty($action['mime_type']) && in_array('attachment', $postTypes, true)) $args['post_mime_type'] = sanitize_mime_type((string)$action['mime_type']);
        return $args;
    }

    private function post_summary($post, $includeContent)
    {
        if (!$post) return array();
        $summary = array(
            'post_id' => (int)$post->ID,
            'post_type' => (string)$post->post_type,
            'status' => (string)$post->post_status,
            'title' => (string)$post->post_title,
            'slug' => (string)$post->post_name,
            'excerpt' => (string)$post->post_excerpt,
            'parent_id' => (int)$post->post_parent,
            'author_id' => (int)$post->post_author,
            'date' => (string)$post->post_date,
            'modified' => (string)$post->post_modified,
            'url' => (string)get_permalink($post),
        );
        if ($includeContent) {
            $content = (string)$post->post_content;
            $summary['content'] = substr($content, 0, 200000);
            $summary['content_truncated'] = strlen($content) > 200000;
        }
        if ((string)$post->post_type === 'attachment') {
            $summary['mime_type'] = (string)get_post_mime_type($post);
            $summary['media_url'] = (string)wp_get_attachment_url((int)$post->ID);
            $summary['alt_text'] = (string)get_post_meta((int)$post->ID, '_wp_attachment_image_alt', true);
        }
        return $summary;
    }

    private function term_summary($term)
    {
        if (!$term || is_wp_error($term)) return array();
        return array(
            'term_id' => (int)$term->term_id,
            'taxonomy' => (string)$term->taxonomy,
            'name' => (string)$term->name,
            'slug' => (string)$term->slug,
            'description' => (string)$term->description,
            'parent_id' => (int)$term->parent,
            'count' => (int)$term->count,
        );
    }

    private function post_type_allowed($postType)
    {
        $allowed = (array)get_post_types(array('public' => true, 'show_ui' => true), 'names');
        $allowed[] = 'post';
        $allowed[] = 'page';
        $allowed[] = 'attachment';
        $blocked = array('revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request');
        return in_array($postType, array_unique($allowed), true) && !in_array($postType, $blocked, true);
    }

    private function taxonomy_allowed($taxonomy)
    {
        $object = get_taxonomy($taxonomy);
        return is_object($object) && !empty($object->public) && !empty($object->show_ui);
    }

    private function sanitize_setting($name, $value)
    {
        if ($name === 'blogname' || $name === 'blogdescription' || $name === 'date_format' || $name === 'time_format') return sanitize_text_field((string)$value);
        if ($name === 'start_of_week') return min(6, max(0, (int)$value));
        if ($name === 'posts_per_page') return min(100, max(1, (int)$value));
        if ($name === 'default_comment_status') return in_array((string)$value, array('open', 'closed'), true) ? (string)$value : new WP_Error('SettingValueNotAllowed');
        if ($name === 'show_on_front') return in_array((string)$value, array('posts', 'page'), true) ? (string)$value : new WP_Error('SettingValueNotAllowed');
        if ($name === 'page_on_front' || $name === 'page_for_posts') {
            $postId = max(0, (int)$value);
            if ($postId > 0 && get_post_type($postId) !== 'page') return new WP_Error('SettingPageNotFound');
            return $postId;
        }
        if ($name === 'timezone_string') {
            $timezone = sanitize_text_field((string)$value);
            if ($timezone === '' || in_array($timezone, timezone_identifiers_list(), true) || preg_match('/^[+-](?:0?[0-9]|1[0-4])(?::(?:00|15|30|45))?$/', $timezone)) return $timezone;
            return new WP_Error('TimezoneNotAllowed');
        }
        return new WP_Error('SettingNotAllowed');
    }

    private function match_sample($content, $search)
    {
        $position = strpos($content, $search);
        if ($position === false) return '';
        $start = max(0, $position - 80);
        return substr($content, $start, min(strlen($content) - $start, strlen($search) + 160));
    }

    private function action_type($value)
    {
        return strtolower((string)preg_replace('/[^a-z0-9_]+/', '', (string)$value));
    }
}
