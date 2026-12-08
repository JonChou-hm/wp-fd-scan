<?php

/**
 * Sondage d'attribution post-achat (« Comment nous avez-vous connu ? »).
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * UN SERVICE À PART, RÉSERVÉ AUX COMPTES PAYANTS, OUVERT PAR LA PLATEFORME.
 *
 * Tout ce fichier dort tant que /cms/me ne répond pas `survey.enabled = true`
 * (voir HENRIGR_Settings::survey_enabled()). Il fait alors deux choses :
 *
 *  1. transmettre chaque commande dès l'achat — montant, client nouveau ou
 *     fidèle, codes promo, attribution mesurée par WooCommerce — puis de
 *     nouveau à chaque remboursement ;
 *  2. poser sur la page de confirmation un élément <avis-sondage> porteur d'un
 *     jeton signé. Le script servi depuis notre domaine le rend, comme tous
 *     les autres blocs : les questions, leur affichage et leurs évolutions ne
 *     demanderont jamais de mise à jour de l'extension.
 *
 * Rien de tout cela ne touche à la collecte d'avis : autre route, autre table,
 * autre finalité.
 * ═══════════════════════════════════════════════════════════════════════════
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Survey
{
    /** Version du format de jeton, identique côté plateforme. */
    public const TOKEN_VERSION = 1;

    /**
     * Durée de vie du jeton : sept jours, le maximum que la plateforme accepte.
     * Assez pour un client qui rouvre sa page de confirmation le lendemain.
     */
    public const TOKEN_TTL = 604800;

    /** Statuts qui ne sont pas un achat : on n'en transmet rien au sondage. */
    public const NOT_A_PURCHASE = ['pending', 'failed', 'cancelled', 'checkout-draft', 'draft'];

    /** @var bool La page de confirmation peut tirer le hook deux fois. */
    private static $rendered = false;

    public static function register()
    {
        // EN HAUT DE LA PAGE DE CONFIRMATION (1.0.55), juste sous le
        // remerciement et le résumé de la commande, avant son détail : en bas
        // de page, le client ne le voyait pas. Ordre du site : le sondage
        // d'abord, puis l'encart qui annonce l'invitation à donner son avis.
        //
        // Thème en blocs : après le bloc « Résumé de la commande ». Éprouvé au
        // banc sur Twenty Twenty-Five (05/11/2026).
        add_filter('render_block_woocommerce/order-confirmation-summary', [__CLASS__, 'after_summary_block']);

        // Thème classique : priorité 5, avant le détail de la commande que
        // WooCommerce accroche en priorité 10. Reste aussi la roue de secours
        // d'un thème en blocs sans bloc résumé : son bloc « Informations
        // complémentaires » tire ce même hook. Jamais deux fois : $rendered.
        add_action('woocommerce_thankyou', [__CLASS__, 'render'], 5);

        // Un remboursement, total ou partiel, change le chiffre d'affaires de
        // la commande : on la retransmet, montant remboursé compris.
        add_action('woocommerce_order_refunded', [__CLASS__, 'on_refund'], 10, 2);
    }

    /**
     * Recopie l'interrupteur depuis une réponse de /cms/me.
     *
     * Absent de la réponse = fermé : une plateforme plus ancienne, ou une
     * réponse tronquée, ne doit jamais ouvrir le service par défaut.
     *
     * @param array<string, mixed> $data
     */
    public static function remember(array $data)
    {
        $ouvert = isset($data['survey']) && is_array($data['survey']) && !empty($data['survey']['enabled']);
        $avant = '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::SURVEY_ENABLED, '0');

        HENRIGR_Settings::set(HENRIGR_Settings::SURVEY_ENABLED, $ouvert ? '1' : '0');

        // ═══════════════════════════════════════════════════════════════════
        // À L'OUVERTURE, CATÉGORIES ET MARQUES PARTENT — EN DIFFÉRÉ.
        //
        // Le ciblage du sondage en a besoin dès le premier jour. On oublie
        // l'empreinte du dernier envoi : la plateforme qui ouvre le service
        // n'a peut-être rien gardé d'une ouverture précédente.
        //
        // Même chose quand le sondage est déjà ouvert mais que l'empreinte est
        // vide : c'est un réappairage, et le nouveau compte n'a rien reçu.
        //
        // Envoi programmé, jamais immédiat : remember() s'exécute pendant
        // l'appairage ou la relecture quotidienne de /cms/me, pas question de
        // les ralentir de la lecture de toute la taxonomie.
        // ═══════════════════════════════════════════════════════════════════
        if ($ouvert && (!$avant || '' === (string) get_option(HENRIGR_Settings::TAXONOMY_FINGERPRINT, ''))) {
            try {
                HENRIGR_Taxonomy::forget();
                HENRIGR_Taxonomy::schedule();
            } catch (Throwable $e) {
                // L'interrupteur est posé, c'est l'essentiel : le contrôle
                // quotidien rattrapera l'envoi.
            }
        }
    }

    /**
     * Relit /cms/me pour le seul interrupteur. Appelé une fois par jour.
     *
     * Un échec réseau ne change rien : on garde la dernière valeur connue
     * plutôt que d'éteindre le service sur une coupure.
     */
    public static function refresh()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return;
        }

        $response = HENRIGR_Api_Client::from_settings()->send('GET', '/api/v1/cms/me');

        if ($response->is_success()) {
            self::remember($response->data());
        }
    }

    /**
     * Met la commande en file pour le sondage, au premier statut d'achat.
     *
     * Appelé par HENRIGR_Orders::collect(), AVANT l'envoi du changement de statut :
     * la file part dans l'ordre d'insertion, la plateforme connaît donc la
     * commande quand son statut arrive.
     *
     * Clé « numéro#sondage » : la file refuse le doublon, la commande ne part
     * qu'une fois quel que soit le nombre de statuts qu'elle traverse. Ce qui
     * change ensuite passe par les statuts et les remboursements.
     *
     * @param string $new_status slug sans préfixe « wc- »
     * @param string $trigger
     */
    public static function collect(WC_Order $order, $new_status, $trigger)
    {
        // Enveloppé à part : une erreur ici ne doit empêcher ni l'envoi du
        // changement de statut qui suit, ni — surtout — la collecte d'avis.
        try {
            if (!HENRIGR_Settings::survey_enabled() || in_array((string) $new_status, self::NOT_A_PURCHASE, true)) {
                return;
            }

            $payload = (new HENRIGR_Payload())->survey_snapshot($order, $trigger, (string) $new_status);

            if (HENRIGR_Queue::push(HENRIGR_Settings::shop_id(), $order->get_id().'#sondage', $payload)) {
                HENRIGR_Api_Client::from_settings()->fire_and_forget(HENRIGR_Queue::SURVEY_ENDPOINT, HENRIGR_Queue::without_routing($payload));
            }
        } catch (Throwable $e) {
            // Silencieux : la commande d'avis passe avant le sondage.
        }
    }

    /**
     * Remboursement : la commande repart, avec son total remboursé à jour.
     *
     * Une ligne de file par remboursement — clé « numéro#sondage-r<id> » — pour
     * qu'un deuxième remboursement partiel ne soit pas pris pour un doublon du
     * premier.
     *
     * @param int $order_id
     * @param int $refund_id
     */
    public static function on_refund($order_id, $refund_id)
    {
        try {
            if (!HENRIGR_Settings::survey_enabled()) {
                return;
            }

            $order = wc_get_order((int) $order_id);

            if (!$order instanceof WC_Order) {
                return;
            }

            $payload = (new HENRIGR_Payload())->survey_snapshot($order, 'woocommerce_order_refunded', (string) $order->get_status());

            if (HENRIGR_Queue::push(HENRIGR_Settings::shop_id(), $order->get_id().'#sondage-r'.(int) $refund_id, $payload)) {
                HENRIGR_Api_Client::from_settings()->fire_and_forget(HENRIGR_Queue::SURVEY_ENDPOINT, HENRIGR_Queue::without_routing($payload));
            }
        } catch (Throwable $e) {
            // Un remboursement se fait depuis l'admin : une erreur ici ne doit
            // jamais bloquer le geste du marchand.
        }
    }

    /**
     * Pose l'élément du sondage sur la page de confirmation.
     *
     * ENVELOPPÉ : c'est la page qui confirme au client que son paiement est
     * passé. Rien de ce qui se passe ici ne doit pouvoir la casser.
     *
     * RIEN POUR UNE COMMANDE ÉCHOUÉE, ni pour un visiteur qui n'aurait pas le
     * droit de voir la commande : WooCommerce ne tire ce hook, en thème en
     * blocs, que si la permission est accordée — on ne fait pas moins bien en
     * thème classique.
     *
     * @param int $order_id
     */
    public static function render($order_id)
    {
        try {
            if (self::$rendered || !HENRIGR_Settings::survey_enabled()) {
                return;
            }

            $order = $order_id instanceof WC_Order ? $order_id : wc_get_order((int) $order_id);

            if (!$order instanceof WC_Order || $order->has_status('failed')) {
                return;
            }

            $slug = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG);
            $jeton = self::token($order, $slug);

            if ('' === $slug || '' === $jeton) {
                return;
            }

            self::$rendered = true;

            // Hauteur réservée : le bloc arrive après le script, et la page ne
            // doit pas sauter sous le doigt du client quand il apparaît.
            printf(
                '<avis-sondage marchand="%s" langue="%s" jeton="%s" style="display:block;min-height:1px"></avis-sondage>',
                esc_attr($slug),
                esc_attr(strtolower(substr((string) get_locale(), 0, 2))),
                esc_attr($jeton)
            );
        } catch (Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('henri-guide-reviews: sondage non affiché — '.$e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- trace de dépannage, seulement avec WP_DEBUG
            }
        }
    }

    /**
     * Pose le sondage juste après le bloc « Résumé de la commande ».
     *
     * Le bloc ne transmet pas la commande : on la retrouve par la clé de
     * l'adresse, celle-là même qui a ouvert la page au client. Un bloc vide
     * (WooCommerce n'a rien montré : pas la permission) ne reçoit rien.
     *
     * @param string $contenu
     * @return string
     */
    public static function after_summary_block($contenu)
    {
        try {
            // Lecture seule de la clé de commande que WooCommerce a lui-même
            // placée dans l'adresse de la page de confirmation.
            $cle = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page de confirmation, aucune action

            if (self::$rendered || '' === trim((string) $contenu) || '' === $cle) {
                return $contenu;
            }

            $id = (int) wc_get_order_id_by_order_key($cle);

            if ($id <= 0) {
                return $contenu;
            }

            ob_start();
            self::render($id);

            return $contenu.ob_get_clean();
        } catch (Throwable $e) {
            return $contenu;
        }
    }

    /**
     * Jeton signé qui rattache une réponse à sa commande.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * FORMAT — identique octet pour octet à AttributionSurvey::sign() côté
     * plateforme :
     *
     *     base64url(json) . "." . base64url(HMAC-SHA256(base64url(json), secret))
     *
     * avec json = {v, m (slug), o (commande), c (rang chez le client),
     * e (expiration, horodatage Unix), n (aléa)}.
     *
     * LE MARCHAND EST DÉSIGNÉ PAR SON SLUG, PUBLIC, JAMAIS PAR LA CLÉ D'API.
     * Le jeton est lisible par quiconque voit la page ; la clé, elle, suffit
     * à interroger les routes de lecture de l'API.
     *
     * La signature couvre la charge ENCODÉE, pas le JSON : aucune différence
     * d'encodage entre PHP et la plateforme ne peut la faire échouer.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param string $slug
     *
     * @return string chaîne vide si la boutique n'a pas de secret
     */
    public static function token(WC_Order $order, $slug)
    {
        $secret = (string) HENRIGR_Settings::get(HENRIGR_Settings::API_SECRET);

        if ('' === $secret || '' === (string) $slug) {
            return '';
        }

        $charge = wp_json_encode([
            'v' => self::TOKEN_VERSION,
            'm' => (string) $slug,
            'o' => (string) $order->get_id(),
            // Rang du client chiffré, jamais en clair (1.0.56) : le jeton est
            // lisible par quiconque voit la page de confirmation.
            'r' => self::chiffrer_rang((int) (new HENRIGR_Payload())->customer_order_count($order), $secret),
            'e' => time() + self::TOKEN_TTL,
            'n' => bin2hex(random_bytes(8)),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (false === $charge) {
            return '';
        }

        $corps = self::base64url($charge);

        return $corps.'.'.self::base64url(hash_hmac('sha256', $corps, $secret, true));
    }

    /**
     * @param string $octets
     *
     * @return string
     */
    private static function base64url($octets)
    {
        return rtrim(strtr(base64_encode($octets), '+/', '-_'), '=');
    }

    /**
     * Rang du client, chiffré pour la plateforme seule (AES-256-CBC, clé
     * dérivée du secret pour ce seul usage ; l'intégrité est celle de la
     * signature du jeton, qui couvre le chiffré). Sans OpenSSL, il est omis :
     * la plateforme compte alors le client comme nouveau.
     *
     * @return string|null
     */
    private static function chiffrer_rang(int $rang, string $secret)
    {
        if (!function_exists('openssl_encrypt')) {
            return null;
        }

        $iv = random_bytes(16);
        $chiffre = openssl_encrypt((string) max(1, $rang), 'aes-256-cbc', hash_hmac('sha256', 'henri-sondage-rang', $secret, true), OPENSSL_RAW_DATA, $iv);

        return false === $chiffre ? null : self::base64url($iv.$chiffre);
    }
}
