<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

/**
 * Einstellungsseite unter «WooCommerce → AbaNinja». Die Erweiterung (Pro) hängt sich über die
 * Hooks sraf_erweiterung_aktiv, sraf_einstellungen_felder und sraf_einstellungen_gespeichert ein.
 */
final class Admin
{
    private const PRODUKTSEITE = 'https://www.strainovic-it.ch/%sabaninja-shop-connector/';

    /** @var callable(): string liefert die Konto-UUID, wirft AbaNinjaFehler */
    private $verbindungTesten;

    public function __construct(private readonly Einstellungen $e, callable $verbindungTesten)
    {
        $this->verbindungTesten = $verbindungTesten;
    }

    /** Produktseite auf strainovic-it.ch in der Sprache des Admins (de, fr, it, sonst en). */
    public static function produktseite(string $locale): string
    {
        $sprache = substr($locale, 0, 2);
        $pfad = match ($sprache) {
            'de' => '',
            'fr', 'it' => $sprache . '/',
            default => 'en/',
        };

        return sprintf(self::PRODUKTSEITE, $pfad);
    }

    public function registrieren(): void
    {
        add_action('admin_menu', [$this, 'menue'], 60);
        add_action('admin_init', [$this, 'aktionen']);
    }

    public function menue(): void
    {
        add_submenu_page('woocommerce', __('Shop Invoices for AbaNinja', 'strainovic-it-shop-invoices-for-abaninja'), 'AbaNinja', 'manage_woocommerce', Einstellungen::SEITE, [$this, 'seite']);
    }

    public function aktionen(): void
    {
        if (!isset($_POST['sraf_aktion']) || !current_user_can('manage_woocommerce')) {
            return;
        }
        check_admin_referer('sraf_einstellungen');
        $aktion = sanitize_key(wp_unslash((string) $_POST['sraf_aktion']));
        $ziel = admin_url('admin.php?page=' . Einstellungen::SEITE);
        if ($aktion === 'speichern') {
            $felder = [];
            foreach (['token', 'konto', 'frist'] as $feld) {
                $felder[$feld] = isset($_POST[$feld]) ? sanitize_text_field(wp_unslash((string) $_POST[$feld])) : '';
            }
            $this->e->speichern($felder);
            do_action('sraf_einstellungen_gespeichert');
            wp_safe_redirect(add_query_arg('sraf', 'gespeichert', $ziel));
            exit;
        }
        if ($aktion === 'testen') {
            try {
                set_transient('sraf_konto_name', ($this->verbindungTesten)(), MINUTE_IN_SECONDS);
                $status = 'verbunden';
            } catch (AbaNinjaFehler $fehler) {
                set_transient('sraf_testfehler', $fehler->getMessage(), MINUTE_IN_SECONDS);
                $status = 'testfehler';
            }
            wp_safe_redirect(add_query_arg('sraf', $status, $ziel));
            exit;
        }
    }

    public function seite(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Statusanzeige
        $status = isset($_GET['sraf']) ? sanitize_key(wp_unslash((string) $_GET['sraf'])) : '';
        $meldungen = [
            'gespeichert' => __('Settings saved.', 'strainovic-it-shop-invoices-for-abaninja'),
            /* translators: %s: AbaNinja account UUID */
            'verbunden' => sprintf(__('Connection to AbaNinja works (account %s).', 'strainovic-it-shop-invoices-for-abaninja'), (string) get_transient('sraf_konto_name')),
            /* translators: %s: error message */
            'testfehler' => sprintf(__('AbaNinja rejected the connection: %s', 'strainovic-it-shop-invoices-for-abaninja'), (string) get_transient('sraf_testfehler')),
        ];
        echo '<div class="wrap"><h1>' . esc_html__('Shop Invoices for AbaNinja', 'strainovic-it-shop-invoices-for-abaninja') . '</h1>';
        if (isset($meldungen[$status])) {
            echo '<div class="notice notice-info"><p>' . esc_html($meldungen[$status]) . '</p></div>';
        }
        echo '<p>' . esc_html__('Open an order and choose "Transfer to AbaNinja" under Order actions: the order is created as an address and an invoice in AbaNinja. Create the API token in a paid AbaNinja account under Settings → Automation → API Tokens, with the scopes profile and customers.', 'strainovic-it-shop-invoices-for-abaninja') . '</p>';
        if (!apply_filters('sraf_erweiterung_aktiv', false)) {
            echo '<p>' . esc_html__('The Pro extension transfers every order automatically and creates credit notes for refunds:', 'strainovic-it-shop-invoices-for-abaninja')
                . ' <a href="' . esc_url(self::produktseite(determine_locale())) . '" target="_blank">' . esc_html__('Shop Invoices for AbaNinja Pro', 'strainovic-it-shop-invoices-for-abaninja') . '</a></p>';
        }
        echo '<form method="post">';
        wp_nonce_field('sraf_einstellungen');
        $platzhalter = $this->e->token() !== '' ? '••••••••' : '';
        echo '<table class="form-table">'
            . '<tr><th><label for="sraf_token">' . esc_html__('API token', 'strainovic-it-shop-invoices-for-abaninja') . '</label></th><td><input class="regular-text" type="password" autocomplete="off" id="sraf_token" name="token" placeholder="' . esc_attr($platzhalter) . '"></td></tr>'
            . '<tr><th><label for="sraf_konto">' . esc_html__('Account UUID (empty = first account of the token)', 'strainovic-it-shop-invoices-for-abaninja') . '</label></th><td><input class="regular-text" id="sraf_konto" name="konto" value="' . esc_attr($this->e->konto()) . '"></td></tr>'
            . '<tr><th><label for="sraf_frist">' . esc_html__('Payment term in days', 'strainovic-it-shop-invoices-for-abaninja') . '</label></th><td><input class="small-text" type="number" min="0" max="120" id="sraf_frist" name="frist" value="' . esc_attr((string) $this->e->zahlungsfrist()) . '"></td></tr>';
        do_action('sraf_einstellungen_felder');
        echo '</table><p><button class="button button-primary" name="sraf_aktion" value="speichern">' . esc_html__('Save', 'strainovic-it-shop-invoices-for-abaninja') . '</button> '
            . '<button class="button" name="sraf_aktion" value="testen">' . esc_html__('Test connection', 'strainovic-it-shop-invoices-for-abaninja') . '</button></p></form>';
        echo '<h2>' . esc_html__('Log (last 50)', 'strainovic-it-shop-invoices-for-abaninja') . '</h2><table class="widefat striped"><thead><tr><th>'
            . esc_html__('Time', 'strainovic-it-shop-invoices-for-abaninja') . '</th><th>' . esc_html__('Order', 'strainovic-it-shop-invoices-for-abaninja') . '</th><th>' . esc_html__('Result', 'strainovic-it-shop-invoices-for-abaninja') . '</th></tr></thead><tbody>';
        foreach ((array) get_option('sraf_protokoll', []) as $z) {
            $ergebnis = (string) ($z['ergebnis'] ?? '');
            if (empty($z['ok'])) {
                /* translators: %s: error message */
                $ergebnis = sprintf(__('Error: %s', 'strainovic-it-shop-invoices-for-abaninja'), $ergebnis);
            }
            echo '<tr><td>' . esc_html((string) ($z['zeit'] ?? '')) . '</td><td>' . esc_html((string) ($z['bestellung'] ?? '')) . '</td><td>' . esc_html($ergebnis) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
