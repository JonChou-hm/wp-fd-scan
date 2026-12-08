<?php
/**
 * Free editor review UI for generated article fact-check results.
 *
 * @package Draft2Publish
 */

if (!defined('ABSPATH')) {
    exit;
}

class Draft2_Free_Review_UI {
    const AUTO_PUBLISH_NOTICE = 'Google recommends a human review of AI content before publishing. D2P fact-checks every article against its sources before it publishes, and you can switch back to draft mode anytime.';
    const AUTO_PUBLISH_NOTICE_SEEN_USER_META_KEY = '_draft2_auto_publish_notice_seen';
    const AUTO_PUBLISH_NOTICE_USER_META_KEY = '_draft2_show_auto_publish_notice';
    const REVIEW_META_KEY = '_draft2_fact_check_review';

    /** Register the Free editor metabox and review notices. */
    public static function register() {
        add_action('add_meta_boxes', array(__CLASS__, 'register_meta_box'));
        add_action('admin_notices', array(__CLASS__, 'maybe_show_admin_notices'));
        add_action('wp_ajax_draft2_dismiss_source_warning', array(__CLASS__, 'dismiss_source_warning'));
    }

    /** Register the read-only review panel on standard posts. */
    public static function register_meta_box() {
        add_meta_box(
            'd2p_fact_check_review',
            __('Draft2Publish Fact-Check Review', 'draft2publish'),
            array(__CLASS__, 'render_meta_box'),
            'post',
            'normal',
            'high'
        );
    }

    /** Render saved review status, issues, and sources. */
    public static function render_meta_box($post) {
        if (!is_object($post) || empty($post->ID)) {
            return;
        }

        $run_usage = get_post_meta((int) $post->ID, '_draft2_run_usage', true);
        if (is_array($run_usage) && class_exists('D2P_Run_Usage')) echo '<p>' . esc_html(D2P_Run_Usage::describe($run_usage)) . '</p>';
        $review = get_post_meta((int) $post->ID, self::REVIEW_META_KEY, true);
        $review = is_array($review) ? $review : array();
        $status = isset($review['status']) ? sanitize_key($review['status']) : '';
        $is_v2 = (int) ($review['protocol_version'] ?? 0) === 2;
        $issues_found = isset($review['issues_found']) && is_array($review['issues_found'])
            ? array_slice($review['issues_found'], 0, 200)
            : (isset($review['issues']) && is_array($review['issues']) ? array_slice($review['issues'], 0, 10) : array());
        $issues_unresolved = isset($review['issues_unresolved']) && is_array($review['issues_unresolved'])
            ? array_slice($review['issues_unresolved'], 0, 100)
            : array();
        $sources = isset($review['sources']) && is_array($review['sources']) ? array_slice($review['sources'], 0, 6) : array();
        if (isset($review['source_count'])) {
            $source_count = max(0, (int) $review['source_count']);
        } elseif (isset($review['verified_source_count'])) {
            $source_count = max(0, (int) $review['verified_source_count']);
        } else {
            $source_count = count($sources);
        }

        if (!$review && $source_count === 0) {
            $legacy_count = get_post_meta((int) $post->ID, '_draft2_verified_source_count', true);
            if ($legacy_count === '' || $legacy_count === null) {
                echo '<p>' . esc_html__('No Draft2Publish fact-check review data is available for this post.', 'draft2publish') . '</p>';
                return;
            }
            $source_count = max(0, (int) $legacy_count);
        }

        $version_changed = false;
        if (in_array((int) ($review['protocol_version'] ?? 0), array(2, 3), true) && !empty($review['saved_fields_hash']) && class_exists('Draft2_Free_Evidence_Trace')) {
            $current_hash = Draft2_Free_Evidence_Trace::saved_fields_hash((string) ($post->post_title ?? ''),
                (string) ($post->post_content ?? ''), (string) get_post_meta($post->ID, '_draft2_meta_description', true),
                (string) ($post->post_excerpt ?? ''));
            $version_changed = $current_hash === '' || !hash_equals((string) $review['saved_fields_hash'], $current_hash);
            if ($version_changed) $status = 'unresolved';
        }
        echo '<div class="d2p-fact-check-review">';
        if ($version_changed) echo '<p><strong>' . esc_html__('Changed since recorded review. Previous approval does not apply to this version; the records below describe the earlier version.', 'draft2publish') . '</strong></p>';
        echo '<p><strong>' . esc_html__($is_v2 ? 'Content review status:' : 'Status:', 'draft2publish') . '</strong> ' . esc_html(self::status_label($status)) . '</p>';

        if ($is_v2) {
            $provenance = self::provenance_label($review['provenance_status'] ?? '');
            echo '<p><strong>' . esc_html__('Citation provenance:', 'draft2publish') . '</strong> ' . esc_html($provenance) . '</p>';
            if (($review['provenance_status'] ?? '') !== 'complete' || !empty($review['trace_warnings'])) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html__('Citation provenance needs review. The content verdict does not establish that every citation can be traced to an original source passage.', 'draft2publish') . '</p></div>';
            }
            self::render_v2_records($review);
        }

        if (!empty($review['advisory'])) {
            echo '<p>' . esc_html__('Fact-check findings are advisory and do not change the selected publishing or scheduling status.', 'draft2publish') . '</p>';
        }
        if ($status === 'unresolved') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('This article has unresolved review findings. See the recorded sentences and reasons below.', 'draft2publish') . '</p></div>';
        }

        if ($source_count <= 1) {
            echo '<div class="notice notice-warning inline"><p>';
            echo esc_html(sprintf(
                /* translators: %d is the number of verified sources. */
                _n('This article has only %d verified source. Review its evidence before relying on it.', 'This article has only %d verified sources. Review its evidence before relying on it.', $source_count, 'draft2publish'),
                $source_count
            ));
            echo '</p></div>';
        } else {
            echo '<p><strong>' . esc_html__('Verified sources:', 'draft2publish') . '</strong> ' . esc_html((string) $source_count) . '</p>';
        }

        echo '<h4>' . esc_html__('Issues found or repaired', 'draft2publish') . '</h4>';
        if (!$issues_found) {
            echo '<p>' . esc_html__('No fact-check issues were recorded.', 'draft2publish') . '</p>';
        } else {
            self::render_issue_list($issues_found, $issues_unresolved, (int) ($review['repairs'] ?? 0));
        }

        echo '<h4>' . esc_html__('Unresolved issues', 'draft2publish') . '</h4>';
        if (!$issues_unresolved) {
            echo '<p>' . esc_html__('No unresolved fact-check issues remain.', 'draft2publish') . '</p>';
        } else {
            self::render_issue_list($issues_unresolved, $issues_unresolved, 0, true);
        }

        $support = isset($review['support']) && is_array($review['support']) ? array_slice($review['support'], 0, 103, true) : array();
        if ($support) {
            if (!$is_v2 && !empty($review['reviewed_content_hash']) && isset($post->post_content, $post->post_title) && class_exists('Draft2_Free_Evidence_Trace')) {
                $hash = hash('sha256', wp_json_encode(array('title' => $post->post_title, 'units' => Draft2_Free_Evidence_Trace::units($post->post_content))));
                if (!hash_equals((string) $review['reviewed_content_hash'], $hash)) {
                    echo '<p><strong>' . esc_html__('The article has changed since this recorded review. Evidence links below describe the reviewed revision.', 'draft2publish') . '</strong></p>';
                }
            }
            echo '<details><summary>' . esc_html__($is_v2 ? 'Recorded source passages' : 'Recorded claim-to-source support', 'draft2publish') . '</summary><ol>';
            foreach ($support as $unit => $proof) {
                if (!is_array($proof)) continue;
                echo '<li><strong>' . esc_html(self::bounded_text($unit, 100)) . '</strong>: ' . esc_html(self::bounded_text($proof['article_excerpt'] ?? '')) . '<ul>';
                foreach (array_slice((array) ($proof['source_quotes'] ?? array()), 0, 3, true) as $id => $quote) {
                    $source = $review['evidence_sources'][$id] ?? array();
                    $url = isset($source['url']) ? esc_url(self::bounded_text($source['url'], 2048)) : '';
                    echo '<li>';
                    echo $url !== '' ? '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html(self::bounded_text($id, 100)) . '</a>' : esc_html(self::bounded_text($id, 100));
                    if ($is_v2 && (($source['original_verified'] ?? false) !== true || !is_scalar($quote) || trim((string) $quote) === '')) {
                        echo ': ' . esc_html__('Source passage unverified', 'draft2publish');
                    }
                    echo ': ' . esc_html(self::bounded_text($quote)) . '</li>';
                }
                echo '</ul></li>';
            }
            echo '</ol></details>';
        }

        echo '<h4>' . esc_html__('Sources used', 'draft2publish') . '</h4>';
        if (!$sources) {
            echo '<p>' . esc_html__('No source list was saved for this review.', 'draft2publish') . '</p>';
        } else {
            echo '<ul>';
            foreach ($sources as $source) {
                if (!is_array($source)) {
                    continue;
                }
                $title = isset($source['title']) ? sanitize_text_field($source['title']) : '';
                $url = isset($source['url']) ? esc_url($source['url']) : '';
                if ($url === '') {
                    continue;
                }
                if ($title === '') {
                    $title = $url;
                }
                echo '<li><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($title) . '</a></li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }

    /** Render issue records with a visible found/repaired/unresolved state. */
    private static function render_issue_list($issues, $unresolved, $repair_count, $force_unresolved = false) {
        $unresolved_keys = array();
        foreach ($unresolved as $issue) {
            if (is_array($issue)) {
                $unresolved_keys[self::issue_key($issue)] = true;
            }
        }
        echo '<ul>';
        foreach ($issues as $issue) {
            if (!is_array($issue)) {
                continue;
            }
            $key = self::issue_key($issue);
            $state = $force_unresolved || isset($unresolved_keys[$key])
                ? __('Unresolved', 'draft2publish')
                : ((int) $repair_count > 0 ? __('Repaired / cleared', 'draft2publish') : __('Found', 'draft2publish'));
            $field = isset($issue['field']) ? sanitize_text_field($issue['field']) : '';
            $excerpt = isset($issue['excerpt']) ? sanitize_text_field($issue['excerpt']) : '';
            $reason = isset($issue['reason']) ? sanitize_text_field($issue['reason']) : '';
            echo '<li><strong>' . esc_html($state) . ':</strong> ';
            if ($field !== '') {
                echo '<strong>' . esc_html(ucfirst($field)) . ':</strong> ';
            }
            if ($excerpt !== '') {
                echo '&ldquo;' . esc_html($excerpt) . '&rdquo; ';
            }
            echo esc_html($reason !== '' ? $reason : __('Issue recorded by the fact-check review.', 'draft2publish'));
            echo '</li>';
        }
        echo '</ul>';
    }

    private static function issue_key($issue) {
        return md5(($issue['field'] ?? '') . '|' . ($issue['excerpt'] ?? '') . '|' . ($issue['reason'] ?? ''));
    }

    /** Show the per-post recommendation once, plus persistent review/source warnings. */
    public static function maybe_show_admin_notices() {
        self::maybe_show_last_source_warning();

        $user_id = get_current_user_id();
        if ($user_id && get_user_meta($user_id, self::AUTO_PUBLISH_NOTICE_USER_META_KEY, true)) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(self::AUTO_PUBLISH_NOTICE) . '</p></div>';
            delete_user_meta($user_id, self::AUTO_PUBLISH_NOTICE_USER_META_KEY);
            update_user_meta($user_id, self::AUTO_PUBLISH_NOTICE_SEEN_USER_META_KEY, 1);
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->base !== 'post' || $screen->post_type !== 'post') {
            return;
        }

        $post_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }

        $review = get_post_meta($post_id, self::REVIEW_META_KEY, true);
        $review = is_array($review) ? $review : array();
        $status = isset($review['status']) ? sanitize_key($review['status']) : '';
        $sources = isset($review['sources']) && is_array($review['sources']) ? $review['sources'] : array();
        $source_count = isset($review['source_count'])
            ? max(0, (int) $review['source_count'])
            : (isset($review['verified_source_count']) ? max(0, (int) $review['verified_source_count']) : count($sources));
        if (!$review) {
            $legacy_count = get_post_meta($post_id, '_draft2_verified_source_count', true);
            if ($legacy_count !== '' && $legacy_count !== null) {
                $source_count = max(0, (int) $legacy_count);
            }
        }

        if ($status === 'unresolved') {
            $open_count = count(is_array($review['issues_unresolved'] ?? null) ? $review['issues_unresolved'] : array());
            if ($open_count > 0) {
                echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
                    _n('Needs review: %d open fact-check issue. Review the Fact-Check Review panel.', 'Needs review: %d open fact-check issues. Review the Fact-Check Review panel.', $open_count, 'draft2publish'),
                    $open_count
                )) . '</p></div>';
            }
        }
        if (empty($review['advisory']) && (int) ($review['protocol_version'] ?? 0) === 2
            && (($review['provenance_status'] ?? '') !== 'complete' || !empty($review['trace_warnings']))) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Draft2Publish citation provenance needs review. Inspect the saved citation warnings and original source passages in the Fact-Check Review panel.', 'draft2publish') . '</p></div>';
        }
        if ($source_count <= 1) {
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
                __('Draft2Publish saved only %d verified source for this article. Review the Fact-Check Review panel before relying on its claims.', 'draft2publish'),
                $source_count
            )) . '</p></div>';
        }
    }

    /** Surface the latest upstream research failure even when no post exists. */
    public static function dismiss_source_warning() {
        if (!current_user_can('manage_options') || !check_ajax_referer('draft2_dismiss_source_warning', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
            return;
        }
        $warning = get_option('draft2_last_source_warning', array());
        $submitted = isset($_POST['warning_id']) ? sanitize_text_field(wp_unslash($_POST['warning_id'])) : '';
        $current = hash('sha256', wp_json_encode($warning));
        if ($submitted !== '' && hash_equals($current, $submitted)) {
            delete_option('draft2_last_source_warning');
        }
        wp_send_json_success();
    }

    private static function maybe_show_last_source_warning() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $warning = get_option('draft2_last_source_warning', array());
        if (!is_array($warning) || empty($warning['message'])) {
            return;
        }
        $message = sanitize_text_field($warning['message']);
        if ($message === '') {
            return;
        }
        $heading = !empty($warning['provider_failure']) ? __('Draft2Publish research failed.', 'draft2publish') : __('Draft2Publish could not find trustworthy sources.', 'draft2publish');
        $warning_id = hash('sha256', wp_json_encode($warning));
        $nonce = wp_create_nonce('draft2_dismiss_source_warning');
        echo '<div id="draft2-source-warning" class="notice notice-warning is-dismissible" data-warning-id="' . esc_attr($warning_id) . '" data-dismiss-nonce="' . esc_attr($nonce) . '"><p><strong>' . esc_html($heading) . '</strong> ' . esc_html($message);
        if (!empty($warning['topic'])) {
            echo ' ' . esc_html(sprintf(__('Topic: %s', 'draft2publish'), sanitize_text_field($warning['topic'])));
        }
        echo '</p></div>';
        ?>
        <script>
        document.addEventListener('click', function(event) {
            var button = event.target.closest('#draft2-source-warning .notice-dismiss');
            if (!button) return;
            var notice = button.closest('#draft2-source-warning');
            var data = new URLSearchParams({action: 'draft2_dismiss_source_warning', nonce: notice.dataset.dismissNonce, warning_id: notice.dataset.warningId});
            fetch(ajaxurl, {method: 'POST', credentials: 'same-origin', body: data});
        });
        </script>
        <?php
    }

    private static function status_label($status) {
        $labels = array(
            'passed' => __('Passed', 'draft2publish'),
            'repaired' => __('Passed after repair', 'draft2publish'),
            'thin_sources' => __('Passed with thin source coverage', 'draft2publish'),
            'unresolved' => __('Unresolved — human review needed', 'draft2publish'),
            'reviewing' => __('Review in progress', 'draft2publish'),
        );
        return isset($labels[$status]) ? $labels[$status] : __('Not recorded', 'draft2publish');
    }


    private static function bounded_text($value, $limit = 1000) {
        if (!is_scalar($value)) return '';
        $text = (string) $value;
        return function_exists('mb_strcut') ? mb_strcut($text, 0, $limit, 'UTF-8') : substr($text, 0, $limit);
    }

    private static function provenance_label($status) {
        if ($status === 'complete') return __('Complete', 'draft2publish');
        if ($status === 'incomplete') return __('Incomplete', 'draft2publish');
        return __('Unverified', 'draft2publish');
    }

    private static function render_v2_records($review) {
        foreach (array('claims' => array('Reviewed claims', 103), 'trace_warnings' => array('Citation warnings', 20)) as $key => $section) {
            $records = isset($review[$key]) && is_array($review[$key]) ? $review[$key] : array();
            echo '<details><summary>' . esc_html__($section[0], 'draft2publish') . ' (' . esc_html((string) count($records)) . ')</summary>';
            if (!$records) {
                echo '<p>' . esc_html__('No records saved.', 'draft2publish') . '</p>';
            } else {
                echo '<ol>';
                foreach (array_slice($records, 0, $section[1]) as $record) {
                    if (!is_array($record)) continue;
                    echo '<li>';
                    foreach (array('field' => 'Field', 'excerpt' => 'Article excerpt', 'claim' => 'Claim', 'verdict' => 'Reviewer verdict', 'reason' => 'Reason') as $field => $label) {
                        if (!isset($record[$field]) || !is_scalar($record[$field]) || (string) $record[$field] === '') continue;
                        echo '<p><strong>' . esc_html__($label, 'draft2publish') . ':</strong> ' . esc_html(self::bounded_text($record[$field], $field === 'field' || $field === 'verdict' ? 100 : 1000)) . '</p>';
                    }
                    $ids = isset($record['evidence_ids']) && is_array($record['evidence_ids']) ? array_slice($record['evidence_ids'], 0, 6) : array();
                    if ($ids) {
                        $ids = array_map(function($id) { return self::bounded_text($id, 100); }, $ids);
                        echo '<p><strong>' . esc_html__('Evidence IDs:', 'draft2publish') . '</strong> ' . esc_html(implode(', ', $ids)) . '</p>';
                    }
                    echo '</li>';
                }
                echo '</ol>';
                if (count($records) > $section[1]) {
                    echo '<p>' . esc_html__($key === 'trace_warnings' ? 'Additional citation warnings were omitted from this display.' : 'Additional reviewed claims were omitted from this display.', 'draft2publish') . '</p>';
                }
            }
            echo '</details>';
        }
    }
}
