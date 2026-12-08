<?php

/**
 * Décide si une commande doit partir, et l'envoie.
 *
 * TOUT PASSE PAR LA FILE, MÊME QUAND LE RÉSEAU VA BIEN. Le hook écrit d'abord
 * en base, puis tente un envoi non bloquant. Si cet envoi aboutit, la ligne
 * sera quand même reprise par la purge — et l'API répondra « doublon », que la
 * file traite comme un succès. C'est un aller-retour de plus dans le cas
 * nominal, en échange de la garantie qu'aucune commande ne se perd. Le
 * compromis inverse — envoyer sans filet et n'écrire qu'en cas d'échec — perd
 * toutes les commandes des quelques secondes où le serveur redémarre, sans que
 * personne ne le sache.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Orders
{
    /**
     * Branche la collecte.
     *
     * `woocommerce_order_status_changed` : LE hook de cycle de vie des
     * commandes WooCommerce. Il tire à CHAQUE transition d'état, quel que soit
     * le chemin — validation du paiement, clic dans l'admin, appel de l'API
     * REST, extension de transport qui marque « expédiée ». C'est ce qui le
     * rend préférable aux hooks ciblés (`woocommerce_order_status_completed`,
     * etc.) : un seul branchement couvre tous les états déclencheurs présents
     * et futurs, y compris les états personnalisés ajoutés par d'autres
     * extensions. Là où PrestaShop obligeait à écouter deux hooks redondants
     * pour ne rien rater, WooCommerce centralise — on n'en écoute qu'un.
     *
     * Signature : ($order_id, $ancien_état, $nouvel_état, $order), les états
     * en slugs SANS le préfixe « wc- ».
     */
    public static function register()
    {
        add_action('woocommerce_order_status_changed', [__CLASS__, 'on_status_changed'], 10, 4);
        add_action('woocommerce_before_order_object_save', [__CLASS__, 'noter_email']);
        add_action('woocommerce_update_order', [__CLASS__, 'renvoyer_si_email']);
    }

    /** @var array<int, bool> commandes dont l'e-mail change dans l'enregistrement en cours */
    private static $emails = [];

    /**
     * ═══════════════════════════════════════════════════════════════════════
     * E-MAIL DU CLIENT CORRIGÉ DANS LA BOUTIQUE (1.0.56, demande du client).
     *
     * Une cliente se trompe d'adresse ; le marchand la corrige dans la
     * commande. Sans cela, la plateforme gardait l'adresse fausse, et la
     * demande d'avis partait vers elle pour rebondir. La commande déjà
     * transmise est renvoyée avec la nouvelle adresse ; la plateforme la
     * retient tant qu'aucune demande n'est partie.
     *
     * Noté AVANT l'enregistrement (seul moment où WooCommerce dit ce qui
     * change), renvoyé APRÈS. Jamais d'erreur remontée : on est au milieu de
     * l'enregistrement d'une commande.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param WC_Order $order
     */
    public static function noter_email($order)
    {
        try {
            if ($order instanceof WC_Order && $order->get_id() > 0) {
                $changes = $order->get_changes();

                if (isset($changes['billing']['email'])) {
                    self::$emails[(int) $order->get_id()] = true;
                }
            }
        } catch (Throwable $e) {
            // Rien : l'enregistrement de la commande passe avant tout.
        }
    }

    /**
     * @param int $order_id
     */
    public static function renvoyer_si_email($order_id)
    {
        $order_id = (int) $order_id;

        if (empty(self::$emails[$order_id])) {
            return;
        }

        unset(self::$emails[$order_id]);

        try {
            self::renvoyer_apres_correction($order_id);
        } catch (Throwable $e) {
            // Volontairement silencieux : le diagnostic vit dans la file.
        }
    }

    /**
     * Renvoie une commande déjà transmise, avec l'adresse du client telle
     * qu'elle est maintenant. Une commande jamais transmise n'a rien à
     * corriger : elle partira d'elle-même avec la bonne adresse.
     *
     * @return bool vrai si la commande a été mise en file
     */
    public static function renvoyer_apres_correction($order_id)
    {
        if (!HENRIGR_Settings::is_paired()) {
            return false;
        }

        $order = wc_get_order((int) $order_id);

        if (!$order instanceof WC_Order) {
            return false;
        }

        $shop_id = HENRIGR_Settings::shop_id();
        $id = (string) $order->get_id();
        $declenchee = HENRIGR_Queue::is_queued($shop_id, $id);

        if (!$declenchee && !HENRIGR_Queue::is_queued($shop_id, $id.'#creation')) {
            return false;
        }

        $email = strtolower(trim((string) $order->get_billing_email()));

        if ('' === $email) {
            return false;
        }

        // Une ligne par adresse : la même correction enregistrée deux fois
        // ne part qu'une fois.
        $cle = $id.'#email-'.substr(md5($email), 0, 12);

        if (HENRIGR_Queue::is_queued($shop_id, $cle)) {
            return false;
        }

        $statut = (string) $order->get_status();
        $payload = (new HENRIGR_Payload())->build($order, 'email_corrige', $statut, self::status_label($statut));

        if (null === $payload) {
            return false;
        }

        // Pas encore au statut déclencheur : la commande reste en attente, et
        // le déclencheur emportera l'adresse corrigée. Jamais de déclenchement
        // par une simple correction d'adresse.
        if (!$declenchee) {
            $payload['await_trigger'] = true;
        }

        if (!HENRIGR_Queue::push($shop_id, $cle, $payload)) {
            return false;
        }

        HENRIGR_Api_Client::from_settings()->fire_and_forget(HENRIGR_Queue::ENDPOINT, $payload);

        return true;
    }

    /**
     * Traite un changement d'état de commande.
     *
     * ENVELOPPÉ DANS UN TRY/CATCH : ce hook s'exécute au milieu du tunnel de
     * paiement (la validation d'un paiement passe la commande en
     * « processing »). Une erreur ici casserait l'encaissement — la seule
     * chose qu'un marchand ne pardonne jamais.
     *
     * @param int      $order_id
     * @param string   $old_status slug sans préfixe, inutilisé mais imposé par la signature
     * @param string   $new_status slug sans préfixe
     * @param WC_Order $order
     */
    public static function on_status_changed($order_id, $old_status, $new_status, $order)
    {
        try {
            self::collect($order_id, (string) $new_status, $order, 'woocommerce_order_status_changed');
        } catch (Throwable $e) {
            // Volontairement silencieux : le diagnostic vit dans la file.
        }
    }

    /**
     * @param int           $order_id
     * @param string        $new_status
     * @param WC_Order|null $order
     * @param string        $trigger
     *
     * @return bool vrai si la commande a été mise en file
     */
    public static function collect($order_id, $new_status, $order, $trigger)
    {
        if (!HENRIGR_Settings::is_paired()) {
            return false;
        }

        if (!$order instanceof WC_Order) {
            $order = wc_get_order((int) $order_id);
        }

        // wc_get_order renvoie aussi les remboursements (WC_Order_Refund) :
        // un remboursement n'est pas une expérience d'achat à solliciter.
        if (!$order instanceof WC_Order) {
            return false;
        }

        $builder = new HENRIGR_Payload();
        $label = self::status_label($new_status);
        $mise_en_file = false;

        // Déclencheur réglé dans l'espace marchand (1.0.59) : le plugin ne
        // décide plus. La commande part à sa création (await_trigger), chaque
        // changement de statut part aussi, et Henri Guide déclenche.
        if (!HENRIGR_Settings::declencheur_sur_plateforme() && in_array($new_status, HENRIGR_Settings::trigger_states(), true)) {
            $mise_en_file = self::enqueue($order, (string) $order->get_id(), $builder, $trigger, $new_status, $label, false);
        } elseif ('' !== (string) $new_status && !in_array((string) $new_status, HENRIGR_Survey::NOT_A_PURCHASE, true)) {
            // La commande dès sa création (1.0.37) : envoyée une fois, « en
            // attente du déclencheur ». La plateforme connaît le client et ses
            // achats sans rien préparer ni décompter ; l'envoi du statut
            // déclencheur, ci-dessus, démarre le compte à rebours. Clé de file
            // distincte, pour que cet envoi-là ne soit pas pris pour un doublon.
            self::enqueue($order, $order->get_id().'#creation', $builder, $trigger, $new_status, $label, true);
        }

        // Sondage d'attribution : la commande part dès le premier statut
        // d'achat, AVANT son changement de statut ci-dessous. Inerte tant que
        // le service n'est pas ouvert pour ce compte.
        HENRIGR_Survey::collect($order, (string) $new_status, $trigger);

        // ═══════════════════════════════════════════════════════════════
        // CHAQUE CHANGEMENT DE STATUT PART AUSSI, DÉCLENCHEUR OU NON.
        //
        // APRÈS la commande, et c'est voulu : la file part dans l'ordre
        // d'insertion, la plateforme connaît donc la commande quand le
        // statut arrive. Un même changement signalé deux fois ne produit
        // qu'une ligne ; un retour à un état déjà connu (A → B → A) en produit
        // bien une : voir HENRIGR_Queue::push_status().
        // ═══════════════════════════════════════════════════════════════
        if ('' !== (string) $new_status) {
            $statut = $builder->status_event($order, $new_status, $label);

            if (HENRIGR_Queue::push_status(HENRIGR_Settings::shop_id(), (string) $order->get_id(), (string) $new_status, $statut)) {
                HENRIGR_Api_Client::from_settings()->fire_and_forget(HENRIGR_Queue::STATUS_ENDPOINT, HENRIGR_Queue::without_routing($statut));
            }
        }

        return $mise_en_file;
    }

    /**
     * Construit la charge utile et la met en file, puis tente l'envoi.
     *
     * RIEN N'EST CONSTRUIT POUR UNE COMMANDE DÉJÀ EN FILE. Chaque statut non
     * déclencheur repasse ici : construire la charge (client, adresses,
     * articles, dates) pour la voir refusée en doublon coûtait plusieurs
     * requêtes à chaque transition. Un SELECT tranche d'abord ; la contrainte
     * d'unicité de la file reste le juge si deux requêtes se croisent.
     *
     * L'INSERT avant l'envoi, toujours : si le processus meurt entre les deux,
     * la commande est en file et partira. Dans l'ordre inverse, elle serait
     * perdue.
     *
     * @param WC_Order    $order
     * @param string      $key        clé dans la file
     * @param HENRIGR_Payload $builder
     * @param string      $trigger
     * @param string      $status     slug sans préfixe
     * @param string      $label
     * @param bool        $awaiting   commande reçue à sa création, déclencheur pas atteint
     *
     * @return bool vrai si la commande a été mise en file
     */
    private static function enqueue(WC_Order $order, $key, HENRIGR_Payload $builder, $trigger, $status, $label, $awaiting)
    {
        $shop_id = HENRIGR_Settings::shop_id();

        if (HENRIGR_Queue::is_queued($shop_id, $key)) {
            return false;
        }

        $payload = $builder->build($order, $trigger, $status, $label);

        if (null === $payload) {
            return false;
        }

        if ($awaiting) {
            $payload['await_trigger'] = true;
        }

        if (!HENRIGR_Queue::push($shop_id, $key, $payload)) {
            return false;
        }

        HENRIGR_Api_Client::from_settings()->fire_and_forget(HENRIGR_Queue::ENDPOINT, $payload);

        return true;
    }

    /**
     * Libellé lisible d'un état, dans la langue de la boutique.
     *
     * @param string $slug sans préfixe « wc- »
     *
     * @return string
     */
    public static function status_label($slug)
    {
        // wc_get_order_status_name attend indifféremment « completed » ou
        // « wc-completed » et renvoie le libellé traduit (« Terminée »). Pour
        // un état inconnu, elle renvoie le slug tel quel — acceptable comme
        // libellé de dernier recours.
        if (function_exists('wc_get_order_status_name')) {
            return (string) wc_get_order_status_name($slug);
        }

        return (string) $slug;
    }

    /**
     * Import rétroactif des commandes déjà passées.
     *
     * LA FENÊTRE EST BORNÉE, ET CE N'EST PAS NÉGOCIABLE. Reprendre trois ans
     * d'historique enverrait des milliers d'invitations vers des adresses
     * périmées ; les rejets qui en résultent dégradent la délivrabilité de
     * TOUS les marchands, l'expédition étant mutualisée. L'API refuse
     * d'ailleurs elle-même les commandes trop anciennes — mais mieux vaut ne
     * pas les envoyer que de remplir la file de refus.
     *
     * FILE SEULEMENT, PAS D'ENVOI DIRECT : cinq cents commandes partiront au
     * rythme des purges, lissées dans le temps, au lieu de marteler l'API en
     * une seule requête d'admin qui expirerait de toute façon.
     *
     * @param int $days  fenêtre en jours, bornée par l'appelant à 30
     * @param int $limit nombre maximal de commandes reprises
     *
     * @return array{found: int, queued: int}
     */
    public static function import($days, $limit)
    {
        // Les statuts cochés dans l'espace marchand, relus à l'instant (1.0.59).
        HENRIGR_Statuts::sync();

        // wc_get_orders et non une requête SQL sur wp_posts : c'est l'API qui
        // fonctionne à l'identique avec ou sans HPOS. Une requête directe sur
        // wp_posts renverrait zéro commande sur une boutique HPOS.
        // ═══════════════════════════════════════════════════════════════════
        // ON COMPTE DEPUIS L'ACHÈVEMENT, PAS DEPUIS LA COMMANDE.
        //
        // Le filtre portait sur `date_created` : ce bouton sert pourtant à
        // rattraper des commandes ANCIENNES achevées récemment — retour de
        // congés, rupture de stock, précommande. Une boutique fermée un mois
        // et qui expédie tout au retour ne retrouvait rien : ses commandes
        // tombaient hors de la fenêtre alors que les colis arrivaient.
        //
        // `date_completed` est posée par WooCommerce au passage en « terminée »,
        // c'est-à-dire au moment choisi comme déclencheur.
        //
        // LE STATUT RESTE FILTRÉ EN PLUS : une commande achevée puis remboursée
        // ne doit pas être sollicitée.
        // ═══════════════════════════════════════════════════════════════════
        $depuis = time() - ((int) $days * DAY_IN_SECONDS);

        $orders = wc_get_orders([
            'limit' => (int) $limit,
            'status' => HENRIGR_Settings::trigger_states(),
            'date_completed' => '>'.$depuis,
            'orderby' => 'date',
            'order' => 'DESC',
            'type' => 'shop_order',
        ]);

        // REPLI SUR LA DATE DE CRÉATION SI RIEN NE SORT. Un statut déclencheur
        // personnalisé — « expédiée », « retirée en boutique » — ne renseigne
        // pas `date_completed` : le filtre ne renverrait alors jamais rien, et
        // le marchand conclurait que la reprise ne marche pas.
        if (!is_array($orders) || [] === $orders) {
            $orders = wc_get_orders([
                'limit' => (int) $limit,
                'status' => HENRIGR_Settings::trigger_states(),
                'date_created' => '>'.$depuis,
                'orderby' => 'date',
                'order' => 'DESC',
                'type' => 'shop_order',
            ]);
        }

        if (!is_array($orders) || [] === $orders) {
            return ['found' => 0, 'queued' => 0];
        }

        $builder = new HENRIGR_Payload();
        $queued = 0;

        foreach ($orders as $order) {
            if (!$order instanceof WC_Order) {
                continue;
            }

            $status = (string) $order->get_status();
            $payload = $builder->build($order, 'import', $status, self::status_label($status));

            if (null === $payload) {
                continue;
            }

            if (HENRIGR_Queue::push(HENRIGR_Settings::shop_id(), (string) $order->get_id(), $payload)) {
                ++$queued;
            }
        }

        return ['found' => count($orders), 'queued' => $queued];
    }
}
