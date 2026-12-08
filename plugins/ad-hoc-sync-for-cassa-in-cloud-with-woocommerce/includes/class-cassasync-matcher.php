<?php

defined('ABSPATH') || exit;

/**
 * Abbinamento articoli Cassa in Cloud <-> prodotti WooCommerce.
 *
 * Nella 2.x l'abbinamento era un ciclo annidato (per ogni prodotto WC si scorrevano tutti gli
 * articoli CiC chiamando checkArticle(), e per le varianti si ricaricavano i figli dal DB a ogni
 * giro): costo O(N x M) con migliaia di query. Qui ogni articolo CiC espone le "chiavi" con cui puo'
 * essere riconosciuto e il lato WooCommerce viene indicizzato una volta sola: la ricerca diventa O(1).
 *
 * Le regole di abbinamento sono quelle storiche di checkArticle(); l'unica differenza voluta e' che
 * i valori vuoti non combaciano piu' tra loro (prima un prodotto WC senza SKU veniva abbinato a un
 * articolo CiC senza barcode).
 */
class CassaSync_Matcher
{
    const SKU  = 'sku';
    const GTIN = 'gtin';
    const ID   = 'id';

    /** Tipo di campo WooCommerce scelto nelle impostazioni (1 = SKU, 2 = GTIN/EAN, 3 = ID). */
    public static function wc_kind(int $field_wc): string
    {
        if ($field_wc === 2) return self::GTIN;
        if ($field_wc === 3) return self::ID;

        return self::SKU;
    }

    /**
     * Chiavi con cui un articolo (o una variante) CiC puo' essere riconosciuto.
     *
     * @return array<int,array{0:string,1:string}> elenco di [tipo campo WC, valore]
     */
    public static function keys($articolo, int $field_cic, int $field_wc): array
    {
        $kind = self::wc_kind($field_wc);
        $keys = [];

        if ($field_cic === 2) {
            if (property_exists($articolo, 'internalId')) {
                $keys[] = [$kind, trim((string) $articolo->internalId)];
            } elseif (!empty($articolo->barcodes)) {
                // Senza ID interno si ripiega sui barcode, che qui vanno confrontati solo con il GTIN.
                foreach (self::barcode_values($articolo) as $value) {
                    $keys[] = [self::GTIN, preg_replace('/[a-zA-Z]/', '', trim($value))];
                }
            }
        } elseif (!empty($articolo->barcodes)) {
            foreach (self::barcode_values($articolo) as $value) $keys[] = [$kind, trim($value)];
        }

        // Ripiego storico: l'id dell'articolo CiC come SKU / ID / GTIN.
        $id = trim((string) ($articolo->id ?? ''));
        $keys[] = [$kind, $kind === self::SKU ? $id : preg_replace('/[a-zA-Z]/', '', $id)];

        return array_values(array_filter($keys, static function ($k) {
            return $k[1] !== '';
        }));
    }

    /**
     * Valori dei barcode da usare: tutti gli EAN13 se presenti, altrimenti solo il primo barcode.
     *
     * @return string[]
     */
    public static function barcode_values($articolo): array
    {
        if (empty($articolo->barcodes) || !is_array($articolo->barcodes)) return [];

        $ean13 = [];
        foreach ($articolo->barcodes as $barcode) {
            if (property_exists($barcode, 'format') && strtolower((string) $barcode->format) === 'ean13') $ean13[] = (string) $barcode->value;
        }

        return $ean13 ?: [(string) $articolo->barcodes[0]->value];
    }

    /** Il codice (EAN13 o primo barcode) da scrivere su WooCommerce, o null. */
    public static function primary_barcode($articolo): ?string
    {
        $values = self::barcode_values($articolo);

        return $values ? trim($values[0]) : null;
    }

    /**
     * Verifica puntuale di un articolo CiC contro un prodotto WooCommerce.
     * Sostituisce checkArticle() ed e' usata quando si hanno pochi prodotti (ordini, webhook).
     */
    public static function matches($articolo, $wc_product, int $field_cic, int $field_wc): bool
    {
        $values = [
            self::SKU  => trim((string) $wc_product->get_sku()),
            self::GTIN => trim((string) (method_exists($wc_product, 'get_global_unique_id') ? $wc_product->get_global_unique_id() : '')),
            self::ID   => trim((string) $wc_product->get_id()),
        ];

        foreach (self::keys($articolo, $field_cic, $field_wc) as [$kind, $value]) {
            if ($values[$kind] === $value) return true;
        }

        return false;
    }

    /** Chiave di indice usata sia dal lato CiC sia dal lato WooCommerce. */
    public static function index_key(string $kind, string $value): string
    {
        return $kind . '|' . $value;
    }
}

/**
 * Indice dei prodotti WooCommerce: chiave -> primo prodotto (o variazione) che la possiede.
 */
class CassaSync_Wc_Index
{
    /** @var array<int,array> prodotti WC in ordine di ID: id, type, status, sku, gtin, children[] */
    public $products = [];

    /** @var array<string,int> chiave => posizione del prodotto WC (solo livello prodotto) */
    private $by_key = [];

    /** @var array<string,array{0:int,1:int}> chiave => [posizione del prodotto variabile, posizione della variazione] */
    private $by_child_key = [];

    public static function build(): self
    {
        $index = new self();
        foreach (self::load_rows() as $row) $index->add($row);

        return $index;
    }

    public function add(array $product): void
    {
        $pos = count($this->products);
        $product['children'] = $product['children'] ?? [];
        $this->products[] = $product;

        foreach (self::values($product) as $key) {
            $key = $product['type'] . '#' . $key;
            if (!isset($this->by_key[$key])) $this->by_key[$key] = $pos;
        }

        // Le variazioni contano solo se il padre e' variabile, come faceva get_children() nella 2.x.
        if ($product['type'] === 'variable') {
            foreach ($product['children'] as $c => $child) {
                foreach (self::values($child) as $key) {
                    if (!isset($this->by_child_key[$key])) $this->by_child_key[$key] = [$pos, $c];
                }
            }
        }
    }

    /** @return string[] chiavi di indice di un prodotto o di una variazione */
    private static function values(array $item): array
    {
        $values = [
            CassaSync_Matcher::SKU  => trim((string) ($item['sku'] ?? '')),
            CassaSync_Matcher::GTIN => trim((string) ($item['gtin'] ?? '')),
            CassaSync_Matcher::ID   => (string) (int) $item['id'],
        ];

        $keys = [];
        foreach ($values as $kind => $value) {
            if ($value === '' || $value === '0') continue;
            $keys[] = CassaSync_Matcher::index_key($kind, $value);
        }

        return $keys;
    }

    /**
     * Prima posizione WC (per ID crescente) con uno dei tipi indicati che porta una delle chiavi.
     *
     * @param string[] $types
     */
    public function find_product(array $keys, array $types): ?int
    {
        $best = null;
        foreach ($keys as [$kind, $value]) {
            foreach ($types as $type) {
                $pos = $this->by_key[$type . '#' . CassaSync_Matcher::index_key($kind, $value)] ?? null;
                if ($pos !== null && ($best === null || $pos < $best)) $best = $pos;
            }
        }

        return $best;
    }

    public function find_simple(array $keys): ?int
    {
        return $this->find_product($keys, ['simple', 'gift-card']);
    }

    /**
     * Cerca un articolo con varianti tramite le sue varianti.
     *
     * @return array{0:int,1:array<int,int>}|null [posizione prodotto WC, variante CiC => variazione WC]
     */
    public function find_variable($prodotto, int $field_cic, int $field_wc): ?array
    {
        if (empty($prodotto->variants)) return null;

        $best = null;
        $pairs = [];
        foreach ($prodotto->variants as $iv => $variante) {
            foreach (CassaSync_Matcher::keys($variante, $field_cic, $field_wc) as [$kind, $value]) {
                $hit = $this->by_child_key[CassaSync_Matcher::index_key($kind, $value)] ?? null;
                if (!$hit) continue;

                if ($best === null || $hit[0] < $best) {
                    $best = $hit[0];
                    $pairs = [];
                }
                if ($hit[0] === $best) $pairs[$iv] = $hit[1];
                break;
            }
        }

        return $best === null ? null : [$best, $pairs];
    }

    /**
     * Righe prodotti/variazioni con SKU e GTIN.
     * Strategia veloce: una query sulla tabella di lookup di WooCommerce. Se non e' disponibile si ripiega sugli oggetti WC.
     */
    private static function load_rows(): array
    {
        global $wpdb;

        $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lookup)) === $lookup) {
            $has_gtin = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$lookup} LIKE %s", 'global_unique_id'));
            // Due query a testo fisso: la colonna del GTIN non entra nella stringa SQL da una variabile.
            $posts = $has_gtin
                ? $wpdb->get_results(
                    "SELECT p.ID AS id, p.post_parent AS parent, p.post_type AS ptype, p.post_status AS status, l.sku AS sku, l.global_unique_id AS gtin
                     FROM {$wpdb->posts} p
                     LEFT JOIN {$lookup} l ON l.product_id = p.ID
                     WHERE p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')
                     ORDER BY p.ID ASC",
                    ARRAY_A
                )
                : $wpdb->get_results(
                    "SELECT p.ID AS id, p.post_parent AS parent, p.post_type AS ptype, p.post_status AS status, l.sku AS sku, '' AS gtin
                     FROM {$wpdb->posts} p
                     LEFT JOIN {$lookup} l ON l.product_id = p.ID
                     WHERE p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')
                     ORDER BY p.ID ASC",
                    ARRAY_A
                );

            if (is_array($posts) && !$wpdb->last_error) {
                $types = [];
                $rows = $wpdb->get_results(
                    "SELECT tr.object_id AS id, t.slug AS slug
                     FROM {$wpdb->term_relationships} tr
                     INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
                     INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id",
                    ARRAY_A
                );
                foreach ((array) $rows as $row) $types[(int) $row['id']] = $row['slug'];

                return self::group($posts, $types);
            }
        }

        return self::load_rows_from_objects();
    }

    /** @param array[] $posts @param array<int,string> $types */
    public static function group(array $posts, array $types): array
    {
        $products = [];
        $variations = [];
        foreach ($posts as $post) {
            $id = (int) $post['id'];
            if ($post['ptype'] === 'product_variation') {
                $variations[(int) $post['parent']][] = ['id' => $id, 'sku' => (string) $post['sku'], 'gtin' => (string) $post['gtin']];
                continue;
            }
            $products[$id] = ['id' => $id, 'type' => $types[$id] ?? 'simple', 'status' => $post['status'], 'sku' => (string) $post['sku'], 'gtin' => (string) $post['gtin'], 'children' => []];
        }
        foreach ($variations as $parent => $children) {
            if (isset($products[$parent])) $products[$parent]['children'] = $children;
        }

        return array_values($products);
    }

    private static function load_rows_from_objects(): array
    {
        $rows = [];
        foreach (wc_get_products(['limit' => -1, 'orderby' => 'id', 'order' => 'asc']) as $product) {
            $row = [
                'id'       => $product->get_id(),
                'type'     => $product->get_type(),
                'status'   => $product->get_status(),
                'sku'      => (string) $product->get_sku(),
                'gtin'     => method_exists($product, 'get_global_unique_id') ? (string) $product->get_global_unique_id() : '',
                'children' => [],
            ];
            if ($product->is_type('variable')) {
                foreach ($product->get_children() as $child_id) {
                    $child = wc_get_product($child_id);
                    if (!$child) continue;
                    $row['children'][] = [
                        'id'   => $child->get_id(),
                        'sku'  => (string) $child->get_sku(),
                        'gtin' => method_exists($child, 'get_global_unique_id') ? (string) $child->get_global_unique_id() : '',
                    ];
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }
}

/**
 * Giacenze CiC indicizzate per articolo e variante: prima ogni prodotto riscorreva tutte le giacenze.
 */
class CassaSync_Stock_Index
{
    private $by_product = [];
    private $by_variant = [];

    public function __construct(array $stocks = [])
    {
        foreach ($stocks as $stock) {
            if (!isset($stock->idProduct)) continue;
            $this->by_product[$stock->idProduct][] = $stock;
            if (isset($stock->idProductVariant)) {
                $key = $stock->idProduct . '|' . $stock->idProductVariant;
                if (!isset($this->by_variant[$key])) $this->by_variant[$key] = $stock;
            }
        }
    }

    /** Giacenza dell'articolo: per i prodotti con varianti e' la somma di tutte le varianti. */
    public function for_product($prodotto)
    {
        $list = $this->by_product[$prodotto->id] ?? [];
        if (!$list) return false;

        if (empty($prodotto->multivariant)) return $list[0];

        $total = clone $list[0];
        $total->quantity = 0;
        foreach ($list as $stock) {
            if (property_exists($stock, 'manageStock') && $stock->manageStock === true) $total->manageStock = true;
            $total->quantity += property_exists($stock, 'quantity') ? $stock->quantity : 0;
        }

        return $total;
    }

    public function for_variant($prodotto, $variante)
    {
        return $this->by_variant[$prodotto->id . '|' . $variante->id] ?? false;
    }
}
