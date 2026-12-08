<?php

defined('ABSPATH') || exit;

/**
 * Importazione Cassa in Cloud -> WooCommerce.
 *
 * Flusso (invariato rispetto alla 2.x, ma senza i cicli annidati):
 *   1. scarico articoli e giacenze da CiC (con cache) e costruisco gli indici;
 *   2. fase "WooCommerce -> CiC": ogni prodotto WC viene aggiornato se esiste su CiC, altrimenti
 *      trattato secondo l'impostazione "articoli presenti in WooCommerce ma non in CiC";
 *   3. fase "CiC -> WooCommerce": gli articoli non ancora visti vengono creati o aggiornati.
 * L'avanzamento viene salvato a intervalli: se l'esecuzione si interrompe riprende da dove era arrivata.
 */
class CassaSync_Importer
{
    const CHECKPOINT_EVERY = 25;

    private static $started = 0;
    private static $processed = 0;
    private static $pv = '';

    /* ------------------------------------------------------------------ */
    /*  Utilita'                                                           */
    /* ------------------------------------------------------------------ */

    public static function raise_limits(): void
    {
        if (function_exists('set_time_limit')) set_time_limit(240); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- l'importazione lavora a passi brevi (CASSASYNC_TEMPO_LIMITE) e qui chiede solo un margine
        // Memoria: come fa WordPress nelle operazioni pesanti (WP_MAX_MEMORY_LIMIT, modificabile con il filtro di core).
        wp_raise_memory_limit('cassasync');
    }

    public static function active_sales_point(): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cassasync_punto_vendita WHERE is_cancellato = %d AND is_attivo = %d ORDER BY nome ASC", 0, 1)) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabella del plugin
    }

    /** Nome di un'opzione di avanzamento legata al punto vendita in corso (per le estensioni). */
    public static function opt(string $name): string
    {
        return $name . self::$pv;
    }

    /** @return array<int|string,bool> insieme degli id gia' elaborati */
    public static function load_done(string $option): array
    {
        $list = json_decode((string) get_option($option, '[]'), true);

        return is_array($list) ? array_fill_keys($list, true) : [];
    }

    public static function save_done(string $option, array $done): void
    {
        update_option($option, wp_json_encode(array_keys($done)), false);
    }

    public static function time_is_up(): bool
    {
        return time() - self::$started > CASSASYNC_TEMPO_LIMITE;
    }

    /** Prende uno degli elementi elaborabili in questa esecuzione; false quando il limite e' raggiunto. */
    public static function take_slot(): bool
    {
        return CASSASYNC_LIMIT > self::$processed++;
    }

    /**
     * Protegge da un articolo che manda in errore fatale l'esecuzione: se lo stesso id e' in corso per la
     * terza volta di fila, l'importazione si ferma per 8 ore e avvisa il supporto.
     */
    private static function is_stalled(string $option, $id, string $label): bool
    {
        $guard = get_option($option, []);
        $count = (is_array($guard) && ($guard['id'] ?? null) == $id) ? (int) $guard['n'] + 1 : 1;
        update_option($option, ['id' => $id, 'n' => $count], false);

        if ($count < 3) return false;

        CassaSync_Logger::import('Articolo ' . $label . ' ' . $id . ' bloccato da 3 esecuzioni: sospendo l\'importazione per 8 ore');
        update_option('cassasync_import_start_time', time() + 8 * HOUR_IN_SECONDS);
        delete_option($option);

        return true;
    }

    /* ------------------------------------------------------------------ */
    /*  Esecuzione                                                         */
    /* ------------------------------------------------------------------ */

    public static function run(): void
    {
        self::raise_limits();
        self::$started = time();
        CassaSync_Logger::start_run(CassaSync_Logger::CHANNEL_IMPORT);

        $scheduler = CassaSync_Settings::all(CassaSync_Settings::OPT_SCHEDULER);
        if (!(int) $scheduler['active_cron'] && !get_option('cassasync_manual_run')) {
            CassaSync_Logger::import('Cron non attivo');
            CassaSync_Cron::clear_import();
            return;
        }

        if (get_transient('cassasync_import_running')) {
            CassaSync_Logger::import('Già in esecuzione - transient attivo');
            return;
        }

        if (self::$started < (int) get_option('cassasync_import_start_time')) {
            CassaSync_Logger::import('Già in esecuzione o sospesa - riprendo dopo ' . get_option('cassasync_import_start_dt'));
            return;
        }

        // Un'estensione puo' rimandare l'importazione (per esempio mentre e' in corso una sua operazione sugli stessi prodotti).
        if (!apply_filters('cassasync_import_can_start', true)) {
            CassaSync_Logger::import('Importazione rimandata: è in corso un\'altra operazione sugli stessi prodotti');
            return;
        }

        $pv = self::active_sales_point();
        if (!$pv) {
            CassaSync_Logger::import('Nessun punto vendita attivo: configurare la chiave API e selezionare un punto vendita');
            return;
        }

        set_transient('cassasync_import_running', 1, CASSASYNC_TEMPO_LIMITE + 60);
        try {
            self::execute($pv);
        } catch (CassaSync_Stop $e) {
            // Download da CiC non riuscito: nessun dato parziale e nessuna chiusura. Con 429 si aspetta la finestra successiva.
            CassaSync_Logger::import('Errore: lettura da Cassa in Cloud non riuscita (HTTP ' . $e->getCode() . '), riprovo più tardi');
            update_option('cassasync_import_start_time', $e->getCode() === 429 ? time() + CassaSync_Health::WINDOW : 0);
        } finally {
            delete_transient('cassasync_import_running');
        }
    }

    private static function execute(object $pv): void
    {
        global $wpdb;

        self::$pv = '_' . $pv->id_punto_vendita;
        self::$processed = 0;
        $pv_id = $pv->id_punto_vendita;

        CassaSync_Logger::import('Inizio');

        // Nuova esecuzione: tutti gli articoli risultano "da rivedere" finche' non vengono incontrati.
        if (!get_option('cassasync_import_in_progress')) CassaSync_Product_Writer::flag_all_articles();

        update_option('cassasync_import_start_time', time() + 360);
        update_option('cassasync_import_start_dt', gmdate('Y-m-d H:i:s'));
        update_option('cassasync_import_in_progress', 1);

        $api = new CassaSync_Cic_Api($wpdb);
        if (!$api->is_ready()) {
            CassaSync_Logger::import('Impossibile autenticarsi su Cassa in Cloud: controllare la chiave API');
            update_option('cassasync_import_in_progress', 0);
            update_option('cassasync_import_start_time', 0);
            return;
        }

        do_action('cassasync_import_started', $api);

        // Le estensioni possono aggiungere passaggi; restituire false interrompe l'esecuzione.
        if (!apply_filters('cassasync_import_extra_steps', true, $api, $pv)) return;

        // ---- Dati CiC (con cache) -------------------------------------------------------------
        $loaded = self::products($api, $pv_id);
        $prodotti = $loaded['products'];
        $stocks = self::cached(CassaSync_Cache::IMPORT_STOCKS, static function () use ($api, $pv_id) {
            return $api->getStocks($pv_id);
        }, 'giacenze', $api);

        update_option('cassasync_import_' . $pv_id . '_n_products', $loaded['total']);

        $ctx = CassaSync_Product_Writer::context(true);
        $status_missing = $loaded['status_missing'];

        $stock_index = new CassaSync_Stock_Index($stocks);
        $done_wc = self::load_done(self::opt('cassasync_done_wc'));
        $done_cic = self::load_done(self::opt('cassasync_done_cic'));

        // ---- Fase 1: prodotti WooCommerce ---------------------------------------------------
        if ($prodotti && $stocks) {
            $completed = self::phase_wc($prodotti, $stock_index, $ctx, $status_missing, $done_wc, $done_cic);
            if (!$completed) return;
        }

        // ---- Fase 2: articoli CiC non ancora visti --------------------------------------------
        if (!self::phase_cic($prodotti, $stock_index, $ctx, $done_cic)) return;

        self::finish($pv);
    }

    /** Canali CiC da cui importare gli articoli: di default solo l'e-commerce; un'estensione puo' sceglierne altri. */
    public static function channels(): array
    {
        $channels = array_values(array_intersect((array) apply_filters('cassasync_import_channels', ['ECOMMERCE']), CassaSync_Cic_Api::CHANNELS));

        return $channels ?: ['ECOMMERCE'];
    }

    const CATALOG_META       = 'cassasync_catalog_meta';
    const CATALOG_FULL_EVERY = 7 * DAY_IN_SECONDS;
    const CATALOG_MARGIN_MS  = 5 * MINUTE_IN_SECONDS * 1000;
    const CATALOG_RECHECK    = 60;

    /** Il prossimo scaricamento degli articoli sara' completo (manuale, "Importa ora", cache svuotata). */
    public static function request_full_download(): void
    {
        update_option('cassasync_full_next', 1, false);
    }

    /**
     * Catalogo CiC: scarico completo la prima volta e poi una volta a settimana, in mezzo solo gli articoli
     * modificati (lastUpdateFrom) uniti a quelli gia' noti. Le giacenze non hanno una data di modifica e si
     * scaricano sempre per intero. Un articolo eliminato su CiC, o tolto dal canale scelto, esce dal catalogo
     * al successivo scaricamento completo.
     */
    private static function catalog(CassaSync_Cic_Api $api, string $pv_id): array
    {
        $signature = md5($pv_id . '|' . implode(',', self::channels()));
        $meta = get_option(self::CATALOG_META, []);
        $meta = is_array($meta) ? $meta : [];
        $catalog = CassaSync_Cache::get(CassaSync_Cache::IMPORT_CATALOG, 10 * YEAR_IN_SECONDS);

        $full = $catalog === null
            || ($meta['signature'] ?? '') !== $signature
            || empty($meta['synced'])
            || time() - (int) ($meta['full'] ?? 0) > self::CATALOG_FULL_EVERY
            || get_option('cassasync_full_next');

        // Piu' richieste ravvicinate (passate del cron, anteprima, riconciliazione) non rileggono CiC ogni volta.
        if (!$full && time() - (int) ($meta['checked'] ?? 0) < self::CATALOG_RECHECK) return $catalog;

        $started = (int) round(microtime(true) * 1000);
        $list = $api->getProducts($pv_id, self::channels(), $full ? false : max(1, (int) $meta['synced'] - self::CATALOG_MARGIN_MS));
        if ($api->last_error() !== null) throw new CassaSync_Stop('download articoli', (int) $api->last_error());

        if ($full) {
            $catalog = $list;
            $meta['full'] = time();
            delete_option('cassasync_full_next');
            CassaSync_Logger::import('Scaricati da CiC: ' . count($catalog) . ' articoli (scaricamento completo)');
        } else {
            $position = [];
            foreach ($catalog as $i => $known) $position[$known->id] = $i;
            foreach ($list as $changed) {
                if (isset($position[$changed->id])) $catalog[$position[$changed->id]] = $changed;
                else $catalog[] = $changed;
            }
            CassaSync_Logger::import('Articoli modificati su CiC: ' . count($list) . ' su ' . count($catalog));
        }

        CassaSync_Cache::set(CassaSync_Cache::IMPORT_CATALOG, $catalog);
        update_option(self::CATALOG_META, ['signature' => $signature, 'synced' => $started, 'full' => $meta['full'] ?? time(), 'checked' => time()], false);

        return $catalog;
    }

    /**
     * Articoli CiC da importare: dal catalogo, eventualmente filtrati da un'estensione (cassasync_import_products).
     * Gli articoli esclusi non vanno considerati "assenti da CiC": per i prodotti WooCommerce corrispondenti
     * non scatta ne' la bozza ne' il cestino.
     *
     * @return array{products:array,total:int,excluded:int,status_missing:string}
     */
    public static function products(CassaSync_Cic_Api $api, string $pv_id): array
    {
        $all = self::catalog($api, $pv_id);

        $products = array_values((array) apply_filters('cassasync_import_products', $all));
        $status_missing = CassaSync_Product_Writer::context()->status_missing;
        $excluded = count($all) - count($products);
        if ($excluded > 0) {
            CassaSync_Logger::import('Filtri di importazione: ' . $excluded . ' articoli esclusi');
            $status_missing = 'ignore';
        }

        return ['products' => $products, 'total' => count($all), 'excluded' => $excluded, 'status_missing' => $status_missing];
    }

    /** @return array cache o download */
    public static function cached(string $key, callable $loader, string $label, ?CassaSync_Cic_Api $api = null): array
    {
        $data = CassaSync_Cache::get($key, CASSASYNC_CACHE_IMPORT_TTL);
        if ($data !== null) {
            CassaSync_Logger::import('Cache valida: ' . count($data) . ' ' . $label);
            return $data;
        }

        $data = $loader();
        // Una lettura fallita restituisce una lista vuota: metterla in cache o importarla farebbe sembrare vuoto il catalogo.
        if ($api && $api->last_error() !== null) throw new CassaSync_Stop('download ' . esc_html($label), (int) $api->last_error());
        CassaSync_Cache::set($key, $data);
        CassaSync_Logger::import('Scaricati da CiC: ' . count($data) . ' ' . $label);

        return $data;
    }

    /* ------------------------------------------------------------------ */
    /*  Fase 1                                                             */
    /* ------------------------------------------------------------------ */

    public static function build_cic_index(array $prodotti, object $ctx): array
    {
        $simple = [];
        $variants = [];
        foreach ($prodotti as $i => $prodotto) {
            if (empty($prodotto->multivariant)) {
                foreach (CassaSync_Matcher::keys($prodotto, $ctx->field_cic, $ctx->field_wc) as [$kind, $value]) {
                    $simple[CassaSync_Matcher::index_key($kind, $value)] = $simple[CassaSync_Matcher::index_key($kind, $value)] ?? $i;
                }
            } elseif (!empty($prodotto->variants)) {
                foreach ($prodotto->variants as $iv => $variante) {
                    foreach (CassaSync_Matcher::keys($variante, $ctx->field_cic, $ctx->field_wc) as [$kind, $value]) {
                        $key = CassaSync_Matcher::index_key($kind, $value);
                        if (!isset($variants[$key])) $variants[$key] = [$i, $iv];
                    }
                }
            }
        }

        return [$simple, $variants];
    }

    public static function wc_values(array $item): array
    {
        return [
            CassaSync_Matcher::SKU  => trim((string) ($item['sku'] ?? '')),
            CassaSync_Matcher::GTIN => trim((string) ($item['gtin'] ?? '')),
            CassaSync_Matcher::ID   => (string) (int) $item['id'],
        ];
    }

    /** @return bool false se l'esecuzione e' stata interrotta */
    private static function phase_wc(array $prodotti, CassaSync_Stock_Index $stocks, object $ctx, string $status_missing, array &$done_wc, array &$done_cic): bool
    {
        CassaSync_Logger::import('Fase 1: prodotti WooCommerce');

        $wc_index = CassaSync_Wc_Index::build();
        [$simple_index, $variant_index] = self::build_cic_index($prodotti, $ctx);
        $guard = 'cassasync_done_wc' . self::$pv . '_lp';

        foreach ($wc_index->products as $row) {
            if (isset($done_wc[$row['id']])) continue;

            if (self::time_is_up()) return self::pause($done_wc, $done_cic, 'tempo limite');
            if (CASSASYNC_LIMIT <= self::$processed++) return self::pause($done_wc, $done_cic, 'limite elementi');
            if (self::is_stalled($guard, $row['id'], 'prodotto WC')) {
                self::checkpoint($done_wc, $done_cic);
                return false;
            }

            try {
                self::process_wc_row($row, $prodotti, $simple_index, $variant_index, $stocks, $ctx, $status_missing, $done_cic);
            } catch (Throwable $e) {
                CassaSync_Logger::import('Errore sul prodotto WC ' . $row['id'] . ': ' . $e->getMessage());
            }

            $done_wc[$row['id']] = true;
            if (count($done_wc) % self::CHECKPOINT_EVERY === 0) self::checkpoint($done_wc, $done_cic);
        }

        delete_option($guard);
        self::checkpoint($done_wc, $done_cic);

        return true;
    }

    private static function process_wc_row(array $row, array $prodotti, array $simple_index, array $variant_index, CassaSync_Stock_Index $stocks, object $ctx, string $status_missing, array &$done_cic): void
    {
        global $wpdb;

        $managed = in_array($row['type'], ['simple', 'gift-card', 'variable'], true);
        $match = null;       // indice dell'articolo CiC
        $pairs = [];         // id variazione WC => indice variante CiC (solo prodotti variabili)

        if ($row['type'] === 'variable') {
            $best = null;
            foreach ($row['children'] as $child) {
                foreach (self::wc_values($child) as $kind => $value) {
                    if ($value === '' || $value === '0') continue;
                    $hit = $variant_index[CassaSync_Matcher::index_key($kind, $value)] ?? null;
                    if (!$hit) continue;
                    if ($best === null || $hit[0] < $best) {
                        $best = $hit[0];
                        $pairs = [];
                    }
                    if ($hit[0] === $best) {
                        $pairs[$child['id']] = $hit[1];
                        break;
                    }
                }
            }
            $match = $best;
        } elseif (in_array($row['type'], ['simple', 'gift-card'], true)) {
            foreach (self::wc_values($row) as $kind => $value) {
                if ($value === '' || $value === '0') continue;
                $hit = $simple_index[CassaSync_Matcher::index_key($kind, $value)] ?? null;
                if ($hit !== null && ($match === null || $hit < $match)) $match = $hit;
            }
        }

        // Non presente su CiC.
        if ($match === null) {
            if (!$managed || $row['status'] === 'trash') return;
            self::handle_missing($row, $status_missing);
            return;
        }

        $prodotto = $prodotti[$match];
        $wc = wc_get_product($row['id']);
        if (!$wc) return;

        // Un altro prodotto WC risulta gia' collegato allo stesso articolo CiC: questo e' un doppione.
        $mapped = $wpdb->get_var($wpdb->prepare("SELECT id_wp FROM {$wpdb->prefix}cassasync_articolo WHERE id_articolo = %s AND (id_punto_vendita = %d OR id_punto_vendita IS NULL) LIMIT 1", $prodotto->id, (int) self::pv_id()));
        if ($mapped && (int) $mapped !== (int) $row['id'] && self::mapped_product_exists((int) $mapped)) {
            CassaSync_Logger::import('Prodotto doppione ' . $wc->get_sku() . ' (ID ' . $row['id'] . '): spostato nel cestino');
            foreach ($wc->get_children() as $child_id) wp_trash_post($child_id);
            wp_trash_post($row['id']);
            return;
        }

        $ok_variants = 0;
        $unmatched = [];
        if ($row['type'] === 'variable') {
            CassaSync_Product_Writer::update_attributes($prodotto, $wc);

            foreach ($row['children'] as $child) {
                if (!isset($pairs[$child['id']])) {
                    $unmatched[] = $child['id'];
                    continue;
                }
                $variation = wc_get_product($child['id']);
                if (!$variation) continue;

                $variante = $prodotto->variants[$pairs[$child['id']]];
                if (CassaSync_Product_Writer::update_variant($variation, $variante, $wc, $prodotto, $stocks) !== false) $ok_variants++;
            }

            if (!$ok_variants) return; // nessuna variante aggiornata: lascio il prodotto com'e'
        }

        if (CassaSync_Product_Writer::update_product($wc, $prodotto, $stocks) === false) return;

        if ($status_missing === 'trash') {
            foreach ($unmatched as $id) wp_trash_post($id);
        }

        $all_matched = !$unmatched && ($row['type'] !== 'variable' || count($row['children']) === count($prodotto->variants ?? []));
        if ($all_matched) $done_cic[$prodotto->id] = true;
    }

    private static function pv_id(): string
    {
        return ltrim(self::$pv, '_');
    }

    private static function mapped_product_exists(int $id): bool
    {
        $post = get_post($id);

        return $post && $post->post_status !== 'trash';
    }

    /** Prodotto WooCommerce che non esiste su Cassa in Cloud: bozza o cestino secondo impostazione. */
    private static function handle_missing(array $row, string $mode): void
    {
        if ($mode === 'ignore') return;

        if ($mode === 'trash') {
            CassaSync_Logger::import('Prodotto assente su CiC, cestino: ' . $row['id']);
            wp_trash_post($row['id']);
            return;
        }

        if ($row['status'] !== 'draft') {
            CassaSync_Logger::import('Prodotto assente su CiC, bozza: ' . $row['id']);
            wp_update_post(['ID' => $row['id'], 'post_status' => 'draft']);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Fase 2                                                             */
    /* ------------------------------------------------------------------ */

    private static function phase_cic(array $prodotti, CassaSync_Stock_Index $stocks, object $ctx, array &$done_cic): bool
    {
        $pending = array_filter($prodotti, static function ($p) use ($done_cic) {
            return !isset($done_cic[$p->id]);
        });
        if (!$pending) return true;

        CassaSync_Logger::import('Fase 2: ' . count($pending) . ' articoli CiC da creare o allineare');

        $wc_index = CassaSync_Wc_Index::build();
        $done_wc = [];
        $guard = 'cassasync_done_cic' . self::$pv . '_lp';

        foreach ($pending as $prodotto) {
            if (self::time_is_up()) return self::pause($done_wc, $done_cic, 'tempo limite');
            if (CASSASYNC_LIMIT <= self::$processed++) return self::pause($done_wc, $done_cic, 'limite elementi');
            if (self::is_stalled($guard, $prodotto->id, 'articolo CiC')) {
                self::checkpoint($done_wc, $done_cic);
                return false;
            }

            try {
                if (self::sync_cic_product($prodotto, $stocks, $wc_index, $ctx)) $done_cic[$prodotto->id] = true;
            } catch (Throwable $e) {
                CassaSync_Logger::import('Errore sull\'articolo CiC ' . $prodotto->id . ': ' . $e->getMessage());
            }

            if (count($done_cic) % self::CHECKPOINT_EVERY === 0) self::checkpoint($done_wc, $done_cic);
        }

        delete_option($guard);
        self::checkpoint($done_wc, $done_cic);

        return true;
    }

    /**
     * Crea o aggiorna su WooCommerce un singolo articolo CiC. Usata dalla fase 2 (e disponibile per le estensioni).
     */
    public static function sync_cic_product($prodotto, CassaSync_Stock_Index $stocks, CassaSync_Wc_Index $wc_index, ?object $ctx = null): bool
    {
        $ctx = $ctx ?: CassaSync_Product_Writer::context();
        $wc = null;
        $pairs = [];

        if (empty($prodotto->multivariant)) {
            $pos = $wc_index->find_simple(CassaSync_Matcher::keys($prodotto, $ctx->field_cic, $ctx->field_wc));
            if ($pos !== null) $wc = wc_get_product($wc_index->products[$pos]['id']);

            $id = CassaSync_Product_Writer::update_product($wc ?: new WC_Product_Simple(), $prodotto, $stocks, !$wc);

            return (bool) $id;
        }

        // Articolo con varianti: il prodotto WC e' quello che contiene una variazione abbinata, oppure uno
        // variabile con lo stesso codice del padre.
        $by_child = $wc_index->find_variable($prodotto, $ctx->field_cic, $ctx->field_wc);
        $by_parent = $wc_index->find_product(CassaSync_Matcher::keys($prodotto, $ctx->field_cic, $ctx->field_wc), ['variable']);

        $pos = null;
        if ($by_child !== null) {
            $pos = $by_child[0];
            $pairs = $by_child[1];
        }
        if ($by_parent !== null && ($pos === null || $by_parent < $pos)) {
            $pos = $by_parent;
            $pairs = [];
        }

        $row = $pos !== null ? $wc_index->products[$pos] : null;
        $wc = $row ? wc_get_product($row['id']) : null;
        $variants = $prodotto->variants ?? [];

        $unmatched = array_keys($variants);
        if ($wc) {
            CassaSync_Product_Writer::update_attributes($prodotto, $wc);
            foreach ($pairs as $iv => $child_pos) {
                $variation = wc_get_product($row['children'][$child_pos]['id']);
                if (!$variation) continue;
                if (CassaSync_Product_Writer::update_variant($variation, $variants[$iv], $wc, $prodotto, $stocks) !== false) {
                    $unmatched = array_diff($unmatched, [$iv]);
                }
            }
            if (CassaSync_Product_Writer::update_product($wc, $prodotto, $stocks) === false) return false;
        }

        if (!$unmatched) return true;

        // Varianti mancanti: creo (o completo) il prodotto variabile e aggiungo le variazioni.
        $parent = $wc ?: new WC_Product_Variable();
        $parent_id = CassaSync_Product_Writer::update_product($parent, $prodotto, new CassaSync_Stock_Index([]), !$wc);
        if (!$parent_id) return false;
        $parent = wc_get_product($parent_id) ?: $parent;

        foreach ($unmatched as $iv) {
            CassaSync_Product_Writer::create_variant($parent_id, $parent, $variants[$iv], $prodotto, $stocks);
        }

        return true;
    }

    /* ------------------------------------------------------------------ */
    /*  Avanzamento e chiusura                                             */
    /* ------------------------------------------------------------------ */

    private static function checkpoint(array $done_wc, array $done_cic): void
    {
        if ($done_wc) self::save_done(self::opt('cassasync_done_wc'), $done_wc);
        self::save_done(self::opt('cassasync_done_cic'), $done_cic);
    }

    /** Interrompe l'esecuzione salvando i progressi: riprende al prossimo giro del cron. */
    private static function pause(array $done_wc, array $done_cic, string $reason): bool
    {
        self::checkpoint($done_wc, $done_cic);
        update_option('cassasync_import_start_time', 0);
        CassaSync_Logger::import('Pausa (' . $reason . '): riprendo alla prossima esecuzione');

        return false;
    }

    private static function finish(object $pv): void
    {
        $scheduler = CassaSync_Settings::all(CassaSync_Settings::OPT_SCHEDULER);

        // Il giro di lavoro (ogni 5 minuti) e' finito: resta solo la schedulazione periodica scelta dall'utente.
        wp_clear_scheduled_hook('cassasync_import_hook');
        if ((int) $scheduler['active_cron']) CassaSync_Cron::schedule_frequency($scheduler['frequency_cron']);
        CassaSync_Cron::reschedule_maintenance();

        $suffix = '_' . $pv->id_punto_vendita;
        update_option('cassasync_import_first_run', true);
        foreach (['cassasync_done_wc', 'cassasync_done_cic'] as $name) update_option($name . $suffix, '[]', false);
        foreach (['cassasync_done_wc', 'cassasync_done_cic'] as $name) {
            delete_option($name . $suffix . '_lp');
            delete_option($name . $suffix . '_lp2');
        }
        update_option('cassasync_import_in_progress', 0);
        update_option('cassasync_import_start_time', 0);
        update_option('cassasync_last_import', time(), false);
        do_action('cassasync_import_finished', $pv);
        delete_option('cassasync_manual_run');

        CassaSync_Product_Writer::remove_flagged_articles();
        // Il catalogo resta (si aggiorna in modo incrementale); le giacenze si rileggono per intero a ogni esecuzione.
        CassaSync_Cache::clear(CassaSync_Cache::IMPORT_STOCKS);

        CassaSync_Logger::import('Fine');
    }
}
