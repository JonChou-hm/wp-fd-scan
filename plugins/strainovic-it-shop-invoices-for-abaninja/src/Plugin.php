<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;

final class Plugin
{
    public const VERSION = '0.3.3';
    public const DOMAIN = 'strainovic-it-shop-invoices-for-abaninja';

    public static function starten(): void
    {
        add_action('init', [self::class, 'uebersetzungenLaden'], 1, 0);
        add_action('change_locale', [self::class, 'uebersetzungenLaden']);
        if (!class_exists('WooCommerce')) {
            return;
        }
        self::woocommerce()->registrieren();
        if (is_admin()) {
            (new Admin(new Einstellungen(), static fn (): string => self::api()->konto()))->registrieren();
        }
    }

    /** WooCommerce-Schicht mit Übertragung; die Erweiterung (Pro) ruft ausfuehren() für jede Bestellung auf. */
    public static function woocommerce(): WooCommerce
    {
        return new WooCommerce(
            static fn (Bestellung $b): array => self::uebertragung()->uebertragen($b),
            static fn (int $id): ?object => wc_get_order($id) ?: null,
        );
    }

    /**
     * Lädt die mitgelieferte Übersetzung passend zur Sprache der Seite (de_CH, de_DE, fr_FR, it_IT),
     * auf init und nach switch_to_locale() (change_locale), das nur Sprachpakete von wordpress.org nachlädt.
     */
    public static function uebersetzungenLaden(?string $locale = null): void
    {
        unload_textdomain(self::DOMAIN, true);
        $datei = Sprache::datei(($locale ?: determine_locale()));
        if ($datei !== null) {
            load_textdomain(self::DOMAIN, dirname(__DIR__) . '/languages/' . self::DOMAIN . '-' . $datei . '.mo');
        }
    }

    public static function api(): AbaNinjaApi
    {
        $e = new Einstellungen();

        return new AbaNinjaApi(new WpHttp(), $e->token(), $e->konto(), (string) apply_filters('sraf_api_basis', AbaNinjaApi::BASIS));
    }

    public static function uebertragung(): Uebertragung
    {
        $protokoll = new Protokoll(
            static fn (): array => (array) get_option('sraf_protokoll', []),
            static function (array $d): void { update_option('sraf_protokoll', $d, false); },
        );

        return new Uebertragung(self::api(), (new Einstellungen())->zahlungsfrist(), $protokoll, static fn (): string => wp_date('Y-m-d H:i:s'), Sprache::abaninja(get_locale()));
    }
}
