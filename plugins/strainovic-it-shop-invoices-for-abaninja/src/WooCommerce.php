<?php
declare(strict_types=1);

namespace StrainovicIT\AbaNinjaShop;


/**
 * WooCommerce-Seite: Die Bestellaktion «In AbaNinja übertragen» überträgt eine Bestellung;
 * Rechnung, Empfänger und Ergebnis stehen danach in der Bestellung.
 */
final class WooCommerce
{
    public const META_RECHNUNG = '_sraf_rechnung';
    public const META_NUMMER = '_sraf_rechnungsnummer';
    /** Empfänger der Rechnung in AbaNinja (addressUuid plus companyUuid oder personUuid). */
    public const META_EMPFAENGER = '_sraf_empfaenger';
    private const BESTELLAKTION = 'sraf_nach_abaninja';

    /** @var callable(Bestellung): array{rechnung: string, rechnungsnummer: string, kunde: string, neuerKunde: bool, betrag: float, empfaenger: array<string, string>} */
    private $uebertragen;
    /** @var callable(int): ?object */
    private $laden;

    public function __construct(callable $uebertragen, callable $laden)
    {
        $this->uebertragen = $uebertragen;
        $this->laden = $laden;
    }

    public function registrieren(): void
    {
        add_filter('woocommerce_order_actions', [$this, 'aktionen']);
        add_action('woocommerce_order_action_' . self::BESTELLAKTION, [$this, 'vonHand']);
        add_action('woocommerce_order_refunded', [$this, 'erstattet'], 10, 2);
    }

    /**
     * Erstattung einer übertragenen Bestellung: Die Basis legt keine Gutschrift an, die Notiz sagt, dass sie in
     * AbaNinja von Hand nötig ist. Mit Pro schweigt sie, denn Pro legt die Gutschrift selbst an.
     */
    public function erstattet(int $id, int $erstattung = 0): void
    {
        if (apply_filters('sraf_erweiterung_aktiv', false)) {
            return;
        }
        $order = ($this->laden)($id);
        if (!$order || !$order->get_meta(self::META_RECHNUNG)) {
            return;
        }
        $order->add_order_note(sprintf(
            /* translators: %s: AbaNinja invoice number */
            __('AbaNinja: no credit note was created for this refund. Please record it in AbaNinja for invoice %s. Shop Invoices for AbaNinja Pro creates credit notes automatically.', 'strainovic-it-shop-invoices-for-abaninja'),
            (string) $order->get_meta(self::META_NUMMER)
        ));
    }

    /** Überträgt die Bestellung, falls sie noch keine Rechnung in AbaNinja hat. */
    public function ausfuehren(int $id): void
    {
        $order = ($this->laden)($id);
        if (!$order || $order->get_meta(self::META_RECHNUNG)) {
            return;
        }
        try {
            $e = ($this->uebertragen)(WooBestellung::aus($order));
            $order->update_meta_data(self::META_RECHNUNG, $e['rechnung']);
            $order->update_meta_data(self::META_NUMMER, $e['rechnungsnummer']);
            $order->update_meta_data(self::META_EMPFAENGER, $e['empfaenger']);
            $notiz = $e['neuerKunde']
                /* translators: %s: AbaNinja invoice number */
                ? sprintf(__('AbaNinja: invoice %s created (new address).', 'strainovic-it-shop-invoices-for-abaninja'), $e['rechnungsnummer'])
                /* translators: %s: AbaNinja invoice number */
                : sprintf(__('AbaNinja: invoice %s created (existing address).', 'strainovic-it-shop-invoices-for-abaninja'), $e['rechnungsnummer']);
            $shop = (float) $order->get_total();
            if (abs($shop - $e['betrag']) >= 0.005) {
                /* translators: 1: total in AbaNinja, 2: total in the shop */
                $notiz .= ' ' . sprintf(__('Total in AbaNinja CHF %1$.2f, in the shop CHF %2$.2f.', 'strainovic-it-shop-invoices-for-abaninja'), $e['betrag'], $shop);
            }
            $order->add_order_note($notiz);
        } catch (\RuntimeException | \DomainException $fehler) {
            /* translators: %s: error message */
            $order->add_order_note(sprintf(__('AbaNinja: transfer failed: %s', 'strainovic-it-shop-invoices-for-abaninja'), $fehler->getMessage()));
        }
        $order->save();
    }

    /**
     * @param array<string, string> $aktionen
     * @return array<string, string>
     */
    public function aktionen(array $aktionen): array
    {
        $aktionen[self::BESTELLAKTION] = __('Transfer to AbaNinja', 'strainovic-it-shop-invoices-for-abaninja');

        return $aktionen;
    }

    /** @param \WC_Order|object $order */
    public function vonHand(object $order): void
    {
        if ($order->get_meta(self::META_RECHNUNG)) {
            /* translators: %s: AbaNinja invoice number */
            $order->add_order_note(sprintf(__('AbaNinja: this order is already in AbaNinja as invoice %s.', 'strainovic-it-shop-invoices-for-abaninja'), (string) $order->get_meta(self::META_NUMMER)));

            return;
        }
        $this->ausfuehren((int) $order->get_id());
    }
}
