<?php

/**
 * Polylang bridge page and submission handling
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.

/**
 * Handle bridge page actions.
 *
 * @return void
 */
function fluentor_handle_polylang_bridge_submissions()
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }

    $bridge_page_slug = function_exists('fluentor_get_polylang_bridge_page_slug') ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge';
    $page = isset($_REQUEST['page']) ? sanitize_key(wp_unslash($_REQUEST['page'])) : '';
    if ($page !== $bridge_page_slug) {
        return;
    }

    if (empty($_POST['fluentor_polylang_bridge_action'])) {
        return;
    }

    if (!isset($_POST['fluentor_polylang_bridge_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_polylang_bridge_nonce'])), 'fluentor_polylang_bridge')) {
        return;
    }

    $action = sanitize_key(wp_unslash($_POST['fluentor_polylang_bridge_action']));
    $redirect_url = admin_url('admin.php?page=' . $bridge_page_slug);

    if ($action === 'migrate') {
        $confirmed = !empty($_POST['fluentor_confirm_polylang_migration']);
        if (!$confirmed) {
            wp_safe_redirect(add_query_arg('fluentor_notice', 'polylang_migration_confirmation_required', $redirect_url));
            exit;
        }

        $result = function_exists('fluentor_run_polylang_migration') ? fluentor_run_polylang_migration() : new WP_Error('fluentor_bridge_missing', __('The Polylang bridge runtime is unavailable.', 'fluentor'));
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg([
                'fluentor_notice' => 'polylang_migration_failed',
                'message' => rawurlencode($result->get_error_message()),
            ], $redirect_url));
            exit;
        }

        wp_safe_redirect(add_query_arg('fluentor_notice', 'polylang_migration_complete', $redirect_url));
        exit;
    }

    if ($action === 'switch_to_fluentor_runtime') {
        if (function_exists('fluentor_set_runtime_mode')) {
            fluentor_set_runtime_mode(FLUENTOR_RUNTIME_MODE_FLUENTOR);
        }

        wp_safe_redirect(add_query_arg('fluentor_notice', 'runtime_switched_to_fluentor', $redirect_url));
        exit;
    }
}
add_action('admin_init', 'fluentor_handle_polylang_bridge_submissions', 15);

/**
 * Run the one-way Polylang migration through the bridge page (AJAX).
 *
 * @return void
 */
function fluentor_ajax_polylang_bridge_migrate()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Permission denied.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_polylang_bridge', 'fluentor_polylang_bridge_nonce');

    if (empty($_POST['fluentor_confirm_polylang_migration'])) {
        wp_send_json_error(['message' => __('Confirm the migration before Fluentor copies Polylang language and translation data into its own metadata.', 'fluentor')], 400);
    }

    $result = function_exists('fluentor_run_polylang_migration') ? fluentor_run_polylang_migration() : new WP_Error('fluentor_bridge_missing', __('The Polylang bridge runtime is unavailable.', 'fluentor'));
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 500);
    }

    wp_send_json_success([
        'message' => __('Migration complete. Polylang language and translation data was copied into Fluentor metadata.', 'fluentor'),
        'result' => $result,
    ]);
}
add_action('wp_ajax_fluentor_polylang_bridge_migrate', 'fluentor_ajax_polylang_bridge_migrate');

/**
 * Switch Fluentor to its native runtime (AJAX).
 *
 * @return void
 */
function fluentor_ajax_polylang_bridge_switch_runtime()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Permission denied.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_polylang_bridge', 'fluentor_polylang_bridge_nonce');

    if (function_exists('fluentor_set_runtime_mode')) {
        fluentor_set_runtime_mode(FLUENTOR_RUNTIME_MODE_FLUENTOR);
    }

    wp_send_json_success(['message' => __('Fluentor was switched to its native runtime mode.', 'fluentor')]);
}
add_action('wp_ajax_fluentor_polylang_bridge_switch_runtime', 'fluentor_ajax_polylang_bridge_switch_runtime');

/**
 * Return localized strings for the Polylang bridge UI scripts.
 *
 * @return array
 */
function fluentor_get_polylang_bridge_js_vars()
{
    return [
        'bridge_migrating' => __('Migration in progress…', 'fluentor'),
        'bridge_confirm_required' => __('Please confirm the migration before Fluentor copies Polylang data into its own metadata.', 'fluentor'),
        'bridge_migration_failed' => __('Migration failed.', 'fluentor'),
        'bridge_migration_done' => __('Migration complete', 'fluentor'),
        /* translators: 1: number of posts, 2: number of post translation groups, 3: number of terms, 4: number of term translation groups */
        'bridge_migration_summary' => __('Copied %1$d post(s), %2$d post translation group(s), %3$d term(s), and %4$d term group(s) into Fluentor metadata.', 'fluentor'),
        'bridge_switching_runtime' => __('Switching to the Fluentor native runtime…', 'fluentor'),
        'bridge_runtime_switched' => __('Fluentor is now running on its native runtime.', 'fluentor'),
        'bridge_runtime_switch_failed' => __('Could not switch the runtime.', 'fluentor'),
    ];
}

/**
 * Render one inline Polylang bridge status banner.
 *
 * Unlike WordPress admin notices, these banners live inside the bridge page
 * layout and carry the Fluentor visual style.
 *
 * @param array $message Message payload with 'type' and 'text'.
 * @return void
 */
function fluentor_render_polylang_bridge_status(array $message)
{
    $type = isset($message['type']) ? (string) $message['type'] : 'info';
    if (!in_array($type, ['success', 'error', 'warning', 'info', 'loading'], true)) {
        $type = 'info';
    }
    $text = isset($message['text']) ? (string) $message['text'] : '';
?>
    <div class="fluentor-bridge-status is-<?php echo esc_attr($type); ?>" role="status">
        <span class="fluentor-bridge-status-icon" aria-hidden="true"></span>
        <span class="fluentor-bridge-status-text"><?php echo wp_kses_post($text); ?></span>
    </div>
<?php
}



/**
 * Render the Polylang bridge page.
 *
 * @return void
 */
function fluentor_render_polylang_bridge_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'fluentor'));
    }

    $messages = [];
    $runtime_mode = function_exists('fluentor_get_runtime_mode') ? fluentor_get_runtime_mode() : FLUENTOR_RUNTIME_MODE_FLUENTOR;
    $audit = function_exists('fluentor_get_polylang_translation_audit') ? fluentor_get_polylang_translation_audit() : ['detected' => false];
    $migration_status = function_exists('fluentor_get_polylang_migration_status') ? fluentor_get_polylang_migration_status() : [];
    $polylang_plugin_basename = function_exists('fluentor_get_polylang_plugin_basename') ? fluentor_get_polylang_plugin_basename() : '';
    $language_count = count(isset($audit['languages']) ? (array) $audit['languages'] : []);
    $translated_post_count = isset($audit['totals']['posts_with_language']) ? (int) $audit['totals']['posts_with_language'] : 0;
    $post_group_count = isset($audit['totals']['post_translation_groups']) ? (int) $audit['totals']['post_translation_groups'] : 0;
    $translated_term_count = isset($audit['totals']['terms_with_language']) ? (int) $audit['totals']['terms_with_language'] : 0;
    $term_group_count = isset($audit['totals']['term_translation_groups']) ? (int) $audit['totals']['term_translation_groups'] : 0;
    $default_language_code = isset($audit['default_language']) ? sanitize_key((string) $audit['default_language']) : '';

    $notice = isset($_GET['fluentor_notice']) ? sanitize_key(wp_unslash($_GET['fluentor_notice'])) : '';
    if ($notice === 'polylang_migration_confirmation_required') {
        $messages[] = ['type' => 'warning', 'text' => __('Confirm the migration before Fluentor copies Polylang language and translation data into its own metadata.', 'fluentor')];
    } elseif ($notice === 'polylang_migration_complete') {
        $messages[] = ['type' => 'success', 'text' => __('Polylang data was copied into Fluentor successfully. Review a few translated posts, then you can deactivate Polylang when you are satisfied.', 'fluentor')];
    } elseif ($notice === 'polylang_migration_failed') {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Value is unslashed, decoded and sanitized via sanitize_text_field(); the sniff cannot trace rawurldecode().
        $message = isset($_GET['message']) ? sanitize_text_field(rawurldecode((string) wp_unslash($_GET['message']))) : __('Unknown migration error.', 'fluentor');
        /* translators: %s: migration error message */
        $messages[] = ['type' => 'error', 'text' => sprintf(__('Migration failed: %s', 'fluentor'), esc_html($message))];
    } elseif ($notice === 'runtime_switched_to_fluentor') {
        $messages[] = ['type' => 'success', 'text' => __('Fluentor was switched to its native runtime mode.', 'fluentor')];
    }

    if (empty($audit['detected'])) {
        $messages[] = ['type' => 'warning', 'text' => __('Polylang was not detected. Fluentor is running on its own multilingual runtime.', 'fluentor')];
    } elseif ($runtime_mode === FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE) {
        $messages[] = ['type' => 'info', 'text' => __('Bridge mode is active. Fluentor reads languages and translation relationships from Polylang while keeping Fluentor’s own frontend routing disabled.', 'fluentor')];
    }

    // Pick a translated post type to point the “review” next step at.
    $review_post_type = 'post';
    $polylang_post_types = function_exists('fluentor_get_polylang_post_types') ? fluentor_get_polylang_post_types() : [];
    if (empty($polylang_post_types) && !empty($migration_status['audit']['post_types']) && is_array($migration_status['audit']['post_types'])) {
        $polylang_post_types = array_keys($migration_status['audit']['post_types']);
    }
    if (!empty($polylang_post_types)) {
        $review_post_type = (string) $polylang_post_types[0];
    }
    $review_posts_url = admin_url('edit.php?post_type=' . rawurlencode($review_post_type));
    $migration_completed_at = !empty($migration_status['completed_at']) ? (string) $migration_status['completed_at'] : '';
?>
    <div class="wrap fluentor-wrap">
        <h1><?php esc_html_e('Polylang Bridge', 'fluentor'); ?></h1>
        <?php if (!empty($messages)): ?>
            <div class="fluentor-bridge-status-stack" id="fluentor-bridge-page-status">
                <?php foreach ($messages as $message): ?>
                    <?php fluentor_render_polylang_bridge_status($message); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="fluentor-layout fluentor-bridge-layout">
            <div class="fluentor-main-content">
                <div class="postbox fluentor-section fluentor-bridge-actions-panel" id="fluentor-bridge-actions">
                    <h2 class="hndle"><span><?php esc_html_e('Actions', 'fluentor'); ?></span></h2>
                    <div class="inside">
                        <div class="fluentor-wizard-note">
                            <strong><?php esc_html_e('Run the one-way migration', 'fluentor'); ?></strong>
                            <p><?php esc_html_e('Copy Polylang language assignments and translation relationships into Fluentor-owned metadata so Fluentor can take over when you deactivate Polylang. Polylang data is never modified or deleted.', 'fluentor'); ?></p>
                        </div>
                        <?php if (!empty($audit['detected'])): ?>
                            <form method="post" id="fluentor-bridge-migrate-form" class="fluentor-bridge-action-form" action="<?php echo esc_url(admin_url('admin.php?page=' . (function_exists('fluentor_get_polylang_bridge_page_slug') ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge'))); ?>">
                                <?php wp_nonce_field('fluentor_polylang_bridge', 'fluentor_polylang_bridge_nonce'); ?>
                                <input type="hidden" name="fluentor_polylang_bridge_action" value="migrate">
                                <div class="fluentor-wizard-option-list">
                                    <p>
                                        <label>
                                            <input type="checkbox" name="fluentor_confirm_polylang_migration" value="1">
                                            <span class="fluentor-option-label-text"><?php esc_html_e('I understand this copies Polylang data one-way into Fluentor and does not modify Polylang.', 'fluentor'); ?></span>
                                        </label>
                                    </p>
                                </div>
                                <div id="fluentor-bridge-migration-status" class="fluentor-bridge-status" role="status" hidden>
                                    <span class="fluentor-bridge-status-icon" aria-hidden="true"></span>
                                    <span class="fluentor-bridge-status-text"></span>
                                </div>
                                <p class="fluentor-bridge-action-submit">
                                    <button type="submit" class="button button-primary button-large"><?php esc_html_e('Run One-Way Migration', 'fluentor'); ?></button>
                                </p>
                            </form>
                            <?php if ($migration_completed_at !== ''): ?>
                                <p class="description"><?php
                                                        /* translators: %s: formatted migration completion date */
                                                        echo esc_html(sprintf(__('Migration last completed on %s. You can run it again to refresh Fluentor metadata from the current Polylang state.', 'fluentor'), mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $migration_completed_at)));
                                                        ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="description"><?php esc_html_e('No bridge action is available because Polylang is not currently detected on this site.', 'fluentor'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="postbox fluentor-section">
                    <h2 class="hndle"><span><?php esc_html_e('Bridge Overview', 'fluentor'); ?></span></h2>
                    <div class="inside">
                        <div class="fluentor-wizard-note fluentor-bridge-hero">
                            <strong><?php esc_html_e('What bridge mode does', 'fluentor'); ?></strong>
                            <p><?php esc_html_e('Fluentor uses Polylang as the live source of truth for languages and translation relationships while keeping Fluentor’s own frontend multilingual routing inactive. This lets you review translation tooling safely before migrating ownership.', 'fluentor'); ?></p>
                        </div>
                        <div class="fluentor-bridge-metrics">
                            <div class="fluentor-bridge-metric">
                                <span class="fluentor-bridge-metric-label"><?php esc_html_e('Runtime mode', 'fluentor'); ?></span>
                                <strong><?php echo esc_html($runtime_mode === FLUENTOR_RUNTIME_MODE_POLYLANG_BRIDGE ? __('Polylang bridge', 'fluentor') : __('Fluentor native', 'fluentor')); ?></strong>
                            </div>
                            <div class="fluentor-bridge-metric">
                                <span class="fluentor-bridge-metric-label"><?php esc_html_e('Polylang detected', 'fluentor'); ?></span>
                                <strong><?php echo !empty($audit['detected']) ? esc_html__('Yes', 'fluentor') : esc_html__('No', 'fluentor'); ?></strong>
                            </div>
                            <div class="fluentor-bridge-metric">
                                <span class="fluentor-bridge-metric-label"><?php esc_html_e('Languages', 'fluentor'); ?></span>
                                <strong><?php echo esc_html(number_format_i18n($language_count)); ?></strong>
                            </div>
                            <div class="fluentor-bridge-metric">
                                <span class="fluentor-bridge-metric-label"><?php esc_html_e('Translated posts', 'fluentor'); ?></span>
                                <strong><?php echo esc_html(number_format_i18n($translated_post_count)); ?></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($audit['detected'])): ?>
                    <div class="postbox fluentor-section">
                        <h2 class="hndle"><span><?php esc_html_e('Migration Audit', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <div class="fluentor-wizard-note">
                                <strong><?php esc_html_e('Detected content snapshot', 'fluentor'); ?></strong>
                                <p>
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: number of languages, 2: number of translated posts, 3: number of translation groups, 4: number of translated terms, 5: number of term groups */
                                            __('Detected %1$d language(s), %2$d translated post(s) across %3$d translation group(s), and %4$d translated term(s) across %5$d term group(s).', 'fluentor'),
                                            $language_count,
                                            $translated_post_count,
                                            $post_group_count,
                                            $translated_term_count,
                                            $term_group_count
                                        )
                                    );
                                    ?>
                                </p>
                            </div>
                            <div class="fluentor-bridge-audit-grid">
                                <div class="fluentor-bridge-audit-card">
                                    <span class="fluentor-bridge-metric-label"><?php esc_html_e('Default language', 'fluentor'); ?></span>
                                    <strong><?php echo esc_html($default_language_code !== '' ? strtoupper($default_language_code) : '—'); ?></strong>
                                </div>
                                <div class="fluentor-bridge-audit-card">
                                    <span class="fluentor-bridge-metric-label"><?php esc_html_e('Post groups', 'fluentor'); ?></span>
                                    <strong><?php echo esc_html(number_format_i18n($post_group_count)); ?></strong>
                                </div>
                                <div class="fluentor-bridge-audit-card">
                                    <span class="fluentor-bridge-metric-label"><?php esc_html_e('Translated terms', 'fluentor'); ?></span>
                                    <strong><?php echo esc_html(number_format_i18n($translated_term_count)); ?></strong>
                                </div>
                                <div class="fluentor-bridge-audit-card">
                                    <span class="fluentor-bridge-metric-label"><?php esc_html_e('Term groups', 'fluentor'); ?></span>
                                    <strong><?php echo esc_html(number_format_i18n($term_group_count)); ?></strong>
                                </div>
                            </div>
                            <table class="widefat striped fluentor-bridge-language-table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Language', 'fluentor'); ?></th>
                                        <th><?php esc_html_e('Locale', 'fluentor'); ?></th>
                                        <th><?php esc_html_e('Code', 'fluentor'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ((array) $audit['languages'] as $language): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo esc_html(isset($language['name']) ? $language['name'] : ''); ?></strong>
                                                <?php if (!empty($default_language_code) && isset($language['code']) && $language['code'] === $default_language_code): ?>
                                                    <span class="fluentor-default-badge"><?php esc_html_e('Default', 'fluentor'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo esc_html(isset($language['locale']) ? $language['locale'] : ''); ?></td>
                                            <td><?php echo esc_html(isset($language['code']) ? $language['code'] : ''); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="description"><?php esc_html_e('The migration is one-way: Fluentor copies the current Polylang language map into Fluentor-owned metadata and settings. It does not modify or delete Polylang data.', 'fluentor'); ?></p>
                        </div>
                    </div>

                    <div class="postbox fluentor-section" id="fluentor-bridge-next-steps" <?php echo $migration_completed_at === '' ? ' hidden' : ''; ?>>
                        <h2 class="hndle"><span><?php esc_html_e('Next Steps', 'fluentor'); ?></span></h2>
                        <div class="inside">
                            <div class="fluentor-wizard-note">
                                <strong><?php esc_html_e('Migration complete — finish the hand-off', 'fluentor'); ?></strong>
                                <p><?php esc_html_e('Fluentor now owns a copy of the Polylang language map. Follow these steps to verify it and hand ownership over.', 'fluentor'); ?></p>
                            </div>
                            <ol class="fluentor-bridge-next-steps">
                                <li>
                                    <strong><?php esc_html_e('Review translated content', 'fluentor'); ?></strong>
                                    <p><?php esc_html_e('Open a few posts in each language and confirm their language assignments and translations look correct.', 'fluentor'); ?></p>
                                    <p class="fluentor-bridge-next-step-actions">
                                        <a class="button button-primary" href="<?php echo esc_url($review_posts_url); ?>"><?php esc_html_e('Review translated posts', 'fluentor'); ?></a>
                                    </p>
                                </li>
                                <li>
                                    <strong><?php esc_html_e('Verify Elementor templates', 'fluentor'); ?></strong>
                                    <p><?php esc_html_e('Check that Elementor templates and theme conditions still render correctly in every language before you hand ownership over.', 'fluentor'); ?></p>
                                </li>
                                <li>
                                    <strong><?php esc_html_e('Deactivate Polylang', 'fluentor'); ?></strong>
                                    <p><?php esc_html_e('Once everything looks right, deactivate Polylang. Fluentor automatically falls back to its native multilingual runtime.', 'fluentor'); ?></p>
                                    <?php if ($polylang_plugin_basename !== ''): ?>
                                        <p class="fluentor-bridge-next-step-actions">
                                            <a class="button button-secondary" href="<?php echo esc_url(admin_url('plugins.php')); ?>"><?php esc_html_e('Go to Plugins', 'fluentor'); ?></a>
                                        </p>
                                    <?php endif; ?>
                                </li>
                            </ol>
                            <div class="fluentor-bridge-finish">
                                <p><?php esc_html_e('Already reviewed everything? Switch Fluentor to its native runtime now.', 'fluentor'); ?></p>
                                <form method="post" id="fluentor-bridge-switch-form" class="fluentor-bridge-action-form" action="<?php echo esc_url(admin_url('admin.php?page=' . (function_exists('fluentor_get_polylang_bridge_page_slug') ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge'))); ?>">
                                    <?php wp_nonce_field('fluentor_polylang_bridge', 'fluentor_polylang_bridge_nonce'); ?>
                                    <input type="hidden" name="fluentor_polylang_bridge_action" value="switch_to_fluentor_runtime">
                                    <div id="fluentor-bridge-switch-status" class="fluentor-bridge-status" role="status" hidden>
                                        <span class="fluentor-bridge-status-icon" aria-hidden="true"></span>
                                        <span class="fluentor-bridge-status-text"></span>
                                    </div>
                                    <p class="fluentor-bridge-action-submit">
                                        <button type="submit" class="button button-secondary"><?php esc_html_e('Switch to Fluentor native runtime', 'fluentor'); ?></button>
                                    </p>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="fluentor-sidebar">
                <div class="postbox fluentor-bridge-checklist-panel">
                    <h2 class="hndle"><span><?php esc_html_e('Checklist', 'fluentor'); ?></span></h2>
                    <div class="inside">
                        <div class="fluentor-wizard-checklist fluentor-bridge-checklist">
                            <p><?php esc_html_e('Keep Polylang active while bridge mode is being audited.', 'fluentor'); ?></p>
                            <p><?php esc_html_e('Run the migration only after reviewing the detected language snapshot.', 'fluentor'); ?></p>
                            <p><?php esc_html_e('After migration, verify a few translated posts and templates before deactivating Polylang.', 'fluentor'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
