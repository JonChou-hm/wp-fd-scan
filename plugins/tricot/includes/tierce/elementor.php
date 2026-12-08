<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Elementor')) {
    /**
     * Elementor / Elementor Pro integration.
     *
     * Le scan DOM global de Tricot catche déjà la majeure partie du
     * contenu Elementor (titres, paragraphes, boutons, listes, etc.)
     * puisque ce sont des nœuds HTML standards dans la sortie finale
     * de la page. Cette classe couvre les cas où le scan DOM ne suffit
     * pas :
     *
     *   1. **Dynamic Tags** (Elementor Pro) — valeurs injectées après
     *      le scan DOM via `$dynamic_tags_manager`. Hook
     *      `elementor_pro/dynamic_tags/tag_value` pour traduire avant
     *      l'insertion.
     *
     *   2. **Cache HTML** — Elementor met son HTML en cache dans
     *      `_elementor_css` (post_meta + fichier). Quand une traduction
     *      est modifiée depuis l'admin, ce cache doit être invalidé sinon
     *      les visiteurs continuent de voir l'ancienne version.
     *
     *   3. **Mode édition** — la preview et le backend Elementor ne
     *      doivent PAS traduire, sinon l'éditeur voit des chaînes
     *      traduites qu'il ne peut pas modifier.
     *
     * @since 3.15.0
     */
    class Tricot_Elementor
    {
        /** @var Tricot father class */
        private $tricot;

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Mode édition / preview : court-circuite toute traduction
            add_filter('tricot_can_translate', array($this, 'skip_in_editor'), 10, 1);

            // Cache Elementor — purger quand une traduction est sauvegardée.
            //
            // Important : ne pas purger sur `tricot_after_translations`.
            // Ce hook s'exécute pendant le traitement du buffer frontend,
            // après qu'Elementor a déjà imprimé le lien vers
            // /uploads/elementor/css/post-*.css dans le HTML. Supprimer le
            // fichier à ce moment crée une fenêtre où le navigateur reçoit
            // le HTML traduit puis demande un CSS qui vient d'être effacé.
            add_action('tricot_translation_saved', array($this, 'purge_elementor_cache'), 15, 3);

            // Dynamic Tags (Elementor Pro uniquement)
            if (defined('ELEMENTOR_PRO_VERSION')) {
                add_filter('elementor_pro/dynamic_tags/tag_value', array($this, 'translate_dynamic_tag'), 20, 2);
            }
        }

        /**
         * Signale à Tricot de ne pas traduire quand on est en mode
         * édition / preview Elementor — sinon l'éditeur affiche du
         * contenu traduit qu'il ne sait pas mapper à son modèle.
         */
        public function skip_in_editor($can)
        {
            if (!$can) return $can;

            if (isset($_GET['elementor-preview']) && $_GET['elementor-preview']) return false;
            if (defined('ELEMENTOR_EDIT_MODE') && ELEMENTOR_EDIT_MODE) return false;

            // Ajax Elementor (sauvegarde, preview)
            if (wp_doing_ajax() && isset($_REQUEST['action']) && strpos($_REQUEST['action'], 'elementor') === 0) {
                return false;
            }

            return $can;
        }

        /**
         * Traduit la valeur retournée par un Dynamic Tag Elementor Pro.
         *
         * Les dynamic tags sont des marqueurs dans le contenu (ex.
         * {{post-title}}) remplacés à la volée par leur valeur. Le scan
         * DOM ne les voit pas parce qu'ils sont substitués APRÈS le
         * rendu du widget. On les traduit ici.
         *
         * @param string $value  Valeur retournée par le tag
         * @param object $tag    Instance du tag Elementor
         */
        public function translate_dynamic_tag($value, $tag)
        {
            if (!$this->should_translate()) return $value;
            if (empty($value) || !is_string($value)) return $value;

            $source_id = $this->tricot->urls->source_id ?? null;
            if (!$source_id) return $value;

            $translation = $this->tricot->translate->string_translate(
                $value, 'elementor:dynamic_tag', true, $source_id
            );
            return $translation['translated'] ?? $value;
        }

        /**
         * Purge les fichiers CSS/HTML générés par Elementor pour les
         * pages concernées par la traduction modifiée.
         */
        public function purge_elementor_cache($translation_id, $field, $value)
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
                $this->purge_post_css((int) $post_id);
            }
        }

        private function purge_post_css($post_id)
        {
            // Invalide les méta de cache stockés sur le post
            delete_post_meta($post_id, '_elementor_css');
            delete_post_meta($post_id, '_elementor_data_sanitized');
            delete_post_meta($post_id, '_elementor_element_cache');

            // Supprime le fichier CSS physique si l'API Elementor est chargée
            if (class_exists('\Elementor\Core\Files\CSS\Post')) {
                try {
                    $css_file = new \Elementor\Core\Files\CSS\Post($post_id);
                    $css_file->delete();
                } catch (\Throwable $e) {
                    error_log("Tricot Elementor: failed to delete CSS file for post #{$post_id} — " . $e->getMessage());
                }
            }
        }

        private function should_translate()
        {
            if (!$this->tricot->can_translate()) return false;
            if ($this->tricot->current_language === $this->tricot->default_language) return false;
            if (isset($_GET['elementor-preview']) && $_GET['elementor-preview']) return false;
            if (defined('ELEMENTOR_EDIT_MODE') && ELEMENTOR_EDIT_MODE) return false;
            if (is_admin() && !wp_doing_ajax()) return false;
            return true;
        }
    }
}
