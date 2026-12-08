<?php

/**
 * Écran de réglages du plugin.
 *
 * SORTI DES AUTRES CLASSES À DESSEIN. Chez les extensions concurrentes, la
 * page de réglages finit invariablement par peser des centaines de lignes
 * mêlant traitement de formulaire, appels réseau et construction de HTML — et
 * devient l'endroit que personne ne veut plus toucher. Ici, les autres classes
 * ignorent jusqu'à l'existence de l'admin.
 *
 * DEUX ÉTATS, JAMAIS PLUS : raccordé ou non. Tant que la boutique n'est pas
 * raccordée, les réglages sont inutiles — les afficher donnerait l'illusion
 * d'un plugin qui fonctionne. Une seule action est donc proposée au départ.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Admin
{
    /** Slug de la page de réglages. */
    public const PAGE_SLUG = 'henri-guide-reviews';

    /** Résultat de HENRIGR_Pairing::check() pour la page en cours (un seul appel). */
    private static $check = null;

    /** Fenêtre maximale d'import rétroactif, en jours. */
    // 30 jours et pas plus — décision du 13 août 2026, identique au module
    // PrestaShop : la réputation d'expédition est mutualisée, un import
    // d'adresses périmées la dégrade pour tous les marchands.
    public const IMPORT_MAX_DAYS = 30;

    /** Commandes reprises au maximum en une fois. */
    public const IMPORT_LIMIT = 500;

    /** Lignes traitées par le bouton « Traiter la file » : personne d'autre n'attend, on voit large. */
    public const MANUAL_FLUSH_BATCH = 50;

    /** @var array<int, array{type: string, text: string}> */
    private static $messages = [];

    public static function register()
    {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);

        // LE POST SE TRAITE SUR admin_init, PAS DANS LE RENDU DE LA PAGE.
        // Le rappel de rendu s'exécute une fois l'en-tête de l'administration
        // déjà envoyé : une redirection y arriverait après les en-têtes HTTP,
        // donc pas du tout, avec un avertissement dans les journaux pour seule
        // trace. admin_init passe bien avant toute sortie.
        add_action('admin_init', [__CLASS__, 'handle_post']);

        // Point d'entrée du sondage d'appairage. `wp_ajax_*` n'est servi
        // qu'aux utilisateurs connectés ; la capacité et le nonce sont
        // vérifiés dans le handler.
        add_action('wp_ajax_henrigr_pairing_poll', [__CLASS__, 'ajax_pairing_poll']);
    }

    /**
     * Entrée de menu, sous WooCommerce.
     *
     * `add_submenu_page('woocommerce', …)` : c'est là que les marchands
     * cherchent tout ce qui touche à leur boutique — pas dans « Réglages »,
     * encore moins dans une entrée de premier niveau qui encombrerait le menu.
     * `manage_woocommerce` est la capacité des gestionnaires de boutique :
     * inutile d'exiger administrateur pour choisir un délai d'envoi.
     */
    public static function add_menu()
    {
        add_submenu_page(
            'woocommerce',
            __('Le Guide Henri — Customer reviews', 'henri-guide'),
            __('Customer reviews', 'henri-guide'),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page']
        );
    }

    /**
     * Scripts et styles, sur NOTRE page uniquement.
     *
     * @param string $hook_suffix identifiant de la page d'admin courante
     */
    public static function enqueue_assets($hook_suffix)
    {
        // Charger nos assets sur toutes les pages d'admin serait le travers
        // classique des extensions mal élevées : on cible la nôtre.
        if (false === strpos((string) $hook_suffix, self::PAGE_SLUG)) {
            return;
        }

        wp_enqueue_style('henrigr-admin', HENRIGR_PLUGIN_URL.'assets/admin.css', [], HENRIGR_VERSION);
        wp_enqueue_script('henrigr-admin', HENRIGR_PLUGIN_URL.'assets/admin.js', [], HENRIGR_VERSION, true);

        // Le script de sondage a besoin de l'URL d'admin-ajax et d'un nonce :
        // sans nonce, l'URL de sondage constituerait un point d'entrée
        // exploitable depuis un autre site pendant que le marchand est
        // connecté (CSRF).
        wp_localize_script('henrigr-admin', 'henrigrAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('henrigr_pairing_poll'),
            'stoppedText' => __('Polling stopped. Reload the page to resume.', 'henri-guide'),
        ]);
    }

    /**
     * Sondage du raccordement, appelé toutes les trois secondes par admin.js.
     */
    public static function ajax_pairing_poll()
    {
        check_ajax_referer('henrigr_pairing_poll');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json(['status' => 'forbidden'], 403);
        }

        wp_send_json(HENRIGR_Pairing::poll());
    }

    /**
     * Traite l'action demandée puis rend l'écran.
     */
    public static function render_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        self::collect_messages();

        echo '<div class="wrap hgr-wrap">';
        // Le logotype est un SVG vectorisé : net sur un écran Retina comme sur
        // un écran ancien, sans avoir à servir trois tailles de PNG. Le nom
        // reste écrit à côté — un lecteur d'écran ne lit pas un tracé, et
        // l'alternative est vide pour ne pas l'annoncer deux fois.
        printf(
            '<h1 class="hgr-titre"><img src="%s" alt="" width="273" height="32" />%s</h1>',
            esc_url(HENRIGR_PLUGIN_URL.'assets/logo.svg'),
            esc_html__('Le Guide Henri — Customer reviews', 'henri-guide')
        );

        // TROIS NIVEAUX, PAS DEUX. Tout ce qui n'était pas un succès s'affichait
        // en rouge : un produit disparu du catalogue prenait donc l'apparence
        // d'une panne. Le rouge est réservé à ce qui demande une action.
        $classes = ['success' => 'success', 'info' => 'info', 'danger' => 'error'];

        foreach (self::$messages as $message) {
            printf(
                '<div class="notice notice-%s"><p>%s</p></div>',
                esc_attr($classes[$message['type']] ?? 'error'),
                esc_html($message['text'])
            );
        }

        if (is_multisite()) {
            echo '<div class="notice notice-info"><p>'
                .esc_html__('These settings apply only to this site of the network. Each site connects separately and may point to a different account.', 'henri-guide')
                .'</p></div>';
        }

        if (!HENRIGR_Settings::is_paired()) {
            self::render_pairing_section();
        } else {
            self::render_connected_section();
            self::render_tabs();
            self::render_settings_form();
            self::render_queue_section();
            self::render_import_section();
        }

        echo '</div>';
    }

    /**
     * UN NONCE PAR ACTION, pas un nonce global : rejouer le formulaire de
     * purge ne doit pas pouvoir déclencher un désappairage.
     */
    private static function handle_actions()
    {
        if (isset($_POST['henrigr_pair']) && check_admin_referer('henrigr_pair')) {
            $result = HENRIGR_Pairing::open();

            if (!$result['ok']) {
                self::error($result['error']);

                return;
            }

            // ═══════════════════════════════════════════════════════════════
            // UN CLIC, DEUX EFFETS.
            //
            // Le formulaire s'envoie dans un nouvel onglet ; on y répond par
            // une redirection vers la page d'autorisation. Le marchand clique
            // une fois et arrive devant le bouton « autoriser », sur son
            // compte — au lieu de revenir sur un écran affichant un code qu'il
            // ne sait pas où saisir.
            //
            // wp_redirect ET NON wp_safe_redirect : la destination est notre
            // plateforme, donc un hôte extérieur à ce WordPress, que la
            // variante « safe » refuserait.
            //
            // Sans URL exploitable, on retombe sur l'ancien comportement :
            // l'écran d'attente sait reconstruire le lien à partir du code.
            // ═══════════════════════════════════════════════════════════════
            $url = isset($result['approve_url']) ? (string) $result['approve_url'] : '';

            // 1.0.51 (relecture wordpress.org) : wp_safe_redirect, l'hôte de
            // la plateforme seul ajouté aux hôtes permis, pour cette
            // redirection seulement. Une adresse vers un autre hôte n'est pas
            // suivie.
            // Hôtes de la plateforme : celui de l'API réglée, et henri.guide.
            $hote = (string) wp_parse_url($url, PHP_URL_HOST);
            $plateforme = [
                (string) wp_parse_url((string) HENRIGR_Settings::get(HENRIGR_Settings::API_URL, HENRIGR_Settings::DEFAULT_API_URL), PHP_URL_HOST),
                'henri.guide',
            ];

            if ('' !== $hote && in_array($hote, $plateforme, true) && preg_match('#^https?://#i', $url)) {
                add_filter('allowed_redirect_hosts', static function ($hotes) use ($hote) {
                    return array_merge((array) $hotes, [$hote]);
                });
                wp_safe_redirect($url);
                exit;
            }

            self::ok(__('Connection request opened. Authorise it from your account, then come back here.', 'henri-guide'));

            return;
        }

        if (isset($_POST['henrigr_unpair']) && check_admin_referer('henrigr_unpair')) {
            // Avant d'oublier le compte : ce qui attend encore lui reste
            // attaché, ou est mis de côté s'il est inconnu (AUD-090).
            HENRIGR_Queue::attribuer_sans_compte((string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_UUID), HENRIGR_Settings::shop_id(), true);
            HENRIGR_Settings::unpair();
            self::ok(__('Shop disconnected. Reviews already published remain online.', 'henri-guide'));

            return;
        }

        if (isset($_POST['henrigr_save']) && check_admin_referer('henrigr_save')) {
            self::save();

            return;
        }

        if (isset($_POST['henrigr_flush']) && check_admin_referer('henrigr_flush')) {
            $report = HENRIGR_Queue::flush(HENRIGR_Api_Client::from_settings(), self::MANUAL_FLUSH_BATCH, HENRIGR_Settings::shop_id());
            self::ok(sprintf(
                /* translators: 1: sent count, 2: retry count, 3: abandoned count. */
                __('Queue processed: %1$d sent, %2$d awaiting retry, %3$d abandoned.', 'henri-guide'),
                $report['sent'],
                $report['failed'],
                $report['abandoned']
            ));

            return;
        }

        if (isset($_POST['henrigr_import']) && check_admin_referer('henrigr_import')) {
            self::import();
        }
    }

    /**
     * Enregistre les réglages du plugin.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * IL N'Y A PLUS QUE CE QUI EST PROPRE À WOOCOMMERCE.
     *
     * Étoiles, onglet, bloc d'accueil, seuil et apparence du bandeau étaient
     * réglés en double : une fois dans l'espace marchand, une fois par
     * extension. Un marchand équipé de deux plateformes les saisissait deux
     * fois, sans garantie qu'ils concordent. Ils vivent désormais dans l'espace
     * marchand seul, et l'extension les lit à chaque appel de /cms/me.
     *
     * L'ADRESSE DE L'API A DISPARU AUSSI : elle n'a jamais été changée par un
     * marchand. Elle reste modifiable en option pour le support.
     * ═══════════════════════════════════════════════════════════════════════
     */
    private static function save()
    {
        // Déjà vérifié par handle_actions() ; revérifié ici, là où les
        // champs sont lus (1.0.51, relecture wordpress.org).
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'henrigr_save')) {
            return;
        }

        // Réglé dans l'espace marchand (1.0.59) : les cases ne sont plus
        // affichées, rien à enregistrer pour elles.
        if (!HENRIGR_Settings::declencheur_sur_plateforme()) {
            $states = isset($_POST['henrigr_trigger_states']) && is_array($_POST['henrigr_trigger_states'])
                ? array_values(array_filter(array_map('sanitize_key', wp_unslash($_POST['henrigr_trigger_states']))))
                : [];
            HENRIGR_Settings::set(HENRIGR_Settings::TRIGGER_STATES, $states);
        }

        foreach ([
            HENRIGR_Settings::HIDE_NATIVE => 'henrigr_hide_native',
        ] + (HENRIGR_Settings::badges_reglables() ? [HENRIGR_Settings::SHOW_BADGES => 'henrigr_show_badges'] : []) as $key => $field) {
            HENRIGR_Settings::set($key, isset($_POST[$field]) ? '1' : '0');
        }

        self::ok(__('Settings saved.', 'henri-guide'));
    }

    private static function import()
    {
        if (!HENRIGR_Settings::is_paired()) {
            self::error(__('Connect your shop first.', 'henri-guide'));

            return;
        }

        // Déjà vérifié par handle_actions() ; revérifié ici (1.0.51).
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'henrigr_import')) {
            return;
        }

        $days = isset($_POST['henrigr_import_days']) ? absint(wp_unslash($_POST['henrigr_import_days'])) : 30;
        $days = max(1, min(self::IMPORT_MAX_DAYS, $days));

        $report = HENRIGR_Orders::import($days, self::IMPORT_LIMIT);

        if (0 === $report['found']) {
            self::ok(__('No order to import for this period.', 'henri-guide'));

            return;
        }

        self::ok(sprintf(
            /* translators: 1: queued count, 2: found count. */
            __('%1$d order(s) queued out of %2$d found. They will be sent progressively.', 'henri-guide'),
            $report['queued'],
            $report['found']
        ));
    }

    // -----------------------------------------------------------------
    // Sections de l'écran
    // -----------------------------------------------------------------

    /**
     * La barre d'onglets.
     *
     * Cinq cartes empilées font une page qu'on parcourt au jugé : le marchand
     * vient changer une couleur et traverse les états de commande, la file
     * d'envoi et l'import avant d'y arriver.
     *
     * Les cartes masquées le sont par CSS, jamais retirées du document : leurs
     * champs continuent de partir avec le formulaire. Masquer un onglet ne doit
     * pas effacer ce qu'il contient.
     */
    private static function render_tabs()
    {
        $onglets = [
            'collecte' => __('Collection', 'henri-guide'),
            'affichage' => __('Display', 'henri-guide'),
            'file' => __('Orders', 'henri-guide'),
        ];

        echo '<h2 class="nav-tab-wrapper" id="hgr-onglets">';

        foreach ($onglets as $cle => $libelle) {
            printf(
                '<a href="#" class="nav-tab" data-hgr-cible="%s">%s</a>',
                esc_attr($cle),
                esc_html($libelle)
            );
        }

        echo '</h2>';
    }

    private static function render_pairing_section()
    {
        $code = (string) HENRIGR_Settings::get(HENRIGR_Settings::PAIRING_CODE);

        echo '<div class="hgr-card">';
        echo '<h2>'.esc_html__('Connect your shop', 'henri-guide').'</h2>';

        if ('' !== $code) {
            // Reconstruite plutôt que mémorisée : l'API renvoie l'URL
            // d'autorisation à l'ouverture, mais le marchand peut recharger la
            // page ou revenir le lendemain, et le lien doit rester cliquable.
            $approve_url = rtrim((string) HENRIGR_Settings::get(HENRIGR_Settings::API_URL, HENRIGR_Settings::DEFAULT_API_URL), '/')
                .'/app/raccordement/'.rawurlencode($code);

            // LE CODE N'EST PLUS AFFICHÉ, ET LE BOUTON « NOUVEAU CODE » A
            // DISPARU. Un code qu'on ne saisit nulle part n'apprend rien : il
            // n'existe que dans l'adresse de la page d'autorisation, ouverte
            // au clic. L'afficher laissait croire qu'il fallait le recopier ;
            // le bouton de relance ajoutait une décision là où il n'y en a
            // aucune, puisqu'une demande expirée ramène d'elle-même l'écran de
            // départ.
            echo '<p>'.esc_html__('An authorisation tab has just opened. Sign in to your account and approve the request: this page will update by itself.', 'henri-guide').'</p>';

            // La présence de cet élément est ce qui déclenche le sondage dans
            // admin.js : pas de code en attente, pas de sondage.
            echo '<p class="description" id="hgr-pairing-status">'
                .esc_html__('Waiting for your approval…', 'henri-guide').'</p>';

            // Secours, pas chemin principal : l'onglet a pu être fermé, ou
            // bloqué par le navigateur.
            echo '<p><a href="'.esc_url($approve_url).'" target="_blank" rel="noopener" class="button">'
                .esc_html__('Reopen the authorisation page', 'henri-guide').'</a></p>';
        } else {
            echo '<p>'.esc_html__('Your shop is not linked to an account yet. Connecting takes one click: you authorise the request from your account, and the plugin fetches its credentials by itself.', 'henri-guide').'</p>';
            echo '<p class="description">'.esc_html__('No key to copy, no password to enter here.', 'henri-guide').'</p>';

            // target="_blank" plutôt qu'un window.open : l'adresse
            // d'autorisation contient un code que seule la plateforme produit,
            // donc inconnu au moment du clic. Ouvrir l'onglet après la réponse
            // le ferait bloquer par le navigateur, qui ne l'accepte que dans
            // le geste de l'utilisateur.
            echo '<form method="post" target="_blank" id="hgr-pair-form">';
            wp_nonce_field('henrigr_pair');
            echo '<button type="submit" name="henrigr_pair" value="1" class="button button-primary button-hero">'
                .esc_html__('Connect my shop', 'henri-guide').'</button>';
            echo '</form>';

            // Le rechargement de cet onglet après l'envoi (target="_blank")
            // est fait par assets/admin.js.

            echo '<p class="description">'.esc_html__('No account yet? The authorisation page will offer to create one.', 'henri-guide').'</p>';
        }

        echo '</div>';
    }

    private static function render_connected_section()
    {
        // Un seul appel réseau par affichage de la page, et il rafraîchit au
        // passage les URL du widget et du profil (voir HENRIGR_Pairing::check).
        $check = HENRIGR_Pairing::check();
        self::$check = $check;


        echo '<div class="hgr-card">';
        echo '<h2>'.esc_html__('Shop connected', 'henri-guide').'</h2>';

        if (!empty($check['ok'])) {
            echo '<p>'.esc_html__('Account', 'henri-guide').' : <strong>'.esc_html($check['merchant']).'</strong>';

            if ('' !== $check['plan']) {
                echo ' — '.esc_html__('plan', 'henri-guide').' '.esc_html($check['plan']);
            }

            echo '</p>';

            if ((int) $check['quota_allowance'] > 0) {
                echo '<p class="description">'.esc_html(sprintf(
                    /* translators: 1: used quota, 2: total quota. */
                    __('Monthly quota: %1$d of %2$d invitations used.', 'henri-guide'),
                    (int) $check['quota_used'],
                    (int) $check['quota_allowance']
                )).'</p>';
            }

            $profile = HENRIGR_Settings::profile_url();

            if ('' !== $profile) {
                echo '<p><a href="'.esc_url($profile).'" target="_blank" rel="noopener">'
                    .esc_html__('View your public review page', 'henri-guide').'</a></p>';
            }
        } else {
            echo '<div class="notice notice-error inline"><p>'
                .esc_html__('The stored credentials no longer work:', 'henri-guide').' '
                .esc_html($check['error']).'<br>'
                .esc_html__('Disconnect and connect the shop again.', 'henri-guide')
                .'</p></div>';
        }

        echo '<form method="post" onsubmit="return confirm('.esc_js(wp_json_encode(__('Disconnect the shop? Collection will stop.', 'henri-guide'))).');">';
        wp_nonce_field('henrigr_unpair');
        echo '<button type="submit" name="henrigr_unpair" value="1" class="button">'
            .esc_html__('Disconnect this shop', 'henri-guide').'</button>';
        echo '</form>';

        echo '</div>';
    }

    private static function render_settings_form()
    {
        // wc_get_order_statuses() renvoie les états AVEC leur préfixe
        // « wc-completed » et leur libellé traduit — y compris les états
        // ajoutés par d'autres extensions, qui sont donc sélectionnables
        // comme déclencheurs sans rien coder de plus.
        // Statuts de la boutique envoyés à chaque ouverture de l'écran (1.0.59).
        if (HENRIGR_Settings::is_paired()) {
            HENRIGR_Statuts::sync(HENRIGR_Api_Client::TIMEOUT_FRONT);
        }

        $gere = HENRIGR_Settings::declencheur_sur_plateforme();
        $statuses = wc_get_order_statuses();
        $selected = HENRIGR_Settings::trigger_states();

        echo '<form method="post">';
        wp_nonce_field('henrigr_save');

        echo '<div class="hgr-card" data-hgr-onglet="collecte">';
        echo '<h2>'.esc_html__('Collection', 'henri-guide').'</h2>';
        echo '<table class="form-table" role="presentation">';

        // 1.0.59 : le statut déclencheur se règle dans l'espace marchand. Les
        // cases ne restent que tant que Henri Guide n'a pas pris la main.
        if (!$gere) {
            echo '<tr><th scope="row">'.esc_html__('Statuses that trigger the review request', 'henri-guide').'</th><td>';

            foreach ($statuses as $prefixed => $label) {
                $slug = preg_replace('/^wc-/', '', (string) $prefixed);
                echo '<label class="hgr-checkbox"><input type="checkbox" name="henrigr_trigger_states[]" value="'.esc_attr($slug).'" '
                    .checked(in_array($slug, $selected, true), true, false).'> '
                    .esc_html($label).'</label>';
            }

            echo '<p class="description">'.esc_html__('Choose the moment the customer actually received the order. Asking before delivery drives the rating down.', 'henri-guide').'</p>';
            echo '</td></tr>';
        }

        // Le délai se règle dans l'espace marchand, et là seulement : ici, on
        // se contente de dire où, plutôt que d'offrir un champ sans effet.
        echo '<tr><th scope="row">'.esc_html__('Delay before asking', 'henri-guide').'</th><td>';
        echo '<p class="description">'
            .esc_html__('Set in your Le Guide Henri account, under Settings → Collection. It applies to every shop connected to that account.', 'henri-guide')
            .'</p>';
        echo '</td></tr>';

        echo '</table></div>';

        echo '<div class="hgr-card" data-hgr-onglet="affichage">';
        echo '<h2>'.esc_html__('Display', 'henri-guide').'</h2>';
        // CE QUI RESTE ICI EST PROPRE À WOOCOMMERCE. Étoiles, onglet, bloc
        // d'accueil et seuil se règlent dans l'espace marchand et sont lus
        // par l'extension : les redemander ici créait deux vérités.
        echo '<p class="description">'
            .esc_html__('Stars, product tab, home page block and threshold are set in your Le Guide Henri account and applied here automatically.', 'henri-guide')
            .'</p>';
        echo '<table class="form-table" role="presentation">';

        echo '<tr><th scope="row">'.esc_html__('Hide native WooCommerce reviews', 'henri-guide').'</th><td>';
        echo '<label><input type="checkbox" name="henrigr_hide_native" value="1" '
            .checked(HENRIGR_Settings::get_bool(HENRIGR_Settings::HIDE_NATIVE), true, false).'> '
            .esc_html__('Two review systems side by side contradict each other: the native tab would say "no reviews" while this plugin shows fifty, and customers would post reviews in the wrong, unmoderated place.', 'henri-guide').'</label>';
        echo '</td></tr>';

        if (HENRIGR_Settings::badges_reglables()) {
            echo '<tr><th scope="row">'.esc_html__('Le Guide Henri badge', 'henri-guide').'</th><td>';
            echo '<label><input type="checkbox" name="henrigr_show_badges" value="1" '
                .checked(HENRIGR_Settings::get_bool(HENRIGR_Settings::SHOW_BADGES), true, false).'> '
                .esc_html__('Show the floating badge and the footer banner set in your Le Guide Henri account. They link to your public review page on henri.guide. Off by default.', 'henri-guide').'</label>';
            echo '</td></tr>';
        }

        echo '</table></div>';

        echo '<p><button type="submit" name="henrigr_save" value="1" class="button button-primary">'
            .esc_html__('Save', 'henri-guide').'</button></p>';

        echo '</form>';
    }

    private static function render_queue_section()
    {
        $counts = HENRIGR_Queue::counts(HENRIGR_Settings::shop_id());
        $failures = HENRIGR_Queue::failures(HENRIGR_Settings::shop_id());

        echo '<div class="hgr-card" data-hgr-onglet="file">';
        echo '<h2>'.esc_html__('Sending queue', 'henri-guide').'</h2>';

        echo '<p>'
            .esc_html__('Pending', 'henri-guide').' : <strong>'.(int) $counts['pending'].'</strong> — '
            .esc_html__('sent', 'henri-guide').' : <strong>'.(int) $counts['sent'].'</strong> — '
            .esc_html__('abandoned', 'henri-guide').' : <strong>'.(int) $counts['abandoned'].'</strong>'
            .'</p>';
        echo '<p class="description">'.esc_html__('The queue empties by itself as your shop receives traffic, with an hourly scheduled task as a backup. No server cron is required.', 'henri-guide').'</p>';

        if ([] !== $failures) {
            echo '<table class="widefat striped hgr-failures"><thead><tr>'
                .'<th>'.esc_html__('Order', 'henri-guide').'</th>'
                .'<th>'.esc_html__('Attempts', 'henri-guide').'</th>'
                .'<th>'.esc_html__('Reason', 'henri-guide').'</th>'
                .'</tr></thead><tbody>';

            foreach ($failures as $failure) {
                echo '<tr>'
                    .'<td>'.esc_html($failure['external_order_id']).'</td>'
                    .'<td>'.(int) $failure['attempts'].'</td>'
                    .'<td>'.esc_html((string) $failure['last_error']).'</td>'
                    .'</tr>';
            }

            echo '</tbody></table>';
        }

        echo '<form method="post">';
        wp_nonce_field('henrigr_flush');
        echo '<button type="submit" name="henrigr_flush" value="1" class="button">'
            .esc_html__('Process the queue now', 'henri-guide').'</button>';
        echo '</form>';

        echo '</div>';
    }

    private static function render_import_section()
    {
        echo '<div class="hgr-card" data-hgr-onglet="file">';
        echo '<h2>'.esc_html__('Import orders already placed', 'henri-guide').'</h2>';

        // L'IMPORT NE SE FAIT QU'UNE FOIS (décision du 23/10/2026) : une fois
        // fait, la plateforme refuse les commandes plus récentes envoyées en
        // import. Le bouton laisse place à la date.
        if (!empty(self::$check['ok']) && !empty(self::$check['orders_imported_at'])) {
            echo '<p>'.esc_html(sprintf(
                /* translators: %s: date of the import (YYYY-MM-DD). */
                __('Past orders were imported on %s. The import can only be run once: new orders now arrive by themselves when their status changes.', 'henri-guide'),
                (string) self::$check['orders_imported_at']
            )).'</p>';
            echo '</div>';

            return;
        }

        echo '<form method="post">';
        wp_nonce_field('henrigr_import');
        // Le compte part de l'achèvement de la commande, et le libellé le dit :
        // « des N derniers jours » laissait croire à un filtre sur la date
        // d'achat, soit l'inverse de ce à quoi ce bouton sert.
        echo '<p>'
            .esc_html__('Ask for a review on orders delivered in the last', 'henri-guide').' '
            .'<input type="number" name="henrigr_import_days" value="30" min="1" max="'.(int) self::IMPORT_MAX_DAYS.'" class="small-text"> '
            .esc_html__('days.', 'henri-guide')
            .'</p>';
        echo '<p class="description">'
            .esc_html__('The date taken into account is the one where the order reached a triggering status, not the purchase date: an order from July delivered yesterday is included.', 'henri-guide')
            .'</p>';
        echo '<p class="description">'.esc_html(sprintf(
            /* translators: %d: maximum import window in days. */
            __('Limited to %d days: beyond that, addresses are often stale and messages bounce, which penalises delivery for every merchant.', 'henri-guide'),
            self::IMPORT_MAX_DAYS
        )).'</p>';
        echo '<button type="submit" name="henrigr_import" value="1" class="button">'
            .esc_html__('Import past orders', 'henri-guide').'</button>';
        echo '</form>';

        echo '</div>';
    }

    /** @param string $text */
    private static function ok($text)
    {
        self::$messages[] = ['type' => 'success', 'text' => $text];
    }

    /** @param string $text */
    private static function error($text)
    {
        self::$messages[] = ['type' => 'danger', 'text' => $text];
    }


    /**
     * Renvoie sur la même page après un POST — « publier / rediriger / obtenir ».
     *
     * ═══════════════════════════════════════════════════════════════════════
     * SANS CETTE REDIRECTION, RECHARGER LA PAGE REJOUE L'ACTION.
     *
     * L'écran répondait au POST en affichant son résultat. Le navigateur
     * gardait donc un POST dans son historique : au moindre F5 ou retour
     * arrière, il proposait de renvoyer les données — et un clic ouvrait une
     * SECONDE demande de raccordement. Constaté le 19 août 2026 sur le module
     * PrestaShop, jumeau de celui-ci : trois codes créés en quarante-trois
     * secondes, dont un seul validable.
     *
     * Les messages ne survivent pas à une redirection : ils passent par un
     * transitoire propre à l'utilisateur, lu puis effacé au chargement suivant.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public static function handle_post()
    {
        if ('POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? ''))) {
            return;
        }

        // admin_init s'exécute sur TOUTES les pages de l'administration : sans
        // ce filtre, un POST du gestionnaire de médias entrerait ici. Simple
        // lecture du nom de la page, rien n'est modifié : le nonce de chaque
        // action est vérifié dans handle_actions().
        if (self::PAGE_SLUG !== sanitize_key(wp_unslash($_GET['page'] ?? ''))) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nom de page seulement, voir ci-dessus
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        // UNIQUEMENT SUR UNE DE NOS ACTIONS. Un POST qui n'est pas le nôtre —
        // il en arrive sur toutes les pages d'administration — ne doit pas
        // déclencher de redirection. Même garde que dans le module PrestaShop,
        // où son absence a produit une boucle sur une vraie boutique.
        $notre = false;

        foreach (['henrigr_pair', 'henrigr_unpair', 'henrigr_save', 'henrigr_flush', 'henrigr_import'] as $action) {
            // Présence du bouton seulement ; le nonce de l'action est vérifié
            // dans handle_actions().
            if (isset($_POST[$action])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- voir ci-dessus
                $notre = true;
                break;
            }
        }

        if (!$notre) {
            return;
        }

        self::handle_actions();

        if (!empty(self::$messages)) {
            set_transient(self::messages_key(), self::$messages, 60);
        }

        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE_SLUG));
        exit;
    }

    /**
     * Récupère les messages laissés par le POST précédent, puis les efface.
     *
     * L'effacement est immédiat : un message conservé réapparaîtrait à chaque
     * visite de l'écran, longtemps après l'action qui l'a produit.
     */
    private static function collect_messages()
    {
        $stored = get_transient(self::messages_key());

        if (is_array($stored)) {
            foreach ($stored as $message) {
                if (isset($message['type'], $message['text'])) {
                    self::$messages[] = [
                        'type' => (string) $message['type'],
                        'text' => (string) $message['text'],
                    ];
                }
            }
        }

        delete_transient(self::messages_key());
    }

    /**
     * La clé du transitoire porte l'identifiant de l'utilisateur : sur une
     * boutique tenue à plusieurs, le message d'un administrateur ne doit pas
     * s'afficher chez un autre.
     *
     * @return string
     */
    private static function messages_key()
    {
        return 'henrigr_messages_'.get_current_user_id();
    }
}
