<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Formidable')) {
    /**
     * Formidable Forms integration.
     *
     * Hooks principaux : `frm_setup_new_vars` (champ par champ au
     * rendu initial) et `frm_setup_edit_fields_vars` (en mode édition
     * d'une entrée). Les messages de confirmation passent par
     * `frm_confirmation_message` ou `frm_content` selon le type.
     *
     * @since 3.13.0
     */
    class Tricot_Formidable
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_filter('frm_setup_new_vars',        array($this, 'translate_field_vars'), 10, 2);
            add_filter('frm_setup_edit_fields_vars', array($this, 'translate_field_vars'), 10, 2);

            // Titre + description de form
            add_filter('frm_form_title',            array($this, 'translate_form_title'),       10, 2);
            add_filter('frm_form_description',      array($this, 'translate_form_description'), 10, 2);

            // Messages (confirmation, success, erreur)
            add_filter('frm_content',               array($this, 'translate_content'),     10, 3);
            add_filter('frm_message',               array($this, 'translate_message'),     10, 2);
            add_filter('frm_success_filter',        array($this, 'translate_message'),     10, 2);
            add_filter('frm_confirmation_message',  array($this, 'translate_message'),     10, 2);
        }

        function translate_field_vars($values, $field)
        {
            if (!$this->tricot->can_translate()) return $values;

            $form_id = isset($field->form_id) ? (int) $field->form_id : 0;
            $source_id = $this->tricot->urls->get_source_id(
                $form_id, 'plugin', 'formidable', $this->tricot->current_language
            );

            foreach (array('name', 'description', 'default_value') as $key) {
                if (!empty($values[$key]) && is_string($values[$key])) {
                    $values[$key] = $this->t($values[$key], $source_id);
                }
            }

            // Options (field_options array) : placeholder, blank (message vide)
            if (!empty($values['field_options']) && is_array($values['field_options'])) {
                foreach (array('placeholder', 'blank', 'invalid', 'unique_msg') as $key) {
                    if (!empty($values['field_options'][$key]) && is_string($values['field_options'][$key])) {
                        $values['field_options'][$key] = $this->t($values['field_options'][$key], $source_id);
                    }
                }
            }

            // Options (radio / checkbox / select) — stockées dans `options` ou `field_options['options']`
            if (!empty($values['options']) && is_array($values['options'])) {
                foreach ($values['options'] as &$option) {
                    if (is_array($option)) {
                        if (!empty($option['label'])) $option['label'] = $this->t($option['label'], $source_id);
                    } elseif (is_string($option)) {
                        $option = $this->t($option, $source_id);
                    }
                }
            }

            return $values;
        }

        function translate_form_title($title, $form)
        {
            if (!$this->tricot->can_translate()) return $title;
            $source_id = $this->tricot->urls->get_source_id(
                is_object($form) && isset($form->id) ? (int) $form->id : 0,
                'plugin', 'formidable', $this->tricot->current_language
            );
            return $this->t($title, $source_id);
        }

        function translate_form_description($description, $form)
        {
            if (!$this->tricot->can_translate()) return $description;
            $source_id = $this->tricot->urls->get_source_id(
                is_object($form) && isset($form->id) ? (int) $form->id : 0,
                'plugin', 'formidable', $this->tricot->current_language
            );
            return $this->t($description, $source_id);
        }

        function translate_content($content, $form = null, $entry = null)
        {
            if (!$this->tricot->can_translate() || !is_string($content)) return $content;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->tricot->urls->get_source_id(
                $form_id, 'plugin', 'formidable', $this->tricot->current_language
            );
            return $this->t($content, $source_id);
        }

        function translate_message($message, $form = null)
        {
            if (!$this->tricot->can_translate() || !is_string($message)) return $message;
            $form_id = is_object($form) && isset($form->id) ? (int) $form->id : 0;
            $source_id = $this->tricot->urls->get_source_id(
                $form_id, 'plugin', 'formidable', $this->tricot->current_language
            );
            return $this->t($message, $source_id);
        }

        private function t($text, $source_id)
        {
            if (empty($text) || !is_string($text)) return $text;
            $translation = $this->tricot->translate->string_translate($text, 'formidable', true, $source_id);
            return $translation['translated'] ?? $text;
        }
    }
}
