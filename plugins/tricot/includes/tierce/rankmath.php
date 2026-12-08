<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_RankMath')) {
    /**
     * Rank Math SEO integration.
     *
     * Rank Math court-circuite le `document_title_parts` standard et émet
     * son propre graphe JSON-LD via `rank_math/*` hooks. Sans cette classe,
     * tous les sites sous Rank Math servaient les méta (titre, desc, OG,
     * Twitter, canonical, JSON-LD) dans la langue par défaut, peu importe
     * la langue visitée.
     *
     * @since 3.12.12
     */
    class Tricot_RankMath
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Titre + description de la page (frontend)
            add_filter('rank_math/frontend/title',       array($this, 'translate_title'),       10, 1);
            add_filter('rank_math/frontend/description', array($this, 'translate_description'), 10, 1);

            // Canonical — doit matcher l'URL traduite
            add_filter('rank_math/frontend/canonical',   array($this, 'current_url'),           10, 1);

            // OpenGraph
            add_filter('rank_math/opengraph/facebook/og_title', array($this, 'translate_title'),       10, 1);
            add_filter('rank_math/opengraph/facebook/og_description', array($this, 'translate_description'), 10, 1);
            add_filter('rank_math/opengraph/facebook/og_url',         array($this, 'current_url'),            10, 1);

            // Twitter Card
            add_filter('rank_math/opengraph/twitter/twitter_title', array($this, 'translate_title'),       10, 1);
            add_filter('rank_math/opengraph/twitter/twitter_description', array($this, 'translate_description'), 10, 1);

            // Sitemap XML — URLs des entrées traduites
            add_filter('rank_math/sitemap/entry',        array($this, 'sitemap_entry'),         10, 3);

            // JSON-LD (Schema.org)
            add_filter('rank_math/json_ld',              array($this, 'translate_json_ld'),     10, 2);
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

        /**
         * Remplace l'URL d'une entrée sitemap Rank Math par la version
         * traduite dans la langue courante du crawl sitemap.
         *
         * Signature : ($url, $type, $object) — object est un WP_Post pour
         * les types de post standards.
         */
        function sitemap_entry($url, $type, $object)
        {
            if (!is_array($url) || empty($url['loc'])) return $url;
            if ($this->tricot->current_language == $this->tricot->default_language) return $url;

            if (is_object($object) && isset($object->ID, $object->post_type)) {
                $source_id = $this->tricot->urls->get_source_id(
                    $object->ID, 'post', $object->post_type, $this->tricot->current_language
                );
                if ($source_id) {
                    $translated_url = $this->tricot->urls->get_source_url($source_id);
                    if ($translated_url) $url['loc'] = $translated_url;
                }
            }

            return $url;
        }

        /**
         * Traduit les champs textuels du graphe JSON-LD de Rank Math.
         */
        function translate_json_ld($data, $jsonld)
        {
            if ($this->tricot->current_language == $this->tricot->default_language) return $data;
            if (!is_array($data)) return $data;

            $translatable_keys = array('name', 'description', 'headline', 'articleBody', 'caption');

            foreach ($data as &$node) {
                if (!is_array($node)) continue;
                foreach ($translatable_keys as $key) {
                    if (!empty($node[$key]) && is_string($node[$key])) {
                        $type = ($key === 'description' || $key === 'caption')
                            ? 'meta:description'
                            : 'meta:title';
                        $node[$key] = $this->translate_string($node[$key], $type);
                    }
                }
            }

            return $data;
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
