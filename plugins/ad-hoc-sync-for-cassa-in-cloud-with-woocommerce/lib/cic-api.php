<?php

defined('ABSPATH') || exit;

/**
 * Client delle API REST di Cassa in Cloud.
 *
 * Rispetto alla 2.x:
 *  - tutte le chiamate passano da request() (prima ~25 blocchi curl copiati);
 *  - nessun eval() di codice scaricato da server remoti per risolvere host e token;
 *  - host e access token sono in cache (transient) e non vengono piu' richiesti a ogni istanza;
 *  - query SQL preparate;
 *  - le liste paginate non fanno piu' una chiamata vuota finale.
 *
 * Questo plugin legge soltanto: prodotti, giacenze, punti vendita, modalita' di vendita e reparti. Un'estensione
 * puo' estendere la classe per le proprie chiamate.
 */
class CassaSync_Cic_Api
{
    const DEFAULT_HOST = 'https://api.cassanova.com';
    const PAGE_SIZE    = 100;
    const TIMEOUT      = 120;

    private $hostname;
    private $apiVersion;
    private $apiKey;
    private $accessToken;
    private $limit = self::PAGE_SIZE;
    private $apiCountCalls = 0;
    private $listError = null;
    private $wpdb;

    public function __construct($wpdb)
    {
        $this->wpdb = $wpdb;
        $this->apiVersion = get_option('cassasync_api_version', '1.0.0');
        $this->apiKey = CassaSync_Settings::api_key();

        if ($this->apiKey === '') return;

        $this->hostname = self::DEFAULT_HOST;
        $this->accessToken = $this->resolve_token();
    }

    public function is_ready(): bool
    {
        return $this->hostname && $this->apiVersion && $this->apiKey && $this->accessToken;
    }

    /** Codice HTTP (0 = rete) dell'ultima lettura di una lista andata male, null se e' andata bene. */
    public function last_error(): ?int
    {
        return $this->listError;
    }

    public function getApiCountCalls()
    {
        return $this->apiCountCalls;
    }

    /* ------------------------------------------------------------------ */
    /*  Host e token                                                       */
    /* ------------------------------------------------------------------ */

    private function resolve_token(bool $force = false): string
    {
        if (!$force) {
            $cached = get_transient('cassasync_cic_token');
            if ($cached) return $cached;
        }

        $response = wp_remote_post($this->hostname . '/apikey/token', [
            'timeout' => 30,
            'headers' => ['Content-Type' => 'application/json', 'X-Requested-With' => '*'],
            'body'    => wp_json_encode(['apiKey' => $this->apiKey]),
        ]);
        $this->apiCountCalls++;
        CassaSync_Health::track('POST', '/apikey/token');

        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response));
        if (!$body || empty($body->access_token)) return '';

        $ttl = max(60, (int) ($body->expires_in ?? 3600) - 120);
        set_transient('cassasync_cic_token', $body->access_token, $ttl);

        return $body->access_token;
    }

    /* ------------------------------------------------------------------ */
    /*  Trasporto                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * @param string            $method GET|POST|PUT|DELETE
     * @param string            $path   percorso (con eventuale query string gia' formata)
     * @param array|string|null $body   array da serializzare in JSON, oppure JSON gia' pronto
     * @return array{code:int,raw:string,json:mixed}
     */
    protected function request(string $method, string $path, $body = null, bool $retry = true): array
    {
        $headers = [
            'Content-Type'  => 'application/json',
            'X-Version'     => $this->apiVersion,
            'Authorization' => 'Bearer ' . $this->accessToken,
        ];
        if ($method !== 'GET') $headers['X-Requested-With'] = '*';

        $args = ['method' => $method, 'timeout' => self::TIMEOUT, 'headers' => $headers];
        if ($body !== null) $args['body'] = is_string($body) ? $body : wp_json_encode($body, JSON_UNESCAPED_SLASHES);

        $response = wp_remote_request($this->hostname . $path, $args);
        $this->apiCountCalls++;
        CassaSync_Health::track($method, $path);

        if (is_wp_error($response)) {
            CassaSync_Logger::debug('Errore HTTP ' . $method . ' ' . $path . ': ' . $response->get_error_message());
            return ['code' => 0, 'raw' => '', 'json' => null];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw = (string) wp_remote_retrieve_body($response);

        // Token scaduto prima del previsto: ne chiedo uno nuovo e ripeto la chiamata una volta.
        if ($code === 401 && $retry) {
            $this->accessToken = $this->resolve_token(true);
            if ($this->accessToken) return $this->request($method, $path, $args['body'] ?? null, false);
        }

        return ['code' => $code, 'raw' => $raw, 'json' => json_decode($raw)];
    }

    /** Chiamata generica alle API: restituisce codice, corpo grezzo e JSON. */
    public function call(string $method, string $path, $body = null): array
    {
        return $this->is_ready() ? $this->request($method, $path, $body) : ['code' => 0, 'raw' => '', 'json' => null];
    }

    /**
     * Legge una lista paginata. In caso di errore restituisce [] come la versione precedente.
     */
    protected function paginate(string $path, string $key, array $params = []): array
    {
        if (!$this->is_ready()) return [];

        $this->listError = null;
        $items = [];
        $start = 0;
        do {
            $query = array_merge(['start' => $start, 'limit' => $this->limit], $params);
            $res = $this->request('GET', $path . '?' . $this->query($query));
            $json = $res['json'];

            if (!is_object($json) || !isset($json->{$key}) || !is_array($json->{$key})) {
                CassaSync_Logger::debug('Errore: risposta non valida da ' . $path . ' (HTTP ' . $res['code'] . ')');
                $this->listError = (int) $res['code'];
                return [];
            }

            $items = array_merge($items, $json->{$key});
            $total = property_exists($json, 'totalCount') ? (int) $json->totalCount : -1;
            $start += $this->limit;
        } while ($total >= 0 && $start < $total);

        return $items;
    }

    /** Query string nel formato atteso da CiC: array JSON non codificati, stringhe racchiuse tra virgolette. */
    private function query(array $params): string
    {
        $parts = [];
        foreach ($params as $name => $value) {
            if ($value === null || $value === '' || $value === false || $value === []) continue;
            // Le liste sono array JSON; parentesi, graffe e virgolette vanno codificate nell'URL (come chiede la guida).
            if (is_array($value)) $value = wp_json_encode(array_values($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $parts[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
        }

        return implode('&', $parts);
    }

    /** Stringa tra virgolette doppie, come la vogliono i filtri di testo (poi query() la codifica). */
    protected function quote(string $value): string
    {
        return wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Filtro idsSalesPoint: lista di numeri, oppure nessun filtro. */
    protected function sales_points($puntoVendita): ?array
    {
        return $puntoVendita ? [(int) $puntoVendita] : null;
    }

    /* ------------------------------------------------------------------ */
    /*  Prodotti                                                           */
    /* ------------------------------------------------------------------ */

    /** Canali di vendita di Cassa in Cloud ammessi dal filtro enabledForChannels (OR tra i canali scelti). */
    const CHANNELS = ['RISTO', 'SALE', 'ECOMMERCE', 'MOBILE_COMMERCE', 'SELF_ORDER', 'KIOSK', 'UNDEFINED'];

    /**
     * @param bool|string[] $channels elenco di canali; true = solo ECOMMERCE, false = nessun filtro sul canale
     */
    public function getProducts($puntoVendita, $channels = true, $from = false, $ids = [])
    {
        $channels = $channels === true ? ['ECOMMERCE'] : array_values(array_intersect((array) $channels, self::CHANNELS));
        return $this->paginate('/products', 'products', [
            'idsSalesPoint'      => $this->sales_points($puntoVendita),
            'enabledForChannels' => $channels,
            'lastUpdateFrom'     => $from ?: null,
            'ids'                => array_map('strval', (array) $ids),
        ]);
    }

    public function getStocks($puntoVendita, $prodotti_ids = '')
    {
        return $this->paginate('/stocks/' . rawurlencode($puntoVendita), 'stocks', [
            'idProduct' => $prodotti_ids !== '' && $prodotti_ids !== null ? array_map('strval', (array) $prodotti_ids) : null,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Anagrafiche locali: punti vendita, modalita' di vendita, reparti   */
    /* ------------------------------------------------------------------ */

    public function getSalesPoints($hasActiveLicense = 'true')
    {
        if (!$this->is_ready()) return [];

        $res = $this->request('GET', '/salespoint?hasActiveLicense=' . rawurlencode($hasActiveLicense));
        if (!is_object($res['json']) || !isset($res['json']->salesPoint)) return [];

        $db = $this->wpdb;
        $table = $db->prefix . 'cassasync_punto_vendita';
        $db->query("UPDATE {$table} SET is_cancellato = 1");

        foreach ($res['json']->salesPoint as $i => $salePoint) {
            $id = $db->get_var($db->prepare("SELECT id FROM {$table} WHERE id_punto_vendita = %s", (string) $salePoint->id));
            if ($id) {
                $db->update($table, ['is_cancellato' => 0], ['id' => $id]);
            } else {
                $db->insert($table, [
                    'nome'             => $salePoint->name,
                    'descrizione'      => property_exists($salePoint, 'description') ? $salePoint->description : '',
                    'id_punto_vendita' => (string) $salePoint->id,
                    'is_attivo'        => $i ? 0 : 1,
                    'is_cancellato'    => 0,
                ]);
            }
        }

        $db->query("DELETE FROM {$table} WHERE is_cancellato = 1");
    }

    public function getSalesModes()
    {
        $salesModes = $this->paginate('/salesmodes', 'salesModes');
        if (!$salesModes) return [];

        $db = $this->wpdb;
        $table = $db->prefix . 'cassasync_modalita_vendita';
        $db->query("UPDATE {$table} SET is_cancellata = 1");

        foreach ($salesModes as $mode) {
            if (!property_exists($mode, 'idSalesPoint')) continue;

            $id = $db->get_var($db->prepare("SELECT id FROM {$table} WHERE id_punto_vendita = %s AND id_modalita_vendita = %s", (string) $mode->idSalesPoint, (string) $mode->id));
            if ($id) {
                $db->update($table, ['is_cancellata' => 0], ['id' => $id]);
            } else {
                $db->insert($table, [
                    'nome'                => 'Prezzo ' . $mode->description,
                    'id_punto_vendita'    => (string) $mode->idSalesPoint,
                    'id_modalita_vendita' => (string) $mode->id,
                    'is_attiva'           => 0,
                    'is_attiva_base'      => 0,
                    'is_cancellata'       => 0,
                ]);
            }
        }

        $db->query("DELETE FROM {$table} WHERE is_cancellata = 1");
    }

    public function syncDepartments()
    {
        $departments = $this->paginate('/departments', 'departments');
        if (!$departments) return [];

        $db = $this->wpdb;
        $table = $db->prefix . 'cassasync_reparto';
        $db->query("UPDATE {$table} SET is_cancellato = 1");

        foreach ($departments as $department) {
            $values = [
                'nome'             => $department->description,
                'tipo'             => property_exists($department, 'salesType') ? $department->salesType : 'GOODS',
                'id_punto_vendita' => property_exists($department, 'idSalesPoint') ? (string) $department->idSalesPoint : '',
                'is_cancellato'    => 0,
            ];

            $id = $db->get_var($db->prepare("SELECT id FROM {$table} WHERE id_reparto = %s", (string) $department->id));
            if ($id) {
                $db->update($table, $values, ['id' => $id]);
            } else {
                $db->insert($table, $values + ['id_reparto' => (string) $department->id, 'is_attivo' => 0]);
            }
        }

        $db->query("DELETE FROM {$table} WHERE is_cancellato = 1");

        return $departments;
    }
}
