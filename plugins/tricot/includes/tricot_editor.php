<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Editor')) {
    /**
     * Class of the Tricot plugin.
     */
    class Tricot_Editor
    {
        /**
         * Types de traduction éditables in-place via le frontend editor.
         *
         * Source de vérité — utilisé par le tableau de validation pour
         * indiquer à l'admin si une chaîne est cliquable depuis le site
         * (in-place editor) ou seulement éditable via le tableau lui-même.
         *
         * Conditions d'éditabilité in-place :
         *   - Capturé par le scanner DOM (qui pose les markers `tricot`,
         *     `hash`, `original`, `tricot-attr`, `data-tricot-editor`).
         *   - Rendu visible quelque part dans le `<body>` (donc cliquable).
         *
         * Excluded de l'éditeur in-place (mais éditables dans la
         * validation table) :
         *   - `meta:title`, `meta:description`, `meta:image` : dans le
         *     `<head>`, pas cliquables.
         *   - `attachment` : URL pure, géré via le pipeline media library.
         *   - `gravityforms`, `wpforms`, `formidable`, `fluentforms` :
         *     rendus via les filtres natifs des plugins forms — la zone
         *     `.gform_wrapper` (et équivalents) est explicitement exclue
         *     du scanner DOM, donc aucun marker posé. Édition in-place
         *     possible uniquement si l'intégration appelle un helper de
         *     wrapping volontairement (réservé aux futures versions).
         *   - `woocommerce`, `media:*` : idem, rendus hors DOM scanner.
         *
         * @since 3.6.8
         * @return string[] Liste des types éditables in-place.
         */
        public static function frontend_editable_types(): array
        {
            return array(
                'content',        // nodeValue → wrapped in <tricot>
                'content-html',   // innerHTML → data-tricot-editor=html
                'innerHTML',      // alias DOM
                'nodeValue',      // alias DOM
                'attr',           // tricot-{attr}=hash
                'link',           // external links uniquement (gérés à part)
                'image',          // tricot + tricot_id + original
                'video',          // depuis 3.6.8 : tricot + original + hash
                'iframe',         // depuis 3.6.8 : tricot + original + hash
                'media-attr',     // tricot-media + original (background images)
                'title',          // wrapped via DOM
                'excerpt',        // wrapped via DOM
            );
        }

        /**
         * True si un type peut être édité directement depuis le frontend
         * editor (clic sur l'élément rendu). False = éditable seulement
         * via le tableau de validation côté admin.
         *
         * @since 3.6.8
         */
        public static function is_type_frontend_editable($type): bool
        {
            return in_array((string) $type, self::frontend_editable_types(), true);
        }


        /** @var Tricot father class */
        private $tricot;
        
        
        public $frontend_translator = false;
        
        
        function __construct(&$tricot)
        {
            global $wpdb;
            
            $this->tricot = &$tricot;
            
            add_action('wp', array($this, 'init_frontend_translator'));
            
            add_action('admin_bar_menu', array($this, 'admin_bar_frontend_translator'), 99);
            
        }
        
        function init_frontend_translator()
        {
            // phpcs:ignore
            if (isset($_GET["tricot_translate"]) && $this->tricot->can_translate() && $this->tricot->license->can("frontend_editor")) {
                $this->frontend_translator = true;
            }
            
            if ($this->tricot->can_translate() && $this->tricot->license->can("frontend_editor")) {
                add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
            }
            
        }
        
        public function enqueue_assets($hook)
        {
            
            if ($this->frontend_translator) {
                
                wp_enqueue_style(
                     'tricot-frontend-translator',
                     TRICOT_URL . 'assets/css/frontend-translator.css',
                     array(),
                     TRICOT_VERSION
                 );
                
                wp_enqueue_media();
                // Enregistrer Google Material Icons
                wp_enqueue_style('material-icons', 'https://fonts.googleapis.com/icon?family=Material+Icons', array(), TRICOT_VERSION);
                
                
                wp_enqueue_script(
                    'tricot-frontend-translator',
                    TRICOT_URL . 'assets/js/frontend-translator.js',
                    array('jquery'),
                    TRICOT_VERSION,
                    true
                );
                
                wp_localize_script('tricot-frontend-translator', 'tricotEditor', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tricot_nonce'),
                    'plugin_url' => TRICOT_URL,
                    'translations' => $this->tricot->translate->translations,
                    'lang' => $this->tricot->current_language,
                    'source_id' => $this->tricot->urls->source_id,
                    'strings' => array(
                        'text_validation' => __( 'Identify this string as valid', 'tricot'),
                    )
                ));
            }
        }
        
        function admin_bar_frontend_translator($admin_bar)
        {
            
            if (!($this->tricot->can_translate() && $this->tricot->license->can("frontend_editor") && $this->tricot->urls->source_id)) {
                return; // security check.
            }
            //$this->frontend_translator
            $admin_bar->add_menu([
                'id' => 'tricot_translate',
                'title' => __('Translate', 'tricot'),
                'href' => esc_url($this->tricot->urls->get_source_url($this->tricot->urls->source_id) . (($this->frontend_translator) ? '' : '?tricot_translate')),
                'parent' => null,
                'group' => false,
                'meta' => array('class' => ($this->frontend_translator) ? "tricot_translation_actived" : ""),
            ]);
        }
        
    }
    
}