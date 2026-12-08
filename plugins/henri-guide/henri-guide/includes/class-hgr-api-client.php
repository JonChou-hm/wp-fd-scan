<?php

/**
 * Client HTTP signé vers l'API, et lecture typée de ses réponses.
 *
 * DEUX MODES D'ENVOI, ET LA DISTINCTION EST LA CLÉ DU PLUGIN.
 *
 * `send()` attend la réponse. Il sert au raccordement et à l'écran de
 * réglages, où le marchand est devant son écran et veut savoir si ça a marché.
 *
 * `fire_and_forget()` n'attend rien : la requête part et on rend la main. Il
 * sert au chemin critique — le changement d'état d'une commande, qui peut se
 * produire pendant qu'un acheteur attend sa page — où faire patienter qui que
 * ce soit sur notre API serait impardonnable. WordPress offre exactement cela
 * avec `'blocking' => false` : la requête est écrite sur la socket et la
 * réponse n'est jamais lue. La file locale reste la source de vérité : une
 * commande n'est marquée envoyée que par la purge, qui elle lit la réponse.
 *
 * CE QUI EST SIGNÉ : horodatage + méthode + chemin logique + corps brut, en
 * HMAC-SHA256. Le secret ne circule jamais. Le corps est encodé UNE FOIS et la
 * MÊME chaîne est signée puis envoyée, à l'octet près : réencoder entre les
 * deux (ce que ferait `'body' => $tableau`) suffirait à invalider toutes les
 * signatures sans qu'aucun test local ne le voie.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Réponse de l'API, sous une forme exploitable sans deviner.
 *
 * POURQUOI UN OBJET PLUTÔT QU'UN TABLEAU. Les décisions du plugin dépendent de
 * la NATURE de l'échec, pas du code : un 422 est définitif — la charge est
 * invalide, la rejouer mille fois ne changera rien — alors qu'un 502 ou une
 * coupure réseau méritent une nouvelle tentative. Confondre les deux produit
 * soit une file qui grossit indéfiniment sur des charges irrécupérables, soit
 * des commandes abandonnées à la première secousse réseau.
 */
class HENRIGR_Api_Response
{
    /** @var int 0 si la requête n'a jamais abouti */
    private $status;

    /** @var array<mixed> */
    private $data = [];

    /** @var string */
    private $error = '';

    /** @var bool le corps est-il un objet JSON ? */
    private $json = false;

    /**
     * @param int    $status
     * @param string $raw
     * @param string $error
     */
    private function __construct($status, $raw, $error = '')
    {
        $this->status = (int) $status;
        $this->error = (string) $error;

        $decoded = json_decode((string) $raw, true);

        if (is_array($decoded)) {
            $this->data = $decoded;
            $this->json = true;
        }

        if ('' === $this->error && !$this->is_success()) {
            $this->error = $this->extract_error();
        }
    }

    /**
     * @param int    $status
     * @param string $raw
     *
     * @return self
     */
    public static function from_http($status, $raw)
    {
        return new self($status, $raw);
    }

    /**
     * Échec sans réponse HTTP : DNS, TLS, socket.
     *
     * @param string $message
     *
     * @return self
     */
    public static function failure($message)
    {
        return new self(0, '', $message);
    }

    /**
     * Un 2xx dont le corps est bien la réponse JSON de l'API.
     *
     * UN 200 NE SUFFIT PAS : un proxy, un pare-feu applicatif ou une page de
     * maintenance répondent 200 avec du HTML. La file prenait cela pour un
     * envoi réussi et effaçait la commande sans qu'elle soit arrivée. Un 204
     * (sans corps, par définition) reste un succès.
     *
     * @return bool
     */
    public function is_success()
    {
        return $this->status >= 200 && $this->status < 300 && ($this->json || 204 === $this->status);
    }

    /**
     * L'échec vaut-il d'être rejoué ?
     *
     * Les 4xx sont définitifs SAUF 408, 425 et 429 : le premier est un délai
     * dépassé, le deuxième un rejeu prématuré, le troisième une limitation de
     * débit — trois situations qui se résolvent en attendant. Le 402 mérite un
     * mot : c'est le refus pour quota dépassé. Le rejouer immédiatement est
     * inutile, mais l'abandonner ferait perdre les commandes d'un marchand qui
     * régularise le lendemain. Il est donc rejouable, avec un long recul.
     *
     * @return bool
     */
    public function is_retryable()
    {
        if (0 === $this->status) {
            return true;
        }

        if ($this->status >= 500) {
            return true;
        }

        // 2xx illisible : ce n'est pas l'API qui a répondu. On réessaie.
        if ($this->status >= 200 && $this->status < 300 && !$this->is_success()) {
            return true;
        }

        return in_array($this->status, [402, 408, 425, 429], true);
    }

    /**
     * La commande était déjà connue de l'API.
     *
     * LE SIGNAL EST 200 CONTRE 201, PAS UN CODE D'ERREUR. Le point d'entrée de
     * création répond 201 quand il crée, et 200 quand il retrouve une commande
     * déjà enregistrée sous le même identifiant externe — c'est-à-dire qu'il
     * est idempotent, et qu'un rejeu ne déclenche pas de second email. Ce
     * n'est donc pas une erreur mais le cas normal : chaque ligne de la file
     * repasse par ici après l'envoi non bloquant du hook.
     *
     * Le 409 N'EN EST PAS UN : l'API ne l'emploie pour aucune commande, et
     * l'accepter « par prudence » effaçait de la file un envoi refusé pour un
     * tout autre conflit. Il est désormais traité comme un refus, visible
     * dans les échecs.
     *
     * @return bool
     */
    public function is_duplicate()
    {
        return 200 === $this->status && $this->json;
    }

    /** @return int */
    public function status()
    {
        return $this->status;
    }

    /** @return array<mixed> */
    public function data()
    {
        return $this->data;
    }

    /**
     * @param string $key
     */
    public function get($key, $default = null)
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    /** @return string */
    public function error()
    {
        return $this->error;
    }

    /**
     * Message d'erreur le plus parlant que porte la réponse.
     *
     * L'API répond selon les cas `{"message": ...}`, `{"detail": ...}` ou une
     * liste de violations de contraintes. On les couvre toutes : un
     * intégrateur qui lit « Erreur 422 » sans détail ne peut rien corriger, et
     * ouvre un ticket.
     *
     * @return string
     */
    private function extract_error()
    {
        // Forme des erreurs d'authentification et métier de l'API :
        // {"error": {"code": "...", "message": "..."}}.
        if (isset($this->data['error']['message']) && is_string($this->data['error']['message']) && '' !== $this->data['error']['message']) {
            return $this->data['error']['message'];
        }

        if ($this->status >= 200 && $this->status < 300 && !$this->json) {
            return __('Unexpected response from the server.', 'henri-guide');
        }

        foreach (['message', 'detail', 'hydra:description', 'error'] as $key) {
            if (isset($this->data[$key]) && is_string($this->data[$key]) && '' !== $this->data[$key]) {
                return $this->data[$key];
            }
        }

        if (isset($this->data['violations']) && is_array($this->data['violations'])) {
            $messages = [];

            foreach ($this->data['violations'] as $violation) {
                if (!is_array($violation)) {
                    continue;
                }

                $field = isset($violation['propertyPath']) ? $violation['propertyPath'].' : ' : '';
                $messages[] = $field.(isset($violation['message']) ? $violation['message'] : '');
            }

            if ([] !== $messages) {
                return implode(' | ', $messages);
            }
        }

        return 0 === $this->status
            ? __('No response from the server.', 'henri-guide')
            /* translators: %d: HTTP status code. */
            : sprintf(__('HTTP error %d.', 'henri-guide'), $this->status);
    }
}

class HENRIGR_Api_Client
{
    /** Délai d'attente des appels bloquants, en secondes. */
    public const TIMEOUT = 10;

    /**
     * Délai réservé aux appels qui s'exécutent devant un visiteur.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * DIX SECONDES PENDANT UNE PAGE, C'EST UNE PAGE PERDUE.
     *
     * La purge de la file part de `wp_loaded`, donc à chaque page du site. Avec
     * le délai normal et un lot de cinq, une panne de notre côté retenait la
     * page cinquante secondes — en tenant tout ce temps un processus PHP et une
     * connexion MySQL de la boutique.
     *
     * Deux secondes : assez pour un aller-retour normal, trop court pour qu'une
     * panne se voie. Ce qui n'est pas parti attend le passage suivant.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public const TIMEOUT_FRONT = 2;

    /**
     * Délai accordé à l'envoi non bloquant.
     *
     * Avec `'blocking' => false`, WordPress n'attend que l'établissement de la
     * connexion et l'écriture de la requête, jamais la réponse. Ce délai borne
     * donc uniquement la poignée de main TLS — une centaine de millisecondes
     * en temps normal, trois secondes au pire si notre serveur est injoignable.
     */
    public const ASYNC_TIMEOUT = 3;

    /** @var string URL de base, sans barre oblique finale */
    private $base_url;

    /** @var string */
    private $api_key;

    /** @var string */
    private $secret;

    /** @var string */
    private $user_agent;

    /**
     * @param string $base_url
     * @param string $api_key
     * @param string $secret
     * @param string $plugin_version
     */
    public function __construct($base_url, $api_key = '', $secret = '', $plugin_version = HENRIGR_VERSION)
    {
        $this->base_url = rtrim(trim((string) $base_url), '/');
        $this->api_key = (string) $api_key;
        $this->secret = (string) $secret;

        $wc_version = defined('WC_VERSION') ? WC_VERSION : 'unknown';
        $this->user_agent = 'HenriGuideReview-WooCommerce/'.$plugin_version
            .' (WP '.get_bloginfo('version').'; WC '.$wc_version.'; PHP '.PHP_VERSION.')';
    }

    /**
     * Client configuré depuis les options du site courant.
     *
     * @return self
     */
    public static function from_settings()
    {
        return new self(
            HENRIGR_Settings::get(HENRIGR_Settings::API_URL, HENRIGR_Settings::DEFAULT_API_URL),
            HENRIGR_Settings::get(HENRIGR_Settings::API_KEY),
            HENRIGR_Settings::get(HENRIGR_Settings::API_SECRET)
        );
    }

    /**
     * Appel bloquant.
     *
     * @param string            $method
     * @param string            $path   chemin logique absolu, ex. « /api/v1/cms/me »
     * @param array<mixed>|null $body
     *
     * @return HENRIGR_Api_Response
     */
    public function send($method, $path, ?array $body = null, $timeout = null)
    {
        $method = strtoupper($method);
        $raw = null === $body ? '' : $this->encode($body);

        $response = wp_remote_request($this->request_url($path), [
            'method' => $method,
            'headers' => $this->headers($method, $path, $raw),
            'body' => '' === $raw ? null : $raw,
            'timeout' => null === $timeout ? self::TIMEOUT : max(1, (int) $timeout),
            // Vérification du certificat ACTIVÉE — c'est le défaut de
            // WordPress, mais on l'écrit noir sur blanc parce que la
            // désactiver rendrait la signature HMAC inutile : un intermédiaire
            // capable de se faire passer pour notre serveur lirait et
            // modifierait tout ce qui passe.
            'sslverify' => true,
        ]);

        if (is_wp_error($response)) {
            return HENRIGR_Api_Response::failure($response->get_error_message());
        }

        return HENRIGR_Api_Response::from_http(
            (int) wp_remote_retrieve_response_code($response),
            (string) wp_remote_retrieve_body($response)
        );
    }

    /**
     * Envoi sans attente de réponse.
     *
     * @param string       $path
     * @param array<mixed> $body
     *
     * @return bool vrai si la requête a pu partir. Ce n'est PAS une
     *              confirmation de traitement — par construction, on ne la
     *              connaîtra jamais. C'est la purge de la file qui tranchera.
     */
    public function fire_and_forget($path, array $body)
    {
        $raw = $this->encode($body);

        $response = wp_remote_post($this->request_url($path), [
            'headers' => $this->headers('POST', $path, $raw),
            'body' => $raw,
            'timeout' => self::ASYNC_TIMEOUT,
            // Le cœur du non-blocage : la requête est écrite puis la main est
            // rendue immédiatement, sans lecture de la réponse. C'est
            // l'équivalent WordPress du fsockopen + fclose du module
            // PrestaShop, en dix lignes de moins.
            'blocking' => false,
            'sslverify' => true,
        ]);

        return !is_wp_error($response);
    }

    /**
     * En-têtes communs, signature comprise.
     *
     * @param string $method
     * @param string $path
     * @param string $raw
     *
     * @return array<string, string>
     */
    private function headers($method, $path, $raw)
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            // WordPress a son propre User-Agent par défaut (« WordPress/x.y ;
            // url ») : on le remplace pour que les journaux de l'API disent
            // quelle version du plugin, de WooCommerce et de PHP appelle.
            'User-Agent' => $this->user_agent,
        ];

        if ('' === $this->api_key) {
            return $headers;
        }

        $timestamp = (string) time();

        $headers['X-Api-Key'] = $this->api_key;
        $headers['X-Timestamp'] = $timestamp;
        $headers['X-Signature'] = 'sha256='.hash_hmac(
            'sha256',
            $timestamp.strtoupper($method).$this->signed_path($path).$raw,
            $this->secret
        );

        return $headers;
    }

    /**
     * Chemin tel que l'API le voit.
     *
     * ATTENTION : l'API signe son `pathInfo`, c'est-à-dire le chemin PRIVÉ du
     * préfixe d'installation. Si l'API est servie depuis une sous-adresse
     * (« https://exemple.fr/plateforme »), le chemin signé reste
     * « /api/v1/... ». On signe donc le chemin logique passé en argument, et
     * c'est l'URL de la requête qui reçoit le préfixe — lequel vit déjà dans
     * l'URL de base.
     *
     * @param string $path
     *
     * @return string
     */
    private function signed_path($path)
    {
        return '/'.ltrim((string) $path, '/');
    }

    /**
     * URL complète de la requête : base (préfixe compris) + chemin logique.
     *
     * @param string $path
     *
     * @return string
     */
    private function request_url($path)
    {
        return $this->base_url.$this->signed_path($path);
    }

    /**
     * @param array<mixed> $body
     *
     * @return string
     */
    private function encode(array $body)
    {
        // JSON_UNESCAPED_UNICODE : sans lui, un nom de produit accentué part
        // en séquences d'échappement, ce qui gonfle la charge et rend les
        // journaux d'API illisibles au moment où on en a besoin. Surtout, ces
        // drapeaux font partie du CONTRAT : la signature porte sur cette
        // chaîne exacte, l'API doit retrouver la même.
        $encoded = wp_json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return false === $encoded ? '{}' : $encoded;
    }
}
