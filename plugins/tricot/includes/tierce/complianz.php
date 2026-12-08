<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Complianz')) {
    /**
     * Complianz (RGPD / cookies consent) integration.
     *
     * Complianz gère son propre mécanisme multi-langue natif, mais de
     * nombreux clients préfèrent centraliser toutes leurs traductions
     * dans Tricot pour garder un workflow unique. Cette classe branche
     * les chaînes du bandeau / modal de consentement sur Tricot quand
     * la langue courante diffère de la langue source.
     *
     * **Obligation légale** : le bandeau cookies doit être servi dans
     * la langue du visiteur pour être valide RGPD — d'où cette
     * intégration. Les hooks `cmplz_*` ne sont émis que quand Complianz
     * est actif, donc le fichier peut être require'd inconditionnellement
     * sans side-effects.
     *
     * Surfaces couvertes :
     *   - Titre et message du bandeau
     *   - Boutons : Accept, Decline, Save preferences, Manage consent
     *   - Catégories de cookies (Functional, Statistics, Marketing, etc.)
     *   - Descriptions des catégories
     *   - Readmore (lien vers Cookie Policy)
     *   - Titre du modal de préférences
     *   - Placeholder des iframes bloquées
     *
     * Non couvert (géré par Complianz lui-même) :
     *   - La Cookie Policy page (CPT) — passe par le flow standard CPT
     *   - Les scripts de tracking — non-textuels
     *
     * @since 3.16.0
     */
    class Tricot_Complianz
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Bandeau principal
            add_filter('cmplz_text',                  array($this, 'translate_string'), 20, 2);
            add_filter('cmplz_cookie_warning_text',   array($this, 'translate_string'), 20, 1);
            add_filter('cmplz_banner_title',          array($this, 'translate_string'), 20, 1);

            // Boutons
            add_filter('cmplz_accept_text',           array($this, 'translate_string'), 20, 1);
            add_filter('cmplz_deny_text',             array($this, 'translate_string'), 20, 1);
            add_filter('cmplz_save_preferences_text', array($this, 'translate_string'), 20, 1);
            add_filter('cmplz_view_preferences_text', array($this, 'translate_string'), 20, 1);

            // Catégories et descriptions
            add_filter('cmplz_category_title',        array($this, 'translate_string'), 20, 2);
            add_filter('cmplz_category_description',  array($this, 'translate_string'), 20, 2);

            // Readmore / policy link
            add_filter('cmplz_readmore_text',         array($this, 'translate_string'), 20, 1);

            // Données des scripts blocks (descriptions des services)
            add_filter('cmplz_script_title',          array($this, 'translate_string'), 20, 1);
            add_filter('cmplz_script_description',    array($this, 'translate_string'), 20, 1);

            // Bandeau de placeholder pour les iframes bloquées
            add_filter('cmplz_placeholder_text',      array($this, 'translate_string'), 20, 1);
        }

        public function translate_string($value, $context = null)
        {
            if (!$this->should_translate() || !is_string($value) || trim($value) === '') return $value;

            $source_id = $this->build_source_id();
            if (!$source_id) return $value;

            $translation = $this->tricot->translate->string_translate(
                $value, 'complianz', true, $source_id
            );
            return $translation['translated'] ?? $value;
        }

        private function build_source_id()
        {
            // UI Complianz = contenu site-wide, non lié à un post.
            // source_id stable pour regrouper toutes les chaînes.
            return $this->tricot->urls->get_source_id(
                0, 'plugin_ui', 'complianz',
                $this->tricot->current_language
            );
        }

        private function should_translate()
        {
            if (!$this->tricot->can_translate()) return false;
            if ($this->tricot->current_language === $this->tricot->default_language) return false;
            return true;
        }
    }
}
