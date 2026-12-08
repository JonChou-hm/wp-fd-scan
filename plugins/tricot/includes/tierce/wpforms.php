<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_WPForms')) {
    /**
     * WPForms integration.
     *
     * Hook central : `wpforms_frontend_form_data` (modifie toute la
     * structure du formulaire avant rendu). On y traduit les labels,
     * placeholders, descriptions, textes des boutons, choix des
     * dropdowns/radios/checkboxes, et le message de confirmation.
     *
     * @since 3.13.0
     */
    class Tricot_WPForms
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Structure complète du formulaire avant rendu frontend
            add_filter('wpforms_frontend_form_data', array($this, 'translate_form_data'), 10, 1);

            // Propriétés par champ (plus fin, appelé pour chaque field au moment du rendu)
            add_filter('wpforms_field_properties',  array($this, 'translate_field_properties'), 10, 3);

            // Message de confirmation
            add_filter('wpforms_frontend_confirmation_message', array($this, 'translate_confirmation'), 10, 4);

            // Texte du bouton submit
            add_filter('wpforms_frontend_submit_text', array($this, 'translate_submit'), 10, 2);
        }

        function translate_form_data($form_data)
        {
            if (!$this->tricot->can_translate() || empty($form_data['id'])) return $form_data;

            $source_id = $this->tricot->urls->get_source_id(
                $form_data['id'], 'plugin', 'wpforms', $this->tricot->current_language
            );

            // Titre et description du form
            if (!empty($form_data['settings']['form_title']))       $form_data['settings']['form_title']       = $this->t($form_data['settings']['form_title'], $source_id);
            if (!empty($form_data['settings']['form_desc']))        $form_data['settings']['form_desc']        = $this->t($form_data['settings']['form_desc'], $source_id);
            if (!empty($form_data['settings']['submit_text']))      $form_data['settings']['submit_text']      = $this->t($form_data['settings']['submit_text'], $source_id);
            if (!empty($form_data['settings']['submit_text_processing'])) $form_data['settings']['submit_text_processing'] = $this->t($form_data['settings']['submit_text_processing'], $source_id);

            // Confirmations (multi-conf possible)
            if (!empty($form_data['settings']['confirmations']) && is_array($form_data['settings']['confirmations'])) {
                foreach ($form_data['settings']['confirmations'] as &$conf) {
                    if (!empty($conf['message'])) $conf['message'] = $this->t($conf['message'], $source_id);
                }
            }

            // Champs
            if (!empty($form_data['fields']) && is_array($form_data['fields'])) {
                foreach ($form_data['fields'] as &$field) {
                    foreach (array('label', 'description', 'placeholder', 'default_value') as $key) {
                        if (!empty($field[$key]) && is_string($field[$key])) {
                            $field[$key] = $this->t($field[$key], $source_id);
                        }
                    }

                    // Choix (radio / checkbox / select)
                    if (!empty($field['choices']) && is_array($field['choices'])) {
                        foreach ($field['choices'] as &$choice) {
                            if (!empty($choice['label']) && is_string($choice['label'])) {
                                $choice['label'] = $this->t($choice['label'], $source_id);
                            }
                        }
                    }
                }
            }

            return $form_data;
        }

        function translate_field_properties($properties, $field, $form_data)
        {
            if (!$this->tricot->can_translate() || empty($form_data['id'])) return $properties;

            $source_id = $this->tricot->urls->get_source_id(
                $form_data['id'], 'plugin', 'wpforms', $this->tricot->current_language
            );

            // Filet de sécurité : certaines propriétés ne sont exposées qu'ici
            if (!empty($properties['label']['value']))       $properties['label']['value']       = $this->t($properties['label']['value'], $source_id);
            if (!empty($properties['description']['value'])) $properties['description']['value'] = $this->t($properties['description']['value'], $source_id);

            if (!empty($properties['inputs']) && is_array($properties['inputs'])) {
                foreach ($properties['inputs'] as &$input) {
                    if (!empty($input['attr']['placeholder'])) $input['attr']['placeholder'] = $this->t($input['attr']['placeholder'], $source_id);
                }
            }

            return $properties;
        }

        function translate_confirmation($message, $form_data, $fields, $entry_id)
        {
            if (!$this->tricot->can_translate() || empty($form_data['id'])) return $message;
            $source_id = $this->tricot->urls->get_source_id(
                $form_data['id'], 'plugin', 'wpforms', $this->tricot->current_language
            );
            return $this->t($message, $source_id);
        }

        function translate_submit($text, $form_data)
        {
            if (!$this->tricot->can_translate() || empty($form_data['id'])) return $text;
            $source_id = $this->tricot->urls->get_source_id(
                $form_data['id'], 'plugin', 'wpforms', $this->tricot->current_language
            );
            return $this->t($text, $source_id);
        }

        private function t($text, $source_id)
        {
            if (empty($text) || !is_string($text)) return $text;
            $translation = $this->tricot->translate->string_translate($text, 'wpforms', true, $source_id);
            return $translation['translated'] ?? $text;
        }
    }
}
