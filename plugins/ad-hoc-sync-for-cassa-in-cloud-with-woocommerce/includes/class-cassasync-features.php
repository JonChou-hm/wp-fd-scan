<?php

defined('ABSPATH') || exit;

/**
 * Cosa offre questo plugin (completo e senza limiti) e il collegamento alla pagina dell'autore.
 */
class CassaSync_Features
{
    /** Funzioni di questo plugin, elencate nella Panoramica. */
    public static function free_features(): array
    {
        return [
            __('Importazione articoli, prezzi e giacenze da Cassa in Cloud, senza limiti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Prodotti semplici e con varianti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Prezzo scontato da modalità di vendita', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Avvio manuale e controllo ogni 8 ore o ogni giorno', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Configurazione guidata e anteprima dell\'importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Stato di salute, controllo del sito e comandi WP-CLI', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            __('Registro attività', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        ];
    }

    /** Frequenze di controllo selezionabili. */
    public static function allowed_frequencies(): array
    {
        return [
            'eight_hours' => __('Ogni 8 ore', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            'daily'       => __('Ogni giorno (alle 4 di notte)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        ];
    }

    public static function upgrade_url(string $campaign = 'plugin'): string
    {
        return add_query_arg(['utm_source' => 'plugin', 'utm_medium' => $campaign], 'https://adhocweb.it/ad-hoc-sync-for-cassa-in-cloud-with-woocommerce');
    }
}
