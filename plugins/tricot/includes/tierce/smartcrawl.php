<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_SmartCrawl')) {
    /**
     * SmartCrawl SEO (WPMU DEV) integration.
     *
     * SmartCrawl expose des filtres `wds_*` (anciennement WDS = « WPMU
     * Dev Smartcrawl ») pour les titres et descriptions. La plupart de
     * ses sorties passent aussi par `document_title_parts`, déjà traité
     * par Tricot.
     *
     * @since 3.12.12
     */
    class Tricot_SmartCrawl
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            add_filter('wds_title',       array($this, 'translate_title'),       10, 1);
            add_filter('wds_metadesc',    array($this, 'translate_description'), 10, 1);
            add_filter('wds_opengraph_tags', array($this, 'translate_og_tags'),  10, 1);
            add_filter('wds_twitter_tags',   array($this, 'translate_twitter_tags'), 10, 1);
        }

        function translate_title($html)
        {
            return $this->translate_string($html, 'meta:title');
        }

        function translate_description($html)
        {
            return $this->translate_string($html, 'meta:description');
        }

        function translate_og_tags($tags)
        {
            if (!is_array($tags)) return $tags;
            foreach (array('og:title') as $k) {
                if (!empty($tags[$k])) $tags[$k] = $this->translate_string($tags[$k], 'meta:title');
            }
            foreach (array('og:description') as $k) {
                if (!empty($tags[$k])) $tags[$k] = $this->translate_string($tags[$k], 'meta:description');
            }
            if (!empty($tags['og:url'])) {
                $translated = $this->get_current_source_url();
                if ($translated) $tags['og:url'] = $translated;
            }
            return $tags;
        }

        function translate_twitter_tags($tags)
        {
            if (!is_array($tags)) return $tags;
            foreach (array('twitter:title') as $k) {
                if (!empty($tags[$k])) $tags[$k] = $this->translate_string($tags[$k], 'meta:title');
            }
            foreach (array('twitter:description') as $k) {
                if (!empty($tags[$k])) $tags[$k] = $this->translate_string($tags[$k], 'meta:description');
            }
            return $tags;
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
