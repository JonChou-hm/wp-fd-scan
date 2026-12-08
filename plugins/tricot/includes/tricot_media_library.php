<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Tricot_Media_Library')) {
    class Tricot_Media_Library
    {
        /** @var Tricot */
        private $tricot;

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            if (is_admin()) {
                add_filter('attachment_fields_to_edit', array($this, 'attachment_fields_to_edit'), 20, 2);
                add_filter('attachment_fields_to_save', array($this, 'attachment_fields_to_save'), 20, 2);
                add_action('edit_attachment', array($this, 'sync_attachment_auto_translations'), 20, 1);
                add_action('add_attachment', array($this, 'sync_attachment_auto_translations'), 20, 1);
            }
        }

        public function get_media_meta_fields()
        {
            return array(
                'title' => __('Title', 'tricot'),
                'alt' => __('Alt text', 'tricot'),
                'caption' => __('Caption', 'tricot'),
                'description' => __('Description', 'tricot'),
            );
        }

        public function get_target_languages()
        {
            $langs = $this->tricot->langues_actives();
            unset($langs[$this->tricot->default_language]);
            return $langs;
        }

        public function is_media_meta_enabled()
        {
            return !empty($this->get_target_languages());
        }

        private function get_submitted_original($attachment_id, $field, $post, $attachment)
        {
            switch ($field) {
                case 'title':
                    return isset($post['post_title']) ? sanitize_text_field($post['post_title']) : get_the_title($attachment_id);
                case 'caption':
                    return isset($post['post_excerpt']) ? sanitize_textarea_field($post['post_excerpt']) : get_post_field('post_excerpt', $attachment_id);
                case 'description':
                    return isset($post['post_content']) ? wp_kses_post($post['post_content']) : get_post_field('post_content', $attachment_id);
                case 'alt':
                    if (isset($attachment['image_alt'])) {
                        return sanitize_text_field($attachment['image_alt']);
                    }
                    return get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            }

            return '';
        }

        public function attachment_fields_to_edit($form_fields, $post)
        {
            $languages = $this->get_target_languages();
            if (!$languages) {
                return $form_fields;
            }

            $html = '<div class="tricot-media-meta-fields">';
            foreach ($languages as $lang => $langue) {
                $html .= '<div class="tricot-media-meta-language" style="margin-bottom:16px;padding:12px;border:1px solid #ddd;border-radius:6px;">';
                $html .= '<strong style="display:block;margin-bottom:10px;">' . esc_html(strtoupper($lang)) . ' - ' . esc_html($langue['name']) . '</strong>';

                foreach ($this->get_media_meta_fields() as $field => $label) {
                    $row = $this->tricot->translate->get_media_meta_row($post->ID, $field, $lang);
                    $value = $row['translated'] ?? '';
                    $original = $this->tricot->translate->get_media_meta_original($post->ID, $field);

                    $html .= '<p style="margin:0 0 10px;">';
                    $html .= '<label style="display:block;font-weight:600;margin-bottom:4px;">' . esc_html($label) . '</label>';
                    if ($original !== '') {
                        $html .= '<small style="display:block;margin-bottom:4px;color:#666;">' . esc_html__('Original:', 'tricot') . ' ' . esc_html(wp_trim_words(wp_strip_all_tags($original), 18, '...')) . '</small>';
                    }
                    $html .= '<textarea style="width:100%;min-height:' . ($field === 'description' ? '120px' : '70px') . ';" name="attachments[' . (int)$post->ID . '][tricot_media_' . esc_attr($field) . '_' . esc_attr($lang) . ']">' . esc_textarea($value) . '</textarea>';
                    $html .= '</p>';
                }

                $html .= '</div>';
            }
            $html .= '</div>';

            $form_fields['tricot_media_meta'] = array(
                'label' => __('Tricot translations', 'tricot'),
                'input' => 'html',
                'html' => $html,
                'show_in_edit' => true,
                'show_in_modal' => true,
            );

            return $form_fields;
        }

        public function attachment_fields_to_save($post, $attachment)
        {
            $attachment_id = isset($post['ID']) ? (int)$post['ID'] : 0;
            if (!$attachment_id) {
                return $post;
            }

            $languages = $this->get_target_languages();
            if (!$languages) {
                return $post;
            }

            foreach ($languages as $lang => $langue) {
                foreach (array_keys($this->get_media_meta_fields()) as $field) {
                    $key = 'tricot_media_' . $field . '_' . $lang;
                    if (!array_key_exists($key, $attachment)) {
                        continue;
                    }

                    $translated = wp_kses_post($attachment[$key]);
                    $original = $this->get_submitted_original($attachment_id, $field, $post, $attachment);
                    if (trim((string)$original) === '') {
                        continue;
                    }

                    $id = $this->tricot->translate->save_media_meta_translation($attachment_id, $field, $lang, $original, $translated);
                    if ($id) {
                        if (trim((string)$translated) === '') {
                            $this->tricot->api->delete_translations(array($id), 'id');
                        } else {
                            $this->tricot->api->send_translations(array($id), false);
                        }
                    }
                }
            }

            return $post;
        }

        public function sync_attachment_auto_translations($attachment_id)
        {
            if (!$this->tricot->translate->can_auto_translate_media_meta()) {
                return;
            }

            $attachment_id = (int)$attachment_id;
            if (!$attachment_id || get_post_type($attachment_id) !== 'attachment') {
                return;
            }

            foreach ($this->get_target_languages() as $lang => $langue) {
                if (empty($langue['auto'])) {
                    continue;
                }

                $this->index_attachment_meta($attachment_id, $lang, true);
            }
        }

        public function index_attachment_meta($attachment_id, $lang, $send_to_api = false)
        {
            $attachment_id = (int)$attachment_id;
            if (!$attachment_id || get_post_type($attachment_id) !== 'attachment') {
                return array();
            }

            $ids_to_send = array();
            foreach (array_keys($this->get_media_meta_fields()) as $field) {
                $original = $this->tricot->translate->get_media_meta_original($attachment_id, $field);
                if (trim((string)$original) === '') {
                    continue;
                }

                $row = $this->tricot->translate->get_media_meta_row($attachment_id, $field, $lang);
                if (!$row || (($row['original'] ?? '') !== $original)) {
                    $translation_id = $this->tricot->translate->save_media_meta_translation($attachment_id, $field, $lang, $original, '');
                    if ($translation_id) {
                        $ids_to_send[] = $translation_id;
                    }
                }
            }

            $ids_to_send = array_values(array_filter(array_unique(array_map('intval', $ids_to_send))));
            if ($ids_to_send) {
                $active_langs = $this->get_target_languages();
                $auto_lang = !empty($active_langs[$lang]['auto']);
                if ($send_to_api && $auto_lang) {
                    $this->tricot->api->send_translations($ids_to_send, true);
                }
            }

            return $ids_to_send;
        }
    }
}
