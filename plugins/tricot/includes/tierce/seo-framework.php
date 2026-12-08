<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_SEO_Framework')) {
    /**
     * The SEO Framework (autodescription) integration.
     *
     * Moins agressif que Yoast/RankMath/AIOSEO : TSF respecte globalement
     * `document_title_parts` donc le titre est déjà traduit par
     * `Tricot_Translate`. Cette classe complète avec la description,
     * le canonical, l'OpenGraph et le sitemap.
     *
     * @since 3.12.12
     */
    class Tricot_SEO_Framework
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Titre final (après les hooks document_title_parts). Safety net
            // au cas où TSF génère un titre via sa propre API.
            add_filter('the_seo_framework_pro_add_content',  array($this, 'passthrough'),           10, 1);
            add_filter('the_seo_framework_title_from_generation', array($this, 'translate_title'), 10, 1);
            add_filter('the_seo_framework_custom_field_title',    array($this, 'translate_title'), 10, 1);

            // Description
            add_filter('the_seo_framework_generated_description', array($this, 'translate_description'), 10, 1);
            add_filter('the_seo_framework_custom_field_description', array($this, 'translate_description'), 10, 1);

            // Canonical URL
            add_filter('the_seo_framework_rel_canonical_output', array($this, 'current_url'), 10, 1);

            // OpenGraph
            add_filter('the_seo_framework_ogtitle_output',   array($this, 'translate_title'),       10, 1);
            add_filter('the_seo_framework_ogdescription_output', array($this, 'translate_description'), 10, 1);
            add_filter('the_seo_framework_ogurl_output',     array($this, 'current_url'),           10, 1);

            // Twitter
            add_filter('the_seo_framework_twittertitle_output', array($this, 'translate_title'), 10, 1);
            add_filter('the_seo_framework_twitterdescription_output', array($this, 'translate_description'), 10, 1);

            // Sitemap entries
            add_filter('the_seo_framework_sitemap_additional_urls', array($this, 'sitemap_additional'), 10, 1);
        }

        function passthrough($value) { return $value; }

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

        /**
         * Ajoute les URLs traduites au sitemap TSF pour les langues actives.
         */
        function sitemap_additional($urls)
        {
            // TSF gère assez bien son sitemap natif ; on ne force pas
            // d'injection ici pour éviter les doublons. Les URLs de base
            // sont déjà correctes via le `rel_canonical_output` filter.
            return $urls;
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
