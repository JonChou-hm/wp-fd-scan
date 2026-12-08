<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Core {
    public static function init() {
        add_shortcode('formelya', [__CLASS__, 'shortcode']);
    }

    public static function forms_table() {
        global $wpdb;
        return $wpdb->prefix . 'formelya_forms';
    }

    public static function entries_table() {
        global $wpdb;
        return $wpdb->prefix . 'formelya_entries';
    }

    public static function settings() {
        return wp_parse_args((array) get_option('formelya_settings', []), [
            'brand_name' => get_bloginfo('name'),
            'accent' => '#5b5ff5',
            'background' => '#f5f7fb',
            'card' => '#ffffff',
            'text' => '#111827',
            'notification_email' => get_option('admin_email'),
            'notify_admin' => 'yes',
            'confirmation_email' => 'no',

            'email_from_name' => get_bloginfo('name'),
            'email_from_address' => get_option('admin_email'),

            'admin_email_subject' =>
                __('Nouveau questionnaire complété – {questionnaire}', 'formelya'),

            'admin_email_intro' =>
                __('Un nouveau questionnaire vient d’être complété.', 'formelya'),

            'respondent_email_subject' =>
                __('Questionnaire bien reçu – {questionnaire}', 'formelya'),

            'respondent_email_intro' =>
                __('Votre questionnaire a bien été enregistré et transmis.', 'formelya'),

            'respondent_email_footer' =>
                __('Merci.', 'formelya'),

            'privacy_text' => '',
            'max_upload_mb' => 8,
            'delete_data_on_uninstall' => 'no',
        ]);
    }

    public static function get_form($id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE id = %d LIMIT 1',
                self::forms_table(),
                absint($id)
            )
        );
    }

    public static function get_form_by_slug($slug) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE slug = %s LIMIT 1',
                self::forms_table(),
                sanitize_title($slug)
            )
        );
    }

    public static function get_entry($id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE id = %d LIMIT 1',
                self::entries_table(),
                absint($id)
            )
        );
    }

    public static function get_entry_by_token($token) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE token = %s LIMIT 1',
                self::entries_table(),
                sanitize_text_field($token)
            )
        );
    }

    public static function decode($value, $default = []) {
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : $default;
    }

    public static function token() {
        try {
            return bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            return wp_generate_password(64, false, false);
        }
    }

    public static function public_url($form, $token = '') {
        $base = home_url('/formelya/' . rawurlencode($form->slug) . '/');
        return $token !== '' ? $base . rawurlencode($token) . '/' : $base;
    }

    public static function field_types() {
        return [
            'text' => __('Texte court', 'formelya'),
            'textarea' => __('Texte long', 'formelya'),
            'email' => __('E-mail', 'formelya'),
            'tel' => __('Téléphone', 'formelya'),
            'number' => __('Nombre', 'formelya'),
            'date' => __('Date', 'formelya'),
            'radio' => __('Choix unique', 'formelya'),
            'checkbox' => __('Choix multiples', 'formelya'),
            'select' => __('Liste déroulante', 'formelya'),
            'rating' => __('Note 0 à 10', 'formelya'),
            'file' => __('Fichier / photo', 'formelya'),
            'section' => __('Nouvelle étape / section', 'formelya'),
        ];
    }

    public static function templates() {
        return [
            'custom' => [
                'label' => __('Questionnaire vierge', 'formelya'),
                'description' => __('Partez d’une page blanche.', 'formelya'),
                'schema' => [],
            ],
            'onboarding' => [
                'label' => __('Onboarding client', 'formelya'),
                'description' => __('Coordonnées, besoins, objectifs et informations de démarrage.', 'formelya'),
                'schema' => [
                    ['type' => 'section', 'label' => __('Vos informations', 'formelya')],
                    ['type' => 'text', 'label' => __('Prénom', 'formelya'), 'required' => 1],
                    ['type' => 'text', 'label' => __('Nom', 'formelya'), 'required' => 1],
                    ['type' => 'email', 'label' => __('Adresse e-mail', 'formelya'), 'required' => 1],
                    ['type' => 'tel', 'label' => __('Téléphone', 'formelya')],
                    ['type' => 'section', 'label' => __('Votre projet', 'formelya')],
                    ['type' => 'textarea', 'label' => __('Quel est votre objectif principal ?', 'formelya'), 'required' => 1],
                    ['type' => 'textarea', 'label' => __('Qu’attendez-vous de cet accompagnement ?', 'formelya')],
                ],
            ],
            'satisfaction' => [
                'label' => __('Satisfaction client', 'formelya'),
                'description' => __('Mesurez rapidement la satisfaction et recueillez des commentaires.', 'formelya'),
                'schema' => [
                    ['type' => 'rating', 'label' => __('Quelle note donneriez-vous à votre expérience ?', 'formelya'), 'required' => 1],
                    ['type' => 'radio', 'label' => __('Recommanderiez-vous nos services ?', 'formelya'), 'required' => 1, 'options' => [__('Oui', 'formelya'), __('Non', 'formelya')]],
                    ['type' => 'textarea', 'label' => __('Qu’avez-vous le plus apprécié ?', 'formelya')],
                    ['type' => 'textarea', 'label' => __('Que pourrions-nous améliorer ?', 'formelya')],
                ],
            ],
            'application' => [
                'label' => __('Candidature / admission', 'formelya'),
                'description' => __('Qualifiez un candidat avant un rendez-vous ou une admission.', 'formelya'),
                'schema' => [
                    ['type' => 'text', 'label' => __('Nom complet', 'formelya'), 'required' => 1],
                    ['type' => 'email', 'label' => __('Adresse e-mail', 'formelya'), 'required' => 1],
                    ['type' => 'textarea', 'label' => __('Présentez brièvement votre situation actuelle', 'formelya'), 'required' => 1],
                    ['type' => 'textarea', 'label' => __('Pourquoi souhaitez-vous nous rejoindre ?', 'formelya'), 'required' => 1],
                    ['type' => 'file', 'label' => __('Joindre un document (facultatif)', 'formelya')],
                ],
            ],
            'audit' => [
                'label' => __('Audit / diagnostic', 'formelya'),
                'description' => __('Collectez des informations détaillées avant un audit ou un diagnostic.', 'formelya'),
                'schema' => [
                    ['type' => 'section', 'label' => __('Contexte', 'formelya')],
                    ['type' => 'textarea', 'label' => __('Décrivez votre situation actuelle', 'formelya'), 'required' => 1],
                    ['type' => 'section', 'label' => __('Priorités', 'formelya')],
                    ['type' => 'textarea', 'label' => __('Quels sont vos principaux problèmes ou blocages ?', 'formelya'), 'required' => 1],
                    ['type' => 'rating', 'label' => __('À quel niveau estimez-vous l’urgence de votre besoin ?', 'formelya')],
                ],
            ],
        ];
    }

    public static function normalize_template_schema($schema) {
        $normalized = [];
        foreach ((array) $schema as $i => $question) {
            $question['id'] = 'q' . ($i + 1);
            $question['help'] = $question['help'] ?? '';
            $question['required'] = !empty($question['required']) ? 1 : 0;
            $question['options'] = $question['options'] ?? [];
            $question['condition'] = ['field' => '', 'operator' => 'equals', 'value' => ''];
            $normalized[] = $question;
        }
        return self::sanitize_schema($normalized);
    }

    public static function sanitize_schema($schema) {
        $out = [];
        $used_ids = [];

        foreach ((array) $schema as $i => $question) {
            $type = sanitize_key($question['type'] ?? 'text');
            if (!array_key_exists($type, self::field_types())) {
                $type = 'text';
            }

            $id = sanitize_key($question['id'] ?? ('q' . ($i + 1)));
            if ($id === '' || isset($used_ids[$id])) {
                $id = 'q' . ($i + 1) . '_' . wp_rand(100, 999);
            }
            $used_ids[$id] = true;

            $options = [];
            foreach ((array) ($question['options'] ?? []) as $option) {
                $option = sanitize_text_field($option);
                if ($option !== '') {
                    $options[] = $option;
                }
            }

            $condition = is_array($question['condition'] ?? null) ? $question['condition'] : [];
            $operator = $condition['operator'] ?? 'equals';
            if (!in_array($operator, ['equals', 'not_equals', 'contains'], true)) {
                $operator = 'equals';
            }

            $out[] = [
                'id' => $id,
                'type' => $type,
                'label' => sanitize_text_field($question['label'] ?? ''),
                'help' => sanitize_textarea_field($question['help'] ?? ''),
                'required' => !empty($question['required']) ? 1 : 0,
                'options' => array_values(array_unique($options)),
                'condition' => [
                    'field' => sanitize_key($condition['field'] ?? ''),
                    'operator' => $operator,
                    'value' => sanitize_text_field($condition['value'] ?? ''),
                ],
            ];
        }

        return $out;
    }

    public static function form_settings($form) {
        $global = self::settings();
        $local = $form ? self::decode($form->settings) : [];
        return wp_parse_args($local, [
            'success_message' => __('Merci, votre questionnaire a bien été transmis.', 'formelya'),
            'accent' => $global['accent'],
            'background' => $global['background'],
            'card' => $global['card'],
            'text' => $global['text'],
            'progress' => 1,
            'show_branding' => 0,
        ]);
    }

    public static function delete_entry_files($entry) {
        if (!$entry || empty($entry->files)) {
            return;
        }
        $files = self::decode($entry->files);
        $upload = wp_upload_dir();
        $dir = trailingslashit($upload['basedir']) . 'formelya-private/';
        foreach ($files as $group) {
            foreach ((array) $group as $file) {
                $stored = sanitize_file_name($file['stored'] ?? '');
                if ($stored !== '') {
                    $path = $dir . $stored;
                    if (is_file($path)) {
                        wp_delete_file($path);
                    }
                }
            }
        }
    }

    public static function shortcode($atts) {
        $atts = shortcode_atts(['id' => 0], $atts, 'formelya');
        $form = self::get_form(absint($atts['id']));
        if (!$form || $form->status !== 'publish') {
            return '';
        }
        return Formelya_Frontend::render_form($form, null, true);
    }
}
