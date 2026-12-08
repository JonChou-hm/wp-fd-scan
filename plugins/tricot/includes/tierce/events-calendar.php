<?php

if (!defined('ABSPATH'))
    exit;

if (!class_exists('Tricot_Events_Calendar')) {
    /**
     * The Events Calendar (Modern Tribe) integration.
     *
     * The Events Calendar stocke ses événements comme un CPT standard
     * (`tribe_events`), donc les titres et descriptions sont déjà gérés
     * par le flow CPT normal de Tricot. Ce qui manque :
     *
     *   1. **Venues** (CPT `tribe_venue`) et **Organizers** (CPT
     *      `tribe_organizer`) — noms, adresses, descriptions
     *      affichés sur les pages événement et liste.
     *
     *   2. **Meta strings de l'event** : coût (`_EventCost`), site
     *      web (`_EventURL`), localisation personnalisée — affichés
     *      via fonctions `tribe_get_*` qui bypass le scan DOM pour
     *      les valeurs utilisées hors markup (ex. attributs data-).
     *
     *   3. **Labels UI** de la vue calendrier : « Today », « Upcoming »,
     *      « All-day », « This week », navigation mois/semaine.
     *      Passent par `tribe_get_event_label_*` et `tribe_*_label`.
     *
     *   4. **AJAX calendar navigation** : la vue mois / semaine /
     *      liste est rechargée en AJAX au changement de mois. Le
     *      contenu retourné doit être traduit → hook
     *      `tribe_events_ajax_response` ou `tribe_rewrite_rules_base`.
     *
     *   5. **Recurring events** (Events Calendar Pro) — texte de
     *      récurrence (« every Monday », etc.) traduit via
     *      `tribe_events_pro_recurrence_*`.
     *
     * @since 3.16.0
     */
    class Tricot_Events_Calendar
    {
        /** @var Tricot father class */
        private $tricot;

        public function __construct(&$tricot)
        {
            $this->tricot = &$tricot;

            // Venues
            add_filter('tribe_get_venue',         array($this, 'translate_venue_name'),    20, 2);
            add_filter('tribe_get_address',       array($this, 'translate_venue_meta'),    20, 2);
            add_filter('tribe_get_city',          array($this, 'translate_venue_meta'),    20, 2);
            add_filter('tribe_get_region',        array($this, 'translate_venue_meta'),    20, 2);
            add_filter('tribe_get_country',       array($this, 'translate_venue_meta'),    20, 2);
            add_filter('tribe_get_venue_details', array($this, 'translate_venue_details'), 20, 2);

            // Organizers
            add_filter('tribe_get_organizer',       array($this, 'translate_organizer_name'), 20, 2);
            add_filter('tribe_get_organizer_label', array($this, 'translate_string'),         20, 1);

            // Event meta strings
            add_filter('tribe_get_cost',         array($this, 'translate_cost'),     20, 2);
            add_filter('tribe_events_event_url', array($this, 'passthrough'),        10, 1); // URL, pas traduit
            add_filter('tribe_get_event_label_singular', array($this, 'translate_string'), 20, 1);
            add_filter('tribe_get_event_label_plural',   array($this, 'translate_string'), 20, 1);

            // Calendar UI labels
            add_filter('tribe_events_today_label',         array($this, 'translate_string'), 20, 1);
            add_filter('tribe_events_promo_banner_message', array($this, 'translate_string'), 20, 1);
            add_filter('tribe_get_events_title',           array($this, 'translate_string'), 20, 1);

            // Shortcode output — renvoyé souvent via AJAX aussi
            add_filter('tribe_events_views_v2_view_html',  array($this, 'translate_view_html'), 20, 2);
        }

        public function passthrough($v) { return $v; }

        public function translate_venue_name($name, $venue_id = null)
        {
            if (!$this->should_translate() || !is_string($name) || $name === '') return $name;
            $source_id = $this->build_source_id('tribe_venue', (int) $venue_id, 'name');
            return $this->t($name, $source_id);
        }

        public function translate_venue_meta($value, $venue_id = null)
        {
            if (!$this->should_translate() || !is_string($value) || $value === '') return $value;

            // Récupère le nom du filtre appelé pour distinguer address/city/region/country
            $current_filter = current_filter();
            $field = str_replace('tribe_get_', '', $current_filter);

            $source_id = $this->build_source_id('tribe_venue', (int) $venue_id, $field);
            return $this->t($value, $source_id);
        }

        public function translate_venue_details($details, $venue_id = null)
        {
            if (!is_array($details) || !$this->should_translate()) return $details;

            foreach (array('venue', 'address', 'city', 'region', 'country') as $key) {
                if (!empty($details[$key]) && is_string($details[$key])) {
                    $source_id = $this->build_source_id('tribe_venue', (int) $venue_id, $key);
                    $details[$key] = $this->t($details[$key], $source_id);
                }
            }
            return $details;
        }

        public function translate_organizer_name($name, $organizer_id = null)
        {
            if (!$this->should_translate() || !is_string($name) || $name === '') return $name;
            $source_id = $this->build_source_id('tribe_organizer', (int) $organizer_id, 'name');
            return $this->t($name, $source_id);
        }

        public function translate_cost($cost, $event_id = null)
        {
            if (!$this->should_translate() || !is_string($cost) || $cost === '') return $cost;
            // Le coût contient souvent du texte libre (« Free », « $10+ »,
            // « À partir de 25 $ ») — traduction simple avec event comme contexte
            $source_id = $this->build_source_id('tribe_events', (int) $event_id, 'cost');
            return $this->t($cost, $source_id);
        }

        public function translate_string($value)
        {
            if (!$this->should_translate() || !is_string($value) || $value === '') return $value;
            $source_id = $this->tricot->urls->source_id ?? null;
            if (!$source_id) return $value;
            return $this->t($value, $source_id);
        }

        public function translate_view_html($html, $view)
        {
            // Sur un rendu de page classique, le HTML de la vue fait partie de
            // la page complète et passe par le buffer DOM principal de Tricot :
            // on ne fait rien ici pour éviter un double-scan (qui ré-enverrait
            // du texte déjà traduit à l'API comme s'il était source).
            //
            // MAIS quand la vue est rechargée en AJAX (navigation calendrier,
            // filtres, pagination — admin-ajax.php, contexte is_admin()), le
            // buffer principal ne tourne pas et le fragment n'était jamais
            // traduit. On le traduit alors via le traducteur de fragment dédié.
            // NB : on ne teste pas should_translate() ici — en AJAX la langue
            // courante n'est pas encore résolue. translate_html_fragment() la
            // résout depuis le cookie puis applique son propre gate
            // can_translate() ; si la traduction n'est pas possible, il renvoie
            // le HTML inchangé.
            if (!is_string($html) || $html === '' || !wp_doing_ajax()) {
                return $html;
            }

            if (!isset($this->tricot->dom) || !method_exists($this->tricot->dom, 'translate_html_fragment')) {
                return $html;
            }

            return $this->tricot->dom->translate_html_fragment($html);
        }

        /* ---- helpers ---- */

        private function build_source_id($post_type, $item_id, $field_name)
        {
            if (!$item_id) return null;
            return $this->tricot->urls->get_source_id(
                $item_id, 'post', $post_type . ':' . $field_name,
                $this->tricot->current_language
            );
        }

        private function t($text, $source_id)
        {
            if (!$source_id) return $text;
            $translation = $this->tricot->translate->string_translate(
                $text, 'events-calendar', true, $source_id
            );
            return $translation['translated'] ?? $text;
        }

        private function should_translate()
        {
            if (!$this->tricot->can_translate()) return false;
            if ($this->tricot->current_language === $this->tricot->default_language) return false;
            return true;
        }
    }
}
