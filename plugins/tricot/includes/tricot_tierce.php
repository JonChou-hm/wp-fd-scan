<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Tierce')) {
    /**
     * Class of the Tricot plugin.
     *
     * Registers integrations with popular third-party plugins detected on
     * the site. SEO plugins sont traités en bloc ci-dessous : chaque
     * intégration dédiée hooke les filtres spécifiques du plugin cible
     * (titres, descriptions, OG, Twitter, canonical, sitemap, JSON-LD).
     * Les plugins SEO moins répandus retombent sur le hook générique
     * `document_title_parts` déjà branché par `Tricot_Translate`.
     */
    class Tricot_Tierce
    {
        /** @var Tricot father class */
        private $tricot;

        public $seopress;
        public $woocommerce;
        public $gravityforms;
        public $acf;

        // SEO plugins (intégrations dédiées, une classe chacun)
        public $yoast;
        public $rankmath;
        public $aioseo;
        public $seo_framework;
        public $slim_seo;
        public $smartcrawl;

        // Form plugins
        public $wpforms;
        public $formidable;
        public $fluentforms;

        // Page builders
        public $elementor;
        public $divi;

        // Events / booking
        public $events_calendar;

        // Compliance / RGPD
        public $complianz;

        // Infrastructure (cache plugins — always on)
        public $cache;


        /**
         * Constructor.
         */
        function __construct(&$tricot)
        {

            $this->tricot = &$tricot;

            // phpcs:ignore
            $active_plugins = apply_filters('active_plugins', get_option('active_plugins'));

            // --- Plugins SEO : chaque plugin qui court-circuite les filtres
            // WP core (Yoast, RankMath, AIOSEO…) a sa propre intégration.
            // Plugins SEO non listés ici (Squirrly, SiteSEO, WP Meta SEO,
            // SEO Ultimate, Premium SEO Pack) : le titre est couvert par
            // le filtre générique `document_title_parts` branché dans
            // `Tricot_Translate::__construct()`. Les autres méta (desc,
            // OG) sont laissées à leur sortie originale — si un client a
            // besoin d'une intégration dédiée pour l'un d'eux, l'ajouter
            // dans `includes/tierce/` en suivant le même patron.

            if (in_array('wp-seopress/seopress.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/seopress.php");
                $this->seopress = new Tricot_SEOPress($this->tricot);
            }

            if (defined('WPSEO_VERSION') || in_array('wordpress-seo/wp-seo.php', $active_plugins) || in_array('wordpress-seo-premium/wp-seo-premium.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/yoast.php");
                $this->yoast = new Tricot_Yoast($this->tricot);
            }

            if (defined('RANK_MATH_VERSION') || in_array('seo-by-rank-math/rank-math.php', $active_plugins) || in_array('seo-by-rank-math-pro/rank-math-pro.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/rankmath.php");
                $this->rankmath = new Tricot_RankMath($this->tricot);
            }

            if (defined('AIOSEO_VERSION') || in_array('all-in-one-seo-pack/all_in_one_seo_pack.php', $active_plugins) || in_array('all-in-one-seo-pack-pro/all_in_one_seo_pack.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/aioseo.php");
                $this->aioseo = new Tricot_AIOSEO($this->tricot);
            }

            if (defined('THE_SEO_FRAMEWORK_VERSION') || in_array('autodescription/autodescription.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/seo-framework.php");
                $this->seo_framework = new Tricot_SEO_Framework($this->tricot);
            }

            if (defined('SLIM_SEO_VERSION') || in_array('slim-seo/slim-seo.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/slim-seo.php");
                $this->slim_seo = new Tricot_SlimSEO($this->tricot);
            }

            if (defined('SMARTCRAWL_VERSION') || in_array('smartcrawl-seo/wpmu-dev-seo.php', $active_plugins) || in_array('wpmu-dev-seo/wpmu-dev-seo.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/smartcrawl.php");
                $this->smartcrawl = new Tricot_SmartCrawl($this->tricot);
            }

            // --- Plugins de formulaires : les hooks natifs des plugins
            // sont beaucoup plus fiables que le scan DOM pour capter les
            // chaînes dynamiques (labels de champs, placeholders, messages
            // de validation AJAX, confirmations post-submit). Les plugins
            // non listés ici (Happyforms, SureForms, Quill Forms — SPA,
            // UserFeedback — widget JS) retombent sur le scan DOM
            // générique de Tricot pour le markup initial. Les parties
            // AJAX/SPA de ces derniers ne sont pas traduites — voir
            // tableau de compatibilité dans le changelog 3.13.0.

            if (class_exists('GFForms') || in_array('gravityforms/gravityforms.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/gravityforms.php");
                $this->gravityforms = new Tricot_GravityForms($this->tricot);
            }

            if (class_exists('WPForms') || defined('WPFORMS_VERSION') || in_array('wpforms-lite/wpforms.php', $active_plugins) || in_array('wpforms/wpforms.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/wpforms.php");
                $this->wpforms = new Tricot_WPForms($this->tricot);
            }

            if (class_exists('FrmHooksController') || defined('FRM_PLUGIN_NAME') || in_array('formidable/formidable.php', $active_plugins) || in_array('formidable-pro/formidable-pro.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/formidable.php");
                $this->formidable = new Tricot_Formidable($this->tricot);
            }

            if (defined('FLUENTFORM') || in_array('fluentform/fluentform.php', $active_plugins) || in_array('fluentformpro/fluentformpro.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/fluentforms.php");
                $this->fluentforms = new Tricot_FluentForms($this->tricot);
            }

            // --- Page builders ---
            // Elementor : gère son propre cache CSS/HTML + widgets AJAX.
            // L'intégration purge le cache de page et traduit les widgets
            // rendus via les hooks `elementor/*`.

            if (defined('ELEMENTOR_VERSION') || in_array('elementor/elementor.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/elementor.php");
                $this->elementor = new Tricot_Elementor($this->tricot);
            }

            // Divi Builder (Elegant Themes) — cache statique + skip
            // du Visual Builder + modules Contact Form / Blog.
            // Détection : les thèmes Divi/Extra exposent la constante
            // ET_BUILDER_PLUGIN_VERSION (plugin) ou ET_CORE_VERSION
            // (intégré au thème Divi/Extra).

            if (defined('ET_BUILDER_PLUGIN_VERSION') || defined('ET_CORE_VERSION') || class_exists('ET_Builder_Plugin')) {
                require_once(TRICOT_PATH . "includes/tierce/divi.php");
                $this->divi = new Tricot_Divi($this->tricot);
            }

            // --- Événements / calendrier ---

            if (class_exists('Tribe__Events__Main') || defined('TRIBE_EVENTS_FILE')) {
                require_once(TRICOT_PATH . "includes/tierce/events-calendar.php");
                $this->events_calendar = new Tricot_Events_Calendar($this->tricot);
            }

            // --- RGPD / consentement cookies ---

            if (defined('cmplz_plugin') || class_exists('cmplz_admin') || class_exists('cmplz_free') || in_array('complianz-gdpr/complianz-gpdr.php', $active_plugins) || in_array('complianz-gdpr-premium/complianz-gpdr-premium.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/complianz.php");
                $this->complianz = new Tricot_Complianz($this->tricot);
            }

            // --- Infrastructure : cache plugins ---
            // Chargé INCONDITIONNELLEMENT (les fonctions/classes de purge
            // sont testées dynamiquement dans la classe, donc safe même
            // si aucun plugin de cache n'est installé — dans ce cas
            // chaque branche est un no-op).

            require_once(TRICOT_PATH . "includes/tierce/cache.php");
            $this->cache = new Tricot_Cache($this->tricot);

            // --- WooCommerce + ACF ---

            if (in_array('woocommerce/woocommerce.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/woocommerce.php");
                $this->woocommerce = new Tricot_WooCommerce($this->tricot);
            }

            if (class_exists('ACF') || function_exists('acf_get_field_groups')) {
                require_once(TRICOT_PATH . "includes/tierce/acf.php");
                $this->acf = new Tricot_ACF($this->tricot);
            }
            /*
            if ($this->tricot->license->can("complianz") && in_array('complianz/complianz.php', $active_plugins)) {
                require_once(TRICOT_PATH . "includes/tierce/complianz.php");
                $this->complianz = new Tricot_Complianz($this->tricot);
            }
            */
        }
    }
}
