<?php
/**
 * Quels produits ont des avis — répondu depuis la base locale, jamais par le réseau.
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * MÊME PROBLÈME QUE SUR PRESTASHOP, EN UN PEU PIRE.
 *
 * WooCommerce construit la liste des onglets d'une fiche produit côté serveur,
 * par le filtre `woocommerce_product_tabs`. Le plugin y ajoutait le sien sans
 * savoir s'il avait quelque chose à montrer : le widget, lui, ne le découvre
 * qu'une fois chargé dans le navigateur — trop tard, l'onglet existe.
 *
 * En pire, parce que le plugin RETIRE aussi l'onglet natif de WooCommerce quand
 * le masquage est actif : sur un produit sans avis, le client perdait l'onglet
 * d'origine et en recevait un vide à la place.
 *
 * La décision doit donc se prendre avant le rendu, et elle exige une donnée qui
 * vit sur nos serveurs. Interroger l'API à chaque affichage de fiche produit
 * était exclu : c'est la page la plus vue d'une boutique.
 *
 * D'où cette table locale. Mêmes colonnes et même logique que la table
 * `henriguide_product` du module PrestaShop : le support diagnostique les deux
 * plateformes sans changer d'outil.
 *
 * DEPUIS LA 1.0.45, TENUE À JOUR PAR LES CHANGEMENTS (HENRIGR_Affichage) : à chaque
 * signal de la plateforme et au contrôle quotidien, /cms/affichage rend les produits dont la note a bougé, à
 * la hausse comme à la baisse (zéro avis : la ligne est retirée) ; une fois
 * par jour, l'empreinte de la table est comparée à celle de la plateforme, et
 * la recopie complète n'est relancée que si elles diffèrent. Plus de contrôle
 * unitaire d'un produit inconnu : un produit absent de la table n'a pas d'avis.
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * @package HenriGuideReviews
 */

if (!defined('ABSPATH')) {
    exit;
}

// Requêtes directes sur la table propre au plugin (notes des produits) :
// aucune API de WordPress ne la couvre ; les lectures d'une même requête sont
// déjà gardées en mémoire (self::$lues). Tous les noms de table passent par
// %i et toutes les valeurs par $wpdb->prepare() (1.0.51, relecture
// wordpress.org).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

class HENRIGR_Rated_Products
{
    /** Intervalle minimal entre deux synchronisations complètes, en secondes. */
    public const SYNC_INTERVAL = 86400;


    /** Pages de deux mille produits, comme les sert l'API. */
    public const MAX_PAGES = 25;

    /** Durée totale qu'une synchronisation peut prendre, en secondes. */
    public const BUDGET_SECONDES = 8;

    /** Délai avant nouvel essai après un échec. */
    public const RETRY_SECONDES = 3600;

    /** @var array<int, array<string, string>|null> Lignes lues pendant cette requête : la fiche produit pose la question deux fois (note, onglet). */
    private static $lues = [];

    /** @return string nom complet de la table, préfixe compris */
    public static function table()
    {
        global $wpdb;

        return $wpdb->prefix.'henrigr_product';
    }

    public static function install()
    {
        global $wpdb;

        // dbDelta (1.0.51, relecture wordpress.org) : crée la table, ou ajoute
        // aux tables d'avant la colonne `contenu` (1.0.48, relais de la
        // boutique), vide ; le contrôle de conformité du soir la remplit.
        // Syntaxe imposée par dbDelta, voir HENRIGR_Queue::install().
        if (!function_exists('dbDelta')) {
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
        }

        dbDelta('CREATE TABLE '.self::table()." (
  id_product bigint(20) unsigned NOT NULL,
  avis_count int(10) unsigned NOT NULL DEFAULT '0',
  avis_average decimal(3,2) NOT NULL DEFAULT '0.00',
  contenu varchar(12) NOT NULL DEFAULT '',
  date_upd datetime NOT NULL,
  PRIMARY KEY  (id_product)
) ".$wpdb->get_charset_collate().';');

        $colonne = null !== $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', self::table(), 'contenu'));

        if ($colonne) {
            HENRIGR_Settings::set(HENRIGR_Settings::PRODUCT_CONTENU, '1');
        }
    }

    /** Tâche de fond Action Scheduler : la synchronisation quotidienne. */
    public const ASYNC_SYNC = 'henrigr_async_daily_sync';

    /**
     * Branche la synchronisation sur le trafic front.
     *
     * Aucune tâche planifiée exigée du marchand : le même trafic qui purge la
     * file d'envoi entretient cette table. Une boutique sans visiteur ne
     * synchronise pas — mais une boutique sans visiteur n'a pas d'avis à
     * afficher.
     */
    public static function boot()
    {
        add_action('wp_loaded', [__CLASS__, 'maybe_sync_on_traffic']);
        add_action(self::ASYNC_SYNC, [__CLASS__, 'daily']);
    }

    public static function maybe_sync_on_traffic()
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !HENRIGR_Settings::is_paired()) {
            return;
        }

        $last = (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_RATED_SYNC, '0');

        if ($last > 0 && (time() - $last) < self::SYNC_INTERVAL) {
            return;
        }

        // Horodatage posé AVANT le travail : deux visiteurs simultanés ne
        // lancent pas deux synchronisations.
        HENRIGR_Settings::set(HENRIGR_Settings::LAST_RATED_SYNC, (string) time());

        // Hors de la requête du visiteur dès qu'Action Scheduler est là : voir
        // HENRIGR_Queue::en_tache_de_fond().
        if (HENRIGR_Queue::en_tache_de_fond(self::ASYNC_SYNC)) {
            return;
        }

        self::daily();
    }

    /**
     * Le travail quotidien : notes, interrupteur du sondage, catalogue.
     * Exécuté par Action Scheduler, ou par la visite en dernier recours.
     */
    public static function daily()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return;
        }

        try {
            // Recopie complète seulement sur demande depuis la 1.0.45 :
            // empreinte différente de celle de la plateforme, ou table
            // reconstruite là-bas (HENRIGR_Affichage).
            if ('1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::RATED_RESYNC, '0')) {
                self::sync();
            }
        } catch (Throwable $e) {
            // Silencieux côté visiteur : l'échec sera rattrapé demain.
        }

        // Même rythme quotidien pour l'interrupteur du sondage : une boutique
        // dont le marchand n'ouvre jamais l'écran de réglages doit quand même
        // apprendre que le service s'est ouvert — ou refermé.
        try {
            HENRIGR_Survey::refresh();
        } catch (Throwable $e) {
            // Même règle : rien ne remonte au visiteur.
        }

        // Avis produit importés sans nom ni image : complétés depuis le
        // catalogue, au même rythme. Le plus souvent, un appel qui répond
        // « rien ». Voir HENRIGR_Catalogue.
        try {
            HENRIGR_Catalogue::reprendre(HENRIGR_Api_Client::TIMEOUT_FRONT);
        } catch (Throwable $e) {
            // Rattrapé le lendemain.
        }
    }

    /**
     * Ce produit a-t-il assez d'avis pour mériter un onglet ?
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LA TABLE LOCALE, ET RIEN D'AUTRE (1.0.45) : un produit absent n'a pas
     * d'avis, et aucun appel réseau ne part pendant l'affichage.
     *
     * SAUF AVANT LA FIN DE LA PREMIÈRE RECOPIE : tant qu'elle n'est pas finie,
     * une table vide ne prouve rien, et masquer éteindrait les avis de toute
     * la boutique le temps qu'elle se remplisse. Le widget va alors chercher
     * la note lui-même.
     *
     * FORMULE SANS AVIS PRODUIT : rien, comme la liste vide que rendait
     * rated-products.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param int $product_id
     *
     * @return bool
     */
    public static function has($product_id)
    {
        if ('1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_READY, '0')) {
            return true;
        }

        if ('1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_SHOWN, '1')) {
            return false;
        }

        $ligne = self::ligne((int) $product_id);

        return null !== $ligne && (int) $ligne['avis_count'] >= max(1, (int) HENRIGR_Settings::display('seuil_avis', 1));
    }

    /**
     * Note d'un produit à écrire dans la page, ou null s'il n'en a pas.
     *
     * @return array{count: int, average: float}|null
     */
    public static function note(int $product_id): ?array
    {
        $ligne = self::ligne($product_id);

        if (null === $ligne || (int) $ligne['avis_count'] < 1) {
            return null;
        }

        return ['count' => (int) $ligne['avis_count'], 'average' => round((float) $ligne['avis_average'], 2)];
    }

    /**
     * Applique les changements reçus de /cms/affichage : une note écrite ou
     * remplacée, ou la ligne retirée quand le produit n'a plus d'avis.
     *
     * Les identifiants qu'une fiche WooCommerce ne peut pas porter (référence
     * d'import, « REF-42 ») sont ignorés : l'empreinte de la plateforme ne les
     * compte pas non plus.
     *
     * @param array<int, mixed> $changements
     */
    public static function appliquer(array $changements): bool
    {
        global $wpdb;

        $notes = [];
        $retires = [];

        foreach ($changements as $c) {
            $id = is_array($c) && isset($c['id']) ? (string) $c['id'] : '';

            if (1 !== preg_match('/^[1-9][0-9]{0,18}$/', $id)) {
                continue;
            }

            if ((int) ($c['count'] ?? 0) > 0) {
                $notes[$id] = ['count' => (int) $c['count'], 'average' => (float) ($c['average'] ?? 0)];

                // Empreinte de contenu (1.0.48), quand la plateforme l'envoie.
                if (isset($c['contenu']) && is_string($c['contenu']) && 1 === preg_match('/^[0-9a-f]{0,12}$/D', $c['contenu'])) {
                    $notes[$id]['contenu'] = $c['contenu'];
                }
                unset($retires[$id]);
            } else {
                $retires[$id] = $id;
                unset($notes[$id]);
            }
        }

        if ([] !== $notes && !self::remplacer($notes, false)) {
            return false;
        }

        foreach (array_chunk(array_values($retires), 500) as $paquet) {
            $ok = $wpdb->query($wpdb->prepare(
                'DELETE FROM %i WHERE `id_product` IN ('.implode(',', array_fill(0, count($paquet), '%d')).')',
                array_merge([self::table()], array_map('intval', $paquet))
            ));

            if (false === $ok) {
                return false;
            }
        }

        self::$lues = [];

        return true;
    }

    /**
     * Empreinte de la table — même définition que la plateforme
     * (NotesProduits::empreinteDe, cahier des charges § 4.3) : SHA-256 des
     * lignes « id|nombre|moyenne à deux décimales\n », produits notés
     * seulement, triés par identifiant écrit en chiffres (ordre des chaînes :
     * « 10 » avant « 9 »). Lue par paquets, pour la mémoire d'un mutualisé.
     */
    public static function empreinte(): string
    {
        global $wpdb;

        $h = hash_init('sha256');
        $paquet = 5000;

        for ($debut = 0; ; $debut += $paquet) {
            $lignes = $wpdb->get_results($wpdb->prepare(
                'SELECT `id_product`, `avis_count`, `avis_average` FROM %i
                 WHERE `avis_count` > 0 ORDER BY CAST(`id_product` AS CHAR) ASC
                 LIMIT %d, %d',
                self::table(),
                (int) $debut,
                (int) $paquet
            ), ARRAY_A);

            if (!is_array($lignes)) {
                return '';
            }

            foreach ($lignes as $l) {
                hash_update($h, (string) $l['id_product'].'|'.(int) $l['avis_count'].'|'.number_format((float) $l['avis_average'], 2, '.', '')."\n");
            }

            if (count($lignes) < $paquet) {
                break;
            }
        }

        return hash_final($h);
    }

    /** Vide la table : un autre compte ne doit rien hériter du précédent. */
    public static function oublier(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DELETE FROM %i', self::table()));
        self::$lues = [];
    }

    /**
     * Synchronisation complète, immédiate.
     *
     * ÉCRITURE EN DEUX TEMPS : les lignes ne sont remplacées qu'une fois toutes
     * les pages reçues. Un vidage suivi d'un échec réseau ferait disparaître
     * tous les onglets de la boutique jusqu'au lendemain — l'inverse exact du
     * but recherché.
     *
     * @return bool
     */
    public static function sync()
    {
        $slug = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG, '');

        if ('' === $slug) {
            return false;
        }

        $client = HENRIGR_Api_Client::from_settings();
        $produits = [];
        $complet = false;
        // Budget global : la synchronisation tourne pendant une visite, et
        // vingt-cinq pages à dix secondes chacune bloquaient la page.
        $echeance = microtime(true) + self::BUDGET_SECONDES;

        for ($page = 1; $page <= self::MAX_PAGES; ++$page) {
            if ($page > 1 && microtime(true) >= $echeance) {
                break;
            }

            $reponse = $client->send(
                'GET',
                '/api/v1/public/merchants/'.rawurlencode($slug).'/rated-products?page='.$page
            );

            if (!$reponse->is_success()) {
                return self::echec();
            }

            $donnees = $reponse->data();

            if (!isset($donnees['products']) || !is_array($donnees['products'])) {
                return self::echec();
            }

            foreach ($donnees['products'] as $p) {
                if (!isset($p['id'])) {
                    continue;
                }

                $produits[(string) $p['id']] = [
                    'count' => isset($p['count']) ? (int) $p['count'] : 0,
                    'average' => isset($p['average']) ? (float) $p['average'] : 0.0,
                ];
            }

            if (!isset($donnees['pages']) || $page >= (int) $donnees['pages']) {
                $complet = true;

                break;
            }
        }

        // Incomplet (budget ou plafond de pages atteint) : on ajoute ce qui est
        // arrivé sans rien effacer, et on reprend dans une heure.
        if (!$complet) {
            self::echec();
        }

        $ok = self::remplacer($produits, $complet);

        // Recopie complète réussie : la demande est levée.
        if ($ok && $complet) {
            HENRIGR_Settings::set(HENRIGR_Settings::RATED_RESYNC, '0');
        }

        return $ok;
    }

    /**
     * Un échec ne vaut pas une synchronisation : la date notée AVANT l'appel
     * retardait le nouvel essai de 24 heures. On le ramène à une heure.
     *
     * @return bool toujours false
     */
    private static function echec()
    {
        HENRIGR_Settings::set(HENRIGR_Settings::LAST_RATED_SYNC, (string) (time() - self::SYNC_INTERVAL + self::RETRY_SECONDES));

        return false;
    }

    /**
     * La ligne d'un produit, ou null si absente.
     *
     * Une ligne ne périme pas : si la plateforme est injoignable, la boutique
     * garde ses onglets, dans la limite de HENRIGR_Settings::DUREE_SANS_REPONSE.
     *
     * @param int $product_id
     *
     * @return array|null
     */
    private static function ligne($product_id)
    {
        global $wpdb;

        if (array_key_exists($product_id, self::$lues)) {
            return self::$lues[$product_id];
        }

        $ligne = self::colonne_contenu()
            ? $wpdb->get_row($wpdb->prepare(
                'SELECT `avis_count`, `avis_average`, `contenu` FROM %i WHERE `id_product` = %d',
                self::table(),
                $product_id
            ), ARRAY_A)
            : $wpdb->get_row($wpdb->prepare(
                'SELECT `avis_count`, `avis_average` FROM %i WHERE `id_product` = %d',
                self::table(),
                $product_id
            ), ARRAY_A);

        if (!$ligne) {
            $ligne = null;
        }

        return self::$lues[$product_id] = $ligne;
    }

    /**
     * @param array $produits identifiant => array{count, average}
     *
     * @return bool
     */
    private static function remplacer(array $produits, $complet = true)
    {
        global $wpdb;

        $table = self::table();

        // Les lignes à zéro sont conservées : ce sont les caches négatifs posés
        // par le contrôle unitaire, et les effacer relancerait un appel par
        // produit dès la première visite suivante. Et rien n'est effacé si le
        // catalogue reçu est incomplet : il ôterait des notes sans les remettre.
        if ($complet) {
            $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE `avis_count` > 0', $table));
        }

        if ([] === $produits) {
            return true;
        }

        $avec = [];
        $sans = [];
        $colonne = self::colonne_contenu();

        // Avec l'empreinte de contenu quand elle est connue ; sinon celle déjà
        // gardée reste (recopie par rated-products, qui ne la porte pas).
        // Valeurs à plat, passées à prepare() avec un tuple de marqueurs par
        // produit (1.0.51).
        foreach ($produits as $id => $p) {
            if ($colonne && isset($p['contenu'])) {
                $avec[] = [(int) $id, (int) $p['count'], (float) $p['average'], (string) $p['contenu']];
            } else {
                $sans[] = [(int) $id, (int) $p['count'], (float) $p['average']];
            }
        }

        // Insertion par paquets : une requête de dix mille valeurs dépasse
        // max_allowed_packet chez la plupart des hébergements mutualisés.
        foreach (array_chunk($avec, 500) as $paquet) {
            // Un tuple de marqueurs par produit : Plugin Check ne sait pas les
            // compter, prepare() reçoit bien le même nombre de valeurs.
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $ok = $wpdb->query($wpdb->prepare(
                'INSERT INTO %i (`id_product`,`avis_count`,`avis_average`,`contenu`,`date_upd`) VALUES '
                .implode(',', array_fill(0, count($paquet), '(%d,%d,%f,%s,NOW())'))
                .' ON DUPLICATE KEY UPDATE `avis_count`=VALUES(`avis_count`),'
                .' `avis_average`=VALUES(`avis_average`), `contenu`=VALUES(`contenu`), `date_upd`=NOW()',
                array_merge([$table], ...$paquet)
            ));

            if (false === $ok) {
                return false;
            }
        }

        foreach (array_chunk($sans, 500) as $paquet) {
            // Un tuple de marqueurs par produit : Plugin Check ne sait pas les
            // compter, prepare() reçoit bien le même nombre de valeurs.
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $ok = $wpdb->query($wpdb->prepare(
                'INSERT INTO %i (`id_product`,`avis_count`,`avis_average`,`date_upd`) VALUES '
                .implode(',', array_fill(0, count($paquet), '(%d,%d,%f,NOW())'))
                .' ON DUPLICATE KEY UPDATE `avis_count`=VALUES(`avis_count`),'
                .' `avis_average`=VALUES(`avis_average`), `date_upd`=NOW()',
                array_merge([$table], ...$paquet)
            ));

            if (false === $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param int   $product_id
     * @param int   $nombre
     * @param float $moyenne
     */
    private static function ecrire($product_id, $nombre, $moyenne)
    {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (`id_product`,`avis_count`,`avis_average`,`date_upd`)
                 VALUES (%d,%d,%f,NOW())
                 ON DUPLICATE KEY UPDATE `avis_count`=VALUES(`avis_count`),
                 `avis_average`=VALUES(`avis_average`), `date_upd`=NOW()',
                self::table(),
                $product_id,
                $nombre,
                $moyenne
            )
        );
    }

    /** La table a sa colonne `contenu` (1.0.48). */
    private static function colonne_contenu(): bool
    {
        return '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::PRODUCT_CONTENU, '0');
    }

    /**
     * Empreinte de contenu gardée pour un produit (relais, 1.0.48) ; '' si le
     * produit n'a pas d'avis ou si elle n'est pas encore connue.
     */
    public static function contenu(int $product_id): string
    {
        $ligne = self::ligne($product_id);

        return null !== $ligne && isset($ligne['contenu']) ? (string) $ligne['contenu'] : '';
    }

    /**
     * Empreinte de conformité de la table : la définition de la plateforme
     * (NotesProduits::empreinteContenuDe), lignes « id|contenu ».
     */
    public static function empreinte_contenu(): string
    {
        global $wpdb;

        if (!self::colonne_contenu()) {
            return '';
        }

        $h = hash_init('sha256');
        $paquet = 5000;

        for ($debut = 0; ; $debut += $paquet) {
            $lignes = $wpdb->get_results($wpdb->prepare(
                'SELECT `id_product`, `contenu` FROM %i
                 WHERE `avis_count` > 0 ORDER BY CAST(`id_product` AS CHAR) ASC
                 LIMIT %d, %d',
                self::table(),
                (int) $debut,
                (int) $paquet
            ), ARRAY_A);

            if (!is_array($lignes)) {
                return '';
            }

            foreach ($lignes as $l) {
                hash_update($h, (string) $l['id_product'].'|'.(string) $l['contenu']."\n");
            }

            if (count($lignes) < $paquet) {
                break;
            }
        }

        return hash_final($h);
    }
}
