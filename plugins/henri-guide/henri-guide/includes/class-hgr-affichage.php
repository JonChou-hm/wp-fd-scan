<?php

/**
 * Copie locale des réglages d'affichage, tenue à jour sans le marchand.
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * LES RÉGLAGES VIVENT DANS L'ESPACE MARCHAND, LE PLUGIN EN GARDE UNE COPIE.
 *
 * Une partie de l'affichage se décide côté boutique, avant que la page parte :
 * étoiles sur la fiche et en liste, onglet « Avis », bloc d'accueil et ses
 * couleurs, emplacement de la note, thème de l'encart de confirmation. Le
 * plugin ne peut pas demander ces réglages à chaque page vue ; il en garde une
 * copie (HENRIGR_Settings::DISPLAY_CACHE).
 *
 * Cette copie n'était rafraîchie qu'à l'ouverture de l'écran du plugin : un
 * changement fait dans l'espace marchand restait invisible sur la boutique
 * jusque-là (constaté sur le module PrestaShop le 25/10/2026). Elle est
 * relue toutes les cinq minutes (1.0.41 à 1.0.44), hors de la requête du visiteur dès
 * qu'Action Scheduler est là, et réécrite seulement si elle a changé.
 *
 * DEPUIS LA 1.0.45, UN SEUL APPEL SIGNÉ : /api/v1/cms/affichage. Il rend
 * le design s'il a changé (version différente de celle gardée), la note de
 * la boutique, et les notes produit changées depuis le dernier passage. Le
 * plugin écrit le tout dans la page, et avis.js v2 dessine sans appeler la
 * plateforme (CAHIER_DES_CHARGES_WIDGETS_EN_CACHE.md). Un échec garde tout en
 * place ; au-delà de trois jours sans réponse, plus aucun widget n'est écrit
 * (HENRIGR_Settings::affichage_perime()).
 * ═══════════════════════════════════════════════════════════════════════════
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Affichage
{
    /**
     * ═══════════════════════════════════════════════════════════════════════
     * RYTHME DES APPELS (décision du client, 02/11/2026).
     *
     * Le plugin n'appelle que lorsque la plateforme le lui signale — design
     * enregistré par le marchand, avis en plus ou en moins — et une fois par
     * jour pour le contrôle complet. Les signaux rapprochés sont regroupés :
     * un appel toutes les cinq minutes au plus. Plus vite seulement le temps
     * de la première recopie, et après un échec (nouvel essai dans l'heure).
     * ═══════════════════════════════════════════════════════════════════════
     */
    public const INTERVALLE = 300;
    public const CONTROLE_QUOTIDIEN = 86400;
    public const APRES_ECHEC = 3600;

    /** Délai du premier appel après une mise à jour du plugin, en secondes. */
    public const APRES_MISE_A_JOUR = 60;

    /** Tâche de fond Action Scheduler. */
    public const ASYNC = 'henrigr_async_display';

    public static function register()
    {
        add_action('wp_loaded', [__CLASS__, 'maybe_refresh_on_traffic']);
        add_action(self::ASYNC, [__CLASS__, 'refresh']);
        add_action('rest_api_init', [__CLASS__, 'route_signal']);
        add_action('rest_api_init', ['HENRIGR_Relais', 'route']);
        add_action('rest_api_init', ['HENRIGR_Pairing', 'route_preuve']);
    }

    /**
     * Sur le trafic front, selon intervalle(). L'horodatage est
     * posé AVANT le travail : deux visiteurs simultanés ne relisent pas deux
     * fois.
     */
    public static function maybe_refresh_on_traffic()
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !HENRIGR_Settings::is_paired()) {
            return;
        }

        $dernier = (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_DISPLAY_SYNC, '0');

        if ($dernier > 0 && (time() - $dernier) < self::intervalle()) {
            return;
        }

        HENRIGR_Settings::set(HENRIGR_Settings::LAST_DISPLAY_SYNC, (string) time());

        if (HENRIGR_Queue::en_tache_de_fond(self::ASYNC)) {
            return;
        }

        self::refresh();
    }

    /** Appels enchaînés au plus pour rattraper une longue liste de changements. */
    public const APPELS_MAX = 20;

    /** Temps que ces appels enchaînés peuvent prendre, en secondes. */
    public const BUDGET_SECONDES = 8;

    /** Une comparaison d'empreinte par jour. */
    public const CONTROLE_EMPREINTE = 86400;

    /** L'appel en cours suit un signal reçu : préchargement du relais ensuite. */
    private static bool $signal = false;

    /**
     * Délai avant le prochain appel : cinq minutes si un signal attend ou si
     * la première recopie n'est pas finie, une heure après un échec, un jour
     * sinon.
     */
    public static function intervalle(): int
    {
        // Plugin mis à jour depuis le dernier appel réussi (1.0.49) : rappel
        // dans la minute, sans attendre le signal suivant ni le contrôle du
        // jour. Sinon la boutique resterait jusqu'à 24 h sans les données que
        // la nouvelle version attend (empreintes du relais, constaté sur la
        // PS 1.0.57). Jamais après un échec : le rythme d'échec s'applique.
        if ((string) HENRIGR_Settings::get(HENRIGR_Settings::DISPLAY_VERSION, '') !== HENRIGR_VERSION
            && 0 === (int) HENRIGR_Settings::get(HENRIGR_Settings::DISPLAY_FAIL, '0')) {
            return self::APRES_MISE_A_JOUR;
        }

        if ('1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::SIGNAL_PENDING, '0')
            || '1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_READY, '0')) {
            return self::INTERVALLE;
        }

        return (int) HENRIGR_Settings::get(HENRIGR_Settings::DISPLAY_FAIL, '0') > 0 ? self::APRES_ECHEC : self::CONTROLE_QUOTIDIEN;
    }

    /** Tolérance sur l'horodatage d'un signal de la plateforme, en secondes. */
    public const TOLERANCE_SIGNAL = 300;

    /**
     * Signal de la plateforme : « le design a changé » (1.0.45).
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LE MARCHAND ENREGISTRE, LA BOUTIQUE L'APPREND AUSSITÔT (demande du
     * client, 02/11/2026). La plateforme appelle cette route — annoncée à
     * chaque appel de /cms/affichage — avec un signal signé du secret de la
     * boutique, SANS AUCUN DESIGN DEDANS. Le plugin va alors chercher le
     * nouveau design sur la plateforme, par l'appel signé habituel.
     *
     * Route ouverte à tous (la plateforme n'a pas de compte WordPress) : c'est
     * la signature qui fait foi. Une API REST coupée par une extension de
     * sécurité n'empêche rien : la version du design voyage aussi dans
     * le contrôle quotidien.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public static function route_signal()
    {
        // La plateforme n'a pas de compte WordPress : l'autorisation est la
        // signature HMAC du secret de la boutique, vérifiée ici, avant tout
        // traitement. Sans elle, WordPress refuse la requête.
        register_rest_route('henri-guide/v1', '/design', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'recevoir_signal'],
            'permission_callback' => [__CLASS__, 'signal_autorise'],
        ]);
    }

    /**
     * @param WP_REST_Request $requete
     *
     * @return bool
     */
    public static function signal_autorise($requete)
    {
        return self::signature_valide((string) $requete->get_body(), (string) $requete->get_header('x-timestamp'), (string) $requete->get_header('x-signature'));
    }

    /**
     * Message signé : « signal », horodatage, corps. L'étiquette sépare cette
     * signature de celles des appels du plugin vers la plateforme, faites avec
     * le même secret (EnvoiSignal::message côté plateforme).
     */
    public static function signature_valide(string $corps, string $horodatage, string $signature): bool
    {
        $secret = (string) HENRIGR_Settings::get(HENRIGR_Settings::API_SECRET);

        return '' !== $secret && ctype_digit($horodatage) && strlen($horodatage) <= 12
            && abs(time() - (int) $horodatage) <= self::TOLERANCE_SIGNAL
            && hash_equals('sha256='.hash_hmac('sha256', "signal\n".$horodatage."\n".$corps, $secret), $signature);
    }

    /**
     * @param WP_REST_Request $requete
     *
     * @return WP_REST_Response
     */
    public static function recevoir_signal($requete)
    {
        $code = self::code_signal((string) $requete->get_body(), (string) $requete->get_header('x-timestamp'), (string) $requete->get_header('x-signature'));

        return new WP_REST_Response(['ok' => $code < 300], $code);
    }

    /**
     * @return int 200 relu, 202 reçu (regroupé avec le précédent, ou appel en
     *             échec), 400 corps inconnu, 413 corps trop gros, 401 signature
     *             refusée
     */
    public static function code_signal(string $corps, string $horodatage, string $signature): int
    {
        // Les deux seuls corps que la plateforme envoie, à l'octet près :
        // aucun autre format n'est lu, même correctement signé.
        if (!in_array($corps, ['{"evenement":"design"}', '{"evenement":"avis"}'], true)) {
            return strlen($corps) > 1024 ? 413 : 400;
        }

        if (!self::signature_valide($corps, $horodatage, $signature)) {
            return 401;
        }

        // LE DESIGN PART AUSSITÔT, SEULS LES AVIS SONT REGROUPÉS (1.0.46,
        // décision du client) : le marchand qui règle ses couleurs doit voir
        // chaque enregistrement sur sa boutique. Les cinq minutes servent à
        // limiter les appels des boutiques en rafale d'avis, pas à retarder le
        // marchand. Un signal « design » rejoué (horodatage déjà vu) est
        // regroupé comme un avis : il ne peut pas faire appeler la plateforme
        // en boucle.
        $design = '{"evenement":"design"}' === $corps
            && (int) $horodatage > (int) HENRIGR_Settings::get(HENRIGR_Settings::SIGNAL_DESIGN_TS, '0');

        if (!$design && (time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_DISPLAY_SYNC, '0')) < self::INTERVALLE) {
            HENRIGR_Settings::set(HENRIGR_Settings::SIGNAL_PENDING, '1');

            return 202;
        }

        if ($design) {
            HENRIGR_Settings::set(HENRIGR_Settings::SIGNAL_DESIGN_TS, (string) (int) $horodatage);
        }

        HENRIGR_Settings::set(HENRIGR_Settings::LAST_DISPLAY_SYNC, (string) time());
        self::$signal = true;

        // La plateforme n'attend pas le préchargement : il continue même si
        // elle a raccroché.
        ignore_user_abort(true);

        return self::refresh() ? 200 : 202;
    }

    /** Adresse du signal, annoncée à la plateforme ; vide si elle n'est pas en HTTPS. */
    public static function url_retour(): string
    {
        $url = function_exists('rest_url') ? (string) rest_url('henri-guide/v1/design') : '';

        return 0 === strpos($url, 'https://') ? $url : '';
    }

    /**
     * Relit l'état d'affichage : l'appel, puis autant d'appels que nécessaire
     * pour vider la liste des changements (2 000 par réponse), dans la limite
     * du budget.
     *
     * @return bool vrai si un appel a réussi
     */
    public static function refresh()
    {
        $signal = '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::SIGNAL_PENDING, '0') || self::$signal;
        self::$signal = false;
        HENRIGR_Diagnostic::debut();
        self::$change = false;
        $ok = self::appeler();

        // Ce que le plugin écrit dans les pages vient de changer (1.0.60) :
        // les pages gardées par une extension de cache montreraient l'ancien
        // design ou l'ancienne note jusqu'à leur expiration.
        if (self::$change) {
            self::vider_cache_pages();
        }

        // Le contrôle de conformité a trouvé une différence : même suite.
        $signal = $signal || self::$signal;
        self::$signal = false;

        if ($ok) {
            HENRIGR_Settings::set(HENRIGR_Settings::SIGNAL_PENDING, '0');
            HENRIGR_Settings::set(HENRIGR_Settings::DISPLAY_FAIL, '');

            if (!HENRIGR_Diagnostic::notee_ce_passage()) {
                HENRIGR_Diagnostic::effacer();
            }

            // Relais (1.0.48) : après un signal, ce qui était déjà affiché et
            // vient de changer est retéléchargé aussitôt.
            if ($signal) {
                HENRIGR_Relais::rafraichir();
            }

            // Relais (1.0.48) : ménage une fois par jour ; colonne `contenu`
            // reprise si la mise à jour ne l'a pas posée.
            if ((time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_RELAIS_PURGE, '0')) >= self::CONTROLE_QUOTIDIEN) {
                HENRIGR_Settings::set(HENRIGR_Settings::LAST_RELAIS_PURGE, (string) time());

                // Jamais bloquant : sans la colonne, tout fonctionne comme en
                // 1.0.47, et l'essai recommence le lendemain.
                if ('1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::PRODUCT_CONTENU, '0')) {
                    try {
                        HENRIGR_Rated_Products::install();
                    } catch (\Throwable $e) {
                    }
                }

                HENRIGR_Relais::purger();
            }
        } elseif ((int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_DISPLAY_OK, '0') >= 0 && 0 === (int) HENRIGR_Settings::get(HENRIGR_Settings::DISPLAY_FAIL, '0')) {
            HENRIGR_Settings::set(HENRIGR_Settings::DISPLAY_FAIL, (string) time());
        }

        return $ok;
    }

    private static function appeler(): bool
    {
        try {
            if ('' === (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG)) {
                return false;
            }

            $client = HENRIGR_Api_Client::from_settings();
            $echeance = microtime(true) + self::BUDGET_SECONDES;
            $retour = self::url_retour();

            for ($appel = 1; $appel <= self::APPELS_MAX; ++$appel) {
                $reponse = $client->send(
                    'GET',
                    '/api/v1/cms/affichage?design='.rawurlencode((string) HENRIGR_Settings::get(HENRIGR_Settings::DESIGN_VERSION, ''))
                    .'&curseur='.(int) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_CURSOR, '0')
                    .('' !== $retour ? '&retour='.rawurlencode($retour) : '')
                    .(1 === $appel ? HENRIGR_Diagnostic::parametre() : ''),
                    null,
                    HENRIGR_Api_Client::TIMEOUT_FRONT
                );

                // Compte en attente, suspendu ou fermé : rien ne s'affiche plus.
                if (410 === $reponse->status()) {
                    HENRIGR_Settings::set(HENRIGR_Settings::LAST_DISPLAY_OK, '-1');
                    HENRIGR_Settings::set(HENRIGR_Settings::DISPLAY_VERSION, HENRIGR_VERSION);

                    return false;
                }

                $donnees = $reponse->is_success() ? $reponse->data() : [];

                if (!isset($donnees['design']['version'], $donnees['boutique']['score'], $donnees['produits'])) {
                    if (1 === $appel) {
                        HENRIGR_Diagnostic::noter('reponse', 'HTTP '.$reponse->status().', réponse incomplète ou illisible');
                    }

                    return $appel > 1;
                }

                if (!self::retenir_design($donnees['design'])) {
                    HENRIGR_Diagnostic::noter('design', 'réglages d\'affichage non enregistrés '.HENRIGR_Diagnostic::erreur_sql());

                    return $appel > 1;
                }

                if (!self::retenir_note($donnees['boutique'])) {
                    HENRIGR_Diagnostic::noter('note', 'note de la boutique non enregistrée '.HENRIGR_Diagnostic::erreur_sql());

                    return $appel > 1;
                }

                HENRIGR_Settings::set(HENRIGR_Settings::LAST_DISPLAY_OK, (string) time());
                HENRIGR_Settings::set(HENRIGR_Settings::DISPLAY_VERSION, HENRIGR_VERSION);
                self::retenir_contenus($donnees['contenus'] ?? null);

                // LES NOTES PRODUIT NE DÉCIDENT JAMAIS DE L'AFFICHAGE (1.0.58) :
                // design et note de la boutique sont gardés. Une erreur ici est
                // notée, et l'appel compte comme réussi — sinon l'échec en cours
                // ne s'effacerait jamais et tout s'éteindrait au bout de trois
                // jours (constaté sur PrestaShop, 27/11/2026).
                try {
                    $suite = self::retenir_produits($donnees['produits']);
                } catch (\Throwable $e) {
                    HENRIGR_Diagnostic::noter('notes', HENRIGR_Diagnostic::exception($e));
                    $suite = false;
                }

                if (!$suite || microtime(true) > $echeance) {
                    return true;
                }
            }

            return true;
        } catch (Throwable $e) {
            // Tout ce qui est gardé reste valable ; l'essai suivant rattrapera.
            HENRIGR_Diagnostic::noter('affichage', HENRIGR_Diagnostic::exception($e));

            return false;
        }
    }

    /** @var bool les données écrites dans les pages ont changé pendant ce passage */
    private static $change = false;

    /**
     * VIDE LE CACHE DE PAGES DES EXTENSIONS DE CACHE (1.0.60, constat du banc).
     *
     * Le plugin écrit design, note de la boutique et notes produit DANS la
     * page. Une page mise en cache avant un changement fait sur Henri Guide
     * restait servie telle quelle (WP Super Cache : 30 minutes par défaut) :
     * étoiles absentes alors que l'avis était publié. Appelé seulement quand
     * ces données changent, jamais à chaque appel ; chaque extension par sa
     * propre fonction publique, si elle est là. Ne lève jamais.
     */
    public static function vider_cache_pages(): void
    {
        try {
            if (function_exists('wp_cache_clear_cache')) {
                wp_cache_clear_cache(); // WP Super Cache
            }

            if (function_exists('rocket_clean_domain')) {
                rocket_clean_domain(); // WP Rocket
            }

            if (has_action('litespeed_purge_all')) {
                do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- action publique de LiteSpeed Cache
            }

            if (function_exists('w3tc_flush_posts')) {
                w3tc_flush_posts(); // W3 Total Cache : pages seulement
            }

            if (function_exists('wpfc_clear_all_cache')) {
                wpfc_clear_all_cache(); // WP Fastest Cache
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * Le design : remplacé seulement s'il est envoyé (version changée) et
     * complet. Une version annoncée sans contenu ne peut être que celle déjà
     * gardée ; sinon, la version est oubliée pour que le prochain appel
     * redemande le contenu.
     *
     * @param array<string, mixed> $design
     */
    private static function retenir_design(array $design): bool
    {
        $version = (string) $design['version'];

        if (!isset($design['contenu']) || !is_array($design['contenu'])) {
            if ($version !== (string) HENRIGR_Settings::get(HENRIGR_Settings::DESIGN_VERSION, '')) {
                HENRIGR_Settings::set(HENRIGR_Settings::DESIGN_VERSION, '');
            }

            return true;
        }

        $contenu = $design['contenu'];

        if (!isset($contenu['display']) || !is_array($contenu['display']) || !self::valide($contenu['display'])) {
            return false;
        }

        HENRIGR_Settings::set(HENRIGR_Settings::DESIGN, $contenu);
        self::$change = true;
        self::retenir($contenu['display']);
        HENRIGR_Settings::set(HENRIGR_Settings::DESIGN_VERSION, $version);

        return true;
    }

    /**
     * Un jeu de réglages complet : sans les interrupteurs et le seuil, une
     * réponse tronquée ne remplace jamais une copie valide.
     *
     * @param array<string, mixed> $reglages
     */
    private static function valide(array $reglages): bool
    {
        foreach (['etoiles_fiche', 'etoiles_vignettes', 'onglet_avis', 'bloc_accueil'] as $cle) {
            if (!array_key_exists($cle, $reglages) || !is_bool($reglages[$cle])) {
                return false;
            }
        }

        return isset($reglages['seuil_avis']) && is_int($reglages['seuil_avis']) && $reglages['seuil_avis'] >= 1;
    }

    /**
     * Empreintes de contenu (relais, 1.0.48) : celle de la boutique, dont
     * dépend tout ce qui montre la boutique entière, et celle de conformité.
     *
     * @param mixed $contenus
     */
    private static function retenir_contenus($contenus): void
    {
        foreach (['boutique' => HENRIGR_Settings::CONTENUS_BOUTIQUE, 'empreinte' => HENRIGR_Settings::CONTENUS_EMPREINTE] as $cle => $reglage) {
            $v = is_array($contenus) && isset($contenus[$cle]) && is_string($contenus[$cle]) ? $contenus[$cle] : '';

            if (1 === preg_match('/^[0-9a-f]{0,64}$/D', $v) && $v !== (string) HENRIGR_Settings::get($reglage)) {
                HENRIGR_Settings::set($reglage, $v);
            }
        }
    }

    /**
     * @param mixed $boutique
     */
    private static function retenir_note($boutique): bool
    {
        if (!is_array($boutique) || !isset($boutique['score']['count'])) {
            return false;
        }

        if (get_option(HENRIGR_Settings::SHOP_SCORE, []) !== $boutique) {
            HENRIGR_Settings::set(HENRIGR_Settings::SHOP_SCORE, $boutique);
            self::$change = true;
        }

        return true;
    }

    /**
     * Notes produit changées, puis comparaison quotidienne des empreintes.
     *
     * @param mixed $produits
     *
     * @return bool vrai s'il reste des changements à demander tout de suite
     */
    private static function retenir_produits($produits): bool
    {
        if (!is_array($produits)) {
            return false;
        }

        $affiches = !empty($produits['affiches']);
        HENRIGR_Settings::set(HENRIGR_Settings::NOTES_SHOWN, $affiches ? '1' : '0');

        // Formule sans avis produit : rien n'est envoyé, la table reste telle
        // quelle jusqu'au retour en formule payante. L'état est pourtant
        // connu — aucune note à montrer — : sans NOTES_READY, la boutique
        // rappellerait toutes les cinq minutes et laisserait le script
        // chercher sur chaque fiche une note qui n'existe pas (constat du
        // banc, 02/11/2026).
        if (!$affiches) {
            HENRIGR_Settings::set(HENRIGR_Settings::NOTES_READY, '1');

            return false;
        }

        $curseur = (string) (int) ($produits['curseur'] ?? 0);

        if (!empty($produits['resynchroniser'])) {
            HENRIGR_Settings::set(HENRIGR_Settings::NOTES_CURSOR, $curseur);
            self::demander_recopie();

            return false;
        }

        $changements = isset($produits['changements']) && is_array($produits['changements']) ? $produits['changements'] : [];

        if ([] !== $changements) {
            self::$change = true;
        }

        if (!HENRIGR_Rated_Products::appliquer($changements)) {
            // Table réparée (dbDelta) puis un second essai (1.0.58).
            $erreur = HENRIGR_Diagnostic::erreur_sql();
            $repare = false;

            try {
                HENRIGR_Rated_Products::install();
                $repare = true;
            } catch (\Throwable $e) {
                $erreur .= ' | réparation : '.HENRIGR_Diagnostic::exception($e);
            }

            if (!$repare || !HENRIGR_Rated_Products::appliquer($changements)) {
                HENRIGR_Diagnostic::noter('notes', 'écriture des notes produit refusée : '.$erreur
                    .($repare ? ' | après réparation : '.HENRIGR_Diagnostic::erreur_sql() : ''));

                return false;
            }
        }

        HENRIGR_Settings::set(HENRIGR_Settings::NOTES_CURSOR, $curseur);

        if (!empty($produits['plein'])) {
            return true;
        }

        // À jour : la table est complète, les décisions d'affichage peuvent
        // s'y fier.
        HENRIGR_Settings::set(HENRIGR_Settings::NOTES_READY, '1');

        $empreinte = (string) ($produits['empreinte'] ?? '');

        if ('' !== $empreinte && '1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::RATED_RESYNC, '0')
            && (time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_NOTES_CHECK, '0')) >= self::CONTROLE_EMPREINTE) {
            HENRIGR_Settings::set(HENRIGR_Settings::LAST_NOTES_CHECK, (string) time());

            if (HENRIGR_Rated_Products::empreinte() !== $empreinte) {
                self::demander_recopie();
            }

            // CONTRÔLE DE CONFORMITÉ DES CONTENUS (1.0.48) : une empreinte
            // pour toute la table. Égale : rien ne bouge. Différente : le
            // curseur repart de 0 et toutes les lignes sont relues, sans rien
            // vider ; les copies du relais des produits qui diffèrent
            // deviennent périmées d'elles-mêmes.
            $attendue = (string) HENRIGR_Settings::get(HENRIGR_Settings::CONTENUS_EMPREINTE, '');

            if ('' !== $attendue && '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::PRODUCT_CONTENU, '0')
                && HENRIGR_Rated_Products::empreinte_contenu() !== $attendue) {
                HENRIGR_Settings::set(HENRIGR_Settings::NOTES_CURSOR, '0');
                self::$signal = true;

                return true;
            }
        }

        return false;
    }

    /** Recopie complète au prochain passage quotidien, aussitôt (HENRIGR_Rated_Products::daily). */
    private static function demander_recopie(): void
    {
        HENRIGR_Settings::set(HENRIGR_Settings::RATED_RESYNC, '1');
        HENRIGR_Settings::set(HENRIGR_Settings::LAST_RATED_SYNC, '');
    }

    /**
     * Enregistre la copie, seulement si elle diffère de celle en place.
     *
     * @param array<string, mixed> $reglages
     *
     * @return bool vrai si la copie a changé
     */
    public static function retenir(array $reglages)
    {
        if (get_option(HENRIGR_Settings::DISPLAY_CACHE, []) === $reglages) {
            return false;
        }

        HENRIGR_Settings::set(HENRIGR_Settings::DISPLAY_CACHE, $reglages);

        return true;
    }
}
