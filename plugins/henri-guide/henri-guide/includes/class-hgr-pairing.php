<?php

/**
 * Raccordement de la boutique à un compte marchand.
 *
 * LE MARCHAND NE SAISIT JAMAIS DE CLÉ, ET C'EST TOUT L'INTÉRÊT. Le plugin
 * ouvre une demande, le marchand l'autorise depuis notre site — connecté chez
 * nous, avec sa propre authentification —, puis le plugin vient chercher ses
 * identifiants. Le secret ne s'affiche à aucun moment à l'écran : il ne passe
 * donc jamais par un presse-papier, une capture d'écran ou un ticket de
 * support.
 *
 * C'est aussi ce qui évite la question du mot de passe : aucune extension
 * sérieuse ne devrait demander les identifiants du compte plateforme dans
 * l'admin d'une boutique.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Pairing
{
    /**
     * Ouvre une demande et mémorise ses jetons.
     *
     * L'appel est NON SIGNÉ : la boutique n'a pas encore de clé, c'est
     * précisément ce que la demande vient obtenir. L'API le sait et n'exige
     * la signature qu'à partir des points d'entrée /cms/.
     *
     * @return array{ok: bool, code?: string, approve_url?: string, expires_at?: string, error?: string}
     */
    public static function open()
    {
        $client = new HENRIGR_Api_Client(HENRIGR_Settings::get(HENRIGR_Settings::API_URL, HENRIGR_Settings::DEFAULT_API_URL));

        $response = $client->send('POST', '/api/v1/pairing', [
            'shop_domain' => (string) wp_parse_url(home_url(), PHP_URL_HOST),
            'platform' => 'woocommerce',
            'shop_name' => get_bloginfo('name'),
            // La version de la PLATEFORME E-COMMERCE, donc de WooCommerce —
            // pas celle de WordPress, qui n'est qu'un socle. Elle voyage déjà
            // dans le User-Agent pour le diagnostic.
            'platform_version' => defined('WC_VERSION') ? WC_VERSION : 'unknown',
            'plugin_version' => HENRIGR_VERSION,
            // MÊME IDENTIFIANT QUE DANS LES COMMANDES : c'est lui qui permet à
            // la plateforme de révoquer la clé du raccordement précédent de
            // CETTE boutique sans toucher aux autres. Le domaine ne suffit
            // pas : deux sites d'un même multisite peuvent le partager.
            'shop_uid' => HENRIGR_Settings::shop_uid(),
            // Où la plateforme vient vérifier que la demande part bien de
            // cette boutique (voir route_preuve()).
            'environment' => ['preuve_url' => self::url_preuve()],
        ]);

        if (!$response->is_success()) {
            return ['ok' => false, 'error' => $response->error()];
        }

        $code = (string) $response->get('code', '');
        $token = (string) $response->get('poll_token', '');

        if ('' === $code || '' === $token) {
            return ['ok' => false, 'error' => __('Incomplete pairing response.', 'henri-guide')];
        }

        HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_CODE, $code);
        HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_TOKEN, $token);

        return [
            'ok' => true,
            'code' => $code,
            'approve_url' => (string) $response->get('approve_url', ''),
            'expires_at' => (string) $response->get('expires_at', ''),
        ];
    }

    /**
     * Interroge l'état de la demande en cours et enregistre les clés si elle
     * a été autorisée.
     *
     * LE SECRET N'EST REMIS QU'UNE FOIS : si l'écriture échouait ici, il
     * serait définitivement perdu et il faudrait recommencer. On écrit donc
     * les trois valeurs AVANT de nettoyer les jetons de la demande, jamais
     * l'inverse.
     *
     * @return array{status: string, message?: string}
     */
    public static function poll()
    {
        $code = HENRIGR_Settings::get(HENRIGR_Settings::PAIRING_CODE);
        $token = HENRIGR_Settings::get(HENRIGR_Settings::PAIRING_TOKEN);

        if ('' === $code || '' === $token) {
            return ['status' => 'none'];
        }

        $client = new HENRIGR_Api_Client(HENRIGR_Settings::get(HENRIGR_Settings::API_URL, HENRIGR_Settings::DEFAULT_API_URL));
        $response = $client->send('POST', '/api/v1/pairing/'.rawurlencode($code), ['poll_token' => $token]);

        if (!$response->is_success()) {
            // Un échec réseau n'est pas un refus : la demande reste ouverte et
            // le prochain sondage réessaiera. Effacer les jetons ici
            // obligerait le marchand à tout recommencer pour une coupure d'une
            // seconde.
            return ['status' => 'pending', 'message' => $response->error()];
        }

        $status = (string) $response->get('status', 'pending');

        if ('approved' === $status) {
            // Le compte précédent d'abord : rien de ce qui attendait pour lui
            // ne doit partir avec les clés du nouveau (AUD-090).
            HENRIGR_Queue::attribuer_sans_compte((string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_UUID), HENRIGR_Settings::shop_id(), true);
            HENRIGR_Settings::set(HENRIGR_Settings::API_KEY, (string) $response->get('api_key', ''));
            HENRIGR_Settings::set(HENRIGR_Settings::API_SECRET, (string) $response->get('secret', ''));
            HENRIGR_Settings::set(HENRIGR_Settings::MERCHANT_SLUG, (string) $response->get('merchant', ''));
            HENRIGR_Settings::set(HENRIGR_Settings::MERCHANT_UUID, (string) $response->get('merchant_uuid', ''));

            HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_CODE, '');
            HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_TOKEN, '');

            return ['status' => 'approved'];
        }

        // « consumed » signifie que les clés ont déjà été remises et perdues :
        // l'API ne les rejouera pas, c'est le comportement sûr. Il faut donc
        // repartir d'une demande neuve, et le dire clairement.
        if (in_array($status, ['rejected', 'expired', 'unknown', 'consumed'], true)) {
            HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_CODE, '');
            HENRIGR_Settings::set(HENRIGR_Settings::PAIRING_TOKEN, '');
        }

        return ['status' => $status];
    }

    /**
     * Vérifie qu'une clé enregistrée fonctionne vraiment.
     *
     * @return array{ok: bool, merchant?: string, plan?: string, error?: string}
     */
    public static function check()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return ['ok' => false, 'error' => __('Shop not connected.', 'henri-guide')];
        }

        $response = HENRIGR_Api_Client::from_settings()->send('GET', '/api/v1/cms/me');

        if (!$response->is_success()) {
            return ['ok' => false, 'error' => $response->error()];
        }

        $data = $response->data();

        // LES ADRESSES SONT MISES EN CACHE ICI, à l'occasion d'un appel qui a
        // lieu de toute façon. C'est ce qui permet à la plateforme de passer
        // en sous-domaines sans qu'aucun plugin installé n'ait à être mis à
        // jour : au premier chargement de l'écran de réglages, les nouvelles
        // adresses remplacent les anciennes.
        if (isset($data['urls']) && is_array($data['urls'])) {
            if (!empty($data['urls']['widget'])) {
                HENRIGR_Settings::set(HENRIGR_Settings::WIDGET_URL, (string) $data['urls']['widget']);
            }

            if (!empty($data['urls']['profile'])) {
                HENRIGR_Settings::set(HENRIGR_Settings::PROFILE_URL, (string) $data['urls']['profile']);
            }
        }

        // LES RÉGLAGES D'AFFICHAGE SONT RECOPIÉS EN LOCAL, à chaque appel.
        // Le plugin tenait les siens en double de ceux de l'espace marchand :
        // le marchand les saisissait deux fois, une fois par plateforme, sans
        // garantie qu'ils concordent. Il n'y a plus qu'une source.
        if (isset($data['display']) && is_array($data['display'])) {
            HENRIGR_Affichage::retenir($data['display']);

            // LES PRODUITS NOTÉS SE RECOPIENT AU MÊME MOMENT, et de force :
            // c'est le seul instant où l'on est sûr que le marchand regarde
            // l'écran. Il vient peut-être d'installer l'extension ou de passer
            // en formule payante — ses onglets doivent apparaître tout de
            // suite, pas à la première visite d'un client le lendemain.
            //
            // Depuis la 1.0.45 : par /cms/affichage, comme toutes les cinq
            // minutes — design, note de la boutique, notes produit changées.
            try {
                HENRIGR_Settings::set(HENRIGR_Settings::LAST_DISPLAY_SYNC, (string) time());
                HENRIGR_Affichage::refresh();
            } catch (Throwable $e) {
                // Silencieux : l'écran de réglages doit s'afficher même si
                // cet appel échoue. Le suivant, dans cinq minutes, rattrapera.
            }
        }

        // Sondage d'attribution : ouvert ou non, c'est la plateforme qui le dit.
        HENRIGR_Survey::remember($data);

        // LA RÉPONSE EST IMBRIQUÉE : le marchand sous `merchant`, la formule
        // sous `plan`, le quota sous `quota`. La lire à plat renverrait des
        // chaînes vides et l'écran de réglages afficherait un compte sans nom
        // ni formule — l'erreur a déjà été commise sur PrestaShop, ne pas la
        // reproduire ici.
        $merchant = isset($data['merchant']) && is_array($data['merchant']) ? $data['merchant'] : [];
        $plan = isset($data['plan']) && is_array($data['plan']) ? $data['plan'] : [];

        // Une boutique raccordée avant la 1.0.32 n'a pas reçu l'UUID de son
        // compte : elle l'apprend ici, à la première vérification.
        if (isset($merchant['uuid']) && is_string($merchant['uuid']) && '' !== $merchant['uuid']) {
            HENRIGR_Settings::set(HENRIGR_Settings::MERCHANT_UUID, $merchant['uuid']);
            HENRIGR_Queue::attribuer_sans_compte($merchant['uuid'], HENRIGR_Settings::shop_id(), false);
        }
        $quota = isset($data['quota']) && is_array($data['quota']) ? $data['quota'] : [];

        return [
            'ok' => true,
            'merchant' => isset($merchant['display_name'])
                ? (string) $merchant['display_name']
                : (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG),
            'plan' => isset($plan['code']) ? (string) $plan['code'] : '',
            'quota_used' => isset($quota['used']) ? (int) $quota['used'] : 0,
            'quota_allowance' => isset($quota['allowance']) ? (int) $quota['allowance'] : 0,
            'quota_remaining' => isset($quota['remaining']) ? (int) $quota['remaining'] : 0,
            'can_product_reviews' => !empty($plan['can_display_product_reviews']),
            'can_photos' => !empty($plan['can_use_photos']),
            // L'import des commandes passées ne se fait qu'une fois : l'écran
            // remplace alors son bouton par la date de l'import.
            'orders_imported_at' => isset($merchant['orders_imported_at']) && is_string($merchant['orders_imported_at'])
                ? substr($merchant['orders_imported_at'], 0, 10) : null,
        ];
    }


    /**
     * ═══════════════════════════════════════════════════════════════════════
     * PREUVE QUE LA DEMANDE PART BIEN D'ICI (1.0.56).
     *
     * N'importe qui peut ouvrir une demande de raccordement en déclarant le
     * domaine de cette boutique. Avant d'autoriser, la plateforme interroge
     * donc la boutique elle-même, sur son domaine : le plugin ne confirme que
     * SA demande en cours (même code), par l'empreinte SHA-256 de son jeton de
     * relève. L'empreinte ne permet pas de relever les clés ; elle prouve
     * seulement que le demandeur est ce site.
     *
     * Route publique, à dessein : c'est la plateforme qui l'appelle, sans
     * compte WordPress. Elle ne modifie rien, ne lit que le code demandé et ne
     * répond rien d'utile hors d'un raccordement en cours.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public static function route_preuve()
    {
        register_rest_route('henri-guide/v1', '/preuve', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'repondre_preuve'],
            'permission_callback' => '__return_true',
            'args' => [
                'code' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
    }

    /**
     * @param WP_REST_Request $requete
     *
     * @return WP_REST_Response
     */
    public static function repondre_preuve($requete)
    {
        $reponse = new WP_REST_Response(self::preuve((string) $requete->get_param('code')), 200);
        $reponse->header('Cache-Control', 'no-store');

        return $reponse;
    }

    /**
     * @return array{henri: string, preuve?: string, ok?: bool}
     */
    public static function preuve(string $code): array
    {
        $attendu = (string) HENRIGR_Settings::get(HENRIGR_Settings::PAIRING_CODE);
        $jeton = (string) HENRIGR_Settings::get(HENRIGR_Settings::PAIRING_TOKEN);

        if ('' === $attendu || '' === $jeton || !hash_equals($attendu, $code)) {
            return ['henri' => 'preuve', 'ok' => false];
        }

        return ['henri' => 'preuve', 'preuve' => hash('sha256', $jeton)];
    }

    /** Adresse du point de preuve, sur le domaine et le chemin de la boutique. */
    public static function url_preuve(): string
    {
        $hote = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $chemin = rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');

        return 'https://'.$hote.$chemin.'/?rest_route=/henri-guide/v1/preuve';
    }
}
