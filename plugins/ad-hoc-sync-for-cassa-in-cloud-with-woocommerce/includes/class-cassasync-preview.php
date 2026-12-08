<?php

defined('ABSPATH') || exit;

/**
 * Anteprima dell'importazione (dry run): stessi abbinamenti dell'importazione vera, ma non scrive nulla
 * su WooCommerce. Scarica gli articoli da CiC (e li lascia in cache per l'importazione che segue).
 */
class CassaSync_Preview
{
    const SAMPLE = 8;

    /**
     * @return array{error?:string,total?:int,importable?:int,excluded?:int,create?:int,update?:int,missing?:int,missing_mode?:string,samples?:array}
     */
    public static function run(): array
    {
        global $wpdb;

        $pv = CassaSync_Importer::active_sales_point();
        if (!$pv) return ['error' => __('Seleziona un punto vendita.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];

        $api = new CassaSync_Cic_Api($wpdb);
        if (!$api->is_ready()) return ['error' => __('Autenticazione non riuscita: controlla la chiave API.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];

        CassaSync_Importer::raise_limits();

        try {
            $loaded = CassaSync_Importer::products($api, (string) $pv->id_punto_vendita);
        } catch (CassaSync_Stop $e) {
            return ['error' => sprintf(/* translators: %d: HTTP status code */ __('Lettura da Cassa in Cloud non riuscita (HTTP %d): riprova tra qualche minuto.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $e->getCode())];
        }
        $products = $loaded['products'];
        $ctx = CassaSync_Product_Writer::context(true);
        $wc_index = CassaSync_Wc_Index::build();

        // Articoli CiC: aggiornati se esiste un prodotto WooCommerce corrispondente, altrimenti creati.
        $create = [];
        $update = 0;
        $matched_rows = [];
        foreach ($products as $prodotto) {
            $pos = self::locate($prodotto, $wc_index, $ctx);
            if ($pos === null) {
                $create[] = (string) ($prodotto->description ?? $prodotto->id);
                continue;
            }
            $update++;
            $matched_rows[$pos] = true;
        }

        // Prodotti WooCommerce non abbinati a nessun articolo importato.
        $missing = [];
        $mode = $loaded['status_missing'];
        if ($mode !== 'ignore') {
            foreach ($wc_index->products as $pos => $row) {
                if (isset($matched_rows[$pos]) || !in_array($row['type'], ['simple', 'gift-card', 'variable'], true) || $row['status'] === 'trash') continue;
                if ($mode === 'draft' && $row['status'] === 'draft') continue;
                $missing[] = get_the_title($row['id']) ?: ('#' . $row['id']);
            }
        }

        return [
            'total'        => $loaded['total'],
            'importable'   => count($products),
            'excluded'     => $loaded['excluded'],
            'create'       => count($create),
            'update'       => $update,
            'missing'      => count($missing),
            'missing_mode' => $mode,
            'samples'      => ['create' => array_slice($create, 0, self::SAMPLE), 'missing' => array_slice($missing, 0, self::SAMPLE)],
        ];
    }

    /** Posizione nell'indice WooCommerce del prodotto che corrisponde all'articolo CiC, o null. */
    public static function locate($prodotto, CassaSync_Wc_Index $wc_index, object $ctx): ?int
    {
        $keys = CassaSync_Matcher::keys($prodotto, $ctx->field_cic, $ctx->field_wc);

        if (empty($prodotto->multivariant)) return $wc_index->find_simple($keys);

        $by_child = $wc_index->find_variable($prodotto, $ctx->field_cic, $ctx->field_wc);
        $by_parent = $wc_index->find_product($keys, ['variable']);
        $pos = $by_child !== null ? $by_child[0] : null;

        return $by_parent !== null && ($pos === null || $by_parent < $pos) ? $by_parent : $pos;
    }
}
