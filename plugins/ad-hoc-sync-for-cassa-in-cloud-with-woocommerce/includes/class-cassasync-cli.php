<?php

defined('ABSPATH') || exit;

/**
 * Comandi WP-CLI: wp cassasync import | preview | status | clear-cache
 */
class CassaSync_CLI
{
    const MAX_PASSES = 200;

    /**
     * Importa gli articoli da Cassa in Cloud, a passate successive fino alla fine.
     *
     * ## OPTIONS
     *
     * [--incremental]
     * : Scarica solo gli articoli modificati dall'ultima volta, invece dell'elenco completo.
     *
     * ## EXAMPLES
     *
     *     wp cassasync import
     *     wp cassasync import --incremental
     */
    public function import($args, $assoc_args): void
    {
        if (!CassaSync_Importer::active_sales_point()) WP_CLI::error('Nessun punto vendita selezionato: configura la chiave API e il punto vendita.');

        $started = (int) get_option('cassasync_last_import');
        update_option('cassasync_manual_run', 1, false);
        if (!isset($assoc_args['incremental'])) CassaSync_Importer::request_full_download();

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            update_option('cassasync_import_start_time', 0);
            CassaSync_Importer::run();

            if ((int) get_option('cassasync_last_import') > $started) {
                WP_CLI::success('Importazione completata.');
                return;
            }
            if (!(int) get_option('cassasync_import_in_progress') && !get_transient('cassasync_import_running')) {
                WP_CLI::error('Importazione interrotta: controlla il registro (Stato e log) o gli errori con "wp cassasync status".');
            }

            WP_CLI::log('Passata ' . $pass . ' completata, continuo…');
        }

        WP_CLI::error('Importazione non terminata dopo ' . self::MAX_PASSES . ' passate.');
    }

    /**
     * Mostra cosa farebbe l'importazione, senza scrivere nulla.
     *
     * ## EXAMPLES
     *
     *     wp cassasync preview
     */
    public function preview($args, $assoc_args): void
    {
        $result = CassaSync_Preview::run();
        if (isset($result['error'])) WP_CLI::error($result['error']);

        WP_CLI\Utils\format_items('table', [
            ['voce' => 'Articoli su Cassa in Cloud', 'numero' => $result['total']],
            ['voce' => 'Articoli da importare', 'numero' => $result['importable']],
            ['voce' => 'Esclusi dai filtri', 'numero' => $result['excluded']],
            ['voce' => 'Prodotti da creare', 'numero' => $result['create']],
            ['voce' => 'Prodotti da aggiornare', 'numero' => $result['update']],
            ['voce' => 'Prodotti WooCommerce non presenti su CiC (' . $result['missing_mode'] . ')', 'numero' => $result['missing']],
        ], ['voce', 'numero']);
    }

    /**
     * Stato di salute: collegamento, ultima sincronizzazione, errori e chiamate API.
     *
     * ## EXAMPLES
     *
     *     wp cassasync status
     */
    public function status($args, $assoc_args): void
    {
        $health = CassaSync_Health::snapshot();

        WP_CLI\Utils\format_items('table', array_map(static function ($item) {
            return ['stato' => strtoupper($item['level']), 'voce' => $item['label'], 'dettaglio' => $item['text']];
        }, $health['items']), ['stato', 'voce', 'dettaglio']);

        foreach ($health['errors'] as $error) {
            WP_CLI::log(wp_date('d/m/Y H:i', $error['time']) . '  ' . $error['message']);
        }
    }

    /**
     * Svuota la cache di articoli e giacenze.
     *
     * @subcommand clear-cache
     */
    public function clear_cache($args, $assoc_args): void
    {
        CassaSync_Cache::clear_all();
        WP_CLI::success('Cache svuotata.');
    }
}
