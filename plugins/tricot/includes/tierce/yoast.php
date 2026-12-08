<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Yoast')) {
    /**
     * Yoast SEO integration.
     *
     * Couvre les surfaces SEO que Yoast génère et que `document_title_parts`
     * (hook générique déjà branché dans `Tricot_Translate`) ne couvre pas
     * parce que Yoast court-circuite `wp_get_document_title()` avec sa
     * propre chaîne de filtres `wpseo_*`.
     *
     * @since 3.12.12
     */
    class Tricot_Yoast
    {
        /** @var Tricot father class */
        private $tricot;

        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Titre et méta-description (output sur chaque page publique)
            add_filter('wpseo_title',            array($this, 'translate_title'),       10, 1);
            add_filter('wpseo_metadesc',         array($this, 'translate_description'), 10, 1);

            // OpenGraph (Facebook / LinkedIn)
            add_filter('wpseo_opengraph_title',  array($this, 'translate_title'),       10, 1);
            add_filter('wpseo_opengraph_desc',   array($this, 'translate_description'), 10, 1);
            add_filter('wpseo_opengraph_url',    array($this, 'current_url'),           10, 1);

            // Twitter Card
            add_filter('wpseo_twitter_title',    array($this, 'translate_title'),       10, 1);
            add_filter('wpseo_twitter_description', array($this, 'translate_description'), 10, 1);

            // Canonical — doit matcher l'URL traduite
            add_filter('wpseo_canonical',        array($this, 'current_url'),           10, 1);

            // Sitemap XML — remplace les URLs par leur version traduite
            add_filter('wpseo_xml_sitemap_post_url', array($this, 'sitemap_post_url'), 10, 2);

            // Schema.org (JSON-LD) — Yoast 14+ émet un graphe schema
            add_filter('wpseo_schema_graph',     array($this, 'translate_schema_graph'), 10, 2);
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

        function sitemap_post_url($url, $post)
        {
            $translated = $this->get_translated_post_url($post);
            return $translated ?: $url;
        }

        /**
         * Traduit les `name`/`description`/`headline`/`articleBody` dans le
         * graphe Schema.org émis par Yoast. Laisse les URLs et identifiants
         * intacts (remplacés par les autres filtres canonical/og).
         */
        function translate_schema_graph($data, $context)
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

        private function get_translated_post_url($post)
        {
            if (!$post || empty($post->ID) || empty($post->post_type)) return '';
            if ($this->tricot->current_language == $this->tricot->default_language) return '';

            $source_id = $this->tricot->urls->get_source_id(
                $post->ID, 'post', $post->post_type, $this->tricot->current_language
            );
            if (!$source_id) return '';

            return $this->tricot->urls->get_source_url($source_id);
        }

        private function get_current_source_url()
        {
            if ($this->tricot->current_language == $this->tricot->default_language) return '';
            if (empty($this->tricot->urls->source_id)) return '';
            return $this->tricot->urls->get_source_url($this->tricot->urls->source_id);
        }
    }
}
