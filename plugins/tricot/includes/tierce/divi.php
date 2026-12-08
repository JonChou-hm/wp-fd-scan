<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Divi')) {
    /**
     * Divi / Divi Builder (Elegant Themes) integration.
     *
     * Divi rend ses modules via shortcodes (`[et_pb_*]`) évalués
     * côté PHP avant l'envoi au navigateur. La plupart du contenu
     * (Heading, Text, Button, Testimonial, CTA, Blurb) est donc
     * capté par le scan DOM Tricot en sortie. Cette classe couvre
     * les deux aspects que le scan DOM ne gère pas :
     *
     *   1. **Cache statique Divi** — Divi pré-compile un CSS et un
     *      HTML cache par post ID dans `wp-content/et-cache/`. Quand
     *      une traduction change, ce cache doit être invalidé.
     *      Hook : `et_core_page_resource_auto_clear` + suppression
     *      manuelle des fichiers via `ET_Core_PageResource::remove_static_resources()`.
     *
     *   2. **Mode Visual Builder** — ne pas traduire le contenu
     *      quand on est dans l'éditeur visuel Divi, sinon les
     *      modifications côté éditeur écrasent le contenu source
     *      avec du contenu traduit. Détection via `et_core_is_fb_enabled()`
     *      ou paramètre `et_fb=1`.
     *
     *   3. **Divi Contact Form** (module natif) — les labels et
     *      messages de confirmation passent par des filtres
     *      `et_pb_contact_form_*`.
     *
     *   4. **Divi Blog / Shop / Portfolio modules** qui affichent
     *      du contenu récupéré depuis d'autres posts — leur markup
     *      passe par le scan DOM, rien de spécial à faire.
     *
     * @since 3.16.0
     */
    class Tricot_Divi
    {
        /** @var Tricot father class */
        private $tricot;

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // 1. Skip du Visual Builder
            add_filter('tricot_can_translate', array($this, 'skip_in_visual_builder'), 10, 1);

            // 2. Purge du cache statique Divi uniquement quand une traduction
            // change réellement (sauvegarde). On NE s'accroche PLUS à
            // `tricot_after_translations`, qui se déclenche à CHAQUE rendu de
            // page traduite : purger à chaque vue neutraliserait le cache Divi
            // (le module Elementor évite explicitement ce même piège).
            add_action('tricot_translation_saved', array($this, 'purge_divi_cache'), 15, 3);

            // 3. Module Contact Form — labels et messages
            add_filter('et_pb_contact_form_button_text',      array($this, 'translate_string'), 20, 1);
            add_filter('et_pb_contact_form_success_message',  array($this, 'translate_string'), 20, 1);
            add_filter('et_pb_contact_form_captcha_label',    array($this, 'translate_string'), 20, 1);

            // 4. Boutons « Read more » des modules blog / shop
            add_filter('et_pb_blog_read_more_text',           array($this, 'translate_string'), 20, 1);
        }

        public function skip_in_visual_builder($can)
        {
            if (!$can) return $can;

            // Paramètre query — set par Divi dans l'URL de l'éditeur
            if (isset($_GET['et_fb']) && $_GET['et_fb']) return false;
            if (isset($_GET['PageSpeed']) && $_GET['PageSpeed'] === 'off' && isset($_GET['et_fb'])) return false;

            // Fonction Divi disponible depuis Divi 3.x
            if (function_exists('et_core_is_fb_enabled') && et_core_is_fb_enabled()) return false;

            // AJAX du builder (sauvegarde, preview)
            if (wp_doing_ajax() && isset($_REQUEST['action']) && strpos($_REQUEST['action'], 'et_fb') === 0) {
                return false;
            }

            return $can;
        }

        public function translate_string($value)
        {
            if (!$this->should_translate() || !is_string($value) || $value === '') return $value;
            $source_id = $this->tricot->urls->source_id ?? null;
            if (!$source_id) return $value;

            $translation = $this->tricot->translate->string_translate(
                $value, 'divi', true, $source_id
            );
            return $translation['translated'] ?? $value;
        }

        public function purge_divi_cache($translation_id, $field, $value)
        {
            if ($field !== 'translated') return;
            if (empty($translation_id)) return;

            global $wpdb;
            $locations_table = $this->tricot->db->table_locations;
            $sources_table   = $this->tricot->db->table_sources;

            // phpcs:ignore
            $post_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT s.item_id FROM {$locations_table} l
                 INNER JOIN {$sources_table} s ON l.source_id = s.source_id
                 WHERE l.translation_id = %d AND s.element = %s",
                (int) $translation_id, 'post'
            ));

            foreach ($post_ids as $post_id) {
                $this->purge_post_cache((int) $post_id);
            }
        }

        private function purge_post_cache($post_id)
        {
            // NE JAMAIS supprimer `_et_pb_use_builder` ni `_et_builder_version` :
            // ce ne sont pas des métas de cache mais les drapeaux structurels
            // qui indiquent à Divi que le post utilise le Builder. Les effacer
            // effondre la mise en page (shortcodes [et_pb_*] rendus bruts) —
            // perte de données côté client. Seul `et_enqueued_post_fonts` est
            // réellement un cache (polices enqueue) et peut être régénéré.
            delete_post_meta($post_id, 'et_enqueued_post_fonts');

            // API Divi pour invalider les fichiers statiques
            if (class_exists('ET_Core_PageResource') && method_exists('ET_Core_PageResource', 'remove_static_resources')) {
                try {
                    \ET_Core_PageResource::remove_static_resources($post_id, 'all');
                } catch (\Throwable $e) {
                    error_log("Tricot Divi: failed to remove static resources for post #{$post_id} — " . $e->getMessage());
                }
            }

            // Cache du shortcode (Divi 4+ le stocke en transient)
            delete_transient('et_pb_module_shortcode_cache_' . $post_id);
        }

        private function should_translate()
        {
            if (!$this->tricot->can_translate()) return false;
            if ($this->tricot->current_language === $this->tricot->default_language) return false;
            if (function_exists('et_core_is_fb_enabled') && et_core_is_fb_enabled()) return false;
            if (isset($_GET['et_fb']) && $_GET['et_fb']) return false;
            return true;
        }
    }
}
