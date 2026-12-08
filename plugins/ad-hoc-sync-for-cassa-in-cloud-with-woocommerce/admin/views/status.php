<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

$channels = CassaSync_Logger::channels();

// Giorni disponibili.
$days = [];
foreach (array_keys($channels) as $channel) {
    foreach (glob(CassaSync_Storage::dir($channel) . '/*', GLOB_ONLYDIR) ?: [] as $dir) $days[basename($dir)] = true;
}
$days = array_keys($days);
rsort($days);

$day = isset($_GET['dt']) ? sanitize_text_field(wp_unslash($_GET['dt'])) : '';
if (!preg_match('/^\d{8}$/', $day)) $day = $days[0] ?? gmdate('Ymd');

// Dettaglio di un file di log: solo giorno (8 cifre), ora (4 cifre) e canale in whitelist, niente percorsi liberi.
$view_channel = isset($_GET['r']) ? sanitize_key(wp_unslash($_GET['r'])) : '';
$view_file = isset($_GET['file']) ? sanitize_text_field(wp_unslash($_GET['file'])) : '';
$viewing = isset($channels[$view_channel]) && preg_match('/^\d{4}$/', $view_file);

$api_ok = null;
if (isset($_GET['check_api']) && check_admin_referer('cassasync_check_api')) {
    global $wpdb;
    $api = new CassaSync_Cic_Api($wpdb);
    $api_ok = $api->is_ready();
}
?>
<?php if ($viewing) :
    $path = CassaSync_Storage::dir($view_channel . '/' . $day) . '/' . $view_file . '.log';
    ?>
    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <h2><?php echo esc_html($channels[$view_channel] . ' · ' . substr($view_file, 0, 2) . ':' . substr($view_file, 2)); ?></h2>
            <a class="cassasync-btn cassasync-btn-ghost" href="<?php echo esc_url(admin_url('admin.php?page=cassasync_status&dt=' . $day)); ?>">← <?php esc_html_e('Torna ai log', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></a>
        </div>
        <pre class="cassasync-pre"><?php echo is_readable($path) ? esc_html((string) file_get_contents($path)) : esc_html__('File non trovato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- log locale del plugin, percorso costruito solo da valori in whitelist ?></pre>
    </section>
<?php else : ?>
    <div class="cassasync-grid cassasync-grid-2">
        <section class="cassasync-card">
            <div class="cassasync-card-head"><h2><?php esc_html_e('Strumenti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2></div>
            <p class="cassasync-muted"><?php esc_html_e('Operazioni di manutenzione utili in caso di dati non allineati.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            <div class="cassasync-actions">
                <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_clear_cache">🗑 <?php esc_html_e('Svuota cache', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
                <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_refresh_registry">↻ <?php esc_html_e('Aggiorna punti vendita, prezzi e reparti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
                <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_env_check">🩺 <?php esc_html_e('Controlla il sito', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
                <a class="cassasync-btn cassasync-btn-ghost" href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=cassasync_status&check_api=1'), 'cassasync_check_api')); ?>">✔ <?php esc_html_e('Verifica connessione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></a>
            </div>
            <?php if ($api_ok !== null) : ?>
                <p class="cassasync-result <?php echo $api_ok ? 'is-ok' : 'is-ko'; ?>"><?php echo $api_ok ? esc_html__('Connessione a Cassa in Cloud riuscita.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') : esc_html__('Autenticazione non riuscita: controlla la chiave API.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            <?php endif; ?>
            <div id="cassasync_env_result" class="cassasync-env" hidden></div>
            <p class="cassasync-feedback" id="cassasync-feedback" role="status"></p>
        </section>

        <section class="cassasync-card">
            <div class="cassasync-card-head"><h2><?php esc_html_e('Ambiente', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2></div>
            <dl class="cassasync-dl">
                <dt>AD HOC Sync for Cassa in Cloud for WooCommerce</dt><dd><?php echo esc_html(CASSASYNC_VERSION); ?></dd>
                <dt>WordPress</dt><dd><?php echo esc_html(get_bloginfo('version')); ?></dd>
                <dt>WooCommerce</dt><dd><?php echo esc_html(defined('WC_VERSION') ? WC_VERSION : '—'); ?></dd>
                <dt>PHP</dt><dd><?php echo esc_html(PHP_VERSION); ?></dd>
                <dt><?php esc_html_e('Memoria', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></dt><dd><?php echo esc_html(ini_get('memory_limit')); ?></dd>
                <dt><?php esc_html_e('Cartella dati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></dt><dd><code><?php echo esc_html(str_replace(ABSPATH, '', CassaSync_Storage::base())); ?></code></dd>
            </dl>
        </section>
    </div>

    <?php if (has_action('cassasync_log_viewer')) : do_action('cassasync_log_viewer'); else : ?>
    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <h2><?php esc_html_e('Registro attività', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
            <form method="get">
                <input type="hidden" name="page" value="cassasync_status">
                <select name="dt" id="log-dt" onchange="this.form.submit()">
                    <?php foreach ($days as $d) : ?>
                        <option value="<?php echo esc_attr($d); ?>" <?php selected($day, $d); ?>><?php echo esc_html(date_i18n('d/m/Y', strtotime($d))); ?></option>
                    <?php endforeach; ?>
                    <?php if (!$days) : ?><option><?php esc_html_e('Nessun log', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></option><?php endif; ?>
                </select>
            </form>
        </div>

        <?php
        $files = [];
        foreach ($channels as $channel => $label) {
            foreach (glob(CassaSync_Storage::dir($channel . '/' . $day) . '/*.log') ?: [] as $file) {
                $files[] = ['channel' => $channel, 'label' => $label, 'time' => substr(basename($file), 0, 4), 'size' => filesize($file)];
            }
        }
        usort($files, static function ($a, $b) {
            return strcmp($b['time'], $a['time']);
        });
        ?>
        <div class="cassasync-table-wrap">
            <table class="cassasync-table">
                <thead><tr><th><?php esc_html_e('Risorsa', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th><th><?php esc_html_e('Orario (UTC)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th><th><?php esc_html_e('Dimensione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></th></tr></thead>
                <tbody>
                    <?php if (!$files) : ?><tr><td colspan="3" class="cassasync-empty"><?php esc_html_e('Nessun file trovato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></td></tr><?php endif; ?>
                    <?php foreach ($files as $f) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url(add_query_arg(['page' => 'cassasync_status', 'dt' => $day, 'r' => $f['channel'], 'file' => $f['time']], admin_url('admin.php'))); ?>"><?php echo esc_html($f['label']); ?></a></td>
                            <td><?php echo esc_html(substr($f['time'], 0, 2) . ':' . substr($f['time'], 2)); ?></td>
                            <td><?php echo esc_html(size_format($f['size'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
<?php endif; ?>
