<?php

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- le richieste AJAX sono verificate da self::guard() (nonce e permessi); le letture di $_GET servono solo alla navigazione.

/**
 * Interfaccia di amministrazione: menu, pagine, azioni AJAX.
 * Ogni azione AJAX verifica nonce e permessi (nella 2.x gli handler "Importa ora" ed "Esporta" non lo facevano).
 */
class CassaSync_Admin
{
    const CAP = 'manage_options';

    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'menu_css']);
        add_action('admin_notices', [__CLASS__, 'notices']);
        add_filter('plugin_action_links_' . plugin_basename(CASSASYNC_FILE), [__CLASS__, 'action_links']);

        foreach (['trigger', 'clear_cache', 'refresh_registry', 'status', 'preview', 'setup_connect', 'setup_registry', 'setup_select', 'setup_settings', 'setup_start', 'setup_dismiss', 'setup_reopen', 'env_check', 'repair_tables', 'clear_errors'] as $action) {
            add_action('wp_ajax_cassasync_' . $action, [__CLASS__, 'ajax_' . $action]);
        }

        add_action('update_option_' . CassaSync_Settings::OPT_MAIN, ['CassaSync_Installer', 'apply_selection'], 10, 2);
        add_action('update_option_' . CassaSync_Settings::OPT_MAIN, [__CLASS__, 'after_main_saved'], 20, 2);
    }

    /* ------------------------------------------------------------------ */
    /*  Menu e pagine                                                      */
    /* ------------------------------------------------------------------ */

    public static function pages(): array
    {
        // Le estensioni possono aggiungere pagine (con 'external' => true se la pagina la disegnano loro).
        return (array) apply_filters('cassasync_admin_pages', [
            'cassasync'            => ['label' => __('Panoramica', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'view' => 'dashboard'],
            'cassasync_settings'   => ['label' => __('Impostazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'view' => 'settings'],
            'cassasync_articoli'   => ['label' => __('Articoli', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'view' => 'articles'],
            'cassasync_scheduler'  => ['label' => __('Scheduler', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'view' => 'scheduler'],
            'cassasync_status'     => ['label' => __('Stato e log', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'view' => 'status'],
        ]);
    }

    public static function menu(): void
    {
        $icon = CASSASYNC_URL . 'assets/icon.svg';
        add_menu_page('AD HOC Sync for Cassa in Cloud for WooCommerce', 'AD HOC Sync for Cassa in Cloud for WooCommerce', self::CAP, 'cassasync', [__CLASS__, 'render'], $icon, 56);

        foreach (self::pages() as $slug => $page) {
            if (!empty($page['external'])) continue;
            add_submenu_page('cassasync', $page['label'] . ' · AD HOC Sync for Cassa in Cloud for WooCommerce', $page['label'], self::CAP, $slug, [__CLASS__, 'render']);
        }

        // Cassa Sync Premium e' un plugin separato: una sola voce che porta alla sua pagina sul sito dell'autore (senza
        // callback, WordPress usa l'indirizzo come link).
        add_submenu_page('cassasync', 'Cassa Sync Premium', '<span class="cassasync-menu-pro">' . esc_html__('Premium', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') . ' ↗</span>', self::CAP, self::premium_link());
    }

    /** Voce "Premium" del menu laterale: etichetta con lo sfondo verde del plugin (il menu c'e' in tutte le pagine). */
    public static function menu_css(): void
    {
        wp_register_style('cassasync-menu', false, [], CASSASYNC_VERSION);
        wp_enqueue_style('cassasync-menu');
        wp_add_inline_style('cassasync-menu', '#adminmenu .cassasync-menu-pro{display:inline-block;padding:1px 8px;border-radius:999px;background:#36a23a;color:#fff;font-weight:600;line-height:1.6}');
    }

    /** Indirizzo della voce "Premium" del menu (anche per poterla togliere con remove_submenu_page). */
    public static function premium_link(): string
    {
        return esc_url(CassaSync_Features::upgrade_url('menu'));
    }

    public static function render(): void
    {
        if (!current_user_can(self::CAP)) wp_die(esc_html__('Permesso negato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), '', ['response' => 403]);

        $slug = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : 'cassasync';
        $pages = self::pages();
        if (!isset($pages[$slug])) $slug = 'cassasync';
        $page = $pages[$slug];

        $file = apply_filters('cassasync_view_file', CASSASYNC_DIR . 'admin/views/' . $page['view'] . '.php', $page['view']);
        $current = $slug;

        echo '<div class="wrap cassasync-wrap" id="cassasync-container">';
        include CASSASYNC_DIR . 'admin/views/partials/header.php';
        echo '<div class="cassasync-body">';
        include $file;
        echo '</div>';
        include CASSASYNC_DIR . 'admin/views/partials/footer.php';
        echo '</div>';
    }

    public static function assets(string $hook): void
    {
        if (strpos($hook, 'cassasync') === false) return;

        wp_enqueue_style('cassasync-admin', CASSASYNC_URL . 'assets/cassasync.css', [], CASSASYNC_VERSION);
        // WooCommerce non registra un foglio "select2": senza, il <select> nativo resta visibile accanto al widget.
        if (function_exists('WC')) {
            wp_register_style('cassasync-select2', WC()->plugin_url() . '/assets/css/select2.css', [], CASSASYNC_VERSION);
            wp_enqueue_style('cassasync-select2');
        }
        wp_enqueue_script('cassasync-admin', CASSASYNC_URL . 'assets/cassasync.js', ['jquery', 'selectWoo'], CASSASYNC_VERSION, true);
        wp_localize_script('cassasync-admin', 'cassasync', [
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cassasync_admin'),
            'i18n'  => [
                'running'       => __('In corso…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'error'         => __('Errore di comunicazione, riprova.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'dialog'        => [
                    'ok'           => __('Conferma', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'cancel'       => __('Annulla', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'confirmTitle' => __('Confermi?', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'attention'    => __('Attenzione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'loading'      => __('Un momento', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'success'      => __('Fatto', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'error'        => __('Qualcosa non è andato', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'close'        => __('Chiudi', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                ],
                'busy'          => [
                    'trigger'                => __("Avvio l'importazione…", 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'clear_cache'            => __('Svuoto la cache…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'refresh_registry'       => __('Leggo punti vendita, listini e reparti da Cassa in Cloud…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'clear_errors'           => __('Cancello gli errori…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'clear_errors_done'      => __('Errori cancellati.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'preview'                => __("Calcolo l'anteprima: non viene modificato nulla.", 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'env_check'              => __('Controllo il sito…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'repair_tables'          => __('Ricreo le tabelle del plugin…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                ],
                'fix'           => ['repair_tables' => __('Ricrea le tabelle', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'confirmManualTitle' => __('Configurazione a mano', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'confirmManualOk'    => __('Sì, configuro a mano', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'confirmManual' => __('Vuoi configurare a mano? Chiuderai la configurazione guidata: potrai riaprirla dalla Panoramica quando vuoi.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'queued'        => __('In attesa di avvio…', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'noSalesPoints' => __('Nessun negozio trovato: controlla che la chiave API abbia accesso ad almeno un punto vendita.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'none'          => __('Nessuno', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'default'       => __('Prezzo standard (senza listino)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'noOffer'       => __('Nessuna offerta', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                'preview'       => [
                    'importable' => __('Articoli da importare', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'create'     => __('Prodotti che verrebbero creati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'update'     => __('Prodotti che verrebbero aggiornati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'draft'      => __('Prodotti WooCommerce non presenti su CiC: passerebbero in bozza', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'trash'      => __('Prodotti WooCommerce non presenti su CiC: andrebbero nel cestino', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'excluded'   => __('Articoli esclusi dai filtri', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'examples'   => __('Esempi di prodotti nuovi', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'missing'    => __('Esempi di prodotti non presenti su CiC', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'nothing'    => __('Nessuna modifica: il negozio è già allineato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                    'footer'     => __('Anteprima: nessun prodotto è stato modificato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                ],
            ],
        ]);
    }

    public static function action_links(array $links): array
    {
        return array_merge(['<a href="' . esc_url(admin_url('admin.php?page=cassasync_settings')) . '">' . esc_html__('Impostazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') . '</a>'], $links);
    }

    public static function notices(): void
    {
        if (!current_user_can(self::CAP) || !class_exists('WooCommerce')) return;

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'cassasync') !== 0) return;

        if (CassaSync_Settings::api_key() === '' && $page !== 'cassasync_settings') {
            echo '<div class="notice notice-warning"><p><strong>AD HOC Sync for Cassa in Cloud for WooCommerce</strong> — ' . sprintf(
                /* translators: %s: link to settings */
                esc_html__('inserisci la chiave API di Cassa in Cloud per iniziare: %s', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
                '<a href="' . esc_url(admin_url('admin.php?page=cassasync_settings')) . '">' . esc_html__('vai alle impostazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce') . '</a>'
            ) . '</p></div>';
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Impostazioni                                                       */
    /* ------------------------------------------------------------------ */

    public static function register_settings(): void
    {
        register_setting('cassasync_options', CassaSync_Settings::OPT_MAIN, ['sanitize_callback' => ['CassaSync_Settings', 'sanitize_main']]);
        register_setting('cassasync_scheduler', CassaSync_Settings::OPT_SCHEDULER, ['sanitize_callback' => ['CassaSync_Settings', 'sanitize_scheduler']]);
    }

    /** Dopo il salvataggio del form principale le impostazioni in memoria vanno rilette. */
    public static function after_main_saved($old, $new): void
    {
        CassaSync_Settings::flush();
    }

    /* ------------------------------------------------------------------ */
    /*  Dati per le viste                                                  */
    /* ------------------------------------------------------------------ */

    /** Avanzamento dell'importazione (percentuale e testo). */
    public static function import_status(): array
    {
        $pv = CassaSync_Importer::active_sales_point();
        $total = $pv ? (int) get_option('cassasync_import_' . $pv->id_punto_vendita . '_n_products') : 0;
        $done_list = $pv ? json_decode((string) get_option('cassasync_done_cic_' . $pv->id_punto_vendita, '[]'), true) : [];
        $done = is_array($done_list) ? count($done_list) : 0;

        $running = (int) get_option('cassasync_import_in_progress');
        $first_run = (int) get_option('cassasync_import_first_run');

        $percent = $total > 0 ? min(100, (int) round($done / $total * 100)) : 0;
        if ($running) $text = sprintf(/* translators: %d: progress percentage */ __('In corso %d%%', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), $percent);
        elseif ($first_run) {
            $text = __('Completato', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce');
            $percent = 100;
        } else {
            $text = __('Non ancora avviato', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce');
            $percent = 0;
        }

        return ['percent' => $percent, 'text' => $text, 'running' => (bool) $running, 'done' => $done, 'total' => $total];
    }

    public static function progress_bar(array $status, string $id = 'cassasync-progress'): void
    {
        printf(
            '<div class="cassasync-progress" id="%1$s" data-running="%4$d"><div class="cassasync-progress-bar" style="width:%2$d%%"></div><span class="cassasync-progress-text">%3$s</span></div>',
            esc_attr($id),
            (int) $status['percent'],
            esc_html($status['text']),
            $status['running'] ? 1 : 0
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Componenti di form                                                 */
    /* ------------------------------------------------------------------ */

    /**
     * Riga di impostazione.
     *
     * @param array $args name, label, type (select|text|toggle|textarea|multiselect), options, help, option (nome opzione)
     */
    public static function field(array $args): void
    {
        $option = $args['option'] ?? CassaSync_Settings::OPT_MAIN;
        $name = $args['name'];
        $type = $args['type'] ?? 'text';
        $value = array_key_exists('value', $args) ? $args['value'] : (CassaSync_Settings::all($option)[$name] ?? ($args['default'] ?? ''));
        $field = $option . '[' . $name . ']';
        $id = 'wc_' . sanitize_key($name);

        echo '<div class="cassasync-field">';
        echo '<div class="cassasync-field-label"><label for="' . esc_attr($id) . '">' . esc_html($args['label']) . '</label>';
        echo '</div><div class="cassasync-field-control">';

        switch ($type) {
            case 'select':
                echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($field) . '"' . '>';
                foreach ($args['options'] as $key => $label) {
                    echo '<option value="' . esc_attr($key) . '"' . selected((string) $value, (string) $key, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
                break;

            case 'toggle':
                echo '<input type="hidden" name="' . esc_attr($field) . '" value="0"' . '>';
                echo '<label class="cassasync-switch"><input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($field) . '" value="1"' . checked((int) $value, 1, false) . '><span></span></label>';
                break;

            case 'textarea':
                $text = is_array($value) ? implode(', ', $value) : $value;
                echo '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($field) . '" rows="3"' . '>' . esc_textarea($text) . '</textarea>';
                break;

            case 'multiselect':
                echo '<input type="hidden" name="' . esc_attr($field) . '[]" value="">';
                echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($field) . '[]" class="select2" multiple' . '>';
                foreach ($args['options'] as $key => $label) {
                    echo '<option value="' . esc_attr($key) . '"' . selected(in_array((int) $key, array_map('intval', (array) $value), true), true, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
                break;

            default:
                echo '<input type="' . ($type === 'password' ? 'password' : 'text') . '" class="regular-text" id="' . esc_attr($id) . '" name="' . esc_attr($field) . '" value="' . esc_attr($value) . '" autocomplete="off"' . '>';
        }

        if (!empty($args['help'])) echo '<p class="description">' . wp_kses_post($args['help']) . '</p>';
        echo '</div></div>';
    }

    /**
     * Testi di ogni impostazione, scritti per chi non conosce i termini tecnici. Li usano insieme la pagina
     * Impostazioni e la configurazione guidata, cosi' dicono sempre la stessa cosa.
     */
    public static function definitions(): array
    {
        return (array) apply_filters('cassasync_setting_definitions', [
            'all_cic_wc_cic_api_key' => [
                'label' => __('Chiave di collegamento (API)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'password',
                'help'  => __('La trovi in Cassa in Cloud: Impostazioni account › API. A questo plugin basta il permesso "Lettura".', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_cic_punti_vendita_key' => [
                'label' => __('Negozio di Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'help'  => __('Il punto vendita da cui leggere articoli, prezzi e giacenze.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_cic_modalita_vendita_base_key' => [
                'label' => __('Listino del prezzo normale', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'help'  => __('La modalità di vendita di Cassa in Cloud da cui prendere il prezzo che i clienti vedono sul sito.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_cic_modalita_vendita_key' => [
                'label' => __('Listino del prezzo in offerta', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'help'  => __('Facoltativo. Se in questo listino il prezzo è più basso del prezzo normale, il prodotto va in offerta sul sito.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_wc_campo_sync_wc' => [
                'label'   => __('Codice del prodotto su WooCommerce', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'options' => [1 => __('SKU (codice articolo)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 2 => __('Codice a barre (GTIN, UPC, EAN, ISBN)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 3 => __('ID del prodotto', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'help'    => __('Serve a riconoscere lo stesso prodotto nei due sistemi. Il codice a barre richiede WooCommerce 9.2 o successivo e non funziona se il campo è aggiunto da un altro plugin.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_wc_campo_sync' => [
                'label'   => __('Codice dell\'articolo su Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'options' => [1 => __('Codice a barre (EAN)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 2 => __('Codice interno', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'help'    => __('Deve coincidere con il codice scelto qui sopra per WooCommerce.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_wc_articoli_presenti_wc_no_cic' => [
                'label'   => __('Prodotti che esistono solo sul sito', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'options' => [1 => __('Mettili in bozza (i clienti non li vedono)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 2 => __('Lasciali come sono', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 3 => __('Spostali nel cestino', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'help'    => __('Cosa fare con i prodotti di WooCommerce che non esistono in Cassa in Cloud.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_wc_articoli_terminati' => [
                'label'   => __('Prodotti esauriti in cassa', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'options' => [1 => __('Mettili in bozza (i clienti non li vedono)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 2 => __('Lasciali pubblicati come esauriti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'help'    => __('Cosa fare quando la giacenza in Cassa in Cloud arriva a zero.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'all_cic_wc_articoli_nuovi' => [
                'label'   => __('Prodotti nuovi trovati in cassa', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
                'options' => [1 => __('Creali in bozza: li pubblico io', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 2 => __('Pubblicali subito', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')],
                'help'    => __('Come devono comparire sul sito gli articoli che non esistono ancora su WooCommerce.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'active_log' => [
                'label' => __('Salva il registro delle operazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'toggle',
                'help'  => __('Utile per capire cosa è successo e per l\'assistenza. I file si cancellano dopo 14 giorni.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'active_cron' => [
                'label' => __('Tieni allineato in automatico', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'toggle',
                'help'  => __('Se è spento, l\'importazione parte solo quando premi "Importa ora".', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            ],
            'frequency_cron' => [
                'label' => __('Ogni quanto controllare', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'type' => 'select',
            ],
        ]);
    }

    /** Una riga di impostazione con testi e opzioni standard; $extra permette di aggiungere o cambiare qualcosa. */
    public static function setting(string $name, array $extra = []): void
    {
        self::field(array_merge(['name' => $name], self::definitions()[$name] ?? [], $extra));
    }

    /** Categorie prodotto WooCommerce come [term_id => nome con gerarchia]. */
    public static function product_categories(): array
    {
        $out = [];
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'asc']);
        if (is_wp_error($terms)) return $out;

        $by_id = [];
        foreach ($terms as $term) $by_id[$term->term_id] = $term;
        foreach ($terms as $term) {
            $label = $term->name;
            $parent = $term->parent;
            $guard = 0;
            while ($parent && isset($by_id[$parent]) && $guard++ < 5) {
                $label = $by_id[$parent]->name . ' › ' . $label;
                $parent = $by_id[$parent]->parent;
            }
            $out[$term->term_id] = $label;
        }
        asort($out);

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX                                                               */
    /* ------------------------------------------------------------------ */

    private static function guard(): void
    {
        check_ajax_referer('cassasync_admin', 'nonce');
        if (!current_user_can(self::CAP)) wp_send_json_error(__('Permesso negato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 403);
    }

    public static function ajax_trigger(): void
    {
        self::guard();
        update_option('cassasync_import_start_time', 0);
        // L'avvio manuale funziona anche con la sincronizzazione automatica disattivata.
        update_option('cassasync_manual_run', 1, false);
        CassaSync_Importer::request_full_download();
        CassaSync_Cron::schedule_import();
        wp_send_json_success(__("L'importazione inizierà a breve!", 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    public static function ajax_clear_cache(): void
    {
        self::guard();
        CassaSync_Cache::clear_all();
        wp_send_json_success(__('Cache svuotata.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    /** Ricarica punti vendita, modalità di vendita e reparti da Cassa in Cloud. */
    public static function ajax_refresh_registry(): void
    {
        self::guard();
        global $wpdb;

        delete_transient('cassasync_cic_token');
        $api = new CassaSync_Cic_Api($wpdb);
        if (!$api->is_ready()) wp_send_json_error(__('Autenticazione non riuscita: controlla la chiave API.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        $api->getSalesPoints();
        $api->getSalesModes();
        $api->syncDepartments();
        wp_send_json_success(__('Punti vendita, modalità di vendita e reparti aggiornati.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    /* ------------------------------------------------------------------ */
    /*  Procedura guidata e anteprima                                      */
    /* ------------------------------------------------------------------ */

    /** Punti vendita e modalità di vendita scaricati da CiC, come elenchi id => nome. */
    private static function registry(): array
    {
        global $wpdb;
        $p = $wpdb->prefix;

        $list = static function (array $rows): array {
            return array_map(static function ($row) {
                return ['id' => (int) $row->id, 'nome' => $row->nome];
            }, $rows);
        };

        return [
            'sales_points' => $list($wpdb->get_results("SELECT id, nome FROM {$p}cassasync_punto_vendita WHERE is_cancellato = 0 ORDER BY nome ASC")),
            'modes'        => $list($wpdb->get_results("SELECT id, nome FROM {$p}cassasync_modalita_vendita WHERE is_cancellata = 0 ORDER BY nome ASC")),
        ];
    }

    private static function save_main(array $changes): void
    {
        $opts = get_option(CassaSync_Settings::OPT_MAIN, []);
        // Il salvataggio passa da sanitize_main() in modo esplicito: update_option() lo richiamerebbe comunque (register_setting).
        update_option(CassaSync_Settings::OPT_MAIN, CassaSync_Settings::sanitize_main(array_merge(is_array($opts) ? $opts : [], $changes)));
        CassaSync_Settings::flush();
    }

    /** Passo 1: salva la chiave API, verifica l'accesso e scarica punti vendita e modalità di vendita. */
    public static function ajax_setup_connect(): void
    {
        self::guard();

        $key = isset($_POST['key']) ? sanitize_text_field(wp_unslash($_POST['key'])) : '';
        if ($key === '') wp_send_json_error(__('Inserisci la chiave API.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        self::save_main(['all_cic_wc_cic_api_key' => $key]);
        delete_transient('cassasync_cic_token');

        self::send_registry(true);
    }

    /** Riapre il passo 2: se punti vendita e modalità non sono ancora stati scaricati li chiede a CiC. */
    public static function ajax_setup_registry(): void
    {
        self::guard();
        self::send_registry(!self::registry()['sales_points']);
    }

    private static function send_registry(bool $download): void
    {
        global $wpdb;

        if ($download) {
            $api = new CassaSync_Cic_Api($wpdb);
            if (!$api->is_ready()) wp_send_json_error(__('Autenticazione non riuscita: controlla la chiave API e il permesso di lettura.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

            $api->getSalesPoints();
            $api->getSalesModes();
            $api->syncDepartments();
        }

        wp_send_json_success(self::registry());
    }

    /** Passo 2: punto vendita e modalità di vendita per i prezzi. */
    public static function ajax_setup_select(): void
    {
        self::guard();

        $registry = self::registry();
        $valid = static function (array $rows, int $id): bool {
            return $id > 0 && in_array($id, array_column($rows, 'id'), true);
        };

        $pv = isset($_POST['pv']) ? absint($_POST['pv']) : 0;
        $base = isset($_POST['base']) ? absint($_POST['base']) : 0;
        $sale = isset($_POST['sale']) ? absint($_POST['sale']) : 0;
        if (!$valid($registry['sales_points'], $pv)) wp_send_json_error(__('Seleziona un negozio.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));

        $changes = [
            'all_cic_cic_punti_vendita_key'         => $pv,
            'all_cic_cic_modalita_vendita_base_key' => $valid($registry['modes'], $base) ? $base : 0,
            'all_cic_cic_modalita_vendita_key'      => $valid($registry['modes'], $sale) ? $sale : 0,
        ];
        // Campi di abbinamento: i valori ammessi li controlla sanitize_main().
        foreach (['all_cic_wc_campo_sync_wc', 'all_cic_wc_campo_sync'] as $key) {
            if (isset($_POST['match'][$key])) $changes[$key] = absint($_POST['match'][$key]);
        }
        self::save_main($changes);
        CassaSync_Cache::clear_all();

        wp_send_json_success(__('Negozio salvato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    /** Passo 3: comportamento dell'importazione e sincronizzazione (piu' le opzioni aggiunte da un'estensione, validate da sanitize_main). */
    public static function ajax_setup_settings(): void
    {
        self::guard();

        $posted = isset($_POST[CassaSync_Settings::OPT_MAIN]) && is_array($_POST[CassaSync_Settings::OPT_MAIN]) ? wp_unslash($_POST[CassaSync_Settings::OPT_MAIN]) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_main() valida ogni campo
        // Le impostazioni di un'estensione arrivano dal filtro; sanitize_main() le valida.
        $allowed = (array) apply_filters('cassasync_setup_keys', ['all_cic_wc_articoli_presenti_wc_no_cic', 'all_cic_wc_articoli_terminati', 'all_cic_wc_articoli_nuovi', 'active_log']);
        self::save_main(array_intersect_key($posted, array_flip($allowed)));

        $scheduler = isset($_POST[CassaSync_Settings::OPT_SCHEDULER]) && is_array($_POST[CassaSync_Settings::OPT_SCHEDULER]) ? wp_unslash($_POST[CassaSync_Settings::OPT_SCHEDULER]) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- i campi sono sanificati uno per uno qui sotto
        update_option(CassaSync_Settings::OPT_SCHEDULER, CassaSync_Settings::sanitize_scheduler([
            'active_cron'    => empty($scheduler['active_cron']) ? 0 : 1,
            'frequency_cron' => isset($scheduler['frequency_cron']) ? sanitize_key($scheduler['frequency_cron']) : 'eight_hours',
        ]));
        CassaSync_Settings::flush();

        wp_send_json_success(__('Impostazioni salvate.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    /** Anteprima dell'importazione: non scrive su WooCommerce. */
    public static function ajax_preview(): void
    {
        self::guard();

        $result = CassaSync_Preview::run();
        if (isset($result['error'])) wp_send_json_error($result['error']);

        wp_send_json_success($result);
    }

    /** Passo 4: avvia la prima importazione (la sincronizzazione automatica e' quella scelta al passo 3). */
    public static function ajax_setup_start(): void
    {
        self::guard();

        update_option('cassasync_setup_dismissed', 1, false);
        delete_option('cassasync_setup_open');

        update_option('cassasync_import_start_time', 0);
        update_option('cassasync_manual_run', 1, false);
        CassaSync_Importer::request_full_download();
        CassaSync_Cron::schedule_import();

        wp_send_json_success(__("L'importazione inizierà a breve!", 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    public static function ajax_setup_dismiss(): void
    {
        self::guard();
        update_option('cassasync_setup_dismissed', 1, false);
        delete_option('cassasync_setup_open');
        wp_send_json_success();
    }

    /** Controllo dell'ambiente: requisiti del sito e collegamenti esterni. */
    public static function ajax_env_check(): void
    {
        self::guard();
        wp_send_json_success(CassaSync_Environment::run());
    }

    /** Ricrea le tabelle mancanti (dbDelta non modifica ne' cancella i dati delle tabelle esistenti). */
    public static function ajax_repair_tables(): void
    {
        self::guard();

        CassaSync_Installer::create_tables();
        $missing = CassaSync_Environment::missing_tables();
        if ($missing) {
            global $wpdb;
            wp_send_json_error(sprintf(/* translators: %s: comma-separated list of table names */ __('Non sono riuscito a creare: %s. Controlla che l\'utente del database possa creare tabelle.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), implode(', ', $missing)) . ($wpdb->last_error ? ' (' . $wpdb->last_error . ')' : ''));
        }

        update_option('cassasync_db_version', CassaSync_Installer::DB_VERSION);
        wp_send_json_success(__('Tabelle ricreate. Ora puoi avviare un\'importazione.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'));
    }

    /** Riporta in primo piano la configurazione guidata, anche a installazione completata. */
    public static function ajax_setup_reopen(): void
    {
        self::guard();
        delete_option('cassasync_setup_dismissed');
        update_option('cassasync_setup_open', 1, false);
        wp_send_json_success();
    }

    public static function ajax_clear_errors(): void
    {
        self::guard();
        CassaSync_Health::clear_errors();
        wp_send_json_success();
    }

    /** Passaggi di "Per iniziare": etichetta, pagina e stato (usati dalla Panoramica e dall'aggiornamento in tempo reale). */
    public static function setup_steps(): array
    {
        $scheduler = CassaSync_Settings::all(CassaSync_Settings::OPT_SCHEDULER);

        return [
            ['done' => CassaSync_Settings::api_key() !== '', 'label' => __('Chiave di collegamento inserita', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'link' => 'cassasync_settings'],
            ['done' => (bool) CassaSync_Importer::active_sales_point(), 'label' => __('Negozio selezionato', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'link' => 'cassasync_settings'],
            ['done' => (bool) $scheduler['active_cron'], 'label' => __('Aggiornamento automatico attivo', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'link' => 'cassasync_scheduler'],
            ['done' => (bool) get_option('cassasync_import_first_run'), 'label' => __('Prima importazione completata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'link' => 'cassasync'],
        ];
    }

    /** Numeri della Panoramica: articoli sincronizzati, esauriti, ultima importazione. */
    public static function stats(): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cassasync_articolo';
        $last = (int) get_option('cassasync_last_import');

        return [
            'imported' => number_format_i18n((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE is_cancellato = 0")),
            'out'      => number_format_i18n((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE is_cancellato = 0 AND stock <= 0")),
            'last'     => $last ? wp_date('d/m/Y H:i', $last) : '—',
            'steps'    => array_column(self::setup_steps(), 'done'),
        ];
    }

    /** Stato dell'importazione per l'aggiornamento in tempo reale della barra di avanzamento. */
    public static function ajax_status(): void
    {
        self::guard();
        wp_send_json_success(['stats' => self::stats(), 'import' => self::import_status(), 'queued' => (bool) (get_option('cassasync_manual_run') || wp_next_scheduled(CassaSync_Cron::HOOK_IMPORT_WORKER)), 'next' => CassaSync_Cron::next_run_label(CassaSync_Cron::HOOK_IMPORT_WORKER, CassaSync_Cron::HOOK_IMPORT_PERIOD)]);
    }
}
