<?php

/**
 * Translation page renderer and preview payload HTML
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the display label for one post type in the Content type filter.
 *
 * Gives Elementor's internal elementor_library post type a friendly, explicit
 * label instead of relying on Elementor's registered singular name (which often
 * resolves to a bare "Template").
 *
 * @param string $post_type Post type slug.
 * @return string
 */
function fluentor_get_post_type_filter_label($post_type)
{
    $post_type = sanitize_key((string) $post_type);
    if ($post_type === 'elementor_library') {
        return __('Elementor Templates', 'fluentor');
    }

    $object = get_post_type_object($post_type);
    if ($object && !empty($object->labels->singular_name)) {
        return (string) $object->labels->singular_name;
    }

    return ucfirst($post_type);
}


/**
 * Render a structured match entry into admin HTML.
 *
 * @param array $match Match entry data.
 * @return string
 */
function fluentor_render_match_block(array $match)
{
    $before = isset($match['before']) ? (string) $match['before'] : '';
    $after = isset($match['after']) ? (string) $match['after'] : '';
    $changed = !empty($match['changed']);
    $note = isset($match['note']) ? (string) $match['note'] : '';

    if ($changed) {
        return '<mark class="search-highlight">' . esc_html($before) . '</mark><br><span class="match-arrow" aria-hidden="true">⬇️</span><br><mark class="replace-highlight">' . esc_html($after) . '</mark>';
    }

    return '<mark class="search-highlight">' . esc_html($before) . '</mark>' . ($note !== '' ? ' <span class="match-note">(' . esc_html($note) . ')</span>' : '');
}


/**
 * Render the translation page and handle preview/apply actions.
 *
 * @return void
 */
function fluentor_render_translation_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'fluentor'));
    }

    $settings = fluentor_get_multilingual_settings();
    $messages = [];
    $preview_payloads = [];
    $source_language = isset($_POST['source_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['source_language']))) : (isset($_GET['source_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_GET['source_language']))) : fluentor_get_default_language());
    $selected_post_ids = [];
    if (isset($_POST['selected_posts'])) {
        $selected_post_ids = array_values(array_filter(array_map('intval', (array) wp_unslash($_POST['selected_posts']))));
    } elseif (!empty($_GET['selected_posts'])) {
        $selected_post_ids = array_values(array_filter(array_map('intval', explode(',', sanitize_text_field(wp_unslash($_GET['selected_posts']))))));
    }
    $target_languages = isset($_POST['target_languages']) ? array_values(array_filter(array_map('fluentor_resolve_language_code', array_map('sanitize_text_field', (array) wp_unslash($_POST['target_languages']))))) : [];
    $content_type_filter = isset($_POST['content_type_filter']) ? sanitize_key(wp_unslash($_POST['content_type_filter'])) : (isset($_GET['content_type_filter']) ? sanitize_key(wp_unslash($_GET['content_type_filter'])) : '');
    $translation_target = isset($_POST['translation_target']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['translation_target']))) : (isset($_GET['translation_target']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_GET['translation_target']))) : '');
    if ($translation_target !== '' && !fluentor_language_exists($translation_target)) {
        $translation_target = '';
    }
    if ($translation_target === '') {
        // Default the results view to the first non-source language so the table
        // shows one clean Translation column instead of every existing translation.
        foreach ($settings['languages'] as $language) {
            if ($language['code'] === $source_language) {
                continue;
            }
            $translation_target = $language['code'];
            break;
        }
    }
    $translation_target_row = $translation_target !== '' ? fluentor_get_language($translation_target) : null;
    $action = isset($_POST['fluentor_translation_action']) ? sanitize_key(wp_unslash($_POST['fluentor_translation_action'])) : '';
    $enabled_post_types = fluentor_get_multilingual_post_types();
    $preflight = fluentor_get_translation_batch_preflight($selected_post_ids, $target_languages);

    if ($content_type_filter !== '' && !in_array($content_type_filter, $enabled_post_types, true)) {
        $content_type_filter = '';
    }

    if (!fluentor_language_exists($source_language)) {
        $source_language = fluentor_get_default_language();
    }

    if ($action && (!isset($_POST['fluentor_translation_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_translation_nonce'])), 'fluentor_translation_action'))) {
        $messages[] = ['type' => 'error', 'text' => __('Security check failed.', 'fluentor')];
        $action = '';
    }

    if (!empty($_GET['bulk_translate'])) {
        $messages[] = ['type' => 'success', 'text' => __('Selected posts were loaded from the list-table bulk action. Choose the target language and run the translation.', 'fluentor')];
    }

    if ($action && empty($selected_post_ids)) {
        $messages[] = ['type' => 'warning', 'text' => __('Select at least one source post.', 'fluentor')];
    }

    if ($action && empty($target_languages)) {
        $messages[] = ['type' => 'warning', 'text' => __('Select at least one target language.', 'fluentor')];
    }

    if ($action === 'preview' && empty($messages)) {
        foreach ($selected_post_ids as $post_id) {
            foreach ($target_languages as $target_language) {
                if ($target_language === $source_language) {
                    continue;
                }

                try {
                    $preview_payloads[] = fluentor_prepare_post_translation_preview($post_id, $target_language);
                } catch (Exception $exception) {
                    /* translators: 1: post ID, 2: target language, 3: error message */
                    $messages[] = ['type' => 'error', 'text' => sprintf(__('Preview failed for post %1$d -> %2$s: %3$s', 'fluentor'), $post_id, esc_html($target_language), esc_html($exception->getMessage()))];
                }
            }
        }
    } elseif ($action === 'apply' && empty($messages)) {
        foreach ($selected_post_ids as $post_id) {
            foreach ($target_languages as $target_language) {
                if ($target_language === $source_language) {
                    continue;
                }

                try {
                    $preview = fluentor_prepare_post_translation_preview($post_id, $target_language);
                    $result = fluentor_apply_post_translation_preview($preview);
                    /* translators: 1: post ID, 2: target language, 3: new draft post ID */
                    $messages[] = ['type' => 'success', 'text' => sprintf(__('Translated post %1$d into %2$s as draft post %3$d.', 'fluentor'), $post_id, esc_html($target_language), $result['target_post_id'])];
                } catch (Exception $exception) {
                    /* translators: 1: post ID, 2: target language, 3: error message */
                    $messages[] = ['type' => 'error', 'text' => sprintf(__('Translation failed for post %1$d -> %2$s: %3$s', 'fluentor'), $post_id, esc_html($target_language), esc_html($exception->getMessage()))];
                }
            }
        }
    }

    $candidates = fluentor_get_translation_candidates($source_language, $content_type_filter);
    if (!empty($selected_post_ids)) {
        $candidate_index = [];
        foreach ($candidates as $candidate) {
            if ($candidate instanceof WP_Post) {
                $candidate_index[$candidate->ID] = $candidate;
            }
        }

        foreach ($selected_post_ids as $selected_post_id) {
            if (isset($candidate_index[$selected_post_id])) {
                continue;
            }

            $selected_post = get_post($selected_post_id);
            if (
                $selected_post instanceof WP_Post
                && fluentor_get_post_language($selected_post_id) === $source_language
                && ($content_type_filter === '' || $selected_post->post_type === $content_type_filter)
            ) {
                $candidate_index[$selected_post_id] = $selected_post;
            }
        }

        $candidates = array_values($candidate_index);
    }
    $jobs = fluentor_get_recent_translation_jobs(15);
    $incomplete_jobs = function_exists('fluentor_get_incomplete_translation_jobs') ? fluentor_get_incomplete_translation_jobs(100) : [];
?>
    <div class="wrap fluentor-wrap">
        <h1><?php esc_html_e('AI Translation', 'fluentor'); ?></h1>
        <div id="fluentor-admin-notices"><?php fluentor_render_admin_notices($messages); ?></div>
        <div class="fluentor-page-loading-overlay" id="fluentor-translation-batch-loading" hidden>
            <div class="fluentor-page-loading-card" role="status" aria-live="polite">
                <h2><?php esc_html_e('Translation in Progress', 'fluentor'); ?></h2>
                <p id="fluentor-translation-batch-loading-text"><?php esc_html_e('The selected content is being processed now. Please give it a moment and keep this page open until the response returns.', 'fluentor'); ?></p>
                <p class="description" id="fluentor-translation-batch-loading-progress"></p>
            </div>
        </div>
        <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=' . (function_exists('fluentor_get_translation_page_slug') ? fluentor_get_translation_page_slug() : 'fluentor-ai-translation'))); ?>" id="fluentor-translation-batch-form">
            <?php wp_nonce_field('fluentor_translation_action', 'fluentor_translation_nonce'); ?>
            <input type="hidden" name="fluentor_translation_action" id="fluentor-translation-action" value="">
            <div class="fluentor-layout">
                <div class="fluentor-main-content">
                    <div class="postbox fluentor-section">
                        <h2 class="hndle"><span><?php esc_html_e('Translation Batch', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <table class="form-table">
                                <tr>
                                    <th><label for="fluentor-source-language"><?php esc_html_e('Source language', 'fluentor'); ?></label></th>
                                    <td>
                                        <select id="fluentor-source-language" name="source_language" class="fluentor-compact-select">
                                            <?php foreach ($settings['languages'] as $language): ?>
                                                <?php $language_label = trim(fluentor_get_flag_emoji($language['flag']) . ' ' . fluentor_get_language_display_name($language) . ' (' . $language['code'] . ')'); ?>
                                                <option value="<?php echo esc_attr($language['code']); ?>" <?php selected($source_language, $language['code']); ?>><?php echo esc_html($language_label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php esc_html_e('Target languages', 'fluentor'); ?></th>
                                    <td>
                                        <div class="fluentor-multiselect" id="fluentor-target-languages-multiselect" data-empty-label="<?php esc_attr_e('Select target languages…', 'fluentor'); ?>">
                                            <button type="button" class="fluentor-multiselect-toggle" aria-haspopup="listbox" aria-expanded="false">
                                                <span class="fluentor-multiselect-value"></span>
                                                <span class="fluentor-multiselect-caret" aria-hidden="true"></span>
                                            </button>
                                            <div class="fluentor-multiselect-popover" hidden>
                                                <?php foreach ($settings['languages'] as $language): ?>
                                                    <?php if ($language['code'] === $source_language) {
                                                        continue;
                                                    } ?>
                                                    <?php $language_label = trim(fluentor_get_flag_emoji($language['flag']) . ' ' . fluentor_get_language_display_name($language) . ' (' . $language['code'] . ')'); ?>
                                                    <label class="fluentor-multiselect-option">
                                                        <input type="checkbox" name="target_languages[]" value="<?php echo esc_attr($language['code']); ?>" <?php checked(in_array($language['code'], $target_languages, true)); ?>>
                                                        <span><?php echo esc_html($language_label); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <th><label for="fluentor-content-type-filter"><?php esc_html_e('Content type', 'fluentor'); ?></label></th>
                                    <td>
                                        <select id="fluentor-content-type-filter" name="content_type_filter" class="fluentor-compact-select">
                                            <option value=""><?php esc_html_e('All enabled content types', 'fluentor'); ?></option>
                                            <?php foreach ($enabled_post_types as $post_type): ?>
                                                <option value="<?php echo esc_attr($post_type); ?>" <?php selected($content_type_filter, $post_type); ?>>
                                                    <?php echo esc_html(fluentor_get_post_type_filter_label($post_type)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p class="description"><?php esc_html_e('Choose one type of content to narrow the list below, or leave it as “All enabled content types” to see everything.', 'fluentor'); ?></p>
                                    </td>
                                </tr>
                            </table>
                            <?php if (!empty($selected_post_ids) || !empty($target_languages)): ?>
                                <div class="fluentor-wizard-note fluentor-translation-preflight">
                                    <strong><?php esc_html_e('Translation preflight', 'fluentor'); ?></strong>
                                    <p>
                                        <?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: 1: number of translation pairs, 2: number of text items, 3: total character count, 4: largest field character count */
                                                __('%1$d translation pair(s), %2$d text item(s), about %3$s characters, largest field %4$s characters.', 'fluentor'),
                                                (int) $preflight['pair_count'],
                                                (int) $preflight['item_count'],
                                                number_format_i18n((int) $preflight['char_count']),
                                                number_format_i18n((int) $preflight['largest_item_chars'])
                                            )
                                        );
                                        ?>
                                    </p>
                                    <?php if (!empty($preflight['supports_accordion'])): ?>
                                        <p class="description"><?php esc_html_e('Accordion / FAQ content was detected in the selected source content and is included in translation support.', 'fluentor'); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($preflight['requires_segmentation'])): ?>
                                        <p class="description"><?php esc_html_e('One or more fields are large enough to require internal segmentation before translation.', 'fluentor'); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($preflight['requires_background'])): ?>
                                        <p class="description"><?php esc_html_e('This is a large batch. The plugin will process it through queued AJAX requests instead of one blocking page request.', 'fluentor'); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="postbox fluentor-section" id="fluentor-results-panel">
                        <h2 class="hndle"><span><?php esc_html_e('Content ready to translate', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <?php if (empty($candidates)): ?>
                                <p><em><?php esc_html_e('No source posts found for the selected language and enabled post types.', 'fluentor'); ?></em></p>
                            <?php else: ?>
                                <div class="fluentor-results-toolbar">
                                    <label for="fluentor-translation-target-filter"><?php esc_html_e('Target language', 'fluentor'); ?></label>
                                    <select id="fluentor-translation-target-filter" name="translation_target" class="fluentor-compact-select">
                                        <option value="" <?php selected($translation_target, ''); ?>><?php esc_html_e('All translations', 'fluentor'); ?></option>
                                        <?php foreach ($settings['languages'] as $language): ?>
                                            <?php if ($language['code'] === $source_language) {
                                                continue;
                                            } ?>
                                            <?php $language_label = trim(fluentor_get_flag_emoji($language['flag']) . ' ' . fluentor_get_language_display_name($language) . ' (' . $language['code'] . ')'); ?>
                                            <option value="<?php echo esc_attr($language['code']); ?>" <?php selected($translation_target, $language['code']); ?>><?php echo esc_html($language_label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <table class="widefat striped">
                                    <thead>
                                        <tr>
                                            <th style="width:36px;"><input type="checkbox" id="select-all-results"></th>
                                            <th class="fluentor-col-post"><?php esc_html_e('Post', 'fluentor'); ?></th>
                                            <th><?php esc_html_e('Type', 'fluentor'); ?></th>
                                            <th><?php esc_html_e('Status', 'fluentor'); ?></th>
                                            <?php if ($translation_target_row): ?>
                                                <th class="fluentor-col-translation"><?php echo esc_html(trim(($translation_target_row['flag'] ? fluentor_get_flag_emoji($translation_target_row['flag']) : '') . ' ' . fluentor_get_language_display_name($translation_target_row) . ' (' . $translation_target_row['code'] . ')')); ?></th>
                                            <?php else: ?>
                                                <th class="fluentor-col-translation"><?php esc_html_e('Translations', 'fluentor'); ?></th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($candidates as $candidate): ?>
                                            <tr class="fluentor-preview-item" data-type="<?php echo esc_attr($candidate->post_type); ?>" data-post-id="<?php echo esc_attr((string) $candidate->ID); ?>" data-backup-count="0">
                                                <td><input type="checkbox" class="fluentor-result-checkbox" name="selected_posts[]" value="<?php echo esc_attr($candidate->ID); ?>" <?php checked(in_array($candidate->ID, $selected_post_ids, true)); ?>></td>
                                                <td class="fluentor-col-post">
                                                    <span class="fluentor-post-title" title="<?php echo esc_attr(get_the_title($candidate)); ?>"><?php echo esc_html(get_the_title($candidate)); ?></span>
                                                    <span class="fluentor-post-edit-link"><a href="<?php echo esc_url(get_edit_post_link($candidate->ID)); ?>" target="_blank"><?php esc_html_e('Edit', 'fluentor'); ?></a></span>
                                                </td>
                                                <td><?php echo esc_html($candidate->post_type); ?></td>
                                                <td><?php echo esc_html($candidate->post_status); ?></td>
                                                <td class="fluentor-col-translation" data-target-language="<?php echo esc_attr($translation_target); ?>">
                                                    <?php
                                                    if ($translation_target !== '' && function_exists('fluentor_render_translation_target_cell')) {
                                                        echo fluentor_render_translation_target_cell($candidate->ID, $translation_target); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cell renderer escapes its own output.
                                                    } elseif (function_exists('fluentor_render_translation_summary_cell')) {
                                                        echo fluentor_render_translation_summary_cell($candidate->ID); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cell renderer escapes its own output.
                                                    } else {
                                                        echo esc_html__('—', 'fluentor');
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <div class="fluentor-translation-confirmations" id="fluentor-translation-confirmations" hidden></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($preview_payloads)): ?>
                        <div class="postbox fluentor-section">
                            <h2 class="hndle"><span><?php esc_html_e('Preview Diffs', 'fluentor'); ?></span></h2>
                            <div class="inside">
                                <?php foreach ($preview_payloads as $preview): ?>
                                    <div class="fluentor-translation-preview">
                                        <h3><?php echo esc_html(get_the_title($preview['source_post_id']) . ' -> ' . strtoupper($preview['target_language'])); ?></h3>
                                        <p><strong><?php esc_html_e('Slug', 'fluentor'); ?>:</strong> <code><?php echo esc_html($preview['translated_slug']); ?></code></p>
                                        <p><strong><?php esc_html_e('Total changes', 'fluentor'); ?>:</strong> <?php echo esc_html(number_format_i18n($preview['total_diff_count'])); ?></p>
                                        <?php if (!empty($preview['preflight']['supports_accordion'])): ?>
                                            <p class="description"><?php esc_html_e('Accordion / FAQ content is present in this Elementor page and has been included in the translation preview.', 'fluentor'); ?></p>
                                        <?php endif; ?>
                                        <?php foreach (array_merge($preview['field_diffs'], $preview['custom_field_diffs'], array_slice($preview['elementor_diffs'], 0, 20)) as $diff): ?>
                                            <div class="match-block" style="margin-bottom:12px;">
                                                <p><strong><?php echo esc_html($diff['path']); ?></strong></p>
                                                <?php echo wp_kses_post(fluentor_render_match_block(['before' => $diff['before'], 'after' => $diff['after'], 'changed' => true])); ?>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if (count($preview['elementor_diffs']) > 20): ?>
                                            <p class="description"><?php esc_html_e('Only the first 20 Elementor diffs are shown here.', 'fluentor'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <hr>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="fluentor-sidebar">
                    <div class="postbox" id="fluentor-actions-panel">
                        <h2 class="hndle"><span><?php esc_html_e('Run Translation', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <p class="description"><strong><?php esc_html_e('Preview Selected', 'fluentor'); ?></strong> — <?php esc_html_e('see what the translation looks like, without saving anything.', 'fluentor'); ?></p>
                            <p class="description"><strong><?php esc_html_e('Create / Update Drafts', 'fluentor'); ?></strong> — <?php esc_html_e('actually create the translated pages as drafts you can review and publish.', 'fluentor'); ?></p>
                            <p><button type="submit" class="button button-secondary button-large fluentor-action-button fluentor-translation-submit" data-translation-submit-action="preview"><?php esc_html_e('Preview Selected', 'fluentor'); ?></button></p>
                            <p><button type="submit" class="button button-primary button-large fluentor-action-button fluentor-translation-submit" data-translation-submit-action="apply"><?php esc_html_e('Create / Update Drafts', 'fluentor'); ?></button></p>
                            <p class="description"><?php /* translators: %s: translation provider name */ printf(esc_html__('Active provider: %s', 'fluentor'), esc_html(strtoupper($settings['provider']))); ?></p>
                        </div>
                    </div>

                    <?php if (!empty($incomplete_jobs)): ?>
                        <div class="postbox" id="fluentor-incomplete-jobs-panel">
                            <h2 class="hndle"><span><?php esc_html_e('Incomplete Translations', 'fluentor'); ?></span></h2>
                            <div class="inside">
                                <p class="description">
                                    <?php
                                    /* translators: %d: number of incomplete translation jobs */
                                    printf(esc_html__('%d translation job(s) were left incomplete (for example, the tab was closed mid-batch). Resume them to pick up where you left off.', 'fluentor'), count($incomplete_jobs));
                                    ?>
                                </p>
                                <p>
                                    <button
                                        type="button"
                                        class="button button-primary button-large"
                                        id="fluentor-resume-incomplete-jobs"
                                        data-jobs="<?php echo esc_attr(wp_json_encode(array_map(static function ($job) {
                                                        return [
                                                            'id' => (int) $job['id'],
                                                            'source_post_id' => (int) $job['source_post_id'],
                                                            'target_language' => (string) $job['target_language'],
                                                        ];
                                                    }, $incomplete_jobs))); ?>"><?php esc_html_e('Resume Incomplete Jobs', 'fluentor'); ?></button>
                                </p>
                                <p class="description" id="fluentor-resume-incomplete-status" aria-live="polite"></p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="postbox">
                        <h2 class="hndle"><span><?php esc_html_e('Recent Jobs', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <?php if (empty($jobs)): ?>
                                <p><em><?php esc_html_e('No translation jobs recorded yet.', 'fluentor'); ?></em></p>
                            <?php else: ?>
                                <?php foreach ($jobs as $job): ?>
                                    <div style="padding:8px 0;border-bottom:1px solid #eee;">
                                        <strong>#<?php echo esc_html($job['id']); ?></strong>
                                        <?php echo esc_html($job['source_language'] . ' -> ' . $job['target_language']); ?>
                                        <span class="fluentor-post-status fluentor-post-status-<?php echo esc_attr(sanitize_html_class($job['status'])); ?>"><?php echo esc_html($job['status']); ?></span>
                                        <?php if (!empty($job['source_post_id'])): ?>
                                            <?php /* translators: %d: source post ID */ ?>
                                            <br><small><?php echo esc_html(sprintf(__('Post #%d', 'fluentor'), (int) $job['source_post_id'])); ?></small>
                                        <?php endif; ?>
                                        <br><small><?php echo esc_html($job['created_at']); ?></small>
                                        <?php if (in_array($job['status'], ['failed', 'pending', 'running'], true) && !empty($job['source_post_id']) && !empty($job['target_language'])): ?>
                                            <br>
                                            <button
                                                type="button"
                                                class="button button-small button-link fluentor-retry-job"
                                                data-job-id="<?php echo esc_attr((string) $job['id']); ?>"><?php esc_html_e('Retry', 'fluentor'); ?></button>
                                        <?php endif; ?>
                                        <?php if ($job['status'] === 'failed' && !empty($job['error_message'])): ?>
                                            <br><small class="fluentor-job-error" title="<?php echo esc_attr($job['error_message']); ?>"><?php echo esc_html(wp_trim_words($job['error_message'], 12)); ?></small>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
<?php
}


/**
 * Render preview HTML for one translation preview payload.
 *
 * @param array $preview Preview payload.
 * @return string
 */
function fluentor_render_translation_preview_payload_html(array $preview)
{
    ob_start();
?>
    <div class="fluentor-translation-preview">
        <h3><?php echo esc_html(get_the_title($preview['source_post_id']) . ' -> ' . strtoupper($preview['target_language'])); ?></h3>
        <p><strong><?php esc_html_e('Slug', 'fluentor'); ?>:</strong> <code><?php echo esc_html($preview['translated_slug']); ?></code></p>
        <p><strong><?php esc_html_e('Total changes', 'fluentor'); ?>:</strong> <?php echo esc_html(number_format_i18n($preview['total_diff_count'])); ?></p>
        <?php if (!empty($preview['preflight']['supports_accordion'])): ?>
            <p class="description"><?php esc_html_e('Accordion / FAQ content is present in this Elementor page and has been included in the translation preview.', 'fluentor'); ?></p>
        <?php endif; ?>
        <?php foreach (array_merge($preview['field_diffs'], $preview['custom_field_diffs'], array_slice($preview['elementor_diffs'], 0, 20)) as $diff): ?>
            <div class="match-block" style="margin-bottom:12px;">
                <p><strong><?php echo esc_html($diff['path']); ?></strong></p>
                <?php echo wp_kses_post(fluentor_render_match_block(['before' => $diff['before'], 'after' => $diff['after'], 'changed' => true])); ?>
            </div>
        <?php endforeach; ?>
        <?php if (count($preview['elementor_diffs']) > 20): ?>
            <p class="description"><?php esc_html_e('Only the first 20 Elementor diffs are shown here.', 'fluentor'); ?></p>
        <?php endif; ?>
    </div>
<?php

    return (string) ob_get_clean();
}
