<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_FluentForms')) {
    /**
     * Fluent Forms integration.
     *
     * Fluent Forms rend le markup via PHP initialement, puis gère la
     * validation/soumission via REST (wp-json/fluentform/v1/*). On
     * intercepte les filtres `fluentform/*` côté rendu pour les
     * chaînes textuelles.
     *
     * Note : les messages de confirmation et les erreurs de validation
     * renvoyés via REST ne passent pas par `document_title_parts` ni
     * par le scan DOM. Les filtres ci-dessous les couvrent.
     *
     * @since 3.13.0
     */
    class Tricot_FluentForms
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Structure du form avant rendu
            add_filter('fluentform/rendering_form',            array($this, 'translate_form'),        10, 2);
            add_filter('fluentform/parsed_form_settings',      array($this, 'translate_form_settings'), 10, 2);

            // Labels, placeholders champ par champ
            add_filter('fluentform/rendering_field_data_input_text',  array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_textarea',    array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_select',      array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_input_email', array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_input_name',  array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_input_number', array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_input_checkbox', array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_input_radio', array($this, 'translate_field'), 10, 2);
            add_filter('fluentform/rendering_field_data_select_country', array($this, 'translate_field'), 10, 2);

            // Messages de confirmation + validation
            add_filter('fluentform/submission_confirmation',   array($this, 'translate_confirmation'), 10, 3);
            add_filter('fluentform/validation_error_message',  array($this, 'translate_message'),      10, 4);

            // Texte du bouton submit
            add_filter('fluentform/rendering_submit_button',   array($this, 'translate_submit'),       10, 2);
        }

        function translate_form($form, $other = null)
        {
            if (!$this->tricot->can_translate() || !is_object($form) || empty($form->id)) return $form;
            $source_id = $this->source_id($form->id);

            if (!empty($form->title))           $form->title           = $this->t($form->title, $source_id);

            return $form;
        }

        function translate_form_settings($settings, $form = null)
        {
            if (!$this->tricot->can_translate() || !is_array($settings)) return $settings;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->source_id($form_id);

            // Confirmation messages
            if (!empty($settings['confirmation']['messageToShow']) && is_string($settings['confirmation']['messageToShow'])) {
                $settings['confirmation']['messageToShow'] = $this->t($settings['confirmation']['messageToShow'], $source_id);
            }
            return $settings;
        }

        function translate_field($data, $form = null)
        {
            if (!$this->tricot->can_translate() || !is_array($data)) return $data;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->source_id($form_id);

            // Settings de champ (label, placeholder, description, help_message)
            if (!empty($data['settings']) && is_array($data['settings'])) {
                foreach (array('label', 'placeholder', 'help_message', 'admin_field_label') as $key) {
                    if (!empty($data['settings'][$key]) && is_string($data['settings'][$key])) {
                        $data['settings'][$key] = $this->t($data['settings'][$key], $source_id);
                    }
                }

                // Validation errors par règle (required, email, etc.)
                if (!empty($data['settings']['validation_rules']) && is_array($data['settings']['validation_rules'])) {
                    foreach ($data['settings']['validation_rules'] as &$rule) {
                        if (!empty($rule['message']) && is_string($rule['message'])) {
                            $rule['message'] = $this->t($rule['message'], $source_id);
                        }
                    }
                }

                // Options d'un dropdown / radio / checkbox
                if (!empty($data['settings']['advanced_options']) && is_array($data['settings']['advanced_options'])) {
                    foreach ($data['settings']['advanced_options'] as &$option) {
                        if (!empty($option['label']) && is_string($option['label'])) {
                            $option['label'] = $this->t($option['label'], $source_id);
                        }
                    }
                }
            }

            return $data;
        }

        function translate_confirmation($result, $form, $settings)
        {
            if (!$this->tricot->can_translate() || !is_array($result)) return $result;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->source_id($form_id);

            if (!empty($result['message']) && is_string($result['message'])) {
                $result['message'] = $this->t($result['message'], $source_id);
            }
            return $result;
        }

        function translate_message($message, $field = null, $rule = null, $form = null)
        {
            if (!$this->tricot->can_translate() || !is_string($message)) return $message;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->source_id($form_id);
            return $this->t($message, $source_id);
        }

        function translate_submit($data, $form = null)
        {
            if (!$this->tricot->can_translate() || !is_array($data)) return $data;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->source_id($form_id);

            if (!empty($data['settings']['button_ui']['text']) && is_string($data['settings']['button_ui']['text'])) {
                $data['settings']['button_ui']['text'] = $this->t($data['settings']['button_ui']['text'], $source_id);
            }
            return $data;
        }

        private function source_id($form_id)
        {
            return $this->tricot->urls->get_source_id(
                (int) $form_id, 'plugin', 'fluentforms', $this->tricot->current_language
            );
        }

        private function t($text, $source_id)
        {
            if (empty($text) || !is_string($text)) return $text;
            $translation = $this->tricot->translate->string_translate($text, 'fluentforms', true, $source_id);
            return $translation['translated'] ?? $text;
        }
    }
}
