<?php

/**
 * Translation admin — Site Templates screen
 *
 * Lists the block theme's templates and template parts, Navigation menus and
 * synced patterns with each language's translation status, and creates the
 * per-language versions that block-variants.php serves:
 *
 *  - Translate: AI-translates the source (HTML text and block-attribute text)
 *    into a new or existing translation.
 *  - Copy: creates the translation with the source content unchanged, for
 *    translating by hand in the Site Editor (no provider needed).
 *
 * Translations are never updated automatically when the source changes; they
 * are flagged "Outdated" here instead (the same rule as posts).
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin page slug of the Site Templates screen.
 *
 * @return string
 */
function fluentor_get_site_templates_page_slug()
{
    return 'fluentor-site-templates';
}

/**
 * Register the Site Templates submenu.
 *
 * @return void
 */
function fluentor_register_site_templates_page()
{
    $parent_slug = function_exists('fluentor_get_admin_parent_slug') ? fluentor_get_admin_parent_slug() : 'fluentor';
    add_submenu_page(
        $parent_slug,
        __('Site Templates', 'fluentor'),
        __('Site Templates', 'fluentor'),
        'edit_theme_options',
        fluentor_get_site_templates_page_slug(),
        'fluentor_render_site_templates_page'
    );
}
add_action('admin_menu', 'fluentor_register_site_templates_page', 20);

/**
 * Return the source block entities that can be translated, grouped by kind.
 *
 * @return array<string,array<int,array{kind:string,key:string,title:string,detail:string,post_id:int}>>
 */
function fluentor_get_site_template_source_entities()
{
    $groups = [
        'wp_template_part' => [],
        'wp_template' => [],
        'wp_navigation' => [],
        'wp_block' => [],
    ];

    if (function_exists('wp_is_block_theme') && wp_is_block_theme()) {
        foreach (['wp_template_part', 'wp_template'] as $type) {
            foreach (get_block_templates([], $type) as $template) {
                if (!$template instanceof WP_Block_Template || $template->theme !== get_stylesheet()) {
                    continue;
                }
                if (fluentor_parse_block_template_variant_slug($template->slug)) {
                    continue;
                }
                $detail = $template->source === 'theme' ? __('Theme file', 'fluentor') : __('Customized in the Site Editor', 'fluentor');
                if ($type === 'wp_template_part' && !empty($template->area)) {
                    $detail = ucfirst((string) $template->area) . ' · ' . $detail;
                }
                $groups[$type][] = [
                    'kind' => $type,
                    'key' => $template->id,
                    'title' => $template->title !== '' ? (string) $template->title : (string) $template->slug,
                    'detail' => $detail,
                    'post_id' => (int) $template->wp_id,
                ];
            }
        }
    }

    foreach (['wp_navigation', 'wp_block'] as $type) {
        $posts = get_posts([
            'post_type' => $type,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);
        foreach ($posts as $post) {
            if (get_post_meta($post->ID, FLUENTOR_BLOCK_VARIANT_SOURCE_META, true) !== '') {
                continue;
            }
            $language = (string) get_post_meta($post->ID, FLUENTOR_POST_LANGUAGE_META, true);
            if ($language !== '' && $language !== fluentor_get_default_language()) {
                continue;
            }
            // Unsynced patterns are copied into content on insert; only synced
            // patterns render from the pattern post itself.
            if ($type === 'wp_block' && get_post_meta($post->ID, 'wp_pattern_sync_status', true) === 'unsynced') {
                continue;
            }
            $groups[$type][] = [
                'kind' => $type,
                'key' => (string) $post->ID,
                'title' => $post->post_title !== '' ? $post->post_title : sprintf('#%d', $post->ID),
                'detail' => '',
                'post_id' => (int) $post->ID,
            ];
        }
    }

    return $groups;
}

/**
 * Return a source entity's existing translation for a language.
 *
 * @param string $kind          Entity post type.
 * @param string $key           Template ID ("theme//slug") or post ID.
 * @param string $language_code Language.
 * @return WP_Post|null
 */
function fluentor_get_site_entity_translation_post($kind, $key, $language_code)
{
    if (in_array($kind, ['wp_template', 'wp_template_part'], true)) {
        $parts = explode('//', (string) $key, 2);
        if (count($parts) !== 2) {
            return null;
        }
        return fluentor_find_block_template_variant_post($kind, $parts[0], $parts[1], $language_code);
    }

    $source_id = (int) $key;
    $sibling = $source_id > 0 ? (int) fluentor_get_translated_post_id($source_id, $language_code) : 0;
    if ($sibling > 0 && $sibling !== $source_id && get_post_type($sibling) === $kind) {
        return get_post($sibling);
    }
    return null;
}

/**
 * Return the Site Editor (or post editor) URL for a block entity post.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function fluentor_get_site_entity_edit_url($post)
{
    if (in_array($post->post_type, ['wp_template', 'wp_template_part'], true)) {
        $terms = wp_get_post_terms($post->ID, 'wp_theme', ['fields' => 'names']);
        $theme = !is_wp_error($terms) && !empty($terms) ? (string) $terms[0] : get_stylesheet();
        return add_query_arg([
            'postType' => $post->post_type,
            'postId' => rawurlencode($theme . '//' . $post->post_name),
            'canvas' => 'edit',
        ], admin_url('site-editor.php'));
    }
    if ($post->post_type === 'wp_navigation' && function_exists('wp_is_block_theme') && wp_is_block_theme()) {
        return add_query_arg(['postType' => 'wp_navigation', 'postId' => $post->ID, 'canvas' => 'edit'], admin_url('site-editor.php'));
    }
    return (string) get_edit_post_link($post->ID, 'raw');
}

/**
 * Create or update the translation of a block entity.
 *
 * @param string $kind          Entity post type.
 * @param string $key           Template ID ("theme//slug") or post ID.
 * @param string $language_code Target language.
 * @param string $mode          translate|copy.
 * @return int|WP_Error Translation post ID.
 */
function fluentor_create_site_entity_translation($kind, $key, $language_code, $mode = 'translate')
{
    if (!in_array($kind, fluentor_get_translatable_block_entity_types(), true)) {
        return new WP_Error('fluentor_invalid_kind', __('Unsupported item type.', 'fluentor'));
    }
    $default_language = fluentor_get_default_language();
    if (!fluentor_language_exists($language_code) || $language_code === $default_language) {
        return new WP_Error('fluentor_invalid_language', __('Choose a language other than the default language.', 'fluentor'));
    }
    $language = fluentor_get_language($language_code);
    $language_label = $language ? fluentor_get_language_display_name($language) : $language_code;

    // Load the source.
    $source_post = null;
    if (in_array($kind, ['wp_template', 'wp_template_part'], true)) {
        $template = get_block_template((string) $key, $kind);
        if (!$template instanceof WP_Block_Template || fluentor_parse_block_template_variant_slug($template->slug)) {
            return new WP_Error('fluentor_missing_source', __('The source template could not be found.', 'fluentor'));
        }
        $source = [
            'title' => $template->title !== '' ? (string) $template->title : (string) $template->slug,
            'content' => (string) $template->content,
            'excerpt' => (string) $template->description,
            'slug' => (string) $template->slug,
            'theme' => (string) $template->theme,
            'area' => isset($template->area) ? (string) $template->area : '',
        ];
    } else {
        $source_post = get_post((int) $key);
        if (!$source_post instanceof WP_Post || $source_post->post_type !== $kind) {
            return new WP_Error('fluentor_missing_source', __('The source item could not be found.', 'fluentor'));
        }
        $source = [
            'title' => (string) $source_post->post_title,
            'content' => (string) $source_post->post_content,
            'excerpt' => (string) $source_post->post_excerpt,
        ];
    }

    // Translate, or copy as-is for manual translation.
    $content = $source['content'];
    $title = $source['title'];
    if ($mode === 'translate') {
        try {
            $content = fluentor_translate_block_markup($source['content'], $default_language, $language_code, ['scope' => 'site_entity', 'entity_kind' => $kind]);
            $translated_title = fluentor_translate_text_items([['id' => 'title', 'value' => $source['title']]], $default_language, $language_code, ['scope' => 'site_entity_title']);
            if (!empty($translated_title['title'])) {
                $title = (string) $translated_title['title'];
            }
        } catch (Exception $exception) {
            return new WP_Error('fluentor_translation_failed', $exception->getMessage());
        }
    }

    $existing = fluentor_get_site_entity_translation_post($kind, $key, $language_code);
    $postarr = [
        'post_type' => $kind,
        'post_status' => 'publish',
        'post_content' => $content,
        'post_excerpt' => $source['excerpt'],
    ];
    if (in_array($kind, ['wp_template', 'wp_template_part'], true)) {
        // Templates keep a recognizable title in the Site Editor lists.
        $postarr['post_title'] = sprintf('%1$s (%2$s)', $source['title'], $language_label);
        $postarr['post_name'] = fluentor_get_block_template_variant_slug($source['slug'], $language_code);
    } else {
        $postarr['post_title'] = $title;
    }

    if ($existing) {
        $postarr['ID'] = $existing->ID;
        $post_id = wp_update_post(wp_slash($postarr), true);
    } else {
        $post_id = wp_insert_post(wp_slash($postarr), true);
    }
    if (is_wp_error($post_id)) {
        return $post_id;
    }
    $post_id = (int) $post_id;

    if (in_array($kind, ['wp_template', 'wp_template_part'], true)) {
        wp_set_object_terms($post_id, $source['theme'], 'wp_theme');
        if ($kind === 'wp_template_part' && $source['area'] !== '') {
            wp_set_object_terms($post_id, $source['area'], 'wp_template_part_area');
        }
        update_post_meta($post_id, FLUENTOR_BLOCK_VARIANT_SOURCE_META, $source['theme'] . '//' . $source['slug']);
        fluentor_set_post_language($post_id, $language_code);
        // The source may itself be a post (customized in the Site Editor); tag
        // it with the default language so lists and the outdated check agree.
        $source_post_id = isset($template) && $template instanceof WP_Block_Template ? (int) $template->wp_id : 0;
        if ($source_post_id > 0 && (string) get_post_meta($source_post_id, FLUENTOR_POST_LANGUAGE_META, true) === '') {
            fluentor_set_post_language($source_post_id, $default_language);
        }
    } else {
        if ($kind === 'wp_block') {
            $sync_status = get_post_meta($source_post->ID, 'wp_pattern_sync_status', true);
            if ($sync_status !== '') {
                update_post_meta($post_id, 'wp_pattern_sync_status', $sync_status);
            }
            $categories = wp_get_post_terms($source_post->ID, 'wp_pattern_category', ['fields' => 'ids']);
            if (!is_wp_error($categories) && !empty($categories)) {
                wp_set_object_terms($post_id, array_map('intval', $categories), 'wp_pattern_category');
            }
        }
        $source_language = (string) get_post_meta($source_post->ID, FLUENTOR_POST_LANGUAGE_META, true);
        if ($source_language === '') {
            fluentor_set_post_language($source_post->ID, $default_language);
        }
        $translations = fluentor_get_post_translations($source_post->ID, true);
        $translations[$default_language] = (int) $source_post->ID;
        $translations[$language_code] = $post_id;
        fluentor_link_post_translations($translations);
    }

    update_post_meta($post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META, $default_language);
    delete_post_meta($post_id, FLUENTOR_TRANSLATION_OUTDATED_META);

    fluentor_add_debug_log('Created block entity translation.', 'INFO', [
        'kind' => $kind,
        'source' => (string) $key,
        'language' => $language_code,
        'mode' => $mode,
        'translation_id' => $post_id,
    ]);

    return $post_id;
}

/**
 * admin-post handler: Translate / Copy one entity into one language.
 *
 * @return void
 */
function fluentor_handle_site_entity_translation_request()
{
    if (!current_user_can('edit_theme_options')) {
        wp_die(esc_html__('You do not have permission to manage site templates.', 'fluentor'), '', ['response' => 403]);
    }
    check_admin_referer('fluentor_translate_site_entity');

    $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : '';
    $key = isset($_POST['entity']) ? sanitize_text_field(wp_unslash($_POST['entity'])) : '';
    $language_code = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    $mode = isset($_POST['mode']) && sanitize_key(wp_unslash($_POST['mode'])) === 'copy' ? 'copy' : 'translate';

    $result = fluentor_create_site_entity_translation($kind, $key, $language_code, $mode);

    $args = ['page' => fluentor_get_site_templates_page_slug()];
    if (is_wp_error($result)) {
        $args['fluentor_site_error'] = rawurlencode(substr($result->get_error_message(), 0, 300));
    } else {
        $args['fluentor_site_done'] = (int) $result;
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}
add_action('admin_post_fluentor_translate_site_entity', 'fluentor_handle_site_entity_translation_request');

/**
 * Render the Site Templates screen.
 *
 * @return void
 */
function fluentor_render_site_templates_page()
{
    if (!current_user_can('edit_theme_options')) {
        return;
    }

    $default_language = fluentor_get_default_language();
    $languages = array_values(array_filter(fluentor_get_languages(), static function ($language) use ($default_language) {
        return $language['code'] !== $default_language;
    }));
    $groups = fluentor_get_site_template_source_entities();
    $labels = [
        'wp_template_part' => __('Template parts', 'fluentor'),
        'wp_template' => __('Templates', 'fluentor'),
        'wp_navigation' => __('Navigation menus', 'fluentor'),
        'wp_block' => __('Synced patterns', 'fluentor'),
    ];

    echo '<div class="wrap fluentor-site-templates">';
    echo '<h1>' . esc_html__('Site Templates', 'fluentor') . '</h1>';
    echo '<p>' . esc_html__('Give each language its own header, footer, page templates, navigation menus and synced patterns. Visitors see the version for their language; the default language always uses the originals. Translations open in the Site Editor like any other template.', 'fluentor') . '</p>';

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only result flags set by the nonce-checked handler's redirect.
    if (isset($_GET['fluentor_site_done'])) {
        $done_post = get_post(absint(wp_unslash($_GET['fluentor_site_done'])));
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Translation saved.', 'fluentor');
        if ($done_post) {
            echo ' <a href="' . esc_url(fluentor_get_site_entity_edit_url($done_post)) . '">' . esc_html__('Review it in the editor', 'fluentor') . '</a>';
        }
        echo '</p></div>';
    }
    if (isset($_GET['fluentor_site_error'])) {
        echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode(sanitize_text_field(wp_unslash($_GET['fluentor_site_error'])))) . '</p></div>';
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    if (empty($languages)) {
        echo '<div class="notice notice-info inline"><p>' . esc_html__('Add a second language in Multilingual Settings to translate site templates.', 'fluentor') . '</p></div></div>';
        return;
    }
    if (!function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
        echo '<div class="notice notice-info inline"><p>' . esc_html__('The active theme is a classic theme, so it has no block templates. Navigation menus and synced patterns can still be translated below.', 'fluentor') . '</p></div>';
    }

    foreach ($groups as $kind => $entities) {
        if (empty($entities)) {
            continue;
        }
        echo '<h2>' . esc_html($labels[$kind]) . '</h2>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Item', 'fluentor') . '</th>';
        foreach ($languages as $language) {
            echo '<th>' . esc_html(fluentor_get_language_display_name($language)) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($entities as $entity) {
            echo '<tr><td><strong>' . esc_html($entity['title']) . '</strong>';
            if ($entity['detail'] !== '') {
                echo '<br><span class="description">' . esc_html($entity['detail']) . '</span>';
            }
            echo '</td>';

            foreach ($languages as $language) {
                $translation = fluentor_get_site_entity_translation_post($entity['kind'], $entity['key'], $language['code']);
                echo '<td>';
                if ($translation) {
                    $outdated = (bool) get_post_meta($translation->ID, FLUENTOR_TRANSLATION_OUTDATED_META, true);
                    echo $outdated
                        ? '<span class="dashicons dashicons-warning" style="color:#dba617"></span> ' . esc_html__('Outdated', 'fluentor')
                        : '<span class="dashicons dashicons-yes-alt" style="color:#00a32a"></span> ' . esc_html__('Translated', 'fluentor');
                    echo ' · <a href="' . esc_url(fluentor_get_site_entity_edit_url($translation)) . '">' . esc_html__('Edit', 'fluentor') . '</a><br>';
                    fluentor_render_site_entity_action_form($entity, $language['code'], 'translate', __('Re-translate', 'fluentor'));
                } else {
                    echo '<span class="description">' . esc_html__('Not translated', 'fluentor') . '</span><br>';
                    fluentor_render_site_entity_action_form($entity, $language['code'], 'translate', __('Translate', 'fluentor'));
                    fluentor_render_site_entity_action_form($entity, $language['code'], 'copy', __('Copy', 'fluentor'));
                }
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    echo '<p class="description" style="margin-top:16px;">' . esc_html__('Translate uses your AI provider. Copy creates the translation with the original content so you can translate it by hand in the editor. Re-translating replaces manual edits.', 'fluentor') . '</p>';
    echo '</div>';
}

/**
 * Render one Translate / Copy button as a small nonce-protected form.
 *
 * @param array  $entity        Entity row.
 * @param string $language_code Target language.
 * @param string $mode          translate|copy.
 * @param string $label         Button label.
 * @return void
 */
function fluentor_render_site_entity_action_form(array $entity, $language_code, $mode, $label)
{
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:4px 6px 0 0;">';
    wp_nonce_field('fluentor_translate_site_entity');
    echo '<input type="hidden" name="action" value="fluentor_translate_site_entity">';
    echo '<input type="hidden" name="kind" value="' . esc_attr($entity['kind']) . '">';
    echo '<input type="hidden" name="entity" value="' . esc_attr($entity['key']) . '">';
    echo '<input type="hidden" name="language" value="' . esc_attr($language_code) . '">';
    echo '<input type="hidden" name="mode" value="' . esc_attr($mode) . '">';
    $confirm = $mode === 'translate' && $label === __('Re-translate', 'fluentor')
        ? ' onclick="return confirm(\'' . esc_js(__('Replace this translation, including any manual edits?', 'fluentor')) . '\');"'
        : '';
    echo '<button type="submit" class="button ' . ($mode === 'translate' ? 'button-primary' : 'button-secondary') . ' button-small"' . $confirm . '>' . esc_html($label) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $confirm is built from esc_js() output.
    echo '</form>';
}
