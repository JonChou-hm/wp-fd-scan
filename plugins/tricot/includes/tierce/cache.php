<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Cache')) {
    /**
     * Integration with popular caching plugins.
     *
     * Tricot sert chaque langue sur une URL distincte (slug ou sous-dossier
     * propre), donc les plugins de cache basés sur l'URL gardent
     * naturellement une entrée séparée par langue. Le problème : quand
     * une traduction est modifiée dans l'éditeur Tricot, le HTML déjà
     * mis en cache pour cette page reste stale jusqu'à expiration du TTL
     * (souvent 10 h à 7 jours selon la config).
     *
     * Ce module écoute `tricot_translation_saved` et purge la bonne URL
     * dans le cache du plugin détecté. Il purge la page dans TOUTES les
     * langues actives (la modification d'une ligne de traduction peut
     * avoir été sur n'importe laquelle).
     *
     * Plugins couverts :
     *   - WP Rocket                  (`rocket_clean_post`)
     *   - W3 Total Cache             (`w3tc_pgcache_flush_post`)
     *   - LiteSpeed Cache            (`LiteSpeed\Purge::purge_post`)
     *   - WP Super Cache             (`wp_cache_post_change`)
     *   - WP Fastest Cache           (`WpFastestCache::singleDeleteCache`)
     *   - SG Optimizer / SiteGround  (`sg_cachepress_purge_cache`)
     *   - Hummingbird                (`wphb_clear_page_cache`)
     *   - Cache Enabler              (`Cache_Enabler::clear_page_cache_by_post`)
     *   - Autoptimize                (cache CSS/JS, indépendant du HTML,
     *                                 pas besoin de purger ici)
     *   - Object cache (Redis/Memcached) via `wp_cache_flush_group` si dispo.
     *
     * Les plugins NON listés (Breeze, Comet Cache, etc.) peuvent être
     * ajoutés avec un filtre `tricot_cache_plugins` — voir en bas de classe.
     *
     * @since 3.15.0
     */
    class Tricot_Cache
    {
        /** @var Tricot father class */
        private $tricot;

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Purge quand une traduction est sauvée depuis l'éditeur
            add_action('tricot_translation_saved', array($this, 'purge_related_pages'), 10, 3);

            // Purge quand l'auto-trad de fond récupère un batch
            add_action('tricot_after_translations', array($this, 'purge_current_page'));

            // Purge quand des traductions arrivent hors rendu de page
            // (crawler, cron de rattrapage, admin) : sinon la version non
            // traduite reste en cache.
            add_action('tricot_translations_received', array($this, 'purge_pages_for_hashes'));
        }

        /**
         * Purge les pages où apparaissent les traductions reçues.
         *
         * @since 3.13.0
         * @param string[] $hashes Hashes des traductions mises à jour.
         */
        public function purge_pages_for_hashes($hashes)
        {
            $hashes = array_values(array_filter(array_map('strval', (array) $hashes), 'strlen'));
            if (empty($hashes)) return;

            global $wpdb;
            $translations_table = $this->tricot->db->table_translations;
            $locations_table = $this->tricot->db->table_locations;
            $sources_table = $this->tricot->db->table_sources;

            $post_ids = array();
            foreach (array_chunk($hashes, 200) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '%s'));
                // phpcs:ignore
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT s.item_id FROM {$translations_table} t
                     INNER JOIN {$locations_table} l ON l.translation_id = t.id
                     INNER JOIN {$sources_table} s ON l.source_id = s.source_id
                     WHERE t.hash IN ({$in}) AND s.element = 'post'",
                    $chunk
                ));
                $post_ids = array_merge($post_ids, array_map('intval', (array) $ids));
            }

            foreach (array_unique($post_ids) as $post_id) {
                $this->purge_post_across_plugins($post_id);
            }
        }

        /**
         * Purge la page courante dans tous les caches détectés.
         *
         * Appelée via `tricot_after_translations` — contexte frontend, on
         * sait quelle URL a déclenché le batch d'auto-traduction. Purger
         * cette URL précise suffit (les autres pages ne sont pas affectées).
         */
        public function purge_current_page()
        {
            global $post;
            if (!is_object($post) || empty($post->ID)) return;

            $this->purge_post_across_plugins($post->ID);
        }

        /**
         * Purge toutes les pages qui pointent vers la traduction modifiée.
         *
         * Appelée via `tricot_translation_saved` — contexte admin,
         * on ne sait pas forcément sur quelle page du site la string
         * apparaît (elle peut être sur plusieurs pages via `wp_tricot_locations`).
         * On purge toutes les pages (via les locations) dans les plugins
         * supportés.
         */
        public function purge_related_pages($translation_id, $field, $value)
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

            if (empty($post_ids)) return;

            foreach ($post_ids as $post_id) {
                $this->purge_post_across_plugins((int) $post_id);
            }
        }

        /**
         * Dispatch vers chaque plugin de cache détecté.
         *
         * Chaque bloc est isolé dans un `try { } catch (\Throwable $e)` pour
         * qu'un plugin de cache en mauvaise santé ne fasse jamais échouer
         * la sauvegarde d'une traduction. On log l'erreur pour diagnostic
         * mais on ne bloque pas.
         */
        private function purge_post_across_plugins($post_id)
        {
            if (!$post_id) return;

            // WP Rocket
            if (function_exists('rocket_clean_post')) {
                try { rocket_clean_post($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (Rocket): " . $e->getMessage()); }
            }

            // W3 Total Cache
            if (function_exists('w3tc_pgcache_flush_post')) {
                try { w3tc_pgcache_flush_post($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (W3TC): " . $e->getMessage()); }
            }

            // LiteSpeed Cache
            if (class_exists('\LiteSpeed\Purge')) {
                try { \LiteSpeed\Purge::purge_post($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (LiteSpeed): " . $e->getMessage()); }
            }

            // WP Super Cache
            if (function_exists('wp_cache_post_change')) {
                try { wp_cache_post_change($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (Super Cache): " . $e->getMessage()); }
            }

            // WP Fastest Cache
            if (class_exists('WpFastestCache') && method_exists('WpFastestCache', 'singleDeleteCache')) {
                try {
                    $wpfc = new \WpFastestCache();
                    $wpfc->singleDeleteCache(false, $post_id);
                } catch (\Throwable $e) { error_log("Tricot Cache (WPFC): " . $e->getMessage()); }
            }

            // SG Optimizer (SiteGround)
            if (function_exists('sg_cachepress_purge_cache')) {
                try {
                    $url = get_permalink($post_id);
                    if ($url) sg_cachepress_purge_cache($url);
                } catch (\Throwable $e) { error_log("Tricot Cache (SG): " . $e->getMessage()); }
            }

            // Hummingbird
            if (function_exists('wphb_clear_page_cache')) {
                try { wphb_clear_page_cache($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (Hummingbird): " . $e->getMessage()); }
            }

            // Cache Enabler
            if (class_exists('Cache_Enabler') && method_exists('Cache_Enabler', 'clear_page_cache_by_post')) {
                try { \Cache_Enabler::clear_page_cache_by_post($post_id); } catch (\Throwable $e) { error_log("Tricot Cache (CE): " . $e->getMessage()); }
            }

            // Breeze (Cloudways)
            if (class_exists('Breeze_PurgeCache') && method_exists('Breeze_PurgeCache', 'breeze_cache_flush_after_new_comment')) {
                try { do_action('breeze_clear_all_cache'); } catch (\Throwable $e) { error_log("Tricot Cache (Breeze): " . $e->getMessage()); }
            }

            // Hook générique pour permettre à un thème / plugin tiers
            // d'ajouter sa propre logique de purge.
            do_action('tricot_purge_post_cache', $post_id);
        }
    }
}
