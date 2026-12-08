<?php
namespace SentientAi;

use SentientAi\Logger;

defined('ABSPATH') || exit;

class Admin_Train {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_train_page']);
        add_action('wp_ajax_sentient_ai_preview_training_content', [__CLASS__, 'handle_preview_request']);
        add_action('wp_ajax_sentient_ai_parse_kb_file', [__CLASS__, 'handle_kb_file_parse']);
        add_action('wp_ajax_sentient_ai_save_kb_file', [__CLASS__, 'handle_kb_file_save']);
        add_action('wp_ajax_sentient_ai_delete_kb_file', [__CLASS__, 'handle_kb_file_delete']);
        add_action('wp_ajax_sentient_ai_index_kb_file', [__CLASS__, 'handle_kb_file_index']);
        add_action('wp_ajax_sentient_ai_scrape_kb_url', [__CLASS__, 'handle_kb_url_scrape']);
        add_action('wp_ajax_sentient_ai_translate_all_content', [__CLASS__, 'handle_translate_all_content']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_train_scripts']);
    }

    public static function add_train_page() {
        // Menu registration now handled by Admin_UI grouped pages
    }

    public static function enqueue_train_scripts($hook) {
        if (strpos($hook, 'sentientai-training') === false) {
            return;
        }

        wp_enqueue_style(
            'sentientai-admin-css',
            plugins_url('../../assets/css/admin.css', __FILE__),
            [],
            defined('SENTIENTAI_ASSISTANT_VERSION') ? SENTIENTAI_ASSISTANT_VERSION : '1.0'
        );

        wp_enqueue_script('jquery');

        $inline_script = "
        const smartbotPreviewError = " . wp_json_encode(esc_html__('No preview available or an error occurred.', 'sentient-ai')) . ";
        const saiKbStrings = {
            tooLarge: " . wp_json_encode(esc_html__('File is too large. Maximum allowed size is 5 MB.', 'sentient-ai')) . ",
            unsupported: " . wp_json_encode(esc_html__('Unsupported file type.', 'sentient-ai')) . ",
            parsing: " . wp_json_encode(esc_html__('Parsing file...', 'sentient-ai')) . ",
            uploadFailed: " . wp_json_encode(esc_html__('Upload failed or an error occurred.', 'sentient-ai')) . ",
            truncatedNote: " . wp_json_encode(esc_html__('Showing preview of first %s characters of %s total.', 'sentient-ai')) . ",
            words: " . wp_json_encode(esc_html__('words', 'sentient-ai')) . ",
            saving: " . wp_json_encode(esc_html__('Saving...', 'sentient-ai')) . ",
            saved: " . wp_json_encode(esc_html__('Saved to Knowledge Base!', 'sentient-ai')) . ",
            saveFailed: " . wp_json_encode(esc_html__('Failed to save file.', 'sentient-ai')) . ",
            confirmDelete: " . wp_json_encode(esc_html__('Are you sure you want to delete this file?', 'sentient-ai')) . ",
            deleted: " . wp_json_encode(esc_html__('File deleted.', 'sentient-ai')) . ",
            deleteFailed: " . wp_json_encode(esc_html__('Failed to delete file.', 'sentient-ai')) . ",
            indexing: " . wp_json_encode(esc_html__('Indexing...', 'sentient-ai')) . ",
            indexed: " . wp_json_encode(esc_html__('Indexed for search.', 'sentient-ai')) . ",
            indexFailed: " . wp_json_encode(esc_html__('Failed to index file.', 'sentient-ai')) . ",
            noFiles: " . wp_json_encode(esc_html__('No files uploaded yet. Upload a document above to get started.', 'sentient-ai')) . "
        };

            document.addEventListener('DOMContentLoaded', function () {
                const button = document.getElementById('sentientai-preview-button');
                const textarea = document.getElementById('sentientai-preview-textarea');
                const container = document.getElementById('sentientai-preview-container');
                button.addEventListener('click', function () {
                    const form = button.closest('form');
                    const formData = new FormData(form);
                    formData.append('action', 'sentient_ai_preview_training_content');

                            textarea.value = " . wp_json_encode(esc_html__('Loading preview...', 'sentient-ai')) . ";
                    container.style.display = 'block';

                    fetch(ajaxurl, {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success && data.data && data.data.content) {
                            textarea.value = data.data.content;
                        } else {
                            textarea.value = smartbotPreviewError;
                        }
                    })
                    .catch(() => {
                        textarea.value = smartbotPreviewError;
                    });
                });
            });

            document.addEventListener('DOMContentLoaded', function () {
                const dropzone = document.getElementById('sentientai-kb-dropzone');
                const fileInput = document.getElementById('sentientai-kb-file-input');
                const resultBox = document.getElementById('sentientai-kb-result');
                const nonceField = document.getElementById('sentientai-kb-nonce');
                if (!dropzone || !fileInput || !resultBox || !nonceField) {
                    return;
                }

                const allowedExt = ['txt', 'md', 'pdf', 'docx'];
                const maxBytes = 5 * 1024 * 1024;
                let currentRequest = null;

                function escapeHtml(str) {
                    const div = document.createElement('div');
                    div.textContent = str == null ? '' : String(str);
                    return div.innerHTML;
                }

                function validateFile(file) {
                    const ext = file.name.split('.').pop().toLowerCase();
                    if (allowedExt.indexOf(ext) === -1) {
                        return saiKbStrings.unsupported;
                    }
                    if (file.size > maxBytes) {
                        return saiKbStrings.tooLarge;
                    }
                    return null;
                }

                function renderResult(data) {
                    const truncNote = data.truncated
                        ? '<p style=\"color:#94a3b8;font-size:12px;margin:8px 0 0;\">' + escapeHtml(saiKbStrings.truncatedNote.replace('%s', data.preview.length).replace('%s', data.chars_total)) + '</p>'
                        : '';
                    resultBox.innerHTML =
                        '<div style=\"display:flex;flex-wrap:wrap;gap:12px;margin-bottom:12px;\">' +
                            '<span style=\"background:#ecfdf5;color:#047857;border-radius:6px;padding:6px 12px;font-size:13px;font-weight:600;\">✅ ' + escapeHtml(data.filename) + '</span>' +
                            '<span style=\"background:#eef2ff;color:#4338ca;border-radius:6px;padding:6px 12px;font-size:13px;\">' + escapeHtml(data.type) + '</span>' +
                            '<span style=\"background:#f1f5f9;color:#334155;border-radius:6px;padding:6px 12px;font-size:13px;\">' + escapeHtml(data.size) + '</span>' +
                            '<span style=\"background:#f1f5f9;color:#334155;border-radius:6px;padding:6px 12px;font-size:13px;\">' + escapeHtml(String(data.words)) + ' ' + escapeHtml(saiKbStrings.words) + '</span>' +
                        '</div>' +
                        '<label class=\"sai-label\">Extracted Text</label>' +
                        '<textarea rows=\"12\" readonly class=\"sai-textarea\" style=\"font-family:monospace;font-size:13px;background:#f8fafc;\">' + escapeHtml(data.preview) + '</textarea>' +
                        truncNote +
                        '<div style=\"margin-top:16px;display:flex;gap:10px;align-items:center;\">' +
                            '<button type=\"button\" class=\"sai-btn sai-btn-primary sentientai-kb-save-btn\">Save to Knowledge Base</button>' +
                            '<span class=\"sentientai-kb-save-status\" style=\"font-size:13px;\"></span>' +
                        '</div>';
                    resultBox.style.display = 'block';

                    // Store data for save action.
                    resultBox.dataset.filename = data.filename || '';
                    resultBox.dataset.filetype = data.type || '';
                    resultBox.dataset.filesize = data.size || '';
                    resultBox.dataset.token = data.token || '';

                    // Attach save handler.
                    var saveBtn = resultBox.querySelector('.sentientai-kb-save-btn');
                    if (saveBtn) {
                        saveBtn.addEventListener('click', function () { handleKbSave(); });
                    }
                }

                function renderError(message) {
                    resultBox.innerHTML =
                        '<div style=\"background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:8px;padding:12px 16px;font-size:14px;\">' +
                        escapeHtml(message) + '</div>';
                    resultBox.style.display = 'block';
                }

                function parseFile(file) {
                    const validationError = validateFile(file);
                    if (validationError) {
                        renderError(validationError);
                        return;
                    }

                    if (currentRequest) {
                        currentRequest.abort();
                    }

                    resultBox.innerHTML = '<p style=\"color:#64748b;font-size:14px;\">⏳ ' + escapeHtml(saiKbStrings.parsing) + '</p>';
                    resultBox.style.display = 'block';

                    const formData = new FormData();
                    formData.append('action', 'sentient_ai_parse_kb_file');
                    formData.append('kb_nonce', nonceField.value);
                    formData.append('kb_file', file, file.name);

                    currentRequest = fetch(ajaxurl, { method: 'POST', body: formData })
                        .then(res => res.json())
                        .then(json => {
                            currentRequest = null;
                            if (json && json.success && json.data && json.data.words != null) {
                                renderResult(json.data);
                            } else {
                                renderError((json && json.data && json.data.message) ? json.data.message : saiKbStrings.uploadFailed);
                            }
                        })
                        .catch(() => {
                            currentRequest = null;
                            renderError(saiKbStrings.uploadFailed);
                        });
                }

                dropzone.addEventListener('click', () => fileInput.click());
                dropzone.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        fileInput.click();
                    }
                });
                fileInput.addEventListener('change', () => {
                    if (fileInput.files.length > 0) {
                        parseFile(fileInput.files[0]);
                    }
                    fileInput.value = '';
                });
                ['dragenter', 'dragover'].forEach(evt =>
                    dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.add('sai-kb-dropzone-over'); })
                );
                ['dragleave', 'dragend'].forEach(evt =>
                    dropzone.addEventListener(evt, () => dropzone.classList.remove('sai-kb-dropzone-over'))
                );
                dropzone.addEventListener('drop', (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('sai-kb-dropzone-over');
                    if (e.dataTransfer.files.length > 0) {
                        parseFile(e.dataTransfer.files[0]);
                    }
                });

                // --- Save handler ---
                function handleKbSave() {
                    var saveBtn = resultBox.querySelector('.sentientai-kb-save-btn');
                    var statusEl = resultBox.querySelector('.sentientai-kb-save-status');
                    if (!saveBtn || saveBtn.disabled) return;

                    var filename = resultBox.dataset.filename || '';
                    var filetype = resultBox.dataset.filetype || '';
                    var filesize = resultBox.dataset.filesize || '';
                    var token    = resultBox.dataset.token || '';

                    saveBtn.disabled = true;
                    saveBtn.textContent = saiKbStrings.saving;
                    statusEl.textContent = '';
                    statusEl.style.color = '';

                    var fd = new FormData();
                    fd.append('action', 'sentient_ai_save_kb_file');
                    fd.append('kb_save_nonce', document.getElementById('sentientai-kb-save-nonce').value);
                    fd.append('filename', filename);
                    fd.append('filetype', filetype);
                    fd.append('filesize', filesize);
                    fd.append('preview_token', token);

                    fetch(ajaxurl, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (json) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save to Knowledge Base';
                            if (json && json.success) {
                                statusEl.textContent = '✅ ' + saiKbStrings.saved;
                                statusEl.style.color = '#047857';
                                loadKbFileList();
                            } else {
                                statusEl.textContent = '❌ ' + ((json && json.data && json.data.message) ? json.data.message : saiKbStrings.saveFailed);
                                statusEl.style.color = '#b91c1c';
                            }
                        })
                        .catch(function () {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save to Knowledge Base';
                            statusEl.textContent = '❌ ' + saiKbStrings.saveFailed;
                            statusEl.style.color = '#b91c1c';
                        });
                }

                // --- Delete handler (delegated) ---
                var fileListEl = document.getElementById('sentientai-kb-file-list');
                if (fileListEl) {
                    fileListEl.addEventListener('click', function (e) {
                        var idxBtn = e.target.closest('.sai-kb-file-index');
                        if (idxBtn) {
                            var fid = idxBtn.getAttribute('data-id');
                            if (!fid) return;
                            idxBtn.disabled = true;
                            idxBtn.textContent = saiKbStrings.indexing;
                            var ifd = new FormData();
                            ifd.append('action', 'sentient_ai_index_kb_file');
                            ifd.append('kb_index_nonce', document.getElementById('sentientai-kb-index-nonce').value);
                            ifd.append('file_id', fid);
                            fetch(ajaxurl, { method: 'POST', body: ifd })
                                .then(function (r) { return r.json(); })
                                .then(function (json) {
                                    if (json && json.success) {
                                        loadKbFileList();
                                    } else {
                                        var msg = (json && json.data && json.data.message) ? json.data.message : saiKbStrings.indexFailed;
                                        alert(msg);
                                        idxBtn.disabled = false;
                                        idxBtn.textContent = 'Index for Search';
                                    }
                                })
                                .catch(function () {
                                    alert(saiKbStrings.indexFailed);
                                    idxBtn.disabled = false;
                                    idxBtn.textContent = 'Index for Search';
                                });
                            return;
                        }

                        var btn = e.target.closest('.sai-kb-file-delete');
                        if (!btn) return;
                        var id = btn.getAttribute('data-id');
                        if (!id || !confirm(saiKbStrings.confirmDelete)) return;

                        btn.disabled = true;
                        var fd = new FormData();
                        fd.append('action', 'sentient_ai_delete_kb_file');
                        fd.append('kb_file_nonce', document.getElementById('sentientai-kb-delete-nonce').value);
                        fd.append('file_id', id);

                        fetch(ajaxurl, { method: 'POST', body: fd })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                if (json && json.success) {
                                    loadKbFileList();
                                } else {
                                    alert(saiKbStrings.deleteFailed);
                                    btn.disabled = false;
                                }
                            })
                            .catch(function () {
                                alert(saiKbStrings.deleteFailed);
                                btn.disabled = false;
                            });
                    });
                }

                // --- File list refresher ---
                function loadKbFileList() {
                    var fd = new FormData();
                    fd.append('action', 'sentient_ai_save_kb_file');
                    fd.append('kb_save_nonce', document.getElementById('sentientai-kb-save-nonce').value);
                    fd.append('list_only', '1');

                    fetch(ajaxurl, { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (json) {
                            if (json && json.success && json.data && json.data.html) {
                                fileListEl.innerHTML = json.data.html;
                                fileListEl.style.display = '';
                                var emptyEl = document.getElementById('sentientai-kb-empty');
                                if (emptyEl) emptyEl.style.display = 'none';
                            } else if (json && json.success && json.data && json.data.empty) {
                                fileListEl.innerHTML = '';
                                fileListEl.style.display = 'none';
                                var emptyEl2 = document.getElementById('sentientai-kb-empty');
                                if (emptyEl2) { emptyEl2.style.display = ''; }
                                else {
                                    var p = document.createElement('p');
                                    p.id = 'sentientai-kb-empty';
                                    p.style.cssText = 'color:#94a3b8;font-size:14px;margin:0;';
                                    p.textContent = saiKbStrings.noFiles;
                                    fileListEl.parentNode.insertBefore(p, fileListEl);
                                }
                            }
                        })
                        .catch(function () {});
                }

                // --- URL scrape handler ---
                var urlInput = document.getElementById('sentientai-kb-url-input');
                var scrapeBtn = document.getElementById('sentientai-kb-scrape-btn');
                var scrapeStatus = document.getElementById('sentientai-kb-scrape-status');
                var scrapeNonceField = document.getElementById('sentientai-kb-scrape-nonce');
                if (scrapeBtn && urlInput && scrapeStatus && scrapeNonceField) {
                    scrapeBtn.addEventListener('click', function () {
                        var url = (urlInput.value || '').trim();
                        if (!url) {
                            scrapeStatus.style.display = 'block';
                            scrapeStatus.innerHTML = '<p style=\"color:#b91c1c;font-size:13px;margin:0;\">❌ ' + escapeHtml('Please enter a URL.') + '</p>';
                            return;
                        }

                        scrapeBtn.disabled = true;
                        scrapeBtn.textContent = 'Scraping...';
                        scrapeStatus.style.display = 'block';
                        scrapeStatus.innerHTML = '<p style=\"color:#64748b;font-size:13px;margin:0;\">⏳ ' + escapeHtml('Fetching page content...') + '</p>';

                        var fd = new FormData();
                        fd.append('action', 'sentient_ai_scrape_kb_url');
                        fd.append('kb_scrape_nonce', scrapeNonceField.value);
                        fd.append('url', url);

                        fetch(ajaxurl, { method: 'POST', body: fd })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                scrapeBtn.disabled = false;
                                scrapeBtn.textContent = 'Scrape & Add';
                                if (json && json.success && json.data && json.data.message) {
                                    scrapeStatus.innerHTML = '<p style=\"color:#047857;font-size:13px;margin:0;\">✅ ' + escapeHtml(json.data.message) + '</p>';
                                    urlInput.value = '';
                                    loadKbFileList();
                                } else {
                                    var msg = (json && json.data && json.data.message) ? json.data.message : 'Failed to scrape the URL.';
                                    scrapeStatus.innerHTML = '<p style=\"color:#b91c1c;font-size:13px;margin:0;\">❌ ' + escapeHtml(msg) + '</p>';
                                }
                            })
                            .catch(function () {
                                scrapeBtn.disabled = false;
                                scrapeBtn.textContent = 'Scrape & Add';
                                scrapeStatus.style.display = 'block';
                                scrapeStatus.innerHTML = '<p style=\"color:#b91c1c;font-size:13px;margin:0;\">❌ ' + escapeHtml('Network error while scraping the URL.') + '</p>';
                            });
                    });
                }

                // --- Translate existing content handler ---
                var translateBtn = document.getElementById('sentientai-kb-translate-btn');
                var translateStatus = document.getElementById('sentientai-kb-translate-status');
                var translateNonceField = document.getElementById('sentientai-kb-translate-nonce');
                if (translateBtn && translateStatus && translateNonceField) {
                    translateBtn.addEventListener('click', function () {
                        translateBtn.disabled = true;
                        translateBtn.textContent = 'Queuing...';
                        translateStatus.style.display = 'block';
                        translateStatus.innerHTML = '<p style=\"color:#64748b;font-size:13px;margin:0;\">⏳ ' + escapeHtml('Queuing translations...') + '</p>';

                        var fd = new FormData();
                        fd.append('action', 'sentient_ai_translate_all_content');
                        fd.append('kb_translate_nonce', translateNonceField.value);

                        fetch(ajaxurl, { method: 'POST', body: fd })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                translateBtn.disabled = false;
                                translateBtn.textContent = 'Translate Existing Content';
                                if (json && json.success && json.data && json.data.message) {
                                    translateStatus.innerHTML = '<p style=\"color:#047857;font-size:13px;margin:0;\">✅ ' + escapeHtml(json.data.message) + '</p>';
                                } else {
                                    var msg = (json && json.data && json.data.message) ? json.data.message : 'Translation queue failed.';
                                    translateStatus.innerHTML = '<p style=\"color:#b91c1c;font-size:13px;margin:0;\">❌ ' + escapeHtml(msg) + '</p>';
                                }
                            })
                            .catch(function () {
                                translateBtn.disabled = false;
                                translateBtn.textContent = 'Translate Existing Content';
                                translateStatus.style.display = 'block';
                                translateStatus.innerHTML = '<p style=\"color:#b91c1c;font-size:13px;margin:0;\">❌ ' + escapeHtml('Network error while queuing translations.') + '</p>';
                            });
                    });
                }
            });
        ";

        wp_add_inline_script('jquery', $inline_script);
    }

    /**
     * Helper to generate training content from posts and selected fields.
     *
     * @param array $posts
     * @param array $selected_fields
     * @return string
     */
    private static function generate_training_content($posts, $selected_fields) {
        $content = '';
        foreach ($posts as $item) {
            $q_parts = [];
            $a_parts = [];

            if (in_array('title', $selected_fields)) {
                $q_parts[] = wp_strip_all_tags($item->post_title);
            }

            if (in_array('excerpt', $selected_fields)) {
                $a_parts[] = wp_strip_all_tags($item->post_excerpt);
            }

            if (in_array('content', $selected_fields)) {
                $a_parts[] = wp_strip_all_tags(apply_filters('the_content', $item->post_content));
            }

            if (in_array('meta', $selected_fields) && get_option('sentient_ai_is_pro')) {
                $meta = get_post_meta($item->ID);
                foreach ($meta as $key => $value) {
                    if (!is_protected_meta($key, 'post') && is_scalar($value[0])) {
                        $a_parts[] = $key . ': ' . $value[0];
                    }
                }
            }

            if (!empty($q_parts) && !empty($a_parts)) {
                $q = 'Q: ' . implode(' ', $q_parts);
                $a = 'A: ' . implode(' ', $a_parts);
                $content .= "{$q}\n{$a}\n\n";
            }
        }
        return $content;
    }

    public static function render_train_page() {
        $free_post_types = ['sentient_ai_faq', 'product'];

        if (isset($_POST['sentient_ai_train_submit'])) {
            $selected_post_type = sanitize_text_field(wp_unslash($_POST['sentient_ai_train_post_type'] ?? 'sentient_ai_faq'));
            if (!in_array($selected_post_type, $free_post_types, true) && !get_option('sentient_ai_is_pro')) {
                echo '<div class="notice notice-error"><p>' . esc_html__('This content type requires a Pro license.', 'sentient-ai') . '</p></div>';
                return;
            }
        }

        if (isset($_POST['sentient_ai_train_submit']) && check_admin_referer('sentient_ai_train_assistant', 'sentient_ai_train_nonce')) {
            $selected_post_type = sanitize_text_field(wp_unslash($_POST['sentient_ai_train_post_type'] ?? 'sentient_ai_faq'));
            $posts = get_posts([
                'post_type' => $selected_post_type,
                'numberposts' => 100, // Limit for performance
                'post_status' => 'publish',
                'no_found_rows' => true,
            ]);

            $selected_fields = isset($_POST['sentient_ai_fields']) && is_array($_POST['sentient_ai_fields'])
                ? array_map('sanitize_text_field', wp_unslash($_POST['sentient_ai_fields']))
                : ['title', 'content'];

            // Validate selected fields
            $allowed_fields = ['title', 'content', 'excerpt', 'meta'];
            $selected_fields = array_intersect($selected_fields, $allowed_fields);

            $content = self::generate_training_content($posts, $selected_fields);

            if ($content) {
                $upload_dir = wp_upload_dir();
                $file_path = $upload_dir['basedir'] . '/sentientai-faq.txt';

                // Use WP_Filesystem API
                global $wp_filesystem;
                if ( ! function_exists( 'WP_Filesystem' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }
                WP_Filesystem();

                if ( ! $wp_filesystem->put_contents( $file_path, $content, FS_CHMOD_FILE ) ) {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Failed to create training file. Check file permissions.', 'sentient-ai') . '</p></div>';
                    Logger::debug('[sentientai Train] Failed to create file: ' . esc_html($file_path));
                    return;
                }

                $selected_provider = get_option('sentient_ai_ai_provider', 'openrouter');
                $api_key = get_option("sentient_ai_{$selected_provider}_api_key", '');
                $assistant_id = get_option("sentient_ai_{$selected_provider}_assistant_id", '');

                // Model field validation logic
                $model_key = "sentient_ai_{$selected_provider}_model";
                $selected_model = get_option($model_key, '');
                if (empty($selected_model)) {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Model not selected or missing. Please select a model in settings.', 'sentient-ai') . '</p></div>';
                    Logger::debug('[sentientai Train] Missing model for provider: ' . esc_html($selected_provider));
                    return;
                }

                if ($api_key && $assistant_id) {
                    $selected_provider = get_option('sentient_ai_ai_provider', 'openrouter');
                    $selected_model = get_option("sentient_ai_{$selected_provider}_model", '');
                    Logger::debug('[sentientai Train] Using OpenRouter model: ' . esc_html($selected_model));
                    Logger::debug('[sentientai Train] Using provider: ' . esc_html($selected_provider));

                    $upload_url = '';
                    $headers = [];
                    switch ($selected_provider) {
                        case 'openrouter':
                            $upload_url = 'https://openrouter.ai/api/v1/files';
                            $headers = [
                                'Authorization' => 'Bearer ' . $api_key,
                                'OpenAI-Beta'   => 'assistants=v2',
                            ];
                            break;
                        case 'openai':
                            $upload_url = 'https://api.openai.com/v1/files';
                            $headers = [
                                'Authorization' => 'Bearer ' . $api_key,
                                'OpenAI-Beta'   => 'assistants=v2',
                            ];
                            break;
                        case 'claude':
                            echo '<div class="notice notice-error"><p>' . esc_html__('Claude does not yet support training file uploads.', 'sentient-ai') . '</p></div>';
                            return;
                        case 'gemini':
                            echo '<div class="notice notice-error"><p>' . esc_html__('Gemini does not yet support assistant file training.', 'sentient-ai') . '</p></div>';
                            return;
                        case 'huggingface':
                            echo '<div class="notice notice-error"><p>' . esc_html__('Hugging Face currently does not support assistant file training through this interface.', 'sentient-ai') . '</p></div>';
                            return;
                        default:
                            echo '<div class="notice notice-error"><p>' . esc_html__('Unsupported provider selected.', 'sentient-ai') . '</p></div>';
                            return;
                    }

                    // Use boundary for multipart/form-data
                    $boundary = wp_generate_password( 24, false );
                    $file_contents = $wp_filesystem->get_contents( $file_path );

                    $body = '';
                    $body .= "--{$boundary}\r\n";
                    $body .= 'Content-Disposition: form-data; name="purpose"' . "\r\n\r\n";
                    $body .= "assistants\r\n";
                    $body .= "--{$boundary}\r\n";
                    $body .= 'Content-Disposition: form-data; name="file"; filename="faq.txt"' . "\r\n";
                    $body .= "Content-Type: text/plain\r\n\r\n";
                    $body .= $file_contents . "\r\n";
                    $body .= "--{$boundary}--\r\n";

                    $headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
                    unset( $headers['OpenAI-Beta'] );

                    $upload_response = wp_remote_post($upload_url, [
                        'headers' => $headers,
                        'body'    => $body,
                        'timeout' => 30,
                    ]);

                    Logger::debug('sentientai Train response: ' . wp_json_encode($upload_response));
                    if (is_wp_error($upload_response)) {
                        Logger::debug('[sentientai Train] File upload failed (WP_Error): ' . esc_html($upload_response->get_error_message()));
                        echo '<div class="notice notice-error"><p>' . esc_html__('Upload failed.', 'sentient-ai') . '</p></div>';
                        // Only show debug info to admins in debug mode
                        if (WP_DEBUG && current_user_can('manage_options')) {
                            echo '<div class="notice notice-error"><p><strong>Debug:</strong> ' . esc_html($upload_response->get_error_message()) . '</p></div>';
                        }
                    } else {
                        $body = json_decode(wp_remote_retrieve_body($upload_response), true);
                        if (empty($body)) {
                            echo '<div class="notice notice-error"><p>' . esc_html__('Upload response was not valid JSON or is empty.', 'sentient-ai') . '</p></div>';
                            Logger::debug('[sentientai Train] Invalid or empty JSON response: ' . esc_html(wp_remote_retrieve_body($upload_response)));
                            return;
                        }
                        $file_id = $body['id'] ?? '';

                        if ($file_id) {
                            Logger::debug('[sentientai Train] File uploaded successfully. File ID: ' . esc_html($file_id));
                            $assistant_update_url = '';
                            $update_headers = $headers;

                            switch ($selected_provider) {
                                case 'openrouter':
                                    $assistant_update_url = "https://openrouter.ai/api/v1/assistants/{$assistant_id}";
                                    break;
                                case 'openai':
                                    $assistant_update_url = "https://api.openai.com/v1/assistants/{$assistant_id}";
                                    break;
                                default:
                                    echo '<div class="notice notice-error"><p>' . esc_html__('File upload complete, but updating assistant is not supported for this provider.', 'sentient-ai') . '</p></div>';
                                    return;
                            }

                            wp_remote_post($assistant_update_url, [
                                'headers' => $update_headers,
                                'body' => json_encode([
                                    'file_ids' => [$file_id],
                                ]),
                            ]);
                            echo '<div class="notice notice-success"><p>' . esc_html__('FAQ uploaded and linked to assistant!', 'sentient-ai') . '</p></div>';

                            // Cleanup local training file after successful upload
                            if ( $wp_filesystem->exists( $file_path ) ) {
                                $wp_filesystem->delete( $file_path );
                                Logger::debug('[sentientai Train] Temporary training file deleted: ' . esc_html($file_path));
                            }

                            // Save sync summary to transient (temporary data for 7 days)
                            set_transient('sentient_ai_last_training', [
                                'post_type' => $selected_post_type,
                                'count'     => count($posts),
                                'timestamp' => time(),
                                'file_id'   => $file_id,
                            ], 7 * DAY_IN_SECONDS);
                        }
                    }
                } else {
                    Logger::debug('[sentientai Train] Missing API key or Assistant ID for provider: ' . esc_html($selected_provider));
        /* translators: %s: provider name */
                    echo '<div class="notice notice-error"><p>' . sprintf(esc_html__('Please set your %s API Key and Assistant ID in the settings.', 'sentient-ai'), esc_html(ucfirst($selected_provider))) . '</p></div>';
                }
            }
        }
        $last_training = get_transient('sentient_ai_last_training');
        ?>
        <div class="wrap sai-wrap">
            <div class="sai-header">
                <div>
                    <h1>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 1.66 2.69 3 6 3s6-1.34 6-3v-5"/></svg>
                        <?php esc_html_e('Train Assistant', 'sentient-ai'); ?>
                    </h1>
                    <p><?php esc_html_e('Upload content to train your AI assistant', 'sentient-ai'); ?></p>
                </div>
            </div>

            <?php if ($last_training): ?>
            <div class="sai-stats">
                <div class="sai-stat">
                    <div class="sai-stat-icon green">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val"><?php echo esc_html(number_format($last_training['count'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Items Trained', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon blue">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val" style="font-size:20px;"><?php echo esc_html(ucfirst($last_training['post_type'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Content Type', 'sentient-ai'); ?></div>
                    </div>
                </div>
                <div class="sai-stat">
                    <div class="sai-stat-icon amber">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12,6 12,12 16,14"/></svg>
                    </div>
                    <div>
                        <div class="sai-stat-val" style="font-size:14px;"><?php echo esc_html(gmdate('M j, Y g:i A', $last_training['timestamp'])); ?></div>
                        <div class="sai-stat-lbl"><?php esc_html_e('Last Trained', 'sentient-ai'); ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <form method="post" action="">
                <?php wp_nonce_field('sentient_ai_train_assistant', 'sentient_ai_train_nonce'); ?>

                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 15.5A3.5 3.5 0 0 1 8.5 12A3.5 3.5 0 0 1 12 8.5A3.5 3.5 0 0 1 15.5 12A3.5 3.5 0 0 1 12 15.5M19.43 12.98C19.47 12.66 19.5 12.34 19.5 12C19.5 11.66 19.47 11.34 19.43 11.02L21.54 9.37C21.73 9.22 21.78 8.95 21.66 8.73L19.66 5.27C19.54 5.05 19.27 4.96 19.05 5.05L16.56 6.05C16.04 5.65 15.48 5.32 14.87 5.07L14.49 2.42C14.46 2.18 14.25 2 14 2H10C9.75 2 9.54 2.18 9.51 2.42L9.13 5.07C8.52 5.32 7.96 5.66 7.44 6.05L4.95 5.05C4.73 4.96 4.46 5.05 4.34 5.27L2.34 8.73C2.22 8.95 2.27 9.22 2.46 9.37L4.57 11.02C4.53 11.34 4.5 11.67 4.5 12C4.5 12.33 4.53 12.66 4.57 12.98L2.46 14.63C2.27 14.78 2.22 15.05 2.34 15.27L4.34 18.73C4.46 18.95 4.73 19.03 4.95 18.95L7.44 17.94C7.96 18.34 8.52 18.68 9.13 18.93L9.51 21.58C9.54 21.82 9.75 22 10 22H14C14.25 22 14.46 21.82 14.49 21.58L14.87 18.93C15.48 18.68 16.04 18.34 16.56 17.94L19.05 18.95C19.27 19.03 19.54 18.95 19.66 18.73L21.66 15.27C21.78 15.05 21.73 14.78 21.54 14.63L19.43 12.98Z"/></svg>
                                <?php esc_html_e('Training Configuration', 'sentient-ai'); ?>
                            </h2>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:14px 18px;margin-bottom:24px;display:flex;gap:12px;align-items:flex-start;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="#92400e" style="flex-shrink:0;margin-top:2px;"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M13 17H11V15H13V17M13 13H11V7H13V13Z"/></svg>
                            <div>
                                <strong style="color:#92400e;"><?php esc_html_e('How Training Works:', 'sentient-ai'); ?></strong>
                                <p style="margin:4px 0 0;color:#92400e;font-size:13px;"><?php esc_html_e('This feature prepares and sends your content to your configured AI Assistant for retrieval-based learning. The assistant will use this content to provide more accurate responses.', 'sentient-ai'); ?></p>
                            </div>
                        </div>

                        <div class="sai-field">
                            <label class="sai-label" for="sentient_ai_train_post_type"><?php esc_html_e('Content Type', 'sentient-ai'); ?></label>
                            <select name="sentient_ai_train_post_type" id="sentient_ai_train_post_type" class="sai-select">
                                <option value="sentient_ai_faq"><?php esc_html_e('FAQ (Default)', 'sentient-ai'); ?></option>
                                <option value="product"><?php esc_html_e('WooCommerce Products', 'sentient-ai'); ?></option>
                                <?php
                                $custom_post_types = get_post_types(['_builtin' => false], 'objects');
                                foreach ($custom_post_types as $cpt) {
                                    if ($cpt->name === 'sentient_ai_faq' || $cpt->name === 'product') continue;
                                    $disabled = in_array($cpt->name, $free_post_types) ? '' : 'disabled';
                                    $label = in_array($cpt->name, $free_post_types) ? $cpt->labels->singular_name : $cpt->labels->singular_name . ' (Pro)';
                                    printf('<option value="%1$s" %3$s>%2$s</option>', esc_attr($cpt->name), esc_html($label), esc_attr($disabled));
                                }
                                ?>
                            </select>
                            <p class="sai-desc"><?php esc_html_e('Select which type of content to use for training', 'sentient-ai'); ?></p>
                        </div>

                        <div class="sai-field">
                            <label class="sai-label"><?php esc_html_e('Fields to Include', 'sentient-ai'); ?></label>
                            <div style="display:flex;gap:16px;flex-wrap:wrap;">
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;color:#334155;">
                                    <input type="checkbox" name="sentient_ai_fields[]" value="title" checked style="width:16px;height:16px;accent-color:#6366f1;">
                                    <?php esc_html_e('Title', 'sentient-ai'); ?>
                                </label>
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;color:#334155;">
                                    <input type="checkbox" name="sentient_ai_fields[]" value="content" checked style="width:16px;height:16px;accent-color:#6366f1;">
                                    <?php esc_html_e('Content', 'sentient-ai'); ?>
                                </label>
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;color:#334155;">
                                    <input type="checkbox" name="sentient_ai_fields[]" value="excerpt" style="width:16px;height:16px;accent-color:#6366f1;">
                                    <?php esc_html_e('Excerpt', 'sentient-ai'); ?>
                                </label>
                                <?php if (get_option('sentient_ai_is_pro')): ?>
                                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;color:#334155;">
                                    <input type="checkbox" name="sentient_ai_fields[]" value="meta" style="width:16px;height:16px;accent-color:#6366f1;">
                                    <?php esc_html_e('Custom Fields (Pro)', 'sentient-ai'); ?>
                                </label>
                                <?php endif; ?>
                            </div>
                            <p class="sai-desc"><?php esc_html_e('Select which fields from your content should be included in the training data', 'sentient-ai'); ?></p>
                        </div>
                    </div>
                </div>

                <div class="sai-card">
                    <div class="sai-card-hdr">
                        <div>
                            <h2>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5M12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5m0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3Z"/></svg>
                                <?php esc_html_e('Preview Training Data', 'sentient-ai'); ?>
                            </h2>
                        </div>
                    </div>
                    <div class="sai-card-body">
                        <p style="color:#64748b;margin-bottom:16px;"><?php esc_html_e('Preview how your content will be formatted for training before uploading.', 'sentient-ai'); ?></p>
                        <button type="button" class="sai-btn sai-btn-outline" id="sentientai-preview-button">
                            <?php esc_html_e('Generate Preview', 'sentient-ai'); ?>
                        </button>
                        <div id="sentientai-preview-container" style="display:none;margin-top:20px;">
                            <label class="sai-label"><?php esc_html_e('Training Data Preview', 'sentient-ai'); ?></label>
                            <textarea id="sentientai-preview-textarea" rows="12" class="sai-textarea" readonly style="font-family:monospace;font-size:13px;background:#f8fafc;"></textarea>
                        </div>
                    </div>
                </div>

                <div style="text-align:center;margin-bottom:24px;">
                    <button type="submit" name="sentient_ai_train_submit" class="sai-btn sai-btn-primary" style="font-size:16px;padding:14px 32px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                        <?php esc_html_e('Train Assistant', 'sentient-ai'); ?>
                    </button>
                </div>
            </form>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>
                            <?php esc_html_e('Knowledge Base File', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <p style="color:#64748b;margin-bottom:16px;"><?php esc_html_e('Upload a document to extract its text content for the chatbot knowledge base.', 'sentient-ai'); ?></p>
                    <input type="hidden" id="sentientai-kb-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_parse')); ?>">
                    <input type="hidden" id="sentientai-kb-save-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_save')); ?>">
                    <input type="hidden" id="sentientai-kb-delete-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_delete')); ?>">
                    <input type="hidden" id="sentientai-kb-index-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_index')); ?>">
                    <input type="hidden" id="sentientai-kb-scrape-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_scrape')); ?>">
                    <div class="sai-kb-dropzone" id="sentientai-kb-dropzone" tabindex="0" role="button" aria-label="<?php esc_attr_e('Upload knowledge base file', 'sentient-ai'); ?>">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="#94a3b8"><path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14C0 17.31 2.69 20 6 20H19C21.76 20 24 17.76 24 15C24 12.36 21.95 10.22 19.35 10.04M13 12V16H11V12H8L12 8 16 12H13Z"/></svg>
                        <p class="sai-kb-dropzone-text"><?php esc_html_e('Drag & drop a file here, or click to browse', 'sentient-ai'); ?></p>
                        <p class="sai-kb-dropzone-hint"><?php esc_html_e('Supported: TXT, MD, PDF, DOCX — maximum 5 MB', 'sentient-ai'); ?></p>
                        <input type="file" id="sentientai-kb-file-input" accept=".txt,.md,.pdf,.docx" style="display:none;">
                    </div>
                    <div id="sentientai-kb-result" style="display:none;margin-top:20px;"></div>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.95-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/></svg>
                            <?php esc_html_e('Add Website URL', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <p style="color:#64748b;margin-bottom:16px;"><?php esc_html_e('Scrape a public webpage and add its text content to the knowledge base. The page will appear as a new KB file, ready to be indexed for search.', 'sentient-ai'); ?></p>
                    <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
                        <div class="sai-field" style="flex:1;min-width:280px;margin-bottom:0;">
                            <label class="sai-label"><?php esc_html_e('Website URL', 'sentient-ai'); ?></label>
                            <input type="url" id="sentientai-kb-url-input" class="sai-input" placeholder="https://example.com/page" />
                        </div>
                        <button type="button" id="sentientai-kb-scrape-btn" class="sai-btn sai-btn-primary" style="height:42px;white-space:nowrap;">
                            <?php esc_html_e('Scrape & Add', 'sentient-ai'); ?>
                        </button>
                    </div>
                    <div id="sentientai-kb-scrape-status" style="margin-top:12px;display:none;"></div>

                    <?php if (class_exists('\SentientAi\Language_Handler') && \SentientAi\Language_Handler::is_auto_translate_content_enabled()) : ?>
                    <div style="margin-top:16px;padding-top:16px;border-top:1px solid #f1f5f9;">
                        <button type="button" id="sentientai-kb-translate-btn" class="sai-btn" style="white-space:nowrap;">
                            <?php esc_html_e('Translate Existing Content', 'sentient-ai'); ?>
                        </button>
                        <input type="hidden" id="sentientai-kb-translate-nonce" value="<?php echo esc_attr(wp_create_nonce('sentient_ai_kb_translate')); ?>" />
                        <span style="margin-left:10px;font-size:12px;color:#94a3b8;"><?php esc_html_e('Queue translation of all KB files and FAQs into your available languages (processed in the background).', 'sentient-ai'); ?></span>
                        <div id="sentientai-kb-translate-status" style="margin-top:12px;display:none;"></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M20 6H12L10 4H4C2.9 4 2 4.9 2 6V18C2 19.1 2.9 20 4 20H20C21.1 20 22 19.1 22 18V8C22 6.9 21.1 6 20 6Z"/></svg>
                            <?php esc_html_e('Knowledge Base Files', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <?php $kb_files = KB_Handler::get_files(50); ?>
                    <?php if (empty($kb_files)): ?>
                        <p style="color:#94a3b8;font-size:14px;margin:0;" id="sentientai-kb-empty"><?php esc_html_e('No files uploaded yet. Upload a document above to get started.', 'sentient-ai'); ?></p>
                    <?php endif; ?>
                    <div id="sentientai-kb-file-list" style="<?php echo empty($kb_files) ? 'display:none;' : ''; ?>">
                        <div class="sai-kb-file-list-header">
                            <span class="sai-kb-file-count"><?php printf(esc_html('%d file(s)'), count($kb_files)); ?></span>
                        </div>
                        <div class="sai-kb-file-list">
                            <?php foreach ($kb_files as $kb_file): ?>
                                <div class="sai-kb-file-row" data-id="<?php echo esc_attr($kb_file->id); ?>">
                                    <div class="sai-kb-file-info">
                                        <span class="sai-kb-file-icon">📄</span>
                                        <span class="sai-kb-file-name"><?php echo esc_html($kb_file->filename); ?></span>
                                        <span class="sai-kb-file-type"><?php echo esc_html(strtoupper($kb_file->file_type)); ?></span>
                                        <span class="sai-kb-file-size"><?php echo esc_html(size_format($kb_file->file_size)); ?></span>
                                        <span class="sai-kb-file-words"><?php echo esc_html(number_format_i18n($kb_file->word_count)); ?> <?php esc_html_e('words', 'sentient-ai'); ?></span>
                                        <span class="sai-kb-file-chunks"><?php echo esc_html($kb_file->chunk_count ?? 0); ?> <?php esc_html_e('chunks', 'sentient-ai'); ?></span>
                                        <span class="sai-kb-file-status sai-kb-status-<?php echo esc_attr($kb_file->status); ?>"><?php echo esc_html(ucfirst($kb_file->status)); ?></span>
                                    </div>
                                    <?php if ($kb_file->status === 'processed' && !empty($kb_file->chunk_count)): ?>
                                        <button type="button" class="sai-kb-file-index" data-id="<?php echo esc_attr($kb_file->id); ?>"><?php esc_html_e('Index for Search', 'sentient-ai'); ?></button>
                                    <?php endif; ?>
                                    <button type="button" class="sai-kb-file-delete" data-id="<?php echo esc_attr($kb_file->id); ?>" aria-label="<?php esc_attr_e('Delete file', 'sentient-ai'); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19 4h-3.5l-1-1h-5l-1 1H5v2h14M6 19a2 2 0 002 2h8a2 2 0 002-2V7H6v12z"/></svg>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($last_training): ?>
            <div class="sai-card">
                <div class="sai-card-hdr">
                    <div>
                        <h2>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M9 17H7V10H9V17M13 17H11V7H13V17M17 17H15V13H17V17M19.5 19.1H4.5V5H19.5V19.1Z"/></svg>
                            <?php esc_html_e('Training History', 'sentient-ai'); ?>
                        </h2>
                    </div>
                </div>
                <div class="sai-card-body">
                    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:16px;">
                        <div style="display:flex;justify-content:space-between;padding:10px 14px;background:#f8fafc;border-radius:8px;">
                            <span style="color:#64748b;font-size:14px;"><?php esc_html_e('Content Type:', 'sentient-ai'); ?></span>
                            <strong style="font-size:14px;"><?php echo esc_html(ucfirst($last_training['post_type'])); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;padding:10px 14px;background:#f8fafc;border-radius:8px;">
                            <span style="color:#64748b;font-size:14px;"><?php esc_html_e('Items Trained:', 'sentient-ai'); ?></span>
                            <strong style="font-size:14px;"><?php echo esc_html($last_training['count']); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;padding:10px 14px;background:#f8fafc;border-radius:8px;">
                            <span style="color:#64748b;font-size:14px;"><?php esc_html_e('Training Date:', 'sentient-ai'); ?></span>
                            <strong style="font-size:14px;"><?php echo esc_html(gmdate('F j, Y @ g:i A', $last_training['timestamp'])); ?></strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;padding:10px 14px;background:#f8fafc;border-radius:8px;">
                            <span style="color:#64748b;font-size:14px;"><?php esc_html_e('File ID:', 'sentient-ai'); ?></span>
                            <code style="font-size:13px;background:#e2e8f0;padding:2px 8px;border-radius:4px;"><?php echo esc_html($last_training['file_id']); ?></code>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
    public static function handle_preview_request() {
        check_ajax_referer('sentient_ai_train_assistant', 'sentient_ai_train_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error();
        }

        Logger::debug('[sentientai Preview] Preview handler triggered.');

        $free_post_types = ['sentient_ai_faq', 'product'];
        $selected_post_type = isset($_POST['sentient_ai_train_post_type'])
            ? sanitize_text_field(wp_unslash($_POST['sentient_ai_train_post_type']))
            : 'sentient_ai_faq';

        $selected_fields = isset($_POST['sentient_ai_fields']) && is_array($_POST['sentient_ai_fields'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['sentient_ai_fields']))
            : ['title', 'content'];

        Logger::debug('[sentientai Preview] Post type: ' . esc_html($selected_post_type));
        Logger::debug('[sentientai Preview] Fields: ' . esc_html(implode(', ', $selected_fields)));

        if (!in_array($selected_post_type, $free_post_types, true) && !get_option('sentient_ai_is_pro')) {
            wp_send_json_error();
        }

        $posts = get_posts([
            'post_type'   => $selected_post_type,
            'numberposts' => 100, // Limit for performance
            'post_status' => 'publish',
            'no_found_rows' => true,
        ]);

        Logger::debug('[sentientai Preview] Posts found: ' . count($posts));

        $content = self::generate_training_content($posts, $selected_fields);

        Logger::debug('[sentientai Preview] Preview content length: ' . esc_html(strlen($content)));

        if (empty($content)) {
            Logger::debug('[sentientai Preview] No content generated for preview.');
            wp_send_json_error(['message' => esc_html__('No content generated', 'sentient-ai')]);
        }

        wp_send_json_success(['content' => $content]);
    }

    /**
     * Parse an uploaded knowledge base file and return extracted text preview.
     * No persistence — validation/parse only (Part 2 scope).
     */
    public static function handle_kb_file_parse() {
        check_ajax_referer('sentient_ai_kb_parse', 'kb_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        if (!isset($_FILES['kb_file']) || !is_array($_FILES['kb_file'])) {
            wp_send_json_error(['message' => esc_html__('No file received.', 'sentient-ai')]);
        }

        $file = $_FILES['kb_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated below

        if (!empty($file['error']) || !is_uploaded_file($file['tmp_name'])) {
            wp_send_json_error(['message' => esc_html__('File upload failed. Please try again.', 'sentient-ai')]);
        }

        $max_bytes = 5 * 1024 * 1024; // 5 MB
        if ((int) $file['size'] > $max_bytes) {
            /* translators: %s: maximum allowed file size */
            wp_send_json_error(['message' => sprintf(esc_html__('File is too large. Maximum allowed size is %s.', 'sentient-ai'), size_format($max_bytes))]);
        }

        $allowed = File_Parser::get_supported_extensions();
        $filename = sanitize_file_name(wp_unslash($file['name']));
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed, true)) {
            /* translators: %s: comma-separated list of supported extensions */
            wp_send_json_error(['message' => sprintf(esc_html__('Unsupported file type (%1$s). Supported: %2$s.', 'sentient-ai'), '.' . $ext, implode(', ', $allowed))]);
        }

        // Server-side real type check (extension alone can lie).
        $check = wp_check_filetype_and_ext($file['tmp_name'], $filename);
        if (!empty($check['ext']) && !in_array(strtolower($check['ext']), $allowed, true)) {
            wp_send_json_error(['message' => esc_html__('The file contents do not match its extension.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Parsing file: ' . esc_html($filename));

        $result = File_Parser::parse($file['tmp_name'], File_Parser::MAX_FILE_SIZE, $filename);

        if (empty($result['success'])) {
            Logger::debug('[sentientai KB] Parse failed: ' . esc_html($result['error']));
            wp_send_json_error(['message' => $result['error']]);
        }

        $preview_limit = 4000;
        $full_length   = strlen($result['text']);
        $preview       = mb_substr($result['text'], 0, $preview_limit, 'UTF-8');

        // Store full text in transient so save step can retrieve it.
        $token = wp_generate_password(32, false);
        set_transient('sai_kb_preview_' . $token, $result['text'], HOUR_IN_SECONDS);

        Logger::debug('[sentientai KB] Parsed OK: ' . esc_html((string) $result['words']) . ' words');

        wp_send_json_success([
            'filename'      => $filename,
            'type'          => strtoupper($ext),
            'size'          => size_format((int) $file['size']),
            'words'         => (int) $result['words'],
            'chars_total'   => $full_length,
            'preview'       => $preview,
            'truncated'     => $full_length > $preview_limit,
            'token'         => $token,
        ]);
    }

    /**
     * Save a parsed KB file to the database and filesystem.
     * Also handles file list refresh (list_only=1).
     */
    public static function handle_kb_file_save() {
        check_ajax_referer('sentient_ai_kb_save', 'kb_save_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        // File list refresh mode.
        if (!empty($_POST['list_only'])) {
            $files = KB_Handler::get_files(50);
            if (empty($files)) {
                wp_send_json_success(['empty' => true]);
            }
            ob_start();
            self::render_kb_file_list($files);
            $html = ob_get_clean();
            wp_send_json_success(['html' => $html]);
        }

        // Save mode.
        $filename = isset($_POST['filename']) ? sanitize_file_name(wp_unslash($_POST['filename'])) : '';
        $filetype = isset($_POST['filetype']) ? sanitize_text_field(wp_unslash($_POST['filetype'])) : '';
        $filesize = isset($_POST['filesize']) ? sanitize_text_field(wp_unslash($_POST['filesize'])) : '';
        $token    = isset($_POST['preview_token']) ? sanitize_text_field(wp_unslash($_POST['preview_token'])) : '';

        // Retrieve full text from transient via token.
        $preview = '';
        if (!empty($token)) {
            $preview = get_transient('sai_kb_preview_' . $token);
            if (is_string($preview)) {
                delete_transient('sai_kb_preview_' . $token);
            } else {
                $preview = '';
            }
        }

        if (empty($filename) || empty($preview)) {
            wp_send_json_error(['message' => esc_html__('Missing file data.', 'sentient-ai')]);
        }

        $size_bytes = (int) $filesize;
        $user_id    = get_current_user_id();

        Logger::debug('[sentientai KB] Saving file: ' . esc_html($filename));

        $id = KB_Handler::save_file($filename, $filetype, $size_bytes, $preview, $user_id);

        if (!$id) {
            wp_send_json_error(['message' => esc_html__('Failed to save file to the database.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Saved file #' . $id);

        // Queue background translation when auto-translate is enabled.
        if (class_exists('\SentientAi\Language_Handler')) {
            \SentientAi\Language_Handler::queue_kb_file_translation($id);
        }

        wp_send_json_success([
            'id'       => $id,
            'filename' => $filename,
            'message'  => esc_html__('File saved successfully.', 'sentient-ai'),
        ]);
    }

    /**
     * Delete a KB file.
     */
    public static function handle_kb_file_delete() {
        check_ajax_referer('sentient_ai_kb_delete', 'kb_file_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        $id = isset($_POST['file_id']) ? (int) $_POST['file_id'] : 0;

        if ($id <= 0) {
            wp_send_json_error(['message' => esc_html__('Invalid file ID.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Deleting file #' . $id);

        $deleted = KB_Handler::delete_file($id);

        if (!$deleted) {
            wp_send_json_error(['message' => esc_html__('File not found or could not be deleted.', 'sentient-ai')]);
        }

        wp_send_json_success(['id' => $id]);
    }

    /**
     * Generate embeddings for a KB file's chunks so it becomes searchable.
     */
    public static function handle_kb_file_index() {
        check_ajax_referer('sentient_ai_kb_index', 'kb_index_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        $id = isset($_POST['file_id']) ? (int) $_POST['file_id'] : 0;

        if ($id <= 0) {
            wp_send_json_error(['message' => esc_html__('Invalid file ID.', 'sentient-ai')]);
        }

        $file = KB_Handler::get_file($id);
        if (!$file) {
            wp_send_json_error(['message' => esc_html__('File not found.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Indexing file #' . $id);

        $result = KB_Handler::index_file($id);

        wp_send_json_success([
            'id'      => $id,
            'indexed' => $result['indexed'],
            'skipped' => $result['skipped'],
            'status'  => $file->status === 'indexed' ? 'indexed' : KB_Handler::get_file($id)->status,
            'message' => sprintf(
                esc_html__('Indexed %1$d chunk(s), %2$d skipped.', 'sentient-ai'),
                $result['indexed'],
                $result['skipped']
            ),
        ]);
    }

    /**
     * Scrape a public URL and add it as a knowledge base file.
     */
    public static function handle_kb_url_scrape() {
        check_ajax_referer('sentient_ai_kb_scrape', 'kb_scrape_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';

        if (empty($url)) {
            wp_send_json_error(['message' => esc_html__('Please enter a URL.', 'sentient-ai')]);
        }

        if (!Web_Scraper::is_valid_url($url)) {
            wp_send_json_error(['message' => esc_html__('Invalid URL. Only http/https URLs are supported.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Scraping URL: ' . esc_url($url));

        $result = Web_Scraper::scrape($url);

        if (empty($result['success'])) {
            wp_send_json_error(['message' => $result['error']]);
        }

        $text = $result['text'];

        // Derive a display filename from the page title or URL host.
        $filename = !empty($result['title'])
            ? sanitize_file_name($result['title']) . '.txt'
            : self::url_to_filename($url);

        $user_id = get_current_user_id();
        $id = KB_Handler::save_file($filename, 'txt', strlen($text), $text, $user_id);

        if (!$id) {
            wp_send_json_error(['message' => esc_html__('Failed to save the scraped content to the knowledge base.', 'sentient-ai')]);
        }

        Logger::debug('[sentientai KB] Saved scraped URL as file #' . $id);

        // Queue background translation when auto-translate is enabled.
        if (class_exists('\SentientAi\Language_Handler')) {
            \SentientAi\Language_Handler::queue_kb_file_translation($id);
        }

        wp_send_json_success([
            'id'       => $id,
            'filename' => $filename,
            'message'  => sprintf(
                /* translators: %s: page title or URL */
                esc_html__('Added "%1$s" to the knowledge base. Next step: click "Index for Search".', 'sentient-ai'),
                $filename
            ),
        ]);
    }

    /**
     * Queue translation for all existing KB files and published FAQs.
     * Only used when Auto-Translate New Content is enabled.
     */
    public static function handle_translate_all_content() {
        check_ajax_referer('sentient_ai_kb_translate', 'kb_translate_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied.', 'sentient-ai')]);
        }

        if (!class_exists('\SentientAi\Language_Handler') || !\SentientAi\Language_Handler::is_auto_translate_content_enabled()) {
            wp_send_json_error(['message' => esc_html__('Enable "Auto-Translate New Content" first (Multilingual Chatbot settings).', 'sentient-ai')]);
        }

        $queued = 0;

        // Queue all KB files.
        $files = KB_Handler::get_files(1000);
        if (is_array($files)) {
            foreach ($files as $file) {
                if (!empty($file->id)) {
                    $queued += \SentientAi\Language_Handler::queue_kb_file_translation($file->id);
                }
            }
        }

        // Queue all published FAQs.
        $faqs = get_posts([
            'post_type'      => 'sentient_ai_faq',
            'post_status'    => 'publish',
            'posts_per_page' => 1000,
            'fields'         => 'ids',
        ]);
        foreach ($faqs as $faq_id) {
            $queued += \SentientAi\Language_Handler::queue_faq_translation($faq_id);
        }

        wp_send_json_success([
            'queued'  => $queued,
            'message' => sprintf(
                /* translators: %d: number of jobs queued */
                esc_html__('%d translation job(s) queued. They will be processed in the background.', 'sentient-ai'),
                $queued
            ),
        ]);
    }

    /**
     * Convert a URL into a safe filename.
     *
     * @param string $url Full URL.
     * @return string Safe filename ending in .txt
     */
    private static function url_to_filename($url) {
        $host = wp_parse_url($url, PHP_URL_HOST) ?: 'page';
        $path = wp_parse_url($url, PHP_URL_PATH) ?: '';
        $name = $host . str_replace(['/', '\\', '?', '&', '=', '#', ':', '*', '"', '<', '>', '|'], '-', $path);
        $name = trim($name, '-');
        if ('' === $name) {
            $name = $host;
        }
        $name = substr($name, 0, 200);
        return sanitize_file_name($name) . '.txt';
    }

    /**
     * Render KB file list rows (used by AJAX refresh and initial page load).
     *
     * @param array $files Array of KB file objects.
     */
    private static function render_kb_file_list($files) {
        ?>
        <div class="sai-kb-file-list-header">
            <span class="sai-kb-file-count"><?php printf(esc_html('%d file(s)'), count($files)); ?></span>
        </div>
        <div class="sai-kb-file-list">
            <?php foreach ($files as $kb_file): ?>
                <div class="sai-kb-file-row" data-id="<?php echo esc_attr($kb_file->id); ?>">
                    <div class="sai-kb-file-info">
                        <span class="sai-kb-file-icon">📄</span>
                        <span class="sai-kb-file-name"><?php echo esc_html($kb_file->filename); ?></span>
                        <span class="sai-kb-file-type"><?php echo esc_html(strtoupper($kb_file->file_type)); ?></span>
                        <span class="sai-kb-file-size"><?php echo esc_html(size_format($kb_file->file_size)); ?></span>
                        <span class="sai-kb-file-words"><?php echo esc_html(number_format_i18n($kb_file->word_count)); ?> <?php esc_html_e('words', 'sentient-ai'); ?></span>
                        <span class="sai-kb-file-chunks"><?php echo esc_html($kb_file->chunk_count ?? 0); ?> <?php esc_html_e('chunks', 'sentient-ai'); ?></span>
                        <span class="sai-kb-file-status sai-kb-status-<?php echo esc_attr($kb_file->status); ?>"><?php echo esc_html(ucfirst($kb_file->status)); ?></span>
                    </div>
                    <?php if ($kb_file->status === 'processed' && !empty($kb_file->chunk_count)): ?>
                        <button type="button" class="sai-kb-file-index" data-id="<?php echo esc_attr($kb_file->id); ?>"><?php esc_html_e('Index for Search', 'sentient-ai'); ?></button>
                    <?php endif; ?>
                    <button type="button" class="sai-kb-file-delete" data-id="<?php echo esc_attr($kb_file->id); ?>" aria-label="<?php esc_attr_e('Delete file', 'sentient-ai'); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19 4h-3.5l-1-1h-5l-1 1H5v2h14M6 19a2 2 0 002 2h8a2 2 0 002-2V7H6v12z"/></svg>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
}
