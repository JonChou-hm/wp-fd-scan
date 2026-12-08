<?php

/**
 * Catégories et marques de la boutique, transmises pour le ciblage du sondage.
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * L'EXTENSION POUSSE, LA PLATEFORME REMPLACE. RIEN N'ÉCOUTE ICI.
 *
 * Même règle que HENRIGR_Catalogue : la plateforme ne nous joint jamais. C'est la
 * boutique qui envoie, signée par sa clé d'API, l'arbre complet de ses
 * catégories et la liste de ses marques. Chaque envoi REMPLACE le précédent
 * côté plateforme : il n'y a ni ajout, ni retrait au détail, donc rien qui
 * puisse dériver.
 *
 * LES PRODUITS NE SONT PAS SYNCHRONISÉS — décision du 5 octobre 2026. Le
 * marchand saisit lui-même les identifiants produit qu'il veut cibler ; les
 * commandes portent, elles, toutes les catégories de chaque article
 * (`category_ids`, voir HENRIGR_Payload::items()).
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * ON N'ENVOIE QUE CE QUI A CHANGÉ — EMPREINTE DU DERNIER ENVOI RÉUSSI.
 *
 * L'empreinte est le sha1 de la charge canonique (listes triées par
 * identifiant). Elle n'est enregistrée qu'après une réponse 2xx : un refus
 * « survey_not_open » (403), une coupure ou une erreur serveur laissent
 * l'ancienne en place, et l'envoi suivant retentera. Effacée au désappairage
 * et à l'ouverture du sondage : un nouveau compte, ou une plateforme qui
 * n'avait rien gardé, reçoit tout.
 *
 * QUATRE DÉCLENCHEURS, TOUS HORS DU PARCOURS D'ACHAT :
 *  - création, modification, suppression d'une catégorie ou d'une marque
 *    (envoi différé de trente secondes : une saisie en rafale n'en fait
 *    qu'un) ;
 *  - activation et mise à jour de l'extension ;
 *  - ouverture du sondage par la plateforme (HENRIGR_Survey::remember()) ;
 *  - un contrôle quotidien par WP-Cron, filet de sécurité pour les imports
 *    en masse qui écrivent en base sans passer par les crochets des termes.
 *
 * JAMAIS AU MOMENT DE LA COMMANDE : lire toute la taxonomie et calculer une
 * empreinte n'a rien à faire dans le tunnel de paiement.
 * ═══════════════════════════════════════════════════════════════════════════
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Taxonomy
{
    public const ENDPOINT = '/api/v1/cms/taxonomy';

    /** Envoi différé, déclenché par une modification de terme. */
    public const PUSH_HOOK = 'henrigr_taxonomy_push';

    /** Contrôle quotidien de l'empreinte. */
    public const DAILY_HOOK = 'henrigr_taxonomy_daily';

    /** Délai avant l'envoi différé : regroupe les modifications en rafale. */
    public const DEBOUNCE = 30;

    /** Plafond par liste, identique côté plateforme. */
    public const MAX_TERMS = 20000;

    /**
     * Délai d'attente de l'envoi. Plus large que celui des autres appels :
     * vingt mille termes font une charge de plusieurs centaines de kilo-octets,
     * et l'envoi part toujours de WP-Cron, jamais d'une page vue par un client.
     */
    public const TIMEOUT = 30;

    public static function register()
    {
        add_action(self::PUSH_HOOK, [__CLASS__, 'push'], 10, 0);
        add_action(self::DAILY_HOOK, [__CLASS__, 'push'], 10, 0);

        foreach (['created', 'edited', 'delete'] as $geste) {
            add_action($geste.'_product_cat', [__CLASS__, 'schedule'], 10, 0);
        }

        // Les taxonomies ne sont déclarées qu'à `init` — WooCommerce y
        // enregistre `product_brand`, les attributs globaux (`pa_brand`) en
        // font autant. Au moment où ce fichier est branché (`plugins_loaded`),
        // taxonomy_exists() répondrait toujours non : on attend donc qu'elles
        // le soient toutes.
        add_action('init', [__CLASS__, 'register_brand_hooks'], 99);
    }

    /**
     * Crochets des marques, une fois les taxonomies déclarées.
     *
     * TOUTES LES TAXONOMIES CANDIDATES QUI EXISTENT, pas seulement celle qui
     * part : un terme ajouté dans l'autre peut changer celle qui est retenue
     * (voir brand_taxonomy()). Au pire, un envoi différé de plus — que
     * l'empreinte rend inoffensif.
     */
    public static function register_brand_hooks()
    {
        foreach (HENRIGR_Payload::brand_taxonomies() as $taxonomy) {
            foreach (['created', 'edited', 'delete'] as $geste) {
                add_action($geste.'_'.$taxonomy, [__CLASS__, 'schedule'], 10, 0);
            }
        }
    }

    /**
     * Programme un envoi dans trente secondes, sauf s'il l'est déjà.
     *
     * Rien si le sondage n'est pas ouvert : pas de tâche inutile sur les
     * boutiques qui n'en ont pas. Son ouverture programmera l'envoi elle-même.
     */
    public static function schedule()
    {
        try {
            if (!HENRIGR_Settings::survey_enabled() || wp_next_scheduled(self::PUSH_HOOK)) {
                return;
            }

            wp_schedule_single_event(time() + self::DEBOUNCE, self::PUSH_HOOK);
        } catch (Throwable $e) {
            // Une catégorie s'enregistre depuis l'admin : rien ici ne doit
            // empêcher le geste du marchand.
        }
    }

    /** Planifie le contrôle quotidien s'il ne l'est pas déjà. */
    public static function schedule_daily()
    {
        if (!wp_next_scheduled(self::DAILY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK);
        }
    }

    /** Retire les deux évènements. Appelé à la désactivation. */
    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::DAILY_HOOK);
        wp_clear_scheduled_hook(self::PUSH_HOOK);
    }

    /** Oublie l'empreinte : le prochain envoi partira quoi qu'il arrive. */
    public static function forget()
    {
        update_option(HENRIGR_Settings::TAXONOMY_FINGERPRINT, '', false);
    }

    /**
     * Envoie catégories et marques si elles ont changé depuis le dernier envoi
     * réussi.
     *
     * @return bool vrai si la plateforme a accepté un envoi
     */
    public static function push()
    {
        try {
            if (!HENRIGR_Settings::is_paired() || !HENRIGR_Settings::survey_enabled()) {
                return false;
            }

            $charge = self::payload();

            // Lecture impossible (taxonomie absente, WooCommerce désactivé) :
            // on n'envoie RIEN. Une liste vide serait prise pour un
            // remplacement, et effacerait les catégories côté plateforme.
            if (null === $charge) {
                return false;
            }

            $empreinte = self::fingerprint($charge);

            if ($empreinte === (string) get_option(HENRIGR_Settings::TAXONOMY_FINGERPRINT, '')) {
                return false;
            }

            $reponse = HENRIGR_Api_Client::from_settings()->send('POST', self::ENDPOINT, $charge, self::TIMEOUT);

            if (!$reponse->is_success()) {
                // 403 « survey_not_open » compris : l'empreinte n'est pas
                // enregistrée, le prochain déclencheur retentera.
                return false;
            }

            update_option(HENRIGR_Settings::TAXONOMY_FINGERPRINT, $empreinte, false);

            return true;
        } catch (Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('henri-guide-reviews: catégories et marques non transmises — '.$e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- trace de dépannage, seulement avec WP_DEBUG
            }

            return false;
        }
    }

    /**
     * Charge canonique : listes triées par identifiant, noms décodés.
     *
     * @return array<string, array<int, array<string, string|null>>>|null null si une taxonomie est illisible
     */
    public static function payload()
    {
        $categories = self::terms('product_cat');

        if (null === $categories) {
            return null;
        }

        $marques = [];
        $taxonomie = self::brand_taxonomy();

        if (null !== $taxonomie) {
            $marques = self::terms($taxonomie);

            if (null === $marques) {
                return null;
            }
        }

        $sortie = ['categories' => [], 'brands' => []];

        foreach ($categories as $terme) {
            $parent = (int) $terme->parent;

            $sortie['categories'][] = [
                'id' => (string) $terme->term_id,
                'name' => self::name($terme->name),
                'parent_id' => $parent > 0 ? (string) $parent : null,
            ];
        }

        foreach ($marques as $terme) {
            $sortie['brands'][] = [
                'id' => (string) $terme->term_id,
                'name' => self::name($terme->name),
            ];
        }

        return $sortie;
    }

    /**
     * Taxonomie des marques : la même recherche que pour les commandes.
     *
     * HENRIGR_Payload essaie, produit par produit, les taxonomies candidates dans
     * l'ordre et retient la première qui porte un terme. À l'échelle de la
     * boutique : la première candidate qui a au moins une marque, sinon la
     * première qui existe. WooCommerce déclare `product_brand` sur toute
     * boutique récente, même vide : une boutique dont les marques vivent en
     * `pa_brand` ne doit pas envoyer une liste vide pour autant.
     *
     * @return string|null
     */
    public static function brand_taxonomy()
    {
        $existantes = HENRIGR_Payload::brand_taxonomies();

        foreach ($existantes as $taxonomy) {
            $nombre = wp_count_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);

            if (is_numeric($nombre) && (int) $nombre > 0) {
                return $taxonomy;
            }
        }

        return $existantes[0] ?? null;
    }

    /**
     * @param array<string, mixed> $charge
     *
     * @return string
     */
    private static function fingerprint(array $charge)
    {
        return sha1((string) wp_json_encode($charge, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Tous les termes d'une taxonomie, vides compris, triés par identifiant.
     *
     * @param string $taxonomy
     *
     * @return WP_Term[]|null null si la lecture échoue
     */
    private static function terms($taxonomy)
    {
        $termes = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'orderby' => 'term_id',
            'order' => 'ASC',
            'number' => self::MAX_TERMS,
            'update_term_meta_cache' => false,
        ]);

        if (!is_array($termes)) {
            return null;
        }

        $termes = array_values(array_filter($termes, static function ($terme) {
            return $terme instanceof WP_Term;
        }));

        // Le tri SQL suffit d'ordinaire ; on le refait ici pour que
        // l'empreinte ne dépende d'aucun filtre tiers posé sur get_terms.
        usort($termes, static function ($a, $b) {
            return (int) $a->term_id <=> (int) $b->term_id;
        });

        return $termes;
    }

    /**
     * WordPress range « Fils &amp; Laines » : la plateforme veut le texte.
     *
     * @param string $nom
     *
     * @return string
     */
    private static function name($nom)
    {
        return mb_substr(trim(html_entity_decode((string) $nom, ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 255);
    }
}
