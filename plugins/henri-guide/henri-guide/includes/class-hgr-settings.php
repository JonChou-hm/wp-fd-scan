<?php

/**
 * Accès à la configuration du plugin.
 *
 * TOUT EST PAR SITE, SANS EXCEPTION — à une seule dérogation près,
 * l'identifiant d'installation, qui est global par construction (voir
 * install_uid()). Sur un WordPress multisite, chaque site a sa propre table
 * d'options : deux boutiques d'un même réseau peuvent donc être raccordées à
 * deux comptes différents, ou l'une raccordée et l'autre non, sans que rien ne
 * fuie de l'une à l'autre. C'est l'équivalent exact du « tout par boutique »
 * du module PrestaShop.
 *
 * `get_option()` renvoie false pour une clé absente : comme dans PrestaShop,
 * on ne distingue pas « absent » de « vide », et le défaut s'applique aux deux
 * cas — comportement voulu partout ici.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Settings
{
    /**
     * URL de l'API.
     *
     * SEUL ENDROIT OÙ LE DOMAINE EST ÉCRIT. Surchargeable depuis l'écran de
     * réglages, ce qui sert autant à la recette (pointer un environnement de
     * test) qu'à un éventuel changement de domaine sans réinstaller le plugin
     * chez les marchands.
     */
    public const DEFAULT_API_URL = 'https://henri.guide';

    public const API_URL = 'henrigr_api_url';
    public const API_KEY = 'henrigr_api_key';
    public const API_SECRET = 'henrigr_api_secret';
    public const MERCHANT_SLUG = 'henrigr_merchant_slug';

    /**
     * UUID du compte raccordé : son identité STABLE, quand le slug peut
     * changer. Chaque commande mise en file en porte une copie (AUD-090).
     */
    public const MERCHANT_UUID = 'henrigr_merchant_uuid';

    /** Dernière tentative d'apprendre l'UUID du compte (horodatage), voir HENRIGR_Queue. */
    public const UUID_CHECK = 'henrigr_uuid_check';

    /** Dernier fuseau du site transmis à la plateforme : il ne repart que s'il change. */
    public const TIMEZONE_SENT = 'henrigr_timezone_sent';

    /** Jetons de la demande de raccordement en cours. Effacés dès qu'elle aboutit. */
    public const PAIRING_CODE = 'henrigr_pairing_code';
    public const PAIRING_TOKEN = 'henrigr_pairing_token';

    /**
     * États de commande qui déclenchent la sollicitation.
     *
     * Stockés comme un tableau de slugs WooCommerce SANS le préfixe « wc- »
     * (« completed », « processing »…), parce que c'est sous cette forme que le
     * hook woocommerce_order_status_changed transmet les états. Convertir à
     * chaque comparaison serait une source d'écarts silencieux.
     */
    public const TRIGGER_STATES = 'henrigr_trigger_states';

    /**
     * RETIRÉ LE 21 AOÛT 2026, conservé pour la désinstallation.
     *
     * Le délai avant sollicitation se règle dans l'espace marchand, et là
     * seulement. La clé reste déclarée pour que la désinstallation sache
     * effacer la valeur laissée par les versions précédentes : la supprimer
     * d'ici la rendrait orpheline, invisible et éternelle.
     */
    public const DELAY_DAYS = 'henrigr_delay_days';
    /** Plus lu depuis 1.0.25 (le catalogue part toujours) ; gardé pour être effacé à la désinstallation. */
    public const SEND_PRODUCTS = 'henrigr_send_products';

    /**
     * Nombre d'avis en dessous duquel un bloc ne s'affiche pas.
     *
     * NE JAMAIS ÉCRIRE « AUCUN AVIS POUR CE PRODUIT ». C'est ce que font la
     * plupart des extensions concurrentes, et c'est un contresens : le visiteur
     * en conclut que personne n'a commandé l'article. Mieux vaut ne rien
     * montrer.
     *
     * Le réglage va plus loin qu'un simple oui/non. À 3, une fiche qui ne
     * compte que deux avis n'affiche rien plutôt qu'une note de 5 sur 5 fondée
     * sur presque rien — laquelle se retourne contre le marchand dès le
     * troisième avis moyen.
     */
    public const MIN_REVIEWS = 'henrigr_min_reviews';

    public const SHOW_HOME = 'henrigr_show_home';
    public const SHOW_PRODUCT = 'henrigr_show_product';
    public const SHOW_STARS = 'henrigr_show_stars';

    /**
     * APPARENCE DU BANDEAU DE PAGE D'ACCUEIL.
     *
     * Le bandeau vit dans un shadow DOM : les règles du thème ne le traversent
     * pas — ce qui garantit qu'un thème mal écrit ne peut pas le casser, mais
     * l'empêche aussi d'en hériter les couleurs. Sans ces réglages, un bandeau
     * clair atterrit au milieu d'une page sombre sans recours.
     *
     * Vide = rien n'est posé, et le widget garde ses tons de repli. Recopier
     * ici une couleur par défaut figerait la boutique sur la palette du jour de
     * l'installation. Mêmes clés et mêmes règles que dans le module PrestaShop.
     */
    public const HOME_TITLE = 'henrigr_home_title';
    public const HOME_THEME = 'henrigr_home_theme';
    public const HOME_BG = 'henrigr_home_bg';
    public const HOME_BORDER = 'henrigr_home_border';
    public const HOME_CARD_BG = 'henrigr_home_card_bg';
    public const HOME_CARD_BORDER = 'henrigr_home_card_border';
    public const HOME_WIDTH = 'henrigr_home_width';
    public const HOME_CLICKABLE = 'henrigr_home_clickable';
    public const HOME_COUNT = 'henrigr_home_count';

    /** Valeurs acceptées pour HOME_THEME. La première est le défaut. */

    /**
     * Ancien réglage local de l'aspect de l'encart de confirmation. Il se règle
     * dans l'espace marchand depuis le 24/10/2026 (clé d'affichage
     * `encart_theme`, voir confirmation_theme()) ; la constante ne sert plus
     * qu'à effacer la valeur laissée en base à la suppression du plugin.
     */
    public const CONFIRMATION_THEME = 'henrigr_confirmation_theme';

    /**
     * Masquer le système d'avis natif de WooCommerce.
     *
     * ACTIF PAR DÉFAUT, ET POUR CAUSE : deux systèmes d'avis côte à côte se
     * contredisent. L'onglet natif afficherait « aucun avis » pendant que le
     * nôtre en montre cinquante, et un client déposerait son avis au mauvais
     * endroit — non modéré, non conforme, invisible sur la page publique du
     * marchand. L'effet ne s'applique que lorsque la boutique est raccordée :
     * tant qu'elle ne l'est pas, on ne retire rien à personne.
     */
    public const HIDE_NATIVE = 'henrigr_hide_native_reviews';

    /**
     * Pastille flottante et badge de pied, avec leur lien vers la fiche
     * publique (1.0.52, édition wordpress.org) : affichés seulement si le
     * marchand les allume ici. Règle 10 de wordpress.org : « All "Powered
     * By" or credit displays and links … must be optional and default to
     * not show ». L'édition site les affiche selon le réglage du compte.
     */
    public const SHOW_BADGES = 'henrigr_show_badges';

    /**
     * Adresses renvoyées par la plateforme, mises en cache localement.
     *
     * LE PLUGIN NE COMPOSE PAS SES URL. Il ne connaît que l'adresse de l'API ;
     * celle du script du widget et celle de la page publique du marchand lui
     * sont données par /cms/me. Sans cela, passer la plateforme en
     * sous-domaines — l'API sur api., la vitrine sur www. — casserait les
     * liens de tous les plugins déjà installés.
     *
     * Mises en cache parce qu'elles servent sur chaque page de la boutique :
     * les redemander à chaque affichage ajouterait un appel réseau au chemin
     * critique, ce que ce plugin s'interdit.
     */
    /**
     * Copie locale des réglages d'affichage du compte.
     *
     * Tableau, tel que l'API l'a renvoyé. Rafraîchi à chaque ouverture de
     * l'écran de réglages ; lu à chaque page vue, sans appel réseau.
     *
     * VIDE, ON AFFICHE : une boutique fraîchement raccordée dont l'écran n'a
     * pas encore été ouvert doit montrer ses avis, pas rien.
     */
    public const DISPLAY_CACHE = 'henrigr_display';

    /**
     * Sondage d'attribution post-achat : « 1 » quand la plateforme l'a ouvert
     * pour ce compte.
     *
     * RECOPIÉ DE /cms/me (`survey.enabled`), JAMAIS RÉGLÉ ICI. Le service est
     * réservé aux comptes payants et c'est la plateforme qui l'ouvre : le
     * marchand n'a rien à cocher, et une boutique qui repasse en gratuit
     * l'éteint à la lecture suivante. Tant qu'il vaut autre chose que « 1 »,
     * le plugin ne transmet rien au sondage et ne pose rien sur la page de
     * confirmation.
     */
    public const SURVEY_ENABLED = 'henrigr_survey_enabled';

    public const WIDGET_URL = 'henrigr_widget_url';
    public const PROFILE_URL = 'henrigr_profile_url';

    /** Horodatage Unix de la dernière purge opportuniste de la file. */
    public const LAST_FLUSH = 'henrigr_last_flush';

    /** Horodatage Unix de la dernière synchronisation des produits notés. */
    public const LAST_RATED_SYNC = 'henrigr_last_rated_sync';

    /** Horodatage de la dernière relecture des réglages d'affichage, voir HENRIGR_Affichage. */
    public const LAST_DISPLAY_SYNC = 'henrigr_last_display_sync';

    /**
     * ═══════════════════════════════════════════════════════════════════════
     * ÉTAT D'AFFICHAGE GARDÉ PAR LE PLUGIN (1.0.45), voir HENRIGR_Affichage.
     *
     * Le design (réglages, couleur, adresse du script) est gardé sans limite
     * et ne change que si la plateforme annonce une autre version ; la note de
     * la boutique et les notes produit sont relues à chaque signal (avis en
     * plus ou en moins) et au contrôle quotidien,
     * changements seulement. Le tout est écrit dans la page : les visiteurs
     * n'appellent plus la plateforme.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public const DESIGN = 'henrigr_design';
    public const DESIGN_VERSION = 'henrigr_design_version';
    public const SHOP_SCORE = 'henrigr_shop_score';

    /** Dernière révision des notes produit reçue, et si la première recopie est finie. */
    public const NOTES_CURSOR = 'henrigr_notes_cursor';
    public const NOTES_READY = 'henrigr_notes_ready';

    /** La formule du compte affiche-t-elle les notes produit ? « 1 » ou « 0 ». */
    public const NOTES_SHOWN = 'henrigr_notes_shown';

    /** Dernière comparaison de l'empreinte des produits notés avec celle de la plateforme. */
    public const LAST_NOTES_CHECK = 'henrigr_notes_check';

    /** Recopie complète des produits notés demandée (empreinte différente, table reconstruite). */
    public const RATED_RESYNC = 'henrigr_rated_resync';

    /**
     * Dernière réponse réussie de /cms/affichage (horodatage) ; « -1 » : compte
     * qui n'affiche plus rien (410).
     *
     * DISPLAY_FAIL : début de la série d'échecs en cours. Au-delà de
     * DUREE_SANS_REPONSE d'échecs d'affilée, plus aucun widget n'est écrit
     * (décision du client, 02/11/2026). Compté sur les ÉCHECS et non depuis
     * la dernière réponse : le plugin n'appelle plus qu'une fois par jour hors
     * signal, et une boutique sans visite pendant trois jours ne doit pas
     * effacer ses widgets devant le visiteur qui revient.
     */
    public const LAST_DISPLAY_OK = 'henrigr_last_display_ok';
    public const DISPLAY_FAIL = 'henrigr_display_fail_since';
    public const DUREE_SANS_REPONSE = 259200;

    /** Dernière erreur du plugin et date du dernier état envoyé à Henri Guide (1.0.58, HENRIGR_Diagnostic). */
    public const DIAGNOSTIC = 'henrigr_diagnostic';
    public const DIAGNOSTIC_ENVOI = 'henrigr_diagnostic_envoi';

    /**
     * Statut déclencheur réglé dans l'espace marchand (1.0.59, voir
     * HENRIGR_Statuts). TRIGGERS_MANAGED : '1' dès que la plateforme a pris la
     * main. PLATFORM_TRIGGERS : sa liste, qui ne sert plus ici qu'à choisir
     * les commandes de l'import des commandes passées.
     */
    public const TRIGGERS_MANAGED = 'henrigr_triggers_managed';
    public const PLATFORM_TRIGGERS = 'henrigr_platform_triggers';
    public const STATUTS_HASH = 'henrigr_statuts_hash';
    public const LAST_STATUTS_CHECK = 'henrigr_last_statuts_check';
    public const LAST_STATUTS_SYNC = 'henrigr_last_statuts_sync';

    /** Signal reçu moins de cinq minutes après le dernier appel : appel à faire à la page suivante. */
    public const SIGNAL_PENDING = 'henrigr_signal_pending';

    /** Horodatage du dernier signal « design » suivi : un signal rejoué ne fait pas appeler deux fois (1.0.46). */
    public const SIGNAL_DESIGN_TS = 'henrigr_signal_design_ts';

    /** Empreinte de contenu de la boutique reçue (`contenus.boutique`, 1.0.48) : tout ce qui montre la boutique entière en dépend. */
    public const CONTENUS_BOUTIQUE = 'henrigr_contenus_boutique';

    /** Empreinte de conformité reçue (`contenus.empreinte`), comparée chaque nuit à celle de la table. */
    public const CONTENUS_EMPREINTE = 'henrigr_contenus_empreinte';

    /** Version du plugin au dernier appel /cms/affichage réussi : une mise à jour fait rappeler aussitôt (1.0.49). */
    public const DISPLAY_VERSION = 'henrigr_display_version';

    /** La table des produits notés a sa colonne `contenu` (HENRIGR_Rated_Products::install). */
    public const PRODUCT_CONTENU = 'henrigr_product_contenu';

    /** Dernière purge du dossier du relais. */
    public const LAST_RELAIS_PURGE = 'henrigr_relais_purge';

    /** Appels du relais vers henri.guide dans la minute en cours : « minute nombre » (1.0.51). */
    public const RELAIS_QUOTA = 'henrigr_relais_quota';

    /**
     * Empreinte (sha1) des catégories et marques du dernier envoi ACCEPTÉ par
     * la plateforme. Voir HENRIGR_Taxonomy : tant qu'elle ne change pas, rien ne
     * part. Effacée au désappairage, pour qu'un nouveau compte reçoive tout.
     */
    public const TAXONOMY_FINGERPRINT = 'henrigr_taxonomy_fingerprint';

    /**
     * Identifiant unique de cette installation de WordPress.
     *
     * GLOBAL, JAMAIS PAR SITE : c'est l'installation qu'il identifie, pas le
     * site. Combiné à l'identifiant de blog, il donne une clé unique au monde
     * pour chaque boutique — ce que `blog_id` seul ne fait pas, puisqu'il vaut
     * « 1 » sur toute installation mono-site.
     *
     * Sans lui, un marchand exploitant deux WordPress sous le même compte
     * verrait ses deux boutiques fusionner côté plateforme, et les avis de
     * l'une s'afficher sur la page de l'autre. Constaté en recette sur le
     * module PrestaShop — la leçon est reprise telle quelle.
     */
    public const INSTALL_UID = 'henrigr_install_uid';

    /** Version du plugin dont le schéma (tables, tâches) a été mis à niveau. Voir henrigr_boot(). */
    public const DB_VERSION = 'henrigr_db_version';

    /** Langues acceptées par l'API. Une valeur hors liste est omise plutôt que rejetée. */
    // Les langues de collecte de la plateforme. Une langue absente d'ici est
    // retirée de la charge utile, et le client est alors sollicité dans la
    // langue du marchand plutôt que dans la sienne.
    public const SUPPORTED_LOCALES = [
        'fr', 'en', 'nl', 'de', 'it', 'es', 'pt',
        'ja', 'ko', 'pl', 'sv', 'da', 'no', 'fi',
    ];

    /**
     * Valeurs posées à l'activation.
     *
     * L'affichage est actif par défaut mais la collecte ne peut rien envoyer
     * sans clé : un plugin fraîchement installé et non raccordé est donc
     * inerte, ce qui est le comportement attendu.
     *
     * @return array<string, mixed>
     */
    public static function defaults()
    {
        return [
            // ═══════════════════════════════════════════════════════════
            // L'EXTENSION POUSSE DES INFORMATIONS, ELLE NE DÉCIDE RIEN.
            //
            // Tout ce qui touche à l'apparence — bloc d'accueil, couleurs,
            // étoiles, seuil d'affichage — se règle dans l'espace marchand et
            // arrive par /cms/me, où il est mémorisé en copie locale. Treize
            // clés étaient encore posées à l'installation alors que plus rien
            // ne les lisait : elles laissaient croire, à la lecture du code,
            // qu'il existait un second endroit où régler l'affichage. Elles
            // restent dans keys() pour que la désinstallation efface ce que
            // les versions précédentes ont laissé.
            //
            // Ne restent que ce qui ne peut pas venir du site : l'adresse de
            // la plateforme, la transmission du catalogue, les statuts de
            // commande propres à CETTE boutique, et deux réglages qui ne
            // concernent que WordPress lui-même.
            // ═══════════════════════════════════════════════════════════
            self::API_URL => self::DEFAULT_API_URL,
            // Masquer les avis natifs de WooCommerce : c'est du comportement
            // WordPress, pas de l'affichage du Guide Henri.
            self::HIDE_NATIVE => '1',
            self::TRIGGER_STATES => [],
        ];
    }

    /**
     * Toutes les clés d'options du plugin, pour uninstall.php.
     *
     * INSTALL_UID N'Y FIGURE PAS, ET C'EST DÉLIBÉRÉ : il doit survivre à une
     * désinstallation-réinstallation, sans quoi la boutique changerait
     * d'identité côté plateforme et perdrait le lien avec ses avis. Même choix
     * que dans le module PrestaShop.
     *
     * @return string[]
     */
    public static function keys()
    {
        return [
            self::API_URL, self::API_KEY, self::API_SECRET, self::MERCHANT_SLUG,
            self::MERCHANT_UUID, self::UUID_CHECK, self::TIMEZONE_SENT,
            self::PAIRING_CODE, self::PAIRING_TOKEN,
            self::WIDGET_URL, self::PROFILE_URL,
            self::TRIGGER_STATES, self::DELAY_DAYS, self::SEND_PRODUCTS, self::MIN_REVIEWS,
            self::SHOW_HOME, self::SHOW_PRODUCT, self::SHOW_STARS, self::HIDE_NATIVE,
            self::CONFIRMATION_THEME, self::DISPLAY_CACHE, self::SURVEY_ENABLED,
            self::HOME_TITLE, self::HOME_THEME, self::HOME_BG, self::HOME_BORDER,
            self::HOME_CARD_BG, self::HOME_CARD_BORDER, self::HOME_WIDTH,
            self::HOME_CLICKABLE, self::HOME_COUNT,
            self::LAST_FLUSH, self::LAST_RATED_SYNC, self::TAXONOMY_FINGERPRINT, self::DB_VERSION,
            self::LAST_DISPLAY_SYNC,
            self::DESIGN, self::DESIGN_VERSION, self::SHOP_SCORE, self::NOTES_CURSOR, self::NOTES_READY,
            self::NOTES_SHOWN, self::LAST_NOTES_CHECK, self::RATED_RESYNC, self::LAST_DISPLAY_OK,
            self::DISPLAY_FAIL, self::SIGNAL_PENDING, self::SIGNAL_DESIGN_TS,
            self::CONTENUS_BOUTIQUE, self::CONTENUS_EMPREINTE, self::LAST_RELAIS_PURGE, self::DISPLAY_VERSION,
            // 1.0.51 : PRODUCT_CONTENU manquait (resté après suppression,
            // relevé au banc wordpress.org) ; RELAIS_QUOTA est nouveau.
            self::PRODUCT_CONTENU, self::RELAIS_QUOTA,
            self::SHOW_BADGES, // 1.0.52
            self::DIAGNOSTIC, self::DIAGNOSTIC_ENVOI, // 1.0.58
            self::TRIGGERS_MANAGED, self::PLATFORM_TRIGGERS, self::STATUTS_HASH, self::LAST_STATUTS_CHECK, self::LAST_STATUTS_SYNC, // 1.0.59
            // INSTALL_UID n'y est pas, à dessein : voir uninstall.php.
        ];
    }

    /**
     * @param string $key
     */
    public static function get($key, $default = '')
    {
        $value = get_option($key, false);

        return (false === $value || null === $value || '' === $value) ? $default : $value;
    }

    /**
     * @param string $key
     */
    public static function set($key, $value)
    {
        // L'autoload est laissé à sa valeur par défaut : ces options sont lues
        // sur chaque page front (slug du marchand, URL du widget), les charger
        // avec le reste des options est exactement ce qu'on veut.
        update_option($key, $value);
    }

    /**
     * Le sondage d'attribution est-il ouvert pour cette boutique ?
     *
     * @return bool
     */
    public static function survey_enabled()
    {
        return self::is_paired() && '1' === (string) self::get(self::SURVEY_ENABLED, '0');
    }

    /**
     * Aspect de l'encart de la page de confirmation : « light », « dark » ou
     * « auto », pour le suffixe de classe du balisage.
     *
     * RÉGLÉ DANS L'ESPACE MARCHAND (« Mes widgets », clé `encart_theme`), pas
     * ici : le plugin ne sait pas sur quel thème il est posé, le marchand le
     * sait, et il le dit une fois pour toutes ses boutiques. Clair par défaut
     * — presque toutes le sont. « auto » suit le navigateur du visiteur, ce
     * qui n'est juste que pour un thème qui bascule lui aussi.
     *
     * FILTRÉ À LA LECTURE : la valeur finit dans une classe CSS.
     *
     * @return string
     */
    public static function confirmation_theme()
    {
        $correspondance = ['clair' => 'light', 'sombre' => 'dark', 'auto' => 'auto'];
        $valeur = (string) self::display('encart_theme', 'clair');

        return $correspondance[$valeur] ?? 'light';
    }

    /** @param string $key */
    /**
     * Un réglage d'affichage du compte, lu dans la copie locale.
     *
     * @param string $key
     * @param mixed  $default
     *
     * @return mixed
     */
    public static function display($key, $default = null)
    {
        // Relu à chaque appel : get_option est déjà en cache mémoire, et un
        // cache statique rendait, après switch_to_blog(), les réglages du
        // PREMIER site lu à tous les autres — et ignorait une mise à jour.
        $cache = get_option(self::DISPLAY_CACHE, []);
        $cache = is_array($cache) ? $cache : [];

        return array_key_exists($key, $cache) ? $cache[$key] : $default;
    }

    /**
     * @param string $key
     *
     * @return bool
     */
    public static function display_bool($key)
    {
        // Défaut à VRAI : tant que la copie locale n'a pas été remplie, la
        // boutique affiche. Le contraire ferait disparaître les avis d'une
        // boutique raccordée dont personne n'a encore ouvert les réglages.
        $valeur = self::display($key, true);

        return true === $valeur || 1 === $valeur || '1' === $valeur;
    }

    public static function get_bool($key)
    {
        // LE DÉFAUT VIENT DE defaults(), PAS D'UN « 0 » ÉCRIT ICI. defaults()
        // n'est appliqué qu'à l'installation : un réglage ajouté par une montée
        // de version n'a aucune valeur en base sur les boutiques déjà
        // installées, et un « 0 » codé en dur le rendait éteint chez elles,
        // allumé chez les nouvelles. Un refus explicite du marchand est
        // enregistré comme la chaîne « 0 », qui survit à ce repli.
        $defauts = self::defaults();
        $defaut = isset($defauts[$key]) ? (string) $defauts[$key] : '0';

        return (bool) self::get($key, $defaut);
    }

    /**
     * États de commande déclencheurs.
     *
     * QUAND LE MARCHAND N'A RIEN CHOISI, on retient « completed » : c'est
     * l'état que WooCommerce donne à une commande honorée, l'équivalent de
     * « livrée ». Un plugin qui ne collecte rien tant qu'on n'a pas ouvert son
     * écran de réglages donne l'impression de ne pas fonctionner — et personne
     * ne va chercher pourquoi avant plusieurs semaines. Le défaut doit être
     * utile, pas neutre.
     *
     * @return string[] slugs sans préfixe « wc- »
     */
    public static function trigger_states()
    {
        // Réglés dans l'espace marchand (1.0.59) : la liste de la plateforme.
        // Elle ne sert plus qu'à l'import des commandes passées — la
        // collecte, elle, ne déclenche plus rien (HENRIGR_Orders::collect).
        if (self::declencheur_sur_plateforme()) {
            $slugs = self::get(self::PLATFORM_TRIGGERS, []);

            return is_array($slugs) ? array_values(array_filter(array_map('sanitize_key', $slugs))) : [];
        }

        return self::etats_locaux();
    }

    /**
     * Vrai si Henri Guide déclenche lui-même (voir HENRIGR_Statuts).
     */
    public static function declencheur_sur_plateforme(): bool
    {
        return '1' === (string) self::get(self::TRIGGERS_MANAGED, '0');
    }

    /**
     * Les statuts que le plugin applique tant qu'il décide lui-même : ceux
     * cochés dans son écran, sinon « Terminée ». Transmis une fois à la
     * plateforme quand elle prend la main.
     *
     * @return string[] slugs sans préfixe « wc- »
     */
    public static function etats_locaux()
    {
        $configured = self::get(self::TRIGGER_STATES, []);

        if (is_array($configured) && [] !== $configured) {
            return array_values(array_filter(array_map('sanitize_key', $configured)));
        }

        return ['completed'];
    }

    /**
     * Identifiant de cette installation, tiré à la première demande.
     *
     * Option RÉSEAU quand le multisite est actif : tous les sites d'un même
     * WordPress doivent partager la même valeur, sans quoi elle ne
     * distinguerait plus les installations mais les sites — ce que `blog_id`
     * fait déjà. `get_site_option` retombe d'elle-même sur `get_option` en
     * mono-site, mais on explicite les deux branches pour que l'intention se
     * lise.
     *
     * @return string
     */
    public static function install_uid()
    {
        $uid = is_multisite() ? get_site_option(self::INSTALL_UID, '') : get_option(self::INSTALL_UID, '');

        if (is_string($uid) && '' !== $uid) {
            return $uid;
        }

        // random_bytes existe partout en PHP 8.1 : pas besoin du repli md5 que
        // le module PrestaShop gardait pour ses hébergements préhistoriques.
        $uid = bin2hex(random_bytes(8));

        if (is_multisite()) {
            update_site_option(self::INSTALL_UID, $uid);
        } else {
            update_option(self::INSTALL_UID, $uid);
        }

        return $uid;
    }

    /**
     * Identifiant du site courant, sous forme d'entier.
     *
     * Vaut 1 hors multisite — d'où la nécessité de l'identifiant
     * d'installation ci-dessus pour distinguer deux WordPress.
     *
     * @return int
     */
    public static function shop_id()
    {
        return (int) get_current_blog_id();
    }

    /**
     * Identifiant mondial de cette boutique : installation + site.
     *
     * MÊME FORMAT QUE CÔTÉ PRESTASHOP (uid + « - » + identifiant local) : la
     * plateforme n'a qu'une seule règle à connaître, quelle que soit la
     * plateforme e-commerce d'en face.
     *
     * @return string
     */
    public static function shop_uid()
    {
        return self::install_uid().'-'.self::shop_id();
    }

    /**
     * Adresse du script du widget.
     *
     * Repli sur l'adresse de l'API tant que la plateforme n'a pas répondu :
     * c'est exact tant que tout vit sur le même hôte, et le premier appel à
     * /cms/me corrige au besoin.
     *
     * @return string
     */
    public static function widget_url()
    {
        $url = self::get(self::WIDGET_URL);

        return '' !== $url
            ? $url
            : rtrim(self::get(self::API_URL, self::DEFAULT_API_URL), '/').'/widget/v1/avis.js';
    }

    /**
     * Trois jours d'échecs d'affilée, ou compte qui n'affiche plus rien : le
     * plugin n'écrit plus de widget. Jamais reçu de réponse (plugin tout juste
     * installé) n'est PAS périmé : les widgets vont alors chercher leurs
     * données eux-mêmes, comme avant la 1.0.45.
     */
    public static function affichage_perime(): bool
    {
        $echec = (int) self::get(self::DISPLAY_FAIL, '0');

        return (int) self::get(self::LAST_DISPLAY_OK, '0') < 0
            || ($echec > 0 && (time() - $echec) > self::DUREE_SANS_REPONSE);
    }

    /**
     * Design gardé, tel que /cms/affichage l'a envoyé ; vide s'il n'y en a pas
     * ou s'il est périmé.
     *
     * @return array<string, mixed>
     */
    public static function design(): array
    {
        if (self::affichage_perime()) {
            return [];
        }

        $design = get_option(self::DESIGN, []);

        return is_array($design) && isset($design['display']) && is_array($design['display']) ? $design : [];
    }

    /**
     * Note de la boutique gardée, même forme que /api/v1/public/merchants/{slug}/score.
     *
     * @return array<string, mixed>
     */
    public static function shop_score(): array
    {
        if (self::affichage_perime()) {
            return [];
        }

        $score = get_option(self::SHOP_SCORE, []);

        return is_array($score) && isset($score['score']['count']) ? $score : [];
    }

    /**
     * Seule adresse acceptée pour avis.js v2 (1.0.47) : le script de
     * henri.guide, versionné par les 8 caractères de son empreinte. Toute
     * autre adresse, même en https, fait charger la v1 : une réponse détournée
     * ne peut pas faire exécuter un autre script sur la boutique. Le prix : le
     * script ne déménage plus sans mise à jour du plugin.
     */
    public const SCRIPT_V2 = '#^https://henri\\.guide/widget/v2/avis\\.js\\?v=[0-9a-f]{8}$#D';

    /**
     * Adresse du script à charger : celle du design gardé (avis.js v2, qui lit
     * les données écrites dans la page) si c'est exactement SCRIPT_V2, sinon
     * celle d'avant (v1).
     */
    public static function script_widget(): string
    {
        $design = self::design();
        $url = isset($design['script']) && is_string($design['script']) && preg_match(self::SCRIPT_V2, $design['script']) ? $design['script'] : '';

        return '' !== $url && [] !== self::shop_score() ? $url : self::widget_url();
    }

    /**
     * Version du script v2 que la plateforme a donnée (les 8 caractères de
     * `?v=`), vide si le design n'en porte pas un valide (1.0.50).
     */
    public static function version_script(): string
    {
        $design = self::design();

        return isset($design['script']) && is_string($design['script']) && preg_match(self::SCRIPT_V2, $design['script'])
            ? substr($design['script'], -8)
            : '';
    }

    /**
     * Le script v2 SERVI PAR LE RELAIS DE LA BOUTIQUE (1.0.50) :
     * `…/relais?r=script&v=<version>`. Le relais le télécharge chez henri.guide
     * une fois par version et le garde ; le visiteur n'appelle plus du tout
     * henri.guide. Vide hors HTTPS, sans version valide, ou sans note de la
     * boutique (le script d'avant est alors chargé, comme en 1.0.49).
     */
    public static function script_relais(): string
    {

        // ÉDITION WORDPRESS.ORG (1.0.52) : le plugin ne télécharge aucun code
        // (« Plugins must not download or execute code from external
        // sources », FAQ des développeurs). Le script est chargé chez
        // henri.guide, service documenté dans le readme (règle 8).
        return '';
    }

    /**
     * Pastille flottante et badge de pied permis sur cette boutique ?
     * Édition site : toujours (le compte décide). Édition wordpress.org :
     * seulement si le marchand l'a allumé dans l'écran du plugin.
     */
    public static function badges_permis(): bool
    {

        return '1' === (string) self::get(self::SHOW_BADGES, '0');
    }

    /** L'écran du plugin propose-t-il le réglage ? Édition wordpress.org seulement. */
    public static function badges_reglables(): bool
    {

        return true;
    }

    /** @return string adresse de la page publique du marchand */
    public static function profile_url()
    {
        $url = self::get(self::PROFILE_URL);

        if ('' !== $url) {
            return $url;
        }

        $slug = self::get(self::MERCHANT_SLUG);

        return '' === $slug
            ? ''
            : rtrim(self::get(self::API_URL, self::DEFAULT_API_URL), '/').'/m/'.$slug;
    }

    /** Le plugin a-t-il de quoi appeler l'API ? */
    public static function is_paired()
    {
        return '' !== self::get(self::API_KEY) && '' !== self::get(self::API_SECRET);
    }

    /**
     * Efface les identifiants de CE site, sans toucher aux autres.
     *
     * Les options étant par site, la portée est garantie par construction :
     * un désappairage sur le site 3 d'un réseau ne peut pas effacer les clés
     * du site 5. Les réglages d'affichage et de collecte sont conservés — le
     * marchand qui se raccorde à nouveau retrouve sa configuration.
     */
    public static function unpair()
    {
        foreach ([
            self::API_KEY, self::API_SECRET, self::MERCHANT_SLUG, self::MERCHANT_UUID,
            self::PAIRING_CODE, self::PAIRING_TOKEN,
            self::WIDGET_URL, self::PROFILE_URL, self::TAXONOMY_FINGERPRINT,
            // Un autre compte raccordé ensuite doit recevoir le fuseau.
            self::TIMEZONE_SENT,
            // Rien de l'ancien compte ne doit s'afficher avec le suivant.
            self::DESIGN, self::DESIGN_VERSION, self::SHOP_SCORE, self::NOTES_CURSOR, self::NOTES_READY,
            self::NOTES_SHOWN, self::LAST_NOTES_CHECK, self::RATED_RESYNC, self::LAST_DISPLAY_OK,
            self::DISPLAY_FAIL, self::SIGNAL_PENDING, self::SIGNAL_DESIGN_TS,
            self::CONTENUS_BOUTIQUE, self::CONTENUS_EMPREINTE, self::LAST_RELAIS_PURGE, self::DISPLAY_VERSION,
            self::LAST_DISPLAY_SYNC,
            // 1.0.59 : un autre compte reprend la main sur ses statuts.
            self::TRIGGERS_MANAGED, self::PLATFORM_TRIGGERS, self::STATUTS_HASH, self::LAST_STATUTS_CHECK, self::LAST_STATUTS_SYNC,
        ] as $key) {
            self::set($key, '');
        }

        // Chargée avec le plugin ; le contrôle ne sert qu'aux appels hors
        // plugin chargé (désinstallation, bancs).
        if (class_exists('HENRIGR_Rated_Products')) {
            HENRIGR_Rated_Products::oublier();
        }

        if (class_exists('HENRIGR_Relais')) {
            HENRIGR_Relais::vider();
        }
    }
}
