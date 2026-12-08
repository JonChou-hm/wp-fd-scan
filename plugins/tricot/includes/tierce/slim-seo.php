<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_SlimSEO')) {
    /**
     * Slim SEO integration.
     *
     * Slim SEO est un plugin minimaliste qui respecte beaucoup les
     * filtres WP core — le titre passe donc par `document_title_parts`
     * déjà couvert. On complète avec les filtres Slim-SEO spécifiques
     * pour description / OG / canonical.
     *
     * @since 3.12.12
     */
    class Tricot_SlimSEO
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Description méta
            add_filter('slim_seo_meta_description', array($this, 'translate_description'), 10, 1);

            // OpenGraph
            add_filter('slim_seo_open_graph_title', array($this, 'translate_title'),       10, 1);
            add_filter('slim_seo_open_graph_description', array($this, 'translate_description'), 10, 1);
            add_filter('slim_seo_open_graph_url',   array($this, 'current_url'),           10, 1);

            // Twitter
            add_filter('slim_seo_twitter_title',    array($this, 'translate_title'),       10, 1);
            add_filter('slim_seo_twitter_description', array($this, 'translate_description'), 10, 1);

            // Canonical
            add_filter('slim_seo_canonical_url',    array($this, 'current_url'),           10, 1);
        }

        function translate_title($html)
        {
            return $this->translate_string($html, 'meta:title');
        }

        function translate_description($html)
        {
            return $this->translate_string($html, 'meta:description');
        }

        function current_url($url)
        {
            $translated = $this->get_current_source_url();
            return $translated ?: $url;
        }

        /* ----- helpers partagés ----- */

        private function translate_string($html, $type)
        {
            if (empty($html)) return $html;
            if ($this->tricot->current_language == $this->tricot->default_language) return $html;
            if (empty($this->tricot->urls->source_id)) return $html;

            $translation = $this->tricot->translate->string_translate(
                (string) $html, $type, true, $this->tricot->urls->source_id
            );
            if (isset($translation['translated']) && $translation['translated']) {
                return $translation['translated'];
            }
            return $html;
        }

        private function get_current_source_url()
        {
            if ($this->tricot->current_language == $this->tricot->default_language) return '';
            if (empty($this->tricot->urls->source_id)) return '';
            return $this->tricot->urls->get_source_url($this->tricot->urls->source_id);
        }
    }
}
