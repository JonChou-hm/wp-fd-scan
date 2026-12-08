<?php

defined('ABSPATH') || exit;

/**
 * Controllo dell'ambiente: verifica che il sito abbia quello che serve al plugin e dice cosa sistemare.
 * Si esegue solo su richiesta, perche' alcune prove fanno chiamate di rete.
 */
class CassaSync_Environment
{
    /** Tabelle che il plugin crea nel database di WordPress (senza prefisso). */
    const TABLES = ['cassasync_punto_vendita', 'cassasync_modalita_vendita', 'cassasync_articolo', 'cassasync_articolo_variante', 'cassasync_reparto'];

    /** @return string[] nomi (senza prefisso) delle tabelle del plugin che non esistono */
    public static function missing_tables(): array
    {
        global $wpdb;

        $missing = [];
        foreach (self::TABLES as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . $table)) !== $wpdb->prefix . $table) $missing[] = $table;
        }

        return $missing;
    }

    /** @return array<int,array{level:string,label:string,text:string,hint:string,action:string}> level: ok | warn | ko; action: operazione che la pagina propone per sistemare */
    public static function run(): array
    {
        $items = [];
        $add = static function (string $level, string $label, string $text, string $hint = '', string $action = '') use (&$items) {
            $items[] = ['level' => $level, 'label' => $label, 'text' => $text, 'hint' => $level === 'ok' ? '' : $hint, 'action' => $level === 'ok' ? '' : $action];
        };

        // Software
        $add(version_compare(PHP_VERSION, '7.4', '>=') ? (version_compare(PHP_VERSION, '8.0', '>=') ? 'ok' : 'warn') : 'ko', 'PHP', PHP_VERSION, __('Serve PHP 7.4 o successivo; è consigliato PHP 8.0 o successivo. Chiedi l\'aggiornamento a chi gestisce l\'hosting.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        $wp = get_bloginfo('version');
        $add(version_compare($wp, '5.8', '>=') ? 'ok' : 'ko', 'WordPress', $wp, __('Serve WordPress 5.8 o successivo.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        $wc = defined('WC_VERSION') ? WC_VERSION : '';
        $add($wc && version_compare($wc, '7.0', '>=') ? 'ok' : ($wc ? 'warn' : 'ko'), 'WooCommerce', $wc ?: __('non attivo', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('Attiva WooCommerce, meglio nella versione 7.0 o successiva.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        // Risorse del server
        $memory = ini_get('memory_limit');
        $bytes = function_exists('wp_convert_hr_to_bytes') ? wp_convert_hr_to_bytes((string) $memory) : 0;
        $add($bytes === -1 || $bytes >= 256 * MB_IN_BYTES ? 'ok' : 'warn', __('Memoria disponibile', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), (string) $memory, __('Per cataloghi grandi sono consigliati almeno 256 MB (memory_limit).', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        $time = (int) ini_get('max_execution_time');
        $add($time === 0 || $time >= 60 ? 'ok' : 'warn', __('Tempo massimo di esecuzione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $time === 0 ? __('nessun limite', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : $time . ' s', __('Con meno di 60 secondi l\'importazione si ferma spesso e riprende al giro successivo. Chiedi di alzare max_execution_time.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        $has_images = extension_loaded('gd') || extension_loaded('imagick');
        $add($has_images ? 'ok' : 'warn', __('Elaborazione immagini', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $has_images ? __('presente', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('mancante', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('Servono GD o Imagick per importare le immagini dei prodotti.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        // Cartella dati e database
        $base = CassaSync_Storage::base();
        $add(is_dir($base) && wp_is_writable($base) ? 'ok' : 'ko', __('Cartella dei dati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), str_replace(ABSPATH, '', $base), __('La cartella non è scrivibile: controlla i permessi di wp-content/uploads.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        global $wpdb;
        $missing = self::missing_tables();
        $add($missing ? 'ko' : 'ok', __('Tabelle del plugin', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $missing ? implode(', ', $missing) : __('tutte presenti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('Mancano alcune tabelle: ricrearle non tocca i dati già presenti.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'repair_tables');

        // Pianificazione
        $cron_off = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $late = 0;
        foreach ((array) wp_get_ready_cron_jobs() as $timestamp => $hooks) {
            if ($timestamp > time() - 15 * MINUTE_IN_SECONDS) continue;
            foreach (array_keys($hooks) as $hook) {
                if (strpos($hook, 'cassasync_') === 0) $late++;
            }
        }
        $add($late ? 'warn' : 'ok', __('Esecuzioni automatiche', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $late ? sprintf(/* translators: %d: number of late tasks */ _n('%d operazione in ritardo', '%d operazioni in ritardo', $late, 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $late) : ($cron_off ? __('cron di sistema (WP-Cron disattivato)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('regolari', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')), __('Il cron di WordPress parte solo quando il sito riceve visite. Con poco traffico usa un cron di sistema che chiami wp-cron.php ogni 5 minuti.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        // Indirizzo
        $https = strpos(home_url(), 'https://') === 0;
        $add($https ? 'ok' : 'warn', 'HTTPS', $https ? __('attivo', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('non attivo', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('La sicurezza del sito e del negozio richiede HTTPS.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        // Collegamenti esterni
        $response = wp_remote_get(CassaSync_Cic_Api::DEFAULT_HOST . '/healthcheck', ['timeout' => 8]);
        $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $add($code >= 200 && $code < 300 ? 'ok' : 'ko', __('Raggiungibilità di Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $code ? 'HTTP ' . $code : (is_wp_error($response) ? $response->get_error_message() : '—'), __('Il server non riesce a contattare Cassa in Cloud: controlla firewall e DNS dell\'hosting.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        if (CassaSync_Settings::api_key() === '') {
            $add('warn', __('Chiave di collegamento', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('non inserita', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('Inserisci la chiave API nelle Impostazioni.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        } else {
            $api = new CassaSync_Cic_Api($wpdb);
            $add($api->is_ready() ? 'ok' : 'ko', __('Chiave di collegamento', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $api->is_ready() ? __('accettata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('rifiutata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), __('Cassa in Cloud non accetta la chiave: controlla che sia corretta e che abbia il permesso di lettura.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
        }

        // Le estensioni possono aggiungere i propri controlli.
        return (array) apply_filters('cassasync_environment_items', $items);
    }
}
