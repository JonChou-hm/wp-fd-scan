<?php

/**
 * File locale des commandes à transmettre.
 *
 * POURQUOI UNE FILE, ET POURQUOI ELLE EST LE CHEMIN NORMAL ET NON UN REPLI.
 *
 * Le hook qui capte une commande peut s'exécuter pendant que l'acheteur attend
 * sa page. Y faire un appel réseau bloquant, c'est parier la conversion de la
 * boutique sur la disponibilité de notre serveur. Le hook fait donc un
 * INSERT — quelques microsecondes, garanti — puis tente un envoi non bloquant.
 * Si celui-ci échoue, la ligne reste en file et sera reprise.
 *
 * TROIS FAÇONS DE VIDER LA FILE, AUCUNE N'EXIGE RIEN DU MARCHAND :
 *   1. l'envoi non bloquant du hook lui-même, qui couvre le cas courant ;
 *   2. la purge opportuniste sur le trafic front, qui rattrape les échecs ;
 *   3. l'évènement WP-Cron horaire, en renfort.
 *
 * POURQUOI 2 ET 3 COEXISTENT alors qu'ils semblent redondants : WP-Cron n'est
 * PAS un vrai cron. Il ne s'exécute qu'à l'occasion d'une visite — une
 * boutique sans trafic ne déclenche ni l'un ni l'autre. Mais le WP-Cron passe
 * aussi sur les visites d'admin et les appels AJAX, là où notre purge
 * opportuniste ne regarde que le front ; et il survit tel quel chez les
 * hébergeurs qui remplacent WP-Cron par un vrai cron système (DISABLE_WP_CRON
 * + appel de wp-cron.php), configuration très répandue. Le renfort coûte une
 * ligne et couvre ces deux cas. Une boutique sans trafic du tout, elle, n'a
 * pas de commandes.
 */
if (!defined('ABSPATH')) {
    exit;
}

// Requêtes directes sur la table propre au plugin (file d'envoi) : aucune API
// de WordPress ne la couvre, et un cache objet n'a pas de sens pour une file
// lue et modifiée à chaque envoi. Tous les noms de table passent par %i et
// toutes les valeurs par $wpdb->prepare() (1.0.51, relecture wordpress.org).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

class HENRIGR_Queue
{
    /** Chemin d'API sur lequel la file est envoyée. */
    public const ENDPOINT = '/api/v1/cms/orders';

    /**
     * Les changements de statut passent par la MÊME file que les commandes :
     * même garantie qu'aucun ne se perd, mêmes reprises après une panne. La
     * ligne porte sa destination dans « _endpoint », retiré avant l'envoi.
     */
    public const STATUS_ENDPOINT = '/api/v1/cms/orders/status';

    /**
     * Commandes du sondage d'attribution, transmises dès l'achat — et
     * seulement quand la plateforme a ouvert le service. Voir HENRIGR_Survey.
     */
    public const SURVEY_ENDPOINT = '/api/v1/cms/survey/orders';

    /**
     * Nombre de tentatives avant abandon.
     *
     * Huit tentatives, avec le recul progressif ci-dessous, couvrent environ
     * cinq jours. Au-delà, l'échec n'est plus une secousse réseau : c'est une
     * clé révoquée ou une charge que l'API refuse. La ligne reste en base pour
     * que l'écran de réglages puisse la montrer plutôt que de la faire
     * disparaître en silence.
     */
    public const MAX_ATTEMPTS = 8;

    /** Recul entre deux tentatives, en minutes, indexé par nombre d'échecs. */
    public const BACKOFF_MINUTES = [5, 15, 60, 240, 720, 1440, 2880, 4320];

    /** Lignes traitées par purge opportuniste. Volontairement bas : on est sur une page front. */
    public const FLUSH_BATCH = 5;

    /** Intervalle minimal entre deux purges opportunistes, en secondes. */
    public const FLUSH_INTERVAL = 300;

    /**
     * Temps maximal, en secondes, que la purge sur trafic peut prendre.
     *
     * Elle s'exécute à chaque page du site : au-delà de trois secondes, ce
     * n'est plus une purge discrète, c'est une page lente.
     */
    public const FLUSH_DEADLINE = 3;

    /** Lignes traitées par le passage horaire de WP-Cron : personne n'attend, on peut voir large. */
    public const CRON_BATCH = 25;

    /** Rétention des lignes envoyées, en jours. */
    public const RETENTION_DAYS = 30;

    /** Nom de l'évènement WP-Cron. */
    public const CRON_HOOK = 'henrigr_flush_queue_event';

    /** Tâche de fond Action Scheduler : vider la file hors requête visiteur. */
    public const ASYNC_FLUSH = 'henrigr_async_flush';

    /** Groupe Action Scheduler du plugin (écran Outils › Actions planifiées). */
    public const AS_GROUP = 'henri-guide-reviews';

    /** @return string nom complet de la table, préfixe compris */
    public static function table()
    {
        global $wpdb;

        return $wpdb->prefix.'henrigr_queue';
    }

    /**
     * Création de la table.
     *
     * UNE SEULE TABLE, ET C'EST VOLONTAIRE : la file d'envoi. Le plugin ne
     * stocke aucun avis en local — les avis vivent chez nous, le plugin les
     * affiche depuis l'API publique. Dupliquer la base d'avis dans chaque
     * boutique obligerait à la resynchroniser à chaque modération, et un avis
     * retiré resterait affiché.
     *
     * Mêmes colonnes que la table henriguide_queue du module PrestaShop : les
     * outils de diagnostic côté support fonctionnent sur les deux plateformes
     * sans adaptation.
     */
    public static function install()
    {
        global $wpdb;

        // dbDelta (1.0.51, relecture wordpress.org) : crée la table, ou ajoute
        // aux tables d'avant ce qui leur manque — la colonne `account` des
        // boutiques antérieures à la 1.0.32 (AUD-090) ; les lignes déjà en
        // file la reçoivent vide. Syntaxe imposée par dbDelta : un champ par
        // ligne, deux espaces après PRIMARY KEY, défauts entre apostrophes.
        // Types écrits comme MySQL les rend, pour qu'une table à jour ne soit
        // pas modifiée à chaque appel.
        if (!function_exists('dbDelta')) {
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
        }

        dbDelta('CREATE TABLE '.self::table()." (
  id_queue int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop int(10) unsigned NOT NULL DEFAULT '1',
  account varchar(36) NOT NULL DEFAULT '',
  external_order_id varchar(100) NOT NULL,
  payload mediumtext NOT NULL,
  attempts smallint(5) unsigned NOT NULL DEFAULT '0',
  last_error varchar(255) DEFAULT NULL,
  next_try_at datetime DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  date_add datetime NOT NULL,
  PRIMARY KEY  (id_queue),
  UNIQUE KEY uniq_order (id_shop,external_order_id),
  KEY idx_pending (sent_at,next_try_at)
) ".$wpdb->get_charset_collate().';');

        self::has_account_column(true);
    }

    /**
     * La file a-t-elle la colonne du compte destinataire ?
     *
     * Retenue PAR TABLE : en multisite, table() dépend du site courant, et
     * switch_to_blog() en change au cours d'une même requête. Une seule
     * valeur pour le processus aurait servi la réponse d'un autre site,
     * migré ou non.
     *
     * @param bool $relire ignorer la valeur retenue pour cette requête
     *
     * @return bool
     */
    private static function has_account_column($relire = false)
    {
        global $wpdb;
        static $presente = array();

        $table = self::table();

        if (!isset($presente[$table]) || $relire) {
            $presente[$table] = null !== $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'account'));
        }

        return $presente[$table];
    }

    /**
     * Branche la purge sur le trafic et sur WP-Cron.
     */
    public static function register()
    {
        // `wp_loaded` tire une fois par requête, quand WordPress (et tous les
        // plugins) sont entièrement chargés — le plus tôt possible sans risquer
        // qu'une dépendance manque. On filtre pour ne travailler que sur le
        // front : ralentir l'admin ou une réponse AJAX pour purger une file
        // serait payer le prix au mauvais endroit.
        add_action('wp_loaded', [__CLASS__, 'maybe_flush_on_traffic']);

        add_action(self::CRON_HOOK, [__CLASS__, 'cron_flush']);
        add_action(self::ASYNC_FLUSH, [__CLASS__, 'cron_flush']);
    }

    /**
     * Confie une tâche à Action Scheduler (fourni par WooCommerce), sans
     * l'exécuter dans la requête du visiteur.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LE VISITEUR N'ATTEND PLUS NOS APPELS RÉSEAU (audit AUD-014 / AUD-018).
     *
     * La file et la synchronisation des notes tournaient pendant le
     * chargement d'une page de boutique, bornées à quelques secondes. Action
     * Scheduler les exécute dans une requête à part. Une seule tâche du même
     * nom en attente à la fois. Sans Action Scheduler (cas rare : extension
     * désactivée), l'appelant garde l'ancien comportement borné.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @return bool vrai si la tâche est confiée (ou déjà en attente)
     */
    public static function en_tache_de_fond($hook)
    {
        if (!function_exists('as_enqueue_async_action') || !function_exists('as_has_scheduled_action')) {
            return false;
        }

        try {
            if (as_has_scheduled_action($hook, [], self::AS_GROUP)) {
                return true;
            }

            // Identifiant de la tâche créée, 0 si Action Scheduler l'a
            // refusée sans lever d'exception : l'appelant fait alors le
            // travail lui-même plutôt que de croire la tâche planifiée.
            return (int) as_enqueue_async_action($hook, [], self::AS_GROUP) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Planifie l'évènement horaire s'il ne l'est pas déjà. Appelé à l'activation. */
    public static function schedule()
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'hourly', self::CRON_HOOK);
        }
    }

    /** Retire l'évènement. Appelé à la désactivation. */
    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);

        // Et les tâches de fond en attente : une désactivation ne doit rien
        // laisser tourner derrière elle.
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::ASYNC_FLUSH, [], self::AS_GROUP);
            as_unschedule_all_actions(HENRIGR_Rated_Products::ASYNC_SYNC, [], self::AS_GROUP);
            as_unschedule_all_actions(HENRIGR_Affichage::ASYNC, [], self::AS_GROUP);
        }
    }

    /**
     * Purge opportuniste, appelée sur chaque page front.
     *
     * Bornée par un intervalle ET par un lot minuscule : sur une boutique à
     * fort trafic, des dizaines de pages s'exécutent en parallèle, et rien ne
     * doit pouvoir transformer cette purge en tempête d'appels sortants.
     *
     * SILENCIEUSE PAR CONTRAT : une erreur d'envoi ne doit jamais casser
     * l'affichage d'une page de boutique. Le diagnostic se lit dans la colonne
     * `last_error` de la file, que l'écran de réglages affiche.
     */
    public static function maybe_flush_on_traffic()
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !HENRIGR_Settings::is_paired()) {
            return;
        }

        $last = (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_FLUSH, '0');

        if ($last > 0 && (time() - $last) < self::FLUSH_INTERVAL) {
            return;
        }

        // Horodatage posé AVANT le travail : deux requêtes concurrentes qui
        // franchissent le test ensemble ne se dédoublent qu'une fois. Le
        // verrouillage strict n'a pas d'intérêt ici — au pire une ligne part
        // deux fois, et l'API répond « doublon », que la file traite comme un
        // succès.
        HENRIGR_Settings::set(HENRIGR_Settings::LAST_FLUSH, (string) time());

        if (self::en_tache_de_fond(self::ASYNC_FLUSH)) {
            return;
        }

        try {
            // Échéance de trois secondes : cette purge-là s'exécute devant un
            // visiteur. Le passage de WP-Cron, lui, n'en a pas — personne
            // n'attend derrière.
            self::flush(
                HENRIGR_Api_Client::from_settings(),
                self::FLUSH_BATCH,
                HENRIGR_Settings::shop_id(),
                self::FLUSH_DEADLINE
            );
        } catch (Throwable $e) {
            // Volontairement silencieux côté visiteur.
        }
    }

    /**
     * Passage horaire de WP-Cron : purge plus large, plus nettoyage des
     * lignes envoyées anciennes.
     */
    public static function cron_flush()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return;
        }

        try {
            self::flush(HENRIGR_Api_Client::from_settings(), self::CRON_BATCH, HENRIGR_Settings::shop_id());
            self::purge_sent();
        } catch (Throwable $e) {
            // Même règle de silence : la file porte le diagnostic.
        }
    }

    /**
     * La charge sans sa destination : « _endpoint » sert à la file, pas à l'API.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public static function without_routing(array $payload)
    {
        unset($payload['_endpoint']);

        return $payload;
    }

    /**
     * Met une commande en file.
     *
     * INSERT IGNORE plutôt qu'un SELECT préalable : la contrainte d'unicité
     * `(id_shop, external_order_id)` tranche, y compris quand deux hooks se
     * déclenchent en parallèle sur la même commande. Un test applicatif
     * laisserait passer le doublon entre le SELECT et l'INSERT.
     *
     * @param int          $shop_id
     * @param string       $external_order_id
     * @param array<mixed> $payload
     *
     * @return bool vrai si une ligne a réellement été insérée
     */
    public static function push($shop_id, $external_order_id, array $payload)
    {
        global $wpdb;

        // Mêmes drapeaux JSON que le client d'API : la charge stockée est la
        // charge envoyée, à l'octet — indispensable pour rejouer une signature
        // identique lors de la purge.
        $encoded = wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (false === $encoded) {
            return false;
        }

        // Le compte pour lequel la commande attend (AUD-090). Si la colonne
        // n'a pas pu être ajoutée, on met en file sans : perdre la commande
        // serait pire.
        if (self::has_account_column()) {
            $inserted = $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO %i
                    (`id_shop`, `account`, `external_order_id`, `payload`, `date_add`)
                 VALUES (%d, %s, %s, %s, %s)',
                self::table(),
                (int) $shop_id,
                (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_UUID),
                (string) $external_order_id,
                $encoded,
                current_time('mysql')
            ));
        } else {
            $inserted = $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO %i
                    (`id_shop`, `external_order_id`, `payload`, `date_add`)
                 VALUES (%d, %s, %s, %s)',
                self::table(),
                (int) $shop_id,
                (string) $external_order_id,
                $encoded,
                current_time('mysql')
            ));
        }

        if (1 !== $inserted) {
            return false;
        }

        // Le fuseau du site ne repart que s'il change (voir
        // HENRIGR_Payload::source()). La file garantit la remise : c'est à la
        // mise en file qu'il est tenu pour transmis, pas à la construction
        // d'une charge qui pouvait ne jamais partir.
        if (isset($payload['source']['timezone'])) {
            HENRIGR_Settings::set(HENRIGR_Settings::TIMEZONE_SENT, (string) $payload['source']['timezone']);
        }

        return true;
    }

    /**
     * Cette clé est-elle déjà en file ?
     *
     * Lecture légère, avant de construire une charge utile : voir
     * HENRIGR_Orders::enqueue(). Lignes envoyées comprises — une commande partie
     * n'a pas à être reconstruite.
     *
     * @param int    $shop_id
     * @param string $external_order_id
     *
     * @return bool
     */
    public static function is_queued($shop_id, $external_order_id)
    {
        global $wpdb;

        return null !== $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE `id_shop` = %d AND `external_order_id` = %s',
            self::table(),
            (int) $shop_id,
            (string) $external_order_id
        ));
    }

    /**
     * Met en file un changement de statut — sauf s'il répète le dernier.
     *
     * La clé « numéro#sStatut » valait pour toujours : un retour A → B → A ne
     * pouvait plus transmettre le second A tant que la ligne du premier
     * existait. On compare désormais au DERNIER statut mis en file pour cette
     * commande : un même changement signalé deux fois reste dédoublonné, une
     * vraie nouvelle transition passe. Les lignes « #sondage », qui partagent
     * le préfixe, sont écartées de la comparaison.
     *
     * @param int          $shop_id
     * @param string       $order_id
     * @param string       $status   slug sans « wc- »
     * @param array<mixed> $payload
     *
     * @return bool vrai si une ligne a été créée
     */
    public static function push_status($shop_id, $order_id, $status, array $payload)
    {
        global $wpdb;

        $prefixe = $order_id.'#s';
        $status = substr((string) $status, 0, 60);

        $dernier = $wpdb->get_var($wpdb->prepare(
            'SELECT `external_order_id` FROM %i
             WHERE `id_shop` = %d AND `external_order_id` LIKE %s AND `external_order_id` NOT LIKE %s
             ORDER BY `id_queue` DESC LIMIT 1',
            self::table(),
            (int) $shop_id,
            $wpdb->esc_like($prefixe).'%',
            $wpdb->esc_like($order_id.'#sondage').'%'
        ));

        if (is_string($dernier) && '' !== $dernier) {
            $etat = substr($dernier, strlen($prefixe));
            $arobase = strrpos($etat, '@');

            if ((false === $arobase ? $etat : substr($etat, 0, $arobase)) === $status) {
                return false;
            }
        }

        return self::push($shop_id, $prefixe.$status.'@'.time(), $payload);
    }

    /**
     * Lignes prêtes à partir.
     *
     * @param int      $limit
     * @param int|null $shop_id null pour tous les sites
     *
     * @return array<int, array<string, string>>
     */
    /**
     * Rattache à un compte les lignes en attente qui n'en portent pas.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LE RELIQUAT SANS COMPTE (AUD-090, revalidation 144). Une ligne mise en
     * file avant la 1.0.32, ou avant que la boutique connaisse l'UUID de son
     * compte, n'a pas de compte : elle partait chez le compte raccordé AU
     * MOMENT DU VIDAGE — celui d'après un changement de raccordement, le cas
     * échéant. On la rattache donc à des instants où l'on sait pour qui elle
     * attendait :
     *  - quand la boutique apprend l'UUID de son compte, sans changement de
     *    raccordement entre-temps : ce compte-là ($changement = false) ;
     *  - au déraccordement et avant d'enregistrer un nouveau raccordement : le
     *    compte qu'on quitte ($changement = true). S'il est inconnu, ou si la
     *    colonne n'a jamais pu être ajoutée, la ligne est mise de côté,
     *    motif à l'appui : jamais envoyée au compte suivant.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param string   $compte     UUID du compte ('' si inconnu)
     * @param int|null $shop_id    site concerné (null : tous)
     * @param bool     $changement vrai au déraccordement ou à un nouveau raccordement
     *
     * @return bool
     */
    public static function attribuer_sans_compte($compte, $shop_id, $changement)
    {
        global $wpdb;

        $compte = (string) $compte;
        $colonne = self::has_account_column();

        if (!$colonne && !$changement) {
            return true;
        }

        // Boutique : -1 = toutes (« %d < 0 OR … »), pour que chaque requête
        // reste une chaîne fixe passée à prepare().
        $boutique = null === $shop_id ? -1 : (int) $shop_id;

        if ($colonne && '' !== $compte) {
            return false !== $wpdb->query($wpdb->prepare(
                "UPDATE %i SET `account` = %s
                 WHERE `sent_at` IS NULL AND `attempts` < %d AND `account` = ''
                   AND (%d < 0 OR `id_shop` = %d)",
                self::table(),
                $compte,
                (int) self::MAX_ATTEMPTS,
                $boutique,
                $boutique
            ));
        }

        if (!$changement) {
            return true;
        }

        $motif = mb_substr(__('Origin account unknown when the connection changed: not sent.', 'henri-guide'), 0, 255);

        if ($colonne) {
            return false !== $wpdb->query($wpdb->prepare(
                "UPDATE %i SET `attempts` = %d, `last_error` = %s, `next_try_at` = NULL
                 WHERE `sent_at` IS NULL AND `attempts` < %d AND `account` = ''
                   AND (%d < 0 OR `id_shop` = %d)",
                self::table(),
                (int) self::MAX_ATTEMPTS,
                $motif,
                (int) self::MAX_ATTEMPTS,
                $boutique,
                $boutique
            ));
        }

        return false !== $wpdb->query($wpdb->prepare(
            'UPDATE %i SET `attempts` = %d, `last_error` = %s, `next_try_at` = NULL
             WHERE `sent_at` IS NULL AND `attempts` < %d
               AND (%d < 0 OR `id_shop` = %d)',
            self::table(),
            (int) self::MAX_ATTEMPTS,
            $motif,
            (int) self::MAX_ATTEMPTS,
            $boutique,
            $boutique
        ));
    }

    public static function pending($limit, $shop_id = null)
    {
        global $wpdb;

        // Toutes les colonnes : `account` n'existe qu'après la mise à niveau.
        $boutique = null === $shop_id ? -1 : (int) $shop_id;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i
             WHERE `sent_at` IS NULL
               AND `attempts` < %d
               AND (`next_try_at` IS NULL OR `next_try_at` <= %s)
               AND (%d < 0 OR `id_shop` = %d)
             ORDER BY `id_queue` ASC LIMIT %d',
            self::table(),
            (int) self::MAX_ATTEMPTS,
            current_time('mysql'),
            $boutique,
            $boutique,
            (int) $limit
        ), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Envoie les lignes en attente et met à jour leur état.
     *
     * ICI L'ENVOI EST BLOQUANT, ET C'EST VOULU : cette méthode ne s'exécute
     * que bornée (petit lot, intervalle) ou hors de la vue d'un acheteur.
     * Sans lecture de la réponse, on ne saurait jamais si la commande est
     * réellement passée, et la file ne se viderait pas.
     *
     * @param int      $limit
     * @param int|null $shop_id
     *
     * @return array{sent: int, failed: int, abandoned: int}
     */
    public static function flush(HENRIGR_Api_Client $client, $limit, $shop_id = null, $secondes = null)
    {
        global $wpdb;

        $report = ['sent' => 0, 'failed' => 0, 'abandoned' => 0];

        // ═══════════════════════════════════════════════════════════════════
        // UN SEUL VIDAGE À LA FOIS. Deux visiteurs simultanés, ou une visite
        // et le cron, lisaient les mêmes lignes et les envoyaient deux fois.
        // Verrou nommé MySQL, non bloquant : celui qui ne l'obtient pas laisse
        // la main, la ligne partira au passage suivant. Il tombe de lui-même
        // si le processus meurt (il vit avec la connexion).
        // ═══════════════════════════════════════════════════════════════════
        $verrou = 'henrigr_'.md5(self::table().'|'.(int) $shop_id);

        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $verrou))) {
            return $report;
        }

        try {
            self::apprendre_compte($client);

            return self::vider($client, $limit, $shop_id, $secondes, $report);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $verrou));
        }
    }

    /**
     * Une boutique raccordée avant la 1.0.32 n'a pas l'UUID de son compte :
     * sans lui, la file ne peut pas reconnaître une ligne mise en file pour
     * un autre compte (AUD-090). Elle l'apprenait seulement à l'ouverture de
     * l'écran de réglages ; elle le demande désormais elle-même, au premier
     * vidage, une fois par heure au plus tant qu'il manque.
     */
    private static function apprendre_compte(HENRIGR_Api_Client $client)
    {
        if ('' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_UUID)) {
            return;
        }

        if (time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::UUID_CHECK, '0') < HOUR_IN_SECONDS) {
            return;
        }

        HENRIGR_Settings::set(HENRIGR_Settings::UUID_CHECK, (string) time());
        $response = $client->send('GET', '/api/v1/cms/me', null, HENRIGR_Api_Client::TIMEOUT_FRONT);
        $marchand = $response->is_success() ? $response->get('merchant') : null;

        if (is_array($marchand) && isset($marchand['uuid']) && is_string($marchand['uuid']) && '' !== $marchand['uuid']) {
            HENRIGR_Settings::set(HENRIGR_Settings::MERCHANT_UUID, $marchand['uuid']);
        }
    }

    /**
     * @param int|null   $shop_id
     * @param float|null $secondes
     * @param array{sent: int, failed: int, abandoned: int} $report
     *
     * @return array{sent: int, failed: int, abandoned: int}
     */
    private static function vider(HENRIGR_Api_Client $client, $limit, $shop_id, $secondes, array $report)
    {
        $echeance = null === $secondes ? null : microtime(true) + (float) $secondes;
        $delai = null === $secondes ? null : HENRIGR_Api_Client::TIMEOUT_FRONT;
        $compte = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_UUID);

        // Compte connu : ce qui attend sans compte attendait pour lui — un
        // changement de raccordement les aurait rattachées ou écartées avant.
        if ('' !== $compte) {
            self::attribuer_sans_compte($compte, $shop_id, false);
        }

        foreach (self::pending($limit, $shop_id) as $row) {
            // On s'arrête à l'heure, pas au nombre : le lot bornait les envois,
            // pas le temps passé devant le visiteur. Ce qui n'est pas parti
            // attend le passage suivant — la file est faite pour ça.
            if (null !== $echeance && microtime(true) >= $echeance) {
                break;
            }

            // ═══════════════════════════════════════════════════════════════
            // JAMAIS À UN AUTRE COMPTE QUE CELUI POUR LEQUEL ELLE ATTENDAIT
            // (AUD-090). Boutique déconnectée du compte A puis raccordée au
            // compte B : ce qui attendait pour A ne part pas chez B. La ligne
            // est écartée avec son motif, visible dans l'onglet de la file.
            // Même compte raccordé à nouveau : même UUID, elle part. Vide :
            // compte courant encore inconnu (sinon rattachée juste au-dessus),
            // et aucun changement de raccordement depuis — voir
            // attribuer_sans_compte().
            // ═══════════════════════════════════════════════════════════════
            $pour = isset($row['account']) ? (string) $row['account'] : '';

            if ('' !== $pour && $pour !== $compte) {
                if ('' === $compte) {
                    // Compte courant encore inconnu : on ne peut pas trancher,
                    // la ligne attend la prochaine vérification.
                    continue;
                }

                self::abandon((int) $row['id_queue'], __('Queued for another account: not sent.', 'henri-guide'));
                ++$report['abandoned'];

                continue;
            }

            $payload = json_decode($row['payload'], true);

            if (!is_array($payload)) {
                // Charge illisible : rejouer n'y changera rien. On l'abandonne
                // immédiatement plutôt que de consommer huit tentatives.
                self::abandon((int) $row['id_queue'], __('Unreadable JSON payload in queue.', 'henri-guide'));
                ++$report['abandoned'];

                continue;
            }

            $endpoint = isset($payload['_endpoint']) ? (string) $payload['_endpoint'] : self::ENDPOINT;
            $response = $client->send('POST', $endpoint, self::without_routing($payload), $delai);

            if ($response->is_success() || $response->is_duplicate()) {
                if (!self::mark_sent((int) $row['id_queue'])) {
                    // Reçue par la plateforme mais non notée ici : la ligne
                    // repartira, sans effet (la plateforme dédoublonne). On ne
                    // la compte pas comme envoyée, et on s'arrête : une base
                    // qui refuse une mise à jour refusera les suivantes.
                    ++$report['failed'];

                    break;
                }

                ++$report['sent'];

                continue;
            }

            if (!$response->is_retryable()) {
                self::abandon((int) $row['id_queue'], $response->error());
                ++$report['abandoned'];

                continue;
            }

            $attempts = (int) $row['attempts'] + 1;
            self::mark_failed((int) $row['id_queue'], $attempts, $response->error());

            if ($attempts >= self::MAX_ATTEMPTS) {
                ++$report['abandoned'];
            } else {
                ++$report['failed'];
            }

            // Une erreur rejouable est presque toujours globale — API en
            // panne, réseau coupé, quota atteint. Insister sur les lignes
            // suivantes ne ferait qu'allonger la requête et brûler des
            // tentatives.
            break;
        }

        return $report;
    }

    /**
     * @param int $id
     *
     * @return bool
     */
    private static function mark_sent($id)
    {
        global $wpdb;

        // Pas de tableau de formats : wpdb sait poser un NULL SQL quand la
        // valeur PHP est null, et déduire %s/%d pour le reste.
        return false !== $wpdb->update(
            self::table(),
            ['sent_at' => current_time('mysql'), 'last_error' => null],
            ['id_queue' => (int) $id]
        );
    }

    /**
     * @param int    $id
     * @param int    $attempts
     * @param string $error
     */
    private static function mark_failed($id, $attempts, $error)
    {
        global $wpdb;

        $index = min($attempts - 1, count(self::BACKOFF_MINUTES) - 1);
        $minutes = self::BACKOFF_MINUTES[max(0, $index)];

        $wpdb->update(
            self::table(),
            [
                'attempts' => (int) $attempts,
                'last_error' => mb_substr((string) $error, 0, 255),
                // gmdate : l'heure locale du site est déjà dans l'horodatage
                // (current_time), il ne faut pas lui appliquer un second fuseau.
                'next_try_at' => gmdate('Y-m-d H:i:s', current_time('timestamp') + ($minutes * 60)),
            ],
            ['id_queue' => (int) $id]
        );
    }

    /**
     * @param int    $id
     * @param string $error
     */
    private static function abandon($id, $error)
    {
        global $wpdb;

        $wpdb->update(
            self::table(),
            [
                'attempts' => (int) self::MAX_ATTEMPTS,
                'last_error' => mb_substr((string) $error, 0, 255),
                'next_try_at' => null,
            ],
            ['id_queue' => (int) $id]
        );
    }

    /**
     * Supprime les lignes envoyées depuis longtemps.
     *
     * Les lignes abandonnées ne sont JAMAIS supprimées automatiquement : ce
     * sont les seules qui portent une information — une clé révoquée, un
     * quota dépassé, une charge refusée. Les effacer reviendrait à masquer la
     * seule trace d'un problème que le marchand doit voir.
     *
     * @return int lignes supprimées
     */
    public static function purge_sent()
    {
        global $wpdb;

        // Les lignes ABANDONNÉES restent (seule trace d'un problème à montrer),
        // mais leur charge — nom, adresse, téléphone, panier du client — est
        // vidée passé le même délai. Aucun écran ne relance une ligne
        // abandonnée : rien n'aura besoin de cette charge.
        $limite = gmdate('Y-m-d H:i:s', current_time('timestamp') - self::RETENTION_DAYS * DAY_IN_SECONDS);

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET `payload` = '{}'
             WHERE `sent_at` IS NULL
               AND `attempts` >= %d
               AND `payload` <> '{}'
               AND `date_add` < %s",
            self::table(),
            (int) self::MAX_ATTEMPTS,
            $limite
        ));

        $deleted = $wpdb->query($wpdb->prepare(
            'DELETE FROM %i
             WHERE `sent_at` IS NOT NULL
               AND `sent_at` < %s',
            self::table(),
            $limite
        ));

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    /**
     * Compteurs pour l'écran de réglages.
     *
     * @param int|null $shop_id
     *
     * @return array{pending: int, sent: int, abandoned: int}
     */
    public static function counts($shop_id = null)
    {
        global $wpdb;

        $boutique = null === $shop_id ? -1 : (int) $shop_id;
        $table = self::table();
        $max = (int) self::MAX_ATTEMPTS;

        return [
            'pending' => (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE `sent_at` IS NULL AND `attempts` < %d AND (%d < 0 OR `id_shop` = %d)',
                $table, $max, $boutique, $boutique
            )),
            'sent' => (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE `sent_at` IS NOT NULL AND (%d < 0 OR `id_shop` = %d)',
                $table, $boutique, $boutique
            )),
            'abandoned' => (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE `sent_at` IS NULL AND `attempts` >= %d AND (%d < 0 OR `id_shop` = %d)',
                $table, $max, $boutique, $boutique
            )),
        ];
    }

    /**
     * Dernières lignes en échec, avec leur motif.
     *
     * C'EST LA SEULE CHOSE QUI DIT AU MARCHAND POURQUOI ÇA NE MARCHE PAS. Un
     * plugin qui échoue en silence produit un marchand qui croit collecter des
     * avis pendant six mois — puis un litige.
     *
     * @param int|null $shop_id
     *
     * @return array<int, array<string, string>>
     */
    public static function failures($shop_id = null)
    {
        global $wpdb;

        $boutique = null === $shop_id ? -1 : (int) $shop_id;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT `external_order_id`, `attempts`, `last_error`, `date_add`
             FROM %i
             WHERE `sent_at` IS NULL AND `last_error` IS NOT NULL
               AND (%d < 0 OR `id_shop` = %d)
             ORDER BY `id_queue` DESC LIMIT 10',
            self::table(),
            $boutique,
            $boutique
        ), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }
}
