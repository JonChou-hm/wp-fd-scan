<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Tricot_ACF')) {
    /**
     * ACF (Advanced Custom Fields) integration.
     *
     * Philosophie : Tricot s'appuie en PREMIER sur le scan DOM du HTML
     * rendu final. Tout ce qu'un visiteur voit passe par là, donc les
     * champs ACF affichés par le thème via `the_field()` / `get_field()`
     * sont traduits automatiquement sans configuration — comme le reste
     * du contenu de la page.
     *
     * Deux fonctionnalités complémentaires :
     *
     *   1. **Atomic HTML** (activé par case à cocher par champ) —
     *      empêche le scan DOM de fragmenter un WYSIWYG court sur ses
     *      `<br>` / tags inline. Tricot traduit le bloc comme UNE
     *      chaîne cohérente plutôt que des morceaux séparés.
     *      Réglage dans la fiche ACF du champ.
     *
     *   2. **Auto-translate avancé via `acf/load_value`** (OFF par
     *      défaut, toggle dans *Gestion des langues → Paramètres
     *      avancés*) — traduit les valeurs au moment de la lecture,
     *      AVANT qu'elles n'atteignent le DOM. Utile seulement pour
     *      les cas où ACF alimente du contenu EN DEHORS du rendu HTML
     *      standard :
     *        - Thèmes headless qui lisent ACF via REST
     *        - Valeurs passées à JavaScript via `wp_localize_script`
     *          ou attributs `data-`
     *        - Options Pages alimentant des widgets interactifs
     *        - Builders JS qui font des `fetch()` directs sur l'API
     *      Pour 95 % des installations (thèmes PHP classiques), le
     *      scan DOM suffit. Activer ce mode consomme deux fois les
     *      crédits sur les mêmes chaînes et risque des incohérences
     *      de traduction (deux contextes perçus différents par le
     *      moteur AI). À n'activer que sur demande explicite du
     *      client.
     *
     *      Types de champs traduits quand activé :
     *        text, textarea, wysiwyg, button_group.
     *      Récursion sur repeater, flexible_content, group.
     *      Champ link : seulement `title`.
     *
     *      Types NON traduits (par design) :
     *        email, number, date, true/false, image, file, color,
     *        user, post_object, relationship, taxonomy, google_map.
     *
     * @since 3.6.0  (refonte : DOM-only par défaut + opt-in avancé)
     */
    class Tricot_ACF
    {
        /** @var Tricot father class */
        private $tricot;

        const FIELD_FLAG = 'tricot_atomic_html';
        const FIELD_TAG = 'tricot_atomic_tag';
        const FIELD_TRANSLATE = 'tricot_translate_value';

        /** Nom de l'option qui active le mode `load_value` avancé. */
        const OPTION_LOAD_VALUE = 'tricot_acf_load_value_enabled';

        /** Types de champs ACF à traduire automatiquement via load_value. */
        const TRANSLATABLE_TYPES = array('text', 'textarea', 'wysiwyg', 'button_group');

        /** Types qui ont une liste de choix — on traduit les labels. */
        const CHOICE_TYPES = array('select', 'radio', 'checkbox', 'button_group');

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_action('acf/init', array($this, 'register_field_settings'));

            // Fonctionnalité 1 : wrap atomic HTML pour le scan DOM.
            // Toujours active — c'est une optimisation du scan DOM,
            // pas un hook de traduction indépendant.
            add_filter('acf/format_value', array($this, 'wrap_atomic_field_value'), 20, 3);

            // Fonctionnalité 2 : auto-translate via `acf/load_value`.
            // OPT-IN : activé uniquement si l'admin a coché l'option
            // avancée dans *Gestion des langues*. Pour 95 % des sites,
            // le scan DOM suffit à traduire les champs ACF affichés
            // par le thème, et hook le `load_value` doublerait le
            // travail (double-traduction, double-consommation crédits).
            if (get_option(self::OPTION_LOAD_VALUE)) {
                add_filter('acf/load_value', array($this, 'translate_loaded_value'), 20, 3);
            }
        }

        public function register_field_settings()
        {
            // Atomic HTML : toujours disponible car ça agit sur le
            // scan DOM (toujours actif, indépendant du toggle avancé).
            $atomic_types = array('text', 'textarea', 'wysiwyg');
            foreach ($atomic_types as $field_type) {
                add_action('acf/render_field_settings/type=' . $field_type, array($this, 'render_atomic_settings'));
            }

            // Réglage « Traduire ce champ avec Tricot » : n'a d'effet
            // que quand le toggle avancé `load_value` est activé dans
            // *Gestion des langues*. On n'expose le réglage que dans
            // ce cas pour éviter de faire croire au client qu'il a un
            // effet en mode standard (= DOM-only, où le scan DOM catche
            // tout ce qui s'affiche et ce réglage ne sert à rien).
            if (get_option(self::OPTION_LOAD_VALUE)) {
                $all_types = array_unique(array_merge(self::TRANSLATABLE_TYPES, self::CHOICE_TYPES));
                foreach ($all_types as $field_type) {
                    add_action('acf/render_field_settings/type=' . $field_type, array($this, 'render_translate_setting'));
                }
            }
        }

        public function render_atomic_settings($field)
        {
            if (!function_exists('acf_render_field_setting')) return;

            acf_render_field_setting($field, array(
                'label' => __('Tricot: Unified translation', 'tricot'),
                'instructions' => __('Treat the full HTML value as one translation string, even when it contains <br> or inline tags.', 'tricot'),
                'name' => self::FIELD_FLAG,
                'type' => 'true_false',
                'ui' => 1
            ));

            acf_render_field_setting($field, array(
                'label' => __('Tricot: Wrapper tag', 'tricot'),
                'instructions' => __('Auto uses span for text fields and div for WYSIWYG fields.', 'tricot'),
                'name' => self::FIELD_TAG,
                'type' => 'select',
                'choices' => array(
                    'auto' => __('Auto', 'tricot'),
                    'span' => __('span', 'tricot'),
                    'div' => __('div', 'tricot')
                ),
                'default_value' => 'auto'
            ));
        }

        public function render_translate_setting($field)
        {
            if (!function_exists('acf_render_field_setting')) return;

            acf_render_field_setting($field, array(
                'label' => __('Tricot: Auto-translate', 'tricot'),
                'instructions' => __('Automatically translate this field\'s value when read on the frontend. Disable for identifiers, SKUs, or non-textual data.', 'tricot'),
                'name' => self::FIELD_TRANSLATE,
                'type' => 'true_false',
                'ui' => 1,
                'default_value' => 1,
            ));
        }

        /* ================================================================
         * V1 — Atomic HTML wrapping
         * ================================================================ */

        public function wrap_atomic_field_value($value, $post_id, $field)
        {
            if (!$this->should_wrap_field_value($value, $field)) {
                return $value;
            }

            return tricot_wrap_unified_html($value, array(
                'tag' => $this->resolve_wrapper_tag($field),
                'class' => 'tricot-acf-atomic',
                'attributes' => array(
                    'data-tricot-acf-field' => isset($field['name']) ? $field['name'] : '',
                    'data-tricot-acf-type' => isset($field['type']) ? $field['type'] : ''
                )
            ));
        }

        private function should_wrap_field_value($value, $field)
        {
            if (!is_string($value) || trim($value) === '') return false;
            if (empty($field[self::FIELD_FLAG])) return false;
            return strpos($value, 'data-tricot-unified=') === false;
        }

        private function resolve_wrapper_tag($field)
        {
            $tag = isset($field[self::FIELD_TAG]) ? $field[self::FIELD_TAG] : 'auto';
            if (in_array($tag, array('div', 'span'), true)) return $tag;
            return (isset($field['type']) && $field['type'] === 'wysiwyg') ? 'div' : 'span';
        }

        /* ================================================================
         * V2 — Auto-translate via acf/load_value
         * ================================================================ */

        /**
         * Traduit la valeur d'un champ ACF au moment de sa lecture.
         *
         * @param mixed      $value    Valeur brute lue depuis `wp_postmeta` / `wp_options`.
         * @param int|string $post_id  Contexte de lecture (post ID, `options`, `user_X`, etc.).
         * @param array      $field    Définition ACF du champ.
         */
        public function translate_loaded_value($value, $post_id, $field)
        {
            if (!$this->should_translate_loaded($field)) return $value;
            if ($value === null || $value === '' || $value === false) return $value;

            // Repeater & Flexible Content — récursion sur chaque row.
            if (!empty($field['type']) && in_array($field['type'], array('repeater', 'flexible_content', 'group'), true)) {
                return $this->translate_nested($value, $post_id, $field);
            }

            // Types de champs à valeur texte simple
            if (in_array($field['type'] ?? '', self::TRANSLATABLE_TYPES, true)) {
                if (is_string($value) && trim($value) !== '') {
                    return $this->translate_string($value, $post_id, $field);
                }
            }

            // Choice fields — ACF retourne la valeur (key), pas le label.
            // La traduction doit se faire au rendu via `acf/format_value`,
            // mais comme ça dépend du format retour du champ, on se limite
            // ici aux cas où le champ retourne le label.
            if (in_array($field['type'] ?? '', self::CHOICE_TYPES, true)) {
                $return_format = $field['return_format'] ?? 'value';
                if ($return_format === 'label' || $return_format === 'array') {
                    // Laissons passer la valeur ; la traduction sera prise
                    // en charge lors de l'output via format_value (scan DOM).
                }
            }

            // Link field — structure `{title, url, target}`, on traduit title
            if (($field['type'] ?? '') === 'link' && is_array($value) && !empty($value['title'])) {
                $value['title'] = $this->translate_string($value['title'], $post_id, $field);
                return $value;
            }

            return $value;
        }

        /**
         * Récursion dans Repeater / Flexible Content / Group. ACF stocke
         * la valeur comme un tableau de rows ; on applique `load_value`
         * manuellement à chaque sous-champ via la sub-field definition.
         */
        private function translate_nested($value, $post_id, $field)
        {
            if (!is_array($value)) return $value;

            $sub_fields = $field['sub_fields'] ?? array();

            // Flexible Content : chaque row a un `acf_fc_layout` qui
            // pointe vers un layout. Chaque layout a ses propres sub_fields.
            if (($field['type'] ?? '') === 'flexible_content') {
                $layouts = array();
                foreach ($field['layouts'] ?? array() as $layout) {
                    if (!empty($layout['name'])) {
                        $layouts[$layout['name']] = $layout['sub_fields'] ?? array();
                    }
                }

                foreach ($value as &$row) {
                    if (!is_array($row) || empty($row['acf_fc_layout'])) continue;
                    $layout_name = $row['acf_fc_layout'];
                    $row_fields = $layouts[$layout_name] ?? array();
                    foreach ($row_fields as $sub) {
                        if (!empty($sub['name']) && isset($row[$sub['name']])) {
                            $row[$sub['name']] = $this->translate_loaded_value($row[$sub['name']], $post_id, $sub);
                        }
                    }
                }
                return $value;
            }

            // Group : value est un tableau assoc keyé par nom de sub-field.
            if (($field['type'] ?? '') === 'group') {
                foreach ($sub_fields as $sub) {
                    if (!empty($sub['name']) && isset($value[$sub['name']])) {
                        $value[$sub['name']] = $this->translate_loaded_value($value[$sub['name']], $post_id, $sub);
                    }
                }
                return $value;
            }

            // Repeater : value est un array indexé de rows, chaque row est
            // un array assoc keyé par nom de sub-field.
            foreach ($value as &$row) {
                if (!is_array($row)) continue;
                foreach ($sub_fields as $sub) {
                    if (!empty($sub['name']) && isset($row[$sub['name']])) {
                        $row[$sub['name']] = $this->translate_loaded_value($row[$sub['name']], $post_id, $sub);
                    }
                }
            }
            return $value;
        }

        private function translate_string($value, $post_id, $field)
        {
            if (!is_string($value)) return $value;

            // Construit un source_id stable par (post, champ) pour que les
            // traductions soient rattachées au bon contexte et survivent
            // aux modifications d'autres champs.
            $source_id = $this->build_source_id($post_id, $field);
            if (!$source_id) return $value;

            $translation = $this->tricot->translate->string_translate(
                $value, 'acf:' . ($field['type'] ?? 'text'), true, $source_id
            );
            return $translation['translated'] ?? $value;
        }

        private function build_source_id($post_id, $field)
        {
            $field_name = $field['name'] ?? '';
            if ($field_name === '') return null;

            // Options Pages : post_id = 'options' ou 'option'. On crée
            // un source_id dédié (identifiant élément = options, item_id = 0).
            if ($post_id === 'options' || $post_id === 'option') {
                return $this->tricot->urls->get_source_id(
                    0, 'acf_options', $field_name, $this->tricot->current_language
                );
            }

            // User meta : post_id = 'user_42'
            if (is_string($post_id) && strpos($post_id, 'user_') === 0) {
                $user_id = (int) substr($post_id, 5);
                return $this->tricot->urls->get_source_id(
                    $user_id, 'user', $field_name, $this->tricot->current_language
                );
            }

            // Term meta : post_id = 'term_42' ou '{taxonomy}_{term_id}'
            if (is_string($post_id) && strpos($post_id, 'term_') === 0) {
                $term_id = (int) substr($post_id, 5);
                return $this->tricot->urls->get_source_id(
                    $term_id, 'term', $field_name, $this->tricot->current_language
                );
            }

            // Post meta — cas majoritaire
            $numeric_id = (int) $post_id;
            if ($numeric_id <= 0) return null;
            $post_type = get_post_type($numeric_id) ?: 'post';

            return $this->tricot->urls->get_source_id(
                $numeric_id, 'post', $post_type . ':' . $field_name, $this->tricot->current_language
            );
        }

        private function should_translate_loaded($field)
        {
            // Uniquement frontend + langue non-source
            if (is_admin() && !wp_doing_ajax()) return false;
            if (!$this->tricot->can_translate()) return false;
            if ($this->tricot->current_language === $this->tricot->default_language) return false;

            // Respecte le flag par champ (défaut : activé)
            if (array_key_exists(self::FIELD_TRANSLATE, $field) && $field[self::FIELD_TRANSLATE] === false) {
                return false;
            }
            if (!empty($field[self::FIELD_TRANSLATE]) && $field[self::FIELD_TRANSLATE] === '0') {
                return false;
            }

            return true;
        }
    }
}
