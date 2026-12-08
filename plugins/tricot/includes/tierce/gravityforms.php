<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_GravityForms')) {
    /**
     * Gravity Forms integration.
     *
     * Gravity Forms rend ses formulaires via un mélange de PHP (markup
     * initial) et d'AJAX (validation, confirmations, multi-step). Le
     * filtre `gform_pre_render` est le point de vérité central où toutes
     * les chaînes traduisibles du formulaire passent — label, placeholder,
     * description, message d'erreur, texte du bouton, choix de radio/
     * checkbox/dropdown.
     *
     * Corrections 3.13.0 : les anciennes versions avaient deux bugs
     * copy-paste (errorMessage et confirmations["message"] qui se
     * réaffectaient à elles-mêmes au lieu d'être remplacées par la
     * traduction). Fixé.
     *
     * @since 3.13.0
     */
    class Tricot_GravityForms
    {
        /** @var Tricot father class */
        private $tricot;

        /**
         * Track whether the GF-specific translation flush has already fired
         * this request. Forms often render multiple times (pre_render,
         * pre_validation, admin_pre_render, and once per form on pages with
         * several embedded forms) — we only need one flush per request.
         *
         * @var bool
         */
        private $flushed_this_request = false;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_filter('gform_pre_render',      array($this, 'translate_form'), 10, 1);
            add_filter('gform_pre_validation',  array($this, 'translate_form'), 10, 1);
            add_filter('gform_admin_pre_render', array($this, 'translate_form'), 10, 1);

            // Confirmations (text + redirect_url) — souvent retournées en AJAX
            add_filter('gform_confirmation',    array($this, 'translate_confirmation'), 10, 4);

            // Messages de validation
            add_filter('gform_validation_message', array($this, 'translate_validation_message'), 10, 2);

            // Filtres sur le HTML rendu des boutons de navigation (submit,
            // next, previous). Filet de sécurité : certains rendus GF
            // n'utilisent pas `$form['button']['text']` qu'on modifie dans
            // `translate_form()` — ils reconstruisent le HTML à partir de
            // valeurs localisées par GF ou d'autres add-ons. Ici on tape
            // directement sur le HTML final, ce qui garantit la traduction
            // peu importe d'où vient le texte.
            add_filter('gform_submit_button',    array($this, 'translate_button_html'), 10, 2);
            add_filter('gform_next_button',      array($this, 'translate_button_html'), 10, 2);
            add_filter('gform_previous_button',  array($this, 'translate_button_html'), 10, 2);
        }

        function translate_form($form)
        {
            if (!$this->tricot->can_translate()) return $form;
            if (!isset($form['id'])) return $form;

            $source_id = $this->tricot->urls->get_source_id(
                $form['id'], 'plugin', 'gravityforms', $this->tricot->current_language
            );

            // Titre et description du form
            if (!empty($form['title']))       $form['title']       = $this->t($form['title'],       $source_id);
            if (!empty($form['description'])) $form['description'] = $this->t($form['description'], $source_id);

            // Bouton submit
            if (!empty($form['button']['text'])) {
                $form['button']['text'] = $this->t($form['button']['text'], $source_id);
            }

            // Bouton "Previous" de la dernière page (multi-step) au niveau du form.
            if (!empty($form['lastPageButton']['text']) && is_string($form['lastPageButton']['text'])) {
                $form['lastPageButton']['text'] = $this->t($form['lastPageButton']['text'], $source_id);
            }

            // Champs
            //
            // IMPORTANT : `$form['fields']` contient souvent des objets
            // `GF_Field` (et non des arrays). Ces objets exposent des
            // propriétés publiques (`$field->placeholder`, `$field->inputs`,
            // `$field->choices`, etc.) qui sont CE QUE GF utilise pour le
            // rendu HTML. Même si `GF_Field` implémente ArrayAccess, l'accès
            // via `$field['placeholder'] = ...` ne garantit pas la mise à
            // jour de la propriété publique correspondante, et `$field['inputs']`
            // retourne parfois une COPIE de l'array interne (modifier via
            // foreach par référence écrit dans la copie locale, pas dans
            // la propriété de l'objet). Résultat : les traductions étaient
            // perdues entre notre filtre et le rendu HTML.
            //
            // On utilise donc exclusivement l'accès par propriété pour les
            // objets, et on réassigne les sous-arrays en entier après
            // modification locale.
            if (!empty($form['fields']) && (is_array($form['fields']) || $form['fields'] instanceof \Traversable)) {
                // Foreach par référence : si l'entrée est un array pur, on
                // modifie l'original plutôt qu'une copie. Si c'est un objet
                // (cas le plus fréquent : GF_Field), la référence est
                // implicite et `&` ne change rien — mais ne casse rien non
                // plus.
                foreach ($form['fields'] as &$field) {
                    // Clés textuelles directes du champ (scalaires).
                    //   - placeholder    : input texte, email, etc.
                    //   - chooseFile     : bouton "Choisir un fichier" (fileupload)
                    //   - checkboxLabel  : "J'accepte..." (consent)
                    //   - errorMessage   : message d'erreur personnalisé
                    //   - defaultValue   : valeur par défaut affichée
                    foreach (array('label', 'placeholder', 'description', 'errorMessage', 'defaultValue', 'chooseFile', 'checkboxLabel') as $key) {
                        $value = self::gf_prop_get($field, $key);
                        if (is_string($value) && $value !== '') {
                            self::gf_prop_set($field, $key, $this->t($value, $source_id));
                        }
                    }

                    // Boutons de navigation multi-step (champs de type "page").
                    foreach (array('nextButton', 'previousButton') as $btn_key) {
                        $btn = self::gf_prop_get($field, $btn_key);
                        if (is_array($btn) && !empty($btn['text']) && is_string($btn['text'])) {
                            $btn['text'] = $this->t($btn['text'], $source_id);
                            self::gf_prop_set($field, $btn_key, $btn);
                        }
                    }

                    // Choix (radio, checkbox, dropdown).
                    // Récupéré en copie locale, modifié, puis réassigné
                    // en entier pour garantir la propagation vers le rendu.
                    $choices = self::gf_prop_get($field, 'choices');
                    if (is_array($choices) || $choices instanceof \Traversable) {
                        $choices_arr = is_array($choices) ? $choices : iterator_to_array($choices);
                        $changed = false;
                        foreach ($choices_arr as $idx => $choice) {
                            if (is_array($choice) && !empty($choice['text']) && is_string($choice['text'])) {
                                $choices_arr[$idx]['text'] = $this->t($choice['text'], $source_id);
                                $changed = true;
                            }
                            // On ne traduit PAS $choice['value'] — c'est
                            // l'identifiant technique utilisé côté serveur / DB.
                        }
                        if ($changed) {
                            self::gf_prop_set($field, 'choices', $choices_arr);
                        }
                    }

                    // Sous-inputs (name, address, email/password avec confirmation :
                    // plusieurs inputs groupés, chacun avec son propre placeholder
                    // et éventuellement un customLabel qui remplace le label
                    // standard pour ce sous-champ). Même traitement que `choices`:
                    // copie → modifie → réassigne en entier.
                    $inputs = self::gf_prop_get($field, 'inputs');
                    if (is_array($inputs) || $inputs instanceof \Traversable) {
                        $inputs_arr = is_array($inputs) ? $inputs : iterator_to_array($inputs);
                        $changed = false;
                        foreach ($inputs_arr as $idx => $input) {
                            if (!is_array($input)) continue;
                            foreach (array('label', 'customLabel', 'placeholder', 'defaultValue') as $sub_key) {
                                if (!empty($input[$sub_key]) && is_string($input[$sub_key])) {
                                    $inputs_arr[$idx][$sub_key] = $this->t($input[$sub_key], $source_id);
                                    $changed = true;
                                }
                            }
                        }
                        if ($changed) {
                            self::gf_prop_set($field, 'inputs', $inputs_arr);
                        }
                    }

                    // HTML champ de type "HTML".
                    $field_type = self::gf_prop_get($field, 'type');
                    if ($field_type === 'html') {
                        $content = self::gf_prop_get($field, 'content');
                        if (is_string($content) && $content !== '') {
                            self::gf_prop_set($field, 'content', $this->t($content, $source_id));
                        }
                    }
                }
                unset($field);
            }

            // Confirmations liées au form (multi-confirmations)
            if (!empty($form['confirmations']) && is_array($form['confirmations'])) {
                foreach ($form['confirmations'] as &$confirmation) {
                    if (!empty($confirmation['message'])) {
                        $confirmation['message'] = $this->t($confirmation['message'], $source_id);
                    }
                }
                unset($confirmation);
            }

            // Déclenche l'envoi des strings nouvellement détectées à l'App.
            //
            // Pourquoi ici plutôt que d'attendre `check_translations()` du DOM
            // ou le hook `shutdown` :
            //   1. Le DOM parser de Tricot EXCLUT explicitement `.gform_wrapper`
            //      (voir tricot_dom.php) → les forms GF ne passent jamais par
            //      `check_translations()` qui fait normalement l'envoi batch.
            //   2. Au shutdown, certains objets Tricot (notamment urls) peuvent
            //      ne plus avoir leur contexte complet, et `send_translations()`
            //      peine à construire un `page` valide pour l'endpoint App.
            //   3. Ici, on est au milieu du rendu de la page publique, avec tous
            //      les objets correctement initialisés et un `$source_id` frais
            //      pour le form courant.
            //
            // Condition : license permet l'auto-traduction, et on a des strings
            // en attente. Idempotent via $flushed_this_request pour éviter les
            // appels multiples quand plusieurs forms sont rendus sur la page.
            if (!$this->flushed_this_request
                && !empty($this->tricot->translate->new_translations)
                && !empty($this->tricot->license)
                && $this->tricot->license->can('auto')
                && !empty($this->tricot->api)
            ) {
                $this->flushed_this_request = true;
                $pending = $this->tricot->translate->new_translations;
                $this->tricot->translate->new_translations = array();
                $this->tricot->api->send_translations($pending, true, null, array());
            }

            return $form;
        }

        function translate_confirmation($confirmation, $form, $entry, $ajax)
        {
            if (!$this->tricot->can_translate()) return $confirmation;
            if (!is_string($confirmation)) return $confirmation; // redirect array

            $source_id = $this->tricot->urls->get_source_id(
                $form['id'] ?? 0, 'plugin', 'gravityforms', $this->tricot->current_language
            );
            return $this->t($confirmation, $source_id);
        }

        function translate_validation_message($message, $form)
        {
            if (!$this->tricot->can_translate()) return $message;
            $source_id = $this->tricot->urls->get_source_id(
                $form['id'] ?? 0, 'plugin', 'gravityforms', $this->tricot->current_language
            );
            return $this->t($message, $source_id);
        }

        /**
         * Translates the text visible on a GF button (submit / next / previous).
         *
         * Handles the two forms GF can emit :
         *   <input type="submit" value="Envoyer" ...>
         *   <button type="submit" ...>Envoyer</button>
         *
         * Called from `gform_submit_button`, `gform_next_button` and
         * `gform_previous_button` as a safety net : our `translate_form()`
         * filter updates `$form['button']['text']`, but some GF rendering
         * paths rebuild the HTML from other sources (theme overrides,
         * add-ons, localised strings) and bypass that modification. This
         * filter runs last on the rendered HTML so the text actually
         * displayed reaches our translation pipeline.
         *
         * @param string $button_html Rendered button HTML.
         * @param array  $form        Form definition.
         * @return string Translated HTML.
         */
        function translate_button_html($button_html, $form)
        {
            if (!$this->tricot->can_translate()) return $button_html;
            if (!is_string($button_html) || $button_html === '') return $button_html;

            $form_id = isset($form['id']) ? (int) $form['id'] : 0;
            if (!$form_id) return $button_html;

            $source_id = $this->tricot->urls->get_source_id(
                $form_id, 'plugin', 'gravityforms', $this->tricot->current_language
            );

            // 1. <input ... value="Texte" ...>  — le cas standard du submit.
            $button_html = preg_replace_callback(
                '/(\bvalue\s*=\s*)(["\'])(.*?)\2/is',
                function ($m) use ($source_id) {
                    $original = html_entity_decode((string) $m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (trim($original) === '') return $m[0];
                    $translated = $this->t($original, $source_id);
                    return $m[1] . $m[2] . esc_attr($translated) . $m[2];
                },
                $button_html
            );

            // 2. <button ...>Texte</button>  — l'alternative utilisée par
            //    certains thèmes / configurations. On traduit uniquement
            //    si le contenu est un texte simple (pas de HTML imbriqué
            //    complexe), pour éviter de casser les boutons avec icônes
            //    SVG ou images.
            $button_html = preg_replace_callback(
                '/(<button\b[^>]*>)(.*?)(<\/button>)/is',
                function ($m) use ($source_id) {
                    $inner = (string) $m[2];
                    // Si le bouton contient des balises (icônes, spans, etc.),
                    // on ne tente pas la traduction pour éviter les régressions.
                    if ($inner !== strip_tags($inner)) return $m[0];
                    $text = trim(html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($text === '') return $m[0];
                    $translated = $this->t($text, $source_id);
                    return $m[1] . esc_html($translated) . $m[3];
                },
                $button_html
            );

            return $button_html;
        }

        private function t($text, $source_id)
        {
            if (empty($text) || !is_string($text)) return $text;
            $translation = $this->tricot->translate->string_translate($text, 'gravityforms', true, $source_id);
            return $translation['translated'] ?? $text;
        }

        /**
         * Reads a property from a Gravity Forms field. Handles both plain
         * arrays and `GF_Field` objects transparently.
         *
         * For `GF_Field` objects, public properties (e.g. `$field->placeholder`)
         * are what the rendering code actually reads — ArrayAccess is a
         * convenience layer on top. Prefer the property when available.
         *
         * @param mixed  $field GF_Field object or plain array.
         * @param string $key   Property/array key to read.
         * @return mixed Value or null if absent.
         */
        private static function gf_prop_get($field, $key)
        {
            if (is_object($field)) {
                if (isset($field->$key)) {
                    return $field->$key;
                }
                if ($field instanceof \ArrayAccess && $field->offsetExists($key)) {
                    return $field->offsetGet($key);
                }
                return null;
            }
            if (is_array($field) && array_key_exists($key, $field)) {
                return $field[$key];
            }
            return null;
        }

        /**
         * Writes a property to a Gravity Forms field, in a way that actually
         * reaches the rendering code. For `GF_Field` objects this sets the
         * public property directly (which is what HTML rendering uses).
         *
         * @param mixed  $field GF_Field object or plain array.
         * @param string $key   Property/array key to write.
         * @param mixed  $value New value.
         * @return void
         */
        private static function gf_prop_set(&$field, $key, $value)
        {
            if (is_object($field)) {
                $field->$key = $value;
                // Mirror to ArrayAccess storage too, in case some add-on
                // reads through offsetGet and bypasses the property.
                if ($field instanceof \ArrayAccess) {
                    $field->offsetSet($key, $value);
                }
                return;
            }
            if (is_array($field)) {
                $field[$key] = $value;
            }
        }
    }
}
