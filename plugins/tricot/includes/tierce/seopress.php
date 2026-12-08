<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_SEOPress')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_SEOPress
    {
        /** @var Tricot father class */
        private $tricot;
        
        
        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {
            $this->tricot = &$tricot;
            
            //Sitemaps SeoPRess
            add_filter('seopress_sitemaps_home_url', array($this, 'sp_sitemaps_home_url'), 10, 1);
            add_filter('seopress_sitemaps_external_link', array($this, 'sp_sitemaps_external_link'), 10, 1);
            add_filter('seopress_sitemaps_single_url', array($this, 'sp_sitemaps_single_url'), 10, 2);
            
            add_filter('seopress_titles_title', array($this, 'sp_titles_title'), 10, 1);
            add_filter('seopress_titles_desc', array($this, 'sp_titles_desc'), 10, 1);
        }
        
        
        function sp_sitemaps_home_url($home_url)
        {
            $home_url = home_url("/");
            
            return $home_url;
        }
        
        function sp_sitemaps_external_link($custom_sitemap)
        {
            
            //  var_dump($this->tricot->current_language);
            $langues_actives = $this->tricot->langues_actives();
            unset($langues_actives[$this->tricot->default_language]);
            if ($this->tricot->current_language == $this->tricot->default_language) {
                $tmp = $this->tricot->current_language;
                foreach ($langues_actives as $lang => $langue) {
                    $this->tricot->current_language = $lang;
                    if (isset($langue["public"]) && $langue["public"]) {
                        $custom_sitemap[] = array('sitemap_url' => home_url("sitemaps.xml"));
                    }
                }
                $this->tricot->current_language = $tmp;
            }
            
            
            return $custom_sitemap;
        }
        
        function sp_sitemaps_single_url($url, $post)
        {
            if ($this->tricot->current_language != $this->tricot->default_language) {
                $source_id = $this->tricot->urls->get_source_id($post->ID, "post", $post->post_type, $this->tricot->current_language);
                if ($source_id) {
                    $url["loc"] = $this->tricot->urls->get_source_url($source_id);
                }
            }
            
            return $url;
        }
        
        function sp_titles_title($html)
        {
            if (!empty($html)) {
                if ($this->tricot->current_language != $this->tricot->default_language) {
                    if (isset($this->tricot->urls->source_id) && $this->tricot->urls->source_id) {
                        if (seopress_get_service('TitleOption')->getSeparator()) {
                            $sep = ' ' . htmlspecialchars(seopress_get_service('TitleOption')->getSeparator()) . ' ';
                        } else {
                            $sep = ' - ';
                        }
                        $titles = explode($sep, $html);
                        foreach ($titles as &$title) {
                            $translation = $this->tricot->translate->string_translate(trim($title), "meta:title", true, $this->tricot->urls->source_id);
                            if (isset($translation["translated"]) && $translation["translated"]) {
                                $title = esc_attr($translation["translated"]);
                            }
                        }
                        $html = implode($sep, $titles);
                        
                    }
                }
            }
            
            return $html;
        }
        
        function sp_titles_desc($html)
        {
            if (!empty($html)) {
                if ($this->tricot->current_language != $this->tricot->default_language) {
                    if (isset($this->tricot->urls->source_id) && $this->tricot->urls->source_id) {
                        $translation = $this->tricot->translate->string_translate($html, "meta:description", true, $this->tricot->urls->source_id);
                        if (isset($translation["translated"]) && $translation["translated"]) {
                            $html = esc_attr($translation["translated"]);
                        }
                    }
                }
            }
            return $html;
        }
        
    }
}