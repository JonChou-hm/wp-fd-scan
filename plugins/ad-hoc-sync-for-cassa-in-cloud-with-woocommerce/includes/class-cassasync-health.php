<?php

defined('ABSPATH') || exit;

/**
 * Stato di salute: errori recenti e consumo delle chiamate API.
 *
 * Cassa in Cloud accetta 360 chiamate ogni 10 minuti per ciascun endpoint. Le chiamate vengono contate in memoria
 * durante la richiesta e salvate una sola volta a fine esecuzione.
 */
class CassaSync_Health
{
    const OPT_USAGE  = 'cassasync_api_usage';
    const OPT_ERRORS = 'cassasync_recent_errors';
    const WINDOW     = 600;
    const LIMIT      = 360;
    const KEEP       = 10;

    private static $calls = [];
    private static $hooked = false;

    /**
     * Cassa in Cloud conta le chiamate per metodo e percorso: "GET /products/123?start=0" -> "GET /products/{id}".
     * Un segmento e' un id quando contiene cifre o e' lungo; le parole minuscole (variants, batch...) restano.
     */
    public static function endpoint(string $method, string $path): string
    {
        $segments = array_filter(explode('/', (string) strtok($path, '?')), 'strlen');
        foreach ($segments as $i => $segment) {
            if ($i > 0 && (preg_match('/\d/', $segment) || strlen($segment) > 16)) $segments[$i] = '{id}';
        }

        return strtoupper($method) . ' /' . implode('/', $segments);
    }

    public static function track(string $method, string $path): void
    {
        $endpoint = self::endpoint($method, $path);
        self::$calls[$endpoint] = (self::$calls[$endpoint] ?? 0) + 1;

        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function([__CLASS__, 'flush']);
        }
    }

    public static function flush(): void
    {
        if (!self::$calls) return;

        $window = (int) floor(time() / self::WINDOW);
        $usage = get_option(self::OPT_USAGE, []);
        $usage = is_array($usage) ? $usage : [];

        $current = (($usage['window'] ?? 0) === $window && is_array($usage['calls'] ?? null)) ? $usage['calls'] : [];
        foreach (self::$calls as $endpoint => $n) $current[$endpoint] = ($current[$endpoint] ?? 0) + $n;
        self::$calls = [];

        $peak = $usage['peak'] ?? ['endpoint' => '', 'calls' => 0, 'at' => 0];
        foreach ($current as $endpoint => $n) {
            if ($n > $peak['calls']) $peak = ['endpoint' => $endpoint, 'calls' => $n, 'at' => time()];
        }

        update_option(self::OPT_USAGE, ['window' => $window, 'calls' => $current, 'peak' => $peak], false);
    }

    /** Chiamate nella finestra di 10 minuti in corso, per endpoint. */
    public static function current_usage(): array
    {
        $usage = get_option(self::OPT_USAGE, []);

        return is_array($usage) && ($usage['window'] ?? 0) === (int) floor(time() / self::WINDOW) ? (array) $usage['calls'] : [];
    }

    /** Il logger segnala le righe che descrivono un errore. */
    public static function record_error(string $channel, string $message): void
    {
        $errors = get_option(self::OPT_ERRORS, []);
        $errors = is_array($errors) ? $errors : [];

        array_unshift($errors, ['time' => time(), 'channel' => $channel, 'message' => mb_substr($message, 0, 300)]);
        update_option(self::OPT_ERRORS, array_slice($errors, 0, self::KEEP), false);
    }

    public static function looks_like_error(string $message): bool
    {
        return (bool) preg_match('/^(Errore|Impossibile|Attenzione)|bloccat[oa]/iu', $message);
    }

    public static function clear_errors(): void
    {
        delete_option(self::OPT_ERRORS);
    }

    /**
     * @return array{state:string,items:array,errors:array,usage:array}
     *   state: ok | warn | ko
     */
    public static function snapshot(): array
    {
        $items = [];
        $state = 'ok';
        $raise = static function (string $level) use (&$state) {
            if ($level === 'ko' || $state === 'ok') $state = $level;
        };

        // Collegamento
        $has_key = CassaSync_Settings::api_key() !== '';
        $pv = CassaSync_Importer::active_sales_point();
        if (!$has_key || !$pv) {
            $raise('ko');
            $items[] = ['level' => 'ko', 'label' => __('Collegamento', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'text' => !$has_key ? __('Chiave di collegamento mancante', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('Nessun negozio selezionato', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];
        } else {
            $items[] = ['level' => 'ok', 'label' => __('Collegamento', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'text' => sprintf(/* translators: %s: store name */ __('Negozio %s', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $pv->nome)];
        }

        // Ultima sincronizzazione riuscita
        $last = (int) get_option('cassasync_last_import');
        $running = (int) get_option('cassasync_import_in_progress');
        $scheduler = CassaSync_Settings::all(CassaSync_Settings::OPT_SCHEDULER);
        if (!$last) {
            $level = $has_key && $pv ? 'warn' : 'ko';
            $items[] = ['level' => $level, 'label' => __('Ultima sincronizzazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'text' => $running ? __('Prima importazione in corso', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : __('Mai completata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];
            if ($level === 'warn') $raise('warn');
        } else {
            $age = time() - $last;
            $stale = !empty($scheduler['active_cron']) && $age > 3 * DAY_IN_SECONDS;
            if ($stale) $raise('warn');
            $items[] = [
                'level' => $stale ? 'warn' : 'ok',
                'label' => __('Ultima sincronizzazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                /* translators: 1: date, 2: elapsed time */
                'text'  => sprintf(__('%1$s (%2$s fa)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), wp_date('d/m/Y H:i', $last), human_time_diff($last)),
            ];
        }

        // Errori recenti
        $errors = get_option(self::OPT_ERRORS, []);
        $errors = is_array($errors) ? $errors : [];
        $recent = array_filter($errors, static function ($e) {
            return $e['time'] > time() - DAY_IN_SECONDS;
        });
        if ($recent) $raise('warn');
        $items[] = [
            'level' => $recent ? 'warn' : 'ok',
            'label' => __('Errori nelle ultime 24 ore', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            'text'  => $recent ? sprintf(/* translators: %d: number of errors */ _n('%d errore', '%d errori', count($recent), 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), count($recent)) : __('Nessuno', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        ];

        // Chiamate API
        $usage = self::current_usage();
        arsort($usage);
        $top = $usage ? (string) array_key_first($usage) : '';
        $used = $top !== '' ? (int) $usage[$top] : 0;
        $level = $used >= self::LIMIT ? 'ko' : ($used >= self::LIMIT * 0.8 ? 'warn' : 'ok');
        if ($level !== 'ok') $raise($level);
        $items[] = [
            'level'   => $level,
            'label'   => __('Chiamate API (10 minuti)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            /* translators: 1: calls used, 2: limit, 3: endpoint */
            'text'    => $top !== '' ? sprintf(__('%1$d su %2$d (%3$s)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $used, self::LIMIT, $top) : sprintf(__('0 su %d', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), self::LIMIT),
            'percent' => min(100, (int) round($used / self::LIMIT * 100)),
        ];

        return ['state' => $state, 'items' => $items, 'errors' => $errors, 'usage' => $usage];
    }
}
