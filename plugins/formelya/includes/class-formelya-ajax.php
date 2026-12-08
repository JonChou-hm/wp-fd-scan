<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Ajax {
    public static function init() {
        add_action('wp_ajax_formelya_save', [__CLASS__, 'save']);
        add_action('wp_ajax_nopriv_formelya_save', [__CLASS__, 'save']);
        add_action('wp_ajax_formelya_complete', [__CLASS__, 'complete']);
        add_action('wp_ajax_nopriv_formelya_complete', [__CLASS__, 'complete']);
        add_action('admin_post_formelya_download_file', [__CLASS__, 'download_file']);
    }

    private static function verify_request() {
        $request_method = sanitize_key(
            wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')
        );

        if (strtoupper($request_method) !== 'POST') {
            wp_send_json_error(['message' => __('Méthode invalide.', 'formelya')], 405);
        }

        check_ajax_referer('formelya_public', 'nonce');

        if (!empty($_POST['website'])) {
            wp_send_json_error(['message' => __('Requête invalide.', 'formelya')], 400);
        }
    }

    private static function resolve_entry($form, $token) {
        global $wpdb;

        if (!$form || empty($form->id)) {
            wp_send_json_error(['message' => __('Questionnaire invalide.', 'formelya')], 400);
        }

        if ($token !== '') {
            if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
                wp_send_json_error(['message' => __('Lien invalide.', 'formelya')], 400);
            }

            $entry = Formelya_Core::get_entry_by_token($token);

            if (!$entry || (int) $entry->form_id !== (int) $form->id) {
                wp_send_json_error(['message' => __('Lien invalide.', 'formelya')], 404);
            }

            return $entry;
        }

        self::throttle_new_entry();

        $token = Formelya_Core::token();
        $now = current_time('mysql');

        $inserted = $wpdb->insert(
            Formelya_Core::entries_table(),
            [
                'form_id' => (int) $form->id,
                'token' => $token,
                'status' => 'draft',
                'answers' => wp_json_encode([]),
                'files' => wp_json_encode([]),
                'started_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
                'ip_hash' => self::ip_hash(),
            ]
        );

        if ($inserted === false) {
            wp_send_json_error(
                ['message' => __('Impossible de créer la réponse.', 'formelya')],
                500
            );
        }

        return Formelya_Core::get_entry((int) $wpdb->insert_id);
    }

    private static function throttle_new_entry() {
        $hash = self::ip_hash();

        if ($hash === '') {
            return;
        }

        $key = 'formelya_new_' . substr($hash, 0, 32);
        $count = (int) get_transient($key);

        /*
         * Limite uniquement la création de nouvelles réponses.
         * Les sauvegardes suivantes avec token ne sont pas concernées.
         */
        if ($count >= 30) {
            wp_send_json_error(
                ['message' => __('Trop de tentatives. Merci de réessayer plus tard.', 'formelya')],
                429
            );
        }

        set_transient($key, $count + 1, HOUR_IN_SECONDS);
    }

    public static function save() {
        self::verify_request();

        $form = Formelya_Core::get_form(absint($_POST['form_id'] ?? 0));
        if (!$form || $form->status !== 'publish') {
            wp_send_json_error(['message' => __('Questionnaire introuvable.', 'formelya')], 404);
        }

        $entry = self::resolve_entry($form, sanitize_text_field(wp_unslash($_POST['token'] ?? '')));
        if ($entry->status === 'completed') {
            wp_send_json_error(['message' => __('Ce questionnaire est déjà verrouillé.', 'formelya')], 409);
        }

        $raw_answers = isset($_POST['answers'])
            ? wp_unslash((array) $_POST['answers'])
            : [];

        $answers = self::sanitize_answers(
            Formelya_Core::decode($form->schema),
            $raw_answers
        );
        $files = Formelya_Core::decode($entry->files);
        $files = self::handle_files($entry, $files, false, Formelya_Core::decode($form->schema));
        $email = self::extract_email($form, $answers, $entry->respondent_email);

        global $wpdb;
        $wpdb->update(Formelya_Core::entries_table(), [
            'status' => 'draft',
            'respondent_email' => $email,
            'answers' => wp_json_encode($answers, JSON_UNESCAPED_UNICODE),
            'files' => wp_json_encode($files, JSON_UNESCAPED_UNICODE),
            'started_at' => $entry->started_at ?: current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $entry->id]);

        wp_send_json_success([
            'token' => $entry->token,
            'url' => Formelya_Core::public_url($form, $entry->token),
        ]);
    }

    public static function complete() {
        self::verify_request();

        $form = Formelya_Core::get_form(absint($_POST['form_id'] ?? 0));
        if (!$form || $form->status !== 'publish') {
            wp_send_json_error(['message' => __('Questionnaire introuvable.', 'formelya')], 404);
        }

        $entry = self::resolve_entry($form, sanitize_text_field(wp_unslash($_POST['token'] ?? '')));
        if ($entry->status === 'completed') {
            wp_send_json_success(['locked' => true, 'message' => Formelya_Core::form_settings($form)['success_message']]);
        }

        $schema = Formelya_Core::decode($form->schema);
        $raw_answers = isset($_POST['answers'])
            ? wp_unslash((array) $_POST['answers'])
            : [];

        $answers = self::sanitize_answers(
            $schema,
            $raw_answers
        );
        $files = Formelya_Core::decode($entry->files);
        $files = self::handle_files($entry, $files, true, $schema);

        $errors = self::validate($schema, $answers, $files);
        $global = Formelya_Core::settings();
        if ($global['privacy_text'] !== '' && empty($_POST['formelya_consent'])) {
            $errors['_consent'] = __('Le consentement est obligatoire.', 'formelya');
        }
        if ($errors) {
            wp_send_json_error(['message' => __('Merci de compléter les champs obligatoires.', 'formelya'), 'errors' => $errors], 422);
        }

        $email = self::extract_email($form, $answers, $entry->respondent_email);
        $now = current_time('mysql');

        global $wpdb;
        $wpdb->update(Formelya_Core::entries_table(), [
            'status' => 'completed',
            'respondent_email' => $email,
            'answers' => wp_json_encode($answers, JSON_UNESCAPED_UNICODE),
            'files' => wp_json_encode($files, JSON_UNESCAPED_UNICODE),
            'schema_snapshot' => wp_json_encode($schema, JSON_UNESCAPED_UNICODE),
            'started_at' => $entry->started_at ?: $now,
            'completed_at' => $now,
            'updated_at' => $now,
        ], ['id' => $entry->id]);

        Formelya_Email::completed((int) $entry->id);

        wp_send_json_success([
            'locked' => true,
            'message' => Formelya_Core::form_settings($form)['success_message'],
        ]);
    }

    private static function sanitize_answers($schema, $raw_answers) {
        $raw_answers = is_array($raw_answers) ? $raw_answers : [];
        $out = [];

        foreach ($schema as $question) {
            if ($question['type'] === 'section' || $question['type'] === 'file') {
                continue;
            }
            $id = $question['id'];
            $value = $raw_answers[$id] ?? '';

            if ($question['type'] === 'checkbox') {
                $clean = [];
                foreach ((array) $value as $item) {
                    $item = sanitize_text_field($item);
                    if (in_array($item, (array) $question['options'], true)) {
                        $clean[] = $item;
                    }
                }
                $out[$id] = array_values(array_unique($clean));
                continue;
            }

            if (in_array($question['type'], ['radio', 'select'], true)) {
                $value = sanitize_text_field($value);
                $out[$id] = in_array($value, (array) $question['options'], true) ? $value : '';
                continue;
            }

            if ($question['type'] === 'rating') {
                $rating = is_numeric($value) ? (int) $value : -1;
                $out[$id] = ($rating >= 0 && $rating <= 10) ? (string) $rating : '';
                continue;
            }

            if ($question['type'] === 'email') {
                $out[$id] = sanitize_email($value);
            } elseif ($question['type'] === 'textarea') {
                $out[$id] = sanitize_textarea_field($value);
            } else {
                $out[$id] = sanitize_text_field($value);
            }
        }

        return $out;
    }

    private static function validate($schema, $answers, $files) {
        $errors = [];
        foreach ($schema as $question) {
            if ($question['type'] === 'section' || empty($question['required'])) {
                continue;
            }
            if (!self::condition_matches($question, $answers)) {
                continue;
            }
            $id = $question['id'];
            if ($question['type'] === 'file') {
                if (empty($files[$id])) {
                    $errors[$id] = __('Ce fichier est obligatoire.', 'formelya');
                }
                continue;
            }
            $value = $answers[$id] ?? '';
            if ((is_array($value) && !$value) || (!is_array($value) && trim((string) $value) === '')) {
                $errors[$id] = __('Ce champ est obligatoire.', 'formelya');
            }
        }
        return $errors;
    }

    private static function condition_matches($question, $answers) {
        $condition = $question['condition'] ?? [];
        if (empty($condition['field'])) {
            return true;
        }
        $actual = $answers[$condition['field']] ?? '';
        if (is_array($actual)) {
            $actual_text = implode(' | ', $actual);
        } else {
            $actual_text = (string) $actual;
        }
        $expected = (string) ($condition['value'] ?? '');
        switch ($condition['operator'] ?? 'equals') {
            case 'not_equals':
                return $actual_text !== $expected;
            case 'contains':
                return stripos($actual_text, $expected) !== false;
            default:
                return $actual_text === $expected;
        }
    }

    private static function handle_files($entry, $files, $final, $schema = []) {
        if (
            empty($_FILES['files']) ||
            empty($_FILES['files']['name']) ||
            !is_array($_FILES['files']['name'])
        ) {
            return $files;
        }

        $allowed_fields = [];

        foreach ((array) $schema as $question) {
            if (
                ($question['type'] ?? '') === 'file' &&
                !empty($question['id'])
            ) {
                $allowed_fields[sanitize_key($question['id'])] = true;
            }
        }

        if (!$allowed_fields) {
            return $files;
        }

        $settings = Formelya_Core::settings();
        $max = max(1, (int) $settings['max_upload_mb']) * 1024 * 1024;

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];

        $upload = wp_upload_dir();

        if (!empty($upload['error'])) {
            return $files;
        }

        $dir = trailingslashit($upload['basedir']) . 'formelya-private';

        if (!wp_mkdir_p($dir)) {
            return $files;
        }

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (!WP_Filesystem(false, $dir, true)) {
            return $files;
        }

        global $wp_filesystem;

        if (!$wp_filesystem->exists($dir . '/index.php')) {
            $wp_filesystem->put_contents(
                $dir . '/index.php',
                "<?php\n// Silence is golden.\n",
                FS_CHMOD_FILE
            );
        }

        if (!$wp_filesystem->exists($dir . '/.htaccess')) {
            $wp_filesystem->put_contents(
                $dir . '/.htaccess',
                "Require all denied\nDeny from all\n",
                FS_CHMOD_FILE
            );
        }

        if (!$wp_filesystem->exists($dir . '/web.config')) {
            $wp_filesystem->put_contents(
                $dir . '/web.config',
                '<?xml version="1.0" encoding="UTF-8"?>' . "\n" .
                '<configuration><system.webServer><authorization>' .
                '<deny users="*" />' .
                '</authorization></system.webServer></configuration>',
                FS_CHMOD_FILE
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
        foreach ($_FILES['files']['name'] as $raw_field => $name) {
            $field = sanitize_key($raw_field);

            if (!isset($allowed_fields[$field])) {
                continue;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
            $error = $_FILES['files']['error'][$raw_field] ?? UPLOAD_ERR_NO_FILE;

            if (
                $name === '' ||
                $error === UPLOAD_ERR_NO_FILE
            ) {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK) {
                continue;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
            $tmp = $_FILES['files']['tmp_name'][$raw_field] ?? '';

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
            $size = (int) ($_FILES['files']['size'][$raw_field] ?? 0);

            if (
                !$tmp ||
                !is_uploaded_file($tmp) ||
                $size < 1 ||
                $size > $max
            ) {
                continue;
            }

            $original_name = sanitize_file_name(wp_unslash($name));

            if ($original_name === '') {
                continue;
            }

            $check = wp_check_filetype_and_ext(
                $tmp,
                $original_name
            );

            $type = $check['type'] ?? '';
            $ext = strtolower($check['ext'] ?? '');

            if (
                !isset($allowed[$type]) ||
                $ext === '' ||
                $allowed[$type] !== $ext
            ) {
                continue;
            }

            do {
                $stored = Formelya_Core::token() . '.' . $ext;
                $destination = trailingslashit($dir) . $stored;
            } while (file_exists($destination));

            if (!function_exists('wp_handle_upload')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $private_upload_dir = static function ($dirs) use ($dir, $upload) {
                $dirs['path'] = $dir;
                $dirs['url'] = trailingslashit($upload['baseurl']) . 'formelya-private';
                $dirs['subdir'] = '/formelya-private';

                return $dirs;
            };

            add_filter('upload_dir', $private_upload_dir);

            $upload_file = [
                'name' => $stored,
                'type' => $type,
                'tmp_name' => $tmp,
                'error' => $error,
                'size' => $size,
            ];

            $moved = wp_handle_upload(
                $upload_file,
                [
                    'test_form' => false,
                    'mimes' => [
                        'jpg' => 'image/jpeg',
                        'png' => 'image/png',
                        'webp' => 'image/webp',
                        'pdf' => 'application/pdf',
                        'doc' => 'application/msword',
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    ],
                    'unique_filename_callback' => static function () use ($stored) {
                        return $stored;
                    },
                ]
            );

            remove_filter('upload_dir', $private_upload_dir);

            if (
                !is_array($moved) ||
                !empty($moved['error']) ||
                empty($moved['file'])
            ) {
                continue;
            }

            $destination = $moved['file'];
            $stored = basename($destination);

            $files[$field] = [[
                'name' => $original_name,
                'stored' => $stored,
                'type' => $type,
                'size' => $size,
            ]];
        }

        return $files;
    }

    private static function extract_email($form, $answers, $fallback = '') {
        foreach (Formelya_Core::decode($form->schema) as $question) {
            if ($question['type'] === 'email' && !empty($answers[$question['id']]) && is_email($answers[$question['id']])) {
                return sanitize_email($answers[$question['id']]);
            }
        }
        return sanitize_email($fallback);
    }

    private static function ip_hash() {
        $ip = sanitize_text_field(
            wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')
        );
        return $ip !== '' ? hash_hmac('sha256', $ip, wp_salt('auth')) : '';
    }

    public static function download_file() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Accès refusé.', 'formelya'));
        }
        $entry_id = absint(wp_unslash($_GET['entry_id'] ?? 0));
        $field = sanitize_key(wp_unslash($_GET['field'] ?? ''));
        $stored = sanitize_file_name(wp_unslash($_GET['file'] ?? ''));

        check_admin_referer(
            'formelya_file_' . $entry_id . '_' . $field
        );

        if (
            !$entry_id ||
            $field === '' ||
            !preg_match(
                '/^[a-f0-9]{64}\.(jpg|png|webp|pdf|doc|docx)$/',
                $stored
            )
        ) {
            wp_die(esc_html__('Fichier invalide.', 'formelya'));
        }

        $entry = Formelya_Core::get_entry($entry_id);
        if (!$entry) {
            wp_die(esc_html__('Fichier introuvable.', 'formelya'));
        }
        $files = Formelya_Core::decode($entry->files);
        $record = null;
        foreach ((array) ($files[$field] ?? []) as $file) {
            if (($file['stored'] ?? '') === $stored) {
                $record = $file;
                break;
            }
        }
        if (!$record) {
            wp_die(esc_html__('Fichier introuvable.', 'formelya'));
        }

        $upload = wp_upload_dir();
        $base_dir = trailingslashit($upload['basedir']) . 'formelya-private';
        $base_real = realpath($base_dir);
        $path_real = realpath(trailingslashit($base_dir) . $stored);

        if (
            !$base_real ||
            !$path_real ||
            strpos(
                $path_real,
                trailingslashit($base_real)
            ) !== 0 ||
            !is_file($path_real)
        ) {
            wp_die(esc_html__('Fichier introuvable.', 'formelya'));
        }

        $download_name = sanitize_file_name(
            $record['name'] ?? __('fichier', 'formelya')
        );

        nocache_headers();

        header('X-Content-Type-Options: nosniff');
        header(
            'Content-Type: ' .
            (!empty($record['type'])
                ? $record['type']
                : 'application/octet-stream')
        );
        header('Content-Length: ' . filesize($path_real));
        header(
            "Content-Disposition: attachment; filename*=UTF-8''" .
            rawurlencode($download_name)
        );

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (!WP_Filesystem(false, $base_dir, true)) {
            wp_die(esc_html__('Impossible de lire le fichier.', 'formelya'));
        }

        global $wp_filesystem;

        $file_contents = $wp_filesystem->get_contents($path_real);

        if ($file_contents === false) {
            wp_die(esc_html__('Impossible de lire le fichier.', 'formelya'));
        }

        echo $file_contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file download.
        exit;
    }
}
