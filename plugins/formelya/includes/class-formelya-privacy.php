<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Privacy {

    public static function init() {
        add_filter(
            'wp_privacy_personal_data_exporters',
            [__CLASS__, 'register_exporter']
        );

        add_filter(
            'wp_privacy_personal_data_erasers',
            [__CLASS__, 'register_eraser']
        );
    }

    public static function register_exporter($exporters) {
        $exporters['formelya'] = [
            'exporter_friendly_name' => 'Formelya',
            'callback' => [__CLASS__, 'export_personal_data'],
        ];

        return $exporters;
    }

    public static function register_eraser($erasers) {
        $erasers['formelya'] = [
            'eraser_friendly_name' => 'Formelya',
            'callback' => [__CLASS__, 'erase_personal_data'],
        ];

        return $erasers;
    }

    public static function export_personal_data($email_address, $page = 1) {
        global $wpdb;

        $email_address = sanitize_email($email_address);
        $page = max(1, absint($page));
        $number = 50;
        $offset = ($page - 1) * $number;

        if (!$email_address || !is_email($email_address)) {
            return [
                'data' => [],
                'done' => true,
            ];
        }

        $table = Formelya_Core::entries_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i
                 WHERE respondent_email = %s
                 ORDER BY id ASC
                 LIMIT %d OFFSET %d',
                $table,
                $email_address,
                $number,
                $offset
            )
        );

        $data = [];

        foreach ($rows as $entry) {
            $form = Formelya_Core::get_form((int) $entry->form_id);
            $answers = Formelya_Core::decode($entry->answers);
            $files = Formelya_Core::decode($entry->files);

            $item = [
                [
                    'name' => __('Questionnaire', 'formelya'),
                    'value' => $form ? $form->title : ('#' . (int) $entry->form_id),
                ],
                [
                    'name' => __('Statut', 'formelya'),
                    'value' => sanitize_text_field($entry->status),
                ],
                [
                    'name' => __('Adresse e-mail', 'formelya'),
                    'value' => sanitize_email($entry->respondent_email),
                ],
                [
                    'name' => __('Date de début', 'formelya'),
                    'value' => sanitize_text_field((string) $entry->started_at),
                ],
                [
                    'name' => __('Date de validation', 'formelya'),
                    'value' => sanitize_text_field((string) $entry->completed_at),
                ],
            ];

            foreach ((array) $answers as $key => $value) {
                if (is_array($value)) {
                    $value = implode(', ', array_map('sanitize_text_field', $value));
                } else {
                    $value = sanitize_textarea_field((string) $value);
                }

                $item[] = [
                    /* translators: %s: questionnaire field identifier. */
                    'name' => sprintf(__('Réponse %s', 'formelya'), sanitize_key($key)),
                    'value' => $value,
                ];
            }

            foreach ((array) $files as $field => $group) {
                foreach ((array) $group as $file) {
                    $item[] = [
                        /* translators: %s: questionnaire file field identifier. */
                        'name' => sprintf(__('Fichier %s', 'formelya'), sanitize_key($field)),
                        'value' => sanitize_file_name($file['name'] ?? ''),
                    ];
                }
            }

            $data[] = [
                'group_id' => 'formelya-responses',
                'group_label' => __('Réponses Formelya', 'formelya'),
                'item_id' => 'formelya-entry-' . (int) $entry->id,
                'data' => $item,
            ];
        }

        return [
            'data' => $data,
            'done' => count($rows) < $number,
        ];
    }

    public static function erase_personal_data($email_address, $page = 1) {
        global $wpdb;

        $email_address = sanitize_email($email_address);
        $page = max(1, absint($page));
        $number = 50;

        if (!$email_address || !is_email($email_address)) {
            return [
                'items_removed' => false,
                'items_retained' => false,
                'messages' => [],
                'done' => true,
            ];
        }

        $table = Formelya_Core::entries_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i
                 WHERE respondent_email = %s
                 ORDER BY id ASC
                 LIMIT %d',
                $table,
                $email_address,
                $number
            )
        );

        $removed = false;
        $messages = [];

        foreach ($rows as $entry) {
            Formelya_Core::delete_entry_files($entry);

            $deleted = $wpdb->delete(
                $table,
                ['id' => (int) $entry->id],
                ['%d']
            );

            if ($deleted) {
                $removed = true;
            } else {
                $messages[] =
                    sprintf(
                        /* translators: %d: questionnaire response ID. */
                        __('Impossible de supprimer la réponse Formelya #%d.', 'formelya'),
                        (int) $entry->id
                    );
            }
        }

        return [
            'items_removed' => $removed,
            'items_retained' => !empty($messages),
            'messages' => $messages,
            'done' => count($rows) < $number,
        ];
    }
}
