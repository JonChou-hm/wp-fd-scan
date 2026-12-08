<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_AIOSEO')) {
    /**
     * All In One SEO (AIOSEO) integration.
     *
     * AIOSEO court-circuite `wp_get_document_title()` et émet ses propres
     * méta via `aioseo_*` filters. Sans cette classe, titres / descriptions
     * / OG / Twitter / canonical restaient dans la langue par défaut.
     *
     * @since 3.12.12
     */
    class Tricot_AIOSEO
    {
        /** @var Tricot father class */
        private $tricot;

        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Titre et description
            add_filter('aioseo_title',           array($this, 'translate_title'),       10, 1);
            add_filter('aioseo_description',     array($this, 'translate_description'), 10, 1);

            // Canonical
            add_filter('aioseo_canonical_url',   array($this, 'current_url'),           10, 1);

            // OpenGraph
            add_filter('aioseo_facebook_title',  array($this, 'translate_title'),       10, 1);
            add_filter('aioseo_facebook_description', array($this, 'translate_description'), 10, 1);

            // Twitter
            add_filter('aioseo_twitter_title',   array($this, 'translate_title'),       10, 1);
            add_filter('aioseo_twitter_description', array($this, 'translate_description'), 10, 1);

            // Sitemap — URLs des entrées
            add_filter('aioseo_sitemap_post',    array($this, 'sitemap_entry'),         10, 2);
            // Fallback sur l'ancien filtre (AIOSEO pre-4.x)
            add_filter('aioseop_sitemap_url',    array($this, 'sitemap_url_legacy'),    10, 1);

            // Schema.org (JSON-LD)
            add_filter('aioseo_schema_output',   array($this, 'translate_schema'),      10, 1);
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

        function sitemap_entry($entry, $post)
        {
            if (!is_array($entry) || empty($entry['loc'])) return $entry;
            if ($this->tricot->current_language == $this->tricot->default_language) return $entry;
            if (!is_object($post) || empty($post->ID) || empty($post->post_type)) return $entry;

            $source_id = $this->tricot->urls->get_source_id(
                $post->ID, 'post', $post->post_type, $this->tricot->current_language
            );
            if ($source_id) {
                $translated = $this->tricot->urls->get_source_url($source_id);
                if ($translated) $entry['loc'] = $translated;
            }

            return $entry;
        }

        function sitemap_url_legacy($url)
        {
            // Filtre legacy — on ne peut pas mapper à un post précis ici,
            // donc on retourne tel quel. La traduction passe par le filtre
            // moderne `aioseo_sitemap_post` quand disponible.
            return $url;
        }

        function translate_schema($data)
        {
            if ($this->tricot->current_language == $this->tricot->default_language) return $data;

            $translatable_keys = array('name', 'description', 'headline', 'articleBody', 'caption');
            $data = $this->walk_and_translate($data, $translatable_keys);
            return $data;
        }

        private function walk_and_translate($node, $keys)
        {
            if (!is_array($node) && !is_object($node)) return $node;

            if (is_object($node)) {
                foreach ($keys as $key) {
                    if (isset($node->$key) && is_string($node->$key)) {
                        $type = ($key === 'description' || $key === 'caption')
                            ? 'meta:description'
                            : 'meta:title';
                        $node->$key = $this->translate_string($node->$key, $type);
                    }
                }
                return $node;
            }

            foreach ($node as $k => &$v) {
                if (in_array($k, $keys, true) && is_string($v)) {
                    $type = ($k === 'description' || $k === 'caption')
                        ? 'meta:description'
                        : 'meta:title';
                    $v = $this->translate_string($v, $type);
                } elseif (is_array($v) || is_object($v)) {
                    $v = $this->walk_and_translate($v, $keys);
                }
            }
            return $node;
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
